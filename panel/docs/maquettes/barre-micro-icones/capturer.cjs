/* La barre du haut : trois micro-icônes toujours visibles (05/12/2026, Sam : « oui toujours visible (micro icône), fais un
 * screenshot mockup ») — le système de caisse (licence TF Buddy), les redevances, les paiements en ligne (Stripe Connect).
 * Captures au banc, TF Buddy simulé, données FICTIVES ; rien ne s'écrit. AVANT : la vraie barre, la réponse de
 * `/dashboard/barre/alertes` fixée par état. APRÈS : la même barre, les icônes posées dans le DOM par ce script (le code du
 * dashboard n'est pas touché).
 *   TMPDIR=… BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8771 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/barre-micro-icones/capturer.cjs        (depuis la racine du dépôt)
 * Images : avant-<état>.png, apres-<état>.png, planche.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8771';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3 }) + '.banc-magasin';
const CADRE = { x: 700, y: 24, width: 740, height: 156 };

/* Les icônes (trait 1.7, comme le rail) : une caisse, un pour-cent, une carte. */
const ICO = {
  caisse: '<rect x="4" y="3.5" width="16" height="10.5" rx="2"/><path d="M12 14v3.5M7.5 20.5h9M3.5 20.5h17M8 17.5h8"/>',
  redevances: '<circle cx="7.5" cy="7.5" r="2.6"/><circle cx="16.5" cy="16.5" r="2.6"/><path d="M19 5 5 19"/>',
  stripe: '<rect x="3" y="5.5" width="18" height="13" rx="2.5"/><path d="M3 10h18M7 14.5h4"/>',
};
/* Les états : la réponse des alertes d'aujourd'hui (avant) ; pour l'après, [icône, ton, titre, détail] et l'icône survolée. */
const ETATS = [
  { k: 'a-jour', nom: 'Tout est à jour', compte: true, alertes: [],
    apres: [['caisse', 'ok', 'Système de caisse', 'licence TF Buddy active jusqu’au 31/12'], ['redevances', 'ok', 'Redevances', 'à jour · prochaine échéance le 15/12'], ['stripe', 'ok', 'Paiements en ligne', 'compte Stripe prêt, encaissement activé']], survol: 1 },
  { k: 'bientot', nom: 'Une échéance approche', compte: true, alertes: [{ quoi: 'redevances', ton: 'faible', texte: 'Redevances : échéance le 09/12 (2 091,57 €)', aller: { vue: 'redevances' } }],
    apres: [['caisse', 'ok', 'Système de caisse', 'licence TF Buddy active jusqu’au 31/12'], ['redevances', 'att', 'Redevances', 'échéance le 09/12 · 2 091,57 €'], ['stripe', 'att', 'Paiements en ligne', 'Stripe demande des informations : à compléter']], survol: 2 },
  { k: 'retard', nom: 'Quelque chose est à traiter', compte: true, alertes: [{ quoi: 'redevances', ton: 'ko', texte: 'Redevances en retard : 2 007,57 €', aller: { vue: 'redevances' } }],
    apres: [['caisse', 'ok', 'Système de caisse', 'licence TF Buddy active jusqu’au 31/12'], ['redevances', 'ko', 'Redevances', 'en retard depuis le 16/11 · 2 007,57 €'], ['stripe', 'ok', 'Paiements en ligne', 'compte Stripe prêt, encaissement activé']], survol: -1, texte: 'Redevances en retard : 2 007,57 €' },
  { k: 'sans-compte', nom: 'Compte TF Buddy du magasin pas connecté', compte: false, alertes: [],
    apres: [['caisse', 'faible', 'Système de caisse', 'pas lu : connectez le compte TF Buddy du magasin'], ['redevances', 'faible', 'Redevances', 'pas lu : connectez le compte TF Buddy du magasin'], ['stripe', 'faible', 'Paiements en ligne', 'pas lu : connectez le compte TF Buddy du magasin']], survol: 2 },
];

async function page(b, e) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  if (e.compte) { await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]); }
  await ctx.route('**/*', r => /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(r.request().url()) || /^(data|blob):/.test(r.request().url()) ? r.continue() : r.abort());
  await ctx.route('**/api/cockpit/acces/moi', r => r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }));
  // L'état regardé : ce que rend aujourd'hui /dashboard/barre/alertes dans ce cas. Les notifications du banc, sans l'urgente
  // (son titre s'écrit au même endroit et brouillerait la comparaison).
  await ctx.route('**/dashboard/barre/alertes*', r => r.fulfill({ status: 200, json: { ok: true, alertes: e.alertes } }));
  await ctx.route('**/dashboard/barre/notifications?*', async r => {
    const rep = await r.fetch(); let d; try { d = await rep.json(); } catch (x) { return r.fulfill({ response: rep }); }
    if (d && Array.isArray(d.notifications)) { d.notifications.forEach(n => { if (n.priorite === 'urgent') { n.priorite = 'warning'; } }); }
    return r.fulfill({ status: rep.status(), json: d });
  });
  const p = await ctx.newPage();
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=ops', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.bar .bar-b', { timeout: 60000 }); await p.waitForTimeout(6500);
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  return p;
}

