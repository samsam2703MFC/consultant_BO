#!/usr/bin/env bash
#
# Installe / met à jour l'ERP sur le serveur du cockpit, servi sous /production.
# Lancé EN ROOT par .github/workflows/deploy.yml, depuis la copie du dépôt
# transférée sur le serveur :   bash apps/production/deploy/server.sh
#
# - code : $ERP_TARGET/app ; seul app/public est exposé (Alias Apache)
# - base : $ERP_DB_NAME (« erp »), utilisateur dédié ; mot de passe généré au premier
#   passage et gardé dans $ERP_TARGET/app/.env (hors Git)
# - données : au premier passage seulement (base vide), import du dump déposé
#   dans $ERP_IMPORT_DIR (.zip, .sql ou .sql.gz). La copie est ensuite coupée
#   de l'extérieur (SMTP, KSeF, boutiques des franchisés) et ses comptes
#   reçoivent des mots de passe aléatoires, écrits dans un fichier root-only
#   du serveur — jamais dans les logs (le dépôt est public).
# - transfert : faute d'accès direct au serveur, le dump peut arriver par le
#   dépôt, CHIFFRÉ pour la clé publique de ce serveur (deploy/incoming/). La
#   clé privée reste dans $ERP_IMPORT_DIR et est détruite après l'import.
set -euo pipefail

ERP_TARGET="${ERP_TARGET:-/var/www/production}"
ERP_ALIAS="${ERP_ALIAS:-/production}"
ERP_URL="${ERP_URL:-http://185.180.206.46${ERP_ALIAS}}"
# Une seule base, « erp » (tables d'origine de l'ERP + tables n_* ajoutées) ; l'ancienne base
# erp_production des premiers passages y est déplacée (section 5). Le compte MySQL garde son nom.
ERP_DB_NAME="${ERP_DB_NAME:-erp}"
ERP_OLD_DB_NAME="${ERP_OLD_DB_NAME:-erp_production}"
ERP_DB_USER="${ERP_DB_USER:-erp_production}"
ERP_IMPORT_DIR="${ERP_IMPORT_DIR:-/root/erp_import}"
# Serveur de test : compte ouvert par un bouton « Entrer », sans mot de passe ERP.
# Accepté seulement derrière le mot de passe navigateur (deploy/acces_test.htpasswd), ou en bac à sable
# ouvert déclaré explicitement (ERP_SANDBOX_OUVERT=1 : sans mot de passe navigateur).
ERP_ENTREE_LIBRE="${ERP_ENTREE_LIBRE:-}"
ERP_SANDBOX_OUVERT="${ERP_SANDBOX_OUVERT:-}"
# [295] Mode cohabitation (serveur local de l'atelier) : cette version tourne sur la base de l'ERP d'origine, qui reste
# en service. ERP_COHABITATION=1 + ERP_DB_NAME = la base de l'ERP d'origine : aucun import, aucune donnée coupée ou
# remplacée, mots de passe inchangés, migrations qui touchent les tables d'origine laissées pour la bascule
# (app/migrations/cohabitation_skip.txt), envois automatiques coupés à l'installation (Ustawienia › Parametry).
COHAB="${ERP_COHABITATION:-}"
if [[ "$COHAB" == "1" ]]; then
  [[ -n "${ERP_DB_NAME:-}" ]] || { printf '::error title=ERP::%s\n' "Cohabitation : ERP_DB_NAME (base de l'ERP d'origine) obligatoire."; exit 1; }
  ERP_OLD_DB_NAME="$ERP_DB_NAME"
  # Compte MySQL propre à cette version : celui de l'ERP d'origine n'est jamais modifié (ALTER USER plus bas).
  ERP_DB_USER="${ERP_COHAB_DB_USER:-erp_v2}"
fi
HTPASSWD_SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/acces_test.htpasswd"
HTPASSWD="/etc/apache2/production-erp.htpasswd"
APACHE_CONF="/etc/apache2/conf-available/production-erp.conf"

SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ENV_FILE="$ERP_TARGET/app/.env"

log()  { printf '\033[1;34m[erp]\033[0m %s\n' "$*"; }
warn() { printf '::warning title=ERP::%s\n' "$*"; }
fail() { MOTIF_ECHEC="$*"; printf '::error title=ERP::%s\n' "$*"; exit 1; }
# Livraison interrompue : motif gardé dans $ERP_TARGET/livraison_echec.txt (date, commit, motif), montré aux administrateurs
# sur « Dzisiaj » ; effacé par la livraison suivante qui va au bout.
MOTIF_ECHEC=""
fin_livraison() {
  local rc=$?
  [[ -d "$ERP_TARGET" ]] || return 0
  if [[ "$rc" == "0" ]]; then rm -f "$ERP_TARGET/livraison_echec.txt"; return 0; fi
  printf '%s\n%s\n%s\n' "$(date +%s)" "${ERP_COMMIT:-$(git -C "$SRC" rev-parse --short=8 HEAD 2>/dev/null || true)}" \
    "${MOTIF_ECHEC:-arrêt inattendu, voir le journal de livraison}" > "$ERP_TARGET/livraison_echec.txt" 2>/dev/null || true
}
trap fin_livraison EXIT
aptget() { DEBIAN_FRONTEND=noninteractive apt-get -o DPkg::Lock::Timeout=600 "$@"; }
installed() { dpkg-query -W -f='${Status}' "$1" 2>/dev/null | grep -q 'install ok installed'; }

# --- 1. PHP d'Apache et extensions -------------------------------------
# Le PHP en ligne de commande n'est pas forcément celui d'Apache (constaté ici :
# CLI 8.4, et php-mysql / php-gd signalés absents à chaque livraison du
# cockpit) : on vise la version qu'Apache charge réellement.
# [297] ERP_PHP_DOCKER=1 (serveur local au PHP trop ancien) : PHP 8.3 en conteneur (deploy/php_docker.sh, lancé par
# pull_local.sh) ; Apache garde son PHP pour les autres sites et passe les .php de l'ERP au conteneur (proxy_fcgi).
PHP_DOCKER="${ERP_PHP_DOCKER:-}"
PHP_FPM_ADDR="127.0.0.1:9083"
APV="$(ls /etc/apache2/mods-enabled 2>/dev/null | sed -n 's/^php\([0-9]\.[0-9]*\)\.load$/\1/p' | head -1)"
FPM=""
if [[ -z "$APV" ]]; then
  APV="$(ls /etc/apache2/conf-enabled 2>/dev/null | sed -n 's/^php\([0-9]\.[0-9]*\)-fpm\.conf$/\1/p' | head -1)"
  [[ -z "$APV" ]] || FPM="php${APV}-fpm"
fi
need=()
if [[ "$PHP_DOCKER" == "1" ]]; then
  [[ -x /usr/local/bin/php-erp ]] || fail "PHP en conteneur demandé (ERP_PHP_DOCKER=1) mais /usr/local/bin/php-erp absent : lancer deploy/php_docker.sh."
  log "PHP de l'ERP : $(/usr/local/bin/php-erp -r 'echo PHP_VERSION;') en conteneur (erp-production-php) ; Apache ${APV:-?} pour les autres sites."
elif [[ -n "$APV" ]]; then
  log "PHP d'Apache : ${APV}${FPM:+ (FPM)} ; PHP en ligne de commande : $(php -r 'echo PHP_VERSION;' 2>/dev/null || echo absent)"
  [[ "${APV//./}" -ge 81 ]] || fail "Apache utilise PHP ${APV} : l'ERP demande PHP 8.1 ou plus."
  for p in cli mysql mbstring curl gd zip xml; do
    installed "php${APV}-${p}" || need+=("php${APV}-${p}")
  done
else
  warn "Version de PHP d'Apache introuvable : contrôle sur le PHP en ligne de commande."
  php -r 'exit(PHP_VERSION_ID >= 80100 ? 0 : 1);' \
    || fail "PHP $(php -r 'echo PHP_VERSION;') sur le serveur : l'ERP demande PHP 8.1 ou plus."
  for pair in pdo_mysql:php-mysql mbstring:php-mbstring curl:php-curl gd:php-gd zip:php-zip \
              dom:php-xml simplexml:php-xml xmlreader:php-xml xmlwriter:php-xml; do
    php -m | grep -qix "${pair%%:*}" || need+=("${pair##*:}")
  done
