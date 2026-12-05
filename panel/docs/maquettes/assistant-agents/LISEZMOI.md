# Assistant IA : l'équipe des agents — maquette (04/12/2026)

Demande de Sam : dans `dashboard/?shop=2&vue=assistant`, « présenter tous les agents, leur fonction et leur humeur (pour le
magasin) ; on clique, il propose des to-do adaptés au franchisé. Fais un mock + screenshot et on décide après ».

**Rien n'est codé.** L'« après » est dessiné dans la vraie page par `capturer.cjs` (HTML et CSS injectés).

**Tour 2** (04/12/2026, Sam, devant les vignettes et le clic dessous) : « c'est le remplacement des agents déjà sur place
(coach, pierre…) » ; « je préfère [cette vue] mais il faut retravailler les vignettes ». Le tableau (B du tour 1) est écarté.

| Avant | Après |
|---|---|
| `avant.png` : les quatre assistants (Mr. Pierre, Le Coach, Coach Vente, Le Professeur) et la question | `vignettes-planche.png` : les trois dessins de vignettes, l'un sous l'autre |
| | `apres-v1-arrivee.png`, `apres-v1-clic.png` : **V1**, une rangée de douze |
| | `apres-v2-arrivee.png`, `apres-v2-clic.png` : **V2**, six par rangée, allégées |
| | `apres-v3-arrivee.png`, `apres-v3-clic.png` : **V3**, couchées, quatre par rangée |

## Ce que montre la maquette

- Les agents sont les 12 postes de Trooper (`TR_ROLES`, `trooper/src/caractere.php`), avec leurs portraits (5 humeurs par
  poste, `trooper/public/trooper/metiers/`). **Ils remplacent** la bande « Votre assistant » : Mr. Pierre, Le Coach, Coach
  Vente et Le Professeur ne sont plus proposés.
- Une vignette : le portrait (il porte l'humeur), le nom, une seule ligne en couleur (le chiffre qui explique l'humeur ;
  rouge, or, gris, vert). Plus de mot d'humeur ni de fonction sur la vignette : ils sont dans le panneau du clic.
- Triés du moins content au plus content.
- À l'arrivée, aucun agent n'est choisi : la question va à l'agent concerné (les quatre questions d'aujourd'hui restent).
- Un clic ouvre, sous les vignettes, ce que l'agent propose de faire au magasin, dans l'ordre, avec le bouton qui mène à la
  bonne page, puis la question posée à lui et ses questions toutes prêtes.
- V1 tient sur un écran, clic compris ; V2 garde les grands portraits mais le panneau du clic passe sous l'écran ; V3 est
  entre les deux.

## Les chiffres : ce qui est lu, ce qui est estimé

Lus en production le 04/12/2026 vers 19 h 20, en lecture seule, pour Corbais (magasin 2) :

- objectif du jour : 5 573 € pour 4 643 €, soit 120 % (`/exploitation/jour`) ; salaires du jour 32,5 % du CA HT ; invendus
  « rien déclaré au panel » ;
- semaine : 23 398 € contre 25 845 € l'an passé, −9,5 % ; panier 15,77 € (`/exploitation/reseau?periode=semaine`) ;
- tâches du 03/12 : 0 faite sur 13, 13 obligatoires manquées (`/taches/classement`) ;
- photos de contrôle de décembre : 4 notées 1 sur 5 le 04/12 (trois comptoirs, l'étiquetage en chambre froide), 9 en attente
  d'avis, 39 non rendues du 1er au 3 (`/controles/qualite?m=2026-12`). Les trois « à faire » du clic en viennent.

Estimé par moi, à confirmer au code :

- **l'humeur par magasin**. Trooper garde déjà un score et une humeur par magasin dans chaque mesure
  (`tr_jauge_mesurer`, `magasins`), mais son back office m'est fermé (401) : je n'ai pas pu les lire. Les humeurs de Contrôle
  qualité, Assistant de direction et Directeur financier sont recalculées avec l'échelle d'origine de Trooper ; celles
  d'Assistant technique, Spécialiste R.H., Spécialiste vente et Responsable production sont mon estimation ;
- **cinq postes n'ont pas de chiffre par magasin** aujourd'hui (marketing, community manager, acheteur, formateur, animateur
  réseau) : la maquette montre l'humeur et la phrase **du réseau** (lues sur l'accueil de Trooper), en gris, précédées de
  « Réseau : ».

## À décider

