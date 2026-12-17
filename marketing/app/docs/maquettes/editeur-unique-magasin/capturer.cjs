// Maquette « un éditeur, siège et magasin » (17/12/2026, Sam : « il faut que les deux soient les mêmes, sauf que celui du
// dashboard franchisé soit bloqué sur un magasin (id shop + langue) » ; choix : l'éditeur du siège devient l'éditeur
// unique, le franchisé garde les règles du réseau). Rien n'est codé.
//
// L'APRÈS part de l'écran CODÉ du siège (Marketing › Créer un post › Trooper), servi en local comme pour
// ../editeur-unique/capturer-code.cjs (banc ../trooper-siege-tous-magasins/banc/router.php, Troop simulé, base *_test) ;
// la version du magasin y est posée dans la page : plus de choix des magasins (Halle et sa langue, fixés), les règles du
// réseau dites, « Post · Dark post ». Les nombres du quota sont des exemples.
//
//   node capturer.cjs → apres-1-siege-questions.png, apres-2-magasin-questions.png, apres-3-siege-cartes.png,
//                       apres-4-magasin-cartes.png
// Le magasin publie sur sa Page Facebook seule : ni Instagram ni Pages de la marque (Sam, 17/12/2026).
const { chromium } = require('playwright')
const path = require('path')
const ICI = __dirname
const PAGE = 'http://127.0.0.1:5173/?ecran=social-post'

