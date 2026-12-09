// Maquette « Trooper : l'audit Google de la boutique » (05/12/2026). Site en ligne, Halle, lecture seule : aucun post
// n'est programmé (POST /franchise/posts bloqué), l'agent ne reçoit aucun message.
// Avant : l'onglet « Trooper » tel qu'il est. Après : le bouton « Audit Google » et l'audit, posés sur la même page.
// Avis : chiffres réels de Halle (GET /franchise/google, 05/12/2026). Fiche et classement : EXEMPLES (le relevé Google
// du cockpit n'est pas lisible d'ici) ; les recherches sont les vraies recherches suivies pour Halle, en néerlandais.
const { chromium } = require('playwright')
const fs = require('fs'); const path = require('path')
const ici = (f) => path.join(__dirname, f)
async function ouvrir(b) {
  const p = await b.newPage({ viewport: { width: 1440, height: 1100 }, locale: 'fr-BE', timezoneId: 'Europe/Brussels', deviceScaleFactor: 2 })
  await p.route('**/franchise/posts**', (r) => (r.request().method() === 'GET' ? r.continue() : r.abort()))
  await p.route('**/franchise/assistant/**', (r) => (r.request().method() === 'GET' ? r.continue() : r.abort()))
  await p.goto('http://185.180.206.46/marketing/franchise/', { waitUntil: 'networkidle', timeout: 60000 })
  await p.getByText('Créer un post', { exact: true }).first().click()
  await p.waitForFunction(() => /combien de posts/i.test(document.body.innerText), null, { timeout: 120000 })
  await p.waitForLoadState('networkidle').catch(() => {}); await p.waitForTimeout(2500)
  return p
}
;(async () => {
  const b = await chromium.launch({ args: ['--lang=fr-BE'] })
  const a = await ouvrir(b)
  await a.screenshot({ path: ici('1-avant.png') })
  const p = await ouvrir(b)
  const g = await p.evaluate(async () => (await fetch('/marketing/social/api/v1/social/franchise/google?shop=4&nonTraites=1', { credentials: 'include' })).json())
  const etat = await p.evaluate(async () => (await fetch('/marketing/social/api/v1/social/franchise/etat?shop=4', { credentials: 'include' })).json())
  const m = (g.reputation?.magasins || []).find((x) => x.id === '4') || {}
  // Comme « Avis Google » : les rouges vont au réseau quand la règle le dit (par défaut) ; la boutique répond aux autres.
  const rougesReseau = (etat.rules?.rouges ?? 'reseau') === 'reseau'
  const rouges = g.totaux?.rougeOuverts || 0, oranges = g.totaux?.orangeOuverts || 0
  const avis = { note: m.note, n: m.avis, cible: g.reputation?.cible, aRepondre: oranges + (rougesReseau ? 0 : rouges), reseau: rougesReseau ? rouges : 0 }
  console.log('avis', JSON.stringify(avis), 'règle rouges', etat.rules?.rouges)
  await p.evaluate((avis) => {
    const v = (x) => String(x).replace('.', ',')
    // Le panneau : le bouton sous le champ, la phrase de Trooper dans la bulle.
    const dire = document.querySelector('.fcm__dire')
    const bt = document.createElement('button'); bt.type = 'button'; bt.className = 'btn btn--sm is-on'; bt.textContent = 'Audit Google'
    const ligne = document.createElement('div'); ligne.style.cssText = 'display:flex;gap:8px;margin-top:8px'; ligne.appendChild(bt)
    dire.after(ligne)
    document.querySelector('.fcm__bulle').textContent = 'J’ai relu ta fiche Google. Deux choses à corriger, et les cougnous à pousser avant Noël : à « koekebrood Halle », tu n’es que 9e.'
    // La colonne principale : l'audit à la place des questions.
    const gauche = document.querySelector('.fpub__gauche')
    const L = (constat, detail, etat, action) => `<div style="display:grid;grid-template-columns:1fr auto;gap:12px;align-items:center;padding:9px 0;border-top:1px solid var(--line)">
      <span><span style="color:${etat === 'ko' ? '#A3262A' : etat === 'ok' ? '#2E7D4F' : 'var(--ink)'};font-weight:600">${constat}</span>${detail ? `<span class="muted" style="display:block;font-size:13px;margin-top:2px">${detail}</span>` : ''}</span>
      <span>${action || ''}</span></div>`
    const btn = (t) => `<button type="button" class="btn btn--sm">${t}</button>`
    const reseau = '<span class="muted" style="font-size:13px" title="Le site atelierby.be est tenu par le réseau : il corrige, vous n’avez rien à faire.">le réseau corrige</span>'
    const bloc = (titre, phrase, lignes) => `<section class="card fpub__bloc"><span class="fpub__etiquette">${titre}</span>
      <span style="font-size:14px;margin:2px 0 6px">${phrase}</span>${lignes}</section>`
    gauche.innerHTML = `
      <section class="card fpub__bloc" style="display:flex;justify-content:space-between;align-items:baseline">
        <span><span class="fpub__etiquette">Audit Google · Halle</span><span class="muted" style="display:block;font-size:13px">Relu chez Google le 01/12 · avis relus le 05/12</span></span>
        <button type="button" class="btn btn--sm btn--ghost">Revenir aux posts</button></section>
      ${bloc('Fiche', 'Ta fiche dit l’essentiel, mais deux choses font perdre des clients avant les fêtes.',
        L('Horaires des fêtes absents', 'Google ne sait pas si tu ouvres le 24 et le 31.', 'ko', btn('Corriger sur Google'))
        + L('Peu de photos', '6 photos sur la fiche : 10 au moins.', 'ko', btn('Corriger sur Google'))
        + L('Horaires absents du site', 'atelierby.be ne publie pas les horaires de Halle.', '', reseau))}
      ${bloc('Classement', 'Tu tiens bien « bakkerij Halle ». Les cougnous et les broodjes, pas encore.',
        L('« bakkerij Halle » : 3<sup>e</sup>', '', 'ok', '')
        + L('« koekebrood Halle » : 9<sup>e</sup>', 'était 12<sup>e</sup> au relevé d’avant<br><i>Pour Google : « Notre koekebrood est là jusqu’au 31/01, au beurre et au sucre perlé. 4 achetés, le 5e offert… »</i>', 'ko', btn('Créer ce post') + ' ' + btn('Copier pour Google'))
        + L('« broodjes Halle » : 11<sup>e</sup>', '<i>Pour Google : « Broodjes belegd elke ochtend vers, Pistolet à l’Ancienne… »</i>', 'ko', btn('Créer ce post') + ' ' + btn('Copier pour Google'))
        + L('« broodjeszaak Halle » : pas dans les 20 premiers', '<i>Pour Google : « Uw broodjeszaak in Halle : … »</i>', 'ko', btn('Créer ce post') + ' ' + btn('Copier pour Google'))
        + L('« driekoningentaart Halle » : 4<sup>e</sup>', '', 'ok', ''))}
      ${bloc('Avis', avis.note < avis.cible ? 'Ta note est un peu sous la cible du réseau. Un avis négatif attend : le réseau s’en occupe. Pour remonter, demande des avis à tes habitués.' : 'Ta note tient la cible du réseau.',
        L(`${v(avis.note)} ★ sur ${avis.n} avis`, `cible du réseau : ${v(avis.cible)}`, avis.note < avis.cible ? 'ko' : 'ok', '')
        + (avis.aRepondre ? L(`${avis.aRepondre} avis à ta réponse`, '', 'ko', btn('Répondre')) : '')
        + (avis.reseau ? L(`${avis.reseau} avis négatif${avis.reseau > 1 ? 's' : ''}`, 'Les avis négatifs, c’est le réseau qui y répond.', '', '<span class="muted" style="font-size:13px">le réseau y répond</span>') : ''))}`
  }, avis)
  await p.waitForTimeout(500)
  await p.screenshot({ path: ici('2-apres.png') })
  const pl = await b.newPage({ viewport: { width: 2960, height: 1200 }, deviceScaleFactor: 1 })
  const img = (f) => 'data:image/png;base64,' + fs.readFileSync(ici(f)).toString('base64')
  await pl.setContent(`<body style="margin:0;background:#F5EFE4;font:600 26px system-ui;color:#1C1A17;display:flex;gap:40px;padding:30px">
    <div><div style="margin-bottom:14px">Avant · en ligne, 05/12/2026</div><img src="${img('1-avant.png')}" style="width:1440px;border:1px solid #e6e0d8"></div>
    <div><div style="margin-bottom:14px">Après · maquette (fiche et classement : exemples ; avis : réels)</div><img src="${img('2-apres.png')}" style="width:1440px;border:1px solid #e6e0d8"></div></body>`)
  await pl.screenshot({ path: ici('planche.png'), fullPage: true })
  await b.close()
})()
