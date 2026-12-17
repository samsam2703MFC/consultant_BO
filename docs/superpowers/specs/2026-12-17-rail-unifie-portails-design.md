# Un même rail pour les sept portails, et des compteurs partout (17/12/2026)

## Intention
Sam : « réorganiser tout le module et le frontend des consultants, qui reprend tous les modules pilotage, formations,
marketing… il faut que la structure et le rail soient les mêmes : logo, nom du module, liste (pour l'accès aux autres
portails)… fais en sorte que ce soit top au niveau de l'expérience utilisateur ». Le rangement devait suivre l'usage
réel ; la mesure du cockpit n'est pas lisible depuis la session (connexion par SMS), Sam a dit « classe sans les
mesures ». Puis, en voyant les maquettes : « c'est parfait », et « ajoute les compteurs » aux autres portails, pour voir
ce qui sert vraiment et ce qui dort.

Un consultant du siège passe d'un portail à l'autre toute la journée. Aujourd'hui chaque portail a son rail : trois
largeurs (220, 246, 280 px), six sous-titres différents, sept pieds différents, et le cockpit a 41 entrées sur deux
écrans de haut. Le but : qu'en changeant de portail on retrouve le même rail, au même endroit, qui se lit de la même
façon ; et que chaque portail mesure ce qui y sert pour qu'on range ensuite sur des chiffres.

Maquettes validées : `docs/maquettes/rail-unifie/` (planche `0-les-7-rails-apres.png`, un avant/après par portail
`1-…` à `7-…`, la liste des portails ouverte `8-…`, un écran du Pilotage `9-…`). La maquette `apres.html` (servie
depuis la racine du dépôt) est la référence du dessin ET du contenu de chaque rail ; les captures « avant » viennent des
vraies pages, servies en local avec une API simulée.

