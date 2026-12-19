/**
 * Plan d'action › le fil (18/12/2026, Sam : « dans le plan d'action on doit pouvoir avoir un fil (comme celui de franchisé
 * suivi) avec les visios et contrôles, les tâches à faire ou faites … », puis « Coder avec les recos » ; maquette
 * consultant/docs/maquettes/plan-action-fil). Remplace la liste du Plan d'action (visites.js) dans le dashboard.
 *
 * `window.DashPlanFil.racine(shop, {apiBase, mobile})` rend l'élément du module, gardé d'un rendu du dashboard à l'autre.
 * Lit `GET /dashboard/plan-action/fil` (consultant/src/plan_fil.php : actions, rapports, prochaine visite, client mystère,
 * selon ce que le réseau montre au franchisé) et les tâches du bureau dans `GET /dashboard/assistance/demandes` (celles qui
 * portent `tache`). Écrit : la photo d'une correction (`…/plan-action/correction`), une photo avant la visio
 * (`…/photo-visio`), « lu » à l'ouverture d'un rapport (`…/lu`), la réponse à une tâche du bureau
 * (`/dashboard/assistance/tache/repondre`). Au téléphone, on lit : les gestes sont à l'ordinateur.
 * Sobre : pas de badge ni de pastille, l'état est la couleur du texte.
 */
