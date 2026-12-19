/* Cockpit CEO — Franchisés › Accès & usage (18/12/2026, maquette docs/maquettes/acces-dashboard-magasin, validée :
 * « Valider et coder »). Sam : « une page où je peux vérifier les inputs nécessaires et indispensables (mail,
 * téléphone…), le nombre de minutes par jour loggé (l'utilisation du dashboard par le franchisé) ».
 * Deux onglets :
 *   Usage                les minutes du dashboard par magasin (7, 30 ou 90 jours), la dernière connexion, les sessions
 *                        ouvertes ; un magasin s'ouvre dans un tiroir : ses connexions, ses pages, « Fermer ses sessions » ;
 *   Données à compléter  ce qui manque à chaque magasin (fiche TF Buddy, GSM des Alertes SMS) ; une fiche pas lue se dit
 *                        « pas lu », jamais « vide ».
 * Et le réglage « Exiger la connexion des magasins » (téléphone, PIN et code SMS, 24 h).
 * Serveur : consultant/src/acces_usage.php. Gabarit : acces-usage-tpl.js. Style : acces-usage.css (acu-). */
import { readOne, write } from './api.js';

const JOURS_SEM = ['di', 'lu', 'ma', 'me', 'je', 've', 'sa'];
const nf = n => n == null || isNaN(n) ? '—' : Number(n).toLocaleString('fr-BE', { maximumFractionDigits: 0 }).replace(/[  ]/g, ' ');
const pl = (n, mot) => n + ' ' + mot + (n > 1 ? 's' : '');
/** « 2026-12-18 09:14:00 » → « 18/12 09:14 » ; aujourd'hui → « aujourd’hui 09:14 ». */
function quand(s){
  if (!s) { return ''; }
  const t = String(s), d = new Date(), auj = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  const h = t.slice(11, 16);
  return (t.slice(0, 10) === auj ? 'aujourd’hui' : t.slice(8, 10) + '/' + t.slice(5, 7)) + (h ? ' ' + h : '');
}
/** Des minutes lisibles : « 45 min », « 2 h 05 ». */
function duree(m){
  m = Math.round(+m || 0);
  if (m < 60) { return m + ' min'; }
  return Math.floor(m / 60) + ' h ' + String(m % 60).padStart(2, '0');
}
/** La couleur d'une moyenne par jour : vert à 20 minutes et plus, orange sous 10, bordeaux à 0. */
const clsMoy = m => m <= 0 ? 'ko' : (m < 10 ? 'att' : (m >= 20 ? 'ok' : ''));
const PAGES = { accueil: 'Accueil', ops: 'Opérationnel', equipe: 'Mon équipe', tresorerie: 'Trésorerie', taches: 'Tâches', morts: 'Temps morts',
  annee: 'Année', mois: 'Mois', semaine: 'Semaine', jour: 'Jour', reclamation: 'Réclamations', reglages: 'Réglages', qr: 'QR codes',
  fidelite: 'Fidélité', mails: 'Boîte mail', boite: 'Boîte mail', coffre: 'Coffre-fort', social: 'Réseaux sociaux', promos: 'Promotions',
  concurrence: 'Concurrence', assistant: 'Assistant IA', bon: 'Bon de commande', cartes: 'Cartes de visite', fn: 'Fonctions', graphe: 'Graphique' };
/** Le nom lisible d'une page du dashboard (le paramètre ?vue=). */
const nomPage = p => PAGES[p || 'accueil'] || String(p).replace(/[-_]/g, ' ').replace(/^./, c => c.toUpperCase());

function charger(app, force){
  const S = app.state, n = S.acuP || 7, L = S.acuL;
  if (!force && L && (L.chargement || (L.d && L.n === n))) { return; }
  app.setState({ acuL: { chargement: true, d: L ? L.d : null, n } });
  readOne('/franchises/acces-usage?jours=' + n).then(d => app.setState({ acuL: { chargement: false, d: d || { error: 'injoignable' }, n } }));
}

function chargerDonnees(app, force){
  const L = app.state.acuD;
  if (!force && L && (L.chargement || L.d)) { return; }
  app.setState({ acuD: { chargement: true, d: L ? L.d : null } });
  readOne('/franchises/acces-usage/donnees').then(d => app.setState({ acuD: { chargement: false, d: d || { error: 'injoignable' } } }));
}

function ouvrirMagasin(app, shop){
  const n = app.state.acuP || 7;
  app.setState({ acuM: { shop: String(shop), chargement: true, d: null }, acuMsg: null });
  readOne('/franchises/acces-usage/magasin?shop=' + encodeURIComponent(shop) + '&jours=' + n).then(d => {
    const M = app.state.acuM;
    if (M && M.shop === String(shop)) { app.setState({ acuM: { shop: String(shop), chargement: false, d: d || { error: 'injoignable' } } }); }
  });
}

