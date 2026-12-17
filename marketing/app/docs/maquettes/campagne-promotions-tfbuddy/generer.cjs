// Maquette « Relier les promotions de TF Buddy à une campagne » (16/12/2026, Sam : « relier les promotions dans les
// commandes marketing (rajouter dans le module (api tfbuddy promotions)) », puis « Relier les existantes »).
// Le VRAI constructeur de campagne (Vite en local, `npx vite --port 5173` dans marketing/app), étape « Produits & offre »
// › « Offre » de la campagne n° 26 « Galette des rois ». Les réponses de l'API sont celles du serveur en ligne, relevées
// le 16/12/2026 par marketing/tools/campagne_message.php (modes `brut` et `promotions`, lecture seule) : DONNEES=<dossier>
// des fichiers JSON, hors du dépôt (le dépôt est public : le catalogue, les boutiques et les agences n'y vont pas).
// Avant : l'écran tel quel. Après : la partie « 4 · Promotions de TF Buddy », ajoutée dans la page ; les promotions qu'elle
// montre sont CALCULÉES ici sur les 176 promotions lues en ligne (celles qui portent sur un produit de l'offre), rien n'est
// écrit à la main. Rien n'est codé dans l'application avant la validation.
const { chromium } = require('playwright')
const fs = require('fs'); const path = require('path')
const ici = (f) => path.join(__dirname, f)
const D = (f) => fs.readFileSync(path.join(process.env.DONNEES, f + '.json'), 'utf8')
const BASE = process.env.FRONT || 'http://localhost:5173'

async function ouvrir(b, apres) {
  const p = await b.newPage({ viewport: { width: 1440, height: 1400 }, deviceScaleFactor: 2, locale: 'fr-BE', timezoneId: 'Europe/Brussels' })
  const rep = {
    '/session': JSON.stringify({ authenticated: true, user_id: 1, role: 'BRAND_ADMIN', brand_id: 1, shop_ids: null, via: 'erp', label: 'réseau' }),
    '/campaigns/26/draft': D('campaigns_26_draft'), '/campaigns/26': D('campaigns_26'), '/offer-items': D('offer-items'),
    '/references': D('references'), '/brands': D('brands'), '/shops': D('shops'), '/agencies': D('agencies'),
    '/erp-promotions': D('erp-promotions'),
    // Aucun bon pour cette campagne (vrai le 16/12/2026).
    '/campaigns/26/vouchers': JSON.stringify({ vouchers: [], configured: true, canEdit: true }),
  }
  // Rien ne part : toute écriture est refusée, toute lecture est servie par les relevés.
  await p.route(/\/api\/v1\/marketing\//, (r) => {
    if (r.request().method() !== 'GET') return r.abort()
    const chemin = new URL(r.request().url()).pathname.replace(/^.*\/api\/v1\/marketing/, '')
    return r.fulfill({ status: 200, contentType: 'application/json', body: rep[chemin] ?? '[]' })
  })
  // Le Social : aucun post ni publicité rattachés à la campagne n° 26 (vrai le 16/12/2026).
  await p.route(/\/social\/api\/v1\/social\/operations\/bo-26\/rattache/, (r) => r.fulfill({ status: 200, contentType: 'application/json',
    body: JSON.stringify({ operation: 'bo-26', posts: { total: 0, parStatut: {} }, publicationsMeta: 0, publicites: [], totaux: { clics: 0, affichages: 0, depense: 0, devise: 'EUR' }, webshop: '' }) }))
  await p.goto(BASE + '/?campagne=26&assistant=1', { waitUntil: 'networkidle' })
  await p.locator('button:has-text("Produits & offre")').first().click()
  await p.waitForTimeout(600)
  await p.getByRole('button', { name: 'Offre', exact: true }).or(p.getByRole('tab', { name: 'Offre', exact: true })).first().click()
  await p.waitForFunction(() => /3 · Produits/.test(document.body.textContent) && document.querySelector('.offer-summary'))
  await p.waitForTimeout(800)
  if (apres) await p.evaluate(ajouter, { promos: JSON.parse(D('erp-promotions')).data, catalogue: JSON.parse(D('offer-items')), brouillon: JSON.parse(D('campaigns_26_draft')), boutiques: JSON.parse(D('shops')) })
  await p.evaluate(() => { document.querySelector('.offer-summary').scrollIntoView({ block: 'end' }); window.scrollBy(0, 230) })
  await p.waitForTimeout(400)
  return p
}

