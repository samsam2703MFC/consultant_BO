#!/usr/bin/env bash
#
# Déploiement du Cockpit CEO sur le serveur (Apache + PHP + MySQL du panel).
# Reproduit docs/DEPLOIEMENT.md. À exécuter EN ROOT SUR LE SERVEUR cible,
# depuis un checkout du dépôt (branche main) :
#
#   sudo bin/deploy.sh
#
# Identifiants MySQL : ceux du panel consultant (son config/db.local.php).
#   - fournis en variables d'env  COCKPIT_DB_USER / COCKPIT_DB_PASSWORD  → utilisés ;
#   - sinon lus automatiquement depuis le config du panel sur le serveur ;
#   - sinon config.php est laissé en modèle à compléter (l'API renverra 503).
#
# Aucun secret n'est stocké dans ce script ni committé : config/config.php
# est hors Git (.gitignore).
set -euo pipefail

# --- Paramètres (surchargeables par l'environnement) ---------------------
TARGET_DIR="${TARGET_DIR:-/var/www/consulant_bo}"      # dépôt complet, hors webroot
ALIAS_PATH="${ALIAS_PATH:-/consulant_bo}"              # URL servie par Apache
PUBLIC_BASE="${PUBLIC_BASE:-http://185.180.206.46${ALIAS_PATH}}"
LOCAL_BASE="http://127.0.0.1${ALIAS_PATH}"            # recette locale (loopback)

COCKPIT_DB_HOST="${COCKPIT_DB_HOST:-127.0.0.1}"
COCKPIT_DB_PORT="${COCKPIT_DB_PORT:-3306}"
COCKPIT_DB_NAME="${COCKPIT_DB_NAME:-atelierby_db}"
COCKPIT_DB_USER="${COCKPIT_DB_USER:-}"
COCKPIT_DB_PASSWORD="${COCKPIT_DB_PASSWORD:-}"
COCKPIT_PWA_BASE="${COCKPIT_PWA_BASE:-http://185.180.206.46/pwa_consultant}"
# Le « Retour au cockpit » du rail du module Formation (/formation/, servi à la racine) : l'adresse du cockpit,
# écrite dans config.php (cockpitUrl) et rendue par GET /formation/config.
COCKPIT_URL="${COCKPIT_URL:-${ALIAS_PATH}/}"
# L'espace boutique du Marketing (dépôt marketing, servi à /marketing/franchise/ sur le même serveur) : l'entrée
# « Calendrier des posts ↗ » du rail du dashboard franchisé, écrite dans config.php (espaceBoutiqueUrl), rendue par GET /meta.
COCKPIT_ESPACE_BOUTIQUE_URL="${COCKPIT_ESPACE_BOUTIQUE_URL:-/marketing/franchise/}"
# L'API du Marketing, appelée de serveur à serveur (Mon catalogue, Réseaux sociaux du dashboard franchisé, 15/11/2026) :
# même serveur, donc en local par défaut. Écrite dans config.php (marketingApi) ; la clé mar_api_url d'erp_cles prime.
COCKPIT_MARKETING_API="${COCKPIT_MARKETING_API:-http://127.0.0.1/marketing/api}"
# La page du Marketing ouverte par le sélecteur des portails (12/12/2026) : l'application est servie par l'adresse du
# serveur (pas encore sous le nom de domaine) ; à changer ici le jour où elle l'est. Écrite dans config.php (marketingPage).
COCKPIT_MARKETING_PAGE="${COCKPIT_MARKETING_PAGE:-http://185.180.206.46/marketing/}"

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# Le dépôt en quatre domaines (réorganisation du 19/11/2026) : ce script vit dans shared/bin, la racine est deux
# niveaux plus haut. Sur le serveur, TARGET_DIR reprend la même disposition (shared/, marketing/, formation/,
# consultant/, panel/, pilotage-reseau/), et TARGET_DIR/public est le site ASSEMBLÉ (shared/bin/assembler_public.php) :
# des liens vers le public/ de chaque domaine, et les fichiers déposés (uploads/), qui ne bougent pas.
REPO_SRC="$(cd "$SCRIPT_DIR/../.." && pwd)"
DOMAINES_CODE="shared marketing formation consultant panel commercial trooper invest"

log()  { printf '\033[1;34m[deploy]\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33m[deploy]\033[0m %s\n' "$*"; }

# Fichier d'env optionnel (identifiants passés hors ligne de commande).
if [[ -f "$REPO_SRC/.deployenv" ]]; then
  # shellcheck disable=SC1091
  set -a; . "$REPO_SRC/.deployenv"; set +a
  COCKPIT_DB_USER="${COCKPIT_DB_USER:-}"
  COCKPIT_DB_PASSWORD="${COCKPIT_DB_PASSWORD:-}"
fi

# --- 0. Disque -------------------------------------------------------------
# Un disque plein casse tout (apt, MySQL, sessions PHP : l'API répond 503). Relevé à chaque livraison ;
# à 90 % ou plus, ménage sans toucher aux données (bin/menage_disque.sh : caches, journaux tournés,
# images Docker inutilisées, binlogs MySQL de plus de 3 jours…), puis relance de MySQL s'il refusait
# les connexions. Sous 300 Mo libres après le ménage, la livraison s'arrête AVANT de copier quoi que ce
# soit : le site garde sa version précédente, au lieu d'une copie à moitié écrite.
libre_disque="$(bash "$REPO_SRC/shared/bin/menage_disque.sh" --seuil 90 --mysql | tee /dev/stderr | sed -n 's/^LIBRE_MO=//p' | tail -1)"
if [[ -n "$libre_disque" && "$libre_disque" -lt 300 ]]; then
  warn "Déploiement interrompu : ${libre_disque} Mo libres sur / après le ménage — il en faut 300."
  warn "Libérer de la place sur le serveur (docs/DEPLOIEMENT.md › « Disque plein »), puis relancer la livraison."
  exit 1
fi

