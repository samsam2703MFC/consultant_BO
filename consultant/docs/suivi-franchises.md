# Suivi des franchisés (24/10/2026)

Le contrôle des franchisés sur le terrain, par tablette, réuni dans le rail du cockpit : **Franchisés · évaluation et
suivi › Suivi des franchisés**. Sur l'ordinateur, le bureau prépare les visites, adapte et envoie les rapports ; la
visite elle-même se fait sur la tablette ; le franchisé lit ses rapports et envoie ses corrections sur sa page.
Maquette d'origine : `consultant/docs/maquettes/suivi-franchises/`. Routes : `shared/docs/contrat-api.md`, « Le suivi des franchisés ».

## Le circuit d'une visite

| Temps | Où | Ce qui se passe |
|---|---|---|
| 1. Préparer | cockpit, Visites (l'assistant : étapes 1 à 4) | le dossier s'assemble tout seul (santé du magasin, points ouverts, tâches et contrôles photo, scoring, client mystère et comptoir, dernière météo en interne) ; le bureau coche ce qui part, choisit le type, annoncée ou inopinée, ajoute ses points (ils ouvrent la checklist) et « Envoie sur la tablette » |
| 2. Ordre du jour | courriel | visite **annoncée** : il part tout seul à J−2 (réglable), dans la langue du magasin, avec les points cochés « ordre du jour ». Visite **inopinée** : rien ne part et le franchisé ne la voit pas sur sa page |
| 3. Visiter | tablette, `controle/#controle/{id}` (l'app Visites en mode tablette ; le QR code de la fiche de visite, dans Visites, y mène directement — une visite pas encore démarrée l'annonce en tête, « ▶ Démarrer la visite » d'un toucher) | **la visite en six temps** (26/10/2026, ordre validé par Sam : on fait le tour debout, on vérifie sur place ce qui avait été décidé, puis on s'assoit avec le franchisé pour les chiffres, qui mènent aux décisions). La barre du bas montre les six temps (étapes faites sur le total, « ! » quand quelque chose bloque) ; en tête, les étapes du temps en cours en assistant horizontal (numérotées, reliées, la faite en vert). En bas à droite, « Suivant » : tant que l'étape n'est pas remplie, il refuse et dit ce qui reste (réglage « Suivant bloqué ») ; les photos, la checklist et les contrôles du jour passent d'eux-mêmes à l'étape suivante une seconde après le dernier point (réglage « passe d'elle-même », un toucher annule) ; les étapes à lire ne bloquent jamais, la barre du bas et les étapes en tête restent libres. Le score de la visite (26/10/2026, maquette A) : chaque question dit si elle compte dans le score (oui par défaut, jamais pour le texte libre) et son poids ×1, ×2, ×3 ; le score sur 100 se fige à la fin de la visite ; la tablette ne le montre qu'avant les signatures — la visite précédente du même type face à celle-ci, module par module —, puis il est dans le rapport (bureau et franchisé). Réglages › Checklist (26/10/2026) : chaque question a son type de réponse — OK / Écart / N/A, Oui / Non, note de 1 à 5, pourcentage, nombre (bornes et unité : hors des bornes, écart), choix unique, choix multiples (chaque réponse peut être marquée « écart »), texte libre —, son libellé en français et en néerlandais, une précision facultative, la photo attendue. La tablette entière s'ouvre dans la langue de la visite, celle du magasin (Halle en néerlandais) : écrans, boutons, messages, dates et checklist (26/10/2026 ; `assets/js/visites-nl.js` traduit l'écran rendu, les données saisies restent telles quelles) ; FR \| NL d'un toucher dans la barre du haut, sur chaque écran — dans une visite, il change la langue de cette visite ; l'accueil et l'agenda gardent la dernière langue choisie ; le point proposé au franchisé part dans cette langue, le bureau lit la réponse dans les écarts du rapport. Réglages › Contrôle guidé : le sens du contrôle (l'ordre des six temps, par glisser-déposer ou ↑ ↓, réglage `ordreTemps`) et, étape par étape, bloquante oui ou non (`etapesBloquantes`) — une étape bloquante pas remplie arrête tout ce qui la suit, y compris la barre du bas et les étapes en tête ; revenir en arrière reste libre. Le module Produit liste les obligatoires du magasin une par une, Oui / Non (avec « vue en caisse »), et « Toutes les autres sont là ». Chaque photo du jour est une question (27/10/2026) : sous la photo, sa réponse — OK / Écart / N/A par défaut, ou le type réglé dans Réglages › Checklist, bloc « Les photos du jour » en tête (type, libellés FR et NL, précision, choix, score, poids ; trois questions fixes, communes à tous les types) — et une remarque ; l'étape n'est remplie que photos prises et réponses données (« Reste : 1 réponse à donner ») ; la réponse compte dans le score et un écart part dans le rapport et les points proposés. Sur un point de checklist, la photo prise se voit en vignette (un toucher l'agrandit). **Toute photo ouverte en grand s'annote** (05/11/2026, maquette `consultant/docs/maquettes/reperes-photos/`, comme dans Contrôle des tâches) : « Annoter la photo », on glisse le doigt pour tracer un cadre numéroté, à la gravité du barème des tâches (exemplaire → critique), avec sa remarque ; la vignette porte « ✎ n » ; les repères partent dans le rapport (photo annotée en tête de la section Photos, cadres posés, remarques dessous), à l'écran du bureau et sur la page du franchisé (`PUT /visites/photos/{id}/reperes`, `con_visite_photo.reperes`). **1 · Extérieur** : la façade et l'arrière en photo, « L'extérieur » (les points de checklist qui se regardent dehors : façade, enseigne, terrasse…). **2 · Intérieur** : la photo de l'intérieur, l'expérience client (présente, cuisson, accueil), **l'équipe en poste** (05/11/2026, maquette `panel/docs/maquettes/equipe-en-poste/` — le planning du jour lu au panel, `GET /visites/equipe/{shop}` ; chaque personne en poste notée de 1 à 5 avec une remarque et trois contrôles éclair Oui / Non : en tenue de travail, SBAM, expérience client ; « pas vue » ; une personne absente ce jour-là dans Mon équipe (depuis le 27/11/2026 : maladie, congé payé, congé de circonstance, absence) n'est pas en poste : elle est rangée sous « Aussi au planning aujourd’hui », avec ses heures, « absente ce jour (Mon équipe) » et son motif (« malade », « en congé payé »…), et n'est pas à noter ; non bloquante par défaut ; interne, carte au rapport du bureau, jamais au franchisé ; `con_visite.personnel`), les modules de la checklist (Produit qui commence par « Les produits obligatoires sont là », Hygiène, Visuel, Planogramme, Assortiment…), les contrôles en photo du jour. **3 · Suivi de projet** : le dossier du bureau (seulement s'il a été envoyé), « Demandé par le bureau », les points décidés aux visites précédentes encore ouverts (le plus en retard d'abord ; photo de la correction, confirmer, escalader), les non-conformes d'une revisite, la checklist du consultant. **4 · Analyse**, assis avec le franchisé : en tête, **les outils de gestion** (17/11/2026, maquette `consultant/docs/maquettes/audit-outils-gestion/` — sept outils : plan de trésorerie, commandes dans l'ordinateur, étiquettes sur les commandes et sur les produits, tâches et checklists, revue du soir, commandes fournisseurs au panel ; pour chacun ce que le cockpit lit tout seul (`GET /visites/outils/{shop}`), le verdict Suivi / En partie / Pas suivi / N/A, la remarque — obligatoire sans « Suivi » —, la preuve en photo ; un « pas suivi » propose un point P1, un « en partie » un P2, aux délais du réseau ; le score sur 100 face au dernier audit ; **le (i)** à côté du titre et la synthèse portent le rappel de la marque, « en ne suivant pas les outils mis en place, aucun effort ne sera fait de la part de la marque en cas de problème ou de manquement de gestion », à lire avec le franchisé et à cocher ; étape bloquante par défaut ; `con_visite.outils`, `consultant/src/visites_outils.php`), puis KPI et santé du magasin (les quatre chiffres clés, le CA face au budget — en tête, le mois, le trimestre et l'année en trois jauges (05/11/2026, maquette `panel/docs/maquettes/budget-tablette/` : réalisé, attendu à date, au rythme actuel, écart ; un toucher ouvre l'onglet), puis cinq onglets — jour, semaine, mois, trimestre, année, arrêtés à la veille —, chacun avec son mini P&L (CA, coût matière, marge brute, invendus, personnel, frais généraux, résultat net face aux seuils de la Table KPI), le CA par ETP, l'année face à l'an passé, la structure des ventes et la structure du CA par canal — comptoir, B2B face à son plafond de 40 %, click & collect, livraison bureau —, le comptoir et les alertes ; `GET /visites/kpi/{shop}`, `GET /visites/budget/{shop}`), les six leviers (le mois, ou l'évolution de l'année : une barre fine par mois et par levier, le meilleur et le pire mois, la moyenne face au réseau), le trafic et Google, les tâches des derniers mois (faites sur demandées, les tâches notées sous 4 avec leur photo et les repères du contrôleur ; `GET /visites/taches/{shop}`), le client mystère. **5 · Développement** : le CA sous le budget — plus de 10 % sous l'attendu (réglage `caOrange`), le consultant note avec le franchisé **pourquoi**, le franchisé donne **trois pistes** et l'horizon (le mois prochain ou la fin du trimestre) ; l'étape reste marquée et « Terminer » y ramène tant que ce n'est pas noté ; les pistes deviennent des points à travailler à cette échéance (`budgetCa` sur la visite) —, vu sur place et recommandation, points à travailler. **6 · Météo et fin** : la météo du franchisé (le temps en un toucher, puis ses finances — 28/10/2026 : comment il se sent financièrement, de « À l'aise » à « Très inquiet », et « Tout est payé à temps ? » Oui / Non ; si non, ce qui est en retard — factures L'Atelier, autres fournisseurs, loyer, salaires et ONSS, TVA et impôts, banque et leasing, autre — et le détail, obligatoire : quoi, combien, depuis quand, ce qu'il prévoit ; l'étape n'est remplie qu'avec la réponse et, si non, le détail, et « Terminer » y ramène tant que le détail manque ; le bureau le lit dans la dernière météo du dossier —, puis le détail facultatif ; interne, jamais dans le rapport), **l'évaluation rapide** (05/11/2026, maquette `consultant/docs/maquettes/evaluation-rapide/`) — six axes notés de 1 à 5 avec le franchisé : propreté, capacité métier, management, développement commercial, contact client, respect des normes ; un commentaire par axe ; le radar se dessine à chaque note, la dernière évaluation du magasin en pointillé ; étape bloquante par défaut (Réglages › Contrôle guidé) ; elle part dans le rapport : le radar, la moyenne face à la précédente, chaque note et son commentaire, au PDF, à l'écran du bureau et sur la page du franchisé (`con_visite.evaluation`, `consultant/src/visites_evaluation.php`, `suEvalHtml`) —, les deux signatures (le consultant et le franchisé, côte à côte dans le rapport), terminer. Hors ligne, tout attend dans la file |
| 4. Brouillon | automatique | « Terminer » envoie le brouillon au bureau ; les points sont **proposés**, le franchisé ne voit encore rien |
| 5. Adapter et envoyer | cockpit, Visites (l'assistant : étape 5) | le bureau relit, corrige (depuis le 18/12/2026 : tous les points de la checklist, « Corriger via IA », la revue du contrôle qualité), choisit les points et les photos qui partent (les autres restent **internes**), voit l'aperçu, envoie : courriel avec copies, PDF joint quand le moteur PDF répond, notification, page du franchisé. Délai : 48 h après la visite (réglable) ; dépassé, un rappel au bureau ou l'envoi tel quel |
| 6. Corriger | page du franchisé, puis Points et corrections | le franchisé envoie la photo de sa correction ; le bureau l'accepte ou la renvoie « à reprendre » avec un mot et un nouveau délai ; le consultant ferme le point sur place |

Un changement de date ou une annulation d'une visite annoncée dont l'ordre du jour est parti envoie le courriel
« visite déplacée » ou « visite annulée ».

## Les écrans

| Écran | Adresse | Pour quoi |
|---|---|---|
| Visites | `#/franchises` | l'assistant (26/10/2026, maquette C de `consultant/docs/maquettes/franchises-wizard/`), une seule page. On arrive sur **À traiter** (17/12/2026, maquette `consultant/docs/maquettes/visites-visuel/`) : le tableau des visites qui attendent le bureau, groupées par étape (rapports à adapter, corrections à valider, dossiers à préparer, sur la tablette), la plus pressée en haut ; une ligne ouvre la visite à son étape. Au-dessus, un sélecteur segmenté sur une ligne (À traiter · la visite ouverte, fermée par × · Points décidés · Non signées · Types de visite · Contrôles), puis Relire et **+ Créer une visite**. Dans « Créer une visite », à gauche, les étapes en accordéon — avant la visite (1 le magasin, 2 la visite : type, annoncée ou inopinée, date, heure, durée, consultant ; la visite est créée au bout de l'étape 2), 3 le dossier (blocs, demandes au consultant en ordre du jour ou internes, son mot), 4 l'envoi (tablette, ordre du jour maintenant ou tout seul) ; pendant (la tablette) ; après (5 le rapport, 6 les corrections et les points ouverts du magasin). Une étape faite se replie sur une ligne et se rouvre d'un clic (« Modifier » à l'étape 2 change le jour, le consultant, le type : PUT /visites/{id}). À droite, la fiche de la visite se remplit à chaque choix : qui reçoit quoi (consultant, franchisé, bureau seulement), l'ordre du jour tel qu'il partira (les demandes surlignées), la suite. Chaque visite qui attend le bureau a sa ligne dans « À traiter » : rapport à adapter, corrections, dossier à finir ou en retard, visite pas encore faite ou en cours. La fiche porte le **QR code de la visite** (n° unique) : scanné avec la tablette, il ouvre directement son contrôle (`controle/#controle/{id}`, « Copier le lien » à côté ; généré dans la page par `assets/vendor/qrcode`, MIT). L'onglet **Points décidés** suit tout ce qui a été envoyé au franchisé et n'est pas fermé (ouvert, à reprendre, escaladé, photo reçue), groupé par échéance — en retard, d'ici dimanche, d'ici la fin du mois, plus tard —, filtré par magasin, « En retard », « D'ici dimanche » ou « Pistes CA » (les pistes de développement du CA sous le budget) ; une ligne ouvre sa visite à l'étape des corrections. L'étape 5 montre aussi « Le chiffre face au budget » tel que noté à la tablette, et dans « L'envoi » le GSM qui recevra le SMS et la copie. **Effacer la visite** (11/11/2026, demande de Sam), en tête de chaque visite ouverte, à n'importe quelle étape : après confirmation, la visite part avec ses réponses, ses photos, ses points et les tâches de son type ; à venir, elle est d'abord annulée (agenda du consultant, franchisé prévenu s'il avait reçu l'ordre du jour) — `DELETE /visites/{id}` |
| Fil du franchisé | `#/franchises/fil?shop=` | (19/11/2026, maquettes `consultant/docs/maquettes/fil-franchise`, retenu « A on toggle B ») la carte de chaque franchisé — consultant, problèmes de gestion et bonnes actions du mois, douze semaines en couleur, fils ouverts, prochaine visite — ; un clic ouvre son fil : ce que le cockpit sait déjà (visites et score, points décidés, rapports envoyés et lus, client mystère, demandes du helpdesk) et ce que le bureau y dépose — note, photos, captures d'écran (Ctrl+V), appel —, avec des étiquettes (Problème de gestion, À surveiller, Bonne action ; Équipe, Produit, Hygiène, Finances, Client). Un problème de gestion ouvre un **fil** ; une entrée « suite du fil » le prolonge, une bonne action qui le ferme le résout (ou « résoudre » à la main). Lire par semaine (les quatre dernières ouvertes, le reste replié par mois), par mois ou par année ; filtrer par étiquette, par famille, par fil. **Calendrier** en bascule : le mois jour par jour avec la semaine choisie à droite (« Ajouter au … »), l'année en carrés. **Au cockpit seulement** (Sam, 19/11/2026 : « le franchisé ne doit rien voir », « seulement via le cockpit ») : aucune route du fil n'est ouverte au franchisé, rien ne part vers sa page, ses courriels, son rapport ni la tablette de visite. Une entrée **épinglée** se rappelle au bureau dans le dossier de la prochaine visite (Visites, étape 3, bloc « Épinglé dans le fil du franchisé », marqué « reste au cockpit ») et n'est jamais envoyée sur la tablette. Les photos et captures vont dans le dossier privé (`consultant/src/fil_franchise.php`, tables `con_fil*`, routes : `shared/docs/contrat-api.md`) |
| Visite sur tablette | `#/franchises/tablette` | l'application `controle/` du consultant choisi, son lien d'installation, le circuit |
| Client mystère | `#/franchises/mystere` | les passages magasin par magasin, l'encodage d'un passage et ce qui le suit (points, contrôle à la visite suivante, tâche au responsable) |
| Page du franchisé | `#/franchises/page` | l'aperçu de sa page, son lien (copier, envoyer), ce qu'il voit et ne voit pas |
| Qui fait quoi | `#/franchises/quifaitquoi` | par magasin : qui prépare, adapte, envoie, valide les corrections, qui est en copie, l'adresse, le GSM et la langue du franchisé ; les SMS (envoyé ou coupé, les numéros en copie) ; les types annoncés ou inopinés ; les personnes et leurs droits ; les délais ; ce que voit le franchisé ; les courriels dans les quatre langues (aperçu, essai, remettre le texte livré) |
| Sources et API | `#/franchises/sources` | (26/10/2026) d'où viennent les données des consultants et des visites, lu dans le code et dans la base à chaque ouverture : les chemins du panel atelierby.tfbuddy.com appelés, les tables locales `con_` (lignes, colonnes, CREATE TABLE, migration), les tables TFBuddy lues sans API, les autres tables du cockpit touchées ; par écran, chaque route avec ses sources ; **les API manquantes** — pour chaque table `con_`, la ressource que le panel devrait ouvrir en lecture et en écriture (lister, lire, créer, modifier, supprimer ; corps JSON tiré des colonnes, structure SQL) et, pour chaque table TFBuddy lue en direct, la lecture à ouvrir ou la route existante à employer. « Copier la spec » / « Télécharger .md » : le Markdown à envoyer à TFBuddy (`GET /suivi/sources`, `consultant/src/suivi_sources.php`) |

Le sous-menu **Budget** (Suivi budget, Encodage du budget, Paramètres du budget) a quitté Magasins. Le sous-menu
« Suivi de terrain » est retiré : la conformité du comptoir est dans Produits › Comptoir · planogramme. Gestion
consultant ayant quitté la console le 18/10/2026, la planification se fait dans l'assistant Visites et le cadre de visite
de chaque magasin se lit dans Qui fait quoi. Paramètres › Client mystère encode dans la même table
(`con_scoring_msp`) ; l'écran Client mystère du suivi y ajoute les suites (points, contrôle, tâche).

## Types de visite et contrôles (09 et 10/12/2026)

Dans Visites (`#/franchises`), l'onglet **Types de visite** règle chaque type : sur place, en visio ou au choix (une
visio est toujours annoncée ; le lien de visio part dans l'ordre du jour, l'invitation et la page du franchisé).

