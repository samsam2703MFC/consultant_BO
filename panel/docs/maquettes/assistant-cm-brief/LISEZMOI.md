# Le community manager demande avant de proposer : le brief des posts — maquette (10/12/2026)

Sam, devant trois propositions en ligne (Halle), chacune avec une pastille de prix (9,90 €, −15 %, 5,90 €) : « retirer les
prix ou quand je demande les posts l'assistant (Trooper community manager) demande si oui ou non de prix, quel type de
produits, si promotion ou pas et avec celui il fait le nombre de posts calculé », puis « ça doit être un vrai community
manager qui demande via l'assistant ce que le franchisé veut, quel est le but… », puis « on devrait aussi pouvoir avoir
quelques templates ».

| Écran | Capture |
|---|---|
| Avant : trois posts proposés d'office, prix et promotion compris (capture de Sam) | `avant.png` |
| Après 0 : **partir d'un modèle** — l'agent propose un modèle de brief ou ses questions ; six modèles du réseau, « Mes modèles » du magasin | `apres-0-modeles.png` |
| Après 1 : **l'entretien** — à gauche l'agent pose ses questions une à une, les réponses d'un clic (ou en mots) ; à droite le brief se remplit | `apres-1-questions.png` |
| Après 2 : **le brief complet et le nombre calculé** — 2 par semaine × 3 semaines = 6, moins ce que le quota ne permet plus cette semaine = 5 ; « Enregistrer comme modèle », « Proposer les 5 posts » | `apres-2-brief-calcule.png` |
| Après 3 : **les posts selon le brief** — sans pastille de prix ni prix dans le texte, sans promotion ; le brief rappelé en tête, « Changer le brief » | `apres-3-posts-sans-prix.png` |

Les visuels de l'après 3 sont dessinés en HTML pour la maquette (le vrai dessin est celui du Marketing) ; les
illustrations tiennent la place des photos du webshop. Produits, dates, quotas : fictifs.

    node panel/docs/maquettes/assistant-cm-brief/capturer.cjs

## Les cinq questions

1. **Le but** : faire venir du monde en magasin · vendre plus d'un produit · faire connaître une promotion · montrer la
   gamme du moment · annoncer un événement · remplir les jours calmes. Le but décide des jours et des heures (venir en
   magasin : la fin de semaine ; jours calmes : la veille des deux jours les plus bas) et du modèle de post.
2. **Les produits** : des types (catégories) de la gamme en cours et des campagnes du réseau, rien d'autre ; plusieurs
   choix ; « Choisissez pour moi » prend les meilleures ventes.
3. **Le prix** : avec (la pastille et le prix dans le texte) ou sans (le produit seul).
4. **Une promotion** : non · en % (bornée par le réseau) · une offre (celles du modèle). Avec une promotion, le prix
   promo est montré.
5. **Combien, quand** : 1 à 3 semaines, 1 à 3 posts par semaine ; l'agent dit les places libres au quota.

Le nombre de posts = rythme × semaines, borné par les places libres de chaque semaine ; un produit par post tant qu'il y
en a. Rien n'est préparé avant la fin du brief ; rien ne part avant « Programmer ». Écrit en mots (« des posts pour le
week-end, sans prix »), l'agent remplit ce qu'il comprend et ne demande que le reste.

## Ce que cela demande

- **Le cockpit** : le brief à l'écran (bloc `IAP`, `dashboard.js`) ; une demande de posts faite au modèle (`posts` de sa
  réponse) ouvre le brief au lieu de proposer d'office. « Mes modèles » : une table `panel_aia_brief` (le magasin, le
  nom, les cinq réponses).
- **Le Marketing** : `propositions` reçoit le brief (but, catégories, `prix: false`, promotion, jours) ; sans prix, le
  visuel n'a pas de pastille (`showPrice` faux dans `socVisReglages`) et le texte du modèle perd son prix (question 2).
  Les modèles de brief du réseau se règlent au Marketing, comme les modèles de post, et se lisent par le calendrier.

## Questions

