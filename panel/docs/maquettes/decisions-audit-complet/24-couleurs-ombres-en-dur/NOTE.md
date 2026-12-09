# 24 · Les couleurs et les ombres en dur de dashboard.css

**Codé le 05/12/2026 : lot 1** (Produits, Concurrence, Fidélité, Promotions, Frais, Primes, Temps morts) : 37 valeurs de
`dashboard.css`, lignes 2203 à 3942 — 20 égales à un jeton (dont 17 replis de variable retirés), 13 teintes du §3 à
leur jeton, les deux voiles (`#db-pd`, `#db-pmc .fi-voile`) à `--veil`, `.pm-fixe.ko` aux trois nombres de `--stop`,
l'ombre du segmenté à `--shadow-seg` ; les jetons neufs dans `global.css` et `docs/DESIGN_SYSTEM.md` §3 (avec
`--canal-web`, `--canal-pro`, `--shadow-float`). Preuve (`capturer-lots.cjs 1`, `comparaison-lot1.json`) : 13 écrans,
11 identiques à l'octet ; sous les deux fenêtres seul le voile change (voile remis à l'ancienne valeur : identiques à
l'octet). Laissés exprès, notés dans le garde-fou `panel/bin/tests_couleurs_dashboard.php` (`PERMISES`) : les bleus et
le chiffre des canaux de Promotions (avec `--canal-web`, au lot Opérationnel), `--fd-bingo`, deux gris des points des
primes. **Lot 2** (Assistant IA, commun, Semaine / Mois / Année, Réclamations) : 63 valeurs, lignes 32 à 4221 — 27
égales à un jeton (2 replis retirés), 26 teintes du §3 (dont `#6f1622` → `--accent-hover`, le voile de l'assistant →
`--veil`), 5 b à ΔE ≤ 2 (bordure et ligne trouvée de la recherche du rail → `--line`, `--total-line` ; le gris d'un
pas à venir et le milieu de la jauge d'un message → `--chip`, le rôle de piste, ΔE 1,2 ; l'ombre d'un agent neutre →
`--faint`), le noir des jours du calendrier → l'encre (ΔE ≤ 0,7), deux ombres à `--shadow-seg`, l'étiquette d'un agent
à `--shadow-float`. Preuve (`capturer-lots.cjs 2`, `comparaison-lot2.json`) : 10 écrans ; ne changent que la recherche
du rail (5 / 255 au plus), l'ombre et l'étiquette des agents, le rythme de l'Année (3 à 6 / 255). **Pour Sam,
`planche-lot2.png`** : 10 valeurs à ΔE > 2 laissées en dur (9 b et une transparence presque `--stop`) : `#E39A1F` ×2
→ `--lev-xp` (3,5, un jeton d'identification), `#fdf6e3` ×2 → `--prize-soft` (4,6), `#e8eef8` → `--chart-goal-soft`
(3), `#2a2622` ×2 → `--ink` (4,1), `#111` ×2 → `--ink` (3,5), `rgba(192,24,43,.1)` → `--stop` à 10 % (2,3). Les d de
ces pages (humeurs, abricot du rail, gris de la recherche, couleurs de la caméra) et le noir posé sur une photo restent,
notés dans `PERMISES`.

**Codé le 05/12/2026 : lot 3** (Tâches et contrôles, Production, Revue du soir) : 37 valeurs de `dashboard.css`, 33 lignes
de 351 à 2938 — 7 égales à un jeton (dont le repli de `.rv-tel` retiré ; `#8D1D2C` de la cuisson 6 et du cadre d'une photo
obligatoire → `--accent`), 12 teintes du §3 (5 `--accent-soft`, dont le filtre choisi des Tâches, 6 `--green-soft`, le voile
de la revue `.rv-fond` → `--veil` comme Sam l'a choisi), 15 b à ΔE ≤ 2 (le survol du fil des tâches → `--chip`, 0,2 ; les
filets des lignes d'écart `rgba(34,34,34,.07)` → `--row-line`, 0,4 à 0,7 ; les lignes de section, sous-total et total de
Production → `--chip`, `--paper`, `--chip`, 0,5 à 1,2 ; le noir `#1f1b17` de la revue ×7 → l'encre, 1,5 ; la piste de
l'avancement → `--chip`, 1), 2 noirs en transparence → l'encre (le liseré d'une photo, 1,3 ; le survol de la croix), l'ombre
de la flèche `.cqf-fl` → `--shadow-float` (règle sans doute morte). Preuve (`capturer-lots.cjs 3`, `comparaison-lot3.json`) :
18 écrans (Tâches, Semaine et Mois avec « Tâches et contrôles » ouvert, Production intégrée au cockpit `?embed=1` sur un plan
fictif, la revue du soir à quatre écrans) ; 9 identiques à l'octet, dont les deux écrans des filtres `.tj-f` (rendu inchangé,
décision 27). Changent : le survol du fil (1 / 255), le tiroir des écarts (3 à 5 / 255), les tableaux de Production (6 / 255),
le bouton de la revue (4 / 255) ; sous la revue, le voile (30 / 255 : ΔE 9,4, décidé par Sam) — le voile remis à l'ancienne
valeur, le bilan est identique à l'octet et les trois autres ne diffèrent que de leurs b (4 / 255). **Pour Sam,
`planche-lot3.png`** : 27 valeurs à ΔE > 2 laissées en dur — le rouge de la revue `#C0182B` ×8 → `--stop` (7,6 ; rôle des
tâches pas faites) et ×1 → `--danger` (4,8, le message d'erreur), son filet à 18 % (3,9), `#fbe9eb` → `--stop-soft` (3,5),
`#c9bfb2` → `--faint` (4,1), `#F8E3E5` ×2 → `--stop-soft` (2,8), `#d9d1c6` → `--line` (3,7), le fond de la loupe
`rgba(22,18,14,.94)` → l'encre à 94 % (2,5 à 2,8), `#0d0b09` → `--ink` (4), `#e8eef8` → `--chart-goal-soft` (3),
`#FBE3E6` → `--stop-soft` (3,3), `#f6faf7` → `--table-head` (2,8), `#b9ad9f` → `--faint` (3,1), `#ddd3c6` ×2 → `--line`
(3,8, règles sans doute mortes), et quatre couleurs d'identification des cuissons (`#f1e4d2`, `#fdebd8`, `#5c5247` ×2 :
gardées, recommandé) ; à part, le vert de la revue `#2D7A3E` ×7 (classe d, ΔE 5,1 de `--green`). Trois b à ΔE ≤ 2 ne sont pas
codés, leur jeton n'ayant pas le rôle : `#ead3d7` (`--chart-prev`, 0,6), `#e2eef7` (`--chart-goal-soft`, 0,9), `#e7e3de`
(`--line`, 1,6, identification d'une cuisson). Les d (checklists, cuissons, gravités, vert et orange de la revue, l'ombre du
cadre de la revue, l'ombre du titre sur photo) sont notés dans `PERMISES` avec leur raison. Les survols et la loupe au
téléphone ne sont pas capturés (le téléphone est au lot 5). **Reste** : les réponses de Sam sur les planches des lots 2
et 3 ; les lots 4 (Opérationnel, avec `--canal-web`) et 5 (le téléphone) ; les autres `.fi-voile` ; les règles `.cqf-x`,
`.cqf-d`, `.cqf-c`, `.cqf-fl` qu'aucun script n'écrit, à retirer plutôt.

**Codé le 05/12/2026 : lot 4** (l'Opérationnel, avec le bleu unique des canaux) : 87 valeurs de `dashboard.css` dans les
293 de l'Opérationnel, plus 3 aux Promotions et 4 dans `dashboard.js` — 17 égales à un jeton (`#7A5C2E` ×8 → `--canal-pro`,
le rouge d'une heure choisie de l'équipe → `--accent`, les trois couleurs du ruban des canaux `.op-rb` → `--prize`,
`--accent`, `--canal-web`, 5 replis retirés), 23 teintes du §3 (9 `--accent-soft`, 13 `--green-soft`, 1 `--pill-line`),
35 b à ΔE ≤ 2 (les fonds clairs `#fdf8f0`, `#f6f1ea`, `#faf6f0`, `#f4f1ec`… → `--total-line`, `#faf7f3` → `--paper` ; le
noir `#1d1d1b` ×10 → `--ink`, 1,7 ; les pistes `#ebe5dc`, `#eee6da`, `#efe9e0`, `#efe8dc` → `--chip`, 0,4 à 1,4 ; les
filets `#eee6db`, `#ece6de`, `#e6ded3` → `--line` ; le fond d'une
baisse d'un canal → `--stop` à 10 %, 0,5 posé sur blanc), 2 noirs en transparence → l'encre, les quatre voiles des feuilles
(fiche produit, invendus, fiche de stock, B2B / commandes / équipe) → `--veil` : tous les `.fi-voile` de la feuille y sont,
l'ombre du sélecteur des courbes → `--shadow-seg`. **Le bleu des canaux** (décidé par Sam) : le webshop et le click &
collect `#1F5F8B` → `--canal-web` (ΔE 6,1, il se voit) dans la carte des canaux, les piles, la barre des commandes, les
Promotions (barres, étiquette) et les quatre bleus écrits dans `dashboard.js` (légende des piles, tuile du mois, barre des
commandes, graphique des Promotions). Preuve (`capturer-lots.cjs 4`, `comparaison-lot4.json`, `dashboard.js` servi lui
aussi depuis l'avant ; avant = a57cf6990, la suite des lots 2 et 3) : 18 écrans ; le duel (et ses courbes clients, panier, combinés) identique à l'octet (`.op-ds` couvre
la plupart des anciennes règles au bureau) ; la vitrine, l'équipe, le stock ne changent que de 4 à 7 / 255 ; sous une
feuille le voile (11 / 255) — le voile remis, l'équipe et les invendus sont identiques à l'octet, la fiche produit à
2 / 255, la fiche de stock à 7 / 255, les commandes à 29 / 255 (le bleu) ; les canaux du Mois, de la Semaine, les
Promotions, 29 à 30 / 255 (le bleu) ; le téléphone, 7 / 255 (les pistes). **Pour Sam, `planche-lot4a.png` à
`planche-lot4d.png`** (les écrans avant / après, les b codés agrandis, le bleu des canaux, puis les laissés) : 30 valeurs à
ΔE > 2 laissées en dur, 52 endroits — `#FBECD8` ×5 → `--prize-soft` (2,3), `#F8E0E3` ×5 → `--stop-soft` (3,3), `#8C1020` ×4
→ `--chart-real` comme `.op-ds` (11 ; `--stop` 8,5 pour une part pro trop haute), `#222` ×4 → `--ink` (3,4), `#A61E1E` ×3 →
`--stop` (2,8), `#2A78D6` ×3 → `--chart-goal` (7,2 ; le plus proche, `--mc-fb`, est Facebook), `#9B1324` ×2 et `#9F1424`
→ `--stop` (6,9 et 6,2), `#F8E3E5` ×2, `#FBE3E5`, `#FBE3E6` → `--stop-soft` (2,8 à 3,3), `#FFF2E3` ×2 → `--chip` (4,2),
`#B8742A` ×2 → `--prize` (4,1), `#EADFCE` → `--line` (3,8), `#E9C4C9` → `--chart-prev` (5), et 16 autres d'un endroit
chacun (plusieurs couverts au bureau par `.op-ds` ou dans des règles sans doute mortes) ; 9 se voient au banc et ont leur
« aujourd'hui / proposé ». À part, 7 bleus qui ne disent pas le webshop (23 endroits) : `#1F5F8B` ×10 (le pro en bleu → le
brun `--canal-pro` ; une commande en cours, la facture, la dégustation → `--chart-goal`, 6,1), la livraison `#0F3B5C` ×5
(gardée : au bleu du click & collect, les deux canaux ne se distingueraient plus), `#2F5D8A` ×3 (la fin de J−7 au
téléphone, sans jeton : J−7 n'est pas un objectif), `#1F4E8C` ×2 (12,3), `#1F3F5E`, les hachures `#9FBBD6` / `#C6D8E8` (sans jeton proche).
Huit b à ΔE ≤ 2 ne sont pas codés, le jeton n'ayant pas le rôle : le bleu de J−7 et du long life `#2F6EA5` ×12
(≈ `--chart-goal`, 1,9 ; J−7, comparaison, pas un objectif — d'abord codé, remis le 05/12/2026), les pâles des étiquettes de canal et d'invendu (`#E7F0F7`,
`#E6EEF5`, `#DDE7EF`, `#E2EEF7`, `#E2ECF5` ≈ `--chart-goal-soft`, réservé aux graphiques), `#F0E9DF` (≈ `--chip`, pour un
filet), `#E6DED3` (≈ `--line`, pour un fond). Les d (l'or de l'objectif atteint et du record, les roses, verts et oranges
d'état sans jeton, les violets et bruns de l'équipe, les bruns du B2B, les gris sans jeton) sont notés dans `PERMISES`
avec leur raison ; l'Opérationnel est dans le garde-fou. **Reste** (remplace celui du lot 3 ; les lots 2 et 3
ont leur suite plus bas) : la réponse de Sam sur la planche du lot 4 ; le lot 5 (le téléphone) ; les règles qu'aucun script
n'écrit (la frise des postes `.db-fz .hs`, la frise `.op-fl` retirée le 19/11/2026), à retirer plutôt.
`releve.json` reste l'état de l'étude (avant les lots).

**Codé le 05/12/2026 : suite des lots 2 et 3, sur l'accord de Sam** (« ok, make it like that », devant `planche-lot2.png`
et `planche-lot3.png`) : 25 des 37 valeurs à ΔE > 2 au jeton, 12 gardées, deux retirées avec leurs règles mortes.
- **Lot 2** : 4 codées sur 10 — `#fdf6e3` ×2 (valeur du magasin ouverte, tuile « or ») → `--prize-soft` (4,6) ;
  `#e8eef8` (priorité « info ») → `--chart-goal-soft` (3) ; `.lv-c.m` `rgba(192,24,43,.1)` → `rgba(163,32,20,.1)`, `--stop`
  à 10 % (2,3). Gardées, dans `PERMISES` : l'orange `#E39A1F` ×2 (jauge du budget IA, ombre de l'agent « pas content ») ;
  `#2a2622` ×2, le fond posé sous une photo et sous une vignette des Réclamations (les noirs de la photo) ; `#111` ×2, le
  texte des boutons sur l'image de la caméra. Le compte de la consigne (« les trois autres ») ne tombe pas juste avec
  « garder les noirs de la photo et ceux de l'appareil » : les quatre noirs sont l'un ou l'autre, ils sont tous gardés.
- **Lot 3** : 21 codées — le rouge de la revue `#C0182B` ×8 → `--stop` (7,6), ×1 (le texte de `.rv-err`) → `--danger`
  (4,8) ; son filet `rgba(192,24,43,.18)` → `rgba(163,32,20,.18)` (3,9) ; `#fbe9eb`, `#F8E3E5` ×2, `#FBE3E6` →
  `--stop-soft` ; `#c9bfb2`, `#b9ad9f` → `--faint` ; `#d9d1c6` → `--line` ; la loupe `rgba(22,18,14,.94)` →
  `rgba(28,26,23,.94)` (l'encre à 94 %, 2,8) ; `#0d0b09` → `--ink` ; `#e8eef8` → `--chart-goal-soft` ; `#f6faf7` →
  `--table-head`. Gardées (classe d, `PERMISES`) : les cuissons `#f1e4d2`, `#fdebd8`, `#5c5247` ×2, le vert `#2D7A3E` ×7.
  Le point rouge `.mb-ic.rv-ic.pt:after` (`#C0182B`) est du téléphone (lot 5) : pas touché.
- **Retirées** : 14 règles sur 7 lignes, `.cqf-x` (et `:before`, `:first-child`, `:last-child`), `.cqf-d` (et ses
  `.e-ok/.e-wa/.e-ko`), `.cqf-c`, `.cqf-fl` (et `.cqf-sl.deb .cqf-fl`, `.g`, `.d`, `:disabled`), avec les deux `#ddd3c6`.
  Preuve : `git grep` sur tout le dépôt (JS, PHP, HTML, maquettes comprises, hors `*.sql`) — hors de `dashboard.css` et
  des notes de cette décision, aucun texte n'écrit `cqf-x`, `cqf-d`, `cqf-c`, `cqf-fl`, ni un `cqf-` suivi d'une variable ;
  les seuls `cqf-*` écrits sont `cqf-b`, `cqf-code`, `cqf-hh`, `cqf-s`, `cqf-sp` (le carrousel `.cqk-c`). La frise les
  écrivait jusqu'au commit 0b267999f (08/11/2026, le carrousel des checklists). Le garde-fou vérifie qu'elles ne
  reviennent pas. `.cqf`, `.cqf-r`, `.cqf-h`, `.cqf-sl`, `.cqf-p` sont du même bloc, pas demandées : laissées.
- **Preuve** (`capturer-lots.cjs suite`, avant = 337c44549) : `comparaison-lot2b.json` — les 10 écrans du lot 2 identiques à
  l'octet (aucune des 4 valeurs n'est à un écran du banc) ; `comparaison-lot3b.json` — 12 écrans sur 18 identiques à
  l'octet (dont les quatre de Tâches, `semaine-nc`, `mois-nc` : les règles retirées ne touchaient rien) ; changent la loupe
  (9 / 255 au plus, tout le voile), le plan de Production (les barres, 18 / 255), le suivi (« Recuire », 18 / 255), trois
  écrans de la revue (les rouges, 29 / 255). Aucune erreur de page. `planche-lots2-3-suite-a.png` et `-b.png` (3 876 et
  4 692 px) : les 14 zones agrandies, avant / après ; les valeurs qu'aucun écran du banc ne montre y sont posées à la main
  sur un élément du banc (classe ou élément glissé, dit dans le titre). Non capturée : `.db-cql.mob` (le téléphone).
- **Reste** : le lot 4 est codé plus haut (avec `--canal-web` et tous les `.fi-voile`) ; reste le lot 5 (le téléphone).

**Codé le 09/12/2026 : la fin des lots 4 et 5, sur l'accord de Sam (« oui pour tout »)** devant `planche-lot4-suite-a.png` /
`-b.png` et `planche-lot5a.png` / `-b.png`, ses recommandations prises telles quelles. Téléphone, au jeton : le fond de l'onglet
ouvert `#F5E3E5` → `--accent-soft-2`, le bord d'une tuile à surveiller `#F0DCB8` → `--prize-soft`, la barre d'une personne qui a
fini `#DDD5CA` ×2 (journée et légende) → `--chip`, son nom `#6F675E` → `--muted` ; le rendu est celui de la colonne « Proposé » de
`planche-lot5b.png` (le jeton servi à la page). Gardés, dans `PERMISES` : `#F0C9CF`, `#D9D3C9`, `#D9CFC3`. Opérationnel : les
quatre hors des cas de l'accord (`#B8742A`, `#9B1324`, `#9F1424`, `#E9C4C9`) sont gardés, décidé par Sam. La décision 24 est
close pour `dashboard.css` ; restent les règles qu'aucun script n'écrit (`.db-fz .hs`, `.jm-leg`, `.jm-r`, peut-être
`.ma-bars`) et les autres feuilles du dashboard, hors de cette décision.

**Le CA pro du téléphone** (`.mb-r .v.pro`, `#1F5F8B`) passe à `--canal-pro` à la fusion des deux branches (09/12/2026), comme
le pro au bureau : la même décision de Sam (« oui pour tout »).

**Codé le 09/12/2026 : lot 5** (le téléphone : cadre, mur, journée ; Sam, 05/12/2026, « ok vas-y, je te confie », et
09/12/2026, « oui pour tout ») : 13 des 41 valeurs de la page, 13 lignes de `dashboard.css` de 550 à 2835 — 2 égales à un
jeton (l'or d'un chiffre à surveiller du héros → `--prize` ; le rouge des hachures du jour en cours → `--chart-real`, un
graphique du réalisé), 6 teintes du §3 (le rond « Plus » ouvert → `--accent-soft`, le voile du feuillet `.mbp-voile` →
`--veil`, les quatre filets du mur et de la bande des contrôles `rgba(34,34,34,.14)` → `--pill-line`), 3 b à ΔE ≤ 2 (le
milieu de la jauge du rang `#e9e2d8` → `--chip`, 1,2, la piste, comme au lot 2 ; le fond d'une tuile à surveiller
`#fdf9f2` → `--paper`, 1 ; le fond du verdict atteint `#e9f2ec` → `--green-soft`, 1,1 posé sur blanc), le point rouge de
la revue en cours `.mb-ic.rv-ic.pt` `#C0182B` → `--stop` (décidé avec la revue). **L'en-tête** `.mb-hd` : l'ombre portée
`0 8px 10px -12px rgba(34,30,26,.35)` devient le filet de tête collée `0 1px 0 var(--line)` (§7.13). Preuve
(`capturer-lot5.cjs`, `comparaison-lot5.json` ; avant = 9eacdad91 ; « iPhone 13 » de Playwright, son échelle à lui) :
10 écrans (les six onglets, le feuillet « Plus », le rang du réseau ouvert, la revue en cours, l'en-tête sur une page
défilée) ; tous changent en haut (le filet : 27 726 points, 26 / 255 au plus) ; l'ombre remise, l'après égale l'avant à
l'octet pour Opérationnel, Exploitation, Contrôle, Tâches, Primes, le feuillet (le voile n'a pas bougé) et l'en-tête ;
restent la Semaine (les tuiles à surveiller et le verdict, 3 / 255), le rang ouvert (la jauge, 6 / 255), le point de la
revue (29 / 255). 11 des 13 règles changées sont à un écran du banc (pas `.mb-r>div+div` ni `.ma-hero .big b.o` : même
valeur, rendu inchangé par construction). Aucune erreur de page. Un essai a donné 2 points à 1 / 255 sur le point d'un onglet (Opérationnel, ombre
remise), pas le suivant : le lissage d'un rond. **Pour Sam, `planche-lot5a.png` et `planche-lot5b.png`** (l'en-tête, les
écrans avant / après, les b codés agrandis, puis les laissés avec « aujourd'hui / proposé » et la recommandation) : 7 valeurs
à ΔE > 2 laissées en dur, 8 endroits — `#F5E3E5`, le fond de l'onglet ouvert, sur tous les écrans (→ `--accent-soft-2`,
4,1, la sélection, recommandé ; `--stop-soft`, 3,1, est l'arrêt) ; `#F0DCB8`, le bord d'une tuile à surveiller (→
`--prize-soft`, 4,2, recommandé) ; `#DDD5CA` ×2, la barre d'une personne qui a fini (→ `--chip`, 4,1, recommandé, avec son
texte `#6F675E` → `--muted`, 4,6, comme au bureau) ; gardés, recommandé : `#F0C9CF`, le bord d'une tuile à reprendre
(`--chart-prev`, 4,9, réservé aux graphiques), `#D9D3C9` et `#D9CFC3`, deux gris de barres de graphique (`--line`, 3,2 et
4,4, le jeton des filets). Un b à ΔE ≤ 2 n'est pas codé, le jeton n'ayant pas le rôle : la case vide du damier
`rgba(34,34,34,.07)` (≈ `--row-line`, 0,4, un filet pour un fond). Les d (l'orange du feu `#D98A0B` ×5, le point neutre
`rgba(34,34,34,.18)`, les bouts de la jauge du rang, le rose d'une tuile à reprendre, les hachures et le pointillé de la
semaine, les gris et le bleu-gris de la journée) sont notés dans `PERMISES` ; le CA pro en bleu `#1F5F8B` (`.mb-r .v.pro`)
aussi : il suit le pro en bleu du bureau, montré à Sam au lot 4. Le téléphone est dans le garde-fou, avec l'en-tête au
filet. Pas touchées : les règles de l'Opérationnel qui ne servent qu'au téléphone (`.op-piste .val.proj`, la poignée
`#D8D1C7`…), comptées à l'Opérationnel (lot 4). **Reste** : la réponse de Sam sur la planche du lot 5 ; les règles
qu'aucun script n'écrit (la frise des postes `.db-fz .hs`, la légende de la journée `.jm-leg`, `.jm-r`, peut-être
`.ma-bars`), à retirer plutôt ; les 37 autres feuilles du dashboard (346 couleurs, hors de cette décision).

