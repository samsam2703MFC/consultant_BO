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

**La revue du contrôle qualité** (« 1 - 2 - 3 / 5 » ; « seulement la photo, le score et la note du contrôleur » ; puis « le
but n'est pas de changer la note des contrôles qualité, c'est demander au franchisé pourquoi ça a été fait comme ça, rajouter
une note (bouton corriger l'orthographe et mettre en forme via IA), valider, c'est tout ») : les 3 produits contrôlés.
- Au consultant : la photo et le score du contrôle (tablette d'autocontrôle) sont **lus, jamais changés**. Dessous, la
  note : « Pourquoi ? La réponse du franchisé ». « Corriger via IA » corrige l'orthographe et met en forme, dans la case,
  sans changer le sens ; « Valider » la garde (« · validée »). Rien d'autre.
- Au franchisé : la photo, la note validée, le score à droite (vert à 3 et plus, bordeaux en dessous). La moyenne est dans
  le titre ; la case « Contrôle qualité » dit « 3,7 / 5 » au lieu de « 2 produits conformes sur 3 ».

## À trancher

1. La checklist entière : avec les modules sans écart repliés (recommandé), ou tout ouvert ?
2. « Corriger via IA » : avec le signal des contradictions (recommandé), ou l'orthographe seule ?

Régénérer : `node maquette.cjs && node planche.cjs` (dans ce dossier).

## Tranché (18/12/2026, Sam : « Coder avec les recos »)

1. Les modules sans écart sont repliés.
2. « Corriger via IA » de la checklist fait comme celui de la revue : l'orthographe et la mise en forme, dans des cases
   qu'on peut reprendre, puis un seul « Valider ». Ni signal de contradiction, ni « Accepter » par proposition.

## Après réel : le code

`node capturer-code.cjs` (dans ce dossier, php et Playwright requis) ouvre les trois vrais écrans, fait les gestes à la
souris et vérifie ce qui part (29 vérifications) :

| Fichier | Ce qu'il montre |
|---|---|
| `code-1-consultant.png` | l'étape 5 : tous les points, « Corriger via IA » (les commentaires corrigés dans leurs cases), la revue (photo, score lu, « Pourquoi ? », la note corrigée) |
| `code-2-valide.png` | après « Valider » : les commentaires « · relu », la note « · validée » et « Modifier » |
| `code-3-franchise.png` | le dashboard, Plan d'action › le rapport : la checklist par module, « 3,7 / 5 », la revue avec les photos |
| `code-4-mon-suivi.png` | « Mon suivi » (au lien), filtre « Écarts » : la revue sans photo (la page n'a pas de session) |

Ce que fait le code :
- Le serveur : `consultant/src/rapport_relecture.php` (préfixe `rrl`). `POST /suivi/rapport/{id}/commentaires`
  (`{commentaires: {ref: texte}}`), `…/qualite` (`{controle, texte}`), `…/corriger` (`{textes: {clé: texte}}`, Claude par
  `anthropic_api_key`, rien d'écrit ; 503 sans clé). Siège et consultant. Tout est refusé (409) une fois le rapport envoyé.
- Le commentaire relu est gardé dans le rapport (`con_visite.rapport` › `commentaires`) : celui de la tablette
  (`con_visite_point`) n'est jamais réécrit ; un texte égal à celui de la tablette retire la relecture.
- La note de la revue est gardée dans le rapport (`qualiteNotes`, par contrôle) ; la photo et le score viennent du contrôle.
- Le score sur 5 est **déduit du bilan** du contrôle (`aqScore`), le contrôle n'en a pas : 5, moins 1 par point « à
  surveiller » ; avec un point non conforme, 2 au plus ; avec deux ou plus, 1 ; jamais moins de 1. La moyenne a une décimale.
- Le PDF du rapport : la revue montre la photo, la note et le score (plus le nom du produit ni ses écarts).
- La checklist au franchisé : `suChecklistFranchise` (modules, points, réponse dans sa langue, commentaire relu) dans
  `suRapportFranchiseVue`, donc dans le fil du Plan d'action et dans « Mon suivi ». Le tableau du cockpit ne reçoit pas les points.