fi
command -v unzip >/dev/null || need+=(unzip)
command -v pdftotext >/dev/null || need+=(poppler-utils)   # texte des factures PDF (Zaopatrzenie › Faktury)
if [[ ${#need[@]} -gt 0 ]]; then
  mapfile -t need < <(printf '%s\n' "${need[@]}" | sort -u)
  log "Paquets manquants : ${need[*]}"
  aptget update -qq || true
  aptget install -y -qq "${need[@]}" >/dev/null
  RESTART_APACHE=1
  NEW_PHP_EXT=1   # une extension n'est chargée qu'au redémarrage complet
fi
PHPBIN="php"
if [[ -n "$APV" ]] && command -v "php${APV}" >/dev/null; then PHPBIN="php${APV}"; fi
[[ "$PHP_DOCKER" != "1" ]] || PHPBIN="/usr/local/bin/php-erp"
# Tâches cron : www-data avec le PHP du serveur ; en conteneur, root lance docker exec -u www-data.
# Bin/cron.php lance le script : heure sur chaque ligne du journal, un seul passage à la fois, dernier passage réussi noté
# (n_job_state) — « Dzisiaj » prévient les administrateurs quand une tâche ne tourne plus.
CRON_RUN="www-data cd ${ERP_TARGET}/app && ${PHPBIN} Bin/cron.php"
[[ "$PHP_DOCKER" != "1" ]] || CRON_RUN="root cd ${ERP_TARGET}/app && ERP_PHP_USER=www-data ${PHPBIN} Bin/cron.php"

# --- 2. Refuser de livrer du code qui ne se charge pas -------------------
log "Contrôle de syntaxe avec le PHP d'Apache ($("$PHPBIN" -r 'echo PHP_VERSION;'))…"
bad="$(find "$SRC/app" -name '*.php' -not -path '*/vendor/*' -print0 \
        | xargs -0 -n 1 -P 4 "$PHPBIN" -l 2>&1 | grep -v '^No syntax errors' || true)"
[[ -z "$bad" ]] || { echo "$bad" | head -20; fail "Syntaxe PHP invalide : rien n'a été livré."; }
[[ -f "$SRC/app/public/vendor/autoload.php" ]] || fail "vendor/ absent de la livraison (composer install sur le runner)."

# --- 2b. Outils de la base (accès, migrations) ------------------------------
IMPORT_OK="$ERP_IMPORT_DIR/IMPORT_OK"
# Lu par phpdotenv, comme le fait l'ERP (valeurs échappées comprises).
envget() {
  "$PHPBIN" -r 'require $argv[1]; echo Dotenv\Dotenv::parse(file_get_contents($argv[2]))[$argv[3]] ?? "";' \
    "$SRC/app/public/vendor/autoload.php" "$ENV_FILE" "$1"
}
acces_mysql() {
  [[ -z "${ADMIN_KIND:-}" ]] || return 0
  MYSQL="$(command -v mysql || command -v mariadb || true)"
  [[ -n "$MYSQL" ]] || fail "Client mysql introuvable sur le serveur."
  # Compte d'administration : root par socket, sinon le compte de maintenance
  # d'Ubuntu, sinon le compte MySQL du cockpit (config.php écrit par bin/deploy.sh).
  COCKPIT_CFG="${COCKPIT_CFG:-/var/www/consulant_bo/config/config.php}"
  C_USER=""; C_PASS=""
  if "$MYSQL" -e 'SELECT 1' >/dev/null 2>&1; then
    ADMIN=("$MYSQL"); ADMIN_KIND="root (socket)"
  elif [[ -r /etc/mysql/debian.cnf ]] && "$MYSQL" --defaults-file=/etc/mysql/debian.cnf -e 'SELECT 1' >/dev/null 2>&1; then
    ADMIN=("$MYSQL" --defaults-file=/etc/mysql/debian.cnf); ADMIN_KIND="debian-sys-maint"
  elif [[ -r "$COCKPIT_CFG" ]]; then
    cdb() { "$PHPBIN" -r '$c = require $argv[1]; echo $c["db"][$argv[2]] ?? "";' "$COCKPIT_CFG" "$1"; }
    C_USER="$(cdb user)"; C_PASS="$(cdb password)"
    ADMIN=(env MYSQL_PWD="$C_PASS" "$MYSQL" -h "$(cdb host)" -P "$(cdb port)" -u "$C_USER")
    ADMIN_KIND="compte du cockpit (${C_USER})"
    "${ADMIN[@]}" -e 'SELECT 1' >/dev/null 2>&1 || fail "Le compte MySQL du cockpit (${C_USER}) ne se connecte pas."
  else
    fail "Aucun accès administrateur à MySQL (root par socket, debian.cnf, config du cockpit) : créez la base ${ERP_DB_NAME} à la main."
  fi
}

# migrer <dossier de l'ERP> : sauvegarde complète de la base, puis migrations en attente de ce dossier (certaines suppriment des
# copies de sauvegarde de l'ERP d'origine ou des lignes orphelines : 074, 076). Renvoie 1 si une migration échoue.
# Sauvegardes ($ERP_IMPORT_DIR/sauvegardes, root seul) : 5 dernières gardées, tri fait seulement APRÈS un lot réussi. Un lot qui
# échoue et qu'on relance (pull_local.sh : toutes les heures) garde la sauvegarde d'avant le premier échec, et n'en refait
# une que si elle a plus d'un jour : les reprises ne la chassent jamais.
migrer() {
  local app="$1" pending n backup="" a serie premiere empreinte
  local dir="$ERP_IMPORT_DIR/sauvegardes"
  serie="$dir/.lot_en_echec"
  pending="$( cd "$app" && "$PHPBIN" Bin/tfb_migrate.php plan --env="$ENV_FILE" )" \
    || fail "Lecture des migrations en attente impossible (voir ci-dessus) : base et code inchangés."
  n="$(grep -c '^pending' <<<"$pending" || true)"
  if [[ "$n" -gt 0 ]]; then
    mkdir -p "$dir" && chmod 700 "$dir" || fail "Dossier des sauvegardes ${dir} impossible à créer : migrations non appliquées."
    empreinte="$(sha256sum <<<"$pending" | cut -d' ' -f1)"
    if [[ -f "$serie" && "$(tail -1 "$serie" | cut -f1)" == "$empreinte" ]]; then
      backup="$(tail -1 "$serie" | cut -f2)"
      [[ -n "$(find "$backup" -mmin -1440 2>/dev/null)" ]] || backup=""
    fi
    if [[ -n "$backup" ]]; then
      log "Même lot de ${n} migration(s) qu'au dernier échec : sauvegarde déjà faite, ${backup}."
    else
      local dumpbin; dumpbin="$(command -v mysqldump || command -v mariadb-dump || true)"
      [[ -n "$dumpbin" ]] || fail "mysqldump introuvable : sauvegarde impossible, migrations non appliquées."
      acces_mysql
      local dumper=()
      for a in "${ADMIN[@]}"; do [[ "$a" == "$MYSQL" ]] && dumper+=("$dumpbin") || dumper+=("$a"); done
      backup="$dir/${ERP_DB_NAME}_avant_migrations_$(date -u +%Y%m%d_%H%M%S).sql.gz"
      ( umask 077; "${dumper[@]}" --single-transaction --no-tablespaces "$ERP_DB_NAME" | gzip > "$backup.part" ) \
        || { rm -f "$backup.part"; fail "Sauvegarde de ${ERP_DB_NAME} avant migrations en échec : migrations non appliquées."; }
      mv "$backup.part" "$backup" && chmod 600 "$backup" || fail "Sauvegarde ${backup} non enregistrée : migrations non appliquées."
      log "Sauvegarde avant ${n} migration(s) : ${backup} ($(du -h "$backup" | cut -f1))."
    fi
    if ! ( cd "$app" && "$PHPBIN" Bin/tfb_migrate.php apply --env="$ENV_FILE" ); then
      # Empreinte de ce qui reste à passer : c'est ce que la prochaine tentative trouvera.
      pending="$( cd "$app" && "$PHPBIN" Bin/tfb_migrate.php plan --env="$ENV_FILE" 2>/dev/null || true )"
      printf '%s\t%s\n' "$(sha256sum <<<"$pending" | cut -d' ' -f1)" "$backup" >> "$serie"
      log "Sauvegarde d'avant cet échec : $(head -1 "$serie" | cut -f2)"
      return 1
    fi
    premiere="$(head -1 "$serie" 2>/dev/null | cut -f2 || true)"
    ls -1t "$dir"/*_avant_migrations_*.sql.gz 2>/dev/null | tail -n +6 | { grep -vxF "${premiere:-aucune}" || true; } | xargs -r rm -f
  fi
  rm -f "$serie"
}

# --- 3. Fichiers ---------------------------------------------------------
# Rien de ce qui a été changé directement sur le serveur ne doit être écrasé (demande du 31/12/2026) : rsync --delete
# remplace et supprime. On compare donc d'abord avec ce que nous avons livré (deploy/controle_serveur.php). Un écart arrête
# la livraison de l'ERP : les fichiers sont gardés dans $ERP_ECARTS_DIR (root seul), à reprendre dans le dépôt, puis à
# déclarer dans deploy/ecarts_repris.txt. ERP_ECRASER_ECARTS=1 : livrer quand même (la sauvegarde est faite).
ERP_ECARTS_DIR="${ERP_ECARTS_DIR:-/var/backups/erp-ecarts}"
ETAT_LIVRE="$ERP_TARGET/livraison.txt"
EN_COURS="$ERP_TARGET/livraison_en_cours.txt"
GARDE="$SRC/deploy/controle_serveur.php"
mkdir -p "$ERP_TARGET/app"
if [[ -n "$(find "$ERP_TARGET/app" -maxdepth 1 -name App -print -quit)" ]]; then
  rc=0
  ecarts="$("$PHPBIN" "$GARDE" verifier "$ERP_TARGET/app" --etat "$ETAT_LIVRE" --encours "$EN_COURS" \
              --repris "$SRC/deploy/ecarts_repris.txt" --connus "$SRC/deploy/empreintes.txt.gz")" || rc=$?
  if [[ "$rc" == "3" ]]; then
    sauvegarde="$ERP_ECARTS_DIR/$(date +%Y%m%d-%H%M%S)"
    ( umask 077; mkdir -p "$sauvegarde"
      printf '%s\n' "$ecarts" > "$sauvegarde/ecarts.txt"
      printf '%s\n' "$ecarts" | awk -F'\t' '$1 != "efface" { printf "%s%c", $3, 0 }' \
        | rsync -a --from0 --files-from=- "$ERP_TARGET/app/" "$sauvegarde/app/" )
    log "Code modifié sur le serveur depuis notre dernière livraison :"
    printf '%s\n' "$ecarts"
    if [[ "${ERP_ECRASER_ECARTS:-}" == "1" ]]; then
      warn "Modifications du serveur remplacées (ERP_ECRASER_ECARTS=1) ; copie dans ${sauvegarde}."
    else
      fail "$(printf '%s\n' "$ecarts" | grep -vc '^efface' || true) fichier(s) modifié(s) sur le serveur : rien n'a été livré. Copie dans ${sauvegarde} ; à reprendre dans le dépôt puis à déclarer dans deploy/ecarts_repris.txt."
    fi
  elif [[ "$rc" != "0" ]]; then
    fail "Contrôle du code présent sur le serveur impossible (deploy/controle_serveur.php) : rien n'a été livré."
  else
    log "Aucune modification faite sur le serveur : la livraison n'écrase rien."
  fi
fi

# Migrations AVANT la copie : lues dans la nouvelle version ($SRC), pendant que l'ancienne sert encore. Si l'une échoue, l'ancien
# code reste en place sur une base qu'il connaît (les migrations ajoutent, elles ne retirent rien à l'ancien code).
# Première installation, base pas encore importée ou .env à compléter : elles passent plus bas (5b).
if [[ -f "${ENV_FILE:-}" && -f "${IMPORT_OK:-}" && -f "$ERP_TARGET/app/Bin/tfb_migrate.php" ]] \
   && [[ "$(envget DB_NAME)" == "$ERP_DB_NAME" && ( "$COHAB" != "1" || -n "$(envget COHABITATION)" ) ]]; then
  migrer "$SRC/app" \
    || fail "Une migration de la base a échoué (message ci-dessus) : nouvelle version NON livrée, la version précédente reste en service. Corriger la migration, puis relivrer."
fi

log "Copie vers $ERP_TARGET/app…"
"$PHPBIN" "$GARDE" ecrire "$SRC/app" --etat "$EN_COURS" >/dev/null || fail "Empreintes de la livraison non écrites."
rsync -a --delete --exclude '/.env' --exclude '*.log' --exclude 'cron_log.txt' \
  "$SRC/app/" "$ERP_TARGET/app/"
# Szablony Twig z datą teraz : rsync zachowuje datę checkoutu na runnerze, starszą niż szablon
# skompilowany przez zapytanie w trakcie wdrożenia — auto_reload uznałby wtedy stary cache za aktualny.
find "$ERP_TARGET/app/App/Views" -type f -name '*.twig' -exec touch {} +
# [301] Date et commit de la livraison (affichés dans l'en-tête de l'ERP : « Aktualizacja … »).
printf '%s %s\n' "$(date +%s)" "${ERP_COMMIT:-$(git -C "$SRC" rev-parse --short=8 HEAD 2>/dev/null || true)}" > "$ERP_TARGET/app/DEPLOYED"
"$PHPBIN" "$GARDE" ecrire "$ERP_TARGET/app" --etat "$ETAT_LIVRE" >/dev/null || fail "Empreintes de la livraison non écrites."
rm -f "$EN_COURS"
chown -R root:root "$ERP_TARGET/app"
mkdir -p "$ERP_TARGET/app/App/Log"
# Le dossier ET son contenu à www-data (11/12/2026) : le chown -R root ci-dessus rendait mysql_error.log à root, et
# l'ERP (www-data) ne pouvait plus y écrire — toute erreur SQL perdait sa cause depuis le 16/11.
chown -R www-data:www-data "$ERP_TARGET/app/App/Log"

# --- 4. .env (créé une seule fois, jamais écrasé) ------------------------
if [[ ! -f "$ENV_FILE" ]]; then
  log "Création de $ENV_FILE…"
  # Majuscule, chiffre et tiret : passe la politique de mots de passe MySQL 8.
  dbpass="$(openssl rand -hex 16)Aa-9"
  cat > "$ENV_FILE" <<ENV
# Copie de l'ERP sur le serveur du cockpit — écrit par apps/production/deploy/server.sh
APP_ENV=copie
APP_URL="${ERP_URL}"

DB_HOST="127.0.0.1"
DB_NAME="${ERP_DB_NAME}"
DB_USER="${ERP_DB_USER}"
DB_PASS="${dbpass}"

# Copie isolée : ni S3, ni Discord, ni VIESAPI, ni API des franchisés
AWS_REGION="eu-north-1"
AWS_ACCESS_KEY_ID=""
AWS_SECRET_ACCESS_KEY=""
AWS_S3_BUCKET=""
DISCORD_CRON_WEBHOOK_URL=
VIESAPI_KEY_ID=
VIESAPI_KEY=
APIPREFIXE="http://127.0.0.1:9/"
ATELIER_RESOURCES_PREFIXE=
ENV
fi
chown root:www-data "$ENV_FILE"
chmod 640 "$ENV_FILE"
dbpass="$(envget DB_PASS)"
[[ -n "$dbpass" ]] || fail "DB_PASS introuvable dans $ENV_FILE."

# --- 5. Base de données ---------------------------------------------------
acces_mysql
log "Accès MySQL : ${ADMIN_KIND}"

# Remplace (ou ajoute) une ligne CLE="valeur" du .env, valeur échappée pour phpdotenv.
set_env() {
  "$PHPBIN" -r '
    [$f, $k, $v] = [$argv[1], $argv[2], $argv[3]];
    $line = $k . "=\"" . addcslashes($v, "\"\\") . "\"";
    $s = file_get_contents($f);
    $s = preg_replace_callback("/^" . preg_quote($k, "/") . "=.*$/m", fn () => $line, $s, -1, $n);
    if (!$n) { $s = rtrim($s, "\n") . "\n" . $line . "\n"; }
    file_put_contents($f, $s);' "$ENV_FILE" "$1" "$2"
}

if [[ -n "$ERP_ENTREE_LIBRE" && ! -f "$HTPASSWD_SRC" && "$ERP_SANDBOX_OUVERT" != "1" ]]; then
  warn "ERP_ENTREE_LIBRE ignoré : pas de mot de passe navigateur (deploy/acces_test.htpasswd), l'ERP garde ses mots de passe."
  ERP_ENTREE_LIBRE=""
fi
[[ "$(envget ENTREE_LIBRE)" == "$ERP_ENTREE_LIBRE" ]] || set_env ENTREE_LIBRE "$ERP_ENTREE_LIBRE"
if [[ -n "$ERP_ENTREE_LIBRE" && ! -f "$HTPASSWD_SRC" ]]; then
  warn "Bac à sable ouvert : pas de mot de passe navigateur, le bouton « Entrer » ouvre l'ERP (compte ${ERP_ENTREE_LIBRE}) à quiconque a l'adresse."
elif [[ -n "$ERP_ENTREE_LIBRE" ]]; then
  log "Entrée : mot de passe navigateur, puis bouton « Entrer » (compte ${ERP_ENTREE_LIBRE})."
else
  log "Entrée : login et mot de passe de l'ERP."
fi

# Base unique « erp » : la base des passages précédents (erp_production) est déplacée telle quelle
# (RENAME TABLE : instantané, données, index et clés gardés), puis le .env pointe sur erp.
count_tables() { "${ADMIN[@]}" -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$1'"; }
if [[ "$ERP_OLD_DB_NAME" != "$ERP_DB_NAME" ]]; then
  old_n="$(count_tables "$ERP_OLD_DB_NAME")"
  new_n="$(count_tables "$ERP_DB_NAME")"
  if [[ "$old_n" -gt 0 && "$new_n" -eq 0 ]]; then
    others="$("${ADMIN[@]}" -N -e "SELECT (SELECT COUNT(*) FROM information_schema.views WHERE table_schema='${ERP_OLD_DB_NAME}')
      + (SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema='${ERP_OLD_DB_NAME}')
      + (SELECT COUNT(*) FROM information_schema.routines WHERE routine_schema='${ERP_OLD_DB_NAME}')")"
    [[ "$others" -eq 0 ]] || fail "Base ${ERP_OLD_DB_NAME} : vues, déclencheurs ou procédures présents, déplacement vers ${ERP_DB_NAME} à faire à la main."
    "${ADMIN[@]}" -e "CREATE DATABASE IF NOT EXISTS \`${ERP_DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;" \
      || fail "Le compte MySQL ${ADMIN_KIND} ne peut pas créer la base ${ERP_DB_NAME}."
    rename_sql="$("${ADMIN[@]}" -N -e "SET SESSION group_concat_max_len = 1000000;
      SELECT CONCAT('RENAME TABLE ', GROUP_CONCAT(CONCAT('\`${ERP_OLD_DB_NAME}\`.\`', table_name, '\` TO \`${ERP_DB_NAME}\`.\`', table_name, '\`') SEPARATOR ', '))
      FROM information_schema.tables WHERE table_schema='${ERP_OLD_DB_NAME}'")"
    "${ADMIN[@]}" -e "$rename_sql" || fail "Déplacement des tables de ${ERP_OLD_DB_NAME} vers ${ERP_DB_NAME} en échec (rien n'est déplacé : RENAME TABLE est atomique)."
    set_env DB_NAME "$ERP_DB_NAME"
    if [[ "$(count_tables "$ERP_OLD_DB_NAME")" -eq 0 ]]; then
      "${ADMIN[@]}" -e "DROP DATABASE \`${ERP_OLD_DB_NAME}\`;"
    fi
    log "Base ${ERP_OLD_DB_NAME} déplacée dans ${ERP_DB_NAME} (${old_n} tables, données gardées)."
  elif [[ "$old_n" -gt 0 ]]; then
    warn "Deux bases : ${ERP_OLD_DB_NAME} (${old_n} tables) et ${ERP_DB_NAME} (${new_n} tables) ; l'ERP utilise $(envget DB_NAME)."
  fi
fi
if [[ "$(envget DB_NAME)" != "$ERP_DB_NAME" && "$(count_tables "$(envget DB_NAME)")" -eq 0 ]]; then
  set_env DB_NAME "$ERP_DB_NAME"
fi

"${ADMIN[@]}" -e "CREATE DATABASE IF NOT EXISTS \`${ERP_DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;" \
  || fail "Le compte MySQL ${ADMIN_KIND} ne peut pas créer la base ${ERP_DB_NAME} : créez-la à la main puis relancez."
# Cohabitation : un compte MySQL qui existe déjà et que cette installation n'a pas créé peut être celui de l'ERP
# d'origine — on n'y touche pas (ALTER USER changerait son mot de passe et couperait l'ERP d'origine).
if [[ "$COHAB" == "1" && "$(envget DB_USER)" == "$ERP_DB_USER" ]]; then
  mkdir -p "$ERP_IMPORT_DIR"; chmod 700 "$ERP_IMPORT_DIR"
  cohab_mark="$ERP_IMPORT_DIR/.cohab_db_user"
  exists="$("${ADMIN[@]}" -N -e "SELECT COUNT(*) FROM mysql.user WHERE user = '${ERP_DB_USER}'" 2>/dev/null || true)"
  if [[ "$(cat "$cohab_mark" 2>/dev/null)" != "$ERP_DB_USER" ]]; then
    [[ "${exists:-1}" == "0" ]] || fail "Cohabitation : le compte MySQL ${ERP_DB_USER} existe déjà (peut-être celui de l'ERP d'origine) — rien n'est modifié. Choisir un autre nom (ERP_COHAB_DB_USER dans /etc/erp-pull.conf) et supprimer ${ENV_FILE}."
    echo "$ERP_DB_USER" > "$cohab_mark"; chmod 600 "$cohab_mark"
  fi
fi
grant_err="$(mktemp)"
if [[ "$(envget DB_USER)" != "$ERP_DB_USER" ]]; then
  log "L'ERP utilise le compte MySQL $(envget DB_USER) (choisi à un passage précédent)."
elif "${ADMIN[@]}" 2>"$grant_err" <<SQL
CREATE USER IF NOT EXISTS '${ERP_DB_USER}'@'localhost' IDENTIFIED BY '${dbpass}';
CREATE USER IF NOT EXISTS '${ERP_DB_USER}'@'127.0.0.1' IDENTIFIED BY '${dbpass}';
ALTER USER '${ERP_DB_USER}'@'localhost' IDENTIFIED BY '${dbpass}';
ALTER USER '${ERP_DB_USER}'@'127.0.0.1' IDENTIFIED BY '${dbpass}';
GRANT ALL PRIVILEGES ON \`${ERP_DB_NAME}\`.* TO '${ERP_DB_USER}'@'localhost';
GRANT ALL PRIVILEGES ON \`${ERP_DB_NAME}\`.* TO '${ERP_DB_USER}'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL
then
  log "Utilisateur MySQL dédié : ${ERP_DB_USER}"
elif [[ -n "$C_USER" ]]; then
  warn "Le compte MySQL du cockpit ne peut pas créer d'utilisateur : l'ERP s'en sert directement (base ${ERP_DB_NAME} séparée)."
  set_env DB_USER "$C_USER"
  set_env DB_PASS "$C_PASS"
else
  cat "$grant_err"; rm -f "$grant_err"
  fail "Création de l'utilisateur MySQL ${ERP_DB_USER} refusée."
fi
rm -f "$grant_err"

# Transfert chiffré : clé privée générée ici, clé publique publiée dans le log.
mkdir -p "$ERP_IMPORT_DIR"
chmod 700 "$ERP_IMPORT_DIR"
TKEY="$ERP_IMPORT_DIR/cle_transfert.pem"
INCOMING="$SRC/deploy/incoming"

# Un import n'est réputé fait qu'une fois ce repère écrit : une base remplie à
# moitié (import interrompu) est vidée puis réimportée.
dumps=()
tables="$("${ADMIN[@]}" -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${ERP_DB_NAME}'")"
dbver="$("${ADMIN[@]}" -N -e 'SELECT VERSION()')"
if [[ "$dbver" == *MariaDB* ]]; then IS_MYSQL=0; else IS_MYSQL=1; fi

# Sur MySQL, l'ERP garde le mode SQL de MariaDB 10.3, sous lequel il a été écrit
# (sans ONLY_FULL_GROUP_BY : /test-products casse sinon).
if [[ "$IS_MYSQL" == "1" && -z "$(envget DB_SQL_MODE)" ]]; then
  set_env DB_SQL_MODE "STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION"
  log "MySQL ${dbver} : mode SQL de MariaDB 10.3 pour l'ERP (DB_SQL_MODE)."
fi

if [[ "$COHAB" == "1" ]]; then
  # Base de l'ERP d'origine : jamais d'import, jamais de DROP, rien de coupé ni de remplacé.
  [[ "$tables" -gt 0 ]] || fail "Cohabitation : la base ${ERP_DB_NAME} est vide — ERP_DB_NAME doit être la base de l'ERP d'origine."
  [[ -f "$IMPORT_OK" ]] || { date -u +%FT%TZ > "$IMPORT_OK"; chmod 600 "$IMPORT_OK"; }
  # Un « 0 » écrit à la main = bascule faite (SERVEUR_LOCAL.md) : il reste.
  [[ -n "$(envget COHABITATION)" ]] || set_env COHABITATION "1"
  log "Cohabitation : base de l'ERP d'origine ${ERP_DB_NAME} (${tables} tables) — aucun import, aucune donnée remplacée."
elif [[ "$tables" -gt 0 && -f "$IMPORT_OK" ]]; then
  log "Base ${ERP_DB_NAME} déjà remplie (${tables} tables) : aucun import."
else
  if [[ -f "$INCOMING/erp.zip.enc" && ! -f "$TKEY" ]]; then
    warn "Dump chiffré présent dans le dépôt, mais pour une clé que ce serveur n'a plus (déjà importé ?) : ignoré."
  elif [[ -f "$INCOMING/erp.zip.enc" && -f "$INCOMING/erp.key.enc" && -f "$INCOMING/erp.zip.sha256" ]]; then
    log "Déchiffrement du dump reçu par le dépôt…"
    ( umask 077
      openssl pkeyutl -decrypt -inkey "$TKEY" -pkeyopt rsa_padding_mode:oaep -pkeyopt rsa_oaep_md:sha256 \
        -in "$INCOMING/erp.key.enc" -out "$ERP_IMPORT_DIR/.k"
      openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass "file:$ERP_IMPORT_DIR/.k" \
        -in "$INCOMING/erp.zip.enc" -out "$ERP_IMPORT_DIR/erp_transfert.zip"
      shred -u "$ERP_IMPORT_DIR/.k" )
    echo "$(tr -d '[:space:]' < "$INCOMING/erp.zip.sha256")  $ERP_IMPORT_DIR/erp_transfert.zip" | sha256sum -c --quiet - \
      || { rm -f "$ERP_IMPORT_DIR/erp_transfert.zip"; fail "Dump déchiffré corrompu (empreinte SHA-256 différente)."; }
  fi
  shopt -s nullglob
  dumps=("$ERP_IMPORT_DIR"/*.zip "$ERP_IMPORT_DIR"/*.sql "$ERP_IMPORT_DIR"/*.sql.gz)
  shopt -u nullglob
  if [[ ${#dumps[@]} -eq 0 ]]; then
    if [[ ! -f "$TKEY" ]]; then
      ( umask 077; openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:4096 -out "$TKEY" 2>/dev/null )
    fi
    if [[ "$tables" -gt 0 ]]; then
      warn "Base ${ERP_DB_NAME} incomplète (import interrompu) et aucun dump disponible : renvoyez-le."
    else
      warn "Base ${ERP_DB_NAME} vide : déposez le dump dans ${ERP_IMPORT_DIR} sur le serveur, ou envoyez-le chiffré pour la clé publique ci-dessous."
    fi
    echo "=== CLE PUBLIQUE DE TRANSFERT ERP ==="
    openssl pkey -in "$TKEY" -pubout
    echo "=== FIN CLE PUBLIQUE ==="
  else
    dump="$(ls -t "${dumps[@]}" | head -1)"
    if [[ "$tables" -gt 0 ]]; then
      log "Import précédent incomplet (${tables} tables) : base ${ERP_DB_NAME} vidée avant réimport."
      "${ADMIN[@]}" -e "DROP DATABASE \`${ERP_DB_NAME}\`; CREATE DATABASE \`${ERP_DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;"
    fi
    # Dump MariaDB vers MySQL : deux syntaxes de valeurs par défaut à convertir.
    if [[ "$IS_MYSQL" == "1" ]]; then convert=(perl -p "$SRC/deploy/mariadb_vers_mysql.pl"); else convert=(cat); fi
    log "Import de $(basename "$dump") dans ${ERP_DB_NAME} (${dbver})…"
    case "$dump" in
      *.zip) unzip -p "$dump" '*.sql' | "${convert[@]}" | "${ADMIN[@]}" "$ERP_DB_NAME" ;;
      *.gz)  zcat "$dump" | "${convert[@]}" | "${ADMIN[@]}" "$ERP_DB_NAME" ;;
      *)     "${convert[@]}" < "$dump" | "${ADMIN[@]}" "$ERP_DB_NAME" ;;
    esac
    log "Import terminé : $("${ADMIN[@]}" -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${ERP_DB_NAME}'") tables."

    # La copie ne doit rien envoyer à l'extérieur : ni e-mails aux clients, ni
    # factures à KSeF, ni accusés de réception aux boutiques des franchisés
    # (qui retireraient ces commandes à l'ERP en service).
    log "Coupure des intégrations externes de la copie…"
    "${ADMIN[@]}" "$ERP_DB_NAME" <<'SQL'
UPDATE communication_email_account
   SET is_active = 0, smtp_secret = NULL, imap_secret = NULL,
       smtp_secret_encrypted = NULL, imap_secret_encrypted = NULL;
UPDATE ksef_integration_settings SET environment = 'test', token_encrypted = NULL;
UPDATE customer SET credentials = NULL, franchisee_connection_password = NULL;
SQL
    "${ADMIN[@]}" "$ERP_DB_NAME" < "$SRC/deploy/franchise_cut.sql"

    # Mots de passe des comptes de la copie : aléatoires, lisibles par root seulement.
    pwfile="$ERP_IMPORT_DIR/MOTS_DE_PASSE_ERP.txt"
    : > "$pwfile"
    chmod 600 "$pwfile"
    while IFS=$'\t' read -r uid ulogin; do
      upass="$(openssl rand -hex 8)"
      "${ADMIN[@]}" "$ERP_DB_NAME" -e "UPDATE user SET password = '${upass}' WHERE id = ${uid};" < /dev/null
      printf '%s\t%s\n' "$ulogin" "$upass" >> "$pwfile"
    done < <("${ADMIN[@]}" -N "$ERP_DB_NAME" -e "SELECT id, login FROM user")
    log "Comptes de la copie : nouveaux mots de passe dans ${pwfile} (sur le serveur)."

    date -u +%FT%TZ > "$IMPORT_OK"
    mkdir -p "$ERP_IMPORT_DIR/importe"
    chmod 600 "$dump"
    mv "$dump" "$ERP_IMPORT_DIR/importe/"
    # Sans clé privée, le fichier chiffré resté dans l'historique Git est illisible.
    if [[ -f "$TKEY" ]]; then
      shred -u "$TKEY"
      log "Clé de transfert détruite."
    fi
  fi
fi

# --- 5b. Module « Gestion de production atelier » (tables n_*) ------------
# Migrations versionnées (jamais de schéma modifié à la main), secret des jetons JWT généré
# une fois sur le serveur, données de démonstration seulement si ERP_TFB_DEMO=1.
if [[ -f "$IMPORT_OK" ]]; then
  [[ -n "$(envget PRODUCTION_JWT_SECRET)" ]] || set_env PRODUCTION_JWT_SECRET "$(openssl rand -hex 32)"
  [[ -n "$(envget API_BASE_URL)" ]] || set_env API_BASE_URL "$ERP_URL"
  # Première installation (sinon déjà fait avant la copie : rien en attente).
  migrer "$ERP_TARGET/app" \
    || fail "Une migration de la base a échoué (message ci-dessus) : installation arrêtée. Corriger la migration, puis relivrer."
  if [[ "$COHAB" == "1" ]]; then
    # Envois automatiques coupés à la première installation (l'ERP d'origine reste le seul à envoyer) ; ensuite, c'est
    # l'interrupteur de Ustawienia › Parametry qui décide (updated_by n'est plus NULL).
    "${ADMIN[@]}" "$ERP_DB_NAME" -e "UPDATE n_prod_param SET value = '0', updated_by = 0 WHERE code = 'system.auto_send' AND updated_by IS NULL;"
    skipped="$( cd "$ERP_TARGET/app" && "$PHPBIN" Bin/tfb_migrate.php status | grep -c '^skipped' || true )"
    log "Cohabitation : ${skipped} migration(s) laissée(s) pour la bascule (app/migrations/cohabitation_skip.txt)."
  fi
  # Mots de passe des comptes : bcrypt (ceux encore en clair, idempotent ; même mot de passe pour se connecter).
  ( cd "$ERP_TARGET/app" && "$PHPBIN" Bin/hash_passwords.php ) \
    || fail "Chiffrement des mots de passe des comptes en échec : voir le message ci-dessus."
  # Prix magasin (marges, Belgique) : compte API du panel = le même que dans le cockpit consultant, recopié chiffré
  # dans la base de l'ERP (le mot de passe n'apparaît jamais dans les logs ; un compte saisi dans l'ERP est gardé).
  ( cd "$ERP_TARGET/app" && COCKPIT_CFG="$COCKPIT_CFG" "$PHPBIN" Bin/store_price_cockpit_account.php ) \
    || warn "Compte API du panel (prix magasin) : copie depuis le cockpit en échec — à saisir dans l'ERP (Ustawienia → Konto API panelu)."
  # Boutiques des franchisés. Un seul ERP doit prendre les commandes : la boutique les donne une fois. C'est le réglage
  # shops.collector (Ustawienia › Parametry : auto, tak, nie) qui le dit, sur chaque serveur, et chaque tâche le lit avant de
  # commencer. « auto » : ce serveur les prend, sauf en cohabitation, où l'ERP d'origine les garde.
  # Rebranchement de la copie en ligne (décision du 12/11/2026) : deploy/boutiques.reconnect (date de la décision). Adresses et clés des boutiques reprises
  # de la sauvegarde importée (table customer seule, base temporaire, rien n'est écrit dans les journaux), une fois par
  # décision et par import ; ensuite récupération des commandes et réclamations toutes les 5 minutes (Bin/poller.php).
  # Les e-mails (log_only) et KSeF (test, sans jeton) restent coupés.
  # Décision du propriétaire (02/01/2027, deploy/boutiques.atelier) : les commandes des boutiques sont prises par le serveur
  # de l'atelier (cohabitation). La copie en ligne passe donc une fois à « nie » ; un choix fait ensuite dans l'ERP est gardé.
  # Rien de tel à l'atelier : « tak » s'y met à la main, après l'arrêt de la récupération dans l'ERP d'origine.
  if [[ "$COHAB" != "1" && -f "$SRC/deploy/boutiques.atelier" ]]; then
    "${ADMIN[@]}" "$ERP_DB_NAME" -e "UPDATE n_prod_param SET value = 'nie', updated_by = 0 WHERE code = 'shops.collector' AND updated_by IS NULL;" \
      || warn "Boutiques : shops.collector non réglé sur « nie » — à faire dans Ustawienia › Parametry."
    log "Boutiques : shops.collector = $("${ADMIN[@]}" -N "$ERP_DB_NAME" -e "SELECT value FROM n_prod_param WHERE code = 'shops.collector'" 2>/dev/null || echo inconnu) sur cette copie."
  fi
  RECONNECT_FLAG="$SRC/deploy/boutiques.reconnect"
  poller_line=""
  # Cohabitation : les adresses et clés sont déjà dans la base de l'ERP d'origine, rien n'est repris.
  if [[ -f "$RECONNECT_FLAG" && "$COHAB" != "1" ]]; then
    want="$(tr -d '[:space:]' < "$RECONNECT_FLAG")|$(cat "$IMPORT_OK" 2>/dev/null)"
    done_mark="$ERP_IMPORT_DIR/.boutiques_reconnect"
    if [[ "$(cat "$done_mark" 2>/dev/null)" != "$want" ]]; then
      src_dump="$(ls -t "$ERP_IMPORT_DIR"/importe/*.zip "$ERP_IMPORT_DIR"/importe/*.sql "$ERP_IMPORT_DIR"/importe/*.sql.gz 2>/dev/null | head -1 || true)"
      if [[ -z "$src_dump" ]]; then
        warn "Boutiques : sauvegarde importée introuvable dans ${ERP_IMPORT_DIR}/importe — clés des boutiques non reprises."
      else
        tmpdb="${ERP_DB_NAME}_boutiques_tmp"
        "${ADMIN[@]}" -e "DROP DATABASE IF EXISTS \`${tmpdb}\`; CREATE DATABASE \`${tmpdb}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;"
        if [[ "$IS_MYSQL" == "1" ]]; then conv=(perl -p "$SRC/deploy/mariadb_vers_mysql.pl"); else conv=(cat); fi
        case "$src_dump" in
          *.zip) reader=(unzip -p "$src_dump" '*.sql') ;;
          *.gz)  reader=(zcat "$src_dump") ;;
          *)     reader=(cat "$src_dump") ;;
        esac
        # Seulement le bloc de la table `customer` (structure + données ; export mysqldump ou phpMyAdmin polonais) ;
        # jamais de USE / CREATE DATABASE.
        "${reader[@]}" | "${conv[@]}" \
          | awk '/^-- (Table structure for table|Dumping data for table|Struktura tabeli dla tabeli|Zrzut danych tabeli) `/ { p = ($0 ~ /`customer`$/) } p' \
          | grep -v -E '^(USE |CREATE DATABASE)' | "${ADMIN[@]}" "$tmpdb" \
          || warn "Boutiques : lecture de la table customer de la sauvegarde en échec."
        has_customer="$("${ADMIN[@]}" -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${tmpdb}' AND table_name='customer'")"
        if [[ "$has_customer" == "1" ]]; then
          restored="$("${ADMIN[@]}" -N "$ERP_DB_NAME" -e "
            UPDATE customer c JOIN \`${tmpdb}\`.customer s ON s.id = c.id
               SET c.credentials = COALESCE(c.credentials, s.credentials),
                   c.franchisee_connection_password = COALESCE(c.franchisee_connection_password, s.franchisee_connection_password)
             WHERE (c.credentials IS NULL AND s.credentials IS NOT NULL)
                OR (c.franchisee_connection_password IS NULL AND s.franchisee_connection_password IS NOT NULL);
            SELECT ROW_COUNT();")"
          shops="$("${ADMIN[@]}" -N "$ERP_DB_NAME" -e "SELECT COUNT(*) FROM customer WHERE credentials IS NOT NULL")"
          log "Boutiques : ${restored:-0} fiche(s) client rebranchée(s) depuis la sauvegarde ; ${shops} boutique(s) avec adresse et clé."
          printf '%s' "$want" > "$done_mark" && chmod 600 "$done_mark"
        else
          warn "Boutiques : table customer absente de la sauvegarde — clés des boutiques non reprises."
        fi
        "${ADMIN[@]}" -e "DROP DATABASE IF EXISTS \`${tmpdb}\`;"
      fi
    fi
  fi
  # Les lignes sont posées partout ; shops.collector décide si elles font quelque chose.
  if [[ -f "$RECONNECT_FLAG" ]]; then
    poller_line="*/5 * * * * ${CRON_RUN} Bin/poller.php >> /var/log/production-erp-mail.log 2>&1"
    # [446] File « boutiques » (outbox) : proformas (S3 puis boutique) et réponses aux réclamations. Sans clés S3 (erp_cles
    # aws_* ou .env AWS_*), les proformas attendent ; system.auto_send = 0 : rien ne part.
    poller_line="${poller_line}
*/5 * * * * ${CRON_RUN} Bin/worker_outbox.php >> /var/log/production-erp-mail.log 2>&1"
    # Statuts des boutiques, toutes les heures (comme l'ERP d'origine) : « W przygotowaniu » (liste de compléments) puis
    # réception des livraisons (statut 6, palettes) — Bin/shipments_retry.php --statuses ; system.auto_send = 0 : rien.
    poller_line="${poller_line}
0 * * * * ${CRON_RUN} Bin/shipments_retry.php --statuses >> /var/log/production-erp-mail.log 2>&1"
    # Prix des magasins et catalogue des réseaux franchisés, toutes les heures : compare avec l'ERP, en lecture seule — Bin/franchise_checks.php ;
    # aucune connexion active ou system.auto_send = 0 : rien.
    poller_line="${poller_line}
20 * * * * ${CRON_RUN} Bin/franchise_checks.php >> /var/log/production-erp-mail.log 2>&1"
  fi
  # E-mails : la copie contient de vraies adresses de clients, rien n'en part (log_only),
  # sauf choix explicite ERP_MAIL_MODE=redirect avec ERP_MAIL_REDIRECT_TO (recette).
  mail_mode="${ERP_MAIL_MODE:-log_only}"
  # [343] Décision du propriétaire versionnée (deploy/mail_live.cohabitation) : cohabitation → envoi réel.
  if [[ "$COHAB" == "1" && -f "$SRC/deploy/mail_live.cohabitation" ]]; then mail_mode="live"; fi
  # Cohabitation : base réelle de l'atelier — envoi réel possible, seulement sur demande explicite (ERP_MAIL_MODE=live).
  if [[ "$COHAB" == "1" && "$mail_mode" == "live" ]]; then :;
  else [[ "$mail_mode" == "redirect" || "$mail_mode" == "log_only" ]] || mail_mode="log_only"; fi
  [[ "$(envget MAIL_DELIVERY_MODE)" == "$mail_mode" ]] || set_env MAIL_DELIVERY_MODE "$mail_mode"
  [[ "$mail_mode" != "redirect" ]] || set_env MAIL_REDIRECT_TO "${ERP_MAIL_REDIRECT_TO:-}"
  # Toutes les 5 minutes : événements → messages, puis file d'envoi (selon le mode ci-dessus) ;
  # boîtes mail des utilisateurs (Poczta) : nouveaux messages.
  cat > /etc/cron.d/production-erp-mail <<CRON
# ERP /production — e-mails automatiques (écrit par apps/production/deploy/server.sh)
*/5 * * * * ${CRON_RUN} Bin/mail_dispatch.php >> /var/log/production-erp-mail.log 2>&1
*/5 * * * * ${CRON_RUN} Bin/user_mail_sync.php >> /var/log/production-erp-mail.log 2>&1
# Odpowiedzi na adresy ERP (accounting@, logistyka@, produkcja@ — Konfiguracja poczty e-mail)
*/5 * * * * ${CRON_RUN} Bin/communication_imap_sync.php >> /var/log/production-erp-mail.log 2>&1
# Prognoza 13 tygodni : gamy i sprzedaż sklepów z panelu TF Buddy (GET), raz w tygodniu (po poniedziałku 6:00)
10 6 * * * ${CRON_RUN} Bin/forecast_panel_read.php >> /var/log/production-erp-mail.log 2>&1
# Zadania stanowisk : zadania automatyczne (cron), zaliczenie po kreatorach, przypomnienia i przełożeni
*/5 * * * * ${CRON_RUN} Bin/task_cron.php >> /var/log/production-erp-mail.log 2>&1
# Boutiques des franchisés (si ce serveur s'en occupe : Ustawienia › Parametry, shops.collector) : commandes et réclamations toutes les 5 minutes, statuts des livraisons toutes les heures
${poller_line}
# HR : bilan des notes du mois à l'administrateur, le dernier jour du mois après 18 h (une fois)
5 18 * * * ${CRON_RUN} Bin/hr_month_summary.php >> /var/log/production-erp-mail.log 2>&1
# HR : rappel des follow-ups ouverts dans la cloche du responsable (à partir du terme), chaque matin
10 7 * * * ${CRON_RUN} Bin/hr_followups.php >> /var/log/production-erp-mail.log 2>&1
# HR : SMS « brak wejścia » (grafik tygodnia, karta pracownika) — chaque minute, un SMS par personne et par jour au plus
* * * * * ${CRON_RUN} Bin/hr_clock_reminder.php >> /var/log/production-erp-mail.log 2>&1
# Zdjęcia odzieży roboczej z odbić : kontrola AI (klucz Anthropic, wyłącznik clock.photo_ai) i usuwanie obrazów po clock.photo_days dniach
* * * * * ${CRON_RUN} Bin/clock_photo_check.php >> /var/log/production-erp-mail.log 2>&1
# [387] Rutyny poranne AI : propositions des assistants du pilote à leur heure (rien tant que ai.routines_enabled = 0 ; rien n'est envoyé)
*/10 * * * * ${CRON_RUN} Bin/ai_routines.php >> /var/log/production-erp-mail.log 2>&1
# [438] Różnice kursowe : kursy średnie NBP (tabela A, 10 ostatnich dni ; adres API w ustawieniu fx.nbp_api_url) — po publikacji tabeli
20 13 * * * ${CRON_RUN} Bin/fx_rates_fetch.php >> /var/log/production-erp-mail.log 2>&1
CRON
  chmod 644 /etc/cron.d/production-erp-mail
  touch /var/log/production-erp-mail.log && chown www-data:www-data /var/log/production-erp-mail.log
  # Journal des tâches : une semaine par fichier, 8 gardées (sinon il grossit sans fin).
  cat > /etc/logrotate.d/production-erp-mail <<'ROT'
/var/log/production-erp-mail.log {
  weekly
  maxsize 50M
  rotate 8
  compress
  delaycompress
  missingok
  notifempty
  create 0640 www-data www-data
}
ROT
  chmod 644 /etc/logrotate.d/production-erp-mail
  # Prognoza 13 tygodni : pierwszy odczyt panelu (tylko GET ; potem cron w poniedziałek) — błąd nie zatrzymuje wdrożenia.
  # Sous www-data comme le cron (11/12/2026) : lancé en root, il laissait un verrou que le cron ne pouvait plus ouvrir.
  if [[ "$PHP_DOCKER" == "1" ]]; then as_www=(env ERP_PHP_USER=www-data); else as_www=(runuser -u www-data --); fi
  ( cd "$ERP_TARGET/app" && timeout 300 "${as_www[@]}" "$PHPBIN" Bin/forecast_panel_read.php ) \
    || warn "Prognoza 13 tygodni : odczyt panelu TF Buddy nie udał się — przycisk « Odśwież z panelu » na stronie."

  if [[ "${ERP_TFB_DEMO:-}" == "1" ]]; then
    ( cd "$ERP_TARGET/app" && "$PHPBIN" Bin/tfb_seed_demo.php ${ERP_ENTREE_LIBRE:+--grant-admin="$ERP_ENTREE_LIBRE"} ) \
      || fail "Données de démonstration du module atelier en échec."
  fi
fi

# --- 6. Apache : Alias /production --------------------------------------
if grep -rlsE "^\s*Alias\s+${ERP_ALIAS}(\s|/)" /etc/apache2/sites-enabled /etc/apache2/conf-enabled \
     | grep -v "production-erp.conf" | grep -q .; then
  fail "Un autre site Apache utilise déjà ${ERP_ALIAS} : rien n'a été modifié."
fi
# Mot de passe navigateur (Basic Auth) : seule son empreinte bcrypt est dans le dépôt.
# Le serveur lui-même (127.0.0.1) passe sans, pour la recette ci-dessous.
if [[ -f "$HTPASSWD_SRC" ]]; then
  install -m 640 -o root -g www-data "$HTPASSWD_SRC" "$HTPASSWD"
  a2enmod auth_basic authn_file authz_user >/dev/null 2>&1 || true
  # REDIRECT_ERP_AUTHED : renvoi interne vers index.php / api.php posé par nos RewriteRule (E=ERP_AUTHED),
  # qui ne s'exécutent qu'APRÈS le contrôle du mot de passe de ce répertoire. Sans lui, Apache revérifiait
  # le mot de passe (bcrypt) sur le renvoi : deux contrôles par page et par appel (mesuré : +0,4 s chacun).
  # Le client ne peut pas poser cette variable (en-têtes → HTTP_*) ; sans mot de passe, tout reste 401.
  ACCESS="    AuthType Basic
    AuthName \"ERP test\"
    AuthUserFile ${HTPASSWD}
    <RequireAny>
        Require ip 127.0.0.1 ::1
        Require env REDIRECT_ERP_AUTHED
        Require valid-user
    </RequireAny>"
else
  rm -f "$HTPASSWD"
  ACCESS="    Require all granted"
fi
# [297] PHP en conteneur : les .php de l'ERP vont au php-fpm du conteneur (les autres sites gardent le PHP d'Apache).
FPM_HANDLER=""
if [[ "$PHP_DOCKER" == "1" ]]; then
  if ! apache2ctl -M 2>/dev/null | grep -q proxy_fcgi_module; then
    a2enmod proxy proxy_fcgi >/dev/null
    RESTART_APACHE=1; NEW_PHP_EXT=1
  fi
  FPM_HANDLER="    <FilesMatch \"\\.php\$\">
        SetHandler \"proxy:fcgi://${PHP_FPM_ADDR}\"
    </FilesMatch>"
fi
newconf="$(mktemp)"
# Fichiers statiques (CSS, JS, polices, images, libellés JSON) gardés par le navigateur : une page en
# charge ~33, et chacun redemandé à chaque page repasse par le contrôle du mot de passe (bcrypt) —
# mesuré : 12 à 16 s par page, appels coupés (« Failed to fetch »). 5 min sans requête, puis la copie
# locale sert tout de suite pendant que le navigateur vérifie en arrière-plan.
a2enmod headers >/dev/null 2>&1 || true
CACHE="    <IfModule mod_headers.c>
        <FilesMatch \"\\.(css|js|mjs|json|woff2?|ttf|otf|eot|svg|png|jpe?g|gif|webp|ico)\$\">
            Header set Cache-Control \"private, max-age=300, stale-while-revalidate=86400\"
        </FilesMatch>
    </IfModule>"
[[ -z "$FPM_HANDLER" ]] || CACHE="${CACHE}
${FPM_HANDLER}"
cat > "$newconf" <<APACHE
# ERP (apps/production de consultant_BO) — écrit par apps/production/deploy/server.sh
Alias ${ERP_ALIAS} ${ERP_TARGET}/app/public
<Directory ${ERP_TARGET}/app/public>
    Options -Indexes +FollowSymLinks
    AllowOverride None
${ACCESS}
${CACHE}
    RewriteEngine On
    RewriteBase ${ERP_ALIAS}/
    RewriteRule ^api/(.*)$ api.php [QSA,L,E=ERP_AUTHED:1]
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteRule ^(.*)$ index.php?url=\$1 [L,QSA,E=ERP_AUTHED:1]
</Directory>
APACHE
if ! cmp -s "$newconf" "$APACHE_CONF"; then
  cp "$newconf" "$APACHE_CONF"
  RESTART_APACHE=1
fi
rm -f "$newconf"
a2enmod rewrite >/dev/null 2>&1 || true
if [[ ! -e /etc/apache2/conf-enabled/production-erp.conf ]]; then
  a2enconf production-erp >/dev/null
  RESTART_APACHE=1
fi
if [[ "${RESTART_APACHE:-0}" == "1" ]]; then
  if ! apache2ctl configtest >/dev/null 2>&1; then
    a2disconf production-erp >/dev/null 2>&1 || true
    fail "Configuration Apache refusée (apache2ctl configtest) : ${ERP_ALIAS} désactivé, le reste du serveur est intact."
  fi
  if [[ "${NEW_PHP_EXT:-0}" == "1" ]]; then systemctl restart apache2; else systemctl reload apache2; fi
fi
# PHP en conteneur : php-fpm relit le code livré (cache opcache vidé).
[[ "$PHP_DOCKER" != "1" ]] || docker kill -s USR2 erp-production-php >/dev/null 2>&1 || true

# --- 7. Recette locale ---------------------------------------------------
body="$(mktemp)"
code="$(curl -s -o "$body" -w '%{http_code}' "http://127.0.0.1${ERP_ALIAS}/" || true)"
if [[ ! -f "$IMPORT_OK" ]]; then
  log "Recette sautée : la base n'est pas encore importée."
elif [[ "$code" == "200" ]] && grep -qE 'name="password"|>Entrer<|>Wejdź<' "$body"; then
  code2="$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1${ERP_ALIAS}/client-orders" || true)"
  [[ "$code2" == "302" ]] || fail "${ERP_ALIAS}/client-orders sans session répond HTTP ${code2} (302 attendu)."
  if [[ -n "$ERP_ENTREE_LIBRE" ]]; then
    jar="$(mktemp)"
    code3="$(curl -s -c "$jar" -b "$jar" -o /dev/null -w '%{http_code}' -X POST "http://127.0.0.1${ERP_ALIAS}/" || true)"
    code4="$(curl -s -b "$jar" -o /dev/null -w '%{http_code}' "http://127.0.0.1${ERP_ALIAS}/client-orders" || true)"
    rm -f "$jar"
    [[ "$code3" == "302" && "$code4" == "200" ]] \
      || fail "Bouton « Entrer » : POST ${code3} puis /client-orders ${code4} (302 puis 200 attendus)."
    log "Recette OK : le bouton « Entrer » ouvre l'ERP."
  fi
  # API du module atelier : description publique, refus sans jeton, connexion puis lecture.
  api="http://127.0.0.1${ERP_ALIAS}/api/v1/production"
  c1="$(curl -s -o /dev/null -w '%{http_code}' "$api/openapi.json" || true)"
  c2="$(curl -s -o /dev/null -w '%{http_code}' "$api/referentiels/groups" || true)"
  [[ "$c1" == "200" && "$c2" == "401" ]] || fail "API atelier : openapi.json ${c1} (200 attendu), groupes sans jeton ${c2} (401 attendu)."
  pwfile="$ERP_IMPORT_DIR/MOTS_DE_PASSE_ERP.txt"
  if [[ -n "$ERP_ENTREE_LIBRE" && "${ERP_TFB_DEMO:-}" == "1" && -f "$pwfile" ]]; then
    upass="$(awk -F '\t' -v l="$ERP_ENTREE_LIBRE" '$1 == l {print $2; exit}' "$pwfile")"
    login_json="$("$PHPBIN" -r 'echo json_encode(["login" => $argv[1], "password" => $argv[2]]);' "$ERP_ENTREE_LIBRE" "$upass")"
    token="$(curl -s -X POST -H 'Content-Type: application/json' --data-binary @- "$api/auth/login" <<<"$login_json" \
      | "$PHPBIN" -r 'echo json_decode(stream_get_contents(STDIN), true)["data"]["access_token"] ?? "";')"
    [[ -n "$token" ]] || fail "API atelier : connexion du compte ${ERP_ENTREE_LIBRE} refusée."
    groups="$(curl -s -H "X-Access-Token: $token" "$api/referentiels/groups" \
      | "$PHPBIN" -r 'echo count(json_decode(stream_get_contents(STDIN), true)["data"] ?? []);')"
    [[ "$groups" -ge 6 ]] || fail "API atelier : ${groups} groupe(s) lu(s), 6 attendus."
    log "Recette OK : API atelier (connexion JWT, ${groups} groupes de production)."
  fi
  log "Recette OK : page de connexion servie, pages protégées. ERP disponible sur ${ERP_URL}/"
else
  head -c 600 "$body"; echo
  fail "${ERP_ALIAS}/ répond HTTP ${code} sans page de connexion."
fi
rm -f "$body"

# --- 8. Diagnostic de performance (lecture seule, n'arrête jamais la livraison) ----
# CPU, mémoire, OPcache du PHP d'Apache, mémoire MySQL et temps de génération de quelques pages lourdes mesurés sur
# le serveur lui-même (sans le réseau), pour suivre l'effet des index et des réécritures de requêtes.
perf_diag() {
  log "Diagnostic performance : $(nproc 2>/dev/null || echo '?') CPU, charge $(cut -d' ' -f1-3 /proc/loadavg 2>/dev/null || echo '?'), mémoire $(free -m 2>/dev/null | awk '/^Mem:/ {print $3 " / " $2 " Mo utilisés, " $7 " Mo disponibles"}')."
  local ini="/etc/php/${APV:-x}/apache2"
  [[ -d "$ini" ]] || ini="/etc/php/${APV:-x}/fpm"
  local oc ocmod="absent"
  oc="$(grep -hsE '^\s*opcache\.(enable|memory_consumption|validate_timestamps|revalidate_freq|max_accelerated_files)\s*=' "$ini/php.ini" "$ini"/conf.d/*.ini 2>/dev/null | tr -s ' ' | paste -sd ';' - || true)"
  ls "$ini"/conf.d/ 2>/dev/null | grep -q opcache && ocmod="chargé"
  log "PHP ${APV:-?} (Apache) : module OPcache ${ocmod} ; réglages : ${oc:-valeurs par défaut}."
  log "Swap : $(free -m 2>/dev/null | awk '/^Swap:/ {print $3 " / " $2 " Mo utilisés"}')."
  # Mémoire par programme (somme des processus, Mo) : qui occupe la RAM d'un serveur à 1 Go.
  log "Mémoire par programme : $(ps -eo rss=,comm= 2>/dev/null | awk '{m[$2] += $1} END {for (c in m) printf "%d %s\n", m[c] / 1024, c}' | sort -rn | head -6 | awk '{printf "%s %s Mo ; ", $2, $1}')"
  local my
  my="$("${ADMIN[@]}" -N -e "SELECT CONCAT('MySQL ', @@version, ' : buffer pool ', ROUND(@@innodb_buffer_pool_size/1048576), ' Mo, tmp_table ', ROUND(@@tmp_table_size/1048576), ' Mo, flush_log_at_trx_commit ', @@innodb_flush_log_at_trx_commit, ', performance_schema ', @@performance_schema, ', max_connections ', @@max_connections, ', base ${ERP_DB_NAME} ', (SELECT ROUND(SUM(data_length + index_length)/1048576) FROM information_schema.tables WHERE table_schema = '${ERP_DB_NAME}'), ' Mo, toutes les bases ', (SELECT ROUND(SUM(data_length + index_length)/1048576) FROM information_schema.tables), ' Mo')" 2>/dev/null || true)"
  [[ -n "$my" ]] && log "$my"
  # Temps SQL pur (sans PHP) de trois agrégats lourds : ventes WDT 18 mois par mois et produit, stock par état,
  # registre des mouvements — pour séparer le coût de la base de celui du calcul PHP.
  local q t0 label out=""
  for label in ventes stock registre; do
    case "$label" in
      ventes) q="SELECT LEFT(w.established_date, 7) AS ym, p.id_product, SUM(p.quantity), MAX(CAST(p.name AS CHAR(255))) FROM document_wdt w JOIN document_wdt_product p ON p.id_document_wdt = w.id WHERE w.established_date >= CURDATE() - INTERVAL 18 MONTH GROUP BY ym, p.id_product" ;;
      stock) q="SELECT id_product, COUNT(*) FROM carton_stock WHERE status IN (1, 2) GROUP BY id_product" ;;
      registre) q="SELECT id_product, SUM(date_add < CURDATE() - INTERVAL 30 DAY), SUM(status = 3 AND date_pallet >= CURDATE() - INTERVAL 30 DAY) FROM carton_stock GROUP BY id_product" ;;
    esac
    t0="$(date +%s%N)"
    "${ADMIN[@]}" -N "${ERP_DB_NAME}" -e "$q" >/dev/null 2>&1 || true
    out+=" ${label} $(( ($(date +%s%N) - t0) / 1000000 )) ms ;"
  done
  log "Temps SQL pur :${out%;}"
  if [[ -n "$ERP_ENTREE_LIBRE" ]]; then
    local jar p t out=""
    jar="$(mktemp)"
    curl -s -c "$jar" -b "$jar" -o /dev/null -X POST "http://127.0.0.1${ERP_ALIAS}/" || true
    for p in /today /dashboard /dashboard/monthly /finances/sales-analytics /workshop/stock-movements /purchasing /finances/clients /client-orders; do
      t="$(curl -s -b "$jar" -o /dev/null -w '%{time_starttransfer}' "http://127.0.0.1${ERP_ALIAS}${p}" || echo '?')"
      out+=" ${p} ${t} s ;"
    done
    rm -f "$jar"
    log "Temps serveur des pages (sans réseau) :${out%;}"
  fi
}
perf_diag || true