**Codé le 09/12/2026 : suite du lot 4, sur l'accord de Sam (« oui pour tout »)** à la recommandation faite devant
`planche-lot4c.png` et `planche-lot4d.png` : sur les 30 valeurs laissées, 21 au jeton (36 endroits), une retirée avec sa
règle morte, 8 gardées ; des 7 bleus à part, `#1F5F8B` ×10 au jeton, les autres gardés.
- **Au jeton proposé** : les crèmes → `--prize-soft` (`#FBECD8` ×5, `#FDF0D8`, `#F2E6D6`, les hachures `#E9DCC6`), les roses →
  `--stop-soft` (`#F8E0E3` ×5, `#F8E3E5` ×2, `#FBE3E5`, `#FBE3E6`), les gris → `--chip` (`#FFF2E3` ×2), `--table-head`
  (`#F3F7F3`, `#F3F7FB`), `--total-line` (`#FFF6E8`) ; les traits → `--line` (`#EADFCE`, la poignée `#D8D1C7`) ; les textes
  discrets → `--muted` (`#6F675E`), `--faint` (`#BDB3A6`), `--prize-ink` (`#8A5A12`) ; `#222` ×4 → `--ink` ; le liseré d'un
  stock négatif `rgba(192,24,43,.35)` → `rgba(163,32,20,.35)` ; `#A61E1E` ×3 → `--stop` ; l'intensité 3 de la frise des postes
  `#A83B48` → `--chart-real` (pas retirée : `marketing/docs/maquettes/canaux-offres/a.html`, `b.html` et
  `contexte-dashboard.html` écrivent `db-fz` / `hs` / `p3` et chargent `dashboard.css`).
