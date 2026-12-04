/* Décision 02 de l'audit du 04/12/2026 (part 1, point 5 bis) : envoyer `Accept-Language: fr` à TF Buddy
 * (shared/src/panel_api.php:101, aujourd'hui aucun en-tête de langue). Pas d'écran à capturer : ce script lit, en GET
 * SEULEMENT, des routes que le dashboard lit, sans en-tête, avec `fr` et avec `nl` (pour voir), et rend les textes reçus
 * côte à côte. Il passe par le proxy de la session (https://atelierby.tfbuddy.com, curl et HTTPS_PROXY) ; aucune écriture.
 * Rien de la réponse brute n'est gardé sur disque : seuls les textes comparés sortent (la réponse des pertes porte la fiche
 * du magasin, mot de passe de la boîte mail compris : seules les raisons en sont tirées).
 *   node panel/docs/maquettes/decisions-audit/02-accept-language-fr/capturer.cjs        (depuis la racine du dépôt ; pas de banc)
 * Images : avant.png (sans en-tête), apres.png (Accept-Language: fr), planche.png (les deux, et nl).
 *   node …/capturer.cjs code        après le code (04/12/2026) : le VRAI PanelApi (shared/src/panel_api.php), un jeton
 *                                   factice imposé, deux GET vers TF Buddy par le proxy ; ce que le dashboard en montre
 *                                   (`pclMotif`) ; code.png, même cadrage qu'apres.png. CURL_CA_BUNDLE : l'autorité du proxy,
 *                                   passée à PHP (curl.cainfo) si elle est donnée. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), os = require('os'), { execFileSync } = require('child_process');
const OUT = __dirname, API = 'https://atelierby.tfbuddy.com/api/v1';
const LANGUES = [['', 'Sans en-tête (aujourd’hui)'], ['fr', 'Accept-Language: fr (proposé)'], ['nl', 'nl, pour voir']];

/** Un GET : [code, corps] ; `binaire` : le chemin d'un fichier temporaire (effacé par l'appelant). */
function get(route, langue, binaire) {
  const a = ['-s', '-m', '90', '-w', '\n%{http_code}', '-H', 'Accept: application/json'];
  if (langue) { a.push('-H', 'Accept-Language: ' + langue); }
  if (binaire) { a.push('-o', binaire); }
  const sortie = execFileSync('curl', a.concat([API + route]), { maxBuffer: 64 * 1024 * 1024 }).toString();
  const i = sortie.lastIndexOf('\n'), corps = sortie.slice(0, i), code = +sortie.slice(i + 1);
  let j = null; try { j = JSON.parse(corps); } catch (e) { j = corps; }
  return [code, j];
}
const unique = L => [...new Set(L)];
let ids = null, idsPer = null;
/** Ce que le dashboard lit, et ce qu'on en tire : [libellé, route, (langue) → texte]. */
const LIGNES = [
  ['Un refus d’accès (401)', '/shops/3/statistics/daily-summary', L => { const [c, j] = get('/shops/3/statistics/daily-summary?date=2026-12-01', L); return `${c} · ${j && j.description}`; }],
  ['Une erreur de validation', '/shops/3/statistics/monthly-summary (dates inversées)', L => { const [c, j] = get('/shops/3/statistics/monthly-summary?date_from=2026-11&date_to=2026-10', L); return `${c} · ${j && j.errors}`; }],
  ['Un code d’erreur', '/shops/3/client-orders (sans commande)', L => { const [c, j] = get('/shops/3/client-orders?date_from=zz', L); return `${c} · ${j && j.description}`; }],
  ['Le mode de remboursement', '/shops/3/statistics/monthly-summary, novembre', L => { const [, j] = get('/shops/3/statistics/monthly-summary?date_from=2026-11&date_to=2026-11', L); return unique(((j && j[0] && j[0].corrections_by_refund_payment_type) || []).map(x => x.name)).join(', ') || '—'; }],
  ['Les raisons de perte', '/shops/3/products/waste, novembre', L => {
    const [, j] = get('/shops/3/products/waste?date_from=2026-11-01&date_to=2026-11-30', L); const R = [];
    const tour = x => { if (Array.isArray(x)) { x.forEach(tour); } else if (x && typeof x === 'object') { for (const [k, v] of Object.entries(x)) { if (k === 'shop') { continue; } if (k === 'top_reason' && typeof v === 'string') { R.push(v); } else { tour(v); } } } };
    tour(j); return unique(R).sort().join(', ') || '—';
  }],
  ['Les catégories de produits', '/product-categories', L => {
    const [, j] = get('/product-categories', L); const A = Array.isArray(j) ? j : [];
    if (!ids) { ids = A.filter(x => ['Boissons chaudes', 'Biscuiterie', 'Assiette'].includes(x.name)).map(x => x.id); }
    return ids.map(i => (A.find(x => x.id === i) || {}).name || '?').join(', ');
  }],
  ['Les gammes (périodes)', '/product-availability-periods', L => {
    const [, j] = get('/product-availability-periods', L); const A = Array.isArray(j) ? j : [];
    if (!idsPer) { idsPer = A.filter(x => /Automnale|Fête des Mères/.test(x.name || '')).map(x => x.id); }
    return idsPer.map(i => (A.find(x => x.id === i) || {}).name || '?').join(', ');
  }],
  ['Le rapport du jour (PDF)', '/shops/3/reports/sales/daily/new, 01/12', L => {
    const f = path.join(fs.mkdtempSync(path.join(process.env.TMPDIR || os.tmpdir(), 'dec02-')), 'r.pdf');
    try {
      get('/shops/3/reports/sales/daily/new?date=2026-12-01', L, f);
      const t = execFileSync('pdftotext', ['-q', f, '-']).toString();
      return { titre: t.split('\n')[0], texte: t };
    } catch (e) { return { titre: 'non lu (' + e.message.slice(0, 40) + ')', texte: '' }; } finally { fs.rmSync(path.dirname(f), { recursive: true, force: true }); }
  }],
];

