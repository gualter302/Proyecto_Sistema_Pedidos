<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/**
 * Página del tablero de pedidos del personal. Desde la Fase 6 solo muestra la página:
 * los datos y los botones viven en el componente Livewire App\Livewire\TableroPedidos.
 */
class GestionPedidoController extends Controller
{
    public function index(): View
    {
        return view('gestion.pedidos');
    }
}
