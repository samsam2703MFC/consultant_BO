# La caméra du comptoir : visuel, quantité, alerte de recuisson (28/12/2026)

État : construit le 28/12/2026 sur demande de Sam (« écris l'entièreté du module, avec le module de comptage, de mappage de
produits, tout ce qui est nécessaire, le module de post API, avec les tests », puis « rajouter pour chaque produit la
bibliothèque d'entraînement des photos »). Pas en ligne, aucune caméra achetée, aucune photo réelle lue. Ce qui a changé
en construisant est au § « Construit », qui prime sur le reste du document.

## Intention
Sam : « analyse de caméra IP en live pour reconnaître des produits (croissants), les compter en shop, et alimenter le
stock », puis « je dois 1. vérifier le visuel du produit 2. la quantité en magasin 3. en fonction de ça vérifier les
stocks et relancer les alertes de recuisson », et « nouveau module ». Pour la lecture des images : « A. IA en ligne, une
photo toutes les 5 min », sans boîtier en magasin (« on ne peut pas tout garder en ligne ? »).

Le but : que le magasin remette des croissants au four avant d'en manquer, sur ce qu'il y a vraiment au comptoir et non
sur ce que le plan suppose. Un test : Gosselies (magasin 3), le croissant nature (produit 1610006), un bac, deux semaines.

## Ce qui existe aujourd'hui
- **Le suivi heure par heure** (`pfSuivi`, `ep_production_flux_suivi`, `panel/src/production_flux.php`) : stock =
  report de la veille + sorti − vendu, projeté sur la prévision des derniers mêmes jours ; il rend le premier manque, le
  verdict (rupture, manque, trop) et un conseil en pièces et en plaques. La carte « La vitrine » du dashboard le montre.
- **Ses trois faiblesses, que la caméra corrige :**
  1. « sorti » est la quantité *prévue* tant qu'une cuisson n'est pas validée, et la page de validation est retirée
     depuis le 23/10/2026 : en pratique le calcul suppose que le plan a été cuit ;
  2. le jeté du jour est affiché mais pas déduit ;
  3. les tickets du jour peuvent avoir une dizaine de minutes de retard.
- **Le stock minimum de recuisson** par catégorie (`stockMin`), la dernière heure de recuisson (`limite`), les pièces par
  plaque et l'avance du four (`avance`, 45 min par défaut) se règlent déjà dans Production › Paramètres.
- **Les notifications** du dashboard (`shared/src/push.php`, `pushDiffuser`) vont aux appareils abonnés du magasin.
- **L'IA lit déjà des photos** contre une photo de référence, réponse contrainte par un schéma (`shared/src/anthropic.php`,
  contrôles photo). Clé : `erp_cles`, par son accesseur.
- **Le stock TF Buddy des croissants est fictif** (99 999 660 à Gosselies le 28/12/2026) et l'écrire demande le compte du
  magasin connecté. Un stock à zéro fait partie des contrôles qui rendent un produit invendable.

## Objectifs
1. Une photo du bac toutes les 5 minutes pendant l'ouverture, envoyée par la caméra elle-même.
2. **Visuel** : conforme, ou à revoir avec une raison (trop cuit, pas assez cuit, abîmé, mauvais produit, mal présenté).
3. **Quantité** : le nombre de pièces entières visibles, avec un degré de confiance.
4. **Stock** : ce nombre + la réserve saisie, comparé au stock attendu ; un écart inexpliqué demande un recomptage.
5. **Alerte** : « Croissants : il en reste 6, enfourner 20 », assez tôt pour que la fournée sorte avant le manque.
6. **Mesure** : à la fin du test, un tableau dit si le comptage est assez juste pour continuer.

## Non-objectifs
- Écrire tout seul dans le stock de TF Buddy : une personne confirme chaque envoi (§ Construit). Ouvrir ou fermer la vente.
- Compter la réserve ou le four par caméra ; suivre d'autres produits ou d'autres magasins pendant le test.
- Une vidéo en direct à l'écran, la détection de vol, reconnaître ou suivre des personnes.
- Entraîner notre propre modèle. Les photos gardées peuvent y servir plus tard, sur décision de Sam.

