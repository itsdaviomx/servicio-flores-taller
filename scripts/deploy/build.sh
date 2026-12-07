#!/usr/bin/env bash
# Arma en .deploy/release lo que se sube al hosting (docs/despliegue.md): un
# commit, vendor sin dependencias de desarrollo y el frontend compilado. No
# toca tu copia de trabajo ni tu vendor. Necesita el contenedor `app`
# corriendo (Composer con el PHP 8.5 de producción).
#
#   scripts/deploy/build.sh          el commit actual
#   scripts/deploy/build.sh v1.2.0   una etiqueta o commit (volver a una versión)
set -euo pipefail

cd "$(dirname "$0")/../.."

ref="${1:-HEAD}"

if [[ $# -eq 0 && -n "$(git status --porcelain)" ]]; then
    echo "Hay cambios sin commit y el release sale del commit actual: haz commit o guárdalos (git stash)." >&2
    exit 1
fi

release="$(date -u +%Y%m%d%H%M%S)-$(git rev-parse --short=7 "$ref^{}")"
work=.deploy/work
next=.deploy/next
out=.deploy/release

rm -rf "$work" "$next"
mkdir -p "$work" "$next"
git archive "$ref" | tar -x -C "$work"

echo "→ Dependencias de PHP, sin las de desarrollo"
docker compose exec -T -w "/var/www/html/$work" app \
    composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet

echo "→ Frontend"
ln -s "$PWD/node_modules" "$work/node_modules"
(cd "$work" && npm run build --silent >/dev/null)

# Solo lo que corre en el servidor. storage/ trae únicamente las carpetas
# vacías: la subida no toca la del servidor (fotos, logs, sesiones).
for path in app bootstrap config database lang public resources/views routes src storage vendor artisan composer.json; do
    mkdir -p "$next/$(dirname "$path")"
    cp -R "$work/$path" "$next/$path"
done
echo "$release" > "$next/RELEASE"
# Los ejecutables de Composer no se usan en el servidor y son enlaces.
rm -rf "$next/vendor/bin"

if [[ -n "$(find "$next" -type l)" ]]; then
    echo "El release tiene enlaces simbólicos y FTP no los sube:" >&2
    find "$next" -type l >&2
    exit 1
fi

# Lo que no cambió conserva la fecha del release anterior: así la subida
# (lftp --only-newer) manda solo lo nuevo.
docker compose exec -T app php scripts/deploy/keep-mtimes.php "$next" "$out"
rm -rf "$out" "$work"
mv "$next" "$out"

echo "Release $release listo en $out ($(find "$out" -type f | wc -l | tr -d ' ') archivos)."
