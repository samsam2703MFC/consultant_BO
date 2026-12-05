/* Décision 25 de l'audit complet du 05/12/2026 (part 9, A3) : le prix d'un produit composé (L, XL, XXL), La roue ›
 * Réglages TF Buddy › Paramètres de vente. Aujourd'hui tout prix positif passe, sans remarque (1 000 000 € compris).
 * Décidé : avertir au-delà de 100 €, sans refuser.
 * Captures au banc, TF Buddy simulé, données FICTIVES ; rien ne sort de 127.0.0.1. L'avant est l'écran réel ; les deux
 * après sont l'écran réel modifié dans la page par ce script : les mots viennent de la règle `avertir` (plus bas), le code
 * du dashboard n'est pas touché. Rien n'est enregistré.
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 \
 *     php -S 127.0.0.1:8780 panel/docs/maquettes/clients-panel/banc/banc.php &                (depuis la racine du dépôt)
 *   BANC=http://127.0.0.1:8780 node panel/docs/maquettes/decisions-audit-complet/25-compose-avertir-100/capturer.cjs
 * Images : avant.png, apres-A.png (recommandé : la phrase sous les trois champs, comme l'ordre des tailles), apres-B.png
 * (le mot sous le champ) ; les mêmes avec l'ordre des tailles en plus : avant-ordre.png, apres-A-ordre.png,
 * apres-B-ordre.png ; planche.png.
 *
 * ETAPE=code (05/12/2026, la décision est codée, variante A) : le code du dépôt tel quel, au banc, sans rien écrire dans
 * la page. `code.png` (XXL à 129,90 €, le cadrage d'apres-A.png) et `code-ordre.png` (avec L au-dessus de XL, celui
 * d'apres-A-ordre.png), comparés point par point aux deux maquettes ; puis les essais du NOTE : 100 → rien, 100,01 → la
 * phrase pendant la frappe sans redessiner, un champ vide ou « abc » → rien, 129,90 puis « Enregistrer » → 200,
 * « Enregistré. », ce que le TF Buddy simulé a reçu (BANC_TMP : le dossier temporaire du banc), et la phrase à
 * l'ouverture (`code-ouverture.png`). Le banc est remis à zéro avant et après (/banc/reglages-raz).
 *   ETAPE=code BANC=http://127.0.0.1:8730 BANC_TMP=<TMPDIR du banc> node panel/docs/maquettes/decisions-audit-complet/25-compose-avertir-100/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8780';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const PLAFOND = 100, TAILLES = ['L', 'XL', 'XXL'];

/** La règle proposée (à poser dans reglages.js à la place d'ordreTailles) : l'ordre des tailles, puis les prix au-delà
 *  de 100 €, en UNE phrase ; '' quand il n'y a rien à dire. Un avertissement, jamais un refus. */
const nombre = v => { const x = parseFloat(String(v == null ? '' : v).replace(',', '.')); return isFinite(x) ? x : null; };
const auDela = P => TAILLES.filter(t => { const x = nombre(P && P[t]); return x != null && x > PLAFOND; });
function avertir(P) {
  const [l, xl, xxl] = TAILLES.map(t => nombre(P && P[t]));
  const L = [l != null && xl != null && l > xl ? 'L coûte plus que XL' : '', xl != null && xxl != null && xl > xxl ? 'XL coûte plus que XXL' : ''].filter(Boolean);
  const H = auDela(P);
  if (H.length) { L.push((H.length > 1 ? H.slice(0, -1).join(', ') + ' et ' + H[H.length - 1] + ' dépassent ' : H[0] + ' dépasse ') + PLAFOND + ' €'); }
  if (!L.length) { return ''; }
  return L.join(', ') + (L.length === 1 && H.length === 1 ? ' : vérifiez le prix avant d’enregistrer.' : ' : vérifiez les prix avant d’enregistrer.');
}
/** La phrase d'aujourd'hui (reglages.js, ordreTailles), pour la variante B qui la garde telle quelle. */
function ordreTailles(P) {
  const [l, xl, xxl] = TAILLES.map(t => nombre(P && P[t]));
  const L = [l != null && xl != null && l > xl ? 'L coûte plus que XL' : '', xl != null && xxl != null && xl > xxl ? 'XL coûte plus que XXL' : ''].filter(Boolean);
  return L.length ? L.join(', ') + ' : vérifiez les prix avant d’enregistrer.' : '';
}

