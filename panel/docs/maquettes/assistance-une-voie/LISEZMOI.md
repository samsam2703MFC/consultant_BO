# Une seule voie vers le bureau — doublon 1 de l'audit du 03/12/2026

**Statut : codé** (03/12/2026). Sam : « Une seule voie (Recommandé) ». Audit : `panel/docs/audit-doublons-2026-12-03.md`.

## Le doublon

Deux formulaires créaient la même demande TF Buddy (`POST /cases`) :

- « ✉ Demande au bureau », dans la fenêtre de l'Assistant IA (15/11/2026, `consultant/src/helpdesk.php`) : urgent,
  passage du consultant, photos, la ligne de suivi du consultant (`con_hdk_demande`), le SMS au bureau ;
- Se former et aide › Assistance › Mes demandes (module 11, `panel/src/assistance_tfb.php`) : contexte, réunion, pièces
  jointes, mais **sans** le suivi du consultant — une demande faite là échappait au cockpit consultant.

## Après

1. **Une voie** : Mes demandes part par le helpdesk (`hdkPreparer` : sujet, titre, demande, urgent, passage, 4 photos
   réduites ; `hdkSuivre` : `con_hdk_demande`, SMS au bureau, journal). Le compte qui crée la demande : celui du magasin
   s'il est connecté (et le bon), sinon celui du cockpit — comme le helpdesk le faisait.
2. **Un écran** : « ✉ Demande au bureau » (Opérationnel, Contrôle au téléphone, Mon équipe, l'Assistant IA) ouvre
   Assistance › Mes demandes — la liste s'il y a des demandes ouvertes, sinon une nouvelle demande. La fenêtre de
   l'assistant n'a plus de formulaire. Le nombre de demandes ouvertes reste sur les boutons (`GET /helpdesk/magasin`).
3. **Le suivi du consultant dans la liste** (colonne Suivi, et la fiche) : « Urgente », « Réponse prévue d'ici le … »,
   « Reprise à la visite du … », « Réponse du siège ».
4. **Sans compte du magasin** : Mes demandes se lit (`GET /shops/{s}/cases`, la demande d'un autre magasin écartée) et
   s'écrit avec le compte du cockpit ; la fiche vient de la liste ; les pièces jointes (PDF, vidéo) demandent le compte
   du magasin. Un jeton d'un autre magasin reste refusé, sans repli sur le cockpit.
5. **Au téléphone** : l'Assistance s'ouvre en une colonne (une demande est une carte).

Les photos (JPEG, PNG, WebP) partent par le helpdesk (gardées au cockpit, liens dans le texte, vues par le consultant) ;
un PDF, un GIF ou une vidéo se joint ensuite dans TF Buddy (compte du magasin).

## Captures

`capturer.cjs` (avant : le site du commit précédent ; après : celui d'aujourd'hui ; le banc `assistance_sim.php` et le
helpdesk du banc, **personnes fictives**) : `avant-1-demande-au-bureau`, `avant-2-assistance-nouvelle`,
`apres-1-mes-demandes-cockpit`, `apres-2-nouvelle-demande`, `apres-3-envoyee-urgente`, `apres-4-fiche-suivi`,
`apres-5-telephone`.

Tests : `php panel/bin/tests_assistance.php` (la voie unique : compte du cockpit, compte du magasin, autre magasin) et
`php consultant/bin/tests_helpdesk.php`.
