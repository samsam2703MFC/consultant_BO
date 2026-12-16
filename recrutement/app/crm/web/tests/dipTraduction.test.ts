import { test } from 'node:test'
import assert from 'node:assert/strict'
import { avecMentionTraduction, dipOfficiel, estTraduction, memeVersion, nomTraduit, MENTION_TRADUCTION_NL, PIED_TRADUCTION_NL, traductionDe } from '../src/dipTraduction.ts'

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
  // Ancien DIP NL (avant le 12/12/2026) : principal NL, annexe enregistrée en 'fr', aucune marque → ensemble
  assert.equal(memeVersion({ lang: 'nl' }, { lang: 'fr' }), true)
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

const PIED = '<p class="doc-traduction-pied">Vertaling — alleen de Franse versie van het PID is officieel.</p>'

test('avecMentionTraduction : DIP — encadré après le premier h1, une fois, pied à la fin', () => {
  const r = avecMentionTraduction('dip', '<h1>PID</h1><p>a</p>')
  assert.ok(r.startsWith('<h1>PID</h1>'))
  assert.equal(r.split(MENTION_TRADUCTION_NL).length, 2)
  assert.ok(r.indexOf(MENTION_TRADUCTION_NL) > r.indexOf('</h1>'))
  assert.ok(r.endsWith(PIED))
  assert.equal(PIED_TRADUCTION_NL, 'Vertaling — alleen de Franse versie van het PID is officieel.')
})

test('avecMentionTraduction : page de garde — encadré juste avant dip-couv-conf', () => {
  const r = avecMentionTraduction('dip-page-garde', '<div><p class="dip-couv-conf">X</p></div>')
  const i = r.indexOf(MENTION_TRADUCTION_NL)
  assert.ok(i > 0)
  assert.ok(r.slice(i).includes('<p class="dip-couv-conf">X</p>'))
  assert.ok(/<p class="dip-couv-conf"[^>]*>[^<]*Dit document[^<]*<\/p>\s*<p class="dip-couv-conf">X/.test(r))
  assert.ok(r.endsWith(PIED))
})

test('avecMentionTraduction : DIP sans titre — encadré en tête', () => {
  const r = avecMentionTraduction('dip', '<p>sans titre</p>')
  assert.ok(r.indexOf(MENTION_TRADUCTION_NL) < r.indexOf('sans titre'))
})

test('avecMentionTraduction : annexe — pas d\'encadré, le pied seul', () => {
  const r = avecMentionTraduction('dip-annexe-3', '<p>a</p>')
  assert.equal(r, '<p>a</p>' + PIED)
})

test('contenuTraduit : version adaptée + traduction, les deux mentions', () => {
  const rev = '<h1>PID</h1><p>REV</p><p>corps</p>'
  const r = avecMentionTraduction('dip', rev)
  assert.ok(r.includes('<p>REV</p>') && r.includes(MENTION_TRADUCTION_NL))
})

test('nomTraduit : sans doublon', () => {
  assert.equal(nomTraduit('PID — Jan'), 'PID — Jan (vertaling)')
  assert.equal(nomTraduit('PID — Jan (vertaling)'), 'PID — Jan (vertaling)')
})
