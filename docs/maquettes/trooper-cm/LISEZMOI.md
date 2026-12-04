# Maquette : « Créer un post » avec Trooper community manager (04/12/2026)

Demande de Sam, le 04/12/2026 : « dans le module créer un post il faut un assistant (Trooper community manager) qui
propose en quelques clics le type de post, les gabarits et les informations nécessaires ; fais-moi le full mock-up en
screenshot ». Puis : « l'agent community manager est déjà dans /trooper », « celui dans consultant ».

**L'assistant est l'agent qui existe** : le community manager de Troop (`consultant_BO/trooper`, poste MET-26,
`TR_ROLES` de `src/caractere.php`, son portrait à cinq humeurs dans `public/trooper/metiers/`, ici `cm-content.svg`).
Il sait déjà, au siège : partir d'un modèle éprouvé (`modele_visuel` : `annonce-4x5`, `annonce-a4`, `produit-4x5`),
essayer son rendu et le corriger (`essayer_visuel`), préparer un post Facebook daté (`preparer_post_facebook`), une
affiche A4 (`preparer_affiche`), lire le module Social (`social_lire`) et le Marketing (`marketing_module_lire`). Son
tableau « Ce qu'il sait faire » (`TR_FICHE_COMPETENCES`) le dit. Troop s'ouvre déjà aux franchisés (profil franchisé,
ses magasins seulement, `src/acces.php`). Le dépôt `samsam2703MFC/trooper` est vide au 04/12/2026 (aucune branche).

## Les écrans

| Écran | Ce qu'on voit |
| --- | --- |
| `1-propositions.png` | « Créer un post » s'ouvre sur Trooper (« Avec Trooper », ou « Moi-même » : l'éditeur actuel). Quatre propositions de la semaine, chacune avec son visuel déjà fait et sa raison : la **dégustation** de bûches et de galettes (vos tâches, demain 11:00), **Sinterklaas** dimanche (chocolats 7,90 €, en vente jusqu'au 10/12), la **bûche** chocolat (19,90 €, gamme jusqu'au 15/01), le **chiffre** de novembre (1.793 croissants, record 131). « Autre chose ? » : six types en un clic, ou une phrase (écrite ou dictée). À droite, ce que Trooper a lu. |
| `2-visuel.png` | Le visuel, déjà rempli : les deux modèles de l'agent (l'annonce, le produit) et le visuel de post du réseau (Abricot, Épuré). Trooper dit lequel il prendrait et pourquoi. Le format (post, story, les deux) et l'affiche A4 du comptoir en plus. |
| `3-infos.png` | Seulement ce qui manque, prérempli : jusqu'à quand (Trooper signale l'écart : vos tâches vont jusqu'au 31/01, les gammes s'arrêtent le 15/01), les produits goûtés (photos et prix du webshop ; « prix non renseigné » pour la bûche praliné, qu'il n'écrit donc pas), trois textes en néerlandais (la langue de la Page), le lien. |
| `4-quand.png` | L'heure proposée et sa raison (samedi 05/12 à 08:00, trois heures avant la première dégustation ; samedi et dimanche sont les plus gros jours de novembre : 203 et 199 passages en caisse par jour), la répétition (chaque samedi jusqu'au 09/01, 6 posts), le récapitulatif, « Programmer ». « Ouvrir dans l'éditeur » ouvre l'éditeur actuel, tout rempli. |
| `5-chiffre.png` | L'autre chemin : la proposition « chiffre » ouvre les gabarits chiffre du design system (§14 : Grand chiffre, Question et chiffre, Classement) et le visuel de post. |
| `6-parcours.png` | Les quatre écrans de la dégustation côte à côte : quatre clics quand les propositions vont. |

## Les visuels

