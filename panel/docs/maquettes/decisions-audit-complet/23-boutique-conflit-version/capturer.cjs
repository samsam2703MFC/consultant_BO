/* Décision 23 de l'audit complet du 05/12/2026 (part 8, A7) : le conflit de version. La table des décisions dit « dans la
 * Boutique », mais la Boutique en ligne n'envoie aucune version (boutique_tfb.php) : le conflit de l'audit est celui de
 * l'assistant des campagnes locales (Mon marketing › Campagnes locales, campagnes.js, campagnes_tfb.php). C'est lui
 * qui est montré ici.
 * Captures au banc, TF Buddy simulé, données FICTIVES ; rien ne sort de 127.0.0.1. La campagne 14 est ouverte dans
 * l'assistant, puis enregistrée « ailleurs » (une écriture au TF Buddy simulé du banc, version 3 → 4), puis le magasin
 * tape et enregistre : 409. L'avant est l'écran réel. L'après est l'écran réel modifié dans la page par ce script : la
 * règle de fusion (`fusion`, plus bas) est appliquée à la vraie version 4 relue au banc ; le code du dashboard n'est pas
 * touché.
 *   TMPDIR=<dossier> BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 \
 *     php -S 127.0.0.1:8780 panel/docs/maquettes/clients-panel/banc/banc.php &                (depuis la racine du dépôt)
 *   BANC=http://127.0.0.1:8780 node panel/docs/maquettes/decisions-audit-complet/23-boutique-conflit-version/capturer.cjs
 * Images : avant.png (le 409 d'aujourd'hui), apres-conflit.png (proposé, 1 : le message et le bouton), apres.png
 * (proposé, 2 : après « Relire la version de TF Buddy »), planche.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8780';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const M = '.cpg-module';
// Ce que le magasin tape dans l'assistant (étape 1) et ce qui change « ailleurs », dans TF Buddy, entre-temps.
const SAISIE = { name: 'Petit-déjeuner des bureaux du zoning', starts_on: '2026-11-23' };
const AILLEURS = { name: 'Petit-déjeuner des bureaux (hiver)', description: 'Un plateau croissants, pains au chocolat et café livré aux bureaux du zoning, à prix d’essai pendant six semaines.' };

/** La règle, champ par champ : `base` la valeur lue à l'ouverture, `saisie` celle de l'écran, `tfb` celle relue.
 *  Rend la valeur gardée, `couleur` (TF Buddy a changé ce champ entre-temps) et `dessous` (la valeur de TF Buddy, écrite
 *  en gris sous le champ quand la saisie gardée en diffère). */
function fusion(base, saisie, tfb) {
  const eg = (a, b) => JSON.stringify(a == null ? '' : a) === JSON.stringify(b == null ? '' : b);
  if (eg(tfb, base)) { return { valeur: saisie, couleur: false, dessous: null }; }       // TF Buddy n'a rien changé : l'écran reste
  if (eg(saisie, base)) { return { valeur: tfb, couleur: true, dessous: null }; }         // pas touché : la valeur de TF Buddy
  if (eg(saisie, tfb)) { return { valeur: saisie, couleur: false, dessous: null }; }      // la même des deux côtés
  return { valeur: saisie, couleur: true, dessous: tfb };                                 // les deux : la saisie reste
}

async function page(b) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/127\.0\.0\.1[:/]/.test(u) || /^(data|blob|about):/.test(u) ? r.fallback() : r.abort(); });
  await ctx.route('**/api/cockpit/**', r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    return r.fallback();   // le banc seul : ses écritures vont au TF Buddy simulé
  });
  const p = await ctx.newPage();
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  p.lu = async () => { await p.waitForSelector(M + ' .cpg', { timeout: 90000 }); await p.waitForFunction(m => !document.querySelector(m + ' .cai-fil') && !document.querySelector(m + ' .is-busy'), M, { timeout: 90000 }); await p.waitForTimeout(250); };
  p.clic = async s => { await p.click(M + ' ' + s, { timeout: 15000 }); await p.waitForTimeout(250); await p.lu(); };
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=marketing&mk=campagnes', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector(M, { timeout: 90000 }); await p.lu(); await p.waitForTimeout(1200); await p.lu();
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  return p;
}
/** Le cadre : du lien de retour au bas du panneau de l'assistant. */
async function photo(p, nom) {
  await p.evaluate(() => { if (document.activeElement) { document.activeElement.blur(); } }); await p.waitForTimeout(300);
  const c = await p.evaluate(m => {
    const a = document.querySelector(m + ' .cpg-retour').getBoundingClientRect(), z = document.querySelector(m + ' .cpg-ed').getBoundingClientRect();
    return { x: Math.round(z.left + scrollX) - 12, y: Math.round(a.top + scrollY) - 10, width: Math.round(z.width) + 24, height: Math.round(z.bottom - a.top) + 22 };
  }, M);
  await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: c, fullPage: true }); console.log('✓', nom);
  return c;
}

