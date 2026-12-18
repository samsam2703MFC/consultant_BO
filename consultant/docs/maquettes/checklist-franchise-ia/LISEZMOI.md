# La checklist entière au franchisé, « Corriger via IA » au consultant, la revue du contrôle qualité

Sam, 18/12/2026 : « du côté franchisé ils doivent aussi pouvoir voir l'entière checklist et tâches et les réponses
données ; côté consultant avec un bouton corriger via IA », puis « rajouter une revue des contrôles qualité 1 - 2 - 3 / 5 ».
MAQUETTE : rien du code n'est changé. Les vraies pages au banc, l'après posé par `maquette.cjs`.

| Fichier | Ce qu'il montre |
|---|---|
| `avant-franchise.png` | le rapport dans le Plan d'action : la checklist n'est qu'un compte (42 / 48) |
| `apres-1-franchise.png` | toute la checklist, module par module, la réponse de chaque point et le commentaire ; la revue du contrôle qualité |
| `avant-consultant.png` | l'étape 5 « Le rapport » : la carte « La checklist » ne liste que les écarts |
| `apres-2-consultant.png` | tous les points et leur réponse, « Corriger via IA », la revue du contrôle qualité (1 à 5 par produit) |
| `apres-3-ia.png` | après « Corriger via IA » : les propositions, une par une |
| `planche-franchise.png`, `planche-consultant.png` | côte à côte |

## Ce que je recommande

**Le franchisé** (Plan d'action › le rapport, et la page « Mon suivi », la même vue) :
- « La checklist · 42 / 48 conformes » sous les contrôles. Les filtres Tout, Écarts et Conformes.
- Les modules qui ont un écart sont ouverts ; les modules sans écart sont repliés (« Hygiène · 9 / 9 conformes › »).
- Chaque point montre sa réponse telle que donnée : Conforme ou Écart, « 9 °C », « Non ». Le commentaire du consultant
  est dessous. L'état se lit à la couleur du texte, sans badge.
- Jamais ce qui est interne : l'équipe en poste reste au siège, comme aujourd'hui.

**Le consultant** (étape 5, carte « La checklist ») :
- Tous les points avec leur réponse, et « le franchisé la lit en entier ».
- « Corriger via IA » relit les commentaires. L'IA corrige l'orthographe et la tournure (« vitrine a moitie vide a 16h »
  devient « La vitrine des viennoiseries était à moitié vide à 16 h. »). Elle signale aussi une réponse que son
  commentaire contredit (conforme, mais « le frigo 2 est sale »).
- Elle ne change ni une réponse ni une note. Chaque proposition attend « Accepter » ou « Garder le mien » ; « Tout
  accepter » est en haut. Rien ne part sans le clic.
- Claude par la clé `anthropic_api_key` (`erpCle`), siège et consultant seulement. Sans clé, le bouton le dit.

**La revue du contrôle qualité** (« 1 - 2 - 3 / 5 », compris ainsi : les 3 produits contrôlés pendant la visite, chacun
noté de 1 à 5 ; puis « il faut seulement la photo, le score et la note du contrôleur ») : pour chaque produit, rien d'autre
que sa photo (celle de la tablette d'autocontrôle), son score sur 5 et la note du contrôleur (« Pas de note du contrôleur. »
en gris quand il n'y en a pas). Ni nom de produit ni ligne d'explication.
- Au consultant : le score se choisit de 1 à 5 sous la photo, la note dessous.
- Au franchisé : la photo, la note, le score à droite (vert à 3 et plus, bordeaux en dessous). La moyenne est dans le
  titre ; la case « Contrôle qualité » dit « 3,7 / 5 » au lieu de « 2 produits conformes sur 3 ».

## À trancher

1. La checklist entière : avec les modules sans écart repliés (recommandé), ou tout ouvert ?
2. « Corriger via IA » : avec le signal des contradictions (recommandé), ou l'orthographe seule ?

Régénérer : `node maquette.cjs && node planche.cjs` (dans ce dossier).
