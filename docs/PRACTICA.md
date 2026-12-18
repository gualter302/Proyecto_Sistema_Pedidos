# Práctica de ejemplo: probar el sistema paso a paso

Este tutorial recorre las funciones principales del sistema con los datos de prueba. Cada paso
dice qué hacer y qué resultado se debe ver (✅). Toma entre 20 y 30 minutos.

## Antes de empezar

1. Tener la aplicación desplegada (ver *Despliegue en una máquina limpia* en el [README](../README.md)).
2. Empezar con los datos de prueba limpios (borra lo que haya y los vuelve a crear al arrancar):

   ```bash
   docker compose down -v
   docker compose up -d
   ```

3. Usuarios de prueba (todos con la contraseña `password`):

   | Rol | Pizzería La Esquina | Cevichería El Puerto |
   |---|---|---|
   | Administrador | `admin@pizzeria.test` | `admin@cevicheria.test` |
   | Cocina | `cocina@pizzeria.test` | `cocina@cevicheria.test` |
   | Repartidor | `repartidor@pizzeria.test` | `repartidor@cevicheria.test` |
   | Cliente | `cliente@pizzeria.test` | `cliente@cevicheria.test` |

4. La sesión se guarda por navegador. Para tener dos usuarios del mismo restaurante abiertos a
   la vez, usar una **ventana normal** y otra **de incógnito** (o dos navegadores distintos).

> La práctica usa la pizzería, que está abierta las 24 horas. La cevichería atiende de 08:00 a 17:00:
> fuera de ese horario su menú dice **Cerrado** y no deja confirmar pedidos (el horario se cambia en
> **Administración → Restaurante**).

---

## Parte 1. Cada restaurante tiene sus propios datos

1. Abrir http://pizzeria.localhost:8002/menu y luego http://cevicheria.localhost:8002/menu.
   ✅ Es la misma aplicación, pero cada restaurante muestra su propio menú, horario y costo de envío.
2. Abrir http://cevicheria.localhost:8002/login e iniciar sesión con `admin@pizzeria.test`.
   ✅ No deja entrar: cada usuario solo existe en su restaurante.
3. Iniciar sesión en http://pizzeria.localhost:8002/login con `admin@pizzeria.test`, abrir
   **Pedidos** y entrar al detalle de cualquier pedido. En la barra de direcciones, cambiar el número
   del final por uno alto, por ejemplo `/pedidos/30` (los pedidos de la cevichería tienen números
   del 25 en adelante).
   ✅ Aparece *404 No encontrado*: un restaurante no puede ver los pedidos de otro aunque cambie la URL.

## Parte 2. El administrador arma su menú

Seguir con `admin@pizzeria.test`.

1. **Panel**.
   ✅ Hay un aviso de que el *Brownie* necesita reabastecerse (su ingrediente está bajo el mínimo).
2. **Administración → Inventario**.
   ✅ Cada ingrediente muestra su stock, lo reservado por pedidos sin aceptar y lo disponible.
3. Entrar a un ingrediente, por ejemplo *Masa de pizza*, elegir **Entrada**, poner una cantidad y
   pulsar **Registrar movimiento**.
   ✅ El stock sube y el movimiento aparece en el historial del ingrediente.
4. **Administración → Categorías → Nueva categoría**: crear «Promociones».
5. **Administración → Productos → Nuevo producto**: nombre «Pizza del día», precio `7.00`,
   categoría «Promociones», marcar *Disponible*. En **Receta**, agregar *Masa de pizza* y
   *Queso mozzarella* con la cantidad que lleva **una** pizza. Guardar.
6. Abrir **Menú**.
   ✅ «Pizza del día» aparece en su categoría. Si quedan pocas porciones según el stock de su receta,
   muestra «¡Quedan N!», y si no alcanza para ninguna, «Agotado».
7. **Administración → Personal → Nuevo empleado**: crear un usuario de cocina con un correo inventado.
   Luego pulsar **Desactivar** sobre él.
   ✅ Un empleado desactivado ya no puede iniciar sesión, pero no se borra.

## Parte 3. Un pedido completo, del cliente a la entrega

**Ventana de incógnito:** iniciar sesión en http://pizzeria.localhost:8002/login como `cliente@pizzeria.test`.

1. En **Menú**, agregar 2 pizzas y pulsar **Carrito**.
2. Elegir **Delivery**, escribir una dirección y pulsar **Confirmar pedido**.
   ✅ El pedido queda *Pendiente de pago*, con aviso de que hay 15 minutos para pagar. El total incluye
   el envío ($1.50).
3. Elegir tarjeta o transferencia y pulsar **Pagar**.
   ✅ El pedido pasa a *Pagado* y aparece la barra de progreso con el **tiempo estimado**. Unos
   segundos después, **Descargar comprobante (PDF)** baja el comprobante que generó el worker de colas.
   Dejar esta ventana abierta.

**Ventana normal:** cerrar sesión e iniciar como `cocina@pizzeria.test`.

4. Abrir **Pedidos**.
   ✅ El pedido nuevo aparece en la columna *Pagado* (el tablero se actualiza solo cada 5 segundos).
5. Pulsar **Aceptar y preparar**.
   ✅ El pedido pasa a *En preparación*. En la ventana del cliente, **sin recargar**, el estado cambia
   y la **campana** del menú muestra una notificación nueva.