(function () {
  'use strict';
  const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
  const MOIS_C = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const jour = s => String(s || '').slice(0, 10);
  const parts = s => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(s || '')); return m ? [+m[1], +m[2], +m[3]] : null; };
  const fC = s => { const p = parts(s); return p ? p[2] + ' ' + MOIS_C[p[1] - 1] : ''; };
  const fL = s => { const p = parts(s); return p ? p[2] + ' ' + MOIS[p[1] - 1] : ''; };
  const JOURS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
  const fJL = s => { const p = parts(s); return p ? JOURS[new Date(p[0], p[1] - 1, p[2]).getDay()] + ' ' + fL(s) : ''; };
  const fJM = s => { const p = parts(s); return p ? String(p[2]).padStart(2, '0') + '/' + String(p[1]).padStart(2, '0') : ''; };
  const heure = s => { const m = /(\d{2}):(\d{2})/.exec(String(s || '').slice(10) || ''); return m ? (+m[1]) + ':' + m[2] : ''; };
  const hh = h => { const m = /^(\d{1,2}):(\d{2})/.exec(String(h || '')); return m ? (+m[1]) + ':' + m[2] : ''; };
  const moisDe = s => { const p = parts(s); return p ? MOIS[p[1] - 1].replace(/^./, c => c.toUpperCase()) + ' ' + p[0] : ''; };
  const nf = x => Number(x).toFixed(1).replace('.', ',').replace(/,0$/, '');
  const src = c => '../' + String(c || '').replace(/^\/+/, '');
  const unId = prefixe => {
    const c = window.crypto;
    if (c && typeof c.randomUUID === 'function') { return prefixe + c.randomUUID(); }
    let h = '';
    if (c && typeof c.getRandomValues === 'function') { c.getRandomValues(new Uint8Array(16)).forEach(o => { h += (o + 256).toString(16).slice(1); }); }
    else { while (h.length < 32) { h += Math.floor(Math.random() * 0x100000000).toString(16).padStart(8, '0'); } }
    return prefixe + h.slice(0, 32);
  };
  const ouverte = d => d.statut === 'NEW' || d.statut === 'IN_PROGRESS';

  const st = { el: null, shop: '', api: '', mobile: false, D: null, err: null, T: null, tErr: null, filtre: 'tout', ouv: {}, photo: {}, mot: {},
    msg: {}, occ: {}, rep: {}, repOuv: {}, flash: null, pv: {}, mois: 12, lit: false, ckF: {}, ckO: {} };

  function api(chemin, corps) {
    const o = { credentials: 'same-origin', headers: { Accept: 'application/json' } };
    if (corps) { o.method = 'POST'; o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(Object.assign({ shop: st.shop }, corps)); }
    return fetch(st.api + chemin, o).then(r => r.json().catch(() => ({})).then(j => {
      if (!r.ok || (j && j.error && !j.ok)) { const e = new Error((j && (j.message || j.error)) || 'HTTP ' + r.status); e.status = r.status; throw e; }
      return j;
    }));
  }

  // Une écriture (POST) : le nom que l'index des API du dashboard reconnaît (panel/tools/dashboard-api-index.py).
  const ecrire = (chemin, corps) => api(chemin, corps);

  function charger() {
    st.lit = true; st.err = null; rendre();
    api('/dashboard/plan-action/fil?shop=' + encodeURIComponent(st.shop) + '&mois=' + st.mois)
      .then(D => { st.D = D; }, e => { st.err = e.message; })
      .finally(() => { st.lit = false; rendre(); });
    // Les tâches du bureau (helpdesk.php) : la liste d'Assistance les porte déjà, filtrées pour le magasin.
    api('/dashboard/assistance/demandes?shop=' + encodeURIComponent(st.shop))
      .then(R => { st.T = (R.demandes || []).filter(d => d.tache); st.tErr = null; }, e => { st.T = []; st.tErr = e.message; })
      .finally(rendre);
  }

  /* --- ce qui compose le fil -------------------------------------------------------------------------------------- */

  /** L'état d'une tâche du bureau vu du magasin : à faire (pas de réponse), en cours (répondue, pas résolue), fait. */
  const etatTache = d => !ouverte(d) ? 'fait' : d.tache.reponse ? 'encours' : 'afaire';

  /** Les tâches du bureau, sans celles mises au plan (18/12/2026) : déjà là comme action, elles ne se montrent qu'une fois. */
  function taches() {
    const auPlan = new Set(((st.D || {}).actions || []).map(a => a.tache).filter(Boolean));
    return (st.T || []).filter(d => !auPlan.has(d.id));
  }
  function evenements() {
    const D = st.D || {}, E = [];
    (D.actions || []).forEach(a => E.push({ genre: 'action', le: a.le, etat: a.etat, a }));
    (D.visites || []).forEach(v => E.push({ genre: 'visite', le: jour(v.le) + ' ' + (v.heure || '00:00'), v }));
    (D.msp || []).forEach(m => E.push({ genre: 'msp', le: jour(m.passage) + ' 00:00', m }));
    taches().forEach(d => E.push({ genre: 'tache', le: d.cree || '', etat: etatTache(d), d }));
    return E.filter(e => e.le).sort((x, y) => (y.le > x.le) - (y.le < x.le));
  }
  function garder(e) {
    const f = st.filtre;
    if (f === 'tout') { return true; }
    if (f === 'visites') { return e.genre === 'visite' || e.genre === 'msp'; }
    return (e.genre === 'action' || e.genre === 'tache') && e.etat === f;
  }
  function compter() {
    const D = st.D || {}, ceMois = (D.aujourdhui || '').slice(0, 7);
    const A = D.actions || [], T = taches();
    const pv = D.prochaine && D.prochaine.photos ? D.prochaine.photos.filter(p => !p.recue).length : 0;
    return {
      // Les photos à envoyer avant la visio comptent pour une ligne, comme dans « À faire » à droite.
      afaire: A.filter(a => a.etat === 'afaire').length + T.filter(d => etatTache(d) === 'afaire').length + (pv ? 1 : 0),
      encours: A.filter(a => a.etat === 'encours').length + T.filter(d => etatTache(d) === 'encours').length,
      fait: A.filter(a => a.etat === 'fait').length + T.filter(d => etatTache(d) === 'fait').length,
      faitMois: A.filter(a => a.etat === 'fait' && jour(a.le).slice(0, 7) === ceMois).length,
      visites: (D.visites || []).length + (D.msp || []).length, pv,
    };
  }

  /* --- le rendu ------------------------------------------------------------------------------------------------------ */

  function rendre() {
    if (!st.el) { return; }
    const D = st.D;
    if (!D) {
      st.el.innerHTML = `<div class="paf"><div class="paf-hd"><h1>Mon plan d’action</h1></div>${st.err ? `<div class="card paf-vide"><p class="paf-ko">Le plan d’action n’a pas pu être lu : ${esc(st.err)}</p><button type="button" class="btn btn--sm" data-paf="relire">Relire</button></div>` : '<div class="card paf-vide paf-x">Lecture du plan d’action…</div>'}</div>`;
      return;
    }
    const n = compter();
    const sous = [esc(D.magasin.court), n.afaire + ' à faire', n.encours + ' en cours', n.faitMois + ' fait' + (n.faitMois > 1 ? 's' : '') + ' ce mois-ci'].join(' · ');
    const F = [['tout', 'Tout'], ['afaire', 'À faire', n.afaire], ['encours', 'En cours', n.encours], ['fait', 'Fait', n.fait], ['visites', 'Visites, visios et rapports', n.visites]];
    const E = evenements().filter(garder);
    let fil = '', mois = '';
    E.forEach(e => {
      const m = moisDe(e.le);
      if (m !== mois) { mois = m; fil += `<div class="paf-mois">${esc(m)}</div>`; }
      fil += ligne(e);
    });
    if (!E.length) { fil = `<div class="card paf-vide paf-x">${st.filtre === 'tout' ? 'Rien dans le plan d’action pour ces ' + D.mois + ' mois.' : 'Rien ici pour l’instant.'}</div>`; }
    const plus = D.plusAncien && D.mois < D.moisMax && st.filtre !== 'afaire' && st.filtre !== 'encours'
      ? `<div class="paf-plus"><button type="button" class="btn btn--sm" data-paf="plus"${st.lit ? ' disabled' : ''}>Voir les mois d’avant</button></div>` : '';
    st.el.innerHTML = `<div class="paf${st.mobile ? ' paf-mob' : ''}">
      <div class="paf-hd"><h1>Mon plan d’action</h1><div class="paf-s">${sous}</div></div>
      ${st.flash ? `<p class="paf-flash paf-ok">${esc(st.flash)}</p>` : ''}
      <div class="paf-f" role="group" aria-label="Filtrer le fil">${F.map(([k, l, c]) => `<button type="button" class="filter${st.filtre === k ? ' is-on' : ''}" data-paf="filtre" data-v="${k}">${l}${c != null ? ` <span class="paf-n">${c}</span>` : ''}</button>`).join('')}</div>
      <div class="paf-cols"><div class="paf-main">${venir(D)}${fil}${plus}</div>${cote(D)}</div></div>`;
  }

  /** La prochaine visite ou visio annoncée : le lien, les sujets, les photos à envoyer avant. */
  function venir(D) {
    if (!D.voit.prochaine) { return ''; }
    const p = D.prochaine;
    if (!p) { return ''; }
    const ph = p.photos || [], manque = ph.filter(x => !x.recue);
    const quoi = p.visio ? 'Visite en visio' : 'Visite';
    const fin = p.h && p.duree ? (() => { const m = /^(\d{1,2}):(\d{2})/.exec(p.h); if (!m) { return ''; } const t = (+m[1]) * 60 + (+m[2]) + p.duree; return ' à ' + Math.floor(t / 60) + ':' + String(t % 60).padStart(2, '0'); })() : '';
    return `<div class="card paf-venir"><div class="paf-cap">À venir</div>
      <h3>${quoi} · ${esc(fJL(p.le))}${p.h ? ', ' + esc(hh(p.h)) + esc(fin) : ''}</h3>
      <div class="paf-l">${esc(p.consultant || '')}${p.type ? ' · ' + esc(p.type) : ''}${p.visio ? ` · <a href="${esc(p.visio)}" target="_blank" rel="noopener">Rejoindre la visio ›</a>` : ''}</div>
      ${(p.sujets || []).length ? `<div class="paf-l paf-x">Au programme : ${p.sujets.map(esc).join(', ')}.</div>` : ''}
      ${ph.length ? `<div class="paf-l">${manque.length ? `<span class="paf-att">${manque.length} photo${manque.length > 1 ? 's' : ''} à envoyer${p.photosAvant ? ' avant le ' + esc(fL(p.photosAvant)) : ''}</span>` : '<span class="paf-ok">Photos envoyées</span>'}</div>
        <div class="paf-pv">${ph.map(x => `<div class="paf-pvl"><span>${esc(x.libelle)}</span>${x.recue ? '<span class="paf-ok">reçue</span>' : st.pv[x.ref] === 'envoi' ? '<span class="paf-x">envoi…</span>' : st.mobile ? '<span class="paf-x">à l’ordinateur</span>' : `<label class="btn btn--sm">Envoyer la photo<input type="file" accept="image/*" data-pafpv="${esc(x.ref)}" hidden></label>`}</div>${st.pv[x.ref] && st.pv[x.ref] !== 'envoi' ? `<div class="paf-ko">${esc(st.pv[x.ref])}</div>` : ''}`).join('')}</div>` : ''}
    </div>`;
  }

  function ligne(e) {
    const date = `${esc(fC(e.le))}${e.genre === 'action' || (e.genre === 'visite' && e.v.heure) ? '<br>' + esc(e.genre === 'visite' ? hh(e.v.heure) : heure(e.le)) : ''}`;
    const plein = e.genre === 'visite' || e.genre === 'msp';
    const corps = e.genre === 'action' ? action(e.a) : e.genre === 'tache' ? tache(e.d) : e.genre === 'visite' ? visite(e.v) : msp(e.m);
    return `<div class="paf-e"><div class="paf-d">${date}</div><div class="paf-t"><i class="${plein ? 'v' : ''}"></i></div><div class="card paf-c">${corps}</div></div>`;
  }

  function action(a) {
    const vu = a.visite ? (a.visite.mode === 'visio' ? 'visio' : 'visite') + ' du ' + fL(a.visite.le) : a.source === 'msp' ? 'client mystère' : a.source === 'bureau' ? 'tâche du bureau' : '';
    let k = 'Action du plan', etat = '';
    if (a.statut === 'attente') { k += ' · photo envoyée'; etat = `<span class="paf-att">En cours : à valider${a.visite && a.visite.consultant ? ' par ' + esc(a.visite.consultant) : ' par le consultant'}</span>${a.photoLe ? ' · votre photo du ' + esc(fL(a.photoLe)) : ''}`; }
    else if (a.statut === 'reprendre') { k += a.par ? ' · retour de ' + esc(a.par) : ' · à reprendre'; etat = `<span class="paf-ko">À reprendre${a.retard ? ' · en retard de ' + a.retard + ' jour' + (a.retard > 1 ? 's' : '') : ''}</span>${a.echeance ? ' (délai : ' + esc(fL(a.echeance)) + ')' : ''}`; }
    else if (a.etat === 'fait') { k += a.par ? ' · validée par ' + esc(a.par) : ' · faite'; etat = `<span class="paf-ok">Fait</span>${a.photoLe ? ' · votre photo du ' + esc(fL(a.photoLe)) + ',' : ' ·'} validée le ${esc(fL(a.le))}`; }
    else { etat = `<span class="${a.retard ? 'paf-ko' : 'paf-att'}">À faire${a.retard ? ' · en retard de ' + a.retard + ' jour' + (a.retard > 1 ? 's' : '') : a.echeance ? ' avant le ' + esc(fL(a.echeance)) : ''}</span>`; }
    // Une action du franchiseur (décidée en visio, 18/12/2026) se lit : pas de photo du magasin, le bureau la termine.
    const fr = a.pour === 'franchiseur';
    if (fr) { k = (a.numero ? esc(a.numero) + ' · ' : '') + 'Action du franchiseur' + (a.qui ? ' · ' + esc(a.qui) : ''); }
    const pied = a.etat === 'afaire' && !fr ? gesteCorrection(a) : '';
    return `<div class="paf-k">${k}${a.priorite ? ' · ' + esc(a.priorite) : ''}</div><div class="paf-ti">${esc(a.titre)}</div>
      ${a.detail ? `<div class="paf-x">${esc(a.detail)}</div>` : ''}
      <div class="paf-x">${etat}${vu ? ' · ' + esc(vu) : ''}</div>
      ${a.retour ? `<div class="paf-q">« ${esc(a.retour)} »</div>` : ''}${pied}`;
  }
  /** Envoyer la photo de la correction (le geste de « Mon suivi ») : le consultant la valide ensuite. */
  function gesteCorrection(a) {
    if (st.mobile) { return '<div class="paf-x paf-mt">La photo de la correction s’envoie à l’ordinateur.</div>'; }
    const id = a.id, ph = st.photo[id], m = st.msg[id];
    return `<div class="paf-geste">${ph ? `<img class="paf-apercu" src="${ph}" alt="">` : ''}
      <div class="paf-btns"><label class="btn btn--sm${ph ? '' : ' btn--primary'}">${ph ? 'Changer de photo' : a.statut === 'reprendre' ? 'Envoyer une nouvelle photo' : 'Envoyer une photo'}<input type="file" accept="image/*" data-pafphoto="${id}" hidden></label></div>
      ${ph ? `<textarea class="paf-ta" rows="2" maxlength="1000" data-pafmot="${id}" placeholder="Un mot pour le consultant (facultatif)">${esc(st.mot[id] || '')}</textarea>
        <div class="paf-btns"><button type="button" class="btn btn--primary btn--sm" data-paf="corriger" data-v="${id}"${st.occ[id] ? ' disabled' : ''}>${st.occ[id] ? 'Envoi…' : 'Envoyer la correction'}</button><button type="button" class="btn btn--sm" data-paf="annuler" data-v="${id}">Annuler</button></div>` : ''}
      ${m ? `<div class="${m.ko ? 'paf-ko' : 'paf-ok'}">${esc(m.t)}</div>` : ''}</div>`;
  }

  function tache(d) {
    const T = d.tache, e = etatTache(d), k = 't' + d.id;
    const etat = e === 'fait' ? '<span class="paf-ok">Fait</span>' + (T.reponse ? ' · votre réponse du ' + esc(fL(T.reponseLe)) : '')
      : e === 'encours' ? `<span class="paf-att">En cours : réponse envoyée le ${esc(fL(T.reponseLe))}</span>, le bureau la passe « Résolue »`
        : `<span class="${d.echeance && d.echeance < (st.D.aujourdhui || '') ? 'paf-ko' : 'paf-att'}">À faire${d.echeance ? ' avant le ' + esc(fL(d.echeance)) : ''}</span>`;
    let geste = '';
    if (e === 'afaire') {
      if (st.mobile) { geste = '<div class="paf-x paf-mt">La réponse au bureau s’écrit à l’ordinateur.</div>'; }
      else if (!st.repOuv[k]) { geste = `<div class="paf-btns"><button type="button" class="btn btn--primary btn--sm" data-paf="repondre" data-v="${d.id}">Répondre au bureau</button></div>`; }
      else {
        geste = `<textarea class="paf-ta" rows="3" maxlength="4000" data-pafrep="${d.id}" placeholder="Ce qui est fait, ce qui reste…">${esc(st.rep[k] || '')}</textarea>
          <div class="paf-btns"><button type="button" class="btn btn--primary btn--sm" data-paf="envoyer-rep" data-v="${d.id}"${st.occ[k] ? ' disabled' : ''}>${st.occ[k] ? 'Envoi…' : 'Envoyer la réponse'}</button><button type="button" class="btn btn--sm" data-paf="fermer-rep" data-v="${d.id}">Annuler</button></div>`;
      }
      if (st.msg[k]) { geste += `<div class="${st.msg[k].ko ? 'paf-ko' : 'paf-ok'}">${esc(st.msg[k].t)}</div>`; }
    }
    return `<div class="paf-k">Tâche du bureau${T.par ? ' · de ' + esc(T.par) : ''}</div><div class="paf-ti">${esc(d.titre)}</div>
      <div class="paf-x">${etat}${d.ref ? ' · ' + esc(d.ref) : ''}</div>
      ${d.description ? `<div class="paf-x paf-desc">${esc(String(d.description).split('\n— Tâche du bureau')[0])}</div>` : ''}
      ${T.reponse ? `<div class="paf-q">« ${esc(T.reponse)} »</div>` : ''}${geste}`;
  }

  function visite(v) {
    const ouvert = !!st.ouv[v.id], nouveau = !v.ancien && v.envoyeLe && !v.luLe;
    const quoi = v.mode === 'visio' ? 'Visio' : 'Visite sur place';
    const ck = v.checklist && v.checklist.total ? 'checklist ' + v.checklist.ok + ' / ' + v.checklist.total : '';
    const q = v.qualite && v.qualite.controles && v.qualite.controles.length ? (v.qualite.moyenne != null ? 'contrôle qualité ' + nf(v.qualite.moyenne) + ' / 5'
      : 'contrôle qualité ' + v.qualite.controles.filter(c => c.niveau === 'ok').length + ' produit' + (v.qualite.controles.length > 1 ? 's' : '') + ' conforme' + (v.qualite.controles.filter(c => c.niveau === 'ok').length > 1 ? 's' : '') + ' sur ' + v.qualite.controles.length) : '';
    const lu = v.ancien ? '' : v.luLe ? `<span class="paf-ok">rapport lu le ${esc(fL(v.luLe))}</span>` : '<span class="paf-att">rapport à lire</span>';
    const acts = (v.actions || []);
    const C = { afaire: 'paf-ko', encours: 'paf-att', fait: 'paf-ok' }, Ln = { afaire: 'à faire', encours: 'en cours', fait: 'fait' };
    const lActs = acts.length ? `<div class="paf-acts"><div class="paf-k">${acts.length} action${acts.length > 1 ? 's' : ''} décidée${acts.length > 1 ? 's' : ''}</div>${acts.map(a => `<div class="paf-a"><div>${esc(a.titre)}<small>${esc(a.priorite || '')}${a.echeance ? ' · délai ' + esc(fL(a.echeance)) : ''}</small></div><div class="${C[a.etat]}">${a.statut === 'reprendre' ? 'à reprendre' : Ln[a.etat]}</div></div>`).join('')}</div>` : '';
    return `<div class="paf-k">${quoi} · ${esc(String(v.type || '').toLowerCase())}${v.consultant ? ' · ' + esc(v.consultant) : ''}</div>
      <div class="paf-ti">Rapport de ${v.mode === 'visio' ? 'visio' : 'visite'}</div>
      <div class="paf-x">${esc([ck, q].filter(Boolean).join(' · ').replace(/^./, c => c.toUpperCase()))}${(ck || q) && lu ? ' · ' : ''}${lu}</div>
      ${lActs}
      ${ouvert ? rapport(v) : `<div class="paf-btns"><button type="button" class="btn btn--sm${nouveau ? ' btn--primary' : ''}" data-paf="lire" data-v="${v.id}">Lire le rapport ›</button></div>`}`;
  }

  /** Le rapport ouvert dans le fil : ce que « Mon suivi » montre, dans le même ordre. */
  function rapport(v) {
    const bloc = (t, x) => x ? `<h4>${t}</h4><div>${esc(x).replace(/\n/g, '<br>')}</div>` : '';
    const E = v.evaluation, O = v.outils, Q = v.qualite;
    const cases = [];
    if (v.checklist && v.checklist.total) { cases.push(['Checklist', v.checklist.ok + ' / ' + v.checklist.total, 'points conformes']); }
    if (Q && Q.controles && Q.controles.length) { cases.push(Q.moyenne != null ? ['Contrôle qualité', nf(Q.moyenne) + ' / 5', 'moyenne de ' + Q.controles.length + ' produit' + (Q.controles.length > 1 ? 's' : '')] : ['Contrôle qualité', Q.controles.filter(c => c.niveau === 'ok').length + ' / ' + Q.controles.length, 'produits conformes']); }
    if (E && E.moyenne != null) { cases.push(['Évaluation', nf(E.moyenne) + ' / 5', (E.axes || []).length + ' notes']); }
    if (O && O.score != null) { cases.push(['Outils de gestion', O.score + ' / 100', '']); }
    const pc = x => (Math.max(0, Math.min(1, +x || 0)) * 100).toFixed(2) + '%';
    const annot = (v.photos || []).filter(p => (p.reperes || []).length);
    const simples = (v.photos || []).filter(p => !(p.reperes || []).length);
    return `<div class="paf-rap">
      ${v.ancien ? '<div class="paf-x">Rapport d’avant le circuit : la recommandation seule.</div>' : ''}
      ${v.phrase ? `<div>« ${esc(v.phrase)} »</div>` : ''}
      ${bloc('Ce qui va bien', v.positif)}${bloc('Ce que le consultant a vu', v.diagnostic)}
      ${(v.causes || []).length ? `<h4>Le vrai problème</h4><div>${v.causes.map(esc).join(' · ')}</div>` : ''}
      ${bloc('Recommandation', v.reco)}
      ${cases.length ? `<h4>Contrôles</h4><div class="paf-grid">${cases.map(c => `<div>${esc(c[0])}<b>${esc(c[1])}</b><span class="paf-x">${esc(c[2])}</span></div>`).join('')}</div>` : ''}
      ${checklist(v)}${revue(Q)}
      ${E && (E.axes || []).length ? `<h4>Évaluation</h4>${E.axes.map(a => `<div class="paf-a"><div>${esc(a.nom)}${a.com ? `<small>${esc(a.com)}</small>` : ''}</div><div class="${a.note >= 4 ? 'paf-ok' : a.note === 3 ? 'paf-att' : a.note ? 'paf-ko' : 'paf-x'}">${a.note ? a.note + ' / 5' : '—'}</div></div>`).join('')}` : ''}
      ${O && (O.lignes || []).length ? `<h4>Outils de gestion</h4>${O.lignes.map(x => `<div class="paf-a"><div>${esc(x.nom)}${x.com ? `<small>${esc(x.com)}</small>` : ''}</div><div class="${x.v === 'ok' ? 'paf-ok' : x.v === 'part' ? 'paf-att' : x.v === 'ko' ? 'paf-ko' : 'paf-x'}">${esc(x.verdict || '')}</div></div>`).join('')}` : ''}
      ${(v.points || []).length && !(v.actions || []).length ? `<h4>Les points du rapport</h4>${v.points.map(p => `<div class="paf-a"><div>${esc(p.titre)}<small>${esc(p.priorite || '')}${p.echeance ? ' · pour le ' + esc(fL(p.echeance)) : ''}</small></div><div></div></div>`).join('')}` : ''}
      ${(v.photos || []).length ? `<h4>Photos</h4>${annot.map(p => `<figure class="paf-ann"><span class="i"><img src="${esc(src(p.chemin))}" alt="" loading="lazy">${p.reperes.map((x, i) => `<i style="--c:${esc(x.couleur)};left:${pc(x.x)};top:${pc(x.y)};width:${pc(x.l)};height:${pc(x.h)}"><b>${i + 1}</b></i>`).join('')}</span>
        <figcaption>${p.reperes.map((x, i) => `<div><b style="--c:${esc(x.couleur)}">${i + 1}</b> <em style="color:${esc(x.couleur)}">${esc(x.grav)}</em>${x.txt ? ' — ' + esc(x.txt) : ''}</div>`).join('')}</figcaption></figure>`).join('')}
        ${simples.length ? `<div class="paf-ph">${simples.map(p => `<a href="${esc(src(p.chemin))}" target="_blank" rel="noopener"><img src="${esc(src(p.chemin))}" alt="" loading="lazy"></a>`).join('')}</div>` : ''}` : ''}
      <div class="paf-btns"><button type="button" class="btn btn--sm" data-paf="replier" data-v="${v.id}">Replier</button>${v.envoyeLe ? `<span class="paf-x">envoyé le ${esc(fL(v.envoyeLe))}${v.luLe ? ', lu le ' + esc(fL(v.luLe)) : ''}</span>` : ''}</div></div>`;
  }

  /** La réponse d'un point lue : le choix ou le nombre, sinon la note, la valeur, l'état. */
  const ckRep = p => p.reponse || (p.note != null ? p.note + ' / 5' : p.valeur != null ? p.valeur + ' %' : p.etat === 'ok' ? 'Conforme' : p.etat === 'na' ? 'Sans objet' : p.etat === 'ko' ? 'Écart' : '');

  /**
   * La checklist entière (18/12/2026, Sam : « du côté franchisé ils doivent aussi pouvoir voir l'entièreté de la checklist et
   * les réponses données » ; maquette consultant/docs/maquettes/checklist-franchise-ia) : module par module, repliés sans
   * écart ; Tout / Écarts / Conformes ; chaque point, la réponse lue, le commentaire relu au bureau.
   */
  function checklist(v) {
    const M = (v.checklist && v.checklist.modules) || [];
    if (!M.length) { return ''; }
    const f = st.ckF[v.id] || 'tout', nE = M.reduce((n, m) => n + m.ecarts, 0);
    const garde = p => f === 'tout' || (f === 'ecarts' ? p.ecart : !p.ecart && p.etat !== 'na');
    const F = [['tout', 'Tout'], ['ecarts', 'Écarts', nE], ['conformes', 'Conformes']];
    const mods = M.map((m, i) => {
      const pts = m.points.filter(garde);
      if (!pts.length) { return ''; }
      const k = v.id + ':' + i, ouv = k in st.ckO ? st.ckO[k] : (m.ecarts > 0 || f !== 'tout');
      return `<button type="button" class="paf-ckm" data-paf="ckmod" data-v="${esc(k)}" aria-expanded="${ouv}"><span>${ouv ? '▾' : '▸'} ${esc(m.nom)}</span><span class="${m.ecarts ? 'paf-ko' : 'paf-ok'}">${m.ok} / ${m.total}</span></button>
        ${ouv ? pts.map(p => `<div class="paf-a"><div>${esc(p.libelle)}${p.commentaire ? `<small>${esc(p.commentaire)}</small>` : ''}</div><div class="${p.ecart ? 'paf-ko' : p.etat === 'na' ? 'paf-x' : 'paf-ok'}">${esc(ckRep(p))}</div></div>`).join('') : ''}`;
    }).join('');
    return `<h4>Checklist · ${v.checklist.ok} / ${v.checklist.total} conformes</h4>
      <div class="paf-f paf-ckf" role="group" aria-label="Filtrer la checklist">${F.map(([k, l, c]) => `<button type="button" class="filter${f === k ? ' is-on' : ''}" data-paf="ckfiltre" data-v="${v.id}:${k}">${l}${c != null ? ` <span class="paf-n">${c}</span>` : ''}</button>`).join('')}</div>
      ${mods || '<div class="paf-x">Rien ici.</div>'}`;
  }

  /** La revue du contrôle qualité (18/12/2026) : la photo, le score sur 5, la note du contrôleur validée au bureau. */
  function revue(Q) {
    if (!Q || !(Q.controles || []).length) { return ''; }
    return `<h4>${esc(Q.titre || 'Revue du contrôle qualité')}${Q.moyenne != null ? ' · ' + esc(nf(Q.moyenne)) + ' / 5' : ''}</h4>
      ${Q.controles.map(c => `<div class="paf-rq">${c.photoUrl ? `<a href="${esc(st.api + c.photoUrl)}" target="_blank" rel="noopener"><img src="${esc(st.api + c.photoUrl)}" alt="" loading="lazy"></a>` : '<span class="paf-rq-sans paf-x">sans photo</span>'}
        <div><b class="${c.score == null ? 'paf-x' : c.score >= 3 ? 'paf-ok' : 'paf-ko'}">${c.score != null ? c.score + ' / 5' : '—'}</b>${c.note ? `<div>${esc(c.note)}</div>` : ''}</div></div>`).join('')}`;
  }

  function msp(m) {
    const R = m.rubriques || {};
    return `<div class="paf-k">Client mystère</div><div class="paf-ti">Passage du ${esc(fL(m.passage))} · ${esc(nf(m.obtenu))} / ${esc(nf(m.maximum))}</div>
      ${Object.keys(R).length ? `<div class="paf-x">${Object.keys(R).map(k => `<span class="${R[k] < 12 ? 'paf-ko' : ''}">${esc(k)} ${esc(nf(R[k]))} / 20</span>`).join(' · ')}</div>` : ''}
      ${m.fichier ? `<div class="paf-btns"><a class="btn btn--sm" href="${esc(src(m.fichier))}" target="_blank" rel="noopener">Le rapport PDF</a></div>` : ''}`;
  }

  /** À droite : ce qui est à faire, en cours, fait ce mois-ci. */
  function cote(D) {
    const A = D.actions || [], T = taches(), auj = D.aujourdhui || '', ceMois = auj.slice(0, 7);
    const r = (titre, sous, droite, cls) => `<div class="paf-r"><div>${esc(titre)}<small>${esc(sous)}</small></div><div class="${cls}">${esc(droite)}</div></div>`;
    const af = [], ec = [], fa = [];
    A.forEach(a => {
      const vu = a.visite ? (a.visite.mode === 'visio' ? 'visio' : 'visite') + ' du ' + fL(a.visite.le) : a.source === 'bureau' ? 'tâche du bureau' : 'client mystère';
      if (a.etat === 'afaire') { af.push([a.retard ? 0 : 1, a.echeance || '9', r(a.titre, 'action · ' + vu, a.retard ? 'en retard de ' + a.retard + ' j' : a.echeance ? 'avant le ' + fJM(a.echeance) : 'à faire', a.retard ? 'paf-ko' : 'paf-att')]); }
      else if (a.etat === 'encours') { ec.push(r(a.titre, a.photoLe ? 'votre photo du ' + fL(a.photoLe) : 'photo envoyée', 'à valider', 'paf-att')); }
      else if (jour(a.le).slice(0, 7) === ceMois) { fa.push(r(a.titre, a.par ? 'validée par ' + a.par : 'validée', fJM(a.le), 'paf-ok')); }
    });
    T.forEach(d => {
      const e = etatTache(d);
      if (e === 'afaire') { const tard = d.echeance && d.echeance < auj; af.push([tard ? 0 : 1, d.echeance || '9', r(d.titre, 'tâche du bureau' + (d.tache.par ? ' · ' + d.tache.par : ''), d.echeance ? 'avant le ' + fJM(d.echeance) : 'à faire', tard ? 'paf-ko' : 'paf-att')]); }
      else if (e === 'encours') { ec.push(r(d.titre, 'tâche du bureau · réponse envoyée', 'au bureau', 'paf-att')); }
    });
    const p = D.prochaine;
    if (p && (p.photos || []).some(x => !x.recue)) { const n = p.photos.filter(x => !x.recue).length; af.push([1, p.photosAvant || p.le, r(n + ' photo' + (n > 1 ? 's' : '') + ' pour la ' + (p.visio ? 'visio' : 'visite'), 'avant la ' + (p.visio ? 'visio' : 'visite') + ' du ' + fL(p.le), p.photosAvant ? 'avant le ' + fJM(p.photosAvant) : 'à envoyer', 'paf-att')]); }
    af.sort((x, y) => x[0] - y[0] || String(x[1]).localeCompare(String(y[1])));
    const boite = (t, L, vide) => `<div class="card paf-boite"><h3>${t}</h3>${L.length ? L.join('') : `<div class="paf-x">${vide}</div>`}</div>`;
    return `<aside class="paf-cote">${boite('À faire', af.map(x => x[2]), 'Rien à faire.')}${boite('En cours', ec, 'Rien en cours.')}${boite('Fait ce mois-ci', fa, 'Rien encore ce mois-ci.')}
      ${st.tErr ? `<p class="paf-x">Les tâches du bureau n’ont pas pu être lues.</p>` : ''}</aside>`;
  }

  /* --- les gestes ---------------------------------------------------------------------------------------------------- */

  // La photo réduite avant l'envoi (comme « Mon suivi ») : 1600 px au plus grand côté, JPEG.
  function reduire(fichier) {
    return new Promise((ok, ko) => {
      const lecteur = new FileReader();
      lecteur.onerror = ko;
      lecteur.onload = () => { const img = new Image(); img.onerror = ko; img.onload = () => {
        const k = Math.min(1, 1600 / Math.max(img.width, img.height)); const c = document.createElement('canvas');
        c.width = Math.round(img.width * k); c.height = Math.round(img.height * k); c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        ok(c.toDataURL('image/jpeg', 0.82)); }; img.src = lecteur.result; };
      lecteur.readAsDataURL(fichier);
    });
  }

  function geste(ev) {
    const b = ev.target.closest('[data-paf]');
    if (!b || !st.el.contains(b)) { return; }
    const act = b.getAttribute('data-paf'), v = b.getAttribute('data-v');
    if (act === 'filtre') { st.filtre = v; st.flash = null; rendre(); return; }
    if (act === 'relire') { charger(); return; }
    if (act === 'plus') { st.mois = Math.min((st.D && st.D.moisMax) || 36, st.mois + 12); charger(); return; }
    if (act === 'replier') { delete st.ouv[v]; rendre(); return; }
    if (act === 'ckfiltre') { const i = v.lastIndexOf(':'); st.ckF[v.slice(0, i)] = v.slice(i + 1); rendre(); return; }
    if (act === 'ckmod') { const b = st.el.querySelector(`[data-paf="ckmod"][data-v="${v}"]`); st.ckO[v] = !(b && b.getAttribute('aria-expanded') === 'true'); rendre(); return; }
    if (act === 'lire') {
      st.ouv[v] = true; rendre();
      const r = ((st.D && st.D.visites) || []).find(x => String(x.id) === v);
      if (r && !r.ancien && r.envoyeLe && !r.luLe) { ecrire('/dashboard/plan-action/lu', { visite: Number(v) }).then(() => { r.luLe = new Date().toISOString().slice(0, 10); rendre(); }, () => {}); }
      return;
    }
    if (act === 'annuler') { delete st.photo[v]; delete st.mot[v]; delete st.msg[v]; rendre(); return; }
    if (act === 'corriger') {
      if (!st.photo[v]) { return; }
      st.occ[v] = true; st.msg[v] = null; rendre();
      ecrire('/dashboard/plan-action/correction', { plan: Number(v), data: st.photo[v], commentaire: st.mot[v] || '', client_id: unId('pf-') })
        .then(() => { delete st.photo[v]; delete st.mot[v]; st.flash = 'Photo envoyée : le consultant la valide.'; charger(); },
          e => { st.msg[v] = { t: e.message, ko: true }; })
        .finally(() => { st.occ[v] = false; rendre(); });
      return;
    }
    if (act === 'repondre') { st.repOuv['t' + v] = true; rendre(); const t = st.el.querySelector(`[data-pafrep="${v}"]`); if (t) { t.focus(); } return; }
    if (act === 'fermer-rep') { delete st.repOuv['t' + v]; delete st.msg['t' + v]; rendre(); return; }
    if (act === 'envoyer-rep') {
      const k = 't' + v, t = (st.rep[k] || '').trim();
      if (!t) { st.msg[k] = { t: 'Écrivez votre réponse.', ko: true }; rendre(); return; }
      st.occ[k] = true; st.msg[k] = null; rendre();
      ecrire('/dashboard/assistance/tache/repondre', { id: Number(v), texte: t })
        .then(() => { delete st.rep[k]; delete st.repOuv[k]; st.flash = 'Réponse envoyée au bureau.'; charger(); },
          e => { st.msg[k] = { t: e.message, ko: true }; })
        .finally(() => { st.occ[k] = false; rendre(); });
    }
  }
  function entree(ev) {
    const t = ev.target;
    if (t.hasAttribute('data-pafmot')) { st.mot[t.getAttribute('data-pafmot')] = t.value; return; }
    if (t.hasAttribute('data-pafrep')) { st.rep['t' + t.getAttribute('data-pafrep')] = t.value; return; }
    if (ev.type !== 'change') { return; }
    if (t.hasAttribute('data-pafphoto')) {
      const id = t.getAttribute('data-pafphoto'), f = t.files && t.files[0];
      if (!f) { return; }
      reduire(f).then(d => { st.photo[id] = d; st.msg[id] = null; rendre(); }, () => { st.msg[id] = { t: 'Cette photo ne se lit pas.', ko: true }; rendre(); });
      return;
    }
    if (t.hasAttribute('data-pafpv')) {
      const ref = t.getAttribute('data-pafpv'), f = t.files && t.files[0], p = st.D && st.D.prochaine;
      if (!f || !p) { return; }
      st.pv[ref] = 'envoi'; rendre();
      reduire(f).then(d => ecrire('/dashboard/plan-action/photo-visio', { visite: p.id, ref, data: d, client_id: unId('pv-') }))
        .then(() => { delete st.pv[ref]; charger(); }, e => { st.pv[ref] = (e && e.message) || 'La photo n’est pas partie.'; rendre(); });
    }
  }

  window.DashPlanFil = {
    racine(shop, o) {
      o = o || {};
      if (!st.el || st.shop !== String(shop)) {
        Object.assign(st, { shop: String(shop), D: null, err: null, T: null, tErr: null, filtre: 'tout', ouv: {}, photo: {}, mot: {}, msg: {}, occ: {}, rep: {}, repOuv: {}, flash: null, pv: {}, mois: 12 });
        st.el = document.createElement('div'); st.el.className = 'paf-module';
        st.el.addEventListener('click', geste); st.el.addEventListener('change', entree); st.el.addEventListener('input', entree);
        st.api = o.apiBase || '../api/cockpit'; st.mobile = !!o.mobile;
        charger();
      }
      st.mobile = !!o.mobile; st.api = o.apiBase || st.api;
      rendre();
      return st.el;
    },
    relire() { if (st.el) { st.flash = null; charger(); } },
  };
})();
