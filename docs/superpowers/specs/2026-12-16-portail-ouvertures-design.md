# Portail « Ouvertures » — la pré-ouverture séparée du manuel opératoire (16/12/2026)

## Intention
Sam : « il faut créer un portail à part pour éviter de mélanger la formation pré-ouverture (rétro-planning, Gantt,
application, suivi, compétences…) et la formation SOP, manuel opératoire, et autre ». Chaque consultant ne voit que son
métier : amener un franchisé jusqu'à l'ouverture d'un côté, le manuel du réseau des magasins qui tournent de l'autre ; la
matrice des accès ouvre l'un sans l'autre.

Décisions de Sam dans la conversation :
- un portail à part ;
- **les compétences sont celles du franchisé avant l'ouverture** : elles vont dans Ouvertures ;
- **l'approche 2** (ci-dessous) : un portail, un seul menu, les écrans existants gardés tels quels ;
- **Compétences, partagées** : la liste des compétences du franchisé et le guide « formations et compétences » (`rfform`)
  vont dans Ouvertures ; le lien compétences ↔ SOP (`sopcomp`) et les « compétences produit » du panel
  (`#/rfcompetences/produit`) restent dans Formation (rédaction du manuel, équipes des magasins) ;
- **la phase « Ouverture »** des formations (la période de lancement, 6 semaines, KPI et développement commercial) va
  dans Ouvertures avec la pré-ouverture ; Formation garde la phase « continue ».

