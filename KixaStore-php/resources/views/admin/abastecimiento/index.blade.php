@extends('layouts.admin')

@section('titulo', 'Kixa Admin - Abastecimiento')

@section('contenido')
<div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <h1 class="text-2xl font-bold">Abastecimiento</h1>
        <p class="text-sm kx-muted">Lotes de reposición a proveedores: cada lote agrupa varias tallas y al confirmar su recepción suma el stock.</p>
    </div>
    <a href="{{ route('admin.abastecimiento.create') }}" class="kx-btn-primary"><i class="fa-solid fa-plus"></i>Nuevo lote</a>
</div>

{{-- Tarjetas KPI --}}
<div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <div class="kx-card flex items-center gap-4 p-4">
        <span class="flex h-10 w-10 items-center justify-center rounded-xl border border-indigo-500/20 bg-indigo-500/10 text-indigo-400"><i class="fa-solid fa-truck-ramp-box"></i></span>
        <div><p class="text-xs kx-muted">Lotes pendientes</p><p class="text-2xl font-bold">{{ $kpis['pendientes'] }}</p></div>
    </div>
    <div class="kx-card flex items-center gap-4 p-4">
        <span class="flex h-10 w-10 items-center justify-center rounded-xl border border-emerald-500/20 bg-emerald-500/10 text-emerald-400"><i class="fa-solid fa-sack-dollar"></i></span>
        <div><p class="text-xs kx-muted">Inversión por recibir</p><p class="text-2xl font-bold">S/ {{ number_format($kpis['inversion_pendiente'], 2) }}</p></div>
    </div>
    <div class="kx-card flex items-center gap-4 p-4">
        <span class="flex h-10 w-10 items-center justify-center rounded-xl border border-red-500/20 bg-red-500/10 text-red-400"><i class="fa-solid fa-ban"></i></span>
        <div><p class="text-xs kx-muted">Tallas agotadas</p><p class="text-2xl font-bold">{{ $kpis['agotadas'] }}</p></div>
    </div>
    <div class="kx-card flex items-center gap-4 p-4">
        <span class="flex h-10 w-10 items-center justify-center rounded-xl border border-amber-500/20 bg-amber-500/10 text-amber-400"><i class="fa-solid fa-triangle-exclamation"></i></span>
        <div><p class="text-xs kx-muted">Tallas con stock crítico</p><p class="text-2xl font-bold">{{ $kpis['criticas'] }}</p></div>
    </div>
</div>

