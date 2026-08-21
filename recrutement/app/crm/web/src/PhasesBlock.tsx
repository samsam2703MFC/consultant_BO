/**
 * Phases du parcours — le bloc de réglage (Paramètres → Étapes du parcours).
 *
 * Quatorze étapes alignées se lisent mal. Une phase regroupe des étapes
 * contiguës sous un nom et une couleur, et cette bande coiffe ensuite chaque
 * ligne de candidat.
 *
 * Le point de conception : une phase ne se règle que par son DÉBUT. On ne
 * saisit jamais « de l'étape 6 à l'étape 9 » — la fin est le début de la
 * suivante. Deux intervalles saisis à la main finiraient toujours par se
 * chevaucher ou laisser un trou, surtout ici où l'on ajoute et déplace des
 * étapes en permanence. Avec un seul point de réglage, ces deux défauts sont
 * impossibles à produire.
 */
import { useState } from 'react'
import type { Stage, Phase } from './data'
import { DEFAULT_PHASES, normalizePhases, phaseColor, phaseInk } from './data'
import { saveSettings, type AiSettings } from './api'

const ACCENT = '#8D1D2C'
/** Palette proposée : les teintes maison d'abord, puis de quoi distinguer. */
const PALETTE = ['#8d1d2c', '#e38a3c', '#1a6629', '#2f5d7c', '#6c5cc4', '#8a847c', '#a75f16', '#4b3f7a']

const input: React.CSSProperties = {
  border: '1px solid rgba(35,34,32,.16)', borderRadius: 10, padding: '9px 12px',
  fontSize: '13.5px', fontFamily: 'inherit', color: '#232220', background: '#fff', minWidth: 0,
}
const btn: React.CSSProperties = {
  border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999,
  padding: '7px 14px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit',
}
const primary: React.CSSProperties = { ...btn, background: ACCENT, borderColor: ACCENT, color: '#fff', padding: '9px 18px', fontSize: '13px' }

