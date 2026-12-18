#!/bin/sh
# Arranque de los contenedores app, worker y scheduler (misma imagen, distinto comando).
#
# CONTAINER_ROLE=app       -> migra (y siembra los datos de prueba si SEED_ON_START=true)
# CONTAINER_ROLE=worker    -> solo procesa la cola
# CONTAINER_ROLE=scheduler -> solo ejecuta las tareas programadas
set -e

cd /app

# APP_KEY: lo ideal es definirla en .env. Si viene vacía (despliegue limpio con solo
# "cp .env.example .env"), se genera UNA vez y se guarda en el volumen "storage", que
# comparten app, worker y scheduler; así las tres usan la misma clave y sobrevive a
# docker compose down / up.
if [ -z "$APP_KEY" ]; then
    KEY_FILE=/app/storage/app/.app_key
    if [ ! -s "$KEY_FILE" ]; then
        if [ "${CONTAINER_ROLE:-app}" = "app" ]; then
            php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$KEY_FILE"
            chmod 600 "$KEY_FILE"
            echo "[entrypoint] APP_KEY generada y guardada en el volumen storage."
        else
            echo "[entrypoint] Esperando la APP_KEY que genera el contenedor app..."
            i=0
            while [ ! -s "$KEY_FILE" ] && [ $i -lt 60 ]; do sleep 1; i=$((i + 1)); done
        fi
    fi
    APP_KEY="$(cat "$KEY_FILE")"
    export APP_KEY
fi

if [ "$APP_ENV" = "production" ]; then
    # Cachea configuración, rutas y vistas: arranque y respuestas más rápidas.
    php artisan config:cache --quiet
    php artisan route:cache --quiet
    php artisan view:cache --quiet
else
    php artisan optimize:clear --quiet || true
fi

if [ "${CONTAINER_ROLE:-app}" = "app" ]; then
    php artisan migrate --force
    if [ "${SEED_ON_START:-false}" = "true" ]; then
        # El seeder es idempotente: si los restaurantes ya tienen datos, no duplica nada.
        php artisan db:seed --force
    fi
fi

exec "$@"
