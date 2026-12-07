<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Pedidos en curso</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            {{-- Fase 6: el tablero es un componente Livewire (app/Livewire/TableroPedidos.php)
                 que se actualiza solo y ejecuta las acciones sin recargar la página. --}}
            <livewire:tablero-pedidos />
        </div>
    </div>
</x-app-layout>
