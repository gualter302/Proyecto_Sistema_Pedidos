# Checklist de requerimientos — Pedidos SaaS (multitenant)

> Sistema de pedidos de comida **multitenant**: cada restaurante es un tenant con su
> subdominio (`{slug}.localhost:8002`) y solo ve sus propios datos (columna `tenant_id`).
> Marcar `[x]` al completar cada ítem. Todos los comandos corren dentro de Docker.
>
> Este archivo es el **checklist técnico** del avance. Los requerimientos (RF, RNF, RN),
> el flujo de estados, el modelo de datos y el plan completo están en
> [docs/PLANIFICACION.md](docs/PLANIFICACION.md).

## Fase 0. Infraestructura y base Laravel

- [x] `docker-compose.yml` con servicios `app` (8002), `vite` (5174) y `db` (5435)
- [x] `docker/app/Dockerfile`: PHP 8.4-cli, `pdo_pgsql`, `intl`, `zip`, `opcache`, `bcmath`, Node y Composer
- [x] Volúmenes `vendor`, `node_modules` y `pgdata`
- [x] Laravel 13 creado en `./src`
- [x] `.env` apuntando a PostgreSQL (`DB_HOST=db`, base `pedidos`), `APP_LOCALE=es`, zona horaria `America/Guayaquil`
- [x] Migraciones base ejecutadas (users, cache, jobs)
- [x] Laravel Breeze (Blade + Alpine) instalado
- [x] Tailwind CSS v4 con `@tailwindcss/vite` (sin `tailwind.config.js` ni `postcss.config.js`)
- [x] Verificado: `/`, `/login`, `/register` responden 200 y el registro lleva al dashboard

## Fase 1. Multitenancy y roles

- [x] Tabla `tenants` (restaurante: nombre, slug, horario, costo de envío, monto mínimo, activo)
- [x] `users.tenant_id` y `users.rol` (Enum `App\Enums\Rol`: admin, cocina, repartidor, cliente)
- [x] `TenantManager` (singleton) + trait `BelongsToTenant` (global scope + `creating`) + middleware `ResolveTenant`
- [x] `ResolveTenant` corre antes de `SubstituteBindings` (prioridad) → el route model binding respeta el restaurante (mejora sobre el demo)
- [x] Dominio central configurable: `config('app.central_domain')` / `CENTRAL_DOMAIN`
- [x] Middleware `rol:admin,cocina` (`EnsureRol`)
- [x] Registro en dominio central crea restaurante + usuario admin (en transacción)
- [x] Registro en subdominio crea clientes del restaurante
- [x] Login en dominio central redirige al subdominio del restaurante del usuario
- [x] Seeder idempotente: `pizzeria` y `cevicheria`, un usuario por rol (`{rol}@{slug}.test` / `password`)
- [x] Traducciones al español (`laravel-lang/common`)
- [x] Tests (`tests/Feature/TenancyTest.php`): 404 de subdominio inexistente/inactivo, global scope, login cruzado, binding, roles
- [x] `phpunit.xml` fuerza SQLite en memoria también en `$_SERVER` (si no, las pruebas borran la base de desarrollo)

## Fase 2. Menú e inventario

### Paso 2.1 — Modelos y datos

- [x] Migraciones `categorias`, `productos`, `ingredientes` (con `tenant_id` y único `(tenant_id, nombre)`), `recetas` (pivote con `cantidad`), `movimientos_inventario`
- [x] Enums `UnidadMedida` (g, ml, u) y `TipoMovimiento` (entrada, reserva, consumo, liberacion, ajuste)
- [x] Modelos con `BelongsToTenant` y relaciones: Categoria 1-N Producto, Producto N-N Ingrediente (receta), Ingrediente 1-N MovimientoInventario
- [x] `Producto::porcionesDisponibles()`, `Ingrediente::stockDisponible()`, scopes `activas`, `disponibles`, `bajoStock`
- [x] `MenuSeeder` idempotente con el menú de `pizzeria` y `cevicheria`
- [x] Tests `MenuModelosTest` (aislamiento, relaciones, porciones, bajo stock, FK restrict, seeder)

### Paso 2.2 — Categorías (RF-09)

- [x] Rutas `Route::resource('categorias')` bajo `/admin` con `rol:admin` (nombres `admin.categorias.*`)
- [x] `Admin\CategoriaController` (index con `withCount`, create, store, edit, update, destroy)
- [x] `CategoriaRequest`: nombre único **por restaurante** (`Rule::unique` con `tenant_id`), checkbox `activo` normalizado
- [x] No se elimina una categoría con productos (mensaje claro, además de la FK)
- [x] Vistas `admin/categorias` (listado, formulario compartido `_form`), componente `<x-flash>`, enlace en el menú solo para admin
- [x] Tests `Admin/CategoriaCrudTest` (acceso por rol, aislamiento, validación, inyección de `tenant_id`, edición y borrado ajenos → 404)

