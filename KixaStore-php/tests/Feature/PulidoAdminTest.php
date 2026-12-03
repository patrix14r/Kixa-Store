<?php

namespace Tests\Feature;

use App\Models\DetallePedido;
use App\Models\OrdenAbastecimiento;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\ProductoTalla;
use App\Models\Proveedor;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Pulido visual del panel: pedidos, productos y abastecimiento.
class PulidoAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cliente;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@kixa.com')->first();
        $this->cliente = User::where('email', 'cliente@kixa.com')->first();
    }

    private function crearPedido(string $codigo, string $estado): Pedido
    {
        $talla = ProductoTalla::where('stock', '>', 0)->first();

        $pedido = Pedido::create([
            'user_id' => $this->cliente->id, 'codigo_orden' => $codigo, 'subtotal' => 84.75,
            'igv' => 15.25, 'total' => 100, 'estado' => $estado, 'direccion_envio' => 'Av. Lima 123',
            'metodo_pago' => 'Tarjeta', 'tarjeta_ultimos4' => '4242',
        ]);

        DetallePedido::create([
            'pedido_id' => $pedido->id, 'producto_id' => $talla->producto_id, 'talla' => $talla->talla,
            'cantidad' => 1, 'precio_unitario' => 100, 'subtotal' => 100,
        ]);

        return $pedido;
    }

    // ---------- Pedidos ----------

    public function test_conteos_de_pedidos_son_enteros_sin_decimales(): void
    {
        $this->crearPedido('PED-ENV001', 'Enviado');
        $this->crearPedido('PED-ENT001', 'Entregado');
        $this->crearPedido('PED-ENT002', 'Entregado');

        $respuesta = $this->actingAs($this->admin)->get(route('admin.pedidos.index'))->assertOk();

        // Antes el alias 'total' heredaba el cast decimal:2 y mostraba "1.00"
        $conteos = $respuesta->viewData('conteos');
        $this->assertSame(1, $conteos['Enviado']);
        $this->assertSame(2, $conteos['Entregado']);

        $resumen = collect($respuesta->viewData('resumen'))->pluck('valor', 'etiqueta');
        $this->assertSame(3, $resumen['Total de pedidos']);
        $this->assertSame(1, $resumen['En camino']);
        $this->assertSame(2, $resumen['Entregados']);
        $this->assertSame('S/ 300.00', $resumen['Ingresos totales']);

        $respuesta->assertSee('Entregado <span class="kx-muted">2</span>', false)
            ->assertDontSee('<span class="kx-muted">2.00</span>', false);
    }

    public function test_tarjeta_de_pedido_no_duplica_estado_ni_muestra_barra_de_pasos(): void
    {
        $pendiente = $this->crearPedido('PED-PEN001', 'Pendiente');
        $this->crearPedido('PED-ENT001', 'Entregado');

        $html = $this->actingAs($this->admin)->get(route('admin.pedidos.index'))->assertOk()->getContent();

        // Solo un select: el del pedido que aún puede avanzar
        $this->assertSame(1, substr_count($html, 'name="estado" aria-label="Cambiar estado'));
        $this->assertStringContainsString('aria-label="Cambiar estado de ' . $pendiente->codigo_orden . '"', $html);
        $this->assertStringContainsString('<option value="Enviado">Pasar a Enviado</option>', $html);

        // El estado final se muestra bloqueado con candado
        $this->assertStringContainsString('fa-lock', $html);
        $this->assertStringContainsString('Estado final: no admite más cambios', $html);

        // La barra de 4 pasos queda solo para el cliente
        $this->assertStringNotContainsString('En preparación', $html);
    }

    // ---------- Productos ----------

    public function test_columna_estado_de_productos_solo_muestra_visibilidad(): void
    {
        $producto = Producto::first();
        $producto->update(['activo' => true, 'destacado' => true, 'en_oferta' => true]);

        $this->actingAs($this->admin)->get(route('admin.productos.index', ['buscar' => $producto->sku]))
            ->assertOk()
            ->assertSee('Activo')
            ->assertSee('Destacado')
            ->assertSee('Oferta')
            ->assertDontSee('<div class="flex max-w-[11rem] flex-wrap gap-1">', false);
    }

    // ---------- Abastecimiento ----------

    public function test_lote_muestra_resumen_de_una_linea_y_desglose(): void
    {
        $producto = Producto::has('tallas', '>=', 2)->with('tallas')->first();
        $otro = Producto::where('id', '!=', $producto->id)->has('tallas')->with('tallas')->first();
        $proveedor = Proveedor::activos()->first()->id;

        // Un modelo con 2 tallas
        $this->actingAs($this->admin)->post(route('admin.abastecimiento.store'), [
            'proveedor_id' => $proveedor,
            'items' => [
                ['producto_talla_id' => $producto->tallas[0]->id, 'cantidad' => 3, 'costo_unitario' => 50],
                ['producto_talla_id' => $producto->tallas[1]->id, 'cantidad' => 2, 'costo_unitario' => 50],
            ],
        ])->assertRedirect(route('admin.abastecimiento.index'));

        // Dos modelos distintos
        $this->actingAs($this->admin)->post(route('admin.abastecimiento.store'), [
            'proveedor_id' => $proveedor,
            'items' => [
                ['producto_talla_id' => $producto->tallas[0]->id, 'cantidad' => 1, 'costo_unitario' => 50],
                ['producto_talla_id' => $otro->tallas[0]->id, 'cantidad' => 1, 'costo_unitario' => 50],
            ],
        ]);

        $this->assertSame("{$producto->nombre} · 2 tallas", OrdenAbastecimiento::where('codigo_lote', 'LOT-0001')->first()->resumen_productos);
        $this->assertSame("{$producto->nombre} + 1 modelo más", OrdenAbastecimiento::where('codigo_lote', 'LOT-0002')->first()->resumen_productos);

        $this->actingAs($this->admin)->get(route('admin.abastecimiento.index'))
            ->assertOk()
            ->assertSee("{$producto->nombre} + 1 modelo más")
            ->assertSee($otro->nombre)
            ->assertSee('>Recibir</button>', false)
            ->assertSee('title="Cancelar lote"', false);
    }

    public function test_catalogo_del_lote_marca_productos_con_stock_critico(): void
    {
        $producto = Producto::activos()->has('tallas')->with('tallas')->first();
        $producto->tallas()->update(['stock' => 50]);

        $respuesta = $this->actingAs($this->admin)->get(route('admin.abastecimiento.create'))
            ->assertOk()
            ->assertSee('data-filtro-critico', false)
            ->assertSee('Solo stock crítico (≤ ' . ProductoTalla::STOCK_CRITICO . ')');
        $this->assertFalse($respuesta->viewData('catalogo')[$producto->sku]['critico']);

        // Una talla en el límite crítico activa la marca
        $producto->tallas()->first()->update(['stock' => ProductoTalla::STOCK_CRITICO]);
        $respuesta = $this->actingAs($this->admin)->get(route('admin.abastecimiento.create'));
        $this->assertTrue($respuesta->viewData('catalogo')[$producto->sku]['critico']);
    }
}
