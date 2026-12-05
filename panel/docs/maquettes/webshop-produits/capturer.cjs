/* « Boutique en ligne › Produits : le grand tableau » (05/12/2026, version 3) : avant / après.
 * AVANT : le vrai dashboard d'aujourd'hui (site assemblé servi en local), magasin 3, la page Boutique en ligne.
 * APRÈS : la même page, où un troisième onglet « Produits » est DESSINÉ par ce script (aucun code du dashboard n'est
 * changé). Un seul tableau, catégorie › produits (une ligne de catégorie avec ses comptes, ses produits dessous). Ce que le réseau règle se LIT (gamme,
 * obligatoire, webshop_active, click_and_collect, office_delivery : un magasin n'écrit pas les réglages du réseau,
 * Sam, 05/12/2026) ; le magasin n'a qu'un interrupteur, celui que l'API de TF Buddy tient par magasin : sale_enabled
 * (PATCH /shops/{s}/products/{id} : ce magasin, caisse et webshop ensemble), grisé pour un produit obligatoire. Tout ce que montre le tableau est lu
 * dans TF Buddy (GET /shops/3/products/available?include=webshop,availability_periods, lecture publique), SAUF la
 * colonne « Obligatoire », un EXEMPLE : elle ne se lit qu'avec le compte TF Buddy du magasin (weekly-template).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/webshop-produits/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), { execFileSync } = require('child_process');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
// Exemple de la maquette (pas une donnée) : ce que le modèle de la semaine dirait obligatoire.
const OBLIGATOIRES = ['Pain Demi-Gris', 'Pain Doré', 'Baguette Tradition', 'Croissant'];

/** Les produits du webshop de Gosselies, lus dans TF Buddy (curl : il passe par le proxy de la session). */
function produits() {
  const brut = execFileSync('curl', ['-sS', '-m', '60', 'https://atelierby.tfbuddy.com/api/v1/shops/3/products/available?include=webshop,availability_periods'], { maxBuffer: 64 * 1024 * 1024 });
  const tous = JSON.parse(brut.toString('utf8'));
  const net = t => String(t || '').replace(/[^\p{L}\p{N}\s&'’.,()/+Ø⌀-]/gu, '').replace(/\s+/g, ' ').trim();
  const jm = d => /^\d{4}-(\d\d)-(\d\d)/.test(d || '') ? RegExp.$2 + '/' + RegExp.$1 : '';
  const L = tous.sort((a, b) => a.id_category - b.id_category || a.name.localeCompare(b.name, 'fr')).map(p => {
    // La gamme en cours aujourd'hui : celle de saison s'il y en a une (avec sa fin), sinon la gamme standard.
    const md = (new Date().getMonth() + 1) * 100 + new Date().getDate();
    const couvre = x => x.from_md == null || x.to_md == null ? true : x.from_md <= x.to_md ? md >= x.from_md && md <= x.to_md : md >= x.from_md || md <= x.to_md;
    const P = (p.availability_periods || []).filter(couvre), g = P.find(x => !/standard/i.test(x.name || '')) || P[0];
    return { nom: net(p.name), cat: net(p.category_name), prix: parseFloat(p.portion_price_gross) || 0, webshop: !!p.webshop_active,
      retrait: !!p.click_and_collect, bureau: !!p.office_delivery, gamme: g ? net(g.name).replace(/^Gamme /, '') : '',
      fin: g && !/standard/i.test(g.name || '') ? jm(g.end_date) : '' };
  });
  return { L, n: L.length, nWebshop: L.filter(x => x.webshop).length };
}

(async () => {
  const D = produits();
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'], env: Object.assign({}, process.env, { LANG: 'fr_BE.UTF-8' }) });
  await fetch('http://127.0.0.1:8099/banc/boutique-raz');
  const ctx = await b.newContext({ viewport: { width: 1440, height: 940 }, deviceScaleFactor: 2, locale: 'fr-BE' });
  await ctx.addInitScript(([j, t]) => { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: null, expireAcces: t + 3600, expireSession: t + 43200 })); }, [JETON, T]);
  await ctx.route('**/api/cockpit/**', async r => {
    const u = new URL(r.request().url()), pa = u.pathname.replace(/^.*\/api\/cockpit/, '') + u.search, m = r.request().method();
    if (/^\/pwa\//.test(pa)) { return r.fulfill({ json: { nc: [], retours: [], photos: [], niveaux: [] } }); }
    const banc = /^\/dashboard\/(boutique|tfb)/.test(pa);
    if (m !== 'GET') { return banc ? r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }) : r.fulfill({ status: 403, json: { error: 'capture : lecture seule' } }); }
    try {
      const h = { 'Content-Type': 'application/json' }; const j = r.request().headers()['x-tfb-jeton']; if (j) { h['X-TFB-Jeton'] = j; }
      const res = await fetch((banc ? BANC : PROD) + pa, { method: 'GET', headers: h, signal: AbortSignal.timeout(30000) });
      return r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) });
    } catch (e) { return r.fulfill({ status: 504, json: { error: 'capture : ' + e.message } }); }
  });
  const p = await ctx.newPage();
  const err = []; p.on('pageerror', e => err.push(e.message));
  const photo = async nom => { await p.waitForTimeout(400); await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); };

  await p.goto('http://127.0.0.1:8098/dashboard/?shop=3&vue=boutique', { waitUntil: 'domcontentloaded' });
  await p.waitForSelector('#db-rail', { timeout: 90000 });
  await p.waitForSelector('.btq-module .cai-tete', { timeout: 90000 });
  await p.waitForSelector('.btq-bloc[data-bloc="collect"]', { timeout: 60000 });
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.evaluate(() => document.fonts.ready);
  await p.waitForTimeout(6000);   // le rail finit de lire l'objectif du jour
  await photo('avant-1-boutique-deux-onglets');

  // APRÈS : l'onglet « Produits », dessiné dans la vraie page avec les classes du dashboard (.cai-*, .pdt-*, .seg, .switch).
  const dessiner = async etat => p.evaluate(([D, OBLIGATOIRES, etat]) => {
    const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const fE = v => v.toLocaleString('fr-BE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
    const m = document.querySelector('.btq-module'), tete = m.querySelector('.cai-tete');
    if (!document.getElementById('mq-style')) {
      const s = document.createElement('style'); s.id = 'mq-style';
      s.textContent = `.mq-wp .pdt-t { width: 100%; table-layout: fixed; } .mq-wp .pdt-t td { padding-top: 6px; padding-bottom: 6px; }
        .mq-wp .pdt-t td, .mq-wp .pdt-t th { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; padding-left: 10px; padding-right: 10px; }
        .mq-wp .pdt-t td:first-child, .mq-wp .pdt-t th:first-child { padding-left: 16px; }
        .mq-wp .pdt-t tr.pdt-apercu-l td { white-space: normal; }
        .mq-wp .pdt-t thead tr.mq-g th { padding-bottom: 0; border-bottom: 0; color: var(--ink); letter-spacing: .02em; text-transform: none; font-size: 12.5px; }
        .mq-wp .pdt-t thead tr.mq-g th em { font-style: normal; color: var(--muted); }
        .mq-wp .pdt-t th.mq-s, .mq-wp .pdt-t td.mq-s { text-align: center; }
        .mq-wp .pdt-t th.mq-b, .mq-wp .pdt-t td.mq-b { border-left: 1px solid var(--line); }
        .mq-wp .mq-sw.switch { display: inline-flex; width: auto; padding: 0; border: 0; background: none; border-radius: 0; vertical-align: middle; }
        .mq-wp .mq-sw.is-fixe { cursor: not-allowed; } .mq-wp .mq-sw.is-fixe.is-on .switch__track { background: #CFC8BD; }
        .mq-wp .pdt-t td.mq-p { padding-left: 38px; } .mq-wp tr.pdt-cat td { cursor: pointer; }
        .mq-wp tr.pdt-cat .mq-ch { display: inline-block; width: 22px; color: var(--muted); }
        .mq-wp td.mq-n { color: var(--muted); font-size: 12.5px; white-space: nowrap; }
        .mq-wp tr.mq-off td:first-child { color: var(--muted); }
        .mq-wp .mq-tri { color: var(--accent); }`;
      document.head.appendChild(s);
    }
    // Les onglets : Réglages · Paiements · Produits (le nouveau, ouvert).
    const nav = tete.querySelector('.cai-tabs');
    nav.querySelectorAll('.page-tabs__tab').forEach(x => x.classList.remove('is-on'));
    if (!nav.querySelector('[data-v="produits"]')) { nav.insertAdjacentHTML('beforeend', '<button type="button" class="page-tabs__tab" data-act="onglet" data-v="produits">Produits</button>'); }
    nav.querySelector('[data-v="produits"]').classList.add('is-on');
    tete.querySelector('.cai-outils').innerHTML = '<input class="input cai-q" type="search" placeholder="Produit ou catégorie" aria-label="Produit ou catégorie">';
    while (tete.nextSibling) { tete.nextSibling.remove(); }

    const filtre = etat === 'hors' ? 'hors' : 'tous';
    const q = etat === 'ici' ? 'pain' : '';
    tete.querySelector('.cai-q').value = q;
    const V = D.L.filter(x => (filtre === 'hors' ? !x.webshop : true) && (!q || (x.nom + ' ' + x.cat).toLowerCase().includes(q)));
    const on = v => v ? 'oui' : '<span class="cai-faible">—</span>';
    const sw = (on, quoi) => `<button type="button" class="switch mq-sw${on ? ' is-on' : ''}" role="switch" aria-checked="${on}" aria-label="${quoi}"><span class="switch__track" aria-hidden="true"></span></button>`;
    // Un produit obligatoire reste en vente : son interrupteur est allumé et grisé, sans geste (Sam, 05/12/2026).
    const fixe = '<span class="switch mq-sw is-on is-fixe" role="switch" aria-checked="true" aria-disabled="true" title="Produit obligatoire : il reste en vente dans votre magasin"><span class="switch__track" aria-hidden="true"></span></span>';
    const confirme = (texte, bouton) => `<tr class="pdt-apercu-l"><td colspan="8"><div class="pdt-apercu"><span>${texte}</span>
      <span class="cai-btns"><button type="button" class="btn btn--sm btn--primary">${bouton}</button><button type="button" class="btn btn--sm btn--ghost">Annuler</button></span></div></td></tr>`;
    // Catégorie › produits : une ligne de catégorie (ses comptes dans chaque colonne), ses produits dessous.
    const ligne = pr => {
      const obl = OBLIGATOIRES.includes(pr.nom);
      let h = `<tr class="${pr.webshop ? '' : 'mq-off'}"><td class="mq-p">${esc(pr.nom)}</td><td class="num">${pr.prix > 0 ? fE(pr.prix) : '<span class="cai-faible">par portion</span>'}</td>
        <td class="mq-n mq-b">${esc(pr.gamme)}${pr.fin ? ` · jusqu’au ${pr.fin}` : ''}</td><td class="mq-n">${obl ? 'oui' : ''}</td>
        <td class="mq-s">${on(pr.webshop)}</td><td class="mq-s">${on(pr.retrait)}</td><td class="mq-s">${on(pr.bureau)}</td><td class="mq-s mq-b">${obl ? fixe : sw(true, 'En vente ici')}</td></tr>`;
      if (etat === 'ici' && pr.nom === 'Pain 10 Céréales') {
        h += confirme('Ne plus vendre « Pain 10 Céréales » à Gosselies ? Il sort de la <b>caisse et du webshop</b> de votre magasin. Les autres magasins ne changent pas.', 'Ne plus le vendre à Gosselies');
      }
      return h;
    };
    const cats = []; V.forEach(pr => { let c = cats[cats.length - 1]; if (!c || c.nom !== pr.cat) { c = { nom: pr.cat, P: [] }; cats.push(c); } c.P.push(pr); });
    const replie = etat === 'replie';
    const sur = (n, t) => n === t ? `${n}` : n === 0 ? '<span class="cai-faible">—</span>' : `${n} sur ${t}`;
    const corps = cats.map(c => {
      const t = c.P.length, nO = c.P.filter(x => OBLIGATOIRES.includes(x.nom)).length;
      return `<tr class="pdt-cat"><td colspan="2"><span class="mq-ch">${replie ? '▸' : '▾'}</span>${esc(c.nom)}<span class="cai-faible"> · ${t} ${t > 1 ? 'produits' : 'produit'}</span></td>
        <td class="mq-b"></td><td class="mq-n">${nO || ''}</td><td class="mq-s mq-n">${sur(c.P.filter(x => x.webshop).length, t)}</td><td class="mq-s mq-n">${sur(c.P.filter(x => x.retrait).length, t)}</td>
        <td class="mq-s mq-n">${sur(c.P.filter(x => x.bureau).length, t)}</td><td class="mq-s mq-n mq-b">${sur(t, t)}</td></tr>` + (replie ? '' : c.P.map(ligne).join(''));
    }).join('');
    const seg = L => `<div class="seg cai-seg" role="group">${L.map(([l, on]) => `<button type="button" class="${on ? 'is-on' : ''}">${l}</button>`).join('')}</div>`;
    tete.insertAdjacentHTML('afterend', `<div class="pdt mq-wp">
      <p class="cai-res"><b>${D.nWebshop} produits au webshop</b> sur ${D.n} en vente à Gosselies. Le réseau choisit ce qui est au webshop ; vous choisissez ce que votre magasin vend.</p>
      <div class="pdt-filtres">${seg([['Tous ' + D.n, filtre === 'tous'], ['Au webshop ' + D.nWebshop, false], ['Pas au webshop ' + (D.n - D.nWebshop), filtre === 'hors'], ['Obligatoires ' + OBLIGATOIRES.length, false]])}<span class="cai-btns"><button type="button" class="btn btn--sm btn--ghost">${etat === 'replie' ? 'Tout déplier' : 'Tout replier'}</button><button type="button" class="btn btn--sm btn--ghost">Voir mon webshop</button></span></div>
      <section class="card table-card cai-carte"><div class="table-scroll"><table class="pdt-t"><colgroup><col><col style="width:96px"><col style="width:176px"><col style="width:104px"><col style="width:84px"><col style="width:84px"><col style="width:84px"><col style="width:118px"></colgroup><thead>
        <tr class="mq-g"><th colspan="2"></th><th colspan="5" class="mq-b">Réglé par le réseau <em>· les 4 magasins</em></th><th class="mq-s mq-b">Votre magasin</th></tr>
        <tr><th>Catégorie › produit</th><th class="num">Prix TTC</th><th class="mq-b">Gamme</th><th>Obligatoire</th><th class="mq-s">Webshop</th><th class="mq-s">Retrait</th><th class="mq-s">Bureau</th><th class="mq-s mq-b">En vente ici</th></tr>
        </thead><tbody>${corps}</tbody></table></div></section>
      <p class="cai-aide">Webshop, Retrait et Bureau (livraison au bureau) valent pour les 4 magasins : le réseau les règle, comme la gamme et l’obligation. « En vente ici » ne touche que votre magasin, caisse et webshop ensemble ; pour un produit obligatoire il est grisé. Pour retirer un produit du seul webshop : <button type="button" class="linklike">demande au réseau</button>.</p></div>`);
    window.scrollTo(0, 0);
  }, [D, OBLIGATOIRES, etat]);

  // Capture 2 : la recherche « pain » (où sont deux des obligatoires d'exemple), puis un clic sur l'interrupteur.
  await dessiner('tous'); await photo('apres-1-grand-tableau');
  await dessiner('ici'); await photo('apres-2-ne-plus-vendre-ici');
  await dessiner('replie'); await photo('apres-3-tout-replie');
  if (err.length) { console.log('erreurs de page :', err); }
  await b.close();
})();
