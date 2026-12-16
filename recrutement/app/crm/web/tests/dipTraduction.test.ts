import { test } from 'node:test'
import assert from 'node:assert/strict'
import { dipOfficiel, estTraduction, memeVersion, traductionDe } from '../src/dipTraduction.ts'

const dip = { code: 'dip' }
const dossier = (id: number, traduction: boolean, createdAt: string, code = 'dip') => ({ id, principal: { traduction, createdAt }, tpl: { code } })

test('estTraduction : seule la marque vraie compte', () => {
  assert.equal(estTraduction({ traduction: true }), true)
  assert.equal(estTraduction({ traduction: false }), false)
  assert.equal(estTraduction({}), false)
})

test('memeVersion : même marque et même langue', () => {
  assert.equal(memeVersion({ lang: 'nl', traduction: true }, { lang: 'nl', traduction: true }), true)
  assert.equal(memeVersion({ lang: 'fr' }, { lang: 'nl', traduction: true }), false)
  assert.equal(memeVersion({ lang: 'nl' }, { lang: 'nl', traduction: true }), false)
  assert.equal(memeVersion({ lang: '' }, { lang: 'fr' }), true)
  assert.equal(memeVersion({}, { lang: 'fr', traduction: false }), true)
})

test('dipOfficiel : le premier DIP non traduit', () => {
  const traduit = dossier(3, true, '2026-12-16 10:05:00')
  const frRecent = dossier(2, false, '2026-12-16 10:00:00')
  const frAncien = dossier(1, false, '2026-12-10 10:00:00')
  assert.equal(dipOfficiel([traduit, frRecent, frAncien]), frRecent)
  assert.equal(dipOfficiel([traduit]), null)
  assert.equal(dipOfficiel([dossier(4, false, '2026-12-16 11:00:00', 'contrat'), frAncien]), frAncien)
})

test('traductionDe : la plus récente créée après le FR', () => {
  const frRecent = dossier(2, false, '2026-12-16 10:00:00')
  const traduitRecent = dossier(3, true, '2026-12-16 10:05:00')
  assert.equal(traductionDe([traduitRecent, frRecent], frRecent), traduitRecent)
  const traduitAncien = dossier(1, true, '2026-12-10 10:00:00')
  assert.equal(traductionDe([frRecent, traduitAncien], frRecent), null)
})
