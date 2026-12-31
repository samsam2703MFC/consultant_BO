#!/usr/bin/env bash
# Livraison et migrations (deploy/server.sh, sections 2b et 3) sur des dossiers et une base jetables : une migration qui échoue
# laisse l'ancien code en place, les reprises ne chassent pas la sauvegarde d'avant le premier échec, le motif est écrit
# pour « Dzisiaj ».
#   bash tests/livraison_migration_test.sh      (à lancer depuis apps/production/app du dépôt ; ERP_VENDOR = vendor/ à utiliser)
# Base : erp_livraison_migration_test, recréée puis supprimée (root par socket).
set -uo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
VENDOR="${ERP_VENDOR:-$HERE/app/public/vendor}"
[[ -f "$HERE/deploy/server.sh" && -f "$VENDOR/autoload.php" && -d "$HERE/app/Bin" ]] || { echo "livraison_migration_test: SKIPPED (deploy/ ou vendor/ absent de cette copie)"; exit 0; }
mysql -e 'SELECT 1' >/dev/null 2>&1 || { echo "livraison_migration_test: SKIPPED (MySQL root par socket)"; exit 0; }
DB=erp_livraison_migration_test
T="$(mktemp -d)"; trap 'rm -rf "$T"; mysql -e "DROP DATABASE IF EXISTS $DB"' EXIT
ko=0; check() { if ! eval "$1"; then echo "FAIL $2"; ko=$((ko+1)); fi; }
mysql -e "DROP DATABASE IF EXISTS $DB; CREATE DATABASE $DB CHARACTER SET utf8mb4; CREATE TABLE $DB.commande (id INT); INSERT INTO $DB.commande VALUES (1)"

S="$T/src/app"; C="$T/cible/app"
mkdir -p "$S/Bin" "$S/App/Views" "$S/public" "$S/migrations/tfb" "$T/src/deploy" "$C" "$T/import"
cp "$HERE/app/Bin/tfb_migrate.php" "$S/Bin/"
cp -r "$HERE/app/App/Core" "$HERE/app/App/Exceptions" "$S/App/"; mkdir -p "$S/App/Services/Workshop"; cp -r "$HERE/app/App/Services/Workshop/Migration" "$S/App/Services/Workshop/"
cp -al "$VENDOR" "$S/public/vendor" 2>/dev/null || cp -r "$VENDOR" "$S/public/vendor"
cp "$HERE/deploy/controle_serveur.php" "$HERE/deploy/ecarts_repris.txt" "$T/src/deploy/"
echo v1 > "$S/App/version.txt"; echo 'CREATE TABLE IF NOT EXISTS n_a (id INT);' > "$S/migrations/tfb/001_a.sql"

# Le script réel : outils (fail, motif d'échec), puis 2b et 3 ; ni PHP d'Apache, ni cron, ni Apache.
{ sed -n '/^log()  {/,/^trap fin_livraison EXIT/p' "$HERE/deploy/server.sh"
  sed -n '/^# --- 2b\. /,/^# --- 4\. /p' "$HERE/deploy/server.sh"; } > "$T/livraison.sh"
livrer() { env SRC="$T/src" ERP_TARGET="$T/cible" ERP_ECARTS_DIR="$T/ecarts" ERP_COMMIT=abc12345 ERP_IMPORT_DIR="$T/import" ERP_DB_NAME="$DB" COHAB="" \
  ENV_FILE="$C/.env" PHPBIN=php bash -c 'set -euo pipefail; chown(){ :; }; . "$1"' _ "$T/livraison.sh" 2>&1; }
