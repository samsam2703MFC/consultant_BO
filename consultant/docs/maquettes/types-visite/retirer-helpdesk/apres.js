/* Types de visite › « tout retirer » et le formulaire du helpdesk sur la page du lien : la MAQUETTE « après » (18/12/2026,
 * LISEZMOI.md). Posée dans la vraie page du banc (../../visites-visuel/banc.js) : rail, barre et liste des types gardés ; seul le
 * détail du type à droite est dessiné. Avant : ../assistant/reel-type.png (code réel, 17/12/2026).
 * Régénérer : node apres.js && node planche.js (dans ce dossier) */
const { ouvrir } = require('../../visites-visuel/banc');
const OUT = __dirname + '/';

const CSS = `
.mq{font-size:13px;color:var(--ink)}
.mq h3{display:flex;align-items:center;gap:10px;font:400 17px var(--font-display);margin:2px 0 14px}.mq h3 span{flex:1}
.mq-regl{display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px 18px;margin-bottom:22px}
.mq-lab{display:block;font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:var(--muted);margin-bottom:6px}
.mq-inp{width:100%;box-sizing:border-box;font:inherit;font-size:13px;padding:8px 10px;border:1px solid var(--line);border-radius:8px;background:#fff;color:var(--ink)}
.mq-aide{display:block;font-size:11.5px;color:var(--muted);margin-top:5px}

.mq .seg button{font-size:12.5px}
.mq-barre{display:flex;align-items:center;gap:8px;padding:10px 0;border-top:1px solid var(--line);margin-top:4px}
.mq-barre h4{flex:1;margin:0;font:400 15px var(--font-display)}.mq-barre h4 small{font:400 12px var(--font-ui);color:var(--muted);margin-left:8px}
.mq-lien{background:none;border:0;font:inherit;font-size:12.5px;color:var(--stop);cursor:pointer;padding:0 6px}
.mq-tab{width:100%;border-collapse:collapse}
.mq-tab th{font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:var(--muted);font-weight:400;text-align:left;padding:10px 8px;border-bottom:1px solid var(--line)}
.mq-tab td{padding:10px 8px;border-bottom:1px solid var(--row-line);vertical-align:middle}
.mq-tab td.h{width:18px;color:var(--faint);padding-right:0}
.mq-tab td.x{width:22px;text-align:right;color:var(--faint);font-size:15px;padding-left:0}
.mq-tab tr.survol td{background:#fbf8f4}.mq-tab tr.survol td.x{color:var(--stop)}
.mq-tab tr.m td{background:var(--table-head);color:var(--muted-2);font-size:12px;padding:8px}
.mq-tab tr.m td .d{float:right;display:flex;gap:14px}.mq-tab tr.m td .ici{color:var(--accent)}.mq-tab tr.m td .ret{color:var(--muted)}
.mq-mu{color:var(--muted)}
.mq-pied{display:flex;gap:8px;align-items:center;margin-top:16px}
.mq-note{font-size:12px;color:var(--muted);margin-top:8px}.mq-note b{font-weight:400;color:var(--ink)}.mq-note a{color:var(--accent);margin-left:6px}
.mq-vide{padding:34px 0 30px;text-align:center;color:var(--muted);border-bottom:1px solid var(--row-line)}
.mq-vide b{display:block;font:400 15px var(--font-display);color:var(--ink);margin-bottom:6px}
.btn[disabled]{opacity:.45;cursor:default}
`;
const seg = (opts, on) => `<div class="seg">${opts.map(o => `<button class="${o === on ? 'is-on' : ''}">${o}</button>`).join('')}</div>`;
const REGL = `<div class="mq-regl">
  <div><span class="mq-lab">Nom</span><input class="mq-inp" value="Régulière"></div>
  <div><span class="mq-lab">Mode</span>${seg(['Sur place', 'Visio', 'Au choix'], 'Au choix')}</div>
  <div><span class="mq-lab">Durée (min)</span><input class="mq-inp" value="90"><span class="mq-aide">15 à 480 min</span></div>
  <div><span class="mq-lab">Le franchisé</span>${seg(['Annoncée', 'Inopinée'], 'Annoncée')}</div>
  <div><span class="mq-lab">Rapport automatique</span>${seg(['Oui', 'Non'], 'Non')}</div>
  <div><span class="mq-lab">Profil</span><select class="mq-inp"><option>Tous les profils</option></select></div>
  <div class="mq-neuf"><span class="mq-lab">Formulaire du helpdesk</span>${seg(['Oui', 'Non'], 'Oui')}<span class="mq-aide">sur la page du lien de la visio</span></div></div>`;
const BARRE = (sous, vide) => `<div class="mq-barre"><h4>Contrôles<small>${sous}</small></h4>
  ${vide ? '' : '<button class="mq-lien">Tout retirer</button>'}<button class="btn">+ Tâche</button><button class="btn">+ Checklist TF Buddy</button><button class="btn">+ Module</button></div>`;
