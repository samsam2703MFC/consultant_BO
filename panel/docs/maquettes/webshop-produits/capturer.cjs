/* « Boutique en ligne › Produits : retirer un produit de mon webshop » (05/12/2026) : avant / après.
 * AVANT : le vrai dashboard d'aujourd'hui (site assemblé servi en local), magasin 3, la page Boutique en ligne.
 * APRÈS : la même page, où un troisième onglet « Produits » est DESSINÉ par ce script (aucun code du dashboard n'est
 * changé). Les produits, catégories, prix et gammes sont ceux que le webshop de Gosselies lit dans TF Buddy
 * (GET /shops/3/products/available?include=webshop,availability_periods, lecture publique) ; les produits marqués
 * « obligatoire » et « retiré » sont des EXEMPLES (voir LISEZMOI.md : la liste des obligatoires ne se lit qu'avec le
 * compte TF Buddy du magasin, et le retrait par magasin n'existe pas encore dans l'API).
 *   php shared/bin/assembler_public.php <site> && php -S 127.0.0.1:8098 -t <site> <site>/router.php &
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8099 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   node panel/docs/maquettes/webshop-produits/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), { execFileSync } = require('child_process');
const OUT = __dirname, PROD = 'http://185.180.206.46/consulant_bo/api/cockpit', BANC = 'http://127.0.0.1:8099/api/cockpit';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000), JETON = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_owner: 57 }) + '.banc-magasin';
// Exemples de la maquette (pas des données) : ce que le réseau rendrait obligatoire, ce que le magasin aurait retiré.
const OBLIGATOIRES = ['Pain Demi-Gris', 'Pain Doré', 'Baguette Tradition', 'Croissant'];
const RETIRES = { 'Pavé Seigle & Froment': 'retiré le 02/12', 'Focaccia - Olives': 'retiré le 28/11', 'Quiche Grecque': 'retiré le 28/11' };
const OUVERTES = ['Pain'];

/** Les produits du webshop de Gosselies, lus dans TF Buddy (curl : il passe par le proxy de la session). */
function produits() {
  const brut = execFileSync('curl', ['-sS', '-m', '60', 'https://atelierby.tfbuddy.com/api/v1/shops/3/products/available?include=webshop,availability_periods'], { maxBuffer: 64 * 1024 * 1024 });
  const tous = JSON.parse(brut.toString('utf8'));
  const enLigne = tous.filter(p => p.webshop_active);
  const cats = new Map();
  enLigne.sort((a, b) => a.id_category - b.id_category || a.name.localeCompare(b.name, 'fr')).forEach(p => {
    if (!cats.has(p.id_category)) { cats.set(p.id_category, { nom: (p.category_name || '').trim(), produits: [] }); }
    // La gamme : seulement une gamme de saison (la « Gamme Standard » de tous les produits ne dit rien), sans son émoji.
    const g = (p.availability_periods || []).find(x => !/standard/i.test(x.name || ''));
    cats.get(p.id_category).produits.push({ nom: p.name.replace(/\s+/g, ' ').trim(), prix: parseFloat(p.portion_price_gross) || 0,
      retrait: !!p.click_and_collect, bureau: !!p.office_delivery, gamme: g ? g.name.replace(/[^\p{L}\p{N}\s&'’.-]/gu, '').trim() : '' });
  });
  return { cats: [...cats.values()], nTous: tous.length, nWebshop: enLigne.length };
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
  const dessiner = async etat => p.evaluate(([D, OBLIGATOIRES, RETIRES, OUVERTES, etat]) => {
    const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const fE = v => v.toLocaleString('fr-BE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
    const m = document.querySelector('.btq-module'), tete = m.querySelector('.cai-tete');
    if (!document.getElementById('mq-style')) {
      const s = document.createElement('style'); s.id = 'mq-style';
      s.textContent = `.mq-wp .pdt-t { width: 100%; } .mq-wp tr.pdt-cat td { cursor: pointer; }
        .mq-wp tr.pdt-cat .mq-ch { display: inline-block; width: 14px; color: var(--muted); }
        .mq-wp .mq-sw.switch { display: inline-flex; width: auto; gap: 8px; padding: 2px 0; border: 0; background: none; border-radius: 0; }
        .mq-wp .mq-sw .switch__label { font-size: 12.5px; min-width: 62px; text-align: left; }
        .mq-wp .mq-sw.is-fixe { cursor: default; } .mq-wp .mq-sw.is-fixe .switch__track { opacity: .45; }
        .mq-wp .mq-sw.is-fixe .switch__label { color: var(--muted); }
        .mq-wp td.mq-c { width: 190px; white-space: nowrap; } .mq-wp td.mq-n { color: var(--muted); font-size: 12.5px; white-space: nowrap; }
        .mq-wp tr.mq-off td:first-child, .mq-wp tr.mq-off td.num { color: var(--muted); }`;
      document.head.appendChild(s);
    }
    // Les onglets : Réglages · Paiements · Produits (le nouveau, ouvert).
    const nav = tete.querySelector('.cai-tabs');
    nav.querySelectorAll('.page-tabs__tab').forEach(x => x.classList.remove('is-on'));
    if (!nav.querySelector('[data-v="produits"]')) { nav.insertAdjacentHTML('beforeend', '<button type="button" class="page-tabs__tab" data-act="onglet" data-v="produits">Produits</button>'); }
    nav.querySelector('[data-v="produits"]').classList.add('is-on');
    tete.querySelector('.cai-outils').innerHTML = '<input class="input cai-q" type="search" placeholder="Produit ou catégorie" aria-label="Produit ou catégorie">';
    while (tete.nextSibling) { tete.nextSibling.remove(); }

    const retires = Object.assign({}, RETIRES); if (etat === 'retire') { retires['Pain 10 Céréales'] = 'retiré aujourd’hui'; }
    const nRet = Object.keys(retires).length, nObl = OBLIGATOIRES.length;
    const sw = pr => {
      if (OBLIGATOIRES.includes(pr.nom)) { return '<span class="switch mq-sw is-on is-fixe" title="Le réseau garde ce produit en ligne dans tous les magasins"><span class="switch__track" aria-hidden="true"></span><span class="switch__label">obligatoire</span></span>'; }
      const on = !retires[pr.nom];
      return `<button type="button" class="switch mq-sw${on ? ' is-on' : ''}" role="switch" aria-checked="${on}"><span class="switch__track" aria-hidden="true"></span><span class="switch__label${on ? '' : ' cai-ko'}">${on ? 'en ligne' : 'retiré'}</span></button>`;
    };
    const ligne = pr => {
      const off = !!retires[pr.nom];
      let h = `<tr class="${off ? 'mq-off' : ''}"><td>${esc(pr.nom)}${pr.gamme ? `<span class="sub">${esc(pr.gamme)}</span>` : ''}</td><td class="num">${pr.prix > 0 ? fE(pr.prix) : '<span class="cai-faible">par portion</span>'}</td>
        <td class="mq-n">${pr.retrait && pr.bureau ? 'retrait · livraison au bureau' : pr.retrait ? 'retrait' : pr.bureau ? 'livraison au bureau' : '—'}</td><td class="mq-n">${off ? esc(retires[pr.nom]) : ''}</td><td class="mq-c">${sw(pr)}</td></tr>`;
      if (etat === 'confirme' && pr.nom === 'Pain 10 Céréales') {
        h += `<tr class="pdt-apercu-l"><td colspan="5"><div class="pdt-apercu"><span>Retirer « Pain 10 Céréales » du webshop de Gosselies ? Il reste en caisse et dans les autres magasins. Les commandes déjà passées ne changent pas.</span>
          <span class="cai-btns"><button type="button" class="btn btn--sm btn--primary">Retirer du webshop</button><button type="button" class="btn btn--sm btn--ghost">Annuler</button></span></div></td></tr>`;
      }
      return h;
    };
    let corps = '';
    const filtre = etat === 'retires';
    D.cats.forEach(c => {
      const R = c.produits.filter(x => retires[x.nom]), O = c.produits.filter(x => OBLIGATOIRES.includes(x.nom));
      if (filtre && !R.length) { return; }
      const ouvert = filtre || OUVERTES.includes(c.nom);
      const enLigne = c.produits.length - R.length;
      corps += `<tr class="pdt-cat"><td colspan="5"><span class="mq-ch">${ouvert ? '▾' : '▸'}</span>${esc(c.nom)}<span class="cai-faible"> · ${enLigne} en ligne${O.length ? ` · ${O.length} ${O.length > 1 ? 'obligatoires' : 'obligatoire'}` : ''}</span>${R.length ? `<span class="cai-ko"> · ${R.length} ${R.length > 1 ? 'retirés' : 'retiré'}</span>` : ''}</td></tr>`;
      if (ouvert) { corps += (filtre ? R : c.produits).map(ligne).join(''); }
    });
    const seg = L => `<div class="seg cai-seg" role="group">${L.map(([l, on]) => `<button type="button" class="${on ? 'is-on' : ''}">${l}</button>`).join('')}</div>`;
    const msg = etat === 'retire' ? '<div class="cai-msg cai-ok">« Pain 10 Céréales » n’est plus sur le webshop de Gosselies. Il reste en caisse.</div>' : '';
    tete.insertAdjacentHTML('afterend', `<div class="pdt mq-wp">
      <p class="cai-res"><b>${D.nWebshop - nRet} produits en ligne</b> sur le webshop de Gosselies · <span class="cai-ko">${nRet} retirés par vous</span> · ${nObl} obligatoires, que le réseau garde en ligne. Un produit retiré ici reste en caisse.</p>
      ${msg}
      <div class="pdt-filtres">${seg([['Tous ' + D.nWebshop, !filtre], ['En ligne ' + (D.nWebshop - nRet), false], ['Retirés par vous ' + nRet, filtre], ['Obligatoires ' + nObl, false]])}<span class="cai-btns"><button type="button" class="btn btn--sm btn--ghost">Voir mon webshop</button></span></div>
      <section class="card table-card cai-carte"><div class="table-scroll"><table class="pdt-t"><thead><tr><th>Produit</th><th class="num">Prix TTC</th><th>Proposé en</th><th></th><th>Sur mon webshop</th></tr></thead><tbody>${corps}</tbody></table></div></section>
      <p class="cai-aide">Retirer un produit ici ne touche que le webshop de Gosselies. Le réseau choisit les produits proposés au webshop, leur gamme et ceux qui sont obligatoires ; le prix se change dans Vendre › Produits › Tarifs.</p></div>`);
    window.scrollTo(0, 0);
  }, [D, OBLIGATOIRES, RETIRES, OUVERTES, etat]);

  await dessiner('liste'); await photo('apres-1-onglet-produits');
  await dessiner('confirme'); await photo('apres-2-retirer-confirmer');
  await dessiner('retire'); await photo('apres-3-retire');
  await dessiner('retires'); await photo('apres-4-retires-par-vous');
  if (err.length) { console.log('erreurs de page :', err); }
  await b.close();
})();
