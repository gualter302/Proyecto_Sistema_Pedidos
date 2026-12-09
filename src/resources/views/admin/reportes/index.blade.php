{{-- Reportes del restaurante (RF-42 ventas, RF-43 más vendidos, RF-44 tiempos por etapa). --}}
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Reportes</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            {{-- Filtro por rango de fechas (GET: el rango queda en la URL y se puede compartir). --}}
            <form method="GET" action="{{ route('admin.reportes.index') }}" class="bg-white shadow-sm sm:rounded-lg p-4 flex flex-wrap items-end gap-4">
                <div>
                    <x-input-label for="desde" value="Desde" />
                    <x-text-input id="desde" name="desde" type="date" class="mt-1" :value="$desde->toDateString()" />
                </div>
                <div>
                    <x-input-label for="hasta" value="Hasta" />
                    <x-text-input id="hasta" name="hasta" type="date" class="mt-1" :value="$hasta->toDateString()" />
                </div>
                <x-primary-button>Ver</x-primary-button>
                <div class="flex gap-3 text-sm">
                    <a class="text-indigo-600 hover:underline" href="{{ route('admin.reportes.index', ['desde' => today()->toDateString(), 'hasta' => today()->toDateString()]) }}">Hoy</a>
                    <a class="text-indigo-600 hover:underline" href="{{ route('admin.reportes.index') }}">Últimos 7 días</a>
                    <a class="text-indigo-600 hover:underline" href="{{ route('admin.reportes.index', ['desde' => today()->startOfMonth()->toDateString(), 'hasta' => today()->toDateString()]) }}">Este mes</a>
                </div>
                <div class="w-full">
                    <x-input-error :messages="array_merge($errors->get('desde'), $errors->get('hasta'))" />
                </div>
            </form>

            {{-- RF-42: resumen de ventas --}}
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="bg-white shadow-sm sm:rounded-lg p-5">
                    <p class="text-sm text-gray-500">Ventas</p>
                    <p class="mt-1 text-2xl font-semibold text-gray-900">${{ $ventas['total'] }}</p>
                </div>
                <div class="bg-white shadow-sm sm:rounded-lg p-5">
                    <p class="text-sm text-gray-500">Pedidos vendidos</p>
                    <p class="mt-1 text-2xl font-semibold text-gray-900">{{ $ventas['pedidos'] }}</p>
                </div>
                <div class="bg-white shadow-sm sm:rounded-lg p-5">
                    <p class="text-sm text-gray-500">Ticket promedio</p>
                    <p class="mt-1 text-2xl font-semibold text-gray-900">${{ $ventas['ticket_promedio'] }}</p>
                </div>
                <div class="bg-white shadow-sm sm:rounded-lg p-5">
                    <p class="text-sm text-gray-500">No concretados</p>
                    <p class="mt-1 text-sm text-gray-700">
                        {{ $ventas['no_concretados']['cancelado'] }} cancelados ·
                        {{ $ventas['no_concretados']['rechazado'] }} rechazados ·
                        {{ $ventas['no_concretados']['expirado'] }} expirados
                    </p>
                </div>
            </div>

            <div class="grid gap-6 lg:grid-cols-2">
                {{-- Ventas por día, con una barra proporcional al día de más ventas. --}}
                <div class="bg-white shadow-sm sm:rounded-lg p-6">
                    <h3 class="text-sm font-semibold text-gray-800">Ventas por día</h3>
                    @php $maximo = max(1, (float) $ventas['por_dia']->max('total')); @endphp
                    <table class="mt-4 w-full text-sm">
                        <thead class="text-left text-xs uppercase text-gray-500">
                            <tr><th class="py-2">Fecha</th><th>Pedidos</th><th class="w-1/2">Total</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($ventas['por_dia'] as $dia)
                                <tr>
                                    <td class="py-2 whitespace-nowrap">{{ \Carbon\Carbon::parse($dia['fecha'])->format('d/m/Y') }}</td>
                                    <td>{{ $dia['pedidos'] }}</td>
                                    <td>
                                        <div class="flex items-center gap-2">
                                            <div class="h-3 rounded bg-indigo-500" style="width: {{ round((float) $dia['total'] / $maximo * 100) }}%"></div>
                                            <span class="whitespace-nowrap">${{ $dia['total'] }}</span>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="py-6 text-center text-gray-500">Sin ventas en este rango.</td></tr>
                            @endforelse
                        </tbody>
                    </table>

                    @if ($ventas['por_tipo']->isNotEmpty())
                        <p class="mt-4 text-sm text-gray-600">
                            @foreach ($ventas['por_tipo'] as $tipo)
                                <span class="me-4">{{ \App\Enums\TipoEntrega::from($tipo['tipo_entrega'])->etiqueta() }}: {{ $tipo['pedidos'] }} pedidos (${{ $tipo['total'] }})</span>
                            @endforeach
                        </p>
                    @endif
                </div>

                {{-- RF-43: productos más vendidos --}}
                <div class="bg-white shadow-sm sm:rounded-lg p-6">
                    <h3 class="text-sm font-semibold text-gray-800">Productos más vendidos</h3>
                    <table class="mt-4 w-full text-sm">
                        <thead class="text-left text-xs uppercase text-gray-500">
                            <tr><th class="py-2">#</th><th>Producto</th><th class="text-right">Unidades</th><th class="text-right">Ingresos</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($masVendidos as $i => $producto)
                                <tr>
                                    <td class="py-2 text-gray-400">{{ $i + 1 }}</td>
                                    <td>{{ $producto['nombre'] }}</td>
                                    <td class="text-right">{{ $producto['unidades'] }}</td>
                                    <td class="text-right">${{ $producto['ingresos'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-6 text-center text-gray-500">Sin ventas en este rango.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- RF-44: tiempos promedio por etapa --}}
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <h3 class="text-sm font-semibold text-gray-800">Tiempo promedio por etapa</h3>
                <p class="mt-1 text-xs text-gray-500">Calculado con el historial de estados de los pedidos entregados en el rango.</p>
                <table class="mt-4 w-full text-sm">
                    <thead class="text-left text-xs uppercase text-gray-500">
                        <tr><th class="py-2">Etapa</th><th class="text-right">Promedio</th><th class="text-right">Pedidos medidos</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($tiempos as $clave => $t)
                            <tr @class(['font-semibold' => $clave === 'total'])>
                                <td class="py-2">{{ $t['etapa'] }}</td>
                                <td class="text-right">{{ $t['minutos'] === null ? '—' : $t['minutos'].' min' }}</td>
                                <td class="text-right">{{ $t['pedidos'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
