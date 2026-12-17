// Maquette « Créer un post du siège avec Trooper, pour tous les magasins » (17/12/2026, Sam : « est-ce que tu peux adapter
// les agents comme dans les franchisés au niveau du layout ? », « pour que la structure soit la même sauf que je puisse
// directement faire les posts dans les langues demandées pour tous les magasins » ; choix : Marketing › Créer un post,
// un post par Page de magasin). Rien n'est codé.
//
// L'AVANT est l'écran réel du siège (`?ecran=social-post`), servi en local : `npx vite` dans marketing/app, l'API du
// Marketing (php -S 127.0.0.1:8000 -t api/public, MAR_DEV_AUTH=1, base de test migrée) et l'API Social
// (php -S 127.0.0.1:8090 dans api/social, SOCIAL_SANS_CONNEXION=1) ; les boutiques sont celles de la base de test.
// L'APRÈS pose, dans la même page (même rail, même en-tête), la structure de « Créer un post » du franchisé
// (src/views/franchise/AssistantCM.tsx, maquettes assistant-community-manager et trooper-agent-d-abord) ; les propositions
// et les phrases de Trooper sont des exemples, les visuels sont ceux des modèles du réseau (../assistant-community-manager).
//
//   node capturer.cjs avant | apres | planche
//   node capturer.cjs code | planche-code : l'écran CODÉ (17/12/2026), servi par l'API Social réelle et le banc ./banc/router.php
//   (Troop simulé, Pages et catalogues posés dans la base de test locale seulement : voir l'en-tête du banc).
const { chromium } = require('playwright')
const fs = require('fs')
const path = require('path')
const ICI = __dirname
const MODE = process.argv[2] || 'avant'
const PAGE = 'http://127.0.0.1:5173/?ecran=social-post'
const img = (f) => 'data:image/' + (f.endsWith('.svg') ? 'svg+xml' : 'jpeg') + ';base64,' + fs.readFileSync(path.join(ICI, '../assistant-community-manager', f)).toString('base64')

