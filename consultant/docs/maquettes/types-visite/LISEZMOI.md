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

| Fichier | Ce qu'il montre |
|---|---|
| `reel-types.png` | l'onglet Types de visite, le Bilan trimestriel choisi (écran 1 de `apres.png`) |
| `reel-etape2-visio.png` | Créer une visite, étape 2 : la régulière (« au choix ») en visio, le lien d'exemple, Annoncée imposée (écran 3) |

`generer.js` les photographie **hors ligne pour l'API** : aucune requête `/api/` ne part (30 appels, tous servis en local). Le HTML et
les fichiers statiques du cockpit se lisent en http sur l'application en ligne ; nos `suivi-vals.js`, `suivi-tpl.js` et `app.css` sont
servis à leur place, et `garde.js` (https, connexion) est remplacé par une doublure. Les données sont bâties à partir de ce que le
code livre : `defauts.php` sort `vcTypes()` et `vcProfils()` sans base (types, durées, contrôles, profils réels ; la régulière passe
« au choix », le bilan « visio » avec rapport automatique, pour montrer les choix). Sont **de remplacement** : les magasins
(« Magasin A », « B », « C »), le consultant (« Consultant A »), le tableau (aucune visite, quelques points), `/acces/moi` et
`/auth/status`. Rien de réel : pas de nom, de prix ni de jeton. Tout autre GET rend `{}`, tout autre appel `{"ok":true}`.
Régénérer : `node consultant/docs/maquettes/types-visite/generer.js` (php et Playwright requis).

Écarts avec `apres.png`, à connaître : pas de colonnes « Tâche TF Buddy » ni « Score » dans les contrôles, pas de poignées, de
« + Module » ni de « Ajouter un contrôle » (lot suivant) ; pas d'onglet Contrôles ; le mode de la liste des types passe à la ligne
(« au choix », « sur place » sur deux lignes) ; l'étape 2 n'a ni champ « Rapport automatique » ni encart « Ce que reçoit le franchisé »
(l'écran garde sa fiche de visite) ; le lien de visio et son étiquette sont serrés contre le choix du mode.
Correction de style faite avec les captures (`shared/public/assets/css/app.css`) : la table des types héritait du `min-width:900px`
de `.mko-tab` et débordait sur le détail ; `.sva-ty-tab{width:100%;min-width:0}` et `.sva-ty-g,.sva-ty-d{min-width:0;overflow-x:auto}`.
