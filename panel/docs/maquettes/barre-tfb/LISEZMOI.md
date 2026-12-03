# La barre du haut : Rechercher et Notifications — module 14 du transfert de TF Buddy

**Statut : codé** (03/12/2026, « fais tout » : les réponses recommandées, sans attente ; les captures du code tiennent
lieu de maquette).

Repris de l'en-tête du panel TF Buddy (dépôt ThaiZu/tfb-panel : la recherche globale et la cloche des notifications,
avec la bannière). Serveur : `panel/src/barre_tfb.php` ; écran : `panel/public/dashboard/barre.js` + `.css`, deux
boutons en haut à droite de la barre du dashboard (pas au téléphone, pas en mode propre).

| Bouton | Ce qu'il fait | Repris de TF Buddy |
|---|---|---|
| Rechercher (raccourci « / ») | Clients, offres, tickets ; onglets Tous · Clients · Offres · Tickets ; ↑ ↓ Entrée | `GET /search?q&types` |
| Notifications (le nombre à lire) | À lire, colorées par priorité ; « Ouvrir … » ; « Marquer lue » ; « Notifications déjà lues › » par pages de 20 | `GET /shops/{s}/notifications?status=published`, `GET /shops/{s}/notifications/read`, `POST /notifications/{id}/read` |

## Tranché (03/12/2026, « fais tout »)

1. **Dans la barre du haut, pas au rail** : on cherche et on lit ses notifications depuis n'importe quelle page.
2. **Un résultat mène à sa page du dashboard**, jamais au panel : un client ouvre sa fiche (Clients, particuliers), une
   offre s'ouvre dans Vendre › Offres, un ticket s'ouvre dans la Caisse › Tickets, au jour du ticket. Liste blanche
   (`barResultatDe`) : type, id, titre, sous-titre, « trouvé par » et la page ; ni l'adresse du panel ni aucun autre
   champ (e-mail…). Un résultat d'un autre magasin (`id_shop`, `shop_id`, `shop`) est écarté ; un type inconnu aussi.
3. **Une notification se lit en texte** (`rglTexteDe`, scripts et styles retirés) : le navigateur ne rend jamais le
   HTML de TF Buddy. Sa page est une page du dashboard tirée d'une clé connue (`action_url` symbolique, chemin du panel
   ou `source_type`), sinon aucune — jamais une adresse externe.
4. **« Marquer lue »** : seulement une notification relue parmi celles à lire du magasin, pour l'employé du jeton
   (`rglEmploye`) ; une autre → 404, rien envoyé. « Ouvrir … » la marque lue puis y va.
5. **Le compte TF Buddy du magasin seul, et le bon** (`btqBonMagasin`) ; rien n'est gardé au cockpit. Le nombre se
   relit toutes les deux minutes environ, page visible et compte ouvert.
6. Couleur du texte pour la priorité (bordeaux urgent, ocre attention, vert réussite), pas de badge.

## Captures du code

`capturer-code.cjs` (le vrai dashboard, magasin 3, le module sur le banc `barre_sim.php`, **personnes et sociétés
fictives**) : `code-1-barre`, `code-2-recherche`, `code-2b-recherche-ticket`, `code-3-ticket-ouvert`, `code-4-client`,
`code-5-notifications`, `code-5b-lues`, `code-6-marquee-lue`, `code-6b-vers-redevances`, `code-7-sans-compte`. Le script
vérifie qu'aucun leurre (autre magasin, type inconnu, script) n'apparaît à l'écran.

## Côté TF Buddy (pour le rapport final)

- `GET /shops/{shopId}/notifications` et `/notifications/read` ne comparent pas l'appelant au magasin du chemin.
- Un `status` entièrement invalide produit une requête SQL invalide ; `/notifications/read` n'a pas de `limit` maximal.
- `POST /notifications/{id}/read` ne fait que `checkAuth` : il prend `id_employee` et `id_shop` du corps sans les
  valider, et répond 204 avec un corps.
- `GET /search` ne fait que `checkAuth` ; sa portée par magasin n'a pas pu être vérifiée (l'API répond 401 sans compte,
  la forme de la réponse est tirée du panel).
- Le panel insère `n.message` par `innerHTML` (cloche et bannière) : risque de XSS stocké.
- La pastille de la cloche montre le nombre total, pas celui des non lues ; les notifications sont gardées et marquées
  lues dans le localStorage ; les adresses du panel sont construites depuis `action_url`.

Tests : `php panel/bin/tests_barre.php`.