- **Le bleu `#1F5F8B` ×10** : les clients pro → `--canal-pro` ×7 (le bord de la carte B2B, la part et le chiffre du pro, la
  série des jours, la barre, le bord et le chiffre de la tuile pro, le bord de la carte des canaux) ; la commande « en
  cours », l'étiquette « facture », l'invendu « dégustation » → `--chart-goal` ×3. Le pro au téléphone (`.mb-r .v.pro`) et la
  cuisson 3 de Production gardent `#1F5F8B` (le téléphone est au lot 5 ; la cuisson, une identification).
- **Retirée** : `.op-fl .pis b.vi` (la ligne Vitrine de la frise de la journée), avec `#6B4A14` et `#E8CBA0`. Preuve :
  `git grep` sur tout le dépôt (hors `*.sql`) — `op-fl` n'est écrit que par `ligneF` (`panel/public/dashboard/dashboard.js`),
  appelée une seule fois, pour la ligne Équipe (des `b.eq`) ; aucune maquette n'écrit `op-fl`. Le garde-fou vérifie qu'elle
  ne revient pas. Les autres règles de cette frise que rien n'écrit plus (`b.fo`, `b.cmd`, `.lbl`) ne sont pas demandées :
  laissées (`.lbl` au jeton).
- **Gardées**, dans `PERMISES` avec leur raison : l'or de l'objectif atteint `#F3E9C9`, le bleu clair « pas besoin de
  recuire » `#E9EEF6`, les bleus de J−7 (`#2F5D8A` ×3, `#9FBBD6`, `#C6D8E8`, `#1F3F5E`, et `#2F6EA5`), la livraison
  `#0F3B5C`, `#8C1020` ×4 (le jeton proposé est trop loin), `#2A78D6` ×3 (le plus proche est Facebook), `#1F4E8C` (comme à
  Semaine et Tâches). **Hors des cas de l'accord, gardées et à redire à Sam** : `#B8742A` ×2 (le four et la production d'une
  heure), `#9B1324` ×2 et `#9F1424` (les rouges foncés de « sans recuisson », du nombre à manquer, de l'étiquette
  « casse » : leurs fonds sont passés à `--stop-soft`), `#E9C4C9` (un trait des hachures de la projection, avec `#D9A3AB`
  gardé : `--chart-prev`, pas un fond `--stop-soft`).
