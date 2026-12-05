/* Décision 08 de l'audit complet du 05/12/2026 (part 3) : Rapports › Efficacité au CA du rapport de caisse (le Z, avant
 * corrections), comme Les chiffres › Mois, au lieu du CA après corrections (`total_sales`).
 * Captures au banc, données FICTIVES. Le dashboard est le vrai ; la réponse de `/dashboard/rapports/efficacite` vient de
 * donnees.php : le VRAI `ep_rapports_efficacite` devant le `monthly-summary` du banc rendu cohérent (au banc, les deux
 * CA sont tirés chacun de son côté). L'après est la même route avec `regle=z` : le même code, les trois lignes de la règle
 * proposée changées dans une copie temporaire (REGLE_Z de donnees.php). Le code du dashboard n'est pas touché.
 *   export TMPDIR=<dossier> HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 ALL_PROXY=http://127.0.0.1:9
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8730 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   php -S 127.0.0.1:8931 panel/docs/maquettes/decisions-audit-complet/08-efficacite-ca-z/donnees.php &
 *   node panel/docs/maquettes/decisions-audit-complet/08-efficacite-ca-z/capturer.cjs   (depuis la racine du dépôt)
 *   ETAPE=code node …/capturer.cjs : code.png, le code livré au banc seul (sans donnees.php), même cadre.
 * Images : avant.png, apres.png (juin à novembre 2026), chiffres.png (ce qui change, ce qui ne change pas), planche.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8730', DONNEES = process.env.DONNEES || 'http://127.0.0.1:8931';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const DU = '2026-06', AU = '2026-11';
const lire = async (regle) => (await fetch(`${DONNEES}/?du=${DU}&au=${AU}${regle ? '&regle=' + regle : ''}`)).json();

/** Le dashboard du banc, Rapports › Efficacité de juin à novembre 2026, la réponse de la règle donnée. */
async function efficacite(b, regle) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  // Rien ne sort de 127.0.0.1.
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/127\.0\.0\.1[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (pa === '/dashboard/rapports/efficacite' && regle !== null) {
      const res = await fetch(`${DONNEES}/?du=${u.searchParams.get('du')}&au=${u.searchParams.get('au')}${regle ? '&regle=' + regle : ''}`);
      return r.fulfill({ status: res.status, contentType: 'application/json; charset=utf-8', body: await res.text() });
    }
    return r.continue();
  });
  const p = await ctx.newPage(), M = '.rpt-module';
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  const lu = async () => { await p.waitForTimeout(300); await p.waitForFunction(s => { const e = document.querySelector(s); return e && !/Lecture /.test(e.innerText); }, M, { timeout: 90000 }); await p.waitForTimeout(250); };
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=rapports', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector(M, { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await lu();
  await p.click(M + ' [data-act="onglet"][data-v="efficacite"]'); await lu();
  await p.fill(M + ' [data-champ="edu"]', DU); await p.dispatchEvent(M + ' [data-champ="edu"]', 'change'); await lu();
  await p.fill(M + ' [data-champ="eau"]', AU); await p.dispatchEvent(M + ' [data-champ="eau"]', 'change'); await lu();
  await p.evaluate(() => document.fonts.ready);
  await p.waitForSelector(M + ' table.rpt-eff', { timeout: 60000 });
  return p;
}
/** Le cadre : de la phrase de résumé au bas du tableau (la note d'en dessous ne change pas). */
async function photo(p, nom) {
  await p.waitForTimeout(300);
  const c = await p.evaluate(() => {
    const m = document.querySelector('.rpt-module'), t = m.querySelector('table.rpt-eff').closest('.card') || m.querySelector('table.rpt-eff');
    const h = m.querySelector('.rpt-valo').previousElementSibling.getBoundingClientRect(), b = t.getBoundingClientRect();
    return { x: Math.floor(b.left) - 8, y: Math.floor(h.top) - 8, width: Math.ceil(b.width) + 16, height: Math.ceil(b.bottom - h.top) + 16 };
  });
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: c }); console.log('✓', nom, JSON.stringify(c));
  return c;
}

