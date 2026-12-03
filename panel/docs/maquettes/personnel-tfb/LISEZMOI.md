# Mon équipe › Nouvelle personne, désactiver, réactiver ; Tâches › en retard — module 8 du transfert de TF Buddy

**Statut : codé** (03/12/2026, « fais tout » : les réponses recommandées, sans attente ; les captures du code tiennent
lieu de maquette).

Repris du panel TF Buddy (dépôt ThaiZu/tfb-panel) : Employés › Ajouter un employé (`views/employee/new.twig`),
l'activité d'un employé (`soft_delete`) et le rappel des tâches en retard (`views/page_components/task_reminder.twig`,
`TaskReminderRepository`). Serveur : `panel/src/personnel_tfb.php` ; écran : `panel/public/dashboard/personnel.js` +
`.css`, branché dans `equipe.js` (Mon équipe) et `dashboard.js` (Tâches, le rail).

| Où | Repris de TF Buddy | Ce qu'on y fait |
|---|---|---|
| Mon équipe › Responsabilités, **Nouvelle personne** | Employés › Ajouter | prénom, nom, nom affiché (« Prénom N. » proposé), téléphone et son pays, langue, contrat, PIN à 4 chiffres, postes de travail ; `POST /employees` |
| Fiche de la personne › Identité et contrat, **Désactiver cette personne** | Employés › activité | une question (TF Buddy ferme ses sessions), puis `PATCH /employees/{id}` `soft_delete: 1` |
| Responsabilités, **Voir les personnes désactivées** | Employés (filtre inactifs) | la liste, chacune avec « Réactiver » (`soft_delete: 0`) |
| Tâches, **En retard** ; le rail | le rappel du panel | les tâches du magasin dont l'échéance est passée, avec leur échéance et le retard ; elles se font dans Kitchen, sur la tablette. Le rail compte en bordeaux |

## Tranché (03/12/2026, « fais tout »)

1. **Nouvelle personne est un bouton de Mon équipe**, pas une entrée de rail : la personne rejoint la carte dès la
   relecture (Mon équipe ne garde rien en cache).
2. **Le PIN ne fait que passer** : il part à TF Buddy à l'envoi ; il n'est gardé ni au navigateur (le champ n'est pas dans
   l'état de l'écran et la fenêtre se ferme), ni au serveur du cockpit (ni journal, ni réponse), ni au banc.
3. **Créer, désactiver, réactiver exigent le compte TF Buddy du magasin** : ce sont les accès de l'équipe à la caisse et
   à Kitchen. Sans lui, rien ne part, et le compte du cockpit n'est jamais essayé à sa place.
4. **La personne est relue avant d'être désactivée** : d'un autre magasin, la personne connectée, ou franchisé·e /
   associé·e → refus. Déjà dans l'état demandé → rien n'est envoyé.
5. **Le rappel des tâches n'est pas une fenêtre qui bloque** comme au panel : un bloc en tête de la page Tâches (le jour
   même) et le nombre au rail. La réponse de TF Buddy est contrôlée comme au panel (le magasin, le nombre, la fraîcheur,
   aucune tâche faite) ; sinon rien n'est montré.
6. Les libellés (contrats, langues) sont ceux de la fiche de la personne, qui les modifie ensuite.

## Captures du code

`capturer-code.cjs` (le vrai dashboard, magasin 3, Mon équipe et le module sur le banc `personnel_sim.php`, **personnes
fictives** ; les checklists du jour, fictives aussi, servies par le script) :
`code-1-equipe` (le bouton), `code-2-desactives`, `code-3-nouvelle-personne`, `code-4-creee`,
`code-5-fiche-desactiver`, `code-6-question`, `code-7-desactivee`, `code-8-taches-en-retard` (le bloc et le rail),
`code-9-sans-compte` (la fenêtre demande le compte du magasin).

## Côté TF Buddy (pour le rapport final)

- `GET /shops/{idShop}/owner/tasks` ne contrôle pas, d'après l'OpenAPI, que le magasin est celui du compte.
- Changer le téléphone, le PIN ou l'activité d'une personne ferme ses sessions : c'est dit avant de désactiver.

Tests : `php panel/bin/tests_personnel.php`.