## Anti-objectifs (ce qui ferait échouer le test même s'il « marche »)
- Des alertes si fréquentes ou si fausses que l'équipe les ignore.
- Un chiffre périmé présenté comme actuel.
- Des photos où l'on voit des clients ou l'équipe, ou une caméra joignable depuis Internet.

## Approches
| | Ce que c'est | Pour | Contre |
|---|---|---|---|
| **A (choisie par Sam)** | Photo toutes les 5 min, lue par l'IA en ligne | Rien à entraîner, juge le visuel et compte | Coût par photo, moins sûr sur un tas, dépend d'Internet |
| B | Un ordinateur en magasin, un modèle entraîné | Continu, images sur place | Des centaines de photos à annoter, matériel à entretenir, juge mal la qualité |
| C | B pour compter, A pour le visuel | Le plus complet | Deux systèmes |

## 1. La caméra
- Dahua `IPC-HDW2649TM-S-IL=S2`, objectif 2,8 mm (champ 112° × 61°, netteté à partir de 1,0 m, PoE, FTP et SFTP).
  **La version sans « =S2 » est arrêtée par Dahua.** Une seule pour le test.
- Posée au-dessus du bac, à 1,0–1,5 m, sans vitre entre les deux si possible. Une vitre donne des reflets : à essayer
  avant de percer.
- Réglages : micro coupé ; éclairage de la caméra coupé ; zones de masquage sur tout ce qui n'est pas le comptoir ;
  mot de passe propre ; service à distance Dahua (P2P) coupé ; pas d'enregistrement vidéo ; heure par NTP.
- Réseau : aucune redirection de port sur la box. La caméra sort, personne n'entre.
- **À vérifier sur la caméra, au bureau, avant la pose** : (a) l'envoi programmé en SFTP — un guide et un utilisateur
  signalent des échecs avec des Dahua ; (b) l'intervalle de 5 minutes, non confirmé par la documentation lue. Si elle
  envoie plus souvent, le serveur garde une photo par tranche de 5 minutes. Si le SFTP échoue, on ne passe pas en FTP
  simple (mot de passe et photos en clair) : on s'arrête et Sam choisit la suite.

## 2. L'arrivée de la photo
1. Un compte SFTP par caméra sur le serveur du cockpit, enfermé dans son dossier, sans accès à un terminal. Le mot de
   passe est créé à l'ajout de la caméra, montré une fois, jamais gardé dans le dépôt. La connexion par mot de passe
   n'est permise que pour ces comptes. Un quota empêche une caméra de remplir le disque.
2. Toutes les minutes, `panel/bin/comptoir_cron.php` (un verrou, un seul passage à la fois) prend la photo la plus
   récente de chaque tranche de 5 minutes. L'heure retenue est celle de la réception.
3. La photo est **recadrée sur la zone du bac, puis l'originale est effacée aussitôt**. Seul le recadrage est gardé et
   envoyé à l'IA. Une photo illisible ou trop sombre est écartée, avec la raison.
4. Si le bac n'a pas changé depuis la dernière lecture (comparaison d'image locale), le comptage précédent est repris
   sans appel à l'IA. Une lecture a lieu au moins toutes les 30 minutes.

Les photos vivent hors du site public (`/var/lib/consulant_bo/prive/comptoir/`) et ne se lisent que par une route qui
vérifie la session et le magasin.

## 3. La lecture par l'IA
Envoyé : une à trois photos de référence du bac prises par la même caméra, le recadrage, la consigne. Rendu, contraint
par un schéma :

| Champ | Valeurs |
|---|---|
| `lisible` | oui, non |
| `bac_cache` | oui si une main, un plateau ou une personne cache une partie du bac |
| `personne_visible` | oui si un visage ou un corps reconnaissable apparaît |
| `quantite` | nombre de pièces entières visibles |
| `empile` | oui si des pièces en cachent d'autres (la quantité est alors un minimum) |
| `confiance` | haute, moyenne, faible |
| `visuel` | conforme, à revoir |
| `raison` | trop cuit, pas assez cuit, abîmé, mauvais produit, mal présenté, ou vide |
| `note` | une phrase |

