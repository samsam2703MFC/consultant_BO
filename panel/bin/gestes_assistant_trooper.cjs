/* Les gestes de l'Assistant IA (dashboard) et de Troop dans le cockpit, au banc (09/12/2026, relecture finale de la
 * branche assistant-trooper). Lancé à la main, hors des tests du déploiement (comme frappe_banc.cjs) : il faut le banc.
 *
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8099 -t <site> <site>/router.php &
 *   TROOPER_CONFIG=<banc>/config.php php -S 127.0.0.1:8098 -t trooper/public &
 *   node panel/bin/gestes_assistant_trooper.cjs <banc> 'troop_s=<session locale>'
 *
 * Le micro, la voix et le navigateur sont simulés (getUserMedia, MediaRecorder, Audio) ; rien en ligne. Code 1 si un
 * geste échoue. Ce qu'il vérifie :
 *   1. deux clics sur le micro pendant la demande d'autorisation n'ouvrent qu'UN micro, et l'arrêt le coupe ;
 *   2. quitter la page pendant l'écoute coupe le micro, et rien n'est envoyé ;
 *   3. quitter la page pendant « Écouter » coupe la voix ;
 *   4. « Écouter » lance un son DANS le clic (Safari, iPad : sinon la voix payée reste muette) ;
 *   5. cockpit › Paramètres : un tiroir du back office s'ouvre dans la partie visible du cadre ;
 *   6. cockpit › Paramètres : « Moteur et clés » se rouvre après avoir fermé ses réglages ;
 *   7. cockpit › Paramètres : le bouton Précédent du navigateur remet le cadre sur l'onglet allumé. */
const { chromium } = require('playwright');
const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../tools/videos/mock');
const BANC = process.argv[2], COOKIE = process.argv[3] || '';
if (!BANC || !fs.existsSync(path.join(BANC, 'equipe.json')) || !COOKIE.includes('=')) { console.error('usage : node gestes_assistant_trooper.cjs <banc> <troop_s=…>'); process.exit(2); }
const EQUIPE = JSON.parse(fs.readFileSync(path.join(BANC, 'equipe.json'), 'utf8'));
const BUDGET = { lu: true, mois: '2026-12', moisNom: 'décembre', budget: 500, depense: 88, reste: 412, pct: 18, epuise: false, revient: '1ᵉʳ janvier', detail: { questions: 31, textes: 22, pub: 35, voix: 0.4 } };
let echecs = 0;
const ok = (c, nom, detail) => { console.log((c ? '  ok  ' : '  KO  ') + nom + (c ? '' : ' — ' + JSON.stringify(detail))); if (!c) { echecs++; } };

// Le navigateur simulé : un micro qui demande l'autorisation (400 ms), un enregistreur, un lecteur qui note ses appels.
const FAUX = () => {
  window.__g = { flux: 0, coupes: 0, audios: 0, joues: 0, pauses: 0 };
  navigator.mediaDevices.getUserMedia = () => new Promise(res => setTimeout(() => {
    window.__g.flux++;
    const piste = { stop() { if (!piste.fin) { piste.fin = true; window.__g.coupes++; } } };
    res({ getTracks: () => [piste] });
  }, 400));
  window.MediaRecorder = class { constructor() { this.state = 'inactive'; this.mimeType = 'audio/webm'; }
    start() { this.state = 'recording'; }
    stop() { if (this.state !== 'recording') { return; } this.state = 'inactive';
      if (this.ondataavailable) { this.ondataavailable({ data: new Blob(['abc'], { type: 'audio/webm' }) }); }
      setTimeout(() => this.onstop && this.onstop(), 0); } };
  window.Audio = class { constructor(src) { window.__g.audios++; this.src = src || ''; this.paused = true; }
    play() { window.__g.joues++; this.paused = false; return Promise.resolve(); }
    pause() { if (!this.paused) { window.__g.pauses++; } this.paused = true; } };
};

