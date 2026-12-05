/* Dashboard magasin › Marketing › QR codes (03/12/2026). Sam : « rajouter dans le marketing du dashboard franchisé des
 * codes QR : webshop, Maps, note Google ; exporter en PNG », puis « mets les 2 options » (les deux formats du PNG) et, sur
 * la maquette panel/docs/maquettes/qr-codes-marketing : « A » (une entrée au bout du groupe Marketing, sa page de trois
 * cartes), « une langue » (la légende en français), « le siège ne prend pas » (pas de choix du magasin : celui ouvert).
 *
 * Trois cartes alignées — Webshop, Google Maps, Avis Google —, chacune : le QR, son lien, « PNG avec légende », « PNG QR
 * seul », « Copier le lien ». Les liens viennent du cockpit :
 *   GET ../api/cockpit/dashboard/marketing/qr-codes?shop=   → {magasin, webshop: {url}, google: {maps, avis, note, nbAvis} | null, raison}
 *                                                             (src/qr_magasin.php : le webshop réglé, la fiche Google
 *                                                             raccordée au Marketing)
 * Les QR et les PNG se font ici (assets/vendor/qrcode, chargé à la demande ; un canevas) : rien ne part au serveur.
 *   - avec légende : 1200 × 1500, le logo, le QR, ce qu'il fait, un trait Ruby, le nom du magasin ;
 *   - QR seul : 1024 × 1024, fond blanc, la marge de quatre modules que les lecteurs demandent.
 *
 * `window.DashQr.racine(shop, {apiBase})` rend l'élément du module, gardé d'un rendu à l'autre ; `relire()` relit les liens.
 */
