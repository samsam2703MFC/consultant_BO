# Mémo projet — L'Atelier By

## Règles d'UI (demandes explicites du client)

- **Badges toujours alignés en colonnes** : tout badge ou pastille affiché dans une
  liste (pipeline « Candidats en suivi », tuiles « Par localisation », etc.) doit
  vivre dans sa **propre colonne de largeur fixe** (`width` fixe + `flex: '0 0 auto'`),
  jamais accolé à un texte de longueur variable — les badges doivent rester alignés
  verticalement d'une ligne à l'autre. Voir les colonnes existantes (badge de
  fraîcheur, pastilles micro-modules, badge d'étape x/y) dans `app/crm/web/src/App.tsx`.

## Badges de fraîcheur (pipeline + localisation)

- Logique dans `app/crm/web/src/data.ts` (`freshness`, `freshTip`) : point vert < 24 h
  après l'encodage, puis le nombre de jours selon l'**inactivité** (le compteur repart à
  zéro à chaque validation d'étape via `stageChangedAt`, sinon il court depuis `createdAt`).
  Paliers : 2 j neutre · 4 j ambre · 7 j bordeaux · 10 j piste morte (💀).
- Rendu : pastille ronde de **taille unique 26 px** pour tous les états (choix client) —
  jamais de pill de largeur variable.
  Info-bulle : « Encodé le … par … · dernière étape validée le … ».
- Colonne `crm_candidates.stage_changed_at` (DATETIME NULL, auto-migration dans
  `ensure_crm_marketing_schema`), aller-retour via `read_state`/`write_state`.

## Déploiement

- Le déploiement en production se fait via le workflow GitHub Actions `deploy.yml`
  (workflow_dispatch sur `main`).

## Deeplinks

- CRM : `/crm/#candidat=<email>&form=<id>` ouvre la fiche du candidat (et la modale
  des réponses au questionnaire si `form` est présent). Le hash survit à l'écran de
  connexion et est retiré de l'URL après ouverture (`App.tsx`, effet `deepDone`).
- E-mail « micro-module validé » au consultant : lien ajouté automatiquement
  (variable `{lien}` disponible dans le modèle `form_notify_body`) —
  `form_notify_consultant` dans `app/api/index.php`.
- E-mails d'étape au candidat : si le modèle n'utilise ni `{portail}` ni `{mdp}`,
  le lien vers l'espace candidat est ajouté en pied d'e-mail (sans régénérer le
  mot de passe).
