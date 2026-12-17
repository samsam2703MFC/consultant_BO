/* « {Y} face à {Y-1} · au rapport de caisse » dans Les chiffres › Année (17/12/2026, Sam : « Dans le dashboard Année »).
 * Le VRAI dashboard au banc (TF Buddy simulé, données FICTIVES pour le reste de la page) ; la seule route
 * /dashboard/rapports/efficacite est servie par la VRAIE réponse de Gosselies (shop 3), produite par
 * banc/efficacite_reelle.php (le vrai ep_rapports_efficacite sur les vraies lectures de TF Buddy, en lecture seule).
 *   TMPDIR=… BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8771 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/revenu-n-n1/capturer-code.cjs <efficacite.json>      (depuis la racine du dépôt)
 * Images : code-annee-n1.png (le bloc), code-annee-n1-etroit.png (800 px). */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, RACINE = path.join(__dirname, '../../../..'), BASE = process.env.BANC || 'http://127.0.0.1:8771';
const EFF = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));

async function prendre(b, largeur, nom) {
  const ctx = await b.newContext({ viewport: { width: largeur, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.route('**/*', r => /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(r.request().url()) || /^(data|blob):/.test(r.request().url()) ? r.continue() : r.abort());
  await ctx.route('**/api/cockpit/acces/moi', r => r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }));
  // le banc ne sert pas les scripts des autres domaines que le site assemblé réunit sous /assets (cartes-magasin.js…)
  await ctx.route('**/assets/**', async r => { const rel = new URL(r.request().url()).pathname.replace(/^.*\/assets\//, 'assets/');
    const f = ['consultant', 'shared', 'panel', 'marketing', 'formation', 'pilotage-reseau'].map(d => path.join(RACINE, d, 'public', rel)).find(x => fs.existsSync(x));
    return f ? r.fulfill({ path: f }) : r.continue(); });
  let vu = 0;
  await ctx.route('**/dashboard/rapports/efficacite?**', r => { vu++; r.fulfill({ status: 200, json: EFF }); });
  const p = await ctx.newPage();
  const err = []; p.on('pageerror', e => err.push(e.message));
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=annee', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.an-n1-t', { timeout: 60000 }); await p.waitForTimeout(1500);
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  const c = await p.$('.db-card.an-n1');
  await c.screenshot({ path: path.join(OUT, nom) });
  console.log(nom, 'efficacite lue', vu, 'fois', err.length ? 'ERREURS ' + err.join(' | ') : 'sans erreur');
  await ctx.close();
}

(async () => {
  const b = await pw.chromium.launch();
  await prendre(b, 1440, 'code-annee-n1.png');
  await prendre(b, 800, 'code-annee-n1-etroit.png');
  await b.close();
})();
