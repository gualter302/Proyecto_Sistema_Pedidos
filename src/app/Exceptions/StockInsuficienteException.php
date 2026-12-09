<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * InventarioService no pudo reservar: a uno o más ingredientes no les alcanza el stock.
 * Lleva los ids de esos ingredientes para que PedidoService diga QUÉ productos fallan (RN-04).
 */
class StockInsuficienteException extends RuntimeException
{
    /** @param list<int> $ingredienteIds */
    public function __construct(public readonly array $ingredienteIds)
    {
        parent::__construct('Stock insuficiente para los ingredientes: '.implode(', ', $ingredienteIds));
    }
}