# Asystent AI [196] : la bibliothèque Anthropic se charge-t-elle avec le PHP du serveur, et le serveur joint-il
# api.anthropic.com ? Appel avec une fausse clé : « refusée (401) » = réseau, TLS et SDK en ordre. Aucune vraie clé
# n'est lue ni affichée ; on dit seulement si une clé est enregistrée dans Ustawienia › Asystent AI (et quand).
ai_diag() {
  local out saved
  out="$(cd "$ERP_TARGET/app/public" && timeout 40 "$PHPBIN" -r '
    require "vendor/autoload.php";
    try {
      $c = new Anthropic\Client(apiKey: "sk-ant-diag-0000000000000000000000", requestOptions: Anthropic\RequestOptions::with(maxRetries: 0,
        transporter: new GuzzleHttp\Client(["timeout" => 20, "connect_timeout" => 10])));
      $c->models->list(limit: 1);
      echo "réponse inattendue (fausse clé acceptée)";
    } catch (Anthropic\Core\Exceptions\AuthenticationException $e) { echo "OK : api.anthropic.com joint, fausse clé refusée (401)";
    } catch (Anthropic\Core\Exceptions\APIConnectionException $e) { echo "ÉCHEC réseau : " . substr($e->getMessage(), 0, 160);
    } catch (Throwable $e) { echo "ÉCHEC " . get_class($e) . " : " . substr($e->getMessage(), 0, 160); }
  ' 2>&1 | tail -c 400)" || out="ÉCHEC (PHP) ${out}"
  log "Asystent AI — PHP $("$PHPBIN" -r 'echo PHP_VERSION;') + SDK Anthropic : ${out}"
  saved="$("${ADMIN[@]}" -N "${ERP_DB_NAME}" -e "SELECT CONCAT('oui, enregistrée le ', updated_at) FROM n_app_secret WHERE code = 'anthropic_api_key'" 2>/dev/null || true)"
  log "Asystent AI — clé Anthropic dans Ustawienia : ${saved:-non}"
}
ai_diag || true

# Fin de livraison (11/12/2026) : les commandes PHP lancées en root plus haut (migrations, mots de passe, démo) ont pu
# créer un journal dans App/Log ; on le rend à www-data, comme le dossier, pour que l'ERP puisse continuer d'y écrire.
chown -R www-data:www-data "$ERP_TARGET/app/App/Log" 2>/dev/null || true
