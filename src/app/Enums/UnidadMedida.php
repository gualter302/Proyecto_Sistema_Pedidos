<?php

namespace App\Enums;

/**
 * Unidad en la que se mide el stock de un ingrediente.
 * Usamos unidades pequeñas (gramos, mililitros) para trabajar con cantidades
 * enteras o casi enteras: "200 g de queso" en vez de "0.2 kg".
 */
enum UnidadMedida: string
{
    case Gramo = 'g';
    case Mililitro = 'ml';
    case Unidad = 'u';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Gramo => 'gramos',
            self::Mililitro => 'mililitros',
            self::Unidad => 'unidades',
        };
    }
}