- **Preuve** (`capturer-lots.cjs suite4`, avant = 9eacdad91) : `comparaison-lot4b.json`, 48 déclarations, les 17 écrans du lot 4 ;
  10 identiques à l'octet (l'Opérationnel et ses trois courbes, la vitrine, la fiche produit, le B2B, les commandes, le stock,
  les Promotions : `.op-ds` couvre au bureau la plupart des règles) ; changent la fiche de stock (« sans recuisson »,
  10 / 255), l'équipe (le bord des heures, la ligne choisie, 10 / 255), les invendus (les étiquettes, 29 / 255), le téléphone
  (« vide », « va manquer », le liseré du stock, 10 / 255), et le bord de la carte des canaux du Mois et de la Semaine
  (bleu → brun du B2B, 93 / 255 : il se voit, c'est voulu). Aucune erreur de page. `planche-lot4-suite-a.png` et `-b.png`
  (6 782 et 6 834 px) : 24 zones agrandies avant / après ; les valeurs qu'aucun écran du banc ne montre (la carte B2B, la
  tuile pro, la short life heure par heure, la promotion du jour, le verdict, J−7, la commande en cours, la frise des postes,
  l'étiquette « production », la poignée d'une feuille à 740 px de large…) y sont glissées ou leur classe posée à la main
  (dit dans le titre ; données fictives). `#BDB3A6` ne change rien à l'écran : `.op-ds` le met déjà à `--faint`.
