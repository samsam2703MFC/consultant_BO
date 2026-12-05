# Correctifs de l'audit complet — part 9 : Transversal

05/12/2026 · part 9 · **27 faits, 0 pas fait, 2 à décider** (D13, A5). Bugs : le bloquant, le majeur et les 8 mineurs
sont faits. Design : 11 faits, D5 l'était déjà, D13 est à décider. Améliorations : A1, A2, A3, A4 et A6 faites ; pour A3,
seul l'ordre des tailles est fait, le plafond est à décider ; A5 est à décider.

Tout est essayé au banc (TF Buddy simulé, données fictives) : `banc.php` sur 8790, et le site assemblé sur 8890 avec la
base de TEST `cockpit_test_p9`. Les serveurs PHP n'ont aucune sortie réseau (proxy mort, `no_proxy` limité à 127.0.0.1).
Les captures sont prises à `deviceScaleFactor: 2`, et toute requête hors 127.0.0.1 est refusée.
- Coffre : les documents du magasin 3 sont quatre lignes fictives de la base de TEST.
- Formation continue : le dossier est une réponse fictive servie par le navigateur.

Aucune requête n'est partie vers le vrai TF Buddy. Le format des jetons de magasin est lu dans le code de TFB-Panel
(`services/AuthService.php`).