async function main() {
  const b = await chromium.launch()
  const p = await b.newPage({ viewport: { width: 1440, height: 3200 }, deviceScaleFactor: 2, locale: 'fr-BE' })
  p.on('pageerror', (e) => console.log('pageerror', e.message))
  await p.route('**/marketing/social/api/v1/social/**', async (r) => {
    const u = new URL(r.request().url())
    const res = await fetch('http://127.0.0.1:8090' + u.pathname.replace('/marketing/social', '') + u.search,
      { method: r.request().method(), body: r.request().postData() || undefined, headers: { 'content-type': 'application/json' } })
    r.fulfill({ status: res.status, contentType: 'application/json', body: await res.text() })
  })
  const pret = async () => {
    await p.waitForFunction(() => document.querySelectorAll('.tsg__visuel img').length >= 3 && !document.querySelector('.tsg__visuel.is-calcul, .tsg__visuel.is-attente'), null, { timeout: 60000 })
    await p.waitForTimeout(400)
  }
  const corps = () => p.locator('.fpub__corps.tsg')

  await p.goto(PAGE, { waitUntil: 'networkidle' })
  await p.waitForSelector('.fcm__cm')
  await p.getByRole('button', { name: 'Tous', exact: true }).click()
  await p.locator('.fpub__bloc').filter({ hasText: 'Combien de posts' }).getByRole('button', { name: '3', exact: true }).click()
  for (let k = 0; k < 9 && (await p.locator('.fcm__cal-d.is-on').count()) < 3; k++) {
    await p.locator('.fcm__cal-d:not(.is-off):not(.is-on):not(.is-hors)').first().click()
  }
  await corps().screenshot({ path: path.join(ICI, 'apres-1-siege-questions.png') })

  // Le magasin : les mêmes questions, sans le choix des magasins.
  const magasinQuestions = () => p.evaluate(() => {
    const bloc = [...document.querySelectorAll('.fpub__bloc')].find((s) => s.textContent.includes('Pour quels magasins'))
    if (bloc) {
      bloc.innerHTML = '<span class="fpub__etiquette">Ton magasin</span><span><b>L’Atelier By Halle</b> · ses posts en néerlandais, la langue de sa Page</span>'
        + '<span class="muted fpub__petit">Fixés par ta session : ni un autre magasin, ni une autre langue.</span>'
    }
    document.querySelectorAll('.fpub__petit').forEach((x) => {
      if (x.textContent.includes('le calendrier du siège')) x.textContent = x.textContent.replace(/le calendrier du siège.*$/, 'le calendrier de ton magasin : 3 posts par semaine au plus, de 7 h à 20 h.')
    })
    // Ni Instagram ni Pages de la marque dans un module du magasin (Sam, 17/12/2026) : la Page Facebook du magasin seule.
    const res = [...document.querySelectorAll('.fpub__bloc')].find((s) => s.textContent.includes('Sur quels réseaux'))
    if (res) res.remove()
    const mag = [...document.querySelectorAll('.fpub__bloc')].find((s) => s.textContent.includes('Ton magasin'))
    if (mag) mag.querySelector('span:nth-child(2)').innerHTML = '<b>L’Atelier By Halle</b> · sa Page Facebook, en néerlandais'
    const cta = [...document.querySelectorAll('button')].find((x) => /^Prépare mes/.test(x.textContent))
    if (cta) cta.textContent = cta.textContent.replace(/ · \d+ magasins?/, '')
    const qui = document.querySelector('.fcm__qui')
    if (qui) qui.textContent = 'Trooper · community manager de L’Atelier By Halle'
    const bulle = document.querySelector('.fcm__bulle')
    if (bulle) bulle.textContent = 'Dis-moi combien de posts et quels jours.'
  })
  await magasinQuestions()
  await p.waitForTimeout(200)
  await corps().screenshot({ path: path.join(ICI, 'apres-2-magasin-questions.png') })

  // Les propositions du siège, la deuxième en sélection (Plusieurs d'une catégorie).
  await p.reload({ waitUntil: 'networkidle' })
  await p.waitForSelector('.fcm__cm')
  await p.getByRole('button', { name: 'Tous', exact: true }).click()
  await p.locator('.fpub__bloc').filter({ hasText: 'Combien de posts' }).getByRole('button', { name: '3', exact: true }).click()
  for (let k = 0; k < 9 && (await p.locator('.fcm__cal-d.is-on').count()) < 3; k++) {
    await p.locator('.fcm__cal-d:not(.is-off):not(.is-on):not(.is-hors)').first().click()
  }
  await p.getByRole('button', { name: /^Prépare mes/ }).click()
  await p.waitForSelector('.tsg__cartes')
  await pret()
  const c2 = p.locator('.tsg__carte').nth(1)
  await c2.getByRole('button', { name: /^Plusieurs/ }).click()
  await c2.locator('.tsg__choix select').selectOption('Viennoiserie')
  for (const nom of ['Brioche', 'Croissant au beurre']) {
    const x = c2.locator('.tsg__puces button', { hasText: nom })
    if (!(await x.getAttribute('class'))?.includes('is-on')) await x.click()
  }
  await c2.getByRole('button', { name: /^Garder ces/ }).click()
  await pret()
  await p.evaluate(() => window.scrollTo(0, 0))
  await corps().screenshot({ path: path.join(ICI, 'apres-3-siege-cartes.png') })

  // Le magasin : la même carte, sans la ligne des magasins ; la phrase dans la langue du magasin ; post ou dark post.
  await p.evaluate(() => {
    document.querySelectorAll('.tsg__magasins').forEach((x) => x.remove())
    const tete = [...document.querySelectorAll('.fpub__etiquette')].find((x) => x.textContent.startsWith('Tes '))
    if (tete) tete.textContent = 'Tes 3 posts · à relire'
    const autre = [...document.querySelectorAll('button')].find((x) => x.textContent.startsWith('Changer les magasins'))
    if (autre) autre.textContent = 'Changer le nombre ou les jours'
    document.querySelectorAll('.tsg__ph textarea').forEach((t) => { if (t.value === 'Notre sélection') t.value = 'Onze selectie' })
    document.querySelectorAll('.tsg__ph .n').forEach((n) => {
      n.innerHTML = '<span>Une phrase du réseau ; changée, le post passe « À valider »</span><span>13 / 45</span>'
      const s = n.nextElementSibling
      if (s && s.textContent.includes('en néerlandais')) s.remove()
    })
    document.querySelectorAll('.tsg__carte').forEach((c) => {
      const prod = [...c.querySelectorAll('.tsg__ph')].pop()
      const r = document.createElement('div')
      r.className = 'tsg__ph'
      r.innerHTML = '<div class="h"><small>La publication</small><span class="tsg__seg"><button type="button" class="is-on">Post</button><button type="button">Dark post</button></span></div>'
      prod.after(r)
      const lib = c.querySelector('.tsg__libelle')
      if (lib) lib.textContent = 'Texte · NL'
    })
    document.querySelectorAll('.fpub__petit').forEach((x) => {
      if (x.textContent.startsWith('Halle :')) x.remove()
      x.childNodes.forEach((t) => { if (t.nodeType === 3 && t.nodeValue.includes('Facebook + Instagram')) t.nodeValue = t.nodeValue.replace('Facebook + Instagram', 'Facebook') })
      if (x.textContent.startsWith('Chaque post suit')) x.textContent = 'Ta semaine : 3 places sur 3 ; une phrase changée passe « À valider ».'
    })
    const go = [...document.querySelectorAll('button')].find((x) => /^Programmer les/.test(x.textContent))
    if (go) go.textContent = 'Programmer les 3 posts · 3 publications'
    const qui = document.querySelector('.fcm__qui')
    if (qui) qui.textContent = 'Trooper · community manager de L’Atelier By Halle'
    const bulle = document.querySelector('.fcm__bulle')
    if (bulle) bulle.textContent = 'Voilà : un post par jour, en néerlandais et à tes prix.'
  })
  await p.waitForTimeout(200)
  await corps().screenshot({ path: path.join(ICI, 'apres-4-magasin-cartes.png') })
  await b.close()
}
main().catch((e) => { console.error(e); process.exit(1) })
