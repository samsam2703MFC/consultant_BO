/**
 * Écrire au candidat — un seul chemin.
 *
 * Il existait quatre façons d'envoyer un e-mail (modèle de priorité, e-mail
 * d'étape, document généré, message libre), chacune avec son bouton, son
 * aperçu et ses variables. On ne savait plus laquelle prendre, ni si le
 * message était déjà parti.
 *
 * SMS (client, oct. 2026) : le choix « 💬 Envoyer un SMS » ouvre le composeur
 * partagé `ComposeurSms` (modèles qui apprennent) — le même que la réponse sous
 * les bulles du Fil.
 *
 * Ce composant fournit l'entrée unique et la DÉCISION : à qui · quel message.
 * La relecture, elle, reste confiée aux aperçus existants — celui de la
 * priorité et celui de l'étape sont déjà éprouvés (variables résolues, annexes,
 * mot de passe masqué dans la copie). Les fusionner en un aperçu neuf ferait
 * courir un risque pour un gain nul. Seul le message libre, qui n'avait aucun
 * écran, obtient le sien ici.
 */
import { useEffect, useMemo, useState } from 'react'
import { listDocuments, sendMessage, type DocItem, type Reminder } from './api'
import { ComposeurSms } from './ComposeurSms'
import ImporterPiece from './ImporterPiece'
import { BandeauLangue, langOf } from './langue'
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

