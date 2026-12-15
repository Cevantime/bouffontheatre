#!/usr/bin/env bash
# Essayer la diffusion d'un spectacle via Kota, entièrement en local, sans toucher à la base de développement ni à
# aucune vraie plateforme. Voir docs/kota-local.md.
#
#   scripts/kota-local.sh up       prépare (au besoin) puis démarre Kota (8001), son worker et le site (8002)
#   scripts/kota-local.sh down     arrête tout
#   scripts/kota-local.sh status   dit ce qui tourne
#   scripts/kota-local.sh reset    repart de zéro : nouvelle copie de la base du site, nouvelle base de Kota
set -euo pipefail

SITE_DIR="$(cd "$(dirname "$0")/.." && pwd)"
KOTA_DIR="${KOTA_DIR:-$HOME/Dev/Quotas}"
KOTA_PORT="${KOTA_PORT:-8001}"
SITE_PORT="${SITE_PORT:-8002}"
SITE_DB_SOURCE="${SITE_DB_SOURCE:-bouffontheatre}"
SITE_DB="${SITE_DB:-bouffontheatre_kota_local}"
MYSQL_ARGS="${KOTA_LOCAL_MYSQL_ARGS:--uroot}"
STATE="$SITE_DIR/var/kota-local"
KOTA_DB="${KOTA_DB:-kota_local}"

mkdir -p "$STATE"

secrets() {
  if [ ! -f "$STATE/secrets.env" ]; then
    printf 'TOKEN=%s\nWEBHOOK_SECRET=%s\n' "$(openssl rand -hex 32)" "$(openssl rand -hex 32)" > "$STATE/secrets.env"
  fi
  # shellcheck disable=SC1091
  . "$STATE/secrets.env"
}

site_env() {
  export APP_ENV=dev
  export DATABASE_URL="mysql://${MYSQL_USER:-root}:${MYSQL_PASSWORD:-}@127.0.0.1:3306/$SITE_DB?serverVersion=8&charset=utf8mb4"
  export KOTA_API_BASE_URL="http://127.0.0.1:$KOTA_PORT"
  export KOTA_API_TOKEN="$TOKEN"
  export KOTA_WEBHOOK_SECRET="$WEBHOOK_SECRET"
}

kota_env() {
  export APP_ENV=dev
  export DATABASE_URL="mysql://${MYSQL_USER:-root}:${MYSQL_PASSWORD:-}@127.0.0.1:3306/$KOTA_DB?serverVersion=8.4&charset=utf8mb4"
}

stop_pid() {
  local file="$STATE/$1.pid"
  if [ -f "$file" ]; then
    # Le serveur de PHP lance des workers : on les arrête avec lui.
    local child
    for child in $(pgrep -P "$(cat "$file")" 2>/dev/null || true); do kill "$child" 2>/dev/null || true; done
    kill "$(cat "$file")" 2>/dev/null || true
    rm -f "$file"
  fi
}

start_bg() { # name, directory, command...
  local name="$1" dir="$2"; shift 2
  stop_pid "$name"
  cd "$dir"
  PHP_CLI_SERVER_WORKERS=4 nohup "$@" < /dev/null > "$STATE/$name.log" 2>&1 &
  echo $! > "$STATE/$name.pid"
  cd "$SITE_DIR"
}

prepare_site_db() {
  if mysql $MYSQL_ARGS -e "USE \`$SITE_DB\`" 2>/dev/null; then
    return
  fi
  echo "→ Copie de la base « $SITE_DB_SOURCE » vers « $SITE_DB » (la base d'origine n'est pas modifiée)"
  mysql $MYSQL_ARGS -e "CREATE DATABASE \`$SITE_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
  if ! mysqldump $MYSQL_ARGS --no-tablespaces --single-transaction --set-gtid-purged=OFF "$SITE_DB_SOURCE" 2>/dev/null | mysql $MYSQL_ARGS "$SITE_DB"; then
    mysql $MYSQL_ARGS -e "DROP DATABASE \`$SITE_DB\`"
    echo "La copie de la base a échoué."; exit 1
  fi
}

prepare_site() {
  site_env
  (cd "$SITE_DIR" && php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration 2>&1 | grep -v Xdebug | tail -3)
  # Mot de passe connu pour se connecter à l'admin de la copie : admin@bouffon.com / sandbox
  local hash
  hash="$(cd "$SITE_DIR" && php bin/console security:hash-password sandbox 'App\Entity\User' --no-interaction 2>/dev/null | grep -o '\$2y[^ |]*\|\$argon[^ |]*' | head -1)"
  if [ -n "$hash" ]; then
    mysql $MYSQL_ARGS "$SITE_DB" -e "UPDATE user SET password='$hash' WHERE email='admin@bouffon.com'"
  fi
}

prepare_kota() {
  if ! mysql $MYSQL_ARGS -e "USE \`$KOTA_DB\`" 2>/dev/null; then
    echo "→ Création de la base de Kota « $KOTA_DB »"
    mysql $MYSQL_ARGS -e "CREATE DATABASE \`$KOTA_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
  fi
  kota_env
  (cd "$KOTA_DIR" && php bin/console doctrine:migrations:migrate --no-interaction 2>&1 | grep -v Xdebug | tail -2)
  (cd "$KOTA_DIR" && php bin/console app:dev:sandbox \
    --site-url="http://127.0.0.1:$SITE_PORT" --site-token="$TOKEN" --api-token="$TOKEN" --webhook-secret="$WEBHOOK_SECRET" 2>&1 | grep -v Xdebug | grep -v "^$")
}

up() {
  [ -d "$KOTA_DIR" ] || { echo "Kota est introuvable dans $KOTA_DIR (variable KOTA_DIR)"; exit 1; }
  secrets
  prepare_site_db
  prepare_site
  prepare_kota

  kota_env
  start_bg kota-web "$KOTA_DIR" php -d variables_order=EGPCS -S "127.0.0.1:$KOTA_PORT" -t public public/index.php
  start_bg kota-worker "$KOTA_DIR" php bin/console messenger:consume async -vv
  site_env
  start_bg site-web "$SITE_DIR" php -d variables_order=EGPCS -S "127.0.0.1:$SITE_PORT" -t public public/index.php
  sleep 2
  status
  cat <<MSG

Site (copie locale)   http://127.0.0.1:$SITE_PORT/admin     admin@bouffon.com / sandbox
Kota (bac à sable)    http://127.0.0.1:$KOTA_PORT           admin@bouffon.local / sandbox
Journaux              $STATE/*.log
MSG
}

down() {
  for name in kota-web kota-worker site-web; do stop_pid "$name"; done
  echo "Arrêté."
}

status() {
  for name in kota-web kota-worker site-web; do
    if [ -f "$STATE/$name.pid" ] && kill -0 "$(cat "$STATE/$name.pid")" 2>/dev/null; then
      echo "✓ $name"
    else
      echo "✗ $name"
    fi
  done
}

reset() {
  down
  mysql $MYSQL_ARGS -e "DROP DATABASE IF EXISTS \`$SITE_DB\`"
  mysql $MYSQL_ARGS -e "DROP DATABASE IF EXISTS \`$KOTA_DB\`"
  rm -f "$KOTA_DIR"/var/demo-platform-*.json "$STATE/secrets.env"
  echo "Remis à zéro. Relancez : scripts/kota-local.sh up"
}

case "${1:-}" in
  up) up ;;
  down) down ;;
  status) status ;;
  reset) reset ;;
  *) sed -n '2,10p' "$0"; exit 1 ;;
esac
