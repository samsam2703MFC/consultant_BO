/* La mise en commun du code (03/12/2026, audit des doublons, partie B) : aucun effet visible. Ce script ouvre chaque écran
 * des modules repris de TF Buddy dans le vrai dashboard (site assemblé servi en local), magasin 3, avec et sans le compte
 * TF Buddy du magasin ; les routes des modules vont au banc (TF Buddy simulé, données FICTIVES), le reste est lu en
 * production en GET seulement (toute autre écriture est refusée ici, jamais envoyée). Il vérifie : aucune erreur de page
 * ni de console, le contenu principal affiché. Avec --empreintes, il garde le HTML de chaque écran ; avec --comparer, il
 * le compare à celui d'avant la mise en commun (le même HTML, au caractère près, sinon la différence est montrée).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8140 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8141 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/mise-en-commun/verifier.cjs [--empreintes avant.json] [--comparer avant.json] [--photos dossier]
 *     [--seuls <motif des noms d'écran>] */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs');
const path = require('path');
const arg = n => { const i = process.argv.indexOf(n); return i > 0 ? process.argv[i + 1] : null; };
const EMP = arg('--empreintes'), CMP = arg('--comparer'), PHOTOS = arg('--photos'), SEULS = arg('--seuls') ? new RegExp(arg('--seuls')) : null;
const SITE = 'http://127.0.0.1:8140', BANC_H = 'http://127.0.0.1:8141', PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = BANC_H + '/api/cockpit';
const RAZ = ['achats', 'caisse', 'factures', 'produits', 'production', 'preparation', 'personnel', 'boutique', 'campagnes', 'assistance', 'redevances', 'reglages', 'barre', 'livraison', 'hors-zone'];
const VERS_BANC = /^\/(dashboard\/(achats|tfb|caisse|factures|produits|production|preparation|commandes|rapports|personnel|taches\/retard|equipe|boutique|campagnes|supports|assistance|redevances|reglages|barre|clients|livraison|bureaux-dev)|fournisseurs\/reclamations\?|helpdesk\/magasin)/;
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';

