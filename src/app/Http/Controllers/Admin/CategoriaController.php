<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CategoriaRequest;
use App\Models\Categoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * CRUD de categorías del menú (solo administrador).
 *
 * Es un "resource controller": sus 7 métodos siguen la convención de Laravel
 * y Route::resource() crea las rutas automáticamente:
 *
 *   GET    /admin/categorias                  index    listado
 *   GET    /admin/categorias/create           create   formulario nuevo
 *   POST   /admin/categorias                  store    guardar nuevo
 *   GET    /admin/categorias/{categoria}/edit edit     formulario editar
 *   PUT    /admin/categorias/{categoria}      update   guardar cambios
 *   DELETE /admin/categorias/{categoria}      destroy  eliminar
 *   (show no se usa)
 *
 * Nota: en ningún lugar filtramos por tenant_id. Lo hace el global scope de
 * BelongsToTenant, y {categoria} de otro restaurante da 404 (route model binding).
 */
class CategoriaController extends Controller
{
    public function index(): View
    {
        return view('admin.categorias.index', [
            // withCount agrega la columna productos_count con UNA sola consulta (sin N+1).
            'categorias' => Categoria::withCount('productos')->orderBy('orden')->orderBy('nombre')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.categorias.create', [
            'categoria' => new Categoria(['activo' => true, 'orden' => Categoria::max('orden') + 1]),
        ]);
    }

    public function store(CategoriaRequest $request): RedirectResponse
    {
        // validated() devuelve SOLO los campos que pasaron la validación
        // (protege contra campos extra como tenant_id enviados a mano).
        $categoria = Categoria::create($request->validated());

        return redirect()->route('admin.categorias.index')
            ->with('status', "Categoría «{$categoria->nombre}» creada.");
    }

    public function edit(Categoria $categoria): View
    {
        return view('admin.categorias.edit', ['categoria' => $categoria]);
    }

    public function update(CategoriaRequest $request, Categoria $categoria): RedirectResponse
    {
        $categoria->update($request->validated());

        return redirect()->route('admin.categorias.index')
            ->with('status', "Categoría «{$categoria->nombre}» actualizada.");
    }

    public function destroy(Categoria $categoria): RedirectResponse
    {
        // La base de datos lo impediría (restrictOnDelete), pero es mejor
        // avisar con un mensaje claro que mostrar un error 500.
        if ($categoria->productos()->exists()) {
            return back()->with('error', "No se puede eliminar «{$categoria->nombre}»: tiene productos. Muévelos o desactiva la categoría.");
        }

        $categoria->delete();

        return redirect()->route('admin.categorias.index')
            ->with('status', "Categoría «{$categoria->nombre}» eliminada.");
    }
}
