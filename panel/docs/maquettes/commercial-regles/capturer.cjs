/* MAQUETTE, rien n'est codé (05/12/2026, Sam) : « Spécialiste vente doit aussi développer : demande s'il doit envoyer un
 * mailing ? un mailing SMS relié au bon de commande en ligne… vraiment faire le travail d'un commercial ; ensuite mettre
 * dans les paramètres de chaque dashboard franchisé l'état des jetons disponibles (500), leurs SMS (300, exemple) et les
 * mails envoyés ce mois avec jauge » ; « tout ce qui est en fonction avec le développement des bureaux, livraison au
 * bureau via le webshop, le renvoi et rappel des SMS aux clients » ; « création de voucher pour un certain bureau,
 * création de voucher + envoi SMS aux clients qui sont dans la fidélité Découverte ; ce sont des règles réseau que le
 * franchisé décide oui ou non, toggle on ou off (faire une maquette screenshot pour voir comment organiser et ensuite
 * on valide) ».
 *
 * Le vrai dashboard (site assemblé, 127.0.0.1:8120, magasin 2, lectures relayées en GET), dans lequel la maquette est
 * posée : ce que l'agent propose (au clic sur lui), la page de ses règles, les jauges dans les Paramètres.
 * Les comptes de Corbais sont réels (clients Découverte, entreprises, demande de bureau, offres) ; les jauges et les
 * envois du mois sont des EXEMPLES : rien ne les compte encore.
 *   node panel/docs/maquettes/commercial-regles/capturer.cjs <dossier des réponses du banc des rapports> */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const BASE = 'http://127.0.0.1:8120', OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit';
const DOS = process.argv[2], METIERS = path.join(__dirname, '../../../../trooper/public/trooper/metiers');
if (!DOS || !fs.existsSync(path.join(DOS, 'rapport-specialiste-vente.json'))) { console.error('usage : node capturer.cjs <dossier>'); process.exit(2); }

const CSS = `
.tu-annonce{display:none!important}
.mq-j{display:block;height:4px;border-radius:2px;background:rgba(34,34,34,.09);margin-top:6px;overflow:hidden}.mq-j i{display:block;height:100%;border-radius:2px;background:#8D1D2C}
.mq-msg{background:#faf8f4;border-radius:8px;padding:12px 14px;font-size:13px;line-height:1.5;color:#2a2622}
.mq-msg small{display:block;margin-top:8px;color:#7a736a;font-size:12px}
.mq-acts{display:flex;gap:8px;margin-top:10px;flex-wrap:wrap}
.mq-oui{background:#8D1D2C!important;color:#fff!important;border-color:#8D1D2C!important}
.mq-lien{margin:8px 2px 0;font-size:12px;color:#7a736a}.mq-lien button{border:0;background:none;padding:0;font:inherit;color:#8D1D2C;cursor:pointer}
.mq-page{padding:6px 4px 30px}
.mq-page p.mq-i{margin:0 0 6px;font-size:14px;color:#2a2622;max-width:900px}
.mq-page p.mq-m{margin:0 0 18px;font-size:12.5px;color:#7a736a}
.mq-t{width:100%;border-collapse:separate;border-spacing:0;background:#fff;border:1px solid rgba(34,34,34,.1);border-radius:8px;overflow:hidden}
.mq-t th{font-size:11px;letter-spacing:.04em;text-transform:uppercase;color:#7a736a;font-weight:400;text-align:left;padding:10px 14px;border-bottom:1px solid rgba(34,34,34,.08)}
.mq-t td{padding:11px 14px;font-size:13px;border-bottom:1px solid rgba(34,34,34,.06);vertical-align:middle;color:#2a2622}
.mq-t tr:last-child td{border-bottom:0}
.mq-t tr.g td{padding:14px 14px 4px;border-bottom:0;font-size:11px;letter-spacing:.04em;text-transform:uppercase;color:#7a736a}
.mq-t td small{display:block;color:#7a736a;font-size:12px;margin-top:2px}
.mq-t td.q{color:#7a736a;font-size:12.5px}.mq-t td.s{width:52px;text-align:right}
.mq-t tr.off td:not(.s){color:#9a948b}.mq-t tr.off td small{color:#b3ada4}
.mq-par .t b em{font-style:normal;color:#7a736a;margin-left:6px;font-size:12px}
.mq-e,.mq-par .t b em.mq-e{font-style:normal;color:#B0792A;margin-left:5px;font-size:12px}
.mq-page p.mq-m .mq-e{margin:0 3px 0 10px}
`;
const sw = on => `<button type="button" class="par-sw${on ? ' on' : ''}" role="switch" aria-checked="${on}"></button>`;

