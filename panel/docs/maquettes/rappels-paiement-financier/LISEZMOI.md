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

- Le rapport de l'agent dans l'Assistant IA (au clic sur le Directeur financier) et ses « à faire » en tête.
- Le rapport au PDG dans Troop (magasin par magasin) et la fiche du poste (« ce qu'il sait faire », point de contrôle).
- L'écran du siège où se règlent les trois délais (back office de Troop, page du Directeur financier).

## Rejouer

    php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8110 -t <site> <site>/router.php &
    BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8111 panel/docs/maquettes/clients-panel/banc/banc.php &
    node panel/docs/maquettes/rappels-paiement-financier/capturer.cjs
