<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\IngredienteRequest;
use App\Http\Requests\Admin\MovimientoStockRequest;
use App\Models\Ingrediente;
use App\Services\InventarioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Inventario de ingredientes (RF-11, RF-13, RF-14). Solo administrador.
 *
 *   index   listado (con filtro "solo bajo stock")
 *   show    detalle + historial de movimientos + formularios de entrada y ajuste
 *   movimiento  POST /admin/ingredientes/{ingrediente}/movimientos  (entrada o ajuste)
 */
class IngredienteController extends Controller
{
    public function __construct(private InventarioService $inventario) {}

    public function index(Request $request): View
    {
        $soloBajoStock = $request->boolean('bajo_stock');

        return view('admin.ingredientes.index', [
            'ingredientes' => Ingrediente::withCount('productos')
                ->when($soloBajoStock, fn ($q) => $q->bajoStock())
                ->orderBy('nombre')
                ->get(),
            'soloBajoStock' => $soloBajoStock,
            'totalBajoStock' => Ingrediente::bajoStock()->count(),
        ]);
    }

    public function create(): View
    {
        return view('admin.ingredientes.create', ['ingrediente' => new Ingrediente(['stock_minimo' => 0])]);
    }

    public function store(IngredienteRequest $request): RedirectResponse
    {
        $datos = $request->validated();

        // Crear el ingrediente y su entrada inicial juntos.
        $ingrediente = DB::transaction(function () use ($datos, $request) {
            $ingrediente = Ingrediente::create([
                'nombre' => $datos['nombre'],
                'unidad' => $datos['unidad'],
                'stock_minimo' => $datos['stock_minimo'],
            ]);

            if (($datos['stock_inicial'] ?? 0) > 0) {
                $this->inventario->registrarEntrada($ingrediente, (float) $datos['stock_inicial'], $request->user(), 'Stock inicial');
            }

            return $ingrediente;
        });

        return redirect()->route('admin.ingredientes.show', $ingrediente)
            ->with('status', "Ingrediente «{$ingrediente->nombre}» creado.");
    }

    public function show(Ingrediente $ingrediente): View
    {
        return view('admin.ingredientes.show', [
            'ingrediente' => $ingrediente->load('productos:id,nombre'),
            'movimientos' => $ingrediente->movimientos()->with('usuario:id,name')->latest()->latest('id')->paginate(15),
        ]);
    }

    public function edit(Ingrediente $ingrediente): View
    {
        return view('admin.ingredientes.edit', ['ingrediente' => $ingrediente]);
    }

    public function update(IngredienteRequest $request, Ingrediente $ingrediente): RedirectResponse
    {
        $ingrediente->update($request->validated()); // solo nombre y stock_minimo

        return redirect()->route('admin.ingredientes.show', $ingrediente)
            ->with('status', "Ingrediente «{$ingrediente->nombre}» actualizado.");
    }

    public function destroy(Ingrediente $ingrediente): RedirectResponse
    {
        if ($ingrediente->productos()->exists()) {
            return back()->with('error', "No se puede eliminar «{$ingrediente->nombre}»: se usa en recetas. Quítalo de esos productos primero.");
        }

        $ingrediente->delete(); // sus movimientos se borran en cascada

        return redirect()->route('admin.ingredientes.index')
            ->with('status', "Ingrediente «{$ingrediente->nombre}» eliminado.");
    }

    /** Registra una entrada (reabastecimiento) o un ajuste por conteo. */
    public function movimiento(MovimientoStockRequest $request, Ingrediente $ingrediente): RedirectResponse
    {
        $datos = $request->validated();

        try {
            if ($datos['tipo'] === 'entrada') {
                $this->inventario->registrarEntrada($ingrediente, (float) $datos['cantidad'], $request->user(), $datos['nota'] ?? null);
                $mensaje = "Entrada registrada: +{$datos['cantidad']} {$ingrediente->unidad->value}.";
            } else {
                $mov = $this->inventario->ajustarA($ingrediente, (float) $datos['cantidad'], $request->user(), $datos['nota']);
                $mensaje = $mov ? "Ajuste registrado ({$mov->cantidad} {$ingrediente->unidad->value})." : 'El stock ya coincidía; no se registró ajuste.';
            }
        } catch (InvalidArgumentException $e) {
            // Regla de negocio violada (ej. quedar por debajo de lo reservado): se muestra como error del campo.
            return back()->withErrors(['cantidad' => $e->getMessage()])->withInput();
        }

        return redirect()->route('admin.ingredientes.show', $ingrediente)->with('status', $mensaje);
    }
}