/** Une écriture à la fois ; son message ; puis tout se relit. */
function envoyer(app, cle, methode, chemin, corps, fin){
  if (app.state.acuEnvoi) { return; }
  app.setState({ acuEnvoi: cle, acuMsg: null });
  write(app.source || 'api', methode, chemin, corps).then(r => {
    const ok = !!(r && r.ok);
    app.setState({ acuEnvoi: null, acuMsg: ok ? null : { cls: 'ko', txt: (r && r.error) || 'Le serveur du cockpit n’a pas répondu : rien n’est changé.' } });
    if (ok && fin) { fin(r); }
    charger(app, true);
  });
}

/* --- l'usage ------------------------------------------------------------------------------------------------------ */

function valsUsage(app, D, v){
  const S = app.state, n = D.periode || 7, jours = D.jours || [];
  const parJour = n === 7;
  v.cols = parJour ? jours.map(j => { const d = new Date(j + 'T12:00:00'); return JOURS_SEM[d.getDay()] + ' ' + j.slice(8, 10); }) : [];
  const M = (D.magasins || []).slice().sort((a, b) => (b.total - a.total) || String(a.nom).localeCompare(String(b.nom), 'fr'));
  v.lignes = M.map(m => ({
    nom: m.nom,
    jours: parJour ? jours.map(j => { const x = (m.minutes || {})[j] || 0; return { txt: x ? String(x) : '·', cls: x ? '' : 'faible' }; }) : [],
    total: duree(m.total), moyenne: m.moyenne + ' min', moyCls: clsMoy(m.moyenne),
    actifs: m.joursActifs + ' / ' + n,
    derniere: m.derniere ? quand(m.derniere) : 'jamais', derCls: m.derniere ? '' : 'faible',
    ouvertes: m.ouvertes ? String(m.ouvertes) : '—', ouvCls: m.ouvertes ? '' : 'faible',
    refus: m.refus ? m.refus + ' refus' : '',
    ouvrir: () => ouvrirMagasin(app, m.id)
  }));
  const tot = M.reduce((s, m) => s + (m.total || 0), 0);
  v.total = { total: duree(tot), moyenne: M.length ? Math.round(tot / M.length / n) + ' min' : '—',
    actifs: M.filter(m => m.joursActifs > 0).length + ' / ' + M.length + ' magasins',
    jours: parJour ? jours.map(j => String(M.reduce((s, m) => s + ((m.minutes || {})[j] || 0), 0))) : [] };
  // Les pages les plus ouvertes, tout le réseau.
  const pages = {};
  M.forEach(m => (m.pages || []).forEach(p => { pages[p.page] = (pages[p.page] || 0) + p.minutes; }));
  const top = Object.keys(pages).map(k => ({ nom: nomPage(k), min: pages[k] })).sort((a, b) => b.min - a.min).slice(0, 6);
  const max = top.length ? top[0].min : 0;
  v.pages = top.map(p => ({ nom: p.nom, txt: duree(p.min), pc: max ? Math.round(p.min * 100 / max) : 0 }));
  v.refusSans = D.refusSansMagasin ? pl(D.refusSansMagasin, 'tentative') + ' refusée' + (D.refusSansMagasin > 1 ? 's' : '') + ' sans magasin reconnu (numéro inconnu, compte sans magasin du réseau).' : '';
  v.periodes = [7, 30, 90].map(p => ({ nom: p + ' jours', on: p === n, choisir: () => { app.setState({ acuP: p, acuM: null }); } }));
  v.ouvert = S.acuM ? valsTiroir(app, S.acuM) : null;
}

function valsTiroir(app, M){
  const S = app.state, occupe = !!S.acuEnvoi;
  const base = { nom: '', fermer: () => app.setState({ acuM: null, acuMsg: null }), chargement: !!M.chargement };
  if (M.chargement) { return base; }
  const d = M.d || {};
  if (d.error) { return Object.assign(base, { erreur: d.error === 'injoignable' ? 'Le serveur du cockpit n’a pas répondu.' : d.error }); }
  const cx = d.connexions || [], actives = cx.filter(c => c.active).length;
  const max = (d.pages || []).reduce((m, p) => Math.max(m, p.minutes), 0);
  return Object.assign(base, {
    nom: d.nom || ('Magasin ' + d.shop),
    periode: pl(d.periode || 7, 'jour'),
    pages: (d.pages || []).slice(0, 8).map(p => ({ nom: nomPage(p.page), txt: duree(p.minutes), pc: max ? Math.round(p.minutes * 100 / max) : 0 })),
    connexions: cx.map(c => ({
      quand: quand(c.le),
      qui: c.nom || (c.resultat === 'ok' ? '—' : ''),
      tel: c.tel || '',
      appareil: c.appareil || '',
      etat: c.resultat !== 'ok' ? 'refusée' + (c.motif ? ' · ' + c.motif : '')
        : (c.active ? 'ouverte, jusqu’à ' + quand(c.expire) : (c.fermeLe ? 'fermée ' + quand(c.fermeLe) + (c.fermePar ? ' (' + c.fermePar + ')' : '') : 'expirée')),
      cls: c.resultat !== 'ok' ? 'ko' : (c.active ? 'ok' : 'faible')
    })),
    dashboard: 'dashboard/?shop=' + encodeURIComponent(d.shop),
    actives,
    fermerSessions: actives && !occupe ? () => envoyer(app, 'fermer', 'POST', '/franchises/acces-usage/fermer', { shop: +d.shop }, r => {
      app.setState({ acuMsg: { cls: 'ok', txt: (r.fermees ? pl(r.fermees, 'session') + ' fermée' + (r.fermees > 1 ? 's' : '') : 'Aucune session ouverte') + ' : le magasin devra se reconnecter (téléphone, PIN, code SMS).' } });
      ouvrirMagasin(app, d.shop);
    }) : null,
    fermeture: S.acuEnvoi === 'fermer'
  });
}

