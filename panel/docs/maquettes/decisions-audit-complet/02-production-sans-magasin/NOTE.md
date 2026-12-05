# 02 · `/production` ouverte sans magasin

**Codé le 05/12/2026 : le magasin ouvert dans le dashboard** (choix de Sam : « le id shop du dashboard ouvert »), clé
`localStorage cockpit.shop` (et non `pf.shop`, proposé plus bas) : écrite par le dashboard à chaque ouverture
(`panel/public/dashboard/dashboard.js:402`, hors `?embed=`) et par un choix dans `/production` (`choisirShop`,
`panel/public/production/production.js:117`) ; lue au départ (`production.js:41-45`), `?shop=` d'abord, sinon la liste
(`barreMagasins`, `production.js:159`), aucune lecture sans magasin ; un magasin retenu fermé est oublié (`oublierFerme`,
`production.js:781`). Une session de magasin : `garde.js` met son magasin dans l'adresse de `/production/` (ligne 61) et
`production.js` attend `window.ACCES_PRET` (garde.js:44, production.js:791) — plus de 403 ; le sélecteur ne montre que ses
magasins. Un `?shop=` reçu n'est pas retenu (seul un choix l'est). Tests : `panel/bin/tests_production.php` (« /production
ouverte sans magasin »). Captures (`ETAPE=code node capturer.cjs`) : `code.png`, `code-liste.png`, `code-session.png`.

**Décision de Sam.** « oui : le dernier magasin choisi sur le poste, sinon la liste » (part 1, A5).

**Aujourd'hui.** `panel/public/production/production.js:37` : `shop: q.get('shop') || '4'`. Le siège qui ouvre
`/production/` sans `?shop` lit le magasin 4 sans l'avoir choisi (`avant.png` : « Halle »). Le poste ne retient rien
(seul `pf.par`, le signataire, est en mémoire).
Une session de magasin finit bien sur son magasin, par un détour (`session-magasin.png`, relevé sur le vrai code) :
`production.js` écrit `?shop=4` dans l'adresse et lit le plan du magasin 4, refusé en 403 (`accesRefus`,
`shared/src/acces.php`) ; puis `garde.js` voit un magasin hors session et rouvre la page sur le premier de la session.

**Proposé.**
- Un `?shop=` dans l'adresse : lui, comme aujourd'hui.
- Sinon, le dernier magasin choisi sur ce poste (`localStorage`, clé `pf.shop`) : `apres.png`, la page s'ouvre dessus.
- Sinon, la liste : `apres-liste.png`. L'en-tête sans nom de magasin, « Choisir… » dans le sélecteur, et à la place de
  la barre des jours, la même barre (`.pf-jours`) : « Choisissez un magasin », un rectangle par magasin ouvert, à droite
  en gris « Ce poste retiendra votre choix. ». Rien n'est lu tant qu'aucun magasin n'est choisi.
- Le poste retient le magasin à chaque choix (la liste, le sélecteur « Magasin », un `?shop=` reçu).
- Un magasin retenu qui n'est plus dans la liste (fermé) : oublié, la liste.
- Une session de magasin : rien ne change à l'écran, elle garde son magasin ; la lecture refusée d'aujourd'hui disparaît.
- Dans le rail du dashboard (`?embed=1`) : rien ne change, le magasin vient du dashboard ; la mémoire n'y est ni lue
  ni écrite.

**À coder.**
- `panel/public/production/production.js` : `S.shop` (ligne 37) = `?shop`, sinon `pf.shop`, sinon `null` ; `urlMaj()` et
  `charger()` ne partent pas sans magasin ; `entete()` (sous-titre sans magasin, option « Choisir… ») ; une barre des
  magasins à la place de `barreJours()` ; l'écriture de `pf.shop` dans le `change` de `#pf-shop` (ligne 646) et au choix
  dans la liste ; au retour de `/stores` (ligne 747), oublier un magasin retenu qui n'y est plus.
- La session de magasin : `production.js` part avant que `garde.js` connaisse la session. Le plus simple : `garde.js`
  (`shared/public/assets/js/garde.js`) traite `/production/` comme `/dashboard/` (sans `?shop`, l'adresse reçoit le
  premier magasin de la session), et `production.js` attend la session (`window.ACCES`) avant sa première lecture :
  pour un franchisé, ni mémoire ni liste, son magasin.
- Aucune route de TF Buddy lue ou écrite en plus, rien de gardé au cockpit : la mémoire est dans le navigateur.

**Tests.** `panel/bin/tests_production.php` (il lit déjà `production.js`) : plus de `|| '4'` ; la clé `pf.shop` lue et
écrite ; pas de `charger()` sans magasin. Au navigateur, sur le site assemblé (`capturer.cjs`) : le siège sans `?shop`
ni mémoire → la liste et aucune requête `/production/flux/*` ; avec `pf.shop = 3` → `?shop=3` ; une session de magasin
→ son magasin, aucune réponse 403.

**Incertain.**
- `/stores` rend-il tout le réseau à une session de magasin ? La route lui est ouverte (`ACCES_FRANCHISE`) ; je n'ai pas
  vérifié si la liste est réduite à ses magasins. Si la liste sert un jour à un franchisé de plusieurs magasins, elle
  doit se limiter à `window.ACCES.shops`.
- La liste est montrée en rectangles sur une ligne (le composant de la barre des jours). Avec tout le réseau, elle passe
  à la ligne ; une liste verticale est l'autre forme possible.
- Les images : la liste des magasins est celle du banc, réécrite sur `/stores` (la base de test n'en a pas) ; le plan de
  la base de test est vide, le cadre s'arrête au-dessus. `apres.png` est la page ouverte avec `?shop=3`.
