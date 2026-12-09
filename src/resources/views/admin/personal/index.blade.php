<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Personal del restaurante</h2>
            <a href="{{ route('admin.personal.create') }}"
               class="inline-flex items-center px-4 py-2 bg-gray-800 rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700">
                Nuevo empleado
            </a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">
            <x-flash />

            <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Nombre</th>
                            <th class="px-4 py-3">Correo</th>
                            <th class="px-4 py-3">Rol</th>
                            <th class="px-4 py-3">Estado</th>
                            <th class="px-4 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($personal as $usuario)
                            <tr @class(['text-gray-400' => ! $usuario->activo])>
                                <td class="px-4 py-3 font-medium">{{ $usuario->name }}</td>
                                <td class="px-4 py-3">{{ $usuario->email }}</td>
                                <td class="px-4 py-3">{{ $usuario->rol->etiqueta() }}</td>
                                <td class="px-4 py-3">
                                    @if ($usuario->activo)
                                        <span class="rounded bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700">Activo</span>
                                    @else
                                        <span class="rounded bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Inactivo</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex justify-end gap-3">
                                        <a href="{{ route('admin.personal.edit', $usuario) }}" class="text-indigo-600 hover:text-indigo-800">Editar</a>
                                        <form method="POST" action="{{ route('admin.personal.estado', $usuario) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" @class(['text-red-600 hover:text-red-800' => $usuario->activo, 'text-green-700 hover:text-green-900' => ! $usuario->activo])>
                                                {{ $usuario->activo ? 'Desactivar' : 'Activar' }}
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-6 text-center text-gray-500">Aún no hay personal de cocina ni repartidores.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
