#!/usr/bin/env bash
# =====================================================================
# Prueba End-to-End del despliegue (Unidad 4, Fase 5).
#
#   bash scripts/e2e.sh            # en Linux/Mac o Git Bash de Windows
#
# Recorre el flujo completo contra los contenedores levantados con
# "docker compose up -d --build":
#   1. salud (/up)                      6. el worker genera el PDF (job en Redis)
#   2. login por token del cliente      7. el correo encolado aparece en el log
#   3. POST /api/pedidos (tenant)       8. puertos 5432/6379 cerrados desde el host
#   4. PUT /api/pedidos/{id}/estado     9. caída simulada del worker -> Docker lo reinicia
#   5. la cocina acepta y entrega      10. docker compose down + up -d
#                                      11. el pedido y el token siguen en PostgreSQL
#
# Requisitos: curl y docker compose. No usa jq.
# =====================================================================
set -u

BASE="${BASE:-http://pizzeria.localhost:8002}"
API="$BASE/api"
CLAVE="${CLAVE:-password}"
FALLOS=0

verde() { printf '\033[32m%s\033[0m\n' "$*"; }
rojo()  { printf '\033[31m%s\033[0m\n' "$*"; }
paso()  { printf '\n\033[1m== %s\033[0m\n' "$*"; }
ok()    { verde "  OK  $*"; }
falla() { rojo  "  FALLA  $*"; FALLOS=$((FALLOS + 1)); }

# Extrae un valor simple de un JSON sin jq: campo "clave":valor (primer resultado).
json() { sed -n "s/.*\"$1\":\"\{0,1\}\([^\",}]*\).*/\1/p" | head -1; }

login() {
    curl -s -X POST "$API/login" -H 'Accept: application/json' \
        -d "email=$1" -d "password=$CLAVE" -d 'dispositivo=e2e' | json token
}

esperar_salud() {
    for _ in $(seq 1 60); do
        [ "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/up")" = 200 ] && return 0
        sleep 3
    done
    return 1
}

paso "1. Salud del despliegue"
docker compose ps --format 'table {{.Service}}\t{{.Status}}\t{{.Ports}}'
if esperar_salud; then ok "GET /up -> 200 (Nginx, PHP-FPM, PostgreSQL y Redis responden)"; else falla "GET /up no responde"; exit 1; fi

paso "2. Autenticación por token (Sanctum) en el tenant pizzeria"
TOKEN_CLIENTE=$(login cliente@pizzeria.test)
TOKEN_COCINA=$(login cocina@pizzeria.test)
[ -n "$TOKEN_CLIENTE" ] && ok "token del cliente: ${TOKEN_CLIENTE:0:12}..." || falla "login del cliente"
[ -n "$TOKEN_COCINA" ] && ok "token de la cocina: ${TOKEN_COCINA:0:12}..." || falla "login de la cocina"
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' "http://cevicheria.localhost:8002/api/yo" \
    -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN_CLIENTE")
[ "$CODIGO" = 403 ] && ok "el mismo token en otro tenant (cevicheria) -> 403" || falla "token en otro tenant devolvió $CODIGO"

