#!/usr/bin/env bash
#
# Appelé toutes les 5 minutes par /etc/cron.d/cockpit-rapports (posé par shared/bin/deploy.sh) : les passes du suivi franchisé
# (rappels du countdown, renouvellements — formation/src/suivi_franchise/routes.php, POST …/integration/passe). La route ne fait
# rien tant que sf.actif n'est pas à 1. Le jeton de service (erp_jeton_service, table erp_cles) est lu EN BASE au moment de
# l'appel — rien de secret dans le crontab ni ici.
set -euo pipefail
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ALIAS_PATH="${ALIAS_PATH:-/consulant_bo}"
JETON="$(php -r '
  require $argv[1] . "/Db.php"; require $argv[1] . "/erp_cles.php";
  echo trim(erpCle("erp_jeton_service"));
' "$DIR/../shared/src" 2>/dev/null || true)"
if [[ -z "$JETON" ]]; then
  # Sans jeton de service lisible (base injoignable, clé absente) : rien ne passe — dit une fois par appel au journal système.
  logger -t suivi-franchise "jeton de service (erp_jeton_service) introuvable : passe du suivi franchisé non lancée" 2>/dev/null || true
  exit 0
fi
curl -fsS -m 120 -X POST -H "X-Service-Token: ${JETON}" -H "Content-Type: application/json" -d '{}' "http://127.0.0.1${ALIAS_PATH}/api/cockpit/formation/suivi-franchise/integration/passe" >/dev/null