async function dashboard(b) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 1 });
  await ctx.route('**/api/cockpit/assistant/magasin/equipe*', r => { const E = JSON.parse(JSON.stringify(EQUIPE)); E.magasin = 'Magasin démo'; return r.fulfill({ status: 200, json: E }); });
  await ctx.route('**/api/cockpit/assistant/magasin/rapport*', r => r.fulfill({ json: {} }));
  await ctx.route('**/api/cockpit/assistant/magasin/budget*', r => r.fulfill({ json: BUDGET }));
  const envois = [];
  await ctx.route('**/api/cockpit/assistant/magasin/ecoute*', r => { envois.push(r.request().url()); return r.fulfill({ json: { texte: 'bonjour', budget: BUDGET } }); });
  await ctx.route('**/api/cockpit/assistant/magasin/voix*', r => setTimeout(() => r.fulfill({ json: { audio: 'AAAA', alignement: null, budget: BUDGET } }), 800));
  await ctx.addInitScript(FAUX);
  const p = await ctx.newPage(); p.err = []; p.on('pageerror', e => p.err.push(e.message)); p.envois = envois;
  await p.goto(`http://127.0.0.1:8099/dashboard/?shop=${DEMO.shop}&vue=assistant`, { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-ia-page .ag-g', { timeout: 60000 });
  await p.click('[data-iaagent="specialiste-vente"]');
  await p.waitForSelector('[data-iamic]', { timeout: 30000 });
  return p;
}
const g = p => p.evaluate(() => Object.assign({}, window.__g));
const quitter = p => p.evaluate(() => document.querySelector('.sidebar__item[data-vue]:not([data-vue="assistant"])').click());

async function cockpit(b) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 900 }, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  const [n, v] = COOKIE.split('='); await ctx.addCookies([{ name: n, value: v, domain: '127.0.0.1', path: '/' }]);
  await ctx.route('**/api/cockpit/**', r => { const pa = new URL(r.request().url()).pathname.replace(/.*\/api\/cockpit/, '');
    return r.fulfill({ json: pa === '/acces/moi' ? { connecte: true, role: 'siege', nom: 'Siège', shops: [] } : pa === '/auth/status' ? { authed: true, configured: true } : {} }); });
  // En ligne, Troop est servi par le même serveur que le cockpit : au banc, le navigateur le reçoit sous l'adresse du cockpit.
  await ctx.route('http://127.0.0.1:8099/trooper/**', async r => r.fulfill({ response: await r.fetch({ url: r.request().url().replace(':8099', ':8098') }) }));
  const p = await ctx.newPage(); p.err = []; p.on('pageerror', e => p.err.push(e.message));
  return p;
}

