# Correctifs · part 1 · La journée (Opérationnel, Tâches, Commandes, Production)

05/12/2026 · part 1 · **20 faits** (7 bugs, 7 écarts de design dont D2 déjà fait, 6 améliorations), **0 pas fait**, **4 à décider** (A4, A5, A6, la ligne « à vérifier »).

Rapport d'audit : `../1-la-journee.md`. Tout essai au banc (TF Buddy simulé, données fictives) et dans la base de test
`cockpit_test_p1` ; captures en `deviceScaleFactor: 2`, avant sur le code d'origine, après sur le code corrigé.

| Point | État | Ce qui change | Fichiers | Preuve |
|---|---|---|---|---|
| B1 · double clic sur Enregistrer (majeur) | fait | Une affectation par geste : le second clic tombe sur la garde (`st.mo.busy`) ; le bouton est désactivé et dit « Enregistrement… » pendant l'envoi. | `panel/public/dashboard/commandes.js` | Banc, double clic : avant 2 `POST /dashboard/commandes/affecter` et 2 affectations gardées, après 1 et 1. `1-B1-placer-double-clic-avant.png` / `-apres.png` ; `tests_commandes` (B1). |
| B2 · Tâches au téléphone, bloc En retard (majeur) | fait | Sous 700 px, l'échéance et le retard passent sous le nom (deux lignes), sans `nowrap`. | `panel/public/dashboard/personnel.css` | 390 × 844 : largeur de la page 494 px → 390 px. `1-B2-taches-retard-telephone-avant.png` / `-apres.png` ; `tests_personnel` (B2). |
| B3 · Modifier, retrait passé | fait | Un retrait déplacé vers un moment passé est refusé comme à la création ; un retrait inchangé passe (une commande d'hier se corrige encore). `prpRetraitPasse()`. | `panel/src/preparation_tfb.php` | Extrait 1. `1-B3-retrait-passe-avant.png` / `-apres.png` ; `tests_preparation` (3 vérifications). |
| B4 · quantité de 5 chiffres | fait | « 9 999 pièces au plus » (ou « une quantité de 9 999 au plus ») au lieu de « un nombre entier de pièces ». | `panel/src/preparation_tfb.php` | Banc, 12000 : « Croissant : un nombre entier de pièces » → « Croissant : 9 999 pièces au plus ». `1-B4-quantite-avant.png` / `-apres.png` ; `tests_preparation`. |
| B5 · deux totaux pour la journée | fait | Le total de la Préparation dit à côté de lui ce qu'il laisse de côté : « 11 commandes · 717,40 € (sans 1 commande en attente de paiement) » ; la mention en fin de ligne disparaît. Le calcul ne change pas. | `panel/public/dashboard/preparation.js` | `1-B5-preparation-total-avant.png` / `-apres.png` ; `tests_preparation` (B5). |
| B6 · revue du soir, refus dit à la fin | fait | « Pas enregistrée : … » sous l'étape en cours dès le refus (l'étape « demain » le disait déjà). | `panel/public/dashboard/dashboard.js` (rvRendre) | Banc, PUT `/soir/revue` refusé (500 fictif) : rien → « Pas enregistrée : banc : la base ne répond pas (essai) » à l'étape 2 / 3. `1-B6-revue-erreur-avant.png` / `-apres.png` ; `tests_revue_soir`. |
| B7 · note du jour, magasin inconnu | fait | `POST /exploitation/note` : 404 « magasin inconnu » si `shop` n'est pas un nombre ou si `tmMagasinExiste()` (le contrôle des temps morts) dit non. | `panel/src/notes_jour.php` | Extrait 2. `tests_temps_morts` (3 vérifications). |
| D1 · étiquettes teintées | fait | Commandes : « Livraison sans tournée », « à placer », « Pas de commande ce mois », l'état des tournées et « 7 à venir » en couleur de texte (`.pco-warn`, `.pco-st-*` sans fond, sans `.chip` ni `.tag-warn`). `/production` : `.pf-tag` sans fond. | `commandes.js`, `commandes.css`, `panel/public/production/production.css` | `1-D1-commandes-liste-*`, `1-D1-commandes-semaine-*`, `1-A1-placer-sites-*`, `1-A3-tournees-sans-tournee-*`, `1-D1-production-etiquettes-*` ; `tests_commandes`, `tests_production` (D1). |
| D2 · bande sur le bord des tuiles | fait (déjà) | Rien à changer : la bande était déjà retirée dans la base de ce lot (commit 753b17b12, 04/12/2026). | — | `production.css` : « jamais de bande sur le bord d'une vignette ». |
| D3 · sélection en bordeaux plein | fait | Onglets et jours de `/production` : liseré bordeaux sur fond teinté (`rgba(141,29,44,.05)`), texte bordeaux. | `panel/public/production/production.css` | `1-D3-production-selection-avant.png` / `-apres.png` ; `tests_production` (D3). |
| D4 · graisse 600 | fait | Les 9 règles en 600 passent en 400. | `preparation.css`, `production-tfb.css` | `1-D4-preparation-detail-*`, `1-D4-production-modele-*` ; `tests_preparation` (D4). |
| D5 · émoji de la revue du soir | fait | « Bonsoir » (et le prénom s'il est connu), sans la main qui salue. | `dashboard.js` | `1-D5-revue-accueil-avant.png` / `-apres.png` ; `tests_revue_soir` (D5). |
| D6 · le bordeaux pour un retard, un manque | fait | Retard des tâches en `--stop` (rgb(141,29,44) → rgb(163,32,20)) ; « Coût matière incomplet » en `--prize-ink`. | `personnel.css`, `dashboard.js` | `1-D6-retard-taches-*`, `1-D6-cout-incomplet-*` ; `tests_personnel` (D6). |
| D7 · rangs du réseau en étiquettes pleines | fait | « 4e / 4 » en chiffres, sans fond : encre, vert pour le premier, `--stop` pour le dernier, gris pour « — » (bureau, téléphone et cadre de l'Opérationnel). | `panel/public/dashboard/dashboard.css` (176-179, 697-700, 4029-4033) | `1-D7-rangs-reseau-avant.png` / `-apres.png` (le gabarit de `rendBench`, valeurs fictives) ; `tests_personnel` (D7). |
| A1 · Placer, sites du client | fait | Dans « Le site où la livrer », les sites du client (ses arrêts du jour, ses bureaux possibles) en tête, sous « Ses bureaux », puis « Les autres arrêts » ; le numéro reste celui de l'arrêt. Ligne grise « Cette tournée ne passe par aucun bureau de ce client. » quand c'est le cas. | `commandes.js` | Banc, n° 120703, tournée Matin : la ligne grise ; tournée Midi : 3 sites sous « Ses bureaux », 1 sous « Les autres arrêts ». `1-A1-placer-sites-avant.png` / `-apres.png` ; `tests_commandes` (A1). |
| A2 · la recherche ne trouve pas un bureau | fait | La recherche de la Liste lit aussi le nom et le lieu du bureau de l'arrêt, ceux du client sur les tournées du jour et ses bureaux possibles. | `commandes.js` | Banc, lundi 07/12, « lunchroom » : aucune ligne → n° 120703. `1-A2-recherche-bureau-avant.png` / `-apres.png` ; `tests_commandes` (A2). |
| A3 · Tournées, colonne « Sans tournée » | fait | Une colonne « Sans tournée · N à placer » avant « Retrait au magasin », chaque commande avec Placer ; absente s'il n'y en a pas. | `commandes.js` | Banc, 05/12 : colonnes « Retrait au magasin » → « Sans tournée », « Retrait au magasin ». `1-A3-tournees-sans-tournee-avant.png` / `-apres.png` ; `tests_commandes` (A3). |
| A4 · P&L du jour au prorata | à décider | — | — | Voir plus bas. |
| A5 · `/production` sans magasin | à décider | — | — | Voir plus bas. |
| A6 · un seul CA sur l'Opérationnel | à décider | — | — | Voir plus bas. |
| A7 · heure limite inchangée | fait | Enregistrer sans changement (heure et fuseau, heure déjà réglée) ferme sans écrire dans TF Buddy ni au journal. | `preparation.js` | Extrait 3 ; `tests_preparation` (A7). |
| A8 · l'heure de Bruxelles | fait | Commandes, Préparation (aujourd'hui, l'heure, le retrait proposé), Production (onglet du dashboard et `/production`), le « à venir » des checklists et l'étape de la revue du soir : le jour et l'heure de Bruxelles (`Intl`, `Europe/Brussels`), plus ceux du poste. Hors de ce point : `AUJ` de `dashboard.js:71` (part 3, B6). | `commandes.js`, `preparation.js`, `production-tfb.js`, `production.js`, `dashboard.js` | Poste réglé sur Kiritimati (UTC+14, dimanche 01:51 quand Bruxelles est samedi 12:51), Nouvelle commande : retrait proposé 06/12 à 03:00 → 05/12 à 14:00. `1-A8-heure-bruxelles-avant.png` / `-apres.png` ; `tests_commandes`, `tests_preparation`, `tests_production`, `tests_personnel`, `tests_revue_soir` (A8). |
| A9 · Tâches, filtre « À venir » | fait | « À venir N » à la suite des filtres, s'il y a une checklist à venir. | `dashboard.js` | Banc : « Toutes 4 · Pas commencées 1 · En partie 1 · Faites 1 » → « … · À venir 1 » (le filtre montre « Nettoyage de fermeture »). `1-A9-taches-filtres-avant.png` / `-apres.png` ; `tests_personnel` (A9). |
| À vérifier · une commande du webshop payée en ligne devient « remise » à son heure | à décider | — | — | Voir plus bas. |

### Extraits (changements serveur et écritures)

1. **B3**, banc, commande n° 120507 (retrait 12:00), Modifier, retrait 08:00 ce jour, vers 12:50 :
   - avant : `POST /dashboard/preparation/modifier {"shop":"3","retrait":"2026-12-05 08:00","commentaire":"Sans sésame","id":120507}` → 200, « Commande n° 120507 enregistrée dans TF Buddy. » (le PATCH part au banc) ;
   - après : la même requête → 400 `{"error":"le retrait est déjà passé : choisissez un moment à venir"}` ; le banc ne reçoit rien (`patch: []`).
2. **B7**, `wr_note_jour()` sur `cockpit_test_p1` (magasin 3 fictif ajouté à `ceo_shop` le temps de l'essai, tout effacé ensuite) :
   - avant : `shop "999"` → 200 `{"ok":true,…}`, `shop "abc"` → 200 `{"ok":true,…}`, 2 lignes gardées ;
   - après : `shop "999"` → 404 `{"error":"magasin inconnu"}`, `shop "abc"` → 404 `{"error":"magasin inconnu"}`, 0 ligne ; `shop "3"` → 200.
   - Limite : `tmMagasinExiste()` laisse passer quand la base ne sait pas le dire (table `shops` absente : c'est le cas de la base de test telle quelle). Le refus de « abc » ne dépend pas de la base.
3. **A7**, banc, heure limite 16:00 (réglée), Enregistrer sans rien changer :
   - avant : `POST /dashboard/preparation/reglages {"shop":"3","heure":"16:00","fuseau":"Europe/Brussels","version":3}` (une écriture dans TF Buddy et une ligne au journal) ;
   - après : aucune requête ; le réglage du banc reste en version 3.

## À décider

- **A4 · P&L du jour au prorata de l'heure** : le choix de la méthode est à Sam (frais et personnel au prorata des heures
  écoulées, ou un résultat dit « provisoire »), et le P&L de l'Opérationnel est partagé avec les chiffres (part 3).
  Proposition : jusqu'à la fermeture, écrire « provisoire » à côté du résultat et ne retirer que les frais au prorata des heures d'ouverture écoulées.
- **A5 · `/production` sans magasin** : une session de magasin s'ouvre déjà sur son magasin (vu au banc : Gosselies,
  `garde.js` remet `?shop=3`) ; reste le siège, ouvert sur Halle par défaut. Le bon défaut est un choix (et un écran vide
  « choisissez un magasin » serait un nouvel état d'écran). Proposition : sans `?shop`, le dernier magasin choisi sur ce poste, sinon la liste à choisir, plus de « 4 » en dur.
- **A6 · un seul CA et un seul nombre de clients sur l'Opérationnel** : les trois chiffres viennent de trois lectures
  (ventes en direct, heure par heure, tickets du P&L) partagées avec d'autres pages ; en choisir une est un choix de source.
  Proposition : une seule lecture du CA du jour pour toutes les cartes de l'Opérationnel, et l'heure de lecture sous le chiffre.
- **À vérifier · webshop payé en ligne, « remise » à son heure** (`panel/src/commandes_etat.php:49`) : reproduit au banc
  (n° 120505, webshop, statut 1, payée, retrait 11:00, lue à 11:07 : « Encaissée · remise », sortie de « à préparer »).
  Le banc donne un `id_transaction` aux commandes du webshop payées en ligne ; je ne sais pas si le vrai TF Buddy le fait
  (les notes du dépôt se contredisent, le panel de TF Buddy ne lit que `id_order_status`). Pas de lecture en réel ici :
  la règle ne change pas sans cette preuve. Proposition : une lecture (GET) d'une vraie commande du webshop payée en ligne ;
  si elle porte `id_transaction`, exclure le paiement en ligne de la règle « ticket et heure passée → remise ».

## À dire à TF Buddy

- Une commande du webshop payée en ligne porte-t-elle un `id_transaction` dès le paiement, avant d'être remise ? Si oui,
  le cockpit a besoin d'un signe de la remise qui ne soit pas le ticket (voir « À vérifier »).

## Textes à mettre à jour

- `docs/DESIGN_SYSTEM.md` §7.9 décrit encore `.chip` et `.tag-warn` (étiquettes teintées) pour un état : la règle de Sam
  (l'état par la couleur du texte ou un point de 8 px) a été appliquée ici ; le §7.9 est à aligner.
- `docs/DESIGN_SYSTEM.md` (composants) : `.filter.is-on` est un aplat bordeaux, alors que le §2 dit « une sélection =
  liseré bordeaux sur fond teinté » ; D3 suit le §2. À trancher dans le texte.
- Vu en passant, hors des points de l'audit : les filtres des Tâches (`.tj-f.ko/.wa/.ok`, `dashboard.css:2728-2730`) sont
  encore des rectangles teintés.