Un comptage est **retenu** si la photo est lisible, le bac dégagé et la confiance haute ou moyenne. Sinon la lecture est
gardée comme « pas comptée » et ne sert ni au stock ni à l'alerte. Un bac vide est un comptage de 0, pas une photo
illisible. Une erreur ou un refus de l'IA est une photo pas comptée ; elle n'est pas rejouée, la suivante arrive.

**Le modèle** se choisit sur des photos réelles, pas sur le prix : les mêmes 60 photos comptées à la main passent sur
trois modèles de prix différents ; Sam choisit. Ordre de grandeur pour un bac, 144 photos par jour,
30 jours, sans compter les photos sautées (3 300 jetons lus et 500 écrits par photo : une hypothèse, à mesurer) :

| Modèle | Par mois |
|---|---|
| Haut de gamme | environ 100 $ |
| Milieu de gamme | environ 50 $ |
| Entrée de gamme | environ 3 $ |

Un plafond de 200 lectures par jour et par bac arrête les appels ; l'écran le dit. Pendant le test, ce coût est suivi à
part et ne prend pas dans le budget IA du magasin.

## 4. Le stock
- **En magasin** = dernier comptage retenu + réserve. La réserve (pièces cuites pas encore au comptoir) se saisit à la
  main et repart à zéro chaque matin.
- **Attendu** = comptage retenu précédent + fournées annoncées − vendu − jeté depuis. On part du dernier comptage, pas du
  plan, pour ne pas hériter de ses suppositions. Sans comptage du jour, il n'y a pas d'attendu.
- **Le nombre monte** : une fournée est arrivée. Elle est notée « vue par la caméra », ce n'est pas une anomalie.
- **Le nombre baisse sans vente** : si l'écart dépasse 5 pièces et 25 % sur trois comptages de suite (le temps que les
  tickets arrivent), l'écran demande « Recomptez les croissants ». Le nombre saisi devient le nouveau départ. Aucune
  cuisson n'est lancée sur un écart non résolu, et l'écran n'accuse personne.
- Le stock calculé du cockpit reste affiché à côté, pour voir l'erreur du plan.

## 5. L'alerte de recuisson
`pfSuivi` reçoit le stock réel d'un produit à l'instant présent (paramètre facultatif ; sans lui, rien ne change pour les
autres produits). La prévision, le stock minimum, les cuissons à venir et l'arrondi à la plaque restent les siens.

L'alerte part quand toutes ces conditions sont vraies :
1. deux comptages retenus de suite donnent un manque ;
2. le manque prévu arrive dans moins de l'avance du four + 15 minutes (60 minutes par défaut) ;
3. l'heure limite de recuisson de la catégorie n'est pas passée ;
4. aucun recomptage n'est en attente, et aucune fournée n'est déjà annoncée pour couvrir ce manque.

Le message : « Croissants : il en reste 6, enfourner 20. » Deux réponses, dans la notification ou sur l'écran :
- **C'est au four** (quantité modifiable) : la fournée est annoncée pour maintenant + l'avance du four. L'alerte se ferme.
- **Pas nécessaire** : silence sur ce produit pendant 60 minutes.

Sans réponse, un seul rappel après 20 minutes, puis plus rien pour ce manque. Une notification non reçue expire après
15 minutes : une alerte de 10 h ne doit pas arriver à midi. L'alerte se ferme seule si le comptage remonte.

**Le visuel à revoir** suit la même voie, à part : deux lectures de suite, une notification par fournée, « Croissants : à
revoir, trop cuits », avec la photo sur l'écran. Le module ne dit jamais de jeter.

## 6. L'écran
Une page « Comptoir » dans La journée du dashboard magasin, et le nombre vu par la caméra dans la fiche du produit de la
carte « La vitrine ». **Maquette « avant / après » validée par Sam avant toute modification du dashboard.**

```
Comptoir                                            photo de 10 h 15
┌──────────────────────────┐   Croissants
│                          │   6 au comptoir      Visuel conforme
│      photo du bac        │   0 en réserve  [modifier]
│                          │
└──────────────────────────┘   Manque prévu vers 11 h

   Enfourner 20 croissants     [ C'est au four ]  [ Pas nécessaire ]

Aujourd'hui   7h 24 · 8h 18 · 9h 11 · 10h 6
```

