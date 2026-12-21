# Posts des fêtes 2026 — L'Atelier By Gosselies (Max & Sandra)

Préparés le 21/12/2026. Page Facebook de la boutique seule. Visuels carrés 1080 × 1080 (`post-*.png`, affichés en entier par Facebook) : logo « Gosselies by Max et Sandra » (Drive, `LA_gosselies_by_Max_et_Sandra_logo_RGB.png`) et illustrations au trait de la marque (`marketing/app/api/social/public/img/illus/`).
Les textes suivent la charte (`marketing/docs/charte-communication.md`) : vouvoiement, pas de lien ni de #, deux émojis au plus.

**Publication** : par le module Social du Marketing (calendrier du siège), avec la même API que le community manager de
Troop (`POST /integration/posts` puis `…/programmer`, `marketing/app/api/social/src/troop.php`). Script
`marketing/tools/posts_fetes_gosselies.php`, lancé par l'action « Marketing — posts des fêtes de Gosselies »
(`.github/workflows/posts-fetes-gosselies.yml`) quand `ordre.json` de ce dossier change : `essai` lit seulement les Pages,
`programmer` crée chaque post et le programme à sa date. Une fois programmés, les posts se modifient ou se suppriment
dans le calendrier Social jusqu'à leur heure.

| # | Publier | Visuel |
|---|---|---|
| 1-horaires | mardi 22/12/2026 à 10h00 | `post-1-horaires.png` |
| 2-rappel-24 | mercredi 23/12/2026 à 10h00 | `post-2-rappel-24.png` |
| 3-rappel-25 | jeudi 24/12/2026 à 8h00 | `post-3-rappel-25.png` |
| 4-rappel-31 | mercredi 30/12/2026 à 10h00 | `post-4-rappel-31.png` |
| 5-rappel-01 | jeudi 31/12/2026 à 8h00 | `post-5-rappel-01.png` |

## 1-horaires — mardi 22/12/2026 à 10h00

Visuel : `post-1-horaires.png` · 476 caractères

```text
Bonne nouvelle : nous sommes ouverts pendant les fêtes chez L'Atelier By Gosselies.

Jeudi 24 décembre : ouverts jusqu'à 16h00
Vendredi 25 décembre : ouverts jusqu'à 13h00
Jeudi 31 décembre : ouverts jusqu'à 16h00
Vendredi 1er janvier : ouverts jusqu'à 13h00

N'oubliez pas de commander : cougnous, bûches, gâteaux de l'an, et dès le 1er janvier les galettes des rois… Notre bon de commande des fêtes est disponible au comptoir.

Toute l'équipe vous souhaite de belles fêtes 🎄
```

## 2-rappel-24 — mercredi 23/12/2026 à 10h00

Visuel : `post-2-rappel-24.png` · 293 caractères

```text
Petit rappel : demain, jeudi 24 décembre, nous sommes ouverts jusqu'à 16h00.

Pensez à votre commande des fêtes : cougnous, bûches, gâteaux de l'an, et dès le 1er janvier les galettes des rois… Notre bon de commande des fêtes est disponible au comptoir.

À demain chez L'Atelier By Gosselies 🎄
```

## 3-rappel-25 — jeudi 24/12/2026 à 8h00

Visuel : `post-3-rappel-25.png` · 356 caractères

```text
Petit rappel : demain, jour de Noël, nous sommes ouverts jusqu'à 13h00. Aujourd'hui, nous sommes ouverts jusqu'à 16h00.

Pour le Nouvel An, pensez déjà à votre gâteau de l'an, et à votre galette des rois (dès le 1er janvier) : notre bon de commande des fêtes est disponible au comptoir.

Joyeux Noël de la part de toute l'équipe de L'Atelier By Gosselies 🎄
```

## 4-rappel-31 — mercredi 30/12/2026 à 10h00

Visuel : `post-4-rappel-31.png` · 245 caractères

```text
Petit rappel : demain, jeudi 31 décembre, nous sommes ouverts jusqu'à 16h00.

Gâteau de l'an, cougnou, et dès le 1er janvier la galette des rois… Notre bon de commande des fêtes est disponible au comptoir.

À demain chez L'Atelier By Gosselies ✨
```

## 5-rappel-01 — jeudi 31/12/2026 à 8h00

Visuel : `post-5-rappel-01.png` · 345 caractères

```text
Petit rappel : demain, 1er janvier, nous sommes ouverts jusqu'à 13h00. Aujourd'hui, nous sommes ouverts jusqu'à 16h00.

Dès demain, les galettes des rois vous attendent pour bien commencer l'année. Notre bon de commande des fêtes est toujours disponible au comptoir.

Toute l'équipe de L'Atelier By Gosselies vous souhaite une belle année 2027 ✨
```
