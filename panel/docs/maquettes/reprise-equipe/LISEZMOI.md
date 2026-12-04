# Reprise de l'audit E — Mon équipe et les concurrents (04/12/2026)

Rapport : `panel/docs/audit-reprise-2026-12-04/E-equipe-analyses.md`. Captures au banc, TF Buddy simulé
(`clients-panel/banc/personnel_sim.php`, `concurrents_sim.php` : personnes et commerces **fictifs**), le compte du
magasin connecté. `avant-*` : le code de 8e1d31cc, `apres-*` : cette branche. Script : `capturer.cjs` (`QUAND=avant|apres`).

Le but premier de Mon équipe reste les horaires : rien n'est ajouté à l'écran du planning, sauf « Noter ce service » sur
un service passé. Le reste vit dans la fiche et la liste qui existaient.

## Fait

| Réf. | Ce qui change | Captures |
|---|---|---|
| E bloquant 1 | « Corriger le téléphone » et « Réinitialiser le PIN » dans le bloc Accès de la fiche (`POST /dashboard/personnel/acces`, `PATCH /employees/{id}`) : le compte TF Buddy du magasin seul, et le bon (`btqBonMagasin`) ; le PIN ne fait que passer (ni gardé, ni journalisé, ni renvoyé ; le champ est vidé après lecture) ; un numéro déjà pris dit 409 ; sans réponse : « issue incertaine, relisez la fiche », pas de renvoi. | avant/apres-4, apres-5 à 7 |
| E gênant 2 | L'alerte « n personnes sans téléphone valide » (bordeaux, texte seul) sous les chiffres de Responsabilités, « Les voir » ouvre la liste filtrée ; « à corriger » dans la fiche. | avant/apres-1, apres-3 |
| E gênant 3 | La liste d'équipe complète : l'interrupteur Carte / Liste de Responsabilités (`GET /dashboard/personnel/liste`) — rôle, contrat, langue, taux, note moyenne, accès ; filtres actives, à corriger, sans PIN, désactivées, toutes ; tri par colonne ; une ligne ouvre la fiche. Ni téléphone, ni PIN, ni e-mail dans la réponse. | apres-2, apres-3 |
| E gênant 4 | Les notes : Modifier une note existante (même upsert, mot vide → `null` comme le panel) jusqu'à un an ; une nouvelle note reste limitée à 60 jours ; Supprimer, avec confirmation (`DELETE /dashboard/equipe/personne/evaluation` → `DELETE /evaluations/{id}`, le compte du magasin seul et le bon). | avant/apres-8, apres-9 à 11 |
| E gênant 5 | « Noter ce service » dans la fenêtre d'un service passé du planning : ouvre la fiche sur ses évaluations. | avant/apres-12, apres-13 |
| E gênant 6 | Les concurrents se gèrent là où le cockpit les montre (Vendre › Concurrence, module Benchmark de TF Buddy) : « Gérer les concurrents » (un tiroir : la liste Actifs / Inactifs / Tous, Modifier, Supprimer, les relevés d'un concurrent) et « corriger » sur chaque relevé de TF Buddy (corriger un prix, la promo, supprimer un prix ou le relevé). Routes `/dashboard/concurrents…`, compte du magasin seul et le bon ; un relevé d'un autre magasin : 403. | avant/apres-14, apres-16 à 20 |
| E gênant 7 | Le type d'un nouveau concurrent (« + Relevé terrain ») est l'un de ceux du panel : bakery, confectionery, market, other. | avant/apres-15 |
| Écart `phone_country` | Déduit du numéro (`+32` → BE, `+33` → FR…, sinon le pays choisi ; « Intl » pour un autre). Le menu suit la saisie. | apres-5 |

### Sans effet visible : ce que reçoit TF Buddy

- Fin de service à minuit : avant `"end_hour":"24:00:00"`, après `"end_hour":"23:59:59"` (comme le panel ; relu 24:00).
- Taux à 0 : avant `{"error":"taux horaire : un nombre entre 0 et 100 €/h"}` (0 refusé), après `PATCH /employees/{id}` `{"money_per_hour":0}` (le panel l'accepte).
- Téléphone saisi `+33 6 12 34 56 78` avec le pays BE : avant `"phone_country":"BE"`, après `"phone_country":"FR"`.
- Relevé terrain d'un nouvel artisan (consultant/src/benchmark.php) : avant `"type":"Artisan"`, après `"type":"bakery"` ; les anciens types se relisent (Artisan → bakery, GMS → market, Chaîne → other).
- Le PDF du planning : le commentaire du code dit enfin ce qu'il fait (le planning composé au cockpit, pas celui de TF Buddy).

## Pas fait, et pourquoi

- Les confort 8 à 17 de l'audit : hors du bloquant et des gênants demandés.
- Le PDF du planning de TF Buddy : le planning imprimé du cockpit montre ce que le franchisé règle ici (secteurs, temps morts) ; seul son commentaire est corrigé.
- Le compte des écritures de la fiche, des postes, du planning et de l'upsert des notes (`eqpEcrire` : cockpit, puis admin) : inchangé, comme demandé (il marche et sert l'assistant). Seules les écritures nouvelles (PIN, téléphone, suppression d'une note, concurrents) prennent le compte du magasin.
- Les types de l'import du siège (`benchmark_import`) et de l'import saisonnier : hors du magasin ; leurs anciens types se relisent.
- Une entrée « Concurrents » au rail : la page Concurrence existe, les concurrents s'y gèrent.

# Lot 4 — le confort de Mon équipe et des analyses (04/12/2026)

Les confort 8 à 17 du rapport E. Captures `lot4-avant-*` (le code de 0195dc5f) et `lot4-apres-*` (cette branche), au
banc (TF Buddy simulé : personnes, commerces, magasins et chiffres **fictifs** ; `rapports_sim.php` donne aussi le résumé
mensuel et la comparaison des magasins). Script : `lot4.cjs` (`QUAND=avant|apres`). Une capture `apres` sans `avant` :
l'écran n'existait pas.

Mon équipe reste l'écran des horaires : rien n'y est ajouté. Les postes et niveaux vont dans la fiche (onglet qui
existait), les comparaisons dans Rapports et dans le tiroir de Vendre › Concurrence.

## Fait

| Réf. | Ce qui change | Captures |
|---|---|---|
| 8, 9 | Fiche › Compétences et postes : le poste et son niveau (fonction + niveau) se lisent et se changent (`PUT /employees/{id}/positions {position_id, level_id}`, « Retirer » : `DELETE …/positions/{p}`), les postes du magasin seulement ; les compétences acquises et celles qui manquent pour le niveau, les exigences du niveau. Lu et écrit avec le compte du magasin seul, et le bon ; sans réponse : « issue incertaine, relisez ». Route `GET|POST /dashboard/equipe/personne/niveaux`. | avant/apres-1, apres-2, apres-3 |
| 10 | Le tiroir des concurrents filtre Actifs · À mettre à jour (actif, sans relevé depuis 90 jours) · Inactifs · Tous ; chaque relevé a sa date et sa note. « Nouveau relevé » recopie le dernier relevé prix par prix (le clonage du panel : sa route `clone-last` n'existe pas, le cockpit crée le relevé puis recopie ; une copie interrompue le dit et ne se rejoue pas). `POST /dashboard/concurrents/releve`. | avant/apres-5, apres-6, apres-7 |
| 11 | Un prix d'un relevé porte la qualité (0 à 10) et une note ; la promo ne peut pas dépasser le prix (ici et dans le relevé terrain, `consultant/src/benchmark.php`). | avant/apres-4, avant/apres-8 |
| 12 | Onglet « Prix comparés » du tiroir : le calcul de TF Buddy (moins cher, moyenne, plus cher, écart face au moins cher, promos), la période (30 jours, 90 jours, 12 mois, ou libre), filtres plus cher / moins cher / égal, au moins n prix, un produit ; un clic ouvre le détail par concurrent, les concurrents du magasin seulement. `GET /dashboard/concurrents/prix`. | apres-9, apres-10 |
| 13 | Rapports › Réseau : chaque mesure du mois choisi, mon magasin, la moyenne du réseau, le meilleur, mon rang, l'écart (en bordeaux quand c'est moins bien). Le classement nominatif de TF Buddy ne quitte jamais le cockpit : les autres magasins ne sont pas nommés. `GET /dashboard/rapports/reseau`. | apres-17 |
| 14 | Rapports › Efficacité : mois par mois, tickets (par jour), CA TTC et l'écart au mois d'avant, le même mois un an plus tôt et l'écart, B2B (clients), webshop retiré · livré, panier (articles), matière, personnel, pertes, résultat et marge nette de TF Buddy ; le total ; la valeur estimée du magasin (méthode du panel : CA annuel × marge nette × 4,5, et à 15 % de marge). Cette année · Ce trimestre · 12 mois (un raccourci égal à un autre n'est pas répété) ou du … au … (24 mois au plus). `GET /dashboard/rapports/efficacite`. | apres-15, apres-16 |
| 15 | Rapports › Jour : « Voir les corrections faites ce jour-là » ouvre Caisse › Corrections filtré sur ce jour (« ‹ tout décembre ») ; Mois : chaque correction faite plus tard est un lien vers elle, ouverte. | avant/apres-11, apres-12, avant/apres-13, apres-14 |
| 17 | Fait au lot 3 (IT, GB, International ; taux à 0). | — |

### Sans effet visible : ce que reçoit le navigateur, ce que lit TF Buddy

- `GET /dashboard/rapports/reseau` : avant 404 ; après les mesures sans `ranking` (TF Buddy y met le nom et le chiffre de chaque magasin du réseau) ; 422 de TF Buddy → « pas assez de données » (`insuffisant: true`).
- La fiche d'une personne lit `GET /employees/{id}` avec le compte du magasin d'abord (TF Buddy ne l'ouvre qu'au propriétaire du magasin), puis le cockpit pour ce qui manque.
- La valeur estimée laisse de côté un mois dont TF Buddy ne connaît pas le résultat (coût matière incomplet) ; le panel abandonne alors toute l'estimation.
- Le mois en cours n'est pas comparé (ni à l'an dernier ni au mois d'avant) : il est partiel.

## Pas fait, et pourquoi

- 14, la position face aux objectifs : c'est l'onglet Objectifs, à côté ; la répéter serait un doublon.
- 14, le graphique : le tableau dit déjà tout, mois par mois.
- 14, le seuil B2B (`b2b_min_transaction_value`) : un paramètre global de l'admin, illisible au magasin ; le B2B est celui que TF Buddy compte.
- 11, la catégorie (`my_category_id`) : le prix est déjà rattaché à un produit du magasin, qui porte sa catégorie.
- 10, un relevé vide : « Nouveau relevé » recopie toujours le dernier (comme le mode par défaut du panel) ; un concurrent sans relevé naît du « + Relevé terrain ».
- 16, « À surveiller » : retiré volontairement le 23/11, pas remis.
