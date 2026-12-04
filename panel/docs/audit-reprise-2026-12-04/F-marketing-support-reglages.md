# Audit F — Marketing et vente en ligne, Finances (hors factures), Assistance, Réglages, autres routes

Lecture seule, 04/12/2026. Panel = `/home/user/TFB-Panel`, dashboard = `/home/user/consultant_BO/panel`.
Abréviations : `btq` = `panel/src/boutique_tfb.php` + `panel/public/dashboard/boutique.js` ; `cpg` = `campagnes_tfb.php` +
`campagnes.js` ; `ast` = `assistance_tfb.php` + `assistance.js` ; `red` = `redevances_tfb.php` + `redevances.js` ;
`rgl` = `reglages_tfb.php` + `reglages.js` ; `fr` = `panel/src/frais.php` + `dashboard.js` (onglet Frais de la Trésorerie).
Vérifié dans le code (corps envoyés, contrôles), pas dans les LISEZMOI.

---

## 1. `/franchise/campaigns` — Kampanie (liste, fiche, assistant, « CRM »)

Panel : `core/Routes/Franchise/CampaignRoutes.php`, `controllers/Franchise/CampaignController.php`,
`repositories/Franchise/CampaignRepository.php`, `views/franchise_campaign/*`, `public/assets/js/campaign-wizard.js`.
Toutes les routes vont à `/panel/shops/{s}/franchise/campaigns[...]`.

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Liste + filtres q / statut / public (target) / portée (scope), réinitialiser | GET `/panel/shops/{s}/franchise/campaigns` | `campagnes_tfb.php:456` (`ep_campagnes_liste`), `campagnes.js:85` (seg statut + q + cible + portée + type) | présente | — |
| « Créer » / reprendre un brouillon / modifier | GET `…/campaigns/builder` | `campagnes_tfb.php:472`, `campagnes.js:196` (`ouvrirEd`) | présente | — |
| Fiche : statut, portée, brief, cible, dates | GET `…/campaigns/{id}` | `campagnes.js:160` | présente | — |
| Fiche : suivi budget / alloué / dépensé, classement des boutiques (pièces, objectif, atteinte, progression, éligible) | idem (`monitor`) | `campagnes_tfb.php:310` (`cpgSuiviDe`), `campagnes.js:174` | présente | — |
| Fiche : « Leads » (entonnoir open/won/lost/archived + liste nom, boutique, étape) = le CRM des campagnes | idem (`leads`, `monitor.funnel`) | `campagnes.js:178-179` | présente (lecture) | La création des leads (`create_crm_leads`) est cachée au panel lui-même : rien à reprendre |
| Enregistrer (id, version, name, description, client_target, status, starts_on, ends_on, brief) ; 409 conflit de version | POST `…/campaigns` | `campagnes_tfb.php:362` (`cpgCorps`), `:527` | présente | — |
| Contrôles de l'assistant : champs requis à la publication, remise < marge, valeurs par mécanique (PERCENT, CROSSED_PRICE, BUNDLE_FIXED, BUY_X_GET_Y), format exigé si visuel, questions de caisse (≥ 2 options), dérivation des objectifs boutique/produit | — | `campagnes.js:380-422`, `:210` (`deriver`) | présente | — |
| « Analyser les ventes » | POST `…/campaigns/analysis` {brief} | `campagnes_tfb.php:555`, `campagnes.js:452` | présente | — |
| Import d'une photo (base64, 7,1 Mo) | POST `…/campaigns/{id}/images` {image} | `campagnes_tfb.php:569`, `campagnes.js:458` | présente | — |

En plus / autrement : liste triée « locales d'abord », campagnes d'une autre boutique écartées ; campagne du réseau relue
avant écriture et refusée (403) ; la liste vit sous les campagnes du réseau de Mon marketing (`?mk=campagnes`).

## 2. `/marketing-materials` — Materiały marketingowe

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Liste, recherche texte, filtre par type | GET `/shops/{s}/marketing-materials`, GET `/marketing-material-types` | `campagnes_tfb.php:500` (`ep_supports`), `campagnes.js:471` | présente | — |
| Fenêtre « détails » (titre, résumé, statut, visible du/au, créé le, lien) | (GET `/marketing-materials/{id}` au dépôt, non utilisé par la vue) | ligne de tableau avec résumé, dates, état, « Ouvrir » | présente (autrement : pas de modale) | — |
| « Ajouter un contenu » | — (admin) | — | hors périmètre franchisé | — |

