# Audit des envois sortants de tfb-panel, et de leur reprise par le dashboard (consultant_BO)

Audit en lecture seule, le 03/12/2026. Je n'ai fait aucun appel réseau et rien n'a été modifié. Dépôts lus : `/home/user/TFB-Panel` et `/home/user/consultant_BO` (`panel/src`, `panel/public/dashboard`, `shared/src`).

## Synthèse (10 lignes)

1. **Qui envoie Peppol ? Ce n'est pas tfb-panel.** Le panel n'est qu'une façade PHP. Il relaie `POST /invoices/{id}/send/peppol` et `POST /corrections/{id}/send/peppol` vers l'API TF Buddy (`API_BASE_URL` = même hôte `/api/v1`). Le point d'accès Peppol, la bibliothèque SMTP et le service SMS se trouvent dans l'API, qui n'est pas dans ce dépôt. Aucun nom de fournisseur n'est lisible ici.
2. **Peppol ne part que sur un clic.** Aucun automatisme du panel ne l'envoie à la création ou à la validation d'une facture : les corps de `generate-invoice` et `generate-deferral` ne portent aucun drapeau d'envoi. Le panel n'a ni cron ni script d'envoi (`bin/` et `scripts/` ne servent qu'à l'inventaire des routes et à la télémétrie). Seule l'API pourrait cacher un automatisme, et ce code est invisible d'ici.
3. Tous les envois du panel (Peppol, e-mail de facture, d'offre, de commande de matières, relances, test SMTP, Stripe) sont des relais sans contrôle propre. Il n'y a pas de contrôle de rôle ni de propriété. Pour l'e-mail de facture, l'offre et la commande, il n'y a pas non plus de magasin dans le chemin. L'API doit donc tout vérifier ; c'est à confirmer de son côté.
4. Côté panel, `ApiClient` désactive la vérification TLS (`VERIFYPEER=false`) partout sauf pour l'authentification. `API_BASE_URL` et `ROOT` sont construits à partir des en-têtes `Host` et `X-Forwarded-Proto` de la requête. Le JWT, le mot de passe SMTP et les URL de retour Stripe en dépendent.
5. Côté panel, un échec Peppol est rendu en HTTP 200 avec un message générique. Le panel n'affiche jamais `peppol_error` ni `peppol_status`. L'ancienne page `/Document/invoice` appelle une fonction `SendByPeppol` qui n'existe pas.
6. **Le plus grave côté dashboard : `achTf` (`achats.php:459-464`) rejoue les écritures.** Quand le jeton du magasin expire en délai (code 0) ou est refusé (401/403), l'appel repart avec le compte consultant, puis admin, puis à nouveau magasin. Un envoi Peppol, un e-mail ou une relance peuvent donc partir deux fois. Ils peuvent aussi partir au nom du consultant ou de l'admin, alors que la règle est « toute écriture exige le compte du magasin ».
7. Les routes et les corps du dashboard pour Peppol, l'e-mail de facture, les relances, la boîte SMTP, le test SMTP et les modèles correspondent bien à ceux du panel. Il y a un écart : l'e-mail de commande de matières n'envoie que `id_contact`, sans `id_shop` ni `id_employee`.
8. Le dashboard contrôle mieux que le panel : appartenance de la facture, B2B, « déjà envoyé », factures encore impayées, validation des CC/BCC et du SMTP. Mais il ne compare pas le magasin du jeton TF Buddy au magasin demandé pour les factures, contrairement à `btqBonMagasin`.
9. Le dashboard dit presque vrai. Il promet pourtant « la raison est sur la ligne » pour un refus Peppol en lot, et ce n'est jamais le cas pour les notes de crédit. Il ne distingue pas non plus « transmis » de « livré ».
10. Il manque au dashboard la génération des identifiants Peppol du magasin (`POST /shops/{s}/peppol-participants`). L'e-mail d'offre passe par la boîte SMTP du cockpit, pas par TF Buddy.

## Tableau des chemins d'envoi de tfb-panel

| Envoi | Déclencheur | Route panel → appel API (fichier) | Contrôles côté panel | Risques visibles |
|---|---|---|---|---|
| Facture par Peppol | Clic « Envoyer par Peppol » (Émises, modale des documents, page Statut Peppol) | `POST /ajax/invoices/{id}/send-by-peppol` → `POST /invoices/{id}/send/peppol`, corps `[]` (`core/Routes/Shop/PeppolRoutes.php:20`, `controllers/Document/InvoiceController.php:246`, `repositories/InvoiceRepository.php:281-284`) | Session valide (AuthMiddleware) ; le bouton se masque si `was_sent_peppol===1` | Aucun contrôle de rôle, de propriété, de B2B ni de doublon ; échec rendu en HTTP 200 ; erreur non montrée |
| Note de crédit par Peppol | Clic dans la modale « Documents émis » | `POST /ajax/corrections/{id}/send-by-peppol` → `POST /corrections/{id}/send/peppol` (`InvoiceRepository.php:286-289`) | Session seulement | Bouton proposé même pour un client B2C (`generated.twig:1034-1036`) ; mêmes défauts |
| Enregistrement Peppol du magasin | Clic « Générer les identifiants Peppol » (Infos magasin) | `POST /ajax/peppol-participants/generate` → `POST /shops/{idShop}/peppol-participants` (`PeppolRoutes.php:15`, `ShopController.php:35-39`, `PeppolRepository.php:28-31`) | Magasin pris dans le jeton | Pas de confirmation ni de rôle |
| E-mail de facture | Clic « e-mail » (Émises) | Ancien routeur `POST /Document/sendInvoiceByEmail` → `POST /invoices/{id}/email` `{id_shop, id_employee}` (`controllers/Document.php:250-262`, `EmailService.php:62-69`, `EmailRepository.php:46-48`) | Magasin et employé pris dans le jeton | `$data` non défini hors JSON ; réponse réduite à un booléen ; renvoi illimité, sans confirmation |
| Note de crédit par e-mail | — | Absent du panel | — | — |
| Relance aimable / ferme | Clic dans la modale « Relances » (client + factures cochées) | `POST /ajax/client/{idClient}/invoices/reminders/{soft,hard}` → `POST /client/{idClient}/invoices/reminders/{soft,hard}` `{id_client, invoice_ids, id_shop, id_employee}` (`InvoiceRoutes.php:27-35`, `InvoiceController.php:94-118`, `EmailService.php:42-56`, `EmailRepository.php:58-64`) | `id_shop` et `id_employee` imposés ; corps non vide | Corps du navigateur relayé tel quel (champs en plus) ; aucune vérification client ↔ factures ; double clic après la fin possible ; code 0 → exception |
| E-mail d'offre | Clic « Envoyer par e-mail » (fiche offre) | `POST /ajax/offers/{id}/email` → `POST /offers/{id}/email` `{id_shop, id_employee}` (`OfferRoutes.php:16`, `Client/OfferController.php:78-82`) ; ancien `controllers/Offer.php:91-103` | Magasin du jeton | Pas de magasin dans le chemin ; ancien contrôleur fragile |
| E-mail de commande de matières au fournisseur | Clic sur un contact (commandes en attente) | `POST /ajax/material-orders/{id}/email` → `POST /orders/{id}/email` `{id_order, id_contact, id_shop, id_employee}` (`OrderRoutes.php:113`, `Material/OrderController.php:306-317`, `EmailService.php:80-86`) | Corps non vide | `id_contact` libre ; pas de magasin dans le chemin |
| Boîte SMTP du magasin (réglage) | Clic « Enregistrer la boîte » | `PUT /ajax/webshop/mail-settings` → `PUT /panel/shops/{s}/webshop-mail-settings` (`Webshop/SettingsController.php:25-34`, `SettingsRepository.php:61-75`, `webshop-settings.js:97-103`) | CSRF (`FranchiseCsrf`), magasin du jeton, champs requis côté navigateur | Mot de passe SMTP transmis vers l'API avec TLS non vérifié ; hôte et port libres (SSRF possible côté API) |
| E-mail de test SMTP | Clic « Envoyer un e-mail de test » (seulement si la boîte est active et configurée) | `POST /ajax/webshop/mail-settings` → `POST /panel/shops/{s}/webshop-mail-settings` `[]` (`SettingsRepository.php:64`, `webshop-settings.js:104`) | CSRF, magasin du jeton | Destination : « l'adresse d'expédition » (selon les libellés) ; aucun plafond de fréquence côté panel |
| Notification d'une demande de livraison | **Événement côté API** (le formulaire public du webshop) ; le panel ne fait que lire et changer le statut | `GET/PATCH /ajax/webshop/delivery-interests` → `/panel/shops/{s}/webshop-delivery-interests[/id]` (`DeliveryInterestController.php`) ; affiche `notification_status` sent/failed/pending | CSRF, liste blanche des statuts | Pas d'envoi dans le panel |
| Code de connexion par SMS (MFA) | Connexion, « renvoyer le code » | `POST /Auth` → `POST /panel/auth/{login,confirm,resend}` (`AuthService.php:19-44`, `ApiClient::panelAuth`) | CSRF, TLS vérifié, limite 429 gérée par l'API | — |
| Stripe : abonnement, portail, redevances, Stripe Connect | Clics | `/panel/billing/{checkout,portal}-session`, `/panel/royalties/invoices/{id}/pay`, `/panel/shops/{s}/webshop-stripe/{status,onboarding,refresh}` | Liste blanche d'actions, confirmation du vendeur | URL de retour construites sur `ROOT` (en-tête Host) |
| VIES (numéro de TVA) | Saisie d'un fournisseur ou d'un client | `POST /vies/lookup` (API) | — | — |
| OpenAI (assistant de navigation) | Question posée à l'assistant | `curl https://api.openai.com/v1/responses`, en direct depuis le panel (`services/Assistant/NavigationAssistantService.php:351-369`) | Clé lue dans l'environnement, jamais journalisée | La question de l'utilisateur part chez OpenAI |
| Télémétrie navigateur | Erreur JS, si `PANEL_TELEMETRY_ENABLED=1` | SDK Sentry vers le DSN configuré (`core/BrowserTelemetry.php`) | DSN validé, https imposé en production | — |
| SMS, push, webhooks, crons | — | **Aucun dans tfb-panel** (`php-amqplib` est installé mais jamais utilisé) | — | — |

## Détail

### 0. Architecture : qui fait quoi

- `public/index.php` → `core/App.php` : FastRoute d'abord (`core/Routes/**`), puis l'ancien routeur `/{Contrôleur}/{méthode}/…` (`App.php:84-140`). Ce dernier appelle **n'importe quelle méthode publique**, quel que soit le verbe HTTP.
- Chaque route, sauf `Auth`, passe par `AuthMiddleware::handle()`. Le jeton de rafraîchissement y est revalidé auprès de l'API à chaque requête (`AuthService::ensureValidSession`, `AuthService.php:99-111`). La licence et le blocage des redevances sont vérifiés au même endroit. **Aucune permission par route** : `hasPermission` n'existe que dans deux contrôleurs (ventes, rapport), pas dans InvoiceController ni dans ceux de l'e-mail ou de Peppol.
- Toute écriture passe par `core/ApiClient.php` vers `API_BASE_URL`, construit sur `$scheme.$_SERVER['HTTP_HOST'].'/api/v1'` (`core/config.php:22-32`). `appendShopIdQueryParam` n'ajoute `shop_id` qu'aux **GET**. Les POST des envois ne portent donc le magasin que dans le corps (`id_shop`), et pas du tout pour Peppol.
- Il n'y a dans le dépôt ni PHPMailer, ni Symfony Mailer, ni client SMS, ni client Peppol. Le SQL `erp_21042026.sql` (88 Ko) ne contient aucune table ni colonne Peppol ou e-mail : je l'ai vérifié par grep, sans l'ouvrir. **Le fournisseur Peppol et la bibliothèque SMTP ne peuvent pas être identifiés depuis ce dépôt : il faut lire le code de l'API TF Buddy.**

### 1. Peppol, facture et note de crédit

- **Point d'entrée** : `POST /ajax/invoices/{id}/send-by-peppol` → `InvoiceController::ajaxSendInvoiceByPeppol` (`controllers/Document/InvoiceController.php:246-251`) → `InvoiceService::sendInvoiceByPeppol` (`services/InvoiceService.php:396-399`) → `ApiClient::post("/invoices/$id/send/peppol", [])` (`repositories/InvoiceRepository.php:281-284`). Même chaîne pour les notes de crédit : `/ajax/corrections/{id}/send-by-peppol` → `/corrections/{id}/send/peppol` (`InvoiceRepository.php:286-289`).
- **Qui déclenche** : uniquement le clic, depuis trois écrans : `views/document/invoice/generated.twig:1082-1135` (Émises et modale des documents émis), `views/document/invoice/peppol_status.twig:275-300` (page Statut Peppol) et l'ancien `views/document/invoice.view.php:1101,1226`. **Ni la création ni la validation d'une facture ne l'envoient automatiquement** : `generateFromTicket` et `generateFromDeferral` n'ajoutent que `id_shop` (`InvoiceService.php:18-37`), et la recherche de `send_peppol`, `auto_send` ou `notify` dans les vues et le JS ne trouve rien. Je ne peux pas exclure un automatisme dans l'API.
- **Service et fournisseur** : invisibles, voir le point 0.
- **Contrôles avant l'envoi, côté panel** :
  - authentification : oui (middleware) ;
  - magasin comparé au jeton : **non**, le magasin n'est ni dans le chemin ni dans le corps ;
  - B2B, TVA, participant Peppol : **non**. La modale des documents émis propose le bouton à tout document non envoyé, B2C compris (`generated.twig:1034-1036`). Le `peppol_identifier` d'un client se modifie librement, même sur la fiche d'un client B2C (`views/client/b2c.view.php:275-276`). Le numéro de TVA du destinataire d'une facture déjà émise se modifie aussi (`generated.twig:1221-1235`, `PATCH /invoices/{id}`) ;
  - déjà envoyé : seulement dans l'affichage. Le bouton est remplacé par « envoyé » quand `was_sent_peppol===1`. Deux onglets ou deux écrans peuvent donc envoyer deux fois si l'API ne refuse pas ;
  - validation des données : aucune ; le corps est vide.
- **Après l'envoi** : le panel n'écrit rien lui-même. Le JS fixe `inv.was_sent_peppol = 1` dans son cache et remplace le bouton (`generated.twig:1094-1113`). `was_sent_peppol`, `peppol_status` et `peppol_error` sont lus depuis l'API (`models/Invoice/InvoiceModel.php:39-41,80-82`) mais **jamais affichés** : aucune vue n'utilise `peppol_error` ni `peppol_status`.
- **Erreurs** : `return $this->json($resp)` sans code, donc **HTTP 200 même en cas d'échec**, avec `success:false` et la `description` de l'API (`InvoiceController.php:250,257`). Le JS ne fait que `showSnack(res.success)` : l'utilisateur voit « échec » sans la raison.
- **Failles et bugs** :
  - `views/document/invoice.view.php:1101` et `:1226` : `onclick="SendByPeppol(…)"`, une fonction qui n'existe nulle part. Le bouton de l'ancienne page `/Document/invoice` (`controllers/Document.php:89`) ne fait rien.
  - Pas de contrôle de rôle : tout employé connecté du magasin peut envoyer.

### 2. Enregistrement Peppol du magasin

`POST /ajax/peppol-participants/generate` → `ShopController::ajaxGeneratePeppolParticipants` (`controllers/Shop/ShopController.php:35-39`) → `POST /shops/{idShop}/peppol-participants` (`repositories/Peppol/PeppolRepository.php:28-31`, magasin pris dans le jeton). Déclenché par un clic, sans confirmation (`views/shop/current_information.twig:230-275`). Les erreurs reviennent avec le code de l'API ; un code 0 lève une exception, voir le point 9.

### 3. E-mail de facture

- **Point d'entrée** : il n'existe que par l'ancien routeur. Le JS appelle `getJSON('Document','sendInvoiceByEmail', {id_invoice})` (`generated.twig:1043-1075`) → `controllers/Document.php:250-262` → `EmailService::sendInvoice` (`services/EmailService.php:62-69`) → `POST /invoices/{id}/email` `{id_shop, id_employee}` (`repositories/EmailRepository.php:46-48`).
- **Déclencheur** : un clic. Le bouton redevient actif après succès (`generated.twig:1050-1051`) : chaque clic renvoie l'e-mail, sans confirmation.
- **Contrôles** : magasin et employé pris dans le jeton. Pas de vérification de propriété ni de présence d'une adresse e-mail.
- **Bugs** :
  - `Document.php:252-259` : `$data` n'est défini que si le `Content-Type` est JSON. Sinon : avertissement PHP puis `POST /invoices//email`.
  - La réponse est réduite à `json_encode($response['success'])` : l'erreur est perdue.
  - `$data['id_invoice']` n'est pas converti en entier. Le chemin est construit par interpolation, sans échappement (par exemple `1/../x`). L'ancien routeur n'impose pas POST, mais un GET n'a pas de corps : risque faible.
- **Note de crédit par e-mail** : aucun chemin dans le panel.

### 4. Relances aimable et ferme

- `POST /ajax/client/{idClient}/invoices/reminders/{soft|hard}` (`core/Routes/Document/InvoiceRoutes.php:27-35`) → `InvoiceController::sendSoft|HardPaymentReminder` (`:94-118`) → `EmailService::sendSoft|HardReminder` (`EmailService.php:42-56`) → `POST /client/{idClient}/invoices/reminders/{soft|hard}` (`EmailRepository.php:58-64`).
- **Corps envoyé par le JS** : `{id_client, invoice_ids}` (`generated.twig:1625-1628,1662-1665`). Le panel y ajoute `id_shop` et `id_employee`.
- **Déclencheur** : un clic dans la modale. Il n'y a pas de date de dernière relance et rien n'empêche de relancer dix fois.
- **Contrôles** : corps non vide (sinon 404). Ni `id_client` ni `invoice_ids` ne sont vérifiés (appartenance au client et au magasin, facture impayée). Le corps du navigateur est **relayé tel quel** : tout champ ajouté arrive à l'API. Que l'API les ignore est à vérifier.
- **Erreurs** : `$this->json($resp, $resp['code'])`. Si l'API est injoignable, `code = 0` et Symfony refuse un statut 0 (exception, puis 500). Voir le point 9.
- **Modèles** : `PATCH /ajax/email-templates/{id}` → `PATCH /email-templates/{id}` avec `email_bc`, `email_bcc`, `subject_content`, `body_content`, `franchisee_additional_body` (`public/assets/js/modules/email.js:1-43`, `controllers/Email/TemplateController.php:38-45`). L'identifiant vient de l'URL ; **le panel ne valide pas les adresses CC/BCC**. Un BCC mal saisi recevrait toutes les factures et relances. Toute injection d'en-têtes dépend de l'API. L'ancienne vue `views/email/template.view.php:38,44,71` affiche ces champs sans échappement (XSS stockée, limitée au magasin).

### 5. Offre, commande de matières

- **Offre** : `POST /ajax/offers/{id}/email` → `Client/OfferController::sendOfferByEmail` (`:78-82`) → `POST /offers/{id}/email` `{id_shop, id_employee}` (`EmailRepository.php:50-52`). L'ancien `controllers/Offer.php:91-103` a le même défaut de `$data` non défini et de réponse booléenne.
- **Commande de matières** : `POST /ajax/material-orders/{id}/email` (`OrderRoutes.php:113-116`) → `OrderController::sendEmail` (`:306-317`) → `EmailService::sendMaterialOrder` → `POST /orders/{id}/email` `{id_order, id_contact, id_shop, id_employee}`. Le contact est choisi dans le navigateur (`views/order/pending.view.php:940-975`) ; c'est à l'API de vérifier qu'il est bien un contact du fournisseur de cette commande.

### 6. Boîte e-mail SMTP et e-mail de test

- `GET|PUT|POST /ajax/webshop/mail-settings` (`core/Routes/Webshop/SettingsRoutes.php:10`) → `SettingsController::mail` (`:25-34`). Le jeton CSRF est vérifié pour toute écriture. Le magasin vient du jeton ; un magasin ≤ 0 donne 403.
- **PUT** (enregistrer) : `enabled, host, port, encryption, username, password, from_email, from_name, reply_to_email` (`webshop-settings.js:97`), relayés vers `PUT /panel/shops/{s}/webshop-mail-settings`. Le mot de passe n'est jamais réaffiché (`renderMail` vide le champ).
- **POST** (test) : corps vide → `POST /panel/shops/{s}/webshop-mail-settings`. Le message affiché est « Un e-mail de test a été envoyé à l'adresse d'expédition » (`public/resources/lang/page/fr/webshop-settings.json:84`). Le bouton n'est actif que si la boîte est activée et configurée (`webshop-settings.js:98`).
- **Erreurs** : codes 401/403/409/422/503 repris, sinon 502. Le JSON ne rend que `reason`. Le message de l'API est journalisé (`SettingsController.php:33`), sans le mot de passe.
- **Risques** : le panel ne valide ni l'hôte ni le port. Si l'API ouvre la connexion SMTP sans liste blanche, c'est une SSRF par le test SMTP. Le mot de passe part vers l'API avec la vérification TLS désactivée (point 8).

### 7. Demande de livraison, Stripe, VIES, MFA

- **Demandes de zone de livraison** : le panel ne fait que lire et changer `management_status` (liste blanche `new, reviewing, contacted, closed`, `services/Webshop/DeliveryInterestService.php:12-17`, CSRF). Il affiche `notification_status` (« statut technique de la notification e-mail »). **L'e-mail de notification part donc de l'API, sur l'événement « demande reçue »** (`POST /webshop/shops/{n}/delivery-interest`, route publique de l'API, absente du panel).
- **Stripe** : `BillingController.php:42-70` et `services/Webshop/PaymentsService.php:17-18` construisent les URL de retour sur `ROOT`, lui-même construit sur `HTTP_HOST`.
- **MFA par SMS** : `ApiClient::panelAuth` est le seul appel où TLS est vérifié (`ApiClient.php:190`). Liste blanche des opérations, CSRF sur le formulaire.