## Objectifs
1. Un rail commun aux sept portails (Pilotage, Formation, Ouvertures, Commercial, Agents IA, Marketing, Recrutement),
   de haut en bas :
   - le logo L'Atelier (`img/logo.png`, 26 px de haut), sans sous-titre ;
   - la liste des portails (le composant existant `portails.js` / `Portails.tsx`, inchangé), qui sert de titre ;
   - la recherche « Rechercher partout… » là où elle existe déjà (Pilotage, Recrutement), avec l'indice « Ctrl K » ;
   - au plus une action (`sidebar__action`) : « Nouveau bureau » (Commercial), « Nouvelle campagne » (Marketing),
     « Nouveau candidat » (Recrutement) ;
   - les groupes, rangés du quotidien au rare ; Administration puis Applications (liens vers d'autres applications,
     marqués d'une flèche ↗ discrète) toujours en dernier ;
   - le pied : nom, rôle (« Administrateur · siège »), bouton carré à coins arrondis « Se déconnecter » (icône), et une
     ligne « <Portail> · v<build> ».
   Le haut et le pied restent en place ; seuls les groupes défilent. 246 px partout, Gotham 400 et 700 (le gras pour
   l'entrée active seulement), une icône par entrée, compteur = chiffre bordeaux de 11 px, jamais de pastille.
2. Le contenu de chaque rail est celui de la maquette (`P` dans le script de `apres.html`, reproduit en annexe).
3. Chaque portail compte les ouvertures de ses écrans dans le registre du cockpit (`ceo_ecran_vue`), par jour et par
   personne, marquées du portail.
4. L'écran « Usage de la console » du Pilotage devient « Usage des portails » : par portail, une ligne par entrée du
   rail, ouvertures sur 30 et 90 jours, qui les ouvre ; une entrée jamais ouverte écrite en gris.
5. Sous 1024 px de large, le rail devient un tiroir (bouton « Menu » dans l'en-tête de la page, voile, Échap ferme)
   dans les sept portails. Les renvois déjà en place sous 760 px (cockpit → `resultat-mobile/`, Commercial →
   `mobile/`) restent.

## Non-objectifs
- Rien ne bouge côté adresses, tables, API métier, mise en ligne de chaque portail, droits d'accès (la matrice).
- Les écrans eux-mêmes ne changent pas, sauf : les entrées fusionnées en onglets (annexe) et l'écran Usage.
- Les dossiers du dépôt ne bougent pas (réorganisés le 19/11/2026).
- Les boutons ne sont comptés que dans le Pilotage (déjà en place) ; les autres portails comptent les écrans seulement.
- Le dashboard des magasins (`panel/`), les pages des franchisés et la tablette : hors périmètre.

## Anti-objectifs (ce qui ferait échouer le lot même s'il « marche »)
- Un écran qui n'est plus atteignable : toute entrée retirée du rail reste joignable (onglet, liste des portails, lien
  dans l'écran qui la remplace), et toute adresse `#/…` ou favori existant continue d'ouvrir son écran.
- Un compteur qui ralentit ou casse une page : la mesure part en arrière-plan, son échec ne se voit pas.
- Des badges, pastilles, bandes de couleur, ou plus de texte qu'aujourd'hui (règles de Sam, DESIGN_SYSTEM §2).
- Deux dessins du rail qui divergent : un seul CSS, copié tel quel, vérifié par un test.

## Contraintes
- Pilotage, Formation, Ouvertures, Commercial et Agents IA sont en JavaScript sans compilation ; Marketing et
  Recrutement sont des applications React construites (Vite) avec leur propre API et leur propre livraison
  (`marketing-ci.yml`, `recrutement-deploy.yml`). Le lot fait donc trois mises en ligne : le cockpit (avec
  `shared/deploy.trigger`), le Marketing (`marketing/app/deploy.trigger`), le Recrutement (dès que `recrutement/**`
  change sur la branche de déploiement). Mise en ligne toujours depuis la branche par défaut (CLAUDE.md).
- Un fichier servi par plusieurs portails existe en copies identiques, vérifiées par un test (règle du sélecteur
  `portails.js`, `shared/bin/tests_portails.php`).
- `ceo_ecran_vue.ecran` est un `VARCHAR(40)` dont le serveur ne garde que `[A-Za-z0-9_-]` (`wr_ecran_vue`).
- L'API du cockpit range chaque route sous un portail (`connexionPortailDe`, `shared/src/connexion.php`) : `/ecrans/vue`
  tombe aujourd'hui sous Pilotage, donc un compte qui n'a que Formation serait refusé.
- Marketing et Recrutement n'ont pas la session du cockpit dans le navigateur : ils parlent au cockpit de serveur à
  serveur, par le jeton des portails (`X-Service-Token`, clé `erp_jeton_service`).
- `docs/DESIGN_SYSTEM.md` §8 dit « N'invente pas de tiroir mobile : signale le besoin ». Sam a validé le tiroir : la
  règle est réécrite dans ce lot.
- Trooper garde son back office à lui (`/trooper/admin/`) : on change son rail, pas sa place ni sa connexion.

## Approches
1. **Un composant de rail partagé (retenue).** `rail.js` + `rail.css` (vanilla, sans dépendance), sur le modèle de
   `portails.js` : `Rail.html(def, actif)` rend le rail entier en chaîne (haut, groupes, pied) à partir d'une
   définition `{portail, recherche?, action?, groupes:[{titre, items:[{id, label, ico, n?, ext?, href?}]}], compte}`,
   et compte l'ouverture d'un écran (`Rail.vue(id)`). Copies identiques là où chaque portail sert ses fichiers ; son
   équivalent React `Rail.tsx` (même classes, même CSS copié) dans le Marketing et le CRM, comme `Portails.tsx`.
   Un seul dessin, un seul comportement, testé une fois.
2. Harmoniser chaque rail à la main (CSS et gabarits de chacun) : moins de fichiers neufs, mais sept dessins qui
   divergeront de nouveau au premier changement — c'est ce qui s'est passé depuis le 12/12.
3. Un rail servi par le cockpit dans un cadre (iframe) : un seul code, mais des cadres entre hôtes (Marketing, CRM), des
   hauteurs et des focus à synchroniser, et une page qui dépend du cockpit pour s'afficher.

Choix de Claude, Sam ayant laissé la manière : l'approche 1.

## Ce qui est décidé

### Le composant
- `shared/public/assets/js/rail.js` et `shared/public/assets/css/rail.css` font référence ; copies identiques dans
  `formation/public/formation/` (sert aussi `/ouvertures/` par son alias) et `trooper/public/trooper/admin/` ;
  le Commercial les charge par son alias `/commercial/assets/`. Le Marketing et le CRM ont `Rail.tsx` et une copie de
  `rail.css` ; `shared/bin/tests_portails.php` (ou un `tests_rail.php` voisin) vérifie que toutes les copies sont
  identiques à la référence.
- Le dessin est celui de `apres.html` (son `<style>` est le point de départ de `rail.css`, préfixes `ru-` à renommer
  dans la convention `sidebar__…` du design system). Les icônes : les tracés du cockpit (`ICO` de `templates.js`) plus
  ceux ajoutés dans la maquette, dans un seul jeu porté par `rail.js`.
- Le compte : nom et rôle viennent de ce que chaque page sait déjà (`/acces/moi` pour les pages du cockpit, la session
  pour le Marketing et le CRM) ; « Se déconnecter » appelle la déconnexion de chaque portail (celle d'aujourd'hui).
  La version : le build de chaque portail s'il en a un, sinon la ligne ne porte que le nom du portail.

### Les compteurs
- Clé d'écran : `<portail>-<écran>` (ex. `formation-accueil`, `marketing-social-cal`) ; une clé sans préfixe connu est
  celle du Pilotage (les lignes déjà comptées restent lisibles). Les clés de portail : `marketing`, `recrutement`,
  `formation`, `ouvertures`, `pilotage`, `agents`, `commercial` (celles d'`accesPortailsDe`).
- On compte au rendu d'un écran (comme le cockpit, `vueEcran`) : un même écran ne compte qu'une fois tant qu'on n'en
  sort pas. **On compte l'écran (l'onglet), pas l'entrée** (choix de Claude) : l'historique du Pilotage est déjà par
  onglet, et c'est dans les entrées à onglets (Visites, Budget, Franchisés Master, Complétude ERP…) qu'il faut savoir
  quel onglet dort. L'écran Usage additionne les onglets sous leur entrée et les montre en lignes dessous.
- Pages du cockpit (Pilotage, Formation, Ouvertures, Commercial) : `POST /ecrans/vue` sur l'API du cockpit
  qu'elles appellent déjà. La route accepte toute identité du siège connectée, quel que soit son portail ; l'acteur est
  pris de l'identité de la session (le nom), plus du corps de la requête.
- Marketing et Recrutement : leur navigateur appelle leur propre API, qui relaie au cockpit (`POST /ecrans/vue`,
  `X-Service-Token`) avec le nom du consultant connecté ; avec ce jeton, le cockpit n'accepte que les clés
  `marketing-…` et `recrutement-…`. Un relais en panne est ignoré (rien à l'écran).
- Agents IA : son navigateur appelle l'API de Troop (`trooper/public/trooper/api/admin.php`), qui relaie au cockpit
  comme Troop le fait déjà (`tr_cockpit_api`, lien du siège) avec le nom de la session de Troop : on entre aussi dans
  ce back office par la connexion propre de Troop, sans session du cockpit (`trooper/src/session.php`). Son pied prend
  le nom et le rôle de cette session (choix de Claude).
- L'acteur compté : le nom de la session du consultant (connexion par téléphone) ; à défaut (jeton des portails, lien
  du siège de Troop, ancien mot de passe), le nom envoyé dans le corps.
- **Le rail se déclare** : pour que l'écran Usage montre aussi les entrées jamais ouvertes, chaque portail envoie au
  plus une fois par jour la liste de ses entrées (`id`, `label`, groupe, et pour une entrée à onglets la liste de ses
  écrans) ; le cockpit la garde dans `ceo_app_setting` (`rail:<portail>`). Choix de Claude : c'est la seule façon que la
  liste suive le code sans registre à tenir à la main.
- **Deux versions ouvertes en même temps** (un onglet ouvert avant une mise en ligne garde l'ancien code) : le cockpit
  ne remplace pas la liste, il la fusionne ; chaque entrée garde la date de sa dernière déclaration, et l'écran Usage ne
  montre que les entrées déclarées dans les 7 derniers jours. Une entrée retirée disparaît donc d'elle-même une semaine
  après le dernier vieil onglet. Pas de numéro de version exigé (choix de Claude).

### L'écran « Usage des portails »
- Il remplace l'onglet « Usage de la console » (Pilotage › Administration › Journal & diagnostic), même adresse
  (`#/journal/usage`, alias gardés).
- Un sélecteur de portail (les sept) et de période (30 / 90 jours). Pour le portail choisi : un tableau, une ligne par
  entrée du rail déclaré, groupée comme le rail ; colonnes : ouvertures sur la période, personnes distinctes, dernière
  ouverture ; tri par ouvertures. Une entrée à 0 s'écrit en gris (couleur du texte seule). Pour le Pilotage, les
  boutons (vu / cliqué) restent dessous, tels qu'aujourd'hui.
- Lecture : `GET /ecrans/vues?jours=N&portail=<clé>` (étendre la route existante) et la liste déclarée. Les lignes déjà
  comptées sans préfixe sont celles du Pilotage ; un écran compté qu'aucune entrée déclarée ne porte s'affiche en bas,
  sous « Hors du rail » (un écran ouvert par un lien).

### Le tiroir sous 1024 px
- Le rail se cache, un bouton « Menu » (rectangle à coins arrondis, icône trois traits) apparaît en tête de l'en-tête de
  page ; ouvert, le rail glisse par-dessus avec un voile ; voile, Échap ou un choix d'entrée le referment ; le focus va
  à l'entrée active et revient au bouton. Porté par `rail.js` / `Rail.tsx`, pareil partout. DESIGN_SYSTEM §8 est
  réécrit dans ce sens.

### Pilotage : ce qui bouge en dehors du rail
- **Franchisés Master** : une entrée ; ses écrans `masterZones`, `masterRemu`, `masterVue`, `masterRole` deviennent les
  onglets d'une même entrée (mécanisme `GROUPES` d'`app.js`, comme Visites ou Budget).
- **Complétude ERP** : une entrée ; `completude`, `catSections`, `verifRecettes`, `paramProduits` en onglets.
- **Paramètres de l'assistant** (`assistantParametres`) quitte le rail ; l'écran reste joignable par son adresse et
  depuis l'Assistant de la marque (lien), et le portail Agents IA porte ce réglage.
- Les adresses `#/…` existantes de chaque écran devenu onglet continuent d'ouvrir cet onglet.

### Les autres portails : ce qui bouge en dehors du rail
- Formation : les 5 liens vers des catégories de vidéos quittent le rail (la médiathèque y mène).
- Ouvertures : « CRM — recrutement ↗ » quitte le rail (la liste des portails y mène).
- Commercial : le bloc « Réseau · N magasins » va en tête du Tableau de bord ; l'état de l'envoi des e-mails va dans
  Paramètres (et s'y signale en rouge s'il n'est pas réglé).
- Agents IA : la barre « Troop · Back office » du haut disparaît ; « Ouvrir Troop ↗ » dans Applications ; la bande des
  postes reste dans la page, sous l'en-tête.
- Marketing : « Contrôle des posts » et « Contrôle des publications » = une entrée « Contrôle des publications » à deux
  onglets. Le sélecteur garde sa règle : il n'apparaît que pour une session ouverte par le ticket du cockpit.
- Recrutement : les favoris ronds, les boutons Candidat / Note / Aller à et « Rafraîchir » quittent le rail (Aller à
  reste au clavier, ⌘K) ; « Agences », « Retours agences », « Biens proposés » = une entrée « Agences » à trois onglets ;
  « Portail de formation ↗ » et « Suivi franchisé ↗ » quittent le rail (la liste des portails y mène) ; les groupes ne
  se replient plus.

## Laissé au constructeur
- Le nom exact des fonctions et des classes, la forme de la définition passée au composant.
- Comment chaque portail obtient le nom et le rôle du compte s'il ne les a pas déjà.
- La mécanique d'onglets dans le Marketing et le CRM pour les entrées fusionnées.
- L'ordre des livraisons (cockpit d'abord conseillé : il porte la route des compteurs).
- Les tests : au moins les copies identiques, la route `/ecrans/vue` (siège de tout portail, jeton des portails limité à
  ses deux préfixes, `marketing-` et `recrutement-`, clé tronquée à 40), la fusion des listes déclarées, la lecture par portail, et un essai Playwright du rail de chaque portail (haut et
  pied fixes, tiroir sous 1024 px).

## Annexe — le contenu des rails (identique à la maquette)

**Pilotage** · recherche · groupes :
- Aujourd'hui : Résultat (`resultatJour`), Demandes franchisés (`demandesFranchises`, compteur), Tâches & contrôles
  (`controle`, compteur), Visites (`suiviTableau`).
- Franchisés : Fiche & scoring (`ficheFranchise`), Équipe & ventes (`ventes`), Budget (`budget`), Formations
  continues (`formationsContinues`), Franchisés Master (onglets Zones, Rémunération, Vue, Rôle).
- Produits : Catalogue (`catalogue`), Comptoir (`planogramme`), Promotions (`promoTableau`), Benchmark (`benchmark`),
  Objectifs produits (`mktObjectifs`).
- Contrôle des données : Flux & poubelle (`verifFlux`), Matières & inventaires (`verifMatieres`), Frais fixes
  (`fraisFixes`), Complétude ERP (onglets Jauges, Catégories, Recettes, Paramétrage), Audit fournisseurs (`audits`).
- Marque : Fonds & Royalties (`fonds`), Présence Google (`reputation`), MétaDonnée (`mdFormulaires`).
- Outils magasin : Tablette vendeuses (`tablette`), Primes (`primesApp`), Assistant de la marque (`assistantMarque`),
  Agents des magasins (`assistantCoachs`).
- Administration : Paramètres (`parametres`), Reporting automatisé (`reporting`), Journal & diagnostic (`journal`).
- Applications ↗ : Caisse, Autocontrôle qualité, Application employé, Catalogue des manuels.

**Formation** : Formation (Accueil, Formation continue, Postes, Données du panel) · SOP du magasin (Ouverture, Journée
de travail, Fermeture, La tablette) · Rédaction (Rédaction des SOP, Compétences ↔ SOP, Compétences produit) ·
Médiathèque (Gérer les vidéos, Toute la médiathèque ↗) · Documents (Catalogue des manuels ↗, Dépliant des manuels ↗).

**Ouvertures** : Ouvertures (Dossiers en ouverture, Countdown et tâches, Agenda des ouvertures) · Formation du
franchisé (Candidats en formation, Formations, Guide et démarches, Compétences, Guide formations et compétences) ·
Examens (Examens théoriques, Banque de questions, Formateurs, Renouvellements) · Après l'ouverture (Équipes des
magasins) · Administration (Réglages de l'application). Le menu reste défini une fois (`ouvertures.js`, `MENU`).

**Commercial** · action Nouveau bureau : Terrain (Ma semaine, Prospection, Suivi des offres, Mes gains) · Bureaux ·
webshop (Tableau de bord, Leads Meta, Bureaux et clients, Offres bons et catalogues, Accords de remise, Échantillons) ·
Administration (Modèles d'e-mail, Paramètres) · Applications (Suivi mobile ↗).

**Agents IA** : Qui (Accès, Personnes, Budget) · Les postes (Bilan des agents, Tous les postes, Tous les rapports) ·
Troop (Humeurs, Danses, Réglages de Troop) · Suivi (Consommation, En direct, Activité) · Applications (Ouvrir Troop ↗).

**Marketing** (siège) · action Nouvelle campagne : Pilotage (Tableau de bord, Calendrier marketing, Médiathèque) ·
Campagnes (Campagnes, Offres, Imprimés, Marketing en magasin) · Réseaux sociaux (Calendrier éditorial, Créer un post,
Repost automatique, Grille Instagram, Publicités Meta, Formulaires de leads) · Boutiques (Bilan des boutiques, Avis &
fiches Google, Contrôle des publications, Espace franchisé, Fidélité & CRM) · Budget & performance (Fonds marketing,
Performance, Agences & prestataires) · Administration (Paramètres & connexions, Compte Google, Types de campagne,
Adresses et réglages, Variables et clés). Le rail du franchisé (Ma boutique…) prend le même dessin, son contenu ne
change pas.

**Recrutement** · recherche · action Nouveau candidat : Candidats (Candidats, Nouveaux, Questionnaires, Rendez-vous,
Messagerie) · Acquisition (Leads, Commerciaux, Newsletters, Analyse) · Développement (Étude de faisabilité, Assistant
expansion, Agences, Emplacements, Localisations, Réseau) · Dossiers (Candidats franchisés, Contrats, Fichiers,
Documents, Application mobile) · Administration (Paramètres, Aide). Les compteurs d'aujourd'hui restent, en chiffres.
