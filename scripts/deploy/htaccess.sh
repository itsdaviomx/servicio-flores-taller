#!/usr/bin/env bash
# Arma el public/.htaccess que sube upload.sh: el del release más los bloques
# que cPanel escribe en el del servidor. El Administrador MultiPHP pone ahí el
# handler que elige la versión de PHP del subdominio (y el Editor INI, sus
# directivas); si se reemplazara con el del repo, la app caería a la versión
# de PHP de la cuenta. cPanel los marca con `BEGIN/END cPanel-generated`.
#
#   scripts/deploy/htaccess.sh <del release> <del servidor> <salida>
#
# El del servidor puede no existir (primera subida). La salida solo se escribe
# si todo sale bien: upload.sh la borra antes, así que si esto falla, su `put`
# también y la subida se detiene.
set -euo pipefail

if [[ $# -ne 3 ]]; then
    echo "Uso: $0 <htaccess del release> <htaccess del servidor> <salida>" >&2
    exit 1
fi

ours=$1
remote=$2
out=$3
blocks=""

if [[ -f "$remote" ]]; then
    blocks=$(awk '/BEGIN cPanel-generated/ { keep = 1 } keep { print } /END cPanel-generated/ { keep = 0 }' "$remote")
fi

tmp="$out.tmp"
cp "$ours" "$tmp"

if [[ -n "$blocks" ]]; then
    printf '\n%s\n' "$blocks" >> "$tmp"
fi

mv "$tmp" "$out"

found=$(grep -c 'BEGIN cPanel-generated' <<< "$blocks" || true)
if [[ "$found" -gt 0 ]]; then
    echo "→ public/.htaccess: el del release + $found bloque(s) de cPanel del servidor"
else
    echo "→ public/.htaccess: el del release (el servidor no tiene bloques de cPanel)"
fi

if [[ -f "$remote" ]] && cmp -s "$remote" "$out"; then
    echo "  Sin cambios respecto al del servidor."
fi
