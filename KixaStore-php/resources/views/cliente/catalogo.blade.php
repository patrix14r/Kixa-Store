@extends('layouts.app')

@section('titulo', $titulo . ' | KixaStore')

@section('contenido')

    {{-- Banner por categoría; con 2+ slides rota en fade --}}
    <section id="banner-catalogo" class="relative h-[520px] w-full overflow-hidden bg-noche max-md:h-[430px]" aria-label="Colección {{ $titulo }}">
        @foreach ($bannerActual['slides'] as $idx => $slide)
            <div data-banner-slide @class([
                'absolute inset-0 transition-opacity duration-1000 ease-in-out motion-reduce:transition-none',
                'opacity-100' => $idx === 0,
                'opacity-0' => $idx !== 0,
            ]) @if ($idx !== 0) aria-hidden="true" inert @endif>
                <img src="{{ asset($slide['imagen']) }}" alt="Colección {{ $titulo }} de KixaStore" @if ($idx === 0) fetchpriority="high" @else loading="lazy" @endif decoding="async"
                     class="absolute inset-0 size-full object-cover {{ $slide['posicion'] }}">
                <div class="absolute inset-0 {{ $bannerActual['overlay'] }} max-md:bg-linear-to-t max-md:from-black/75"></div>

                <div class="relative mx-auto flex h-full w-full max-w-[1600px] flex-col justify-center px-[8%] pt-[calc(var(--spacing-navbar)_+_56px)] text-white max-escritorio:pt-[100px] max-md:justify-end max-md:px-5 max-md:pb-10">
                    <div class="max-w-[660px] [text-shadow:0_2px_18px_rgba(0,0,0,0.35)]">
                        {{-- Logo de marca en blanco o etiqueta --}}
                        @if (! empty($slide['logo']))
                            <img src="{{ asset($slide['logo']) }}" alt="{{ $slide['marca'] ?? '' }}" class="h-10 w-auto brightness-0 invert drop-shadow-[0_2px_10px_rgba(0,0,0,0.45)] max-md:h-8">
                        @else
                            <span class="block text-[12px] font-semibold tracking-[0.28em] text-white/75">{{ $bannerActual['subtitulo'] }}</span>
                        @endif
                        <h2 class="mt-3 text-[58px] leading-[0.95] font-black tracking-tight text-balance uppercase max-escritorio:text-[44px] max-md:text-[32px]">{{ $slide['titulo'] }}</h2>
                        <p class="mt-4 text-[15px] font-semibold tracking-[0.14em] text-white/85 uppercase max-md:mt-3 max-md:text-[12px]">{{ $slide['frase'] }}</p>
                        {{-- Botón solo con enlace válido --}}
                        @if ($slide['enlace'])
                            <a href="{{ $slide['enlace'] }}" class="mt-7 inline-flex items-center gap-2.5 rounded-sm bg-white px-7 py-3.5 text-[13px] font-bold tracking-[0.16em] text-black uppercase transition-colors duration-200 [text-shadow:none] hover:bg-zinc-200 max-md:mt-5">
                                {{ $slide['cta'] }}
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </section>

    {{-- Barra de orden y filtros; fetch la reemplaza --}}
    <section class="scroll-mt-navbar bg-zinc-100 px-[5%] pt-8 pb-[72px] text-tinta [&_.kx-grid]:transition-opacity [&_.kx-grid]:duration-200 aria-busy:[&_.kx-grid]:opacity-45" id="zona-catalogo" aria-live="polite">
        @fragment('zona-catalogo')
        {{-- data-titulo-pagina actualiza la pestaña --}}
        <div class="sticky top-navbar z-20 -mx-[5%] mb-2 flex flex-wrap items-center justify-between gap-4 bg-zinc-100/94 px-[5%] py-4 backdrop-blur-[12px] max-escritorio:static" data-titulo-pagina="{{ $titulo }} | KixaStore">
            <h1 class="text-[24px] font-semibold tracking-[-0.02em] max-escritorio:text-[20px]">{{ $titulo }} <span class="font-normal text-suave">({{ $productos->total() }})</span></h1>

            <div class="flex items-center gap-7 max-escritorio:w-full max-escritorio:justify-between max-escritorio:gap-3">
                {{-- Visible solo con marca, disciplina, talla o búsqueda activa --}}
                @if ($hayFiltros)
                    <a href="{{ $urlLimpiar }}" class="inline-flex items-center gap-1.5 rounded-full border border-[#e4e4e7] bg-white px-3.5 py-[7px] text-[14px] font-medium whitespace-nowrap text-tinta transition-[border-color,background-color] duration-200 hover:border-tinta hover:bg-perla"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>Limpiar filtros</a>
                @endif
                <button type="button" class="inline-flex cursor-pointer items-center gap-2 border-none bg-transparent text-[15px] font-medium whitespace-nowrap text-tinta" id="btn-filtros" aria-controls="kx-filtros" aria-expanded="true">
                    <span class="kx-btn-filtros-texto" data-ocultar="Ocultar filtros" data-mostrar="Mostrar filtros">Ocultar filtros</span>
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true"><path d="M4 7h10M18 7h2M4 17h4M12 17h8"/><circle cx="16" cy="7" r="2"/><circle cx="10" cy="17" r="2"/></svg>
                </button>

                {{-- Orden por GET o fetch --}}
                <form method="GET" action="{{ route('catalogo', ['categoria' => $categoria]) }}#zona-catalogo" class="flex items-center gap-1.5 text-[15px] font-medium" data-form-orden>
                    @foreach ($parametrosOrden as $clave => $valor)
                        @if (is_scalar($valor))
                            <input type="hidden" name="{{ $clave }}" value="{{ $valor }}">
                        @endif
                    @endforeach
                    <label for="orden" class="whitespace-nowrap">Ordenar por:</label>
                    <select id="orden" name="orden" class="cursor-pointer appearance-none border-none bg-transparent bg-(image:--kx-icono-flecha) bg-[position:right_center] bg-no-repeat py-1 pr-[22px] pl-0.5 text-[15px] font-normal text-suave outline-none">
                        @foreach ($ordenes as $valor => $etiqueta)
                            <option value="{{ $valor }}" @selected($orden === $valor)>{{ $etiqueta }}</option>
                        @endforeach
                    </select>
                    <noscript><button type="submit">Aplicar</button></noscript>
                </form>
            </div>
        </div>

        {{-- Estados de filtros en app.css --}}
        <div class="kx-catalogo-cuerpo" id="kx-catalogo-cuerpo">
            <div class="kx-filtros-fondo" id="kx-filtros-fondo" hidden></div>

            <aside class="kx-filtros" id="kx-filtros" aria-label="Filtros">
                {{-- Cabecera solo visible en el drawer móvil --}}
                <div class="hidden items-center justify-between pb-2 text-[18px] font-semibold max-[900px]:flex">
                    <span>Filtros</span>
                    <button type="button" class="inline-flex size-[38px] cursor-pointer items-center justify-center rounded-full border-none bg-perla text-tinta" id="kx-filtros-cerrar" aria-label="Cerrar filtros">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                    </button>
                </div>

                {{-- Solo en Deporte, Todos o búsquedas --}}
                @if ($mostrarCategoria)
                    <x-filtro-catalogo titulo="Categoría / Género" :filtros="$filtrosCategoria" abierto />
                @endif

                <x-filtro-catalogo titulo="Marca" :filtros="$filtrosMarca" abierto :contador="(bool) $marca" vacio="Sin marcas disponibles" />

                <x-filtro-catalogo titulo="Disciplina" :filtros="$filtrosSub" :abierto="(bool) $subcategoria" :contador="(bool) $subcategoria" vacio="Sin disciplinas disponibles" />

                <x-filtro-catalogo titulo="Talla" :filtros="$filtrosTalla" abierto :contador="(bool) $talla" tipo="talla" vacio="Sin tallas en stock" />

                @if ($hayFiltros)
                    <a href="{{ $urlLimpiar }}" class="mt-[18px] inline-flex items-center gap-1.5 rounded-full border border-[#e4e4e7] bg-white px-3.5 py-[7px] text-[14px] font-medium whitespace-nowrap text-tinta transition-[border-color,background-color] duration-200 hover:border-tinta hover:bg-perla"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>Limpiar filtros</a>
                @endif
            </aside>

            <div class="min-w-0">
                <div class="kx-grid">
                    @forelse ($productos as $prod)
                        <x-tarjeta-producto :producto="$prod" />
                    @empty
                        <div class="col-span-full px-5 py-16 text-center text-suave">
                            <h3 class="mb-1.5 text-[18px] font-semibold text-tinta">No encontramos zapatillas con esos filtros</h3>
                            <p>Prueba con otra talla o marca, o limpia los filtros.</p>
                            <a href="{{ route('catalogo', ['categoria' => $categoria]) }}" class="mt-3.5 inline-block rounded-full bg-tinta px-[22px] py-2.5 text-[14px] text-white">Ver todo</a>
                        </div>
                    @endforelse
                </div>

                {{-- Paginación con vista propia del cliente --}}
                {{ $productos->onEachSide(1)->links('cliente.partials.paginacion') }}
            </div>
        </div>
        @endfragment
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('js/catalogo-filtros.js') }}"></script>
    <script src="{{ asset('js/catalogo-banner.js') }}"></script>
@endpush
