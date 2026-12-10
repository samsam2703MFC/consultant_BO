# Visites : l'assistant des types de visite

Conception du 10/12/2026, à partir des maquettes validées par Sam le même jour (« maquettes ok ») :
`consultant/docs/maquettes/types-visite/assistant/` (LISEZMOI et 7 captures). Suite du lot 2 (formulaires de visite dans TF
Buddy, plan `docs/superpowers/plans/2026-12-10-visites-lot2-formulaires-tfbuddy.md`). Domaine `consultant/`, écran
Franchisés › Visites › Types de visite (`#/franchises`).

## 1. Ce qui est demandé, et pourquoi

Sam : « Est-ce que chaque type de visite a un assistant pour rajouter les checklists et tâches ? » puis « Les deux » :

1. **Reprendre une checklist TF Buddy existante dans un type** : ses tâches entrent d'un coup dans le formulaire du type, au
   lieu d'être cherchées une à une.
2. **Un assistant pas à pas pour construire un type** : le type, d'où partir, les contrôles, puis vérifier et écrire.

Il comble aussi un défaut relevé par la revue finale du lot 2 : aujourd'hui un type **nouveau ou dupliqué** ne peut jamais
recevoir de formulaire depuis l'écran (seul un type au formulaire déjà écrit est éditable ; les autres restent en lecture
jusqu'au passage). L'assistant est le chemin qui donne un formulaire à n'importe quel type non dynamique.

## 2. Ce qui existe (lot 2)

- Le formulaire d'un type est la checklist TF Buddy « Visite · <type> » ; chaque contrôle est une tâche TF Buddy, de visite
  seulement (créée par le cockpit, `con_controle.visite_seule = 1`) ou du magasin (« aussi au magasin », jamais modifiée).
- `vtEcrireFormulaire($code, $controles)` écrit tout le formulaire en un appel (structure, tâches à créer, checklist, ajouts,
  retraits, ordre, relecture) ; un contrôle est `{tache}` ou `{nouvelle}`, avec `module` et `moduleNom` (module nouveau).
  Route `PUT /visites/types/{code}/formulaire`. Fermé en 409 tant que la porte n'a pas conclu (`vtEcrituresOuvertes`).
- `PUT /visites/cadre` crée un type (`copieDe`) ; `GET /visites/taches-tfb?q=&type=` cherche une tâche dans le cache.
- `vtChecklistTaches($cl)` lit les tâches d'une checklist (`GET /operational-framework/checklists/{id}/tasks`).
- Écran : `suivi-vals.js` / `suivi-tpl.js` ; le formulaire éditable vit dans `svFormF[code]` (lignes `{k, tache, module,
  nom, nouvelle}`), « Ajouter un contrôle » cherche une tâche ou en crée une.

## 3. Ce qui est construit (les maquettes validées)

### 3.1 Dans le type ouvert (`apres-type.png`, `apres-checklist.png`)
- Un bouton **« Assistant du type »** dans l'en-tête du type (tout type non dynamique, avec ou sans formulaire).
- « Ajouter » devient un choix **« Une tâche | Une checklist TF Buddy »**. « Une tâche » : l'ajout du lot 2, inchangé.
- « Une checklist TF Buddy » : une recherche dans les checklists TF Buddy (nom, nombre de tâches, quand), une checklist s'ouvre,
  ses tâches **cochées** par défaut, chacune avec « Tâche TF Buddy » (aussi au magasin / visite seulement), sa photo, sa
  réponse et son **module** (liste des modules du type, plus « <nom de la checklist> · nouveau » proposé par défaut).
  « Ajouter N tâches au type » les met dans la liste du formulaire à l'écran ; rien n'est écrit avant « Enregistrer le type ».
- Ce chemin n'est offert que sur un type au formulaire éditable ; sur un type sans formulaire, c'est l'assistant.

### 3.2 L'assistant (`apres-assistant-1..4.png`)
Il prend la place du type ouvert, avec les 4 étapes en haut (le stepper de « Créer une visite », `sva-setapes`).
1. **Le type** : les réglages de l'éditeur (nom, mode, durée, annoncée / inopinée, rapport automatique, profil).
2. **Partir de** (plusieurs à la fois) : de rien ; d'un type de visite (ses contrôles, les mêmes tâches, rien recréé) ; de
   checklists TF Buddy (cherchées, cochées). Le pied dit combien de contrôles seront proposés.
3. **Les contrôles** : tout ce qui est proposé, groupé par module, à garder ou non (case), dans l'ordre (poignée), avec
   « Vient de », « Tâche TF Buddy », photo, réponse, score ; une ligne s'ouvre pour ses réglages (l'éditeur du lot 2) ;
   « Ajouter un contrôle » (chercher ou créer) et « + Module ».
