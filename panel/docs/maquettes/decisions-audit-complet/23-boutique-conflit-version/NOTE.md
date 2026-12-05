# 23 · Conflit de version : « Relire la version de TF Buddy », la saisie gardée

**Codé le 05/12/2026 : tel que proposé, validé par Sam (« 23 ok »), les tableaux du brief pris en entier (confirmé par
Sam le 05/12/2026).** Captures du code au banc : `code-conflit.png`, `code.png` (les cadrages d'`apres-conflit.png` et
d'`apres.png`), `code-tableaux.png` (l'étape Budget & leviers), `code-sans-reponse.png` ; `ETAPE=code` de `capturer.cjs`.
- La règle, sans état : `fusion(base, saisie, tfb)` (`panel/public/dashboard/campagnes.js:242`, celle de `capturer.cjs`)
  pour un champ, `fusionner` (`:255`) pour l'assistant ; `canon` (`:227`) dit quand deux valeurs se valent (vide, null,
  absent, « non » et liste vide ; 600 et « 600 » ; une liste de choix sans son ordre ; une ligne sans ses cases vides).
  Un tableau du brief (type `rows`) est un seul champ. Les objectifs que l'assistant recalcule avant d'écrire (`deriver`)
  ne comptent pas pour une saisie (`:305`).
- `ouvrirEd` garde `ed.base` (`:210`) ; `persister` n'envoie rien tant qu'un conflit attend (`:561`), pose `ed.conflit`
  au 409 (`:583`) et, après une écriture, prend ce qui est écrit pour base et efface la couleur (`:575`).
- `relireVersion` (`:293`, action `relire-version` `:667`) : un `GET /dashboard/campagnes/fiche?id=`, rien d'écrit, rien
  de gardé au cockpit ; la version et le statut relus, `ed.tfb` (les chemins en couleur, la valeur de TF Buddy quand la
  saisie reste), la phrase « Version 4 relue : … » (`:312`). L'enregistrement qui suit est un geste du magasin.
- L'écran : `teinte` et `sous` (`:276`, `:277`) dans `controle()`, `lignes()` (`:394`) et `etapeCorps()` ; le pied et le
  nom des étapes dans `pageEdition()` (`:460`). `.cpg-tfb` : `panel/public/dashboard/campagnes.css:87`, la couleur du
  texte seule.
- Le texte du 409 : `panel/src/campagnes_tfb.php:564`.
- Tests : `php panel/bin/tests_campagnes.php` (`:149` le texte ; `:253` la règle cas par cas, puis le vrai `campagnes.js`
  joué par node devant un TF Buddy simulé ; 42 vérifications en tout, le fichier passe : 127 ok), et les 23 points de
  `ETAPE=code` au banc.

Ce que le code tranche au-delà de la maquette :
- **Second conflit.** Après une relecture, la base devient la version relue : un champ pas touché suit TF Buddy une
  deuxième fois, un champ tapé reste. Une couleur déjà posée reste tant que TF Buddy ne rechange pas le champ ; la phrase
  compte tous les champs en couleur.
- **Écriture sans réponse** (504 « issue incertaine, relisez avant de recommencer ») : même attente que le 409, le
  message du serveur et « Relire la version de TF Buddy ». Rien n'est renvoyé d'ici ; si l'écriture était passée, la
  relecture trouve la saisie du magasin (aucune couleur) et la version suivante. Une condition (`:583`), à retirer si
  Sam ne veut que le 409.
- **Pendant l'attente** : « Précédent » et les étapes déjà passées restent ouverts (ils n'écrivent rien) ; les étapes plus
  loin, qui enregistrent, attendent aussi.
- **Les choix multiples** (secteurs, demandes à l'agence…) : la liste entière suit la règle, ses cases en couleur. Un champ
  caché suit la règle sans être compté. Le récapitulatif (dernière étape) n'est pas coloré, sauf le statut.
- **Relecture refusée** : sans réponse ou 5xx, « TF Buddy ne répond pas : la version n'est pas relue. » ; 404, le message
  de la fiche ; campagne passée au réseau, « Cette campagne est devenue celle du réseau : elle se lit, elle ne se modifie
  plus d'ici. » Le bouton reste, les enregistrements attendent.

**Décision de Sam.** `| 23 | 8 | A7, conflit de version dans la Boutique | oui : « Relire la version de TF Buddy », la saisie gardée, les champs changés en couleur |`

**L'écran n'est pas la Boutique.** Boutique en ligne › Réglages n'envoie aucune version (`boutique_tfb.php`,
`boutique.js`, le panel TF Buddy `Webshop/SettingsRepository.php`) : son seul 409 est « créneau de retrait déjà pris ».
Le conflit de l'audit (part 8, A7 : « la 14 enregistrée ailleurs ») est celui de **Mon marketing › Campagnes locales ›
l'assistant**. C'est lui qui est montré. Le dossier garde le nom donné.

**Aujourd'hui** (`avant.png`, vu au banc). La campagne est ouverte en version 3, TF Buddy passe à la 4 entre-temps.
« Enregistrer et quitter » ou « Étape suivante » : `wr_campagnes_enregistrer()` (`panel/src/campagnes_tfb.php:562`) rend
409 « La campagne a été modifiée entre-temps dans TF Buddy : vos saisies restent à l'écran ; relisez-la dans un autre
onglet avant d'enregistrer à nouveau. » `persister()` (`panel/public/dashboard/campagnes.js:444`) écrit le message et
garde la version 3 : chaque nouvel essai est refusé de même. Il reste à quitter l'assistant, donc à perdre la saisie.

