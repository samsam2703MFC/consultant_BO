# Deux assistants pour tout le parcours — conception

Date : 12 déc. 2026 · Maquette : `docs/maquettes/assistants-parcours/index.html` (validée par le client, A · B · C).

## Intention

Client : « ça doit être vraiment un assistant, lister tout le parcours du franchisé » ; « 1 assistant du contact au
DIP, 2e assistant candidat franchisé du DIP à l'ouverture » ; « agir depuis l'assistant » ; puis « vérifie bien que
toutes les actions — la génération des mails, la génération du DIP, les liens — se font bien depuis l'assistant ».

Un consultant ouvre un dossier et l'assistant lui dit, étape par étape, où il en est et ce qu'il reste à faire, et
lui laisse **tout faire d'ici** : e-mails et SMS d'étape (aperçu, pièces jointes, liens), questionnaire, appels,
rendez-vous, immersion, documents (DIP, contrat, guides), countdown et application, formation, examen, validation de
l'étape.

## Buts

1. **Assistant candidat** : les étapes du parcours AVANT la première étape dont le nom contient « DIP » (production :
   1 Dossier reçu → 6 Analyse & validation). Ouvert depuis la liste Candidats et la fiche (« ✦ Assistant »).
2. **Assistant candidat franchisé** : de l'étape « DIP » à la dernière (production : 7 DIP → 14 Ouverture).
   L'assistant franchisé actuel (`AssistantContrat.tsx`), agrandi ; ses six panneaux actuels restent.
3. Les étapes de chaque assistant = les étapes RÉELLES de Paramètres → Étapes (un renommage, une étape ajoutée suit
   tout seul). Panneau générique pour chacune + panneau dédié pour les étapes reconnues à leur nom.
4. Chaque geste de l'assistant est **le geste de la fiche** — même fonction, même fenêtre, même règle (voir
   l'inventaire). Aucun deuxième chemin.

## Non-buts

- Aucune nouvelle règle métier (cases, blocages, délais, e-mails, SMS, documents : tout existe) — SAUF la règle
  « Formation » ci-dessous, demandée par le client.
- Pas de nouvelle route serveur sauf nécessité constatée en codant.
- La fiche ne change pas (sauf le bouton « ✦ Assistant »).

## Anti-buts (ce qui serait un échec même si ça « marche »)

- Un e-mail d'étape envoyé SANS l'aperçu (pièces à cocher, liens, langue, SMS) : la validation doit ouvrir le même
  aperçu que la fiche.
- Une étape validable dans l'assistant alors que la fiche la grise (pièce requise, case requise, délai, guides).
- Un geste recopié (une deuxième version de « Valider », « Renvoyer », « Générer »…) : ils divergeraient.

## Approches considérées

