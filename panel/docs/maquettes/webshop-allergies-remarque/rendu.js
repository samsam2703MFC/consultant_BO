const { chromium, devices } = require('playwright');
const ALL = ['Gluten','Crustacés','Œufs','Poisson','Arachides','Soja','Lait','Fruits à coque','Céleri','Moutarde','Sésame','Sulfites','Lupin','Mollusques'];
const ON = ['Fruits à coque'];
const BLOC = `
<label class="pdm-pregnancy"><input type="checkbox" checked><span><strong>Pour une femme enceinte</strong><small>Nous préparons le plateau avec des fromages au lait pasteurisé, sans charcuterie crue.</small></span></label>
<div class="pdm-optrow mq-bloc">
  <div class="pdm-optrow__head"><span class="pdm-opt__label">Allergies</span><span class="mq-fac">facultatif</span></div>
  <div class="mq-grid">${ALL.map(n => `<label class="mq-cb${ON.includes(n)?' on':''}"><input type="checkbox" ${ON.includes(n)?'checked':''}><span>${n}</span></label>`).join('')}</div>
  <div class="pdm-optrow__head mq-h2"><span class="pdm-opt__label">Remarque</span><span class="mq-fac">facultatif</span></div>
  <textarea class="mq-txt" rows="2">Pour 6 personnes, sans noix sur le plateau.</textarea>
</div>
<div class="pdm-optrow mq-lies">
  <div class="pdm-optrow__head"><span class="pdm-opt__label">Avec ce plateau</span></div>
  <div class="mq-li"><img src="https://pub-fc35ffe3a6ef44d0a562b4776c00e211.r2.dev/webshop/products/1300003/5e7b63aa6e4f4a6b451d58d53e7516e1.webp" alt=""><span class="mq-li__n">Baguette Tradition</span><span class="mq-li__p">2,50 €</span><button type="button" class="mq-li__add">+</button></div><div class="mq-li"><img src="https://pub-fc35ffe3a6ef44d0a562b4776c00e211.r2.dev/webshop/products/1210011/c9d9a85603de21838e9b0e89623293c8.webp" alt=""><span class="mq-li__n">Pain Tradition - Noix et Raisins</span><span class="mq-li__p">3,60 €</span><button type="button" class="mq-li__add">+</button></div><div class="mq-li"><img src="https://pub-fc35ffe3a6ef44d0a562b4776c00e211.r2.dev/webshop/products/1210001/151afe7dda7b0de13daf4d2d67df9851.webp" alt=""><span class="mq-li__n">Pain au Noix & Sésame</span><span class="mq-li__p">4,20 €</span><button type="button" class="mq-li__add">+</button></div><div class="mq-li"><img src="https://pub-fc35ffe3a6ef44d0a562b4776c00e211.r2.dev/webshop/products/2200006/ae2a99c3040ca3a475e089c780c5e9ff.webp" alt=""><span class="mq-li__n">Salaisons, pomme de terre & condiments</span><span class="mq-li__p">8,00 €</span><button type="button" class="mq-li__add">+</button></div>
</div>`;
const CSS = `
.pdm-pregnancy{display:flex;align-items:flex-start;gap:12px;margin:12px 0;padding:12px 14px;border:1px solid #e8dfd5;border-radius:10px;background:#fbf8f4;text-align:left;cursor:pointer}
.pdm-pregnancy input{flex:none;width:20px;height:20px;margin:2px 0 0;border-radius:4px;accent-color:#3b322c;cursor:pointer}
.pdm-pregnancy span{display:flex;flex-direction:column;gap:4px;min-width:0}
.pdm-pregnancy strong{font-size:.95rem;font-weight:600;color:#2a2420}
.pdm-pregnancy small{font-size:.8rem;line-height:1.35;color:#68605b}
.pdm-pregnancy:has(input:checked){border-color:#3b322c;background:#f3ece4}
.mq-bloc{margin-top:14px}
.mq-fac{font-size:12px;color:#8a7f77;letter-spacing:.02em}
.mq-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:8px;margin-top:8px}
.mq-cb{display:flex;align-items:center;gap:8px;padding:7px 10px;border:1px solid #e6dfd8;border-radius:10px;background:#faf7f3;font-size:13px;cursor:pointer}
.mq-cb input{accent-color:#3b322c;width:16px;height:16px;margin:0}
.mq-cb.on{border-color:#3b322c;background:#f3ece4}
.mq-h2{margin-top:16px}
.mq-lies{margin-top:18px}
.mq-li{display:flex;align-items:center;gap:12px;padding:8px 0;border-bottom:1px solid #efe9e3}
.mq-li:last-child{border-bottom:0}
.mq-li img{width:48px;height:48px;border-radius:10px;object-fit:cover;background:#f3eee9;flex:none}
.mq-li__n{flex:1;font-size:14px;color:#2a2420}
.mq-li__p{font-size:14px;color:#2a2420;font-variant-numeric:tabular-nums}
.mq-li__add{width:34px;height:34px;border-radius:10px;border:1px solid #e6dfd8;background:#faf7f3;font-size:18px;line-height:1;color:#8b1c2c;cursor:pointer}
.mq-txt{width:100%;box-sizing:border-box;margin-top:8px;padding:10px 12px;border:1px solid #e6dfd8;border-radius:10px;font:inherit;font-size:14px;resize:vertical;background:#fff}
`;
const DESC = 'Plateau de fromages à partager : comté, gruyère, tomme de montagne, mimolette et vieux gouda, 250 g par personne (50 g de chacun). Avec ½ pain tradition ou ½ baguette par personne, au choix en magasin.';
async function shot(ctxOpts, out, apres, bas) {
  const b = await chromium.launch();
  const ctx = await b.newContext(ctxOpts);
  const p = await ctx.newPage();
  await p.goto('https://webshop.atelierby.be/?shop=2', { waitUntil: 'networkidle', timeout: 90000 });
  await p.waitForTimeout(3000);
  const ok = p.getByRole('button', { name: 'Compris' }); if (await ok.count()) await ok.first().click();
  await p.getByText('Traiteur', { exact: true }).first().dispatchEvent('click');
  await p.waitForTimeout(2500);
  const c = p.getByText('Plateau de fromage', { exact: true }).first(); await c.scrollIntoViewIfNeeded(); await c.dispatchEvent('click');
  await p.waitForTimeout(3000);
  if (apres) {
    await p.addStyleTag({ content: CSS });
    await p.evaluate(([bloc, desc]) => {
      const d = document.querySelector('.pdm-desc'); if (d) d.textContent = desc;
      const anchor = document.querySelector('.pdm-optrow') || d;
      anchor.insertAdjacentHTML('afterend', bloc);
    }, [BLOC, DESC]);
  }
  const later = p.getByText('Peut-être plus tard'); if (await later.count()) { await later.first().dispatchEvent('click'); await p.waitForTimeout(800); }
  if (bas) await p.evaluate((sel) => { const s = document.querySelector(sel); if (s) s.scrollIntoView({block:'end'}); }, bas);
  await p.waitForTimeout(600);
  await p.screenshot({ path: out });
  await b.close();
}
(async () => {
  const D = { viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2 };
  await shot(D, 'p-avant-bureau.png', false, false);
  await shot(D, 'p-apres-bureau.png', true, false);
  await shot(D, 'p-apres-bureau-bas.png', true, '.mq-lies');
  await shot({ ...devices['iPhone 14'] }, 'p-avant-tel.png', false, false);
  await shot({ ...devices['iPhone 14'] }, 'p-apres-tel.png', true, '.pdm-pregnancy');
  await shot({ ...devices['iPhone 14'] }, 'p-apres-tel-bas.png', true, '.mq-lies');
})().catch(e => { console.error(e); process.exit(1); });