export default function Compose({ open, candidates, stages, reminders, initial, onClose, onPick, onFlash, onSent, smsPret = true, onActiverAnnexes }: {
  open: boolean
  /** Réactive « Annexes de l'étape » de l'étape `idx` (assistant d'import). */
  onActiverAnnexes?: (idx: number) => void
  /** Le SMS est-il connecté (Paramètres → Intégrations) ? */
  smsPret?: boolean
  candidates: Candidate[]
  stages: Stage[]
  reminders: Reminder[]
  /** Candidat pré-choisi (ouverture depuis une fiche ou la barre de commande). */
  initial?: string | null
  onClose: () => void
  /** Relecture déléguée à l'aperçu correspondant. */
  onPick: (c: ComposeChoice) => void
  onFlash: (ok: boolean, msg: string) => void
  /** Un message libre est parti : c'est un mouvement du dossier (par le nom). */
  /** `parti` : l'e-mail est réellement parti (pas un brouillon) ; `canal` : 'sms' pour un SMS. */
  onSent?: (candidat: string, parti: boolean, canal?: 'email' | 'sms') => void
}) {
  const [step, setStep] = useState<0 | 1 | 2>(0)
  const [who, setWho] = useState('')
  const [q, setQ] = useState('')
  const [docs, setDocs] = useState<DocItem[]>([])
  // Plusieurs pièces possibles (dix au plus, limite serveur) : un plan d'accès
  // ET une brochure partent souvent ensemble.
  const [docIds, setDocIds] = useState<number[]>([])
  const [subject, setSubject] = useState('')
  const [body, setBody] = useState('')
  const [busy, setBusy] = useState(false)
  // Étape 3 : e-mail libre ou SMS.
  const [mode, setMode] = useState<'email' | 'sms'>('email')
  // « ＋ Importer un fichier » : la pièce n'est pas encore dans la bibliothèque.
  const [importer, setImporter] = useState(false)

  useEffect(() => {
    if (!open) return
    setWho(initial ?? ''); setStep(initial ? 1 : 0); setQ('')
    setDocIds([]); setSubject(''); setBody(''); setBusy(false)
    setMode('email'); setImporter(false)
    // Documents GÉNÉRIQUES et ceux DU candidat choisi : joindre le document
    // personnalisé d'un autre candidat serait une fuite de données.
    void listDocuments().then(setDocs)
  }, [open, initial])
  // La liste des pièces proposées dépend du candidat choisi à l'étape 1.
  const joignables = useMemo(() => docs.filter((d) => !d.prospect || d.prospect === who), [docs, who])

  const cand = candidates.find((c) => c.name === who)
  const sidx = cand ? clamp(cand.stageIdx, stages.length) : 0
  const stage = cand ? stages[sidx] : undefined

  const hits = useMemo(() => {
    const n = norm(q.trim())
    return candidates
      .filter((c) => !n || norm(c.name).includes(n) || norm(c.email ?? '').includes(n) || norm(c.zone ?? '').includes(n))
      .sort((a, b) => Number(isAbandoned(a)) - Number(isAbandoned(b)))
      .slice(0, 8)
  }, [q, candidates])

  if (!open) return null

  const ouvrirSms = () => { setMode('sms'); setStep(2) }

  const sendFree = async () => {
    if (!cand || busy) return
    if (!cand.email) { onFlash(false, `Renseignez l'e-mail de ${cand.name} dans sa fiche.`); return }
    if (!subject.trim() || !body.trim()) { onFlash(false, 'Objet et message sont requis.'); return }
    setBusy(true)
    const r = await sendMessage({
      prospect: cand.name, direction: 'sortant', channel: 'email', to: cand.email,
      subject: subject.trim(), body, tags: ['Message libre'], lang: langOf(cand.lang),
      ...(docIds.length ? { attachDocumentIds: docIds } : {}),
    })
    setBusy(false)
    if (r.ok && r.status === 'envoye') onFlash(true, `Message envoyé à ${cand.name}.`)
    else if (r.ok) onFlash(false, `Message enregistré en ${r.status ?? 'brouillon'} — à vérifier dans Messagerie.`)
    else { onFlash(false, `Échec de l'envoi : ${r.error || 'erreur'}.`); return }
    onSent?.(cand.name, r.status === 'envoye')
    onClose()
  }

  const Choice = ({ icon, bg, title, sub, badge, on, dim }: { icon: string; bg?: string; title: string; sub?: React.ReactNode; badge?: React.ReactNode; on: () => void; dim?: boolean }) => (
    <button onClick={dim ? undefined : on} disabled={dim} className={dim ? undefined : 'crm-card'}
      style={{ width: '100%', boxSizing: 'border-box', textAlign: 'left', display: 'flex', gap: 11, alignItems: 'flex-start', background: '#fff', border: '1px solid rgba(35,34,32,.12)', borderRadius: 12, padding: '12px 13px', marginBottom: 8, cursor: dim ? 'default' : 'pointer', fontFamily: FONT, opacity: dim ? .55 : 1, transition: 'border-color .2s,box-shadow .25s' }}>
      <span style={{ width: 32, height: 32, flex: '0 0 auto', borderRadius: 9, display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '15px', background: bg ?? '#F4EFE8' }}>{icon}</span>
      <span style={{ flex: 1, minWidth: 0 }}>
        <span style={{ display: 'block', fontSize: '13px', fontWeight: 600 }}>{title}</span>
        {sub && <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', lineHeight: 1.5, marginTop: 2 }}>{sub}</span>}
      </span>
      {badge}
    </button>
  )

  return (
    /* 250 : « Écrire… » s'ouvre aussi par Ctrl+K pendant qu'une fiche (240) est
       ouverte ; à égalité, la fiche peinte après la recouvrait. */
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex: 250, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20 }}>
      <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(35,34,32,.46)', backdropFilter: 'blur(3px)' }} />
      <div style={{ position: 'relative', width: 'min(620px,96vw)', maxHeight: '88vh', overflowY: 'auto', background: '#FCFBF8', borderRadius: 16, boxShadow: '0 24px 60px rgba(28,59,46,.26)', animation: 'crmUp .22s ease', fontFamily: FONT, color: '#232220' }}>
        <div style={{ padding: '20px 22px 0' }}>
          <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12 }}>
            <div style={{ fontSize: '20px', fontWeight: 400, letterSpacing: '-.01em' }}>{step === 0 ? 'Écrire à…' : step === 1 ? `Écrire à ${who}` : mode === 'sms' ? `SMS à ${who}` : 'Message libre'}</div>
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
                  {cand.name} n'a pas d'adresse e-mail : renseignez-la dans sa fiche pour lui écrire{(cand.phone ?? '').trim() ? ' — le SMS, lui, est possible' : ''}.
                </div>
              )}

              <Choice icon="📍" bg="#EEF3FA" title={`E-mail de l'étape ${sidx + 1} — ${stage?.name ?? ''}`}
                on={() => onPick({ kind: 'stage', candidate: cand.name })} />
              <Choice icon="📄" title="Un document de la bibliothèque"
                on={() => onPick({ kind: 'document', candidate: cand.name, documentId: 0 })} />
              <Choice icon="✍" title="Message libre"
                on={() => { setMode('email'); setStep(2) }} />
              <Choice icon="💬" bg="#E7F2EA" title="Envoyer un SMS"
                sub={!smsPret ? 'Le SMS n’est pas connecté (Paramètres → Intégrations).'
                  : (cand.phone ?? '').trim() ? <>Sur son mobile ({cand.phone})</>
                  : <span style={{ color: '#9B2C2C' }}>Pas de numéro de mobile : renseignez-le dans sa fiche.</span>}
                dim={!smsPret || !(cand.phone ?? '').trim()}
                on={ouvrirSms} />
            </>
          )}

          {/* ---------- 3 · message libre (les autres modèles ont leur aperçu) ---------- */}
          {step === 2 && cand && mode === 'sms' && (
            <ComposeurSms cand={cand} onFlash={onFlash} retour={() => setStep(1)}
              onSent={(n) => { onSent?.(n, false, 'sms'); onClose() }} />
          )}

          {step === 2 && cand && mode === 'email' && (
            <>
              <div style={{ fontSize: '12px', color: '#8A847C', marginBottom: 12 }}>À : <b style={{ color: '#232220' }}>{cand.email || '—'}</b></div>
              <div style={{ marginBottom: 12 }}>
                <label style={lbl}>Objet</label>
                <BandeauLangue lang={cand.lang} nom={cand.name} textes={[subject, body]} onTraduit={([a, b]) => { setSubject(a); setBody(b) }} />
                <input autoFocus value={subject} onChange={(e) => setSubject(e.target.value)} placeholder="Objet du message" style={input} />
              </div>
              <div style={{ marginBottom: 12 }}>
                <label style={lbl}>Message</label>
                <textarea rows={12} value={body} onChange={(e) => setBody(e.target.value)} placeholder={`Bonjour ${cand.name.split(' ')[0]},\n\n…`} style={{ ...input, lineHeight: 1.55, resize: 'vertical' }} />
              </div>
              <div style={{ marginBottom: 14 }}>
                <label style={lbl}>Pièces jointes{docIds.length ? ` (${docIds.length})` : ''}</label>
                {joignables.length === 0 && <div style={{ fontSize: '12.5px', color: '#B8B2A8' }}>Aucun document disponible.</div>}
                {/* Cochées = jointes. Les documents du candidat d'abord, les génériques ensuite. */}
                <div style={{ display: 'flex', flexDirection: 'column', gap: 4, maxHeight: 180, overflowY: 'auto' }}>
                  {[...joignables.filter((d) => d.prospect), ...joignables.filter((d) => !d.prospect)].map((d) => {
                    const on = docIds.includes(d.id)
                    const plein = !on && docIds.length >= 10
                    return (
                      <label key={d.id} style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: '12.5px', color: plein ? '#B8B2A8' : '#232220', cursor: plein ? 'default' : 'pointer' }}>
                        <input type="checkbox" checked={on} disabled={plein} onChange={(e) => setDocIds((prev) => e.target.checked ? [...prev, d.id] : prev.filter((x) => x !== d.id))} style={{ accentColor: ACCENT }} />
                        <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{d.name}{d.stageLabel ? <span style={{ color: '#8A847C' }}> — {d.stageLabel}</span> : null}</span>
                        <span style={{ flex: '0 0 auto', fontSize: '10.5px', fontWeight: 600, color: d.prospect ? '#1A6629' : '#5C5950', background: d.prospect ? '#E7F2EA' : '#F1ECE4', borderRadius: 999, padding: '2px 8px' }}>{d.prospect ? 'du candidat' : 'générique'}</span>
                      </label>
                    )
                  })}
                </div>
                {docIds.length >= 10 && <div style={{ fontSize: '11.5px', color: '#8A6215', marginTop: 6 }}>Dix pièces au plus par e-mail.</div>}
                {docIds.length < 10 && (
                  <button type="button" onClick={() => setImporter(true)}
                    title="Le fichier n'est pas dans la liste : il entre dans la bibliothèque des documents (nom en français et en néerlandais), puis il est joint à ce message."
                    style={{ marginTop: 8, border: '1px dashed rgba(35,34,32,.24)', background: '#fff', color: '#5C5950', borderRadius: 10, padding: '7px 12px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }}>＋ Importer un fichier</button>
                )}
              </div>
              {importer && (
                <ImporterPiece langue={langOf(cand.lang)}
                  etape={stage ? { idx: sidx, nom: stage.name, annexesActives: stage.attachStageFiles !== false } : null}
                  onActiverAnnexes={() => onActiverAnnexes?.(sidx)}
                  onClose={() => setImporter(false)}
                  onTermine={(r) => {
                    setImporter(false)
                    // La version de SA langue part avec ce message ; la liste se relit.
                    setDocIds((prev) => prev.includes(r.pourEnvoi.id) || prev.length >= 10 ? prev : [...prev, r.pourEnvoi.id])
                    void listDocuments().then(setDocs)
                    onFlash(true, r.etape
                      ? `« ${r.fr.name} » ajouté à la bibliothèque et aux annexes de l'étape « ${stage?.name ?? ''} » — joint à ce message.`
                      : `« ${r.pourEnvoi.name} » ajouté à la bibliothèque — joint à ce message.`)
                  }} />
              )}
            </>
          )}

          <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap', marginTop: 4 }}>
            {step > 0 && !(step === 2 && mode === 'sms') && <button onClick={() => setStep((step - 1) as 0 | 1)} style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '11px 18px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }}>‹ Retour</button>}
            {step === 2 && mode === 'email' && (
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
