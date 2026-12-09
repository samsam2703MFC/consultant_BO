# Maquette « Trooper : l'audit Google de la boutique » (05/12/2026)

« Créer un post » › onglet « Trooper », boutique de Halle. À valider avant de coder : conception dans
`docs/superpowers/specs/2026-12-05-trooper-audit-google-design.md`.

| Fichier | Ce qu'il montre |
|---|---|
| `1-avant.png` | L'onglet « Trooper » en ligne : les questions (combien de posts, quels jours) et le panneau de Trooper. |
| `2-apres.png` | Le bouton « Audit Google » sous le champ du panneau, et l'audit à la place des questions : Fiche, Classement, Avis, chaque constat avec son action (Corriger sur Google, Créer ce post, Répondre). La phrase de Trooper dans la bulle. |
| `planche.png` | Les deux, côte à côte. |
| `generer.cjs` | Les captures (site en ligne, lecture seule) et la planche. |

## Ce qui est réel, ce qui ne l'est pas

- **Réels** : l'écran autour ; les recherches suivies pour Halle (en néerlandais, celles de Visibilité Google) ; les
  chiffres des avis (4,4 sur 60 avis, cible du réseau 4,6, 1 avis négatif ouvert, que le réseau traite selon la règle « rouges »), lus le 05/12/2026 par
  `GET /franchise/google` et `GET /franchise/etat`.
- **Exemples** : les écarts de la fiche, les rangs et les phrases de Trooper. Le relevé Google du cockpit n'est pas
  lisible depuis la session qui a fait la maquette ; l'écran codé montrera le relevé réel, avec sa date.
