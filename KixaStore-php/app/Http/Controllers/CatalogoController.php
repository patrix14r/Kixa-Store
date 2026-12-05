<?php

namespace App\Http\Controllers;

use App\Models\Categoria;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\ProductoTalla;
use Illuminate\Http\Request;

// Catálogo con filtros y ficha por SKU
class CatalogoController extends Controller
{
    // Banner por categoría: slides que rotan en orden
    // "marca" enlaza el botón al filtro de esa marca
    private const BANNERS = [
        'mujer' => [
            'subtitulo' => 'KIXA WOMEN',
            'overlay' => 'bg-linear-to-r from-black/70 via-black/30 to-transparent',
            'slides' => [
                ['imagen' => 'images/banners/mujer/baner-mujer.webp', 'titulo' => 'LIGEREZA PARA TU DÍA A DÍA.', 'frase' => 'CLÁSICOS EN TONOS SUAVES QUE COMBINAN CON TODO.', 'posicion' => 'object-[65%_center] max-md:object-[70%_center]'],
                ['imagen' => 'images/banners/mujer/banermujer.webp', 'titulo' => 'ESTILO Y ACTITUD EN CADA PASO.', 'frase' => 'SILUETAS LIGERAS QUE COMBINAN CON TODO.', 'posicion' => 'object-[70%_center]'],
            ],
        ],
        'ninos' => [
            'subtitulo' => 'KIXA KIDS',
            'overlay' => 'bg-linear-to-r from-black/70 via-black/30 to-transparent',
            'slides' => [
                ['imagen' => 'images/banners/ninos/banernino.webp', 'titulo' => 'NIÑOS, ENERGÍA Y DIVERSIÓN.', 'frase' => 'CALZADO RESISTENTE Y CÓMODO PARA CADA AVENTURA.', 'posicion' => 'object-[center_85%] max-md:object-[75%_85%]'],
                ['imagen' => 'images/banners/ninos/baner-nino2.webp', 'titulo' => 'LISTOS PARA JUGAR SIN LÍMITES.', 'frase' => 'AMORTIGUACIÓN Y ESTILO PARA TODO EL DÍA.', 'posicion' => 'object-[center_85%] max-md:object-[75%_85%]'],
            ],
        ],
        'deporte' => [
            'subtitulo' => 'KIXA SPORT',
            'overlay' => 'bg-linear-to-r from-black/80 via-black/40 to-transparent',
            'slides' => [
                ['imagen' => 'images/banners/deporte/beligol-baner.webp', 'titulo' => 'DOMINA EL CAMPO CON PREDATOR.', 'frase' => 'AGARRE Y PRECISIÓN EN CADA TOQUE.', 'posicion' => 'object-[70%_center] max-md:object-[72%_center]', 'logo' => 'images/brands/adidas-logo.png', 'marca' => 'Adidas'],
                ['imagen' => 'images/banners/deporte/messibaner-deporte.webp', 'titulo' => 'VELOCIDAD QUE MARCA LA DIFERENCIA.', 'frase' => 'ADIDAS FÚTBOL · LIGEREZA PARA DESEQUILIBRAR.', 'posicion' => 'object-[65%_center] max-md:object-[70%_center]', 'logo' => 'images/brands/adidas-logo.png', 'marca' => 'Adidas'],
                ['imagen' => 'images/banners/deporte/baner-dorado-adidas.webp', 'titulo' => 'EDICIÓN DORADA.', 'frase' => 'BRILLA EN LAS NOCHES DE GRAN PARTIDO.', 'posicion' => 'object-center max-md:object-[45%_center]', 'marca' => 'Adidas', 'cta' => 'Ver colección'],
                ['imagen' => 'images/banners/deporte/puma-baner.webp', 'titulo' => 'CORRE MÁS RÁPIDO QUE NUNCA.', 'frase' => 'PUMA FÚTBOL · VELOCIDAD EXPLOSIVA.', 'posicion' => 'object-[60%_center] max-md:object-[65%_center]', 'logo' => 'images/brands/puma-logo.png', 'marca' => 'Puma'],
                ['imagen' => 'images/banners/deporte/baner-deporte.webp', 'titulo' => 'RINDE AL MÁXIMO EN CADA JUGADA.', 'frase' => 'TRACCIÓN Y VELOCIDAD PARA TU ENTRENAMIENTO.', 'posicion' => 'object-[center_85%] max-md:object-[95%_85%]'],
            ],
        ],
        'hombre' => [
            'subtitulo' => 'KIXA MEN',
            'overlay' => 'bg-linear-to-r from-black/75 via-black/35 to-transparent',
            'slides' => [
                ['imagen' => 'images/banners/hombre/hombrebaner.webp', 'titulo' => 'ACTITUD Y EXCLUSIVIDAD.', 'frase' => 'ZAPATILLAS URBANAS Y CLÁSICOS QUE DESTACAN.', 'posicion' => 'object-center'],
                ['imagen' => 'images/banners/hombre/bnaer-honbre.webp', 'titulo' => 'CLÁSICOS QUE NUNCA FALLAN.', 'frase' => 'SILUETAS ICÓNICAS PARA TU ESTILO URBANO.', 'posicion' => 'object-[80%_center] max-md:object-[85%_center]'],
            ],
        ],
    ];

