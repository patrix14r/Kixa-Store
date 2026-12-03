<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Boleta {{ $pedido->codigo_orden }}</title>
    {{-- Estilos del ticket de 80 mm --}}
    <link rel="stylesheet" href="{{ resource_path('css/ticket.css') }}">
</head>
<body>
    {{-- Encabezado centrado de la empresa --}}
    <div class="centro">
        <img src="{{ $logo }}" alt="KixaStore" class="logo">
        <p class="empresa">{{ strtoupper($empresa['nombre']) }}</p>
        <p class="dato">{{ $empresa['direccion'] }}</p>
        <p class="dato">{{ $empresa['web'] }}</p>
    </div>

    <div class="separador"></div>

    <div class="centro">
        <p class="titulo">BOLETA DE VENTA</p>
        <p class="codigo">{{ $pedido->codigo_orden }}</p>
    </div>

    <div class="separador"></div>

    {{-- Datos del cliente --}}
    <table class="datos">
        <tr><td class="etiqueta">Fecha</td><td>{{ $pedido->created_at?->format('d/m/Y H:i') }}</td></tr>
        <tr><td class="etiqueta">Cliente</td><td>{{ $pedido->usuario?->name ?? 'Cliente' }}</td></tr>
        <tr><td class="etiqueta">DNI</td><td>{{ $pedido->usuario?->dni ?: '—' }}</td></tr>
        <tr><td class="etiqueta">Envío a</td><td>{{ $pedido->direccion_envio }}</td></tr>
    </table>

    <div class="separador"></div>

    {{-- Listado compacto de zapatillas --}}
    <table class="items">
        <thead>
            <tr>
                <th>Descripción</th>
                <th class="num">Importe</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($pedido->items as $linea)
                <tr>
                    <td>{{ $linea->producto?->nombre ?? 'Producto no disponible' }}</td>
                    <td class="num">S/ {{ number_format($linea->subtotal, 2) }}</td>
                </tr>
                <tr class="detalle">
                    <td colspan="2">{{ $linea->cantidad }} x S/ {{ number_format($linea->precio_unitario, 2) }} · Talla {{ $linea->talla_etiqueta }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="separador"></div>

    {{-- Totales con IGV --}}
    <table class="totales">
        <tr><td>Op. Gravada</td><td class="num">S/ {{ number_format($pedido->subtotal, 2) }}</td></tr>
        <tr><td>IGV (18%)</td><td class="num">S/ {{ number_format($pedido->igv, 2) }}</td></tr>
        <tr><td>Envío</td><td class="num">{{ (float) $pedido->costo_envio > 0 ? 'S/ ' . number_format($pedido->costo_envio, 2) : 'Gratis' }}</td></tr>
        <tr class="total"><td>TOTAL</td><td class="num">S/ {{ number_format($pedido->total, 2) }}</td></tr>
    </table>

    <div class="separador"></div>

    {{-- Pago y estado --}}
    <table class="datos">
        <tr><td class="etiqueta">Pago</td><td>{{ $pedido->metodo_pago_detalle }}</td></tr>
        <tr><td class="etiqueta">Estado</td><td>{{ $pedido->estado }}</td></tr>
    </table>

    <div class="separador"></div>

    {{-- Pie del ticket --}}
    <div class="centro">
        <p class="gracias">¡Gracias por tu compra!</p>
        <p class="pie">Comprobante generado por el sistema.</p>
        <p class="pie">Proyecto académico, sin valor tributario.</p>
    </div>
</body>
</html>
