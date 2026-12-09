# Pedidos SaaS

Backend multitenant para procesar pedidos de comida: cada restaurante tiene su subdominio
y su propio flujo de pedidos (pago → cocina → reparto → entrega).

Stack: **Laravel 13 + PHP 8.4 + PostgreSQL 16 + Breeze (Blade) + Tailwind CSS v4 + Livewire 4 + Sanctum**, todo en Docker.

## Qué hace

| Rol | Puede |
|---|---|
| **Visitante** | Registrar su restaurante en el dominio central · ver el menú de un restaurante |
| **Cliente** | Registrarse en el subdominio · carrito · pedir (delivery o retiro) · pagar (simulado, 15 min de plazo) · cancelar con reembolso · seguir su pedido en vivo con tiempo estimado · recibir notificaciones |
| **Cocina** | Tablero en vivo · aceptar (descuenta stock) · rechazar con motivo (reembolso) · marcar listo · entregar pedidos de retiro |
| **Repartidor** | Ver deliveries listos · tomar uno a la vez · marcar entregado |
| **Administrador** | Todo lo de cocina · categorías, productos con receta e imagen · inventario (entradas, ajustes, historial) · personal · datos del restaurante · reportes |

Reglas importantes:
- **Multitenancy:** cada restaurante es un subdominio y todos sus datos llevan `tenant_id`; un global scope filtra cada consulta. Un restaurante nunca ve datos de otro, ni cambiando IDs en la URL ni con un token de la API.
- **Máquina de estados:** `pendiente_pago → pagado → en_preparacion → listo → (en_camino) → entregado`, más `cancelado`, `rechazado` y `expirado`. Cada cambio queda en el historial con usuario y fecha.
- **Stock:** al pedir se **reserva**, al aceptar se **consume** y al cancelar, rechazar o expirar se **libera**. Las operaciones usan transacciones y bloqueo de filas (`lockForUpdate`), así dos pedidos simultáneos no venden el mismo stock.
- Los pedidos sin pagar se **expiran solos** cada minuto (servicio `scheduler`).

## Estructura

| Carpeta (`src/`) | Contenido |
|---|---|
| `app/Services/` | Lógica de negocio: `PedidoService`, `FlujoPedidoService`, `InventarioService`, `PagoService`, `CarritoService`, `ReporteService`, `TiempoEstimadoService`... |
| `app/Enums/` | Estados del pedido y sus transiciones, roles, métodos de pago, unidades |
| `app/Policies/PedidoPolicy.php` | Quién puede hacer cada acción sobre un pedido |
| `app/Tenancy/`, `app/Http/Middleware/ResolveTenant.php`, `app/Models/Concerns/BelongsToTenant.php` | Multitenancy por subdominio |
| `app/Livewire/` | Tablero en vivo, seguimiento del pedido y campana de notificaciones |
| `app/Http/Controllers/Api/`, `routes/api.php` | API REST con Sanctum |
| `tests/Feature/` | Pruebas automáticas (incluye el flujo completo por HTTP y todas las transiciones inválidas) |

Los controladores son delgados: validan, llaman a un servicio y responden. Así la web, la API y los tests usan la misma lógica.

## Instalación

Requisitos: **Git** y **Docker Desktop abierto** (no hace falta instalar PHP, Composer, Node ni PostgreSQL).
Puertos libres: `8002`, `5174`, `5435`. Los comandos funcionan en PowerShell, Git Bash o una terminal de Linux/Mac.

```bash
git clone https://github.com/gualter302/Proyecto_Sistema_Pedidos.git
cd Proyecto_Sistema_Pedidos

docker compose build app                                # 1. construye la imagen de PHP (la primera vez tarda unos minutos)
docker compose run --rm -T app composer install         # 2. dependencias de PHP
cp src/.env.example src/.env                            # 3. configuración (ya trae la conexión a la base de Docker)
docker compose run --rm -T app php artisan key:generate # 4. clave de la aplicación
docker compose up -d                                    # 5. levanta app, base de datos, vite y scheduler
docker compose exec -T app php artisan migrate --seed   # 6. crea las tablas y los datos de prueba
```

Antes de abrir el navegador, esperar a que Vite termine `npm install` (solo la primera vez, 1–2 minutos).
Está listo cuando `docker compose logs vite` muestra `VITE ... ready`. Luego abrir http://pizzeria.localhost:8002.

Los subdominios `*.localhost` funcionan solos en Chrome, Edge y Firefox; no hay que tocar el archivo `hosts`.

| Servicio | URL |
|---|---|
| App | http://localhost:8002 |
| Vite (dev) | http://localhost:5174 |
| PostgreSQL | `localhost:5435` (base `pedidos`, usuario `pedidos`, clave `secret`) |
| Scheduler | sin URL: corre `php artisan schedule:work` (expira cada minuto los pedidos sin pagar) |

## Datos de prueba

El seeder crea dos restaurantes con su menú, inventario, recetas y personal, una semana de pedidos entregados (con un rechazado, un cancelado y un expirado) para los reportes, y un pedido activo en cada estado del tablero. El cliente queda con notificaciones sin leer y el brownie de la pizzería bajo el mínimo para ver la alerta de stock.

