#!/usr/bin/env bash
#
# La veille d'Apache (02/01/2027) : s'il est tombé, le relever.
#
# Le 02/01/2027, le disque s'est rempli à 100 % et apache2 est mort à 04:52 CET (status=1/FAILURE).
# MySQL, lui, tournait toujours : le site ne répondait plus du tout, et RIEN ne l'a relancé — ni le
# ménage du disque (qui ne relance que MySQL), ni systemd (apache2.service n'avait pas de Restart=).
# Le site est resté mort 2 h 20 sans qu'aucune alerte ne parte.
#
# Deux filets, posés par bin/deploy.sh :
#   1. un Restart=on-failure sur apache2.service (/etc/systemd/system/apache2.service.d/cockpit.conf) :
#      systemd le relève en 10 s, au plus 5 fois par 5 minutes ;
#   2. ce script, toutes les 2 minutes par /etc/cron.d/cockpit-apache : il reprend la main quand systemd
#      a renoncé (limite de démarrages atteinte) ou quand le service a été arrêté sans échec.
#
#   bash bin/apache_veille.sh              relève Apache s'il est à terre ; muet s'il va bien
#   bash bin/apache_veille.sh --alerte     prévient en plus les abonnés « admin » du cockpit
#   bash bin/apache_veille.sh --etat       dit seulement où il en est, ne relance rien
#
# Ce script ne relance QUE sur un service à terre (`systemctl is-active` ≠ active). Un Apache vivant mais
# lent n'est pas touché : sur une machine à 1 Go de mémoire, le relancer sous la charge ferait pire.
# Une configuration invalide n'est jamais relancée en boucle : on le dit et on s'arrête.
set -uo pipefail

ALERTE=0; ETAT_SEUL=0
while [[ $# -gt 0 ]]; do
  case "$1" in
    --alerte) ALERTE=1; shift ;;
    --etat)   ETAT_SEUL=1; shift ;;
    *) echo "option inconnue : $1" >&2; exit 2 ;;
  esac
done

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ALIAS_PATH="${ALIAS_PATH:-/consulant_bo}"
log()  { printf '\033[1;34m[apache]\033[0m %s · %s\n' "$(date '+%Y-%m-%d %H:%M')" "$*"; }
warn() { printf '\033[1;33m[apache]\033[0m %s · %s\n' "$(date '+%Y-%m-%d %H:%M')" "$*"; }

# Le nom du service : apache2 sur Debian et Ubuntu, httpd ailleurs.
SVC="$(systemctl list-unit-files --no-legend 2>/dev/null | awk '{ print $1 }' | grep -m1 -E '^(apache2|httpd)\.service$' || true)"
[[ -n "$SVC" ]] || { warn "aucun service apache2/httpd sur cette machine — rien à veiller."; exit 0; }
configtest() { apache2ctl configtest >/dev/null 2>&1 || apachectl configtest >/dev/null 2>&1; }

etat="$(systemctl is-active "$SVC" 2>/dev/null || true)"
if [[ "$ETAT_SEUL" -eq 1 ]]; then
  log "${SVC} : ${etat}"
  printf '    %s → HTTP %s\n' "http://127.0.0.1${ALIAS_PATH}/" \
    "$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "http://127.0.0.1${ALIAS_PATH}/" 2>/dev/null || echo 000)"
  exit 0
fi

# Apache va bien : pas une ligne au journal, sinon il grossit de 720 lignes par jour pour rien.
[[ "$etat" == "active" ]] && exit 0

warn "${SVC} est « ${etat} » — le site ne répond pas. Tentative de relève."
df -hP / | awk 'NR==2 { printf "    disque / : %s utilisés sur %s (%s), %s libres\n", $3, $2, $5, $4 }'
systemctl status "$SVC" --no-pager -l 2>/dev/null | sed -n '1,6p' | sed 's/^/    /'

if ! configtest; then
  warn "la configuration d'Apache est invalide : rien n'est relancé (une relance en boucle n'y changerait rien)."
  { apache2ctl configtest || apachectl configtest; } 2>&1 | tail -5 | sed 's/^/    /'
  [[ "$ALERTE" -eq 1 ]] && php "$DIR/bin/apache_alerte.php" "$etat" "configuration invalide" 2>&1 | sed 's/^/    /'
  exit 1
fi

libre="$(df -Pm / | awk 'NR==2 { print $4 }')"
if [[ "$libre" -lt 50 ]]; then
  warn "seulement ${libre} Mo libres sur / : Apache ne tiendrait pas. Ménage d'abord."
  bash "$DIR/bin/menage_disque.sh" --force --mysql 2>&1 | sed 's/^/    /'
  libre="$(df -Pm / | awk 'NR==2 { print $4 }')"
fi

systemctl reset-failed "$SVC" 2>/dev/null || true
systemctl restart "$SVC" 2>&1 | sed 's/^/    /'
sleep 3
etat2="$(systemctl is-active "$SVC" 2>/dev/null || true)"
code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "http://127.0.0.1${ALIAS_PATH}/" 2>/dev/null || echo 000)"
if [[ "$etat2" == "active" && "$code" == "200" ]]; then
  log "${SVC} relancé : ${etat2}, ${ALIAS_PATH}/ → HTTP ${code} (${libre} Mo libres)."
  [[ "$ALERTE" -eq 1 ]] && php "$DIR/bin/apache_alerte.php" "$etat" "relancé" 2>&1 | sed 's/^/    /'
  exit 0
fi
warn "la relance n'a pas suffi : ${SVC} « ${etat2} », ${ALIAS_PATH}/ → HTTP ${code}."
journalctl -u "$SVC" --no-pager -n 15 2>/dev/null | tail -15 | sed 's/^/    /'
[[ "$ALERTE" -eq 1 ]] && php "$DIR/bin/apache_alerte.php" "$etat" "relance sans effet (HTTP ${code})" 2>&1 | sed 's/^/    /'
exit 1
