// Visite active : captures et gestes du CODE (18/12/2026, Sam : « Coder les trois »). Le vrai dashboard (site assemblé,
// fausse API des vidéos, jeudi 19/11/2026 à 15:40) ; seules les deux routes de la vignette sont simulées ici.
//   node panel/docs/maquettes/visite-active/capturer-code.cjs
const { chromium } = require('playwright');
const { spawn, execFileSync } = require('child_process');
const path = require('path'), fs = require('fs'), os = require('os');
const ICI = __dirname, DEPOT = path.resolve(ICI, '../../../..');
const { DEMO, nouveauContexte } = require(path.join(DEPOT, 'panel/tools/videos/mock.js'));
const PORT = +(process.env.FILM_PORT || 8113);

const VISIO = { id: 812, le: '2026-11-19', h: '15:30', fin: '16:30', duree: 60, mode: 'visio', type: 'Visite régulière', consultant: 'Marc Exemple',
  enCours: true, lien: 'https://meet.example.test/abc-defg', sujets: 4, page: true, photos: { recues: 2, total: 2 }, aReprendre: 3 };
const MATIN = Object.assign({}, VISIO, { enCours: false });
const PLACE = Object.assign({}, VISIO, { h: '17:00', fin: '18:00', mode: 'sur_place', enCours: false, lien: null, sujets: null, page: false, photos: null, aReprendre: 2 });

let KO = 0;
const verifie = (nom, c, d) => { console.log((c ? '  ok  ' : '  KO  ') + nom + (c || !d ? '' : ' — ' + d)); if (!c) { KO++; } };

async function serveur() {
  const site = fs.mkdtempSync(path.join(os.tmpdir(), 'va-site-'));
  execFileSync('php', [path.join(DEPOT, 'shared/bin/assembler_public.php'), site], { stdio: 'ignore' });
  const php = spawn('php', ['-S', '127.0.0.1:' + PORT, '-t', site], { stdio: 'ignore' });
  for (let i = 0; i < 40; i++) { try { const r = await fetch('http://127.0.0.1:' + PORT + '/dashboard/index.html'); if (r.ok) { return php; } } catch (e) { /* pas encore */ } await new Promise(r => setTimeout(r, 250)); }
  php.kill(); throw new Error('serveur local muet sur ' + PORT);
}

