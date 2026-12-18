// Plan d'action › le fil, le CODE (18/12/2026, « Coder avec les recos ») : le vrai dashboard (?vue=actions) servi par le
// site assemblé, avec la fausse API des vidéos (panel/tools/videos/mock.js ; le fil : mocks/31_plan_fil.js, les mêmes
// données que la maquette) et les tâches du bureau servies ici. Les gestes sont faits à la souris : filtres, « Lire le
// rapport » (qui marque lu), la photo d'une correction, la réponse au bureau ; puis le téléphone, en lecture.
// Les écritures sont simulées et vérifiées : chaque POST doit porter le magasin et ce qu'il vise. Code 1 si un geste échoue.
//   node consultant/docs/maquettes/plan-action-fil/capturer-code.cjs
const { chromium } = require('playwright');
const { spawn, execFileSync } = require('child_process');
const path = require('path'), fs = require('fs'), os = require('os');
const ICI = __dirname, DEPOT = path.resolve(ICI, '../../../..');
const { DEMO, nouveauContexte } = require(path.join(DEPOT, 'panel/tools/videos/mock.js'));
const PORT = +(process.env.FILM_PORT || 8098);

// Les demandes du magasin dans Assistance : une tâche du bureau (`tache`), une demande ordinaire (pas dans le fil).
const DEMANDES = { demandes: [
  { id: 501, ref: 'CASE-20261117-9F2A1', titre: 'Envoyer 6 photos des quiches grand format', statut: 'IN_PROGRESS', echeance: '2026-11-28',
    description: 'Pour le post de la semaine prochaine.', cree: '2026-11-17 09:00:00', tache: { du: 'franchise', par: 'Sam', reponse: null, reponseLe: null } },
  { id: 480, ref: 'CASE-20261102-1B7C0', titre: 'La tablette ne montre plus les tâches du soir', statut: 'RESOLVED', cree: '2026-11-02 10:00:00' },
] };

let ko = 0;
const verifie = (nom, cond, detail) => { console.log((cond ? '  ok  ' : '  KO  ') + nom + (!cond && detail ? ' — ' + detail : '')); if (!cond) { ko++; } };

async function serveur() {
  const site = fs.mkdtempSync(path.join(os.tmpdir(), 'paf-site-'));
  execFileSync('php', [path.join(DEPOT, 'shared/bin/assembler_public.php'), site], { stdio: 'ignore' });
  const php = spawn('php', ['-S', '127.0.0.1:' + PORT, '-t', site], { stdio: 'ignore' });
  for (let i = 0; i < 40; i++) { try { const r = await fetch('http://127.0.0.1:' + PORT + '/dashboard/index.html'); if (r.ok) { return php; } } catch (e) { /* pas encore */ } await new Promise(r => setTimeout(r, 250)); }
  php.kill(); throw new Error('serveur local muet sur ' + PORT);
}

