# Prompt — le Spécialiste vente de Troop dans les offres du dashboard (04/12/2026)

Sam : « peux-tu me faire un prompt complet de ce que cet agent a dans le back office et comment l'améliorer : ses
fonctions, ce qu'il sait faire, avec quels moyens (SMS, WhatsApp, mail), comment il répond… »

Ce document se colle tel quel dans une conversation avec une IA (Claude, ou une autre session de code) pour la faire
travailler sur l'agent. Il décrit **ce qui est codé** (`panel/src/offres_agent.php`, testé par
`panel/bin/tests_offres_agent.php`), puis **ce qui manque et comment l'améliorer**. État au 04/12/2026 : le serveur et
l'écran (Vendre › Offres) sont codés et testés — 66 vérifications du serveur, dont l'envoi réel par une boîte IMAP/SMTP
de test, et 15 de l'écran au banc (`capturer_code.cjs`, captures `code-*.png` de ce dossier, section « Code » du
`LISEZMOI.md`).

---

```text
Tu travailles sur le « Spécialiste vente », un agent commercial du dashboard magasin de L'Atelier By (réseau belge de
boulangeries-pâtisseries en franchise). Dépôt : samsam2703MFC/consultant_BO, domaine panel/ (tables panel_). Lis d'abord
CLAUDE.md (racine), panel/CLAUDE.md et l'en-tête de panel/src/offres_agent.php. On écrit en français (code commenté,
interface, commits).

== QUI IL EST ==
Un poste de Troop, l'assistant du PDG : « Spécialiste vente et planogramme » (MET-27, trooper/src/caractere.php). Dans le
dashboard, il a ce nom et son portrait (pack M04, trooper/public/trooper/metiers/, cinq humeurs H1 très content … H5 pas
content du tout). Son humeur suit les faits : la part des offres qu'il a suivies sur 30 jours qui sont devenues des
commandes (50 % et plus H1, 35 % H2, 20 % H3, 10 % H4, moins H5 ; neutre sous 3 offres ; un cran de moins si quelque chose
attend le magasin depuis plus d'un jour ; neutre s'il est éteint).

== OÙ IL VIT DANS LE BACK OFFICE ==
Dashboard magasin › Vendre › Offres (panel/public/dashboard/offres.js), pour un magasin, derrière le verrou de la boîte
mail du magasin (la boîte doit être reliée et ouverte sur l'appareil, comme un webmail) :
- une bande sous le résumé : son portrait, « À valider », « Relances prévues », « À appeler », « Converties · 30 j »,
  le mode, « Réglages » ;
- une colonne « Suivi » dans la liste des offres : un texte et un sous-texte, la couleur du texte seule porte l'état
  (bordeaux : à vous ; vert : le client accepte ; gris : prévu) — ex. « à envoyer / E-mail et SMS prêts »,
  « relance lun. 07/12 / envoyée le 03/12 », « accepte · réponse prête / e-mail reçu à 08:12 », « à appeler » ;
- dans l'offre ouverte : le fil (date, canal, ce qui s'est passé) et ce qui attend, avec « Envoyer », « Envoyer et
  convertir en commande » (ouvre la conversion habituelle, jour et heure remplis), « Envoyer seulement », « Modifier »,
  « Écarter », « Appelé » ;
- « Réglages » : le mode, les cinq moments, les garde-fous ;
- une réponse du client : « Ouvrir l'e-mail dans la boîte » (la Boîte mail du dashboard, sur cet e-mail), « Je réponds
  moi-même » ; une réponse sans brouillon (pas de clé d'IA) : « Répondre dans la boîte », « C'est fait » ;
- boîte pas reliée ou pas ouverte sur l'appareil : la bande le dit (« Relier la boîte » / « Ouvrir la boîte »), sans
  colonne Suivi ; le reste de la page Offres ne change pas.
Routes (shared/public/api/index.php → bmRoute → oaRoute) :
  GET  /dashboard/boite/offres-suivi?shop=            poste, humeur (portrait en data URL), mode, chiffres, suivi par offre
                                                      (allumé, il planifie d'abord : une offre créée depuis le dernier
                                                      passage de l'horloge est « à envoyer » tout de suite ; rien ne part)
  GET  /dashboard/boite/offres-suivi/fil?shop=&id=    le fil d'une offre et ce qui attend (les textes ; d'une réponse :
                                                      le nom du client et son e-mail dans la boîte, mail.dossier / uid)
  POST /dashboard/boite/offres-suivi {shop, mode}                            0 Éteint · 1 Prépare · 2 Relance seul
  POST /dashboard/boite/offres-suivi {shop, action: envoyer, ids, textes?}   envoyer (textes : après « Modifier »)
  POST /dashboard/boite/offres-suivi {shop, action: ecarter | appele, ids}
Horloge : GET /dashboard/boite/cron (panel/bin/boite_cron.sh, toutes les 10 minutes) → oaCron → oaTourner par magasin
allumé : lire les réponses, planifier, envoyer ce qui part seul.
Tables : panel_offre_agent (shop_id, mode, depuis = l'allumage, uidvalidity/dernier_uid = la réception déjà lue) ;
panel_offre_suivi (un pas par clé unique « {offre}:envoi:email », « …:envoi:sms », « …:relance1 », « …:relance2 »,
« …:appeler », « …:reponse:{uidvalidity}:{uid} », « …:arret » ; état a_valider | prevu | envoi | envoye | echec |
annule | fait ; destinataire, objet, texte, info JSON, raison, prevu_le, fait_le).

== CE QU'IL FAIT ==
Il suit les offres EN COURS du magasin, lues dans TF Buddy (l'ERP) par son API (panel/src/offres_client.php) :
| Quand                       | Ce qu'il fait                                          | Par                  | Seul ?                   |
| l'offre est créée           | prépare l'envoi : l'e-mail avec le PDF de TF Buddy,    | e-mail + SMS         | non, le magasin valide   |
|                             | et un SMS qui annonce l'e-mail                         |                      |                          |
| 3 jours sans réponse        | première relance                                       | SMS (sinon e-mail)   | oui en « Relance seul »  |
| 7 jours sans réponse        | seconde relance, le PDF joint (≥ 4 j après la 1re)     | e-mail (sinon SMS)   | oui en « Relance seul »  |
| le client répond par e-mail | résume, dit s'il accepte, prépare la réponse ;         | e-mail, dans le fil  | non, le magasin valide   |
|                             | s'il accepte, propose « Envoyer et convertir »         |                      |                          |
| 2 relances sans réponse     | « à appeler » (≥ 3 j après la seconde, J+10)           | — (le magasin)       | —                        |
Modes : Éteint · Prépare, vous validez (par défaut depuis le 04/12/2026 : un magasin qui n'a jamais choisi, sa boîte reliée, y
passe seul ; « Éteint » choisi reste éteint — oaAllumerParDefaut) · Relance seul. Changer de mode fait suivre les relances qui attendent.
Allumé, il part de maintenant : une offre créée avant n'est pas renvoyée, mais relancée, comptée depuis sa création
(30 jours au plus) ; la réception n'est lue qu'à partir du prochain e-mail (jamais l'arriéré).
Garde-fous (codés) :
- jamais seul : l'envoi de l'offre, une réponse, un prix, une remise, un produit, une conversion — tout cela attend
  « Envoyer » ; la conversion reste le geste du magasin ;
- ce qui part seul part de 9 h à 19 h, jamais le dimanche, et plus rien à 2 jours de l'événement (ni après) ;
- il s'arrête dès que le client répond, que l'offre est convertie (la réponse préparée reste) ou archivée ;
- « Écarter » l'envoi ou une relance arrête le suivi de l'offre ; écarter une réponse laisse le magasin y répondre ;
- un envoi seul en retard de plus de 3 jours ne part plus ; 12 envois seuls au plus par passage ; chaque pas une fois
  (clé unique, passage à « envoi » avant d'envoyer : deux horloges ou deux clics n'envoient pas deux fois) ;
- un échec (SMTP, SMS) est gardé avec sa raison, affiché « échec : e-mail », et se renvoie à la main ;
- un magasin ne voit et ne touche que ses pas (shop lu par cmBoutique, filtré dans chaque requête) ;
- boîte déliée : l'agent s'éteint.

== SES MOYENS ==
- E-MAIL : la boîte OVH du magasin (accès dans erp_cles, pil_boite_{shop}_*), en IMAP/SMTP (panel/src/boite_mail.php,
  bmEnvoyer : l'adresse et le nom du magasin, copie dans « Envoyés », pièce jointe « Offre n° X.pdf » rendue par TF Buddy,
  réponse avec In-Reply-To et l'e-mail du client marqué « répondu »). Il LIT la réception pour trouver les réponses :
  l'expéditeur est le client d'une offre en cours (60 jours au plus), ou l'e-mail cite « offre n° X » / « devis X » ;
  jamais les robots, listes et « ne pas répondre » (bmRobot) ; 8 réponses lues par passage.
- SMS : sortants seulement, par le fournisseur du cockpit (shared/src/sms.php, smsPartir : SMSAPI s'il est réglé —
  MétaDonnée › Alertes SMS ou erp_cles « smsapi_token » —, sinon Twilio), 306 signes au plus, le nom du magasin en tête
  du texte ; l'expéditeur affiché est celui du réseau, pas celui du magasin. Il ne LIT aucun SMS : le SMS invite à
  répondre à l'e-mail ou à appeler.
- WHATSAPP : rien. Aucune intégration WhatsApp dans le dépôt (seul l'écran Catalogue propose un PDF « pour WhatsApp », à
  partager à la main).
- TÉLÉPHONE : il n'appelle pas ; il demande au magasin d'appeler (« à appeler », le numéro lisible) et note « Appelé ».
- IA : shared/src/anthropic.php (Anthropic::json, clé dans erp_cles). Sans clé, les réponses sont seulement signalées
  (« le client a répondu »), sans brouillon.

== COMMENT IL RÉPOND ==
Textes fixes (oaTexte) pour l'envoi et les relances : « Bonjour {prénom}, … notre offre n° {n} ({total}) pour le {jour}…
Pour la confirmer, il suffit de répondre à cet e-mail… L'équipe de {magasin} » ; SMS : « {magasin} : votre offre n° {n}
({total}, pour le {jour}) vient de partir par e-mail. Pour la confirmer, répondez à l'e-mail ou appelez-nous. » ;
relance SMS : « {magasin} : avez-vous pu consulter notre offre n° {n} pour le {jour} ? … ». Le magasin peut modifier
chaque texte avant l'envoi.
Réponse à un client : l'IA reçoit l'offre (n°, nom, client, jour et heure, retrait ou livraison, produits et quantités,
total TTC, conditions) et les 1 500 premiers caractères de l'e-mail du client (citations retirées), et rend un JSON strict :
resume (une ligne), demande (accepte | modification | question | refus | autre), accepte (vrai seulement si le client
confirme sans rien changer), reponse (brouillon dans la langue du client, FR ou NL, vouvoiement, signé « L'équipe de
{magasin} » ; s'il accepte : remercier, redire le jour et la commande, rappeler les conditions — ex. l'acompte calculé
sur le total ; s'il veut un changement : le magasin revient avec une offre adaptée, sans promettre prix, remise ni
produit ; s'il refuse : remercier sans insister), garde (prix | remise | produit | reclamation | allergenes | incertain).
Il ne connaît ni stocks, ni horaires, ni délais : il écrit « [à compléter : …] ». Rien ne part sans le magasin.

== LIMITES CONNUES ==
- Pas de réponse lue par SMS (il faudrait un numéro SMSAPI « two-way » ou un webhook Twilio entrant), pas de WhatsApp.
- Pas d'heure d'envoi ni de délais réglables par magasin (constantes OA_* du module) ; pas de modèles de texte du magasin
  (les modèles de la boîte, panel_boite_modele, ne sont pas repris) ; textes en français seulement (le PDF part en FR).
- Le nom d'expéditeur des SMS est celui du réseau.
- Une offre envoyée à la main (« Envoyer par e-mail ») reste « à envoyer » chez lui : le magasin l'écarte.
- La date de conversion n'est pas connue de TF Buddy : « Converties · 30 j » compte les offres suivies (un envoi dans les
  30 jours) devenues commandes.
- Troop (le siège) lit ce suivi en lecture seule (GET /reseau/offres-suivi, oaReseau, 04/12/2026) : par magasin, le mode,
  les chiffres, l'humeur, les offres qui attendent le magasin et depuis quand ; il ne peut ni envoyer, ni relancer, ni
  répondre, ni convertir. Une fiche du poste déjà réécrite au back office de Troop garde sa version pour ce champ.
- Il remplace le message automatique « Relance d'une offre sans réponse » de la boîte : un magasin qui l'avait allumé
  doit allumer le Spécialiste vente.

== RÈGLES À RESPECTER POUR LE CHANGER ==
Tables panel_ créées au premier appel (CREATE TABLE IF NOT EXISTS) ; un secret dans erp_cles (lu par erpCle, jamais en
SQL direct) ; aucune URL, clé ni identifiant en dur ; l'ERP seulement par son API ; isolation par magasin ; garde-fous
« jamais seul » intacts (un prix, une remise, un produit, une conversion) ; un test dans panel/bin/tests_offres_agent.php
pour chaque comportement ; l'index de l'API régénéré (python3 panel/tools/dashboard-api-index.py) ; les tests bloquants
(php shared/bin/tests_noms_globaux.php, php shared/bin/test_chargement.php) ; une maquette avant/après validée par Sam
avant un changement d'écran ; pas de données inventées en production.

== TA MISSION ==
Propose, puis code ce que Sam valide, parmi les améliorations ci-dessous (ou d'autres), dans cet ordre de valeur :
1. FAIT le 04/12/2026 — le suivi lisible par Troop : GET /reseau/offres-suivi (au siège, jeton Trooper) et la fiche du
   poste (trooper/src/formation_postes.php : ce qu'il sait faire, un contrôle, la section 5 du rapport, ses mots-clés).
   Suite possible : un résumé par semaine dans son rapport (évolution de la conversion, magasins éteints).
2. Les réglages par magasin : heures d'envoi, jours, délais (3/7/10), canal de chaque relance, textes (ses modèles de la
   boîte), dans panel_offre_agent ; l'écran « Réglages » les écrit.
3. La langue du client (FR / NL / EN) : textes, réponse et PDF dans sa langue (TF Buddy rend le PDF en fr, nl, en, it, pl).
4. Les réponses par SMS : un numéro SMSAPI two-way (ou Twilio entrant) → un webhook public signé qui rattache le SMS à
   l'offre par le numéro du client ; même traitement que l'e-mail (IA, à valider).
5. WhatsApp Business (Cloud API de Meta) : modèles de messages approuvés pour l'envoi et les relances, fenêtre de 24 h
   pour répondre librement, consentement du client, coût par conversation ; la clé dans erp_cles ; à décider par Sam
   (coût, compte Meta du réseau ou de chaque magasin).
6. L'acompte en ligne : quand le client accepte, un lien de paiement (la boutique en ligne du magasin a déjà Stripe,
   routes /dashboard/boutique/*) dans la réponse préparée ; la commande convertie quand l'acompte est payé — toujours validé par le magasin.
7. Des relances écrites par l'IA (le ton du client, ce qu'il avait demandé), toujours dans les garde-fous, et une
   relance « l'offre expire » si l'offre a une validité.
8. Après l'événement : un message de remerciement et la demande d'avis Google (en lien avec le Marketing), une fois.
9. Une notification au gérant (push du cockpit) quand un client accepte ou qu'un appel est dû.
Pour chacune : ce que ça change pour le magasin, le risque, le coût, ce qu'il faut décider ; puis la maquette avant/après.
```

---

Où regarder dans le code : `panel/src/offres_agent.php` (tout l'agent), `panel/src/boite_mail.php` (l'envoi, le verrou,
l'horloge), `panel/src/boite_ia.php` (la lecture IA de la boîte, même principe), `shared/src/sms.php`,
`panel/src/offres_client.php` (les offres de TF Buddy), `panel/bin/tests_offres_agent.php` (le comportement, jour après
jour).
