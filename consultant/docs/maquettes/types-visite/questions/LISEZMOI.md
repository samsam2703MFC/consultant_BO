# Types de visite › assistant › « De questions écrites » (17/12/2026)

Demande de Sam : « rajouter une list box point par point avec mise en forme correcte, avec Claude Anthropic ; sinon avec un
assistant créer les listes de questions ».

À l'étape 2 « Partir de » de l'assistant des types, une 4e source, **De questions écrites** :

1. une zone de texte : une question par ligne, tapée ou collée en vrac (puces, numéros, titres de partie « Hygiène : ») ;
2. **Mettre en forme avec Claude** : chaque ligne remise au propre (une ligne qui contient deux contrôles est coupée), avec sa
   réponse (OK / écart / N/A, oui / non, nombre et ses bornes, choix…), sa photo, son module et son néerlandais ; Claude ne fait
   que proposer (`POST /visites/questions-ia`, `consultant/src/visites_questions_ia.php`, rien n'est écrit) ;
3. **Mise en forme simple, sans IA** : la même liste par des règles fixes (puces et numéros retirés, « ? » espacé, titres → modules,
   « ? » → oui / non, température → nombre °C, « photo » → photo obligatoire) ; c'est aussi ce que fait le premier bouton quand le
   serveur n'a pas de clé Anthropic (il le dit) ;
4. **Proposer des questions avec Claude** : l'assistant propose 12 questions d'après le sujet (ou le nom du type), sans reprendre
   celles déjà là ; elles entrent dans la liste et dans le texte ;
5. la liste, une question par bloc : garder (case), la question (modifiable), puis réponse, photo et module en trois champs égaux.

Les questions gardées deviennent des **tâches de visite à créer** : elles passent à l'étape 3 (par module, réglables, déplaçables)
et partent dans TF Buddy à l'étape 4 seulement, par l'écriture du lot 2 (`vtEcrireFormulaire`) et sa porte.

| Capture | Ce qu'elle montre |
|---|---|
| `reel-questions-1-saisie.png` | Les lignes collées en vrac ; « Suivant » refusé tant qu'elles ne sont pas mises en forme. |
| `reel-questions-2-claude.png` | Après « Mettre en forme avec Claude » : la remarque de Claude, 5 questions au propre. |
| `reel-questions-3-proposees.png` | Une réponse changée, une question laissée (grisée), 2 questions proposées ajoutées. |
| `reel-questions-4-etape3.png` | L'étape 3 : 6 tâches à créer, modules Hygiène et Vitrine. |
| `reel-questions-5-etape4.png` | L'étape 4 : 6 tâches créées, rien de repris. |
| `reel-questions-6-sans-cle.png` | Sans clé Anthropic au serveur : la mise en forme simple, dite comme telle. |

Captures et vérifications : `node consultant/docs/maquettes/types-visite/questions/reel.js` (local, API simulée).
Banc du serveur : `php consultant/bin/tests_visites_questions_ia.php`. Les questions et leur néerlandais sont des EXEMPLES.
