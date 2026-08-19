/**
 * Créneaux de rendez-vous — les heures que le candidat peut retenir.
 *
 * Sans créneaux ouverts, une question de type « Rendez-vous » n'a rien à
 * proposer et le candidat lit « aucun créneau disponible ». Ouvrir un mois
 * heure par heure étant une corvée que personne ne ferait, l'écran génère une
 * plage : des dates, des jours de la semaine, des heures.
 *
 * Les cases de confirmation vivent ici aussi : c'est au moment où l'on ouvre
 * des créneaux qu'on se demande ce que le candidat recevra.
 */
import { useEffect, useState } from 'react'
import { listSlots, createSlots, deleteSlot, saveSettings, type AgendaSlot, type AiSettings } from './api'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"
const label: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5950', marginBottom: 4, fontWeight: 600 }
const input: React.CSSProperties = {
  width: '100%', boxSizing: 'border-box', border: '1px solid rgba(35,34,32,.16)', background: '#fff',
  borderRadius: 9, padding: '9px 11px', fontSize: '13px', fontFamily: FONT, color: '#232220',
}
const btn: React.CSSProperties = {
  border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#232220', borderRadius: 999,
  padding: '8px 16px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT,
}
const primary: React.CSSProperties = { ...btn, background: ACCENT, borderColor: ACCENT, color: '#fff', padding: '9px 18px' }

const JOURS = [
  { n: 1, l: 'Lun' }, { n: 2, l: 'Mar' }, { n: 3, l: 'Mer' }, { n: 4, l: 'Jeu' },
  { n: 5, l: 'Ven' }, { n: 6, l: 'Sam' }, { n: 7, l: 'Dim' },
]
const iso = (d: Date) => d.toISOString().slice(0, 10)

