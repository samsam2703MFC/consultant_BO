# 19 · Banc › Clients et Offres : le banc garde toutes les écritures

**Codé le 05/12/2026 : variante A** (le banc seul, `panel/docs/maquettes/clients-panel/banc/` : `clients_sim.php:68`
`bancCliUn`, `:75` `bancCliProfil`, `:82` `bancCliListe`, `:92` `bancCliCherche`, `:103` `bancCliCree`, les routes à
`:153-196` ; `offres_sim.php:12` `bancOffNote`, `:21` `bancOffAvecClient` ; `factures_sim.php:347` ; `banc.php:362` ;
`decisions-audit/08-offre-retrait-null/capturer.cjs:23`).

- Le prototype tel quel. En plus : `bancCliEtat` (`clients_sim.php:53`) lit aussi un état écrit avant la décision
  (sans `crees`, `profils`, `n`) ; dans `banc.php`, les réponses « fait » toutes prêtes des écritures sont retirées
  (créer : ids 1999 et 2999 ; `PATCH /shops/3/clients/{id}` ; `/clients/{id}`).
- Le journal `banc-offres-ecrit.json` est une liste ; `08-offre-retrait-null/capturer.cjs` en lit le dernier élément.
- Tests : `php panel/bin/tests_clients.php` (9 vérifications « le banc : … », `:499`, dans un dossier temporaire à lui).
- Capture : `capturer.cjs code` → `code.png` (9 relues sur 9), `code-offres.png`, `releve-code.json`.
- Relancés sur ce banc, sans erreur : `08-offre-retrait-null`, `07-delai-paiement` (`code`), `reprise-clients`
  (`capturer.cjs apres`, `capturer-lot4.cjs apres`), `offres-agent-commercial` (ses offres semées prennent le nom du
  banc des clients quand le numéro du client y existe : 805, 1007…). `clients-panel/banc/voir.cjs` : 3 étapes sur 9
  passent, les mêmes avant et après (le script est plus vieux que l'écran).

**Décision de Sam.** `| 19 | 6 | A8, le banc garde toutes les écritures des clients et des offres | oui |`

**Aujourd'hui** (`avant.png`, `offres-avant.png`, `releve-avant.json`). A8 (`audit-complet-2026-12-05/6-clients-offres-livraison.md:541-543`) : le
TF Buddy simulé répond « ok » sans garder. `capturer.cjs avant` écrit neuf fois par les vraies routes du cockpit (compte
fictif du magasin), puis relit ce que l'écran relirait. **Une relecture sur neuf** :

| Écriture (route TF Buddy) | Où se relit | Relu |
|---|---|---|
| Créer « Zoé Fictive » (`POST /shops/3/clients`) | Particuliers | aucun : id 1999 rendu, rien gardé (`banc.php:353`) |
| Créer « Traiteur Exemple SRL » (`POST /shops/3/clients` + TVA) | Entreprises | absente : id 2999 (`:353`) |
| Profil C · 900 € (`PATCH /shops/3/clients/800`) | Fiche | A · 2 500 € : « ok » sans garder (`:354-358`) |
| Remise 7,5 % (`PATCH /panel/shops/3/b2b/clients/800`) | Fiche | 5 % : gardée (`clients_sim.php:130`), mais la fiche B2B (`factures_sim.php:342-345`) ne la lit pas |
| E-mail de 800 (`PATCH /clients/800`) | Fiche | l'ancien, pour la même raison (`clients_sim.php:120`) |
| E-mail du particulier 1003 | Fiche | gardé (le seul) |
| Offre pour Zoé (`POST /offers`, `id_client`) | Offres | « sans client » : `client` n'est pas refait depuis `id_client` (`offres_sim.php:42-47`) |
| Offre 412 → Traiteur (`PATCH /offers/412`) | Offres | « Centre de formation Horizon » (`:55-61`) |
| Les deux écritures d'offres | `banc-offres-ecrit.json` | une : chaque écriture écrase la précédente (`:46`, `:52`, `:59`) |

**Proposé** (`apres.png`, `offres-apres.png`, `releve-apres.json`, `planche.png`). Le prototype `prototype.diff` (224
lignes, hors commit, ne touche que le banc) donne **neuf relectures sur neuf**.

- `clients_sim.php`, dans l'état `banc-clients.json` : `crees`, `profils`, `n` (les nouveaux clients numérotés à partir
  de 3000). Fonctions : `bancCliUn`, `bancCliProfil`, `bancCliListe`, `bancCliCherche`, `bancCliCree`. Routes :
  - `POST /shops/3/clients` : retrouve le client par TVA ou téléphone, sinon le crée (201) ;
  - `vat-lookup` : `client_exists` quand la société est déjà là ;
  - `PATCH /shops/3/clients/{id}` : le profil est gardé ;
  - les listes `GET /shops/3/clients` comprennent les créés, avec leur remise et leur profil ;
  - pour le seul jeton du magasin (utiles au point 20) : `POST /panel/shops/3/b2b/clients`, `…/vat-lookup` et
    `…/{id}/profile`.
- `factures_sim.php` : la fiche B2B fusionne l'état des clients (champs, remise, profil).
- `offres_sim.php` :
  - `bancOffNote` ajoute chaque écriture au journal `banc-offres-ecrit.json`, qui devient une liste ;
  - `bancOffAvecClient` refait `client` depuis `id_client`, en lisant le banc des clients : un seul nom par client.
- Le journal :
  - **A, recommandée** (le prototype) : une liste dans le même fichier. `decisions-audit/08-offre-retrait-null/capturer.cjs:23`
    lit `[méthode, corps]` ; il faut lui faire lire le dernier élément (une ligne).
  - B : garder `banc-offres-ecrit.json` (la dernière écriture) et ajouter `banc-offres-journal.json`. Rien d'autre ne
    change, mais il y a deux fichiers pour la même chose.

**À coder.** Le banc seul : `panel/docs/maquettes/clients-panel/banc/clients_sim.php`, `offres_sim.php`,
`factures_sim.php` (le contenu de `prototype.diff`). Puis retirer les réponses en dur des écritures dans `banc.php` (`:353`, ids
1999 / 2999 ; le « ok » du `PATCH` à `:357`), qui ne sont plus atteintes, et adapter `08-offre-retrait-null/capturer.cjs:23`. Rien dans le produit, rien vers TF Buddy.

**Tests.** `capturer.cjs avant|apres|planche` (le même `TMPDIR`, voir son en-tête) : 1/9 puis 9/9. À relancer ensuite :
les captures qui écrivent des clients ou des offres au banc (`08-offre-retrait-null`, `clients-panel/banc/voir.cjs`),
`php panel/bin/tests_clients*.php` et `php panel/bin/tests_offres_agent.php` doivent rester verts.

**Incertain.**

- Un nom par client : l'offre 411 (client 1003) affiche « LAURA GILLES », le nom du banc des clients, au lieu de
  « Laura Martin », celui d'avant dans `offres_sim`. Les captures qui montrent ce nom changent.
- Le vrai TF Buddy refait-il `client` depuis `id_client` dans `GET /shops/{id}/offers` ? Le banc le suppose.
- L'identifiant d'une société déjà là (`client_exists`) a la forme choisie par le banc ; la vraie n'est pas décrite
  (voir le point 20).
- Les numéros des créés partent de 3000. Un `raz` (`/banc/clients-raz`, `/banc/offres-raz`) remet tout à zéro, comme
  aujourd'hui.
