# 01 · Mois : un lien « ventes du mois corrigées plus tard » (audit du 04/12/2026, part 1, point 4 bis)

**Fait le 04/12/2026 : option B** (`panel/public/dashboard/rapports.js:255`, `:469` ; `caisse.js:59`, `:268-272`, `:464`, `:561`) ; test `panel/bin/tests_caisse.php:385` ; `code.png`, `code-caisse.png` (`node capturer.cjs code`).

**La question.** Rapports › Mois mène déjà aux corrections *faites* ce mois-là ; faut-il aussi un lien vers les *ventes* de ce mois corrigées plus tard, dans Caisse › Corrections ?

**Le panel TF Buddy.** Un bouton « Ouvrir les corrections filtrées » dans l'en-tête de la carte des corrections ultérieures (`views/report/sale/monthly.twig:123`), toujours là, qui ouvre la liste par date de vente du mois entier (`:318`, `sale_from` / `sale_to`) : les corrections du jour même y sont aussi.

**Les options** (`planche.png`). Le lien sous le titre « Corrections faites plus tard », seulement s'il y en a (la règle des autres liens, voir 03). Ce qu'il ouvre :
- **A** : toutes les corrections des ventes du mois, comme le panel (au banc, décembre : 3, dont une du jour même) ;
- **B** : seulement celles faites un autre jour que la vente, le nombre du bloc du Mois (2) ; « ‹ toutes » revient à A.

**Recommandation : B.** Le lien promet « corrigées plus tard » ; A ouvrirait une liste plus longue que le bloc d'où l'on vient. B reprend le motif déjà en place pour le Jour (`cJour` : « Les corrections faites le … : n. ‹ tout … »). Le serveur sait déjà filtrer par date de vente (`selon=vente`, `panel/src/caisse.php:541-563`) : rien à y changer.

**Le plan de code** (deux fichiers JS, rien au serveur).
- `rapports.js:253` (`blocTard`) : sous le titre, si `T.lignes.length && st.aller`, `<p class="cai-aide rpt-lien">` avec `data-act="corr-tard"` ; `:465` : `case 'corr-tard'` → `aller('caisse', {onglet: 'corrections', mois: st.mois, selon: 'vente', tard: true})`.
- `caisse.js:549-552` (intention) : `cSelon: it.selon === 'vente' ? 'vente' : ''` (aujourd'hui remis à vide) et `cTard: cSelon === 'vente' && !!it.tard` ; `:59` : `cTard: false`.
- `caisse.js:263-268` (`pageCorrections`) : avec `cTard`, ne garder que `le` (jour) > `venteLe` (jour), la ligne « Les ventes de {mois} corrigées plus tard : n. ‹ toutes les corrections des ventes de {mois} » ; `:457` (`c-tout`) remet aussi `cTard` à faux, comme les changements de mois, de période et de « Selon la date » (`:497`, `:509`, `:517`).
- Test, dans `panel/bin/tests_caisse.php`, à la manière de `tests_achats.php:176` (node sur le vrai `caisse.js`, `window` et `fetch` simulés) : l'intention `{selon: 'vente', tard: true}` part en `selon=vente` vers `/dashboard/caisse/corrections`, et seules les corrections faites un autre jour que la vente restent. `node --check` des deux fichiers.

**Incertain.** La liste de Caisse lit au plus 100 corrections (`caisse.php:563`, `per_page`) : au-delà, B en montrerait moins que le bloc (jamais vu : 3 en novembre au magasin 3). « Plus tard » de TF Buddy (`original-period-later-corrections`) est compté après la fin du jour de la vente : supposé égal à « un autre jour », non vérifié en direct (401 au compte du cockpit, il faut celui du magasin).

Captures : banc `127.0.0.1:8761`, données fictives, `deviceScaleFactor: 1` ; le « après » est l'écran réel modifié dans la page (`capturer.cjs`). Caisse A est l'écran réel avec « Selon la date : ventes de la période ».
