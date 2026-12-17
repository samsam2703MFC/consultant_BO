/* Types de visite › l'ajout des checklists et des tâches : la MAQUETTE « après » (17/12/2026, LISEZMOI.md). Posée dans la vraie
 * page du banc (../visites-visuel/banc.js) : rail, barre et liste des types gardés ; seul le détail du type à droite est dessiné.
 * Régénérer : node consultant/docs/maquettes/checklists-visuel/apres.js */
const { ouvrir } = require('../visites-visuel/banc');
const OUT = __dirname + '/';

const CSS = `
.mq{font-size:13px;color:var(--ink)}
.mq h3{display:flex;align-items:center;gap:10px;font:400 17px var(--font-display);margin:2px 0 14px}.mq h3 span{flex:1}
.mq-regl{display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px 18px;margin-bottom:22px}
.mq-lab{display:block;font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:var(--muted);margin-bottom:6px}
.mq-inp{width:100%;box-sizing:border-box;font:inherit;font-size:13px;padding:8px 10px;border:1px solid var(--line);border-radius:8px;background:#fff;color:var(--ink)}
.mq .seg button{font-size:12.5px}
.mq-barre{display:flex;align-items:center;gap:8px;padding:10px 0;border-top:1px solid var(--line);margin-top:4px}
.mq-barre h4{flex:1;margin:0;font:400 15px var(--font-display)}.mq-barre h4 small{font:400 12px var(--font-ui);color:var(--muted);margin-left:8px}
.mq-ajout{background:var(--table-head);border:1px solid var(--line);border-radius:12px;padding:14px 16px;margin:4px 0 16px}
.mq-ajout .tete{display:flex;align-items:center;gap:10px;margin-bottom:10px}.mq-ajout .tete b{font-weight:400;flex:1}
.mq-res{display:flex;gap:16px;align-items:center;padding:9px 2px;border-bottom:1px solid var(--line);color:var(--accent)}.mq-res span{color:var(--muted)}
.mq-res .n{flex:1}
.mq-chk{width:100%;border-collapse:collapse;margin-top:4px}
.mq-chk td{padding:9px 6px;border-bottom:1px solid var(--row-line);vertical-align:middle}
.mq-chk td.c{width:26px}.mq-chk td:nth-child(n+3){white-space:nowrap;padding-left:14px}.mq input[type=checkbox]{accent-color:var(--accent);width:16px;height:16px;margin:0}
.mq-mu{color:var(--muted)}.mq-ko{color:var(--stop)}
.mq-dans{display:flex;align-items:center;gap:10px;margin:12px 0 4px}.mq-dans select{width:auto;min-width:260px}
.mq-acts{display:flex;gap:8px;align-items:center;margin-top:12px}.mq-acts .mq-mu{margin-left:8px;font-size:12px}
.mq-tab{width:100%;border-collapse:collapse}
.mq-tab th{font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:var(--muted);font-weight:400;text-align:left;padding:10px 8px;border-bottom:1px solid var(--line)}
.mq-tab td{padding:10px 8px;border-bottom:1px solid var(--row-line);vertical-align:middle}
.mq-tab td.h{width:18px;color:var(--faint);padding-right:0}
.mq-tab td.c{width:26px;padding-right:0}
.mq-tab tr.m td{background:var(--table-head);color:var(--muted-2);font-size:12px;padding:8px}
.mq-tab tr.m td .ici{float:right;color:var(--accent)}
.mq-tab tr.m td .src{color:var(--muted);margin-left:6px}
.mq-tab tr.m.plie td{color:var(--muted)}
.mq-tab small{display:block;font-size:11.5px;color:var(--muted);margin-top:2px}
.mq-tab tr.off td{color:var(--faint)}
.mq-pied{display:flex;gap:8px;align-items:center;margin-top:16px}
.mq-note{font-size:12px;color:var(--muted);margin-top:8px}
.mq-st{display:flex;gap:0;align-items:flex-start;margin:4px 0 18px}
.mq-st div{flex:1;text-align:center;font-size:12.5px;color:var(--muted-2);position:relative}
.mq-st i{display:flex;align-items:center;justify-content:center;width:28px;height:28px;margin:0 auto 6px;border-radius:50%;border:1px solid var(--line);font-style:normal;background:#fff;color:var(--muted)}
.mq-st .ok i{background:var(--green);border-color:var(--green);color:#fff}.mq-st .on i{background:var(--accent);border-color:var(--accent);color:#fff}.mq-st .on{color:var(--accent)}
.mq-st small{display:block;color:var(--muted);font-size:11.5px}
`;
const seg = (opts, on) => `<div class="seg">${opts.map(o => `<button class="${o === on ? 'is-on' : ''}">${o}</button>`).join('')}</div>`;
const REGL = `<div class="mq-regl">
  <div><span class="mq-lab">Nom</span><input class="mq-inp" value="Régulière"></div>
  <div><span class="mq-lab">Mode</span>${seg(['Sur place', 'Visio', 'Au choix'], 'Au choix')}</div>
  <div><span class="mq-lab">Durée (min)</span><input class="mq-inp" value="90" style="width:110px"></div>
  <div><span class="mq-lab">Le franchisé</span>${seg(['Annoncée', 'Inopinée'], 'Annoncée')}</div>
  <div><span class="mq-lab">Rapport automatique</span>${seg(['Oui', 'Non'], 'Non')}</div>
  <div><span class="mq-lab">Profil</span><select class="mq-inp"><option>Tous les profils</option></select></div></div>`;