Autrement : un support destiné à d'autres boutiques seulement est écarté (`cpgSupportDuMagasin`) ; sans compte du magasin,
lu avec le compte du cockpit.

## 3. `/shops/devices` — Urządzenia

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Tableau des appareils (nom, type) | GET `/panel/shops/{s}/order-printer` | `reglages_tfb.php:232`, `reglages.js:83` | présente | — |
| Choix de la caisse (type POS seulement) qui imprime les commandes en ligne, Enregistrer | PUT `/panel/shops/{s}/order-printer` {device_id} | `reglages_tfb.php:241` | présente | — |
| Relire | GET idem | bouton relire du module | présente | — |

## 4. `/shops/product-label-printer` — Drukarka etykiet

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Appareil (ou aucun), case « impression automatique à la réception » | GET/PUT `/shops/{s}/product-label-printing/settings` {device_id\|null, auto_receipts} | `reglages_tfb.php:257-279`, `reglages.js:96` | présente | — |

## 5. `/webshop/settings` — Ustawienia sklepu internetowego (tous les sous-formulaires)

Panel : `controllers/Webshop/SettingsController.php`, `repositories/Webshop/SettingsRepository.php`,
`views/webshop-settings/index.twig`, `public/assets/js/webshop-settings.js`. Dashboard : Marketing › Boutique en ligne,
onglet Réglages (`boutique.js:196`), chaque bloc s'enregistre seul.

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Fuseau horaire (toutes les zones IANA) | PUT `/panel/shops/{s}/webshop-settings` {scope:"timezone", settings:{timezone}} | `boutique_tfb.php:469`, `boutique.js:118` | présente | Liste limitée à `Europe/*` (+ la zone lue) ; le serveur accepte toute zone |
| Retrait / Livraison : actif, jours 1–7, horaires début–fin, heure limite, délai 0–720 h, capacité/créneau (≥1 si actif, ≤100 000), durée 5–1440 min | PUT idem {scope:"collect"\|"delivery", settings:{m_enabled, m_open_days, m_hours_start, m_hours_end, m_cutoff, m_lead_hours, m_capacity_per_slot, m_slot_duration_min}, slots:{m:[{start,end}]}} | `boutique_tfb.php:124` (`btqCorpsMode`), `boutique.js:96` | présente | — (mêmes champs, mêmes bornes) |
| Créneaux : ajouter, retirer, sans chevauchement, ≥1 si actif | idem (slots) | `boutique.js:357-359` | présente | — |
| « Générer selon les horaires » (confirmation si déjà des créneaux) | — (côté client) | `boutique_tfb.php:160` (`btqGenerer`), `boutique.js:360` | présente (autrement) | Le panel ajoute un dernier créneau tronqué à l'heure de fin (`Math.min`) ; le dashboard ne le crée pas (`$t + $duree <= fin`) |
| Créneau utilisé par une restriction (WEBSHOP_PICKUP_SLOT_IN_USE : créneau + produits) | réponse 409 | `boutique_tfb.php:402-405` | présente | — |
| Exceptions par date : date (unique), type fermé/personnalisé, motif ≤200, retrait et livraison « selon la semaine / ouvert / fermé » + plages | PUT webshop-settings {scope:"exceptions", exceptions:[{exception_date, type, reason, collect_enabled, collect_hours_start/end, delivery_…}]} | `boutique_tfb.php:180`, `boutique.js:125` | présente | — |
| Restrictions de retrait : type produit / catégorie / groupe, élément (liste cherchable), heure limite, premier créneau du lendemain ; ajouter, modifier, annuler, supprimer (confirmation) | GET/POST `/panel/shops/{s}/webshop-pickup-cutoffs`, PUT/DELETE `…/{id}` {product_id\|category_id\|category_group_id, cutoff_time, minimum_slot_id} | `boutique_tfb.php:494-525`, `boutique.js:155`, `:315` | présente | Liste de cibles en `<select>` simple (pas de recherche comme Choices.js) — confort |
| Réductions par jour : 7 jours, % 0–100, panier minimum ≥ 0 | GET/PUT `/panel/shops/{s}/webshop-weekday-discounts` {discounts:[{weekday, discount_percent, minimum_cart_gross}]} | `boutique_tfb.php:483`, `boutique.js:143` | présente | — |
| Boîte e-mail SMTP : active, serveur, port 1–65535, chiffrement SMTPS/STARTTLS, utilisateur, mot de passe (requis la 1re fois), expéditeur, nom, adresse de réponse | GET/PUT `/panel/shops/{s}/webshop-mail-settings` {enabled, host, port, encryption, username, password, from_email, from_name, reply_to_email} | `boutique_tfb.php:527` (`btqCorpsMail`), `boutique.js:175` | présente | — |
| « Envoyer un e-mail de test » (actif et configuré) | POST `/panel/shops/{s}/webshop-mail-settings` {} | `boutique_tfb.php:542`, `boutique.js:323` | présente | — |
| Lien « Paiements » | — | onglet Paiements | présente | — |

