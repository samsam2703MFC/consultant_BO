/* Factures › Émises : retrouver les factures d'une entreprise par son numéro de TVA (demande du 18/12/2026).
 * Captures au banc seulement (TF Buddy simulé, données fictives : clients-panel/banc/factures_sim.php), 1440 × 940.
 *   node capturer.cjs <port>   — avant.png, apres-1-trouvee.png, apres-2-ses-factures.png, apres-3-inconnue.png
 * Les « après » sont des maquettes : le script redessine la page du banc, le code du dashboard ne change pas.
 * Aucune requête hors du banc local ; toute écriture est refusée. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const [, , PORT] = process.argv;
const BASE = 'http://127.0.0.1:' + PORT;
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000);
const JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, panel_session_id: 'banc' }) + '.banc-magasin';
const TVA = 'BE0412338901', NOM = 'Hainaut Assurances';
(async () => {
  await fetch(BASE + '/banc/factures-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || u.startsWith('data:') || u.startsWith('blob:') ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    return r.continue();
  });
  const p = await ctx.newPage();
  const err = [];
  p.on('pageerror', e => err.push(e.message));
  const lu = async () => { await p.waitForSelector('.fac-module .cai', { timeout: 60000 }); await p.waitForFunction(() => !document.querySelector('.fac-module .cai-fil') && !/Lecture /.test((document.querySelector('.fac-module .cai-vide') || {}).innerText || ''), null, { timeout: 60000 }); await p.waitForTimeout(300); };
  const clic = async s => { await p.click('.fac-module ' + s); await lu(); };
  const taper = async v => { await p.fill('#fac-q', v); await p.waitForTimeout(400); };
  const prise = async nom => { await p.locator('.fac-module').first().screenshot({ path: path.join(__dirname, nom + '.png') }); console.log('✓', nom); };
  // La ligne proposée, sous les outils : l'entreprise trouvée par sa TVA et le lien vers toutes ses factures (ou « aucune »).
  const ligne = html => p.evaluate(h => {
    document.querySelectorAll('.fac-tva-trouvee').forEach(x => x.remove());
    const t = document.querySelector('.fac-module .cai-tete');
    t.insertAdjacentHTML('afterend', `<div class="cai-barre fac-tva-trouvee" style="margin:4px 0 10px">${h}</div>`);
  }, html);

  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=factures', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await lu(); await p.evaluate(() => document.fonts.ready);
  await clic('[data-act="onglet"][data-v="emises"]'); await clic('[data-act="ptype"][data-v="annee"]');

  // AVANT : le numéro de TVA tapé dans la recherche ne trouve rien (elle cherche n°, nom, montant, date, dans l'année choisie).
  await taper(TVA); await prise('avant');

  // APRÈS 1 : la même recherche reconnaît un numéro de TVA. Les factures de l'année de cette entreprise, et une ligne qui
  // nomme l'entreprise et ouvre toutes ses factures, toutes années confondues.
  await taper(NOM);
  await p.evaluate(v => { document.querySelector('#fac-q').value = v; }, TVA);
  await ligne(`<span class="cai-titre2">${NOM}</span><span class="cai-aide">${TVA} · Charleroi</span><span class="cai-sp"></span><button type="button" class="btn btn--sm btn--ghost">Toutes ses factures ›</button>`);
  await prise('apres-1-trouvee');

  // APRÈS 2 : « Toutes ses factures » ouvre la vue client qui existe déjà (Émises › un client › Toutes ses factures).
  await taper(''); await clic('[data-act="impayes"]');
  const voir = p.locator('.fac-module [data-act="ic-voir"]', { hasText: '' }).filter({ has: p.locator('xpath=ancestor::tr[contains(., "' + NOM + '")]') });
  if (await voir.count()) { await voir.first().click(); } else { await p.click(`.fac-module tr:has-text("${NOM}") [data-act="ic-voir"]`); }
  await lu(); await clic('[data-act="cvue"][data-v="toutes"]');
  await prise('apres-2-ses-factures');

  // APRÈS 3 : un numéro qu'aucune entreprise du magasin ne porte.
  await clic('[data-act="client-retour"]'); await clic('[data-act="impayes-retour"]');
  await taper('BE0999999999');
  await ligne(`<span class="cai-aide">BE0999999999 : aucune entreprise du magasin n’a ce numéro de TVA.</span>`);
  await prise('apres-3-inconnue');

  console.log(err.length ? 'ERREURS : ' + err.join(' | ') : 'sans erreur JS');
  await b.close();
})();
