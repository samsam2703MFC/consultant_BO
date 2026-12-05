# Correctifs de l'audit complet du 05/12/2026 — part 8, Marketing

05/12/2026 · part 8 (Mon marketing, Campagnes locales, Boutique, Fidélité, Mon catalogue, Bon de commande, QR, Réseaux
sociaux, Supports) · **31 faits** (dont 2 déjà faits avant), **2 pas faits** (Stripe), **4 à décider**. Bugs :
majeurs 3 faits, 1 pas fait (B1, Stripe) ; mineurs 16 faits, 1 pas fait (B10, Stripe). Design : 6 faits (dont D7 déjà
fait), 1 à décider (D6). Améliorations : 6 faits (dont A9 déjà fait), 3 à décider (A1, A3, A7).

Tout est vérifié au banc : le TF Buddy simulé (127.0.0.1:8780), le cockpit local (base `cockpit_test_p8`) devant un faux
Marketing (127.0.0.1:8982), Playwright limité à 127.0.0.1. Les captures sont à `deviceScaleFactor: 2`, avec des données
fictives. Les captures « avant » ont été prises sur le code d'origine, avant toute modification ; celles de A5 l'ont été
sur `boutique.js` d'origine, remis le temps de la capture.

| Point | État | Ce qui change | Fichiers | Preuve |
|---|---|---|---|---|
| B1 · retour de Stripe | pas fait | Stripe, plus tard (Sam, 05/12) | — | — |
| B2 · date tapée au clavier → an 0002 (majeur) | fait | Un changement de date ne redessine plus l'assistant, seulement le minimum de la fin et l'aperçu. Une année hors de 2020 à N+5 est refusée dans le navigateur et au serveur (`cpgDatePlausible`). | `campagnes.js`, `campagnes_tfb.php` | `8-B2-date-clavier-avant/apres.png` (avant : `0002-02-01` ; après : `2027-02-01`, `2027-02-14`) · `tests_campagnes.php` : 0002 refusé en 422, fin à plus de 5 ans refusée, rien ne part |
| B3 · échec du PDF caché (majeur) | fait | `pdf()` repart d'un message vide. L'échec se dit « Le bon ne s'est pas ouvert — … », ou « Enregistré, mais le bon ne s'est pas ouvert — … » ; un refus déjà dit à l'enregistrement n'est pas répété. | `bon.js` | `8-B3-bon-panne-impression-avant/apres.png` (avant : l'ancien « s'ouvre dans un nouvel onglet » reste ; après : « Le bon ne s'est pas ouvert — Impression indisponible (panne simulée). ») |
| B4 · lectures du bon qui tombent ensemble (majeur) | fait | Le bon et ses conditions sont lus d'abord, chaque échec avec son titre. Les produits du webshop sont lus à part : « Lecture des produits… », ou l'erreur avec « Relire les produits ». Le pied dit « 3 produits cochés » sans les produits. Le relais attend 45 s sur `…/bon/produits` (`CM_DELAI_PRODUITS_BON`) ; les autres appels gardent 25 s. | `bon.js`, `bon.css`, `catalogues_magasin.php` | `8-B4-bon-produits-absents-avant/apres.png` (avant : toute la page en erreur ; après : la page, avec l'erreur dans le tableau) · faux Marketing à 30 s : **avant** `HTTP 502 en 25,1 s` « Le Marketing ne répond pas… », **après** `HTTP 200 en 30,1 s` `{"success":true,"data":{"products":[…` · `tests_catalogues_magasin.php` |
| B5 · premier clic perdu après une adresse de photo | fait | Saisir un champ texte met à jour la page sans la redessiner (`majDependances`) ; le clic sur « Suite » arrive. | `campagnes.js` | `8-B5-photo-premier-clic-avant/apres.png` (après un seul clic : « …doit commencer par https:// ») |
| B6 · « ‹ La fiche de la campagne » abandonne la saisie | fait | Si la saisie diffère du dernier enregistrement, la page demande d'abord : « Quitter sans enregistrer ? » [Rester] [Quitter sans enregistrer]. | `campagnes.js`, `campagnes.css` | `8-B6-A6-quitter-assistant-avant/apres.png` |
| B7 · saisie effacée par un rendu de fond | fait | Un rendu venu du dashboard reporte d'abord les champs dans le brouillon (`rendre(!neuf)`). | `boutique.js` | `8-B7-saisie-pendant-rendu-avant/apres.png` (avant : 16:00 enregistré ; après : `collect_hours_end: "12:00"` envoyé au banc) |
| B8 · brouillon perdu à l'expiration du compte | fait | Le refus du compte garde le brouillon (`Bgarde`). Après la reconnexion, la saisie revient avec « Vos saisies sont gardées : enregistrez chaque bloc modifié. » | `boutique.js` | `8-B8-brouillon-reconnexion-avant/apres.png` (avant `["12","0"]`, après `["33","7"]`) |
| B9 · « La livraison : enregistré » | fait | Le texte devient « Enregistré dans TF Buddy : la livraison. » ; l'accord ne dépend plus du bloc. | `boutique_tfb.php` | `8-B9-livraison-message-avant/apres.png` · `tests_boutique.php` |
| B10 · code brut de Stripe | pas fait | Stripe, plus tard (Sam, 05/12) | — | — |
| B11 · e-mail de test incertain dit « n'est pas parti » | fait | Sans réponse : « TF Buddy n'a pas répondu pour l'e-mail de test : issue incertaine, relisez avant de recommencer. » (504, envoyé une seule fois). Un vrai refus dit toujours quoi vérifier. | `boutique_tfb.php` | `tests_boutique.php` (code 0 → 504 `incertain`, un seul POST ; 502 → « …SMTP ») |
| B12 · analyse : toute panne dite « connectez le compte » | fait | Si la définition n'est pas lue, la route la relit : un 5xx rend la vraie panne (« TF Buddy refuse l'analyse des ventes : HTTP 503. », 502) ; un ORDER_NOT_FOUND propose toujours de connecter. | `campagnes_tfb.php` | `tests_campagnes.php` (avant : `refus` ; après : 502, pas de `refus`) |
| B13 · photo : relecture ratée dite « ne se modifie pas d'ici » | fait | Une relecture en 5xx ou sans réponse rend la panne (`btqEchec`, 502), et rien n'est envoyé. Une vraie campagne hors périmètre (404 qui n'est pas ORDER_NOT_FOUND) dit toujours « ne se modifie pas d'ici » (403). | `campagnes_tfb.php` | `tests_campagnes.php` |
| B14 · « À venir », « Expiré » en date UTC | fait | Le jour est compté à Bruxelles (`sv-SE`, `Europe/Brussels`) dans les Supports, les exceptions et leur compte. | `campagnes.js`, `boutique.js` | `tests_campagnes.php`, `tests_boutique.php` (lecture du source) |
| B15 · « 1 magasins désignés, dont le vôtre » | fait | « seulement votre magasin » pour 1 ; « tout le réseau · 1 magasin » au singulier. | `marketing.js` | `8-B15-D4-mon-marketing-avant/apres.png` |
| B16 · « le mot de passe part chiffré » en http | fait | « Le mot de passe est envoyé à TF Buddy ; il n'est ni gardé au cockpit ni réaffiché. » | `boutique.js` | `8-D1-B16-boutique-reglages-avant/apres.png` |
| B17 · frais « 12abc » acceptés | fait | Les frais doivent être un montant (`^\d+([.,]\d{1,2})?$`), sinon : « Frais de livraison : un montant en euros (ex. 3,50). » | `bon.js` | `8-B17-B18-bon-controles-avant/apres.png` (avant : `PUT /order-form` écrit ; après : rien d'écrit) |
| B18 · « Pas enregistré » alors que le bon l'est | fait | L'acompte de 0 à 100 % est vérifié avant l'envoi. Si seules les conditions sont refusées : « Bon enregistré, conditions refusées — … ». Les champs du Marketing sont nommés comme à l'écran (`depositPct` → « Acompte »…). | `bon.js` | même paire · `tests_catalogues_magasin.php` |
| B19 · « Lien copié » même quand la copie échoue | fait | La valeur de `execCommand('copy')` est lue. En cas d'échec, le lien s'affiche sélectionné dans la carte avec « Copie refusée : copiez-le (Ctrl+C). » | `qrcodes.js`, `qrcodes.css` | `8-B19-qr-copie-refusee-avant/apres.png` |
| B20 · message d'échec d'un PNG qui reste | fait | `st.err = null` au début de `telecharger`. Une image nulle se dit : « le navigateur n'a pas produit l'image ». | `qrcodes.js` | `8-B20-qr-erreur-png-avant/apres.png` (après : PNG téléchargé, plus de message) |
| B21 · pourcentage vide refusé | fait | Un pourcentage vide ou absent vaut 0, comme le minimum ; un texte illisible reste refusé. | `boutique_tfb.php` | `8-B21-reduction-vide-avant/apres.png` (après : « Les réductions par jour : enregistrées dans TF Buddy. ») · `tests_boutique.php` |
| D1 · plusieurs boutons primaires | fait | Boutique : les enregistrements de bloc passent en `.btn` secondaire (7 → 0 primaire). QR : « PNG avec légende » en secondaire (3 → 0). | `boutique.js`, `qrcodes.js` | `8-D1-B16-boutique-reglages-*`, `8-D1-D3-qr-*` |
| D2 · bon de commande hors du système | fait | `.btn`, `.btn--primary` (un seul), `.seg`/`is-on`, `.switch` (en ligne, sans cadre), `.linklike`. Graisses à 400, plus d'ombre sur l'aperçu. | `bon.js`, `bon.css` | `8-D2-bon-design-avant/apres.png` |
| D3 · carte des QR à 14 px | fait | 12 px. | `qrcodes.css` | `8-D1-D3-qr-avant/apres.png` |
| D4 · états en badges de couleur | fait | `cm-et` (Mon catalogue), `mm-statut`, `mm-etat`, `mm-st`, `mm-res` (Mon marketing) : la couleur du texte seule, sans fond ni cadre. | `catalogue.css`, `marketing.css` | `8-D4-catalogue-etats-avant/apres.png`, `8-B15-D4-mon-marketing-*` |
| D5 · confirmations natives | fait | Supprimer, Adapter et Nouveau lien demandent dans la page (« Non » / « Supprimer »…) ; tout autre geste retire la question. | `catalogue.js`, `catalogue.css` | `8-D5-catalogue-confirmation-avant/apres.png` (0 DELETE envoyé) |
| D6 · « Á EMPORTER » sur le logo | à décider | Le texte est dans l'image `shared/public/assets/img/logo.png` (708 × 121) : il faut le bon fichier du logo. | — | — |
| D7 · séparateurs de 3 px | fait (déjà) | Déjà corrigé par `a81562ff3` (04/12) : `dashboard.css:3040` met 1 px. | — | `git show a81562ff3` |
| A1 · cockpit en https | à décider | Infrastructure du serveur. | — | — |
| A2 · réseaux sociaux par un POST | fait | `POST /dashboard/social/ouvrir` ; un GET reçoit 405 (`Allow: POST`) avant tout appel au Marketing. `reseaux.js` et le décor des vidéos suivent. Trooper reste fermé sur ce chemin (`TROOPER_LIENS` compare le chemin). | `dashboard_marketing.php`, `reseaux.js`, `tools/videos/mocks/17_reseaux.js`, `src/LISEZMOI.md` | `tests_catalogues_magasin.php` (GET → 405) ; `tests_trooper_service.php` 91 ok |
| A3 · QR : ne calculer que le magasin demandé | à décider | `ep_reputation()` est dans `shared/src/endpoints.php`, partagé. | — | — |
| A4 · bon de commande par morceaux | fait | Avec B4. | `bon.js` | voir B4 |
| A5 · prévenir avant de jeter une saisie | fait | « ↻ Relire » de la Boutique, quand la saisie diffère de TF Buddy : « Relire depuis TF Buddy ? Vos saisies pas encore enregistrées seront perdues. » [Garder mes saisies] [Relire quand même]. Pour l'assistant des campagnes : B6. | `boutique.js`, `boutique.css` | `8-A5-relire-saisie-avant/apres.png` (avant : 33 effacé, 12 relu ; après : la question, 33 gardé) |
| A6 · campagne active modifiée à chaque étape | fait | Sous le titre : « campagne active : chaque étape s'enregistre aussitôt dans TF Buddy ». | `campagnes.js` | `8-B6-A6-quitter-assistant-apres.png` |
| A7 · conflit de version : relire sans perdre | à décider | Choix entre écraser et fusionner. | — | — |
| A8 · exceptions dans le passé | fait | `min` du champ date = aujourd'hui à Bruxelles ; une exception passée déjà enregistrée garde sa date. | `boutique.js` | `tests_boutique.php` (lecture du source) |
| A9 · règles mortes de `marketing.css` | fait (déjà) | Déjà retirées par `a81562ff3` (04/12) : plus de `border-left-color` dans `marketing.css`. | — | `grep border-left marketing.css` |

## À décider

- **D6 · le logo « Á EMPORTER »** : le texte fautif est dessiné dans `shared/public/assets/img/logo.png`, une image.
  Proposition : la marque fournit le logo avec « À EMPORTER » au même format (PNG 708 × 121, fond transparent), qui
  remplace celui-ci.
- **A1 · le cockpit en https** : c'est un réglage du serveur (certificat, redirection, cookie `Secure`), hors code.
  Proposition : un certificat Let's Encrypt sur l'hôte du cockpit, la redirection http → https, puis `Secure` sur
  `tfb_jeton_{shop}`.
- **A3 · QR : la réputation d'un seul magasin** : `ep_dashboard_qr_codes` appelle `ep_reputation()`
  (`shared/src/endpoints.php`, partagé), qui calcule tout le réseau. Proposition : une lecture de la fiche Google du
  seul magasin dans `endpoints.php`, faite par la part qui tient ce fichier.
- **A7 · conflit de version** : il faut choisir entre reprendre la version de TF Buddy (et perdre la saisie) ou montrer
  les champs qui diffèrent et fusionner. Proposition : « Relire la version de TF Buddy » reprend la version et garde la
  saisie à l'écran, les champs changés entre-temps signalés en couleur de texte.
- **Vu en passant, hors audit · une écriture au Marketing renvoyée** : **fait** (session principale, 05/12/2026). Sur un
  code 0, `cmAppel` (`catalogues_magasin.php`) refaisait un essai quelle que soit la méthode : une écriture (PUT du bon,
  POST d'un catalogue…) expirée pouvait repartir. Le second essai ne part plus que pour une lecture, ou quand rien n'est
  parti (pas de connexion). Une écriture partie et restée sans réponse rend « Le Marketing n'a pas répondu :
  l'enregistrement a pu se faire. Relisez la page avant de recommencer. » Test : `tests_catalogues_magasin.php`.

## À dire au Marketing

- `GET …/shops/{s}/catalogue-products?direct=1` (les produits à cocher du bon de commande) met **22 à 25 s** à répondre,
  ce qui est au bord des 25 s qu'attendait le cockpit. Le cockpit attend désormais 45 s sur cette route seule, et la
  page du bon s'affiche sans elle. Il faudrait que la route réponde vite : par exemple une lecture gardée
  quelques minutes, ou les produits seuls, sans les promotions, puis les promotions à part.

## Textes à mettre à jour

- `shared/CLAUDE.md` (ligne 57) et le commentaire de `shared/src/trooper_service.php` (ligne 37) écrivent
  « `GET /dashboard/social/ouvrir` ». La route est maintenant un `POST` (A2). `TROOPER_LIENS` compare le chemin seul :
  rien ne change pour Trooper, seulement le texte.
- `docs/DESIGN_SYSTEM.md` : rien à changer.

## Tests lancés

- `php panel/bin/tests_campagnes.php` : 85 ok, 0 KO (11 ajoutés : B2, B12, B13, et B2/B5/B6/B14 par lecture du source).
- `php panel/bin/tests_boutique.php` : 136 ok, 0 KO (14 ajoutés : B9, B11, B21, et B7/B8/B14/B16/D1/A5/A8 par lecture du
  source).
- `php panel/bin/tests_catalogues_magasin.php` : 53 ok (15 ajoutés : B4, B3, B17, B18, D2, D4, D5, B15, A2).
- `php panel/bin/tests_qr_codes.php` : 29 ok (4 ajoutés : B19, B20, D1, D3).
- `php marketing/bin/tests_fidelite_cartes.php` : 26 ok. `php shared/bin/tests_trooper_service.php` : 91 ok.
  `php panel/bin/tests_assistant_agents.php` : 54 ok. `php panel/bin/tests_videos.php` : 5086 ok.
- `php shared/bin/tests_noms_globaux.php` : aucune en double. `php shared/bin/test_chargement.php` : tous les points
  d'entrée se chargent.
- `php -l` sur les 4 PHP de `panel/src` et les 4 tests touchés ; `node --check` sur les 8 JS touchés : tout passe.
