# Films au trait — Trooper

Maquettes du 01/01/2027. **Rien n'est codé** : captures de l'écran réel, servi en local, avec le calque
proposé posé dessus par le DOM. Aucun fichier de `trooper/` n'a été modifié.

## Comment elles sont faites

Trooper tourne en local (SQLite de test, faux ERP, faux Claude). Playwright ouvre le back-office avec le
compte PDG, va sur la section voulue, **fige la page rendue en HTML statique**, puis pose le calque en clonant
les éléments réels : le vrai CSS s'applique, les tuiles et les champs gardent leurs styles.

## Les images

| Fichier | Ce qu'il montre |
|---|---|
| `1-acces-avant.png` | Back-office › Accès : la matrice fonctions × profils d'aujourd'hui |
| `2-acces-apres.png` | La même, avec la fonction `films` (sensible, absente des profils par défaut) |
| `3-acces-apres-annote.png` | La même, annotée |
| `4-budget-avant.png` | Back-office › Budget, tel qu'il est |
| `5-budget-apres.png` | Le même, avec la carte « Les décors IA des films » |
| `6-budget-apres-annote.png` | Le même, annoté |
| `7-conversation-avant.png` | `/trooper` sur le téléphone (430 × 932), avant |
| `8-conversation-apres.png` | La même conversation, avec la carte du film rendue par le community manager |
| `9-conversation-avant-apres.png` | Les deux côte à côte |

## Ce qu'il faut savoir en les lisant

- La fonction `films` est **sensible** : comme les autres fonctions sensibles, elle n'est dans aucun profil par
  défaut. Le PDG, un consultant ou un franchisé ne l'ont que si quelqu'un la leur donne, personne par personne.
- Les chiffres de la carte Budget sont ceux du compte réel : **0,08 crédit**, relevé du 27/12/2026. Les deux
  plafonds sont à 0, c'est-à-dire fermés : tant que Sam n'a pas décidé d'un abonnement, aucun décor ne part.
- La vignette de la carte du film (`8`, `9`) est une vraie image du film déjà rendu
  (`docs/maquettes/cm-films/galette_trait.mp4`, à 6,2 s), pas une image fabriquée.

Spécification : `docs/superpowers/specs/2027-01-01-films-au-trait-community-manager-design.md`.
