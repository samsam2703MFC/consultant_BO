# Reprise de Ventes, Commandes, Livraison, Caisse, barre du haut et résumé du jour (04/12/2026, audit A)

Le constat : `panel/docs/audit-reprise-2026-12-04/A-ventes-commandes.md` (bloquants 1 à 3, gênants 4 à 14, erreurs 1 à 10) et
les erreurs E3, E10 à E14 du `LISEZMOI.md` de l'audit. Lots 0 à 3 ; le confort (15 à 27) n'est pas repris.

Tout passe par l'API de TF Buddy (`tfb_appel.php`, `pclTf`, `achLire`), rien n'est gardé au cockpit. Chaque écriture
nouvelle exige le compte TF Buddy du magasin, et le bon (`btqBonMagasin`). Une écriture restée sans réponse est
« incertaine » : elle n'est jamais rejouée, l'écran le dit et relit.

## Captures

`avant-*.png` : le code du commit 8e1d31cc. `apres-*.png` : cette branche. Le vrai dashboard (site assemblé), magasin 3,
le compte du magasin connecté (jeton du banc). Les routes des modules repris vont au banc (TF Buddy simulé, données
FICTIVES) ; le reste est lu en production, en lecture seule (toute écriture hors banc est refusée par le script).
Script : `capturer.cjs` (en-tête : comment servir les deux états).

| Capture | Ce qu'elle montre |
|---|---|
| 1-barre-du-haut | les alertes licence et redevances, en texte, à gauche de Rechercher (gênant 11) |
| 2-tournee-tiroir | le tiroir d'une tournée : arrêts ↑ ↓ ×, « commandes » par bureau, « Ajouter un site existant… », « Optimiser l'ordre » (gênants 4 et 6) |
| 3-tournee-optimiser, 3b-… | l'ordre proposé par TF Buddy, puis appliqué (un seul `wizard`) |
| 4-tournee-creneaux | « Modifier » : deux créneaux le vendredi, « + créneau », « retirer » (bloquant 3, E10) |
| 5-site | un site existant : son client (recherche) et son bureau (gênant 9) |
| 6-commande-tournee-site | une commande : sa tournée et le site où la livrer (gênant 5) |
| 7-preparation-bureaux | Préparation › tournées : « liste » et « commandes » par bureau (gênant 6) |
| 8-operationnel-resume | Opérationnel, sous le P&L : sur place, à emporter, livraison ; le coût matière incomplet et pourquoi (gênants 13, 14) |
| 9-caisse-corrections | Caisse › Corrections : un n° de ticket se cherche dans TF Buddy, tous mois confondus (erreur 10) |

## Fait

- **E3, bloquant 2, erreur 1** (`preparation_tfb.php`) : modifier une commande garde la remise, la portion et le poids de
  chaque ligne (`item_discount_value`, total après remise, `product_portion_type`) ; une remise plus grande que la ligne
  est refusée.
- **E13, bloquant 1, erreur 8** (`caisse.php`, `caisse.js`) : une quantité rendue peut être décimale (pas de 0,001).
- **E10, bloquant 3, erreur 3** (`clients_panel.php` › `pclTourneeHoraires`, `livraison.php` › `livHorairesPlan`) :
  plusieurs créneaux par jour (six au plus), triés, refusés s'ils se chevauchent ; un créneau garde son numéro ; le
  maximum du jour est la somme des créneaux ; l'heure de retour de Commandes suit le dernier créneau.
- **E11, erreurs 2 et 4** : `cost_per_km` à 4 décimales ; les codes postaux découpés comme au panel (`/[,;\s]+/`, tout
  code qui porte un chiffre), inchangés s'ils ne sont pas modifiés.
- **E12, erreur 5** (assistant des tournées, `clients.js`) : « optimiser » décoché par défaut ; un aperçu optimisé dit
  l'ordre proposé (`stops[].client_index`) et « Appliquer cet ordre » réordonne la liste avant la création.
- **Erreur 6** : `tournee` et `itineraire` refusent (409, la page se relit) une tournée dont un arrêt ne se lit pas.
- **Erreur 7, gênant 10** : la raison d'une fermeture est obligatoire (écran et serveur).
- **E14, erreur 9, gênant 12** : « Marquer lue » envoie `id_notification` et `date_read`.
- **Erreur 10** : le n° de ticket des Corrections part à TF Buddy (`ticket_key`), sans borne de mois.
- **Gênant 4** : arrêts réordonnés, retirés, ajoutés à une position, ordre optimisé appliqué — `POST
  /dashboard/livraison/arrets {tournee, avant, ordre}` : un seul `wizard`, avec les arrêts lus juste avant (changés :
  409, relire) ; `itineraire` accepte `optimiser` et rend `avant` / `ordre`.
- **Gênant 5 (en partie)** : « Le site où la livrer » parmi les arrêts de la tournée choisie, avec leurs bureaux
  (`affecter` envoie `site`) ; par défaut, celui de son bureau (TF Buddy le choisit).
- **Gênant 6** : la fiche de production d'un bureau à son site (`…/offices/{o}/sites/{s}/production-sheet.pdf`), type
  `bureau-commandes` du document de Préparation, ouverte depuis Préparation et depuis le tiroir d'une tournée.
- **Gênants 7, 8** : filtres « Non payées » et « Inconnues » en Préparation ; produits à prix 0 dans l'éditeur.
- **Gênant 9** : le client d'un site (`id_client`) et le bureau d'un site existant qui n'en a pas ; vérifiés dans TF
  Buddy, compte du magasin seulement quand ils changent.
