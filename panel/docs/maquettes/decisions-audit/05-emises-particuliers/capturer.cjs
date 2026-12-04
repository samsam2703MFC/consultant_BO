/* Décision 05 de l'audit du 04/12/2026 (part 2, D6) : Factures › Émises liste aussi les factures aux particuliers.
 * Captures au banc, TF Buddy simulé, données FICTIVES ; rien ne s'écrit. Le banc n'a que des factures d'entreprises :
 * trois factures de particuliers FICTIVES (payées en caisse, sans TVA, comme les 25 du magasin 2 en 2026) sont ajoutées à
 * la réponse de `/dashboard/factures/emises` dans le navigateur, sous la forme que le serveur rend aujourd'hui
 * (`facFacture` : b2b false, Peppol null). Les « après » sont l'écran réel modifié dans la page : le code du dashboard
 * n'est pas touché.
 *   TMPDIR=… BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8762 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/decisions-audit/05-emises-particuliers/capturer.cjs [code]   (depuis la racine du dépôt)
 * Images : avant.png (entreprises et particuliers mêlés), apres-A.png (les entreprises seules, comme la vue « par date »
 * du panel), apres-B.png (un choix Entreprises · Particuliers · Tous), planche.png : sur le code d'avant le 04/12/2026.
 * Avec « code » : code.png, l'écran réel une fois l'option A codée ; le résumé de la réponse est refait par le vrai code du
 * serveur (facResume, facEmisesEntreprises de factures.php, par `php`) sur la liste complétée des trois particuliers. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), { execFileSync } = require('child_process');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8762';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, sub: 57, id_shop: 3, shop: 3, id_owner: 57 }) + '.banc-magasin';
const CADRE = { x: 250, y: 180, width: 1190, height: 520 };
const RACINE = path.resolve(__dirname, '../../../../..');
/** Les résumés de la réponse d'Émises, refaits par le code du serveur (factures.php) sur la liste donnée. */
function serveur(F) {
  const php = 'foreach (["clients_panel", "achats", "caisse", "factures"] as $f) { require $argv[1] . "/panel/src/$f.php"; }'
    + ' $F = json_decode(stream_get_contents(STDIN), true); [$e, $p] = facEmisesEntreprises($F);'
    + ' echo json_encode(["resume" => facResume($F), "resumeEntreprises" => $e, "particuliers" => $p], JSON_UNESCAPED_UNICODE);';
  return JSON.parse(execFileSync('php', ['-r', php, RACINE], { input: JSON.stringify(F) }).toString());
}

// Trois factures de particuliers, FICTIVES, dans la forme de facFacture (factures.php) : payées en caisse, sans TVA.
const MOIS = new Date().toISOString().slice(0, 7);
const PART = [[9103, '0117', '04', 'Julie Lambert', 18.40], [9102, '0116', '04', 'Marc Dubois', 12.80], [9101, '0115', '03', 'Sophie Renard', 23.10]]
  .map(([id, n, j, nom, m]) => ({ id, numero: 'F-3-2026-' + n, client: { id: id - 8000, nom, tva: null }, b2b: false,
    destinataire: { nom, adresse1: '', adresse2: '', tva: '' }, date: MOIS + '-' + j, echeance: null, differee: false, montant: m, avant: m,
    credite: false, ht: null, tva: null, payee: true, payeeLe: null, retard: false, peppol: null, peppolErreur: null, peppolFiche: false,
    emailLe: null, reference: null, corrections: [] }));
const SOMME = PART.reduce((s, f) => s + f.montant, 0);

