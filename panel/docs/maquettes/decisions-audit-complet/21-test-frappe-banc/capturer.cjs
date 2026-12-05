/* Décision 21 de l'audit complet du 05/12/2026 (part 7, A2) : un test d'écran de la frappe, un script lancé à la main au
 * banc, hors des tests du déploiement. Données FICTIVES ; rien ne sort de 127.0.0.1.
 *
 * Avant : ce qui garde la frappe aujourd'hui, les tests PHP d'Achats (ils lisent achats.js comme un texte).
 * Après : la sortie du script proposé (prototype hors commit : prototype.diff, le fichier panel/bin/frappe_banc.cjs),
 * deux fois : sur le code d'aujourd'hui, puis avec l'achats.js d'avant les correctifs du 05/12/2026 (commit 5ac16f454^),
 * pour voir qu'il attrape les saisies perdues de l'audit (B4, B5).
 *
 *   le banc (depuis la racine du dépôt) :
 *     TMPDIR=<dossier> HTTPS_PROXY=http://127.0.0.1:9 HTTP_PROXY=http://127.0.0.1:9 ALL_PROXY=http://127.0.0.1:9 BANC_ACCES=panel \
 *     PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8770 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   puis, depuis la racine du dépôt (FRAPPE : le chemin du script proposé, par défaut panel/bin/frappe_banc.cjs) :
 *     BANC=http://127.0.0.1:8770 FRAPPE=<frappe_banc.cjs> node panel/docs/maquettes/decisions-audit-complet/21-test-frappe-banc/capturer.cjs
 * Images : avant.png, apres.png, planche.png ; les sorties brutes : sorties.json.
 * Le code (05/12/2026, variante A codée : panel/bin/frappe_banc.cjs) : `ETAPE=code` → code.png (les deux passages du script
 * codé, cadré comme apres.png) et sorties-code.json ; avant.png, apres.png et planche.png ne sont pas refaits. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs'), os = require('os'), cp = require('child_process');
const OUT = __dirname, RACINE = path.resolve(__dirname, '../../../../..'), BASE = process.env.BANC || 'http://127.0.0.1:8770';
const FRAPPE = process.env.FRAPPE || path.join(RACINE, 'panel/bin/frappe_banc.cjs');
const CODE = process.env.ETAPE === 'code';
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(BASE)) { throw new Error('le banc est sur 127.0.0.1'); }
const MORT = { HTTPS_PROXY: 'http://127.0.0.1:9', HTTP_PROXY: 'http://127.0.0.1:9', ALL_PROXY: 'http://127.0.0.1:9' };

/** Une commande, sa sortie et son code (sans lever d'erreur sur un code non nul). */
function lancer(cmd, args, env) {
  const r = cp.spawnSync(cmd, args, { cwd: RACINE, env: Object.assign({}, process.env, MORT, env || {}), encoding: 'utf8', timeout: 300000 });
  return { cmd: [path.basename(cmd)].concat(args.map(a => a === FRAPPE ? 'panel/bin/frappe_banc.cjs' : a.startsWith(RACINE) ? path.relative(RACINE, a) : a)).join(' '), code: r.status, sortie: (r.stdout + r.stderr).trim() };
}

const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;');
/** Un terminal : la commande, sa sortie (✗ en rouge, ✓ en vert), le code de sortie. */
async function terminal(b, nom, titre, blocs) {
  const ligne = l => `<span class="${/^✗|KO [1-9]|perdent/.test(l) ? 'ko' : /^✓|gardent|0 KO|tout passe/.test(l) ? 'ok' : ''}">${esc(l)}</span>`;
  const html = `<!doctype html><meta charset="utf-8"><style>body{margin:0;background:#fff;font:14px/1.45 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    .b{padding:18px 22px;width:880px} h2{font-size:15px;margin:0 0 12px;font-weight:650} .n{color:#6b645d;margin:14px 0 4px;font-size:13px}
    pre{margin:0;padding:10px 12px;background:#f7f4f0;border-radius:6px;font:12.5px/1.55 ui-monospace,Menlo,Consolas,monospace;white-space:pre-wrap}
    .c{color:#6b645d} .ko{color:#8a1f2b;font-weight:600} .ok{color:#2f6b3a}</style><div class="b"><h2>${esc(titre)}</h2>
    ${blocs.map(x => `<p class="n">${esc(x.note)}</p><pre><span class="c">$ ${esc(x.cmd)}</span>\n${x.lignes.map(ligne).join('\n')}\n<span class="c">code de sortie ${x.code}</span></pre>`).join('')}</div>`;
  const ctx = await b.newContext({ viewport: { width: 924, height: 300 }, deviceScaleFactor: 2 });
  const p = await ctx.newPage(); await p.setContent(html);
  await p.locator('.b').screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); await ctx.close();
}
/** La planche : une grille de colonnes titrées (titre, sous-titre), une image chacune. */
async function planche(b, r, sortie) {
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const html = `<!doctype html><meta charset="utf-8"><style>
    body{margin:0;padding:28px 32px 32px;background:#efebe6;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;color:#2b2b2b}
    h1{font-size:21px;margin:0 0 4px} .q{color:#555;margin:0 0 22px;font-size:15px;max-width:${2 * r.largeur}px}
    .r{display:flex;gap:24px;margin-bottom:26px;align-items:flex-start} .c{flex:0 0 auto}
    .t{font-weight:650;font-size:16px;margin:0 0 2px} .s{color:#666;font-size:13.5px;margin:0 0 8px;min-height:19px;max-width:${r.largeur}px}
    img{display:block;width:${r.largeur}px;border:1px solid #cfc8c0;border-radius:6px;background:#fff}</style>
    <h1>${r.titre}</h1><p class="q">${r.question}</p>
    ${r.lignes.map(l => `<div class="r">${l.map(c => `<div class="c"><p class="t">${c.t}</p><p class="s">${c.s || ''}</p><img src="${img(c.f)}"></div>`).join('')}</div>`).join('')}`;
  const ctx = await b.newContext({ viewport: { width: 400, height: 300 }, deviceScaleFactor: 1 });
  const p = await ctx.newPage();
  await p.setContent(html); await p.waitForTimeout(300);
  await p.setViewportSize({ width: Math.ceil(await p.evaluate(() => document.body.scrollWidth)) + 32, height: 300 });
  await p.screenshot({ path: path.join(OUT, sortie), fullPage: true }); console.log('✓', sortie);
  await ctx.close();
}

