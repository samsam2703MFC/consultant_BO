# Le Spécialiste vente de Troop dans Vendre › Offres — maquette (04/12/2026)

Sam : « rajouter un agent trooper de commercial dans les offres du dashboard (envoie des SMS, des mails, réponses…) »,
puis « fonce, fais la maquette avant après » et « il est déjà dans les trooper de consultant bo, recherche le poste ».
Données fictives, au banc (`semer.php`, puis `capturer.cjs`). L'après est l'écran réel retouché dans la page : rien n'est
codé, aucun e-mail ni SMS ne part. **Validée le 04/12/2026** (« 1 oui 2 oui 3 oui 4 oui, code-le » : le poste MET-27 gardé ;
SMS à J+3, e-mail à J+7, « à appeler » après deux relances ; la règle « Relance d'une offre sans réponse » remplacée ;
Éteint par défaut), puis codée : section « Code » plus bas.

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
plus rien à 2 jours de l'événement. Il s'arrête dès que le client répond. Éteint par défaut, comme le pilote de la boîte mail
(le 04/12/2026, il passe allumé par défaut en « Prépare, vous validez » : `../offres-agent-allume/`).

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

## Code (04/12/2026)

- **Le serveur** : `panel/src/offres_agent.php` (en-tête : les règles, les tables, les routes), branché dans
  `src/boite_mail.php` (`bmRoute`, l'horloge `bmCron`). Tests : `php panel/bin/tests_offres_agent.php` (66 vérifications,
  avec une base, un IMAP et un SMTP de test : voir son en-tête).
- **L'écran** : `panel/public/dashboard/offres.js` (le bloc « Spécialiste vente » : `agBande`, `agSuivi`, `agDetail`,
  `agReglages`, `brancherAgent`) et `offres.css` (`.of-ag-*`). La page Offres ne change pas sans boîte : la bande dit de la
  relier ou de l'ouvrir, sans colonne Suivi. « Envoyer et convertir en commande » envoie la réponse, puis ouvre la
  conversion habituelle, le jour et l'heure de l'offre remplis : rien n'est converti sans le geste du magasin.
- **Écarts avec la maquette** : le nom du poste est fixe (« Spécialiste vente », `OA_POSTE`), il n'est pas lu dans le
  réglage `postes` de Troop ; l'humeur est calculée sur les faits (au banc : « pas content », 1 offre convertie sur 5
  suivies et un appel qui attend depuis plus d'un jour ; la maquette montrait « content »). Les heures viennent du texte
  du serveur (Bruxelles), pas du fuseau du navigateur.
- **Le banc** : le vrai écran devant le vrai serveur de la boîte et du poste, sur une base de TEST, une boîte locale
  (Dovecot) et un SMTP qui garde ce qu'il reçoit ; TF Buddy simulé (`../clients-panel/banc/offres_sim.php`), l'IA et le
  SMS en doublures (`banc_agent_commun.php`). Rien ne sort de la machine. Données FICTIVES.

  ```bash
  php panel/docs/maquettes/offres-agent-commercial/semer_agent.php
  PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8402 panel/docs/maquettes/offres-agent-commercial/banc_agent.php
  BANC_PASS=… BANC_PUITS=/dossier/des/eml/du/smtp node panel/docs/maquettes/offres-agent-commercial/capturer_code.cjs
  ```

  Variables : `COCKPIT_DB_*` (un nom de base qui contient « test »), `BANC_IMAP`, `BANC_SMTP` (sur 127.0.0.1), `BANC_USER`,
  `BANC_PASS`. `semer_agent.php` joue l'histoire du magasin 3 jour après jour avec le vrai code (allumé le 18/11 ; 411
  relancée deux fois, à appeler ; 409 convertie ; 412 relancée par SMS ce matin ; 416, le client accepte ce matin ; 414
  relance lundi ; 415 à envoyer).
- **Les captures du code** (`code-*.png`, 15 vérifications, « tout est vérifié ») :

| Capture | Ce qu'elle montre (et ce qui est vérifié) |
|---|---|
| `code-1-offres` | la bande et la colonne Suivi : 416 accepte, 415 à envoyer, 414 relance lundi, 412 relance mardi, 411 à appeler |
| `code-2-detail` | 416 ouverte : le fil (l'e-mail avec le PDF, le SMS, la réponse du client à 08:12) et la réponse prête ; « Ouvrir l'e-mail dans la boîte » mène à la Boîte mail sur cet e-mail |
| `code-3-modifier` | « Modifier » : la réponse changée avant l'envoi |
| `code-4-convertir` | « Envoyer et convertir en commande » : la réponse modifiée part au client, dans le fil de son e-mail (In-Reply-To) ; la conversion s'ouvre, jeudi 10/12 à 12:00, rien n'est converti |
| `code-5-a-envoyer` | 415 : l'offre prête à partir, e-mail et SMS |
| `code-6-appeler` | 411 : à appeler, avec le numéro ; « Appelé » la retire (vérifié sans capture), le mode change et revient |
| `code-7-reglages` | Réglages : trois modes, cinq moments, les garde-fous |
| `code-8-fermee` | la boîte pas ouverte sur l'appareil : la bande le dit, sans colonne Suivi |
