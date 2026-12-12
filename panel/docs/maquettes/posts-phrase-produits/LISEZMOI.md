# Plusieurs produits et une phrase à choisir (maquette, 12/12/2026)

Sam, devant un post prêt de Halle (« Offre spéciale », Cannelloni + stokbrood) : « Est-ce qu'il y a moyen d'avoir un
template mise en avant de plusieurs produits avec une phrase qu'on peut choisir ? (garder la typo) Mettre un texte type
dans une text box que le franchisé peut adapter. » **Rien n'est codé.**

| Fichier | Ce que c'est |
|---|---|
| `avant-capture-sam.png` | Aujourd'hui : un produit par post, le titre est le nom du produit |
| `avant-apres.png` | Avant, la carte du post proposée (la case de la phrase, les produits), le menu « Phrases du réseau » ouvert, et quatre visuels |
| `img/rendus/*.jpg` | Les visuels, dessinés par le vrai moteur du Marketing (`visuel_affiche.php`), photos de Halle |
| `banc/rendre.php`, `capturer.cjs` | Les rejouer : `php banc/rendre.php marketing/app/api/social <sortie>`, puis `node capturer.cjs` |

## Ce qui est proposé

- **La mise en page « La sélection »** (déjà en ligne : trois produits et « Notre sélection ») devient le modèle demandé :
  son titre fixe est remplacé par **la phrase**, à la même typo (l'accroche manuscrite, puis la phrase en Vank, en
  capitales, une ou deux lignes) ; **2 à 4 produits** au lieu de 2 à 3, posés sur une même ligne, leur nom dessous, le
  prix avec l'interrupteur Prix. Fond, bandeau, adresse : comme aujourd'hui.
