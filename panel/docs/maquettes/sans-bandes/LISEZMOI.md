# Jamais de bande sur le bord d'une vignette (04/12/2026)

Sam, en voyant la carte « Marge de l'offre » (Vendre › Offres, bande verte à gauche) : « retire les bandes de couleur sur
les bords des vignettes (ne jamais en mettre) ». La règle est écrite dans `docs/DESIGN_SYSTEM.md` (§2, Principes).

Avant / après (`avant-marge.png`, `apres-marge.png`, au banc du Spécialiste vente, données FICTIVES ;
`BANC_PASS=… OFFRES_CSS_AVANT=… node capturer.cjs`, 2 vérifications) : la carte garde son filet de 1 px tout autour ; son
état reste dit par le point de couleur de son en-tête et la couleur des pourcentages.

Ce qui est retiré, dans le dashboard franchisé et dans le design system qu'il charge :

| Où | Avant | Après |
|---|---|---|
| Vendre › Offres, « Marge de l'offre » (`offres.css`) | bande de 3 px verte, abricot ou rouge à gauche | filet de 1 px |
| Se former, cartes du téléphone (`seformer.css`) | bande de 3 px de la couleur de la famille en haut | filet de 1 px ; « continue » en pointillés tout autour |
| Se former, en-têtes des quatre familles (`seformer.css`) | trait de 3 px de la couleur de la famille | filet de 1 px |
| Mon équipe, tâches dans les creux (`equipe.css`, `equipe.js`) | bande de 3 px de la couleur de la zone à gauche | le nom de la tâche écrit dans la couleur de sa zone |
| Campagnes, aperçu des visuels (`campagnes.css`, `campagnes.js`) | trait de 2 px à l'accent de la marque sous l'image | filet de 1 px |
| Réglages, le complément du magasin dans l'aperçu du message (`reglages.css`) | trait de 2 px abricot à gauche | rien : l'aperçu montre l'e-mail tel qu'il part |
| Encadrés gris : nouveautés (`.db-nv`), fin de réponse de l'assistant (`.ia-fin`), formation adaptée (`.fs-adapt`), exemple du coffre (`.cf2-ex`) | bande grise de 3 à 4 px à gauche, un seul coin droit | fond teinté, quatre coins arrondis |
| Citations : le mot de la campagne (`.mc-mot p`), observations des concurrents (`.cnq-obs`) | trait gris à gauche | rien |
| Chiffres clés : `.kpi` (design system, Mon équipe et ailleurs), `.fd-k` | bande grise de 3 px devant chaque chiffre | un filet de 1 px entre deux chiffres |
| Design system : `.levier-item` (inutilisée) | bande de 3 px de la couleur du levier | rien |
| Marketing : `.mm-afaire li.urg`, `.mm-ecarts li.g3/.g4` | couleur d'une bande qui n'était pas dessinée | règles retirées |

Restent, parce que ce ne sont pas des bords de vignettes : le filet de 1 px entre deux colonnes, les repères et légendes des
graphiques, les gabarits imprimés du catalogue et des documents A4, le trait des citations dans un e-mail reçu (Boîte mail).

## Dans les autres portails (04/12/2026, « oui retire-les aussi dans les autres portails »)

La même règle, appliquée partout où un écran dessinait une bande sur le bord d'une carte, d'un encadré ou d'une ligne
choisie. L'information que portait la couleur passe dans le texte (couleur du mot ou du chiffre), un point de 8 px, ou le
fond teinté de la ligne choisie.

