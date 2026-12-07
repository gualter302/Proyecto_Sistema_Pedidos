<?php

namespace App\Enums;

/**
 * Roles posibles de un usuario dentro de su restaurante.
 *
 * Un Enum "backed" (respaldado por string) se guarda en la base de datos
 * como texto ('admin', 'cocina'...) pero en PHP lo usamos como un tipo:
 * así no hay errores de tipeo como 'cosina' que pasarían desapercibidos.
 */
enum Rol: string
{
    case Admin = 'admin';
    case Cocina = 'cocina';
    case Repartidor = 'repartidor';
    case Cliente = 'cliente';

    /** Nombre legible para mostrar en pantalla. */
    public function etiqueta(): string
    {
        return match ($this) {
            self::Admin => 'Administrador',
            self::Cocina => 'Cocina',
            self::Repartidor => 'Repartidor',
            self::Cliente => 'Cliente',
        };
    }

    /** Roles que trabajan en el restaurante (todos menos el cliente). */
    public function esPersonal(): bool
    {
        return $this !== self::Cliente;
    }

    /**
     * Roles que el admin puede dar al crear empleados (RF-07).
     * El admin no crea otros admins desde aquí, y los clientes se registran solos.
     *
     * @return list<self>
     */
    public static function personalGestionable(): array
    {
        return [self::Cocina, self::Repartidor];
    }
}