async function code() {
  const php = `final class Db { static function config(): array { return ['panelApi' => ['base' => '${API}']]; } static function exec(string $q, array $a = []): int { return 1; } }
    function setting(string $k, $d = null) { return $d; }
    require ${JSON.stringify(path.join(__dirname, '../../../../../shared/src/panel_api.php'))};
    PanelApi::$jetonImpose = 'jeton-factice-du-banc';
    $o = [];
    foreach (['/shops/3/statistics/daily-summary?date=2026-12-01', '/shops/3/client-orders?date_from=zz'] as $p) { $r = PanelApi::sondeGet($p); $o[] = [(int) $r['code'], is_array($r['corps']) ? (string) ($r['corps']['description'] ?? '') : '']; }
    echo json_encode($o, JSON_UNESCAPED_UNICODE);`;
  const ca = process.env.CURL_CA_BUNDLE ? ['-d', 'curl.cainfo=' + process.env.CURL_CA_BUNDLE] : [];
  const [r401, r404] = JSON.parse(execFileSync('php', ca.concat(['-r', php])).toString());
  console.log('PanelApi :', JSON.stringify([r401, r404]));
  const e = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;');
  const ko = s => /[ąćęłńśźż]|nieprawid/i.test(s) ? 'ko' : 'ok';
  const L = [
    ['Un refus d’accès (401)', 'PanelApi::sondeGet · /shops/3/statistics/daily-summary', `${r401[0]} · ${r401[1]}`, ko(r401[1])],
    ['Ce que le dashboard en montre', 'pclMotif (clients.js:673, rapports.js:241)', `Réponse de TF Buddy : HTTP ${r401[0]} : ${r401[1]}.`, ko(r401[1])],
    ['Un code d’erreur', 'PanelApi::sondeGet · /shops/3/client-orders', `${r404[0]} · ${r404[1]}`, 'gris'],
    ['Les écritures, la connexion', 'POST, PATCH, PUT, DELETE', 'sans en-tête de langue, comme avant (panel/bin/tests_tfb_langue.php)', 'gris'],
  ];
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:26px 30px 28px;background:#efebe6;font:15px/1.45 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 18px} table{border-collapse:collapse;background:#fff;border:1px solid #cfc8c0;border-radius:6px}
    th{font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:#777;text-align:left;padding:10px 16px;border-bottom:1px solid #e3ddd6;background:#faf8f5}
    td{padding:10px 16px;border-bottom:1px solid #eee8e1;vertical-align:top;max-width:520px} td.l b{display:block;font-weight:600} td.l span{font:12.5px ui-monospace,Menlo,Consolas,monospace;color:#888;white-space:nowrap}
    .ko{color:#8a1f2b} .ok{color:#2f6b3a} .gris{color:#8a8580}</style>
    <h1>Le code · shared/src/panel_api.php envoie Accept-Language: fr à chaque lecture</h1><p class="q">Le vrai client du cockpit, GET du ${new Date().toISOString().slice(0, 10)} vers TF Buddy par le proxy, un jeton factice (d’où le refus). En vert : en français.</p>
    <table><tr><th>Ce que le dashboard lit</th><th>Avec le code</th></tr>
    ${L.map(([a, b, c, k]) => `<tr><td class="l"><b>${e(a)}</b><span>${e(b)}</span></td><td class="${k}">${e(c)}</td></tr>`).join('')}</table>`;
  const b = await pw.chromium.launch();
  const ctx = await b.newContext({ viewport: { width: 1000, height: 300 }, deviceScaleFactor: 1 }); const p = await ctx.newPage();
  await p.setContent(html); await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)), height: 300 });
  await p.screenshot({ path: path.join(OUT, 'code.png'), fullPage: true }); console.log('✓ code.png');
  await b.close();
}

(async () => {
  if (process.argv[2] === 'code') { return code(); }
  const R = LIGNES.map(([lib, route, f]) => ({ lib, route, v: LANGUES.map(([L]) => f(L)) }));
  // Le PDF : on ne montre que son titre et s'il est le même que sans en-tête (le texte est celui du magasin).
  for (const r of R) {
    if (typeof r.v[0] === 'object') {
      const t0 = r.v[0].texte;
      const A = t0.split('\n').filter(Boolean), sa = new Set(A);
      r.v = r.v.map((x, i) => {
        if (i === 0) { return `« ${x.titre} » · en français`; }
        if (x.texte === t0) { return `« ${x.titre} » · texte identique`; }
        const B = x.texte.split('\n').filter(Boolean), sb = new Set(B), plus = B.filter(l => !sa.has(l)), moins = A.filter(l => !sb.has(l));
        return `« ${x.titre} » · en partie traduit (ex. « ${moins[0] || '?'} » → « ${plus[0] || '?'} »)`;
      });
    }
  }
  R.push({ lib: 'Le nom d’une mesure de Réseau', route: '/panel/shops/3/insights (compte du magasin)', v: ['Śr. produktów na paragon (relevé de l’audit, 11/2026)', 'non vérifiable ici : 401 par le proxy', '—'], note: true });
  for (const r of R) { console.log(r.lib.padEnd(32), '|', r.v.join(' | ')); }

  const pl = s => /[ąćęłńśźżĄĆĘŁŃŚŹŻ]|nieprawid/.test(s);
  const cellule = (r, i) => {
    const s = String(r.v[i]), cls = r.note && i > 0 ? 'gris' : pl(s) ? 'ko' : i === 1 ? (s === String(r.v[0]) || /identique/.test(s) ? 'gris' : 'ok') : i === 2 ? 'gris' : '';
    return `<td class="${cls}">${s.replace(/&/g, '&amp;').replace(/</g, '&lt;')}</td>`;
  };
  const page = (cols, titre, pied) => `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:26px 30px 28px;background:#efebe6;font:15px/1.45 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 18px} table{border-collapse:collapse;background:#fff;border:1px solid #cfc8c0;border-radius:6px}
    th{font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:#777;text-align:left;padding:10px 16px;border-bottom:1px solid #e3ddd6;background:#faf8f5}
    td{padding:10px 16px;border-bottom:1px solid #eee8e1;vertical-align:top;max-width:420px} td.l b{display:block;font-weight:600} td.l span{font:12.5px ui-monospace,Menlo,Consolas,monospace;color:#888}
    .ko{color:#8a1f2b} .ok{color:#2f6b3a} .gris{color:#8a8580} .p{color:#555;margin:14px 0 0;max-width:1500px}</style>
    ${titre}<table><tr><th>Ce que le dashboard lit</th>${cols.map(i => `<th>${LANGUES[i][1]}</th>`).join('')}</tr>
    ${R.map(r => `<tr><td class="l"><b>${r.lib}</b><span>${r.route}</span></td>${cols.map(i => cellule(r, i)).join('')}</tr>`).join('')}</table>${pied || ''}`;
  const b = await pw.chromium.launch();
  const rendu = async (html, f) => {
    const ctx = await b.newContext({ viewport: { width: 600, height: 300 }, deviceScaleFactor: 1 }); const p = await ctx.newPage();
    await p.setContent(html); await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)), height: 300 });
    await p.screenshot({ path: path.join(OUT, f), fullPage: true }); console.log('✓', f); await ctx.close();
  };
  const date = new Date().toISOString().slice(0, 10);
  await rendu(page([0], '<h1>Avant · aucun en-tête de langue</h1><p class="q">GET du ' + date + ', par le proxy, magasin 3.</p>'), 'avant.png');
  await rendu(page([1], '<h1>Après · Accept-Language: fr</h1><p class="q">Mêmes GET. En vert : ce qui change ; en gris : identique.</p>'), 'apres.png');
  await rendu(page([0, 1, 2],
    '<h1>02 · Demander les textes de TF Buddy en français (Accept-Language: fr)</h1><p class="q">Mêmes lectures, trois en-têtes (GET du ' + date + ', par le proxy, magasin 3). En bordeaux : du polonais ; en vert : ce que fr change ; en gris : identique.</p>',
    '<p class="p">Seuls les messages traduits de TF Buddy changent (ici le refus d’accès). Le dashboard les montre en clair à deux endroits : « Réponse de TF Buddy : HTTP 401 : Token nieprawidłowy » d’une carte de refus (clients.js:673) et « (motif) » quand une lecture du Mois manque (rapports.js:241). Les données (noms, catégories, gammes), les codes, les raisons de perte et le PDF sont les mêmes sans en-tête et avec fr : TF Buddy les rend déjà en français. Les erreurs de validation restent en polonais avec fr.</p>'),
  'planche.png');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
