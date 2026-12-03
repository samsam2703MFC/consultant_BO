# Les QR codes du magasin, dans le Marketing du dashboard

**Statut : validée et codée le 03/12/2026, variante A**, la légende en français seulement, sans choix du magasin pour
le siège. Les captures `code-*.png` montrent le code ; les autres sont la maquette.

Le 03/12/2026, Sam : « rajouter dans le marketing du dashboard franchisé des codes QR : webshop, Maps, note Google ;
exporter en PNG. Fais une maquette, ensuite on décide. » Pendant la maquette : « mets les 2 options » (les deux formats du
PNG, avec légende et QR seul, sur chaque carte).

## Tranché le 03/12/2026

« A : une entrée « QR codes » au bout du groupe Marketing, avec sa page de trois cartes. une langue, le siège ne prend pas »

1. **A** : une entrée « QR codes » au bout du groupe Marketing du rail (après Bon de commande), sa page de trois cartes.
2. **Une langue** : la légende des PNG est en français, pour tous les magasins (Halle compris).
3. **Le siège ne choisit pas le magasin** : la page montre le magasin ouvert dans le dashboard, comme les autres pages.

## Ce que fait la page

Trois cartes alignées — **Webshop**, **Google Maps**, **Avis Google** — avec, sur chacune : le QR, son lien (cliquable),
« PNG avec légende », « PNG QR seul » et « Copier le lien ».

| QR | Le lien | D'où il vient |
|---|---|---|
| Webshop | `https://webshop.atelierby.be/?shop={id}` | l'adresse du webshop du réseau (ci-dessous) et le magasin |
| Google Maps | `https://maps.google.com/?cid={cid}` | la fiche Google du magasin, raccordée au Marketing, telle que la rend la réputation (`ep_reputation` : `url`, sans son paramètre de suivi `g_mp`) ; sans `cid`, la recherche par `placeId` |
| Avis Google | `https://search.google.com/local/writereview?placeid={placeId}` | la même fiche : le lien ouvre directement « Laisser un avis » |

Les deux formats du PNG, dessinés dans le navigateur (rien ne part au serveur) :

- **Avec légende** (1200 × 1500, portrait) : le logo, le QR, ce qu'il fait (« Commandez en ligne », « Venez nous voir »,
  « Laissez-nous un avis »), un trait Ruby, le nom du magasin (« L'Atelier by … »), en Gotham. `qr-avis-gosselies.png`.
- **QR seul** (1024 × 1024, fond blanc, une marge de quatre modules) : pour le poser dans un autre visuel.
  `qr-avis-gosselies-seul.png`.

Sans fiche Google raccordée, les cartes Maps et Avis le disent à la place du QR ; le webshop reste.

## Le code

- `panel/src/qr_magasin.php` : `GET /dashboard/marketing/qr-codes?shop=` (routée par `dmRoute`, `dashboard_marketing.php`) →
  `{magasin, webshop: {url}, google: {maps, avis, note, nbAvis} | null, raison}`. Sous `/dashboard` : ouverte aux sessions
  de magasin, le magasin de la requête vérifié par l'accès. `/marketing/avis` ne l'est pas : la route lit la réputation
  côté serveur (`ep_reputation`), sans lecture directe des tables du Marketing. Rien n'est gardé.
- **L'adresse du webshop** se règle comme celle de TF Buddy (`panel_api.php`) : la clé `webshop_url` d'erp_cles, puis
  `webshopUrl` de `config/config.php`, puis la variable `WEBSHOP_URL`, à défaut `https://webshop.atelierby.be`. Le magasin
  s'ajoute en `?shop={id}` (`&shop=` si l'adresse a déjà un `?`), ou remplace `{shop}` si l'adresse réglée le contient.
- `panel/public/dashboard/qrcodes.js` + `.css` : `window.DashQr.racine(shop, {apiBase})`, l'élément gardé d'un rendu à
  l'autre ; `relire()` pour « ↻ Relire ». Le générateur de QR est celui du cockpit (`assets/vendor/qrcode`, niveau M),
  chargé à la demande.
- `panel/public/dashboard/dashboard.js` : la vue `qr` (adresse `?vue=qr`, sans date), l'entrée du rail et son icône, la
  rangée d'onglets sans rail. Pas au téléphone, comme le reste du Marketing.
- Tests : `php panel/bin/tests_qr_codes.php` (l'adresse du webshop réglée ou non, les liens tirés de la fiche, la route :
  raccordé, sans fiche, absent, réputation indisponible, shop invalide).

## Les captures

Le vrai dashboard (site assemblé servi en local, lectures GET relayées vers la production, aucune écriture), magasin 3
(Gosselies). Le site est servi sur 127.0.0.1:8098.

| Capture | Ce qu'elle montre |
|---|---|
| `0-avant-apres.png` | Maquette : aujourd'hui (Mon marketing) et A, côte à côte |
| `1-avant.png`, `2-apres-A-page.png`, `3-apres-B-bande.png` | Maquette : avant, A (choisie), B (écartée : une bande en tête de Mon marketing) |
| `4-png-exportes.png`, `png-*.png` | Maquette : les six fichiers |
| `code-1-page.png` | **Le code** : l'entrée du rail, la page, ses trois cartes |
| `code-2-lien-copie.png` | « Copier le lien » de l'avis : « Lien copié » |
| `code-3-sans-fiche.png` | Un magasin sans fiche Google : le webshop seul, Maps et l'avis disent pourquoi |
| `code-png-*.png` | Les six PNG téléchargés par les boutons de la page |

`node capturer.cjs` (la maquette) ; `node capturer-code.cjs` (le code) : la route, pas encore en production au moment des
captures, y est servie par le vrai code (`banc_qr.php` → `panel/src/qr_magasin.php`) sur la réputation de la production.
