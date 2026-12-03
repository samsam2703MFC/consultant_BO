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

  // 3. Après : l'assistant « Nouvelle tournée », en quatre étapes, par-dessus l'assistant du bureau (sa saisie reste
  //    derrière). Tous les réglages d'une tournée de TF Buddy (swagger test.tfbuddy.com/docs : delivery-routes/save,
  //    delivery-hub schedule-save et closure-save, delivery-routes/preview).
  await p.evaluate(() => { document.querySelector('.maq-cible').classList.remove('maq-cible'); });
  const etape = async (n, nom, plein) => {
    await p.evaluate(n => {
      const old = document.querySelector('.pcl-fen'); if (old) { old.remove(); }
      const svg = d => `<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${d}"/></svg>`;
      const PLUS = 'M12 5v14M5 12h14';
      const ch = (l, w, o) => `<label class="pcl-champ${o && o.plein ? ' plein' : ''}"><span>${l}</span>${w}${o && o.aide ? `<span class="pcl-aide" style="font-size:11px">${o.aide}</span>` : ''}</label>`;
      const inp = (v, ph, st) => `<input type="text" value="${v || ''}"${ph ? ` placeholder="${ph}"` : ''}${st ? ` style="${st}"` : ''}>`;
      const ETAPES = ['La tournée', 'Jours et horaires', 'Zone et coûts', 'Itinéraire'];
      let corps = '';
      if (n === 1) {
        const coul = ['#8d1d2c', '#c8692b', '#e0a526', '#3f7d4e', '#2f6690', '#6b4c9a'];
        corps = `<div class="pcl-form2">
          ${ch('Nom de la tournée <em>*</em>', inp('Midi · Jumet – Gosselies'))}${ch('Nom court', inp('MJG', 'sur la feuille de route'))}
          ${ch('Départ du magasin <em>*</em>', inp('11:15'))}
          <div class="pcl-champ"><span>Couleur</span><span style="display:flex;gap:8px;align-items:center;height:36px">${coul.map((c, i) => `<i style="width:24px;height:24px;border-radius:6px;background:${c};${i === 4 ? 'outline:2px solid var(--ink);outline-offset:2px' : ''}"></i>`).join('')}</span></div>
          ${ch('Véhicule', inp('', 'Camionnette 1'))}${ch('Livreur', inp('', 'Prénom'))}
          ${ch('Adresse de départ', inp('Le magasin · Gosselies'), { plein: true, aide: 'Le magasin, sauf si la tournée part d’un autre dépôt.' })}
          <label class="pcl-case plein"><input type="checkbox" checked> Retour au magasin en fin de tournée</label>
          <label class="pcl-case plein"><input type="checkbox" checked> Active : proposée aux clients du webshop</label></div>`;
      } else if (n === 2) {
        const J = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];
        const c = 'style="width:100%;box-sizing:border-box;padding:6px 8px;border:1px solid var(--line);border-radius:7px;font:13px Gotham,system-ui,sans-serif"';
        const ci = (v, on) => `<input type="text" value="${on ? v : ''}" ${c}${on ? '' : ' disabled'}>`;
        corps = `<table class="pcl-mini" style="font-size:12.5px"><thead><tr style="color:var(--muted);font-size:11px;text-align:left"><th style="padding:4px 6px 8px 0;font-weight:500">Jour</th><th style="font-weight:500;padding-right:14px">Roule</th><th style="font-weight:500">Créneau : de</th><th style="font-weight:500">à</th><th style="font-weight:500">Commander avant</th><th style="font-weight:500">Jours avant</th><th style="font-weight:500">Commandes max.</th></tr></thead><tbody>
          ${J.map((j, i) => { const on = i < 5; return `<tr style="${on ? '' : 'color:var(--muted)'}"><td style="padding:5px 8px 5px 0">${j}</td><td><input type="checkbox"${on ? ' checked' : ''}></td><td style="padding-right:6px">${ci('12:00', on)}</td><td style="padding-right:6px">${ci('12:30', on)}</td><td style="padding-right:6px">${ci('16:00', on)}</td><td style="padding-right:6px">${ci('1 (la veille)', on)}</td><td>${ci('25', on)}</td></tr>`; }).join('')}</tbody></table>
          <p class="pcl-aide" style="margin:8px 0 14px"><button type="button" class="linklike">Recopier lundi sur les jours cochés</button> · les jours cochés : ceux du bureau (L à V).</p>
          <div class="pcl-h" style="margin-top:4px">Fermetures</div>
          <div style="display:flex;gap:10px;align-items:center"><span class="pcl-aide" style="flex:1">Aucune. Un jour férié, un livreur absent, un entretien : la tournée ne roule pas ce jour-là.</span><button type="button" class="btn btn--sm">${svg(PLUS).replace('width="16" height="16"', 'width="14" height="14"')}Ajouter une date</button></div>`;
      } else if (n === 3) {
        corps = `<div class="pcl-form2">
          ${ch('Codes postaux desservis', inp('6040 Jumet, 6041 Gosselies, 6042 Lodelinsart'), { plein: true, aide: 'Tapez un code ou une ville : TF Buddy propose les codes belges.' })}
          ${ch('Commandes au plus, par tournée', inp('40'))}${ch('Bureaux au plus', inp('12'))}
          ${ch('Coût fixe (€)', inp('5,00'))}${ch('Coût au km (€)', inp('0,50'))}</div>
          <p class="pcl-aide" style="margin:4px 0 0">Les limites et les coûts sont facultatifs ; les coûts servent à l’aperçu de l’itinéraire.</p>`;
      } else {
        corps = `<div class="pcl-h">Les arrêts</div>
          <table class="pcl-mini" style="font-size:12.5px"><tbody>
            <tr><td style="width:22px">1</td><td><b style="font-weight:500">Zoning, salle 2</b><br><span class="pcl-aide">Horizon · Jumet, le bureau en cours</span></td><td>Rue de la Station 14, 6040 Jumet</td><td class="num">5 min sur place</td></tr></tbody></table>
          <div style="display:flex;gap:10px;margin:10px 0 4px"><select style="flex:1;padding:7px 10px;border:1px solid var(--line);border-radius:8px;font:13px Gotham,system-ui,sans-serif;background:#fff"><option>Ajouter un point de livraison existant…</option></select><button type="button" class="btn btn--sm">Ajouter</button></div>
          <label class="pcl-case" style="margin:8px 0 16px"><input type="checkbox" checked> Optimiser l’ordre des arrêts</label>
          <div class="pcl-h">Aperçu de l’itinéraire</div>
          <table class="pcl-mini" style="font-size:12.5px"><thead><tr style="color:var(--muted);font-size:11px;text-align:left"><th style="font-weight:500;padding-bottom:6px">Distance</th><th style="font-weight:500">Trajet</th><th style="font-weight:500">Sur place</th><th style="font-weight:500">Attente</th><th style="font-weight:500">Retour au magasin</th><th style="font-weight:500">Coût</th></tr></thead>
            <tbody><tr style="font-size:15px"><td>14,2 km</td><td>31 min</td><td>5 min</td><td>0 min</td><td>11:51</td><td>12,10 €</td></tr></tbody></table>
          <p class="pcl-aide" style="margin:8px 0 0">Calculé par TF Buddy (Google), avant d’enregistrer. Horaires complets pour les 5 jours.</p>`;
      }
      const pied = `<button type="button" class="btn btn--ghost">${n === 1 ? 'Annuler' : 'Retour'}</button><button type="button" class="btn btn--primary">${n === 4 ? 'Créer la tournée' : 'Suivant · ' + ETAPES[n]}</button>`;
      const pas = `<div style="display:grid;grid-template-columns:repeat(4,1fr);gap:6px;margin:2px 0 14px" class="pcl-stepper-t">${ETAPES.map((x, i) => `<div style="display:grid;gap:6px;font-size:11.5px;color:${i + 1 === n ? 'var(--accent)' : 'var(--muted)'}"><i style="height:4px;border-radius:999px;background:${i + 1 < n ? 'var(--green)' : i + 1 === n ? 'var(--accent)' : 'var(--chip)'}"></i>${i + 1} · ${x}</div>`).join('')}</div>`;
      const fen = document.createElement('div');
      fen.className = 'confirm pcl-fen';
      fen.innerHTML = `<div class="confirm__box card pcl-fen-l" role="dialog" aria-modal="true" aria-label="Nouvelle tournée" style="max-height:none">
        <div class="pcl-fen-tete"><h3>Nouvelle tournée <span class="pcl-aide" style="font-size:12px;font-weight:400">· étape ${n} sur 4 · créée dans TF Buddy</span></h3><button type="button" class="btn btn--sm btn--icon" aria-label="Fermer">${svg('M18 6L6 18M6 6l12 12')}</button></div>${pas}${corps}
        <div class="confirm__actions">${pied}</div></div>`;
      document.body.appendChild(fen);
    }, n);
    await p.waitForTimeout(250);
    if (plein) { await p.screenshot({ path: path.join(OUT, nom + '.png') }); }
    else { await p.locator('.pcl-fen .confirm__box').screenshot({ path: path.join(OUT, nom + '.png') }); }
    console.log('✓', nom);
  };
  await etape(1, '3-tournee-1-la-tournee', true);
  await etape(2, '3-tournee-2-jours-horaires');
  await etape(3, '3-tournee-3-zone-couts');
  await etape(4, '3-tournee-4-itineraire');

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
