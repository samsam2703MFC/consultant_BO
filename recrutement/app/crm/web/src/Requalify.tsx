/**
 * Requalifier un contact — à tout moment, sans passer par sa fiche.
 *
 * Deux issues, et une seule question pour choisir : on arrête, ou on garde le
 * contact autrement. L'arrêt demande son motif (ceux des Paramètres) ; la
 * requalification demande ce qu'on en fait ensuite (newsletter, à recontacter…).
 * Dans les deux cas une note datée rejoint le fil : un dossier qui change de
 * nature sans laisser de trace est un dossier qu'on ne saura plus expliquer.
 */
import { useState } from 'react'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

export type RequalifyOutcome =
  | { kind: 'stop'; reason: string; note: string }
  | { kind: 'requalify'; status: string; note: string }

/** Ce qu'on fait d'un contact qu'on ne met pas au parcours — mais qu'on garde. */
export const REQUALIFY_STATUSES = [
  { value: 'Newsletter', hint: 'On garde le lien par la newsletter, sans parcours actif.' },
  { value: 'À recontacter', hint: 'Le projet tient, mais plus tard — on reprendra contact.' },
  { value: 'Mauvais moment', hint: 'Intéressé, indisponible aujourd’hui (financement, emploi…).' },
  { value: 'Profil à revoir', hint: 'À reprendre quand un élément du dossier aura changé.' },
]

