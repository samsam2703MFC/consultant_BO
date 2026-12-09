# Les rappels de paiement du Directeur financier — maquette (09/12/2026)

Sam : « l'agent trooper commercial ou financier (plutôt) doit pouvoir, en fonction des paramètres (rappel automatique
7 jours = rappel doux, 14 jours rappel, ensuite mail + SMS tous les 7 jours), s'occuper de tout ça et te faire un
rapport ; rajouter dans sa liste de fonctions ». Ses réponses du même jour : les rappels portent sur les **factures
impayées** des entreprises du magasin ; **trois modes, « Prépare, vous validez » par défaut** ; les délais sont réglés
par **le siège, pour tout le réseau**.

Données fictives, au banc (`../clients-panel/banc/`). L'après est l'écran réel retouché dans la page : **rien n'est
codé, aucun e-mail ni SMS ne part**. À valider. La conception : `docs/superpowers/specs/2026-12-09-rappels-paiement-directeur-financier-design.md`.

## Avant / après

| Capture | Ce qui change |
|---|---|
| `avant-1-impayes` / `apres-1-impayes` | Les chiffres › Factures › Émises › Impayés des entreprises. Une bande sous le résumé : le Directeur financier (MET-25, portrait à son humeur), à valider, rappels prévus, à appeler, payé après rappel sur 30 jours, le mode, « Réglages ». Une colonne **Suivi** : seule la couleur du texte porte l'état (bordeaux : à vous ; gris : prévu ou rien d'échu). « relancer… » (la relance à la main de TF Buddy) reste. |
| `apres-2-reglages` | Le mode (Éteint · Prépare, vous validez · Relance seul), au magasin. Les moments et leurs délais : lus, réglés par le réseau (pas d'interrupteur). |

## Ce qu'il fait

| Quand | Ce qu'il fait | Par | Seul ? |
|---|---|---|---|
| 7 jours après l'échéance | rappel doux | e-mail | en « Relance seul » |
| 14 jours après l'échéance | rappel | e-mail | en « Relance seul » |
| ensuite, tous les 7 jours | rappel ferme, le total échu | e-mail + SMS | en « Relance seul » |
| après 3 rappels sans paiement | demande au magasin d'appeler le client (les rappels continuent) | — | — |
| la facture est payée ou créditée | il s'arrête, et le note dans son rapport | — | — |

Les trois délais (7 · 14 · 7) sont les paramètres du réseau. Envois de 9 h à 19 h, pas le dimanche. Le magasin peut
suspendre un client ou une facture (paiement annoncé, litige). Jamais seul : une remise, un échéancier, une note de crédit.

## Pas montré ici (décrit dans la conception)

- Le rapport au PDG dans Troop (magasin par magasin) et la fiche du poste (« ce qu'il sait faire », point de contrôle).
- L'écran du siège où se règlent les trois délais (back office de Troop, page du Directeur financier).

## Rejouer la maquette

    php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8110 -t <site> <site>/router.php &
    BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8111 panel/docs/maquettes/clients-panel/banc/banc.php &
    node panel/docs/maquettes/rappels-paiement-financier/capturer.cjs

## Code (09/12/2026, « ok valide, 1 oui 2 oui 3 oui, code-le »)

- Serveur du magasin : `panel/src/rappels_agent.php` (`rp*` : modes, planification, envoi par la boîte, suivi, rapport),
  branché sur `panel/src/boite_mail.php` (routes `/dashboard/boite/rappels-*`, horloge `bmCron`) ; lecture du siège
  `/reseau/rappels-paiement`. Écran : le bloc `rp` de `panel/public/dashboard/factures.js` et `factures.css`.
- Troop : `trooper/src/rappels_paiement.php` (les délais du réseau, op `rappels` de `api/boutique.php`, op
  `rappels_delais` du back office), la carte du Directeur financier au back office, sa fiche et son point de contrôle.
- Assistant IA : le Directeur financier (« Ventes, marges, coûts, impayés », « Où en sont mes impayés ? » d'abord), ses
  à-faire en tête (`rpAFaire`), son rapport (`agrFinancier` de `panel/src/assistant_rapports.php`) et l'outil
  `impayes_clients` du modèle (`rpOutil`, lecture seule). Au banc : `/api/cockpit/banc/rappels-rapport` rend le rapport et
  les à-faire du magasin 3 (après le semis : 332,80 € échus, 2 à valider, 1 à appeler, 1 payée après rappel).
- Tests : `php panel/bin/tests_rappels_agent.php`, `php trooper/tests/rappels_paiement.php`,
  `php panel/bin/tests_assistant_rapports.php`, `php panel/bin/tests_assistant_agents.php`.

### Le banc, avec une vraie boîte

Le banc des clients (`clients-panel/banc/banc.php`) a un mode « boîte réelle » : base de TEST, IMAP et SMTP locaux
(127.0.0.1 seulement, sinon il refuse), TF Buddy simulé. `banc/boite_banc.php` relie la boîte du magasin 3 aux variables
`BANC_*`, garde les SMS dans un journal (`banc-rappels-sms.json` du dossier temporaire, rien ne part) ; `semer_rappels.php`
rejoue 45 jours d'horloge sur des factures fictives (route `/api/cockpit/banc/rappels-semer`).

    # Dovecot (passwd gosselies@banc.test:{PLAIN}banc-mdp) sur 1143, un puits SMTP sur 2525
    COCKPIT_DB_NAME=cockpit_test COCKPIT_DB_USER=test COCKPIT_DB_PASSWORD=test COCKPIT_DB_HOST=127.0.0.1 \
    BANC_IMAP=127.0.0.1:1143:aucune BANC_SMTP=127.0.0.1:2525:aucune BANC_USER=gosselies@banc.test BANC_PASS=banc-mdp \
    BANC_ACCES=panel php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
    BANC_PASS=banc-mdp node panel/docs/maquettes/rappels-paiement-financier/capturer-code.cjs

Les autres données du cockpit sont lues en production, en GET seulement. 11 vérifications, aucune erreur de page.

| Capture | Ce qu'elle vérifie |
|---|---|
| `code-1-impayes.png` | la bande du Directeur financier (à valider, prévus, à appeler, payé après rappel), la colonne Suivi : « à appeler » passe devant le rappel qui attend |
| `code-2-entreprise.png` | le fil d'une entreprise : doux, rappel, trois rappels fermes (e-mail + SMS), l'appel demandé, le 4e à valider |
| `code-3-modifier.png` | le message préparé se modifie avant l'envoi |
| `code-4-envoye.png` | « Envoyer » : parti par la boîte du magasin (SMTP local), le SMS au journal |
| `code-5-suspendre.png` | suspendre un client jusqu'à une date (paiement annoncé, litige), puis lever |
| `code-6-rappel-doux.png` | le rappel doux d'une entreprise, à valider |
| `code-7-reglages.png` | les réglages du magasin : le mode seulement ; les délais du réseau en lecture |
| `code-8-boite-fermee.png` | la boîte pas ouverte sur l'appareil : rien ne part, la bande le dit |

Écart connu au banc : Troop n'y répond pas, la bande dit « délais d'origine (le réseau ne répond pas) » et prend 7 · 14 · 7.
La date de la fenêtre Suspendre s'écrit au format américain dans Chromium sans écran (réglage du navigateur).