const OUTILS = (titre, sous) => `<div class="mq-barre"><h4>${titre}<small>${sous}</small></h4>
  <button class="btn">+ Tâche</button><button class="btn">+ Checklist TF Buddy</button><button class="btn">+ Module</button></div>`;
const AJOUT = `<div class="mq-ajout">
  <div class="tete"><b>Ajouter une checklist TF Buddy</b><button class="btn">Fermer</button></div>
  <input class="mq-inp" value="fêtes">
  <div class="mq-res"><span class="n" style="color:var(--accent)">1.2.03 · Période de Fêtes</span><span>3 tâches · chaque jour 11:00</span></div>
  <table class="mq-chk"><tbody>
    <tr><td class="c"><input type="checkbox" checked></td><td>Dégustation de bûches</td><td class="mq-mu">aussi au magasin</td><td>photo obligatoire</td><td class="mq-mu">OK / écart / N/A</td></tr>
    <tr><td class="c"><input type="checkbox" checked></td><td>Dégustation de galettes</td><td class="mq-mu">aussi au magasin</td><td>photo obligatoire</td><td class="mq-mu">OK / écart / N/A</td></tr>
    <tr><td class="c"><input type="checkbox" checked></td><td>Photo des bons de commande imprimés sur le comptoir</td><td class="mq-mu">aussi au magasin</td><td>photo obligatoire</td><td class="mq-mu">sans réponse</td></tr>
  </tbody></table>
  <div class="mq-dans"><span class="mq-mu">Dans le module</span><select class="mq-inp"><option>Période de Fêtes · nouveau module</option></select></div>
  <div class="mq-acts"><button class="btn btn--primary">Ajouter 3 tâches</button><span class="mq-mu">La visite contrôle les tâches du magasin telles quelles.</span></div></div>`;
const L = (nom, photo, rep, o) => { o = o || {};
  return `<tr class="${o.off ? 'off' : ''}">${o.chk !== undefined ? `<td class="c"><input type="checkbox"${o.chk ? ' checked' : ''}></td>` : ''}<td class="h">⋮⋮</td><td>${nom}${o.sous ? `<small>${o.sous}</small>` : ''}</td>
  <td class="${photo === '—' ? 'mq-mu' : ''}">${photo}</td><td class="${o.repX ? '' : 'mq-mu'}">${rep}</td><td class="mq-mu">${o.score || '×1'}</td></tr>`; };
const M = (nom, n, o) => { o = o || {}; return `<tr class="m${o.plie ? ' plie' : ''}"><td colspan="${o.cols || 5}">${o.plie ? '›' : '⌄'}&nbsp; ${nom} · ${n}${o.src ? `<span class="src">${o.src}</span>` : ''}${o.plie ? '' : '<span class="ici">+ ici</span>'}</td></tr>`; };
const OK = 'OK / écart / N/A';
const TABLE_TYPE = `<table class="mq-tab"><thead><tr><th></th><th>Contrôle</th><th>Photo</th><th>Réponse</th><th>Score</th></tr></thead><tbody>
  ${M('Produit', 5)}${L('Pain blanc — tête, croûte, cuisson', 'facultative', OK)}${L('Croissants — feuilletage, température', 'facultative', OK)}${L('Sablés et biscuits — fraîcheur', '—', OK)}${L('Tartes — aspect, fraîcheur', 'facultative', OK)}${L('Sandwiches — garniture, fraîcheur', '—', OK)}
  ${M('Hygiène', 5)}${L('Sol zone production propre', '—', OK)}${L('Frigo vitrine ≤ 4 °C (photo du thermomètre)', 'facultative', 'nombre · °C · 0 à 4', { repX: 1 })}${L('Zone arrière et réserve', 'facultative', OK)}${L('Sanitaires, lave-mains, savon', '—', OK)}${L('Tenues, cheveux, gants', '—', OK)}
  ${M('Visuel', 5)}${L('Façade, enseigne, vitrine', 'facultative', OK)}${L('Intérieur, propreté visible, éclairage', 'facultative', OK)}${L('Affichage des prix complet', '—', OK)}${L('PLV et promotions du moment en place', '—', OK)}${L('Photo des bons de commande imprimés sur le comptoir', 'obligatoire', 'sans réponse', { sous: 'aussi au magasin · 1.2.03 Période de Fêtes', score: '—' })}
  ${M('Planogramme', 3, { plie: 1 })}${M('Assortiment', 3, { plie: 1 })}${M('Mystery shopper', 3, { plie: 1 })}
</tbody></table>`;
const TYPE = `<div class="sva-ty-d mq"><h3><span>Régulière</span><button class="btn">Assistant du type</button></h3>${REGL}
  ${OUTILS('Contrôles', '24 · 6 modules')}${AJOUT}${TABLE_TYPE}
  <div class="mq-pied"><button class="btn btn--primary">Enregistrer le type</button><button class="btn">Désactiver</button></div>
  <div class="mq-note">Checklist TF Buddy « Visite · Régulière » n° 212 · 24 tâches dans l’ordre. Un module se replie d’un clic ; « + ici » ajoute dans ce module.</div></div>`;
