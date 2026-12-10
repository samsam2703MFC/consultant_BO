# Assistant des types de visite — maquettes (10/12/2026)

Demande de Sam : « Est-ce que chaque type de visite a un assistant pour rajouter les checklists et tâches ? » — « Les deux, fais les
maquettes » : reprendre une checklist TF Buddy existante dans un type, et un assistant pas à pas pour construire un type.

Validé par Sam, puis codé (10/12/2026) : les captures réelles sont en bas. Les maquettes sont dessinées sur le vrai écran (lot 2, Types de visite), ouvert hors ligne
avec l'API simulée de `../lot2/reel.js`. Régénérer : `node consultant/docs/maquettes/types-visite/assistant/generer.js`.

| Fichier | Ce qu'il montre |
|---|---|
| `avant-type.png` | Aujourd'hui (lot 2) : un type s'enrichit tâche par tâche (« Ajouter un contrôle » : chercher une tâche TF Buddy ou en créer une). |
| `apres-type.png` | Le type ouvert : « Assistant du type » en haut ; « Ajouter : Une tâche · Une checklist TF Buddy ». |
| `apres-checklist.png` | « Une checklist TF Buddy » : la checklist cherchée (« fêtes »), ses tâches cochées, leur photo, leur réponse et leur module (un module nouveau proposé à son nom) ; « Ajouter 3 tâches au type ». |
| `apres-assistant-1.png` | Assistant, étape 1 « Le type » : nom, mode, durée, annoncée ou inopinée, rapport automatique, profil. |
| `apres-assistant-2.png` | Étape 2 « Partir de » : de rien, d'un type de visite, de checklists TF Buddy — plusieurs à la fois. |
| `apres-assistant-3.png` | Étape 3 « Les contrôles » : tout ce qui est proposé, par module, à garder ou non, dans l'ordre ; d'où vient chaque contrôle ; ajouter une tâche ou en créer une. |
| `apres-assistant-4.png` | Étape 4 « Vérifier et écrire » : ce qui sera écrit dans TF Buddy, puis le seul bouton qui écrit. |

Choix proposés :
- « + Nouveau type » ouvre l'assistant ; « Assistant du type » l'ouvre sur un type existant, à l'étape 2 (ses contrôles déjà dedans).
- Une tâche reprise d'une checklist du magasin reste telle quelle dans TF Buddy (« aussi au magasin ») : la visite la contrôle, le
  cockpit ne la modifie jamais ; sa photo ne descend pas sous ce que la tâche demande. Une tâche reprise d'un autre type est la même
  tâche de visite : rien n'est recréé.
- Les doublons (la même tâche par deux sources) n'apparaissent qu'une fois.
- Rien n'est écrit dans TF Buddy avant « Écrire dans TF Buddy » (étape 4) ou « Enregistrer le type » ; l'écriture est celle du lot 2
  (`vtEcrireFormulaire` : checklist « Visite · <type> », ajout, ordre, relecture).

Sont des EXEMPLES : le type « Hygiène renforcée », les numéros TF Buddy. Réelle : la checklist « 1.2.03 · Période de Fêtes » et ses
trois tâches (`consultant/bin/checklist_periode_fetes.php`). La liste des checklists du magasin se lirait par
`GET /operational-framework/checklists` et leurs tâches par `GET /operational-framework/checklists/{id}/tasks` (contrat de TF Buddy).

## Captures réelles

Le cockpit codé, ouvert en local avec l'API simulée (aucune requête ne quitte la machine), à comparer aux maquettes. Les mêmes
gestes sont vérifiés (une vérification ratée arrête le script, code 1), écritures comprises : leur ordre et leurs corps, la porte
fermée (409), un refus de TF Buddy (424), un réglage refusé puis relancé seul.
Régénérer : `node consultant/docs/maquettes/types-visite/assistant/reel.js` (php et Playwright requis).

| Fichier | Ce qu'il montre | Maquette |
|---|---|---|
| `reel-type.png` | Le type ouvert, « Assistant du type » dans son en-tête, « Ajouter : Une tâche · Une checklist TF Buddy ». | `apres-type.png` |
| `reel-checklist.png` | « Une checklist TF Buddy » : « fêtes » cherchée, ses trois tâches cochées, le module nouveau proposé. | `apres-checklist.png` |
| `reel-assistant-1.png` | Étape 1 « Le type » : « Hygiène renforcée », sur place, 60 min, inopinée ; le brouillon dans la liste. | `apres-assistant-1.png` |
| `reel-assistant-2.png` | Étape 2 « Partir de » : Hygiène et qualité et la checklist « 1.2.03 · Période de Fêtes », 15 contrôles proposés. | `apres-assistant-2.png` |
| `reel-assistant-3.png` | Étape 3 « Les contrôles » : par module, « Allergènes » décochée, 14 gardés sur 15. | `apres-assistant-3.png` |
| `reel-assistant-4.png` | Étape 4 « Vérifier et écrire » : le résumé, ce qui part dans TF Buddy, « Écrire dans TF Buddy ». | `apres-assistant-4.png` |
| `reel-assistant-ferme.png` | Étape 4, porte fermée (`ecrituresOuvertes` faux) : l'encadré « Écritures dans TF Buddy fermées… », « Écrire dans TF Buddy » grisé ; un clic forcé n'écrit rien. | `apres-porte-fermee.png` (validée par Sam le 10/12/2026) |

Écarts voulus : les apostrophes typographiques (’) de l'écran ; à l'étape 2, l'heure « quand » telle que TF Buddy la rend (« 11:00 »).
