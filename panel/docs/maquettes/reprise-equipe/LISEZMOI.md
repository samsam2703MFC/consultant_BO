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