6. Pulsar **Marcar listo**.

**Ventana normal:** cerrar sesión e iniciar como `repartidor@pizzeria.test`.

7. Abrir **Pedidos**, pulsar **Tomar pedido** y luego **Marcar entregado**.
   ✅ Un repartidor solo puede llevar un pedido a la vez.

**Ventana de incógnito (cliente):**

8. Abrir **Mis pedidos** y entrar al pedido.
   ✅ Figura *Entregado* y el historial muestra cada paso con la hora y quién lo hizo. La campana
   tiene una notificación por cada cambio.

## Parte 4. Cancelaciones, rechazos y expiración

1. **Cliente:** hacer otro pedido y, sin pagarlo, pulsar **Cancelar pedido**.
   ✅ Queda *Cancelado* y el stock que tenía reservado vuelve a estar disponible (se puede comprobar en
   el inventario con el admin).
2. **Cliente:** hacer otro pedido, pagarlo y pulsar **Cancelar pedido (con reembolso)**.
   ✅ Queda *Cancelado* y en *Pagos* aparece el reembolso.
3. **Cliente:** hacer otro pedido y pagarlo. **Cocina:** en **Pedidos**, escribir un motivo y pulsar
   **Rechazar**.
   ✅ Queda *Rechazado*, el cliente ve el motivo y se registra el reembolso.
4. **Cliente:** hacer un pedido y no pagarlo.
   ✅ A los 15 minutos pasa solo a *Expirado* (lo hace el servicio `scheduler` cada minuto). El pedido
   *Pendiente de pago* que traen los datos de prueba también expira 15 minutos después de cargarlos.
   Para ver al scheduler trabajando:

   ```bash
   docker compose logs -f scheduler
   ```

## Parte 5. Permisos por rol

1. Con `cliente@pizzeria.test`, abrir http://pizzeria.localhost:8002/admin/productos y
   http://pizzeria.localhost:8002/gestion/pedidos.
   ✅ *403 Prohibido*: el cliente no tiene acceso.
2. Con `cocina@pizzeria.test`, abrir http://pizzeria.localhost:8002/admin/reportes.
   ✅ *403 Prohibido*: los reportes son solo para el administrador.
3. Con `cocina@pizzeria.test`, comprobar que en un delivery listo no aparece **Tomar pedido**.
   ✅ Esa acción es solo del repartidor.

## Parte 6. Registrar un restaurante nuevo

1. Cerrar sesión, abrir http://localhost:8002/register (dominio central) y registrar un restaurante,
   por ejemplo «La Fonda», con un correo y contraseña inventados.
   ✅ Redirige al subdominio del restaurante nuevo, con su administrador ya creado.
2. En **Administración → Restaurante**, revisar el horario, el costo de envío y el pedido mínimo.
   ✅ Es un restaurante vacío e independiente: no ve nada de la pizzería ni de la cevichería.

## Parte 7. Reportes

1. Con `admin@pizzeria.test`, abrir **Administración → Reportes**.
   ✅ Muestra las ventas de los últimos 7 días, el ticket promedio, delivery contra retiro, los
   productos más vendidos, los pedidos no concretados y el tiempo promedio de cada etapa.
2. Cambiar el rango de fechas y pulsar **Actualizar**.
   ✅ Los números incluyen los pedidos que se hicieron durante la práctica.

## Parte 8. API REST

Abrir una terminal. En PowerShell escribir `curl.exe`; en Git Bash, Linux o Mac basta con `curl`.

1. Iniciar sesión y obtener un token:

   ```bash
   curl.exe -X POST http://pizzeria.localhost:8002/api/login -H "Accept: application/json" -d email=cliente@pizzeria.test -d password=password
   ```

   ✅ Responde un JSON con `token`. Copiarlo.
2. Ver los pedidos del cliente (reemplazar `TOKEN`):

   ```bash
   curl.exe http://pizzeria.localhost:8002/api/pedidos -H "Accept: application/json" -H "Authorization: Bearer TOKEN"
   ```

   ✅ Devuelve solo los pedidos de ese cliente.
3. Usar el mismo token en la cevichería:

   ```bash
   curl.exe http://cevicheria.localhost:8002/api/yo -H "Accept: application/json" -H "Authorization: Bearer TOKEN"
   ```

   ✅ *403*: un token solo sirve en su restaurante.
4. Ver el menú sin token:

   ```bash
   curl.exe http://pizzeria.localhost:8002/api/menu -H "Accept: application/json"
   ```

Todas las rutas de la API están en la sección *API REST* del README.

## Parte 9. Pruebas automáticas

Las pruebas necesitan las dependencias de desarrollo, que no van en la imagen de producción;
se ejecutan con el modo desarrollo:

```bash
docker compose -f compose.yaml -f compose.dev.yaml up -d --build
docker compose -f compose.yaml -f compose.dev.yaml exec app composer install
docker compose -f compose.yaml -f compose.dev.yaml exec app php artisan test
```

✅ Pasan las 290 pruebas. Usan una base SQLite en memoria, así que no modifican los datos de esta
práctica. Entre ellas, `FlujoCompletoTest` repite por HTTP el recorrido de la Parte 3 y
`TransicionesInvalidasTest` comprueba los 71 cambios de estado que el sistema no debe permitir.

## Al terminar

Para dejar los datos de prueba como al principio:

```bash
docker compose down -v
docker compose up -d
```