## Ce qui existe aujourd'hui
- **Suivi franchisé** (`/suivi-franchise/`, `formation/public/suivi-franchise/`, noyau `sf.js`, `window.SF_PAGE`) :
  Dossiers en ouverture, Countdown et tâches (le rétro-agenda), Agenda des ouvertures (le Gantt), Équipes des magasins,
  Réglages (dont « Régler l'application » du franchisé). Éteint tant que `sf.actif` ≠ '1' (#691).
- **Formation des candidats** (`/formation-candidats/`, même noyau, son seul `index.html`) : Candidats en formation,
  Formateurs, Examens théoriques (résultats), Renouvellements.
- Ces deux pages ont `garde.js` avec `data-siege="1"` sans `data-portail` (donc « pilotage »), ne sont ni dans le menu
  « Portail » ni dans la matrice, et leur identité de signature (`sf_qui`, `formation/src/suivi_franchise/qui.php`) vient
  du lien signé par le CRM (`?de=`, cookie `sf_qui`), pas de la connexion commune `erp_s`.
- **Portail Formation** (`/formation/`, rail défini dans `formation/public/formation/portail.js`, `PORTAIL.rail`, lu par
  `formation.js`) mêle : Formations par phase (pré-ouverture, ouverture = lancement 6 semaines, continue) et Démarches
  (guide pré-ouverture, `#/rfpre`), Formation continue, Examens théoriques (la banque, `#/rfexamens`), Postes,
  Compétences, Données du panel ; Opérationnel (Ouverture, Journée, Fermeture, Tablette, Rédaction des SOP) ;
  Médiathèque ; Documents.
- Les applications du franchisé (`/suivi-franchise/app/`, PIN) et des formateurs (`/suivi-franchise/formation/`, jetons)
  sont utilisées sur des téléphones, par QR code et par le relais du CRM.

## Objectifs
- Un 7e portail **« Ouvertures »** (sigle `O`) : dans le menu « Portail » de chaque rail, dans la page « où allez-vous ? »
  de la connexion, et une colonne dans la matrice des accès (`/connexion/comptes/`).
- Un seul menu sur chaque écran du portail :
  ```
  Ouvertures                    Dossiers en ouverture · Countdown et tâches · Agenda des ouvertures
  Formation du franchisé        Candidats en formation · Formations (pré-ouverture, ouverture) · Guide et démarches ·
                                Compétences · Guide formations et compétences · Examens théoriques (banque et
                                résultats) · Formateurs · Renouvellements
  Après l'ouverture             Équipes des magasins
  (pied)                        Réglages de l'application
  ```
- Le portail Formation ne montre plus ces écrans :
  ```
  Formation                     Accueil · Formations (continue) · Formation continue · Postes · Données du panel
  Opérationnel                  Ouverture · Journée de travail · Fermeture · La tablette · Rédaction des SOP ·
                                Compétences ↔ SOP · Compétences produit
  Médiathèque                   (inchangé)
  Documents                     (inchangé)
  ```
- Connexion commune : on entre dans Ouvertures sans se reconnecter (session `erp_s`), et la personne connectée signe ce
  qu'elle fait dans le suivi (son nom, pas « Siège »).

## Non-objectifs
- Aucune donnée ne bouge : tables `for_*`, `for_sf_*`, `for_cdn_*`, `for_fmt_*`, `for_exam_*`, `for_gd_*` inchangées ;
  aucune route d'API renommée.
- Les applications du franchisé et des formateurs : mêmes adresses, même connexion (PIN, jetons), même relais du CRM.
- Aucun écran réécrit : ceux du suivi gardent `sf.js`, ceux pris à Formation gardent le code de Formation.
- `sf.actif` reste comme il est (éteint) : l'allumer est une décision à part.

## Anti-objectifs (échec même si « ça marche »)
- Un consultant qui avait accès à ces écrans par Formation le perd le jour de la mise en ligne.
- Un franchisé ou un formateur dont l'application, un QR code ou un favori cesse de marcher.
- Deux menus différents selon l'écran où l'on est dans Ouvertures.
- Un écran pré-ouverture encore atteignable par le menu de Formation.

## Approches
1. **Tout réécrire dans une seule application** (style `sf.js`) : un seul moteur, mais les quatre écrans de Formation
   (Compétences, Formations pré-ouverture, Guide et démarches, banque d'examens) sont riches ; le plus long, risque de
   régression.
2. **Un portail, un seul menu, deux moteurs dessous** — RETENUE par Sam : les écrans du suivi et des candidats restent
   sur leur noyau ; les écrans pré-ouverture de Formation sont servis par le code de Formation sous l'adresse du portail,
   avec le menu Ouvertures ; Formation ne les montre plus.
3. **Juste des liens** (le portail pointe sur le Suivi franchisé, Formation retire ses entrées) : le moins cher, mais les
   écrans pré-ouverture s'ouvrent dans le décor de Formation ; le mélange reste.

## Le comment (décidé)
- **Adresses** : `/ouvertures/` sert la page du suivi et des candidats (une page `sf.js` dont `SF_PAGE` porte tout le menu
  ci-dessus) ; `/ouvertures/formation/` sert l'application de Formation en mode « Ouvertures » (même code, son rail
  remplacé par le menu Ouvertures, seuls ses écrans pré-ouverture atteignables). Chaque entrée du menu qui vit dans
  l'autre moteur est un lien vers l'autre adresse (même hôte : la session suit). Apache : alias dans `shared/bin/deploy.sh`,
  API à côté (`/ouvertures/api/cockpit`, `/ouvertures/formation/api/cockpit`) comme `/suivi-franchise/`.
- **Anciennes adresses** : `/suivi-franchise/` (la page des consultants seulement) et `/formation-candidats/` renvoient vers
  `/ouvertures/` au même écran (`#…` gardé, `?de=` gardé) ; `/suivi-franchise/app/`, `/suivi-franchise/formation/` et
  `/suivi-franchise/api/…` ne bougent pas. Un ancien favori de Formation vers un écran pré-ouverture (`#/rfcompetences`,
  `#/rfpre`, `#/rfexamens`, `#/rfform`, `#/rfformations/pre…`, `#/rfformations/ouv…`) mène au même écran sous `/ouvertures/formation/`.
- **Liens croisés** : une compétence qui cite un poste ou une SOP, une SOP qui cite une compétence : le lien ouvre l'autre
  portail au bon écran.
- **Matrice et droits** : `ouvertures` ajouté à `ERPC_PORTAILS` dans `shared/src/erp_connexion.php` ET dans sa copie
  identique du CRM (`recrutement/app/crm/api/lib/erp_connexion.php`), `CONNEXION_NOMS`, `accesPortailsDe` (url
  `/ouvertures/`). Les pages d'Ouvertures ont `data-portail="ouvertures"`. Côté API (`connexionPortailDe`) :
  `/formation/suivi-franchise/*` → `ouvertures` ; les autres `/formation/*` restent `formation` mais sont aussi permis à un
  compte qui a `ouvertures` (les écrans pré-ouverture les lisent et les écrivent).
- **Personne ne perd l'accès** : à la mise en ligne, chaque compte qui a `formation` reçoit aussi `ouvertures` (une fois,
  journalisé) ; l'administrateur retire ensuite ce qu'il veut dans la matrice.
- **Signature** (choix de Claude, après relecture) : `sf_qui_verifie()` lit la session `erp_s` EN PREMIER (nom du compte,
  fonction « Ouvertures »), avant le lien `?de=`, le cookie `sf_qui` et la console : une personne connectée signe
  toujours de son nom, jamais d'une ancienne identité du CRM restée en cookie.

## Laissé au constructeur
- Comment `portail.js` / `formation.js` choisissent leur rail et filtrent leurs écrans selon l'adresse (un réglage déclaré
  par la page, comme `SF_PAGE`).
- Les tests : la matrice à sept portails, `connexionPortailDe`, les renvois des anciennes adresses, la signature `erp_s`,
  la copie identique `erp_connexion.php` (`tests_connexion.php`, `recrutement/tools/check-traduction.sh`), `tests_portails`.
- La mise à jour de `docs/PORTAILS.md`, `formation/CLAUDE.md` et des maquettes avant / après (montrées à Sam avant de coder).
