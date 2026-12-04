/* Point 15 des décisions de l'audit fonctionnel du 04/12/2026 (part 7, D5) : proposer, ou non, un relevé de concurrent
 * VIDE (concurrents_tfb.php, wr_concurrents_releve : « Un relevé vide n'est pas proposé », écarté exprès au lot 4).
 * Avant : Concurrence › Gérer les concurrents › Boulangerie du Centre › Nouveau relevé, tel qu'il est au banc (recopie
 * seule). Après : la maquette du relevé vide, comme le panel (l'écran réel retouché dans la page, rien n'est codé, rien
 * n'est écrit) : le choix au moment de créer, puis le relevé vide ouvert, où les prix s'ajoutent un par un. FICTIF.
 * Les captures sont cadrées sur le tiroir (x 760 à 1440, 720 px de haut).
 * Servir le banc (depuis la racine du dépôt), puis lancer :
 *   TMPDIR=<dossier temporaire> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8764 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   BANC=http://127.0.0.1:8764 node panel/docs/maquettes/decisions-audit/15-releve-vide/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs'), path = require('path'), OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8764';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';

/** Les captures côte à côte, un titre court au-dessus de chaque colonne. */
async function planche(ctx, nom, titre, pied, imgs) {
  const q = await ctx.newPage();
  const L = 680, W = imgs.length * L + (imgs.length + 1) * 24;
  await q.setViewportSize({ width: W, height: 900 });
  const col = imgs.map(([f, t]) => `<figure style="margin:0;width:${L}px"><figcaption style="font:600 20px system-ui;margin:0 0 10px;color:#2b2b2b">${t}</figcaption><img src="data:image/png;base64,${fs.readFileSync(path.join(OUT, f)).toString('base64')}" style="width:${L}px;border:1px solid #d8d2c8;border-radius:8px"></figure>`).join('');
  await q.setContent(`<body style="margin:0;background:#f7f3ee"><div style="padding:18px 24px 6px;font:600 22px system-ui;color:#8c1d2c">${titre}</div>${pied ? `<div style="padding:0 24px 14px;font:15px/1.5 system-ui;color:#555;max-width:${W - 48}px">${pied}</div>` : ''}<div style="display:flex;gap:24px;padding:0 24px 24px">${col}</div></body>`);
  await q.waitForFunction(() => [...document.images].every(i => i.complete && i.naturalWidth > 0));
  await q.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom); await q.close();
}

(async () => {
  await fetch(BASE + '/banc/concurrents-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 1, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || u.startsWith('data:') ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'maquette : rien ne s’écrit' } }); }
    return r.continue();
  });
  const p = await ctx.newPage(), err = [];
  p.on('pageerror', e => err.push(e.message));
  const photo = async nom => { await p.waitForTimeout(300); await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: 760, y: 0, width: 680, height: 720 } }); console.log('✓', nom); };

  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=concurrence', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('[data-bmgerer]', { timeout: 90000 }); await p.waitForTimeout(1500);
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.click('[data-bmgerer]'); await p.waitForSelector('[data-cnq-ouvrir="71"]', { timeout: 60000 }); await p.waitForTimeout(600);
  await p.click('[data-cnq-ouvrir="71"]'); await p.waitForTimeout(400);
  await p.click('[data-cnq-nouveau="71"]'); await p.waitForSelector('.cnq-form-nv'); await p.waitForTimeout(400);
  await photo('avant');

  /* Après (1) : le choix au moment de créer, comme le modal « Nouvelle observation » du panel (Cloner / Vide). */
  await p.evaluate(() => {
    const f = document.querySelector('.cnq-form-nv'), txt = f.querySelector('p.cnq-mu');
    txt.insertAdjacentHTML('beforebegin', `<div class="lg" style="grid-column:1/-1"><span style="display:block;font-size:12px;color:var(--muted);margin:0 0 6px">Le relevé</span>
      <div class="seg" role="group"><button type="button">Recopier le relevé du 1 déc. 2026</button><button type="button" class="is-on">Relevé vide</button></div></div>`);
    txt.textContent = 'Un relevé daté, sans prix : ajoutez ensuite les prix vus, un par un.';
  });
  await photo('apres');

  /* Après (2) : le relevé vide ouvert ; « Ajouter un prix » reprend le formulaire « Corriger » d'un prix (mêmes champs). */
  await p.click('[data-cnq="annuler-nv"]'); await p.waitForTimeout(300);
  await p.click('[data-cnq-releve="801"]'); await p.waitForSelector('[data-cnq-el]', { timeout: 60000 }); await p.waitForTimeout(500);
  await p.click('[data-cnq-el] >> nth=0'); await p.waitForSelector('.cnq-form-el'); await p.waitForTimeout(400);
  await p.evaluate(() => {
    const f = document.querySelector('.cnq-form-el'), tab = f.closest('table'), box = tab.parentElement;
    const h = box.querySelector('h4'); if (h) { h.textContent = 'Boulangerie du Centre (fictive) · relevé du 4 déc. 2026'; const n = h.parentElement.querySelector('p.cnq-mu'); if (n) { n.remove(); } }
    f.querySelectorAll('input').forEach(i => { i.value = ''; });
    f.querySelectorAll('select').forEach(s => { s.selectedIndex = 0; });
    const acts = f.parentElement.querySelector('.cnq-acts');
    acts.innerHTML = '<button type="button" class="btn btn--sm btn--primary">Ajouter dans TF Buddy</button><button type="button" class="btn btn--sm btn--ghost">Annuler</button>';
    const bloc = document.createElement('div');
    bloc.innerHTML = `<p class="cnq-mu">Aucun prix dans ce relevé.</p><div style="font-weight:600;margin:14px 0 8px">Ajouter un prix</div>`;
    bloc.appendChild(f); bloc.appendChild(acts);
    tab.replaceWith(bloc);
    box.querySelectorAll('.cnq-acts').forEach(a => { if (/Supprimer ce relevé/.test(a.textContent)) { a.querySelector('button').textContent = 'Supprimer ce relevé'; } });
  });
  await photo('apres-suite');
  await p.close();

  await planche(ctx, 'planche', '15 · Proposer un relevé de concurrent vide ?',
    'Panel TF Buddy (<code>overview_by_competitor.twig</code>) : « Nouvelle observation » demande une date, une note et « Cloner la dernière observation » '
    + 'ou « Créer une observation vide » (<b>vide par défaut</b>), puis ouvre la page des prix. Dashboard : « Nouveau relevé » recopie seulement le dernier relevé '
    + '(<code>concurrents_tfb.php:368</code>) ; un premier prix se pose par « + Relevé terrain », qui crée le concurrent s’il le faut et le relevé du jour '
    + '(<code>consultant/src/benchmark.php:1080</code>). Le relevé vide demanderait aussi « Ajouter un prix » dans un relevé, qui n’existe pas aujourd’hui.',
    [['avant.png', 'Aujourd’hui : la recopie du dernier relevé, seule'], ['apres.png', 'Proposé : « Relevé vide » au choix, comme le panel'], ['apres-suite.png', '… puis les prix s’ajoutent dans le relevé']]);
  console.log(err.length ? 'erreurs : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})();