1. **L'agent demande** (recommandé, les écrans ci-dessus), ou plus simplement **retirer les prix partout** ?
2. **Le texte sans prix** : **A (recommandé)** le Marketing retire « {prix} € » et ce qui l'entoure du texte du modèle
   (« Cougnou chez L'Atelier By Halle ») ; **B** le réseau écrit un second texte, sans prix, pour chaque modèle.
3. **Les modèles** : six modèles du réseau (après 0), réglés au Marketing, plus ceux que le magasin enregistre ? Ou
   seulement ceux du réseau ?
4. **Le but** décide-t-il des jours (comme dessiné), ou le franchisé choisit-il toujours ses jours au calendrier ?
5. **« Préparer mes posts »** (les posts prêts par produit, codés le 10/12) : il commence aussi par le brief ?

## Code (10/12/2026, Sam : « Code avec les recos », puis « Six modèles en 4:5 »)

Les réponses : 1 l'agent demande ; 2 A, le Marketing retire le prix du texte du modèle ; 3 les modèles du réseau (réglés
au Marketing, lus par le calendrier) et « Mes modèles » du magasin ; 4 le but décide des jours ; 5 laissé ouvert : choix
fait ici, « Préparer mes posts » garde les posts prêts par produit, avec un lien « Dites-moi plutôt ce que vous voulez :
le brief › » au-dessus du pied. Une sixième ligne, **« Le style »** (les six modèles de dessin, `../posts-modeles/`),
« au choix de l'agent » par défaut.

- **L'écran** : le bloc `IAB` / `iab*` de `public/dashboard/dashboard.js` (`.iab-*` de `dashboard.css`), sur la page
  seulement. À gauche, dans le fil du community manager, la question en cours et ses réponses d'un clic (`iabQuestion`),
  les réponses données en une ligne ; à droite, dans « Sa réponse », « Partir d'un modèle » (le réseau, une campagne du
  réseau, Mes modèles avec « retirer ») ou le brief (six lignes, « changer » sur chacune), puis le nombre de posts
  (`iabCalcul`, la règle d'`agpBriefJours` ; le serveur refait le calcul et fait foi), « Enregistrer comme modèle » et
  « Proposer les N posts ». Les posts reviennent dans le fil avec le brief rappelé et « Changer le brief ».
- Une demande de posts faite au modèle (`posts` de sa réponse) ouvre le brief au lieu de proposer d'office ; un Marketing
  d'avant le brief : « mise à jour à déployer », « Préparer sans brief » (l'ancien lot) et « Préparer mes posts ».
- **Le relais** : `src/assistant_posts.php` (`agpBrief`, `agpBriefJours`, `agpBriefMarketing` ; `brief` de
  `…/propositions`, `calcul` dans la réponse ; `styles`, `buts` avec `ouvert`, `briefs` du calendrier) ; **Mes modèles** :
  `src/assistant_briefs.php`, table `panel_aia_brief` (12 par magasin), `GET|POST /assistant/magasin/posts/briefs`.
- **Le Marketing** : `marketing/app/api/social/src/assistant.php`, `agentboutique.php`, `visuel_affiche.php` (six styles,
  sans prix), `mediateka.php` (les photos de la Médiathèque de TF Buddy d'abord, la photo du webshop sinon).
- Pas fait : le texte libre (« ou dites-le avec vos mots ») n'est pas lu, on répond par les boutons ; ni story, ni carré,
  ni carrousel ; « un événement » est fermé tant que le seul modèle d'événement du réseau demande une photo déposée.

Tests : `php panel/bin/tests_assistant_posts.php`, `php panel/bin/tests_assistant_briefs.php`, la recette du Social.
Gestes au banc (les routes jouées à la forme du relais, rien ne part) :
`node panel/docs/maquettes/assistant-cm-brief/capturer-code.cjs <banc> <rendus>`, captures `code-0..4-*.png`.

**Fusionné le 11/12/2026** avec les six mises en page d'en ligne (`../posts-modeles/LISEZMOI.md`, dernière section) : la
question du style propose les mises en page de la marque sauf « La gamme » (sans prix : ni « Le prix », ni « La
promotion » sans remise ; un événement : le rendez-vous). Les captures `code-2..4` sont refaites sur le moteur fusionné ;
le banc prend ses visuels de `posts-gabarits/banc/rendre_code.php` et `rendre_quatre.php`.