async function page(b, ecrit) {
  const ctx = await b.newContext({ viewport: { width: 980, height: 900 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/127\.0\.0\.1[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.fallback() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (r.request().method() !== 'GET' && !(ecrit && pa === '/dashboard/reglages/vente/composes')) { return r.abort(); }   // rien ne s'enregistre ici (ETAPE=code : les prix composés seuls, au banc)
    return r.fallback();
  });
  const p = await ctx.newPage();
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=reglages&rg=vente', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.rgl-prix input', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.waitForTimeout(800);
  return p;
}
/** La saisie du magasin, puis le cadre : la carte « Produits composés ». */
async function saisir(p, P) {
  for (const t of TAILLES) { await p.fill(`.rgl-prix input[data-v="${t}"]`, P[t]); }
  await p.evaluate(() => { if (document.activeElement) { document.activeElement.blur(); } }); await p.waitForTimeout(300);
}
async function photo(p, nom) {
  await p.waitForTimeout(250);
  const c = await p.evaluate(() => { const r = document.querySelector('.rgl-prix').closest('.rgl-carte').getBoundingClientRect(); return { x: Math.round(r.left + scrollX) - 12, y: Math.round(r.top + scrollY) - 12, width: Math.round(r.width) + 24, height: Math.round(r.height) + 24 }; });
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: c, fullPage: true }); console.log('✓', nom);
}
/** A : la phrase de la règle dans le paragraphe d'avertissement existant ([data-ordre], .cai-att.rgl-p). */
const varianteA = (p, P) => p.evaluate(t => { const x = document.querySelector('[data-ordre]'); x.textContent = t; x.hidden = !t; }, avertir(P));
/** B : « Plus de 100 € » sous chaque champ concerné, même couleur de texte ; la phrase de l'ordre reste comme aujourd'hui. */
const varianteB = (p, P) => p.evaluate(([H, plafond]) => {
  document.querySelector('.rgl-prix').style.alignItems = 'flex-start';   // les trois champs restent alignés en haut
  H.forEach(t => { const l = document.querySelector(`.rgl-prix input[data-v="${t}"]`).closest('.rgl-champ'); l.insertAdjacentHTML('beforeend', `<span class="cai-att" style="font-size:12px">Plus de ${plafond} €</span>`); });
}, [auDela(P), PLAFOND]);

/** Deux PNG comparés point par point (décodés dans une page) : le nombre de points qui diffèrent, -1 si les tailles diffèrent. */
async function comparer(b, f1, f2) {
  const a = fs.readFileSync(path.join(OUT, f1)), c = fs.readFileSync(path.join(OUT, f2));
  if (a.equals(c)) { return 'identiques à l’octet'; }
  const ctx = await b.newContext(); const p = await ctx.newPage();
  const n = await p.evaluate(async ([x, y]) => {
    const lire = async u => { const i = new Image(); i.src = u; await i.decode(); const k = document.createElement('canvas'); k.width = i.width; k.height = i.height; const g = k.getContext('2d'); g.drawImage(i, 0, 0); return g.getImageData(0, 0, i.width, i.height); };
    const A = await lire(x), B = await lire(y); if (A.width !== B.width || A.height !== B.height) { return -1; }
    let d = 0; for (let i = 0; i < A.data.length; i += 4) { if (A.data[i] !== B.data[i] || A.data[i + 1] !== B.data[i + 1] || A.data[i + 2] !== B.data[i + 2] || A.data[i + 3] !== B.data[i + 3]) { d++; } }
    return d;
  }, ['data:image/png;base64,' + a.toString('base64'), 'data:image/png;base64,' + c.toString('base64')]);
  await ctx.close();
  return n === 0 ? 'identiques au point près' : n < 0 ? 'TAILLES DIFFÉRENTES' : n + ' points diffèrent';
}
const phrase = p => p.$eval('[data-ordre]', x => x.hidden ? '' : x.textContent);

