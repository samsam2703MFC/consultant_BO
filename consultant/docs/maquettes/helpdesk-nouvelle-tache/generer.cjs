// Helpdesk › « + Nouvelle tâche » (18/12/2026, Sam : « je dois aussi pouvoir moi-même rajouter une tâche au helpdesk vers
// un autre consultant ou franchisé »). L'AVANT est le vrai écran : le gabarit et les valeurs du cockpit
// (consultant/public/assets/js/helpdesk-tpl.js, helpdesk-vals.js) et ses feuilles, servis par Playwright sans serveur,
// l'API simulée. L'APRÈS ne change que ce que la maquette propose, posé dans la page avec les classes de l'écran.
// Données : des EXEMPLES (Magasin A…D, Consultant A et B, Franchisé A, les demandes). Rien n'est lu ni écrit en ligne.
// node consultant/docs/maquettes/helpdesk-nouvelle-tache/generer.cjs
const { chromium } = require('playwright');
const fs = require('fs'), path = require('path');
const ICI = __dirname, RACINE = path.resolve(ICI, '../../../..');
const PUBLICS = ['shared/public', 'consultant/public', 'panel/public', 'formation/public', 'marketing/public'];

const auj = new Date(), j = n => { const d = new Date(auj); d.setDate(d.getDate() - n); return d.toISOString().slice(0, 10) + ' 09:' + String(10 + n).slice(-2) + ':00'; };
const ech = n => { const d = new Date(auj); d.setDate(d.getDate() + n); return d.toISOString().slice(0, 10); };
const dem = (id, ref, dom, domNom, st, titre, desc, shop, mag, cons, age, extra) => Object.assign({ id, ref, domaine: dom, domaineNom: domNom, statut: st,
  statutNom: { NEW: 'Nouvelle', IN_PROGRESS: 'En cours', RESOLVED: 'Résolue' }[st], ouverte: st !== 'RESOLVED', titre, description: desc, shop, magasin: 'Atelier by - ' + mag,
  demandeur: 'Franchisé ' + mag.slice(-1), reponse: '', reponseLe: null, cree: j(age), maj: j(age), consultant: cons, consultantId: null, reunion: null, missions: [],
  echeance: null, delai: null, enRetard: false, joursRestants: null, urgent: false, relances: null }, extra || {});
