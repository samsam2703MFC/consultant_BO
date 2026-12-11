# Lot 3 « Rapport automatique » : avant / après (10/12/2026)

Conception : `docs/superpowers/specs/2026-12-09-visites-types-controles-rapport-design.md` (§5.3, §3, §7 lot 3). À valider
par Sam avant tout code.

| Fichier | Ce qu'il montre |
|---|---|
| `cote-tablette-accord.png` (`avant-…`, `apres-…`) | La tablette, au début de la visite. Après : à la place de « Visite pas encore démarrée », la demande d'accord : une case, le nom de qui accepte (et l'heure), le texte (équipe présente enregistrée aussi, transcription par ElevenLabs qui garde le son selon ses conditions habituelles, effacé chez nous après la transcription) ; « Démarrer et enregistrer » ou « Démarrer sans enregistrer » (la visite d'aujourd'hui) |
| `cote-tablette-enregistrement.png` | La visite en cours, étape « Vu sur place et recommandation ». Après : la bande de l'enregistrement (un point de 8 px, la durée, les tranches envoyées et celles en attente de réseau, Pause, Arrêter) ; l'étape devient facultative (« le brouillon viendra de l'enregistrement »), « Reste : … » en rouge disparaît et « Suivant » ne bloque plus |
| `cote-bureau-visio.png` | La visite en visio ouverte au bureau (le même écran que la tablette, dans le navigateur). Après : le lien de la visio, l'accord coché au début de l'appel avec le nom, « Enregistrer l'appel » (son de l'onglet et micro, Chrome et Edge) et le repli « Déposer un fichier audio » exporté de l'outil de visio |
| `cote-rapport.png` | L'étape 5 au bureau. Après : les champs de `suRapportContenu` proposés par l'IA, marqués « proposé » en texte, chacun avec « Valider » et le nombre de passages ; deux validés (qui, quand) ; « Ce qui va bien » déjà écrit par le consultant garde son texte, la proposition est à côté (« Reprendre ») ; « Vu sur place » cliqué : ses 4 passages sont surlignés dans la transcription, à droite, par locuteur ; deux points proposés d'après l'enregistrement, décochés ; l'envoi grisé, « 4 champs proposés à valider » |
| `cote-rapport-transcription.png` | La même étape pendant la transcription : la carte dit où en est le son, l'envoi est grisé (« transcription en cours »), pas d'envoi automatique |
| `cote-rapport-sans-brouillon.png` | La même étape quand le brouillon n'est pas venu : « Pas de brouillon : à rédiger à la main », la raison, l'envoi redevient possible |
| `cote-courriel.png` | L'ordre du jour d'une visite en visio (modèle `annonce`) : un paragraphe annonce l'enregistrement, avec accord demandé au début de l'appel |

**Choix faits pour la maquette** (la conception ne les fixait pas) :

- L'accord se donne dans la carte qui remplace « Visite pas encore démarrée » : deux boutons, l'un enregistre, l'autre pas.
- Les points proposés par l'IA arrivent **décochés** : rien d'écrit par l'IA ne part sans qu'une personne l'ait choisi (§3).
  Ils ne bloquent pas l'envoi ; seuls les champs proposés le bloquent.
- Une proposition posée à côté d'un champ déjà rempli par le consultant ne bloque pas l'envoi : son texte à lui part.
- Les voix de la transcription portent un nom (« Consultant A », « Franchisé A ») ou « Voix 3 » quand on ne sait pas qui parle.
- La carte de la transcription prend la tête de la colonne de droite ; l'envoi, les photos et la checklist passent dessous.
- Dans la carte des points, la priorité et l'origine s'écrivent en texte coloré, sans pastilles (`docs/DESIGN_SYSTEM.md` §2).
- L'écran du rapport est photographié à 1 600 px de large (l'avant aussi), pour que la transcription ait sa place.

**D'où viennent les données.** Les types, la checklist de la Régulière, les libellés, l'étape 5 (phrase par défaut, causes, délais,
ordre du jour) et le courriel `annonce` viennent du code : `../defauts.php` (`vcTypes`), `rapport.php` (`suPreparationVue`,
`suRapportVue` sans base) et `../lot2/reel-franchise.php` (`suRendre`). Sont des **exemples** : Magasin A, Consultant A,
Franchisé A, les dates et heures, la durée enregistrée et les tranches, les écarts de checklist et les deux points de la tablette,
l'adresse (« Franchisé A · adresse de Qui fait quoi »), le délai (fixé, le code le calcule sur l'heure de la capture), et surtout
**la transcription, le brouillon et les points proposés, écrits pour la maquette** (une boulangerie-pâtisserie : vitrine
viennoiserie, cuisson du pain, tartes de la veille, invendus, étiquettes du planogramme). Le lien personnel du franchisé est
masqué (`jeton=…`). Pas de prix, de téléphone, de jeton ni de clé.

