/* Le dashboard au téléphone face à la PWA de TF Buddy (04/12/2026) : captures AVANT (le vrai dashboard, au banc) et
 * APRÈS (les maquettes statiques A et B), au format iPhone 13 (390 × 844, devices['iPhone 13']). Données FICTIVES.
 * Rien ne sort de la machine : toute requête hors de 127.0.0.1 est refusée.
 *   BANC_ACCES=panel PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8571 panel/docs/maquettes/clients-panel/banc/banc.php &
 *   php -S 127.0.0.1:8572 -t . &                                       (depuis la racine du dépôt : les maquettes)
 *   node panel/docs/maquettes/telephone-pwa/capturer.cjs [avant|apres]  */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path');
const OUT = __dirname, BANC = 'http://127.0.0.1:8571', STAT = 'http://127.0.0.1:8572/panel/docs/maquettes/telephone-pwa/';
const QUOI = process.argv[2] || 'tout';
const b64 = o => Buffer.from(JSON.stringify(o)).toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
const T = Math.floor(Date.now() / 1000);
const jeton = 'eyJhbGciOiJub25lIn0.' + b64({ exp: T + 3600, shop: 3, id_shop: 3, sub: 57 }) + '.banc-magasin';

/* AVANT : l'adresse que le magasin ouvrirait pour chaque entrée « pwa: true » du panel, et ce que le dashboard en fait. */
const AVANT = [
  ['0-menu', 'vue=ops', 'Le menu du téléphone : six onglets en bas, pas de rail'],
  ['1-commandes', 'vue=commandes', 'Commandes clients (/client-orders)'],
  ['2-tournees', 'vue=tournees', 'Tournées de livraison (/client-orders/delivery-routes)'],
  ['3-produits', 'vue=produits&pr=tarifs', 'Produits (/products)'],
  ['4-campagnes', 'vue=marketing&mk=campagnes', 'Campagnes (/franchise/campaigns)'],
  ['5-appareils', 'vue=reglages&rg=appareils', 'Appareils (/shops/devices)'],
  ['6-etiquettes', 'vue=reglages&rg=etiquettes', 'Imprimante d’étiquettes (/shops/product-label-printer)'],
  ['7-boutique-reglages', 'vue=boutique&bo=reglages', 'Réglages du webshop (/webshop/settings)'],
  ['8-demandes-zone', 'vue=bureaux', 'Demandes de zone de livraison (/webshop/delivery-interests)'],
  ['9-boutique-paiements', 'vue=boutique&bo=paiements', 'Paiements en ligne (/webshop/payments)'],
  ['10-redevances', 'vue=redevances', 'Redevances (/royalties)'],
  ['11-base-connaissance', 'vue=assistance&as=savoir', 'Base de connaissance (/knowledge-base/resources)'],
  ['12-abonnement', 'vue=reglages&rg=abonnement', 'Abonnement (/billing)'],
];
/* APRÈS : les écrans des deux variantes (apres-A.html, apres-B.html ; #ecran). */
const APRES = {
  A: ['0-menu', '1-produits-tarifs', '2-produits-en-caisse', '3-boutique', '4-redevances', '5-base-connaissance'],
  B: ['0-menu', '1-produits-tarifs', '2-produits-prix', '3-produits-stock', '4-campagnes', '5-boutique-reglages', '6-boutique-paiements', '7-redevances', '8-reglages-appareils', '9-reglages-etiquettes', '10-abonnement'],
};

