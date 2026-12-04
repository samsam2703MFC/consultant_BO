# Reprise de l'audit B — Clients, Bureaux, Offres, Analyse B2B (04/12/2026)

L'audit : `panel/docs/audit-reprise-2026-12-04/B-clients.md`. Les captures se prennent au banc (le vrai écran, le vrai
module serveur, TF Buddy simulé avec ses écritures, données fictives), compte du magasin connecté :

    BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8321 panel/docs/maquettes/clients-panel/banc/banc.php
    node panel/docs/maquettes/reprise-clients/capturer.cjs avant|apres 8321

`avant-*` : le code de départ ; `apres-*` : le code de la reprise. Un écran qui n'existait pas avant n'a que son `apres`.

| Écran | Avant | Après |
|---|---|---|
| Fiche d'une entreprise | `avant-b2b-fiche` : « Dernières commandes 0 » (E8), badge « à compléter » | `apres-b2b-fiche` : coordonnées, identifiant Peppol « à compléter » en bordeaux, lien « compléter la fiche », les 8 dernières commandes (n°, jour, ticket, montant, état), « Supprimer » |
| Données de base | `avant-b2b-donnees-base` : pas de conditions | `apres-b2b-donnees-base` : Peppol, différé, délai, remise (audit 1) ; `apres-b2b-peppol-refuse` : une forme fausse refusée |
| Entreprise incomplète | `avant-b2b-incomplete` | `apres-b2b-incomplete` : rue, numéro, code postal, ville, Peppol comptés |
| Profil commercial | `avant-b2b-profil` | `apres-b2b-profil` : un crédit sans limite refusé (audit 12) |
| Particulier | `avant-particulier-modifier`, `avant-particulier-entreprise` | `apres-particulier-modifier` : la remise (audit 2) ; `apres-particulier-entreprise` : Peppol, téléphone, e-mail, note |
| Analyse B2B | `avant-analyse` : « Factures 31 » sans montant, pas de « reste du chiffre » | `apres-analyse` : « Factures 31 · 4 181 € » (`inv_sum`), « Le reste du chiffre » (`total_sales`) |
| Fiche d'un bureau | `avant-bureau-haut`, `-catalogue-offres`, `-personnes`, `-documents` : catalogue « Complet » faux (E9), offres sans détail | `apres-bureau-*` : Modifier, Supprimer, Réglages, catalogue full/custom compté, offres avec leurs produits, sites modifier/retirer, départements, contacts, personnel, bons, affiche, cartes et leur historique, brochure |
| Fenêtres du bureau | — | `apres-bureau-modifier`, `-reglages`, `-catalogue-produits`, `-offre` (remise en € par pièce), `-site-modifier`, `-contact-ajouter`, `-cartes`, `-brochure`, `-supprimer`, `-catalogue-enregistre` (une écriture au banc, relue) |
| Vendre › Offres | `avant-offre-modifier` : remise en lecture seule, pas d'heure | `apres-offre-modifier` : la remise de chaque ligne (% ou € par pièce), l'heure de l'événement |

Ce que le navigateur reçoit : l'Analyse B2B, `kpi.factures.ca` (`inv_sum`) et `ca` (`total_sales`), absents avant ; la
fiche d'une entreprise, `commandes` lu dans `recent[]` (avant : `[]`). Sans effet visible : toute écriture nouvelle
(conditions, bureau, cartes) part avec le compte TF Buddy du magasin seul et le bon (avant : les trois comptes) ; sans
réponse, le navigateur reçoit `504 {incertain: true}` et l'écran ne propose que « Fermer et relire ».

## Lot 4 : le confort (04/12/2026)

Les points 16, 17, 19, 20, 22 (fidélité de la société) et 23 de l'audit B. Mêmes conditions (banc, compte du magasin) :

    BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8521 panel/docs/maquettes/clients-panel/banc/banc.php
    node panel/docs/maquettes/reprise-clients/capturer-lot4.cjs avant|apres 8521

| Écran | Avant | Après |
|---|---|---|
| Liste des entreprises | `lot4-avant-b2b-liste` : pas de tri, CA en quatre tranches, recherche nom/TVA/ville | `lot4-apres-b2b-liste` : colonnes triables, CA en six tranches (liste), commandes 1–5/6–10/11–19/20+, « inactive » selon la récurrence ; `lot4-apres-b2b-liste-recherche` : trié par CA, recherche « 71 24 » (téléphone), « réinitialiser » |
| Fiche d'une entreprise | `lot4-avant-b2b-fiche` | `lot4-apres-b2b-fiche` : bloc « Classement » (type B2B, secteur, centres d'intérêt, départements, note du profil) ; `lot4-apres-b2b-commande` : une commande ouverte sur place (retrait, commentaire, produits, total), le ticket mène à Caisse › Tickets |
| Profil commercial | `lot4-avant-b2b-profil` | `lot4-apres-b2b-profil` : le classement de TF Buddy, écrit avec le compte du magasin seul |
| Données de base | `lot4-avant-b2b-donnees-base` | `lot4-apres-b2b-donnees-base` : « Reprendre la société et l'adresse de VIES » remplit les champs ; rien ne part avant « Enregistrer » |
| Analyse B2B | `lot4-avant-analyse` : l'année suit le mois, pas de tendance | `lot4-apres-analyse` : tendance (droite sur les mois clos, sa pente en légende), année 2024/2025/2026 à part, seuil des transactions B2B ; `lot4-apres-analyse-annee` : 2025 |
| Vendre › Offres | `lot4-avant-offre-pdf` : PDF FR, NL, EN | `lot4-apres-offre-pdf` : et IT, PL |
| Fiche d'un bureau | `lot4-avant-bureau-reglages` | `lot4-apres-bureau-reglages` : la fidélité de la société (solde, derniers points) dans Réglages |

Ce que le navigateur reçoit en plus : dans la liste, `cherche` (e-mail, chiffres du téléphone), `notes`, `seuilInactif`,
`minCommandes` ; dans la fiche, `attributs` et `profil.notes`, et `transaction` sur chaque commande ; dans l'analyse,
`seuil`. Nouveau : `GET /dashboard/clients/commande`, l'action `attributs` de `POST /dashboard/clients/client`, `vies: 1`
sur `POST /dashboard/clients/tva`. Au banc, le tableau de bord B2B suit l'année demandée et une commande ouverte a le
montant de sa ligne.