- **Reste** : la réponse de Sam sur les quatre gardées hors des cas.

**Décision de Sam du 05/12/2026 devant la planche : « ok vas-y, je te confie ».** Les quatre recommandations sont prises :
le voile du design system (`--veil`) ; tous les b au jeton, montrés lot par lot ; un seul bleu des canaux
(`--canal-web: #1B6FA8`) ; les ombres portées : `--shadow-float` pour deux, un filet pour l'en-tête du téléphone, les
autres gardées. Les lots se codent dans l'ordre ci-dessous ; un b dont l'écart se voit (ΔE > 2) est montré à Sam avant
d'être codé.

**Décision de Sam.** `| 24 | 9 | D13, 422 couleurs et 44 ombres en dur de dashboard.css | oui : un lot à part, page par
page, captures avant / après |`. Rien n'est codé : cette note est l'étude, `planche.png` l'avant / après de la première page.

**Aujourd'hui** (`releve.json`, écrit par `node relever.cjs` ; `--verifier` dit s'il est encore à jour).

- **Le recompte.** L'audit comptait par recherche de texte. La même recherche donne aujourd'hui 446 hex hors blanc et
  45 `box-shadow` (435 et 44 au commit de l'audit : le 422 ne se retrouve pas exactement, le fichier a pris 85 lignes
  depuis). Lue règle par règle : **670 couleurs en dur hors blanc** (446 hex, 224 `rgba()` que l'audit ne comptait pas ;
  aucune `hsl()`, aucune nommée), en 290 valeurs, plus 199 blancs. **44 `box-shadow` et 3 `text-shadow`** : le 44 tient.