```bash
docker compose exec -T app php artisan db:seed              # si ya migraste sin --seed
docker compose exec -T app php artisan migrate:fresh --seed # empezar de cero (BORRA todos los datos)
```

### Usuarios y contraseñas de prueba

Son datos de prueba para usar la app localmente. **Todos usan la contraseña `password`.**
Iniciar sesión en la página `/login` del restaurante al que pertenece cada usuario.

**Pizzería La Esquina**: http://pizzeria.localhost:8002/login (atiende de 11:00 a 23:00)

| Rol | Correo | Contraseña | Qué puede probar |
|---|---|---|---|
| Administrador | `admin@pizzeria.test` | `password` | Menú, inventario, personal, datos del restaurante, reportes y tablero de pedidos |
| Cocina | `cocina@pizzeria.test` | `password` | Tablero: aceptar, rechazar, marcar listo, entregar retiros |
| Repartidor | `repartidor@pizzeria.test` | `password` | Tomar deliveries listos y marcarlos entregados |
| Cliente | `cliente@pizzeria.test` | `password` | Carrito, pedir, pagar, cancelar, seguimiento y notificaciones |

**Cevichería El Puerto**: http://cevicheria.localhost:8002/login (atiende de 08:00 a 17:00)

| Rol | Correo | Contraseña |
|---|---|---|
| Administrador | `admin@cevicheria.test` | `password` |
| Cocina | `cocina@cevicheria.test` | `password` |
| Repartidor | `repartidor@cevicheria.test` | `password` |
| Cliente | `cliente@cevicheria.test` | `password` |

Cada usuario solo puede iniciar sesión en el subdominio de su restaurante (por ejemplo, `admin@pizzeria.test`
no entra en la cevichería). Para crear más usuarios:
- **Cliente nuevo:** «Registrarse» en el subdominio del restaurante, por ejemplo http://pizzeria.localhost:8002/register.
- **Cocina o repartidor nuevo:** el administrador los crea en **Administración → Personal**.
- **Restaurante nuevo con su administrador:** registrarlo en el dominio central http://localhost:8002/register.

Otras credenciales locales, ya configuradas en `docker-compose.yml` y `src/.env.example`:

| Qué | Dato |
|---|---|
| Base de datos PostgreSQL | host `localhost`, puerto `5435`, base `pedidos`, usuario `pedidos`, contraseña `secret` |
| API | Se inicia sesión con los mismos usuarios en `POST /api/login` (ver la sección API) |

`src/.env` no se sube al repositorio porque contiene `APP_KEY`, la clave propia de cada instalación.
Se crea con el paso 3 de la instalación y se completa con el paso 4.

## Probar el sistema paso a paso

Recorrido de unos 10 minutos con los datos de prueba. Conviene usar **dos ventanas**: una normal y otra
de incógnito, para tener dos usuarios con sesión a la vez. Lo que debería verse está en cursiva.

**1. Restaurantes separados (multitenancy)**
1. Abrir http://pizzeria.localhost:8002/menu y http://cevicheria.localhost:8002/menu: *cada uno muestra su propio menú*.
2. En http://cevicheria.localhost:8002/login iniciar sesión con `admin@pizzeria.test`: *no entra, ese usuario es de la pizzería*.

