# Médiathèque dans TF Buddy — étape 2 (maquettes, 11/12/2026)

L'étape 1 (versement des fichiers dans TF Buddy, lien stable) est en ligne. L'étape 2 fait lire et ranger les
fichiers du Marketing dans la médiathèque de TF Buddy. Ces planches montrent avant | après ; rien n'est codé
avant la validation de Sam.

| Planche | Écran |
|---|---|
| `1-mediatheque.png` | Médiathèque : les catégories de TF Buddy s'ajoutent, le pied dit où sont les fichiers |
| `2-fiche.png` | Fiche d'une photo : saisons, moments et usages de TF Buddy ; les fêtes sans code deviennent des étiquettes |
| `3-selecteur.png` | « Choisir dans la médiathèque » (campagnes, catalogues, cartes, posts) : le même écran |
| `4-invisible.png` | Ce qui change sans se voir : adresse gardée, dépôt, régie, Trooper |

- **Avant** : captures de l'application en local (`avant.cjs`), base de test remplie avec les 18 vraies photos du
  webshop (`../mediatheque/photos.json`), pas les 13 fichiers de production.
- **Après** : la même page, retouchée dans le navigateur (`apres.cjs`) ; « Cougnou » est un exemple de catégorie
  de TF Buddy.
- `planches.cjs` assemble les planches : `node planches.cjs <dossier des captures> <dossier de sortie>`.
- Le dépôt d'une photo dans TF Buddy attend que le refus `MEDIA_INVALID` du versement soit compris (fichiers n° 1
  et n° 9 refusés, 10 et 11/12/2026).
