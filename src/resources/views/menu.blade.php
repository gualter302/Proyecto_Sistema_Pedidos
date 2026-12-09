{{-- Menú público de un restaurante (RF-15). Página independiente: no usa el layout del panel
     porque la ven también visitantes sin sesión. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Menú · {{ $tenant->nombre }}</title>
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased bg-gray-100 text-gray-900">
        <header class="bg-white shadow-sm">
            <div class="max-w-5xl mx-auto px-4 py-6 sm:px-6 lg:px-8 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-semibold">{{ $tenant->nombre }}</h1>
                    <p class="mt-1 text-sm text-gray-500">
                        @if ($tenant->estaAbierto())
                            <span class="font-medium text-green-700">Abierto ahora</span>
                        @else
                            <span class="font-medium text-red-700">Cerrado</span>
                        @endif
                        · {{ substr($tenant->hora_apertura, 0, 5) }} a {{ substr($tenant->hora_cierre, 0, 5) }}
                        · Envío ${{ $tenant->costo_envio }} · Pedido mínimo ${{ $tenant->monto_minimo }}
                    </p>
                    @if ($tenant->direccion || $tenant->telefono)
                        <p class="mt-1 text-xs text-gray-400">{{ collect([$tenant->direccion, $tenant->telefono])->filter()->join(' · ') }}</p>
                    @endif
                </div>
                <div class="flex gap-2 text-sm">
                    @auth
                        <a href="{{ route('dashboard') }}" class="rounded-md bg-gray-800 px-4 py-2 font-semibold text-white hover:bg-gray-700">Mi panel</a>
                    @else
                        <a href="{{ route('login') }}" class="rounded-md bg-gray-800 px-4 py-2 font-semibold text-white hover:bg-gray-700">Iniciar sesión</a>
                        <a href="{{ route('register') }}" class="rounded-md border border-gray-300 bg-white px-4 py-2 font-semibold text-gray-700 hover:bg-gray-50">Crear cuenta</a>
                    @endauth
                </div>
            </div>
        </header>

        <main class="max-w-5xl mx-auto px-4 py-8 sm:px-6 lg:px-8 space-y-10">
            @forelse ($categorias as $categoria)
                <section>
                    <h2 class="text-lg font-semibold text-gray-800">{{ $categoria->nombre }}</h2>
                    @if ($categoria->descripcion)
                        <p class="text-sm text-gray-500">{{ $categoria->descripcion }}</p>
                    @endif

                    <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($categoria->productos as $producto)
                            @php $porciones = $producto->porcionesDisponibles(); @endphp
                            <article @class(['flex flex-col overflow-hidden rounded-lg bg-white shadow-sm', 'opacity-60' => $porciones === 0])>
                                @if ($url = $producto->urlImagen())
                                    <img src="{{ $url }}" alt="{{ $producto->nombre }}" class="h-40 w-full object-cover" loading="lazy">
                                @endif
                                <div class="flex flex-1 flex-col p-4">
                                    <div class="flex items-start justify-between gap-2">
                                        <h3 class="font-medium text-gray-900">{{ $producto->nombre }}</h3>
                                        <span class="font-semibold">${{ $producto->precio }}</span>
                                    </div>
                                    @if ($producto->descripcion)
                                        <p class="mt-1 text-sm text-gray-500">{{ $producto->descripcion }}</p>
                                    @endif

                                    {{-- Porciones calculadas con el stock disponible de cada ingrediente (receta). --}}
                                    <p class="mt-auto pt-3 text-xs">
                                        @if ($porciones === 0)
                                            <span class="rounded bg-red-50 px-2 py-0.5 font-medium text-red-700">Agotado</span>
                                        @elseif ($porciones !== null && $porciones <= \App\Http\Controllers\MenuController::POCAS_PORCIONES)
                                            <span class="rounded bg-amber-50 px-2 py-0.5 font-medium text-amber-700">¡Quedan {{ $porciones }}!</span>
                                        @else
                                            <span class="rounded bg-green-50 px-2 py-0.5 font-medium text-green-700">Disponible</span>
                                        @endif
                                    </p>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @empty
                <p class="rounded-lg bg-white p-6 text-center text-gray-500 shadow-sm">Este restaurante aún no publica su menú.</p>
            @endforelse

            <p class="text-xs text-gray-400">Los pedidos en línea se habilitan en la siguiente fase del proyecto.</p>
        </main>
    </body>
</html>
