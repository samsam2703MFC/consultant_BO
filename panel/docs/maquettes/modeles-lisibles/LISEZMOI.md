# Partir d'un modèle, lisible — maquette

Sam, 12/12/2026, devant « Partir d'un modèle » (community manager, Halle) : « cette partie est illisible ; si c'est lié à
un produit, dire directement de quoi il s'agit (nom du menu, ce qu'il a demandé ou nom de promotion) ».

## Aujourd'hui (`iabCarte`, `dashboard.js`)

Chaque carte récite les réglages du brief, en gris, ligne par ligne : « But : … », « Produits choisis par l'agent »,
« Avec le prix · Oui : celles de TF Buddy, au jour de chaque post », « 2 semaines · 2 par semaine », « Style : … ». On ne
sait pas de quels produits, de quelle promotion ni de quel menu il s'agit.

- `avant-capture-sam.png` : la capture de Sam ; `avant.png` : la même, redessinée.

## Proposé (`apres.png`)

1. **En noir, de quoi il s'agit**, avec les noms lus dans TF Buddy (ce que l'écran a déjà : `IAB.src`) :
   - une promotion ou un menu : son nom et sa forme courte (« 2+1 sur les Cougnous · jusqu'au 6 janvier », « Menu
     Petit-déjeuner — Cougnou + café, 4,50 € ») — pour « Les promos du réseau », celles que TF Buddy a pour ces produits
     (`iabTfb`) ;
   - la gamme : son nom et ses premiers produits (« Noël & Nouvel An · Bûche Chocolat, … + 21 ») ;
   - des produits choisis (un modèle à moi, une campagne) : leurs noms ;
   - l'agent qui choisit : où il choisit (« Parmi Noël & Nouvel An et vos meilleures ventes ») et trois exemples.
2. **Une ligne grise** en bas : le nombre de posts, la durée, avec ou sans prix, un style imposé.
3. Retirés : « But : … » (le titre le dit), « Produits choisis par l'agent », « sans promotion », la phrase « Style : ».

Rien au serveur : tout est déjà lu par l'écran.

Données de la maquette : gamme et produits réels de Halle (API TF Buddy, 12/12/2026) ; la promotion « 2+1 sur les
Cougnous » et le menu sont fictifs (les promotions ne se lisent pas depuis une session cloud).

Capturer : `node capturer.cjs` (écrit `avant.png`, `apres.png`).

## À part

« Vos modèles ne se lisent pas pour l'instant » (capture de Sam) : la lecture de Mes modèles échoue à Halle ; à regarder
séparément.

## Code (12/12/2026)

Sam : « Coder la maquette ».

- `iabQuoi` (`dashboard.js`) : les lignes noires de la carte, depuis ce que l'écran a déjà lu (`IAB.src`) ; `iabCarte` : la
  ligne grise (posts, durée, prix, style, « enregistré le » pour Mes modèles). `iabTfb` donne aussi `quand` d'une promotion
  (« jusqu'au … » si elle a commencé). Styles `.iab-m .quoi`, `.iab-m .reg` (`dashboard.css`).
- Écart avec la maquette : quand l'agent choisit, toutes les cartes disent la même source (« Parmi Noël & Nouvel An et vos
  meilleures ventes ») et les mêmes exemples, au nom court (« Bûche Chocolat », sans « - 4/6 personnes ») : c'est la règle
  du Marketing (`sfCmBrief`), le même choix pour tous les buts. Rien d'inventé par carte (« Un produit … raconté par le
  boulanger » de la maquette n'est pas repris).
- Gestes au banc : `node capturer-code.cjs <banc>` (voir l'en-tête), capture `code-modeles.png`.
