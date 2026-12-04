/* Reprise de l'audit B (Clients, Bureaux, Offres, Analyse B2B ; 04/12/2026) : les captures avant / après, au banc (le vrai
 * écran, le vrai module serveur, TF Buddy simulé, données fictives), avec le compte du magasin connecté.
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8321 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/reprise-clients/capturer.cjs avant|apres [port]
 * « avant » se prend sur le code de départ (8e1d31cc), « apres » sur le code de la reprise ; un écran qui n'existait pas
 * avant n'a que sa capture « apres ». */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const QUAND = process.argv[2] === 'apres' ? 'apres' : 'avant', PORT = +(process.argv[3] || 8321), BASE = 'http://127.0.0.1:' + PORT;
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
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
  const photo = async (p, nom, plein) => { await p.waitForTimeout(400); await p.screenshot({ path: path.join(__dirname, QUAND + '-' + nom + '.png'), fullPage: !!plein }); console.log('✓', QUAND + '-' + nom); };
  const existe = async (p, s) => (await p.$(s)) !== null;

  // 1. La fiche d'une entreprise (Hainaut Assurances, 800) : coordonnées, Peppol, conditions, dernières commandes.
  let p = await page('/banc/?onglet=b2b');
  await p.click('tr.pcl-ligne[data-id="800"]'); await p.waitForSelector('.pcl-kpis'); await p.waitForTimeout(600);
  await photo(p, 'b2b-fiche', true);
  // 2. « Données de base » : les conditions (différé, délai, remise) et l'identifiant Peppol.
  await p.click('[data-act="e-base"]'); await p.waitForSelector('.pcl-fen');
  await photo(p, 'b2b-donnees-base');
  if (QUAND === 'apres') {
    await p.fill('#pcl-c-m-peppol_identifier', '0208:12345'); await p.click('[data-act="e-base-ok"]'); await p.waitForTimeout(500);
    await photo(p, 'b2b-peppol-refuse');
  }
  await p.close();
  // 3. Une entreprise incomplète (Garage Dumont, 808 : ni rue ni numéro ni e-mail) : « à compléter ».
  p = await page('/banc/?onglet=b2b');
  await p.click('tr.pcl-ligne[data-id="808"]'); await p.waitForSelector('.pcl-kpis'); await p.waitForTimeout(600);
  await photo(p, 'b2b-incomplete');
  // 4. Le profil commercial : le crédit sans limite.
  await p.click('[data-act="e-profil"]'); await p.waitForSelector('.pcl-fen');
  if (QUAND === 'apres') { await p.check('#pcl-c-m-creditActif'); await p.fill('#pcl-c-m-creditLimite', ''); await p.click('[data-act="e-profil-ok"]'); await p.waitForTimeout(500); }
  await photo(p, 'b2b-profil');
  await p.close();
  // 5. Un particulier : « Modifier » (la remise), « Passer en entreprise » (Peppol, téléphone, e-mail, note).
  p = await page('/banc/?onglet=b2c');
  await p.fill('#pcl-pq', 'bertrand'); await p.waitForTimeout(800); await p.click('tr.pcl-ligne >> nth=0'); await p.waitForSelector('.pcl-ft');
  await p.click('[data-act="p-modifier"]'); await p.waitForSelector('.pcl-fen');
  await photo(p, 'particulier-modifier');
  await p.click('[data-act="fermer"]');
  await p.click('[data-act="p-entreprise"]'); await p.waitForSelector('.pcl-fen');
  await photo(p, 'particulier-entreprise');
  await p.close();
  // 6. L'analyse B2B : les factures (leur montant), le reste du chiffre.
  p = await page('/banc/?onglet=an'); await p.waitForSelector('.pcl-res'); await p.waitForTimeout(400);
  await photo(p, 'analyse', true);
  await p.close();
  // 7. La fiche d'un bureau (Livraison › Bureaux) : en haut, puis catalogue et offres, personnes, documents.
  p = await page('/banc/bureaux.html?bureau=40'); await p.waitForSelector('.pcl-tir'); await p.waitForTimeout(1200);
  await photo(p, 'bureau-haut');
  for (const [sec, nom] of [['catalogue', 'bureau-catalogue-offres'], ['personnes', 'bureau-personnes'], ['documents', 'bureau-documents']]) {
    await p.evaluate(s => { const c = document.querySelector('.pcl-tir-corps'), x = document.querySelector('#pcl-sec-' + s); if (c && x) { c.scrollTop = x.offsetTop - c.offsetTop - 8; } }, sec);
    await p.waitForTimeout(900); await photo(p, nom);
  }
  if (QUAND === 'apres') {
    const fen = async (sel, nom, avant) => { if (!(await existe(p, sel))) { console.log('  (pas de ' + sel + ')'); return; } await p.click(sel + ' >> nth=0'); await p.waitForSelector('.pcl-fen'); await p.waitForTimeout(700); if (avant) { await avant(); } await photo(p, nom); if (await existe(p, '.pcl-fen [data-act="fermer"]')) { await p.click('.pcl-fen [data-act="fermer"]'); } };
    await fen('[data-act="b-modifier"]', 'bureau-modifier');
    await fen('[data-act="b-reglages"]', 'bureau-reglages');
    await fen('[data-act="b-catalogue"]', 'bureau-catalogue-produits', async () => { await p.click('.pcl-fen [data-act="bc-mode"][data-v="custom"]'); await p.waitForTimeout(300); });
    await fen('[data-act="b-offre"][data-id="1"]', 'bureau-offre');
    await fen('[data-act="b-site-mod"]', 'bureau-site-modifier');
    await fen('[data-act="b-res"][data-res="contacts"]', 'bureau-contact-ajouter');
    await fen('[data-act="b-cartes"]', 'bureau-cartes', async () => { await p.click('[data-act="bk-plus"]'); await p.waitForTimeout(200); });
    await fen('[data-act="b-brochure"]', 'bureau-brochure');
    await fen('[data-act="b-supprimer"]', 'bureau-supprimer');
    // Une écriture au banc : le catalogue choisi (deux produits), puis la fiche relue.
    await p.click('[data-act="b-catalogue"]'); await p.waitForSelector('.pcl-fen'); await p.click('.pcl-fen [data-act="bc-mode"][data-v="custom"]'); await p.waitForTimeout(300);
    await p.check('[data-bc-p] >> nth=0'); await p.check('[data-bc-p] >> nth=1'); await p.click('[data-act="b-catalogue-ok"]'); await p.waitForTimeout(1500);
    await p.evaluate(() => { const c = document.querySelector('.pcl-tir-corps'), x = document.querySelector('#pcl-sec-catalogue'); if (c && x) { c.scrollTop = x.offsetTop - c.offsetTop - 8; } }); await p.waitForTimeout(600);
    await photo(p, 'bureau-catalogue-enregistre');
  }
  await p.close();
  // 8. Vendre › Offres : modifier une offre (la remise par ligne, l'heure de l'événement).
  p = await page('/banc/offres.html'); await p.waitForSelector('[data-ofgeste="modifier"]', { timeout: 20000 });
  await p.click('[data-ofsel="412"]').catch(() => null); await p.waitForTimeout(300);
  await p.click('[data-ofgeste="modifier"]'); await p.waitForSelector('.of-lignes'); await p.waitForTimeout(500);
  await photo(p, 'offre-modifier', true);
  await p.close();
  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