    private const ANCLA = '#zona-catalogo';

    private const TITULOS = [
        'hombre' => 'Zapatillas Hombre',
        'mujer' => 'Zapatillas Mujer',
        'ninos' => 'Zapatillas Niños',
        'deporte' => 'Calzado Deportivo',
    ];

    private const ORDENES = [
        'destacados' => 'Destacados',
        'precio_asc' => 'Precio: menor a mayor',
        'precio_desc' => 'Precio: mayor a menor',
        'nuevo' => 'Lo más nuevo',
    ];

    private const POR_PAGINA = 12;

    // Filtra el catálogo; con fetch devuelve la grilla
    // Si la petición llega por fetch (X-Requested-With: XMLHttpRequest) solo devuelve el fragmento de la grilla, sin layout ni banner.
    public function index(Request $request, $categoria = 'todos')
    {
        $subcategoria = $this->texto($request, 'sub');
        $marca = $this->texto($request, 'marca');
        $talla = $this->texto($request, 'talla');
        $orden = array_key_exists((string) $this->texto($request, 'orden'), self::ORDENES) ? $request->query('orden') : 'destacados';
        $buscar = $this->limpiarBusqueda((string) $this->texto($request, 'buscar'));

        // 404 si la categoría no existe o está inactiva
        $catObj = ($categoria && $categoria !== 'todos')
            ? Categoria::activas()->where('slug', $categoria)->firstOrFail()
            : null;

        $base = Producto::activos()->whereHas('categoria', fn ($c) => $c->where('activo', true));

        if ($buscar !== '') {
            foreach (preg_split('/\s+/', $buscar) as $palabra) {
                // addcslashes escapa % y _ para que el usuario no use comodines de LIKE.
                $palabra = addcslashes($palabra, '%_\\');
                $base->where(function ($q) use ($palabra) {
                    $q->where('nombre', 'like', "%{$palabra}%")
                        ->orWhere('marca', 'like', "%{$palabra}%")
                        ->orWhere('sku', 'like', "%{$palabra}%")
                        ->orWhereHas('categoria', fn ($c) => $c->where('nombre', 'like', "%{$palabra}%"));
                });
            }
        } elseif ($catObj) {
            $base->where('categoria_id', $catObj->id);
        }

        $marcasDisponibles = (clone $base)->distinct()->orderBy('marca')->pluck('marca')->all();
        $subsDisponibles = (clone $base)->whereNotNull('subcategoria')->distinct()->orderBy('subcategoria')->pluck('subcategoria')->all();
        $tallasDisponibles = ProductoTalla::whereIn('producto_id', (clone $base)->select('id'))
            ->where('stock', '>', 0)->distinct()->orderBy('talla')->pluck('talla')
            ->map(fn ($t) => $this->formatoTalla($t))->unique()->values()->all();

        $query = (clone $base)->with(['categoria', 'tallas']);

        if ($subcategoria) {
            $query->where('subcategoria', $subcategoria);
        }

        if ($marca) {
            $query->where('marca', $marca);
        }

        if ($talla) {
            $query->whereHas('tallas', fn ($q) => $q->where('talla', $talla)->where('stock', '>', 0));
        }

        match ($orden) {
            'precio_asc' => $query->orderBy('precio'),
            'precio_desc' => $query->orderByDesc('precio'),
            'nuevo' => $query->latest('id'),
            default => $query->orderByDesc('destacado')->orderBy('nombre'),
        };

        // Pagina de 12 conservando filtros y ancla
        $productos = $query->paginate(self::POR_PAGINA)->withQueryString()->fragment(ltrim(self::ANCLA, '#'));

        $bannerActual = self::BANNERS[strtolower($categoria ?? 'todos')] ?? self::BANNERS['hombre'];
        $bannerActual['slides'] = $this->enlacesBanner($bannerActual['slides'], $catObj);

        $titulo = $buscar !== ''
            ? 'Resultados para "'.$buscar.'"'
            : ($catObj ? self::TITULOS[$catObj->slug] ?? 'Zapatillas '.$catObj->nombre : 'Todas las zapatillas');

        $mostrarCategoria = ! $catObj || ! in_array($catObj->slug, ['hombre', 'mujer', 'ninos'], true) || $buscar !== '';

        $filtrosCategoria = Categoria::where('activo', true)->orderBy('id')->get()->map(fn ($c) => [
            'etiqueta' => $c->nombre,
            'activo' => $catObj?->id === $c->id && $buscar === '',
            'url' => route('catalogo', array_merge(['categoria' => $c->slug], $request->except(['buscar', 'marca', 'sub', 'talla', 'page']))).self::ANCLA,
        ])->prepend([
            'etiqueta' => 'Todos',
            'activo' => ! $catObj && $buscar === '',
            'url' => route('catalogo', ['categoria' => 'todos'] + $request->only('orden')).self::ANCLA,
        ])->all();

        $filtrosMarca = $this->filtros($request, $categoria, 'marca', $marcasDisponibles);
        $filtrosSub = $this->filtros($request, $categoria, 'sub', $subsDisponibles, fn ($s) => Producto::nombreSubcategoria($s));
        $filtrosTalla = $this->filtros($request, $categoria, 'talla', $tallasDisponibles);

        $ordenes = self::ORDENES;
        // Al cambiar el orden o un filtro se vuelve a la página 1 (sin ?page).
        $parametrosOrden = $request->except(['orden', 'page']);

        $hayFiltros = (bool) ($marca || $subcategoria || $talla || $buscar !== '');
        $urlLimpiar = route('catalogo', ['categoria' => $categoria] + $request->only('orden')).self::ANCLA;

        $vista = view('cliente.catalogo', compact(
            'productos', 'categoria', 'subcategoria', 'marca', 'talla', 'buscar', 'orden', 'titulo',
            'bannerActual', 'filtrosCategoria', 'filtrosMarca', 'filtrosSub', 'filtrosTalla',
            'ordenes', 'parametrosOrden', 'hayFiltros', 'urlLimpiar', 'mostrarCategoria'
        ));

        // Con fetch devuelve solo la grilla filtrada
        // Vary evita mezclar ambas respuestas en caché
        return response($request->ajax() ? $vista->fragment('zona-catalogo') : $vista)
            ->header('Vary', 'X-Requested-With');
    }

