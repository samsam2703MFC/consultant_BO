/**
 * Archivage des dossiers immobiles (client, 02/01/2027 : « retire les candidats qui n'ont pas bougé depuis
 * 3 mois, mets-les en archivé »).
 *
 * Ce qui est tenu ici : `estFerme` (la SEULE lecture autorisée — un écran qui teste `!c.closed` seul recompte
 * les archivés) et `bouge`, la mesure sur laquelle la passe serveur décide. La passe elle-même
 * (`crm_archivage_immobiles`, api/index.php) applique le même seuil en SQL :
 * GREATEST(stage_changed_at, last_activity_at, created_at) < NOW() − 90 jours.
 */
import test from 'node:test'
import assert from 'node:assert/strict'
import { bouge, estFerme, type Candidate } from '../src/data.ts'

/** Une date de la base, il y a n jours : « 2026-10-08 14:03:00 », le format que lit `bouge`. */
const jours = (n: number) => new Date(Date.now() - n * 86400000).toISOString().slice(0, 19).replace('T', ' ')
const cand = (x: Partial<Candidate>): Candidate => ({ name: 'X', stageIdx: 0, ...x } as Candidate)

test('estFerme : archivé compte comme arrêté, ouvert reste ouvert', () => {
  assert.equal(estFerme(cand({})), false)
  assert.equal(estFerme(cand({ closed: true })), true)
  assert.equal(estFerme(cand({ autoArchived: true })), true)
  assert.equal(estFerme(cand({ closed: true, autoArchived: true })), true)
  // Un archivé réactivé (le serveur remet auto_archived à 0) revient dans les listes de travail.
  assert.equal(estFerme(cand({ autoArchived: false })), false)
})

test('bouge : la PLUS RÉCENTE des trois dates décide du seuil de 3 mois', () => {
  const SEUIL = 90
  const immobile = (c: Candidate) => { const t = bouge(c); return !!t && (Date.now() - t) / 86400000 >= SEUIL }
  // Une étape validée il y a 100 jours, mais un geste hier : le dossier a bougé.
  assert.equal(immobile(cand({ stageChangedAt: jours(100), lastActivityAt: jours(1), createdAt: jours(200) })), false)
  // Encodé il y a 200 jours, jamais rien depuis : immobile.
  assert.equal(immobile(cand({ createdAt: jours(200) })), true)
  // Juste sous le seuil : épargné.
  assert.equal(immobile(cand({ createdAt: jours(89) })), false)
  // Juste au seuil : archivé.
  assert.equal(immobile(cand({ createdAt: jours(91) })), true)
})
