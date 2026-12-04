# Audit fonctionnel · part 7 · Équipe, marketing, réglages (04/12/2026)

Le dashboard magasin face au panel TF Buddy, pour :

- **Mon équipe** : liste, Nouvelle personne, désactiver, fiche, planning, tâches.
- **Vendre › Concurrence.**
- **Marketing** : Boutique en ligne, Campagnes.
- **Assistance.**
- **Réglages TF Buddy.**
- **Trésorerie** : Redevances, Frais.

Comment ça a été vérifié :

- **Au banc.** Serveur `127.0.0.1:8417`, données fictives. Le banc a été copié dans le dossier de travail (hors dépôt),
  avec trois ajouts :
  - un enregistreur des requêtes `POST|PATCH|DELETE /schedule` et `PATCH /employees/*`, qui note aussi le compte qui
    écrit ;
  - la racine du dépôt en chemin absolu ;
  - `reglages_sim.php` qui rend `email_type` en majuscules, comme TF Buddy (voir § 9).

  Les écritures ont été relues dans les `banc-*-ecrit.json`. Les écrans ont été passés avec Playwright (`fr-BE`,
  `deviceScaleFactor: 1`).
- **Sur les vraies données, en lecture seule.**
  - Le cockpit en ligne, en GET.
  - TF Buddy par le proxy, en GET.
- **Repères dans le rapport.**
  - « vu » : observé au banc ou sur les vraies données.
  - « déduit » : lu dans le code seulement.
- **Chemins abrégés.**
  - `p/` = `panel/`.
  - `P:` = racine du dépôt TFB-Panel.

Les personnes du banc sont citées par leur numéro. Aucun PIN, mot de passe, jeton ni identifiant de connexion n'est
recopié ici.

---

## 1. Mon équipe : la liste, Nouvelle personne, désactiver

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Liste de l'équipe (badge téléphone, PIN posé) | `P:repositories/EmployeeRepository.php:16`, GET `/shops/{s}/employees` | `p/src/personnel_tfb.php:327-340` | **pareil** | vu. Liste blanche : ni téléphone en clair, ni identifiant, ni PIN ; « PIN posé » = `pin_set`. |
| Nouvelle personne : champs | `P:views/employee/new.twig:31-112`, POST `/employees` (`EmployeeRepository.php:25`) | `personnel_tfb.php:130-152`, POST l.258 | **pareil** | vu. Mêmes champs `{id_shop, name, surname, display_name, phone, phone_country, lang_code, employment_type, pin, workstations}`. Un numéro en +33 donne le pays FR ; un PIN trop simple est refusé avec son message. À l'écran : « … est dans l'équipe (TF Buddy). », puis la fenêtre se ferme. |
| Nouvelle personne avec le compte d'un autre magasin | le panel écrit avec le compte connecté, qui est celui du magasin | `personnel_tfb.php:251-253` : `tfaAvecMagasin()` seul, sans `btqBonMagasin` | **cassé** | vu. Avec un jeton du magasin 4 sur la page du magasin 3, une personne a été créée au magasin 3 (id 72, HTTP 200). Le PIN, le téléphone et les tâches refusent ce même jeton (403). |
| Désactiver / réactiver | `P:controllers/Employee/EmployeeController.php:94-107`, PATCH `/employees/{id}` `{soft_delete}` | `personnel_tfb.php:269-294`, PATCH l.289 | **pareil** | vu. Désactivation, puis réponse « déjà » au second envoi, puis réactivation. Refus en 422 : la personne connectée, une personne inconnue. Un·e franchisé·e est aussi refusé·e (déduit, l.287). La liste des désactivés est relue. |
| Désactiver avec le compte d'un autre magasin | idem | `personnel_tfb.php:275` : `tfaAvecMagasin()` seul | **cassé** | vu. Avec un jeton du magasin 4, la personne 62 du magasin 3 a été désactivée (HTTP 200). Le contrôle `id_shop` de la l.282 compare la personne au magasin de la page, pas au compte. |
| Sans compte du magasin | le panel exige la connexion | `pstSansMagasin` | **pareil** | vu. 403 et le message « connectez le compte TF Buddy du magasin (téléphone, PIN, code SMS) ». |