### 8. Transport et configuration, valables pour tous les envois

- `core/ApiClient.php:92-93, 144-145, 202-203, 220-221, 269-270, 295-296, 336-337, 429-430` : `CURLOPT_SSL_VERIFYPEER=false` et `VERIFYHOST=false` sur tous les appels qui portent le jeton `Bearer` (et le mot de passe SMTP au PUT).
- `core/config.php:22-32` : `ROOT` et `API_BASE_URL` sont construits sur `HTTP_HOST` et `X-Forwarded-Proto`, deux valeurs fournies par le client. Si l'hôte virtuel accepte un `Host` arbitraire, le serveur du panel adresse ses appels, JWT compris, à l'hôte choisi (SSRF), y compris en http.
- `core/config.php:13` et `:39` : **un secret est en clair dans `core/config.php`** (une clé de signature JWT). Elle semble inutilisée : le panel décode les JWT sans les vérifier (`core/JwtService.php:12`) et s'appuie sur la revalidation par l'API.
- `public/pwa-debug.php` (« à supprimer après débogage ») affiche les 60 premiers caractères de chaque cookie, donc du jeton d'accès, à la personne connectée.
- Le routeur ancien (`App.php:84-140`) expose toute méthode publique des contrôleurs `controllers/*.php` (par exemple `/Document/sendInvoiceByEmail`, `/Offer/sendOfferByEmail`), sans verbe imposé. Les cookies `SameSite=Lax` limitent le CSRF inter-sites, mais aucune de ces routes ne vérifie de jeton CSRF.

