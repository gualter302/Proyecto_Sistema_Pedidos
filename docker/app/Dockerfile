# Imagen base: PHP 8.4 en modo consola sobre Alpine Linux (liviana).
# Usamos "cli" porque servimos la app con `php artisan serve` (no necesitamos Apache/Nginx en desarrollo).
FROM php:8.4-cli-alpine

# Librerías del sistema + extensiones de PHP que Laravel necesita:
#  - pdo / pdo_pgsql : conectarse a PostgreSQL
#  - intl            : formato de números, monedas y fechas
#  - zip             : Composer descomprime paquetes
#  - opcache         : cachea el código PHP compilado (más rápido)
#  - bcmath          : cálculos decimales exactos (útil para dinero)
RUN apk add --no-cache \
        git \
        unzip \
        libpq-dev \
        icu-dev \
        libzip-dev \
        oniguruma-dev \
    && docker-php-ext-install pdo pdo_pgsql intl zip opcache bcmath

# Opcache revalida los archivos en cada request para que los cambios se vean al instante.
RUN { \
        echo 'opcache.enable=1'; \
        echo 'opcache.validate_timestamps=1'; \
        echo 'opcache.revalidate_freq=0'; \
        echo 'opcache.memory_consumption=256'; \
    } > /usr/local/etc/php/conf.d/opcache.ini

# Node y npm para compilar el CSS/JS con Vite.
RUN apk add --no-cache nodejs npm

# Composer (gestor de paquetes de PHP) copiado desde su imagen oficial.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

EXPOSE 8000