/* --- les données à compléter ---------------------------------------------------------------------------------------- */

function valsDonnees(app, v){
  const S = app.state;
  chargerDonnees(app, false);
  const L = S.acuD || {};
  if (L.chargement && !L.d) { v.donnees = { chargement: true }; return; }
  const D = L.d || {};
  if (D.error) { v.donnees = { erreur: D.error === 'injoignable' ? 'Le serveur du cockpit n’a pas répondu.' : D.error }; return; }
  const champs = D.champs || [];
  const M = (D.magasins || []).slice().sort((a, b) => (a.remplis - b.remplis) || String(a.nom).localeCompare(String(b.nom), 'fr'));
  v.donnees = {
    cols: champs.map(c => ({ nom: c.libelle, groupe: c.groupe })),
    lignes: M.map(m => ({
      nom: m.nom,
      cells: champs.map(c => { const x = (m.champs || {})[c.cle]; return x === true ? { txt: 'oui', cls: 'ok' } : (x === false ? { txt: 'manque', cls: 'ko' } : { txt: 'pas lu', cls: 'faible' }); }),
      complet: m.remplis + ' / ' + m.sur, compCls: m.remplis === m.sur ? 'ok' : (m.lu ? 'ko' : 'faible'),
      ouvrir: () => ouvrirMagasin(app, m.id)
    })),
    manquent: M.filter(m => m.lu && m.remplis < m.sur).length,
    pasLus: M.filter(m => !m.lu).length,
    relire: L.chargement ? null : () => chargerDonnees(app, true),
    lecture: !!L.chargement
  };
}

/* --- le réglage ----------------------------------------------------------------------------------------------------- */

const GROUPES = [
  { cle: 'connexion', titre: 'Connexion du magasin · téléphone, PIN, code SMS · 24 h' },
  { cle: 'appareil', titre: 'Appareils du magasin · ouverts sans connexion' },
  { cle: 'personnel', titre: 'Liens personnels · pas un magasin' }];

function valsReglage(app, D, v){
  const R = D.reglage || {}, occupe = !!app.state.acuEnvoi;
  const etat = !R.exigee ? 'Pas exigée : les pages des magasins s’ouvrent aussi sans connexion, comme avant.'
    : (R.effectif ? 'Exigée : téléphone, PIN et code SMS, 24 heures par appareil. Le siège entre dans tous les magasins.'
      : 'Exigée, mais pas encore en vigueur : la connexion du siège n’est pas fermée.');
  v.reglage = {
    exigee: !!R.exigee, etat, cls: R.exigee ? (R.effectif ? 'ok' : 'att') : 'faible',
    basculer: occupe ? null : () => envoyer(app, 'reglage', 'PUT', '/franchises/acces-usage/reglage', { exigee: !R.exigee }, r => {
      app.setState({ acuMsg: { cls: 'ok', txt: r.reglage && r.reglage.exigee ? 'La connexion des magasins est exigée.' : 'La connexion des magasins n’est plus exigée.' } });
    }),
    envoi: app.state.acuEnvoi === 'reglage',
    appareils: (D.appareils || []).join(', '),
    // Les applications des magasins (18/12/2026), rangées par groupe, dans l'ordre que rend le serveur.
    applications: GROUPES.map(g => ({ titre: g.titre, lignes: (D.applications || []).filter(a => a.groupe === g.cle) })).filter(g => g.lignes.length)
  };
}

export function valsAccesUsage(app, c){
  const S = app.state;
  charger(app, false);
  const L = S.acuL || {};
  const D = L.d && !L.d.error ? L.d : null;
  const v = { chargement: !!L.chargement && !D, erreur: L.d && L.d.error ? (L.d.error === 'injoignable' ? 'Le serveur du cockpit n’a pas répondu : réessayez dans un instant.' : L.d.error) : null };
  c.acu = v;
  if (!D) { return; }
  const tab = S.acuTab === 'donnees' ? 'donnees' : 'usage';
  v.vue = tab;
  v.onglets = [{ nom: 'Usage du dashboard', on: tab === 'usage', choisir: () => app.setState({ acuTab: 'usage' }) },
    { nom: 'Données à compléter', on: tab === 'donnees', choisir: () => app.setState({ acuTab: 'donnees' }) }];
  v.lecture = !!L.chargement;
  v.relire = L.chargement ? null : () => charger(app, true);
  v.msg = S.acuMsg || null;
  valsReglage(app, D, v);
  valsUsage(app, D, v);
  if (tab === 'donnees') { valsDonnees(app, v); }
}
