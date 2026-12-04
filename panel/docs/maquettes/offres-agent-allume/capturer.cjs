/* Le Spécialiste vente allumé par défaut (04/12/2026, Sam : « allume le Spécialiste vente dans les dashboards franchisés
 * section offre ») — avant / après, au banc du poste (../offres-agent-commercial/banc_agent.php) : le vrai écran devant le
 * vrai serveur, une base de TEST, une boîte locale. Données FICTIVES. Le magasin 3 n'a jamais choisi de mode (semer_agent.php,
 * puis son suivi et son réglage vidés). AVANT : le banc servi par le code en ligne (port 8403) ; APRÈS : par le nouveau
 * (port 8402). L'avant se prend d'abord : l'après allume le poste en base.
 *   BANC_PASS=… node panel/docs/maquettes/offres-agent-allume/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), OUT = __dirname, MDP = process.env.BANC_PASS || '';
const AVANT = process.env.BANC_AVANT || 'http://127.0.0.1:8403', APRES = process.env.BANC_APRES || 'http://127.0.0.1:8402';
let ko = 0;
const verifie = (nom, ok, d) => { if (!ok) { ko++; } console.log((ok ? '  ok  ' : '  KO  ') + nom + (!ok && d ? ' — ' + d : '')); };

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-server=direct://', '--proxy-bypass-list=*', '--lang=fr-BE'] });
  const prendre = async (B, nom) => {
    const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' });
    verifie(nom + ' : la boîte s’ouvre sur cet appareil', (await ctx.request.post(B + '/api/cockpit/dashboard/boite/ouvrir', { data: { shop: '3', motDePasse: MDP } })).ok());
    const p = await ctx.newPage(), err = [];
    p.on('pageerror', e => err.push(e.message));
    await p.goto(B + '/banc/');
    await p.waitForSelector('#of-ag-mode');
    await p.waitForTimeout(600);
    const mode = await p.$eval('#of-ag-mode', s => s.options[s.selectedIndex].textContent.trim());
    const suivi = await p.$$eval('tr[data-ofsel]', L => L.map(tr => [tr.dataset.ofsel, (tr.querySelector('.c-sv') || { textContent: '' }).textContent.replace(/\s+/g, ' ').trim()]));
    await p.screenshot({ path: path.join(OUT, nom + '.png') });
    console.log('✓', nom, '— mode :', mode, '— suivi :', JSON.stringify(suivi));
    verifie(nom + ' : sans erreur de page', err.length === 0, err.join(' | '));
    await ctx.close();
    return { mode, suivi };
  };
  const a = await prendre(AVANT, 'avant-1-offres');
  verifie('avant : « Éteint », pas de colonne Suivi', a.mode === 'Éteint' && a.suivi.every(([, t]) => t === ''), JSON.stringify(a));
  const p = await prendre(APRES, 'apres-1-offres');
  verifie('après : « Prépare, vous validez » à la première lecture, la colonne Suivi remplie',
    p.mode === 'Prépare, vous validez' && p.suivi.some(([, t]) => t !== ''), JSON.stringify(p));
  verifie('après : rien n’est « à envoyer » (les offres d’avant l’allumage ne partent pas), des relances à valider',
    !p.suivi.some(([, t]) => t.startsWith('à envoyer')) && p.suivi.some(([, t]) => t.startsWith('relance à valider')), JSON.stringify(p.suivi));
  await b.close();
  console.log(ko ? `\n${ko} KO` : '\ntout est vérifié');
  process.exit(ko ? 1 : 0);
})();