/** La planche : une grille de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:${r.largeur * 2 + 24}px}
    .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 auto;width:${r.largeur}px}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:38px}
    img{display:block;width:${r.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)), height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await ctx.close();
}

(async () => {
  await fetch(BASE + '/banc/campagnes-raz');
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  const banc = (u, o) => fetch(BASE + '/api/cockpit' + u, Object.assign({ headers: { 'Content-Type': 'application/json', 'X-TFB-Jeton': JETON } }, o || {}));
  const fiche = () => banc('/dashboard/campagnes/fiche?shop=3&id=14').then(r => r.json()).then(d => d.campagne);
  const tete = c => ({ name: c.nom, description: c.description, client_target: c.cible, starts_on: c.debut || '', ends_on: c.fin || '' });

  const p = await page(b);
  await p.clic('[data-act="modifier"][data-id="14"]');
  await p.clic('[data-act="etape"][data-i="0"]');
  const c0 = await fiche(), base = tete(c0);                                   // la version que l'assistant a lue
  // « Ailleurs » : la campagne est enregistrée dans TF Buddy (simulé) pendant que le magasin la modifie.
  const r1 = await banc('/dashboard/campagnes/enregistrer', { method: 'POST', body: JSON.stringify({ shop: 3, id: 14, version: c0.version, name: AILLEURS.name, description: AILLEURS.description,
    status: c0.statut, starts_on: c0.debut, ends_on: c0.fin, client_target: c0.cible, brief: c0.brief || {} }) });
  if (r1.status !== 200) { throw new Error('écriture « ailleurs » : ' + r1.status); }
  // Le magasin tape, puis « Enregistrer et quitter » : 409.
  await p.fill('#cpg-h-name', SAISIE.name);
  await p.fill('#cpg-h-starts_on', SAISIE.starts_on);
  const rep = p.waitForResponse(r => /\/dashboard\/campagnes\/enregistrer/.test(r.url()));
  await p.clic('[data-act="quitter"]');
  const st1 = (await rep).status();
  const msg1 = (await p.innerText(M + ' .cpg-pied [role]')).trim();
  await photo(p, 'avant');
  // Un deuxième essai : le même refus (la version envoyée reste la 3).
  const rep2 = p.waitForResponse(r => /\/dashboard\/campagnes\/enregistrer/.test(r.url()));
  await p.clic('[data-act="quitter"]');
  const st2 = (await rep2).status();
  console.log('aujourd’hui :', st1, '«', msg1, '» ; deuxième essai :', st2);

  // Proposé, 1 : le message court et le bouton ; les deux enregistrements attendent la relecture.
  await p.evaluate(m => {
    const pied = document.querySelector(m + ' .cpg-pied'), msg = pied.querySelector('[role]'), btns = pied.querySelector('.cai-btns');
    msg.textContent = 'Modifiée entre-temps dans TF Buddy : rien n’est enregistré, votre saisie reste à l’écran.';
    btns.querySelectorAll('button').forEach(x => { x.disabled = true; x.classList.remove('btn--primary'); });
    btns.insertAdjacentHTML('afterbegin', '<button type="button" class="btn btn--primary btn--sm" data-act="relire-version">Relire la version de TF Buddy</button>');
  }, M);
  await photo(p, 'apres-conflit');

  // Proposé, 2 : « Relire la version de TF Buddy ». La version 4 est relue pour de bon au banc ; la règle `fusion`
  // dit, champ par champ, ce que l'écran garde, ce qui se colore et ce qui s'écrit dessous.
  const c1 = await fiche(), tfb = tete(c1);
  const saisie = await p.evaluate(() => { const o = {}; document.querySelectorAll('[data-f^="h."]').forEach(x => { o[x.dataset.f.slice(2)] = x.value; }); return o; });
  const F = {}; Object.keys(saisie).forEach(k => { F[k] = fusion(base[k], saisie[k], tfb[k]); });
  const changes = Object.values(F).filter(x => x.couleur).length;
  console.log('fusion :', JSON.stringify(F));
  await p.evaluate(([m, F, version, changes]) => {
    const dt = s => /^\d{4}-\d{2}-\d{2}/.test(s || '') ? s.slice(8, 10) + '/' + s.slice(5, 7) + '/' + s.slice(0, 4) : (s || 'vide');
    Object.entries(F).forEach(([k, f]) => {
      const x = document.querySelector('[data-f="h.' + k + '"]'); if (!x) { return; }
      x.value = f.valeur;
      if (f.couleur) { x.style.color = 'var(--prize-ink)'; }
      if (f.dessous != null) {
        const s = document.createElement('span'); s.className = 'cai-aide';
        s.textContent = 'TF Buddy : ' + (x.type === 'date' ? dt(f.dessous) : x.tagName === 'SELECT' ? ((Array.from(x.options).find(o => o.value === f.dessous) || {}).textContent || f.dessous) : (f.dessous || 'vide'));
        x.insertAdjacentElement('afterend', s);
      }
    });
    const t = document.querySelector(m + ' .cpg-titre .cai-faible'); t.innerHTML = t.innerHTML.replace(/Version \d+/, 'Version ' + version);
    const pied = document.querySelector(m + ' .cpg-pied'), msg = pied.querySelector('[role]'), btns = pied.querySelector('.cai-btns');
    msg.className = 'cai-aide cai-att'; msg.setAttribute('role', 'status');
    msg.textContent = 'Version ' + version + ' relue : ' + changes + ' champ' + (changes > 1 ? 's' : '') + ' changé' + (changes > 1 ? 's' : '') + ' dans TF Buddy, en couleur. Votre saisie est gardée.';
    btns.querySelector('[data-act="relire-version"]').remove();
    btns.querySelectorAll('button').forEach(x => { x.disabled = false; });
    btns.querySelector('[data-act="suite"]').classList.add('btn--primary');
    // L'étape qui porte un champ changé : son nom dans la même couleur.
    const e = document.querySelector(m + ' .cpg-etapes button.is-on'); e.style.color = 'var(--prize-ink)';
  }, [M, F, c1.version, changes]);
  await photo(p, 'apres');
  const erreurs = p.err.slice(); await p.context().close();

  const L = 1000;
  await planche(b, {
    titre: '23 · Campagnes locales › l’assistant : une campagne modifiée entre-temps dans TF Buddy (409)',
    question: 'Le magasin modifie la campagne 14 (version 3) : il change le nom et la date de début. Entre-temps, TF Buddy passe à la version 4 : le nom et la description y ont changé. Données fictives du banc.',
    largeur: L,
    lignes: [
      [{ t: 'Aujourd’hui', s: '« Enregistrer et quitter » : refusé. Tout nouvel essai l’est aussi (la version envoyée reste la 3) ; il faut relire « dans un autre onglet », ou quitter et perdre la saisie.', f: 'avant.png' },
        { t: 'Proposé · 1, le refus', s: 'Un message court et « Relire la version de TF Buddy ». Les deux enregistrements attendent la relecture.', f: 'apres-conflit.png' }],
      [{ t: 'Proposé · 2, après « Relire la version de TF Buddy »', s: 'Version 4. La saisie est gardée. En couleur : ce que TF Buddy a changé. Nom : tapé des deux côtés, la saisie reste, « TF Buddy : … » dessous. Description : pas touchée, elle prend la valeur de TF Buddy. Date de début : tapée ici seulement, rien à signaler.', f: 'apres.png' }],
    ],
  }, 'planche.png');
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await fetch(BASE + '/banc/campagnes-raz');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
