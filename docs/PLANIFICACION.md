# Planificación — Pedidos SaaS

> **Tarea:** Desarrollo integral del backend para procesar flujos de trabajo específicos.
> **Caso elegido:** sistema de procesamiento de pedidos de comida en línea, **multitenant** (varios restaurantes en una sola aplicación).
> **Materia:** Frameworks de Programación Web — UPSE, 7.º semestre.

---

## 1. Descripción

Pedidos SaaS es una plataforma donde cada **restaurante** (tenant) tiene su propio subdominio
(`pizzeria.localhost`, `cevicheria.localhost`) con su menú, inventario, personal y clientes.
Los datos de un restaurante nunca son visibles para otro.

El núcleo del proyecto es el **flujo de trabajo del pedido**: desde que el cliente lo crea hasta
que se entrega, el pedido pasa por estados controlados por reglas de negocio, permisos por rol,
transacciones de base de datos y tareas automáticas.

### Objetivo general

Construir el backend de una aplicación web que procese pedidos de comida de forma confiable,
aplicando reglas de negocio, control de inventario y una máquina de estados, en una arquitectura
multitenant.

### Objetivos específicos

1. Aislar los datos de cada restaurante con multitenancy por subdominio (columna `tenant_id`).
2. Controlar el acceso con roles: administrador, cocina, repartidor y cliente.
3. Modelar el ciclo de vida del pedido como una máquina de estados con transiciones válidas.
4. Garantizar la consistencia del inventario con transacciones y reserva de stock.
5. Automatizar tareas: expirar pedidos no pagados y liberar su stock.
6. Exponer el flujo también mediante una API REST.
7. Verificar el comportamiento con pruebas automáticas.

---

## 2. Alcance

| Incluye | No incluye |
|---|---|
| Registro de restaurantes y de clientes | Pasarela de pago real (se usa un **pago simulado**) |
| Menú, categorías, ingredientes y recetas | Aplicación móvil |
| Pedidos con delivery o retiro en local | Seguimiento GPS del repartidor |
| Máquina de estados con historial | Facturación electrónica (SRI) |
| Pago simulado, cancelación y reembolso | Envío real de correos o SMS (se registran en log) |
| Paneles de cocina y reparto en vivo | Despliegue en un servidor de producción |
| API REST y reportes | |

---

## 3. Actores

| Rol | Descripción | Dónde trabaja |
|---|---|---|
| **Administrador** | Dueño o encargado del restaurante. Configura el restaurante, el menú, el inventario y el personal. Ve reportes. | Subdominio de su restaurante |
| **Cocina** | Recibe los pedidos pagados, los acepta o rechaza y los prepara. | Panel de cocina |
| **Repartidor** | Toma los pedidos listos de delivery y los entrega. | Panel de reparto |
| **Cliente** | Ve el menú, hace pedidos, paga, cancela y sigue el estado. | Subdominio del restaurante |
| **Visitante** | Persona sin cuenta. Ve la lista de restaurantes y registra el suyo. | Dominio central |
| **Sistema** | Tareas automáticas (expirar pedidos). | Scheduler de Laravel |

---

## 4. Requerimientos funcionales

Prioridad: **Alta** = imprescindible para el flujo · **Media** = completa el sistema · **Baja** = valor agregado.

### Módulo 1 — Restaurantes y usuarios (multitenancy)

| ID | Requerimiento | Actor | Prioridad | Fase |
|---|---|---|---|---|
| RF-01 | Registrar un restaurante nuevo desde el dominio central, creando su usuario administrador. | Visitante | Alta | 1 |
| RF-02 | Generar un subdominio único (slug) para cada restaurante. | Sistema | Alta | 1 |
| RF-03 | Mostrar en el dominio central la lista de restaurantes activos. | Visitante | Media | 1 |
| RF-04 | Registrar clientes desde el subdominio de un restaurante. | Cliente | Alta | 1 |
| RF-05 | Iniciar sesión solo en el subdominio del restaurante al que pertenece el usuario. | Todos | Alta | 1 |
| RF-06 | Restringir cada sección según el rol del usuario. | Sistema | Alta | 1 |
| RF-07 | Crear, editar y desactivar usuarios del personal (cocina, repartidor). | Admin | Media | 2 |
| RF-08 | Configurar los datos del restaurante: horario, costo de envío, monto mínimo. | Admin | Media | 2 |

### Módulo 2 — Menú e inventario

