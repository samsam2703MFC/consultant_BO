# Assistance : l'onglet « Base de connaissance » est retiré

Demande de Sam, 05/12/2026, devant l'onglet Base de connaissance d'Assistance : « retirer cette page, n'a plus lieu d'être ».

**Codé le 05/12/2026 (section « Code » en bas).** `avant.png` est la vraie page (banc : TF Buddy simulé, articles fictifs) ;
`apres.png` est la même page, l'onglet ôté. `node capturer.cjs` les refait.

Lu ainsi : **l'onglet Base de connaissance seul** (`?as=savoir`, ajouté le 04/12/2026). La page Assistance reste, avec ses
quatre onglets : Mes demandes, Demandes au réseau, Consultants, Réunions.

## Ce qui serait retiré

- l'onglet et son écran (`assistance.js` : `ONGLETS`, `pageSavoir`, son style `.ast-savoir`) ;
- l'entrée « Base de connaissance » du rond « Plus » au téléphone (`MB_PLUS`) et de la case « Aller à une page… » (`RQ_ONGLETS`) ;
- la route `GET /dashboard/assistance/savoir` (`ep_assistance_savoir`) et ses tests ; l'index de l'API régénéré ;
- les mentions dans `panel/CLAUDE.md`.

Rien n'est effacé dans TF Buddy : les articles y restent, le dashboard ne les montre plus.

## Ce qui est prévu pour ne rien casser

- Un lien gardé ou un onglet resté ouvert sur `?as=savoir` ouvre **Mes demandes** (pas une page vide).
- Un onglet du navigateur pas rechargé appelle encore la route : elle répond une liste vide pendant la transition
  (retirée pour de bon à la livraison suivante), au lieu d'une erreur.

## À décider

1. **L'onglet seul**, comme lu ci-dessus ? (Si c'était toute la page Assistance : non recommandé, Mes demandes sert au
   helpdesk et à la maquette `assistant-sans-reponse-helpdesk`.)
2. Rien ne la remplace ? Recommandé : rien ; l'Assistant IA (le Formateur) et les Manuels à feuilleter répondent déjà.

## Code (05/12/2026)

Validé par Sam : l'onglet seul, « rien ne le remplace ».

- `assistance.js`, `assistance.css` : l'onglet, `pageSavoir` et ses styles retirés ; un onglet inconnu (`?as=savoir`)
  ouvre Mes demandes et l'adresse se corrige.
- `dashboard.js` : l'entrée retirée du rond « Plus » (téléphone) et de « Aller à une page… ».
- `assistance_tfb.php` : `GET /dashboard/assistance/savoir` répond une liste vide (`retire: true`) sans lire TF Buddy,
  pour un onglet du navigateur pas rechargé. **À retirer à la livraison suivante**, avec ses quatre tests.

| Capture du code | Ce qu'elle montre |
|---|---|
| `code-1-quatre-onglets.png` | Assistance, quatre onglets |
| `code-2-ancien-lien.png` | `?as=savoir` : Mes demandes |
| `code-3-recherche.png` | « Aller à une page… » : les autres onglets d'Assistance, plus celui-là |
| `code-4-telephone-plus.png` | au téléphone, le rond « Plus » sans l'entrée |

`node capturer-code.cjs` les refait et vérifie les gestes. La capture `5-base-connaissance` de
`telephone-pwa/capturer-code.cjs` date d'avant : elle ouvrirait aujourd'hui Mes demandes.
