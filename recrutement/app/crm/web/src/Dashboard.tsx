import { useEffect, useMemo, useState } from 'react'
import { listAppointments, type Appointment, type Campaign, type PriorityTier, type Reminder } from './api'
import { PriorityBadge, PriorityInfo, dueLabel, type PriorityActionKind } from './Priority'
import { status, clamp, type Candidate, type Stage } from './data'
import { HomeTileGrid, TileDetail, useTileRoute, useHomeStats } from './HomeTiles'
import DayQueue, { type QueueAction } from './DayQueue'

const ACCENT = '#8D1D2C'
const RUBY = '#9B2C2C'
const toDate = (s: string): Date => new Date(s.replace(' ', 'T'))
const fmtTime = (d: Date) => d.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })
const fmtDay = (d: Date) => d.toLocaleDateString('fr-BE', { weekday: 'short', day: '2-digit', month: 'short' })
const todayFR = () => new Date().toLocaleDateString('fr-BE', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' })
const initials = (n: string) => n.trim().split(/\s+/).slice(0, 2).map((x) => x[0]?.toUpperCase() ?? '').join('')

// Dates de clôture au format français long (« 3 août 2026 ») ou ISO — reparse pour filtrer par période.
const FR_MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']
function parseFrDate(s?: string): Date | null {
  if (!s) return null
  const t = s.trim()
  const iso = /^(\d{4})-(\d{2})-(\d{2})/.exec(t)
  if (iso) return new Date(Number(iso[1]), Number(iso[2]) - 1, Number(iso[3]))
  const m = /^(\d{1,2})\s+([A-Za-zÀ-ÿ]+)\.?\s+(\d{4})$/.exec(t)
  if (m) { const mi = FR_MONTHS.findIndex((x) => x === m[2].toLowerCase()); if (mi >= 0) return new Date(Number(m[3]), mi, Number(m[1])) }
  return null
}
const PERIODS: { key: string; label: string; days: number | null }[] = [
  { key: 'all', label: 'Toute la période', days: null },
  { key: '30', label: '30 derniers jours', days: 30 },
  { key: '90', label: '90 derniers jours', days: 90 },
  { key: '365', label: '12 derniers mois', days: 365 },
]
const fsel: React.CSSProperties = { fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", fontSize: '12.5px', color: '#3A3833', background: '#fff', border: '1px solid rgba(35,34,32,.14)', borderRadius: 9, padding: '7px 10px', cursor: 'pointer', maxWidth: 200 }

type View = 'candidates' | 'rendezvous' | 'messagerie' | 'analyse'

export default function Dashboard({ candidates, stages, unread, userName, campaigns = [], ready = true, reminders = [], priorityTiers = [], onOpenCandidate, onReminderDone, onPriorityAction, onQueueAction, onReminders, goto }: {
  candidates: Candidate[]; stages: Stage[]; unread: number; userName: string; campaigns?: Campaign[]; ready?: boolean
  reminders?: Reminder[]; priorityTiers?: PriorityTier[]
  onOpenCandidate: (idx: number) => void
  onReminderDone?: (id: number) => void
  onPriorityAction?: (kind: PriorityActionKind, candidate: string) => void
  /** Actions de la file du jour (e-mail, rendez-vous, arrêt, ouverture du dossier). */
  onQueueAction?: (kind: QueueAction, candidate: string) => void
  onReminders?: (rs: Reminder[]) => void
  goto: (v: View) => void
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

  // Rappels internes échus (ou du jour) : ce qu'il faut traiter maintenant. Le
  // serveur les renvoie déjà triés, les plus en retard d'abord.
  const dueReminders = useMemo(() => {
    const endOfDay = new Date(); endOfDay.setHours(23, 59, 59, 999)
    return reminders.filter((r) => toDate(r.dueAt).getTime() <= endOfDay.getTime()).slice(0, 6)
  }, [reminders])

  // --- Résumé du parcours candidat (filtrable : période / localisation / campagne) ---
  const [period, setPeriod] = useState('all')
  const [loc, setLoc] = useState('all')
  const [camp, setCamp] = useState('all')
  const locations = useMemo(() => [...new Set(candidates.map((c) => c.zone).filter(Boolean))].sort(), [candidates])

  const pDays = PERIODS.find((p) => p.key === period)?.days ?? null
  const stats = useHomeStats(candidates, stages, campaigns, pDays, loc, camp)
  // Tuile ouverte : routée par hash (#accueil/<tuile>) — le retour navigateur
  // referme la vue détaillée, les filtres restent en mémoire ici.
  const [tile, navTile] = useTileRoute()

  const Card = ({ big, label, tone, onClick }: { big: React.ReactNode; label: string; tone?: string; onClick?: () => void }) => (
    <button onClick={onClick} disabled={!onClick} style={{ flex: '1 1 150px', textAlign: 'left', background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '16px 18px', cursor: onClick ? 'pointer' : 'default', fontFamily: 'inherit', boxShadow: '0 1px 2px rgba(28,59,46,.04)' }}>
      <div style={{ fontSize: 28, fontWeight: 600, letterSpacing: '-.02em', color: tone ?? '#232220' }}>{big}</div>
      <div style={{ fontSize: '12px', color: '#8A847C', marginTop: 2 }}>{label}</div>
    </button>
  )

  if (tile) {
    return <TileDetail tile={tile} stats={stats} periodDays={pDays} candidates={candidates} campaigns={campaigns}
      onBack={() => navTile(null)} onOpenCandidate={onOpenCandidate} />
  }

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

      {/* ===== La file du jour : le travail d'aujourd'hui, avant les chiffres.
             Les indicateurs racontent le passé ; la file dit quoi faire. ===== */}
      {onQueueAction && onReminders && (
        <section style={{ marginBottom: 26 }}>
          <div style={{ marginBottom: 13 }}>
            <p style={{ fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, margin: 0 }}>Ma journée</p>
            <h2 style={{ fontSize: '19px', fontWeight: 400, letterSpacing: '-.01em', margin: '3px 0 0' }}>Rappels à traiter</h2>
          </div>
          <DayQueue reminders={reminders} candidates={candidates} stages={stages} priorityTiers={priorityTiers}
            onDone={(id) => onReminderDone?.(id)} onAction={onQueueAction} onReminders={onReminders} />
        </section>
      )}

      {/* ===== 6 tuiles analytiques (2 par ligne) — cliquables ===== */}
      <section style={{ marginBottom: 24 }}>
        <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap', marginBottom: 14 }}>
          <div>
            <p style={{ fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, margin: 0 }}>Vue d'ensemble</p>
            <h2 style={{ fontSize: '19px', fontWeight: 400, letterSpacing: '-.01em', margin: '3px 0 0' }}>Les 6 indicateurs du recrutement</h2>
          </div>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
            <select value={period} onChange={(e) => setPeriod(e.target.value)} style={fsel} title="Période">{PERIODS.map((p) => <option key={p.key} value={p.key}>{p.label}</option>)}</select>
            <select value={loc} onChange={(e) => setLoc(e.target.value)} style={fsel} title="Localisation souhaitée"><option value="all">Toutes localisations</option>{locations.map((l) => <option key={l} value={l}>{l}</option>)}</select>
            <select value={camp} onChange={(e) => setCamp(e.target.value)} style={fsel} title="Campagne d'origine"><option value="all">Toutes campagnes</option>{campaigns.map((c) => <option key={c.id} value={String(c.id)}>{c.name}</option>)}</select>
          </div>
        </div>
        <HomeTileGrid stats={stats} ready={ready} periodDays={pDays} onOpen={(k) => navTile(k)} />
      </section>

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

        {/* Actions requises — rappels internes d'abord (les plus en retard en
            tête, cf. tri du serveur), puis les blocages du parcours. */}
        <Panel title="🚨 Actions requises" count={actions.length + dueReminders.length}>
          {dueReminders.map((r) => {
            const idx = candidates.findIndex((c) => c.name === r.candidate)
            const late = new Date(r.dueAt.replace(' ', 'T')).getTime() < now
            return (
              // Ligne en <div> et non en <button> : elle contient déjà les
              // boutons (i) et « Fait », qu'on ne peut pas imbriquer.
              <div key={'rem-' + r.id} onClick={idx >= 0 ? () => onOpenCandidate(idx) : undefined} className="crm-menuitem"
                style={{ width: '100%', display: 'flex', alignItems: 'center', gap: 11, borderRadius: 10, padding: '8px', cursor: idx >= 0 ? 'pointer' : 'default' }}>
                <span style={{ flex: '0 0 auto', width: 30, height: 30, borderRadius: '50%', background: late ? '#FBEEEF' : '#F1ECE4', color: late ? RUBY : '#5C5950', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 13 }}>⏰</span>
                <span style={{ flex: 1, minWidth: 0 }}>
                  <span style={{ display: 'block', fontSize: '13.5px', fontWeight: 600, color: '#232220', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                    {r.candidate}{r.zone ? <span style={{ fontWeight: 400, color: '#8A847C' }}> · {r.zone}</span> : null}
                  </span>
                  <span style={{ display: 'block', fontSize: '11.5px', color: late ? RUBY : '#8A847C' }}>{r.reason} · {late ? 'en retard depuis ' : ''}{dueLabel(r.dueAt)}</span>
                </span>
                <span style={{ flex: '0 0 auto', display: 'inline-flex', alignItems: 'center', gap: 6 }}>
                  <PriorityBadge code={r.priority} tiers={priorityTiers} compact />
                  <PriorityInfo code={r.priority} tiers={priorityTiers}
                    onAction={onPriorityAction ? (k) => onPriorityAction(k, r.candidate) : undefined} />
                  {r.mailPending && <span title="L'e-mail de cette priorité n'a pas encore été envoyé — il sera proposé après l'appel" style={{ fontSize: '10.5px', fontWeight: 700, color: '#8A6215', background: '#FBF6EC', border: '1px solid rgba(158,113,35,.32)', borderRadius: 999, padding: '2px 8px', whiteSpace: 'nowrap' }}>✉ à envoyer</span>}
                  {onReminderDone && (
                    <button onClick={(e) => { e.stopPropagation(); onReminderDone(r.id) }}
                      title={r.mailPending ? "Marquer l'appel comme fait — l'e-mail de la priorité sera proposé ensuite" : 'Marquer ce rappel comme traité'}
                      style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#3A3833', borderRadius: 999, padding: '4px 11px', fontSize: '11px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>📞 Fait</button>
                  )}
                </span>
              </div>
            )
          })}
          {actions.length === 0 && dueReminders.length === 0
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
