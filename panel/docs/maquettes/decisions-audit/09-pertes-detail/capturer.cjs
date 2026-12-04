/* Décision 09 (audit fonctionnel du 04/12/2026, part 5, D3 bis) : le détail des pertes (raisons, employés, heures, incidents).
 * Avant : le vrai écran au banc (Pertes › Mois dernier › « Détail PDF » : la pièce composée). A : la visionneuse s'ouvre sur
 * l'original de TF Buddy (le bouton « Original TF Buddy » du vrai écran, puis sa page dessinée ici, ses rubriques et son ordre,
 * avec des noms et un magasin FICTIFS : le banc ne rend qu'un PDF vide). B : la pièce composée, avec les rubriques recomposées
 * (par raison, par employé, par heure, les incidents un à un) insérées dans sa page (DOM). Les nombres par raison et par heure
 * sont ceux de l'original de novembre 2026 (magasin 3, GET de lecture seule), les employés sont FICTIFS.
 * Avant, A et B ont été pris avant le code du 04/12/2026 (option A codée : doc.js, produits.js) ; `capturer.cjs code` prend
 * code.png, le vrai écran codé. Depuis la racine du dépôt :
 *   TMPDIR=<dossier temporaire> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8763 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/decisions-audit/09-pertes-detail/capturer.cjs [code] */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8763';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
const nf = n => String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');

// Ce que l'original détaille (la page 1 de `waste-evidence/full/pdf`), FICTIF pour le magasin et les personnes.
const RAISONS = [['Date de péremption dépassée', 'date dépassée', 314, 1008], ['Produit endommagé', 'abîmé', 4, 38], ['Qualité insuffisante', 'qualité', 2, 14]];
const EMPLOYES = [['Employé A', 180, 600], ['Employé B', 120, 400], ['Employé C', 20, 60]];
const HEURES = [['08:00', 4, 24], ['09:00', 7, 33], ['11:00', 4, 4], ['12:00', 8, 52], ['13:00', 6, 24], ['14:00', 10, 23], ['15:00', 47, 140], ['16:00', 96, 319], ['17:00', 103, 383], ['18:00', 35, 58]];
const TOP = [['Sandwich', 146], ['Couque au Beurre', 84], ['Pistolet à l’Ancienne', 48], ['Tortillon', 43], ['Huit', 41]];
const INCIDENTS = [['30/11 17:42', 'Sandwich', 6, 'date dépassée', 'Employé A'], ['30/11 17:40', 'Couque au Beurre', 3, 'date dépassée', 'Employé A'], ['30/11 16:15', 'Tortillon', 2, 'date dépassée', 'Employé B'],
  ['30/11 12:05', 'Quiche Lorraine', 1, 'abîmé', 'Employé C'], ['29/11 17:55', 'Pistolet à l’Ancienne', 4, 'date dépassée', 'Employé B']];

