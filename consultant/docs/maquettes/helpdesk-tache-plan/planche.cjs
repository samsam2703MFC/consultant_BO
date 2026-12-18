/* Les planches « avant / après » (18/12/2026) : + Nouvelle tâche › « Dans le plan d'action » (ce dossier), et la page du lien
 * de la visio, vue du franchisé et du consultant (../visio-sujets). Régénérer : node maquette.cjs && node
 * ../visio-sujets/maquette-vue-franchise.cjs && node planche.cjs (dans ce dossier) */
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(__dirname, f)).toString('base64');
const planche = async (nom, cases, larg) => {
  const html = `<html><body style="margin:0;background:#EDE7DE;font-family:system-ui;padding:28px;width:${larg}px">
<div style="display:grid;grid-template-columns:repeat(${cases.length},1fr);gap:28px;align-items:start">
${cases.map(([t, f]) => `<div><div style="font-size:26px;color:#1c1a17;margin:0 0 12px">${t}</div><img src="${img(f)}" style="width:100%;border-radius:10px;border:1px solid #e6e0d8"></div>`).join('')}
</div></body></html>`;
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: larg + 56, height: 1000 } });
  await p.setContent(html); await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(__dirname, nom), fullPage: true }); await b.close(); console.log('· ' + nom);
};
(async () => {
  await planche('planche.png', [['Avant · + Nouvelle tâche', 'avant.png'], ['Après · la case, décochée', 'apres-1-non-coche.png'], ['Après · cochée : l’échéance du plan', 'apres-2-coche.png']], 2400);
  await planche('../visio-sujets/planche-vue.png', [['Avant · le franchisé a le formulaire', '../visio-sujets/code-1-lien.png'], ['Après · le franchisé voit', '../visio-sujets/vue-1-franchise.png'],
    ['Après · le consultant remplit', '../visio-sujets/vue-2-consultant.png']], 3000);
})();