export function PhasesBlock({ stages, settings, onSaved }: {
  stages: Stage[]
  settings: AiSettings | null
  onSaved: (s: AiSettings) => void
}) {
  const N = stages.length
  const [rows, setRows] = useState<Phase[]>(() => normalizePhases(settings?.phases ?? DEFAULT_PHASES, N))
  const [saving, setSaving] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)

  const patch = (i: number, p: Partial<Phase>) => {
    setMsg(null)
    setRows((l) => l.map((r, ri) => (ri === i ? { ...r, ...p } : r)))
  }
  const enleve = (i: number) => { setMsg(null); setRows((l) => l.filter((_, ri) => ri !== i)) }
  const ajoute = () => {
    setMsg(null)
    // La nouvelle phase démarre au premier rang encore libre : proposer un
    // départ déjà pris la ferait disparaître à l'enregistrement, ce que
    // personne ne comprendrait.
    const pris = new Set(rows.map((r) => r.start))
    let d = 0
    while (d < N && pris.has(d)) d++
    if (d >= N) { setMsg({ ok: false, text: `Une phase par étape au maximum — il y a ${N} étapes.` }); return }
    setRows((l) => [...l, { name: '', color: PALETTE[l.length % PALETTE.length], start: d }])
  }

  // L'aperçu se calcule sur la liste NORMALISÉE, pas sur la saisie brute :
  // c'est ce que le serveur enregistrera, donc c'est ce qu'il faut montrer.
  const apercu = normalizePhases(rows, N)
  const doublon = rows.length !== apercu.length && rows.every((r) => r.name.trim() !== '')

  const save = async () => {
    setSaving(true); setMsg(null)
    const r = await saveSettings({ phases: normalizePhases(rows, N) })
    setSaving(false)
    if (!r) { setMsg({ ok: false, text: "Échec de l'enregistrement." }); return }
    onSaved(r)
    setRows(normalizePhases(r.phases ?? [], N))
    setMsg({ ok: true, text: r.phases?.length ? 'Phases enregistrées — la bande apparaît sur les lignes de candidats.' : 'Phases retirées — les lignes de candidats retrouvent leur aspect sans bande.' })
  }

  return (
    <div className="crm-card" style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '20px 22px', marginBottom: 18 }}>
      <div style={{ display: 'flex', alignItems: 'baseline', gap: 10, flexWrap: 'wrap' }}>
        <h3 style={{ margin: 0, fontSize: '15.5px', fontWeight: 600, letterSpacing: '-.01em' }}>🎨 Phases du parcours</h3>
        <span style={{ fontSize: '12.5px', color: '#8A847C' }}>Regroupez les étapes en tranches nommées et colorées.</span>
      </div>
      <p style={{ fontSize: '12.5px', lineHeight: 1.6, color: '#8A847C', margin: '10px 0 16px', maxWidth: '72ch' }}>
        Une phase ne se règle que par son <b>début</b> : elle court jusqu'au début de la suivante. C'est ce qui garantit
        qu'il n'y ait jamais ni trou ni chevauchement, même après avoir déplacé ou supprimé des étapes. La bande
        colorée coiffe ensuite la ligne de chaque candidat ; la phase où il se trouve est la seule en couleur pleine.
      </p>

      {/* L'aperçu AVANT les réglages : on voit ce qu'on fabrique pendant qu'on
          le fabrique, plutôt qu'après avoir enregistré. */}
      {apercu.length > 0 && (
        <div style={{ marginBottom: 18 }}>
          <div style={{ display: 'flex', gap: 3, marginBottom: 5 }}>
            {apercu.map((ph, k) => {
              const fin = (k + 1 < apercu.length ? apercu[k + 1].start : N) - 1
              return (
                <div key={k} style={{ flex: fin - ph.start + 1, minWidth: 0, height: 20, borderRadius: 999, background: ph.color, display: 'flex', alignItems: 'center', justifyContent: 'center', overflow: 'hidden' }}>
                  <span style={{ fontSize: '10px', fontWeight: 700, letterSpacing: '.04em', textTransform: 'uppercase', color: phaseInk(ph.color), padding: '0 8px', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{ph.name}</span>
                </div>
              )
            })}
          </div>
          <div style={{ display: 'flex', gap: 3 }}>
            {Array.from({ length: N }, (_, i) => (
              <div key={i} style={{ flex: 1, minWidth: 0, textAlign: 'center', fontSize: '9.5px', color: '#B8B2A8', fontWeight: 600 }}>{i + 1}</div>
            ))}
          </div>
        </div>
      )}

      {rows.length === 0 && (
        <p style={{ fontSize: '12.5px', color: '#B8B2A8', margin: '0 0 12px' }}>
          Aucune phase — les lignes de candidats s'affichent sans bande. Ajoutez-en une ou reprenez le découpage proposé.
        </p>
      )}

      <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
        {rows.map((r, i) => (
          <div key={i} style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap' }}>
            {/* Le sélecteur de couleur du navigateur ET la palette maison :
                l'un pour choisir librement, l'autre pour retomber sur les
                teintes de la marque sans les retaper. */}
            <input type="color" value={phaseColor(r.color)} onChange={(e) => patch(i, { color: e.target.value })}
              title="Couleur de la phase"
              style={{ width: 40, height: 38, padding: 2, border: '1px solid rgba(35,34,32,.16)', borderRadius: 10, background: '#fff', cursor: 'pointer', flex: '0 0 auto' }} />
            <div style={{ display: 'flex', gap: 4, flex: '0 0 auto' }}>
              {PALETTE.map((c) => (
                <button key={c} onClick={() => patch(i, { color: c })} title={c}
                  style={{ width: 18, height: 18, borderRadius: '50%', background: c, cursor: 'pointer', border: phaseColor(r.color) === c ? '2px solid #232220' : '1px solid rgba(35,34,32,.18)', padding: 0 }} />
              ))}
            </div>
            <input style={{ ...input, flex: 1, minWidth: 150 }} value={r.name} maxLength={60}
              onChange={(e) => patch(i, { name: e.target.value })} placeholder="Nom de la phase — ex. Précontrat" />
            <label style={{ display: 'inline-flex', alignItems: 'center', gap: 7, fontSize: '12.5px', color: '#5C5950', flex: '0 0 auto' }}>
              {/* La première phase commence forcément à l'étape 1 : la laisser
                  réglable créerait des étapes orphelines en tête de parcours. */}
              Débute à
              <select style={{ ...input, padding: '8px 10px', cursor: i === 0 ? 'not-allowed' : 'pointer', maxWidth: 230 }}
                value={i === 0 ? 0 : r.start} disabled={i === 0}
                title={i === 0 ? 'La première phase commence toujours à la première étape.' : undefined}
                onChange={(e) => patch(i, { start: Number(e.target.value) })}>
                {stages.map((st, k) => <option key={k} value={k}>{k + 1}. {st.name}</option>)}
              </select>
            </label>
            <button style={{ ...btn, color: ACCENT, flex: '0 0 auto' }} onClick={() => enleve(i)} title="Retirer cette phase">✕</button>
          </div>
        ))}
      </div>

      {doublon && (
        <p style={{ fontSize: '12.5px', color: '#8D1D2C', margin: '12px 0 0' }}>
          Deux phases débutent à la même étape — seule la première sera conservée. Changez le départ de l'autre.
        </p>
      )}

      <div style={{ display: 'flex', gap: 8, marginTop: 14, flexWrap: 'wrap' }}>
        <button style={btn} onClick={ajoute} disabled={rows.length >= 20}>+ Ajouter une phase</button>
        <button style={btn} onClick={() => { setMsg(null); setRows(normalizePhases(DEFAULT_PHASES, N)) }}>Découpage proposé</button>
        {rows.length > 0 && <button style={btn} onClick={() => { setMsg(null); setRows([]) }} title="Les lignes de candidats s'afficheront sans bande">Retirer les phases</button>}
      </div>

      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, marginTop: 16, paddingTop: 12, borderTop: '1px solid rgba(35,34,32,.08)' }}>
        <span style={{ fontSize: '12.5px', color: msg ? (msg.ok ? '#1A6629' : '#8D1D2C') : 'transparent' }}>{msg ? (msg.ok ? '✓ ' : '⚠ ') + msg.text : '.'}</span>
        <button style={{ ...primary, opacity: saving ? 0.6 : 1 }} disabled={saving} onClick={save}>{saving ? '…' : 'Enregistrer les phases'}</button>
      </div>
    </div>
  )
}
