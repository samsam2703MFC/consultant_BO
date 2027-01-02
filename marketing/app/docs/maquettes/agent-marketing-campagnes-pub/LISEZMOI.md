# Maquette — Qui monte la campagne publicitaire : le marketing, pas le community manager (01/01/2027)

**Statut : validée et codée le 01/01/2027.** Sam, devant la planche : le poste garde son nom officiel
(« Spécialiste marketing », MET‑22) et la bascule est codée telle quelle.

Correction de Sam, le 01/01/2027, sur le lot livré le matin même (PR #814, « Met 26 / créer en pause / siège ») :

> « Ce que je voulais dire, l'agent IA responsable marketing, pas le community manager. Le community manager
> rédige les posts et crée les designs suivant le design system. Le marketing décide quoi, quand et combien. »

Le poste « responsable marketing » parmi les douze de Troop est le **Spécialiste marketing, MET‑22**
(`trooper/src/caractere.php` : « campagnes, promotions, fidélité, newsletters, catalogues, site public »).
Il n'existe pas de poste nommé « Responsable marketing » : à dire s'il faut renommer le poste partout.

| Image | Ce qu'elle montre |
| --- | --- |
| `1-avant-community-manager.png` | Ce qui est en ligne : le Community manager (MET‑26) monte la campagne. |
| `2-apres-specialiste-marketing.png` | Proposé : le Spécialiste marketing (MET‑22) la monte, et passe la main au community manager pour le visuel. |
| `planche.png` | Les deux côte à côte, le portrait en grand, et la liste de ce qui change. |

## Ce qui change

| | Avant | Après |
| --- | --- | --- |
| Le portrait et le nom du panneau | Community manager · publicité | **Spécialiste marketing · publicité** |
| La barre de Publicités Meta | « Avec le community manager » | « **Avec le spécialiste marketing** » |
| Le chemin 3 de « Par quoi commencez-vous ? » | « Partir d'une idée, avec le community manager » | « Partir d'une idée, avec le **spécialiste marketing** » |
| Sans publication à reprendre | « Je choisis le visuel à l'étape 4 » | « **Le community manager fait le visuel** (étape 4) » |
| La campagne créée | `parAgent: MET-26`, journal « Community manager » | `parAgent: **MET-22**`, journal « Spécialiste marketing » |

Fichiers touchés : `api/social/src/pubagent.php` (en-tête, deux `socLog`, `parAgent`, le libellé de l'étape 4),
`api/social/bin/tests.php` (l'assertion `parAgent` et deux intitulés), `src/views/social/PanneauMktPub.tsx`
(renommé depuis `PanneauCmPub.tsx`, avec son `PORTRAIT_MKT`), `src/lib/social/api-pub-agent.ts`,
`src/views/social/PublicitesView.tsx` (`mktPub`/`mktPour`), `src/views/social/NouvellePub.tsx`, et le portrait
MET‑22 copié dans `public/img/trooper/`. Les documents ont reçu la correction sans être réécrits : la spec du matin
(`docs/superpowers/specs/2027-01-01-campagnes-pub-agent-cm-design.md`, nom de fichier gardé), la maquette
`docs/maquettes/assistant-campagnes-pub/`, le registre (`docs/API_REGISTRY.md`) et `marketing/app/CLAUDE.md`.

Vérifié : `npm run typecheck`, `npm run build`, et la recette du Social (`api/social/bin/tests.php`) sur une base
MariaDB montée ici — **1313 ok, 0 échec**, dont les 22 contrôles de l'agent.

## Ce qui ne change pas

Les sept questions, la création **en pause** chez Meta, le siège seul, les contrôles du module, la reprise et la
copie fidèle (lot 1). Le Community manager garde tout le reste : les posts, les stories, la vérification des
posts, les films au trait — il rédige et dessine au design system.

## Ce qui est vrai, et ce qui est un exemple

- **Vrai** : le balisage et le CSS des vrais composants, lus dans le dépôt (`panneau-cm.css`, `nouvelle-pub.css`,
  les boutons de `styles/global.css`), les portraits de Troop (`trooper/public/trooper/metiers/`) et la police
  Gotham du module ; les magasins du réseau (Halle, Corbais, Sombreffe, Gosselies).
- **Exemple** : les deux publications proposées (« Galette des rois », « Bonne année ») et le nombre de campagnes
  reprenables.
- Ces images sont un **rendu des composants**, pas une capture de l'application servie : la capture réelle demande
  MariaDB, l'API Social, l'API du Marketing et Vite (voir `../assistant-campagnes-pub/LISEZMOI.md`). Ce qui change
  tient dans l'en-tête du panneau et trois libellés : le rendu les montre au pixel près.

## Refaire les images

```bash
cd marketing/app/docs/maquettes/agent-marketing-campagnes-pub
node capturer.cjs
```
