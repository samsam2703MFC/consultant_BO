# Les posts du community manager : plus de variations, au calendrier, post ou dark post — maquette (10/12/2026)

Sam, devant les trois propositions en ligne (Halle) : « bouton générer plus de variations (fond rouge, …) », puis « dans le
community manager (doit remplacer quasi ou améliorer le créer post, avec les templates and all) », puis « je dois pouvoir
choisir en un clic, pousser sur le calendrier, ensuite dark post ou post ». **Rien n'est codé.**

| Écran | Capture |
|---|---|
| Avant : les trois propositions, comme en ligne (un seul fond, crème) | `avant.png` |
| Après 1 : « Plus de variations » — sous chaque visuel, quatre fonds (Crème, Ruby, Abricot, Noir) ; un clic choisit | `apres-1-variations.png` |
| Après 2 : le calendrier des trois semaines — un clic sur un post, un clic sur un jour, il y va (le calendrier dit « post » ou « dark post ») | `apres-2-calendrier.png` |
| Après 3 : « Modifier » — tout « Créer un post » dans un tiroir : modèle du réseau, produit, texte (trois au choix), visuel (photo, fond), quand et où, puis **Post ou dark post, juste avant « Garder ces changements »** (Sam, 10/12/2026 : « mettre dans le drawer (post ou dark post) juste avant la validation ») | `apres-3-modifier.png` |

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

1. **Les fonds** : Crème, Ruby, Abricot, Noir — ces quatre, et un clic les montre tous sous chaque post (pas de nouvelle
   composition, gratuit, immédiat) ?
2. **Le calendrier** (après 2) : un clic sur le post, un clic sur le jour (glisser-déposer aussi à la souris) ; les jours
   fermés par le réseau et les posts déjà prévus y sont ? Le choix post / dark post est dans le tiroir (après 3).
3. **Dark post** : une publicité seule, au budget pub du mois de la boutique (montant, durée, rayon autour du magasin), sur
   le compte du réseau. La validation du réseau s'applique-t-elle comme aux posts ? Quel montant par défaut ?
4. **« Modifier »** (après 3) : le tiroir reprend les étapes de « Créer un post » pour chaque proposition. Ensuite :
   - **A (recommandé)** : « Créer un post » de Réseaux sociaux reste pour l'instant, le community manager a les mêmes
     outils ; on le retire quand celui-ci fait tout ;
   - **B** : « Créer un post » est retiré tout de suite, le community manager le remplace.