function pageTfb() {
  const t = (cols, L) => `<table style="width:100%;border-collapse:collapse;font-size:11px"><tr>${cols.map((c, i) => `<th style="background:#3d4447;color:#fff;text-align:${i ? 'center' : 'left'};padding:4px 6px;font-weight:600">${c}</th>`).join('')}</tr>${L.map(r => `<tr>${r.map((c, i) => `<td style="border:1px solid #ddd;padding:3px 6px;text-align:${i ? 'center' : 'left'}">${c}</td>`).join('')}</tr>`).join('')}</table>`;
  const h = s => `<div style="color:#c9952f;font-weight:700;font-size:13px;margin:22px 0 6px">${s}</div>`;
  return `<div style="width:780px;background:#fff;box-shadow:0 2px 10px rgba(0,0,0,.15);padding:36px 44px;font:12px/1.45 'DejaVu Sans',Arial,sans-serif;color:#333;box-sizing:border-box">
    <div style="display:flex;justify-content:space-between"><div><b style="font-size:15px">Magasin du banc (fictif)</b><div style="color:#666">Rue de l’Exemple 1<br>0000 Banc<br>TVA : BE0000.000.000</div></div><div style="letter-spacing:3px;color:#555">L’ATELIER</div></div>
    <div style="border-top:1px solid #c9952f;margin:22px 0 10px"></div>
    <div style="text-align:center;color:#c9952f;font-size:19px;font-weight:700">Liste détaillée des pertes et déchets</div><div style="text-align:center;color:#666;font-size:11px">2026-11-01 - 2026-11-30</div>
    <div style="display:flex;gap:28px"><div style="flex:1">${h('Résumé des pertes')}<div>Quantité totale : <b>1 060</b></div><div>Raison principale : <b>Date de péremption dépassée</b></div></div>
      <div style="flex:1.3">${h('Répartition par raison')}${t(['Raison', 'Incidents', 'Qté prod.'], RAISONS.map(r => [r[0], r[2], nf(r[3])]))}</div></div>
    ${h('Top 5 des produits les plus gaspillés')}${t(['Produit', 'Qté prod.'], TOP)}
    <div style="display:flex;gap:28px"><div style="flex:1">${h('Liste des employés (pertes)')}${t(['Employé', 'Incidents', 'Qté prod.'], EMPLOYES)}</div><div style="flex:1">${h('Répartition horaire')}${t(['Heure', 'Incidents', 'Qté prod.'], HEURES)}</div></div>
    ${h('Liste détaillée (pages suivantes)')}${t(['Produit', 'Quantité', 'Raison', 'Employé', 'Date et heure'], INCIDENTS.map(r => [r[1], r[2], r[3], r[4], r[0]]))}
    <div style="color:#999;font-size:11px;margin-top:6px">… 320 incidents sur 9 pages</div></div>`;
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1500 }, deviceScaleFactor: 1, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob):/.test(u) ? r.continue() : r.abort(); });
  const vus = [];
  await ctx.route('**/api/cockpit/**', r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'maquette : lecture seule' } }); }
    if (pa === '/dashboard/produits/document') { vus.push(u.search); }
    // Le banc n'a pas le moteur PDF du cockpit : la pièce composée y sort en page HTML ; sans l'impression automatique.
    if (pa === '/dashboard/produits/document' && !u.searchParams.has('original') && !u.searchParams.has('format')) { u.searchParams.set('format', 'html'); return r.continue({ url: u.toString() }); }
    return r.continue();
  });
  const p = await ctx.newPage(), err = [];
  p.on('pageerror', e => err.push(e.message));
  const ouvrir = async () => {
    await p.goto(BASE + '/dashboard/index.html?shop=3&vue=produits&pr=pertes', { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('.pdt-module [data-act="wper"]', { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
    await p.evaluate(() => document.fonts.ready);
    await p.click('.pdt-module [data-act="wper"][data-v="avant"]');
    await p.waitForFunction(() => /Du 01\/11 au 30\/11/.test((document.querySelector('.pdt-module .cai-res') || {}).innerText || ''), null, { timeout: 60000 });
    await p.click('.pdt-module [data-act="pertes-pdf"][data-v="pertes-detail"]');
    await p.waitForSelector('#db-doc .doc-cadre', { timeout: 60000 }); await p.waitForTimeout(2000);
  };
  // La page HTML du banc (le PDF au cockpit), avec les marges de la page A4 (14 mm) que le PDF aurait ; une seule fois.
  const ajuster = () => p.evaluate(() => { const f = document.querySelector('#db-doc iframe.doc-cadre'); const d = f && f.contentDocument;
    if (!d || !d.body || d.body.dataset.mq) { return; } d.body.dataset.mq = '1'; d.body.style.padding = '18px 44px 24px'; });
  // Le cadrage : la visionneuse seule (`haut` : ses premiers pixels seulement).
  const photo = async (nom, haut) => { await ajuster(); await p.waitForTimeout(400); const r = await p.$eval('#db-doc .doc-modale', e => { const x = e.getBoundingClientRect(); return { x: x.x, y: x.y, width: x.width, height: x.height }; });
    await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: Math.max(0, r.x - 12), y: Math.max(0, r.y - 12), width: r.width + 24, height: (haut || r.height) + 24 } }); console.log('✓', nom, Math.round(r.width) + '×' + Math.round(haut || r.height)); };

  // La page de TF Buddy dessinée à la place du PDF vide du banc.
  const remplacer = () => p.evaluate(html => {
    const c = document.querySelector('#db-doc .doc-cadre');
    const d = document.createElement('div'); d.className = c.className; d.style.cssText = 'overflow:auto;background:#e9e6e1;display:flex;justify-content:center;padding:18px 0';
    d.innerHTML = html; c.replaceWith(d);
  }, pageTfb());

  // Le code (04/12/2026) : « Détail PDF » ouvre l'original lui-même (la première pièce demandée porte original=1), « Notre
  // version » à côté ; même cadrage que A.
  if (process.argv[2] === 'code') {
    await ouvrir();
    const bouton = await p.$eval('#db-doc [data-doc="compose"]', e => e.textContent.trim());
    console.log('pièces demandées :', vus.join(' | '), '· bouton :', bouton);
    if (vus.length !== 1 || !/[?&]original=1/.test(vus[0]) || bouton !== 'Notre version') { throw new Error('le détail ne s’ouvre pas sur l’original'); }
    await remplacer(); await photo('code');
    // « Notre version » : la pièce composée, sans original=1.
    await p.click('#db-doc [data-doc="compose"]'); await p.waitForSelector('#db-doc [data-doc="original"]:not([disabled])', { timeout: 60000 });
    console.log('puis :', vus[1], '·', await p.$eval('#db-doc .doc-t span', e => e.textContent));
    console.log(err.length ? 'erreurs : ' + err.join(' | ') : 'aucune erreur de page');
    await b.close(); return;
  }

  // Avant : « Détail PDF » ouvre la pièce composée (le top 5, puis tous les produits ; la note renvoie à l'original).
  await ouvrir(); await photo('avant');

  // A : la visionneuse s'ouvre sur l'original (ici : le vrai bouton, puis la page de TF Buddy dessinée à la place du PDF vide du banc).
  await p.click('#db-doc [data-doc="original"]'); await p.waitForSelector('#db-doc [data-doc="compose"]', { timeout: 30000 }); await p.waitForTimeout(1500);
  await remplacer();
  await photo('apres-A');

  // B : la pièce composée, avec les rubriques recomposées depuis les mouvements de pertes (insérées dans sa page).
  await ouvrir();
  await p.evaluate(([R, E, H, I]) => {
    const doc = document.querySelector('#db-doc .doc-cadre').contentDocument;
    const nf = n => String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    const table = (cols, L) => `<table class="t" cellpadding="0" cellspacing="0"><thead><tr>${cols.map(([t, c, w]) => `<th class="${c || ''}"${w ? ` style="width:${w}mm"` : ''}>${t}</th>`).join('')}</tr></thead><tbody>${L.map(r => `<tr>${r.map((v, i) => `<td class="${cols[i][1] || ''}">${v}</td>`).join('')}</tr>`).join('')}</tbody></table>`;
    const h2 = [...doc.querySelectorAll('h2')];
    const top = h2.find(x => /cinq produits/.test(x.textContent)), tous = h2.find(x => /Tous les produits/.test(x.textContent));
    top.insertAdjacentHTML('beforebegin', '<h2>Par raison</h2>' + table([['Raison'], ['Incidents', 'num', 24], ['Pièces', 'num', 24]], R.map(r => [r[1], r[2], nf(r[3])])));
    tous.insertAdjacentHTML('beforebegin', '<h2>Par employé</h2>' + table([['Employé'], ['Incidents', 'num', 24], ['Pièces', 'num', 24]], E.map(r => [r[0], r[1], nf(r[2])]))
      + '<h2>Par heure</h2>' + table([['Heure'], ['Incidents', 'num', 24], ['Pièces', 'num', 24]], H.map(r => [r[0].replace(':00', ' h'), r[1], nf(r[2])])));
    const note = doc.querySelector('p.note');
    note.insertAdjacentHTML('beforebegin', '<h2>Les incidents un à un</h2>' + table([['Quand', '', 26], ['Produit'], ['Pièces', 'num', 16], ['Raison', '', 28], ['Qui', '', 30]], I.map(r => [r[0], r[1], r[2], r[3], r[4]])));
    note.textContent = note.textContent.replace(/ Les incidents un à un[^.]*\./, ' Raisons, employés, heures et incidents : les pertes déclarées dans TF Buddy (mouvements de stock « pertes »).');
  }, [RAISONS, EMPLOYES, HEURES, INCIDENTS]);
  await photo('apres-B');
  // B, au bout de la pièce : les incidents un à un.
  await ajuster();
  console.log('défilement :', await p.evaluate(() => { const f = document.querySelector('#db-doc .doc-cadre'), d = f.contentDocument, h = [...d.querySelectorAll('h2')].find(x => /incidents un à un/.test(x.textContent));
    d.body.style.paddingBottom = f.clientHeight + 'px';   // de quoi amener la rubrique en haut du cadre
    f.contentWindow.scrollTo(0, h.getBoundingClientRect().top + f.contentWindow.scrollY - 20); return [Math.round(f.contentWindow.scrollY), Math.round(d.documentElement.scrollHeight), f.clientHeight]; }));
  await photo('apres-B-suite', 470);
  console.log('documents demandés :', vus.join(' | '));

  // La planche : avant | A | B (et sa suite).
  const W = (await p.$eval('#db-doc .doc-modale', e => e.getBoundingClientRect().width)) + 24;
  const col = (t, f, f2) => `<div style="width:${W}px"><div style="margin:0 0 12px;min-height:52px">${t}</div><img src="${img(f)}" style="display:block;border:1px solid #d9d4cc">${f2 ? `<img src="${img(f2)}" style="display:block;border:1px solid #d9d4cc;margin-top:16px">` : ''}</div>`;
  const q = await (await b.newContext({ deviceScaleFactor: 1 })).newPage(); await q.setViewportSize({ width: Math.ceil(3 * W + 4 * 24), height: 1200 });
  await q.setContent(`<html><body style="margin:0;background:#f4f1ec;font:600 20px/1.3 system-ui,sans-serif;color:#2b2b2b"><div style="display:flex;gap:24px;padding:20px 24px;align-items:flex-start">
    ${col('Avant · « Détail PDF » : notre pièce, le top 5 et tous les produits ; le reste est « dans l’original »', 'avant.png')}
    ${col('A · « Détail PDF » ouvre l’original de TF Buddy (« Notre version » à côté)', 'apres-A.png')}
    ${col('B · notre pièce, recomposée : par raison, par employé, par heure ; en bas, les incidents', 'apres-B.png', 'apres-B-suite.png')}</div>
    <div style="padding:0 24px 20px;font:400 16px/1.5 system-ui,sans-serif;color:#555">Magasin et employés fictifs. Par raison et par heure : les nombres de l’original de novembre 2026 (magasin 3). Le JSON des pertes ne donne que la raison principale de chaque produit (1 002 / 36 / 13 pièces au lieu de 1 008 / 38 / 14).</div></body></html>`);
  await q.screenshot({ path: path.join(OUT, 'planche.png'), fullPage: true }); console.log('✓ planche');
  console.log(err.length ? 'erreurs : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})();
