#!/usr/bin/env bash
# Reconstruit les deux applications et range le résultat dans formation/public/suivi-franchise/
# (app/, formation/, apps-assets/ SEULEMENT : le reste du dossier est la page Suivi franchisé).
# Usage : ./construire.sh [dossier-de-sortie]   (défaut : ../../public/suivi-franchise)
set -euo pipefail
cd "$(dirname "$0")"
SORTIE="${1:-../../public/suivi-franchise}"
[ -d node_modules ] || npm ci
npx tsc -b
npx vite build --logLevel warn
mkdir -p "$SORTIE"
for d in app formation apps-assets; do
  rm -rf "$SORTIE/$d"
  cp -R "dist/$d" "$SORTIE/$d"
done
echo "construit dans $SORTIE : app/ formation/ apps-assets/"
