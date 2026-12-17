# Trooper du siège : le visuel passe par le studio

Demande de Sam (17/12/2026), sur une capture de « Créer un post » en ligne :
« le niveau visuel est 10 fois plus bas que celui du community manager du shop » — « fais le passer par le studio » —
« pour avoir une voie unique à développer ».

**Maquette, rien n'est codé.** `planche.png` : en haut l'avant (rendu serveur d'aujourd'hui + la capture en ligne),
en bas l'après (le studio du siège, celui de « Moi-même »), mêmes réglages, Halle en NL et Corbais en FR.

## Pourquoi c'est plus pauvre aujourd'hui

Les propositions de Trooper du siège sont dessinées **sur le serveur** (`socVisModele`, SVG puis JPEG) : petite photo
avec son fond gris, titre serré, prix sans mise en forme. Le studio du siège (`StudioVisuel`) et le community manager
des boutiques (`VisuelPost`) ont leurs propres moteurs. Trois moteurs : chacun progresse seul.

## Ce qui change (la voie unique)

1. **Les réglages restent au serveur** : `socVisReglages` calcule toujours, par magasin, le modèle, la langue de sa
   Page, le prix, l'unité, la mention. Ils rendent déjà les clés du studio (style, format, eyebrow, title, price…).
2. **Le dessin passe au studio** : la carte de chaque proposition affiche `StudioVisuel` avec les réglages du magasin
   regardé (au lieu de l'image du serveur). Changer de magasin dans la carte redessine dans sa langue et à son prix.
3. **À « Programmer »**, l'écran exporte un JPEG par magasin avec le studio (comme le fait déjà « Moi-même » pour
   ses groupes de prix, `parBoutique`) et l'envoie avec la proposition ; le serveur crée les posts avec ces images au
   lieu d'appeler `socVisModele`. Un magasin sans image reçue est refusé (pas de repli silencieux sur l'ancien rendu).
4. **La photo détourée** : la photo du webshop passe par le détourage déjà en place pour les boutiques
   (`socDetoureeWebshop` : un crédit remove.bg par photo du catalogue, gardée pour tous les magasins), puis est
   **rognée à son sujet** (remove.bg rend l'image à sa taille d'origine, marges transparentes comprises : sans rognage
   la bûche sort deux fois trop petite, voir colonnes 3 et 4). Sans clé remove.bg, la photo du webshop avec son fond
   (colonnes 1 et 2).
5. `socVisModele` n'est plus appelé par Trooper du siège. Il reste pour ce qui l'utilise encore ailleurs ; le retirer
   est une étape à part.

## À noter, hors de cette maquette

La bulle de Trooper dit « le seul modèle ouvert n'a pas de phrase libre » : le siège ne voit aujourd'hui qu'un modèle
ouvert (« Produit du jour », sans phrase libre), là où le magasin en a plusieurs avec fonds et mises en page. Passer
par le studio ouvre ses 26 styles ; ouvrir d'autres modèles au siège est un réglage à décider séparément.

## Refaire la planche

Banc local (base `_test` uniquement) : `php banc/reglages.php "Kerststronk Chocolade - 4/6 personen"` écrit
`banc/reglages.json` et les rendus serveur ; vite sert `harness.html` ; `node capturer.cjs` exporte les quatre
rendus du studio et compose `planche.png`.
