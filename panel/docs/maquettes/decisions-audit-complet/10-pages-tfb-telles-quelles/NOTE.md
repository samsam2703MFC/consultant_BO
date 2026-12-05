# 10 · Rapport du mois (PDF) : dire que les pages de transfert sont restées celles de TF Buddy

**Codé le 05/12/2026 : variante B** (`panel/src/rapport_transferts.php:218` `rtrRefaire` : `string|false|null` ;
`panel/src/doc_magasin.php:439` `X-Document: tel-quel` ; `panel/public/dashboard/doc.js:71`, `:102`, `:120` ; le banc :
`panel/docs/maquettes/clients-panel/banc/rapports_sim.php:316`, `:349`).

- `rtrRefaire` rend `false` quand il a trouvé des pages de transfert et les a laissées, `null` sans page ; `dmOriginal`
  pose alors `X-Document: tel-quel` ; l'aperçu écrit « original TF Buddy, pages de transfert telles quelles ».
- Le banc sert les trois cas selon le mois : octobre 2026 refait, novembre 2026 tel quel (un centime de trop), les
  autres mois sans page de transfert (le modèle de `pieces.php`).
- Tests : `tests_rapport_transferts` (43 ok : les deux attentes passées à `false`, l'en-tête dans `dmOriginal`),
  `tests_documents` (le cas `tel-quel` de `doc.js` dans node, et « sans » qui ne le dit pas).
- Captures au banc, rien de réécrit (`ETAPE=code node capturer.cjs`) : `code.png` (novembre, cadrage d'`apres-B.png`),
  `code-sans.png`, `code-refait.png`, `code-entetes.png`.
- Toujours incertain : au téléphone la mention n'est pas vue ; sans `pdftotext`, pas d'en-tête ; aucun vrai PDF vu.

**Décision de Sam.** `| 10 | 3 | A5, « pages de TF Buddy telles quelles » | oui |`

**Aujourd'hui.** Le cockpit refait au gabarit les pages « Document de transfert » du PDF du mois (`rtrRefaire`,
`panel/src/rapport_transferts.php`), appelé par `dmOriginal` (`panel/src/doc_magasin.php:427`) pour `mois-pdf`,
`reports-sortantes` et `reports-entrantes` (`ep_rapports_document`, `panel/src/rapports_tfb.php:587`). `rtrRefaire` rend
`null` dans tous les cas où il ne refait rien, sans dire pourquoi. `dmOriginal` ne pose `X-Document: refait` que si les
pages sont refaites. L'aperçu (`charger` et `rendre`, `panel/public/dashboard/doc.js`) écrit sous le titre :

| Cas | `X-Document` | Sous le titre |
|---|---|---|
| Pages de transfert refaites | `refait` | `Rapport-du-mois_2026-11.pdf` |
| Pages laissées telles quelles (garde-fou) | aucun | `Rapport-du-mois_2026-11.pdf · original TF Buddy` |
| Pas de page de transfert ce mois-là | aucun | `Rapport-du-mois_2026-11.pdf · original TF Buddy` |

Les deux derniers cas ne se distinguent pas (`avant.png`, `avant-sans.png`, `entetes-avant.png`). La mention « original
TF Buddy » date du correctif B8 de la part 4 ; la page Rapports dit déjà « Les rapports de TF Buddy, tels quels ».

**Proposé.** Le serveur pose `X-Document: tel-quel` quand il a trouvé des pages de transfert et les a laissées
(`entetes-apres.png`). L'aperçu le lit et l'écrit sous le titre, dans la ligne grise qui existe (11 px,
`--color-text-muted`), sans bascule ni bouton de plus. Les deux autres cas ne changent pas. Deux jeux de mots :

- **A** (`apres-A.png`) : `Rapport-du-mois_2026-11.pdf · pages de TF Buddy telles quelles`. Les mots de la décision, à
  la place de « original TF Buddy ».
- **B, recommandé** (`apres-B.png`) : `Rapport-du-mois_2026-11.pdf · original TF Buddy, pages de transfert telles quelles`.
  « original TF Buddy » reste vrai (tout le PDF est celui de TF Buddy) et garde le même sens que partout ailleurs ; la
  suite ne paraît que dans ce cas et nomme les pages par le titre qu'elles portent dans le PDF (« Document de
  transfert »). Avec A, deux mentions presque synonymes disent deux cas différents.

**À coder.**
- `rtrRefaire` : `null` tant qu'aucune page de transfert n'est trouvée (pas un PDF, outil absent, mois sans report) ;
  `false` dès qu'une page est trouvée mais non refaite (lignes qui ne retombent pas sur les totaux, page de caisse
  mêlée, rendu ou assemblage raté). Type de retour `string|false|null`.
- `dmOriginal` : `elseif ($neuf === false) { header('X-Document: tel-quel'); }`.
- `doc.js` : `st.telQuel` lu dans `charger` (remis à zéro dans `ouvrir`), les mots dans `rendre`. La règle
  `st.seulOriginal` ne bouge pas : « tel-quel » n'est ni « compose » ni « refait ».
- Aucune route de TF Buddy de plus : la même lecture (`reports/sales/monthly/new`,
  `…/invoice-period-transfers/document`), avec le compte du magasin comme aujourd'hui. Rien n'est gardé.
- Prototype (variante B), essayé puis retiré de l'arbre :
  `/tmp/claude-0/-home-user/895476bd-e575-56fb-b7af-df52e4381a69/scratchpad/dec-tmp/p3/prototype-10.diff`. Avec lui, le
  vrai code rend les trois en-têtes et les trois mentions de la planche.

**Tests.**
- `panel/bin/tests_rapport_transferts.php` : deux attentes passent de `null` à `false` (« une ligne de plus que les
  totaux », « un rendu qui échoue ») ; « sans page de transfert » et « pas un PDF » restent `null`. Avec le prototype :
  40 ok, ces 2 KO.
- Le banc ne sert qu'un PDF sans page de transfert (`bancRptBinaire`, `rapports_sim.php`). Lui faire servir les trois
  cas selon le mois, sur le modèle de `pieces.php` de ce dossier (le vrai `dmOriginal` devant trois PDF fictifs).
- `panel/bin/tests_documents.php` joue déjà `doc.js` dans node (B8, ligne 243) : y ajouter le cas
  `X-Document: tel-quel` (la mention, pas de bascule « Original TF Buddy ») à côté de « sans », « compose », « refait ».

**Incertain.**
- Au téléphone (moins de 700 px), le PDF s'ouvre sans l'aperçu : la mention n'y paraît pas.
- Si `pdfinfo` ou `pdftotext` manque au serveur, le cockpit ne sait pas si le PDF a des pages de transfert : pas
  d'en-tête, « original TF Buddy » seul. Pour `reports-sortantes` et `reports-entrantes`, tout le document est une page
  de transfert : on pourrait y dire « tel-quel » même sans outil. Non maquetté.
- Le cas « tel quel » n'a pas été vu sur un vrai PDF depuis le correctif B4 (espaces des milliers). Les PDF des
  captures sont fabriqués (`pieces.php`), pas ceux de TF Buddy.
- Les captures : la réponse du document vient de `pieces.php` par une route réécrite, parce que le banc n'a pas de
  page de transfert. L'après est le texte récrit dans la page par `capturer.cjs`.
