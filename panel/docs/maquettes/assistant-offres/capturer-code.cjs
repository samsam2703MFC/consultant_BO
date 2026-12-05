/* « Le Spécialiste vente et les offres dans l'Assistant », LE CODE (05/12/2026, Sam : « décide au mieux, mais la
 * concurrence est un point important de la gestion commerciale »). Le dashboard du dépôt (site assemblé, 127.0.0.1:8120),
 * magasin 4 (Halle), la production lue en GET, toute écriture refusée. La route de l'équipe n'est pas encore en ligne
 * dans sa nouvelle forme : sa réponse de production est complétée par ce que le nouveau serveur y met pour le
 * Spécialiste vente — sa fonction et ses questions (AGT_AGENTS, lu en PHP) et ses « à faire » des offres (oaAFaire, rendu
 * par outil_halle.php : vide à Halle, où le poste n'a jamais été allumé et où rien n'attend).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8120 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/assistant-offres/capturer-code.cjs <sortie d'outil_halle.php> */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), { execFileSync } = require('child_process');
const BASE = 'http://127.0.0.1:8120', OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit';
const RACINE = path.join(__dirname, '../../../..'), METIERS = path.join(RACINE, 'trooper/public/trooper/metiers');
const URL_PAGE = BASE + '/dashboard/?shop=4&vue=assistant&date=2026-12-05', SV = 'specialiste-vente';
const HALLE = JSON.parse(fs.readFileSync(process.argv[2] || '', 'utf8'));
const DEF = JSON.parse(execFileSync('php', ['-r', 'require $argv[1]; echo json_encode(AGT_AGENTS["specialiste-vente"]);', path.join(RACINE, 'panel/src/assistant_agents.php')]).toString());
let ko = 0;
const verifie = (nom, ok, d) => { if (!ok) { ko++; } console.log((ok ? '  ok  ' : '  KO  ') + nom + (!ok && d ? ' — ' + d : '')); };

async function contexte(b, opt) {
  const ctx = await b.newContext(Object.assign({ locale: 'fr-BE', timezoneId: 'Europe/Brussels' }, opt));
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    try {
      const res = await fetch(PROD + pa + u.search, { signal: AbortSignal.timeout(30000) });
      let corps = Buffer.from(await res.arrayBuffer());
      if (pa === '/assistant/magasin/equipe' && res.ok) {
        const d = JSON.parse(corps.toString('utf8'));
        d.agents = d.agents.map(a => (a.id !== SV ? a : Object.assign({}, a, { fonction: DEF.fonction, questions: DEF.questions,
          aFaire: HALLE.aFaire.concat((a.aFaire || []).filter(f => f.vue !== 'offres')).slice(0, 3) })));
        corps = Buffer.from(JSON.stringify(d));
      }
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: corps });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  return ctx;
}
const pret = async p => { await p.waitForFunction(() => { const I = [...document.querySelectorAll('.ag-d img')]; return I.length && I.every(i => i.complete && i.naturalWidth > 0); }, null, { timeout: 60000 });
  await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(500); };
const questions = p => p.$$eval('.ag-d .ia-tq', L => L.map(x => { const r = x.getBoundingClientRect(); return { q: x.textContent.replace(/\s+/g, ' ').trim(), y: Math.round(r.top), w: Math.round(r.width) }; }));

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const err = [];
  // --- au bureau : la page de l'assistant
  let ctx = await contexte(b, { viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2 });
  let p = await ctx.newPage();
  p.on('pageerror', e => err.push(e.message));
  await p.goto(URL_PAGE);
  await p.waitForSelector(`[data-iaagent="${SV}"]`, { timeout: 60000 });
  const tard = await p.$('text=Plus tard'); if (tard) { await tard.click().catch(() => {}); }
  await p.click(`[data-iaagent="${SV}"]`);
  await p.waitForSelector('.ag-d');
  await p.mouse.move(700, 900);
  await pret(p);
  let Q = await questions(p);
  const f = await p.$eval('.ag-d-q .f', e => e.textContent.trim());
  await p.screenshot({ path: path.join(OUT, 'code-1-clic.png') });
  verifie('la fonction : « Panier, rayons, offres aux clients »', f === 'Panier, rayons, offres aux clients', f);
  verifie('quatre questions, « Où en sont mes offres ? » d’abord, la concurrence gardée', Q.length === 4 && Q[0].q === 'Où en sont mes offres ?' && Q.some(x => /concurrence/.test(x.q)), JSON.stringify(Q));
  verifie('… sur une seule rangée, de même largeur', new Set(Q.map(x => x.y)).size === 1 && Math.max(...Q.map(x => x.w)) - Math.min(...Q.map(x => x.w)) <= 1, JSON.stringify(Q));
  await p.click(`[data-iaagent="controle-qualite"]`);
  await p.waitForTimeout(300);
  const Qc = await questions(p);
  verifie('un autre agent garde ses trois questions sur une rangée', Qc.length === 3 && new Set(Qc.map(x => x.y)).size === 1, JSON.stringify(Qc));
  await ctx.close();

  // --- au téléphone : la fenêtre de l'assistant
  ctx = await contexte(b, Object.assign({}, pw.devices['iPhone 13']));
  p = await ctx.newPage();
  p.on('pageerror', e => err.push(e.message));
  // Au téléphone, l'assistant s'ouvre depuis le dossier de formation (« Demander au Formateur ») : la fenêtre ; Bilan, puis
  // le Spécialiste vente (comme capturer-code.cjs de ../assistant-agents).
  await p.goto(BASE + '/dashboard/?shop=4&vue=formation&date=2026-12-05', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('[data-fs-prof]', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.waitForLoadState('networkidle', { timeout: 60000 }).catch(() => {});
  await p.evaluate(() => document.querySelector('[data-fs-prof]').click());
  await p.waitForSelector('#db-ia .ag-g', { timeout: 30000 });
  await p.click('#db-ia [data-iamode="b"]');
  await p.evaluate(sv => document.querySelector(`#db-ia [data-iaagent="${sv}"]`).click(), SV);
  await p.waitForFunction(() => { const b = document.querySelector('#db-ia .ag-d-q b'); return b && b.textContent === 'Spécialiste vente'; });
  await pret(p);
  await p.$eval('#db-ia .ag-d .ia-tqs', e => e.scrollIntoView({ block: 'end' }));
  await p.waitForTimeout(300);
  Q = await questions(p);
  await p.screenshot({ path: path.join(OUT, 'code-2-telephone.png') });
  verifie('au téléphone : les quatre questions l’une sous l’autre', Q.length === 4 && new Set(Q.map(x => x.y)).size === 4, JSON.stringify(Q));
  await ctx.close();

  verifie('sans erreur de page', err.length === 0, err.join(' | '));
  await b.close();
  console.log(ko ? `\n${ko} KO` : '\ntout est vérifié');
  process.exit(ko ? 1 : 0);
})();
