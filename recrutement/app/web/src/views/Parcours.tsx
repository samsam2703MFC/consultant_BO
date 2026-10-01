import { useEffect, useRef, useState } from 'react'
import { api, type Parcours as ParcoursData, type ParcoursStep, type ParcoursModule } from '../lib/api'
import { RUBY, INK, MUT, FNT, HAIR, PAPER } from '../lib/theme'
import FormModal from '../components/FormModal'
import type { Rdv } from '../lib/types'
import { useLang, useT, type Strings } from '../lib/i18n'

/**
 * Parcours candidat — les étapes viennent du back office (#4) et portent leurs
 * micro-modules (#5). Présenté comme un voyage : une tuile par étape, reliées
 * entre elles ; la tuile en cours rayonne (aura rubis), les étapes à venir
 * sont grisées avec leur cadenas. Le rétro-agenda (durée réglée dans le CRM)
 * situe chaque étape en semaines.
 */

const KIND_ICON: Record<string, string> = {
  documents: '📄', questionnaire: '📝', validation: '✅',
  taches: '🗒', investissement: '💶', formation: '🎓', autre: '🧩',
}

/* Icônes fines (trait 1.4, façon Lucide) qui racontent le voyage : une par
 * position, en boucle si le parcours compte plus d'étapes. */
const THIN = 1.4
const STEP_ICONS: React.ReactNode[] = [
  <><path d="M4 6h16v12H4z" /><path d="m4 7 8 6 8-6" /></>,                                          // dossier reçu
  <><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3 19.5 19.5 0 0 1-6-6 19.8 19.8 0 0 1-3-8.7A2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.7a2 2 0 0 1-.4 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.5 2.7.6a2 2 0 0 1 1.9 2.2Z" /></>, // échange tél.
  <><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><path d="M14 2v6h6" /><path d="M9 13h6M9 17h4" /></>, // dossier
  <><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" /><circle cx="9" cy="7" r="4" /><path d="M23 21v-2a4 4 0 0 0-3-3.87" /><path d="M16 3.13a4 4 0 0 1 0 7.75" /></>, // rencontre
  <><rect x="2" y="6" width="20" height="12" rx="2" /><circle cx="12" cy="12" r="2.6" /><path d="M6 12h.01M18 12h.01" /></>,       // financement
  <><path d="M12 19l7-7 3 3-7 7-3-3z" /><path d="M18 13l-1.5-7.5L2 2l3.5 14.5L13 18l5-5z" /><path d="M2 2l7.6 7.6" /><circle cx="11" cy="11" r="2" /></>, // signature
  <><path d="M2 20h20" /><path d="M4 20V8l8-5 8 5v12" /><path d="M9 20v-6h6v6" /></>,                 // travaux boutique
  <><path d="M4 22V4c5-3 9 3 14 0v12c-5 3-9-3-14 0" /></>,                                            // ouverture (drapeau)
]

const card: React.CSSProperties = {
  background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18,
  boxShadow: '0 1px 2px rgba(28,59,46,.04),0 6px 22px rgba(28,59,46,.05)',
}

/** Rétro-agenda : « Sem. 1 », « Sem. 2-3 »… d'après les durées cumulées. */
function weekLabels(steps: ParcoursStep[], T: Strings): (string | null)[] {
  let day = 0
  return steps.map((s) => {
    if (!s.durationDays) { return null }
    const from = Math.floor(day / 7) + 1
    day += s.durationDays
    const to = Math.ceil(day / 7)
    return T.week(from, to)
  })
}

