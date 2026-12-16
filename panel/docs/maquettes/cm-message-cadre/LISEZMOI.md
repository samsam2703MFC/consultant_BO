# Le community manager fait passer le message du franchisé, dans le cadre (maquette, 16/12/2026)

Demande de Sam (16/12/2026) : « fais un post sur la galette des rois expliquant la promotion de précommande et que les
dégustations se font en magasin tout le mois de décembre » ; « quand dans l'agent AI de community manager je tape ce genre
de texte, l'agent doit pouvoir de façon cadrée transmettre le message dans le post, ou encore ceci doit être repris dans les
data de la campagne commerciale » ; « en général je dois pouvoir donner au community manager (le franchisé) le message à faire
passer, et le community manager doit vérifier si c'est dans le cadre » ; « il faut permettre à Trooper d'écrire le message
que le franchisé veut donner, mais il faut aussi pouvoir arbitrer si c'est bon ou pas ».

Rien n'est codé : maquette à valider (règle « avant / après, puis on valide »).

| Fichier | Ce qu'il montre |
|---|---|
| `avant.png` | Aujourd'hui, reconstitué d'après le code : le message devient un thème de quelques mots, le post garde le texte du modèle (« Produit du jour »). La promotion de précommande et les dégustations n'y sont pas. |
| `apres-1-cadre.png` | Il relit le message, point par point, contre les données du réseau (« Ton message, vérifié ») et demande ce qui manque (les dégustations : le réseau dit le week-end à 11 h). |
| `apres-2-post.png` | Le post : visuel 4:5 (titre sur deux lignes réservées, photo à sa place), texte écrit par Trooper en néerlandais (Halle), sa relecture en français, et d'où vient chaque fait. |
| `apres-3-arbitrage.png` | Le siège arbitre (Marketing › Réseaux sociaux › Calendrier, un post « À valider ») : ce que le magasin a demandé, le texte de Trooper, l'avis de Trooper point par point ; « Approuver », « Approuver avec le week-end », « Corriger le texte », « Refuser… » avec un motif. À droite, le réglage du réseau « Le message du magasin ». |
| `apres-4-franchise.png` | Le franchisé voit l'arbitrage dans son agent : « Envoyé au réseau, à valider », puis approuvé (et programmé) ou refusé avec le motif, et « Refaire avec le motif ». |
| `apres-5-campagne.png` | L'autre voie : un bloc « Le message » (ce qu'il faut dire, ce qu'il ne faut pas dire) sur la campagne commerciale, que le community manager prend comme cadre. |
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
3. **Le siège arbitre.** Un post écrit sur un message du franchisé arrive « À valider » au calendrier du siège, avec la
   demande du magasin et l'avis de Trooper (vérifié · dit par le magasin, à trancher · hors du cadre). Le siège approuve,
   approuve avec la version du réseau (un point « à choisir » remplacé par ce que dit le réseau, le texte réécrit par
   Trooper), corrige le texte, ou refuse avec un motif choisi ou écrit (plus de fenêtre du navigateur). Le motif revient au
   franchisé dans son agent, et Trooper le reprend s'il refait le post. Un réglage du réseau dit quand arbitrer : toujours
   (proposé pour commencer), seulement s'il reste un point non vérifié, ou fermé (les modèles seuls, comme aujourd'hui).
   Le magasin le lit, il ne le règle pas.
4. **Ou le message vient de la campagne.** Un bloc « Le message » sur la campagne commerciale (cockpit › Marketing) : quand
   le magasin y est, ce message est le cadre, et ce que le franchisé ajoute est relu contre lui.

## Ce que cela demande

- Troop (`trooper/src/boutiques.php`) : son prompt dit aujourd'hui « jamais de texte de post à écrire » ; une phase
  « relire le message » (outil de fin avec les affirmations) et un texte écrit pour le modèle « Le message du magasin ».
- Marketing (`api/social/src/assistant.php`, `agentboutique.php`) : la vérification de chaque affirmation (promotions,
  catalogue, checklists lues par l'API, campagne), la relecture du texte (aucun chiffre hors des données), le modèle.
- Cockpit (`panel/src/assistant_magasin.php`, `assistant_posts.php`, `dashboard.js`) : `posts.idee` garde le message entier
  (200 caractères aujourd'hui), le tableau « Ton message, vérifié », les choix ; la consigne `agtCadre` ne vide plus une
  demande hors des règles sans le dire.
- Arbitrage (application Marketing, `src/views/social/CalendrierView.tsx` et l'API Social) : le tiroir d'un post « À
  valider » montre la demande du magasin et l'avis de Trooper, gardés avec le post ; « Approuver avec la version du
  réseau », « Corriger le texte », « Refuser… » avec des motifs (à la place de `window.prompt`) ; le réglage « Le message
  du magasin » dans les Règles. Le retour (approuvé, refusé et son motif) est relu par le dashboard dans le calendrier.
- Option 4 : le champ « Le message » de la campagne (Marketing, une migration `mar_`), lu par `socOperations`.

## À décider

1. Voie 1 (le message vérifié dans le chat), voie 4 (le message de la campagne), ou les deux. Les deux sont proposées.
2. Qui arbitre : « Toujours à valider » (proposé pour commencer), ou « À valider s'il reste un point » (tout vérifié : il
   part seul) ? Le réglage permet de changer plus tard.
3. Les dégustations : le franchisé peut-il annoncer un événement que le réseau n'a pas prévu (« tous les jours, je
   l'organise ») ? Proposé : oui, dit comme le sien, et le siège tranche (« Approuver avec le week-end » remet ce que dit le réseau).