## 2. La fiche d'une personne : téléphone, PIN, identité, compétences, postes, notes

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Téléphone | `P:views/employee/edit.twig:195`, PATCH `/employees/{id}` `{phone, phone_country}` (`EmployeeRepository.php:37`) | `personnel_tfb.php:383-436`, PATCH l.420 | **pareil** | vu. Numéro local BE accepté ; +44 donne GB. Le numéro d'une autre personne est refusé par TF Buddy (422, message traduit). |
| PIN réinitialisé | `edit.twig:104-105, 199`, `{pin}` à 4 chiffres | idem | **pareil** | vu. Enregistré. Refus en 422 : PIN trop simple ; la personne connectée (renvoyée à Mon profil) ; une personne désactivée. Jeton d'un autre magasin : 403. La réponse ne porte que `pin: true` (l.436) ; un message de TF Buddy qui répéterait le PIN est masqué (l.432). |
| Identité, langue, contrat, rôle, taux | PATCH `/employees/{id}` avec le compte du magasin (`EmployeeRepository.php:37`) | `p/src/equipe_fiche.php:150-209`, PATCH l.201 par `eqpEcrire` (`p/src/equipe.php:253-262`) | **différent** | vu, enregistreur du banc. La requête part avec le compte du cockpit, même avec un jeton d'un autre magasin ou sans jeton. Si le cockpit est refusé (401/403), le compte admin de l'ERP réécrit. Contrôles : taux 150 → 422 ; fiche changée entre-temps → 409. |
| Compétences (postes de travail) | `P:repositories/Employee/TeamManagementRepository.php:35`, PUT `/employees/{id}/workstations` `{workstation_ids}` | `equipe.php:416-441`, PUT l.435 par `eqpEcrire` | **différent** | vu : les contrôles (liste changée entre-temps → 409). Déduit : l'écriture part avec le compte du cockpit. Le banc ne simule pas cette route (404), donc l'écriture elle-même n'a pas été vue. |
| Postes et niveaux | `P:repositories/OperationalFramework/OrganisationalStructure/PositionRepository.php:62, 73`, PUT et DELETE `/employees/{id}/positions` | `equipe_fiche.php` (route des niveaux, compte du magasin, `btqBonMagasin`) | **pareil** | vu. Un niveau d'un autre poste → 422 ; jeton d'un autre magasin → 403. |
| Notes par service | `P:repositories/Employee/EmployeeEvaluationRepository.php:75`, POST `/schedule/{id}/evaluation` `{rating, note}` | `equipe_fiche.php:270-300`, POST l.294 | **pareil** | vu. Même corps. Note 6 → 422 ; service d'une autre personne → 404. Supprimer une note (l.317-324) exige le compte du bon magasin, 403 sinon. Le compte qui écrit la note : voir § 3. |

## 3. Le planning

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Ajouter un service | `P:repositories/ScheduleRepository.php:15`, POST `/schedule` `{id_employee, work_date, start_hour, end_hour}` | `equipe.php:935` | **pareil** | vu, enregistreur. Mêmes champs ; « 24:00 » part en `23:59:59`. |
| Modifier les heures | `ScheduleRepository.php:26`, PATCH `/schedule/{id}` `{start_hour, end_hour}` | `equipe.php:951` | **pareil** | vu, enregistreur. |
| Supprimer | `ScheduleRepository.php:21`, DELETE `/schedule/{id}` | `equipe.php:966` | **pareil** | vu, enregistreur. |
| Contrôles avant envoi | — | `equipe.php` : chevauchement, personne désactivée, pas de 5 min, au plus J+200, personne inconnue | **pareil** | vu. Chaque cas est refusé avant TF Buddy ; l'enregistreur ne note rien. |
| Le compte qui écrit | le compte connecté du magasin | `equipe.php:253-262` `eqpEcrire` : le compte du cockpit (`PanelApi`), puis l'admin de l'ERP sur 401/403 | **différent** | vu. L'enregistreur note « cockpit » pour POST, PATCH et DELETE dans trois cas : bon jeton, jeton du magasin 4, aucun jeton. Le cockpit est en mode « ouvert » : une écriture du planning ne demande donc aucun compte. |

