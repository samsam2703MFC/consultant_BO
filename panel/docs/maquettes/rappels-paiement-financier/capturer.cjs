/* « Les rappels de paiement du Directeur financier » (09/12/2026, Sam : « l'agent trooper financier doit pouvoir, en
 * fonction des paramètres — rappel automatique à 7 jours = rappel doux, 14 jours rappel, ensuite mail + SMS tous les
 * 7 jours — s'occuper de tout ça et faire un rapport ») — avant / après, le vrai dashboard : le site assemblé servi en
 * local (127.0.0.1:8110) ; Clients, Factures et le compte TF Buddy du magasin sur le banc (banc.php, factures_sim.php :
 * entreprises, factures et montants FICTIFS), 127.0.0.1:8111 ; le reste lu en production, en lecture seule.
 * L'APRÈS est l'écran réel RETOUCHÉ DANS LA PAGE : rien n'est codé, aucun e-mail ni SMS ne part.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8110 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8111 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/rappels-paiement-financier/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, BASE = 'http://127.0.0.1:8110', PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8111/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
const PORTRAIT = '/trooper/metiers/trooper_M04-direction_MET-25_directeur-financier_H3-neutre.svg';

/* Le suivi montré par entreprise (fictif, cohérent avec le banc : qui a de l'échu, qui n'en a pas). */
const SUIVI = {
  801: ['ac', 'rappel à valider', 'échue depuis 15 jours · rappel doux le 01/12'],
  800: ['gr', 'rappel le 12/12', 'rappel doux envoyé le 05/12'],
  805: ['ac', 'rappel doux à valider', 'échue depuis 8 jours'],
  808: ['ac', 'à appeler', '3 rappels sans paiement · e-mail + SMS le 02/12'],
  802: ['gr', '—', 'rien d’échu'], 803: ['gr', '—', 'rien d’échu'], 804: ['gr', '—', 'rien d’échu'],
};

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  await fetch('http://127.0.0.1:8111/banc/factures-raz');
  const err = [], lus = new Set();
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: 'banc-r0', expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
    const banc = /^\/dashboard\/(clients|factures|tfb|livraison|bureaux-dev)/.test(pa);
    // En ligne : des lectures seulement ; jamais une route qui ouvre une session ou fabrique un lien (un GET peut écrire en aval).
    if (!banc && (m !== 'GET' || /\/(ouvrir|lien)(\/|\?|$)/.test(pa))) { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    if (!banc) { lus.add(pa.split('?')[0]); }
    try {
      const h = { 'Content-Type': 'application/json' }; const j = r.request().headers()['x-tfb-jeton']; if (j) { h['X-TFB-Jeton'] = j; }
      const res = await fetch((banc ? BANC : PROD) + pa, { method: m, headers: h, body: m === 'GET' ? undefined : r.request().postData(), signal: AbortSignal.timeout(60000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  const p = await ctx.newPage();
  p.on('pageerror', e => err.push(e.message));
  const photo = async nom => { await p.waitForTimeout(600); await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); };

  /* AVANT : Les chiffres › Factures › Émises › Impayés des entreprises, tel qu'il est en ligne. */
  await p.goto(BASE + '/dashboard/?shop=3&vue=factures&fa=emises', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('.fac-module', { timeout: 120000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.evaluate(() => document.fonts.ready);
  await p.waitForSelector('.fac-module [data-act="impayes"]', { timeout: 60000 });
  await p.click('.fac-module [data-act="impayes"]');
  await p.waitForSelector('.fac-module [data-act="ic-relancer"]', { timeout: 60000 });
  await photo('avant-1-impayes');

  /* APRÈS 1 : la bande du Directeur financier sous le résumé, la colonne Suivi. */
  await p.evaluate(([SUIVI, PORTRAIT]) => {
    const mod = document.querySelector('.fac-module'), table = mod.querySelector('table');
    const carte = table.closest('.card') || table.parentElement;
    const bande = document.createElement('section');
    bande.className = 'of-ag'; bande.setAttribute('aria-label', 'Directeur financier');
    bande.innerHTML = `<img class="of-ag-p" src="${PORTRAIT}" alt="">
      <div class="of-ag-n"><span class="of-eyebrow">Troop · Directeur financier</span>Il rappelle les factures échues<small>rappel doux à 7 jours, rappel à 14 jours, puis e-mail + SMS tous les 7 jours · réglé par le réseau</small></div>
      <table class="of-ag-chif"><thead><tr><th>À valider</th><th>Rappels prévus</th><th>À appeler</th><th>Payé après rappel · 30 j</th></tr></thead>
        <tbody><tr><td class="of-ag-ac">2</td><td>1</td><td class="of-ag-ac">1</td><td>3 <small>· 412,60 €</small></td></tr></tbody></table>
      <div class="of-ag-mode"><select aria-label="Mode du Directeur financier"><option>Éteint</option><option selected>Prépare, vous validez</option><option>Relance seul</option></select><button type="button" class="of-lien">Réglages</button></div>`;
    carte.parentElement.insertBefore(bande, carte);
    const th = document.createElement('th'); th.textContent = 'Suivi';
    const tete = table.querySelector('thead tr'); tete.insertBefore(th, tete.lastElementChild);
    table.querySelectorAll('tbody tr').forEach(tr => {
      const bt = tr.querySelector('[data-act="ic-voir"]'); const s = bt ? SUIVI[bt.dataset.id] : null;
      const td = document.createElement('td'); td.className = 'c-sv';
      td.innerHTML = s ? `<span class="of-ag-${s[0]}">${s[1]}</span><small style="display:block;font-size:11.5px;color:var(--muted-2)">${s[2]}</small>` : '<span class="of-ag-gr">—</span>';
      tr.insertBefore(td, tr.lastElementChild);
    });
  }, [SUIVI, PORTRAIT]);
  await p.waitForTimeout(500);
  await photo('apres-1-impayes');

  /* APRÈS 2 : « Réglages » — les trois modes (au magasin), les moments (au réseau : lus, pas d'interrupteur). */
  await p.evaluate(PORTRAIT => {
    const f = document.createElement('div'); f.className = 'confirm of-ag-fen'; f.style.display = 'flex';
    f.innerHTML = `<div class="confirm__box card" role="dialog" aria-modal="true" aria-label="Réglages du Directeur financier">
      <div class="of-ag-tete"><img class="of-ag-pr" src="${PORTRAIT}" alt=""><div><span class="of-eyebrow">Troop · Directeur financier</span><h3>Ce qu’il fait de vos factures échues</h3></div></div>
      <div class="of-ag-modes" role="radiogroup" aria-label="Mode"><label><input type="radio" name="m"> Éteint</label><label><input type="radio" name="m" checked> Prépare, vous validez</label><label><input type="radio" name="m"> Relance seul</label></div>
      <p class="of-ag-mdesc">Il écrit chaque rappel à son jour ; rien ne part sans votre « Envoyer ».</p>
      <table class="of-ag-regt"><thead><tr><th>Quand</th><th>Ce qu’il fait</th><th>Par</th><th>Seul ?</th></tr></thead><tbody>
        <tr><td>7 jours après l’échéance</td><td>rappel doux : la facture a peut-être échappé au client</td><td>e-mail</td><td class="of-ag-ok">oui*</td></tr>
        <tr><td>14 jours après l’échéance</td><td>rappel : le paiement est attendu, les factures et l’IBAN rappelés</td><td>e-mail</td><td class="of-ag-ok">oui*</td></tr>
        <tr><td>ensuite, tous les 7 jours</td><td>rappel ferme, le total échu</td><td>e-mail + SMS</td><td class="of-ag-ok">oui*</td></tr>
        <tr><td>après 3 rappels sans paiement</td><td>vous demande d’appeler le client (les rappels continuent)</td><td>—</td><td class="of-ag-gr">—</td></tr>
        <tr><td>la facture est payée ou créditée</td><td>il s’arrête, et le note dans son rapport</td><td>—</td><td class="of-ag-gr">—</td></tr></tbody></table>
      <p class="of-ag-pied">* en mode « Relance seul ». Les délais (7 · 14 · 7 jours) sont réglés par le réseau, pour tous les magasins. Jamais seul : une remise, un échéancier, une note de crédit. Envois de 9 h à 19 h, pas le dimanche. Vous pouvez suspendre un client ou une facture (« paiement annoncé », « litige »). Les e-mails partent de la boîte du magasin, les SMS au nom du magasin.</p>
      <div class="confirm__actions"><button type="button" class="btn btn--ghost">Annuler</button><button type="button" class="btn btn--primary">Enregistrer</button></div></div>`;
    document.body.appendChild(f);
  }, PORTRAIT);
  await photo('apres-2-reglages');

  console.log('lu en ligne :', [...lus].sort().join(' '));
  console.log(err.length ? 'ERREURS :\n' + err.join('\n') : 'aucune erreur de page');
  await b.close();
})();