/** Un bloc de texte sobre, rendu en image de la largeur donnée. */
async function texte(b, nom, titre, lignes, largeur) {
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#fff;font:14px/1.5 system-ui,sans-serif;color:#2b2b2b}
    .b{width:${largeur - 48}px;padding:20px 24px} h2{font-size:15px;margin:0 0 10px;font-weight:650} pre{margin:0;font:13px/1.6 ui-monospace,Menlo,Consolas,monospace;white-space:pre-wrap}
    .ko{color:#8a1f2b} .ok{color:#2f6b3a} .g{color:#8a8178}</style><div class="b"><h2>${titre}</h2><pre>${lignes}</pre></div>`;
  const ctx = await b.newContext({ viewport: { width: largeur, height: 200 }, deviceScaleFactor: 2 });
  const p = await ctx.newPage(); await p.setContent(html);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom); await ctx.close();
}
/** La planche : une grille de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:${2 * r.largeur}px}
    .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px}
    img{display:block;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}" style="width:${c.l || r.largeur}px"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)), height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await ctx.close();
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const erreurs = [];
  // ETAPE=code : le code livré, au banc seul (sa route, son monthly-summary rendu cohérent), sans donnees.php.
  if (process.env.ETAPE === 'code') {
    const p = await efficacite(b, null); await photo(p, 'code'); await b.close();
    console.log(p.err.length ? 'erreurs de page : ' + p.err.join(' | ') : 'aucune erreur de page'); return;
  }
  let p = await efficacite(b, ''); const cadre = await photo(p, 'avant'); erreurs.push(...p.err); await p.context().close();
  p = await efficacite(b, 'z'); await photo(p, 'apres'); erreurs.push(...p.err); await p.context().close();

  // Ce qui change : les deux réponses du serveur, côte à côte (novembre, puis le total et la valorisation).
  const A = await lire(''), Z = await lire('z'), brut = await (await fetch(`${DONNEES}/?brut=${AU}`)).json();
  const nf = (v, d) => v == null ? '—' : Number(v).toLocaleString('fr-BE', { minimumFractionDigits: d, maximumFractionDigits: d }).replace(/[  ]/g, ' ');
  const eur = v => (v < 0 ? '−' : '') + nf(Math.abs(v), 2) + ' €', pc = v => v == null ? '—' : (v > 0 ? '+' : v < 0 ? '−' : '') + nf(Math.abs(v), 1) + ' %';
  const a = A.mois[A.mois.length - 1], z = Z.mois[Z.mois.length - 1];
  const L = [], w = [30, 22, 22];
  const lg = (nom, x, y, note) => { const ch = x !== y; L.push(`${nom.padEnd(w[0])}${x.padStart(w[1])}${ch ? '<span class="ok">' + y.padStart(w[2]) + '</span>' : '<span class="g">' + 'inchangé'.padStart(w[2]) + '</span>'}${note ? '   <span class="g">' + note + '</span>' : ''}`); };
  L.push(`<b>${'Novembre 2026'.padEnd(w[0])}${'aujourd’hui'.padStart(w[1])}${'proposé'.padStart(w[2])}</b>`);
  lg('CA TTC', eur(a.ca), eur(z.ca), `le Z : ${eur(brut.sales_before_corrections)} ; corrections ${eur(brut.corrections_net_effect)}`);
  lg('  écart au mois d’avant', pc(a.mmPct), pc(z.mmPct));
  lg('L’an dernier', eur(a.n1), eur(z.n1), 'novembre 2025, au Z lui aussi');
  lg('  écart à l’an dernier', pc(a.n1Pct), pc(z.n1Pct));
  lg('Panier', eur(a.panier), eur(z.panier), 'CA ÷ tickets, au lieu du panier de TF Buddy');
  lg('Tickets', nf(a.tickets, 0), nf(z.tickets, 0));
  lg('B2B', eur(a.b2b), eur(z.b2b));
  lg('Matière · Personnel', nf(a.matiere, 1) + ' % · ' + nf(a.personnel, 1) + ' %', nf(z.matiere, 1) + ' % · ' + nf(z.personnel, 1) + ' %', 'les parts de TF Buddy, sur son CA');
  lg('Résultat · marge nette', eur(a.net) + ' · ' + nf(a.marge, 1) + ' %', eur(z.net) + ' · ' + nf(z.marge, 1) + ' %', 'ceux de TF Buddy');
  L.push('');
  L.push(`<b>${'Juin → novembre 2026'.padEnd(w[0])}${'aujourd’hui'.padStart(w[1])}${'proposé'.padStart(w[2])}</b>`);
  lg('CA TTC', eur(A.total.ca), eur(Z.total.ca));
  lg('  écart à l’an dernier', pc(A.total.n1Pct), pc(Z.total.n1Pct));
  lg('Panier', eur(A.total.panier), eur(Z.total.panier));
  lg('B2B, part du CA', nf(A.total.b2b / A.total.ca * 100, 2) + ' %', nf(Z.total.b2b / Z.total.ca * 100, 2) + ' %', 'à l’écran, sans décimale');
  lg('Marge nette', nf(A.total.net / (A.total.ca - A.mois.reduce((s, x) => s + x.tva, 0)) * 100, 2) + ' %', nf(Z.total.net / (Z.total.ca - Z.mois.reduce((s, x) => s + x.tva, 0)) * 100, 2) + ' %', 'résultat ÷ CA hors TVA ; à l’écran, une décimale');
  lg('Valeur estimée du magasin', nf(A.valorisation.valeur, 0) + ' €', nf(Z.valorisation.valeur, 0) + ' €', 'résultat annuel × 4,5 : le CA s’y simplifie');
  lg('  CA annuel hors TVA', nf(A.valorisation.caAnnuel, 0) + ' €', nf(Z.valorisation.caAnnuel, 0) + ' €');
  lg('  à 15 % de marge', nf(A.valorisation.cible, 0) + ' €', nf(Z.valorisation.cible, 0) + ' €');
  await texte(b, 'chiffres', 'Ce qui change, ce qui ne change pas (les deux réponses du serveur)', L.join('\n'), cadre.width);

  await planche(b, {
    titre: '08 · Rapports › Efficacité : le CA du rapport de caisse, comme ailleurs',
    question: 'L’Efficacité montre le CA après corrections (total_sales du résumé mensuel de TF Buddy) ; Les chiffres › Mois, la Semaine et le PDF du mois montrent le CA du rapport de caisse (le Z, avant corrections). Mois fictifs, juin à novembre 2026 ; en novembre, 299,40 € de corrections séparent les deux.',
    largeur: cadre.width,
    lignes: [
      [{ t: 'Aujourd’hui', s: 'le CA après corrections : novembre ' + nf(a.ca, 0) + ' €', f: 'avant.png' }, { t: 'Proposé', s: 'le CA du rapport de caisse : novembre ' + nf(z.ca, 0) + ' €, le chiffre du Mois', f: 'apres.png' }],
      [{ t: 'Ce qui dépend de ce CA dans la page', s: 'en vert, ce qui bouge ; le reste est rendu par TF Buddy et ne bouge pas', f: 'chiffres.png' }],
    ],
  }, 'planche.png');
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
