# Formations et suivi : les manuels à feuilleter (05/12/2026)

Sam, sur `?vue=formation` : « rajouter dans un onglet ou une icône qui donne les manuels à feuilleter ».

Le catalogue des manuels existe (`formation/public/formation/catalogue/`, servi à `/formation/catalogue/` : six manuels,
chacun feuilleté page par page ou enregistré en PDF). La page Formations et suivi n'y mène que de loin : « Feuilleter dans
le catalogue ↗ », au fond de l'aperçu d'un résultat de la méga-barre.

| | Image | Ce qui change |
|---|---|---|
| Avant | `avant.png` | aucune entrée directe vers les manuels |
| A, une icône | `apres-a.png` | un bouton « Manuels à feuilleter » (livre ouvert) en haut à gauche ; un clic ouvre le catalogue des manuels dans un nouvel onglet du navigateur |
| B, un onglet | `apres-b-formation.png`, `apres-b-manuels.png` | deux onglets de page (design system §7.7) : « Formation » (la page d'aujourd'hui) et « Manuels à feuilleter » (les six couvertures ; « Feuilleter » ouvre le manuel page par page, « PDF » l'enregistre) |

`planche.png` : les quatre côte à côte. Données fictives (« Magasin démo », la fausse API des vidéos).

Les couvertures de B sont celles du catalogue (mêmes titres, couleurs et illustrations), sans la tranche sombre du bord
gauche : pas de bande sur le bord d'une vignette (`docs/DESIGN_SYSTEM.md` §2).

## Ce que le code montre aussi : un magasin ne peut pas feuilleter aujourd'hui

Lu dans `shared/src/acces.php`, pas essayé en ligne (le serveur n'est pas joignable d'ici) : le catalogue lit
`GET /formation/sop/liste`, `/formation/sop/fiche/{id}` et `/formation/ref`, et aucune de ces trois routes n'est dans
`ACCES_FRANCHISE`. Avec une session de magasin, elles répondent 403 « Cet écran est réservé au siège » : les couvertures
s'affichent, « Lecture impossible : HTTP 403 » aussi, et aucun manuel ne s'ouvre, sauf les Fiches techniques
(`/formation/ref/fiches`, ouvertes le 04/12/2026, E20 de l'audit de la reprise) et la Médiathèque. Au siège, tout s'ouvre.

Pour que le bouton ou l'onglet serve à un franchisé, ces trois lectures doivent s'ouvrir aux magasins, en GET seulement
(les mêmes chemins portent les écritures du siège : `PUT /formation/sop/fiche/{id}`, `PUT /formation/ref/…`). Le contenu
est celui du réseau, sans donnée d'un magasin, et la méga-barre le montre déjà aux magasins (`/formation/recherche`).

Refaire les captures : l'en-tête de `capturer.cjs`.