## 4. Tâches : le rappel des tâches en retard

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Rappel des tâches en retard | `P:core/ApiClient.php:79-82`, GET `/shops/{s}/task-reminders` ; contrôle du nombre, `P:repositories/Shop/TaskReminderRepository.php:23-24` | `personnel_tfb.php:296-314`, GET l.306 | **pareil** | vu au banc. Lu avec le compte du magasin ; jeton d'un autre magasin → 403 ; sans compte, pas de rappel et pas d'erreur. Vu en ligne (cockpit, GET, magasin 3) : `{"ok":true,"magasin":false,"n":null}`. |

## 5. Vendre › Concurrence

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Modifier un concurrent | `P:repositories/Benchmark/CompetitorRepository.php:42`, PATCH `/shops/{s}/benchmarks/competitors/{id}` | `p/src/concurrents_tfb.php:219` | **pareil** | vu. Corps `{name, type, city, distance_km, is_active, notes}` ; les étiquettes du cockpit sont gardées. |
| Supprimer un concurrent, un relevé, un prix | `CompetitorRepository.php:47`, `ObservationRepository.php:32`, `ObservationItemRepository.php:31` | `concurrents_tfb.php:282` | **pareil** | vu. Concurrent ou relevé d'un autre magasin → 404 ; jeton d'un autre magasin → 403. |
| Nouveau relevé (recopie du dernier) | `ObservationRepository.php:22`, puis `ObservationItemRepository.php:21` | `concurrents_tfb.php:328, 347` | **pareil** | vu. Un POST pour le relevé `{observed_at, notes}`, puis un POST par prix recopié. |
| Corriger un prix | `ObservationItemRepository.php:26` ; formulaire `P:views/benchmark/observation/items.twig:707-718` (produit lié, catégorie, unité, contenance) | `concurrents_tfb.php:250`, corps `{name_raw, price, is_promo, promo_price, quality_score, notes}` | **différent** | vu. On ne peut pas changer le produit lié (`my_product_id`), la catégorie (`my_category_id`), l'unité (`unit_type`) ni la contenance (`unit_size`). |
| Relevé vide | `P:views/benchmark/observation/overview_by_competitor.twig:345-350` : « vide » par défaut | `p/public/dashboard/concurrents.js:99` : recopie toujours le dernier relevé | **différent** | vu à l'écran. Le bouton n'existe que si le concurrent a déjà un relevé. |
| Créer un concurrent | `CompetitorRepository.php:37`, POST `/shops/{s}/benchmarks/competitors` | pas dans la page ; il naît d'un relevé terrain (`consultant/src/benchmark.php:110`, `concurrents.js:106`) | **différent** | déduit. |

