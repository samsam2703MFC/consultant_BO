/* Reprise Produits et Production, lot 4 (le confort de l'audit C, 04/12/2026) : les captures avant / après, au banc (TF
 * Buddy simulé, données FICTIVES ; aucune écriture vers TF Buddy ni vers le cockpit de production).
 *   - après : le banc de ce dépôt   TMPDIR=<ap> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8531 panel/docs/maquettes/clients-panel/banc/banc.php
 *   - avant : le même banc lancé depuis le code de départ du lot 4 (git archive 0195dc5f8) avec les simulateurs du lot 4
 *             (banc.php, produits_sim.php, production_sim.php, concurrents_sim.php), sur 127.0.0.1:8532.
 * Chaque écran est monté seul, comme le dashboard le monte (DashProduits.racine, DashProdTfb.racine), le compte TF Buddy du
 * magasin connecté (jeton du banc). Les photos de recette (hôte https fictif photos.banc.test) sont une image du banc.
 *   node panel/docs/maquettes/reprise-produits/capturer-lot4.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname;
const AP = 8531, AV = 8532;
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57, sub: 57 }) + '.banc-magasin';
const PHOTO = `<svg xmlns="http://www.w3.org/2000/svg" width="320" height="240"><rect width="320" height="240" fill="#E9DFD0"/><circle cx="160" cy="120" r="64" fill="#D9A566"/><text x="160" y="226" font-family="sans-serif" font-size="14" text-anchor="middle" fill="#6B5A48">photo du banc (fictive)</text></svg>`;

const harnais = mod => `<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>Banc</title>
<link rel="stylesheet" href="/assets/ds/global.css"><link rel="stylesheet" href="/dashboard/dashboard.css"><link rel="stylesheet" href="/dashboard/caisse.css">
<link rel="stylesheet" href="/dashboard/produits.css"><link rel="stylesheet" href="/dashboard/production-tfb.css"><link rel="stylesheet" href="/dashboard/doc.css">
<style>body{margin:0;background:var(--bg,#F7F4EF)} main{max-width:1320px;margin:0 auto;padding:20px 28px 60px}</style></head>
<body><main id="ici"></main><script src="/dashboard/tfb-magasin.js"></script><script src="/dashboard/doc.js"></script><script src="/dashboard/${mod === 'produits' ? 'produits' : 'production-tfb'}.js"></script>
<script>const q = new URLSearchParams(location.search);
document.getElementById('ici').appendChild(${mod === 'produits' ? "window.DashProduits.racine('3', { apiBase: '/api/cockpit', onglet: q.get('o') || 'tarifs' })" : "window.DashProdTfb.racine('3', { apiBase: '/api/cockpit', onglet: q.get('o') || 'modele' })"});</script></body></html>`;

(async () => {
  for (const p of [AP, AV]) { await fetch(`http://127.0.0.1:${p}/banc/produits-raz`); await fetch(`http://127.0.0.1:${p}/banc/production-raz`); }
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const err = [];
  const contexte = async port => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
    await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
    await ctx.route(`http://127.0.0.1:${port}/banc/h-*.html*`, r => r.fulfill({ contentType: 'text/html', body: harnais(/h-produits/.test(r.request().url()) ? 'produits' : 'production') }));
    await ctx.route('https://photos.banc.test/**', r => r.fulfill({ contentType: 'image/svg+xml', body: PHOTO }));
    const p = await ctx.newPage();
    p.on('pageerror', e => err.push(port + ' ' + e.message));
    p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) { err.push(port + ' console : ' + m.text()); } });
    return p;
  };
  const photo = async (p, nom, plein) => { await p.waitForTimeout(400); await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!plein }); console.log('✓', nom); };
  const lu = async (p, mod) => { await p.waitForSelector(mod + ' .cai', { timeout: 30000 }); await p.waitForFunction(m => !document.querySelector(m + ' .cai-fil'), mod, { timeout: 30000 }); await p.waitForTimeout(250); };
  const pdt = async (port, o) => { const p = await contexte(port); await p.goto(`http://127.0.0.1:${port}/banc/h-produits.html?o=${o}`); await lu(p, '.pdt-module'); return p; };
  const ptf = async (port, o) => { const p = await contexte(port); await p.goto(`http://127.0.0.1:${port}/banc/h-production.html?o=${o}`); await lu(p, '.ptf-module'); return p; };
  const deux = async (nom, f) => { for (const [port, pre] of [[AV, 'lot4-avant'], [AP, 'lot4-apres']]) { try { await f(port, pre + '-' + nom, port === AP); } catch (e) { console.log('✗', pre + '-' + nom, e.message.split('\n')[0]); } } };

  // 1. Tarifs : la marge attendue du réseau, les prix des concurrents ; après, le recalcul des coûts (confirmation).
  await deux('1-tarifs', async (port, nom, ap) => {
    const p = await pdt(port, 'tarifs');
    await photo(p, nom);
    if (ap) {
      await p.click('.pdt-module [data-act="tfiltre"][data-v="sousAttendue"]').catch(() => {}); await p.waitForTimeout(200);
      await photo(p, 'lot4-apres-1b-tarifs-sous-attendue');
      await p.click('.pdt-module [data-act="tfiltre"][data-v="tous"]').catch(() => {});
      await p.click('.pdt-module [data-act="recalc"]'); await p.waitForTimeout(200);
      await photo(p, 'lot4-apres-1c-recalcul-confirmer');
      await p.click('.pdt-module [data-act="recalc-ok"]'); await p.waitForSelector('.pdt-module .cai-msg', { timeout: 30000 }); await lu(p, '.pdt-module');
      await photo(p, 'lot4-apres-1d-recalcul-fait');
    }
    await p.context().close();
  });
  // 2. La fiche d'un produit : attributs, compétences, photos, allergènes, coût HT et TTC, sous-recette.
  await deux('2-fiche-produit', async (port, nom) => {
    const p = await pdt(port, 'tarifs');
    await p.click('.pdt-module [data-act="cout"][data-id="1610006"] >> nth=0'); await p.waitForSelector('.cai-fen', { timeout: 30000 });
    await p.waitForTimeout(1200); await lu(p, '.pdt-module');
    await photo(p, nom); await p.context().close();
  });
  // 3. Pertes : le total vendu, la part de TF Buddy ; après, la recherche et le tri.
  await deux('3-pertes', async (port, nom, ap) => {
    const p = await pdt(port, 'pertes');
    if (ap) { await p.click('.pdt-module [data-act="wtri"][data-v="jetes"]').catch(() => {}); await p.waitForTimeout(200); }
    await photo(p, nom);
    if (ap) { await p.fill('#pdt-wq', 'croissant'); await p.waitForTimeout(300); await photo(p, 'lot4-apres-3b-pertes-recherche'); }
    await p.context().close();
  });
  // 4. Périodes : la recherche, chaque année / une fois, la photo du webshop.
  await deux('4-periodes', async (port, nom, ap) => {
    const p = await pdt(port, 'periodes');
    await photo(p, nom);
    if (ap) { await p.click('.pdt-module [data-act="prec"][data-v="une"]').catch(() => {}); await p.waitForTimeout(200); await photo(p, 'lot4-apres-4b-periodes-une-fois'); }
    await p.context().close();
  });
  // 5. Retours : avec activité / tout, recherche, sku, heure du comptage en cuisine, ventes au-delà de la première page.
  await deux('5-retours', async (port, nom, ap) => {
    const p = await ptf(port, 'retours'); await p.waitForTimeout(800); await lu(p, '.ptf-module');
    await photo(p, nom);
    if (ap) {
      await p.fill('#ptf-rsq', 'crois'); await p.waitForTimeout(300); await photo(p, 'lot4-apres-5b-retours-recherche');
      await p.fill('#ptf-rsq', ''); await p.waitForTimeout(200);
      await p.click('.ptf-module [data-act="rvue"][data-v="tout"]').catch(() => {}); await p.waitForTimeout(200);
      await photo(p, 'lot4-apres-5c-retours-tout');
      const s = await p.$('.ptf-module [data-act="ventes-suite"]');
      if (s) {
        await s.scrollIntoViewIfNeeded(); await photo(p, 'lot4-apres-5d-ventes-premiere-page');
        const y = await s.evaluate(e => e.getBoundingClientRect().top + window.scrollY);
        await s.click(); await p.waitForTimeout(800); await lu(p, '.ptf-module');
        await p.evaluate(y => window.scrollTo(0, y - 640), y);
        await photo(p, 'lot4-apres-5e-ventes-suivantes');
      }
    }
    await p.context().close();
  });
  // 6. Modèle : « Liste de production… » (jours, durées de vie, obligatoires), l'analyse de planification, le planogramme.
  await deux('6-modele-documents', async (port, nom) => {
    const p = await ptf(port, 'modele');
    await p.click('.ptf-module [data-act="liste-pdf"]'); await p.waitForTimeout(1500);
    await photo(p, nom); await p.context().close();
  });
  await b.close();
  if (err.length) { console.log('Erreurs :\n' + err.join('\n')); }
})();