- **Le formulaire est dans TF Buddy** (lot 2, 10/12/2026) : chaque contrôle d'un type est une tâche TF Buddy, et chaque
  type a sa checklist « Visite · <nom du type> ». L'onglet **Contrôles** liste les contrôles et ce qu'ils portent
  (référence, photo, réponse, score, poids). Le cockpit ne modifie jamais une tâche d'un magasin. Un point « sans
  réponse » apparaît sur la tablette et ne compte ni au score ni aux écarts. Pour une visite en visio, l'ordre du jour
  dit les **photos à envoyer avant** la visio, et le franchisé les envoie depuis sa page.
- **L'assistant des types** (10/12/2026) : « + Nouveau type » et « Assistant du type » construisent un type en quatre
  étapes — 1 le type ; 2 partir de rien, d'un type existant ou de checklists TF Buddy (lues, jamais modifiées) ; 3 les
  contrôles ; 4 vérifier, puis « Écrire dans TF Buddy ». L'assistant repart du type tel qu'il est à l'écran,
  modifications non enregistrées comprises. Dans un type ouvert, « + Checklist TF Buddy » en reprend une ; depuis le
  18/12/2026, elle trouve aussi les checklists « Visite · … » (voir plus bas).
- **Écritures dans TF Buddy** : fermées tant que l'essai sur l'environnement de test de TF Buddy n'a pas conclu ; à
  l'étape 4, « Écrire dans TF Buddy » est alors grisé, un encadré dit pourquoi, et rien n'est écrit, pas même le type.
  L'essai a conclu le 10/12/2026 (écritures ouvertes) ; les 8 types ont été passés le même jour (6 checklists
  « Visite · … », 81 tâches de visite).

