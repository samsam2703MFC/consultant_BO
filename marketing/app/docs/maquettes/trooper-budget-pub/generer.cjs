const versQuand = require('./etape-quand.cjs')
;(async () => {
  const { b, p } = await versQuand()
  await p.screenshot({ path: require('path').join(__dirname, '1-avant.png'), fullPage: true })
  await p.evaluate(() => {
    const prim = getComputedStyle(document.querySelector('.btn--primary')).backgroundColor
    const st = document.createElement('style')
    st.textContent = `
      .bp__grille{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-top:10px}
      .bp__opt{color:#1C1A17;font:inherit;border:1px solid #e4ddd3;border-radius:10px;padding:12px 14px;background:#fff;display:flex;flex-direction:column;gap:3px;text-align:left}
      .bp__opt.is-on{border:2px solid ${prim};padding:11px 13px}
      .bp__tete{display:flex;justify-content:space-between;align-items:baseline;gap:8px}
      .bp__titre{font-weight:600;font-size:14px}
      .bp__num{color:#9a9085;font-size:12px}
      .bp__montant{font-size:24px;font-weight:600;margin:2px 0 4px}
      .bp__ligne{font-size:13px;color:#4a443d}
      .bp__estim{font-size:13px;margin-top:6px;font-weight:600}
      .bp__estim span{display:block;font-weight:400;color:#9a9085;font-size:12px}
      .bp__pied{display:flex;justify-content:space-between;gap:12px;margin-top:10px;font-size:12px;color:#7a7168}
      .bp__pied b{color:#1C1A17;font-weight:600}
      .bp__maquette{margin-top:6px;font-size:11px;color:#b0a79c;font-style:italic}`
    document.head.appendChild(st)
    const dit = document.querySelector('.ftr__dit')
    dit.innerHTML = '<span class="ftr__nom">Trooper · community manager</span>Je propose le <b>dim. 6 déc.</b> à <b>09:00</b>, et trois budgets pub. Je prendrais le <b>2</b> : vos posts touchent environ 860 personnes ; trois jours de pub autour de la boutique, avant les commandes de Noël, en touchent bien plus.'
    const blocs = [...document.querySelectorAll('.fpub__gauche > section')]
    const rep = blocs.find((s) => s.textContent.startsWith('Répétition'))
    const opt = (n, titre, montant, l1, l2, est, src, on) => `
      <button type="button" class="bp__opt${on ? ' is-on' : ''}">
        <span class="bp__tete"><span class="bp__titre">${titre}</span><span class="bp__num">${n}</span></span>
        <span class="bp__montant">${montant}</span>
        <span class="bp__ligne">${l1}</span><span class="bp__ligne">${l2}</span>
        <span class="bp__estim">${est}<span>${src}</span></span>
      </button>`
    const s = document.createElement('section')
    s.className = 'card fpub__bloc'
    s.innerHTML = `<span class="fpub__etiquette">Budget pub</span>
      <div class="bp__grille">
        ${opt(1, 'Sans pub', '0 €', 'Vos abonnés', 'Facebook', 'environ 860 personnes', 'vos 8 derniers posts Facebook', false)}
        ${opt(2, 'Coup de pouce', '15 €', '3 jours · 8 km autour de la boutique', 'Facebook et Instagram', '2.500 à 4.000 personnes', 'estimation de Meta', true)}
        ${opt(3, 'Temps fort', '40 €', '7 jours · 15 km autour de la boutique', 'Facebook et Instagram', '6.000 à 10.000 personnes', 'estimation de Meta', false)}
      </div>
      <div class="bp__pied"><span>Décembre : <b>15 €</b> engagés sur les <b>60 €</b> de pub de la boutique</span><span>Suivi dans « Suivi de ma boutique »</span></div>
      <div class="bp__maquette">Maquette : montants, plafond et estimations d’exemple.</div>`
    rep.after(s)
    const tb = document.querySelector('.ftr__recap tbody')
    const ou = [...tb.rows].find((r) => r.cells[0].textContent === 'Où')
    const tr = document.createElement('tr'); tr.innerHTML = '<td>Budget pub</td><td>15 € · 3 jours · 8 km · Facebook et Instagram</td>'
    ou.after(tr)
    const val = [...tb.rows].find((r) => r.cells[0].textContent === 'Validation')
    val.cells[1].textContent = 'publication directe ; la pub démarre avec le post, sur le compte publicitaire du réseau'
    const btn = [...document.querySelectorAll('.btn--primary')].find((x) => x.textContent === 'Programmer')
    btn.textContent = 'Programmer · pub 15 €'
    const q = document.querySelector('.ftr__fb-quand'); if (q) q.textContent = 'Sponsorisé · dim. 6 déc. · 09:00'
  })
  await p.waitForTimeout(500)
  await p.screenshot({ path: require('path').join(__dirname, '2-apres.png'), fullPage: true })
  await b.close()
})()
