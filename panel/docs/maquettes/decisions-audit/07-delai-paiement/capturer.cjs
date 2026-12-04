/* Décision 07 de l'audit du 04/12/2026 (part 4, point 5) : le délai de paiement d'une entreprise, dans Clients ›
 * Entreprises › Données de base. Le différé et la remise partent par PATCH /panel/shops/{s}/b2b/clients/{id} (comme le
 * panel) ; le délai part encore par PATCH /clients/{id}, que la spécification de TF Buddy dit fermé aux champs commerciaux.
 * Captures au banc, TF Buddy simulé, données FICTIVES (Hainaut Assurances, n° 800). Les deux enregistrements partent au
 * TF Buddy simulé du banc, pour lire les corps que le cockpit envoie (banc-clients-ecrit.json, dans le TMPDIR du banc) ;
 * le « après » est l'écran réel modifié dans la page : le code du dashboard n'est pas touché.
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8762 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   BANC_TMP=<le même dossier> node panel/docs/maquettes/decisions-audit/07-delai-paiement/capturer.cjs [code]   (depuis la racine du dépôt)
 * Images : avant.png (le délai modifiable), apres.png (le délai lu, comme le panel), requete-avant.png (le délai 14 → 30 :
 * ce qui part), requete-apres.png (la remise 5 → 7 : ce qui part, le délai ne part plus), planche.png : sur le code d'avant
 * le 04/12/2026. Avec « code » : code.png, la fenêtre réelle une fois codée, et ce qui part quand la remise change. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), os = require('os');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8762', TMP = process.env.BANC_TMP || os.tmpdir();
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const ID = 800, JOURNAL = path.join(TMP, 'banc-clients-ecrit.json');

async function page(b) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 1, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob|file):/.test(u) ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    return r.continue();   // le banc seul : ses écritures vont au TF Buddy simulé
  });
  const p = await ctx.newPage();
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=clients', { waitUntil: 'domcontentloaded' });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.waitForSelector(`[data-act="e-sel"][data-id="${ID}"]`, { timeout: 90000 });
  await p.click(`[data-act="e-sel"][data-id="${ID}"] >> nth=0`);
  await p.waitForSelector('[data-act="e-base"]', { timeout: 90000 }); await p.waitForTimeout(800);
  await p.click('[data-act="e-base"] >> nth=0');
  await p.waitForSelector('.pcl-fen .confirm__box'); await p.waitForTimeout(600);
  return p;
}
/** Enregistre la fenêtre et rend les écritures qu'elle a faites au TF Buddy simulé. */
async function enregistrer(p) {
  try { fs.unlinkSync(JOURNAL); } catch (e) { /* rien à effacer */ }
  const rep = p.waitForResponse(r => r.request().method() === 'POST' && /\/api\/cockpit\//.test(r.url()));
  await p.click('.pcl-fen [data-act="e-base-ok"]');
  const r = await rep; await p.waitForTimeout(1200);
  return { statut: r.status(), ecrits: fs.existsSync(JOURNAL) ? JSON.parse(fs.readFileSync(JOURNAL, 'utf8')) : [] };
}

/** Un bloc de texte sobre (une requête), rendu en image de la largeur donnée. */
async function texte(b, nom, titre, lignes, largeur) {
  const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;');
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#fff;font:14px/1.5 system-ui,sans-serif;color:#2b2b2b}
    .b{width:${largeur - 48}px;padding:20px 24px} h2{font-size:15px;margin:0 0 10px;font-weight:650} pre{margin:0;font:13.5px/1.55 ui-monospace,Menlo,Consolas,monospace;white-space:pre-wrap}
    .ko{color:#8a1f2b} .ok{color:#2f6b3a} .g{color:#8a8178}</style><div class="b"><h2>${esc(titre)}</h2><pre>${lignes}</pre></div>`;
  const ctx = await b.newContext({ viewport: { width: largeur, height: 200 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage(); await p.setContent(html);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom); await ctx.close();
}

/** La planche : une grille de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:1560px}
    .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px;max-width:${r.largeur}px}
    img{display:block;width:${r.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)), height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await ctx.close();
}

(async () => {
  await fetch(BASE + '/banc/clients-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const erreurs = [];
  if (process.argv[2] === 'code') {
    const p = await page(b);
    const bx = await p.$eval('.pcl-fen .confirm__box', e => { const r = e.getBoundingClientRect(); return { x: r.x, y: r.y, width: r.width, height: r.height }; });
    const y = Math.max(0, Math.floor(bx.y - 16));
    await p.waitForTimeout(300);
    await p.screenshot({ path: path.join(OUT, 'code.png'), clip: { x: Math.max(0, Math.floor(bx.x - 16)), y, width: Math.ceil(bx.width + 32), height: Math.min(940 - y, Math.ceil(bx.height + 32)) } }); console.log('✓ code');
    console.log('un champ délai :', await p.$$eval('.pcl-fen input[data-f="delai"]', L => L.length));
    await p.fill('.pcl-fen input[data-f="remise"]', '7');
    const e = await enregistrer(p);
    console.log('la remise 5 → 7 :', e.statut, JSON.stringify(e.ecrits));
    console.log(p.err.length ? 'erreurs de page : ' + p.err.join(' | ') : 'aucune erreur de page');
    await b.close(); return;
  }

  // Avant : « Données de base », le délai modifiable sous « Conditions ».
  let p = await page(b);
  const bx = await p.$eval('.pcl-fen .confirm__box', e => { const r = e.getBoundingClientRect(); return { x: r.x, y: r.y, width: r.width, height: r.height }; });
  const CADRE = { x: Math.max(0, Math.floor(bx.x - 16)), y: Math.max(0, Math.floor(bx.y - 16)), width: Math.ceil(bx.width + 32), height: Math.min(940 - Math.max(0, Math.floor(bx.y - 16)), Math.ceil(bx.height + 32)) };
  const photo = async nom => { await p.waitForTimeout(300); await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: CADRE }); console.log('✓', nom); };
  const delai = await p.$eval('.pcl-fen input[data-f="delai"]', e => e.value);
  await photo('avant');
  // Ce qui part aujourd'hui : le délai seul changé (14 → 30).
  await p.fill('.pcl-fen input[data-f="delai"]', '30');
  const av = await enregistrer(p);
  erreurs.push(...p.err); await p.context().close();

  // Après : le délai se lit (comme le nouvel écran Entreprises du panel), il se choisit à chaque facture différée.
  await fetch(BASE + '/banc/clients-raz');
  p = await page(b);
  await p.evaluate(j => {
    const l = document.querySelector('.pcl-fen input[data-f="delai"]').closest('label');
    const d = document.createElement('div'); d.className = 'pcl-champ';
    d.innerHTML = `<span>Délai de paiement</span><p style="margin:0;padding:9px 0;font-size:14px">${j} jours <span class="pcl-aide">· se choisit à chaque facture différée</span></p>`;
    l.replaceWith(d);
  }, delai);
  await photo('apres');
  // Ce qui part avec l'option retenue : la remise seule changée (5 → 7), par la route du panel ; le délai ne part plus.
  await p.fill('.pcl-fen input[data-f="remise"]', '7');
  const ap = await enregistrer(p);
  erreurs.push(...p.err); await p.context().close();

  const req = e => `${e[0]} /api/v1${e[1]}\n${JSON.stringify(e[2])}`;
  console.log('avant :', av.statut, JSON.stringify(av.ecrits)); console.log('après :', ap.statut, JSON.stringify(ap.ecrits));
  await texte(b, 'requete-avant', 'Le délai changé de ' + delai + ' à 30 jours : ce qui part à TF Buddy',
    `<span class="g">(le compte TF Buddy du magasin)</span>\n` + av.ecrits.map(req).join('\n\n') +
    `\n\n<span class="ko">La spécification de TF Buddy : PATCH /clients/{id} « rejette les champs commerciaux du magasin » ; payment_terms n’est pas dans ses champs (ClientGlobalUpdateInput) → 422 « No permitted fields » attendu.</span>\n<span class="g">Le panel : son nouvel écran Entreprises ne l’envoie pas ; son ancien écran (Client/b2b) l’envoie ainsi.</span>`, 760);
  await texte(b, 'requete-apres', 'La remise changée de 5 à 7 % : ce qui part à TF Buddy',
    `<span class="g">(le compte TF Buddy du magasin, comme le panel)</span>\n` + ap.ecrits.map(req).join('\n\n') +
    `\n\n<span class="ok">Le délai ne part plus d’ici.</span> <span class="g">Il se choisit à chaque facture différée (Factures, prérempli du délai du client) : POST …/transactions/generate-deferral { …, "term_payment": 30 }.</span>`, 760);

  await planche(b, {
    titre: '07 · Clients › Entreprises : le délai de paiement',
    question: 'Le différé et la remise d’une entreprise partent par la route du panel ; le délai part encore par PATCH /clients/{id}, que TF Buddy dit fermé aux conditions du magasin. Aucune autre route ne l’accepte en modification.',
    largeur: 760,
    lignes: [
      [{ t: 'Avant · le délai modifiable', s: 'il part seul par PATCH /clients/{id} quand on le change', f: 'avant.png' },
        { t: 'Après · le délai lu, comme le panel (recommandé)', s: 'il se choisit à chaque facture différée, déjà dans Factures', f: 'apres.png' }],
      [{ t: 'Ce qui part · avant', s: 'la route que la spécification ferme à payment_terms', f: 'requete-avant.png' },
        { t: 'Ce qui part · après', s: 'seuls le différé et la remise, par la route du panel', f: 'requete-apres.png' }],
    ],
  }, 'planche.png');
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