| Point | État | Ce qui change | Fichiers | Preuve |
|---|---|---|---|---|
| B1 (bloquant) | fait | La garde n'admet comme magasin qu'un entier positif ou une chaîne de chiffres, dans l'adresse comme dans le corps JSON. Un décimal (`4.0`, `4e0`), un booléen, un objet ou une chaîne mêlée (`4abc`) rend 400 « Magasin illisible (« shop ») : un numéro de magasin est attendu. » avant toute lecture. Les gestionnaires de la part relisent le magasin aussi strictement, sans autre conversion : demande au bureau, Assistant IA (3 endroits), modèles de l'assistant, Boîte mail. | `shared/src/acces.php`, `consultant/src/helpdesk.php`, `panel/src/assistant_ia.php`, `panel/src/assistant_magasin.php`, `panel/src/boite_mail.php` | `shared/bin/tests_acces_magasin.php` (nouveau, 37) ; `tests_helpdesk.php` (4.0, '4.0', true, '4abc' : rien ne part) ; harnais de la garde ci-dessous |
| B2 (majeur) | fait | `POST /helpdesk/magasin` (« Demander au réseau de relever le maximum ») part une seule fois, avec un seul compte. Sans réponse, la route rend 504 `incertain` : « TF Buddy n’a pas répondu : issue incertaine, relisez vos demandes avant de recommencer. ». Sur un refus explicite, elle rend 422 « TF Buddy refuse la demande (motif). », sans nouvel essai avec le compte administrateur. Le libellé technique `POST /cases` n'est plus montré. Côté fiche produit : sans réponse, pas de bouton « Renvoyer la demande », et la phrase du serveur s'affiche telle quelle. | `consultant/src/helpdesk.php` (`hdkEchecDemande`), `panel/public/dashboard/dashboard.js` (lignes B2 seulement) | `tests_helpdesk.php` : 9 KO sur le code d'origine (« POST /cases : 2 »), 111 ok après ; extrait ci-dessous |
| B3 (mineur) | fait | Une demande d'Assistance envoyée avec le compte du cockpit, sans réponse : 504 « issue incertaine », comme avec le compte du magasin. Si le cockpit n'a pas de compte : 502 « la demande n’est pas partie ». Sur un refus : 422 ou 502 « TF Buddy refuse la demande (…). ». | `panel/src/assistance_tfb.php` | `tests_assistance.php` (147) |
| B4 (mineur) | fait | Un changement de PIN resté sans réponse rend 504 `incertain` : « TF Buddy n’a pas répondu : le PIN a peut-être changé. Essayez le nouveau à la prochaine connexion. ». Avant : 502 « TF Buddy injoignable ». | `panel/src/tfb_magasin.php` | `tests_reglages.php` (le test « injoignable : 502 » devient « 504 incertain ») |
| B5 (mineur) | fait | Échap ferme le panneau de la barre ouvert à la souris, où que soit le focus, puis rend le focus au bouton. Il ne fait rien si une fenêtre (connexion, confirmation) est ouverte par-dessus. | `panel/public/dashboard/barre.js` | `tests_barre.php` ; au banc : panneau fermé après un clic puis Échap |
| B6 (mineur) | fait | Les alertes de la barre sont dans leur propre rangée, qui passe à la ligne ; la barre ne dépasse plus. | `panel/public/dashboard/barre.css`, `barre.js` | Avec trois alertes au banc, la page faisait 1461 px de large à 1440 et 1283 px à 1280 ; elle fait maintenant la largeur de la fenêtre. [1440 avant](9-B6-barre-1440-avant.png) / [après](9-B6-barre-1440-apres.png), [1366 avant](9-B6-barre-1366-avant.png) / [après](9-B6-barre-1366-apres.png), [1280 avant](9-B6-barre-1280-avant.png) / [après](9-B6-barre-1280-apres.png) |
| B7 (mineur) | fait | Une demande liée à une réunion est envoyée seulement si cette réunion figure parmi les réunions à venir, non annulées, du magasin. Sinon, 422 « Réunion inconnue. ». Si la liste ne se lit pas, 502 et rien ne part. Un identifiant de réunion décimal est refusé. | `panel/src/assistance_tfb.php` | au banc, ci-dessous ; `tests_assistance.php` |
| B8 (mineur) | fait | Au téléphone, chaque bouton « À corriger » du coffre se lit comme une phrase qui passe à la ligne (point, pièce, état). Le `.btn` du design system est en `nowrap`, ce qui faisait dépasser la ligne « Votre contrat et votre DIP… ». | `panel/public/dashboard/coffre.css` | Coffre vide (magasin 2) à 390 px : la page faisait 418 px de large, elle fait 390 px. [avant](9-B8-coffre-telephone-avant.png) / [après](9-B8-coffre-telephone-apres.png) ; `tests_coffre.php` |
| B9 (mineur) | fait | Un jeton TF Buddy qui ne dit pas son magasin est refusé : 403 « Le compte TF Buddy connecté ne dit pas son magasin : reconnectez celui de ce magasin. ». Les lectures d'Assistance ne le prennent plus pour le compte du magasin. Vérifié dans TFB-Panel (`AuthService.php`) : une session de magasin refuse un jeton dont l'`id_shop` ne correspond pas, donc un vrai jeton de magasin porte toujours son magasin. | `panel/src/boutique_tfb.php` (`btqBonMagasin`), `panel/src/assistance_tfb.php` | au banc, ci-dessous ; `tests_reglages.php` ; le jeton d'essai de `tests_clients.php` porte désormais `id_shop` |
| B10 (mineur) | fait | « Aujourd’hui » dans les Notifications : la date d'Europe/Brussels (`Intl`, `timeZone`), plus celle d'UTC. | `barre.js` | `tests_barre.php` |
| D1 | fait | Barre du haut : graisses 500 et 600 remplacées par 400 et 700 ; contour de focus `--accent` ; panneau sans ombre ; gris en dur remplacés par des jetons (`--muted-2`, `--faint`, `--ink`). | `barre.css` | [avant](9-D1-notifications-avant.png) / [après](9-D1-notifications-apres.png) |
| D2 | fait | Une seule action principale par écran : sur Paramètres de vente, l'« Enregistrer » des menus devient secondaire ; sur Mon profil, l'« Enregistrer » de la langue devient secondaire (« Changer le PIN » reste l'action principale). | `panel/public/dashboard/reglages.js` | [vente avant](9-D2-vente-avant.png) / [après](9-D2-vente-apres.png), [profil avant](9-D2-profil-avant.png) / [après](9-D2-profil-apres.png) |
| D3 | fait | Réglages : graisse 600 remplacée par 700, le bleu #1f5f8b par des jetons. Le liseré de `.rgl-mien` avait déjà été retiré (a81562ff3, 04/12). | `panel/public/dashboard/reglages.css` | [avant](9-D3-modeles-avant.png) / [après](9-D3-modeles-apres.png) |
| D4 | fait | Assistance : « En cours » et « En revue » ne sont plus en bleu, ils prennent la couleur du texte. « Reprise à la visite » non plus. `caisse.css`, fichier de la part 4, n'est pas touché. | `panel/public/dashboard/assistance.js` | [avant](9-D4-assistance-avant.png) / [après](9-D4-assistance-apres.png) ; `tests_assistance.php` |
| D5 | fait (déjà) | Les bandes de couleur des cartes de Se former avaient déjà été retirées (a81562ff3, 04/12) : `.sf-carte` a une bordure de 1 px `--line`. | — | `seformer.css:124` |
| D6 | fait | Plus de compteur posé en coin du carré des vidéos ; le nombre est dit dans le titre (« 1 nouvelle vidéo à voir »). | `panel/public/dashboard/tutos.js`, `tutos.css` | [avant](9-D6-carre-videos-avant.png) / [après](9-D6-carre-videos-apres.png) ; `tests_videos.php` |
| D7 | fait | Le × du champ de recherche de la barre est gris, comme au rail. | `barre.css` | [avant](9-D7-recherche-avant.png) / [après](9-D7-recherche-apres.png) |
| D8 | fait | « Urgent » dans Assistance : graisse 700. | `panel/public/dashboard/assistance.css` | `tests_assistance.php` |
| D9 | fait | Coffre : couleurs des types de fichiers en jetons (pdf `--danger`, xls `--green`, doc `--chart-goal`, image `--mc-nl`, autre `--muted`). Formations et suivi : étiquettes en jetons (`--chip`, `--chart-goal-soft`, `--color-popup`) et bandeaux des nouveautés en aplats de jetons, sans dégradé. Le survol #6f1622 de `formation.css` est conservé : c'est celui que `global.css` documente pour `--accent`. | `panel/public/dashboard/coffre.css`, `panel/public/dashboard/formation.css` | [coffre avant](9-D9-coffre-types-avant.png) / [après](9-D9-coffre-types-apres.png), [formations avant](9-D9-formation-nouveautes-avant.png) / [après](9-D9-formation-nouveautes-apres.png) ; `tests_coffre.php`, `tests_videos.php` |
| D10 | fait | Se former : les colonnes de l'accueil utilisent `var(--accent)`, `var(--ink)` et `var(--color-popup)` (#78554B, le jeton de la même couleur) ; l'étiquette par défaut utilise `--chip` / `--ink`. L'encre crème des couvertures (#F5EFE4) reste en dur, faute de jeton (Sam : « gardons les codes couleur des catalogues »). | `panel/public/dashboard/seformer.js` | [avant](9-D10-seformer-accueil-avant.png) / [après](9-D10-seformer-accueil-apres.png) ; `tests_videos.php` |
| D11 | fait | Plus de fenêtre native. Deux fonctions nouvelles dans `tfb-magasin.js` : `DashTfb.confirmer({titre, texte, ok, danger})` et `DashTfb.demander({titre, libelle, valeur, ok})`. Elles ouvrent la fenêtre `.confirm` du design system : Échap ou Annuler ferme, Entrée valide, et le focus revient ensuite là où il était. Elles servent à : ajouter un lien dans les modèles de Réglages (la sélection du texte est gardée), retirer une grande date, écarter une pièce, fermer un dépôt en cours, effacer des e-mails (sélection ou un seul) et allumer le pilote. Si ces fonctions manquent, la fenêtre native sert de repli. | `panel/public/dashboard/tfb-magasin.js`, `reglages.js`, `coffre.js`, `boite.js` | [coffre avant](9-D11-coffre-exclure-avant.png) (la pièce : la fenêtre native ne se capture pas, journal « confirm : « Statuts de la société » ne concerne pas… ») / [après](9-D11-coffre-exclure-apres.png) ; [lien après](9-D11-lien-apres.png) (avant : `window.prompt`, journal « prompt : Adresse du lien… ») ; `tests_coffre.php`, `tests_boite_mail.php`, `tests_reglages.php`. La Boîte mail n'est pas capturée : il faudrait un serveur IMAP d'essai. |
| D12 | fait | La fenêtre de connexion affiche des messages qui commencent par une majuscule et finissent par un point : « Téléphone ou PIN incorrect, ou accès inactif. », « Le téléphone et le PIN sont attendus. », « Le code reçu par SMS est attendu. », etc. | `panel/src/tfb_magasin.php`, `tfb-magasin.js` | [vide avant](9-D12-connexion-vide-avant.png) / [après](9-D12-connexion-vide-apres.png), [PIN avant](9-D12-connexion-pin-avant.png) / [après](9-D12-connexion-pin-apres.png) ; `tests_reglages.php`, `tests_clients.php` |
| D13 | à décider | `dashboard.css` est commun à toutes les parts : il compte 422 couleurs en dur et 44 ombres, presque toutes hors de la part 9. | — | ci-dessous |
| A1 | fait | Si le compte qui se connecte est celui d'un autre magasin, ou ne dit pas son magasin, la connexion est refusée en 409. La session n'est pas gardée ; elle est fermée au mieux par `POST /panel/auth/logout`. La fenêtre reste ouverte et le dit : « Ce compte TF Buddy est celui d’un autre magasin : la session n’est pas gardée. Connectez le compte d’un employé de ce magasin. ». | `tfb_magasin.php` (`tfbmAutreMagasin`), `tfb-magasin.js` | Page du magasin 4 au banc, compte du magasin 3. Avant : la fenêtre se fermait et la session était gardée. Après : la fenêtre reste ouverte avec le message, et la session n'est pas gardée. [avant](9-A1-autre-magasin-avant.png) / [après](9-A1-autre-magasin-apres.png) ; `tests_reglages.php` |
| A2 | fait | Le numéro de téléphone est complété : « 0470… » devient « +32470… », et « 0048… » devient « +48… ». Il doit ensuite être au format international, sinon 422 « Numéro de téléphone invalide : au format international (+32…, +48…). ». L'erreur `PANEL_AUTH_INPUT` de TF Buddy rend aussi 422. | `tfb_magasin.php` | `tests_reglages.php` |
| A3 | fait (en partie) | Prix des produits composés : si L coûte plus que XL, ou XL plus que XXL, un avertissement s'affiche pendant la frappe, sans redessiner la page. Le plafond est à décider. | `reglages.js` | [avant](9-A3-tailles-avant.png) / [après](9-A3-tailles-apres.png) ; `tests_reglages.php` |
| A4 | fait | Au téléphone, `?vue=reglages` affiche « Les réglages se font à l’ordinateur. » au lieu d'ouvrir Exploitation sans rien dire. | `dashboard.js` (ligne A4 seulement) | [avant](9-A4-reglages-telephone-avant.png) / [après](9-A4-reglages-telephone-apres.png) ; `tests_reglages.php` |
| A5 | à décider | Les boutons « Déposer » du coffre au téléphone. | — | ci-dessous |
| A6 | fait | La garde refuse en 400 une clé voisine du magasin : `id_shop`, `store`, `Shop`, `magasin_id`, `shopId`… (`ACCES_CLES_VOISINES`, sans tenir compte de la casse, ni des `_` et `-`). | `shared/src/acces.php` | `tests_acces_magasin.php` ; harnais ci-dessous |

## Ce qui change au serveur (avant / après)

**B1 et A6.** Garde seule, session du magasin 3, mode console. Le harnais reprend les doublures des tests.

| Requête | Avant | Après |
|---|---|---|
| `POST /dashboard/assistance/demande {"shop":4.0,"domaine":"sales"}` | passe | 400 « Magasin illisible (« shop ») : un numéro de magasin est attendu. » |
| `POST /dashboard/reglages/profil/langue {"shop":4.5}` | passe | 400, même message |
| `POST /assistant/magasin/modeles/1/supprimer {"shop":4.0}` | passe | 400 |
| `POST /helpdesk/magasin {"shop":4.0}` | passe | 400 |
| `POST /dashboard/assistance/demande {"shop":true}`, `{"shop":"4abc"}`, `{"shop":{"id":4}}`, `{"shop":3.0}` | passe | 400 |
| `GET /dashboard/reglages/profil?id_shop=4`, `?store=4`, `?shop=3&Shop=4` | passe | 400 « Magasin illisible (« id_shop ») … » (la clé est nommée) |
| `GET /dashboard/barre/notifications?shop=4`, `?shop=3,4`, `?shopId=4` | 403 | 403 (inchangé) |
| `GET /dashboard/barre/notifications?shop=3` | passe | passe |

**B2.** Doublures de `tests_helpdesk.php` ; `PanelApi::envoi` ne répond pas (HTTP 0), puis refuse (403), puis rend 500.
- Sur le code d'origine : « POST /cases : 2 » (le compte administrateur renvoie la demande). Les réponses étaient
  `{"ok":false,"error":"Le panel a refusé POST /cases (HTTP 0 : délai dépassé (doublure))"}` sans réponse, et
  `"Le panel a refusé POST /cases : … (HTTP 403 : interdit (doublure))"` sur le refus. Le magasin `4.0` était accepté :
  `{"ok":true,"id":501,…}`.
- Après la correction, un seul envoi dans chaque cas, et aucun SMS ni suivi sans réponse :
  - Sans réponse : HTTP 504 `{"ok":false,"incertain":true,"relire":true,"error":"TF Buddy n’a pas répondu : issue incertaine, relisez vos demandes avant de recommencer."}`.
  - Refus : HTTP 422 `{"ok":false,"error":"TF Buddy refuse la demande (motif du panel)."}`.
  - Erreur du serveur : HTTP 502.

**B7.** Au banc, jeton du magasin 3, `POST /dashboard/assistance/demande`.

| `reunion` | Avant (audit, au banc) | Après |
|---|---|---|
| 299 (réunion du magasin 5) | 200 « Demande envoyée » | 422 `{"ok":false,"error":"Réunion inconnue."}` |
| 399 (inexistante) | 200 « Demande envoyée » | 422 `{"ok":false,"error":"Réunion inconnue."}` |
| 301 (réunion à venir du magasin 3) | 200 | 200 `{"ok":true,"id":200,"ref":"CASE-…","compte":"magasin",…}` |

**B9.** Au banc, avec un jeton qui ne porte que `{exp, id_owner, sub}` :
- Avant (audit, au banc) : les notifications et le profil rendaient 200, et `POST /dashboard/reglages/profil/langue`
  écrivait.
- Après : 403 sur les deux requêtes, avec `{"ok":false,"refus":true,"magasin":false,"error":"Le compte TF Buddy connecté ne dit pas son magasin : reconnectez celui de ce magasin."}`.

**B4 et A2** (doublures de `tests_reglages.php`) :
- `change-pin` sans réponse : avant 502 « TF Buddy injoignable », après 504
  `{"error":"TF Buddy n’a pas répondu : le PIN a peut-être changé. Essayez le nouveau à la prochaine connexion.","incertain":true}`.
- Connexion avec « 0470… » : le numéro part en `+32470…`. Avec « 12ab », la connexion rend 422 et rien ne part.

## À décider

- **D13**, les couleurs et ombres de `dashboard.css`. Ce fichier est commun : ses 422 couleurs en dur et 44 ombres sont
  presque toutes dans les pages des autres parts, et neuf branches le modifient en même temps. Proposition : un lot à
  part, après la fusion des neuf branches, page par page, avec les captures de chaque part.
- **A3**, le plafond du prix d'un produit composé. Il faut choisir un montant : l'audit propose 100 €, et un plafond
  bloquant refuserait une vraie saisie. Proposition : un avertissement au-delà de 100 €, sans refus, comme pour l'ordre
  des tailles.
- **A5**, « Déposer » au téléphone. La règle « au téléphone on lit » s'oppose à l'intérêt de déposer la photo d'un
  document prise au téléphone. Proposition : garder « Déposer » au téléphone (photo d'une attestation) et l'écrire dans
  `panel/CLAUDE.md`, ou bien le cacher sous 700 px.
- **D6**, que Sam valide : le compteur en coin du carré des vidéos est retiré, et le nombre se lit dans le titre. Si Sam
  voulait garder un compteur, proposition : un point de 8 px.
- **D10**, l'encre crème des couvertures (#F5EFE4) n'a pas de jeton. Proposition : un jeton `--catalogue-encre` dans
  `global.css`, ou bien garder l'exception, écrite dans le design system.

## À aligner dans les autres parts (pas dans le périmètre de la part 9)

- Des gestionnaires d'autres parts convertissent encore le magasin largement : `achShop` (`(int)`), `frais.php`,
  `production_flux.php`, `prix_produit.php`, `revue_soir.php`, `benchmark.php`. En mode console, la garde les protège
  désormais (400 avant eux). Proposition : la même lecture stricte (entier ou chaîne de chiffres) dans chacun.
- Des lectures d'autres parts acceptent encore un jeton qui ne dit pas son magasin (`$s === null || $s === $shop`) :
  `panel/src/campagnes_tfb.php:505` (supports), `panel/src/frais.php:539` (`phCompteDuMagasin`),
  `panel/src/production_flux.php:389, 496`. Ce sont des lectures, mais avec un compte qui n'est peut-être pas celui du
  magasin. Proposition : `$s === $shop`, comme `btqBonMagasin` (B9).
- Le « NOUVEAU » blanc posé sur le bandeau des nouveautés (Formations et suivi, `.fs-nc-b em`) est une étiquette en coin. L'audit ne le relève pas ; il n'est pas changé. Proposition : le dire en texte sous le titre (« nouvelle »).
- `.cf2-l.sel` au coffre garde un liseré de 3 px sur le bord gauche de la ligne choisie : c'est un fond, pas une bordure,
  mais il se lit comme une bande colorée (règle de Sam). L'audit ne le relève pas ; il n'est pas corrigé ici.

## À dire à TF Buddy

Rien. `PANEL_AUTH_INPUT` est désormais rendu en 422 côté cockpit (A2).

## Textes à mettre à jour (session principale)

- `panel/CLAUDE.md` (ou `shared/CLAUDE.md`, partie « garde ») : une route de magasin rend 400 « Magasin illisible » pour
  un magasin qui n'est ni un entier positif ni une chaîne de chiffres, et pour une clé voisine (`id_shop`, `store`,
  `Shop`…).
- `panel/CLAUDE.md`, compte TF Buddy du magasin :
  - Un jeton qui ne dit pas son magasin est refusé, comme celui d'un autre magasin (B9).
  - La connexion refuse en 409 le compte d'un autre magasin et ne garde pas sa session (A1).
  - Le numéro est complété en +32 (A2).
- `panel/CLAUDE.md` (demandes au bureau) : `POST /helpdesk/magasin` ne renvoie jamais une demande, ni sans réponse
  (504 « issue incertaine »), ni après un refus.
- `docs/DESIGN_SYSTEM.md` : au dashboard, la fenêtre de confirmation et la fenêtre de saisie s'ouvrent par
  `DashTfb.confirmer()` et `DashTfb.demander()` (`tfb-magasin.js`) ; plus de `window.confirm` ni de `window.prompt`.

## Tests lancés

Tous passent :
- Garde et chargement : `php shared/bin/tests_noms_globaux.php` (aucune en double), `php shared/bin/test_chargement.php`
  (tous les points d'entrée se chargent), `php shared/bin/tests_acces_magasin.php` (37).
- `panel/bin/tests_*.php`, tous les fichiers, dont :
  - `tests_assistance` (147), `tests_reglages` (147), `tests_barre` (62), `tests_boite_mail` (31), `tests_clients` (133),
    `tests_videos` (5089).
  - `tests_boite_pilote` n'est pas lancé : il lui faut un serveur IMAP d'essai.
- `consultant/bin/tests_helpdesk.php` (111), `tests_coffre.php` (44), `tests_coffre_dates.php` (48).
- `formation/bin/tests_formation.php` (109), `tests_formation_continue.php` (41).
- `php pilotage-reseau/tests/hr/run.php` (141).
- `php -l` sur chaque PHP touché et `node --check` sur chaque JS touché.