# --- 1. Prérequis (sans perturber le panel déjà en place) ----------------
log "Vérification des prérequis…"
export DEBIAN_FRONTEND=noninteractive
# apt-get qui ATTEND le verrou (unattended-upgrades / apt daily le tiennent
# souvent quelques minutes sur un serveur Ubuntu) au lieu d'échouer aussitôt.
aptget() { apt-get -o DPkg::Lock::Timeout=600 "$@"; }
# Un état dpkg à moitié configuré (installation interrompue, dépendances non
# satisfaites) fait échouer TOUTE installation suivante, y compris celle des
# modules PHP dont dépend le cockpit. On répare d'abord, sans bruit ni échec.
dpkg --configure -a >/dev/null 2>&1 || true
aptget -f install -y -qq >/dev/null 2>&1 || true
need=()
command -v apache2ctl >/dev/null 2>&1 || command -v apachectl >/dev/null 2>&1 || need+=(apache2)
command -v php       >/dev/null 2>&1 || need+=(php-cli)
php -m 2>/dev/null | grep -qi '^pdo_mysql$' || need+=(php-mysql)
command -v rsync     >/dev/null 2>&1 || need+=(rsync)
command -v curl      >/dev/null 2>&1 || need+=(curl)
# GD dessine les repères sur les photos des rapports ; wkhtmltopdf (+ xvfb,
# le build Ubuntu n'est pas headless) rend le PDF téléchargeable.
php -m 2>/dev/null | grep -qi '^gd$' || need+=(php-gd)
command -v wkhtmltopdf >/dev/null 2>&1 || need+=(wkhtmltopdf xvfb)
# Les pages « Document de transfert » du rapport du mois de TF Buddy, refaites au gabarit (04/12/2026,
# panel/src/rapport_transferts.php) : lire le texte du PDF, le couper et le recoudre.
command -v pdfunite >/dev/null 2>&1 || need+=(poppler-utils)
# Trooper : les visuels des posts (SVG au design system → PNG, polices de trooper/visuel/polices).
command -v rsvg-convert >/dev/null 2>&1 || need+=(librsvg2-bin)
if [[ ${#need[@]} -gt 0 ]]; then
  log "Paquets manquants : ${need[*]} (attente du verrou apt si nécessaire, max 10 min)…"
  if ! aptget update -qq; then
    warn "apt-get update a échoué (verrou ?) — tentative d'installation sur le cache existant."
  fi
  aptget install -y -qq "${need[@]}" >/dev/null
else
  log "Tous les prérequis sont déjà présents (aucune installation)."
fi

# wkhtmltopdf CORRIGÉ : celui des dépôts (Qt non corrigé) annonce lui-même
# ignorer --print-media-type et tous les --footer-* — les PDF des rapports
# sortaient sans pied de page ni pagination, et aucune astuce HTML n'y supplée
# (un élément en position fixe n'est peint que sur la dernière page, un <thead>
# que sur la première). La version corrigée s'installe à côté, dans
# /usr/local/bin, et ne remplace pas le paquet du système.
if /usr/local/bin/wkhtmltopdf --version 2>/dev/null | grep -q 'patched qt'; then
  log "wkhtmltopdf corrigé déjà installé ($(/usr/local/bin/wkhtmltopdf --version 2>/dev/null | head -1))."
else
  CODE="$(. /etc/os-release 2>/dev/null && echo "${VERSION_CODENAME:-jammy}")"
  WKDEB="/tmp/wkhtmltox-${CODE}.deb"
  WKURL="https://github.com/wkhtmltopdf/packaging/releases/download/0.12.6.1-3/wkhtmltox_0.12.6.1-3.${CODE}_amd64.deb"
  log "Installation de wkhtmltopdf corrigé (${CODE}) — pied de page des PDF…"
  if curl -fsSL --max-time 120 -o "$WKDEB" "$WKURL"; then
    # apt d'abord (il résout les dépendances d'un .deb local : xfonts-75dpi,
    # xfonts-base…), au besoin après un rafraîchissement des index, puis dpkg
    # suivi de `apt -f install` en dernier ressort. La sortie est conservée :
    # une installation refusée sans motif ne se diagnostique pas.
    WKLOG=/tmp/wkhtmltox-install.log
    if ! aptget install -y -qq "$WKDEB" >"$WKLOG" 2>&1; then
      aptget update -qq >>"$WKLOG" 2>&1 || true
      # Pas de `dpkg -i` en secours : il installe sans les dépendances et
      # laisse le gestionnaire de paquets cassé — c'est ce qui a fait échouer
      # le déploiement suivant (php-mysql et php-gd devenus non installables).
      aptget install -y -qq "$WKDEB" >>"$WKLOG" 2>&1 || true
    fi
    /usr/local/bin/wkhtmltopdf --version 2>/dev/null | grep -q 'patched qt' \
      || warn "wkhtmltopdf corrigé : installation refusée — $(tail -n 3 "$WKLOG" 2>/dev/null | tr '\n' ' ')"
    rm -f "$WKDEB"
  else
    warn "wkhtmltopdf corrigé : téléchargement impossible (${CODE}) — les PDF sortiront sans pied de page."
  fi
  /usr/local/bin/wkhtmltopdf --version 2>/dev/null | grep -q 'patched qt' \
    && log "wkhtmltopdf corrigé actif." \
    || warn "wkhtmltopdf corrigé absent — repli sur le build du système."
fi
# mod_rewrite requis par le .htaccess (idempotent ; ne touche pas au SAPI PHP).
a2enmod rewrite >/dev/null 2>&1 || true
# mod_headers porte l'en-tete de revalidation des fichiers JS/CSS : sans lui le
# navigateur garde l'ancienne version apres une livraison.
a2enmod headers >/dev/null 2>&1 || true

# --- 1 bis. Syntaxe : refuser de livrer du code qui ne se charge pas -----
# Le navigateur charge assets/js/*.js comme des MODULES ES. `node --check` sur
# un fichier .js le lit comme un script, mode dans lequel il a déjà laissé
# passer une erreur qui rendait l'application muette en ligne (un accent grave
# dans un commentaire, DANS un littéral de gabarit : il refermait le littéral).
# On vérifie donc en mode module — la copie en .mjs est ce qui l'impose — et on
# arrête le déploiement plutôt que de servir un écran de chargement infini.
if command -v node >/dev/null 2>&1; then
  log "Vérification de la syntaxe des modules JS…"
  jstmp="$(mktemp -d)"
  jsko=0
  for f in "$REPO_SRC"/*/public/assets/js/*.js; do
    cp "$f" "$jstmp/$(basename "${f%.js}").mjs"
    if ! node --check "$jstmp/$(basename "${f%.js}").mjs"; then
      warn "SYNTAXE : $(basename "$f") ne se charge pas comme module ES."
      jsko=1
    fi
  done
  rm -rf "$jstmp"
  if [[ $jsko -ne 0 ]]; then
    warn "Déploiement interrompu : corrigez la syntaxe avant de livrer."
    exit 1
  fi
  log "Modules JS : syntaxe correcte."
else
  warn "node absent : syntaxe JS non vérifiée avant livraison."
fi
for d in $DOMAINES_CODE; do for f in "$REPO_SRC/$d"/src/*.php "$REPO_SRC/$d"/public/api/*.php; do
  [[ -e "$f" ]] || continue
  php -l "$f" >/dev/null || { warn "SYNTAXE PHP : $f"; exit 1; }
done; done

# --- 2. Fichiers ---------------------------------------------------------
log "Copie du dépôt vers $TARGET_DIR (hors webroot ; public/ sera assemblé puis aliasé)…"
mkdir -p "$TARGET_DIR"
# Passage à la disposition en domaines : le config.php de l'ancienne disposition (config/config.php) suit le code dans
# shared/config/ AVANT la copie, qui l'effacerait sinon ; un lien garde l'ancien chemin pour qui le lit encore.
if [[ -f "$TARGET_DIR/config/config.php" && ! -L "$TARGET_DIR/config/config.php" && ! -f "$TARGET_DIR/shared/config/config.php" ]]; then
  mkdir -p "$TARGET_DIR/shared/config"
  cp -p "$TARGET_DIR/config/config.php" "$TARGET_DIR/shared/config/config.php"
  log "config.php repris de l'ancienne disposition vers shared/config/config.php."
fi
# /public (le site assemblé et ses fichiers déposés) et /var (dossier privé local) ne viennent pas du dépôt : exclus,
# donc jamais effacés par --delete. La copie de l'ERP (pilotage-reseau/apps/production) a sa propre livraison, et
# l'application Marketing aussi (marketing/app, entrée dans le dépôt le 09/12/2026 : .github/workflows/marketing-ci.yml).
rsync -a --delete \
  --exclude '.git' --exclude 'shared/config/config.php' --exclude '/config/config.php' \
  --exclude 'node_modules' --exclude '.deployenv' \
  --exclude '/public' --exclude '/var' \
  --exclude 'pilotage-reseau/apps/production' \
  --exclude '/marketing/app' \
  "$REPO_SRC/" "$TARGET_DIR/"
mkdir -p "$TARGET_DIR/config"
ln -sfn ../shared/config/config.php "$TARGET_DIR/config/config.php"
# Le site public : un lien par page vers son domaine, aux mêmes adresses qu'avant ; uploads/ et assistant/uploads/
# ne sont jamais touchés.
php "$TARGET_DIR/shared/bin/assembler_public.php" "$TARGET_DIR/public" --racine "$TARGET_DIR" | while IFS= read -r l; do log "$l"; done

# Photos annexées au planogramme : elles vivent HORS du dépôt et doivent
# survivre au déploiement. Sans cette exclusion, `rsync --delete` les effacerait
# à chaque livraison — une photo de comptoir perdue sans que rien ne le dise.
mkdir -p "$TARGET_DIR/public/uploads/plano"
mkdir -p "$TARGET_DIR/public/uploads/visites"
mkdir -p "$TARGET_DIR/public/uploads/reclamations"
mkdir -p "$TARGET_DIR/public/uploads/social"     # visuels des posts (portail Marketing → Publier)
# Vignettes 640 px de la tablette des vendeuses (src/tablette.php) : sous
# uploads/, donc protégées du rsync --delete par la même exclusion.
mkdir -p "$TARGET_DIR/public/uploads/tablette"
# Photos types des rayons (src/rayons_photos.php) : le comptoir attendu.
mkdir -p "$TARGET_DIR/public/uploads/rayons"
# Photos des étapes des SOP envoyées par l'assistant de création (src/sop.php, 06/11/2026) : servies par l'API.
mkdir -p "$TARGET_DIR/public/uploads/sop"
chown -R www-data:www-data "$TARGET_DIR/public/uploads"
chmod -R u+rwX,g+rX "$TARGET_DIR/public/uploads"

# Le dossier privé (30/10/2026) : hors du site web et hors du dépôt, la livraison n'y touche pas. Il garde la clé
# qui chiffre le profil des employés et les photos chiffrées de leur carte d'identité (src/profil_employe.php).
# Perdre profil.key rend ces données illisibles : il se sauvegarde avec la base.
mkdir -p /var/lib/consulant_bo/prive/cartes
# Trooper (28/11/2026) : les copies des dépôts GitHub et le journal de ses sous-agents (prive/trooper, à www-data).
mkdir -p /var/lib/consulant_bo/prive/trooper
# L'audio des visites à rapport automatique (10/12/2026, consultant/src/visites_audio.php) : les tranches reçues de la
# tablette, une visite par dossier ; effacées dès la transcription faite, au plus tard après visitesAudioJours (7 jours).
mkdir -p /var/lib/consulant_bo/prive/visites-audio
# La clé maître du module RH / Dimona (01/11/2026) : tirée une fois, ici, pour qu'elle appartienne à www-data
# (l'API et le cron du module tournent sous www-data ; une clé créée par root leur serait illisible). Elle
# chiffre les clés privées des certificats, les NISS et les jetons ONSS : elle se sauvegarde avec la base.
# HR_DIMONA_MASTER_KEY, si elle est fournie, prime sur ce fichier.
if [[ ! -s /var/lib/consulant_bo/prive/hr_dimona.key ]]; then
  ( umask 077; head -c 32 /dev/urandom | base64 > /var/lib/consulant_bo/prive/hr_dimona.key )
fi
chown -R www-data:www-data /var/lib/consulant_bo/prive
chmod 700 /var/lib/consulant_bo/prive /var/lib/consulant_bo/prive/cartes /var/lib/consulant_bo/prive/trooper /var/lib/consulant_bo/prive/visites-audio
# Le parent doit se TRAVERSER (x) pour que www-data atteigne prive/ : créé par root, /var/lib/consulant_bo ne
# l'était pas (mesuré le 01/11/2026 — le module RH, en ligne de commande sous www-data comme sous Apache, n'y
# accédait pas). 711 : on passe, on ne liste pas ; prive/ reste 700 à www-data.
chmod 711 /var/lib/consulant_bo
chmod 600 /var/lib/consulant_bo/prive/hr_dimona.key

# Visuels des campagnes de l'assistant : même règle que les photos plano.
mkdir -p "$TARGET_DIR/public/assistant/uploads"
chown -R www-data:www-data "$TARGET_DIR/public/assistant/uploads"
chmod -R u+rwX,g+rX "$TARGET_DIR/public/assistant/uploads"

# --- 3. Identifiants MySQL du panel -------------------------------------
if [[ -z "$COCKPIT_DB_USER" || -z "$COCKPIT_DB_PASSWORD" ]]; then
  log "Identifiants MySQL non fournis — lecture du config du panel…"
  PANEL_CFG="$(find /var/www -maxdepth 6 -name 'db.local.php' -path '*pwa_consultant*' 2>/dev/null | head -1 || true)"
  if [[ -n "$PANEL_CFG" ]]; then
    log "Config panel : $PANEL_CFG"
    JSON="$(php "$REPO_SRC/shared/bin/extract_panel_db.php" "$PANEL_CFG" 2>/dev/null || echo '{}')"
    getf() { php -r '$j=json_decode(stream_get_contents(STDIN),true)?:[];echo $j[$argv[1]]??"";' "$1" <<<"$JSON"; }
    [[ -z "$COCKPIT_DB_USER"     ]] && COCKPIT_DB_USER="$(getf user)"
    [[ -z "$COCKPIT_DB_PASSWORD" ]] && COCKPIT_DB_PASSWORD="$(getf password)"
    h="$(getf host)"; [[ -n "$h" ]] && COCKPIT_DB_HOST="$h"
    p="$(getf port)"; [[ -n "$p" ]] && COCKPIT_DB_PORT="$p"
    n="$(getf name)"; [[ -n "$n" ]] && COCKPIT_DB_NAME="$n"
    if [[ -n "$COCKPIT_DB_USER" ]]; then
      log "Identifiants extraits : user=$COCKPIT_DB_USER host=$COCKPIT_DB_HOST db=$COCKPIT_DB_NAME (mot de passe masqué)"
    else
      warn "Extraction infructueuse — renseignez COCKPIT_DB_USER/PASSWORD."
    fi
  else
    warn "Config panel introuvable sous /var/www — renseignez COCKPIT_DB_USER/PASSWORD."
  fi
fi

# La clé maître du module RH passe par config.php (01/11/2026) : sous Apache, PHP n'atteint pas le dossier
# privé (mesuré en ligne : « aucun dossier privé où écrire »), alors qu'il lit config.php comme le mot de passe
# MySQL. Le fichier du dossier privé reste la référence, que root relit à chaque livraison. Un secret
# HR_DIMONA_MASTER_KEY, s'il est fourni, prime — et doit alors rester le même d'une livraison à l'autre.
if [[ -z "${HR_DIMONA_MASTER_KEY:-}" && -s /var/lib/consulant_bo/prive/hr_dimona.key ]]; then
  HR_DIMONA_MASTER_KEY="$(tr -d '\n\r ' < /var/lib/consulant_bo/prive/hr_dimona.key)"
  export HR_DIMONA_MASTER_KEY
  log "Module RH : clé maître reprise du dossier privé pour config.php (non affichée)."
fi

# Le code de gestion des tablettes des magasins (Manuel du réseau › Tablettes, lot 6 du 06/11/2026) : les routes de
# gestion l'exigent (en-tête X-Code-Gestion), l'API n'ayant pas de connexion ici (`auth` => false). Le secret
# TABLETTES_CODE (GitHub → .deployenv) prime ; sinon le fichier privé que root garde sur le serveur. Ni l'un ni
# l'autre : la clé reste vide et la gestion des tablettes est ouverte sans code (client, 06/11/2026). Jamais
# affiché.
if [[ -z "${TABLETTES_CODE:-}" && -s /var/lib/consulant_bo/prive/tablettes_code ]]; then
  TABLETTES_CODE="$(tr -d '\n\r' < /var/lib/consulant_bo/prive/tablettes_code)"
fi
if [[ -n "${TABLETTES_CODE:-}" ]]; then
  export TABLETTES_CODE
  log "Tablettes : code de gestion posé dans config.php (non affiché)."
else
  log "Tablettes : aucun code de gestion (TABLETTES_CODE ou /var/lib/consulant_bo/prive/tablettes_code) — la gestion des tablettes est ouverte sans code (décision du client, 06/11/2026)."
fi

# L'accès à l'API (13/11/2026, src/acces.php) : l'API demande une session (siège ou magasin). La recette de
# cette livraison (les curl en loopback plus bas) passe avec une clé tirée au hasard ici, à chaque livraison, posée
# dans config.php (`accesRecette`) et envoyée dans l'en-tête X-Recette. Jamais affichée ; la suivante la remplace.
ACCES_RECETTE="$(openssl rand -hex 24 2>/dev/null || head -c 24 /dev/urandom | od -An -tx1 | tr -d ' \n')"
export ACCES_RECETTE

# --- 4. config/config.php (génération sûre via var_export) ---------------
CFG="$TARGET_DIR/shared/config/config.php"
if [[ -n "$COCKPIT_DB_USER" && -n "$COCKPIT_DB_PASSWORD" ]]; then
  log "Écriture de config/config.php…"
  umask 027
  COCKPIT_DB_HOST="$COCKPIT_DB_HOST" COCKPIT_DB_PORT="$COCKPIT_DB_PORT" \
  COCKPIT_DB_NAME="$COCKPIT_DB_NAME" COCKPIT_DB_USER="$COCKPIT_DB_USER" \
  COCKPIT_DB_PASSWORD="$COCKPIT_DB_PASSWORD" COCKPIT_PWA_BASE="$COCKPIT_PWA_BASE" \
  COCKPIT_URL="$COCKPIT_URL" COCKPIT_ESPACE_BOUTIQUE_URL="$COCKPIT_ESPACE_BOUTIQUE_URL" COCKPIT_MARKETING_API="$COCKPIT_MARKETING_API" COCKPIT_MARKETING_PAGE="$COCKPIT_MARKETING_PAGE" \
  php -r '
    $cfg = [
      "db" => [
        "host"     => getenv("COCKPIT_DB_HOST"),
        "port"     => getenv("COCKPIT_DB_PORT"),
        "name"     => getenv("COCKPIT_DB_NAME"),
        "user"     => getenv("COCKPIT_DB_USER"),
        "password" => getenv("COCKPIT_DB_PASSWORD"),
        "charset"  => "utf8mb4",
      ],
      "pwaBase" => getenv("COCKPIT_PWA_BASE") ?: null,
      // Module Formation : l’adresse du « Retour au cockpit » de son rail (GET /formation/config).
      "cockpitUrl" => getenv("COCKPIT_URL") ?: null,
      // Dashboard franchisé : l’espace boutique du Marketing, pour le « Calendrier des posts ↗ » du rail (GET /meta).
      "espaceBoutiqueUrl" => getenv("COCKPIT_ESPACE_BOUTIQUE_URL") ?: null,
      // L’API du Marketing (Mon catalogue, Réseaux sociaux du dashboard franchisé), quand mar_api_url n’est pas dans erp_cles.
      "marketingApi" => getenv("COCKPIT_MARKETING_API") ?: null,
      "marketingPage" => getenv("COCKPIT_MARKETING_PAGE") ?: null,
      // Manuel du réseau › Tablettes : le code de gestion (null = gestion fermée), d’après TABLETTES_CODE.
      "tablettesCode" => getenv("TABLETTES_CODE") ?: null,
      "auth"    => false,
      // L’accès (src/acces.php) : « ouvert » depuis le 13/11/2026 (Sam : « enlève la connexion, laisse ouvert ») — ni mot
      // de passe du siège ni code de magasin ; COCKPIT_ACCES=console pour refermer (session exigée).
      "acces"   => (getenv("COCKPIT_ACCES") ?: "ouvert") === "console" ? "console" : "ouvert",
      "accesRecette" => getenv("ACCES_RECETTE") ?: null,
      "seed"    => false,   // base vide par défaut ; pas de données de démo
      // Module RH / Dimona (/hr) : la console franchisé qui identifie (API vue du navigateur et du
      // serveur), la PROD fermée tant que HR_DIMONA_PROD_ENABLED ne vaut pas 1, et les surcharges
      // éventuelles des adresses ONSS (sinon celles du YAML OpenAPI). Voir docs/dimona.md.
      "hr" => array_filter([
        "consoleApi"         => getenv("HR_CONSOLE_API_BASE") ?: "/webshop/api",
        "consoleApiInternal" => getenv("HR_CONSOLE_API_INTERNAL") ?: "http://127.0.0.1/webshop/api",
        "prodEnabled"        => (getenv("HR_DIMONA_PROD_ENABLED") ?: "0") === "1",
        "tokenUrlSim"        => getenv("HR_DIMONA_TOKEN_URL_SIM") ?: null,
        "tokenUrlProd"       => getenv("HR_DIMONA_TOKEN_URL_PROD") ?: null,
        "masterKey"          => getenv("HR_DIMONA_MASTER_KEY") ?: null,
      ], fn ($v) => $v !== null),
    ];
    echo "<?php\nreturn " . var_export($cfg, true) . ";\n";
  ' > "$CFG"
else
  warn "Pas d'identifiants : copie du modèle (à compléter à la main)."
  [[ -f "$CFG" ]] || cp "$TARGET_DIR/shared/config/config.example.php" "$CFG"
fi
chmod 640 "$CFG"
chown www-data:www-data "$CFG"

# --- 4 bis. Migrations de la réorganisation (shared/db/migrations) ---------
# Avant le premier appel de l'API : les tables passent à leur nouveau nom (RENAME TABLE, données gardées). Une
# migration arrêtée (ancien et nouveau nom présents tous les deux, vue qui lit l'ancien nom) ne supprime rien ; la
# livraison s'arrête en erreur pour qu'on tranche (docs : REORG_PLAN.md).
if [[ -n "$COCKPIT_DB_USER" && -n "$COCKPIT_DB_PASSWORD" ]]; then
  if php "$TARGET_DIR/shared/bin/migrer.php" up 2>&1 | while IFS= read -r l; do log "migrations : $l"; done; [[ ${PIPESTATUS[0]} -eq 0 ]]; then
    log "Migrations : à jour."
  else
    warn "MIGRATIONS ARRÊTÉES — voir ci-dessus ; rien n'a été supprimé. Livraison interrompue."
    exit 1
  fi
fi

# --- 5. Apache : alias + AllowOverride ----------------------------------
log "Configuration Apache (alias $ALIAS_PATH → $TARGET_DIR/public)…"
cat > /etc/apache2/conf-available/consulant_bo.conf <<APACHE
# Le module Formation à la racine du serveur, comme /marketing/ (31/10/2026) : la page
# (public/formation) et son API juste à côté d'elle — le contrôleur lit tout ce qui suit
# /api/cockpit. Les Alias se lisent dans l'ordre : l'API (AliasMatch) avant la page.
RedirectMatch 301 ^/formation\$ /formation/
AliasMatch ^/formation/api/cockpit(/.*)?\$ ${TARGET_DIR}/public/api/index.php
Alias /formation/ ${TARGET_DIR}/public/formation/
# Le portail Commercial à la racine du serveur, comme /formation/ (19/11/2026) : la page (public/commercial) et son
# API juste à côté d'elle, par le même contrôleur.
RedirectMatch 301 ^/commercial\$ /commercial/
# Le site du cockpit sert aussi les fichiers du portail (${ALIAS_PATH}/commercial/, site assemblé), mais pas son API :
# ouvert là (un favori, 28/11/2026), le portail lisait la page de connexion au lieu de ses données. Retour à /commercial/.
RedirectMatch 301 ^${ALIAS_PATH}/commercial(/.*)?\$ /commercial\$1
AliasMatch ^/commercial/api/cockpit(/.*)?\$ ${TARGET_DIR}/public/api/index.php
# Les pages du portail (la garde de chacune ; la Prospection, /commercial/prospection/, 19/11/2026 : design system,
# Leaflet) lisent les fichiers communs du cockpit à côté d'elles : /commercial/assets/ est le dossier assets/ du site.
# Avant « Alias /commercial/ ».
Alias /commercial/assets/ ${TARGET_DIR}/public/assets/
Alias /commercial/ ${TARGET_DIR}/public/commercial/
# Les investisseurs à la racine du serveur, comme /commercial/ (02/01/2027) : la page d'appel, les espaces et la gestion
# (public/invest), leur API par le même contrôleur, la garde par /invest/assets/. API, puis assets, puis pages.
RedirectMatch 301 ^/invest\$ /invest/
RedirectMatch 301 ^${ALIAS_PATH}/invest(/.*)?\$ /invest\$1
AliasMatch ^/invest/api/cockpit(/.*)?\$ ${TARGET_DIR}/public/api/index.php
Alias /invest/assets/ ${TARGET_DIR}/public/assets/
Alias /invest/ ${TARGET_DIR}/public/invest/
# Le Suivi franchisé à la racine du serveur, comme /commercial/ (12/12/2026) : la page (public/suivi-franchise, du domaine
# Formation) et son API juste à côté d'elle, par le même contrôleur ; la garde par /suivi-franchise/assets/. Ouvert sous
# le site du cockpit (${ALIAS_PATH}/suivi-franchise/), il revient ici, le jeton ?de= gardé. API, puis assets, puis page.
RedirectMatch 301 ^/suivi-franchise\$ /suivi-franchise/
RedirectMatch 301 ^${ALIAS_PATH}/suivi-franchise(/.*)?\$ /suivi-franchise\$1
AliasMatch ^/suivi-franchise/api/cockpit(/.*)?\$ ${TARGET_DIR}/public/api/index.php
# Les deux applications du Suivi franchisé (plan 3, 12/12/2026 : /suivi-franchise/app/ du franchisé,
# /suivi-franchise/formation/ des formateurs, construites et commitées sous formation/public/suivi-franchise/) appellent
# ../api/app/… et ../api/formation-app/… : le même contrôleur, qui les ramène aux routes publiques du suivi (rien ne
# répond tant que sf.actif ≠ 1). Avant « Alias /suivi-franchise/ ».
AliasMatch ^/suivi-franchise/api/(app|formation-app)(/.*)?\$ ${TARGET_DIR}/public/api/index.php
Alias /suivi-franchise/assets/ ${TARGET_DIR}/public/assets/
Alias /suivi-franchise/ ${TARGET_DIR}/public/suivi-franchise/
# La coquille des deux applications (index.html) et leur service worker ne se gardent JAMAIS en cache : ils citent les
# fichiers construits (apps-assets/, au nom changé à chaque construction) — périmés, un téléphone garderait l'ancien code.
<IfModule mod_headers.c>
<LocationMatch "^/suivi-franchise/(app|formation)/(index\.html|sw\.js)?\$">
    Header set Cache-Control "no-cache, no-store, must-revalidate"
    Header set Pragma "no-cache"
    Header set Expires "0"
</LocationMatch>
</IfModule>
# La Formation des candidats à la racine, à côté du Suivi franchisé (12/12/2026, décision du propriétaire : à part du
# Portail de formation /formation/) : la page (public/formation-candidats, du domaine Formation), qui charge le noyau et
# les écrans du Suivi franchisé (../suivi-franchise/), et la même API à côté d'elle ; la garde par
# /formation-candidats/assets/. Ouverte sous le site du cockpit, elle revient ici. API, puis assets, puis page.
RedirectMatch 301 ^/formation-candidats\$ /formation-candidats/
RedirectMatch 301 ^${ALIAS_PATH}/formation-candidats(/.*)?\$ /formation-candidats\$1
AliasMatch ^/formation-candidats/api/cockpit(/.*)?\$ ${TARGET_DIR}/public/api/index.php
Alias /formation-candidats/assets/ ${TARGET_DIR}/public/assets/
Alias /formation-candidats/ ${TARGET_DIR}/public/formation-candidats/
# Le portail Ouvertures à la racine (16/12/2026, Sam : « un portail à part pour ne pas mélanger la formation pré-ouverture
# et la formation SOP ») : la page (public/ouvertures : le noyau et les écrans du Suivi franchisé), et l'application de
# Formation servie une seconde fois sous /ouvertures/formation/ (les mêmes fichiers, en mode « ouvertures »), chacune avec
# l'API à côté d'elle. /suivi-franchise/ et /formation-candidats/ y renvoient (leur page) ; leurs applications et leur API
# ne bougent pas. Ouvert sous le site du cockpit, il revient ici. API, puis assets, puis /ouvertures/formation/, puis page.
RedirectMatch 301 ^/ouvertures\$ /ouvertures/
RedirectMatch 301 ^/ouvertures/formation\$ /ouvertures/formation/
RedirectMatch 301 ^${ALIAS_PATH}/ouvertures(/.*)?\$ /ouvertures\$1
AliasMatch ^/ouvertures/formation/api/cockpit(/.*)?\$ ${TARGET_DIR}/public/api/index.php
AliasMatch ^/ouvertures/api/cockpit(/.*)?\$ ${TARGET_DIR}/public/api/index.php
Alias /ouvertures/assets/ ${TARGET_DIR}/public/assets/
Alias /ouvertures/formation/ ${TARGET_DIR}/public/formation/
Alias /ouvertures/ ${TARGET_DIR}/public/ouvertures/
# La page du Franchisé Master (03/12/2026, consultant/src/masters.php) : /masterzone/, ouverte par le lien personnel
# que le siège lui donne (sans mot de passe, comme audit/). Son API juste à côté (le même contrôleur), les fichiers
# communs du cockpit (assets/ : la carte, le style, le design system) à côté d'elle, avant « Alias /masterzone/ ».
# Ouverte sous le site du cockpit (${ALIAS_PATH}/masterzone/), elle n'y trouverait pas son API : retour à /masterzone/.
RedirectMatch 301 ^/masterzone\$ /masterzone/
RedirectMatch 301 ^${ALIAS_PATH}/masterzone(/.*)?\$ /masterzone\$1
AliasMatch ^/masterzone/api/cockpit(/.*)?\$ ${TARGET_DIR}/public/api/index.php
Alias /masterzone/assets/ ${TARGET_DIR}/public/assets/
Alias /masterzone/ ${TARGET_DIR}/public/masterzone/
# Trooper (« Troop »), l'assistant vocal du PDG (28/11/2026) : la page (public/trooper) et son API juste à côté
# (public/trooper/api/*.php), derrière le mot de passe du siège (cookie du cockpit). Le site du cockpit sert aussi ses
# fichiers (${ALIAS_PATH}/trooper/, site assemblé) : retour à /trooper/, comme le portail Commercial.
RedirectMatch 301 ^/trooper\$ /trooper/
RedirectMatch 301 ^${ALIAS_PATH}/trooper(/.*)?\$ /trooper\$1
Alias /trooper/ ${TARGET_DIR}/public/trooper/
# Le module RH / Dimona à la racine du serveur, comme /formation/ (01/11/2026) : la page (public/hr) et son
# API juste à côté d'elle (public/api/hr/index.php, routes /api/v1/erp/dimona/…).
RedirectMatch 301 ^/hr\$ /hr/
AliasMatch ^/hr/api/v1/erp/dimona(/.*)?\$ ${TARGET_DIR}/public/api/hr/index.php
Alias /hr/ ${TARGET_DIR}/public/hr/
# La page d'accueil des portails à la racine du serveur (02/01/2027, Sam : « mettre une page d'accueil avec l'accès à
# tous les portails ») : la page (public/portails) et son API juste à côté d'elle, par le même contrôleur ; le design
# system commun par /portails/assets/. Elle remplace le sélecteur de portails en tête du rail, retiré le même jour.
# API, puis assets, puis page.
RedirectMatch 301 ^/portails\$ /portails/
AliasMatch ^/portails/api/cockpit(/.*)?\$ ${TARGET_DIR}/public/api/index.php
Alias /portails/assets/ ${TARGET_DIR}/public/assets/
Alias /portails/ ${TARGET_DIR}/public/portails/
Alias ${ALIAS_PATH} ${TARGET_DIR}/public
<Directory ${TARGET_DIR}/public>
    # Le site assemblé est fait de liens vers le public/ de chaque domaine (réorganisation du 19/11/2026).
    Options +FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>
APACHE
a2enconf consulant_bo >/dev/null
# --- Récupération : des rendus PDF suspendus (xvfb/wkhtmltopdf sans timeout,
# corrigé depuis) ont retenu des workers PHP jusqu'à coucher l'API — le temps
# passé dans un process externe échappe à max_execution_time. On tue les
# traînards et on REDÉMARRE PHP et Apache (un reload garde les workers).
# Seulement s'il y en avait (26/10/2026) : un redémarrage coupe net chaque requête en cours, et le cockpit
# affichait « Failed to fetch » à qui enregistrait à ce moment-là (le carnet d'un rapport, ce soir-là, avec
# une livraison toutes les vingt minutes). Sans traînard, un reload en douceur : Apache finit les requêtes en
# cours avant de passer à la nouvelle configuration, PHP-FPM relit la sienne.
TRAINARDS=0
for p in wkhtmltopdf xvfb-run Xvfb; do
  if pgrep -f "$p" >/dev/null 2>&1; then TRAINARDS=1; pkill -9 -f "$p" 2>/dev/null || true; fi
done
apache2ctl configtest
if [[ "$TRAINARDS" == "1" ]]; then
  warn "Rendus PDF suspendus : PHP et Apache redémarrés (les requêtes en cours sont coupées)."
  systemctl list-units 'php*-fpm.service' --no-legend 2>/dev/null | awk '{print $1}' | while read -r u; do
    systemctl restart "$u" || true
  done
  systemctl restart apache2
else
  systemctl list-units 'php*-fpm.service' --no-legend 2>/dev/null | awk '{print $1}' | while read -r u; do
    systemctl reload "$u" || systemctl restart "$u" || true
  done
  systemctl reload apache2 || systemctl restart apache2
  log "Apache et PHP rechargés en douceur : aucune requête en cours coupée."
fi

# --- 5a. HTTPS — la caméra du téléphone l'exige -----------------------------
# Le scan du code-barres EN DIRECT (onglet Réclamation du dashboard au
# téléphone) passe par getUserMedia, que les navigateurs réservent aux pages
# sécurisées. Le serveur est DÉJÀ servi en https sur son IP : certificat
# Let's Encrypt d'adresse IP, géré par le certbot du serveur, hors de ce
# dépôt — le cockpit y répond par l'alias global. On n'y touche pas ; on
# vérifie seulement. Un essai précédent (nom sslip.io) avait posé deux vhosts
# et un dossier de défi : on les retire.
HTTPS_NETTOYE=0
for site in consulant_bo-https consulant_bo-http; do
  if [[ -e "/etc/apache2/sites-available/${site}.conf" ]]; then
    a2dissite "$site" >/dev/null 2>&1 || true
    rm -f "/etc/apache2/sites-available/${site}.conf"
    log "HTTPS : vhost ${site} retiré (inutile : le serveur a déjà son https)."
    HTTPS_NETTOYE=1
  fi
done
rm -rf /var/lib/consulant_bo/acme /var/lib/consulant_bo/www 2>/dev/null || true
if [[ "$HTTPS_NETTOYE" == "1" ]] && apache2ctl configtest >/dev/null 2>&1; then
  systemctl reload apache2 || systemctl restart apache2 || true
fi
https_code=$(curl -sk -o /dev/null -w '%{http_code}' --max-time 10 "https://127.0.0.1${ALIAS_PATH}/dashboard/" 2>/dev/null || echo 000)
log "HTTPS : https://185.180.206.46${ALIAS_PATH}/dashboard/ → HTTP ${https_code} (depuis le serveur) — caméra en direct possible."

# --- 5a bis. L'adresse des investisseurs, https://invest.atelierby.be (02/01/2027) ---
bash "$TARGET_DIR/shared/bin/invest_adresse.sh" || warn "invest.atelierby.be : à revoir (la livraison continue)."

# --- 5b. Opérations base de données (client MySQL) -----------------------
# Deux modes, mutuellement exclusifs, pilotés par le workflow :
#   COCKPIT_WIPE=1  → drop des tables ceo_*, recréation du schéma VIDE, aucun
#                     jeu de démonstration (base prête pour les vraies données).
#   COCKPIT_RESET=1 → drop + schéma + jeu de démonstration (tables ceo_*).
# Dans les deux cas, les tables du panel (of_tag/kpi/position/mac_report_share,
# non préfixées ceo_) ne sont JAMAIS touchées.
if [[ "${COCKPIT_RESET:-0}" == "1" || "${COCKPIT_WIPE:-0}" == "1" ]]; then
  if [[ "${COCKPIT_WIPE:-0}" == "1" ]]; then
    log "COCKPIT_WIPE=1 — remise à zéro : drop des tables ceo_*, base laissée VIDE (aucune démo)."
  else
    log "COCKPIT_RESET=1 — réinstallation des tables ceo_* (schéma + jeu de démonstration)."
  fi
  MYSQL_BIN="$(command -v mysql || command -v mariadb || true)"
  if [[ -z "$MYSQL_BIN" ]]; then
    warn "client mysql introuvable — reset ignoré."
  elif [[ -z "$COCKPIT_DB_USER" || -z "$COCKPIT_DB_PASSWORD" ]]; then
    warn "identifiants MySQL absents — reset ignoré."
  else
    export MYSQL_PWD="$COCKPIT_DB_PASSWORD"
    mycli() { "$MYSQL_BIN" -h "$COCKPIT_DB_HOST" -P "$COCKPIT_DB_PORT" -u "$COCKPIT_DB_USER" "$@"; }

    # a) DROP des tables ceo_* existantes (schéma potentiellement obsolète), et des tables
    #    con_* des consultants et des visites (src/con_tables.php), nommées une à une :
    #    aucun motif ne peut viser une table du panel.
    # Les tables qui s'appelaient ceo_* avant la réorganisation en domaines (shared/src/reorg_tables.php) : la remise à
    # zéro les vise toujours, ni plus ni moins qu'avant.
    ex_ceo="$(php -r 'require_once $argv[1]; echo implode(",", array_map(static fn ($n) => "\x27$n\x27", reorgExCeo()));' "$TARGET_DIR/shared/src/reorg_tables.php" 2>/dev/null || true)"
    ceo_tables="$(mycli -N -B "$COCKPIT_DB_NAME" \
      -e "SELECT table_name FROM information_schema.tables WHERE table_schema='$COCKPIT_DB_NAME' AND (table_name LIKE 'ceo\\_%' OR table_name IN (${ex_ceo:-''}) OR table_name IN ('con_visite','con_visite_point','con_visite_photo','con_visite_action','con_visite_action_evt','con_equipe_releve','con_consultant_tache','con_consultant_checklist','con_franchise_meteo','con_consultant','con_consultant_visit','con_msp','con_scoring_msp','con_scoring_google','con_tache_jour','con_tache_jour_etat'));" 2>/dev/null || true)"
    ceo_n="$(printf '%s\n' "$ceo_tables" | grep -c . || true)"
    if [[ -n "$ceo_tables" ]]; then
      log "Suppression de $ceo_n table(s) ceo_* / con_* : $(printf '%s ' $ceo_tables)"
      {
        echo "SET FOREIGN_KEY_CHECKS=0;"
        while IFS= read -r t; do [[ -n "$t" ]] && echo "DROP TABLE IF EXISTS \`$t\`;"; done <<< "$ceo_tables"
        echo "SET FOREIGN_KEY_CHECKS=1;"
      } | mycli "$COCKPIT_DB_NAME" && log "DROP OK ($ceo_n)" || warn "DROP : erreur"
    else
      log "Aucune table ceo_* à supprimer."
    fi

    # a bis) Nettoyage : partages de démonstration (tok_demo_*) éventuellement
    #        injectés par erreur dans la table mac_report_share du panel par un
    #        seed antérieur. On ne supprime QUE les tokens de démo.
    del="$(mycli -N -B "$COCKPIT_DB_NAME" \
      -e "DELETE FROM mac_report_share WHERE token LIKE 'tok\\_demo\\_%'; SELECT ROW_COUNT();" 2>/dev/null || true)"
    if [[ -n "$del" && "$del" != "0" ]]; then
      log "mac_report_share : $del partage(s) de démonstration supprimé(s)."
    fi

    # b) (Re)chargement DÉTERMINISTE via le client mysql (parseur correct,
    #    mono-thread) — évite les courses de l'auto-installation applicative
    #    quand plusieurs requêtes arrivent en même temps. Équivaut à
    #    l'alternative manuelle de docs/DEPLOIEMENT.md (mysql < schema puis seed).
    log "Chargement de sql/schema.sql via mysql…"
    if mycli "$COCKPIT_DB_NAME" < "$TARGET_DIR/shared/sql/schema.sql" 2>/tmp/ck_schema_err; then
      log "schema.sql chargé"
    else
      warn "échec schema.sql :"; sed -n '1,3p' /tmp/ck_schema_err
    fi
    # c) Jeu de démonstration — UNIQUEMENT en mode RESET. En mode WIPE, la base
    #    reste vide (schéma seul), prête pour les vraies données.
    if [[ "${COCKPIT_WIPE:-0}" == "1" ]]; then
      log "WIPE : aucune donnée de démonstration chargée (base ceo_* vide)."
    elif [[ "${COCKPIT_SEED_PANEL:-0}" == "1" ]]; then
      # seed.sql contient 26 INSERT dans des tables PARTAGÉES du panel
      # (of_tag/kpi/position) puis le jeu de démo des tables ceo_*.
      log "Chargement du seed COMPLET (y compris tables partagées du panel, sql_mode relâché)…"
      if mycli --init-command="SET SESSION sql_mode=''" "$COCKPIT_DB_NAME" < "$TARGET_DIR/shared/sql/seed.sql" 2>/tmp/ck_seed_err; then
        log "seed.sql chargé (complet)"
      else
        warn "échec seed.sql — première erreur :"; sed -n '1,3p' /tmp/ck_seed_err
      fi
    else
      log "Chargement du seed cockpit uniquement (tables ceo_*, panel non modifié)…"
      if grep -vE '^INSERT INTO (of_tag|kpi|position|mac_report_share)[ (]' "$TARGET_DIR/shared/sql/seed.sql" \
           | mycli "$COCKPIT_DB_NAME" 2>/tmp/ck_seed_err; then
        log "seed.sql chargé (ceo_* uniquement)"
      else
        warn "échec seed.sql — première erreur :"; sed -n '1,3p' /tmp/ck_seed_err
      fi
    fi
    unset MYSQL_PWD
  fi
fi

# --- 5c. Inspection lecture seule de atelierby_db (COCKPIT_DBINSPECT=1) ---
# Sert à cartographier les tables partagées du panel que le cockpit lira
# (shops, mac_*, of_tag, kpi…). Aucune écriture. Échantillons limités aux
# tables de référence/figures (pas de PII : ni user_profile ni transaction).
if [[ "${COCKPIT_DBINSPECT:-0}" == "1" ]]; then
  log "COCKPIT_DBINSPECT=1 — inspection lecture seule de $COCKPIT_DB_NAME…"
  DBI_BIN="$(command -v mysql || command -v mariadb || true)"
  if [[ -n "$DBI_BIN" && -n "$COCKPIT_DB_USER" && -n "$COCKPIT_DB_PASSWORD" ]]; then
    export MYSQL_PWD="$COCKPIT_DB_PASSWORD"
    q() { "$DBI_BIN" -h "$COCKPIT_DB_HOST" -P "$COCKPIT_DB_PORT" -u "$COCKPIT_DB_USER" "$COCKPIT_DB_NAME" "$@"; }
    echo "===== RECHERCHE : perte / casse / stock / attributs produit ====="
    q -N -e "SELECT table_name FROM information_schema.tables WHERE table_schema='$COCKPIT_DB_NAME'
             AND (table_name REGEXP 'wast|loss|perte|casse|discard|unsold|invendu|shrink|stock|inventor|product') ORDER BY table_name;" 2>&1
    echo "-- colonnes evoquant une perte / un cout / une presence --"
    q -N -e "SELECT CONCAT(table_name,'.',column_name) FROM information_schema.columns WHERE table_schema='$COCKPIT_DB_NAME'
             AND (column_name REGEXP 'wast|loss|perte|casse|discard|unsold|shrink|cost|cout|labour|labor|counter|comptoir|display|image');" 2>&1 | head -60
    echo "===== TABLES (hors ceo_) : nom + lignes ====="
    q -N -e "SELECT table_name, table_rows FROM information_schema.tables WHERE table_schema='$COCKPIT_DB_NAME' AND table_name NOT LIKE 'ceo\\_%' ORDER BY table_name;" 2>&1
    for t in product_category_group_connection product_recipe recipe_cost product_recipe_material_connection product_movement material_movement_reason shop_product product_portion product_positioning product_storage; do
      echo "===== $t ====="
      if q -N -e "SELECT 1 FROM \`$t\` LIMIT 1;" >/dev/null 2>&1; then
        echo "-- COUNT --"; q -N -e "SELECT COUNT(*) FROM \`$t\`;" 2>&1
        echo "-- COLONNES --"; q -N -e "SHOW COLUMNS FROM \`$t\`;" 2>&1 | awk '{print "   "$1" "$2}'
      else
        echo "  (table absente)"
      fi
    done
    echo "===== CATALOGUE PRODUIT : échantillons ====="
    for t in product_category_group_connection product_recipe recipe_cost product_recipe_material_connection material_movement_reason; do
      echo "-- $t (8 lignes) --"; q -e "SELECT * FROM \`$t\` LIMIT 8;" 2>&1
    done
    echo "-- product_movement (8 lignes récentes) --"; q -e "SELECT * FROM product_movement ORDER BY id DESC LIMIT 8;" 2>&1
    echo "-- shop_product (8 lignes) --"; q -e "SELECT * FROM shop_product LIMIT 8;" 2>&1
    # Le coût matière décide de la « marge nette » du scoring : sans lui le
    # critère vaut zéro pour tout le monde. Combien de produits en portent un ?
    echo "-- couverture du coût matière (product ⨝ product_recipe ⨝ recipe_cost) --"
    q -e "SELECT COUNT(*) produits, COUNT(p.id_recipe) avec_recette FROM product p WHERE p.is_active = 1;" 2>&1
    echo "-- recipe_cost : bornes --"; q -e "SELECT COUNT(*) n FROM recipe_cost;" 2>&1
    echo "===== ÉCHANTILLONS (référence / figures, non-PII) ====="
    for t in mac_consultant_param mac_kpi_threshold of_tag kpi; do
      echo "-- $t (jusqu'à 25) --"; q -e "SELECT * FROM \`$t\` LIMIT 25;" 2>&1
    done
    echo "-- mac_shop_monthly_pnl (5 lignes) --"; q -e "SELECT * FROM mac_shop_monthly_pnl ORDER BY year DESC, month DESC LIMIT 5;" 2>&1
    echo "-- shops (5 lignes) --"; q -e "SELECT * FROM shops LIMIT 5;" 2>&1
    echo "-- mar_sig_products (3 lignes) --"; q -e "SELECT * FROM mar_sig_products LIMIT 3;" 2>&1
    echo "-- mar_sig_product_categories (10) --"; q -e "SELECT * FROM mar_sig_product_categories LIMIT 10;" 2>&1
    echo "-- consultants : user_membership(app=CONSULTANT) ⨝ user_profile --"
    q -e "SELECT m.id, m.app, m.scope_type, m.scope_id, m.is_active, p.display_name, p.email
          FROM user_membership m LEFT JOIN user_profile p ON p.auth_user_id = m.auth_user_id
          WHERE m.app = 'CONSULTANT' LIMIT 20;" 2>&1
    echo "-- transaction : bornes de dates + agrégat mensuel (1 magasin) --"
    q -N -e "SELECT MIN(insert_timestamp), MAX(insert_timestamp) FROM transaction;" 2>&1
    q -e "SELECT id_shop, YEAR(insert_timestamp) y, MONTH(insert_timestamp) m,
                 COUNT(DISTINCT ticket_key) tickets, ROUND(SUM(total_gross_amount_after_discount),2) ca
          FROM transaction WHERE insert_timestamp >= '2026-06-01'
          GROUP BY id_shop, y, m ORDER BY id_shop, y, m LIMIT 12;" 2>&1
    echo "-- transaction_product : top produits (volume) --"
    q -e "SELECT id_product, MAX(product_name) nom, ROUND(SUM(quantity)) vol,
                 ROUND(AVG(unit_gross_price),2) prix
          FROM transaction_product GROUP BY id_product ORDER BY vol DESC LIMIT 8;" 2>&1
    unset MYSQL_PWD
  else
    warn "inspection impossible (client mysql ou identifiants absents)."
  fi
fi

# --- 5d. Inspection de l'API amont du panel (COCKPIT_APIINSPECT=1) -------
# Le panel lit les tâches/checklists (noms, photos, notes) sur son API amont
# `/api/v1`, pas dans la base partagée. Pour que le cockpit affiche la MÊME
# chose, il faut savoir : quelle base d'URL le panel utilise réellement sur ce
# serveur, et si elle répond DEPUIS le serveur (elle est injoignable de
# l'extérieur). Lecture seule, secrets masqués.
if [[ "${COCKPIT_APIINSPECT:-0}" == "1" ]]; then
  log "COCKPIT_APIINSPECT=1 — découverte de l'API amont du panel…"
  # `set -e` est actif : un grep sans résultat renvoie 1 et tuerait le script.
  # Toute commande de ce bloc est donc neutralisée par « || true ».
  PANEL_DIR=""
  for d in /var/www/app/pwa_consultant /var/www/pwa_consultant /var/www/html/pwa_consultant /var/www/html /var/www; do
    if [[ -f "$d/config/app.php" ]]; then PANEL_DIR="$d"; break; fi
    if [[ -f "$d/pwa_consultant/config/app.php" ]]; then PANEL_DIR="$d/pwa_consultant"; break; fi
  done
  echo "===== EMPLACEMENT DU PANEL ====="
  if [[ -n "$PANEL_DIR" ]]; then echo "  $PANEL_DIR"; else
    echo "  introuvable — recherche large :"; find /var/www -maxdepth 5 -name app.php -path '*config*' 2>/dev/null | head -5 || true
  fi
  echo "===== CONSULTANT_API_BASE (env / .htaccess / vhost) ====="
  { grep -rhi "CONSULTANT_API_BASE" \
       "${PANEL_DIR:-/var/www}/public/.htaccess" "${PANEL_DIR:-/var/www}/.htaccess" \
       "${PANEL_DIR:-/var/www}/.env" \
       /etc/apache2/sites-enabled/ /etc/apache2/conf-enabled/ 2>/dev/null \
     | sed 's/[[:space:]]\+/ /g' | head -10; } || true
  echo "  (vide ci-dessus = non défini → défaut : même origine + /api/v1)"
  echo "===== .env du panel : CLÉS uniquement (valeurs masquées) ====="
  { sed -n 's/^\([A-Z_]*\)=.*/  \1=<masqué>/p' "${PANEL_DIR:-/var/www}/.env" 2>/dev/null | head -30; } || true
  echo "===== VHOSTS (ServerName / DocumentRoot / Alias / Proxy) ====="
  { grep -rhi "ServerName\|ServerAlias\|DocumentRoot\|Alias \|ProxyPass" /etc/apache2/sites-enabled/ 2>/dev/null \
     | sed 's/^[[:space:]]*//' | head -40; } || true
  echo "===== L'API RÉPOND-ELLE DEPUIS LE SERVEUR ? ====="
  for base in "http://127.0.0.1/api/v1" "http://localhost/api/v1" "http://127.0.0.1:8080/api/v1" "http://127.0.0.1:3000/api/v1"; do
    code=$(curl -s -o /dev/null -w '%{http_code}' --max-time 8 -X POST "$base/consultant/auth/login" -H 'Content-Type: application/json' -d '{}' 2>/dev/null || echo "000")
    echo "  POST $base/consultant/auth/login → HTTP $code"
  done
  # Quels endpoints le panel appelle-t-il RÉELLEMENT ? Plutôt que de deviner
  # les chemins un par un, on les lit dans son code. C'est la liste qui fait
  # foi : elle dit ce qui existe, et sous quelle écriture exacte.
  echo "===== ENDPOINTS APPELÉS PAR LE PANEL (extraits de son code) ====="
  { grep -rhoE "'/(v1/)?[a-z0-9][a-z0-9._/{}$-]{2,80}'" "${PANEL_DIR:-/var/www}/src" "${PANEL_DIR:-/var/www}/app" \
       "${PANEL_DIR:-/var/www}/public" "${PANEL_DIR:-/var/www}/lib" 2>/dev/null \
     | tr -d "'" | grep -vE '\.(php|css|js|png|jpg|svg|ico|woff|map)$' \
     | sort -u | head -120; } || true
  echo "===== APPELS HTTP DU PANEL (méthode + chemin) ====="
  { grep -rhoE "(get|post|put|patch|delete|request)\(\s*'[^']+'" \
       "${PANEL_DIR:-/var/www}/src" "${PANEL_DIR:-/var/www}/app" "${PANEL_DIR:-/var/www}/lib" 2>/dev/null \
     | sed "s/[[:space:]]\+/ /g" | sort -u | head -80; } || true
  echo "===== FICHIERS DU PANEL QUI PARLENT À L'API ====="
  { grep -rlE "api/v1|CONSULTANT_API_BASE|apiGet|apiPost" \
       "${PANEL_DIR:-/var/www}/src" "${PANEL_DIR:-/var/www}/app" "${PANEL_DIR:-/var/www}/lib" 2>/dev/null | head -25; } || true
  # Forme réelle des endpoints qui portent le P&L. On les interroge avec le
  # compte consultant configuré, DEPUIS le serveur (l'API n'est pas joignable
  # de l'extérieur). Seules les CLÉS et un échantillon tronqué sont affichés :
  # ces réponses peuvent contenir des données de boutique, pas de la doc.
  echo "===== FORME DES ENDPOINTS DU P&L ====="
  php -r '
    // `setting()` vit dans endpoints.php : sans lui, PanelApi::config() lève
    // « fonction indefinie » et la sonde meurt avant le premier appel.
    require "'"$TARGET_DIR"'/src/Db.php"; require "'"$TARGET_DIR"'/src/endpoints.php";
    require "'"$TARGET_DIR"'/src/installer.php"; require "'"$TARGET_DIR"'/src/writes.php";
    require "'"$TARGET_DIR"'/src/panel_api.php";
    if (!PanelApi::configured()) { echo "  compte consultant non configuré — sonde impossible\n"; exit; }
    $shop = 2; $jour = date("Y-m-d", strtotime("2026-07-14"));
    $cibles = [
      "/statistics/sales/kpis?shop_id=$shop&date=$jour",
      "/statistics/sales/kpis?id_shop=$shop&date=$jour",
      "/pnl?shop_id=$shop&date=$jour",
      "/labour/daily?shop_id=$shop&date=$jour",
      "/consultant/dashboard?date=$jour",
      "/consultant/shops",
      "/consultant/network/shops/summary",
      "/trends/data?shop_id=$shop",
      "/targets",
    ];
    foreach ($cibles as $p) {
      $r = PanelApi::brut($p);
      if ($r === null) { printf("  %-52s → %s\n", $p, PanelApi::$lastError ?: "vide"); continue; }
      if (!is_array($r)) { printf("  %-52s → scalaire\n", $p); continue; }
      $liste = array_is_list($r);
      $ech = $liste ? ($r[0] ?? []) : $r;
      $cles = is_array($ech) ? array_slice(array_keys($ech), 0, 18) : [];
      printf("  %-52s → %s, %d clé(s)\n", $p, $liste ? "liste(".count($r).")" : "objet", count($cles));
      if ($cles) { echo "      ", implode(", ", $cles), "\n"; }
      $j = json_encode($ech, JSON_UNESCAPED_UNICODE);
      if ($j !== false) { echo "      ", substr($j, 0, 240), "\n"; }
    }
  ' 2>&1 | head -70 || true
  echo "===== ROUTAGE /api : dossiers candidats ====="
  { find /var/www -maxdepth 4 -type d -name "api*" 2>/dev/null | head -10; } || true
  echo "===== SERVICES A L'ECOUTE (ports) ====="
  { (ss -ltnp 2>/dev/null || netstat -ltnp 2>/dev/null) | head -20; } || true
  echo "===== JOURNAL APACHE (dernières erreurs) ====="
  { tail -n 60 /var/log/apache2/error.log 2>/dev/null | grep -i "503\|proxy\|api\|unavailable" | tail -12; } || true
  echo "===== FIN APIINSPECT ====="
fi

# --- 6. Premier appel API (auto-installation) + recette locale -----------
log "Recette (loopback) — premier appel déclenche tables + seed…"
rc=0
for ep in meta stores pwa/reports; do
  echo "== GET ${LOCAL_BASE}/api/cockpit/${ep} =="
  if ! curl -H "X-Recette: ${ACCES_RECETTE}" -fsS "${LOCAL_BASE}/api/cockpit/${ep}" | head -c 500; then
    rc=1; warn "Échec sur /api/cockpit/${ep}"
  fi
  echo
done

# --- 6b. Horloge des rapports : la ligne cron horaire ---------------------
#
# La planification vit en base — « tous les lundis à 10 h » est un réglage du
# rapport. Encore faut-il que QUELQU'UN réveille le cockpit : sans cette ligne,
# l'heure passe et rien ne part. Le cron appelle l'horloge toutes les heures ;
# c'est le cockpit qui décide, à chaque passage, quels rapports sont dus.
#
# Le jeton est LU EN BASE par bin/rapports_cron.sh à CHAQUE exécution : rien
# de secret dans le fichier cron, une rotation du jeton ne casse rien, et la
# ligne se pose même si l'API est indisponible au moment de la livraison
# (le jeton cuit dans le fichier avait ces deux faiblesses).
chmod +x "$TARGET_DIR/consultant/bin/rapports_cron.sh"
chmod +x "$TARGET_DIR/shared/bin/apache_veille.sh"
chmod +x "$TARGET_DIR/marketing/bin/newsletter_cron.sh"
chmod +x "$TARGET_DIR/marketing/bin/social_cron.sh"
chmod +x "$TARGET_DIR/consultant/bin/visites_cron.sh"
chmod +x "$TARGET_DIR/consultant/bin/visites_audio_cron.sh"
chmod +x "$TARGET_DIR/marketing/bin/metadonnee_cron.sh"
chmod +x "$TARGET_DIR/marketing/bin/visibilite_cron.sh"
chmod +x "$TARGET_DIR/consultant/bin/stock_cron.sh"
chmod +x "$TARGET_DIR/pilotage-reseau/bin/hr_dimona_cron.sh"
chmod +x "$TARGET_DIR/panel/bin/boite_cron.sh"
chmod +x "$TARGET_DIR/consultant/bin/helpdesk_cron.sh"
chmod +x "$TARGET_DIR/consultant/bin/ia_controles_cron.sh"
chmod +x "$TARGET_DIR/formation/bin/examens_cron.sh"
chmod +x "$TARGET_DIR/formation/bin/suivi_franchise_cron.sh"
# /etc/cron.d plutôt qu'un crontab édité à la main : le fichier se réécrit à
# chaque livraison, sans jamais empiler de doublon. Minute 5 pour laisser
# passer les tâches de l'heure pile.
{
  echo "# Cockpit CEO — horloge des rapports (écrite par bin/deploy.sh, ne pas éditer)."
  echo "SHELL=/bin/sh"
  echo "PATH=/usr/local/sbin:/usr/local/bin:/sbin:/bin:/usr/sbin:/usr/bin"
  echo "5 * * * * root ALIAS_PATH=${ALIAS_PATH} ${TARGET_DIR}/consultant/bin/rapports_cron.sh >/dev/null 2>&1"
  # Newsletter : l'horloge des campagnes, toutes les 5 minutes (lots de 100 par
  # minute ; en mode test elle ne fait rien partir et le dit).
  echo "*/5 * * * * root ALIAS_PATH=${ALIAS_PATH} ${TARGET_DIR}/marketing/bin/newsletter_cron.sh >/dev/null 2>&1"
  # Publication : les posts validés partent sur Facebook, Instagram, LinkedIn à l'heure prévue
  # (rien tant que la publication réelle est éteinte dans le portail Marketing).
  echo "*/5 * * * * root ALIAS_PATH=${ALIAS_PATH} ${TARGET_DIR}/marketing/bin/social_cron.sh >/dev/null 2>&1"
  echo "*/5 * * * * root ALIAS_PATH=${ALIAS_PATH} ${TARGET_DIR}/consultant/bin/visites_cron.sh >/dev/null 2>&1"
  # La transcription des visites enregistrées (lot 3, 10/12/2026) : une visite prête par passage part à ElevenLabs Scribe,
  # l'audio est effacé dès la transcription faite, au plus tard après 7 jours (consultant/src/visites_audio.php).
  echo "*/5 * * * * root ALIAS_PATH=${ALIAS_PATH} ${TARGET_DIR}/consultant/bin/visites_audio_cron.sh >/dev/null 2>&1"
  echo "* * * * * root ALIAS_PATH=${ALIAS_PATH} ${TARGET_DIR}/marketing/bin/metadonnee_cron.sh >/dev/null 2>&1"
  # Le stock matière des magasins : relu toutes les 5 minutes pour garder chaque inventaire et chaque
  # livraison du panel au moment où ils passent (l'API ne rend que le stock courant).
  echo "*/5 * * * * root ALIAS_PATH=${ALIAS_PATH} ${TARGET_DIR}/consultant/bin/stock_cron.sh >/dev/null 2>&1"
  # La boîte mail des magasins : les messages automatiques (accusé, relance d'une offre, rappel la veille), toutes les
  # 10 minutes ; rien tant qu'aucun magasin n'en a allumé un (src/franchise/boite_mail.php).
  echo "*/10 * * * * root ALIAS_PATH=${ALIAS_PATH} ${TARGET_DIR}/panel/bin/boite_cron.sh >/dev/null 2>&1"
  # Le helpdesk des franchisés : les relances SMS des demandes sans réponse (tous les 7 jours, à 08:30 les jours
  # ouvrés) ; hors de ces heures, l'appel ne lit rien (consultant/src/helpdesk.php).
  echo "*/10 * * * * root ALIAS_PATH=${ALIAS_PATH} ${TARGET_DIR}/consultant/bin/helpdesk_cron.sh >/dev/null 2>&1"
  # Le contrôle IA automatique : toutes les 30 minutes (à :01 et :31), les photos à contrôler sans proposition passent
  # à l'IA, puis un SMS prévient Sam ; hors des heures réglées (07:00–22:00 par défaut), l'appel ne lit rien
  # (consultant/src/ia_controles_auto.php, 28/11/2026).
  echo "1,31 * * * * root ALIAS_PATH=${ALIAS_PATH} ${TARGET_DIR}/consultant/bin/ia_controles_cron.sh >/dev/null 2>&1"
  # Examens théoriques : la relecture mensuelle des sources (chaque jour à 06:20 ; ne relit que si rien ne l'a été ce
  # mois-ci — formation/src/examens.php, exReleveAuto).
  echo "20 6 * * * root ALIAS_PATH=${ALIAS_PATH} ${TARGET_DIR}/formation/bin/examens_cron.sh >/dev/null 2>&1"
  # Suivi franchisé : les rappels du countdown et des renouvellements (formation/src/suivi_franchise) ; rien tant que
  # le réglage sf.actif n'est pas à 1 (le CRM les fait encore), et chaque passe garde sa cadence quotidienne.
  echo "*/5 * * * * root ALIAS_PATH=${ALIAS_PATH} ${TARGET_DIR}/formation/bin/suivi_franchise_cron.sh >/dev/null 2>&1"
  # Visibilité Google : la relecture des fiches et des rangs, le lundi à 06:40, pour l'audit des boutiques.
  echo "40 6 * * 1 root ALIAS_PATH=${ALIAS_PATH} ${TARGET_DIR}/marketing/bin/visibilite_cron.sh >/dev/null 2>&1"
  # Module RH / Dimona : chaque minute, la relecture des déclarations en attente (5 s, 15 s, 30 s… : le
  # script tourne 55 s) et l'alerte des certificats à moins de 60 jours. Sous www-data : c'est lui qui
  # possède le dossier privé et la clé maître du module.
  echo "* * * * * www-data ${TARGET_DIR}/pilotage-reseau/bin/hr_dimona_cron.sh >/dev/null 2>&1"
} > /etc/cron.d/cockpit-rapports
# cron refuse un fichier de /etc/cron.d écrivable par un autre que root.
chown root:root /etc/cron.d/cockpit-rapports
chmod 600 /etc/cron.d/cockpit-rapports
systemctl reload cron 2>/dev/null || systemctl restart cron 2>/dev/null || service cron reload 2>/dev/null || true
# Essai immédiat : prouve le chemin complet (jeton en base, route, horloge).
if "$TARGET_DIR/consultant/bin/rapports_cron.sh"; then
  log "Horloge des rapports : /etc/cron.d/cockpit-rapports — toutes les heures à :05 ; essai immédiat OK (jeton lu en base)."
else
  warn "Horloge posée, mais l'essai immédiat a échoué — vérifier le jeton en base et la route /rapports/cron."
fi

# --- 6c. Cache OpenStreetMap du scouting : parti dans le CRM -----------------
#
# Le cache des neuf secteurs Overpass (ceo_scouting_tile) était relu ici chaque
# dimanche par /etc/cron.d/cockpit-scouting (bin/scouting_refresh.php). L'écran
# a quitté le cockpit le 31/10/2026, et sa relecture avec lui : c'est le CRM
# qui la fait (workflow « Scouting — relecture OpenStreetMap », même base). Le
# fichier cron déjà posé appellerait un script disparu : on l'enlève.
if [ -e /etc/cron.d/cockpit-scouting ]; then
  rm -f /etc/cron.d/cockpit-scouting
  log "Cron du scouting retiré (/etc/cron.d/cockpit-scouting) : la relecture OpenStreetMap vit dans le CRM."
fi

# --- Les notifications de rupture de stock -----------------------------------
# Toutes les quinze minutes aux heures d'ouverture : un stock qui tombe à 7 h du
# matin doit se savoir avant le coup de feu, pas le lendemain. Hors de ces
# heures, personne n'est en magasin pour y répondre.
{
  echo "SHELL=/bin/sh"
  echo "PATH=/usr/local/sbin:/usr/local/bin:/sbin:/bin:/usr/sbin:/usr/bin"
  echo "*/15 5-20 * * * root php ${TARGET_DIR}/consultant/bin/push_stock.php >>/var/log/cockpit-push.log 2>&1"
} > /etc/cron.d/cockpit-push
chown root:root /etc/cron.d/cockpit-push
chmod 600 /etc/cron.d/cockpit-push
# --- La carte des sources ----------------------------------------------------
# Chaque nuit : d'où vient ce que chaque écran affiche. Lue dans le code, donc
# juste par construction — une liste tenue à la main mentirait dès la semaine
# suivante.
{
  echo "SHELL=/bin/sh"
  echo "PATH=/usr/local/sbin:/usr/local/bin:/sbin:/bin:/usr/sbin:/usr/bin"
  echo "40 3 * * * root php ${TARGET_DIR}/shared/bin/carte_sources.php >>/var/log/cockpit-carte.log 2>&1"
} > /etc/cron.d/cockpit-carte
chown root:root /etc/cron.d/cockpit-carte
chmod 600 /etc/cron.d/cockpit-carte
# Et tout de suite, pour que l'écran ne soit pas vide à la première visite.
php "$TARGET_DIR/shared/bin/carte_sources.php" >>/var/log/cockpit-carte.log 2>&1 || true
log "Carte des sources : /etc/cron.d/cockpit-carte — chaque nuit à 3 h 40 (journal : /var/log/cockpit-carte.log)."

# --- L'historique des ventes (18 mois) ----------------------------------------
# Ce que lit l'assistant du dashboard quand une question dépasse sa fiche (src/historique_ventes.php) : les tickets
# et les produits vendus, heure par heure, de chaque magasin. Toutes les dix minutes de 20 h à 6 h, quand personne
# ne lit le dashboard (le panel lâche quand on le presse). Rattraper 18 mois prend quelques nuits — de l'ordre de
# 500 000 tickets ; ensuite, chaque nuit lit la veille. État : php bin/historique_moisson.php --etat.
{
  echo "SHELL=/bin/sh"
  echo "PATH=/usr/local/sbin:/usr/local/bin:/sbin:/bin:/usr/sbin:/usr/bin"
  echo "*/10 20-23,0-5 * * * root php ${TARGET_DIR}/panel/bin/historique_moisson.php >>/var/log/cockpit-historique.log 2>&1"
} > /etc/cron.d/cockpit-historique
chown root:root /etc/cron.d/cockpit-historique
chmod 600 /etc/cron.d/cockpit-historique
log "Historique des ventes : /etc/cron.d/cockpit-historique — toutes les dix minutes de 20 h à 6 h (journal : /var/log/cockpit-historique.log)."

log "Notifications de stock : /etc/cron.d/cockpit-push — toutes les 15 min de 5 h à 20 h (journal : /var/log/cockpit-push.log)."

# Le disque, surveillé entre deux livraisons (24/10/2026) : toutes les 6 heures, ménage sûr dès 85 %,
# alerte à l'admin du cockpit (notification) s'il reste à 90 % ou plus — avant que MySQL ne tombe.
{
  echo "# Cockpit CEO — le disque du serveur (bin/deploy.sh)"
  echo "PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"
  echo "23 */6 * * * root bash ${TARGET_DIR}/shared/bin/menage_disque.sh --seuil 85 --alerte --mysql >>/var/log/cockpit-disque.log 2>&1"
} > /etc/cron.d/cockpit-disque
chown root:root /etc/cron.d/cockpit-disque
chmod 600 /etc/cron.d/cockpit-disque

# Apache relevé tout seul (02/01/2027). Le 02/01, le disque plein a tué apache2 à 04:52 : MySQL tournait
# encore, le site ne répondait plus du tout et RIEN ne l'a relancé — le ménage ne relance que MySQL, et
# apache2.service n'avait aucun Restart=. Deux filets, du plus rapide au plus sûr :
#   1. systemd relève le service en 10 s, au plus 5 fois par 5 minutes (au-delà, il renonce : une
#      configuration cassée ne doit pas tourner en boucle) ;
#   2. bin/apache_veille.sh toutes les 2 minutes reprend la main quand systemd a renoncé, fait le ménage
#      du disque s'il reste moins de 50 Mo, et prévient les abonnés « admin » (au plus une fois par heure).
mkdir -p /etc/systemd/system/apache2.service.d
cat > /etc/systemd/system/apache2.service.d/cockpit.conf <<'APACHEUNIT'
# Posé par shared/bin/deploy.sh (cockpit CEO) — voir shared/bin/apache_veille.sh.
[Unit]
StartLimitIntervalSec=300
StartLimitBurst=5

[Service]
Restart=on-failure
RestartSec=10s
APACHEUNIT
chown root:root /etc/systemd/system/apache2.service.d/cockpit.conf
chmod 644 /etc/systemd/system/apache2.service.d/cockpit.conf
systemctl daemon-reload 2>/dev/null || true
{
  echo "# Cockpit CEO — la veille d'Apache (bin/deploy.sh)"
  echo "PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin"
  echo "*/2 * * * * root ALIAS_PATH=${ALIAS_PATH} bash ${TARGET_DIR}/shared/bin/apache_veille.sh --alerte >>/var/log/cockpit-apache.log 2>&1"
} > /etc/cron.d/cockpit-apache
chown root:root /etc/cron.d/cockpit-apache
chmod 600 /etc/cron.d/cockpit-apache
log "Apache : Restart=on-failure (10 s, 5 essais / 5 min) et /etc/cron.d/cockpit-apache — veille toutes les 2 min, alerte à l'admin (journal : /var/log/cockpit-apache.log)."
# Les journaux des tâches du cockpit tournent chaque semaine (4 semaines gardées, compressées, 50 Mo au
# plus) : sans cela, ils grossissaient sans fin.
cat > /etc/logrotate.d/cockpit <<'LOGROTATE'
/var/log/cockpit-*.log {
  weekly
  rotate 4
  maxsize 50M
  compress
  delaycompress
  missingok
  notifempty
  copytruncate
}
LOGROTATE
log "Disque : /etc/cron.d/cockpit-disque — relevé et ménage toutes les 6 h, alerte à 90 % (journal : /var/log/cockpit-disque.log) ; journaux du cockpit tournés chaque semaine (/etc/logrotate.d/cockpit)."

systemctl reload cron 2>/dev/null || systemctl restart cron 2>/dev/null || service cron reload 2>/dev/null || true
# Benchmark concurrents : les relevés du référentiel (src/data/benchmark_*.json) partent
# dans l'ERP par le compte consultant du panel, une seule fois par relevé (--si-nouveau).
nohup php "$TARGET_DIR/consultant/bin/benchmark.php" semer tout --appliquer --si-nouveau >>/var/log/cockpit-benchmark.log 2>&1 </dev/null &
log "Benchmark concurrents : relevés cougnou / galette posés dans l'ERP en arrière-plan s'ils sont nouveaux (journal : /var/log/cockpit-benchmark.log)."

# Le catalogue et le coût matière viennent d'être branchés sur les vraies
# tables. Un mauvais rapprochement ne lève aucune erreur : il rend un chiffre
# faux qui a l'air juste. On mesure donc la couverture et la vraisemblance.
# L'écran Exploitation ne sert à rien s'il ne rend aucun magasin, et il ment
# s'il prend le mois courant pour un mois clos. On vérifie les deux.
curl -H "X-Recette: ${ACCES_RECETTE}" -fsS "${LOCAL_BASE}/api/cockpit/exploitation" 2>/dev/null | php -r '
$r = json_decode(file_get_contents("php://stdin"), true);
$m = $r["magasins"] ?? [];
printf("  exploitation: %d magasin(s), jour %s, mois %s%s\n", count($m),
  $r["jour"] ?? "?", $r["mois"] ?? "?", !empty($r["erreur"]) ? " — ".$r["erreur"] : "");
if (!$m) { echo "    ATTENTION : aucun magasin rendu\n"; exit; }
$sb = $r["magasinsSansBudget"] ?? 0;
if ($sb) { printf("    %d magasin(s) sans budget encodé : la colonne objectif restera vide\n", $sb); }
foreach ($m as $s) {
  printf("    %-34s jour %8.2f  semaine %9.2f  mois %10.2f\n",
    mb_substr($s["magasin"], 0, 34), $s["jour"]["ca"], $s["semaine"]["ca"], $s["mois"]["ca"]);
}
'
echo "== catalogue produit =="
CAT_JSON="$(curl -H "X-Recette: ${ACCES_RECETTE}" -fsS "${LOCAL_BASE}/api/cockpit/production/catalogue" 2>/dev/null || echo '[]')"
php -r '
$j = json_decode(file_get_contents("php://stdin"), true);
if (!is_array($j) || !$j) { echo "  AUCUN produit rendu par /production/catalogue\n"; exit; }
$n = count($j);
$mat = $prix = $grp = $per = $ko = 0;
foreach ($j as $p) {
  if (isset($p["mat"]) && $p["mat"] !== null) { $mat++; }
  if (isset($p["prix"]) && $p["prix"] !== null) { $prix++; }
  if (!empty($p["groupe"])) { $grp++; }
  if (!empty($p["periods"])) { $per++; }
  // Un coût matière au-dessus du prix de vente signale un rapprochement
  // douteux (ou une recette à revoir) : mieux vaut le dire que le tolérer.
  if (isset($p["matFiable"]) && $p["matFiable"] === false) { $ko++; }
}
printf("  produits            : %d\n", $n);
printf("  avec coût matière   : %d (%.0f %%)\n", $mat, 100 * $mat / $n);
printf("  avec prix de vente  : %d (%.0f %%)\n", $prix, 100 * $prix / $n);
printf("  avec groupe         : %d (%.0f %%)\n", $grp, 100 * $grp / $n);
printf("  avec gamme saison   : %d\n", $per);
printf("  coût >= prix        : %d%s\n", $ko, $ko > 0 ? "  <-- recettes à rechiffrer (marge non publiée)" : "");
$mg = 0;
foreach ($j as $p) { if (isset($p["margePct"]) && $p["margePct"] !== null) { $mg++; } }
printf("  marge exploitable   : %d (%.0f %%)\n", $mg, 100 * $mg / $n);
' <<< "$CAT_JSON"
# L'arbre produit : groupes, puis catégories. Une catégorie orpheline n'est
# pas une erreur, mais un arbre entièrement orphelin trahit une jointure morte.
echo "== arbre produit =="
for r in groupes categories; do
  curl -H "X-Recette: ${ACCES_RECETTE}" -fsS "${LOCAL_BASE}/api/cockpit/production/${r}" 2>/dev/null | php -r '
  $r = json_decode(file_get_contents("php://stdin"), true);
  $k = isset($r["groupes"]) ? "groupes" : "categories";
  if (!is_array($r) || empty($r[$k])) { printf("  %-11s : VIDE%s\n", $k, isset($r["erreur"]) ? " — ".$r["erreur"] : ""); exit; }
  $n = count($r[$k]);
  $sans = 0;
  foreach ($r[$k] as $e) { if ($k === "categories" && empty($e["groupe"])) { $sans++; } }
  printf("  %-11s : %d (source %s%s)%s\n", $k, $n, $r["source"] ?? "?",
         !empty($r["chemin"]) ? ", chemin ".$r["chemin"] : "",
         $k === "categories" && $sans ? " — dont $sans SANS GROUPE" : "");
  '
done
# Ouvrir une branche réelle : un référentiel qui se compte bien mais dont
# aucune catégorie ne rend de produit reste un arbre mort.
CID="$(curl -H "X-Recette: ${ACCES_RECETTE}" -fsS "${LOCAL_BASE}/api/cockpit/production/categories" 2>/dev/null \
  | php -r '$r=json_decode(file_get_contents("php://stdin"),true);
            foreach (($r["categories"] ?? []) as $c) { if (!empty($c["id"])) { echo $c["id"]; break; } }')"
if [ -n "$CID" ]; then
  curl -H "X-Recette: ${ACCES_RECETTE}" -fsS "${LOCAL_BASE}/api/cockpit/production/categorie/produits?id=${CID}" 2>/dev/null | php -r '
  $r = json_decode(file_get_contents("php://stdin"), true);
  $p = $r["produits"] ?? [];
  printf("  branche %s (%s) : %d référence(s), source %s%s\n",
    $r["categorieId"] ?? "?", $r["categorie"] ?? "?", count($p), $r["source"] ?? "aucune",
    !empty($r["erreur"]) ? " — ".$r["erreur"] : "");
  if (!$p) { echo "    ATTENTION : catégorie sans référence\n"; }
  '
fi
# Analyse dans le temps. Le sélecteur et les chiffres viennent de deux routes
# differentes : si leurs vocabulaires divergent, aucun nom ne se rencontre et
# l ecran rend une serie vide SANS lever la moindre erreur. On ne verifie donc
# pas que la route repond, mais qu une option reellement proposee produit au
# moins un point chiffre. C est le seul controle qui attrape ce decalage.
# Une livraison invisible cote navigateur vaut une livraison ratee : on verifie
# que l en-tete de revalidation est bien servi, pas seulement present au fichier.
echo "== cache navigateur =="
for f in "" "assets/js/app.js" "assets/js/templates.js" "assets/css/app.css"; do
  cc="$(curl -sI --max-time 15 "${LOCAL_BASE}/${f}" 2>/dev/null | tr -d '\r' | sed -n 's/^[Cc]ache-[Cc]ontrol: //p')"
  printf "  %-24s %s\n" "/${f:-index.html}" "${cc:-ABSENT — le navigateur gardera l ancienne version}"
done

echo "== analyse dans le temps =="
rm -f /tmp/ceo_an_cat /tmp/ceo_an_prod /tmp/ceo_an_sous
curl -H "X-Recette: ${ACCES_RECETTE}" -fsS --max-time 300 "${LOCAL_BASE}/api/cockpit/produits/analyse/options" 2>/dev/null | php -r '
$r = json_decode(file_get_contents("php://stdin"), true);
$c = $r["categories"] ?? []; $p = $r["produits"] ?? []; $s = $r["souscategories"] ?? [];
printf("  options     : %d groupe(s), %d categorie(s), %d reference(s), releve %s%s\n",
  count($c), count($s), count($p), $r["periode"] ?? "?", !empty($r["erreur"]) ? " — ".$r["erreur"] : "");
if (!$c) { echo "    ATTENTION : aucun groupe analysable\n"; }
if (!$s) { echo "    ATTENTION : aucune sous-categorie analysable\n"; }
if ($c) { file_put_contents("/tmp/ceo_an_cat", (string) $c[0]["cle"]); printf("    ex. groupe    : %s\n", $c[0]["nom"]); }
if ($s) { file_put_contents("/tmp/ceo_an_sous", (string) $s[0]["cle"]); printf("    ex. categorie : %s\n", $s[0]["nom"]); }
if ($p) { file_put_contents("/tmp/ceo_an_prod", (string) $p[0]["cle"]); printf("    ex. reference : %s\n", $p[0]["nom"]); }
'
# Les periodes closes sont mises en cache a la premiere lecture. On les lit ici
# pour que le premier visiteur trouve un ecran deja chaud, et parce qu un cache
# vide est justement le cas le plus lent : c est celui-la qu il faut mesurer.
for kind in categorie souscategorie produit; do
 for gran in mois trimestre annee; do
  f="/tmp/ceo_an_cat"
  [ "$kind" = "produit" ] && f="/tmp/ceo_an_prod"
  [ "$kind" = "souscategorie" ] && f="/tmp/ceo_an_sous"
  KEY="$(cat "$f" 2>/dev/null || true)"
  [ -z "$KEY" ] && continue
  T0=$(date +%s)
  curl -H "X-Recette: ${ACCES_RECETTE}" -fsS --max-time 300 -G "${LOCAL_BASE}/api/cockpit/produits/analyse" \
       --data-urlencode "type=${kind}" --data-urlencode "cle=${KEY}" \
       --data-urlencode "granularite=${gran}" 2>/dev/null | php -r '
  $r = json_decode(file_get_contents("php://stdin"), true);
  $pts = $r["points"] ?? [];
  $ok = 0; foreach ($pts as $x) { if ($x["valeur"] !== null) { $ok++; } }
  printf("  serie %-9s : %s -> %d point(s), %d chiffre(s)%s\n", $r["type"] ?? "?",
    mb_substr((string) ($r["libelle"] ?? $r["cle"] ?? "?"), 0, 26), count($pts), $ok,
    !empty($r["motif"]) ? " — ".$r["motif"] : "");
  if (!$ok) { echo "    ATTENTION : option proposee mais serie vide — vocabulaires desynchronises\n"; }
  // Le N-1 et le detail par magasin se cablent en silence : sans controle, une
  // colonne vide passerait pour une absence de donnees plutot que pour un
  // branchement casse. On compte donc ce qui est reellement chiffre.
  $n1 = 0; foreach ($pts as $x) { if (($x["n1"] ?? null) !== null) { $n1++; } }
  $mg = 0; foreach ($pts as $x) { $mg = max($mg, count((array) ($x["parMagasin"] ?? []))); }
  printf("    N-1 %d/%d point(s) · par magasin : %s\n", $n1, count($pts),
    ($r["parMagasin"] ?? "?") === "ok" ? $mg." magasin(s), ".count($r["magasins"] ?? [])." nomme(s)" : "en attente d API");
  if (($r["parMagasin"] ?? "") === "ok" && !$mg) { echo "    ATTENTION : detail par magasin annonce mais aucun chiffre\n"; }
  '
  echo "    ${gran} : $(( $(date +%s) - T0 )) s (cache froid)"
 done
done
rm -f /tmp/ceo_an_cat /tmp/ceo_an_prod
# Gammes saisonnières : les traductions ne vivent que dans l'API, la table
# d'alias de la base étant vide. Si elles manquent, l'écran restera monolingue.
curl -H "X-Recette: ${ACCES_RECETTE}" -fsS "${LOCAL_BASE}/api/cockpit/production/periodes" 2>/dev/null | php -r '
$r = json_decode(file_get_contents("php://stdin"), true);
$p = $r["periodes"] ?? [];
$tr = 0; $vides = 0;
foreach ($p as $x) { if (!empty($x["alias"])) { $tr++; } if (empty($x["references"])) { $vides++; } }
printf("  gammes      : %d (source %s) — %d traduite(s), %d sans référence%s%s\n",
  count($p), $r["source"] ?? "?", $tr, $vides,
  !empty($r["aliasErreur"]) ? "\n    ALIAS KO : ".$r["aliasErreur"] : "",
  !empty($r["aliasInfo"])   ? "\n    alias    : ".$r["aliasInfo"] : "");
// Ouvrir la gamme la mieux fournie : une gamme qui compte des references sans
// en rendre aucune signale un rattachement casse, pas une offre vide.
$best = null;
foreach ($p as $x) { if (!empty($x["references"]) && (!$best || $x["references"] > $best["references"])) { $best = $x; } }
if ($best) { file_put_contents("/tmp/ceo_periode_id", (string) $best["id"]); }
'
PID="$(cat /tmp/ceo_periode_id 2>/dev/null || true)"; rm -f /tmp/ceo_periode_id
if [ -n "$PID" ]; then
  curl -H "X-Recette: ${ACCES_RECETTE}" -fsS "${LOCAL_BASE}/api/cockpit/production/periode/produits?id=${PID}" 2>/dev/null | php -r '
  $r = json_decode(file_get_contents("php://stdin"), true);
  $p = $r["produits"] ?? [];
  printf("  gamme %s (%s) : %d référence(s), source %s%s\n", $r["periodeId"] ?? "?",
    $r["gamme"] ?? "?", count($p), $r["source"] ?? "aucune",
    !empty($r["erreur"]) ? " — ".$r["erreur"] : "");
  if (!$p) { echo "    ATTENTION : gamme annoncée non vide mais sans référence rendue\n"; }
  '
fi

# --- 6 bis. Câblage des bases : QUI est branché sur QUOI ------------------
# Le cockpit vit dans la base du panel : il crée ses tables `ceo_*` et LIT des
# tables qui ne lui appartiennent pas. Quand l'une d'elles manque, le code
# l'attrape et continue en silence — c'est exactement ce qui a caché le budget
# jamais relu. Ce rapport s'imprime à CHAQUE déploiement, pas seulement sur
# échec : une dépendance absente doit se voir avant de produire des écrans
# vides plutôt qu'une erreur.
WIRE_BIN="$(command -v mysql || command -v mariadb || true)"
if [[ -n "$WIRE_BIN" && -n "$COCKPIT_DB_USER" && -n "$COCKPIT_DB_PASSWORD" ]]; then
  log "Câblage des bases — tables partagées et tables du cockpit :"
  MYSQL_PWD="$COCKPIT_DB_PASSWORD" "$WIRE_BIN" -h "$COCKPIT_DB_HOST" -P "$COCKPIT_DB_PORT" \
    -u "$COCKPIT_DB_USER" "$COCKPIT_DB_NAME" -N -B -e "
    SELECT CONCAT(
             RPAD(t.nom, 24, ' '), ' ',
             RPAD(t.role, 10, ' '), ' ',
             IF(i.TABLE_NAME IS NULL, 'ABSENTE', 'présente')
           ) AS ligne
      FROM (
        SELECT 'mac_shop_monthly_pnl' nom, 'partagée' role UNION ALL
        SELECT 'transaction',           'partagée' UNION ALL
        SELECT 'transaction_product',   'partagée' UNION ALL
        SELECT 'mar_sig_products',          'partagée' UNION ALL
        SELECT 'mar_sig_product_categories','partagée' UNION ALL
        SELECT 'user_membership',       'partagée' UNION ALL
        SELECT 'user_profile',          'partagée' UNION ALL
        SELECT 'of_tag',                'partagée' UNION ALL
        SELECT 'kpi',                   'partagée' UNION ALL
        SELECT 'position',              'partagée' UNION ALL
        SELECT 'mac_report_share',      'partagée' UNION ALL
        SELECT 'ceo_shop',              'cockpit'  UNION ALL
        SELECT 'con_shop_month_perf',   'cockpit'  UNION ALL
        SELECT 'con_project_task',      'cockpit'  UNION ALL
        SELECT 'con_task_issue',        'cockpit'  UNION ALL
        SELECT 'ceo_app_setting',       'cockpit'
      ) t
      LEFT JOIN information_schema.TABLES i
        ON i.TABLE_SCHEMA = DATABASE() AND i.TABLE_NAME = t.nom
     ORDER BY t.role DESC, t.nom;" 2>&1 | sed 's/^/    /' || warn "câblage : lecture impossible"

  # Ce que le cockpit a réellement sous la main, en volumes. Une table présente
  # mais vide ne produit pas d'erreur non plus — juste un écran à zéro.
  log "Volumes :"
  MYSQL_PWD="$COCKPIT_DB_PASSWORD" "$WIRE_BIN" -h "$COCKPIT_DB_HOST" -P "$COCKPIT_DB_PORT" \
    -u "$COCKPIT_DB_USER" "$COCKPIT_DB_NAME" -N -B -e "
    SELECT CONCAT('magasins            : ', COUNT(*)) FROM ceo_shop UNION ALL
    SELECT CONCAT('tâches              : ', COUNT(*)) FROM con_project_task UNION ALL
    SELECT CONCAT('  dont validées     : ', COUNT(*)) FROM con_project_task WHERE note IS NOT NULL UNION ALL
    SELECT CONCAT('signalements ouverts: ', COUNT(*)) FROM con_task_issue WHERE closed_at IS NULL UNION ALL
    SELECT CONCAT('mois budgétés       : ', COUNT(*)) FROM con_shop_month_perf WHERE revenue_budget IS NOT NULL;" 2>&1 \
    | sed 's/^/    /' || warn "volumes : lecture impossible"
fi

# Le module Formation à la racine : la page, et son API à côté d'elle (31/10/2026).
fm_page=$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "http://127.0.0.1/formation/" 2>/dev/null || echo 000)
fm_https=$(curl -sk -o /dev/null -w '%{http_code}' --max-time 10 "https://127.0.0.1/formation/" 2>/dev/null || echo 000)
fm_api=$(curl -H "X-Recette: ${ACCES_RECETTE}" -s -o /dev/null -w '%{http_code}' --max-time 30 "http://127.0.0.1/formation/api/cockpit/formation/referentiel?_cache=600" 2>/dev/null || echo 000)
log "Formation : /formation/ → HTTP ${fm_page} (https ${fm_https}) ; API /formation/api/cockpit → HTTP ${fm_api} (200 attendu, 503 = compte panel à brancher)."
# Le Suivi franchisé à la racine (12/12/2026) : la page seulement (ses routes demandent une identité signée par le CRM).
sf_page=$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "http://127.0.0.1/suivi-franchise/" 2>/dev/null || echo 000)
log "Suivi franchisé : /suivi-franchise/ → HTTP ${sf_page} (200 attendu)."
[[ "$sf_page" == "200" ]] || warn "Suivi franchisé : la page /suivi-franchise/ ne répond pas 200 — alias Apache à vérifier."
# Le portail Ouvertures (16/12/2026) : sa page et l'application de Formation sous lui.
ou_page=$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "http://127.0.0.1/ouvertures/" 2>/dev/null || echo 000)
ou_fo=$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "http://127.0.0.1/ouvertures/formation/ouvertures.js" 2>/dev/null || echo 000)
log "Ouvertures : /ouvertures/ → HTTP ${ou_page} ; /ouvertures/formation/ouvertures.js → HTTP ${ou_fo} (200 attendus)."
[[ "$ou_page" == "200" && "$ou_fo" == "200" ]] || warn "Ouvertures : /ouvertures/ ou /ouvertures/formation/ ne répond pas 200 — alias Apache à vérifier."
# La Formation des candidats à la racine (12/12/2026) : la page, et le noyau du Suivi franchisé qu'elle charge à côté.
fc_page=$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "http://127.0.0.1/formation-candidats/" 2>/dev/null || echo 000)
fc_noyau=$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "http://127.0.0.1/suivi-franchise/sf.js" 2>/dev/null || echo 000)
log "Formation des candidats : /formation-candidats/ → HTTP ${fc_page} ; son noyau /suivi-franchise/sf.js → HTTP ${fc_noyau} (200 attendus)."
[[ "$fc_page" == "200" && "$fc_noyau" == "200" ]] || warn "Formation des candidats : la page /formation-candidats/ ou le noyau /suivi-franchise/sf.js ne répond pas 200 — alias Apache à vérifier."
# La gestion des tablettes des magasins : avec un code de gestion configuré, elle ne répond jamais sans lui (lot 6) ;
# sans code configuré, elle est ouverte (décision du client du 06/11/2026).
tb_gest=$(curl -H "X-Recette: ${ACCES_RECETTE}" -s -o /dev/null -w '%{http_code}' --max-time 30 "http://127.0.0.1/formation/api/cockpit/formation/tablettes" 2>/dev/null || echo 000)
if [[ -n "${TABLETTES_CODE:-}" ]]; then
  log "Tablettes : gestion sans code de gestion → HTTP ${tb_gest} (403 attendu : un code est configuré)."
  if [[ "$tb_gest" == "200" ]]; then warn "Tablettes : un code de gestion est configuré mais la gestion répond SANS lui — à corriger avant tout."; fi
