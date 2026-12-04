<?php

namespace Tests\Feature;

use App\Models\DetallePedido;
use App\Models\Marca;
use App\Models\OrdenAbastecimiento;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\ProductoTalla;
use App\Models\Proveedor;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

// Auditoría de seguridad OWASP (Semana 15)
class SeguridadTest extends TestCase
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

    // Pedido del cliente del seeder
    private function crearPedido(User $dueno): Pedido
    {
        $talla = ProductoTalla::where('stock', '>', 0)->first();

        $pedido = Pedido::create([
            'user_id' => $dueno->id, 'codigo_orden' => 'PED-SEG001', 'subtotal' => 84.75,
            'igv' => 15.25, 'total' => 100, 'estado' => 'Pagado', 'direccion_envio' => 'Av. Lima 123',
            'metodo_pago' => 'Tarjeta', 'tarjeta_ultimos4' => '4242',
        ]);

        DetallePedido::create([
            'pedido_id' => $pedido->id, 'producto_id' => $talla->producto_id, 'talla' => $talla->talla,
            'cantidad' => 1, 'precio_unitario' => 100, 'subtotal' => 100,
        ]);

        return $pedido;
    }

    // ---------- Cabeceras HTTP ----------

    public function test_respuestas_incluyen_cabeceras_de_seguridad(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            // HSTS solo en producción
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_y_https_se_activan_solo_en_produccion(): void
    {
        $this->app['env'] = 'production';

        $this->get(route('home'))
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    // ---------- Autorización ----------

    public function test_cliente_no_entra_a_ninguna_ruta_admin(): void
    {
        $rutas = [
            route('admin.home'),
            route('admin.categorias.index'),
            route('admin.productos.index'),
            route('admin.proveedores.index'),
            route('admin.marcas.index'),
            route('admin.clientes.index'),
            route('admin.pedidos.index'),
            route('admin.abastecimiento.index'),
        ];

        foreach ($rutas as $ruta) {
            $this->actingAs($this->cliente)->get($ruta)->assertRedirect(route('home'));
        }

        // Tampoco puede escribir en el panel
        $this->actingAs($this->cliente)
            ->post(route('admin.categorias.store'), ['nombre' => 'Hackeada'])
            ->assertRedirect(route('home'));
        $this->assertDatabaseMissing('categorias', ['nombre' => 'Hackeada']);
    }

    public function test_invitado_es_enviado_al_login_desde_el_panel(): void
    {
        $this->get(route('admin.home'))->assertRedirect(route('login'));
    }

    public function test_cliente_recibe_403_en_la_guia_pdf_de_abastecimiento(): void
    {
        $talla = ProductoTalla::first();
        $this->actingAs($this->admin)->post(route('admin.abastecimiento.store'), [
            'proveedor_id' => Proveedor::activos()->whereHas('marcas', fn ($q) => $q->whereKey($talla->producto->marca_id))->value('id'),
            'items' => [['producto_talla_id' => $talla->id, 'cantidad' => 6, 'costo_unitario' => 1]],
        ]);
        $orden = OrdenAbastecimiento::firstOrFail();

        $this->actingAs($this->cliente)->get(route('admin.abastecimiento.guia', $orden))->assertForbidden();
    }

    public function test_cliente_no_puede_ver_la_boleta_de_otro_usuario(): void
    {
        $pedido = $this->crearPedido($this->cliente);
        $intruso = User::factory()->create();
        $intruso->assignRole('cliente');

        $this->actingAs($intruso)->get(route('pedidos.boleta', $pedido))->assertForbidden();
        $this->get(route('pedidos.boleta', $pedido))->assertForbidden();
    }

    public function test_dueno_si_puede_ver_su_boleta(): void
    {
        $pedido = $this->crearPedido($this->cliente);

        $this->actingAs($this->cliente)->get(route('pedidos.boleta', $pedido))->assertOk();
    }

    // ---------- Subida de archivos ----------

    public function test_avatar_rechaza_archivos_php_y_txt(): void
    {
        foreach (['shell.php' => 'application/x-php', 'notas.txt' => 'text/plain'] as $nombre => $mime) {
            $this->actingAs($this->cliente)->put(route('perfil.update'), [
                'name' => $this->cliente->name,
                'email' => $this->cliente->email,
                'avatar' => UploadedFile::fake()->create($nombre, 10, $mime),
            ])->assertSessionHasErrors('avatar');
        }

        $this->assertNull($this->cliente->fresh()->avatar);
    }

    public function test_logo_de_marca_rechaza_svg_y_php(): void
    {
        $marca = Marca::first();

        foreach (['logo.svg' => 'image/svg+xml', 'logo.php' => 'application/x-php'] as $nombre => $mime) {
            $this->actingAs($this->admin)->put(route('admin.marcas.update', $marca), [
                'nombre' => $marca->nombre,
                'logo_archivo' => UploadedFile::fake()->create($nombre, 5, $mime),
            ])->assertSessionHasErrors('logo_archivo');
        }
    }

    public function test_producto_rechaza_ruta_de_imagen_fuera_de_images(): void
    {
        $producto = Producto::with('tallas')->first();
        $datos = [
            'categoria_id' => $producto->categoria_id,
            'marca_id' => $producto->marca_id,
            'nombre' => $producto->nombre,
            'precio' => $producto->precio,
            'tallas' => [['talla' => 40, 'stock' => 5]],
        ];

        foreach (['../.env', 'images/../../.env', 'javascript:alert(1)', 'images/products/x.php'] as $ruta) {
            $this->actingAs($this->admin)
                ->put(route('admin.productos.update', $producto), $datos + ['imagen' => $ruta])
                ->assertSessionHasErrors('imagen');
        }
    }

    // ---------- Contraseñas ----------

    public function test_registro_rechaza_contrasenas_debiles(): void
    {
        foreach (['abcdefgh', '12345678', 'ab12'] as $clave) {
            $this->post(route('register.store'), [
                'name' => 'Cliente Débil',
                'email' => "debil{$clave}@kixa.com",
                'password' => $clave,
                'password_confirmation' => $clave,
            ])->assertSessionHasErrors('password');
        }

        $this->assertDatabaseMissing('users', ['name' => 'Cliente Débil']);
    }

    public function test_cambio_de_clave_rechaza_contrasena_sin_numeros(): void
    {
        $this->actingAs($this->cliente)->put(route('perfil.password'), [
            'password_actual' => 'cliente123',
            'password' => 'soloLetras',
            'password_confirmation' => 'soloLetras',
        ])->assertSessionHasErrors('password');
    }

    public function test_credenciales_del_seeder_siguen_funcionando(): void
    {
        $this->post(route('login.store'), ['email' => 'admin@kixa.com', 'password' => 'admin123'])
            ->assertRedirect(route('admin.home'));
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_la_clave_actual_no_se_guarda_en_la_sesion(): void
    {
        $this->actingAs($this->cliente)->from(route('perfil'))->put(route('perfil.password'), [
            'password_actual' => 'claveIncorrecta1',
            'password' => 'nuevaClave123',
            'password_confirmation' => 'nuevaClave123',
        ])->assertSessionHasErrors('password_actual');

        $this->assertNull(session()->getOldInput('password_actual'));
        $this->assertNull(session()->getOldInput('password'));
    }

    // ---------- Rate limiting ----------

    public function test_registro_bloquea_tras_cinco_intentos_por_minuto(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('register.store'), ['email' => 'no-valido'])->assertStatus(302);
        }

        $this->post(route('register.store'), ['email' => 'no-valido'])->assertStatus(429);
    }

    public function test_cambio_de_clave_bloquea_fuerza_bruta(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($this->cliente)->put(route('perfil.password'), ['password_actual' => "mala{$i}"]);
        }

        $this->actingAs($this->cliente)->put(route('perfil.password'), ['password_actual' => 'mala'])->assertStatus(429);
    }

    // ---------- Inyección y entradas manipuladas ----------

    public function test_checkout_no_acepta_el_id_numerico_del_producto(): void
    {
        $talla = ProductoTalla::where('stock', '>', 0)->first();
        $this->actingAs($this->cliente)->get(route('checkout'));

        $this->actingAs($this->cliente)->postJson(route('checkout.procesar'), [
            'token_compra' => session('checkout_token'),
            'metodo_pago' => 'Contraentrega',
            'items' => [['id' => (string) $talla->producto_id, 'talla' => $talla->talla, 'cantidad' => 1]],
        ])->assertStatus(422);

        $this->assertDatabaseCount('pedidos', 0);
    }

    public function test_buscador_y_filtros_resisten_inyeccion_y_arreglos(): void
    {
        $this->get('/catalogo/todos?buscar='.urlencode("' OR 1=1 --"))->assertOk();
        $this->get('/catalogo/todos?buscar=%25%25%25')->assertOk();
        $this->get('/catalogo/todos?orden[]=x&marca[]=Nike&talla[]=40')->assertOk();
    }

    public function test_busqueda_se_muestra_escapada_contra_xss(): void
    {
        $this->get('/catalogo/todos?buscar='.urlencode('<script>alert(1)</script>'))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false);
    }
}
