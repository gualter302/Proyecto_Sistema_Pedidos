{{-- Fase 9: comprobante PDF del pedido. Lo genera el job GenerarComprobantePedido con dompdf
     (HTML simple con estilos en línea: dompdf no usa Tailwind ni JavaScript). --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Comprobante {{ $pedido->numero() }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #222; }
        h1 { font-size: 18px; margin: 0; }
        .muted { color: #666; }
        table { width: 100%; border-collapse: collapse; margin-top: 14px; }
        th, td { padding: 6px; border-bottom: 1px solid #ddd; text-align: left; }
        .num { text-align: right; }
        .total td { font-weight: bold; border-bottom: none; }
    </style>
</head>
<body>
    <h1>{{ $pedido->tenant->nombre }}</h1>
    <p class="muted">Comprobante del pedido {{ $pedido->numero() }} · {{ $pedido->created_at->format('d/m/Y H:i') }}</p>

    <p>
        <strong>Cliente:</strong> {{ $pedido->cliente?->name }} ({{ $pedido->cliente?->email }})<br>
        <strong>Entrega:</strong> {{ $pedido->tipo_entrega->etiqueta() }}
        @if ($pedido->direccion) · {{ $pedido->direccion }} @endif<br>
        <strong>Estado al generar:</strong> {{ $pedido->estado->etiqueta() }}
    </p>

    <table>
        <thead>
            <tr><th>Producto</th><th class="num">Cant.</th><th class="num">Precio</th><th class="num">Subtotal</th></tr>
        </thead>
        <tbody>
            @foreach ($pedido->detalles as $linea)
                <tr>
                    <td>{{ $linea->nombre_producto }}</td>
                    <td class="num">{{ $linea->cantidad }}</td>
                    <td class="num">${{ $linea->precio_unitario }}</td>
                    <td class="num">${{ $linea->subtotal }}</td>
                </tr>
            @endforeach
            <tr><td colspan="3" class="num">Subtotal</td><td class="num">${{ $pedido->subtotal }}</td></tr>
            <tr><td colspan="3" class="num">Envío</td><td class="num">${{ $pedido->costo_envio }}</td></tr>
            <tr class="total"><td colspan="3" class="num">Total</td><td class="num">${{ $pedido->total }}</td></tr>
        </tbody>
    </table>

    <table>
        <thead><tr><th>Movimiento</th><th>Método</th><th>Referencia</th><th class="num">Monto</th></tr></thead>
        <tbody>
            @foreach ($pedido->pagos as $pago)
                <tr>
                    <td>{{ $pago->tipo->etiqueta() }}</td>
                    <td>{{ $pago->metodo->etiqueta() }}</td>
                    <td>{{ $pago->referencia }}</td>
                    <td class="num">${{ $pago->monto }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="muted">Pago simulado con fines académicos. Documento generado en segundo plano por la cola de trabajos.</p>
</body>
</html>
