<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Marca;
use App\Models\OrdenAbastecimiento;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\ProductoTalla;
use App\Models\User;
use Database\Seeders\AbastecimientoSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PedidoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

// Exposición final: seeders de demo, más vendidos, cobro contraentrega y validaciones ajustadas.
class ExposicionFinalTest extends TestCase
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

    // ---------- 1. Seeders de demostración ----------

    public function test_los_tests_no_cargan_datos_de_demo_por_defecto(): void
    {
        $this->assertSame(0, Pedido::count());
        $this->assertSame(0, OrdenAbastecimiento::count());
    }

    public function test_clientes_del_seeder_tienen_dni_telefono_y_direccion(): void
    {
        $clientes = User::role('cliente')->get();

        $this->assertGreaterThanOrEqual(4, $clientes->count());
        $clientes->each(function (User $cliente) {
            $this->assertMatchesRegularExpression('/^\d{8}$/', $cliente->dni);
            $this->assertMatchesRegularExpression('/^\d{9}$/', $cliente->telefono);
            $this->assertNotEmpty($cliente->direccion);
        });
        $this->assertSame(2, User::role('admin')->count());
    }

    public function test_pedido_seeder_crea_15_pedidos_realistas_de_los_ultimos_30_dias(): void
    {
        $stockAntes = $this->stock('ADI-CMP-00S', 38);
        $stockVansAntes = $this->stock('VAN-KNU-SKL', 40);

        $this->seed(PedidoSeeder::class);

        $pedidos = Pedido::with('items')->get();
        $this->assertCount(15, $pedidos);
        $this->assertSame(
            ['Cancelado' => 1, 'Entregado' => 9, 'Enviado' => 1, 'Pagado' => 3, 'Pendiente' => 1],
            $pedidos->countBy('estado')->sortKeys()->all()
        );

        // Entregados con ambos métodos de pago
        $entregados = $pedidos->where('estado', 'Entregado');
        $this->assertEqualsCanonicalizing(['Tarjeta', 'Contraentrega'], $entregados->pluck('metodo_pago')->unique()->values()->all());
        $this->assertSame('Contraentrega', $pedidos->firstWhere('estado', 'Pendiente')->metodo_pago);
        $this->assertSame(['Tarjeta'], $pedidos->where('estado', 'Pagado')->pluck('metodo_pago')->unique()->values()->all());

        // Un entregado con varias marcas
        $this->assertTrue($entregados->contains(fn (Pedido $p) => $p->items->load('producto')->pluck('producto.marca')->unique()->count() >= 3));

        // Códigos únicos, fechas y tarjeta
        $this->assertSame(15, $pedidos->pluck('codigo_orden')->unique()->count());
        foreach ($pedidos as $pedido) {
            $this->assertMatchesRegularExpression('/^PED-[A-Z0-9]{6}$/', $pedido->codigo_orden);
            $this->assertTrue($pedido->created_at->gte(now()->subDays(30)->startOfDay()));
            $pedido->metodo_pago === 'Tarjeta'
                ? $this->assertMatchesRegularExpression('/^\d{4}$/', $pedido->tarjeta_ultimos4)
                : $this->assertNull($pedido->tarjeta_ultimos4);

            // IGV 18% incluido y total consistente
            $productos = round((float) $pedido->items->sum('subtotal'), 2);
            $this->assertEqualsWithDelta($productos + (float) $pedido->costo_envio, (float) $pedido->total, 0.001);
            $this->assertEqualsWithDelta(round((float) $pedido->total * 0.18 / 1.18, 2), (float) $pedido->igv, 0.001);
            $this->assertEqualsWithDelta((float) $pedido->total - (float) $pedido->igv, (float) $pedido->subtotal, 0.001);
        }
        $this->assertTrue($pedidos->contains(fn (Pedido $p) => $p->created_at->isToday()));

        // Envío: primera compra gratis, luego S/ 15 bajo S/ 200
        $this->assertSame(0.0, (float) Pedido::where('codigo_orden', 'PED-7KX2MA')->value('costo_envio'));
        $this->assertSame(Pedido::COSTO_ENVIO, (float) Pedido::where('codigo_orden', 'PED-H2PJ6E')->value('costo_envio'));
        $this->assertSame(Pedido::COSTO_ENVIO, (float) Pedido::where('codigo_orden', 'PED-R5LS7U')->value('costo_envio'));

        // Descuenta stock salvo el cancelado
        $this->assertSame($stockAntes - 2, $this->stock('ADI-CMP-00S', 38));
        $this->assertSame($stockVansAntes, $this->stock('VAN-KNU-SKL', 40));

        // Idempotente
        $this->seed(PedidoSeeder::class);
        $this->assertSame(15, Pedido::count());
        $this->assertSame($stockAntes - 2, $this->stock('ADI-CMP-00S', 38));
    }

    public function test_pedidos_del_seeder_respetan_la_maquina_de_estados(): void
    {
        $this->seed(PedidoSeeder::class);
        $entregado = Pedido::where('estado', 'Entregado')->first();
        $pagado = Pedido::where('estado', 'Pagado')->with('items')->first();
        $linea = $pagado->items->first();
        $stockAntes = ProductoTalla::where('producto_id', $linea->producto_id)->where('talla', $linea->talla)->value('stock');

        // Entregado no se cancela
        $this->actingAs($this->admin)->patch(route('admin.pedidos.estado', $entregado), ['estado' => 'Cancelado'])
            ->assertSessionHas('error');
        $this->assertSame('Entregado', $entregado->fresh()->estado);

        // Pagado se cancela y devuelve stock
        $this->actingAs($this->admin)->patch(route('admin.pedidos.estado', $pagado), ['estado' => 'Cancelado'])
            ->assertSessionHas('exito');
        $this->assertSame($stockAntes + $linea->cantidad, ProductoTalla::where('producto_id', $linea->producto_id)->where('talla', $linea->talla)->value('stock'));
    }

    public function test_abastecimiento_seeder_crea_3_lotes_multi_proveedor(): void
    {
        $stockAntes = $this->stock('JOR-RET4-BLK', 43);
        $stockPendienteAntes = $this->stock('ADI-CMP-00S', 43);

        $this->seed(AbastecimientoSeeder::class);

        $lotes = OrdenAbastecimiento::with(['detalles.talla', 'proveedor'])->orderBy('codigo_lote')->get();
        $this->assertSame(['LOT-0001', 'LOT-0002', 'LOT-0003'], $lotes->pluck('codigo_lote')->all());
        $this->assertSame(['Recibido', 'Recibido', 'Pendiente'], $lotes->pluck('estado')->all());

        // Recibidos de proveedores distintos
        $recibidos = $lotes->where('estado', 'Recibido');
        $this->assertSame(2, $recibidos->pluck('proveedor_id')->unique()->count());
        $recibidos->each(fn ($lote) => $this->assertNotNull($lote->fecha_recepcion));

        // Mismo modelo con dos costos distintos
        $jordan = Producto::where('sku', 'JOR-RET4-BLK')->value('id');
        $compras = $recibidos->flatMap(fn ($lote) => $lote->detalles
            ->filter(fn ($d) => $d->talla->producto_id === $jordan)
            ->map(fn ($d) => ['proveedor' => $lote->proveedor_id, 'costo' => (float) $d->costo_unitario]));
        $this->assertSame(2, $compras->pluck('proveedor')->unique()->count());
        $this->assertSame(2, $compras->pluck('costo')->unique()->count());

        // Inversión igual a la suma de filas
        $lotes->each(fn ($lote) => $this->assertEqualsWithDelta((float) $lote->detalles->sum('subtotal'), (float) $lote->costo_total, 0.001));

        // Solo los recibidos suman stock
        $this->assertSame($stockAntes + 6, $this->stock('JOR-RET4-BLK', 43));
        $this->assertSame($stockPendienteAntes, $this->stock('ADI-CMP-00S', 43));

        // Pendiente multi-talla listo para recibir en vivo
        $pendiente = $lotes->firstWhere('estado', 'Pendiente');
        $this->assertGreaterThanOrEqual(3, $pendiente->detalles->count());
        $this->actingAs($this->admin)->patch(route('admin.abastecimiento.recibir', $pendiente))->assertSessionHas('exito');
        $this->assertSame($stockPendienteAntes + 8, $this->stock('ADI-CMP-00S', 43));

        // El siguiente código continúa la serie
        $this->actingAs($this->admin)->get(route('admin.abastecimiento.create'))->assertOk()->assertSee('LOT-0004');
    }

    // ---------- 2. Checkout y seguimiento ----------

    public function test_checkout_tiene_modal_de_confirmacion_final(): void
    {
        $this->actingAs($this->cliente)->get(route('checkout'))
            ->assertOk()
            ->assertSee('id="confirmarCompra"', false)
            ->assertSee('data-revisar', false)
            ->assertSee('data-confirmar-pedido', false)
            ->assertSee('Confirmar pedido');
    }

    public function test_tarjeta_debe_tener_exactamente_16_digitos(): void
    {
        $talla = ProductoTalla::where('stock', '>', 3)->with('producto')->first();
        $this->actingAs($this->cliente)->get(route('checkout'))->assertOk();

        // 13 dígitos válidos por Luhn
        $this->postJson(route('checkout.procesar'), [
            'metodo_pago' => 'Tarjeta',
            'tarjeta_numero' => '4222222222222',
            'tarjeta_titular' => 'Cliente Kixa',
            'tarjeta_vencimiento' => now()->addYear()->format('m/y'),
            'tarjeta_cvv' => '123',
            'token_compra' => session('checkout_token'),
            'items' => [['id' => $talla->producto->sku, 'talla' => $talla->talla, 'cantidad' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors(['tarjeta_numero' => 'El número de tarjeta debe tener 16 dígitos.']);

        $this->assertSame(0, Pedido::count());
    }

    public function test_contraentrega_muestra_por_cobrar_y_cobrado_al_entregar(): void
    {
        $this->seed(PedidoSeeder::class);
        $pendiente = Pedido::where('codigo_orden', 'PED-R5LS7U')->first();
        $entregado = Pedido::where('codigo_orden', 'PED-Q4N8ZD')->first();

        $this->assertSame('Por cobrar al entregar', $pendiente->estado_cobro);
        $this->assertSame('Cobrado al entregar', $entregado->estado_cobro);
        $this->assertNull(Pedido::where('metodo_pago', 'Tarjeta')->first()->estado_cobro);

        $this->actingAs($this->admin)->get(route('admin.pedidos.index'))
            ->assertOk()->assertSee('Por cobrar al entregar')->assertSee('Cobrado al entregar');

        // Enviado sigue por cobrar
        $this->actingAs($this->admin)->patch(route('admin.pedidos.estado', $pendiente), ['estado' => 'Enviado']);
        $this->assertSame('Por cobrar al entregar', $pendiente->fresh()->estado_cobro);
        $this->actingAs($this->admin)->patch(route('admin.pedidos.estado', $pendiente), ['estado' => 'Entregado']);
        $this->assertSame('Cobrado al entregar', $pendiente->fresh()->estado_cobro);
    }

    public function test_perfil_muestra_estado_como_etiqueta_sin_banner(): void
    {
        $this->seed(PedidoSeeder::class);

        // Etiquetas de estado sin banner duplicado
        $this->actingAs($this->cliente)->get(route('perfil', 'pedidos'))
            ->assertOk()
            ->assertSee('Entregado')
            ->assertSee('Enviado')
            ->assertDontSee('Tu pedido ha sido entregado')
            ->assertDontSee('Tu pedido está en camino');

        // Contraentrega conserva su etiqueta discreta
        $junior = User::where('email', 'junior@kixa.com')->first();
        $this->actingAs($junior)->get(route('perfil', 'pedidos'))
            ->assertOk()
            ->assertSee('Por cobrar al entregar')
            ->assertDontSee('en efectivo al recibirlo');
    }

    // ---------- 3. Abastecimiento ----------

    public function test_formulario_de_lote_tiene_guardia_de_salida_y_acceso_a_producto_nuevo(): void
    {
        $this->actingAs($this->admin)->get(route('admin.abastecimiento.create'))
            ->assertOk()
            ->assertSee('data-form-lote', false)
            ->assertSee('id="kx-confirmar"', false)
            ->assertSee('¿El modelo aún no existe en catálogo?')
            ->assertSee('href="'.route('admin.productos.create').'" target="_blank"', false);
    }

    public function test_recibir_y_cancelar_lote_piden_confirmacion(): void
    {
        $this->seed(AbastecimientoSeeder::class);

        $html = $this->actingAs($this->admin)->get(route('admin.abastecimiento.index'))->assertOk()->getContent();

        $this->assertStringContainsString('data-confirmar-titulo="Confirmar recepción"', $html);
        $this->assertStringContainsString('data-confirmar-titulo="¿Cancelar el lote?"', $html);
    }

    // ---------- 4. Dashboard y validaciones ----------

    public function test_dashboard_muestra_top_5_mas_vendidos_sin_cancelados(): void
    {
        $this->seed(PedidoSeeder::class);

        $respuesta = $this->actingAs($this->admin)->get(route('admin.home'))->assertOk()->assertSee('Más vendidos');
        $top = $respuesta->viewData('masVendidos');

        $this->assertCount(5, $top);
        $this->assertSame([3, 2, 2, 2, 2], $top->pluck('pares_vendidos')->map(fn ($p) => (int) $p)->all());
        $this->assertSame(['ADI-F50-MSI', 'ADI-CMP-00S', 'JOR-RET4-BLK', 'NIK-TMP10-ELT', 'PUM-ULT5-ULT'], $top->pluck('sku')->all());
        $this->assertNotContains('VAN-KNU-SKL', $top->pluck('sku')->all());

        // Las variables previas siguen disponibles
        $respuesta->assertViewHas('totalVentas')->assertViewHas('grafico')->assertViewHas('pedidosRecientes');

        // Cancelar un pedido lo saca del ranking
        $this->actingAs($this->admin)->patch(route('admin.pedidos.estado', Pedido::where('codigo_orden', 'PED-Y9FD4K')->first()), ['estado' => 'Cancelado']);
        $top = $this->actingAs($this->admin)->get(route('admin.home'))->viewData('masVendidos');
        $this->assertNotContains('JOR-RET4-BLK', $top->pluck('sku')->all());
    }

    public function test_categoria_limita_el_slug_a_60_caracteres(): void
    {
        $this->actingAs($this->admin)->post(route('admin.categorias.store'), ['nombre' => 'Larga', 'slug' => str_repeat('a', 61)])
            ->assertSessionHasErrors(['slug' => 'El slug no puede superar los 60 caracteres.']);

        $this->actingAs($this->admin)->post(route('admin.categorias.store'), ['nombre' => 'Exacta', 'slug' => str_repeat('b', 60)])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('categorias', ['slug' => str_repeat('b', 60)]);
    }

    public function test_subcategoria_solo_acepta_disciplinas_de_la_lista(): void
    {
        foreach (['futbol', 'tenis', 'running', 'urbano', 'basquet', 'training'] as $clave) {
            $this->assertArrayHasKey($clave, Producto::SUBCATEGORIAS);
        }

        $this->actingAs($this->admin)->get(route('admin.productos.create'))
            ->assertOk()
            ->assertSee('<select id="subcategoria" name="subcategoria"', false)
            ->assertSee('Fútbol')
            ->assertSee('Tenis');

        $this->actingAs($this->admin)->post(route('admin.productos.store'), $this->datosProducto(['subcategoria' => 'Hombre']))
            ->assertSessionHasErrors('subcategoria');

        $this->actingAs($this->admin)->post(route('admin.productos.store'), $this->datosProducto(['subcategoria' => 'tenis']))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('productos', ['nombre' => 'Modelo Demo Tenis', 'subcategoria' => 'tenis']);

        // Ningún producto del seeder queda fuera de la lista
        $this->assertSame(0, Producto::whereNotIn('subcategoria', array_keys(Producto::SUBCATEGORIAS))->count());
    }

    public function test_cambiar_logo_borra_el_anterior_subido_pero_no_el_del_seeder(): void
    {
        $marca = Marca::where('slug', 'nike')->first();
        $logoSeeder = $marca->logo;

        $this->actingAs($this->admin)->put(route('admin.marcas.update', $marca), [
            'nombre' => 'Nike', 'activo' => 1, 'logo_archivo' => UploadedFile::fake()->image('nuevo.png'),
        ])->assertSessionHasNoErrors();
        $primerLogo = $marca->fresh()->logo;

        $this->travel(5)->seconds();
        $this->actingAs($this->admin)->put(route('admin.marcas.update', $marca), [
            'nombre' => 'Nike', 'activo' => 1, 'logo_archivo' => UploadedFile::fake()->image('otro.png'),
        ])->assertSessionHasNoErrors();
        $segundoLogo = $marca->fresh()->logo;

        try {
            $this->assertNotSame($primerLogo, $segundoLogo);
            $this->assertFileExists(public_path($logoSeeder));
            $this->assertFileDoesNotExist(public_path($primerLogo));
            $this->assertFileExists(public_path($segundoLogo));
        } finally {
            File::delete([public_path($primerLogo), public_path($segundoLogo)]);
        }
    }

    // ---------- Ayudantes ----------

    private function stock(string $sku, float $talla): int
    {
        return (int) ProductoTalla::whereHas('producto', fn ($q) => $q->where('sku', $sku))->where('talla', $talla)->value('stock');
    }

    private function datosProducto(array $extra = []): array
    {
        return array_merge([
            'categoria_id' => Categoria::where('slug', 'deporte')->value('id'),
            'marca_id' => Marca::where('slug', 'nike')->value('id'),
            'nombre' => 'Modelo Demo Tenis',
            'precio' => 199.90,
            'activo' => 1,
            'tallas' => [['talla' => 40, 'stock' => 0]],
        ], $extra);
    }
}
