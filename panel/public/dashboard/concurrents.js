/*
 * Vendre › Concurrence › « Gérer les concurrents » (04/12/2026, reprise de l'audit E, gênants 5 et 6).
 * Un tiroir de la page Concurrence (dashboard.js, `rendConcurrence`) : les concurrents du magasin dans le module
 * Benchmark de TF Buddy — les modifier (nom, type de la liste du panel, ville, distance, actif, notes), les désactiver,
 * les supprimer — et leurs relevés : corriger ou supprimer un prix relevé par erreur, supprimer un relevé.
 * Routes de panel/src/concurrents_tfb.php ; les écritures avec le compte TF Buddy du magasin seul (DashTfb).
 *
 *   window.DashConcurrents.ouvrir({ shop, api, observation?, element?, apres })
 *     observation, element : ouvrir directement un relevé, le prix `element` en correction (« corriger » d'une ligne)
 *     apres() : appelé à la fermeture si quelque chose a changé (la page relit ses relevés)
 *
 * Une écriture restée sans réponse est « incertaine » : le tiroir le dit et ne renvoie rien ; « Relire » d'abord.
 */
(function () {
  'use strict';
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const nf = (v, d) => v == null ? '—' : Number(v).toLocaleString('fr-BE', { minimumFractionDigits: d, maximumFractionDigits: d });
  const eur = v => v == null ? '—' : nf(v, 2) + ' €';
  const MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
  const jour = d => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(d || ''); return m ? (+m[3]) + ' ' + MOIS[+m[2] - 1] + ' ' + m[1] : '—'; };
  const ilYa = d => { const t = Date.parse((d || '') + 'T12:00:00'); if (!t) { return null; } return Math.max(0, Math.round((Date.now() - t) / 864e5)); };
  const VIEUX = 90;   // un relevé de plus de 90 jours : à mettre à jour (gris)

  let C = null, hote = null, api = null;

  function ouvrir(o) {
    C = { shop: String(o.shop), api: o.api || '../api/cockpit', apres: o.apres || null, vue: 'liste', L: null, err: null, filtre: 'actifs', ouvert: null, edit: null, conf: null,
      obs: null, obsId: null, el: o.element || null, elForm: null, msg: null, envoi: false, incertain: false, change: false };
    api = window.DashTfb.client(C, { okFaux: true, expire: 'tout' });
    if (o.observation) { C.vue = 'releve'; C.obsId = +o.observation; lireReleve(); }
    lireListe();
    monter();
  }
  function fermer() {
    if (!C || C.envoi) { return; }
    const a = C.change ? C.apres : null; C = null; monter();
    if (a) { a(); }
  }
  document.addEventListener('keydown', e => { if (C && e.key === 'Escape') { fermer(); } });

  function lireListe() {
    const c = C; c.err = null;
    api.get('/dashboard/concurrents').then(r => { if (C === c) { c.L = r; } }).catch(e => { if (C === c) { c.err = e.message; } }).finally(monter);
  }
  function lireReleve() {
    const c = C; c.obs = null; c.err = null;
    api.get('/dashboard/concurrents/observation', { id: c.obsId }).then(r => { if (C !== c) { return; } c.obs = r;
      const x = c.el ? r.elements.find(i => i.id === c.el) : null; c.elForm = x ? { id: x.id, nom: x.nom, prix: nf(x.prix, 2), promo: x.promo != null ? nf(x.promo, 2) : '' } : null; })
      .catch(e => { if (C === c) { c.err = e.message; } }).finally(monter);
  }
  function relire() { C.incertain = false; C.msg = null; C.conf = null; lireListe(); if (C.vue === 'releve') { lireReleve(); } monter(); }

  /** L'écriture : le compte du magasin ; refus, incertitude et erreur dits dans le tiroir. */
  function ecrire(chemin, corps, ok) {
    if (!C || C.envoi || C.incertain) { return; }
    const c = C; c.envoi = true; c.msg = null; monter();
    api.post(chemin, corps).then(r => { if (C !== c) { return; } c.change = true; c.conf = null; ok(r); })
      .catch(e => { if (C !== c) { return; } const j = e.corps || {};
        if (j.refus) { c.msg = { refus: true, t: j.texte || e.message }; }
        else if (j.incertain) { c.incertain = true; c.msg = { t: 'Issue incertaine : TF Buddy n’a pas répondu. Relisez avant de recommencer.' }; }
        else { c.msg = { t: 'Rien n’est changé : ' + e.message }; } })
      .finally(() => { if (C === c) { c.envoi = false; } monter(); });
  }

  /* ── Les concurrents ─────────────────────────────────────────────────────────────────────────────────────────── */
  function rendListe() {
    const L = C.L;
    if (!L) { return C.err ? `<p class="cnq-err">Les concurrents ne se lisent pas : ${esc(C.err)}. <button type="button" class="linklike" data-cnq="relire">Relire</button></p>` : '<p class="cnq-mu">Lecture dans TF Buddy…</p>'; }
    const vus = L.concurrents.filter(c => C.filtre === 'tous' || (C.filtre === 'actifs') === c.actif);
    const n = k => L.concurrents.filter(c => k === 'tous' || (k === 'actifs') === c.actif).length;
    const seg = `<div class="seg" role="group" aria-label="Concurrents">${[['actifs', 'Actifs'], ['inactifs', 'Inactifs'], ['tous', 'Tous']].map(([k, l]) => `<button type="button" class="${C.filtre === k ? 'is-on' : ''}" data-cnq-filtre="${k}">${l} · ${n(k)}</button>`).join('')}</div>`;
    const ligne = c => {
      const vieux = c.dernier && ilYa(c.dernier) > VIEUX;
      const desc = [c.type ? L.types[c.type] : (c.typeLu ? c.typeLu + ' (hors liste du panel)' : 'type à préciser'), c.ville, c.distance != null ? nf(c.distance, 1) + ' km' : ''].filter(Boolean).join(' · ');
      let h = `<tr class="${c.actif ? '' : 'cnq-inactif'}"><td><button type="button" class="cnq-nom" data-cnq-ouvrir="${c.id}" aria-expanded="${C.ouvert === c.id}">${esc(c.nom)}</button><span class="sub${c.type ? '' : ' cnq-ko'}">${esc(desc)}</span></td>
        <td class="num${vieux ? ' cnq-mu' : ''}">${c.dernier ? jour(c.dernier) : '—'}${vieux ? '<span class="sub">à mettre à jour</span>' : ''}</td><td class="num">${c.observations.length}</td>
        <td class="num"><button type="button" class="linklike" data-cnq-modifier="${c.id}">Modifier</button></td></tr>`;
      if (C.edit && C.edit.id === c.id) { h += `<tr class="cnq-form-l"><td colspan="4">${rendForm(c)}</td></tr>`; }
      else if (C.ouvert === c.id) {
        h += `<tr class="cnq-obs-l"><td colspan="4">${c.observations.length ? c.observations.map(o => `<div class="cnq-obs"><span>${jour(o.date)}${o.notes ? ' <span class="cnq-mu">· ' + esc(o.notes) + '</span>' : ''}</span><button type="button" class="linklike" data-cnq-releve="${o.id}">Voir les prix</button></div>`).join('') : '<p class="cnq-mu">Aucun relevé pour ce concurrent.</p>'}</td></tr>`;
      }
      return h;
    };
    return `<div class="cnq-barre">${seg}</div>
      ${vus.length ? `<table class="cnq-tab"><thead><tr><th>Concurrent</th><th class="num">Dernier relevé</th><th class="num">Relevés</th><th></th></tr></thead><tbody>${vus.map(ligne).join('')}</tbody></table>`
        : `<p class="cnq-mu">${L.concurrents.length ? 'Aucun concurrent pour ce filtre.' : 'Aucun concurrent pour ce magasin dans TF Buddy : un relevé terrain en crée un.'}</p>`}
      <p class="cnq-mu cnq-pied">Un concurrent naît d’un relevé terrain (« + Relevé terrain »). Désactivé, il garde ses relevés et sort des comparaisons du panel.</p>`;
  }
  function rendForm(c) {
    const F = C.edit, T = C.L.types, dis = C.envoi || C.incertain ? ' disabled' : '';
    const conf = C.conf === 'concurrent'
      ? `<div class="cnq-conf"><span class="cnq-ko">Supprimer ${esc(c.nom)} et ses ${c.observations.length} relevé${c.observations.length > 1 ? 's' : ''} dans TF Buddy ?</span><button type="button" class="btn btn--sm btn--danger" data-cnq="suppr-concurrent-ok"${dis}>Supprimer</button><button type="button" class="btn btn--sm btn--ghost" data-cnq="conf-non">Non</button></div>` : '';
    return `<div class="cnq-form">
      <label class="lg">Nom<input class="input" data-cnq-c="nom" value="${esc(F.nom)}" maxlength="120"></label>
      <label>Type<select class="input" data-cnq-c="type"><option value="">— à préciser</option>${Object.entries(T).map(([k, l]) => `<option value="${k}"${F.type === k ? ' selected' : ''}>${esc(l)}</option>`).join('')}</select></label>
      <label>Ville<input class="input" data-cnq-c="ville" value="${esc(F.ville)}" maxlength="80"></label>
      <label>Distance (km)<input class="input" data-cnq-c="distance" value="${esc(F.distance)}" inputmode="decimal"></label>
      <label class="cnq-actif"><input type="checkbox" data-cnq-c="actif"${F.actif ? ' checked' : ''}> Actif</label>
      <label class="lg">Notes<textarea class="input" data-cnq-c="notes" maxlength="500" rows="2">${esc(F.notes)}</textarea></label>
      </div>${conf}
      <div class="cnq-acts"><button type="button" class="btn btn--sm btn--primary${C.envoi ? ' is-busy' : ''}" data-cnq="enr-concurrent"${dis}>${C.envoi ? 'Envoi…' : 'Enregistrer dans TF Buddy'}</button><button type="button" class="btn btn--sm btn--ghost" data-cnq="annuler">Annuler</button><span class="cnq-sp"></span>${C.conf ? '' : `<button type="button" class="linklike cnq-ko" data-cnq="suppr-concurrent">Supprimer le concurrent</button>`}</div>`;
  }

  /* ── Un relevé et ses prix ───────────────────────────────────────────────────────────────────────────────────── */
  function rendReleve() {
    const R = C.obs;
    const retour = `<button type="button" class="linklike" data-cnq="retour">‹ Les concurrents</button>`;
    if (!R) { return retour + (C.err ? `<p class="cnq-err">Ce relevé ne se lit pas : ${esc(C.err)}</p>` : '<p class="cnq-mu">Lecture du relevé dans TF Buddy…</p>'); }
    const O = R.observation, dis = C.envoi || C.incertain ? ' disabled' : '';
    const ligne = i => {
      if (C.elForm && C.elForm.id === i.id) {
        const F = C.elForm;
        return `<tr class="cnq-form-l"><td colspan="4"><div class="cnq-form cnq-form-el">
          <label class="lg">Produit vu<input class="input" data-cnq-e="nom" value="${esc(F.nom)}" maxlength="150"></label>
          <label>Prix (€)<input class="input" data-cnq-e="prix" value="${esc(F.prix)}" inputmode="decimal"></label>
          <label>Promo (€)<input class="input" data-cnq-e="promo" value="${esc(F.promo)}" inputmode="decimal" placeholder="aucune"></label></div>
          ${C.conf === 'element' ? `<div class="cnq-conf"><span class="cnq-ko">Supprimer ce prix du relevé ?</span><button type="button" class="btn btn--sm btn--danger" data-cnq="suppr-element-ok"${dis}>Supprimer</button><button type="button" class="btn btn--sm btn--ghost" data-cnq="conf-non">Non</button></div>` : ''}
          <div class="cnq-acts"><button type="button" class="btn btn--sm btn--primary${C.envoi ? ' is-busy' : ''}" data-cnq="enr-element"${dis}>${C.envoi ? 'Envoi…' : 'Corriger dans TF Buddy'}</button><button type="button" class="btn btn--sm btn--ghost" data-cnq="annuler-el">Annuler</button><span class="cnq-sp"></span>${C.conf ? '' : '<button type="button" class="linklike cnq-ko" data-cnq="suppr-element">Supprimer ce prix</button>'}</div></td></tr>`;
      }
      const taille = i.taille ? nf(i.taille, 0) + ' ' + (i.unite === 'piece' ? 'pièce' : i.unite || '') : (i.unite === 'piece' ? 'à la pièce' : '—');
      return `<tr><td>${esc(i.nom) || '—'}${i.monProduit ? `<span class="sub">comparé à ${esc(i.monProduit)}</span>` : ''}</td><td class="num cnq-mu">${esc(taille)}</td><td class="num">${eur(i.prix)}${i.promo != null ? `<span class="sub">promo ${eur(i.promo)}</span>` : ''}</td><td class="num"><button type="button" class="linklike" data-cnq-el="${i.id}">Corriger</button></td></tr>`;
    };
    return `${retour}
      <div><h4>${esc(O.concurrentNom)} · relevé du ${jour(O.date)}</h4>${O.notes ? `<p class="cnq-mu">${esc(O.notes)}</p>` : ''}</div>
      ${R.elements.length ? `<table class="cnq-tab"><thead><tr><th>Produit vu</th><th class="num">Taille</th><th class="num">Prix</th><th></th></tr></thead><tbody>${R.elements.map(ligne).join('')}</tbody></table>` : '<p class="cnq-mu">Plus aucun prix dans ce relevé.</p>'}
      ${C.conf === 'observation' ? `<div class="cnq-conf"><span class="cnq-ko">Supprimer ce relevé et ses ${R.elements.length} prix dans TF Buddy ?</span><button type="button" class="btn btn--sm btn--danger" data-cnq="suppr-releve-ok"${dis}>Supprimer</button><button type="button" class="btn btn--sm btn--ghost" data-cnq="conf-non">Non</button></div>`
        : `<div class="cnq-acts"><span class="cnq-sp"></span><button type="button" class="linklike cnq-ko" data-cnq="suppr-releve">Supprimer ce relevé</button></div>`}`;
  }

  function monter() {
    if (!hote) { hote = document.createElement('div'); hote.className = 'cnq'; document.body.appendChild(hote); }
    if (!C) { hote.innerHTML = ''; return; }
    const magasin = window.DashTfb.etat(C.shop).connecte || (C.L && C.L.magasin);
    const msg = C.msg ? `<p class="${C.msg.fait ? 'cnq-fait' : C.msg.refus || C.incertain ? 'cnq-ko' : 'cnq-err'}" role="alert">${esc(C.msg.t)}${C.msg.refus ? ' ' + api.LIEN : ''}${C.incertain ? ' <button type="button" class="linklike" data-cnq="relire">Relire</button>' : ''}</p>` : '';
    hote.innerHTML = `<div class="cnq-fond" data-cnq="fermer"></div><aside class="cnq-tir" role="dialog" aria-modal="true" aria-labelledby="cnq-t">
      <button type="button" class="btn btn--sm btn--icon cnq-x" data-cnq="fermer" aria-label="Fermer">×</button>
      <div><h3 id="cnq-t">Les concurrents du magasin</h3><p class="cnq-mu">Lus et écrits dans le module Benchmark de TF Buddy.</p></div>
      ${magasin ? '' : `<p class="cnq-mu">Modifier ou supprimer se fait avec le compte TF Buddy du magasin.${api.LIEN}</p>`}
      ${msg}${C.vue === 'releve' ? rendReleve() : rendListe()}</aside>`;
    brancher();
  }

  const nombre = v => { const s = String(v == null ? '' : v).replace(/\s/g, '').replace(',', '.'); return s === '' ? null : (isFinite(+s) ? +s : NaN); };
  function brancher() {
    const on = (sel, ev, f) => hote.querySelectorAll(sel).forEach(n => n.addEventListener(ev, f));
    on('[data-act="tfb-connecter"]', 'click', () => api.connecter(() => { if (C) { C.msg = null; monter(); } }));
    on('[data-cnq-filtre]', 'click', e => { C.filtre = e.currentTarget.dataset.cnqFiltre; C.edit = null; monter(); });
    on('[data-cnq-ouvrir]', 'click', e => { const id = +e.currentTarget.dataset.cnqOuvrir; C.ouvert = C.ouvert === id ? null : id; C.edit = null; monter(); });
    on('[data-cnq-modifier]', 'click', e => { const c = C.L.concurrents.find(x => x.id === +e.currentTarget.dataset.cnqModifier); if (!c) { return; }
      C.edit = { id: c.id, nom: c.nom, type: c.type || '', ville: c.ville || '', distance: c.distance != null ? nf(c.distance, 1) : '', actif: c.actif, notes: c.notes || '' }; C.conf = null; C.msg = null; monter(); });
    on('[data-cnq-c]', 'input', e => { const k = e.target.dataset.cnqC; C.edit[k] = e.target.type === 'checkbox' ? e.target.checked : e.target.value; });
    on('[data-cnq-c]', 'change', e => { const k = e.target.dataset.cnqC; C.edit[k] = e.target.type === 'checkbox' ? e.target.checked : e.target.value; });
    on('[data-cnq-releve]', 'click', e => { C.vue = 'releve'; C.obsId = +e.currentTarget.dataset.cnqReleve; C.el = null; C.elForm = null; C.conf = null; C.msg = null; lireReleve(); monter(); });
    on('[data-cnq-el]', 'click', e => { const i = C.obs.elements.find(x => x.id === +e.currentTarget.dataset.cnqEl); if (i) { C.elForm = { id: i.id, nom: i.nom, prix: nf(i.prix, 2), promo: i.promo != null ? nf(i.promo, 2) : '' }; C.conf = null; C.msg = null; monter(); } });
    on('[data-cnq-e]', 'input', e => { C.elForm[e.target.dataset.cnqE] = e.target.value; });
    on('[data-cnq]', 'click', e => {
      if (e.currentTarget.dataset.cnq === 'fermer' && e.target !== e.currentTarget) { return; }
      const a = e.currentTarget.dataset.cnq;
      if (a === 'fermer') { fermer(); }
      else if (a === 'relire') { relire(); }
      else if (a === 'annuler') { C.edit = null; C.conf = null; C.msg = null; monter(); }
      else if (a === 'annuler-el') { C.elForm = null; C.conf = null; C.msg = null; monter(); }
      else if (a === 'retour') { C.vue = 'liste'; C.obs = null; C.elForm = null; C.conf = null; C.msg = null; if (C.change) { lireListe(); } monter(); }
      else if (a === 'conf-non') { C.conf = null; monter(); }
      else if (a === 'suppr-concurrent') { C.conf = 'concurrent'; monter(); }
      else if (a === 'suppr-element') { C.conf = 'element'; monter(); }
      else if (a === 'suppr-releve') { C.conf = 'observation'; monter(); }
      else if (a === 'enr-concurrent') {
        const F = C.edit, d = nombre(F.distance);
        if (!F.nom.trim()) { C.msg = { t: 'Le nom est attendu.' }; monter(); return; }
        if (Number.isNaN(d) || (d != null && d < 0)) { C.msg = { t: 'La distance : un nombre de kilomètres, 0 ou plus.' }; monter(); return; }
        ecrire('/dashboard/concurrents/concurrent', { id: F.id, nom: F.nom, type: F.type, ville: F.ville, distance: F.distance, actif: !!F.actif, notes: F.notes },
          r => { C.edit = null; C.msg = { t: r.nom + ' est enregistré dans TF Buddy.', fait: true }; lireListe(); });
      }
      else if (a === 'suppr-concurrent-ok') { const id = C.edit.id; ecrire('/dashboard/concurrents/supprimer', { quoi: 'concurrent', id }, () => { C.edit = null; C.ouvert = null; C.msg = { t: 'Le concurrent est supprimé dans TF Buddy.', fait: true }; lireListe(); }); }
      else if (a === 'enr-element') {
        const F = C.elForm, p = nombre(F.prix), q = nombre(F.promo);
        if (!F.nom.trim() || p == null || Number.isNaN(p) || p <= 0) { C.msg = { t: 'Le produit vu et son prix (plus grand que 0) sont attendus.' }; monter(); return; }
        if (Number.isNaN(q) || (q != null && (q <= 0 || q > p))) { C.msg = { t: 'Le prix promo : plus grand que 0 et pas plus que le prix.' }; monter(); return; }
        ecrire('/dashboard/concurrents/element', { observation: C.obsId, id: F.id, nom: F.nom, prix: F.prix, promo: F.promo }, () => { C.elForm = null; C.el = null; C.msg = { t: 'Prix corrigé dans TF Buddy.', fait: true }; lireReleve(); });
      }
      else if (a === 'suppr-element-ok') { const id = C.elForm.id; ecrire('/dashboard/concurrents/supprimer', { quoi: 'element', id, observation: C.obsId }, () => { C.elForm = null; C.el = null; C.msg = { t: 'Prix supprimé du relevé.', fait: true }; lireReleve(); }); }
      else if (a === 'suppr-releve-ok') { ecrire('/dashboard/concurrents/supprimer', { quoi: 'observation', id: C.obsId }, () => { C.vue = 'liste'; C.obs = null; C.msg = { t: 'Relevé supprimé dans TF Buddy.', fait: true }; lireListe(); }); }
    });
  }

  window.DashConcurrents = { ouvrir };
})();
