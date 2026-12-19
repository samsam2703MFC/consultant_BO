// L'APRÈS : les cartes de l'écran réordonnées en lignes (voir capturer.cjs). Les visuels et les textes viennent du vrai
// moteur : POST /siege/assistant/apercu, une fois pour un magasin français (Corbais), une fois pour un magasin
// néerlandais (Halle).
const FR = { id: '2', noms: 'Corbais, Sombreffe' }
const NL = { id: '4', noms: 'Halle' }
const apercu = async (prop, voir) => {
  const r = await fetch('http://127.0.0.1:8090/api/v1/social/siege/assistant/apercu', { method: 'POST', headers: { 'content-type': 'application/json' },
    body: JSON.stringify({ proposition: prop, magasins: prop.magasins.map((m) => m.id), voir }) })
  return r.json()
}
module.exports = async (p) => {
  const jours = await p.locator('.tsg__carte').evaluateAll((cs) => cs.map((c, i) => i))
  const donnees = []
  for (const jour of Object.keys(global.PROPS).sort()) {
    const prop = global.PROPS[jour]
    const [fr, nl] = [await apercu(prop, FR.id), await apercu(prop, NL.id)]
    const page = (r, id) => (r.pages || []).find((x) => x.id === id) || {}
    donnees.push({ fr: { image: fr.image, texte: page(fr, FR.id).texte, t: fr.textes || {} }, nl: { image: nl.image, texte: page(nl, NL.id).texte, t: nl.textes || {} } })
  }
  if (donnees.length !== jours.length) throw new Error(`cartes ${jours.length}, aperçus ${donnees.length}`)
  await p.evaluate(({ donnees, FR, NL }) => {
    const css = document.createElement('style')
    css.textContent = `
      .fcm__cartes.tsg__cartes { display: flex; flex-direction: column; gap: 14px; }
      .fcm__cartes.tsg__cartes > .tsg__carte { align-self: stretch; width: auto; }
      .mq-vide { font-size: 11px; color: var(--muted); margin: 6px 0 0; }
      .mq-langue { display: grid; grid-template-columns: 170px minmax(0, 1fr); gap: 16px; align-items: start; padding: 12px 0; border-top: 1px solid var(--line); }
      .mq-langue:first-of-type { border-top: 0; padding-top: 4px; }
      .mq-langue .tsg__visuel { margin: 0; }
      .mq-qui { font-size: 12px; color: var(--muted); margin: 0 0 4px; }
      .mq-qui b { color: var(--ink); font-weight: 600; margin-right: 4px; }
      .mq-langue .fcm__texte { margin: 0 0 10px; font-size: 12.5px; line-height: 1.45; white-space: pre-line; }
      .mq-champs { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 10px; }
      .mq-champs label { display: flex; flex-direction: column; gap: 2px; font-size: 11px; color: var(--muted); }
      .mq-champs input { font: inherit; font-size: 12px; border: 1px solid var(--line); border-radius: 6px; padding: 5px 7px; width: 100%; box-sizing: border-box; color: var(--ink); background: #fff; }
      .mq-champs input::placeholder { color: var(--muted); opacity: .85; }
      .mq-reglages { display: grid; grid-template-columns: 1fr 1fr; gap: 4px 22px; padding-top: 12px; border-top: 1px solid var(--line); }
      .mq-reglages > * { margin: 0 !important; min-width: 0; }
      .mq-reglages .mq-large { grid-column: 1 / -1; }
      .mq-pied { display: flex; align-items: center; gap: 14px; margin-top: 12px; padding-top: 10px; border-top: 1px solid var(--line); font-size: 12px; }
      .mq-pied .tsg__lien { margin-right: auto; }
    `
    document.head.appendChild(css)
    const esc = (t) => String(t || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;')
    document.querySelectorAll('.tsg__carte').forEach((c, i) => {
      const d = donnees[i]
      const enfants = [...c.children]
      const pick = (f) => enfants.filter(f)
      const tete = c.querySelector('.fcm__carte-tete')
      const reglages = pick((x) => x.matches('.tsg__rang') || (x.matches('.tsg__ph') && !x.matches('.tsg__textes')))
      const actions = c.querySelector('.fcm__actions')
      c.classList.add('mq-ligne')
      c.innerHTML = ''
      c.appendChild(tete)
      const langue = (x, L, M) => {
        const div = document.createElement('div')
        div.className = 'mq-langue'
        const champ = (k, nom, vide) => `<label>${nom}<input ${vide ? 'placeholder' : 'value'}="${esc(x.t[k])}"></label>`
        div.innerHTML = `<div class="tsg__visuel"><img src="${x.image}" alt=""></div>
          <div>
            <p class="mq-qui"><b>${L}</b>${M.noms}</p>
            <p class="fcm__texte">${esc(x.texte)}</p>
            <div class="mq-champs">${champ('accroche', 'Accroche')}${champ('titre', 'Titre')}${champ('bandeau', 'Bandeau', true)}${champ('pied', 'Pied', true)}</div>
            <p class="mq-vide">Bandeau et pied vides : les heures et l’adresse de chaque magasin.</p>
          </div>`
        return div
      }
      c.appendChild(langue(d.fr, 'FR', FR))
      c.appendChild(langue(d.nl, 'NL', NL))
      const r = document.createElement('div')
      r.className = 'mq-reglages'
      reglages.forEach((x) => { if (x.matches('.tsg__mises') || x.matches('.tsg__ph')) x.classList.add('mq-large'); r.appendChild(x) })
      c.appendChild(r)
      const pied = document.createElement('div')
      pied.className = 'mq-pied'
      pied.innerHTML = `<button type="button" class="tsg__lien">Instagram · son propre post (Halle, Corbais) ▸</button>`
      if (actions) { actions.style.margin = '0'; pied.appendChild(actions) }
      c.appendChild(pied)
    })
  }, { donnees, FR, NL })
  await p.waitForTimeout(600)
}
