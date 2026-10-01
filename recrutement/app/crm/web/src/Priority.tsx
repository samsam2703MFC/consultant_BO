import { useEffect, useRef, useState } from 'react'
import { sendMessage, createReminder, sendSms, type PriorityTier, type PriorityMail } from './api'

/**
 * Priorité commerciale A / B / C / D — sélecteur du formulaire d'ajout, badge,
 * et infobulle (i) qui rappelle la plage de score, le nom de la priorité et
 * l'action recommandée, puis renvoie vers cette action.
 *
 * Les libellés, plages et délais viennent du serveur (GET /priorities) : ce
 * fichier ne connaît que les couleurs.
 */

const TONE: Record<string, { bg: string; fg: string; br: string }> = {
  A: { bg: '#F9EEF0', fg: '#8D1D2C', br: 'rgba(141,29,44,.30)' },
  B: { bg: '#FBF6EC', fg: '#8A6215', br: 'rgba(158,113,35,.32)' },
  C: { bg: '#EEF3FA', fg: '#2E5E8C', br: 'rgba(46,94,140,.28)' },
  D: { bg: '#F1ECE4', fg: '#5C5950', br: 'rgba(35,34,32,.14)' },
}
export const priorityTone = (code: string) => TONE[code] ?? TONE.D
const TIP_W = 290

/** L'action recommandée se traduit par un renvoi : rendez-vous ou messagerie. */
export type PriorityActionKind = 'rendezvous' | 'messagerie'
export const priorityActionKind = (code: string): PriorityActionKind =>
  (code === 'A' || code === 'B') ? 'rendezvous' : 'messagerie'
export const priorityActionLabel = (code: string): string =>
  priorityActionKind(code) === 'rendezvous' ? 'Planifier le rendez-vous' : 'Ouvrir la messagerie'

/** Badge coloré « A · Chaud ». Compact = la lettre seule (colonnes de liste). */
export function PriorityBadge({ code, tiers, compact = false }: { code: string; tiers: PriorityTier[]; compact?: boolean }) {
  if (!code) return null
  const t = tiers.find((x) => x.code === code)
  const tone = priorityTone(code)
  return (
    <span style={{
      display: 'inline-flex', alignItems: 'center', gap: 6, borderRadius: 999, padding: compact ? '3px 9px' : '3px 11px',
      fontSize: '11.5px', fontWeight: 700, whiteSpace: 'nowrap',
      background: tone.bg, color: tone.fg, border: '1px solid ' + tone.br,
    }}>
      <span style={{ width: 7, height: 7, borderRadius: '50%', background: 'currentColor', flex: '0 0 auto' }} />
      {compact ? code : `${code} · ${t?.label ?? ''}`}
    </span>
  )
}

/**
 * L'icône (i) et son infobulle. Au survol comme au clic (indispensable sur
 * mobile, où il n'y a pas de survol). `onAction` ajoute le bouton de renvoi.
 */
