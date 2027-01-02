#!/usr/bin/env bash
# L'adresse des investisseurs : https://invest.atelierby.be (02/01/2027, demande de Sam). Appelé par shared/bin/deploy.sh
# après la configuration du cockpit, à chaque livraison ; sans effet quand tout est déjà en place.
#
# Cet hôte n'ouvre que les pages des investisseurs et des candidats : la racine mène à /invest/, la gestion (session du
# siège) renvoie à l'adresse de l'équipe, et le reste du serveur (cockpit, CRM, son API) n'y est pas joignable. Les pages
# et l'API viennent des alias /invest/ de consulant_bo.conf, communs à tous les hôtes.
#
# Certificat Let's Encrypt par le certbot du serveur (snap d'abord), défi webroot dans un dossier à part, renouvelé par sa
# minuterie. Rien ici n'arrête la livraison : une configuration refusée par Apache est remise comme elle était.
set -uo pipefail

HOTE="${INVEST_HOTE:-invest.atelierby.be}"
EQUIPE="${INVEST_EQUIPE:-https://185.180.206.46}"
WEB="${INVEST_WEB:-/var/www/invest-atelierby}"
LE="${INVEST_LE:-/etc/letsencrypt}"
SITES="${INVEST_SITES:-/etc/apache2/sites-available}"
NOM=invest.atelierby.be
CONF="$SITES/$NOM.conf"
CERT="$LE/live/$HOTE"

dire() { printf '[deploy] investisseurs : %s\n' "$*"; }
recharger() { systemctl reload apache2 && sleep 2; }

vhosts() {
  cat <<APACHE
# Écrit par shared/bin/invest_adresse.sh à chaque livraison : ne pas modifier ici.
<VirtualHost *:80>
    ServerName $HOTE
    DocumentRoot $WEB
    <Directory $WEB>
        AllowOverride None
        Require all granted
    </Directory>
    RewriteEngine On
    RewriteCond %{REQUEST_URI} !^/\.well-known/acme-challenge/
    RewriteRule ^ https://$HOTE%{REQUEST_URI} [R=301,NE,END]
</VirtualHost>
APACHE
  [[ -e "$CERT/fullchain.pem" ]] || return 0
  cat <<APACHE
<VirtualHost *:443>
    ServerName $HOTE
    DocumentRoot $WEB
    <Directory $WEB>
        AllowOverride None
        Require all granted
    </Directory>
    RewriteEngine On
    # La gestion : l'adresse de l'équipe, où la connexion du siège existe.
    RewriteRule ^/invest/gestion(/.*)?\$ $EQUIPE/invest/gestion/ [R=302,END]
    RewriteRule ^/invest/api/cockpit/invest/gestion(/|\$) - [R=404,END]
    # L'API : les routes des investisseurs seulement, jamais le reste du cockpit.
    RewriteCond %{REQUEST_URI} !^/invest/api/cockpit/invest/
    RewriteRule ^/invest/api(/|\$) - [R=404,END]
    # Tout le reste mène à la page d'appel.
    RewriteCond %{REQUEST_URI} !^/invest/
    RewriteRule ^ /invest/ [R=302,END]
    SSLEngine on
    SSLCertificateFile $CERT/fullchain.pem
    SSLCertificateKeyFile $CERT/privkey.pem
APACHE
  [[ -e "$LE/options-ssl-apache.conf" ]] && echo "    Include $LE/options-ssl-apache.conf"
  echo "</VirtualHost>"
}

# Écrit la configuration si elle change ; refusée par Apache, l'ancienne revient.
poser() {
  local neuf avant=""
  neuf="$(vhosts)"
  [[ -e "$CONF" ]] && avant="$(cat "$CONF")"
  if [[ "$neuf" == "$avant" && -e "${SITES%/*}/sites-enabled/$NOM.conf" ]]; then return 0; fi
  printf '%s\n' "$neuf" > "$CONF"
  a2ensite "$NOM" >/dev/null
  if apache2ctl configtest >/dev/null 2>&1; then recharger; return $?; fi
  apache2ctl configtest 2>&1 | tail -3
  if [[ -n "$avant" ]]; then printf '%s\n' "$avant" > "$CONF"; else a2dissite "$NOM" >/dev/null; rm -f "$CONF"; fi
  dire "configuration refusée par Apache, l'ancienne est remise."
  return 1
}

mkdir -p "$WEB/.well-known/acme-challenge" && chmod 755 "$WEB" "$WEB/.well-known" "$WEB/.well-known/acme-challenge"
poser || exit 0

if [[ ! -e "$CERT/fullchain.pem" ]]; then
  dire "$HOTE mène à : $(getent ahostsv4 "$HOTE" | awk '{print $1}' | sort -u | tr '\n' ' ')"
  CB=""; for c in "${INVEST_CERTBOT:-/snap/bin/certbot}" "$(command -v certbot || true)"; do [[ -x "$c" ]] && { CB="$c"; break; }; done
  if [[ -z "$CB" ]]; then dire "certbot introuvable, pas de https."; exit 0; fi
  if ! timeout 150 "$CB" certonly --webroot -w "$WEB" -d "$HOTE" --cert-name "$HOTE" --non-interactive --agree-tos \
      --register-unsafely-without-email --keep-until-expiring --deploy-hook "systemctl reload apache2" 2>&1 | tail -12; then
    dire "certificat non obtenu (l'adresse n'est peut-être pas encore connue partout) : la prochaine livraison réessaie."
    exit 0
  fi
  poser || exit 0
fi


for u in / /invest/ /invest/api/cockpit/invest/public /invest/api/cockpit/stores /invest/gestion/ /consulant_bo/; do
  dire "https://$HOTE$u → $(curl -s -o /dev/null -m 20 --resolve "$HOTE:443:127.0.0.1" -w '%{http_code} %{redirect_url}' "https://$HOTE$u")"
done
exit 0