/* 1 · ce que l'agent propose : posé entre ses « à faire » et son rapport */
const PROPOSE = `<p class="ag-d-t ag-d-t2">Ce qu’il propose · rien ne part sans votre oui</p>
<table>
  <tr><td class="n">1</td><td>Envoyer un SMS aux clients Découverte, avec un bon</td><td class="q">449 clients venus une seule fois · il vous reste 188 SMS</td><td class="a"></td></tr>
  <tr><td class="n"></td><td colspan="3"><div class="mq-msg">L’Atelier By Corbais : merci de votre visite ! -50 % sur une tarte avec votre bon, à commander ici : atelierby.be/w/7KQ2 · STOP : atelierby.be/s/7KQ2
    <small>Le bon : −50 % sur une tarte entière, 30 jours, un par client · règle du réseau « Faire revenir les clients Découverte »</small></div>
    <div class="mq-acts"><button type="button" class="db-btn mq-oui">Oui, envoyer aux 188 derniers venus</button><button type="button" class="db-btn">Modifier</button><button type="button" class="db-btn">Non, pas ce mois-ci</button></div></td></tr>
  <tr><td class="n">2</td><td>Envoyer son bon de bienvenue au bureau qui attend</td><td class="q">1 demande reçue le 04/12 · part à la validation</td><td class="a"><button type="button" class="db-btn">Ouvrir les bureaux ›</button></td></tr>
  <tr><td class="n">3</td><td>Écrire aux entreprises qui ne commandent plus</td><td class="q">667 sur 717 · e-mail avec le bon de commande en ligne</td><td class="a"><button type="button" class="db-btn">Voir le message ›</button></td></tr>
  <tr><td class="n">4</td><td>Relancer les offres restées sans réponse</td><td class="q">6 offres en cours · SMS, puis e-mail</td><td class="a"><button type="button" class="db-btn">Ouvrir les offres ›</button></td></tr>
</table>
<p class="mq-lien">Ses règles : 5 allumées sur 9 · <button type="button">les régler ›</button></p>`;

/* 2 · la page des règles : le réseau les écrit, le magasin les allume */
const E = '<em class="mq-e" title="compte dans un forfait du mois">€</em>';
const R = (on, nom, desc, qui, quand, par, bon, envoi) => `<tr class="${on ? '' : 'off'}"><td>${nom}${/SMS/.test(par) ? E : ''}<small>${desc}</small></td><td class="q">${qui}</td><td class="q">${quand}</td><td class="q">${par}</td><td class="q">${bon}</td><td class="q">${envoi}</td><td class="s">${sw(on)}</td></tr>`;
const REGLES = `<div class="mq-page">
  <p class="mq-i">Le réseau écrit les règles : le message, le bon, le rythme. Vous décidez lesquelles tournent à Corbais.</p>
  <p class="mq-m">Ce mois-ci : 112 SMS sur 300 · 61 e-mails · 180 jetons sur 500 · ${E} compte dans un forfait du mois</p>
  <table class="mq-t">
    <tr><th>Règle</th><th>Pour qui</th><th>Quand</th><th>Par</th><th>Le bon</th><th>Envoi</th><th></th></tr>
    <tr class="g"><td colspan="7">Bureaux et livraison au bureau</td></tr>
    ${R(true, 'Bienvenue au nouveau bureau', 'le lien du webshop pour commander, livré au bureau', 'le contact du bureau', 'à la validation de sa demande', 'e-mail et SMS', 'bon de bienvenue du bureau', 'part seul')}
    ${R(true, 'Bureau sans commande pour demain', 'un rappel court avant la clôture', 'les bureaux de la tournée du lendemain', 'la veille, avant 16 h', 'SMS', '—', 'part seul')}
    ${R(false, 'Bureau qui ne commande plus', 'un bon créé pour ce bureau, à son nom', 'bureau sans commande depuis 30 jours', 'une fois, puis à 60 jours', 'e-mail', 'un bon pour ce bureau', 'vous demande')}
    ${R(false, 'Annoncer la livraison au bureau', 'les entreprises de votre zone qui ne sont pas encore livrées', '667 entreprises sans commande récente', 'une fois', 'e-mail', 'bon de bienvenue du bureau', 'vous demande')}
    <tr class="g"><td colspan="7">Clients de la carte de fidélité</td></tr>
    ${R(true, 'Faire revenir les clients Découverte', 'venus une seule fois : un bon pour revenir', '449 clients Découverte', 'une fois par mois', 'SMS', '−50 % sur une tarte', 'vous demande')}
    ${R(false, 'Remercier un client qui monte de niveau', 'd’Occasionnel à Régulier, de Régulier à Hebdo', '218 clients Occasionnel aujourd’hui', 'au changement de niveau', 'SMS', 'une viennoiserie offerte', 'part seul')}
    ${R(true, 'Rappel la veille du retrait', 'le jour, l’heure, ce qui reste à payer', 'le client de la commande', 'la veille, 17 h', 'e-mail et SMS', '—', 'part seul')}
    <tr class="g"><td colspan="7">Offres et mailing</td></tr>
    ${R(true, 'Relancer une offre sans réponse', 'puis « à appeler » après deux relances', 'le client de l’offre', '3 jours, puis 7 jours', 'SMS, puis e-mail', '—', 'vous demande')}
    ${R(false, 'Le mailing du mois', 'les nouveautés du réseau, le bon de commande en ligne', 'les clients qui ont un e-mail', 'le premier mardi du mois', 'e-mail', 'le bon du mois', 'vous demande')}
  </table></div>`;