- **Le classement des 670** (jetons de `shared/public/assets/ds/global.css`, écart en ΔE 2000) :

| Classe | Nombre | Ce que c'est |
|---|---|---|
| **a** égale à un jeton | 66 | dont 26 replis de variable (`var(--muted-2,#5c5852)`) qui ne servent jamais |
| **b** très proche d'un jeton (ΔE ≤ 5) | 169 | 30 à ΔE ≤ 1, 47 de 1 à 2, 92 de 2 à 5 ; pour 52, le jeton le plus proche n'a pas le même rôle |
| **c** un jeton en transparence | 207 | 75 valeurs dérivées du design system (§3) ; 60 autres opacités d'un jeton ; 27 d'un presque jeton ; 27 blancs, 18 noirs |
| **d** sans jeton | 228 | 106 valeurs, 12 reviennent 5 fois ou plus ; 53 sont à moins de ΔE 10 d'un gris ou d'un fond du système |

- **Les ombres.** Sur 47 déclarations, peu sont des ombres : 5 `none`, 7 filets de tête collée (`0 1px 0 var(--line)`,
  la forme du §7.13), 24 liserés ou filets sans flou (des bordures), 4 fois l'ombre du sélecteur segmenté (§7.6). Restent
  **4 ombres portées** (`.ag-s`, `.cqf-fl`, `.rv-tel`, `.mb-hd`) et **3 ombres de texte** sur une photo.
