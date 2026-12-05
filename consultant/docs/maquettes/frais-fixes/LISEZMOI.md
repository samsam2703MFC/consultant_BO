# Frais fixes : vérifier et corriger les frais de chaque magasin (maquette, 05/12/2026)

Demande de Sam : « dans le dashboard consultant je dois avoir un poste où je vérifie (et corrige) les frais fixes de chaque
magasin ; certains postes sont obligatoires (structure de marque : comptable, loyer, électricité, crédit…), les autres sont
des frais que le franchisé peut utiliser pour baisser sa base taxable mais ne rentrent pas dans les frais (exploitation d'une
franchise type) ; fais-moi un screenshot mockup et ensuite on décide ». **Rien n'est codé, rien n'est décidé.**

| Fichier | Ce que c'est |
|---|---|
| `a-reseau.png` | Vérification › Frais fixes, onglet Réseau : les postes obligatoires en lignes, les magasins en colonnes ; sous chaque montant sa part du CA (verte jusqu'au repère, rouge au-dessus), « non saisi » en rouge ; puis ce qui est hors structure, à classer, saisi au panel, et l'état de la vérification |
| `b-magasin.png` | l'onglet d'un magasin (Halle) : chaque ligne saisie par le franchisé, son classement (un poste obligatoire, hors structure, à classer), le montant retenu (corrigé : l'ancien barré) ; à droite le total par poste obligatoire face au repère |

Il n'y a pas d'« avant » : l'écran n'existe pas dans le cockpit (les frais se voient seulement dans le dashboard du magasin,
Les chiffres › Frais, `panel/src/frais.php`).

**Données** : le CA de novembre 2026 de chaque magasin est réel (`/shops/{id}/statistics/sales/kpis`, TTC, lu le 05/12/2026).
**Les lignes de frais sont des exemples** : `/costs` et `/shops/{id}/costs` rendent 401 depuis la session cloud. Les repères
sont ceux du modèle de charges d'origine du cockpit (`shared/src/installer.php`) ; en ligne, le modèle vient du CRM.

À décider : la liste des postes obligatoires et leurs repères ; où va une correction (cockpit seul, ou ligne du franchisé
dans TF Buddy) ; ce que « hors structure » change dans le P&L ; la place dans le rail ; HT ou TTC.

Refaire les captures : `php -S 127.0.0.1:8099 -t .` à la racine du dépôt, puis `node consultant/docs/maquettes/frais-fixes/capturer.cjs`.
