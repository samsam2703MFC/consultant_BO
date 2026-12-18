# Annonce : Rapports › Ventes et marge (18/12/2026)

Demande de Sam, après la mise en ligne de Ventes et marge : « fais un A4 PDF pour le franchisé, comment y arriver et
comment l'utiliser, fais la vidéo pour la médiathèque, et fais le mail explicatif pour tout le monde ».

| Fichier | Ce que c'est |
|---|---|
| `Ventes-et-marge-mode-d-emploi.pdf` | La fiche du franchisé, 2 pages A4 : y arriver, la période, les choix, le fichier, les quatre fichiers, les jetés, bon à savoir. |
| `fiche-a4.html` | Sa source (Gotham, logo, filet Ruby). `node rendre.cjs` refait le PDF. |
| `g1…g5-*.png` | Les écrans de la fiche : le Magasin démo et ses chiffres fictifs (la fausse API des vidéos, `panel/tools/videos/mocks/27_rapports.js`). `capturer.cjs` les refait. |
| `e-mail.txt` | L'e-mail à tout le réseau, en texte (objet en première ligne). |
| `e-mail.html` | Le même, mis en page (logo blanc sur Ruby, logo inclus dans le fichier) ; `e-mail-apercu.png` le montre. |

La vidéo : `panel/tools/videos/scenarios/27-rapports.js` (la page) et `27-04-ventes-marge.js` (l'onglet, annoncé
« Nouveau » dans le dashboard pendant 60 jours), dans la médiathèque sous Les chiffres › Rapports.

Rien n'est envoyé d'ici : l'e-mail part de la boîte du bureau, avec le PDF en pièce jointe.
