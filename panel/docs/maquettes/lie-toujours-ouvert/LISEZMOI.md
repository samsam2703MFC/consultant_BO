# Tout ce qui est lié, toujours ouvert

Sam, 12/12/2026, sur la carte des Cannelloni (capture `avant-capture-sam.png`) : « always open i[t] ».

## Aujourd'hui

Sous la carte d'un produit (« Que mettent vos posts en avant ? »), « Tout ce qui est lié › » ouvre d'un clic ses
promotions, ses menus, la gamme et les campagnes, ses illustrations et ce que cela donne en posts ; un produit à la
fois, « Refermer ‹ » le ferme. Les illustrations se lisent au clic. La date de fin d'une promotion s'écrit sans
l'année : « au 5 décembre » pour une promotion qui finit le 5 décembre 2028.

## Proposé (`apres.png`, `maquette.html`)

1. Plus de bouton : sous chaque produit de la liste, ce qui lui est lié, toujours visible (la carte et son bloc dans
   un même cadre). Les illustrations de chaque produit se lisent à l'ouverture de la liste.
2. Une date d'une autre année que l'année en cours porte son année : « du 1 décembre au 5 décembre 2028 ».

Rien au serveur.

## Code (12/12/2026, Sam : « Coder et mettre en ligne »)

`panel/public/dashboard/dashboard.js` : `ipvPr` met la carte et son bloc (`ipvLie`) dans un même cadre (`.ipv-prl`),
sans bouton ; un produit montré deux fois (le chat et sa gamme) n'a le bloc que la première fois (`IPV.lieVus`). Les
illustrations de chaque produit montré se lisent à l'affichage, en file, trois à la fois, un seul redessin pour celles
qui finissent ensemble (`ipvIllusFile`, `ipvIllusSuite`). `ipvAn` : l'année sur une date qui n'est pas de l'année en
cours (`ipvLong`, `ipvCourt`). `dashboard.css` : `.ipv-prl`. Rien au serveur.

Gestes au banc : `MODE=code node panel/docs/maquettes/posts-tout-du-produit/capturer.cjs <banc> <rendus>` (tout est vert),
captures `posts-tout-du-produit/code-1-lie.png`, `code-2-choisie.png`.
