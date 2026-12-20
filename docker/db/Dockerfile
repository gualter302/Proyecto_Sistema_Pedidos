# PostgreSQL 16 con menos superficie de ataque (resultado del escaneo con docker scout).
# Versión exacta: los datos del volumen pgdata pertenecen a PostgreSQL 16.

# ---------- 1. limpieza sobre la imagen oficial ----------
FROM postgres:16.16-alpine AS limpia

# - apk upgrade: parches de Alpine publicados después de la imagen base (openssl, krb5...).
# - gosu / su-exec: el entrypoint oficial solo los usa para bajar de root a postgres.
#   compose.yaml ya arranca el contenedor como "postgres", así que no se usan. gosu está
#   escrito en Go y traía las 4 vulnerabilidades críticas y 33 altas de la imagen.
RUN apk upgrade --no-cache \
    && rm -f /usr/local/bin/gosu /usr/local/bin/su-exec \
    && rm -rf /var/cache/apk/*

# ---------- 2. imagen final aplanada ----------
# Borrar un archivo en una capa nueva no lo saca de la imagen: sigue en la capa de abajo.
# Copiar el resultado sobre "scratch" deja una sola capa sin gosu. Se repite la
# configuración de la imagen oficial (variables, entrypoint, señal de parada...).
FROM scratch
COPY --from=limpia / /

ENV PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin \
    LANG=en_US.utf8 \
    PG_MAJOR=16 \
    PG_VERSION=16.16 \
    PGDATA=/var/lib/postgresql/data

VOLUME /var/lib/postgresql/data
STOPSIGNAL SIGINT
EXPOSE 5432
USER postgres
ENTRYPOINT ["docker-entrypoint.sh"]
CMD ["postgres"]