**Proposé.**
1. Au refus (`apres-conflit.png`) : « Modifiée entre-temps dans TF Buddy : rien n'est enregistré, votre saisie reste à
   l'écran. » et le bouton **« Relire la version de TF Buddy »**. Les deux enregistrements attendent la relecture.
2. Après le bouton (`apres.png`) : la campagne est relue, la version passe à 4, et chaque champ suit cette règle
   (`base` : la valeur lue à l'ouverture ; c'est la fonction `fusion` de `capturer.cjs`) :

| Le magasin | TF Buddy, entre-temps | À l'écran |
|---|---|---|
| a tapé | a changé aussi, autre valeur | la saisie reste, **en couleur** ; dessous, en gris : « TF Buddy : <valeur> » |
| n'a pas touché | a changé | la valeur de TF Buddy, **en couleur**, rien dessous |
| a tapé | n'a pas changé | la saisie reste, sans couleur |
| a tapé | a mis la même valeur | la saisie reste, sans couleur |

   La couleur est celle du texte du champ (`--prize-ink`, l'ocre de `.cai-att`), sans fond ni badge ; la ligne grise est
   un `.cai-aide`. Le nom d'une étape qui porte un champ changé prend la même couleur. Le message : « Version 4 relue :
   2 champs changés dans TF Buddy, en couleur. Votre saisie est gardée. » « Enregistrer » part ensuite avec la version 4
   et ce qui est à l'écran ; la couleur s'efface à l'enregistrement.

   Tranché pour le champ non touché : en couleur, sans ligne dessous. Sans couleur, une valeur changerait sous les yeux
   du magasin sans rien dire ; la ligne « TF Buddy : … » ne ferait que répéter le champ.

**À coder.**
- `panel/public/dashboard/campagnes.js` : `ouvrirEd()` garde la copie lue (`ed.base`) ; `persister()` reconnaît le 409
  (`e.code === 409`) et pose `ed.conflit` ; une action `relire-version` relit `GET /dashboard/campagnes/fiche?id=`,
  applique la règle au cadrage (`h.*`) et au brief (`b.*`), prend la version relue et garde `ed.tfb` (les chemins en
  couleur, la valeur de TF Buddy quand la saisie reste) ; `controle()`, `etapeCorps()` et `pageEdition()` écrivent la
  couleur, la ligne grise, le bouton, les boutons en attente et le nom des étapes.
- `panel/public/dashboard/campagnes.css` : `.cpg-tfb { color: var(--prize-ink); }` (champ et nom d'étape).
- `panel/src/campagnes_tfb.php:562` : le texte du 409 (plus de « dans un autre onglet »).
- TF Buddy : aucune route neuve. Lecture : `GET /panel/shops/{s}/franchise/campaigns/builder` et `…/campaigns/{id}`
  (`ep_campagnes_fiche`) ; écriture : le `POST /panel/shops/{s}/franchise/campaigns` existant, avec la version relue.
  Les deux avec le compte du magasin (`btqMagasin`), comme aujourd'hui. Rien n'est gardé au cockpit.

**Tests.**
- `php panel/bin/tests_campagnes.php` : le texte du 409.
- Au banc (`/banc/campagnes-raz`, campagne 14) : le scénario de `capturer.cjs` (écrire « ailleurs », taper, enregistrer :
  409 ; relire : version 4, nom gardé et coloré avec sa ligne, description reprise et colorée, date sans couleur) ;
  puis « Enregistrer et quitter » passe (200, version 5) et le corps reçu par le TF Buddy simulé porte la saisie du
  magasin pour le nom, la valeur de TF Buddy pour la description.
- Un second conflit entre la relecture et l'enregistrement : 409 de nouveau, même chemin.
- La relecture sans réponse : le bouton reste, « TF Buddy ne répond pas : la version n'est pas relue. »

**Incertain.**
- Les tableaux du brief (offre, objectifs, canaux : type `rows`) n'ont pas d'identifiant de ligne : la règle s'y
  applique au tableau entier (pas touché : celui de TF Buddy, son titre en couleur ; touché des deux côtés : celui du
  magasin, son titre en couleur, « TF Buddy : n lignes » dessous). **Confirmé par Sam le 05/12/2026**, codé ainsi
  (`code-tableaux.png`). Ce que la ligne grise ne dit pas : quelles lignes diffèrent.
- Une campagne supprimée ou devenue « du réseau » entre-temps : la relecture rend 404 ou `modifiable` faux ; le message
  est écrit, les enregistrements attendent. Codé et testé (node), pas maquetté ni capturé.
- La valeur de TF Buddy sous un champ est écrite en entier (une description peut être longue).
- Le 409 est celui du banc (`CAMPAIGN_VERSION_CONFLICT`) ; le panel TF Buddy relaie un 409 de l'API
  (`Franchise/CampaignRepository.php:24`) et le cockpit ne regarde que le code 409. Il n'a pas été provoqué sur le
  vrai TF Buddy (aucun appel réel d'ici).
- Si Sam voulait bien la Boutique : il n'y a rien à relire là-bas, TF Buddy n'y tient pas de version (le dernier
  enregistrement gagne). Ce serait une demande à TF Buddy.
