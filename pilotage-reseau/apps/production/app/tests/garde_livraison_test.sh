#!/usr/bin/env bash
# Garde de la livraison (deploy/server.sh, section 3) : exécute la section telle quelle sur des dossiers jetables.
#   bash tests/garde_livraison_test.sh      (à lancer depuis apps/production/app du dépôt)
set -uo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
[[ -f "$HERE/deploy/server.sh" ]] || { echo "garde_livraison_test: SKIPPED (deploy/ absent de cette copie)"; exit 0; }
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
ko=0; check() { if ! eval "$1"; then echo "FAIL $2"; ko=$((ko+1)); fi; }
mkdir -p "$T/src/app/App/Core" "$T/src/app/public" "$T/src/deploy" "$T/cible"
cp "$HERE/deploy/controle_serveur.php" "$HERE/deploy/ecarts_repris.txt" "$T/src/deploy/"
echo v1 > "$T/src/app/App/Core/a.php"; echo b > "$T/src/app/public/été ok.js"
{ echo 'set -euo pipefail; log(){ echo "$*"; }; warn(){ echo "WARN $*"; }; fail(){ echo "ARRET $*"; exit 1; }; chown(){ :; }; PHPBIN=php'
  sed -n '/^# --- 3\. Fichiers/,/^# --- 4\. /p' "$HERE/deploy/server.sh"; } > "$T/section3.sh"
livrer() { SRC="$T/src" ERP_TARGET="$T/cible" ERP_ECARTS_DIR="$T/ecarts" ERP_COMMIT=x bash "$T/section3.sh" 2>&1; }
mkdir -p "$T/src/app/App/Views"
out="$(livrer)"; check '[[ $? == 0 && -f "$T/cible/livraison.txt" && ! -f "$T/cible/livraison_en_cours.txt" ]]' "première installation : $out"
echo v2-plus > "$T/src/app/App/Core/a.php"
out="$(livrer)"; check '[[ $? == 0 && "$(cat "$T/cible/app/App/Core/a.php")" == v2-plus ]]' "livraison normale : $out"
echo journal > "$T/cible/app/App/Log/x.log"; echo j > "$T/cible/app/App/Log/sans_extension"; echo secret > "$T/cible/app/.env"
echo "serveur" > "$T/cible/app/App/Core/a.php"; echo neuf > "$T/cible/app/public/ajout serveur.php"; echo v3 > "$T/src/app/App/Core/a.php"
out="$(livrer)"; check '[[ $? == 1 && "$(cat "$T/cible/app/App/Core/a.php")" == serveur && -f "$T/cible/app/public/ajout serveur.php" ]]' "code changé sur le serveur : arrêt, rien d'écrasé : $out"
check '[[ "$out" == *"2 fichier(s)"* && "$out" != *".env"* && "$out" != *"x.log"* ]]' "deux écarts, ni .env ni journaux"
d="$(ls -d "$T"/ecarts/*)"; check '[[ "$(cat "$d/app/App/Core/a.php")" == serveur && -f "$d/app/public/ajout serveur.php" ]]' "copie gardée"
awk -F'\t' '{ print $2 "\t" $3 }' "$d/ecarts.txt" >> "$T/src/deploy/ecarts_repris.txt"
out="$(livrer)"; check '[[ $? == 0 && "$(cat "$T/cible/app/App/Core/a.php")" == v3 && ! -f "$T/cible/app/public/ajout serveur.php" ]]' "écarts repris dans le dépôt : livré : $out"
# Copie interrompue : un fichier déjà nouveau, l'état encore ancien.
echo v4-encore-plus > "$T/src/app/App/Core/a.php"; php "$T/src/deploy/controle_serveur.php" ecrire "$T/src/app" --etat "$T/cible/livraison_en_cours.txt" >/dev/null; cp "$T/src/app/App/Core/a.php" "$T/cible/app/App/Core/a.php"
out="$(livrer)"; check '[[ $? == 0 ]]' "reprise après une copie interrompue : $out"
echo "encore" > "$T/cible/app/App/Core/a.php"; sleep 1
out="$(ERP_ECRASER_ECARTS=1 livrer)"; check '[[ $? == 0 && "$(cat "$T/cible/app/App/Core/a.php")" == v4-encore-plus ]]' "écrasement demandé : $out"
rm "$T/cible/livraison.txt"
out="$(livrer)"; check '[[ $? == 1 && "$(cat "$T/cible/app/App/Core/a.php")" == v4-encore-plus ]]' "aucune empreinte : arrêt : $out"
[[ $ko == 0 ]] && echo "garde_livraison_test: OK" || { echo "garde_livraison_test: $ko FAIL"; exit 1; }
