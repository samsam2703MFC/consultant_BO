# Types de visite, contrôles, rapport automatique : avant / après (09/12/2026)

Demande de Sam : pouvoir modifier un type de visite (sur place ou en visio), obtenir un rapport écrit à partir de
l'enregistrement de la visite (choix : notre propre enregistrement + ElevenLabs), et faire venir les contrôles de chaque
visite du système de tâches (choix : la tâche reste dans TF Buddy, le cockpit ajoute la réponse). Conception :
`docs/superpowers/specs/2026-12-09-visites-types-controles-rapport-design.md`.

| Fichier | Ce qu'il montre |
|---|---|
| `avant.png` | l'écran d'aujourd'hui, Créer une visite › étape 2 (capture de Sam, 06/12/2026) : 8 types figés, pas de mode, pas d'écran pour les modifier |
| `apres.html`, `apres.png` | 1. l'onglet Types de visite (le formulaire = la checklist TF Buddy « Visite · … ») ; 2. l'onglet Contrôles (les tâches TF Buddy utilisées en visite) ; 3. l'étape 2 avec le mode, le lien de visio et l'enregistrement, et l'ordre du jour reçu par le franchisé ; 4. l'étape 5 avec le rapport proposé et la transcription |

Les types, durées et points viennent du code (`vcTypesDefaut`, `viChecklistDefaut`). Les tâches TF Buddy montrées, la
transcription et le rapport sont des exemples. Pas de badges ni de pastilles : l'état se lit à la couleur du texte ou à un
point de 8 px (`docs/DESIGN_SYSTEM.md` §2).

Régénérer la capture : `php -S 127.0.0.1:8099 -t .` à la racine du dépôt, puis
`node consultant/docs/maquettes/types-visite/capturer.cjs`.
