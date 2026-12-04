# Le Spécialiste vente de Troop dans Vendre › Offres — maquette (04/12/2026)

Sam : « rajouter un agent trooper de commercial dans les offres du dashboard (envoie des SMS, des mails, réponses…) »,
puis « fonce, fais la maquette avant après » et « il est déjà dans les trooper de consultant bo, recherche le poste ».
Données fictives, au banc (`semer.php`, puis `capturer.cjs`). L'après est l'écran réel retouché dans la page : rien n'est
codé, aucun e-mail ni SMS ne part. **À valider avant tout code.**

## Le poste

Aucun poste nommé « Commercial » dans le code de Troop (`TR_ROLES`, `trooper/src/caractere.php`), ni sur aucune des
309 branches du dépôt. Le seul poste de la vente est **Spécialiste vente et planogramme** (`specialiste-vente`, MET-27),
avec son portrait et ses cinq humeurs (`trooper/public/trooper/metiers/`). La maquette le prend tel quel. Si le poste a
été renommé au back office de Troop (réglage `postes`), c'est ce nom-là qui s'affichera.

## Avant / après

| Capture | Ce qui change |
|---|---|
| `avant-1-offres` / `apres-1-offres` | une bande sous le résumé : le poste (portrait à son humeur), à valider, relances prévues, à appeler, converties sur 30 jours, le mode, « Réglages » ; une colonne **Suivi** dans la liste, où seule la couleur du texte porte l'état (bordeaux : à vous ; vert : le client accepte ; gris : prévu) |
| `avant-2-detail` / `apres-2-detail` | l'offre ouverte : le fil (envoyée par e-mail avec le PDF, le SMS, la réponse du client) et la réponse préparée : « Envoyer et convertir en commande », « Envoyer seulement », « Modifier » |
| `apres-3-reglages` | le mode (Éteint · Prépare, vous validez · Relance seul), les cinq moments et les garde-fous |

## Ce qu'il fait

| Quand | Ce qu'il fait | Par | Seul ? |
|---|---|---|---|
| L'offre est créée | l'envoie avec son PDF | e-mail + SMS | vous validez |
| 3 jours sans réponse | première relance | SMS | en « Relance seul » |
| 7 jours sans réponse | seconde relance | e-mail | en « Relance seul » |
| Le client répond | prépare votre réponse ; s'il accepte, propose la conversion | e-mail ou SMS | vous validez |
| 2 relances sans réponse | vous demande d'appeler le client | — | — |

Il ne fait jamais seul : un prix, une remise, un produit, une conversion. Il envoie de 9 h à 19 h, jamais le dimanche, et
plus rien à 2 jours de l'événement. Il s'arrête dès que le client répond. Éteint par défaut, comme le pilote de la boîte mail.

## Construction proposée (après validation)

- **Dans le dashboard**, sur ce qui existe déjà : les offres lues dans TF Buddy (`src/offres_client.php`) ; la lecture des
  e-mails par l'IA, avec brouillon, garde-fous, envoi différé de 10 minutes et plafond par jour (`src/boite_ia.php`) ;
  l'envoi depuis la boîte du magasin (`src/boite_mail.php`) ; les SMS par l'API SMS du cockpit, comme le rappel de la
  veille (`src/automatisations.php`) ; l'horloge de la boîte (`bin/boite_cron.sh`, toutes les 10 minutes).
- **Une seule relance** : le message automatique « Relance d'une offre sans réponse » de la boîte mail (une fois, à 3 jours)
  passe à l'agent. Pas deux mécanismes pour la même relance.
- **Le fil** de chaque offre dans une table `panel_offre_suivi` (envoi, relance, réponse, brouillon, état), rangée par
  magasin. Elle pourra suivre le magasin le jour où Trooper deviendra un socle pour plusieurs clients (décision du 04/12/2026).
- **Côté Troop** : la fiche du Spécialiste vente reçoit « suivre les offres des magasins », pour que le PDG puisse
  demander « où en sont les offres ? » (en lecture).

## Inconnus

- **Réponses par SMS** : SMSAPI ne reçoit de réponse qu'avec un numéro dédié (« two-way »), ce qui n'a pas été vérifié.
  En attendant, le SMS invite à répondre par e-mail ou à appeler le magasin, et l'agent ne lit que les réponses par e-mail.
- **Sans boîte reliée**, aucun e-mail ne part et aucune réponse n'est lue : l'agent se contente des SMS, ou reste éteint.
