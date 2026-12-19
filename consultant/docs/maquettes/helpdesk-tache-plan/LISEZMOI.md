# + Nouvelle tâche (helpdesk) : « Dans le plan d'action »

18/12/2026, Sam : « dans les tâches ajouter une case si c'est dans le plan d'actions (si oui mettre une date 7 - 14 - 30
- 60 - 90 jours) » ; l'écran : Franchisés › Demandes des franchisés › « + Nouvelle tâche ». Maquette seulement.

| Fichier | Ce qu'il montre |
|---|---|
| `avant.png` | la fiche d'aujourd'hui (date limite 2, 5, 10, 30, 90 jours) |
| `apres-1-non-coche.png` | la case « Dans le plan d'action », décochée : la fiche ne change pas |
| `apres-2-coche.png` | cochée : l'échéance 7, 14, 30, 60, 90 jours (14 par défaut) remplace la date limite, la date et la ligne du plan dessous |
| `planche.png` | les trois côte à côte |

## Ce que je recommande

- Cochée, **une seule échéance** sert la tâche du helpdesk et l'action du plan.
- Au serveur, `POST /helpdesk/taches` reçoit `plan: true` et crée aussi l'action (`con_visite_action`, sans visite,
  `client_id` `hdk-tache-<id>` pour ne jamais la créer deux fois, Pour franchisé ou franchiseur d'après « Pour », P1).
- Le fil du Plan d'action ne la montre qu'une fois (l'action, pas la tâche du bureau en plus).
- Pour un consultant, la case est grisée : le plan d'action est celui d'un magasin.

Régénérer : `node maquette.cjs && node planche.cjs` (dans ce dossier).

## Après réel (18/12/2026, « Coder les trois »)

Codé comme recommandé : la case « Dans le plan d'action » (`helpdesk-tpl.js`, `helpdesk-vals.js`), `plan: true` à
`POST /helpdesk/taches`, l'action créée par `hdkTacheAuPlan` (`consultant/src/helpdesk.php`, échéances `HDK_PLAN_DELAIS`
7, 14, 30, 60, 90, rendues par `GET /helpdesk/consultants` › `delaisPlan`). Le fil du Plan d'action la dit « tâche du
bureau » et ne montre pas la tâche du bureau une seconde fois (`plan_fil.php` › `tache`, `plan-fil.js` › `taches()`).
Une action qui ne s'écrit pas n'empêche pas la tâche : la réponse le dit (`avertissement`).
Gestes et capture : `node ../helpdesk-nouvelle-tache/capturer-code.cjs` (`code-4-plan.png`). Tests :
`php consultant/bin/tests_helpdesk_taches.php`, `php consultant/bin/tests_plan_fil.php`.
