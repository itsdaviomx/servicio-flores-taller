#!/usr/bin/env bash
# Sube .deploy/release al hosting por FTP con TLS (docs/despliegue.md). El
# hosting no tiene SSH: la app queda en mantenimiento durante la subida y el
# cron de `deploy:finish` migra y la saca cuando ve el RELEASE nuevo, que se
# sube al final.
#
# Lee .env.deploy (fuera de Git; ver docs/despliegue.md):
#   FTP_HOST  servidor FTP con el nombre de su certificado (*.hostgator.mx)
#   FTP_USER  usuario de FTP; la contraseña la pide lftp y no se guarda
#   FTP_DIR   carpeta de la app desde el inicio del FTP (por omisión, taller)
#   APP_URL   https://… del subdominio, para comprobar al final
#
#   scripts/deploy/upload.sh --dry-run          qué subiría, sin tocar nada
#   DEPLOY_TARGET=file:///ruta scripts/deploy/upload.sh   ensayo en una carpeta
set -euo pipefail

cd "$(dirname "$0")/../.."

dry_run=false
if [[ "${1:-}" == "--dry-run" ]]; then
    dry_run=true
fi

if [[ -f .env.deploy ]]; then
    # shellcheck source=/dev/null
    source .env.deploy
fi

release_dir="$PWD/.deploy/release"

if [[ ! -f "$release_dir/RELEASE" ]]; then
    echo "No hay release armado: corre primero scripts/deploy/build.sh." >&2
    exit 1
fi

if ! command -v lftp >/dev/null; then
    echo "Falta lftp: brew install lftp" >&2
    exit 1
fi

release=$(cat "$release_dir/RELEASE")
dir="${FTP_DIR:-taller}"
target="${DEPLOY_TARGET:-}"

if [[ -z "$target" ]]; then
    : "${FTP_HOST:?Falta FTP_HOST en .env.deploy}" "${FTP_USER:?Falta FTP_USER en .env.deploy}"
    open_command="open -u $FTP_USER ftp://$FTP_HOST"
else
    open_command="open $target"
fi

# Van dentro de los comandos de lftp: nada de espacios ni comillas.
for value in "$dir" "${FTP_USER:-x}" "${FTP_HOST:-x}" "$target"; do
    if [[ ! "$value" =~ ^[A-Za-z0-9._@/:+-]*$ ]]; then
        echo "Valor no válido en .env.deploy o DEPLOY_TARGET: $value" >&2
        exit 1
    fi
done

# Mismo formato que `php artisan down`: responde 503 hasta `deploy:finish`.
printf '%s\n' '{"except":[],"redirect":null,"retry":60,"refresh":null,"secret":null,"status":503,"template":null}' > "$PWD/.deploy/down"

mirror="mirror --reverse --only-newer --no-perms --parallel=3 --verbose=1"
only_missing="mirror --reverse --only-missing --no-perms"
if $dry_run; then
    mirror="$mirror --dry-run"
    only_missing="$only_missing --dry-run"
fi

