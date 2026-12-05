/*
 * Dashboard magasin › l'aperçu des documents (03/12/2026 ; Sam : « bien retravailler aussi les pdf et leur output (niveau
 * design system) »). Les PDF du dashboard (Achats, Caisse, Factures, Produits), composés au gabarit des documents
 * (panel/src/doc_magasin.php), s'ouvrent ici au lieu d'un onglet anonyme : la pièce dans la page, son nom de fichier, et
 * Télécharger, Imprimer, l'original TF Buddy (s'il y en a un), Fermer. Au téléphone, où un PDF ne s'affiche pas dans une
 * page, le fichier s'ouvre (ou se télécharge) directement. Un CSV se télécharge.
 *
 *   DashDoc.ouvrir({ url, entetes, titre, original, debut, err })
 *     url       l'adresse du document (sans `original`), sur l'API du cockpit
 *     entetes   () => Promise<en-têtes> : le jeton TF Buddy du magasin (DashTfb), comme pour les lectures
 *     titre     ce que la fenêtre annonce (« Facture F-3-2026-0102 »)
 *     original  true : le bouton « Original TF Buddy » (url + original=1)
 *     debut     'original' : la fenêtre s'ouvre sur l'original, « Notre version » à côté (le détail des pertes : ses
 *               raisons, employés, heures et incidents ne sont que chez TF Buddy ; décisions de l'audit du 04/12/2026, 09)
 *     err       (message) => … : dire l'échec dans l'écran appelant
 */
