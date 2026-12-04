/* Reprise Produits et Production (audit C du 04/12/2026) : les captures avant / après, au banc (TF Buddy simulé, données
 * FICTIVES ; aucune écriture vers TF Buddy ni vers le cockpit de production).
 *   - après : le banc de ce dépôt   TMPDIR=<ap> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8331 panel/docs/maquettes/clients-panel/banc/banc.php
 *   - avant : le même banc lancé depuis le code de départ (git archive du commit de départ) avec les simulateurs corrigés
 *             (la vraie forme des réponses : produits_sim.php, production_sim.php), sur 127.0.0.1:8332.
 * Chaque écran est monté seul, comme le dashboard le monte (DashProduits.racine, DashProdTfb.racine), le compte TF Buddy du
 * magasin connecté (jeton du banc). La Clôture de l'application /production n'a pas sa base au banc : ses chiffres du
 * cockpit sont une doublure FICTIVE écrite ici ; l'encadré TF Buddy (GET) et l'envoi (POST) sont ceux du vrai code
 * (pfClotureTfbLu, pfVersCloture), lancés par un pont PHP (PONT) contre le même TF Buddy simulé.
 *   node panel/docs/maquettes/reprise-produits/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), { execFileSync } = require('child_process');
const OUT = __dirname, RACINE = path.resolve(__dirname, '../../../..');
const AVANT = process.env.AVANT_RACINE, PONT = path.join(__dirname, 'pont-cloture.php'), TMP_AP = process.env.TMP_AP || require('os').tmpdir();
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57, sub: 57 }) + '.banc-magasin';
const AUJ = new Date().toISOString().slice(0, 10);

const harnais = mod => `<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>Banc</title>
<link rel="stylesheet" href="/assets/ds/global.css"><link rel="stylesheet" href="/dashboard/dashboard.css"><link rel="stylesheet" href="/dashboard/caisse.css">
<link rel="stylesheet" href="/dashboard/produits.css"><link rel="stylesheet" href="/dashboard/production-tfb.css"><link rel="stylesheet" href="/dashboard/doc.css">
<style>body{margin:0;background:var(--bg,#F7F4EF)} main{max-width:1320px;margin:0 auto;padding:20px 28px 60px}</style></head>
<body><main id="ici"></main><script src="/dashboard/tfb-magasin.js"></script><script src="/dashboard/doc.js"></script><script src="/dashboard/${mod === 'produits' ? 'produits' : 'production-tfb'}.js"></script>
<script>const q = new URLSearchParams(location.search);
document.getElementById('ici').appendChild(${mod === 'produits' ? "window.DashProduits.racine('3', { apiBase: '/api/cockpit', onglet: q.get('o') || 'tarifs' })" : "window.DashProdTfb.racine('3', { apiBase: '/api/cockpit', onglet: q.get('o') || 'modele' })"});</script></body></html>`;

// La Clôture du cockpit, FICTIVE (la base du cockpit n'est pas au banc) : des produits du TF Buddy simulé.
const LIGNE = (pid, nom, groupe, garde, prix, sorti, vendu, reste) => ({ pid, nom, groupe, cat: groupe, catCle: null, garde, vie: garde ? 'M' : 'S', prix, report0: 0, sorti, sortiValide: true,
  vendu, jeteDeclare: 0, reste, report: garde ? reste : 0, jete: garde ? 0 : reste, aDeclarer: garde ? 0 : reste, compte: null, ecart: null, sortiReel: null, derniere: 16, derniereA: '16:40', venteApres: 0, epuise: false, heureMax: null });
const clotureBase = () => ({ shop: 3, date: AUJ, aujourdhui: AUJ, jourNom: 'vendredi', lendemain: AUJ, enregistree: false, le: null, par: null, cuissonsValidees: 3, cuissons: 3, ventesLues: true, poubelleLue: true,
  derniereVente: 17, derniereVenteA: '17:52', totaux: {}, source: 'banc : chiffres du cockpit fictifs',
  lignes: [LIGNE(1300003, 'Baguette Tradition', 'Boulangerie', false, 1.6, 40, 31, 9), LIGNE(1300016, 'Baguettes (x2)', 'Boulangerie', false, 2.9, 20, 17, 3),
    LIGNE(1300019, 'Brioche 400g.', 'Boulangerie', true, 5.2, 12, 9, 3), LIGNE(2300013, 'Brie, Pommes & Miel', 'Sandwichs', false, 5.9, 17, 15, 2), LIGNE(2300016, 'Club', 'Sandwichs', false, 5.5, 14, 12, 2)] });
const pont = args => JSON.parse(execFileSync('php', [PONT, '--racine', RACINE, ...args], { env: Object.assign({}, process.env, { TMPDIR: TMP_AP }) }).toString());

(async () => {
  for (const p of [8331, 8332]) { await fetch(`http://127.0.0.1:${p}/banc/produits-raz`); await fetch(`http://127.0.0.1:${p}/banc/production-raz`); }
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const err = [];
  const contexte = async (port, mobile) => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
    await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
    const arbre = port === 8331 ? RACINE : AVANT;
    await ctx.route(`http://127.0.0.1:${port}/banc/h-*.html*`, r => r.fulfill({ contentType: 'text/html', body: harnais(/h-produits/.test(r.request().url()) ? 'produits' : 'production') }));
    await ctx.route(`http://127.0.0.1:${port}/production/**`, r => {
      const f = new URL(r.request().url()).pathname.replace(/^\/production\/?/, '') || 'index.html';
      let c = fs.readFileSync(path.join(arbre, 'panel/public/production', path.basename(f)), 'utf8');
      if (f === 'index.html') { c = c.replace(/<script src="..\/assets\/js\/garde.js"[^>]*><\/script>/, ''); }
      return r.fulfill({ contentType: f.endsWith('.js') ? 'application/javascript' : f.endsWith('.css') ? 'text/css' : 'text/html', body: c });
    });
    await ctx.route(`http://127.0.0.1:${port}/api/cockpit/production/flux/**`, async r => {
      const u = new URL(r.request().url()), m = r.request().method();
      if (!/\/cloture$/.test(u.pathname)) { return r.fulfill({ status: 404, json: { error: 'banc : pas ici' } }); }
      if (m === 'GET') { const d = clotureBase(); if (port === 8331) { d.tfb = pont(['lire', AUJ]); } return r.fulfill({ json: d }); }
      const c = JSON.parse(r.request().postData() || '{}');
      const clo = port === 8331 ? pont(['ecrire', AUJ, JSON.stringify(c.lignes || {}), JSON.stringify(c.tfb || {})]) : null;
      return r.fulfill({ json: { ok: true, lignes: 5, report: 3, jete: 16, comptes: 0, tfbuddy: { etat: 'hors', texte: '' }, tfbCloture: clo } });
    });
    const p = await ctx.newPage();
    p.on('pageerror', e => err.push(port + ' ' + e.message));
    p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) { err.push(port + ' console : ' + m.text()); } });
    return p;
  };
  const photo = async (p, nom, plein) => { await p.waitForTimeout(400); await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: !!plein }); console.log('✓', nom); };
  const lu = async (p, mod) => { await p.waitForSelector(mod + ' .cai', { timeout: 30000 }); await p.waitForFunction(m => !document.querySelector(m + ' .cai-fil'), mod, { timeout: 30000 }); await p.waitForTimeout(200); };
  const pdt = async (port, o) => { const p = await contexte(port); await p.goto(`http://127.0.0.1:${port}/banc/h-produits.html?o=${o}`); await lu(p, '.pdt-module'); return p; };
  const ptf = async (port, o) => { const p = await contexte(port); await p.goto(`http://127.0.0.1:${port}/banc/h-production.html?o=${o}`); await lu(p, '.ptf-module'); return p; };
  const deux = async (nom, f) => { for (const [port, pre] of [[8332, 'avant'], [8331, 'apres']]) { try { await f(port, pre + '-' + nom, port === 8331); } catch (e) { console.log('✗', pre + '-' + nom, e.message.split('\n')[0]); } } };

  // 1. En caisse › détail d'un produit (E2 : products[0]).
  await deux('1-en-caisse-detail', async (port, nom) => {
    const p = await pdt(port, 'caisse');
    await p.click('[data-act="cfiltre"][data-v="tous"]').catch(() => {}); await lu(p, '.pdt-module');
    await p.click('[data-act="cdet"] >> nth=0'); await p.waitForTimeout(900); await lu(p, '.pdt-module');
    await photo(p, nom); await p.context().close();
  });
  // 2. Stock (filtres, décompte décimal, lien vers les mouvements).
  await deux('2-stock', async (port, nom) => { const p = await pdt(port, 'stock'); await photo(p, nom); await p.context().close(); });
  // 3. Mouvements (E15 : type, signe, historique ; recherche, raison, détail, pages).
  await deux('3-mouvements', async (port, nom, ap) => {
    const p = await pdt(port, 'stock');
    await p.click('[data-act="svue"][data-v="mouvements"]'); await lu(p, '.pdt-module');
    if (ap) { await p.click('[data-act="mv-det"] >> nth=0').catch(() => {}); await p.waitForTimeout(200); }
    await photo(p, nom);
    if (ap) { await p.click('[data-act="mv-suiv"]').catch(() => {}); await lu(p, '.pdt-module'); await photo(p, 'apres-3b-mouvements-page-2'); }
    await p.context().close();
  });
  // 4. Tarifs : la date, la liste des prix (public, langues, sans date, catégories), les allergènes.
  await deux('4-tarifs-liste-des-prix', async (port, nom, ap) => {
    const p = await pdt(port, 'tarifs');
    if (ap) { await p.click('[data-act="tarifs-pdf"]'); await p.waitForTimeout(400); }
    await photo(p, nom); await p.context().close();
  });
  // 5. Périodes : cocher, le PDF des cochées.
  await deux('5-periodes', async (port, nom, ap) => {
    const p = await pdt(port, 'periodes');
    if (ap) { await p.click('[data-act="pcoche"] >> nth=0').catch(() => {}); await p.click('[data-act="pcoche"] >> nth=1').catch(() => {}); await p.waitForTimeout(200); }
    await photo(p, nom); await p.context().close();
  });
  // 6. Pertes : « Déclarer une perte » (registre de production), « Aujourd'hui », 0 à 2 %.
  await deux('6-pertes', async (port, nom, ap) => {
    const p = await pdt(port, 'pertes');
    if (ap) {
      await p.click('[data-act="declarer"]'); await lu(p, '.pdt-module'); await p.waitForTimeout(500);
      const s = await p.$('.pdt-module [data-champ="dprod"]'); if (s) { const v = await s.$$eval('option', o => o.map(x => x.value).filter(Boolean)); if (v[0]) { await s.selectOption(v[0]); } }
      const q = await p.$('.pdt-module #pdt-dq'); if (q) { await q.fill('2'); }
    }
    await photo(p, nom); await p.context().close();
  });
  // 7. Modèle de la semaine : les filtres du panel.
  await deux('7-modele-filtres', async (port, nom, ap) => {
    const p = await ptf(port, 'modele');
    if (ap) { const s = await p.$('.ptf-module [data-champ="mgroupe"]'); if (s) { const v = await s.$$eval('option', o => o.map(x => x.value).filter(Boolean)); await s.selectOption(v[0]); await p.waitForTimeout(200); } }
    await photo(p, nom); await p.context().close();
  });
  // 8. Modèle : une case vide prend la proposition de TF Buddy (E16).
  await deux('8-modele-case-vide', async (port, nom) => {
    const p = await ptf(port, 'modele');
    await p.click('[data-act="mfiltre"][data-v="aCompleter"]').catch(() => {}); await p.waitForTimeout(200);
    await p.click('.ptf-module [data-act="m-edit"] >> nth=0'); await p.waitForSelector('.ptf-module .ptf-stats', { timeout: 30000 }); await lu(p, '.ptf-module');
    await p.click('.ptf-module [data-act="m-ok"]'); await p.waitForSelector('.ptf-module .cai-msg', { timeout: 30000 }); await lu(p, '.ptf-module');
    await photo(p, nom); await p.context().close();
  });
  // 9. Retours : le registre de production du jour (cuissons, réceptions, journal).
  await deux('9-retours-registre', async (port, nom) => { const p = await ptf(port, 'retours'); await p.waitForTimeout(800); await lu(p, '.ptf-module'); await photo(p, nom, true); await p.context().close(); });
  // 10. Après seulement : corriger une réception bornée par un comptage ; affecter la réception sans cuisson ; recevoir.
  {
    const p = await ptf(8331, 'retours'); await p.waitForTimeout(800); await lu(p, '.ptf-module');
    await p.click('.ptf-module [data-act="reg"][data-t="correction"] >> nth=1'); await p.waitForTimeout(200);
    await p.evaluate(() => document.querySelector('.ptf-module .ptf-ret').scrollIntoView({ block: 'center' }));
    await photo(p, 'apres-10-registre-corriger');
    await p.click('.ptf-module [data-act="reg-fermer"]');
    await p.click('.ptf-module [data-act="reg"][data-t="affectation"] >> nth=0'); await p.waitForTimeout(200);
    await p.click('.ptf-module [data-act="reg-ok"]'); await p.waitForSelector('.ptf-module .cai-msg', { timeout: 30000 }); await lu(p, '.ptf-module');
    await p.click('.ptf-module [data-act="reg"][data-t="reception"] >> nth=0'); await p.waitForTimeout(200);
    await p.evaluate(() => document.querySelector('.ptf-module .cai-det').scrollIntoView({ block: 'center' }));
    await photo(p, 'apres-11-registre-recevoir');
    await p.click('.ptf-module [data-act="reg-ok"]'); await p.waitForSelector('.ptf-module .cai-msg', { timeout: 30000 }); await lu(p, '.ptf-module');
    await p.evaluate(() => window.scrollTo(0, 0));
    await photo(p, 'apres-12-registre-recu');
    await p.context().close();
  }
  // 13. Clôture de l'application /production : l'encadré TF Buddy (réception affectée au 10 : la clôture est prête).
  await deux('13-cloture', async (port, nom, ap) => {
    const p = await contexte(port);
    await p.goto(`http://127.0.0.1:${port}/production/index.html?shop=3&page=cloture&date=${AUJ}`);
    await p.waitForSelector('[data-cloturer]', { timeout: 30000 }); await p.waitForTimeout(400);
    await p.evaluate(() => { const x = document.querySelector('.pf-tfb') || document.querySelector('[data-cloturer]'); x.scrollIntoView({ block: 'center' }); });
    await photo(p, nom);
    if (ap) {
      await p.click('[data-cloturer]'); await p.waitForTimeout(1500);
      await p.evaluate(() => { const x = document.querySelector('.pf-tfb') || document.querySelector('[data-cloturer]'); x.scrollIntoView({ block: 'center' }); });
      await photo(p, 'apres-14-cloture-incomplete');
      const e = await p.$('[data-tfb="ecart"]'); if (e) { await e.fill('four 2 en panne à 11 h'); }
      for (const x of await p.$$('[data-tfbev][data-v="1"]')) { await x.click(); await p.waitForTimeout(150); }
      await p.click('[data-cloturer]'); await p.waitForTimeout(1500);
      await p.evaluate(() => window.scrollTo(0, 0));
      await photo(p, 'apres-15-cloture-envoyee');
    }
    await p.context().close();
  });
  await b.close();
  if (err.length) { console.log('Erreurs :\n' + err.join('\n')); }
})();
