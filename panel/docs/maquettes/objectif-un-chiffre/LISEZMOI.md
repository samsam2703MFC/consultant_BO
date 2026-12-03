# Un seul chiffre d'objectif du mois — point 6 de l'audit des doublons du 03/12/2026

**Statut : codé** (03/12/2026). Sam : « Maquettes puis code », « fais tout ». Audit : `panel/docs/audit-doublons-2026-12-03.md`.

## Le doublon

Trois objectifs côte à côte, sans lien entre eux :

- **Rapports › Objectifs** (module 7) : l'objectif de chiffre d'affaires du mois que le consultant ou le réseau fixe dans
  TF Buddy (trois seuils : atteint, moyen, faible) ;
- **l'« Objectif du jour »** (rail, Opérationnel, Semaine, Mois, frise) : le budget du mois du cockpit (`con_shop_month_perf`),
  réparti sur les jours selon leur profil ;
- **les cibles des coachs** (`coach_objectifs.php`) : food cost, personnel, clients scannés, menus, articles par ticket,
  panier — aucune ne porte sur le chiffre d'affaires du mois.

L'écran disait lui-même que l'Objectif du jour « n'est pas la cible de chiffre d'affaires de TF Buddy » : deux chiffres du
mois pour la même chose.

## Décision (la plus simple qui supprime le double emploi)

1. **L'objectif du mois de TF Buddy fait foi quand il existe** : le seuil « atteint » de la mesure chiffre d'affaires
   (`/panel/shops/{s}/targets/evaluation`, toujours avec le mois), rendu par `GET /dashboard/rapports/objectifs` dans `ca`
   (`rptObjectifCa` : montant, qui l'a fixé ; null sans mesure, sans seuil ou à zéro).
2. **L'Objectif du jour en dérive** : le même profil de jour que le budget (la part du jour dans son mois : `objectifPartJour`
   du Résultat du jour, `part` de chaque jour de la semaine et de la période, ajoutés au serveur et calculés même sans
   budget). Le dashboard refait chaque objectif de jour, mois par mois, là où il lit la ligne du magasin (`magasin()` →
   `otfLigne`) ; les totaux de la période (objectif, attendu, reste, écart, atteinte, clients manquants) suivent. Une
   réponse qui ne porte pas encore la part (avant la mise en ligne du serveur) se règle au prorata du budget du mois.
3. **Sinon le budget du cockpit** : un mois sans objectif dans TF Buddy, un mois à venir (TF Buddy ne l'évalue pas) ou le
   compte du magasin absent.
4. **La source dite en texte** : « objectif du mois de TF Buddy » ou « budget du cockpit » sous l'Objectif du jour du rail,
   dans le résumé du jour et dans celui du Mois (« CA théorique de l'étude » quand c'est lui).
5. **Rapports › Objectifs** dit en une phrase d'où viennent les autres chiffres ; le PDF des objectifs aussi.
6. **Les coachs** gardent leurs cibles : aucune ne porte sur le CA du mois, rien ne change (ni leurs calculs ni les primes).

Rappels de l'audit (module 7) : la route n'appelle jamais TF Buddy sans le mois (un mois illisible : 400, aucun appel ;
TF Buddy rendrait 500) ; les objectifs ne s'écrivent pas au dashboard (le `PUT` sans version reste hors du cockpit :
`PanelApi::ecrireCibles` n'est appelé nulle part).

## Captures

`capturer.cjs avant|apres` (avant : `dashboard.js` et `rapports.js` du commit 2b14d10 ; le Résultat lu en production, en
lecture seule ; les objectifs de TF Buddy sur le banc, `rapports_sim.php` : chiffre d'affaires du mois **FICTIF**, 66 000 €
pour « atteint »). Le budget du cockpit de décembre est de 80 000 € : l'Objectif du jour passe de 2 429 € à 2 004 €
(× 66 000 / 80 000), les jours de la semaine et du mois aussi.

| Capture | Ce qu'elle montre |
|---|---|
| `avant-1-operationnel` | l'Objectif du jour (budget du cockpit, 2 429 €), sans dire sa source |
| `avant-2-mois` | le mois face à « objectif 80 000 € (budget validé) » |
| `avant-3-rapports-objectifs` | Chiffre d'affaires ≥ 66 000 € dans TF Buddy, et la note « l'Objectif du jour est le budget du cockpit, pas cette cible » |
| `apres-1-operationnel` | l'Objectif du jour 2 004 €, « objectif du mois de TF Buddy » (rail, résumé), la frise et le duel suivent |
| `apres-2-mois` | « objectif 66 000 € (objectif du mois de TF Buddy) », les jours refaits |
| `apres-3-rapports-objectifs` | la phrase : le CA « atteint » est l'objectif du mois du dashboard ; sans lui, le budget ; les coachs à part |
| `apres-4-sans-compte` | sans le compte du magasin : le budget du cockpit, et la source le dit |

Tests : `php panel/bin/tests_rapports.php` (l'objectif du mois : seuil « atteint », sans mesure, sans seuil, à zéro, autre
mesure, arrondi ; un mois illisible sans appel).


## Annulé (03/12/2026)

Sam : « le budget du cockpit reste ». Le code de cette maquette est retiré (revert de e12e8b8) : l'Objectif du jour,
la semaine et le mois restent sur le budget du cockpit. Les captures « après » ne sont plus l'état du dashboard ; les
« avant » le sont de nouveau.
