@php
    // Secciones de administración (ruta del enlace => texto). Se usan en el menú de escritorio
    // y en el de celular. Solo el admin las ve. Se marca activa toda la sección: "admin.x.*".
    $enlacesAdmin = Auth::user()->tieneRol(\App\Enums\Rol::Admin) ? [
        'admin.categorias.index' => 'Categorías',
        'admin.productos.index' => 'Productos',
        'admin.ingredientes.index' => 'Inventario',
        'admin.personal.index' => 'Personal',
        'admin.restaurante.edit' => 'Restaurante',
        'admin.reportes.index' => 'Reportes',
    ] : [];

    // Enlaces del cliente (Fase 3): carrito con contador y su historial de pedidos.
    $enlacesCliente = Auth::user()->tieneRol(\App\Enums\Rol::Cliente) ? [
        'carrito.index' => 'Carrito ('.app(\App\Services\CarritoService::class)->cantidad().')',
        'pedidos.index' => 'Mis pedidos',
    ] : [];
    // Personal (Fase 4): tablero de pedidos en curso. Va primero porque es su trabajo diario.
    $enlacesPersonal = Auth::user()->rol?->esPersonal() ? ['gestion.pedidos' => 'Pedidos'] : [];
    $enlaces = $enlacesPersonal + $enlacesAdmin + $enlacesCliente;
@endphp
<nav x-data="{ open: false }" class="bg-white border-b border-gray-100">
    <!-- Primary Navigation Menu -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            <div class="flex">
                <!-- Logo -->
                <div class="shrink-0 flex items-center">
                    <a href="{{ route('dashboard') }}">
                        <x-application-logo class="block h-9 w-auto fill-current text-gray-800" />
                    </a>
                </div>

                <!-- Navigation Links -->
                <div class="hidden space-x-8 sm:-my-px sm:ms-10 sm:flex">
                    <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                        {{ __('Dashboard') }}
                    </x-nav-link>

                    <x-nav-link :href="route('menu')" :active="request()->routeIs('menu')">
                        Menú
                    </x-nav-link>

                    {{-- Enlaces del personal y del cliente --}}
                    @foreach ($enlacesPersonal + $enlacesCliente as $ruta => $texto)
                        <x-nav-link :href="route($ruta)" :active="request()->routeIs(Str::beforeLast($ruta, '.').'.*')">
                            {{ $texto }}
                        </x-nav-link>
                    @endforeach

                    {{-- Fase 8: las secciones del admin van en un desplegable para que el menú
                         no se desborde en pantallas medianas (en celular se listan abajo). --}}
                    @if ($enlacesAdmin)
                        <div class="flex items-center">
                            <x-dropdown align="left" width="48">
                                <x-slot name="trigger">
                                    <button @class([
                                        'inline-flex items-center h-16 px-1 border-b-2 text-sm font-medium leading-5 focus:outline-none transition',
                                        'border-indigo-400 text-gray-900' => request()->routeIs('admin.*'),
                                        'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' => ! request()->routeIs('admin.*'),
                                    ])>
                                        Administración
                                        <svg class="ms-1 h-4 w-4 fill-current" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                        </svg>
                                    </button>
                                </x-slot>
                                <x-slot name="content">
                                    @foreach ($enlacesAdmin as $ruta => $texto)
                                        <x-dropdown-link :href="route($ruta)" :class="request()->routeIs(Str::beforeLast($ruta, '.').'.*') ? 'font-semibold text-gray-900' : ''">
                                            {{ $texto }}
                                        </x-dropdown-link>
                                    @endforeach
                                </x-slot>
                            </x-dropdown>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Lado derecho: campana (solo clientes) + menú del usuario / hamburguesa. --}}
            <div class="flex items-center">
            @if (Auth::user()->tieneRol(\App\Enums\Rol::Cliente))
                {{-- Fase 6 (RF-38): avisos de cambio de estado de sus pedidos. --}}
                <livewire:campana-notificaciones />
            @endif

            <!-- Settings Dropdown -->
            <div class="hidden sm:flex sm:items-center sm:ms-6">
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="inline-flex items-center px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-gray-500 bg-white hover:text-gray-700 focus:outline-none transition ease-in-out duration-150">
                            <div>{{ Auth::user()->name }} <span class="text-xs text-gray-400">({{ Auth::user()->rol?->etiqueta() }})</span></div>

                            <div class="ms-1">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </div>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        <x-dropdown-link :href="route('profile.edit')">
                            {{ __('Profile') }}
                        </x-dropdown-link>

                        <!-- Authentication -->
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf

                            <x-dropdown-link :href="route('logout')"
                                    onclick="event.preventDefault();
                                                this.closest('form').submit();">
                                {{ __('Log Out') }}
                            </x-dropdown-link>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>

            <!-- Hamburger -->
            <div class="-me-2 flex items-center sm:hidden">
                <button @click="open = ! open" class="inline-flex items-center justify-center p-2 rounded-md text-gray-400 hover:text-gray-500 hover:bg-gray-100 focus:outline-none focus:bg-gray-100 focus:text-gray-500 transition duration-150 ease-in-out">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            </div>
        </div>
    </div>

    <!-- Responsive Navigation Menu -->
    <div :class="{'block': open, 'hidden': ! open}" class="hidden sm:hidden">
        <div class="pt-2 pb-3 space-y-1">
            <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                {{ __('Dashboard') }}
            </x-responsive-nav-link>

            <x-responsive-nav-link :href="route('menu')" :active="request()->routeIs('menu')">
                Menú
            </x-responsive-nav-link>

            @foreach ($enlaces as $ruta => $texto)
                <x-responsive-nav-link :href="route($ruta)" :active="request()->routeIs(Str::beforeLast($ruta, '.').'.*')">
                    {{ $texto }}
                </x-responsive-nav-link>
            @endforeach
        </div>

        <!-- Responsive Settings Options -->
        <div class="pt-4 pb-1 border-t border-gray-200">
            <div class="px-4">
                <div class="font-medium text-base text-gray-800">{{ Auth::user()->name }}</div>
                <div class="font-medium text-sm text-gray-500">{{ Auth::user()->email }}</div>
            </div>

            <div class="mt-3 space-y-1">
                <x-responsive-nav-link :href="route('profile.edit')">
                    {{ __('Profile') }}
                </x-responsive-nav-link>

                <!-- Authentication -->
                <form method="POST" action="{{ route('logout') }}">
                    @csrf

                    <x-responsive-nav-link :href="route('logout')"
                            onclick="event.preventDefault();
                                        this.closest('form').submit();">
                        {{ __('Log Out') }}
                    </x-responsive-nav-link>
                </form>
            </div>
        </div>
    </div>
</nav>
