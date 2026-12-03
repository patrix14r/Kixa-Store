@extends('layouts.admin')

@section('titulo', 'Kixa Admin - Pedidos')

@section('contenido')
{{-- Gestión de pedidos --}}
<div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
    <div>
        <h1 class="text-2xl font-bold">Pedidos</h1>
        <p class="text-sm kx-muted">{{ $pedidos->total() }} pedidos · cambia el estado y el cliente lo verá en su historial.</p>
    </div>
    <form action="{{ route('admin.pedidos.index') }}" method="GET" class="flex gap-2 lg:w-96">
        @if ($estado)<input type="hidden" name="estado" value="{{ $estado }}">@endif
        <input type="search" name="buscar" value="{{ $buscar }}" placeholder="Código PED-... o cliente" class="kx-input">
        <button type="submit" class="kx-btn-primary px-3" aria-label="Buscar"><i class="fa-solid fa-magnifying-glass"></i></button>
        @if ($buscar || $estado)
            <a href="{{ route('admin.pedidos.index') }}" class="kx-btn-ghost shrink-0 px-3"><i class="fa-solid fa-xmark"></i>Limpiar</a>
        @endif
    </form>
</div>

{{-- Tarjetas de resumen --}}
<div class="mt-6 grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-5">
    @foreach ($resumen as $tarjeta)
        <div class="kx-card p-5 {{ $loop->last ? 'col-span-2 md:col-span-1' : '' }}">
            <div class="flex items-center justify-between">
                <p class="text-sm kx-muted">{{ $tarjeta['etiqueta'] }}</p>
                <i class="fa-solid {{ $tarjeta['icono'] }} {{ $tarjeta['color'] }}"></i>
            </div>
            <p class="mt-2 text-2xl font-bold">{{ $tarjeta['valor'] }}</p>
        </div>
    @endforeach
</div>

{{-- Pestañas por estado --}}
<div class="mt-6 flex flex-wrap gap-1 rounded-xl border border-zinc-800 bg-[#09090b] p-1 text-sm">
    <a href="{{ route('admin.pedidos.index', array_filter(['buscar' => $buscar])) }}" class="kx-tab {{ $estado ? '' : 'kx-tab-activa' }}">Todos <span class="kx-muted">{{ $conteos->sum() }}</span></a>
    @foreach ($estados as $opcion)
        <a href="{{ route('admin.pedidos.index', array_filter(['estado' => $opcion, 'buscar' => $buscar])) }}" class="kx-tab {{ $estado === $opcion ? 'kx-tab-activa' : '' }}">{{ $opcion }} <span class="kx-muted">{{ $conteos[$opcion] ?? 0 }}</span></a>
    @endforeach
</div>

