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
