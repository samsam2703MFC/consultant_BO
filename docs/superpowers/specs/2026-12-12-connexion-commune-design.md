# Connexion commune des consultants — par téléphone et SMS (12/12/2026)

## Intention
Sam : « au niveau du login on aura un log in général pour tous les consultants (vérifier comme c'est prévu), avec une
matrice de quel consultant a accès à quel portail ; l'accès sera le numéro de téléphone et on envoie un SMS de connexion
(valable 24 h) », puis, sur les maquettes validées (`docs/maquettes/connexion-commune/`) : « Coder les maquettes ».
Ce qui était prévu (registre `docs/PORTAILS.md`, règle 4) : « Connexion commune : identifiants de l'ERP, cookie de session
signé partagé par les quatre portails ». Aujourd'hui chaque portail a la sienne : mot de passe unique du siège (cockpit,
Formation, Commercial), comptes e-mail + mot de passe du CRM (`crm_users`), connexion ERP de Troop, celle de
l'application Marketing.

## Objectifs
- Une page de connexion pour tous les consultants du siège : le numéro de mobile → un SMS (code à 6 chiffres + lien) →
  la session, ouverte 24 h sur l'appareil.
- Une matrice : chaque consultant × les six portails (Marketing, Recrutement, Formation, Pilotage, Agents IA,
  Commercial — Sam : « sa propre colonne ») ; un rôle Administrateur qui gère la matrice.
- Après la connexion : le choix du portail (seulement ceux permis ; un seul = on y entre). Le menu « Portail » des rails
  ne montre que les portails permis.
