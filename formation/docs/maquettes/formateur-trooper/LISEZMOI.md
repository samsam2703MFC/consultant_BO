# Le Formateur de Trooper dans la Médiathèque et le Manuel opératoire — maquette (04/12/2026)

Sam : « il faut que l'agent Trooper formation soit dans le vidéo et manuel opératoire pour demander comment il peut
aider ; faire une maquette en screenshot ».

**L'agent** : le poste `formateur` de Trooper (MET-32, `trooper/src/caractere.php` › `TR_ROLES`), son portrait du pack
(humeur 2 · content, `trooper/public/trooper/metiers/`).

**Les pages** : celles du catalogue des manuels (`formation/public/formation/catalogue/`) — la Médiathèque (`#/videos`)
et le feuilletage du Manuel opératoire (`#/m/operatoire`, ici ouvert sur l'article 0.0.75, la page Caisse).

## Ce qui est proposé

Le dessin est celui de la vraie page de Trooper (Sam : « utiliser le design du vrai Trooper formateur » ;
`trooper/public/trooper/app.css`, maquette C2) : la bulle de bande dessinée (filet #1B1F4B, ombre pleine), le nom du poste
en Vank rubis, les puces des demandes, la saisie en pilule et le micro rond rubis, la scène beige, le Formateur à sa
taille de la page (150 × 131) avec son halo d'humeur.

- **Fermé** : en bas à droite, le Formateur et, au-dessus de lui, sa bulle — « Bonjour ! Comment puis-je t'aider ? »
  (dans le manuel : « Une question sur cet article ? ») ; ✕ la referme pour la visite. Rien ne cache les boutons de la
  page (les flèches du feuilletage restent libres).
- **Un clic** : une petite scène de Trooper — le Formateur en bas à gauche, sa bulle qui dit où l'on est et demande
  comment aider, trois demandes propres à la page, « Écris au Formateur… » et le micro (la voix de Trooper).
  - Médiathèque : Corriger un ticket · Par où commencer ? · Demander une vidéo.
  - Manuel : Résume-le en 3 points · Pose-moi 3 questions · La vidéo du geste.

## Les captures

| Fichier | Quoi |
|---|---|
| `0-avant-apres.png` | la planche : avant · après fermé · après ouvert, pour les deux pages |
| `1-avant-mediatheque.png`, `2-avant-manuel.png` | aujourd'hui |
| `3-apres-mediatheque.png`, `5-apres-manuel.png` | il se présente |
| `4-apres-mediatheque-ouvert.png`, `6-apres-manuel-ouvert.png` | la conversation |

« Avant » est la vraie page, servie en local ; ses lectures viennent du dépôt (`banc.cjs` : les articles, SOP et checklists de
`formation/data/formation/`, le registre `panel/public/dashboard/videos/videos.json`), pas de la base en ligne : les nombres
diffèrent de ceux du serveur, la mise en page est la même. « Après » pose l'agent par-dessus (CSS et HTML de
`capturer.cjs`) ; le code n'est pas touché.

```bash
php shared/bin/assembler_public.php /tmp/site && php -S 127.0.0.1:8099 -t /tmp/site
```

```bash
node formation/docs/maquettes/formateur-trooper/capturer.cjs
```

## Décidé (04/12/2026)

Sam : « ok valide, 1 oui, 2 ouvrir aux franchisés, 3 ici ».

1. **Les pages** : ces deux pages du catalogue d'abord (codées) ; le lecteur des vidéos du dashboard magasin et l'onglet
   Manuel de la tablette suivront, après leur propre maquette avant / après : `suite/` (`suite/LISEZMOI.md`, à valider).
2. **Qui répond** : le Formateur est ouvert aux franchisés (et aux consultants), avec un budget à lui — 0,50 € par
   personne et par jour, 5 € par jour pour tout le réseau —, réglé au back office de Trooper (Budget › « Le Formateur des
   manuels »). Le reste de Trooper ne s'ouvre pas avec lui.
3. **Où le coder** : ici, dans `trooper/` de consultant_BO.

## Le code

- L'écran : le composant de Trooper, `trooper/public/trooper/formateur/formateur.js` et `formateur.css` (d'abord écrit dans
  le catalogue, déplacé chez Trooper avec la suite pour servir aussi au dashboard et à la tablette ; chargé par `index.html`
  du catalogue ; `catalogue.js` dit où l'on est : `window.CtCatalogue.ou()` et l'événement `ct:ou`). La suite (lecteur du
  dashboard, tablette) : `suite/LISEZMOI.md` › Le code.
- Le serveur : `trooper/src/formateur.php`, `trooper/public/trooper/api/formateur.php` (voir `trooper/CLAUDE.md`).
- Une différence avec la maquette : dans la Médiathèque, « Corriger un ticket » devient **« Faire les horaires »** —
  aucune vidéo du registre ne montre la correction d'un ticket ; « Mon équipe : faire ses horaires » existe.
- Une connexion est demandée dans la bulle (téléphone et mot de passe de l'ERP, comme Trooper) : le cockpit est en accès
  « ouvert », le catalogue ne sait pas qui le lit.

### Les captures du code

| Fichier | Quoi |
|---|---|
| `code-1-mediatheque.png` | il se présente dans la Médiathèque |
| `code-2-connexion.png` | un clic, pas connecté : il demande le compte de l'ERP |
| `code-3-mediatheque-ouvert.png` | connecté : l'accueil et les trois demandes |
| `code-4-mediatheque-reponse.png` | « Faire les horaires » : la vidéo trouvée, son lien |
| `code-5-manuel.png`, `code-6-manuel-ouvert.png` | dans le Manuel opératoire, sur l'article de la page Caisse |
| `code-7-manuel-reponse.png` | « Résume-le en 3 points » : il sait quel article on lit |

Le vrai widget, le vrai Trooper (SQLite, faux ERP), le vrai registre des vidéos ; **les réponses sont celles du faux Claude
des tests** (`trooper/tests/faux_claude.php`), écrites d'avance : le vrai Claude en écrira d'autres. Le script vérifie aussi
au clavier que les flèches tapées dans le Formateur ne tournent pas les pages et qu'Échap ne ferme que lui.

```bash
node formation/docs/maquettes/formateur-trooper/code.cjs
```
