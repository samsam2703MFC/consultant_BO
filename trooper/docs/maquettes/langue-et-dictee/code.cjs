// Maquette « Le drapeau de la langue et la dictée » (02/01/2027, Sam : « fixe le /trooper agent général celui du pwa …
// met le choix de la langue au-dessus (drop flag) french polish and english »).
// Captures AVANT (la vraie page de Troop telle qu'elle est) et APRÈS (le drapeau posé dans la vraie page).
// Sans réseau : SQLite, aucune API jointe, vraie page.
//   node trooper/docs/maquettes/langue-et-dictee/code.cjs
const { chromium } = require('playwright');
const { spawn, execFileSync } = require('child_process');
const fs = require('fs'), os = require('os'), path = require('path');
const ICI = __dirname, TROOPER = path.resolve(ICI, '../../..'), SITE = path.join(TROOPER, 'public/trooper');
const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'troop-langue-'));
fs.mkdirSync(tmp + '/donnees');
fs.writeFileSync(tmp + '/config.php', `<?php return ['dsn' => 'sqlite:${tmp}/t.sqlite', 'user' => '', 'pass' => '', 'donnees' => '${tmp}/donnees', 'boutiques' => '${tmp}/aucune'];\n`);
const PS = 18973;
const env = { ...process.env, TROOPER_CONFIG: tmp + '/config.php', TROOPER_ANTHROPIC_URL: 'http://127.0.0.1:1',
  TROOPER_SANS_SYNCHRO_AUTO: '1', TROOPER_COCKPIT_URL: 'http://127.0.0.1:1', TROOPER_ERP_URL: 'http://127.0.0.1:1/api/v1' };
const proc = spawn('php', ['-S', `127.0.0.1:${PS}`, '-t', SITE], { env, cwd: SITE, stdio: 'ignore' });
const fin = () => { proc.kill(); fs.rmSync(tmp, { recursive: true, force: true }); };

// Le drapeau tel qu'il serait dans la page (même CSS que le reste : pilule blanche, ombre du design system).
const CSS = `
.langue { position: relative; }
.langue > button { display: inline-flex; align-items: center; gap: 6px; background: var(--color-surface); border: 0;
  border-radius: var(--radius-pill); padding: 5px 10px 5px 9px; font-size: 12px; font-weight: 500; box-shadow: var(--ombre); }
.langue > button .dr { font-size: 15px; line-height: 1; }
.langue > button .ch { color: var(--color-text-muted); font-size: 9px; }
.langue .menu { position: absolute; top: calc(100% + 6px); right: 0; z-index: 30; background: var(--color-surface);
  border-radius: var(--radius-lg); box-shadow: 0 8px 24px rgba(34,34,34,.16); padding: 5px; min-width: 164px; }
.langue .menu button { display: flex; align-items: center; gap: 9px; width: 100%; border: 0; background: none;
  border-radius: var(--radius-md); padding: 9px 10px; font-size: 13.5px; font-weight: 500; text-align: left; }
.langue .menu button .dr { font-size: 17px; line-height: 1; }
.langue .menu button[aria-selected="true"] { background: var(--color-background-secondary); color: var(--color-primary); }
.langue .menu button .ok { margin-left: auto; color: var(--color-primary); font-weight: 600; }
`;
const PILULE = (dr, code) => `<div class="langue" id="langue"><button type="button"><span class="dr">${dr}</span>${code}<span class="ch">▼</span></button></div>`;
const MENU = `<div class="menu"><button aria-selected="true"><span class="dr">🇫🇷</span>Français<span class="ok">✓</span></button>`
  + `<button aria-selected="false"><span class="dr">🇵🇱</span>Polski</button>`
  + `<button aria-selected="false"><span class="dr">🇬🇧</span>English</button></div>`;

(async () => {
  try {
    await new Promise(r => setTimeout(r, 900));
    // de quoi montrer un écran normal : une clé (l'état passe au vert) et une clé ElevenLabs (la dictée est Scribe)
    execFileSync('php', ['-r', `require '${TROOPER}/src/tout.php';
      tr_reglage_ecrire('anthropic.cle', 'sk-ant-maquette', true);
      tr_reglage_ecrire('elevenlabs.cle', 'el-maquette', true);`], { env, stdio: 'inherit' });
    const nav = await chromium.launch();
    const ctx = await nav.newContext({ viewport: { width: 414, height: 760 }, deviceScaleFactor: 2 });
    const page = await ctx.newPage();
    const calme = async () => { await page.addStyleTag({ content: '*{animation:none!important;transition:none!important}' }); await page.waitForTimeout(500); };
    await page.goto(`http://127.0.0.1:${PS}/index.html`);
    await page.waitForTimeout(2200);
    await calme();
    await page.screenshot({ path: path.join(ICI, '1-ecran-avant.png') });

    // APRÈS : le drapeau dans l'en-tête, à gauche de l'état ; la phrase du micro suit la langue.
    await page.addStyleTag({ content: CSS });
    await page.evaluate(p => { document.querySelector('#etat').insertAdjacentHTML('beforebegin', p); }, PILULE('🇫🇷', 'FR'));
    await calme();
    await page.screenshot({ path: path.join(ICI, '2-ecran-apres.png') });

    // Le menu ouvert
    await page.evaluate(m => { document.querySelector('#langue').insertAdjacentHTML('beforeend', m); }, MENU);
    await calme();
    await page.screenshot({ path: path.join(ICI, '3-menu-apres.png') });

    // La langue choisie : polonais — le drapeau, et la phrase du micro dans la langue
    await page.evaluate(p => {
      document.querySelector('#langue').outerHTML = p;
      document.querySelector('#micro-txt').textContent = 'Przytrzymaj, aby mówić do Troopa';
      document.querySelector('#saisie-txt').placeholder = 'Napisz do Troopa…';
    }, PILULE('🇵🇱', 'PL'));
    await calme();
    await page.screenshot({ path: path.join(ICI, '4-ecran-polonais.png') });

    // La dictée : ce que le micro rend aujourd'hui et ce qu'il rendrait (fragment à part)
    const p2 = await ctx.newPage();
    await p2.setViewportSize({ width: 1100, height: 720 });
    await p2.goto('file://' + path.join(ICI, '5-dictee.html'));
    await p2.waitForTimeout(400);
    await p2.screenshot({ path: path.join(ICI, '5-dictee.png'), fullPage: true });

    await nav.close();
    console.log('captures écrites dans', ICI);
  } finally { fin(); }
})().catch(e => { console.error(e); process.exitCode = 1; });