(function () {
  'use strict';
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const st = { el: null, url: null, fichier: '', titre: '', o: null, original: false, busy: false, err: '', seulOriginal: false, retour: null };

  /** Le nom du fichier que le serveur annonce (Content-Disposition), sinon un nom sûr tiré du titre. */
  function nomDe(r, repli, type) {
    const cd = r.headers.get('Content-Disposition') || '';
    const m = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(cd);
    if (m) { try { return decodeURIComponent(m[1]); } catch (e) { return m[1]; } }
    const ext = /csv/.test(type) ? '.csv' : (/html/.test(type) ? '.html' : '.pdf');
    return (String(repli || 'document').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^A-Za-z0-9.-]+/g, '-').replace(/^-+|-+$/g, '') || 'document') + ext;
  }
  const telephone = () => window.matchMedia && window.matchMedia('(max-width:700px)').matches;
  function lire(url) {
    return Promise.resolve(st.o && st.o.entetes ? st.o.entetes() : {}).then(h => fetch(url, { headers: h || {}, credentials: 'same-origin' }))
      .then(r => r.ok ? r.blob().then(b => ({ b, r })) : r.json().catch(() => ({})).then(j => { throw new Error(j.error || 'Ce document n’est pas disponible.'); }));
  }
  function telecharger(u, nom) {
    const a = document.createElement('a'); a.href = u; a.download = nom; document.body.appendChild(a); a.click(); a.remove();
  }
  function liberer() { if (st.url) { const u = st.url; setTimeout(() => URL.revokeObjectURL(u), 60000); st.url = null; } }
  function fermer() {
    liberer();
    if (st.el) { st.el.remove(); st.el = null; }
    document.removeEventListener('keydown', clavier);
    // (05/12/2026, audit complet, part 4, A8) Le focus revient au bouton qui a ouvert la pièce, s'il est encore là.
    const r = st.retour; st.retour = null;
    if (r && r.isConnected && typeof r.focus === 'function') { r.focus(); }
  }
  function clavier(e) {
    if (e.key === 'Escape') { fermer(); return; }
    // (05/12/2026, audit complet, part 4, A8) Tab reste dans la fenêtre : du dernier bouton au premier, et l'inverse.
    if (e.key !== 'Tab' || !st.el) { return; }
    const F = Array.prototype.slice.call(st.el.querySelectorAll('.doc-modale button:not([disabled]), .doc-modale iframe'));
    if (!F.length) { return; }
    const i = F.indexOf(document.activeElement);
    if (e.shiftKey ? i <= 0 : (i < 0 || i === F.length - 1)) { e.preventDefault(); F[e.shiftKey ? F.length - 1 : 0].focus(); }
  }

  function rendre() {
    const avant = st.el && st.el.contains(document.activeElement) ? document.activeElement.getAttribute('data-doc') : null;
    if (!st.el) {
      st.el = document.createElement('div');
      st.el.id = 'db-doc';
      document.body.appendChild(st.el);
      st.el.addEventListener('click', clic);
      document.addEventListener('keydown', clavier);
    }
    const corps = st.err ? `<div class="doc-vide doc-ko">${esc(st.err)}</div>`
      : (st.url ? `<iframe class="doc-cadre" src="${esc(st.url)}#view=FitH" title="${esc(st.titre)}"></iframe>` : '<div class="doc-vide">Le document se compose…</div>');
    st.el.innerHTML = `<div class="doc-voile" data-doc="fermer"></div>
      <div class="doc-modale" role="dialog" aria-modal="true" aria-label="${esc(st.titre)}">
        <div class="doc-hd">
          <div class="doc-t"><b>${esc(st.titre)}</b>${st.fichier ? `<span>${esc(st.fichier)}${st.vu === 'original' ? ' · original TF Buddy' + (st.telQuel ? ', pages de transfert telles quelles' : '') : ''}</span>` : ''}</div>
          <div class="doc-act">
            ${st.original && !st.seulOriginal ? `<button type="button" class="btn btn--ghost btn--sm" data-doc="${st.vu === 'original' ? 'compose' : 'original'}"${st.busy ? ' disabled' : ''}>${st.vu === 'original' ? 'Notre version' : 'Original TF Buddy'}</button>` : ''}
            <button type="button" class="btn btn--ghost btn--sm" data-doc="imprimer"${st.url ? '' : ' disabled'}>Imprimer</button>
            <button type="button" class="btn btn--primary btn--sm" data-doc="telecharger"${st.url ? '' : ' disabled'}>Télécharger</button>
            <button type="button" class="btn btn--sm btn--icon doc-x" data-doc="fermer" aria-label="Fermer"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
          </div>
        </div>
        <div class="doc-bd">${corps}</div>
      </div>`;
    // A8 : le focus dans la fenêtre (le bouton qui l'avait, sinon Fermer), à l'ouverture et après chaque rendu. `button` : le
    // voile porte aussi data-doc="fermer", et il ne prend pas le focus.
    const f = (avant && st.el.querySelector('button[data-doc="' + avant + '"]:not([disabled])')) || st.el.querySelector('.doc-x');
    if (f && !st.el.contains(document.activeElement)) { f.focus(); }
  }
  const urlDe = (o, vu) => vu === 'original' ? o.url + (o.url.indexOf('?') >= 0 ? '&' : '?') + 'original=1' : o.url;
  function charger(vu) {
    st.busy = true; st.err = ''; st.vu = vu; liberer(); rendre();
    const o = st.o;
    lire(urlDe(o, vu)).then(({ b, r }) => {
      if (st.o !== o) { return; }   // une autre pièce a été ouverte entre-temps
      // Un CSV ne s'affiche pas dans la visionneuse (cadre vide, et Chrome le télécharge sous un nom tiré au sort) : il se
      // télécharge sous son nom et la fenêtre se ferme (décisions de l'audit du 04/12/2026, 10 ; le filet de tout `text/csv`).
      if (/csv/.test(b.type)) { const u = URL.createObjectURL(b); telecharger(u, nomDe(r, st.titre, b.type)); setTimeout(() => URL.revokeObjectURL(u), 60000); fermer(); return; }
      st.fichier = nomDe(r, st.titre, b.type);
      st.url = URL.createObjectURL(b);
      // (05/12/2026, audit complet, part 4, B8) Le serveur a servi l'original TF Buddy à la place du composé (langue non
      // composée, pièce incomplète) : pas d'en-tête `X-Document: compose` (ni `refait`). Il est dit sous le titre, sans
      // bascule vers le même fichier.
      st.seulOriginal = vu === 'compose' && /pdf/.test(b.type) && !/^(compose|refait)$/.test(r.headers.get('X-Document') || '');
      if (st.seulOriginal) { st.vu = 'original'; }
      st.telQuel = (r.headers.get('X-Document') || '') === 'tel-quel';
    }).catch(e => { st.err = e.message; }).finally(() => { if (st.o === o) { st.busy = false; if (st.el) { rendre(); } } });   // fermée entre-temps : elle ne se rouvre pas
  }
  function clic(e) {
    const b = e.target.closest('[data-doc]');
    if (!b) { return; }
    const a = b.getAttribute('data-doc');
    if (a === 'fermer') { fermer(); return; }
    if (a === 'telecharger' && st.url) { telecharger(st.url, st.fichier); return; }
    if (a === 'imprimer' && st.url) {
      const f = st.el.querySelector('.doc-cadre');
      try { f.contentWindow.focus(); f.contentWindow.print(); } catch (x) { window.open(st.url, '_blank', 'noopener'); }
      return;
    }
    if (a === 'original' || a === 'compose') { charger(a === 'original' ? 'original' : 'compose'); }
  }

  function ouvrir(o) {
    st.o = o; st.titre = o.titre || 'Document'; st.original = !!o.original; st.fichier = ''; st.seulOriginal = false; st.telQuel = false;
    const debut = o.original && o.debut === 'original' ? 'original' : 'compose';
    // Au téléphone, ou pour un CSV (les mouvements de stock, le planogramme) : le fichier, directement.
    if (telephone() || /[?&]type=(mouvements|planogramme)(&|$)/.test(o.url)) {
      return lire(urlDe(o, debut)).then(({ b, r }) => {
        const u = URL.createObjectURL(b); const nom = nomDe(r, st.titre, b.type);
        if (/csv/.test(b.type)) { telecharger(u, nom); } else { window.open(u, '_blank', 'noopener'); }
        setTimeout(() => URL.revokeObjectURL(u), 60000);
      }).catch(e => { if (o.err) { o.err(e.message); } });
    }
    const retour = st.el ? st.retour : document.activeElement;   // A8
    fermer();
    st.retour = retour;
    charger(debut);
    return Promise.resolve();
  }

  // `telecharger(url, nom)` : le téléchargement d'un fichier sous son nom, partagé (03/12/2026, audit des doublons, partie B).
  window.DashDoc = { ouvrir, fermer, telecharger, _nomDe: nomDe };
})();
