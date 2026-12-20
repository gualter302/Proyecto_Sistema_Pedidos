# Redis 7 con menos superficie de ataque (resultado del escaneo con docker scout).
FROM redis:7.4.12-alpine

# - apk upgrade: parches de Alpine publicados después de la imagen base (zlib, openssl...).
# - gosu: el entrypoint oficial solo lo usa para bajar de root a redis; compose.yaml ya
#   arranca el contenedor como "redis", así que no se usa.
RUN apk upgrade --no-cache \
    && rm -f /usr/local/bin/gosu /usr/local/bin/su-exec \
    && rm -rf /var/cache/apk/*

USER redis