**2. Panel del administrador** (`admin@pizzeria.test` en http://pizzeria.localhost:8002)
1. Panel: *aviso de que el Brownie necesita reabastecerse*.
2. **Administración → Inventario**: *stock disponible y reservado de cada ingrediente*. Registrar una entrada.
3. **Administración → Productos**: editar uno y ver su receta.
4. **Administración → Reportes**: *ventas de la última semana, más vendidos y tiempo promedio por etapa*.
5. **Pedidos**: *tablero con un pedido en cada columna*.

**3. Un pedido completo**
1. Ventana de incógnito: `cliente@pizzeria.test`. En **Menú** agregar 2 pizzas, abrir el **Carrito** y confirmar por delivery con una dirección.
   *El pedido queda pendiente de pago, con 15 minutos de plazo.*
2. Pulsar **Pagar** (simulado, con tarjeta o transferencia). *Aparece la barra de progreso y el tiempo estimado.*
3. Ventana normal: cerrar sesión e iniciar como `cocina@pizzeria.test`. En **Pedidos**, pulsar **Aceptar y preparar** en el pedido nuevo.
   *En la ventana del cliente el estado cambia solo y la campana muestra una notificación.*
4. Cocina: **Marcar listo**. Cerrar sesión, entrar como `repartidor@pizzeria.test`, **Tomar pedido** y luego **Marcar entregado**.
5. Cliente: *el pedido figura entregado y el historial muestra cada paso con su hora y quién lo hizo*.

**4. Reglas del negocio**
- Como cliente, crear otro pedido y **cancelarlo**: *se registra el reembolso y el stock reservado vuelve*.
- Como cocina, **rechazar** un pedido pagado (pide un motivo): *queda rechazado con reembolso*.
- Dejar un pedido sin pagar: *a los 15 minutos el scheduler lo expira solo* (o correr `php artisan pedidos:expirar`, ver Comandos útiles).
- Como cliente, abrir `/gestion/pedidos` o `/admin/productos`: *error 403, no tiene permiso*.
- En http://localhost:8002 registrar un restaurante nuevo: *redirige a su propio subdominio con su admin*.

**5. API y pruebas automáticas:** ver las secciones siguientes.

Si un restaurante figura **Cerrado** (fuera de su horario), no acepta pedidos nuevos: el horario se cambia en
**Administración → Restaurante** (la pizzería atiende de 11:00 a 23:00 y la cevichería de 08:00 a 17:00).
Una práctica más completa, en forma de tutorial, está en [docs/PRACTICA.md](docs/PRACTICA.md).

## API REST (Sanctum)

La API vive en el subdominio de cada restaurante: `http://pizzeria.localhost:8002/api/...`.
Las rutas protegidas piden `Authorization: Bearer <token>` y `Accept: application/json`.

| Método | Ruta | Quién | Qué hace |
|---|---|---|---|
| GET | `/api/menu` | público | Menú del restaurante |
| POST | `/api/login` | público | `{email, password, dispositivo?}` → token (5 intentos/min) |
| GET | `/api/yo` | token | Usuario dueño del token |
| POST | `/api/logout` | token | Revoca el token actual |
| GET | `/api/pedidos?estado=` | token | Cliente: los suyos · repartidor: deliveries listos y los suyos · cocina/admin: todos |
| POST | `/api/pedidos` | cliente | `{tipo_entrega, direccion?, notas?, items: [{producto_id, cantidad}]}` |
| GET | `/api/pedidos/{id}` | token | Detalle con historial y pagos |
| POST | `/api/pedidos/{id}/{accion}` | según rol | `pagar {metodo}`, `cancelar {motivo?}`, `aceptar`, `rechazar {motivo}`, `listo`, `tomar`, `entregar` |
| GET | `/api/reportes?desde=&hasta=` | admin | Ventas, más vendidos y tiempos promedio por etapa |

Respuestas de error: 401 sin token, 403 rol o restaurante equivocado, 404 pedido de otro restaurante,
409 el pedido ya cambió de estado, 422 validación o regla del negocio.

```bash
curl -X POST http://pizzeria.localhost:8002/api/login -H "Accept: application/json" \
     -d email=cliente@pizzeria.test -d password=password
curl http://pizzeria.localhost:8002/api/pedidos -H "Accept: application/json" -H "Authorization: Bearer <token>"
```

## Pruebas

```bash
docker compose exec -T app php artisan test
```

Las pruebas usan SQLite en memoria; no tocan la base de desarrollo.
Hay 284 pruebas: aislamiento entre restaurantes, CRUD del admin, pedidos y stock, máquina de estados
(los 71 pares de transiciones inválidas), pagos y expiración, componentes Livewire, API y reportes,
y un recorrido completo por HTTP desde el registro del restaurante hasta la entrega (`FlujoCompletoTest`).

## Comandos útiles

```bash
docker compose exec -T app php artisan <comando>
docker compose exec -T db psql -U pedidos -d pedidos
docker compose logs -f app
docker compose logs -f scheduler                       # tareas programadas
docker compose exec -T app php artisan pedidos:expirar # expirar pedidos vencidos a mano
docker compose down        # apagar
docker compose down -v     # apagar y borrar la base de datos
```

En Windows usar siempre `-T` con `exec`/`run`.

## Problemas frecuentes

| Síntoma | Solución |
|---|---|
| `error during connect` o `cannot find the file specified` al usar `docker compose` | Docker Desktop no está abierto: abrirlo y esperar a que diga *Engine running*. |
| `port is already allocated` | Otro programa usa el puerto 8002, 5174 o 5435: cerrarlo, o cambiar el puerto de la izquierda en `docker-compose.yml`. |
| Error 500 con `fe_sendauth: no password supplied` | En `src/.env` falta `DB_PASSWORD=secret` (copiar de nuevo `src/.env.example`). |
| Error `No application encryption key` | Falta el paso 4: `docker compose run --rm -T app php artisan key:generate`. |
| La página se ve sin estilos o da `Vite manifest not found` | Vite todavía está instalando: esperar a `VITE ... ready` en `docker compose logs vite`. |
| Error `relation "..." does not exist` | Falta el paso 6: `docker compose exec -T app php artisan migrate --seed`. |
| No deja hacer pedidos (*Cerrado*) | El restaurante está fuera de su horario: cambiarlo en **Administración → Restaurante**. |
| Los datos quedaron desordenados después de probar | `docker compose exec -T app php artisan migrate:fresh --seed` (borra todo y recrea los datos de prueba). |

## Documentación

- [docs/PLANIFICACION.md](docs/PLANIFICACION.md): requerimientos, reglas de negocio, flujo del pedido, modelo de datos y fases.
- [requerimientos.md](requerimientos.md): checklist técnico del avance.
- [docs/PRACTICA.md](docs/PRACTICA.md): práctica de ejemplo, un tutorial paso a paso para probar todo el sistema.
