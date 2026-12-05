#!/usr/bin/env bash
#
# Appelé le lundi à 06:40 par /etc/cron.d/cockpit-rapports (posé par
# bin/deploy.sh) : relit les fiches Google et les rangs de recherche de tous
# les magasins, pour que l'audit de visibilité lise des données fraîches. Le
# jeton (visibiliteJeton) est lu EN BASE au moment de l'appel — rien de secret
# dans le crontab ni ici. Un passage encore en cours : le suivant ne démarre
# pas par-dessus.
set -euo pipefail
exec 9>"${TMPDIR:-/tmp}/cockpit-visibilite.lock"
flock -n 9 || exit 0
DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ALIAS_PATH="${ALIAS_PATH:-/consulant_bo}"
JETON="$(php -r '
  $cfg = require $argv[1]; $db = $cfg["db"];
  $pdo = new PDO("mysql:host=" . $db["host"] . ";port=" . $db["port"] . ";dbname=" . $db["name"] . ";charset=utf8mb4",
      $db["user"], $db["password"], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
  $v = $pdo->query("SELECT value FROM ceo_app_setting WHERE `key` = \x27visibiliteJeton\x27")->fetchColumn();
  echo is_string($v) ? (string) json_decode($v, true) : "";
' "$DIR/../shared/config/config.php" 2>/dev/null || true)"
# Jeton pas encore semé (il naît à la première lecture de /visibilite).
[[ -n "$JETON" ]] || exit 0
curl -fsS -m 300 "http://127.0.0.1${ALIAS_PATH}/api/cockpit/visibilite/cron?jeton=${JETON}" >/dev/null