- Peu de texte, pas de badge ni de pastille, l'apparence du design system.
- Sans comptage retenu depuis 15 minutes : « Pas de comptage depuis 10 h 15 » remplace le nombre. Jamais un ancien nombre
  présenté comme actuel, et plus d'alerte. Après 30 minutes sans photo, le siège est prévenu une fois.
- Le magasin voit et répond, saisit la réserve et le recomptage. **Le siège** ajoute la caméra, dessine la zone du bac,
  choisit les photos de référence, règle les heures et les seuils.
- Pas de nouvel agent IA : c'est une fonction, sans nom ni portrait.

## 7. Les données
Tables créées par une migration, préfixe `panel_cam_` : `_camera` (magasin, compte, dernière réception), `_bac` (produit,
zone, références, heures, seuils), `_releve` (heure, quantité, réserve, visuel, confiance, retenu ou raison, modèle,
jetons, photo), `_alerte` (sorte, heure, quantité, réponse, fin), `_fournee` (annoncée ou vue, quantité, heure),
`_recompte` (nombre saisi, heure). Aucun nom de personne dans ces tables.

Conservation : les photos 30 jours, puis suppression automatique ; une photo où `personne_visible` est vrai est effacée
dès la lecture ; les chiffres restent.

Code : `panel/src/comptoir_camera.php`, `panel/public/dashboard/comptoir.js`, `panel/bin/comptoir_cron.php`,
`panel/bin/tests_comptoir_camera.php`. Routes sous `/dashboard/comptoir/`, index de l'API régénéré.

## 8. Vie privée
La caméra est dans un lieu ouvert au public où travaille du personnel. Avant la pose, Sam fait confirmer par un conseil
ce que les règles belges demandent (déclaration, pictogramme, information du personnel, registre, durée). Le module est
fait pour le minimum : bac seul, pas de son, originale effacée, photo avec une personne effacée, 30 jours. Le recadrage
part chez Anthropic, qui peut le garder jusqu'à 30 jours selon le modèle : à mentionner dans le registre.

## 9. Le test
**Préalable : le serveur du cockpit.** Les mises en ligne échouent (encore le 28/12/2026). Rien ne démarre avant.

1. Au bureau : la caméra envoie en SFTP, à l'intervalle voulu. Sinon, arrêt.
2. Pose à Gosselies, zone et références, choix du modèle sur 60 photos comptées à la main.
3. Trois jours en silence : le module compte et calcule ses alertes sans les envoyer.
4. Deux semaines avec les alertes. L'équipe compte à la main cinq fois par jour, à heures variées, sur l'écran.

On continue si, sur au moins 50 comptages à la main :
- 9 sur 10 sont justes à une pièce près jusqu'à 12 pièces, à 10 % près au-delà ;
- au moins 8 alertes sur 10 ont reçu « C'est au four » ;
- aucune rupture de plus de 15 minutes n'est passée sans alerte alors qu'une recuisson était possible ;
- au moins 8 photos sur 10 pendant l'ouverture donnent un comptage retenu.

Sinon, dans l'ordre : présenter les croissants sur une couche, changer l'angle, changer le modèle, puis l'approche C.

## Tests du code
Le calcul se teste sans caméra ni IA : comptages, ventes et fournées simulés, une horloge fixée. Au minimum : bac vide,
bac caché, tas, photo périmée, tickets en retard, fournée non annoncée, baisse sans vente, heure limite passée, alerte
répondue puis stock remonté, plafond atteint, magasin qui demande la photo d'un autre. `pfSuivi` sans stock réel rend
exactement ce qu'il rend aujourd'hui.

## Laissé au constructeur
La comparaison locale de deux images, la découpe exacte des fonctions, les noms des colonnes, la forme du dessin de la
zone, l'ordre des écrans du siège.

