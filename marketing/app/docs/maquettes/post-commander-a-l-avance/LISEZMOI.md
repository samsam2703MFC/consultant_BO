# Halle : commander à l'avance sur le webshop, cinq posts

24/12/2026. Sam : « faire un post pour rappeler au client que nous vous invitons aux commandes webshop », puis quatre
stories en néerlandais du magasin de Halle (« Waarom vragen we om vooraf te bestellen? »), puis « faire 4 postes » : un
post Facebook (1080 × 1350) par story. Rien n'est déposé au calendrier ni publié : Sam valide d'abord, un par un.

| Post | Visuel et texte | Date proposée |
|---|---|---|
| 4. Ouvert le 25/12 et le 01/01 | `4-feestdagen-mix` (texte `4-feestdagen`) | jeudi 24/12, avant 22:00 |
| 1. Pourquoi commander à l'avance | `1-waarom` | samedi 26/12, 19:00 |
| 2. Chaque nuit, la production | `2-elke-nacht` | lundi 28/12, 19:00 |
| 3. Même 5 koffiekoeken comptent | `3-vijf-koffiekoeken` | mercredi 30/12, 19:00 |
| 5. Ouvert le 01/01 | `5-nieuwjaar` | jeudi 31/12, 17:00 |

19:00 : les posts de fin d'année prennent 11:00 et 17:00, et le client a encore trois heures avant 22:00.

Le 4 a eu dix versions le 24/12/2026 (« changer le 4 », « je préfère un produit, max 2 par photo ») ; Sam a gardé « A1 et B2 ».
puis « mixed » : `4-feestdagen-mix` a les dates de A1, le fond et le grand produit de B2. A1 reste en réserve (`4-feestdagen`) ; B2,
sans le 25/12, devient le 5, pour le 1er janvier. Les versions écartées sont dans l'historique git.

- `visuels/` : dessinés par `rendre.php` avec les briques du moteur (`api/social/src/visuel_affiche.php`). Pas de noir
  dans les textes.
- `logos/` : le logo néerlandais de Halle, « ZOET - ZOUT - ALTIJD MEE » (Sam, 24/12/2026 : « utiliser le logo en néerlandais ») :
  `halle.png` sur fond clair, `halle-blanc.png` sur Ruby. Le filet et « Halle » en font partie : ne pas les écrire une seconde fois.
- `textes/` : les textes, prêts à coller. `photos/` : photos du webshop de Halle, détourées.

## Vérifié sur le webshop de Halle, le 24/12/2026 à 15:22

- Le 25/12 et le 01/01 sont ouverts à la commande (`availability/days`), avec toute la carte (230 et 235 produits).
- L'heure limite réglée est 17:45 (`availability/settings`, `collect_cutoff`), et non 22:00 la veille. À Corbais et
  Sombreffe, la même règle ferme le jour même : à Halle, un client pourrait donc encore commander le jour même.
- Le webshop s'ouvre en français, même sur un téléphone en néerlandais ; aucun paramètre de lien essayé ne change la langue.

Repris des stories de Halle sans autre source : la pousse de 2 h 30, la production planifiée chaque nuit, les fournées en plus
le week-end et les jours de fête, les 22 h.

## Les textes en français, pour relire

1. **Pourquoi vous demandons-nous de commander à l'avance ?** Parce que nous travaillons chaque jour avec des produits
   frais. Nos viennoiseries lèvent environ 2 h 30 en chambre de pousse. Si la demande est soudain forte le matin, nous ne
   pouvons pas en refaire rapidement. Le frais demande du temps et de la patience. Commandez donc à l'avance, elles seront
   prêtes pour vous.
2. **Chaque nuit, nous planifions notre production** sur la base d'une moyenne. Le week-end et les jours de fête, nous
   faisons toujours plus, parfois même plusieurs fois par jour. Mais aucun jour ne se ressemble. Avec votre commande, nous
   planifions mieux, et chacun trouve ce qu'il vient chercher. Vous pouvez commander en ligne.
3. **Oui, même une commande de 5 viennoiseries fait une vraie différence.** Nous savons bien que vous ne pouvez pas tout
   prévoir longtemps à l'avance. C'est pourquoi vous pouvez commander sur notre webshop jusqu'à 22 h la veille. De toute
   façon, nous travaillons la nuit !
4. **Merci de votre compréhension, de votre confiance et de toutes les commandes reçues chaque jour.** Nous sommes ouverts
   aussi le 25 décembre et le 1er janvier, et vous pouvez tout commander pour ces jours-là : sur le webshop, en magasin ou
   par téléphone. Partagez avec votre famille, vos amis, vos voisins et vos collègues : ensemble, faisons en sorte que
   personne ne trouve un rayon vide. À bientôt ! L'équipe de L'Atelier By Halle.
5. **Commencez la nouvelle année avec des viennoiseries fraîches.** Le 1er janvier, nous sommes ouverts, et vous pouvez tout
   commander pour ce jour-là. Sur le webshop, jusqu'à 22 h la veille ; en magasin ou par téléphone, c'est possible aussi.
   Merci de votre confiance, bonne fin d'année et à bientôt ! L'équipe de L'Atelier By Halle.
