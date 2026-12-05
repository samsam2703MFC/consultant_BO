# Formations et suivi : les manuels à feuilleter (05/12/2026)

Sam, sur `?vue=formation` : « rajouter dans un onglet ou une icône qui donne les manuels à feuilleter ».

Le catalogue des manuels existe (`formation/public/formation/catalogue/`, servi à `/formation/catalogue/` : six manuels,
chacun feuilleté page par page ou enregistré en PDF). La page Formations et suivi n'y mène que de loin : « Feuilleter dans
le catalogue ↗ », au fond de l'aperçu d'un résultat de la méga-barre.

| | Image | Ce qui change |
|---|---|---|
| Avant | `avant.png` | aucune entrée directe vers les manuels |
| A, une icône | `apres-a.png` | un bouton « Manuels à feuilleter » (livre ouvert) en haut à gauche ; un clic ouvre le catalogue des manuels dans un nouvel onglet du navigateur |
| B, un onglet | `apres-b-formation.png`, `apres-b-manuels.png` | deux onglets de page (design system §7.7) : « Formation » (la page d'aujourd'hui) et « Manuels à feuilleter » (les six couvertures ; « Feuilleter » ouvre le manuel page par page, « PDF » l'enregistre) |

`planche.png` : les quatre côte à côte. Données fictives (« Magasin démo », la fausse API des vidéos).

Les couvertures de B sont celles du catalogue (mêmes titres, couleurs et illustrations), sans la tranche sombre du bord
gauche : pas de bande sur le bord d'une vignette (`docs/DESIGN_SYSTEM.md` §2).

Validé le 05/12/2026 : « B, un onglet », et « oui, ouvrir en lecture » pour l'accès des magasins.

## L'accès des magasins : corrigé après la validation

La question posée à Sam disait qu'un magasin connecté ne peut pas feuilleter aujourd'hui. C'est vrai du code de la garde,
pas du serveur en ligne : l'accès y est **ouvert** depuis le 13/11/2026 (`shared/bin/deploy.sh` : `acces` vaut « ouvert »
sauf `COCKPIT_ACCES=console`), sans session, et tout le catalogue s'y lit déjà. Le blocage ne vaut que le jour où la
connexion est remise : le catalogue lit `GET /formation/sop/liste`, `/formation/sop/fiche/{id}`, `/formation/ref` et
`/formation/v25`, et aucune n'était dans `ACCES_FRANCHISE` (403 « réservé au siège » ; seules les Fiches techniques et la
Médiathèque s'ouvraient, E20 de l'audit de la reprise).

Ce qui est fait pour ce jour-là, et qui ne change rien tant que l'accès est ouvert :

- `ACCES_FRANCHISE_LECTURE` (`shared/src/acces.php`) : ces quatre lectures, en GET seulement et chemin entier — les mêmes
  chemins portent les écritures du siège (`PUT /formation/sop/fiche/{id}`, `PUT /formation/ref/…`).
- La vue du magasin (`foPourMagasin`, `formation/src/sop.php`) : la liste sans brouillon, sans formation continue pas
  publiée, sans la progression du réseau ni l'auteur ; un document sans ses versions, sa source ni son auteur (un
  brouillon : 404) ; le référentiel sans le détail de l'atelier, sans brouillon, sans les manques, sans l'adresse du CRM.
- Restent au siège : le PDF d'un document, ses versions, `/formation/sop/competences` (les taux par magasin) et
  `/formation/referentiel` (le panel). Dans le Manuel du réseau, les pages des postes se dessinent sans eux (niveaux du
  panel et SOP par compétence en moins).

## Code

- `panel/public/dashboard/formation.js` (v3) et `formation.css` : les deux onglets de page (`.page-tabs`, §7.7) et la
  grille des couvertures (`MANUELS` : mêmes clés, titres, couleurs et illustrations que le catalogue). « Feuilleter »
  et la couverture ouvrent `../formation/catalogue/#/m/<cle>`, « PDF » `…/imprimer`, dans un autre onglet du navigateur.
  Une formation ouverte n'a pas d'onglets. Au téléphone : deux colonnes.
- **Sept couvertures, pas six** : pendant ce travail, le catalogue a reçu « L'équipe IA » (05/12/2026). L'onglet la
  dessine aussi, après les six de la maquette : quatre portraits d'agents à la place de l'illustration de la marque,
  comme sa couverture au catalogue (`robots`, lus dans `/trooper/metiers/`, là où le dashboard lit ses agents). Sept
  sur une rangée à l'ordinateur (quatre par rangée sous 1380 px de large).
- `panel/public/dashboard/dashboard.js` : `?fo=manuels` (`S.fcOng`), et « Manuels à feuilleter » dans la case « Aller à une
  page… » (`RQ_ONGLETS`).
- Tests : `php formation/bin/tests_manuels_magasin.php` (la garde, la vue du magasin, et le dashboard qui dessine les
  manuels du catalogue : un manuel ajouté au catalogue sans l'être au dashboard fait échouer le test).
- Au navigateur, sur le vrai code (fausse API des vidéos) : `node panel/docs/maquettes/formation-manuels/capturer.cjs code`
  — 31 vérifications, `code-formation.png`, `code-manuels.png`, `code-telephone.png`.
- Pas vérifié : le feuilletage avec une vraie session de magasin (pas de serveur joignable d'ici, et l'accès en ligne est
  ouvert). La vidéo d'instruction de l'accueil (`22-01-accueil`) montre la page sans onglets : à retourner.

Refaire les captures : l'en-tête de `capturer.cjs` (celles d'avant et d'après ne se refont plus telles quelles : la page a ses onglets).