### Paso 2.3 — Productos y recetas (RF-10, RF-12)

- [x] `Admin\ProductoController` resource (filtro por categoría, porciones disponibles en el listado)
- [x] `ProductoRequest`: categoría e ingredientes deben ser **del mismo restaurante** (`Rule::exists` + `tenant_id`), ingredientes sin repetir (`distinct`), precio con 2 decimales, imagen jpg/png/webp ≤ 2 MB
- [x] Primer servicio: `App\Services\ProductoService` (producto + receta en `DB::transaction`, `sync()` de la receta, imagen guardada/limpiada de forma segura)
- [x] Imágenes en `storage/app/private/productos/{tenant_id}` servidas por `GET /productos/{producto}/imagen` (respeta el restaurante, sin `storage:link`)
- [x] Editor de receta dinámico con Alpine.js (agregar/quitar filas)
- [x] Menú de admin definido una vez (`$enlacesAdmin`) y usado en escritorio y celular
- [x] Tests `Admin/ProductoCrudTest` (receta, validaciones multitenant, reemplazo de receta, subida/reemplazo/borrado de imagen)

### Paso 2.4 — Inventario (RF-11, RF-13, RF-14)

- [x] `App\Services\InventarioService`: único lugar donde cambia el stock; `registrarEntrada()` y `ajustarA()` (conteo físico, diferencia ±) con `DB::transaction` + `lockForUpdate()`; nunca por debajo de lo reservado
- [x] `Admin\IngredienteController` resource + `POST ingredientes/{ingrediente}/movimientos`; `show` = resumen de stock + historial paginado
- [x] El stock no se edita en formularios: stock inicial al crear = entrada; la unidad no cambia después de crear (`prohibited`)
- [x] Filtro "Bajo stock" en el inventario y alerta en el panel del admin (RF-14)
- [x] No se elimina un ingrediente usado en recetas
- [x] `MenuSeeder` registra el stock inicial como entrada
- [x] Tests `InventarioServiceTest` y `Admin/IngredienteCrudTest`

### Paso 2.5 — Menú del cliente, personal y configuración (RF-15, RF-07, RF-08)

- [x] Menú público `GET /menu` (sin login, solo en subdominio): categorías activas, productos disponibles, imagen, precio y aviso "Agotado" / "¡Quedan N!" según `porcionesDisponibles()`; carga ansiosa para evitar N+1
- [x] `Tenant::estaAbierto()` ("Abierto ahora" / "Cerrado"), se reutilizará en la fase 3 para validar el horario
- [x] `Admin\PersonalController`: crear y editar cocina/repartidores del restaurante; correo único global (el login busca en toda la tabla); solo roles `Rol::personalGestionable()`
- [x] Columna `users.activo`: el personal se **desactiva** en lugar de borrarse; el login lo rechaza (`Auth::attemptWhen`) y `ResolveTenant` cierra su sesión abierta
- [x] `Admin\RestauranteController`: nombre, teléfono, dirección, horario, costo de envío y monto mínimo del restaurante actual (sin `{id}` en la URL; el slug no se cambia)
- [x] Enlaces "Menú", "Personal" y "Restaurante" en la navegación
- [x] Tests `MenuPublicoTest`, `Admin/PersonalCrudTest`, `Admin/RestauranteConfigTest`

## Fase 3. Creación de pedidos

### Paso 3.1 — Modelo de datos y PedidoService (RF-16 a RF-20)

- [x] Migraciones `pedidos` (montos ya calculados, `expira_en`), `detalle_pedido` (copia de nombre y precio, RN-10) y `movimientos_inventario.pedido_id`
- [x] Enums `EstadoPedido` (9 estados, `esFinal()`, `color()`) y `TipoEntrega` (delivery, retiro)
- [x] Modelos `Pedido` y `DetallePedido` con `BelongsToTenant`
- [x] `InventarioService::reservar()`: todo o nada, `lockForUpdate()` en orden de id (sin deadlocks), sube `stock_reservado` y registra movimientos `reserva` con el pedido
- [x] `PedidoService::crear()`: horario (RN-02), dirección y monto mínimo solo en delivery + costo de envío (RN-03), productos disponibles del restaurante, montos en centavos, todo en `DB::transaction` (RNF-04)
- [x] Sin stock: no se guarda nada y se informa **qué producto** falla (RN-04)
- [x] Factories usan el restaurante activo del `TenantManager`
- [x] Tests `PedidoServiceTest` (11 casos)

### Paso 3.2 — Carrito y pedidos del cliente (RF-16, RF-17, RF-21)

