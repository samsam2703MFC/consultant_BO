# Panel TF Buddy (TFB-Panel) : boutons verts et icônes de couleur (22/12/2026)

Validée et codée le 22/12/2026 (TFB-Panel, `ui.css`). Vraies vues du panel, données fictives : `boutons-avant-apres.png`, `icones-avant-apres.png` (avant à gauche, après à droite).
Règles : `docs/DESIGN_SYSTEM.md` §7.4 (boutons) et §7.12 (icônes).

1. **Bouton vert plein** (Enregistrer, Ajouter, Créer, Générer…) : bordeaux, l'action principale.
2. **Bouton au contour vert** (PDF, Paiement, Développer, « + »…) : blanc, filet gris, l'action secondaire.
3. **Plusieurs boutons bordeaux dans un même bloc** : l’action intermédiaire passe en blanc (au scanner, « Insérer ») ; dans une ligne de tableau, le bouton est toujours blanc.
4. **Icônes d'illustration** : grises, sans carré ni rond de couleur.
5. **Chiffres sans état** (planning) : noirs. Un chiffre qui dit un état garde sa couleur (« Possédées » en vert, « Manquantes » en rouge).
6. **Assistance** : les blocs vides bleu pâle deviennent blancs.

Gardés : les icônes d'avertissement et d'état (validé, erreur, note en étoiles), les écrans mobiles et PWA, les documents imprimés.

Refaire : `node captures.cjs <TFB-Panel/public> <pages> <logo> <sortie>`.
