#!/usr/bin/env bash
# Prueba que un respaldo bajado se restaura (docs/respaldos.md): carga el
# volcado en un MySQL 8.0 desechable, con otra zona horaria a propósito, y
# corre backup:verify contra esa base y las fotos bajadas. No toca tu base
# de desarrollo. Necesita Docker y la imagen de la app (docker compose build).
#
#   scripts/backup/restore-test.sh                          el más nuevo de BACKUP_DIR
#   scripts/backup/restore-test.sh ~/Respaldos/taller/db/taller-….json
set -euo pipefail

cd "$(dirname "$0")/../.."

if [[ -f .env.deploy ]]; then
    # shellcheck source=/dev/null
    source .env.deploy
fi

backup_dir="${BACKUP_DIR:-$HOME/Respaldos/taller}"
manifest="${1:-$(find "$backup_dir/db" -name 'taller-*.json' 2>/dev/null | sort | tail -n 1)}"

if [[ -z "$manifest" || ! -f "$manifest" ]]; then
    echo "No hay respaldo que probar: corre primero scripts/backup/pull.sh." >&2
    exit 1
fi

db_dir=$(cd "$(dirname "$manifest")" && pwd)
manifest="$db_dir/$(basename "$manifest")"
dump="${manifest%.json}.sql.gz"
# Las fotos van junto a db/: <BACKUP_DIR>/photos/…, como en storage/app/private.
photos_root=$(dirname "$db_dir")

expected=$(sed -n 's/.*"sha256": "\([0-9a-f]*\)".*/\1/p' "$manifest" | head -n 1)

if [[ ! -f "$dump" || "$(shasum -a 256 "$dump" | cut -d ' ' -f 1)" != "$expected" ]]; then
    echo "Falta el volcado de $(basename "$manifest") o no coincide con su sha256." >&2
    exit 1
fi

name="taller-restore-$$"
export MYSQL_ROOT_PASSWORD DB_PASSWORD
MYSQL_ROOT_PASSWORD=$(openssl rand -hex 16)
DB_PASSWORD=$MYSQL_ROOT_PASSWORD

cleanup() {
    docker rm -f "$name" >/dev/null 2>&1 || true
    docker network rm "$name" >/dev/null 2>&1 || true
}
trap cleanup EXIT

echo "→ MySQL 8.0 desechable"
docker network create "$name" >/dev/null
docker run -d --name "$name" --network "$name" -e MYSQL_ROOT_PASSWORD -e MYSQL_DATABASE=restore \
    mysql:8.0 --default-time-zone=-06:00 >/dev/null

for _ in $(seq 1 60); do
    if docker exec "$name" sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqladmin ping -h 127.0.0.1 -uroot --silent' >/dev/null 2>&1; then
        break
    fi
    sleep 2
done

echo "→ Restaurando $(basename "$dump")"
gunzip -c "$dump" | docker exec -i "$name" sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -h 127.0.0.1 -uroot restore'

echo "→ Comparando con el manifiesto y las fotos"
docker run --rm --network "$name" \
    -v "$PWD":/var/www/html \
    -v "$db_dir":/respaldo/db:ro \
    -v "$photos_root/photos":/respaldo/fotos/photos:ro \
    -e DB_CONNECTION=mysql -e DB_HOST="$name" -e DB_PORT=3306 -e DB_DATABASE=restore -e DB_USERNAME=root -e DB_PASSWORD \
    taller-app php artisan backup:verify "/respaldo/db/$(basename "$manifest")" --photos=/respaldo/fotos
