/* Lot 4 de la reprise de l'audit B (le confort ; Clients, Bureaux, Offres, Analyse B2B ; 04/12/2026) : les captures avant /
 * après, au banc (le vrai écran, le vrai module serveur, TF Buddy simulé, données fictives), compte du magasin connecté.
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8521 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/reprise-clients/capturer-lot4.cjs avant|apres [port]
 * « avant » se prend sur le code de départ (0195dc5f), « apres » sur le code du lot 4 ; un geste qui n'existe pas avant
 * est sauté (la capture montre l'écran tel qu'il est). */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const QUAND = process.argv[2] === 'apres' ? 'apres' : 'avant', PORT = +(process.argv[3] || 8521), BASE = 'http://127.0.0.1:' + PORT;
const APRES = QUAND === 'apres';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_shop: 3, sub: 57, id_owner: 57 }) + '.banc-magasin';
(async () => {
  await fetch(BASE + '/banc/clients-raz'); await fetch(BASE + '/banc/offres-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const err = [];
  const page = async (url) => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
    await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
    const p = await ctx.newPage();
    p.on('pageerror', e => err.push(url + ' : ' + e.message));
    p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) { err.push(url + ' : ' + m.text()); } });
    p.on('dialog', d => d.accept());
    await p.goto(BASE + url, { waitUntil: 'networkidle' }); await p.evaluate(() => document.fonts.ready);
    return p;
  };
  const photo = async (p, nom, plein) => { await p.waitForTimeout(400); await p.screenshot({ path: path.join(__dirname, 'lot4-' + QUAND + '-' + nom + '.png'), fullPage: !!plein }); console.log('✓', 'lot4-' + QUAND + '-' + nom); };
  const existe = async (p, s) => (await p.$(s)) !== null;

  // 1. La liste des entreprises : la barre (recherche, score, CA, commandes), le tri. Après : trié par CA, la recherche
  //    par téléphone (« 71 24 ») et « réinitialiser ».
  let p = await page('/banc/?onglet=b2b'); await p.waitForSelector('tr.pcl-ligne'); await p.waitForTimeout(500);
  await photo(p, 'b2b-liste');
  if (APRES) {
    await p.click('[data-act="e-tri"][data-v="ca12"]'); await p.waitForTimeout(200);
    await p.fill('#pcl-eq', '71 24'); await p.waitForTimeout(300);
    await photo(p, 'b2b-liste-recherche');
  }
  await p.close();
  // 2. La fiche d'une entreprise (Hainaut Assurances, 800) : la note du profil, le classement, les dernières commandes ;
  //    après : une commande ouverte sur la fiche (ses produits), le ticket mène à Caisse › Tickets.
  p = await page('/banc/?onglet=b2b');
  await p.click('tr.pcl-ligne[data-id="800"]'); await p.waitForSelector('.pcl-kpis'); await p.waitForTimeout(800);
  await photo(p, 'b2b-fiche', true);
  if (APRES && await existe(p, '[data-act="e-cmd"]')) {
    await p.click('[data-act="e-cmd"] >> nth=1 >> td >> nth=0'); await p.waitForSelector('.pcl-cmd-det'); await p.waitForTimeout(500);
    await p.evaluate(() => { const x = document.querySelector('.pcl-cmd-det'); if (x) { x.scrollIntoView({ block: 'center' }); } });
    await photo(p, 'b2b-commande');
  }
  // 3. Le profil commercial : après, le classement de TF Buddy (type, secteur, centres d'intérêt, départements).
  await p.evaluate(() => window.scrollTo(0, 0));
  await p.click('[data-act="e-profil"]'); await p.waitForSelector('.pcl-fen'); await p.waitForTimeout(600);
  await photo(p, 'b2b-profil');
  await p.click('.pcl-fen [data-act="fermer"]');
  // 4. « Données de base » : après, « Reprendre de VIES » remplit la société et l'adresse.
  await p.click('[data-act="e-base"] >> nth=0'); await p.waitForSelector('.pcl-fen');
  if (APRES && await existe(p, '[data-act="e-vies"]')) { await p.click('[data-act="e-vies"]'); await p.waitForSelector('.pcl-fen .pcl-ok'); await p.waitForTimeout(300); }
  await photo(p, 'b2b-donnees-base');
  await p.close();
  // 5. L'analyse B2B : après, la courbe de tendance, l'année du graphique à part, le seuil des tickets B2B.
  p = await page('/banc/?onglet=an'); await p.waitForSelector('.pcl-res'); await p.waitForTimeout(500);
  await photo(p, 'analyse', true);
  if (APRES && await existe(p, '[data-act="a-an"]')) {
    await p.click('[data-act="a-an"][data-v="' + (new Date().getFullYear() - 1) + '"]'); await p.waitForTimeout(1500);
    await photo(p, 'analyse-annee', true);
  }
  await p.close();
  // 6. Vendre › Offres : le PDF de l'offre ; après, en italien et en polonais aussi.
  p = await page('/banc/offres.html'); await p.waitForSelector('[data-ofgeste="modifier"]', { timeout: 20000 });
  await p.click('[data-ofsel="412"]').catch(() => null); await p.waitForTimeout(400);
  await photo(p, 'offre-pdf');
  await p.close();
  // 7. La fiche d'un bureau (Livraison › Bureaux) : après, la fidélité de la société dans Réglages.
  p = await page('/banc/bureaux.html?bureau=40'); await p.waitForSelector('.pcl-tir'); await p.waitForTimeout(1200);
  await p.evaluate(() => { const c = document.querySelector('.pcl-tir-corps'), x = document.querySelector('#pcl-sec-reglages'); if (c && x) { c.scrollTop = x.offsetTop - c.offsetTop - 8; } });
  await p.waitForTimeout(700); await photo(p, 'bureau-reglages');
  await p.close();
  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