| ID | Requerimiento | Actor | Prioridad | Fase |
|---|---|---|---|---|
| RF-09 | Gestionar categorías del menú (crear, editar, ordenar, eliminar). | Admin | Alta | 2 |
| RF-10 | Gestionar productos: nombre, descripción, precio, imagen, categoría y disponibilidad. | Admin | Alta | 2 |
| RF-11 | Gestionar ingredientes con stock actual, unidad y stock mínimo. | Admin | Alta | 2 |
| RF-12 | Definir la receta de cada producto (ingredientes y cantidades). | Admin | Alta | 2 |
| RF-13 | Registrar entradas de inventario (reabastecimiento). | Admin | Media | 2 |
| RF-14 | Listar los ingredientes por debajo del stock mínimo. | Admin | Media | 2 |
| RF-15 | Mostrar al cliente el menú con los productos disponibles por categoría. | Cliente | Alta | 2 |

### Módulo 3 — Pedidos

| ID | Requerimiento | Actor | Prioridad | Fase |
|---|---|---|---|---|
| RF-16 | Crear un pedido con uno o varios productos, cantidades y notas. | Cliente | Alta | 3 |
| RF-17 | Elegir el tipo de entrega: delivery (con dirección) o retiro en local. | Cliente | Alta | 3 |
| RF-18 | Calcular subtotal, costo de envío y total del pedido. | Sistema | Alta | 3 |
| RF-19 | Validar al crear: horario de atención, monto mínimo y stock suficiente. | Sistema | Alta | 3 |
| RF-20 | Reservar el stock de ingredientes al crear el pedido. | Sistema | Alta | 3 |
| RF-21 | Consultar mis pedidos y el detalle de cada uno. | Cliente | Alta | 3 |

### Módulo 4 — Flujo del pedido (máquina de estados)

| ID | Requerimiento | Actor | Prioridad | Fase |
|---|---|---|---|---|
| RF-22 | Permitir solo las transiciones de estado definidas en la sección 7. | Sistema | Alta | 4 |
| RF-23 | Validar que cada transición la ejecute un rol autorizado. | Sistema | Alta | 4 |
| RF-24 | Aceptar o rechazar un pedido pagado (rechazo con motivo). | Cocina | Alta | 4 |
| RF-25 | Marcar un pedido como en preparación y como listo. | Cocina | Alta | 4 |
| RF-26 | Tomar un pedido listo de delivery, marcarlo en camino y entregado. | Repartidor | Alta | 4 |
| RF-27 | Marcar como entregado un pedido de retiro en local. | Cocina | Alta | 4 |
| RF-28 | Registrar cada cambio de estado en un historial (quién, cuándo, de qué estado a cuál). | Sistema | Alta | 4 |
| RF-29 | Descontar definitivamente el stock reservado cuando el pedido entra en preparación. | Sistema | Alta | 4 |

### Módulo 5 — Pagos, cancelaciones y expiración

| ID | Requerimiento | Actor | Prioridad | Fase |
|---|---|---|---|---|
| RF-30 | Pagar un pedido pendiente mediante un pago simulado. | Cliente | Alta | 5 |
| RF-31 | Expirar automáticamente los pedidos no pagados después de 15 minutos. | Sistema | Alta | 5 |
| RF-32 | Cancelar un pedido antes de que entre en preparación. | Cliente | Alta | 5 |
| RF-33 | Registrar un reembolso al cancelar o rechazar un pedido ya pagado. | Sistema | Alta | 5 |
| RF-34 | Liberar el stock reservado al cancelar, rechazar o expirar un pedido. | Sistema | Alta | 5 |

### Módulo 6 — Paneles y notificaciones

| ID | Requerimiento | Actor | Prioridad | Fase |
|---|---|---|---|---|
| RF-35 | Panel de cocina con la cola de pedidos, actualizado sin recargar la página. | Cocina | Alta | 6 |
| RF-36 | Panel de reparto con los pedidos listos para entregar. | Repartidor | Alta | 6 |
| RF-37 | Seguimiento del estado del pedido para el cliente. | Cliente | Media | 6 |
| RF-38 | Notificar al cliente cada cambio de estado de su pedido. | Sistema | Media | 6 |
| RF-39 | Mostrar el tiempo estimado de entrega según la carga de la cocina. | Sistema | Baja | 6 |

### Módulo 7 — API REST y reportes