const MAGASINS = [['Halle', 'NL'], ['Corbais', 'FR'], ['Sombreffe', 'FR'], ['Gosselies', 'FR']]
const CSS = `
.ts{display:grid;gap:16px}.ts *{box-sizing:border-box}
.ts-tete{display:flex;align-items:center;gap:12px}.ts-tete .sp{flex:1}
.ts-seg{display:inline-flex;background:var(--chip,#efe9e1);border-radius:10px;padding:3px}.ts-seg span{padding:7px 14px;border-radius:8px;font-size:13.5px;color:var(--muted,#6b625a)}
.ts-seg span.on{background:#fff;color:var(--ink,#2b2622);box-shadow:0 1px 2px rgba(0,0,0,.08)}
.ts-corps{display:grid;grid-template-columns:minmax(0,1fr) 340px;gap:16px;align-items:start}
.ts-col{display:grid;gap:14px}
.ts-c{background:#fff;border:1px solid var(--line,#e6e0d8);border-radius:12px;padding:16px 18px}
.ts-et{font-size:11.5px;letter-spacing:.12em;text-transform:uppercase;color:var(--muted,#6b625a);display:flex;align-items:center;gap:8px}.ts-et .sp{flex:1}.ts-et a{letter-spacing:0;text-transform:none;font-size:12.5px;color:var(--muted,#6b625a)}
.ts-ch{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}
.ts-b{border:1px solid var(--line,#e6e0d8);border-radius:8px;padding:7px 12px;font-size:13.5px;background:#fff;color:var(--ink,#2b2622)}
.ts-b.on{border-color:var(--accent,#8D1D2C);color:var(--accent,#8D1D2C);background:#FBF5F5}
.ts-b small{color:var(--muted,#6b625a);margin-left:6px}
.ts-n{width:38px;text-align:center;padding:7px 0}
.ts-cal{display:grid;grid-template-columns:repeat(7,1fr);gap:6px;margin-top:10px}
.ts-cal .h{font-size:11px;text-align:center;color:var(--muted,#6b625a);letter-spacing:.08em}
.ts-cal .s{grid-column:1/-1;font-size:12.5px;color:var(--muted,#6b625a);margin-top:6px}
.ts-cal .d{border:1px solid var(--line,#e6e0d8);border-radius:8px;text-align:center;padding:9px 0;font-size:13.5px}
.ts-cal .d.on{border-color:var(--accent,#8D1D2C);color:var(--accent,#8D1D2C);background:#FBF5F5;font-weight:600}.ts-cal .d.x{color:#c9c2b8;border-style:dashed}.ts-cal .v{visibility:hidden}
.ts-in{border:1px solid var(--line,#e6e0d8);border-radius:8px;padding:10px 12px;font-size:13.5px;color:var(--muted,#9a9188);margin-top:10px;background:#fff}
.ts-pied{display:flex;align-items:center;justify-content:flex-end;gap:14px;font-size:13px;color:var(--muted,#6b625a)}
.ts-go{background:var(--accent,#8D1D2C);color:#fff;border-radius:8px;padding:10px 16px;font-size:14px}
.ts-cm{text-align:center}.ts-cm img.p{width:150px;height:150px}
.ts-cm b{display:block;margin-top:6px;font-size:15px}.ts-cm .h{color:#B5651D;font-size:13px;margin-top:2px}
.ts-bulle{text-align:left;border:1px solid var(--line,#e6e0d8);border-radius:10px;padding:12px 14px;font-size:14px;line-height:1.45;margin-top:12px;background:#FBF9F5}
.ts-rep{display:flex;gap:6px;margin-top:10px}.ts-rep .ts-in{flex:1;margin:0;white-space:nowrap;overflow:hidden}.ts-rep .ts-b{white-space:nowrap}
.ts-bud{display:flex;justify-content:space-between;font-size:12.5px;color:var(--muted,#6b625a);margin-top:10px}
.ts-props{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin-top:12px}
.ts-p{border:1px solid var(--line,#e6e0d8);border-radius:12px;padding:12px;display:grid;gap:8px;align-content:start}
.ts-p .q{display:flex;justify-content:space-between;font-weight:700;font-size:14px}.ts-p .q span{font-weight:400;color:var(--muted,#6b625a)}
.ts-p .m{font-size:12.5px;color:var(--muted,#6b625a)}
.ts-p img{width:100%;aspect-ratio:1;object-fit:cover;border-radius:8px}
.ts-p .t{font-size:13px;line-height:1.4}
.ts-p .l{display:flex;flex-wrap:wrap;gap:4px}.ts-p .l span{font-size:11.5px;border:1px solid var(--line,#e6e0d8);border-radius:6px;padding:3px 6px;color:var(--muted,#6b625a)}
.ts-p .l span.on{border-color:var(--ink,#2b2622);color:var(--ink,#2b2622)}
.ts-p .a{display:flex;gap:6px}.ts-p .a .ts-b{font-size:12.5px;padding:6px 10px}
.ts-note{font-size:12.5px;color:var(--muted,#6b625a)}`

const tete = (on) => `<div class="ts-tete"><span class="sp"></span><div class="ts-seg">${['Trooper', 'Ses propositions', 'Moi-même'].map((t) => `<span class="${t === on ? 'on' : ''}">${t}</span>`).join('')}</div></div>`
const cm = (phrase) => `<div class="ts-c ts-cm"><img class="p" src="${img('cm-H3-neutre.svg')}"><b>Trooper · community manager de la marque</b><div class="h">neutre</div>
  <div class="ts-bulle">${phrase}</div><div class="ts-rep"><div class="ts-in">Une idée ? Dis-la-lui…</div><span class="ts-b">Micro</span><span class="ts-b">Envoyer</span></div>
  <div class="ts-bud"><span>Écouter</span><span>Budget du mois : 3 € sur 500 €</span></div></div>`
