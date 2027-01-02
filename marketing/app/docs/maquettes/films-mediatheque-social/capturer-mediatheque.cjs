const { chromium } = require('playwright');
const fs = require('fs'); const path = require('path');
const OUT = '/home/user/consultant_BO/marketing/app/docs/maquettes/films-mediatheque-social';
const UP = '/home/user/consultant_BO/marketing/app/public/uploads';
const TYPE = { '.png': 'image/png', '.jpg': 'image/jpeg', '.jpeg': 'image/jpeg', '.webp': 'image/webp', '.mp4': 'video/mp4' };

const APRES = () => {
  // Les durées, vraies : lues au dépôt par la régie (ffprobe) — le Marketing ne les connaît pas encore.
  const D = { 'Cerise au crayon': '4,0 s', 'Tarte qui tremble': '4,0 s', 'Pomme au crayon': '4,0 s',
    'Biscuits qui tremblent': '4,0 s', 'Galette — film au trait': '6,6 s', 'Lunch au bureau — campagne': '15,0 s',
    'Feest — story du siège': '6,6 s', 'Lunch au bureau — morceau (4s → 7s)': '3,0 s' };
  // Le mouvement : SEULEMENT ce qui est un décor. Un film fini (texte, logo, produit) n'en porte pas.
  const M = { 'Cerise au crayon': 'illustration animée', 'Tarte qui tremble': 'illustration animée',
    'Pomme au crayon': 'illustration animée', 'Biscuits qui tremblent': 'illustration animée',
    'Lunch au bureau — morceau (4s → 7s)': 'morceau' };
  const nomDe = (carte) => [...carte.querySelectorAll('*')].map((e) => e.textContent.trim()).find((t) => D[t]);

  // 1. Le filtre du mouvement, à côté de Tout / Photos / Vidéos.
  const seg = [...document.querySelectorAll('.seg')].find((e) => e.textContent.replace(/\s+/g, '') === 'ToutPhotosVidéos');
  if (seg) {
    const n = seg.cloneNode(true);
    n.setAttribute('aria-label', 'Mouvement');
    const t = ['Mini-films · 0', 'Illustrations animées · 4', 'Morceaux · 1'];
    [...n.children].forEach((b, i) => { b.textContent = t[i]; b.className = ''; });
    n.dataset.neuf = '1'; seg.after(n);
  }

  // 2. Sur les tuiles : la durée sur le badge, l'étiquette du mouvement dans la vraie ligne d'étiquettes.
  document.querySelectorAll('.media__badge').forEach((b) => {
    const carte = b.closest('[class*="media__card"], li, article') || b.parentElement.parentElement;
    const nom = carte ? nomDe(carte) : null; if (!nom) return;
    b.textContent = '▶ ' + D[nom]; b.dataset.neuf = '1';
    if (!M[nom]) return;
    const row = carte.querySelector('.media__tagrow'); const ex = row && row.querySelector('.tagr');
    if (!ex) return;
    const c = ex.cloneNode(true); (c.querySelector('.tagr__text') || c).textContent = M[nom];
    c.className = 'tagr tagr--usage'; c.dataset.neuf = '1'; row.prepend(c);
  });

  // 3. La fiche.
  const lignes = [...document.querySelectorAll('.media__sheet .tagrow')];
  const fmt = lignes.find((l) => l.querySelector('.tagrow__name')?.textContent.trim() === 'Format');
  const modele = document.querySelector('.media__sheet .tagr');
  const rect = (txt, fam) => { const c = modele.cloneNode(true); (c.querySelector('.tagr__text') || c).textContent = txt;
    c.className = 'tagr tagr--' + fam; const h = c.querySelector('.tagr__hit'); if (h) h.removeAttribute('aria-pressed');
    c.dataset.neuf = '1'; return c; };
  const muet = (txt) => { const s = document.createElement('span'); s.className = 'muted'; s.style.marginLeft = '8px';
    s.textContent = txt; s.dataset.neuf = '1'; return s; };
  if (fmt) {
    const v = fmt.querySelector('.tagrow__values'); v.innerHTML = '';
    v.append(rect('Portrait 9:16 · détecté', 'format'), muet('1080 × 1920 px · 4,0 s'));
    const mv = fmt.cloneNode(true); mv.className = 'tagrow tagrow--usage';
    mv.querySelector('.tagrow__name').innerHTML = '<i class="tagr__mark tagr--usage" aria-hidden="true"></i>Mouvement';
    const v2 = mv.querySelector('.tagrow__values'); v2.innerHTML = '';
    ['Mini-film', 'Illustration animée', 'Morceau'].forEach((t, i) => {
      const c = rect(t, 'usage'); c.classList.add(i === 1 ? 'is-on' : 'is-off');
      const h = c.querySelector('.tagr__hit'); if (h) h.setAttribute('aria-pressed', i === 1 ? 'true' : 'false');
      v2.append(c);
    });
    v2.append(muet('trace · elle sort aussi vers « Écrans » et « Réseaux »'));
    mv.dataset.neuf = '1'; fmt.after(mv);
  }

  // 4. « En faire… », au-dessus des actions de la fiche.
  const act = document.querySelector('.media__sheet .media__actions');
  if (act) {
    const sub = document.querySelector('.media__subhead');
    const head = sub ? sub.cloneNode(true) : document.createElement('div');
    head.textContent = 'En faire…'; head.dataset.neuf = '1';
    const box = act.cloneNode(true); box.innerHTML = '';
    ['Un post', 'Une animation', 'Un morceau', 'Monter un mini-film'].forEach((t) => {
      const b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn--sm'; b.textContent = t; box.append(b);
    });
    box.dataset.neuf = '1';
    const note = document.createElement('p'); note.className = 'muted media__note'; note.dataset.neuf = '1';
    note.textContent = 'Le film sert de décor : le produit, le trait, le logo et les textes se posent par-dessus. Rien ne part sans le clic.';
    act.before(head); act.before(box); act.before(note);
  }

  const css = document.createElement('style');
  css.textContent = '[data-neuf]{outline:2px solid #2E6E4E;outline-offset:2px;border-radius:8px}';
  document.head.append(css);
};

