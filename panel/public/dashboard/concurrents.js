/*
 * Vendre › Concurrence › « Gérer les concurrents » (04/12/2026, reprise de l'audit E, gênants 5 et 6).
 * Un tiroir de la page Concurrence (dashboard.js, `rendConcurrence`) : les concurrents du magasin dans le module
 * Benchmark de TF Buddy — les modifier (nom, type de la liste du panel, ville, distance, actif, notes), les désactiver,
 * les supprimer — et leurs relevés : corriger ou supprimer un prix relevé par erreur, supprimer un relevé.
 * Routes de panel/src/concurrents_tfb.php ; les écritures avec le compte TF Buddy du magasin seul (DashTfb).
 *
 *   window.DashConcurrents.ouvrir({ shop, api, observation?, element?, vue?, apres })
 *     observation, element : ouvrir directement un relevé, le prix `element` en correction (« corriger » d'une ligne)
 *     vue : 'prix' ouvre « Prix comparés »
 *     apres() : appelé à la fermeture si quelque chose a changé (la page relit ses relevés)
 *
 * Le lot 4 (04/12/2026, confort 10 à 12 de l'audit E) : le filtre « À mettre à jour » (actifs sans relevé depuis 90 jours) ;
 * « Nouveau relevé » d'un concurrent (une date, une note, les prix de son dernier relevé recopiés, puis à corriger) ; la
 * qualité (0 à 10) et la note d'un prix ; l'onglet « Prix comparés » : la comparaison que TF Buddy calcule (mon prix, le
 * moins cher, la moyenne, le plus cher, l'écart au moins cher, le détail par concurrent), sa période et ses filtres.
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
  /** Un nombre jusqu'à `d` décimales, sans zéros de fin : 0,5 ; 1,25 ; 800 (05/12/2026, audit complet, part 5, B6). */
  const nfL = (v, d) => v == null ? '—' : Number(v).toLocaleString('fr-BE', { minimumFractionDigits: 0, maximumFractionDigits: d });
  /** Un montant à remettre dans un champ : sans séparateur de milliers, que le serveur relit (05/12/2026, audit complet, part 5, B7). */
  const champ2 = v => v == null ? '' : Number(v).toLocaleString('fr-BE', { minimumFractionDigits: 2, maximumFractionDigits: 2, useGrouping: false });
  /** « aujourd'hui », « hier », « il y a 3 jours » (05/12/2026, audit complet, part 5, B8). */
  const depuis = n => n === 0 ? 'aujourd’hui' : n === 1 ? 'hier' : 'il y a ' + n + ' jours';
  const ilYa = d => { const t = Date.parse((d || '') + 'T12:00:00'); if (!t) { return null; } return Math.max(0, Math.round((Date.now() - t) / 864e5)); };
  const VIEUX = 90;   // un relevé de plus de 90 jours : à mettre à jour (gris)
  const jourIso = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  const decale = (j, n) => { const d = new Date(j + 'T12:00:00'); d.setDate(d.getDate() + n); return jourIso(d); };
  /** Un actif sans relevé depuis 90 jours (ou jamais) : à mettre à jour. */
  const aMettreAJour = c => c.actif && (!c.dernier || ilYa(c.dernier) > VIEUX);
  const FILTRES = { actifs: c => c.actif, maj: aMettreAJour, inactifs: c => !c.actif, tous: () => true };

  let C = null, hote = null, api = null;

  function ouvrir(o) {
    const auj = jourIso(new Date());
    C = { shop: String(o.shop), api: o.api || '../api/cockpit', apres: o.apres || null, vue: 'liste', L: null, err: null, filtre: 'actifs', ouvert: null, edit: null, conf: null,
      obs: null, obsId: null, el: o.element || null, elForm: null, msg: null, envoi: false, incertain: false, change: false, nouveau: null,
      P: null, Perr: null, pdu: decale(auj, -29), pau: auj, pq: '', psigne: 'tous', pmin: 1, pouvert: null };
    api = window.DashTfb.client(C, { okFaux: true, expire: 'tout' });
    if (o.observation) { C.vue = 'releve'; C.obsId = +o.observation; lireReleve(); }
    else if (o.vue === 'prix') { C.vue = 'prix'; lirePrix(); }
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
  /** Le formulaire d'un prix relevé : aussi ma catégorie, mon produit, l'unité et la taille (audit fonctionnel du 04/12/2026, 7, Différent 4). */
  const formEl = x => ({ id: x.id, nom: x.nom, prix: champ2(x.prix), promo: x.promo != null ? champ2(x.promo) : '', qualite: x.qualite != null ? String(x.qualite) : '', notes: x.notes || '',
    categorie: x.categorie ? String(x.categorie) : '', produit: x.produit ? String(x.produit) : '', unite: x.unite || '', taille: x.taille != null ? String(x.taille).replace('.', ',') : '' });
  function lireReleve() {
    const c = C; c.obs = null; c.err = null;
    api.get('/dashboard/concurrents/observation', { id: c.obsId }).then(r => { if (C !== c) { return; } c.obs = r;
      const x = c.el ? r.elements.find(i => i.id === c.el) : null; c.elForm = x ? formEl(x) : null; })
      .catch(e => { if (C === c) { c.err = e.message; } }).finally(monter);
  }
  function lirePrix() {
    const c = C; c.P = null; c.Perr = null;
    api.get('/dashboard/concurrents/prix', { du: c.pdu, au: c.pau }).then(r => { if (C === c) { c.P = r; } }).catch(e => { if (C === c) { c.Perr = e.message; } }).finally(monter);
  }
  function relire() { C.incertain = false; C.msg = null; C.conf = null; lireListe(); if (C.vue === 'releve') { lireReleve(); } if (C.vue === 'prix') { lirePrix(); } monter(); }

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
    const vus = L.concurrents.filter(FILTRES[C.filtre] || FILTRES.tous);
    const n = k => L.concurrents.filter(FILTRES[k]).length;
    const seg = `<div class="seg" role="group" aria-label="Concurrents">${[['actifs', 'Actifs'], ['maj', 'À mettre à jour'], ['inactifs', 'Inactifs'], ['tous', 'Tous']].map(([k, l]) => `<button type="button" class="${C.filtre === k ? 'is-on' : ''}" data-cnq-filtre="${k}">${l} · ${n(k)}</button>`).join('')}</div>`;
    const ligne = c => {
      const vieux = c.dernier && ilYa(c.dernier) > VIEUX;
      const desc = [c.type ? L.types[c.type] : (c.typeLu ? c.typeLu + ' (hors liste du panel)' : 'type à préciser'), c.ville, c.distance != null ? nf(c.distance, 1) + ' km' : ''].filter(Boolean).join(' · ');
      let h = `<tr class="${c.actif ? '' : 'cnq-inactif'}"><td><button type="button" class="cnq-nom" data-cnq-ouvrir="${c.id}" aria-expanded="${C.ouvert === c.id}">${esc(c.nom)}</button><span class="sub${c.type ? '' : ' cnq-ko'}">${esc(desc)}</span></td>
        <td class="num${vieux ? ' cnq-mu' : ''}">${c.dernier ? jour(c.dernier) : '—'}${vieux ? '<span class="sub">à mettre à jour</span>' : ''}</td><td class="num">${c.observations.length}</td>
        <td class="num"><button type="button" class="linklike" data-cnq-modifier="${c.id}">Modifier</button></td></tr>`;
      if (C.edit && C.edit.id === c.id) { h += `<tr class="cnq-form-l"><td colspan="4">${rendForm(c)}</td></tr>`; }
      else if (C.ouvert === c.id) {
        h += `<tr class="cnq-obs-l"><td colspan="4">${c.observations.length ? c.observations.map(o => `<div class="cnq-obs"><span>${jour(o.date)}${o.notes ? ' <span class="cnq-mu">· ' + esc(o.notes) + '</span>' : ''}</span><button type="button" class="linklike" data-cnq-releve="${o.id}">Voir les prix</button></div>`).join('') : '<p class="cnq-mu">Aucun relevé pour ce concurrent : un relevé terrain en crée un.</p>'}
          ${c.observations.length ? (C.nouveau && C.nouveau.id === c.id ? rendNouveau(c) : `<div class="cnq-acts"><button type="button" class="linklike" data-cnq-nouveau="${c.id}">Nouveau relevé</button><span class="cnq-mu">les prix du dernier relevé recopiés à une date, à corriger ensuite</span></div>`) : ''}</td></tr>`;
      }
      return h;
    };
    return `<div class="cnq-barre">${seg}</div>
      ${vus.length ? `<table class="cnq-tab"><thead><tr><th>Concurrent</th><th class="num">Dernier relevé</th><th class="num">Relevés</th><th></th></tr></thead><tbody>${vus.map(ligne).join('')}</tbody></table>`
        : `<p class="cnq-mu">${L.concurrents.length ? 'Aucun concurrent pour ce filtre.' : 'Aucun concurrent pour ce magasin dans TF Buddy : un relevé terrain en crée un.'}</p>`}
      <p class="cnq-mu cnq-pied">Un concurrent naît d’un relevé terrain (« + Relevé terrain »). Désactivé, il garde ses relevés et sort des comparaisons du panel. À mettre à jour : actif, sans relevé depuis ${VIEUX} jours.</p>`;
  }
  /** « Nouveau relevé » : une date, une note ; les prix du dernier relevé y sont recopiés (le « cloner » du panel). */
  function rendNouveau(c) {
    const F = C.nouveau, dis = C.envoi || C.incertain ? ' disabled' : '';
    return `<div class="cnq-form cnq-form-nv">
      <label>Date du relevé<input class="input" type="date" data-cnq-n="date" value="${esc(F.date)}" max="${jourIso(new Date())}"></label>
      <label>Note<input class="input" data-cnq-n="notes" value="${esc(F.notes)}" maxlength="250" placeholder="facultative"></label>
      <p class="cnq-mu lg">Les prix du relevé du ${jour(c.dernier)} y sont recopiés : corrigez ensuite ceux qui ont changé, supprimez ceux qui ne sont plus en vente.</p></div>
      <div class="cnq-acts"><button type="button" class="btn btn--sm btn--primary${C.envoi ? ' is-busy' : ''}" data-cnq="creer-releve"${dis}>${C.envoi ? 'Création…' : 'Créer dans TF Buddy'}</button><button type="button" class="btn btn--sm btn--ghost" data-cnq="annuler-nv">Annuler</button></div>`;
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
    // Les choix du panel : ses catégories, ses produits en vente (filtrés par la catégorie), ses unités ; ce que le prix
    // porte déjà et qui n'y est plus reste proposé, pour ne pas l'effacer sans le vouloir.
    const choix = (vide, L, v, nom) => `<option value="">${vide}</option>${L.map(([k, l]) => `<option value="${esc(k)}"${String(k) === v ? ' selected' : ''}>${esc(l)}</option>`).join('')}${v && !L.some(([k]) => String(k) === v) ? `<option value="${esc(v)}" selected>${esc(nom || v)}</option>` : ''}`;
    const listes = (F, i) => {
      const cats = (R.categories || []).map(c => [c.id, c.nom]), prods = (R.produits || []).filter(p => !F.categorie || String(p.categorie) === F.categorie).map(p => [p.id, p.nom]);
      const off = R.produits ? '' : ' disabled title="Les produits du magasin ne se lisent pas dans TF Buddy"';
      return `<label>Ma catégorie<select class="input" data-cnq-e="categorie"${off}>${choix('—', cats, F.categorie, 'Catégorie ' + F.categorie)}</select></label>
          <label class="lg2">Mon produit<select class="input" data-cnq-e="produit"${off}>${choix('—', prods, F.produit, F.produit === String(i.produit || '') && i.monProduit ? i.monProduit : 'Produit ' + F.produit)}</select></label>
          <label>Unité<select class="input" data-cnq-e="unite">${choix('—', Object.entries(R.unites || {}), F.unite)}</select></label>
          <label>Taille<input class="input" data-cnq-e="taille" value="${esc(F.taille)}" inputmode="decimal" placeholder="—"></label>`;
    };
    const ligne = i => {
      if (C.elForm && C.elForm.id === i.id) {
        const F = C.elForm;
        return `<tr class="cnq-form-l"><td colspan="4"><div class="cnq-form cnq-form-el">
          <label class="lg">Produit vu<input class="input" data-cnq-e="nom" value="${esc(F.nom)}" maxlength="150"></label>
          <label>Prix (€)<input class="input" data-cnq-e="prix" value="${esc(F.prix)}" inputmode="decimal"></label>
          <label>Promo (€)<input class="input" data-cnq-e="promo" value="${esc(F.promo)}" inputmode="decimal" placeholder="aucune"></label>
          ${listes(F, i)}
          <label>Qualité (0 à 10)<input class="input" data-cnq-e="qualite" value="${esc(F.qualite)}" inputmode="numeric" maxlength="2" placeholder="—"></label>
          <label class="lg3">Note<input class="input" data-cnq-e="notes" value="${esc(F.notes)}" maxlength="250" placeholder="facultative"></label></div>
          ${C.conf === 'element' ? `<div class="cnq-conf"><span class="cnq-ko">Supprimer ce prix du relevé ?</span><button type="button" class="btn btn--sm btn--danger" data-cnq="suppr-element-ok"${dis}>Supprimer</button><button type="button" class="btn btn--sm btn--ghost" data-cnq="conf-non">Non</button></div>` : ''}
          <div class="cnq-acts"><button type="button" class="btn btn--sm btn--primary${C.envoi ? ' is-busy' : ''}" data-cnq="enr-element"${dis}>${C.envoi ? 'Envoi…' : 'Corriger dans TF Buddy'}</button><button type="button" class="btn btn--sm btn--ghost" data-cnq="annuler-el">Annuler</button><span class="cnq-sp"></span>${C.conf ? '' : '<button type="button" class="linklike cnq-ko" data-cnq="suppr-element">Supprimer ce prix</button>'}</div></td></tr>`;
      }
      const taille = i.taille ? nfL(i.taille, 3) + ' ' + (i.unite === 'piece' ? 'pièce' : i.unite || '') : (i.unite === 'piece' ? 'à la pièce' : '—');
      const sous = [i.monProduit ? 'comparé à ' + esc(i.monProduit) : '', i.qualite != null ? 'qualité ' + i.qualite + '/10' : '', i.notes ? esc(i.notes) : ''].filter(Boolean).join(' · ');
      return `<tr><td>${esc(i.nom) || '—'}${sous ? `<span class="sub">${sous}</span>` : ''}</td><td class="num cnq-mu">${esc(taille)}</td><td class="num">${eur(i.prix)}${i.promo != null ? `<span class="sub">promo ${eur(i.promo)}</span>` : ''}</td><td class="num"><button type="button" class="linklike" data-cnq-el="${i.id}">Corriger</button></td></tr>`;
    };
    return `${retour}
      <div><h4>${esc(O.concurrentNom)} · relevé du ${jour(O.date)}</h4>${O.notes ? `<p class="cnq-mu">${esc(O.notes)}</p>` : ''}</div>
      ${R.elements.length ? `<table class="cnq-tab"><thead><tr><th>Produit vu</th><th class="num">Taille</th><th class="num">Prix</th><th></th></tr></thead><tbody>${R.elements.map(ligne).join('')}</tbody></table>` : '<p class="cnq-mu">Plus aucun prix dans ce relevé.</p>'}
      ${C.conf === 'observation' ? `<div class="cnq-conf"><span class="cnq-ko">Supprimer ce relevé et ses ${R.elements.length} prix dans TF Buddy ?</span><button type="button" class="btn btn--sm btn--danger" data-cnq="suppr-releve-ok"${dis}>Supprimer</button><button type="button" class="btn btn--sm btn--ghost" data-cnq="conf-non">Non</button></div>`
        : `<div class="cnq-acts"><span class="cnq-sp"></span><button type="button" class="linklike cnq-ko" data-cnq="suppr-releve">Supprimer ce relevé</button></div>`}`;
  }

  /* ── Prix comparés : la comparaison que TF Buddy calcule (lot 4, confort 12) ──────────────────────────────────────
   * L'écart et ses moyennes viennent du serveur, recalculés dans le bon sens (05/12/2026, décision 16 de l'audit
   * complet : positif = le magasin est plus cher) ; `aVerifier` (au-delà de ±50 %) grise l'écart, sans bordeaux. */
  const ecartCl = x => x.ecartPct == null || x.aVerifier ? 'cnq-mu' : x.ecartPct > 10 ? 'cnq-ko' : '';
  /* Les deux moyennes, sous le tableau : tous les écarts, puis sans ceux à vérifier (une seule s'il n'y en a aucun). */
  const moyennes = K => {
    if (K.ecartMoyen == null) { return ''; }
    const v = n => `<span class="v">${signe(n)}</span>`;
    return `<p class="cnq-mu cnq-moy">En moyenne face au moins cher : ${v(K.ecartMoyen)}${K.aVerifier ? ` · ${v(K.ecartMoyenSur)} sans ${K.aVerifier > 1 ? 'les ' + K.aVerifier + ' écarts' : 'l’écart'} à vérifier` : ''}.</p>`;
  };
  const signe = v => v == null ? '—' : (v > 0 ? '+ ' : v < 0 ? '− ' : '') + nf(Math.abs(v), 1) + ' %';
  function rendPrix() {
    const raccs = [[29, '30 jours'], [89, '90 jours'], [364, '12 mois']].map(([n, l]) => { const du = decale(jourIso(new Date()), -n), on = C.pdu === du && C.pau === jourIso(new Date());
      return `<button type="button" class="linklike${on ? ' cnq-on' : ''}" data-cnq-racc="${n}">${l}</button>`; }).join(' · ');
    const barre = `<div class="cnq-barre cnq-barre-p"><label class="cnq-mu">Du <input class="input" type="date" data-cnq-p="pdu" value="${esc(C.pdu)}" max="${jourIso(new Date())}"></label><label class="cnq-mu">au <input class="input" type="date" data-cnq-p="pau" value="${esc(C.pau)}" max="${jourIso(new Date())}"></label><span class="cnq-mu">${raccs}</span></div>`;
    const P = C.P;
    if (!P) { return barre + (C.Perr ? `<p class="cnq-err">La comparaison ne se lit pas : ${esc(C.Perr)}. <button type="button" class="linklike" data-cnq="relire">Relire</button></p>` : '<p class="cnq-mu">Lecture de la comparaison dans TF Buddy…</p>'); }
    const K = P.kpi;
    const res = `<p class="cnq-mu">${K.produits} produit${K.produits > 1 ? 's' : ''} comparé${K.produits > 1 ? 's' : ''} à ${K.concurrents} concurrent${K.concurrents > 1 ? 's' : ''}, ${K.comparaisons} prix relevé${K.comparaisons > 1 ? 's' : ''}${K.dernier ? ` · dernier relevé le ${jour(K.dernier)}${K.fraicheur != null ? ` (${depuis(K.fraicheur)})` : ''}` : ''}.</p>`;
    const q = C.pq.trim().toLocaleLowerCase('fr');
    const vus = P.produits.filter(x => (!q || x.nom.toLocaleLowerCase('fr').includes(q)) && x.comparaisons >= C.pmin
      && (C.psigne === 'tous' || (C.psigne === 'plus' ? (x.ecart || 0) > 0.005 : C.psigne === 'moins' ? (x.ecart || 0) < -0.005 : x.ecart != null && Math.abs(x.ecart) <= 0.005)));
    const filtres = `<div class="cnq-barre"><input class="input cnq-q" type="search" data-cnq-p="pq" value="${esc(C.pq)}" placeholder="Un produit" aria-label="Chercher un produit">
      <div class="seg" role="group" aria-label="Écart">${[['tous', 'Tous'], ['plus', 'Plus cher'], ['moins', 'Moins cher'], ['egal', 'Égal']].map(([k, l]) => `<button type="button" class="${C.psigne === k ? 'is-on' : ''}" data-cnq-signe="${k}">${l}</button>`).join('')}</div>
      <label class="cnq-mu">au moins <select class="input" data-cnq-p="pmin">${[1, 2, 3, 5].map(n => `<option value="${n}"${C.pmin === n ? ' selected' : ''}>${n} prix</option>`).join('')}</select></label></div>`;
    const ligne = x => {
      const o = C.pouvert === x.id;
      let h = `<tr><td><button type="button" class="cnq-nom" data-cnq-pouvrir="${x.id}" aria-expanded="${o}">${esc(x.nom)}</button><span class="sub">${x.concurrents} concurrent${x.concurrents > 1 ? 's' : ''} · ${x.comparaisons} prix${x.promos ? ` · ${x.promos} en promo` : ''}${x.vuLe ? ' · vu le ' + jour(x.vuLe) : ''}</span></td>
        <td class="num">${x.sansPrix ? '<span class="cnq-mu">sans prix</span>' : eur(x.monPrix)}</td><td class="num">${eur(x.min)}</td><td class="num cnq-mu">${eur(x.moy)}</td><td class="num cnq-mu">${eur(x.max)}</td><td class="num ${ecartCl(x)}">${signe(x.ecartPct)}${x.aVerifier ? '<span class="sub">unité à vérifier</span>' : ''}</td></tr>`;
      if (o) { h += `<tr class="cnq-obs-l"><td colspan="6">${x.detail.length ? x.detail.map(d => `<div class="cnq-obs"><span>${esc(d.concurrent)} <span class="cnq-mu">· vu le ${jour(d.vuLe)}</span></span><span class="num">${eur(d.prix)} <span class="${ecartCl(d)}">${signe(d.ecartPct)}</span></span></div>`).join('') : `<p class="cnq-mu">${P.detailLu ? 'Pas de détail par concurrent sur cette période.' : 'TF Buddy ne rend pas le détail par concurrent.'}</p>`}</td></tr>`; }
      return h;
    };
    return barre + res + filtres + (vus.length ? `<table class="cnq-tab"><thead><tr><th>Mon produit</th><th class="num">Mon prix</th><th class="num">Moins cher</th><th class="num">Moyenne</th><th class="num">Plus cher</th><th class="num">Écart</th></tr></thead><tbody>${vus.map(ligne).join('')}</tbody></table>${moyennes(K)}`
      : `<p class="cnq-mu">${P.produits.length ? 'Aucun produit pour ces filtres.' : 'Aucun prix relevé rattaché à un produit du magasin sur cette période.'}</p>`)
      + `<p class="cnq-mu cnq-pied">Prix calculés par TF Buddy sur les relevés rattachés à un produit du magasin, le dernier prix de chaque concurrent (promo comprise). Écart : mon prix face au moins cher ; en bordeaux, plus de 10 % au-dessus ; en gris, plus de ${P.seuil || 50} % d’écart.</p>`;
  }

  function monter() {
    if (!hote) { hote = document.createElement('div'); hote.className = 'cnq'; document.body.appendChild(hote); }
    if (!C) { hote.innerHTML = ''; return; }
    const magasin = window.DashTfb.etat(C.shop).connecte || (C.L && C.L.magasin);
    const msg = C.msg ? `<p class="${C.msg.fait ? 'cnq-fait' : C.msg.refus || C.incertain ? 'cnq-ko' : 'cnq-err'}" role="alert">${esc(C.msg.t)}${C.msg.refus ? ' ' + api.LIEN : ''}${C.incertain ? ' <button type="button" class="linklike" data-cnq="relire">Relire</button>' : ''}</p>` : '';
    hote.innerHTML = `<div class="cnq-fond" data-cnq="fermer"></div><aside class="cnq-tir" role="dialog" aria-modal="true" aria-labelledby="cnq-t">
      <button type="button" class="btn btn--sm btn--icon cnq-x" data-cnq="fermer" aria-label="Fermer">×</button>
      <div><h3 id="cnq-t">Les concurrents du magasin</h3><p class="cnq-mu">Lus et écrits dans le module Benchmark de TF Buddy.</p></div>
      <nav class="page-tabs cnq-ong" aria-label="Les concurrents">${[['liste', 'Concurrents'], ['prix', 'Prix comparés']].map(([k, l]) => `<button type="button" class="page-tabs__tab${(C.vue === 'prix') === (k === 'prix') ? ' is-on' : ''}" data-cnq-vue="${k}">${l}</button>`).join('')}</nav>
      ${magasin || C.vue === 'prix' ? '' : `<p class="cnq-mu">Modifier ou supprimer se fait avec le compte TF Buddy du magasin.${api.LIEN}</p>`}
      ${msg}${C.vue === 'releve' ? rendReleve() : C.vue === 'prix' ? rendPrix() : rendListe()}</aside>`;
    brancher();
  }

  const nombre = v => { const s = String(v == null ? '' : v).replace(/\s/g, '').replace(',', '.'); return s === '' ? null : (isFinite(+s) ? +s : NaN); };
  function brancher() {
    const on = (sel, ev, f) => hote.querySelectorAll(sel).forEach(n => n.addEventListener(ev, f));
    on('[data-act="tfb-connecter"]', 'click', () => api.connecter(() => { if (C) { C.msg = null; monter(); } }));
    on('[data-cnq-filtre]', 'click', e => { C.filtre = e.currentTarget.dataset.cnqFiltre; C.edit = null; monter(); });
    on('[data-cnq-vue]', 'click', e => { const v = e.currentTarget.dataset.cnqVue; if (C.envoi) { return; } C.msg = null; C.conf = null; C.elForm = null; C.nouveau = null;
      if (v === 'prix') { C.vue = 'prix'; if (!C.P) { lirePrix(); } } else { C.vue = 'liste'; C.obs = null; if (C.change) { lireListe(); } } monter(); });
    on('[data-cnq-nouveau]', 'click', e => { C.nouveau = { id: +e.currentTarget.dataset.cnqNouveau, date: jourIso(new Date()), notes: '' }; C.msg = null; monter(); });
    on('[data-cnq-n]', 'input', e => { C.nouveau[e.target.dataset.cnqN] = e.target.value; });
    on('[data-cnq-racc]', 'click', e => { C.pau = jourIso(new Date()); C.pdu = decale(C.pau, -(+e.currentTarget.dataset.cnqRacc)); C.pouvert = null; lirePrix(); monter(); });
    on('[data-cnq-p]', 'change', e => { const k = e.target.dataset.cnqP, v = e.target.value;
      if (k === 'pmin') { C.pmin = +v; monter(); } else if (k === 'pq') { C.pq = v; monter(); }
      else if (/^\d{4}-\d{2}-\d{2}$/.test(v)) { C[k] = v; if (C.pdu <= C.pau) { C.pouvert = null; lirePrix(); } else { C.Perr = 'la date de début vient après celle de fin'; C.P = null; } monter(); } });
    on('input[data-cnq-p="pq"]', 'input', e => { C.pq = e.target.value; const pos = e.target.selectionStart; monter(); const n = hote.querySelector('input[data-cnq-p="pq"]'); if (n) { n.focus(); n.setSelectionRange(pos, pos); } });
    on('[data-cnq-signe]', 'click', e => { C.psigne = e.currentTarget.dataset.cnqSigne; monter(); });
    on('[data-cnq-pouvrir]', 'click', e => { const id = +e.currentTarget.dataset.cnqPouvrir; C.pouvert = C.pouvert === id ? null : id; monter(); });
    on('[data-cnq-ouvrir]', 'click', e => { const id = +e.currentTarget.dataset.cnqOuvrir; C.ouvert = C.ouvert === id ? null : id; C.edit = null; monter(); });
    on('[data-cnq-modifier]', 'click', e => { const c = C.L.concurrents.find(x => x.id === +e.currentTarget.dataset.cnqModifier); if (!c) { return; }
      C.edit = { id: c.id, nom: c.nom, type: c.type || '', ville: c.ville || '', distance: c.distance != null ? nf(c.distance, 1) : '', actif: c.actif, notes: c.notes || '' }; C.conf = null; C.msg = null; monter(); });
    on('[data-cnq-c]', 'input', e => { const k = e.target.dataset.cnqC; C.edit[k] = e.target.type === 'checkbox' ? e.target.checked : e.target.value; });
    on('[data-cnq-c]', 'change', e => { const k = e.target.dataset.cnqC; C.edit[k] = e.target.type === 'checkbox' ? e.target.checked : e.target.value; });
    on('[data-cnq-releve]', 'click', e => { C.vue = 'releve'; C.obsId = +e.currentTarget.dataset.cnqReleve; C.el = null; C.elForm = null; C.conf = null; C.msg = null; lireReleve(); monter(); });
    on('[data-cnq-el]', 'click', e => { const i = C.obs.elements.find(x => x.id === +e.currentTarget.dataset.cnqEl); if (i) { C.elForm = formEl(i); C.conf = null; C.msg = null; monter(); } });
    on('[data-cnq-e]', 'input', e => { C.elForm[e.target.dataset.cnqE] = e.target.value; });
    // Une autre catégorie : la liste de mes produits se refiltre ; un produit d'une autre catégorie est retiré.
    on('[data-cnq-e="categorie"]', 'change', e => { const F = C.elForm; F.categorie = e.target.value;
      const p = (C.obs.produits || []).find(x => String(x.id) === F.produit); if (F.categorie && p && String(p.categorie) !== F.categorie) { F.produit = ''; } monter(); });
    on('[data-cnq]', 'click', e => {
      if (e.currentTarget.dataset.cnq === 'fermer' && e.target !== e.currentTarget) { return; }
      const a = e.currentTarget.dataset.cnq;
      if (a === 'fermer') { fermer(); }
      else if (a === 'relire') { relire(); }
      else if (a === 'annuler') { C.edit = null; C.conf = null; C.msg = null; monter(); }
      else if (a === 'annuler-nv') { C.nouveau = null; C.msg = null; monter(); }
      else if (a === 'creer-releve') {
        const F = C.nouveau;
        if (!/^\d{4}-\d{2}-\d{2}$/.test(F.date || '') || F.date > jourIso(new Date())) { C.msg = { t: 'La date du relevé : aujourd’hui ou un jour passé.' }; monter(); return; }
        ecrire('/dashboard/concurrents/releve', { concurrent: F.id, date: F.date, notes: F.notes }, r => { C.nouveau = null; C.vue = 'releve'; C.obsId = r.observation; C.el = null; C.elForm = null;
          C.msg = { t: `Relevé du ${jour(F.date)} créé dans TF Buddy : ${r.copies} prix recopiés. Corrigez ceux qui ont changé.`, fait: true }; lireReleve(); lireListe(); });
      }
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
        const ql = nombre(F.qualite), t = nombre(F.taille);
        if (Number.isNaN(ql) || (ql != null && (ql < 0 || ql > 10 || Math.floor(ql) !== ql))) { C.msg = { t: 'La qualité : un nombre entier de 0 à 10.' }; monter(); return; }
        if (Number.isNaN(t) || (t != null && t <= 0)) { C.msg = { t: 'La taille : un nombre plus grand que 0.' }; monter(); return; }
        // Sans les produits du magasin, ma catégorie et mon produit restent tels quels (rien n'est envoyé pour eux).
        const lies = C.obs.produits ? { categorie: F.categorie, produit: F.produit } : {};
        ecrire('/dashboard/concurrents/element', Object.assign({ observation: C.obsId, id: F.id, nom: F.nom, prix: F.prix, promo: F.promo, qualite: F.qualite, notes: F.notes, unite: F.unite, taille: F.taille }, lies), () => { C.elForm = null; C.el = null; C.msg = { t: 'Prix corrigé dans TF Buddy.', fait: true }; lireReleve(); });
      }
      else if (a === 'suppr-element-ok') { const id = C.elForm.id; ecrire('/dashboard/concurrents/supprimer', { quoi: 'element', id, observation: C.obsId }, () => { C.elForm = null; C.el = null; C.msg = { t: 'Prix supprimé du relevé.', fait: true }; lireReleve(); }); }
      else if (a === 'suppr-releve-ok') { ecrire('/dashboard/concurrents/supprimer', { quoi: 'observation', id: C.obsId }, () => { C.vue = 'liste'; C.obs = null; C.msg = { t: 'Relevé supprimé dans TF Buddy.', fait: true }; lireListe(); }); }
    });
  }

  window.DashConcurrents = { ouvrir };
})();
