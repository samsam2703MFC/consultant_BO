# Étiquettes boutique en néerlandais : corrections à envoyer à TF Buddy (21/11/2026)

Les 395 produits finis renommés par la migration 115 de l'ERP ont reçu un alias français simplifié, un nom néerlandais
de Flandre (relevé sur des sites belges néerlandophones) et une proposition d'allergènes. Le tableau complet, avec les
sources et la colonne « À vérifier », est dans `etiquettes_nl_allergenes.xlsx` (394 lignes : les deux soupes aux
courgettes n'en font plus qu'une).

## Ce que le script envoie

`consultant/bin/envoi_etiquettes_nl.php` lit `plan_envoi.json` et écrit dans l'API TF Buddy avec le compte admin du
cockpit (Paramètres › ERP, `ErpApi`). Périmètre validé le 21/11/2026 :

- **81 corrections d'allergènes sur 75 ingrédients** des fiches techniques (`GET /products/technical-sheets`), chacune
  évidente d'après le nom de l'ingrédient : « Oeufs » sans œufs, « Mozzarella base » sans lait, « Saumon fumé tranché »
  sans poisson, « Cookie Caramel & Noix de Pecan » avec un poisson à retirer… Elles s'écrivent sur les **matières**
  (les ingrédients des fiches) : `PATCH /materials/{id}` `{allergens: [ids]}`, qui remplace la liste — le script relit
  l'actuelle et n'y change que ce que le plan ajoute ou retire. Les allergènes de l'API se reconnaissent à leur `code`
  (`eggs`, `milk`, `nuts`…). Sonde du 21/11 : 68 des 75 ingrédients sont des matières du même nom ; les 7 autres
  (crème Chibouste, crème pâtissière, ganache, crème fraîche sucrée, mayonnaise maison, salade de thon maison, sauce
  yaourt) sont des sous-recettes, à corriger à la main.
  Les allergènes proposés d'après les produits similaires en ligne ne sont **pas** envoyés : ils restent une
  proposition à valider avec les fiches techniques.
- **100 traductions FR / NL** des produits sans aucun point à vérifier : `PATCH /products/{id}/aliases` pour les 11
  produits du panel retrouvés sans ambiguïté par les fiches techniques, et `PATCH /materials/{id}/aliases` pour la
  matière qui porte exactement le nom du produit de l'ERP. Les 294 autres attendent une relecture.
  Les noms ne portent plus « ⌀ 22 cm » ni « ⌀ 26 cm » (plan du 21/11/2026, version `2026-11-21b`) : « Tarte au riz »,
  par exemple ; les autres tailles (12, 18, 19, 27, 28 cm) restent.
- **Pas la soupe aux courgettes** : la fusion (1002223 garde ; 2580062 à désactiver ; recette eau, courgettes, sel,
  poivre ; aucun des 14 allergènes) se fait dans l'ERP de production. Le script la rappelle seulement.

## Lancer (sur le serveur, là où le cockpit est installé)

```bash
cd /var/www/consulant_bo
php consultant/bin/envoi_etiquettes_nl.php --rapport=/tmp/etiquettes-essai.json
```

C'est un **essai à blanc** : il lit tout et dit ce qu'il changerait, sans rien écrire. Une fois la sortie relue :

```bash
php consultant/bin/envoi_etiquettes_nl.php --appliquer --rapport=/tmp/etiquettes-envoi.json
```

Options : `--seulement=allergenes` ou `--seulement=traductions` ; `--sans-matieres` (traductions des produits du panel
seulement) ; `--plan=…` pour un autre plan ; `--racine=…` quand le script arrive par l'entrée standard.

Depuis GitHub, sans se connecter au serveur :

- **Envoi** (`.github/workflows/envoi-etiquettes-nl.yml`) : Actions › « Envoi — étiquettes NL à TF Buddy » › Run
  workflow. Champ `confirmer` : `essai` par défaut (essai à blanc) ; taper `ECRIRE` pour écrire. Il lance le script et
  le plan déployés ; le rapport reste sur le serveur, dans `/var/lib/consulant_bo/prive/etiquettes-nl/` (`essai_…` ou
  `envoi_…`). Le job est vert en sortie 0 ou 1, rouge en sortie 2 ; deux envois ne tournent jamais en même temps.
- **Sonde** (`.github/workflows/sonde-etiquettes-nl.yml`) : lecture seule. Un push du script, de la sonde ou du plan
  sur la branche `claude/dreamy-pascal-cd6566` (ou Run workflow) montre la forme des réponses de l'API, puis fait un
  essai à blanc avec le script et le plan de la branche (`--racine=`, `--plan=`).

Garde-fous : un nom introuvable ou présent plusieurs fois n'est jamais deviné (signalé, sauté ; un retrait d'allergène
sur un nom porté par plusieurs matières est sauté) ; un allergène déjà en place n'est pas renvoyé ; chaque
écriture est relue ; si les 14 allergènes de l'API ne sont pas reconnus avec certitude, rien n'est envoyé (sortie 2).
Relancer le script ne réécrit rien de ce qui est déjà en place.

