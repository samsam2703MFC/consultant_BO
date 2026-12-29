# CLAUDE.md — panel/ (domaine Dashboard / day panel franchisé · tables `panel_`)

Lire d'abord le `CLAUDE.md` de la racine (règles des quatre domaines, clés, migrations), puis `src/LISEZMOI.md`.

- **Périmètre** : ce que voit et fait un magasin au quotidien — le dashboard magasin (`/dashboard`), l'assistant IA et
  ses agents (les douze de Troop), la boîte mail et les automatisations, la trésorerie et les frais, la revue du soir, la note du jour,
  la tablette des vendeuses (`/tablette`, identité des tablettes installées : ne pas renommer), la production du
  magasin (`/production`), le résultat au téléphone, l'app employés (`/employee`), les primes et les grands prix. Le
  pointage (l'app, `/borne`, la caisse) est retiré le 19/11/2026 ; ses tables `panel_mot_pointage` et `_borne` restent.
- **Tables** : `panel_*` (`panel_aia_*` pour l'assistant, `panel_mot_*` pour l'app employés et les primes,
  `panel_boite_*` pour la boîte mail, `panel_equipe_*` pour Mon équipe : la matrice A B C D, les roulements, les options du magasin, les tâches posées dans les temps morts, les absences (`panel_equipe_absence`), les conditions d'horaire (`panel_equipe_souhait`) ; `panel_tournee*` : les tournées de la page Commandes jusqu'au 03/12/2026, restées en base, ni lues ni écrites).
- **Code** : `src/` (les anciens `panel/src/*` et les modules propres au dashboard), `panel/apps/employee/` (l'app
  employés, dépendances commises dans `vendor/`), écrans `public/`. L'index de l'API du dashboard :
  `panel/public/dashboard/api-index.json`, régénéré par `python3 panel/tools/dashboard-api-index.py` après chaque route.
- **Accès** : une session de magasin n'ouvre que les préfixes de `ACCES_FRANCHISE` (`shared/src/acces.php`) et son
  propre magasin. Depuis le 18/12/2026, elle s'ouvre par `/connexion/` (téléphone, PIN, code SMS, 24 h :
  `shared/src/acces_magasin.php`) ; `public/dashboard/acces-magasin.js` (+ `.css`) envoie la minute d'usage
  (`/dashboard/presence`, onglet visible et geste dans les 2 minutes) et montre au siège la barre « Vue consultant ». Les autres portails : par leur API (`mar_api_url`, `erp_jeton_service` d'`erp_cles`).
- **Crons** : `panel/bin/boite_cron.sh` (10 min), `panel/bin/historique_moisson.php`.
- **Mon équipe** (`src/equipe.php`, `public/dashboard/equipe.js`, 23/11/2026) — **le but premier : aider le franchisé à
  faire ses horaires.** Sam : « le plus important est que ça aide le franchisé à faire ses horaires ». Chaque ajout s'y
  mesure : le planogramme, les linéaires (qui est là, quand ; le comptoir ; les secteurs), les temps morts et le budget
  d'heures (17 %, orange, rouge au-dessus de 20 %, noir au-dessus de 22 %) servent à construire et corriger le planning,
  pas à le commenter. Ce qui n'aide pas à faire les horaires passe après. La fiche d'une personne (`src/equipe_fiche.php`, 24/11/2026) :
  identité, contrat et taux modifiables, évaluations par service, ventes des 12 semaines, compétences, primes. Les modules ajoutés (assistant, tâches des creux, matrice et shift maker, recopie) sont des options, éteintes par défaut (Mon équipe › Options).
  **Le chiffre de l'assistant** (`src/equipe_chiffre.php`, 29/11/2026) : dans l'assistant de la semaine, le CA d'un jour à venir est le même jour N-1
  (364 jours plus tôt) × le coefficient des 8 dernières semaines (« N-1 +6 % »), d'où la fourchette de budget (cible → palier rouge) ; l'étape 1 le montre en
  tableau, sans badge (variante A) ; les grosses commandes N-1 (250 € et plus) pour info ; les propositions coupent d'abord dans les temps morts. Sans N-1, le budget du mois.
  **L'horaire proposé** (option `proposition`, 29/12/2026, Sam : « en fonction du CA, du jour… ça nous pond un horaire », « Coder la
  maquette » ; `docs/maquettes/proposition-horaire`, conception `docs/superpowers/specs/2026-12-29-proposition-horaire-design.md`) :
  `src/equipe_horaire.php` (préfixe `eqh`), un calcul, sans modèle d'IA : mêmes données, même horaire.
  - Les conditions de chacun sont dans l'onglet « Horaire » de sa fiche (jours, heures, week-ends, avec qui, seul·e au
    comptoir, ouvrir, fermer), chiffrées dans `panel_equipe_souhait`, préremplies par les disponibilités de l'app ; lues par le
    magasin ou le siège seulement, jamais au journal ni au modèle d'IA. Seul·e au comptoir : seulement si la fiche le dit.
  - Les créneaux : le comptoir de l'ouverture à la fermeture, la production d'habitude (les semaines passées), des renforts dans
    le budget du jour. « Jamais » ne se force pas : un créneau que personne ne peut tenir reste vide et dit pourquoi ; « à éviter »
    se prend en dernier et se dit.
  - L'assistant de la semaine : la première carte, puis « L'horaire proposé » (un absent : l'horaire se refait ; « Choisir
    quelqu'un »). Rien dans TF Buddy avant la dernière étape. `GET /dashboard/equipe/semaine/proposer`,
    `GET|POST /dashboard/equipe/personne/horaire`.
  - Le **Spécialiste R.H.** de l'Assistant IA : « Propose-moi l'horaire… » (`horaire` à la FIN d'`amSchema`) ; `eqhAssistant` refait
    le même calcul et écrit la réponse à la place du modèle ; la réponse gardée ne nomme personne ; « Ouvrir l'horaire proposé »
    ouvre l'étape 2 (`DashEquipe.proposer`).
  - L'écran ne dit jamais qu'un horaire est légal : temps partiel, étudiants et mineurs sont à voir avec le secrétariat social.
    Un férié légal (`eqhFeries`) est signalé : « Le magasin ferme » le retire du calcul et du budget (`&fermes=`). Une autre
    fermeture exceptionnelle n'est pas connue : ses services se retirent à la main.
  - Ce qui ne se lit pas ne passe jamais pour « libre » : un jour du planning, les absences, les postes ou les conditions
    muets, rien ne se propose (`error`) ; une fiche illisible, la personne n'est pas placée et c'est dit. Une absence compte par
    sa période (`eqhAbsences`), même posée avant la semaine planifiée (annuler
    une partie d'une absence ne change pas sa période : l'écourter à l'annulation effacerait un congé pas encore planifié) ; les week-ends du mois, avant et après. Sans session du magasin, l'écran dit de se connecter.
  - Étapes 2 à 4 : chaque service compte dans la section de son créneau (`asSection`, `asComptoir`), pas dans les postes de la
    personne ; une proposition du chiffre respecte seul·e, ouvrir, fermer et les heures minimum ; « à revoir » dit qui reste seul·e.
    Un absent non payé déjà au planning n'y compte plus ; ses services restent dans TF Buddy, l'étape 4 dit de les retirer.
  - Tests : `php panel/bin/tests_equipe_horaire.php` (il lance `epreuve_equipe_horaire.cjs`, l'écran sans navigateur) ; gestes : `node docs/maquettes/proposition-horaire/capturer-code.cjs`.
  **Les horaires coupés** (option `coupes`, 29/11/2026, « libre pour les franchisés ») : chaque magasin l'allume et règle ses seuils ; l'assistant peut couper un service en deux sur un creux habituel.
  **Deux lignes dans la fenêtre d'un service** (09/12/2026, Sam : « je peux mettre 2 lignes dans l'éditeur, il compte alors comme 2 blocs » ; maquette
  `docs/maquettes/editeur-deux-lignes` validée : « 1 oui 2 oui ») : sans option, la fenêtre porte tous les services de la personne ce jour-là en lignes ; tirer dans un
  espace libre en ajoute une (trois au plus, un quart d'heure entre deux), « retirer » sous chacune. Avec deux lignes ou plus la couleur juge le total du jour. Rien au
  serveur : chaque ligne est un service, écrit par la route d'un service, dans l'ordre d'`edOps` ; un refus au milieu relit et dit ce qui est enregistré. Gestes au
  banc : `node docs/maquettes/editeur-deux-lignes/capturer-code.cjs`.
  **Les absences** (`src/equipe_absences.php`, 27/11/2026, module principal) : sous contrat de travail, une absence payée (maladie, congé payé,
  circonstance) **garde son service au panel** (son coût reste partout, Résultat compris) et sort de la présence ; le remplaçant aux mêmes heures
  est un vrai service (son coût s'ajoute) ou un extérieur connu du cockpit ; seule l'absence non payée retire le service du panel.
  Une maladie suit le salaire garanti (30 jours, puis la mutuelle ; employé·e ou ouvrier·ère : `panel_equipe_statut`, dans la fiche),
  compté depuis le début de l'incapacité : un certificat qui commence au plus le lendemain de la fin du précédent en est la suite
  (`eqaDebutChaine`, 05/12/2026) ; la rechute de 2 à 14 jours après : « Même maladie que du … au … ? » Oui / Non, réponse obligatoire
  (422 sans elle), gardée dans `meme_maladie` ; « Oui » continue le compte (`eqaRang`, `eqaRechute`, décision 05 du 05/12/2026). L'assistant de la semaine pose les
  absences payées (le motif se choisit à l'étape 2) ; « Retirer de l'horaire de la semaine » ne retire que les services à venir
  (`eqpAVenir`, heure de Bruxelles) ;
  l'app employés montre l'absence à la place du service ; l'Opérationnel, les primes et le consultant (l'équipe de la
  visite, les ventes par heure) ne la comptent pas comme du travail
  (son coût reste au coût du planning). Pas de solde des congés (Sam, 27/11/2026 : « non »).
- **Commandes** (`src/commandes_tournees.php`, `public/dashboard/commandes.js`, 24/11/2026) : les commandes du jour
  (webshop, comptoir, bureau) liées aux tournées et aux bureaux à livrer ; deux vues, Liste et Tournées, sur un
  interrupteur à l'Abricot de la marque (Sam : « A et B on toggle (apricot) »), au jour, à la semaine et au mois
  (« faire une vue semaine et mois (en plus) »). Les commandes se lisent au panel, jamais
  gardées. **Les tournées sont celles de TF Buddy** (03/12/2026, Sam : « lire TF Buddy ») : lues le jour regardé avec leurs
  affectations (`livTourneesPourCommandes`, `src/livraison.php`) ; placer une commande l'affecte dans TF Buddy
  (`delivery-assignments`) ; « Gérer les tournées » mène à Livraison › Tournées. Plus de tournée au cockpit.
  **Le webshop payé en ligne** (05/12/2026, audit complet, 04 A) : son ticket ne dit pas la remise ; « Payée en ligne »,
  elle suit son état, et compte remise le jour du retrait fini (`cmdEtatPayeeEnLigne`, `src/commandes_etat.php`).
- **Clients** (`src/clients_panel.php`, `public/dashboard/clients.js`, 25/11/2026) : le module « Klienci » du panel TF
  Buddy (Vendre › Clients : Particuliers, Entreprises B2B, Analyse B2B ; l'onglet Bureaux est passé dans Livraison ›
  Bureaux le 03/12/2026, même code : `DashClients.racine(…, {mode: 'bureaux'})`), lu et écrit dans TF Buddy par trois
  comptes (Sam : « all should work either with admin, consultant or shop token ») : celui du magasin, connecté depuis le
  dashboard (`src/tfb_magasin.php`, `tfb-magasin.js` : téléphone, PIN, SMS ; la session reste dans le navigateur, en-tête
  `X-TFB-Jeton`), le consultant, l'admin. Les routes `/panel/shops/{s}/…` n'ouvrent qu'au compte du magasin ; sans lui, le
  module se rabat sur `/shops/{s}/clients…` et le relevé des tickets pro. Commandes lit aussi ses livraisons avec lui.
  **Les impayés d'une entreprise** (03/12/2026, audit des doublons, 8 ; `docs/maquettes/impayes-une-lecture`) : la fiche
  les lit et les compte comme Factures (`facImpayees`, `facImpayesResume` : l'échu en bordeaux, l'à échoir à part ; le
  crédit utilisé est ce total) ; « Relancer… » ouvre la relance de Factures, « Ouvrir dans Factures » les impayés du client
  dans Factures › Émises. `/clients/{id}/invoices` n'est plus lu.
  Les offres restent la page Offres. **Le compte en ligne** (28/11/2026) : la colonne et le filtre des particuliers
  (`compte=en_ligne|sans_compte`) et la fiche lisent `last_login_at` de TF Buddy (rempli seulement si le client a un mot de passe).
  La jauge « Compte en ligne » (la part des particuliers qui en ont un) est dans le résumé. **La fidélité** (28/11/2026,
  Sam : « rajouter un indicateur de fidélité du client, rien si pas de fidélité ; au clic, dans le tiroir, le spider ») : la
  colonne Fidélité des particuliers (le profil de Fidélité › Profils clients, Découverte … Fanbase, et le dernier passage ;
  vide pour un client que la caisse n'a pas reconnu sur 90 jours) et, en bas de la fiche, ses chiffres, la frise de ses
  passages (90 jours, un trait par jour, le plus long creux ; maquette A choisie, `docs/maquettes/clients-fidelite-fiche` ;
  un clic sur la frise ouvre dessous le ticket du passage le plus proche, ‹ › d'un passage à l'autre, maquette 2 choisie :
  `GET /fidelite/ticket`, les lignes lues dans TF Buddy à la demande, jamais gardées) et son radar (récurrence ou type d'achat) face à la moyenne, dessiné par le radar de la page Fidélité
  (`window.DashFidelite`). La fiche d'un particulier est serrée (remise et paiement différé sous le nom) pour que le radar
  tienne sur un écran 1080p. Une lecture par magasin : `GET /fidelite/profils/clients` (`marketing/src/fidelite_profils.php`). **Nettoyer la base**
  (`src/clients_nettoyage.php`, 28/11/2026) : les noms en MAJUSCULES ou en minuscules passent en Nom Propre dans TF Buddy, après un aperçu
  avant → après, par lots de 25, annulable (table `panel_clients_nettoyage`, 90 jours). Les noms incomplets (« ... » de la caisse) se
  signalent (filtre `filtre=incomplet`), **ne s'effacent jamais d'ici** (Sam : « aucune, juste les signaler »).
  **Bureaux en développement** (`src/bureaux_dev.php`, 26/11/2026) : une nouvelle personne et son futur bureau, saisis au
  dashboard ou par le questionnaire public du magasin (`public/bureau/`, un par magasin, lien et QR dans Livraison ›
  Bureaux) ; la personne, la société (si TVA) et le bon de bienvenue se créent tout de suite, le bureau à la validation
  (compte du magasin). Tables `panel_bureau_questionnaire`, `panel_bureau_dev`. Le formulaire public en six étapes
  (`public/bureau/`, 26/11/2026) crée aussi le compte webshop, sans jamais recevoir de mot de passe ; le générateur de liens
  par magasin (`…/bureau/?m={shop}`, QR) est dans Livraison › Bureaux (l'onglet Bureaux de Clients jusqu'au 03/12/2026).
  **La société à la validation** (05/12/2026, décision 20 de l'audit complet) : une demande sans société la crée avec le
  compte du magasin seul, par les routes B2B du panel (`bdvSocieteMagasin` : `b2b/clients/vat-lookup`, puis `b2b/clients`
  avec la seule TVA ; sans réponse, 504 et rien n'est rejoué) ; le questionnaire public garde `bdvSociete` et le cockpit.
  Tests : `php panel/bin/tests_bureaux_dev.php`.
  **Les demandes hors zone** (27/11/2026) : « Ma zone n'est pas dans la liste » des deux pages Livraison au bureau (landing
  atelierby.be, landing du webshop) part dans TF Buddy (`delivery-interest`) ; une copie reste dans `panel_bureau_dev`
  (source `hors_zone`, route publique `POST /bureau-hors-zone`), au magasin le plus proche choisi par le visiteur. La base
  des zones est celle des tournées que le webshop publie (`/webshop/shops/{n}/delivery-zones`), montrées dans « Ce que voient vos clients ».
  **Créer une tournée** (03/12/2026, maquette `docs/maquettes/bureau-creer-tournee` validée) : sous « Livré par » de l'étape
  Sites de l'assistant « Ajouter un bureau », un assistant en quatre étapes crée la tournée **dans TF Buddy** (tous ses réglages :
  `delivery-routes/save`, les horaires et fermetures du `delivery-hub`, l'aperçu `preview`), puis la choisit. Le même
  assistant, ouvert seul, est « Nouvelle tournée » de Livraison › Tournées (`DashClients.nouvelleTournee`).
  Sur chaque demande : « Créer le bureau » (l'assistant « Ajouter un bureau » pré-rempli, « Ajouter la société » à l'étape 1 ;
  le bureau créé, `…/reprendre` passe la demande `reprise`) et la poubelle (`…/effacer` : la copie seule, l'original reste dans
  TF Buddy). Le bouton « Nouveau bureau en développement » est retiré (27/11/2026). **Un seul endroit** (03/12/2026, audit
  des doublons, doublon 2 ; `docs/maquettes/hors-zone-un-endroit`) : la liste est celle de TF Buddy
  (`webshop-delivery-interests`, compte du magasin seul, et le bon), la copie réunie à son original (même e-mail et code
  postal, `bdvHorsZoneFusion`, `GET /dashboard/bureaux-dev/hors-zone`) ; le statut de TF Buddy se change sur la ligne
  (`…/hors-zone/statut`) ; « Créer le bureau » clôture l'original ; la poubelle n'efface qu'une copie sans original.
  L'onglet Demandes de livraison de la Boutique en ligne est retiré.
  **Les SMS des formulaires** (`src/sms_formulaires.php`, 28/11/2026) : une inscription ou une demande hors zone envoie un
  SMS au GSM du franchisé (Paramètres › Alertes SMS) et au siège : les destinataires de « SMS au bureau » du cockpit, jamais
  montrés ni réglés au dashboard (accès ouvert).
  **Le banc** (05/12/2026, décision 19 de l'audit complet) : le TF Buddy simulé (`docs/maquettes/clients-panel/banc/clients_sim.php`,
  `offres_sim.php`) garde toutes les écritures des clients et des offres (créés numérotés dès 3000, profil, client d'une
  offre relu depuis `id_client`) ; son journal `banc-offres-ecrit.json` est une liste. Tests : `php panel/bin/tests_clients.php`.
- **Livraison** (`src/livraison.php`, `public/dashboard/livraison.js`, 03/12/2026, maquette `docs/maquettes/rail-livraison`
  validée : « ok valide, 1 oui, 2 lire TF Buddy, code-le ») : un groupe du rail sous La journée, les quatre onglets de la page
  Tournées du panel TF Buddy — **Tournées** (le jour de livraison, chaque tournée, ses horaires, l'itinéraire du jour par
  `preview`, la feuille de route imprimée, « Modifier », les fermetures, « Nouvelle tournée »), **Sites de livraison** (la
  tournée d'un site se change d'un menu : `wizard` avec `move_from_route_id`), **Bureaux** (le site de chaque bureau ; la
  fiche, « Ajouter un bureau » et les bureaux en développement sont ceux de Clients, monté dans la page), **Clients des
  bureaux** (chaque personne : bureaux, département, livrée au bureau, B2B, bloquée). Tout est lu et écrit dans TF Buddy
  (`delivery-routes?date=`, `delivery-hub`, leurs écritures), rien n'est gardé ; les champs des lignes sont ceux du panel
  TF Buddy (dépôt ThaiZu/tfb-panel). Le rail compte ce qui est à corriger (un site sans tournée active, un bureau sans
  site). Sobre : pas de badge, la couleur du texte dit l'état. **Les créations sont des assistants en tiroir** (03/12/2026,
  maquette `docs/maquettes/livraison-assistants` validée : « 1 cacher les inactives, 2 dernier arrêt ») : à droite, ils
  glissent vers la gauche. « Nouveau site » en trois étapes (le site, la tournée et le bureau, le récapitulatif) : seules
  les tournées actives sont proposées, et le site en devient le dernier arrêt, en un seul `wizard` (un arrêt sans `id` est
  un site créé ; sans tournée, `delivery-sites/save`). « Nouvelle tournée » et « Créer une tournée » (depuis un bureau ou
  un site) : un tiroir, par-dessus le premier s'il y en a un. Banc : `docs/maquettes/clients-panel/banc/livraison_sim.php`
  (TF Buddy simulé, avec ses écritures) ; captures `docs/maquettes/rail-livraison/code-*.png`. Tests : `php panel/bin/tests_livraison.php`.
- **Le transfert de TF Buddy, étape 1** (03/12/2026, maquette `docs/maquettes/rail-transfert-tfb` validée : « B, reprendre,
  3 ok 4 ok ») : le plan reprend, module par module, les écrans du panel TF Buddy qui manquent au dashboard (une maquette,
  une validation, puis le code, chaque fois ; l'ordre et le plan entrée par entrée : le `LISEZMOI.md` de la maquette).
  L'étape 1 réorganise ce qui existe : les **groupes du rail se replient** (ouverts : La journée et le groupe de la page
  regardée ; les autres comme le magasin les a laissés, `localStorage db.railOuv` ; fermé, un groupe montre son nombre
  d'entrées, ou en bordeaux ce qu'il cache à traiter) ; **Production** entre dans La journée (l'application `/production`
  en `?embed=1` dans un cadre hors de `#dash`, ses quatre pages en onglets, `?pf=` ; le jour revient par `postMessage`
  `pfDate`) ; le groupe **Achats** naît avec **Réclamations** (la réclamation fournisseur, qui n'existait qu'au téléphone,
  a sa page au bureau) ; « Se former » devient **Se former et aide**. Les autres entrées arrivent avec leur module, sans page
  vide. La médiathèque suit le rail (`VSECTIONS` du catalogue de formation). Captures : `docs/maquettes/rail-transfert-tfb/code-*.png`.
- **Achats** (`src/achats.php`, `public/dashboard/achats.js`, 03/12/2026, module 1 du transfert, maquette
  `docs/maquettes/achats` validée : « 1 oui 2 oui 3 oui 4 oui, code-le ») : le menu « Matières premières » du panel TF
  Buddy en trois entrées du groupe Achats — **Matières** (Matières · Tarifs · Fournisseurs), **Commandes fournisseurs**
  (En cours, avec la réception et la livraison libre · Nouvelle commande, sur une page · Reçues · Demandes d'achat, avec
  « Clôturer celles de plus d'un mois ») et **Stock et inventaires** (Stock, filtre « à corriger » · Inventaire, saisir
  ou scanner · Historique) — et l'onglet **Hors produit** de Réclamations. Tout est lu et écrit dans TF Buddy, jamais en
  SQL, rien n'est gardé ; une écriture exige le compte du magasin (son employé signe la commande, l'inventaire). `erase`
  (supprimer le stock) reste hors du dashboard. Au téléphone : Réclamations et Inventaire seulement. Banc :
  `docs/maquettes/clients-panel/banc/achats_sim.php` ; captures `docs/maquettes/achats/code-*.png`. Tests :
  `php panel/bin/tests_achats.php`.
  **La frappe** (05/12/2026, décision 21 de l'audit complet) : quand `achats.js` change, lancer à la main, le banc démarré
  (`BANC_ACCES=panel`), `node panel/bin/frappe_banc.cjs http://127.0.0.1:<port>` : cinq gestes tapés à l'écran, code 1 si
  une saisie se perd. Hors des tests du déploiement.
- **Achats › le stock théorique** (`src/stock_theorique.php`, 04/12/2026, Sam : « lance-toi, commence par le stock
  théorique », `docs/maquettes/stock-theorique`) : le stock de TF Buddy ne baisse pas avec les ventes (dernier inventaire
  + livraisons réceptionnées) ; théorique = stock − ventes depuis l'inventaire × recette − produits jetés × recette, et
  reste à une date = théorique + commandes à venir − ventes prévues (moyenne des quatre derniers mêmes jours ouverts).
  Tout est lu par l'API de TF Buddy (stock, inventaires, produits, `recipes/{id}/cost` en quantité brute, pertes,
  commandes NEW/IN_TRANSIT) et par les tickets gardés (`svProduitsJour`) ; seules les recettes lues sont gardées un jour
  (`stkRec:{magasin}`) ; rien n'est écrit. États d'une matière : `manque`, `negatif`, `aVerifier` (unité de la recette),
  `nonCompte` (TF Buddy n'en tient aucun stock : pas de théorique, on le dit), `ok`. Une commande attendue aujourd'hui ou
  avant et pas réceptionnée est **à réceptionner** : `GET /dashboard/achats/stock-theorique?shop=[&jusque=][&q=]`, l'outil
  `stock_theorique` de l'assistant du magasin (ajouté à la FIN de `amOutils`, écrans `stock` et `cmdfour`), et l'à-faire
  de l'acheteur (`stkAFaire`, en tête, que Troop réponde ou non). La route des pertes renvoie la fiche du magasin : on
  n'en prend que les pièces. Pas d'écran propre pour l'instant. Tests : `php panel/bin/tests_stock_theorique.php`.
- **Achats › l'acheteur, la suite** (04/12/2026, Sam : « fais toutes les fonctions ensuite push on line »,
  `docs/maquettes/appels-offres`). Trois outils de plus dans `src/stock_theorique.php` et `src/appels_offres.php`, tous
  ajoutés à la FIN de `amOutils` : `a_commander` (ce qu'il faut commander par fournisseur jusqu'à dimanche : stock
  théorique + déjà commandé − ventes prévues **remises à l'échelle de ce qui reste à faire pour l'objectif de la semaine**,
  `amBudget` ; facteur borné à `STK_OBJECTIF_MAX`, l'objectif illisible : on le dit et on reste aux ventes habituelles),
  `ecarts_inventaire` (les deux derniers inventaires complets de la même source, par `invEcart` de
  `consultant/src/inventaires.php`), `prix_matiere` (prix de la matière, tarifs des fournisseurs **libres** du magasin,
  repère du catalogue public de bruyerre.be : prix d'article hors TVA, pas un prix négocié, matériel écarté, gardé un
  jour dans `apoBru:*` ; `GET /dashboard/achats/prix?shop=&q=`) et `appel_offres` (lister, préparer un brouillon —
  **le modèle n'envoie jamais**). **Appels d'offres** : onglet d'Achats › Matières (`?vue=matieres&ao=appels`, écran
  `appels` de l'assistant), table **`panel_appel_offre`** (créée au premier appel, `apoTables`), matières **libres
  seulement** (celles de la centrale sont écartées, et dites), un e-mail par fournisseur depuis la boîte du magasin
  (`bmEnvoyer`), jamais deux fois au même, les réponses arrivent dans Boîte mail. `GET /dashboard/achats/appels-offres`,
  `POST /dashboard/achats/appel-offres` (`action` : preparer, enregistrer, envoyer, clore, supprimer). Au banc :
  `docs/maquettes/clients-panel/banc/appels_sim.php` (aucun e-mail ne part). Tests : `php panel/bin/tests_appels_offres.php`
  et `php panel/bin/tests_stock_theorique.php`.
- **Caisse** (`src/caisse.php`, `public/dashboard/caisse.js`, 03/12/2026, module 2 du transfert, maquette
  `docs/maquettes/caisse` validée : « ok fait tout ») : une entrée de Les chiffres, après Année, avec trois onglets repris
  du panel TF Buddy — **Tickets** (les tickets d'un jour, le détail, le reçu ou la facture PDF, la remarque, rattacher un
  client et « facture requise », Corriger), **Corrections** (rendre une partie d'un ticket, en espèces, carte ou webshop,
  avec un motif ; la liste du mois, le PDF, l'annulation avec un motif) et **Contrôle** (les paires de tickets semblables,
  ouvert sur « Paiement différent » ; « Analyser » à la main ; À vérifier, Fausse alerte, Vérifiée, Confirmer). Tout est
  lu et écrit dans TF Buddy, jamais en SQL, rien n'est gardé ; une écriture exige le compte du magasin. Un ticket facturé,
  à facturer ou différé ne se corrige pas ici. Le rail compte en bordeaux les paires à vérifier (30 jours). Pas au
  téléphone. Banc : `docs/maquettes/clients-panel/banc/caisse_sim.php` ; captures `docs/maquettes/caisse/code-*.png`.
  Tests : `php panel/bin/tests_caisse.php`.
- **Factures** (`src/factures.php`, `public/dashboard/factures.js`, 03/12/2026, module 3 du transfert, « fais tout » ;
  `docs/maquettes/factures`) : une entrée de Les chiffres, après Caisse, avec cinq onglets repris du menu Finances du panel
  TF Buddy — **À facturer** (les clients aux tickets « facture requise », les tickets cochés, la date ; un ticket d'un
  autre mois demande une confirmation ; une demande du webshop se facture seule), **Émises** (un mois ou une année ; le
  détail, le PDF FR/NL/EN, Marquer payée, l'e-mail, Peppol, la note de crédit qui ne fait que réduire, motif obligatoire,
  la relance aimable ou ferme), **Paiements différés** (le délai du client, sinon 14 jours ; la remise personnelle ; un
  bon de commande par facture), **Documents** (le récapitulatif PDF d'un mois) et **Peppol** (à envoyer, refusées avec la
  raison, envoyées). Tout est lu et écrit dans TF Buddy, jamais en SQL, rien n'est gardé ; une écriture exige le compte du
  magasin. Le rail compte en bordeaux les clients à facturer. Pas au téléphone. Banc :
  `docs/maquettes/clients-panel/banc/factures_sim.php` ; captures `docs/maquettes/factures/code-*.png`. Tests :
  `php panel/bin/tests_factures.php`. **Les impayés d'un client** (03/12/2026, audit des doublons, 8 ;
  `docs/maquettes/impayes-une-lecture`) : une seule lecture (`GET /dashboard/factures/impayees`, son `resume` : échu et à
  échoir à part), pour la relance, pour Émises ouvert sur un client depuis sa fiche (`intention.client`, « ‹ Toutes les
  factures », la relance avec l'échu coché si `relancer`) et pour la fiche Client. **Les notes de crédit reliées à leur facture** (07/12/2026, Sam : « un liseré vertical de quelle facture est liée à quelle note de crédit et ce que ça donne » ;
  maquette `docs/maquettes/factures-notes-liees`, A validée le 09/12/2026) : dans Émises (et les factures d'un client), une facture qui a des notes garde son montant
  d'origine ; dessous, une ligne par note (n°, date, ce qu'elle retire, Peppol, PDF) puis « Solde » (le montant dû, l'état du paiement), reliées par un
  liseré gris (`.fac-lie`, `ligneFacture`) ; la recherche trouve une facture par le n° de sa note. Rien au serveur : la liste portait déjà `corrections`.
  **Les factures d'une entreprise par son numéro de TVA** (18/12/2026, Sam : « get factures from id company », puis « Oui code-le » ;
  maquette `docs/maquettes/factures-par-tva`) : la recherche d'Émises reconnaît un numéro de TVA (`tvaForme` / `facTvaForme`, la même
  règle : « BE » + 10 chiffres commençant par 0 ou 1, ou un autre pays de l'Union ; pas l'ancien numéro à 9 chiffres) ; elle montre alors
  les factures de la période de ce client et, au-dessus, l'entreprise du magasin qui le porte (`GET /dashboard/factures/par-tva`, la liste
  des entreprises de `pclListe`, liste blanche `{id, nom, tva, ville}`, pas de VIES) avec « Toutes ses factures › », la vue client toutes
  années. Une lecture, aucune écriture.
- **Produits** (`src/produits_tfb.php`, `public/dashboard/produits.js`, 03/12/2026, module 4 du transfert, « fais tout » ;
  `docs/maquettes/produits`) : la page Vendre › Produits garde **Développement** (`rendProduits` ; au téléphone, Tarifs et En caisse en lecture depuis le 04/12/2026)
  et reçoit cinq onglets repris du menu Produits du panel TF Buddy (`?pr=`) — **Tarifs** (le prix de chaque produit et
  portion changé sur place, refusé au-dessus du maximum du réseau ; le coût élément par élément, le coefficient face à
  celui de la catégorie, le prix conseillé, la marge ; la liste des prix PDF FR/NL/EN), **En caisse** (vendable ou non
  aujourd'hui, ce qui manque, qui le règle), **Périodes** (les gammes du réseau, lues), **Stock** (le comptage : le
  nombre compté, confirmé, avec ce que l'écran a lu ; les mouvements et leur CSV) et **Pertes** (par catégorie et
  produit, la raison ; les deux PDF). Tout est lu et écrit dans TF Buddy, jamais en SQL, rien n'est gardé ; une écriture
  exige le compte du magasin. Pas de nombre au rail. La réponse des pertes de TF Buddy porte la fiche du magasin (mot de
  passe de la boîte mail, banque) : seuls les chiffres sortent (`pdtPertes`). Banc :
  `docs/maquettes/clients-panel/banc/produits_sim.php` ; captures `docs/maquettes/produits/code-*.png`. Tests :
  `php panel/bin/tests_produits.php`. **Un seul écrivain du prix** (03/12/2026, audit des doublons, 4 ;
  `docs/maquettes/prix-un-ecrivain`) : Tarifs et « Adapter mon prix de vente » de la fiche produit passent par
  `pxpEcrire` (`src/prix_produit.php`) — l'arrondi aux 5 centimes montré dans un aperçu avant d'enregistrer, la même
  phrase et le même message dans les deux écrans, refusé au-dessus du maximum du réseau (422), la trace `panel_prix_modif`
  et le journal, le compte TF Buddy du magasin seul et le bon (la fiche n'écrit plus avec le compte du cockpit) ; un
  prix que TF Buddy porte déjà au-dessus du maximum est en bordeaux dans Tarifs, compté et filtrable. **Un prix sous le
  coût de la recette** (05/12/2026, décision 17 de l'audit complet) : l'aperçu dit « marge négative : −X € par pièce »
  (`pxpPerte`, la recette seule, coût complet seulement) et « Confirmer ce prix » attend la case « Je vends ce produit à
  perte » ; sans `aPerte`, `pxpEcrire` répond 409. **Un comptage hors d'échelle** (décision 18, Stock) : au-delà de dix
  fois le stock lu (ou dès 100 pièces sans stock attendu), la case dit le nombre et l'écart en ocre (`compteDit`) et se
  décoche si le libellé change ; règle d'écran, le serveur ne change pas.
- **La modale produit › Fiche technique** (`src/fiche_technique_tfb.php`, `public/dashboard/dashboard.js` `ficheTechnique`,
  styles `#db-fiche .ft-*` ; 12/12/2026, Sam : « rajouter un onglet fiche technique basé sur celle de l'application
  kitchen », maquette `docs/maquettes/modale-fiche-technique` validée) : un 4e onglet après « Recette & marge ». C'est la
  fiche de l'application cuisine (TFB-Kitchen, TechnicalSheetRepository et RecipeWorkPlan), en lecture seule,
  `GET /dashboard/produits/fiche-technique?shop=&id=` (`/products/{id}/technical-sheet/raw`) ou `&sr=`
  (`/subrecipes/{id}/technical-sheet/raw`), puis la fiche de chaque sous-recette (12 au plus, de front) pour leur
  mise en œuvre.
  - **Ce qu'on voit** :
    - la photo, en https sur l'hôte de TF Buddy seulement (`pdtPhotoUrl`) ;
    - six repères de même taille (conservation, poids, stockage, emplacement, étiquette, réchauffage). Un repère vide le dit ;
    - les allergènes de la fiche et de tous les éléments, sous-recettes comprises ;
    - les préparations dans l'ordre du travail : chaque sous-recette avant ce qui l'emploie, la plus longue d'abord, puis la recette du produit. Chacune a sa recette et sa mise en œuvre. Les quantités sont données pour N pièces (− / +) ; le lot de base est ramené à ce qu'il faut ;
    - les compétences et l'emballage.
  - **Une sous-recette** s'ouvre dans l'onglet (« Fiche technique de la sous-recette › ») et se referme par « ‹ produit ». Le focus va au retour ou à l'onglet.
  - **Au téléphone**, la barre des onglets défile jusqu'à l'onglet choisi.
  - **Sans stockage** : rien n'est gardé ni écrit. Une fiche que TF Buddy ne rend pas le dit, avec « Relire ».
  - **Banc** : `produits_sim.php` (`bancPdtFicheTechnique`, FICTIF).
  - **Captures** : `docs/maquettes/modale-fiche-technique/code-*.png` (`capturer-code.cjs`).
  - **Tests** : `php panel/bin/tests_fiche_technique.php`.
- **Production : Modèle de la semaine, Retours** (`src/production_tfb.php`, `public/dashboard/production-tfb.js`,
  03/12/2026, module 5 du transfert, « fais tout » ; `docs/maquettes/production-tfb`) : deux onglets de la page Production
  (Paramètres · **Modèle de la semaine** · Plan · Clôture · **Retours** · Fours, `?pf=`), repris du menu Production du
  panel TF Buddy — **Modèle de la semaine** (les pièces de chaque produit du lundi au dimanche et les jours d'événement ;
  un produit se change sur sa ligne avec la révision lue, ses six semaines dessous, « Compléter les cases vides » par la
  proposition de TF Buddy ; un obligatoire garde 1 pièce chaque jour ; la liste de production PDF) et **Retours** (le
  rapprochement d'un jour, validé en entier avec la version lue, un recomptage dit sa raison ; les retours physiques des
  ventes, revendable ou jeté, avec une raison). Tout est lu et écrit dans TF Buddy, jamais en SQL, rien n'est gardé ; une
  écriture exige le compte du magasin. Pas de nombre au rail ; pas au téléphone. Banc :
  `docs/maquettes/clients-panel/banc/production_sim.php` ; captures `docs/maquettes/production-tfb/code-*.png`. Tests :
  `php panel/bin/tests_production.php`. **Le Modèle alimente le Plan** (03/12/2026, audit des doublons, doublon 3 ;
  `docs/maquettes/modele-alimente-plan`) : avec le compte du magasin (l'application `/production` prend le jeton au
  dashboard, `DashTfb.entetes`), le Plan de production part du Modèle de la semaine (`pfModele`, `pfAvecModele` : la
  quantité du jour d'un produit, répartie heure par heure comme il se vend, sans sécurité ni ajustement J−7 ; 0 le
  retire du jour ; « modèle N » sous son nom) ; les autres produits gardent la moyenne des derniers mêmes jours. La
  Clôture valide aussi le rapprochement du jour de TF Buddy (`pfVersRetours` : ses comptages font foi, version lue, clé
  d'opération ; un produit à recompter, sans comptage ou qui laisserait un stock négatif : rien n'est validé, c'est dit,
  Retours). Une règle pour les obligatoires : 1 pièce (`PF_MIN_OBLIG`, 2 jusque-là).
  **Sans `?shop`** (05/12/2026, décision 02 de l'audit complet) : `/production` prend le magasin ouvert dans le dashboard de
  ce navigateur (`localStorage cockpit.shop`, écrit par le dashboard et par un choix dans `/production`), sinon la liste ;
  une session de magasin attend `window.ACCES_PRET` (`garde.js`) et lit son magasin ; le rail (`?embed=1`) ne change pas.
- **Commandes : Préparation, Nouvelle commande** (`src/preparation_tfb.php`, `public/dashboard/preparation.js` + `.css`,
  03/12/2026, module 6 du transfert, « fais tout » ; `docs/maquettes/preparation-tfb`) : la troisième vue de Commandes
  (Liste · Tournées · **Préparation**) et « Nouvelle commande » dans sa barre, repris du hub de préparation et de
  l'éditeur de commande du panel TF Buddy — les commandes du jour (magasin et webshop), l'état qui avance ou recule d'un
  pas avec l'état lu (409 : l'écran relit) ; le détail ; pour une commande du magasin nouvelle ou en production :
  Modifier, Changer de client, Bon de commande, Supprimer (payée : ses lignes ne changent plus, elle ne se supprime
  pas) ; à droite, ce qu'il faut produire et les tournées avec leurs fiches (originaux de TF Buddy) ; l'heure limite des
  commandes du lendemain, avec la version lue. La saisie : un client du magasin, le retrait à venir, les produits en
  vente ce jour-là (nom, TVA, prix de TF Buddy ; le prix se change par ligne). Fiche de production, fiche de préparation
  et fiches du jour composées (`doc_magasin.php`). Tout est lu et écrit dans TF Buddy, rien n'est gardé ; une écriture
  exige le compte du magasin. Le rail garde son nombre ; pas au téléphone. Banc :
  `docs/maquettes/clients-panel/banc/preparation_sim.php` ; captures `docs/maquettes/preparation-tfb/code-*.png`. Tests :
  `php panel/bin/tests_preparation.php`. **Un état, un calcul** (03/12/2026, audit des doublons, 5 ;
  `docs/maquettes/commandes-un-etat`) : la Liste (`client-orders`) et la Préparation (`franchise/dashboard`) gardent leur
  lecture, aucune ne remplace l'autre sans perte, mais une seule règle les sert (`src/commandes_etat.php`, `cmdEtat`) :
  même état, mêmes mots, même couleur du texte (« à préparer », « en production », « prête », « remise » ou « livrée »,
  « pas retirée », « paiement en attente » ; plus de badge dans la Liste), même retard (l'heure en rouge), le même « à
  préparer » (nouvelle ou en production) ; encaissée en caisse et l'heure passée : remise, dans les deux. « À produire »
  se compte sur ces commandes (`prpAProduireDe`, plus la production de TF Buddy). Le même « maintenant » (Bruxelles). L'état
  ne se change que dans la Préparation : la fenêtre d'une commande de la Liste y mène (`DashPrepa.ouvrirCommande`). Le
  nombre du rail est celui de la vue ouverte, par la même règle, et l'infobulle le dit.
- **Rapports** (`src/rapports_tfb.php`, `public/dashboard/rapports.js` + `.css`, 03/12/2026, module 7 du transfert, « fais
  tout » ; `docs/maquettes/rapports-tfb`) : une entrée de Les chiffres, après Année, avec cinq onglets repris du menu
  « Analyses et rapports » du panel TF Buddy — **Jour** et **Mois** (le résumé des corrections : avant, créées, annulées,
  effet net, après, en brut, TVA et net, et par mode de remboursement ; au mois, les corrections faites plus tard et les
  factures reportées sur un autre mois ; le rapport PDF au nouveau format, l'ancien à côté au Jour seulement, les CSV des
  ventes et du flux de caisse, celui du mois ajouté), **Période** (le flux de caisse et sa répartition, CSV), **Ventes et marge** (PDF, CSV)
  et **Objectifs** (chaque mesure, ce qui dépend du magasin et ce que le réseau fixe : le réalisé, les trois seuils, le
  niveau, le mois d'avant, la tendance, qui l'a fixé ; PDF composé, CSV). Les fichiers sont ceux de TF Buddy, tels quels,
  sauf une exception. Les pages « Document de transfert » qu'il ajoute à la fin du PDF du mois sont refaites au gabarit,
  et les PDF des factures reportées en entier. Ces pages ont leur propre mise en page chez TF Buddy et sont informatives.
  Cela date du 04/12/2026 (`src/rapport_transferts.php`, maquette `docs/maquettes/rapport-mois-transferts`, variante B).
  - Les chiffres : relus dans le texte du PDF.
  - Les lignes : une par facture, date de vente et taux.
  - Le garde-fou : si les lignes ne retombent pas au centime sur les totaux, ou si poppler-utils / le rendu manquent,
    le PDF part tel quel. Des pages trouvées mais laissées : `X-Document: tel-quel`, l'aperçu écrit « original TF Buddy,
    pages de transfert telles quelles » (décision 10, 05/12/2026).
  - Le pied des pages refaites : en Gotham Light, celui des autres documents composés (`rtrPiedHtml`, décision 14,
    05/12/2026) ; les pages de TF Buddy autour gardent le leur.
  - Tests : `php panel/bin/tests_rapport_transferts.php`, `php panel/bin/tests_documents_police.php`.
  - Ventes et marge, et la matière de l'Efficacité : le CA HT d'une ligne est son TTC ÷ (1 + la TVA du produit), pas
    `sales_net` (`rptCaHtLigne`, décision 15, B, 05/12/2026 ; règle plus bas, « Le CA HT d'une ligne de ventes »).
  Rien ne s'écrit : le magasin ne change pas ses objectifs (consultant ou réseau). L'« Objectif du jour » reste le budget
  du cockpit. Les dates sont contrôlées au cockpit (TF Buddy ne le fait pas partout). Les objectifs demandent le compte
  du magasin ; les rapports de ventes, non. Pas de nombre au rail ; pas au téléphone. Banc :
  `docs/maquettes/clients-panel/banc/rapports_sim.php` ; captures `docs/maquettes/rapports-tfb/code-*.png`. Tests :
  `php panel/bin/tests_rapports.php`.
  **Le rapport du mois relu** (16/12/2026, Sam : « les colonnes et les calculs », puis « ok code-le » ; maquette
  `docs/maquettes/rapport-mois-csv`) : le PDF tombe juste partout. Dans le CSV des ventes du mois, TF Buddy écrit
  `total_deferral_gross` en négatif sur chaque jour (son PDF et le bloc `MONTHLY SUMMARY` le disent positif) :
  `rptCsvMoisSigne` le remet en positif, ligne par ligne, seulement si paiements + différés retombent alors sur
  `total_gross` au centime ; rien d'autre ne change (codes anglais et bloc du mois tels quels, choix de Sam). Plus de lien
  « ancien format » au Mois (le même document) ; `mois-pdf-ancien` reste servi pour un onglet pas rechargé. Laissés tels
  quels : les deux « ventes directes » (PDF et CSV), `total_sales_with_invoice_*` à 0.
  **Efficacité au Z** (décision 08 de l'audit complet, 05/12/2026) : le CA de chaque mois est le Z du monthly-summary
  (`rptMoisVentes`), sans lui `total_sales` ; panier = CA ÷ tickets, TVA de TF Buddy au prorata.
  **Un coût de recette à vérifier** (17/12/2026, Gosselies : 19 lasagnes vendues 199,50 € « coûtent » 14 330 €, COMPLETE
  pour TF Buddy ; avril montrait 89,6 % de matière) : dans la matière que le cockpit calcule (`rptMatiereDe`), une ligne
  vendue dont le coût dépasse `RPT_MATIERE_DOUTEUX` (2) × son CA hors TVA sort comme une recette sans coût et se nomme
  (`matiereEcartes`, huit au plus) ; un produit offert (CA nul) reste compté.
  **Ventes et marge : les choix, jour par jour, l'Excel, l'A4 en grand** (18/12/2026, Sam : « en Excel … trié par secteur,
  catégorie et produit », « jour par jour », « avec ou sans prix et marge », « un multi check box pour les secteurs, catégories,
  produits », « un print A4 … écrit en grand, pour un atelier », « les poubelles du jour si encodées », puis « Coder avec les
  recos » ; maquette `docs/maquettes/rapport-ventes-excel`) : `src/rapport_ventes_fichiers.php` (préfixe `rvf`).
  - Trois listes à cocher (secteurs, catégories, produits) valent pour l'écran et les quatre fichiers. L'écran filtre et
    recompte dans le navigateur (`produits` de `GET /dashboard/rapports/marge`, `margeDe` de `rapports.js`), sans relire TF
    Buddy, et reste groupé par groupe et catégorie. Un secteur vide chez TF Buddy est « Sans secteur » (`RVF_SANS_SECTEUR`).
  - « Jour par jour » : 62 jours au plus (`RVF_JOURS_MAX` ; la case éteinte le dit, le serveur refuse en 400), une lecture
    des ventes et une des pertes par jour, 4 à la fois. « Prix et marge » : sans, ni CA, ni coût, ni marge.
  - Les fichiers (`…/document`, `choix` en JSON `{s, c, p}`, `jour`, `prix`) : **PDF** (`marge-pdf`, toujours la somme, filtré),
    **A4 en grand** (`marge-a4` : le gabarit des documents, texte × 1,2, un jour par page), **CSV** (`marge-csv`) et **Excel**
    (`marge-xlsx`, la date en vraie date, une feuille « Total par jour »). Un onglet pas rechargé : tout, la somme, avec les prix.
  - Les jetés (`products/waste`) dans les fichiers seulement : rapprochés par n° de produit, un produit jeté sans être vendu a
    sa ligne ; un jour sans aucune perte encodée est « pas encodé », jamais 0 ; leur coût est à côté, pas retiré de la marge.
    **Seuls le n°, le nom, la catégorie et les pièces en sont lus** (`rvfPertesDe` : la réponse porte la fiche du magasin).
  - Tests : `php panel/bin/tests_rapports.php` ; gestes et captures au banc : `node docs/maquettes/rapport-ventes-excel/capturer-code.cjs`.
  - La vidéo (`27-rapports`, `27-04-ventes-marge`, « Nouveau »), la fiche A4 du franchisé et l'e-mail au réseau :
    `docs/annonces/2026-12-18-ventes-et-marge/` (écrans du Magasin démo).
- **Les chiffres › Année : {Y} face à {Y-1} au rapport de caisse** (17/12/2026, Sam : « Max à Gosselies … les données
  chiffrées ne sont pas bonnes », puis « Dans le dashboard Année » ; `docs/maquettes/revenu-n-n1`) : l'écran Analyses ›
  Revenus du panel TF Buddy refait juste, sous la bande des douze mois (`anN1` de `dashboard.js`, `.an-n1-*`). Il lit
  `/dashboard/rapports/efficacite` (aucune route nouvelle) : le Z de chaque mois ; l'évolution, les tickets et le panier
  à date égale, sur les mois clos qui ont un N-1 (le mois en cours dit à part) ; Δ face à N-1, jamais au mois d'avant ;
  personnel et frais au CA hors TVA, en bordeaux au-dessus des seuils du réseau (`meta.seuils`) ; « X € corrigés
  ensuite » (`corrections`, après − Z) ; matière et pertes de l'Efficacité. Ajoutés au mois : `fraisMontant`
  (`shop_cost`), `corrections`, `n1Tickets`. « Le détail des mois » (`/stores/perf`, personnel et frais au CA TTC) reste
  replié, inchangé. Captures au banc sur les vraies lectures de Gosselies : `node
  docs/maquettes/revenu-n-n1/capturer-code.cjs <efficacite.json>`.
- **Mon équipe › Nouvelle personne, désactiver, réactiver ; Tâches › en retard** (`src/personnel_tfb.php`,
  `public/dashboard/personnel.js` + `.css`, 03/12/2026, module 8 du transfert, « fais tout » ; `docs/maquettes/personnel-tfb`) :
  le bouton « Nouvelle personne » de Responsabilités (`POST /employees`, le PIN envoyé à TF Buddy et gardé nulle part),
  « Désactiver cette personne » dans la fiche (la personne relue : autre magasin, connectée, franchisée → refus) et la
  liste des désactivées avec « Réactiver » ; le rappel des tâches en retard de TF Buddy (`/shops/{s}/task-reminders`,
  contrôlé comme au panel) en tête de la page Tâches et en nombre au rail. Tout avec le compte TF Buddy du magasin, jamais
  celui du cockpit à sa place. Routes `/dashboard/personnel/{postes, desactives, creer, activer}`, `/dashboard/taches/retard`
  (hors de `/dashboard/equipe/`, que `eqpRoute` prend tout entier). Tests : `php bin/tests_personnel.php`. **Le taux
  horaire, facultatif** (05/12/2026, décision 06 de l'audit complet) : écrit juste après la création (`PATCH /employees/{id}`,
  le compte du magasin seul), la réponse n'en dit que l'état (`ecrit`, `refuse`, `incertain`) ; une création sans réponse
  est « incertaine », jamais rejouée. **Une liste**
  (03/12/2026, audit des doublons, 7 ; `docs/maquettes/taches-une-liste`) : une tâche du rappel pas encore faite qui est
  dans une checklist du jour (même n° de tâche, sinon le même nom s'il est seul) est montrée sur sa ligne (« en retard de
  … », la source en gris ; « N en retard » sous la checklist) ; le bloc « En retard, hors des checklists du jour » ne garde
  que les autres, et disparaît s'il n'en reste pas : aucune tâche deux fois, le nombre du rail est celui de la page. Le
  jeton d'un autre magasin est refusé avant l'appel (`btqBonMagasin` : TF Buddy ne compare pas le magasin au jeton).
  **Les filtres des checklists du jour** (décision 27, variante A, 05/12/2026 ; `.tj-f`, `dashboard.css`) : blancs, sans
  fond d'état ; l'état par un point de 8 px ; le choisi en liseré bordeaux. Le markup ne change pas.
- **Marketing › Boutique en ligne** (`src/boutique_tfb.php`, `public/dashboard/boutique.js` + `.css`, 03/12/2026, module 9
  du transfert, « fais tout » ; `docs/maquettes/boutique-tfb`) : les pages webshop du panel TF Buddy en deux onglets —
  Réglages (retrait, livraison, créneaux, fuseau, exceptions, restrictions de retrait, réductions par jour, boîte e-mail
  SMTP et e-mail de test) et Paiements (Stripe : statut, actualiser, connecter après confirmation du vendeur, retour au
  dashboard). Les Demandes de livraison, troisième onglet jusqu'au doublon 2 (03/12/2026), sont dans Livraison › Bureaux. Les routes `/panel/shops/{s}/webshop-*`, avec le compte
  TF Buddy du magasin seul. Le mot de passe SMTP ne fait que passer (liste blanche à la lecture) ; l'adresse de Stripe
  n'est ouverte que chez Stripe. Routes `/dashboard/boutique/*`. Tests : `php bin/tests_boutique.php`.
  **Produits** (`src/boutique_produits.php`, 05/12/2026, maquette `docs/maquettes/webshop-produits` version 4 validée :
  « parfait, code it, push it online, mais avant fais tous les tests pour être sûr que si un magasin retire son produit
  tous les magasins ne retirent pas leurs produits ») : un troisième onglet, un seul tableau catégorie › produits. Ce que
  le réseau règle se LIT (gamme, obligatoire, webshop, retrait, bureau) ; le magasin n'a qu'un interrupteur, « En vente
  ici » (`sale_enabled`, caisse et webshop ensemble), grisé pour un produit obligatoire. **Un magasin ne coupe que lui** :
  une seule route (`PATCH /shops/{s}/products/{id}`, `bqpCheminVente`) et un seul corps (`{"sale_enabled": 0|1}`,
  `bqpCorpsVente`), bâtis au serveur — rien du navigateur n'y entre, car la même route envoie le corps à TOUS les magasins
  dès qu'il porte un `max_portion_price`, et `PATCH /products/{id}/sale-availability` coupe tout magasin pas nommé (jamais
  appelée ici) ; le compte TF Buddy du magasin seul, et le bon ; l'état des quatre magasins lu avant
  (`GET /products/{id}/sale-availability` ; illisible : rien ne part) et relu après ; un autre magasin qui aurait changé est
  remis comme il était par le compte du cockpit, et c'est dit (502, « prévenez le réseau », journal « ALERTE »). Un produit
  obligatoire ne se retire pas (409 ; la liste illisible : rien ne se retire). Le magasin ne rouvre que ce qu'il a coupé
  d'ici (table `panel_vente_coupee`, la trace : la liste de TF Buddy ne rend que les produits en vente) ; ce que le
  réseau a fermé reste au réseau (403). `GET /dashboard/boutique/produits`, `POST /dashboard/boutique/produits/vente`
  (`id`, `vendre`, `confirme`). Pas au téléphone. Tests : `php bin/tests_boutique_produits.php` (un TF Buddy simulé qui
  tient l'état des quatre magasins, le fautif compris) ; les gestes au banc : `node
  docs/maquettes/webshop-produits/capturer-code.cjs`, captures `code-*.png` ; l'essai réel sur le serveur :
  `tools/essai_vente_magasin.php` (`.github/workflows/essai-vente-magasin.yml`), fait le 05/12/2026 avec le compte du
  réseau : Gosselies seul coupé, les trois autres inchangés, tout remis. Pas encore vu : la même écriture au compte d'un
  magasin (refusée, rien ne change ; l'écran le dit).
- **Mon marketing · Campagnes locales et Mon catalogue · Supports marketing** (`src/campagnes_tfb.php`,
  `public/dashboard/campagnes.js` + `.css`, 03/12/2026, module 10 du transfert, « fais tout » ; `docs/maquettes/campagnes-tfb`) :
  les campagnes de la franchise du panel TF Buddy en onglet de Mon marketing (`?mk=campagnes`) — liste, fiche (cadrage,
  suivi, brief), assistant à étapes qui suit la définition `builder` de TF Buddy (analyse, objectifs, photo, aperçu) — et
  les supports du siège en onglet de Mon catalogue (`?ct=supports`). Les campagnes avec le compte TF Buddy du magasin
  seul ; une campagne du réseau ne s'écrit jamais (relue avant l'écriture), la version lue part avec elle. Références et
  supports en liste blanche (ni e-mail ni téléphone). Le CRM des campagnes n'est pas repris. Routes
  `/dashboard/campagnes/*`, `/dashboard/supports`. Tests : `php bin/tests_campagnes.php`. **Un seul endroit pour les
  campagnes** (03/12/2026, audit des doublons, 9 ; `docs/maquettes/campagnes-un-endroit`) : l'onglet « Campagnes locales »
  est retiré, Mon marketing montre les campagnes du réseau et leur note puis, dessous, la liste de TF Buddy (« lues dans
  TF Buddy », en gris ; une campagne du réseau de même nom que l'application Marketing décrit déjà n'y est pas répétée :
  `DashMarketing.connue`) ; `?mk=campagnes` mène à cette liste ; le serveur écarte les campagnes d'une autre boutique et les
  supports destinés à d'autres boutiques seulement (`cpgSupportDuMagasin`). **Conflit de version** (05/12/2026, décision
  23 ; `docs/maquettes/decisions-audit-complet/23-boutique-conflit-version`) : au 409 (ou sans réponse), l'assistant attend
  « Relire la version de TF Buddy » (un GET de la fiche), garde la saisie et écrit en `.cpg-tfb` (couleur du texte) ce que
  TF Buddy a changé, jusqu'à l'enregistrement ; règle `fusion` / `fusionner`, un tableau du brief compte pour un champ.
- **Se former et aide › Assistance** (`src/assistance_tfb.php`, `public/dashboard/assistance.js` + `.css`, 03/12/2026, module 11
  du transfert, « fais tout » ; `docs/maquettes/assistance-tfb`) : une entrée du groupe Se former et aide avec quatre onglets
  repris du panel TF Buddy — **Mes demandes** (aux consultants, `/cases` : liste filtrée, fiche avec la réponse, la réunion et
  les pièces, nouvelle demande par sujet avec une réunion à venir), **Demandes au réseau** (`/demands` : réseaux sociaux,
  nouveau produit, développement de l'application ; le fil de commentaires publics), **Consultants** (l'équipe, ses
  domaines et missions, « Soumettre une demande ») et **Réunions** (à venir, passées, Google Agenda). Les demandes avec le
  compte TF Buddy du magasin seul, et le bon : un jeton dont le magasin diffère est refusé (TF Buddy ne compare pas le
  magasin au jeton) ; ni e-mail du demandeur ni des participants, ni commentaire interne, ni point d'ordre du jour d'un
  autre magasin. Une pièce ne s'ouvre que si elle est de la demande relue du magasin, en https ; un fichier joint est
  contrôlé au cockpit (type lu dans les octets, 6 Mo, dix par demande). Le statut d'une demande reste au réseau. Pas de
  nombre au rail. Routes `/dashboard/assistance/*`. Tests : `php bin/tests_assistance.php`. **Une seule voie vers le
  bureau** (03/12/2026, audit des doublons ; `docs/maquettes/assistance-une-voie`) : une demande de Mes demandes part par
  le helpdesk du cockpit (`hdkPreparer`, `hdkSuivre` de `consultant/src/helpdesk.php` : urgent, passage du consultant,
  4 photos, `con_hdk_demande`, SMS au bureau) ; la liste dit le suivi (urgente, réponse prévue, visite). Sans compte du
  magasin, Mes demandes se lit (`GET /shops/{s}/cases`) et s'écrit avec le compte du cockpit ; un jeton d'un autre
  magasin reste refusé. « ✉ Demande au bureau » (Opérationnel, Contrôle au téléphone, Mon équipe, l'Assistant IA) ouvre
  cet onglet, au téléphone aussi ; la fenêtre de l'assistant n'a plus de formulaire.
- **Trésorerie › Redevances** (`src/redevances_tfb.php`, `public/dashboard/redevances.js` + `.css`, 03/12/2026, module 12 du
  transfert, « fais tout » ; `docs/maquettes/redevances-tfb`) : un onglet de la Trésorerie (prêté comme les Frais,
  `?vue=redevances`), repris de « Factures de royalties » du panel TF Buddy — l'état du compte (à jour, échéance proche, en
  retard), les factures, la fiche (règlement, lignes, paiements, vendeur et destinataire), le PDF de TF Buddy tel quel,
  « Payer par carte » (Stripe Checkout, nouvel onglet) et « Vérifier le paiement ». Le compte TF Buddy du magasin seul, et
  le bon (`btqBonMagasin`). Pas de nombre au rail ; pas au téléphone. Routes `/dashboard/redevances/*`. Tests :
  `php bin/tests_redevances.php`.
- **La roue › Réglages TF Buddy** (`src/reglages_tfb.php`, `public/dashboard/reglages.js` + `.css`, 03/12/2026, module 13 du
  transfert, « fais tout » ; `docs/maquettes/reglages-tfb`) : une page sans date (`?vue=reglages&rg=`) ouverte depuis la
  roue (groupes Magasin, Messages de TF Buddy, Compte) — **Appareils** (la caisse qui imprime les commandes en ligne),
  **Imprimante d'étiquettes**, **Paramètres de vente** (jours des menus, prix L/XL/XXL des composés, si TF Buddy le permet),
  **Modèles** (facture, offre, commande de matières, relances ; FR/NL/EN : le texte de TF Buddy en texte, le magasin
  n'écrit que CC, CCi et son complément ; le modèle relu, patché par son id), **Mon profil** (liste blanche : ni PIN ni
  taux ; la langue ; le PIN changé avec l'actuel, qui ne fait que passer : `/dashboard/tfb/pin`) et **Abonnement** (la
  licence, les factures du magasin seul, le portail ou le paiement de Stripe, « Vérifier » au retour). Le compte TF Buddy
  du magasin seul, et le bon. Appareils lus par liste blanche (ni identifiant, ni clé, ni PIN d'administration). Pas de
  nombre au rail ; pas au téléphone. Routes `/dashboard/reglages/*`. Tests : `php bin/tests_reglages.php`.
  **Produits composés, un avertissement** (05/12/2026, décisions de l'audit complet, 25 A) : `avertir(P)` (`reglages.js`) dit en une
  phrase ocre, sous les trois champs, l'ordre des tailles et tout prix au-delà de 100 € (`COMPOSE_PLAFOND` ; 100,00 € ne dit rien) ;
  à l'ouverture et pendant la frappe, sans redessiner ; jamais un refus, rien au serveur.
- **La barre du haut : Rechercher et Notifications** (`src/barre_tfb.php`, `public/dashboard/barre.js` + `.css`, 03/12/2026,
  module 14 du transfert, « fais tout » ; `docs/maquettes/barre-tfb`) : deux boutons en haut à droite (pas au téléphone).
  **Rechercher** (« / ») : clients, offres, tickets de TF Buddy (`/search`), chaque résultat mène à sa page du dashboard
  (fiche client, Vendre › Offres, Caisse › Tickets au jour du ticket) ; liste blanche, ni adresse du panel ni e-mail, un
  autre magasin écarté. **Notifications** : à lire (le nombre), colorées par priorité, en texte seulement (jamais le HTML
  de TF Buddy) ; « Ouvrir … » mène à une page connue du dashboard, jamais au-dehors ; « Marquer lue » seulement une
  notification relue du magasin, pour l'employé du jeton ; les déjà lues par pages. Le compte TF Buddy du magasin seul,
  et le bon. Routes `/dashboard/barre/*`. Tests : `php bin/tests_barre.php`.
  **Trois micro-icônes toujours visibles** (05/12/2026, Sam : « oui toujours visible (micro icône) », maquette
  `docs/maquettes/barre-micro-icones` validée : « parfait ») : devant Rechercher, le **système de caisse** (la licence TF
  Buddy, ouvre Réglages › Abonnement), les **redevances** (Trésorerie › Redevances) et les **paiements en ligne** (Stripe
  Connect, Boutique en ligne › Paiements). La couleur du trait dit l'état, sans badge ni pastille : vert à jour, or bientôt
  ou à compléter, bordeaux à traiter, gris pas lu ; le détail dans une bulle au survol et au focus (bordure, pas d'ombre).
  `GET /dashboard/barre/alertes` rend en plus `etats` (`barEtatLicence`, `barEtatRedevances`, `barEtatStripe` : une
  lecture de plus, `webshop-stripe/status`) ; `alertes` garde son contrat (le téléphone et un onglet pas rechargé le lisent).
  Seul ce qui est à traiter (bordeaux) reste écrit en texte devant les icônes ; une échéance qui approche n'est plus que
  l'icône en or. Ce qui n'est pas lu n'est jamais dit à jour ; sans le compte TF Buddy du magasin, trois icônes grises et
  un clic le connecte. Jamais le code brut de Stripe. Gestes au banc : `node docs/maquettes/barre-micro-icones/capturer.cjs code`.
- **Documents au design system** (`src/doc_magasin.php`, `public/dashboard/doc.js` + `doc.css`, 03/12/2026 ; Sam : « bien
  retravailler aussi les pdf et leur output (niveau design system) » ; `docs/maquettes/documents`) : les pièces des
  Achats (bon de commande, demande d'achat, inventaire, tarif fournisseur), de la Caisse (correction de vente, Contrôle),
  des Factures (facture et note de crédit FR/NL/EN, factures du mois) et des Produits (liste des prix, période, pertes) de la Production (liste de production) et des Commandes (fiche de production, fiches de préparation) et des Rapports (objectifs du mois)
  sont composées au gabarit A4 version A (`docs/DESIGN_SYSTEM.md` §13.4) depuis les données de TF Buddy, puis imprimées
  par le moteur du cockpit (`rapPdfRendu`, pied « Page n / N »). L'émetteur est la fiche du magasin dans TF Buddy, lue par
  liste blanche (`dmMagasinDe` : jamais le mot de passe de la boîte mail que la fiche porte). Une facture ou une note de
  crédit dont une mention obligatoire manque, ou dont les lignes ne retombent pas sur le total de TF Buddy (2 cents),
  n'est pas recomposée : l'original TF Buddy est servi ; une note de crédit n'est recomposée que seule sur sa facture.
  Le ticket de caisse reste celui de TF Buddy (pièce du système de caisse). `original=1` sert toujours l'original,
  `format=html` la page. Au dashboard, chaque document s'ouvre dans l'aperçu commun (`DashDoc.ouvrir` : Télécharger
  sous son nom, Imprimer, Original TF Buddy, Fermer ; au téléphone le fichier directement ; le CSV se télécharge).
  Tests : `php panel/bin/tests_documents.php`. **Le nom de l'original** (05/12/2026, décision 12 de l'audit complet, Sam :
  « retire TF Buddy des noms de fichier ») : celui du composé, sans suffixe (`pdtNomFichier`, `ptfNomListe`) ; un original
  sans composé (allergènes, fiches, liste des prix IT, PL ou générale, rapports de TF Buddy) garde le sien. **La note de
  crédit d'un prix** (décision 11, variante A) : une ligne par écart de total, ce qui change en gris dessous
  (`facDocTableAvoir`), depuis les lignes émises (`facDocOrigine`) ; sans elles, ou si les écarts ne retombent pas sur
  la note, l'original. **Le détail des tickets** (09/12/2026, maquette `docs/maquettes/facture-detail-tickets` validée) : la
  facture composée a une page 2, un groupe par ticket et ses articles (`facDocDetailTickets`, les lignes `include=products`) ;
  pas de page si une ligne n'a pas son ticket ou si elles ne retombent pas sur la facture. **Les émojis et « ⌀ »** des libellés de TF Buddy (décision 13, 05/12/2026 ; Gotham ne les a pas) :
  à la composition seulement, les émojis sont retirés et « ⌀ » s'écrit « Ø » (`dmTexte`, par `dmE` et `dmCssTexte`) ;
  l'écran et l'original gardent les libellés. **La graisse** (04/12/2026, Sam : « A, code le et met en ligne » ;
  `docs/maquettes/documents-graisse`) : en ligne, tout sortait en Gotham-Black (la « Gotham » du moteur des PDF, dont le
  fichier Regular, prise par wkhtmltopdf pour le texte, et le gras fait par-dessus). Le gabarit a sa famille, `GothamDoc` :
  le texte en 200 (Light), les accents en 500 (Medium), jamais d'autre graisse. Test du PDF lui-même avec le wkhtmltopdf du
  serveur : `php panel/bin/tests_documents_police.php`.
- **Bon de commande** (`public/dashboard/bon.js`, rail › Marketing, 29/11/2026, maquette `docs/maquettes/bon-de-commande`) :
  le bon de la boutique hors de tout catalogue — les produits cochés dans **tout son webshop** (Sam : « produit from
  webshop »), une ou deux langues, les jours et heures de retrait, délai, acompte, livraison, contact, mention ; logo de
  la boutique et **QR vers son webshop obligatoire** (sans adresse, pas de PDF). Rien n'est gardé au panel : le Marketing
  le garde et le compose (v1.26), relayé par `src/catalogues_magasin.php` (`/dashboard/catalogues/bon…`, `/conditions`).
  **Lecture directe, sans cache** (03/12/2026, Sam : « lecture directe dans les API sans cache » ; Marketing v1.28) : les
  produits à cocher (`/bon/produits` → `catalogue-products?direct=1`), l'aperçu, le bon composé et son PDF lisent TF Buddy à
  chaque appel, sans la lecture gardée du Marketing ni repli (TF Buddy muet : le bon le dit) ; un aperçu à la fois.
  **L'aperçu resté sans réponse** (09/12/2026, Sam : « ok code-le et mets en ligne », `docs/maquettes/bon-apercu-sans-reponse`) :
  le relais attend l'aperçu 45 s comme les produits (`CM_DELAI_PRODUITS_BON`) ; l'aperçu n'est pas une écriture
  (`cmEcrit`), sans réponse il dit « Le Marketing n'a pas répondu à temps. » (`cmSansReponse` ; une vraie écriture garde
  « l'enregistrement a pu se faire ») ; sous l'aperçu, « Réessayer » le relance, et « tel qu'il est à l'écran » ne s'écrit
  que sous un aperçu à jour.
  **Les produits de Mon catalogue** (10/12/2026, Sam : « Les produits de ma boutique n'ont pas pu être lus — Le Marketing ne
  répond pas ») : `…/produits` fait la même lecture directe de TF Buddy, il attend aussi 45 s ; et `cmAppel` ne refait plus
  une lecture partie et restée sans réponse (le second essai, par 127.0.0.1, ne part que si rien n'est parti) : deux délais
  de 45 s dépasseraient les 60 s du serveur web.
  **La description du webshop** (04/12/2026, Marketing v1.30, `docs/maquettes/catalogue-descriptions` validée) : sous le
  nom de chaque produit, au bon comme au catalogue (pas dans la mise en page liste), `information_1` en français,
  `information_2` en néerlandais ; rien à changer au cockpit, il montre ce que le Marketing compose.
  **Avec ou sans la description** (04/12/2026, Marketing v1.32, `docs/maquettes/bon-description-option` validée : « 1 oui 2
  oui ») : la ligne « Description » sous le titre, un interrupteur (avec par défaut) gardé avec le bon (`descriptions`, que
  `CM_CHAMPS_BON` laisse passer) ; le même au bon d'un catalogue (Mon catalogue › étape 5, `&desc=0` de la page d'impression,
  un choix d'impression comme la langue, pas gardé ; le bouton « Bon de commande à mes prix » de la carte reste avec).
- **Mon catalogue › Mise en page : retirer des pages par 2** (16/12/2026, Sam : « je dois pouvoir effacer des pages
  (toujours par paire) », puis « Coder avec les recos » ; maquette `docs/maquettes/catalogue-retirer-pages`) : une croix
  sur chaque page sauf les quatre de la marque (`mepFinale`, `mepRetirer` de `public/dashboard/catalogue.js`) ; la barre
  dit ce qui part et reste éteinte tant que le compte est impair (8 pages au moins). Une page de produits ou une pleine
  page décoche ses produits ; une présentation de gamme passe la gamme dans `gammesSansPresentation` (Marketing, 16/12/2026 :
  la gamme garde ses pages, sans présentation ; sans autre page, elle quitte le catalogue) ; « Remettre la présentation »
  la rend. Le même geste dans l'assistant du Marketing. **Le vrai résultat** (16/12/2026, Sam : « j'avais déjà enregistré
  en 14 pages … il a pas enregistré », puis « Coder avec les recos » ; maquette `docs/maquettes/catalogue-pages-libres`) :
  la barre dit le nombre de pages que le Marketing calcule, sans rien enregistrer (`POST /dashboard/catalogues/{id}/apercu`
  → `…/catalogues/{id}/previews`, v1.35 ; « reste à 16 pages » et « Retirer quand même » s'il ne raccourcit pas) ; une
  gamme vidée perd sa présentation ; d'un catalogue au nombre calculé, « Passer à N pages › » (Validation, point
  `pages-libres`) et le « N » de « Nombre de pages » ouvrent la mise en page avec la paire qui y mène (`chercherPaire`) —
  le Marketing ignore un `pageCount` envoyé pour un nombre calculé. **Le livret sur mon imprimante** (16/12/2026, Sam : « cannot have white blank in the printing », « Coder A avec les recos » ; `docs/maquettes/catalogue-livret-14-pages`) : se plie par 4 pages ; à 10 ou 14 pages, l'étape 5 le dit (`livretBlancs`), propose « Passer à N−2 pages › » ou « Chez un imprimeur » et ne télécharge pas le livret ; la page d'impression du Marketing n'imprime plus de page blanche. Banc : `node docs/maquettes/catalogue-pages-libres/banc/run.cjs …/s1.cjs`. **Les pleines pages de « Tous les produits · 1 par page »** prennent
  la gamme de leur catégorie (`gammeCategorie`) ; un catalogue déjà touché est remis d'aplomb à l'ouverture
  (`reparerGammes`), gardé à « Validation ».
- **QR codes** (`src/qr_magasin.php`, `public/dashboard/qrcodes.js` + `.css`, rail › Marketing, 03/12/2026, maquette
  `docs/maquettes/qr-codes-marketing` validée : « A, une langue, le siège ne prend pas ») : au bout du groupe Marketing, trois
  cartes — **Webshop** (`…/?shop={id}`), **Google Maps** (la fiche Google du magasin) et **Avis Google** (« Laisser un avis »
  de la fiche) —, chacune en **PNG avec légende** (1200 × 1500 : logo, QR, ce qu'il fait, nom du magasin ; en français) ou
  **PNG QR seul** (1024 × 1024), dessinés dans le navigateur, et « Copier le lien ». `GET /dashboard/marketing/qr-codes` : la
  fiche Google du magasin seul (`reputationFiche`, `shared/src/endpoints.php` ; `/marketing/avis` n'est pas ouverte aux magasins), l'adresse du
  webshop par la clé `webshop_url` d'erp_cles (puis `webshopUrl` de config.php, `WEBSHOP_URL`, le webshop d'aujourd'hui).
  Le magasin ouvert, sans choix pour le siège ; pas au téléphone. Rien n'est gardé. Tests : `php panel/bin/tests_qr_codes.php`.
  **La fiche d'un seul magasin** (05/12/2026, décision 22 de l'audit complet) : la route ne calcule plus la réputation du réseau
  (21 → 4 requêtes, plus d'écriture, réponse identique à l'octet) ; la « Note Google » du rail lit
  `GET /dashboard/marketing/note-google?shop=` (`{note, avis, cible}`, même module) à la place de `/marketing/avis`, restée au Marketing.
- **Cartes de visite** (`public/dashboard/cartes.js` + `.css`, rail › Marketing, après QR codes, 10/12/2026, maquette
  `docs/maquettes/cartes-de-visite` validée : « Oui code A ») : la carte des Imprimés du Marketing (85 × 55 mm) pour le
  magasin ouvert — recto (son logo, en blanc sur la couleur ou sur le papier, son nom au choix), verso (coordonnées, QR du
  webshop ou de Google Maps, FR/NL) ; « Planche A4 · 10 cartes » et « PDF pour l'imprimeur » (fond perdu, traits de
  coupe ; une carte dont le texte dépasse n'y entre pas) par la fenêtre d'impression du navigateur. Les coordonnées se
  lisent, « la signaler au siège » ouvre une demande d'Assistance ; le magasin n'écrit que **son logo** et ses choix de carte (la médiathèque du
  réseau et du magasin, ou un import), le même champ que ses catalogues. Relais `GET|PUT /dashboard/catalogues/carte-visite`
  (`src/catalogues_magasin.php`) → Marketing v1.33 `…/business-card` ; un Marketing plus ancien : « mise à jour à
  déployer ». Sans logo, rien ne s'imprime. Pas au téléphone. Tests : `php panel/bin/tests_cartes_visite.php`.
  **Maquette 2** (10/12/2026, Sam : « Coder la maquette 2 ») : la couleur (Principale, Accent, Encre de la charte
  publiée), la police du nom (Vank, Gotham, manuscrite), une illustration de la médiathèque recolorée en masque (au recto
  ou au verso), un interrupteur sur chaque ligne sauf le nom et l'adresse ; **gardés pour le magasin** au Marketing (v1.34,
  `options` de `…/business-card`, migration 063), envoyés une demi-seconde après le dernier clic ; le recto, le QR et la
  langue restent des choix d'impression. Un Marketing d'avant la v1.34 : « mise à jour à déployer », rien n'est envoyé.
  Gestes au banc : `node docs/maquettes/cartes-de-visite/capturer-code2.cjs`, captures `code2-*.png`.
- **Recherche des pages** (rail, 04/12/2026, maquette `docs/maquettes/rail-recherche` validée : « ok code le et met en
  ligne ») : la case « Aller à une page… » au-dessus de Boîte mail (`rqChamp`, `rqTrouver`, `rqOuvrir` dans
  `public/dashboard/dashboard.js`). Pages du rail, Boîte mail, coffre, paramètres et les onglets que `allerVers` sait ouvrir
  (`RQ_ONGLETS` : un onglet ajouté à un module s'y ajoute aussi), au début d'un mot, accents ignorés ; Entrée, ↑ ↓, Échap.
  La dernière ligne passe le texte à Rechercher en haut (`DashBarre.rechercher`). Rien n'est lu au serveur ; pas de rail,
  pas de case. Les gestes se vérifient au banc : `node docs/maquettes/rail-recherche/capturer.cjs code`.
  **Les mots-clés** (05/12/2026, Sam : « je ne voyais pas dans le search bar » — royalties, système de caisse, Stripe
  Connect ; maquette `docs/maquettes/rail-recherche-mots-cles` validée : « c'est bon push online ») : les onglets Frais et
  Redevances de la Trésorerie sont dans la liste (ouverts par `S.trOnglet`), et un onglet peut porter des mots-clés
  (quatrième élément de `RQ_ONGLETS` : « royalties », « Stripe Connect », « licence », « système de caisse ») ; une
  ligne trouvée par un mot-clé passe après celles trouvées par leur libellé et l'écrit dessous, en gris, avec sa page
  (`.rq-mot`). Gestes au banc : `node docs/maquettes/rail-recherche-mots-cles/capturer.cjs code`.
- **Formations et suivi › Manuels à feuilleter** (`public/dashboard/formation.js` v3, 05/12/2026, Sam : « rajouter dans un
  onglet ou une icône qui donne les manuels à feuilleter » ; maquette `docs/maquettes/formation-manuels`, B validée) : deux
  onglets de page, « Formation » (l'accueil et le dossier, comme avant) et « Manuels à feuilleter » (`?fo=manuels`,
  `S.fcOng`, dans `RQ_ONGLETS`) : les sept couvertures du catalogue des manuels (`formation/public/formation/catalogue/` ; « L'équipe IA » avec quatre portraits d'agents),
  « Feuilleter » et « PDF » dans un autre onglet du navigateur. Rien n'est lu pour les dessiner ; un manuel ajouté au
  catalogue s'ajoute à `MANUELS` de `formation.js` (`php formation/bin/tests_manuels_magasin.php` le vérifie). Session
  exigée : un magasin lit le catalogue par `ACCES_FRANCHISE_LECTURE` (GET seulement, `shared/src/acces.php`). Gestes au
  banc : `node docs/maquettes/formation-manuels/capturer.cjs code`. La vidéo `22-01-accueil` est à retourner.
  **Le crème des couvertures** (décision 26, 05/12/2026) : le jeton `--color-creme` de `global.css`, dans `MANUELS` et
  dans `COLS` de `seformer.js` ; plus de `#F5EFE4` en dur au dashboard (le portail Formation garde le sien).
- **Vidéos d'instruction** (23/11/2026) : le carré du rail, à côté d'Assistant IA (`public/dashboard/tutos.js`), le registre
  `public/dashboard/videos/videos.json`, le tournage `panel/tools/videos/` (données fictives). Une nouvelle fonction du
  dashboard peut y annoncer sa vidéo (genre `nouveau`) ; un écran filmé qui change se retourne. **L'icône du titre**
  (03/12/2026, maquette `docs/maquettes/video-titre`, variante B puis R2, Sam : « une icône avec le commentaire au survol », « en rouge (comme YouTube) » : le
  bouton de lecture en Ruby) : à côté du titre de chaque page qui a une vidéo (Trésorerie comprise), « Vidéo d'explication · durée » au survol, le clic
  ouvre la vidéo de la page (`DashTutos.lien(vue)`) ; rien au téléphone. Détail : `src/LISEZMOI.md`.
  **Le Formateur de Trooper dans le lecteur** (04/12/2026, maquette `formation/docs/maquettes/formateur-trooper/suite`,
  Sam : « ok valide, 1 oui ») : `tutos.js` monte le composant de Trooper (`../trooper/formateur/formateur.js`, chargé par
  `index.html` avant lui) dans une colonne à droite de la vidéo (`.tu-scene`, `.tu-trf` ; la fenêtre passe de 1040 à
  1276 px, et à la largeur de l'écran quand il est ouvert ; sous la vidéo en dessous de 1000 px). Il sait quelle vidéo est
  ouverte (vue `lecteur`) ; ses liens `#/videos/v/<id>` rouvrent le lecteur, les autres vont au catalogue des manuels.
  Connexion par les identifiants de l'ERP dans sa bulle. Détail : `trooper/CLAUDE.md` › Le Formateur.
- **Plan d'action : le fil** (18/12/2026, `public/dashboard/plan-fil.js` + `.css`, serveur `consultant/src/plan_fil.php`) :
  la page Plan d'action est un fil (visites, visios et leurs rapports, actions, tâches du bureau, client mystère) avec « À
  faire », « En cours », « Fait ce mois-ci » ; voir `consultant/CLAUDE.md`. La vue campagne garde `CockpitVisites`.
  Le rapport ouvert (18/12/2026, `docs/maquettes/checklist-franchise-ia` du cockpit) montre la checklist entière par
  module (`checklist`, repliés sans écart, Tout / Écarts / Conformes, `st.ckF`, `st.ckO`) et la revue du contrôle qualité
  (`revue` : la photo par `/autocontrole/magasin/photos/{id}`, la session du magasin, le score sur 5, la note validée au
  bureau) ; la case « Contrôle qualité » dit la moyenne.
- **La visite active** (18/12/2026, Sam : « si il y a une visite active mettre une vignette dans leur backoffice », puis
  « Coder les trois » ; `docs/maquettes/visite-active`) : la première vignette de la rangée de l'Opérationnel le jour d'une
  visite ou d'une visio (`vaVignette`, `vaPanneau`, `vaSujets` de `dashboard.js`, `.db-va` de `dashboard.css`) : grise le
  matin, `.vif` pendant ; sa fenêtre (celle de « Valeur du magasin ») : « Rejoindre la visio », « Les sujets » (le lien
  personnel du franchisé, par un POST, l'onglet ouvert dans le clic), « Le plan d'action ». Lue avec la page
  (`GET /dashboard/plan-action/visite-active`), relue par « Relire » ; pas au téléphone. Gestes au banc :
  `node docs/maquettes/visite-active/capturer-code.cjs`.
- **Pas de phrase de résumé au-dessus d'un tableau** (18/12/2026, Sam : « retirer dans l'ensemble du dashboard » les phrases
  du type « Décembre 2026 : 4 magasins comparés par TF Buddy… », puis « Oui code-le » ; `docs/maquettes/sans-phrases-resume`) :
  les écrans repris de TF Buddy (Rapports, Caisse, Factures, Produits, Production, Achats, Préparation) ne redisent plus
  en une phrase (`.cai-res`, `.ach-res`) les chiffres du tableau. Restent les messages « Aucun… », les notes fixes, l'état
  du rapprochement (Retours), l'heure limite (Préparation), « tarif PDF ». Un nouvel écran n'en ajoute pas.
- **Mise en commun du code** (03/12/2026, audit des doublons, partie B ; « fais tout », sans effet visible ;
  `docs/maquettes/mise-en-commun`) : les écrans repris de TF Buddy partagent un client JS (`DashTfb.client` de
  `tfb-magasin.js` : `get`, `post`, `refus`, `attente`, « Connecter le compte ») et une famille d'appel PHP
  (`src/tfb_appel.php` : le magasin d'abord puis le cockpit, « incertain » jamais rejoué, le refus sans magasin, `tfaEchec`,
  `tfaJournal`) ; les anciens noms (`achTf`, `btqMagasin`…) en sont des enveloppes. Les sept `…/document` du routeur sont
  une table, les CSV sortent par `dmCsvSortie`, les `.hd-*` morts sont retirés. Ce qui n'est pas mis en commun (le
  comportement changerait) est dit dans le `LISEZMOI.md` de la maquette. Contrôle : `verifier.cjs` (106 écrans, même HTML).
- **La reprise complète du panel TF Buddy** (04/12/2026 ; audit `docs/audit-reprise-2026-12-04/`, Sam : « fais tout »,
  lots « 0 - 1 - 2 - 3 » ; captures avant / après `docs/maquettes/reprise-{factures,ventes,clients,produits,achats,equipe,reglages}/`).
  **Le compte du magasin signe** : l'employé de son jeton est `sub` (`achEmploye`), comme au panel ; jusque-là, toute
  écriture signée était refusée au compte connecté (Peppol compris). Les doublures de test ont la forme du vrai jeton
  (`sub`, `id_shop`). Une écriture nouvelle : le compte du magasin seul, et le bon (`btqBonMagasin`) ; sans réponse,
  « issue incertaine, relisez », jamais renvoyée.
  - **Factures et Peppol** : l'onglet Peppol dit si le magasin est inscrit (`/shops/{s}/peppol-participants`, « Inscrire le
    magasin ») et, ligne par ligne, ce qui manque à l'entreprise (rue, code postal, ville ; sans identifiant Peppol,
    son numéro de TVA ; un identifiant mal écrit ; « compléter la fiche » ouvre sa fiche, `aller('clients', {client: {id,
    entreprise: true, completer: true}})`) ; l'envoi est refusé avant l'appel tant qu'il en manque un ; sans identifiant,
    il part (audit fonctionnel du 04/12/2026 : TF Buddy cherche l'entreprise par son numéro de TVA), avec un avertissement
    discret dans l'onglet et le détail ; un refus est dit en clair (R008 adresse, R120, R003, destinataire pas
    inscrit), jamais en JSON ; « en cours » sans bouton, la facture relue après l'envoi, 120 s. Toutes les écritures de
    Factures : `tfaEcrireMagasin` (sans repli sur le cockpit). Le détail corrige le destinataire (VIES), la référence, la
    remarque et le bon de commande des tickets ; la note de crédit change prix, quantité, remise, retire ou ajoute (ne fait
    que réduire) ; remises par produit d'un différé ; les entreprises aux impayés et toutes les factures d'un client ; le
    PDF s'ouvre après « Établir ». La forme d'un identifiant Peppol : `pclPeppol` (une règle pour Clients et Factures).
  - **Clients** : la fiche d'une entreprise montre et change son identifiant Peppol ; « à compléter » (`pclManques`)
    compte rue, numéro, code postal, ville et un identifiant Peppol mal écrit (un absent ne compte plus, audit fonctionnel
    du 04/12/2026 : TF Buddy cherche l'entreprise par sa TVA) ; ses dernières commandes (`recent[]`) ; « Supprimer » ; ses conditions
    (différé, délai, remise) et la remise d'un particulier se changent après la création (`pclConditions`). La fiche d'un
    bureau se modifie entière (bureau, réglages, catalogue `full`/`custom`, offres, sites, départements, contacts,
    personnel, bons, affiche, cartes de bienvenue, brochure). Offres : remise par ligne, heure de l'événement.
  - **Ventes** : modifier une commande garde remises et portions ; une quantité rendue peut être décimale ; le n° de ticket
    se cherche dans TF Buddy ; une tournée a jusqu'à six créneaux par jour ; ses arrêts se réordonnent, se retirent,
    s'ajoutent, prennent l'ordre optimisé (`POST /dashboard/livraison/arrets`) ; la fiche de production d'un bureau ; la
    raison d'une fermeture est obligatoire ; licence et redevances en texte en haut (`/dashboard/barre/alertes`) ; le
    résumé du jour sous le P&L de l'Opérationnel (`/dashboard/caisse/resume-jour` : services et vendeurs ; plus le coût
    matière incomplet ni son « pourquoi » depuis le 18/12/2026, variante A : réglages du réseau, traités au cockpit,
    Complétude ERP › Coût incomplet · TF Buddy, voir `consultant/CLAUDE.md`).
  - **Produits et Production** : le détail En caisse se lit dans `products[0]` ; mouvements (`movement_type`, `direction`,
    filtres, CSV) ; stock à 4 décimales ; tarifs datés, B2B, IT/PL, plusieurs catégories, allergènes, fiche technique ; une
    case vide du modèle prend la proposition de TF Buddy. Le registre de production de TF Buddy, sans doublon : une perte
    dans Pertes (`production/waste`), la Clôture de `/production` clôture aussi le jour dans TF Buddy (raisons et
    événements demandés, sinon rien n'est envoyé), réceptions, corrections, ventes relancées et journal dans Retours. Le
    plan de TF Buddy (paramètres, ressources, recalcul) n'est pas repris : second moteur à côté de celui du cockpit.
  - **Achats** : réclamer part des commandes livrées (plus de repli sur une autre) ; port et minimum des paliers de TF Buddy
    (sous le minimum, la commande reste en demande) ; inventaire scanner par code (`verify-codes`), au manuel le non compté
    passe à 0 ; commandes complémentaires, suivi fournisseur et documents, livraison libre complète, fournisseur libre par VIES.
  - **Mon équipe** : corriger le téléphone et réinitialiser le PIN dans la fiche (le PIN ne fait que passer) ; les personnes
    sans téléphone valide ; la liste d'équipe complète (Carte / Liste) ; une note se modifie et se supprime. Vendre ›
    Concurrence gère les concurrents et corrige les relevés (`src/concurrents_tfb.php`, types du panel).
  - **Frais, Réglages, Boutique, Assistance** : Trésorerie › Frais lit `/shops/{s}/costs` comme le panel, modifie, supprime,
    copie du mois précédent ; mois à venir, jour du mois. Le complément des modèles d'e-mail garde sa mise en forme (liste
    blanche `rglHtmlSur`). `btqBonMagasin` partout dans Boutique et Campagnes. Assistance : Word, Excel, texte, ZIP (type
    lu dans les octets). L'onglet Base de connaissance (`?as=savoir`), ajouté ce jour-là, est retiré le 05/12/2026 (voir
    « Assistance sans la Base de connaissance »).
  - **Frais, la structure de marque** (05/12/2026, Sam ; `shared/src/frais_structure.php`, cockpit : Vérification › Frais
    fixes, `consultant/src/frais_fixes.php`) : quand la marque a publié ses postes, Trésorerie › Frais devient un
    formulaire (`DashFrais.structure`, `frStructure`) : un montant par poste et par mois, la TVA du poste lue (jamais
    choisie), la part du CA hors TVA de chaque groupe face au repère, « à remplir » en rouge et dans « À corriger ».
    `POST /exploitation/frais/poste` écrit avec le compte TF Buddy du magasin seul ; ni ligne libre ni « Ajouter un
    frais » (409 côté serveur), « Copier du mois précédent » reste ; aucune mention d'une correction de la marque. Le
    montant part quand on quitte le champ ou sur Entrée, pas sur `change` (le navigateur l'émet aussi quand un nouveau
    dessin ôte un champ en cours de frappe). Un poste est un type de frais de TF Buddy : une ligne à son type compte
    dans le poste même sous un autre libellé (`ffNomDeLigne` dans `phDetailLignes` et `phLignesPanel` — l'onglet et le
    P&L rangent pareil). Tests : `php consultant/bin/tests_frais_fixes.php`.
  **Lot 4, le confort** (Sam : « let's go » ; captures `lot4-avant-*` / `lot4-apres-*` dans les mêmes dossiers, section
  « Lot 4 » de chaque `LISEZMOI.md`, qui dit aussi ce qui est écarté et pourquoi) :
  - **Factures** : cases et « Télécharger les n (ZIP) » (`POST /dashboard/factures/zip`, `PanelApi::binairePost`,
    Accept-Language sur ce seul appel) ; PDF en polonais et en italien (l'original de TF Buddy) ; une date dans la
    recherche d'Émises.
  - **Clients** : liste B2B triable, recherche par téléphone et e-mail, tranches du panel ; le classement TF Buddy (type,
    secteur, intérêts, départements ; action `attributs`, numéros contrôlés contre les dictionnaires) ; une commande
    s'ouvre sur place (`GET /dashboard/clients/commande`), son ticket dans Caisse › Tickets ; « Reprendre de VIES » (`tva`
    + `vies:1`) ; Analyse B2B avec tendance sur les mois clos et année à part ; offres PDF IT/PL ; fidélité de la société
    dans le tiroir d'un bureau.
  - **Ventes** : une correction rend des unités offertes (`return_allocation`, payées d'abord) ; Corrections filtrées
    (période libre, selon la vente, remboursé en, par) et détaillées ; Contrôle filtré, noté, « Même paiement », Ignorer ;
    Tickets Entreprises / Particuliers. Préparation : payeur, source, ticket, totaux, reçu, fuseau. Commandes : bureaux
    possibles (`office_candidates`). Livraison : codes postaux proposés, filtres des clients des bureaux, VIES dans la fiche.
    Résumé du jour : 1re et dernière vente par vendeur. La première notification urgente en haut. Pas de carte (il faudrait
    la clé Google de TF Buddy ou des tuiles externes).
  - **Produits et Production** : Tarifs montre la marge attendue du réseau (filtre) et, s'il y en a, les prix des
    concurrents ; « Recalculer les coûts » (confirmé, compte du magasin) ; un clic sur un produit ouvre sa fiche
    (`/dashboard/produits/fiche` : photos https de TF Buddy, coût HT et TTC, attributs, compétences, allergènes, fiche
    technique des sous-recettes). Périodes et Pertes : recherche, filtre, tri, total vendu (`total_sold_quantity`).
    Retours : avec activité / tout, recherche, ventes au-delà de cent (`/dashboard/production/ventes`). Modèle : analyse de
    planification (PDF) et planogramme (CSV) de TF Buddy. `recette_produit.php` lit tout par l'API ; la copie SQL des
    tables de TF Buddy et son cache sont retirés (erreur 5 de l'audit).
  - **Achats** : Matières filtrées par source, n° et allergènes ; Tarifs au prix unitaire et à la TVA ; le changement de
    prix d'une notification (`GET /dashboard/achats/lot`, lu seulement s'il est annoncé au magasin, puis `lot-lu`, « J'ai
    pris connaissance ») ; les contacts d'un fournisseur (`contact`, relus avant écriture : TF Buddy ne contrôle pas leur
    magasin) ; Nouvelle commande sur 90 jours, 50 à 300 %, sans dépasser le stock limité du fournisseur ; l'inventaire
    saisi cherché et compté « + colis » ; Réclamations : états en couleur du texte.
  - **Mon équipe et analyses** : la fiche › Compétences et postes change le poste et son niveau, montre compétences
    acquises, manquantes et exigences (`/dashboard/equipe/personne/niveaux` ; TF Buddy n'ouvre `GET /employees/{id}` qu'au
    propriétaire : le compte du magasin d'abord). Vendre › Concurrence : Actifs · À mettre à jour · Inactifs, « Nouveau
    relevé » qui recopie le dernier, qualité et note d'un prix, « Prix comparés » (`/dashboard/concurrents/prix`).
    **L'écart des Prix comparés est recalculé au cockpit** (05/12/2026, décision 16 ; `cnqEcart`) : (mon prix − le moins
    cher) ÷ le moins cher, positif = plus cher ; TF Buddy rend l'inverse (`gap_*`, plus lus). Au-delà de ±50 % : gris,
    « unité à vérifier », et deux moyennes (`kpi.ecartMoyen`, `kpi.ecartMoyenSur`).
    Rapports › **Réseau** (`/dashboard/rapports/reseau`, jamais le classement nominatif) et › **Efficacité**
    (`/dashboard/rapports/efficacite`, valeur estimée × 4,5) ; Jour et Mois mènent à Caisse › Corrections (`cJour`).
    **Le graphique d'une colonne d'Efficacité** (05/12/2026, Sam : « B, ok, a, oui » ;
    `docs/maquettes/demandes-2026-12-05/efficacite-graphique`) : un clic sur l'en-tête d'une colonne ouvre, dans une
    fenêtre, la courbe des 12 derniers mois complets du magasin (bordeaux) et la moyenne du réseau (gris tireté) là où TF
    Buddy la donne (`GET /dashboard/rapports/reseau/mois?du&au` : les `insights` des mois lus de front, `network_avg`
    seul ; en ligne : CA, tickets, panier) ; ailleurs le magasin seul, et c'est dit. Un mois sans chiffre est un trou,
    jamais un zéro ; rien n'est gardé. La case Webshop écrit le montant d'abord, « N retraits · N livraisons » dessous.
  - **Réglages, Boutique, Assistance** : filtres des demandes hors zone, réunions de groupe / individuelles, carte « Le
    magasin » dans Mon profil (`rglFicheMagasin` : liste blanche `dmMagasinDe`, sans banque), tous les fuseaux IANA, le
    dernier créneau tronqué, « Copier les détails pour le support » (Stripe), modèles d'e-mail en polonais, recherche dans
    les restrictions de retrait.
  - **Le téléphone, variante A** (04/12/2026, Sam : « fait comme tu recommandes » ; `docs/maquettes/telephone-pwa/`, section
    « Code ») : au téléphone on lit, à l'ordinateur on écrit, sauf « Payer par carte » et « Déposer » au coffre (la photo d'un
    document ; Sam, 05/12/2026 : exception gardée). Le rond « Plus » (☰, `mbPlus`,
    dashboard.js) ouvre Commandes, Tournées, Bureaux, Produits, Boutique en ligne, Redevances et Demande au bureau (la Base
    de connaissance en est retirée le 05/12/2026), avec un mot en couleur, sans badge (`railCompte`, `/dashboard/barre/alertes`). Produits (Tarifs, En
    caisse) et la Boutique sont en lecture (`lecture: true`) ; Redevances en trois colonnes avec le PDF et « Payer par
    carte » (`mobile: true`), relue au retour. Rien ne change à l'ordinateur ni au serveur ; B, Réglages et `?abo=retour`
    restent à l'ordinateur. Captures `code-A-*.png`.
  - **Renvoyer par Peppol** (04/12/2026, Sam : « je dois pouvoir renvoyer à Peppol », maquette `docs/maquettes/peppol-renvoyer`
    validée : « ok fait le ») : une facture ou une note de crédit déjà remise se renvoie (détail d'Émises « Renvoyer par
    Peppol… », Peppol › Envoyés « renvoyer… »), après une confirmation (« L'entreprise dit ne pas l'avoir reçue », sans elle
    le bouton reste éteint) ; le serveur exige `confirme: true` (sinon 409), « en cours » reste refusé, même contrôle avant
    l'envoi, un refus du renvoi est dit sans changer l'état, sans réponse « issue incertaine ». Le panel TF Buddy ne le
    permet pas ; que TF Buddy accepte un second envoi n'a pas pu être essayé en ligne.
  - **Décidé aussi le 04/12/2026** (`docs/maquettes/trois-decisions/`) : une réclamation sur une ligne pas livrée reste
    plafonnée au commandé (tfb-panel : au livré) ; pas de date libre dans Nouvelle commande (jours de livraison).
  - **Audit fonctionnel et ses bloquants** (04/12/2026, Sam : « un audit complet … comme dans TF Buddy panel », puis
    « corrige les bloquants » ; `docs/audit-fonctionnel-2026-12-04/`, synthèse `LISEZMOI.md`, captures `correctifs/`) :
    - Caisse, Préparation, Livraison (`livEcrire`), Nouvelle tournée, Mon équipe, le prix d'un produit et le
      rapprochement de la Clôture écrivent avec le compte du magasin seul, et le bon : `tfaBonMagasin` puis
      `tfaEcrireMagasin`, le refus par `tfaEchecMagasin` (une session expirée dite comme telle). `achEcrire` / `pclTf`
      ne servent plus à ces écritures.
    - Offres : remise d'une pièce arrondie au centime (comme `toFixed`), puis × la quantité ; le serveur la recalcule
      (`ocRemiseLigne`, `ocCentimes`).
    - Rapports : TVA et net du Jour pris au résumé du CSV du jour ; le Mois montre le brut seul ; CSV à 120 s
      (`tfaBinaire($chemin, $timeout)`). Une période de ventes finie ne se garde pour de bon qu'une fois lue 7 jours
      après sa fin (`shared/src/ventes_garde.php`, `ventesGardeValable` : Analyse produits, `pvMois`, `pvE`, `pvCa`,
      `vsP`, `vsA`, `vsPro` ; `pvL` reste gravé).
    - Liste des prix : toujours les catégories cochées (TF Buddy rend 404 sans elles) ; le prix entier avant les portions.
    - Factures : Peppol sans identifiant (TF Buddy cherche par la TVA) ; payée = `was_paid`, sinon non différée ou date
      de paiement (`facPayee`) ; HT/TVA de `vat_groups` ; montant d'une note = ce qu'elle retire (`facAvoirCredite`).
    - Réglages : `email_type` / `locale` comparés sans la casse ; le `login` n'est plus renvoyé (Mon profil).
    - Achats : listes, dates, fichiers sur `change` seul, la recherche sur `input` ; variation d'un tarif au prix
      unitaire (`achVariation`).
    - Les autres points (« Différent », « Confort » ; `autres/<n°>-<part>.md`, « À décider » dans `LISEZMOI.md`) :
      Mon équipe (`equipe*.php`) écrit avec le compte du magasin seul ; les conditions d'une entreprise (différé,
      remise) par `PATCH /panel/shops/{s}/b2b/clients/{id}`, le délai par `/clients/{id}` ; un identifiant Peppol absent ne
      compte plus dans `pclManques` (sa forme, si) ; une remise d'offre de type 0 est en euros (`ocTypeRemise`) ; l'en-tête des documents composés au
      nom commercial (`representative_name`, `consignor_*`, `doc_magasin.php`) ; `svH` suit `ventesGardeValable`.
    - Les points à décider (Sam : « ok fais tous les points à décider » ; `docs/maquettes/decisions-audit/<NN>-*/`, table
      dans `LISEZMOI.md`) : `PanelApi::http` demande `Accept-Language: fr` aux seules lectures (GET) ; Rapports garde le
      jour et le mois dans l'adresse (`rj`, `rm`) ; Caisse accepte `selon: 'vente'` + `tard` ; Émises ne liste que les
      entreprises ; le délai de paiement d'une entreprise se lit sans s'écrire ; Pertes s'ouvre sur l'original de TF
      Buddy ; un CSV se télécharge (`doc.js`) ; plus de `finalize-export` pour une réclamation produit ; « au plus N »
      d'une réclamation (`GET /fournisseurs/reclamation/plafond`) ; « Livrer à » du bon = la rue du magasin ; Payonic
      (paiement 7) nommé.
  - **Audit complet et ses correctifs** (05/12/2026, Sam : « faire un audit complet et profond … », puis « pour le
    moment effectue tout sauf Stripe » ; `docs/audit-complet-2026-12-05/` : la synthèse, la table des correctifs et les
    points « à décider » dans `LISEZMOI.md`, un rapport par part et ses captures avant / après du banc dans
    `correctifs/`). Rien sur Stripe (part 8 : B1, B10). Ce qui change une règle :
    - **Le CA est celui du rapport de caisse (Z)** : `correction_financials.gross.sales_before_corrections` du
      daily-summary (`resZ`, `resCaAuZ`, `shared/src/resultat.php`), au Jour, à la Semaine, au Mois, à l'Opérationnel et
      à `/resultat-mobile` ; `caSource` dit d'où vient le chiffre, un jour sans Z garde celui de margin-heatmap. L'Année,
      l'Analyse n'y est pas (décision 15). **L'Année et la série au Z** (décision 07, B, codée le 05/12/2026) : le mois clos
      = la somme des `dsJ` (`resZMois`, sinon `sales/kpis`), la série au Z gravé de chaque jour (`vsLireMagasin`, sa
      source comptée) ; la moisson regrave les jours sans `z`, deux années en arrière. **Un jour sans Z se dit** (décision
      09) : `joursSansZ` (`resJoursSansZ`, aujourd'hui exclu), une ligne grise sous le CA du Mois, de la Semaine et de
      l'Opérationnel (`chrResume` q3 : « N jours sans rapport de caisse : chiffre provisoire »). La TVA d'un ticket se recalcule
      (`vpTvaTicket`, `phPartTfb` : TF Buddy écrit « TTC × taux ») ; la valorisation de l'Efficacité est hors TVA.
    - **Frais** : « Ajouter un frais » et « Annuler cet ajout » partent avec le compte du magasin seul (`tfaBonMagasin`
      puis `tfaEcrireMagasin`), sans `id_shop` dans le corps ; sans réponse : « incertain », rien n'est renvoyé.
    - **Un coût de recette incomplet** (`margin_status` COST_INCOMPLETE, `cost_unknown`) sort de la marge et du food
      cost (`apCondense` index 4, `apCoutsIncomplets`, `apTranches2(…, true)`), à l'Analyse et à la page Marketing.
    - **Le CA HT d'une ligne de ventes** (décision 15, variante B, codée le 05/12/2026) : `sales_value` ÷ (1 + la TVA du
      produit), jamais `sales_net` (TF Buddy l'écrit « TTC × taux » : 115 lignes réelles sur 137). Le taux : celui du
      catalogue, sinon celui que la ligne laisse lire (6, 12, 21 %), sinon l'estimation d'avant (`tvaCaHtLigne`,
      `tvaTauxLigne`, `shared/src/tva_ligne.php`). Le même à l'Analyse (`daTaux`, `daMarge`, `tva` par produit lu par
      `margeDe`), à Rapports › Ventes et marge (`rptCaHtLigne`, `rptMargeDe` : le total HT n'est plus celui de l'original
      de TF Buddy, voulu) et au % matière de l'Efficacité (`rptMatiereDe`). `total_cost` ne change pas. Les tranches
      gardées se relisent une fois (`AP_TRANCHE_V`). La page Marketing et l'onglet Développement gardent l'estimation.
      Tests : `php panel/bin/tests_analyse.php`, `php panel/bin/tests_rapports.php`.
    - **Prix d'un produit** : un prix sous la moitié du prix en caisse est refusé (`PXP_PLANCHER`, gardé par Sam le 05/12/2026).
    - **Compte du magasin** : un jeton qui ne dit pas son magasin est refusé comme celui d'un autre (`btqBonMagasin`,
      donc `tfaBonMagasin`) ; la connexion refuse en 409 le compte d'un autre magasin et ne garde pas sa session
      (`tfbmAutreMagasin`) ; le téléphone est complété en +32. Le Contrôle de la Caisse, « Passer en entreprise » (le
      différé et la remise par `PATCH /panel/shops/{s}/b2b/clients/{id}`, plus de délai) et la validation d'une demande
      de bureau passent par ce compte seul.
    - **La garde** (`shared/src/acces.php`) : un magasin qui n'est ni un entier positif ni une chaîne de chiffres, ou
      passé sous une clé voisine (`id_shop`, `store`, `Shop`…), rend 400 « Magasin illisible ». Les réclamations des
      fournisseurs refusent une session de magasin sans `shop` (400) ou pour un autre magasin (403) : `rcRefusSession`.
    - **Jamais de renvoi** : `POST /helpdesk/magasin` ne renvoie plus une demande avec le compte admin (504 « issue
      incertaine » sans réponse) ; `cmAppel` ne refait un essai que pour une lecture ; le changement de PIN, l'e-mail de
      test de la Boutique et la validation d'un bureau disent « issue incertaine » au lieu d'un échec.
    - **Plus de `flatten`** : `?sondeRecette=` et `mfSondeRecette()` sont retirés (`matiere_fiche.php`) ; un test cherche
      `flatten` dans tout le PHP et le JS.
    - **Documents** : sans `X-Document: compose` le PDF servi est l'original, dit sous le titre, sans bascule ;
      l'original se télécharge sous le nom du composé, sans suffixe (décision 12) ; U+00A0 pour les milliers,
      ni « → » ni « ☐ » (Gotham ne les a pas) ; la facture composée a ses colonnes PU HT et Remise.
    - **Écran** : `DashTfb.confirmer()` et `DashTfb.demander()` (`tfb-magasin.js`) à la place de `window.confirm` et
      `window.prompt` ; l'état par la couleur du texte (plus de `.chip` ni de `.tag-warn` pour un état) ; « aujourd'hui »
      et l'heure à Bruxelles (Commandes, Préparation, Production, Supports, la barre) ; une saisie suivie d'un clic ne se
      perd plus (`rendreApres`, `majDependances` : l'état d'abord, le rendu après le geste) ;
      `POST /dashboard/social/ouvrir` (un GET : 405).
    - **Design system, le filtre choisi** (décision 27, 05/12/2026) : `.filter.is-on` en liseré (bordure bordeaux, fond
      `rgba(141,29,44,.05)`, texte bordeaux) dans `global.css` et ses copies (`formation/…/ds.css`, `commercial.css`) ;
      plus d'aplat, il reste à l'action principale. `.db-ong button.on`, `.rc-filtres button.on` et l'application Tâches
      du cockpit gardent leur aplat (Sam, 05/12/2026, devant la planche `27b-filtres-equivalents-lisere` : « C : on laisse tout en aplat »).
    - **Design system, les couleurs en dur de `dashboard.css`** (décision 24, 05/12/2026) : page par page, au jeton
      (neufs dans `global.css` : `--accent-soft`, `--green-soft`, `--veil`, `--shadow-seg`…) ; lots 1 à 4 codés ; les b à ΔE > 2 des lots 2 et 3 au jeton sur l'accord de Sam (05/12/2026, « ok, make it like that » : `planche-lots2-3-suite-a.png` / `-b.png`), sauf l'orange de l'Assistant, les noirs des photos et de la caméra, les cuissons et le vert de la revue, gardés dans `PERMISES` ; les règles mortes `.cqf-x`, `.cqf-d`, `.cqf-c`, `.cqf-fl` retirées ; lot 4 : l'Opérationnel, avec le bleu unique des canaux `--canal-web` pour le webshop et le click & collect (aussi dans `dashboard.js`), le bleu de J−7 `#2F6EA5` gardé (une comparaison, pas un objectif) ; ses b à ΔE > 2 au jeton sur l'accord de Sam (09/12/2026, « oui pour tout » devant `planche-lot4c.png` / `-d.png` : `planche-lot4-suite-a.png` / `-b.png`), le bleu `#1F5F8B` des clients pro à `--canal-pro` (la commande en cours, la facture, la dégustation à `--chart-goal`), la règle morte `.op-fl .pis b.vi` retirée ; gardés dans `PERMISES` l'or de l'objectif atteint, les bleus de J−7 et de la livraison, `#8C1020`, `#2A78D6`, `#1F4E8C`, `#E9EEF6`, et quatre hors des cas de l'accord (`#B8742A`, `#9B1324`, `#9F1424`, `#E9C4C9`, gardés par Sam) ; lot 5 (09/12/2026) : le téléphone, 13 valeurs au jeton, l'en-tête `.mb-hd` passé de son ombre portée au filet `0 1px 0 var(--line)`, le point de la revue à `--stop` ; ses b à ΔE > 2 tranchés par Sam (09/12/2026, « oui pour tout ») : quatre au jeton, trois gardés ; les quatre hors des cas du lot 4 gardés aussi ; le CA pro du téléphone à `--canal-pro`. La décision est close pour `dashboard.css`. Une page faite ne
      garde que le blanc, l'opacité d'un jeton en `rgba()` et ses `PERMISES` : `php panel/bin/tests_couleurs_dashboard.php`.
    - **Les autres feuilles du dashboard (24b)** (09/12/2026, Sam : « oui fais les autres feuilles aussi » ; `docs/maquettes/decisions-audit-complet/24b-autres-feuilles/`) :
      la même méthode, en trois lots sur des feuilles disjointes (A : Mon équipe, Boîte, Coffre… ; B : Catalogue, Commandes, Offres… ; C : Formation, Se former, vidéos,
      barre, aperçu, API et les feuilles sans couleur) ; relevé 349 couleurs, `releve.json`. Le garde-fou `php panel/bin/tests_couleurs_feuilles.php` (règle commune
      `panel/bin/couleurs_commun.php`, aussi chargée par celui de `dashboard.css`) ; les données d'une feuille dans `panel/bin/couleurs_feuilles/<feuille>.php`
      (`lot`, `faite`, `permises`) : un lot n'écrit que les siennes. Lot C codé (22 valeurs au jeton, rendu inchangé sauf le bord des couvertures des manuels, 2 / 255) ;
      laissé pour Sam : le bord d'une couverture au survol (ΔE 2,6). Les règles mortes `.jm-leg`, `.jm-r`, `.jm-c`, `.jm-cl` retirées de `dashboard.css` ; `.ma-bars`
      et `.db-fz .hs` gardées (écrites par `dashboard.js`, par des maquettes). Lot A codé (65 valeurs ; les voiles de Concurrents et de la tournée à `--veil` ;
      `.eqp-alerte` retirée ; compte rendu `lotA.md`), lot B codé (90 valeurs ; le `color-mix` du catalogue remplacé par `var(--i18)`, posé par `catalogue.js` ;
      cinq règles mortes de `marketing.css` retirées ; `lotB.md`). Les 8 b à ΔE > 2 tranchés par Sam (10/12/2026, « Yes », recommandations de `planche-lotA-d.png`, `planche-lotB-c.png`,
      `planche-lotC-b.png`) : au jeton ; le prix barré, la disponibilité et le pied du catalogue rendus à la charte (`--i55`, `--i72`, posés par `catalogue.js`) ;
      le tiroir de la tournée passe au filet. La décision 24b est close.
    - Tests ajoutés : `php panel/bin/tests_planning_sync.php`, `php shared/bin/tests_acces_magasin.php`.
    - **Les décisions** (05/12/2026, Sam : « prends point par point et je dis oui ou non ») : la table est dans
      `LISEZMOI.md` de l'audit ; chaque point accepté a son avant / après dans
      `docs/maquettes/decisions-audit-complet/<NN>-<sujet>/` et n'est codé qu'après son accord.
      - **Opérationnel, 01 (B) et 03, codés le 05/12/2026** : avant la fermeture habituelle (aujourd'hui, Bruxelles), le
        P&L du jour est `provisoire` — frais × part de la journée, personnel des heures faites au planning (`phPartJournee`,
        `phLabourFait`, `shared/src/pnl_ht.php`) ; `net` est ce provisoire. Le CA et les clients du jour viennent du
        rapport de caisse (`m.ca`) sur toute la page, les heures y sont raccordées (`opRaccordHeures`), « lu à » une fois.
- **Vendre › Analyse : le Jour, Tous les produits, l'export PDF** (04/12/2026, Sam : « historique par jour … avec détail
  vente produits », « une vue complète des produits par catégories, CA et marge, food cost … avec export en PDF » ;
  maquette `docs/maquettes/analyse-par-jour`, A, C et D codés, B non fait) : « Jour » en tête des périodes (`per=jour&a=`,
  comparé au même jour de la semaine d'avant, J − 7 ; la frise des 14 jours, un clic ouvre le jour) ; l'interrupteur
  **L'essentiel · Tous les produits** (`an=tous`), pour toute période : famille › catégorie › produit, pièces, CA TTC et
  HT, prix moyen, coût matière, food cost (vert ≤ 40 %, or ≤ 60 %, rouge au-delà, `daZoneFc`), marge brute, part du CA,
  évolution ; une recette sans coût est « coût manquant » et sort du food cost et de la marge ; « Tout replier ». « Exporter
  en PDF » : `GET /dashboard/analyse/document` (`daDocumentHtml`, A4 paysage, `doc_magasin.php`). Aucune lecture nouvelle
  de TF Buddy : `/dashboard/analyse/periode` (API, `apTranches2`). Tests : `php panel/bin/tests_analyse.php`.
- **Assistant IA : l'équipe des agents** (`src/assistant_agents.php`, `public/dashboard/dashboard.js`, 04/12/2026, maquette
  `docs/maquettes/assistant-agents` validée : « V1, 2 gris, 3 règles, 4 ok, code-le », puis « trop de texte sous les
  agents, faire apparaître le texte au survol ») : les douze agents de Troop **remplacent** Mr. Pierre, le Coach, le Coach
  Vente et le Professeur. Une rangée de vignettes (le portrait à l'humeur du jour et le nom, rien d'autre ; au survol, une
  carte : l'humeur, ce qui la cause, ce que l'agent suit), le moins content d'abord ; l'humeur est celle du **magasin** quand
  la mesure de Troop a une ligne pour lui, sinon celle du **réseau**, en gris et dite « réseau : ». Un clic ouvre le
  panneau de l'agent : ses « à faire » pour le magasin, **par règles, sans modèle** (`agtAFaire` : les questions du poste à
  l'humeur 4 ou 5 pour le magasin, trois au plus, la plus basse d'abord ; `AGT_ACTIONS` dit quoi faire et quelle page
  ouvrir, et écarte ce que le magasin ne peut pas faire lui-même), puis la question qu'on lui pose et ses trois questions
  toutes prêtes. Sans agent choisi, l'agent que la question regarde répond (`concerne` de Troop, sinon l'assistant de
  direction), et la réponse dit qui. Le dashboard ne lit jamais `ai_tro_*` : il demande à Troop, de serveur à serveur
  (`trooper/public/trooper/api/boutique.php`, ops `equipe` et `concerne`, jeton `erp_jeton_service`, adresse `tro_api_url`
  d'erp_cles, sinon ce serveur ; chaque demande porte le client et la boutique). Troop muet : les douze agents restent,
  sans humeur. Les moteurs d'avant répondent sous le nom de l'agent : le manuel pour le **Formateur**, les prix, les
  bundles et les objectifs 2026 pour le **Spécialiste vente** (son métier se règle encore au cockpit, Assistant IA › Agents des magasins),
  la fiche du magasin pour les autres. « Ton de l'assistant » est retiré des Paramètres. La clé gardée avec une question
  (`panel_aia_question.coach`, 20 caractères) est l'identifiant de l'agent, coupé (`agtCleGardee`). **Les anciens
  assistants effacés** (18/12/2026, Sam : « n'utiliser que les agents AI connus », « Coder avec les recos » ; maquette
  `docs/maquettes/anciens-agents`) : `AM_COACHS` ne garde que le métier du Spécialiste vente (`vente`), `amPersona` et les
  portraits `avatars/pierre.svg`, `coach.svg`, `vente.png` sont retirés ; une question sans agent n'est plus posée au modèle ;
  les dix autres postes ont le moteur `commun` (`AM_TON_DEFAUT`) ; les questions gardées sous `pierre`, `coach`, `vente`
  se lisent « Avant les agents (jusqu'au 04/12/2026) », une ligne grise en dernier (`amNomGarde`, `amParAgent`) ; les
  vidéos « Les deux coachs », « Le Coach Vente » et « Comparer un prix à la concurrence » sont retirées. Route
  `GET /assistant/magasin/equipe?shop=`. Banc : `docs/maquettes/assistant-agents/banc/banc.php` (un Troop local qui mesure
  sur la production en lecture seule) ; captures `code-*.png`. **L'agent parle à UN magasin** (04/12/2026, Sam) : il ne dit
  jamais « chaque magasin » ni « par magasin » — Troop relit tout texte avant de le rendre (`trooper/CLAUDE.md`, « L'équipe
  d'une boutique »), `agtPersona` le dit au modèle (« votre magasin »), et les tests le vérifient sur les textes du module.
  **Droit sur l'onglet** (04/12/2026, Sam : « le community manager qui demande les posts doit relier directement vers l'onglet
  Créer un post ») : la page d'une règle peut nommer son onglet (`social:publier`, bouton « Créer un post ») ; le bouton
  appelle `allerVers('social', {onglet})`, dit une fois à `reseaux.js` (`S.rxPage`, `racine(…, {page})`) : ensuite le
  franchisé choisit ses onglets. Les onglets des Réseaux sociaux sont aussi dans la case « Aller à une page… »
  (`RQ_ONGLETS`). Captures `creer-post-*.png` (`capturer-creer-post.cjs`).
  **L'humeur sous les pieds** (05/12/2026, Sam : « un blur shadow en dessous de leurs petits pieds avec la couleur de
  l'humeur, visible dès le premier coup ; au survol il grandit de 30 % et l'étiquette de détail devient visible », puis
  « plus léger ») : le portrait est dans un `.ag-p` qui porte la classe de l'humeur (`agCoul`), son `::before` est une
  ombre floue légère (opacité .45) à cette couleur — grise pour l'humeur du réseau, aucune pour un poste pas mesuré. Au
  survol et au focus le `.ag-p` passe à `scale(1.3)` depuis les pieds (la rangée a 26 px au-dessus pour ça), son ombre
  se renforce un peu (opacité .68 : « au survol la couleur devient légèrement moins légère ») et
  l'étiquette `.ag-s` s'ouvre comme avant. Pas d'agrandissement dans la modale, ni sous 900 px, ni sans souris. Captures
  `ombre-*.png` (`capturer-ombre.cjs`).
  **Le rapport d'un agent** (05/12/2026, Sam, devant le tableau des douze fonctions : « Spécialiste vente : les offres,
  rajouter ; Spécialiste marketing : informe sur les promotions en cours et fait un rapport (bundle, promotion, carte de
  fidélité, récurrence des clients) ; Contrôle qualité : suit les notes des contrôles qualité ; Formateur : s'il y a des
  produits en attente de validation de formation ») : `src/assistant_rapports.php`, `GET /assistant/magasin/rapport?shop=&agent=`
  — ce que quatre agents (`AGT_RAPPORTS`, `rapport: true` dans l'équipe) savent en plus des jauges de Troop parce que le
  dashboard le sait déjà : chacun relit sur le serveur la réponse de la page qui porte le sujet (`agrLire` : offres et
  leur suivi sans la boîte, promotions, bundles, cartes, profils déjà lus, contrôles notés du mois, formations continues
  du magasin), aucune table lue ici. Des lignes {libelle, valeur, detail, ton, vue, bouton} et des à-faire de la forme
  d'`agtAFaire`, ajoutés à ceux de Troop. Lu AU CLIC (la fidélité demande des secondes ; le marketing est gardé 15 min,
  `?frais=1`), seuls l'à-faire et le rapport se redessinent (`.ag-d-k` : la question en cours de frappe reste). Une
  source muette : « pas lu », rien d'inventé. Les fonctions affichées ont suivi (« Offres, bureaux, livraison, panier »…).
  **Le Spécialiste vente suit aussi les bureaux et la livraison** (05/12/2026, « rajoute dans le spécialiste des ventes
  tout ce qui a trait au développement bureau, livraison… via les API TF Buddy ») : `agrVenteBureaux`, trois groupes à
  l'écran (`groupe` sur la ligne → un intertitre `tr.g`) — Offres ; Bureaux et entreprises (demandes à valider, hors
  zone, bureaux créés en 30 jours, formulaire d'inscription, bureaux livrés, entreprises actives) ; Commandes et
  livraison (commandes du jour par canal, à livrer et sans tournée, tournées du jour, demain et les bureaux sans
  commande, commandes de bureau de 7 jours face aux 7 d'avant). Tout vient des pages qui lisent TF Buddy par son API
  (`ep_commandes_jour`, `ep_commandes_periode`, `ep_livraison`, `ep_clients_entreprises`), réduit à des COMPTES (aucun
  nom ne sort) ; les demandes de bureau par `bdvLecture` (bureaux_dev.php), qui ne crée rien — `ep_bureaux_dev` ouvrirait
  le formulaire d'un magasin qui n'en a pas. Les tournées et les bureaux ne s'ouvrent qu'au compte TF Buddy du magasin :
  le rapport part avec son en-tête (`lireTfb`), et sans lui ces lignes disent « pas lu · connectez le compte TF Buddy du
  magasin ». Les entreprises et les 7 jours (lents, lents à bouger) sont gardés 15 min (`agrRapport:b2b:<shop>`), le reste
  se relit au clic. À faire : placer les commandes sans tournée (avant les offres), valider les demandes, relier un
  bureau sans site, relancer les bureaux sans commande pour demain (avant 16 h). Les primes B2B et l'analyse B2B n'y sont
  pas : elles se lisent dans les tickets en SQL, pas par l'API. Captures `rapport-specialiste-vente-bureaux-*.png`.
  Pas encore : l'humeur et la phrase de l'agent n'en tiennent pas compte, et l'agent qui répond en conversation ne
  reçoit pas son rapport. Tests `php panel/bin/tests_assistant_rapports.php` ; banc sur les réponses réelles et captures :
  `rapports-banc.php`, `capturer-rapports.cjs`, `rapport-*.png`.
  **Le budget IA du magasin** (05/12/2026, Sam : « mettre la jauge de token disponible (500 euros) par magasins » ; maquette
  `docs/maquettes/assistant-jauge-budget` validée : les questions aux agents comptent, à zéro la question est fermée
  jusqu'au 1ᵉʳ, la jauge dans l'en-tête « Votre équipe aujourd'hui ») : c'est le budget de la boutique chez Troop
  (`trooper/src/boutiques.php` : montré 500 €, le même que « Créer un post » — la boutique porte le numéro du magasin),
  lu et compté de serveur à serveur (`agtBudget`, `agtConso`, ops `budget` et `conso` de `boutique.php`) ; le magasin le
  LIT, il ne le règle pas, et ni le coefficient ni le coût réel ne sortent (`agtBudgetDe`). `GET
  /assistant/magasin/budget?shop=` → `{lu, mois, moisNom, budget, depense, reste, pct, epuise, revient, detail}` ;
  `POST /assistant/magasin` compte chaque question APRÈS l'avoir gardée (réf. `assistant:<n° de la question>`, une fois ;
  une question tombée en erreur après l'appel au modèle compte aussi) et rend `budget` ; épuisé : 402
  `BUDGET_IA_EPUISE` sans appel au modèle. Troop muet : pas de jauge, la question passe. À l'écran (`iaJauge`) : une
  barre fine et « reste 412 € sur 500 € », le montant en or à 20 % ou moins, « Budget IA de décembre épuisé » en
  bordeaux ; le détail (questions, posts écrits, publicité) dans une bulle au survol et au focus ; épuisé, la question
  et les questions toutes prêtes sont fermées, les agents, leurs « à faire », leurs rapports et Mes modèles (sans
  modèle d'IA) restent. Pas de jauge sous 900 px (la fermeture tient). Gestes au banc : `node
  docs/maquettes/assistant-jauge-budget/capturer-code.cjs <banc>`, captures `code-*.png`.
  **Une question sans réponse part au bureau, si le franchisé le veut** (05/12/2026, Sam : « s'il n'y a pas de réponse à
  la question, demander s'il faut la transmettre au helpdesk ; si oui utiliser l'API en place » ; maquette
  `docs/maquettes/assistant-sans-reponse-helpdesk` validée : « ok », « oui déduire ») : `src/assistant_bureau.php`.
  L'agent le dit lui-même (`sansReponse`, dernier champ d'`amSchema` ; la consigne est dans `AIA_CONSIGNES`) ; l'écran
  propose alors « Oui, transmettre au bureau · Non merci » sous la réponse (Bilan et Conversation), et aussi sous une
  question tombée en erreur (pas sous un refus de budget). Il n'envoie jamais seul. `POST
  /assistant/magasin/transmettre {shop, question}` (par `ecrireTfb`) : la question GARDÉE du magasin est relue au
  serveur — aucun texte ne vient du navigateur — et part par l'écriture de « Nouvelle demande »
  (`wr_assistance_demande` : le helpdesk du cockpit, une seule voie vers le bureau). Le sujet se déduit de l'agent
  (`AGB_DOMAINES` : community manager → Réseaux sociaux ; vente, marketing → Ventes ; production, acheteur → Produit ;
  assistant technique → Application ; financier, assistant de direction → Stratégie ; les autres → Activités
  opérationnelles). Jamais deux fois : la question est réservée avant l'envoi (`panel_aia_question.transmis_ref`,
  `transmis_le`, ajoutées au premier appel), un refus net la libère, une issue incertaine la laisse réservée (409
  ensuite : « regardez dans Assistance › Mes demandes »). Après : la référence en vert, « Voir mes demandes › ».
  Tests : `php panel/bin/tests_assistant_bureau.php` ; gestes au banc (la vraie route, le vrai helpdesk simulé) :
  `node docs/maquettes/assistant-sans-reponse-helpdesk/capturer-code.cjs <banc>`.
  **Deux boîtes : l'agent à gauche, son travail à droite** (09/12/2026, Sam : « intégrer le trooper dans l'agent AI du
  dashboard … 1/3 l'agent, 2/3 le résultat de ses travaux » ; maquette `docs/maquettes/assistant-trooper`, B validée :
  « 1 oui 2 B », « ok valide, code-le ») : sous la frise, `iaTroop` dessine la grille `.ag-d.tq` (1fr 2fr, empilée sous
  1180 px). À gauche (`iaTqAgent`), l'agent : son portrait et sa phrase (sans agent : « Votre équipe »), le fil de la
  conversation (`iaTqFil`), ses questions toutes prêtes, la saisie avec le micro. À droite (`iaTqResultat`), trois
  onglets : « Sa réponse » (le Bilan, `iaReponse`), « À faire · N » (ouvert à l'arrivée sur un agent, Sam : « 2. à
  faire ») et « Son rapport » (le rapport de `AGT_RAPPORTS`) ; seuls l'à-faire, le rapport et leur compte se redessinent
  (`.ag-d-k[data-part]`). Mes modèles reste dessous. **La voix et le micro** (Sam : « 3 oui », la voix ElevenLabs de
  Troop, comptée) : `src/assistant_voix.php` relaie à Troop — `POST /assistant/magasin/voix {shop, question}` (la partie
  parlée de la réponse GARDÉE, relue au serveur, `agvTexte` : le résumé sans `[[…]]`, 400 caractères, op `voix_agent`, avec
  l'humeur du jour de l'agent qui a répondu, `agvHumeur` : 10/12/2026, Sam : « Humeur » — op `equipe` de Troop, celle du magasin sinon
  du réseau, retrouvée par la clé gardée ; Troop muet ou agent absent : 3 ; Troop crie en H5),
  `POST /assistant/magasin/ecoute {shop, audio, type}` (base64 contrôlé, 4 Mo au plus, op `ecoute` : le texte va dans la
  saisie, jamais envoyé seul). « Écouter » sous une réponse, une seconde pression l'arrête ; le micro enregistre 60 s au
  plus. Payées au budget du mois de la boutique chez Troop (`trooper/CLAUDE.md`), au prix d'ElevenLabs × le coefficient ;
  la jauge les compte (« Voix et écoute »). Budget épuisé (402) : ni « Écouter » ni micro, et la phrase de fermeture
  au-dessus de la saisie. Troop muet : 503, l'écrit reste. Tests : `php panel/bin/tests_assistant_voix.php` ; gestes au
  banc : `node docs/maquettes/assistant-trooper/capturer-code.cjs <banc>`, captures `code-1..3-*.png`. Le micro attend
  l'autorisation sans second micro, quitter la page (ou changer de magasin) coupe micro et voix sans rien envoyer
  (`iaCouper`), « Écouter » ouvre le son dans le clic (iPad) ; ces gestes et ceux du cockpit (tiroirs dans la partie
  visible, Moteur rouvert, Précédent) : `node panel/bin/gestes_assistant_trooper.cjs <banc> 'troop_s=…'`, à la main.
  **L'équipe repliée quand un agent est ouvert** (10/12/2026, Sam : « quand je suis occupé avec un agent, pour gagner de la place,
  faire un drop down des assistants » ; maquette `docs/maquettes/assistant-equipe-menu`, « Frise et grille ») : sur la page, dès qu'un
  agent est ouvert, la rangée devient une barre (`iaEquipeBarre`) — l'agent ouvert (portrait, nom, humeur, ▾), les onze autres en
  petit (un clic change d'agent), le lieu de la mesure, la jauge ; le bouton déroule l'équipe sur trois colonnes, le moins content
  d'abord (`iaMenu`, ouvert et fermé dans le DOM sans redessiner : la frappe reste ; ← → ↑ ↓, Entrée, Échap, clic à côté) ;
  « Voir toute l'équipe en grand » rend la rangée. Choisir n'enlève jamais l'agent ouvert (`data-iachoisir`). Sous 1180 px ni
  frise ni lieu, deux colonnes. Fenêtre et téléphone inchangés ; rien au serveur. Gestes au banc :
  `node docs/maquettes/assistant-equipe-menu/capturer-code.cjs`.
  **Assistance sans la Base de connaissance** (05/12/2026, Sam : « retirer cette page, n'a plus lieu d'être », « rien ne
  la remplace » ; `docs/maquettes/assistance-sans-base-connaissance`) : l'onglet, son écran, son entrée au rond « Plus »
  et dans « Aller à une page… » sont retirés ; `?as=savoir` ouvre Mes demandes. `GET /dashboard/assistance/savoir`
  répond une liste vide (`retire: true`) sans lire TF Buddy, pour un onglet du navigateur pas rechargé : **à retirer à
  la livraison suivante**. Rien n'est effacé dans TF Buddy.
  **Chaque agent à son poste, et le community manager prépare des posts** (09/12/2026, Sam : « l'agent doit être capable
  de créer des posts en nombre et de les poster », « bloqué sur le shop en question et les directives de la marque »,
  « les agents doivent rester dans leur spécialisation, sinon transfert vers un autre agent », « un magasin ne peut
  influer sur les règles des agents », « les actions n'engagent que des actions ou fonctions spécifiques des agents » ;
  maquette `docs/maquettes/assistant-cm-posts` validée : « oui c'est bon ») :
  - **Les fonctions d'un agent** : `AGT_FONCTIONS` (quel agent a quels écrans) et `AGT_ECRANS` (le bouton et la page de
    chacun) dans `src/assistant_agents.php`. Le serveur ne laisse sous une réponse que les boutons du poste qui répond
    (`amReponseDe` : l'écran d'un autre poste devient « aucun », chaque priorité gardée reçoit `action {bouton, dest}`) ;
    « Voir mes produits » n'est plus à personne. Un écran ajouté : à la FIN d'`AM_ECRANS`, puis dans les deux tables.
  - **Le transfert** : l'agent dit `autrePoste` (champ ajouté à la FIN d'`amSchema`) quand la question n'est pas de son
    métier ; le serveur pose alors la question UNE fois au collègue (`amRepondre`, `agtCollegue` : jamais deux
    transferts ; un collègue absent de l'équipe du magasin : la question est dite sans réponse, l'écran propose le bureau), la garde sous le nom de celui qui répond et rend `passe {de, phrase}` : l'écran écrit en tête de la
    réponse qui a passé la question (`.ia-passe`). Une question passée coûte deux appels au modèle (le premier compté
    à la référence `assistant:<n°>-passe`).
  - **Les règles sont celles de la marque** : `agtCadre` (dans `agtPersona`) dit au modèle ses fonctions, les autres
    postes, et qu'un magasin ne change pas ses règles (« Ça, je ne le fais pas… ») ; les gardes sont au serveur, pas dans
    le prompt : boutons filtrés, posts composés par le Marketing, règles lues (`agpReglesTexte`), jamais réglées d'ici.
  - **Les posts, sur place** (`src/assistant_posts.php`, le bloc `IAP` / `iaPosts*` de `dashboard.js`) : « Préparer mes
    posts » (`fn:posts`, une destination qui n'ouvre pas de page : `agAller`) ouvre sous les à-faire du community manager
    (l'onglet « À faire » de son travail, sur la page ; les propositions sont « Sa réponse ») le calendrier des trois semaines (jours fermés par le réseau, quota de chaque semaine, 9 posts au plus) et une idée
    facultative ; l'agent propose un post par jour, au texte et au visuel des modèles de la marque (aucun texte libre,
    rien du navigateur n'entre dans un post : seuls `AGP_CHAMPS` repartent) ; « Une autre idée », « Retirer », puis
    **« Programmer les N posts » : le clic du franchisé, pour tout le lot — l'agent ne programme jamais seul**. Le modèle
    peut demander un lot (`posts {nombre, idee}` de sa réponse, community manager seulement) : le serveur choisit les
    jours (`agpJours`), l'écran propose, rien ne part sans le clic. Tout passe par le Marketing, de serveur à serveur
    (`mar_api_url`, `erp_jeton_service` ; `/integration/franchise/{calendrier, propositions, posts}`, `marketing/app/api/social/src/agentboutique.php`,
    l'application Marketing) et par les règles de « Créer un post » (quota, heures, remise, validation du
    réseau : « À valider » se dit « Envoyé au réseau, à valider »). Sans réponse à la programmation : 504 « issue
    incertaine », rien n'est renvoyé ; une erreur du Marketing pendant la programmation aussi (un post déjà programmé est
    reconnu au même jour, même modèle, même produit : `deja`). Un à-faire qui lance la fonction garde une page dans `vue`
    (« Créer un post », pour un onglet pas rechargé) et la nomme dans `fn` (`agtFnDe`) : jamais de `vue` en « fn: ». Au téléphone on lit : « à
    l'ordinateur ». Routes `GET /assistant/magasin/posts?shop=`, `POST /assistant/magasin/posts/propositions`,
    `POST /assistant/magasin/posts/programmer`. Le Marketing doit porter ses trois routes, sinon l'écran dit « mise à
    jour à déployer ».
    **Le visuel de chaque post** (10/12/2026, Sam : « Coder A en 4:5 », maquette `docs/maquettes/posts-visuels-trooper`) :
    dessiné par le Marketing au dessin de Trooper, en 4:5 (sa photo du webshop détourée, la pastille du prix, le bandeau,
    l'adresse ; un événement : la façade du magasin), sans modèle d'IA ; rien à changer au cockpit (`.ia-post img` est en 4:5).
  - **Les affiches** (10/12/2026, Sam : « pourquoi il ne crée pas les visuels comme dans /trooper ? fusionner avec
    vue=social » ; maquette `docs/maquettes/cm-visuels-reseaux`, « Oui code-le ») : `src/assistant_affiche.php`. Le
    community manager remplit `affiche {format: aucune|a4|a3|a1, demande}` (ajouté à la FIN d'`amSchema`, consigne dans
    `agtCadre` ; un autre agent : « aucune », la demande lui est passée) ; l'écran la fait composer :
    `POST /assistant/magasin/affiche {shop, question}` — la question GARDÉE est relue (rien du navigateur), Troop compose
    (op `affiche`), l'affiche est gardée avec la question (`panel_aia_question.affiche`, `affiche_le`, ajoutées au premier
    appel) : jamais payée deux fois, réservée pendant la composition (409, repris après 6 min). Fichiers :
    `GET /assistant/magasin/affiche/fichier?shop&question&f=pdf|png&format=` (le numéro chez Troop est celui gardé, les
    octets contrôlés). Au budget IA du mois (« Affiches » dans la jauge). Rien n'est imprimé ni publié ; au téléphone,
    « à l'ordinateur ».
    **« En faire un post »** (10/12/2026, Sam : « Oui code comme dessiné », question 3 de la maquette) : sous l'affiche,
    avant « Une autre version », seulement si le réseau ouvre « Avec Trooper » (le Marketing le dit : `affiches.ouvert`
    du calendrier ; fermé, pas de bouton, et 403 `ferme`). `POST /assistant/magasin/affiche/post {shop, question}` :
    Troop décline l'affiche gardée en post 4:5 (1080 × 1350) et écrit trois textes (op `affiche_post` ; les langues sont
    celles du Marketing, le néerlandais d'abord en Flandre), au budget IA (« Affiches ») ; gardé avec la question
    (`panel_aia_question.affiche_post`, `affiche_post_le`) : jamais payé deux fois, réservé pendant la composition (409,
    repris après 6 min). Le franchisé choisit un texte (rien à taper) et un jour du calendrier des posts ;
    **« Programmer ce post » est son clic, l'agent ne programme jamais seul** :
    `POST /assistant/magasin/affiche/programmer {shop, question, texte: 0..2, jour}` — le serveur prend le PNG chez Troop
    et le texte gardé (rien du navigateur, ni visuel ni texte), puis `POST /integration/franchise/affiches` du Marketing
    (« Avec Trooper », ses règles : quota, heure, réseaux, validation), clé `affiche:<n° Troop>` : **jamais deux posts par
    affiche**. Gardé dans `post_prog`, `post_prog_le` ; une seconde demande rend le même (`deja`). Sans réponse : 504
    « issue incertaine », la réservation reste 6 min, rien n'est renvoyé (ensuite le Marketing reconnaît la clé). Après :
    « Programmé lundi 14 décembre à 11:00 · Facebook et Instagram » en vert, le quota dessous, « Voir dans Réseaux
    sociaux › ». Le fichier : `…/affiche/fichier?…&f=post` (PNG). Le Marketing sans `affiches` : « mise à jour à déployer ».
    Gestes au banc : `node docs/maquettes/cm-visuels-reseaux/capturer-post-code.cjs <banc> <sortie>`, captures `code-5..9`.
    **Réseaux sociaux devient l'onglet du community manager** (`iaRxPlacer`) : l'espace boutique (`#db-reseaux`, hors de la
    page : un cadre déplacé se recharge) se pose en absolu sur la place de l'onglet, et se cache sans se recharger hors de
    lui. Au bureau, `?vue=social`, le rail et `allerVers('social', {onglet})` mènent à Assistant IA › Community manager ›
    Réseaux sociaux (l'onglet demandé gardé) ; assistant pas ouvert pour le magasin, ou téléphone : la page d'avant.
    Tests : `php panel/bin/tests_assistant_affiche.php` ; gestes au banc :
    `node docs/maquettes/cm-visuels-reseaux/capturer-code.cjs <banc> <affiche.png> <affiche.pdf>`.
  - **Les posts prêts : produits, variations, calendrier, post ou dark post** (10/12/2026, Sam : « bouton générer plus de
    variations (fond rouge, …) », « créer des posts suivant … les produits de la gamme actuelle (période) ou campagne
    commerciale ; ensuite prendre le calendrier, un clic sur le jour, choisir le post et paramétrer », « mettre dans le
    drawer (post ou dark post) juste avant la validation » ; maquette `docs/maquettes/posts-variations`, « Code A as
    drawn ») : « Préparer mes posts » (`fn:posts`, `agAller` → `ipvOuvrir`) ouvre dans « Sa réponse » du community manager,
    sur la page seulement (pas au téléphone), le bloc `IPV` / `ipv*` de `dashboard.js` (`.ipv-*` de `dashboard.css`) :
    1. les produits de la gamme en cours et des campagnes du réseau, **rien d'autre**, cochés, 1 à 3 variations ;
    2. les posts prêts (sans IA : un modèle du réseau × un fond, le texte du modèle), un fond d'un clic (Crème, Ruby,
       Abricot, Noir : une case de couleur, le post redessiné par le Marketing), « Retirer », « Plus de variations » ;
    3. le calendrier : un clic sur un jour ouvert, on choisit le post prêt, il est relu à ce jour-là ;
    4. le tiroir du post posé : modèle, produit, promotion, texte (lu), visuel et fond, heure et réseaux, puis **post ou
       dark post en dernier** (les options et le budget de Troop) ; « Annuler » rend l'état d'avant, « Mettre au … ».
    « Programmer les N posts » est le clic du franchisé (`POST …/posts/programmer`, les champs d'une proposition seuls :
    `fond`, `fb`, `ig`, `type`, `pub` ajoutés à `AGP_CHAMPS`). Un dark post (`type: dark`) : Facebook seul, jamais sur le
    mur, compté au quota, suit la validation, lancé à son heure par le Marketing comme une publicité du compte du réseau,
    au budget du mois de la boutique. Routes du relais : `GET /assistant/magasin/posts/produits`, `POST …/posts/prets`,
    `POST …/posts/apercu`, `GET …/posts/pub` (`src/assistant_posts.php` → `/integration/franchise/{produits, prets,
    apercus, pub-options}` du Marketing). « Créer un post » reste ouvert à tout produit ; l'ancien lot de l'agent
    (`iaPostsOuvrir`, un post par jour, une idée) reste pour les lots que le modèle demande. Pas de photo déposée (donc
    pas d'événement), pas de texte libre, pas de story (le visuel est en 4:5). Gestes au banc : `node
    docs/maquettes/posts-variations/capturer-code.cjs <banc> <rendus>` (visuels du vrai dessin, `banc/rendre_code.php`),
    captures `code-1..6-*.png`.
    **Le dark post en euros payés à Meta** (12/12/2026, Sam : « max 5 euros par jour par post (avec un plafond de 200 euros par
    mois) », « en euros payés à Meta » ; maquette `docs/maquettes/pub-euros-meta`, « Oui code la maquette ») : dans le tiroir, un
    montant par jour et une durée (`ipvPubGrille`, cases `data-ipvpubj` / `data-ipvpubd` ; ceux du réseau, réglés chez Troop et lus
    par `…/posts/pub` → `grille`), le total, puis « Budget pub de <mois> : reste X sur 200 € » et sa barre (déjà engagé, les autres
    dark posts posés au calendrier, celui-ci) ; une case qui n'a pas d'option de Troop (au-delà de ce qui reste) est éteinte et dit
    pourquoi. À part du budget IA : la jauge du magasin ne compte plus cette pub. Le magasin choisit dans les bornes, il ne les
    règle pas. Un onglet pas rechargé (sans `grille`) garde la liste d'options. Gestes au banc : `node
    docs/maquettes/pub-euros-meta/capturer-code.cjs <banc> <rendus>`, captures `code-5-dark.png`, `code-6-dark-petit.png`.
    **Les six mises en page** (10/12/2026, Sam : « Coder les six » ; maquette `docs/maquettes/posts-gabarits`) : Vitrine,
    Plein cadre, Le prix, Deux tons, La gamme, L'étiquette (L'arche jusqu'au 11/12/2026 ; `SOC_VA_MISES` du Marketing, `AGP_MISES` du relais). Cochées à
    l'étape des produits (toutes par défaut, `mises` de `…/posts/prets`), un schéma par mise en page sur chaque post et dans
    le tiroir (« Visuel ») : un clic redessine ; « Plus de variations » change la mise en page et le fond (clé
    `modele|produit|fond|mise`). **« La gamme »** : un post pour deux ou trois produits cochés d'une même gamme ou campagne,
    au modèle du réseau `fp-gamme` (texte du réseau ; ni Troop, ni le kit, ni « Créer un post ») ; la proposition porte
    `produits`, le Marketing vérifie la source. Gestes au banc : `node docs/maquettes/posts-gabarits/capturer-code.cjs
    <banc> <rendus>`, captures `code-1..6-*.png`.
    **Avec ou sans prix, les promotions du réseau** (11/12/2026, Sam : « un toggle avec ou sans prix », « les promotions
    liées avec les produits », « B L'étiquette », « Coder avec tes choix » ; maquette `docs/maquettes/posts-prix-promos`) :
    un interrupteur « Prix » sur chaque post (`sansPrix`, éteint pour un modèle au prix) et « Prix sur les visuels » pour
    le lot (« Le prix » est alors écartée) : ni prix au visuel ni phrase du prix dans le texte. Les promotions du réseau
    (TF Buddy, lues par le Marketing ; seul leur numéro passe le relais, `agpPromo`) : sous chaque produit, un post de plus
    « avec la promotion » par produit qui en a une (interrupteur, allumé par défaut ; au premier jour où elle vaut,
    `jourApercu`), et sur chaque post le menu « Promo ▾ » (« Aucune promotion » d'abord ; hors du jour du post : éteinte) ;
    un modèle à remise ou à prix passe au modèle à promotion (`fp-offre`), « Aucune promotion » rend le modèle d'avant.
    Le Marketing relit tout (dates, mention, offre du post). Gestes au banc : `node
    docs/maquettes/posts-prix-promos/capturer-code.cjs <banc> <rendus>`, captures `code-*.png`.
    **Le texte des posts en promotion** (11/12/2026, Sam : « Oui, bandeau jusqu'au », « Halle toujours tout en
    néerlandais » ; `docs/maquettes/posts-texte-promo`) : une promotion déjà commencée dit « jusqu'au … » au texte et au
    bandeau, une promotion sans dates n'a plus de période inventée, le libellé finit par un point et la mention ne répète
    pas les dates ; une promotion dont le cadeau est un autre produit ne se propose que sur lui ; à une boutique flamande
    (Halle), texte et pastille en néerlandais, publiés en néerlandais seul. Tout au Marketing ; ici, la carte garde ses
    lignes (`.ia-post .t`, `pre-line`).
    **Rien d'inventé : les promotions et les menus de TF Buddy** (11/12/2026, Sam : « ne pas inventer de promotions »,
    « seulement celles dispo dans TFB », « tu peux rajouter les menus si un des déclencheurs est dans le produit
    sélectionné » ; maquette `docs/maquettes/posts-promos-tfb`, « Coder et mettre en ligne ») : les variations ne tirent
    plus de modèle à promotion propre (« Promotion en % », « Offre spéciale ») ; une promotion vient de TF Buddy, ou rien.
    Les menus dont le produit est un déclencheur (lus par le Marketing, `menus` du produit, seul leur numéro passe le
    relais : `AGP_CHAMPS`, `agpMenu`) : « 1 menu TF Buddy » sous le produit, un post de plus avec le menu (même interrupteur
    que la promotion, `menus` de `…/prets`), la section « Menus TF Buddy » de « Promo ▾ » (l'un retire l'autre ; « Sans
    promo » éteint sans promotion ni menu). Le tiroir n'a plus de remise ni d'offre à taper : « Promotion ou menu de TF
    Buddy » (une liste, `p:` / `m:`), et ses modèles sont ceux sans promotion propre. Le brief : « Une promotion ? » liste
    ce que TF Buddy a pour les produits choisis (une promotion qui commence après les posts est grisée ; rien : « Pas de
    promotion ni de menu en ce moment pour ces produits. ») et « Celles de TF Buddy, au jour de chaque post » ; le brief
    part avec `promo: non|reseau|promotion|menu`, `promoId`, `promoNom` (`agpBrief` : remise / offre d'un onglet pas
    rechargé → `reseau`). « Les promos du réseau » (l'ancienne « promo de la semaine ») s'éteint quand il n'y a rien. Les
    jours d'un menu ne se vérifient pas (route pas publique) ; son prix est relu à chaque aperçu. « Créer un post » des
    Réseaux sociaux garde sa remise tapée. Gestes au banc : `node docs/maquettes/posts-promos-tfb/capturer-code.cjs <banc>
    <rendus>`, captures `code-1..5-*.png`.
    **Un autre produit : le webshop du magasin, par la liste, le chat et le brief** (12/12/2026, Sam : « si c'est en web
    shop c'est dans la gamme », « code liste, chat et brief et mets en ligne » ; maquette `docs/maquettes/posts-autres-produits`) :
    les produits **au webshop du magasin** se mettent en avant comme ceux de la gamme (pas de validation de plus ; les
    règles de « Créer un post » restent). Le Marketing les rend en sources `type: webshop` (une par groupe de catégorie,
    `nombre`, chaque produit son `rang` de vente sur 28 jours, lu par l'API de TF Buddy et gardé 6 h ; `meilleures` : les
    plus vendus) et accepte `gammes` à `…/prets` (trois au plus : un post « La gamme » avec les 3 plus vendus d'une
    catégorie entière). **La liste** : sous la gamme, « Un autre produit » (vos 6 meilleures ventes d'un clic, les
    catégories, « Chercher un produit… », « Toute la catégorie » ; par défaut seuls la gamme et les campagnes sont cochés).
    **Le chat** : le modèle remplit `produits {noms, prix: inchange|avec|sans}` (ajouté à la FIN d'`amSchema`, community
    manager seulement) ; le serveur rapproche les noms des produits du magasin (`amProduitsDemandes`, `agpComprendre` :
    même nom, sinon tous les mots, les plus vendus d'abord ; rien d'inventé) et rend `produits` : trouvés (cochés à droite,
    « Demandés dans le chat »), à choisir (plus de trois : les trois plus vendus et « Toute la catégorie », sauf si deux
    catégories sont à égalité) ou introuvables ; une réponse qui ne coche rien garde ce que le chat avait coché. **Un nom mal orthographié** (12/12/2026, Sam : « canneloni » n'était pas trouvé) : rien au même nom ni avec tous les mots, le serveur prend les produits (ou la catégorie) au nom proche (`agpProche` : lettres doublées ignorées, une faute, deux dès 7 lettres ; un mot de moins de 4 lettres doit être le même), marqués `proche`, et le fil le dit (« « canneloni » : j’ai compris « Cannelloni ricotta », coché à droite », un clic le retire) ; « Chercher un produit… » suit la même règle (`ipvProche`). **Leurs promotions et leurs menus** (12/12/2026, Sam : « pas été récupérer tous les bundles ou promotions liés au produit ») : un produit du webshop dit, comme un produit de la gamme, ses promotions du réseau (bundles compris : **lues dans l'API des promotions de TF Buddy à chaque fois, et là seulement** — Sam, 12/12/2026 : « il faut à chaque fois et uniquement aller chercher dans l'API TF Buddy promotion » ; plus de cache, toutes les pages de chaque liste (`socPromoPages` : la 2e page de « X acheté → Y » manquait, et les Cannelloni de Halle avec elle), les fiches lues 8 à la fois (`Tfb::getPlusieurs`), une lecture par demande —, rapprochées de chaque produit) et ses menus (seuls les produits « avec menu » du webshop, 34 sur 249 à Halle ; gardés 6 h par boutique, 20 lectures au plus par ouverture : `sfAbMenusWebshop`) — dans la liste, le chat, le brief, et le post de plus « avec la promotion ou le menu ». **Tout ce qui est lié au produit** (12/12/2026, Sam : « il doit montrer tout ce qui est lié au produit (menu, promotion, campagne, illustration) », maquette `docs/maquettes/posts-tout-du-produit`, « 1 oui 2 non 3 clic ») : sous la carte de chaque produit, dans le même cadre et **toujours ouvert** (12/12/2026, Sam : « always open it », maquette `docs/maquettes/lie-toujours-ouvert`, « Coder et mettre en ligne » : plus de bouton « Tout ce qui est lié › » ; les illustrations de chaque produit montré se lisent à l'affichage, trois à la fois, `ipvIllusFile` ; une date d'une autre année que l'année en cours porte son année, `ipvAn`), ses promotions (celle qui commence après les posts en gris), ses menus, la gamme et les campagnes où il est (dites, jamais postées), ses illustrations (la photo du webshop, la médiathèque de TF Buddy, le dessin du catalogue ; `GET /assistant/magasin/posts/illustrations`) et ce que cela donne en posts ; un clic sur une illustration la prend pour les posts de ce produit (`illus`, une clé relue par le Marketing, `sfAbIllusPhoto` : une image d'une autre boutique n'est jamais dessinée), les posts déjà prêts ou posés sont redessinés. **Un post par promotion** (12/12/2026, Sam : « si le produit a une ou des promotions ou des bundles, propose une visualisation de chaque », maquette `docs/maquettes/posts-chaque-promo`, « Coder et mettre en ligne » : menus aussi, quatre au plus) : chaque promotion et chaque bundle qui vaut au calendrier des posts (21 jours), la plus proche d'abord, puis chaque menu, a son post (son fond, sa mise en page, l'aperçu au premier jour où elle vaut) ; quatre au plus par produit (`SF_AB_PROMOS_PAR_PRODUIT` du Marketing, `ipvPostsPromo` de l'écran), les autres restent dans « Promo ▾ » ; l'écran les compte et les nomme (« 3 posts de plus : Bûche chocolat (2+1, Bûche + 2 cafés, −15 %) », un bundle par son nom). **Un produit sans photo** (12/12/2026, Sam : « code le sans photo et mets en ligne », maquette `docs/maquettes/posts-sans-photo`) : ni photo du webshop, ni dessin du catalogue (la bulle décorative ne compte pas), ni image dans la médiathèque de TF Buddy — le Marketing le marque `sansPhoto` (`sfAbSansPhoto`, la médiathèque gardée 6 h si elle a une photo, 5 min sinon) et ne lui fait pas de post ; dans le chat, l'agent le dit en une phrase (« Je n'ai pas de photo de « X »… Ajoutez une photo dans la médiathèque de TF Buddy, puis redemandez-le-moi. »), rien n'est coché ; dans la liste et le brief, il est en gris « pas de photo », pas cochable. **Une promotion qui offre un autre produit** (12/12/2026, Sam : « gros bug … il y a une promotion sur les cannellonis », puis « un choix en dessous du post … soigner le détourage, avec ou sans pastille en options », maquette `docs/maquettes/promo-cadeau-produit`, « Coder et mettre en ligne ») : « 2 cannellonis achetés = 1 baguette offerte » se dit désormais AUSSI sur ce qu'on achète (la règle du 11/12 ne la gardait que sur le cadeau) : « +1 baguette offerte », « +1 stokbrood gratis » à Halle, jamais « 1 offert » seul ; la carte du produit et « Tout ce qui est lié » disent la phrase et le cadeau. Sous chaque post qui a une telle promotion, une rangée (`ipvCadeauRang`, aussi dans le tiroir) : « Le cadeau en photo » (le cadeau détouré à côté du produit, s'il a une photo) et « Pastille », allumés par défaut, un clic redessine (`sansCadeau`, `sansPastille` dans `AGP_CHAMPS`, vrais seulement) ; sans pastille, le cadeau est dit sous le nom. Le reste au Marketing (`sfPromoCoteAchat`, `socVaAvecCadeau`). Rendus du vrai dessin : `code-rendus.jpg`. **Le
    brief** : « Les produits » a la même ouverture (la gamme du moment, vos meilleures ventes, une catégorie — ses 12 plus
    vendus —, « Choisissez pour moi » : la gamme et les meilleures ventes ; ou l'écrire en bas : le chat l'ajoute au brief).
    Gestes au banc : `node docs/maquettes/posts-autres-produits/capturer-code.cjs <banc>`, captures `code-1..6-*.png`.
  - **Le brief des posts** (10/12/2026, Sam : « ça doit être un vrai community manager qui demande via l'assistant ce que
    le franchisé veut, quel est le but », « on devrait aussi pouvoir avoir quelques templates » ; maquettes
    `docs/maquettes/assistant-cm-brief` et `posts-modeles`, « Code avec les recos », « Six modèles en 4:5 ») : le bloc
    `IAB` / `iab*` de `dashboard.js`. Le community manager demande, à gauche, une question à la fois : le but (six,
    `AGP_BUTS` ; il décide des jours, `AGP_BUT_JOURS`), les produits (la gamme en cours et les campagnes du réseau,
    « Choisissez pour moi »), le prix (avec ou sans : sans, le Marketing retire le prix du texte et la pastille), une
    promotion (les bornes et les offres des modèles du réseau), combien et quand (1 à 3 semaines, 1 à 3 par semaine), le
    style (les mises en page en 4:5, toutes sauf « La gamme », « au choix de l'agent » par défaut). **Fusionné avec les six
    mises en page d'en ligne** (11/12/2026, Sam : « fusionne avec ce qui est en place », « comme maquette supplémentaire ») :
    des six modèles de la maquette `posts-modeles`, La sélection, La promotion, Le mot du boulanger et Le rendez-vous
    s'ajoutent à `SOC_VA_MISES` (dix, `AGP_MISES` ; chacune son fond conseillé), « En vitrine » et « Plein cadre » sont
    celles d'en ligne ; un post porte `mise`, plus `style`. À droite, le brief se remplit
    (« changer » sur chaque ligne), puis le nombre de posts = rythme × semaines borné par les places du quota
    (`agpBriefJours` au serveur, `iabCalcul` à l'écran, le serveur fait foi). On part d'un modèle : ceux du réseau (réglés
    au Marketing, lus par le calendrier), une campagne du réseau, ou **Mes modèles** du magasin
    (`src/assistant_briefs.php`, table `panel_aia_brief`, 12 au plus, `GET|POST /assistant/magasin/posts/briefs`).
    « Proposer les N posts » envoie le brief à `…/posts/propositions` (`genre: proposer`, `brief`, la réponse porte
    `calcul`) ; les posts gardent `mise`, `autres`, `sansPrix` (`AGP_CHAMPS`), le brief est rappelé, « Changer le
    brief ». Une demande de posts du modèle ouvre le brief (plus de lot d'office sur la page) ; « Préparer mes posts »
    garde les posts prêts avec un lien vers le brief. Un Marketing sans brief : « mise à jour à déployer ». Les photos
    des posts viennent d'abord de la Médiathèque de TF Buddy (Marketing, `mediateka.php`). Le texte libre n'est pas lu.
    Tests : `php panel/bin/tests_assistant_briefs.php` ; gestes au banc :
    `node docs/maquettes/assistant-cm-brief/capturer-code.cjs <banc> <rendus>`, captures `code-0..4-*.png`.
    **Des modèles lisibles** (12/12/2026, Sam : « cette partie est illisible … dire directement de quoi il s'agit (nom du menu,
    ce qu'il a demandé ou nom de promotion) » ; maquette `docs/maquettes/modeles-lisibles`, « Coder la maquette ») : chaque carte
    de « Partir d'un modèle » dit d'abord, en noir, de quoi il s'agit (`iabQuoi`) — la promotion ou le menu de TF Buddy par son
    nom (« jusqu'au … » une fois commencée), la gamme, les produits demandés par leur nom ; l'agent qui choisit : « Parmi
    <gamme> et vos meilleures ventes » et trois exemples au nom court (sans photo : jamais) — puis une ligne grise (posts, durée,
    prix, style). Plus de « But : ». Rien au serveur : `IAB.src` porte déjà les noms. Gestes au banc :
    `node docs/maquettes/modeles-lisibles/capturer-code.cjs <banc>`, capture `code-modeles.png`.
  - **Les promotions en cours, leurs créneaux, les posts du mois** (12/12/2026, Sam : « le community manager doit lire les
    créneaux, c'est obligatoire », « coder la maquette, rajouter nombre de posts sur le mois et la structure (max 12
    posts) » ; maquette `docs/maquettes/cm-promos-creneaux-mois`) : le brief s'ouvre sur les promotions de TF Buddy qui
    valent aujourd'hui (leurs jours et heures, `creneaux`/`jours`/`quand` d'`agpPromo`) et trois choix : un post sur
    elles, des posts pour tout le mois, autre chose (le brief d'avant). « Tout le mois » (bloc `iabm*`) : quoi pousser,
    quelles promotions (six au plus, elles gardent leurs jours), un rendez-vous chaque semaine, un événement (quoi, quand,
    de, à, une phrase : le seul texte du franchisé qui va sur un visuel, relu au Marketing et validé par le réseau),
    combien (1 à 12) ; puis « La structure du mois » : `POST /assistant/magasin/posts/mois {shop, brief, apercu}`
    (`agpMois`, `agpBriefMois` ; `apercu: false` sans dessin, `true` avec les visuels), plan posé par règles au Marketing
    (`agentmois.php` : quatre semaines depuis lundi prochain, un post de promotion seulement un jour où elle vaut). Un lot
    programmé a 12 posts au plus (`AGP_MOIS_MAX`). Gestes au banc : `node docs/maquettes/cm-promos-creneaux-mois/capturer-code.cjs <banc> <rendus>`.
  - **La sélection : plusieurs produits et une phrase** (12/12/2026, Sam : « un template mise en avant de plusieurs produits
    avec une phrase qu'on peut choisir (garder la typo) », puis « Coder avec les recos » ; maquette
    `docs/maquettes/posts-phrase-produits`). Sous un post « La sélection », dans la carte et dans le tiroir (`ipvPhraseRang`) :
    - « Phrases du réseau ▾ ». Ce sont les phrases du Marketing (`sfCmPhrases`, le réglage `cm_phrases`), dans la langue de
      la boutique, avec la française dessous à Halle.
    - Une case de 45 caractères que le franchisé adapte. Elle part quand on quitte la case ou sur Entrée, et le Marketing
      relit tout (`sfCmPhrase`) : ni chiffre, ni €, ni %, ni lien ; une phrase refusée reste dans la case.
    - « Les produits · n sur 4 » et « changer » : trois autres produits au plus (`SF_CM_AUTRES_MAX`, `autresMax` des
      produits).

    La phrase est dessinée à la typo du titre, sous son accroche. Sa place est toujours celle de deux lignes : les photos ne
    bougent pas (Sam : « faire toujours en sorte que les photos aient la même taille que s'il y avait deux lignes »). Elle
    ouvre aussi le texte du post.

    **Une phrase du réseau part comme avant ; une phrase changée fait passer le post « À valider »** (`phraseLibre`, dit en
    or foncé sous la case). C'est le second texte du franchisé sur un visuel, après la phrase d'un événement du plan du
    mois. Seule `phraseSelection` passe le relais (`AGP_CHAMPS`, `agpPhrase`). Un Marketing d'avant n'a pas de phrases :
    pas de case. Gestes au banc : `node docs/maquettes/posts-phrase-produits/capturer-code.cjs <rendus>`, captures `code-*.png`.
    **Vu en ligne à Halle** (16/12/2026, Sam : « Vérifie en ligne sur Halle avec un vrai post ») : aperçus rendus sur le serveur,
    rien de programmé (`.github/workflows/sonde-phrase-selection.yml`, `marketing/app/api/social/bin/sonde_phrase_selection.php`,
    les visuels en artefact). Le Marketing ne complète une sélection que si le franchisé n'a choisi aucun autre produit.
    **Le texte cite tous les produits** (16/12/2026, Sam : « Coder A avec les recos » ; maquette `docs/maquettes/posts-texte-selection`) :
    la phrase, « Vandaag in de etalage bij L'Atelier By {ville}: » (« Aujourd'hui en vitrine chez … : »), une ligne par produit
    (« – nom: prix € », le nom de TF Buddy tel quel ; « Prix » éteint : les noms seuls), puis les heures. Au Marketing
    (`sfCmTexteSelection`), le même à l'aperçu et à la programmation ; le réseau le réécrit (« Sélection FR / NL » des modèles).
    Rien au cockpit.
  - **Le message du magasin, écrit par Trooper dans le cadre** (16/12/2026, Sam : « je dois pouvoir donner au community
    manager le message à faire passer, et il doit vérifier si c'est dans le cadre », « pas d'arbitrage, faire seulement
    tourner le moteur IA » contre la charte du réseau, puis « Valider et coder » ; maquette `docs/maquettes/cm-message-cadre`,
    voie 1 ; puis « Coder la voie 4 », le message de la campagne) : `src/assistant_annonce.php` (préfixe `agn`).
    - **Le message de la campagne** (voie 4) : une campagne du Marketing dit, pour le community manager des magasins,
      « Ce qu'il faut dire » et « Ce qu'il ne faut pas dire » (étape « Message & déclinaisons » du builder, migration 065).
      Le cadre du Marketing les porte (`campagnes[].dire`, `eviter`, gardés par `agnCadreVue`) ; Troop écrit ce message
      pour une demande vague (« fais un post sur la galette », consigne de `agtCadre`) et relit ce que le franchisé ajoute
      contre lui ; ce qu'il ne faut pas dire est `hors`. L'écran dit « Le cadre : campagne « X » » au-dessus du tableau
      (`cadre` de la réponse, `agnCadreCampagnes`, `.ia-ann-cd`). Les promotions de TF Buddy reliées à la campagne (16/12/2026,
      `campagnes[].promotions [{nom, detail}]`, six au plus) passent aussi à Troop et s'y disent (« Promotion de TF Buddy : … »). **Vu en ligne à Halle** (16/12/2026, « Vérifie en ligne la
      voie 4 sur Halle » ; `tools/sonde_voie4.php`, `.github/workflows/sonde-voie4.yml`, lancée par une ligne ajoutée à
      `tools/sonde_voie4.lancer` ; rien de programmé) : aucune campagne n'a encore de message, la sonde en ajoute une en
      mémoire ; Trooper écrit son message pour « fais un post sur la galette », met « faite maison » hors du cadre.
    - **La charte ne relit que les langues de la Page** (`agnCharteTexte($a, $page)`) : la sonde a montré qu'avec le
      français « pour vous relire », la charte jugeait bilingue tout post d'une Page en néerlandais seul (Halle).
    - Le community manager remplit `message` (ajouté à la FIN d'`amSchema`, consigne dans `agtCadre` : les mots du
      franchisé, sans rien ajouter ni juger ; un autre agent : vide). `agnAnnonce` le rend sous `annonce {message}` (et
      retire alors les `posts` de la réponse) ; un nombre qui n'est pas dans la question fait reprendre la question telle
      quelle (`agnMessage`).
    - `POST /assistant/magasin/annonce {shop, question, choix?}` : la question GARDÉE est relue (rien du navigateur) ; le
      cadre se lit au Marketing (`/integration/franchise/annonces`, `etape: cadre`), Troop relit le message contre les
      données et l'écrit (op `annonce`, `trooper/src/annonces_boutique.php`) ; si le texte est complet, la charte du réseau
      le relit (Brand Guard, `bgControler`, verdict gardé `avant` avec la version de la charte) : « à corriger », Trooper
      réécrit UNE fois avec les écarts et c'est relu ; bloquant ou encore hors charte : pas programmable ; le moteur hors
      Claude : « non relu », pas programmable. Personne au siège n'arbitre. Puis l'aperçu du Marketing (`etape: apercu`,
      le visuel 4:5 ; sans produit : pas de visuel, pas de post). Gardé avec la question (`panel_aia_question.annonce`,
      `annonce_le`, `annonce_res`, ajoutées au premier appel) : jamais payé deux fois, réservé pendant l'écriture (409,
      repris après 6 min). Les choix : le RANG d'une option gardée (`choix {cle: rang}`), jamais un texte.
    - `POST /assistant/magasin/annonce/programmer {shop, question, jour}` : le clic du franchisé ; seulement « conforme »,
      complet et avec visuel ; le Marketing (`etape: programmer`, clé `annonce:<n°>`) reçoit les seuls textes des langues
      de la Page, et relit tout (il fait foi). Gardé dans `annonce_prog`, `annonce_prog_le` ; sans réponse : 504 « issue
      incertaine », la réservation reste.
    - L'écran (`iaAnnonce*`, `iaAnn*` de `dashboard.js`, `.ia-ann-*` de `dashboard.css`) sous la réponse : « Ton message,
      vérifié » (Oui en vert, À choisir en or avec ses options, Hors du cadre en bordeaux), le post (visuel, « Texte écrit
      par Trooper · néerlandais, la langue de la Page », « En français (pour vous relire) »), « Relu contre la charte du
      réseau · version … » (Réécrit en or, Conforme en vert, Bloquant en bordeaux), le calendrier des posts, « Programmer
      ce post ». Au téléphone : « à l'ordinateur ». Au budget IA du mois (Troop) ; la relecture de Brand Guard est payée
      par la clé Anthropic du cockpit, pas comptée au magasin. Une conversation rouverte de l'historique ne remontre pas
      le bloc. Tests : `php panel/bin/tests_assistant_annonce.php`. Pas encore vu en ligne : le vrai Troop, le vrai
      Marketing, Meta.
    - **La phrase sur l'image, trois mises en page** (16/12/2026, Sam : « le message que je mets dans le chat doit se
      retrouver sur le visuel », « 3 templates de choix pour la validation finale », puis « Coder la maquette » ; maquette
      `docs/maquettes/cm-message-visuel`, spec et plan `docs/superpowers/{specs,plans}/2026-12-16-cm-message-visuel*`) : le
      titre du visuel de Trooper est la phrase écrite SUR l'image (60 caractères, deux lignes au plus, sans prix), relue par
      la charte (« La phrase de l'image · Conforme »). L'aperçu envoie au Marketing la phrase et le bandeau GARDÉS (90 s) ;
      il rend `images` {vitrine, mot, rdv}, gardées en liste blanche (`agnImages` : ces trois clés, `data:image/` seulement).
      L'écran montre les trois côte à côte (Vitrine choisie par défaut, bordure de l'accent), « Programmer ce post · <nom> »
      envoie `mise` (`AGN_MISES`, 422 hors des trois ou pour une mise pas dessinée, avant toute réservation) et `bandeau` ;
      le Marketing redessine (rien du navigateur n'entre dans l'image) ; la mise est gardée dans `annonce_prog`. Un Marketing
      d'avant (pas d'`images`), ou une annonce gardée avant : un visuel, et la programmation part sans `mise`, comme avant.
      Gestes au banc : `node docs/maquettes/cm-message-visuel/capturer-code.cjs <rendus>` (rendus du vrai moteur :
      `banc/rendre_code.php`), captures `code-1..4-*.png`. Pas encore vu en ligne.
    - **Un message l'emporte sur les produits nommés** (17/12/2026, Corbais, Sam : « j'ai demandé un message spécifique, il ne
      l'a pas compris » ; avant / après `docs/maquettes/cm-message-visuel/correctif-produits`) : « fais un post pour dire que
      les bûches sont en dégustation le vendredi » remplissait `message` ET `produits.noms`, et les posts prêts cachaient le
      message à droite. `amDemandes` (`src/assistant_magasin.php`) : avec un message, ni `posts` ni `produits` (pas même
      cherchés) ; la consigne dit que `produits.noms` reste vide pour un message. Côté serveur seul.
    - **Les mots du gérant restent : l'action, le jour, la date, l'heure** (17/12/2026, Corbais, Sam : « si le message donne une
      date ou un jour, il faut la garder », « et garder aussi l'action dégustation, disponible, tout ces nuances sont très
      importantes » ; maquette `docs/maquettes/cm-message-visuel/date-gardee`, rendu du vrai moteur `code-mot.jpg`).
      `agnNuances` relève dans le message et dans la question gardée l'action (`AGN_ACTIONS` : dégustation, disponible, à
      commander, nouveau, offert, ouvert, fermé, de retour, livraison ; une forme française et une néerlandaise chacune), le
      jour, aujourd'hui, demain, le week-end, la date (« 18 décembre », « 18/12 » ; un mois seul ne compte pas) et l'heure (pas
      une durée, pas un prix) ; un mot qui est une consigne au community manager (« un nouveau post », « publie-le vendredi »)
      ne compte pas (`agnConsigne`). `agnNuancesManquantes` cherche chacun dans l'image (titre et bandeau, dans la langue de la
      Page) et dans chaque texte. Ce qui manque fait réécrire Trooper UNE fois, avant la charte (écart `mots-du-gerant`,
      `agnEcartsMots`) ; ce qui manque encore repart avec les écarts de la charte s'il y a une réécriture. À la fin, ce qui
      manque est gardé (`nuances`, `manque` à l'écran) : le post ne se programme pas et `agnPasProgrammable` dit les mots
      (« Votre message dit « dégustation » : … ce post ne part pas »). Une annonce gardée avant ne change pas. Trooper a la
      règle dans sa consigne (`tr_btqn_systeme`, « LES MOTS DU GÉRANT ») ; « Le mot du boulanger » du Marketing écrit
      désormais le bandeau (la date) sous la phrase (`socVaAnnonce`, `quand`). Pas encore vu en ligne.
    - **Mon texte : le texte du gérant, corrigé, trois versions** (17/12/2026, Sam : « un input texte … cloisonné par un max de
      caractères, avec une correction automatique et un choix éventuel des 3 versions », puis « Coder la maquette » ; maquette
      `docs/maquettes/cm-message-texte-libre`). Deux onglets au-dessus du texte du post, « Texte de Trooper » et « Mon texte »
      (`iaAnnTextes`, `.ia-ann-o`, `.ia-ann-l`, `.ia-ann-v`). Une case de 500 caractères (`AGN_LIBRE_MAX`, `maxlength`, le compteur en
      or à 450) ; quand on la quitte, `POST /assistant/magasin/annonce/texte {shop, question, texte}` : le SEUL texte qui vient du
      navigateur, refusé avant tout appel (422) s'il a un lien, un @, un # ou un montant hors du cadre (`agnLibreRefus`,
      `agnMontantsPermis` : le prix du produit, sa promotion, les campagnes) ; Trooper le corrige et écrit trois versions en un
      appel (op `annonce_texte`, au budget IA du mois), « Votre texte, corrigé », « Plus court », « Plus chaleureux »
      (`AGN_VERSIONS`), dans les langues gardées. Une version qui perd un mot du gérant (`manque`) ou sort du cadre (`refus`) ne se
      choisit pas ; la première qui se choisit passe la charte tout de suite (`agnLibreCharte` : la phrase et le bandeau de
      Trooper, ses textes à elle, les langues de la Page, sans réécriture). `POST /assistant/magasin/annonce/texte/choisir
      {shop, question, version: 0..2 | null}` : la charte une fois par version (gardée dans `libre.chartes`) ; null rend le texte
      de Trooper. Exige une annonce complète, pas programmée (409) ; le même texte : `deja`, rien ne repart. Gardé dans
      `annonce.libre` ; avec une version choisie, `agnPasProgrammable` lit SON verdict (l'image reste celle de Trooper) et la
      programmation envoie ses textes, `texte` (la clé) gardé dans `annonce_prog`. « Programmer » est éteint sur « Mon texte » sans
      version choisie. Gestes au banc : `node docs/maquettes/cm-message-texte-libre/capturer-code.cjs <rendus>`, captures
      `code-1..4-*.png`. Pas encore vu en ligne.
    - **La charte relit avec la fiche du magasin** (17/12/2026, Corbais, Sam : « pourquoi c'est hors charte ? ») : la règle
      `forme-heures` (« Heures, adresse et dates exactes ») compare à la fiche de la boutique, que la charte n'avait pas ; une
      adresse et des heures justes, tirées de `cadre.magasin`, étaient « invérifiables », et la réécriture les gardait : « encore
      hors charte ». La fiche du cadre (nom, adresse, heures) part désormais avec chaque relecture : `$charte(texte, nom, sid,
      fiche)` → `bgControler(…, false, $fiche)` → `Anthropic::verdict(…, bgFicheTexte($fiche))`, dite au modèle avant le texte
      (`Anthropic::verdictTexte`). Elle est gardée avec l'annonce (`annonce.magasin`) pour « Mon texte » et le choix d'une
      version ; une annonce gardée avant n'en a pas (rien ne change pour elle : il faut relancer le message). Brand Guard
      ailleurs : sans fiche, le message d'avant.
    - **La charte du réseau, pour information** (17/12/2026, Sam : « la charte réseau doit être information et pas bloquante »,
      « Assistant IA seulement », « tout en information » ; maquette `docs/maquettes/cm-charte-information`, « Coder la
      maquette ») : remplace « bloquant ou encore hors charte : pas programmable » et « non relu : pas programmable » plus haut.
      `agnPasProgrammable` ne lit plus le verdict ; à corriger ou bloquant, Trooper réécrit une fois (`agnCharte`), ce qui
      reste est « Signalé, à votre appréciation » (en or, bloquant compris), « pour information · version … » au titre,
      « (un point signalé) » au pied (`iaAnnSignales`) ; non relu : dit, le post se programme. Une version de « Mon texte »
      hors charte se choisit et se programme. Le verdict part au Marketing, qui ne refuse plus rien pour lui et le garde avec
      le post (`trooper.charte`, `trooper.charteStatut`, `agentannonce.php`, `franchise.php`). « Créer un post » des Réseaux
      sociaux garde son contrôle (`bgControlerDemande`). Gestes au banc : `node docs/maquettes/cm-charte-information/capturer.cjs
      <rendus> code`, capture `code-apres.png`.
  - Tests : `php panel/bin/tests_assistant_posts.php`, `php panel/bin/tests_assistant_agents.php` ; les gestes au banc
    (les routes jouées à la forme du serveur, rien ne part) : `node docs/maquettes/assistant-cm-posts/capturer-code.cjs
    <banc>`, captures `code-*.png`. Pas encore vu en ligne : le vrai Troop, le vrai Marketing, Meta.
  Tests : `php panel/bin/tests_assistant_agents.php`,
  `php trooper/tests/equipe_boutique.php`. Les vidéos d'instruction de l'Assistant IA (scénarios 21-*, 22-06, 24-01, 12-01)
  montrent l'écran d'avant : à retourner.
- **Vendre › Offres : le Spécialiste vente de Troop** (`src/offres_agent.php`, le bloc `ag*` de `public/dashboard/offres.js`,
  04/12/2026, Sam : « rajouter un agent trooper de commercial dans les offres du dashboard (envoie des SMS, des mails,
  réponses…) » ; maquette `docs/maquettes/offres-agent-commercial` validée : « 1 oui 2 oui 3 oui 4 oui, code-le ») : le poste
  MET-27 de Troop (nom fixe, portrait à l'humeur des faits) suit les offres en cours — l'envoi (e-mail avec le PDF depuis la
  boîte du magasin, et un SMS), la relance SMS à J+3, la relance e-mail à J+7, « à appeler » après deux relances, les
  réponses des clients lues dans la réception et préparées par l'IA. Trois modes, **« Prépare, vous validez » par défaut** depuis le 04/12/2026 (Sam : « allume le Spécialiste vente dans les
  dashboards franchisés » ; `oaAllumerParDefaut` : un magasin qui n'a jamais choisi, sa boîte reliée, à l'horloge ou à
  l'ouverture de ses offres ; « Éteint » choisi reste éteint ; maquette `docs/maquettes/offres-agent-allume`) ; seules les
  relances partent seules (« Relance seul », 9 h – 19 h, pas le dimanche, plus rien à 2 jours de l'événement) ; l'envoi de
  l'offre et chaque réponse attendent « Envoyer » ; « Envoyer et convertir en commande » ouvre la conversion habituelle, le
  jour et l'heure remplis, **jamais de conversion seule**. Remplace la règle « Relance d'une offre sans réponse » de la boîte.
  Derrière le verrou de la boîte (sans elle, la bande le dit, pas de colonne Suivi). Une bande sous le résumé, une colonne
  Suivi (la couleur du texte seule), le fil dans l'offre ouverte, une fenêtre Réglages ; pas de badge. Tables
  `panel_offre_agent`, `panel_offre_suivi`. Le prompt de l'agent et de ses améliorations : `PROMPT.md` de la maquette. Banc
  (base de TEST, Dovecot et SMTP locaux, TF Buddy simulé) et captures `code-*.png` : section « Code » de son `LISEZMOI.md`.
  Tests : `php panel/bin/tests_offres_agent.php`.
  **Lu par Troop** (04/12/2026, Sam : « ajoute le suivi des offres dans la fiche du poste Troop ») : `GET /reseau/offres-suivi`
  (`oaReseau`, au siège seulement : `/reseau` n'est pas dans `ACCES_FRANCHISE`) rend, magasin par magasin, le même calcul
  que la bande (`oaLire` sur les offres lues une fois) : le mode, les chiffres, l'humeur, et les offres qui attendent le
  magasin (n°, ce qui attend, depuis quand) ; les totaux du réseau, dont celles qui attendent depuis plus d'un jour. Sans la
  boîte, rien n'est envoyé ni planifié, et ni texte, ni e-mail, ni téléphone n'en sort. La fiche du poste de Troop
  (`trooper/src/formation_postes.php`) la cite : ce qu'il sait faire, un point de contrôle, la section 5 de son rapport.
  **Dans l'Assistant IA** (05/12/2026, Sam : « décide au mieux, mais la concurrence est un point important de la gestion
  commerciale » ; `docs/maquettes/assistant-offres`, section « Code ») :
  - Sa fonction devient « Panier, rayons, offres aux clients » (puis, le même jour, « Offres, bureaux, livraison, panier » :
    son rapport suit aussi les bureaux et la livraison, voir « Le rapport d'un agent »). Il a quatre questions toutes prêtes sur une rangée :
    « Où en sont mes offres ? » d'abord, puis celle de la concurrence, gardée.
  - Ses « à faire » des offres (`oaAFaire`, par règles, à partir de `oaLire`) passent en tête, avant ceux de Troop.
  - Son moteur a l'outil `offres_clients` (`oaOutil`, ajouté à la FIN de `amOutils`). Il est en lecture seule et
    n'envoie, ne relance et ne convertit jamais rien. Il ne lit ni e-mail, ni téléphone, ni texte de message.
  - **L'horloge démarre seule** : `bin/boite_cron.sh` pose le jeton `boiteJeton` s'il manque. Avant cela, l'horloge
    s'arrêtait sans jeton, et le jeton ne naissait qu'avec un magasin (le 05/12/2026 : `allumes: 0`, `horloge: null`).
- **Factures › Impayés des entreprises : le Directeur financier de Troop** (`src/rappels_agent.php`, le bloc `rp` de
  `public/dashboard/factures.js` + `factures.css`, 09/12/2026, Sam : « l'agent financier doit pouvoir en fonction des
  paramètres : rappel automatique 7 jours = rappel doux, 14 jours rappel, ensuite mail + SMS tous les 7 jours ; il s'occupe
  de tout ça et te fait un rapport » ; maquette `docs/maquettes/rappels-paiement-financier` validée : « 1 oui 2 oui 3 oui,
  code-le » ; plan `docs/superpowers/plans/2026-12-09-rappels-paiement-directeur-financier.md`) : le poste MET-25 rappelle
  les factures échues des entreprises du magasin (lues dans TF Buddy, `rpEntreprises`, jamais gardées) — rappel doux à
  J+7, rappel à J+14 (e-mail), puis rappel ferme e-mail + SMS tous les 7 jours, **un message par entreprise** (toutes ses
  factures échues), « à appeler » après 3 rappels sans paiement (les rappels continuent), il s'arrête quand la facture est
  payée ou créditée et le compte (« payé après rappel »). Trois modes, **« Prépare, vous validez » par défaut**
  (`rpAllumerParDefaut`, la boîte reliée ; « Éteint » choisi le reste) ; en « Relance seul », 9 h – 19 h, pas le dimanche.
  Jamais seul : une remise, un échéancier, une note de crédit. Suspendre un client ou une facture (paiement annoncé,
  litige). **Les trois délais sont ceux du réseau**, réglés au back office de Troop (page du Directeur financier, op
  `rappels_delais`) et lus de serveur à serveur (`rpDelais`, op `rappels` de `boutique.php`, gardés 15 min ; Troop muet :
  7 · 14 · 7, et la bande le dit) : le magasin les lit, il ne les règle pas. Derrière le verrou de la boîte (routes
  `/dashboard/boite/rappels-suivi…`, horloge `bmCron` → `rpHorloge`). Tables `panel_rappel_agent`, `panel_rappel_suivi`,
  `panel_rappel_pause`. Au siège : `GET /reseau/rappels-paiement` (`rpReseau`, lu par Troop ; ni e-mail, ni téléphone, ni
  texte). **Dans l'Assistant IA** : sa fonction « Ventes, marges, coûts, impayés », « Où en sont mes impayés ? » d'abord,
  ses à-faire en tête (`rpAFaire`, vers `factures:emises:impayes`), son rapport (`agrFinancier`, `src/assistant_rapports.php` :
  échu, mode et délais, à valider, à appeler, envoyés 7 j, payés après rappel 30 j) et l'outil `impayes_clients` (`rpOutil`,
  à la FIN d'`amOutils`, lecture seule). Banc en **boîte réelle** (base de TEST, Dovecot et SMTP locaux, TF Buddy simulé,
  SMS au journal : `clients-panel/banc/boite_banc.php`, `semer_rappels.php`) et captures `code-*.png` : section « Code »
  du `LISEZMOI.md` de la maquette. Tests : `php panel/bin/tests_rappels_agent.php` (base de test),
  `php trooper/tests/rappels_paiement.php`.
- **« ↻ Relire » relit tout** (05/12/2026, Sam : « dans le refresh du dashboard faire un reload de tout le dashboard, de
  toutes les sections de l'opérationnel », « parfait qu'il relise les photos aussi » ; `docs/maquettes/relire-tout`) : le
  bouton passe par `relireTout` (`public/dashboard/dashboard.js`). Une fois par minute au plus, les lectures de la page
  partent avec `rafraichir=1` (`avecNeuf` : ni la réponse gardée par `_cache`, ni celle du Résultat du jour), sauf les
  longues séries (`NEUF_SAUF` : 30 mois de ventes, frise, seuils, note Google) ; sur l'Opérationnel les photos du contrôle
  qualité se relisent (`cqRelire`, liens neufs) ; ce que les autres pages ont en mémoire est marqué « à relire »
  (`S.vieux`) et se relit à leur ouverture, sans vider l'écran. La relecture automatique (deux minutes) ne change pas ;
  les modules qui lisent eux-mêmes gardent leur « Relire ». Une lecture ajoutée à une page suit la règle si elle passe par
  `lireAux`. Tests : `php panel/bin/tests_relire_tout.php` ; les gestes : `node docs/maquettes/relire-tout/mesurer.cjs`.
- **L'export des ventes du jour** (`src/export_ventes.php`, `src/xlsx.php`, Paramètres › Mails et automatisations, 16/12/2026,
  demande d'un franchisé relayée par Sam, maquette `docs/maquettes/export-ventes-jour`, « Valider et coder ») : chaque matin
  (05:00 à 08:00, 06:00 par défaut), la journée de la veille part de la boîte du magasin, en un e-mail, aux adresses que le
  magasin a mises (10 au plus) : un Excel de huit onglets (Résumé, Tickets, Lignes, Par vendeuse, Par heure, Par produit,
  Par client, Mouvements de caisse), en option le CSV des lignes (`;`, virgule décimale). Tout est lu dans TF Buddy par son
  API (tickets du jour et leurs articles, rapport de caisse Z, J−7, employés, corrections), rien n'est gardé ; les
  clients : nom et numéro, jamais e-mail ni téléphone ; les retraits d'espèces n'y sont pas (TF Buddy ne les rend pas).
  Le journal (`panel_boite_journal`, règle `export_ventes`, clé `export_ventes:<jour>`) est écrit AVANT l'envoi : jamais
  deux fois. Un jour sans vente : rien ne part, c'est dit. « Télécharger ce jour » et « Envoyer un essai » (à la boîte).
  Le même fichier dans Rapports › Jour (point 4 de la maquette) : pas fait. Tests : `php panel/bin/tests_export_ventes.php`.
  La vidéo (16/12/2026) : `tools/videos/scenarios/24-05-export.js` (6 chapitres, `param-export` en genre `nouveau`) ; la
  vidéo de la page (`24-03-page`) est retournée : ses sélecteurs écartent la section de l'export (`.au-g2:not(.ex)`).
- **Tests** : `php panel/bin/tests_*.php` (assistant, bundles, boîte mail, trésorerie, primes, profil, vidéos…).
- **Briefing du lundi** (12/12/2026, Sam : « briefing du lundi dans le dashboard franchisé ») : page du rail « Les chiffres », une feuille A4 sur la semaine close (trafic, clients, vendeuses, défis) — `src/briefing.php` (préfixe `brf`, `GET /dashboard/briefing`, `POST /dashboard/briefing/defis`, table `panel_briefing_reponse`, réglage `brfQuestions`), `public/dashboard/briefing.js` + `briefing.css`. Marge par vendeuse (%, jamais en euros) dans le ticket relevé : `pvMargeLignes` (`shared/src/panel_ventes.php`), `PV_LIGNES_VERSION` 4, un jour compté sans coûts garde la version 3 et est recompté quand les coûts du magasin reviennent (pvCroiseesComplement saute ces jours tant que `coutsPanelMagasin` est vide ; un recomptage forcé sans coûts garde la marge gravée, jamais de recul en v3). Un jour de tickets sans marge (`brfSommeReleve` → `sansMarge`) rend la partie vendeuses `partiel` (`margeJoursManquants`) : gardée dix minutes. Poubelles en % = le `invendusPct` de la vue Semaine (CA hors TVA, `brfPoubellesPct`). Sans objectif d'articles, la semaine d'avant sert d'objectif ; sans l'une ni l'autre, pas de réponse. Place : un magasin sans `source` la semaine-là ne compte pas. Tests : `php panel/bin/tests_briefing.php`, `tests_briefing_assemblage.php`.
- **Accords de remise des offres** (12/12/2026) : plafond du réseau (`offres_plafond_remise`, 15 par défaut) et accords du siège dans `panel/src/offres_plafond.php` (préfixe `opl`, table `panel_offre_accord`) ; le franchisé voit l'état dans « Avant d'envoyer » (Offres), le siège décide dans le portail Commercial (`#accords`) ; captures `capturer-code.cjs offres|accords`, `code-accords-siege.png`.
