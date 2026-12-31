# Le magasin face aux autres : chiffre d'affaires, trafic, panier moyen

**Demande de Sam, 31/12/2026** : « vérifier que dans le nouveau panel, on ait bien la comparaison avec les autres
franchisés, entre franchisés, sur le chiffre d'affaires, le trafic, le panier moyen ; voir ce qu'on sait créer avec
les API existantes ; faire la maquette et valider. »

**Statut : maquette, en attente de validation.** Rien n'est codé.

---

## 1. Ce qui existe déjà (vérifié dans le code, 31/12/2026)

Oui, la comparaison existe — à **cinq** endroits, et les trois mesures demandées y sont toutes les trois.

| Où | Mesures comparées | Période | Source | Ce qu'on voit des autres |
|---|---|---|---|---|
| **Dashboard › Opérationnel**, bandeau « Ta place dans le réseau » (`dashboard.js` `rendBench`) | CA, **Clients**, **Panier moyen** (hors pro), marge brute, résultat net, B2B | le jour | `/exploitation/jour` (le cockpit lit les 4 magasins, ~45 appels, gardé 5 min) | rang, médiane, points gris sur une bande, le 1er et le 2e — **jamais un nom** |
| **Dashboard › Semaine et Mois**, puce « Ma place dans le réseau » (`qbPlus`) | les mêmes | la semaine, le mois | `/exploitation/periode` | idem — **replié par défaut, il faut un clic** |
| **Dashboard au téléphone**, tuile « Réseau · le rang » (`murClassement`) | CA, Clients, Panier moyen | le jour, la semaine | idem | idem |
| **Les chiffres › Rapports › Réseau** (`rapports_tfb.php` `ep_rapports_reseau`) | CA, Tickets, Panier moyen, articles/ticket, clients pro, marge nette, matière, personnel, frais, pertes | **le mois seulement** | `/panel/shops/{s}/insights` de TF Buddy | moyenne, le meilleur, le rang — **jamais un nom** |
| **Les chiffres › Rapports › Efficacité**, graphique d'une colonne | une mesure à la fois | 12 mois | `/panel/shops/{s}/insights`, un appel par mois | la moyenne du réseau, en gris |

À quoi s'ajoute l'**assistant IA** du magasin (outil `classement_reseau` : CA, tickets ou panier sur une période,
anonyme) et **Analyse › Produits** (les ventes du magasin face aux autres, ramenées à sa taille).

### Les trois trous

1. **L'onglet Réseau ne s'ouvre qu'avec le compte TF Buddy du magasin.** `insights` est une route `/panel/…` : le
   compte du cockpit y est refusé. Un franchisé qui ne s'est pas connecté à TF Buddy (téléphone, PIN, code SMS) ne voit
   **rien** — voir `avant-2-reseau-sans-compte-tfb.png`. C'est le seul écran qui porte les trois mesures côte à côte
   avec le rang et l'écart.
2. **Il ne compare qu'au mois.** Pas de jour, pas de semaine, pas d'année, pas de période libre. Le bandeau du
   dashboard, lui, ne fait que le jour, la semaine et le mois — et il est replié dès la semaine.
3. **Pas de « est-ce que je gagne du terrain ? »** : nulle part le chiffre de l'an passé à côté du chiffre du réseau.

Deux détails relevés au passage : le sélecteur de mois de l'onglet Réseau s'affiche en anglais
(« December 2026 », `<input type="month">` natif — visible sur les deux captures « avant ») ; et TF Buddy, en ligne,
ne remplit `network_avg` que pour quatre mesures (CA, tickets, panier, articles par ticket).

---

## 2. Ce que les API savent faire aujourd'hui (mesuré le 31/12/2026)

### a) `GET /shops/{s}/statistics/sales/kpis?date_from=&date_to=` — **la bonne route**

Elle répond **200 pour chaque magasin, sur n'importe quelle période**, en 1 à 2 s même sur une année entière, et
**sans le compte TF Buddy du magasin** (le cockpit la lit avec son propre compte). Elle rend exactement :
`tickets`, `ca`, `products`, `avg_basket`, `products_per_ticket`.

Les quatre magasins, lus aujourd'hui (`donnees.json`) :

| | Corbais | Gosselies | Halle | Sombreffe |
|---|---|---|---|---|
| **Décembre 2026** (1 → 30) · CA | 176 834 € | 78 083 € | 71 816 € | 72 963 € |
| · clients | 9 305 | 4 779 | 5 125 | 5 310 |
| · panier | 19,00 € | 16,34 € | 14,01 € | 13,74 € |
| **Année 2026** (1/01 → 30/12) · CA | 1 841 683 € | 695 916 € | 558 503 € | 658 610 € |
| · clients | 103 262 | 49 166 | 44 701 | 53 917 |
| · panier | 17,84 € | 14,15 € | 12,49 € | 12,22 € |

Et l'an passé se lit de la même façon, en changeant les dates (Halle n'a pas de ventes avant février 2026).

### b) Le cockpit sait déjà le faire, et le fait déjà à moitié

`GET /stores/perf?granularite=mois&annees=2025,2026&pro={shop}` (`shared/src/endpoints.php` `ep_perf`) rend déjà
**le CA, les tickets et le panier de CHAQUE magasin, mois par mois, sur deux ans**, en une lecture gardée — avec le CA
d'un mois clos corrigé au Z. Elle est ouverte au franchisé (`/stores` est dans `ACCES_FRANCHISE`).
**Le dashboard la charge déjà** aux vues Mois et Année… et jette les lignes des autres magasins
(`dashboard.js` : `filter(x => x.storeId === S.shop)`). La comparaison est donc déjà dans le navigateur du franchisé,
non utilisée.

### c) Les pièges à ne pas rater

