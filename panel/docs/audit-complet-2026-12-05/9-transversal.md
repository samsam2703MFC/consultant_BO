# Audit complet · part 9 · Transversal (05/12/2026)

Vérifié : le rail, la barre du haut, le compte TF Buddy du magasin, la Boîte mail, Mails et automatisations, l'Assistant IA, Mon coffre-fort, les six onglets des Réglages TF Buddy, Se former et aide, la garde d'accès, le téléphone et le design system des pages de la partie.
Comment : banc du dashboard (`p/docs/maquettes/clients-panel/banc/`) sur 127.0.0.1:8590 et site assemblé sur 127.0.0.1:8690 (base de test `cockpit_test_p9`), Playwright Chromium (deviceScaleFactor 1, 1440 × 940 et 390 × 844), sortie réseau coupée vers tout autre hôte.
Au banc : 157 appels d'API par fetch (lectures, écritures, autre magasin, sans compte), puis les écrans à la souris et au clavier. La garde d'accès est essayée en mode console par un harnais à doublures (`shared/src/acces.php` seul, sans base ni réseau).
En ligne : 18 GET d'API au cockpit (`http://185.180.206.46/consulant_bo/`) et une dizaine de pages lues ; toute requête non-GET est bloquée (403) avant l'ouverture des pages. Aucun appel à TF Buddy, aucun SMS, e-mail ni appel d'IA réel.
Captures du dépôt : banc et données fictives seulement ; les captures du réel sont restées hors du dépôt.

## Le compte

| Fonctions essayées | ok | bug | design | amélioration | pas testé |
|---|---|---|---|---|---|
| 216 | 162 | 16 | 25 | 7 | 6 |

Bugs : 1 bloquant (B1), 1 majeur (B2), 8 mineurs (B3 à B10, dont B9 à vérifier), soit 10 fiches pour 16 lignes (B1 revient sur 5 lignes, B2 et B8 sur 2). Design : 13 fiches (D1 à D13) pour 25 lignes. Améliorations : 6 fiches (A1 à A6). Les 6 lignes « pas testé » sont détaillées, avec trois autres points, dans « Pas testé ».

## 1. Rail › Groupes et chiffres

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Replier, déplier un groupe | clic sur « La journée », « Les chiffres » | `aria-expanded` suit, le focus reste sur le bouton du groupe | ok | vu au banc |
| Mémoire du repli | replier, recharger | `db.railOuv` gardé ; le groupe de la page active se rouvre | ok | vu au banc, code dashboard.js:8033 |
| Chiffres des groupes | styles calculés | 11 px, graisse 400 ; bordeaux rgb(141, 29, 44) pour le groupe vif, #B8B2A8 pour les autres | ok | vu au banc, code dashboard.js:8016 |
| Groupe Se former et aide | ouvert sur Assistance | Formations et suivi, Assistance ; entrée active sur fond teinté | ok | vu au banc, capture 9-assistance-nouvelle |

## 2. Rail › Aller à une page (rq)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Chercher une page | « régl », « assist », « abonn » | les pages attendues en tête de liste | ok | vu au banc, capture 9-rail-recherche |
| Entrée | sur la première ligne | ouvre la page | ok | vu au banc |
| « Chercher dans TF Buddy » | dernière ligne de la liste | ouvre la recherche de la barre, remplie du texte | ok | vu au banc |
| Échap | dans le champ | vide le champ | ok | vu au banc |
| Aucun résultat | « zzzz » | « Aucune page « zzzz » » | ok | vu au banc |
| Bouton d'effacement du champ | champ de recherche natif | grisé au rail (dashboard.css:3307), pas dans la barre du haut | design | D7 |

## 3. Barre du haut › Rechercher

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir | « / » hors d'un champ | ouvre la recherche | ok | vu au banc, code barre.js:260 |
| Fermer | Échap dans le champ | ferme, le focus revient au bouton Rechercher | ok | vu au banc, code barre.js:241 |
| Longueur minimale | q vide, q = « a » | 422 « Tapez deux lettres au moins. » | ok | vu au banc (API) |
| Longueur maximale | 81 puis 80 caractères | 422 « Recherche trop longue (80 caractères au plus). », puis 200 | ok | vu au banc (API) |
| Type | type=invoice | 422 « Type inconnu. » | ok | vu au banc (API) |
| Filtres | « du » | Tous 9, Clients 8, Offres 1, Tickets 0 | ok | vu au banc, capture 9-barre-recherche |
| Résultat piégé | client « LEURRE » du banc | écarté | ok | vu au banc (API) |
| Entrée sur un client | Entrée | ouvre Clients (`vue=clients`) | ok | vu au banc |
| Compte d'un autre magasin | jeton du magasin 4 sur le magasin 3 | 403 « Le compte TF Buddy connecté est celui d’un autre magasin : connectez celui de ce magasin. » | ok | vu au banc (API) |
| Sans compte du magasin | GET en ligne | 403, la phrase dit quoi faire (téléphone, PIN, code SMS) | ok | vu en réel |
| Le × du champ | champ de recherche natif | × bleu du navigateur | design | D7 |

## 4. Barre du haut › Notifications

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Liste à lire | 4 notifications du banc | titre, texte, date, action, « Marquer lue » | ok | vu au banc, capture 9-barre-notifications |
| Marquer lue | n° 71 | 4 → 3, liste relue | ok | vu au banc |
| Marquer lue deux fois, inconnue | n° 71 bis, n° inconnu | 404 « Cette notification n’est plus à lire pour ce magasin ; la liste est relue. » | ok | vu au banc (API) |
| Identifiant illisible | id texte | 422 « Notification illisible. » | ok | vu au banc (API) |
| Notifications déjà lues, pages | page 1, 99, -1 | 99 → page 50 vide, -1 → page 1 ; « Plus anciennes » | ok | vu au banc |
| « Lire la réponse » | clic | ouvre Assistance | ok | vu au banc |
| Contenu piégé | notification « LEURRE » avec script | rien exécuté, aucune fenêtre ouverte | ok | vu au banc |
| Autre magasin, sans compte | jeton 4 ; sans jeton ; POST « lue » | 403 dit en clair, rien d'écrit | ok | vu au banc (API) |
| Relecture du nombre | minuterie | toutes les 2 min, page visible, compte connecté | ok | code barre.js:266 |
| Échap après un clic à la souris | ouvrir à la souris, Échap | le panneau reste ouvert | bug | B5 |
| « aujourd’hui » | date du jour calculée en UTC | entre minuit et 1 h (2 h en été), la date est fausse d'un jour | bug | B10 |

