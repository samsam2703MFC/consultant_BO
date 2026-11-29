# Bon de commande dans le rail — maquette

**Statut : validée le 29/11/2026, codée.** Sam : « oui avec le logo de la boutique, code QR vers son webshop
obligatoire », puis « produit from webshop » : les produits ne viennent pas d'un catalogue (le menu « À partir de » de
la maquette est retiré) mais de **tout le webshop de la boutique**, par catégorie (`panel/public/dashboard/bon.js`,
`bon.css` ; Marketing v1.26, `…/shops/{shopId}/order-form`). Le QR est obligatoire : sans l'adresse du webshop, le PDF
ne part pas. Le logo est celui de la charte de la boutique.

Demande du 29/11/2026 (Sam) : « pour le bon de commande, faire une entrée dans le rail, spécifique pour le franchisé :
il choisit lui-même une ou deux langues, quels produits, et toutes les données variables nécessaires (heure de
retrait…) », puis « fais une maquette en screenshot et on décide ».

| | |
|---|---|
| `avant.png` | aujourd'hui : le bon est caché dans **Mon catalogue › un catalogue › étape 5 › Ce que j'imprime › Le bon de commande** (vrai module, réponses simulées ; l'aperçu de droite, la page d'impression du Marketing, est remplacé par un cadre) |
| `apres.png` | proposition : une entrée **« Bon de commande »** dans le rail (Marketing, sous Mon catalogue), une page à elle (`apres.html`, statique) |
| `ensemble.png` | les deux côte à côte |

Produits et prix : Gosselies, lus dans TF Buddy le 29/11 ; jours et heures de retrait, délai, acompte : exemple.
Refaire : `node panel/docs/maquettes/bon-de-commande/capturer.js`.

## Ce que montre la proposition

- **Produits sur le bon** : à partir d'un catalogue (liste), chaque produit coché ou non, avec **mon prix** et la
  promotion telle que TF Buddy la donne ; par catégorie ; « 9 sur 11 · Tout cocher · Tout décocher ».
- **Langues** : FR · NL · FR + NL (deux feuilles).
- **Retrait et commande** — les données variables, en petit tableau : jours de retrait avec leurs heures (« ＋ un
  jour »), commander au plus tard (délai et date limite par jour), acompte, livraison, téléphone et e-mail pour
  commander (repris de la fiche de la boutique, modifiables), mention FR · NL.
- **À droite**, l'aperçu A4 du bon, à jour à chaque changement ; « Télécharger le PDF », « Imprimer ».

## Ce qui existe déjà et ce qui serait nouveau

- Déjà là (étape 5) : langues, délai minimum, dates limites des fêtes, acompte, retrait oui / non, livraison et rayon,
  mention ; le bon composé par le Marketing, prix et promotions relus dans TF Buddy à chaque PDF (29/11).
- Nouveau : l'entrée du rail et sa page ; **le choix des produits** (aujourd'hui : tous ceux du catalogue) ; **les jours
  et heures de retrait** (aujourd'hui : retrait oui / non) ; le téléphone et l'e-mail pour commander sur le bon. Ces trois
  derniers demandent au Marketing de les garder et de les imprimer (les conditions du bon et sa composition).
