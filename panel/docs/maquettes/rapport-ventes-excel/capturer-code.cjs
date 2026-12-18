/*
 * Rapports › Ventes et marge, le code (18/12/2026, Sam : « Coder avec les recos ») : les gestes au banc et les captures
 * code-*.png. Le site assemblé et le banc démarrés :
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/rapport-ventes-excel/capturer-code.cjs
 * Sort en code 1 si un geste ne fait pas ce qu'il doit.
 */
const pw = require('playwright'), path = require('path');
const OUT = __dirname, BANC = 'http://127.0.0.1:8099/api/cockpit';
let ko = 0;
const verif = (ok, t) => { console.log((ok ? '  ok  ' : '  KO  ') + t); if (!ok) { ko++; } };

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE', acceptDownloads: true });
  const lus = [];
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search;
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (!/^\/dashboard\/rapports/.test(pa)) { return r.fulfill({ status: 200, json: /^\/acces\/moi/.test(pa) ? { mode: 'ouvert', connecte: true, role: 'siege', nom: 'Banc', shops: null, source: 'ouvert', cockpit: '/', fermeture: false, siege: true, compte: null } : {} }); }
    lus.push(pa);
    const res = await fetch(BANC + pa, { signal: AbortSignal.timeout(60000) });
    const h = {}; ['content-type', 'content-disposition', 'x-document'].forEach(k => { const v = res.headers.get(k); if (v) { h[k] = v; } });
    return r.fulfill({ status: res.status, headers: h, body: Buffer.from(await res.arrayBuffer()) });
  });
  const p = await ctx.newPage();
  const M = '.rpt-module';
  const periode = async (du, au) => {
    for (const [c, v] of [['mdu', du], ['mau', au]]) {
      await p.$eval(`${M} [data-champ="${c}"]`, (el, v) => { el.value = v; el.dispatchEvent(new Event('change', { bubbles: true })); }, v);
    }
  };
  const lecture = () => p.waitForSelector(`${M} table.rpt-marge`, { timeout: 90000 });
  const ca = () => p.$eval(`${M} .rpt-kpis .kpi__value`, el => el.textContent.trim());
  const cliche = async (nom, haut) => {
    await p.waitForTimeout(250);
    const z = await p.$(M), bb = await z.boundingBox();
    await p.screenshot({ path: path.join(OUT, nom), clip: { x: bb.x, y: bb.y, width: bb.width, height: Math.min(haut || bb.height, bb.height) } });
    console.log('✓', nom);
  };

  await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=rapports&rp=marge', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector(`${M} .rpt-choix`, { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await periode('2026-12-14', '2026-12-17');
  await lecture();
  await p.evaluate(() => document.fonts.ready);
  const tout = await ca();
  verif(/Secteurs\s+tous/.test(await p.$eval(`${M} .rpt-choix`, el => el.textContent)), 'les trois listes, à « tous » par défaut');
  await cliche('code-1-ecran.png', 760);

  // Secteurs : la liste s'ouvre, « Sans secteur » en dernier, on coche Boulangerie & Pâtisserie.
  await p.click(`${M} [data-act="dd"][data-v="s"]`);
  const secs = await p.$$eval(`${M} .rpt-pop li label span:not(.rpt-n)`, L => L.map(x => x.textContent));
  verif(secs[secs.length - 1] === 'Sans secteur', '« Sans secteur » en dernier (' + secs.join(', ') + ')');
  await p.check(`${M} .rpt-pop input[value="Boulangerie & Pâtisserie"]`);
  verif(await p.$(`${M} .rpt-pop`) !== null, 'la liste reste ouverte après une case');
  await cliche('code-2-secteurs.png', 560);
  const bp = await ca();
  verif(bp !== tout, `le CA suit le secteur (${tout} → ${bp})`);

  // Produits : la recherche ne redessine que la liste (la frappe reste) ; deux pains cochés.
  await p.click(`${M} [data-act="dd"][data-v="p"]`);
  await p.type(`${M} [data-dd-q]`, 'pain');
  verif(await p.$eval(`${M} [data-dd-q]`, el => el === document.activeElement && el.value === 'pain'), 'la recherche garde le focus et la frappe');
  verif((await p.$$eval(`${M} .rpt-pop li label`, L => L.length)) >= 3, 'les produits « pain » des secteurs choisis');
  await p.check(`${M} .rpt-pop input[value="3102"]`);
  await p.check(`${M} .rpt-pop input[value="3103"]`);
  verif(await p.$eval(`${M} [data-dd-q]`, el => el.value) === 'pain', 'la recherche reste après une case');
  await cliche('code-3-produits.png', 560);
  await p.keyboard.press('Escape');
  verif(await p.$(`${M} .rpt-pop`) === null, 'Échap ferme la liste');
  const deux = await p.$$eval(`${M} table.rpt-marge tbody tr`, L => L.map(x => x.textContent.trim().split('\n')[0]));
  verif(deux.length === 2 && /Pains/.test(deux[0]), 'le tableau : un groupe, une catégorie (' + deux.join(' | ') + ')');
  await cliche('code-4-filtre.png', 700);

  // Les fichiers suivent les choix : l'Excel (téléchargé), l'A4 et le PDF (paramètres envoyés).
  await p.check(`${M} [data-champ="m-jour"]`);
  const [dl] = await Promise.all([p.waitForEvent('download', { timeout: 60000 }), p.click(`${M} [data-act="fichier"][data-type="marge-xlsx"]`)]);
  verif(/jour-par-jour\.xlsx$/.test(dl.suggestedFilename()), 'Excel téléchargé : ' + dl.suggestedFilename());
  const xl = lus.find(x => /marge-xlsx/.test(x)) || '';
  verif(/choix=/.test(xl) && /jour=1/.test(xl) && /prix=1/.test(xl), 'l’Excel part avec choix, jour et prix');
  await dl.saveAs(path.join(require('os').tmpdir(), 'code-' + dl.suggestedFilename()));

  // Tout effacer rend le CA de départ.
  await p.click(`${M} [data-act="dd-effacer"]`);
  verif(await ca() === tout, 'Tout effacer rend le CA de départ');

  // Au-delà de 62 jours : la case Jour par jour éteinte, et l'écran dit pourquoi.
  await periode('2026-09-01', '2026-12-17');
  await lecture();
  const off = await p.$eval(`${M} [data-champ="m-jour"]`, el => el.disabled && !el.checked);
  verif(off, 'Jour par jour éteint au-delà de 62 jours');
  verif(/62 jours au plus/.test(await p.$eval(`${M} .rpt-choix`, el => el.textContent)), '« 62 jours au plus » écrit à côté');
  await cliche('code-5-62-jours.png', 300);
  await b.close();
  console.log(ko ? `${ko} KO` : 'tout est bon');
  process.exit(ko ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
