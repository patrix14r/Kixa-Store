<?php

namespace Tests\Feature;

use App\Models\DetalleAbastecimiento;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Auditoría final: integridad, galería y carga diferida
class OptimizacionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin@kixa.com')->first();
    }

    // Datos de edición del producto con sus tallas
    private function datosProducto(Producto $producto, array $tallas): array
    {
        return [
            'categoria_id' => $producto->categoria_id,
            'marca_id' => $producto->marca_id,
            'nombre' => $producto->nombre,
            'precio' => $producto->precio,
            'activo' => 1,
            'tallas' => $tallas,
        ];
    }

    // Registra un lote con la primera talla del producto
    private function loteDe(Producto $producto): void
    {
        $this->actingAs($this->admin)->post(route('admin.abastecimiento.store'), [
            'proveedor_id' => Proveedor::activos()->whereHas('marcas', fn ($q) => $q->whereKey($producto->marca_id))->value('id'),
            'items' => [['producto_talla_id' => $producto->tallas[0]->id, 'cantidad' => 6, 'costo_unitario' => 1]],
        ])->assertRedirect(route('admin.abastecimiento.index'));
    }

    // ---------- Integridad de tallas y lotes ----------

    public function test_no_se_puede_quitar_una_talla_con_lotes_registrados(): void
    {
        $producto = Producto::activos()->with(['tallas' => fn ($q) => $q->orderBy('talla')])->has('tallas', '>=', 2)->first();
        $this->loteDe($producto);

        // Envía todas las tallas menos la del lote
        $restantes = $producto->tallas->slice(1)->map(fn ($t) => ['talla' => $t->talla, 'stock' => $t->stock])->values()->all();

        $this->actingAs($this->admin)
            ->put(route('admin.productos.update', $producto), $this->datosProducto($producto, $restantes))
            ->assertSessionHasErrors('tallas');

        $this->assertDatabaseHas('producto_tallas', ['id' => $producto->tallas[0]->id]);
        $this->assertSame(1, DetalleAbastecimiento::count());
    }

    public function test_si_se_puede_quitar_una_talla_sin_lotes(): void
    {
        $producto = Producto::activos()->with(['tallas' => fn ($q) => $q->orderBy('talla')])->has('tallas', '>=', 2)->first();
        $restantes = $producto->tallas->slice(1)->map(fn ($t) => ['talla' => $t->talla, 'stock' => $t->stock])->values()->all();

        $this->actingAs($this->admin)
            ->put(route('admin.productos.update', $producto), $this->datosProducto($producto, $restantes))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('producto_tallas', ['id' => $producto->tallas[0]->id]);
    }

    // ---------- Galería y carga diferida ----------

    public function test_ficha_prioriza_la_foto_principal_y_no_difiere_miniaturas(): void
    {
        $producto = Producto::activos()->first();
        $producto->update(['galeria_imagenes' => ['images/products/hombre/h1.webp', 'images/products/hombre/h2.webp']]);

        $respuesta = $this->get(route('producto.detalle', $producto->sku))->assertOk();

        $respuesta->assertSee('id="mainImage" src="'.$producto->url_imagen.'" alt="'.e($producto->nombre).'" fetchpriority="high"', false)
            ->assertSee('images/products/hombre/h2.webp" alt="'.e($producto->nombre).'" decoding="async"', false)
            ->assertDontSee('id="toast"', false);
    }

    public function test_tarjetas_de_producto_cargan_diferido_con_url_imagen(): void
    {
        $producto = Producto::activos()->whereHas('categoria', fn ($q) => $q->where('activo', true))->first();

        $this->get(route('catalogo'))
            ->assertOk()
            ->assertSee('src="'.$producto->url_imagen.'" alt="'.e($producto->nombre).'" loading="lazy" decoding="async"', false);
    }

    public function test_script_de_galeria_precarga_las_fotos_en_memoria(): void
    {
        $js = file_get_contents(public_path('js/producto-dinamico.js'));

        $this->assertStringContainsString('new Image()', $js);
        $this->assertStringContainsString('URL.createObjectURL', $js);
        $this->assertStringContainsString('await foto.decode()', $js);
        $this->assertStringNotContainsString('cerrarAlerta', file_get_contents(public_path('js/carrito.js')));
    }
}