- `dashboard.css` n'est qu'une des 38 feuilles du dashboard : les 37 autres comptent 346 couleurs en dur (equipe 80,
  catalogue 70, boîte 32, offres 27, commandes 23). Hors de cette décision.

**Proposé.**

- **a** → `var(--jeton)`, le repli retiré. Rendu inchangé, prouvé par la capture.
- **b** → le jeton du même rôle, page par page ; chaque lot montre ses b agrandis. `nuancier-b.png` : les huit plus
  fréquents face à leur jeton (jusqu'à ΔE 2 la jointure ne se voit pas ; à 3 et plus elle se voit).
- **c** → un jeton de teinte pour les valeurs que le design system écrit déjà (rendu inchangé) ; les autres opacités d'un
  jeton restent en `rgba()` avec les trois nombres du jeton. Pas de `color-mix` : essayé sur Produits, rendu identique,
  mais une tablette d'avant 2023 perdrait la couleur.
- **d** → laissée (identification : canaux, checklists, humeurs, or de l'objectif atteint), ou ramenée au gris du système
  comme un b, dans le lot de sa page.
- **Jetons neufs** (dans `global.css`, noms dans la veine de `--prize-soft`) :

| Jeton | Valeur | Fois | Pourquoi |
|---|---|---|---|
| `--green-soft` | `rgba(63, 122, 82, 0.12)` | 32 | fond « réussite / mesuré » du §3 |
| `--accent-soft` | `rgba(141, 29, 44, 0.05)` | 31 | fond d'une sélection du §3 |
| `--accent-soft-2` | `rgba(141, 29, 44, 0.08)` | 5 | entrée active du rail |
| `--pill-line` | `rgba(34, 34, 34, 0.14)` | 5 | bordure de pastille au repos |
| `--accent-hover` | `#6f1622` | 4 | survol de l'action principale |
| `--veil` | `rgba(24, 18, 20, 0.42)` | 2 | voile d'une fenêtre |
| `--shadow-seg` | `0 1px 2px rgba(0, 0, 0, 0.08)` | 4 | la seule ombre du §7.6 |
| `--canal-pro` | `#7A5C2E` | 7 | le brun du B2B, identification sans jeton |

- **Ombres** : deux niveaux au plus, `--shadow-seg` et `--shadow-float` (`0 6px 18px rgba(28, 26, 23, 0.12)`, pour
  l'étiquette d'un agent et la flèche du carrousel). L'en-tête du téléphone passe au filet. Le cadre de la revue du soir
  et les textes sur photo gardent la leur.

**Le découpage** (par le préfixe des classes ; `commun` : rail, barre du haut, valeur du magasin). Mon équipe, Caisse,
Factures, Analyse, Clients, Achats et Mon marketing n'ont rien dans `dashboard.css` : ils ont leur feuille.

| Page | Couleurs | a | b | c | d | Ombres |
|---|---|---|---|---|---|---|
| Produits | 23 | 14 | 0 | 9 | 0 | 0 |
| Concurrence | 6 | 3 | 0 | 3 | 0 | 1 |
| Fidélité (Marketing) | 14 | 3 | 0 | 10 | 1 | 3 |
| Promotions | 19 | 0 | 0 | 14 | 5 | 1 |
| Frais (Trésorerie) | 3 | 0 | 0 | 3 | 0 | 1 |
| Primes (Mon équipe) | 3 | 0 | 0 | 3 | 0 | 0 |
| Temps morts | 1 | 0 | 0 | 1 | 0 | 0 |
| Assistant IA | 41 | 22 | 3 | 8 | 8 | 4 (1 portée) |
| commun | 29 | 3 | 3 | 9 | 14 | 3 |
| Semaine, Mois, Année | 38 | 2 | 4 | 21 | 11 | 2 |
| Réclamations (Achats) | 21 | 0 | 4 | 13 | 4 | 2 (2 de texte) |
| Tâches et contrôles | 70 | 5 | 9 | 40 | 16 | 9 (1 portée, 1 de texte) |
| Production | 25 | 1 | 12 | 2 | 10 | 0 |
| Revue du soir | 43 | 1 | 19 | 5 | 18 | 1 (portée) |
| Opérationnel | 293 | 10 | 104 | 57 | 122 | 10 |
| Téléphone (cadre, mur, journée) | 41 | 2 | 11 | 9 | 19 | 5 (1 portée) |

L'ordre, du plus sûr au plus visible :

1. **Les pages sans b** (69 valeurs) : Produits d'abord, puis Concurrence, Fidélité, Promotions, Frais, Primes, Temps
   morts. Avec les jetons neufs dans `global.css`.
2. **Peu de b** (129) : Assistant IA, commun, Semaine / Mois / Année, Réclamations.
3. **Tâches et contrôles, Production, Revue du soir** (138).
4. **Opérationnel** (293), bloc par bloc : vitrine, duel, canaux, fiche produit.
5. **Le téléphone** (41), capturé à sa taille.

**La première page : Vendre › Produits** (`planche.png`, `comparaison.json`). `capturer.cjs` sert à la page
`dashboard.css` réécrit à la volée et `global.css` avec les jetons neufs ; aucun fichier n'est touché.

- 23 couleurs : 17 passent au jeton (14 a, 3 teintes du §3). **0 point différent** sur 3 945 744 (la page) et sur
  3 585 664 (la fenêtre d'une catégorie, un produit déplié) ; fichiers identiques à l'octet.
- 5 autres opacités d'un jeton restent écrites.
- 1 reste à trancher, le voile de la fenêtre : `rgba(34,30,26,.48)`, presque celui du design system
  (`rgba(24,18,20,.42)`). Le changement se voit (228 624 points sur 672 000, 12 / 255 au plus) : montré à part.
- Le détail b, pris sur le même écran dans la recherche du rail : bordure `#e3ddd5` → `--line` (ΔE 0,7), fond `#f6efe9` →
  `--total-line` (ΔE 1,7). 31 739 points changent, de 5 / 255 au plus : à l'œil, rien.

**À coder** (lot 1, après accord).
- `shared/public/assets/ds/global.css` et `docs/DESIGN_SYSTEM.md` §3 : les jetons neufs.
- `panel/public/dashboard/dashboard.css` : les 17 lignes de `comparaison.json` › `reecrites` (2939 à 3009), puis les six
  autres pages du lot.
- Aucune route, aucune donnée, rien à TF Buddy.

**Tests.**
- Le garde-fou : `node relever.cjs --faites "Produits"` sort en erreur s'il reste, dans une page faite, autre chose que
  le blanc, une opacité d'un jeton ou une valeur notée exprès (`PERMISES`). Aujourd'hui 17 de trop ; 0 sur la feuille de
  l'après. À porter en PHP (`panel/bin/tests_couleurs_dashboard.php`, même règle, la liste des pages faites dedans).
- `node capturer.cjs` sur l'arbre modifié : les captures « avant » égalent celles de ce dossier, à l'octet.
- `tests_noms_globaux` et `test_chargement` ne bougent pas.

**Incertain.**
- La page d'une règle vient du préfixe de sa classe. Des blocs servent à plusieurs pages (contrôles en photo, invendus,
  canaux : Opérationnel, Semaine et Mois) ; ils sont comptés là où ils se capturent.
- 32 valeurs sont dans des règles dont aucun script n'écrit la classe (`.pd-quand`, `.pd-sous`, `.db-ndrop`, `.db-fz`,
  `.db-tf`, `.db-an-3`…) : sans doute mortes, à retirer plutôt qu'à mettre au jeton. Indice, pas preuve.
- Des règles d'Opérationnel d'avant le 28/11 sont recouvertes par `.op-ds` : comptées quand même.
- Le seuil ΔE 5 est un choix. Une teinte pâle d'une autre couleur (`#F0F7F2`, vert pâle) est classée d, pas b.
- Les survols ne sont pas capturés ; leur valeur est la même par construction.
- Données : la fausse API du tournage (`panel/tools/videos/mock.js`, « Magasin démo », 19/11/2026), fictive.

**Questions pour Sam.**
1. **Les presque jetons (b)** : tous au jeton, ou seulement ceux qu'on ne voit pas (ΔE ≤ 2, 77 sur 169) ?
   Recommandé : tous, chaque lot montrant les siens agrandis.
2. **Les bleus des canaux** : `#1F5F8B` (20 fois), `#2F6EA5` (12), `#1F4E8C` (8), `#0F3B5C` (6), alors que Commandes et
   Fidélité écrivent le webshop `#1B6FA8`. Recommandé : un seul bleu, un jeton `--canal-web: #1B6FA8`, montré dans le
   lot Opérationnel (ΔE 6,1 : il se verra).
3. **Les 4 ombres portées** : le design system dit « pas d'ombre ». Recommandé : `--shadow-float` pour les deux éléments
   qui flottent, un filet pour l'en-tête du téléphone, les autres gardées.
