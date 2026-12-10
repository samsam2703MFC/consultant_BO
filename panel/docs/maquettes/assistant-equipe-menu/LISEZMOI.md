# Assistant IA : l'équipe en menu déroulant quand un agent est ouvert — maquette (10/12/2026)

Demande de Sam, devant la page Assistant IA de Halle (community manager ouvert) : « quand je suis occupé avec un agent,
pour gagner de la place, faire un drop down des assistants, avec on click drop down dynamique (fais une maquette en
screenshot) ».

**Rien n'est codé.** L'« après » est une page de maquette (`maquette.html`) qui charge les vraies feuilles du dashboard
(`global.css`, `dashboard.css`) et les vrais portraits de Trooper ; `capturer.cjs` la photographie.

| Avant | Après |
|---|---|
| `avant.png` : la capture de Sam — la rangée des douze vignettes reste en entier au-dessus de l'agent ouvert | `apres-1-agent-ouvert.png` : un agent ouvert, la rangée devient une barre |
| | `apres-2-menu-deroule.png` : un clic sur l'agent, le menu de l'équipe se déroule |

## Ce que montre la maquette

- **À l'arrivée, sans agent choisi : rien ne change**, la grande rangée reste (on choisit son agent en voyant les visages).
- **Dès qu'un agent est ouvert**, la rangée (environ 125 px de haut) se replie en une barre d'une ligne (environ 60 px) :
  « Votre équipe », puis un bouton avec le portrait de l'agent ouvert, son nom et son humeur en couleur, et une flèche ▾ ;
  à côté, les onze autres visages en petit (une frise ; un clic change d'agent sans ouvrir le menu, le nom et l'humeur au
  survol) ; le lieu et l'heure de la mesure ; la jauge du budget IA à droite. Les deux boîtes de l'agent remontent
  d'environ 100 px.
- **Un clic sur le bouton** déroule le menu (il glisse en 0,16 s) : les douze agents sur trois colonnes, le moins content
  d'abord comme la rangée, chacun avec son portrait, l'ombre de l'humeur sous les pieds, son nom et son humeur en couleur
  du texte (« réseau : … » en gris). L'agent ouvert est cerclé de bordeaux. Un clic sur un autre agent l'ouvre et
  referme le menu ; Échap, un clic à côté ou un second clic sur le bouton le referment ; ↑ ↓ et Entrée au clavier.
  En pied : « Voir toute l'équipe en grand » rend la rangée (aucun agent choisi).
- Pas de badge ni de pastille : des rectangles aux coins arrondis, l'humeur dite par la couleur du texte.
- Au téléphone et dans la fenêtre de l'assistant : rien ne change (la rangée y défile déjà sur une ligne).

## Les chiffres

Les noms, l'ordre, l'heure de la mesure, le budget et les humeurs du community manager et de l'animateur réseau sont lus
dans la capture de Sam. Les autres humeurs sont reprises à vue des portraits de la capture : **illustration seulement** ;
à l'écran codé, tout vient de `GET /assistant/magasin/equipe`, comme aujourd'hui. Rien de nouveau n'est lu au serveur.

## À décider

1. La barre : avec la frise des onze petits visages (comme dessiné), ou le bouton seul (plus sobre, un clic de plus pour
   changer d'agent).
2. Le menu : en grille de trois colonnes (comme dessiné), ou en liste d'une colonne (douze lignes, plus haute).

## Décision et code (10/12/2026)

Sam : « Frise et grille ». Codé dans `panel/public/dashboard/dashboard.js` (`iaEquipeBarre`, `iaMenu`, gestes
`data-iachoisir`, `data-iamenu`, `data-iaequipe` dans `iaLier`) et `dashboard.css` (`.ag-m`, `.ag-sel`, `.ag-fr`, `.ag-dd`,
`.ag-it`). Rien au serveur : la barre et le menu lisent la même équipe (`GET /assistant/magasin/equipe`).

- Sur la page seulement, dès qu'un agent est ouvert ; sans agent, la grande rangée ; la fenêtre et le téléphone ne changent pas.
- Choisir dans le menu ou la frise n'enlève jamais l'agent ouvert (un clic sur lui ferme seulement le menu) ; « Voir toute
  l'équipe en grand » rend la rangée sans agent.
- Le menu s'ouvre et se ferme dans le DOM, sans redessiner la page : la question en cours de frappe reste.
- Clavier : ← → d'un agent, ↑ ↓ d'une rangée, Entrée, Échap (le focus revient au bouton) ; un clic à côté ferme.
- Sous 1180 px : ni frise ni lieu, le menu sur deux colonnes.

Gestes et captures au banc (la vraie page, la fausse API des vidéos, une équipe de démo aux humeurs fictives) :

    php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> <site>/router.php &
    node panel/docs/maquettes/assistant-equipe-menu/capturer-code.cjs

`code-1-arrivee.png` (sans agent), `code-2-agent-ouvert.png` (la barre, les boîtes remontent de 126 px),
`code-3-menu.png` (le menu), `code-4-etroit.png` (1100 px). 21 vérifications, toutes vertes le 10/12/2026.