const C = (nom, photo, rep, chk, o) => L(nom, photo, rep, Object.assign({ chk, off: !chk }, o || {}));
const ASSIST = `<div class="sva-ty-d mq"><h3><span>Nouveau type</span><span class="mq-mu" style="flex:none;font:400 12px var(--font-ui)">rien n’est écrit dans TF Buddy avant la dernière étape</span></h3>
  <div class="mq-st"><div class="ok"><i>✓</i>Le type<small>Hygiène renforcée · 60 min</small></div><div class="ok"><i>✓</i>Partir de<small>Hygiène et qualité, 1 checklist</small></div><div class="on"><i>3</i>Les contrôles</div><div><i>4</i>Vérifier et écrire</div></div>
  ${OUTILS('Contrôles', '14 gardés sur 15 · 4 modules')}
  <table class="mq-tab"><thead><tr><th></th><th></th><th>Contrôle</th><th>Photo</th><th>Réponse</th><th>Score</th></tr></thead><tbody>
  ${M('Hygiène', 5, { cols: 6, src: '· d’Hygiène et qualité' })}${C('Sol zone production propre', '—', OK, 1)}${C('Frigo vitrine ≤ 4 °C (photo du thermomètre)', 'facultative', OK, 1)}${C('Zone arrière et réserve', 'facultative', OK, 1)}${C('Sanitaires, lave-mains, savon', '—', OK, 1)}${C('Tenues, cheveux, gants', '—', OK, 1)}
  ${M('Qualité', '3 sur 4', { cols: 6, src: '· d’Hygiène et qualité' })}${C('Produits du jour conformes à la recette et au visuel', 'facultative', OK, 1)}${C('DLC et étiquetage des préparations', '—', OK, 1)}${C('Chaîne du froid : relevés du jour tenus', '—', OK, 1)}${C('Allergènes affichés et à jour', '—', OK, 0)}
  ${M('Nettoyage', 3, { cols: 6, src: '· d’Hygiène et qualité', plie: 1 })}
  ${M('Période de Fêtes', 3, { cols: 6, src: '· de la checklist 1.2.03 · nouveau module' })}${C('Dégustation de bûches', 'obligatoire', OK, 1, { sous: 'aussi au magasin' })}${C('Dégustation de galettes', 'obligatoire', OK, 1, { sous: 'aussi au magasin' })}${C('Photo des bons de commande imprimés sur le comptoir', 'obligatoire', 'sans réponse', 1, { sous: 'aussi au magasin', score: '—' })}
  </tbody></table>
  <div class="mq-pied"><button class="btn btn--primary">Suivant</button><button class="btn">Précédent</button><button class="btn">Annuler</button></div>
  <div class="mq-note">Une ligne s’ouvre d’un clic pour régler sa photo, sa réponse et son score.</div></div>`;

async function poser(p, html) {
  await p.evaluate(({ css, html }) => {
    if (!document.getElementById('mq-css')) { const s = document.createElement('style'); s.id = 'mq-css'; s.textContent = css; document.head.appendChild(s); }
    document.querySelector('.sva-ty-d').outerHTML = html;
    document.querySelectorAll('.sva-ty-liste tr').forEach(tr => tr.classList.remove('on'));
  }, { css: CSS, html });
}
async function capture(nom, html, surligne) {
  const { b, p } = await ouvrir({ attendre: '.sva-barre' });
  await p.click('.sva-barre-seg button:has-text("Types de visite")');
  await p.waitForSelector('.sva-ty-d', { timeout: 30000 }); await p.waitForTimeout(500);
  await poser(p, html);
  await p.evaluate(n => { const tr = [...document.querySelectorAll('.sva-ty-liste tbody tr')].find(t => t.textContent.includes(n)); if (tr) { tr.classList.add('on'); } }, surligne);
  await p.setViewportSize({ width: 1440, height: 2600 }); await p.waitForTimeout(400);
  const el = await p.$('.sva-panneau');
  await el.screenshot({ path: OUT + nom }); console.log('· ' + nom);
  await b.close();
}
(async () => {
  await capture('apres-type.png', TYPE, 'Régulière');
  await capture('apres-assistant-3.png', ASSIST, 'Régulière');
})().catch(e => { console.error(e); process.exit(1); });
