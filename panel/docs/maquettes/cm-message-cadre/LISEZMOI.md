# Le community manager fait passer le message du franchisé, dans le cadre (maquette, 16/12/2026)

Demande de Sam (16/12/2026) : « fais un post sur la galette des rois expliquant la promotion de précommande et que les
dégustations se font en magasin tout le mois de décembre » ; « quand dans l'agent AI de community manager je tape ce genre
de texte, l'agent doit pouvoir de façon cadrée transmettre le message dans le post, ou encore ceci doit être repris dans les
data de la campagne commerciale » ; « en général je dois pouvoir donner au community manager (le franchisé) le message à faire
passer, et le community manager doit vérifier si c'est dans le cadre ».

Rien n'est codé : maquette à valider (règle « avant / après, puis on valide »).

| Fichier | Ce qu'il montre |
|---|---|
| `avant.png` | Aujourd'hui, reconstitué d'après le code : le message devient un thème de quelques mots, le post garde le texte du modèle (« Produit du jour »). La promotion de précommande et les dégustations n'y sont pas. |
| `apres-1-cadre.png` | Il relit le message, point par point, contre les données du réseau (« Ton message, vérifié ») et demande ce qui manque (les dégustations : le réseau dit le week-end à 11 h). |
| `apres-2-post.png` | Le post : visuel 4:5 (titre sur deux lignes réservées, photo à sa place), texte écrit par Trooper en néerlandais (Halle), sa relecture en français, et d'où vient chaque fait. |
| `apres-3-campagne.png` | L'autre voie : un bloc « Le message » (ce qu'il faut dire, ce qu'il ne faut pas dire) sur la campagne commerciale, que le community manager prend comme cadre. |
| `planche.png` | Tout, de haut en bas. |

Regénérer : `node capturer.cjs` (page locale, rien n'est lu en ligne).

## Les données (réelles, lues le 16/12/2026 en GET sur le site en ligne, boutique de Halle)

- Promotion TF Buddy n° 85 « Pré Commande Galette des Rois » : −5,00 €, du 01/11 au 20/12/2026, tous les jours de 6 h à
  18 h, toutes les boutiques (`GET /franchise/catalogue/offres?produit=p4100013`).
- Galette Frangipane (n° 4100013), 24,90 €, au webshop ; sa photo est celle du webshop (`img/galette.webp`).
- Halle publie en néerlandais seul ; heures 7 h – 19 h.
- Dégustation de galettes : checklist du réseau « 1.2.03 · Période de Fêtes » (samedi et dimanche à 11 h, jusqu'au 31/01/2027).
- Aucune campagne commerciale en cours pour Halle (`GET /franchise/operations` : vide). La campagne du point 3 est un exemple.
- Les textes du post (néerlandais et français) sont ceux que la maquette propose.

## Ce qui change (proposé)

1. **Le message du franchisé n'est plus réduit à un thème.** Le community manager en tire ses affirmations (une promotion, un
   prix, une date, un événement, un produit) et les relit contre les données : les promotions de TF Buddy de la boutique, son
   catalogue, le plan du réseau (checklists), la campagne commerciale s'il y en a une, les règles de « Créer un post ».
   Chaque point : « oui » (vert), « à choisir » (or), « hors du cadre » (bordeaux) avec ce qui existe à la place. Tableau
   sobre, la couleur du texte seule.
2. **Le post porte le message.** Un modèle « Le message du magasin » : Trooper écrit le texte (langue de la Page, et le
   français pour relire). Les chiffres, prix, dates et créneaux ne viennent que des données vérifiées (champs remplis par le
   serveur, comme `{prix}` aujourd'hui) ; un nombre, un € ou une date qui n'en vient pas fait refuser le texte ; ni lien, ni
   @, ni #. La mention de la promotion est celle du réseau.
3. **Ou le message vient de la campagne.** Un bloc « Le message » sur la campagne commerciale (cockpit › Marketing) : quand
   le magasin y est, ce message est le cadre, et ce que le franchisé ajoute est relu contre lui.

## Ce que cela demande

- Troop (`trooper/src/boutiques.php`) : son prompt dit aujourd'hui « jamais de texte de post à écrire » ; une phase
  « relire le message » (outil de fin avec les affirmations) et un texte écrit pour le modèle « Le message du magasin ».
- Marketing (`api/social/src/assistant.php`, `agentboutique.php`) : la vérification de chaque affirmation (promotions,
  catalogue, checklists lues par l'API, campagne), la relecture du texte (aucun chiffre hors des données), le modèle.
- Cockpit (`panel/src/assistant_magasin.php`, `assistant_posts.php`, `dashboard.js`) : `posts.idee` garde le message entier
  (200 caractères aujourd'hui), le tableau « Ton message, vérifié », les choix ; la consigne `agtCadre` ne vide plus une
  demande hors des règles sans le dire.
- Option 3 : le champ « Le message » de la campagne (Marketing, une migration `mar_`), lu par `socOperations`.

## À décider

1. Voie 1 (le message vérifié dans le chat), voie 3 (le message de la campagne), ou les deux. Les deux sont proposées.
2. Un post au texte écrit par Trooper part-il seul (comme « Avec Trooper ») ou « À valider » par le réseau ?
3. Les dégustations : le franchisé peut-il annoncer un événement que le réseau n'a pas prévu (« tous les jours, je
   l'organise ») ? Proposé : oui, dit comme le sien, et le post passe « À valider ».