4. **Vérifier et écrire** : le résumé (type ; checklist « Visite · <nom> » nouvelle ou existante ; nombre de contrôles et de
   modules ; tâches de visite reprises, tâches du magasin, tâches créées) et la liste de ce qui part dans TF Buddy, puis le
   seul bouton qui écrit, « Écrire dans TF Buddy ».

Entrées : **« + Nouveau type »** ouvre l'assistant à l'étape 1 ; **« Assistant du type »** l'ouvre sur un type existant à
l'étape 2, ses contrôles actuels déjà dedans (son formulaire s'il en a un, sinon rien de coché : les points du lot 1 ne sont
pas des tâches).

### 3.3 Règles (les « choix proposés » validés)
- Une tâche reprise d'une checklist du magasin reste telle quelle dans TF Buddy : la visite la contrôle, le cockpit ne la
  modifie jamais ; sa photo ne descend pas sous ce que la tâche demande (`VT_PHOTO_REFUS`).
- Une tâche reprise d'un autre type est la même tâche de visite : rien n'est recréé.
- Les doublons (la même tâche par deux sources) n'apparaissent qu'une fois.
- Rien n'est écrit dans TF Buddy avant « Écrire dans TF Buddy » (assistant) ou « Enregistrer le type » (type ouvert) ;
  l'écriture est celle du lot 2 (`vtEcrireFormulaire`), avec sa porte (409 tant que l'essai n'a pas conclu).

## 4. Approches

- **A (retenue) : tout à l'écran, une route de lecture de plus, l'écriture du lot 2.** L'assistant est un état de l'écran
  (`svAssistant`) ; il lit les checklists par une route nouvelle et écrit par les deux routes existantes (`PUT /visites/cadre`
  pour le type, puis `PUT /visites/types/{code}/formulaire`). Peu de serveur, une seule écriture TF Buddy déjà testée.
- B : une route serveur « assistant » qui crée le type et écrit le formulaire en une transaction. Écartée : TF Buddy n'est pas
  transactionnel (le lot 2 gère déjà la reprise sans doublon), et elle doublerait `vtEcrireFormulaire`.
- C : réutiliser la checklist du magasin elle-même comme formulaire. Écartée : le formulaire est « Visite · <type> » (lot 2),
  et une checklist du magasin a des postes et des heures que la visite ne doit pas toucher.

## 5. Ce qu'il faut côté serveur (décidé ici)

- `GET /visites/checklists-tfb?q=` (siège seul) : les checklists TF Buddy dont le nom contient `q` (sans accents ni casse),
  au plus 20, sans les « Visite · … » du cockpit ; chacune `{checklist, nom, taches (nombre), quand}`. Lecture par
  `PanelApi` (`GET /operational-framework/checklists`), jamais de SQL.
- `GET /visites/checklists-tfb/{id}/taches?type=` (siège seul) : ses tâches actives, dans l'ordre, chacune comme une ligne de
  `GET /visites/taches-tfb` (`tache, nom, photoRequise, magasin, dejaDans, sousCategorie`) plus `photo` et `reponse`
  proposées (celles de `con_controle` si la tâche y est, sinon photo `obligatoire` si la tâche la demande, sinon `aucune` ;
  réponse `etat`). Lecture par `vtChecklistTaches`.
- Un type nouveau reçoit son formulaire par la route existante : `PUT /visites/cadre` (type ajouté, `copieDe` si « d'un type »)
  puis `PUT /visites/types/{code}/formulaire`. Si la seconde échoue, le type existe sans formulaire et l'assistant reste
  ouvert à l'étape 4 avec le refus ; relancer ne recrée rien (lot 2).
- Rien de nouveau dans `con_controle` ni dans les tables.

## 6. Non-buts
- Pas de modification des tâches du magasin, ni de leurs checklists.
- Pas de suppression de checklist TF Buddy par l'assistant.
- Pas de passage automatique des 8 types (c'est `visites_types_tfb.php`).
- Les types dynamiques n'ont pas d'assistant.

## 7. Laissé au constructeur (mes choix, à vérifier par Sam en lisant)
- « quand » d'une checklist : le résumé de ses jours et de son heure tel que TF Buddy le rend (pas de calcul).
- Le module proposé pour une checklist reprise : un module nouveau à son nom sans le numéro (« Période de Fêtes »), code tiré du
  nom (`vtModuleDeNom`), modifiable ligne par ligne.
- L'ordre à l'étape 3 : d'abord le type source, puis les checklists dans l'ordre choisi ; une ligne décochée reste visible,
  grisée, jusqu'à l'étape 4.
- Annuler l'assistant ne laisse rien (ni type ni brouillon) ; le « brouillon » de la maquette est seulement visuel pendant
  l'assistant.
- Tests : banc `consultant/bin/tests_visites_tfb.php` (routes) ; captures réelles de l'écran comme au lot 2.