/* 3 · les jauges du mois, en tête des Paramètres */
const J = (nom, desc, fait, sur, ic) => `<div class="par-it mq-par"><span class="par-ic"><svg viewBox="0 0 24 24"><path d="${ic}"/></svg></span><span class="t"><b>${nom}<em>${fait} sur ${sur}</em></b><small>${desc}</small><span class="mq-j"><i style="width:${Math.round(100 * parseInt(String(fait).replace(/\D/g, ''), 10) / parseInt(String(sur).replace(/\D/g, ''), 10))}%"></i></span></span></div>`;
const JAUGES = `<div class="par-g">Ce mois-ci</div>
  ${J('Jetons de l’assistant', 'questions posées, messages écrits par les agents', '180', '500', 'M12 3l2.5 5.5L20 9.5l-4 4 1 5.5-5-2.8-5 2.8 1-5.5-4-4 5.5-1z')}
  ${J('SMS', 'rappels, relances, bons envoyés aux clients', '112', '300', 'M4 5h16v11H9l-5 4z')}
  ${J('E-mails', 'envoyés par la boîte du magasin', '61', '1 000', 'M3 5h18v14H3zM3 6l9 7 9-7')}`;
/* 3 bis · ce que le magasin autorise aux agents (05/12/2026 : « dans les paramètres il faut ce qu'il autorise ou pas à
 * faire aux agents, et mettre un petit signe argent si c'est lié à un budget (SMS, tokens…) ») */
const A = (on, nom, desc, budget, ic) => `<div class="par-it"><span class="par-ic"><svg viewBox="0 0 24 24"><path d="${ic}"/></svg></span><span class="t"><b>${nom}${budget ? E : ''}</b><small>${desc}</small></span>${sw(on)}</div>`;
const AUTORISE = `<div class="par-g">Ce que vous autorisez aux agents</div>
  ${A(true, 'Répondre à vos questions', 'les douze agents · jetons', true, 'M4 5h16v11H9l-5 4z')}
  ${A(true, 'Écrire des messages pour vous', 'offres, relances, réponses de la boîte · jetons', true, 'M4 20h4L19 9l-4-4L4 16zM14 6l4 4')}
  ${A(true, 'Envoyer des SMS aux clients', 'Spécialiste vente : rappels, relances, bons · SMS', true, 'M7 3h10v18H7zM11 18h2')}
  ${A(true, 'Envoyer des e-mails aux clients', 'depuis la boîte du magasin', false, 'M3 5h18v14H3zM3 6l9 7 9-7')}
  ${A(false, 'Créer des bons', 'pour un bureau, pour un niveau de fidélité', false, 'M3 8h18v3a2 2 0 0 0 0 4v3H3v-3a2 2 0 0 0 0-4zM14 8v10')}
  ${A(false, 'Envoyer sans vous demander', 'seulement les règles que le réseau laisse partir seules', false, 'M5 12l5 5L20 7')}`;