{
    echo "set cmd:fail-exit yes"
    echo "set ftp:ssl-force yes"
    echo "set ftp:ssl-protect-data yes"
    echo "set ssl:verify-certificate yes"
    echo "set net:max-retries 3"
    echo "set net:timeout 30"
    # Sin copias `archivo~fecha~` de lo que se reemplaza (quedarían en public/).
    echo "set xfer:make-backup no"
    echo "$open_command"

    if ! $dry_run; then
        echo "mkdir -p -f $dir/storage/framework"
    fi

    echo "cd $dir"

    if ! $dry_run; then
        # 1. Mantenimiento antes de cambiar el código.
        echo "put -O storage/framework \"$PWD/.deploy/down\""
    fi

    # 2. El código. Lo que ya no está en el release se borra del servidor.
    for folder in vendor app bootstrap config database lang resources routes src; do
        echo "$mirror --delete \"$release_dir/$folder\" $folder"
    done

    # Los assets anteriores se quedan: una pestaña abierta todavía los pide.
    # El .htaccess no va por fecha: se sube abajo, combinado.
    echo "$mirror --exclude-glob build/manifest.json --exclude-glob .htaccess \"$release_dir/public\" public"

    # public/.htaccess: el del release más los bloques que cPanel escribió en
    # el del servidor, como el handler de PHP 8.5 (scripts/deploy/htaccess.sh).
    # En la primera subida no existe y el `get` falla sin detener nada.
    echo "set cmd:fail-exit no"
    echo "get public/.htaccess -o \"$PWD/.deploy/htaccess.remote\""
    echo "set cmd:fail-exit yes"
    echo "!\"$PWD/scripts/deploy/htaccess.sh\" \"$release_dir/public/.htaccess\" \"$PWD/.deploy/htaccess.remote\" \"$PWD/.deploy/htaccess\""
    if ! $dry_run; then
        echo "put \"$PWD/.deploy/htaccess\" -o public/.htaccess"
    fi

    # Solo las carpetas que falten; nunca toca fotos, logs ni sesiones.
    echo "$only_missing \"$release_dir/storage\" storage"

    if ! $dry_run; then
        echo "put \"$release_dir/artisan\" -o artisan"
        echo "put \"$release_dir/composer.json\" -o composer.json"
        # 3. El manifest después de los assets: decide qué archivos pide la página.
        echo "put -O public/build \"$release_dir/public/build/manifest.json\""
        # 4. Al final: el cron lo ve, migra y quita el mantenimiento.
        echo "put \"$release_dir/RELEASE\" -o RELEASE"
    fi
} > .deploy/upload.lftp

if $dry_run; then
    echo "→ Ensayo: qué cambiaría $release en ${target:-ftp://${FTP_HOST:-}}/$dir"
else
    echo "→ Subiendo $release a ${target:-ftp://${FTP_HOST:-}}/$dir"
fi
# Lo de una subida anterior no cuenta: si htaccess.sh falla, el `put` de su
# salida (que no existe) detiene la subida.
rm -f .deploy/htaccess .deploy/htaccess.remote

# Desde .deploy, donde no hay carpetas con los nombres del servidor: en el
# ensayo (file://) lftp confundiría `vendor` del destino con el local.
(cd .deploy && lftp -f upload.lftp)

if $dry_run; then
    echo "Ensayo: no se subió nada."
    exit 0
fi

if [[ -z "${APP_URL:-}" ]]; then
    echo "Subido. Sin APP_URL no compruebo que el cron lo haya aplicado."
    exit 0
fi

expected=$(docker compose exec -T app php -r 'echo hash_file("xxh3", $argv[1]);' .deploy/release/public/build/manifest.json)
headers=.deploy/headers

echo "→ Esperando a que el cron lo aplique (hasta 3 minutos)…"
for _ in $(seq 1 36); do
    code=$(curl -sS -o /dev/null -D "$headers" -w '%{http_code}' -H 'Accept: application/json' "$APP_URL/api/v1/session" 2>/dev/null || true)

    case "$code" in
        503 | 000 | "")
            sleep 5
            ;;
        401 | 200)
            version=$(grep -i '^x-app-version:' "$headers" | awk '{print $2}' | tr -d '\r')
            if [[ "$version" == "$expected" ]]; then
                echo "Listo: $release está en línea."
                exit 0
            fi
            echo "Responde, pero con otro frontend ($version, se esperaba $expected): revisa que se haya subido public/build." >&2
            exit 1
            ;;
        *)
            echo "El servidor respondió $code: revisa storage/logs en el Administrador de archivos de cPanel." >&2
            exit 1
            ;;
    esac
done

echo "Sigue en mantenimiento después de 3 minutos. Revisa en el Administrador de archivos storage/app/deploy/failed y storage/logs, y que exista el cron de deploy:finish." >&2
exit 1
