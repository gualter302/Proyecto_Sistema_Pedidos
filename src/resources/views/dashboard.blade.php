<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ $tenant->nombre }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6 text-gray-900">
                <p>Hola, <strong>{{ auth()->user()->name }}</strong>.</p>
                <p class="mt-1 text-sm text-gray-600">
                    Tu rol en este restaurante:
                    <span class="inline-block rounded bg-indigo-50 px-2 py-0.5 font-medium text-indigo-700">
                        {{ auth()->user()->rol?->etiqueta() }}
                    </span>
                </p>
                <p class="mt-1 text-sm text-gray-500">
                    Horario: {{ substr($tenant->hora_apertura, 0, 5) }} a {{ substr($tenant->hora_cierre, 0, 5) }}
                    · Envío ${{ $tenant->costo_envio }} · Pedido mínimo ${{ $tenant->monto_minimo }}
                </p>
            </div>

            @if ($bajoStock->isNotEmpty())
                <div role="alert" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                    <span><strong>{{ $bajoStock->count() }} {{ $bajoStock->count() === 1 ? 'ingrediente necesita' : 'ingredientes necesitan' }} reabastecerse:</strong> {{ $bajoStock->join(', ') }}.</span>
                    <a href="{{ route('admin.ingredientes.index', ['bajo_stock' => 1]) }}" class="font-medium underline">Ver inventario</a>
                </div>
            @endif

            @if ($usuariosPorRol->isNotEmpty())
                <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    @foreach (\App\Enums\Rol::cases() as $rol)
                        <div class="bg-white shadow-sm sm:rounded-lg p-4">
                            <div class="text-sm text-gray-500">{{ $rol->etiqueta() }}</div>
                            <div class="text-2xl font-semibold">{{ $usuariosPorRol[$rol->value] ?? 0 }}</div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
