<?php

namespace Tests\Feature;

use App\Http\Controllers\CarritoController;
use App\Models\Marca;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\ProductoTalla;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PedidoSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

// Roles con Spatie Laravel Permission, simulador de pago con tarjeta (Luhn) y limpieza de imágenes.
class RolesYPagoTest extends TestCase
{
    use RefreshDatabase;

    private const TARJETA_VISA = '4242 4242 4242 4242';

    private User $admin;

    private User $cliente;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@kixa.com')->first();
        $this->cliente = User::where('email', 'cliente@kixa.com')->first();
    }

    // ---------- Roles con Spatie ----------

    public function test_roles_viven_en_tablas_de_spatie_y_users_ya_no_tiene_rol_id(): void
    {
        $this->assertFalse(Schema::hasColumn('users', 'rol_id'));
        $this->assertTrue(Schema::hasTable('model_has_roles'));
        $this->assertEqualsCanonicalizing(['admin', 'cliente'], Role::pluck('name')->all());

        $this->assertTrue($this->admin->hasRole('admin'));
        $this->assertTrue($this->admin->esAdmin());
        $this->assertTrue($this->cliente->hasRole('cliente'));
        $this->assertFalse($this->cliente->esAdmin());
        $this->assertDatabaseHas('model_has_roles', ['model_id' => $this->cliente->id, 'model_type' => User::class]);
    }

    public function test_scope_role_cuenta_solo_clientes_en_el_dashboard(): void
    {
        User::factory()->count(2)->create(); // la factory asigna el rol cliente

        // 6 clientes del seeder + 2 de la factory; los 2 admins no cuentan como clientes.
        $this->assertSame(8, User::role('cliente')->count());
        $this->assertSame(2, User::role('admin')->count());

        $this->actingAs($this->admin)->get(route('admin.home'))
            ->assertOk()
            ->assertViewHas('totalClientes', 8)
            ->assertSee('admin'); // nombre del rol en el sidebar (getRoleNames)
    }

    public function test_seeder_crea_dos_admins_y_clientes_de_demostracion_que_pueden_ingresar(): void
    {
        $this->assertEqualsCanonicalizing(
            ['admin@kixa.com', 'chambergo@kixa.com'],
            User::role('admin')->pluck('email')->all()
        );
        $this->assertEqualsCanonicalizing(
            ['cliente@kixa.com', 'junior@kixa.com', 'victor@kixa.com', 'maria@kixa.com', 'messi@kixa.com', 'musiala@kixa.com'],
            User::role('cliente')->pluck('email')->all()
        );

        // El segundo admin entra al panel con su clave del seeder (aunque escriba el correo con mayúscula: Fortify lo pasa a minúsculas).
        $this->post('/login', ['email' => 'Chambergo@kixa.com', 'password' => 'admin123']);
        $this->assertAuthenticatedAs(User::where('email', 'chambergo@kixa.com')->first());
        $this->get(route('admin.home'))->assertOk();

        // El seeder es idempotente: volver a correrlo no duplica usuarios.
        $this->seed(UserSeeder::class);
        $this->assertSame(8, User::count());
    }

    public function test_registro_con_fortify_asigna_rol_cliente(): void
    {
        $this->post('/register', [
            'name' => 'Nueva Clienta',
            'email' => 'nueva@kixa.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('home'));

        $usuario = User::where('email', 'nueva@kixa.com')->first();
        $this->assertTrue($usuario->hasRole('cliente'));
        $this->assertFalse($usuario->esAdmin());

        // AdminMiddleware lo sigue sacando del panel
        $this->actingAs($usuario)->get('/admin')->assertRedirect(route('home'));
    }

    public function test_cambiar_rol_con_spatie_da_o_quita_acceso_al_panel(): void
    {
        $this->actingAs($this->cliente)->get('/admin')->assertRedirect(route('home'));

        $this->cliente->syncRoles(['admin']);
        $this->actingAs($this->cliente->fresh())->get('/admin')->assertOk();
    }

    // ---------- Simulador de pago: Luhn, vencimiento y CVV ----------

    public function test_algoritmo_de_luhn(): void
    {
        $this->assertTrue(CarritoController::pasaLuhn('4242424242424242'));  // Visa de prueba
        $this->assertTrue(CarritoController::pasaLuhn('5555555555554444'));  // Mastercard de prueba
        $this->assertTrue(CarritoController::pasaLuhn('378282246310005'));   // Amex (15 dígitos)
        $this->assertFalse(CarritoController::pasaLuhn('4242424242424241'));
        $this->assertFalse(CarritoController::pasaLuhn('1234567812345678'));
        $this->assertFalse(CarritoController::pasaLuhn('4242abcd42424242'));
    }

    public function test_vencimiento_de_tarjeta(): void
    {
        $this->assertTrue(CarritoController::tarjetaVigente(now()->format('m/y'))); // vale hasta fin de este mes
        $this->assertTrue(CarritoController::tarjetaVigente(now()->addYears(2)->format('m/y')));
        $this->assertFalse(CarritoController::tarjetaVigente(now()->subMonthNoOverflow()->format('m/y')));
        $this->assertFalse(CarritoController::tarjetaVigente('13/30'));
        $this->assertFalse(CarritoController::tarjetaVigente('1/30'));
    }

    public function test_pago_con_tarjeta_valida_crea_pedido_pagado_y_guarda_solo_ultimos_4(): void
    {
        $talla = ProductoTalla::where('stock', '>', 2)->first();
        $stockInicial = $talla->stock;

        $this->comprar($talla, $this->datosTarjeta())
            ->assertOk()->assertJson(['exito' => true]);

        $pedido = Pedido::where('user_id', $this->cliente->id)->first();
        $this->assertSame('Tarjeta', $pedido->metodo_pago);
        $this->assertSame('Pagado', $pedido->estado);
        $this->assertSame('4242', $pedido->tarjeta_ultimos4);
        $this->assertSame('Tarjeta •••• 4242', $pedido->metodo_pago_detalle);
        $this->assertSame($stockInicial - 1, $talla->fresh()->stock);

        // Ni el número completo ni el CVV quedan en la BD
        $fila = json_encode(\DB::table('pedidos')->where('id', $pedido->id)->first());
        $this->assertStringNotContainsString('4242424242424242', $fila);
        $this->assertStringNotContainsString('"123"', $fila);

        $this->actingAs($this->cliente)->get('/perfil/pedidos')->assertSee('Tarjeta •••• 4242');
    }

    public function test_tarjeta_que_no_pasa_luhn_es_rechazada(): void
    {
        $talla = ProductoTalla::where('stock', '>', 2)->first();

        $this->comprar($talla, $this->datosTarjeta(['tarjeta_numero' => '4242 4242 4242 4241']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tarjeta_numero' => 'El número de tarjeta no es válido.']);

        $this->assertSame(0, Pedido::count());
    }

    public function test_tarjeta_vencida_cvv_invalido_o_sin_titular_son_rechazados(): void
    {
        $talla = ProductoTalla::where('stock', '>', 2)->first();

        $this->comprar($talla, $this->datosTarjeta(['tarjeta_vencimiento' => now()->subMonthNoOverflow()->format('m/y')]))
            ->assertStatus(422)->assertJsonValidationErrors(['tarjeta_vencimiento' => 'La tarjeta está vencida.']);

        $this->comprar($talla, $this->datosTarjeta(['tarjeta_vencimiento' => '2030-01']))
            ->assertStatus(422)->assertJsonValidationErrors('tarjeta_vencimiento');

        $this->comprar($talla, $this->datosTarjeta(['tarjeta_cvv' => '12']))
            ->assertStatus(422)->assertJsonValidationErrors('tarjeta_cvv');

        $this->comprar($talla, $this->datosTarjeta(['tarjeta_cvv' => '12345']))
            ->assertStatus(422)->assertJsonValidationErrors('tarjeta_cvv');

        $this->comprar($talla, $this->datosTarjeta(['tarjeta_titular' => '']))
            ->assertStatus(422)->assertJsonValidationErrors('tarjeta_titular');

        $this->assertSame(0, Pedido::count());
    }

    public function test_contraentrega_no_pide_tarjeta_y_queda_pendiente(): void
    {
        $talla = ProductoTalla::where('stock', '>', 2)->first();

        $this->comprar($talla, ['metodo_pago' => 'Contraentrega'])->assertOk();

        $pedido = Pedido::first();
        $this->assertSame('Pendiente', $pedido->estado);
        $this->assertNull($pedido->tarjeta_ultimos4);
        $this->assertSame('Contraentrega', $pedido->metodo_pago_detalle);
    }

    public function test_yape_u_otros_metodos_ya_no_se_aceptan(): void
    {
        $talla = ProductoTalla::where('stock', '>', 2)->first();

        $this->comprar($talla, ['metodo_pago' => 'Yape'])
            ->assertStatus(422)->assertJsonValidationErrors('metodo_pago');

        $this->assertSame(0, Pedido::count());
    }

    public function test_checkout_muestra_tarjeta_y_contraentrega_sin_yape(): void
    {
        $this->actingAs($this->cliente)->get(route('checkout'))
            ->assertOk()
            ->assertSee('Tarjeta de Crédito / Débito')
            ->assertSee('Contraentrega (Efectivo)')
            ->assertSee('id="procesandoPago"', false)
            ->assertDontSee('Yape');

        $this->assertFileDoesNotExist(public_path('images/payments/yape.jpg'));
    }

    // ---------- Imágenes, favicon y logos ----------

    public function test_favicon_en_ambos_layouts_y_archivos_muertos_eliminados(): void
    {
        // Tienda clara y admin oscuro, con caché rota
        $this->get(route('home'))->assertOk()->assertSee('images/ui/favicon-tienda.png?v=3');
        $this->actingAs($this->admin)->get(route('admin.home'))->assertOk()
            ->assertSee('images/ui/favicon-admin.png?v=3')->assertDontSee('favicon-tienda.png');
        $this->assertFileExists(public_path('images/ui/favicon-tienda.png'));
        $this->assertFileExists(public_path('images/ui/favicon-admin.png'));
        // favicon.ico ya no está vacío
        $this->assertGreaterThan(0, filesize(public_path('favicon.ico')));

        $this->assertFileDoesNotExist(public_path('images/banners/fondo-contacto.jpg'));
        $this->assertDirectoryDoesNotExist(public_path('images/lanzamientos'));
    }

    public function test_seeder_asigna_logos_existentes_a_sus_marcas(): void
    {
        $esperados = [
            'Nike' => 'images/brands/nike-logo.png',
            'Jordan' => 'images/brands/jordan-logo.webp',
            'Adidas' => 'images/brands/adidas-logo.png',
            'Puma' => 'images/brands/puma-logo.png',
            'Umbro' => 'images/brands/umbro-logo.png',
        ];

        foreach ($esperados as $nombre => $logo) {
            $this->assertSame($logo, Marca::where('nombre', $nombre)->value('logo'));
            $this->assertFileExists(public_path($logo));
        }

        $this->actingAs($this->admin)->get(route('admin.marcas.index'))
            ->assertOk()
            ->assertSee('bg-white/95', false)
            ->assertSee('images/brands/nike-logo.png');
    }

    public function test_imagenes_pesadas_en_webp_y_pdf_conserva_logo_jpg(): void
    {
        // Favicons redondeados de 64x64
        foreach (['tienda', 'admin'] as $tipo) {
            $this->assertSame([64, 64], array_slice(getimagesize(public_path("images/ui/favicon-$tipo.png")), 0, 2));
        }
        // DomPDF sigue usando el logo JPG
        $this->assertFileExists(public_path('images/ui/web.jpg'));

        // Sin JPG/PNG en banners, fondos y productos
        foreach (['banners', 'ui/backgrounds', 'products'] as $carpeta) {
            $viejas = collect(File::allFiles(public_path("images/$carpeta")))
                ->reject(fn ($f) => str_contains($f->getPathname(), 'uploads'))
                ->filter(fn ($f) => in_array(strtolower($f->getExtension()), ['jpg', 'jpeg', 'png']));
            $this->assertCount(0, $viejas, "Quedan JPG/PNG en $carpeta");
        }

        // Cada producto sembrado tiene su imagen física
        Producto::all()->each(fn ($p) => $this->assertFileExists(public_path($p->imagen)));
    }

    public function test_seeder_carga_los_13_modelos_nuevos_con_galeria_y_stock_critico(): void
    {
        $nuevos = Producto::with(['categoria', 'tallas'])->whereNotNull('galeria_imagenes')
            ->whereHas('categoria', fn ($c) => $c->whereIn('slug', ['hombre', 'deporte']))->get();

        $this->assertCount(13, $nuevos);
        $this->assertSame(
            ['futbol' => 7, 'running' => 2, 'training' => 1, 'urbano' => 3],
            $nuevos->countBy('subcategoria')->sortKeys()->all()
        );
        $this->assertCount(3, $nuevos->where('categoria.slug', 'hombre'));

        foreach ($nuevos as $producto) {
            $this->assertTrue($producto->destacado);
            $this->assertStringEndsWith('-1.webp', $producto->imagen);
            foreach ($producto->galeria_imagenes as $ruta) {
                $this->assertFileExists(public_path($ruta));
            }
            $this->assertTrue($producto->tallas->contains(fn ($t) => $t->stock <= ProductoTalla::STOCK_CRITICO));
        }
    }

    public function test_pedidos_de_demostracion_incluyen_a_los_clientes_nuevos(): void
    {
        $this->seed(PedidoSeeder::class);

        foreach (['messi@kixa.com', 'musiala@kixa.com'] as $email) {
            $pedidos = User::where('email', $email)->firstOrFail()->pedidos;

            $this->assertCount(4, $pedidos);
            $this->assertEqualsCanonicalizing(['Entregado', 'Pagado'], $pedidos->pluck('estado')->unique()->values()->all());
        }

        $this->assertSame(0, ProductoTalla::where('stock', '<', 0)->count());
    }

    public function test_seeder_carga_los_modelos_de_mujer_y_ninos_con_sus_tallas(): void
    {
        // sku => categoría, precio, destacado, talla mínima, máxima, fotos extra
        $esperados = [
            'NIK-DNK-ROSE' => ['mujer', 389, true, 35, 39, 2],
            'ADI-GZB-PNK' => ['mujer', 379, true, 35, 39, 2],
            'PUM-PLR-MOD' => ['mujer', 329, true, 35, 39, 2],
            'NIK-AM90-FUT' => ['mujer', 419, false, 35, 39, 2],
            'PUM-VEL3-WMN' => ['mujer', 369, false, 35, 39, 2],
            'LAC-L003-WMN' => ['mujer', 399, false, 35, 39, 1],
            'ADI-F50-KID' => ['ninos', 199, false, 30, 35, 2],
            'NIK-MRC16-KID' => ['ninos', 219, false, 30, 35, 1],
            'PUM-CAR2-JR' => ['ninos', 169, false, 28, 34, 1],
            'NIK-BRGH-PNK' => ['ninos', 229, false, 29, 35, 2],
        ];

        foreach ($esperados as $sku => [$slug, $precio, $destacado, $desde, $hasta, $extras]) {
            $producto = Producto::with(['categoria', 'tallas'])->where('sku', $sku)->firstOrFail();
            $tallas = $producto->tallas->map(fn ($t) => (int) $t->talla)->sort()->values()->all();

            $this->assertSame($slug, $producto->categoria->slug);
            $this->assertSame((float) $precio, (float) $producto->precio);
            $this->assertSame($destacado, $producto->destacado);
            $this->assertSame(range($desde, $hasta), $tallas);
            $this->assertTrue($producto->tallas->every(fn ($t) => $t->stock >= 2 && $t->stock <= 10));
            $this->assertCount($extras, $producto->galeria_imagenes);
            foreach ([$producto->imagen, ...$producto->galeria_imagenes] as $ruta) {
                $this->assertFileExists(public_path($ruta));
            }
        }
    }

    // ---------- Ayudantes ----------

    private function datosTarjeta(array $extra = []): array
    {
        return array_merge([
            'metodo_pago' => 'Tarjeta',
            'tarjeta_numero' => self::TARJETA_VISA,
            'tarjeta_titular' => 'Cliente Kixa',
            'tarjeta_vencimiento' => now()->addYear()->format('m/y'),
            'tarjeta_cvv' => '123',
        ], $extra);
    }

    // Abre el checkout (genera el token de un solo uso) y envía la compra de 1 par.
    private function comprar(ProductoTalla $talla, array $datos)
    {
        $this->actingAs($this->cliente)->get(route('checkout'))->assertOk();

        return $this->postJson(route('checkout.procesar'), array_merge([
            'token_compra' => session('checkout_token'),
            'direccion_envio' => 'Av. Los Frutales 123, Santa Anita',
            'items' => [['id' => $talla->producto->sku, 'talla' => $talla->talla, 'cantidad' => 1]],
        ], $datos));
    }
}
