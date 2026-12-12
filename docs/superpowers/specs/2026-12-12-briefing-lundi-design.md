# Briefing du lundi — conception

Date : 12/12/2026 · domaine `panel/` (dashboard magasin) · maquette validée : `panel/docs/maquettes/briefing-lundi/`
(`maquette.html`, capture `briefing-lundi-a4.png`).

## Intention

Sam : « rajouter le template du briefing du lundi, dans le dashboard franchisé, avec les métriques de vente, de
production de poubelles et de vente additionnelle », puis, au fil de la maquette : le top 5 des produits les plus margés
par catégorie principale, la structure des ventes (spider), la liste des vendeuses (articles par ticket, CA moyen par
heure…), les gammes en cours et les promotions bundles liées, les avis Google des 7 derniers jours, la note Google, le
trafic clients N-1, la place dans le réseau, le numéro de semaine, l'objectif de la semaine à venir, le résultat en % de
l'objectif de la semaine passée. **Tout doit tenir sur une feuille A4** et **être motivant**.

Le franchisé **présente** ce briefing à son équipe le lundi : à l'écran du magasin ou imprimé et affiché. Ce n'est pas
un tableau d'analyse pour lui seul : c'est un support de réunion d'équipe, qui félicite ce qui va bien et transforme ce
qui va moins bien en défi chiffré.

## Objectifs

