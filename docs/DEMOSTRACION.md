# Guion de demostración

Recorrido de unos 12 minutos para mostrar el sistema funcionando. Cada parte dice qué hacer
en pantalla y qué parte del código explicar.

## Antes de empezar

```bash
docker compose up -d
docker compose exec -T app php artisan migrate:fresh --seed   # datos limpios (borra todo)
```

- La sesión es por subdominio y por navegador. Para ver dos roles del **mismo** restaurante
  a la vez, usar dos navegadores distintos o una ventana normal y otra de incógnito.
- Clave de todos los usuarios de prueba: `password`.
- Tener abierta una terminal para la API y los tests.

## 1. Multitenancy (2 min)

1. Abrir http://localhost:8002: el dominio central lista los restaurantes y permite registrar uno nuevo.
2. Abrir http://pizzeria.localhost:8002/menu y http://cevicheria.localhost:8002/menu: mismo sistema, menús distintos.
3. Iniciar sesión con `admin@pizzeria.test` en el subdominio de la **cevichería**: no entra, porque cada usuario pertenece a su restaurante.

Código para explicar: `ResolveTenant` (lee el subdominio), `TenantManager` y el trait
`BelongsToTenant` (global scope `WHERE tenant_id = ...` y asignación automática al crear).

## 2. El admin arma su restaurante (2 min)

Con `admin@pizzeria.test`:

1. **Administración → Inventario**: ingredientes con stock disponible y reservado. Registrar una entrada de stock.
2. **Administración → Productos**: editar un producto y mostrar su **receta** (ingredientes por unidad).
3. Volver al **Menú**: cuando quedan pocas porciones aparece «¡Quedan N!» y, sin stock, «Agotado». Se calcula con el stock de los ingredientes de la receta.

Código: `InventarioService` (entradas y ajustes con `lockForUpdate`) y `Producto::porcionesDisponibles()`.

## 3. Un pedido de principio a fin, en vivo (5 min)

Ventana A: `cliente@pizzeria.test`. Ventana B (incógnito): `cocina@pizzeria.test`.

1. **A**: agregar 2 pizzas al carrito y confirmar por delivery. El pedido queda **pendiente de pago** y se ve el aviso de 15 minutos. En Inventario el stock aparece **reservado**.
2. **A**: pagar (simulado). El detalle muestra la barra de progreso y el **tiempo estimado**.
3. **B**: en **Pedidos**, el pedido aparece solo (el tablero se actualiza cada 5 s). Pulsar **Aceptar**: el stock reservado pasa a consumido.
4. **A**: sin recargar, el seguimiento cambia a *En preparación* y la **campana** muestra la notificación.
5. **B**: marcar **listo**. Luego iniciar sesión como `repartidor@pizzeria.test`, **tomar** el pedido y marcarlo **entregado**.
6. **A**: el pedido está entregado y el historial muestra cada paso con su hora.

Código: `PedidoService::crear()` (validaciones, transacción y reserva), `EstadoPedido::siguientes()`
(la máquina de estados), `FlujoPedidoService::cambiarEstado()` (bloqueo, validación, efecto
sobre el stock, historial y notificación) y `PedidoPolicy` (quién puede hacer cada acción).
Componentes Livewire: `TableroPedidos` y `SeguimientoPedido`.

Casos extra, si hay tiempo:
- Cocina **rechaza** un pedido pagado con un motivo: se libera el stock y se registra el reembolso.
- Un pedido que no se paga en 15 minutos pasa a **expirado** solo (`docker compose logs -f scheduler`).

## 4. API REST (1 min)

```bash
curl -X POST http://pizzeria.localhost:8002/api/login -H "Accept: application/json" \
     -d email=cliente@pizzeria.test -d password=password
# copiar el token
curl http://pizzeria.localhost:8002/api/pedidos -H "Accept: application/json" -H "Authorization: Bearer <token>"
curl http://cevicheria.localhost:8002/api/yo -H "Accept: application/json" -H "Authorization: Bearer <token>"   # 403
```

El mismo token no sirve en otro restaurante. La API usa los mismos servicios y la misma Policy que la web.

## 5. Reportes (1 min)

Con el admin: **Administración → Reportes**. Ventas del rango, productos más vendidos y tiempo
promedio de cada etapa, calculado con el historial de estados (`ReporteService`).

## 6. Pruebas (1 min)

```bash
docker compose exec -T app php artisan test
```

Puntos para mencionar: usan SQLite en memoria (no tocan los datos de la demo), `FlujoCompletoTest`
repite por HTTP todo el recorrido de la sección 3, y `TransicionesInvalidasTest` prueba los 71 cambios
de estado que no deben permitirse.