**Comment c'est fait.** `generer.js` ouvre la tablette (`controle/`, `visites.js`) et le cockpit (`#/franchises`) **tout en
local**, comme `../lot2/reel.js` : chaque fichier est lu dans ce dépôt, la garde est doublée, l'API est simulée (`/visites/app`,
`/suivi/tableau`, `/suivi/preparation`, `/suivi/rapport` ; tout autre GET rend `{}`, aucune écriture n'est faite). L'avant est
l'écran tel que le code de la branche le dessine ; l'après est le même écran où le contenu changé est dessiné par-dessus avec les
classes de l'écran. Le courriel est une page statique autour du HTML rendu par le code. Captures à deviceScaleFactor 2.
Régénérer : `node consultant/docs/maquettes/types-visite/lot3/generer.js` (php et Playwright requis).

## Après réel (10/12/2026)

Captures du code réel de la tablette (Task 5 : `visites.js`, `visites-enreg.js`), API simulée en local comme `../lot2/reel-tablette.js`,
le micro simulé dans la page (une tranche part quand le script le dit, au lieu de toutes les 60 s). Le script vérifie aussi ce que
les captures ne montrent pas (48 vérifications, sortie 0 si toutes passent) : le bouton grisé tant que la case et le nom manquent,
l'accord avant le démarrage, la tranche `segment=s1&index=0` en corps brut, gardée dans IndexedDB (version 2, store `audio`)
réseau coupé puis envoyée au retour, un nouveau segment `s2` après le rechargement, 409 qui garde la tranche, 413 qui l'écarte,
`audio/fin` après la dernière tranche, la ligne « Enregistrement en cours » sur les autres écrans, le micro coupé par le
système (« Reprendre », segment suivant), le micro refusé (constat bloquant), et rien de changé sans accord. Régénérer :
`node consultant/docs/maquettes/types-visite/lot3/reel-tablette.js` (php et Playwright requis).

| Fichier | À comparer à | Écarts |
|---|---|---|
| `reel-tablette-accord.png` | `apres-tablette-accord.png` | Seule la ligne de l'accord diffère : l'heure « accepté à » est celle de la machine au moment où la case est cochée (la maquette : 09:02, un exemple), et la coche de la case est une coche dessinée (SVG), un peu plus épaisse que le « ✓ » de la maquette. Le reste est identique au pixel près. |
| `reel-tablette-enregistrement.png` | `apres-tablette-enregistrement.png` | Seuls la durée et le nombre de tranches diffèrent : la capture est prise une seconde après le démarrage (`0:00:01`, « 1 tranche envoyée · 1 en attente de réseau ») là où la maquette montre un exemple d'une heure (`1:08:24`, 68 tranches). Comme dans la maquette, la phrase « Facultatif : … » vient en tête de l'étape, ce qui fait reparaître la ligne « Vu sur place · pourquoi ▾ » que la tablette cache d'habitude (elle était la première de l'étape). Le reste est identique au pixel près. |
| `reel-tablette-sans-accord.png` | `avant-tablette-accord.png` | Aucun : identique au pixel près. Une visite d'un type sans rapport automatique garde « Visite pas encore démarrée » et « Démarrer la visite » ; démarrée sans enregistrer, une visite d'un type à rapport automatique n'a ni bande ni constat facultatif (vérifié par le script). |

**Ce que les maquettes ne montraient pas, choisi pour le code** : la bande en pause (le point gris, « ▶ Reprendre ») ; après un
rechargement, la bande attend un toucher sur « Reprendre » (un nouveau segment) au lieu de rouvrir le micro seule ; après
« Arrêter », « Enregistrement arrêté » et « ▶ Reprendre » seul (reprendre ouvre un nouveau segment et la fin repart avec tous les
segments) ; la fin de visite arrête l'enregistrement et envoie la fin. Revue du 10/12/2026 : la visite quittée pendant l'enregistrement,
chaque autre écran de la tablette porte une ligne (point de 8 px, « Enregistrement en cours · Magasin A · durée », « Revenir à la
visite › ») ; le micro refusé, l'accord reste mais ni bande ni constat facultatif (« Micro indisponible : la visite continue sans
enregistrement, le constat reste à écrire. ») — le constat n'est facultatif qu'avec un enregistrement commencé ; le micro coupé
par le système (iPad), la session s'arrête sans fin de visite et la bande propose « Reprendre ». Le néerlandais de ces textes est dans `visites-nl.js`.