<div class="mt-6 space-y-3">
    @forelse ($pedidos as $pedido)
        <article class="kx-card px-5 py-4">
            {{-- Fila 1: datos del pedido y estado --}}
            <div class="grid grid-cols-2 items-center gap-x-5 gap-y-3 text-sm sm:grid-cols-3 xl:grid-cols-[7.5rem_minmax(0,1fr)_8.5rem_minmax(0,1.2fr)_6.5rem_10rem]">
                <div class="min-w-0">
                    <p class="text-xs kx-muted">Pedido</p>
                    <p class="whitespace-nowrap font-semibold">{{ $pedido->codigo_orden }}</p>
                </div>
                <div class="min-w-0">
                    <p class="text-xs kx-muted">Cliente</p>
                    <p class="truncate font-medium">{{ $pedido->usuario?->name ?? 'Cliente eliminado' }}</p>
                </div>
                <div>
                    <p class="text-xs kx-muted">Fecha</p>
                    <p class="whitespace-nowrap">{{ $pedido->created_at?->format('d/m/Y H:i') }}</p>
                </div>
                <div class="min-w-0">
                    <p class="text-xs kx-muted">Pago</p>
                    <p class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <span class="whitespace-nowrap">{{ ucfirst($pedido->metodo_pago_detalle) }}</span>
                        @if ($pedido->estado_cobro)
                            <span @class(['whitespace-nowrap !px-2 !py-0.5 text-[11px]', 'kx-badge-bajo' => str_starts_with($pedido->estado_cobro, 'Por cobrar'), 'kx-badge-ok' => ! str_starts_with($pedido->estado_cobro, 'Por cobrar')])>{{ $pedido->estado_cobro }}</span>
                        @endif
                    </p>
                </div>
                <div>
                    <p class="text-xs kx-muted">Total</p>
                    <p class="whitespace-nowrap font-semibold">S/ {{ number_format($pedido->total, 2) }}</p>
                </div>
                {{-- Estado: select si avanza, candado si es final --}}
                <div class="col-span-2 sm:col-span-1 sm:justify-self-end">
                    @if (empty($transiciones[$pedido->estado]))
                        <x-admin.estado-pedido :estado="$pedido->estado" class="gap-1.5" title="Estado final: no admite más cambios">
                            <i class="fa-solid fa-lock text-[10px] opacity-70" aria-hidden="true"></i>
                        </x-admin.estado-pedido>
                    @else
                        <form action="{{ route('admin.pedidos.estado', $pedido) }}" method="POST">
                            @csrf
                            @method('PATCH')
                            <select name="estado" aria-label="Cambiar estado de {{ $pedido->codigo_orden }}" onchange="this.form.submit()" @class([
                                'kx-input w-40 py-1.5 font-semibold',
                                'border-amber-500/40 text-amber-300' => $pedido->estado === 'Pendiente',
                                'border-indigo-500/40 text-indigo-200' => $pedido->estado !== 'Pendiente',
                            ])>
                                <option value="{{ $pedido->estado }}" selected>{{ $pedido->estado }}</option>
                                @foreach ($transiciones[$pedido->estado] as $opcion)
                                    <option value="{{ $opcion }}">Pasar a {{ $opcion }}</option>
                                @endforeach
                            </select>
                        </form>
                    @endif
                </div>
            </div>
            {{-- Fila 2: detalle y boleta PDF --}}
            <div class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-zinc-800/80 pt-3">
                <details class="group min-w-0 flex-1">
                    <summary class="flex cursor-pointer list-none items-center gap-2 rounded text-sm kx-muted outline-none hover:text-white focus:outline-none focus-visible:text-white [&::-webkit-details-marker]:hidden">
                        <i class="fa-solid fa-chevron-right text-[10px] transition group-open:rotate-90" aria-hidden="true"></i>
                        <span class="truncate">{{ $pedido->items->sum('cantidad') }} {{ $pedido->items->sum('cantidad') === 1 ? 'zapatilla' : 'zapatillas' }} · {{ $pedido->direccion_envio }}</span>
                    </summary>
                    <div class="mt-3 max-w-2xl">@include('admin.pedidos._items')</div>
                </details>
                <div class="flex shrink-0 items-center gap-2">
                    <a href="{{ route('pedidos.boleta', $pedido) }}" target="_blank" rel="noopener" class="kx-btn-ghost h-8 w-8 p-0" title="Ver boleta" aria-label="Ver boleta {{ $pedido->codigo_orden }}"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i></a>
                    <a href="{{ route('pedidos.boleta', ['pedido' => $pedido, 'descargar' => 1]) }}" class="kx-btn-ghost h-8 w-8 p-0" title="Descargar boleta" aria-label="Descargar boleta {{ $pedido->codigo_orden }} en PDF"><i class="fa-solid fa-download" aria-hidden="true"></i></a>
                </div>
            </div>
        </article>
    @empty
        <div class="kx-card px-6 py-12 text-center kx-muted">No hay pedidos con esos filtros.</div>
    @endforelse
</div>

<div class="mt-4">{{ $pedidos->links() }}</div>
@endsection