## Choix de Claude, à corriger par Sam
Les seuils (5 pièces et 25 %, 60 min, rappel à 20 min), les 30 jours, les critères de réussite, le coût hors du budget IA
du magasin pendant le test, l'entrée « Comptoir » dans La journée, et « vérifier le visuel » compris comme la cuisson et
la présentation comparées à une photo de référence.

## Construit (28/12/2026)
| Partie | Où |
|---|---|
| Le calcul, sans base ni réseau | `panel/src/comptoir_calcul.php` |
| L'image, le comptage, la proposition de mappage | `panel/src/comptoir_ia.php`, `Anthropic::lireImages` |
| La bibliothèque de photos par produit | `panel/src/comptoir_photos.php` |
| Réception, tables, horloge, alertes, envoi au stock, routes | `panel/src/comptoir_camera.php` |
| Les écrans | `panel/public/comptoir/` : `index.html` (magasin), `reglages.html` et `photos.html` (siège) |
| L'horloge, le compte SFTP | `panel/bin/comptoir_cron.sh`, `panel/bin/comptoir_compte_sftp.sh` |
| Les tests | `panel/bin/tests_comptoir_camera.php`, `panel/bin/tests_comptoir_ia.php` |

### Ce qui diffère du document
- **Deux entrées pour la photo** : le SFTP, et `POST /comptoir-camera/photo` avec le jeton de la caméra (en-tête
  `X-Camera-Jeton`, ou mot de passe HTTP). Le jeton est montré une fois, seule son empreinte est gardée.
- **Le mappage** : un bac = une zone dessinée + un produit + les produits vendus depuis le même bac avec leurs pièces
  (« Croissants (x4) » = 4). L'IA propose les bacs d'une photo ; le siège vérifie et enregistre. Un produit dans deux bacs du
  même magasin est refusé : ses ventes seraient déduites deux fois.
- **L'envoi au stock de TF Buddy** : une personne voit l'avant et l'après, puis confirme. Jamais automatique : l'horloge n'a
  pas de compte TF Buddy du magasin, et un stock à zéro peut fermer la vente. Le comptage doit avoir moins de 15 minutes.
- **La bibliothèque** remplace les références par bac. Une photo *montrée* est jointe aux lectures (quatre au plus, le même bac
  d'abord) ; les autres sont des *témoins*, que l'IA compte sans les avoir vues. Le contrôle d'un magasin propose sa photo,
  le siège valide. Chaque exemple montré ajoute une image par lecture : le coût ci-dessus est à mesurer de nouveau.
- **Le dashboard n'est pas touché** : la page est à part, `/comptoir/?shop=N`. Le lien viendra après la maquette avant / après.
- Les alertes d'un bac sont **en silence** au départ : notées, pas envoyées, tant que le siège ne coche pas « Alertes ».
- `pfSuivi` n'est pas modifié : le besoin est calculé par `camBesoin`, avec la prévision et les réglages de la production.

### Choix de Claude sur les questions restées ouvertes
1. Une cuisson prévue ne compte jamais comme stock à venir ; seule une fournée annoncée compte.
2. « Enfourner N » couvre de la sortie du four à la cuisson prévue suivante, sinon à la fin des ventes, arrondi à la plaque.
3. Le départ de l'attendu ne bouge qu'à une arrivée, un recomptage, ou 30 minutes sans réponse au recomptage.
4. Un nombre qui monte prend d'abord dans la réserve ; le reste est une fournée vue.
5. Une fournée annoncée compte jusqu'à 20 minutes après son heure.
6. La prévision de l'horloge est la moyenne des derniers mêmes jours : le Modèle de TF Buddy demande le compte du magasin.
7. La notification ouvre la page ; on répond là.
8. La photo de réglage, entière, se garde 24 heures au plus et ne se voit qu'au siège.
9. Le compte SFTP se crée à la main, en root, par le script.
10. Une commande est tenue pour prise au comptoir à son heure de retrait.
11. Un contrôle à la main mesure la caméra sans la corriger ; il se compare à un comptage de moins de 6 minutes.

### Pas fait
- Prévenir le siège par notification quand une caméra n'envoie plus rien : l'écran des réglages le dit, rien ne part.
- Un quota de disque par compte SFTP : le ménage efface les fichiers à chaque minute, sans plafond entre deux passages.