const REGLE_PAR = `<div class="par-it cl"><span class="par-ic"><svg viewBox="0 0 24 24"><path d="M4 7h10M18 7h2M4 17h2M10 17h10M16 5v4M8 15v4"/></svg></span><span class="t"><b>Règles du Spécialiste vente</b><small>5 allumées sur 9 : bureaux, fidélité, offres, mailing</small></span><span class="par-chev" aria-hidden="true">›</span></div>`;

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const err = [];
  const ctx = await b.newContext({ locale: 'fr-BE', viewport: { width: 1440, height: 1700 }, deviceScaleFactor: 2 });
  await ctx.route('**/trooper/metiers/*.svg', r => { const f = path.join(METIERS, path.basename(new URL(r.request().url()).pathname));
    return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'image/svg+xml', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, body: '' }); });
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (pa === '/assistant/magasin/equipe' && fs.existsSync(path.join(DOS, 'apres.json'))) { return r.fulfill({ status: 200, contentType: 'application/json', body: fs.readFileSync(path.join(DOS, 'apres.json')) }); }
    if (pa === '/assistant/magasin/rapport') {
      const f = path.join(DOS, 'rapport-' + path.basename(u.searchParams.get('agent') || '') + '.json');
      return fs.existsSync(f) ? r.fulfill({ status: 200, contentType: 'application/json', body: fs.readFileSync(f) }) : r.fulfill({ status: 404, json: { error: 'route inconnue' } });
    }
    try {
      const res = await fetch(PROD + pa + u.search, { headers: { 'Content-Type': 'application/json' }, signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  const p = await ctx.newPage();
  p.on('pageerror', e => err.push(e.message));
  const ouvrir = async () => {
    await p.goto(BASE + '/dashboard/?shop=2&vue=assistant', { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('#db-ia-page .ag-g', { timeout: 90000 });
    await p.addStyleTag({ content: CSS });
    await p.waitForLoadState('networkidle', { timeout: 60000 }).catch(() => {});
    await p.waitForFunction(() => { const I = [...document.querySelectorAll('.ag-g img')]; return I.length && I.every(i => i.complete && i.naturalWidth > 0); }, null, { timeout: 60000 });
    await p.evaluate(() => document.fonts.ready);
  };
  const zonePage = () => p.evaluate(() => { const g = document.querySelector('#db-ia-page').getBoundingClientRect(), d = (document.querySelector('.ag-d') || document.querySelector('.mq-page')).getBoundingClientRect();
    return { x: Math.max(0, g.x - 8), y: Math.max(0, g.y - 8), width: g.width + 16, height: Math.min(innerHeight - 20, d.bottom - g.y + 24) }; });
  const photo = async (nom, clip) => { await p.mouse.move(720, 1690); await p.waitForTimeout(350); await p.screenshot({ path: path.join(OUT, nom + '.png'), clip }); console.log('✓', nom); };

  /* 1 · l'agent : avant, puis avec ce qu'il propose */
  await ouvrir();
  await p.click('.ag-g [data-iaagent="specialiste-vente"]'); await p.waitForSelector('.ag-d .ag-rap', { timeout: 15000 });
  await photo('avant-1-agent', await zonePage());
  await p.evaluate(html => { const t = [...document.querySelectorAll('.ag-d-k .ag-d-t2')].pop(); t.insertAdjacentHTML('beforebegin', html); }, PROPOSE);
  await photo('apres-1-agent', await zonePage());

  /* 2 · la page des règles */
  await ouvrir();
  await p.evaluate(html => {
    document.querySelector('#db-ia-page').innerHTML = html;
    const T = [...document.querySelectorAll('.db-nav *')].find(e => e.children.length === 0 && e.textContent.trim() === 'Assistant IA');
    if (T) { T.textContent = 'Règles du Spécialiste vente'; }
  }, REGLES);
  const z = await p.evaluate(() => { const n = document.querySelector('.db-nav').getBoundingClientRect(), d = document.querySelector('.mq-page').getBoundingClientRect(); return { x: Math.max(0, n.x - 8), y: Math.max(0, n.y - 8), width: n.width + 16, height: d.bottom - n.y + 16 }; });
  await photo('apres-2-regles', z);

  /* 3 · les Paramètres : avant, puis avec les jauges du mois et l'entrée des règles */
  await ouvrir();
  await p.click('[data-par]'); await p.waitForSelector('.par-lst .par-it', { timeout: 15000 }); await p.waitForTimeout(800);
  // l'adresse de la boîte du magasin ne sort pas dans une capture ; le haut de la feuille suffit
  await p.evaluate(() => { document.querySelectorAll('.par-it .t small').forEach(e => { if (/@/.test(e.textContent)) { e.textContent = 'l’adresse e-mail du magasin'; } }); });
  const zonePar = () => p.evaluate(() => { const h = document.querySelector('.par-hd'); let e = h.parentElement; const r = e.getBoundingClientRect(); return { x: Math.max(0, r.x - 12), y: Math.max(0, r.y - 12), width: r.width + 24, height: Math.min(1500, r.height + 24) }; });
  await photo('avant-3-parametres', await zonePar());
  await p.evaluate(([jauges, regle]) => {
    const L = document.querySelector('.par-lst'); L.insertAdjacentHTML('afterbegin', jauges);
    L.querySelectorAll('.mq-par .t b').forEach((x, i) => { if (i < 2) { x.insertAdjacentHTML('beforeend', '<em class="mq-e">€</em>'); } });   // jetons et SMS : un budget
    const G = [...L.querySelectorAll('.par-g')].find(g => /automatisations/i.test(g.textContent));
    if (G) { G.insertAdjacentHTML('afterend', regle); }
  }, [JAUGES + AUTORISE, REGLE_PAR]);
  await photo('apres-3-parametres', await zonePar());

  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
