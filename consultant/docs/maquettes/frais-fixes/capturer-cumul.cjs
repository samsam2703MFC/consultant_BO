/* Frais fixes, MAQUETTE « cumuler les libellés qui se ressemblent » (05/12/2026) — pas codé. Les vrais écrans (site
 * assemblé servi en local, API doublée par `code-donnees.json`, comme capturer-code.cjs), puis le dessin proposé posé
 * par-dessus dans la page : aucune lecture en ligne, aucune écriture. Libellés et montants d'exemple.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   node consultant/docs/maquettes/frais-fixes/capturer-cumul.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, BASE = 'http://127.0.0.1:8098/', D = require('./code-donnees.json');
(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1600, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  const p = await ctx.newPage(); const err = [];
  p.on('pageerror', e => err.push(e.message));
  let cockpit = D.brouillon;
  await p.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'maquette : lecture seule' } }); }
    if (pa === '/acces/moi') { return r.fulfill({ json: { mode: 'console', connecte: true, role: 'siege', nom: 'Sam', shops: null, source: 'console' } }); }
    if (pa === '/auth/status') { return r.fulfill({ json: { setup: true, authed: true } }); }
    if (pa === '/frais-fixes') { return r.fulfill({ json: cockpit }); }
    return r.fulfill({ json: {} });
  });
  const shot = async nom => {
    await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(300);
    await p.setViewportSize({ width: 1600, height: 1000 });
    const h = await p.evaluate(() => Math.max(document.documentElement.scrollHeight, ...[...document.querySelectorAll('*')].filter(e => e.scrollHeight > e.clientHeight + 4 && /auto|scroll/.test(getComputedStyle(e).overflowY)).map(e => e.scrollHeight + e.getBoundingClientRect().top)));
    await p.setViewportSize({ width: 1600, height: Math.min(6000, Math.ceil(h) + 20) }); await p.waitForTimeout(300);
    await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom);
  };
  const onglet = async t => { await p.evaluate(x => { const o = [...document.querySelectorAll('.frf-onglets button')].find(e => e.textContent.trim() === x); if (o) { o.click(); } }, t); await p.waitForTimeout(500); };
  await p.addInitScript(() => {
    const st = document.createElement('style');
    st.textContent = '.mq-cumul td{padding-top:0!important;font-size:12px;color:var(--muted)}.mq-cumul b{font-weight:400;color:var(--ink)}.mq-cumul .frf-lien{font-size:12px;margin:0 22px 0 6px}'
      + '.mq-sans td{border-bottom:0!important}.mq-sel{width:190px;margin-right:14px}.mq-dr{float:right}.mq-note{display:block;font-size:11px;color:var(--muted);margin-top:2px}';
    document.addEventListener('DOMContentLoaded', () => document.head.appendChild(st));
  });

  // --- A. La structure : sous chaque poste, les libellés qu'il cumule ; un libellé pas retenu se cumule dans un poste.
  await p.goto(BASE + '#/verification/frais-fixes', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('[data-screen="frais-fixes"] .frf-t', { timeout: 60000 });
  await p.evaluate(() => {
    const ligne = nom => { const i = [...document.querySelectorAll('input.frf-nom')].find(e => e.value === nom); return i ? i.closest('tr') : null; };
    const cumul = { 'Loyer': [['Bail commercial', 'Sombreffe'], ['Loyer magasin', 'Halle']], 'Électricité et gaz': [['Électricité', 'Halle'], ['Gaz', 'Halle'], ['Énergie', 'Sombreffe']],
      'Comptable': [['Compta', 'Halle'], ['Honoraires comptable', 'Sombreffe']], 'Assurances': [['Assurance incendie', 'Sombreffe']], 'Entretien et nettoyage': [['Nettoyage vitres', 'Halle']] };
    Object.keys(cumul).forEach(n => {
      const tr = ligne(n); if (!tr) { return; }
      tr.classList.add('mq-sans');
      const s = document.createElement('tr'); s.className = 'mq-cumul';
      s.innerHTML = '<td colspan="6">cumule aussi : ' + cumul[n].map(x => '<b>' + x[0] + '</b> · ' + x[1] + ' <button type="button" class="frf-lien">retirer</button>').join('') + '</td>';
      tr.after(s);
    });
    // Les libellés pas retenus : « Cumuler dans… » à côté de « Retirer ».
    const postes = [...document.querySelectorAll('input.frf-nom')].map(e => e.value);
    ['Leasing voiture', 'Carburant', 'Restaurants et représentation', 'Rémunération de gestion', 'Publicité locale', 'Sponsoring local'].forEach(n => {
      const tr = ligne(n); if (!tr) { return; }
      const td = tr.lastElementChild, btn = td.querySelector('.frf-lien');
      const sel = document.createElement('select'); sel.className = 'frf-champ mq-sel';
      sel.innerHTML = '<option>Cumuler dans…</option>' + postes.slice(0, 15).map(x => '<option>' + x + '</option>').join('');
      const dr = document.createElement('span'); dr.className = 'mq-dr'; td.appendChild(dr); dr.appendChild(sel); dr.appendChild(btn);
    });
    const th = [...document.querySelectorAll('.frf-st thead th')].pop(); if (th) { th.textContent = 'Vu chez'; }
    const pied = document.querySelector('.frf-pied');
    if (pied) { pied.insertAdjacentHTML('afterbegin', '« Cumule aussi » : les lignes de TF Buddy qui portent ce libellé comptent dans le poste, dans tous les magasins. '); }
  });
  await shot('cumul-a-structure');

  // --- C. Un magasin : le poste dit ce qu'il cumule ; une ligne hors structure se rattache une fois, ou toujours.
  cockpit = D.publie;
  await p.reload({ waitUntil: 'domcontentloaded' }); await p.waitForSelector('[data-screen="frais-fixes"] .frf-onglets', { timeout: 60000 });
  await onglet('Halle');
  await p.evaluate(() => {
    const poste = nom => [...document.querySelectorAll('.frf-t tr')].find(tr => tr.firstElementChild && tr.firstElementChild.childNodes[0] && tr.firstElementChild.childNodes[0].textContent.trim() === nom && tr.querySelector('.frf-m'));
    const sous = { 'Loyer': 'Bail commercial 4 150,00 € + Loyer magasin 650,00 €', 'Électricité et gaz': 'Électricité 1 230,00 € + Gaz 620,00 €', 'Comptable': 'Compta 780,00 €' };
    Object.keys(sous).forEach(n => { const tr = poste(n); if (tr) { tr.firstElementChild.insertAdjacentHTML('beforeend', '<small>' + sous[n] + '</small>'); } });
    const hs = document.querySelector('.frf-hs');
    if (hs) {
      const tr = [...hs.querySelectorAll('tbody tr')].find(x => x.textContent.includes('Leasing voiture'));
      const sel = tr && tr.querySelector('select');
      if (sel) {
        sel.innerHTML = '<option>Leasing four et vitrines</option>';
        sel.insertAdjacentHTML('afterend', ' <button type="button" class="frf-lien" style="margin-left:12px">Cette ligne</button> <button type="button" class="frf-lien" style="margin-left:12px">Toujours</button>');
      }
      const pied = hs.closest('section').querySelector('.frf-pied');
      if (pied) { pied.textContent = '« Cette ligne » : elle seule prend le nom et le type du poste dans TF Buddy. « Toujours » : ce libellé s’ajoute à ce que le poste cumule, dans tous les magasins. « Effacer » la supprime dans TF Buddy, après confirmation.'; }
    }
  });
  await shot('cumul-c-magasin');
  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