async function page(b, avecParticuliers) {
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 1, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/*', r => { const u = r.request().url(); return /^https?:\/\/(127\.0\.0\.1|localhost)[:/]/.test(u) || /^(data|blob|file):/.test(u) ? r.continue() : r.abort(); });
  await ctx.route('**/api/cockpit/**', async r => {
    const pa = new URL(r.request().url()).pathname.replace(/^.*\/api\/cockpit/, '');
    if (pa === '/acces/moi') { return r.fulfill({ status: 200, json: { connecte: true, role: 'franchise', nom: 'Banc', shops: ['3'] } }); }
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'maquette : rien ne s’écrit' } }); }
    if (pa === '/dashboard/factures/emises' && avecParticuliers) {
      const rep = await r.fetch(), d = await rep.json();
      d.factures = d.factures.concat(PART).sort((a, c) => (c.date || '').localeCompare(a.date || '') || c.id - a.id);
      if (d.resumeEntreprises) { Object.assign(d, serveur(d.factures)); }   // le serveur codé : ses trois résumés
      else { d.resume.n += PART.length; d.resume.total = Math.round((d.resume.total + SOMME) * 100) / 100; d.resume.payees += PART.length; }
      return r.fulfill({ status: 200, json: d });
    }
    return r.continue();
  });
  const p = await ctx.newPage();
  p.err = []; p.on('pageerror', e => p.err.push(e.message));
  await p.goto(BASE + '/dashboard/index.html?shop=3&vue=factures', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('[data-act="onglet"][data-v="emises"]', { timeout: 90000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.click('[data-act="onglet"][data-v="emises"]');
  await p.waitForSelector('#dash .fac-filtres', { timeout: 90000 }); await p.waitForTimeout(800);
  return p;
}
const photo = async (p, nom) => { await p.waitForTimeout(300); await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: CADRE }); console.log('✓', nom); };

/** La planche : une grille de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px}
    .r{display:flex;gap:24px;margin-bottom:26px} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px}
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
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'] });
  if (process.argv[2] === 'code') {
    // L'option A codée : les mêmes trois particuliers dans la réponse, l'écran réel.
    const p = await page(b, true);
    await photo(p, 'code');
    console.log(p.err.length ? 'erreurs de page : ' + p.err.join(' | ') : 'aucune erreur de page');
    await b.close(); return;
  }

  // Avant : le mois mêle les factures des entreprises et celles des particuliers (payées en caisse, sans Peppol).
  let p = await page(b, true);
  await photo(p, 'avant');
  const erreurs = [...p.err]; await p.context().close();

  // A : les entreprises seules (la liste « par date » du panel : client_type=b2b) ; une ligne grise dit où sont les autres.
  p = await page(b, false);
  await p.evaluate(([n, s]) => {
    const t = document.querySelector('#dash .fac-filtres ~ *');
    const l = document.createElement('p'); l.className = 'cai-pied'; l.style.marginTop = '10px';
    l.textContent = '+ ' + n + ' factures à des particuliers (' + s.toFixed(2).replace('.', ',') + ' €, payées en caisse) : dans Documents et le récapitulatif du mois.';
    (t || document.querySelector('#dash .fac-filtres')).after(l);
  }, [PART.length, SOMME]);
  await photo(p, 'apres-A');
  erreurs.push(...p.err); await p.context().close();

  // B : un choix de plus, Entreprises (par défaut) · Particuliers · Tous ; « Tous » est le compte du récapitulatif.
  p = await page(b, false);
  await p.evaluate(n => {
    const f = document.querySelector('#dash .fac-filtres'), s1 = f.querySelector('.seg');
    const nE = document.querySelectorAll('#dash tbody tr').length;
    const s = document.createElement('div'); s.className = 'seg cai-seg'; s.setAttribute('role', 'group'); s.style.marginLeft = '12px';
    s.innerHTML = [['Entreprises', nE, true], ['Particuliers', n, false], ['Tous', nE + n, false]].map(([l, c, on]) => `<button type="button" class="${on ? 'is-on' : ''}">${l} ${c}</button>`).join('');
    s1.after(s);
  }, PART.length);
  await photo(p, 'apres-B');
  erreurs.push(...p.err); await p.context().close();

  await planche(b, {
    titre: '05 · Factures › Émises : les factures aux particuliers',
    question: 'Émises liste aussi les factures des particuliers (payées en caisse, sans Peppol). Le panel TF Buddy les retire de sa liste par date ; son récapitulatif du mois les compte.',
    largeur: 1190,
    lignes: [[
      { t: 'Avant · entreprises et particuliers mêlés', s: '3 particuliers fictifs ajoutés au banc (magasin 2 en 2026 : 25 sur 720, 3 077 €, tous payés)', f: 'avant.png' },
      { t: 'A · les entreprises seules, comme le panel (recommandé)', s: 'les particuliers restent dans Documents et le récapitulatif du mois', f: 'apres-A.png' },
      { t: 'B · un choix Entreprises · Particuliers · Tous', s: 'Entreprises par défaut ; « Tous » = le récapitulatif, déjà dans Documents', f: 'apres-B.png' },
    ]],
  }, 'planche.png');
  console.log(erreurs.length ? 'erreurs de page : ' + erreurs.join(' | ') : 'aucune erreur de page');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