export default function Parcours({ rdv = null }: { rdv?: Rdv | null }) {
  const [data, setData] = useState<ParcoursData | null>(null)
  const [open, setOpen] = useState<number | null>(null)
  const [loading, setLoading] = useState(true)
  // Cliquer une tuile fait défiler jusqu'au détail — mais pas au premier
  // affichage de la page, où l'étape active s'ouvre toute seule.
  const userClicked = useRef(false)
  const detailRef = useRef<HTMLDivElement | null>(null)
  useEffect(() => {
    if (open !== null && userClicked.current) {
      detailRef.current?.scrollIntoView({ behavior: 'smooth', block: 'nearest' })
    }
  }, [open])
  // Questionnaire ouvert : identifiant du formulaire posé par le micro-module.
  const [formId, setFormId] = useState<number | null>(null)
  const lang = useLang()
  const T = useT()

  // Relu à chaque changement de langue : noms d'étapes, documents et modules
  // arrivent traduits du serveur.
  useEffect(() => {
    let alive = true
    api.parcours()
      .then((d) => { if (!alive) return; setData(d); const a = d.steps.find((s) => s.state === 'active'); setOpen(a ? a.position : null) })
      .catch(() => { if (alive) setData({ ready: false, steps: [] }) })
      .finally(() => { if (alive) setLoading(false) })
    return () => { alive = false }
  }, [lang])

  // Après l'envoi d'un questionnaire, relire le parcours : la carte du module
  // passe à « Répondu » sans que le candidat ait à recharger la page.
  const refresh = () => { api.parcours().then(setData).catch(() => { /* on garde l'affichage courant */ }) }

  if (loading) return <main className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '32px 28px', color: MUT, fontSize: 14 }}>{T.loadingParcours}</main>
  if (!data || !data.ready || data.steps.length === 0) {
    return (
      <main className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '32px 28px 56px' }}>
        <div style={{ ...card, padding: '26px 26px 24px' }}>
          <h1 style={{ fontWeight: 400, fontSize: 22, letterSpacing: '-.01em', margin: '0 0 8px' }}>{T.yourParcours}</h1>
          <p style={{ fontSize: 14, lineHeight: 1.6, color: MUT, margin: 0 }}>
            {T.parcoursNotOpen}
          </p>
        </div>
      </main>
    )
  }

  const done = data.steps.filter((s) => s.state === 'done').length
  const pct = Math.round((done / data.steps.length) * 100)
  const weeks = weekLabels(data.steps, T)
  const totalDays = data.steps.reduce((n, s) => n + (s.durationDays ?? 0), 0)
  const opened = open !== null ? data.steps.find((s) => s.position === open) ?? null : null

  return (
    <main className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '36px 28px 56px' }}>
      <div style={{ marginBottom: 26 }}>
        <p style={{ fontSize: 11, letterSpacing: '.16em', textTransform: 'uppercase', color: FNT, fontWeight: 600, margin: 0 }}>{T.journeyKicker}</p>
        <h1 style={{ fontWeight: 400, fontSize: 28, letterSpacing: '-.02em', margin: '5px 0 0' }}>
          {T.stepsTitle(data.steps.length)}
          {totalDays > 0 && <span style={{ fontSize: 15, color: MUT }}>{T.aboutWeeks(Math.ceil(totalDays / 7))}</span>}
        </h1>
        {/* Jauge pleine largeur : une rangée à elle seule, alignée sur la grille
            des tuiles en dessous. */}
        <div style={{ display: 'flex', alignItems: 'center', gap: 12, marginTop: 14 }}>
          <div style={{ flex: 1, height: 8, borderRadius: 999, background: 'rgba(35,34,32,.09)', overflow: 'hidden' }}>
            <div style={{ width: pct + '%', height: '100%', borderRadius: 999, background: RUBY, transition: 'width .4s ease' }} />
          </div>
          <span style={{ fontSize: 12.5, fontWeight: 600, color: MUT, flex: '0 0 auto' }}>{T.doneCount(done, data.steps.length)}</span>
        </div>
        {data.closed && (
          <div style={{ marginTop: 14, background: '#FBEEEF', border: '1px solid rgba(155,44,44,.2)', borderRadius: 12, padding: '11px 14px', fontSize: 13, color: '#9B2C2C' }}>
            {T.closedBanner}
          </div>
        )}
      </div>

      {/* Rendez-vous fixé par le consultant : dans le langage visuel des tuiles
          du parcours (icône, aura rubis), pleine largeur au-dessus du voyage. */}
      {rdv && (
        <div style={{
          display: 'flex', alignItems: 'center', gap: 16, background: '#fff', borderRadius: 16,
          padding: '16px 18px', marginBottom: 18, flexWrap: 'wrap',
          border: '1px solid rgba(141,29,44,.45)',
          boxShadow: '0 0 0 3px rgba(141,29,44,.14), 0 10px 34px rgba(141,29,44,.18)',
        }}>
          <span style={{ width: 46, height: 46, flex: '0 0 auto', borderRadius: 14, background: RUBY, display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#fff" strokeWidth={THIN} strokeLinecap="round" strokeLinejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" /><path d="M16 2v4M8 2v4M3 10h18" /></svg>
          </span>
          <div style={{ flex: 1, minWidth: 220 }}>
            <div style={{ fontSize: 11, letterSpacing: '.16em', textTransform: 'uppercase', color: RUBY, fontWeight: 600 }}>{T.nextRdv}</div>
            <div style={{ fontSize: 16, fontWeight: 600, color: INK, marginTop: 3 }}>{rdv.when}</div>
            <div style={{ fontSize: 12.5, color: MUT, marginTop: 2 }}>
              {[rdv.type, rdv.location, rdv.host ? T.withHost(rdv.host) : ''].filter(Boolean).join(' · ')}
            </div>
          </div>
          {rdv.meetUrl && (
            <a href={rdv.meetUrl} target="_blank" rel="noreferrer"
              style={{ flex: '0 0 auto', background: RUBY, color: '#fff', borderRadius: 999, padding: '11px 20px', fontSize: 13, fontWeight: 600, textDecoration: 'none' }}>
              {T.joinVideoLong}
            </a>
          )}
        </div>
      )}

      {/* Le voyage : une tuile par étape. Grille à colonnes égales — toutes les
          tuiles ont la même largeur et les bords des rangées s'alignent. */}
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(150px, 1fr))', gap: 14, marginBottom: 26 }}>
        {data.steps.map((s, i) => (
          <StepTile key={s.position} step={s} icon={STEP_ICONS[i % STEP_ICONS.length]} week={weeks[i]}
            selected={open === s.position}
            onSelect={() => { if (s.state === 'locked') return; userClicked.current = true; setOpen(open === s.position ? null : s.position) }} />
        ))}
      </div>

      {opened && opened.state !== 'locked' && (
        <div ref={detailRef} style={{ scrollMarginTop: 82 }}>
          <StepDetail step={opened} onOpenForm={setFormId} />
        </div>
      )}

      {formId !== null && (
        <FormModal formId={formId} onClose={() => setFormId(null)} onSaved={refresh} />
      )}
    </main>
  )
}

