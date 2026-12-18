# Une visite active : une vignette sur le dashboard du magasin

18/12/2026, Sam : « si il y a une visite active mettre une vignette dans leur backoffice (faire une maquette) ».
Maquette seulement : rien du code n'est changé. Le vrai dashboard (site assemblé, fausse API des vidéos, jeudi
19/11/2026 à 15:40), la vignette posée par le script avec les classes existantes (`.db-av`, `.vif`, `.db-vpop`).

| Fichier | Ce qu'il montre |
|---|---|
| `avant.png` | la rangée du haut aujourd'hui (Relire, Valeur du magasin, Demande au bureau, Revue du soir, API) |
| `apres-1-visio.png` | une visio en cours : la vignette en premier, « Visio en cours · depuis 15 h 30 », en bordeaux (`.vif`, comme « Demande au bureau » quand elle attend) |
| `apres-2-visio-ouverte.png` | un clic ouvre la visite : l'heure, le consultant, les sujets, les photos, « Rejoindre la visio » et « Les sujets » |
| `apres-3-sur-place.png` | une visite sur place aujourd'hui : en gris (rien à faire tout de suite), « Le plan d'action » |
| `planche.png` | les quatre côte à côte |

## Ce que je recommande

- **Quand la vignette se montre** : le jour de la visite, dès que l'ordre du jour est parti, jusqu'à la fin de la
  visite. Une Inopinée ne se montre qu'une fois commencée. Le reste du temps : rien (la prochaine visite reste dans le
  fil du Plan d'action).
- **Son état** : grise « Visite aujourd'hui · sur place à 17 h » ou « Visio aujourd'hui · à 15 h 30 » ; bordeaux
  « Visio en cours » de 15 minutes avant le début jusqu'à la fin. Ni badge, ni bande : la couleur du texte et le
  cadre de `.vif`, comme les autres vignettes.
- **Le clic** : une fenêtre (celle de « Valeur du magasin »). En visio : « Rejoindre la visio » (le lien de la visio,
  déjà montré au franchisé dans le fil) et « Les sujets » (la page du lien du franchisé, `/reunion/?j=`). Le jeton n'est
  pas rendu par un GET : « Les sujets » le demande par un POST du magasin, pour son seul participant. Sur place :
  « Le plan d'action » (le fil).
- **Où** : sur toutes les pages du dashboard (la rangée du haut est commune), pas au téléphone dans un premier temps.
- **Au serveur** : une lecture de plus, `GET /dashboard/visite-active?shop=` (la visite du jour du magasin : type,
  mode, heure, consultant, nombre de sujets et de photos ; jamais le jeton), relue avec la page.

Régénérer : `node maquette.cjs && node planche.cjs` (dans ce dossier).
