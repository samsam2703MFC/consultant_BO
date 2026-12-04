# Maquette — le community manager de Troop dans « Créer un post » (04/12/2026)

**Statut : maquette à valider, rien n'est codé dans l'espace boutique.**

Demandes de Sam :
- « il me faut un vrai agent Troop community manager avec ses humeurs et compagnie dans l'assistant de création de post » ;
- « l'assistant doit demander combien de posts générer, pour quels jours, clic sur le calendrier (avec un max de 3 semaines) ».

| Écran | Ce qu'il montre |
| --- | --- |
| `0-avant.png` | « Créer un post » aujourd'hui : le pas-à-pas en 5 étapes (Modèle, Produit & offre, Texte & lien, Visuel, Date & publication), un post à la fois. |
| `1-apres-questions.png` | **Avec le community manager** (nouveau, à côté de « Moi-même, pas à pas ») : il demande combien de posts (1 à 9 : 3 par semaine, sur trois semaines), quels jours (on les touche dans le calendrier, jusqu'à trois semaines ; les jours trop proches ou trop loin sont barrés), et une idée s'il y en a une. À droite, son portrait à son humeur, sa phrase dans le ton de cette humeur, et de quoi lui répondre (écrit ou voix). |
| `2-apres-propositions.png` | **Ses propositions** : un post par jour choisi, chacun avec son modèle du réseau, son produit du catalogue de la boutique, son offre, son texte tel qu'il sera publié et son visuel. Pour chacun : Modifier (ouvre le pas-à-pas déjà rempli), Autre idée, Retirer. Puis « Programmer les 3 posts ». |
| `3-apres-programmes.png` | **Programmés** : les posts sont dans le calendrier de la boutique, le compteur de la semaine monte, et son humeur change avec la semaine (ici de « pas content » à « neutre »). Il enchaîne sur ce qui reste (l'avis Google à traiter). |
| `planche.png` | Avant / après côte à côte. |

## Ce qui est vrai dans la maquette, et ce qui est supposé

- **Vrai** : la boutique (Berlo - Corbais), sa ligne de règles et son compteur (capture de Sam du 04/12/2026, 18:35), les cinq modèles du
  réseau et leurs textes (`sfModelesDefaut`), les produits, prix et photos du webshop de Corbais (TF Buddy, shop 2, lus le 04/12/2026 :
  Melocake – Boîte de 6 à 6,60 €, Cougnou Nature 400 g à 4,90 €, Bûche Praliné & Noisettes 4/6 personnes à 19,90 €), les visuels (rendus
  par le dessin serveur, `api/social/src/visuel.php`, identique au canevas), les portraits du community manager (Troop,
  `trooper/public/trooper/metiers/`, MET-26).
- **Calculé** : son humeur, avec la jauge du community manager de Troop (`trooper/src/jauges.php` : posts ÷ quota ×3, à traiter ×2,
  en retard ×2, note Google ×1 ; échelle H1 ≥ 115 … H5 < 85). Avant : 0 post sur 3 et 1 avis à traiter donnent H4 (« pas content ») quelle
  que soit la note, si rien n'est en retard. Après : 1 post sur 3 cette semaine donne H3 (« neutre ») si la note Google est d'au moins
  4,25 environ, et si la jauge compte les posts programmés de la semaine.
- **Supposé** (ce sont ses propositions, donc des exemples) : les jours choisis (dimanche 6, mercredi 9, samedi 12), l'offre 2+1 et la
  remise de 20 %, les heures, ses phrases.

## Comment ça marcherait

1. Les questions (nombre, jours, idée) sont des boutons et un calendrier : rien à taper. Les bornes viennent des règles du réseau
   (quota par semaine, délai, horaires, horizon) et de ce qui est déjà programmé ; trois semaines au plus.
2. Le community manager choisit pour chaque jour un modèle, un produit du catalogue de la boutique, une offre dans les règles du modèle,
   une heure, et rédige sa phrase. Il lit pour cela la boutique : ses produits et prix, ses promotions TF Buddy en cours, les fêtes
   (Saint-Nicolas, Noël…), ce qui a été posté récemment, et ses chiffres de la semaine.
3. Les propositions s'affichent avec le vrai visuel du modèle. Programmer passe par la route des franchisés (`POST /franchise/posts`) :
   **toutes les règles du calendrier s'appliquent** (quota, délai, jours, heures, validation du réseau si le modèle la demande), comme pour
   un post fait à la main.
4. On peut lui parler (« mets la bûche en premier », « pas de promo cette semaine ») : il refait les propositions concernées.

## Les choix à faire avant de coder

1. **Où vit son cerveau.**
   - A. Dans Troop (consultant_BO) : le vrai community manager, avec sa fiche, son savoir-faire, son ton par humeur et sa mémoire. Il faut une entrée
     de serveur à serveur dans Troop (aujourd'hui il n'en a pas), appelée par le module Social pour le compte de la boutique connectée, et la
     penser pour le futur socle Trooper multi-clients (le client et la boutique dans chaque demande).
   - B. Dans le module Social, qui appelle Claude lui-même avec le personnage du community manager recopié : plus simple, mais c'est un second
     agent, qui s'écartera du vrai.
2. **Qui paie et combien.** Troop ne répond pas aux franchisés tant que leur budget est à 0 € (le défaut). Il faut un plafond par boutique et
   par jour, et un plafond pour le réseau.
3. **La validation.** Les posts qu'il propose suivent les règles du modèle (publication directe ou validation du réseau), ou passent tous
   par la validation du réseau.
4. **Sa voix.** Il parle (voix de Troop) dans l'espace boutique, ou il reste à l'écrit.

Régénérer les captures : `node docs/maquettes/assistant-community-manager/generer.cjs` (Playwright).