const magasins = `<div class="ts-c"><div class="ts-et">Pour quels magasins ? <span class="sp"></span><a>Aucun · Tous</a></div>
  <div class="ts-ch">${MAGASINS.map(([n, l]) => `<span class="ts-b on">${n}<small>${l}</small></span>`).join('')}</div>
  <div class="ts-note" style="margin-top:10px">Chaque magasin reçoit son post, dans la langue de sa Page, à son prix et avec son visuel.</div></div>`
const combien = `<div class="ts-c"><div class="ts-et">Combien de posts je te prépare ?</div><div class="ts-ch">${[1, 2, 3, 4, 5, 6, 7, 8, 9].map((n) => `<span class="ts-b ts-n${n === 3 ? ' on' : ''}">${n}</span>`).join('')}</div></div>`
function calendrier() {
  const j = ['LUN.', 'MAR.', 'MER.', 'JEU.', 'VEN.', 'SAM.', 'DIM.'].map((x) => `<div class="h">${x}</div>`).join('')
  const sem = (titre, jours) => `<div class="s">${titre}</div>` + jours.map((d) => d === null ? '<div class="d v">·</div>' : `<div class="d${[18, 22, 26].includes(d) ? ' on' : ''}${d === 17 ? ' x' : ''}">${d}</div>`).join('')
  return `<div class="ts-c"><div class="ts-et">Pour quels jours ? Touche-les</div><div class="ts-cal">${j}
    ${sem('Cette semaine', [null, null, null, 17, 18, 19, 20])}${sem('Semaine du 21 déc.', [21, 22, 23, 24, 25, 26, 27])}${sem('Semaine du 28 déc.', [28, 29, 30, 31, 1, 2, 3])}</div>
    <div class="ts-note" style="margin-top:10px">3 jours choisis sur 3 · le calendrier du siège : ni quota ni validation, tu confirmes chaque post.</div></div>`
}
const idee = `<div class="ts-c"><div class="ts-et">Une idée en tête ? (facultatif)</div><div class="ts-in">Les bûches de fêtes, la galette des rois…</div></div>`
const prop = (jour, heure, modele, image, texteNl, texteFr) => `<div class="ts-p"><div class="q">${jour}<span>×</span></div><div class="m">${heure} · Facebook + Instagram<br>Modèle « ${modele} »</div>
  <div class="l">${MAGASINS.map(([n, l], i) => `<span class="${i === 0 ? 'on' : ''}">${n} · ${l}</span>`).join('')}</div>
  <img src="${img(image)}"><div class="t"><b>Halle · NL</b> — ${texteNl}</div><div class="t" style="color:var(--muted,#6b625a)"><b>Corbais · FR</b> — ${texteFr}</div>
  <div class="a"><span class="ts-b">Modifier</span><span class="ts-b">Autre idée</span></div></div>`

