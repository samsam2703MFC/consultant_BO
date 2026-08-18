/**
 * La modale du parcours — la SEULE, et toujours la même.
 *
 * Trois blocs, dans cet ordre, quel que soit le candidat et quelle que soit
 * l'étape : où en est-on, ce qui s'est passé, on continue ou on arrête.
 * Rien ne s'ajoute ni ne se retire d'un dossier à l'autre — c'est ce qui la
 * rend apprenable en une fois : on ne cherche jamais où est passé le bouton.
 *
 * Elle ne décide rien elle-même. Chaque action est rendue au CRM, qui sait
 * déjà les faire (valider une étape envoie l'e-mail et génère les documents,
 * arrêter ouvre la requalification). Une modale qui referait ce travail en
 * aurait fait une deuxième version, divergente à la première correction.
 */
import { useState } from 'react'
import type { Candidate, Stage } from './data'
import { clamp, isSuccessClosure } from './data'
import { ParcoursLigne } from './ParcoursLigne'

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const BD = 'rgba(35,34,32,.09)'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

/** Une entrée du fil, telle que le CRM la produit déjà. */
export type FilItem = { icon: string; title: string; sub: string; when: string }

export function ParcoursModal({ c, stages, fil, onEncore, onStop, onAppel, onEcrire, onRdv, onNote, onFiche, onClose, busy }: {
  c: Candidate
  stages: Stage[]
  fil: FilItem[]
  onEncore: () => void
  onStop: () => void
  /** Consigner un appel — on distingue les deux issues : « répondu » écrit
   *  dans le fil quelque chose de faux quand personne n'a décroché. */
  onAppel: (issue: 'repondu' | 'sans_reponse') => void
  onEcrire: () => void
  /** Poser un rendez-vous SANS quitter la modale : date/heure, et un lieu. */
  onRdv: (quand: string, lieu: string, type: 'telephone' | 'visio' | 'physique') => void
  onNote: (texte: string) => void
  /** Le détail complet, pour les rares fois où les trois blocs ne suffisent pas. */
  onFiche: () => void
  onClose: () => void
  busy?: boolean
}) {
  const N = stages.length
  const ici = clamp(c.stageIdx, N)
  const abouti = isSuccessClosure(c.closureReason)
  const clos = !!c.closed
  const etape = stages[ici]
  const suivante = ici + 1 < N ? stages[ici + 1] : null

  const [noteOuverte, setNoteOuverte] = useState(false)
  const [note, setNote] = useState('')
  const [rdvOuvert, setRdvOuvert] = useState(false)
  const [quand, setQuand] = useState('')
  const [lieu, setLieu] = useState('')
  const [typeRdv, setTypeRdv] = useState<'telephone' | 'visio' | 'physique'>('physique')
  const poserRdv = () => {
    if (!quand) { setRdvOuvert(false); return }
    onRdv(quand, lieu.trim(), typeRdv); setQuand(''); setLieu(''); setRdvOuvert(false)
  }
  const poserNote = () => {
    const t = note.trim()
    if (!t) { setNoteOuverte(false); return }
    onNote(t); setNote(''); setNoteOuverte(false)
  }

  const initiales = c.name.split(/\s+/).filter(Boolean).slice(0, 2).map((m) => m[0]?.toUpperCase() ?? '').join('')
  const contact = [c.phone, c.email, c.zone].map((x) => (x ?? '').trim()).filter(Boolean).join(' · ')

  const titre: React.CSSProperties = {
    display: 'flex', alignItems: 'center', gap: 8, fontSize: '10.5px', letterSpacing: '.13em',
    textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 12,
  }
  const num = (n: number) => (
    <span style={{ width: 17, height: 17, borderRadius: '50%', background: ACCENT, color: '#fff', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '9.5px', fontWeight: 700, letterSpacing: 0, flex: '0 0 auto' }}>{n}</span>
  )
  const tag: React.CSSProperties = {
    border: '1px solid rgba(35,34,32,.16)', background: '#fff', borderRadius: 999,
    padding: '6px 13px', fontSize: '12px', fontWeight: 600, color: '#5C5950', cursor: 'pointer', fontFamily: FONT,
  }

  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 240, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20 }}>
      <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(28,25,22,.5)', backdropFilter: 'blur(2px)' }} />
      <div style={{ position: 'relative', width: 'min(680px, 96vw)', maxHeight: '92vh', overflowY: 'auto', background: '#FCFBF8', borderRadius: 18, boxShadow: '0 24px 60px rgba(28,25,22,.34)', animation: 'crmUp .22s ease', fontFamily: FONT, color: '#232220', WebkitFontSmoothing: 'antialiased' }}>

        {/* En-tête : qui, et comment le joindre. Rien de plus. */}
        <div style={{ padding: '16px 22px', display: 'flex', alignItems: 'center', gap: 13, background: '#fff', borderBottom: '1px solid ' + BD, borderRadius: '18px 18px 0 0' }}>
          <span style={{ width: 38, height: 38, borderRadius: '50%', background: ACCENT, color: '#fff', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '12.5px', fontWeight: 700, flex: '0 0 auto' }}>{initiales}</span>
          <div style={{ flex: 1, minWidth: 0 }}>
            <div style={{ fontSize: '17px', fontWeight: 700, letterSpacing: '-.01em' }}>{c.name}</div>
            <div style={{ fontSize: '12px', color: '#8A847C', marginTop: 2, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{contact || 'Aucune coordonnée'}</div>
          </div>
          <button onClick={onFiche} title="Ouvrir le dossier complet" style={{ ...tag, flex: '0 0 auto' }}>Dossier</button>
          <button onClick={onClose} aria-label="Fermer" style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#8A847C', borderRadius: 999, width: 32, height: 32, cursor: 'pointer', fontFamily: FONT, flex: '0 0 auto' }}>✕</button>
        </div>

        {/* ① Où en est-on — la ligne, et l'étape en toutes lettres sous elle. */}
        <div style={{ padding: '18px 22px', borderBottom: '1px solid ' + BD }}>
          <div style={titre}>{num(1)}Où en est-on ?</div>
          <div style={{ marginBottom: 12 }}><ParcoursLigne c={c} stages={stages} libelles /></div>
          <div style={{ fontSize: '16px', fontWeight: 700, letterSpacing: '-.01em' }}>
            {clos
              ? (abouti ? 'Parcours abouti — boutique ouverte' : `Parcours arrêté${c.closureReason ? ' — ' + c.closureReason : ''}`)
              : `Étape ${ici + 1} sur ${N} · ${etape?.name ?? ''}`}
          </div>
          <div style={{ fontSize: '12.5px', color: '#5C5950', marginTop: 3 }}>{depuis(c)}</div>
        </div>

        {/* ② Ce qui s'est passé — le fil, et de quoi y ajouter une ligne. */}
        <div style={{ padding: '18px 22px', borderBottom: '1px solid ' + BD }}>
          <div style={titre}>{num(2)}Ce qui s'est passé</div>
          {fil.length === 0
            ? <div style={{ fontSize: '12.5px', color: '#8A847C' }}>Rien d'échangé pour l'instant.</div>
            : (
              <div style={{ maxHeight: 190, overflowY: 'auto' }}>
                {fil.slice(0, 12).map((f, i) => (
                  <div key={i} style={{ display: 'flex', gap: 12, padding: '7px 0', fontSize: '12.5px', borderTop: i === 0 ? 'none' : '1px solid rgba(35,34,32,.07)' }}>
                    <span style={{ flex: '0 0 96px', color: '#8A847C', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{f.when}</span>
                    <span style={{ flex: 1, minWidth: 0 }}>
                      <b style={{ fontWeight: 600 }}>{f.icon} {f.title}</b>
                      {f.sub ? <span style={{ color: '#8A847C' }}> — {f.sub}</span> : null}
                    </span>
                  </div>
                ))}
              </div>
            )}
          <div style={{ display: 'flex', gap: 7, marginTop: 11, flexWrap: 'wrap' }}>
            <button onClick={() => onAppel('repondu')} style={tag}>📞 Répondu</button>
            <button onClick={() => onAppel('sans_reponse')} style={tag}>📞 Sans réponse</button>
            <button onClick={onEcrire} style={tag}>✉️ Écrire</button>
            <button onClick={() => setRdvOuvert((v) => !v)} style={tag}>📅 Rendez-vous</button>
            <button onClick={() => setNoteOuverte((v) => !v)} style={tag}>✎ Note</button>
          </div>
          {rdvOuvert && (
            <div style={{ display: 'flex', gap: 7, marginTop: 9, flexWrap: 'wrap' }}>
              <input autoFocus type="datetime-local" value={quand} onChange={(e) => setQuand(e.target.value)}
                onKeyDown={(e) => { if (e.key === 'Enter') poserRdv(); if (e.key === 'Escape') setRdvOuvert(false) }}
                style={{ flex: '0 0 220px', border: '1px solid rgba(35,34,32,.16)', borderRadius: 9, padding: '9px 12px', fontSize: '13px', fontFamily: FONT, background: '#fff' }} />
              <select value={typeRdv} onChange={(e) => setTypeRdv(e.target.value as 'telephone' | 'visio' | 'physique')}
                style={{ flex: '0 0 auto', border: '1px solid rgba(35,34,32,.16)', borderRadius: 9, padding: '9px 10px', fontSize: '13px', fontFamily: FONT, background: '#fff', cursor: 'pointer' }}>
                <option value="physique">📍 Sur place</option>
                <option value="telephone">📞 Téléphone</option>
                <option value="visio">💻 Visio</option>
              </select>
              <input value={lieu} onChange={(e) => setLieu(e.target.value)} placeholder="Lieu (facultatif)"
                onKeyDown={(e) => { if (e.key === 'Enter') poserRdv(); if (e.key === 'Escape') setRdvOuvert(false) }}
                style={{ flex: 1, minWidth: 120, border: '1px solid rgba(35,34,32,.16)', borderRadius: 9, padding: '9px 12px', fontSize: '13px', fontFamily: FONT, background: '#fff' }} />
              <button onClick={poserRdv} style={{ ...tag, background: '#232220', borderColor: '#232220', color: '#fff' }}>Poser</button>
            </div>
          )}
          {noteOuverte && (
            <div style={{ display: 'flex', gap: 7, marginTop: 9 }}>
              <input autoFocus value={note} onChange={(e) => setNote(e.target.value)}
                onKeyDown={(e) => { if (e.key === 'Enter') poserNote(); if (e.key === 'Escape') { setNote(''); setNoteOuverte(false) } }}
                placeholder="Ce qu'il faut retenir…"
                style={{ flex: 1, minWidth: 0, border: '1px solid rgba(35,34,32,.16)', borderRadius: 9, padding: '9px 12px', fontSize: '13px', fontFamily: FONT, background: '#fff' }} />
              <button onClick={poserNote} style={{ ...tag, background: '#232220', borderColor: '#232220', color: '#fff' }}>Ajouter</button>
            </div>
          )}
        </div>

        {/* ③ On continue — deux réponses, et rien d'autre à décider. */}
        <div style={{ padding: '18px 22px' }}>
          <div style={titre}>{num(3)}On continue ?</div>
          {clos
            ? <div style={{ fontSize: '12.5px', color: '#8A847C' }}>Ce parcours est clôturé. Rouvrez-le depuis le dossier si besoin.</div>
            : (
              <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
                <button onClick={onEncore} disabled={busy || !suivante}
                  style={{
                    flex: '1 1 240px', textAlign: 'left', border: 'none', borderRadius: 12, padding: '14px 16px',
                    background: suivante ? ACCENT : '#C7C1B6', color: '#fff', cursor: busy || !suivante ? 'default' : 'pointer', fontFamily: FONT,
                  }}>
                  <span style={{ display: 'block', fontSize: '14px', fontWeight: 700 }}>✓ Encore</span>
                  <span style={{ display: 'block', fontSize: '11.5px', marginTop: 3, opacity: .88 }}>
                    {suivante ? `Passer à l'étape ${ici + 2} · ${suivante.name}` : 'Dernière étape du parcours'}
                  </span>
                </button>
                <button onClick={onStop} disabled={busy}
                  style={{
                    flex: '1 1 240px', textAlign: 'left', border: '1px solid rgba(141,29,44,.32)', borderRadius: 12,
                    padding: '14px 16px', background: '#fff', cursor: busy ? 'default' : 'pointer', fontFamily: FONT,
                  }}>
                  <span style={{ display: 'block', fontSize: '14px', fontWeight: 700, color: ACCENT }}>⛔ Stop</span>
                  <span style={{ display: 'block', fontSize: '11.5px', marginTop: 3, color: '#8A847C' }}>Arrêter le parcours, avec son motif</span>
                </button>
              </div>
            )}
        </div>
      </div>
    </div>
  )
}

/** Depuis quand rien n'a bougé — la seule mesure qui déclenche une action. */
function depuis(c: Candidate): string {
  const brut = (c.stageChangedAt || c.lastActivityAt || c.createdAt || '').trim()
  if (!brut) return 'Aucune date connue'
  const t = new Date(brut.replace(' ', 'T')).getTime()
  if (!Number.isFinite(t)) return 'Aucune date connue'
  const j = Math.floor((Date.now() - t) / 86400000)
  const quand = new Date(t).toLocaleDateString('fr-BE', { day: '2-digit', month: 'long' })
  if (j <= 0) return `Depuis aujourd'hui`
  if (j === 1) return `Depuis hier (${quand})`
  return `Depuis le ${quand} · ${j} jours sans mouvement`
}

export const PARCOURS_VERT = VERT
