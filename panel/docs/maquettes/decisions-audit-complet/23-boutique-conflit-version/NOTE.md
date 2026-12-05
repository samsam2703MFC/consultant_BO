# 23 · Conflit de version : « Relire la version de TF Buddy », la saisie gardée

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
  applique au tableau entier (pas touché : celui de TF Buddy ; touché des deux côtés : celui du magasin, son titre en
  couleur, « TF Buddy : n lignes » dessous). À confirmer avant de coder.
- Une campagne supprimée ou devenue « du réseau » entre-temps : la relecture rend 404 ou `modifiable` faux ; le message
  de la fiche suffit, mais ce cas n'est pas maquetté.
- Le 409 est celui du banc (`CAMPAIGN_VERSION_CONFLICT`) ; le panel TF Buddy relaie un 409 de l'API
  (`Franchise/CampaignRepository.php:24`) et le cockpit ne regarde que le code 409. Il n'a pas été provoqué sur le
  vrai TF Buddy (aucun appel réel d'ici).
- Si Sam voulait bien la Boutique : il n'y a rien à relire là-bas, TF Buddy n'y tient pas de version (le dernier
  enregistrement gagne). Ce serait une demande à TF Buddy.
