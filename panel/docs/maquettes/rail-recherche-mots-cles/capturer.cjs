/* Recherche du rail : les mots qu'on tape vraiment (05/12/2026, Sam : « je ne voyais pas dans le search bar » — royalties,
 * système de caisse, Stripe Connect). Captures au banc, TF Buddy simulé, données FICTIVES ; rien ne s'écrit.
 * AVANT : la vraie case, le mot tapé au clavier. APRÈS : la vraie case, la liste proposée posée dans le DOM par ce script
 * (le code du dashboard n'est pas touché).
 *   TMPDIR=… BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8771 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/rail-recherche-mots-cles/capturer.cjs        (depuis la racine du dépôt)
 * Images : avant-<mot>.png, apres-<mot>.png, planche.png.
 * Le code : `node …/capturer.cjs code` tape dans la vraie case, vérifie chaque mot et chaque geste, et fait code-<mot>.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8771';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3 }) + '.banc-magasin';
const L = 246, H = 250;

/* Ce qui est proposé : [mot tapé, lignes]. Une ligne : [icône prise sur, libellé, page, mot-clé ou null]. Trouvée par un mot-clé, la ligne
 * a deux étages, comme celle de TF Buddy : le libellé, puis dessous en gris le mot-clé et la page (rien n'est coupé). */
const CAS = [
  ['redevances', [['tresorerie', 'Redevances', 'Trésorerie', null]]],
  ['royalties', [['tresorerie', 'Redevances', 'Trésorerie', 'royalties']]],
  ['stripe', [['boutique', 'Paiements', 'Boutique en ligne', 'Stripe Connect']]],
  ['licence', [['reglages', 'Abonnement', 'Réglages TF Buddy', 'licence']]],
  ['caisse', [['caisse', 'Caisse', null, null], ['produits', 'En caisse', 'Produits', null], ['reglages', 'Abonnement', 'Réglages TF Buddy', 'système de caisse']]],
];
const AVANT = ['redevances', 'royalties', 'stripe', 'licence', 'caisse'];

async function page(b) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(r.request().url()) || /^(data|blob):/.test(r.request().url()) ? r.continue() : r.abort());
  await ctx.route('**/api/cockpit/acces/moi', r => r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }));
  const p = await ctx.newPage();
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=ops', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rq', { timeout: 60000 }); await p.waitForTimeout(6000);
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  return p;
}
const taper = async (p, q) => { await p.fill('#db-rq', ''); await p.type('#db-rq', q, { delay: 30 }); await p.waitForTimeout(250); };
const cadre = async p => { const y = await p.$eval('.db-rq', e => Math.max(0, Math.round(e.getBoundingClientRect().top) - 10)); return { x: 0, y, width: L, height: H }; };
const lignes = p => p.$$eval('#db-rail .db-rq-res .sidebar__item', X => X.map(x => x.innerText.replace(/\s+/g, ' ').trim()));

/** Le code : la vraie case, tapée au clavier ; chaque mot et chaque geste vérifiés, puis code-<mot>.png. */
async function code(b) {
  const ok = (c, m) => { if (!c) { throw new Error('KO : ' + m); } console.log('  ok', m); };
  const p = await page(b);
  const attendu = {
    redevances: ['Redevances Trésorerie'], royalties: ['Redevances royalties · Trésorerie'], frais: ['Frais Trésorerie'],
    stripe: ['Paiements Stripe Connect · Boutique en ligne'], 'stripe connect': ['Paiements Stripe Connect · Boutique en ligne'],
    licence: ['Abonnement licence · Réglages TF Buddy'], 'systeme de caisse': ['Abonnement système de caisse · Réglages TF Buddy'],
    caisse: ['Caisse', 'En caisse Produits', 'Abonnement système de caisse · Réglages TF Buddy'],
    abonnement: ['Abonnement Réglages TF Buddy'], per: ['Période Rapports', 'Périodes Produits', 'Pertes Produits'],
  };
  for (const [q, A] of Object.entries(attendu)) {
    await taper(p, q);
    const X = (await lignes(p)).slice(0, -1);
    ok(JSON.stringify(X) === JSON.stringify(A), `« ${q} » : ${X.join(' | ') || 'rien'}`);
    if (CAS.some(c => c[0] === q)) { await p.screenshot({ path: path.join(OUT, `code-${q}.png`), clip: await cadre(p) }); }
  }
  await taper(p, 'royal');
  ok(await p.$eval('#db-rail .db-rq-res .rq-1 small b', x => x.innerText === 'royal'), 'la partie tapée du mot-clé est en gras');
  ok(await p.$eval('#db-rq', i => document.activeElement === i && i.value === 'royal'), 'la case garde la main pendant la frappe');
  await p.keyboard.press('Enter'); await p.waitForTimeout(2500);
  ok(/vue=tresorerie/.test(p.url()) && await p.evaluate(() => [...document.querySelectorAll('.tr-ong button.on')].some(x => x.innerText.trim() === 'Redevances')), 'Entrée sur « royal » ouvre Trésorerie › Redevances');
  await taper(p, 'frais'); await p.keyboard.press('Enter'); await p.waitForTimeout(2000);
  ok(await p.evaluate(() => [...document.querySelectorAll('.tr-ong button.on')].some(x => x.innerText.trim() === 'Frais')), 'déjà dans la Trésorerie, « frais » passe à l’onglet Frais');
  await taper(p, 'stripe'); await p.keyboard.press('Enter'); await p.waitForTimeout(2500);
  ok(/vue=boutique/.test(p.url()) && await p.evaluate(() => [...document.querySelectorAll('.page-tabs__tab.is-on')].some(x => x.innerText.trim() === 'Paiements')), '« stripe » ouvre Boutique en ligne › Paiements');
  await taper(p, 'licence'); await p.locator('#db-rail .db-rq-res [data-rqi="0"]').click(); await p.waitForTimeout(2500);
  ok(/vue=reglages/.test(p.url()) && await p.evaluate(() => [...document.querySelectorAll('.page-tabs__tab.is-on')].some(x => x.innerText.trim() === 'Abonnement')), 'un clic sur « licence » ouvre Réglages TF Buddy › Abonnement');
  await p.context().close();
}