## 6. `/webshop/delivery-interests` — Zgłoszenia obszarów dostawy

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Tableau : zone (CP, ville), société, effectif, contact (mailto), notification (envoyée/échec/en attente), reçue le, statut | GET `/panel/shops/{s}/webshop-delivery-interests` | `bureaux_dev.php:759`, `clients.js:727-772` (Livraison › Bureaux, « Demandes hors zone ») | présente | — |
| Changer le statut (new / reviewing / contacted / closed) | PATCH `…/webshop-delivery-interests/{id}` {management_status} | `boutique_tfb.php:580` via `bureaux_dev.php:785`, `clients.js:775` | présente | — |
| Filtre par statut avec compteurs (4 statuts) | — | ouvertes / « voir les clôturées » seulement (`clients.js:737`) | partielle | Filtre par chacun des 4 statuts et leurs nombres |
| Recherche texte | — | — | absente | Champ de recherche (CP, ville, société, e-mail) |
| Actualiser | GET | relu après chaque action | présente | — |

En plus : copie gardée au cockpit, « Renvoyer », « Créer le bureau », distance au magasin.

## 7. `/webshop/payments` — Płatności internetowe (Stripe)

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Statut (vendeur, environnement, compte, encaissement, virements, à compléter, raison, reprise + référence) | GET `/panel/shops/{s}/webshop-stripe/status` | `boutique_tfb.php:442`, `boutique.js:207` | présente | — |
| « Vérifier / Actualiser » | POST `…/webshop-stripe/refresh` {} | `boutique_tfb.php:557` | présente | — |
| Connecter / poursuivre : case « je confirme le vendeur », case de relance après rejet, ouverture chez Stripe (hôtes contrôlés) | POST `…/webshop-stripe/onboarding` {confirm_seller, retry_confirmed?, return_url, refresh_url} | `boutique_tfb.php:555-577` | présente | — |
| Retour de Stripe (?stripe=return\|refresh) | — | `boutique.js:409` | présente | — |
| « Copier les détails pour le support » (presse-papiers) | — | — | absente | Confort : un bouton qui copie statut + référence |

## 8. `/Shop/maintenance` — Koszty sklepu (coûts du magasin)