    // Devuelve JSON con las tallas que tienen stock (lo consume favoritos.js).
    public function tallas(string $sku)
    {
        $producto = Producto::activos()->with(['tallas' => fn ($q) => $q->where('stock', '>', 0)->orderBy('talla'), 'categoria'])
            ->where('sku', $sku)->firstOrFail();

        return response()->json([
            'sku' => $producto->sku,
            'nombre' => $producto->nombre,
            'precio' => (float) $producto->precio,
            'tipo' => $producto->tipo_calzado.' • '.$producto->categoria?->nombre,
            'tallas' => $producto->tallas->map(fn ($t) => $this->formatoTalla($t->talla))->values(),
        ]);
    }

    // Ficha del producto buscada por SKU
    public function show($sku = null)
    {
        // Solo activos y por SKU, nunca por id
        // Tallas ordenadas para mostrar medias tallas
        $consulta = Producto::activos()->with(['categoria', 'proveedor', 'tallas' => fn ($q) => $q->orderBy('talla')]);

        $producto = $sku
            ? $consulta->where('sku', $sku)->firstOrFail()
            : $consulta->firstOrFail();

        $recomendados = Producto::activos()
            ->where('id', '!=', $producto->id)
            ->where('categoria_id', $producto->categoria_id)
            ->latest('id')
            ->take(4)
            ->get();

        if ($recomendados->count() < 4) {
            $faltantes = 4 - $recomendados->count();
            $adicionales = Producto::activos()
                ->where('id', '!=', $producto->id)
                ->whereNotIn('id', $recomendados->pluck('id'))
                ->latest('id')
                ->take($faltantes)
                ->get();
            $recomendados = $recomendados->merge($adicionales);
        }

        $recomendados->load('categoria');

        // Equivalencias para la guía de tallas
        $guiaTallas = [
            ['us' => 6,  'eu' => 39, 'cm' => 24],
            ['us' => 7,  'eu' => 40, 'cm' => 25],
            ['us' => 8,  'eu' => 41, 'cm' => 26],
            ['us' => 9,  'eu' => 42, 'cm' => 27],
            ['us' => 10, 'eu' => 43, 'cm' => 28],
            ['us' => 11, 'eu' => 44, 'cm' => 29],
            ['us' => 12, 'eu' => 45, 'cm' => 30],
        ];

        // Aviso de escasez y regla de envío
        $ultimasUnidades = ProductoTalla::ULTIMAS_UNIDADES;
        $reglaEnvio = Pedido::textoReglaEnvio();

        return view('cliente.producto', compact('producto', 'recomendados', 'guiaTallas', 'ultimasUnidades', 'reglaEnvio'));
    }