sauv() { ls -1 "$T"/import/sauvegardes/*.sql.gz 2>/dev/null | wc -l; }
table() { mysql -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB' AND table_name='$1'"; }

out="$(livrer)"; rc=$?
check '[[ $rc == 0 && "$(cat "$C/App/version.txt")" == v1 && "$(table n_a)" == 0 ]]' "première installation (sans .env) : code copié, migrations laissées à la section 5b : $out"
printf 'DB_HOST="localhost;unix_socket=%s"\nDB_NAME=%s\nDB_USER=root\nDB_PASS=\n' "$(mysql -N -e 'SELECT @@socket')" "$DB" > "$C/.env"
date > "$T/import/IMPORT_OK"

echo v2 > "$S/App/version.txt"
out="$(livrer)"; rc=$?
check '[[ $rc == 0 && "$(cat "$C/App/version.txt")" == v2 && "$(table n_a)" == 1 && "$(sauv)" == 1 ]]' "mise à jour : sauvegarde, migration, puis code : $out"
check '[[ ! -f "$T/cible/livraison_echec.txt" ]]' "livraison réussie : pas de motif d'échec"

sleep 1 # rsync compare taille et date (à la seconde) : v2 et v3 ont la même taille
echo v3 > "$S/App/version.txt"
echo 'CREATE TABLE IF NOT EXISTS n_b (id INT);' > "$S/migrations/tfb/002_b.sql"
printf 'CREATE TABLE IF NOT EXISTS n_c (id INT);\nALTER TABLE table_absente ADD x INT;\n' > "$S/migrations/tfb/003_c.sql"
sleep 1; out="$(livrer)"; rc=$?
check '[[ $rc == 1 && "$(cat "$C/App/version.txt")" == v2 && ! -f "$C/migrations/tfb/003_c.sql" ]]' "migration en échec : l'ancien code reste en place : $out"
check '[[ "$out" == *"la version précédente reste en service"* && "$out" == *"003_c"* ]]' "message clair dans le journal"
check '[[ "$(sed -n 2p "$T/cible/livraison_echec.txt")" == abc12345 && "$(sed -n 3p "$T/cible/livraison_echec.txt")" == *"migration"* ]]' "motif gardé pour Dzisiaj"
premiere="$(ls -1t "$T"/import/sauvegardes/*.sql.gz | head -1)"
check '[[ "$(sauv)" == 2 && "$(zcat "$premiere" | grep -c "n_b")" == 0 ]]' "sauvegarde prise avant le premier échec"
for i in 1 2 3; do out="$(livrer)"; done
check '[[ "$(sauv)" == 2 && "$out" == *"sauvegarde déjà faite"* ]]' "reprises du même lot : aucune nouvelle sauvegarde : $out"
# Un jour de plus à chaque fois : une sauvegarde par jour, jamais aucune effacée.
for i in 1 2 3 4 5 6; do touch -d "$((10 - i)) days ago" "$T"/import/sauvegardes/*.sql.gz; sleep 1; out="$(livrer)"; done
check '[[ -f "$premiere" && "$(sauv)" == 8 ]]' "échecs répétés sur plusieurs jours : rien n'est effacé ($(sauv))"

touch -d "30 days ago" "$premiere"
echo 'CREATE TABLE IF NOT EXISTS n_c (id INT);' > "$S/migrations/tfb/003_c.sql"
sleep 1; out="$(livrer)"; rc=$?
check '[[ $rc == 0 && "$(cat "$C/App/version.txt")" == v3 && "$(table n_c)" == 1 ]]' "migration corrigée : livrée : $out"
check '[[ -f "$premiere" && "$(sauv)" == 6 && ! -f "$T/import/sauvegardes/.lot_en_echec" && ! -f "$T/cible/livraison_echec.txt" ]]' "après le succès : 5 dernières + celle d'avant le premier échec ($(sauv))"

# Base injoignable : rien n'est touché.
echo v4 > "$S/App/version.txt"; sed -i 's/^DB_USER=.*/DB_USER=compte_absent/' "$C/.env"
out="$(livrer)"; rc=$?
check '[[ $rc == 1 && "$(cat "$C/App/version.txt")" == v3 && "$out" == *"base et code inchangés"* ]]' "base injoignable : arrêt avant toute copie : $out"
[[ $ko == 0 ]] && echo "livraison_migration_test: OK" || { echo "livraison_migration_test: $ko FAIL"; exit 1; }
