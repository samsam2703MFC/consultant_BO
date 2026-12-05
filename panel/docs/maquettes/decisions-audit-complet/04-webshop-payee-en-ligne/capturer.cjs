/* Décision 04 de l'audit complet du 05/12/2026 (part 1) : une commande du webshop payée en ligne est dite « Encaissée ·
 * remise » dès que son heure est passée, que quelqu'un l'ait préparée ou non (cmdEtat, panel/src/commandes_etat.php ;
 * pcoPaiement, panel/src/commandes_tournees.php). Proposé, en deux variantes : le ticket d'un paiement en ligne ne dit
 * plus la remise. A : le jour du retrait fini, elle compte remise ; B : jamais sans marque du magasin.
 * Captures au banc, TF Buddy simulé, données FICTIVES (magasin 3, samedi 05/12/2026, 11 h 07 ; la veille pour le jour passé).
 * Les écrans de l'APRÈS sont rendus par un PROTOTYPE de la règle, hors du dépôt (le diff est cité dans NOTE.md) : il lit
 * PROTO_04 (« A », « B », rien = la règle d'aujourd'hui) et PROTO_MAINTENANT (l'heure du banc, figée). Trois bancs :
 *   pour chacun : TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 PROTO_MAINTENANT='2026-12-05 11:07' PROTO_04=<variante> \
 *     php -S 127.0.0.1:<port> panel/docs/maquettes/clients-panel/banc/banc.php &      (8910 : rien, 8911 : A, 8912 : B)
 *   BANC=http://127.0.0.1:8910 BANC_A=http://127.0.0.1:8911 BANC_B=http://127.0.0.1:8912 \
 *     node panel/docs/maquettes/decisions-audit-complet/04-webshop-payee-en-ligne/capturer.cjs
 * Images : avant.png, apres-A.png, apres-B.png (la Liste, le jour même : A et B identiques), prep-avant.png, prep-A.png
 * (la Préparation, le jour même), passe-avant.png, passe-A.png, passe-B.png (la Liste de la veille, le tableau seul), planche.png ;
 * comptes.json (ce que rend chaque banc : les trois commandes du webshop, « à préparer », le rail).
 * ETAPE=code (05/12/2026, variante A codée) : un seul banc, le code du dépôt, sans prototype ni heure figée (l'heure réelle
 * du banc et du navigateur) ; code.png (la Liste du jour, le cadrage d'apres-A.png) et code-passe.png (la veille) :
 *   PHP_CLI_SERVER_WORKERS=4 BANC_ACCES=panel php -S 127.0.0.1:8710 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   ETAPE=code BANC=http://127.0.0.1:8710 node …/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, BANCS = { avant: process.env.BANC || 'http://127.0.0.1:8910', A: process.env.BANC_A || 'http://127.0.0.1:8911', B: process.env.BANC_B || 'http://127.0.0.1:8912' };
const CODE = process.env.ETAPE === 'code';
const MAINTENANT = CODE ? new Date().toISOString() : '2026-12-05T11:07:00+01:00';
const JOUR = CODE ? new Date().toLocaleDateString('sv-SE', { timeZone: 'Europe/Brussels' }) : '2026-12-05';
const VEILLE = new Date(new Date(JOUR + 'T12:00:00Z').getTime() - 86400000).toISOString().slice(0, 10);
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(new Date(MAINTENANT).getTime() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 86400, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';

async function page(b, base, vue) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.clock.setFixedTime(new Date(MAINTENANT));
  await ctx.addInitScript(([j, t, v]) => {
    localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 }));
    localStorage.setItem('pco-vue:3', v);
  }, [JETON, T, vue]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob|file):/.test(u) ? r.fallback() : r.abort(); });
  await ctx.route('**/api/cockpit/acces/moi', r => r.fulfill({ json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }));
  const p = await ctx.newPage();
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(base + '/dashboard/index.html?shop=3&vue=commandes', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.waitForSelector(vue === 'liste' ? '.pco-ligne' : '.prp-module .prp-t', { timeout: 60000 }); await p.waitForTimeout(2500);
  return p;
}
/** Le cadre. `large` : toute la largeur (le rail et son nombre « à préparer »), du titre du jour au bas de la ligne
 *  `idBas` ; sinon le tableau seul, de ses en-têtes à cette ligne. */
async function cadre(p, idBas, large) {
  return p.evaluate(([idBas, large]) => {
    const Y = e => e.getBoundingClientRect().top + scrollY, B = e => Y(e) + e.getBoundingClientRect().height;
    const bas = document.querySelector(`tr[data-id="${idBas}"]`) || [...document.querySelectorAll('.prp-t tbody tr')].find(t => t.innerText.indexOf(idBas) >= 0);
    const table = bas.closest('table'), r = table.getBoundingClientRect();
    if (!large) { const x = Math.round(r.left) - 14, y = Math.round(Y(table)) - 8; return { x, y, width: Math.round(r.right) + 14 - x, height: Math.round(B(bas)) + 10 - y }; }
    const y = Math.round(Y(document.querySelector('.pco [data-act="pas"]') || document.querySelector('.pco'))) - 14;
    return { x: 0, y, width: document.documentElement.clientWidth, height: Math.round(B(bas)) + 12 - y };
  }, [String(idBas), large]);
}
const photo = async (p, nom, c) => { await p.waitForTimeout(300); await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true, clip: c }); console.log('✓', nom); };
/** Ce que le banc rend pour un jour : les commandes du webshop, « à préparer ». */
async function compte(base, date) {
  const d = await (await fetch(`${base}/api/cockpit/dashboard/commandes/jour?shop=3&date=${date}`)).json();
  return { aPreparer: d.totaux.aPreparer, webshop: d.commandes.filter(c => c.canal === 'webshop').map(c => `${c.heure} · ${c.paiement.lib} · ${c.etatTexte}${c.retard ? ' (en retard)' : ''}`) };
}

