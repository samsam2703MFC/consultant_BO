/* Les gestes du CODE (05/12/2026) : « une question sans réponse part au bureau ». Rien n'est dessiné ici : la vraie page,
 * le vrai script. Seule la réponse de l'agent est FICTIVE (à la forme du serveur, `sansReponse` vrai) ; le clic « Oui »
 * appelle la vraie route POST /assistant/magasin/transmettre du banc (clients-panel/banc/banc.php), qui relit la question
 * gardée et l'envoie par la vraie écriture de l'Assistance (helpdesk du cockpit, TF Buddy simulé, personnes fictives).
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8098 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   php panel/docs/maquettes/demandes-2026-12-05/assistant-boutons/fabriquer.php <banc> avant
 *   node panel/docs/maquettes/assistant-sans-reponse-helpdesk/capturer-code.cjs <banc>
 */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs'), assert = require('assert');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, DOS = process.argv[2], SITE = 'http://127.0.0.1:' + (process.env.FILM_PORT || 8099), B = 'http://127.0.0.1:8098', BANC = B + '/api/cockpit';
const METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
if (!DOS || !fs.existsSync(path.join(DOS, 'equipe.json'))) { console.error('usage : node capturer-code.cjs <dossier du banc>'); process.exit(2); }

const Q1 = 'Est-ce que je sais changer un nom de client dans sa fiche ?', Q2 = 'Puis-je faire un concours sur Instagram ?', Q3 = 'Quel est mon jour le plus faible ?';
const vide = { chiffres: [], points: [], priorites: [], conclusion: '', suites: [], visuels: [], sources: [] };
const AG = (id, nom, f) => ({ id, nom, portrait: '/trooper/metiers/' + f, humeur: 3, devine: true });
const DIR = AG('assistant-direction', 'Assistant de direction', 'trooper_M04-direction_MET-21_assistant-direction_H3-neutre.svg');
const CM = AG('community-manager', 'Community manager', 'trooper_M04-direction_MET-21_assistant-direction_H3-neutre.svg');
/** Les réponses FICTIVES de l'agent, à la forme du serveur : question → [statut HTTP, corps, la question gardée au banc]. */
const REPONSES = {
  [Q1]: [200, { reponse: { titre: 'Changer le nom d’un client', resume: 'Je n’ai pas la réponse : ni les chiffres du magasin ni le manuel opératoire ne disent comment modifier la fiche d’un client.', ...vide, sansReponse: true }, question: 731, luLe: '2026-11-19 15:40', agent: DIR },
    { id: 731, coach: 'assistant-direction' }],
  [Q2]: [502, { error: 'La réponse a été coupée : posez une question plus précise.', question: 732, agent: CM }, { id: 732, coach: 'community-manager', erreur: 'La réponse a été coupée : posez une question plus précise.' }],
  [Q3]: [200, { reponse: { titre: 'Votre jour le plus faible', resume: 'Le mardi : 1 240 € en moyenne sur quatre semaines, 18 % sous votre moyenne.', ...vide, sansReponse: false }, question: 733, luLe: '2026-11-19 15:40', agent: DIR },
    { id: 733, coach: 'assistant-direction' }],
};
const CSS = '.tu-annonce, .db-maj { display: none !important; }';

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  await fetch(B + '/banc/assistance-raz');
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => { const E = JSON.parse(fs.readFileSync(path.join(DOS, 'equipe.json'), 'utf8')); E.magasin = 'Magasin démo'; E.agents.forEach(a => { a.mesureA = '15:25'; }); return r.fulfill({ status: 200, json: E }); });
  await ctx.route('**/api/cockpit/assistant/magasin/budget*', r => r.fulfill({ status: 200, json: { lu: false } }));
  const envoyes = [];
  await ctx.route('**/api/cockpit/assistant/magasin', async r => {
    if (r.request().method() !== 'POST') { return r.fallback(); }
    const q = JSON.parse(r.request().postData()).question, [code, corps, garde] = REPONSES[q];
    // Ce que le serveur fait en gardant la question (panel_aia_question) : ici, au banc.
    await fetch(B + '/banc/question', { method: 'POST', body: JSON.stringify({ shop: 3, question: q, reponse: corps.reponse || null, ...garde }) });
    return r.fulfill({ status: code, json: corps });
  });
  let panne = false;
  await ctx.route(/\/api\/cockpit\/(dashboard\/(assistance|tfb)|helpdesk\/magasin|assistant\/magasin\/transmettre)/, async r => {
    const u = new URL(r.request().url()), m = r.request().method(), tr = /transmettre/.test(u.pathname);
    if (tr) { envoyes.push(JSON.parse(r.request().postData())); if (panne) { return r.abort('connectionreset'); } }
    const pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search.replace(/shop=\d+/, 'shop=3');
    const res = await fetch(BANC + pa, { method: m, headers: { 'Content-Type': 'application/json' }, body: m === 'GET' ? undefined : (r.request().postData() || '').replace(/"shop":"?\d+"?/, '"shop":3') });
    return r.fulfill({ status: res.status, contentType: 'application/json', body: Buffer.from(await res.arrayBuffer()) });
  });
  const p = await ctx.newPage(); const err = []; p.on('pageerror', e => err.push(e.message));
  const photo = async (nom, h) => { await p.evaluate(() => document.fonts.ready); await p.mouse.move(5, 880); await p.waitForTimeout(350);
    await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: 0, y: 0, width: 1440, height: h || 700 } }); console.log('✓', nom); };
  const demander = async q => { const c = p.locator('#db-ia-page input[placeholder^="Posez votre question"]').first(); await c.fill(q); await c.press('Enter'); };
  const txt = sel => p.locator(sel).first().innerText();

  await p.goto(`${SITE}/dashboard/?shop=${DEMO.shop}&vue=assistant`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-ia-page .ag-g', { timeout: 60000 }); await p.addStyleTag({ content: CSS });
  await p.waitForFunction(() => [...document.querySelectorAll('#db-ia-page img')].every(i => i.complete && i.naturalWidth > 0), null, { timeout: 30000 });

  // 1. Une réponse normale : aucune proposition.
  await demander(Q3); await p.waitForSelector('#db-ia-page .ia-rep .ia-res');
  assert.strictEqual(await p.locator('.ia-hd').count(), 0, 'une question répondue ne propose pas le bureau');
  // 2. L'agent dit qu'il n'a pas la réponse : la proposition.
  await demander(Q1); await p.waitForSelector('#db-ia-page .ia-hd');
  assert.match(await txt('.ia-hd'), /Voulez-vous que je transmette votre question au bureau \?/);
  assert.strictEqual(envoyes.length, 0, 'rien ne part sans le clic');
  await photo('code-1-propose');
  // 3. « Oui » : la vraie route, la vraie demande.
  await p.locator('[data-iahd]').click();
  await p.waitForFunction(() => /Question transmise au bureau \(CASE-/.test(document.querySelector('.ia-hd')?.innerText || ''), null, { timeout: 20000 });
  assert.deepStrictEqual(Object.keys(envoyes[0]).sort(), ['question', 'shop'], 'le navigateur n’envoie que le magasin et le numéro de la question');
  assert.strictEqual(await p.locator('[data-iahd]').count(), 0, 'plus de bouton pour la renvoyer');
  await photo('code-2-transmise');
  // 4. En conversation, la même ligne ; une question tombée en erreur la propose aussi.
  await p.locator('.ia-modes [data-iamode="a"]').click(); await p.waitForSelector('.ia-fil');
  const c2 = p.locator('#db-ia-page .ia-saisie input').last(); await c2.fill(Q2); await c2.press('Enter');
  await p.waitForFunction(() => document.querySelectorAll('.ia-fil .ia-hd').length === 2, null, { timeout: 20000 });
  assert.match(await p.locator('.ia-fil .ia-hd').last().innerText(), /Voulez-vous que je transmette/);
  await p.evaluate(() => { const f = document.querySelector('.ia-fil'); f.scrollTop = f.scrollHeight; });
  await photo('code-3-conversation-erreur', 900);
  // 5. Le serveur ne répond pas : issue incertaine, pas de renvoi.
  panne = true; await p.locator('.ia-fil [data-iahd]').last().click();
  await p.waitForFunction(() => /issue incertaine/.test([...document.querySelectorAll('.ia-fil .ia-hd')].pop()?.innerText || ''), null, { timeout: 20000 });
  assert.strictEqual(await p.locator('.ia-fil [data-iahd]').count(), 0, 'incertain : plus de bouton, jamais renvoyé');
  panne = false; await p.evaluate(() => { const f = document.querySelector('.ia-fil'); f.scrollTop = f.scrollHeight; });
  await photo('code-4-incertain', 900);
  // 6. « Voir mes demandes › » : la question en tête de Mes demandes, sous le sujet de l'agent.
  await p.locator('[data-iahdvoir]').first().click();
  await p.waitForSelector('.ast-nom', { timeout: 30000 });
  assert.match(await p.locator('.ast-nom').first().innerText(), /changer un nom de client/);
  assert.match(p.url(), /vue=assistance.*as=demandes/);
  await photo('code-5-mes-demandes');
  const D = await (await fetch(BANC + '/dashboard/assistance/demandes?shop=3')).json();
  assert.strictEqual(D.demandes.filter(x => /changer un nom de client/.test(x.titre)).length, 1, 'une seule demande au bureau');
  assert.strictEqual(D.demandes.filter(x => /concours sur Instagram/.test(x.titre)).length, 0, 'la question coupée par la panne n’est pas arrivée (le navigateur ne la renvoie pas)');
  console.log(err.length ? 'ERREURS DE PAGE : ' + err.join(' | ') : 'aucune erreur de page', '· demandes au bureau :', D.demandes.length);
  await b.close();
})().catch(e => { console.error('ÉCHEC', e.message); process.exit(1); });
