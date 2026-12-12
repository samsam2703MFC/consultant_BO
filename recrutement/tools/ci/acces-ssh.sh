# Accès SSH des workflows du Recrutement (.github/workflows/recrutement-*.yml). Lu par `source`, depuis recrutement/.
#
# Le CRM a quitté son dépôt (atelier-espace-candidat) pour consultant_BO le 12/12/2026. Ses workflows passaient par
# une clé (secrets SSH_HOST, SSH_USER, SSH_PORT, SSH_KEY) ; ceux du cockpit, par le mot de passe root du même serveur
# (secret DEPLOY_SSH_PASSWORD). Les deux marchent :
#   - SSH_KEY posé : la clé est écrite dans ~/.ssh/id_deploy, comme avant ;
#   - sinon, SSHPASS (DEPLOY_SSH_PASSWORD) : sshpass est installé et une commande « ssh » qui le passe est mise en
#     tête du PATH de l'étape — les « ssh -i ~/.ssh/id_deploy … » et « rsync -e ssh » des workflows ne changent pas.
# L'hôte et le compte manquants prennent ceux du cockpit (185.180.206.46, root).

mkdir -p ~/.ssh
SSH_HOST="${SSH_HOST:-185.180.206.46}"
SSH_USER="${SSH_USER:-root}"
SSH_PORT="${SSH_PORT:-22}"
export SSH_HOST SSH_USER SSH_PORT

if [ -n "${SSH_KEY:-}" ]; then
  if echo "$SSH_KEY" | base64 -d 2>/dev/null | grep -q "PRIVATE KEY"; then
    echo "$SSH_KEY" | base64 -d > ~/.ssh/id_deploy
  else
    printf '%s\n' "$SSH_KEY" > ~/.ssh/id_deploy
  fi
  chmod 600 ~/.ssh/id_deploy
elif [ -n "${SSHPASS:-}" ]; then
  export SSHPASS
  if ! command -v sshpass >/dev/null 2>&1; then
    sudo timeout 120 apt-get install -y -qq sshpass >/dev/null 2>&1 \
      || { sudo timeout 90 apt-get update -qq && sudo timeout 120 apt-get install -y -qq sshpass >/dev/null; }
  fi
  mkdir -p "$HOME/.local/bin-ssh"
  cat > "$HOME/.local/bin-ssh/ssh" <<'ENVELOPPE'
#!/bin/sh
# sshpass devant le vrai ssh ; l'option -i d'une clé absente est ignorée par ssh (simple avertissement).
exec sshpass -e /usr/bin/ssh -o PreferredAuthentications=password,keyboard-interactive -o PubkeyAuthentication=no "$@"
ENVELOPPE
  chmod +x "$HOME/.local/bin-ssh/ssh"
  export PATH="$HOME/.local/bin-ssh:$PATH"
  : > ~/.ssh/id_deploy; chmod 600 ~/.ssh/id_deploy
else
  echo "::error title=Accès SSH::Ni SSH_KEY ni DEPLOY_SSH_PASSWORD dans les secrets du dépôt (Settings → Secrets and variables → Actions)."
  exit 1
fi