## 6. Marketing › Boutique en ligne

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Retrait et livraison (jours, heures, créneaux, délai, capacité) | `P:repositories/Webshop/SettingsRepository.php:10`, PUT `/panel/shops/{s}/webshop-settings` `{scope, settings, slots}` | `p/src/boutique_tfb.php:121-160`, PUT l.502 | **pareil** | vu. Portées `pickup` et `delivery` envoyées et relues. |
| Fuseau horaire | idem, portée `timezone` | PUT l.502 | **pareil** | vu. |
| Exceptions (jours fermés) | idem, portée `exceptions` | `boutique_tfb.php:209`, PUT l.502 | **pareil** | vu. |
| Restrictions de retrait | `SettingsRepository.php:16`, POST, PUT et DELETE `/panel/shops/{s}/webshop-pickup-cutoffs` | `boutique_tfb.php:553, 565` | **pareil** | vu. Créer, modifier, supprimer ; les refus de TF Buddy sont traduits (l.59-64). |
| Réductions par jour | `SettingsRepository.php:51`, PUT `webshop-weekday-discounts` ; minimum de commande jusqu'à 9 999 999 999,99 (`P:public/assets/js/webshop-settings.js:49`) | `boutique_tfb.php:228-243`, minimum ≤ 100 000 (l.236), PUT l.534 | **différent** | vu. Un minimum de 150 000 est refusé (422). |
| Boîte e-mail (SMTP) | `SettingsRepository.php:63`, PUT `webshop-mail-settings` | `boutique_tfb.php:576-585`, PUT l.581 | **pareil** | vu. Le mot de passe ne revient jamais ; le champ est vide à l'écran. |
| E-mail de test | POST `webshop-mail-settings`, corps vide | `boutique_tfb.php:591` | **pareil** | vu. |
| Stripe (inscription, actualiser) | `P:repositories/Webshop/PaymentsRepository.php:12`, POST `webshop-stripe/onboarding` `{confirm_seller, return_url, refresh_url}` et `webshop-stripe/refresh` | `boutique_tfb.php:606, 617` | **pareil** | vu. La reprise fonctionne après `/banc/boutique-stripe-reprise`. |
| Jeton d'un autre magasin | — | `btqBonMagasin` | **pareil** | vu. 403. |

## 7. Campagnes

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Créer, modifier une campagne | `P:repositories/Franchise/CampaignRepository.php:11, 19`, POST `/panel/shops/{s}/franchise/campaigns` `{id, version, name, description, client_target, status, starts_on, ends_on, brief}` | `p/src/campagnes_tfb.php:546` | **pareil** | vu. Conflit de version → 409 ; campagne du réseau → 403. En 422 : campagne planifiée sans dates, fin avant le début, id sans version. Un brief vide n'est pas envoyé. |
| Image | `CampaignRepository.php:13`, POST `…/{id}/images` `{image}` | `campagnes_tfb.php:573-584` | **pareil** | vu. GIF refusé ; image sur une campagne du réseau refusée ; PNG accepté, adresse https rendue. |
| Analyse du brief | `CampaignRepository.php:14`, POST `…/analysis` `{brief}` | `campagnes_tfb.php:566` | **pareil** | déduit. |
| Jeton d'un autre magasin | — | `btqMagasin` + `btqBonMagasin` | **pareil** | vu. 403. Les supports se lisent avec le compte du cockpit ; aucun leurre ne sort. |