/** ETAPE=code : le code du dépôt au banc, rien d'écrit dans la page par ce script. */
async function etapeCode(b) {
  const R = { images: {}, essais: {} }, erreurs = [];
  const attendu = (quoi, vu, voulu) => { R.essais[quoi] = vu; if (JSON.stringify(vu) !== JSON.stringify(voulu)) { throw new Error(quoi + ' : « ' + JSON.stringify(vu) + ' », attendu « ' + JSON.stringify(voulu) + ' »'); } };
  await fetch(BASE + '/banc/reglages-raz');
  // Les deux cadrages de la variante A, par le code.
  for (const [nom, maquette, P] of [['code', 'apres-A.png', { L: '9,90', XL: '12,90', XXL: '129,90' }], ['code-ordre', 'apres-A-ordre.png', { L: '19,90', XL: '12,90', XXL: '129,90' }]]) {
    const p = await page(b);
    await saisir(p, P);
    attendu(nom + ' : la phrase', await phrase(p), avertir(P));
    await photo(p, nom);
    R.images[nom + '.png'] = 'face à ' + maquette + ' : ' + await comparer(b, maquette, nom + '.png');
    erreurs.push(...p.err); await p.context().close();
  }
  // Pendant la frappe, sans redessiner : le champ reste le même nœud, garde la main et le curseur.
  const p = await page(b, true);
  const xxl = '.rgl-prix input[data-v="XXL"]';
  attendu('à l’ouverture (9,90 / 12,90 / 15,90)', await phrase(p), '');
  await p.evaluate(s => { window.__champ = document.querySelector(s); }, xxl);
  await p.click(xxl); await p.fill(xxl, ''); await p.type(xxl, '100');
  attendu('100', await phrase(p), '');
  await p.type(xxl, ',0'); attendu('100,0', await phrase(p), '');
  await p.type(xxl, '1'); attendu('100,01', await phrase(p), 'XXL dépasse 100 € : vérifiez le prix avant d’enregistrer.');
  attendu('100,01 : le même champ, la main et le curseur gardés', await p.evaluate(s => { const x = document.querySelector(s); return [x === window.__champ, document.activeElement === x, x.selectionStart, x.value]; }, xxl), [true, true, 6, '100,01']);
  await p.fill(xxl, ''); attendu('champ vide', await phrase(p), '');
  await p.type(xxl, 'abc'); attendu('« abc »', await phrase(p), '');
  await p.fill(xxl, '100,00'); attendu('100,00', await phrase(p), '');
  // 129,90 puis « Enregistrer » : non bloquant.
  await p.fill(xxl, '129,90'); attendu('129,90', await phrase(p), 'XXL dépasse 100 € : vérifiez le prix avant d’enregistrer.');
  const [rep] = await Promise.all([p.waitForResponse(r => /\/dashboard\/reglages\/vente\/composes$/.test(new URL(r.url()).pathname) && r.request().method() === 'POST'), p.click('[data-act="composes-ok"]')]);
  attendu('« Enregistrer » : le code HTTP', rep.status(), 200);
  await p.waitForSelector('.cai-msg', { timeout: 15000 });
  attendu('« Enregistrer » : le message', await p.$eval('.cai-msg', x => x.textContent.trim()), 'Enregistré.');
  attendu('après l’écriture : la phrase reste', await phrase(p), 'XXL dépasse 100 € : vérifiez le prix avant d’enregistrer.');
  if (process.env.BANC_TMP) {
    const recu = JSON.parse(fs.readFileSync(path.join(process.env.BANC_TMP, 'banc-reglages-ecrit.json'), 'utf8'));
    attendu('ce que le TF Buddy simulé a reçu', recu, { quoi: 'composes', corps: { prices: { L: '9.90', XL: '12.90', XXL: '129.90' } } });
  }
  erreurs.push(...p.err); await p.context().close();
  // À l'ouverture : le prix enregistré dépasse 100 €, la phrase est là sans rien saisir.
  const q = await page(b);
  attendu('à l’ouverture, 129,90 € enregistré', [await phrase(q), await q.$eval(xxl, x => x.value)], ['XXL dépasse 100 € : vérifiez le prix avant d’enregistrer.', '129,90']);
  await photo(q, 'code-ouverture');
  erreurs.push(...q.err); await q.context().close();
  await fetch(BASE + '/banc/reglages-raz');
  console.log(JSON.stringify(R, null, 1));
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
  if (erreurs.length) { throw new Error('erreurs de page'); }
}