## 5. Barre du haut › Alertes licence et redevances

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Licence en retard | abonnement `past_due` du banc | « Licence TF Buddy : paiement échoué, à régler avant le 14/12 », avec un lien vers la page | ok | vu au banc |
| Redevances en retard | banc | « Redevances en retard : 4 099,14 € » | ok | vu au banc |
| Notification urgente | banc | « Fermeture du dépôt central le 25 décembre » | ok | vu au banc |
| Sans compte, autre magasin | sans jeton ; jeton 4 | `alertes: []`, en silence, sans appel | ok | vu au banc (API), test tests_barre |
| En ligne | GET alertes | 200, aucun champ sensible | ok | vu en réel |
| Trois alertes à 1440, 1366 et 1280 px | mesure de la barre | la barre déborde : bouton Notifications coupé, défilement horizontal | bug | B6 |

## 6. Compte TF Buddy du magasin › Connexion (téléphone, PIN, SMS)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Ouvrir la fenêtre | « Connecter le compte TF Buddy du magasin » | focus sur le téléphone | ok | vu au banc, capture 9-connexion-telephone |
| Téléphone ou PIN trop court | moins de 8 caractères ; moins de 4 chiffres | 422 « le téléphone (avec l’indicatif, +32…) et le PIN sont attendus » | ok | vu au banc (API) |
| Téléphone sans « + » | numéro belge commençant par 0 | 401 « téléphone ou PIN incorrect, ou accès inactif » | amélioration | A2 |
| PIN faux | PIN autre que celui du banc | message, PIN vidé, focus sur le PIN | ok | vu au banc |
| Trop d'essais | PIN 9999 (429 du banc) | message : la limite est celle de TF Buddy, quelques minutes | ok | vu au banc |
| Code envoyé | PIN 4321 | « Un code a été envoyé par SMS au +324•••00. » (numéro masqué) | ok | vu au banc, capture 9-connexion-sms |
| Nouveau code avant 60 s | même numéro | 429 `PANEL_AUTH_RESEND_WAIT`, la fenêtre revient à l'étape du code | ok | vu au banc |
| Code faux, code vide | code autre que celui du banc ; vide | 401 « code SMS incorrect » ; 422 « le code reçu par SMS est attendu » | ok | vu au banc |
| « autre téléphone » | lien | revient au téléphone, le numéro est gardé | ok | vu au banc |
| Échap, réouverture | Échap puis rouvrir | ferme ; rouvre sur l'étape du code | ok | vu au banc |
| Code juste | 000000 | session enregistrée, contrôlée par `/dashboard/tfb/etat`, page relue | ok | vu au banc, code tfb-magasin.js:124-132 |
| Le PIN ne fait que passer | localStorage, cookie, journal | ni PIN ni code SMS dans le navigateur ; le journal note la connexion sans PIN | ok | vu au banc, code tfb_magasin.php:177, test tests_reglages |
| Messages d'erreur | tous | commencent par une minuscule | design | D12 |