`visuels/*.svg` sont écrits comme l'agent les écrit : son modèle (`trooper/visuel/modeles/`), les textes et les images
changés, tailles et couleurs gardées. `rendus/*.jpg` en sont le rendu avec ses polices (`trooper/visuel/polices`), le
logo foncé (`public/img/logo.png`) et son détourage (`tr_visuel_detourer` recopié à l'identique) sur les vraies photos du
webshop ; `reseau-*.jpg` sont dessinés par `VisuelPost` (le visuel des posts franchisés), depuis une page locale non
versionnée ; `5-chiffre` reprend les rendus de `../chiffres/rendus/`.

## Les données

Rien n'est inventé. La caisse de Halle : `../chiffres/chiffres.json`. Les produits de fêtes, leurs prix, leurs photos et
leurs gammes : `fetes.json`, lus le 04/12/2026 dans l'API TF Buddy par des GET en lecture seule
(`/shops/4/products/available` en fr et nl, `/product-availability-periods`). La dégustation (samedi et dimanche à
11:00, jusqu'au 31/01/2027) est la checklist du panel « 1.2.03 · Période de Fêtes » créée le 04/12/2026. Les textes
néerlandais des posts sont des propositions de la maquette, comme l'agent en écrirait.

## Codé le 04/12/2026

Décisions de Sam : « Trooper par défaut, sources gammes, périodes, promotions… ; tous les visuels des gabarits acceptés ;
affiche A4 en output possible ; les posts peuvent être différents », puis « pouvoir lui partager des liens Instagram ou
Facebook ».

- **Écran** : `src/views/franchise/TrooperPost.tsx` (et `trooper-post.css`), ouvert par défaut dans « Créer un post »
  (`PublierView.tsx`) quand le réseau a ouvert le modèle « Avec Trooper ». Deux autres entrées (décision du 04/12/2026,
  au moment de fusionner l'assistant d'une autre session) : « Planifier la semaine » (`AssistantCM.tsx`, un post par jour
  choisi) et « Moi-même » (le pas-à-pas, sans ce modèle). Une adresse qui demande un modèle (`template=`), une
  promotion (`promo=`), un jour (`date=`) ou `mode=moi` ouvre le pas-à-pas ; `mode=semaine`, la planification.
- **Visuels** : `src/lib/franchise/trooper.ts` redessine sur canvas les modèles de l'agent (`annonce-4x5`, `annonce-a4`,
  `produit-4x5`, mêmes places, polices, couleurs et détourage que `trooper/visuel/modeles/`), le visuel des posts du
  réseau (`VisuelPost`, tous ses styles) et les gabarits chiffre (`Montages.bilan`) ; post 4:5, story 9:16, affiche A4
  (PDF d'une page fait dans le navigateur).
- **Serveur** : `api/social/src/trooper.php` (propositions, textes, liens ; routes au registre `docs/API_REGISTRY.md`
  §16) ; le post passe par `POST /franchise/posts` avec le modèle `fp-trooper`, donc par les règles de l'espace
  (délai, horizon, jours, heures, quota, validation, promotion relue). Le franchiseur règle ou ferme ce modèle dans
  « Espace franchisé » (éditeur propre à Trooper). Le kit du mois ne le propose pas.
- **Répétition** (demande de Sam, 04/12/2026 : « rajouter période entre le et le, par défaut le mois en cours ») : chaque
  jour, semaine, deux semaines ou mois, **entre le … et le …**, par défaut jusqu'à la fin du mois en cours (borné à
  l'horizon du réseau, et à la fin de la gamme ou de la promotion proposée quand elle finit avant) ; le nombre de posts
  se lit à côté, et le serveur reçoit la série comme avant (`{freq, n}`).
- **Un post différent à chaque date** (demande de Sam, 04/12/2026 : « il peut y avoir un visuel par post, ça serait
  mieux même » ; « s'il demande 3 posts, l'assistant doit créer 3 posts différents ») : dès que la période tient dans
  les règles, Trooper prépare seul les N posts, chacun avec son texte, son visuel (le gabarit choisi, puis les autres à
  tour de rôle, changeable par date) et son produit mis en avant (les produits choisis à tour de rôle ; une ligne de la
  caisse pour un chiffre ; une promotion garde son produit). Le serveur reçoit `textes`, `visuels`, `visuelsStory`,
  `produitsSerie` et les revérifie ; chaque occurrence de la série est un post à part au calendrier.
- **Tous les gabarits, le carrousel** (demande de Sam, 04/12/2026, avec le carrousel « Halle op repeat » : « quid de
  ces gabarits et de tous les autres ? ») : les 7 gabarits du carrousel bilan (§14 du design system), les collages
  (duo, trio, quatuor), les styles et les 16 montages du Studio du réseau (`src/lib/franchise/studio.tsx` : la planche du
  Studio rendue hors de l'écran), en plus des modèles de l'agent et du visuel des posts du réseau. Un collage ou un
  montage demande la moitié de ses photos, deux au moins (la mosaïque de 12 en demande 6). Le format **Carrousel** met
  de 2 à 10 diapositives dans un post (le serveur reçoit `carrousel`), le même à chaque date d'une série. Restent au
  Studio du siège : le panorama (une photo très large découpée) et la frise de la grille Instagram.
- **« Moi-même »** a aussi sa période : « Entre le … et le … », par défaut jusqu'à la fin du mois en cours.
- **Troop** (consultant_BO `trooper/`) lit les mêmes liens par `GET /integration/liens`.
- Restent hors du code : les tâches du panel (la dégustation) comme source, qui demandent le jeton du panel ; le
  budget de Troop des franchisés.

## Ce qui existait, ce qui était à faire (maquette du 04/12/2026, avant le code)

- **Existe** : l'agent, ses modèles, l'essai du rendu, la préparation et la programmation d'un post, l'accès franchisé à
  Troop, l'éditeur « Créer un post » (`src/views/franchise/PublierView.tsx`) et ses règles du réseau.
- **À faire** : Trooper dans « Créer un post » (une bulle et des propositions, pas une conversation libre) ; la lecture
  des chiffres de la caisse (voir `../chiffres/`) ; les propositions de la semaine, calculées une fois par jour et par
  boutique (tâches, gammes en vente, caisse, campagnes du réseau, calendrier des posts) ; le passage du post par les
  **règles de l'espace franchisé** (délai, quota, validation) : aujourd'hui, le post de Troop part au calendrier du siège
  (`/integration/posts/{id}/programmer`), qui ne les applique pas ; le budget de Troop des franchisés (0 € par défaut).

## À décider

1. Trooper ouvert par défaut dans « Créer un post » (comme ici), ou l'éditeur actuel avec un bouton « Avec Trooper ».
2. Les sources des propositions (les cinq de l'écran 1, ou moins).
3. Les visuels que Trooper peut proposer au franchisé : ses modèles, le visuel de post du réseau, les gabarits chiffre.
4. L'affiche A4 du comptoir, pour les franchisés aussi.
5. Programmer en série (6 posts identiques) ou un post par week-end avec un texte qui change.

`node generer.cjs` dans ce dossier (`SEUL=3-infos` pour un écran).
