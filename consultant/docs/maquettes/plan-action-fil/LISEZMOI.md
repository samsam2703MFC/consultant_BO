# Plan d'action › le fil du franchisé (maquette, 18/12/2026)

Demande de Sam : « dans le plan d'action on doit pouvoir avoir un fil (comme celui de franchisé suivi) avec les visios et
contrôles, les tâches à faire ou faites, histoire que le franchisé puisse voir les rapports, ce qu'il a à faire, ce qui est
en train d'être fait ».

**Rien n'est codé.** Les images sont la vraie page du dashboard (`?vue=actions`, la fausse API des vidéos : Magasin démo,
consultant Marc, données inventées) ; l'après remplace le contenu du module par la maquette. Refaire les images :
`node consultant/docs/maquettes/plan-action-fil/generer.cjs`.

## Avant

![avant](avant.png)

Trois cartes d'action avec des pastilles (À REPRENDRE, P0…), puis « Historique des visites ». Les rapports, la prochaine
visio et les tâches du bureau n'y sont pas.

## Après 1 · le fil

![après, le fil](apres-1-fil.png)

- **En tête** : « Mon plan d'action », « 3 à faire · 1 en cours · 1 fait ce mois-ci ». Les filtres : Tout · À faire · En
  cours · Fait · Visites, visios et rapports.
- **À venir** : la prochaine visite ou visio annoncée, « Rejoindre la visio », ses sujets, les photos à envoyer avant.
- **Le fil**, du plus récent au plus ancien, par mois, comme le Fil du franchisé du siège (la date à gauche, un trait, un
  point plein pour une visite, une visio ou un contrôle) :
  - une **action du plan** à chaque pas : photo envoyée (« à valider par Marc », ocre), « À reprendre » avec le retour du
    consultant et le retard (bordeaux) et « Envoyer une nouvelle photo », « Fait, validée par Marc » (vert) ;
  - une **tâche du bureau** (la « + Nouvelle tâche » du helpdesk) : « à faire avant le … », « Répondre au bureau » ;
  - une **visite sur place** ou une **visio** : le type, le consultant, checklist et contrôle qualité, « rapport lu le … »,
    les actions décidées à cette visite avec leur état d'aujourd'hui, « Lire le rapport › », PDF ;
  - un **client mystère** : la note et ses parties, le rapport PDF.
- **À droite**, la liste courte : À faire, En cours, Fait ce mois-ci (le texte en couleur dit l'état, pas de pastille).

## Après 2 · un rapport ouvert dans le fil

![après, le rapport](apres-2-rapport.png)

« Lire le rapport › » ouvre le rapport sur place, sous la visite : la phrase du consultant, ce qui va bien, le vrai
problème, la recommandation, les contrôles (checklist, contrôle qualité, évaluation), les photos, « Télécharger le PDF »
et « envoyé le …, lu le … » (l'ouvrir le marque lu, comme dans Mon suivi).

## À trancher

1. **Où** : ce fil remplace la liste du Plan d'action du dashboard. La page publique « Mon suivi » (le lien envoyé par
   e-mail) reste comme elle est pour l'instant. *Reco : oui.*
2. **Quels contrôles** : ceux des visites et des visios (formulaires TF Buddy, contrôle qualité de 3 produits) et le client
   mystère. Pas les photos des tâches quotidiennes (elles ont la page Tâches). *Reco : oui.*
3. **Les gestes depuis le fil** : envoyer la photo de correction (le geste de Mon suivi, validé ensuite par le consultant) et
   répondre à une tâche du bureau. Rien d'autre ne s'écrit d'ici. *Reco : oui.*
4. **Jusqu'où** : 12 mois, puis « Voir les mois d'avant ». *Reco : oui.*
5. **Le fil interne du siège** (notes, étiquettes « Problème de gestion »…) **reste invisible** au franchisé, comme décidé le
   19/11 : seuls ses actions, ses rapports envoyés, ses visites annoncées et ses tâches du bureau entrent ici. *Reco : oui.*
6. **Les tâches du bureau** : aujourd'hui elles n'entrent pas dans le plan d'action (choix du 18/12). Ici elles sont dans le
   fil et dans « À faire », sans devenir des actions du plan (pas de priorité P0/P1/P2, pas de validation par photo). *Reco :
   oui, dans le fil, pas dans le plan.*

## Code (18/12/2026, Sam : « Coder avec les recos » — les six recommandations retenues)

- **Écran** : `panel/public/dashboard/plan-fil.js` et `plan-fil.css` (`window.DashPlanFil`), monté par `monterActions` de
  `panel/public/dashboard/dashboard.js` à la place de `CockpitVisites` pour la vue « Plan d'action » (la vue campagne garde
  le module des visites). Sobre : ni badge ni pastille, l'état est la couleur du texte ; filtres du design system
  (`.filter.is-on`, liseré).
- **Serveur** : `consultant/src/plan_fil.php` (préfixe `paf`), sous `/dashboard/plan-action/` — ouvert à la session du
  magasin et à son seul magasin par la garde (`/dashboard` est dans `ACCES_FRANCHISE` ; `/visites` et `/suivi` ne le sont
  pas, d'où des routes neuves plutôt que celles de « Mon suivi »).
  - `GET /dashboard/plan-action/fil?shop=&mois=` : la prochaine visite annoncée, les actions (jamais `propose` ni `interne` ;
    une faite seulement si elle a bougé dans la période), les rapports envoyés (la même vue que « Mon suivi »,
    `suRapportFranchiseVue`, plus l'heure, le mode et les actions de la visite), le client mystère montré ; chacun selon
    « Ce que voit le franchisé » (`voit`). 12 mois, 36 au plus ; `plusAncien` dit s'il y a plus vieux. Le commentaire d'un
    pas n'est jamais rendu ; « validée par » est le nom du consultant, jamais celui d'un franchisé.
  - `POST …/correction`, `…/photo-visio`, `…/lu` : les gestes de « Mon suivi », sortis de leurs routes publiques
    (`suCorrectionDuMagasin`, `suPhotoVisioDuMagasin`, `suRapportLuParMagasin` dans `suivi.php`) ; les routes au jeton
    gardent leur contrat. Le journal dit « correction envoyée depuis son dashboard ».
- **Tâches du bureau** : lues dans `GET /dashboard/assistance/demandes` (celles qui portent `tache`), réponse par
  `POST /dashboard/assistance/tache/repondre` ; dans le fil et dans « À faire », jamais des actions du plan.
- **À faire** compte aussi, pour une ligne, les photos à envoyer avant la visio (comme la liste de droite).
- **Au téléphone** on lit : ni photo, ni réponse (« à l'ordinateur »).
- **Le siège** : son Fil du franchisé est inchangé ; « Mon suivi » (le lien public) aussi.
- **Tests** : `php consultant/bin/tests_plan_fil.php` (39 : masquage, `voit`, rapports identiques à « Mon suivi », refus d'un
  autre magasin, routes). **Gestes au banc** : `node consultant/docs/maquettes/plan-action-fil/capturer-code.cjs` (fausse
  API des vidéos, `panel/tools/videos/mocks/31_plan_fil.js`) ; captures `code-1-fil.png`, `code-2-rapport.png`,
  `code-3-correction.png`, `code-4-telephone.png`.
- **Pas encore vu en ligne.**
