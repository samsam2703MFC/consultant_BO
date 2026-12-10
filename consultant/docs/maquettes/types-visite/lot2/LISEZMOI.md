# Lot 2 « Formulaires dans TF Buddy » : avant / après (10/12/2026)

Conception : `docs/superpowers/specs/2026-12-09-visites-types-controles-rapport-design.md` (§5.2, §5.4, §7 lot 2). À valider
par Sam avant tout code.

| Fichier | Ce qu'il montre |
|---|---|
| `cote-types.png` (`avant-types.png`, `apres-types.png`) | Types de visite › Régulière. Après : chaque contrôle est une tâche TF Buddy (« visite seulement » ou « aussi au magasin »), avec photo (aucune, facultative, obligatoire), réponse et score ; poignées pour l'ordre ; une ligne ouverte (le frigo : néerlandais, photo, réponse « nombre · °C · 0 à 4 », score) ; « Ajouter un contrôle » cherche dans les tâches TF Buddy ou crée une tâche de visite ; « + Module » ; le pied dit quand la checklist « Visite · Régulière » a été écrite et relue |
| `cote-controles.png` (`apres-controles.png`) | Le nouvel onglet Contrôles : toutes les tâches utilisées en visite, leur module, leurs réglages et les types qui les utilisent ; une tâche introuvable chez TF Buddy en rouge |
| `cote-page-franchise.png` | La page du franchisé, visite en visio : la carte « Photos à envoyer avant la visio » (reçues, et un bouton Photo pour les autres) |
| `cote-courriel.png` | L'ordre du jour d'une visite en visio : la liste des photos à envoyer avant, sur sa page |
| `cote-tablette.png` | La tablette : un contrôle « sans réponse » (la photo suffit, il ne compte pas dans le score) à côté d'un contrôle ordinaire |
| `reel-tablette.png` (`reel-tablette.js`) | Capture réelle de la tablette (Task 6), à comparer à `apres-tablette.png` : l'étape Visuel du contrôle guidé, la photo des bons de commande prise (« vu : la photo suffit », « photo obligatoire · ne compte pas dans le score »). `visites.js` tel quel, API simulée en local (GET /visites/app) ; magasin, visite, heures et photos (des aplats) sont des exemples |
| `apres-essai.png` | Ce que listera l'essai du passage des 8 types (chiffres tirés du code : 6 checklists, 77 tâches de visite, 17 sous-catégories) |

**Une correction au passage** : l'écran du lot 1 écrit « photo obligatoire » pour tout point qui a une photo. La tablette, elle,
n'exige la photo que des points `photoExigee` (la charte de communication) : pour les autres, la photo est facultative. L'après
écrit donc « facultative », et le passage reprend ce que fait la tablette aujourd'hui.

**D'où viennent les données.** Les types, modules, contrôles, libellés, néerlandais et réglages viennent du code
(`../defauts.php` : `vcTypes()` sans base). Les tâches du magasin nommées sont réelles (« 1.2.03 · Période de Fêtes »,
`consultant/bin/checklist_periode_fetes.php`). Sont des **exemples** : les magasins et le consultant (« Magasin A »,
« Consultant A »), les numéros TF Buddy (checklist 212, tâche 4812), la date d'écriture, la tâche introuvable, le réglage du
frigo, l'ajout des bons de commande à la Régulière et les photos déjà reçues. Les tâches TF Buddy ne se lisent pas depuis une
session cloud (401) : la recherche « comptoir » est faite à la main.

**Comment c'est fait.** `generer.js` ouvre le cockpit **hors ligne pour l'API** (31 appels, tous servis en local), comme
`../generer.js` : l'avant est l'écran tel que le code de la branche par défaut le dessine ; l'après est le même écran, où le
contenu changé est dessiné par-dessus avec les classes du cockpit. Le courriel, la tablette et l'essai sont des pages
statiques (la tablette n'est pas l'écran réel : elle montre seulement la ligne qui change). Régénérer :
`node consultant/docs/maquettes/types-visite/lot2/generer.js` (php et Playwright requis).

## Après réel (10/12/2026)

Captures du code réel (API simulée en local, données d'exemple comme ci-dessus), à comparer aux « après » :

| Fichier | Script | Ce qu'il montre |
|---|---|---|
| `reel-types.png` | `reel.js` | Types de visite › Régulière, formulaire TF Buddy (Task 5) |
| `reel-controles.png` | `reel.js` | L'onglet Contrôles (Task 5) |
| `reel-tablette.png` | `reel-tablette.js` | Le contrôle « sans réponse » sur la tablette (Task 6) |
| `reel-page-franchise.png` | `reel-franchise.js` | La carte « Photos à envoyer avant la visio » (Task 7) |
| `reel-courriel.png` | `reel-franchise.js`, `reel-franchise.php` | L'ordre du jour avec `{photos}`, rendu par le vrai code (Task 7) |

Écarts avec les maquettes :

- **Types** : un champ Nom pleine largeur et les boutons « Fermer » et « Retirer du type » dans la ligne ouverte ; le pied dit
  « n° 212 · 23 tâches dans l'ordre » sans « écrite et relue le … » (le serveur ne donne pas de date d'écriture) ; la recherche
  trie par nom et montre où chaque tâche est déjà (les trois « Comptoir … » sont dans « Planogramme ») ; les flèches ↑ ↓ ne
  s'affichent qu'au survol ou au clavier.
- **Contrôles** : les 79 tâches sont listées (la maquette en montrait 14 puis « … 63 autres »), triées par module puis par nom ;
  une tâche encore dans aucun type écrit « aucun type » ; le titre est à la taille des titres du lot 1.
- **Tablette** : la disposition est celle de la tablette (Façade est dans « L'extérieur », le bouton « 1 photo » s'étire, la
  vignette suit le bouton, un champ « Remarque… » reste). L'écran des réglages (formulaire de la Régulière) n'a pas de maquette.
- **Page du franchisé et courriel** : lignes un peu plus hautes (bouton Photo de 40 px) ; dans le courriel, `{photos}` est un
  paragraphe séparé de la ligne de visio, avec sa phrase « La visite se fait en visioconférence : », un lien cliquable, la durée
  « 90 min » et le logo du gabarit réel.