- Une page « Briefing du lundi » dans le dashboard magasin, pour UN magasin et UNE semaine close (lundi → dimanche,
  d'office la semaine passée), dans l'ordre et la mise en page de la maquette validée (version légère, voir plus bas).
- Une version imprimable qui tient sur **une** feuille A4 portrait (le même HTML, feuille de style d'impression).
- Ton motivant : bandeau « Bravo l'équipe » qui nomme ce qui a progressé, vendeuse de la semaine, points faibles écrits
  comme un écart à combler (« Encore 0,12 ! », « objectif sous 3 % »), défis de la semaine avec barre de progression.
- Les chiffres sont ceux du Cockpit : aucun nouveau calcul de CA, de marge, d'invendus ou de lignes par ticket ; on
  assemble les fonctions existantes.

## Non-objectifs

- Pas d'envoi par e-mail ni de rapport automatique (le rapport « Votre semaine, par levier » de `consultant/src/rapports.php`
  reste ce qu'il est).
- Pas de PDF serveur (wkhtmltopdf) dans ce lot : l'impression passe par le navigateur.
- Pas de saisie de chiffres par le magasin : seules les réponses aux défis (partie 11) s'écrivent.
- Pas de briefing réseau / siège (un magasin à la fois).
- Rien dans le CRM du recrutement ni dans l'app du countdown.

## Anti-objectifs (ce qui en ferait un échec)

- Plus d'une page A4, ou des chiffres coupés / illisibles à l'impression.
- Un chiffre qui ne correspond pas à celui des autres écrans du Cockpit pour la même semaine.
- Montrer le nom, l'identifiant ou le volume d'un AUTRE magasin (règle de `dashboard_analyse.php`) : la place dans le
  réseau se dit « 2ᵉ / 7 », jamais « derrière Halle ».
- Une page lente qui bloque le dashboard : chaque partie se charge à part et une source muette n'empêche pas le reste.
- Un ton qui accuse une vendeuse : jamais de dernier « classé » en rouge, jamais de mot négatif sur une personne.

## Contraintes

- Règles du dépôt (`CLAUDE.md` racine, `panel/CLAUDE.md`) : module serveur dans `panel/src/`, tables `panel_*` créées au
  premier appel (`CREATE TABLE IF NOT EXISTS` sous garde `static $fait`), noms globaux uniques (préfixe **`brf`**,
  vérifié par `shared/bin/tests_noms_globaux.php`), une ligne dans `panel/src/LISEZMOI.md`, index de l'API régénéré
  (`python3 panel/tools/dashboard-api-index.py`), clés seulement par `shared/src/erp_cles.php`.
- Accès : `/dashboard` est déjà dans `ACCES_FRANCHISE` ; la route **exige** `?shop=` (sans lui, `accesRefus` ne vérifie
  rien) et ne rend que ce magasin.
- **Design system du Cockpit** (`docs/DESIGN_SYSTEM.md`, Sam : « le plus proche possible du design system ») : gabarit A4
  « version A » du §13.4 (logo et type de pièce, filet Ruby 2 px, références entre deux filets avec valeurs en 700,
  encadré à filet gauche Ruby pour le mot de la semaine, tableaux §7.8, pied « Page 1 / 1 ») ; Gotham 400 = Medium,
  700 = Regular, 700 seulement pour les chiffres clés et le type de pièce (§4.3) ; jetons de couleur du §3 ; titres de
  bloc en capitales `--muted` (§7.2) ; graphiques en `--chart-real` / `--chart-prev` / `--chart-goal` ; **règle du
  dashboard magasin : pas de badge ni de pastille pour un état** — couleur du texte et point de 8 px (§7.9) ; icônes SVG
  au trait (§7.12), **aucun emoji** ; ni dégradé, ni ombre, ni fond coloré, ni « → », « ☐ », « ★ » en texte (Gotham ne
  les a pas : étoiles et flèches en SVG). La maquette (`maquette.html`) applique tout cela et fait foi.
- Front sans compilation (vanilla JS), module autonome comme `offres.js`.
- Déploiement du Cockpit : PR vers `claude/new-session-deedox` avec sa ligne dans `shared/deploy.trigger`, puis avance
  rapide de la branche de déploiement (`shared/CLAUDE.md`).

## Approches considérées

1. **Page du dashboard magasin du Cockpit, assemblée côté serveur par une route `/dashboard/briefing`** — retenue (Sam :
  « oui dans le dashboard du Cockpit »). Les données sont déjà là ; un seul calcul, mêmes chiffres que les autres écrans.
2. App du franchisé dans le CRM (countdown) avec une route d'intégration du Cockpit — écartée : l'app sert avant
  l'ouverture, les chiffres auraient traversé deux portails.
3. Le CRM lit TF Buddy lui-même — écartée : recopie des règles de marge / TVA / invendus, risque de deux chiffres.

## La page : trois questions (ordre de la maquette)

Sam, 12/12/2026 : « le vrai but est de voir si on a une augmentation du trafic, si on a des clients contents et si on a de
bonnes vendeuses, qui vendent des produits à grosse marge » ; une bonne vendeuse = **articles par ticket et marge moyenne
de ce qu'elle vend**. Chaque bloc répond à une question, avec la réponse en un mot en tête (« Oui », « Presque », « Pas
encore ») ; ce qui ne sert aucune des trois questions a quitté la page (le trafic jour par jour, la structure des ventes,
le CA par heure, les gammes, le tableau des rangs). Maquette : `maquette.html` (la version complète d'avant :
`maquette-complete.html`, pour mémoire).

- **En-tête** (§13.4) : logo, « BRIEFING DU LUNDI », magasin, semaine et dates, « Place dans le réseau : 2 sur 7 » (rang
  sur l'évolution du CA vs N-1, places gagnées ou perdues sur la semaine d'avant ; aucun nom d'autre magasin).
- **Le mot de la semaine** (encadré) : les bonnes nouvelles des trois questions, la top vendeuse, l'objectif de la semaine
  qui commence. Sans bonne nouvelle : un encouragement neutre.
- **Quatre chiffres** : Objectif S49 en % (et les deux montants) · Objectif S50 en € · CA vs N-1 · poubelles en % du
  chiffre (écart vs semaine d'avant).
- **1. Le trafic augmente-t-il ?** Clients servis de la semaine, écart vs N-1 (% et nombre), courbe des 8 dernières
  semaines face aux mêmes semaines N-1, « N semaines sur 8 au-dessus ». Réponse : Oui si la semaine ET la majorité des
  8 semaines sont au-dessus de N-1 ; Presque si l'une des deux ; sinon Pas encore.
- **2. Nos clients sont-ils contents ?** Note Google, nombre d'avis, avis de la semaine (nombre, moyenne) ; le meilleur
  avis de la semaine et, s'il y en a, le plus bas à 3 étoiles ou moins (« à voir en équipe »). Réponse : Oui si la
  moyenne de la semaine ≥ la cible du réseau (`reputationCible`, 4,5) et aucun avis ≤ 2 ; Presque sinon si ≥ 4 ; sinon
  Pas encore. Pas d'avis dans la semaine : la note seule, sans réponse.
- **3. Nos vendeuses vendent-elles bien, et des produits à grosse marge ?** Par vendeuse (20 tickets au moins pour
  paraître, 100 pour être « Top de la semaine ») :
  articles par ticket (mini-jauge vers l'objectif du magasin) et **marge de ses ventes** (marge brute HT ÷ CA HT de ses
  lignes, mini-jauge face à la marge du magasin), et un mot (Top de la semaine · Objectif atteint · « Belle marge, encore
  0,12 article ! » · « Proposer les produits ci-dessous » · Bienvenue !). Dessous, **les produits à grosse marge à
  proposer** : les 2 plus margés de chaque famille principale. Réponse : Oui si le magasin atteint l'objectif d'articles
  et une marge ≥ celle de la semaine d'avant ; Presque si l'un des deux.
- **Nos défis de la semaine** (3, un par question) : question du réseau, réponse du magasin, barre valeur / défi (clients ·
  moyenne Google de la semaine · articles par ticket).

## Données (sources existantes, à assembler)

| Partie | Source |
|---|---|
| Semaine et 8 semaines, N-1, tickets, CA | `ep_ventes_semaines` / `vsLireMagasin` (`shared/src/ventes_semaines.php`) — CA TTC des Z, tickets du panel, N-1 = semaine décalée de 364 jours |
| Objectif S et S+1 | `resObjectifsJours($shop, $jours)` (`shared/src/resultat.php:178`), somme des 7 jours |
| Lignes par ticket et **marge par vendeuse** | `pvLignesJour` (`shared/src/panel_ventes.php`), somme des jours. **Seul nouveau calcul** : ce relevé lit déjà chaque ticket de chaque vendeuse avec ses produits (`?include=products`) ; il garde en plus, par vendeuse, le CA HT et le coût de recette des lignes (coût de `coutsPanelMagasin`, HT par le taux de TVA de la ligne comme `tvaCaHtLigne`), d'où la marge. `PV_LIGNES_VERSION` augmenté : les jours déjà relevés se recomptent (coût en appels TF Buddy, à étaler) |
| Objectif lignes/ticket | `venteCrossTarget` (`consultant/src/ventes.php`) |
| Noms des vendeuses | `venteEmployes` / `venteEmployesConnus` (prénom seulement à l'écran) |
| Poubelles | `invLignes` / `invBilan` (`consultant/src/invendus.php`) ; vendues = `vsArticles` ou les lignes du panel |
| Top marge par famille (2 par famille) | `ep_stats_ventes` (`panel/src/stats_ventes.php`) : catégories → famille principale (`explode(' · ', groupe)[0]`), `vHt`, `mHt`, `tauxHt` |
| Note Google, avis de la semaine (meilleur et plus bas) | `reputationFiche($shop)` ; `mar_avis WHERE shop_id = ? AND reviewed_at` dans la semaine (le meilleur, puis le nombre et la moyenne) |
| Place dans le réseau | magasins actifs (`shops.active = 1`), `ep_ventes_reseau` : rang sur l'évolution du CA vs N-1, cette semaine et la précédente ; un seul rang |

## Sélecteur de semaine

Les 12 dernières semaines closes (la limite des lignes par ticket par vendeuse) ; d'office la semaine passée.

## Défis de la semaine (seule écriture)

- Les **questions** sont réglées par le siège (réglage `brfQuestions`, `ceo_app_setting`, via `PUT /parametres/{clé}`,
  trois : une par question — le trafic, les clients, les vendeuses), chacune liée à un indicateur pour sa barre (clients
  de la semaine / moyenne Google de la semaine / articles par ticket) et à une cible.
- Les **réponses** du magasin : table `panel_briefing_reponse` (`shop_id`, `semaine` = **lundi de la semaine où le défi
  se joue** (au briefing de la S49, on écrit les défis de la S50), `question`, `texte`, `cible` facultative — vide = la
  cible du réseau —, `par`, `le`), écrites par `POST /dashboard/briefing/defis {shop, semaine, reponses}`.
- Sur la carte : la réponse et la cible de la semaine qui commence ; la barre montre la valeur de l'indicateur **dans la
  semaine briefée** face à la cible ; dessous, la réponse de la semaine briefée et ce qu'elle a donné.
- Les questions se règlent par le `PUT /parametres/brfQuestions` existant (défauts dans le code) : pas d'écran siège
  dans ce lot.

## Serveur

- `panel/src/briefing.php` (`brfRoute`) : `GET /dashboard/briefing?shop=&date=` (date = un jour de la semaine voulue,
  d'office la semaine passée) → un JSON par partie `{entete, mot, chiffres, trafic, clients, vendeuses, aPousser,
  defis}` ; chaque partie porte `indispo` + raison si sa source se tait,
  sans faire tomber les autres. Mis en cache par magasin et semaine (`setting`, règle `ventesGardeValable` : définitif
  quand la semaine est close depuis 7 jours, sinon une heure). `POST /dashboard/briefing/defis`.
- Câblage : `require` dans `shared/public/api/index.php`, `brfRoute` dans `route()`, `api-index.json` régénéré, une
  ligne dans `LISEZMOI.md`, assertions d'accès dans `shared/bin/tests_acces_magasin.php`.

## Écran

- `panel/public/dashboard/briefing.js` + `briefing.css` (module `window.DashBriefing.racine(shop, {apiBase…})`), une
  entrée « Briefing du lundi » dans le rail (groupe « Les chiffres »), sélecteur de semaine (‹ S48 / S50 ›), bouton
  « Imprimer A4 » (`@page{size:A4;margin:0}` + la mise en page en mm de la maquette, le rail masqué) et bouton
  « Présenter » (plein écran, la même page agrandie). Le numéro de semaine est le numéro ISO.

## Décisions prises à la relecture (à vérifier)

Trois questions (Sam) ; bonne vendeuse = articles par ticket et marge (Sam) ; règles des réponses « Oui / Presque / Pas
encore » ci-dessus ; poubelles en % du chiffre (comme le reste du Cockpit) ; lignes par ticket comparées à la semaine
d'avant ; top vendeuse par articles par ticket (100 tickets au moins dans la semaine) ; deux chiffres par vendeuse,
articles par ticket et marge en % (jamais d'euros d'une collègue : règle des primes) ; sélecteur limité à 12 semaines ; défis
rattachés à la semaine où ils se jouent ; pas d'écran siège pour les questions.

## Laissé au constructeur

- Le découpage exact du JSON, les noms des fonctions `brf*`, la durée de cache de chaque source.
- La phrase du bandeau à partir des faits disponibles (ordre de priorité des bonnes nouvelles).
- Ce qui s'affiche quand une partie est indisponible (« — » et la raison au survol), dans la place qu'elle occupe.
- Les seuils des couleurs (vert / or / rouge) quand le Cockpit n'en a pas déjà.