## 8. Assistance

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Demande aux consultants | `P:repositories/Cases/CaseRequestRepository.php:23`, POST `/cases` ; corps `P:services/Cases/CasesService.php:171-178` | `p/src/assistance_tfb.php:667` | **pareil** | vu. Corps `{area_key, title, description, context, id_meeting, shop_id}`. |
| Pièces jointes d'une demande aux consultants | `CaseRequestRepository.php:29`, multipart `/cases/{id}/attachments` | `assistance_tfb.php:733` | **pareil** | vu. PNG, docx et txt acceptés ; refusés : docm (macros), txt contenant du HTML, exe. |
| Demande au réseau | `P:repositories/Demands/DemandRepository.php:74`, POST `/demands` ; corps `P:services/Demands/DemandService.php:130-166` | `assistance_tfb.php:690` | **pareil** | vu. Corps `{type, title, description, meta, shop_id}`. |
| Pièces jointes d'une demande au réseau | `DemandService.php:23-24` : images, PDF et MP4 seulement | `assistance_tfb.php:62`, `AST_FICHIERS` : une seule liste, avec aussi Office, txt et ZIP | **différent** | déduit. La même liste sert aux deux sortes de demandes. |
| Plusieurs fichiers | `DemandRepository.php:104` : plusieurs fichiers à la création | un fichier par envoi après la création | **différent** | vu. |
| Commentaire | `P:repositories/Demands/DemandCommentRepository.php:28`, POST `/demands/{id}/comments` | `assistance_tfb.php:710`, `{body, is_internal: false}` | **pareil** | vu. Demande d'un autre magasin → 404. |
| Téléchargement d'une pièce | `CaseRequestRepository.php:73`, GET `/attachments/{id}/presigned-url` | `assistance_tfb.php:476-478` | **pareil** | vu. Le lien n'est donné que pour une pièce de la demande ouverte ; autre magasin → 404. |
| Réunions | `P:repositories/Communication/MeetingRepository.php:15-27` | `assistance_tfb.php:462, 551` | **pareil** | vu. Sans compte du magasin, le compte du cockpit prend le relais. |
| Base de connaissance | `P:repositories/KnowledgeBase/KnowledgeBaseResourceRepository.php:18`, `KnowledgeBaseResourceCategoryRepository.php:16` | `assistance_tfb.php:606, 612` | **pareil** | vu. |
| Jeton d'un autre magasin | — | `btqBonMagasin` | **pareil** | vu. 403 sur les demandes ; réunions et savoir se lisent avec le compte du cockpit. |

## 9. Réglages TF Buddy

