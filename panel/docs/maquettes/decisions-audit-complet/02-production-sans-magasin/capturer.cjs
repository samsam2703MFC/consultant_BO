/* Décision 02 de l'audit complet du 05/12/2026 (part 1, A5) : /production ouverte sans ?shop par le siège tombe sur le
 * magasin « 4 », écrit en dur (production.js:37). Proposé : le dernier magasin choisi sur ce poste, sinon la liste.
 * Captures sur le site assemblé (le vrai code de /production, une base de TEST, toute sortie réseau coupée), données
 * FICTIVES : la liste des magasins est celle du banc (Corbais, Gosselies, Halle, Sombreffe), réécrite par Playwright sur
 * /stores (la base de test n'en a pas) ; le plan de la base de test est vide, le cadre s'arrête au-dessus.
 *   php shared/bin/assembler_public.php <dossier>          (depuis la racine du dépôt)
 *   cd <dossier> && COCKPIT_DB_NAME=<base de test> COCKPIT_DB_USER=… COCKPIT_DB_PASSWORD=… COCKPIT_DB_HOST=127.0.0.1 \
 *     COCKPIT_ACCES=ouvert HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 ALL_PROXY=http://127.0.0.1:9 \
 *     php -S 127.0.0.1:8810 -t . router.php &
 *   SITE=http://127.0.0.1:8810 node panel/docs/maquettes/decisions-audit-complet/02-production-sans-magasin/capturer.cjs
 * Images : avant.png (le siège, sans ?shop : « Halle », le magasin 4), apres.png (le magasin retenu par le poste :
 * la page ouverte avec ?shop=3, ce que ferait le code après avoir lu localStorage « pf.shop »), apres-liste.png (rien de
 * retenu : la liste, écran réel modifié dans la page), session-magasin.png (les requêtes d'une session de magasin,
 * relevées aujourd'hui), planche.png. Le code de /production n'est pas touché.
 * ETAPE=code (le code, 05/12/2026, choix de Sam : le magasin ouvert dans le dashboard, clé localStorage cockpit.shop) :
 * code.png (le siège sans ?shop, cockpit.shop = 3 retenu par le dashboard), code-liste.png (rien de retenu : la liste,
 * aucune lecture /production/flux/*), code-session.png (une session de magasin, la mémoire à 4 : ses requêtes, aucune
 * réponse 403). */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, SITE = process.env.SITE || 'http://127.0.0.1:8810';
const MAGASINS = [{ id: 2, nom: 'Corbais', status: 'Ouvert' }, { id: 3, nom: 'Gosselies', status: 'Ouvert' }, { id: 4, nom: 'Halle', status: 'Ouvert' }, { id: 5, nom: 'Sombreffe', status: 'Ouvert' }];
const MAGASIN = { mode: 'console', connecte: true, role: 'franchise', nom: 'Gosselies', shops: ['3'], source: 'code', cockpit: null };
const HEURE = '2026-12-05T09:30:00+01:00';   // un samedi matin, à Bruxelles
const L = 1280;

/** Une page de /production : `moi` (null : le siège du site en accès ouvert), `memoire` (le magasin retenu par le poste). */
async function page(b, adresse, moi, memoire, cle) {
  const ctx = await b.newContext({ viewport: { width: L, height: 760 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.clock.setFixedTime(new Date(HEURE));
  if (memoire) { await ctx.addInitScript(([k, m]) => { localStorage.setItem(k, m); }, [cle || 'pf.shop', memoire]); }
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob|file):/.test(u) ? r.fallback() : r.abort(); });
  const lu = [];
  await ctx.route('**/api/cockpit/**', r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return moi ? r.fulfill({ json: moi }) : r.fallback(); }
    if (pa === '/stores') { return r.fulfill({ json: moi ? MAGASINS.filter(s => moi.shops.includes(String(s.id))) : MAGASINS }); }
    if (/^\/production\/flux\//.test(pa)) {
      const s = u.searchParams.get('shop');
      // Le refus du cockpit pour un magasin hors de la session (shared/src/acces.php, accesRefus).
      if (moi && !moi.shops.includes(String(s))) { lu.push(`${pa}?shop=${s}   → 403`); return r.fulfill({ status: 403, json: { error: 'acces', message: 'Ce magasin n’est pas sur votre session.', shops: moi.shops } }); }
      lu.push(`${pa}?shop=${s}   → 200`);
    }
    return r.fallback();
  });
  const p = await ctx.newPage();
  p.lu = lu; p.err = []; p.on('pageerror', e => p.err.push(e.message));
  p.on('framenavigated', f => { if (f !== p.mainFrame()) { return; } const l = 'page ' + new URL(f.url()).pathname + new URL(f.url()).search.replace(/&?date=[^&]*/, ''); if (lu[lu.length - 1] !== l) { lu.push(l); } });
  await p.goto(SITE + adresse, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.pf-jours', { timeout: 60000 }); await p.waitForTimeout(1800);
  return p;
}
let CADRE = null;
const photo = async (p, nom) => { await p.waitForTimeout(300); await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: CADRE }); console.log('✓', nom); };