/** Les trois icônes devant Rechercher ; en retard, le texte reste devant elles ; la bulle de l'icône survolée. */
async function poser(p, e) {
  await p.evaluate(([e, ICO]) => {
    const css = document.createElement('style');
    css.textContent = `
      .mi-g{display:inline-flex;align-items:center;gap:2px;margin-right:4px}
      .mi{position:relative;width:30px;height:30px;padding:0;border:0;border-radius:7px;background:transparent;display:inline-grid;place-items:center;cursor:pointer}
      .mi svg{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}
      .mi.on{background:var(--paper,#f7f3ed)}
      .mi-b{position:absolute;top:36px;right:-6px;z-index:5;min-width:230px;box-sizing:border-box;padding:9px 12px;border:1px solid var(--line,#e3ddd5);border-radius:8px;background:#fff;
        box-shadow:0 6px 18px rgba(40,30,20,.10);text-align:left;font-size:12.5px;line-height:1.45;white-space:nowrap}
      .mi-b b{display:block;font-weight:500;color:var(--ink,#2b2b2b)}
      .mi-b i{display:block;font-style:normal}
      .mi-b small{display:block;margin-top:3px;font-size:11.5px;color:var(--faint,#9a948c)}`;
    document.head.appendChild(css);
    const bar = document.querySelector('.bar'), als = bar.querySelector('.bar-als');
    if (als) { als.remove(); }
    const ou = { caisse: 'Réglages › Abonnement', redevances: 'Trésorerie › Redevances', stripe: 'Boutique en ligne › Paiements' };
    const g = document.createElement('span');
    g.className = 'mi-g';
    g.innerHTML = e.apres.map(([ic, ton, titre, detail], i) => `<button type="button" class="mi bar-${ton}${i === e.survol ? ' on' : ''}" aria-label="${titre} : ${detail}"><svg viewBox="0 0 24 24" aria-hidden="true">${ICO[ic]}</svg>${i === e.survol
      ? `<span class="mi-b"><b>${titre}</b><i class="bar-${ton}">${detail.charAt(0).toUpperCase() + detail.slice(1)}</i><small>${ton === 'faible' ? 'Un clic connecte le compte' : 'Un clic ouvre ' + ou[ic]}</small></span>` : ''}</button>`).join('');
    bar.insertBefore(g, bar.querySelector('.bar-b'));
    if (e.texte) { const t = document.createElement('span'); t.className = 'bar-als'; t.innerHTML = `<button type="button" class="bar-alerte bar-ko">${e.texte}</button>`; bar.insertBefore(t, g); }
  }, [e, ICO]);
  await p.waitForTimeout(300);
}

(async () => {
  const b = await pw.chromium.launch();
  for (const e of ETATS) {
    const p = await page(b, e);
    await p.evaluate(() => document.activeElement && document.activeElement.blur());
    await p.screenshot({ path: path.join(OUT, `avant-${e.k}.png`), clip: CADRE }); console.log('✓ avant-' + e.k + '.png');
    await poser(p, e);
    await p.screenshot({ path: path.join(OUT, `apres-${e.k}.png`), clip: CADRE }); console.log('✓ apres-' + e.k + '.png');
    await p.context().close();
  }
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 18px;font-size:15px;max-width:1250px}
    table{border-collapse:separate;border-spacing:0 14px} th{font-size:16px;text-align:left;padding:0 0 0 2px} td{vertical-align:top;padding:0 22px 0 0}
    .e{width:170px;font-weight:650;font-size:14px;padding-top:6px}
    img{display:block;width:${CADRE.width * .76}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>La barre du haut : trois micro-icônes toujours visibles</h1>
    <p class="q">Système de caisse (licence TF Buddy), redevances, paiements en ligne (Stripe Connect). Vert : à jour. Or : bientôt, ou à compléter. Bordeaux : à traiter, et le texte reste écrit. Gris : pas lu. Au survol, le détail ; un clic ouvre la page.</p>
    <table><tr><th></th><th>Avant (en ligne)</th><th>Après (proposé)</th></tr>
    ${ETATS.map(e => `<tr><td class="e">${e.nom}</td><td><img src="${img('avant-' + e.k + '.png')}"></td><td><img src="${img('apres-' + e.k + '.png')}"></td></tr>`).join('')}</table>`;
  const ctx = await b.newContext({ viewport: { width: 1420, height: 300 }, deviceScaleFactor: 2 });
  const pl = await ctx.newPage(); await pl.setContent(html); await pl.waitForTimeout(300);
  await pl.screenshot({ path: path.join(OUT, 'planche.png'), fullPage: true }); console.log('✓ planche.png');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