| Portail | Fichiers | Ce qui change |
|---|---|---|
| Cockpit consultant (commun) | `shared/public/assets/css/app.css`, `templates.js`, `app.js` | ligne choisie : fond teinté et texte en couleur primaire, sans trait à gauche ; insights `.ps-ins` et inventaires `.in-q` : le chiffre en couleur ; encadrés `.ao-fins`, `.ffg-ex`, `.sv-og-rap` : quatre coins arrondis ; cartes des leviers et des deux synthèses : plus de bande en haut ; groupes ouverts : plus de bande à gauche |
| Helpdesk | `helpdesk.css` | tâche nouvelle : son filet et son fond, sans bande intérieure ; pièce jointe : texte vert quand elle est reçue |
| Fil | `fil.css` | visite : plus de bande |
| Formation continue | `formation-continue.css` | ligne choisie : texte à l'accent ; encadré des différences : coins arrondis |
| Paramétrage produits, visibilité, benchmark, coachs | `produit-parametrage.css`, `visibilite.css`, `benchmark.css`, `assistant-coachs.css` | élément choisi et états : couleur du texte |
| Visites | `consultant/public/assets/js/visites.js` | onglets, plan, règles, pop-up de l'objectif : plus de bande ; choix des règles : retrait sans filet |
| Planning des tâches | `consultant/public/task/task.css`, `task.js` | bloc d'un créneau : la couleur de la zone passe d'une bande de 4 px à un point devant son titre |
| Suivi, audit, autocontrôle | `suivi/index.html`, `audit/index.html`, `autocontrole/tablette.css` | rappel de l'objectif : coins arrondis ; sous-question : retrait sans filet ; chiffres clés : filet de 1 px entre deux |
| Caisse, planogramme | `caisse/caisse.css`, `planogramme/plano.css` | chiffres et lignes en alerte : couleur du texte ; notes : plus de bande |
| Production | `panel/public/production/production.css` | tuiles : l'état dans la couleur du chiffre |
| Troop (admin) | `trooper/public/trooper/admin/admin.css` | alertes et infos : plus de bande ; humeur du moment : texte rubis |
| Formation | `formation.css`, `ds.css`, `portail.css`, `catalogue/catalogue.css`, `sop/tablette.css`, `sop/sop.css`, `sop/ref.css`, `assistant-sop.css` | alertes et points critiques : fond teinté, le mot en couleur ; étape critique : filet de la carte en abricot ; chiffres clés : filet de 1 px entre deux ; éléments choisis : couleur du texte |
| Commercial | `commercial/public/commercial/commercial.css` | chiffres clés : filet de 1 px entre deux ; catégorie choisie : sans trait intérieur |
| Marketing du cockpit | `marketing/public/assets/js/metadonnee.js`, `fidelite-app/index.html` | ligne choisie : texte en couleur primaire ; note et erreur : filet tout autour |

Laissés tels quels, et pourquoi :

- **Documents imprimés et PDF** (A4, en mm) : `analyse_produits.php`, `assistant_ia.php`, `doc.php`, `doc_magasin.php`,
  `bundles.php`, `sop.php`, `promos_doc.php`, le dépliant (`formation/catalogue/depliant.html`), les pages A4 du
  catalogue des manuels (`.pg`) et les gabarits du catalogue imprimé (`.mini.tB`).
- **E-mails** : `mkt_brief.php`, `pointages_mail.php`, `ca_mail.php`, `cq_mail.php`, `audits.php`, `documents.php`,
  `rapports.php`, `suivi.php`, `visites_outils.php`, `benchmark.php`, et la citation d'un e-mail reçu (`boite.js`).
- **Repères de graphiques et légendes** : lignes « maintenant », objectifs en pointillés, Gantt, légendes des séries.
- **Le build compilé de la tablette des vendeuses** (`panel/public/tablette/assets/App-*.css`, cartes à bande intérieure
  de 5 px) : sa source n'est pas dans ce dépôt, il faut la corriger là où elle est construite puis redéposer le build.
- **Les vidéos et schémas générés** (`panel/tools/videos/film.js`, `formation/tools/formation/schemas_leviers.js`).
- **Le module Marketing** (dépôt `marketing`, séparé) : à traiter dans ce dépôt-là.
- **Les maquettes d'archive** (`*/docs/maquettes/`, `maquette-screens/`) : elles montrent l'état d'alors.
