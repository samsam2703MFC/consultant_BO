# La suite : le Formateur dans le lecteur vidéo du dashboard et dans le Manuel de la tablette — maquette (04/12/2026)

Sam, après la maquette du catalogue : « ok valide, 1 oui, 2 ouvrir aux franchisés, 3 ici ». Le « 1 oui », c'est
d'ajouter aussi ces deux écrans. Le catalogue des manuels est codé (voir `../LISEZMOI.md` › Le code). Pour ces deux
écrans, on montre d'abord la maquette avant / après, et on ne code qu'une fois qu'elle est validée.

**L'agent** : le même Formateur que dans le catalogue (poste `formateur`, MET-32), avec le **dessin du code**
(`formateur.css`, tel quel ; écrit alors dans le catalogue, il est aujourd'hui dans `trooper/public/trooper/formateur/`) et la même API de Trooper (`trooper/api/formateur.php`).

## Ce qui est proposé

### Dashboard magasin · le lecteur des vidéos (`panel/public/dashboard/tutos.js`)

- **Fermé** : la fenêtre du lecteur s'élargit d'une colonne à droite (1040 → 1276 px). Le Formateur s'y tient, les pieds
  au bas de la vidéo, avec sa bulle : « Une question sur cette vidéo ? ». La vidéo garde sa taille et rien ne la couvre,
  ni l'image, ni ses commandes.
- **Un clic** : la colonne prend la largeur de la conversation, et la fenêtre s'élargit jusqu'au bord de l'écran. La
  vidéo rapetisse mais reste entière ; on peut la regarder en parlant. Le Formateur sait quelle vidéo est ouverte :
  « Bonjour ! Tu regardes « Mon équipe : faire ses horaires ». Comment puis-je t'aider ? ». Trois demandes : Résume la
  vidéo · Pose-moi 3 questions · L'article du Manuel.
- Sur un écran étroit (moins de 1000 px), la colonne passe sous la vidéo.

### Tablette du magasin · onglet Manuel (`formation/public/formation/sop/tablette.js`)

- **La liste** : le Formateur en petit, « en ligne » (sa bulle à gauche de son portrait, 84 px de haut), dans le coin
  libre sous la liste. Quand la liste est longue, elle garde une marge en bas pour que la dernière ligne remonte au-dessus
  de lui.
- **Un article ouvert** : le même, au-dessus des deux gros boutons « Précédente » et « Lu · suivante », qui restent libres.
  Sa bulle : « Une question sur cette étape ? ».
- **Un clic** : la carte de l'étape se replie à gauche (le texte reste entier) et la conversation prend la hauteur de la
  carte, à droite. Le Formateur sait quel article et quelle partie on lit : « Tu lis « Les photos de contrôle », partie
  1 sur 12 ». Trois demandes : Explique-moi cette étape · Pose-moi 3 questions · La vidéo du geste. Le balayage et les
  boutons de l'étape restent actifs.

**Un ajout au dessin du code** : la variante « en ligne » de la bulle fermée (`.trf-ag.ligne`, 2 règles, dans
`capturer.cjs` › `LIGNE`). Elle sera écrite dans `formateur.css` avec le code.

## Les captures

| Fichier | Quoi |
|---|---|
| `0-avant-apres.png` | la planche, les deux écrans |
| `1-avant-lecteur.png` | le lecteur du dashboard aujourd'hui |
| `2-apres-lecteur.png` | il se tient à côté de la vidéo |
| `3-apres-lecteur-ouvert.png` | la conversation dans la colonne |
| `4-avant-tablette-manuel.png` | la tablette, Manuel › Manuel opératoire, aujourd'hui |
| `5-apres-tablette-manuel.png` | il se présente, sous la liste |
| `6-avant-tablette-article.png` | un article ouvert, aujourd'hui |
| `7-apres-tablette-article.png` | en petit, au-dessus des boutons |
| `8-apres-tablette-article-ouvert.png` | l'étape à gauche, la conversation à droite |

« Avant » montre les vraies pages, servies en local. Le dashboard utilise la fausse API du tournage des vidéos
(`panel/tools/videos/mock.js` : « Magasin démo », données fictives) ; la tablette lit les documents du dépôt (`../banc.cjs`).
« Après » montre la même page, avec le Formateur et la place qu'on lui ferait, posés par des règles CSS de `capturer.cjs` ;
le code des deux écrans n'est pas touché.

```bash
node formation/docs/maquettes/formateur-trooper/suite/capturer.cjs
```

## À décider avant le code

1. **Qui parle, sur le dashboard ?** Proposé : comme dans le catalogue, on se connecte dans la bulle avec ses identifiants
   de l'ERP, une seule fois. La session du Formateur vaut pour tout le site : quelqu'un déjà connecté dans le catalogue
   est reconnu dans le dashboard. Le budget reste celui du catalogue (0,50 € par personne et par jour, 5 € pour le
   réseau).
2. **Qui parle, sur la tablette partagée ?** Les équipiers n'ont pas tous un compte ERP. Deux possibilités :
   - **A, proposée** : la tablette elle-même. Sa session d'appareil (ouverte par le PIN du magasin) dit de quel magasin
     elle est, et personne n'a à se connecter. Il faut un budget par tablette et par jour (par exemple 0,50 €), compté
     dans les 5 € du réseau. Les conversations sont rangées sous la tablette, pas sous une personne. Trooper ferait
     vérifier le jeton de la tablette par l'API de la Formation, sans lire ses tables.
   - **B** : la connexion ERP dans la bulle, comme au dashboard. Seuls le franchisé et ses responsables pourraient s'en
     servir, avec une déconnexion après 10 minutes sans activité.
3. **La langue** : la tablette est aussi en néerlandais. Proposé : le Formateur répond dans la langue choisie (FR / NL).

## Décidé, puis codé (04/12/2026)

Sam : « ok valide, 1 oui, 2 A, 3 oui ; toujours éviter les pastilles, et à la place mettre des rectangles aux coins
arrondis ».

1. **Le dashboard** : la connexion de l'ERP dans la bulle, comme le catalogue.
2. **A, la tablette parle**. La tablette du magasin est « ouverte » depuis le 06/11/2026 : elle n'a pas de session
   d'appareil tant que personne n'a donné le PIN. Au premier clic, la bulle du Formateur demande donc une fois **le code
   PIN du magasin** (la route qui existe déjà, `sop/tablette/appareil/ouvrir`) ; l'appareil garde son jeton, la lecture
   des manuels reste ouverte sans PIN. L'écran envoie toujours `X-Tablette` (`aucun` sans jeton) : une session ERP ouverte
   dans le même navigateur ne parle jamais à la place de la tablette. Budget : 0,50 € par tablette et par jour, dans les
   5 € du réseau. La conversation est oubliée après 10 minutes sans toucher l'écran.
3. **La langue** : il répond en français ou en néerlandais, celle de la tablette (bulle, demandes et PIN traduits).
4. **Pas de pastilles** : les demandes, la saisie, le micro et les boutons sont des rectangles aux coins arrondis
   (8 à 10 px).

## Le code

- Le composant : `trooper/public/trooper/formateur/formateur.js` et `formateur.css` (servis à `/trooper/formateur/`),
  monté par le catalogue, par le lecteur du dashboard (`panel/public/dashboard/tutos.js`, `tutos.css`, `index.html`) et
  par la tablette (`formation/public/formation/sop/tablette.js`, `tablette.css`, `tablette.html`).
- Le serveur : `trooper/src/formateur.php` (l'identité de la tablette, son budget), `trooper/src/outils.php`
  (`formation_lire` : hors PDG, les paramètres qui désignent un magasin ou une personne sont retirés). Voir
  `trooper/CLAUDE.md` › Le Formateur.

### Les captures du code

| Fichier | Quoi |
|---|---|
| `code-1-lecteur.png` | le lecteur : il se tient à côté de la vidéo, les pieds au bas de l'image |
| `code-2-lecteur-connexion.png` | un clic, pas connecté : le compte de l'ERP dans la bulle |
| `code-3-lecteur-ouvert.png` | connecté : il sait quelle vidéo est ouverte, trois demandes |
| `code-4-lecteur-reponse.png` | « Résume la vidéo » : trois points et la vidéo pour aller plus loin |
| `code-5-lecteur-autre-video.png` | son lien rouvre le lecteur sur l'autre vidéo, la conversation reste |
| `code-6-tablette-manuel.png` | la tablette, Manuel opératoire : en ligne sous la liste |
| `code-7-tablette-article.png` | un article ouvert : entre la carte et les gros boutons |
| `code-8-tablette-pin.png` | un clic, tablette sans jeton : le code PIN du magasin |
| `code-9-tablette-ouvert.png` | la carte se replie à gauche, la conversation à droite |
| `code-10-tablette-reponse.png` | « Explique-moi cette étape » : il sait l'article et la partie |
| `code-11-tablette-nl.png` | la tablette en néerlandais : il répond en néerlandais |
| `code-12-tablette-portrait.png` | en portrait : la conversation en bas, l'étape au-dessus |

Le vrai composant, le vrai Trooper (SQLite, faux ERP, faux cockpit pour le jeton de la tablette), le vrai registre des
vidéos ; **les réponses sont celles du faux Claude des tests** (`trooper/tests/faux_claude.php`). Le script vérifie aussi :
rien dans les vues Ouverture et Franchisé de la tablette, un PIN faux refusé, l'en-tête `X-Tablette: aucun` avant le PIN,
la conversation gardée à l'étape suivante, Échap, le tiroir qui le cache, l'oubli après 10 minutes (horloge simulée).

```bash
node formation/docs/maquettes/formateur-trooper/suite/code.cjs
```