/** Une tuile du voyage. En cours = aura rubis ; à venir = grisée + cadenas. */
function StepTile({ step, icon, week, selected, onSelect }: {
  step: ParcoursStep; icon: React.ReactNode; week: string | null
  selected: boolean; onSelect: () => void
}) {
  const locked = step.state === 'locked'
  const isDone = step.state === 'done'
  const active = step.state === 'active'
  const T = useT()
  return (
      <div
        role={locked ? undefined : 'button'}
        tabIndex={locked ? undefined : 0}
        onClick={onSelect}
        onKeyDown={(e) => { if (!locked && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); onSelect() } }}
        aria-disabled={locked}
        style={{
          position: 'relative', minHeight: 132, borderRadius: 16, padding: '16px 14px 13px',
          display: 'flex', flexDirection: 'column', alignItems: 'center', textAlign: 'center', gap: 8,
          cursor: locked ? 'default' : 'pointer', transition: 'transform .2s, box-shadow .25s',
          background: locked ? 'rgba(35,34,32,.035)' : '#fff',
          border: '1px solid ' + (active || selected ? 'rgba(141,29,44,.45)' : isDone ? 'rgba(26,102,41,.25)' : 'rgba(35,34,32,.1)'),
          // L'étape en cours rayonne : c'est là que le candidat doit regarder.
          boxShadow: active
            ? '0 0 0 3px rgba(141,29,44,.14), 0 10px 34px rgba(141,29,44,.22)'
            : selected ? '0 6px 22px rgba(28,59,46,.1)' : '0 1px 2px rgba(28,59,46,.05)',
          transform: active ? 'translateY(-2px)' : 'none',
          opacity: locked ? 0.62 : 1,
        }}>
        {/* Cadenas gris des étapes encore verrouillées, en haut à droite. */}
        {locked && (
          <span aria-label={T.lockedStep} style={{ position: 'absolute', top: 8, right: 9, color: FNT }}>
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={THIN} strokeLinecap="round" strokeLinejoin="round"><rect x="5" y="11" width="14" height="9" rx="2" /><path d="M8 11V8a4 4 0 0 1 8 0v3" /></svg>
          </span>
        )}
        {isDone && (
          <span aria-label={T.doneStep} style={{ position: 'absolute', top: 8, right: 9, color: '#1A6629' }}>
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round"><path d="M5 13l4 4L19 7" /></svg>
          </span>
        )}
        <span style={{
          width: 46, height: 46, borderRadius: 14, display: 'flex', alignItems: 'center', justifyContent: 'center',
          background: active ? RUBY : isDone ? '#E7F2EA' : 'rgba(35,34,32,.05)',
          color: active ? '#fff' : isDone ? '#1A6629' : locked ? FNT : INK,
        }}>
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={THIN} strokeLinecap="round" strokeLinejoin="round">{icon}</svg>
        </span>
        <span style={{ fontSize: 12.5, fontWeight: 600, color: locked ? MUT : INK, lineHeight: 1.3 }}>{step.name}</span>
        <span style={{ marginTop: 'auto', fontSize: 10.5, fontWeight: 600, letterSpacing: '.06em', color: active ? RUBY : isDone ? '#1A6629' : FNT }}>
          {week ?? T.stepN(step.position + 1)}
          {active && step.missingRequired > 0 && <span>{T.docsShort(step.missingRequired)}</span>}
        </span>
      </div>
  )
}

