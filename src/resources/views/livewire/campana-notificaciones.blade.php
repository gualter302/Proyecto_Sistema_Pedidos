{{-- Campana del cliente. wire:poll consulta cada 15 s si llegaron notificaciones nuevas.
     El desplegable se abre/cierra con Alpine (x-data), que viene incluido con Livewire. --}}
<div wire:poll.15s.visible class="relative" x-data="{ abierto: false }" @click.outside="abierto = false">
    <button type="button" @click="abierto = ! abierto" class="relative rounded-full p-2 text-gray-500 hover:text-gray-700 focus:outline-none" aria-label="Notificaciones">
        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" />
        </svg>
        @if ($sinLeer > 0)
            <span class="absolute -top-0.5 -right-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-600 px-1 text-xs font-bold text-white">{{ $sinLeer > 9 ? '9+' : $sinLeer }}</span>
        @endif
    </button>

    <div x-show="abierto" x-cloak x-transition class="absolute right-0 z-50 mt-2 w-80 rounded-md bg-white shadow-lg ring-1 ring-black/5">
        <div class="flex items-center justify-between border-b border-gray-100 px-4 py-2">
            <span class="text-sm font-semibold text-gray-800">Notificaciones</span>
            @if ($sinLeer > 0)
                <button type="button" wire:click="marcarTodasLeidas" class="text-xs text-indigo-600 hover:underline">Marcar todas como leídas</button>
            @endif
        </div>

        <ul class="max-h-96 divide-y divide-gray-100 overflow-y-auto">
            @forelse ($notificaciones as $notificacion)
                <li wire:key="notificacion-{{ $notificacion->id }}">
                    <button type="button" wire:click="abrir('{{ $notificacion->id }}')"
                        @class(['block w-full px-4 py-3 text-left text-sm hover:bg-gray-50', 'bg-indigo-50' => $notificacion->unread()])>
                        <span @class(['block', 'font-semibold text-gray-900' => $notificacion->unread(), 'text-gray-700' => $notificacion->read()])>
                            {{ $notificacion->data['mensaje'] ?? 'Tu pedido cambió de estado.' }}
                        </span>
                        @if (! empty($notificacion->data['motivo']))
                            <span class="block text-xs text-gray-500">Motivo: {{ $notificacion->data['motivo'] }}</span>
                        @endif
                        <span class="block text-xs text-gray-400">{{ $notificacion->created_at->locale('es')->diffForHumans() }}</span>
                    </button>
                </li>
            @empty
                <li class="px-4 py-6 text-center text-sm text-gray-500">No tienes notificaciones.</li>
            @endforelse
        </ul>
    </div>
</div>
