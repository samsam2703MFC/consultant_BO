// Visite active : une vignette dans la rangée du haut du dashboard (18/12/2026, Sam : « si il y a une visite active
// mettre une vignette dans leur backoffice (faire une maquette) »). MAQUETTE : le vrai dashboard (site assemblé, fausse
// API des vidéos, jeudi 19/11/2026 à 15:40), la vignette posée dans la page par le script, avec les classes existantes
// (.db-av, .vif, .db-vpop). Rien du code n'est changé.
//   node panel/docs/maquettes/visite-active/maquette.cjs
const { chromium } = require('playwright');
const { spawn, execFileSync } = require('child_process');
const path = require('path'), fs = require('fs'), os = require('os');
const ICI = __dirname, DEPOT = path.resolve(ICI, '../../../..');
const { DEMO, nouveauContexte } = require(path.join(DEPOT, 'panel/tools/videos/mock.js'));
const PORT = +(process.env.FILM_PORT || 8112);

const ICO_VISIO = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="6" width="13" height="12" rx="2"></rect><path d="m16 10.5 5-3v9l-5-3"></path></svg>';
const ICO_PLACE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-6.5-5.6-6.5-11A6.5 6.5 0 0 1 18.5 10c0 5.4-6.5 11-6.5 11z"></path><circle cx="12" cy="10" r="2.4"></circle></svg>';

// Les styles propres à la vignette : la rangée et la fenêtre sont celles du dashboard (.db-avs, .db-vpop).
const CSS = `
.va-wrap{position:relative;display:flex;align-self:stretch}
.va-wrap>.db-av{flex:1}
.va-pop{width:340px;left:0}
.va-pop .db-vpop-l .v{color:var(--ink)}
.va-pop .va-pt{display:inline-block;width:8px;height:8px;margin-right:6px;border-radius:50%;background:var(--accent);vertical-align:1px}
.va-pop .va-act{display:flex;gap:8px;margin-top:12px}
.va-pop .va-act button{flex:1;height:34px;border:1px solid var(--line);border-radius:8px;background:#fff;color:var(--ink);font:inherit;font-size:13px;cursor:pointer}
.va-pop .va-act button.p{border-color:var(--accent);background:var(--accent);color:#fff}
.va-pop .va-note{margin-top:8px;font-size:11px;color:var(--muted)}
`;

function vignette(etat) {
  if (etat === 'visio') {
    return `<span class="va-wrap"><button type="button" class="db-av vif" data-va="1"><span class="db-av__o">${ICO_VISIO}</span>`
      + '<span class="db-av__t"><span class="k">Visio en cours</span><span class="v">depuis 15 h 30</span></span></button></span>';
  }
  return `<span class="va-wrap"><button type="button" class="db-av" data-va="1"><span class="db-av__o">${ICO_PLACE}</span>`
    + '<span class="db-av__t"><span class="k">Visite aujourd’hui</span><span class="v">sur place à 17 h</span></span></button></span>';
}

function fenetre(etat) {
  if (etat === 'visio') {
    return `<div class="db-vpop va-pop" role="dialog"><div class="db-vpop-h"><span>Visio · Visite régulière</span><button type="button" class="db-vpop-x">×</button></div>
      <div class="db-vpop-calc">
        <div class="db-vpop-l"><span class="k">Aujourd’hui<small>15 h 30 à 16 h 30</small></span><span class="v"><i class="va-pt"></i>en cours</span></div>
        <div class="db-vpop-l"><span class="k">Avec<small>consultant</small></span><span class="v">Marc</span></div>
        <div class="db-vpop-l"><span class="k">Sujets<small>de la réunion</small></span><span class="v">4</span></div>
        <div class="db-vpop-l"><span class="k">Photos avant la visio</span><span class="v">2 / 2</span></div>
      </div>
      <div class="va-act"><button type="button" class="p">Rejoindre la visio</button><button type="button">Les sujets</button></div></div>`;
  }
  return `<div class="db-vpop va-pop" role="dialog"><div class="db-vpop-h"><span>Visite · Visite régulière</span><button type="button" class="db-vpop-x">×</button></div>
      <div class="db-vpop-calc">
        <div class="db-vpop-l"><span class="k">Aujourd’hui<small>sur place</small></span><span class="v">17 h à 18 h</span></div>
        <div class="db-vpop-l"><span class="k">Avec<small>consultant</small></span><span class="v">Marc</span></div>
        <div class="db-vpop-l"><span class="k">Actions à reprendre<small>du plan d’action</small></span><span class="v">2</span></div>
      </div>
      <div class="va-act"><button type="button">Le plan d’action</button></div></div>`;
}

async function serveur() {
  const site = fs.mkdtempSync(path.join(os.tmpdir(), 'va-site-'));
  execFileSync('php', [path.join(DEPOT, 'shared/bin/assembler_public.php'), site], { stdio: 'ignore' });
  const php = spawn('php', ['-S', '127.0.0.1:' + PORT, '-t', site], { stdio: 'ignore' });
  for (let i = 0; i < 40; i++) { try { const r = await fetch('http://127.0.0.1:' + PORT + '/dashboard/index.html'); if (r.ok) { return php; } } catch (e) { /* pas encore */ } await new Promise(r => setTimeout(r, 250)); }
  php.kill(); throw new Error('serveur local muet sur ' + PORT);
}

(async () => {
  let php = null;
  try { await fetch('http://127.0.0.1:' + PORT + '/dashboard/index.html'); } catch (e) { php = await serveur(); }
  const b = await chromium.launch({ args: ['--no-proxy-server'] });
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 900 }, dsf: 2 });
  const p = await ctx.newPage();
  const ouvrir = async () => {
    await p.goto('http://127.0.0.1:' + PORT + '/dashboard/?shop=' + DEMO.shop);
    await p.waitForSelector('.db-avs .db-av', { timeout: 15000 });
    await p.waitForTimeout(1500);
    // La bulle « Nouveau » des vidéos cache la rangée : retirée pour la capture.
    await p.evaluate(() => document.querySelectorAll('[data-tu="tard"]').forEach(b => { const a = b.closest('.tu-a') || b.parentElement.parentElement; a.remove(); }));
  };
  const clip = { x: 246, y: 0, width: 1194, height: 440 };
  const cap = nom => p.screenshot({ path: path.join(ICI, nom + '.png'), clip });

  await ouvrir();
  await cap('avant');

  for (const [etat, nom] of [['visio', 'apres-1-visio'], ['place', 'apres-3-sur-place']]) {
    await ouvrir();
    await p.addStyleTag({ content: CSS });
    await p.evaluate(([v, f]) => {
      const avs = document.querySelector('.db-avs');
      avs.insertAdjacentHTML('afterbegin', v);
      const w = avs.querySelector('.va-wrap');
      w.querySelector('[data-va]').addEventListener('click', () => { if (!w.querySelector('.va-pop')) { w.insertAdjacentHTML('beforeend', f); } });
    }, [vignette(etat), fenetre(etat)]);
    if (etat === 'visio') { await cap(nom); }
    await p.click('[data-va]');
    await cap(etat === 'visio' ? 'apres-2-visio-ouverte' : nom);
  }
  await b.close();
  if (php) { php.kill(); }
  console.log('ok');
})();
