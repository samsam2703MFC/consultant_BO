# Films au trait — le dashboard du franchisé (Assistant IA)

Maquettes du 01/01/2027. **Rien n'est codé** : captures de l'écran réel du dashboard, servi en local depuis le
site assemblé, avec le calque proposé posé dessus par le DOM. Aucun fichier de `panel/` n'a été modifié.

## Comment elles sont faites

Le site est assemblé (`php shared/bin/assembler_public.php`) et servi en local. Playwright ouvre
`/dashboard/?shop=4&vue=assistant` avec les mocks de `panel/tools/videos/mock.js`, complétés pour la route de
l'équipe des agents. La page est **figée en HTML statique** (images en data: URL), puis le calque est posé.

## Les images

| Fichier | Ce qu'il montre |
|---|---|
| `1-assistant-avant.png` | Assistant IA › Community manager, tel qu'il est |
| `2-assistant-a-faire.png` | L'onglet « À faire » avec la ligne « Faire le film de la galette des rois » |
| `3-assistant-film.png` | Le nouvel onglet « Le film » : produit, illustration, couleur, décor, film |
| `4-assistant-film-annote.png` | Le même, annoté |

## Ce qu'il faut savoir en les lisant

- Le magasin **choisit dans ce qu'on lui propose** et ne règle rien au niveau du réseau : l'illustration, la
  couleur et le décor sont ceux que le siège a ouverts. Un magasin ne tient jamais un réglage réseau.
- Seuls les douze agents connus de Troop apparaissent ; le portrait du community manager est le MET-26 réel.
- La vignette du film est une vraie image du film déjà rendu (`docs/maquettes/cm-films/galette_trait.mp4`).

Spécification : `docs/superpowers/specs/2027-01-01-films-au-trait-community-manager-design.md`.
