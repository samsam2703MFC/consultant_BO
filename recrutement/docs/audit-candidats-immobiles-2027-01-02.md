# Audit — « Retirer les candidats qui n'ont pas bougé depuis 3 mois, les mettre en archivé »

Demande de Sam, 02/01/2027 : « fais moi un audit complet, retire les candidats qui n'ont pas bougé depuis
3 mois, pour tous les endroits » — puis, dans le même échange : « les mettre en archivé ».
Rien n'est codé : ce document dit ce qui existe, ce que la règle emporterait, et ce qui reste à trancher.

## 1. Ce qui existe déjà

| Mécanisme | Où | Ce qu'il fait aujourd'hui |
|---|---|---|
| `bouge(c)` | `web/src/data.ts` | La **seule** mesure du mouvement : la plus récente de `stageChangedAt`, `lastActivityAt`, `createdAt`. |
| « Dormants » | `App.tsx`, `JOURS_DORMANT = 30` | Une **vue**, pas un état : aucun rappel, jamais sorti de la 1re étape, rien depuis 30 jours. Le dossier reste ouvert et compté partout. |
| « Arrêtés » (`closed`) | partout | Le parcours est arrêté à la main (motif, note, e-mail facultatif) ou abouti. |
| **`autoArchived`** | colonne `crm_candidates.auto_archived` | **L'archivage automatique existe déjà, mais plus rien ne l'allume.** La colonne est créée, transportée par `read_state` / `write_state`, lue partout comme `c.closed || c.autoArchived`, et remise à 0 par les quatre chemins de réactivation. Aucune ligne du dépôt ne l'écrit à 1 : l'écran « Archives → Archivés auto » a été retiré. |
| « Leads sans réponse » (relance J+7, clôture J+14) | `index.php:4082` | **Retiré le 11/11/2026 à la demande du client** (« retire aussi la relance »). Rien ne part ni ne se ferme tout seul depuis. |

**Conséquence** : « les mettre en archivé » ne demande pas un nouvel état. Il demande de **rallumer
`auto_archived`**, avec une règle de 3 mois, et de réparer les endroits qui ne le regardent pas.

## 2. Combien de fiches, sur le serveur de production ?

Relevé le 02/01/2027 en lecture seule (`tools/diag-donnees.php`, section « Dossiers immobiles », workflow
« Diagnostic des données »). Comptes seulement, aucun nom.