- **A. Le dossier ouvert, une seule poignée d'actions (retenue).** Tous les gestes de la fiche sont des fermetures de
  `App.tsx` liées au dossier ouvert (`wizCand` : `advanceStage`, `sendStageEmail` → `stagePreview`, `setResendIdx`,
  `demanderGeneration`, `setCompose`, `setRdvForm`, `ouvrirArret`, `majJalon`…) et ses blocages y sont calculés
  (`blockedByReq`, `bloqueFeuille`, `raisonGuides`, `delaiPourFiche`). On extrait le paquet de props que `ficheEl`
  passe à la fiche dans UNE fonction `actionsFiche(w, wi)` ; la fiche et les deux assistants la lisent. Ouvrir un
  assistant ouvre le dossier (`ouvrirParcours`) en mode « assistant » : la fiche n'est pas dessinée, les fenêtres
  (aperçu d'e-mail 260, Écrire 250, rendez-vous 265, arrêt 250, Générer…) s'ouvrent au-dessus de l'assistant (230).
- B. Recopier les gestes dans les assistants : écarté (anti-but n° 3).
- C. L'assistant ne fait qu'ouvrir la fiche au bon onglet : écarté (le client veut agir depuis l'assistant).

## Inventaire : chaque geste, et d'où l'assistant l'appelle

| Geste | Aujourd'hui (fiche) | Dans l'assistant |
|---|---|---|
| Valider l'étape (+ e-mail, SMS, documents « à l'entrée », countdown à la Signature) | `onEncore` → `advanceStage` | même |
| Aperçu de l'e-mail d'étape : pièces à cocher, « 👁 Voir », « ✎ Modifier », lien du questionnaire, SMS du 1er e-mail, site du RDV | `sendStageEmail` → `stagePreview` (z 260) | même (ouvert par Valider / Renvoyer) |
| Renvoyer l'e-mail de l'étape | `onRenvoyer` → `setResendIdx` | même |
| Raison du blocage | `bloque` (`blockedByReq`, `bloqueFeuille`, guides) + `delai` | même chaîne affichée |
| Cases « À cocher » | `cases` / `onCase` (`casesEtape`, `majJalon`) | mêmes |
| Appels aux franchisés (liens d'avis) | `onFranchises` → `AppelsFranchises` | même |
| Appel consigné / résumé dicté (IA) | `onRappelTraite`, `resumeAppel` | mêmes |
| Écrire (e-mail ou SMS libre, modèles) | `onEcrire` → `Compose` | même |
| Questionnaire : renvoyer (lien `#q=` par e-mail + SMS), saisir, lire | `onRenvoyerForm`, `onRemplir`, `openAnswers`, `onQuestionnairesLus` | mêmes |
| Rendez-vous (+ confirmation e-mail / SMS) | `onRdv` → `RendezVousForm` | même |
| Immersion (journées, liens des accompagnants) | onglet `immersion` (`ImmersionTab`) | même composant |
| Documents de l'étape (générer, à signer) | `modeles` / `onGenerer` → `genStageDoc` | mêmes |
| DIP + annexes, mise à jour express, DIP adapté, contrat, avenants | `demanderGeneration` → `GenererDossier` | déjà ainsi (assistant franchisé) |
| Pièces signées (DocuSign, remise) | `deposerPieceLegale` | déjà ainsi |
| Countdown, PIN, accès à l'app (lien direct + QR) | assistant franchisé, étape 6 | déjà ainsi |
| Formateurs (liens), blocs validés, rapport | Application mobile (`/formation/suivi`, `/formation/envoyer`) | appels existants, panneau Formation |
| Examen théorique (ouvrir, essai) | Pack et examen (`/examens/ouvrir`, `/examens/essai`) | appels existants, panneau Examen |
| Rappel, note, retenir, arrêter, rouvrir, étape précédente | `onPlanifier`, `onNote`, `retenir`, `onStop`, `onRouvrir`, `onRamener` | mêmes |

## Panneaux dédiés (reconnus au nom de l'étape, sinon panneau générique seul)

Assistant candidat : Dossier reçu (1er e-mail + SMS, questionnaire) · Premier contact (appel, écrire, questionnaire,
appels aux franchisés) · Entretien découverte (rendez-vous) · Prise de contact immersion / Immersion (journées, avis)
· Analyse & validation (avis d'immersion, cases requises, « Valider et ouvrir l'assistant candidat franchisé »).

Assistant candidat franchisé : DIP · remise · 31 jours · contrat · signature · countdown (actuels) + Bail (points du
countdown du bail et du permis) · Montage financier (6 documents de la société, apport) · Formation (blocs,
formateurs, relance, rapport, app) · Journée test & examen (bloc 10, examen théorique) · Soft opening (points du
countdown) · Ouverture (attestation, équipe, date).

Panneau générique de toute étape : qui s'en occupe, cases « À cocher », e-mail / SMS de l'étape (« ↻ Renvoyer »),
rendez-vous, documents de l'étape, pied « ↩ Étape précédente · Valider l'étape (raison) · ★ Retenir · ⛔ Arrêter ».

## Décisions prises en concevant (à vérifier par le client)

1. **Rail = les étapes réelles ; les panneaux actuels de l'assistant franchisé deviennent des sections de ces étapes.**
   DIP (stage 7) = générer le DIP et ses annexes, remise, DIP signé / scan · Bail (8) = délai de 31 jours, bail ·
   Signature (9) = contrat et documents de la chaîne, contrat signé, countdown, PIN et accès à l'app. L'étape en
   cours = celle de la fiche ; « Valider l'étape » est en pied de chaque étape.
2. **Bail** : le countdown n'existe qu'à la signature ; le panneau Bail lit le bail de l'emplacement (bloc « Bail
   commercial », `GET /baux`), le cadre de bail (annexe 10) et les cases de l'étape — pas les points du countdown.
3. **Éléments internes de la fiche partagés, sans changer la fiche** : le panneau « Que s'est-il passé ? » (issue,
   relance), la carte « À cocher » (`CarteACocher`, mot, montant, résumé) et la saisie d'une note / d'un rappel sont
   sortis de `FicheCandidat.tsx` en composants réutilisés par la fiche ET les assistants (même code, même
   comportement à l'écran de la fiche).
4. **Formation — nouvelle règle (client, 12 déc. 2026 : « Bloquer la validation »)** : l'étape dont le nom contient
   « formation » ne se valide pas tant que chaque bloc de phase pré-ouverture n'est pas validé et signé par son
   formateur et que ses compétences bloquantes ne sont pas réussies. Une règle `formation` de plus dans
   `guides_regles` (vraie par défaut, réglable avec les autres dans Pack et examen), lue par `gd_etat`
   (`formation` : blocs pré-ouverture validés / total, blocs manquants) et par `raisonGuides(…, 'formation')` →
   `bloqueFeuille` : elle vaut sur la fiche ET dans l'assistant (une seule règle).

## Contraintes

Design system (Gotham UI 400, jetons, rectangles 6/8/12 px, badges en colonnes fixes, pas de texte d'aide) ;
couches au-dessus de 230 ; Échap une couche à la fois ; téléphone : plein écran, frise en ligne qui défile.

## Laissé au constructeur

Découpage des fichiers (un `AssistantCandidat.tsx`, panneaux dans `AssistantContrat.tsx` ou à part), libellés exacts,
ordre des cartes à l'intérieur d'un panneau.
