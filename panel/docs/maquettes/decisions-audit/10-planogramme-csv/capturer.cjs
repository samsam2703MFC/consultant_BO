/* Décision 10 (audit fonctionnel du 04/12/2026, part 5, C1) : le planogramme (CSV) s'ouvre dans la visionneuse des PDF.
 * Avant : le vrai écran au banc. Après : le même écran, la règle proposée appliquée dans la page (DashDoc.ouvrir enveloppé :
 * un CSV se télécharge directement, comme les mouvements de stock). Avant et après ont été pris avant le code du 04/12/2026
 * (doc.js) ; `capturer.cjs code` prend code.png, le vrai écran codé.
 * Données FICTIVES (TF Buddy simulé, production_sim.php). Depuis la racine du dépôt :
 *   TMPDIR=<dossier temporaire> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8763 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/decisions-audit/10-planogramme-csv/capturer.cjs [code] */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8763';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const CADRE = { x: 0, y: 0, width: 1440, height: 940 };   // la visionneuse est centrée sur toute la fenêtre

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 1, locale: 'fr-BE', acceptDownloads: true });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob):/.test(u) ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'maquette : lecture seule' } }); }
    return r.continue();
  });
  const p = await ctx.newPage(), err = [], recus = [];
  p.on('pageerror', e => err.push(e.message));
  p.on('download', d => recus.push(d.suggestedFilename()));
  const ouvrir = async () => {
    await p.goto(BASE + '/dashboard/index.html?shop=3&vue=production&pf=modele', { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('[data-act="liste-pdf"]', { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await p.evaluate(() => document.fonts.ready);
    await p.click('[data-act="liste-pdf"]'); await p.waitForSelector('[data-act="d-csv"]');
  };
  // Ce que le navigateur annonce (sa liste des téléchargements), dessiné en bas à droite : le nom du fichier reçu.
  const telecharge = nom => p.evaluate(n => {
    const d = document.createElement('div');
    d.style.cssText = 'position:fixed;bottom:16px;right:16px;z-index:100000;background:#fff;border:1px solid #d9d4cc;border-radius:10px;box-shadow:0 6px 24px rgba(0,0,0,.14);padding:12px 16px;font:13px/1.45 system-ui,sans-serif;color:#2b2b2b;min-width:330px';
    d.innerHTML = '<div style="color:#8a8580;font-size:12px;margin-bottom:6px">Téléchargements du navigateur</div><div style="display:flex;gap:10px;align-items:center"><span style="font-size:18px">⤓</span><b style="font-weight:600">' + n + '</b></div>';
    document.body.appendChild(d);
  }, nom);
  const photo = async nom => { await p.waitForTimeout(500); await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: CADRE }); console.log('✓', nom); };

  // Le code (04/12/2026) : le fichier se télécharge sous son nom, sans visionneuse ; même cadrage qu'après.
  if (process.argv[2] === 'code') {
    await ouvrir();
    await p.click('[data-act="d-csv"]'); await p.waitForTimeout(2500);
    const vue = !!(await p.$('#db-doc'));
    console.log('reçu :', recus.join(', ') || 'rien', '· visionneuse ouverte :', vue);
    if (recus.length !== 1 || !/^Planogramme_.*\.csv$/.test(recus[0]) || vue) { throw new Error('le planogramme ne se télécharge pas directement'); }
    await telecharge(recus[0]); await photo('code');
    console.log(err.length ? 'erreurs : ' + err.join(' | ') : 'aucune erreur de page');
    await b.close(); return;
  }

  // Avant : « Planogramme (CSV) » ouvre la visionneuse, qui reste vide ; Chrome reçoit en même temps le fichier sous un nom tiré au sort.
  await ouvrir();
  await p.click('[data-act="d-csv"]');
  await p.waitForSelector('#db-doc .doc-cadre', { timeout: 30000 }); await p.waitForTimeout(2500);
  const avant = recus.slice(); console.log('reçu avant :', avant.join(', ') || 'rien');
  if (avant[0]) { await telecharge(avant[0]); }
  await photo('avant');

  // Après : la règle proposée, dans la page seulement — un CSV (type=planogramme, ou une réponse text/csv) se télécharge sous
  // son nom, sans visionneuse ; la fenêtre « Documents du modèle » reste ouverte.
  recus.length = 0;
  await ouvrir();
  await p.evaluate(() => {
    const o0 = window.DashDoc.ouvrir;
    window.DashDoc.ouvrir = o => {
      if (!/[?&]type=(mouvements|planogramme)(&|$)/.test(o.url)) { return o0(o); }
      return Promise.resolve(o.entetes ? o.entetes() : {}).then(h => fetch(o.url, { headers: h || {}, credentials: 'same-origin' }))
        .then(r => r.blob().then(bl => { const u = URL.createObjectURL(bl); window.DashDoc.telecharger(u, window.DashDoc._nomDe(r, o.titre, bl.type)); setTimeout(() => URL.revokeObjectURL(u), 60000); }));
    };
  });
  await p.click('[data-act="d-csv"]'); await p.waitForTimeout(2500);
  console.log('reçu après :', recus.join(', ') || 'rien', '· visionneuse ouverte :', !!(await p.$('#db-doc')));
  if (recus[0]) { await telecharge(recus[0]); }
  await photo('apres');

  // La planche : avant | après.
  const img = f => 'data:image/png;base64,' + require('fs').readFileSync(path.join(OUT, f)).toString('base64');
  const q = await ctx.newPage(); await q.setViewportSize({ width: 2 * CADRE.width + 3 * 24, height: CADRE.height + 120 });
  await q.setContent(`<html><body style="margin:0;background:#f4f1ec;font:600 20px/1.3 system-ui,sans-serif;color:#2b2b2b">
    <div style="display:flex;gap:24px;padding:20px 24px">
      <div><div style="margin:0 0 12px">Avant · la visionneuse s’ouvre, vide ; le fichier arrive sous un nom tiré au sort</div><img src="${img('avant.png')}" style="display:block;border:1px solid #d9d4cc"></div>
      <div><div style="margin:0 0 12px">Après · le fichier se télécharge sous son nom, la fenêtre reste ouverte</div><img src="${img('apres.png')}" style="display:block;border:1px solid #d9d4cc"></div>
    </div></body></html>`);
  await q.screenshot({ path: path.join(OUT, 'planche.png'), fullPage: true }); console.log('✓ planche');
  console.log(err.length ? 'erreurs : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})();
