/* Maquette « QR codes du magasin » (03/12/2026). Sam : « rajouter dans le marketing du dashboard franchisé des codes QR :
 * webshop, Maps, note Google, exporter en PNG ».
 * Les trois liens viennent de ce que le cockpit sait déjà : le webshop du magasin (webshop.atelierby.be/?shop={id}) et sa
 * fiche Google, raccordée au Marketing (mar_avis_fiche, lue par GET /marketing/avis : placeId, url, note, avis).
 *   window.MQ.rail(on)        l'entrée « QR codes » au bout du groupe Marketing (variante A)
 *   window.MQ.pageA(m)        la page « QR codes » : trois cartes, un PNG chacune
 *   window.MQ.bandeB(m)       variante B : une bande en tête de Mon marketing, pas d'entrée au rail
 *   window.MQ.png(m, k, st)   le PNG exporté (k : webshop | maps | avis ; st : seul | legende), en data URL */
window.MQ = (() => {
  const QR_ICO = 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM6 6h1M17 6h1M6 17h1M14 14h3v3h-3zM18 18h3v3h-3zM14 20h2M20 14v2';
  const svg = d => `<svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="${d}"></path></svg>`;
  const esc = v => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const nf1 = v => String(v).replace('.', ',');

  /** Les trois liens d'un magasin (m : une ligne de /marketing/avis › magasins). */
  function liens(m) {
    const cid = (String(m.url || '').match(/[?&]cid=(\d+)/) || [])[1];
    return {
      webshop: { titre: 'Webshop', sous: 'Commander en ligne', affiche: 'Commandez en ligne', url: 'https://webshop.atelierby.be/?shop=' + m.id },
      maps: { titre: 'Google Maps', sous: 'L’itinéraire jusqu’au magasin', affiche: 'Venez nous voir', url: cid ? 'https://maps.google.com/?cid=' + cid : 'https://www.google.com/maps/search/?api=1&query=Atelier%20by&query_place_id=' + m.placeId },
      avis: { titre: 'Avis Google', sous: m.note != null ? `${nf1(m.note)} sur 5 · ${m.avis} avis` : 'La fiche n’a pas encore de note', affiche: 'Laissez-nous un avis', url: 'https://search.google.com/local/writereview?placeid=' + m.placeId },
    };
  }
  const court = u => u.replace(/^https?:\/\//, '').replace(/^www\./, '');
  function qrSvg(texte) { const q = window.qrcode(0, 'M'); q.addData(texte); q.make(); return q.createSvgTag({ cellSize: 4, margin: 0, scalable: true }); }

  function rail(on) {
    const R = document.getElementById('db-rail');
    const g = [...R.querySelectorAll('.sidebar__group')].find(x => { const l = x.querySelector('.db-rg-l, .sidebar__group-label'); return l && l.textContent.trim().startsWith('Marketing'); });
    if (!g) { return; }
    const bon = [...g.querySelectorAll('.sidebar__item')].find(b => b.dataset.vue === 'bon');
    let e = g.querySelector('[data-vue="qr"]');
    if (!e) { e = bon.cloneNode(true); e.dataset.vue = 'qr'; e.innerHTML = svg(QR_ICO) + '<span class="sidebar__item-label">QR codes</span>'; e.classList.add('mq-neuf'); bon.after(e); }
    if (on) {
      R.querySelectorAll('.sidebar__item.is-active').forEach(x => { x.classList.remove('is-active'); x.removeAttribute('aria-current'); });
      e.classList.add('is-active'); e.setAttribute('aria-current', 'page');
    }
  }

  function pageA(m) {
    const L = liens(m), d = document.getElementById('dash');
    const k = d.querySelector('.kk'), kicker = k ? k.textContent : '';
    const carte = (cle) => { const x = L[cle]; return `<div class="mq-carte"><h2>${x.titre}</h2><div class="sous">${esc(x.sous)}</div>
      <div class="mq-qr">${qrSvg(x.url)}</div><div class="mq-url" title="${esc(x.url)}">${esc(court(x.url))}</div>
      <div class="mq-acts"><button type="button" class="btn btn--sm btn--primary">PNG avec légende</button><button type="button" class="btn btn--sm">PNG QR seul</button><button type="button" class="btn btn--sm btn--ghost">Copier le lien</button></div></div>`; };
    d.innerHTML = `<div class="db-nav db-nav--rail db-nav--seul"><div class="db-vt"><div class="kk">${esc(kicker)}</div><h1>QR codes</h1></div></div>
      <div class="mq"><div class="mq-trois">${carte('webshop')}${carte('maps')}${carte('avis')}</div>
      <div class="mq-pied">Avec légende : le logo, le QR, ce qu’il fait et le nom du magasin (1200 × 1500). QR seul : 1024 × 1024, fond blanc. Maps et l’avis viennent de la fiche Google du magasin, raccordée au Marketing.</div></div>`;
    window.scrollTo(0, 0);
  }

  function bandeB(m) {
    const L = liens(m), d = document.getElementById('dash');
    const titre = d.querySelector('.db-nav');
    const petit = (cle) => { const x = L[cle]; return `<div class="mq-petit"><div class="mq-qr">${qrSvg(x.url)}</div><div style="min-width:0"><div class="t">${x.titre}</div><div class="u">${esc(court(x.url))}</div><button type="button">PNG avec légende</button> · <button type="button">QR seul</button></div></div>`; };
    const b = document.createElement('div'); b.className = 'mq-bande mq-neuf';
    b.innerHTML = `<b>QR codes</b>${petit('webshop')}${petit('maps')}${petit('avis')}`;
    (titre ? titre.nextElementSibling : d.firstElementChild).before(b);
  }

  /* --- le PNG exporté ----------------------------------------------------------------------------------------------- */
  let police = null;
  function charger() {
    if (!police) {
      const f = new FontFace('MqGotham', 'url(../assets/ds/fonts/Gotham_Book.otf)');
      const logo = new Promise(res => { const i = new Image(); i.onload = () => res(i); i.onerror = () => res(null); i.src = '../assets/img/logo.png'; });
      police = Promise.all([f.load().then(x => { document.fonts.add(x); }).catch(() => {}), logo]).then(r => r[1]);
    }
    return police;
  }
  function dessinerQr(g, texte, x, y, taille) {
    const q = window.qrcode(0, 'M'); q.addData(texte); q.make();
    const n = q.getModuleCount(), c = taille / n;
    g.fillStyle = '#211B16';
    for (let r = 0; r < n; r++) { for (let k = 0; k < n; k++) { if (q.isDark(r, k)) { g.fillRect(Math.floor(x + k * c), Math.floor(y + r * c), Math.ceil(c), Math.ceil(c)); } } }
  }
  async function png(m, cle, style) {
    const logo = await charger(), x = liens(m)[cle], c = document.createElement('canvas'), g = c.getContext('2d');
    if (style === 'seul') {
      c.width = c.height = 1024; g.fillStyle = '#fff'; g.fillRect(0, 0, 1024, 1024);
      dessinerQr(g, x.url, 64, 64, 896);
      return c.toDataURL('image/png');
    }
    // Avec légende : le logo, le QR, ce qu'il fait, le magasin. Portrait 1200 × 1500, prêt pour une affichette ou un écran.
    c.width = 1200; c.height = 1500; g.fillStyle = '#fff'; g.fillRect(0, 0, 1200, 1500);
    if (logo) { const w = 560, h = w * logo.height / logo.width; g.drawImage(logo, (1200 - w) / 2, 150, w, h); }
    dessinerQr(g, x.url, 230, 330, 740);
    g.textAlign = 'center'; g.fillStyle = '#211B16'; g.font = '400 72px MqGotham, system-ui, sans-serif';
    g.fillText(x.affiche, 600, 1215);
    g.fillStyle = '#8D1D2C'; g.fillRect(560, 1258, 80, 3);
    g.fillStyle = '#6B625A'; g.font = '400 36px MqGotham, system-ui, sans-serif';
    g.fillText(String(m.nom || '').replace(/^Atelier by\s*/i, 'L’Atelier by '), 600, 1335);
    return c.toDataURL('image/png');
  }

  return { rail, pageA, bandeB, png, liens };
})();
