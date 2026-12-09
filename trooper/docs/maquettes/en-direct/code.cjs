// Maquette « En direct » (09/12/2026) : capture AVANT (le back office tel qu'il est, section Activité) et APRÈS (la section
// « En direct » proposée, posée dans la vraie page). Sans réseau : SQLite, faux ERP, vraies pages.
//   node trooper/docs/maquettes/en-direct/code.cjs
const { chromium } = require('playwright');
const { spawn, execFileSync } = require('child_process');
const fs = require('fs'), os = require('os'), path = require('path');
const ICI = __dirname, TROOPER = path.resolve(ICI, '../../..'), SITE = path.join(TROOPER, 'public/trooper');
const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'trooper-direct-'));
fs.mkdirSync(tmp + '/donnees');
fs.writeFileSync(tmp + '/config.php', `<?php return ['dsn' => 'sqlite:${tmp}/t.sqlite', 'user' => '', 'pass' => '', 'donnees' => '${tmp}/donnees', 'boutiques' => '${tmp}/aucune'];\n`);
const [PE, PS] = [18961, 18962];
const env = { ...process.env, TROOPER_CONFIG: tmp + '/config.php', TROOPER_ERP_URL: `http://127.0.0.1:${PE}/api/v1`, TROOPER_ANTHROPIC_URL: 'http://127.0.0.1:1',
  TROOPER_SANS_SYNCHRO_AUTO: '1', TROOPER_COCKPIT_URL: 'http://127.0.0.1:1' };
const procs = [spawn('php', ['-S', `127.0.0.1:${PE}`, path.join(TROOPER, 'tests/faux_erp.php')], { env, stdio: 'ignore' }),
  spawn('php', ['-S', `127.0.0.1:${PS}`, '-t', SITE], { env, cwd: SITE, stdio: 'ignore' })];
const fin = () => { procs.forEach(p => p.kill()); fs.rmSync(tmp, { recursive: true, force: true }); };
(async () => {
  try {
    await new Promise(r => setTimeout(r, 800));
    // quelques questions de consultants et de franchisés pour la section Activité d'aujourd'hui
    execFileSync('php', ['-r', `require '${TROOPER}/src/tout.php';
      $p = tr_personne_ecrire(['nom' => 'Julie Consultant', 'telephone' => '+32470000002', 'profil' => 'consultant', 'actif' => 1]);
      $f = tr_personne_ecrire(['nom' => 'Franchisé Halle', 'telephone' => '+32470000003', 'profil' => 'franchise', 'actif' => 1]);
      foreach ([[$p, 'Les photos d\\'hier de Waterloo sont-elles notées ?', 'en_cours'], [$f, 'Quel est mon CA d\\'hier ?', 'repondu'], [$p, 'Combien de tâches manquées à Halle cette semaine ?', 'repondu']] as [$who, $t, $s])
        tr_inserer('ai_tro_questions', ['texte' => $t, 'statut' => $s, 'personne_id' => $who, 'cree' => tr_maintenant(), 'maj' => tr_maintenant()]);`], { env, stdio: 'inherit' });
    const r = await fetch(`http://127.0.0.1:${PS}/api/connexion.php`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Trooper': '1' },
      body: JSON.stringify({ realm: 'admin', telephone: '+32470000001', mot_de_passe: 'pdg-secret' }) });
    const ck = (r.headers.get('set-cookie') || '').split(';')[0];
    if (!r.ok || !ck) throw new Error('connexion : ' + r.status + ' ' + await r.text());
    const nav = await chromium.launch();
    const ctx = await nav.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2 });
    const [nom, val] = ck.split('=');
    await ctx.addCookies([{ name: nom, value: val, domain: '127.0.0.1', path: '/' }]);
    const page = await ctx.newPage();
    await page.goto(`http://127.0.0.1:${PS}/admin/#activite`);
    await page.waitForSelector('#corps h1', { timeout: 30000 });
    await page.waitForTimeout(800);
    await page.screenshot({ path: path.join(ICI, 'avant.png') });
    const frag = fs.readFileSync(path.join(ICI, 'apres.html'), 'utf8');
    await page.evaluate(frag => {
      const b = document.createElement('button'); b.dataset.s = 'direct'; b.textContent = 'En direct';
      const act = document.querySelector('#menu [data-s="activite"]'); act.before(b);
      document.querySelectorAll('#menu button').forEach(x => x.classList.toggle('on', x === b));
      document.querySelector('#corps').innerHTML = frag;
    }, frag);
    await page.addStyleTag({ content: '*{animation:none!important}' }); await page.waitForTimeout(600);
    await page.screenshot({ path: path.join(ICI, 'apres.png') });
    await nav.close();
    console.log('avant.png et apres.png écrits dans', ICI);
  } finally { fin(); }
})().catch(e => { console.error(e); process.exitCode = 1; });
