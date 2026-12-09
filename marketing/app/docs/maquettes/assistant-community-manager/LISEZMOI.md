# Maquette — le community manager de Troop dans « Créer un post » (04/12/2026)

**Statut : codé le 04/12/2026** (choix de Sam plus bas). La maquette ci-dessous reste comme trace de la demande ; l'écran codé est
dans les captures `ecran-*.png`.

## Ce qui est codé

- **Espace boutique** (`src/views/franchise/AssistantCM.tsx`, `saisie.ts`, `PublierView.tsx`) : « Créer un post » s'ouvre sur
  **Avec le community manager** ; « Moi-même, pas à pas » reste à côté. Depuis la PR #122 (« Avec Trooper »), l'entrée s'appelle
  **Planifier la semaine**, entre « Avec Trooper » et « Moi-même ». Depuis le 04/12/2026 au soir (retour de Sam), « Modifier »
  ouvre un éditeur **dans la carte** (produit, remise ou offre, dates, heure, phrase, photo) sans changer de modèle ; « Tout modifier pas à
  pas » ouvre le pas-à-pas déjà rempli, puis « Rendre au community manager » la remet parmi les autres. La photo du webshop est
  **détourée** par défaut (`GET /franchise/media/webshop/detouree`, remove.bg, gardée une fois pour toutes les boutiques).
- **Module Social** (`api/social/src/assistant.php`) : `GET /franchise/assistant`, `POST /franchise/assistant/propositions`,
  `/voix`, `/ecoute`. Il calcule le calendrier (jours ouverts sur trois semaines, places par semaine), envoie à Troop la boutique, ses
  modèles, son catalogue et ce qui est déjà prévu, puis remet chaque proposition dans les règles du modèle et du réseau. Programmer passe
  par `POST /franchise/posts`, comme un post fait à la main.
- **Troop** (consultant_BO, `trooper/src/boutiques.php`, `trooper/public/trooper/api/boutique.php`) : le vrai community manager
  (fiche, humeur, ton, portrait), appelé de serveur à serveur avec le jeton de service ; client et boutique dans chaque demande.

| Écran codé | Ce qu'il montre |
| --- | --- |
| `ecran-1-questions.png` | Le nombre (1 à 9, borné par les places libres), les jours touchés dans le calendrier (le jour même est fermé : délai du réseau), l'idée. À droite : portrait et humeur de la semaine, sa phrase, répondre (écrit, micro), l'écouter, la jauge du budget. |
| `ecran-2-propositions.png` | Un post par jour choisi, avec le visuel et le texte du modèle tels qu'ils seront publiés. Modifier, Autre idée, × pour retirer. |
| `ecran-3-modifier.png` | « Tout modifier pas à pas » (avant le 04/12 au soir, c'était « Modifier ») : le pas-à-pas rempli avec la proposition, et « Rendre au community manager ». |
| `ecran-4-programmes.png` | Programmés : les trois posts sont dans le calendrier de la boutique ; le compteur de la semaine est passé à 1 / 3. |

Ce qui est réel dans ces captures : l'écran construit (`franchise/index.html`), les règles, le calendrier et les modèles de Corbais, son
catalogue TF Buddy et ses photos (lus le 04/12/2026), le portrait de Troop à l'humeur H4. Ce qui ne l'est pas : les réponses de Troop
(propositions, phrases, budget consommé) sont des exemples, Claude n'étant pas joignable depuis l'environnement de test, et l'horloge
est fixée au 04/12/2026 à 19:30.

## Les choix de Sam (04/12/2026)

1. **Cerveau** : A, dans Troop, entrée de serveur à serveur pensée multi-clients.
2. **Budget** : 100 € par boutique et par mois, avec une jauge. Coefficient 2 : la jauge montre 100 €, le coût réel est de 50 €.
3. **Validation** : les règles du modèle, et **pas de validation du réseau** pour les franchisés, qu'ils passent par le community manager
   ou par le pas-à-pas (« les deux sorties possibles »). La règle enregistrée est passée une fois à « jamais » ; le franchiseur peut la
   rouvrir dans les règles.
4. **Voix** : à la voix et à l'écrit.

## La demande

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

## Les choix qui étaient à faire avant de coder (tranchés plus haut)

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

Régénérer les captures de la maquette : `node docs/maquettes/assistant-community-manager/generer.cjs` (Playwright).
