/* Ce que le tableau de bord reprend de l'agent Commercial de Trooper (12/12/2026, Sam : « brancher » l'agent Commercial
 * dans le tableau de bord, puis « comparer et maquetter »). RIEN N'EST CODÉ : l'« après » est la vraie page où un bloc est
 * ajouté pour la maquette. Données FICTIVES dans les blocs ajoutés.
 *
 * La page : le site assemblé servi en local, magasin 4 (Halle), le 12/12/2026. Les lectures (GET) partent à la
 * production, en lecture seule ; toute écriture est refusée.
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8130 -t <site> <site>/router.php &
 *   node panel/docs/maquettes/commercial-repris-de-trooper/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const BASE = 'http://127.0.0.1:8130', OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit';
let ko = 0;
const verifie = (nom, ok, d) => { if (!ok) { ko++; } console.log((ok ? '  ok  ' : '  KO  ') + nom + (!ok && d ? ' : ' + d : '')); };

/* Le style des blocs ajoutés : les variables du design system, les classes des écrans voisins. */
const CSS = `
.mq-dem { padding: 0; margin: 0 0 14px; }
.mq-k { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); border-bottom: 1px solid var(--line); }
.mq-k > div { padding: 14px 16px; }
.mq-k > div + div { border-left: 1px solid var(--line); }
.mq-k b { display: block; font-size: 24px; font-weight: 700; letter-spacing: -0.02em; line-height: 1.15; font-variant-numeric: tabular-nums; }
.mq-k span { display: block; margin-top: 2px; font-size: 13px; color: var(--ink); }
.mq-k small { display: block; margin-top: 2px; font-size: 12px; color: var(--muted); }
.mq-k small.att { color: var(--prize-ink); }
.mq-troop { margin: 0; padding: 12px 16px; border-bottom: 1px solid var(--line); font-size: 13.5px; color: var(--ink); }
.mq-troop i { display: block; font-style: normal; font-size: 10.5px; letter-spacing: 0.12em; text-transform: uppercase; color: var(--muted); margin-bottom: 3px; }
.mq-grp { padding: 10px 16px 2px; font-size: 10.5px; letter-spacing: 0.12em; text-transform: uppercase; color: var(--muted); }
.mq-t { width: 100%; border-collapse: collapse; font-size: 13px; table-layout: fixed; }
.mq-t col.c1 { width: 26%; } .mq-t col.c2 { width: 15%; } .mq-t col.c3 { width: 16%; } .mq-t col.c5 { width: 96px; }
.mq-dem .sub { color: var(--muted); }
.mq-t td { padding: 9px 16px; border-top: 1px solid var(--row-line); vertical-align: middle; }
.mq-t td small { display: block; font-size: 12px; color: var(--muted); margin-top: 2px; }
.mq-t td small.att { color: var(--prize-ink); }
.mq-t td.a { text-align: right; white-space: nowrap; width: 1%; }
.mq-pas { display: inline-flex; gap: 3px; vertical-align: middle; margin-right: 8px; }
.mq-pas i { width: 22px; height: 4px; border-radius: 2px; background: var(--chip); }
.mq-pas i.f { background: var(--green); }
.mq-pas i.r { background: var(--prize); }
.mq-src { color: var(--muted-2); }
.mq-ctl { margin: 14px 0 0; padding: 12px 14px; border: 1px solid var(--line); border-radius: 12px; }
.mq-ctl-t { font-size: 10.5px; letter-spacing: 0.12em; text-transform: uppercase; color: var(--muted); margin-bottom: 6px; }
.mq-ctl ul { list-style: none; margin: 0; padding: 0; font-size: 12.5px; }
.mq-ctl li { display: flex; align-items: center; gap: 8px; padding: 5px 0; }
.mq-ctl li + li { border-top: 1px solid var(--row-line); }
.mq-ctl li .ok { color: var(--green); } .mq-ctl li .att { color: var(--prize-ink); }
.mq-ctl li .of-pt { flex: none; }
.mq-ctl li .btn { margin-left: auto; }
.mq-ctl li > span:nth-of-type(1) { white-space: nowrap; }
.mq-ctl li > span.of-mu { flex: 1; }
.mq-plaf { color: var(--prize-ink); }
.mq-note { margin: 6px 0 0; font-size: 12px; color: var(--muted); text-align: right; }
`;

