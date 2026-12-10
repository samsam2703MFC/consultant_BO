# Les visuels des posts de l'Assistant IA, au niveau de Trooper — maquette (10/12/2026)

Sam : « la qualité des visuels des posts réalisés est moins bonne dans l'Assistant IA que dans Trooper, peux-tu faire le
fix ? ». **Rien n'est codé.**

## D'où vient l'écart

Les posts que prépare le community manager du dashboard (« Préparer mes posts ») ont le visuel des modèles de « Créer un
post », dessiné par le moteur du Marketing (`marketing/app/api/social/src/visuel.php`, `socVisSvg`, appelé par
`sfAbVisuel` de `agentboutique.php`). Trooper (`/trooper`) dessine les siens à partir de ses modèles
(`trooper/visuel/modeles/produit-4x5.svg`, `annonce-4x5.svg`), que Troop remplit puis regarde avant de les rendre. Au banc,
le **vrai** moteur du Marketing sur les modèles livrés (`sfModelesDefaut`) et une vraie photo du webshop montre trois
différences :

1. **Le format** : le Marketing rend un carré (1080 × 1080 : `sfAbVisuel` ne passe pas de format), Trooper un 4:5
   (1080 × 1350), qui prend plus de place dans le fil d'Instagram et de Facebook.
2. **La photo** : le Marketing pose la photo du webshop avec son fond gris, dans un cadre gris, recadrée. Trooper la
   détoure (`#detourer`, `tr_visuel_detourer` : fond uni retiré, gratuit, sans service extérieur) et la met en grand.
3. **L'événement** : sans photo déposée, le modèle « Événement en boutique » est un fond uni avec un titre (« Événement à
   Halle ») et la phrase ; Trooper pose le jour et l'heure en grand et la façade du magasin, dessinée (celle du site).

Et ce que Trooper ajoute partout : le cadre Ruby, le nom du magasin sous le logo, une accroche manuscrite, le prix dans la
pastille Ruby, le bandeau Abricot, l'adresse du magasin en pied.

| Avant | Après |
|---|---|
| `avant-1-propositions.png` : les trois propositions, aux visuels du vrai moteur du Marketing | `apres-1-propositions.png` : les mêmes, au dessin de Trooper |
| `avant-2-visuels.png` : Produit du jour, Promotion en %, Événement en boutique (moteur du Marketing, modèles livrés) | `apres-2-visuels.png` : les trois au dessin de Trooper (4:5, détouré, façade du magasin, néerlandais d'abord à Halle) |

Les « après » sont rendus par le moteur de Troop (`tr_visuel_rsvg`, mêmes polices) depuis la structure de ses deux
modèles ; textes, prix, dates sont fictifs. Dans `apres-1`, les textes des cartes sont ceux du banc, pas ceux des visuels.

    php panel/docs/maquettes/posts-visuels-trooper/banc/rendre_avant.php marketing/app/api/social <dossier> <photo.jpg>
    php panel/docs/maquettes/posts-visuels-trooper/banc/rendre_apres.php

## Questions

1. **Qui dessine** :
   - **A (recommandé)** : le serveur du Marketing, au dessin de Trooper : deux gabarits de plus dans son moteur (produit,
     annonce), en 4:5, la photo du webshop détourée comme Trooper, la façade du magasin pour un événement. Gratuit,
     immédiat, le même rendu à chaque fois ; les règles du modèle (prix du magasin, remise bornée, offres) restent
     écrites par le serveur, jamais par le modèle d'IA.
   - **B** : Troop compose chaque visuel, comme l'affiche (une composition par post, au budget IA du magasin, une
     minute environ chacune ; chaque post différent). Le prix et la remise sont alors vérifiés dans son dessin.
2. **Le format** : 4:5 pour les posts de l'agent (dessiné), au lieu du carré ?
3. **« Créer un post »** de l'espace boutique (Réseaux sociaux) dessine avec le même moteur : on lui donne aussi ce dessin,
   ou seulement aux posts de l'agent ?
