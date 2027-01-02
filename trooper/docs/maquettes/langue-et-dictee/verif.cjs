// Vérification du VRAI code (02/01/2027) : le drapeau, son menu, le polonais, le mode cadre et la carte Dictée
// des Réglages, dans la page telle qu'elle est livrée — aucune injection de DOM, contrairement à code.cjs.
//   node trooper/docs/maquettes/langue-et-dictee/verif.cjs
const { chromium } = require('playwright');
const { spawn, execFileSync } = require('child_process');
const fs = require('fs'), os = require('os'), path = require('path');
const ICI = __dirname, TROOPER = path.resolve(ICI, '../../..'), SITE = path.join(TROOPER, 'public/trooper');
const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'troop-verif-'));
fs.mkdirSync(tmp + '/donnees');
fs.writeFileSync(tmp + '/config.php', `<?php return ['dsn' => 'sqlite:${tmp}/t.sqlite', 'user' => '', 'pass' => '', 'donnees' => '${tmp}/donnees', 'boutiques' => '${tmp}/aucune'];\n`);
const PS = 18974;
const env = { ...process.env, TROOPER_CONFIG: tmp + '/config.php', TROOPER_ANTHROPIC_URL: 'http://127.0.0.1:1',
  TROOPER_SANS_SYNCHRO_AUTO: '1', TROOPER_COCKPIT_URL: 'http://127.0.0.1:1', TROOPER_ERP_URL: 'http://127.0.0.1:1/api/v1' };
const proc = spawn('php', ['-S', `127.0.0.1:${PS}`, '-t', SITE], { env, cwd: SITE, stdio: 'ignore' });
const fin = () => { proc.kill(); fs.rmSync(tmp, { recursive: true, force: true }); };
let soucis = 0;
const dit = (ok, quoi) => { if (!ok) soucis++; console.log((ok ? '  ok  ' : '  NON ') + quoi); };

(async () => {
  try {
    await new Promise(r => setTimeout(r, 900));
    execFileSync('php', ['-r', `require '${TROOPER}/src/tout.php';
      tr_reglage_ecrire('anthropic.cle', 'sk-ant-maquette', true);
      tr_reglage_ecrire('elevenlabs.cle', 'el-maquette', true);`], { env, stdio: 'inherit' });
    const nav = await chromium.launch();
    const ctx = await nav.newContext({ viewport: { width: 414, height: 760 }, deviceScaleFactor: 2 });
    const page = await ctx.newPage();
    const calme = async () => { await page.addStyleTag({ content: '*{animation:none!important;transition:none!important}' }); await page.waitForTimeout(400); };
    page.on('pageerror', e => { soucis++; console.log('  NON erreur de page : ' + e.message); });

    await page.goto(`http://127.0.0.1:${PS}/index.html`);
    await page.waitForTimeout(2200);
    await calme();
    dit(await page.locator('#langue-btn b').textContent() === 'FR', 'le drapeau dit FR à l\'ouverture');
    dit(await page.locator('#micro-txt').textContent() === 'Maintiens pour parler à Troop', 'la phrase du micro est en français');
    await page.screenshot({ path: path.join(ICI, '6-reel-fr.png') });

    await page.click('#langue-btn');
    await page.waitForTimeout(300);
    dit(await page.locator('#langue-menu button').count() === 3, 'le menu ouvre les trois langues');
    dit(await page.locator('#langue-btn').getAttribute('aria-expanded') === 'true', 'aria-expanded passe à true');
    await page.screenshot({ path: path.join(ICI, '7-reel-menu.png') });

    await page.click('#langue-menu button[data-l="pl-PL"]');
    await page.waitForTimeout(600);
    await calme();
    dit(await page.locator('#langue-btn b').textContent() === 'PL', 'le drapeau passe à PL');
    dit(await page.locator('#micro-txt').textContent() === 'Przytrzymaj, aby mówić do Troopa', 'la phrase du micro passe au polonais');
    dit(await page.locator('#tab-questions').textContent().then(t => t.includes('Pytania')), 'les onglets passent au polonais');
    dit(await page.evaluate(() => localStorage.getItem('troop.langue')) === 'pl-PL', 'le choix est gardé dans le téléphone');
    await page.screenshot({ path: path.join(ICI, '8-reel-polonais.png') });

    // la langue tient au rechargement, et l'API la reçoit
    const vues = [];
    page.on('request', r => { if (r.url().includes('/api/')) vues.push(r.url()); });
    await page.reload();
    await page.waitForTimeout(2000);
    dit(await page.locator('#langue-btn b').textContent() === 'PL', 'au rechargement, elle est toujours PL');
    dit(vues.some(u => u.includes('l=pl-PL')), 'les appels de l\'API portent ?l=pl-PL');
    await page.evaluate(() => localStorage.setItem('troop.langue', 'fr-FR'));

    // Les Réglages : la carte Dictée avec ses deux interrupteurs
    await page.goto(`http://127.0.0.1:${PS}/index.html#reglages`);
    await page.waitForTimeout(2400);
    await calme();
    dit(await page.locator('[data-relecture]').count() === 2, 'Réglages : l\'interrupteur « Relue par Claude »');
    dit(await page.locator('[data-direct]').count() === 2, 'Réglages : l\'interrupteur « Texte en direct »');
    dit(await page.locator('[data-relecture="1"]').getAttribute('aria-pressed') === 'true', 'la relecture est active par défaut');
    dit(await page.locator('[data-direct="1"]').getAttribute('aria-pressed') === 'true', 'le texte en direct est actif par défaut');
    await page.locator('.feuille').evaluate(e => e.scrollTop = 1e4).catch(() => {});
    await page.locator('[data-relecture="1"]').scrollIntoViewIfNeeded();
    await page.waitForTimeout(300);
    await page.screenshot({ path: path.join(ICI, '9-reglages-dictee.png') });

    // Le mode cadre du cockpit : la pilule tient dans la colonne de gauche
    const gr = await ctx.newPage();
    await gr.setViewportSize({ width: 1280, height: 800 });
    await gr.goto(`http://127.0.0.1:${PS}/index.html?cadre=cockpit`);
    await gr.waitForTimeout(2400);
    await gr.addStyleTag({ content: '*{animation:none!important;transition:none!important}' });
    await gr.waitForTimeout(400);
    const b = await gr.locator('#langue-btn').boundingBox(), e = await gr.locator('#etat').boundingBox();
    dit(!!b && b.width > 40, 'mode cadre : la pilule est visible');
    dit(!!b && !!e && b.x + b.width <= e.x + 1, 'mode cadre : elle reste à gauche de l\'état, sans chevauchement');
    dit(!!b && b.x + b.width < 1280 / 3, 'mode cadre : elle tient dans la colonne de gauche');
    await gr.screenshot({ path: path.join(ICI, '10-reel-cadre.png') });

    await nav.close();
    console.log(soucis ? `\n${soucis} souci(s)` : '\nTout est bon.');
  } catch (e) { console.error(e); soucis++; }
  fin();
  process.exit(soucis ? 1 : 0);
})();