paso "3. POST /api/pedidos"
PRODUCTO=$(curl -s "$API/menu" -H 'Accept: application/json' | grep -o '"productos":\[{"id":[0-9]*' | head -1 | grep -o '[0-9]*$')
RESP=$(curl -s -X POST "$API/pedidos" -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Authorization: Bearer $TOKEN_CLIENTE" \
    -d "{\"tipo_entrega\":\"retiro\",\"notas\":\"Prueba E2E\",\"items\":[{\"producto_id\":$PRODUCTO,\"cantidad\":1}]}")
PEDIDO=$(echo "$RESP" | json id)
ESTADO=$(echo "$RESP" | json estado)
[ -n "$PEDIDO" ] && [ "$ESTADO" = pendiente_pago ] && ok "pedido #$PEDIDO creado, estado $ESTADO" || { falla "crear pedido: $RESP"; exit 1; }

cambiar() { # token accion [json extra]
    curl -s -X PUT "$API/pedidos/$PEDIDO/estado" -H 'Accept: application/json' -H 'Content-Type: application/json' \
        -H "Authorization: Bearer $1" -d "{\"accion\":\"$2\"${3:-}}" | json estado
}

paso "4. PUT /api/pedidos/$PEDIDO/estado (cliente paga)"
E=$(cambiar "$TOKEN_CLIENTE" pagar ',"metodo":"tarjeta"'); [ "$E" = pagado ] && ok "pagar -> $E" || falla "pagar -> $E"

paso "5. La cocina avanza el pedido"
E=$(cambiar "$TOKEN_COCINA" aceptar);  [ "$E" = en_preparacion ] && ok "aceptar -> $E" || falla "aceptar -> $E"
E=$(cambiar "$TOKEN_COCINA" listo);    [ "$E" = listo ] && ok "listo -> $E" || falla "listo -> $E"
E=$(cambiar "$TOKEN_COCINA" entregar); [ "$E" = entregado ] && ok "entregar -> $E" || falla "entregar -> $E"
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' -X PUT "$API/pedidos/$PEDIDO/estado" -H 'Accept: application/json' \
    -H 'Content-Type: application/json' -H "Authorization: Bearer $TOKEN_CLIENTE" -d '{"accion":"aceptar"}')
[ "$CODIGO" = 403 ] && ok "el cliente no puede aceptar pedidos -> 403" || falla "permiso: $CODIGO"

paso "6. Background Job: comprobante PDF generado por el worker"
for _ in $(seq 1 20); do
    CODIGO=$(curl -s -o /tmp/e2e-comprobante.pdf -w '%{http_code}' "$API/pedidos/$PEDIDO/comprobante" \
        -H "Authorization: Bearer $TOKEN_CLIENTE")
    [ "$CODIGO" = 200 ] && break
    sleep 1
done
if [ "$CODIGO" = 200 ] && head -c 4 /tmp/e2e-comprobante.pdf | grep -q '%PDF'; then
    ok "GET /api/pedidos/$PEDIDO/comprobante -> PDF de $(wc -c < /tmp/e2e-comprobante.pdf) bytes"
else
    falla "el comprobante no se generó (HTTP $CODIGO)"
fi
docker compose logs worker --since 5m 2>/dev/null | grep -E 'GenerarComprobantePedido|EstadoPedidoCambiado' | tail -4

paso "7. Correos encolados (MAIL_MAILER=log)"
if docker compose logs worker --since 5m 2>/dev/null | grep -q "Subject: Pedido #"; then
    ok "el worker envió los correos de cambio de estado:"
    docker compose logs worker --since 5m 2>/dev/null | grep "Subject: Pedido #" | tail -3
else
    falla "no se ven correos en el log del worker"
fi

paso "8. Puertos de PostgreSQL y Redis cerrados desde el host"
for PUERTO in 5432 6379 5435; do
    if (exec 3<>"/dev/tcp/127.0.0.1/$PUERTO") 2>/dev/null; then
        falla "localhost:$PUERTO acepta conexiones"
    else
        ok "localhost:$PUERTO rechaza la conexión"
    fi
done
docker compose exec -T app php -r 'echo "  desde app: db -> ".gethostbyname("db").", redis -> ".gethostbyname("redis").PHP_EOL;'


paso "9. Reinicio automático: se simula la caída del worker"
CONTENEDOR=$(docker compose ps -q worker)
ANTES=$(docker inspect -f '{{.RestartCount}}' "$CONTENEDOR")
docker compose exec -T worker sh -c 'kill -TERM 1'   # el proceso principal termina de golpe
for _ in $(seq 1 30); do
    [ "$(docker inspect -f '{{.RestartCount}}' "$CONTENEDOR")" -gt "$ANTES" ] && \
    [ "$(docker inspect -f '{{.State.Status}}' "$CONTENEDOR")" = running ] && break
    sleep 1
done
DESPUES=$(docker inspect -f '{{.RestartCount}}' "$CONTENEDOR")
[ "$DESPUES" -gt "$ANTES" ] && ok "Docker reinició el worker solo (reinicios: $ANTES -> $DESPUES, restart: unless-stopped)" \
    || falla "el worker no se reinició"
paso "10. docker compose down && docker compose up -d"
docker compose down
docker compose up -d
esperar_salud && ok "el despliegue volvió a estar sano" || falla "no volvió a levantar"

paso "11. Persistencia en PostgreSQL tras recrear los contenedores"
RESP=$(curl -s "$API/pedidos/$PEDIDO" -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN_CLIENTE")
E=$(echo "$RESP" | json estado)
[ "$E" = entregado ] && ok "pedido #$PEDIDO sigue guardado (estado $E) y el token sigue válido" || falla "pedido tras recrear: $RESP"
CODIGO=$(curl -s -o /dev/null -w '%{http_code}' "$API/pedidos/$PEDIDO/comprobante" -H "Authorization: Bearer $TOKEN_CLIENTE")
[ "$CODIGO" = 200 ] && ok "el PDF sigue en el volumen storage" || falla "PDF tras recrear: $CODIGO"

echo
if [ "$FALLOS" -eq 0 ]; then verde "RESULTADO: todas las verificaciones pasaron"; else rojo "RESULTADO: $FALLOS verificaciones fallaron"; fi
exit "$FALLOS"
