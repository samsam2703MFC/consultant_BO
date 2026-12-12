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
# SMS (client SMSAPI, SMS du premier e-mail, copie) : CRM et page franchise.
if ! cmp -s app/crm/api/lib/sms.php app/franchise/api/sms.php; then
  echo "DIVERGENCE : app/franchise/api/sms.php diffère de app/crm/api/lib/sms.php — recopiez-le." >&2; exit 1
fi
echo "sms.php : 2 copies identiques."
# Recrutement des commerciaux (schéma + arrivée d'une candidature venue d'un formulaire Meta) : CRM et page franchise.
if ! cmp -s app/crm/api/lib/commerciaux_leads.php app/franchise/api/commerciaux_leads.php; then
  echo "DIVERGENCE : app/franchise/api/commerciaux_leads.php diffère de app/crm/api/lib/commerciaux_leads.php — recopiez-le." >&2; exit 1
fi
echo "commerciaux_leads.php : 2 copies identiques."
# Tables regroupées sous crm_ (migration à la première requête) : quatre copies, et db.php en trois.
for c in app/api/prefixe_crm.php app/franchise/api/prefixe_crm.php app/pwa_rec_own/api/prefixe_crm.php; do
  if ! cmp -s app/crm/api/prefixe_crm.php "$c"; then echo "DIVERGENCE : $c diffère de app/crm/api/prefixe_crm.php — recopiez-le." >&2; exit 1; fi
done
echo "prefixe_crm.php : 4 copies identiques."
for c in app/api/db.php app/franchise/api/db.php; do
  if ! cmp -s app/crm/api/db.php "$c"; then echo "DIVERGENCE : $c diffère de app/crm/api/db.php — recopiez-le." >&2; exit 1; fi
done
echo "db.php : 3 copies identiques."
# Clés d'intégration chiffrées (crm_keys) : trois copies, à côté de traduction.php / sms.php / mailer.php.
for c in app/api/cles.php app/franchise/api/cles.php; do
  if ! cmp -s app/crm/api/lib/cles.php "$c"; then echo "DIVERGENCE : $c diffère de app/crm/api/lib/cles.php — recopiez-le." >&2; exit 1; fi
done
echo "cles.php : 3 copies identiques."
# La connexion commune des consultants (12/12/2026) : copie identique de shared/src/erp_connexion.php du cockpit. Depuis
# le 12/12/2026 le CRM vit dans consultant_BO (recrutement/) : la copie du cockpit est à la racine du dépôt (..).
BO="${CONSULTANT_BO:-..}"
if [ -f "$BO/shared/src/erp_connexion.php" ]; then
  if ! cmp -s app/crm/api/lib/erp_connexion.php "$BO/shared/src/erp_connexion.php"; then echo "DIVERGENCE : app/crm/api/lib/erp_connexion.php diffère de $BO/shared/src/erp_connexion.php — recopiez-le." >&2; exit 1; fi
  echo "erp_connexion.php : copie identique à celle du cockpit."
else
  echo "DIVERGENCE : shared/src/erp_connexion.php du cockpit introuvable ($BO) — le CRM doit être lancé depuis recrutement/." >&2; exit 1
fi
