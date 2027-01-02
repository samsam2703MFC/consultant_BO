const { chromium, devices } = require('playwright');
const ALL = ['Gluten','Crustacés','Œufs','Poisson','Arachides','Soja','Lait','Fruits à coque','Céleri','Moutarde','Sésame','Sulfites','Lupin','Mollusques'];
const ON = ['Fruits à coque'];
const BLOC = `
<div class="cx">
  <label class="cx-preg"><input type="checkbox" checked><span><b>Pour une femme enceinte</b> <i>fromages au lait pasteurisé, sans charcuterie crue</i></span></label>
  <div class="cx-h">Allergies</div>
  <div class="cx-al">${ALL.map(n => `<label class="cx-a${ON.includes(n)?' on':''}"><input type="checkbox" ${ON.includes(n)?'checked':''}>${n}</label>`).join('')}</div>
  <input class="cx-rem" type="text" placeholder="Remarque (facultatif)" value="Pour 6 personnes, sans noix sur le plateau.">
  <div class="cx-h">Avec ce plateau</div>
  <div class="cx-lies"><div class="cx-li"><img src="https://pub-fc35ffe3a6ef44d0a562b4776c00e211.r2.dev/webshop/products/1300003/5e7b63aa6e4f4a6b451d58d53e7516e1.webp" alt=""><span class="cx-li__n">Baguette Tradition</span><span class="cx-li__b"><span>2,50 €</span><button type="button">+</button></span></div><div class="cx-li"><img src="https://pub-fc35ffe3a6ef44d0a562b4776c00e211.r2.dev/webshop/products/1210011/c9d9a85603de21838e9b0e89623293c8.webp" alt=""><span class="cx-li__n">Pain Tradition - Noix et Raisins</span><span class="cx-li__b"><span>3,60 €</span><button type="button">+</button></span></div><div class="cx-li"><img src="https://pub-fc35ffe3a6ef44d0a562b4776c00e211.r2.dev/webshop/products/1210001/151afe7dda7b0de13daf4d2d67df9851.webp" alt=""><span class="cx-li__n">Pain au Noix & Sésame</span><span class="cx-li__b"><span>4,20 €</span><button type="button">+</button></span></div><div class="cx-li"><img src="https://pub-fc35ffe3a6ef44d0a562b4776c00e211.r2.dev/webshop/products/2200006/ae2a99c3040ca3a475e089c780c5e9ff.webp" alt=""><span class="cx-li__n">Salaisons, pomme de terre & condiments</span><span class="cx-li__b"><span>8,00 €</span><button type="button">+</button></span></div></div>
</div>`;
const CSS = `
.cx{margin-top:10px;display:flex;flex-direction:column;gap:10px}
.cx-preg{display:flex;align-items:center;gap:10px;padding:9px 12px;border:1px solid #e8dfd5;border-radius:10px;background:#fbf8f4;cursor:pointer;font-size:14px;color:#2a2420}
.cx-preg input{width:17px;height:17px;margin:0;accent-color:#3b322c;flex:none}
.cx-preg b{font-weight:600}
.cx-preg i{font-style:normal;color:#68605b;font-size:12.5px}
.cx-preg:has(input:checked){border-color:#3b322c;background:#f3ece4}
.cx-h{font-size:13px;font-weight:600;color:#2a2420;margin:4px 0 -4px}
.cx-al{display:flex;flex-wrap:wrap;gap:6px}
.cx-a{display:inline-flex;align-items:center;gap:5px;padding:4px 8px;border:1px solid #e6dfd8;border-radius:8px;background:#faf7f3;font-size:12.5px;color:#3a322d;cursor:pointer}
.cx-a input{width:13px;height:13px;margin:0;accent-color:#3b322c}
.cx-a.on{border-color:#3b322c;background:#f3ece4}
.cx-rem{width:100%;box-sizing:border-box;padding:9px 12px;border:1px solid #e6dfd8;border-radius:10px;font:inherit;font-size:13.5px;background:#fff}
.cx-lies{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:6px}
.cx-li{display:flex;flex-direction:column;gap:4px;padding:6px;border:1px solid #efe9e3;border-radius:10px;background:#fff;min-width:0}
.cx-li img{width:100%!important;height:48px!important;object-fit:cover;border-radius:8px;background:#f3eee9}
.cx-li__n{font-size:12px;line-height:1.25;color:#2a2420;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;min-height:30px}
.cx-li__b span{white-space:nowrap}
@media(max-width:600px){.cx-lies{grid-template-columns:none;grid-auto-flow:column;grid-auto-columns:116px;overflow-x:auto;padding-bottom:2px}}
.cx-li__b{display:flex;align-items:center;justify-content:space-between;font-size:12.5px;color:#2a2420}
.cx-li__b button{width:28px;height:28px;border-radius:8px;border:1px solid #e6dfd8;background:#faf7f3;color:#8b1c2c;font-size:16px;line-height:1;cursor:pointer}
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
      const anchor = document.querySelector('.pdm-optrow') || document.querySelector('.pdm-allergens') || d;
      anchor.insertAdjacentHTML('afterend', bloc);
    }, [BLOC, DESC]);
  }
  const later = p.getByText('Peut-être plus tard'); if (await later.count()) { await later.first().dispatchEvent('click'); await p.waitForTimeout(800); }
  if (bas) await p.evaluate((sel) => { const s = document.querySelector(sel); if (s) s.scrollIntoView({block:'end'}); }, bas);
  await p.waitForTimeout(600);
  const h = await p.evaluate(() => { const s = document.querySelector('.pdm-scroll') || document.querySelector('.pdm-info'); return s ? s.scrollHeight : null; });
  console.log(out, 'hauteur', h);
  await p.screenshot({ path: out });
  await b.close();
}
(async () => {
  const D = { viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2 };
  await shot(D, 'c-avant-bureau.png', false, false);
  await shot(D, 'c-apres-bureau.png', true, false);
  await shot(D, 'c-apres-bureau-bas.png', true, '.cx-lies');
  await shot({ ...devices['iPhone 14'] }, 'c-avant-tel.png', false, false);
  await shot({ ...devices['iPhone 14'] }, 'c-apres-tel.png', true, '.cx-preg');
  await shot({ ...devices['iPhone 14'] }, 'c-apres-tel-bas.png', true, '.cx-lies');
})().catch(e => { console.error(e); process.exit(1); });