- [x] `CarritoService`: carrito en **sesión**, separado por restaurante (`carrito.{tenant_id}`), descarta productos que dejaron de venderse
- [x] Botón "Agregar" en el menú solo para clientes; rutas del cliente con `rol:cliente`
- [x] Confirmar pedido (`ConfirmarPedidoRequest`: tipo de entrega, dirección si es delivery, notas) → `PedidoService::crear()`; si una regla falla, vuelve al carrito con el motivo y lo escrito
- [x] Primera Policy: `PedidoPolicy` (`view`: el cliente solo los suyos, el personal todos; `create`: solo clientes)
- [x] "Mis pedidos" paginado y detalle del pedido (usa la copia de nombre/precio del detalle)
- [x] Enlaces "Carrito (n)" y "Mis pedidos" en la navegación del cliente
- [x] Tests `CarritoPedidoTest` (9 casos)

## Fase 4. Máquina de estados

### Paso 4.1 — Máquina de estados en el backend (RF-22 a RF-29)

- [x] `EstadoPedido::siguientes()` / `puedePasarA()`: la tabla de transiciones de la planificación en código
- [x] Tabla `historial_estados` + modelo `HistorialEstado` (quién, cuándo, desde, hacia, motivo); la creación del pedido es la primera fila
- [x] `FlujoPedidoService`: `aceptar`, `rechazar` (motivo obligatorio), `marcarListo`, `tomar`, `entregar`; todas pasan por `cambiarEstado()` (lock del pedido + validación + efecto + historial en una transacción)
- [x] `InventarioService::consumir()` (al aceptar) y `liberar()` (al rechazar): usan lo **reservado por el pedido**, no la receta actual; idempotentes
- [x] RN-09: un repartidor solo lleva un pedido `EN_CAMINO`; retiro no se reparte; delivery solo se entrega desde `EN_CAMINO`
- [x] `PedidoPolicy`: una habilidad por transición según rol y estado (admin puede lo de cocina; entregar delivery solo el repartidor asignado)
- [x] Tests `FlujoPedidoTest` (11 casos)

### Paso 4.2 — Gestión de pedidos del personal

- [x] Tablero `/gestion/pedidos` (rol admin, cocina, repartidor): una columna por estado; cada rol ve lo suyo (repartidor: delivery listos + sus entregas)
- [x] `TransicionPedidoController` + parcial `pedidos/_acciones` con `@can` por transición; rechazar pide motivo (Alpine, `x-cloak`)
- [x] Rol equivocado → 403; rol correcto pero el pedido ya cambió → mensaje claro (dos cocineros al mismo tiempo)
- [x] Detalle del pedido con **seguimiento** (historial); el personal ve quién hizo cada cambio
- [x] `PedidosDemoSeeder`: pedidos de prueba en varios estados usando los mismos servicios (pago simulado hasta la Fase 5)
- [x] Tests `GestionPedidosTest` (8 casos)

## Fase 5. Pago y expiración

### Paso 5.1 — Pagos, cancelación y reembolsos (RF-30, RF-32, RF-33, RN-07, RN-08)

- [x] Tabla `pagos` (registro contable: pago / reembolso, método, monto, referencia `SIM-...`), Enums `TipoPago` y `MetodoPago`
- [x] `PagoService`: `registrarPago()` y `reembolsar()` (100 % del saldo, por el mismo método); `Pedido::saldoPagado()`
- [x] `FlujoPedidoService::pagar()` (rechaza si venció el plazo, RN-06), `cancelar()` (libera stock + reembolso si estaba pagado) y `expirar()`; `rechazar()` ahora reembolsa
- [x] `PedidoPolicy::pagar` / `cancelar` (solo el dueño; cancelar solo en pendiente de pago o pagado)
- [x] Detalle del pedido: formulario de pago simulado (sin datos bancarios), botón cancelar y lista de pagos/reembolsos
- [x] Seeder y tests de la Fase 4 usan el pago real en lugar de la transición simulada
- [x] Tests `PagoTest` (9 casos)

### Paso 5.2 — Expiración automática (RF-31, RF-34)

- [x] Comando `pedidos:expirar`: recorre todos los restaurantes (sin subdominio), fija el tenant de cada pedido y usa `FlujoPedidoService::expirar()`; si el cliente pagó en ese instante, lo omite
- [x] Programado en `routes/console.php`: `everyMinute()->withoutOverlapping()`
- [x] Servicio `scheduler` en `docker-compose.yml` (`php artisan schedule:work`)
- [x] Tests `ExpirarPedidosTest` (varios restaurantes, plazo vigente, pagados, idempotencia, programación)

## Fase 6. Paneles en vivo (Livewire)

### Paso 6.1 — Livewire y tablero en vivo del personal (RF-35, RF-36)

