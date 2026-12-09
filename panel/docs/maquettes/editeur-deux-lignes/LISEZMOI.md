# Deux lignes dans l'éditeur d'un service : l'horaire coupé (maquette, 09/12/2026)

Demande de Sam, devant la fenêtre « Sur mesure » du planning : « je peux mettre 2 lignes dans l'éditeur, il compte alors
comme 2 blocs (horaire coupé) ». **Pas encore validée, rien n'est codé.**

| Fichier | Ce que c'est |
|---|---|
| `avant.png` | la fenêtre telle qu'elle est : une seule ligne ; en tirer une deuxième remplace la première |
| `apres.png` | la maquette : une deuxième ligne tirée dans un espace libre ; deux blocs, la coupure entre les deux, « retirer » sous chaque ligne, la carte et le pied disent les deux blocs et leur total |
| `planche.png` | les deux côte à côte |
| `chiffres.json` | les chiffres lus à l'écran (départ : aucun service ; arrivée : les deux blocs) |

**Comment elles sont faites.** Le vrai dashboard (site assemblé, `php -S 127.0.0.1:8099`) avec la fausse API des vidéos
(`panel/tools/videos/mock.js` : « Magasin démo », prénoms inventés, jeudi 19/11/2026). Le cas : Emma Garnier (vente), au
repos le vendredi 20 ; 07:00–11:00 puis 15:00–18:30. `node capturer.cjs` refait tout. Les chiffres de l'« après » sont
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

## À décider avant de coder

1. La couleur au total du jour (proposé), ou bloc par bloc comme aujourd'hui.
2. Trois lignes au plus par jour (proposé), ou deux.
