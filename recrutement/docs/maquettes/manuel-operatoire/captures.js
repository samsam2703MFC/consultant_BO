const { chromium } = require('playwright');
const path = require('path');
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 2780, height: 1200 }, deviceScaleFactor: Number(process.env.DSF || 1) });
  for (const l of ['A', 'B', 'C']) {
    await p.goto('file://' + path.join(__dirname, 'a', l + '.html'));
    await p.evaluate(() => document.fonts.ready);
    await p.waitForTimeout(300);
    const h = await p.evaluate(() => document.querySelector('.planche').getBoundingClientRect().height);
    await p.setViewportSize({ width: 2780, height: Math.ceil(h) });
    await p.screenshot({ path: path.join(__dirname, (process.env.DSF === '2' ? '' : 'v-') + 'maquette-' + l + '.png'), fullPage: true });
    // débordements dans l'écran du CRM et de la tablette
    const deb = await p.evaluate(() => {
      const r = [];
      for (const c of document.querySelectorAll('.fen-corps, .ecran')) {
        const box = c.getBoundingClientRect();
        for (const e of c.querySelectorAll('*')) {
          const q = e.getBoundingClientRect();
          if (q.width && (q.right > box.right + 1 || q.bottom > box.bottom + 1)) r.push((e.className || e.tagName) + ' ' + Math.round(q.right - box.right) + '/' + Math.round(q.bottom - box.bottom) + ' ' + (e.textContent || '').trim().slice(0, 40));
        }
      }
      return r.slice(0, 12);
    });
    console.log(l, Math.ceil(h), deb.length ? deb : 'ok');
  }
  await b.close();
})();