const DEMANDES = [
  dem(31, 'CASE-20261217-4A1C2', 'product', 'Produit', 'NEW', 'Bûches : il manque la fiche de la bûche praliné', 'La fiche technique de la bûche praliné n’est pas dans le manuel ; l’équipe ne sait pas quelle crème utiliser.', '3', 'Magasin C', '', 1),
  dem(30, 'CASE-20261216-77B0E', 'app_development', 'Application', 'IN_PROGRESS', 'La tablette ne montre plus les tâches du soir', 'Depuis lundi, la checklist de fermeture est vide sur la tablette du comptoir.', '1', 'Magasin A', 'Consultant A', 2,
    { echeance: ech(3), delai: 5, joursRestants: 3 }),
  dem(29, 'CASE-20261215-0C9D4', 'social_media', 'Réseaux sociaux', 'NEW', 'Photos des quiches pour Facebook', 'Pouvez-vous nous envoyer des photos des quiches grand format pour un post ?', '2', 'Magasin B', '', 3),
  dem(28, 'CASE-20261212-E21F8', 'operational_activities', 'Activités opérationnelles', 'IN_PROGRESS', 'Frigo du comptoir à 7 °C', 'Le frigo vitrine monte à 7 °C l’après-midi.', '4', 'Magasin D', 'Consultant B', 6,
    { echeance: ech(-1), delai: 5, enRetard: true, joursRestants: -1, reponse: 'Le frigoriste passe jeudi.', reponseLe: j(4) }),
  dem(27, 'CASE-20261209-5B6A0', 'sales', 'Ventes', 'RESOLVED', 'Prix de la galette 6 parts', 'Quel prix pour la galette 6 parts cette année ?', '1', 'Magasin A', 'Consultant A', 9,
    { reponse: 'Le prix du réseau est dans Produits › Tarifs.', reponseLe: j(8) }),
];
const DATA = { '/helpdesk/demandes': { demandes: DEMANDES, domaines: { strategy: 'Stratégie', product: 'Produit', operational_activities: 'Activités opérationnelles', sales: 'Ventes', app_development: 'Application', social_media: 'Réseaux sociaux' },
    statuts: { NEW: 'Nouvelle', IN_PROGRESS: 'En cours', RESOLVED: 'Résolue', CLOSED: 'Fermée', CANCELLED: 'Annulée' }, delais: [2, 5, 10, 30, 90], relances: null,
    visites: { 3: [{ id: 501, le: ech(6), statut: 'planifiee', consultant: 'Consultant A', type: 'reguliere' }] },
    magasins: [{ id: '1', nom: 'Magasin A' }, { id: '2', nom: 'Magasin B' }, { id: '3', nom: 'Magasin C' }, { id: '4', nom: 'Magasin D' }], compte: 'admin', lu: new Date().toISOString(),
    source: 'helpdesk du panel : GET /cases (compte administrateur du cockpit) · missions : visites du cockpit (con_visite, con_consultant_tache)' },
  '/helpdesk/sms': { actif: true, fournisseur: true, franchise: true, destinataires: [{ nom: 'Consultant A', tel: '+32470000001', consultant: 'Consultant A' }, { nom: 'Consultant B', tel: '+32470000002', consultant: 'Consultant B' }],
    relances: { actif: true, jours: 2, heure: '09:00', ouvres: true, quelles: 'sans_reponse', aQui: 'consultant', regrouper: true, plafond: 5 }, dernier: null, derniereRelance: null },
  '/helpdesk/demandes/31/consultants': { consultants: [{ id: 11, nom: 'Consultant A' }, { id: 12, nom: 'Consultant B' }] },
};

const fichier = u => { const p = new URL(u).pathname; return PUBLICS.map(b => path.join(RACINE, b, p)).find(f => fs.existsSync(f)); };
const TYPES = { '.js': 'text/javascript', '.css': 'text/css', '.png': 'image/png', '.svg': 'image/svg+xml', '.otf': 'font/otf', '.woff2': 'font/woff2', '.woff': 'font/woff', '.ttf': 'font/ttf' };
const CSS = ['assets/ds/global.css', 'assets/css/app.css', 'assets/css/verification.css', 'assets/css/produit-parametrage.css', 'assets/css/helpdesk.css'];
const page0 = () => `<!doctype html><html lang="fr"><head><meta charset="utf-8">${CSS.map(c => `<link rel="stylesheet" href="/${c}">`).join('')}
<style>body{background:#f2f2f7;padding:24px 28px;margin:0;width:1480px}</style></head><body><div id="ecran"></div>
<script type="module">
import { valsHelpdesk } from '/assets/js/helpdesk-vals.js';
import { tplHelpdesk } from '/assets/js/helpdesk-tpl.js';
const H = []; const reg = fn => (H.push(fn), H.length - 1);
const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const x = { esc, A: fn => 'data-a="' + reg(fn) + '"', C: fn => 'data-c="' + reg(fn) + '"', I: fn => 'data-i="' + reg(fn) + '"' };
const app = { state: { hdSel: 31 }, source: 'api', setState(p) { Object.assign(this.state, p); rendre(); } };
function rendre() { H.length = 0; const c = {}; valsHelpdesk(app, c); document.getElementById('ecran').innerHTML = tplHelpdesk(c, x); }
rendre(); setTimeout(() => { rendre(); window.pret = true; }, 700);
</script></body></html>`;

