# Réunion opérationnelle visio — maquette (18/12/2026)

Demande de Sam : la checklist « Point consultant / franchisé en visio : soutien opérationnel et moral, en 10 questions »
et ses tâches, comme checklist principale de la réunion hebdomadaire en visio de 45 min.

| Avant | Après |
|---|---|
| ![avant](avant-types.png) | ![après](apres-types.png) |

Captures du vrai écran Franchisés › Types de visite (`node consultant/docs/maquettes/reunion-visio/capturer.cjs`). Après le
« oui » de Sam (18/12/2026, avec « Ajouter par semaine »), l'après est relu du code (`vcTypesDefaut`, par `defauts.php`) :
le même que la maquette. Les numéros TF Buddy sont des exemples (l'état d'après le passage).

## Ce qui change

- Un 9e type livré, **Réunion opérationnelle visio** (`reunion_visio`) : visio, 45 min, annoncée, tous les profils,
  formulaire du helpdesk à Oui (le franchisé encode ses problèmes avant, sur la page du lien), rapport automatique à Non.
- Sa checklist : les 10 questions, mot pour mot, en 4 modules (Ses problèmes 3, Opérationnel 3, Charge et moral 3,
  Repartir avec des solutions 1). Réponse en texte libre : rien ne compte dans le score. Traduites en néerlandais.
- Ses tâches du consultant (Gestion consultant, à la planification) :
  - J−1 : relire le compte rendu et les actions du dernier point ;
  - J−1 : relire les demandes ouvertes du helpdesk du magasin ;
  - pendant : les 10 questions dans l'ordre, partir de ce que vit le franchisé, pas des chiffres ;
  - pendant : les 10 dernières minutes, les actions (qui fait quoi, pour quand) ;
  - J : terminer et envoyer le compte rendu aux participants ;
  - J+2 : faire ce que j'ai promis à la question 10.

## Ce qui est codé (18/12/2026)

- `vcTypeReunionVisio()` dans `vcTypesDefaut()` (`consultant/src/visites_cadre.php`) ; modules `rv_problemes`,
  `rv_operation`, `rv_moral`, `rv_solutions` (12 caractères au plus), questions `rov_*`.
- Le cadre compte aussi **par semaine** (`VC_PAR`, Sam : « Ajouter par semaine ») : l'attendu du mois = nb × ses semaines
  (ses lundis, 4 ou 5), `vcAttenduLigne`, `vcSemainesDuMois`, `vcRythme` (« 1 / sem. »).
- **D'office** : le type porte `cadreDefaut` (1 par semaine). Aucun écran ne règle le cadre magasin par magasin : chaque
  magasin a donc sa ligne « 1 / sem. » (`defaut`), tant que le cadre réglé ne nomme pas ce type ; désactiver le type la retire.
- La visite due (le feu, `vcFrequenceJours`) ne compte pas les types en visio : une réunion par semaine ne rend pas la
  visite sur place due tous les 7 jours.
- Banc : `php consultant/bin/tests_visites_types.php` ; le passage dans TF Buddy compte le 9e type
  (`tests_visites_tfb.php` : 7 checklists, 91 tâches, 21 modules).

## Ensuite

1. La mise en ligne du cockpit.
2. TF Buddy : l'action « visites-types-tfb » (essai, puis ECRIRE) crée la checklist « Visite · Réunion opérationnelle
   visio » et ses 10 tâches de visite. Les 8 autres types ont déjà leur formulaire : le passage les saute.

## La reprendre dans un autre type (18/12/2026)

Sam : « je ne vois pas la checklist dans TF Buddy », puis « suivre le process des API : je load une checklist et les tâches
qui vont avec ». La checklist « Visite · Réunion opérationnelle visio » existait dans TF Buddy, mais « + Checklist TF Buddy »
écartait les checklists « Visite · … ». Désormais :

- la recherche les trouve (`apres-checklist-trouvee.png`) ;
- ouverte, chaque tâche dit son module (« visite seulement · Ses problèmes ») et le garde : pas de « Dans le module »
  (`apres-checklist-ouverte.png`) ; changer le module d'une tâche de visite la déplacerait dans TF Buddy, pour la
  réunion aussi ;
- ajoutées, les 4 modules entrent dans le type (`apres-checklist-ajoutee.png`), de même à l'étape 3 de l'assistant
  (`apres-checklist-assistant.png`) ; « Enregistrer le type » envoie les tâches avec leurs modules `rv_*`.

Geste vérifié au banc, tout en local : `node consultant/docs/maquettes/reunion-visio/capturer-checklist.cjs`.