Panel : routage hérité `core/App.php` → `controllers/Shop.php` (maintenance, addCost, updateCost/{id}, deleteCost/{id},
loadCostData/{AAAA-MM}, copyCosts), `services/ShopCostService.php`, `repositories/ShopCostRepository.php`,
`views/shop/costs.twig`. Dashboard : Trésorerie › Frais (`dashboard.js:7572-7790`, `panel/src/frais.php`).

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Choix du mois (n'importe lequel, champ `month`) | — | `dashboard.js:7584` (‹ ›), plafonné au mois en cours (`frais.php:23`, `dashboard.js:7638`) | partielle | Lire un mois futur (les frais déjà posés pour la suite de l'année ne se voient pas) |
| Tableau : nom du type, date, montant, description, total | GET `/costs` (types), GET `/shops/{s}/costs?period=AAAA-MM` | `frais.php:30` lit **`/shops/{s}/owner/costs?period=`** ; `dashboard.js:7598` (poste, type, montant) | partielle | Colonnes date et description séparées (le libellé = description, la date n'est pas montrée) ; autre route lue que le panel |
| « Ajouter » : type (obligatoire), date (obligatoire, n'importe quel jour), montant (obligatoire), description (facultative) | POST `/shops/{s}/costs` {id_cost, date, amount, description} | `frais.php:349` (`wr_exploitation_frais_ajout`), formulaire `dashboard.js:7700` | présente (autrement) | La date est toujours le 1er du mois (`phCorpsFrais`) ; le libellé (description) y est obligatoire. En plus : répétition jusqu'en décembre / toute l'année, montant total réparti, TVA du poste |
| Modifier une ligne (crayon : type, date, montant, description) | PATCH `/shops/costs/{id}` {id_cost, date, amount, description} | — | **absente** | Toute correction d'un frais saisi |
| Supprimer une ligne (confirmation) | DELETE `/shops/costs/{id}` | `frais.php:426` seulement pour les lignes créées depuis le dashboard (« Annuler cet ajout », 90 jours) | partielle | Supprimer n'importe quel frais du mois |
| « Copier du mois précédent » (confirmation, message si rien à copier) | POST `/shops/{s}/costs/copy` {target_period} | — | **absente** | Le geste mensuel le plus courant |

Autrement : écrit avec le compte du cockpit (`PanelApi`), pas celui du magasin ; « TVA comprise ? » et taux par poste
(table `panel_frais_tva`) ; part des frais dans le P&L du jour.

## 9. `/royalties` — Opłaty franczyzowe

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Bandeau état du compte (retard, total en retard, accès restreint) | GET `/panel/royalties/billing-status` | `redevances_tfb.php:143`, `redevances.js:75` | présente | — |
| Liste (n°, période, émise, échéance, montant TTC, statut, paiement), filtres statut facture et statut paiement | GET `/panel/royalties/invoices` | `redevances_tfb.php:135`, `redevances.js:94-108` | présente | — |
| Détail (montants, CA, %, TVA, lignes, historique des paiements, vendeur/banque/destinataire) | GET `/panel/royalties/invoices/{id}` | `redevances_tfb.php:115`, `redevances.js:114` | présente | — |
| PDF | GET `/panel/royalties/invoices/{id}/pdf` | `redevances_tfb.php:170` (`dmOriginal`) | présente | — |
| Payer (Stripe Checkout) | POST `…/invoices/{id}/pay` [] | `redevances_tfb.php:177` (nouvel onglet) | présente | — |
| Retour de Stripe / « Rafraîchir le statut » | POST `…/invoices/{id}/reconcile` {checkout_session_id} | `redevances_tfb.php:196` envoie `checkout_session_id: null` | présente (autrement) | Stripe ramène au panel TF Buddy (l'API ne prend pas d'URL de retour) ; le magasin revient lui-même et clique « Vérifier » |
| Lien « Abonnement » | — | — | confort | — |

## 10. `/cases/requests`, `/cases/new`, `/cases/team` — Zgłoszenia, Nowe zgłoszenie, Konsultanci

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Liste, filtres statut / sujet (area_key) / q, compteurs | GET `/cases?status=&area_key=&q=`, GET `/cases/stats` | `assistance_tfb.php:372`, `assistance.js:121` | présente | — |
| Détail + pièces (URL présignée) | GET `/cases/{id}?include=attachments`, GET `/attachments/{id}/presigned-url` | `assistance_tfb.php:406`, `:428` | présente | — |
| Nouvelle demande : sujet (req.), titre (req., 200), description (req.), contexte, réunion à venir, pièces multiples | POST `/cases` {area_key, title, description, context, id_meeting, shop_id} puis POST multipart `/cases/{id}/attachments` | `assistance_tfb.php:219`, `:531`, `:605` ; `assistance.js:173` | partielle | Types de fichiers : le panel accepte aussi .doc .docx .xls .xlsx .txt .zip ; le dashboard seulement JPEG/PNG/GIF/WebP/PDF/MP4 (`AST_FICHIERS`) |
| Consultants : équipe, domaines, missions, « Soumettre une demande » | GET `/panel/consultants`, GET `/consultant-memberships/{id}/area-descriptions` | `assistance_tfb.php:476-506`, `assistance.js:278` | présente | — |

En plus : la demande passe par le helpdesk du cockpit (urgent, passage du consultant, 4 photos, SMS au bureau).

## 11. `/demands` (Espace Demandes, routes `Demands/*`)

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Liste filtrée (statut, type, q) + stats | GET `/shops/{s}/demands`, `/shops/{s}/demands/stats` | `assistance_tfb.php:444`, `assistance.js:199` | présente | — |
| Créer : réseaux sociaux / nouveau produit / développement (mêmes champs `meta`) | POST `/demands` {type, title, description, meta, shop_id} | `assistance_tfb.php:237`, `:571` | présente | Pièces jointes : jointes après création depuis la fiche (autrement) |
| Fiche, commentaires publics, historique, pièces | GET `/demands/{id}?include=…`, POST `/demands/{id}/comments` {body, is_internal:false} | `assistance_tfb.php:468`, `:588` | présente | — |
| Changer le statut | PATCH `/demands/{id}/status` | — | hors périmètre (admin seulement au panel) | — |

## 12. `/meetings/schedule` — Spotkania

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| À venir / passées : titre, date, heure, lieu, lien, ordre du jour, annulée, « dans N jours » | GET `/panel/shops/{s}/meetings` (+ `/upcoming`, `/past`) | `assistance_tfb.php:508`, `assistance.js:304-324` | présente | — |
| « Ajouter à Google Agenda », « Ouvrir le lien » | — | `assistance.js:296` | présente | — |
| Cartes-filtres « toutes / de groupe / individuelles » avec nombres, « effacer le filtre » | — | — | absente | Confort |

## 13. `/knowledge-base/resources` — Baza wiedzy

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Liste des ressources du magasin (titre, catégorie, statut, visible du/au, lien), recherche, filtre catégorie, fenêtre détail | GET `/shops/{s}/knowledge-base/resources`, GET `/knowledge-base/categories` | aucun écran du dashboard (grep : seul le portail Formation du siège lit `/knowledge-base/resources`, `formation/src/formation.php:255`, route non ouverte à un magasin par `ACCES_FRANCHISE`) | **absente** | La page entière pour le magasin |

## 14. `/email-templates/*` — Szablony wiadomości (facture, offre, commande de matières, relance aimable, relance ferme)

Panel : `controllers/Email/TemplateController.php`, `core/Services/Email/EmailTemplateRepository.php`,
`views/email/template/*.twig`, `public/assets/js/modules/email.js`.

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Choix du modèle (5) et de la langue FR/NL/EN/PL | GET `/shops/{s}/email-templates?type=&locale=` | `reglages_tfb.php:333`, `reglages.js:135` | partielle | Langue PL (sans usage en Belgique : confort) |
| Objet, corps, complément du franchiseur (lecture seule) | idem | texte seul (`rglTexteDe`) | présente | — |
| CC, CCi | PATCH `/email-templates/{id}` {email_bc, email_bcc, …} | `reglages_tfb.php:357` (5 adresses max, contrôlées) | présente | — |
| Complément du franchisé, éditeur riche (gras, couleur, liste, lien) + aide aux variables `[[ … ]]` + contrôle des variables inconnues | PATCH idem {franchisee_additional_body (HTML), subject_content, body_content} | texte brut → `<p>` (`rglHtmlDe`), variables cliquables et contrôlées (`reglages.js:145`) | partielle | Mise en forme : le complément est relu sans balises puis réécrit en paragraphes : **un complément mis en forme au panel perd gras, couleurs et liens au premier enregistrement depuis le dashboard** |
| Aperçu (fenêtre) | — | `reglages.js:151` (aperçu à côté) | présente | — |

## 15. `/billing` — Subskrypcja

| Élément du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| Licence (statut, valable jusqu'au, essai, délai de grâce) | GET `/panel/billing/status` | `reglages_tfb.php:403`, `reglages.js:198` | présente | — |
| Factures de la licence du magasin (`package_code=sklep`, `external_id`=magasin), PDF / page Stripe | GET `/panel/billing/invoices` | `reglages_tfb.php:185` | présente | — |
| Gérer (portail) / Payer / Renouveler / Souscrire | POST `/panel/billing/portal-session` {return_url}, POST `/panel/billing/checkout-session` {success_url, cancel_url} | `reglages_tfb.php:419` | présente | — |
| Retour de Checkout (réconciliation) | POST `/panel/billing/reconcile` {checkout_session_id} | `reglages_tfb.php:443` | présente | — |
| `GET /panel/billing/licenses` | au dépôt, non utilisé par une vue | — | sans objet | — |

## 16. Autres routes de ma part

| Route du panel | Appel API | Au dashboard | État | Ce qui manque |
|---|---|---|---|---|
| `ShopRoutes` `/sales/settings` + `/ajax/shops/product-menu-availability`, `/ajax/shops/combined-product-settings` | GET/PUT `/shops/{s}/product-menu-availability` {menu_available_days}, GET/PUT `/shops/{s}/combined-product-settings` {prices:{L,XL,XXL}} | `reglages_tfb.php:282-330` (Paramètres de vente) | présente | — |
| `ShopRoutes` `/ajax/shops/task-reminders` (fenêtre de rappel des tâches) | GET `/shops/{s}/task-reminders` | `personnel_tfb.php:261` (rappel au rail, pas de fenêtre bloquante) | présente (autrement) | — |
| `ShopRoutes` `/shops/me` (fiche du magasin : adresse, contact, banque, TVA, horaires, nb d'employés, identifiants Peppol) | `ShopService::getCurrent(['peppol_identifiers','employees'])` → GET `/shops/{s}?include=…` | pas d'écran ; les données servent aux documents (`doc_magasin.php:87`) | absente | Confort (lecture). Peppol : voir l'audit Factures |
| `ShopRoutes` `/ajax/shops/{id}/evaluations` | évaluations des services du magasin | par personne : `equipe_fiche.php:223` | partielle | Vue de toutes les évaluations du magasin (voir l'audit Équipe) |
| `ShopRoutes` `/shop-context`, `/shop-context/switch` | changement de magasin | `?shop=` du dashboard | sans objet | — |
| `FranchiseRoutes` réglages de préparation (heure limite, fuseau, version) | GET/POST `/panel/shops/{s}/franchise/preparation-settings` {cutoff_time, timezone, version} | `preparation_tfb.php:570` | présente | — |
| `FranchiseRoutes` changement d'état d'une commande | POST `…/franchise/orders/{id}/preparation-status` {expected_status, target_status} | `preparation_tfb.php:496` | présente | — |
| `FranchiseRoutes` fiche de production du jour, fiche de préparation, lot de fiches | GET `…/franchise/dashboard\|orders…?date=` | composées au gabarit (`preparation_tfb.php:311-400`) | présente (autrement) | — |
| `FranchiseRoutes` fiche de production d'une tournée (HTML / PDF) | GET `…/franchise/routes/{r}/production-sheet[.pdf]?date=` | PDF original `preparation_tfb.php:328` | présente | — |
| `FranchiseRoutes` liste de production bureau/site (HTML / PDF) | GET `…/routes/{r}/offices/{o}/sites/{s}/production-list[.pdf]` | PDF original `preparation_tfb.php:332` | présente | — |
| `FranchiseRoutes` **fiche de production bureau/site** (HTML / PDF) | GET `…/routes/{r}/offices/{o}/sites/{s}/production-sheet[.pdf]?date=` | — | absente | Le document par bureau/site |
| `Assistant` `/ajax/assistant/ask` (assistant de navigation : « où trouver X », OpenAI) | — (pas l'API TF Buddy) | Rechercher (`barre_tfb.php`) + Assistant IA | autrement | — |
| `Helpers` `/app-context/mode`, `Infrastructure` `/ajax/tracking` | techniques (mode d'affichage, télémétrie) | — | sans objet | — |
| `Email` `/email` | vue statique du gabarit Mazer (`email_app.view.php`, aucun appel) | — | sans objet | — |
| `Communication/MeetingRoutes` `/ajax/meetings` | GET `/panel/shops/{s}/meetings*` | voir §12 | présente | — |
| `Pwa/*` | — | — | voir ci-dessous | — |

**PWA — ce qu'elle offre que le dashboard au téléphone n'a pas** : le menu marque `"pwa": true` Campagnes, Appareils,
Imprimante d'étiquettes, Réglages du webshop, Demandes de zone de livraison, Paiements en ligne, Redevances, Base de
connaissance et Abonnement : la PWA les ouvre au téléphone, alors que le dashboard réserve à l'ordinateur la Boutique en
ligne (`dashboard.js:8053`), les Réglages TF Buddy et les Redevances (`panel/CLAUDE.md`, « pas au téléphone ») ; la base
de connaissance n'existe nulle part au dashboard. Les autres écrans de la PWA (accueil avec CA du jour et alertes de
stock sous le minimum, mon planning, mes tâches, mon profil, employés et matrice de compétences, notifications) ont leur
équivalent au dashboard ou dans l'app employés.

---

## Absentes et partielles, par importance

**Bloquant**
1. Frais — « Copier du mois précédent » absent : POST `/shops/{s}/costs/copy` {target_period: "AAAA-MM"}.
2. Frais — modifier un frais absent : PATCH `/shops/costs/{id}` {id_cost, date, amount, description}.
3. Frais — supprimer un frais quelconque (seuls les ajouts du dashboard s'annulent) : DELETE `/shops/costs/{id}`.

**Gênant**
4. Modèles d'e-mails — le complément du franchisé perd sa mise en forme (gras, couleurs, liens) à l'enregistrement : garder le HTML (liste blanche de balises) et l'envoyer tel quel dans PATCH `/email-templates/{id}` {franchisee_additional_body}.
5. Base de connaissance absente : GET `/shops/{s}/knowledge-base/resources` + GET `/knowledge-base/categories` (liste, recherche, catégorie, détail, lien).
6. Frais — mois futurs illisibles et date du frais imposée au 1er : lire GET `/shops/{s}/costs?period=` pour tout mois ; envoyer la date choisie dans POST `/shops/{s}/costs`.
7. Fiche de production par bureau/site absente : GET `/panel/shops/{s}/franchise/routes/{r}/offices/{o}/sites/{s}/production-sheet[.pdf]?date=`.
8. Assistance — pièces .doc/.docx/.xls/.xlsx/.txt/.zip refusées : élargir `AST_FICHIERS` (POST multipart `/cases/{id}/attachments`, `/demands/{id}/attachments`).

**Confort**
9. Demandes de zone de livraison — filtre par chacun des 4 statuts avec nombres et recherche texte (données déjà lues : GET `/panel/shops/{s}/webshop-delivery-interests`).
10. Réunions — filtres « de groupe / individuelles » (données déjà lues : GET `/panel/shops/{s}/meetings`).
11. Fiche du magasin (lecture : adresse, contact, banque, TVA, horaires) : GET `/shops/{s}` (Peppol : audit Factures).
12. Fuseau du webshop limité à `Europe/*` : proposer `DateTimeZone::listIdentifiers()` (PUT `/panel/shops/{s}/webshop-settings` {scope:"timezone"}).
13. « Générer les créneaux » : ajouter le dernier créneau tronqué comme le panel (client seulement).
14. Paiements Stripe — « copier les détails pour le support ».
15. Modèles d'e-mails — langue PL (`RGL_LANGUES_MODELE`).
16. Restrictions de retrait — liste des éléments sans recherche (des centaines de produits).

## Erreurs ou risques vus dans le code du dashboard

- `reglages_tfb.php:146` + `:371` : le complément est lu par `rglTexteDe` (balises ôtées) puis renvoyé par `rglHtmlDe` :
  perte de la mise en forme saisie au panel (voir 4).
- `boutique_tfb.php` (routes `/dashboard/boutique/*`) et `campagnes_tfb.php` n'appellent pas `btqBonMagasin` (défini
  `boutique_tfb.php:385`), contrairement à Réglages, Redevances et Assistance : un jeton reçu d'un autre magasin (l'en-tête
  `X-TFB-Jeton` passe avant le cookie `tfb_jeton_{shop}`, `tfb_magasin.php:35-48`) écrirait sous `/panel/shops/{shop}/webshop-*`
  avec ce jeton. TF Buddy ne compare pas toujours le magasin au jeton (dit dans `boutique_tfb.php:384`) : à aligner.
- `frais.php` : lecture par `/shops/{s}/owner/costs?period=` alors que le panel lit `/shops/{s}/costs?period=` ; l'annulation
  retrouve l'identifiant par `/shops/{s}/costs` (`frais.php:438`) : deux routes différentes pour la même liste, à vérifier
  qu'elles rendent les mêmes lignes. Les écritures partent avec le compte du cockpit, pas celui du magasin.
- `redevances_tfb.php:202` : `reconcile` toujours avec `checkout_session_id: null` (le retour de Stripe va au panel, pas au
  dashboard) : la vérification compte sur la réconciliation sans session.

## Pour la mémoire (session principale)

- Règle appliquée dans cet audit : toutes les données TF Buddy se lisent et s'écrivent par son API, jamais en SQL
  direct. Source : la mémoire du dépôt, note `feedback_tout_par_api_tfbuddy.md` (déjà enregistrée, rien à ajouter).
- Fait nouveau, source : le code (`frais.php:30`, `:438`) : le dashboard lit les frais par `/shops/{s}/owner/costs`,
  le panel par `/shops/{s}/costs`.
- Fait nouveau, source : le code (`boutique_tfb.php:385`) : `btqBonMagasin` protège Réglages, Redevances et Assistance,
  mais ni Boutique en ligne ni Campagnes.