// ---- L'après : ce que la maquette propose, et seulement cela -------------------------------------------------------
function apres(cas) {
  const $ = s => document.querySelector(s);
  // 1. « + Nouvelle tâche » dans la barre, avant Relire.
  const relire = [...document.querySelectorAll('.vt-fil .vr-btn')].pop();
  const nt = document.createElement('button'); nt.className = 'vr-btn'; nt.textContent = '+ Nouvelle tâche';
  relire.parentNode.insertBefore(nt, relire);
  // 2. Le filtre « Tâches du bureau ».
  const chips = $('.hd-chips');
  const ch = document.createElement('button'); ch.innerHTML = 'Tâches du bureau <b>' + (cas === 'liste' ? 2 : 0) + '</b>'; chips.appendChild(ch);
  const seg = (lib, opts, on) => `<div class="hd-seg"><span>${lib}</span>${opts.map((o, i) => `<button class="${i === on ? 'on' : ''}">${o}</button>`).join('')}</div>`;
  const sel = (lib, val, note) => `<label>${lib}<select class="pp-in"><option>${val}</option></select>${note ? `<small>${note}</small>` : ''}</label>`;
  const formulaire = (pour) => `<aside class="vr-card hd-fiche"><div class="hd-ft"><div><h3>Nouvelle tâche</h3><small>créée par vous · elle entre dans le helpdesk comme une demande</small></div></div>
    <div style="margin-top:12px">${seg('Pour', ['Un consultant', 'Le franchisé'], pour === 'consultant' ? 0 : 1)}</div>
    <div class="hd-grille">${sel('Magasin', pour === 'consultant' ? 'Magasin C' : 'Magasin B')}
      ${pour === 'consultant' ? sel('Qui', 'Consultant B', 'reçoit un SMS ; la tâche est dans sa liste') : sel('Qui', 'Franchisé B', 'le franchisé du magasin')}</div>
    <div class="hd-grille">${sel('Le sujet', pour === 'consultant' ? 'Produit' : 'Réseaux sociaux')}<label>&nbsp;</label></div>
    <label>Le titre<input class="pp-in" value="${pour === 'consultant' ? 'Vérifier la bûche praliné au labo' : 'Envoyer 6 photos des quiches grand format'}"></label>
    <label>La tâche<textarea class="pp-in" rows="4">${pour === 'consultant' ? 'À la visite de lundi : goûter la bûche praliné, vérifier la crème utilisée et la fiche technique avec l’équipe.' : 'Pour le post de la semaine prochaine : 6 photos des quiches grand format, sur le comptoir, à la lumière du jour.'}</textarea></label>
    <label>Photos <small>4 au plus</small><div><button class="mko-pied-btn">+ Ajouter une photo</button></div></label>
    <div class="hd-delai">${seg('Date limite', ['2 j', '5 j', '10 j', '30 j', '90 j'], pour === 'consultant' ? 1 : 2)}<small>à faire avant le ${pour === 'consultant' ? '23/12' : '28/12'}</small></div>
    <div class="vr-mu" style="margin:6px 0 10px;font-size:11.5px;line-height:1.45">${pour === 'consultant'
      ? 'Consultant B la voit ici, à son nom, et reçoit un SMS. Le magasin ne la voit pas.'
      : 'Franchisé B la voit dans son dashboard (Se former et aide › Assistance › Mes demandes, « du bureau ») et reçoit un SMS.'}</div>
    <div class="hd-act"><span class="vr-sp"></span><button class="rc-btn gris">Annuler</button><button class="rc-btn ok">Créer la tâche</button></div></aside>`;
  if (cas === 'consultant' || cas === 'franchise') {
    const a = $('.hd-fiche'); a.outerHTML = formulaire(cas);
    document.querySelectorAll('.hd-t thead th')[4].textContent = 'Qui';
    nt.classList.add('on'); nt.style.borderColor = 'var(--color-primary)'; nt.style.color = 'var(--color-primary)';
    document.querySelectorAll('.hd-t tbody tr').forEach(tr => tr.classList.remove('hd-on'));
    return;
  }
  // 3. La liste après : deux tâches créées par le bureau, en tête.
  const tb = $('.hd-t tbody');
  const ligne = (ref, mag, dom, titre, extrait, pour, cons, echeance) => {
    const tr = tb.rows[0].cloneNode(true); tr.classList.remove('hd-on');
    tr.cells[1].innerHTML = `<span class="hd-ref">${ref}</span><small>aujourd’hui</small>`;
    tr.cells[2].innerHTML = `${mag}<small><span class="hd-dom">${dom}</span></small>`;
    tr.cells[0].className = 'hd-lis att';
    tr.cells[3].innerHTML = `<b>${titre}</b><small>${extrait}</small><small style="color:var(--color-text-muted)">tâche du bureau, de Consultant A</small>`;
    tr.cells[4].textContent = cons;
    tr.cells[5].innerHTML = '<span class="hd-st att">En cours</span>';
    tr.cells[6].innerHTML = `<span>${echeance}</span><small>dans ${echeance === '23/12' ? 5 : 10} j</small>`; tr.cells[6].className = 'hd-ech';
    tr.cells[7].innerHTML = ''; tr.cells[8].textContent = '0 j'; tr.cells[8].className = '';
    return tr;
  };
  tb.insertBefore(ligne('20261218-A90F1', 'Magasin B', 'Réseaux sociaux', 'Envoyer 6 photos des quiches grand format', 'Pour le post de la semaine prochaine : 6 photos des quiches grand format…', 'le franchisé', 'Franchisé B', '28/12'), tb.rows[0]);
  // Les comptes suivent : deux ouvertes et en cours de plus ; la colonne « Consultant » devient « Qui ».
  const kv = [...document.querySelectorAll('.vm-kpi .v')]; kv[0].textContent = '6';
  document.querySelectorAll('.hd-chips button').forEach(b => { const n = b.querySelector('b'); const t = b.firstChild.textContent.trim();
    if (t === 'Ouvertes') { n.textContent = '6'; } if (t === 'En cours') { n.textContent = '4'; } if (t === 'Toutes') { n.textContent = '7'; } });
  document.querySelectorAll('.hd-onglets small')[0].textContent = '6 ouvertes';
  document.querySelectorAll('.hd-t thead th')[4].textContent = 'Qui';
  tb.insertBefore(ligne('20261218-3C7D2', 'Magasin C', 'Produit', 'Vérifier la bûche praliné au labo', 'À la visite de lundi : goûter la bûche praliné, vérifier la crème utilisée…', 'Consultant B', 'Consultant B', '23/12'), tb.rows[0]);
}