export function PriorityInfo({ code, tiers, onAction }: {
  code: string; tiers: PriorityTier[]; onAction?: (kind: PriorityActionKind) => void
}) {
  // Survol et clic sont deux sources distinctes : sans cette séparation, le tap
  // (qui déclenche mouseenter PUIS click sur mobile) refermerait aussitôt ce
  // que le survol vient d'ouvrir.
  const [pinned, setPinned] = useState(false)
  const [hover, setHover] = useState(false)
  const open = pinned || hover
  const box = useRef<HTMLSpanElement>(null)
  // L'icône vit souvent en bout de ligne : l'infobulle s'ancre à droite quand
  // elle déborderait de la fenêtre.
  const [flip, setFlip] = useState(false)
  useEffect(() => {
    if (!open || !box.current) return
    setFlip(box.current.getBoundingClientRect().left + TIP_W + 24 > window.innerWidth)
  }, [open])
  useEffect(() => {
    if (!pinned) return
    const away = (e: MouseEvent) => { if (box.current && !box.current.contains(e.target as Node)) setPinned(false) }
    document.addEventListener('mousedown', away)
    return () => document.removeEventListener('mousedown', away)
  }, [pinned])
  const t = tiers.find((x) => x.code === code)
  if (!t) return null
  return (
    <span ref={box} style={{ position: 'relative', display: 'inline-flex', flex: '0 0 auto' }}
      onMouseEnter={() => setHover(true)} onMouseLeave={() => setHover(false)}>
      <button type="button" onClick={(e) => { e.stopPropagation(); setPinned((o) => !o) }}
        aria-label={`Priorité ${t.code} — ${t.label} : que faire ?`} aria-expanded={open}
        style={{
          width: 17, height: 17, borderRadius: '50%', border: '1px solid rgba(35,34,32,.26)', background: '#fff',
          color: '#8A847C', fontSize: '10px', fontWeight: 700, lineHeight: 1, cursor: 'pointer', fontFamily: 'inherit',
          display: 'inline-flex', alignItems: 'center', justifyContent: 'center', padding: 0,
        }}>i</button>
      {open && (
        <span role="tooltip" onClick={(e) => e.stopPropagation()} style={{
          position: 'absolute', zIndex: 40, top: 'calc(100% + 8px)',
          ...(flip ? { right: -10 } : { left: -10 }), width: TIP_W,
          background: '#232220', color: '#fff', borderRadius: 11, padding: '11px 13px',
          boxShadow: '0 12px 30px rgba(20,19,18,.3)', fontSize: '11.5px', lineHeight: 1.55, textAlign: 'left',
        }}>
          <span style={{ display: 'block', fontSize: '10px', letterSpacing: '.1em', textTransform: 'uppercase', color: '#C9C3B8', fontWeight: 700, marginBottom: 4 }}>{t.range}</span>
          <b style={{ fontWeight: 700 }}>Candidat {t.label.toLowerCase()}.</b> {t.action}
          <span style={{ display: 'block', color: '#C9C3B8', marginTop: 6 }}>Rappel interne : {t.delayLabel}.</span>
          {onAction && (
            <button type="button" onClick={() => { setPinned(false); setHover(false); onAction(priorityActionKind(code)) }}
              style={{
                marginTop: 10, width: '100%', border: 'none', background: '#fff', color: '#232220', borderRadius: 999,
                padding: '8px 0', fontSize: '12px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit',
              }}>{priorityActionLabel(code)} →</button>
          )}
        </span>
      )}
    </span>
  )
}

/**
 * Le sélecteur du formulaire d'ajout : quatre badges, re-cliquer désélectionne.
 * Le (i) porte sur la priorité sélectionnée, ou sur A tant que rien n'est choisi.
 */
export function PriorityPicker({ value, onChange, tiers }: {
  value: string; onChange: (v: string) => void; tiers: PriorityTier[]
}) {
  if (tiers.length === 0) return null
  return (
    <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', alignItems: 'center' }}>
      {tiers.map((t) => {
        const on = value === t.code
        const tone = priorityTone(t.code)
        return (
          <button key={t.code} type="button" onClick={() => onChange(on ? '' : t.code)}
            title={`${t.range} — ${t.action}`}
            style={{
              display: 'inline-flex', alignItems: 'center', gap: 6, borderRadius: 999, padding: '6px 13px',
              fontSize: '12px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit', flex: '0 0 auto',
              background: on ? tone.fg : tone.bg, color: on ? '#fff' : tone.fg,
              border: '1px solid ' + (on ? tone.fg : tone.br),
            }}>
            <span style={{ width: 7, height: 7, borderRadius: '50%', background: 'currentColor', flex: '0 0 auto' }} />
            {t.code} · {t.label}
          </button>
        )
      })}
      <PriorityInfo code={value || tiers[0].code} tiers={tiers} />
    </div>
  )
}

/**
 * Relecture avant envoi de l'e-mail de priorité. Rien ne part tant que le
 * consultant n'a pas cliqué : objet et corps restent modifiables ici, et la
 * pièce jointe est annoncée par son nom.
 */