(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1600, height: 1560 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  p.on('pageerror', (e) => console.log('pageerror', e.message));
  await p.route('**/uploads/**', async (r) => {
    const f = path.join(UP, new URL(r.request().url()).pathname.replace(/^\/uploads\//, ''));
    if (!fs.existsSync(f)) return r.fulfill({ status: 404, body: '' });
    r.fulfill({ status: 200, contentType: TYPE[path.extname(f).toLowerCase()] || 'application/octet-stream', body: fs.readFileSync(f) });
  });
  await p.goto('http://127.0.0.1:5173/', { waitUntil: 'networkidle' });
  await p.getByText('Médiathèque', { exact: true }).first().click();
  await p.waitForTimeout(2200);
  await p.screenshot({ path: OUT + '/1-mediatheque-avant.png' });
  await p.getByText('Cerise au crayon', { exact: true }).first().click();
  await p.waitForTimeout(1600);
  await p.screenshot({ path: OUT + '/2-fiche-video-avant.png' });
  await p.evaluate(APRES);
  await p.waitForTimeout(400);
  await p.screenshot({ path: OUT + '/3-mediatheque-apres.png' });
  // La fiche, descendue jusqu'à « En faire… »
  await p.evaluate(() => {
    const h = [...document.querySelectorAll('.media__subhead')].find((e) => e.textContent.trim() === 'En faire…');
    if (h) h.scrollIntoView({ block: 'center' });
  });
  await p.waitForTimeout(400);
  const fiche = p.locator('.media__sheet').first();
  await fiche.screenshot({ path: OUT + '/5-fiche-video-apres.png' }).catch(async () => {
    await p.screenshot({ path: OUT + '/5-fiche-video-apres.png' });
  });
  console.log('ok');
  await b.close();
})();