<div class="kx-card mt-6 overflow-x-auto">
    <h2 class="px-5 pt-5 text-lg font-bold">Lotes de abastecimiento</h2>
    <table class="mt-2 w-full text-sm [&_td]:px-3 [&_th]:px-3">
        <thead>
            <tr>
                <th class="kx-th">Lote / Proveedor</th>
                <th class="kx-th">Productos / Tallas</th>
                <th class="kx-th">Pares</th>
                <th class="kx-th">Inversión</th>
                <th class="kx-th">Estado</th>
                <th class="kx-th text-right">Acciones</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($ordenes as $orden)
                <tr class="kx-row">
                    <td class="kx-td min-w-[10rem]">
                        <p class="whitespace-nowrap font-semibold">{{ $orden->codigo_lote }}</p>
                        <p class="text-xs leading-snug kx-muted">{{ $orden->proveedor->razon_social }}</p>
                    </td>
                    <td class="kx-td w-[17rem] max-w-[17rem]">
                        {{-- Resumen de una línea con desglose --}}
                        <details class="group">
                            <summary class="flex cursor-pointer list-none items-center gap-2 rounded outline-none hover:text-white focus-visible:text-white [&::-webkit-details-marker]:hidden">
                                <i class="fa-solid fa-chevron-right text-[10px] text-zinc-500 transition group-open:rotate-90" aria-hidden="true"></i>
                                <span class="truncate" title="{{ $orden->resumen_productos }}">{{ $orden->resumen_productos }}</span>
                            </summary>
                            <div class="mt-2 space-y-2 rounded-xl border border-zinc-800/80 bg-[#09090b] p-3">
                                @foreach ($orden->desglose as $modelo => $detalles)
                                    <div>
                                        <p class="text-xs font-semibold text-zinc-200">{{ $modelo }}</p>
                                        <div class="mt-1 flex flex-wrap gap-1">
                                            @foreach ($detalles as $detalle)
                                                <span class="rounded-md border border-zinc-800 bg-[#121215] px-1.5 py-0.5 text-[11px] text-zinc-300">T{{ $detalle->talla?->talla_etiqueta }} <span class="kx-muted">× {{ $detalle->cantidad }}</span></span>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </details>
                    </td>
                    <td class="kx-td">{{ $orden->unidades }}</td>
                    <td class="kx-td whitespace-nowrap">
                        <p class="font-medium">S/ {{ number_format($orden->costo_total, 2) }}</p>
                        <p class="text-xs {{ $orden->ganancia_estimada >= 0 ? 'text-emerald-400' : 'text-amber-400' }}" title="Ganancia estimada">Gan. S/ {{ number_format($orden->ganancia_estimada, 2) }}</p>
                    </td>
                    <td class="kx-td">
                        <span class="{{ match ($orden->estado) { 'Recibido' => 'kx-badge-ok', 'Cancelado' => 'kx-badge-agotado', default => 'kx-badge-bajo' } }}">{{ $orden->estado }}</span>
                    </td>
                    <td class="kx-td">
                        <div class="flex items-center justify-end gap-1.5">
                            @if ($orden->estado === 'Pendiente')
                                {{-- Confirmar recepción del lote --}}
                                <form action="{{ route('admin.abastecimiento.recibir', $orden) }}" method="POST" data-confirmar="¿Llegó el lote {{ $orden->codigo_lote }} completo? Se sumarán {{ $orden->unidades }} pares al stock." data-confirmar-titulo="Confirmar recepción" data-confirmar-boton="Sí, recibir lote">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="kx-btn-primary h-8 whitespace-nowrap px-3 py-0 text-xs" title="Confirmar recepción"><i class="fa-solid fa-box-open"></i>Recibir</button>
                                </form>
                            @endif
                            {{-- Guía PDF: ver o descargar --}}
                            <a href="{{ route('admin.abastecimiento.guia', $orden) }}" target="_blank" rel="noopener" class="kx-btn-ghost h-8 w-8 p-0" title="Ver guía"><i class="fa-solid fa-file-pdf"></i><span class="sr-only">Ver guía</span></a>
                            <a href="{{ route('admin.abastecimiento.guia', ['orden' => $orden, 'descargar' => 1]) }}" class="kx-btn-ghost h-8 w-8 p-0" title="Descargar guía"><i class="fa-solid fa-download"></i><span class="sr-only">Descargar</span></a>
                            @if ($orden->estado === 'Pendiente')
                                <form action="{{ route('admin.abastecimiento.cancelar', $orden) }}" method="POST" data-confirmar="El lote {{ $orden->codigo_lote }} quedará cancelado y no sumará stock. Esta acción no se puede deshacer." data-confirmar-titulo="¿Cancelar el lote?" data-confirmar-boton="Sí, cancelar lote">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="kx-btn-ghost h-8 w-8 p-0 text-zinc-500 hover:border-red-500/40 hover:bg-red-500/10 hover:text-red-400" title="Cancelar lote"><i class="fa-solid fa-ban"></i><span class="sr-only">Cancelar</span></button>
                                </form>
                            @endif
                        </div>
                        @if ($orden->estado !== 'Pendiente')
                            <p class="mt-1 whitespace-nowrap text-right text-[11px] kx-muted">{{ $orden->fecha_recepcion ? 'Recibido el ' . $orden->fecha_recepcion->format('d/m/Y') : 'Sin recepción' }}</p>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="kx-td py-8 text-center kx-muted">Aún no hay lotes de abastecimiento.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="mt-4">{{ $ordenes->links() }}</div>

{{-- Tallas más urgentes --}}
@if ($urgentes->isNotEmpty())
    <div class="kx-card mt-6 overflow-x-auto">
        <div class="flex items-center justify-between px-5 pt-5">
            <h2 class="text-lg font-bold">Más urgentes</h2>
            <a href="{{ route('admin.productos.index', ['stock' => 'critico']) }}" class="text-sm text-indigo-400 hover:underline">Ver productos con stock crítico</a>
        </div>
        <table class="mt-3 w-full text-sm">
            <thead><tr><th class="kx-th">Producto</th><th class="kx-th">Talla</th><th class="kx-th">Stock</th><th class="kx-th text-right">Acción</th></tr></thead>
            <tbody>
                @foreach ($urgentes as $talla)
                    <tr class="kx-row">
                        <td class="kx-td font-medium">{{ $talla->producto->nombre }}</td>
                        <td class="kx-td">{{ $talla->talla_etiqueta }}</td>
                        <td class="kx-td"><span class="{{ $talla->stock === 0 ? 'kx-badge-agotado' : 'kx-badge-bajo' }}">{{ $talla->stock === 0 ? 'Agotado' : $talla->stock }}</span></td>
                        <td class="kx-td text-right"><a href="{{ route('admin.abastecimiento.create', ['producto' => $talla->producto->sku, 'talla' => $talla->talla]) }}" class="kx-btn-primary px-3 py-1.5"><i class="fa-solid fa-plus"></i>Reponer</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
@endsection