(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1536, height: 1000 }, deviceScaleFactor: 2 });
  await p.route('http://banc/**', r => {
    const u = r.request().url();
    if (u.endsWith('/page.html')) { return r.fulfill({ contentType: 'text/html', body: page0() }); }
    if (u.endsWith('/assets/js/api.js')) {
      return r.fulfill({ contentType: 'text/javascript', body: `const D = ${JSON.stringify(DATA)};
        export async function readOne(p) { return D[p.split('?')[0]] || null; }
        export async function write() { return { ok: true }; }` });
    }
    const f = fichier(u);
    return f ? r.fulfill({ path: f, contentType: TYPES[path.extname(f)] || 'application/octet-stream' }) : r.fulfill({ status: 404, body: '' });
  });
  const vue = async (nom, cas) => {
    await p.goto('http://banc/page.html');
    await p.waitForFunction(() => window.pret);
    if (cas) { await p.evaluate(apres, cas); await p.waitForTimeout(200); }
    const haut = await p.evaluate(() => { const c = document.querySelector('.hd-cols'); return c ? c.getBoundingClientRect().bottom + 12 : 900; });
    await p.screenshot({ path: path.join(ICI, nom + '.png'), clip: { x: 0, y: 0, width: 1536, height: Math.ceil(haut) } });
  };
  await vue('avant', null);
  await vue('apres-1-consultant', 'consultant');
  await vue('apres-2-franchise', 'franchise');
  await vue('apres-3-liste', 'liste');
  await b.close();
})();