export default function SlotsBlock({ settings, onSaved }: { settings: AiSettings; onSaved: (s: AiSettings) => void }) {
  const [slots, setSlots] = useState<AgendaSlot[]>([])
  const [from, setFrom] = useState(iso(new Date()))
  const [to, setTo] = useState(() => { const d = new Date(); d.setDate(d.getDate() + 14); return iso(d) })
  const [hours, setHours] = useState('09:00, 10:00, 11:00, 14:00, 15:00, 16:00')
  const [days, setDays] = useState<number[]>([1, 2, 3, 4, 5])
  const [dur, setDur] = useState(45)
  const [loc, setLoc] = useState('')
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)

  const reload = () => { listSlots().then(setSlots) }
  useEffect(reload, [])

  const generate = async () => {
    if (busy) return
    setBusy(true); setMsg(null)
    const r = await createSlots({
      from, to, days, durationMin: dur, location: loc.trim(),
      hours: hours.split(',').map((h) => h.trim()).filter(Boolean),
    })
    setBusy(false)
    if (typeof r === 'string') { setMsg({ ok: false, text: r }); return }
    setMsg({
      ok: true,
      text: r.created === 0
        ? 'Aucun nouveau créneau — ils existaient déjà.'
        : `${r.created} créneau${r.created > 1 ? 'x' : ''} ouvert${r.created > 1 ? 's' : ''}` +
          (r.skipped ? ` · ${r.skipped} déjà présent${r.skipped > 1 ? 's' : ''}` : ''),
    })
    reload()
  }

  const remove = async (s: AgendaSlot) => {
    const e = await deleteSlot(s.id)
    if (e) { setMsg({ ok: false, text: e }); return }
    setMsg(null); reload()
  }

  const libres = slots.filter((s) => !s.booked)
  const pris = slots.filter((s) => s.booked)

  return (
    <div style={{ background: '#FCFBF8', border: '1px solid rgba(35,34,32,.08)', borderRadius: 14, padding: '18px 20px', marginBottom: 18, fontFamily: FONT }}>
      <div style={{ fontSize: '15px', fontWeight: 600, color: '#232220' }}>Créneaux de rendez-vous</div>
      <div style={{ fontSize: '12.5px', color: '#8A847C', marginTop: 3, lineHeight: 1.55, maxWidth: '68ch' }}>
        Les heures qu'un candidat peut retenir depuis une question de type <b>Rendez-vous</b>.
        Un créneau se bloque dès qu'il est pris : deux candidats ne peuvent pas réserver la même heure.
      </div>

      {/* ---- Générateur ---- */}
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 12, marginTop: 16 }}>
        <div>
          <label style={label}>Du</label>
          <input type="date" style={input} value={from} onChange={(e) => setFrom(e.target.value)} />
        </div>
        <div>
          <label style={label}>Au</label>
          <input type="date" style={input} value={to} onChange={(e) => setTo(e.target.value)} />
        </div>
        <div>
          <label style={label}>Durée (minutes)</label>
          <input type="number" min={15} max={240} step={15} style={input} value={dur} onChange={(e) => setDur(parseInt(e.target.value, 10) || 45)} />
        </div>
        <div>
          <label style={label}>Lieu <span style={{ color: '#B8B2A8', fontWeight: 400 }}>(facultatif)</span></label>
          <input style={input} value={loc} onChange={(e) => setLoc(e.target.value)} placeholder="Bureau de Namur, visio…" />
        </div>
      </div>

      <div style={{ marginTop: 12 }}>
        <label style={label}>Jours de la semaine</label>
        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
          {JOURS.map((j) => {
            const on = days.includes(j.n)
            return (
              <button key={j.n} onClick={() => setDays((d) => (on ? d.filter((x) => x !== j.n) : [...d, j.n]))}
                style={{ ...btn, padding: '6px 13px', background: on ? '#F9EEF0' : '#fff', borderColor: on ? 'rgba(141,29,44,.35)' : 'rgba(35,34,32,.16)', color: on ? ACCENT : '#5C5950' }}>
                {j.l}
              </button>
            )
          })}
        </div>
      </div>

      <div style={{ marginTop: 12 }}>
        <label style={label}>Heures <span style={{ color: '#B8B2A8', fontWeight: 400 }}>(séparées par des virgules)</span></label>
        <input style={input} value={hours} onChange={(e) => setHours(e.target.value)} placeholder="09:00, 10:00, 14:00" />
      </div>

      <div style={{ display: 'flex', alignItems: 'center', gap: 14, marginTop: 14, flexWrap: 'wrap' }}>
        <button style={{ ...primary, opacity: busy ? 0.6 : 1 }} disabled={busy} onClick={generate}>
          {busy ? '…' : 'Ouvrir ces créneaux'}
        </button>
        {msg && <span style={{ fontSize: '12.5px', fontWeight: 600, color: msg.ok ? '#1A6629' : ACCENT }}>{msg.text}</span>}
      </div>

      {/* ---- Ce qui est ouvert ---- */}
      <div style={{ marginTop: 20, borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 16 }}>
        <div style={{ fontSize: '13px', fontWeight: 600, color: '#232220', marginBottom: 8 }}>
          {libres.length} libre{libres.length > 1 ? 's' : ''}
          {pris.length > 0 && <span style={{ color: '#8A847C', fontWeight: 400 }}> · {pris.length} réservé{pris.length > 1 ? 's' : ''}</span>}
        </div>
        {slots.length === 0 && (
          <div style={{ fontSize: '12.5px', color: '#8A847C' }}>
            Aucun créneau ouvert — une question « Rendez-vous » n'aurait rien à proposer.
          </div>
        )}
        <div style={{ display: 'flex', flexDirection: 'column', gap: 4, maxHeight: 320, overflowY: 'auto' }}>
          {slots.map((s) => (
            <div key={s.id} style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '7px 0', borderBottom: '1px solid rgba(35,34,32,.06)' }}>
              {/* Colonne d'état à largeur fixe : les pastilles restent alignées. */}
              <span style={{ width: 78, flex: '0 0 auto', fontSize: '10.5px', fontWeight: 700, letterSpacing: '.06em', color: s.booked ? ACCENT : '#1A6629' }}>
                {s.booked ? 'RÉSERVÉ' : 'LIBRE'}
              </span>
              <span style={{ flex: 1, minWidth: 0, fontSize: '13px', color: '#232220' }}>
                {s.dayLabel} · <b>{s.timeLabel}</b>
                <span style={{ color: '#8A847C', fontSize: '11.5px' }}>
                  {' '}· {s.durationMin} min{s.location ? ` · ${s.location}` : ''}
                  {s.booked && s.bookedBy ? ` · ${s.bookedBy}` : ''}
                </span>
              </span>
              {!s.booked && (
                <button onClick={() => remove(s)} style={{ ...btn, flex: '0 0 auto', padding: '4px 12px', fontSize: '11.5px' }}>Retirer</button>
              )}
            </div>
          ))}
        </div>
      </div>

      <ConfirmChannels settings={settings} onSaved={onSaved} />
    </div>
  )
}