## Le rapport automatique (lot 3, 11/12/2026)

Pour un type de visite réglé **Rapport automatique : Oui** (onglet Types de visite), et seulement avec l'accord du
franchisé, la visite est enregistrée, transcrite (ElevenLabs Scribe v2), et l'IA propose un brouillon du rapport que le
bureau relit avant tout envoi. Sans accord, la visite et le rapport sont ceux d'avant. Maquettes et captures du code :
`consultant/docs/maquettes/types-visite/lot3/`.

- **L'accord** : sur la tablette, à la place de « Visite pas encore démarrée », une carte demande l'accord (la case, le
  nom de qui accepte, l'heure gardée) ; « Démarrer et enregistrer » ou « Démarrer sans enregistrer ». Sans la case et le
  nom, les boutons restent grisés.
- **Sur la tablette** : une bande d'enregistrement (la durée, les tranches envoyées et celles en attente de réseau,
  Pause, Reprendre, Arrêter). Le son part par tranches d'une minute, gardées sur la tablette tant que le réseau manque.
  Avec un enregistrement commencé, l'étape « Vu sur place et recommandation » devient facultative (le brouillon viendra
  de l'enregistrement). Quitter la visite laisse une ligne « Enregistrement en cours » sur les autres écrans, avec
  « Revenir à la visite › ». Micro refusé : la visite continue sans enregistrement, le constat reste à écrire. Terminer
  la visite arrête l'enregistrement.
