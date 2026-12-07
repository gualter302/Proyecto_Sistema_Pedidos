<?php

namespace App\Services;

use App\Models\Producto;
use App\Tenancy\TenantManager;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Collection;

/**
 * Carrito de compras guardado en la SESIÓN del cliente (no en la base de datos).
 *
 * ¿Por qué en sesión? El carrito es temporal: hasta confirmar no es un pedido y no
 * debe reservar stock. La clave incluye el restaurante ("carrito.3"), así un mismo
 * navegador puede tener carritos distintos en cada subdominio sin mezclarlos.
 *
 * Formato guardado: [producto_id => ['cantidad' => 2, 'notas' => 'sin cebolla'], ...]
 */
class CarritoService
{
    /** Máximo de unidades de un mismo producto por pedido. */
    public const MAX_POR_PRODUCTO = 20;

    public function __construct(
        private Session $session,
        private TenantManager $tenancy,
    ) {}

    public function agregar(Producto $producto, int $cantidad): void
    {
        $items = $this->items();
        $actual = $items[$producto->id]['cantidad'] ?? 0;

        $items[$producto->id] = [
            'cantidad' => min($actual + $cantidad, self::MAX_POR_PRODUCTO),
            'notas' => $items[$producto->id]['notas'] ?? null,
        ];

        $this->guardar($items);
    }

    public function actualizar(Producto $producto, int $cantidad, ?string $notas): void
    {
        $items = $this->items();
        $items[$producto->id] = ['cantidad' => min($cantidad, self::MAX_POR_PRODUCTO), 'notas' => $notas ?: null];
        $this->guardar($items);
    }

    public function quitar(Producto $producto): void
    {
        $items = $this->items();
        unset($items[$producto->id]);
        $this->guardar($items);
    }

    public function vaciar(): void
    {
        $this->session->forget($this->clave());
    }

    /** Unidades en el carrito (para el contador del menú de navegación). */
    public function cantidad(): int
    {
        return array_sum(array_column($this->items(), 'cantidad'));
    }

    /**
     * Las líneas con su producto cargado. Los productos que ya no se venden (pausados,
     * borrados o de categoría inactiva) se descartan del carrito.
     *
     * @return Collection<int, object{producto: Producto, cantidad: int, notas: ?string, subtotal: float}>
     */
    public function lineas(): Collection
    {
        $items = $this->items();

        $productos = Producto::disponibles()
            ->whereHas('categoria', fn ($q) => $q->activas())
            ->findMany(array_keys($items))
            ->keyBy('id');

        if ($productos->count() !== count($items)) {
            $this->guardar(array_intersect_key($items, $productos->all()));
        }

        return $productos->map(fn (Producto $p) => (object) [
            'producto' => $p,
            'cantidad' => $items[$p->id]['cantidad'],
            'notas' => $items[$p->id]['notas'],
            'subtotal' => round((float) $p->precio * $items[$p->id]['cantidad'], 2),
        ])->values();
    }

    /** Formato que espera PedidoService::crear(). */
    public function paraPedido(): array
    {
        return $this->lineas()->map(fn ($l) => [
            'producto_id' => $l->producto->id,
            'cantidad' => $l->cantidad,
            'notas' => $l->notas,
        ])->all();
    }

    private function items(): array
    {
        return $this->session->get($this->clave(), []);
    }

    private function guardar(array $items): void
    {
        $this->session->put($this->clave(), $items);
    }

    private function clave(): string
    {
        return 'carrito.'.$this->tenancy->id();
    }
}
