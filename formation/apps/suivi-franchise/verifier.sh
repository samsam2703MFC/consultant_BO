#!/usr/bin/env bash
# Refuse un commit dont le construit ne correspond pas aux sources.
set -euo pipefail
cd "$(dirname "$0")"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
./construire.sh "$TMP" >/dev/null
RACINE=../../public/suivi-franchise
rc=0
for d in app formation apps-assets; do
  diff -r "$TMP/$d" "$RACINE/$d" || rc=1
done
if [ "$rc" = 0 ]; then echo "construit conforme aux sources"; else echo "construit PÉRIMÉ : lancer ./construire.sh" >&2; fi
exit $rc
