# Le Spécialiste vente en commercial : ses propositions, ses règles, les jauges du mois (maquette)

**Statut : maquette, rien n'est codé (05/12/2026).** Les demandes de Sam, le même jour :

- « Spécialiste vente doit aussi développer : demande s'il doit envoyer un mailing ? un mailing SMS relié au bon de
  commande en ligne… vraiment faire le travail d'un commercial ; ensuite mettre dans les paramètres de chaque dashboard
  franchisé l'état des jetons disponibles (500), leurs SMS (300, exemple) et les mails envoyés ce mois avec jauge. »
- « Rajouter au commercial tout ce qui est en fonction avec le développement des bureaux, la livraison au bureau via le
  webshop, le renvoi et rappel des SMS aux clients. »
- « Création de voucher pour un certain bureau, création de voucher + envoi SMS aux clients qui sont dans la fidélité
  Découverte (voir les différents niveaux dans Fidélité) ; ce sont des règles réseau que le franchisé décide oui ou non,
  toggle on ou off (faire une maquette screenshot pour voir comment organiser et ensuite on valide). »

- « Dans les paramètres il faut ce qu'il autorise ou pas à faire aux agents, et mettre un petit signe argent si c'est lié
  à un budget (SMS, tokens…). »

| | Avant | Après (maquette) |
|---|---|---|
| L'agent, au clic | ![avant](avant-1-agent.png) | ![après](apres-1-agent.png) |
| Ses règles | (la page n'existe pas) | ![après](apres-2-regles.png) |
| Paramètres | ![avant](avant-3-parametres.png) | ![après](apres-3-parametres.png) |

Régénérer : `node panel/docs/maquettes/commercial-regles/capturer.cjs <dossier des réponses du banc des rapports>` — le
vrai dashboard (site assemblé), la maquette posée dedans.

## Comment c'est organisé

1. **Au clic sur le Spécialiste vente** : entre ses « à faire » et son rapport, « Ce qu'il propose · rien ne part sans
   votre oui ». Une proposition : à qui, combien d'envois, ce qu'il reste au forfait ; ouverte, elle montre le message
   et le bon, avec « Oui, envoyer », « Modifier », « Non ».
2. **La page « Règles du Spécialiste vente »** (depuis l'agent et depuis les Paramètres) : le réseau écrit chaque règle
   (le message, le bon, le rythme, et si elle part seule ou demande d'abord) ; le franchisé a un interrupteur par règle.
   Trois groupes : bureaux et livraison au bureau ; clients de la carte de fidélité ; offres et mailing.
3. **Les Paramètres** : en tête, « Ce mois-ci » — jetons de l'assistant, SMS, e-mails, chacun avec sa jauge ; puis
   « Ce que vous autorisez aux agents », un interrupteur par permission (répondre aux questions, écrire des messages,
   envoyer des SMS, envoyer des e-mails, créer des bons, envoyer sans demander) ; et une entrée « Règles du Spécialiste
   vente » dans Automatisations.
4. **Le signe €** (du texte doré, pas une pastille) : sur tout ce qui compte dans un forfait du mois — les jetons et les
   SMS dans les Paramètres, les règles qui envoient un SMS dans la page des règles.

## Ce qui est réel dans les captures, ce qui est un exemple

Réel (Corbais, 05/12/2026) : 449 clients Découverte et 218 Occasionnel, 717 entreprises dont 50 actives, 1 demande de
bureau reçue le 04/12, 6 offres en cours, et tout le rapport de l'agent.

**Exemples** : les jauges (180 sur 500, 112 sur 300, 61 sur 1 000), « 5 allumées sur 9 », le texte du SMS, les bons
(« −50 % sur une tarte » est l'exemple donné le 28/11 pour le SMS du webshop), les règles elles-mêmes et leur rythme.

## Ce qui existe déjà et servira

- L'envoi d'un SMS (`shared/src/sms.php`, `smsPartir`) et d'un e-mail depuis la boîte du magasin (`bmEnvoyer`).
- « L'agent prépare, le magasin valide » : le suivi des offres (`panel/src/offres_agent.php`), ses heures (9 h–19 h,
  jamais le dimanche), son horloge (`boite_cron.sh`).
- Le rappel la veille du retrait (`panel/src/automatisations.php`), déjà un interrupteur dans les Paramètres.
- Les niveaux de fidélité (`marketing/src/fidelite_profils.php` : Découverte, Occasionnel, Régulier, Hebdo, Fidèle, Fanbase).
- Les bons : une promotion « avec bon » du module Promotions (`promos_bons.php`), comme le bon du formulaire Bureaux.
- L'adresse du webshop du magasin (`qrmLienWebshop`).
- La maquette du 28/11 « annoncer le webshop par SMS » (`../sms-webshop/`) : lien court personnel, page STOP, suivi.

## Ce qui manque, à construire

- **Aucun compteur** : ni SMS ni e-mails par magasin et par mois, ni forfait, ni prix. Les SMS partent de quatre endroits
  sans journal commun ; les e-mails écrits à la main ne sont comptés nulle part.
- **Les jetons** : seules les questions posées à l'assistant sont comptées par magasin (`panel_aia_question`) ; les
  messages écrits par la boîte ou par le suivi des offres ne le sont pas. Il n'y a pas de forfait.
- **Les règles du réseau** : pas de table, pas d'écran au siège pour les écrire.
- **L'accord des clients** : TF Buddy n'a pas de case « accepte les SMS ». Un SMS publicitaire n'est admis qu'à un
  client qui a déjà acheté, pour des produits semblables, avec un lien STOP gratuit dans chaque SMS et une liste des STOP.
- **Le « bon de commande en ligne »** : aujourd'hui un PDF imprimé avec un QR vers le webshop. Le lien qu'un message
  peut porter est celui du webshop du magasin ; `?voucher=` n'y fait rien, un bon se retrouve dans « Mes bons ».
- **Beaucoup de clients créés en caisse n'ont ni e-mail ni numéro normalisé** (mesuré à Halle le 28/11).

## À décider avant de coder

1. Un jeton, c'est quoi : une question posée à l'assistant, un message écrit par un agent, les deux ?
2. Les forfaits (500 jetons, 300 SMS, e-mails) : les mêmes pour tous les magasins, ou réglés par magasin au siège ? Que
   se passe-t-il à zéro : les envois s'arrêtent, ou un paquet de plus se commande ?
3. Quelles règles partent seules, lesquelles demandent d'abord ? La maquette propose : ce qui répond à un geste du client
   part seul (bienvenue, rappel), ce qui est publicitaire demande d'abord.
4. Les bons : lesquels le réseau fixe-t-il (bienvenue du bureau, Découverte, mailing du mois) ?
5. Une permission éteinte dans les Paramètres éteint-elle les règles qui en dépendent (SMS éteints : toutes les règles
   à SMS grisées) ? La maquette le suppose. Les bons comptent-ils aussi comme un budget (signe €) ?
6. Par quoi commencer. Proposition : les compteurs et les jauges, puis les règles « bureaux », puis Découverte.
