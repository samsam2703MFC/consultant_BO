// Cinq compositions rendues comme la régie les rend (voir LISEZMOI.md). Banc local requis.
const { chromium } = require('playwright')
const fs = require('fs')
const COMPOS = ['c:devoile.recule.tampon.neige.8', 'c:machine.flotte.retourne.etoiles.6', 'c:monte.tourne.bat.confettis.10', 'c:fondu.glisse.pop.coeurs.8', 'c:fixe.approche.fixe.reflet.6']
;(async () => {
  const b = await chromium.launch(); const p = await b.newPage({ viewport: { width: 1440, height: 2400 } })
  let prop = null
  await p.route('**/marketing/social/api/v1/social/**', async (r) => {
    const u = new URL(r.request().url())
    if (u.pathname.endsWith('/apercu') && r.request().postData()) prop = prop || JSON.parse(r.request().postData())
    const res = await fetch('http://127.0.0.1:8090' + u.pathname.replace('/marketing/social', '') + u.search, { method: r.request().method(), body: r.request().postData() || undefined, headers: { 'content-type': 'application/json' } })
    r.fulfill({ status: res.status, contentType: res.headers.get('content-type') || 'application/json', body: Buffer.from(await res.arrayBuffer()) })
  })
  await p.goto('http://127.0.0.1:5173/?ecran=social-post', { waitUntil: 'networkidle' })
  await p.waitForSelector('.fcm__cm')
  await p.getByRole('button', { name: 'Tous', exact: true }).click()
  await p.locator('.fpub__bloc').filter({ hasText: 'Combien de posts' }).getByRole('button', { name: '1', exact: true }).click()
  await p.locator('.fcm__cal-d:not(.is-off):not(.is-on):not(.is-hors)').first().click()
  await p.getByRole('button', { name: /^Prépare/ }).click()
  await p.waitForFunction(() => document.querySelectorAll('.tsg__langue img').length >= 2, null, { timeout: 90000 })
  const v = await b.newPage({ viewport: { width: 1080, height: 1350 } })
  const lignes = []
  for (const c of COMPOS) {
    const body = { ...prop, proposition: { ...prop.proposition, anime: c } }
    const r = await (await fetch('http://127.0.0.1:8090/api/v1/social/siege/assistant/apercu', { method: 'POST', headers: { 'content-type': 'application/json' }, body: JSON.stringify(body) })).json()
    const l = (r.langues || [])[0]
    if (!l?.anime) { console.log(c, 'PAS D’ANIMATION', r.error || JSON.stringify(r.proposition?.anime)); continue }
    // le SVG animé : l.anime.svg
    await v.setContent(`<html><body style="margin:0">${l.anime.svg.replace(/^<\?xml[^>]*>/, '')}</body></html>`)
    await v.waitForTimeout(300)
    const imgs = []
    for (const t of [0.5, 1.2, 2.0, 3.5, l.anime.duree * 0.8]) {
      await v.evaluate((t) => { for (const a of document.getAnimations()) { a.pause(); a.currentTime = t * 1000 } }, t)
      imgs.push((await v.screenshot({ type: 'jpeg', quality: 70 })).toString('base64'))
    }
    console.log(c, 'durée', l.anime.duree, 'animations', await v.evaluate(() => document.getAnimations().length))
    lignes.push({ c, imgs })
  }
  const h = `<html><body style="margin:0;background:#eee;font:14px sans-serif">${lignes.map((x) => `<div style="display:flex;gap:6px;align-items:center;padding:4px"><div style="width:150px">${x.c}</div>${x.imgs.map((i) => `<img src="data:image/jpeg;base64,${i}" style="width:216px">`).join('')}</div>`).join('')}</body></html>`
  const w = await b.newPage({ viewport: { width: 1300, height: 400 } })
  await w.setContent(h); await w.screenshot({ path: require('path').join(__dirname, 'compositions.png'), fullPage: true })
  await b.close()
})().catch((e) => { console.error(e); process.exit(1) })