Sortie : 0 tout bon ; 1 au moins un refus, un introuvable, un nom ambigu ou une relecture qui ne montre pas
l'écriture (détail dans le rapport) ; 2 compte admin indisponible, plan illisible ou allergènes non reconnus.

Le contrat des réponses de l'API n'est pas documenté au swagger : il a été relevé par la sonde du 21/11
(`consultant/tools/sonde_etiquettes_nl.php`) — `/allergens` est un objet indexé par id, les listes sont à la racine, une
fiche matière porte `allergens`, les traductions se lisent une langue à la fois
(`GET /…/aliases?lang_code=fr|nl&alias_type=default`, l'anglais sans `lang_code` ; une traduction absente rend
`alias_value` null) — la relecture et le contrôle « déjà en place » lisent le français puis le néerlandais. Les identifiants de l'ERP ne
sont pas ceux des produits de l'API : les traductions passent par le nom exact (27 matières et 9 produits sur 100).

## Gâteaux de Réveillon : « Feesttaart » en néerlandais (17/12/2026)

Demande de Sam : en néerlandais, « Feesttaart » au lieu de « Réveillon ». `plan_feesttaart.json` donne le nom NL des
trois produits (le nom français ne change pas) :

| Produit | FR | NL |
|---|---|---|
| 6700154 | Réveillon – Chocolat & Praliné | Feesttaart – Chocolade & Praliné (avant : « Feesttaart – 6 à 8 personen ») |
| 6700299 | Réveillon – Chocolat | Feesttaart – Chocolade (avant : pas de nom NL) |
| 6700298 | Réveillon – Cheesecake Citron & Fruits de Bois | Feesttaart – Cheesecake Citroen & Bosvruchten (avant : pas de nom NL) |

Envoi : Actions › « Envoi — étiquettes NL à TF Buddy » › Run workflow, `plan` = `plan_feesttaart.json`, `confirmer` =
`essai` puis `ECRIRE`. Avec ce plan, seules ces traductions partent (`--seulement=traductions --sans-matieres`).

## Gluten des bûches et des produits à biscuit (18/12/2026)

Demande de Sam du 18/12/2026 : « rajouter gluten comme allergène dans toutes les bûches et partout où il y a du
biscuit ». `plan_gluten_biscuit.json` ajoute le gluten (et rien d'autre, rien n'est retiré) à 23 matières de la cuisine
centrale qui ne l'avaient pas, relevées le 18/12 par l'API (`/shops/2/recipes/{id}/cost`, allergènes de chaque matière) :

- les 6 bases de bûches (chocolat, praliné, cheesecake ; 16 cm et individuelle), qui n'avaient aucun allergène ;
- les 8 entremets dont la fiche du webshop dit « sur un biscuit » ou « biscuit aux amandes » (Duo Chocolat, Duo
  Framboise & Passion, Bombe Chocolat, Bombe Citron en 120 Ø ; Duo Chocolat, Duo Framboise & Passion, Javanais,
  Misérable en individuel) ;
- les crèmes glacées Spéculoos (200 et 600 ml) et les 7 Melocakes qui ne l'avaient pas (le Melocake Spéculoos l'a déjà).

Les biscuits de la Biscuiterie, les cookies, financiers, sablés et plaques de biscuit l'avaient déjà. Le gluten d'une
matière passe dans les allergènes de chaque produit qui l'utilise (`grouped_allergens` : étiquettes, webshop).

Pas dans le plan : les produits sans recette dans TF Buddy (Spéculoos Saint-Nicolas 100 g, Tarte Sucre & Spéculoos,
les deux Colis Cadeau « Biscuit ») — rien à quoi accrocher l'allergène, il faut d'abord leur recette ; le Rocher Coco
(noix de coco, sans farine) ; les entremets et mignardises dont la fiche ne dit pas biscuit (Opéra, Forêt Noire,
Tiramisu, Bagatelle, Chambord, Petit Louis, Réveillon…), à confirmer par Sam — confirmé le même jour, voir plus bas.

Envoi : Actions › « Envoi — étiquettes NL à TF Buddy » › Run workflow, `plan` = `plan_gluten_biscuit.json`, `confirmer`
= `essai` d'abord, puis `ECRIRE`. Le plan doit être en ligne sur le serveur (mise en ligne du cockpit) avant l'envoi.

Le même jour, Sam : « Oui ajoute-les ». `plan_gluten_entremets.json` ajoute le gluten aux 27 matières de la centrale
des entremets restants (4/6 personnes et individuels : Chambord, Forêt Noire, Framboise & Chocolat, Passion & Chocolat,
Petit Louis, Tiramisu, Bombe Chocolat, Bagatelle, Choco & Noisette, Duo Chocolat & Passion, Opéra), des 10 mignardises
et des 3 entremets Réveillon. Pas le Merveilleux (meringue, crème fouettée, chocolat : pas de biscuit), ni les mousses
et crèmes en pot. Même envoi, `plan` = `plan_gluten_entremets.json`.
