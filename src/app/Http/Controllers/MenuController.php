<?php

namespace App\Http\Controllers;

use App\Models\Categoria;
use App\Models\Producto;
use App\Tenancy\TenantManager;
use Illuminate\View\View;

/**
 * Menú público del restaurante (RF-15). No pide login: cualquiera puede ver qué se vende.
 *
 * Solo existe en el subdominio de un restaurante; en el dominio central no hay menú.
 */
class MenuController extends Controller
{
    /** Con estas porciones o menos, la vista avisa "¡Quedan N!". */
    public const POCAS_PORCIONES = 5;

    public function __invoke(TenantManager $tenancy): View
    {
        abort_unless($tenancy->hasTenant(), 404);

        $categorias = Categoria::activas()
            ->orderBy('orden')->orderBy('nombre')
            // Carga ansiosa (eager loading): en 3 consultas trae categorías, productos
            // disponibles y sus ingredientes. Sin esto, calcular las porciones de cada
            // producto haría una consulta por producto (problema N+1).
            ->with(['productos' => fn ($q) => $q->disponibles()->orderBy('nombre')->with('ingredientes')])
            ->get()
            ->filter(fn (Categoria $c) => $c->productos->isNotEmpty()); // no mostrar categorías vacías

        return view('menu', [
            'tenant' => $tenancy->tenant(),
            'categorias' => $categorias,
        ]);
    }
}
