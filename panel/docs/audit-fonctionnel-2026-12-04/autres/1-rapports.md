# Part 1, Rapports et relevés : les points « Différent » et « Confort »

Compte rendu du 04/12/2026. Il couvre la section « À corriger » de `1-rapports-releves.md`, points 4 à 15, et la durée
de vie des heures gravées des statistiques (`svH`).

Les captures sont faites au banc (127.0.0.1:8431, `deviceScaleFactor: 1`, données fictives). Le simulateur
(`banc/rapports_sim.php`) a d'abord été aligné sur ce que TF Buddy rend vraiment, pour que les captures « avant »
montrent les défauts : codes `CASH` / `CARD`, pertes absentes, libellé polonais, résumé des factures reportées, refus
(401) des corrections faites plus tard sans le compte du magasin.

| Point | Titre | État | Où / pourquoi | Captures |
|---|---|---|---|---|
| 4 | Mois : lien vers les corrections du mois | **fait** | `rapports.js:225` (lien), `:465` (Caisse › Corrections, le mois entier). Même règle que le Jour : il n'apparaît que s'il y a des corrections. Vérifié au banc : il ouvre Corrections sur novembre. | `1-mois-lien-modes-avant/apres.png` |
| 4 bis | Mois : lien « ventes du mois corrigées plus tard » | **à décider** | Il faut que `caisse.js` accepte `selon: 'vente'` dans son intention (elle le remet à vide) : fichier hors de ma liste. Chaque correction faite plus tard s'ouvre déjà d'un clic. | — |
| 5 | Réseau : libellé en polonais | **fait** | `rapports_tfb.php:69` : « Articles par ticket » dans `RPT_MESURES`, placé après le panier (`:402`). | `1-reseau-avant/apres.png` |
| 5 bis | Réseau : `Accept-Language: fr` | **à décider** | `shared/src/panel_api.php:101`, hors de ma liste, et il change toutes les lectures de TF Buddy. | — |
| 6 | Réseau : articles par ticket arrondis à l'unité | **fait** | `rapports_tfb.php:69` (une décimale), `rapports.js:416-418` (`x.dec`). 4,6 / 4,4 / 5,2, écart + 0,2. | `1-reseau-avant/apres.png` |
| 7 | Factures reportées : des lignes comptées comme des factures | **fait** | `rapports_tfb.php:294, 306` (`rptReportsCompte`) : `invoices_count` et `transactions_count` de TF Buddy ; sans résumé, les numéros de facture distincts. `rapports.js:262`. Sur les vraies données (magasin 3, octobre, GET de l'audit) : 25 lignes, 19 factures. | `1-mois-reportees-avant/apres.png` |
| 8 | Documents composés : raison sociale au lieu du libellé | **pas fait** | L'en-tête vient de `doc_magasin.php`, tenu par un autre correcteur ; Objectifs passe par lui. L'export Analyse est dans `dashboard_analyse.php`, hors de ma liste. | — |
| 9 | Corrections faites plus tard : refus non dit | **fait** | `rapports_tfb.php:263-264, 318` (`rptPourquoi` : refus, session expirée, motif) ; `rapports.js:234` (`manque`). L'écran dit qui n'a pas accès et propose de connecter le compte du magasin. Même chose pour les factures reportées. | `1-mois-plus-tard-sans-compte-avant/apres.png` |
| 10 | Jour : lien vers Corrections seulement s'il y en a | **à décider** | Choix de produit : le montrer toujours, ou garder la règle. Le lien du Mois (point 4) suit la même règle. | — |
| 11 | Mode de remboursement en code brut | **fait** | `rapports_tfb.php:75` (`RPT_REMBOURSEMENTS`, codes du panel : 1 Espèces, 2 Carte, 15 Webshop), `:129, 182`. | `1-mois-lien-modes-avant/apres.png` |
| 12 | Efficacité : « pertes 0,0 % » sans pertes | **fait** | `rapports_tfb.php:490` : `null` si aucun mois n'a de montant de pertes ; le taux se calcule sur les seuls mois qui en ont. | `1-efficacite-pertes-avant/apres.png` |
| 13 | Réseau : « + 0 » compté moins bien | **fait** | `rapports_tfb.php:362, 381-387` (`rptEcartNul`, à la précision affichée) ; `rapports.js:414-416` : sans signe, en gris. Au banc, 6 mesures « moins bien » deviennent 4. | `1-reseau-avant/apres.png` |
| 14 | Date du jour du navigateur | **fait** | `rapports.js:49-50` (`AUJ`, `Europe/Brussels`). Pas de capture : rien ne change au banc, le navigateur y est déjà à l'heure de Bruxelles. | — |
| 15 | Jour et mois perdus au rechargement | **à décider** | `dashboard.js:363`, hors de ma liste. | — |
| svH | Heures gravées gardées pour toujours | **fait** | `stats_ventes.php:30, 457-465` : les heures suivent `ventesGardeValable` (définitives lues 7 jours après le jour, relues au plus toutes les heures avant, dix minutes pour un instantané du jour même). Les produits (`svP`) gardent leur règle. Côté serveur seul : pas de capture. | — |

## Remarques

- **Fichiers partagés.** Réseau, Efficacité et Objectifs sont dans `rapports_tfb.php` et `rapports.js`, pas à part.
  `RPT_MESURES` sert aussi à Objectifs : la nouvelle entrée ne change que le nom de cette mesure, si elle y paraît.
  `svGraveValide` est aussi appelé par `marketing/src/canaux_offres.php:543`, pour `p` seulement : inchangé.
- **Relevé sans heure.** Un `svH` sans `quand` reste tenu pour clos, comme avant. Les vrais relevés portent toujours
  l'heure ; seules les doublures de `marketing/bin/tests_canaux.php` n'en ont pas (38 ok après le changement).
- **Banc.** Le lien du point 4 ouvre Caisse › Corrections sur novembre, mais le simulateur de Caisse n'y a aucune
  correction : la liste est vide au banc.
- **Maquette.** `LISEZMOI.md` demande une maquette avant/après validée avant de coder les points Différent et Confort.
  Ici, le code suit la consigne de l'orchestrateur, avec des captures avant/après.

## Tests

- `php panel/bin/tests_rapports.php` : 123 ok, 0 KO.
- `php panel/bin/tests_stats_ventes.php` (nouveau) : 16 ok, 0 KO.
- `php marketing/bin/tests_canaux.php` : 38 ok. `tests_noms_globaux`, `test_chargement` : verts.
  `node --check rapports.js` : ok.

## Non vérifié

- Aucune nouvelle lecture sur les vraies données : le jeton n'a pas pu être lu. Ce qui est vérifié vient des GET
  gardés de l'audit.
- `summary.invoices_count` et `transactions_count` de TF Buddy n'ont pas été vus en direct (401 pendant l'audit) :
  le repli (factures distinctes) est vérifié, la lecture du résumé ne l'est qu'au banc.
- L'accès du compte du magasin aux corrections faites plus tard.
