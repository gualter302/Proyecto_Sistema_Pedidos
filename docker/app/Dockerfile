# syntax=docker/dockerfile:1
#
# Dockerfile multi-etapa de Pedidos SaaS (Unidad 4).
#
#   base     -> PHP 8.4 FPM sobre Alpine + extensiones compiladas
#   vendor   -> builder: dependencias de PHP con Composer (--no-dev --optimize-autoloader)
#   assets   -> builder: compila CSS/JS con Vite (Node solo existe en esta etapa)
#   dev      -> desarrollo local (compose.dev.yaml): código montado y Composer
#   runtime  -> imagen final de la API/worker/scheduler: código + vendor, usuario appuser
#   web      -> Nginx sin root: único punto de entrada HTTP, sirve public/ y pasa PHP a FPM
#
# Las etapas vendor y assets se descartan: las imágenes finales no llevan Composer, Node,
# compiladores, git, tests ni dependencias de desarrollo.

# ---------- 1. base: PHP-FPM + extensiones ----------
FROM php:8.4-fpm-alpine AS base

# install-php-extensions instala las librerías necesarias, compila cada extensión y
# después borra los compiladores que usó (no quedan en la imagen).
#   pdo_pgsql: PostgreSQL · redis: cola y caché · intl/bcmath: formatos y dinero
#   zip: Composer · opcache: rendimiento · pcntl: el worker termina los jobs con gracia
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql redis intl bcmath zip opcache pcntl \
    && rm /usr/local/bin/install-php-extensions \
    # Usuario y grupo del sistema, sin contraseña ni shell de inicio de sesión.
    && addgroup -S appgroup \
    && adduser -S -D -H -G appgroup -s /sbin/nologin appuser

WORKDIR /app

# ---------- 2. vendor: dependencias de PHP (builder) ----------
FROM composer:2 AS vendor
WORKDIR /app

# Primero solo composer.json/lock: si no cambian, Docker reutiliza esta capa en cada build.
COPY src/composer.json src/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress \
        --ignore-platform-reqs

COPY src/ ./
RUN composer dump-autoload --no-dev --optimize --no-scripts

# ---------- 3. assets: CSS y JS con Vite (builder) ----------
FROM node:22-alpine AS assets
WORKDIR /app

COPY src/package.json src/package-lock.json src/.npmrc ./
RUN npm ci --no-audit --no-fund

COPY src/ ./
# app.js importa Livewire desde vendor/ y Tailwind lee vistas de vendor/.
COPY --from=vendor /app/vendor ./vendor
RUN npm run build

# ---------- 4. dev: desarrollo local con recarga en vivo ----------
FROM base AS dev

RUN apk add --no-cache git unzip \
    && { echo 'opcache.validate_timestamps=1'; echo 'opcache.revalidate_freq=0'; } > "$PHP_INI_DIR/conf.d/zz-dev.ini" \
    # Los procesos PHP que atienden requests usan appuser (igual que en producción).
    && printf '[www]\nuser = appuser\ngroup = appgroup\n' > /usr/local/etc/php-fpm.d/zz-dev.conf
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/app/entrypoint.sh /usr/local/bin/entrypoint
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint && chmod 755 /usr/local/bin/entrypoint

EXPOSE 9000
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]

# ---------- 5. runtime: API Laravel, worker y scheduler ----------
FROM base AS runtime

ENV APP_ENV=production \
    APP_DEBUG=false

# Configuración de PHP para producción (php.ini-production trae display_errors=Off).
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && { \
        echo 'opcache.enable=1'; \
        echo 'opcache.enable_cli=1'; \
        echo 'opcache.validate_timestamps=0'; \
        echo 'opcache.memory_consumption=128'; \
        echo 'expose_php=Off'; \
        echo 'upload_max_filesize=4M'; \
        echo 'post_max_size=8M'; \
    } > "$PHP_INI_DIR/conf.d/zz-produccion.ini" \
    # Herramientas que solo sirven para depurar o compilar: fuera de producción.
    && rm -f /usr/local/bin/phpdbg /usr/local/bin/php-cgi /usr/local/bin/docker-php-source \
    && rm -rf /usr/local/include /usr/src/*

# Código y artefactos de las etapas anteriores. Los archivos quedan de root y solo de
# lectura para appuser: un atacante dentro del contenedor no puede modificar el código.
COPY src/ ./
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build
COPY docker/app/entrypoint.sh /usr/local/bin/entrypoint

# - package:discover registra los paquetes (se omitió en la etapa vendor con --no-scripts).
# - Permisos mínimos: appuser solo puede escribir en storage/ y bootstrap/cache/.
RUN php artisan package:discover --ansi \
    && mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R appuser:appgroup storage bootstrap/cache \
    && chmod -R u=rwX,g=rX,o= storage bootstrap/cache \
    && sed -i 's/\r$//' /usr/local/bin/entrypoint \
    && chmod 755 /usr/local/bin/entrypoint

USER appuser

# PHP-FPM escucha en el 9000, solo dentro de la red privada (lo usa Nginx).
EXPOSE 9000
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]

# ---------- 6. web: Nginx sin root (punto de entrada HTTP) ----------
# Imagen oficial "unprivileged": corre como el usuario nginx (uid 101) y escucha en el 8080.
FROM nginxinc/nginx-unprivileged:1.31-alpine AS web

# Reducción de superficie de ataque (resultado del escaneo con docker scout):
# - apk upgrade: parches de seguridad de Alpine publicados después de la imagen base
#   (openssl, zlib, musl, busybox...).
# - Fuera curl y los módulos opcionales de Nginx (geoip, image-filter, njs, xslt): este
#   servidor no los carga y arrastraban la mayoría de las vulnerabilidades críticas.
#   El healthcheck usa wget de busybox, no curl.
# Se hace como root y se vuelve al usuario sin privilegios de la imagen (nginx, uid 101).
USER root
RUN apk upgrade --no-cache \
    && apk del --no-cache curl nginx-module-geoip nginx-module-image-filter nginx-module-njs nginx-module-xslt \
    && rm -rf /var/cache/apk/*
USER 101

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
# Solo archivos públicos (CSS/JS compilados, favicon, robots). Nada de PHP ni secretos.
COPY --chown=root:root src/public /app/public
COPY --chown=root:root --from=assets /app/public/build /app/public/build

EXPOSE 8080