### 9. Bugs transverses

- Un statut 0 dans `JsonResponse` lève une exception. `return $this->json($resp, $resp['code'])` reçoit `code = 0` quand l'API ne répond pas (`ApiClient::post` renvoie le code cURL). Cela vaut pour les relances, l'offre, la commande de matières et les identifiants Peppol (`InvoiceController.php:104,117`, `Client/OfferController.php:81`, `Material/OrderController.php:316`, `ShopController.php:38`). Résultat : une 500 au lieu d'un message.
- `generated.twig:790` : `consignee_name` est injecté dans `innerHTML` sans échappement. `generated.twig:1032` : `invoice_number` est placé dans un `onclick`. Ce sont des XSS limitées aux données du magasin.

## Rapprochement avec le dashboard (consultant_BO)

### Ce que le dashboard appelle, comparé au panel

| Appel du dashboard | Route existe côté tfb-panel/API ? | Corps conforme ? | Le dashboard dit-il vrai ? |
|---|---|---|---|
| Peppol facture, `factures.php:711-731` → `POST /invoices/{id}/send/peppol`, `[]` | Oui (`InvoiceRepository.php:283`) | Oui (corps vide, comme le panel) | Plutôt oui : « Facture … envoyée par Peppol » sur un 2xx, comme le panel. Un 2xx veut sans doute dire « transmis » et pas « livré » ; `peppol_status` n'est pas comparé à un état final (`factures.php:87`). |
| Peppol note de crédit, `factures.php:720-723` → `POST /corrections/{id}/send/peppol` | Oui (`:288`) | Oui | Partiellement. L'état d'une note de crédit ignore `peppol_error` et `peppol_status` (`factures.php:95`), et sa ligne a toujours `err: null` (`factures.js:303`). Le message de l'envoi en lot, « la raison est sur la ligne » (`factures.js:347,379`), est donc faux pour les notes de crédit. Pour les factures, il ne l'est que si l'API enregistre `peppol_error` lors d'un refus. |
| E-mail de facture, `factures.php:700-709` → `POST /invoices/{id}/email` `{id_shop, id_employee}` | Oui (`EmailRepository.php:47`) | Oui, identique à `EmailService::sendInvoice` | Oui ; « envoyée par e-mail au client » (`factures.js:422`). Les CC/BCC des modèles ne sont pas mentionnés. |
| Relance, `factures.php:751-766` → `POST /client/{cl}/invoices/reminders/{soft,hard}` `{id_client, invoice_ids, id_shop, id_employee}` | Oui (`EmailRepository.php:59,63`) | Oui, identique | Oui. Contrôle en plus : chaque facture doit encore figurer parmi les impayées du client (`:759-761`). |
| Boîte SMTP, `boutique_tfb.php:545-557` → `PUT /panel/shops/{s}/webshop-mail-settings` | Oui (`SettingsRepository.php:63-64`) | Oui (mêmes 9 champs, `btqCorpsMail` `:293-312`) | Oui. Validation plus stricte que le panel (hôte, adresses). Le mot de passe n'est jamais renvoyé au navigateur. |
| Test SMTP, `boutique_tfb.php:560-570` → `POST /panel/shops/{s}/webshop-mail-settings` `[]` | Oui | Oui (le panel envoie aussi `[]`) | Oui, même phrase que le panel. Le dashboard ne vérifie pas « active et configurée » avant le test ; l'API tranche. |
| Statut d'une demande de livraison, `boutique_tfb.php:598-609` → `PATCH /panel/shops/{s}/webshop-delivery-interests/{id}` `{management_status}` | Oui (`DeliveryInterestRepository.php:16`) | Oui | Oui |
| Demande hors zone, `bureaux_dev.php:494-516` → `POST /webshop/shops/{n}/delivery-interest` (sans jeton, `tfbmPost`) | **Ce n'est pas une route de tfb-panel** : c'est la route publique du webshop dans l'API. Je ne peux pas la vérifier depuis le panel. | Invérifiable ici. Le corps (`request_key, postalCode, city, company, headcount, email`) est celui annoncé pour la landing du webshop. | Plutôt oui : « reçue / pas reçue » d'après le 2xx et `saved`. À savoir : TF Buddy enverra sa notification e-mail **et** le cockpit envoie son propre SMS (`bureaux_dev.php:545-547`). Tous les envois « landing » partent de l'IP du serveur du cockpit, ce qui expose à la limite par IP de TF Buddy (`DELIVERY_INTEREST_RATE_LIMIT`). |
| Modèles de messages, `reglages_tfb.php:375` → `PATCH /email-templates/{id}` `{email_bc, email_bcc, franchisee_additional_body}` | Oui (`EmailTemplateRepository.php:30`) | Sous-ensemble du corps du panel ; l'identifiant est relu chez TF Buddy et ne vient jamais du navigateur | Oui. CC et CCi sont validés (`rglCopies`), mieux que le panel. |
| E-mail de commande de matières, `achats.php:1124` → `POST /orders/{id}/email` `{id_contact}` | Oui | **Non.** Le panel envoie `{id_order, id_contact, id_shop, id_employee}` (`EmailService.php:80-86`). Le dashboard omet `id_shop` et `id_employee` ; si l'API s'en sert pour l'expéditeur ou la trace, le comportement diffère. | « envoyée par e-mail au fournisseur » sur un 2xx |

