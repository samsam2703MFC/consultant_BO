const { chromium } = require('playwright')
module.exports = async function versQuand() {
  const b = await chromium.launch({ args: ['--lang=fr-BE'], env: { ...process.env, LANG: 'fr_BE.UTF-8', LANGUAGE: 'fr_BE:fr', LC_ALL: 'fr_BE.UTF-8' } })
  const p = await b.newPage({ viewport: { width: 1440, height: 1000 }, locale: 'fr-BE', timezoneId: 'Europe/Brussels', deviceScaleFactor: 2 })
  await p.route('**/franchise/posts**', (r) => (r.request().method() === 'GET' ? r.continue() : r.abort()))  // jamais de programmation
  await p.goto('http://185.180.206.46/marketing/franchise/', { waitUntil: 'networkidle', timeout: 60000 })
  await p.getByText('Créer un post', { exact: true }).first().click()
  await p.waitForFunction(() => !document.body.innerText.includes('Lecture…'), null, { timeout: 180000 })
  await p.getByRole('button', { name: 'Un produit', exact: true }).click()
  await p.locator('input[type=search]').first().fill('Bûche Chocolat')
  await p.waitForTimeout(1200)
  await p.locator('button', { hasText: 'Bûche Chocolat - 4/6 personnes' }).first().click()
  await p.waitForLoadState('networkidle'); await p.waitForTimeout(2500)
  for (const n of ['Les infos', 'Quand']) {
    const c = p.locator('button', { hasText: n }).last()
    await c.click(); await p.waitForTimeout(2500)
  }
  await p.waitForLoadState('networkidle'); await p.waitForTimeout(2000)
  return { b, p }
}
if (require.main === module) (async () => {
  const { b, p } = await module.exports()
  await p.screenshot({ path: require('path').join(__dirname, '1-avant.png'), fullPage: true })
  await b.close()
})()
