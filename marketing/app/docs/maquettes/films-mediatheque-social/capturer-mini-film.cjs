const { chromium } = require('playwright');
const fs = require('fs'); const path = require('path');
const OUT = '/home/user/consultant_BO/marketing/app/docs/maquettes/films-mediatheque-social';
const UP = '/home/user/consultant_BO/marketing/app/public/uploads';
const TYPE = { '.png': 'image/png', '.jpg': 'image/jpeg', '.jpeg': 'image/jpeg', '.webp': 'image/webp', '.mp4': 'video/mp4' };
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1600, height: 1180 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  p.on('pageerror', (e) => console.log('pageerror', e.message));
  await p.route('**/uploads/**', async (r) => {
    const f = path.join(UP, new URL(r.request().url()).pathname.replace(/^\/uploads\//, ''));
    if (!fs.existsSync(f)) return r.fulfill({ status: 404, body: '' });
    r.fulfill({ status: 200, contentType: TYPE[path.extname(f).toLowerCase()] || 'application/octet-stream', body: fs.readFileSync(f) });
  });
  await p.goto('http://127.0.0.1:5173/', { waitUntil: 'networkidle' });
  await p.getByText('Médiathèque', { exact: true }).first().click();
  await p.waitForTimeout(2200);
  await p.getByText('Cerise au crayon', { exact: true }).first().click();
  await p.waitForTimeout(1500);
  await p.evaluate(() => {
    const vign = [...document.querySelectorAll('.media__grid img, .media__thumb img')]
      .map((i) => ({ src: i.src, nom: (i.closest('[class*="media__card"], li, article') || i.parentElement.parentElement).textContent }));
    const trouve = (n) => (vign.find((v) => v.nom.includes(n)) || {}).src || '';
    const PIECES = [['Cerise au crayon', '4,0 s'], ['Tarte qui tremble', '4,0 s'], ['Lunch au bureau, morceau', '3,0 s']];
    const sheet = document.querySelector('.media__sheet');
    sheet.innerHTML = '';
    sheet.dataset.neuf = '1';
    const st = document.createElement('style');
    st.textContent = `
      [data-neuf]{outline:2px solid #2E6E4E;outline-offset:2px;border-radius:10px}
      .mf-piece{display:flex;gap:10px;align-items:center;padding:8px;border:1px solid var(--line);border-radius:10px;margin-bottom:8px;background:#fff}
      .mf-piece img{width:48px;height:85px;object-fit:cover;border-radius:6px;display:block}
      .mf-piece b{font-size:13.5px;display:block}
      .mf-piece .mf-d{display:flex;gap:6px;margin-top:6px}
      .mf-piece .mf-d button{font:inherit;font-size:11.5px;padding:2px 8px;border:1px solid var(--line);border-radius:6px;background:#fff;cursor:pointer}
      .mf-piece .mf-d button.is-on{border-color:var(--accent);color:var(--accent)}
      .mf-poign{color:var(--muted);cursor:grab;font-size:18px;padding:0 2px}
      .mf-tot{font-size:12.5px;color:var(--muted);margin:2px 0 12px}
      .mf-et{display:flex;gap:6px;flex-wrap:wrap;margin-top:6px}`;
    document.head.append(st);
    const html = `
      <div class="media__sheet-head"><b>Monter un mini-film</b><button type="button" class="btn btn--ghost btn--sm">Fermer</button></div>
      <div class="media__subhead">Les morceaux, dans l'ordre</div>
      ${PIECES.map(([n, d], i) => `
        <div class="mf-piece">
          <span class="mf-poign">⠿</span>
          <img src="${trouve(n.split(',')[0])}" alt="">
          <span style="flex:1">
            <b>${n}</b>
            <span class="muted" style="font-size:11.5px">${d}</span>
            <span class="mf-d">${['1 s', '1,5 s', '2 s', '3 s'].map((t, k) => `<button type="button" class="${k === (i === 2 ? 3 : 1) ? 'is-on' : ''}">${t}</button>`).join('')}</span>
          </span>
          <button type="button" class="btn btn--ghost btn--sm">Retirer</button>
        </div>`).join('')}
      <p class="mf-tot">3 morceaux · 6,0 s au total · de deux à quatre morceaux, 12 s au plus. La régie les met bout à bout et rend le MP4.</p>
      <div class="media__subhead">Sa fiche, pour la médiathèque</div>
      <label class="media__field">Nom<input value="Hiver au trait — boucle"></label>
      <div class="media__row">
        <label class="media__field">Catégorie<select><option>Illustrations</option></select></label>
        <label class="media__field">Saison<select><option>Hiver</option></select></label>
      </div>
      <p class="muted media__note">Étiquettes posées au dépôt : <b>mini-film</b>, boucle, hiver · usages « Écrans » et « Réseaux ». Il revient dans la médiathèque, utilisable comme n'importe quel film.</p>
      <div class="media__actions">
        <button type="button" class="btn btn--sm">Aperçu</button>
        <span class="media__spacer"></span>
        <button type="button" class="btn btn--primary btn--sm">Monter et déposer</button>
      </div>
      <p class="muted media__note">Rien ne part sur les réseaux : le mini-film est déposé dans la médiathèque, c'est tout.</p>`;
    sheet.innerHTML = html;
  });
  await p.waitForTimeout(400);
  await p.screenshot({ path: OUT + '/11-monter-mini-film.png' });
  console.log('ok');
  await b.close();
})();
