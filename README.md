# Pedidos SaaS

Backend multitenant para procesar pedidos de comida: cada restaurante tiene su subdominio
y su propio flujo de pedidos (pago → cocina → reparto → entrega).

Stack: **Laravel 13 + PHP 8.4 + PostgreSQL 16 + Breeze (Blade) + Tailwind CSS v4**, todo en Docker.

## Instalación

Requisito: Docker Desktop abierto. Puertos libres: `8002`, `5174`, `5435`.

```bash
docker compose build app
docker compose run --rm -T app composer install
cp src/.env.example src/.env          # solo si falta src/.env (poner DB_PASSWORD=secret)
docker compose run --rm -T app php artisan key:generate
docker compose up -d
docker compose exec -T app php artisan migrate
```

| Servicio | URL |
|---|---|
| App | http://localhost:8002 |
| Vite (dev) | http://localhost:5174 |
| PostgreSQL | `localhost:5435` (base `pedidos`, usuario `pedidos`, clave `secret`) |
| Scheduler | sin URL: corre `php artisan schedule:work` (expira cada minuto los pedidos sin pagar) |

## Datos de prueba

```bash
docker compose exec -T app php artisan db:seed
```

| Restaurante | URL | Usuarios (clave `password`) |
|---|---|---|
| Pizzería La Esquina | http://pizzeria.localhost:8002 | `admin@pizzeria.test`, `cocina@pizzeria.test`, `repartidor@pizzeria.test`, `cliente@pizzeria.test` |
| Cevichería El Puerto | http://cevicheria.localhost:8002 | `admin@cevicheria.test`, `cocina@...`, `repartidor@...`, `cliente@...` |

Cada usuario solo puede iniciar sesión en el subdominio de su restaurante.
En http://localhost:8002 (dominio central) se registran restaurantes nuevos.

## Pruebas

```bash
docker compose exec -T app php artisan test
```

Las pruebas usan SQLite en memoria; no tocan la base de desarrollo.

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