/** La planche : une grille de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:1900px}
    .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px}
    img{display:block;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c" style="width:${c.l}px"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}" style="width:${c.l}px"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)) + 32, height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await ctx.close();
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const erreurs = [], C = {}, L = {};
  if (CODE) {
    const base = BANCS.avant;
    C.code = { jour: await compte(base, JOUR), veille: await compte(base, VEILLE) };
    const p = await page(b, base, 'liste');
    C.code.rail = await p.evaluate(() => { const e = document.querySelector('#db-rail [data-vue="commandes"]'); return e ? (e.innerText.match(/\d+/) || [''])[0] : ''; });
    await photo(p, 'code', await cadre(p, 120506, true));
    await p.click('.pco [data-act="pas"] >> nth=0'); await p.waitForSelector('tr[data-id="120406"]', { timeout: 30000 }); await p.waitForTimeout(1200);
    await photo(p, 'code-passe', await cadre(p, 120406, false));
    erreurs.push(...p.err); await p.context().close();
    console.log(MAINTENANT, JSON.stringify(C));
    console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
    await b.close(); return;
  }

  for (const [v, base] of Object.entries(BANCS)) {
    C[v] = { jour: await compte(base, JOUR), veille: await compte(base, VEILLE) };
    // La Liste, le jour même (11 h 07) : du titre du jour à la commande de 11:30, le rail à gauche.
    let p = await page(b, base, 'liste');
    C[v].rail = await p.evaluate(() => { const e = document.querySelector('#db-rail [data-vue="commandes"]'); return e ? (e.innerText.match(/\d+/) || [''])[0] : ''; });
    const c1 = await cadre(p, 120506, true); L.jour = c1.width;
    await photo(p, v === 'avant' ? 'avant' : 'apres-' + v, c1);
    // La veille, vue du même instant : le jour est fini.
    await p.click('.pco [data-act="pas"] >> nth=0'); await p.waitForSelector('tr[data-id="120406"]', { timeout: 30000 }); await p.waitForTimeout(1200);
    const c2 = await cadre(p, 120406, false); L.veille = c2.width;
    await photo(p, 'passe-' + v, c2);
    erreurs.push(...p.err); await p.context().close();
    // La Préparation, le jour même (A et B y sont identiques : une seule image).
    if (v !== 'B') {
      p = await page(b, base, 'preparation');
      const c3 = await cadre(p, '120511', true); L.prep = c3.width;
      await photo(p, 'prep-' + v, c3);
      erreurs.push(...p.err); await p.context().close();
    }
  }
  C.memeJour = JSON.stringify(C.A.jour) === JSON.stringify(C.B.jour) && C.A.rail === C.B.rail;
  fs.writeFileSync(path.join(OUT, 'comptes.json'), JSON.stringify(C, null, 1) + '\n');

  const k = 0.8;
  await planche(b, {
    titre: '04 · Une commande du webshop payée en ligne, l’heure du retrait passée',
    question: `Banc, données fictives, samedi 5 décembre, 11 h 07. La commande n° 120505 (webshop, payée en ligne, retrait 11:00) n’a été ni commencée ni remise. `
      + `Aujourd’hui elle est dite « Encaissée · remise » et sort de « à préparer » (rail : ${C.avant.rail}). Proposé : elle reste « à préparer », l’heure en rouge, « Payée en ligne » (rail : ${C.A.rail}). `
      + `A et B ne diffèrent qu’une fois le jour fini.`,
    lignes: [
      [{ t: 'Aujourd’hui · la Liste, le jour même', s: '09:15 et 11:00 (webshop) : « Encaissée · remise » ; ' + C.avant.jour.aPreparer + ' à préparer', f: 'avant.png', l: Math.round(L.jour * k) },
        { t: 'Proposé A et B · le jour même (identiques)', s: '09:15 : « Payée en ligne · prête » ; 11:00 : « à préparer », l’heure en rouge ; ' + C.A.jour.aPreparer + ' à préparer', f: 'apres-A.png', l: Math.round(L.jour * k) }],
      [{ t: 'Aujourd’hui · la Préparation', s: 'la n° 120505 n’est plus dans « À préparer »', f: 'prep-avant.png', l: Math.round(L.prep * k) },
        { t: 'Proposé A et B · la Préparation', s: 'elle y reste, « Commencer » à portée ; la même règle sert la Liste, la Préparation et le rail', f: 'prep-A.png', l: Math.round(L.prep * k) }],
      [{ t: 'La veille · aujourd’hui', s: '« Encaissée · remise »', f: 'passe-avant.png', l: Math.round(L.veille * 0.9) },
        { t: 'La veille · A (recommandé)', s: 'le jour fini : « Payée en ligne · remise »', f: 'passe-A.png', l: Math.round(L.veille * 0.9) },
        { t: 'La veille · B', s: '« prête » et « à préparer » en retard, tant que le magasin ne marque rien', f: 'passe-B.png', l: Math.round(L.veille * 0.9) }],
    ],
  }, 'planche.png');
  console.log(JSON.stringify(C));
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
