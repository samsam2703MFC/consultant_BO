/**
 * Dépouillement d'un contact : pourquoi il vaut A, B, C ou D.
 *
 * Ouvert depuis la pastille de priorité de la liste « Contacts à appeler ».
 * On y lit, question par question, ce que le contact a répondu et ce que sa
 * réponse rapporte — puis on arbitre : le score PROPOSE, le consultant DÉCIDE.
 * Le serveur ne classe tout seul qu'un contact que personne n'a classé ; ici,
 * le dernier mot est humain, et l'écran le dit.
 */
import { useEffect, useState } from 'react'
import { formScoreReport, type ScoreReport, type PriorityTier } from './api'
import { PriorityBadge, priorityTone } from './Priority'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

/** « 2026-08-10 14:03:00 » → « 10/08/2026 ». */
const frDate = (raw: string) => {
  const d = new Date(raw.replace(' ', 'T'))
  return isNaN(d.getTime()) ? '' : d.toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit', year: 'numeric' })
}

export function PriorityScoreModal({ name, email, current, tiers, onClose, onChoose }: {
  name: string
  email: string
  /** Priorité de la fiche telle que l'écran appelant la connaît. */
  current: string
  tiers: PriorityTier[]
  onClose: () => void
  /** Renvoie le code choisi (vide = retirer le classement). */
  onChoose: (code: string) => void
}) {
  const [rep, setRep] = useState<ScoreReport | null>(null)
  const [busy, setBusy] = useState(true)

  useEffect(() => {
    let vivant = true
    setBusy(true)
    void formScoreReport(email).then((r) => { if (vivant) { setRep(r); setBusy(false) } })
    return () => { vivant = false }
  }, [email])

  useEffect(() => {
    const esc = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose() }
    window.addEventListener('keydown', esc)
    return () => window.removeEventListener('keydown', esc)
  }, [onClose])

  const suggere = rep?.suggested ?? ''
  const ecart = !!suggere && !!current && suggere !== current

  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 140, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20, fontFamily: FONT }}>
      <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(28,25,22,.45)' }} />
      <div style={{ position: 'relative', width: 'min(680px, 100%)', maxHeight: '88vh', overflowY: 'auto', background: '#FCFBF8', borderRadius: 18, boxShadow: '0 18px 50px rgba(28,25,22,.28)', color: '#232220' }}>
        <div style={{ display: 'flex', alignItems: 'flex-start', gap: 12, padding: '22px 26px 0' }}>
          <div style={{ minWidth: 0, flex: 1 }}>
            <div style={{ fontSize: '10.5px', letterSpacing: '.18em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600 }}>Priorité du contact</div>
            <div style={{ fontSize: '21px', fontWeight: 400, letterSpacing: '-.01em', marginTop: 5, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{name}</div>
          </div>
          <button onClick={onClose} aria-label="Fermer" style={{ flex: '0 0 auto', width: 34, height: 34, borderRadius: 9, border: '1px solid rgba(35,34,32,.12)', background: '#fff', color: '#5C5950', cursor: 'pointer', fontSize: 16, lineHeight: 1, fontFamily: 'inherit' }}>×</button>
        </div>

        <div style={{ padding: '18px 26px 26px' }}>
          {busy && <p style={{ fontSize: '13px', color: '#B8B2A8' }}>Lecture du questionnaire…</p>}

          {/* Aucun questionnaire pondéré : on ne fabrique pas un score qui
              n'existe pas, on dit ce qui manque et on laisse classer à la main. */}
          {!busy && !rep?.scored && (
            <div style={{ fontSize: '12.5px', color: '#5C5950', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '14px 16px', lineHeight: 1.6, marginBottom: 20 }}>
              {email
                ? <>Aucun questionnaire pondéré n'a encore été rempli par ce contact. Les points se règlent dans <b>Paramètres → Formulaires</b>, question par question ; le classement ci-dessous reste possible à la main.</>
                : <>Ce contact n'a pas d'adresse e-mail : impossible de retrouver ses réponses. Classez-le à la main ci-dessous.</>}
            </div>
          )}

          {!busy && rep?.scored && (
            <>
              {/* Le total et le palier qu'il propose — la ligne qu'on lit en premier. */}
              <div style={{ display: 'flex', alignItems: 'center', gap: 16, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 14, padding: '16px 18px', marginBottom: 18 }}>
                <div style={{ flex: '0 0 auto', textAlign: 'center', minWidth: 92 }}>
                  <div style={{ fontSize: '30px', fontWeight: 600, lineHeight: 1, letterSpacing: '-.02em' }}>{rep.total}</div>
                  <div style={{ fontSize: '11px', color: '#8A847C', marginTop: 4 }}>sur {rep.max} points</div>
                </div>
                <div style={{ flex: 1, minWidth: 0 }}>
                  <div style={{ height: 8, borderRadius: 999, background: '#F1ECE4', overflow: 'hidden' }}>
                    <div style={{ height: '100%', width: `${rep.max > 0 ? Math.max(0, Math.min(100, (rep.total / rep.max) * 100)) : 0}%`, background: priorityTone(suggere).fg, borderRadius: 999 }} />
                  </div>
                  <div style={{ fontSize: '12.5px', color: '#5C5950', marginTop: 9, lineHeight: 1.5 }}>
                    Ce score propose le palier <b>{suggere || '—'}</b>
                    {tiers.find((t) => t.code === suggere)?.label ? ` · ${tiers.find((t) => t.code === suggere)!.label}` : ''}.
                  </div>
                </div>
              </div>

              {/* Le désaccord se dit, il ne se corrige pas tout seul : un
                  classement posé à la main l'a été pour une raison. */}
              {ecart && (
                <div style={{ fontSize: '12.5px', color: '#8A6215', background: '#FBF6EC', border: '1px solid rgba(158,113,35,.28)', borderRadius: 10, padding: '11px 14px', marginBottom: 18, lineHeight: 1.5 }}>
                  Ce contact est classé <b>{current}</b> alors que ses réponses proposent <b>{suggere}</b>. À vous d'arbitrer — rien n'est modifié tant que vous ne choisissez pas.
                </div>
              )}

              {rep.forms.map((f) => (
                <div key={f.formId} style={{ marginBottom: 18 }}>
                  <div style={{ display: 'flex', alignItems: 'baseline', justifyContent: 'space-between', gap: 10, marginBottom: 8 }}>
                    <div style={{ fontSize: '13.5px', fontWeight: 600, minWidth: 0, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{f.formName}</div>
                    <div style={{ fontSize: '11.5px', color: '#B8B2A8', flex: '0 0 auto' }}>
                      {f.submittedAt ? `rempli le ${frDate(f.submittedAt)} · ` : ''}{f.score}/{f.max} pts
                    </div>
                  </div>
                  <div style={{ border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, overflow: 'hidden', background: '#fff' }}>
                    {f.lines.map((l, i) => (
                      <div key={`${l.label}-${l.answer}-${i}`} style={{ display: 'flex', alignItems: 'flex-start', gap: 12, padding: '11px 14px', borderTop: i ? '1px solid rgba(35,34,32,.07)' : 'none' }}>
                        <div style={{ flex: 1, minWidth: 0 }}>
                          <div style={{ fontSize: '12px', color: '#8A847C', lineHeight: 1.4 }}>{l.label}</div>
                          <div style={{ fontSize: '13.5px', fontWeight: 600, marginTop: 2, lineHeight: 1.4 }}>{l.answer}</div>
                        </div>
                        {/* Points obtenus ET maximum de la question : « +10 »
                            seul ne dit pas si c'était la meilleure réponse. */}
                        <div style={{ flex: '0 0 auto', textAlign: 'right' }}>
                          <span style={{
                            fontSize: '12.5px', fontWeight: 700, borderRadius: 999, padding: '3px 10px', whiteSpace: 'nowrap',
                            background: l.points >= l.max && l.max > 0 ? '#E7F2EA' : l.points > 0 ? '#F9F8F5' : '#FBEEEF',
                            color: l.points >= l.max && l.max > 0 ? '#1A6629' : l.points > 0 ? '#5C5950' : '#9B2C2C',
                            border: '1px solid ' + (l.points >= l.max && l.max > 0 ? 'rgba(26,102,41,.25)' : l.points > 0 ? 'rgba(35,34,32,.12)' : 'rgba(155,44,44,.2)'),
                          }}>{l.points >= 0 ? '+' : ''}{l.points}</span>
                          <div style={{ fontSize: '10.5px', color: '#B8B2A8', marginTop: 3 }}>max {l.max}</div>
                        </div>
                      </div>
                    ))}
                  </div>
                </div>
              ))}
            </>
          )}

          {/* L'arbitrage. Les plages viennent du serveur : l'écran n'invente
              aucun seuil, il montre ceux des Paramètres. */}
          {!busy && (
            <>
              <div style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, margin: '22px 0 10px' }}>Établir la priorité</div>
              <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
                {tiers.map((t) => {
                  const actif = current === t.code
                  const propose = suggere === t.code
                  const tone = priorityTone(t.code)
                  return (
                    <button key={t.code} onClick={() => onChoose(t.code)} style={{
                      display: 'flex', alignItems: 'flex-start', gap: 12, textAlign: 'left', cursor: 'pointer', fontFamily: 'inherit',
                      background: actif ? tone.bg : '#fff', border: '1px solid ' + (actif ? tone.br : 'rgba(35,34,32,.12)'),
                      borderRadius: 12, padding: '12px 14px', width: '100%',
                    }}>
                      <span style={{ flex: '0 0 auto', marginTop: 1 }}><PriorityBadge code={t.code} tiers={tiers} compact /></span>
                      <span style={{ minWidth: 0, flex: 1 }}>
                        <span style={{ fontSize: '13.5px', fontWeight: 600 }}>{t.label}</span>
                        <span style={{ fontSize: '11.5px', color: '#8A847C', fontWeight: 400 }}> · {t.range}</span>
                        {t.action && <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', lineHeight: 1.5, marginTop: 2 }}>{t.action}</span>}
                      </span>
                      <span style={{ flex: '0 0 auto', display: 'flex', gap: 6, alignItems: 'center' }}>
                        {propose && <span style={{ fontSize: '10.5px', fontWeight: 700, color: '#1A6629', background: '#E7F2EA', border: '1px solid rgba(26,102,41,.25)', borderRadius: 999, padding: '2px 8px', whiteSpace: 'nowrap' }}>proposé</span>}
                        {actif && <span style={{ fontSize: '10.5px', fontWeight: 700, color: tone.fg, whiteSpace: 'nowrap' }}>actuel</span>}
                      </span>
                    </button>
                  )
                })}
              </div>
              <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, marginTop: 16 }}>
                {current
                  ? <button onClick={() => onChoose('')} style={{ border: 'none', background: 'none', color: '#8A847C', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', padding: 0 }}>Retirer le classement</button>
                  : <span />}
                <button onClick={onClose} style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '9px 18px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>Fermer</button>
              </div>
              <p style={{ fontSize: '11.5px', color: '#B8B2A8', textAlign: 'center', margin: '12px 0 0', lineHeight: 1.5 }}>
                Choisir une priorité replanifie le rappel de premier contact — comme depuis la fiche.
              </p>
            </>
          )}
        </div>
      </div>
    </div>
  )
}

/** Pastille cliquable de la colonne « Priorité » : classée ou non. */
export function PriorityCell({ code, tiers, onOpen, name }: {
  code: string; tiers: PriorityTier[]; onOpen: () => void; name: string
}) {
  return (
    <button
      onClick={(e) => { e.stopPropagation(); onOpen() }}
      title={code ? `Priorité ${code} — voir le score et la modifier` : `Classer ${name} : voir ses réponses et leur score`}
      aria-label={code ? `Priorité ${code} de ${name}` : `Classer ${name}`}
      style={{ border: 'none', background: 'none', padding: 0, cursor: 'pointer', fontFamily: 'inherit', display: 'flex', lineHeight: 0 }}>
      {code
        ? <PriorityBadge code={code} tiers={tiers} compact />
        : <span style={{ fontSize: '11.5px', fontWeight: 700, color: '#B8B2A8', border: '1px dashed rgba(35,34,32,.22)', borderRadius: 999, padding: '3px 9px', lineHeight: 1.3 }}>+</span>}
    </button>
  )
}
