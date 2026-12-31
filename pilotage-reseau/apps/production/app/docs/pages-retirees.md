# Pages retirées

Nettoyage de l'ERP de production : écrans inutilisés ou en double, adresses sans bouton, fichiers du thème d'origine.
Aucune donnée ni table n'est supprimée. L'adresse d'une ancienne page ouvre la page qui la remplace ; une adresse
d'écriture retirée ne répond plus. `tests/retired_pages_test.php` vérifie cette liste et `tests/routes_links_test.php` vérifie
que chaque lien, appel, vue et fichier cité existe.

## Pages

| Ancienne page | Raison | S'ouvre maintenant |
| --- | --- | --- |
| `/test-product-stages` (liste, nouveau, modifier, supprimer) | Étapes de l'ancien suivi des nouveaux produits, remplacées par le tableau de développement | `/test-products/pipeline` |
| `/recipes/{id}/preparation-steps`, `/compositions/{id}/preparation-steps` | Ancien éditeur d'étapes, remplacé par l'instruction de recette et le champ des étapes de la recette. Les étapes enregistrées sont gardées | `/recipe-instructions/{id}` |
| `/material-suppliers/{id}/delete` | Suppression définitive sans bouton ; le fournisseur se désactive sur sa fiche | `/material-suppliers/{id}/edit` |
| `/product-categories/{id}/products/new` | Deuxième adresse du même formulaire | `/products/new` |
| `/price-lists/clients` | Ancienne liste des tarifs ; chaque tarif s'ouvre depuis le client | `/clients` |
| `/hr/recipe-competencies` | Les compétences d'une recette se saisissent dans la recette | `/production-employees` |

## Anciennes adresses de l'ERP d'origine

| Adresse | S'ouvre maintenant |
| --- | --- |
| `/products`, `/products/all` | `/workshop/products#/?erp=all` |
| `/settings/franchise-price-schedule` | `/price-lists/franchise` |
| `/price-lists/franchise`, `/settings/franchise-applications` | la page du même nom |

## Adresses fermées, sans écran qui les appelle

| Adresse | Ce qui fait le travail |
| --- | --- |
| Étapes de recette : `/ajax/recipes/{id}/preparation-steps…` | Instruction de recette |
| `/ajax/clients/{id}/franchise-product-snapshot/latest-successful` et `latest-attempt` | La page du catalogue du client charge elle-même ces données |
| `POST /ajax/communication/automations/dispatches/{id}/retry` | Bouton de relance dans la liste des envois |
| `GET /ajax/communication/differences/{id}/compose`, `POST /ajax/communication/payment-reminders/draft` | Fenêtre de rédaction des rappels |
| `POST /communication/templates/{id}`, `POST /settings/api-devices/new` | `POST /communication/templates`, `POST /devices/new` |
| `GET /ajax/translate/status`, `GET /ajax/settings/ai` | État affiché par la page elle-même |
| `POST /ajax/test-products/quick` | Création depuis le tableau de développement |
| `GET /ajax/forecast` | La page de prévision contient déjà ces données |
| `POST /ajax/materials/{id}/recalculate-related-recipe-costs` | Recalcul fait à chaque prix enregistré ; recalcul général dans Ustawienia |
| `/ajax/recipe-competencies`, `/ajax/recipes/{id}/competencies…` | Formulaire de la recette |

## Fichiers

- Vingt classes et vues citées nulle part (liste exacte dans `tests/retired_pages_test.php`) et le dossier `App/models`.
- Anciennes copies de TCPDF, PHPMailer et jsPDF dans `public/assets` (54 Mo) : les versions utilisées sont dans `public/vendor`.
- Restes du thème d'administration : bibliothèques, images d'exemple, feuilles de style pour écriture de droite à gauche.
- Ancienne bibliothèque d'arbres (`tree_graph`), chargée sur chaque page sans servir.
- `Bin/cost_analysis_section_smoke.php`, essai ponctuel ; la fonction `get_image`, sans appel.

## Écrans qui se ressemblent, gardés

| Écrans | Différence | Fusion possible |
| --- | --- | --- |
| `/cost-calculator`, `/month-close`, `/finances/costs` | Le calculateur contient les saisies du mois et le verrouillage. L'assistant guide huit étapes et renvoie au calculateur. Koszty usług miesiąca lit les factures de services et envoie leurs totaux au calculateur, où ils remplacent les montants saisis à la main ; l'assistant n'en parle pas et propose de recopier le mois précédent | Pas de fusion, mais un lien vers Koszty usług dans les étapes media, koszty stałe et logistyka de l'assistant. Retirer le calculateur ferait perdre la saisie détaillée, retirer Koszty usług ferait perdre le contrôle des factures |
| `/communication/email-settings`, `/mail/settings` | Le premier règle les boîtes de l'entreprise (documents, rappels), avec le droit Ustawienia. Le second règle la boîte de chaque personne | Non : les droits et les boîtes sont différents |
| `/settings`, `/other-settings` | Le premier est un sommaire de liens, le second contient les paramètres (stock, alertes, nouveaux produits, production) | Oui : un onglet Parametry dans Ustawienia. Rien n'est perdu si l'ancienne adresse redirige |
| `/my-card`, `/workshop/manager` | La fiche A4 est la seule vue du responsable de production. L'autre page est réservée à l'administrateur (objectifs, rapport, prime, entretien, audit) | Non : le responsable perdrait sa fiche ou verrait la prime et l'entretien |