(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server'] });

  // 1. Deux clics pendant l'autorisation, puis l'arrêt.
  let p = await dashboard(b);
  await p.click('[data-iamic]'); await p.waitForTimeout(100);
  await p.evaluate(() => document.querySelector('[data-iamic]').click());
  await p.waitForTimeout(700);
  await p.evaluate(() => document.querySelector('[data-iamic]').click());
  await p.waitForTimeout(600);
  let G = await g(p);
  ok(G.flux === 1 && G.coupes === 1, 'micro : deux clics pendant l\'autorisation, un seul micro ouvert et coupé à l\'arrêt', G);
  ok(p.envois.length === 1, 'micro : l\'enregistrement arrêté part une fois à l\'écoute', p.envois.length);

  // 2. Quitter la page pendant l'écoute.
  await p.click('[data-iamic]'); await p.waitForTimeout(700);
  const avant = p.envois.length;
  await quitter(p); await p.waitForTimeout(600);
  G = await g(p);
  ok(G.flux === 2 && G.coupes === 2, 'micro : quitter la page coupe le micro', G);
  ok(p.envois.length === avant, 'micro : quitter la page n\'envoie rien', p.envois.length - avant);
  await p.context().close();

  // 3 et 4. « Écouter » : un son lancé dans le clic ; quitter la page coupe la voix.
  p = await dashboard(b);
  await p.click('.tq-sug .tq-q');
  await p.waitForSelector('[data-iaecoute]', { timeout: 30000 });
  await p.click('[data-iaecoute]');
  G = await g(p);
  ok(G.audios >= 1 && G.joues >= 1, '« Écouter » : un son lancé dans le clic, avant la réponse du serveur', G);
  await p.waitForTimeout(1200);
  G = await g(p);
  ok(G.joues >= 1 && G.pauses === 0, '« Écouter » : la voix joue', G);
  await quitter(p); await p.waitForTimeout(300);
  G = await g(p);
  ok(G.pauses >= 1, '« Écouter » : quitter la page coupe la voix', G);
  ok(!p.err.length, 'dashboard : pas d\'erreur', p.err);
  await p.context().close();

  // 5. Un tiroir du back office dans la partie visible du cadre.
  p = await cockpit(b);
  await p.goto('http://127.0.0.1:8099/#/assistant-parametres?s=personnes', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('iframe[data-asp-admin]', { timeout: 30000 });
  const fr = p.frameLocator('iframe[data-asp-admin]');
  await fr.locator('[data-edit]').first().waitFor({ timeout: 30000 });
  // Une longue liste (le banc n'a que deux personnes) : le cadre grandit à sa hauteur, on descend dans la page.
  await fr.locator('body').evaluate(b => { const d = b.ownerDocument.createElement('div'); d.style.height = '2600px'; b.appendChild(d); });
  await p.waitForTimeout(600);
  await p.evaluate(() => { const sc = document.getElementById('main-scroll'); sc.scrollTop = 1400; window.scrollTo(0, 1400); });
  await p.waitForTimeout(400);
  await fr.locator('[data-edit]').first().evaluate(e => e.click());
  await p.waitForTimeout(500);
  const vu = await p.evaluate(() => { const c = document.querySelector('iframe[data-asp-admin]'), d = c.contentDocument.querySelector('.tiroir > div');
    if (!d) { return { tiroir: false }; } const rc = c.getBoundingClientRect(), rd = d.getBoundingClientRect();
    return { tiroir: true, haut: Math.round(rc.top + rd.top), bas: Math.round(rc.top + rd.bottom), ecran: innerHeight }; });
  ok(vu.tiroir && vu.haut >= -2 && vu.haut < vu.ecran - 100, 'cockpit : le tiroir d\'une personne s\'ouvre dans la partie visible du cadre', vu);

  // 6. « Moteur et clés » se rouvre.
  await p.goto('http://127.0.0.1:8099/#/assistant-parametres?s=reglages', { waitUntil: 'domcontentloaded' });
  await p.waitForTimeout(2500);
  const fm = () => p.evaluate(() => { const f = document.querySelector('iframe[data-asp-moteur]'); return !!(f && f.contentDocument.querySelector('#feuille-reglages.on')); });
  ok(await fm(), 'cockpit : « Moteur et clés » ouvre les réglages', null);
  await p.evaluate(() => { const f = document.querySelector('iframe[data-asp-moteur]'); const x = f.contentDocument.querySelector('#feuille-reglages [data-fermer]'); if (x) { x.click(); } });
  await p.waitForTimeout(800);
  await p.locator('.fi-segc button', { hasText: 'Accès' }).click(); await p.waitForTimeout(600);
  await p.locator('.fi-segc button', { hasText: 'Moteur' }).click(); await p.waitForTimeout(1000);
  ok(await fm(), 'cockpit : « Moteur et clés » se rouvre après avoir fermé ses réglages', null);

  // 7. Précédent : l'onglet et le cadre d'accord.
  await p.locator('.fi-segc button', { hasText: 'Budget' }).click(); await p.waitForTimeout(800);
  await p.locator('.fi-segc button', { hasText: 'Danses' }).click(); await p.waitForTimeout(800);
  const etat = () => p.evaluate(() => ({ on: (document.querySelector('.fi-segc button.on') || {}).textContent, cadre: document.querySelector('iframe[data-asp-admin]').contentWindow.location.hash }));
  await p.goBack(); await p.waitForTimeout(1200);
  let pr = await etat();
  ok(pr.on === 'Budget' && pr.cadre === '#budget', 'cockpit : Précédent remet le cadre sur l\'onglet allumé', pr);
  // L'adresse du cockpit qui change seule (un lien, l'historique du cockpit) : le cadre suit.
  await p.evaluate(() => { location.hash = '#/assistant-parametres?s=humeurs'; }); await p.waitForTimeout(1200);
  pr = await etat();
  ok(pr.on === 'Humeurs' && pr.cadre === '#humeurs', 'cockpit : l\'adresse du cockpit change, le cadre suit', pr);
  const h0 = await p.evaluate(() => history.length);
  await p.locator('.fi-segc button', { hasText: 'Rapports' }).click(); await p.waitForTimeout(800);
  const h1 = await p.evaluate(() => history.length);
  ok(h1 - h0 <= 1, 'cockpit : un onglet ajoute une seule entrée à l\'historique', h1 - h0);
  ok(!p.err.length, 'cockpit : pas d\'erreur', p.err);

  await b.close();
  console.log(echecs ? `\n${echecs} geste(s) en échec` : '\nTous les gestes passent.');
  process.exit(echecs ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
