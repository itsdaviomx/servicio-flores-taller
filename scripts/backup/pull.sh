#!/usr/bin/env bash
# Baja del hosting a este equipo los respaldos de la base y las fotos
# (docs/respaldos.md), por FTP con TLS. Solo baja lo nuevo y nunca borra
# nada aquí: guarda también los volcados que el hosting ya rotó y las fotos
# que se eliminaron en la app. Un archivo que aquí difiere en tamaño o fecha
# (una bajada cortada, uno dañado) se vuelve a bajar.
#
# Lee .env.deploy: FTP_HOST, FTP_USER y FTP_DIR, como la subida, y
# BACKUP_DIR, la carpeta de los respaldos (por omisión ~/Respaldos/taller).
# La contraseña la pide lftp y no se guarda.
#
#   BACKUP_SOURCE=file:///ruta scripts/backup/pull.sh   ensayo desde una carpeta
set -euo pipefail

cd "$(dirname "$0")/../.."

if [[ -f .env.deploy ]]; then
    # shellcheck source=/dev/null
    source .env.deploy
fi

if ! command -v lftp >/dev/null; then
    echo "Falta lftp: brew install lftp" >&2
    exit 1
fi

dir="${FTP_DIR:-taller}"
backup_dir="${BACKUP_DIR:-$HOME/Respaldos/taller}"
source="${BACKUP_SOURCE:-}"

if [[ -z "$source" ]]; then
    : "${FTP_HOST:?Falta FTP_HOST en .env.deploy}" "${FTP_USER:?Falta FTP_USER en .env.deploy}"
    open_command="open -u $FTP_USER ftp://$FTP_HOST"
else
    open_command="open $source"
fi

# Van dentro de los comandos de lftp: nada de espacios ni comillas.
for value in "$dir" "${FTP_USER:-x}" "${FTP_HOST:-x}" "$source"; do
    if [[ ! "$value" =~ ^[A-Za-z0-9._@/:+-]*$ ]]; then
        echo "Valor no válido en .env.deploy o BACKUP_SOURCE: $value" >&2
        exit 1
    fi
done

if [[ "$backup_dir" == *'"'* ]]; then
    echo "BACKUP_DIR no puede llevar comillas." >&2
    exit 1
fi

mkdir -p "$backup_dir/db" "$backup_dir/photos"
mirror="mirror --no-perms --parallel=3 --verbose=1"

cat > "$backup_dir/.pull.lftp" <<EOF
set cmd:fail-exit yes
set ftp:ssl-force yes
set ftp:ssl-protect-data yes
set ssl:verify-certificate yes
set net:max-retries 3
set net:timeout 30
set xfer:make-backup no
$open_command
$mirror --exclude-glob *.tmp $dir/storage/app/backups "$backup_dir/db"
$mirror $dir/storage/app/private/photos "$backup_dir/photos"
EOF

echo "→ Bajando respaldos a $backup_dir"
# Desde la carpeta de respaldos, donde no hay una carpeta $dir: en el ensayo
# (file://) lftp confundiría la ruta remota con una local.
(cd "$backup_dir" && lftp -f .pull.lftp)
rm -f "$backup_dir/.pull.lftp"

latest=$(find "$backup_dir/db" -name 'taller-*.json' | sort | tail -n 1)

if [[ -z "$latest" ]]; then
    echo "El hosting todavía no tiene respaldos: revisa el cron de schedule:run." >&2
    exit 1
fi

dump="${latest%.json}.sql.gz"
expected=$(sed -n 's/.*"sha256": "\([0-9a-f]*\)".*/\1/p' "$latest" | head -n 1)
actual=$(shasum -a 256 "$dump" | cut -d ' ' -f 1)

if [[ "$expected" != "$actual" ]]; then
    echo "El volcado $(basename "$dump") no coincide con su manifiesto: bájalo otra vez." >&2
    exit 1
fi

echo "Respaldo más nuevo: $(basename "$latest" .json) (volcado íntegro), $(find "$backup_dir/photos" -type f | wc -l | tr -d ' ') archivos de fotos aquí."

# lftp conserva la fecha del hosting: más de 2 días es que el cron no corre.
if [[ -z "$(find "$latest" -mtime -2)" ]]; then
    echo "Ojo: el respaldo más nuevo tiene más de 2 días. Revisa el cron de schedule:run en cPanel." >&2
    exit 1
fi
