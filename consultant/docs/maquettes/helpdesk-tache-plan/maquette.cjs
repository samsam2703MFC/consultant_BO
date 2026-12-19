// Helpdesk › « + Nouvelle tâche » › « Dans le plan d'action » : la MAQUETTE (18/12/2026), sur le banc de
// ../helpdesk-nouvelle-tache/capturer-code.cjs. Avant : le vrai écran ; après : la case et l'échéance posées dans la page.
// node consultant/docs/maquettes/helpdesk-tache-plan/maquette.cjs
// (repris de) Helpdesk › « + Nouvelle tâche », le CODE (18/12/2026, « Coder avec les recos ») : les mêmes données d'exemple que la
// maquette (generer.cjs), le vrai écran, et les gestes faits à la souris (le bouton, les menus, la frappe, « Créer la
// tâche »). L'écriture est simulée : POST /helpdesk/taches ajoute la tâche à la liste comme le serveur la rendrait.
// node consultant/docs/maquettes/helpdesk-nouvelle-tache/capturer-code.cjs
// Ce qui suit vient de la maquette : l'AVANT est le vrai écran : le gabarit et les valeurs du cockpit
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
  '/helpdesk/consultants': { consultants: [{ id: 11, nom: 'Consultant A' }, { id: 12, nom: 'Consultant B' }], erreur: null, delais: [2, 5, 10, 30, 90] },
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
const appel = (attr, e) => { const el = e.target.closest('[' + attr + ']'); if (el && H[el.getAttribute(attr)]) { H[el.getAttribute(attr)](e); } };
document.addEventListener('click', e => appel('data-a', e));
document.addEventListener('change', e => appel('data-c', e));
document.addEventListener('input', e => appel('data-i', e));
rendre(); setTimeout(() => { rendre(); window.pret = true; }, 700);
</script></body></html>`;

// ---- Les gestes ------------------------------------------------------------------------------------------------------
const API = `const D = ${JSON.stringify(DATA)};
let n = 32;
export async function readOne(p) { return JSON.parse(JSON.stringify(D[p.split('?')[0]] || null)); }
export async function write(src, m, p, c) {
  window.ECRIT = (window.ECRIT || []).concat([[m, p, c]]);
  if (p !== '/helpdesk/taches') { return { ok: true }; }
  const mags = { 1: 'Magasin A', 2: 'Magasin B', 3: 'Magasin C', 4: 'Magasin D' }, doms = D['/helpdesk/demandes'].domaines;
  const id = n++, ech = new Date(Date.now() + c.jours * 864e5).toISOString().slice(0, 10), qui = c.pour === 'consultant' ? (c.qui === 12 ? 'Consultant B' : 'Consultant A') : 'le franchisé';
  D['/helpdesk/demandes'].demandes.unshift({ id, ref: 'CASE-20261218-' + id + 'F1', domaine: c.domaine, domaineNom: doms[c.domaine], statut: 'IN_PROGRESS', statutNom: 'En cours', ouverte: true,
    titre: c.titre, description: c.description, shop: c.shop, magasin: 'Atelier by - ' + mags[c.shop], demandeur: '', reponse: '', reponseLe: null, cree: new Date().toISOString().slice(0, 19).replace('T', ' '),
    maj: '', consultant: c.pour === 'consultant' ? qui : '', consultantId: null, reunion: null, missions: [], echeance: ech, delai: c.jours, enRetard: false, joursRestants: c.jours, urgent: false, relances: null,
    tache: { pour: c.pour, shop: c.shop, qui, quiId: c.qui, par: 'Consultant A', cree: new Date().toISOString().slice(0, 10), reponse: null, reponseLe: null } });
  return { ok: true, id, ref: 'CASE-20261218-' + id + 'F1', avertissement: 'Tâche créée pour ' + qui + ', avant le ' + ech.slice(8, 10) + '/' + ech.slice(5, 7) + '. SMS ' + (c.pour === 'consultant' ? 'à ' + qui : 'au franchisé') + '.' };
}`;


const CSS_MQ = `.hd-fiche .hd-nt-plan{display:flex;flex-direction:row;align-items:center;gap:10px;margin:12px 0 2px;font-size:13px;cursor:pointer}
.hd-nt-plan input{accent-color:var(--accent,#8D1D2C);width:16px;height:16px;margin:0}
.hd-nt-plan small{color:var(--color-text-muted,#8a8076);font-size:12px}`;
const seg = (lib, l, on) => `<div class="hd-seg"><span>${lib}</span>${l.map(o => `<button class="${o === on ? 'on' : ''}">${o}</button>`).join('')}</div>`;
const apres = (coche) => `<div class="hd-nt-plan"><input type="checkbox"${coche ? ' checked' : ''}><span>Dans le plan d’action</span>${coche ? '' : '<small>du magasin, avec une échéance</small>'}</div>
  <div class="hd-delai">${coche ? seg('Échéance', ['7 j', '14 j', '30 j', '60 j', '90 j'], '14 j') + '<small>à faire avant le ' + AV14 + ' · une action du plan de Magasin B, pour le franchisé</small>'
    : seg('Date limite', ['2 j', '5 j', '10 j', '30 j', '90 j'], '10 j') + '<small>à faire avant le ' + AV10 + '</small>'}</div>`;
const dmj = n => { const d = new Date(auj); d.setDate(d.getDate() + n); return String(d.getDate()).padStart(2, '0') + '/' + String(d.getMonth() + 1).padStart(2, '0'); };
const AV10 = dmj(10), AV14 = dmj(14);
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1536, height: 1000 }, deviceScaleFactor: 2 });
  await p.route('http://banc/**', r => {
    const u = r.request().url();
    if (u.endsWith('/page.html')) { return r.fulfill({ contentType: 'text/html', body: page0() }); }
    if (u.endsWith('/assets/js/api.js')) { return r.fulfill({ contentType: 'text/javascript', body: API }); }
    const f = fichier(u);
    return f ? r.fulfill({ path: f, contentType: TYPES[path.extname(f)] || 'application/octet-stream' }) : r.fulfill({ status: 404, body: '' });
  });
  const cliche = async nom => {
    await p.waitForTimeout(250);
    const el = await p.$('aside.hd-fiche');
    await el.screenshot({ path: path.join(ICI, nom + '.png') }); console.log('· ' + nom);
  };
  const choisir = async (lib, val) => { await p.locator('aside.hd-fiche label', { hasText: lib }).locator('select').first().selectOption(val); await p.waitForTimeout(80); };
  await p.goto('http://banc/page.html');
  await p.waitForFunction(() => window.pret);
  await p.getByRole('button', { name: '+ Nouvelle tâche' }).click();
  await p.waitForTimeout(300);
  await p.locator('aside.hd-fiche .hd-seg button', { hasText: 'Le franchisé' }).click();
  await choisir('Magasin', '2'); await choisir('Le sujet', 'social_media');
  await p.locator('#hd-nt-titre').fill('Envoyer 6 photos des quiches grand format');
  await p.locator('#hd-nt-desc').fill('Pour le post de la semaine prochaine : 6 photos des quiches grand format, sur le comptoir, à la lumière du jour.');
  await p.locator('aside.hd-fiche .hd-delai button', { hasText: '10 j' }).click();
  await cliche('avant');
  for (const [nom, coche] of [['apres-1-non-coche', false], ['apres-2-coche', true]]) {
    await p.evaluate(({ css, html }) => {
      if (!document.getElementById('mq')) { const s = document.createElement('style'); s.id = 'mq'; s.textContent = css; document.head.appendChild(s); }
      const d = document.querySelector('aside.hd-fiche .hd-delai'); const w = document.createElement('div'); w.className = 'mq-plan'; w.innerHTML = html;
      const old = document.querySelector('aside.hd-fiche .mq-plan'); if (old) { old.replaceWith(w); } else { d.replaceWith(w); }
    }, { css: CSS_MQ, html: apres(coche) });
    await cliche(nom);
  }
  await b.close();
})();
