const { chromium } = require('playwright');
// Change le texte du plus petit élément qui le contient exactement.
const leaf = (p, from, to) => p.evaluate(([from, to]) => {
  const all = [...document.querySelectorAll('body *')].filter(e => e.childElementCount === 0 && e.textContent.trim() === from);
  all.forEach(e => { e.textContent = to; });
  return all.length;
}, [from, to]);
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2 });
  await p.goto('http://127.0.0.1:5173/', { waitUntil: 'networkidle' });
  await p.getByText('Médiathèque', { exact: true }).first().click();
  await p.waitForTimeout(3000);
  // 1 · La liste : les catégories de TF Buddy s'y ajoutent (Cougnou), la ligne de pied dit où sont les fichiers.
  console.log('cougnou', await p.evaluate(() => {
    const row = [...document.querySelectorAll('button, li, a')].find(e => e.textContent.trim().startsWith('Boissons'));
    if (!row) return 0;
    const c = row.cloneNode(true);
    const walk = n => { for (const k of n.childNodes) { if (k.nodeType === 3 && k.textContent.trim() === 'Boissons') k.textContent = 'Cougnou'; else walk(k); } };
    walk(c);
    const n = document.createElement('span'); n.textContent = '1';
    if (![...c.querySelectorAll('*')].some(e => /^\d+$/.test(e.textContent.trim()))) { n.style.cssText = 'margin-left:auto;font-size:13px;color:#6d665c'; c.style.display = 'flex'; c.appendChild(n); }
    row.parentNode.insertBefore(c, row.nextSibling);
    return 1;
  }));
  console.log('pied', await p.evaluate(() => {
    const e = [...document.querySelectorAll('body *')].find(x => x.textContent.length < 160 && x.textContent.includes('glissez des photos ou des vidéos'));
    if (!e) return 0;
    e.textContent = '18 fichiers, rangés dans la médiathèque de TF Buddy · glissez des photos ou des vidéos n’importe où sur cet écran pour les déposer.';
    return 1;
  }));
  await p.screenshot({ path: 'apres-1-mediatheque.png' });
  // 2 · La fiche : les saisons de TF Buddy (les fêtes sans code deviennent des étiquettes libres).
  await p.getByText('Croissant', { exact: true }).first().click();
  await p.waitForTimeout(2000);
  await p.evaluate(() => window.scrollTo(0, 0));
  console.log('saisons', await p.evaluate(() => {
    let n = 0;
    for (const t of ['Épiphanie', 'Saint-Valentin', 'Fête des mères', 'Saint-Nicolas']) {
      const e = [...document.querySelectorAll('.tagsheet button, .tagsheet span, .tagsheet label')].find(x => x.textContent.trim() === t);
      if (e) { (e.closest('button') || e).remove(); n++; }
    }
    const nom = [...document.querySelectorAll('input')].find(i => i.value === 'Croissant');
    if (nom) { const h = document.createElement('div'); h.textContent = 'Rangée dans la médiathèque de TF Buddy'; h.style.cssText = 'font-size:13px;color:#6d665c;margin-top:6px'; nom.parentNode.insertBefore(h, nom.nextSibling); n++; }
    return n;
  }));
  await p.screenshot({ path: 'apres-2-fiche.png' });
  // 3 · Le sélecteur des campagnes : le même ; la ligne dit d'où viennent les images.
  await p.getByText('Nouvelle campagne').first().click();
  await p.waitForTimeout(2500);
  await p.getByText('Choisir dans la médiathèque').first().click();
  await p.waitForTimeout(3000);
  console.log('selecteur', await leaf(p, '18 images dans la médiathèque', '18 images dans la médiathèque de TF Buddy'));
  await p.screenshot({ path: 'apres-3-selecteur.png' });
  await b.close();
})();
