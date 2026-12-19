// Helpdesk › « + Nouvelle tâche », le CODE (18/12/2026, « Coder avec les recos ») : les mêmes données d'exemple que la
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
  '/helpdesk/consultants': { consultants: [{ id: 11, nom: 'Consultant A' }, { id: 12, nom: 'Consultant B' }], erreur: null, delais: [2, 5, 10, 30, 90], delaisPlan: [7, 14, 30, 60, 90] },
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
    const haut = await p.evaluate(() => { const c = document.querySelector('.hd-cols'); return c ? c.getBoundingClientRect().bottom + 12 : 900; });
    await p.screenshot({ path: path.join(ICI, nom + '.png'), clip: { x: 0, y: 0, width: 1536, height: Math.ceil(haut) } });
  };
  const choisir = async (lib, val) => { await p.locator('aside.hd-fiche label', { hasText: lib }).locator('select').first().selectOption(val); await p.waitForTimeout(80); };
  const verifie = (nom, ok) => { console.log((ok ? '  ok  ' : '  KO  ') + nom); if (!ok) { process.exitCode = 1; } };
  await p.goto('http://banc/page.html');
  await p.waitForFunction(() => window.pret);
  verifie('la colonne s’appelle « Qui » (après Origine)', (await p.locator('.hd-t thead th').nth(5).textContent()) === 'Qui');
  await p.getByRole('button', { name: '+ Nouvelle tâche' }).click();
  await p.waitForTimeout(300);
  await choisir('Magasin', '3'); await choisir('Qui', '12'); await choisir('Le sujet', 'product');
  await p.locator('#hd-nt-titre').fill('Vérifier la bûche praliné au labo');
  await p.locator('#hd-nt-desc').fill('À la visite de lundi : goûter la bûche praliné, vérifier la crème utilisée et la fiche technique avec l’équipe.');
  await cliche('code-1-consultant');
  verifie('le formulaire dit que le magasin ne la voit pas', (await p.locator('.hd-nt-note').textContent()).includes('Le magasin ne la voit pas'));
  verifie('pour un consultant, « Dans le plan d’action » est grisée', await p.locator('aside.hd-fiche .hd-nt-plan input').isDisabled());
  await p.locator('aside.hd-fiche .hd-seg button', { hasText: 'Le franchisé' }).click();
  await choisir('Magasin', '2'); await choisir('Le sujet', 'social_media');
  await p.locator('#hd-nt-titre').fill('Envoyer 6 photos des quiches grand format');
  await p.locator('#hd-nt-desc').fill('Pour le post de la semaine prochaine : 6 photos des quiches grand format, sur le comptoir, à la lumière du jour.');
  await p.locator('aside.hd-fiche .hd-delai button', { hasText: '10 j' }).click();
  await cliche('code-2-franchise');
  await p.getByRole('button', { name: 'Créer la tâche' }).click();
  await p.waitForTimeout(400);
  const e = await p.evaluate(() => window.ECRIT);
  verifie('POST /helpdesk/taches avec pour, magasin, sujet, titre, délai', e.length === 1 && e[0][1] === '/helpdesk/taches' && e[0][2].pour === 'franchise' && e[0][2].shop === '2' && e[0][2].jours === 10 && e[0][2].qui === null);
  // Une seconde, pour le consultant, puis la liste des tâches du bureau.
  await p.getByRole('button', { name: '+ Nouvelle tâche' }).click(); await p.waitForTimeout(300);
  await choisir('Magasin', '3'); await choisir('Qui', '12'); await choisir('Le sujet', 'product');
  await p.locator('#hd-nt-titre').fill('Vérifier la bûche praliné au labo');
  await p.locator('#hd-nt-desc').fill('À la visite de lundi : goûter la bûche praliné, vérifier la crème utilisée et la fiche technique avec l’équipe.');
  await p.getByRole('button', { name: 'Créer la tâche' }).click(); await p.waitForTimeout(400);
  verifie('la liste filtrée sur « Tâches du bureau » : les deux', (await p.locator('.hd-t tbody tr').count()) === 2);
  verifie('la ligne dit « tâche du bureau, de … »', (await p.locator('.hd-t small.hd-dubureau').first().textContent()).startsWith('tâche du bureau, de'));
  await cliche('code-3-liste');
  // « Dans le plan d'action » (18/12/2026) : pour le franchisé, l'échéance 7 à 90 jours, 14 par défaut.
  await p.getByRole('button', { name: '+ Nouvelle tâche' }).click(); await p.waitForTimeout(300);
  await p.locator('aside.hd-fiche .hd-seg button', { hasText: 'Le franchisé' }).click();
  await choisir('Magasin', '2'); await choisir('Le sujet', 'product');
  await p.locator('#hd-nt-titre').fill('Repeindre la vitrine');
  await p.locator('#hd-nt-desc').fill('Le blanc s’écaille à gauche de la porte.');
  verifie('la case, décochée : la date limite de toujours', !(await p.locator('aside.hd-fiche .hd-nt-plan input').isChecked()) && (await p.locator('aside.hd-fiche .hd-delai .hd-seg span').textContent()) === 'Date limite');
  await p.locator('aside.hd-fiche .hd-nt-plan input').check(); await p.waitForTimeout(200);
  const segs = await p.locator('aside.hd-fiche .hd-delai .hd-seg button').allTextContents();
  verifie('cochée : « Échéance » 7, 14, 30, 60, 90 j, 14 j choisi', (await p.locator('aside.hd-fiche .hd-delai .hd-seg span').textContent()) === 'Échéance' && segs.join(',') === '7 j,14 j,30 j,60 j,90 j'
    && (await p.locator('aside.hd-fiche .hd-delai .hd-seg button.on').textContent()) === '14 j');
  verifie('la note dit l’action du plan', (await p.locator('aside.hd-fiche .hd-delai small').textContent()).includes('une action du plan de Magasin B, pour le franchisé'));
  await cliche('code-4-plan');
  await p.getByRole('button', { name: 'Créer la tâche' }).click(); await p.waitForTimeout(400);
  const e2 = (await p.evaluate(() => window.ECRIT)).filter(x => x[1] === '/helpdesk/taches').pop() || [];
  verifie('POST /helpdesk/taches avec plan et l’échéance', e2[2] && e2[2].plan === true && e2[2].jours === 14 && e2[2].pour === 'franchise');
  await b.close();
})();
