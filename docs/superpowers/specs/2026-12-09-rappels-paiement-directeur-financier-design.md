# Les rappels de paiement du Directeur financier — conception (09/12/2026)

État : **à valider par Sam**. Maquette : `panel/docs/maquettes/rappels-paiement-financier/`.

## La demande, et pourquoi

Sam, le 09/12/2026 : « l'agent trooper commercial ou financier (plutôt) doit pouvoir, en fonction des paramètres (rappel
automatique 7 jours = rappel doux, 14 jours rappel, ensuite mail + SMS tous les 7 jours), s'occuper de tout ça et te
faire un rapport ; rajouter dans sa liste de fonctions ».

Aujourd'hui une facture échue n'est relancée que si le magasin y pense : Factures › Émises › « relancer… », à la main,
client par client. Le but : que plus aucune facture échue ne reste sans rappel, sans que le magasin ait à y penser, et
que le magasin comme le PDG voient ce qui a été fait et ce que cela a rapporté.

## Ce que Sam a décidé (09/12/2026)

1. Les rappels portent sur les **factures impayées** des entreprises de chaque magasin (pas les offres, pas les redevances).
2. **Trois modes**, comme l'agent des offres : Éteint · Prépare, vous validez · Relance seul. **Prépare par défaut.**
3. Les délais (7 · 14 · 7 jours) sont réglés par **le siège, pour tout le réseau** ; le magasin les lit.

## Buts, hors périmètre, à ne pas faire

- **Buts** : le rythme ci-dessous tenu seul ; un suivi lisible par entreprise ; un rapport au magasin et un au PDG ;
  la fonction ajoutée à la liste du Directeur financier (dashboard et fiche du poste dans Troop).
- **Hors périmètre (lot 1)** : lire les réponses des clients (l'agent des offres le fait, pas celui-ci) ; les
  particuliers ; les redevances ; les textes en néerlandais ou en anglais ; le téléphone (écran d'ordinateur seulement,
  comme Factures).
- **À ne pas faire** : relancer une facture payée ou créditée ; relancer deux fois le même pas ; écrire dans TF Buddy
  avec le compte du cockpit à la place du magasin ; laisser un magasin changer les délais du réseau ; proposer seul une
  remise, un échéancier ou une note de crédit.

## Le rythme

Les jours se comptent **depuis l'échéance** de la facture (choix de Claude : c'est le retard qui déclenche, pas la date
de facture).

| Quand | Ce qu'il fait | Par | Seul ? |
|---|---|---|---|
| J+7 après l'échéance (`doux`) | rappel doux | e-mail | en « Relance seul » |
| J+14 (`rappel`) | rappel | e-mail | en « Relance seul » |
| ensuite tous les 7 jours (`puis`) | rappel ferme, le total échu | e-mail + SMS | en « Relance seul » |
| après 3 rappels sans paiement | « à appeler » pour le magasin ; les rappels continuent | — | — |
| payée ou créditée | il s'arrête, le note (« payé après rappel ») | — | — |

Choix de Claude, à corriger : un message **par entreprise** (toutes ses factures échues dedans), le pas étant celui de
sa facture échue la plus ancienne ; « à appeler » après 3 rappels ; pas de fin aux rappels hebdomadaires (Sam : « tous
les 7 jours ») ; 9 h – 19 h, pas le dimanche ; un envoi seul en retard de plus de 3 jours ne part plus, le pas suivant
prend le relais ; sans téléphone, l'e-mail seul ; sans e-mail, le SMS seul ; sans aucun des deux, « à appeler » et
« compléter la fiche ». Le magasin peut **suspendre** une entreprise ou une facture (paiement annoncé, litige) et lever
la suspension.

## Les approches

- **A — un agent au dashboard, sur le modèle de l'agent des offres (retenue).** Un module `panel/src/rappels_agent.php`
  calqué sur `offres_agent.php` : mode par magasin, fil par entreprise, planification à l'horloge de la boîte
  (`bin/boite_cron.sh`, 10 min), e-mails par la boîte du magasin (`bmEnvoyer`), SMS par `shared/src/sms.php`. Les
  factures se lisent dans TF Buddy par les fonctions de Factures (`facImpayees`, `facImpayesResume`).
- **B — la relance de TF Buddy (`/client/{c}/invoices/reminders/soft|hard`).** Écartée pour l'automatique : cette
  écriture exige le compte TF Buddy du magasin, qui n'existe que dans le navigateur ; l'horloge du serveur ne l'a pas, et
  la règle du 04/12/2026 interdit d'écrire avec le compte du cockpit à sa place. Elle reste le bouton « relancer… » à la main.