- Passer d'un portail à l'autre sans se reconnecter, même d'un hôte à l'autre (`crm.atelierby.be`, `atelierby.be`,
  l'adresse IP du serveur).
- Portails branchés dans ce lot : Pilotage (cockpit), Formation, Commercial (`/commercial/`), Recrutement (CRM),
  Agents IA (Troop).
- Ce qui se referme (Sam : « Siège seulement ») : les pages et routes du SIÈGE (Pilotage, Formation, Commercial, Agents
  IA, réglages) exigent une session ; les pages des magasins (dashboard, production, tablette, caisse) restent ouvertes
  comme aujourd'hui (mode « ouvert » du 13/11/2026).

## Non-objectifs
- L'application Marketing (`marketing/app/`, React, livraison à part) : sa connexion ne change pas dans ce lot ; elle
  reste dans la matrice et dans le menu (lot suivant).
- Les magasins et les franchisés : leur connexion (code du magasin, console franchisé) ne change pas.
- Les candidats (questionnaires, application du countdown) : rien ne change.

## Anti-objectifs (échec même si « ça marche »)
- Quelqu'un enfermé dehors le jour de la mise en ligne : les anciennes connexions RESTENT jusqu'à ce qu'un
  administrateur les retire lui-même (interrupteur de la matrice), et seulement quand au moins un administrateur actif
  s'est déjà connecté par SMS.
- Savoir si un numéro a un compte en essayant (énumération), ou deviner un code par force brute.
- Un lien ou un code qui sert deux fois ; une redirection ouverte vers un site tiers.

## Contraintes
- Une base commune (celle de l'ERP) ; tables hors préfixe permises : `erp_` seulement (règle des portails).
- https seulement : un portail servi en http par une adresse IP n'a pas de connexion commune (le cookie est `Secure`) ;
  `garde.js` force déjà https.
- Clés : `erp_cles`, par son accesseur dans chaque exécution (aucune requête SQL directe ailleurs).
- SMS : SMSAPI, réglé et payé dans le CRM (jeton `smsapi_token` d'erp_cles, réglages `smsapi_from`, base .com/.pl).
- Design system v2 (maquettes) : rectangles, bordeaux, Gotham, gris chauds, aucun emoji en couleur.

## Approches
1. **Le service de connexion dans le cockpit (`shared/`), un jeton d'échange d'un hôte à l'autre (retenue)** : la page
   `/connexion/` du cockpit existe déjà et sert Formation, Commercial ; le cockpit garde les tables `erp_comptes`… ; le CRM
   et Troop échangent un ticket d'une minute contre leur propre cookie, sur leur hôte. Le SMS part par le CRM (route
   d'intégration, jeton de service) : un seul fournisseur réglé.
2. Un cookie posé sur le domaine parent (`.atelierby.be`) : plus simple, mais ne couvre pas l'adresse IP ni un autre
   domaine, et partage le jeton avec tous les sous-domaines (site, webshop…).
3. Passer par la connexion de l'ERP (TFBuddy, téléphone + mot de passe), comme Troop : ce que le registre prévoyait,
   mais Sam veut un SMS, sans mot de passe, et des consultants qui ne sont pas tous dans l'ERP.

## Ce qui est décidé
### Données (`shared/src/connexion.php`, créées par le cockpit ; lues par le CRM et Troop)
- `erp_comptes` : id, nom, telephone (E.164, unique), email, portails (liste séparée par des virgules, parmi
  `marketing,recrutement,formation,pilotage,agents,commercial`), admin (0/1), actif (0/1), cree_le, cree_par, maj_le, maj_par,
  derniere_connexion, derniere_portail.
- `erp_connexion_codes` : id, compte_id, code_hash (sha256 du code), lien_hash (sha256 du jeton du lien), expire (15 min),
  essais, utilise_le, ip, retour.
- `erp_sessions` : jeton_hash (clé), compte_id, hote, expire (24 h), cree_le, vu_le, ua. Une session par appareil et par
  hôte.
- `erp_tickets` : ticket_hash, compte_id, session_expire (l'expiration de la session d'origine), expire (60 s),
  utilise_le.
- `erp_connexion_essais` : cle (téléphone ou IP), quand — pour les freins.
- `erp_connexion_reglages` (cle, valeur, maj_le, maj_par) : `telephone_seule` (0 par défaut) — 1 = les anciennes
  connexions du siège sont refusées (mot de passe du siège : cockpit, Formation, Commercial ; e-mail + mot de passe du
  CRM). Une table `erp_` : les trois dépôts la lisent sans passer par un réglage d'un autre portail.
- **Une bibliothèque copiée** `erp_connexion.php` (comme `cles.php`) : la MÊME copie dans le cockpit (`shared/src/`),
  le CRM (`app/crm/api/lib/`) et Troop (`trooper/src/`) — lecture de `erp_s`, compte, portails, échange du ticket,
  réglage. Seul le cockpit envoie les SMS et écrit les comptes. Un test vérifie que les copies sont identiques.

### Règles
- **Envoi** `POST /acces/telephone {telephone, retour?}` : numéro normalisé E.164 (Belgique par défaut). Réponse
  toujours la même (« Si ce numéro a un accès, un SMS est parti »), qu'il existe ou non. Freins : 3 SMS / 15 min et 10 / jour
  par numéro, 20 / 15 min par adresse IP. Un nouveau code annule les précédents. Texte FIXE : « L'Atelier By : votre code
  de connexion est 481 207. Ou ouvrez : <lien> — valable 15 min, ne le partagez pas. » (lien =
  `<cockpit>/connexion/?l=<jeton 22 car.>`).
- **Code** `POST /acces/code {telephone, code}` : 5 essais au plus par code, puis il meurt ; comparaison en temps constant.
  **Lien** `POST /acces/lien {l}` (la page le poste au chargement : un GET d'antivirus ne consomme rien). Réussi →
  session 24 h, cookie `erp_s` (HttpOnly, Secure, SameSite=Lax, path=/, hôte seul), `derniere_connexion`.
- **Identité** : `accesIdentite()` du cockpit reconnaît `erp_s` → `role siege`, `source telephone`, `nom`, `compteId`,
  `portails`, `admin`. Une page ou une route d'un portail non permis : 403 (« Vous n'avez pas accès à ce portail ») —
  Formation pour `/formation/*`, Commercial pour `/commercial/*`, Pilotage pour le reste du siège. Les anciennes
  connexions du siège valent encore tant que `telephone_seule` = 0 (identité « Siège », tous les portails).
- **Siège seulement** : en mode « ouvert », une route du siège (hors routes des magasins, de la tablette, de la caisse,
  de la console franchisé et des intégrations par jeton de service) exige une identité siège (session ou ancienne
  connexion) ; les pages du siège renvoient vers `/connexion/?retour=…`.
- **Passer d'un hôte à l'autre** : le menu « Portail » mène à `<cockpit>/connexion/aller?vers=<clé du portail>` : session
  valable et portail permis → ticket d'une minute, redirection vers l'adresse DU PORTAIL (`accesPortails`, jamais une
  adresse reçue) + `?erp_ticket=…`. Le portail l'échange (`POST …/erp/ticket`) contre sa propre session `erp_s` de
  même fin, puis retire le ticket de l'adresse. Même hôte : rien à échanger, le cookie est là.
- **Après la connexion** : `?retour=` (même origine) sinon l'écran « Bonjour, où allez-vous ? » (portails permis, dernière
  visite) ; un seul portail permis → on y va.
- **Déconnexion** : retire la session de l'hôte (et le cookie) ; « Se déconnecter partout » (dans la matrice, par
  consultant) retire toutes ses sessions.
- **Matrice** `/connexion/comptes/` (page du cockpit, administrateur) : liste (Actifs · En attente · Désactivés,
  recherche), une case par portail (enregistrée au clic), Administrateur, dernière connexion, état (Actif · SMS envoyé =
  jamais connecté · Désactivé) ; « ＋ Ajouter un consultant » et la fiche (nom, mobile, e-mail, portails, administrateur,
  « Envoyer un SMS de connexion », « Désactiver » / « Réactiver ») ; « Retirer les anciennes connexions » (interrupteur,
  grisé tant qu'aucun administrateur ne s'est connecté par SMS). Ouverte aussi par l'ancienne connexion du siège tant
  qu'elle vaut (mise en route : le siège crée les premiers comptes). Le dernier administrateur actif ne peut pas être
  retiré ni désactivé. Journal (`journalAdd`) de chaque changement.
- **CRM** : l'écran de connexion propose « Se connecter avec mon téléphone » (vers la page commune, `retour` = le CRM) ;
  `POST /erp/ticket` ; `crm_current_user()` reconnaît `erp_s` (portail `recrutement` exigé) et le relie à un compte
  `crm_users` par `erp_compte_id`, sinon par l'e-mail que la matrice porte (écrit par un administrateur, jamais par la
  personne) quand ce compte n'est pas encore relié (`crm_users` n'a pas de téléphone) ; sinon créé, rôle consultant (le rôle administrateur du CRM ne change pas). Les étapes,
  l'audit, les rappels gardent leurs ids. `telephone_seule` = 1 : l'e-mail + mot de passe est refusé.
- **SMS** : `POST /v1/integration/recrutement/sms-connexion` du CRM (jeton de service `X-Service-Token`, avant
  l'authentification) envoie le texte reçu au numéro reçu par SMSAPI — un SMS de connexion seulement (texte qui commence
  par « L'Atelier By : votre code de connexion »), jamais une copie de supervision.
- **Troop** : `tr_moi()` reconnaît `erp_s` (portail `agents`) → la personne de ce téléphone (`ai_tro_personnes`, créée
  consultant si absente) ; PDG si le téléphone est dans `acces.pdg`. Sa propre connexion ERP reste (ses outils ERP en
  ont besoin) et n'est pas coupée par `telephone_seule`.
- **Menu « Portail »** : `portails` de `/acces/moi` ne garde que les portails permis du compte (tous pour l'ancienne
  connexion du siège) ; chaque lien passe par `connexion/aller` quand l'hôte diffère.

## Laissé au constructeur
Les textes exacts des messages d'erreur, la mise en page fine (les maquettes font foi), l'ordre des colonnes de la
matrice, la purge des tables (sessions et codes expirés, au passage).
