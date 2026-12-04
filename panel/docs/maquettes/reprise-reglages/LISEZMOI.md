# Reprise du panel TF Buddy, part F : Frais, modèles d'e-mail, Boutique, Campagnes, Assistance (04/12/2026)

Audit : `panel/docs/audit-reprise-2026-12-04/F-marketing-support-reglages.md` (bloquants 1-3, gênants 4, 5, 6, 8 ; le
7 est à l'agent Ventes) et les erreurs E4, E17, E18 du `LISEZMOI.md` de l'audit. Captures au banc, données fictives,
1440 × 940 ×2 : `avant-*` (le code de départ, 8e1d31cc), `apres-*` (ce code). Script : `capturer.cjs` (en tête, comment
le relancer). Rien n'est écrit dans le vrai TF Buddy ni au cockpit de production (lu en GET seulement, sans le jeton du banc).

## Fait

| Point | Ce qui change | Captures |
|---|---|---|
| Bloquant 1 — Copier du mois précédent | « Copier du mois précédent » dans la nouvelle carte « Les lignes du mois » de Trésorerie › Frais : `POST /shops/{s}/costs/copy` {target_period}. Le nombre de lignes lues part avec la demande : si le mois a changé depuis (409), rien ne part, l'écran dit de relire. Rien le mois d'avant : dit (422). | `apres-1g` |
| Bloquant 2 — Modifier un frais | « Modifier » sur chaque ligne (date, type, description, montant) : `PATCH /shops/costs/{id}` {id_cost, date, amount, description}, jamais `id_shop`. Le choix « TVA comprise » suit le poste renommé. | `apres-1c`, `apres-1d` |
| Bloquant 3 — Supprimer un frais | « Supprimer » sur chaque ligne, quelle qu'en soit l'origine : `DELETE /shops/costs/{id}` ; une ligne d'« Ajouter un frais » ainsi supprimée ne s'annule plus d'ici (`panel_frais_ajout.annule_le`). | `apres-1e` |
| Gênant 6 — mois futurs, date choisie | Les mois se lisent jusqu'à décembre de l'année prochaine (le › s'arrête là) ; « Jour du mois » dans « Ajouter un frais » (borné à la fin du mois, le 1er par défaut). | `apres-1f`, `apres-1h` (avant : `avant-1h`) |
| E18 — deux routes pour la même liste | L'onglet lit `/shops/{s}/costs?period=` comme le panel (le compte du magasin s'il est le bon, sinon celui du cockpit), les lignes d'un autre magasin écartées ; le P&L est nourri des mêmes lignes (`phF:`). L'onglet ne lit plus `/owner/costs` que si `/costs` ne répond pas (la lecture gardée d'avant, sans le détail) ; le P&L du cockpit (`shared/src/pnl_ht.php`, `resultat.php`, hors du domaine) le lit encore quand sa garde a expiré — au banc et au contrat de test, les deux routes rendent les mêmes lignes. Les trois nouvelles écritures : le compte TF Buddy du magasin seul, et le bon (`btqBonMagasin`), la ligne relue dans le mois du magasin avant l'appel (TF Buddy ne compare pas le magasin). « Ajouter un frais » et « Annuler cet ajout » gardent le compte du cockpit (comportement existant, tables `panel_frais_tva`, `panel_frais_ajout` gardées). | `apres-1b`, `apres-1i` (sans compte : lecture, les gestes demandent le compte) |
| E4 / gênant 4 — mise en forme du complément | Le complément du franchisé s'écrit dans un petit éditeur (gras, italique, souligné, listes, lien https ou mailto, Bordeaux ou Noir, « Sans mise en forme »). Le HTML est nettoyé au cockpit par liste blanche (`rglHtmlSur` : b, strong, i, em, u, a href https/mailto, br, p, ul, ol, li, span style color seul ; jamais script, on*, style libre) et dans le navigateur avant l'aperçu ; un complément inchangé repart tel que TF Buddy l'a rendu. Le texte de TF Buddy reste en texte. Sans réponse : « issue incertaine, relisez ». | `apres-2`, `apres-2b` (avant : `avant-2`) |
| E17 — Boutique et Campagnes | `btqBonMagasin` avant chaque lecture et écriture de `/dashboard/boutique/*` et `/dashboard/campagnes/*` (aussi le statut des demandes de livraison) ; les supports se lisent avec le compte du cockpit si le jeton n'est pas du magasin. Une écriture sans réponse : 504 « issue incertaine, relisez », jamais rejouée. L'écran montre le texte du serveur (« le compte connecté est celui d'un autre magasin »). | `apres-4`, `apres-4b` (avant : `avant-4`, `avant-4b`) |
| Gênant 5 — Base de connaissance | Cinquième onglet de Se former et aide › Assistance (`?as=savoir`) : `GET /dashboard/assistance/savoir` lit `/shops/{s}/knowledge-base/resources` et `/knowledge-base/categories`. TF Buddy rend les ressources affectées sans regarder leurs dates : le cockpit garde les publiées, parues, pas expirées, du magasin ; liste blanche (titre, résumé, catégorie, dates, lien https) ; jamais la liste des magasins affectés (e-mails, téléphones) ; une ressource qui renvoie à la médiathèque de Se former n'est pas répétée (dit en bas). Recherche et catégorie. | `apres-3b`, `apres-3c` |
| Gênant 8 — pièces de l'Assistance | Word, Excel (.doc .docx .xls .xlsx), texte (.txt) et ZIP acceptés ; le type est lu dans les octets (conteneur OLE ou ZIP et son contenu) ; un document avec macros (vbaProject.bin, _VBA_PROJECT) et un texte qui commence par une balise sont refusés ; 6 Mo, dix par demande, comme avant. | `apres-3` (avant : `avant-3`) |

Ce que le navigateur reçoit, pour les changements surtout serveur : `GET /exploitation/frais` rendait les postes du mois
lus par `/owner/costs` ; il rend en plus `detail` (les lignes, liste blanche) et `moisMax`. `/dashboard/boutique/*` et
`/dashboard/campagnes/*` avec le jeton d'un autre magasin : avant, les données lues avec ce jeton ; après, 403 `refus`.

## Pas fait, et pourquoi

- Gênant 7 (fiche de production par bureau ou site) : à l'agent Ventes.
- Confort 9 à 16 : hors du lot demandé.
- `redevances_tfb.php:202` (`reconcile` sans `checkout_session_id`) : le retour de Stripe va au panel, pas au dashboard ;
  le changer demande de décider d'une adresse de retour au dashboard chez Stripe — une décision, pas une correction.
- « Ajouter un frais » demande toujours un libellé, et garde le compte du cockpit (son annulation aussi) : le passer au
  compte du magasin changerait le comportement de l'écran existant, ce que l'audit ne demande pas.

## Le banc

`docs/maquettes/clients-panel/banc/frais_sim.php` (nouveau : `/shops/{s}/costs`, `/owner/costs`, PATCH, DELETE, copy,
avec un leurre d'un autre magasin), `reglages_sim.php` (complément mis en forme, avec leurres), `assistance_sim.php`
(base de connaissance : expirée, à venir, brouillon, autre magasin, http, javascript:, médiathèque, e-mails des
magasins). Tests : `php panel/bin/tests_frais.php` (nouveau), `tests_reglages.php`, `tests_boutique.php`,
`tests_campagnes.php`, `tests_assistance.php`.
