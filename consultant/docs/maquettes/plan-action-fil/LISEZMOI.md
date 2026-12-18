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

## Comment ce serait codé

- Écran : la branche franchisé de `v_plans()` dans `consultant/public/assets/js/visites.js` (monté par `monterActions` de
  `panel/public/dashboard/dashboard.js`).
- Données : les visites et actions de `GET /visites/app?shop=` (rôle franchisé, `viPourFranchise`), les rapports envoyés
  et la prochaine visite annoncée de ce que lit `ep_suivi_franchise` (`consultant/src/suivi.php`), sans le jeton public
  (la session du magasin), et les tâches du bureau du magasin (`hdkFiltrerMagasin`, `con_hdk_tache`). Aucune table
  nouvelle, aucune lecture de TF Buddy en plus.
- Gestes : `POST /suivi/franchise/correction` (photo), `POST /suivi/franchise/lu`, `POST /dashboard/assistance/tache/repondre`.
- Le siège voit son Fil du franchisé inchangé.
