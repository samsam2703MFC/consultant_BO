import { useEffect, useMemo, useState } from 'react'
import { listAppointments, type Appointment, type Campaign, type Reminder } from './api'
import { dueLabel } from './Priority'
import { status, clamp, type Candidate, type Stage } from './data'
import { HomeTileGrid, TileDetail, useTileRoute, useHomeStats } from './HomeTiles'

const ACCENT = '#8D1D2C'
const RUBY = '#9B2C2C'
const toDate = (s: string): Date => new Date(s.replace(' ', 'T'))
const fmtTime = (d: Date) => d.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })
const fmtDay = (d: Date) => d.toLocaleDateString('fr-BE', { weekday: 'short', day: '2-digit', month: 'short' })
const todayFR = () => new Date().toLocaleDateString('fr-BE', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' })
const initials = (n: string) => n.trim().split(/\s+/).slice(0, 2).map((x) => x[0]?.toUpperCase() ?? '').join('')
const quandMs = (v?: string | null): number => {
  const brut = (v ?? '').trim()
  if (!brut) return NaN
  return new Date(brut.replace(' ', 'T')).getTime()
}
/** « il y a 3 h » — la durée d'attente d'un lead, en clair. */
const ilYa = (t: number, now: number): string => {
  const min = Math.max(0, Math.floor((now - t) / 60000))
  if (min < 1) return "à l'instant"
  if (min < 60) return `il y a ${min} min`
  const h = Math.floor(min / 60)
  if (h < 24) return `il y a ${h} h`
  const j = Math.floor(h / 24)
  return `il y a ${j} jour${j > 1 ? 's' : ''}`
}

/* --- Nouveau lead à appeler -------------------------------------------------
 * Un lead de campagne (page franchise, Facebook, Instagram) arrive à l'étape 1
 * sans rappel : rien ne le listait nulle part, et dans le Parcours il coulait
 * en bas, sous les dossiers qu'on travaille. Il n'attend pourtant qu'un appel.
 * La file est DÉDUITE, jamais saisie — elle se vide d'elle-même au premier
 * geste du consultant : appel consigné, note, e-mail d'étape, rendez-vous,
 * étape validée, rappel posé, arrêt. */
const NOUVEAU_JOURS = 30
/** Ce que la création elle-même écrit autour de l'arrivée (accusé, langue…)
 *  n'est pas un geste du consultant. */
const MARGE_ARRIVEE_MS = 5 * 60 * 1000
function estNouveauLead(c: Candidate, avecRappel: Set<string>, now: number): boolean {
  if (c.closed || c.autoArchived || c.stageIdx !== 0) return false
  // L'heure de sa dernière arrivée par lui-même (page franchise, Meta) : posée
  // à la création ET quand un dossier suivi refait une demande — il revient
  // alors dans la file. Fiches d'avant cette date : la création, si la fiche
  // est arrivée d'elle-même (une fiche encodée au CRM porte son auteur
  // `created_by` et le drapeau `manual`).
  const arrive = quandMs(c.leadAt)
    || (c.manual || (c.createdBy ?? '').trim() ? NaN : quandMs(c.createdAt))
  if (!Number.isFinite(arrive) || now - arrive > NOUVEAU_JOURS * 86400000) return false
  if (avecRappel.has(c.name)) return false
  // Le moindre mouvement après l'arrivée le sort de la file.
  const bouge = Math.max(quandMs(c.lastActivityAt) || 0, quandMs(c.stageChangedAt) || 0)
  return !(bouge > arrive + MARGE_ARRIVEE_MS)
}
/** D'où il vient : la plateforme Meta, sinon la page franchise (qui ne pose pas de source). */
const origineLead = (c: Candidate): string => (c.source ?? '').trim() || 'Page franchise'
const NOUVEAUX_MAX = 8

const PERIODS: { key: string; label: string; days: number | null }[] = [
  { key: 'all', label: 'Toute la période', days: null },
  { key: '30', label: '30 derniers jours', days: 30 },
  { key: '90', label: '90 derniers jours', days: 90 },
  { key: '365', label: '12 derniers mois', days: 365 },
]
const fsel: React.CSSProperties = { fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", fontSize: '12.5px', color: '#3A3833', background: '#fff', border: '1px solid rgba(35,34,32,.14)', borderRadius: 9, padding: '7px 10px', cursor: 'pointer', maxWidth: 200 }

type View = 'parcours' | 'rendezvous' | 'messagerie' | 'analyse'

export default function Dashboard({ candidates, stages, unread, userName, reminders = [], onOpenCandidate, onReminderDone, goto }: {
  candidates: Candidate[]; stages: Stage[]; unread: number; userName: string
  reminders?: Reminder[]
  onOpenCandidate: (idx: number) => void
  onReminderDone?: (id: number) => void
  /** Actions de la file du jour (e-mail, rendez-vous, arrêt, ouverture du dossier). */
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
  // Nouveaux leads à appeler — le plus ancien en tête : c'est lui qui attend
  // depuis le plus longtemps. Un rappel ouvert, quel qu'il soit, l'en retire
  // (`reminders` = la file des rappels ouverts, la même que ci-dessous).
  const nouveaux = useMemo(() => {
    const t = Date.now()
    const avecRappel = new Set(reminders.map((r) => r.candidate))
    return candidates
      .map((c, i) => ({ c, i, arrive: quandMs(c.createdAt) }))
      .filter(({ c }) => estNouveauLead(c, avecRappel, t))
      .sort((a, b) => a.arrive - b.arrive)
  }, [candidates, reminders])
  // Actions requises : candidats en attente sur une étape bloquante, ou sans
  // e-mail — hors nouveaux leads, déjà listés en tête (une ligne par dossier).
  const actions = useMemo(() => {
    const deja = new Set(nouveaux.map((n) => n.i))
    return openCandidates
      .map((c) => ({ c, i: candidates.indexOf(c) }))
      .filter(({ c, i }) => {
        if (deja.has(i)) return false
        const stg = stages[clamp(c.stageIdx, stages.length)]
        return (c.waiting && stg?.blocking) || !c.email
      })
  }, [candidates, stages, nouveaux])

  const waitingCount = openCandidates.filter((c) => c.waiting && stages[clamp(c.stageIdx, stages.length)]?.blocking).length

  // Rappels internes échus (ou du jour) : ce qu'il faut traiter maintenant. Le
  // serveur les renvoie déjà triés, les plus en retard d'abord.
  const dueReminders = useMemo(() => {
    const endOfDay = new Date(); endOfDay.setHours(23, 59, 59, 999)
    return reminders.filter((r) => toDate(r.dueAt).getTime() <= endOfDay.getTime()).slice(0, 6)
  }, [reminders])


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
        <Card big={openCandidates.length} label="candidats en cours" onClick={() => goto('parcours')} />
        <Card big={waitingCount} label="en attente d'action" tone={waitingCount ? ACCENT : undefined} onClick={() => goto('parcours')} />
        <Card big={today.length} label="RDV aujourd'hui" onClick={() => goto('rendezvous')} />
        <Card big={unread} label="e-mails non lus" tone={unread ? '#E38A3C' : undefined} onClick={() => goto('messagerie')} />
      </div>

      {/* « Ma journée / Rappels à traiter » vivait ici : une file de traitement
          au clavier, avec sa propre fiche de contact et ses propres verbes
          (traité, plus tard, replanifier, hors course). Retirée à la demande du
          métier — elle doublait le travail fait depuis le Parcours (colonne
          Rappel, triable) et depuis la fiche, où les mêmes gestes vivent
          désormais. Les rappels échus restent listés dans « Actions requises »
          plus bas. */}

      {/* Les six indicateurs ont déménagé dans Analyse : l'Accueil ne répond
          plus qu'à « qu'est-ce que je fais aujourd'hui ? ». */}

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(320px, 1fr))', gap: 18 }}>
        {/* Actions requises — nouveaux leads d'abord (personne ne les a encore
            appelés), puis les rappels internes (les plus en retard en tête,
            cf. tri du serveur), puis les blocages du parcours. */}
        <Panel title="🚨 Actions requises" count={nouveaux.length + actions.length + dueReminders.length}>
          {nouveaux.slice(0, NOUVEAUX_MAX).map(({ c, i, arrive }) => (
            // <div> et non <button> : la ligne contient le bouton « Traiter ».
            <div key={'new-' + i} onClick={() => onOpenCandidate(i)} className="crm-menuitem"
              style={{ width: '100%', display: 'flex', alignItems: 'center', gap: 11, borderRadius: 10, padding: '8px', cursor: 'pointer' }}>
              {/* Badge dans SA colonne de largeur fixe (règle d'interface) :
                  les noms restent alignés d'une ligne à l'autre. */}
              <span style={{ flex: '0 0 auto', width: 66, boxSizing: 'border-box', textAlign: 'center', fontSize: '10.5px', fontWeight: 700, background: '#FBEEEF', color: RUBY, borderRadius: 999, padding: '3px 0' }}>Nouveau</span>
              <span style={{ flex: 1, minWidth: 0 }}>
                <span style={{ display: 'block', fontSize: '13.5px', fontWeight: 600, color: '#232220', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                  {c.name}{c.zone ? <span style={{ fontWeight: 400, color: '#8A847C' }}> · {c.zone}</span> : null}
                </span>
                <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                  {origineLead(c)} · arrivé {ilYa(arrive, now)}
                </span>
              </span>
              {/* Même geste que pour un rappel : la fiche, où l'appel se
                  consigne avec son issue — c'est lui qui sort le lead d'ici. */}
              <button onClick={(e) => { e.stopPropagation(); onOpenCandidate(i) }}
                title="Ouvrir la fiche pour appeler ce nouveau lead et consigner l'appel."
                style={{ flex: '0 0 auto', border: '1px solid ' + ACCENT, background: ACCENT, color: '#fff', borderRadius: 999, padding: '5px 12px', fontSize: '11px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>📞 Traiter</button>
            </div>
          ))}
          {/* Les plus anciens d'abord, les autres attendent leur tour : ils
              remontent à mesure que la file se vide (le compteur les inclut). */}
          {nouveaux.length > NOUVEAUX_MAX && (
            <div style={{ fontSize: '11.5px', color: '#8A847C', padding: '2px 8px 6px' }}>
              … et {nouveaux.length - NOUVEAUX_MAX} {nouveaux.length - NOUVEAUX_MAX > 1 ? 'autres nouveaux leads, plus récents' : 'autre nouveau lead, plus récent'}.
            </div>
          )}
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
                  {/* Un rappel se solde par une ACTION, pas par une croix.
                      « Fait » seul laissait cocher sans avoir appelé
                      personne : le dossier sortait de la liste sans trace et
                      sans prochain geste. « Traiter » ouvre la fiche, là où
                      l'appel se consigne avec son issue et où une relance
                      repose un rappel. Le tic reste possible, en retrait,
                      pour le cas où il n'y a réellement rien à faire. */}
                  {idx >= 0 && (
                    <button onClick={(e) => { e.stopPropagation(); onOpenCandidate(idx) }}
                      title="Ouvrir la fiche pour traiter ce rappel : appel, e-mail, rendez-vous."
                      style={{ border: '1px solid ' + ACCENT, background: ACCENT, color: '#fff', borderRadius: 999, padding: '5px 12px', fontSize: '11px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>📞 Traiter</button>
                  )}
                  {onReminderDone && (
                    <button onClick={(e) => { e.stopPropagation(); onReminderDone(r.id) }}
                      title="Rien à faire : refermer ce rappel sans action."
                      style={{ border: 'none', background: 'none', color: '#8A847C', padding: '4px 6px', fontSize: '11px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap', textDecoration: 'underline' }}>rien à faire</button>
                  )}
                </span>
              </div>
            )
          })}
          {actions.length === 0 && dueReminders.length === 0 && nouveaux.length === 0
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

        {/* UN panneau de rendez-vous : ceux du jour en tête, puis les
            suivants. Deux panneaux pour la même liste coupée en deux, c'était
            un de trop. */}
        <Panel title="🗓 Rendez-vous" count={today.length || undefined} action={{ label: 'Agenda', on: () => goto('rendezvous') }}>
          {today.length === 0 && upcoming.length === 0
            ? <Empty>Aucun rendez-vous à venir.</Empty>
            : [...today, ...upcoming].map((a) => {
              const auj = a.startsAt.slice(0, 10) === todayKey
              return (
                <Row key={a.id} onClick={() => goto('rendezvous')}>
                  <span style={{ flex: '0 0 auto', textAlign: 'center', minWidth: 58 }}>
                    <span style={{ display: 'block', fontSize: '11px', color: auj ? ACCENT : '#8A847C', fontWeight: auj ? 700 : 400, textTransform: 'capitalize' }}>{auj ? "Aujourd'hui" : fmtDay(toDate(a.startsAt))}</span>
                    <span style={{ display: 'block', fontSize: '12.5px', fontWeight: 600, color: ACCENT }}>{fmtTime(toDate(a.startsAt))}</span>
                  </span>
                  <span style={{ flex: 1, minWidth: 0 }}>
                    <span style={{ display: 'block', fontSize: '13.5px', fontWeight: 600, color: '#232220', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{a.title}</span>
                    {(a.prospect || a.location) && <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{[a.prospect, a.location].filter(Boolean).join(' · ')}</span>}
                  </span>
                </Row>
              )
            })}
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

/**
 * Les six indicateurs du recrutement (tuiles cliquables + vue détaillée).
 * Vivaient sur l'Accueil ; ils ouvrent désormais l'écran Analyse, où l'on
 * vient justement pour les chiffres. La vue détaillée remplace l'écran
 * (enfants compris) et se referme avec le retour navigateur.
 */
export function Indicateurs({ candidates, stages, campaigns = [], ready = true, onOpenCandidate, children }: {
  candidates: Candidate[]; stages: Stage[]; campaigns?: Campaign[]; ready?: boolean
  onOpenCandidate: (idx: number) => void
  children?: React.ReactNode
}) {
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

  if (tile) {
    return <TileDetail tile={tile} stats={stats} periodDays={pDays} candidates={candidates} campaigns={campaigns}
      onBack={() => navTile(null)} onOpenCandidate={onOpenCandidate} />
  }
  return (
    <>
      <section style={{ marginBottom: 24 }}>
        <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap', marginBottom: 14 }}>
          <div>
            <p style={{ fontSize: '11px', letterSpacing: '.22em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, margin: '0 0 10px' }}>Pilotage</p>
            <h1 style={{ fontWeight: 400, fontSize: '32px', lineHeight: 1.1, letterSpacing: '-.02em', margin: 0 }}>Analyse</h1>
            <p style={{ fontSize: '14px', color: '#8A847C', margin: '8px 0 0' }}>Les six indicateurs du recrutement — cliquez une tuile pour le détail.</p>
          </div>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
            <select value={period} onChange={(e) => setPeriod(e.target.value)} style={fsel} title="Période">{PERIODS.map((p) => <option key={p.key} value={p.key}>{p.label}</option>)}</select>
            <select value={loc} onChange={(e) => setLoc(e.target.value)} style={fsel} title="Localisation souhaitée"><option value="all">Toutes localisations</option>{locations.map((l) => <option key={l} value={l}>{l}</option>)}</select>
            <select value={camp} onChange={(e) => setCamp(e.target.value)} style={fsel} title="Campagne d'origine"><option value="all">Toutes campagnes</option>{campaigns.map((c) => <option key={c.id} value={String(c.id)}>{c.name}</option>)}</select>
          </div>
        </div>
        <HomeTileGrid stats={stats} ready={ready} periodDays={pDays} onOpen={(k) => navTile(k)} />
      </section>

      {children}
    </>
  )
}