**Task 6 : la visio au bureau et l'ordre du jour** (captures du code réel ; `reel-tablette.js`, 72 vérifications, sortie 0, et
`reel-courriel.js` + `reel-courriel.php`, le courriel rendu par `suRendre`). Le script vérifie aussi : la carte Visio pour une
visio seulement (une visite sur place garde sa carte), les deux boutons grisés sans la case et le nom, « Enregistrer l'appel » qui
appelle `getDisplayMedia({video: true, audio: true})` (piste vidéo arrêtée aussitôt) et `getUserMedia`, les deux mélangés dans un
`AudioContext` dont l'Enregistreur enregistre la destination, l'accord puis les tranches `s1`, Arrêter qui ferme le partage, le micro
et l'`AudioContext` et envoie la fin, « Reprendre » qui repasse par le partage (`s2`), le partage arrêté dans le navigateur qui coupe
la session sans fin, le partage sans son d'onglet (une ligne, rien n'enregistre), le fichier déposé en multipart (`fichier`) après
l'accord et « reçu, transcription en cours » ; et deux corrections de la revue de la Task 5 : « Arrêter » pendant que le système
coupe se termine et envoie la fin, un MediaRecorder qui refuse de naître ne compte pas de segment et referme le micro.

| Fichier | À comparer à | Écarts |
|---|---|---|
| `reel-bureau-visio.png` | `apres-bureau-visio.png` | Seule la ligne de l'accord diffère : l'heure est celle de la machine quand la case est cochée (la maquette : 09:31) et la coche est dessinée (SVG), comme sur la tablette. Le reste est identique au pixel près. |
| `reel-courriel.png` | `apres-courriel.png` | Le paragraphe n'a pas le fond beige qui, sur la maquette, marquait le texte nouveau : dans le courriel, c'est un paragraphe comme les autres. La page est 20 px moins haute (la maquette ajoutait une marge sous la carte). Le texte et sa place, sous la ligne de visio et avant les photos, sont identiques au pixel près. |

Ce que la maquette du bureau ne montrait pas, choisi pour le code : une fois l'enregistrement commencé, « Enregistrer l'appel » et
sa ligne laissent la place à la bande de l'enregistrement, sous la carte (Pause, Reprendre, Arrêter, comme sur la tablette) ;
« Reprendre » repasse par le partage de l'onglet. Sans son d'onglet : « Pas de son de l'onglet (Chrome ou Edge, « Partager
l'audio » coché) : déposez plutôt le fichier de la visio. » à la place de la ligne d'aide, en texte orangé, et rien n'enregistre.
Micro refusé mais onglet partagé : l'onglet seul est enregistré (« Micro indisponible : seul le son de l'onglet est enregistré. »).
Le fichier déposé : son nom, puis « envoi… », « reçu, transcription en cours » en vert ou la raison du refus en rouge, à la
place de la ligne « Sinon : … ». Une visio pas encore démarrée garde, sous la carte Visio, « Visite pas encore démarrée » ;
« Enregistrer l'appel » la démarre. Le paragraphe `{enregistrement}` est en quatre langues ; un modèle réglé dans Qui fait quoi
sans lui le reçoit sous `{visio}`.

