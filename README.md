# Pedidos SaaS

Backend multitenant para procesar pedidos de comida: cada restaurante tiene su subdominio
y su propio flujo de pedidos (pago → cocina → reparto → entrega).

Stack: **Laravel 13 + PHP 8.4 (FPM) + PostgreSQL 16 + Redis 7 + Nginx**, con Breeze (Blade), Tailwind CSS v4,
Livewire 4 y Sanctum. Se despliega completo con **Docker Compose**.

## Despliegue en una máquina limpia

Requisitos: **Git** y **Docker Desktop** (o Docker Engine con Compose v2) abierto. Solo se usa el puerto **8002**.
No hace falta instalar PHP, Composer, Node ni PostgreSQL.

```bash
git clone https://github.com/gualter302/Proyecto_Sistema_Pedidos.git
cd Proyecto_Sistema_Pedidos
cp .env.example .env              # en PowerShell: Copy-Item .env.example .env
docker compose up -d --build
```

La primera vez la construcción tarda unos minutos. Al terminar:

- `docker compose ps` muestra los 6 servicios en estado **healthy**.
- El contenedor `app` crea las tablas y carga los datos de prueba (`SEED_ON_START=true`).
- Si `APP_KEY` está vacía en `.env`, se genera una sola vez y se guarda en el volumen `storage`.

Abrir http://pizzeria.localhost:8002 e iniciar sesión con los [usuarios de prueba](#usuarios-de-prueba).
Los subdominios `*.localhost` funcionan solos en Chrome, Edge y Firefox; no hay que tocar el archivo `hosts`.

Para comprobar todo el despliegue de una vez (API, colas, puertos, reinicio y persistencia):

```bash
bash scripts/e2e.sh               # Linux/Mac o Git Bash en Windows
```