/** Détail de l'étape sélectionnée : documents, annexes, micro-modules. */
function StepDetail({ step, onOpenForm }: { step: ParcoursStep; onOpenForm: (formId: number) => void }) {
  const T = useT()
  return (
    <section style={{ ...card, borderColor: step.state === 'active' ? 'rgba(141,29,44,.28)' : 'rgba(35,34,32,.1)', animation: 'laUp .3s ease both' }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '16px 20px', borderBottom: '1px solid ' + HAIR }}>
        <span style={{ fontSize: 15.5, fontWeight: 600, color: INK, flex: 1, minWidth: 0 }}>{step.name}</span>
        {step.durationDays != null && (
          <span style={{ fontSize: 11.5, color: MUT, flex: '0 0 auto' }}>{T.duration(step.durationDays)}</span>
        )}
        <span style={{ flex: '0 0 auto', fontSize: 11.5, fontWeight: 600, color: step.state === 'done' ? '#1A6629' : RUBY, borderRadius: 999, padding: '4px 11px', background: step.state === 'done' ? '#E7F2EA' : '#F9EEF0' }}>
          {step.state === 'done' ? T.stDone : T.stCurrent}
        </span>
      </div>
      <div style={{ padding: '16px 20px 20px', display: 'flex', flexDirection: 'column', gap: 18 }}>
        {step.documents.length > 0 && (
          <div>
            <SubTitle>{T.docsToProvide}</SubTitle>
            <div style={{ display: 'flex', flexDirection: 'column', gap: 7 }}>
              {step.documents.map((d) => (
                <div key={d.name} style={{ display: 'flex', alignItems: 'center', gap: 10, fontSize: 13.5, color: INK }}>
                  <span style={{
                    width: 20, height: 20, flex: '0 0 auto', borderRadius: '50%', display: 'flex', alignItems: 'center', justifyContent: 'center',
                    background: d.received ? '#E7F2EA' : 'rgba(35,34,32,.06)', color: d.received ? '#1A6629' : FNT, fontSize: 11,
                  }}>{d.received ? '✓' : '·'}</span>
                  <span style={{ flex: 1, minWidth: 0, color: d.received ? MUT : INK }}>{d.name}</span>
                  {/* Colonne de largeur fixe : « REQUIS » / « VERPLICHT » / « Reçu »
                      n'ont pas la même longueur, les pastilles restent pourtant
                      alignées d'une ligne à l'autre (règle d'UI du client). */}
                  <span style={{ width: 92, flex: '0 0 auto', display: 'flex', justifyContent: 'flex-end' }}>
                    {d.required && !d.received && <span style={{ fontSize: 10.5, fontWeight: 700, color: RUBY, background: '#F9EEF0', borderRadius: 999, padding: '2px 8px' }}>{T.requiredTag}</span>}
                    {d.received && <span style={{ fontSize: 11.5, color: '#1A6629', fontWeight: 600 }}>{T.received}</span>}
                  </span>
                </div>
              ))}
            </div>
          </div>
        )}

        {step.annexes.length > 0 && (
          <div>
            <SubTitle>{T.docsAvailable}</SubTitle>
            <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8 }}>
              {step.annexes.map((a) => (
                <span key={a.id} style={{ display: 'inline-flex', alignItems: 'center', gap: 7, background: PAPER, border: '1px solid ' + HAIR, borderRadius: 10, padding: '8px 12px', fontSize: 12.5, color: INK }}>
                  📎 {a.name}
                </span>
              ))}
            </div>
          </div>
        )}

        {step.modules.length > 0 && (
          <div>
            <SubTitle>{T.yourModules}</SubTitle>
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(230px, 1fr))', gap: 10 }}>
              {step.modules.map((m) => <ModuleCard key={m.id} m={m} onOpenForm={onOpenForm} />)}
            </div>
          </div>
        )}

        {step.documents.length === 0 && step.annexes.length === 0 && step.modules.length === 0 && (
          <p style={{ fontSize: 13, color: MUT, margin: 0 }}>{T.nothingToDo}</p>
        )}
      </div>
    </section>
  )
}

