# Visio : le lien partagé, les sujets du helpdesk, le compte rendu PDF, le plan d'action et la preuve de fin (18/12/2026)

**Statut : codé le 18/12/2026 (« Coder avec les recos » : les six points « À trancher » pris comme proposés). Voir « Le code » en bas.**

Ce qu'a demandé Sam le 18/12/2026 :

- « pour les visites en visio : un lien partagé avec la personne (envoyé par mail) » ;
- « dans ce lien elle doit voir les topics encodés (reprendre le même que le helpdesk, mais pour le franchisé qui a sa réunion) » ;
- « à la fin de la visio on génère un PDF qui est envoyé aux participants avec les tâches du helpdesk (et les questions) » ;
- puis : « dans le helpdesk dans la visio il faut noter si la tâche est pour le franchisé ou le franchiseur (un des consultants), et que ce soit repris dans le plan d'action, pour avoir une structure homogène » ;
- « quand je suis dans la visio, dans le lien partagé, est-ce que j'ai accès direct au formulaire pour le helpdesk ? » → « Formulaire complet » ;
- « le même formulaire que le helpdesk » : les cinq champs du dashboard, tels quels ;
- enfin : « lors du helpdesk, la possibilité de mettre une capture d'écran comme preuve de finition, ou liée à un mail
  (helpdesk@atelierby.be), qui reprend à chaque finition de contrat ou de tâche un mail de confirmation ».