## 7. Compte TF Buddy du magasin › Session, expiration, autre magasin, écritures

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Session gardée | localStorage `tfb-magasin:3` | `{acces, renouvellement, expireAcces, expireSession}`, sans PIN | ok | vu au banc |
| Cookie | `tfb_jeton_3` | SameSite Strict, environ 5 min | ok | vu au banc |
| Renouvellement | accès expiré, session valide | `/dashboard/tfb/renouveler` appelé, nouvel accès, la page se lit | ok | vu au banc |
| Renouvellement sans jeton | corps vide | 422 « jeton de renouvellement manquant » | ok | vu au banc (API) |
| Session finie | `expireSession` passé | session oubliée, la page demande la connexion | ok | vu au banc |
| Renouvellement refusé | 401 `expire` | session oubliée, connexion demandée | ok | vu au banc |
| Déconnexion | POST | 200 | ok | vu au banc (API) |
| État | `/dashboard/tfb/etat` | reçu, par, expiration ; aucun jeton rendu | ok | vu au banc, vu en réel |
| Jeton d'un autre magasin, lectures | jeton 4 sur le magasin 3 ; jeton 3 avec shop=4 | 403 « celui d’un autre magasin » : notifications, recherche, réglages, assistance | ok | vu au banc (API) |
| Jeton d'un autre magasin, écritures | appareils, abonnement, demandes | 403, rien d'écrit | ok | vu au banc (API) |
| Jeton d'un autre magasin, à la connexion | code juste avec le compte du magasin 4 | la fenêtre se ferme, la session est gardée ; chaque page dit ensuite « celui d’un autre magasin » | amélioration | A1 |
| Jeton sans magasin | jeton sans `shop` | notifications 200, profil 200, langue écrite | bug | B9 |
| Écriture sans réponse (modèle) | PATCH, code 0 | 504 « issue incertaine », un seul PATCH | ok | test tests_reglages:249, code boutique_tfb.php:442-445 |
| tfaEcrireMagasin | code 0 sur une écriture | `incertain`, jamais rejouée | ok | code tfb_appel.php:154-160 |
| Retentative de PanelApi | requête refusée | une seule, sur 401 (rien n'a été écrit) | ok | code shared/src/panel_api.php:311-332, 555-575 |
| Écriture sans réponse (changer le PIN) | code 0 | 502 « TF Buddy injoignable » | bug | B4 |
| Écriture sans réponse (`POST /helpdesk/magasin`) | code 0 | `POST /cases` envoyé deux fois | bug | B2 |

## 8. Boîte mail

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Lecture en ligne | GET `/dashboard/boite?shop=3` | 200 ; noms de champs seulement relevés, aucun mot de passe | ok | vu en réel |
| Lire, marquer lu, répondre, effacer | écran | non ouvert : un e-mail réel serait marqué lu | pas testé | règle de lecture seule |
| Effacer pour de bon | confirmation | `confirm()` natif | design | D11 |
| Magasin lu dans le corps | `bmRoute` | `$_GET['shop'] = (string) $b['shop']` : un 4.0 devient « 4 » | bug | B1 |
| Tests | tests_boite_mail | 29 ok | ok | test |

## 9. Mails et automatisations

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Lecture en ligne | GET `/dashboard/boite/automatisations?shop=3` | 409 « La boîte du magasin n’est pas encore reliée. » | ok | vu en réel |
| Écran, règles, essai | écran | non ouvert : l'essai envoie un SMS ou un e-mail | pas testé | règle : aucun SMS ni e-mail |
| Tests | tests_automatisations ; tests_sms_formulaires | 34 ok ; 22 ok | ok | test |

## 10. Assistant IA et coach_objectifs

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Questions proposées | GET `/assistant/magasin/questions` en ligne | 200 : tuiles, groupes, agents ; aucun champ sensible | ok | vu en réel |
| Modèles enregistrés | GET `/assistant/magasin/modeles?shop=3` en ligne | 200 | ok | vu en réel |
| Poser une question, coach_objectifs | écran | POST vers l'IA | pas testé | règle : aucun appel d'IA réel |
| Supprimer le modèle d'un autre magasin | `{"shop":4.0}` | la garde laisse passer, `ctype_digit("4")` vrai | bug | B1 |
| Tests | tests_assistant_ia ; tests_coach_objectifs ; tests_ia_note | 75 ; 67 ; 38 ok | ok | test |

## 11. Mon coffre-fort

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Lecture en ligne | GET `/coffre/magasin?shop=3` | 200, aucun champ sensible | ok | vu en réel |
| Autre magasin | `?shop=4`, session du magasin 3 | 403 par la garde ; `cofShopOk` revérifie | ok | test (harnais), code coffre.php:109-115 |
| Dépôt sans magasin | POST document sans `shop` | la garde laisse passer, `cofShopOk(0)` refuse | ok | test (harnais), code coffre.php:111 |
| Déposer, ouvrir un document | écran | POST ; l'ouverture est journalisée | pas testé | règle de lecture seule |
| Retirer une date, exclure une pièce | confirmation | `confirm()` natif | design | D11 |
| Téléphone | 390 px en ligne | page de 418 px, la ligne « À corriger » est coupée | bug | B8 |
| Boutons « Déposer » au téléphone | 390 px | visibles | amélioration | A5 |
| Couleurs | coffre.css | 5 couleurs en dur | design | D9 |
| Tests | tests_coffre ; tests_coffre_dates | 40 ; 48 ok | ok | test |

## 12. Réglages TF Buddy › Appareils

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Lecture | GET | caisses du magasin, imprimante des commandes 12 | ok | vu au banc (API) |
| Sans compte, autre magasin | sans jeton ; jeton 4 | 403 dit en clair | ok | vu au banc (API) |
| Choisir une caisse | 14 | 200, imprimante 14 | ok | vu au banc (API) |
| Tablette, appareil inconnu | 21 ; 999 | 409 « Cet appareil n’est pas une caisse de ce magasin ; relisez la liste. » | ok | vu au banc (API) |
| Valeur texte | texte au lieu d'un numéro | 422 « Choisissez la caisse qui imprime les commandes. » | ok | vu au banc (API) |

## 13. Réglages TF Buddy › Imprimante d'étiquettes

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Lecture | GET | appareil, réception, liste | ok | vu au banc (API) |
| Réglage incomplet | corps vide | 422 « Réglage incomplet. » | ok | vu au banc (API) |
| Appareil 14 et réception | POST | 200 | ok | vu au banc (API) |
| Aucun appareil | POST | 200, appareil null | ok | vu au banc (API) |
| Appareil inconnu | POST | 409 « Cet appareil n’est pas de ce magasin ; relisez la liste. » | ok | vu au banc (API) |
| Sans compte, autre magasin | sans jeton ; jeton 4 | 403 | ok | vu au banc (API) |

## 14. Réglages TF Buddy › Paramètres de vente

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Lecture | GET | jours des menus, prix L, XL, XXL | ok | vu au banc, capture 9-reglages-vente |
| Jours des menus | aucun ; 1 à 7 | 200 | ok | vu au banc (API) |
| Jours illisibles | 8 ; texte | 422 « Jours illisibles. » | ok | vu au banc (API) |
| Prix négatif, vide, texte | L | 422 « Le prix L doit être un montant positif (deux décimales au plus). » | ok | vu au banc (API) |
| Prix avec virgule | 9,95 | accepté, 9.95 | ok | vu au banc (API) |
| Plafond | L = 1 000 000 € | accepté | amélioration | A3 |
| Ordre des tailles | L 19,90 > XL 12,90 | accepté | amélioration | A3 |
| Stock pas prêt | `stockPret: false` | phrase en ocre, enregistrement possible | ok | vu au banc |
| Enregistrer les jours | sans changement | bouton désactivé | ok | vu au banc |
| Deux boutons principaux | « Enregistrer » × 2 | deux actions bordeaux sur l'écran | design | D2 |

## 15. Réglages TF Buddy › Modèles de messages

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Lecture | GET | modèle Facture, variables | ok | vu au banc, capture 9-reglages-modeles |
| Type, langue inconnus | POST | 422 « Modèle inconnu. », « Langue inconnue. » | ok | vu au banc (API) |
| Copie (CC) invalide | « pasunmail » | 422 « Copie (CC) : « pasunmail » n’est pas une adresse e-mail. » | ok | vu au banc (API) |
| Copie (CC) trop longue | 30 adresses | 422 « Copie (CC) : au plus 5 adresses. » | ok | vu au banc (API) |
| Variable inconnue | `[[ mot_de_passe ]]` | 422 « Variable inconnue dans ce modèle » | ok | vu au banc (API) |
| Texte trop long | plus de 4000 caractères | 422 « Le complément dépasse 4000 caractères. » | ok | vu au banc (API) |
| Script dans le complément | `<script>` | retiré | ok | vu au banc (API) |
| Enregistrer | CC `compta2@exemple.be` | 200 ; bouton désactivé tant que rien ne change | ok | vu au banc, code reglages.js:197 |
| Type d'e-mail en majuscules | réponse du banc | traité | ok | vu au banc |
| Champ « iban » dans la réponse | recherche de secrets | nom de variable du modèle seulement ; IBAN et BIC retirés de la fiche | ok | vu au banc (API), code reglages_tfb.php:481 |
| Insérer un lien | bouton lien | `prompt()` natif | design | D11 |
| Variables et liens en bleu, bloc « mien » | reglages.css | #1f5f8b ; liseré gauche ocre | design | D3 |

## 16. Réglages TF Buddy › Mon profil

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Lecture | GET | coordonnées, magasin ; ni PIN ni IBAN | ok | vu au banc, capture 9-reglages-profil |
| Langue | inconnue ; nl | 422 « Langue inconnue. » ; 200 | ok | vu au banc (API) |
| PIN mal formé | vide, 5 chiffres, lettres | 422 « Un PIN a exactement 4 chiffres. » | ok | vu au banc (API) |
| PIN simple | 1234, 1111 | 422 « PIN trop simple : ni quatre chiffres identiques, ni une suite (1234, 4321). » | ok | vu au banc (API) |
| Confirmation différente | | 422 « La confirmation ne correspond pas au nouveau PIN. » | ok | vu au banc (API) |
| PIN identique | | 422 « Le nouveau PIN est celui d’aujourd’hui. » | ok | vu au banc (API) |
| PIN actuel faux | | 422 « Le PIN actuel est incorrect. » | ok | vu au banc (API) |
| Session sans renouvellement | | 401, connexion demandée | ok | vu au banc (API) |
| PIN changé | | 200, nouveaux jetons, champs vidés | ok | vu au banc |
| Deux boutons principaux | « Enregistrer », « Changer le PIN » | deux actions bordeaux | design | D2 |

## 17. Réglages TF Buddy › Abonnement

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Lecture | GET | « Paiement en retard », jusqu'au 30/11, grâce jusqu'au 14/12 | ok | vu au banc (API) |
| Gérer le paiement | POST stripe | adresse `billing.stripe.com`, ouverte dans un nouvel onglet | ok | vu au banc |
| Hôte falsifié | `X-Forwarded-Host` étranger | ignoré : l'adresse de retour reste celle du cockpit | ok | vu au banc (API), code boutique_tfb.php:384-390 |
| Retour `?abo=retour` | vérifier | « L’abonnement est actif » | ok | vu au banc |
| Autre magasin | vérifier avec le jeton 4 | 403 | ok | vu au banc (API) |

## 18. Se former et aide › Formations et suivi, Se former

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Lecture en ligne | GET `/formation/continue/magasin?shop=3` | 200 | ok | vu en réel |
| Autre magasin | `?shop=4`, session du magasin 3 | 403 par la garde ; `fcShopOk` revérifie | ok | test (harnais), code formation_continue.php:177 |
| Catalogue Se former | `/formation/catalogue/` | page lue | ok | vu en réel |
| Écritures (suivi, photos) | écran | non faites | pas testé | règle de lecture seule |
| Cartes de Se former | seformer.css:124 | bande colorée de 3 px en haut des cartes | design | D5 |
| Couleurs | formation.css ; seformer.js | 17 ; 4 couleurs en dur | design | D9, D10 |
| Tests | tests_formation_continue ; tests_formation_recherche | 41 ok (un avertissement d'en-tête, sans effet) ; 14 ok | ok | test |

## 19. Assistance › Mes demandes

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Liste et compteurs | 5 demandes du banc | Toutes 5, Nouvelle 1, En cours 1, Résolue 1… | ok | vu au banc, capture 9-assistance-demandes |
| Filtres sujet, titre ou numéro | sélection, saisie | la liste suit | ok | vu au banc |
| Fiche | n° 41 | 200 | ok | vu au banc (API) |
| Demande d'un autre magasin | n° 99 | 404 « Cette demande n’existe pas ou n’est pas du magasin. » | ok | vu au banc (API) |
| Pièce jointe | 901 de la demande 41 | adresse https signée | ok | vu au banc (API) |
| Pièce d'une autre demande | 999 | 404 « Cette pièce n’est pas de la demande. » | ok | vu au banc (API) |
| Nouvelle demande, champs | vide, sujet inconnu, titre vide, description vide, titre de 256 caractères | 422 « Choisissez un sujet. », « Saisissez un titre. », « Saisissez une description. », « Le titre fait 255 caractères au plus. » | ok | vu au banc, capture 9-assistance-nouvelle |
| Réunion texte | `"abc"` | 422 « Réunion inconnue. » | ok | vu au banc (API) |
| Réunion d'un autre magasin, inexistante | 299 ; 399 | 200, demande créée et liée | bug | B7 |
| Pièces | .exe puis .pdf | « Non retenus : essai.exe (format refusé). » ; « 1 fichier joint » | ok | vu au banc |
| Envoi, compte du magasin | | 200 « Demande envoyée (CASE-…) » | ok | vu au banc |
| Envoi, compte du cockpit | sans jeton | 200, `compte: cockpit` | ok | vu au banc (API) |
| Envoi sans réponse, compte du magasin | code 0 | 504 « issue incertaine » | ok | code assistance_tfb.php:677, boutique_tfb.php:442-445 |
| Envoi sans réponse, compte du cockpit | code 0 | « La demande n’est pas partie : Le panel a refusé POST /cases (… HTTP 0) » | bug | B3 |
| Autre magasin | jeton 4 | 403 | ok | vu au banc (API) |
| Magasin décimal dans le corps | `{"shop":4.0}` | la garde laisse passer | bug | B1 |
| Statut « En cours » | couleur | bleu #1f5f8b (`cai-bleu`) | design | D4 |
| « Urgent » | graisse | 600 | design | D8 |

## 20. Assistance › Demandes au réseau

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Liste | GET | 200 ; sans compte, 403 dit en clair | ok | vu au banc (API) |
| Nouvelle demande | type vide | 422 « Type de demande inconnu. » | ok | vu au banc (API) |
| Fichiers admis | champ fichier | images, PDF, MP4 | ok | vu au banc |
| Commentaire | vide ; demande d'un autre magasin | 422 « Écrivez le commentaire. » ; 404 | ok | vu au banc (API) |
| Fiche d'un autre magasin | ouverture | 404 | ok | vu au banc |
| Autre magasin | jeton 4 | 403 | ok | vu au banc (API) |

## 21. Assistance › Consultants

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Liste | GET | consultants du banc, sujets ; compte du cockpit sans compte du magasin | ok | vu au banc (API) |
| Jeton d'un autre magasin | jeton 4 | 200 en compte du cockpit (liste du réseau, rien du magasin 4) | ok | vu au banc (API) |
| En ligne | GET | 200, compte du cockpit | ok | vu en réel |

## 22. Assistance › Réunions

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| À venir, passées | GET | deux listes | ok | vu au banc (API) |
| Lien `javascript:` | réunion piégée du banc | pas rendu en lien | ok | vu au banc |
| Réunion « LEURRE » | réunion du magasin 5 | absente de la liste | ok | vu au banc |

## 23. Assistance › Base de connaissance

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Filtres | expirée, future, brouillon, autre magasin, lien http, lien `javascript:` | écartées ; seuls les liens https restent | ok | vu au banc, capture 9-assistance-savoir |
| En ligne | GET | 200, compte du cockpit | ok | vu en réel |

## 24. Helpdesk du magasin

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Lecture en ligne | GET `/helpdesk/magasin?shop=3` | 200 | ok | vu en réel |
| Autre magasin | `?shop=4`, session du magasin 3 | 403 | ok | test (harnais) |
| Envoi sans réponse | `POST /helpdesk/magasin`, code 0 | deux `POST /cases` | bug | B2 |
| Magasin décimal | `{"shop":4e0}` | la garde laisse passer, `(int)` rend 4 | bug | B1 |
| Tests | tests_helpdesk | 100 ok | ok | test |

## 25. Vidéos et Formateur (tutos)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Carré des vidéos | ouverture | liste des vidéos lue | ok | vu en réel |
| Compteur du carré | tutos.css:23 | chiffre en coin, sur le carré bordeaux | design | D6 |
| Formateur de Trooper | question | POST à l'IA | pas testé | règle : aucun appel d'IA réel |
| Tests | tests_videos | 5086 ok | ok | test |

## 26. Accès (shared/src/acces.php), session du magasin 3 en mode console

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Son magasin | `?shop=3` | passe | ok | test (harnais) |
| Autre magasin dans l'adresse | `shop=4`, `shopId=4`, `magasin=4`, `shops[]=3,4`, `shop=3,4`, `shop=03`, `shop=+4` | 403 « Ce magasin n’est pas sur votre session. » | ok | test (harnais) |
| Autre magasin dans le corps | `{"shop":4}`, `{"shop":3,"magasinId":4}`, `{"shop":{"id":4}}`, `"4abc"` | 403 | ok | test (harnais) |
| Corps décimal ou booléen | `4.0`, `4.5`, `4e0`, `true` | passe | bug | B1 |
| Clés que la garde ne lit pas | `id_shop=4`, `store=4`, `Shop=4` | passe ; aucun gestionnaire de la partie ne les lit | ok | test (harnais), code (recherche dans */src) |
| Écrans du siège | `/helpdesk/cases`, `/boite/messages`, `/automatisations`, `/consultant/coffre` | 403 « Cet écran est réservé au siège. » | ok | test (harnais) |
| Cookie d'une ancienne génération, fausse signature, expiré, magasin changé, absent | toutes les routes ci-dessus | 401 « Connectez-vous : mot de passe du siège ou code du magasin. » | ok | test (harnais) |
| En ligne | mode `ouvert` | décision : pas de session de magasin ; Assistance lisible en compte du cockpit | ok | vu en réel |

## 27. Téléphone

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Menu « Plus » | ☰ | groupes, « en retard » écrit en texte (pas de pastille), « Le reste … se fait à l’ordinateur. » | ok | vu au banc, capture 9-telephone-plus |
| Fermer le menu | Échap | ferme | ok | vu au banc |
| Assistance | 390 px | 390 px de large, lecture, « Nouvelle demande » | ok | vu au banc, capture 9-telephone-assistance |
| Réglages | `?vue=reglages` à 390 px | montre Exploitation sans rien dire | amélioration | A4 |
| Coffre | 390 px | 418 px de large | bug | B8 |
| Coffre, boutons « Déposer » | 390 px | visibles | amélioration | A5 |

## 28. Cockpit en ligne (GET)

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| 18 routes de la partie | noms de champs relevés, valeurs jamais lues | aucun champ secret (`pin`, `password`, `refresh_token`, `iban`…) | ok | vu en réel |
| Lectures qui demandent le compte du magasin | notifications, recherche, profil, abonnement | 403, phrase claire | ok | vu en réel |

## 29. Design system, toutes pages

| Fonction ou formulaire | Essai | Résultat | Verdict | Preuve |
|---|---|---|---|---|
| Onglets | Réglages (6), Assistance (5) | même composant, souligné bordeaux | ok | vu au banc, captures 9-reglages-*, 9-assistance-* |
| Tableaux | Mes demandes | en-têtes en capitales espacées, lignes séparées | ok | vu au banc, capture 9-assistance-demandes |
| Champs | Réglages, Assistance, fenêtre de connexion | même champ, coins 8 px | ok | vu au banc |
| Boutons | toutes les pages | `.btn` partout ; deux actions principales sur deux écrans | design | D2 |
| Pilules | recherche de `border-radius: 999px` et 50 % | aucune pilule ; restent l'interrupteur (boite.css:185), des points de 6 à 8 px, des avatars et des icônes ronds, permis | ok | code |
| Badges | compteurs | compteur en coin du carré des vidéos | design | D6 |
| Bandes colorées sur une carte | recherche de `border-top`, `border-left` | seformer.css:124, reglages.css:44 | design | D5, D3 |
| Couleurs en dur | comptage hors commentaires et hors blanc | barre.css 3, reglages.css 4, caisse.css 1, coffre.css 5, formation.css 17, seformer.js 4 ; boite.css, automatisations.css, tutos.css propres | design | D1, D3, D4, D9, D10 |
| Graisses | recherche de 500 et 600 | barre.css 6, reglages.css 2, assistance.css 1 | design | D1, D3, D8 |
| Ombres | recherche de `box-shadow` | panneau de la barre (barre.css:17) | design | D1 |
| Focus | barre du haut | contour ocre (`--prize-ink`) au lieu de `--accent` | design | D1 |
| Fenêtres natives | `confirm(`, `prompt(` | 7 appels | design | D11 |
| Français | textes visibles des pages | pas d'anglais visible ; messages de connexion en minuscule initiale | design | D12 |
| dashboard.css | comptage | 422 couleurs en dur hors blanc, 44 ombres (fichier commun à toutes les parties) | design | D13 |

## Bugs

### B1 · Un numéro de magasin décimal ou booléen dans le corps JSON passe la garde d'accès — bloquant

Où : `shared/src/acces.php:306` (`$prendre` ne retient que `is_int` et les chaînes non vides ; un `float` ou un `bool` est ignoré). Les gestionnaires convertissent ensuite le nombre : `p/src/achats.php:73` (`achShop`, `(int)`, utilisé par Assistance et Réglages), `consultant/src/helpdesk.php:625`, `p/src/assistant_ia.php:1049` (`ctype_digit((string) …)`), `p/src/boite_mail.php:189` (`(string) $b['shop']`). Touche toute route de magasin (`ACCES_FRANCHISE`, acces.php:42-60) qui lit `shop` dans le corps.
Reproduire : mode console, session du magasin 3 ; `POST /dashboard/assistance/demande {"shop":4.0,…}`, `POST /assistant/magasin/modeles/1/supprimer {"shop":4.0}`, `POST /helpdesk/magasin {"shop":4e0,…}`, `POST /dashboard/reglages/profil/langue {"shop":4.5}`.
Constaté : harnais (garde seule, doublures) : les quatre « passe », alors que `{"shop":4}` rend 403. Au banc, `{"shop":3.0}` crée bien la demande n° 206 du magasin 3 (le gestionnaire prend le décimal). Par le code, une session du magasin 3 sans compte TF Buddy peut donc envoyer une demande au nom du magasin 4 (compte du cockpit), supprimer un modèle d'assistant du magasin 4 (`DELETE … WHERE shop_id = 4`) ou agir sur sa boîte mail. Les écritures TF Buddy qui exigent le compte du magasin restent protégées par `btqBonMagasin` (jeton du magasin 3).
Attendu : 403 « Ce magasin n’est pas sur votre session. » pour tout magasin autre que 3, quelle que soit sa forme JSON.
Correction proposée : dans `$prendre`, prendre tout scalaire (`is_scalar`) et le comparer en chaîne normalisée ; refuser en 400 un `shop` qui n'est ni un entier ni une chaîne de chiffres ; côté gestionnaires, `achShop` et consorts refusent ce qui n'est pas `ctype_digit`. En ligne, l'accès est ouvert par décision : le bug vaut pour le mode console prévu pour les magasins.

### B2 · `POST /helpdesk/magasin` renvoie la demande après un échec, même sans réponse — majeur

Où : `consultant/src/helpdesk.php:628-629` (`if (!$r['ok'] && hdkAdmin()) { $r = hdkEnvoi('POST', '/cases', $p['corps']); }`). La route sert au bouton « Demander au réseau de relever le maximum » des Tarifs (`p/public/dashboard/dashboard.js:9515`).
Reproduire : harnais à doublures (copie des doublures de `consultant/bin/tests_helpdesk.php`, `PanelApi::envoi` rend `[false, null]` avec `HTTP 0` sur `POST /cases`), puis `wr_helpdesk_magasin()`.
Constaté : « POST /cases envoyés : 2 » ; réponse « Le panel a refusé POST /cases (HTTP 0 : délai dépassé (doublure)) ».
Attendu : une écriture restée sans réponse n'est jamais rejouée, surtout pas avec un autre compte (règle du 03/12, `p/src/tfb_appel.php:18`) ; le message dit « issue incertaine, relisez avant de recommencer ».
Correction proposée : ne renvoyer qu'après un 401 ou un 403 (refus certain) ; sur code 0, rendre 504 `incertain` comme `btqEchec`.

### B3 · Assistance, compte du cockpit : un délai dépassé est dit « La demande n’est pas partie » — mineur

Où : `p/src/assistance_tfb.php:667-668`, message de `consultant/src/helpdesk.php:228`.
Reproduire : sans compte du magasin, envoyer une demande pendant que TF Buddy ne répond pas (code 0).
Constaté (code) : « La demande n’est pas partie : Le panel a refusé POST /cases (… HTTP 0 …). » ; avec le compte du magasin, la même panne donne 504 « issue incertaine » (l. 677).
Attendu : « TF Buddy n’a pas répondu : issue incertaine, relisez vos demandes avant de recommencer. » ; le libellé technique `POST /cases` n'est pas montré au franchisé.
Correction proposée : sur `PanelApi::$lastError` en HTTP 0, rendre `btqEchec(['code' => 0, 'incertain' => true], …)`.

### B4 · Changer le PIN sans réponse de TF Buddy : « TF Buddy injoignable » au lieu de « issue incertaine » — mineur

Où : `p/src/tfb_magasin.php:236-237` (`http_response_code($code === 0 ? 502 : …)`, message de `tfbmMotif`, l. 127).
Reproduire : changer le PIN quand `POST /panel/auth/change-pin` ne répond pas.
Constaté (code et test « TF Buddy injoignable : 502 » de tests_reglages) : le franchisé lit que rien n'est parti ; le PIN a pu changer.
Attendu : 504 « TF Buddy n’a pas répondu : le PIN a peut-être changé. Essayez le nouveau à la prochaine connexion. »
Correction proposée : sur code 0, rendre `incertain` avec cette phrase.

### B5 · Échap ne ferme pas les Notifications ouvertes à la souris — mineur

Où : `p/public/dashboard/barre.js:94` (l'écouteur `keydown` est posé sur le panneau seulement), `:241` (Échap), `:260` (écouteur du document, « / » seulement).
Reproduire : 1440 px, cliquer sur « Notifications », puis Échap.
Constaté : vu au banc, le focus est resté sur le rail, le panneau reste ouvert.
Attendu : Échap ferme le panneau ouvert où que soit le focus, et rend le focus au bouton.
Correction proposée : traiter Échap dans l'écouteur du document (l. 260) quand `st.ouvert` est posé, ou donner le focus au panneau à l'ouverture.

### B6 · Avec trois alertes, la barre du haut déborde à 1440, 1366 et 1280 px — mineur

Où : `p/public/dashboard/barre.css:55` (les libellés ne se cachent que sous 1300 px ; rien ne replie les alertes).
Reproduire : banc (licence en retard, redevances en retard, notification urgente), Réglages TF Buddy, largeur 1440.
Constaté : vu au banc, bord droit du bouton Notifications à 1461 px, `scrollWidth` 1461 ; à 1280 px, encore 1283. Captures 9-reglages-profil (« Notifications » coupé), 9-barre-recherche.
Attendu : la barre tient dans la largeur ; le nombre à lire reste visible.
Correction proposée : passer les alertes à la ligne sous le titre, ou les replier en « 3 alertes » sous 1500 px.

### B7 · Une demande peut être liée à la réunion d'un autre magasin, ou à une réunion qui n'existe pas — mineur

Où : `p/src/assistance_tfb.php:278-281` (`id_meeting` pris s'il est numérique et positif, sans contrôle).
Reproduire : banc, `POST /dashboard/assistance/demande` avec `reunion: 299` (réunion « LEURRE » du magasin 5), puis `reunion: 399` (inexistante).
Constaté : vu au banc (API), 200 « Demande envoyée » dans les deux cas ; les demandes n° 200 et 205 du banc portent la réunion demandée.
Attendu : 422 « Réunion inconnue. » pour une réunion qui n'est pas dans la liste du magasin (`ep_assistance_reunions`).
Correction proposée : vérifier l'identifiant dans les réunions à venir du magasin avant l'envoi.

### B8 · Mon coffre-fort au téléphone : la page fait 418 px pour 390 — mineur

Où : page Coffre à 390 × 844 (largeur fixe d'un élément de la liste « À corriger »).
Reproduire : cockpit en ligne, `?shop=3&vue=coffre`, 390 px.
Constaté : vu en réel, `scrollWidth` 418, la ligne « À corriger » est coupée ; capture gardée hors du dépôt (données réelles).
Attendu : aucune largeur au-delà de l'écran.
Correction proposée : `min-width: 0` et retour à la ligne sur les lignes du coffre sous 480 px.

### B9 · Un jeton sans magasin passe `btqBonMagasin` — mineur, à vérifier

Où : `p/src/boutique_tfb.php:430-436` (`if ($s !== null && $s !== $shop)` : un jeton sans `shop` est accepté).
Reproduire : banc, jeton TF Buddy sans `shop` (`{id_owner, sub}` seulement).
Constaté : vu au banc (API), notifications 200, profil 200, `POST /dashboard/reglages/profil/langue` écrit.
Attendu : à vérifier sur TF Buddy : si un jeton de magasin porte toujours `shop`, refuser un jeton qui ne le porte pas.
Correction proposée : après vérification, `if ($s === null || $s !== $shop)` refuse.

### B10 · « aujourd’hui » calculé en UTC dans les Notifications — mineur

Où : `p/public/dashboard/barre.js:44` (`new Date().toISOString().slice(0, 10)`).
Reproduire : par le code, ouvrir les Notifications entre minuit et 1 h (2 h en été).
Constaté : la date du jour est celle d'UTC, donc la veille ; une notification de la veille est dite « aujourd’hui ».
Attendu : la date locale.
Correction proposée : composer la date avec `getFullYear`, `getMonth`, `getDate`.

## Design system

### D1 · Barre du haut : graisses 500 et 600, focus ocre, ombre, gris en dur — DESIGN_SYSTEM §4.1, §4.3, §2 ; focus 2 px `--accent`

Où : `p/public/dashboard/barre.css:11, 35, 39, 43, 44, 46` (500 et 600) ; `:10, 15` (focus `--prize-ink`, l'ocre d'avertissement) ; `:17` (`box-shadow` du panneau) ; `:8, 9, 45` (#5c5852, #cfc6ba, #3b3631).
Constaté : vu au banc, capture 9-barre-notifications.
Attendu : 400 et 700 ; contour `--accent` ; bordure seule ; jetons `--muted`, `--line`, `--ink`.

### D2 · Deux actions principales sur un écran — DESIGN_SYSTEM §2 (une seule action principale)

Où : Paramètres de vente (deux « Enregistrer » bordeaux), Mon profil (« Enregistrer » et « Changer le PIN »).
Constaté : vu au banc, captures 9-reglages-vente, 9-reglages-profil.
Attendu : une action principale par écran ; les autres en bouton secondaire.

### D3 · Réglages : graisse 600, bleu, liseré gauche ocre — §4.1 ; règle de Sam (pas de bande colorée)

Où : `p/public/dashboard/reglages.css:7, 46` (600) ; `:37, 48, 61` (#1f5f8b) ; `:44` (`.rgl-mien`, `border-left: 2px solid var(--prize-ink)`).
Constaté : vu au banc, capture 9-reglages-modeles.
Attendu : 700 ; couleurs des jetons ; pas de liseré coloré.

### D4 · « En cours » en bleu hors jetons — palette du DESIGN_SYSTEM

Où : `p/public/dashboard/caisse.css:29` (`.cai-bleu { color: #1f5f8b; }`), utilisé par `assistance.js:28-29`.
Constaté : vu au banc, captures 9-assistance-demandes, 9-telephone-assistance.
Attendu : l'état dit par la couleur de texte d'un jeton (ou un point de 8 px), pas par un bleu ajouté.

### D5 · Bande colorée en haut des cartes de Se former — règle de Sam

Où : `p/public/dashboard/seformer.css:124` (`.sf-carte`, `border-top: 3px solid var(--c)`).
Constaté : code ; page lue en ligne, capture hors du dépôt.
Attendu : carte à bordure 1 px `--line` ; la famille dite par le texte.

### D6 · Compteur en coin sur le carré des vidéos — règle de Sam (ni badge ni pilule)

Où : `p/public/dashboard/tutos.css:23` (`.tu-n`, rectangle de 14 px posé à −8 px du coin).
Constaté : vu au banc, captures 9-reglages-profil, 9-barre-notifications (le « 1 » sur le carré bordeaux du rail).
Attendu : le nombre dit en texte à côté du libellé, ou un point de 8 px. À trancher si ce compteur est voulu.

### D7 · Le × natif de la recherche de la barre — cohérence des champs

Où : `p/public/dashboard/barre.css` (rien sur `::-webkit-search-cancel-button`), alors que `dashboard.css:3307` le grise au rail.
Constaté : vu au banc, capture 9-barre-recherche (× bleu).
Attendu : le même × gris dans les deux champs.

### D8 · « Urgent » en 600 dans Assistance — §4.1

Où : `p/public/dashboard/assistance.css:85` (`.ast-urg`).
Attendu : 400 ou 700.

### D9 · Couleurs en dur du coffre et des formations — jetons du DESIGN_SYSTEM

Où : `p/public/dashboard/coffre.css:103-105` (types de fichiers : #B5452F, #2E7D4F, #2D5D80, #8C6BB1) ; `p/public/dashboard/formation.css:22-23, 41-43` (17 couleurs).
Constaté : code ; pages lues en ligne.
Attendu : les jetons de `shared/public/assets/ds/global.css`.

### D10 · Couleurs en dur dans seformer.js — jetons du DESIGN_SYSTEM

Où : `p/public/dashboard/seformer.js:35, 40, 45` (#8D1D2C, #222222, #F5EFE4…).
Attendu : `var(--accent)`, `var(--ink)` dans le style.

### D11 · Fenêtres natives `confirm()` et `prompt()` — cohérence des fenêtres

Où : `p/public/dashboard/reglages.js:241` (`prompt`, adresse du lien) ; `coffre.js:123, 459, 474` ; `boite.js:168, 889, 920` (`confirm`).
Attendu : la fenêtre de confirmation du design system, en français, aux boutons du dashboard.

### D12 · Messages de la fenêtre de connexion en minuscule initiale — français

Où : `p/src/tfb_magasin.php:115-127` (`tfbmMotif`), `:156`.
Constaté : vu au banc : « téléphone ou PIN incorrect… », « code SMS incorrect… ».
Attendu : une majuscule et un point, comme les autres messages (« Un PIN a exactement 4 chiffres. »).

### D13 · dashboard.css : 422 couleurs en dur hors blanc et 44 ombres — comptage

Où : `p/public/dashboard/dashboard.css` (fichier commun ; l'essentiel hors des pages de la partie 9).
Attendu : à reprendre avec les parties concernées.

## Améliorations

### A1 · Reconnaître le compte d'un autre magasin dès la connexion — effort petit

Pourquoi : au banc, avec le compte du magasin 4, la fenêtre se ferme et la session est gardée ; chaque page dit ensuite « celui d’un autre magasin ». `ep_tfb_etat` (`p/src/tfb_magasin.php:256-268`) ne lit que les offices.
Quoi : à la fin de la connexion (`tfb-magasin.js:124-132`), comparer le `shop` du jeton au magasin de la page et le dire dans la fenêtre, sans garder la session.

### A2 · Téléphone sans indicatif — effort petit

Pourquoi : « 0470… » rend 401 « téléphone ou PIN incorrect » ; `PANEL_AUTH_INPUT` (l. 119) n'est jamais rendu en 422.
Quoi : ajouter +32 à un numéro belge qui commence par 0 ; rendre `PANEL_AUTH_INPUT` en 422 avec la phrase du format.

### A3 · Prix des produits composés : plafond et ordre des tailles — effort petit

Pourquoi : 1 000 000 € accepté ; L 19,90 au-dessus de XL 12,90 accepté (`p/src/reglages_tfb.php:395-400`).
Quoi : un plafond (100 €) et un avertissement si L > XL ou XL > XXL.

### A4 · Réglages au téléphone — effort petit

Pourquoi : `?vue=reglages` à 390 px montre Exploitation sans rien dire ; la règle du téléphone (« Réglages restent à l'ordinateur ») n'est pas expliquée.
Quoi : une ligne « Les réglages se font à l’ordinateur. » à la place.

### A5 · Coffre au téléphone : boutons « Déposer » — effort petit

Pourquoi : au téléphone on lit, à l'ordinateur on écrit ; les boutons de dépôt restent visibles à 390 px.
Quoi : les cacher au téléphone, ou décider que le dépôt d'une photo prise au téléphone est voulu et l'écrire dans `p/CLAUDE.md`.

### A6 · La garde ignore des clés voisines du magasin — effort petit

Pourquoi : `id_shop=4`, `store=4`, `Shop=4` passent la garde ; aucun gestionnaire de la partie ne les lit aujourd'hui.
Quoi : refuser en 400 une requête de magasin qui porte ces clés, pour qu'un futur gestionnaire ne les lise pas sans contrôle.

## Pas testé

| Quoi | Pourquoi |
|---|---|
| Boîte mail au navigateur, IMAP réel | règle : ouvrir un e-mail réel le marque lu ; le banc n'a pas d'IMAP |
| Mails et automatisations : écran et essai | l'essai envoie un SMS ou un e-mail ; routes bloquées par le câblage |
| Assistant IA : questions, coach_objectifs | POST vers l'IA (règle) ; couverts par leurs tests |
| Formateur de Trooper | POST vers l'IA (règle) |
| Coffre : dépôt, ouverture d'un document | écritures ; l'ouverture est journalisée |
| Formations et suivi : écritures | écritures au cockpit en ligne interdites |
| TF Buddy réel : jeton d'un autre magasin sur les offices, `PANEL_AUTH_INPUT`, contenu réel des jetons (`shop`) | règle : aucun appel à TF Buddy hors du banc ; d'où B9 « à vérifier » |
| Mode console de bout en bout sur un serveur | la garde est essayée seule, par harnais ; le banc n'est pas en mode console |
| Balayage de toutes les routes sans paramètre de magasin | hors mesure ; seules les routes de la partie sont essayées |

## Tests existants

| Commande | Résultat |
|---|---|
| `php shared/bin/tests_noms_globaux.php` | ok, 340 fichiers, 5430 fonctions, 1073 constantes, aucune en double |
| `php shared/bin/test_chargement.php` | ok, tous les points d'entrée se chargent |
| `php panel/bin/tests_barre.php` | 57 ok |
| `php panel/bin/tests_reglages.php` | 129 ok (dont l. 249 : écriture sans réponse, incertaine, un seul PATCH) |
| `php panel/bin/tests_assistance.php` | 136 ok |
| `php panel/bin/tests_tfb_langue.php` | 7 ok |
| `php panel/bin/tests_videos.php` | 5086 ok |
| `php panel/bin/tests_sms_formulaires.php` | 22 ok |
| `php panel/bin/tests_boite_mail.php` | 29 ok |
| `php panel/bin/tests_assistant_ia.php` | 75 ok |
| `php panel/bin/tests_automatisations.php` | 34 ok |
| `php panel/bin/tests_coach_objectifs.php` | 67 ok |
| `php panel/bin/tests_ia_note.php` | 38 ok |
| `php consultant/bin/tests_coffre.php` | 40 ok |
| `php consultant/bin/tests_coffre_dates.php` | 48 ok |
| `php consultant/bin/tests_helpdesk.php` | 100 ok |
| `php formation/bin/tests_formation_continue.php` | 41 ok, un avertissement `http_response_code` (en-têtes déjà envoyés), sans effet |
| `php formation/bin/tests_formation_recherche.php` | 14 ok |
| `consultant/bin/tests_ia_assistant.php` | non lancé (consigne : échec connu, hors sujet) |