- **En visio, au bureau** : la carte Visio donne le lien, l'accord, « Enregistrer l'appel » (le son de l'onglet et le
  micro, Chrome et Edge, « Partager l'audio » coché) et, en repli, « Déposer un fichier audio » exporté de l'outil de
  visio. Le fichier : 1 Go au plus (réglage `visitesAudioFichierMo`, sinon « fichier trop lourd : 1 Go au plus ») ; les
  formats audio courants sont acceptés, aussi .aif, .aiff, .wma, .caf, .amr, .3gp, .mka. L'écran dit « reçu,
  transcription en cours » seulement quand tout le fichier est arrivé ; sinon « le fichier n'est pas arrivé en entier :
  déposez-le de nouveau ». Deux dépôts en même temps sur la même visite : le second remplace le premier, et l'écran du
  premier le dit. L'ordre du jour d'une visio annonce l'enregistrement (paragraphe `{enregistrement}`, quatre langues).
- **Étape 5, au bureau** : la transcription à côté du rapport ; chaque champ proposé par l'IA est marqué « · proposé »,
  avec « Valider » et ses passages dans la transcription (un clic les surligne). Un champ déjà écrit par le consultant
  garde son texte, la proposition est à côté (« Reprendre »). Corriger un champ proposé le valide ; le vider sans plus ne
  le valide pas (la proposition reste à valider) ; le vider puis « Valider » le laisse vide, validé par la personne. Les
  points proposés d'après l'enregistrement arrivent décochés.
- **Le garde-fou de l'envoi** : rien ne part chez le franchisé (bouton, ni l'horloge des 48 h) tant qu'un champ proposé
  n'est pas validé ou que la transcription est en cours ; l'envoi se débloque 24 h après la dernière tranche sans
  brouillon, ou après deux échecs, avec « Pas de brouillon : à rédiger à la main » et la raison.