(async () => {
  const php = await serveur();
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  let visite = VISIO; const sujets = [];
  await ctx.route('**/dashboard/plan-action/visite-active**', r => r.fulfill({ json: { visite, lu: '2026-11-19 15:40' } }));
  await ctx.route('**/dashboard/plan-action/sujets', r => { sujets.push(r.request().postDataJSON()); return r.fulfill({ json: { ok: true, url: 'http://127.0.0.1:' + PORT + '/dashboard/index.html#sujets' } }); });
  const p = await ctx.newPage();
  const ouvrir = async () => {
    await p.goto('http://127.0.0.1:' + PORT + '/dashboard/?shop=' + DEMO.shop);
    await p.waitForSelector('.db-avs .db-av', { timeout: 15000 });
    await p.waitForTimeout(1500);
    await p.evaluate(() => document.querySelectorAll('[data-tu="tard"]').forEach(b => { const a = b.closest('.tu-a') || b.parentElement.parentElement; a.remove(); }));
  };
  const clip = { x: 246, y: 0, width: 1194, height: 440 };
  const cap = nom => p.screenshot({ path: path.join(ICI, nom + '.png'), clip });
  const texte = s => p.$eval(s, e => e.innerText.replace(/\s+/g, ' ').trim()).catch(() => '');

  console.log('Visio en cours');
  await ouvrir();
  verifie('la vignette est la première de la rangée', await p.$eval('.db-avs > :first-child', e => e.classList.contains('db-va')));
  verifie('« Visio en cours · depuis 15 h 30 », en accent', (await texte('.db-va .db-av')) === 'VISIO EN COURS DEPUIS 15 H 30' || /Visio en cours\s*depuis 15 h 30/i.test(await texte('.db-va .db-av')), await texte('.db-va .db-av'));
  verifie('… classe vif', await p.$eval('.db-va .db-av', e => e.classList.contains('vif')));
  const hs = await p.$$eval('.db-avs > *', l => l.map(e => Math.round(e.getBoundingClientRect().height)));
  verifie('la même hauteur que les autres vignettes', new Set(hs).size === 1, JSON.stringify(hs));
  await cap('code-1-visio');
  await p.click('.db-va [data-vadrop]');
  const pop = await texte('.va-pop');
  verifie('la bulle : heure, consultant, sujets, photos', /15 h 30 à 16 h 30/.test(pop) && /Marc Exemple/.test(pop) && /Sujets.*4/.test(pop) && /2 \/ 2/.test(pop), pop);
  verifie('« Rejoindre la visio » ouvre le lien dans un autre onglet', await p.$eval('.va-act a.p', a => a.href === 'https://meet.example.test/abc-defg' && a.target === '_blank'));
  await cap('code-2-visio-ouverte');
  const [onglet] = await Promise.all([ctx.waitForEvent('page'), p.click('[data-vasujets]')]);
  await onglet.waitForURL(/#sujets$/, { timeout: 5000 }).catch(() => {});
  verifie('« Les sujets » : un POST avec le magasin et la visite, puis le lien dans un nouvel onglet', sujets.length === 1 && String(sujets[0].shop) === String(DEMO.shop) && sujets[0].visite === 812 && /#sujets$/.test(onglet.url()), JSON.stringify(sujets) + ' ' + onglet.url());
  await onglet.close();
  await p.click('.va-pop [data-vadrop]');
  verifie('× ferme la bulle', !(await p.$('.va-pop')));

  console.log('Visio annoncée, le matin');
  visite = MATIN; await ouvrir();
  verifie('« Visio aujourd’hui · à 15 h 30 », grise', /Visio aujourd.hui\s*à 15 h 30/i.test(await texte('.db-va .db-av')) && !(await p.$eval('.db-va .db-av', e => e.classList.contains('vif'))), await texte('.db-va .db-av'));
  await cap('code-3-visio-matin');

  console.log('Sur place');
  visite = PLACE; await ouvrir();
  verifie('« Visite aujourd’hui · sur place à 17 h »', /Visite aujourd.hui\s*sur place à 17 h/i.test(await texte('.db-va .db-av')), await texte('.db-va .db-av'));
  await p.click('.db-va [data-vadrop]');
  const pp = await texte('.va-pop');
  verifie('la bulle : 17 h à 18 h, actions à reprendre 2, pas de lien ni de sujets', /17 h à 18 h/.test(pp) && /reprendre.*2/i.test(pp) && !(await p.$('.va-act a')) && !(await p.$('[data-vasujets]')), pp);
  await cap('code-4-sur-place');
  await p.click('[data-vaplan]');
  await p.waitForTimeout(800);
  verifie('« Le plan d’action » ouvre la page Plan d’action', await p.evaluate(() => /vue=actions/.test(location.search) || !!document.getElementById('db-actions')));

  console.log('Pas de visite');
  visite = null; await ouvrir();
  verifie('pas de vignette', !(await p.$('.db-va')));

  console.log('Au téléphone');
  const tel = await ctx.newPage(); await tel.setViewportSize({ width: 390, height: 844 });
  visite = VISIO;
  await tel.goto('http://127.0.0.1:' + PORT + '/dashboard/?shop=' + DEMO.shop); await tel.waitForTimeout(2500);
  verifie('pas de vignette au téléphone', !(await tel.$('.db-va')));

  await b.close(); php.kill();
  console.log(KO ? KO + ' vérification(s) en échec' : 'toutes les vérifications passent');
  process.exit(KO ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
