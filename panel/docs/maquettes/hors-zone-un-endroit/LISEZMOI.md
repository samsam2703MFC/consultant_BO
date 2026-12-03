# Les demandes hors zone, un seul endroit — doublon 2 de l'audit du 03/12/2026

**Statut : codé** (03/12/2026). Sam : « Un seul endroit : Livraison (Recommandé) ». Audit : `panel/docs/audit-doublons-2026-12-03.md`.

## Le doublon

Chaque « Ma zone n'est pas dans la liste » des deux pages Livraison au bureau (atelierby.be, webshop) apparaissait deux fois :

- dans **Livraison › Bureaux › Demandes hors zone** : la copie du cockpit (`panel_bureau_dev`, source `hors_zone`), avec la page
  d'origine, la distance, « reçue / pas reçue » par TF Buddy, Renvoyer, Créer le bureau, la poubelle ;
- dans **Marketing › Boutique en ligne › Demandes de livraison** (module 9) : l'original de TF Buddy
  (`/panel/shops/{s}/webshop-delivery-interests`), avec la notification e-mail et le **statut de traitement** (Nouvelle,
  En analyse, Contacté, Clôturée).

Deux listes, deux états : une demande reprise en bureau restait « Nouvelle » dans TF Buddy ; une demande clôturée dans la
Boutique restait à traiter dans Livraison.

## Après

1. **Un endroit** : Livraison › Bureaux. L'onglet Demandes de livraison de la Boutique est retiré (deux onglets : Réglages,
   Paiements ; les routes `/dashboard/boutique/demandes` et `/demande` aussi).
2. **Une liste** : celle de TF Buddy, lue avec le compte du magasin (et le bon : un jeton d'un autre magasin ne lit rien).
   La copie du cockpit va à l'original de même e-mail et même code postal, le plus proche dans le temps
   (`bdvHorsZoneFusion`, `GET /dashboard/bureaux-dev/hors-zone`) ; elle n'apporte que ce que TF Buddy n'a pas : la page
   d'origine, la distance, « pas reçue par TF Buddy » (avec la raison, et Renvoyer), la reprise en bureau. Jamais la clé
   d'envoi ni les données brutes de la copie.
3. **Un statut** : celui de TF Buddy, changé sur la ligne (`POST /dashboard/bureaux-dev/hors-zone/statut` → `PATCH
   webshop-delivery-interests/{id}`), puis relu. « Créer le bureau » reprend la copie **et clôture l'original**. Une
   demande reprise dont l'original est encore ouvert garde son menu, pour le clôturer.
4. **Ouvertes, puis le reste** : la liste montre les demandes ouvertes (le nombre au titre) ; « voir les demandes
   clôturées ou reprises » montre les autres.
5. **La poubelle** n'efface qu'une copie dont TF Buddy n'a pas l'original (TF Buddy n'a pas de route pour effacer
   l'original : il se clôture).
6. **Sans compte du magasin** : les copies seules, comme avant, avec « le connecter » pour lire et régler le statut. TF
   Buddy en panne : les copies seules, la raison dite.

Sobre : pas de badge, la couleur du texte dit l'état (bordeaux : pas reçue, notification non envoyée ; ocre : Nouvelle,
notification en attente ; gris : clôturée, reprise).

## Captures

`capturer.cjs avant|apres` (avant : le site du commit b2c0f83, et son banc sur 8096 pour l'onglet retiré ; après : celui
d'aujourd'hui ; banc `banc.php` (copies) et `boutique_sim.php` (originaux), **sociétés et adresses fictives**) :

- `avant-1-livraison-bureaux` — les copies, « reçue / pas reçue », sans statut ;
- `avant-2-boutique-demandes` — les mêmes demandes, ailleurs, avec le statut ;
- `apres-1-livraison-bureaux` — une liste : l'original et la copie réunis, le statut de TF Buddy sur la ligne ;
- `apres-2-statut-change` — Fleurus passé « Contacté », écrit dans TF Buddy et relu ;
- `apres-3-cloturees` — avec les demandes clôturées ou reprises ;
- `apres-4-boutique-deux-onglets` — la Boutique en ligne : Réglages, Paiements ;
- `apres-5-sans-compte` — sans le compte du magasin : les copies, « le connecter ».

Tests : `php panel/bin/tests_bureaux_dev.php` (la réunion de l'original et de la copie) et `php panel/bin/tests_boutique.php`
(les routes : compte du magasin, autre magasin, sans compte, TF Buddy en panne ; l'onglet retiré).
