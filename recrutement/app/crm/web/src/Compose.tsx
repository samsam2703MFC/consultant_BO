/**
 * Écrire au candidat — un seul chemin.
 *
 * Il existait quatre façons d'envoyer un e-mail (modèle de priorité, e-mail
 * d'étape, document généré, message libre), chacune avec son bouton, son
 * aperçu et ses variables. On ne savait plus laquelle prendre, ni si le
 * message était déjà parti.
 *
 * Ce composant fournit l'entrée unique et la DÉCISION : à qui · quel message.
 * La relecture, elle, reste confiée aux aperçus existants — celui de la
 * priorité et celui de l'étape sont déjà éprouvés (variables résolues, annexes,
 * mot de passe masqué dans la copie). Les fusionner en un aperçu neuf ferait
 * courir un risque pour un gain nul. Seul le message libre, qui n'avait aucun
 * écran, obtient le sien ici.
 */
import { useEffect, useMemo, useState } from 'react'
import { listDocuments, sendMessage, type DocItem, type PriorityTier, type Reminder } from './api'
import { PriorityBadge } from './Priority'
import { clamp, isAbandoned, type Candidate, type Stage } from './data'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"
const norm = (s: string) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '')

/** Ce que la modale rend à l'application quand la relecture lui revient. */
export type ComposeChoice =
  | { kind: 'priority'; candidate: string }
  | { kind: 'stage'; candidate: string }
  | { kind: 'document'; candidate: string; documentId: number }