(async () => {
  let php = null;
  try { await fetch('http://127.0.0.1:' + PORT + '/dashboard/index.html'); } catch (e) { php = await serveur(); }
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const ecrits = [];
  const contexte = async opts => {
    const { ctx } = await nouveauContexte(b, opts);
    // Après la fausse API commune : ces routes passent devant (Playwright prend la dernière posée).
    await ctx.route('**/api/cockpit/dashboard/assistance/demandes**', r => r.fulfill({ json: DEMANDES }));
    await ctx.route('**/api/cockpit/dashboard/assistance/tache/repondre', r => { ecrits.push(['repondre', r.request().postDataJSON()]); return r.fulfill({ json: { ok: true } }); });
    await ctx.route('**/api/cockpit/dashboard/plan-action/{correction,lu,photo-visio}', r => {
      ecrits.push([new URL(r.request().url()).pathname.split('/').pop(), r.request().postDataJSON()]);
      return r.fulfill({ json: { ok: true } });
    });
    return ctx;
  };
  const ouvrir = async (p, suite) => {
    await p.goto('http://127.0.0.1:' + PORT + '/dashboard/?shop=' + DEMO.shop + '&vue=actions' + (suite || ''));
    await p.waitForSelector('.paf-module .paf-e', { timeout: 15000 });
    await p.waitForTimeout(800);
    await p.evaluate(() => document.querySelectorAll('[data-tu="tard"]').forEach(b => { const a = b.closest('.tu-a') || b.parentElement.parentElement; a.remove(); }));
  };
  const cap = (p, nom) => p.screenshot({ path: path.join(ICI, nom + '.png'), fullPage: true });

  const ctx = await contexte({ viewport: { width: 1440, height: 900 }, dsf: 2 });
  const p = await ctx.newPage();
  const erreurs = []; p.on('pageerror', e => erreurs.push(e.message));
  await ouvrir(p);
  const t = await p.textContent('.paf-module');
  verifie('le fil remplace la liste du Plan d’action', await p.$('#db-actions.paf-module') !== null);
  verifie('l’en-tête compte à faire, en cours, fait ce mois-ci', /Magasin démo · 3 à faire · 1 en cours · 1 fait ce mois-ci/.test(t), (await p.textContent('.paf-s')));
  verifie('la tâche du bureau est dans le fil, pas la demande ordinaire', t.includes('Envoyer 6 photos des quiches') && !t.includes('La tablette ne montre plus'));
  verifie('la visio à venir, ses photos à envoyer', t.includes('Visite en visio · jeudi 26 novembre, 10:00 à 11:00') && t.includes('2 photos à envoyer avant le 25 novembre'));
  verifie('« Voir les mois d’avant »', t.includes('Voir les mois d’avant'));
  verifie('aucun badge ni pastille', await p.$('.paf-module .badge, .paf-module .pill, .paf-module .chip') === null);
  await cap(p, 'code-1-fil');

  await p.click('[data-paf="filtre"][data-v="afaire"]');
  const n = await p.$$eval('.paf-main .paf-e', L => L.length);
  verifie('« À faire » : l’action à reprendre et la tâche du bureau', n === 2, String(n));
  await p.click('[data-paf="filtre"][data-v="tout"]');

  await p.click('[data-paf="lire"][data-v="11"]');
  await p.waitForSelector('.paf-rap');
  verifie('le rapport s’ouvre dans le fil', (await p.textContent('.paf-rap')).includes('Relever la température à 11 h'));
  await p.locator('.paf-rap').scrollIntoViewIfNeeded();
  await cap(p, 'code-2-rapport');
  verifie('un rapport déjà lu ne repart pas en « lu »', !ecrits.some(e => e[0] === 'lu'));

  // La photo de la correction, sur l'action à reprendre (n° 2).
  const png = path.join(os.tmpdir(), 'paf-photo.png');
  fs.writeFileSync(png, Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAgAAAAICAIAAABLbSncAAAAEklEQVR4nGP4z8DwnxGMGRgYAEc+B/3tBCsBAAAAAElFTkSuQmCC', 'base64'));
  await p.setInputFiles('[data-pafphoto="2"]', png);
  await p.waitForSelector('[data-pafmot="2"]');
  await p.fill('[data-pafmot="2"]', 'Thermomètre à 4 °C ce matin.');
  await p.locator('[data-pafmot="2"]').scrollIntoViewIfNeeded();
  await cap(p, 'code-3-correction');
  await p.click('[data-paf="corriger"][data-v="2"]');
  await p.waitForSelector('.paf-flash');
  const c = (ecrits.find(e => e[0] === 'correction') || [])[1] || {};
  verifie('la correction part avec le magasin, le point, la photo, le mot, un numéro unique', c.shop === DEMO.shop && c.plan === 2 && String(c.data).startsWith('data:image/jpeg')
    && c.commentaire === 'Thermomètre à 4 °C ce matin.' && /^pf-/.test(c.client_id || ''), JSON.stringify(Object.assign({}, c, { data: String(c.data).slice(0, 20) })));

  // Répondre à la tâche du bureau.
  await p.click('[data-paf="repondre"][data-v="501"]');
  await p.fill('[data-pafrep="501"]', 'Les 6 photos sont dans le dossier partagé.');
  await p.click('[data-paf="envoyer-rep"][data-v="501"]');
  await p.waitForTimeout(600);
  const r = (ecrits.find(e => e[0] === 'repondre') || [])[1] || {};
  verifie('la réponse au bureau part avec le magasin et la tâche', r.shop === DEMO.shop && r.id === 501 && r.texte === 'Les 6 photos sont dans le dossier partagé.', JSON.stringify(r));
  verifie('aucune erreur dans la page', erreurs.length === 0, erreurs.join(' | '));
  await ctx.close();

  // Un rapport pas encore lu : l'ouvrir le marque lu.
  const ctx2 = await contexte({ viewport: { width: 1440, height: 900 }, dsf: 1 });
  const filMock = require(path.join(DEPOT, 'panel/tools/videos/mocks/31_plan_fil.js'));
  await ctx2.route('**/api/cockpit/dashboard/plan-action/fil**', rt => {
    const j = JSON.parse(JSON.stringify(filMock('GET', '/dashboard/plan-action/fil', new URLSearchParams()))); j.visites[0].luLe = null; return rt.fulfill({ json: j });
  });
  const p2 = await ctx2.newPage();
  await ouvrir(p2);
  verifie('un rapport à lire : « rapport à lire » et le bouton en avant', (await p2.textContent('.paf-module')).includes('rapport à lire') && await p2.$('[data-paf="lire"][data-v="11"].btn--primary') !== null);
  await p2.click('[data-paf="lire"][data-v="11"]');
  await p2.waitForTimeout(500);
  const l = (ecrits.find(e => e[0] === 'lu') || [])[1] || {};
  verifie('… l’ouvrir le marque lu, pour ce magasin et cette visite', l.shop === DEMO.shop && l.visite === 11, JSON.stringify(l));
  await ctx2.close();

  // Le téléphone : on lit, les gestes sont à l'ordinateur.
  const ctx3 = await contexte({ viewport: { width: 390, height: 844 }, dsf: 2, ctx: { isMobile: true, hasTouch: true } });
  const p3 = await ctx3.newPage();
  await ouvrir(p3, '&mobile=1');
  const t3 = await p3.textContent('.paf-module');
  verifie('au téléphone, ni envoi de photo ni réponse : « à l’ordinateur »', await p3.$('[data-pafphoto], [data-paf="repondre"], [data-pafpv]') === null
    && t3.includes('La photo de la correction s’envoie à l’ordinateur.') && t3.includes('La réponse au bureau s’écrit à l’ordinateur.'));
  await cap(p3, 'code-4-telephone');
  await ctx3.close();

  await b.close();
  if (php) { php.kill(); }
  console.log(ko ? `\n${ko} en échec` : '\ntout est bon');
  process.exit(ko ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
