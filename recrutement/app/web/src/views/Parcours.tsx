import { useEffect, useState } from 'react'
import { api, type Parcours as ParcoursData, type ParcoursStep, type ParcoursModule } from '../lib/api'
import { RUBY, INK, MUT, FNT, HAIR, PAPER } from '../lib/theme'
import { Check, Lock } from '../components/Icons'
import FormModal from '../components/FormModal'

/**
 * Parcours candidat — les étapes viennent du back office (#4) et portent leurs
 * micro-modules (#5). Règles d'accès :
 *   · étape non atteinte → grisée et verrouillée (inaccessible)
 *   · étape atteinte     → disponible, ses modules s'ouvrent
 *   · étape passée       → terminée
 * Chaque micro-module a son propre développement : ici on affiche sa carte,
 * son état (disponible/verrouillé) et son point d'entrée.
 */

const KIND_ICON: Record<string, string> = {
  documents: '📄', questionnaire: '📝', validation: '✅',
  taches: '🗒', investissement: '💶', formation: '🎓', autre: '🧩',
}

const card: React.CSSProperties = {
  background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18,
  boxShadow: '0 1px 2px rgba(28,59,46,.04),0 6px 22px rgba(28,59,46,.05)',
}

export default function Parcours() {
  const [data, setData] = useState<ParcoursData | null>(null)
  const [open, setOpen] = useState<number | null>(null)
  const [loading, setLoading] = useState(true)
  // Questionnaire ouvert : identifiant du formulaire posé par le micro-module.
  const [formId, setFormId] = useState<number | null>(null)

  useEffect(() => {
    let alive = true
    api.parcours()
      .then((d) => { if (!alive) return; setData(d); const a = d.steps.find((s) => s.state === 'active'); setOpen(a ? a.position : null) })
      .catch(() => { if (alive) setData({ ready: false, steps: [] }) })
      .finally(() => { if (alive) setLoading(false) })
    return () => { alive = false }
  }, [])

  // Après l'envoi d'un questionnaire, relire le parcours : la carte du module
  // passe à « Répondu » sans que le candidat ait à recharger la page.
  const refresh = () => { api.parcours().then(setData).catch(() => { /* on garde l'affichage courant */ }) }

  if (loading) return <div style={{ color: MUT, fontSize: 14, padding: '28px 2px' }}>Chargement de votre parcours…</div>
  if (!data || !data.ready || data.steps.length === 0) {
    return (
      <div style={{ ...card, padding: '26px 26px 24px' }}>
        <h1 style={{ fontWeight: 400, fontSize: 22, letterSpacing: '-.01em', margin: '0 0 8px' }}>Votre parcours</h1>
        <p style={{ fontSize: 14, lineHeight: 1.6, color: MUT, margin: 0 }}>
          Votre parcours n'est pas encore ouvert. Il apparaîtra ici dès que votre dossier sera pris en charge par notre équipe.
        </p>
      </div>
    )
  }

  const done = data.steps.filter((s) => s.state === 'done').length
  const pct = Math.round((done / data.steps.length) * 100)

  return (
    <div>
      <div style={{ marginBottom: 22 }}>
        <p style={{ fontSize: 11, letterSpacing: '.16em', textTransform: 'uppercase', color: FNT, fontWeight: 600, margin: 0 }}>Votre progression</p>
        <h1 style={{ fontWeight: 400, fontSize: 28, letterSpacing: '-.02em', margin: '5px 0 0' }}>
          Parcours en {data.steps.length} étapes
        </h1>
        <div style={{ display: 'flex', alignItems: 'center', gap: 12, marginTop: 14 }}>
          <div style={{ flex: 1, height: 8, borderRadius: 999, background: 'rgba(35,34,32,.09)', overflow: 'hidden' }}>
            <div style={{ width: pct + '%', height: '100%', borderRadius: 999, background: RUBY, transition: 'width .4s ease' }} />
          </div>
          <span style={{ fontSize: 12.5, fontWeight: 600, color: MUT, flex: '0 0 auto' }}>{done}/{data.steps.length} terminées</span>
        </div>
        {data.closed && (
          <div style={{ marginTop: 14, background: '#FBEEEF', border: '1px solid rgba(155,44,44,.2)', borderRadius: 12, padding: '11px 14px', fontSize: 13, color: '#9B2C2C' }}>
            Votre parcours est actuellement clôturé. Contactez votre conseiller pour toute question.
          </div>
        )}
      </div>

      <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
        {data.steps.map((s) => (
          <StepCard key={s.position} step={s} open={open === s.position}
            onToggle={() => setOpen(open === s.position ? null : s.position)}
            onOpenForm={setFormId} />
        ))}
      </div>

      {formId !== null && (
        <FormModal formId={formId} onClose={() => setFormId(null)} onSaved={refresh} />
      )}
    </div>
  )
}