| Fichier | Écran | Ce qui change |
|---|---|---|
| `cote-1.png` (`apres-1.png`) | Cockpit › Visites › Créer une visite, étape 2, en visio | Sous le lien de la visio : **les participants** (le franchisé et la copie de Qui fait quoi, le consultant, et toute adresse ajoutée), et **les sujets de la visio** = les demandes du helpdesk du magasin, cochées ou non, avec la même référence, le même domaine, le même statut que l'écran « Demandes des franchisés ». « + Ajouter un sujet » crée une demande du helpdesk au nom du magasin. |
| `cote-2.png` (`apres-2.png`) | Le courriel à chaque participant | Un courriel par personne, avec **son** lien ; la liste des sujets ; « Voir les sujets et rejoindre la visio ». |
| `cote-3.png` (`apres-3.png`) | La page que le lien ouvre, avant la visio | La date, « Rejoindre la visio », les participants, **les sujets au format du helpdesk** (domaine, référence, demande, statut en couleur de texte, réponse du bureau et date limite), puis **« Une demande au bureau » : le formulaire du helpdesk du dashboard, tel quel** (le sujet, le titre, la demande, les photos — 4 au plus —, un passage du consultant ?), même route (`POST /helpdesk/magasin`). Envoyée depuis la page de la visio, la demande devient en plus un sujet de cette visio. Les choix y sont dessinés comme le veut le design system depuis le 05/12 (liseré, pas d'aplat). Les photos à envoyer avant la visio (lot 2) restent, repliées. |
| `cote-3b.png` (`apres-3b.png`) | La même page **pendant la visio** | Une ligne « La visio est en cours » avec « Revenir à la visio », et **le formulaire du helpdesk en haut**. Envoyée, la demande entre dans la liste des sujets et arrive aussitôt chez le consultant (écran 4). |
| `cote-4.png` (`apres-4.png`) | La visio au bureau (l'écran du lot 3) | **Le compte rendu, sujet par sujet** : la réponse au franchisé (elle part dans le helpdesk), le statut après la visio (En cours / Résolue), et des **actions du plan**, chacune avec **Pour** (Franchisé ou Franchiseur), **Qui** (pour le franchiseur : un des consultants ; pour le franchisé : le franchisé ou son équipe), **Priorité** (P0, P1, P2) et **Échéance** (calculée sur la priorité, modifiable). Une question est une action du franchiseur, « Répondre : … ». Un sujet envoyé pendant la visio par le formulaire arrive en bas, marqué « arrivé à 14:31 · Responsable B », avec ses photos. Avec l'enregistrement (lot 3), une réponse peut être « proposée » : l'envoi attend qu'on la valide. |
| `apres-5.png`, `compte-rendu-exemple.pdf` | Le compte rendu en PDF (A4, gabarit version A du design system §13.4) | Les participants, la date et l'heure, les sujets avec leur réponse et leur statut, **le plan d'action** (action, pour, qui, priorité, échéance, référence du sujet), une case à cocher par action. |
| `apres-7.png` | Terminer une action du plan (cockpit ; le franchisé a la même chose sur sa page) | **La preuve de fin**, obligatoire : une **capture d'écran** (collée, glissée ou prise au téléphone ; côté franchisé, c'est la photo de correction du plan d'action, déjà là) **ou un courriel reçu à helpdesk@atelierby.be** : transféré avec le n° de l'action (`PA-1042`) dans l'objet, il se rattache tout seul ; sinon on le choisit dans la liste des courriels du magasin. Sans preuve, « Terminer l'action » reste grisé. |
| `apres-8.png` | Le courriel de confirmation | À **chaque** action terminée (une tâche, un contrat signé…), un courriel part **de helpdesk@atelierby.be** aux participants de la visio : l'action, qui, quand, l'échéance, la preuve jointe, ce qui reste ouvert. Répondre revient au helpdesk. |
| `apres-6.png` | Le courriel du compte rendu | Aux participants, PDF joint ; les actions du magasin écrites dans le texte, celles du franchiseur comptées ; « Voir mon plan d'action ». |

Les écrans 5 à 8 n'ont pas d'« avant » : aucun compte rendu de visio n'existe aujourd'hui.

## Structure homogène : chaque action est un point du plan d'action

Les actions décidées en visio vont dans **le plan d'action du magasin**, la table des points des visites (`con_visite_action`), et
pas dans une liste à part :

| Dans la visio | Dans `con_visite_action` |
|---|---|
| Pour : Franchisé | `assigne` = `franchise` (ou `equipe` si c'est la responsable ou l'équipe) |
| Pour : Franchiseur | `assigne` = `consultant` ; **colonne à ajouter** pour dire lequel (aujourd'hui le plan ne garde que le rôle) |
| Priorité | `priorite` P0 / P1 / P2 |
| Échéance | `echeance`, calculée avec les délais de Qui fait quoi (P0 : 2 j, P1 : 7 j, P2 : 14 j), modifiable |
| L'action | `titre` (et `detail`) |
| Le sujet | `point_ref` = la référence de la demande du helpdesk (ex. `hdk:20260915-F6D8F`), `visite_id` = la visio |
| Statut | `ouvert` à la création, puis le circuit habituel du plan (attente, validé, à reprendre, fermé) |

Chaque action porte un numéro (`PA-` + son id) : il est dans le PDF, dans l'objet de la confirmation, et c'est lui qui
rattache un courriel transféré à helpdesk@atelierby.be. La preuve : `photo_id` (existe) ou un courriel rattaché (**colonne à ajouter**).

Ainsi le franchisé voit ses actions de visio sur sa page avec celles des visites sur place, et le cockpit les suit au même endroit.
La réponse et le statut de chaque sujet restent dans le helpdesk (`PATCH /cases/{id}/reply`, `/status`).

## À trancher (tranchés le 18/12/2026 : « Coder avec les recos », les six propositions)

1. **Le lien** : un lien **par participant** (on peut en retirer un sans toucher aux autres) qui ne montre **que cette réunion**,
   pas les rapports ni les chiffres du magasin. La page « Mon suivi » du franchisé garde son lien à lui.
2. **Une action du franchiseur** : elle n'attend pas de photo de correction du franchisé ; c'est le consultant qui la passe à « fait ».
   Le franchisé la voit-il sur sa page (proposé : oui, en lecture) ?
3. **Le plan de développement** (`con_plan_action`, l'engagement annuel) n'est pas touché : le « plan d'action » ici est celui des
   points de visite. À dire si Sam pensait à l'autre.
4. **La boîte helpdesk@atelierby.be** : existe-t-elle chez OVH ? Le cockpit la lirait en IMAP toutes les 5 minutes (comme la boîte du
   magasin, `panel/src/boite_mail.php`) et enverrait les confirmations de cette adresse ; ses accès iraient dans `erp_cles`.
5. **La confirmation** part-elle à tous les participants de la visio, ou seulement au franchisé et au consultant de l'action ?
   (proposé : tous les participants).
6. Les sujets cochés à la création : toutes les demandes ouvertes du magasin, ou aucune par défaut ? (proposé : toutes les ouvertes).

## D'où viennent les données

Les écrans « avant » sont les captures du code réel déjà faites pour les lots 1 à 3 des visites (`../types-visite/`). Les
« après » sont du HTML statique sur les jetons du design system (`maquette.html`). Sont des **exemples** : Magasin A, Franchisé A,
Responsable B, Consultant A et B, les adresses (`@exemple.be`), les dates et heures, les sujets (écrits d'après des demandes
réelles du helpdesk, reformulées, sans prix), les réponses et les actions. Rien n'est lu ni écrit en ligne.

Régénérer : `node consultant/docs/maquettes/visio-sujets/generer.js` (Playwright requis).

## Le code (18/12/2026)

Les six points tranchés comme proposés : un lien par participant, qui ne montre que la réunion ; l'action du franchiseur se
lit chez le franchisé (dashboard › Plan d'action, « Mon suivi »), sans photo, le bureau la termine ; `con_plan_action` n'est
pas touché (le plan d'action est `con_visite_action`) ; helpdesk@atelierby.be lue en IMAP par le cron du helpdesk ; la
confirmation part à tous les participants ; à la création, toutes les demandes ouvertes du magasin sont cochées.

| Où | Quoi |
|---|---|
| `consultant/src/visio_reunion.php` (`vio`) | Participants (`con_visio_participant`, un jeton chacun, jamais rendu au cockpit), sujets (`con_visio_sujet`), l'invitation de chacun, la page du lien (`/visio/reunion?j=` et sa demande, ses photos, son PDF), le compte rendu (brouillon, envoi rejouable : réponses et statuts au helpdesk, actions au plan `PA-<id>`, PDF à chaque participant), « Terminer l'action » avec preuve, la confirmation de helpdesk@. |
| `consultant/src/helpdesk_courriels.php` (`hdc`) | La boîte helpdesk@ relevée par IMAP (`con_hdk_courriel`) ; un courriel qui porte « PA-12 » dans l'objet se rattache à l'action 12. Clés `helpdesk_imap_serveur`, `helpdesk_imap_utilisateur`, `helpdesk_imap_mot_de_passe`, `helpdesk_courriel` (défaut helpdesk@atelierby.be) : sans elles, rien n'est lu, la capture d'écran suffit. |
| `consultant/public/assets/js/suivi-visio*.js` | L'étape 2 de « Créer une visite » en visio : les participants, les sujets, « + Ajouter un sujet ». |
| `consultant/public/reunion/` | La page du lien (`/reunion/?j=`) : la visio, le formulaire du helpdesk (5 champs), les sujets, les photos avant la visio ; après : le compte rendu et ses actions. |
| `consultant/public/assets/js/visio-cr.js` | Le compte rendu au bureau (visites/, fiche et review d'une visite en visio) et « Terminer l'action ». |
| `panel/public/dashboard/plan-fil.js`, `consultant/public/suivi/suivi.js` | L'action du franchiseur se lit : numéro, « par le franchiseur », qui ; pas de photo à envoyer. |

Captures du code et gestes vérifiés (API simulée, rien en ligne) :
`node consultant/docs/maquettes/visio-sujets/capturer-etape2.cjs` (`code-0-etape2.png`) et
`node consultant/docs/maquettes/visio-sujets/capturer-code.cjs` (`code-1-lien.png` à `code-5-fil.png`). Banc PHP :
`php consultant/bin/tests_visio_reunion.php`.

Pas fait : les courriels et le PDF sont en français seulement ; la réponse « proposée d'après l'enregistrement »
(lot 3) n'est pas branchée ; le formulaire de la page passe par sa route (`POST /visio/reunion/demande`, le même
`hdkPreparer` que le dashboard). Un expéditeur helpdesk@ envoyé par un serveur SMTP d'un autre domaine peut échouer au
contrôle SPF : à vérifier à la première confirmation.

## La page du lien en néerlandais (18/12/2026)

Sam : « traduire la page du lien en néerlandais ». La page parle la langue du magasin (« Qui fait quoi », `suLangue`) au
franchisé et à son équipe, le français au consultant ; « FR · NL » en haut à droite la change, le choix est gardé par le
navigateur (`rv-langue`) et envoyé au serveur (`?l=`, « l » des envois). Un magasin réglé en anglais ou en allemand : français.
Le serveur traduit ce qu'il rend (`vioLangue`, `vioT`, `vioJour(…, 'nl')`, `VIO_DOMAINES_NL`, `VIO_STATUTS_NL`, le type par
`suTypeNom`, les photos par leur `libelle_nl`) ; la page, le reste. Ce que les personnes écrivent (titres, demandes, réponses
du bureau) reste tel quel. Restent en français : le courriel d'invitation, le compte rendu en PDF et la confirmation, et les
refus du formulaire du helpdesk (`hdkPreparer`), que la page devance.

`cote-nl.png` (avant / après), `nl-1-en-cours.png`, `nl-2-avant.png`, `nl-3-verslag.png`, `nl-4-telefoon.png`, `nl-5-fr.png` :
`node consultant/docs/maquettes/visio-sujets/capturer-nl.cjs` (18 vérifications, API simulée).

## « + Un consultant » dans les participants (18/12/2026)

Sam : « rajouter la liste des consultants dans les ajouts ». Sous la ligne d'ajout libre des participants (étape 2 de
« Créer une visite » en visio, et l'étape « visite » d'une visite déjà créée), une liste « + Un consultant » : les
consultants du cockpit qui ont une adresse lisible et ne sont pas déjà dans la liste. En choisir un l'ajoute tout de suite
(rôle Consultant, son adresse du cockpit, « ajouté ») ; il reçoit son lien comme les autres. Code : `suivi-visio.js`
(`ajoutCons`), `suivi-visio-tpl.js`, `suivi-vals.js` (les consultants passés à `visioVals`). Captures :
`code-6-consultant-liste.png` (la liste), `code-7-consultant-ajoute.png` (Consultant C ajouté), par
`node consultant/docs/maquettes/visio-sujets/capturer-etape2.cjs` (9 vérifications).

## Le franchisé voit, le consultant remplit (maquette du 18/12/2026)

Sam : « c'est le consultant qui remplit le helpdesk, donc le franchisé a seulement la vue » ; l'écran : la page du lien
de la visio. Maquette seulement (`maquette-vue-franchise.cjs`).

| Fichier | Ce qu'il montre |
|---|---|
| `code-1-lien.png` | avant : tout participant a le formulaire |
| `vue-1-franchise.png` | après, le franchisé et son équipe : les sujets, sans formulaire |
| `vue-2-consultant.png` | après, un consultant : le formulaire, comme aujourd'hui |
| `planche-vue.png` | les trois côte à côte |

Recommandé : `formulaire` vrai seulement pour un participant consultant (et le réglage du type à Oui) ; `POST` d'une
demande refusé en 409 pour les autres ; la phrase « Une question de plus ? » du courriel au seul consultant. Le
franchisé garde les photos à envoyer avant la visio.

### Après réel (18/12/2026, « Coder les trois »)

Codé comme recommandé (`vioFormulaireHelpdesk($v, $p)`) : le formulaire au seul consultant, la demande d'un autre
participant refusée en 409 (« Les demandes de cette visio sont inscrites par votre consultant : la vôtre passe par
votre dashboard (Assistance). », en néerlandais aussi), la phrase du courriel au seul consultant. Captures :
`code-1-lien.png` (le consultant) et `code-1b-lien-franchise.png` (le franchisé), `node capturer-code.cjs`. Tests :
`php consultant/bin/tests_visio_reunion.php`.