### Problèmes propres au dashboard

1. **Écritures rejouées sous d'autres comptes (grave)**. `achTf` (`panel/src/achats.php:459-464`) essaie d'abord le jeton du magasin. Si la réponse est un code 0 (délai dépassé, injoignable) ou un refus (401, 403, ou 404 sans motif, voir `pclRefus`, `clients_panel.php:406-412`), l'appel repart par `pclTf` (`clients_panel.php:436-471`). Pour les chemins hors `/panel/`, l'ordre est **consultant → admin → magasin**. Les envois Peppol, e-mail et relance de `factures.php` (`achEcrire`, délai de 60 s) peuvent donc :
   - **partir deux fois ou plus** : TF Buddy a traité le premier POST mais n'a pas répondu dans les 60 s, et le même POST repart avec un autre compte. L'envoi en lot (`factures.js:373-380`) multiplie ce risque ;
   - **partir au nom du consultant ou de l'admin** quand le jeton du magasin est expiré ou refusé. `achEmploye()` lit `id_owner` dans un JWT non vérifié, même expiré (`achats.php:506-512`). La règle de l'en-tête de `factures.php:24-25` (« Toute écriture exige ce compte ») est contournée.
   Les envois de `boutique_tfb.php` (`btqMagasin`) n'ont pas ce défaut : magasin seulement, sans repli.
