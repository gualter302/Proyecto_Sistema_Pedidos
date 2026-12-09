{{-- Botones del flujo del pedido. Cada @can pregunta a PedidoPolicy si ESTE usuario puede
     hacer ESA acción con el pedido en su estado actual; si no, el botón ni aparece. --}}
@php
    $boton = 'rounded-md px-3 py-1.5 text-xs font-semibold text-white';
@endphp
<div class="flex flex-wrap items-start gap-2" x-data="{ rechazando: false }">
    @can('aceptar', $pedido)
        <form method="POST" action="{{ route('pedidos.aceptar', $pedido) }}">
            @csrf
            <button type="submit" class="{{ $boton }} bg-indigo-600 hover:bg-indigo-500">Aceptar y preparar</button>
        </form>
    @endcan

    @can('rechazar', $pedido)
        <button type="button" x-show="! rechazando" @click="rechazando = true"
                class="rounded-md border border-red-300 px-3 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-50">Rechazar</button>
        <form method="POST" action="{{ route('pedidos.rechazar', $pedido) }}" x-show="rechazando" x-cloak class="flex gap-2">
            @csrf
            <input name="motivo" required maxlength="255" placeholder="Motivo del rechazo"
                   class="w-48 rounded-md border-gray-300 py-1 text-xs shadow-sm">
            <button type="submit" class="{{ $boton }} bg-red-600 hover:bg-red-500">Confirmar</button>
            <button type="button" @click="rechazando = false" class="text-xs text-gray-500">Cancelar</button>
        </form>
    @endcan

    @can('marcarListo', $pedido)
        <form method="POST" action="{{ route('pedidos.listo', $pedido) }}">
            @csrf
            <button type="submit" class="{{ $boton }} bg-indigo-600 hover:bg-indigo-500">Marcar listo</button>
        </form>
    @endcan

    @can('tomar', $pedido)
        <form method="POST" action="{{ route('pedidos.tomar', $pedido) }}">
            @csrf
            <button type="submit" class="{{ $boton }} bg-indigo-600 hover:bg-indigo-500">Tomar pedido</button>
        </form>
    @endcan

    @can('entregar', $pedido)
        <form method="POST" action="{{ route('pedidos.entregar', $pedido) }}">
            @csrf
            <button type="submit" class="{{ $boton }} bg-green-600 hover:bg-green-500">
                {{ $pedido->esDelivery() ? 'Marcar entregado' : 'Entregado al cliente' }}
            </button>
        </form>
    @endcan
</div>