(function () {
  'use strict';

  const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const court = u => String(u || '').replace(/^https?:\/\//, '').replace(/^www\./, '');
  const nf1 = v => new Intl.NumberFormat('fr-BE', { minimumFractionDigits: 1, maximumFractionDigits: 1 }).format(v);
  const nf0 = v => new Intl.NumberFormat('fr-BE').format(v).replace(/[  ]/g, ' ');
  const ENCRE = '#211B16', RUBY = '#8D1D2C', GRIS = '#6B625A';

  /** Les trois cartes : leur titre, leur ligne, la phrase de l'affichette, le nom du fichier. */
  const CARTES = [
    { cle: 'webshop', titre: 'Webshop', affiche: 'Commandez en ligne', fichier: 'webshop' },
    { cle: 'maps', titre: 'Google Maps', affiche: 'Venez nous voir', fichier: 'maps' },
    { cle: 'avis', titre: 'Avis Google', affiche: 'Laissez-nous un avis', fichier: 'avis' },
  ];

  const st = { shop: null, api: '../api/cockpit', el: null, d: null, err: null, lu: null, copie: null, copieKo: null, enCours: null };

  function lire(p) {
    return fetch(st.api + p, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(r => r.json().catch(() => ({})).then(j => r.ok ? j : Promise.reject(new Error((j && ((j.error && j.error.message) || j.error || j.message)) || ('HTTP ' + r.status)))));
  }
  function charger() {
    const shop = st.shop;
    st.err = null; st.lu = shop; rendre();
    lire('/dashboard/marketing/qr-codes?shop=' + encodeURIComponent(shop))
      .then(d => { if (st.shop === shop) { st.d = d; } })
      .catch(e => { if (st.shop === shop) { st.err = e.message; } })
      .finally(rendre);
  }

  /* --- le QR : la bibliothèque du cockpit, chargée à la demande -------------------------------------------------- */
  let qrCharge = null;
  function qrPret() {
    if (typeof window.qrcode === 'function') { return Promise.resolve(true); }
    if (!qrCharge) {
      qrCharge = new Promise(res => {
        const sc = document.createElement('script');
        sc.src = (st.api.replace(/api\/cockpit\/?$/, '') || '../') + 'assets/vendor/qrcode/qrcode.js';
        sc.onload = () => res(typeof window.qrcode === 'function'); sc.onerror = () => res(false);
        document.head.appendChild(sc);
      });
    }
    return qrCharge;
  }
  /** La matrice d'un lien (niveau M : un quart des modules peut s'abîmer, une affichette sous plastique reste lisible). */
  function matrice(texte) { const q = window.qrcode(0, 'M'); q.addData(texte, 'Byte'); q.make(); return q; }
  function qrSvg(texte) { try { return matrice(texte).createSvgTag({ cellSize: 4, margin: 0, scalable: true, alt: 'QR code' }); } catch (e) { return ''; } }

  /* --- le PNG ------------------------------------------------------------------------------------------------------- */
  let ressources = null;
  /** La police Gotham du design system et le logo, une fois (un PNG sans elles retombe sur la police du système). */
  function chargerRessources() {
    if (!ressources) {
      const base = st.api.replace(/api\/cockpit\/?$/, '') || '../';
      const police = (typeof FontFace === 'function') ? new FontFace('DqGotham', 'url(' + base + 'assets/ds/fonts/Gotham_Book.otf)').load().then(f => { document.fonts.add(f); }).catch(() => {}) : Promise.resolve();
      const logo = new Promise(res => { const i = new Image(); i.onload = () => res(i); i.onerror = () => res(null); i.src = base + 'assets/img/logo.png'; });
      ressources = Promise.all([police, logo]).then(r => r[1]);
    }
    return ressources;
  }
  function dessinerQr(g, texte, x, y, taille) {
    const q = matrice(texte), n = q.getModuleCount(), c = taille / n;
    g.fillStyle = ENCRE;
    for (let r = 0; r < n; r++) {
      for (let k = 0; k < n; k++) { if (q.isDark(r, k)) { g.fillRect(Math.floor(x + k * c), Math.floor(y + r * c), Math.ceil(c), Math.ceil(c)); } }
    }
  }
  /** Le nom du magasin sur l'affichette : « L'Atelier by … », comme le logo. */
  const nomAffiche = nom => String(nom || '').replace(/^\s*(l['’]\s*)?atelier\s+by\b\s*/i, 'L’Atelier by ').trim();
  /** Le canevas d'un PNG : `legende` (1200 × 1500) ou `seul` (1024 × 1024). */
  async function canevas(carte, url, format) {
    const logo = await chargerRessources(), c = document.createElement('canvas'), g = c.getContext('2d');
    if (format === 'seul') {
      // La marge : quatre modules blancs autour du code (ce que demandent les lecteurs), des modules de taille entière.
      const n = matrice(url).getModuleCount(), cel = Math.floor(1024 / (n + 8)), t = cel * n, o = Math.floor((1024 - t) / 2);
      c.width = c.height = 1024; g.fillStyle = '#fff'; g.fillRect(0, 0, 1024, 1024);
      dessinerQr(g, url, o, o, t);
      return c;
    }
    c.width = 1200; c.height = 1500; g.fillStyle = '#fff'; g.fillRect(0, 0, 1200, 1500);
    if (logo) { const w = 560, h = w * logo.height / logo.width; g.drawImage(logo, (1200 - w) / 2, 150, w, h); }
    { const n = matrice(url).getModuleCount(), cel = Math.floor(740 / n), t = cel * n; dessinerQr(g, url, Math.floor((1200 - t) / 2), 330 + Math.floor((740 - t) / 2), t); }
    g.textAlign = 'center'; g.textBaseline = 'alphabetic';
    g.fillStyle = ENCRE; g.font = '400 72px DqGotham, system-ui, sans-serif';
    g.fillText(carte.affiche, 600, 1215, 1080);
    g.fillStyle = RUBY; g.fillRect(560, 1258, 80, 3);
    const nom = nomAffiche(st.d && st.d.magasin && st.d.magasin.nom);
    if (nom) { g.fillStyle = GRIS; g.font = '400 36px DqGotham, system-ui, sans-serif'; g.fillText(nom, 600, 1335, 1080); }
    return c;
  }
  /** Le nom du fichier : qr-avis-gosselies.png, qr-avis-gosselies-seul.png (la ville, sinon le numéro du magasin). */
  function nomFichier(carte, format) {
    const m = (st.d && st.d.magasin) || {};
    const lieu = String(m.ville || m.id || st.shop || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
    return 'qr-' + carte.fichier + (lieu ? '-' + lieu : '') + (format === 'seul' ? '-seul' : '') + '.png';
  }
  async function telecharger(cle, format) {
    const carte = CARTES.find(x => x.cle === cle), url = lien(cle);
    if (!carte || !url || st.enCours) { return; }
    // L'échec d'un PNG précédent ne reste pas affiché (05/12/2026, audit complet, part 8, B20).
    st.err = null;
    st.enCours = cle + '|' + format; rendre();
    try {
      if (!(await qrPret())) { throw new Error('le générateur de QR n’a pas été chargé'); }
      const c = await canevas(carte, url, format);
      const blob = await new Promise(res => c.toBlob(res, 'image/png'));
      if (!blob) { throw new Error('le navigateur n’a pas produit l’image'); }
      const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = nomFichier(carte, format);
      document.body.appendChild(a); a.click(); a.remove();
      setTimeout(() => URL.revokeObjectURL(a.href), 4000);
    } catch (e) {
      st.err = 'Le PNG ne s’est pas fait : ' + e.message;
    } finally { st.enCours = null; rendre(); }
  }
  function copier(cle) {
    const url = lien(cle); if (!url) { return; }
    const fait = () => { st.copie = cle; st.copieKo = null; rendre(); setTimeout(() => { if (st.copie === cle) { st.copie = null; rendre(); } }, 2000); };
    if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(url).then(fait, () => copierVieux(url, fait, cle)); }
    else { copierVieux(url, fait, cle); }
  }
  /** Sans l'accès au presse-papiers (page en http) : un champ caché, sélectionné. La copie refusée se dit : le lien est
   *  montré sélectionné dans la carte, à copier soi-même (05/12/2026, audit complet, part 8, B19). */
  function copierVieux(url, fait, cle) {
    const t = document.createElement('textarea'); t.value = url; t.setAttribute('readonly', ''); t.style.position = 'fixed'; t.style.opacity = '0';
    document.body.appendChild(t); t.select();
    let ok = false;
    try { ok = document.execCommand('copy') === true; } catch (e) { ok = false; }
    t.remove();
    if (ok) { fait(); return; }
    st.copie = null; st.copieKo = cle; rendre();
    const champ = st.el && st.el.querySelector('[data-qrm-champ]');
    if (champ) { champ.focus(); champ.select(); }
  }

  /* --- la page ------------------------------------------------------------------------------------------------------ */
  function lien(cle) {
    const D = st.d; if (!D) { return ''; }
    if (cle === 'webshop') { return (D.webshop && D.webshop.url) || ''; }
    return (D.google && D.google[cle]) || '';
  }
  function sous(cle) {
    const D = st.d, G = D && D.google;
    if (cle === 'webshop') { return 'Commander en ligne'; }
    if (cle === 'maps') { return 'L’itinéraire jusqu’au magasin'; }
    return G && G.note != null ? nf1(G.note) + ' sur 5 · ' + nf0(G.nbAvis || 0) + ' avis' : 'Laisser un avis sur la fiche';
  }
  function carteHtml(carte) {
    const url = lien(carte.cle), ec = st.enCours;
    if (!url) {
      return `<div class="qrm-carte"><h2>${carte.titre}</h2><div class="qrm-sous">${esc(sous(carte.cle))}</div>
        <div class="qrm-qr qrm-vide"></div><div class="qrm-manque">${esc((st.d && st.d.raison) || 'Pas de lien pour ce magasin.')}</div></div>`;
    }
    const qr = typeof window.qrcode === 'function' ? qrSvg(url) : '';
    const bouton = (format, lib, cls) => `<button type="button" class="btn btn--sm${cls}" data-qrm-png="${carte.cle}" data-format="${format}"${ec ? ' disabled' : ''}>${ec === carte.cle + '|' + format ? 'Un instant…' : lib}</button>`;
    return `<div class="qrm-carte"><h2>${carte.titre}</h2><div class="qrm-sous">${esc(sous(carte.cle))}</div>
      <div class="qrm-qr">${qr}</div>
      <a class="qrm-url" href="${esc(url)}" target="_blank" rel="noopener" title="${esc(url)}">${esc(court(url))}</a>
      <div class="qrm-acts">${bouton('legende', 'PNG avec légende', '')}${bouton('seul', 'PNG QR seul', '')}</div>
      ${st.copieKo === carte.cle ? `<div class="qrm-copie-ko"><input type="text" class="qrm-champ" readonly value="${esc(url)}" data-qrm-champ aria-label="Lien ${esc(carte.titre)}"><span>Copie refusée : copiez-le (Ctrl+C).</span></div>`
        : `<button type="button" class="qrm-copier" data-qrm-copier="${carte.cle}">${st.copie === carte.cle ? 'Lien copié' : 'Copier le lien'}</button>`}</div>`;
  }
  function rendre() {
    const el = st.el; if (!el) { return; }
    let h;
    if (!st.d && !st.err) { h = '<div class="qrm-attente">Lecture des liens du magasin…</div>'; }
    else if (!st.d) { h = `<div class="db-err">Les liens du magasin ne se lisent pas : ${esc(st.err)}</div>`; }
    else {
      h = (st.err ? `<div class="db-err">${esc(st.err)}</div>` : '')
        + `<div class="qrm-trois">${CARTES.map(carteHtml).join('')}</div>`
        + '<div class="qrm-pied">Avec légende : le logo, le QR, ce qu’il fait et le nom du magasin (1200 × 1500). QR seul : 1024 × 1024, fond blanc. Maps et l’avis viennent de la fiche Google du magasin, raccordée au Marketing.</div>';
      if (typeof window.qrcode !== 'function') { qrPret().then(ok => { if (ok) { rendre(); } }); }
    }
    el.innerHTML = h;
  }
  function brancher(el) {
    el.addEventListener('click', ev => {
      const p = ev.target.closest('[data-qrm-png]'); if (p) { telecharger(p.dataset.qrmPng, p.dataset.format); return; }
      const c = ev.target.closest('[data-qrm-copier]'); if (c) { copier(c.dataset.qrmCopier); }
    });
  }

  window.DashQr = {
    racine(shop, o) {
      if (o && o.apiBase) { st.api = o.apiBase; }
      if (!st.el) { st.el = document.createElement('div'); st.el.className = 'qrm'; brancher(st.el); }
      if (st.shop !== String(shop)) { st.shop = String(shop); st.d = null; st.err = null; st.copie = null; st.copieKo = null; }
      if (st.lu !== st.shop) { charger(); } else { rendre(); }
      return st.el;
    },
    relire() { if (st.shop) { st.d = null; charger(); } },
  };
})();
