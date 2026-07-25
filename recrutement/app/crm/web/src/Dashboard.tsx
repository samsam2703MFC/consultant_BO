import { useEffect, useMemo, useState } from 'react'
import { listAppointments, type Appointment } from './api'
import { status, clamp, type Candidate, type Stage } from './data'

const ACCENT = '#8D1D2C'
const toDate = (s: string): Date => new Date(s.replace(' ', 'T'))
const fmtTime = (d: Date) => d.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })
const fmtDay = (d: Date) => d.toLocaleDateString('fr-BE', { weekday: 'short', day: '2-digit', month: 'short' })
const todayFR = () => new Date().toLocaleDateString('fr-BE', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' })
const initials = (n: string) => n.trim().split(/\s+/).slice(0, 2).map((x) => x[0]?.toUpperCase() ?? '').join('')

type View = 'candidates' | 'rendezvous' | 'messagerie' | 'analyse'

export default function Dashboard({ candidates, stages, unread, userName, onOpenCandidate, goto }: {
  candidates: Candidate[]; stages: Stage[]; unread: number; userName: string
  onOpenCandidate: (idx: number) => void; goto: (v: View) => void
}) {
  const [appts, setAppts] = useState<Appointment[]>([])
  useEffect(() => { listAppointments().then((r) => setAppts(r.appointments)) }, [])

  const now = Date.now()
  const todayKey = new Date().toISOString().slice(0, 10)
  const { today, upcoming } = useMemo(() => {
    const active = appts.filter((a) => a.status !== 'annule')
    const today = active.filter((a) => a.startsAt.slice(0, 10) === todayKey).sort((x, y) => toDate(x.startsAt).getTime() - toDate(y.startsAt).getTime())
    const upcoming = active.filter((a) => a.startsAt.slice(0, 10) !== todayKey && toDate(a.startsAt).getTime() >= now)
      .sort((x, y) => toDate(x.startsAt).getTime() - toDate(y.startsAt).getTime()).slice(0, 5)
    return { today, upcoming }
  }, [appts, todayKey, now])

  const openCandidates = candidates.filter((c) => !c.closed)
  // Actions requises : candidats en attente sur une étape bloquante, ou sans e-mail.
  const actions = useMemo(() => openCandidates
    .map((c, i) => ({ c, i: candidates.indexOf(c) }))
    .filter(({ c }) => {
      const stg = stages[clamp(c.stageIdx, stages.length)]
      return (c.waiting && stg?.blocking) || !c.email
    }), [candidates, stages])

  const waitingCount = openCandidates.filter((c) => c.waiting && stages[clamp(c.stageIdx, stages.length)]?.blocking).length

  const Card = ({ big, label, tone, onClick }: { big: React.ReactNode; label: string; tone?: string; onClick?: () => void }) => (
    <button onClick={onClick} disabled={!onClick} style={{ flex: '1 1 150px', textAlign: 'left', background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '16px 18px', cursor: onClick ? 'pointer' : 'default', fontFamily: 'inherit', boxShadow: '0 1px 2px rgba(28,59,46,.04)' }}>
      <div style={{ fontSize: 28, fontWeight: 600, letterSpacing: '-.02em', color: tone ?? '#232220' }}>{big}</div>
      <div style={{ fontSize: '12px', color: '#8A847C', marginTop: 2 }}>{label}</div>
    </button>
  )

  return (
    <div style={{ animation: 'crmUp .3s ease' }}>
      <div style={{ marginBottom: 22 }}>
        <p style={{ fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, margin: 0 }}>{todayFR()}</p>
        <h1 style={{ fontSize: '30px', fontWeight: 400, letterSpacing: '-.02em', margin: '4px 0 0' }}>Bonjour{userName ? `, ${userName.split(' ')[0]}` : ''} 👋</h1>
      </div>

      <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap', marginBottom: 24 }}>
        <Card big={openCandidates.length} label="candidats en cours" onClick={() => goto('candidates')} />
        <Card big={waitingCount} label="en attente d'action" tone={waitingCount ? ACCENT : undefined} onClick={() => goto('candidates')} />
        <Card big={today.length} label="RDV aujourd'hui" onClick={() => goto('rendezvous')} />
        <Card big={unread} label="e-mails non lus" tone={unread ? '#E38A3C' : undefined} onClick={() => goto('messagerie')} />
      </div>

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(320px, 1fr))', gap: 18 }}>
        {/* Aujourd'hui */}
        <Panel title="🗓 Aujourd'hui" action={{ label: 'Tout voir', on: () => goto('rendezvous') }}>
          {today.length === 0
            ? <Empty>Aucun rendez-vous aujourd'hui.</Empty>
            : today.map((a) => (
              <Row key={a.id} onClick={() => goto('rendezvous')}>
                <span style={{ flex: '0 0 auto', fontSize: '14px', fontWeight: 600, color: ACCENT, minWidth: 46 }}>{fmtTime(toDate(a.startsAt))}</span>
                <span style={{ flex: 1, minWidth: 0 }}>
                  <span style={{ display: 'block', fontSize: '13.5px', fontWeight: 600, color: '#232220', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{a.title}</span>
                  {(a.prospect || a.location) && <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{[a.prospect, a.location].filter(Boolean).join(' · ')}</span>}
                </span>
              </Row>
            ))}
        </Panel>

        {/* Actions requises */}
        <Panel title="🚨 Actions requises" count={actions.length}>
          {actions.length === 0
            ? <Empty>Rien à traiter — tout est à jour. 🎉</Empty>
            : actions.slice(0, 8).map(({ c, i }) => {
              const st = status(c, stages)
              const reason = !c.email ? 'E-mail manquant' : 'En attente (étape bloquante)'
              return (
                <Row key={i} onClick={() => onOpenCandidate(i)}>
                  <span style={{ flex: '0 0 auto', width: 30, height: 30, borderRadius: '50%', background: '#F1ECE4', color: '#5C5950', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 11, fontWeight: 600 }}>{initials(c.name)}</span>
                  <span style={{ flex: 1, minWidth: 0 }}>
                    <span style={{ display: 'block', fontSize: '13.5px', fontWeight: 600, color: '#232220', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{c.name}</span>
                    <span style={{ display: 'block', fontSize: '11.5px', color: !c.email ? '#9B2C2C' : ACCENT }}>{reason}</span>
                  </span>
                  <span style={{ flex: '0 0 auto', fontSize: '10.5px', fontWeight: 600, borderRadius: 999, padding: '2px 9px', background: st.bg, color: st.fg }}>{stages[clamp(c.stageIdx, stages.length)]?.name}</span>
                </Row>
              )
            })}
        </Panel>

        {/* Prochains rendez-vous */}
        <Panel title="⏭ Prochains rendez-vous" action={{ label: 'Agenda', on: () => goto('rendezvous') }}>
          {upcoming.length === 0
            ? <Empty>Aucun rendez-vous à venir.</Empty>
            : upcoming.map((a) => (
              <Row key={a.id} onClick={() => goto('rendezvous')}>
                <span style={{ flex: '0 0 auto', textAlign: 'center', minWidth: 52 }}>
                  <span style={{ display: 'block', fontSize: '11px', color: '#8A847C', textTransform: 'capitalize' }}>{fmtDay(toDate(a.startsAt))}</span>
                  <span style={{ display: 'block', fontSize: '12.5px', fontWeight: 600, color: ACCENT }}>{fmtTime(toDate(a.startsAt))}</span>
                </span>
                <span style={{ flex: 1, minWidth: 0 }}>
                  <span style={{ display: 'block', fontSize: '13.5px', fontWeight: 600, color: '#232220', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{a.title}</span>
                  {a.prospect && <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C' }}>{a.prospect}</span>}
                </span>
              </Row>
            ))}
        </Panel>
      </div>
    </div>
  )
}

function Panel({ title, count, action, children }: { title: string; count?: number; action?: { label: string; on: () => void }; children: React.ReactNode }) {
  return (
    <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '16px 18px', boxShadow: '0 1px 2px rgba(28,59,46,.04)' }}>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, marginBottom: 12 }}>
        <span style={{ fontSize: '13.5px', fontWeight: 700, color: '#232220' }}>{title}{count ? <span style={{ marginLeft: 7, fontSize: '11px', fontWeight: 700, background: ACCENT, color: '#fff', borderRadius: 999, padding: '1px 8px' }}>{count}</span> : ''}</span>
        {action && <button onClick={action.on} style={{ border: 'none', background: 'none', color: ACCENT, fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>{action.label} →</button>}
      </div>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 4 }}>{children}</div>
    </div>
  )
}
function Row({ children, onClick }: { children: React.ReactNode; onClick?: () => void }) {
  return <button onClick={onClick} style={{ width: '100%', textAlign: 'left', display: 'flex', alignItems: 'center', gap: 11, border: 'none', background: 'none', borderRadius: 10, padding: '8px 8px', cursor: onClick ? 'pointer' : 'default', fontFamily: 'inherit' }} className="crm-menuitem">{children}</button>
}
function Empty({ children }: { children: React.ReactNode }) {
  return <div style={{ fontSize: '12.5px', color: '#B8B2A8', padding: '14px 8px', textAlign: 'center' }}>{children}</div>
}
