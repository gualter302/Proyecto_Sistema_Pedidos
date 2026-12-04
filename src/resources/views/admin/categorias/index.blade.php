<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Categorías del menú</h2>
            <a href="{{ route('admin.categorias.create') }}"
               class="inline-flex items-center px-4 py-2 bg-gray-800 rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700">
                Nueva categoría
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
                            <th class="px-4 py-3">Orden</th>
                            <th class="px-4 py-3">Nombre</th>
                            <th class="px-4 py-3">Productos</th>
                            <th class="px-4 py-3">Estado</th>
                            <th class="px-4 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($categorias as $categoria)
                            <tr>
                                <td class="px-4 py-3 text-gray-500">{{ $categoria->orden }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-gray-900">{{ $categoria->nombre }}</div>
                                    @if ($categoria->descripcion)
                                        <div class="text-gray-500">{{ $categoria->descripcion }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">{{ $categoria->productos_count }}</td>
                                <td class="px-4 py-3">
                                    @if ($categoria->activo)
                                        <span class="rounded bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700">Activa</span>
                                    @else
                                        <span class="rounded bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Inactiva</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex justify-end gap-3">
                                        <a href="{{ route('admin.categorias.edit', $categoria) }}" class="text-indigo-600 hover:text-indigo-800">Editar</a>

                                        {{-- Los navegadores solo envían GET y POST. @method('DELETE') agrega un campo
                                             oculto _method=DELETE que Laravel usa para llamar a destroy(). --}}
                                        <form method="POST" action="{{ route('admin.categorias.destroy', $categoria) }}"
                                              onsubmit="return confirm({{ Js::from('¿Eliminar la categoría '.$categoria->nombre.'?') }})">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-red-600 hover:text-red-800">Eliminar</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-6 text-center text-gray-500">Aún no hay categorías.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