| ID | Requerimiento | Actor | Prioridad | Fase |
|---|---|---|---|---|
| RF-40 | Autenticación de la API con tokens (Laravel Sanctum). | Todos | Media | 7 |
| RF-41 | Endpoints de la API para menú, pedidos y transiciones de estado. | Todos | Media | 7 |
| RF-42 | Reporte de ventas por rango de fechas. | Admin | Media | 7 |
| RF-43 | Reporte de productos más vendidos. | Admin | Media | 7 |
| RF-44 | Reporte de tiempos promedio por etapa del pedido. | Admin | Baja | 7 |

---

## 5. Requerimientos no funcionales

| ID | Categoría | Requerimiento |
|---|---|---|
| RNF-01 | Seguridad | Un restaurante nunca puede leer ni modificar datos de otro, ni cambiando IDs en la URL. |
| RNF-02 | Seguridad | Contraseñas con hash (bcrypt); protección CSRF en formularios; límite de intentos de login. |
| RNF-03 | Seguridad | Ninguna credencial en el código; configuración por variables de entorno (`.env`, no versionado). |
| RNF-04 | Integridad | Las operaciones de varios pasos (crear pedido, pagar, cancelar) son atómicas: se completan todas o ninguna. |
| RNF-05 | Concurrencia | Dos pedidos simultáneos no pueden consumir el mismo stock (bloqueo de filas). |
| RNF-06 | Integridad | Los montos de dinero se guardan como `decimal`, nunca como `float`. |
| RNF-07 | Trazabilidad | Todo cambio de estado de un pedido queda registrado con usuario y fecha. |
| RNF-08 | Portabilidad | Todo el entorno se levanta con Docker Compose; no se requiere PHP ni Node en el equipo. |
| RNF-09 | Calidad | Pruebas automáticas del flujo; las pruebas no usan la base de desarrollo. |
| RNF-10 | Usabilidad | Interfaz en español y adaptable a celular. |
| RNF-11 | Mantenibilidad | La lógica de negocio vive en clases de servicio, no en controladores ni vistas. |
| RNF-12 | Localización | Zona horaria `America/Guayaquil`; moneda en dólares. |

---

## 6. Reglas de negocio

| ID | Regla |
|---|---|
| RN-01 | Un usuario pertenece a un único restaurante y tiene un único rol en él. El email es único en todo el sistema. |
| RN-02 | Solo se aceptan pedidos dentro del horario de atención del restaurante. |
| RN-03 | Un pedido de delivery debe superar el monto mínimo del restaurante y paga costo de envío. Un pedido de retiro no paga envío. |
| RN-04 | Si falta stock de algún ingrediente, no se crea el pedido y se informa qué producto no está disponible. |
| RN-05 | Al crear un pedido el stock se **reserva**; al entrar en preparación se **descuenta**; al cancelar, rechazar o expirar se **libera**. |
| RN-06 | Un pedido sin pagar expira a los 15 minutos. |
| RN-07 | El cliente solo puede cancelar mientras el pedido está en `PENDIENTE_PAGO` o `PAGADO`. Si ya pagó, se reembolsa el 100 %. |
| RN-08 | Si la cocina rechaza un pedido pagado, se reembolsa el 100 %. |
| RN-09 | Un repartidor solo puede tener un pedido `EN_CAMINO` a la vez. |
| RN-10 | El precio de cada producto se copia al detalle del pedido: si el precio cambia después, los pedidos anteriores no cambian. |
| RN-11 | Un restaurante inactivo no es accesible ni recibe pedidos. |

---

## 7. Flujo del pedido (máquina de estados)

```mermaid
stateDiagram-v2
    [*] --> PENDIENTE_PAGO: cliente crea el pedido
    PENDIENTE_PAGO --> PAGADO: cliente paga
    PENDIENTE_PAGO --> EXPIRADO: 15 min sin pago (sistema)
    PENDIENTE_PAGO --> CANCELADO: cliente cancela
    PAGADO --> EN_PREPARACION: cocina acepta
    PAGADO --> RECHAZADO: cocina rechaza (+reembolso)
    PAGADO --> CANCELADO: cliente cancela (+reembolso)
    EN_PREPARACION --> LISTO: cocina termina
    LISTO --> EN_CAMINO: repartidor toma (delivery)
    LISTO --> ENTREGADO: cliente retira (retiro en local)
    EN_CAMINO --> ENTREGADO: repartidor entrega
    ENTREGADO --> [*]
    CANCELADO --> [*]
    RECHAZADO --> [*]
    EXPIRADO --> [*]
```

