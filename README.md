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

Requisito: Docker Desktop abierto. Puertos libres: `8002`, `5174`, `5435`.

```bash
docker compose build app
docker compose run --rm -T app composer install
cp src/.env.example src/.env          # solo si falta src/.env (poner DB_PASSWORD=secret)
docker compose run --rm -T app php artisan key:generate
docker compose up -d
docker compose exec -T app php artisan migrate --seed   # crea las tablas y los datos de prueba
```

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

| Restaurante | URL | Usuarios (clave `password`) |
|---|---|---|
| Pizzería La Esquina | http://pizzeria.localhost:8002 | `admin@pizzeria.test`, `cocina@pizzeria.test`, `repartidor@pizzeria.test`, `cliente@pizzeria.test` |
| Cevichería El Puerto | http://cevicheria.localhost:8002 | `admin@cevicheria.test`, `cocina@...`, `repartidor@...`, `cliente@...` |

Cada usuario solo puede iniciar sesión en el subdominio de su restaurante.
En http://localhost:8002 (dominio central) se registran restaurantes nuevos.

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

## Documentación

- [docs/PLANIFICACION.md](docs/PLANIFICACION.md): requerimientos, reglas de negocio, flujo del pedido, modelo de datos y fases.
- [requerimientos.md](requerimientos.md): checklist técnico del avance.
- [docs/DEMOSTRACION.md](docs/DEMOSTRACION.md): guion para mostrar el sistema en la presentación.