- **L'audio** est effacé dès la transcription faite, au plus tard après 7 jours ; il est gardé hors du site.

## Ce qui a changé le 18/12/2026

### La visio : un lien par participant, les sujets, le compte rendu, la preuve

Maquettes, choix et captures du code : `consultant/docs/maquettes/visio-sujets/LISEZMOI.md`. Code :
`consultant/src/visio_reunion.php`, `consultant/public/reunion/`, `consultant/public/assets/js/suivi-visio.js`,
`visio-cr.js`. Tests : `php consultant/bin/tests_visio_reunion.php`.

- **Créer une visite, étape 2, en visio** : sous le lien de la visio, **les participants** (le franchisé et la copie de
  Qui fait quoi, le consultant, toute adresse ajoutée) et **les sujets de la visio** : les demandes du helpdesk du
  magasin, les ouvertes cochées par défaut. « + Ajouter un sujet » crée une demande du helpdesk au nom du magasin.
  « + Un consultant » ajoute un consultant du cockpit qui a une adresse, avec le rôle Consultant ; il reçoit son lien
  comme les autres. Même liste à l'étape « visite » d'une visite déjà créée.
- **Un lien par participant** : l'ordre du jour part à chacun avec son lien, `/reunion/?j=`, sans mot de passe. La page
  ne montre que cette réunion : la date, « Rejoindre la visio », les participants, les sujets au format du helpdesk, les
  photos à envoyer avant la visio ; après, le compte rendu et ses actions. Les rapports et les chiffres du magasin n'y
  sont pas. Le jeton d'un participant n'est jamais rendu au cockpit.
- **Le formulaire du helpdesk** (« Une demande au bureau », les champs du dashboard) n'est sur cette page que pour le
  **participant consultant**, et seulement si le type de la visite a « Formulaire du helpdesk » à Oui. Le franchisé et
  son équipe voient les sujets, sans formulaire ; leur demande est refusée (« Les demandes de cette visio sont inscrites
  par votre consultant : la vôtre passe par votre dashboard (Assistance). »). La phrase « Une question de plus ? » du
  courriel ne part qu'au consultant. Une demande envoyée depuis la page devient aussi un sujet de la visio.
- **La langue** : la page parle la langue du magasin au franchisé et à son équipe, le français au consultant ;
  « FR · NL » en haut la change (le choix est gardé par le navigateur). Un magasin en anglais ou en allemand : français.
  Ce que les personnes écrivent reste tel quel. Le courriel d'invitation, le compte rendu en PDF et la confirmation
  restent en français.
- **Le compte rendu, au bureau** (sous la visite) : pour chaque sujet, la réponse au franchisé et le statut après la
  visio, qui repartent au helpdesk ; des actions du plan, chacune avec Pour (Franchisé ou Franchiseur), Qui, la priorité
  (P0, P1, P2) et l'échéance (d'après les délais de Qui fait quoi, modifiable). « Terminer et envoyer le compte rendu aux
  n participants » : le PDF part à chaque participant. Sans participant, le bouton est grisé. Chaque action porte un
  numéro `PA-<n°>` et entre dans le plan d'action du magasin (`con_visite_action`). Une action du franchiseur se lit
  chez le magasin, sans photo à envoyer : c'est le bureau qui la termine.
