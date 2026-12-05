/* Demande de Sam du 05/12/2026 : « rajouter un bouton refresh ou dans le refresh du dashboard faire un reload de tout le
 * dashboard, de toutes les sections de l'opérationnel », puis « parfait qu'il relise les photos aussi ».
 * Mesure : ce qu'un clic sur « ↻ Relire » envoie au serveur, page Opérationnel (deux clics à moins d'une minute d'écart).
 * Le vrai dashboard (site assemblé d'un arbre du dépôt, servi en local), devant une API simulée qui répond {} à toute
 * lecture, refuse toute écriture et note chaque appel. Rien ne sort du poste.
 *   php shared/bin/assembler_public.php <arbre>/public --racine <arbre> ; php -S 127.0.0.1:9101 -t <arbre>/public
 *   (l'« avant » : l'arbre d'aujourd'hui ; l'« après » : le même avec prototype.diff appliqué)
 *   node panel/docs/maquettes/relire-tout/mesurer.cjs http://127.0.0.1:9101 panel/docs/maquettes/relire-tout/avant.json */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs');
const [BASE, SORTIE] = process.argv.slice(2);
(async () => {
  const b = await pw.chromium.launch();
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 1, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  let journal = [];
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.fallback() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const u = new URL(r.request().url()), p = u.pathname.replace(/^.*\/api\/cockpit/, '');
    journal.push({ m: r.request().method(), p, q: u.search });
    if (p === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'banc : aucune écriture' } }); }
    return r.fulfill({ status: 200, json: {} });
  });
  const p = await ctx.newPage();
  const err = []; p.on('pageerror', e => err.push(e.message));
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=ops', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('[data-recharger]', { timeout: 30000 });
  await p.waitForTimeout(4000);
  const ouverture = journal; journal = [];
  await p.locator('[data-recharger]').first().click();
  await p.waitForTimeout(4000);
  const clic1 = journal; journal = [];
  await p.locator('[data-recharger]').first().click();
  await p.waitForTimeout(3000);
  const clic2 = journal;
  fs.writeFileSync(SORTIE, JSON.stringify({ ouverture, clic1, clic2, err: err.slice(0, 10) }, null, 1));
  const court = l => l.map(x => x.m + ' ' + x.p + x.q).sort();
  console.log('ouverture', ouverture.length, '| clic 1', clic1.length, '| clic 2', clic2.length, '| erreurs de page', err.length);
  console.log(court(clic1).join('\n'));
  if (err.length) { console.log('ERR', err.slice(0, 5).join('\n')); }
  await b.close();
})();
