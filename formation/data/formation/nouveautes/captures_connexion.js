// Captures du thème 30 (« Se connecter au dashboard du magasin »), en lecture seule, sur l'écran EN LIGNE.
// La page /connexion/ renvoie vers https (coupé sur le serveur) : pour la capture seule, la ligne du renvoi est retirée
// du script servi (rien d'autre ne change ; aucun identifiant n'est saisi, aucun envoi).
// node captures_connexion.js <base, ex. http://185.180.206.46/consulant_bo/> <dossier des photos>
const { chromium } = require('playwright');
const BASE = process.argv[2] || 'http://185.180.206.46/consulant_bo/';
const OUT = process.argv[3] || __dirname + '/photos';
(async () => {
  const b = await chromium.launch({ args: ['--no-proxy-server', '--lang=fr-BE'] });
  const ctx = await b.newContext({ viewport: { width: 1200, height: 900 }, deviceScaleFactor: 4 / 3, locale: 'fr-BE' });
  await ctx.route('**/connexion/connexion.js', async r => {
    const res = await r.fetch(); let t = await res.text();
    t = t.replace("location.replace('https://' + location.host + location.pathname + location.search);\n    return;", '');
    r.fulfill({ response: res, body: t });
  });
  await ctx.addInitScript(() => { try { localStorage.setItem('acces.volet', 'magasin'); } catch (e) { /* rien */ } });
  const p = await ctx.newPage();
  await p.goto(new URL('connexion/', BASE).href, { waitUntil: 'networkidle', timeout: 60000 });
  await p.waitForTimeout(1500);
  const champ = await p.$('#cx-pin');
  console.log('volet Magasin :', !!champ, '|', (await p.innerText('body')).replace(/\s+/g, ' ').slice(0, 400));
  // Le bloc entouré : la carte de connexion.
  await p.evaluate(() => {
    const f = document.querySelector('form[data-form="magasin"]');
    let c = f; while (c && c.parentElement && c.parentElement !== document.body && c.getBoundingClientRect().width < 380) { c = c.parentElement; }
    if (c) { c.style.outline = '4px solid #e0007a'; c.style.outlineOffset = '10px'; c.style.borderRadius = '6px'; }
  });
  await p.screenshot({ path: OUT + '/art-connexion-magasin-volet.jpg', type: 'jpeg', quality: 88 });
  await b.close();
})();
