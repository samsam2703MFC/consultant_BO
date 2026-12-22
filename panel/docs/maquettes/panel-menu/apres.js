// Passe la vraie page « avant » au menu proposé. Mêmes pages, mêmes adresses, même ordre.
(() => {
  const s = document.getElementById('sidebar'), menu = s.querySelector('.menu'), $ = (t, c, h) => { const e = document.createElement(t); e.className = c; e.innerHTML = h; return e; };
  s.querySelector('.fb-rail-search').before($('div', 'mq-enseigne', 'Magasin Démo'));
  // 3e niveau : une entrée dans le menu, ses pages en onglets.
  menu.querySelectorAll('.submenu .has-sub').forEach(li => {
    const pages = [...li.querySelectorAll(':scope > .submenu a')], ici = pages.find(a => a.getAttribute('aria-current')), a = li.querySelector('.sidebar-link');
    if (ici) {
      a.setAttribute('aria-current', 'page');
      const o = $('nav', 'mq-onglets', pages.map(p => `<a class="${p === ici ? 'on' : ''}">${p.textContent.trim()}</a>`).join(''));
      const t = document.querySelector('.page-heading'); { const c = t.parentElement; getComputedStyle(c).display === "flex" ? c.after(o) : t.after(o); }
      const h = t.querySelector('h1,h2,h3'); if (h) h.textContent = a.textContent.trim();
    }
    li.querySelector('.submenu').remove(); li.className = 'submenu-item';
  });
  const n = [...menu.children];
  // Tableau de bord : une seule page, donc un lien direct.
  const tb = n[0], une = tb.querySelector('.submenu a'); if (une?.getAttribute('aria-current')) tb.querySelector('.sidebar-link').setAttribute('aria-current', 'page');
  tb.querySelector('.submenu')?.remove(); tb.className = 'sidebar-item';
  [[0, 'Au quotidien'], [5, 'Gestion'], [9, 'Aide et réglages']].forEach(([i, t]) => n[i].before($('li', 'mq-groupe', t)));
  s.querySelector('.sidebar-wrapper').append($('div', 'mq-pied', '<div><b>Démo</b><small>Franchisé</small></div><button aria-label="Se déconnecter"><i class="bi bi-box-arrow-right"></i></button>'));
  document.querySelectorAll('#main img[src*="face"],#main .user-menu').forEach(e => { const d = e.closest('.dropdown'); if (d) d.style.visibility = 'hidden'; });
})();