function apres(ecran) {
  if (ecran === 1) {
    return `<style>${CSS}</style><div class="ts">${tete('Trooper')}<div class="ts-corps"><div class="ts-col">${magasins}${combien}${calendrier()}${idee}
      <div class="ts-pied">Rien n’est programmé avant que tu valides.<span class="ts-go">Prépare mes 3 posts · 4 magasins</span></div></div>
      ${cm('Je prépare les posts du réseau pour les 4 magasins, chacun dans la langue de sa Page : Halle en néerlandais, les autres en français. Dis-moi combien et quels jours.')}</div></div>`
  }
  return `<style>${CSS}</style><div class="ts">${tete('Ses propositions')}<div class="ts-corps"><div class="ts-c"><div class="ts-et">Tes 3 posts · 4 magasins · à relire <span class="sp"></span><a>Changer les magasins, le nombre ou les jours</a></div>
    <div class="ts-props">
      ${prop('ven. 18 déc.', '09:00', 'Produit du jour', 'visuel-3-buche.jpg', 'De bûche chocolade, praliné & hazelnoot: 19,90 € bij L’Atelier By Halle.', 'La bûche Chocolat, praliné & noisettes : 19,90 € chez L’Atelier By Corbais.')}
      ${prop('mar. 22 déc.', '07:30', 'Promotion en %', 'visuel-2-cougnou.jpg', '-20 % op de Cougnou natuur, van 22/12 tot 24/12 bij L’Atelier By Halle.', '-20 % sur le Cougnou nature, du 22/12 au 24/12 chez L’Atelier By Corbais.')}
      ${prop('sam. 26 déc.', '08:00', 'Offre spéciale', 'visuel-1-melocake.jpg', '2+1 op de Melocake – doos van 6 bij L’Atelier By Halle, van 26/12 tot 28/12!', '2+1 sur la Melocake – boîte de 6 chez L’Atelier By Corbais, du 26/12 au 28/12 !')}
    </div>
    <div class="ts-pied" style="margin-top:14px">Chaque post suit les règles de son modèle ; un visuel par magasin, à son prix et dans sa langue.<span class="ts-go">Programmer les 3 posts · 12 publications</span></div></div>
    ${cm('Vendredi, la bûche ; mardi, le cougnou à -20 % ; samedi, la Melocake en 2+1. Touche un magasin sur une carte pour voir son post. Change ce que tu veux, puis programme.')}</div></div>`
}

async function capturer() {
  const b = await chromium.launch()
  const p = await b.newPage({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2 })
  p.on('pageerror', (e) => console.log('pageerror', e.message))
  await p.route('**/marketing/social/api/v1/social/**', async (r) => {
    const u = new URL(r.request().url())
    const res = await fetch('http://127.0.0.1:8090' + u.pathname.replace('/marketing/social', '') + u.search,
      { method: r.request().method(), body: r.request().postData() || undefined, headers: { 'content-type': 'application/json' } })
    r.fulfill({ status: res.status, contentType: 'application/json', body: await res.text() })
  })
  await p.goto(PAGE, { waitUntil: 'networkidle' })
  await p.waitForSelector('.pst')
  await p.waitForTimeout(1000)
  if (MODE === 'avant') {
    await p.screenshot({ path: path.join(ICI, '1-avant.png') })
  } else {
    for (const ecran of [1, 2]) {
      await p.evaluate((html) => { document.querySelector('.social-native.pst').outerHTML = '<div class="social-native">' + html + '</div>' }, apres(ecran))
      await p.waitForTimeout(400)
      await p.screenshot({ path: path.join(ICI, (ecran === 1 ? '2-apres-trooper' : '3-apres-propositions') + '.png') })
      await p.goto(PAGE, { waitUntil: 'networkidle' }); await p.waitForSelector('.pst')
    }
  }
  await b.close()
  console.log(MODE, 'ok')
}