- **« Terminer l'action »** demande une preuve : une capture d'écran (collée, glissée ou prise au téléphone) ou un
  courriel reçu à helpdesk@atelierby.be. Un courriel transféré avec le numéro de l'action (« PA-n ») dans l'objet se
  rattache tout seul ; sinon on le choisit dans la liste des courriels du magasin. Sans preuve, le bouton reste grisé.
  À la fin, un courriel de confirmation part de helpdesk@ aux participants, la preuve jointe. La boîte helpdesk@ n'est
  lue que si ses accès sont dans les clés ; sans eux, la capture d'écran suffit.

### Types de visite

Code : `consultant/public/assets/js/suivi-vals.js`, `suivi-tpl.js`, `consultant/src/visites_cadre.php`. Maquettes :
`consultant/docs/maquettes/types-visite/retirer-helpdesk/`, `consultant/docs/maquettes/reunion-visio/`.

- **Retirer** : × par ligne, « Retirer le module » sur un module, « Tout retirer » dans la barre « Contrôles ».
  « Tout remettre » rend la liste enregistrée. Rien n'est écrit avant l'enregistrement du type. Une tâche retirée sort
  de la checklist « Visite · … » et reste dans TF Buddy. Un type sans contrôle ne s'enregistre pas (bouton grisé).
- **« Formulaire du helpdesk »** (Oui ou Non, Oui par défaut ; visio seulement) : ouvre ou non le formulaire de la page
  du lien d'une visio.
- **« Réunion opérationnelle visio »** : un 9e type livré, en visio, 45 min, annoncé, formulaire du helpdesk à Oui, sans
  rapport automatique ; 4 modules, 10 questions en texte libre (hors score, en français et en néerlandais), 6 tâches.
- **Le cadre par semaine** : une ligne du cadre se compte aussi par semaine (en plus du mois et du trimestre). La
  Réunion opérationnelle visio pose d'office une par semaine dans chaque magasin, tant que le cadre réglé ne la nomme
  pas. La visite due ne compte pas les types en visio.
- **« + Checklist TF Buddy »** trouve aussi les checklists « Visite · … » (comme celle de la Réunion opérationnelle
  visio) et charge leurs tâches, chacune avec son module. Rien ne se déplace dans TF Buddy.

### Le rapport de visite : la checklist entière, « Corriger via IA », la revue du contrôle qualité

Maquette et captures du code : `consultant/docs/maquettes/checklist-franchise-ia/LISEZMOI.md`. Code :
`consultant/src/rapport_relecture.php`, `consultant/public/assets/js/suivi-tpl.js`, `panel/public/dashboard/plan-fil.js`,
`consultant/public/suivi/suivi.js`. Tests : `php consultant/bin/tests_rapport_relecture.php`.

- **Au bureau, étape 5**, la carte « La checklist » liste tous les points avec leur réponse, plus seulement les écarts.
  « Corriger via IA » relit les commentaires (orthographe et mise en forme seulement) et propose le texte dans des cases
  qu'on peut reprendre ; « Valider » garde. Ni une réponse ni une note ne change, et la tablette n'est jamais réécrite.
- **La revue du contrôle qualité** (les produits contrôlés pendant la visite) : la photo et le score sur 5 sont lus,
  jamais changés. Le score est déduit du bilan du contrôle : 5, moins 1 par point « à surveiller » ; 2 au plus avec un
  non conforme, 1 avec deux. Dessous, « Pourquoi ? La réponse du franchisé » : la note, « Corriger via IA », puis
  « Valider ».
