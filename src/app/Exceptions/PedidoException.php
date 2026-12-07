<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Una regla de negocio impidió crear (o cambiar) un pedido.
 *
 * El mensaje está pensado para mostrárselo al cliente tal cual:
 * "El restaurante está cerrado", "No hay stock suficiente para: ...".
 */
class PedidoException extends RuntimeException {}
