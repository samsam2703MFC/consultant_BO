# 25 · Paramètres de vente : avertir au-delà de 100 € pour un produit composé

**Codé le 05/12/2026 : la variante A (Sam : « 25 A »).**
- `panel/public/dashboard/reglages.js` : le plafond `COMPOSE_PLAFOND = 100` (`:135`) ; `avertir(P)` (`:138`) remplace
  `ordreTailles(P)` : l'ordre des tailles, puis les tailles au-delà de 100 €, en une phrase (la règle de `capturer.cjs`,
  mot pour mot) ; ses deux appels : à l'ouverture, dans `pageVente()` (`:122`), et pendant la frappe, sans redessiner
  (`:409`). Le paragraphe est celui d'avant (`<p class="cai-att rgl-p" data-ordre aria-live="polite">`, `:125`).
- Rien au serveur : `rglPrix()` et `wr_reglages_vente_composes()` (`panel/src/reglages_tfb.php`) ne sont pas touchés ;
  « Enregistrer » reste permis. Rien de nouveau n'est lu, écrit ni gardé.
- Tests : `php panel/bin/tests_reglages.php` (159, dont 12 neufs) : la constante et la fonction sont prises telles
  quelles dans `reglages.js` et jouées par node (100 et 100,00 → rien ; 100,01 ; une, deux, trois tailles ; l'ordre seul,
  mot pour mot ; l'ordre et le plafond en une phrase ; vide et « abc » → rien) ; aucun plafond dans `rglPrix`.
- Au banc (`ETAPE=code` de `capturer.cjs`) : `code.png` et `code-ordre.png` sont identiques à l'octet à `apres-A.png` et
  `apres-A-ordre.png` ; 100 → rien, 100,01 → la phrase pendant la frappe (le même champ, la main et le curseur gardés) ;
  vide, « abc », 100,00 → rien ; 129,90 puis « Enregistrer » → 200, « Enregistré. », la phrase reste ; rouverte, la page
  la montre sans rien saisir (`code-ouverture.png`).
- Un écart avec ce NOTE : le TF Buddy simulé reçoit `"XXL": "129.90"` (la forme de `rglPrix`, deux décimales en texte),
  pas `129.9` ; c'est l'écriture d'avant, inchangée.
- Incertain : les deux points ci-dessous restent vrais (aucun prix réel relu ; le panel TF Buddy n'avertit pas). Une
  saisie avec une espace (« 1 000 ») se lit 1 et n'avertit pas ; le serveur la refuse déjà (422), elle ne s'enregistre pas.

**Décision de Sam.** `| 25 | 9 | A3, plafond du prix d'un produit composé | avertir au-delà de 100 €, sans refuser |`

**Aujourd'hui** (`avant.png`). La roue › Réglages TF Buddy › Paramètres de vente, carte « Produits composés » : trois prix
TTC, L, XL, XXL (`pageVente()`, `panel/public/dashboard/reglages.js:109`). Tout montant positif à deux décimales passe
(`rglPrix()`, `panel/src/reglages_tfb.php:97`), 1 000 000 € compris ; 129,90 € s'enregistre sans un mot. Le seul
avertissement est celui de l'ordre des tailles (`ordreTailles()`, `reglages.js:134`) : une phrase ocre sous les trois
champs (`<p class="cai-att rgl-p" data-ordre aria-live="polite">`), écrite pendant la frappe sans redessiner, qui
n'empêche pas « Enregistrer » : « L coûte plus que XL : vérifiez les prix avant d'enregistrer. »

**Proposé.** Au-delà de 100 € (100,00 € ne dit rien, 100,01 € avertit), le même avertissement, non bloquant. Deux formes :

| | Ce qui s'écrit | Avec l'ordre des tailles en plus |
|---|---|---|
| **A, recommandé** (`apres-A.png`) | dans la phrase existante : « XXL dépasse 100 € : vérifiez le prix avant d'enregistrer. » | une seule phrase : « L coûte plus que XL, XXL dépasse 100 € : vérifiez les prix avant d'enregistrer. » |
| **B** (`apres-B.png`) | sous le champ : « Plus de 100 € » | deux endroits : le mot sous le champ, la phrase de l'ordre dessous |

A est la forme demandée (celle de l'ordre des tailles) : un seul endroit, la taille nommée, une seule annonce au lecteur
d'écran, la carte ne bouge pas d'un champ à l'autre. B est plus près du champ, mais ajoute un second endroit et une
ligne dans la rangée. Les autres phrases de A : « XL et XXL dépassent 100 € : vérifiez les prix avant d'enregistrer. » ;
« L, XL et XXL dépassent 100 € : … ». La phrase s'affiche aussi à l'ouverture si un prix déjà enregistré dépasse 100 €.

**À coder** (A).
- `panel/public/dashboard/reglages.js` : `ordreTailles(P)` devient la règle `avertir(P)` de `capturer.cjs` (l'ordre,
  puis les tailles au-delà de 100 €, une phrase) ; ses deux appels suivent (`pageVente()` et l'écoute de la saisie,
  `reglages.js:402`). Le plafond est une constante (100).
- Rien au serveur : `wr_reglages_vente_composes()` (`reglages_tfb.php:392`) n'a pas à refuser. L'écriture reste
  `PUT /shops/{s}/combined-product-settings` avec le compte du magasin (`btqBonMagasin`), inchangée.
- Rien de nouveau n'est lu, écrit ni gardé.

**Tests.**
- `php panel/bin/tests_reglages.php` : la ligne « A3 » suit le nouveau nom ; ajouter « XXL dépasse 100 € ».
- Au banc (`/banc/reglages-raz`, `?vue=reglages&rg=vente`) : 100 → rien ; 100,01 → la phrase, pendant la frappe, sans
  redessiner (le champ garde le curseur) ; 129,90 puis « Enregistrer » → 200, « Enregistré. », le TF Buddy simulé
  reçoit `"XXL": 129.9` ; un champ vide ou « abc » ne déclenche pas la phrase.

**Incertain.**
- 100 € vaut pour les trois tailles ; aucun prix réel n'a été relu (aucun appel réel d'ici) pour vérifier qu'aucun
  magasin n'a déjà un composé au-delà.
- Le panel TF Buddy n'a pas ce garde-fou : un prix saisi au panel n'avertit qu'à l'ouverture de cette page.