- Une fois le rapport envoyé, plus rien ne se corrige.
- **Au franchisé** (dashboard › Plan d'action, « Mon suivi », PDF) : la checklist entière, module par module, la
  réponse de chaque point et le commentaire relu ; les filtres « Tout », « Écarts », « Conformes » ; les modules sans
  écart sont repliés. La revue du contrôle qualité : photo, note et score. Sur la page au lien (« Mon suivi »), la revue
  est sans photo.

### Le helpdesk : les tâches du bureau, l'origine des demandes

Code : `consultant/src/helpdesk.php`, `consultant/public/assets/js/helpdesk-vals.js`, `helpdesk-tpl.js`. Tests :
`php consultant/bin/tests_helpdesk_taches.php`, `php consultant/bin/tests_helpdesk.php`.

- **« + Nouvelle tâche »** (Franchisés › Demandes des franchisés) : le bureau crée une tâche pour un consultant ou pour
  le franchisé. Pour un consultant, le magasin n'est pas montré au magasin. Pour le franchisé, elle arrive dans
  Assistance › Mes demandes, où il répond. SMS au consultant ou au franchisé.
- **« Dans le plan d'action »** : pour une tâche du franchisé seulement. Cochée, l'échéance est de 7, 14, 30, 60 ou
  90 jours, et la tâche devient aussi une action du plan d'action du magasin.
- **La colonne « Origine »** de Demandes des franchisés (Formulaire, Réunion visio, Réunion sur place, Téléphone,
  E-mail, Visite, TF Buddy, Automatique) : déduite, ou choisie sur la fiche, avec son filtre. Le choix l'emporte.

### Les applications des magasins derrière la connexion du magasin

Code : `shared/src/acces.php` (`ACCES_APPLICATIONS`, `accesRefusLien`), `consultant/public/assets/js/acces-usage-tpl.js`.

- Quand le Pilotage exige la connexion des magasins (Franchisés › Accès & usage, « Exiger la connexion des
  magasins ») : le suivi des visites (`/suivi/`) et l'audit des fournisseurs (`/audit/`) gardent leur lien, mais
  demandent aussi la connexion du magasin du lien (ou du siège) ; le lien d'un autre magasin est refusé. Le catalogue de
  formation demande la connexion, sauf la tablette du poste, qui y lit avec son PIN.
- Restent ouverts : les appareils du magasin (caisse, production, planogramme, tablette des vendeuses, tablette
  d'autocontrôle) et les liens personnels (app employé, page du Master, suivi d'ouverture).
- Accès & usage a un bloc « Les applications des magasins » : chaque application et son accès quand c'est exigé.

## Ce qui a changé le 19/12/2026 : les visites passent par TF Buddy (lot A)

Détail technique et ce qui manque encore : `consultant/docs/visites-100-tfbuddy.md` § 5. Code :
`consultant/src/visites_tfb_sync.php`, `visites_tfb.php`, `visites_equipe.php`, `visites_outils.php`.

- **Contrôles** (onglet Contrôles, types de visite, tablette) : le nom d'un contrôle, son néerlandais et, pour une tâche
  de visite, son module sont ceux de TF Buddy (le module = la sous-catégorie TF Buddy, quand elle porte le nom d'un
  module connu). Le réglage du cockpit ne sert plus que tant que TF Buddy n'a pas été lu, et pour ce que TF Buddy ne
  garde pas (réponse, score, poids, photo facultative). Une tâche du magasin garde le module du cockpit.
- **Une visite en visio est aussi une réunion de TF Buddy** : planifiée, confirmée ou en cours, elle y est créée sous le
  magasin (titre « Visite · <type> — <magasin> », date, heure, durée, lien de la visio, ordre du jour = le type et les
  sujets cochés). Déplacée ou lien changé : la réunion suit ; annulée, effacée ou repassée sur place : la réunion est
  annulée ; terminée : elle reste. Les **sujets cochés** de la visio sont rattachés à cette réunion, les décochés en sont
  détachés. Les participants n'y sont pas inscrits.
- **Une visite terminée laisse ses résultats dans TF Buddy** : chaque point OK ou en écart d'un contrôle TF Buddy devient
  une revue de tâche dans la checklist « Visite · … » du type (acceptée ou non, la note de 1 à 5 s'il y en a une, le
  commentaire, le jour de la visite). Elles partent au cron des visites, pas au moment de terminer (3 visites par
  passage) ; un point corrigé après la fin repart ; un refus est retenté 3 passages. Pas de revue pour un point « sans
  objet », sans réponse, hors TF Buddy, ni pour un type sans checklist TF Buddy.
- **Rien de cela ne bloque un geste du cockpit** : une écriture refusée est gardée sur la visite et repart au changement
  suivant. Les écritures restent fermées tant que la porte de TF Buddy l'est ; le réglage `visitesTfbSynchro` à `false`
  coupe tout.
- **L'équipe en poste** (tablette, temps 2) : le planning du jour vient de TF Buddy seulement. S'il ne répond pas, la carte
  dit « planning du panel indisponible » (« TF Buddy n’est pas configuré (Paramètres › ERP) » sans configuration) ; il n'y
  a plus de liste de repli « table locale ».
- **Les outils de gestion** (tablette, temps 4) : les commandes dans l'ordinateur et les commandes fournisseurs sont lues
  par TF Buddy. Muet, la ligne le dit (« commandes clients : TF Buddy ne répond pas », « commandes fournisseurs : TF
  Buddy ne répond pas »). Les commandes fournisseurs sont désormais **celles en cours** au panel, pas l'historique de 30
  jours : « N commandes fournisseur en cours au panel · la dernière passée le … », ou « aucune commande fournisseur en
  cours au panel », qui n'est plus compté comme une faute.
- Pas encore vu en ligne (19/12/2026) : que la réunion se voie au panel du magasin, et que les revues de tâche soient
  acceptées pour tous les magasins.

## Annoncée ou inopinée

Chaque type de visite le porte (Qui fait quoi) : régulière, production,
bilan, ouverture, suivi de plan d'action et Réunion opérationnelle visio (18/12/2026) sont annoncés ; hygiène et qualité, client mystère et revisite sont
inopinés. Le bureau peut changer une visite précise en la préparant. Une inopinée n'envoie aucun courriel, n'apparaît
ni sur la page du franchisé ni dans son application, et le rappel de la veille ne part pas.

## Les courriels

Six modèles, chacun en français, néerlandais, anglais et allemand : annonce de visite, visite déplacée, visite
annulée, rapport de visite, relance (rapport pas lu après 3 jours), lien de la page. La langue suit le magasin
(Qui fait quoi), sinon sa région : Flandre en néerlandais, Cantons de l'Est en allemand. Dans un texte, une ligne vide
sépare les paragraphes ; `{sujets}` et `{points}` seuls sur leur ligne deviennent une liste (vide, elle dit pourquoi) ;
une variable vide seule sur sa ligne disparaît. Sans SMTP configuré, rien ne part : le rapport reste sur la page.

**Le rappel des outils de gestion** (17/11/2026, demande de Sam) : chaque courriel « Rapport de visite » porte, après
les points à travailler, le bloc des outils de gestion (`{outils_titre}`, `{outils}` : le score et chaque outil jugé, si
l'audit a été fait) et le rappel encadré `{rappel}`, dans la langue du magasin : « Les outils de gestion mis en place par la
marque sont à suivre. En ne les suivant pas, aucun effort ne sera fait de la part de la marque en cas de problème ou de
manquement de gestion. » Un texte réécrit dans Qui fait quoi avant cette date reçoit le bloc avant sa signature
(`suModeleAvecRappel`). Le même bloc est dans le PDF, l'écran du bureau et le rapport sur la page du franchisé.

## Le SMS de la validation

Quand le rapport part au franchisé (« Envoyer au franchisé », ou l'horloge quand le délai est dépassé et réglé
« Envoyé tel quel »), il reçoit aussi un SMS (11/11/2026, demande de Sam) : dans sa langue, la date de la visite, le
nombre de points à travailler et le lien de sa page — sans caractère hors de l'alphabet GSM, pour tenir en 160
caractères par SMS. Chaque numéro de « Qui fait quoi › Les SMS › Copie de chaque SMS » (Sam) reçoit ensuite la même
chose, précédée de « Copie du SMS envoyé à {magasin} ({numéro}) » ; la copie ne part que si le SMS du franchisé est
parti. Un seul SMS par visite : « Renvoyer le courriel » ne le renvoie pas.

Le GSM est celui de Qui fait quoi, sinon celui des alertes SMS des leads (MétaDonnée › Alertes SMS). Le fournisseur
est celui des alertes de leads (SMSAPI), sinon Twilio (`config.php › sms`). Sans GSM, sans fournisseur ou SMS coupés,
rien ne part et l'écran dit pourquoi ; le résultat est gardé sur la visite (`rapport.sms`) et au journal.

## La page du franchisé

`suivi/?shop=&jeton=` : sans mot de passe, le jeton est propre au magasin (changer le réglage `visitesJeton` invalide
tous les liens). Depuis le 18/12/2026, quand le Pilotage exige la connexion des magasins (Accès & usage), il faut aussi
la connexion du magasin du lien (ou du siège). C'est la seule page du franchisé : elle reprend l'ancienne « Mon suivi » (`dashboard/suivi.html`).
Elle parle la langue du magasin et montre, selon les réglages de Qui fait quoi :

- sa prochaine visite annoncée et ses sujets ;
- ses points à travailler, avec l'envoi de la photo de correction (réduite à 1600 px avant l'envoi) ;
- **à surveiller** : obligatoires manquées, contrôles majeurs ou critiques, infractions mineures, invendus au-dessus
  de la cible, réclamations sans réponse, avis faibles ;
- **chaque jour** : tâches sur 30 jours (jour par jour), notes du consultant, infractions, invendus, réclamations
  fournisseur, objectifs, remarques à l'équipe, note Google, CA de la semaine, comptoir — chaque tuile se déplie,
  « Tout voir » ouvre la liste complète. Les lectures sont celles de la fiche franchisé, gardées cinq minutes ;
- ses rapports de visite (marqués lus à l'ouverture ; depuis le 18/12/2026 avec la checklist entière par module et la
  revue du contrôle qualité, sans photo), ses passages client mystère montrés, son scoring ;
- le journal des 60 jours, sans ce qui reste interne (points proposés ou gardés au bureau, rapports encore en
  brouillon, passages client mystère non montrés).

`&apercu=1` est la vue du bureau : rien n'est envoyé ni marqué lu. `dashboard/suivi.html?shop=` (le bouton « La page
du franchisé » de la fiche franchisé, les anciens signets) redirige vers cet aperçu quand une session du cockpit est
ouverte ; sans session, elle dit au franchisé de demander son lien personnel.

