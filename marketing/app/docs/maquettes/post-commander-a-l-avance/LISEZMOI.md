# Halle : commander à l'avance sur le webshop, quatre posts

24/12/2026. Sam : « faire un post pour rappeler au client que nous vous invitons aux commandes webshop », puis quatre
stories en néerlandais du magasin de Halle (« Waarom vragen we om vooraf te bestellen? »), puis « faire 4 postes » : un
post Facebook (1080 × 1350) par story. Rien n'est déposé au calendrier ni publié : Sam valide d'abord, un par un.

| Post | Visuel et texte | Date proposée |
|---|---|---|
| 4. Ouvert le 25/12 et le 01/01 | `4-feestdagen` | jeudi 24/12, avant 22:00 |
| 1. Pourquoi commander à l'avance | `1-waarom` | samedi 26/12, 19:00 |
| 2. Chaque nuit, la production | `2-elke-nacht` | lundi 28/12, 19:00 |
| 3. Même 5 koffiekoeken comptent | `3-vijf-koffiekoeken` | mercredi 30/12, 19:00 |

19:00 : les posts de fin d'année prennent 11:00 et 17:00, et le client a encore trois heures avant 22:00.

Sam, 24/12/2026 : « changer le 4 ». Trois autres versions, au choix, avec le même texte (`textes/4-feestdagen.txt`) :
`4a-dates` (les dates en très grand), `4b-gateau` (un seul gâteau, fond Ruby), `4c-rayon` (« Niemand voor een leeg rek »).

Puis : « encore 2 autres, avec des produits type viennoiserie, baguette et pain, tu peux en faire 3 ». `4d-table` (tout ensemble, fond
Crème), `4e-dates` (les dates en grand, la baguette dessous), `4f-trio` (trois colonnes : Brood, Stokbrood, Koffiekoeken, fond Ruby).
Tous ces produits se commandent au webshop de Halle pour le 25/12 et le 01/01. `detourer.py` : la baguette et le pain farinés.

Puis : « style a et b mais je préfère un produit, max 2 par photo ». Style A, les dates : `4g-dates-koffiekoeken`,
`4h-dates-stokbrood`. Style B, un seul produit sur Ruby : `4i-brood`, `4j-chocoladekoek`.

- `visuels/` : dessinés par `rendre.php` avec les briques du moteur (`api/social/src/visuel_affiche.php`) ; `planche.jpg`
  les montre ensemble. Pas de noir dans les textes.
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