| Desde | Hacia | Quién | Efecto en el stock |
|---|---|---|---|
| — | `PENDIENTE_PAGO` | Cliente | Reserva |
| `PENDIENTE_PAGO` | `PAGADO` | Cliente | — |
| `PENDIENTE_PAGO` | `EXPIRADO` | Sistema | Libera |
| `PENDIENTE_PAGO` | `CANCELADO` | Cliente | Libera |
| `PAGADO` | `EN_PREPARACION` | Cocina | Descuenta lo reservado |
| `PAGADO` | `RECHAZADO` | Cocina | Libera + reembolso |
| `PAGADO` | `CANCELADO` | Cliente | Libera + reembolso |
| `EN_PREPARACION` | `LISTO` | Cocina | — |
| `LISTO` | `EN_CAMINO` | Repartidor (solo delivery) | — |
| `LISTO` | `ENTREGADO` | Cocina (solo retiro) | — |
| `EN_CAMINO` | `ENTREGADO` | Repartidor asignado | — |

Estados finales: `ENTREGADO`, `CANCELADO`, `RECHAZADO`, `EXPIRADO`. Cualquier otra transición es rechazada por el sistema.

---

## 8. Modelo de datos

Todas las tablas del negocio llevan `tenant_id` (excepto `tenants`).

```mermaid
erDiagram
    TENANTS ||--o{ USERS : tiene
    TENANTS ||--o{ CATEGORIAS : tiene
    CATEGORIAS ||--o{ PRODUCTOS : agrupa
    PRODUCTOS ||--o{ RECETAS : usa
    INGREDIENTES ||--o{ RECETAS : "forma parte de"
    USERS ||--o{ PEDIDOS : "hace (cliente)"
    USERS ||--o{ PEDIDOS : "entrega (repartidor)"
    PEDIDOS ||--|{ DETALLE_PEDIDO : contiene
    PRODUCTOS ||--o{ DETALLE_PEDIDO : "aparece en"
    PEDIDOS ||--o{ PAGOS : registra
    PEDIDOS ||--o{ HISTORIAL_ESTADOS : registra
    INGREDIENTES ||--o{ MOVIMIENTOS_INVENTARIO : registra
```

| Tabla | Campos principales | Fase |
|---|---|---|
| `tenants` | nombre, slug, teléfono, dirección, hora_apertura, hora_cierre, costo_envio, monto_minimo, activo | 1 ✔ |
| `users` | tenant_id, name, email, password, rol | 1 ✔ |
| `categorias` | tenant_id, nombre, orden | 2 |
| `productos` | tenant_id, categoria_id, nombre, descripción, precio, imagen, disponible | 2 |
| `ingredientes` | tenant_id, nombre, unidad, stock_actual, stock_reservado, stock_minimo | 2 |
| `recetas` | producto_id, ingrediente_id, cantidad | 2 |
| `movimientos_inventario` | tenant_id, ingrediente_id, tipo (entrada/reserva/consumo/liberación), cantidad, pedido_id | 2 |
| `pedidos` | tenant_id, cliente_id, repartidor_id, tipo_entrega, estado, dirección, subtotal, costo_envio, total, expira_en | 3 |
| `detalle_pedido` | pedido_id, producto_id, cantidad, precio_unitario, notas | 3 |
| `historial_estados` | pedido_id, usuario_id, estado_anterior, estado_nuevo, motivo, fecha | 4 |
| `pagos` | pedido_id, tipo (pago/reembolso), monto, método, referencia, estado | 5 |

---

## 9. Arquitectura y tecnologías

Basado en la estructura del proyecto de ejemplo de la Unidad 3.

| Capa | Tecnología |
|---|---|
| Framework | Laravel 13 (PHP 8.4) |
| Base de datos | PostgreSQL 16 |
| Autenticación web | Laravel Breeze (Blade + Alpine.js) |
| Autenticación API | Laravel Sanctum |
| Interfaz reactiva | Livewire 4 |
| Estilos | Tailwind CSS v4 (Vite) |
| Tareas programadas | Laravel Scheduler |
| Colas y caché | Redis 7 + worker `queue:work` (comprobante PDF con dompdf, correos) |
| Pruebas | PHPUnit (SQLite en memoria) |
| Infraestructura | Docker Compose: `web` (Nginx), `app` (PHP-FPM), `worker`, `scheduler`, `db`, `redis` en una red privada; solo `web` publica un puerto |