- **111 dossiers ouverts**, 100 arrêtés, **0 archivé** (la colonne n'a jamais servi).
- Temps depuis le dernier mouvement, sur les 111 ouverts :
  moins d'un mois **24** · 1 à 3 mois **53** · **3 à 6 mois 34** · 6 à 12 mois 0 · plus de 12 mois 0.
- Donc la règle des 3 mois emporterait **34 dossiers, soit 31 % des dossiers ouverts**.
- Parmi ces 34 : **0** a un rappel ouvert (échu ou à venir), **0** a un rendez-vous à venir,
  **1** a rempli un questionnaire, **34** sont rattachés à un emplacement.
- **32 des 34** sont déjà affichés comme « Dormants » : ils sont restés à l'étape 1 « Dossier reçu ».
  Les deux autres sont à « Premier contact » et « Entretien découverte ».
- Par lieu : Dour 13 · Hannut 13 · Tubize 4 · province d'Anvers 2 · West-Vlaanderen 1 · Oost-Vlaanderen 1.

Autrement dit : la mesure est sans surprise, et aucun dossier « vivant » (rappel, rendez-vous, étape
avancée) ne serait emporté par la règle telle quelle, **aujourd'hui**. Ce ne sera pas vrai pour toujours :
la règle doit quand même épargner ces cas (§ 5).

## 3. Tous les endroits où un candidat est listé ou compté

### 3.1 Ceux qui respectent déjà l'archivage — rien à coder

Ils testent `c.closed || c.autoArchived` (ou passent par `data.ts`, qui le teste) : poser le drapeau suffit.

| Endroit | Fichier | Ce qui change |
|---|---|---|
| Rail : compteurs Candidats / Nouveaux / Questionnaires | `App.tsx`, `data.ts` | Les 34 sortent de « À traiter », de « Nouveaux » et des questionnaires à lire. |
| Parcours : puces de portée et liste | `App.tsx` (`dansPortee`, `compteurs`) | « En cours » et « Dormants » perdent 34 lignes ; **« Arrêtés » les gagne**. |
| Vue d'ensemble : questionnaires par lieu | `App.tsx` (`formsLieux`) | Le total par lieu baisse, le pourcentage de remplissage monte. |
| Emplacements : « N candidats » d'un arrondissement | `Emplacements.tsx` → `candidatsRelies` | Dour et Hannut perdent 13 chacun. |
| Newsletter des emplacements : destinataires | `NewsletterEmplacements.tsx` | Ils ne sont plus cochés d'office ; la case « Dossiers arrêtés aussi » les ramène. |
| Localisations → Par province | `VueProvinces.tsx` | Colonne « candidats » par localité. |
| Leads | `Leads.tsx` | Rapprochement lead ↔ fiche. |
| Analyse : abandons | `Analytics.tsx` (`autoArch`) | Une ligne « archivés automatiquement » existe déjà et se remplirait. |
| Réponses & tri | `ReponsesTri.tsx` | Filtre « arrêtés » déjà en place. |

### 3.2 Ceux qui ne regardent QUE `closed` — à corriger, sinon l'archivage ne se voit pas

C'est le vrai travail de « pour tous les endroits ». 17 fichiers du front et 5 requêtes du serveur.

| Endroit | Fichier / ligne | Ce qu'il compterait à tort |
|---|---|---|
| **Accueil : indicateurs** | `HomeTiles.tsx:69` (`active = !c.closed`) | Dossiers actifs, conversions, durées : 34 fiches mortes resteraient dans « actifs ». |
| **Analyse** | `Analytics.tsx:53` | Même chose pour le pipeline. |
| **Localisations : « ouverts » d'un lieu** | `LieuxVues.tsx:44` | « N en cours », et le **candidat le plus avancé** du lieu. |
| **Newsletters : publics** | `NewsletterEditeur.tsx:666-670` | « En cours », « Dormants » et « Tous les dossiers ouverts » les incluraient encore. **À trancher (§ 5.4).** |
| Newsletters : liste | `NlListe.tsx:66,156` | Le badge « arrêté » d'un destinataire. |
| Écrire à un groupe | `EcrireGroupe.tsx:89` | Cochés d'office. |
| Retenir un candidat | `RetenirCandidat.tsx:45` | Listé parmi les « vivants » du lieu. |
| Assistant candidat | `AssistantCandidat.tsx:54` | Proposé dans la liste. |
| Assistant contrat / Modèles légaux | `AssistantContrat.tsx:149`, `ModelesLegaux.tsx:157` | Sans effet réel (ces dossiers sont à l'étape 1), à aligner par cohérence. |
| Parcours (vue tableau), Contrats, Franchisés, Implantations, Fichiers, Documents, Appli mobile, Barre de commande | `ParcoursListe.tsx:79`, `VueContrats.tsx`, `VueFranchises.tsx`, `Implantations.tsx:398`, `Fichiers.tsx`, `VueAppMobile.tsx`, `CommandBar.tsx` | Affichage « arrêté / grisé » : un archivé doit se griser comme un arrêté. |
| **Serveur — candidats par emplacement** | `lib/reseau.php:245` | `closed = 0` : le Réseau compterait encore 34 candidats en prospection. |
| **Serveur — retours d'une campagne** | `lib/expansion_retours.php:221` | Colonne « Candidats » des Retours agences. |
| **Serveur — leads d'une campagne** | `index.php:12261` | Rapprochement lead ↔ fiche ouverte. |
| Serveur — bascule Suivi franchisé | `lib/sf_cockpit.php:620`, `lib/suivi_franchise.php` | Sans effet (étapes signées), à aligner. |
| Serveur — DIP DocuSign | `index.php:3633` | Idem. |

### 3.3 Ce qui ne doit PAS changer

- **La fiche** reste ouvrable et complète ; un archivé se rouvre d'un clic, comme un arrêté.
- **Les messages, rendez-vous, documents, notes** ne bougent pas.
- **Rien ne part au candidat.** L'archivage est interne, silencieux — pas de mail, pas de SMS.
- **Aucune suppression.** Le mot de Sam est « archivé », et la colonne est réversible.

## 4. Comment ça tournerait

- **Une passe serveur**, dans `crm_passes()` (`index.php`), au plus une fois par jour : la même mécanique
  que les baux, le countdown et les relances d'immersion. Elle tourne au cron ET sur « ↻ Rafraîchir ».
- Règle : `closed = 0` ET `auto_archived = 0` ET `GREATEST(stage_changed_at, last_activity_at, created_at)
  < NOW() − 3 mois` ET aucune exception du § 5 → `auto_archived = 1`, plus une note au fil
  (« Archivé automatiquement — aucun mouvement depuis 3 mois »), pour que la fiche dise pourquoi.
- **Réversible** : les quatre chemins de réactivation existants remettent déjà `auto_archived = 0`
  (rouvrir le parcours, recommencer, bascule Suivi franchisé, clic dans une newsletter). Un archivé qui
  répond à un e-mail ou reçoit un geste **revient tout seul**.
- **Première passe = 34 fiches d'un coup.** Prévoir le bilan à l'écran (« 34 dossiers archivés »).

## 5. Ce que Sam a tranché (02/01/2027) — et qui est codé

1. **Le délai** : 3 mois (90 jours), réglable sans mise en ligne (`archivage_immobiles_jours` ; 0 éteint la règle).
2. **Rattrapage** : les 34 dossiers déjà immobiles sont archivés **dès le premier passage**.
3. **Exceptions** : **aucune** — ni rappel posé, ni rendez-vous à venir, ni étape avancée.
4. **Newsletters** : **comme un arrêté** — il sort de « En cours » et de « Tous les dossiers ouverts », il reste
   joignable par « Tous les leads reçus » et par la case « Dossiers arrêtés aussi ».
5. **Où les voir** : dans la puce « Arrêtés », avec un badge gris « Archivé » qui les distingue des parcours
   arrêtés à la main, et « ↺ Réactiver » sur la fiche.

## 5 bis. Les questions telles qu'elles se posaient

1. **Le délai** : 3 mois pile (90 jours), comme demandé ? Les 53 dossiers de la tranche « 1 à 3 mois »
   basculeront au fil des semaines : environ une dizaine par mois.
2. **Les exceptions** : épargner un dossier qui a un **rappel posé**, un **rendez-vous à venir**, ou qui a
   dépassé une certaine étape (par exemple à partir du DIP) ? Aujourd'hui aucun des 34 n'est dans ce cas,
   mais la règle tournera tous les jours.
3. **Rattrapage ou progressif** : archiver les 34 d'un coup au premier passage, ou seulement ce qui
   franchit les 3 mois à partir de maintenant ?
4. **Newsletters** : un dossier archivé continue-t-il de recevoir les newsletters ? Aujourd'hui un dossier
   *arrêté* n'est plus dans « En cours » mais reste joignable par « Tous les leads reçus » et par la case
   « Dossiers arrêtés aussi ». Proposition : même traitement — il sort de « En cours », il reste joignable.
5. **Où les voir** : ils tombent dans la puce « Arrêtés » avec les parcours arrêtés à la main. Faut-il un
   badge « Archivé » distinct dans cette liste (proposé dans la maquette), ou une puce à part ?

## 6. Ce qui a été codé le 02/01/2027

1. Passe serveur `crm_archivage_immobiles()` dans `crm_passes()` : 1×/jour, seuil réglable, verrou `state_rev`,
   note au fil de la fiche, bilan et journal d'audit. Rien ne part au candidat.
2. `estFerme(c)` dans `data.ts` — la seule lecture autorisée —, et les 17 fichiers du front + 5 requêtes serveur
   du § 3.2 alignés dessus.
3. Badge gris « Archivé » dans la colonne fixe des badges, « Archivé — aucun mouvement depuis N jours » sous la
   ligne, « Archivé automatiquement » et « ↺ Réactiver » sur la fiche.
4. Le bilan de « ↻ Rafraîchir » annonce « N dossiers archivés (3 mois sans mouvement) ».
5. Tests `tests/archivageImmobiles.test.ts` (seuil et réversibilité) ; `npx tsc --noEmit`, `npm run build`,
   `tests_noms_globaux.php`, `test_chargement.php`, `tests_portails.php`, `tests_cles_acces.php` et
   `tools/check-traduction.sh` passent.
