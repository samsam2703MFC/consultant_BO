/* Demande de Sam du 05/12/2026 : « rajouter un bouton refresh ou dans le refresh du dashboard faire un reload de tout le
 * dashboard, de toutes les sections de l'opérationnel », puis « parfait qu'il relise les photos aussi ».
 * Mesure : après « ↻ Relire » sur l'Opérationnel, une autre page (Tâches) se relit-elle à son ouverture ?
 * Le vrai dashboard (site assemblé d'un arbre du dépôt, servi en local), devant une API simulée qui répond {} à toute
 * lecture, refuse toute écriture et note chaque appel. Rien ne sort du poste.
 *   php shared/bin/assembler_public.php <arbre>/public --racine <arbre> ; php -S 127.0.0.1:9101 -t <arbre>/public
 *   (l'« avant » : l'arbre d'aujourd'hui ; l'« après » : le même avec prototype.diff appliqué)
 *   node panel/docs/maquettes/relire-tout/autres-pages.cjs http://127.0.0.1:9101 */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const BASE = process.argv[2];
(async () => {
  const b = await pw.chromium.launch();
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  let journal = [];
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.fallback() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const u = new URL(r.request().url()), p = u.pathname.replace(/^.*\/api\/cockpit/, '');
    journal.push(p + u.search);
    if (p === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    return r.request().method() !== 'GET' ? r.fulfill({ status: 403, json: { error: 'banc' } }) : r.fulfill({ status: 200, json: {} });
  });
  const p = await ctx.newPage(); const err = []; p.on('pageerror', e => err.push(e.message));
  const aller = async v => { journal = []; await p.locator(`[data-vue="${v}"]`).first().click(); await p.waitForTimeout(2500); return journal.slice(); };
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=ops', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('[data-recharger]', { timeout: 30000 }); await p.waitForTimeout(3000);
  const s1 = await aller('taches'); await aller('ops');
  const s2 = await aller('taches'); await aller('ops');          // sans clic sur Relire : ce qui se relit tout seul
  journal = []; await p.locator('[data-recharger]').first().click(); await p.waitForTimeout(3000);
  const s3 = await aller('taches');                               // après Relire sur l'Opérationnel
  const s4 = await aller('ops'); const s5 = await aller('taches'); // puis une fois encore : plus rien à relire
  console.log('Tâches, 1re ouverture :', s1.length, '| rouverte sans Relire :', s2.length, '| rouverte après Relire :', s3.length, '(calcul neuf :', s3.filter(x => /rafraichir=1/.test(x)).length + ')', '| rouverte encore :', s5.length, '| erreurs de page :', err.length);
  if (err.length) { console.log(err.slice(0, 3).join('\n')); }
  await b.close();
})();