Les Paramètres de vente (`reglages_tfb.php:385, 401`) sont audités dans la part 3, § 8.

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Appareils : la caisse qui imprime les commandes | `P:repositories/Shop/OrderPrinterRepository.php:12-13`, PUT `/panel/shops/{s}/order-printer` `{device_id}` | `p/src/reglages_tfb.php:308-328`, PUT l.326 | **pareil** | vu. Caisse 14 enregistrée. Une tablette (pas une caisse) ou un appareil inconnu → 409 ; rien choisi → 422 ; jeton d'un autre magasin → 403. |
| Imprimante d'étiquettes | `P:repositories/Shop/LabelPrinterRepository.php:10`, contrôle `P:controllers/Shop/LabelPrinterController.php:16`, PUT `/shops/{s}/product-label-printing/settings` `{device_id, auto_receipts}` | `reglages_tfb.php:333-353`, PUT l.351 | **pareil** | vu. Appareil et réception enregistrés ; sans appareil, l'impression est en pause. Appareil inconnu → 409 ; réglage incomplet → 422. Le corps est relu dans `banc-reglages-ecrit.json`. |
| Modèles d'e-mail : lecture | `P:controllers/Email/TemplateController.php:19` ; GET `/shops/{s}/email-templates?type=&locale=` | `reglages_tfb.php:409-421` | **cassé** | Vu le 04/12, GET réel par le proxy : TF Buddy rend `email_type` en MAJUSCULES (`INVOICE`, `SOFT_PAYMENT_REMINDER`). La l.418 compare cette valeur au type en minuscules (`invoice`). Vu au banc avec la casse réelle : 502 « TF Buddy n'a pas rendu le modèle demandé. » pour chaque modèle et chaque langue. Capture : `captures/reglages-modeles-majuscules.png`. Le simulateur d'origine rend des minuscules et cache le défaut. |
| Modèles d'e-mail : enregistrer | `P:public/assets/js/modules/email.js:13-20`, PATCH `/email-templates/{id}` `{email_bc, email_bcc, subject_content, body_content, franchisee_additional_body}` ; objet et corps grisés (`P:views/email/template/invoice.twig:197-198`) | `reglages_tfb.php:433-460`, PATCH l.455 `{email_bc, email_bcc, franchisee_additional_body}` | **pareil** | vu au banc, casse minuscule. Variable inconnue → 422 ; CC invalide → 422. L'id du modèle est relu côté serveur ; l'id envoyé par le navigateur est ignoré. Le panel renvoie l'objet et le corps sans les changer ; le dashboard ne les envoie pas. L'effet est le même. |
| Modèles d'e-mail : langues | FR, NL, EN, PL | `RGL_LANGUES_MODELE`, l.52 | **pareil** | vu. |
| Mon profil : la fiche | `P:views/me/overview.twig:90, 190` (l'identifiant de connexion est affiché) | `reglages_tfb.php:226-246` | **pareil** | vu. L'identifiant de connexion sort aussi au navigateur, sous la clé `identifiant` (l.244). Voir § 12. |
| Mon profil : langue | `overview.twig:251-257` (fr, nl, en, pl, it) | `reglages_tfb.php:494`, PATCH `/employees/{id}` `{lang_code}` | **pareil** | vu. `it` accepté ; `xx` → 422. |
| Changer mon PIN | `P:services/AuthService.php:84-86`, `/panel/auth/change-pin` `{refresh_token, current_pin, new_pin, pin_confirm}` | `p/src/tfb_magasin.php:208-235`, l.223 | **pareil** | vu. PIN actuel faux, confirmation différente, PIN trop simple, session absente : chacun a son message. En cas de réussite, de nouveaux jetons sont rendus. |
| Abonnement : état et factures | `P:repositories/Billing/BillingRepository.php:18, 54` ; filtre `P:controllers/Billing/BillingController.php:26` (`package_code` « sklep », `external_id` = magasin) | `reglages_tfb.php:507`, factures l.271 | **pareil** | vu. Paiement en retard, période de grâce, trois factures. Le PDF et la page de chaque facture sont des adresses Stripe. |
| Abonnement : payer, portail | `BillingRepository.php:27, 36` | `reglages_tfb.php:526, 529` | **pareil** | vu : le portail, avec `return_url` vers Réglages › Abonnement. Le paiement (checkout) n'a pas été vu : l'état du banc mène au portail. |
| Abonnement : vérifier | `BillingRepository.php:62`, POST `/panel/billing/reconcile` `{checkout_session_id}` | `reglages_tfb.php:546` | **pareil** | vu. Avec et sans session : « L'abonnement est actif. » |

## 10. Trésorerie › Redevances

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Liste, retard | `P:repositories/Royalty/RoyaltyRepository.php:17, 63` | `p/src/redevances_tfb.php:128-150` | **pareil** | vu. Les factures en retard sont marquées. |
| Fiche | `RoyaltyRepository.php:24` | `redevances_tfb.php:115, 155` | **pareil** | vu. Facture d'un autre magasin → 404 ; jeton d'un autre magasin → 403. |
| PDF | `RoyaltyRepository.php:31` ; `P:controllers/Royalty/RoyaltyController.php:108-119` (nom de l'API ou `royalty_invoice_{id}.pdf`, en téléchargement) | `redevances_tfb.php:163-170`, `dmOriginal` | **pareil** | vu. L'original de TF Buddy passe tel quel. Seuls changent le nom (`redevances-<numéro>.pdf`) et l'ouverture : affiché dans le navigateur (`inline`) au lieu d'être téléchargé. |
| Payer par carte | `RoyaltyRepository.php:41`, POST `…/{id}/pay` | `redevances_tfb.php:176-190`, l.183 | **pareil** | vu. Facture déjà payée ou annulée → 409 ; sinon, l'adresse de paiement Stripe. |
| Vérifier | `RoyaltyRepository.php:51`, POST `…/{id}/reconcile` `{checkout_session_id}` | `redevances_tfb.php:196-202`, `{checkout_session_id: null}` | **pareil** | vu. La facture est rapprochée puis relue « payée ». |

## 11. Trésorerie › Frais

| Élément | Panel TF Buddy | Dashboard | Verdict | Preuve |
|---|---|---|---|---|
| Modifier | `P:repositories/ShopCostRepository.php:35`, PATCH `/shops/costs/{id}` `{id_cost, date, amount, description}` | `p/src/frais.php:658-700`, PATCH l.686 | **pareil** | vu. À l'écran : « Frais modifié dans TF Buddy. ». Ligne d'un autre magasin → 404. En 422 : montant 0, type inconnu, HTML dans la description. Une ligne qui change de mois le dit (« il passe en janvier 2027 »). |
| Borne de la date | aucune borne au panel | `frais.php:38` (`phMoisMax` : décembre de l'an prochain) | **différent** | vu. Une date en 2028 → 422. |
| Supprimer | `ShopCostRepository.php:40`, DELETE `/shops/costs/{id}` | `frais.php:707-725`, DELETE l.719 | **pareil** | vu. |
| Copier le mois précédent | `ShopCostRepository.php:45`, POST `/shops/{s}/costs/copy` `{target_period}` | `frais.php:738-760`, POST l.752 | **pareil** | vu. La confirmation s'affiche, puis « 6 frais copiés », avec les remplacés comptés. Une copie vers 2026-01, sans frais en décembre 2025 → 422. Si le nombre de remplacés diffère de l'annonce → 409. |
| Jeton d'un autre magasin, sans jeton | — | `phRefusCompte`, l.602 | **pareil** | vu. 403. |

## 12. Ce qui sort vers le navigateur

**Balayage au banc (vu).** Les réponses ont été cherchées pour un leurre et pour les clés `login`, `password`,
`device_connection_key`, `admin_pin`, `refresh_token`, `money_per_hour`, `email_password`. Rien n'est sorti :

- de 29 routes GET de la part : personnel, tâches, boutique, réglages, redevances, assistance, campagnes, supports,
  concurrence, frais, carte de l'équipe ;
- des fiches : campagne, demande au réseau, redevance, appareils, profil, personne ;
- du passage Playwright, qui n'a montré aucune erreur JavaScript non plus.

Trois exceptions :

- **L'identifiant de connexion** de la personne connectée (le `login`) sort sous la clé `identifiant`
  (`reglages_tfb.php:244`) et s'affiche dans Mon profil. Le panel l'affiche aussi (`overview.twig:190`). La règle de cet
  audit demande qu'il ne sorte pas : point à corriger.
- **Le taux horaire** sort sous la clé `taux`, dans la liste et la fiche. C'est voulu : le panel le montre et le
  modifie.
- **Le changement de PIN** rend les jetons de session (`acces`, `renouvellement`). C'est voulu : c'est la session du
  navigateur.

Ce qui ne sort jamais (vu) :

- le mot de passe SMTP ;
- le PIN d'une personne : la réponse dit seulement s'il a été changé.

---

## À corriger

### 1. Bloquant

1. **`p/src/reglages_tfb.php:418-419`** : les modèles d'e-mail ne s'ouvrent pas sur les vraies données. TF Buddy rend
   `email_type` en majuscules.
   - Correction : comparer sans la casse, `strtolower(pclTexte($m['email_type'])) !== $type`, et de même pour `locale`.
   - Au banc : rendre `email_type` en majuscules dans `docs/maquettes/clients-panel/banc/reglages_sim.php`, pour que le
     banc attrape le défaut.
2. **`p/src/personnel_tfb.php:253` et `:275`** : Nouvelle personne et désactiver/réactiver acceptent le compte d'un
   autre magasin, et écrivent dans le mauvais magasin (vu au banc).
   - Correction : ajouter `if (($x = btqBonMagasin($shop, $quoi)) !== null) { return $x; }`, comme `wr_personnel_acces`
     (l.404-405).

### 2. Différent du panel

1. **`p/src/reglages_tfb.php:244`** : le `login` sort au navigateur sous `identifiant`. Le retirer de `rglProfilDe` et
   de l'écran Mon profil.
2. **`p/src/equipe.php:253-262`** : planning, fiche, compétences et notes écrivent avec le compte du cockpit, puis avec
   l'admin de l'ERP, sans compte du magasin. Le cockpit étant ouvert, ces écritures ne demandent aucun compte.
   - Appels concernés : `eqpEcrire` aux l.435, 935, 951, 966, 1001 et 1168 ; `equipe_fiche.php:201, 294` ;
     `equipe_absences.php:314-386`.
   - Correction : écrire avec le compte du magasin (`tfaMagasin` après `btqBonMagasin`), comme le panel. C'est la règle
     déjà prise pour le prix (`panel/CLAUDE.md` : « la fiche n'écrit plus avec le compte du cockpit »).
3. **`p/src/boutique_tfb.php:236`** : le minimum de commande des réductions par jour est plafonné à 100 000.
   Correction : porter la borne à 9 999 999 999,99, comme le panel.
4. **`p/src/concurrents_tfb.php:250` et `concurrents.js`** : corriger un prix ne change pas le produit lié, la
   catégorie, l'unité ni la contenance. Correction : ajouter ces quatre champs au formulaire et au PATCH, comme
   `items.twig:707-718`.
5. **`p/public/dashboard/concurrents.js:99`** : pas de relevé vide. Correction : proposer « Nouveau relevé » vide, aussi
   pour un concurrent qui n'a encore aucun relevé.
6. **`p/src/assistance_tfb.php:62`** : une demande au réseau accepte aussi Office, txt et ZIP. Correction : une liste à
   part, limitée aux images, PDF et MP4 (`DemandService.php:23-24`).

### 3. Confort

1. **`p/src/equipe_fiche.php:206`** : le journal du cockpit recopie la valeur du taux horaire. Correction : écrire
   « taux horaire modifié », sans le montant.
2. **`p/src/assistance_tfb.php:733`** : un fichier par envoi. Correction : accepter plusieurs fichiers en une fois,
   comme le panel à la création.
3. **`p/src/redevances_tfb.php:170`** : nom du PDF différent du panel. Correction : reprendre le nom donné par TF Buddy
   (ou `royalty_invoice_{id}.pdf`).
4. **`p/src/frais.php:38`** : la date d'un frais est bornée à décembre de l'an prochain, sans borne au panel. Rien à
   changer, sauf si des frais plus lointains sont voulus.

## Non vérifié

- **Le PDF réel d'une redevance et d'une facture d'abonnement.** Le cockpit en ligne rend 403 pour la liste des
  redevances, l'abonnement et la boutique : « TF Buddy n'ouvre … qu'au compte du magasin ». Par le proxy, TF Buddy rend
  401 pour `/panel/royalties/*` et `/panel/billing/*`. Aucun original n'a pu être comparé.
- **L'écriture réelle par le compte du cockpit puis l'admin de l'ERP.** Routes : `/schedule`, `/employees/{id}`,
  `/employees/{id}/workstations`. Au banc, l'admin de l'ERP est un bouchon qui répond 200 sans rien écrire : la fiche y
  « réussit » sans changer.
- **PUT `/employees/{id}/workstations`** : la route n'est pas simulée au banc (404). Seuls les contrôles d'avant ont
  été vus.
- **Le paiement de l'abonnement par Stripe (checkout).** L'état du banc ne mène qu'au portail.
- **L'enregistrement d'un modèle d'e-mail sur les vraies données.** Une écriture est interdite en ligne ; au banc, il
  n'a été vu qu'avec la casse minuscule.
- **L'analyse du brief d'une campagne** : déduite du code.
- **Le corps envoyé pour « Vérifier » une redevance.** Le simulateur ne note pas ce corps ; seule la relecture
  (« payée ») a été vue.
- **Une remarque hors dashboard.** Par le proxy, `/shops/{s}/email-templates` de TF Buddy répond 200 sans
  authentification (vu le 04/12, en GET). C'est à signaler à TF Buddy.