/* Les écrans : [nom, adresse (après ?shop=3&), l'élément du module, un geste avant la lecture (facultatif)]. */
const onglet = v => async p => { await p.click(`[data-act="onglet"][data-v="${v}"]`); };
const ECRANS = [
  ['achats-matieres', 'vue=matieres', '.ach-module'],
  ['achats-tarifs', 'vue=matieres', '.ach-module', onglet('tarifs')],
  ['achats-fournisseurs', 'vue=matieres', '.ach-module', onglet('fournisseurs')],
  ['achats-cmd-cours', 'vue=cmdfour', '.ach-module'],
  ['achats-cmd-nouvelle', 'vue=cmdfour', '.ach-module', onglet('nouvelle')],
  ['achats-cmd-recues', 'vue=cmdfour', '.ach-module', onglet('recues')],
  ['achats-cmd-demandes', 'vue=cmdfour', '.ach-module', onglet('demandes')],
  ['achats-stock', 'vue=stock', '.ach-module'],
  ['achats-inventaire', 'vue=stock', '.ach-module', onglet('inventaire')],
  ['achats-historique', 'vue=stock', '.ach-module', onglet('historique')],
  ['achats-hors', 'vue=reclamation&rc=hors', '.ach-module'],
  ['caisse-tickets', 'vue=caisse&ca=tickets', '.cai-module'],
  ['caisse-corrections', 'vue=caisse&ca=corrections', '.cai-module'],
  ['caisse-controle', 'vue=caisse&ca=controle', '.cai-module'],
  ['factures-afacturer', 'vue=factures&fa=afacturer', '.fac-module'],
  ['factures-emises', 'vue=factures&fa=emises', '.fac-module'],
  ['factures-differes', 'vue=factures&fa=differes', '.fac-module'],
  ['factures-documents', 'vue=factures&fa=documents', '.fac-module'],
  ['factures-peppol', 'vue=factures&fa=peppol', '.fac-module'],
  ['produits-tarifs', 'vue=produits&pr=tarifs', '.pdt-module'],
  ['produits-caisse', 'vue=produits&pr=caisse', '.pdt-module'],
  ['produits-periodes', 'vue=produits&pr=periodes', '.pdt-module'],
  ['produits-stock', 'vue=produits&pr=stock', '.pdt-module'],
  ['produits-pertes', 'vue=produits&pr=pertes', '.pdt-module'],
  ['production-modele', 'vue=production&pf=modele', '.ptf-module'],
  ['production-retours', 'vue=production&pf=retours', '.ptf-module'],
  ['commandes-preparation', 'vue=commandes', '.prp-module', async p => { await p.click('[data-act="vue"][data-v="preparation"]'); }],
  ['rapports-jour', 'vue=rapports&rp=jour', '.rpt-module'],
  ['rapports-mois', 'vue=rapports&rp=mois', '.rpt-module'],
  ['rapports-periode', 'vue=rapports&rp=periode', '.rpt-module'],
  ['rapports-marge', 'vue=rapports&rp=marge', '.rpt-module'],
  ['rapports-objectifs', 'vue=rapports&rp=objectifs', '.rpt-module'],
  ['personnel-nouvelle', 'vue=taches', '.pst-mod', async p => { await p.evaluate(() => window.DashPersonnel.nouvelle(3, '../api/cockpit', () => null)); }],
  ['boutique-reglages', 'vue=boutique&bo=reglages', '.btq-module'],
  ['boutique-paiements', 'vue=boutique&bo=paiements', '.btq-module'],
  ['campagnes', 'vue=marketing&mk=campagnes', '.cpg-module'],
  ['supports', 'vue=catalogue&ct=supports', '.cpg-module'],
  ['assistance-demandes', 'vue=assistance&as=demandes', '.ast-module'],
  ['assistance-reseau', 'vue=assistance&as=reseau', '.ast-module'],
  ['assistance-consultants', 'vue=assistance&as=consultants', '.ast-module'],
  ['assistance-reunions', 'vue=assistance&as=reunions', '.ast-module'],
  ['redevances', 'vue=redevances', '.red-module'],
  ['reglages-appareils', 'vue=reglages&rg=appareils', '.rgl-module'],
  ['reglages-etiquettes', 'vue=reglages&rg=etiquettes', '.rgl-module'],
  ['reglages-vente', 'vue=reglages&rg=vente', '.rgl-module'],
  ['reglages-modeles', 'vue=reglages&rg=modeles', '.rgl-module'],
  ['reglages-profil', 'vue=reglages&rg=profil', '.rgl-module'],
  ['reglages-abonnement', 'vue=reglages&rg=abonnement', '.rgl-module'],
  ['barre-notifications', 'vue=ops', '.bar-pan', async p => { await p.click('[data-bar="n"]'); }],
  ['barre-recherche', 'vue=ops', '.bar-pan', async p => { await p.click('[data-bar="r"]'); await p.waitForSelector('#bar-q'); await p.keyboard.type('lam'); }],
  ['livraison-tournees', 'vue=tournees', '.lv-module'],
  ['livraison-sites', 'vue=sites', '.lv-module'],
  ['livraison-membres', 'vue=membres', '.lv-module'],
];

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  for (const r of RAZ) { await fetch(BANC_H + '/banc/' + r + '-raz').catch(() => null); }
  const err = [], vu = {}, avant = CMP ? JSON.parse(fs.readFileSync(CMP, 'utf8')) : null, diffs = [];
  const contexte = async connecte => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
    if (connecte) {
      await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: 'banc-r0', expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
    }
    await ctx.route('**/api/cockpit/**', async r => {
      const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
      if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
      const banc = VERS_BANC.test(pa);
      // Jamais d'écriture vers la production : refusée ici. Les écritures du banc restent au banc.
      if (m !== 'GET' && !banc) { return r.fulfill({ status: 403, json: { error: 'vérification : lecture seule' } }); }
      try {
        const h = { 'Content-Type': 'application/json' }; const j = r.request().headers()['x-tfb-jeton']; if (j) { h['X-TFB-Jeton'] = j; }
        const res = await fetch((banc ? BANC : PROD) + pa, { method: m, headers: h, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(30000) });
        return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
      } catch (e) { return r.fulfill({ status: 504, json: { error: 'vérification : ' + e.message } }); }
    });
    return ctx;
  };
  for (const connecte of [true, false]) {
    const ctx = await contexte(connecte);
    for (const [nom, q, sel, geste] of ECRANS) {
      if (SEULS && !SEULS.test(nom)) { continue; }
      const cle = (connecte ? 'compte/' : 'sans-compte/') + nom;
      const p = await ctx.newPage();
      let enVol = 0;
      p.on('request', () => { enVol++; }); p.on('requestfinished', () => { enVol--; }); p.on('requestfailed', () => { enVol--; });
      p.on('pageerror', e => err.push(cle + ' : ' + e.message));
      p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) { err.push(cle + ' : console : ' + m.text()); } });
      const calme = async () => { for (let i = 0, q0 = 0; i < 300; i++) { await p.waitForTimeout(100); q0 = enVol <= 0 ? q0 + 1 : 0; if (q0 >= 8) { return; } } };
      try {
        await p.goto(SITE + '/dashboard/?shop=3&' + q, { waitUntil: 'domcontentloaded' });
        await p.waitForSelector('#db-rail', { timeout: 90000 });
        await calme();
        if (geste) { await geste(p); await calme(); }
        await p.waitForSelector(sel, { timeout: 60000 });
        await calme();
        const h = await p.$eval(sel, e => e.outerHTML);
        const texte = await p.$eval(sel, e => e.innerText.trim());
        if (!texte) { err.push(cle + ' : contenu vide'); }
        if (/Lecture[^\n]*…$/.test(texte) && texte.length < 60) { err.push(cle + ' : encore en lecture'); }
        vu[cle] = h;
        if (avant && avant[cle] !== undefined && avant[cle] !== h) {
          const a = avant[cle]; let i = 0; while (i < a.length && a[i] === h[i]) { i++; }
          diffs.push(cle + ' : diffère au caractère ' + i + '\n    avant : ' + a.slice(Math.max(0, i - 80), i + 120) + '\n    après : ' + h.slice(Math.max(0, i - 80), i + 120));
        }
        if (PHOTOS) { fs.mkdirSync(PHOTOS, { recursive: true }); await p.screenshot({ path: path.join(PHOTOS, cle.replace('/', '-') + '.png') }); }
        console.log('✓', cle, '(' + texte.length + ' caractères)');
      } catch (e) { err.push(cle + ' : ' + e.message.split('\n')[0]); console.log('✗', cle); }
      await p.close();
    }
    await ctx.close();
  }
  if (EMP) { fs.writeFileSync(EMP, JSON.stringify(vu, null, 1)); }
  if (avant) { console.log(diffs.length ? 'DIFFÉRENCES (' + diffs.length + ') :\n' + diffs.join('\n') : 'même HTML qu’avant sur ' + Object.keys(vu).filter(k => k in avant).length + ' écrans'); }
  console.log(err.length ? 'ERREURS (' + err.length + ') :\n' + err.join('\n') : 'aucune erreur de page ni de console');
  await b.close();
  process.exit(err.length || diffs.length ? 1 : 0);
})();
