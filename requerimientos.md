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

- [ ] `categorias`, `productos`, `ingredientes`, `recetas` (todas con `tenant_id`)
- [ ] CRUD de menú e inventario para el admin

## Fase 3. Creación de pedidos

- [ ] `pedidos` y `detalle_pedido`
- [ ] `PedidoService::crear()` con transacción y reserva de stock
- [ ] Validaciones: horario, monto mínimo, stock disponible

## Fase 4. Máquina de estados

- [ ] Enum `EstadoPedido` con transiciones permitidas
- [ ] Policies por rol para cada transición
- [ ] Tabla `historial_estados`

## Fase 5. Pago y expiración

- [ ] Tabla `pagos` + pago simulado
- [ ] Comando programado que expira pedidos sin pagar (15 min) y libera stock
- [ ] Cancelación con reembolso

## Fase 6. Paneles en vivo (Livewire)

- [ ] Panel de cocina y panel de repartidor
- [ ] Seguimiento del pedido para el cliente

## Fase 7. API REST y reportes

- [ ] API con Laravel Sanctum
- [ ] Reportes: ventas, productos más vendidos, tiempos promedio

## Fase 8. Pruebas y documentación

- [ ] Tests del flujo completo y de transiciones inválidas
- [ ] README con instalación y usuarios de prueba
