<?php

namespace Database\Seeders;

use App\Models\Pedido;
use App\Models\Producto;
use App\Models\ProductoTalla;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

// Pedidos de demostración de los últimos 15 días
class PedidoSeeder extends Seeder
{
    // Ordenados del más antiguo al más reciente
    private const PEDIDOS = [
        ['codigo' => 'PED-7KX2MA', 'cliente' => 'cliente@kixa.com', 'dias' => 14, 'hora' => '11:20', 'estado' => 'Entregado', 'metodo' => 'Tarjeta', 'ultimos4' => '4242',
            'items' => [['JOR-RET4-BLK', 40, 1]]],
        ['codigo' => 'PED-Q4N8ZD', 'cliente' => 'junior@kixa.com', 'dias' => 12, 'hora' => '16:45', 'estado' => 'Entregado', 'metodo' => 'Contraentrega', 'ultimos4' => null,
            'items' => [['NIK-TN-BLU', 39, 1]]],
        ['codigo' => 'PED-C3VR9L', 'cliente' => 'victor@kixa.com', 'dias' => 10, 'hora' => '10:05', 'estado' => 'Cancelado', 'metodo' => 'Tarjeta', 'ultimos4' => '4444',
            'items' => [['VAN-KNU-SKL', 40, 1]]],
        ['codigo' => 'PED-M8TB5W', 'cliente' => 'maria@kixa.com', 'dias' => 7, 'hora' => '19:30', 'estado' => 'Entregado', 'metodo' => 'Tarjeta', 'ultimos4' => '1881',
            'items' => [['ADI-CMP-00S', 38, 2], ['NB-530-RET', 38, 1], ['PUM-180-PRM', 39, 1]]],
        ['codigo' => 'PED-H2PJ6E', 'cliente' => 'cliente@kixa.com', 'dias' => 4, 'hora' => '15:10', 'estado' => 'Enviado', 'metodo' => 'Tarjeta', 'ultimos4' => '4444',
            'items' => [['ADI-CMP-HOM', 42, 1]]],
        ['codigo' => 'PED-Y9FD4K', 'cliente' => 'victor@kixa.com', 'dias' => 1, 'hora' => '12:40', 'estado' => 'Pagado', 'metodo' => 'Tarjeta', 'ultimos4' => '4242',
            'items' => [['JOR-RET4-BLK', 42, 1], ['NIK-GATO-BLK', 40, 1]]],
        ['codigo' => 'PED-R5LS7U', 'cliente' => 'junior@kixa.com', 'dias' => 0, 'hora' => null, 'estado' => 'Pendiente', 'metodo' => 'Contraentrega', 'ultimos4' => null,
            'items' => [['UMB-CLS13-TF', 40, 1]]],
    ];

    public function run(): void
    {
        foreach (self::PEDIDOS as $datos) {
            // No duplica si ya existe
            if (Pedido::where('codigo_orden', $datos['codigo'])->exists()) {
                continue;
            }

            DB::transaction(fn () => $this->crearPedido($datos));
        }
    }

    // Crea el pedido con la regla real
    private function crearPedido(array $datos): void
    {
        $usuario = User::where('email', $datos['cliente'])->firstOrFail();
        $fecha = $datos['dias'] === 0 ? now() : now()->subDays($datos['dias'])->setTimeFromTimeString($datos['hora']);

        // Precios leídos desde MySQL
        $lineas = collect($datos['items'])->map(function (array $item) {
            [$sku, $talla, $cantidad] = $item;
            $producto = Producto::where('sku', $sku)->firstOrFail();

            return [
                'producto_id'     => $producto->id,
                'talla'           => $talla,
                'cantidad'        => $cantidad,
                'precio_unitario' => (float) $producto->precio,
                'subtotal'        => round((float) $producto->precio * $cantidad, 2),
            ];
        });

        // Envío e IGV igual que el checkout
        $montoProductos = round($lineas->sum('subtotal'), 2);
        $envio = Pedido::calcularEnvio($montoProductos, $usuario->esPrimeraCompra());
        $total = round($montoProductos + $envio, 2);
        $igv = round($total * 0.18 / 1.18, 2);

        $pedido = new Pedido([
            'user_id'          => $usuario->id,
            'codigo_orden'     => $datos['codigo'],
            'subtotal'         => round($total - $igv, 2),
            'igv'              => $igv,
            'costo_envio'      => $envio,
            'total'            => $total,
            'estado'           => $datos['estado'],
            'direccion_envio'  => $usuario->direccion,
            'metodo_pago'      => $datos['metodo'],
            'tarjeta_ultimos4' => $datos['ultimos4'],
        ]);
        $pedido->created_at = $fecha;
        $pedido->updated_at = $fecha;
        $pedido->save();

        foreach ($lineas as $linea) {
            $pedido->items()->create($linea);

            // Los cancelados ya devolvieron su stock
            if ($datos['estado'] !== 'Cancelado') {
                ProductoTalla::where('producto_id', $linea['producto_id'])
                    ->where('talla', $linea['talla'])
                    ->decrement('stock', $linea['cantidad']);
            }
        }
    }
}