- **C — tout dans Troop.** Écartée : Troop lit le cockpit sans y écrire (`TR_COCKPIT_INTERDITS` ferme `relance`,
  `envoyer`), et n'a ni la boîte ni le compte d'un magasin.

Conséquence de A, à savoir : un rappel de l'agent **n'apparaît pas dans TF Buddy** ; son fil est au dashboard. Et sans
boîte mail reliée, l'agent ne fait rien (la bande le dit), comme pour les offres.

## La conception

**Tables** (`panel_`, rangées par magasin, créées au premier appel) : `panel_rappel_agent` (mode, allumage) et
`panel_rappel_suivi` (un pas par clé : magasin, entreprise, pas `doux|rappel|ferme-N|appeler`, canal, état
`prevu|a_valider|envoye|echec|annule`, factures visées, destinataire, objet, texte, dates) ; `panel_rappel_pause`
(magasin, entreprise ou facture, raison).

**Paramètres du réseau** : `{doux: 7, rappel: 14, puis: 7}`. Choix de Claude : ils se règlent dans le back office de
Troop, sur la page du poste Directeur financier (réglage de Troop, donc propre au client du futur socle), et le
dashboard les lit de serveur à serveur (`trooper/public/trooper/api/boutique.php`, comme `equipe`), gardés 15 minutes ;
Troop muet : 7 · 14 · 7. Bornes : 1 à 60 jours, `rappel` > `doux`.

**Serveur** (`panel/src/rappels_agent.php`) : planifier (par entreprise aux factures échues), envoyer les dus en
« Relance seul », préparer en « Prépare », arrêter ce qui est payé, compter « payé après rappel » (une facture
rappelée qui disparaît des impayés). Allumé par défaut en « Prépare » pour un magasin qui n'a jamais choisi et dont la
boîte est reliée (comme `oaAllumerParDefaut`). Routes derrière le verrou de la boîte :
`GET /dashboard/boite/rappels-suivi?shop=`, `…/fil?shop=&client=`, `POST …` (mode ; envoyer, modifier le texte,
écarter, suspendre, lever). Lecture du réseau, siège seulement : `GET /reseau/rappels-paiement`.

**Textes** : trois gabarits en français (doux, rappel, ferme) avec le nom du magasin, les factures (n°, date, échéance,
montant), le total échu, l'IBAN et la communication de la fiche du magasin (`dmMagasinDe`) ; « si vous avez déjà payé,
ne tenez pas compte de ce message ». SMS : 306 caractères au plus. En « Prépare », le magasin peut modifier avant d'envoyer.

**Écran** (`public/dashboard/factures.js`, Émises › Impayés des entreprises ; maquette) : la bande du poste, la colonne
Suivi, le fil et « Envoyer / Modifier / Écarter / Suspendre » dans les factures d'une entreprise, la fenêtre Réglages.
Pas de badge, la couleur du texte seule. Le rail de Factures ne change pas.

**Le rapport au magasin** (Assistant IA › Directeur financier) : il entre dans `AGT_RAPPORTS` ; lignes : factures
échues (n, €), rappels à valider, rappels envoyés sur 7 jours, à appeler, payé après rappel sur 30 jours (n, €) ; ses
« à faire » en tête (valider les rappels, appeler). Sa fonction affichée devient « Ventes, marges, coûts, impayés » ;
une question toute prête : « Où en sont mes impayés ? ».

**Le rapport au PDG** (Troop) : la fiche du poste (`trooper/src/formation_postes.php`) reçoit « Suivre les rappels de
paiement des magasins → cockpit_lire (/reseau/rappels-paiement) », un point de contrôle (aucune facture échue de plus
de 7 jours sans rappel) et une section de son rapport de la semaine : par magasin, l'échu, les rappels partis, ce qui
attend le magasin, ce qui a été payé après rappel.

**Tests** : `php panel/bin/tests_rappels_agent.php` (le calendrier sur une horloge posée, les trois modes, l'arrêt au
paiement, jamais deux fois le même pas, les pauses, les bornes des paramètres, Troop muet), les tests de Troop pour la
fiche, les gestes au banc avec captures `code-*.png`.

## Laissé au plan

Le détail des colonnes, la formulation des trois gabarits, la place exacte du réglage dans la page du poste de Troop,
la reprise des factures déjà échues à l'allumage (proposé : elles entrent au pas que leur retard indique, sans rattraper
les pas d'avant).
