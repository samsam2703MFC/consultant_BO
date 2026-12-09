# Maquette « Trooper : 3 promotions au plus » (05/12/2026)

« Créer un post » › « Ses propositions », boutique de Halle. Validée le 05/12/2026 (Sam : « oui code-le avec 3 promotions
et mets en ligne ») et codée : `socTrChoisir` et le score des promotions dans `api/social/src/trooper.php`.

| Fichier | Ce qu'il montre |
|---|---|
| `1-avant.png` | L'écran en ligne le 05/12/2026 : Saint-Nicolas et 7 promotions. Les gammes Noël & Nouvel An, Gamme Hivernale et Épiphanie n'ont pas de place. |
| `2-apres.png` | Le choix proposé : 3 promotions, 4 gammes et la caisse de novembre. Le dépôt étant public, la carte de la caisse est masquée (`CAISSE=visible` pour la voir). |
| `planche.png` | Les deux, côte à côte. |
| `generer.cjs` | Les captures (site en ligne, lecture seule) et la planche. La réponse « après » (`APRES=`) n'est pas dans le dépôt : elle contient les ventes de la boutique. |

## La règle proposée

- Trooper garde 8 propositions, dont **3 promotions au plus**. Si les autres sources (gammes, opérations, caisse) ne
  remplissent pas les places restantes, les promotions suivantes les reprennent : l'écran ne montre jamais moins d'idées.
- Les promotions gardées sont **celles qui finissent le plus tôt**. Une promotion qui finit dans 10 jours ou moins monte
  comme une gamme qui finit (score 100 − jours restants). Aujourd'hui, l'ordre suit le numéro de la promotion, et deux
  promotions datées sont cachées à Halle : « Sint Niklaas » (finit le 06/12) et « Pré Commande Galette des Rois » (le 20/12).
- Les 9 autres promotions de Halle restent proposées dans « Moi-même », au choix d'un produit, comme aujourd'hui.
- La ligne « Promotions du réseau » de « Ce que Trooper a lu » ne change pas.

## Données

Réelles, lues le 05/12/2026 :
- Gammes et caisse : calculées par le code de Trooper (`socTrGammes`, `socTrCaisse`) sur TF Buddy, en lecture seule.
- Promotions : les 12 de Halle, lues sur le site en ligne, produit par produit (`GET /franchise/catalogue/offres`).
  Elles passent par `socTrPromotionsBoutique`, qui retrouve les 12 valables et les 2 écartées.
- La carte Saint-Nicolas est celle du site en ligne.

Avant de remplacer la réponse de `GET /franchise/trooper`, le même calcul a été vérifié sur la règle d'aujourd'hui :
il retrouve exactement les 8 propositions en ligne (g-9, pr-11, pr-13, pr-17, pr-19, pr-2, pr-23, pr-24).