(async () => {
  const b = await pw.chromium.launch();
  if (process.argv[2] === 'code') { await code(b); await b.close(); return; }
  const p = await page(b);
  // AVANT : la vraie case.
  for (const q of AVANT) {
    await taper(p, q);
    console.log('avant', q.padEnd(11), '→', (await lignes(p)).join(' | '));
    await p.screenshot({ path: path.join(OUT, `avant-${q}.png`), clip: await cadre(p) });
  }
  // Les icônes : celles des vraies lignes (la page tapée, sa première ligne).
  const ico = {};
  for (const [v, q] of [['tresorerie', 'trésorerie'], ['boutique', 'boutique'], ['reglages', 'réglages tf'], ['caisse', 'caisse'], ['produits', 'produits']]) {
    await taper(p, q);
    ico[v] = await p.$eval('#db-rail .db-rq-res .sidebar__item svg', s => s.outerHTML);
  }
  // APRÈS : la même case, la liste proposée posée dans le DOM.
  await p.addStyleTag({ content: `.db-rq-res .mq-2 .sidebar__item-label{white-space:normal;line-height:1.3}
    .db-rq-res .mq-2 .sidebar__item-label small{display:block;margin:0;padding:0;max-width:none;white-space:normal;overflow:visible;line-height:1.35}
    .db-rq-res .mq-2 .sidebar__item-label small b{font-weight:600;color:#6d655d}` });
  for (const [q, R] of CAS) {
    await taper(p, q);
    await p.evaluate(([q, R, ico]) => {
      const esc = s => s.replace(/&/g, '&amp;').replace(/</g, '&lt;');
      const norm = s => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
      // Le gras : où q commence un mot du texte (comme rqMot).
      const fort = t => { const s = norm(t); let k = s.indexOf(norm(q)); while (k > 0 && /[a-z0-9]/.test(s[k - 1])) { k = s.indexOf(norm(q), k + 1); } return k < 0 ? esc(t) : esc(t.slice(0, k)) + '<b>' + esc(t.slice(k, k + q.length)) + '</b>' + esc(t.slice(k + q.length)); };
      const res = document.querySelector('#db-rail .db-rq-res');
      const tfb = res.querySelector('.db-rq-tfb'); tfb.classList.remove('rq-1');
      res.querySelectorAll('.db-rq-vide, .sidebar__item:not(.db-rq-tfb)').forEach(x => x.remove());
      const h = R.map(([v, lib, pg, mot], i) => `<button type="button" class="sidebar__item${i === 0 ? ' rq-1' : ''}${mot ? ' mq-2' : ''}">${ico[v]}<span class="sidebar__item-label">${mot ? esc(lib) + '<small>' + fort(mot) + ' · ' + esc(pg) + '</small>' : fort(lib)}</span>${pg && !mot ? `<small>${esc(pg)}</small>` : ''}</button>`).join('');
      tfb.insertAdjacentHTML('beforebegin', h);
    }, [q, R, ico]);
    await p.waitForTimeout(200);
    console.log('après', q.padEnd(11), '→', (await lignes(p)).join(' | '));
    await p.screenshot({ path: path.join(OUT, `apres-${q}.png`), clip: await cadre(p) });
  }
  await p.context().close();
  // La planche : avant au-dessus, après dessous, mot par mot.
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const note = { redevances: 'l’onglet Redevances de la Trésorerie entre dans la liste', royalties: 'le mot du panel TF Buddy', stripe: 'Stripe Connect : les paiements de la boutique en ligne', licence: 'la licence TF Buddy du magasin', caisse: 'les pages d’abord, puis « système de caisse »' };
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 20px;font-size:15px} h2{font-size:16px;margin:18px 0 8px}
    .r{display:flex;gap:22px} .c{flex:0 0 ${L}px} .t{font-weight:650;font-size:15px;margin:0 0 2px} .s{color:#666;font-size:12.5px;margin:0 0 8px;min-height:34px}
    img{display:block;width:${L}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>Recherche du rail : les mots qu’on tape vraiment</h1><p class="q">« Aller à une page… » ne compare que le libellé des pages et des onglets. Proposé : les onglets de la Trésorerie dans la liste, et quelques mots-clés.</p>
    <h2>Avant (la case en ligne)</h2><div class="r">${AVANT.map(q => `<div class="c"><p class="t">« ${q} »</p><img src="${img('avant-' + q + '.png')}"></div>`).join('')}</div>
    <h2>Après (proposé)</h2><div class="r">${CAS.map(([q]) => `<div class="c"><p class="s">${note[q]}</p><img src="${img('apres-' + q + '.png')}"></div>`).join('')}</div>`;
  const ctx = await b.newContext({ viewport: { width: 1420, height: 300 }, deviceScaleFactor: 2 });
  const pl = await ctx.newPage(); await pl.setContent(html); await pl.waitForTimeout(300);
  await pl.screenshot({ path: path.join(OUT, 'planche.png'), fullPage: true }); console.log('✓ planche.png');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
