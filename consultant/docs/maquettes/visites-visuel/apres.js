/* Franchisés › Visites, la MAQUETTE « après » (17/12/2026, LISEZMOI.md) : posée dans la vraie page du banc (banc.js), rail,
 * polices et couleurs du cockpit gardés ; seules la barre des onglets et la vue « À traiter » sont dessinées ici.
 * Régénérer : node consultant/docs/maquettes/visites-visuel/apres.js */
const { ouvrir, OUT } = require('./banc');

const CSS = `
.mq-barre{display:flex;align-items:center;gap:12px;margin:6px 0 14px}
.mq-seg{display:inline-flex;background:var(--chip);border-radius:8px;padding:3px;gap:2px}
.mq-seg button{border:0;background:none;font:inherit;font-size:14px;color:var(--muted-2);padding:7px 14px;border-radius:6px;cursor:pointer;white-space:nowrap}
.mq-seg button.on{background:#fff;color:var(--ink);box-shadow:var(--shadow-seg)}
.mq-seg button small{font-size:13px;color:var(--muted);margin-left:6px}
.mq-seg button small.ko{color:var(--stop)}
.mq-seg button.vis{color:var(--ink)}
.mq-seg button.vis .x{color:var(--muted);margin-left:8px}
.mq-esp{flex:1}
.mq-lu{font-size:13px;color:var(--muted)}
.mq-btn{border:1px solid var(--line);background:#fff;font:inherit;font-size:14px;color:var(--ink);padding:8px 14px;border-radius:8px}
.mq-btn.pri{background:var(--accent);border-color:var(--accent);color:#fff}
.mq-btn.pri.on{background:var(--accent-hover)}
.mq-carte{background:#fff;border:1px solid var(--line);border-radius:12px;padding:6px 22px 14px}
.mq-tab{width:100%;border-collapse:collapse;font-size:14px}
.mq-tab th{font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:var(--muted);font-weight:400;text-align:left;padding:14px 10px 10px;border-bottom:1px solid var(--line)}
.mq-tab td{padding:13px 10px;border-bottom:1px solid var(--row-line);color:var(--ink);vertical-align:middle}
.mq-tab tr.g td{background:var(--table-head);color:var(--muted-2);font-size:13px;padding:8px 10px}
.mq-tab tr.l:hover td{background:var(--table-head);cursor:pointer}
.mq-tab .pt{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:10px;vertical-align:1px}
.mq-tab .pt.vert{background:var(--green)}.mq-tab .pt.orange{background:var(--prize)}.mq-tab .pt.rouge{background:var(--stop)}
.mq-tab .mu{color:var(--muted)}.mq-tab .ko{color:var(--stop)}.mq-tab .ok{color:var(--green)}.mq-tab .at{color:var(--prize-ink)}
.mq-tab td.act{text-align:right;color:var(--accent);white-space:nowrap}
.mq-pied{font-size:13px;color:var(--muted);margin-top:12px}
`;

const barre = (sel, visite) => `<div class="mq-barre">
  <div class="mq-seg">
    <button class="${sel === 'traiter' ? 'on' : ''}">À traiter<small class="ko">6</small></button>
    ${visite ? `<button class="on vis">${visite}<span class="x">×</span></button>` : ''}
    <button>Points décidés<small>0</small></button>
    <button>Non signées<small>0</small></button>
    <button>Types de visite</button>
    <button>Contrôles</button>
  </div>
  <span class="mq-esp"></span>
  <span class="mq-lu">relu à 10:00</span><button class="mq-btn">Relire</button>
  <button class="mq-btn pri${sel === 'creer' ? ' on' : ''}">+ Créer une visite</button>
</div>`;

const L = (feu, mag, visite, etat, etatCl, ech, echCl, cons, act) =>
  `<tr class="l"><td><i class="pt ${feu}"></i>${mag}</td><td>${visite}</td><td class="${etatCl}">${etat}</td><td class="${echCl}">${ech}</td><td class="mu">${cons}</td><td class="act">${act} ›</td></tr>`;
const G = t => `<tr class="g"><td colspan="6">${t}</td></tr>`;
const TABLE = `<div class="mq-carte"><table class="mq-tab">
  <thead><tr><th>Magasin</th><th>Visite</th><th>Où elle en est</th><th>Échéance</th><th>Consultant</th><th></th></tr></thead><tbody>
  ${G('Rapports à adapter · 2')}
  ${L('orange', 'Magasin B', 'Régulière · mar 15/12', 'rapport à adapter', '', 'avant 16:00 aujourd’hui', 'ko', 'Consultant A', 'Adapter le rapport')}
  ${L('orange', 'Magasin A', 'Régulière · mer 16/12', 'rapport à adapter', '', 'avant ven 18/12 11:20', 'mu', 'Consultant A', 'Adapter le rapport')}
  ${G('Dossiers à préparer · 2')}
  ${L('rouge', 'Magasin D', 'Régulière · ven 18/12 09:30', 'dossier en retard', 'ko', 'visite demain', 'ko', 'Consultant A', 'Finir le dossier')}
  ${L('vert', 'Magasin E', 'Hygiène et qualité · mar 22/12 14:00', 'dossier à finir', '', 'visite dans 5 j', 'mu', 'Consultant A', 'Finir le dossier')}
  ${G('Sur la tablette · 2')}
  ${L('orange', 'Magasin F', 'Régulière · mar 15/12', 'pas encore faite', 'ko', 'prévue il y a 2 j', 'ko', 'Consultant A', 'Ouvrir')}
  ${L('vert', 'Magasin C', 'Régulière · aujourd’hui 09:30', 'en visite', 'ok', '—', 'mu', 'Consultant A', 'Ouvrir')}
  </tbody></table>
  <div class="mq-pied">La plus pressée d’abord. Une ligne ouverte devient un onglet dans la barre, fermé par ×.</div></div>`;

async function poser(p, sel, visite) {
  await p.evaluate(({ css, barre, table, sel }) => {
    if (!document.getElementById('mq-css')) { const s = document.createElement('style'); s.id = 'mq-css'; s.textContent = css; document.head.appendChild(s); }
    const ecran = document.querySelector('[data-screen="suivi-assistant"]');
    const ong = ecran.querySelector('.sva-onglets');
    const t = ecran.querySelector('.sva-tete');
    t.querySelector('.sva-tete-act').remove();
    if (sel === 'traiter') {
      t.querySelector('.sva-h1').textContent = 'À traiter';
      t.querySelector('.sva-chapo').textContent = 'Les visites qui attendent le bureau.';
      let n = ong.nextSibling; while (n) { const x = n.nextSibling; n.remove(); n = x; }
      ong.insertAdjacentHTML('afterend', table);
    } else {
      t.querySelector('.sva-chapo').textContent = 'En haut les étapes, dessous une seule à la fois ; à droite, la fiche de la visite.';
    }
    ong.outerHTML = barre;
  }, { css: CSS, barre: barre(sel, visite), table: TABLE, sel });
  await p.waitForTimeout(300);
}

(async () => {
  let { b, p } = await ouvrir();
  await poser(p, 'traiter');
  await p.screenshot({ path: OUT + 'apres-a-traiter.png' }); console.log('· apres-a-traiter.png');
  await b.close();
  ({ b, p } = await ouvrir());
  await poser(p, 'creer');
  await p.screenshot({ path: OUT + 'apres-creer.png' }); console.log('· apres-creer.png');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