export function RequalifyModal({ candidate, currentStatus, reasons, onClose, onConfirm }: {
  candidate: string
  /** Statut de requalification déjà posé, s'il y en a un. */
  currentStatus?: string
  /** Motifs d'arrêt réglés dans Paramètres. */
  reasons: string[]
  onClose: () => void
  onConfirm: (o: RequalifyOutcome) => void
}) {
  const [kind, setKind] = useState<'' | 'stop' | 'requalify'>('')
  const [reason, setReason] = useState('')
  const [status, setStatus] = useState(currentStatus ?? '')
  const [note, setNote] = useState('')

  const pret = kind === 'stop' ? reason !== '' : kind === 'requalify' ? status !== '' : false
  const carte = (actif: boolean): React.CSSProperties => ({
    display: 'block', width: '100%', textAlign: 'left', cursor: 'pointer', fontFamily: 'inherit',
    background: actif ? '#F9F8F5' : '#fff', border: '1px solid ' + (actif ? 'rgba(141,29,44,.28)' : 'rgba(35,34,32,.12)'),
    borderRadius: 12, padding: '13px 15px',
  })
  const champ: React.CSSProperties = {
    width: '100%', boxSizing: 'border-box', fontFamily: 'inherit', fontSize: '13.5px', color: '#232220',
    background: '#fff', border: '1px solid rgba(35,34,32,.16)', borderRadius: 10, padding: '10px 12px',
  }

  return (
    /* Au-dessus de la fiche candidat (240) : « Arrêter le parcours » s'ouvre
       depuis elle, qui reste ouverte derrière. */
    <div style={{ position: 'fixed', inset: 0, zIndex: 250, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20, fontFamily: FONT }}>
      <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(28,25,22,.45)' }} />
      <div style={{ position: 'relative', width: 'min(560px, 100%)', maxHeight: '86vh', overflowY: 'auto', background: '#FCFBF8', borderRadius: 18, boxShadow: '0 18px 50px rgba(28,25,22,.28)', color: '#232220' }}>
        <div style={{ display: 'flex', alignItems: 'flex-start', gap: 12, padding: '22px 24px 0' }}>
          <div style={{ minWidth: 0, flex: 1 }}>
            <div style={{ fontSize: '10.5px', letterSpacing: '.18em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600 }}>Requalifier</div>
            <div style={{ fontSize: '20px', fontWeight: 400, letterSpacing: '-.01em', marginTop: 5, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{candidate}</div>
          </div>
          <button onClick={onClose} aria-label="Fermer" style={{ flex: '0 0 auto', width: 34, height: 34, borderRadius: 9, border: '1px solid rgba(35,34,32,.12)', background: '#fff', color: '#5C5950', cursor: 'pointer', fontSize: 16, lineHeight: 1, fontFamily: 'inherit' }}>×</button>
        </div>

        <div style={{ padding: '18px 24px 24px' }}>
          <div style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 10 }}>Que devient ce contact ?</div>
          <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
            <button onClick={() => setKind('requalify')} style={carte(kind === 'requalify')}>
              <span style={{ fontSize: '13.5px', fontWeight: 600 }}>↻ On le garde, autrement</span>
              <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', lineHeight: 1.5, marginTop: 2 }}>
                Pas de parcours pour l'instant, mais on ne coupe pas le lien.
              </span>
            </button>
            <button onClick={() => setKind('stop')} style={carte(kind === 'stop')}>
              <span style={{ fontSize: '13.5px', fontWeight: 600 }}>■ On arrête</span>
              <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', lineHeight: 1.5, marginTop: 2 }}>
                Le dossier rejoint les Archives, avec son motif.
              </span>
            </button>
          </div>

          {kind === 'requalify' && (
            <div style={{ marginTop: 16 }}>
              <div style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 8 }}>Comment le garder</div>
              <div style={{ display: 'flex', flexDirection: 'column', gap: 7 }}>
                {REQUALIFY_STATUSES.map((r) => (
                  <label key={r.value} style={{ display: 'flex', gap: 10, alignItems: 'flex-start', cursor: 'pointer', background: status === r.value ? '#F9F8F5' : '#fff', border: '1px solid ' + (status === r.value ? 'rgba(141,29,44,.22)' : 'rgba(35,34,32,.12)'), borderRadius: 11, padding: '10px 13px' }}>
                    <input type="radio" name="requal" checked={status === r.value} onChange={() => setStatus(r.value)} style={{ marginTop: 3, accentColor: ACCENT }} />
                    <span style={{ minWidth: 0 }}>
                      <span style={{ fontSize: '13px', fontWeight: 600 }}>{r.value}</span>
                      <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', lineHeight: 1.5, marginTop: 1 }}>{r.hint}</span>
                    </span>
                  </label>
                ))}
              </div>
            </div>
          )}

          {kind === 'stop' && (
            <div style={{ marginTop: 16 }}>
              <label style={{ display: 'block', fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 8 }}>Motif de l'arrêt</label>
              <select value={reason} onChange={(e) => setReason(e.target.value)} style={{ ...champ, cursor: 'pointer' }}>
                <option value="">Choisir un motif…</option>
                {reasons.map((r) => <option key={r} value={r}>{r}</option>)}
              </select>
              {reasons.length === 0 && (
                <div style={{ fontSize: '11.5px', color: '#9B2C2C', marginTop: 6, lineHeight: 1.5 }}>
                  Aucun motif d'arrêt réglé — ajoutez-en dans Paramètres.
                </div>
              )}
            </div>
          )}

          {kind !== '' && (
            <div style={{ marginTop: 14 }}>
              <label style={{ display: 'block', fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 8 }}>Ce qu'il faut retenir (facultatif)</label>
              <textarea rows={3} value={note} onChange={(e) => setNote(e.target.value)}
                placeholder="Ce qui a été dit, ce qui manque, quand reprendre contact…"
                style={{ ...champ, lineHeight: 1.5, resize: 'vertical' }} />
            </div>
          )}

          <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'flex-end', gap: 10, marginTop: 18 }}>
            <button onClick={onClose} style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '10px 18px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>Annuler</button>
            <button disabled={!pret}
              onClick={() => onConfirm(kind === 'stop'
                ? { kind: 'stop', reason, note: note.trim() }
                : { kind: 'requalify', status, note: note.trim() })}
              style={{ border: 'none', background: pret ? ACCENT : '#C7C1B6', color: '#fff', borderRadius: 999, padding: '10px 20px', fontSize: '12.5px', fontWeight: 600, cursor: pret ? 'pointer' : 'default', fontFamily: 'inherit' }}>
              {kind === 'stop' ? 'Arrêter le parcours' : 'Enregistrer'}
            </button>
          </div>
          <p style={{ fontSize: '11.5px', color: '#B8B2A8', textAlign: 'center', margin: '12px 0 0', lineHeight: 1.5 }}>
            Une note datée rejoint le fil du contact, quelle que soit l'issue.
          </p>
        </div>
      </div>
    </div>
  )
}
