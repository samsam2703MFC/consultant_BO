/* Livraison : un assistant en tiroir pour chaque création (maquette du 03/12/2026). Sam : « faire un wizard pour chaque
 * nouveau bureau - livraison - tournée en drawer côté droit s'ouvrant vers la gauche », « utiliser seulement ce que permet
 * le swagger », pas de nouvelle API.
 * Le vrai dashboard (site assemblé servi en local), magasin 3, Livraison et Clients branchés sur le banc (TF Buddy simulé,
 * données fictives) ; le reste lu en production, en lecture seule ; rien n'est envoyé. « Avant » : les écrans tels qu'ils
 * sont codés. « Après » : les mêmes, retouchés dans la page (le tiroir de « Ajouter un bureau » repris pour les trois).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/livraison-assistants/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
const SITE = { nom: 'Lunchroom Biopark', adresse: 'Rue Adrienne Bolland 8', cp: '6041', ville: 'Gosselies', acces: '5' };

(async () => {
  await fetch('http://127.0.0.1:8099/banc/livraison-raz');
  const D = await (await fetch(BANC + '/dashboard/livraison?shop=3')).json();
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  const p = await ctx.newPage(); const err = [];
  p.on('pageerror', e => err.push(e.message));
  await p.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    const banc = /^\/dashboard\/(livraison|clients|tfb)/.test(pa);
    if (m !== 'GET') { return r.fulfill({ status: 403, json: { error: 'maquette : rien n’est envoyé' } }); }
    try {
      const res = await fetch((banc ? BANC : PROD) + pa, { signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: await res.text() });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'maquette : ' + e.message } }); }
  });
  const photo = async nom => { await p.waitForTimeout(700); await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); };
  const lu = async () => { await p.waitForSelector('.lv-module .lv-page > .ml', { timeout: 60000 }); await p.waitForFunction(() => !document.querySelector('.lv-module .lv-fil')); };
  const ouvrir = async vue => {
    await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=tournees', { waitUntil: 'domcontentloaded' });
    await p.waitForSelector('#db-rail', { timeout: 90000 });
    await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' + CSS });
    await lu(); await p.evaluate(() => document.fonts.ready);
    if (vue !== 'tournees') { await p.click(`#db-rail [data-vue="${vue}"]`); await lu(); }
  };
  // La proposition : le tiroir de « Ajouter un bureau » (pcl-tir), qui glisse depuis la droite ; un second tiroir peut
  // s'ouvrir sur le premier (« Créer une tournée » depuis un bureau ou un site), plus étroit, au-dessus.
  const CSS = `
    .mq-voile { position: fixed; inset: 0; z-index: 30; background: rgba(28, 26, 23, 0.22); }
    .mq-voile.mq-2 { z-index: 32; }
    .pcl-tir.mq-tir { z-index: 31; }
    .pcl-tir.mq-tir.mq-2 { z-index: 33; }
    .mq-tir .pcl-stepper.mq-n3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .mq-tir .pcl-stepper.mq-n4 { grid-template-columns: repeat(4, minmax(0, 1fr)); margin: 0; padding: 14px 26px; border-bottom: 1px solid var(--line); }
    .mq-tir .pcl-form2 { padding: 0; }
    .mq-choix { width: 100%; border-collapse: collapse; font-size: 13px; }
    .mq-choix td { padding: 10px 8px 10px 0; border-top: 1px solid var(--row-line); vertical-align: middle; }
    .mq-choix tr:first-child td { border-top: 0; }
    .mq-choix td.num { text-align: right; }
    .mq-choix input { accent-color: var(--accent); margin: 0; }
    .mq-choix .nom { display: flex; align-items: center; gap: 10px; }
    .mq-choix .nom i { width: 4px; height: 26px; border-radius: 2px; flex: 0 0 4px; }
    .mq-choix tr.is-on td { background: var(--table-head); }
    .mq-choix .sub { display: block; font-size: 11px; color: var(--muted); }
    .mq-recap { border: 1px solid var(--line); border-radius: 10px; }
    .mq-recap .pcl-lf { display: flex; justify-content: space-between; gap: 12px; font-size: 13px; padding: 3px 0; }
    .mq-recap .pcl-lf > span:first-child { color: var(--muted); }`;

  /* Un tiroir d'assistant, au gabarit de « Ajouter un bureau » : titre, étape, barre des étapes, corps, pied. */
  const tiroir = (o) => p.evaluate(o => {
    document.querySelectorAll('.mq-' + (o.niveau || 1) + '-x').forEach(x => x.remove());
    const n = o.niveau === 2 ? ' mq-2' : '', cle = ' mq-' + (o.niveau || 1) + '-x';
    const pas = o.etapes.map((x, i) => `<button type="button" class="${i < o.etape ? 'fait' : i === o.etape ? 'on' : ''}"${i > o.etape ? ' disabled' : ''}><i></i>${i + 1} · ${x}</button>`).join('');
    const h = `<div class="mq-voile${n}${cle}"></div>
      <aside class="pcl-tir pcl-tir-ass mq-tir${n}${cle}" style="width:${o.largeur}" role="dialog" aria-label="${o.titre}">
        <div class="pcl-tir-tete"><div><div class="pcl-tir-nom">${o.titre}</div><div class="pcl-fmeta">Étape ${o.etape + 1} sur ${o.etapes.length} · ${o.sous}</div></div>
          <button type="button" class="btn btn--sm btn--icon" aria-label="Fermer"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div>
        <div class="pcl-stepper mq-n${o.etapes.length}">${pas}</div>
        <div class="pcl-tir-corps">${o.corps}</div>
        <div class="pcl-tir-pied"><button type="button" class="btn btn--ghost">${o.etape ? 'Retour' : 'Annuler'}</button><span class="pcl-aide" style="flex:1;text-align:center">${o.aide}</span>
          <button type="button" class="btn btn--primary">${o.bouton}</button></div></aside>`;
    document.body.insertAdjacentHTML('beforeend', h);
  }, o);

  /* ── Avant ─────────────────────────────────────────────────────────────────────────────────────────────────── */
  // 1. Nouveau site : une fenêtre au centre, sans tournée.
  await ouvrir('sites');
  await p.click('.lv-module [data-act="s-nouveau"]'); await p.waitForSelector('.lv-module .lv-fen');
  for (const k of ['nom', 'acces', 'adresse', 'cp', 'ville']) { await p.fill('#lv-c-' + k, SITE[k]); await p.waitForTimeout(150); }
  await p.waitForTimeout(1200); await p.evaluate(() => { const g = document.getElementById('lv-geo'); if (g) { g.innerHTML = ''; } });
  await photo('1-avant-nouveau-site');

  /* ── Après : Nouveau site, trois étapes ─────────────────────────────────────────────────────────────────────── */
  await p.keyboard.press('Escape'); await p.waitForFunction(() => !document.querySelector('.lv-module .lv-fen'));
  const ET_SITE = ['Le site', 'Tournée et bureau', 'Récapitulatif'];
  const champ = (l, v, o) => `<label class="pcl-champ${o && o.plein ? ' plein' : ''}"><span>${l}${o && o.requis ? ' <em>*</em>' : ''}</span>${o && o.choix ? `<select>${o.choix.map(c => `<option>${c}</option>`).join('')}</select>` : `<input value="${v || ''}" placeholder="${(o && o.aide) || ''}">`}</label>`;
  const JC = ['', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.'];
  const T = D.tournees.slice().sort((a, b) => (b.actif - a.actif) || a.nom.localeCompare(b.nom, 'fr'));
  const midi = T.find(t => /^Midi/.test(t.nom));
  const ligneT = (t, on) => { const h = (t.horaires || [])[0];
    return `<tr class="${on ? 'is-on' : ''}"><td style="width:28px"><input type="radio" name="mq-t"${on ? ' checked' : ''}></td><td><span class="nom"><i style="background:${t.couleur}"></i><span>${t.nom}${t.actif ? '' : '<span class="sub">inactive</span>'}</span></span></td>
      <td>${(t.jours || []).map(j => JC[j]).join(' ')}</td><td>${h ? h.de + ' – ' + h.a : '<span class="muted">—</span>'}</td><td class="num">${t.sites.length} ${t.sites.length > 1 ? 'arrêts' : 'arrêt'}</td></tr>`; };
  const choixTournee = sel => `<div><div class="pcl-h">La tournée</div><table class="mq-choix"><tbody>
      <tr class="${sel ? '' : 'is-on'}"><td style="width:28px"><input type="radio" name="mq-t"${sel ? '' : ' checked'}></td><td colspan="4">Aucune pour l’instant<span class="sub">le site se range ensuite dans une tournée, depuis la liste</span></td></tr>
      ${T.map(t => ligneT(t, sel && t.id === sel.id)).join('')}</tbody></table>
      <div style="margin-top:10px"><button type="button" class="btn btn--sm">＋ Créer une tournée</button></div></div>`;
  const B = ['Aucun pour l’instant'].concat((D.bureaux || []).map(x => x.nom));

  await tiroir({ titre: 'Nouveau site de livraison', etapes: ET_SITE, etape: 0, largeur: 'min(760px, 94vw)', sous: 'un point d’arrêt : l’accueil d’un bureau, une lunchroom, une salle',
    corps: `<div class="pcl-form2">${champ('Nom du site', SITE.nom, { requis: true })}${champ('Temps sur place (min)', SITE.acces)}${champ('Adresse', SITE.adresse, { requis: true, plein: true })}
      <span class="pcl-aide plein" style="margin-top:-6px">TF Buddy propose les adresses à la frappe.</span>${champ('Code postal', SITE.cp)}${champ('Ville', SITE.ville)}</div>`,
    aide: 'Le nom et l’adresse', bouton: 'Suivant · Tournée et bureau' });
  await photo('4-apres-site-1');
  await tiroir({ titre: 'Nouveau site de livraison · ' + SITE.nom, etapes: ET_SITE, etape: 1, largeur: 'min(760px, 94vw)', sous: SITE.adresse + ', ' + SITE.cp + ' ' + SITE.ville,
    corps: `${choixTournee(midi)}<div><div class="pcl-h">Le bureau</div><div class="pcl-form2">${champ('Bureau livré à ce site', '', { choix: B, plein: true })}</div></div>`,
    aide: 'Le site devient le dernier arrêt de la tournée choisie', bouton: 'Suivant · Récapitulatif' });
  await photo('5-apres-site-2');
  const lf = (k, v) => `<div class="pcl-lf"><span>${k}</span><span>${v}</span></div>`;
  await tiroir({ titre: 'Nouveau site de livraison · ' + SITE.nom, etapes: ET_SITE, etape: 2, largeur: 'min(760px, 94vw)', sous: 'rien n’est encore envoyé à TF Buddy',
    corps: `<div class="mq-recap"><div class="pcl-bloc"><h4>Le site</h4>${lf('Nom', SITE.nom)}${lf('Adresse', SITE.adresse + ', ' + SITE.cp + ' ' + SITE.ville)}${lf('Sur place', SITE.acces + ' min')}</div>
      <div class="pcl-bloc"><h4>La tournée</h4>${lf('Tournée', midi.nom)}${lf('Arrêt', 'le ' + (midi.sites.length + 1) + 'ᵉ, le dernier')}${lf('Jours', midi.jours.map(j => JC[j]).join(' '))}</div>
      <div class="pcl-bloc"><h4>Le bureau</h4>${lf('Bureau', '<span class="muted">aucun pour l’instant</span>')}</div></div>`,
    aide: 'Le site et sa place dans la tournée, en un seul envoi', bouton: 'Créer le site' });
  await photo('6-apres-site-3');

  /* ── Nouvelle tournée : la fenêtre d'aujourd'hui, puis la même dans un tiroir ───────────────────────────────── */
  // La fenêtre de « Créer une tournée » (clients.js) devient un tiroir : même contenu, rangé comme celui du bureau.
  const enTiroir = (niveau, largeur) => p.evaluate(([niveau, largeur]) => {
    const fen = [...document.querySelectorAll('.pcl-fen')].pop(), box = fen.querySelector('.confirm__box');
    const titre = box.querySelector('.pcl-fen-tete h3').textContent, aide = box.querySelector('.pcl-fen-tete + .pcl-aide');
    const pas = box.querySelector('.pcl-stepper'), pied = box.querySelector('.confirm__actions');
    const n = niveau === 2 ? ' mq-2' : '';
    const as = document.createElement('aside'); as.className = 'pcl-tir pcl-tir-ass mq-tir' + n; as.style.width = largeur;
    as.innerHTML = `<div class="pcl-tir-tete"><div><div class="pcl-tir-nom">${titre}</div><div class="pcl-fmeta">${aide ? aide.textContent : ''}</div></div>
      <button type="button" class="btn btn--sm btn--icon" aria-label="Fermer"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div>`;
    pas.classList.remove('pcl-st4'); pas.classList.add('mq-n4'); as.append(pas);
    const corps = document.createElement('div'); corps.className = 'pcl-tir-corps';
    [...box.children].filter(k => !k.classList.contains('pcl-fen-tete') && k !== aide && k !== pied).forEach(k => corps.append(k));
    as.append(corps);
    const bas = document.createElement('div'); bas.className = 'pcl-tir-pied';
    const btns = [...pied.children]; bas.append(btns[0]); const sp = document.createElement('span'); sp.className = 'pcl-aide'; sp.style.cssText = 'flex:1;text-align:center'; bas.append(sp); btns.slice(1).forEach(x => bas.append(x));
    as.append(bas);
    const voile = document.createElement('div'); voile.className = 'mq-voile' + n;
    fen.replaceWith(voile, as);
  }, [niveau, largeur]);

  await ouvrir('tournees');
  await p.click('.lv-module [data-act="t-nouvelle"]'); await p.waitForSelector('.pcl-fen .pcl-stepper', { timeout: 20000 }); await p.waitForTimeout(2500);
  await photo('2-avant-nouvelle-tournee');
  await enTiroir(1, 'min(760px, 94vw)');
  await photo('7-apres-nouvelle-tournee');

  /* ── Ajouter un bureau › Sites › « Créer une tournée » : aujourd'hui une fenêtre sur le tiroir ; demain un tiroir sur le tiroir ── */
  await ouvrir('bureaux');
  await p.click('.lv-module [data-act="b-ajouter"]'); await p.waitForSelector('.pcl-tir-ass', { timeout: 20000 });
  await p.waitForFunction(() => { const s = document.getElementById('pcl-c-f-id_company_client'); return s && s.options.length > 1; }, null, { timeout: 20000 });
  await p.selectOption('#pcl-c-f-id_company_client', { index: 1 });
  await p.fill('#pcl-c-f-name', 'Biopark · accueil'); await p.fill('#pcl-c-f-tax_number', 'BE0456789123');
  await p.click('.pcl-tir-ass [data-act="w-suivant"]'); await p.waitForSelector('#pcl-c-f-contact_name');
  await p.fill('#pcl-c-f-contact_name', 'Julie Martin'); await p.fill('#pcl-c-f-contact_email', 'julie.martin@biopark.be');
  await p.click('.pcl-tir-ass [data-act="w-suivant"]'); await p.waitForSelector('#pcl-c-s0-address');
  await p.fill('#pcl-c-s0-address', SITE.adresse); await p.waitForTimeout(1200);
  await p.click('.pcl-tir-ass [data-act="t-ouvrir"][data-i="0"]'); await p.waitForSelector('.pcl-fen .pcl-stepper', { timeout: 20000 }); await p.waitForTimeout(2500);
  await p.evaluate(() => document.querySelectorAll('.pcl-tir-ass .pcl-geo').forEach(x => { x.innerHTML = ''; }));   // les propositions d'adresses, refermées
  await photo('3-avant-bureau-creer-tournee');
  await enTiroir(2, 'min(720px, 86vw)');
  await photo('8-apres-bureau-creer-tournee');

  /* ── Côte à côte : Nouveau site, aujourd'hui et demain ──────────────────────────────────────────────────────── */
  const q = await ctx.newPage(); await q.setViewportSize({ width: 1500, height: 600 });
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  await q.setContent(`<body style="margin:0;padding:24px;background:#f4f0ea;font:13px system-ui,sans-serif;color:#6b6259;display:flex;gap:24px;align-items:flex-start">
    <figure style="margin:0;flex:1"><figcaption style="margin:0 0 8px">Aujourd’hui : une fenêtre au centre, sans tournée</figcaption><img src="${img('1-avant-nouveau-site.png')}" style="width:100%;border-radius:10px;box-shadow:0 8px 30px rgba(0,0,0,.12)"></figure>
    <figure style="margin:0;flex:1"><figcaption style="margin:0 0 8px">Proposé : un tiroir à droite, en trois étapes (ici la 2, la tournée)</figcaption><img src="${img('5-apres-site-2.png')}" style="width:100%;border-radius:10px;box-shadow:0 8px 30px rgba(0,0,0,.12)"></figure></body>`);
  await q.waitForTimeout(300); await q.screenshot({ path: path.join(OUT, '0-avant-apres.png'), fullPage: true }); console.log('✓ 0-avant-apres');

  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
