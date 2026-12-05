# Audit complet · part 8 · Marketing (05/12/2026)

Le groupe Marketing du dashboard magasin essayé dans Chromium (Playwright, fr-BE, 1440 × 940 et 390 × 844), fonction par fonction : chaque écriture lue à son arrivée, dans le journal du banc (`banc-boutique.json`, `banc-campagnes.json`) ou dans celui d'un faux Marketing (`faux-mkt.jsonl`), puis le code lu ligne à ligne.
Banc : `127.0.0.1:8580` (`boutique_sim.php`, `campagnes_sim.php`) ; site assemblé `127.0.0.1:8680`. Mon catalogue, Bon de commande et Réseaux sociaux : le vrai relais du cockpit lancé en local (`127.0.0.1:8681`, base de test `cockpit_test_p8`, `mar_api_url` et `erp_jeton_service` posés par `erp_cles.php`) devant un faux Marketing hors dépôt (`127.0.0.1:8582`, données fictives, pannes et lenteurs réglables). QR codes : `p/docs/maquettes/qr-codes-marketing/banc_qr.php` avec une réputation fictive.
GET en ligne (non-GET refusés par le harnais avant l'ouverture des pages) : Mon marketing, Fidélité (profils, tendance, cartes, une fiche client dont rien n'est relevé), Mon catalogue, Bon de commande (lectures et leurs temps ; aperçu et lien d'impression bloqués), `/dashboard/marketing/qr-codes` et `/dashboard/marketing/campagnes|annee` (clés seules), l'adresse de retour de Stripe, les six vues à 390 px. Pas ouvert : `/dashboard/social/ouvrir` (un GET qui crée une session au Marketing). Aucun appel à TF Buddy ni à Stripe ; aucun e-mail.
Chemins : `p/` = `panel/` ; les `.js` et `.css` sans dossier sont dans `p/public/dashboard/`, les `.php` sans dossier dans `p/src/`. L'application Marketing (dépôt `marketing`, séparé) n'est vue que par ce que le cockpit en lit.

## Le compte

| Fonctions essayées | ok | bug | design | amélioration | pas testé |
|---|---|---|---|---|---|
| 200 | 153 | 27 | 7 | 6 | 7 |

Bugs : 0 bloquant, 4 majeurs, 17 mineurs (B1 à B21 ; 27 lignes « bug » : B1, B3, B5 et B14 y sont deux fois, B4 trois fois). Écarts au design system : 7 (D1 à D7). Améliorations : 9 (A1 à A9).
Les corrections du 04/12 tiennent : minimum de panier 9 999 999 999,99, fuseaux IANA (419), dernier créneau tronqué, copie pour le support sans secret, recherche des restrictions sans accent, refus du compte d'un autre magasin, mot de passe SMTP jamais réaffiché. Aucune régression trouvée.

## 1. Mon marketing › Calendrier et campagnes du réseau

`marketing.js`, `dashboard_marketing.php` ; l'application Marketing n'a pas de banc : lu en ligne.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Chargement | ouvrir `vue=marketing`, magasin 3 | calendrier de l'année (12 saisons), « Les campagnes en cours » vide, « lu à 11:46 · relire » | ok | vu en réel |
| Lectures | `GET /dashboard/marketing/campagnes` et `/annee` | 0,3 s chacune ; ni clé, ni jeton, ni secret dans les réponses | ok | vu en réel |
| Saison du calendrier | clic sur une saison (Glace) | se déplie : 23 produits, prix du jour, ventes N-1 en lecture ; alerte « à vérifier » sur les dates de la saison | ok | vu en réel |
| Année suivante | ‹ › | 2027, pas d'erreur | ok | vu en réel |
| Résumé « À corriger » | lire | aucune campagne en cours en ligne : rien à montrer | pas testé | vu en réel |
| Annexe PDF d'une campagne | lien | aucune campagne avec annexe en ligne | pas testé | vu en réel |
| Portée d'une campagne | une campagne désignée pour un seul magasin | « 1 magasins désignés, dont le vôtre » | bug | code `marketing.js:286`, B15 |
| Ancienne adresse `mk=campagnes` | ouvrir | descend aux campagnes locales ; sans compte du magasin : « connectez-le », bouton Connecter | ok | vu en réel |
| Feuille de style | lire | `border-left-color` sans bordure (`marketing.css:29`, `:129`) : règles mortes | amélioration | code, A9 |

## 2. Mon marketing › Campagnes locales › Liste

`campagnes.js`, `campagnes_tfb.php`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Liste | ouvrir | 5 campagnes : nom, description, périmètre, public, période, budget, statut, action | ok | vu au banc, `captures/8-campagnes-liste.png` |
| Filtres de statut | lire | Toutes 5, Brouillons 1, Planifiées 1, Actives 2, Terminées 1 | ok | vu au banc |
| Filtre Actives | clic | 2 lignes (une locale, une du réseau) | ok | vu au banc |
| Filtre Brouillons | clic | 1 ligne, action « Reprendre » | ok | vu au banc |
| Recherche | « zzz » | « Aucune campagne ne correspond aux filtres. » | ok | vu au banc |
| Périmètre | Locales | 2 lignes | ok | vu au banc |
| Public | Entreprises | 1 ligne | ok | vu au banc |
| Campagne du réseau | lire la ligne | pas de bouton Modifier | ok | vu au banc |
| Compte d'un autre magasin | jeton du magasin 4 sur `?shop=3` | 403 « Le compte TF Buddy connecté est celui d'un autre magasin » | ok | vu au banc (curl) |
| Sans compte du magasin | ouvrir en ligne | carte « connectez-le », bouton Connecter, Relire | ok | vu en réel |

## 3. Mon marketing › Campagnes locales › Fiche

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Fiche d'une campagne du réseau | ouvrir la 11 | « en lecture seule », cadrage, suivi (budget, alloué, dépenses), résultats des boutiques | ok | vu au banc, `captures/8-campagnes-fiche-reseau.png` |
| Leads de la fiche | chercher l'e-mail leurre du banc | absent de la page (nom, boutique, étape seulement) | ok | vu au banc |
| Leads d'autres magasins | campagne du réseau | `cpgSuiviDe` ne filtre pas `id_shop` : dépend de ce que TF Buddy rend | pas testé | code `campagnes_tfb.php:328-330`, à vérifier |
| Fiche locale | ouvrir la 14 | « Modifier la campagne » (seul primaire) | ok | vu au banc |
| Campagne inconnue | `GET …/fiche?id=999` | 404 « Cette campagne n'est pas dans le périmètre du magasin. » | ok | vu au banc (curl) |
| Écrire une campagne du réseau | `POST …/enregistrer` id 11 | 403 « elle se lit, elle ne se modifie pas d'ici » | ok | vu au banc (curl) |
| Photo d'une campagne du réseau | `POST …/image` id 11 | 403 « Cette campagne ne se modifie pas d'ici. » | ok | vu au banc (curl) |

## 4. Mon marketing › Campagnes locales › Assistant

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouverture | Modifier la 14 | 10 étapes, reprise à l'étape enregistrée (Récap), « Version 3 » | ok | vu au banc |
| Nom obligatoire | nom vidé, Étape suivante | « Le nom de la campagne est obligatoire. », 0 écriture | ok | vu au banc |
| Dates | fin 10/12 avant début 20/12 | « La date de fin précède la date de début. », 0 écriture | ok | vu au banc |
| Étape suivante | cadrage valable | `POST` avec id, version, brief complet ; « Campagne enregistrée dans TF Buddy (active) » | ok | vu au banc |
| Étape suivante d'une campagne active | lire le corps | chaque étape publie le statut d'origine : la campagne en cours change avant « Enregistrer » | amélioration | code `campagnes.js:429`, A6 |
| Saut d'étape en avant | clic sur l'étape 3 | étapes sautées contrôlées, puis enregistrement | ok | vu au banc |
| Saut avec un champ obligatoire vide | vers Récap, budget vide | arrêt à l'étape 6, « Budget de campagne (€) » est obligatoire | ok | vu au banc |
| Date tapée au clavier | « 01022027 » dans Date de début | `0002-02-01`, le focus part, la suite de la frappe se perd ; enregistrée telle quelle | bug | vu au banc, `captures/8-campagnes-date-clavier.png`, B2 |
| Analyser les ventes | étape Objectifs | tableau boutique × produit, N-1, objectif proposé | ok | vu au banc |
| Appliquer ces objectifs | clic | « Objectifs appliqués : enregistrez pour les garder. » | ok | vu au banc |
| Conflit de version | la 14 enregistrée ailleurs, puis Enregistrer et quitter | 409 « vos saisies restent à l'écran… », saisie gardée, 0 écriture | ok | vu au banc |
| Après un conflit | réessayer | refusé tant qu'on reste : il faut relire « dans un autre onglet » | amélioration | vu au banc, A7 |
| Quitter avec une saisie non enregistrée | « ‹ La fiche de la campagne » | quitte sans demander, la saisie de l'étape est perdue | bug | vu au banc, B6 |
| Nouvelle campagne sans nom | Enregistrer et quitter | « Le nom de la campagne est obligatoire. », 0 écriture | ok | vu au banc |
| Nouvelle campagne, brouillon | nom et description, Enregistrer et quitter | `POST` id 0, statut draft, sans dates ; « Brouillon enregistré dans TF Buddy. » | ok | vu au banc |
| Brouillon : saut à la fin | clic sur Récap | arrêt à l'étape 1 : « Type de campagne » est obligatoire | ok | vu au banc |
| Statut publié sans dates | code | « Les dates de début et de fin sont obligatoires… » | ok | code `campagnes.js:420` |
| Photo de 5,3 Mo | importer | « Échec de l'import : JPEG, PNG ou WebP, 5 Mo maximum. », 0 écriture | ok | vu au banc |
| Photo GIF | importer | même message, 0 écriture | ok | vu au banc |
| Photo PNG valable | importer | `POST …/images`, adresse https rendue, « afficher la photo » coché, « elle est publique » | ok | vu au banc |
| Adresse de photo invalide | `javascript:…`, Étape suivante | 1er clic sans effet ; 2e clic : « doit commencer par https:// » | bug | vu au banc, B5 |
| Précédent après une adresse de photo | clic | 1er clic sans effet | bug | vu au banc, B5 |
| Échec de relecture avant une photo | code | « Cette campagne ne se modifie pas d'ici. » même si TF Buddy n'a pas répondu | bug | code `campagnes_tfb.php:582-583`, B13 |
| Analyse quand le builder ne se lit pas | code | « connectez-le (téléphone, PIN, code SMS) » pour toute panne | bug | code `campagnes_tfb.php:561-562`, B12 |

## 5. Boutique en ligne › Réglages

`boutique.js`, `boutique_tfb.php`. Chaque bloc s'enregistre seul (`PUT …/webshop-settings`, un `scope` par bloc).

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouverture | lire | 7 blocs, 7 boutons primaires | design | vu au banc, `captures/8-boutique-reglages.png`, D1 |
| Retrait : enregistrer | sans changement | « Le retrait : enregistré dans TF Buddy. », corps complet (`scope: collect`) | ok | vu au banc |
| Créer selon les horaires | 07:30–18:30 par 45 min | 15 créneaux, dernier 18:00–18:30 (tronqué, 04/12 tient) | ok | vu au banc |
| Créneau d'une restriction retiré | Enregistrer | « le créneau 10:00 – 11:00 sert aux restrictions… », 0 écriture | ok | vu au banc |
| Régénérer par 60 min | même cas | même refus, 0 écriture | ok | vu au banc |
| Durée de créneau | 3 min | « une durée de 5 à 1440 minutes » | ok | vu au banc |
| Délai minimum | 721 h | « de 0 à 720 heures », 0 écriture | ok | vu au banc |
| Commandes par créneau | 0, retrait actif | « d'au moins 1 », 0 écriture | ok | vu au banc |
| Horaires | début 19:00 après fin 18:30 | « la fin après le début », 0 écriture | ok | vu au banc |
| Créneaux qui se chevauchent | ajout d'un créneau sur le premier | « des créneaux qui ne se chevauchent pas », 0 écriture | ok | vu au banc |
| Aucun jour | tout décocher | « Aucun jour coché », refus, 0 écriture | ok | vu au banc |
| Livraison | cocher, Enregistrer | écrite ; message « La livraison : enregistré » | bug | vu au banc, B9 |
| Livraison coupée | décocher, Enregistrer | écrite, minimum de capacité 0 | ok | vu au banc |
| Exceptions sans date | Ajouter, Enregistrer | « Il faut des dates valables, chacune une seule fois. » | ok | vu au banc |
| Exception « Réglages du jour » | 31/12, retrait 07:30–15:00, motif | écrite, triée par date ; « Les exceptions par date : enregistré » | ok | vu au banc |
| Compteur « à venir » | lire | « 4 à venir » le 05/12 ; calculé en date UTC | bug | vu au banc, code `boutique.js:150`, B14 |
| Date en double | deux fois le 31/12 | refus, 0 écriture | ok | vu au banc |
| Plage vide | 24/12, fin vide | « Il faut des plages horaires valables le 2026-12-24 » | ok | vu au banc |
| Plage à l'envers | 07:30–06:00 | refusée quand la valeur tient ; tapée dans la première seconde, effacée par un rendu puis enregistrée avec l'ancienne plage et « enregistré » | bug | vu au banc, B7 |
| Motif long | 205 caractères | gardé à 200 | ok | vu au banc |
| Retirer une exception | 25/12 | écrite, 3 lignes | ok | vu au banc |
| Date passée | 01/01/2025 | acceptée sans remarque | amélioration | vu au banc, A8 |
| Restrictions : recherche | « eclair » sans accent | 2 sur 30 | ok | vu au banc |
| Restrictions : un seul résultat | « craquel » | choisi d'office | ok | vu au banc |
| Ajouter une restriction | Craquelin, 15:00, 2e créneau | `POST {product_id: 513, cutoff_time: "15:00", minimum_slot_id: 102}` | ok | vu au banc |
| Restriction en double | même produit | « une restriction existe déjà pour cet élément », 0 écriture | ok | vu au banc |
| Restriction par catégorie | sans heure | « Il faut une heure limite. » ; pas de recherche pour 3 choix | ok | vu au banc |
| Modifier une restriction | 13:30 | `PUT …/1` | ok | vu au banc |
| Supprimer une restriction | Non, puis Oui | confirmation dans la page ; `DELETE`, 3 → 2 lignes | ok | vu au banc |
| Réductions | lundi 12,5 %, minimum 9 999 999 999,99 | écrites (04/12 tient) | ok | vu au banc |
| Réductions hors bornes | 101 %, −1, 10 000 000 000 | refus, 0 écriture | ok | vu au banc |
| Réduction vide | pourcentage vide | refus, alors qu'un minimum vide vaut 0 | bug | vu au banc, B21 |
| Fuseau horaire | America/Toronto (419 zones) | écrit | ok | vu au banc |
| Boîte e-mail : mot de passe | lire la page | le leurre du banc absent, champ vide (« Enregistré (vide : inchangé) ») | ok | vu au banc |
| E-mail de test | boîte active | « Un e-mail de test a été envoyé à l'adresse d'expédition. » | ok | vu au banc |
| E-mail de test sans réponse | code | « n'est pas parti : vérifiez le serveur… » remplace « issue incertaine » | bug | code `boutique_tfb.php:598`, B11 |
| Adresse d'expédition | invalide | refus, 0 écriture | ok | vu au banc |
| Serveur SMTP | « smtp exemple » | refus, 0 écriture | ok | vu au banc |
| Port | 70000 | « de 1 à 65535 », 0 écriture | ok | vu au banc |
| Boîte : enregistrer | 587, STARTTLS, mot de passe | écrite, `password_recu: true`, champ vidé ensuite | ok | vu au banc |
| Aide du mot de passe | lire | « Le mot de passe part chiffré à TF Buddy » sur un cockpit en http | bug | code `boutique.js:218`, B16 |
| Boîte inactive | décocher | écrite, « Envoyer un e-mail de test » grisé | ok | vu au banc |
| Brouillon entre onglets | capacité 77, Paiements, retour | 77 gardé | ok | vu au banc |

## 6. Boutique en ligne › Paiements (Stripe)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Statut du compte | ouvrir | vendeur, environnement « Test — aucun paiement réel », statut, encaissement, virements | ok | vu au banc |
| Actualiser le statut | clic | « Statut relu chez Stripe. », 0 écriture | ok | vu au banc |
| Poursuivre la configuration | avant et après la case | grisé, puis actif ; `POST` puis départ vers `connect.stripe.com` (bloqué) | ok | vu au banc |
| Adresses de retour envoyées | lire le corps du `POST` | `return_url` et `refresh_url` en `http://<hôte>/dashboard/?…`, sans `/consulant_bo` ; en ligne `/dashboard/` → 404 | bug | vu au banc, vu en réel, B1 |
| Compte limité, reprise | banc « reprise » | « Que faire ensuite : stripe_requirements_due. » | bug | vu au banc, `captures/8-boutique-paiements-reprise.png`, B10 |
| Copier pour le support | clic | magasin, environnement, référence, état, raison ; ni clé ni mot de passe (04/12 tient) | ok | vu au banc |
| Retour de Stripe | `?stripe=retour` | onglet Paiements, statut relu, adresse nettoyée | ok | vu au banc |
| Lien expiré | `?stripe=relancer` | « Le lien Stripe a expiré : confirmez le vendeur… » | ok | vu au banc |
| Abonnement (Réglages › Abonnement) | code | même adresse de retour sans préfixe | bug | code `reglages_tfb.php:292`, B1 |

## 7. Boutique en ligne › Compte du magasin, session, téléphone

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Sans compte du magasin | ouvrir | « connectez-le (téléphone, PIN, code SMS) », Connecter, Relire | ok | vu au banc, `captures/8-boutique-sans-compte.png` |
| Compte d'un autre magasin | jeton du magasin 4 sur le 3 | « celui d'un autre magasin », 0 écriture (04/12 tient) | ok | vu au banc |
| Fenêtre Connecter | ouvrir | téléphone et PIN, rien de prérempli | ok | vu au banc |
| Session perdue à l'enregistrement | capacité 33 et jeudi 7 % saisis, Enregistrer | carte Connecter ; après reconnexion, les saisies sont relues de TF Buddy, donc perdues | bug | vu au banc, code `boutique.js:361`, `:433`, B8 |
| Téléphone 390 × 844 | `vue=boutique` | lecture seule (décision du 04/12), 390 px, aucun champ, pas de débordement | ok | vu au banc |

## 8. Réseaux sociaux

`reseaux.js`, `dashboard_marketing.php` (`dsRoute`) ; l'espace boutique du Marketing remplacé par une page fictive qui parle le même protocole (`postMessage`).

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouverture | `vue=social` | session demandée `{shop: "3", page: "calendrier"}`, cadre ouvert, sans bordure | ok | vu au banc |
| Résumé | menu reçu, quota 3 sur 3 | « 3 posts cette semaine, sur 3 permis · quota atteint » (point de 8 px) | ok | vu au banc, `captures/8-reseaux.png` |
| À corriger | pastilles du menu | Commentaires · 3, Messages privés · 1, Avis Google · 2, un bouton chacun | ok | vu au banc |
| Onglet | Avis Google | l'espace change de page sans nouvelle session | ok | vu au banc |
| Bouton À corriger | Commentaires | onglet et page Commentaires | ok | vu au banc |
| Onglet ouvert sur le calendrier | Suivi | la page demandée une fois l'espace prêt | ok | vu au banc |
| Hauteur du cadre | lire | la hauteur restante de la fenêtre (667 px sur 940) | ok | vu au banc |
| Marketing en panne | réponse HTML 500, Relire | « L'espace boutique ne s'ouvre pas : Réponse du Marketing illisible. Réessayer » | ok | vu au banc |
| Réessayer | après la panne | cadre et résumé revenus | ok | vu au banc |
| Page inconnue | `page=xyz` | retombe sur le calendrier | ok | vu au banc (curl) |
| Autre méthode | `POST /dashboard/social/ouvrir` | 405 | ok | vu au banc (curl) |
| Ouverture par un GET | lire | le GET crée une session au Marketing | amélioration | code `dashboard_marketing.php:242-265`, A2 |
| En ligne | ouvrir | non ouvert : le GET écrit une session au Marketing | pas testé | règle de lecture seule |

## 9. Fidélité › Profils des clients

Lu en ligne (`dashboard.js:6484-7025`, `marketing/src/fidelite_profils.php`) ; aucun nom ni chiffre de client relevé ici.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Chargement | ouvrir `vue=fidelite` | 3 s ; 6 profils, 2 radars, 6 clients | ok | vu en réel |
| Tendance | 90 j, 180 j, 30 j | 1 s chacune, pas d'erreur | ok | vu en réel |
| Recherche | « zzzz » | « Aucun client ne correspond à la recherche. » | ok | vu en réel |
| Fiche d'un client | clic sur une ligne | fiche ouverte (9 blocs), lien Retour | ok | vu en réel |
| Séparateurs des chiffres de la fiche | lire | bordure gauche de 3 px | design | code `dashboard.css:3040`, D7 |

## 10. Fidélité › Cartes de fidélité

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Onglet | ouvrir | 3 s ; « Lecture des cartes de fidélité dans l'ERP… » puis les publics | ok | vu en réel |
| Périodes | 30 j, Année, Ce mois | 1 à 4 s, pas d'erreur | ok | vu en réel |
| Public Particuliers | clic | « Aucun particulier inscrit. » (magasin 3) | ok | vu en réel |
| Filtres Particuliers | Récompense prête, À moins de 3 €, Inactifs ici, Tous | même phrase, pas d'erreur | ok | vu en réel |
| Public Entreprises | clic | filtres Toutes, Récompense prête, Sans personne inscrite | ok | vu en réel |
| Lignes de cartes | lire | aucune carte au magasin 3 : tri, fiche d'une carte non essayés | pas testé | vu en réel |
| Calculs des cartes | `marketing/bin/tests_fidelite_cartes.php` | 26 ok | ok | test |

## 11. Mon catalogue › Mes catalogues

`catalogue.js` (2 311 lignes), `catalogues_magasin.php`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Liste | faux Marketing, 2 catalogues | 1 s ; « 2 catalogues pour ma boutique », À corriger « brouillon à finir », tableau | ok | vu au banc |
| États de la liste | lire | Brouillon, Imprimé, À regarder en badges de couleur | design | code `catalogue.css:49-52`, D4 |
| Supprimer, annuler | Annuler | aucun `DELETE` | ok | vu au banc |
| Supprimer | OK | `DELETE /catalogues/7`, liste relue, 1 ligne | ok | vu au banc |
| Confirmations | Supprimer, Adapter, Nouveau lien | `window.confirm` du navigateur | design | code `catalogue.js:378`, `:541`, `:576`, D5 |
| Erreur du Marketing | ouvrir un catalogue (route absente du faux) | « Lecture du catalogue — » et le message du Marketing | ok | vu au banc |
| Nouveau catalogue | clic | étape 1, « Créer et choisir mes produits › » | ok | vu au banc |
| En ligne | ouvrir | 1 s ; 1 catalogue de la marque « À regarder » | ok | vu en réel |
| Éditeur (produits, mise en page, vérifications, impression, lien en ligne, médiathèque) | — | le faux Marketing ne le simule pas ; en ligne, écritures interdites | pas testé | — |

## 12. Mon catalogue › Supports marketing

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Liste | `ct=supports` | 5 supports : titre, résumé, type, visible du, au, état, lien | ok | vu au banc, `captures/8-supports.png` |
| Filtre type | Affiche | 1 ligne | ok | vu au banc |
| Recherche | « zzz » | « Aucun support ne correspond aux filtres. » | ok | vu au banc |
| Lien non https | lire | « pas de lien sûr » (adresse non https écartée) | ok | vu au banc, code `campagnes_tfb.php:213` |
| Liens Ouvrir | lire | `target=_blank`, `rel="noopener noreferrer"` | ok | vu au banc |
| États À venir, Expiré | code | comparés à la date UTC | bug | code `campagnes.js:480`, B14 |

## 13. Bon de commande

`bon.js`, `bon.css`, `catalogues_magasin.php` (`/bon`, `/conditions`, `/bon/produits`, `/bon/apercu`, `/bon/impression`).

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Chargement | faux Marketing | 1 s ; 3 catégories fermées, « 0 sur 11 » | ok | vu au banc |
| Aperçu | ouverture | page d'impression chargée une fois, bon reçu par `postMessage`, note « Aucun jour de retrait… » | ok | vu au banc |
| Webshop repris de la charte | champ vide | rempli avec l'adresse du QR | ok | vu au banc |
| Enregistrer sans produit | clic | « Produits : cochez au moins un produit. », 0 appel | ok | vu au banc |
| Tout cocher une catégorie | Pâtisserie de fête | « 4 sur 11 » | ok | vu au banc |
| Ouvrir une catégorie, cocher | Traiteur | « 5 sur 11 » | ok | vu au banc |
| Recherche | « quiche » ; « zzz » | 1 produit dans sa catégorie ; « Aucun produit ne répond à « zzz ». » | ok | vu au banc |
| Langues | FR + NL | « 2 feuilles A4 », sélecteur d'aperçu FR / NL | ok | vu au banc |
| Aperçu NL | clic | aperçu demandé avec `lang=nl` | ok | vu au banc |
| Jours de retrait | « ＋ un jour » jusqu'au bout | 10 jours, le bouton disparaît | ok | vu au banc |
| Délai, dates limites | « abc », date sans dernier jour | deux messages, 0 écriture | ok | vu au banc |
| Frais de livraison | « 12abc » | accepté, `feeCents: 1200` envoyé | bug | vu au banc, B17 |
| Acompte | 150 % | « Pas enregistré — depositPct : entre 0 et 100 » ; le bon (produits, langues) est pourtant écrit | bug | vu au banc, B18 |
| Enregistrer | valable | `PUT /order-form` puis `/order-conditions`, corps conformes ; « Enregistré. » | ok | vu au banc |
| Télécharger le PDF | sans changement | onglet ouvert sur la page d'impression `&bon=fr,nl`, message | ok | vu au banc |
| Imprimer, impression en panne | 503 du Marketing | l'onglet se ferme, le message d'avant reste (« Le bon s'ouvre… ») | bug | vu au banc, `captures/8-bon-panne-impression.png`, B3 |
| PDF après une modification, impression en panne | clic | bon enregistré, « Enregistré. » reste, aucune erreur | bug | vu au banc, B3 |
| Marketing lent | 26 s sur les produits | toute la page : « Le bon de commande n'a pas pu être lu — Le Marketing ne répond pas. » | bug | vu au banc, B4 |
| En ligne | ouvrir `vue=bon`, magasin 3 | 28 s, puis la même erreur pour toute la page ; `/bon` et `/conditions` lus en 1 s, `/bon/produits` 502 à 25,4 s | bug | vu en réel, B4 |
| Un seul bouton primaire | lire | « Télécharger le PDF » | ok | vu au banc |
| Composants | lire | `cm-btn`, `cm-seg`, `cm-sw`, graisse 600, ombre portée | design | code `bon.css:9`, `:21`, `:49`, D2 |

## 14. QR codes

`qrcodes.js`, `qrcodes.css`, `qr_magasin.php`.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Trois cartes | magasin 3 (réputation fictive) | Webshop, Google Maps, Avis Google (4,6 sur 5 · 128 avis), un QR SVG chacune | ok | vu au banc, `captures/8-qr.png` |
| Boutons primaires | compter | 3 « PNG avec légende » | design | vu au banc, D1 |
| PNG avec légende | Webshop, Avis | `qr-webshop-exempleville.png` 1200 × 1500, `qr-avis-…` 1200 × 1500 | ok | vu au banc |
| PNG QR seul | Webshop, Maps | 1024 × 1024 | ok | vu au banc |
| Logo de l'affichette | lire le PNG | « SUCRÉ - SALÉ - Á EMPORTER » (accent aigu) | design | vu au banc, D6 |
| Copier le lien | clic | « Lien copié », presse-papiers juste, revient après 2 s | ok | vu au banc |
| Copie refusée (page en http) | code | « Lien copié » même si `execCommand` échoue | bug | code `qrcodes.js:139`, B19 |
| Échec d'un PNG | code | le message reste après un PNG réussi | bug | code `qrcodes.js:126`, B20 |
| Magasin sans fiche Google | magasin 5 | Webshop seul ; « La fiche Google du magasin n'est pas raccordée (Marketing › Avis Google). » | ok | vu au banc |
| En ligne | `GET /dashboard/marketing/qr-codes` (2, 3, 4, 5) | 0,3 à 0,4 s ; magasin, webshop, maps, avis, note ; aucun secret | ok | vu en réel |
| Lien du webshop | `GET https://webshop.atelierby.be/?shop=3` | 200 ; que `?shop=` choisisse le magasin n'est pas vérifiable d'ici | pas testé | vu en réel |
| `shop` invalide | `?shop=x` | 400 « shop manquant » | ok | vu au banc (curl) |
| Calcul de la route | code | toute la réputation du réseau pour un magasin | amélioration | code `qr_magasin.php`, A3 |

## 15. Le relais du cockpit vers le Marketing

`catalogues_magasin.php` (`cmRoute`, `cmAppel`) et `dsRoute`, essayés au cockpit local devant le faux Marketing.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Champs en trop | corps avec des clés inconnues | retirées (listes `CM_CHAMPS_*`) | ok | vu au banc (curl) |
| Langue | `lang=de` | `fr` | ok | vu au banc (curl) |
| Quantité imprimée | « -5 » | 0 | ok | vu au banc (curl) |
| Point vu | `seen: "true"` | `false` (booléen strict) | ok | vu au banc (curl) |
| Magasin | `shop` abc, 0, absent | 422 | ok | vu au banc (curl) |
| Route inconnue | `/dashboard/catalogues/xyz` | 404 | ok | vu au banc (curl) |
| Marketing en panne HTML | 500 | 502 « Réponse illisible du Marketing (HTTP 500) » | ok | vu au banc (curl) |
| Jeton de service refusé | 401 | 502, message qui nomme la clé | ok | vu au banc (curl) |
| Marketing arrêté | connexion refusée | 502 « Le Marketing ne répond pas… » | ok | vu au banc (curl) |
| `mar_api_url` sans `/api` | lire | fonctionne | ok | vu au banc (curl) |
| Délai | lecture de 26 s | coupée à 25 s (`CURLOPT_TIMEOUT 25`) | bug | code `catalogues_magasin.php:148`, B4 |

## 16. Offres › Newsletter (route du dashboard)

`offres_newsletter.php` ; l'écran est celui de Vendre › Offres (autre part), la route seule est essayée au cockpit local.

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Lecture | `GET ?shop=3` | « magasin inconnu de la newsletter » (base de test sans magasin 3) | ok | vu au banc (curl) |
| Base des candidats | `POST /campagnes` segment `crm-hot` | 403 « Cette base est celle du réseau. » | ok | vu au banc (curl) |
| Rôle marque glissé | `role: "brand"` dans le corps | 422 « Le magasin est attendu (role). » | ok | vu au banc (curl) |
| Rôle forcé | `?role=3` et `role: "brand"` dans le corps | le module voit le magasin 3 | ok | vu au banc (curl) |
| Expéditeur d'un autre magasin | `PUT /magasins/4` depuis le 3 | 403 | ok | vu au banc (curl) |
| Campagne de la marque | `DELETE /campagnes/1?role=3` | 403 « Cette campagne n'est pas la vôtre. » | ok | vu au banc (curl) |

## 17. Téléphone 390 × 844

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Mon marketing, Réseaux sociaux, Fidélité, Mon catalogue, Bon de commande, QR codes | ouvrir chaque vue | retombent sur Le jour (seules Produits, Boutique et Redevances sont ouvertes au téléphone, décision du 04/12) | ok | vu au banc, vu en réel, code `dashboard.js:8888` |
| Boutique en ligne | ouvrir | lecture seule, pas de débordement | ok | vu au banc |

## Bugs

### B1 · Le retour de Stripe mène à une page absente — majeur
- Où : `p/src/boutique_tfb.php:389` (`btqRetour`), repris par `p/src/reglages_tfb.php:292` (`rglRetour`, abonnement).
- Reproduire : Boutique en ligne › Paiements, cocher la confirmation, « Poursuivre la configuration » ; lire le `POST` reçu.
- Constaté : `return_url` et `refresh_url` valent `http://<hôte>/dashboard/?shop=3&vue=boutique&bo=paiements&stripe=retour` ; le cockpit est servi sous `/consulant_bo` (`shared/bin/deploy.sh`, `ALIAS_PATH`). En ligne, `GET http://185.180.206.46/dashboard/?…` → 404 et `/consulant_bo/dashboard/?…` → 200. Le franchisé qui finit sa configuration, ou dont le lien a expiré (`refresh_url`), arrive sur une erreur 404, et le statut n'est pas relu (vu au banc, vu en réel).
- Attendu : le retour sur l'onglet Paiements du magasin, statut relu.
- Correction proposée : composer l'adresse depuis l'adresse publique du cockpit (`accesCockpit()` / `cockpitUrl`, `shared/src/acces.php`), ou ajouter le préfixe du script (`dirname` de `SCRIPT_NAME` jusqu'à `/api`) ; changer en même temps l'attente du banc (`boutique_sim.php` n'accepte que `/dashboard/?`) et ajouter le cas à `tests_boutique.php`.

### B2 · Assistant des campagnes : une date de début tapée au clavier devient l'an 0002 — majeur
- Où : `p/public/dashboard/campagnes.js:561`.
- Reproduire : Nouvelle campagne locale, clic dans « Date de début », taper `01022027`.
- Constaté : au premier chiffre de l'année, Chrome émet `change` (valeur `0002-02-01`) ; la ligne 561 redessine tout le module pour `h.starts_on`, le champ est remplacé, le focus part et les trois derniers chiffres se perdent. « Étape suivante » enregistre `starts_on: "0002-02-01"` (corps lu au banc). La date de fin, qui ne redessine pas, garde 2027 (vu au banc, `captures/8-campagnes-date-clavier.png`).
- Attendu : 01/02/2027.
- Correction proposée : ne pas redessiner sur `change` d'un champ en cours de saisie (redessiner au `blur`, ou ne mettre à jour que les parties qui dépendent de la date) ; refuser une année avant 2000 dans `validerTete`.

### B3 · Bon de commande : l'échec du PDF ou de l'impression est caché par le message d'avant — majeur
- Où : `p/public/dashboard/bon.js:224`.
- Reproduire : télécharger le PDF une fois (succès), puis l'impression en panne (le Marketing rend 503) : « Imprimer ». Ou : modifier le titre, puis « Télécharger le PDF » avec l'impression en panne.
- Constaté : l'onglet ouvert se referme ; le message reste « Le bon s'ouvre dans un nouvel onglet… » dans le premier cas, « Enregistré. » dans le second : le `catch` n'écrit l'erreur que si `!S.msg` (vu au banc, `captures/8-bon-panne-impression.png`).
- Attendu : « Le PDF n'a pas pu s'ouvrir — … ».
- Correction proposée : effacer `S.msg` au début de `pdf()` et, dans le `catch`, écrire l'erreur dès que `e.message !== 'invalide'` (en gardant « Enregistré. » en tête si l'enregistrement a réussi).

### B4 · Bon de commande : des lectures du Marketing proches du délai de 25 s, et toute la page tombe — majeur
- Où : `p/src/catalogues_magasin.php:148` (`CURLOPT_TIMEOUT => 25`), `p/public/dashboard/bon.js:74` (`Promise.all` de trois lectures).
- Reproduire : ouvrir Bon de commande quand une des trois lectures (`/bon`, `/conditions`, `/bon/produits`, lecture directe de TF Buddy depuis le 03/12) dépasse 25 s.
- Constaté : en ligne, `GET /dashboard/catalogues/bon/produits` a pris 22,0 s (magasin 5), 22,9 s et 25,4 s (magasin 3, la dernière en 502), quand `/bon` et `/conditions` répondent en 1 s ; la page Bon de commande du magasin 3 s'est ouverte sur « Le bon de commande n'a pas pu être lu — Le Marketing ne répond pas. » au bout de 28 s (vu en réel). Au banc, 26 s sur les produits suffisent à remplacer toute la page par ce message, le bon et les conditions pourtant lus (vu au banc).
- Attendu : le bon et ses conditions affichés, les produits relus à part avec leur propre message.
- Correction proposée : afficher dès que `/bon` et `/conditions` sont là, lire `/bon/produits` ensuite avec son message et son « Relire » ; porter le délai de ces lectures à 45 s (comme les écritures longues de TF Buddy, 60 s) ; demander au Marketing pourquoi la lecture prend plus de 20 s.

### B5 · Assistant : le premier clic après une adresse de photo est perdu — mineur
- Où : `p/public/dashboard/campagnes.js:561` (même cause que B2).
- Reproduire : étape Photos produits, taper une adresse dans « Adresse de la photo », cliquer « Étape suivante » (ou « Précédent »).
- Constaté : le `change` du champ, émis au `mousedown`, redessine le module ; le bouton cliqué n'existe plus, rien ne se passe. Le 2e clic marche (et affiche « doit commencer par https:// » pour `javascript:…`). Touche aussi les couleurs, `focal_point_y`, `image_fit`, `formats` (vu au banc).
- Attendu : un clic, un geste.
- Correction proposée : celle de B2.

### B6 · Assistant : « ‹ La fiche de la campagne » abandonne la saisie sans demander — mineur
- Où : `p/public/dashboard/campagnes.js:515`, `:517`.
- Reproduire : Modifier une campagne, changer le nom, cliquer « ‹ La fiche de la campagne ».
- Constaté : retour à la fiche, aucun message, le nom d'avant (vu au banc).
- Attendu : « Quitter sans enregistrer ? » (confirmation dans la page) ou « Enregistrer et quitter ».
- Correction proposée : une confirmation (§7.11) quand le brouillon diffère de la dernière écriture.

### B7 · Boutique : une saisie faite pendant la lecture est effacée, puis enregistrée avec l'ancienne valeur — mineur
- Où : `p/public/dashboard/boutique.js:505` (`rendre(); charger(false);` à chaque montage, sans garder la saisie en cours).
- Reproduire : ouvrir Réglages et taper aussitôt une plage d'exception, puis Enregistrer.
- Constaté : un rendu du dashboard (lectures de fond) remet la valeur lue ; « Enregistrer les exceptions » écrit l'ancienne plage et affiche « enregistré » (vu au banc).
- Attendu : la saisie gardée, ou les champs grisés tant que la lecture n'est pas finie.
- Correction proposée : appeler `garder()` avant ce rendu, comme les autres gestes.

### B8 · Boutique : le brouillon se perd quand la session du magasin expire à l'enregistrement — mineur
- Où : `p/public/dashboard/boutique.js:361`, `:433`.
- Reproduire : saisir une capacité et une réduction, laisser la session expirer, Enregistrer, se reconnecter.
- Constaté : `st.B = null` sur le refus puis sur la reconnexion : les champs sont relus de TF Buddy (vu au banc).
- Attendu : la saisie retrouvée après la reconnexion.
- Correction proposée : garder le brouillon (`st.B`) sur un refus du compte et le reprendre après `connecter`.

### B9 · « La livraison : enregistré », « Les exceptions par date : enregistré » — mineur
- Où : `p/src/boutique_tfb.php:508`.
- Constaté : `ucfirst($quoi) . ' : enregistré dans TF Buddy.'` pour un nom féminin ou pluriel (vu au banc).
- Correction proposée : « Enregistré dans TF Buddy : la livraison. », ou l'accord par bloc.

### B10 · Le code brut de Stripe à l'écran — mineur
- Où : `p/src/boutique_tfb.php:370-371` (repli sur le texte brut quand la raison n'est pas dans `BTQ_STRIPE_RAISONS`, ligne 43).
- Constaté : « Que faire ensuite : stripe_requirements_due. » (vu au banc, `captures/8-boutique-paiements-reprise.png`).
- Correction proposée : ajouter `stripe_requirements_due` à la table, et un repli neutre (« Stripe demande une action : poursuivez la configuration ») au lieu du code.

### B11 · E-mail de test : une issue incertaine est dite « n'est pas parti » — mineur
- Où : `p/src/boutique_tfb.php:598`.
- Constaté : sans réponse de TF Buddy, `btqEchec` rend « issue incertaine, relisez avant de recommencer » ; la ligne 598 le remplace par « n'est pas parti : vérifiez le serveur, le port… » (code).
- Correction proposée : ne remplacer le message que si `empty($x['refus']) && empty($x['incertain'])`.

### B12 · Analyse des ventes : toute panne de TF Buddy est dite « connectez le compte » — mineur
- Où : `p/src/campagnes_tfb.php:561-562`.
- Constaté : `cpgBuilder` rend `null` pour toute erreur ; l'analyse répond alors 403 « connectez-le (téléphone, PIN, code SMS) ». L'enregistrement (ligne 532) relit le builder pour donner la vraie erreur ; pas l'analyse (code).
- Correction proposée : la même relecture qu'à la ligne 533.

### B13 · Photo : une relecture ratée est dite « ne se modifie pas d'ici » — mineur
- Où : `p/src/campagnes_tfb.php:582-583`.
- Constaté : si `GET` de la campagne échoue (délai, 5xx), `$c` vaut `null` et la réponse est 403 « Cette campagne ne se modifie pas d'ici. » (code).
- Correction proposée : `btqEchec($r, 'la campagne')` quand `!btqOk($r)`.

### B14 · « À venir », « Expiré » comptés en date UTC — mineur
- Où : `p/public/dashboard/boutique.js:150`, `:295`, `p/public/dashboard/campagnes.js:480`.
- Constaté : `new Date().toISOString().slice(0, 10)` : entre minuit et 1 h (2 h l'été) à Bruxelles, c'est encore la veille ; une exception du jour reste « à venir » pour la veille, un support finit un jour trop tard (code).
- Correction proposée : la date locale (`toLocaleDateString('sv-SE')` ou la date du dashboard, `S.date`).

### B15 · « 1 magasins désignés, dont le vôtre » — mineur
- Où : `p/public/dashboard/marketing.js:286`.
- Correction proposée : « seulement votre magasin » pour 1, le pluriel au-delà (code).

### B16 · « Le mot de passe part chiffré » sur un cockpit en http — mineur
- Où : `p/public/dashboard/boutique.js:218`.
- Constaté : le cockpit en ligne est servi en http (`http://185.180.206.46/consulant_bo/`) : le mot de passe SMTP passe en clair du navigateur au cockpit ; seul le trajet cockpit → TF Buddy est chiffré (code, vu en réel).
- Correction proposée : passer le cockpit en https (A1) ; d'ici là, « Le mot de passe est envoyé à TF Buddy ; il n'est ni gardé au cockpit ni réaffiché. »

### B17 · Bon de commande : des frais « 12abc » acceptés — mineur
- Où : `p/public/dashboard/bon.js:182` (`parseFloat`).
- Constaté : `feeCents: 1200` envoyé, « 12,00 » réaffiché (vu au banc).
- Correction proposée : `/^\d+([.,]\d{1,2})?$/` avant la conversion, comme le délai et l'acompte.

### B18 · Bon de commande : « Pas enregistré » alors que le bon l'est — mineur
- Où : `p/public/dashboard/bon.js:203` (deux `PUT` à la suite), `:182` (l'acompte n'est pas borné à 100 côté écran).
- Constaté : acompte 150 : `PUT /order-form` écrit (produits, langues), `PUT /order-conditions` refusé ; message « Pas enregistré — depositPct : entre 0 et 100 » (vu au banc).
- Correction proposée : contrôler 0–100 dans `corps()` (l'aperçu le fait déjà, ligne 150) ; dire « Bon enregistré, conditions refusées : … » quand seul le second échoue ; nommer le champ en français (« Acompte »).

### B19 · QR : « Lien copié » même quand la copie échoue — mineur
- Où : `p/public/dashboard/qrcodes.js:139`.
- Constaté : le cockpit est en http, donc `navigator.clipboard` est absent et `copierVieux` sert toujours ; la valeur rendue par `execCommand('copy')` n'est pas lue, `fait()` est appelé quoi qu'il arrive (code).
- Correction proposée : `if (document.execCommand('copy')) { fait(); } else { … le lien sélectionné, « Copiez-le : Ctrl+C » }`.

### B20 · QR : le message d'échec d'un PNG reste — mineur
- Où : `p/public/dashboard/qrcodes.js:126` (`st.err` posé, jamais remis à `null`).
- Correction proposée : `st.err = null` au début de `telecharger` (code).

### B21 · Réductions par jour : un pourcentage vide refusé, un minimum vide accepté — mineur
- Où : `p/src/boutique_tfb.php:237-238`.
- Constaté : vider la réduction d'un jour donne « Il faut une réduction de 0 à 100 % et un minimum de panier positif pour chaque jour. » ; un minimum vide vaut 0 (vu au banc).
- Correction proposée : un pourcentage vide vaut 0 (pas de réduction ce jour), comme le minimum.

## Design system

### D1 · Plusieurs boutons primaires sur un écran — §7.4
- Boutique en ligne › Réglages : 7 primaires (« Enregistrer le retrait », « …la livraison », « …les exceptions », « Ajouter la restriction », « …les réductions », « …le fuseau », « …la boîte ») (`boutique.js:88`, `captures/8-boutique-reglages.png`).
- QR codes : 3 « PNG avec légende » (`qrcodes.js:166`, `captures/8-qr.png`).
- Attendu : un primaire par écran ; les enregistrements de bloc en `.btn` secondaire, ou un seul « Enregistrer » pour les blocs modifiés.

### D2 · Bon de commande hors du système — §4.3, §5, §7.4, §7.6, §7.11
- `bon.css:9`, `:21` : graisse 600 (en-têtes de carte et de tableau) ; `bon.css:49` : ombre portée sur le cadre d'aperçu ; boutons, segments et interrupteurs propres (`cm-btn`, `cm-seg`, `cm-sw`, interrupteur ocre) au lieu de `.btn`, `.seg`, `.switch` (`captures/8-bon-panne-impression.png`).
- Attendu : 400 / 700, pas d'ombre, les composants du design system.

### D3 · Carte des QR à 14 px — §5
- `qrcodes.css:4` : `border-radius: 14px` ; une carte a 12 px.

### D4 · États en badges de couleur — §7.9 et règle de Sam (pas de badges)
- Mon catalogue : `cm-et` (Brouillon, Prêt, Imprimé, À regarder), fond teinté (`catalogue.css:49-52`, `:570`) ; Mon marketing : `mm-statut`, `mm-etat`, `mm-st` (`marketing.css:40`, `:43`, `:61`).
- Attendu : l'état par la couleur du texte ou un point de 8 px, comme les Campagnes et les Réseaux sociaux.

### D5 · Confirmations natives — §7.11
- Mon catalogue : `window.confirm` pour Supprimer, Adapter, Nouveau lien (`catalogue.js:378`, `:541`, `:576`) ; la Boutique fait la même chose dans la page (« Non / Oui »).

### D6 · Le logo des affichettes QR dit « Á EMPORTER » — charte
- `shared/public/assets/img/logo.png`, dessiné en tête du PNG « avec légende » (`qrcodes.js:73`, `:98`) : accent aigu sur le A ; le rail du dashboard écrit « À EMPORTER ». À vérifier avec la marque avant impression.

### D7 · Séparateurs de 3 px dans la fiche client — §7.10
- `dashboard.css:3040` : `.fd-k div { border-left: 3px solid … }` ; les chiffres clés se séparent d'un trait de 1 px (`--row-line`).

## Améliorations

### A1 · Le cockpit en https — effort moyen
- Pourquoi : le cookie `tfb_jeton_{shop}` (sans `Secure` en http), le jeton `X-TFB-Jeton`, le mot de passe SMTP et le retour de Stripe passent en clair ; `navigator.clipboard` est absent (B19).
- Quoi : un certificat sur l'hôte du cockpit, la redirection http → https, `Secure` sur le cookie.

### A2 · Ouvrir l'espace des réseaux sociaux par un POST — effort petit
- Pourquoi : `GET /dashboard/social/ouvrir` crée une session au Marketing (une écriture derrière un GET ; un préchargement ou un robot l'ouvre). La route est déjà dans `TROOPER_LIENS`.
- Quoi : `POST` côté cockpit et `reseaux.js`, GET refusé.

### A3 · QR codes : ne calculer que le magasin demandé — effort petit
- Pourquoi : `ep_dashboard_qr_codes` appelle `ep_reputation()`, la réputation de tout le réseau avec les 5 derniers avis par magasin, pour trois liens.
- Quoi : une lecture de la fiche du seul magasin (la mise en cache rend la route rapide en ligne, 0,3 s, mais le premier appel paie tout).

### A4 · Bon de commande : afficher par morceaux — effort moyen
- Pourquoi : B4 ; trois lectures liées, une seule erreur pour toute la page.
- Quoi : le bon et les conditions d'abord, les produits ensuite avec leur propre « Relire ».

### A5 · Prévenir avant de jeter une saisie — effort petit
- Pourquoi : « Relire » de la Boutique (`boutique.js:432`) et les retours de l'assistant (B6) effacent sans demander.
- Quoi : une confirmation dans la page quand le brouillon diffère.

### A6 · Dire qu'une campagne active change à chaque étape — effort petit
- Pourquoi : « Étape suivante » enregistre la campagne avec son statut d'origine (`campagnes.js:429`) : une campagne en cours change dans TF Buddy avant « Enregistrer » ; l'en-tête dit seulement « l'enregistrement n'envoie aucun message ».
- Quoi : « Campagne en cours : chaque étape s'enregistre aussitôt » sous le titre, ou des étapes en brouillon local jusqu'à la fin.

### A7 · Conflit de version : relire sans perdre la saisie — effort moyen
- Pourquoi : après le 409, chaque essai échoue tant qu'on reste ; il faut relire « dans un autre onglet ».
- Quoi : « Relire la version de TF Buddy » qui reprend la version et montre les champs qui diffèrent.

### A8 · Exceptions dans le passé — effort petit
- Pourquoi : une exception au 01/01/2025 s'enregistre sans remarque.
- Quoi : `min` du champ date à aujourd'hui, ou un avertissement.

### A9 · Nettoyer les règles mortes de `marketing.css` — effort petit
- Pourquoi : `marketing.css:29`, `:129` posent `border-left-color` sans bordure, restes des bandes de couleur retirées.
- Quoi : les supprimer.

## Pas testé

- Réseaux sociaux en ligne : `GET /dashboard/social/ouvrir` crée une session au Marketing (écriture) ; vu au banc seulement.
- Bon de commande en ligne : l'aperçu (`POST /bon/apercu`) et le lien d'impression (`POST /bon/impression`) sont des écritures, bloquées ; seules les lectures ont été faites.
- L'éditeur de Mon catalogue (étapes 2 à 5 : produits, mise en page, gammes, vérifications, impression, quantité imprimée, lien en ligne, médiathèque, bon intégré) : le faux Marketing ne le simule pas et le réel est en lecture seule. Le relais (`cmRoute`) et ses listes de champs sont essayés (section 15) et couverts par `tests_catalogues_magasin.php`.
- Stripe réel (création de compte, retour réel) : rien n'est connecté à Stripe.
- E-mail de test réel : aucun e-mail.
- Leads d'autres magasins dans la fiche d'une campagne du réseau, et le 404 de TF Buddy pour la campagne d'un autre magasin (`campagnes_tfb.php:328-330`, `:489-496`) : le comportement dépend du vrai TF Buddy ; à vérifier sur le serveur de test de TF Buddy.
- Fidélité › Cartes avec des cartes (aucune au magasin 3 en ligne) ; les écritures de profils (`wr_fidelite_profils_post`) ne sont pas dans le dashboard magasin.
- L'écran de la newsletter (Vendre › Offres) : hors de cette part ; la route seule est essayée.
- « À corriger » et les annexes de Mon marketing : aucune campagne en cours en ligne.

## Tests existants

| Commande | Résultat |
|---|---|
| `php p/bin/tests_campagnes.php` | 74 ok, 0 KO |
| `php p/bin/tests_boutique.php` | 122 ok, 0 KO |
| `php p/bin/tests_catalogues_magasin.php` | « Tout passe (36) » |
| `php p/bin/tests_qr_codes.php` | « 25 vérifications passées » |
| `php marketing/bin/tests_fidelite_cartes.php` | 26 ok, 0 KO |
| `php shared/bin/tests_noms_globaux.php` | 340 fichiers, 5 430 fonctions, aucune en double |
| `php shared/bin/test_chargement.php` | tous les points d'entrée se chargent |
| `node --check` sur `boutique.js`, `campagnes.js`, `bon.js`, `catalogue.js`, `qrcodes.js`, `reseaux.js`, `marketing.js` | sans erreur |

Aucun test ne couvre : l'adresse de retour de Stripe sous un préfixe (B1, le banc l'exige même sans préfixe), la saisie au clavier des dates de l'assistant (B2), le message du bon après un échec d'impression (B3).
