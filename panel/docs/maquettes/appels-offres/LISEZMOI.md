# L'acheteur : écarts d'inventaire, volumes à commander, prix, appels d'offres (04/12/2026)

Sam : « ce qu'il faudra commander comme volume aux fournisseurs pour arriver à l'objectif de la semaine », « les prix
des matières (non exclusives) dans les environs », « les écarts entre l'inventaire et le niveau théorique », « tout ce
qui concerne les appels d'offres avec envoi d'e-mail sur certains produits (références non exclusives) », puis
« fais toutes les fonctions ensuite push on line ».

## Ce qui change à l'écran

Un seul écran nouveau : l'onglet **Appels d'offres** d'Achats › Matières. Le reste se demande à l'**Assistant › Acheteur**.

| | Avant (`avant.png`) | Après |
|---|---|---|
| Achats › Matières | trois onglets : Matières, Tarifs, Fournisseurs | un quatrième, **Appels d'offres** (`apres-1-onglet.png`) |
| Préparer | — | on tape les matières (« pommes, fraises, beurre ») : un **brouillon** avec les matières **libres** trouvées ; celles de la centrale sont écartées et on le dit (`apres-2-brouillon.png`) |
| Relire | — | quantités par semaine, fournisseurs (ceux du magasin qui ont une adresse, plus ceux qu'on ajoute : un maraîcher des environs), objet, date de réponse, message (`apres-3-relu.png`) |
| Envoyer | — | « Envoyer à 2 fournisseurs » puis « Confirmer l'envoi » (`apres-4-confirmer.png`) : un e-mail **par fournisseur**, depuis la boîte du magasin ; l'état de chaque envoi (`apres-5-envoye.png`) ; la liste (`apres-6-liste.png`) |

Les réponses des fournisseurs arrivent dans **Boîte mail** : il n'y a pas de saisie des prix reçus (pas demandée).

## Ce que l'acheteur sait dire en plus (Assistant)

| Question | Outil | Ce qu'il lit |
|---|---|---|
| « Que dois-je commander pour l'objectif de la semaine ? » | `a_commander` | le stock théorique, les commandes déjà passées, les ventes prévues jusqu'à dimanche **remises à l'échelle de ce qui reste à faire pour l'objectif** (au plus + 50 %), par fournisseur |
| « Quels écarts entre mon inventaire et le théorique ? » | `ecarts_inventaire` | les deux derniers inventaires complets, les ventes × recettes et les pertes entre les deux : ce qui manque, ce qui est en trop, en quantité et au prix d'achat |
| « Le meilleur prix pour la salade ? » | `prix_matiere` | le prix de la matière dans le magasin, les tarifs de ses fournisseurs **libres**, et un repère public (catalogue de bruyerre.be : prix d'article hors TVA, hors remise) |
| « Prépare un appel d'offres pour les tomates » | `appel_offres` | prépare le **brouillon** ; il n'envoie **jamais** : c'est le franchisé, par le bouton |

## Ce qui est fictif dans les captures

Tout Achats vient du **banc** (`clients-panel/banc/` : TF Buddy simulé, magasin, matières, fournisseurs et adresses
inventés, `.example`). La table des appels d'offres et la boîte du magasin y sont simulées (`appels_sim.php`) : aucun
e-mail ne part. Les quantités (12 kg, 4 kg) sont tapées à la main dans la capture : les recettes du banc ne portent pas
de matière, alors qu'en vrai la quantité par semaine est proposée d'après les ventes prévues.

Refaire les captures : l'en-tête de `capturer.cjs`.
