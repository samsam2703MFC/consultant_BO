# Marketing › Boutique en ligne — module 9 du transfert de TF Buddy

**Statut : codé** (03/12/2026, « fais tout » : les réponses recommandées, sans attente ; les captures du code tiennent
lieu de maquette).

Repris du panel TF Buddy (dépôt ThaiZu/tfb-panel) : « Boutique en ligne — horaires et disponibilité »
(`views/webshop-settings/index.twig`, `public/assets/js/webshop-settings.js`, `Webshop\SettingsRepository`), « Paiements
Stripe » (`webshop-payments`, `Webshop\PaymentsService`) et « Demandes de zone de livraison »
(`webshop-delivery-interests`). Serveur : `panel/src/boutique_tfb.php` ; écran : `panel/public/dashboard/boutique.js` +
`.css`, branché dans `dashboard.js` (vue `boutique`, rail Marketing, `?bo=` pour l'onglet).

| Onglet | Repris de TF Buddy | Ce qu'on y fait |
|---|---|---|
| **Réglages** | `PUT /panel/shops/{s}/webshop-settings` (par `scope`) | le retrait sur place et la livraison (jours, horaires, heure limite du jour, délai, commandes par créneau, durée, créneaux, « Créer selon les horaires »), le fuseau horaire, les exceptions par date |
| | `webshop-pickup-cutoffs` | les restrictions de retrait par produit, catégorie ou groupe : ajouter, modifier, supprimer (après « Supprimer ? Oui ») |
| | `webshop-weekday-discounts` | la réduction et le panier minimum des sept jours |
| | `webshop-mail-settings` | la boîte e-mail du magasin (SMTP) et l'e-mail de test |
| **Paiements** | `webshop-stripe/{status, refresh, onboarding}` | le compte Stripe (vendeur, environnement, statut, encaissement, virements, ce qu'il manque), « Actualiser le statut », « Connecter Stripe » / « Poursuivre la configuration » après la confirmation du vendeur |
| **Demandes de livraison** | `webshop-delivery-interests` | les demandes de clients hors zone, filtrées par statut et cherchées ; le statut de traitement changé sur la ligne |

## Tranché (03/12/2026, « fais tout »)

1. **Une entrée « Boutique en ligne » au rail, groupe Marketing**, trois onglets. Chaque bloc des réglages s'enregistre
   seul, comme au panel ; les autres blocs gardent ce qui y est saisi.
2. **Tout avec le compte TF Buddy du magasin** : TF Buddy n'ouvre ces routes qu'à lui (le jeton d'un autre magasin répond
   404 `ORDER_NOT_FOUND`) ; sans lui, l'écran demande de le connecter et rien ne part. Le compte du cockpit n'est jamais
   essayé.
3. **Le mot de passe SMTP ne fait que passer** : lu dans son champ au moment d'envoyer, jamais dans l'état de l'écran, ni
   journalisé, ni renvoyé ; la lecture de la boîte ne rend au navigateur que les champs connus (liste blanche). Le banc
   porte un leurre `password` qui le vérifie, et les captures cherchent le mot de passe dans la page.
4. **Les règles du panel sont reprises au serveur** avant tout envoi : un mode ouvert demande des jours, des horaires et
   des créneaux ; délai 0–720 h, 1 à 100 000 commandes par créneau, durée 5–1440 min ; créneaux sans chevauchement
   (288 au plus) ; exceptions sans doublon (500 au plus, motif ≤ 200) ; réduction 0–100 %. Le refus de TF Buddy quand un
   créneau sert encore à une restriction (409) est dit en clair, avec le créneau et les produits.
5. **Stripe** : l'adresse de retour est le dashboard lui-même (`/dashboard/?shop=…&vue=boutique&bo=paiements&stripe=retour`,
   l'hôte de la requête contrôlé), et au retour le statut est relu. L'adresse rendue par TF Buddy n'est ouverte que si
   elle est chez Stripe (`connect.stripe.com`, `accounts.stripe.com`, en https) ; le contrôle est fait au serveur et à
   l'écran. Les raisons de TF Buddy (`seller_data_missing`, `stripe_return_url_invalid`…) sont dites en français.
6. **Les demandes de livraison** : TF Buddy répond 503 pour une demande qui n'existe pas (l'OpenAPI le note « CURRENT
   BUG ») ; c'est dit comme « introuvable, relisez la liste ».
7. Rien au téléphone, pas de nombre au rail.

## Captures du code

`capturer-code.cjs` (le vrai dashboard, magasin 3, le module sur le banc `boutique_sim.php`, **sociétés, adresses et
personnes fictives**) : `code-1-reglages` (et `code-1b-reglages-page-entiere`), `code-2-creneaux-prepares`,
`code-3-creneau-utilise` (le refus 409 dit en clair), `code-4-exceptions`, `code-5-restriction-modifier`,
`code-6-reductions-boite`, `code-7-paiements`, `code-8-paiements-confirme`, `code-9-demandes`,
`code-10-demandes-nouvelles`, `code-11-sans-compte`.

## Côté TF Buddy (pour le rapport final)

- L'adresse de retour de Stripe : le panel envoie la sienne (`ROOT/webshop/payments`). Si TF Buddy n'accepte que celle-là
  (`stripe_return_url_invalid`), il faudra qu'il autorise l'adresse du dashboard ; l'écran le dit en clair.
- `PATCH /panel/shops/{s}/webshop-delivery-interests/{id}` : 503 au lieu de 404 pour une demande inconnue (OpenAPI).
- La réponse de `DELETE …/webshop-pickup-cutoffs/{id}` n'a pas d'enveloppe (`{deleted: true}`) ; la lecture des
  réductions par jour en a deux (`data.data`). Les deux sont prises telles quelles.

Tests : `php panel/bin/tests_boutique.php`.
