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

## Après réel : les captures du lot 1 (09/12/2026)

`generer.js` photographie l'application en ligne en lecture seule (`reel-types.png`, `reel-etape2-visio.png`), nos
`suivi-vals.js`, `suivi-tpl.js` et `app.css` servis à la place des fichiers en ligne. **Les deux captures ne sont pas livrées** :
le 09/12/2026 la session de capture a été refusée. La garde du cockpit (`garde.js`) renvoie toute page en https et exige
une connexion du siège ; depuis l'environnement de développement l'adresse en https n'est pas joignable (le proxy ferme
la connexion vers `185.180.206.46:443`) et aucun identifiant de connexion n'a été donné. Rien n'est parti en ligne : seul
le HTML et des fichiers statiques ont été lus. Le script est prêt (`COCKPIT_COOKIE` donne la session) mais n'a pas été essayé.

Lecture seule, relue avant tout lancement. `ep_visites_cadre` et `ep_suivi_tableau` n'écrivent rien en aval : la migration
de schéma du cockpit (idempotente) et le cache `rcServi` de sa propre base ; leurs lectures (`ep_stores`, `ep_exploitation_jour`,
`ep_reputation`, `sqCalcul`) sont des lectures (relues en surface seulement, pas ligne à ligne : à revérifier avant le premier lancement). Le script ne laisse partir que ces deux GET et `acces/moi` ; tout autre GET de l'API
reçoit `{}` en local, tout POST/PUT/DELETE `{"ok":true}`. `GET /recipes/flatten` n'est jamais appelé.