const input: React.CSSProperties = {
  width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '13.5px', color: '#232220',
  background: '#fff', border: '1px solid rgba(35,34,32,.16)', borderRadius: 10, padding: '10px 12px',
}
const lbl: React.CSSProperties = { display: 'block', fontSize: '10.5px', letterSpacing: '.06em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 700, marginBottom: 5 }

export default function Compose({ open, candidates, stages, reminders, priorityTiers, initial, onClose, onPick, onFlash }: {
  open: boolean
  candidates: Candidate[]
  stages: Stage[]
  reminders: Reminder[]
  priorityTiers: PriorityTier[]
  /** Candidat pré-choisi (ouverture depuis une fiche ou la barre de commande). */
  initial?: string | null
  onClose: () => void
  /** Relecture déléguée à l'aperçu correspondant. */
  onPick: (c: ComposeChoice) => void
  onFlash: (ok: boolean, msg: string) => void
}) {
  const [step, setStep] = useState<0 | 1 | 2>(0)
  const [who, setWho] = useState('')
  const [q, setQ] = useState('')
  const [docs, setDocs] = useState<DocItem[]>([])
  const [docId, setDocId] = useState(0)
  const [subject, setSubject] = useState('')
  const [body, setBody] = useState('')
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    if (!open) return
    setWho(initial ?? ''); setStep(initial ? 1 : 0); setQ('')
    setDocId(0); setSubject(''); setBody(''); setBusy(false)
    // Seuls les documents GÉNÉRIQUES sont proposés : joindre le document
    // personnalisé d'un autre candidat serait une fuite de données.
    void listDocuments().then((all) => setDocs(all.filter((d) => !d.prospect)))
  }, [open, initial])

  const cand = candidates.find((c) => c.name === who)
  const tier = cand ? priorityTiers.find((t) => t.code === (cand.priority ?? '')) : undefined
  const sidx = cand ? clamp(cand.stageIdx, stages.length) : 0
  const stage = cand ? stages[sidx] : undefined
  // Le modèle de la priorité est-il encore à envoyer ? Le rappel ouvert porte
  // déjà la réponse — c'est la même que celle affichée dans l'agenda.
  const pending = cand ? reminders.some((r) => r.candidate === cand.name && r.mailPending) : false

  const hits = useMemo(() => {
    const n = norm(q.trim())
    return candidates
      .filter((c) => !n || norm(c.name).includes(n) || norm(c.email ?? '').includes(n) || norm(c.zone ?? '').includes(n))
      .sort((a, b) => Number(isAbandoned(a)) - Number(isAbandoned(b)))
      .slice(0, 8)
  }, [q, candidates])

  if (!open) return null

  const sendFree = async () => {
    if (!cand || busy) return
    if (!cand.email) { onFlash(false, `Renseignez l'e-mail de ${cand.name} dans sa fiche.`); return }
    if (!subject.trim() || !body.trim()) { onFlash(false, 'Objet et message sont requis.'); return }
    setBusy(true)
    const r = await sendMessage({
      prospect: cand.name, direction: 'sortant', channel: 'email', to: cand.email,
      subject: subject.trim(), body, tags: ['Message libre'],
      ...(docId > 0 ? { attachDocumentId: docId } : {}),
    })
    setBusy(false)
    if (r.ok && r.status === 'envoye') onFlash(true, `Message envoyé à ${cand.name}.`)
    else if (r.ok) onFlash(false, `Message enregistré en ${r.status ?? 'brouillon'} — à vérifier dans Messagerie.`)
    else { onFlash(false, `Échec de l'envoi : ${r.error || 'erreur'}.`); return }
    onClose()
  }

  const Choice = ({ icon, bg, title, sub, badge, on, dim }: { icon: string; bg?: string; title: string; sub: React.ReactNode; badge?: React.ReactNode; on: () => void; dim?: boolean }) => (
    <button onClick={dim ? undefined : on} disabled={dim} className={dim ? undefined : 'crm-card'}
      style={{ width: '100%', boxSizing: 'border-box', textAlign: 'left', display: 'flex', gap: 11, alignItems: 'flex-start', background: '#fff', border: '1px solid rgba(35,34,32,.12)', borderRadius: 12, padding: '12px 13px', marginBottom: 8, cursor: dim ? 'default' : 'pointer', fontFamily: FONT, opacity: dim ? .55 : 1, transition: 'border-color .2s,box-shadow .25s' }}>
      <span style={{ width: 32, height: 32, flex: '0 0 auto', borderRadius: 9, display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '15px', background: bg ?? '#F4EFE8' }}>{icon}</span>
      <span style={{ flex: 1, minWidth: 0 }}>
        <span style={{ display: 'block', fontSize: '13px', fontWeight: 600 }}>{title}</span>
        <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', lineHeight: 1.5, marginTop: 2 }}>{sub}</span>
      </span>
      {badge}
    </button>
  )

  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 240, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20 }}>
      <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(35,34,32,.46)', backdropFilter: 'blur(3px)' }} />
      <div style={{ position: 'relative', width: 'min(620px,96vw)', maxHeight: '88vh', overflowY: 'auto', background: '#FCFBF8', borderRadius: 16, boxShadow: '0 24px 60px rgba(28,59,46,.26)', animation: 'crmUp .22s ease', fontFamily: FONT, color: '#232220' }}>
        <div style={{ padding: '20px 22px 0' }}>
          <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12 }}>
            <div style={{ fontSize: '20px', fontWeight: 400, letterSpacing: '-.01em' }}>{step === 0 ? 'Écrire à…' : step === 1 ? `Écrire à ${who}` : 'Message libre'}</div>
            <button onClick={onClose} aria-label="Fermer" style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, width: 34, height: 34, cursor: 'pointer', fontFamily: 'inherit', flex: '0 0 auto' }}>✕</button>
          </div>
          <div style={{ display: 'flex', alignItems: 'center', margin: '14px 0 16px' }}>
            {(['À qui', 'Quel message', 'Relecture & envoi'] as const).map((t, i) => (
              <span key={t} style={{ display: 'contents' }}>
                {i > 0 && <span style={{ flex: 1, height: 1, background: 'rgba(35,34,32,.14)', margin: '0 9px' }} />}
                <button onClick={() => i < step && setStep(i as 0 | 1)}
                  style={{ display: 'inline-flex', alignItems: 'center', gap: 7, border: 'none', background: 'none', padding: 0, fontFamily: 'inherit', fontSize: '11.5px', fontWeight: 600, whiteSpace: 'nowrap', cursor: i < step ? 'pointer' : 'default', color: i === step ? '#232220' : i < step ? '#5C5950' : '#B8B2A8' }}>
                  <span style={{ width: 19, height: 19, borderRadius: '50%', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: '10.5px', fontWeight: 700, background: i === step ? ACCENT : i < step ? '#E7F2EA' : '#E4DFD6', color: i === step ? '#fff' : i < step ? '#1A6629' : '#8A847C' }}>{i < step ? '✓' : i + 1}</span>
                  {t}
                </button>
              </span>
            ))}
          </div>
        </div>

        <div style={{ padding: '0 22px 22px' }}>
          {/* ---------- 1 · à qui ---------- */}
          {step === 0 && (
            <>
              <input autoFocus value={q} onChange={(e) => setQ(e.target.value)} placeholder="Un nom, un e-mail, une localisation…" style={{ ...input, marginBottom: 12 }} />
              {hits.length === 0 && <div style={{ fontSize: '13px', color: '#B8B2A8', padding: '18px 0', textAlign: 'center' }}>Aucun candidat pour « {q} ».</div>}
              {hits.map((c) => (
                <button key={c.name} className="crm-card" onClick={() => { setWho(c.name); setStep(1) }}
                  style={{ width: '100%', boxSizing: 'border-box', textAlign: 'left', display: 'flex', alignItems: 'center', gap: 11, background: '#fff', border: '1px solid rgba(35,34,32,.12)', borderRadius: 12, padding: '10px 13px', marginBottom: 7, cursor: 'pointer', fontFamily: FONT }}>
                  <PriorityBadge code={c.priority ?? ''} tiers={priorityTiers} compact />
                  <span style={{ flex: 1, minWidth: 0 }}>
                    <span style={{ display: 'block', fontSize: '13px', fontWeight: 600, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{c.name}</span>
                    <span style={{ display: 'block', fontSize: '11.5px', color: c.email ? '#8A847C' : '#9B2C2C' }}>{c.email || "pas d'e-mail — à renseigner dans sa fiche"}</span>
                  </span>
                  <span style={{ flex: '0 0 auto', fontSize: '11.5px', color: '#8A847C' }}>{c.zone}</span>
                </button>
              ))}
            </>
          )}

          {/* ---------- 2 · quel message ---------- */}
          {step === 1 && cand && (
            <>
              {!cand.email && (
                <div style={{ background: '#FBEEEF', border: '1px solid rgba(155,44,44,.24)', color: '#9B2C2C', borderRadius: 10, padding: '10px 12px', fontSize: '12.5px', lineHeight: 1.5, marginBottom: 12 }}>
                  {cand.name} n'a pas d'adresse e-mail : renseignez-la dans sa fiche avant d'écrire.
                </div>
              )}
              {tier?.hasMail
                ? <Choice icon="🎯" bg="#F9EEF0" title={`Modèle de priorité ${tier.code} — « ${tier.mailSubject} »`}
                    sub={<>{tier.documentName ? <>Joint : <b>{tier.documentName}</b> · </> : null}{pending ? 'pas encore envoyé à ce candidat' : 'déjà envoyé — un renvoi est possible'}</>}
                    badge={pending ? <span style={{ flex: '0 0 auto', fontSize: '10.5px', fontWeight: 700, color: '#8A6215', background: '#FBF6EC', border: '1px solid rgba(158,113,35,.32)', borderRadius: 999, padding: '3px 9px', whiteSpace: 'nowrap' }}>Suggéré</span> : undefined}
                    on={() => onPick({ kind: 'priority', candidate: cand.name })} />
                : <Choice icon="🎯" title="Modèle de priorité" dim
                    sub={cand.priority ? `La priorité ${cand.priority} n'a pas d'e-mail (Paramètres → Priorités).` : 'Candidat non classé — classez-le pour disposer de son modèle.'}
                    on={() => {}} />}
              <Choice icon="📍" bg="#EEF3FA" title={`E-mail de l'étape ${sidx + 1} — ${stage?.name ?? ''}`}
                sub="Variables résolues (rendez-vous, espace candidat) et annexes de l'étape."
                on={() => onPick({ kind: 'stage', candidate: cand.name })} />
              <Choice icon="📄" title="Un document de la bibliothèque"
                sub="Généré avec les données du candidat, puis joint à l'e-mail."
                on={() => onPick({ kind: 'document', candidate: cand.name, documentId: 0 })} />
              <Choice icon="✍" title="Message libre"
                sub="Page blanche, avec pièce jointe facultative."
                on={() => setStep(2)} />
            </>
          )}

          {/* ---------- 3 · message libre (les autres modèles ont leur aperçu) ---------- */}
          {step === 2 && cand && (
            <>
              <div style={{ fontSize: '12px', color: '#8A847C', marginBottom: 12 }}>À : <b style={{ color: '#232220' }}>{cand.email || '—'}</b></div>
              <div style={{ marginBottom: 12 }}>
                <label style={lbl}>Objet</label>
                <input autoFocus value={subject} onChange={(e) => setSubject(e.target.value)} placeholder="Objet du message" style={input} />
              </div>
              <div style={{ marginBottom: 12 }}>
                <label style={lbl}>Message</label>
                <textarea rows={12} value={body} onChange={(e) => setBody(e.target.value)} placeholder={`Bonjour ${cand.name.split(' ')[0]},\n\n…`} style={{ ...input, lineHeight: 1.55, resize: 'vertical' }} />
              </div>
              <div style={{ marginBottom: 14 }}>
                <label style={lbl}>Pièce jointe <span style={{ textTransform: 'none', letterSpacing: 0, fontWeight: 400, color: '#B8B2A8' }}>— documents génériques uniquement</span></label>
                <select value={String(docId)} onChange={(e) => setDocId(Number(e.target.value))} style={{ ...input, appearance: 'auto', cursor: 'pointer' }}>
                  <option value="0">Aucune pièce jointe</option>
                  {docs.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
                </select>
              </div>
            </>
          )}

          <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap', marginTop: 4 }}>
            {step > 0 && <button onClick={() => setStep((step - 1) as 0 | 1)} style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '11px 18px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }}>‹ Retour</button>}
            {step === 2 && (
              <button className="crm-cta" onClick={sendFree} disabled={busy || !cand?.email || !subject.trim() || !body.trim()}
                style={{ flex: 1, border: 'none', background: busy || !cand?.email || !subject.trim() || !body.trim() ? '#C7C1B6' : ACCENT, color: '#fff', borderRadius: 999, padding: '12px 18px', fontSize: '13.5px', fontWeight: 600, cursor: busy ? 'default' : 'pointer', fontFamily: FONT }}>
                {busy ? 'Envoi…' : 'Envoyer'}
              </button>
            )}
          </div>
        </div>
      </div>
    </div>
  )
}
