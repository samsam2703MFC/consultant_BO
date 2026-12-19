# Un post par ligne, le français et le néerlandais côte à côte

18/12/2026. Sam, devant Créer un post › Trooper (siège) : « je préfère avoir les vignettes latérales, un post par ligne,
avec le texte en français (pour tous les magasins en français) et le texte en néerlandais pour tous les magasins
néerlandais, avec une visualisation du post en français et une visualisation en néerlandais ».

**Maquette : rien n'est codé.** `avant.png` est l'écran actuel. `apres.png` montre les mêmes cartes, rangées en lignes.
Les deux sont capturés sur le banc local avec le vrai moteur (`node capturer.cjs avant | apres`).

## Ce qui change

- **Une ligne par post**, à la place de la grille de cartes de 320 px. La tête ne change pas (jour, heure, réseaux, ×).
- **Deux langues dans la ligne, une sous l'autre.** Chacune a la vignette du visuel à gauche. À droite : les magasins de la
  langue, le texte du post et les textes du visuel.
  - **FR** : le visuel et le texte pour tous les magasins en français (Corbais, Sombreffe).
  - **NL** : le visuel et le texte pour tous les magasins en néerlandais (Halle).
  - Les onglets d'un magasin à l'autre disparaissent.
- **Les textes du visuel sont par langue.** Aujourd'hui, ils sont rangés par magasin.
  - L'accroche et le titre sont proposés par Trooper dans chaque langue.
  - Le bandeau et le pied restent vides par défaut. Vides, ils prennent les heures et l'adresse de chaque magasin.
  - Un texte changé vaut pour tous les magasins de cette langue.
- **Les réglages sont communs aux deux langues** et passent sous les deux vignettes, sur deux colonnes : Le post
  (Photo / Animation), Mise en page, Le texte, Fond, Les produits.
- Le pied de la ligne garde le lien Instagram et « Une autre idée ».

## À trancher

- La vignette montre le premier magasin de la langue (Corbais pour le français). Les autres magasins de la langue ont le
  même visuel, avec leur adresse et leurs heures.
