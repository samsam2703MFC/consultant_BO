# Deux lignes dans l'éditeur d'un service : l'horaire coupé (maquette, 09/12/2026)

Demande de Sam, devant la fenêtre « Sur mesure » du planning : « je peux mettre 2 lignes dans l'éditeur, il compte alors
comme 2 blocs (horaire coupé) ». **Validée le 09/12/2026 : « ok valide, 1 oui 2 oui, code-le ». Codée le même jour
(section « Code »), pas encore en ligne.**

| Fichier | Ce que c'est |
|---|---|
| `avant.png` | la fenêtre telle qu'elle est : une seule ligne ; en tirer une deuxième remplace la première |
| `apres.png` | la maquette : une deuxième ligne tirée dans un espace libre ; deux blocs, la coupure entre les deux, « retirer » sous chaque ligne, la carte et le pied disent les deux blocs et leur total |
| `planche.png` | les deux côte à côte |
| `chiffres.json` | les chiffres lus à l'écran (départ : aucun service ; arrivée : les deux blocs) |

**Comment elles sont faites.** Le vrai dashboard (site assemblé, `php -S 127.0.0.1:8099`) avec la fausse API des vidéos
(`panel/tools/videos/mock.js` : « Magasin démo », prénoms inventés, jeudi 19/11/2026). Le cas : Emma Garnier (vente), au
repos le vendredi 20 ; 07:00–11:00 puis 15:00–18:30. `node capturer.cjs` refaisait tout — **ne plus le relancer** : la
fenêtre est codée, son « avant » photographierait l'écran d'après. Les chiffres de l'« après » sont
ceux du module (le premier bloc réellement ajouté dans la fausse API, le second tiré) ; seul le dessin des deux lignes
est posé par-dessus (`apres.js`, `apres.css`).

## Ce que propose la maquette

- Tirer dans un espace libre de la piste **ajoute** une ligne (aujourd'hui : remplace la ligne). Chaque ligne garde ses
  deux bords et se déplace ; « retirer » sous une ligne l'enlève. Deux lignes ne se recoupent pas.
- Chaque ligne est un service au panel, comme les horaires coupés d'aujourd'hui (deux blocs dans la semaine).
- La couleur : avec deux lignes ou plus, c'est le **total du jour** qui est jugé (vert de 4 h à 8 h) ; une partie seule
  n'est pas « trop courte » (comme dans l'assistant de la semaine).
- Les services que la personne a déjà ce jour-là s'ouvrent comme des lignes à tirer (aujourd'hui : une barre grise, qu'on
  ne peut pas toucher depuis cette fenêtre).

## Décidé (Sam, 09/12/2026 : « 1 oui 2 oui »)

1. La couleur juge le **total du jour** dès qu'il y a deux lignes (une ligne seule : la sienne, comme avant).
2. **Trois lignes au plus** par jour.

## Code (09/12/2026)

`public/dashboard/equipe.js` et `equipe.css` seulement. **Rien au serveur, aucune route nouvelle** : chaque ligne est un
service, écrit par la route d'un service qui existait (`/dashboard/equipe/service`), l'une après l'autre.

- La fenêtre porte des **lignes** (`st.edit.lignes`, `edition()`), pas un service : tous les services de la personne ce
  jour-là s'y ouvrent, celui qu'on a cliqué est la ligne active. Tirer dans un espace libre ajoute une ligne
  (`traceDebut`), un bord l'ajuste, la ligne se déplace entre ses voisines ; « retirer » sous une ligne (deux ou plus).
- Les règles sont des fonctions d'une ligne, rejouées par les tests : `horsLignes` (la durée jugée), `lignesChev`
  (deux lignes qui se recoupent), `lignesBornes` (l'espace d'une ligne entre ses voisines), `edOps` (l'ordre des
  écritures), `MAX_LIGNES`.
- **L'ordre des écritures** (`edOps`) : les retraits, puis les services déplacés (celui qui s'éloigne avant celui qui prend
  sa place : le panel refuse un service qui en recoupe un autre), puis les blocs ajoutés. Un refus arrête la suite
  (`ecrireShifts`) : rien n'est passé, la fenêtre reste et le dit ; quelque chose est passé, le planning est relu et la
  fenêtre rouverte avec « N écritures sur M enregistrées ; pas 15:00–18:30 : … ». Rien n'est renvoyé seul.

**Ce que la maquette ne disait pas, tranché en codant :**

- Le créneau proposé à l'ouverture (la lettre de la personne) est **remplacé** par la première ligne tirée, comme avant ;
  une fois une ligne tirée ou touchée, tirer ailleurs **ajoute**.
- Un **quart d'heure** reste entre deux lignes : deux lignes qui se touchent ont leurs bords l'un sur l'autre et ne font
  pas une coupure. Deux services déjà plus proches au planning gardent leur place.
- Une carte de la matrice (Matin, Après-midi) s'applique à la **ligne active** ; les autres lignes restent.
- Un clic dans la colonne d'une ligne (au-dessus ou en dessous du trait) la déplace ; un simple clic la choisit.
- « Retirer … du shift » (le bouton rouge) ne reste que pour une ligne seule ; avec plusieurs, « retirer » sous chacune,
  appliqué à l'enregistrement. La troisième ligne atteinte, tirer une quatrième est refusé, et c'est dit.
- La durée d'une partie de moins de 1 h 45 n'est pas écrite sur la piste (la place manque) ; le total est dans la carte
  et au pied.

**Vérifié.** `php panel/bin/tests_equipe.php` (les règles rejouées, l'ordre des écritures contre un panel simulé qui
refuse les recoupements) ; les gestes à l'écran, au banc des vidéos : `node capturer-code.cjs` (le site assemblé servi sur
`127.0.0.1:8099`), 27 contrôles, code 1 si l'un casse. Ses captures :

| Fichier | Ce que c'est |
|---|---|
| `code-1-deux-lignes.png` | deux lignes tirées, la coupure, le total au pied, « Ajouter les 2 blocs » |
| `code-2-semaine.png` | la semaine après l'enregistrement : deux blocs dans la case |
| `code-3-rouvert-deplace.png` | la fenêtre rouverte : les deux services en lignes, la seconde déplacée, la première allongée ; 12 h au total, en rouge |
| `code-4-trois-lignes.png` | trois lignes ; la quatrième refusée |
| `code-5-refus-au-milieu.png` | le panel refuse la deuxième écriture : ce qui est enregistré, ce qui ne l'est pas |

**Pas vu** : la même suite d'écritures contre le vrai TF Buddy (au banc, la fausse API des vidéos). La vidéo d'instruction
de Mon équipe montre la fenêtre à une ligne : à relire (`node panel/tools/videos/a_refaire.js`).
