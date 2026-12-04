/* Le Spécialiste vente de Troop dans Vendre › Offres (04/12/2026, Sam : « rajouter un agent trooper de commercial dans les
 * offres du dashboard (envoie des SMS, des mails, réponses…) », puis « fonce, fais la maquette avant après » et « il est déjà
 * dans les trooper de consultant bo, recherche le poste ») : avant / après, au banc, données FICTIVES. L'après est l'écran
 * réel retouché dans la page : rien n'est codé, rien n'est écrit, aucun e-mail ni SMS ne part.
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8401 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   php panel/docs/maquettes/offres-agent-commercial/semer.php
 *   node panel/docs/maquettes/offres-agent-commercial/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs'), path = require('path'), OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8401';
const RACINE = path.resolve(__dirname, '../../../..');
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
// Le portrait du poste, tel que Troop le montre (pack M04, Spécialiste vente et planogramme, humeur « content »).
const PORTRAIT = 'data:image/svg+xml;base64,' + fs.readFileSync(path.join(RACINE, 'trooper/public/trooper/metiers/trooper_M04-direction_MET-27_specialiste-vente_H2-content.svg')).toString('base64');

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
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
  const photo = async nom => { await p.waitForTimeout(400); await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); };
  const bandeau = (t, s) => p.evaluate(([t, s]) => {
    let d = document.getElementById('mq-bandeau'); if (!d) { d = document.createElement('div'); d.id = 'mq-bandeau'; document.body.appendChild(d); }
    d.style.cssText = 'position:fixed;left:0;right:0;bottom:0;z-index:99999;background:#2b2b2b;color:#fff;font:600 15px/1.4 system-ui,sans-serif;padding:10px 22px';
    d.innerHTML = '<span style="color:#f2c4a3">' + t + '</span>' + (s ? ' <span style="font-weight:400;color:#ddd">· ' + s + '</span>' : '');
  }, [t, s || '']);

  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=offres', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('tr[data-ofsel="416"]', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.click('tr[data-ofsel="416"]'); await p.waitForTimeout(1500);
  await p.evaluate(() => window.scrollTo(0, 0));

  // ---------------------------------------------------------------- AVANT
  await bandeau('AVANT · Vendre › Offres', 'une offre se fait et s’envoie à la main ; personne ne relance, la réponse du client arrive dans la boîte mail');
  await photo('avant-1-offres');
  await p.evaluate(() => { const d = document.querySelector('#of-detail'); if (d) { window.scrollTo(0, d.getBoundingClientRect().top + window.scrollY - 70); } });
  await bandeau('AVANT · une offre ouverte', '« Envoyer par e-mail » ; ni SMS, ni relance, ni réponse préparée');
  await photo('avant-2-detail');
  await p.evaluate(() => window.scrollTo(0, 0));

  // ---------------------------------------------------------------- APRÈS : le style de la maquette
  await p.addStyleTag({ content: `
    .mq-ag { display: grid; grid-template-columns: 64px minmax(0, 1fr) auto auto; gap: 18px; align-items: center; margin: 0 0 16px; padding: 10px 16px; border: 1px solid var(--line); border-radius: 12px; background: #fff; }
    .mq-ag img { width: 64px; height: 56px; object-fit: contain; }
    .mq-eb { display: block; font-size: 10.5px; letter-spacing: 0.12em; text-transform: uppercase; color: var(--muted); }
    .mq-ag-n { font-size: 14px; color: var(--ink); }
    .mq-ag-n small { display: block; margin-top: 2px; font-size: 12px; color: var(--muted-2); }
    .mq-chif { border-collapse: collapse; font-size: 12px; }
    .mq-chif th { padding: 0 14px 2px; font-weight: 400; font-size: 10px; letter-spacing: 0.06em; text-transform: uppercase; color: var(--muted); text-align: right; white-space: nowrap; }
    .mq-chif td { padding: 0 14px; font-size: 20px; text-align: right; font-variant-numeric: tabular-nums; color: var(--ink); }
    .mq-chif td small { font-size: 12px; color: var(--muted-2); }
    .mq-mode { display: flex; flex-direction: column; align-items: flex-end; gap: 4px; font-size: 12px; color: var(--muted-2); }
    .mq-mode select { height: 30px; border: 1px solid var(--line); border-radius: 8px; background: #fff; font: inherit; font-size: 12.5px; color: var(--ink); padding: 0 8px; }
    .mq-ac { color: var(--accent) !important; } .mq-ok { color: var(--green) !important; } .mq-gr { color: var(--muted-2) !important; }
    .mq-suivi { margin: 12px 16px 0; }
    .mq-suivi-h { display: flex; align-items: center; gap: 8px; margin-bottom: 6px; }
    .mq-suivi-h img { width: 34px; height: 30px; object-fit: contain; }
    .mq-fil { width: 100%; border-collapse: collapse; font-size: 12px; }
    .mq-fil td { padding: 5px 6px; border-top: 1px solid var(--row-line); vertical-align: top; color: var(--ink); }
    .mq-fil td:first-child { white-space: nowrap; color: var(--muted-2); width: 78px; } .mq-fil td:nth-child(2) { white-space: nowrap; color: var(--muted-2); width: 74px; }
    .mq-rep { margin-top: 10px; padding: 12px 14px; border: 1px solid var(--line); border-radius: 10px; background: var(--table-head); }
    .mq-rep h3 { margin: 0 0 6px; font-size: 13.5px; font-weight: 400; color: var(--ink); }
    .mq-rep pre { margin: 0 0 10px; padding: 10px 12px; border: 1px solid var(--line); border-radius: 8px; background: #fff; font: 12.5px/1.5 inherit; font-family: inherit; white-space: pre-wrap; color: var(--ink); }
    .mq-rep .of-actions { justify-content: flex-start; flex-wrap: wrap; margin-top: 0; }
    .mq-rep p { margin: 8px 0 0; font-size: 11.5px; color: var(--muted-2); }
    .mq-reg { width: 780px !important; max-width: 92vw !important; }
    .mq-regt td:first-child, .mq-regt td:nth-child(3), .mq-regt td:last-child { white-space: nowrap; }
    .mq-reg h3 { margin: 0 0 4px; font-size: 17px; font-weight: 400; }
    .mq-modes { display: flex; gap: 18px; margin: 10px 0 14px; font-size: 13px; }
    .mq-modes label { display: flex; gap: 6px; align-items: center; }
    .mq-regt { width: 100%; border-collapse: collapse; font-size: 12.5px; }
    .mq-regt th { padding: 7px 10px; text-align: left; font-weight: 400; font-size: 10.5px; letter-spacing: 0.06em; text-transform: uppercase; color: var(--muted); background: var(--table-head); border-bottom: 1px solid var(--line); }
    .mq-regt td { padding: 8px 10px; border-top: 1px solid var(--row-line); vertical-align: top; }
    .mq-regt tbody tr:first-child td { border-top: 0; }
    .mq-pied { margin: 12px 0 0; font-size: 11.5px; line-height: 1.5; color: var(--muted-2); }
  ` });

  // ---------------------------------------------------------------- APRÈS 1 : la page
  await p.evaluate(portrait => {
    // la bande du poste, sous le résumé
    const res = document.querySelector('.of-res');
    const ag = document.createElement('section'); ag.className = 'mq-ag'; ag.setAttribute('aria-label', 'Spécialiste vente');
    ag.innerHTML = `<img src="${portrait}" alt="">
      <div class="mq-ag-n"><span class="mq-eb">Troop · Spécialiste vente</span>Il envoie, relance et prépare vos réponses<small>e-mail du magasin et SMS</small></div>
      <table class="mq-chif"><thead><tr><th>À valider</th><th>Relances prévues</th><th>À appeler</th><th>Converties · 30 j</th></tr></thead>
        <tbody><tr><td class="mq-ac">2</td><td>2</td><td class="mq-ac">1</td><td>1 <small>sur 3</small></td></tr></tbody></table>
      <div class="mq-mode"><select aria-label="Mode"><option>Éteint</option><option selected>Prépare, vous validez</option><option>Relance seul</option></select><button type="button" class="of-lien">Réglages</button></div>`;
    res.after(ag);
    // la colonne « Suivi » de la liste
    const SUIVI = {
      416: ['mq-ok', 'accepte · réponse prête', 'e-mail reçu à 08:12'],
      415: ['mq-ac', 'à envoyer', 'e-mail et SMS prêts'],
      414: ['mq-gr', 'relance lun. 07/12', 'envoyée le 03/12'],
      412: ['mq-gr', 'relance mar. 08/12', 'relancée le 04/12'],
      411: ['mq-ac', 'à appeler', '2 relances sans réponse'],
    };
    const th = document.querySelector('#of-liste thead tr'); const thEv = th.querySelector('.c-ev');
    const nt = document.createElement('th'); nt.textContent = 'Suivi'; thEv.after(nt);
    document.querySelectorAll('#of-liste tbody tr[data-ofsel]').forEach(tr => {
      const s = SUIVI[tr.dataset.ofsel] || ['mq-gr', '—', ''];
      const td = document.createElement('td'); td.innerHTML = `<span class="${s[0]}">${s[1]}</span><small>${s[2]}</small>`;
      tr.querySelector('.c-ev').after(td);
    });
  }, PORTRAIT);
  await bandeau('APRÈS · Vendre › Offres', 'le Spécialiste vente de Troop (son portrait, son humeur) ; la colonne Suivi dit, en couleur de texte, ce qu’il a fait et ce qui vient');
  await photo('apres-1-offres');

  // ---------------------------------------------------------------- APRÈS 2 : l'offre ouverte
  await p.evaluate(portrait => {
    const g = document.querySelector('#of-detail .of-gestes');
    const s = document.createElement('section'); s.className = 'mq-suivi';
    s.innerHTML = `<div class="mq-suivi-h"><img src="${portrait}" alt=""><span class="mq-eb">Suivi du Spécialiste vente</span></div>
      <table class="mq-fil"><tbody>
        <tr><td>03/12 09:41</td><td>e-mail</td><td>offre envoyée avec le PDF</td></tr>
        <tr><td>03/12 09:41</td><td>SMS</td><td>« Votre offre est dans votre boîte mail. »</td></tr>
        <tr><td class="mq-ok">04/12 08:12</td><td class="mq-ok">réponse</td><td>« C’est bon pour nous. Faut-il payer un acompte ? »</td></tr>
      </tbody></table>
      <div class="mq-rep"><h3>Réponse prête · e-mail</h3>
<pre>Bonjour Monsieur Delvaux,

Merci pour votre accord. Oui : un acompte de 30 % (47,28 €) est demandé à la commande, le solde à la livraison.
Nous livrons le jeudi 10/12 à 12:00, chaussée de Charleroi 112.

Bonne journée,
L’Atelier By Gosselies</pre>
        <div class="of-actions"><button type="button" class="db-btn prim">Envoyer et convertir en commande</button><button type="button" class="db-btn">Envoyer seulement</button><button type="button" class="db-btn">Modifier</button></div>
        <p>Il ne convertit jamais seul : le jour et l’heure sont remplis, vous confirmez.</p></div>`;
    g.after(s);
    const d = document.querySelector('#of-detail'); window.scrollTo(0, d.getBoundingClientRect().top + window.scrollY - 70);
  }, PORTRAIT);
  await bandeau('APRÈS · une offre ouverte', 'ce qu’il a envoyé, la réponse du client, la réponse qu’il a préparée : vous l’envoyez, et vous convertissez');
  await photo('apres-2-detail');
  await p.evaluate(() => window.scrollTo(0, 0));

  // ---------------------------------------------------------------- APRÈS 3 : les réglages
  await p.evaluate(portrait => {
    const w = document.createElement('div'); w.className = 'confirm';
    w.innerHTML = `<div class="confirm__box card mq-reg" role="dialog">
      <div class="mq-suivi-h"><img src="${portrait}" alt="" style="width:46px;height:40px"><div><span class="mq-eb">Troop · Spécialiste vente</span><h3>Ce qu’il fait dans vos offres</h3></div></div>
      <div class="mq-modes"><label><input type="radio" name="mq"> Éteint</label><label><input type="radio" name="mq" checked> Prépare, vous validez</label><label><input type="radio" name="mq"> Relance seul</label></div>
      <table class="mq-regt"><thead><tr><th>Quand</th><th>Ce qu’il fait</th><th>Par</th><th>Seul ?</th></tr></thead><tbody>
        <tr><td>L’offre est créée</td><td>l’envoie avec son PDF</td><td>e-mail + SMS</td><td class="mq-ac">vous validez</td></tr>
        <tr><td>3 jours sans réponse</td><td>première relance</td><td>SMS</td><td class="mq-ok">oui*</td></tr>
        <tr><td>7 jours sans réponse</td><td>seconde relance</td><td>e-mail</td><td class="mq-ok">oui*</td></tr>
        <tr><td>Le client répond</td><td>prépare votre réponse ; s’il accepte, la conversion</td><td>e-mail ou SMS</td><td class="mq-ac">vous validez</td></tr>
        <tr><td>2 relances sans réponse</td><td>vous demande d’appeler le client</td><td>—</td><td class="mq-gr">—</td></tr>
      </tbody></table>
      <p class="mq-pied">* en mode « Relance seul ». Jamais seul : un prix, une remise, un produit, une conversion. Envois de 9 h à 19 h, pas le dimanche, plus rien à 2 jours de
      l’événement ; il s’arrête dès que le client répond. Les e-mails partent de la boîte du magasin, les SMS au nom du magasin.</p>
      <div class="confirm__actions"><button class="btn btn--ghost">Annuler</button><button class="btn btn--primary">Enregistrer</button></div></div>`;
    document.body.appendChild(w);
  }, PORTRAIT);
  await bandeau('APRÈS · « Réglages » du Spécialiste vente', 'un mode (éteint par défaut, ici « Prépare, vous validez »), cinq moments, les garde-fous');
  await photo('apres-3-reglages');

  console.log(err.length ? 'erreurs : ' + err.join(' | ') : 'aucune erreur de page');
  await b.close();
})();
