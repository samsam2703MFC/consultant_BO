const { chromium, devices } = require('playwright');
const BLOC = `
<div class="pdm-optrow mq-bloc">
  <div class="pdm-optrow__head"><span class="pdm-opt__label">Allergies</span><span class="mq-fac">facultatif</span></div>
  <div class="mq-grid">
    ${['Gluten','Crustacés','Œufs','Poisson','Arachides','Soja','Lait','Fruits à coque','Céleri','Moutarde','Sésame','Sulfites','Lupin','Mollusques']
      .map(n => `<label class="mq-cb${['Lait','Fruits à coque'].includes(n)?' on':''}"><input type="checkbox" ${['Lait','Fruits à coque'].includes(n)?'checked':''}><span>${n}</span></label>`).join('')}
  </div>
  <div class="pdm-optrow__head mq-h2"><span class="pdm-opt__label">Remarque</span><span class="mq-fac">facultatif</span></div>
  <textarea class="mq-txt" rows="2" maxlength="200">Sans amandes sur le dessus, svp.</textarea>
</div>`;
const CSS = `
.mq-bloc{margin-top:18px}
.mq-fac{font-size:12px;color:#8a7f77;letter-spacing:.02em}
.mq-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:8px;margin-top:8px}
.mq-cb{display:flex;align-items:center;gap:8px;padding:7px 10px;border:1px solid #e6dfd8;border-radius:10px;background:#faf7f3;font-size:13px;cursor:pointer}
.mq-cb input{accent-color:#8b1c2c;width:16px;height:16px;margin:0}
.mq-cb.on{border-color:#8b1c2c;background:#fff}
.mq-h2{margin-top:16px}
.mq-txt{width:100%;box-sizing:border-box;margin-top:8px;padding:10px 12px;border:1px solid #e6dfd8;border-radius:10px;font:inherit;font-size:14px;resize:vertical;background:#fff}
`;
async function shot(ctxOpts, out, scroll) {
  const b = await chromium.launch();
  const ctx = await b.newContext(ctxOpts);
  const p = await ctx.newPage();
  await p.goto('https://webshop.atelierby.be/?shop=4', { waitUntil: 'networkidle', timeout: 90000 });
  await p.waitForTimeout(3000);
  const ok = p.getByRole('button', { name: 'Compris' }); if (await ok.count()) await ok.first().click();
  await p.getByText('Tartes', { exact: true }).first().dispatchEvent('click');
  await p.waitForTimeout(2500);
  const c=p.getByText('Pommes Amandes', { exact: true }).first(); await c.scrollIntoViewIfNeeded(); await c.dispatchEvent('click');
  await p.waitForTimeout(3000);
  if (out.startsWith('apres')) {
    await p.addStyleTag({ content: CSS });
    await p.evaluate((bloc) => {
      const row = document.querySelector('.pdm-optrow');
      row.insertAdjacentHTML('afterend', bloc);
      const d = document.querySelector('.pdm-desc');
      if (d) d.textContent = 'Tarte aux pommes et aux amandes, sur une pâte levée. Une tarte de 28 cm, pour 8 à 10 personnes.';
    }, BLOC);
  }
  if (scroll) await p.evaluate(() => { const s = document.querySelector('.mq-bloc') || document.querySelector('.pdm-optrow'); s.scrollIntoView({block:'center'}); });
  const later = p.getByText('Peut-être plus tard'); if (await later.count()) { await later.first().dispatchEvent('click'); await p.waitForTimeout(800); }
  await p.waitForTimeout(500);
  await p.screenshot({ path: out });
  await b.close();
}
(async () => {
  await shot({ ...devices['iPhone 14'] }, 'avant-fiche-telephone.png', true);
  await shot({ ...devices['iPhone 14'] }, 'apres-fiche-telephone.png', true);
})().catch(e => { console.error(e); process.exit(1); });
