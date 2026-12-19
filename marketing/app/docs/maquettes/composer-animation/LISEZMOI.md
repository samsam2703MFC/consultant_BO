# Composer son animation, Mes animations

19/12/2026. Sam : « je dois pouvoir développer plus les possibilités d'animations, qu'est-ce que tu proposes ? », puis
« Oui code it » (sans maquette préalable). Ces images sont celles du code, sur le banc local (base `marketing_test`,
API Social derrière `../trooper-siege-tous-magasins/banc/router.php`, `npx vite --port 5173`).

- `carte.png` : la carte d'un post, Animation › « Composer… ». Une ligne par partie : le texte, la photo, le prix,
  l'ambiance, puis la durée. Dessous, le nom pour l'enregistrer dans « Mes animations ». `node carte.cjs` refait ce
  parcours : il compose, enregistre « Essai neige », puis la retire.
- `compositions.png` : cinq compositions, à 0,5 s, 1,2 s, 2 s, 3,5 s et aux 4/5 de la durée. Elles sont rendues dans
  Chromium par la même méthode que la régie (`document.getAnimations()`, `currentTime`). `node compositions.cjs`.

Le code : `api/social/src/anime.php` (`SOC_ANIME_COMPO`, `socAnimeCssCompo`, `socAnimeAmbiance`),
`api/social/src/assistantsiege.php` (`socCmSiegeAnimations`), `src/views/social/CarteSiege.tsx` (`Composer`).
