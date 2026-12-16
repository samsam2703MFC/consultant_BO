# Agent Commercial de Trooper (copie de référence)

Copie, le 12/12/2026, de tout le développement de l'agent Commercial fait dans le dépôt WSB
(espace client `generique/trooper`, moteur `generique/backoffice/php-api`) :

- Imprimés et catalogues ;
- Devis ;
- Bureaux (lire et relier les demandes du cockpit).

## Provenance

| Lot | Commit WSB | PR WSB |
|---|---|---|
| Imprimés et catalogues, Devis | `39321b4` | #237 |
| Bureaux | `506e873` | #238 |

Les fichiers gardent leur chemin d'origine dans WSB, sous `trooper/commercial/` :

- `generique/backoffice/php-api/` : le moteur (`agenci*.php`, dictionnaires, schémas, tests) ;
- `generique/trooper/` : l'espace client (pages, styles, ateliers de rendu) ;
- `docs/` : maquettes, captures, plans et spécification.

Le dossier `correctifs/` contient le diff complet de chaque PR. Il montre exactement ce que
chaque lot a changé dans les fichiers partagés (`agenci.php`, `index.php`, `lib.php`, `trooper.css`,
`accueil.php`, `connexions.php`, schémas, dictionnaires).

## État

- Ce code n'est pas branché : il ne tourne pas dans le cockpit. Il dépend du moteur WSB
  (`agenci.php`, tables `wsm_ai_*`).
- Il est rangé hors de `trooper/src` et `trooper/public` : il n'est ni chargé, ni servi, ni
  vérifié par le contrôle de syntaxe du déploiement.
- Le côté cockpit de Bureaux est déjà en ligne : `shared/src/trooper_bureaux.php` (routes
  `/trooper/bureaux*`, jeton `trooper_jeton_bureaux`).
- La version WSB reste en place et en ligne (boutique `trooper-agents`).