/** Carte d'un micro-module. Le questionnaire s'ouvre ; les autres types
 *  affichent leur état en attendant leur écran métier. */
function ModuleCard({ m, onOpenForm }: { m: ParcoursModule; onOpenForm: (formId: number) => void }) {
  const cfgFormId = Number((m.config as { formId?: number } | null)?.formId ?? 0)
  const openable = m.available && m.moduleKey === 'questionnaire' && cfgFormId > 0
  const answered = !!m.answeredAt
  const T = useT()
  return (
    <div
      role={openable ? 'button' : undefined}
      tabIndex={openable ? 0 : undefined}
      onClick={openable ? () => onOpenForm(cfgFormId) : undefined}
      onKeyDown={openable ? (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); onOpenForm(cfgFormId) } } : undefined}
      style={{
        border: '1px solid ' + (m.available ? 'rgba(35,34,32,.12)' : HAIR), borderRadius: 14, padding: '13px 15px',
        background: m.available ? '#fff' : 'rgba(35,34,32,.03)', opacity: m.available ? 1 : 0.6,
        display: 'flex', flexDirection: 'column', gap: 6, minHeight: 84,
        cursor: openable ? 'pointer' : 'default',
      }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
        <span style={{ fontSize: 17 }}>{KIND_ICON[m.moduleKey] ?? '🧩'}</span>
        <span style={{ fontSize: 13.5, fontWeight: 600, color: INK, flex: 1, minWidth: 0 }}>{m.title}</span>
        {m.required && <span style={{ fontSize: 10, fontWeight: 700, color: RUBY, background: '#F9EEF0', borderRadius: 999, padding: '1px 7px' }}>{T.requiredTag}</span>}
      </div>
      {m.subtitle && <div style={{ fontSize: 12, color: MUT, lineHeight: 1.45 }}>{m.subtitle}</div>}
      <div style={{ marginTop: 'auto', fontSize: 11.5, fontWeight: 600, color: answered ? '#1A6629' : m.available ? RUBY : FNT }}>
        {!m.available ? T.modLocked
          : answered ? T.modAnswered
          : openable ? T.modAnswer
          : T.modAvailable}
      </div>
    </div>
  )
}

function SubTitle({ children }: { children: React.ReactNode }) {
  return <div style={{ fontSize: 11, letterSpacing: '.14em', textTransform: 'uppercase', color: FNT, fontWeight: 600, marginBottom: 10 }}>{children}</div>
}