### Organización del código

```
src/app/
├── Enums/            Rol, EstadoPedido, TipoEntrega          (tipos del dominio)
├── Tenancy/          TenantManager                           (restaurante actual)
├── Models/           Eloquent + trait BelongsToTenant         (datos)
├── Services/         PedidoService, InventarioService, PagoService  (reglas de negocio)
├── Http/Middleware/  ResolveTenant, EnsureRol                 (filtros del request)
├── Http/Requests/    validación de formularios
├── Http/Controllers/ reciben el request y llaman a los servicios (delgados)
├── Policies/         quién puede hacer qué sobre un pedido
├── Livewire/         paneles en vivo
├── Jobs/             trabajos en segundo plano (comprobante PDF)
├── Notifications/    aviso de cambio de estado (campana y correo, en cola)
└── Console/          comando que expira pedidos
```

Principio: **el controlador no decide reglas de negocio**. Recibe el request, llama al servicio y devuelve la respuesta. Así la misma lógica sirve para la web, la API y las pruebas.

---

## 10. Plan de trabajo por fases

Cada fase termina con: código funcionando, pruebas pasando, checklist actualizado en
[requerimientos.md](../requerimientos.md) y un commit (o varios) en el repositorio.

| Fase | Nombre | Requerimientos | Entregable | Estado |
|---|---|---|---|---|
| 0 | Infraestructura | RNF-08, RNF-12 | Docker + Laravel + PostgreSQL + Breeze + Tailwind v4 funcionando | ✔ Hecho |
| 1 | Multitenancy y roles | RF-01 a RF-06, RNF-01, RNF-02, RNF-09 | Restaurantes por subdominio, roles, seeder, pruebas de aislamiento | ✔ Hecho |
| 2 | Menú e inventario | RF-07 a RF-15 | CRUD de menú, ingredientes y recetas para el admin; menú visible al cliente | ✔ Hecho |
| 3 | Creación de pedidos | RF-16 a RF-21, RN-02 a RN-05, RN-10, RNF-04, RNF-05 | `PedidoService::crear()` con validaciones, transacción y reserva de stock | ✔ Hecho |
| 4 | Máquina de estados | RF-22 a RF-29, RNF-07 | Enum de estados, policies por rol, historial | ✔ Hecho |
| 5 | Pagos y expiración | RF-30 a RF-34, RN-06 a RN-08 | Pago simulado, cancelación, reembolso, comando programado | ✔ Hecho |
| 6 | Paneles en vivo | RF-35 a RF-39, RN-09 | Paneles de cocina y reparto con Livewire, seguimiento del cliente | ✔ Hecho |
| 7 | API y reportes | RF-40 a RF-44 | API REST con Sanctum y reportes | ✔ Hecho |
| 8 | Cierre | RNF-09, RNF-11 | Pruebas del flujo completo, README final, presentación | ✔ Hecho |
| 9 | Endurecimiento con Docker (Unidad 4) | RNF-08, RNF-12 | Jobs en Redis con worker, Dockerfile multi-etapa sin root, puertos de datos cerrados, healthchecks y reinicio, despliegue limpio con `docker compose up -d --build` | ✔ Hecho |

### Forma de trabajo

1. Antes de cada fase se revisan sus requerimientos en este documento.
2. Se avanza en pasos pequeños, explicando cada archivo.
3. Al terminar un paso con sentido propio se hace un commit.
4. Al cerrar la fase se marcan los ítems en `requerimientos.md`.

### Convención de commits

Formato: `tipo(fase-N): descripción en español`

| Tipo | Uso | Ejemplo |
|---|---|---|
| `docs` | Documentación | `docs: planificación y requerimientos del proyecto` |
| `chore` | Configuración, infraestructura | `chore(fase-0): entorno Docker con Laravel 13 y PostgreSQL` |
| `feat` | Funcionalidad nueva | `feat(fase-1): multitenancy por subdominio` |
| `fix` | Corrección de errores | `fix(fase-1): pruebas usan SQLite en memoria` |
| `test` | Solo pruebas | `test(fase-3): stock insuficiente al crear pedido` |
| `refactor` | Mejora sin cambiar comportamiento | `refactor(fase-4): mover transiciones al enum` |