- **Les photos ne bougent pas avec la phrase** (12/12/2026, Sam, pendant la maquette : « faire toujours en sorte que les
  photos aient la même taille que s'il y avait deux lignes (leçon pour community manager) ») : la place de la phrase est
  toujours celle de deux lignes ; une phrase d'une ligne laisse l'air dessous, les produits gardent leur taille et leur
  place. Règle du dessin, pas un choix du franchisé.
- **Sous le post, « La phrase »** : « Phrases du réseau ▾ » (des phrases types écrites par le réseau au Marketing, en
  français et en néerlandais) remplit la case de texte ; le franchisé l'adapte ou la réécrit, 45 caractères au plus.
- **« Les produits · 3 sur 4 »** : les produits du post, « changer » ouvre la liste des produits (gamme, webshop, comme
  aujourd'hui).
- **Le texte du post** reprend la phrase en première ligne, puis les produits et les heures (texte du modèle du réseau).

Ce qui ne change pas : aucun prix, remise ni date tapés (le prix et les promotions restent ceux de TF Buddy) ; aucun
modèle d'IA dans le dessin ; « Programmer » reste le clic du franchisé.

## Une règle qui change

Jusqu'ici, « rien du navigateur n'entre dans un post » : seule la phrase d'un événement du plan du mois va sur un visuel,
relue au Marketing et validée par le réseau. La phrase adaptée serait le deuxième texte du franchisé sur un visuel, avec la
même garde : **une phrase du réseau part comme aujourd'hui ; une phrase changée passe « À valider » par le réseau.**

## Questions

1. **Où** : sur « La sélection » (recommandé, une mise en page de moins à apprendre), ou une onzième mise en page à part ?
2. **La validation** : une phrase changée passe « À valider » par le réseau (recommandé), ou elle part sans validation
   (le Marketing refuse seulement un prix, un % ou une date tapés) ?
3. **Les phrases types** : je pars des six de la maquette (toute l'année et décembre), réglables ensuite au Marketing ?
4. **L'accroche manuscrite** (la petite ligne au-dessus) : elle suit la phrase type choisie, ou elle aussi dans une case ?

## Code (12/12/2026, Sam : « Coder avec les recos »)

Les quatre réponses recommandées : sur « La sélection », 2 à 4 produits ; une phrase changée passe « À valider » ; les
phrases de la maquette, réglables au Marketing ; l'accroche suit la phrase choisie.

- **Le Marketing** (`marketing/app/api/social/src/`) :
  - `assistant.php` : les phrases du réseau (`SF_CM_PHRASES_DEFAUT`, ou le réglage `cm_phrases` s'il est posé ;
    une phrase de décembre ne vaut qu'en décembre). `sfCmPhrases` les rend dans la langue de la boutique, avec la
    française dessous à Halle. `sfCmPhrase` relit celle d'une proposition :
    - vide : la première du réseau ;
    - une du réseau (casse et espaces ignorés) : son accroche ;
    - sinon celle du franchisé (`phraseLibre`), refusée au-delà de 45 caractères, avec un chiffre, un €, un %, un lien,
      un @ ou un #.

    Elle ouvre le texte du post (`sfCmAvecPhrase`). Trois autres produits au plus (`SF_CM_AUTRES_MAX`) : n'importe quel
    produit du catalogue qui a une photo, pas seulement ceux de la même gamme.
  - `visuel_affiche.php` : `socVaSvgSelection` dessine la phrase à la typo du titre, sous son accroche (sinon la gamme).
    La place est toujours celle de deux lignes (Sam : « faire toujours en sorte que les photos aient la même taille que
    s'il y avait deux lignes »). Deux à quatre produits sur une même ligne, rognés, le groupe centré.
  - `agentboutique.php` : la route des produits rend `phrases`, `phraseMax` et `autresMax`. À la programmation, la phrase
    part avec le post, et une phrase du franchisé demande la validation du réseau.
  - `franchise.php` : `sfPostCreer` met la phrase en tête du texte publié (le néerlandais à Halle). Le post passe
    « À valider » quand la phrase est du franchisé, et seulement pour un post de l'agent (« Créer un post » ignore
    `phraseSelection`).
  - Recette : `bin/tests.php`, 1141 ok.
- **Le relais** (`panel/src/assistant_posts.php`) :
  - `phraseSelection` est dans `AGP_CHAMPS` (une ligne, 60 caractères au plus : `agpPhrase`) ;
  - `phraseSelection`, `accrocheSelection` et `phraseLibre` sont dans `AGP_VUS` ;
  - trois autres produits au plus ;
  - `agpProduits` laisse passer les phrases. Avec un Marketing d'avant, il n'y en a aucune et l'écran ne montre pas la case.
- **L'écran** (`ipvPhraseRang`, `dashboard.js` ; `.ipv-ph*`, `dashboard.css`) : sous un post « La sélection », dans la carte
  comme dans le tiroir :
  - « La phrase » et « Phrases du réseau ▾ » (la liste dans la carte, par groupe) ;
  - la case de deux lignes, avec son compte « n / 45 » qui suit la frappe sans redessiner. La phrase part quand on quitte
    la case ou sur Entrée, et le post est redessiné. Une phrase refusée reste dans la case, la raison est dite sous le post ;
  - « Votre phrase : le post passera « À valider » par le réseau », en or foncé ;
  - « Les produits · n sur 4 », leurs noms, et « changer » : les produits cochés et ceux de la gamme du produit, celui du
    post fixe.
- **Captures** du vrai écran : `code-1-post.png` à `code-5-tiroir.png`. Les visuels sont ceux du vrai moteur (banc
  `banc/rendre_code.php`). Lancer :
  - `php banc/rendre_code.php marketing/app/api/social <rendus>` ;
  - puis `node capturer-code.cjs <rendus>`, le site assemblé servi sur le port 8099. Il fait 20 gestes et sort en code 1
    si l'un échoue.
- **À la mise en ligne** : le Marketing d'abord (une ligne dans `marketing/app/deploy.trigger`), puis le cockpit (une
  ligne dans `shared/deploy.trigger`). Un onglet du dashboard pas rechargé ne montre pas la case : rien n'y casse.