(async () => {
  const b = await pw.chromium.launch({ args: ['--proxy-bypass-list=127.0.0.1;localhost', '--proxy-server=direct://'] });
  const err = [];
  const ctx = await b.newContext({ ...pw.devices['iPhone 13'], locale: 'fr-BE' });
  // Le compte TF Buddy du magasin (jeton du banc, jamais un vrai) : les modules lisent comme le magasin connecté.
  await ctx.addInitScript(([j, t]) => { try { localStorage.setItem('tfb-magasin:3', JSON.stringify({ acces: j, renouvellement: 'banc-r0', expireAcces: t + 3600, expireSession: t + 43200 })); } catch (e) { /* page statique */ } }, [jeton, T]);
  await ctx.route('**/*', r => {
    const u = new URL(r.request().url());
    if (u.hostname !== '127.0.0.1') { return r.abort(); }
    // La garde des pages : une session de magasin fictive (Gosselies, magasin 3).
    if (u.pathname.endsWith('/api/cockpit/acces/moi')) { return r.fulfill({ json: { connecte: true, role: 'franchise', nom: 'Gosselies', shops: ['3'] } }); }
    return r.continue();
  });
  const p = await ctx.newPage();
  p.on('pageerror', e => err.push(e.message));
  p.on('dialog', d => d.dismiss());
  const prise = async nom => { await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(400); await p.screenshot({ path: path.join(OUT, nom + '.png') }); console.log('✓', nom); };

  if (QUOI !== 'apres') {
    for (const r of ['boutique', 'assistance', 'redevances', 'reglages', 'livraison', 'preparation', 'produits', 'hors-zone']) { await fetch(BANC + '/banc/' + r + '-raz').catch(() => null); }
    for (const [nom, q, lib] of AVANT) {
      await p.goto(BANC + '/dashboard/index.html?shop=3&' + q, { waitUntil: 'networkidle' });
      await p.waitForTimeout(2200);
      // Les demandes de zone : le bloc « Demandes hors zone », en bas de Livraison › Bureaux.
      let defile = 0;
      if (nom === '8-demandes-zone') {
        defile = await p.evaluate(() => { const t = [...document.querySelectorAll('.pcl-lien-titre')].find(x => /hors zone/.test(x.textContent)); return t ? Math.max(0, t.getBoundingClientRect().top + window.scrollY - 140) : 0; });
      }
      const vue = new URL(p.url()).searchParams.get('vue');
      const demandee = new URLSearchParams(q).get('vue');
      const ouvert = vue === demandee || (demandee === 'redevances' && vue === 'tresorerie') ? 'ouvert tel quel' : 'retombe sur ?vue=' + vue + (vue === 'jour' ? ' (Exploitation)' : '');
      // La légende de la capture (une bande sombre au-dessus de l'écran, pas un élément du dashboard).
      await p.evaluate(([lib, q, ouvert, y]) => {
        const d = document.createElement('div');
        d.style.cssText = 'position:fixed;left:0;right:0;top:0;z-index:999;background:#1c1a17;color:#faf7f2;font:400 11px/1.4 Gotham,system-ui,sans-serif;padding:7px 12px;letter-spacing:.01em';
        d.textContent = 'AVANT · ' + lib + ' · adresse ?' + q + ' → ' + ouvert;
        document.body.appendChild(d);
        document.body.style.paddingTop = d.offsetHeight + 'px';
        window.scrollTo(0, y);
      }, [lib, q, ouvert, defile]);
      const large = await p.evaluate(() => document.documentElement.scrollWidth);
      console.log(nom, q, '→', p.url().replace(/^.*\?/, '?'), '·', ouvert, '· largeur de la page', large, 'px (écran 390)');
      await prise('avant-' + nom);
    }
  }
  if (QUOI !== 'avant') {
    for (const v of ['A', 'B']) {
      for (const e of APRES[v]) {
        await p.goto(STAT + 'apres-' + v + '.html#' + e, { waitUntil: 'networkidle' });
        await p.evaluate(() => window.scrollTo(0, 0));
        await prise('apres-' + v + '-' + e);
        // Le feuillet « Plus » défile : sa fin, en seconde capture.
        if (e === '0-menu') { await p.evaluate(() => { const f = document.querySelector('.tp-feuil'); f.scrollTop = f.scrollHeight; }); await prise('apres-' + v + '-0b-menu-fin'); }
      }
    }
  }
  console.log('erreurs', err.length ? err : 'aucune');
  await b.close();
})();
