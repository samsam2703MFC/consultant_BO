/* Demande de Sam du 05/12/2026 : « s'il n'y a pas de réponse à la question, demander s'il faut la transmettre au helpdesk ;
 * si oui, utiliser l'API en place » (Assistance › Mes demandes). L'avant et l'après, RIEN N'EST CODÉ : la proposition et la
 * confirmation sont dessinées dans la vraie page (HTML et CSS injectés).
 *
 * Le vrai dashboard (site assemblé), la fausse API des vidéos (« Magasin démo »), l'équipe des agents du banc
 * (assistant-boutons/fabriquer.php). La réponse de l'agent est FICTIVE, à la forme exacte du serveur. La dernière capture
 * est la vraie page Assistance › Mes demandes, servie par le banc (clients-panel/banc/banc.php : TF Buddy simulé, personnes
 * fictives), après un vrai POST /dashboard/assistance/demande au banc avec le corps que l'écran enverrait.
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8098 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <banc> avant
 *   node panel/docs/maquettes/assistant-sans-reponse-helpdesk/capturer.cjs <banc>
 */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, DOS = process.argv[2], SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099), BANC = 'http://127.0.0.1:8098/api/cockpit';
const METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
if (!DOS || !fs.existsSync(path.join(DOS, 'equipe.json'))) { console.error('usage : node capturer.cjs <dossier du banc>'); process.exit(2); }

const QUESTION = 'Est-ce que je sais changer un nom de client dans sa fiche ?';
const REPONSE = { titre: 'Changer le nom d’un client', resume: 'Je n’ai pas la réponse : ni les chiffres du magasin ni le manuel opératoire ne disent comment modifier la fiche d’un client.',
  chiffres: [], points: [], priorites: [], conclusion: '', suites: [], visuels: [], sources: [] };
const AGENT = { id: 'assistant-direction', nom: 'Assistant de direction', portrait: '/trooper/metiers/trooper_M04-direction_MET-21_assistant-direction_H3-neutre.svg', devine: true };
/** Ce que l'écran enverrait (POST /dashboard/assistance/demande) : le sujet d'après l'agent, la question en titre. */
const DEMANDE = { domaine: 'app_development', titre: QUESTION, description: 'Question posée à l’Assistant IA du dashboard, restée sans réponse :\n« ' + QUESTION + ' »\n\nL’agent (Assistant de direction) a répondu : ' + REPONSE.resume
  + '\n\nTransmise au bureau par le franchisé depuis l’Assistant IA.', contexte: '', reunion: null, passage: false, urgent: false, photos: [] };

const CSS = `.tu-annonce, .db-maj { display: none !important; }
.ia-hd{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-top:12px;padding-top:12px;border-top:1px solid var(--color-border-tertiary);font-size:13px}
.ia-hd p{margin:0}.ia-hd .m{display:block;font-size:12px;color:var(--color-text-muted);margin-top:2px}.ia-hd .b{display:flex;gap:8px;flex:none}.ia-hd .ok{color:#3f7a52}`;

async function contexte(b) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => { const E = JSON.parse(fs.readFileSync(path.join(DOS, 'equipe.json'), 'utf8')); E.magasin = 'Magasin démo'; E.agents.forEach(a => { a.mesureA = '15:25'; });
    return r.fulfill({ status: 200, json: E }); });
  await ctx.route('**/api/cockpit/assistant/magasin', r => r.request().method() === 'POST'
    ? r.fulfill({ status: 200, json: { reponse: REPONSE, question: 731, luLe: '2026-11-19 15:40', agent: AGENT } }) : r.fallback());
  // L'Assistance et le helpdesk : le banc (magasin 3, fictif).
  await ctx.route(/\/api\/cockpit\/(dashboard\/(assistance|tfb)|helpdesk\/magasin)/, async r => {
    const u = new URL(r.request().url()), m = r.request().method();
    const pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search.replace(/shop=\d+/, 'shop=3');
    const res = await fetch(BANC + pa, { method: m, headers: { 'Content-Type': 'application/json' }, body: m === 'GET' ? undefined : (r.request().postData() || '').replace(/"shop":"?\d+"?/, '"shop":3') });
    return r.fulfill({ status: res.status, contentType: 'application/json', body: Buffer.from(await res.arrayBuffer()) });
  });
  return ctx;
}
const photo = async (p, nom, h) => { await p.waitForTimeout(300); await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: 0, y: 0, width: 1440, height: h || 700 } }); console.log('✓', nom, p.err.length ? p.err : ''); };

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  await fetch('http://127.0.0.1:8098/banc/assistance-raz').catch(() => {});
  const ctx = await contexte(b);
  const p = await ctx.newPage(); p.err = [];
  p.on('pageerror', e => p.err.push(e.message));
  await p.goto(`${SITE}/dashboard/?shop=${DEMO.shop}&vue=assistant`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-ia-page .ag-g', { timeout: 60000 });
  await p.addStyleTag({ content: CSS });
  const champ = p.locator('#db-ia-page input[placeholder^="Posez votre question"]').first();
  await champ.fill(QUESTION); await champ.press('Enter');
  await p.waitForSelector('#db-ia-page .ia-rep .ia-res', { timeout: 30000 });
  await p.waitForFunction(() => [...document.querySelectorAll('#db-ia-page img')].every(i => i.complete && i.naturalWidth > 0), null, { timeout: 30000 });
  await p.evaluate(() => document.fonts.ready); await p.mouse.move(5, 700);
  await p.evaluate(() => document.querySelector('#db-ia-page .ia-rep').scrollIntoView({ block: 'end' }));
  await photo(p, 'avant');
  const poser = h => p.evaluate(h => { document.querySelectorAll('.ia-hd').forEach(x => x.remove()); document.querySelector('#db-ia-page .ia-rep .ia-pied').insertAdjacentHTML('beforebegin', h); document.querySelector('#db-ia-page .ia-rep').scrollIntoView({ block: 'end' }); }, h);
  await poser(`<div class="ia-hd"><p>Voulez-vous que je transmette votre question au bureau ?<span class="m">Votre consultant la reçoit, avec ce que je vous ai répondu.</span></p><span class="b"><button class="db-btn prim">Oui, transmettre au bureau</button><button class="db-btn">Non merci</button></span></div>`);
  await photo(p, 'apres-1-propose');
  // Le vrai envoi, au banc, avec le corps que l'écran enverrait.
  const res = await fetch(BANC + '/dashboard/assistance/demande?shop=3', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ shop: 3, ...DEMANDE }) });
  const j = await res.json(); console.log('  POST /dashboard/assistance/demande →', res.status, JSON.stringify(j).slice(0, 200));
  await poser(`<div class="ia-hd"><p><span class="ok">Question transmise au bureau${j.ref ? ' (' + j.ref + ')' : ''}.</span><span class="m">Votre consultant la reçoit ; sa réponse arrive dans Assistance › Mes demandes.</span></p><span class="b"><button class="db-btn">Voir mes demandes ›</button></span></div>`);
  await photo(p, 'apres-2-transmise');
  // L'arrivée : la vraie page Assistance › Mes demandes (banc), la question en tête de liste.
  await p.goto(`${SITE}/dashboard/?shop=${DEMO.shop}&vue=assistance&as=demandes`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.ast-nom', { timeout: 30000 }); await p.addStyleTag({ content: CSS }); await p.evaluate(() => document.fonts.ready);
  await photo(p, 'apres-3-mes-demandes');
  await b.close();
})();
