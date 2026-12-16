# Le message du magasin sur le visuel, trois mises en page au choix — conception courte (16/12/2026)

Validée par Sam le 16/12/2026 : « oui même phrase dans 3 mises en page, fais la maquette », puis « Coder la maquette ».
Maquette : `panel/docs/maquettes/cm-message-visuel/` (`planche.png`, `LISEZMOI.md`).

## Pourquoi

Le message que le franchisé tape au community manager n'arrive que dans le texte du post ; l'image est toujours la même
(« Aujourd'hui en vitrine », le nom du produit, le prix). Sam veut le message sur l'image, et choisir le visuel au moment
de valider.

## Objectifs

- La phrase que Trooper écrit pour l'image (`titre`, 60 caractères, sans prix) et son bandeau (`bandeau`, 40) sont
  dessinés sur le visuel.
- Trois mises en page, la même phrase : Vitrine (Crème), Le mot du boulanger (Abricot), Le rendez-vous (Noir). Un clic
  choisit (Vitrine par défaut) ; « Programmer ce post · <mise en page> ».
- La photo garde la place d'un titre sur deux lignes (Vitrine, Rendez-vous).
- La phrase est dans la langue de la Page (le néerlandais seul à Halle).
- La charte relit déjà le titre et le bandeau (`agnCharteTexte`) ; l'écran le dit (« La phrase de l'image · Conforme »).
- « » » ne reste plus seul sur sa ligne dans Le mot du boulanger (pour tous les posts).

## Non-objectifs

- Pas de prix sur Le mot du boulanger ni sur Le rendez-vous (ces mises en page n'ont pas de pastille ; Sam : « Coder la
  maquette », telle quelle).
- Pas de texte libre sur l'image : la phrase vient de Trooper, relue par le Marketing et par la charte.
- Rien ne change aux posts prêts, au brief ni à « Créer un post ».

## Comment (approche retenue)

- **Marketing** (`agentannonce.php`) : `apercu` reçoit `titre`, `bandeau` (relus : longueurs, ni €, ni %, ni lien, ni @,
  ni #) et rend, avec eux, `images {vitrine, mot, rdv}` (+ `image` = la Vitrine, pour un cockpit d'avant) ; sans `titre`,
  rien ne change. `programmer` reçoit `mise` (vitrine, mot, rdv ; Vitrine par défaut) et `bandeau`, redessine celle-là.
  `sfAbPrete` prend une annonce facultative ; `socVaPost` l'applique aux données (`socVaAnnonce`).
- **Trooper** : le titre du visuel est écrit dans la première langue (celle de la Page).
- **Cockpit** (`assistant_annonce.php`) : l'aperçu envoie titre et bandeau (délai 90 s), garde `images` (liste blanche des
  clés, `data:image/` seulement) ; `programmer` accepte `mise` (422 hors liste ou hors des images gardées), l'envoie et la
  garde avec la programmation.
- **Écran** (`dashboard.js`, `dashboard.css`) : trois cartes au choix (cadre bordeaux, jetons du design system), le texte et
  le calendrier dessous ; un Marketing d'avant (une seule image) garde l'écran d'avant.

Autres voies écartées : trois titres différents (Sam a choisi la même phrase) ; dessiner au cockpit (rien du cockpit n'entre
dans une image : le Marketing dessine).

## Laissé au constructeur

Le nom court du produit en accroche (la partie avant « - » ou « – ») ; la ligne « ouvert de … » ajoutée au bandeau de la
Vitrine quand elle tient, comme le bandeau d'office.
