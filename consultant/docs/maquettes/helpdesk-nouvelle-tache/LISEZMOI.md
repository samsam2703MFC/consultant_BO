# Helpdesk : une tâche créée par le bureau, pour un consultant ou pour le franchisé (18/12/2026)

**Statut : maquette à valider par Sam. Rien n'est codé.**

Demande de Sam (18/12/2026), sur Franchisés › Demandes des franchisés (`#/franchises/demandes`) : « je dois aussi pouvoir
moi-même rajouter une tâche au helpdesk vers un autre consultant ou franchisé ».

| Fichier | Ce qu'on voit |
|---|---|
| `avant.png` | L'écran d'aujourd'hui (le vrai gabarit et ses feuilles, données d'exemple) : on ne peut que lire et traiter les demandes que les franchisés envoient. |
| `apres-1-consultant.png` | « + Nouvelle tâche » dans la barre, à côté de Relire. La fiche de droite devient le formulaire : **Pour** (Un consultant · Le franchisé), le **magasin**, **Qui** (pour un consultant : la liste des consultants), puis les champs du helpdesk (le sujet, le titre, la tâche, 4 photos au plus) et la **date limite** (les mêmes 2, 5, 10, 30, 90 j que la fiche). « Créer la tâche ». |
| `apres-2-franchise.png` | La même chose pour le franchisé : Qui = le franchisé du magasin. |
| `apres-3-liste.png` | Après : les tâches sont dans la même liste que les demandes, « En cours », avec leur date limite et une ligne grise « tâche du bureau, de Consultant A ». La colonne « Consultant » devient « Qui ». Un filtre de plus, « Tâches du bureau ». |

Ce qui ne change pas : une tâche se traite ensuite comme une demande (statut, réponse, relances par SMS, reprise dans une
visite, date limite).

## À trancher

1. **Une tâche pour un consultant, le magasin la voit-il ?** Le helpdesk est celui de TF Buddy (`/cases`). Une demande créée
   avec le magasin (`shop_id`) apparaît dans le dashboard du magasin (Assistance › Mes demandes). Proposé : une tâche pour un
   consultant part **sans magasin** chez TF Buddy, et le cockpit garde le magasin à côté ; seule une tâche pour le franchisé
   est rangée sous son magasin.
2. **Une tâche pour le franchisé : qui la clôt ?** Le franchisé ne change pas le statut d'une demande (le statut reste au
   réseau). Proposé : il la lit (« du bureau ») et répond comme d'habitude ; le consultant qui l'a créée la passe « Résolue ».
   La preuve de fin (capture ou courriel à helpdesk@atelierby.be) de la maquette `visio-sujets` pourra s'y ajouter ensuite.
3. **Les SMS.** Pour un consultant : son numéro de « SMS au bureau » (celui qui a son nom de consultant). Pour le franchisé : le
   GSM de Paramètres › Alertes SMS, comme pour une réponse du bureau. Les relances suivent les règles d'aujourd'hui.
4. **Le plan d'action.** Proposé : pas maintenant. La tâche reste au helpdesk ; si elle naît pendant une visio, la maquette
   `visio-sujets` la reprend dans le plan d'action.

## Comment ce serait fait

- `POST /helpdesk/taches {pour, shop, qui, domaine, titre, description, photos[], jours}` (siège seul) : `POST /cases` avec le
  compte administrateur du cockpit, puis `PATCH /cases/{id}/consultant` pour un consultant ; la date limite par la règle
  existante ; une table `con_hdk_tache` (la demande, pour, qui, créée par, quand) dit au cockpit que c'est une tâche du bureau.
  Rien n'est renvoyé sans réponse de TF Buddy (« issue incertaine, relisez »), comme pour une demande d'un franchisé.
- À vérifier d'abord sur l'environnement de test de TF Buddy : `POST /cases` par le compte administrateur, avec et sans
  `shop_id`, et l'attribution d'un consultant.
- Les choix (Pour, Date limite) sont dessinés comme ceux de la fiche d'aujourd'hui (même écran).

## D'où viennent les images

`node consultant/docs/maquettes/helpdesk-nouvelle-tache/generer.cjs` (Playwright) : le vrai gabarit et les vraies valeurs de
l'écran, l'API simulée. L'après n'ajoute que ce que la maquette propose. Sont des **exemples** : Magasin A à D, Consultant A
et B, Franchisé B, les demandes, les dates. Rien n'est lu ni écrit en ligne.


## Code (18/12/2026, Sam : « Coder avec les recos »)

Les quatre recommandations sont codées telles qu'écrites plus haut.

| Image | Ce qu'elle montre |
|---|---|
| `code-1-consultant.png` | Le vrai écran, « + Nouvelle tâche » cliqué, une tâche pour Consultant B (Magasin C, Produit, 5 j). |
| `code-2-franchise.png` | « Le franchisé » choisi : Magasin B, Réseaux sociaux, 10 j. |
| `code-3-liste.png` | Après « Créer la tâche » deux fois : le filtre « Tâches du bureau », la colonne « Qui », la ligne grise « tâche du bureau, de … » ; la fiche de la tâche du consultant (« le magasin ne la voit pas », sans « Répondre au franchisé »). |

- Serveur : `consultant/src/helpdesk.php` (`wr_helpdesk_tache`, `ep_helpdesk_equipe`, `hdkFiltrerMagasin`, `hdkRepondreTache`,
  table `con_hdk_tache`). Routes `POST /helpdesk/taches`, `GET /helpdesk/consultants` (siège), `POST /dashboard/assistance/tache/repondre` (magasin).
- Le franchisé : `panel/public/dashboard/assistance.js` (`tacheBureau`, `trepondre`) — « tâche du bureau, de … » sous le titre, « À faire avant le … »
  dans le suivi, et sur la fiche la carte « Tâche du bureau » avec « Votre réponse au bureau ». La réponse se lit sur la fiche du cockpit
  (« Réponse du franchisé ») et part par SMS à qui a créé la tâche, s'il a un numéro dans « SMS au bureau ».
- Les images : `node consultant/docs/maquettes/helpdesk-nouvelle-tache/capturer-code.cjs` (mêmes exemples que la maquette, l'écriture simulée,
  cinq vérifications). Tests : `php consultant/bin/tests_helpdesk_taches.php` (34).
- **Pas encore vu en ligne** : que TF Buddy accepte `POST /cases` sans `shop_id` avec le compte admin (le contrat le permet : `shop_id`
  facultatif). À regarder à la première tâche pour un consultant ; si TF Buddy la refuse, l'écran le dit et rien n'est gardé.