/** La planche : une grille de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:${r.largeur * 2 + 24}px}
    h2{font-size:14px;font-weight:650;margin:0 0 10px;color:#555;text-transform:uppercase;letter-spacing:.06em}
    .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 auto;width:${r.largeur}px}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:38px}
    img{display:block;width:${r.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `${l.h ? `<h2>${l.h}</h2>` : ''}<div class="r">${l.c.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)), height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await ctx.close();
}

(async () => {
  await fetch(BASE + '/banc/reglages-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  if (process.env.ETAPE === 'code') { try { await etapeCode(b); } finally { await b.close(); } return; }
  const erreurs = [], dit = {};
  // Deux saisies : XXL au-delà de 100 € ; la même avec L au-dessus de XL (l'avertissement d'aujourd'hui).
  const CAS = [['', { L: '9,90', XL: '12,90', XXL: '129,90' }], ['-ordre', { L: '19,90', XL: '12,90', XXL: '129,90' }]];
  for (const [suf, P] of CAS) {
    for (const v of ['avant', 'apres-A', 'apres-B']) {
      const p = await page(b);
      await saisir(p, P);
      const auj = await p.$eval('[data-ordre]', x => x.hidden ? '' : x.textContent);
      if (auj !== ordreTailles(P)) { throw new Error('la phrase d’aujourd’hui a changé : « ' + auj + ' »'); }
      if (v === 'apres-A') { await varianteA(p, P); }
      if (v === 'apres-B') { await varianteB(p, P); }
      await photo(p, v + suf);
      erreurs.push(...p.err); await p.context().close();
    }
    dit[suf] = { avant: ordreTailles(P) || '(rien)', A: avertir(P), B: auDela(P).map(t => t + ' : Plus de ' + PLAFOND + ' €').join(' ; ') + (ordreTailles(P) ? ' + « ' + ordreTailles(P) + ' »' : '') };
  }
  console.log(JSON.stringify(dit, null, 1));
  // La règle, sur d'autres saisies (les mots exacts) :
  [{ L: '100', XL: '100,00', XXL: '100' }, { L: '100,01', XL: '120', XXL: '150' }, { L: '9,90', XL: '120', XXL: '150' }, { L: '150', XL: '120', XXL: '110' }, { L: '', XL: 'abc', XXL: '1000000' }]
    .forEach(P => console.log(JSON.stringify(P), '→', avertir(P) || '(rien)'));

  await planche(b, {
    titre: '25 · Réglages TF Buddy › Paramètres de vente : un prix de produit composé au-delà de 100 €',
    question: 'Décidé : avertir, sans refuser. L’avertissement existant (l’ordre des tailles) est une phrase ocre sous les trois champs, écrite pendant la frappe ; « Enregistrer » reste permis.',
    largeur: 710,
    lignes: [
      { h: 'XXL à 129,90 €', c: [{ t: 'Aujourd’hui', s: 'Rien n’est dit ; le prix s’enregistre.', f: 'avant.png' },
        { t: 'Proposé A (recommandé)', s: 'La même phrase, au même endroit ; la taille est nommée.', f: 'apres-A.png' },
        { t: 'Proposé B', s: '« Plus de 100 € » sous le champ.', f: 'apres-B.png' }] },
      { h: 'XXL à 129,90 € et L au-dessus de XL', c: [{ t: 'Aujourd’hui', s: 'L’ordre des tailles seul.', f: 'avant-ordre.png' },
        { t: 'Proposé A (recommandé)', s: 'Une seule phrase pour les deux.', f: 'apres-A-ordre.png' },
        { t: 'Proposé B', s: 'Deux endroits : sous le champ, et la phrase de l’ordre.', f: 'apres-B-ordre.png' }] },
    ],
  }, 'planche.png');
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