1. Le dessin des vignettes : V1, V2 ou V3.
2. Les cinq postes sans mesure par magasin : l'humeur du réseau en gris (comme dessiné), les cacher, ou leur donner d'abord
   une question par magasin.
3. D'où viennent les « à faire » : des règles, sans Claude (les questions les plus basses du poste, immédiat et gratuit), ou
   rédigés par Claude à chaque clic (plus riches, quelques secondes, un coût par clic).
4. Ce que le remplacement emporte : le ton de l'assistant (Paramètres › Ton de l'assistant), les réglages des coachs au
   cockpit (accents, objectifs 2026 du Coach Vente), le manuel du Professeur (au Formateur ?), les prix et bundles du Coach
   Vente (au Spécialiste vente ?).

    php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8120 -t <site> <site>/router.php &
    node panel/docs/maquettes/assistant-agents/capturer.cjs


## Code (04/12/2026 : « V1, 2 gris, 3 règles, 4 ok, code-le », puis « trop de texte sous les agents, faire apparaître le texte au survol »)

Ce qui est codé, et ce qui diffère de la maquette :

- **La rangée V1**, à la place des quatre assistants, sur la page Assistant IA et dans la fenêtre (téléphone, « Demander
  au Formateur »). Sous le portrait, **le nom seul** : la ligne de couleur de la maquette est retirée (demande du
  04/12/2026). Au survol, une petite carte : l'humeur (sa couleur), ce qui la cause, ce que l'agent suit. Au téléphone,
  sans survol, ces trois lignes sont dans le panneau du clic (`code-survol.png`, `code-telephone-clic.png`).
- **L'humeur du magasin ou du réseau.** La règle est générale : la mesure de Troop a une ligne pour le magasin → son
  humeur ; sinon celle du réseau, en gris, dite « réseau : ». Au banc, sur les chiffres de la production du 04/12/2026,
  dix postes sur douze sont mesurés pour Corbais ; le Formateur et le Responsable production n'ont que le réseau, le
  Community manager n'était pas mesuré (le banc n'a pas l'API du Marketing). La maquette en supposait cinq au réseau.
- **Les « à faire » par règles** (sans modèle) : plus plats que les exemples écrits à la main dans la maquette. Une règle
  dit quoi faire et quelle page ouvrir pour une question de Troop à l'humeur 4 ou 5 ; le constat chiffré de Troop sert de
  raison (« 13 tâches obligatoires d'hier pas faites »). Ce que le magasin ne peut pas faire seul n'est pas proposé.
- **Sans agent choisi**, l'agent que la question regarde répond, et la réponse le dit (« Contrôle qualité vous répond »).
- **Ce que le remplacement emporte** : « Ton de l'assistant » (Paramètres) ; au cockpit, l'écran devient « Assistant ·
  agents » et ne garde que les Questions posées (par agent), le métier du Spécialiste vente (ton, objectifs 2026, ce qu'il
  vérifie : il agit encore, le retirer aurait figé ces objectifs) et le tableau des KPI de ces deux moteurs. Le Professeur
  devient le Formateur, le Coach Vente le Spécialiste vente, dans Promotions, Formation et la fiche PDF d'un bundle.
- **Pas vérifié en vrai** : une réponse de Claude sous le nom d'un agent (pas de clé ici ; vérifié par les tests, avec un
  faux modèle). **Pas fait** : les vidéos d'instruction de l'Assistant IA et l'article de formation de l'onglet
  (`formation/data/formation/dashboard-onglets/art-dash-assistant.json`), qui décrivent l'écran d'avant.