**Task 7 : l'étape 5 au bureau, la transcription et la validation** (captures du code réel : `suivi-vals.js`, `suivi-tpl.js` ;
`reel-rapport.js` + `reel-rapport.php`, 42 vérifications, sortie 0). L'API du rapport n'est pas simulée : `reel-rapport.php` fait
tourner le vrai `suRapportVue` et le vrai `PUT /suivi/rapport/{id}` (`wr_suivi_rapport`) sur une base SQLite jetable, avec une
visite d'exemple (Magasin A, Consultant A), sa transcription (11 segments, 3 voix) et son brouillon écrits pour l'essai. Le script
vérifie aussi : une visite sans transcription a l'étape 5 d'aujourd'hui (la carte du rapport au caractère près, comparée au code de
la branche par défaut, `e9605430`), et « Enregistrer » n'y envoie que les champs changés ; « Valider » envoie `valides: [champ]`,
« Reprendre » `repris: [champ]`, avec les seuls champs changés depuis l'ouverture ; un champ proposé corrigé à la main ne compte plus
parmi ceux à valider (le serveur le valide à l'enregistrement) ; « 4 passages » surligne les 4 segments, « toute la transcription »
les rend tous ; l'envoi grisé jusqu'au dernier champ validé, puis actif ; aucune pastille dans l'étape. Régénérer :
`node consultant/docs/maquettes/types-visite/lot3/reel-rapport.js` (php, pdo_sqlite et Playwright requis).

| Fichier | À comparer à | Écarts |
|---|---|---|
| `reel-rapport.png` | `apres-rapport.png` | Une carte « Le score de la visite » de plus dans la colonne de gauche : le code la calcule d'après les 7 points de la checklist de l'exemple (la maquette n'avait pas de score). Les points sont dans l'ordre du serveur, par priorité (P1 de la tablette, P1 proposé, P2, P2) et non deux de la tablette puis deux proposés. « Clients » validé dit « Consultant A · 10/12 10:19 » (qui et quand, comme « La phrase »). En bas du rail, « Quitter » (l'écran tourne avec l'API, la maquette sans). Le reste est le même. |
| `reel-rapport-transcription.png` | `apres-rapport-transcription.png` | La carte dit « Son reçu, la dernière tranche à HH:MM ; le brouillon suit. » et « Sans brouillon le … à HH:MM, l'envoi se débloque. » avec l'heure de la machine (la dernière tranche est posée 20 min avant la capture). La durée reçue et l'heure d'envoi à ElevenLabs ne sont pas dans les données avant la transcription : elles n'y sont pas. La carte du score en plus, comme ci-dessus. |
| `reel-rapport-sans-brouillon.png` | `apres-rapport-sans-brouillon.png` | La raison dit « ElevenLabs n'a pas répondu, deux essais. Noté au journal. » sans les heures des essais (elles ne sont pas gardées). La carte du score en plus. Le reste est le même ; l'envoi est libre et la phrase d'introduction est celle d'aujourd'hui. |

Ce que les maquettes ne montraient pas, choisi pour le code : un point proposé d'après l'enregistrement s'ouvre d'un clic sur son
titre (la ligne d'édition des points de la tablette) ; la transcription défile dans sa carte au-delà de 1 200 px ; la raison sans
brouillon dit « Aucun son reçu. » sans transcription, « L'IA n'a pas répondu, deux essais. » quand l'échec vient du brouillon, et
« Aucun brouillon 24 h après la dernière tranche. » quand le délai est passé ; la voix du franchisé porte le nom du franchisé du magasin (`magasin.fr`
de la vue, « Franchisé » quand le magasin n'en a pas) ; les voix sans rôle connu s'appellent « Voix N » dans l'ordre où elles parlent. « Enregistrer » et l'envoi, pour toutes les visites, n'envoient que ce qui a changé depuis l'ouverture
de l'écran (le serveur accepte un corps partiel) : la phrase par défaut non retouchée n'est plus réécrite, le serveur la recalcule, la même pour l'écran, le
courriel, le PDF et son aperçu, la page du franchisé (`suRapportPhraseDefaut`).

**Task 8 : bancs et vérifications du lot** (10/12/2026) : `php consultant/bin/tests_visites_rapport_auto.php` (le serveur : accord,
tranches, segments, transcription, brouillon, garde-fou de l'envoi, purge) ; les trois scripts de captures vérifient l'écran
(`reel-tablette.js` 72 vérifications, `reel-courriel.js`, `reel-rapport.js` 42). Les routes et champs du lot sont décrits dans
`shared/docs/contrat-api.md` (accord, audio, audio/fin, audio/fichier, audio/cron, `valides` / `repris`, `transcription`,
`brouillon`, `envoiBloque`, `sansBrouillon`, `rapportAuto`, `enreg`). Une capture régénérée ne diffère de la maquette que par
les heures de la machine ; ne pas committer un PNG qui ne change que par l'heure.


**Revue finale** (10/12/2026, correctifs) : aucune capture ne change (les PNG régénérés ne diffèrent que par l'heure de la
machine et n'ont pas été committés). Ce qui change à l'écran sans être dans une capture : le fichier déposé de la carte Visio part
en morceaux de 5 Mo (un export de visio de 45 à 60 min pèse 30 à plusieurs centaines de Mo, le serveur en refusait plus de 8) et sa
ligne dit l'avancement, « visio.m4a · envoi… 1 / 3 », puis « reçu, transcription en cours » ou le message du serveur (« morceau
trop lourd : 5 Mo au plus ») au lieu de « fichier trop lourd » seul ; « Démarrer et enregistrer », « Enregistrer l'appel » et
« Reprendre » sont grisés pendant l'invite du micro ou du partage (un double toucher n'ouvre qu'une session). Les noms de segment
portent une part tirée au sort (`s1k2x9`) : les vérifications d'ordre de `reel-tablette.js` lisent le nom sans elle
(`segment=s1&index=0`) et vérifient à part qu'elle y est. `reel-tablette.js` : 80 vérifications (le dépôt en 3 morceaux et son
message de refus, le double toucher, les deux démarrages simultanés, la part tirée au sort, les tranches refusées — 409 : effacées
de la tablette après 7 jours ; 404 : toutes effacées) ; `reel-rapport.js` : 43 (un envoi refusé garde à l'écran le rapport que le
PUT vient d'écrire).