- [x] Livewire 4 instalado; Livewire + Alpine empaquetados por Vite (`resources/js/app.js`), sin el paquete `alpinejs` duplicado; `inject_assets` desactivado + `@livewireStyles` / `@livewireScriptConfig` en los layouts
- [x] Componente `App\Livewire\TableroPedidos`: `wire:poll.5s.visible`, columnas por rol, acciones con `wire:click` que pasan por `PedidoPolicy` y `FlujoPedidoService`
- [x] `EnsureRol` como middleware persistente de Livewire (las llamadas AJAX vuelven a exigir el rol)
- [x] `wire:key` por tarjeta y `wire:loading.attr="disabled"` contra el doble clic
- [x] Tests `TableroPedidosTest` (8 casos con `Livewire::test`)

### Paso 6.2 — Seguimiento en vivo y notificaciones al cliente (RF-37, RF-38, RF-39)

- [x] Seguimiento del pedido en vivo para el cliente
- [x] Notificación al cliente en cada cambio de estado
- [x] Tiempo estimado de entrega según la carga de la cocina

## Fase 7. API REST y reportes

- [x] API con Laravel Sanctum (paso 7.1: login con token, menú, pedidos y transiciones, `ApiTest`)
- [x] Reportes: ventas, productos más vendidos, tiempos promedio (paso 7.2: `ReporteService`, `/admin/reportes`, `/api/reportes`, `ReportesTest`)

## Fase 8. Pruebas y documentación

- [x] Tests del flujo completo y de transiciones inválidas (paso 8.1: `FlujoCompletoTest` por HTTP, `TransicionesInvalidasTest` con los 71 pares inválidos)
- [x] README con instalación y usuarios de prueba (paso 8.2: funciones por rol, estructura, API, pruebas y práctica de ejemplo `docs/PRACTICA.md`)

## Fase 9. Endurecimiento y orquestación con Docker Compose (Unidad 4)

### Paso 9.1 — Trabajos en segundo plano

- [x] Redis como cola (`QUEUE_CONNECTION=redis`) y caché, con contraseña
- [x] Job `GenerarComprobantePedido` (PDF con dompdf) encolado al pagar; descarga en web y `GET /api/pedidos/{id}/comprobante`
- [x] Notificación `EstadoPedidoCambiado` encolada (`ShouldQueue`) por campana y correo (`MAIL_MAILER=log`, canal `correo`)
- [x] `PUT /api/pedidos/{id}/estado` con la acción en el cuerpo
- [x] `/up` comprueba PostgreSQL y Redis (evento `DiagnosingHealth`)
- [x] Tests `ColasTest` (6 casos)

### Paso 9.2 — Auditoría y endurecimiento

- [x] `compose.yaml` con `services`, `networks`, `volumes` y `env_file`; credenciales solo en `.env` (fuera de Git) y `.env.example` documentado
- [x] Red `bridge` privada `backend`; volúmenes nombrados `pgdata`, `redisdata` y `storage`
- [x] Sin bind mounts de código en producción (solo en `compose.dev.yaml`)
- [x] Dockerfile multi-etapa (base, vendor `--no-dev --optimize`, assets, dev, runtime, web) y `.dockerignore`
- [x] Procesos sin root: `appuser` (app, worker, scheduler), `nginx`, `postgres`, `redis`; `no-new-privileges`
- [x] Permisos de escritura solo en `storage/` y `bootstrap/cache/`
- [x] PostgreSQL y Redis sin `ports:` (solo `expose`); único puerto publicado: Nginx `8002`
- [x] Healthchecks (`pg_isready`, `redis-cli ping`, `/up`), `depends_on: service_healthy`, `restart: unless-stopped`
- [x] `scripts/e2e.sh`: token, POST pedido, PUT estado, job en Redis, puertos cerrados, reinicio y persistencia
- [x] README con diagrama de arquitectura, tabla antes/después y despliegue en máquina limpia

### Paso 9.3 — Ajustes de la revisión previa a la auditoría

- [x] `cap_drop: ALL` en los 6 servicios (desarrollo devuelve solo las capacidades que necesita)
- [x] Límites de CPU y memoria por servicio (`deploy.resources.limits`)
- [x] Rotación de logs (`json-file`, 3 × 10 MB)
- [x] Escaneo con `docker scout`: `app` sin vulnerabilidades; `web` pasa de 18 críticas y 69 altas a 0 críticas (Nginx 1.31, `apk upgrade`, sin `curl` ni módulos sin uso)
- [x] README aclara que `SEED_ON_START=true` carga usuarios de prueba y que en un servidor real va en `false`
- [x] Imágenes propias de PostgreSQL (16.16, sin `gosu`, aplanada) y Redis (7.4.12) con `apk upgrade`: `docker scout` da 0 vulnerabilidades en `app`, `db` y `redis`
- [x] `build:` solo en `app`; `worker` y `scheduler` reutilizan la imagen (`pull_policy: never`), que se construye una sola vez (observación del auditor)
