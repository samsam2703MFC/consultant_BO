# Des posts faits pour Instagram, au siège (maquette, 17/12/2026)

Demande de Sam : « faire des posts spécifiquement pour Instagram (quand on demande à l'agent), qu'il prenne les bonnes
pratiques et les meilleurs designers on the web pour les templates ».

C'est le **siège** (Marketing › Créer un post, Trooper) : les magasins n'ont plus Instagram (maquette
`../magasin-sans-instagram/`). **Rien n'est codé** : il faut « Coder la maquette ».

## Avant (en ligne)

Quand Instagram est coché, le post Instagram d'un magasin reprend **le visuel et le texte de Facebook**
(`../trooper-siege-instagram/6-code-propositions.png`) : un visuel d'affiche avec beaucoup de texte, une légende avec
un lien qui ne se clique pas sur Instagram, pas de hashtags, pas de texte alternatif.

## Après

| Fichier | Ce que c'est |
|---|---|
| `planche.png` | Les trois modèles Instagram (le carrousel en 3 diapositives). |
| `ig-1-editorial.jpg` | 1 · **Éditorial plein cadre** : la photo seule, une ligne de titre, le prix à côté. |
| `ig-2-carrousel-1/2/3.jpg` | 2 · **Carrousel, 3 diapositives** : l'accroche, la matière, le rendez-vous (prix, magasin, heures). |
| `ig-3-annonce.jpg` | 3 · **L'annonce** : un aplat de couleur, un titre fort, le produit, la date ou le prix sur une ligne. |
| `grille-profil.png` | Les trois dans la grille du profil (recadrage 3:4). |
| `carte-instagram.png` | La carte du siège : la partie Instagram, son modèle et son texte. |
| `gabarits.html`, `capturer.cjs` | La source des images (voir l'en-tête). |

- **Instagram, un post à part.** Facebook garde la carte telle qu'elle est. Pour Instagram, Trooper prépare son propre
  post pour chaque magasin, dans sa langue : un modèle Instagram et un texte Instagram. Il le fait quand Instagram est
  coché, et quand on lui demande « pour Instagram » dans le chat.
- **Le modèle, choisi par Trooper, changeable dans la carte** : un produit phare → Éditorial ; plusieurs produits ou
  une gamme → Carrousel (une diapositive par produit, l'accroche avant, le rendez-vous après) ; une date, une nouveauté
  ou une phrase du siège → L'annonce. La phrase écrite dans le chat va dans le titre, comme pour Facebook. Avec ou sans
  prix, comme sur Facebook ; la photo garde sa taille et sa place dans chaque modèle.
- **La charte Instagram du réseau.** Les modèles reprennent le carrousel « bilan » (`DESIGN_SYSTEM.md` §14) : Vank en
  capitales, Gotham, Crème, Ruby, Abricot, Noir, aplats coupés en biais, logo recoloré, jamais de pilule ni de badge.
- **Le texte Instagram**, écrit par Trooper avec ces règles (montrées sous le texte, en vert quand c'est bon) :
  l'accroche avant « plus » (moins de 125 signes), un mot-clé (« croissant », « bûche »), deux ou trois lignes aérées,
  un ou deux émojis, pas de lien (« in de winkel » / « en magasin »), cinq hashtags au plus, un texte alternatif pour
  l'image et le lieu du magasin.

## Les bonnes pratiques retenues (sources)

- **Format 1080 × 1350 (4:5)** : le plus grand dans le fil, et le plus haut que l'API de publication accepte (ratio
  entre 4:5 et 1,91:1 ; le 3:4 de l'application est refusé par l'API). Les visuels du siège sont déjà à ce format.
  [Meta, ig-user/media](https://developers.facebook.com/documentation/instagram-platform/instagram-graph-api/reference/ig-user/media)
- **La grille du profil recadre en 3:4 depuis 2025** : rien d'important à moins de 64 px des côtés.
  [Buffer](https://buffer.com/resources/instagram-grid/)
- **Le carrousel engage le plus** (≈ 0,55 % contre 0,37 % pour une image seule ; plus de sauvegardes) ; la première
  diapositive est une accroche de moins de dix mots, les textes restent à la même place d'une diapositive à l'autre.
  [Socialinsider](https://www.socialinsider.io/blog/instagram-carousels/), [Buffer](https://buffer.com/resources/instagram-reach-engagement-analysis/),
  [Sprout Social](https://sproutsocial.com/insights/instagram-carousel/)
- **Cinq hashtags au plus** (limite d'Instagram depuis décembre 2025) ; les mots de la légende comptent plus pour la
  recherche. [Social Media Today](https://www.socialmediatoday.com/news/instagrams-implementing-new-limits-on-hashtag-use/808309/),
  [Hootsuite](https://blog.hootsuite.com/instagram-seo)
- **Légende** : coupée vers 125 signes dans le fil. [Sendible](https://www.sendible.com/insights/instagram-character-limit)
- **Les références de design** (nos lectures de leurs comptes, pas des chiffres) : Cédric Grolet et Pierre Hermé (la
  photo seule, beaucoup d'air, une ligne de texte → Éditorial) ; Dominique Ansel et GAIL's (la matière, les mains, un
  ton documentaire → diapositive 2 du carrousel) ; Sweetgreen et Ladurée (aplats de couleur, typo forte, une palette
  qui rythme la grille → L'annonce) ; Bien Cuit (symétrie, fonds crème).

## Choix à corriger

- **Le prix sur l'image Instagram** : je le garde (petit, à côté du titre), comme sur Facebook, avec le même bouton
  « sans prix ». Les maisons de luxe ne le mettent pas ; on peut l'enlever par défaut sur Instagram.
- **Le compte Instagram unique** (réglage `instagram_unique`, le seul compte de la marque) : aujourd'hui pas d'Instagram
  pour les posts du siège. Avec un post à part, on pourrait publier **un** post Instagram pour tout le réseau, sans prix
  (« Dans nos ateliers »). Je ne l'ai pas mis.
- **Le carrousel** : trois diapositives pour un produit ; pour une gamme, une diapositive par produit (cinq au plus).

## À savoir

- Les photos sont celles du design system (Halle, 480 × 640 : floues en grand) et le prix de la couque au chocolat
  (2,10 €) est un exemple : le module prendra la photo et le prix du produit, comme aujourd'hui.
- Au codage : le carrousel se publie par l’API (conteneurs enfants) ; le texte alternatif et le lieu par l’API sont à vérifier ; la carte du
  siège gagne la partie Instagram ; Facebook ne change pas.

## Codé (17/12/2026, « Coder la maquette »)

- **Serveur** : `api/social/src/visuel_instagram.php` dessine les trois modèles en 1080 × 1350 (Éditorial plein cadre,
  Carrousel, L'annonce) avec les polices et les couleurs du réseau, et écrit le texte Instagram (accroche, produit et
  prix, 📍 le magasin et ses heures, l'appel, cinq hashtags au plus), son texte alternatif et ses règles.
  `POST /siege/assistant/apercu` le rend avec `instagram: true` ; `POST /siege/assistant/posts` le pose dans chaque post
  (`igPost`), et la publication envoie ses images (carrousel compris) et `alt_text` au lieu du visuel de Facebook.
  Recette : 1200 ok.
- **Carte du siège** (Marketing › Créer un post, Instagram allumé) : sous le texte Facebook, « Instagram · son propre
  post » pour le magasin regardé : les trois modèles (celui que Trooper conseille est dit), les images (dans l'ordre du
  carrousel), le texte retouchable (il ne vaut que pour ce magasin ; « Reprendre celui de Trooper »), les règles avec
  un point vert ou rouge, le texte alternatif et le lieu.
- **Par l'agent** : un message à Trooper qui dit « Instagram » (ou « insta ») allume Instagram ; avec « carrousel »,
  « annonce » ou « éditorial », il choisit aussi le modèle. Sans le mot Instagram, ces mots restent pour Facebook.
- Captures : `code-0-banc.jpg` (les modèles dessinés par le code, `banc/rendre.php`), `code-1-carte.png` (Halle, NL),
  `code-2-carrousel.png`, `code-3-texte.png` (un lien et six hashtags : les règles le disent, la programmation le
  refuse pour ce magasin). `node capturer-code.cjs` les refait (banc local, base `*_test`).

**Écart avec la maquette** : les modèles se choisissent par leur nom (trois rectangles), pas par trois vignettes
dessinées : dessiner les trois à chaque changement coûterait trois rendus par carte. Les images du modèle choisi
s'affichent dessous.

**À vérifier à la première vraie publication** : le texte alternatif (`alt_text`) sur les conteneurs d'Instagram. Le
lieu n'est pas posé par l'API : il est dans le texte (📍). Les messages privés d'Instagram se lisent dans l'application
Instagram (le module n'a plus d'écran de messages).
