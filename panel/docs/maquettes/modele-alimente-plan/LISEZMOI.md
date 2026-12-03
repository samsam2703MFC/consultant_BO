# Le Modèle alimente le Plan — doublon 3 de l'audit (03/12/2026)

Décision de Sam : « Le Modèle alimente le Plan (Recommandé) ». Le Plan de production part du Modèle de la semaine de
TF Buddy ; la Clôture écrit aussi les Retours dans TF Buddy : une saisie, une règle.

**Avant** : deux moteurs de « ce qu'il faut produire » (le Modèle de TF Buddy, la prévision du cockpit), deux saisies de
fin de journée (Clôture, Retours), un obligatoire à 1 pièce dans TF Buddy et à 2 au cockpit.

**Après** :
- Avec le compte du magasin (l'application `/production` prend le jeton au dashboard), un produit du Modèle de la semaine
  est prévu à sa quantité du jour, répartie heure par heure comme il se vend (sinon comme sa catégorie), sans sécurité
  ni ajustement J−7 ; 0 le retire du jour ; « modèle N » sous son nom. Les autres gardent la moyenne des derniers mêmes
  jours. Les commandes s'ajoutent, le report de la veille se déduit, le step arrondit, comme avant.
- Sans ce compte, le plan le dit (« connectez-le ») et garde la prévision seule.
- La Clôture valide le rapprochement du jour de TF Buddy avec ses comptages (version lue, clé d'opération). Un produit à
  recompter, sans comptage, ou qui laisserait un stock négatif : rien n'est validé, la clôture le dit, et le rapprochement
  se valide dans Retours.
- Un obligatoire sans réglage : 1 pièce (`PF_MIN_OBLIG`).

| Avant | Après |
|---|---|
| `avant-1-plan.png` | `apres-1-plan.png` (le Modèle pour 9 produits, « modèle N ») · `apres-6-plan-sans-compte.png` |
| `avant-2-parametres.png` | `apres-2-parametres.png` |
| `avant-3-cloture.png` | `apres-3-cloture.png` · `apres-4-cloture-validee.png` · `apres-5-cloture-incomplete.png` |

Les captures lisent le plan et la clôture du magasin 3 en production, en lecture seule. Dans « après », les quantités du
Modèle et les réponses de la clôture sont **fictives** (ajoutées par `capturer.cjs`) et les totaux du plan ne sont pas
recalculés : la maquette montre l'écran. Le calcul est testé dans `php panel/bin/tests_production.php` (`pfAvecModele`,
`pfVersRetours`, `pfModele`).

    node panel/docs/maquettes/modele-alimente-plan/capturer.cjs avant|apres