export function PriorityMailModal({ mail, candidate, onClose, onSent, smsReady, phone }: {
  mail: PriorityMail; candidate: string; onClose: () => void; onSent: (msg: string) => void
  /** Twilio réglé (Paramètres → SMS) : la case n'apparaît qu'à cette condition. */
  smsReady?: boolean
  /** Numéro du candidat — sans lui, pas de SMS possible, on le dit. */
  phone?: string
}) {
  const [subject, setSubject] = useState(mail.subject ?? '')
  const [body, setBody] = useState(mail.body ?? '')
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')
  // Envoyer sans planifier la suite laisserait le dossier sans échéance : la
  // date est pré-remplie au délai de la priorité, modifiable, et peut être
  // vidée pour ne rien planifier.
  const [nextAt, setNextAt] = useState(mail.nextAt ?? '')
  const inp: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: 'inherit', fontSize: '13.5px', color: '#232220', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '10px 12px' }
  const lbl: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 5 }
  // Cochée d'office quand tout est réuni : c'est le geste attendu, et le
  // décocher reste un clic. Sans Twilio ou sans numéro, la case n'existe pas.
  const canSms = !!smsReady && (phone ?? '').trim() !== ''
  const [sms, setSms] = useState(true)
  const send = async () => {
    if (busy || !subject.trim()) return
    setBusy(true); setErr('')
    const r = await sendMessage({
      prospect: candidate, direction: 'sortant', channel: 'email',
      to: mail.to, subject: subject.trim(), body,
      attachDocumentId: mail.documentId && mail.documentId > 0 ? mail.documentId : undefined,
      tags: ['Priorité ' + (mail.code ?? ''), 'Modèle'],
      lang: mail.lang,
    })
    if (!r.ok || r.error) { setBusy(false); setErr(r.error ? `Échec de l'envoi : ${r.error}` : "Échec de l'envoi."); return }
    // L'e-mail est parti : on pose le point de contrôle dans l'agenda.
    let suite = ''
    if (nextAt) {
      const rest = await createReminder(candidate, nextAt, 'Relance après envoi')
      suite = rest
        ? ` Prochain point le ${new Date(nextAt + 'T09:00').toLocaleDateString('fr-BE', { weekday: 'long', day: '2-digit', month: 'long' })}.`
        : " Le rappel de suivi n'a pas pu être créé."
    }
    // Le SMS part APRÈS l'e-mail, jamais avant : annoncer un envoi qui a échoué
    // serait pire que pas de SMS du tout. Son échec n'annule pas l'e-mail —
    // il est seulement signalé.
    let smsNote = ''
    if (sms && smsReady && (phone ?? '').trim()) {
      const sr = await sendSms(candidate)
      smsNote = sr.ok
        ? ` SMS envoyé au ${sr.to}${sr.bccOk ? ` (copie ${sr.bcc})` : ''}.`
        : ` SMS non envoyé (${sr.error}).`
    }
    setBusy(false)
    onSent(`E-mail envoyé à ${candidate}.${suite}${smsNote}`)
  }
  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 260, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20 }}>
      <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(28,25,22,.5)', backdropFilter: 'blur(2px)' }} />
      <div style={{ position: 'relative', width: 'min(620px, 96vw)', maxHeight: '90vh', overflowY: 'auto', background: '#FCFBF8', borderRadius: 18, padding: '22px', boxShadow: '0 24px 60px rgba(28,25,22,.34)', fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: '#232220' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 4 }}>
          <span style={{ fontSize: '19px', fontWeight: 400, letterSpacing: '-.01em', flex: 1 }}>Modèle {mail.code} — {mail.label}</span>
          <button onClick={onClose} aria-label="Fermer" style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, width: 34, height: 34, cursor: 'pointer', fontFamily: 'inherit' }}>✕</button>
        </div>
        <div style={{ fontSize: '12.5px', color: '#8A847C', marginBottom: 16, lineHeight: 1.5 }}>
          Relisez avant d'envoyer — rien n'est parti pour l'instant. Destinataire : <b style={{ color: '#232220' }}>{mail.to || '—'}</b>
        </div>
        {mail.sentAt
          ? <div style={{ display: 'inline-flex', alignItems: 'center', gap: 7, background: '#E7F2EA', border: '1px solid rgba(26,102,41,.28)', borderRadius: 999, padding: '6px 13px', fontSize: '12.5px', color: '#1A6629', fontWeight: 600, marginBottom: 14 }}>
              ✓ Déjà envoyé le {mail.sentAt.slice(0, 10)} — envoyer à nouveau serait un renvoi.
            </div>
          : <div style={{ display: 'inline-flex', alignItems: 'center', gap: 7, background: '#FBF6EC', border: '1px solid rgba(158,113,35,.32)', borderRadius: 999, padding: '6px 13px', fontSize: '12.5px', color: '#8A6215', fontWeight: 600, marginBottom: 14 }}>
              ✉ Pas encore envoyé à ce candidat.
            </div>}
        {!mail.to && <div style={{ background: '#FBEEEF', border: '1px solid rgba(155,44,44,.25)', borderRadius: 10, padding: '10px 12px', fontSize: '12.5px', color: '#9B2C2C', marginBottom: 14 }}>Ce candidat n'a pas d'e-mail : renseignez-le sur sa fiche avant d'envoyer.</div>}
        <div style={{ marginBottom: 12 }}><label style={lbl}>Objet</label><input style={inp} value={subject} onChange={(e) => setSubject(e.target.value)} /></div>
        <div style={{ marginBottom: 12 }}><label style={lbl}>Message</label><textarea rows={16} style={{ ...inp, resize: 'vertical', minHeight: 320, lineHeight: 1.6, padding: '12px 14px' }} value={body} onChange={(e) => setBody(e.target.value)} /></div>
        {mail.documentId && mail.documentId > 0 ? (
          <div style={{ display: 'inline-flex', alignItems: 'center', gap: 7, background: '#F1ECE4', borderRadius: 999, padding: '6px 13px', fontSize: '12.5px', color: '#5C5950', marginBottom: 14 }}>
            📎 <b style={{ fontWeight: 600, color: '#232220' }}>{mail.documentName || 'document'}</b> joint automatiquement
          </div>
        ) : (
          <div style={{ fontSize: '12px', color: '#B8B2A8', marginBottom: 14 }}>Aucun document joint à cette priorité.</div>
        )}
        {/* Langue du candidat : dans quelle langue part le message, et si la
            traduction a réellement pu être produite. */}
        {mail.lang && mail.lang !== 'fr' && (
          <div style={{ background: mail.translated === false ? '#FBEEEF' : '#EEF3FA', border: '1px solid ' + (mail.translated === false ? 'rgba(155,44,44,.25)' : 'rgba(46,94,140,.22)'), borderRadius: 10, padding: '9px 12px', fontSize: '12.5px', color: mail.translated === false ? '#9B2C2C' : '#2E5E8C', marginBottom: 14, lineHeight: 1.5 }}>
            {mail.translated === false
              ? <>Ce candidat lit le <b>{mail.lang === 'nl' ? 'néerlandais' : 'anglais'}</b>, mais la traduction du modèle n'a pas pu être produite : le texte ci-dessous est resté en français. Traduisez-le avant l'envoi.</>
              : <>Envoyé en <b>{mail.lang === 'nl' ? 'néerlandais' : 'anglais'}</b>, la langue du candidat (modèle traduit depuis le français — relisez-le).</>}
          </div>
        )}
        {/* Le questionnaire ne s'attache pas au message : il y entre comme un
            lien connecté. Le dire évite de le chercher en pièce jointe. */}
        {mail.formId && mail.formId > 0 ? (
          mail.formIssue
            ? <div style={{ background: '#FBEEEF', border: '1px solid rgba(155,44,44,.25)', borderRadius: 10, padding: '10px 12px', fontSize: '12.5px', color: '#9B2C2C', marginBottom: 14, lineHeight: 1.5 }}>⚠ {mail.formIssue}</div>
            : <div style={{ display: 'inline-flex', alignItems: 'center', gap: 7, background: '#F1ECE4', borderRadius: 999, padding: '6px 13px', fontSize: '12.5px', color: '#5C5950', margin: '0 0 14px 8px' }}>
              📝 <b style={{ fontWeight: 600, color: '#232220' }}>{mail.formName || 'questionnaire'}</b> — lien dans le message
            </div>
        ) : null}
        <div style={{ background: '#F9F8F5', border: '1px solid rgba(35,34,32,.1)', borderRadius: 10, padding: '11px 13px', marginBottom: 14 }}>
          <label style={{ ...lbl, marginBottom: 6 }}>Prochain point dans l'agenda</label>
          <input type="date" value={nextAt} onChange={(e) => setNextAt(e.target.value)}
            style={{ ...inp, background: '#fff', maxWidth: 220 }} aria-label="Date du prochain rappel" />
          <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 6, lineHeight: 1.5 }}>
            {nextAt
              ? "Une ligne « Relance après envoi » sera ajoutée à l'agenda à cette date, pour vérifier la réaction du candidat."
              : 'Aucun rappel ne sera créé — le dossier ne reviendra pas de lui-même.'}
          </div>
        </div>
        {/* SMS d'accompagnement : le candidat sait qu'un e-mail part et ne le
            cherche pas dans ses indésirables. Absent si Twilio n'est pas réglé
            ou si la fiche n'a pas de numéro — on dit alors pourquoi. */}
        {/* La case est TOUJOURS montrée : si elle disparaissait quand Twilio
            n'est pas réglé, on croirait que le CRM n'envoie pas de SMS. Elle
            est alors désactivée, avec la raison. */}
        <div style={{ background: '#F9F8F5', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '11px 13px', marginBottom: 12 }}>
          <label style={{ display: 'flex', alignItems: 'center', gap: 9, fontSize: '13px', fontWeight: 500, cursor: canSms ? 'pointer' : 'default', opacity: canSms ? 1 : .6 }}>
            <input type="checkbox" checked={canSms && sms} disabled={!canSms} onChange={(e) => setSms(e.target.checked)} style={{ width: 15, height: 15, accentColor: '#8D1D2C' }} />
            📱 Prévenir aussi par SMS{canSms ? <> au <b>{phone}</b></> : null}
          </label>
          <div style={{ fontSize: '11.5px', color: canSms ? '#8A847C' : '#9B2C2C', marginTop: 6, lineHeight: 1.5 }}>
            {canSms
              ? <>Message et copie de supervision réglés dans <b>Paramètres → SMS</b>. Le SMS part après l'e-mail, jamais avant.</>
              : !(phone ?? '').trim()
                ? <>Aucun numéro de téléphone sur la fiche de {candidate} — renseignez-le pour activer le SMS.</>
                : <>SMS non configuré — renseignez le compte Twilio dans <b>Paramètres → Intégrations → SMS</b>.</>}
          </div>
        </div>
        {err && <div style={{ background: '#FBEEEF', border: '1px solid rgba(155,44,44,.25)', borderRadius: 10, padding: '10px 12px', fontSize: '12.5px', color: '#9B2C2C', marginBottom: 12 }}>{err}</div>}
        <div style={{ display: 'flex', gap: 9, justifyContent: 'flex-end' }}>
          <button onClick={onClose} style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#3A3833', borderRadius: 999, padding: '10px 18px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>Annuler</button>
          <button onClick={send} disabled={busy || !subject.trim() || !mail.to}
            style={{ border: 'none', background: '#8D1D2C', color: '#fff', borderRadius: 999, padding: '10px 20px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', opacity: (busy || !subject.trim() || !mail.to) ? 0.55 : 1 }}>
            {busy ? 'Envoi…' : 'Envoyer'}
          </button>
        </div>
      </div>
    </div>
  )
}

/** « mardi 12 août à 9 h 00 » — échéance d'un rappel, lisible. */
export const dueLabel = (iso: string): string => {
  const d = new Date(iso.replace(' ', 'T'))
  if (isNaN(d.getTime())) return iso
  return d.toLocaleDateString('fr-BE', { weekday: 'long', day: '2-digit', month: 'long' })
    + ' à ' + d.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })
}