// La partie proposée, posée dans la page (mêmes classes que l'écran : offer-col, section-label, product-row, muted).
function ajouter({ promos, catalogue, brouillon, boutiques }) {
  const jour = (d) => d ? d.slice(8, 10) + '/' + d.slice(5, 7) + '/' + d.slice(0, 4) : null
  const debut = brouillon.starts_on, fin = brouillon.ends_on
  const ids = new Set((brouillon.offer?.items ?? []).map((i) => i.offer_item_id))
  const erpOffre = new Set(catalogue.filter((x) => ids.has(x.id) && /^erp-\d+$/.test(x.sku_ref ?? '')).map((x) => Number(x.sku_ref.slice(4))))
  const villes = new Map(boutiques.map((s) => [s.erp_shop_id, s.city === 'Nysa' ? 'Gembloux' : s.city]))
  const campagne = new Set(boutiques.filter((s) => (brouillon.shop_ids ?? []).includes(s.id)).map((s) => s.erp_shop_id))
  const meca = (p) => {
    const m = p.mechanic ?? {}; const r = m.reward ?? {}
    if (r.type === 'amountOff' && r.amountCents) return '−' + (r.amountCents / 100).toLocaleString('fr-BE') + ' €'
    if (r.type === 'percentage' && r.percent) return '−' + r.percent + ' %'
    if (m.mechanism === 'BUY_N_FOR_FIXED_PRICE') return m.quantity + ' pour un prix fixe'
    if (m.buyQuantity && m.getQuantity) return m.buyQuantity + ' + ' + m.getQuantity + ' offert'
    return 'promotion'
  }
  const h = (t) => String(Number(t.slice(0, 2))) + ' h' + (t.slice(3, 5) === '00' ? '' : t.slice(3, 5))
  const jours = (p) => { const s = p.schedule ?? []; return s.length === 7 && s.every((x) => x.from === s[0].from && x.to === s[0].to) ? 'tous les jours ' + h(s[0].from) + '–' + h(s[0].to) : s.length ? s.length + ' jours par semaine' : null }
  const touche = promos.filter((p) => p.status === 'ACTIVE' && (p.products ?? []).some((x) => erpOffre.has(x.erpProductId)))
  const lignes = touche.map((p) => {
    const finie = p.validTo && p.validTo < debut, pasCommencee = p.validFrom && p.validFrom > fin
    const ou = p.shopScope === 'all' ? 'tout le réseau' : p.shops.map((s) => villes.get(s.erpShopId) ?? s.name).join(', ')
    const manque = p.shopScope === 'all' ? [] : [...campagne].filter((e) => !p.shops.some((s) => s.erpShopId === e)).map((e) => villes.get(e))
    const quand = p.validFrom || p.validTo ? (p.validFrom ? 'du ' + jour(p.validFrom) + ' ' : '') + (p.validTo ? 'au ' + jour(p.validTo) : '') : 'sans dates'
    const bon = p.activationMode === 'VOUCHER_ONLY' ? 'avec un bon' : 'automatique en caisse'
    return { p, reliee: !finie && !pasCommencee, finie, pasCommencee, detail: ['n° ' + p.erpId, meca(p), bon, jours(p), quand].filter(Boolean).join(' · '), ou, manque }
  })
  const n = lignes.filter((l) => l.reliee).length
  const col = document.createElement('section'); col.className = 'offer-col'
  col.innerHTML = `<h3 class="section-label">4 · Promotions de TF Buddy <span class="muted">(${n} reliée${n > 1 ? 's' : ''})</span></h3>
    <p class="muted" style="margin:2px 0 8px;font-size:12px">Celles qui portent sur les produits de l’offre, lues dans TF Buddy. Reliées, elles suivent la campagne : le suivi les montre, Trooper et le community manager des magasins les citent.</p>
    <div class="product-rows">${lignes.map((l) => `
      <button type="button" class="product-row" aria-pressed="${l.reliee}" ${l.reliee ? '' : 'disabled'} style="align-items:flex-start;${l.reliee ? '' : 'opacity:.55;cursor:default'}">
        <span class="product-row__box${l.reliee ? ' is-on' : ''}" style="margin-top:1px"></span>
        <span style="display:flex;flex-direction:column;gap:3px">
          <span>« ${l.p.name} »</span>
          <span class="muted" style="font-size:11px">${l.detail}</span>
          <span style="font-size:11px">${l.finie ? `<span style="color:var(--accent)">Finit le ${jour(l.p.validTo)}, avant la campagne (${jour(debut)}) : elle ne peut pas être reliée.</span>`
            : l.pasCommencee ? `<span style="color:var(--accent)">Commence après la campagne.</span>`
            : `<span class="muted">${l.ou}</span>${l.manque.length ? ` <span style="color:var(--accent)">— pas à ${l.manque.join(', ')}</span>` : ''}`}</span>
        </span>
      </button>`).join('')}
    </div>
    <input type="search" class="prospects__search" placeholder="Relier une autre promotion…" style="margin-top:10px;width:320px">
    <p class="muted" style="margin:6px 0 0;font-size:11px">${promos.length} promotions lues dans TF Buddy, relues toutes les 15 minutes. Elles se créent et se modifient dans TF Buddy.</p>`
  const produits = [...document.querySelectorAll('.offer-col')].find((s) => /3 · Produits/.test(s.textContent))
  produits.after(col)
  const resume = document.querySelector('.offer-summary span')
  if (resume) resume.append(` · ${n} promotion${n > 1 ? 's' : ''} de TF Buddy`)
  // Le résumé de droite : une ligne de plus sous « Bons ».
  const bons = [...document.querySelectorAll('dt, th, span, div')].find((e) => e.children.length === 0 && e.textContent.trim() === 'Bons')
  const ligne = bons?.parentElement
  if (ligne) { const c = ligne.cloneNode(true); const f = [...c.querySelectorAll('*')].filter((e) => e.children.length === 0)
    if (f.length >= 2) { f[0].textContent = 'Promotions TF Buddy'; f[f.length - 1].textContent = lignes.filter((l) => l.reliee).map((l) => 'n° ' + l.p.erpId).join(', ') || 'aucune'; ligne.after(c) } }
}

;(async () => {
  const b = await chromium.launch()
  await (await ouvrir(b, false)).screenshot({ path: ici('1-avant.png') })
  await (await ouvrir(b, true)).screenshot({ path: ici('2-apres.png') })
  const pl = await b.newPage({ viewport: { width: 2960, height: 1500 }, deviceScaleFactor: 1 })
  const img = (f) => 'data:image/png;base64,' + fs.readFileSync(ici(f)).toString('base64')
  await pl.setContent(`<body style="margin:0;background:#F5EFE4;font:600 26px system-ui;color:#1C1A17;display:flex;gap:40px;padding:30px">
    <div><div style="margin-bottom:14px">Avant · l’étape Offre, campagne n° 26</div><img src="${img('1-avant.png')}" style="width:1440px;border:1px solid #e6e0d8"></div>
    <div><div style="margin-bottom:14px">Après · maquette : les promotions de TF Buddy reliées</div><img src="${img('2-apres.png')}" style="width:1440px;border:1px solid #e6e0d8"></div></body>`)
  await pl.screenshot({ path: ici('planche.png'), fullPage: true })
  await b.close()
})()
