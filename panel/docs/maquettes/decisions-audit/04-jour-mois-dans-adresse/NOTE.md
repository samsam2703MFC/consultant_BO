# 04 · Rapports : le jour et le mois choisis gardés au rechargement (audit du 04/12/2026, part 1, point 15)

**Fait le 04/12/2026 : `rj` / `rm`** (`panel/public/dashboard/dashboard.js:30-33`, `:45`, `:369-370`, `:8148-8152` ; `rapports.js:443-451`, `:496`, `:511-512`) ; test `panel/bin/tests_rapports.php:430` ; `code.png`, `code-mois.png` (`node capturer.cjs code` : choisi, puis rechargé). Vérifié au banc : hors de Rapports `rj` s'efface, au retour il revient ; `rj` à venir ignoré.

**La question.** Dans Rapports, seul l'onglet est dans l'adresse (`rp`, `panel/public/dashboard/dashboard.js:363`) : un jour ou un mois choisi se perd au rechargement (F5) ou dans un lien envoyé. Faut-il les y écrire ?

**Vérifié au banc** (`planche.png`). Le 28/11 choisi, l'adresse reste `…&rp=jour&date=2026-12-04` ; rechargée, la page revient au 4 décembre. Octobre choisi, rechargée : décembre. Le `date=` de l'adresse est celui du dashboard entier (Ma journée, Opérationnel…), que Rapports ne lit pas : `…&rp=jour&date=2026-12-01` s'ouvre sur aujourd'hui.

**Le panel TF Buddy.** Il la perd aussi : ses champs repartent d'aujourd'hui à chaque chargement (`value="{{ "now"|date(…) }}"`, `views/report/sale/daily.twig:48`, `monthly.twig:48`). Pas de modèle à suivre.

**La proposition.** Deux paramètres à Rapports seul : `rj` (le Jour) et `rm` (le mois du Mois, d'Objectifs, de Réseau, selon l'onglet ouvert), écrits seulement s'ils diffèrent d'aujourd'hui / du mois en cours (un favori pris « aujourd'hui » reste sur aujourd'hui), effacés hors de Rapports. Écarté : réutiliser `date`, partagé par toutes les vues (choisir un jour dans Rapports changerait celui de Ma journée) et toujours écrit (les liens d'aujourd'hui s'ouvriraient soudain sur leur vieux jour).

**Les liens partagés existants ne cassent pas** : ils n'ont ni `rj` ni `rm` et s'ouvrent sur aujourd'hui, avant comme après (`lien-ancien.png`). Une adresse nouvelle ouverte avant la mise en ligne : paramètres ignorés, aujourd'hui. `rj` et `rm` ne sont lus nulle part ailleurs (liste des paramètres du dashboard vérifiée).

**Recommandation : le faire** (rj, rm). Peu de code, rien au serveur, et « regarde le rapport du 28 » s'envoie enfin par un lien.

**Le plan de code** (deux fichiers JS).
- `dashboard.js:40` : `rptJ` / `rptM` lus de `rj` / `rm` (format contrôlé) ; `:8141` (`rptMonter`) : au premier montage sans intention, `{date: rptJ, mois: rptM}` ; un rappel `onChoix` qui pose `S.rptJ` / `S.rptM` puis `urlMaj()` ; `:363` : `rj` / `rm` écrits si la vue est Rapports et qu'ils sont posés, sinon effacés.
- `rapports.js:483` : `st.onChoix = o.onChoix || st.onChoix` ; `:497-498` : refuser une date ou un mois à venir (aujourd'hui de Bruxelles, `AUJ()`), comme le champ ; `:426` (`rendre`) : appeler `onChoix({rj, rm})` quand le choix de l'onglet ouvert change (rien pour Période, Ventes et marge, Efficacité : leurs bornes restent hors de l'adresse).
- Test : `panel/bin/tests_rapports.php`, à la manière de `tests_achats.php:176` (node sur le vrai `rapports.js`, `window` et `fetch` simulés) : `intention {date: '2026-11-28'}` fait lire `/dashboard/rapports/jour?date=2026-11-28` ; une date à venir est ignorée ; `onChoix` reçoit `rj` après un changement de jour, rien pour aujourd'hui. `node --check` des deux fichiers.

**Incertain.** Le bouton « précédent » du navigateur : `urlMaj` remplace l'adresse (`replaceState`), il ne revient donc pas d'un jour à l'autre (comme les autres onglets aujourd'hui).

Captures : banc `127.0.0.1:8761`, données fictives, `deviceScaleFactor: 1`. « Après » : l'écran réel du jour (du mois) choisi, l'adresse proposée posée par `history.replaceState` ; la barre d'adresse est dessinée au-dessus (`capturer.cjs`).
