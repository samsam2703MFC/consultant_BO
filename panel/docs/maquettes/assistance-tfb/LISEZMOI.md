# Se former et aide › Assistance — module 11 du transfert de TF Buddy

**Statut : codé** (03/12/2026, « fais tout » : les réponses recommandées, sans attente ; les captures du code tiennent
lieu de maquette).

Repris du panel TF Buddy (dépôt ThaiZu/tfb-panel) : « Demandes aux consultants » (`cases`), « Demandes » au réseau
(`demands` : réseaux sociaux, nouveau produit, développement de l'application), l'équipe des consultants et les
réunions ; les libellés de `resources/lang/page/fr/cases.json`, `demands.json` et `communication.json`. Serveur :
`panel/src/assistance_tfb.php` ; écran : `panel/public/dashboard/assistance.js` + `.css`, branché dans `dashboard.js` :
une entrée « Assistance » du groupe Se former et aide (`?v=assistance`, onglets `?as=`).

| Onglet | Repris de TF Buddy | Ce qu'on y fait |
|---|---|---|
| **Mes demandes** | `GET /cases`, `/cases/stats`, `/cases/{id}?include=attachments`, `POST /cases`, `POST /cases/{id}/attachments` | les demandes du magasin aux consultants, filtrées par statut et sujet, recherchées ; la fiche (la réponse, la réunion, les pièces) ; « Nouvelle demande » : un sujet (et ses consultants), un titre, une description, un contexte, une réunion à venir, des fichiers |
| **Demandes au réseau** | `GET /shops/{s}/demands`, `…/stats`, `/demands/{id}`, `POST /demands`, `…/comments`, `…/attachments` | les demandes du magasin au réseau ; la fiche (le détail selon le type, l'historique, les commentaires publics, les pièces) ; commenter ; « Nouvelle demande » selon le type (réseaux sociaux, nouveau produit, développement de l'application) |
| **Consultants** | `GET /panel/consultants`, `/consultant-memberships/{id}/area-descriptions` | l'équipe : poste, niveau, contact, domaines et missions ; « Soumettre une demande » ouvre la nouvelle demande sur le sujet |
| **Réunions** | `GET /panel/shops/{s}/meetings`, `…/meetings/upcoming` | à venir (ordre du jour, vos demandes à l'ordre du jour, lieu ou lien, participants, Google Agenda) et passées |

## Tranché (03/12/2026, « fais tout »)

1. **Une entrée du rail** dans Se former et aide, quatre onglets, comme le plan du transfert le prévoit. Pas de nombre au
   rail, rien au téléphone.
2. **Les demandes avec le compte TF Buddy du magasin seul, et le bon** : TF Buddy ne compare pas le magasin du chemin au
   jeton ; le cockpit lit le magasin du jeton et refuse (403) un jeton d'un autre magasin. Consultants et réunions se
   lisent avec le compte du magasin s'il est là (et le bon), sinon avec celui du cockpit.
3. **Listes blanches** : ni l'e-mail du demandeur, ni celui des participants, ni les commentaires internes du réseau, ni la
   clé de stockage d'une pièce ; une réunion individuelle d'un autre magasin ne sort pas, et l'ordre du jour d'une réunion
   de groupe est réduit aux demandes du magasin. Les liens ne sont rendus qu'en https.
4. **Les demandes au réseau** sont filtrées sur le magasin (la liste de TF Buddy peut en rendre d'autres) ; une fiche, un
   commentaire, une pièce : la demande est relue d'abord et doit être du magasin.
5. **Une pièce** ne s'ouvre que si elle fait partie de la demande relue du magasin ; l'adresse présignée de TF Buddy n'est
   rendue qu'en https et s'ouvre dans un nouvel onglet sans `opener`.
6. **Un fichier joint** est contrôlé au cockpit, puisque TF Buddy ne le fait pas : le type lu dans les octets (JPEG,
   PNG, GIF, WebP, PDF, MP4 ; un SVG est refusé), 6 Mo, dix par demande, le nom assaini.
7. **Le statut d'une demande** reste au réseau (TF Buddy le réserve à l'admin) : le magasin le lit, ne le change pas. Le
   commentaire du magasin est toujours public (`is_internal: false`).

## Captures du code

`capturer-code.cjs` (le vrai dashboard, magasin 3, le module sur le banc `assistance_sim.php`, **sociétés, adresses et
personnes fictives** ; le script vérifie qu'aucun leurre n'apparaît dans la page) : `code-1-mes-demandes`,
`code-1b-en-cours`, `code-2-fiche-reponse`, `code-2b-fiche-reunion-pieces`, `code-3-nouvelle-sujet-manquant`,
`code-4-nouvelle-remplie`, `code-5-demande-envoyee`, `code-6-demandes-reseau`, `code-7-fiche-reseau-commentaire`,
`code-8-nouveau-produit`, `code-8b-developpement`, `code-9-consultants`, `code-9b-demande-depuis-consultant`,
`code-10-reunions`, `code-11-sans-compte`.

## Côté TF Buddy (pour le rapport final)

- `GET /attachments/{id}/presigned-url` n'a **aucune authentification** : n'importe qui obtient l'adresse de n'importe
  quelle pièce jointe à partir de son id.
- `/shops/{s}/cases`, `/shops/{s}/demands` (et `/stats`) et `/panel/shops/{s}/meetings` (`/upcoming`, `/past`) ne
  comparent pas le magasin du chemin au jeton.
- `/consultant-memberships/{id}/area-descriptions` n'a pas de contrôle de propriété.
- `shop_id` de `POST /cases` et `POST /demands` n'est pas validé contre le jeton.
- `POST /demands/{id}/attachments` ne vérifie pas l'accès à la demande ; les contrôles de type, de taille et de nombre
  des pièces ne sont pas appliqués.
- Les réponses portent `requester_email`, l'e-mail des participants et les points d'ordre du jour d'autres magasins
  (le dashboard les filtre).
- L'adresse présignée d'une pièce manquante répond 500 ; `/demands/stats` est vide pour un non-admin.
- L'OpenAPI liste `/cases` sans le préfixe `/api/v1`.

Tests : `php panel/bin/tests_assistance.php`.