/* Livraison › Bureaux : « Vos demandes de bureaux », en tête, au-dessus des bureaux en développement. */
const pas = (n, retard) => '<span class="mq-pas" aria-hidden="true">' + [0, 1, 2, 3].map(i => `<i class="${i < n ? 'f' : i === n && retard ? 'r' : ''}"></i>`).join('') + '</span>';
const ligne = (soc, qui, src, recue, n, etat, sous, att, bouton) => `<tr><td><b style="font-weight:400">${soc}</b><small>${qui}</small></td>
  <td class="mq-src">${src}</td><td>${recue}</td><td>${pas(n, att)}${etat}<small class="${att ? 'att' : ''}">${sous}</small></td>
  <td class="a"><button type="button" class="btn btn--sm">${bouton}</button></td></tr>`;
const COLS = '<colgroup><col class="c1"><col class="c2"><col class="c3"><col><col class="c5"></colgroup>';
const BUREAUX = `<section class="card pcl-carte mq-dem" aria-label="Vos demandes de bureaux">
  <div class="pcl-dev-tete"><div><div class="pcl-dev-titre">Vos demandes de bureaux</div>
    <div class="sub">Les publicités « Lunch au bureau » et le formulaire d’inscription, au même endroit, lus en direct au cockpit. Données fictives.</div></div></div>
  <div class="mq-k">
    <div><b>2</b><span>à traiter</span><small class="att">dont 1 pas vue depuis 26 h</small></div>
    <div><b>3</b><span>en cours</span><small>contactées, bureau créé, en attente de la 1re commande</small></div>
    <div><b>4</b><span>en ligne depuis 30 jours</span><small>11 commandes de ces bureaux</small></div></div>
  <p class="mq-troop"><i>Troop · Spécialiste vente</i>Lumen Consulting attend depuis 26 h, malgré la relance SMS du cockpit : un appel aujourd’hui.</p>
  <div class="mq-grp">À traiter</div>
  <table class="mq-t">${COLS}<tbody>
    ${ligne('Lumen Consulting', '12 personnes · Halle', 'Publicité Meta', 'hier 14 h 10', 0, 'Reçue', 'pas vue depuis 26 h', true, 'Ouvrir')}
    ${ligne('Cabinet Delvaux', '8 personnes · Halle', 'Formulaire', 'aujourd’hui 9 h 40', 1, 'Vue, à rappeler', 'vue à 10 h 05', false, 'Ouvrir')}
  </tbody></table>
  <div class="mq-grp">En cours</div>
  <table class="mq-t">${COLS}<tbody>
    ${ligne('Ekonom SPRL', '25 personnes · Lembeek', 'Formulaire', '05/12', 2, 'Bureau créé', 'pas encore de commande', false, 'Ouvrir')}
    ${ligne('Groupe Santé Senne', 'service RH · Halle', 'Publicité Meta', '09/12', 1, 'Contactée', 'rappel prévu le 15/12', false, 'Ouvrir')}
    ${ligne('Atelier Vercauteren', '6 personnes · Halle', 'Publicité Meta', '10/12', 1, 'Contactée', 'devis demandé', false, 'Ouvrir')}
  </tbody></table>
  <div class="mq-grp">En ligne depuis 30 jours</div>
  <table class="mq-t">${COLS}<tbody>
    ${ligne('Studio Brique', '10 personnes · Halle', 'Publicité Meta', '21/11', 4, 'En ligne', 'depuis le 28/11 · 6 commandes', false, 'Ouvrir')}
    <tr><td colspan="5" style="color:var(--muted)">et 3 autres bureaux en ligne · <a class="of-lien" href="#">tout voir</a></td></tr>
  </tbody></table></section>`;

/* Vendre › Offres › Nouvelle offre : le plafond de remise du réseau et « Avant d'envoyer ». */
const tr = (nom, q, pu, rem, tot, marge, pct, z, plaf) => `<tr><td><input class="of-in" value="${nom}"></td>
  <td class="n"><input class="of-in of-in--n" value="${q}"></td><td class="n"><input class="of-in of-in--n" value="${pu}"></td>
  <td class="n"><span class="of-rem"><input class="of-in of-in--n" value="${rem}"><select class="of-in of-in--u"><option>%</option></select></span>${plaf ? `<small class="mq-plaf">plafond 15 % : accord du siège</small>` : ''}</td>
  <td class="n">${tot}</td><td class="n">${marge}<small class="of-mz ${z}">${pct}</small></td><td><button type="button" class="of-x">×</button></td></tr>`;
const LIGNES = tr('Plateau sandwichs, 12 pièces', '10', '38,00', '10', '342,00 €', '128,40 €', '39,8 %', 'ko', false)
  + tr('Mini viennoiseries, 24 pièces', '5', '29,50', '25', '110,63 €', '29,10 €', '27,9 %', 'ko', true)
  + tr('Jus pressé, 1 l', '10', '6,90', '', '69,00 €', '38,36 €', '58,9 %', 'att', false)
  + `<tr><td colspan="7"><button type="button" class="of-lien">+ Ajouter un produit</button></td></tr>`;