Captures `code-*.png` : le vrai dashboard, magasin 2, la production lue en GET ; les deux lectures nouvelles viennent du
banc (un Troop local, base vide, qui mesure chaque poste sur la production à travers un relais en lecture seule ; aucun
contrôle n'« agit »), puis du module du dashboard.

    php panel/docs/maquettes/assistant-agents/banc/banc.php <banc>
    node panel/docs/maquettes/assistant-agents/capturer-code.cjs <banc>

## Le community manager mène droit à « Créer un post » (04/12/2026)

Sam : « le community manager qui demande les posts doit relier directement vers l'onglet Créer un post ».

| Avant | Après |
|---|---|
| ![avant](creer-post-avant.png) | ![après](creer-post-apres.png) |

Le bouton de « Publier les posts de la semaine » s'appelait « Ouvrir les réseaux sociaux » et ouvrait la page sur le
Calendrier. Il s'appelle « Créer un post » et ouvre l'onglet « Créer un post » (`creer-post-arrivee.png` : la barre
d'onglets à l'arrivée ; le cadre de l'espace boutique du Marketing est vide dans la capture, il n'est pas joignable du
banc). Les deux autres lignes du community manager gardent « Ouvrir les réseaux sociaux ».

    node panel/docs/maquettes/assistant-agents/capturer-creer-post.cjs <dossier avec avant.json et apres.json>

## L'humeur sous les pieds, le portrait qui grandit au survol (05/12/2026)

| | Avant | Après |
|---|---|---|
| Au repos | ![avant](ombre-avant.png) | ![après](ombre-apres.png) |
| Au survol | ![avant](ombre-avant-survol.png) | ![après](ombre-apres-survol.png) |

Une ombre floue et légère sous chaque agent, à la couleur de son humeur (rouge, ambre, gris, verts ; grise pour
l'humeur du réseau, aucune pour un poste pas mesuré) : on voit qui ne va pas sans rien survoler. Au survol, le portrait
grandit de 30 % depuis les pieds (101 × 88 px contre 78 × 68) et l'étiquette de détail s'ouvre comme avant. Première
version plus marquée (opacité .8), allégée à la demande (« plus léger », .45) ; au survol, la couleur de l'agent
survolé se renforce un peu (.68).

    node panel/docs/maquettes/assistant-agents/capturer-ombre.cjs <dossier avec avant.json> avant|apres

## Le rapport de quatre agents (05/12/2026)

« Spécialiste vente : les offres, rajouter. Spécialiste marketing : informe sur les promotions en cours et fait un
rapport (bundle, promotion, carte de fidélité, récurrence des clients). Contrôle qualité : suit les notes des contrôles
qualité. Formateur : s'il y a des produits en attente de validation de formation. »

| Agent | Avant | Après |
|---|---|---|
| Spécialiste vente | ![avant](rapport-specialiste-vente-avant.png) | ![après](rapport-specialiste-vente-apres.png) |
| Spécialiste marketing | ![avant](rapport-specialiste-marketing-avant.png) | ![après](rapport-specialiste-marketing-apres.png) |
| Contrôle qualité | ![avant](rapport-controle-qualite-avant.png) | ![après](rapport-controle-qualite-apres.png) |
| Formateur | ![avant](rapport-formateur-avant.png) | ![après](rapport-formateur-apres.png) |

Au clic sur l'agent, sous ses « à faire », « Son rapport » : un petit tableau (le chiffre en rouge ou en vert quand il
dit quelque chose), un bouton par page. Ce que le rapport demande au magasin s'ajoute aux « à faire » de Troop. Les
chiffres des captures sont ceux de Corbais le 05/12/2026, calculés par le code sur les réponses lues en ligne
(`rapports-banc.php`) : 6 offres en cours dont le jour est passé, 8 promotions en caisse, 101 inscrits à la carte,
34 % des clients reconnus reviennent chaque mois, 4 contrôles notés (tous à 1), aucune formation continue diffusée.

    php panel/docs/maquettes/assistant-agents/rapports-banc.php <dossier des réponses>
    node panel/docs/maquettes/assistant-agents/capturer-rapports.cjs <dossier> avant|apres

## Le Spécialiste vente : les bureaux et la livraison (05/12/2026)

« Rajoute dans le spécialiste des ventes tout ce qui a trait au développement bureau, livraison… via les API TF Buddy. »

| Avant (les offres seules) | Après |
|---|---|
| ![avant](rapport-specialiste-vente-bureaux-avant.png) | ![après](rapport-specialiste-vente-bureaux-apres.png) |

Son rapport a trois groupes : Offres ; Bureaux et entreprises ; Commandes et livraison. Tout vient des pages qui lisent
TF Buddy par son API, réduit à des comptes (aucun nom). Corbais le 05/12/2026 : 1 demande de bureau à valider (reçue le
04/12), 1 hors zone, aucun bureau créé sur 2 demandes en 30 jours, le formulaire en ligne, 50 entreprises actives sur
717 ; 29 commandes du jour (3 du webshop, aucune de bureau), aucune à livrer, 26 pour demain, aucune commande de bureau
en 7 jours. « Bureaux livrés » et « Tournées du jour » disent « pas lu » : TF Buddy ne les ouvre qu'au compte du magasin,
qui n'est pas connecté depuis l'outil de capture — connecté sur l'appareil du magasin, le rapport part avec lui.

    node panel/docs/maquettes/assistant-agents/capturer-rapports.cjs <dossier> apres specialiste-vente bureaux-apres
