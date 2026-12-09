# Photos guides des tâches

Demande de Sam (09/12/2026) : « rajouter pour chaque tâche la possibilité de rajouter une ou plusieurs photos avec un
ou plusieurs textes (illimité), juste un bouton +, pour expliquer ce qui devrait être sur la photo ».

| Fichier | Ce que c'est |
|---|---|
| `avant.png` / `apres.png` | la maquette montrée et validée le 09/12/2026 (« ok validé, sans les magasins pour l'instant ») |
| `maquette.html`, `capturer.cjs` | leur source (`?vue=avant` ou `apres`) ; serveur statique sur 8099 depuis la racine du dépôt |
| `ecran-reel.png` | le bloc dans le cockpit, base locale vide (deux guides, quatre textes) |
| `volet-reel.png` | le volet de notation rendu par le vrai gabarit (`tplCtrlDetail`) avec deux guides d'essai |

Choix : un guide = une photo (ou aucune) et ses textes ; nombre illimité. L'IA reçoit tous les textes et les six
premières photos avec chaque photo à noter. Les magasins ne les voient pas. Une photo de comptoir partage les guides de
son rayon (matin et après-midi). Design : `docs/superpowers/specs/2026-12-09-photos-guides-taches-design.md`.
