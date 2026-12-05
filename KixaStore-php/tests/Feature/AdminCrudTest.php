<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Marca;
use App\Models\OrdenAbastecimiento;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\ProductoTalla;
use App\Models\Proveedor;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminCrudTest extends TestCase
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

    // ---------- Mantenimiento 1: Categorías ----------

    public function test_listado_de_categorias_muestra_nombres_y_conteo_sin_ids(): void
    {
        $categoria = Categoria::withCount('productos')->where('slug', 'hombre')->first();

        $this->actingAs($this->admin)->get(route('admin.categorias.index'))
            ->assertOk()
            ->assertSee('Hombre')
            ->assertSee('Productos')
            ->assertDontSee('<th class="kx-th">ID</th>', false)
            ->assertSee((string) $categoria->productos_count);
    }

    public function test_admin_crea_categoria_y_genera_slug(): void
    {
        $this->actingAs($this->admin)->post(route('admin.categorias.store'), [
            'nombre' => 'Edición Limitada',
            'descripcion' => 'Lanzamientos exclusivos',
            'activo' => '1',
        ])->assertRedirect(route('admin.categorias.index'));

        $this->assertDatabaseHas('categorias', ['nombre' => 'Edición Limitada', 'slug' => 'edicion-limitada', 'activo' => true]);
    }

    public function test_crear_categoria_con_nombre_duplicado_falla(): void
    {
        $this->actingAs($this->admin)->post(route('admin.categorias.store'), ['nombre' => 'Hombre'])
            ->assertSessionHasErrors('nombre');
    }

    public function test_admin_edita_categoria(): void
    {
        $categoria = Categoria::where('slug', 'deporte')->first();

        $this->actingAs($this->admin)->get(route('admin.categorias.edit', $categoria))->assertOk()->assertSee('Deporte');

        $this->actingAs($this->admin)->put(route('admin.categorias.update', $categoria), [
            'nombre' => 'Deportes',
            'slug' => 'deporte',
            'descripcion' => 'Rendimiento',
            'activo' => '1',
        ])->assertRedirect(route('admin.categorias.index'));

        $this->assertDatabaseHas('categorias', ['slug' => 'deporte', 'nombre' => 'Deportes']);
    }

    public function test_admin_desactiva_categoria_sin_borrarla(): void
    {
        $categoria = Categoria::where('slug', 'mujer')->first();

        $this->actingAs($this->admin)->patch(route('admin.categorias.estado', $categoria))->assertRedirect();

        $this->assertFalse($categoria->fresh()->activo);
        $this->assertDatabaseHas('categorias', ['slug' => 'mujer']);
    }

    public function test_cliente_no_puede_entrar_a_los_mantenimientos(): void
    {
        $this->actingAs($this->cliente)->get(route('admin.categorias.index'))->assertRedirect(route('home'));
        $this->actingAs($this->cliente)->get(route('admin.productos.index'))->assertRedirect(route('home'));
    }

    // ---------- Mantenimiento 2: Productos ----------

    public function test_listado_de_productos_muestra_fk_por_nombre(): void
    {
        $producto = Producto::with(['categoria', 'proveedor'])->whereNotNull('proveedor_id')->orderBy('nombre')->first();

        $this->actingAs($this->admin)->get(route('admin.productos.index', ['buscar' => $producto->sku]))
            ->assertOk()
            ->assertSee($producto->categoria->nombre)
            ->assertSee($producto->proveedor->razon_social)
            ->assertSee($producto->sku);
    }

    public function test_buscador_y_filtro_de_productos(): void
    {
        $this->actingAs($this->admin)->get(route('admin.productos.index', ['marca' => 'Puma']))
            ->assertOk()
            ->assertDontSee('Retro 4 Black Cat');
    }

    public function test_formulario_de_producto_usa_selects_con_nombres(): void
    {
        $proveedor = Proveedor::first();

        $this->actingAs($this->admin)->get(route('admin.productos.create'))
            ->assertOk()
            ->assertSee('name="categoria_id"', false)
            ->assertSee('name="proveedor_id"', false)
            ->assertSee('name="marca_id"', false)
            ->assertSee('New Balance')
            ->assertSee('Hombre')
            ->assertSee($proveedor->razon_social);
    }

    public function test_admin_crea_producto_con_tallas(): void
    {
        $categoria = Categoria::where('slug', 'hombre')->first();
        $proveedor = Proveedor::first();

        $this->actingAs($this->admin)->post(route('admin.productos.store'), [
            'categoria_id' => $categoria->id,
            'proveedor_id' => $proveedor->id,
            'marca_id' => Marca::where('nombre', 'Nike')->value('id'),
            'nombre' => 'Nike Air Max Test',
            'sku' => 'nik-test-01',
            'precio' => 499.90,
            'imagen' => 'images/products/hombre/h1.webp',
            'activo' => '1',
            'tallas' => [
                ['talla' => 40, 'stock' => 5],
                ['talla' => 41, 'stock' => 0],
                ['talla' => '', 'stock' => 3],
            ],
        ])->assertRedirect(route('admin.productos.index'));

        $producto = Producto::where('sku', 'NIK-TEST-01')->first();
        $this->assertNotNull($producto);
        $this->assertSame('Air Max Test', $producto->modelo);
        // La columna de texto 'marca' queda sincronizada con la FK para el catálogo.
        $this->assertSame('Nike', $producto->marca);
        $this->assertSame('Nike', $producto->marca()->first()->nombre);
        $this->assertCount(2, $producto->tallas);
        $this->assertSame(5, $producto->tallas()->where('talla', 40)->value('stock'));
    }

    public function test_crear_producto_sin_categoria_falla(): void
    {
        $this->actingAs($this->admin)->post(route('admin.productos.store'), [
            'marca_id' => Marca::first()->id,
            'nombre' => 'Sin categoría',
            'sku' => 'SIN-CAT',
            'precio' => 100,
        ])->assertSessionHasErrors('categoria_id');
    }

    public function test_admin_edita_producto_y_actualiza_stock(): void
    {
        $producto = Producto::with('tallas')->first();
        $tallas = $producto->tallas->map(fn ($t) => ['talla' => (float) $t->talla, 'stock' => 7])->all();
        array_pop($tallas);

        $this->actingAs($this->admin)->get(route('admin.productos.edit', $producto))->assertOk()->assertSee($producto->sku);

        $this->actingAs($this->admin)->put(route('admin.productos.update', $producto), [
            'categoria_id' => $producto->categoria_id,
            'proveedor_id' => $producto->proveedor_id,
            'marca_id' => $producto->marca_id,
            'nombre' => $producto->nombre,
            'sku' => $producto->sku,
            'precio' => 999.00,
            'imagen' => $producto->imagen,
            'activo' => '1',
            'tallas' => $tallas,
        ])->assertRedirect(route('admin.productos.index'));

        $producto->refresh();
        $this->assertEquals(999.00, (float) $producto->precio);
        $this->assertCount(count($tallas), $producto->tallas);
        $this->assertTrue($producto->tallas->every(fn ($t) => $t->stock === 7));
    }

    public function test_admin_desactiva_producto(): void
    {
        $producto = Producto::first();

        $this->actingAs($this->admin)->patch(route('admin.productos.estado', $producto))->assertRedirect();

        $this->assertFalse($producto->fresh()->activo);
    }

    // ---------- Dashboard ----------

    public function test_dashboard_muestra_filtro_por_marca_y_nombre_sin_marca_repetida(): void
    {
        $this->actingAs($this->admin)->get(route('admin.home'))
            ->assertOk()
            ->assertSee('admin?marca=Jordan#alertas', false)
            ->assertSee('Alertas de Stock Crítico')
            ->assertDontSee('Jordan Jordan')
            ->assertDontSee('Nike Nike');
    }

    public function test_dashboard_limita_alertas_a_5_y_filtra_por_marca_en_el_servidor(): void
    {
        $respuesta = $this->actingAs($this->admin)->get(route('admin.home', ['marca' => 'Jordan']));
        $respuesta->assertOk();
        $alertas = $respuesta->viewData('alertas');
        $this->assertLessThanOrEqual(5, $alertas->count());
        $this->assertTrue($alertas->every(fn ($t) => $t->producto->marca === 'Jordan'));
    }

    public function test_abastecimiento_muestra_kpis_y_reponer_preselecciona_talla(): void
    {
        $respuesta = $this->actingAs($this->admin)->get(route('admin.abastecimiento.index'));
        $respuesta->assertOk()->assertSee('Más urgentes');
        $this->assertLessThanOrEqual(5, $respuesta->viewData('urgentes')->count());

        $talla = ProductoTalla::with('producto')->first();
        $this->actingAs($this->admin)
            ->get(route('admin.abastecimiento.create', ['producto' => $talla->producto->sku, 'talla' => $talla->talla]))
            ->assertOk()
            // Selects encadenados: el producto (por SKU) y su talla llegan preseleccionados.
            ->assertSee('value="'.$talla->producto->sku.'" selected', false)
            ->assertSee('value="'.$talla->id.'" selected', false)
            ->assertSee('Talla '.$talla->talla_etiqueta.' — Stock: '.$talla->stock);
    }

    public function test_abastecimiento_create_solo_lista_tallas_del_producto_elegido(): void
    {
        $producto = Producto::with('tallas')->first();
        $otraTalla = ProductoTalla::where('producto_id', '!=', $producto->id)->first();

        $respuesta = $this->actingAs($this->admin)->get(route('admin.abastecimiento.create', ['producto' => $producto->sku]));
        $respuesta->assertOk()
            ->assertSee('data-producto-abastecimiento', false)
            ->assertDontSee('<option value="'.$otraTalla->id.'"', false);
        // La primera fila del lote llega con el producto elegido y solo sus tallas.
        $this->assertCount($producto->tallas->count(), $respuesta->viewData('filas')[0]['tallas']);

        // Sin producto elegido, el select de tallas sale deshabilitado y vacío.
        $this->actingAs($this->admin)->get(route('admin.abastecimiento.create'))
            ->assertOk()->assertSee('Primero elige un producto');
    }

    // ---------- Restricción: el admin no compra ----------

    public function test_admin_no_puede_entrar_al_checkout(): void
    {
        $this->actingAs($this->admin)->get(route('checkout'))
            ->assertRedirect(route('carrito'))
            ->assertSessionHas('error');
    }

    public function test_admin_no_puede_procesar_compras(): void
    {
        $producto = Producto::first();

        $this->actingAs($this->admin)->postJson(route('checkout.procesar'), [
            'metodo_pago' => 'Contraentrega',
            'items' => [['id' => $producto->sku, 'talla' => 40, 'cantidad' => 1]],
        ])->assertForbidden()->assertJson(['exito' => false]);

        $this->assertSame(0, Pedido::count());
    }

    public function test_admin_ve_boton_gestionar_en_ficha_y_carrito(): void
    {
        $producto = Producto::first();

        $this->actingAs($this->admin)->get(route('producto.detalle', $producto->sku))
            ->assertOk()
            ->assertSee('Gestionar este producto en Panel Admin')
            ->assertDontSee('id="addBtn"', false);

        $this->actingAs($this->admin)->get(route('carrito'))
            ->assertOk()
            ->assertSee('Gestionar productos en Panel Admin')
            ->assertDontSee('Continuar con la compra');
    }

    public function test_cliente_sigue_viendo_boton_de_compra(): void
    {
        $producto = Producto::first();

        $this->actingAs($this->cliente)->get(route('producto.detalle', $producto->sku))
            ->assertOk()
            ->assertSee('id="addBtn"', false)
            ->assertDontSee('Gestionar este producto en Panel Admin');
    }

    // ---------- Mantenimiento 3: Proveedores ----------

    private function datosProveedor(array $extra = []): array
    {
        return array_merge([
            'razon_social' => 'Calzados Andinos S.A.C.',
            'ruc' => '20999888777',
            'contacto_nombre' => 'Ana Torres',
            'telefono' => '955444333',
            'correo' => 'ventas@andinos.pe',
            'direccion' => 'Av. Lima 123',
            'activo' => 1,
            'marcas' => Marca::where('nombre', 'Nike')->pluck('id')->all(),
        ], $extra);
    }

    public function test_listado_de_proveedores_muestra_datos_y_conteo_sin_ids(): void
    {
        $proveedor = Proveedor::withCount('productos')->first();

        $this->actingAs($this->admin)->get(route('admin.proveedores.index'))
            ->assertOk()
            ->assertSee($proveedor->razon_social)
            ->assertSee($proveedor->ruc)
            ->assertDontSee('<th class="kx-th">ID</th>', false);
    }

    public function test_listado_de_proveedores_resume_marcas_extra_en_badge(): void
    {
        foreach (['Asics', 'Fila', 'Reebok', 'Vans', 'Umbro'] as $nombre) {
            Marca::firstOrCreate(['nombre' => $nombre], ['slug' => Str::slug($nombre), 'activo' => true]);
        }
        $proveedor = Proveedor::where('razon_social', 'like', 'Equinox%')->first();
        $proveedor->marcas()->sync(Marca::pluck('id'));
        $marcas = Marca::orderBy('nombre')->pluck('nombre');
        $resto = $marcas->slice(3);

        $this->actingAs($this->admin)->get(route('admin.proveedores.index', ['buscar' => 'Equinox']))
            ->assertOk()
            ->assertSee($marcas->take(3)->all())
            ->assertSee('+'.$resto->count().' más')
            ->assertSee('title="'.$resto->join(', ').'"', false);
    }

    public function test_buscador_de_proveedores_filtra_por_razon_social_y_ruc(): void
    {
        $this->actingAs($this->admin)->get(route('admin.proveedores.index', ['buscar' => 'Equinox']))
            ->assertOk()->assertSee('Equinox International')->assertDontSee('Komax Perú');

        $this->actingAs($this->admin)->get(route('admin.proveedores.index', ['buscar' => '20100123453']))
            ->assertOk()->assertSee('Komax Perú')->assertDontSee('Equinox International');
    }

    public function test_admin_crea_proveedor(): void
    {
        $this->actingAs($this->admin)->post(route('admin.proveedores.store'), $this->datosProveedor())
            ->assertRedirect(route('admin.proveedores.index'));

        $this->assertDatabaseHas('proveedores', ['ruc' => '20999888777', 'razon_social' => 'Calzados Andinos S.A.C.', 'activo' => true]);
    }

    public function test_proveedor_valida_ruc_telefono_y_unicidad(): void
    {
        $existente = Proveedor::first();

        $this->actingAs($this->admin)->post(route('admin.proveedores.store'), $this->datosProveedor(['ruc' => '123']))
            ->assertSessionHasErrors('ruc');
        $this->actingAs($this->admin)->post(route('admin.proveedores.store'), $this->datosProveedor(['ruc' => $existente->ruc]))
            ->assertSessionHasErrors('ruc');
        $this->actingAs($this->admin)->post(route('admin.proveedores.store'), $this->datosProveedor(['telefono' => '12345']))
            ->assertSessionHasErrors('telefono');
        $this->actingAs($this->admin)->post(route('admin.proveedores.store'), $this->datosProveedor(['razon_social' => '']))
            ->assertSessionHasErrors('razon_social');
    }

    public function test_admin_edita_proveedor_por_ruc_en_la_url(): void
    {
        $proveedor = Proveedor::first();

        $this->actingAs($this->admin)->get(route('admin.proveedores.edit', $proveedor))
            ->assertOk()->assertSee($proveedor->razon_social);
        $this->assertStringContainsString($proveedor->ruc, route('admin.proveedores.edit', $proveedor));

        // Se conserva su propio RUC: la regla unique debe ignorarlo.
        $this->actingAs($this->admin)->put(route('admin.proveedores.update', $proveedor), $this->datosProveedor([
            'ruc' => $proveedor->ruc,
            'razon_social' => 'Nombre Nuevo S.A.C.',
        ]))->assertRedirect(route('admin.proveedores.index'));

        $this->assertDatabaseHas('proveedores', ['ruc' => $proveedor->ruc, 'razon_social' => 'Nombre Nuevo S.A.C.']);
    }

    public function test_proveedor_sincroniza_sus_marcas_con_sync(): void
    {
        [$nike, $adidas, $puma] = [Marca::where('nombre', 'Nike')->first(), Marca::where('nombre', 'Adidas')->first(), Marca::where('nombre', 'Puma')->first()];

        // Crea con dos marcas
        $this->actingAs($this->admin)->post(route('admin.proveedores.store'), $this->datosProveedor(['marcas' => [$nike->id, $adidas->id]]))
            ->assertRedirect(route('admin.proveedores.index'));
        $proveedor = Proveedor::where('ruc', '20999888777')->firstOrFail();
        $this->assertEqualsCanonicalizing([$nike->id, $adidas->id], $proveedor->marcas()->pluck('marcas.id')->all());

        // sync() reemplaza las marcas al editar
        $this->actingAs($this->admin)->put(route('admin.proveedores.update', $proveedor), $this->datosProveedor(['marcas' => [$puma->id]]))
            ->assertRedirect(route('admin.proveedores.index'));
        $this->assertSame([$puma->id], $proveedor->marcas()->pluck('marcas.id')->all());
        $this->assertTrue($puma->proveedores()->whereKey($proveedor->id)->exists());

        // Badges en el listado y mínimo una marca
        $this->actingAs($this->admin)->get(route('admin.proveedores.index'))->assertOk()->assertSee('Puma');
        $this->actingAs($this->admin)->put(route('admin.proveedores.update', $proveedor), $this->datosProveedor(['marcas' => []]))
            ->assertSessionHasErrors(['marcas' => 'Elige al menos una marca que distribuya el proveedor.']);
    }

    public function test_seeder_asigna_proveedor_a_todas_las_marcas(): void
    {
        Marca::withCount('proveedores')->get()->each(fn ($marca) => $this->assertGreaterThanOrEqual(1, $marca->proveedores_count, $marca->nombre));

        foreach (['Nike', 'Jordan', 'Adidas'] as $nombre) {
            $this->assertSame(2, Marca::where('nombre', $nombre)->first()->proveedores()->count());
        }
    }

    public function test_admin_activa_y_desactiva_proveedor_sin_borrarlo(): void
    {
        $proveedor = Proveedor::where('activo', true)->first();

        $this->actingAs($this->admin)->patch(route('admin.proveedores.estado', $proveedor))->assertRedirect();
        $this->assertDatabaseHas('proveedores', ['ruc' => $proveedor->ruc, 'activo' => false]);

        $this->actingAs($this->admin)->patch(route('admin.proveedores.estado', $proveedor))->assertRedirect();
        $this->assertDatabaseHas('proveedores', ['ruc' => $proveedor->ruc, 'activo' => true]);
    }

    public function test_cliente_no_accede_a_proveedores(): void
    {
        $this->actingAs($this->cliente)->get(route('admin.proveedores.index'))->assertRedirect(route('home'));
    }

    public function test_ficha_de_producto_incluye_modal_guia_de_tallas(): void
    {
        $producto = Producto::activos()->first();

        $this->get(route('producto.detalle', $producto->sku))
            ->assertOk()
            ->assertSee('id="abrirGuiaTallas"', false)
            ->assertSee('id="modalGuiaTallas"', false)
            ->assertSee('Talla EU');
    }

    // ---------- Mantenimiento 4: Marcas ----------

    public function test_listado_de_marcas_muestra_nombre_y_conteo_sin_ids(): void
    {
        $nike = Marca::withCount('productos')->where('slug', 'nike')->first();

        $respuesta = $this->actingAs($this->admin)->get(route('admin.marcas.index'));
        $respuesta->assertOk()
            ->assertSee('Nike')
            ->assertSee('New Balance')
            ->assertDontSee('<th class="kx-th">ID</th>', false);
        $this->assertGreaterThan(0, $nike->productos_count);
        $this->assertSame($nike->productos_count, $respuesta->viewData('marcas')->firstWhere('slug', 'nike')->productos_count);
    }

    public function test_seeder_asigna_marca_a_todos_los_productos(): void
    {
        $this->assertSame(10, Marca::count());
        $this->assertSame(0, Producto::whereNull('marca_id')->count());
        // La columna de texto coincide con el nombre de la marca relacionada.
        $this->assertTrue(Producto::with('marca')->get()->every(fn ($p) => $p->marca === $p->getRelation('marca')->nombre));
    }

    public function test_buscador_de_marcas_filtra_por_nombre(): void
    {
        $respuesta = $this->actingAs($this->admin)->get(route('admin.marcas.index', ['buscar' => 'bal']));
        $respuesta->assertOk()->assertSee('New Balance');
        $this->assertSame(['New Balance'], $respuesta->viewData('marcas')->pluck('nombre')->all());
    }

    public function test_admin_crea_marca_con_slug_automatico(): void
    {
        $this->actingAs($this->admin)->get(route('admin.marcas.create'))->assertOk()->assertSee('name="logo_archivo"', false);

        $this->actingAs($this->admin)->post(route('admin.marcas.store'), ['nombre' => 'Under Armour', 'activo' => '1'])
            ->assertRedirect(route('admin.marcas.index'));

        $this->assertDatabaseHas('marcas', ['nombre' => 'Under Armour', 'slug' => 'under-armour', 'activo' => true, 'logo' => null]);
    }

    public function test_marca_valida_nombre_requerido_y_unico(): void
    {
        $this->actingAs($this->admin)->post(route('admin.marcas.store'), ['nombre' => ''])->assertSessionHasErrors('nombre');
        $this->actingAs($this->admin)->post(route('admin.marcas.store'), ['nombre' => 'Nike'])->assertSessionHasErrors('nombre');
        $this->actingAs($this->admin)->post(route('admin.marcas.store'), ['nombre' => 'new-balance'])->assertSessionHasErrors('nombre');
        $this->assertSame(10, Marca::count());
    }

    public function test_seeder_agrega_reebok_con_logo_y_proveedor_triathon(): void
    {
        $reebok = Marca::where('slug', 'reebok')->firstOrFail();
        $this->assertSame('Reebok', $reebok->nombre);
        $this->assertTrue($reebok->activo);
        $this->assertSame('images/brands/reebok_logo.png', $reebok->logo);
        $this->assertFileExists(public_path($reebok->logo));

        // Triathon distribuye Reebok en la pivote
        $triathon = Proveedor::where('ruc', '20602345671')->firstOrFail();
        $this->assertTrue($triathon->marcas()->where('slug', 'reebok')->exists());
    }

    public function test_sidebar_admin_usa_sello_para_marcas(): void
    {
        $this->actingAs($this->admin)->get(route('admin.marcas.index'))->assertOk()
            ->assertSee('fa-solid fa-award', false)
            ->assertDontSee('fa-copyright', false);
    }

    public function test_admin_edita_marca_por_slug_y_sincroniza_productos(): void
    {
        $marca = Marca::where('slug', 'dc-shoes')->first();
        $this->assertStringContainsString('/marcas/dc-shoes/edit', route('admin.marcas.edit', $marca));

        $this->actingAs($this->admin)->get(route('admin.marcas.edit', $marca))->assertOk()->assertSee('DC Shoes');

        $this->actingAs($this->admin)->put(route('admin.marcas.update', $marca), ['nombre' => 'DC', 'activo' => '1'])
            ->assertRedirect(route('admin.marcas.index'));

        $this->assertDatabaseHas('marcas', ['id' => $marca->id, 'nombre' => 'DC', 'slug' => 'dc']);
        $this->assertSame(0, Producto::where('marca', 'DC Shoes')->count());
        $this->assertGreaterThan(0, Producto::where('marca', 'DC')->count());
    }

    public function test_admin_activa_y_desactiva_marca_sin_borrarla(): void
    {
        $marca = Marca::where('slug', 'umbro')->first();

        $this->actingAs($this->admin)->patch(route('admin.marcas.estado', $marca))->assertRedirect();
        $this->assertDatabaseHas('marcas', ['slug' => 'umbro', 'activo' => false]);

        // Una marca inactiva ya no aparece para productos nuevos ni se acepta al guardarlos.
        $this->actingAs($this->admin)->get(route('admin.productos.create'))->assertOk()->assertDontSee('>Umbro</option>', false);
        $this->actingAs($this->admin)->post(route('admin.productos.store'), [
            'categoria_id' => Categoria::first()->id,
            'marca_id' => $marca->id,
            'nombre' => 'Umbro Test',
            'precio' => 100,
        ])->assertSessionHasErrors('marca_id');

        $this->actingAs($this->admin)->patch(route('admin.marcas.estado', $marca))->assertRedirect();
        $this->assertDatabaseHas('marcas', ['slug' => 'umbro', 'activo' => true]);
    }

    public function test_cliente_no_accede_a_marcas_ni_abastecimiento(): void
    {
        $this->actingAs($this->cliente)->get(route('admin.marcas.index'))->assertRedirect(route('home'));
        $this->actingAs($this->cliente)->get(route('admin.abastecimiento.index'))->assertRedirect(route('home'));
    }

    // ---------- Proceso secundario: Abastecimiento ----------

    // Lote de una sola fila; $fila cambia cantidad o costo y $extra los datos del encabezado (proveedor).
    private function datosOrden(ProductoTalla $talla, array $fila = [], array $extra = []): array
    {
        return array_merge([
            // Proveedor que distribuye la marca de la talla
            'proveedor_id' => Proveedor::activos()->whereHas('marcas', fn ($q) => $q->whereKey($talla->producto->marca_id))->first()->id,
            'items' => [array_merge(['producto_talla_id' => $talla->id, 'cantidad' => 10, 'costo_unitario' => 55.50], $fila)],
        ], $extra);
    }

    public function test_admin_registra_orden_con_lote_automatico_costo_total_y_estado_pendiente(): void
    {
        $talla = ProductoTalla::first();

        $this->actingAs($this->admin)->get(route('admin.abastecimiento.create'))->assertOk()->assertSee('LOT-0001');
        $this->actingAs($this->admin)->post(route('admin.abastecimiento.store'), $this->datosOrden($talla))
            ->assertRedirect(route('admin.abastecimiento.index'));
        $this->actingAs($this->admin)->post(route('admin.abastecimiento.store'), $this->datosOrden($talla, ['cantidad' => 6, 'costo_unitario' => 10]));

        $this->assertDatabaseHas('ordenes_abastecimiento', [
            'codigo_lote' => 'LOT-0001', 'estado' => 'Pendiente', 'costo_total' => 555.00, 'user_id' => $this->admin->id,
        ]);
        $this->assertDatabaseHas('ordenes_abastecimiento', ['codigo_lote' => 'LOT-0002', 'costo_total' => 60.00]);

        $this->actingAs($this->admin)->get(route('admin.abastecimiento.index'))
            ->assertOk()->assertSee('LOT-0001')->assertSee($talla->producto->nombre);
    }

    public function test_abastecimiento_rechaza_proveedor_inactivo_y_cantidad_invalida(): void
    {
        $talla = ProductoTalla::first();
        $inactivo = Proveedor::first();
        $inactivo->update(['activo' => false]);

        $this->actingAs($this->admin)->post(route('admin.abastecimiento.store'), $this->datosOrden($talla, [], ['proveedor_id' => $inactivo->id]))
            ->assertSessionHasErrors('proveedor_id');
        $this->actingAs($this->admin)->post(route('admin.abastecimiento.store'), $this->datosOrden($talla, ['cantidad' => 0]))
            ->assertSessionHasErrors('items.0.cantidad');
        $this->assertDatabaseCount('ordenes_abastecimiento', 0);
    }

    public function test_abastecimiento_rechaza_costo_igual_o_mayor_al_precio_de_venta(): void
    {
        $talla = ProductoTalla::first();
        $precio = (float) $talla->producto->precio;
        $mensaje = 'El costo (S/ '.number_format($precio, 2).') debe ser menor al precio de venta (S/ '.number_format($precio, 2).') para no generar pérdida.';

        // Costo igual al precio: ganancia cero
        $this->actingAs($this->admin)->post(route('admin.abastecimiento.store'), $this->datosOrden($talla, ['costo_unitario' => $precio]))
            ->assertSessionHasErrors(['items.0.costo_unitario' => $mensaje]);
        // Costo mayor al precio: pérdida
        $this->actingAs($this->admin)->post(route('admin.abastecimiento.store'), $this->datosOrden($talla, ['costo_unitario' => $precio + 1]))
            ->assertSessionHasErrors('items.0.costo_unitario');
        $this->assertDatabaseCount('ordenes_abastecimiento', 0);

        // Un céntimo por debajo sí se acepta
        $this->actingAs($this->admin)->post(route('admin.abastecimiento.store'), $this->datosOrden($talla, ['costo_unitario' => $precio - 0.01]))
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.abastecimiento.index'));
        $this->assertDatabaseCount('ordenes_abastecimiento', 1);
    }

    public function test_abastecimiento_rechaza_cantidad_y_costo_negativos_o_decimales(): void
    {
        $talla = ProductoTalla::first();

        foreach ([['cantidad' => -5], ['cantidad' => 2.5]] as $fila) {
            $this->actingAs($this->admin)->post(route('admin.abastecimiento.store'), $this->datosOrden($talla, $fila))
                ->assertSessionHasErrors('items.0.cantidad');
        }
        foreach ([['costo_unitario' => -10], ['costo_unitario' => 0]] as $fila) {
            $this->actingAs($this->admin)->post(route('admin.abastecimiento.store'), $this->datosOrden($talla, $fila))
                ->assertSessionHasErrors('items.0.costo_unitario');
        }
        $this->assertDatabaseCount('ordenes_abastecimiento', 0);
    }

    public function test_abastecimiento_exige_minimo_mayorista_de_6_pares(): void
    {
        $talla = ProductoTalla::first();

        $this->actingAs($this->admin)->post(route('admin.abastecimiento.store'), $this->datosOrden($talla, ['cantidad' => 5]))
            ->assertSessionHasErrors(['items.0.cantidad' => 'La compra mayorista exige un mínimo de 6 pares por talla.']);
        $this->assertDatabaseCount('ordenes_abastecimiento', 0);

        $this->actingAs($this->admin)->post(route('admin.abastecimiento.store'), $this->datosOrden($talla, ['cantidad' => 6]))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('ordenes_abastecimiento', 1);
    }

    public function test_abastecimiento_rechaza_marca_no_distribuida_por_el_proveedor(): void
    {
        // Talla Adidas pedida a Equinox (Nike/Jordan)
        $talla = ProductoTalla::whereHas('producto', fn ($q) => $q->where('marca', 'Adidas'))->firstOrFail();
        $equinox = Proveedor::where('razon_social', 'Equinox International S.A.C.')->firstOrFail();

        $this->actingAs($this->admin)->post(route('admin.abastecimiento.store'), $this->datosOrden($talla, [], ['proveedor_id' => $equinox->id]))
            ->assertSessionHasErrors(['items.0.producto_talla_id' => 'Equinox International S.A.C. no distribuye la marca Adidas.']);
        $this->assertDatabaseCount('ordenes_abastecimiento', 0);

        // El formulario envía el mapa proveedor → marcas
        $this->actingAs($this->admin)->get(route('admin.abastecimiento.create'))->assertOk()
            ->assertSee('data-marcas-proveedor', false)
            ->assertSee('data-proveedor-lote', false);
    }

    public function test_formulario_de_lote_bloquea_negativos_y_avisa_perdida(): void
    {
        $this->actingAs($this->admin)->get(route('admin.abastecimiento.create'))
            ->assertOk()
            ->assertSee('min="6"', false)
            ->assertSee('min="0.01"', false)
            ->assertSee('data-aviso-perdida', false);
    }

    public function test_recibir_orden_suma_el_stock_real_una_sola_vez(): void
    {
        $talla = ProductoTalla::first();
        $stockInicial = $talla->stock;

        $this->actingAs($this->admin)->post(route('admin.abastecimiento.store'), $this->datosOrden($talla, ['cantidad' => 15]));
        $orden = OrdenAbastecimiento::where('codigo_lote', 'LOT-0001')->first();

        $this->actingAs($this->admin)->patch(route('admin.abastecimiento.recibir', $orden))->assertRedirect();

        $this->assertSame($stockInicial + 15, $talla->fresh()->stock);
        $orden->refresh();
        $this->assertSame('Recibido', $orden->estado);
        $this->assertNotNull($orden->fecha_recepcion);

        // Recibir otra vez no debe sumar de nuevo.
        $this->actingAs($this->admin)->patch(route('admin.abastecimiento.recibir', $orden))->assertSessionHas('error');
        $this->assertSame($stockInicial + 15, $talla->fresh()->stock);
    }

    public function test_cancelar_orden_no_modifica_el_stock(): void
    {
        $talla = ProductoTalla::first();
        $stockInicial = $talla->stock;

        $this->actingAs($this->admin)->post(route('admin.abastecimiento.store'), $this->datosOrden($talla));
        $orden = OrdenAbastecimiento::first();

        $this->actingAs($this->admin)->patch(route('admin.abastecimiento.cancelar', $orden))->assertRedirect();
        $this->assertSame('Cancelado', $orden->fresh()->estado);
        $this->assertSame($stockInicial, $talla->fresh()->stock);

        $this->actingAs($this->admin)->patch(route('admin.abastecimiento.recibir', $orden))->assertSessionHas('error');
        $this->assertSame($stockInicial, $talla->fresh()->stock);
    }

    public function test_dashboard_incluye_grafico_de_ventas(): void
    {
        $this->actingAs($this->admin)->get(route('admin.home'))
            ->assertOk()
            ->assertSee('id="graficoVentas"', false)
            ->assertSee('data-rango="30"', false)
            ->assertSee('chart.js', false);
    }

    public function test_dashboard_grafica_productos_por_marca_e_ingresos_de_30_dias(): void
    {
        $respuesta = $this->actingAs($this->admin)->get(route('admin.home'));
        $respuesta->assertOk()
            ->assertSee('Productos por Marca')
            ->assertSee('id="graficoMarcas"', false)
            ->assertSee('Disponibilidad de Stock');

        $marcas = $respuesta->viewData('productosPorMarca');
        $this->assertTrue($marcas->contains('marca', 'Nike'));
        $this->assertSame(Producto::where('marca', 'Jordan')->count(), $marcas->firstWhere('marca', 'Jordan')['cantidad']);
        $this->assertCount(30, $respuesta->viewData('grafico'));
    }

    public function test_cliente_no_entra_al_resto_del_panel(): void
    {
        $this->actingAs($this->cliente)->get(route('admin.pedidos.index'))->assertRedirect();
    }

    // ---------- Seeder de usuarios, galería y enlaces del aviso ----------

    public function test_user_seeder_separa_administradores_y_clientes_y_es_idempotente(): void
    {
        $this->seed(UserSeeder::class); // segunda corrida: no debe duplicar

        $this->assertSame(8, User::count());
        foreach (['admin@kixa.com', 'chambergo@kixa.com'] as $email) {
            $this->assertTrue(User::where('email', $email)->first()->hasRole('admin'));
        }
        foreach (['cliente@kixa.com', 'junior@kixa.com', 'victor@kixa.com', 'maria@kixa.com', 'messi@kixa.com', 'musiala@kixa.com'] as $email) {
            $this->assertTrue(User::where('email', $email)->first()->hasRole('cliente'));
        }
        $this->assertTrue(Hash::check('admin123', $this->admin->password));
    }

    public function test_crear_producto_con_galeria_y_aviso_con_enlaces(): void
    {
        $respuesta = $this->actingAs($this->admin)->post(route('admin.productos.store'), [
            'categoria_id' => Categoria::where('slug', 'hombre')->value('id'),
            'marca_id' => Marca::where('nombre', 'Nike')->value('id'),
            'nombre' => 'Nike Galeria Test',
            'sku' => 'NIK-GAL-01',
            'precio' => 300,
            'imagen' => 'images/products/hombre/h1.webp',
            'activo' => '1',
            'galeria_archivos' => [
                UploadedFile::fake()->image('lado.jpg'),
                UploadedFile::fake()->image('suela.jpg'),
            ],
            'tallas' => [['talla' => 40, 'stock' => 3]],
        ]);

        $producto = Producto::where('sku', 'NIK-GAL-01')->first();
        $respuesta->assertRedirect(route('admin.productos.index'))
            ->assertSessionHas('producto_guardado', [
                'nombre' => 'Nike Galeria Test',
                'url_tienda' => route('producto.detalle', 'NIK-GAL-01'),
                'url_editar' => route('admin.productos.edit', $producto),
            ]);
        $this->assertCount(2, $producto->galeria_imagenes);

        // El aviso del listado muestra "Ver en tienda" (nueva pestaña) y "Editar"
        $this->actingAs($this->admin)->get(route('admin.productos.index'))
            ->assertSee('Ver en tienda')
            ->assertSee(route('producto.detalle', 'NIK-GAL-01'), false)
            ->assertSee('target="_blank"', false)
            ->assertSee(route('admin.productos.edit', $producto), false);

        // Editar muestra las miniaturas de las imágenes secundarias guardadas, cada una con su × para quitarla
        $this->actingAs($this->admin)->get(route('admin.productos.edit', $producto))
            ->assertOk()
            ->assertSee('id="galeria-miniaturas"', false)
            ->assertSee('value="'.$producto->galeria_imagenes[0].'"', false)
            ->assertSee('value="'.$producto->galeria_imagenes[1].'"', false);

        foreach ($producto->galeria_imagenes as $ruta) {
            @unlink(public_path($ruta));
        }
    }

    public function test_actualizar_producto_inactivo_no_ofrece_ver_en_tienda(): void
    {
        $producto = Producto::with('tallas')->first();

        $this->actingAs($this->admin)->put(route('admin.productos.update', $producto), [
            'categoria_id' => $producto->categoria_id,
            'marca_id' => $producto->marca_id,
            'nombre' => $producto->nombre,
            'sku' => $producto->sku,
            'precio' => $producto->precio,
            'imagen' => $producto->imagen,
            'tallas' => $producto->tallas->map(fn ($t) => ['talla' => (float) $t->talla, 'stock' => $t->stock])->all(),
        ])->assertSessionHas('producto_guardado.url_editar', route('admin.productos.edit', $producto));

        $this->assertNull(session('producto_guardado.url_tienda'));
    }
}
