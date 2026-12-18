/* Maquette « Origine des demandes » (18/12/2026, Sam : « rajouter l'origine dans le tableau (formulaire, réunion visio…) »).
 * Le tableau est rendu par le CODE RÉEL du cockpit (helpdesk-vals.js, helpdesk-tpl.js, styles helpdesk.css) sur les
 * demandes lues au panel le 15/11/2026 (../helpdesk-franchises/donnees.json, lecture seule). Rien ne part : le client
 * d'API est remplacé (api-maquette.js). `?mode=avant` : l'écran tel qu'il est ; `?mode=apres` : la colonne Origine,
 * le filtre et le choix sur la fiche, ajoutés par cette page (rien n'est encore codé). */
import { valsHelpdesk } from '../../../public/assets/js/helpdesk-vals.js';
import { tplHelpdesk } from '../../../public/assets/js/helpdesk-tpl.js';

const MODE = new URLSearchParams(location.search).get('mode') === 'apres' ? 'apres' : 'avant';
const esc = s => String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const DOM = { strategy: 'Stratégie', product: 'Produit', operational_activities: 'Activités opérationnelles', sales: 'Ventes', app_development: 'Application', social_media: 'Réseaux sociaux', webshop_billing_vat_conflict: 'Webshop : n° de TVA en double' };
const ST = { NEW: 'Nouvelle', IN_PROGRESS: 'En cours', RESOLVED: 'Résolue', CLOSED: 'Fermée', CANCELLED: 'Annulée' };

/* L'origine : déduite (réunion du panel, formulaire du dashboard, demande du panel lui-même, sinon TF Buddy), ou choisie
 * à la main sur la fiche. ILLUSTRATION : les demandes 24, 22 et 20 sont rangées « Formulaire » et la 5 « Réunion visio »
 * (choisie) — le formulaire du dashboard est arrivé après cette lecture du 15/11. */
const ORIGINES = [['formulaire', 'Formulaire', 'form'], ['reunion_visio', 'Réunion visio', 'reu'], ['reunion', 'Réunion sur place', 'reu'],
  ['telephone', 'Téléphone', ''], ['email', 'E-mail', ''], ['visite', 'Visite', ''], ['tfbuddy', 'TF Buddy', ''], ['automatique', 'Automatique', '']];
const ILLUSTRATION = { 24: { cle: 'formulaire' }, 22: { cle: 'formulaire' }, 20: { cle: 'formulaire' }, 5: { cle: 'reunion_visio', par: 'Sam V.', le: '2026-05-19' } };
function origine(c){
  const ill = ILLUSTRATION[c.id];
  if (ill && ill.par) { return { cle: ill.cle, sous: 'choisie · ' + ill.par }; }
  if (ill) { return { cle: ill.cle, sous: 'dashboard' }; }
  if (c.area_key === 'webshop_billing_vat_conflict') { return { cle: 'automatique', sous: 'le panel' }; }
  if (c.meeting_title || c.meeting_date) { return { cle: 'reunion', sous: c.meeting_date ? 'du ' + c.meeting_date.slice(8, 10) + '/' + c.meeting_date.slice(5, 7) : '' }; }
  return { cle: 'tfbuddy', sous: 'saisie dans l’ERP' };
}

const donnees = await (await fetch('../helpdesk-franchises/donnees.json')).json();
const demandes = donnees.cas.slice().sort((a, b) => b.created_at.localeCompare(a.created_at)).map(c => ({
  id: c.id, ref: c.ref, domaine: c.area_key, domaineNom: DOM[c.area_key] || c.area_key, statut: c.status, statutNom: ST[c.status] || c.status,
  ouverte: ['NEW', 'IN_PROGRESS'].includes(c.status), titre: c.title.replace(/^ombreffe/, 'Sombreffe'), description: String(c.description || ''),
  shop: String(c.shop_id || ''), magasin: c.shop_name || '', demandeur: '', reponse: c.admin_reply || '', reponseLe: c.admin_reply_at,
  cree: c.created_at, maj: c.updated_at, consultant: c.consultant_name || '', consultantId: null, reunion: c.meeting_date, missions: [],
  echeance: null, relances: null, origine: origine(c) }));

const D = { demandes, domaines: DOM, statuts: ST, delais: [2, 5, 10, 30, 90], visites: {}, compte: 'admin', relances: null,
  source: 'maquette · demandes lues au panel le 15/11/2026, rien n’est écrit' };
window.MQ_LECTURES = { '/helpdesk/sms': { actif: true, fournisseur: true, destinataires: [{ nom: 'Sam', tel: '+48…' }, { nom: 'Pierre Boseret', tel: '+32…' }], relances: { actif: true, jours: 2 } },
  ['/helpdesk/demandes/5/consultants']: { consultants: [] } };

const app = { state: { hdData: { chargement: false, d: D }, hdSms: { chargement: false, d: window.MQ_LECTURES['/helpdesk/sms'] }, hdRc: { d: { ouvertes: 3 } }, hdSel: 5, hdCons: { 5: { consultants: [] } } },
  setState(p){ Object.assign(this.state, p); } };
const c = {};
valsHelpdesk(app, c);
const x = { esc, A: () => '', C: () => '', I: () => '' };
const racine = document.getElementById('mq');
racine.innerHTML = tplHelpdesk(c, x);

if (MODE === 'apres') {
  const nom = cle => (ORIGINES.find(o => o[0] === cle) || [])[1] || cle;
  const ton = cle => (ORIGINES.find(o => o[0] === cle) || [])[2] || '';
  const parRef = {}; demandes.forEach(d => { parRef[d.ref.replace('CASE-', '')] = d; });
  // La colonne, après « Réf. » : l'origine dans sa colonne de largeur fixe, d'où on la sait dessous.
  racine.querySelector('.hd-t thead tr th:nth-child(2)').insertAdjacentHTML('afterend', '<th class="g">Origine</th>');
  racine.querySelectorAll('.hd-t tbody tr').forEach(tr => {
    const d = parRef[tr.querySelector('.hd-ref').textContent.trim()];
    tr.children[1].insertAdjacentHTML('afterend', `<td class="g hd-orc"><span class="hd-or ${ton(d.origine.cle)}">${esc(nom(d.origine.cle))}</span><small>${esc(d.origine.sous)}</small></td>`);
  });
  // Le filtre, à côté des domaines et des magasins.
  const n = cle => demandes.filter(d => d.ouverte && d.origine.cle === cle).length;
  racine.querySelectorAll('.vt-fil select.vr-sel')[1].insertAdjacentHTML('afterend', `<select class="vr-sel"><option>Toutes les origines</option>${ORIGINES.filter(o => n(o[0])).map(o => `<option>${esc(o[1])} (${n(o[0])})</option>`).join('')}</select>`);
  // La fiche : l'origine se corrige (« Réunion visio » ne se devine pas), à côté du statut et du consultant.
  const F = demandes.find(d => d.id === 5);
  racine.querySelector('.hd-fiche .hd-grille').insertAdjacentHTML('afterend', `<div class="hd-grille"><label>Origine<select class="pp-in">${ORIGINES.map(o => `<option${o[0] === F.origine.cle ? ' selected' : ''}>${esc(o[1])}</option>`).join('')}</select><small>choisie par Sam V. · déduite : TF Buddy (saisie dans l’ERP)</small></label><label></label></div>`);
}
document.body.dataset.pret = '1';