    // Asigna botón y enlace real a cada slide
    private function enlacesBanner(array $slides, ?Categoria $catObj): array
    {
        $marcas = array_values(array_unique(array_filter(array_column($slides, 'marca'))));
        $base = Producto::activos()->whereHas('categoria', fn ($c) => $c->where('activo', true))->whereIn('marca', $marcas);

        // Marcas con productos en la categoría y en toda la tienda
        $enCategoria = $marcas && $catObj ? (clone $base)->where('categoria_id', $catObj->id)->distinct()->pluck('marca')->all() : [];
        $enTienda = $marcas ? (clone $base)->distinct()->pluck('marca')->all() : [];

        return array_map(function ($slide) use ($catObj, $enCategoria, $enTienda) {
            $marca = $slide['marca'] ?? null;
            $slide['cta'] ??= $marca ? 'Ver modelo' : 'Ver colección';

            // Sin marca: baja a la grilla de la misma página
            $slide['enlace'] = match (true) {
                ! $marca => self::ANCLA,
                in_array($marca, $enCategoria, true) => route('catalogo', ['categoria' => $catObj->slug, 'marca' => $marca]).self::ANCLA,
                in_array($marca, $enTienda, true) => route('catalogo', ['categoria' => 'todos', 'marca' => $marca]).self::ANCLA,
                default => null,
            };

            return $slide;
        }, $slides);
    }

    // Arma los enlaces de cada filtro
    private function filtros(Request $request, ?string $categoria, string $parametro, array $valores, ?callable $etiqueta = null): array
    {
        return array_map(function ($valor) use ($request, $categoria, $parametro, $etiqueta) {
            $activo = (string) $this->texto($request, $parametro) === (string) $valor;
            $params = $request->except('page');

            if ($activo) {
                unset($params[$parametro]);
            } else {
                $params[$parametro] = $valor;
            }

            return [
                'etiqueta' => $etiqueta ? $etiqueta($valor) : $valor,
                'activo' => $activo,
                'url' => route('catalogo', array_merge(['categoria' => $categoria], $params)).self::ANCLA,
            ];
        }, $valores);
    }

    // Ignora filtros enviados como arreglo
    private function texto(Request $request, string $clave): ?string
    {
        $valor = $request->query($clave);

        return is_string($valor) ? $valor : null;
    }

    // Recorta la búsqueda a 80 caracteres y 6 palabras
    private function limpiarBusqueda(string $texto): string
    {
        $texto = mb_substr(trim(preg_replace('/\s+/u', ' ', $texto)), 0, 80);
        $palabras = array_slice(array_filter(explode(' ', $texto), fn ($p) => $p !== ''), 0, 6);

        return implode(' ', $palabras);
    }

    // Quita ceros sobrantes de la talla
    private function formatoTalla($talla): string
    {
        return rtrim(rtrim(number_format((float) $talla, 1, '.', ''), '0'), '.');
    }
}
