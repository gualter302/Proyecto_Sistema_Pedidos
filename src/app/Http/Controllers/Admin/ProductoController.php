<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductoRequest;
use App\Models\Categoria;
use App\Models\Ingrediente;
use App\Models\Producto;
use App\Services\ProductoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * CRUD de productos y su receta (solo administrador).
 *
 * El controlador es "delgado": valida con ProductoRequest, delega el guardado
 * a ProductoService y responde. No contiene reglas de negocio.
 */
class ProductoController extends Controller
{
    /** Laravel inyecta el servicio automáticamente (inyección de dependencias). */
    public function __construct(private ProductoService $productos) {}

    public function index(Request $request): View
    {
        $productos = Producto::with(['categoria', 'ingredientes'])  // eager loading: evita N+1
            ->when($request->integer('categoria'), fn ($q, $id) => $q->where('categoria_id', $id))
            ->orderBy('nombre')
            ->get();

        return view('admin.productos.index', [
            'productos' => $productos,
            'categorias' => Categoria::orderBy('orden')->orderBy('nombre')->get(),
            'categoriaActual' => $request->integer('categoria') ?: null,
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin.productos.create', $this->datosFormulario(
            new Producto(['disponible' => true, 'categoria_id' => $request->integer('categoria') ?: null])
        ));
    }

    public function store(ProductoRequest $request): RedirectResponse
    {
        $producto = $this->productos->guardar(new Producto, $request->validated(), $request->file('imagen'));

        return redirect()->route('admin.productos.index')
            ->with('status', "Producto «{$producto->nombre}» creado.");
    }

    public function edit(Producto $producto): View
    {
        return view('admin.productos.edit', $this->datosFormulario($producto->load('ingredientes')));
    }

    public function update(ProductoRequest $request, Producto $producto): RedirectResponse
    {
        $this->productos->guardar($producto, $request->validated(), $request->file('imagen'));

        return redirect()->route('admin.productos.index')
            ->with('status', "Producto «{$producto->nombre}» actualizado.");
    }

    public function destroy(Producto $producto): RedirectResponse
    {
        // Un producto que ya aparece en pedidos no se borra: el historial de ventas y los
        // reportes lo necesitan (la FK restrictOnDelete daría un error 500). Se desactiva.
        if ($producto->detallesPedido()->exists()) {
            return back()->with('error', "No se puede eliminar «{$producto->nombre}»: ya tiene pedidos. Desmarca «Disponible» para quitarlo del menú.");
        }

        $this->productos->eliminar($producto);

        return redirect()->route('admin.productos.index')
            ->with('status', "Producto «{$producto->nombre}» eliminado.");
    }

    /** Datos que necesitan los formularios de crear y editar. */
    private function datosFormulario(Producto $producto): array
    {
        // Filas de la receta para el formulario: si la validación falló, las que envió el usuario (old);
        // si no, la receta guardada del producto.
        $receta = old('receta', $producto->ingredientes->map(fn ($i) => [
            'ingrediente_id' => $i->id,
            'cantidad' => $i->pivot->cantidad,
        ])->values()->all());

        return [
            'producto' => $producto,
            'categorias' => Categoria::orderBy('orden')->orderBy('nombre')->get(),
            'ingredientes' => Ingrediente::orderBy('nombre')->get(['id', 'nombre', 'unidad']),
            'receta' => $receta,
        ];
    }
}
