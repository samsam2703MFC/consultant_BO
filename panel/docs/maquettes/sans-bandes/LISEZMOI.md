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

Pas encore fait, hors du dashboard franchisé : les bandes du cockpit consultant (`shared/public/assets/css/app.css`), du
helpdesk (`helpdesk.css`), du fil (`fil.css`) et de la formation continue (`formation-continue.css`).
