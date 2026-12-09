# Marketing › Mon marketing › la liste d'une saison : N à côté de N-1

Demande (09/12/2026, capture du calendrier, Saint-Nicolas ouvert à Corbais) : « rajouter la vente de cette année (cette
saison) et la différence avec N-1 ».

- `avant.png` : l'écran d'aujourd'hui (les chiffres de l'an dernier seuls).
- `apres.png` : proposé. Après chaque colonne N-1 (Qté, CA TTC, CA HT) vient sa colonne N ; sous le chiffre N, l'écart
  avec N-1 en montant et en %, vert s'il monte, bordeaux s'il baisse, « nouveau » en gris sans vente l'an dernier. Les
  marges restent celles de N-1 (titres « Marge réalisée N-1 », « Marge % N-1 »). Pas de badge.
- Les chiffres sont les vrais de Corbais (2), lus le 09/12/2026 dans TF Buddy (`product-category-groups`, lecture seule) :
  N du 15/11 au 06/12/2026, N-1 du 15/11 au 06/12/2025 ; CA HT = TTC ÷ 1,06.

Une saison en cours (Noël & Nouvel An aujourd'hui) : N va jusqu'à aujourd'hui, et l'écart se compare aux mêmes jours de
l'an dernier (une lecture N-1 de plus, jusqu'au même jour) ; les colonnes N-1 gardent toute la saison de l'an dernier.
L'en-tête le dit (« cette saison jusqu'au 9 déc., face aux mêmes jours de l'an dernier »). Une saison pas encore
commencée : « — » en N. Le repli d'aujourd'hui (sans vente N-1, les chiffres N à la place) disparaît : N a sa colonne.

Code prévu : `panel/public/dashboard/marketing.js` (`chargerVentes`, `listeSaison`) et `marketing.css` ; la route
`/dashboard/marketing/ventes-periode` ne change pas (deux ou trois lectures au lieu d'une).
Captures : `node panel/docs/maquettes/saison-n-et-n1/capturer.cjs`.

## Code (09/12/2026, Sam : « 1 non, 2 oui code-le et mets en ligne »)

Les marges restent celles de N-1 seulement (réponse 1 : non). `chargerVentes` lit N-1 (toute la saison), N (jusqu'à
aujourd'hui) et, pour une saison en cours, N-1 jusqu'au même jour (`plusJours`, `ecartJours`) ; `listeSaison` place
chaque colonne N après sa colonne N-1 et l'écart dessous (`.cal-ev`), en % seulement depuis le même jour (Sam : « laisse seulement les % pas les montants » ; le montant au survol), le tableau défile en largeur sur un petit écran
(`.cal-defil`). La route ne change pas : un onglet ouvert avant la mise en ligne garde l'ancien tableau jusqu'au
rechargement, sans erreur. Captures sur la fausse API du tournage (données fictives, horloge au 19/11/2026) :
`code-1-en-cours.png` (Automnale, en cours : l'écart aux mêmes jours), `code-2-pas-commencee.png` (Saint-Nicolas, « — »).
