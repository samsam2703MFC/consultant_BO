#!/usr/bin/env bash
#
# Le compte SFTP d'une caméra du comptoir (28/12/2026, panel/src/comptoir_camera.php). À lancer à la main, en root, sur le
# serveur, une fois par caméra ; la livraison ne le lance jamais.
#
#   bash panel/bin/comptoir_compte_sftp.sh 12             crée le compte cam-12 et montre son mot de passe, une seule fois
#   bash panel/bin/comptoir_compte_sftp.sh 12 --mdp       un nouveau mot de passe
#   bash panel/bin/comptoir_compte_sftp.sh 12 --retirer   ferme le compte et efface son dépôt
#
# 12 est le numéro de la caméra dans Comptoir › Réglages. Le compte est enfermé dans son dossier, ne peut que déposer des
# fichiers, et n'ouvre ni terminal ni tunnel. Le mot de passe n'est accepté que pour ces comptes : le réglage général de SSH
# ne change pas. La configuration est vérifiée avant d'être chargée ; en cas d'erreur, elle est retirée.
set -euo pipefail
RACINE="${COMPTOIR_SFTP:-/srv/comptoir}"
SSHD_CONF="${COMPTOIR_SSHD:-/etc/ssh/sshd_config.d/60-comptoir.conf}"
GROUPE=comptoir-sftp
WEB="${COMPTOIR_WEB:-www-data}"
[[ $EUID -eq 0 ]] || { echo "À lancer en root." >&2; exit 1; }
[[ "${1:-}" =~ ^[0-9]{1,6}$ ]] || { echo "usage : $0 <numéro de caméra> [--mdp|--retirer]" >&2; exit 2; }
COMPTE="cam-$1"; ACTION="${2:-}"

mdp() {
  local m; m="$(head -c 24 /dev/urandom | base64 | tr -d '/+=\n' | cut -c1-24)"
  printf '%s:%s\n' "$COMPTE" "$m" | chpasswd
  printf '\n  Compte       : %s\n  Mot de passe : %s\n  Dossier      : /depot\n\nÀ recopier dans la caméra maintenant : il ne sera plus montré.\n' "$COMPTE" "$m"
}

case "$ACTION" in
  --retirer)
    id "$COMPTE" >/dev/null 2>&1 || { echo "Le compte $COMPTE n'existe pas." >&2; exit 1; }
    userdel "$COMPTE"; rm -rf -- "${RACINE:?}/$COMPTE"; echo "Compte $COMPTE retiré."; exit 0 ;;
  --mdp)
    id "$COMPTE" >/dev/null 2>&1 || { echo "Le compte $COMPTE n'existe pas." >&2; exit 1; }
    mdp; exit 0 ;;
  "") ;;
  *) echo "option inconnue : $ACTION" >&2; exit 2 ;;
esac
id "$COMPTE" >/dev/null 2>&1 && { echo "Le compte $COMPTE existe déjà (--mdp pour un nouveau mot de passe)." >&2; exit 1; }

# SSH d'abord : s'il refuse la configuration, aucun compte n'est créé.
if [[ ! -f "$SSHD_CONF" ]]; then
  if [[ -z "${COMPTOIR_SSHD:-}" ]] && ! grep -qE '^\s*Include\s+/etc/ssh/sshd_config\.d/' /etc/ssh/sshd_config; then
    echo "/etc/ssh/sshd_config n'inclut pas sshd_config.d : rien n'a été changé." >&2; exit 1
  fi
  getent group "$GROUPE" >/dev/null || groupadd --system "$GROUPE"
  cat > "$SSHD_CONF" <<CONF
# Les caméras du comptoir (panel/bin/comptoir_compte_sftp.sh) : dépôt de photos seulement.
Match Group $GROUPE
    PasswordAuthentication yes
    AuthenticationMethods password
    ChrootDirectory $RACINE/%u
    ForceCommand internal-sftp -u 0007 -d /depot
    PermitTTY no
    AllowTcpForwarding no
    AllowAgentForwarding no
    X11Forwarding no
    PermitTunnel no
Match all
CONF
  chmod 644 "$SSHD_CONF"
  if [[ -z "${COMPTOIR_SSHD:-}" ]]; then
    if ! sshd -t; then rm -f -- "$SSHD_CONF"; echo "SSH refuse cette configuration : retirée, rien n'a changé." >&2; exit 1; fi
    systemctl reload ssh 2>/dev/null || systemctl reload sshd
  fi
fi

# Le dossier d'enfermement est à root (exigé par SSH) ; le dépôt est à la caméra, et le site peut y lire et effacer (setgid).
install -d -o root -g root -m 755 "$RACINE" "$RACINE/$COMPTE"
useradd --no-create-home --home-dir /depot --shell /usr/sbin/nologin --gid "$WEB" --groups "$GROUPE" "$COMPTE"
install -d -o "$COMPTE" -g "$WEB" -m 2770 "$RACINE/$COMPTE/depot"
mdp