- **Gênant 11** : licence et redevances, un seul endroit discret en haut (texte, bordeaux à traiter, gris pour info),
  relues toutes les 30 minutes ; un clic mène à Réglages › Abonnement ou à la Trésorerie › Redevances. `GET
  /dashboard/barre/alertes` (sans le compte du magasin : rien, en silence).
- **Gênants 13 et 14** : `GET /dashboard/caisse/resume-jour` lit `hourly-distribution` (sur place, à emporter,
  livraison) et `daily-summary` (`cost_complete`, `cost_details` : lignes sans coût, produits et raisons, avec les mots
  du panel) ; une carte en texte sous le P&L de l'Opérationnel (`dashboard.js`, deux ajouts). Les raisons viennent de
  `daily-summary` (ce que lit le résumé du jour du panel), pas de `product-category-groups` cité par l'audit.

## Pas fait, et pourquoi

- **Gênant 5, la recherche et les bureaux candidats** (`eligible_site_ids`, `office_candidates`) : le choix parmi les
  arrêts de la tournée couvre le cas courant ; la recherche demande une lecture de plus par commande ouverte. *Fait au lot 4.*
- **L'assistant « Nouvelle tournée » à plusieurs créneaux par jour** : le serveur les accepte, l'écran de l'assistant
  (partagé avec l'agent Clients) en saisit un par jour ; le second s'ajoute ensuite par « Modifier ». *Fait au lot 4.*
- **Le libellé des portions** dans les raisons du coût (`ONE_HALF`…) : montré tel que TF Buddy le donne. *Fait au lot 4.*
- Le confort (15 à 27) : hors des lots demandés. *Lot 4, plus bas.*

## Banc

`docs/maquettes/clients-panel/banc/` : `livraison_sim.php` (deux créneaux le vendredi, `client_index` de l'aperçu
optimisé, `id_client` d'un site), `preparation_sim.php` (la fiche `production-sheet.pdf` d'un bureau),
`rapports_sim.php` (`daily-summary` avec un coût incomplet deux jours sur trois, `hourly-distribution`). Les alertes
lisent `reglages_sim.php` (licence `past_due`) et `redevances_sim.php` (factures en retard), tels quels.

## Lot 4 (04/12/2026) : le confort 15 à 27 et la fin du gênant 5

Captures `lot4-avant-NN-*.png` (le code du 04/12 avant le lot, 0195dc5f8) et `lot4-apres-NN-*.png`, prises au banc par
`capturer-lot4.cjs` (`node capturer-lot4.cjs apres|avant <port du site> <port du banc>` ; les appels du dashboard vont
au banc, le reste en lecture seule). Pas de `lot4-avant-02` : avant le lot, le banc n'avait pas d'unité offerte.

| N° | Capture | Ce qui change |
|---|---|---|
| 01 | barre du haut | la première notification urgente en texte, à côté de la licence et des redevances (27) |
| 02 | Caisse › Corriger | « dont offertes … sur N » : une unité offerte rend 0 €, les payées d'abord (`return_allocation`, 15) ; quantité décimale |
| 03 | Corrections | du / au, « ventes de la période » ou « faites dans la période », remboursé en, faite par ; le détail : TVA, HT, arrondi, remise, qui l'a faite, le produit, qui l'a annulée et pourquoi (16, 17) |
| 04 | Contrôle | filtres statut, type, vendeuse, score ; colonne Score ; « Même paiement » ; Ignorer ; fenêtre jusqu'à 60 min (18) |
| 05 | Tickets | Entreprises / Particuliers séparés ; 40 clients dans « rattacher » (19) |
| 06 | Préparation › détail | adresse, payeur (e-mail, adresse), source, n° de ticket, TVA et poids des lignes, totaux (net, TVA, remise, bon d'achat) ; « Reçu » d'une commande payée (21, 22) |
| 07 | Préparation › heure limite | le fuseau horaire (23) |
| 08 | Commandes › fenêtre | « Ses bureaux possibles » (`office_candidates`) et, au-delà de six arrêts, la recherche d'un site ou d'un bureau (gênant 5) |
| 09 | Clients des bureaux | tournée, département, « ce qui manque » avec ses nombres, dans la barre existante (25) |
| 10 | Clients des bureaux › fiche | « Vérifier la TVA (VIES) » sous la TVA, remplit les champs vides ; un compte B2B demande raison sociale et TVA (25) |
| 11 | Tournée › Modifier | les codes postaux proposés pendant la frappe (24) |
| 12 | Nouvelle tournée › étape 2 | « + un » : jusqu'à six créneaux par jour, les chevauchements refusés avant l'envoi (gênant 5) |
| 13 | Opérationnel › résumé du jour | « Ventes : Julie 07:02 → 11:48 · … » (1re et dernière vente, 26) ; portions en clair (1/2, 3/4) |

**Pas fait, et pourquoi.** 20 (plage de dates de la Préparation) : la Liste de Commandes a déjà semaine et mois, un
second sélecteur ferait doublon. 24, la carte et la frise : la carte demande des tuiles OpenStreetMap ou la clé Google
de TF Buddy, que le cockpit n'a pas ; la frise ne dit rien de plus que départ et créneau. 25, la facturation entreprise
en un geste et VIES en masse : un bouton de plus pour un cas rare ; VIES se vérifie par personne. 26, la fenêtre
« heure », les produits par ticket, les équivalents et le lien des coûts : déjà dans la carte Équipe, l'Analyse et le
P&L de l'Opérationnel.

Banc : `caisse_sim.php` (unité offerte, `return_allocation`, filtres des corrections, auteur, disposition, annulation),
`preparation_sim.php` (payeur, adresse, ticket, totaux), `livraison_sim.php` (une commande à deux bureaux possibles),
`rapports_sim.php` (`statistics/sales/employees/{date}`).