function StepCard({ step, open, onToggle, onOpenForm }: { step: ParcoursStep; open: boolean; onToggle: () => void; onOpenForm: (formId: number) => void }) {
  const locked = step.state === 'locked'
  const isDone = step.state === 'done'
  const tone = isDone ? '#1A6629' : locked ? FNT : RUBY
  const canOpen = !locked && (step.documents.length > 0 || step.annexes.length > 0 || step.modules.length > 0)

  return (
    <section style={{ ...card, opacity: locked ? 0.62 : 1, borderColor: !locked && !isDone ? 'rgba(141,29,44,.28)' : 'rgba(35,34,32,.1)' }}>
      <div
        role={canOpen ? 'button' : undefined}
        tabIndex={canOpen ? 0 : undefined}
        onClick={() => canOpen && onToggle()}
        onKeyDown={(e) => { if (canOpen && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); onToggle() } }}
        style={{ display: 'flex', alignItems: 'center', gap: 15, padding: '17px 20px', cursor: canOpen ? 'pointer' : 'default' }}
        aria-disabled={locked}
      >
        <span style={{
          width: 38, height: 38, flex: '0 0 auto', borderRadius: '50%', display: 'flex', alignItems: 'center', justifyContent: 'center',
          background: isDone ? '#E7F2EA' : locked ? 'rgba(35,34,32,.06)' : RUBY,
          color: isDone ? '#1A6629' : locked ? FNT : '#fff', fontWeight: 600, fontSize: 14,
        }}>
          {isDone ? <Check /> : locked ? <Lock /> : step.position + 1}
        </span>
        <div style={{ flex: 1, minWidth: 0 }}>
          <div style={{ fontSize: 15.5, fontWeight: 600, color: locked ? MUT : INK, letterSpacing: '-.01em' }}>{step.name}</div>
          <div style={{ fontSize: 12, color: MUT, marginTop: 3 }}>
            {isDone ? 'Étape terminée' : locked ? 'À débloquer — étape suivante de votre parcours' : 'Étape en cours'}
            {!locked && step.missingRequired > 0 && (
              <span style={{ color: RUBY, fontWeight: 600 }}> · {step.missingRequired} document{step.missingRequired > 1 ? 's' : ''} à fournir</span>
            )}
            {!locked && step.modules.length > 0 && <span> · {step.modules.length} module{step.modules.length > 1 ? 's' : ''}</span>}
          </div>
        </div>
        <span style={{ flex: '0 0 auto', fontSize: 11.5, fontWeight: 600, color: tone, borderRadius: 999, padding: '4px 11px', background: isDone ? '#E7F2EA' : locked ? 'rgba(35,34,32,.05)' : '#F9EEF0' }}>
          {isDone ? 'Terminée' : locked ? 'Verrouillée' : 'En cours'}
        </span>
        {canOpen && <span style={{ flex: '0 0 auto', color: FNT, fontSize: 13, transform: open ? 'rotate(90deg)' : 'none', transition: 'transform .15s' }}>▸</span>}
      </div>

      {open && !locked && (
        <div style={{ borderTop: '1px solid ' + HAIR, padding: '16px 20px 20px', display: 'flex', flexDirection: 'column', gap: 18 }}>
          {step.documents.length > 0 && (
            <div>
              <SubTitle>Documents à fournir</SubTitle>
              <div style={{ display: 'flex', flexDirection: 'column', gap: 7 }}>
                {step.documents.map((d) => (
                  <div key={d.name} style={{ display: 'flex', alignItems: 'center', gap: 10, fontSize: 13.5, color: INK }}>
                    <span style={{
                      width: 20, height: 20, flex: '0 0 auto', borderRadius: '50%', display: 'flex', alignItems: 'center', justifyContent: 'center',
                      background: d.received ? '#E7F2EA' : 'rgba(35,34,32,.06)', color: d.received ? '#1A6629' : FNT, fontSize: 11,
                    }}>{d.received ? '✓' : '·'}</span>
                    <span style={{ flex: 1, minWidth: 0, color: d.received ? MUT : INK }}>{d.name}</span>
                    {d.required && !d.received && <span style={{ fontSize: 10.5, fontWeight: 700, color: RUBY, background: '#F9EEF0', borderRadius: 999, padding: '2px 8px' }}>REQUIS</span>}
                    {d.received && <span style={{ fontSize: 11.5, color: '#1A6629', fontWeight: 600 }}>Reçu</span>}
                  </div>
                ))}
              </div>
            </div>
          )}

          {step.annexes.length > 0 && (
            <div>
              <SubTitle>Documents mis à votre disposition</SubTitle>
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
              <SubTitle>Vos modules</SubTitle>
              <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(230px, 1fr))', gap: 10 }}>
                {step.modules.map((m) => <ModuleCard key={m.id} m={m} onOpenForm={onOpenForm} />)}
              </div>
            </div>
          )}

          {step.documents.length === 0 && step.annexes.length === 0 && step.modules.length === 0 && (
            <p style={{ fontSize: 13, color: MUT, margin: 0 }}>Rien à faire de votre côté pour cette étape — notre équipe revient vers vous.</p>
          )}
        </div>
      )}
    </section>
  )
}

/** Carte d'un micro-module. Le questionnaire s'ouvre ; les autres types
 *  affichent leur état en attendant leur écran métier. */
function ModuleCard({ m, onOpenForm }: { m: ParcoursModule; onOpenForm: (formId: number) => void }) {
  const cfgFormId = Number((m.config as { formId?: number } | null)?.formId ?? 0)
  const openable = m.available && m.moduleKey === 'questionnaire' && cfgFormId > 0
  const answered = !!m.answeredAt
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
        {m.required && <span style={{ fontSize: 10, fontWeight: 700, color: RUBY, background: '#F9EEF0', borderRadius: 999, padding: '1px 7px' }}>REQUIS</span>}
      </div>
      {m.subtitle && <div style={{ fontSize: 12, color: MUT, lineHeight: 1.45 }}>{m.subtitle}</div>}
      <div style={{ marginTop: 'auto', fontSize: 11.5, fontWeight: 600, color: answered ? '#1A6629' : m.available ? RUBY : FNT }}>
        {!m.available ? 'Verrouillé'
          : answered ? '✓ Répondu — modifier mes réponses'
          : openable ? 'Répondre au questionnaire →'
          : 'Disponible'}
      </div>
    </div>
  )
}

function SubTitle({ children }: { children: React.ReactNode }) {
  return <div style={{ fontSize: 11, letterSpacing: '.14em', textTransform: 'uppercase', color: FNT, fontWeight: 600, marginBottom: 10 }}>{children}</div>
}
