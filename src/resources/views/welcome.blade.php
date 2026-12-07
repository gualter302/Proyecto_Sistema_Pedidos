<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $tenant?->nombre ?? config('app.name') }}</title>
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body class="font-sans antialiased bg-gray-100 text-gray-900">
        <div class="min-h-screen flex flex-col items-center justify-center px-4 py-10">
            <div class="w-full max-w-md bg-white shadow-sm rounded-lg p-8">

                @if ($tenant)
                    {{-- ===== Subdominio de un restaurante ===== --}}
                    <h1 class="text-2xl font-semibold text-center">{{ $tenant->nombre }}</h1>
                    <p class="mt-2 text-sm text-gray-500 text-center">
                        Atendemos de {{ substr($tenant->hora_apertura, 0, 5) }} a {{ substr($tenant->hora_cierre, 0, 5) }}.
                    </p>

                    <div class="mt-6 flex flex-col gap-3">
                        <a href="{{ route('menu') }}" class="inline-flex justify-center px-4 py-2 bg-indigo-600 rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-500">Ver el menú</a>
                        @auth
                            <a href="{{ route('dashboard') }}" class="inline-flex justify-center px-4 py-2 bg-gray-800 rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700">Ir a mi panel</a>
                        @else
                            <a href="{{ route('login') }}" class="inline-flex justify-center px-4 py-2 bg-gray-800 rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700">Iniciar sesión</a>
                            <a href="{{ route('register') }}" class="inline-flex justify-center px-4 py-2 bg-white border border-gray-300 rounded-md font-semibold text-xs text-gray-700 uppercase tracking-widest hover:bg-gray-50">Crear cuenta de cliente</a>
                        @endauth
                    </div>
                @else
                    {{-- ===== Dominio central ===== --}}
                    <h1 class="text-2xl font-semibold text-center">{{ config('app.name') }}</h1>
                    <p class="mt-2 text-sm text-gray-500 text-center">Pedidos de comida en línea para restaurantes.</p>

                    <h2 class="mt-6 text-sm font-semibold text-gray-700">Restaurantes</h2>
                    <ul class="mt-2 divide-y divide-gray-100 rounded-md border border-gray-200">
                        @forelse ($restaurantes as $restaurante)
                            <li>
                                <a href="{{ $restaurante->url(request()) }}" class="flex justify-between px-4 py-3 text-sm hover:bg-gray-50">
                                    <span>{{ $restaurante->nombre }}</span>
                                    <span class="font-mono text-gray-400">{{ $restaurante->slug }}</span>
                                </a>
                            </li>
                        @empty
                            <li class="px-4 py-3 text-sm text-gray-500">Aún no hay restaurantes registrados.</li>
                        @endforelse
                    </ul>

                    <a href="{{ route('register') }}" class="mt-6 flex justify-center px-4 py-2 bg-gray-800 rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700">Registrar mi restaurante</a>
                @endif
            </div>

            <p class="mt-6 text-xs text-gray-400">Laravel v{{ \Illuminate\Foundation\Application::VERSION }} · PostgreSQL · Multitenant</p>
        </div>
        @livewireScriptConfig {{-- datos que necesita Livewire (CSRF, URL de actualización) --}}
    </body>
</html>
