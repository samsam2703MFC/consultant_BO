import { useEffect, useMemo, useState } from 'react'
import { listAppointments, type Appointment, type Campaign } from './api'
import { status, clamp, isConverted, isAbandoned, stopStage, type Candidate, type Stage } from './data'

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

export default function Dashboard({ candidates, stages, unread, userName, campaigns = [], onOpenCandidate, goto }: {
  candidates: Candidate[]; stages: Stage[]; unread: number; userName: string; campaigns?: Campaign[]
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

  // --- Résumé du parcours candidat (filtrable : période / localisation / campagne) ---
  const [period, setPeriod] = useState('all')
  const [loc, setLoc] = useState('all')
  const [camp, setCamp] = useState('all')
  const locations = useMemo(() => [...new Set(candidates.map((c) => c.zone).filter(Boolean))].sort(), [candidates])

  const sum = useMemo(() => {
    const pDays = PERIODS.find((p) => p.key === period)?.days ?? null
    const cutoff = pDays != null ? Date.now() - pDays * 86400000 : null
    const inPeriod = (dateStr?: string) => { if (cutoff == null) return true; const d = parseFrDate(dateStr); return d ? d.getTime() >= cutoff : false }
    const matchLC = (c: Candidate) => (loc === 'all' || c.zone === loc) && (camp === 'all' || String(c.campaignId ?? '') === camp)
    // Cohorte : candidats (localisation + campagne) créés dans la période.
    const cohort = candidates.map((c, i) => ({ c, i })).filter(({ c }) => matchLC(c) && inPeriod(c.createdAt))
    const total = cohort.length
    const active = cohort.filter(({ c }) => !c.closed).length
    const abandoned = cohort.filter(({ c }) => isAbandoned(c)).length
    const converted = cohort.filter(({ c }) => isConverted(c)).length
    // Funnel : par étape, candidats actifs à l'étape + abandons à l'étape.
    const funnel = stages.map((s, i) => ({
      label: s.name,
      active: cohort.filter(({ c }) => !c.closed && clamp(c.stageIdx, stages.length) === i).length,
      abandons: cohort.filter(({ c }) => isAbandoned(c) && stopStage(c) === i).length,
    }))
    const maxCol = Math.max(1, ...funnel.map((f) => f.active + f.abandons))
    const worst = funnel.reduce<{ label: string; abandons: number } | null>((b, f) => (f.abandons > 0 && (!b || f.abandons > b.abandons) ? f : b), null)
    // Abandons survenus dans la période (par date d'arrêt) : nombre, motifs, derniers arrêtés.
    const inWindow = candidates.map((c, i) => ({ c, i })).filter(({ c }) => matchLC(c) && isAbandoned(c) && inPeriod(c.closedDate))
    const byReason = new Map<string, number>()
    inWindow.forEach(({ c }) => { const r = c.closureReason || 'Non précisé'; byReason.set(r, (byReason.get(r) ?? 0) + 1) })
    const reasons = [...byReason.entries()].map(([label, value]) => ({ label, value })).sort((a, b) => b.value - a.value).slice(0, 5)
    const recent = [...inWindow].sort((a, b) => (parseFrDate(b.c.closedDate)?.getTime() ?? 0) - (parseFrDate(a.c.closedDate)?.getTime() ?? 0)).slice(0, 6)
    return { total, active, abandoned, converted, funnel, maxCol, worst, abandonCount: inWindow.length, reasons, recent }
  }, [candidates, stages, period, loc, camp])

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

      {/* ===== Résumé du parcours candidat (KPI, funnel, abandons) — filtrable ===== */}
      <section style={{ marginBottom: 24 }}>
        <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap', marginBottom: 14 }}>
          <div>
            <p style={{ fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, margin: 0 }}>Parcours candidat</p>
            <h2 style={{ fontSize: '19px', fontWeight: 400, letterSpacing: '-.01em', margin: '3px 0 0' }}>Santé du funnel</h2>
            <button onClick={() => goto('analyse')} title="Ouvrir l'analyse détaillée" style={{ marginTop: 9, display: 'inline-flex', alignItems: 'center', gap: 8, border: '1px solid rgba(141,29,44,.25)', background: '#fff', color: ACCENT, borderRadius: 999, padding: '7px 13px', fontSize: 12.5, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', transition: 'background .2s' }}>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"><path d="M3 3v18h18" /><rect x="7" y="12" width="3" height="5" /><rect x="12" y="8" width="3" height="9" /><rect x="17" y="5" width="3" height="12" /></svg>
              Analyse détaillée<span style={{ color: '#8A847C', fontWeight: 500 }}>· {sum.total ? Math.round(sum.converted / sum.total * 100) : 0}% conv.</span>
            </button>
          </div>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
            <select value={period} onChange={(e) => setPeriod(e.target.value)} style={fsel} title="Période">{PERIODS.map((p) => <option key={p.key} value={p.key}>{p.label}</option>)}</select>
            <select value={loc} onChange={(e) => setLoc(e.target.value)} style={fsel} title="Localisation souhaitée"><option value="all">Toutes localisations</option>{locations.map((l) => <option key={l} value={l}>{l}</option>)}</select>
            <select value={camp} onChange={(e) => setCamp(e.target.value)} style={fsel} title="Campagne d'origine"><option value="all">Toutes campagnes</option>{campaigns.map((c) => <option key={c.id} value={String(c.id)}>{c.name}</option>)}</select>
          </div>
        </div>

        <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap', marginBottom: 18 }}>
          <Card big={sum.total} label="candidats au total" onClick={() => goto('candidates')} />
          <Card big={sum.active} label="actifs dans le parcours" tone="#1A6629" onClick={() => goto('candidates')} />
          <Card big={sum.abandoned} label="arrêtés / abandonnés" tone={sum.abandoned ? RUBY : undefined} onClick={() => goto('analyse')} />
          <Card big={sum.converted} label="convertis" tone="#6b4420" onClick={() => goto('analyse')} />
        </div>

        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(320px, 1fr))', gap: 18 }}>
          {/* Funnel par étape : actifs + abandons, étape la plus à risque */}
          <Panel title="Funnel par étape" action={{ label: 'Analyse', on: () => goto('analyse') }}>
            {sum.total === 0 ? <Empty>Aucun candidat sur ces filtres.</Empty> : (
              <div style={{ display: 'flex', flexDirection: 'column', gap: 9, padding: '2px 2px 0' }}>
                {sum.funnel.map((f, i) => (
                  <div key={i}>
                    <div style={{ display: 'flex', justifyContent: 'space-between', gap: 10, marginBottom: 4 }}>
                      <span style={{ fontSize: '12.5px', color: '#3A3833', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{i + 1}. {f.label}</span>
                      <span style={{ fontSize: '12px', fontWeight: 600, color: '#232220', flex: '0 0 auto' }}>{f.active}{f.abandons ? <span style={{ color: RUBY }}> · {f.abandons} arrêt{f.abandons > 1 ? 's' : ''}</span> : null}</span>
                    </div>
                    <div style={{ height: 8, borderRadius: 999, background: '#F1ECE4', overflow: 'hidden', display: 'flex' }}>
                      <div style={{ height: '100%', width: (f.active / sum.maxCol * 100) + '%', background: '#3F5B4C', transition: 'width .35s ease' }} />
                      <div style={{ height: '100%', width: (f.abandons / sum.maxCol * 100) + '%', background: RUBY, transition: 'width .35s ease' }} />
                    </div>
                  </div>
                ))}
                <div style={{ display: 'flex', gap: 14, marginTop: 4, fontSize: '11px', color: '#8A847C' }}>
                  <span style={{ display: 'inline-flex', alignItems: 'center', gap: 5 }}><span style={{ width: 9, height: 9, borderRadius: 2, background: '#3F5B4C' }} />Actifs</span>
                  <span style={{ display: 'inline-flex', alignItems: 'center', gap: 5 }}><span style={{ width: 9, height: 9, borderRadius: 2, background: RUBY }} />Abandons</span>
                  {sum.worst && <span style={{ marginLeft: 'auto', color: RUBY, fontWeight: 600 }}>Plus forte perte : {sum.worst.label}</span>}
                </div>
              </div>
            )}
          </Panel>

          {/* Analyse rapide des abandons : nombre, raisons, derniers arrêtés (accès fiche) */}
          <Panel title={`Abandons${sum.abandonCount ? ` · ${sum.abandonCount}` : ''}`} action={{ label: 'Analyse', on: () => goto('analyse') }}>
            {sum.reasons.length > 0 && (
              <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6, margin: '0 2px 10px' }}>
                {sum.reasons.map((r) => <span key={r.label} style={{ fontSize: '11px', fontWeight: 600, background: '#FBEEEF', color: RUBY, border: '1px solid rgba(155,44,44,.2)', borderRadius: 999, padding: '3px 9px' }}>{r.label} · {r.value}</span>)}
              </div>
            )}
            {sum.recent.length === 0
              ? <Empty>Aucun arrêt sur la période.</Empty>
              : sum.recent.map(({ c, i }) => (
                <Row key={i} onClick={() => onOpenCandidate(i)}>
                  <span style={{ flex: '0 0 auto', width: 30, height: 30, borderRadius: '50%', background: '#FBEEEF', color: RUBY, display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 11, fontWeight: 600 }}>{initials(c.name)}</span>
                  <span style={{ flex: 1, minWidth: 0 }}>
                    <span style={{ display: 'block', fontSize: '13.5px', fontWeight: 600, color: '#232220', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{c.name}</span>
                    <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{c.closureReason || 'Arrêté'}{c.closedDate ? ` · ${c.closedDate}` : ''}</span>
                  </span>
                  <span style={{ flex: '0 0 auto', fontSize: '10.5px', fontWeight: 600, borderRadius: 999, padding: '2px 9px', background: '#F1ECE4', color: '#5C5950' }}>{stages[stopStage(c)]?.name}</span>
                </Row>
              ))}
          </Panel>
        </div>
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
