<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Mis pedidos</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <x-flash />

            <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Pedido</th>
                            <th class="px-4 py-3">Fecha</th>
                            <th class="px-4 py-3">Entrega</th>
                            <th class="px-4 py-3">Productos</th>
                            <th class="px-4 py-3">Total</th>
                            <th class="px-4 py-3">Estado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($pedidos as $pedido)
                            <tr>
                                <td class="px-4 py-3">
                                    <a href="{{ route('pedidos.show', $pedido) }}" class="font-medium text-indigo-600 hover:text-indigo-800">{{ $pedido->numero() }}</a>
                                </td>
                                <td class="px-4 py-3 text-gray-500">{{ $pedido->created_at->format('d/m/Y H:i') }}</td>
                                <td class="px-4 py-3">{{ $pedido->tipo_entrega->etiqueta() }}</td>
                                <td class="px-4 py-3">{{ $pedido->detalles_count }}</td>
                                <td class="px-4 py-3 font-medium">${{ $pedido->total }}</td>
                                <td class="px-4 py-3">
                                    <span class="rounded px-2 py-0.5 text-xs font-medium {{ $pedido->estado->color() }}">{{ $pedido->estado->etiqueta() }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-6 text-center text-gray-500">
                                    Aún no has hecho pedidos. <a href="{{ route('menu') }}" class="text-indigo-600 hover:text-indigo-800">Ver el menú</a>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $pedidos->links() }}
        </div>
    </div>
</x-app-layout>