/** Un bloc de texte sobre, rendu en image de la largeur donnée. */
async function texte(b, nom, titre, lignes, largeur) {
  const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;');
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#fff;font:14px/1.5 system-ui,sans-serif;color:#2b2b2b}
    .b{width:${largeur - 48}px;padding:20px 24px} h2{font-size:15px;margin:0 0 10px;font-weight:650} pre{margin:0;font:13.5px/1.55 ui-monospace,Menlo,Consolas,monospace;white-space:pre-wrap}
    .ko{color:#8a1f2b} .ok{color:#2f6b3a} .g{color:#8a8178}</style><div class="b"><h2>${esc(titre)}</h2><pre>${lignes}</pre></div>`;
  const ctx = await b.newContext({ viewport: { width: largeur, height: 200 }, deviceScaleFactor: 2 });
  const p = await ctx.newPage(); await p.setContent(html);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom); await ctx.close();
}

/** La planche : une grille de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:${r.largeur}px}
    .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px}
    img{display:block;width:${r.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}"${c.l ? ` style="width:${c.l}px"` : ''}></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)) + 32, height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await ctx.close();
}

/** Le code : la page ouverte sans ?shop, telle que production.js la sert maintenant (sans rien réécrire dans la page). */
async function etapeCode(b) {
  const erreurs = [];
  const etat = p => p.evaluate(() => ({ adresse: location.search.replace(/&?date=[^&]*/, ''), magasin: (document.querySelector('#pf-shop') || { selectedOptions: [{ textContent: '' }] }).selectedOptions[0].textContent, memoire: localStorage.getItem('cockpit.shop') }));
  // Le siège, le dashboard a retenu Gosselies (3) dans ce navigateur.
  let p = await page(b, '/production/', null, '3', 'cockpit.shop');
  const bas = await p.evaluate(() => Math.ceil(document.querySelector('.pf-jours').getBoundingClientRect().bottom));
  CADRE = { x: 0, y: 0, width: L, height: bas + 16 };
  const retenu = await etat(p), luR = p.lu.filter(l => /flux/.test(l));
  await photo(p, 'code'); erreurs.push(...p.err); await p.context().close();
  // Le siège, rien de retenu : la liste ; un clic sur Sombreffe écrit la clé.
  p = await page(b, '/production/', null, null);
  const liste = await etat(p), luL = p.lu.filter(l => /flux/.test(l));
  await photo(p, 'code-liste');
  await p.click('[data-choix="5"]'); await p.waitForTimeout(800);
  const apresClic = await etat(p);
  erreurs.push(...p.err); await p.context().close();
  // Une session de magasin (Gosselies), la mémoire du navigateur à 4 (le siège a ouvert Halle sur ce poste).
  p = await page(b, '/production/', MAGASIN, '4', 'cockpit.shop');
  const mag = p.lu.slice(), fin = await etat(p);
  erreurs.push(...p.err); await p.context().close();
  const r403 = mag.filter(l => /403/.test(l)).length;
  await texte(b, 'code-session', 'Le code · /production/ ouverte sans ?shop',
    `<span class="g">Le siège, cockpit.shop = 3 (le magasin ouvert dans le dashboard)</span>\n  ${retenu.adresse} · « ${retenu.magasin} » · ${luR.join(' ; ')}`
    + `\n\n<span class="g">Le siège, rien de retenu</span>\n  ${liste.adresse} · la liste · lectures /production/flux : ${luL.length}`
    + `\n  un clic sur Sombreffe → ${apresClic.adresse} · cockpit.shop = ${apresClic.memoire}`
    + `\n\n<span class="g">Une session de magasin (Gosselies), cockpit.shop = 4 sur ce poste</span>\n` + mag.map(l => '  ' + (/403/.test(l) ? `<span class="ko">${l}</span>` : l)).join('\n')
    + `\n  → « ${fin.magasin} » (${fin.adresse}) · ` + (r403 ? `<span class="ko">${r403} réponse(s) 403</span>` : '<span class="ok">aucune réponse 403</span>'), L);
  console.log(JSON.stringify({ retenu, luR, liste, luL, apresClic, mag, fin, r403 }, null, 1));
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  if (process.env.ETAPE === 'code') { await etapeCode(b); await b.close(); return; }
  const erreurs = [];

  // Avant : le siège ouvre /production/ sans ?shop. Le cadre : de l'en-tête au bas de la barre des jours.
  let p = await page(b, '/production/', null, null);
  const bas = await p.evaluate(() => Math.ceil(document.querySelector('.pf-jours').getBoundingClientRect().bottom));
  CADRE = { x: 0, y: 0, width: L, height: bas + 16 };
  const avant = await p.evaluate(() => ({ adresse: location.search, magasin: document.querySelector('#pf-shop').selectedOptions[0].textContent }));
  await photo(p, 'avant');
  const siege = p.lu.slice(); erreurs.push(...p.err); await p.context().close();

  // Après, un magasin retenu par le poste (pf.shop = 3) : la page s'ouvre dessus. Le code n'est pas changé : la
  // capture ouvre ?shop=3, ce que le nouveau départ ferait après avoir lu la mémoire du poste.
  p = await page(b, '/production/?shop=3', null, '3');
  await photo(p, 'apres');
  erreurs.push(...p.err); await p.context().close();

  // Après, rien de retenu : la liste. L'écran réel, modifié dans la page (l'en-tête sans magasin, la barre des jours
  // remplacée par celle des magasins, sur le même composant .pf-jours ; rien n'est lu tant qu'aucun n'est choisi).
  p = await page(b, '/production/', null, null);
  await p.evaluate(M => {
    const sous = document.querySelector('.pf-sous'); sous.textContent = sous.textContent.replace(/^[^·]*·\s*/, '');
    const sel = document.querySelector('#pf-shop');
    sel.innerHTML = '<option selected>Choisir…</option>' + M.map(m => `<option>${m.nom}</option>`).join('');
    const j = document.querySelector('.pf-jours');
    j.innerHTML = '<span class="pf-k">Choisissez un magasin</span><div class="ch">' + M.map(m => `<button style="min-width:104px;flex-direction:row;padding:9px 12px">${m.nom}</button>`).join('') + '</div><span class="autre" style="font-size:11.5px;color:var(--muted)">Ce poste retiendra votre choix.</span>';
    let n = j.nextElementSibling; while (n) { const s = n.nextElementSibling; n.remove(); n = s; }
  }, MAGASINS);
  await photo(p, 'apres-liste');
  erreurs.push(...p.err); await p.context().close();

  // Une session de magasin (Gosselies seul), sans ?shop : ce qui part aujourd'hui.
  p = await page(b, '/production/', MAGASIN, null);
  const mag = p.lu.slice(), fin = await p.evaluate(() => ({ adresse: location.search.replace(/&?date=[^&]*/, ''), magasin: document.querySelector('#pf-shop').selectedOptions[0].textContent }));
  erreurs.push(...p.err); await p.context().close();
  await texte(b, 'session-magasin', 'Une session de magasin (Gosselies) ouvre /production/ sans ?shop',
    `<span class="g">Aujourd’hui (relevé sur le vrai code)</span>\n` + mag.map(l => '  ' + (/403/.test(l) ? `<span class="ko">${l}</span>` : l)).join('\n')
    + `\n  → la page finit sur « ${fin.magasin} » (${fin.adresse}), après une lecture refusée et un rechargement :\n    production.js écrit ?shop=4 dans l’adresse, garde.js voit un magasin hors session et rouvre le premier de la session.`
    + `\n\n<span class="g">Proposé</span>\n  page /production/\n  page /production/?shop=3&page=plan     <span class="g">le magasin de la session, connu avant la première lecture</span>\n  /production/flux/plan?shop=3   → 200\n  → le même écran, « Gosselies » : <span class="ok">rien ne change à l’écran</span>, la lecture refusée disparaît.`
    + `\n\n<span class="g">Le siège, aujourd’hui : ${siege.filter(l => /flux/.test(l)).join(' ; ')} (« ${avant.magasin} », ${avant.adresse.replace(/&?date=[^&]*/, '')})</span>`, L);

  await planche(b, {
    titre: '02 · /production ouverte sans magasin',
    question: 'Le siège ouvre /production/ sans ?shop : la page prend le magasin « 4 », écrit en dur. Proposé : le dernier magasin choisi sur ce poste ; sinon la liste. Données fictives.',
    largeur: 1180,
    lignes: [
      [{ t: 'Aujourd’hui', s: 'sans ?shop, le siège tombe sur Halle (le magasin 4) sans l’avoir choisi', f: 'avant.png' }],
      [{ t: 'Proposé · un magasin retenu par le poste', s: 'le dernier magasin choisi ici (Gosselies) : la page s’ouvre dessus', f: 'apres.png' }],
      [{ t: 'Proposé · rien de retenu', s: 'la liste des magasins ; rien n’est lu avant le choix', f: 'apres-liste.png' }],
      [{ t: 'Une session de magasin', s: 'elle garde son magasin ; la lecture refusée d’aujourd’hui disparaît', f: 'session-magasin.png' }],
    ],
  }, 'planche.png');
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
