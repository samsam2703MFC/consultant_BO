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

## À décider avant de coder

1. **Les pages** : ces deux pages du catalogue seulement, ou aussi le lecteur des vidéos du dashboard magasin (le carré à
   côté d'Assistant IA) et l'onglet Manuel de la tablette ?
2. **Qui répond** : aujourd'hui Trooper ne répond pas aux franchisés (`acces.ouvert` à 0, budget du profil franchisé à 0 €).
   Le Formateur ici parle aux magasins : il faut ouvrir Trooper au profil franchisé (et aux équipes ?) avec un budget.
3. **Où le coder** : le socle Trooper passe dans le dépôt WSB (décision du 04/12/2026) ; brancher ces pages sur le
   `trooper/` d'ici ou attendre le socle.