(async () => {
  // Avant : les tests PHP d'Achats ; les deux lignes qui gardent B4 et B5 cherchent un motif dans le texte d'achats.js.
  const php = lancer('php', ['panel/bin/tests_achats.php']);
  const garde = php.sortie.split('\n').filter(l => /B4 :|B5 :/.test(l)).map(l => l.trim());
  const resume = php.sortie.split('\n').filter(l => /ok, \d+ KO/.test(l));
  const src = fs.readFileSync(path.join(RACINE, 'panel/bin/tests_achats.php'), 'utf8').split('\n');
  const nums = src.map((l, i) => /^verifie\('B[45] :/.test(l) ? i + 1 : 0).filter(Boolean);
  const motifs = nums.map(n => n + ': ' + src[n - 1].replace(/^verifie\('(B[45]) :[^']*', /, "verifie('$1 …', ").slice(0, 118) + ' …');
  // Après : le script proposé, sur le code d'aujourd'hui, puis sur l'achats.js d'avant les correctifs.
  const vieux = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'frappe-')), 'achats-avant-correctifs.js');
  fs.writeFileSync(vieux, cp.execFileSync('git', ['show', '5ac16f454^:panel/public/dashboard/achats.js'], { cwd: RACINE }));
  const auj = lancer('node', [FRAPPE, BASE]);
  const old = lancer('node', [FRAPPE, BASE], { ACHATS_JS: vieux });
  old.cmd = 'ACHATS_JS=<achats.js d’avant les correctifs> ' + old.cmd;
  fs.writeFileSync(path.join(OUT, CODE ? 'sorties-code.json' : 'sorties.json'), JSON.stringify({ php: { cmd: php.cmd, code: php.code, garde, resume }, aujourdhui: auj, avantCorrectifs: old }, null, 1) + '\n');
  console.log(auj.sortie + '\n---\n' + old.sortie);

  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://', '--lang=fr-BE'] });
  if (CODE) {
    await terminal(b, 'code', 'Codé : panel/bin/frappe_banc.cjs, lancé à la main au banc', [
      { note: 'Sur le code d’aujourd’hui (les correctifs du 05/12/2026 en place).', cmd: auj.cmd, code: auj.code, lignes: auj.sortie.split('\n') },
      { note: 'Le même script, avec l’achats.js d’avant les correctifs : il retrouve les saisies perdues de l’audit (B4, B5).', cmd: old.cmd, code: old.code, lignes: old.sortie.split('\n') },
    ]);
    await b.close();
    // Le contrôle : le code d'aujourd'hui garde tout (0), celui d'avant les correctifs perd des saisies (1).
    if (auj.code !== 0 || old.code !== 1) { console.error('CONTRÔLE EN ÉCHEC : codes ' + auj.code + ' et ' + old.code + ' (attendus 0 et 1)'); process.exit(1); }
    return;
  }
  await terminal(b, 'avant', 'Aujourd’hui : la frappe n’est jouée par aucun test', [
    { note: 'Les tests d’Achats (lancés par le déploiement) : B4 et B5 y sont gardés par un motif cherché dans le texte d’achats.js, rien n’est tapé.', cmd: php.cmd, code: php.code, lignes: garde.concat(resume) },
    { note: 'Ce que ces deux lignes vérifient : un motif dans le texte (preg_match, str_contains). Le déploiement ajoute node --check (la syntaxe), rien de plus.', cmd: "grep -n \"verifie('B[45]\" panel/bin/tests_achats.php", code: 0, lignes: motifs },
  ]);
  await terminal(b, 'apres', 'Proposé : panel/bin/frappe_banc.cjs, lancé à la main au banc', [
    { note: 'Sur le code d’aujourd’hui (les correctifs du 05/12/2026 en place).', cmd: auj.cmd, code: auj.code, lignes: auj.sortie.split('\n') },
    { note: 'Le même script, avec l’achats.js d’avant les correctifs : il retrouve les saisies perdues de l’audit (B4, B5).', cmd: old.cmd, code: old.code, lignes: old.sortie.split('\n') },
  ]);
  await planche(b, {
    titre: '21 · Achats : un test d’écran de la frappe, lancé à la main au banc',
    question: 'Banc, magasin 3, données fictives. Le script tape et clique comme une personne (Inventaire, Réception, Nouvelle commande, nouveau fournisseur) et dit ce qui reste dans les champs. Il n’entre pas dans les tests du déploiement.',
    largeur: 880,
    lignes: [[{ t: 'Aujourd’hui', s: 'les tests PHP lisent achats.js comme un texte ; ils passaient (187) quand l’audit a perdu les saisies', f: 'avant.png' },
      { t: 'Proposé', s: 'cinq gestes, environ 15 s ; code de sortie 1 dès qu’une saisie se perd', f: 'apres.png' }]],
  }, 'planche.png');
  await b.close();
})().catch(e => { console.error(e); process.exit(1); });
