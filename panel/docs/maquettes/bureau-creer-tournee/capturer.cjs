/* Maquette « Créer une tournée » depuis l'assistant « Ajouter un bureau » (étape 3 · Sites), 03/12/2026.
 * Avant : le vrai écran au banc de Vendre › Clients (TF Buddy simulé, données fictives, magasin 3).
 * Après : le même écran, la proposition dessinée par-dessus (rien n'est codé).
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/bureau-creer-tournee/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname;

(async () => {
  const b = await pw.chromium.launch({ args: ['--lang=fr-BE'] });
  const err = [];
  const p = await b.newPage({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  p.on('pageerror', e => err.push(e.message));
  await p.goto('http://127.0.0.1:8099/banc/?onglet=bur', { waitUntil: 'networkidle' });
  await p.evaluate(() => document.fonts.ready);
  await p.click('[data-act="w-ouvrir"]'); await p.waitForSelector('.pcl-stepper');
  await p.selectOption('select[data-f="id_company_client"]', '801'); await p.fill('input[data-f="name"]', 'Horizon · Jumet'); await p.fill('input[data-f="tax_number"]', 'BE0789114256');
  await p.click('[data-act="w-suivant"]'); await p.fill('input[data-f="contact_name"]', 'Office manager'); await p.fill('input[data-f="contact_email"]', 'accueil@horizon.be');
  await p.click('[data-act="w-suivant"]');
  await p.fill('input[data-ou="s0"][data-f="name"]', 'Zoning, salle 2'); await p.fill('input[data-ou="s0"][data-f="address"]', 'Rue de la Station 14');
  await p.waitForSelector('[data-act="geo-place"]'); await p.click('[data-act="geo-place"] >> nth=0');
  await p.waitForTimeout(500); await p.click('.pcl-tir-nom');
  const tiroir = async nom => { await p.waitForTimeout(200); await p.locator('.pcl-tir-ass').screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); };

  // 1. Avant : « Livré par » ne propose que les tournées qui existent déjà.
  await tiroir('1-avant');

  // 2. Après : « Créer une tournée » sous « Livré par ».
  await p.evaluate(() => {
    const sel = document.querySelector('select[data-ou="s0"][data-f="route_id"]');
    const plus = document.querySelector('[data-act="w-site-plus"] svg').outerHTML;
    // Une ligne de la grille à elle : la case de gauche vide, le bouton sous « Livré par ».
    const bt = document.createElement('div');
    bt.style.cssText = 'margin-top:-4px';
    bt.innerHTML = `<button type="button" class="btn btn--sm">${plus.replace('<svg', '<svg style="width:14px;height:14px"')}Créer une tournée</button>`;
    const vide = document.createElement('span');
    sel.closest('.pcl-champ').after(vide, bt);
    const st = document.createElement('style');
    st.textContent = '.maq-cible{outline:3px solid #f5c400;outline-offset:3px;border-radius:8px}';
    document.head.appendChild(st);
    bt.querySelector('button').classList.add('maq-cible');
  });
  await tiroir('2-apres-bouton');

  // 3. Après : la fenêtre « Nouvelle tournée » par-dessus l'assistant (la saisie de l'assistant reste derrière).
  await p.evaluate(() => {
    document.querySelector('.maq-cible').classList.remove('maq-cible');
    const svg = d => `<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"/></svg>`;
    const ch = (l, w, plein) => `<label class="pcl-champ${plein ? ' plein' : ''}"><span>${l}</span>${w}</label>`;
    const jours = [['L', 1], ['M', 1], ['M', 1], ['J', 1], ['V', 1], ['S', 0], ['D', 0]];
    const corps = `<div class="pcl-form2">
        ${ch('Nom de la tournée <em>*</em>', '<input type="text" value="Midi · Jumet – Gosselies">', true)}
        ${ch('Départ du magasin <em>*</em>', '<input type="text" value="11:15">')}
        ${ch('Véhicule', '<input type="text" placeholder="Camionnette 1">')}
        ${ch('Livreur', '<input type="text" placeholder="Prénom">')}
        <span></span>
        <label class="pcl-champ plein">Jours où elle roule<span class="pcl-jours">${jours.map(([l, on]) => `<button type="button" class="${on ? 'is-on' : ''}">${l}</button>`).join('')}</span></label>
      </div>
      <p class="pcl-aide" style="margin:10px 0 0">Créée dans TF Buddy. Le site « Zoning, salle 2 » s’y ajoute à la création du bureau.</p>`;
    const pied = '<button type="button" class="btn btn--ghost">Annuler</button><button type="button" class="btn btn--primary">Créer la tournée</button>';
    const fen = document.createElement('div');
    fen.className = 'confirm pcl-fen';
    fen.innerHTML = `<div class="confirm__box card" role="dialog" aria-modal="true" aria-label="Nouvelle tournée">
      <div class="pcl-fen-tete"><h3>Nouvelle tournée</h3><button type="button" class="btn btn--sm btn--icon" aria-label="Fermer">${svg('M18 6L6 18M6 6l12 12')}</button></div>${corps}
      <div class="confirm__actions">${pied}</div></div>`;
    document.body.appendChild(fen);
  });
  await p.waitForTimeout(250);
  await p.screenshot({ path: path.join(OUT, '3-apres-fenetre.png') }); console.log('✓ 3-apres-fenetre');

  // 4. Après : la tournée créée est choisie dans « Livré par », et la chaîne de droite la montre.
  await p.evaluate(() => {
    document.querySelector('.pcl-fen').remove();
    const sel = document.querySelector('select[data-ou="s0"][data-f="route_id"]');
    const o = document.createElement('option'); o.value = '9'; o.textContent = 'Midi · Jumet – Gosselies (11:15)'; sel.appendChild(o); sel.value = '9';
    const ch = document.querySelector('#pcl-ass-resume .pcl-chaine');
    const camion = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 5h13v11H1zM14 9h4l4 4v3h-8M5.5 18.5a1.8 1.8 0 1 0 0-.01M17.5 18.5a1.8 1.8 0 1 0 0-.01"/></svg> ';
    ch.insertAdjacentHTML('beforeend', `<i>›</i><span>${camion}Midi · Jumet – Gosselies</span>`);
    sel.classList.add('maq-cible');
  });
  await tiroir('4-apres-choisie');

  // 5. Côte à côte : avant | après.
  const c = await b.newPage({ viewport: { width: 2200, height: 1100 }, deviceScaleFactor: 1 });
  const img = n => 'data:image/png;base64,' + require('fs').readFileSync(path.join(OUT, n + '.png')).toString('base64');
  await c.setContent(`<body style="margin:0;padding:24px;background:#f3efe8;font:600 22px system-ui;display:flex;gap:24px">
    <figure style="margin:0;flex:1"><figcaption style="margin-bottom:10px">Avant</figcaption><img src="${img('1-avant')}" style="width:100%;border:1px solid #ddd"></figure>
    <figure style="margin:0;flex:1"><figcaption style="margin-bottom:10px">Après</figcaption><img src="${img('2-apres-bouton')}" style="width:100%;border:1px solid #ddd"></figure></body>`);
  await c.waitForTimeout(300);
  await c.screenshot({ path: path.join(OUT, '0-avant-apres.png'), fullPage: true }); console.log('✓ 0-avant-apres');

  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
