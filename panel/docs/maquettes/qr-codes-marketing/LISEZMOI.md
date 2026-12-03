# Les QR codes du magasin, dans le Marketing du dashboard

**Statut : maquette, à valider (03/12/2026).** Rien n'est codé.

Le 03/12/2026, Sam : « rajouter dans le marketing du dashboard franchisé des codes QR : webshop, Maps, note Google ;
exporter en PNG. Fais une maquette, ensuite on décide. » Pendant la maquette : « mets les 2 options » (les deux formats du
PNG, QR seul et avec légende, sur chaque carte).

## Ce que la maquette propose

Trois QR codes par magasin, chacun téléchargeable en PNG sous deux formats :

| QR | Le lien | D'où il vient |
|---|---|---|
| Webshop | `https://webshop.atelierby.be/?shop={id}` | le webshop en ligne du magasin |
| Google Maps | `https://maps.google.com/?cid={cid}` | la fiche Google du magasin, raccordée au Marketing (`mar_avis_fiche`, lue par `GET /marketing/avis` : `url`) |
| Avis Google | `https://search.google.com/local/writereview?placeid={placeId}` | la même fiche (`placeId`) : le lien ouvre directement « Laisser un avis » |

Les quatre magasins ont leur fiche raccordée au 03/12/2026 (`/marketing/avis` : `raccordes: 4`). Rien de nouveau n'est
gardé : les liens se recomposent à chaque ouverture. Les QR sont dessinés dans le navigateur par la bibliothèque déjà
servie (`assets/vendor/qrcode`, celle du QR du formulaire bureau, `clients.js › telechargerQr`).

Les deux formats du PNG :

- **Avec légende** (1200 × 1500, portrait) : le logo, le QR, ce qu'il fait (« Commandez en ligne », « Venez nous voir »,
  « Laissez-nous un avis »), un trait Ruby, le nom du magasin. Prêt pour une affichette, un écran, une vitrine.
- **QR seul** (1024 × 1024, fond blanc) : pour le poser dans un autre visuel (Canva, flyer, carte de visite).

## Les captures

Le vrai dashboard (site assemblé servi en local, lectures GET relayées vers la production, aucune écriture), magasin 3
(Gosselies), la maquette posée par-dessus. `node panel/docs/maquettes/qr-codes-marketing/capturer.cjs`, le site servi sur
127.0.0.1:8098. Les pointillés abricot marquent ce qui est nouveau.

| Capture | Ce qu'elle montre |
|---|---|
| `0-avant-apres.png` | Aujourd'hui (Mon marketing) et A, côte à côte |
| `1-avant.png` | Marketing › Mon marketing aujourd'hui |
| `2-apres-A-page.png` | **A** : l'entrée « QR codes » au bout du groupe Marketing, sa page : trois cartes alignées (le QR, le lien, « PNG avec légende », « PNG QR seul », « Copier le lien ») |
| `3-apres-B-bande.png` | **B** : pas d'entrée au rail ; une bande en tête de Mon marketing, trois petits QR, les deux PNG en liens |
| `4-png-exportes.png` | Les six fichiers tels que le franchisé les reçoit (les `png-*.png` à côté) |

## À trancher

1. **L'emplacement** : A (une entrée « QR codes » dans Marketing, sa page) ou B (une bande en tête de Mon marketing).
   Proposition : A — on la trouve d'un coup d'œil, et Mon marketing reste « les campagnes en cours ».
2. **La langue de la légende** : Halle (magasin 4) est en Flandre. Proposition : la légende en français, et en néerlandais
   pour Halle (« Bestel online », « Kom langs », « Laat een review achter ») — ou un choix FR / NL sur la page.
3. **Le siège** : comme pour le lien du formulaire bureau, le siège choisit n'importe quel magasin (une liste au-dessus des
   cartes) ; un franchisé ne voit que le sien. Proposition : oui.

Sans fiche Google raccordée, les cartes Maps et Avis le disent (« la fiche Google n'est pas raccordée ») au lieu d'un QR.
