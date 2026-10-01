#!/bin/sh
# La couche de traduction existe en trois copies (trois applications déployées
# séparément, même base). Elles doivent rester identiques.
set -e
cd "$(dirname "$0")/.."
src=app/crm/api/lib/traduction.php
for c in app/api/traduction.php app/franchise/api/traduction.php; do
  if ! cmp -s "$src" "$c"; then echo "DIVERGENCE : $c diffère de $src — recopiez-le." >&2; exit 1; fi
done
echo "traduction.php : 3 copies identiques."
