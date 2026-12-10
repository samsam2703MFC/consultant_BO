# Les posts du community manager : plus de variations, au calendrier, post ou dark post — maquette (10/12/2026)

Sam, devant les trois propositions en ligne (Halle) : « bouton générer plus de variations (fond rouge, …) », puis « dans le
community manager (doit remplacer quasi ou améliorer le créer post, avec les templates and all) », puis « je dois pouvoir
choisir en un clic, pousser sur le calendrier, ensuite dark post ou post ». Variante A codée le 10/12/2026 (« Code A as drawn ») : section « Code ».

Puis (même jour) : « my community manager : créer des posts suivant les produits désignés et/ou (obligatoirement) les
produits de la gamme actuelle (période) ou campagne commerciale ; ensuite prendre le calendrier, un clic sur le jour, choisir
le post et paramétrer », et « mettre dans le drawer (post ou dark post) juste avant la validation ».

| Écran | Capture |
|---|---|
| Avant : les trois propositions, comme en ligne (un seul fond, crème ; l'agent choisit le jour et le produit) | `avant.png` |
| Après 1 : **ce que les posts mettent en avant** — les produits de la gamme en cours (la période du webshop) et des campagnes du réseau, rien d'autre ; le magasin coche ; un événement en boutique (sans produit) ; variations par produit | `apres-1-produits.png` |
| Après 2 : **les posts sont prêts**, pas encore au calendrier ; quatre fonds sous chaque visuel, un clic choisit ; « Plus de variations » | `apres-2-variations.png` |
| Après 3 : **le calendrier** — un clic sur un jour, on choisit le post parmi ceux qui sont prêts | `apres-3-calendrier.png` |
| Après 4 : **les réglages du post** dans un tiroir — tout « Créer un post » : modèle du réseau, produit (gamme ou campagne), promotion (bornée), texte (trois au choix), visuel (photo, fond), quand et où, puis **post ou dark post juste avant la validation** (« Mettre au 17 décembre ») ; « Programmer » sous le calendrier envoie le lot | `apres-4-reglages.png` |

D'où viennent les produits : la gamme en cours est la période de TF Buddy active sur le webshop
(`product-availability-periods`, que le Marketing lit déjà pour les catalogues) ; la campagne commerciale, une campagne du
réseau du Marketing et ses objectifs produits. Un produit hors des deux n'a pas de post.

Les visuels sont rendus par le **vrai** moteur du Marketing (`socVaPost`, `marketing/app/api/social/src/visuel_affiche.php`)
sur une vraie photo du webshop et la façade de Halle ; les fonds sont un prototype (couleurs échangées rôle par rôle,
logo clair sur un fond foncé, façade teintée) : `banc/rendre_variantes.php`. Textes, dates, budget : fictifs.

    php panel/docs/maquettes/posts-variations/banc/rendre_variantes.php marketing/app/api/social <sortie> <photo.jpg> <facade.webp>
    node panel/docs/maquettes/posts-variations/capturer.cjs

## Ce que la maquette montre aussi

- **Le détourage sur un fond foncé** : la crème blanche de la bûche est prise pour le fond et disparaît en partie (grise sur
  Noir, rosée sur Ruby). Sur Crème on ne le voit pas. À corriger avant d'ouvrir Ruby et Noir aux photos du webshop :
  un détourage qui ne garde que le fond relié aux bords, ou la photo dans son cadre sur un fond foncé.
- **Le dark post n'existe pas pour une boutique** : l'écran Publicités du réseau en crée (`ads.php`, « nouvelle créa »), et
  « Avec Trooper » ne sait que sponsoriser un post publié, au budget pub du mois de la boutique. Un dark post de boutique
  demande une route au Marketing (une pub seule sur le compte publicitaire du réseau, sa zone, sa durée, le budget de la
  boutique), comme « Avec Trooper ».

## Questions

1. **Les produits** (après 1) : seulement la gamme en cours et les campagnes du réseau (un autre produit n'a pas de post) ;
   l'événement en boutique reste possible sans produit ?
2. **Les fonds** : Crème, Ruby, Abricot, Noir, un clic sous chaque post (pas de nouvelle composition, gratuit, immédiat) ?
3. **Le calendrier** (après 3) : un clic sur le jour, puis le post ; les jours fermés par le réseau et les posts déjà prévus
   y sont. Le tiroir s'ouvre ensuite (après 4).
4. **Dark post** : une publicité seule, au budget pub du mois de la boutique (montant, durée, rayon), sur le compte du
   réseau. La validation du réseau s'applique-t-elle comme aux posts ? Quel montant par défaut ?
5. **« Créer un post »** de Réseaux sociaux :
   - **A (recommandé)** : il reste pour l'instant, le community manager a les mêmes outils ; on le retire quand celui-ci fait tout ;
   - **B** : il est retiré tout de suite, le community manager le remplace.

## Code (10/12/2026, « Code A as drawn »)

Codé dans le dashboard (`panel/public/dashboard/dashboard.js`, bloc `IPV`), le relais (`panel/src/assistant_posts.php`) et
le Marketing (`marketing/app/api/social/src/agentboutique.php`, `visuel_affiche.php`, `pubposts.php`). « Créer un post »
reste. Détail : `panel/CLAUDE.md`, « Les posts prêts ».

| Écran codé | Capture |
|---|---|
| Les produits de la gamme en cours et de la campagne, cochés ; variations | `code-1-produits.png` |
| Les posts prêts, un fond d'un clic (le premier passé en Ruby) | `code-2-prets.png` |
| Le calendrier : le jour cliqué demande quel post | `code-3-choisir.png` |
| Le tiroir : modèle passé en Promotion, la remise et la période apparaissent | `code-4-tiroir.png` |
| Le tiroir : dark post, les options de Troop, Instagram éteint | `code-5-dark.png` |
| Programmé : 2 posts, dont 1 en dark post | `code-6-programmes.png` |

Les visuels des captures sont ceux du **vrai** dessin codé (`socVaPost` avec son fond), sur des illustrations du catalogue :

    php panel/docs/maquettes/posts-variations/banc/rendre_code.php marketing/app/api/social <rendus>
    node panel/docs/maquettes/posts-variations/capturer-code.cjs <banc> <rendus>

Ce qui diffère du dessin, et pourquoi :

- **Pas d'événement en boutique** dans les produits : le modèle Événement demande une photo déposée, et rien du
  navigateur n'entre dans un post. Il reste dans « Créer un post ».
- **Pas de « trois textes »** : le texte est celui du modèle de la marque, rempli par le serveur (pas de texte libre, pas
  d'appel au modèle d'IA pour des posts prêts). Pas de « Ma photo » non plus.
- **Les fonds sous un post** sont des cases de couleur, pas quatre vignettes rendues : un rendu coûte, une case non ; un
  clic redessine le post.
- **Pas de story** : le visuel est en 4:5.
- **Le dark post** prend les options de « Avec Trooper » (Coup de pouce, Temps fort…, budget du mois de la boutique), pas
  « 30 € · 3 jours · 10 km » ; il compte dans le quota et suit la validation du réseau ; Facebook seul.
- **Le détourage sur fond foncé** est corrigé (ne retire que le fond relié aux bords) ; une illustration du catalogue (au
  trait) prend la couleur claire d'un fond foncé (elle disparaissait sur Ruby).
- Rien n'a été essayé avec le vrai Meta, le vrai TF Buddy ni le vrai Troop.