const CONTROLES = `<div class="mq-ctl" aria-label="Avant d'envoyer"><div class="mq-ctl-t">Avant d’envoyer · données fictives</div><ul>
  <li><i class="of-pt of-pt--green"></i><span class="ok">Client complet</span><span class="of-mu">TVA BE 0712 345 678 vérifiée, adresse de facturation</span></li>
  <li><i class="of-pt of-pt--green"></i><span class="ok">Chaque produit a son coût</span><span class="of-mu">la marge se calcule sur les 3 lignes</span></li>
  <li><i class="of-pt of-pt--prize"></i><span class="att">Remise de 25 % sur Mini viennoiseries</span><span class="of-mu">au-dessus du plafond de 15 % du réseau</span><button type="button" class="btn btn--sm">Demander l’accord du siège</button></li>
  <li><i class="of-pt of-pt--prize"></i><span class="att">Marge de l’offre 39,8 %</span><span class="of-mu">sous l’objectif de 40 % du réseau</span></li></ul></div>`;

async function contexte(b) {
  const ctx = await b.newContext({ locale: 'fr-BE', timezoneId: 'Europe/Brussels', viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2 });
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '');
    if (r.request().method() !== 'GET') { return r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    try { const res = await fetch(PROD + pa + u.search, { signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  return ctx;
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost'] });
  const prendre = async (nom, vue, attendre, avant) => {
    const ctx = await contexte(b), p = await ctx.newPage(), err = [];
    p.on('pageerror', e => err.push(e.message));
    await p.goto(BASE + '/dashboard/?shop=4&vue=' + vue + '&date=2026-12-12');
    await p.waitForSelector(attendre, { timeout: 60000 });
    const tard = await p.$('text=Plus tard'); if (tard) { await tard.click().catch(() => {}); }
    await p.waitForTimeout(3000);
    if (avant) { await avant(p); }
    await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(400);
    await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true });
    console.log('✓', nom);
    verifie(nom + ' : sans erreur de page', err.length === 0, err.join(' | '));
    await ctx.close();
  };
  const style = p => p.addStyleTag({ content: CSS });

  await prendre('avant-bureaux', 'bureaux', 'section.pcl-dev');
  await prendre('apres-bureaux', 'bureaux', 'section.pcl-dev', async p => {
    await style(p);
    const ok = await p.evaluate(h => { const s = document.querySelector('section.pcl-dev'); s.insertAdjacentHTML('beforebegin', h); return !!document.querySelector('.mq-dem'); }, BUREAUX);
    verifie('après : le bloc « Vos demandes de bureaux » est au-dessus des bureaux en développement', ok);
  });

  const ouvrir = async p => { await p.click('[data-ofnouvelle="1"]'); await p.waitForSelector('.of-f .of-lignes'); };
  await prendre('avant-offre', 'offres', '.of-res', ouvrir);
  await prendre('apres-offre', 'offres', '.of-res', async p => {
    await ouvrir(p); await style(p);
    const ok = await p.evaluate(([L, C]) => {
      const f = document.querySelector('.of-f');
      f.querySelector('[data-off="nom"]').value = 'Séminaire Lumen 18/12';
      const cli = f.querySelector('.of-client'); cli.innerHTML = '<span class="of-lab">Client</span><div class="of-cli-choisi"><span>Lumen Consulting · B2B · Halle</span><button type="button" class="of-lien">changer</button></div>';
      const j = f.querySelector('[data-off="jour"]'); j.type = 'text'; j.value = '18/12/2026';
      const h = f.querySelector('[data-off="heure"]'); h.type = 'text'; h.value = '12 h 00';
      f.querySelector('.of-lignes tbody').innerHTML = L;
      const t = f.querySelector('.of-tot'); t.innerHTML = '<span class="k">Produits</span><span>521,63 €</span><span class="k du">Total TTC</span><span class="du">521,63 €</span>';
      t.insertAdjacentHTML('afterend', C + '<p class="mq-note">L’offre se crée dans TF Buddy ; elle part au client une fois l’accord du siège reçu.</p>');
      return !!document.querySelector('.mq-ctl');
    }, [LIGNES, CONTROLES]);
    verifie('après : « Avant d’envoyer » sous le total', ok);
  });

  await b.close();
  console.log(ko ? `\n${ko} KO` : '\ntout est vérifié');
  process.exit(ko ? 1 : 0);
})();