- **Le panier de `sales/kpis` est « clients pro compris »** (c'est `ca / tickets`). Or Sam a demandé le 21/10/2026 de
  sortir le B2B du panier moyen : deux tickets pro à 1 110 € faisaient un panier de 17,92 € quand le comptoir était à
  9,59 €. Le panier **hors pro** se calcule bien (`/stores/perf?pro={shop}`), mais **pour un seul magasin à la fois** et
  en relisant les tickets jour par jour : le faire pour les quatre coûte cher. → **question 1 ci-dessous.**
- **Le CA de `sales/kpis` garde les ventes de caisse annulées** ; le CA du Mois du dashboard, lui, est le Z. L'écart
  reste sous 0,15 % par mois, et `/stores/perf` corrige déjà au Z les mois clos.
- **Moins de 4 magasins sur certaines périodes** : Halle n'a pas d'année 2025. Une case sans ventes doit rester « pas de
  ventes », jamais un zéro qui fausse la moyenne (c'est déjà la règle du graphique d'Efficacité).

---

## 3. La maquette

Elle garde l'onglet **Réseau** là où il est et ne change que son contenu. Les captures sont le **vrai** dashboard
(rail, barre, CSS du design system) ; le tableau du haut porte les **vrais chiffres** lus ce 31/12/2026 pour les
quatre magasins (Gosselies est « mon magasin », comme au banc).

| Fichier | Ce qu'on voit |
|---|---|
| `avant-1-reseau-connecte.png` | l'onglet Réseau d'aujourd'hui, compte TF Buddy connecté (chiffres du banc, FICTIFS, 8 magasins) |
| `avant-2-reseau-sans-compte-tfb.png` | **le même onglet sans ce compte : vide** |
| `apres-1-reseau-mois.png` | la proposition, décembre 2026, vrais chiffres |
| `apres-2-reseau-annee.png` | la même, année 2026, vrais chiffres |

### Ce qui change

1. **Un choix de période** (Jour · Semaine · Mois · Année · Période) au lieu du mois seul.
2. **Les trois mesures de Sam en premier**, lues par le cockpit dans `sales/kpis` magasin par magasin : elles
   s'affichent **même si le magasin n'est pas connecté à TF Buddy**.
3. **Une colonne « Ma place »** : la bande anonyme du dashboard, reprise telle quelle (points gris = les autres,
   trait = la moyenne, pastille bordeaux = moi, verte si 1er). Un coup d'œil suffit.
4. **« Il y a un an »** sous mon chiffre, avec l'écart en %.
5. **Les mesures de coût de TF Buddy** (matière, personnel, frais, pertes, marge nette, articles/ticket, clients pro)
   passent dans un second tableau, « Ce que TF Buddy compare en plus », au mois et avec le compte du magasin. Dans les
   captures, **ce second tableau est FICTIF** (chiffres du banc) : il n'est là que pour montrer la mise en page.
   Hors du mois, une ligne le dit et le tableau disparaît.

Les autres magasins **ne sont jamais nommés**, comme partout ailleurs dans le dashboard.

### Ce que ça coûterait à coder

Une route de plus (`GET /dashboard/rapports/reseau/ventes?du=&au=`) qui lit `sales/kpis` des magasins du réseau en
parallèle et rend, par mesure : mon chiffre, la moyenne, le meilleur, mon rang, l'écart, la place de chacun sur la
bande (sans nom ni identifiant), plus le même bloc pour la période d'un an plus tôt. Soit 8 appels à TF Buddy
(4 magasins × 2 périodes), ~2 s, à garder quelques minutes. Côté écran, `pageReseau` de `rapports.js` et le sélecteur
de période ; aucun changement de base, aucune écriture.

---

## 4. Trois questions avant de coder

1. **Le panier moyen : pro compris ou hors pro ?** La maquette dit « clients pro compris » sous le chiffre, et c'est
   gratuit. Le hors pro est plus juste mais demande de relire les tickets des quatre magasins (lecture longue, à garder
   en cache). Lequel ?
2. **Les autres magasins restent-ils anonymes ?** La demande dit « entre franchisés ». Aujourd'hui, partout, les
   autres sont des points gris sans nom, et la règle du 05/12/2026 veut qu'un magasin ne voie pas le réseau. Si Sam
   veut que chaque franchisé voie les noms (« Corbais 19,00 € »), c'est une décision à prendre — l'API, elle, le permet.
3. **La médiane ou la moyenne ?** L'onglet d'aujourd'hui et la maquette disent « moyenne du réseau » (comme TF Buddy) ;
   le bandeau du dashboard dit « médiane ». À quatre magasins, un très gros magasin tire la moyenne : Gosselies est
   2e sur 4 au CA mais 22 % sous la moyenne. Garder les deux mots dans deux écrans est un piège.

---

## Refaire les captures

```bash
php shared/bin/assembler_public.php <site>
php -S 127.0.0.1:8098 -t <site> <site>/router.php &
BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
node panel/docs/maquettes/reseau-ca-trafic-panier/construire.cjs   # maquette.json, depuis donnees.json
node panel/docs/maquettes/reseau-ca-trafic-panier/capturer.cjs     # les 4 PNG
```

`donnees.json` : les vrais `sales/kpis` des quatre magasins, lus le 31/12/2026 (lecture seule).
Au passage, le banc a été corrigé : `/panel/shops/3/insights` refuse maintenant sans le compte du magasin, comme en
vrai (`clients-panel/banc/rapports_sim.php`) — c'est ce qui rend `avant-2` possible.

**Note** : le serveur de production ne répond plus depuis le 19/12/2026 ; toutes les captures sont faites en local sur
le site assemblé, et rien n'a pu être vérifié en ligne.
