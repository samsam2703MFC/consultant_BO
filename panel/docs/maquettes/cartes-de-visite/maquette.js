/* Maquette « Cartes de visite » dans le dashboard franchisé (10/12/2026). Sam : « rajouter le générateur de cartes de
 * visite dans le dashboard franchisé ». La carte est celle des Imprimés du Marketing (Cartes de visite, 85 × 55 mm,
 * marketing/app/src/views/catalogue/BusinessCards.tsx), pour le seul magasin ouvert.
 *   window.MQ.rail(on)     l'entrée « Cartes de visite » au bout du groupe Marketing (après QR codes)
 *   window.MQ.page(m, o)   sa page : recto et verso, les choix, les deux sorties
 *   window.MQ.planche(m, o, face)  la planche A4 (2 × 5 cartes) telle qu'elle s'imprime */
window.MQ = (() => {
  const ICO = 'M3 6h18v12H3zM6 10h5M6 13h8M15 10h3v3h-3z';
  const svg = d => `<svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="${d}"></path></svg>`;
  const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const COUL = '--p:#8D1D2C;--s:#F5EFE4;--i:#211B16;--ab:#F2C9A0';
  const base = location.origin + '/';
  function fontes() {
    if (document.getElementById('cv-fontes')) { return; }
    const st = document.createElement('style'); st.id = 'cv-fontes';
    st.textContent = `@font-face{font-family:'CvGotham';src:url(${base}assets/ds/fonts/Gotham_Book.otf)}@font-face{font-family:'CvVank';src:url(${base}assets/ds/fonts/GC_Vank.ttf)}`;
    document.head.appendChild(st);
  }
  function qrSvg(t) { const q = window.qrcode(0, 'M'); q.addData(t); q.make(); return q.createSvgTag({ cellSize: 4, margin: 0, scalable: true }); }
  const web = u => u.replace(/^https?:\/\//, '').replace(/[?#].*$/, '').replace(/\/+$/, '');

  function recto(m, o) {
    return `<div class="bc bc--${o.recto}" style="${COUL}"><div class="bc-recto"><img class="bc-logo" src="${base}assets/img/logo.png" alt="">
      ${o.nom ? `<div class="bc-rule"></div><div class="bc-shop">${esc(m.nom)}</div>` : ''}</div></div>`;
  }
  function verso(m, o) {
    const qr = o.qr === 'webshop' ? { u: m.webshop, l: 'Commander en ligne' } : o.qr === 'maps' ? { u: m.maps, l: 'Venir au magasin' } : null;
    const lignes = [m.adresse, m.telephone, m.email, o.horaires ? 'Ouvert ' + m.horaires : '', web(m.webshop)].filter(Boolean);
    return `<div class="bc" style="${COUL}"><div class="bc-verso"><div class="bc-text"><div class="bc-who">L’Atelier By — ${esc(m.nom)}</div><div class="bc-vrule"></div>
      ${lignes.map((t, i) => `<p class="bc-line${i === lignes.length - 1 ? ' bc-line--web' : ''}">${esc(t)}</p>`).join('')}</div>
      ${qr ? `<div class="bc-qrbox"><div class="bc-qr">${qrSvg(qr.u)}</div><div class="bc-qrlabel">${qr.l}</div></div>` : ''}</div></div>`;
  }

  function rail(on) {
    const R = document.getElementById('db-rail');
    const g = [...R.querySelectorAll('.sidebar__group')].find(x => { const l = x.querySelector('.db-rg-l, .sidebar__group-label'); return l && l.textContent.trim().startsWith('Marketing'); });
    if (!g) { return; }
    const qr = [...g.querySelectorAll('.sidebar__item')].find(b => b.dataset.vue === 'qr');
    let e = g.querySelector('[data-vue="cartes"]');
    if (!e) { e = qr.cloneNode(true); e.dataset.vue = 'cartes'; e.innerHTML = svg(ICO) + '<span class="sidebar__item-label">Cartes de visite</span>'; e.classList.add('mq-neuf'); qr.after(e); }
    if (on) {
      R.querySelectorAll('.sidebar__item.is-active').forEach(x => { x.classList.remove('is-active'); x.removeAttribute('aria-current'); });
      e.classList.add('is-active'); e.setAttribute('aria-current', 'page');
    }
  }

  function page(m, o) {
    fontes();
    const d = document.getElementById('dash');
    const k = d.querySelector('.kk'), kicker = k ? k.textContent : '';
    const seg = (titre, choix, val) => `<div class="cv-opt"><b>${titre}</b><div class="cv-seg">${choix.map(c => `<button type="button" class="${c[0] === val ? 'on' : ''}">${c[1]}</button>`).join('')}</div></div>`;
    d.innerHTML = `<div class="db-nav db-nav--rail db-nav--seul"><div class="db-vt"><div class="kk">${esc(kicker)}</div><h1>Cartes de visite</h1></div></div>
      <div class="cv"><div class="cv-bloc">
        <div class="cv-faces"><div class="cv-face"><span>Recto</span><div class="cv-carte">${recto(m, o)}</div></div>
          <div class="cv-face"><span>Verso</span><div class="cv-carte">${verso(m, o)}</div></div></div>
        <div class="cv-opts">
          ${seg('Recto', [['couleur', 'Couleur'], ['papier', 'Papier']], o.recto)}
          ${seg('QR au verso', [['webshop', 'Webshop'], ['maps', 'Google Maps'], ['aucun', 'Aucun']], o.qr)}
          ${seg('Langue', [['fr', 'Français'], ['nl', 'Néerlandais']], 'fr')}
          <div class="cv-opt"><label class="cv-coche"><i></i>Horaires</label><label class="cv-coche"><i></i>Nom du magasin sous le logo</label></div>
          <div class="cv-acts"><button type="button" class="btn btn--primary">Planche A4 · 10 cartes</button><button type="button" class="btn">PDF pour l’imprimeur</button></div>
        </div></div>
        <div class="cv-pied">Planche A4 : à imprimer en recto verso (bord long), à 100 %. PDF imprimeur : 3 mm de fond perdu, traits de coupe. Les coordonnées sont celles de la fiche du magasin ; une erreur : <a href="#">la signaler au siège</a>.</div></div>`;
    window.scrollTo(0, 0);
  }

  /** La planche A4 de l'imprimante du magasin : 2 × 5 cartes bord à bord, centrées. */
  function planche(m, o, face) {
    fontes();
    const cell = face === 'recto' ? recto(m, o) : verso(m, o);
    const L = (210 - 170) / 2, T = (297 - 275) / 2;
    let h = '';
    for (let i = 0; i < 10; i++) { h += `<div style="position:absolute;left:${L + (i % 2) * 85}mm;top:${T + Math.floor(i / 2) * 55}mm">${cell}</div>`; }
    return `<div style="position:relative;width:210mm;height:297mm;background:#fff">${h}</div>`;
  }
  return { rail, page, planche };
})();