2. **Le magasin du jeton n'est pas comparé à celui de la requête, pour les factures**. `tfbmJetonRecu` prend l'en-tête `X-TFB-Jeton` sans le lier au magasin (`tfb_magasin.php:40-50`). `factures.php` ne fait pas l'équivalent de `btqBonMagasin` (`boutique_tfb.php:399-409`). Avec le jeton d'un autre magasin, la lecture passe par le repli consultant, `achAMoi` est satisfait, et l'écriture refusée au magasin repart avec le compte consultant ou admin. Pour une session franchisé, l'accès du cockpit limite déjà `shop` aux magasins de la session (`shared/src/acces.php:358-359`) ; le risque concerne surtout les sessions du siège.
3. **Double envoi par concurrence (TOCTOU)**. Le contrôle « déjà envoyé » (`factures.php:722,725`) lit l'état puis envoie : deux onglets passent tous les deux. C'est la même limite que le panel ; seule l'API peut garantir l'idempotence. `PEPPOL_ALREADY_SENT` est bien prévu dans `FAC_ERREURS` (`:50`).
4. Les noms d'erreur de `FAC_ERREURS` (`PEPPOL_PARTICIPANT_NOT_FOUND`, `CLIENT_EMAIL_MISSING`…) ne figurent nulle part dans tfb-panel. Ils sont censés venir de l'OpenAPI de TF Buddy, ce que je n'ai pas pu vérifier hors ligne. S'ils sont faux, l'utilisateur voit le motif brut (`pclMotif`), ce qui reste correct.