else
  log "Tablettes : gestion ouverte sans code → HTTP ${tb_gest} (200 attendu)."
fi
# Les comptes de la console franchisé (dépôt WebShop), qui identifient au module RH : section « bo » de sa
# configuration posée si elle manque (sauvegarde, contrôle, retour arrière si la console ne répond plus comme
# avant), comptes de démonstration au mot de passe publié désactivés, comptes demandés par le secret
# CONSOLE_BO_ACCOUNTS créés ou mis à jour. Idempotent ; n'écrit ni secret, ni mot de passe, ni e-mail.
php "$TARGET_DIR/shared/bin/console_bo.php" 2>&1 | while IFS= read -r l; do log "$l"; done || true
hr_page=$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "http://127.0.0.1/hr/" 2>/dev/null || echo 000)
hr_https=$(curl -sk -o /dev/null -w '%{http_code}' --max-time 10 "https://127.0.0.1/hr/" 2>/dev/null || echo 000)
hr_api=$(curl -s --max-time 30 "http://127.0.0.1/hr/api/v1/erp/dimona/health" 2>/dev/null | head -c 300 || true)
hr_console=$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "http://127.0.0.1/webshop/api/bo/franchisee/me" 2>/dev/null || echo 000)
log "Module RH : /hr/ → HTTP ${hr_page} (https ${hr_https}) ; API /hr/api/v1/erp/dimona/health → ${hr_api:-pas de réponse}"
log "Module RH : identité par la console franchisé — /webshop/api/bo/franchisee/me → HTTP ${hr_console} (401 attendu = comptes actifs ; 500 = section « bo » de la console à configurer)."
[[ "$hr_page" == "200" ]] || warn "Module RH : la page /hr/ ne répond pas 200 — alias Apache à vérifier."
# Le module en ligne de commande, sous l'utilisateur du cron (www-data) : s'il ne démarre pas, son erreur est ici.
hr_cli=$(runuser -u www-data -- php "$TARGET_DIR/pilotage-reseau/bin/hr_dimona_cron.php" --duree=1 2>&1 | tail -n 4 || true)
log "Module RH : cron sous www-data → ${hr_cli:-OK, rien à relire}"
[[ "$fm_page" == "200" ]] || warn "Formation : la page /formation/ ne répond pas 200 — alias Apache à vérifier."
# Trooper : ses vérifications sont dans son dossier (trooper/bin/deploy_verifier.sh).
if [[ -f "$TARGET_DIR/trooper/bin/deploy_verifier.sh" ]]; then
  # shellcheck source=/dev/null
  source "$TARGET_DIR/trooper/bin/deploy_verifier.sh" || warn "Trooper : vérifications interrompues."
fi

if [[ $rc -eq 0 ]]; then
  log "Recette OK. Cockpit disponible sur ${PUBLIC_BASE}/"
else
  warn "Recette en échec — vérifiez config/config.php (identifiants MySQL) et les logs Apache."
  # --- Diagnostic DB (lecture seule) sur échec ---------------------------
  DIAG_BIN="$(command -v mysql || command -v mariadb || true)"
  if [[ -n "$DIAG_BIN" && -n "$COCKPIT_DB_USER" && -n "$COCKPIT_DB_PASSWORD" ]]; then
    log "Diagnostic MySQL (version / sql_mode / SHOW CREATE con_project_task)…"
    MYSQL_PWD="$COCKPIT_DB_PASSWORD" "$DIAG_BIN" -h "$COCKPIT_DB_HOST" -P "$COCKPIT_DB_PORT" \
      -u "$COCKPIT_DB_USER" "$COCKPIT_DB_NAME" \
      -e "SELECT VERSION() AS version\G SELECT @@sql_mode AS sql_mode\G SHOW CREATE TABLE con_project_task\G" 2>&1 \
      | sed -n '1,60p' || warn "diag SQL indisponible"
  fi
fi
exit $rc
