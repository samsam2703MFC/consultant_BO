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

## Validé et codé (11/12/2026)

Sam a validé les planches (« Valider les maquettes »). Lot 1, la lecture :

- `GET …/media-library` relit la médiathèque de TF Buddy (au plus toutes les dix minutes) ; ses médias déposés chez
  lui entrent dans la liste (`source: tfbuddy`), avec ses catégories. Le pied de la liste et le sélecteur disent ce qui
  est rangé chez TF Buddy ; la fiche le dit sous le nom. Une copie de TF Buddy se modifie là-bas : sa fiche est en
  lecture seule ici.
- Les fichiers de ces copies sont servis par le lien stable du Marketing (même adresse que le module) : posts dessinés,
  catalogues et régie les lisent comme les autres ; Trooper ne change pas.
- Les saisons sont celles de TF Buddy ; Épiphanie, Saint-Valentin, Fête des mères et Saint-Nicolas sont devenues des
  étiquettes (migration 064).

Lot 2, après le refus `MEDIA_INVALID` : le dépôt d'une photo va dans TF Buddy, et les fichiers du Marketing y sont
versés. D'ici là, les campagnes gardent l'adresse `/uploads` de leurs images (elles n'y gagneraient rien tant que le
fichier est sur ce serveur).