/** Ce que le candidat reçoit quand il retient un créneau. */
function ConfirmChannels({ settings, onSaved }: { settings: AiSettings; onSaved: (s: AiSettings) => void }) {
  const [mail, setMail] = useState(settings.rdvConfirmEmail !== false)
  const [sms, setSms] = useState(!!settings.rdvConfirmSms)
  const [subject, setSubject] = useState(settings.rdvConfirmSubject || "Votre rendez-vous L'Atelier By — {date}")
  const [body, setBody] = useState(settings.rdvConfirmBody || "Bonjour {prenom},\n\nVotre rendez-vous est confirmé : {date}.\n{lieu}\n\nÀ très bientôt,\nL'équipe L'Atelier By")
  const [smsBody, setSmsBody] = useState(settings.rdvConfirmSmsBody || "Bonjour {prenom}, votre rendez-vous L'Atelier By est confirmé : {date}. À bientôt !")
  const [saving, setSaving] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)

  const save = async () => {
    setSaving(true); setMsg(null)
    const r = await saveSettings({
      rdvConfirmEmail: mail, rdvConfirmSms: sms, rdvConfirmWhatsapp: false,
      rdvConfirmSubject: subject.trim(), rdvConfirmBody: body.trim(), rdvConfirmSmsBody: smsBody.trim(),
    })
    setSaving(false)
    if (r) { onSaved(r); setMsg({ ok: true, text: 'Confirmations enregistrées.' }) }
    else setMsg({ ok: false, text: "Échec de l'enregistrement." })
  }

  // Ce modèle n'a que quatre variables : le serveur remplace {prenom}, {nom},
  // {date} et {lieu}, rien d'autre. Une variable de plus — même une vraie
  // variable du parcours, comme {rdv_heure} — part telle quelle chez le
  // candidat, accolades comprises. On le dit pendant la frappe.
  const CONNUES = ['prenom', 'nom', 'date', 'lieu']
  const inconnues = (...textes: string[]) => {
    const out = new Set<string>()
    for (const t of textes) for (const m of (t || '').matchAll(/\{\{?\s*([\w.-]+)\s*\}?\}/g)) {
      if (!CONNUES.includes(m[1])) out.add(m[1])
    }
    return [...out]
  }
  const alerteMail = inconnues(subject, body)
  const alerteSms = inconnues(smsBody)

  const check = (on: boolean, set: (v: boolean) => void, text: string, hint?: string) => (
    <label style={{ display: 'flex', gap: 9, alignItems: 'flex-start', cursor: 'pointer', fontSize: '13px', color: '#232220' }}>
      <input type="checkbox" checked={on} onChange={(e) => set(e.target.checked)} style={{ width: 16, height: 16, accentColor: ACCENT, marginTop: 1, flex: '0 0 auto' }} />
      <span>
        {text}
        {hint && <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', lineHeight: 1.5, marginTop: 2 }}>{hint}</span>}
      </span>
    </label>
  )

  return (
    <div style={{ marginTop: 20, borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 16 }}>
      <div style={{ fontSize: '13px', fontWeight: 600, color: '#232220' }}>Confirmation au candidat</div>
      <div style={{ fontSize: '12px', color: '#8A847C', marginTop: 3, marginBottom: 12, lineHeight: 1.5 }}>
        Envoyée dès qu'un créneau est retenu. Variables : <b>{'{prenom}'}</b>, <b>{'{nom}'}</b>, <b>{'{date}'}</b>, <b>{'{lieu}'}</b>.
      </div>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
        {check(mail, setMail, 'E-mail', "Avec le rendez-vous en pièce jointe (.ics) : un clic et il est dans son agenda.")}
        {check(sms, setSms, 'SMS', 'Par SMSAPI, au numéro de la fiche candidat.')}
      </div>

      {mail && (
        <div style={{ marginTop: 12, display: 'flex', flexDirection: 'column', gap: 10 }}>
          <div>
            <label style={label}>Objet de l'e-mail</label>
            <input style={input} value={subject} onChange={(e) => setSubject(e.target.value)} />
          </div>
          <div>
            <label style={label}>Message</label>
            <textarea style={{ ...input, minHeight: 110, resize: 'vertical', lineHeight: 1.55 }} value={body} onChange={(e) => setBody(e.target.value)} />
          </div>
          {alerteMail.length > 0 && (
            <div style={{ fontSize: '12px', color: ACCENT, lineHeight: 1.55, background: '#FBF1F2', border: '1px solid rgba(141,29,44,.22)', borderRadius: 10, padding: '9px 12px' }}>
              ⚠ {alerteMail.map((k) => `{${k}}`).join(' ')} {alerteMail.length > 1 ? 'ne sont pas remplacées' : "n'est pas remplacée"} dans cette confirmation — {alerteMail.length > 1 ? 'elles partiront' : 'elle partira'} telle{alerteMail.length > 1 ? 's' : ''} quelle{alerteMail.length > 1 ? 's' : ''} chez le candidat. Seules {'{prenom}'} {'{nom}'} {'{date}'} {'{lieu}'} le sont ici.
            </div>
          )}
        </div>
      )}

      {sms && (
        <div style={{ marginTop: 12 }}>
          <label style={label}>Texte du SMS</label>
          <input style={input} value={smsBody} onChange={(e) => setSmsBody(e.target.value)} />
          {alerteSms.length > 0 && (
            <div style={{ fontSize: '12px', color: ACCENT, lineHeight: 1.55, background: '#FBF1F2', border: '1px solid rgba(141,29,44,.22)', borderRadius: 10, padding: '9px 12px', marginTop: 8 }}>
              ⚠ {alerteSms.map((k) => `{${k}}`).join(' ')} {alerteSms.length > 1 ? 'partiront' : 'partira'} telle{alerteSms.length > 1 ? 's' : ''} quelle{alerteSms.length > 1 ? 's' : ''} dans le SMS. Seules {'{prenom}'} {'{nom}'} {'{date}'} {'{lieu}'} sont remplacées ici.
            </div>
          )}
        </div>
      )}

      <div style={{ display: 'flex', alignItems: 'center', gap: 14, marginTop: 14 }}>
        <button style={{ ...primary, opacity: saving ? 0.6 : 1 }} disabled={saving} onClick={save}>{saving ? '…' : 'Enregistrer'}</button>
        {msg && <span style={{ fontSize: '12.5px', fontWeight: 600, color: msg.ok ? '#1A6629' : ACCENT }}>{msg.text}</span>}
      </div>
    </div>
  )
}