const OK = 'OK / écart / N/A';
const L = (nom, photo, rep, o) => { o = o || {};
  return `<tr class="${o.survol ? 'survol' : ''}"><td class="h">⋮⋮</td><td>${nom}</td><td class="${photo === '—' ? 'mq-mu' : ''}">${photo}</td>
  <td class="${o.repX ? '' : 'mq-mu'}">${rep}</td><td class="mq-mu">×1</td><td class="x" title="Retirer du type">×</td></tr>`; };
const M = (nom, n) => `<tr class="m"><td colspan="6">⌄&nbsp; ${nom} · ${n}<span class="d"><span class="ret">Retirer le module</span><span class="ici">+ ici</span></span></td></tr>`;
const ENTETE = '<thead><tr><th></th><th>Contrôle</th><th>Photo</th><th>Réponse</th><th>Score</th><th></th></tr></thead>';
const TABLE = `<table class="mq-tab">${ENTETE}<tbody>
  ${M('Produit', 5)}${L('Pain blanc — tête, croûte, cuisson', 'facultative', OK)}${L('Croissants — feuilletage, température', 'facultative', OK)}${L('Sablés et biscuits — fraîcheur', '—', OK)}${L('Tartes — aspect, fraîcheur', 'facultative', OK)}${L('Sandwiches — garniture, fraîcheur', '—', OK)}
  ${M('Hygiène', 5)}${L('Sol zone production propre', '—', OK)}${L('Frigo vitrine ≤ 4 °C (photo du thermomètre)', 'facultative', OK)}${L('Zone arrière et réserve', 'facultative', OK, { survol: 1 })}${L('Sanitaires, lave-mains, savon', '—', OK)}${L('Tenues, cheveux, gants', '—', OK)}
  ${M('Visuel', 3)}${L('Façade, enseigne, vitrine', 'facultative', OK)}${L('Intérieur, propreté visible, éclairage', 'facultative', OK)}${L('PLV et promotions du moment en place', '—', OK)}
  ${M('Planogramme', 3)}${L('Comptoir pains', 'facultative', '% conforme', { repX: 1 })}${L('Comptoir viennoiserie', 'facultative', '% conforme', { repX: 1 })}${L('Comptoir tartes et sablés', 'facultative', '% conforme', { repX: 1 })}
  ${M('Assortiment', 3)}${L('Références obligatoires toutes présentes en rayon', 'facultative', OK)}${L('Ruptures du jour — cause connue, parade en place', '—', OK)}${L('Étiquettes et prix conformes au référentiel', 'facultative', OK)}
</tbody></table>`;
const TYPE = `<div class="sva-ty-d mq"><h3><span>Régulière</span><button class="btn">Assistant du type</button></h3>${REGL}
  ${BARRE('19 · 5 modules')}${TABLE}
  <div class="mq-pied"><button class="btn btn--primary">Enregistrer le type</button><button class="btn">Désactiver</button></div>
  <div class="mq-note"><b>4 retirés</b> (Affichage des prix complet, module Mystery shopper) : ils sortent de la checklist « Visite · Régulière » n° 212 à l’enregistrement et restent dans TF Buddy.<a>Tout remettre</a></div></div>`;
const VIDE = `<div class="sva-ty-d mq"><h3><span>Régulière</span><button class="btn">Assistant du type</button></h3>${REGL}
  ${BARRE('0', true)}<table class="mq-tab">${ENTETE}<tbody><tr><td colspan="6" class="mq-vide" style="border:0"><b>Aucun contrôle</b>+ Tâche, + Checklist TF Buddy ou + Module pour reconstruire le type.</td></tr></tbody></table>
  <div class="mq-pied"><button class="btn btn--primary" disabled>Enregistrer le type</button><button class="btn">Désactiver</button></div>
  <div class="mq-note"><b>23 retirés</b> : rien n’est écrit tant que le type n’a pas au moins un contrôle. Pour ne plus utiliser ce type : Désactiver.<a>Tout remettre</a></div></div>`;

async function capture(nom, html) {
  const { b, p } = await ouvrir({ attendre: '.sva-barre' });
  await p.click('.sva-barre-seg button:has-text("Types de visite")');
  await p.waitForSelector('.sva-ty-d', { timeout: 30000 }); await p.waitForTimeout(500);
  await p.evaluate(({ css, html }) => {
    const s = document.createElement('style'); s.textContent = css; document.head.appendChild(s);
    document.querySelector('.sva-ty-d').outerHTML = html;
    // La liste des types comme au réel (Régulière au choix, 23 contrôles).
    const tr = [...document.querySelectorAll('.sva-ty-liste tbody tr')].find(t => t.textContent.includes('Régulière'));
    if (tr) { tr.classList.add('on'); tr.children[1].textContent = 'au choix'; }
  }, { css: CSS, html });
  await p.setViewportSize({ width: 1440, height: 2600 }); await p.waitForTimeout(400);
  await (await p.$('.sva-panneau')).screenshot({ path: OUT + nom }); console.log('· ' + nom);
  await b.close();
}
(async () => {
  await capture('apres-type.png', TYPE);
  await capture('apres-vide.png', VIDE);
})().catch(e => { console.error(e); process.exit(1); });