## Vérifier

- `php bin/tests_fil.php` : le fil du franchisé — étiquettes, dates, fils (ouvert par un problème, fermé par une suite, rouvert), pièces rangées dans le dossier privé ou refusées sans rien écrire, lecture d'un magasin (visites, rapports, client mystère), cartes (base SQLite en mémoire).
- `php bin/tests_suivi.php` : rendu des courriels, modèles des quatre langues, dates longues, évaluation rapide (notes, radar, bloc du rapport), notes du client
  mystère, langue d'un magasin, jeton, le SMS de la validation (texte des quatre langues, GSM, copie) (sans base).
- 18/12/2026 : `php bin/tests_visio_reunion.php` (la visio), `php bin/tests_rapport_relecture.php` (la relecture du
  rapport), `php bin/tests_visites_types.php` (les types, la Réunion opérationnelle visio, le cadre par semaine),
  `php bin/tests_helpdesk_taches.php` et `php bin/tests_helpdesk.php` (tâches du bureau, origine).
- 19/12/2026 : `php bin/tests_visites_tfb_sync.php` (réunion, sujets, revues de tâche), `php bin/tests_visites_tfb.php`
  (contrôles lus dans TF Buddy), `php bin/tests_suivi.php`.
- Le parcours complet se rejoue sur une base locale : planifier, préparer, ordre du jour, visite sur tablette,
  brouillon, adapter, envoyer, correction du franchisé, validation, client mystère et ses suites, horloge.

## Délais des points proposés à la visite = ceux du réseau (13/11/2026)

- Client : « Règles du réseau » (la tablette proposait J+1 pour un P0 et J+3 pour un P1). `/visites/app` rend
  `delaisPoints` {P0, P1, P2} lus dans les règles (`suRegles()['delais']` : p0 2 · p1 7 · p2 14, Suivi › Qui fait quoi) ;
  la tablette (`visites.js`, `delaiPoint`) les pose comme échéance d'office d'un écart proposé et de « + Ajouter une
  action », et changer la priorité d'un point déplace son échéance si elle était encore celle de l'ancienne priorité.