async function code() {
  const b = await chromium.launch()
  const p = await b.newPage({ viewport: { width: 1440, height: 1000 }, deviceScaleFactor: 2 })
  p.on('pageerror', (e) => console.log('pageerror', e.message))
  await p.route('**/marketing/social/api/v1/social/**', async (r) => {
    const u = new URL(r.request().url())
    const res = await fetch('http://127.0.0.1:8090' + u.pathname.replace('/marketing/social', '') + u.search,
      { method: r.request().method(), body: r.request().postData() || undefined, headers: { 'content-type': 'application/json' } })
    r.fulfill({ status: res.status, contentType: 'application/json', body: await res.text() })
  })
  await p.goto(PAGE, { waitUntil: 'networkidle' })
  await p.waitForSelector('.fcm__cm')
  await p.getByRole('button', { name: 'Tous', exact: true }).click()
  await p.locator('.fpub__bloc').filter({ hasText: 'Combien de posts' }).getByRole('button', { name: '3', exact: true }).click()
  for (let k = 0; k < 9 && (await p.locator('.fcm__cal-d.is-on').count()) < 3; k++) {
    await p.locator('.fcm__cal-d:not(.is-off):not(.is-on):not(.is-hors)').first().click()
  }
  await p.fill('.fpub__bloc input.fpub__champ', 'Les viennoiseries du week-end')
  await p.waitForTimeout(300)
  await p.screenshot({ path: path.join(ICI, '4-code-trooper.png') })
  await p.getByRole('button', { name: /^Prépare mes/ }).click()
  await p.waitForSelector('.tsg__cartes')
  await p.waitForFunction(() => document.querySelectorAll('img.tsg__visuel').length >= 3, null, { timeout: 30000 })
  await p.locator('.fcm__carte').nth(1).getByRole('button', { name: /Corbais/ }).click()
  await p.waitForFunction(() => document.querySelectorAll('img.tsg__visuel').length >= 3 && !document.querySelector('.tsg__visuel.is-attente'), null, { timeout: 30000 })
  await p.waitForTimeout(400)
  await p.screenshot({ path: path.join(ICI, '5-code-propositions.png') })
  await b.close()
  console.log('code ok')
}

async function plancheCode() {
  const b = await chromium.launch()
  const p = await b.newPage({ viewport: { width: 1800, height: 900 } })
  const i = (f) => 'data:image/png;base64,' + fs.readFileSync(path.join(ICI, f)).toString('base64')
  await p.setContent(`<style>body{font:14px system-ui;margin:24px;background:#f6f3ee;color:#2b2622}h1{font-size:20px}.l{display:grid;grid-template-columns:1fr 1fr;gap:24px}
    figure{margin:0}figcaption{font-weight:600;margin:10px 0 6px}img{width:100%;border:1px solid #ddd6cc;border-radius:8px}</style>
    <h1>Codé · Marketing › Créer un post · Trooper pour tous les magasins, chacun dans sa langue</h1>
    <div class="l"><figure><figcaption>Trooper · les questions</figcaption><img src="${i('4-code-trooper.png')}"></figure><figure><figcaption>Ses propositions · le post de chaque magasin, rendu par le serveur</figcaption><img src="${i('5-code-propositions.png')}"></figure></div>`)
  await p.waitForTimeout(400)
  await p.screenshot({ path: path.join(ICI, 'planche-code.png'), fullPage: true })
  await b.close()
}

async function planche() {
  const b = await chromium.launch()
  const p = await b.newPage({ viewport: { width: 1800, height: 900 } })
  const i = (f) => 'data:image/png;base64,' + fs.readFileSync(path.join(ICI, f)).toString('base64')
  await p.setContent(`<style>body{font:14px system-ui;margin:24px;background:#f6f3ee;color:#2b2622}h1{font-size:20px}.l{display:grid;grid-template-columns:1fr 1fr;gap:24px}
    figure{margin:0}figcaption{font-weight:600;margin:10px 0 6px}img{width:100%;border:1px solid #ddd6cc;border-radius:8px}</style>
    <h1>Marketing › Créer un post · Trooper pour tous les magasins, chacun dans sa langue</h1>
    <div class="l"><figure><figcaption>Avant · l’éditeur du siège</figcaption><img src="${i('1-avant.png')}"></figure><figure><figcaption>Après · Trooper (la structure du franchisé)</figcaption><img src="${i('2-apres-trooper.png')}"></figure></div>
    <div class="l"><figure></figure><figure><figcaption>Après · Ses propositions (un post par magasin)</figcaption><img src="${i('3-apres-propositions.png')}"></figure></div>`)
  await p.waitForTimeout(400)
  await p.screenshot({ path: path.join(ICI, 'planche.png'), fullPage: true })
  await b.close()
}

;(MODE === 'planche' ? planche() : MODE === 'code' ? code() : MODE === 'planche-code' ? plancheCode() : capturer()).catch((e) => { console.error(e); process.exit(1) })
