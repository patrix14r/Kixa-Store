<?php

namespace Database\Seeders;

use App\Models\OrdenAbastecimiento;
use App\Models\Producto;
use App\Models\ProductoTalla;
use App\Models\Proveedor;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

// Lotes de abastecimiento para la demo
class AbastecimientoSeeder extends Seeder
{
    // Mismo modelo a dos proveedores distintos
    private const LOTES = [
        ['codigo' => 'LOT-0001', 'ruc' => '20512345671', 'estado' => 'Recibido', 'dias' => 10, 'recibido' => 8,
            'items' => [['JOR-RET4-BLK', 43, 6, 165.00], ['JOR-RET4-BLK', 41, 4, 165.00], ['NIK-AF1-07', 43, 4, 280.00]]],
        ['codigo' => 'LOT-0002', 'ruc' => '20601122333', 'estado' => 'Recibido', 'dias' => 6, 'recibido' => 5,
            'items' => [['JOR-RET4-BLK', 38, 5, 158.50], ['ADI-CMP-HOM', 43, 6, 82.00]]],
        ['codigo' => 'LOT-0003', 'ruc' => '20345678914', 'estado' => 'Pendiente', 'dias' => 1, 'recibido' => null,
            'items' => [['ADI-CMP-00S', 41, 6, 72.00], ['ADI-CMP-00S', 43, 8, 72.00], ['NB-530-RET', 43, 6, 70.00], ['PUM-180-PRM', 43, 4, 98.00]]],
    ];

    public function run(): void
    {
        $admin = User::where('email', 'admin@kixa.com')->firstOrFail();

        foreach (self::LOTES as $datos) {
            // No duplica si ya existe
            if (OrdenAbastecimiento::where('codigo_lote', $datos['codigo'])->exists()) {
                continue;
            }

            DB::transaction(fn () => $this->crearLote($datos, $admin));
        }
    }

    // Crea el lote y suma stock si llegó
    private function crearLote(array $datos, User $admin): void
    {
        $filas = collect($datos['items'])->map(function (array $item) {
            [$sku, $talla, $cantidad, $costo] = $item;
            $productoId = Producto::where('sku', $sku)->value('id');

            return [
                'producto_talla_id' => ProductoTalla::where('producto_id', $productoId)->where('talla', $talla)->value('id'),
                'cantidad'          => $cantidad,
                'costo_unitario'    => $costo,
                'subtotal'          => round($cantidad * $costo, 2),
            ];
        });

        $fecha = now()->subDays($datos['dias'])->setTime(9, 30);

        $orden = new OrdenAbastecimiento([
            'codigo_lote'     => $datos['codigo'],
            'proveedor_id'    => Proveedor::where('ruc', $datos['ruc'])->value('id'),
            'user_id'         => $admin->id,
            'costo_total'     => round($filas->sum('subtotal'), 2),
            'estado'          => $datos['estado'],
            'fecha_recepcion' => $datos['recibido'] ? now()->subDays($datos['recibido'])->setTime(16, 0) : null,
        ]);
        $orden->created_at = $fecha;
        $orden->updated_at = $fecha;
        $orden->save();

        $orden->detalles()->createMany($filas->all());

        // Lotes recibidos ya sumaron su stock
        if ($datos['estado'] === 'Recibido') {
            foreach ($filas as $fila) {
                ProductoTalla::whereKey($fila['producto_talla_id'])->increment('stock', $fila['cantidad']);
            }
        }
    }
}
