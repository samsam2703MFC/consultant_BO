# Assistant des types de visite — maquettes (10/12/2026)

Demande de Sam : « Est-ce que chaque type de visite a un assistant pour rajouter les checklists et tâches ? » — « Les deux, fais les
maquettes » : reprendre une checklist TF Buddy existante dans un type, et un assistant pas à pas pour construire un type.

Rien n'est codé : c'est ce qu'on valide. Les maquettes sont dessinées sur le vrai écran (lot 2, Types de visite), ouvert hors ligne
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