> **Credenciales de prueba:** `SEED_ON_START=true` carga usuarios de demostración con la clave `password`
> (ver [Usuarios de prueba](#usuarios-de-prueba)); sirve para la tarea y la auditoría. En un servidor real hay que
> poner `SEED_ON_START=false`, cambiar `DB_PASSWORD` y `REDIS_PASSWORD` en `.env` y fijar `APP_KEY` con
> `docker compose run --rm app php artisan key:generate --show` **antes** del primer `up`.

## Arquitectura de contenedores

```mermaid
flowchart LR
    host(["Navegador / cliente API<br/>localhost:8002"])
    subgraph backend["Red privada «backend» (bridge, DNS por nombre de servicio)"]
        web["web<br/>Nginx :8080<br/>usuario nginx"]
        app["app<br/>PHP-FPM :9000<br/>API Laravel · appuser"]
        worker["worker<br/>queue:work redis<br/>appuser"]
        scheduler["scheduler<br/>schedule:work<br/>appuser"]
        db[("db<br/>PostgreSQL :5432<br/>usuario postgres")]
        redis[("redis<br/>Redis :6379<br/>usuario redis")]
    end
    host -- "8002 → 8080 (único puerto publicado)" --> web
    web -- "FastCGI app:9000" --> app
    app --> db
    app -- "encola jobs" --> redis
    worker -- "toma jobs" --> redis
    worker --> db
    scheduler --> db
    scheduler --> redis
```

| Servicio | Imagen | Puerto en el host | Función |
|---|---|---|---|
| `web` | `pedidos-saas-web` (Nginx sin root) | **8002** | Único punto de entrada HTTP: sirve `public/` y pasa PHP a `app` |
| `app` | `pedidos-saas-app` (PHP-FPM) | — (`expose 9000`) | API REST y web Laravel; corre migraciones al arrancar |
| `worker` | `pedidos-saas-app` | — | `queue:work redis`: comprobantes PDF y correos en segundo plano |
| `scheduler` | `pedidos-saas-app` | — | `schedule:work`: expira cada minuto los pedidos sin pagar |
| `db` | `pedidos-saas-db` (PostgreSQL 16.16 sin `gosu`) | — (`expose 5432`) | Base de datos (volumen `pgdata`) |
| `redis` | `pedidos-saas-redis` (Redis 7.4.12) | — (`expose 6379`) | Cola de trabajos y caché, con contraseña y AOF (volumen `redisdata`) |

Volúmenes nombrados: `pgdata` (PostgreSQL), `redisdata` (Redis) y `storage` (PDF generados, imágenes de
productos, `APP_KEY` generada). Sobreviven a `docker compose down` y a recrear los contenedores.

### Endurecimiento aplicado

| Aspecto | Antes (versión de desarrollo) | Ahora |
|---|---|---|
| Credenciales | `DB_PASSWORD: secret` escrito en el compose | Todo en `.env` (fuera de Git) inyectado con `env_file`; solo se sube `.env.example` |
| Usuario de los procesos | `root` en todos los contenedores | `appuser` (app, worker, scheduler), `nginx`, `postgres` y `redis`; `no-new-privileges` |
| Capacidades del kernel | Las que Docker da por defecto | `cap_drop: ALL` en los 6 servicios (ninguno corre como root, no necesitan ninguna) |
| Recursos | Sin límite: un servicio podía acaparar la memoria del equipo | Límites de CPU y memoria por servicio (`deploy.resources.limits`), visibles en `docker compose stats` |
| Logs | Crecían sin límite | Rotación `json-file`: 3 archivos de 10 MB por contenedor |
| Vulnerabilidades (docker scout) | Nginx 1.27: 18 críticas y 69 altas · `postgres:16-alpine`: 4 críticas y 33 altas · `redis:7-alpine`: 1 crítica y 11 altas | `app`, `db` y `redis`: 0. `web`: 0 críticas y 3 altas de busybox/musl, sin parche publicado. Nginx 1.31 sin `curl` ni módulos sin uso, PostgreSQL sin `gosu` (imagen aplanada) y `apk upgrade` en todas |
| Construcción | La imagen de la app se construía y exportaba tres veces (app, worker, scheduler) | `build:` solo en `app`; `worker` y `scheduler` reutilizan la imagen (`pull_policy: never`) |
| Imagen | Una etapa con Node, git y Composer; código, `vendor` y `node_modules` montados desde el host | Multi-etapa: Composer `--no-dev --optimize` y Vite en etapas de compilación; la imagen final solo lleva código, `vendor/` y `public/build` |
| Tamaño | 318 MB + 257 MB de volúmenes de dependencias (no funcionaba sin montar el código) | `app` 282 MB y `web` 106 MB, autónomas (67 MB y 30 MB comprimidas) |
| Permisos | Todo escribible | Código de solo lectura; escritura solo en `storage/` y `bootstrap/cache/` |
| PostgreSQL | Publicado en el host (`5435`) | Solo `expose` en la red privada |
| Redis / colas | No existía; notificaciones dentro del request | Redis con contraseña; worker dedicado para jobs |
| Red | Red por defecto | Red `bridge` propia `backend` |
| Salud y arranque | Solo PostgreSQL tenía healthcheck | `pg_isready`, `redis-cli ping`, `/up` (revisa base y Redis); `depends_on: service_healthy` |
| Reinicio | Solo `db` y `scheduler` | `restart: unless-stopped` en todos los servicios |
| PHP | `display_errors` y `APP_DEBUG=true` | `php.ini-production`, `APP_DEBUG=false`, OPcache sin revalidar, `expose_php=Off`; Nginx con `server_tokens off` |

Archivos: [`compose.yaml`](compose.yaml), [`docker/app/Dockerfile`](docker/app/Dockerfile),
[`docker/app/entrypoint.sh`](docker/app/entrypoint.sh), [`docker/nginx/default.conf`](docker/nginx/default.conf),
[`docker/db/Dockerfile`](docker/db/Dockerfile), [`docker/redis/Dockerfile`](docker/redis/Dockerfile),
[`.dockerignore`](.dockerignore) y [`.env.example`](.env.example).

### Comandos de verificación

```bash
docker compose ps                                   # estado healthy y puertos (solo web publica 8002)
docker compose logs -f worker                       # jobs procesados y correos enviados
docker compose stats --no-stream                    # consumo de CPU y memoria frente a su límite
docker compose exec app sh -c "whoami; id"          # appuser, no root (igual en worker, scheduler, web, db, redis)
docker compose exec app php artisan migrate:status  # migraciones ejecutadas
docker compose exec app php -r "echo gethostbyname('db');"   # DNS interno de la red privada
docker scout quickview pedidos-saas-app:latest      # escaneo de vulnerabilidades (también -web, -db y -redis)
```

Desde el host, PostgreSQL y Redis no aceptan conexiones:

```powershell
Test-NetConnection localhost -Port 5432   # TcpTestSucceeded : False
Test-NetConnection localhost -Port 6379   # TcpTestSucceeded : False
```

Simular la caída de un contenedor y ver que Docker lo levanta solo:

```bash
docker compose exec worker sh -c "kill -TERM 1"
docker compose ps worker                            # vuelve a "Up ... (healthy)"
docker inspect -f "{{.RestartCount}}" $(docker compose ps -q worker)
```

## Qué hace

| Rol | Puede |
|---|---|
| **Visitante** | Registrar su restaurante en el dominio central · ver el menú de un restaurante |
| **Cliente** | Registrarse en el subdominio · carrito · pedir (delivery o retiro) · pagar (simulado, 15 min de plazo) · descargar el comprobante PDF · cancelar con reembolso · seguir su pedido en vivo · recibir notificaciones y correos |
| **Cocina** | Tablero en vivo · aceptar (descuenta stock) · rechazar con motivo (reembolso) · marcar listo · entregar pedidos de retiro |
| **Repartidor** | Ver deliveries listos · tomar uno a la vez · marcar entregado |
| **Administrador** | Todo lo de cocina · categorías, productos con receta e imagen · inventario · personal · datos del restaurante · reportes |

Reglas importantes:
- **Multitenancy:** cada restaurante es un subdominio y todos sus datos llevan `tenant_id`; un global scope filtra cada consulta. Un restaurante nunca ve datos de otro, ni cambiando IDs en la URL ni con un token de la API.
- **Máquina de estados:** `pendiente_pago → pagado → en_preparacion → listo → (en_camino) → entregado`, más `cancelado`, `rechazado` y `expirado`. Cada cambio queda en el historial con usuario y fecha.
- **Stock:** al pedir se **reserva**, al aceptar se **consume** y al cancelar, rechazar o expirar se **libera**, con transacciones y bloqueo de filas (`lockForUpdate`).
- **Trabajos en segundo plano (Redis):** al pagar se encola `GenerarComprobantePedido` (PDF con dompdf) y cada cambio de estado encola la notificación `EstadoPedidoCambiado` (campana + correo). Los procesa el contenedor `worker`.
- Los pedidos sin pagar se **expiran solos** cada minuto (servicio `scheduler`).

## Datos de prueba

El seeder crea dos restaurantes con menú, inventario, recetas y personal, una semana de pedidos entregados
(con un rechazado, un cancelado y un expirado) para los reportes y un pedido activo en cada estado del tablero.
Se ejecuta solo al arrancar (`SEED_ON_START=true`) y no duplica datos si ya existen.

### Usuarios de prueba

**Todos usan la contraseña `password`.** Cada usuario solo puede iniciar sesión en el subdominio de su restaurante.

**Pizzería La Esquina**: http://pizzeria.localhost:8002/login (abierta las 24 horas, para probar a cualquier hora)

| Rol | Correo | Contraseña | Qué puede probar |
|---|---|---|---|
| Administrador | `admin@pizzeria.test` | `password` | Menú, inventario, personal, datos del restaurante, reportes y tablero de pedidos |
| Cocina | `cocina@pizzeria.test` | `password` | Tablero: aceptar, rechazar, marcar listo, entregar retiros |
| Repartidor | `repartidor@pizzeria.test` | `password` | Tomar deliveries listos y marcarlos entregados |
| Cliente | `cliente@pizzeria.test` | `password` | Carrito, pedir, pagar, comprobante, cancelar, seguimiento y notificaciones |

**Cevichería El Puerto**: http://cevicheria.localhost:8002/login (atiende de 08:00 a 17:00)

| Rol | Correo | Contraseña |
|---|---|---|
| Administrador | `admin@cevicheria.test` | `password` |
| Cocina | `cocina@cevicheria.test` | `password` |
| Repartidor | `repartidor@cevicheria.test` | `password` |
| Cliente | `cliente@cevicheria.test` | `password` |

Para crear más usuarios: un cliente se registra en http://pizzeria.localhost:8002/register; el personal lo crea
el administrador en **Administración → Personal**; un restaurante nuevo se registra en http://localhost:8002/register.

El tutorial completo para probar el sistema desde el navegador está en [docs/PRACTICA.md](docs/PRACTICA.md).

## API REST (Sanctum)

La API vive en el subdominio de cada restaurante: `http://pizzeria.localhost:8002/api/...`.
Las rutas protegidas piden `Authorization: Bearer <token>` y `Accept: application/json`.

| Método | Ruta | Quién | Qué hace |
|---|---|---|---|
| GET | `/up` | público | Salud: Laravel, PostgreSQL y Redis |
| GET | `/api/menu` | público | Menú del restaurante |
| POST | `/api/login` | público | `{email, password, dispositivo?}` → token (5 intentos/min, vence en `SANCTUM_EXPIRATION` minutos) |
| GET | `/api/yo` | token | Usuario dueño del token |
| POST | `/api/logout` | token | Revoca el token actual |
| GET | `/api/pedidos?estado=` | token | Cliente: los suyos · repartidor: deliveries listos y los suyos · cocina/admin: todos |
| POST | `/api/pedidos` | cliente | `{tipo_entrega, direccion?, notas?, items: [{producto_id, cantidad}]}` |
| GET | `/api/pedidos/{id}` | token | Detalle con historial y pagos |
| PUT | `/api/pedidos/{id}/estado` | según rol | `{accion, ...}`: `pagar {metodo}`, `cancelar {motivo?}`, `aceptar`, `rechazar {motivo}`, `listo`, `tomar`, `entregar` |
| POST | `/api/pedidos/{id}/{accion}` | según rol | Lo mismo, con la acción en la URL |
| GET | `/api/pedidos/{id}/comprobante` | token | PDF generado por el worker (404 mientras se genera) |
| GET | `/api/reportes?desde=&hasta=` | admin | Ventas, más vendidos y tiempos promedio por etapa |

Respuestas de error: 401 sin token, 403 rol o restaurante equivocado, 404 pedido de otro restaurante,
409 el pedido ya cambió de estado, 422 validación o regla del negocio.

```bash
curl -X POST http://pizzeria.localhost:8002/api/login -H "Accept: application/json" -d email=cliente@pizzeria.test -d password=password
curl -X POST http://pizzeria.localhost:8002/api/pedidos -H "Accept: application/json" -H "Content-Type: application/json" \
     -H "Authorization: Bearer <token>" -d '{"tipo_entrega":"retiro","items":[{"producto_id":1,"cantidad":2}]}'
curl -X PUT http://pizzeria.localhost:8002/api/pedidos/<id>/estado -H "Accept: application/json" -H "Content-Type: application/json" \
     -H "Authorization: Bearer <token>" -d '{"accion":"pagar","metodo":"tarjeta"}'
```

En PowerShell usar `curl.exe` en lugar de `curl`.

## Desarrollo local

[`compose.dev.yaml`](compose.dev.yaml) monta el código de `./src` (recarga en vivo), usa la etapa `dev` de la imagen
(con Composer y dependencias de desarrollo) y agrega Vite en el puerto 5174. Los bind mounts de código existen solo ahí.

```bash
docker compose -f compose.yaml -f compose.dev.yaml up -d --build
docker compose -f compose.yaml -f compose.dev.yaml exec app composer install   # la primera vez
docker compose -f compose.yaml -f compose.dev.yaml exec app php artisan test   # 290 pruebas
```

Las pruebas usan SQLite en memoria y drivers en memoria (no tocan PostgreSQL ni Redis). Cubren aislamiento entre
restaurantes, CRUD del admin, pedidos y stock, máquina de estados (los 71 pares de transiciones inválidas), pagos y
expiración, Livewire, API, reportes, colas y un recorrido completo por HTTP (`FlujoCompletoTest`).

## Estructura

| Ruta | Contenido |
|---|---|
| `compose.yaml`, `compose.dev.yaml` | Orquestación de producción y override de desarrollo |
| `docker/app/Dockerfile` | Imagen multi-etapa (base, vendor, assets, dev, runtime, web) |
| `docker/app/entrypoint.sh`, `docker/nginx/default.conf` | Arranque de los contenedores PHP y configuración de Nginx |
| `docker/db/Dockerfile`, `docker/redis/Dockerfile` | PostgreSQL y Redis con parches y sin `gosu` |
| `scripts/e2e.sh` | Prueba End-to-End del despliegue |
| `src/app/Services/` | Lógica de negocio: `PedidoService`, `FlujoPedidoService`, `InventarioService`, `PagoService`, `ReporteService`... |
| `src/app/Jobs/`, `src/app/Notifications/` | Trabajos en cola: comprobante PDF y notificación de cambio de estado |
| `src/app/Enums/`, `src/app/Policies/` | Estados y transiciones, roles; quién puede hacer cada acción |
| `src/app/Tenancy/`, `src/app/Http/Middleware/ResolveTenant.php` | Multitenancy por subdominio |
| `src/app/Http/Controllers/Api/`, `src/routes/api.php` | API REST con Sanctum |
| `src/tests/Feature/` | Pruebas automáticas |

## Comandos útiles

```bash
docker compose exec app php artisan <comando>
docker compose exec db sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB"'   # consola de PostgreSQL
docker compose exec app php artisan pedidos:expirar                          # expirar pedidos vencidos a mano
docker compose exec app php artisan queue:failed                             # jobs que fallaron
docker compose logs -f scheduler
docker compose down          # apagar (los datos quedan en los volúmenes)
docker compose down -v       # apagar y BORRAR todos los datos (el próximo up los recrea)
```

## Problemas frecuentes

| Síntoma | Solución |
|---|---|
| `error during connect` o `cannot find the file specified` | Docker Desktop no está abierto: abrirlo y esperar a *Engine running*. |
| `port is already allocated` | Otro programa usa el puerto 8002: cerrarlo o cambiar `"8002:8080"` en `compose.yaml` (y `APP_URL` en `.env`). |
| `env file .env not found` | Falta el paso `cp .env.example .env`. |
| `web` tarda en quedar *healthy* | La primera vez `app` migra y carga los datos de prueba antes; `docker compose logs -f app`. |
| Cambié contraseñas en `.env` y la base no arranca | PostgreSQL guarda la clave del primer arranque: `docker compose down -v` y volver a levantar (borra los datos). |
| No deja hacer pedidos (*Cerrado*) | La cevichería atiende de 08:00 a 17:00; usar la pizzería o cambiar el horario en **Administración → Restaurante**. |
| Los datos quedaron desordenados | `docker compose down -v` y `docker compose up -d` (recrea la base con los datos de prueba). |

## Documentación

- [docs/PRACTICA.md](docs/PRACTICA.md): práctica de ejemplo, un tutorial paso a paso para probar todo el sistema.
- [docs/PLANIFICACION.md](docs/PLANIFICACION.md): requerimientos, reglas de negocio, flujo del pedido, modelo de datos y fases.
- [requerimientos.md](requerimientos.md): checklist técnico del avance.
