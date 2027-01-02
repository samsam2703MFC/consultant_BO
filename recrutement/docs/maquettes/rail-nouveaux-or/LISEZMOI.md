# Rail du Recrutement — « Nouveaux » en doré (02/01/2027)

Sam : « je ne vois pas les nouveaux en doré lorsqu'il y a des nouvelles candidatures ».

## Ce qui s'est passé

Le doré de « ✦ Nouveaux » (et le vert de « Questionnaires ») vivaient dans le **rail A**
(`.crm-nav-or` / `.crm-nav-vert`). Le **rail commun aux portails** du 17/12/2026 (`Rail.tsx` +
`rail.css`, copies identiques de celles du Marketing) a remplacé ce rail : ses entrées n'ont plus
qu'un seul jeu de couleurs (encre au repos, bordeaux pour l'écran ouvert), et les teintes n'ont pas
été reprises. Elles ne restent qu'**au téléphone**, dans la barre d'onglets du bas
(`.crm-ong-or` / `.crm-ong-vert`, `styles.css`) — d'où l'impression qu'elles ont disparu « sur
l'ordinateur seulement ».

## Ce qui est proposé

Trois façons de remettre le doré, **en CSS seul dans `styles.css`** : c'est la règle du dépôt pour
le rail commun (on ne touche ni à `Rail.tsx` ni à `rail.css`, vérifiés par
`php shared/bin/tests_portails.php`). Le doré ne s'allume que s'il y a des nouveaux : le compteur
n'est rendu qu'à partir de 1, et la règle s'accroche à lui (`:has(.sidebar__count)`).

| Fichier | Ce qu'il montre |
|---|---|
| `maquette.png` | la planche entière : avant + les trois options |
| `avant.png` | l'état d'aujourd'hui |
| `option-a.png` | texte, icône et chiffre en or (`#B0792A`) ; écran ouvert : fond or pâle |
| `option-b.png` | l'entrée entière sur fond or pâle (`#F6E7CE`), encre `#7A5207` |
| `option-c.png` | le chiffre seul dans un rectangle or de 6 px |

Chaque option est montrée deux fois : un autre écran ouvert (l'entrée au repos) et l'écran
« Nouveaux » ouvert — la capture de Sam était dans ce second cas.

## Ce qui a été retenu (02/01/2027)

Sam a choisi l'**option B**, et le **vert de « Questionnaires »** revient de la même façon (il avait
disparu en même temps). Codé dans `app/crm/web/src/styles.css`, sous le bloc qui ajuste le rail
commun : or `--prize-soft` / `--prize-ink` pour « Nouveaux », vert `--green` sur fond `rgba(63, 122,
82, .13)` pour « Questionnaires » ; fond plus soutenu au survol et quand l'écran est ouvert.

Rail.tsx ne pose pas d'identifiant sur ses entrées : la règle les désigne par leur place dans le
premier groupe (`.sidebar__group:first-child .sidebar__item:nth-of-type(2|3)`), et
`tests/railCrm.test.ts` tient cet ordre (« la teinte du rail s'accroche à la place de l'entrée »).

`verif.png` (`node verif.js`) montre le résultat rendu avec le vrai `styles.css`, sans style de
maquette : les quatre cas, dont « aucun nouveau, aucun questionnaire » — aucune teinte.

## Refaire les images

```bash
cd recrutement/docs/maquettes/rail-nouveaux-or
node generer.js   # apres.html, avec le vrai styles.css / rail.css et le jeu ICO de Rail.tsx
node captures.js  # les .png
```
