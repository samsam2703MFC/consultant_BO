# Le message du magasin sur le visuel, trois mises en page au choix (maquette, 16/12/2026)

Demande de Sam (16/12/2026) : « dans le post et surtout dans le visuel, il faut que le message que je mets dans le chat box
se retrouve dans le visuel généré, et donc aussi avoir 3 templates de choix pour la validation finale », puis « oui même
phrase dans 3 mises en page, fais la maquette ».

Rien n'est codé : maquette à valider (règle « avant / après, puis on valide »). Suite de `cm-message-cadre`.

| Fichier | Ce qu'il montre |
|---|---|
| `avant.png` | Aujourd'hui (reconstitué d'après le code) : le bloc « Ton message, vérifié » a un seul visuel, toujours le même (« Aujourd'hui en vitrine », le nom du produit, le prix). Le message n'est que dans le texte. |
| `apres.png` | Proposé : la phrase de Trooper sur l'image, dans trois mises en page côte à côte (Vitrine, Le mot du boulanger, Le rendez-vous) ; un clic choisit (cadre bordeaux), la charte relit aussi la phrase de l'image, « Programmer ce post · Vitrine ». |
| `planche.png` | Les deux, de haut en bas, et les règles. |
| `img/*.jpg` | Les visuels, dessinés par le vrai moteur du Marketing (`banc/rendre.php`). |

Regénérer : `php panel/docs/maquettes/cm-message-visuel/banc/rendre.php marketing/app/api/social panel/docs/maquettes/cm-message-visuel/img`
(il faut `rsvg-convert`, paquet `librsvg2-bin`), puis `node capturer.cjs` dans ce dossier. Rien n'est lu en ligne.

## Les données

- Corbais, comme sur la capture de Sam : Grand Route 20, 1435 Corbais, ouvert de 6 h à 18 h 30.
- Bûche Chocolat – 4/6 personnes, 24,90 € ; la photo est celle des maquettes des posts (`posts-gabarits/img/buche-choco.png`).
- La phrase « Nos bûches sont en magasin dès vendredi » et le texte du post sont ceux que la maquette propose ; en vrai,
  Trooper les écrit (op `annonce`, `trooper/src/annonces_boutique.php`).

## Ce qui change (proposé)

1. **La phrase de Trooper va sur l'image.** Trooper écrit déjà un « titre du visuel » (60 caractères au plus, deux lignes,
   sans prix) et un bandeau, mais le Marketing ne s'en sert pas (`sfAnProposition`, `agentannonce.php` : toujours la
   Vitrine, le Crème, l'accroche et le nom du modèle). Ils passent au dessin.
2. **Trois mises en page, la même phrase** :
   - **Vitrine** (Crème) : la phrase en titre, le nom du produit en accroche manuscrite, la photo et la pastille du prix,
     le bandeau de Trooper (« Dès le vendredi 18 décembre · ouvert de 6 h à 18 h 30 ») ;
   - **Le mot du boulanger** (Abricot) : la phrase en grand, entre guillemets, signée « L'équipe de Corbais », le produit
     en petit avec son nom ; pas de prix ;
   - **Le rendez-vous** (Noir) : le nom du produit en accroche, la phrase en titre, le jour, les heures du magasin en
     grand, le produit, « À très vite en boutique » ; pas de prix.
   Les fonds sont ceux conseillés pour chaque mise en page. Vitrine est choisie par défaut.
3. **La phrase dans la langue de la Page** (le néerlandais seul à Halle), comme le texte.
4. **La photo ne bouge pas** : la place d'un titre sur deux lignes est toujours gardée (une ligne laisse de l'air).
5. **La charte relit aussi la phrase de l'image** (une ligne « La phrase de l'image » dans « Relu contre la charte du
   réseau ») ; hors charte, rien ne se programme.
6. **Le choix est un rang, pas une image** : « Programmer ce post » envoie la mise en page choisie, et le Marketing
   redessine ce visuel lui-même (rien du navigateur n'entre dans l'image, comme aujourd'hui).
7. **Un défaut corrigé au passage** : dans « Le mot du boulanger », le « » » final pouvait partir seul sur sa ligne ; le
   dernier mot descend maintenant avec lui (`socVaSvgMot`). Le banc le montre avec ce seul changement (`socVaSvgMotBanc`).

## Ce que cela demande

- Marketing (`api/social/src/agentannonce.php`) : `apercu` dessine les trois (titre et bandeau relus : 60 caractères, ni
  prix, ni €, ni %, ni lien) ; `programmer` reçoit `mise` (vitrine, mot, rdv) et redessine celle-là ;
  `visuel_affiche.php` : les données de la phrase (`titre`, `mot`, `periode`, `accroche`) pour une annonce, et la
  correction du « » ».
- Cockpit (`panel/src/assistant_annonce.php`, `dashboard.js`, `dashboard.css`) : la phrase et le bandeau de Trooper vont à
  l'aperçu ; la charte relit la phrase de l'image ; l'écran montre les trois et garde le choix ; `programmer` envoie la
  mise en page.
- Trooper : rien de nouveau, il écrit déjà la phrase et le bandeau.

## À trancher

- Le mot du boulanger et le rendez-vous ne montrent pas le prix (ces mises en page n'ont pas de pastille). C'est voulu
  ainsi aujourd'hui ; à dire si le prix doit y être.
  Tranché par Sam (16/12/2026, « Coder la maquette ») : sans prix, comme la maquette.

## Code (16/12/2026)

- **Marketing** : `socVaAnnonce` (`visuel_affiche.php`) met la phrase dans la mise en page (Vitrine et Rendez-vous : en
  titre, la place de deux lignes gardée, `SOC_VA_DEUX_LIGNES` ; Le mot du boulanger : en grand, `socVaMotLignes` ne laisse
  jamais « » » seul) ; `agentannonce.php` : `apercu` rend `images` {vitrine, mot, rdv} et `mises` quand il reçoit la phrase,
  `programmer` reçoit `mise` (422 hors des trois) et `bandeau`, et relit la phrase et le bandeau (`sfAnVisuelTexte` :
  60 / 40 caractères, ni prix, ni €, ni %, ni lien, ni @, ni #). Sans `mise` (un cockpit d'avant) : rien ne change.
- **Trooper** : la consigne dit que le titre du visuel est la phrase écrite sur l'image, sans prix, dans la langue de la Page.
- **Cockpit** : l'aperçu envoie la phrase et le bandeau gardés (90 s) et garde `images` en liste blanche (`agnImages`) ;
  `programmer` reçoit `mise` (Vitrine sans elle ; 422 avant toute réservation pour une mise inconnue ou pas dessinée).
  Une annonce sans `images` (un Marketing d'avant, ou gardée avant) part comme avant, sans `mise`.
- **Écran** : les trois côte à côte, un clic choisit (bordure de l'accent, « · choisie »), « Programmer ce post · <nom> »,
  la ligne « La phrase de l'image » de la charte, la mise en page dite une fois programmé, figée ensuite.

Banc : `php banc/rendre_code.php marketing/app/api/social <rendus>` (les trois visuels du vrai moteur, et la phrase d'une
ligne : la photo à la même place), puis, le site assemblé servi sur 127.0.0.1:8099,
`node capturer-code.cjs <rendus>` : 19 gestes, captures `code-1-trois.png`, `code-2-mot.png`, `code-3-programme.png`,
`code-4-avant.png` (un Marketing d'avant). Tests : `php panel/bin/tests_assistant_annonce.php` (55),
`marketing/app/api/social/bin/tests.php` (MySQL), `php trooper/tests/boutiques.php`. Pas encore vu en ligne.
