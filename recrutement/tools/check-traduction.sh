#!/bin/sh
# La couche de traduction existe en trois copies (trois applications déployées
# séparément, même base). Elles doivent rester identiques.
set -e
cd "$(dirname "$0")/.."
src=app/crm/api/lib/traduction.php
for c in app/api/traduction.php app/franchise/api/traduction.php; do
  if ! cmp -s "$src" "$c"; then echo "DIVERGENCE : $c diffère de $src — recopiez-le." >&2; exit 1; fi
done
echo "traduction.php : 3 copies identiques."
# Graph API Meta (formulaires Facebook) : CRM et page franchise.
if ! cmp -s app/crm/api/lib/meta_graph.php app/franchise/api/meta_graph.php; then
  echo "DIVERGENCE : app/franchise/api/meta_graph.php diffère de app/crm/api/lib/meta_graph.php — recopiez-le." >&2; exit 1
fi
echo "meta_graph.php : 2 copies identiques."
# Questionnaires (titre de section, disponibilités, lien public) : trois copies.
for c in app/api/formulaires.php app/franchise/api/formulaires.php; do
  if ! cmp -s app/crm/api/lib/formulaires.php "$c"; then echo "DIVERGENCE : $c diffère de app/crm/api/lib/formulaires.php — recopiez-le." >&2; exit 1; fi
done
echo "formulaires.php : 3 copies identiques."
# Fichiers des projets (Drive du CRM, Documents de l'espace candidat) : deux copies.
if ! cmp -s app/crm/api/lib/projets.php app/api/projets.php; then
  echo "DIVERGENCE : app/api/projets.php diffère de app/crm/api/lib/projets.php — recopiez-le." >&2; exit 1
fi
echo "projets.php : 2 copies identiques."
# SMS (client SMSAPI, SMS du premier e-mail, copie) : CRM et page franchise.
if ! cmp -s app/crm/api/lib/sms.php app/franchise/api/sms.php; then
  echo "DIVERGENCE : app/franchise/api/sms.php diffère de app/crm/api/lib/sms.php — recopiez-le." >&2; exit 1
fi
echo "sms.php : 2 copies identiques."
