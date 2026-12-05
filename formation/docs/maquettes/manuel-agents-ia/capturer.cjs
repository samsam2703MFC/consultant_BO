// Captures des maquettes du manuel « L'équipe IA » : node capturer.cjs (depuis ce dossier). Rien n'est lu au serveur.
const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1280, height: 1000 }, deviceScaleFactor: 2 });
  await p.goto('file://' + path.join(__dirname, 'maquette.html'));
  await p.evaluate(() => document.fonts.ready);
  // une page A5 qui déborde est une maquette fausse : on le dit
  const deb = await p.evaluate(() => [...document.querySelectorAll('.pg-corps')].map((c, i) => {
    const maj = c.querySelector('.ia-maj'); let bas = 0;
    [...c.children].forEach(e => { if (e !== maj) bas = Math.max(bas, e.getBoundingClientRect().bottom); });
    const lim = (maj ? maj.getBoundingClientRect().top : c.getBoundingClientRect().bottom);
    return { page: i + 1, reste: Math.round(lim - bas) };
  }));
  console.log(JSON.stringify(deb));
  for (const [id, nom] of [['p1', '1-couverture-sommaire'], ['p2', '2-page-generale'], ['p3', '3-pages-agents']]) {
    await p.locator('#' + id).screenshot({ path: path.join(__dirname, nom + '.png') });
  }
  await b.close();
})();