### Ce que le panel propose et qui manque au dashboard

- **Génération des identifiants Peppol du magasin** (`POST /shops/{s}/peppol-participants`) : absente du dashboard. Sans elle, un magasin non inscrit ne peut pas recevoir de documents Peppol ; l'envoi n'en dépend sans doute pas, c'est à confirmer.
- **E-mail d'offre par TF Buddy** (`POST /offers/{id}/email`) : le dashboard envoie l'offre depuis la boîte IMAP/SMTP du cockpit (`boite_mail.php:654-664`, `BmSmtp::envoyer`). TF Buddy ne garde donc pas trace de l'envoi et le modèle « offre » n'est pas utilisé.
- **Note de crédit par e-mail** : ni le panel ni le dashboard ne la proposent.
- Le dashboard montre en revanche **plus** que le panel : `peppol_error` sur les factures et la date du dernier e-mail.

## Problèmes classés par gravité

**Élevée**
- Dashboard, `consultant_BO/panel/src/achats.php:459-464` avec `clients_panel.php:436-471` : sur un délai dépassé ou un refus, Peppol, e-mail et relances repartent avec le compte consultant, puis admin, puis magasin. Cela crée un risque de double envoi, et d'envoi au nom d'un autre compte que celui du magasin.
- Panel, `TFB-Panel/core/ApiClient.php:92-430` : vérification TLS désactivée sur tous les appels qui portent le JWT et le mot de passe SMTP.
- Panel, `TFB-Panel/core/config.php:22-32` : `API_BASE_URL` et `ROOT` construits sur `Host` et `X-Forwarded-Proto` (SSRF, URL de retour Stripe manipulables ; impact selon l'hôte virtuel).

**Moyenne**
- Panel : aucun contrôle de rôle ni de propriété sur les envois. `InvoiceController.php:246-258` (Peppol, sans magasin dans le chemin ni le corps), `:94-118` (relances relayant le corps brut), `Material/OrderController.php:306-317` (`id_contact` libre). Tout repose sur l'API, à vérifier.
- Panel : `InvoiceController.php:250,257` rend un échec Peppol en HTTP 200 ; `peppol_error` et `peppol_status` ne sont jamais affichés ; `generated.twig:1034-1036` propose Peppol pour du B2C.
- Panel : adresses CC/BCC des modèles non validées (`public/assets/js/modules/email.js:13-20`). Un BCC détourne toutes les factures ; injection d'en-têtes possible si l'API ne filtre pas.
- Panel : hôte et port SMTP libres, test SMTP sans plafond (`webshop-settings.js:97-104`). SSRF possible côté API.
- Dashboard, `factures.php` : pas de comparaison entre le magasin du jeton et celui de la requête (contrairement à `boutique_tfb.php:399-409`) ; `tfb_magasin.php:40-50`.
- Dashboard, `achats.php:1124` : corps de l'e-mail de commande de matières différent du panel (manquent `id_shop` et `id_employee`).

**Basse**
- Panel, `views/document/invoice.view.php:1101,1226` : `SendByPeppol` n'existe pas, le bouton Peppol de l'ancienne page est sans effet.
- Panel, `controllers/Document.php:250-262` et `controllers/Offer.php:91-103` : `$data` non défini hors JSON, réponse booléenne qui perd l'erreur.
- Panel : statut HTTP 0 qui fait planter `JsonResponse` (`InvoiceController.php:104,117`, `Client/OfferController.php:81`, `Material/OrderController.php:316`, `ShopController.php:38`).
- Panel : renvoi d'e-mail et de relance sans confirmation ni trace de la dernière relance (`generated.twig:1050`, `:1605-1690`).
- Panel : un secret est en clair dans `core/config.php` (lignes 13 et 39, apparemment inutilisé) ; `public/pwa-debug.php` affiche le début des cookies.
- Panel : XSS limitées au magasin (`generated.twig:790,1032`, `views/email/template.view.php:38,44,71`).
- Dashboard, `factures.php:95` et `factures.js:303,347,379` : état Peppol des notes de crédit sans erreur ; « la raison est sur la ligne » pas toujours vrai.
- Dashboard, `bureaux_dev.php:514` : envoi serveur à serveur vers la route publique (limite par IP partagée) ; double notification, SMS du cockpit et e-mail de TF Buddy.

## Ce qui reste à vérifier dans l'API TF Buddy (hors de ce dépôt)

- Le fournisseur et le point d'accès Peppol, la bibliothèque SMTP, le service SMS.
- Si `send/peppol` vérifie le magasin, le B2B, le participant et un éventuel « déjà envoyé » (idempotence), et ce qu'il écrit (`was_sent_peppol`, `peppol_status`, `peppol_error`), y compris lors d'un refus.
- Si un automatisme Peppol ou e-mail existe à la création d'une facture.
- Si `/invoices/{id}/email`, `/offers/{id}/email`, `/orders/{id}/email` et `/client/{id}/invoices/reminders/*` vérifient la propriété, ignorent les champs inconnus et filtrent CC/BCC.
- La liste blanche d'hôtes du test SMTP.

## Corrigé au dashboard (03/12/2026, même jour)

- **Plus de rejeu d'une écriture** : une écriture restée sans réponse (délai, code 0) n'est plus reprise avec un autre
  compte (`achTf`, `pclTf` : `incertain`) ; un refus du compte du magasin passe aux comptes du cockpit sans repasser par
  lui. Tests : `tests_achats.php` (« Une écriture n'est jamais rejouée »).
- **Factures** : une écriture (établir, payée, e-mail, Peppol, note de crédit, relance) avec le compte TF Buddy d'un autre
  magasin est refusée (403), rien n'est envoyé. Tests : `tests_factures.php`.
- **Notes de crédit** : leur refus Peppol se lit et se dit sur la ligne, comme pour une facture.
- **E-mail d'une commande de matières** : le corps du panel (`id_contact`, `id_order`, `id_shop`, `id_employee`).

Restent ouverts (hors du dashboard) : les points du panel tfb-panel lui-même (TLS non vérifié, adresses tirées de
l'en-tête `Host`, aucun contrôle de rôle sur les envois, erreurs Peppol en HTTP 200, CC/BCC non validés, secret en clair
dans `core/config.php`) et ce qui ne se vérifie que dans l'API de TF Buddy. Au dashboard, encore : la génération des
identifiants Peppol du magasin manque ; l'e-mail d'offre part de la boîte du cockpit ; une demande hors zone envoie deux
notifications (le SMS du cockpit, l'e-mail de TF Buddy).
