import { useEffect, useState } from 'react'
import { createPortal } from 'react-dom'
import { fillFormAnswers, type CrmForm, type FillResult, type FormField } from './api'

/**
 * Saisie d'un questionnaire PAR LE CONSULTANT, à la place du candidat.
 * Cas d'usage : entretien téléphonique — le candidat n'a pas répondu en
 * ligne, le consultant lui pose les questions et remplit le formulaire
 * depuis la modale de validation d'étape. Mêmes types de champs que le
 * questionnaire de l'espace candidat, même encodage des valeurs : la
 * réponse enregistrée est indistinguable d'une réponse du candidat.
 */
const ACCENT = '#8D1D2C'
const INK = '#232220'
const MUT = '#8A847C'

export default function FormFillModal({ form, candName, email, onClose, onSaved }: {
  form: CrmForm
  candName: string
  email: string
  onClose: () => void
  onSaved: (r: FillResult) => void
}) {
  const [values, setValues] = useState<Record<string, string | string[]>>(() => {
    const v: Record<string, string | string[]> = {}
    form.fields.forEach((f) => { v[String(f.id)] = f.ftype === 'multi' ? [] : '' })
    return v
  })
  const [err, setErr] = useState('')
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose() }
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [onClose])

  const set = (id: number | undefined, v: string | string[]) => setValues((s) => ({ ...s, [String(id)]: v }))
  const toggleMulti = (id: number | undefined, opt: string) => setValues((s) => {
    const cur = Array.isArray(s[String(id)]) ? (s[String(id)] as string[]) : []
    return { ...s, [String(id)]: cur.includes(opt) ? cur.filter((o) => o !== opt) : [...cur, opt] }
  })

  const submit = async () => {
    if (busy) return
    const missing = form.fields.find((f) => {
      const v = values[String(f.id)]
      return f.required && (Array.isArray(v) ? v.length === 0 : !String(v ?? '').trim())
    })
    if (missing) { setErr(`« ${missing.label} » est obligatoire.`); return }
    setBusy(true); setErr('')
    const r = await fillFormAnswers(form.id, email, values)
    setBusy(false)
    if (r.error) { setErr(r.error); return }
    onSaved(r)
  }

  const inputStyle: React.CSSProperties = {
    width: '100%', boxSizing: 'border-box', font: 'inherit', fontSize: 13.5, color: INK,
    background: '#fff', border: '1px solid rgba(35,34,32,.16)', borderRadius: 10, padding: '10px 12px',
  }

  // Portail vers <body> : la modale sort du tiroir candidat (position fixe)
  // pour s'empiler au-dessus de tout — police redéclarée, comme côté portail.
  return createPortal(
    <div style={{ position: 'fixed', inset: 0, zIndex: 500, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 18, fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: INK, WebkitFontSmoothing: 'antialiased' }}>
      <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(27,26,24,.55)', backdropFilter: 'blur(3px)' }} />
      <div style={{ position: 'relative', width: '100%', maxWidth: 560, maxHeight: '90vh', overflowY: 'auto', background: '#FCFBF8', borderRadius: 18, padding: '28px 28px 22px', boxShadow: '0 40px 90px -30px rgba(0,0,0,.5)' }}>
        <button onClick={onClose} aria-label="Fermer" style={{ position: 'absolute', top: 12, right: 14, width: 34, height: 34, borderRadius: '50%', border: 'none', background: 'transparent', color: MUT, fontSize: 22, lineHeight: 1, cursor: 'pointer' }}>×</button>

        <p style={{ fontSize: 10.5, letterSpacing: '.2em', textTransform: 'uppercase', color: MUT, fontWeight: 600, margin: '0 0 10px' }}>Saisie par le consultant · {candName}</p>
        <h3 style={{ fontWeight: 400, fontSize: 23, letterSpacing: '-.02em', lineHeight: 1.2, margin: 0 }}>{form.name}</h3>
        <div style={{ display: 'flex', alignItems: 'flex-start', gap: 9, marginTop: 14, background: '#F4EFE8', border: '1px solid rgba(107,68,32,.18)', borderRadius: 10, padding: '10px 13px' }}>
          <span style={{ flex: '0 0 auto', fontSize: 14, lineHeight: '19px' }}>📞</span>
          <span style={{ fontSize: 12.5, color: '#6b4420', lineHeight: 1.5 }}>
            Vous remplissez ce questionnaire <b>à la place du candidat</b> (par exemple lors d'un entretien téléphonique).
            Les réponses seront enregistrées comme les siennes et valideront le micro-module.
          </span>
        </div>

        {form.fields.length === 0 && (
          <p style={{ fontSize: 13.5, color: MUT, lineHeight: 1.6, marginTop: 18 }}>Ce questionnaire ne contient encore aucune question.</p>
        )}

        <div style={{ display: 'flex', flexDirection: 'column', gap: 24, marginTop: 24 }}>
          {form.fields.map((f, i) => (
            <div key={f.id ?? i}>
              <label style={{ display: 'flex', alignItems: 'baseline', gap: 9, fontSize: 14.5, color: INK, fontWeight: 600, marginBottom: 9, lineHeight: 1.4, letterSpacing: '-.01em' }}>
                <span style={{ color: ACCENT, fontWeight: 600, flex: '0 0 auto', fontVariantNumeric: 'tabular-nums' }}>{i + 1}.</span>
                <span style={{ minWidth: 0 }}>
                  {f.label}
                  {f.required && <span style={{ color: ACCENT, marginLeft: 4 }}>*</span>}
                </span>
              </label>
              <Field f={f} value={values[String(f.id)]} onChange={(v) => set(f.id, v)} onToggle={(o) => toggleMulti(f.id, o)} style={inputStyle} />
              {f.help && <div style={{ fontSize: 12, color: MUT, marginTop: 6, lineHeight: 1.5 }}>{f.help}</div>}
            </div>
          ))}
        </div>

        {err && <p style={{ fontSize: 13, color: ACCENT, margin: '16px 0 0', fontWeight: 500 }}>{err}</p>}

        {form.fields.length > 0 && (
          <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 10, marginTop: 22, paddingTop: 16, borderTop: '1px solid rgba(35,34,32,.08)' }}>
            <button onClick={onClose} style={{ background: 'transparent', border: '1px solid rgba(35,34,32,.16)', color: '#5C5950', borderRadius: 999, padding: '10px 19px', fontSize: 13, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>Annuler</button>
            <button onClick={submit} disabled={busy} style={{ background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '10px 22px', fontSize: 13, fontWeight: 600, cursor: busy ? 'default' : 'pointer', opacity: busy ? 0.7 : 1, fontFamily: 'inherit' }}>
              {busy ? 'Enregistrement…' : 'Enregistrer les réponses'}
            </button>
          </div>
        )}
      </div>
    </div>,
    document.body
  )
}

/** Le champ de saisie correspondant au type de réponse — mêmes types et même
 *  encodage des valeurs que le questionnaire de l'espace candidat. */
function Field({ f, value, onChange, onToggle, style }: {
  f: FormField
  value: string | string[] | undefined
  onChange: (v: string) => void
  onToggle: (opt: string) => void
  style: React.CSSProperties
}) {
  const s = typeof value === 'string' ? value : ''
  const arr = Array.isArray(value) ? value : []

  if (f.ftype === 'textarea') {
    return <textarea value={s} onChange={(e) => onChange(e.target.value)} style={{ ...style, minHeight: 90, resize: 'vertical', lineHeight: 1.5 }} />
  }
  if (f.ftype === 'number') {
    return <input value={s} onChange={(e) => onChange(e.target.value)} inputMode="numeric" style={style} />
  }
  if (f.ftype === 'date') {
    return <input type="date" value={s} onChange={(e) => onChange(e.target.value)} style={style} />
  }
  if (f.ftype === 'datetime') {
    // Stocké « YYYY-MM-DD HH:MM », la forme du reste de l'application ; le
    // champ natif, lui, veut un T. La réponse reste lisible telle quelle dans
    // la fiche et dans l'export, ce qu'un ISO complet n'aurait pas été.
    const iso = s.trim().replace(' ', 'T').slice(0, 16)
    return <input type="datetime-local" value={iso}
      onChange={(e) => onChange(e.target.value ? e.target.value.replace('T', ' ') : '')} style={style} />
  }
  if (f.ftype === 'bool') {
    return (
      <div style={{ display: 'flex', gap: 8 }}>
        {['Oui', 'Non'].map((o) => (
          <button key={o} type="button" onClick={() => onChange(o)} style={pill(s === o)}>{o}</button>
        ))}
      </div>
    )
  }
  if (f.ftype === 'choice') {
    return (
      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
        {f.options.map((o) => (
          <button key={o} type="button" onClick={() => onChange(o)} style={pill(s === o)}>{o}</button>
        ))}
      </div>
    )
  }
  if (f.ftype === 'periode') {
    return <PeriodeField value={s} onChange={onChange} style={style} />
  }
  if (f.ftype === 'trimestre') {
    return (
      <div style={{ display: 'flex', flexDirection: 'column', gap: 7, alignItems: 'stretch' }}>
        {quarterOptions().map((o) => (
          <button key={o} type="button" onClick={() => onChange(o)} style={{ ...pill(s === o), textAlign: 'left', borderRadius: 10, width: '100%' }}>{o}</button>
        ))}
      </div>
    )
  }
  if (f.ftype === 'experience') {
    return <ExperienceField value={s} onChange={onChange} style={style} />
  }
  if (f.ftype === 'multi') {
    return (
      <div style={{ display: 'flex', flexDirection: 'column', gap: 7 }}>
        {f.options.map((o) => (
          <label key={o} style={{ display: 'flex', alignItems: 'center', gap: 10, fontSize: 13, color: INK, cursor: 'pointer', background: '#fff', border: '1px solid ' + (arr.includes(o) ? ACCENT : 'rgba(35,34,32,.16)'), borderRadius: 10, padding: '10px 13px' }}>
            <input type="checkbox" checked={arr.includes(o)} onChange={() => onToggle(o)} style={{ width: 16, height: 16, accentColor: ACCENT }} />
            {o}
          </label>
        ))}
      </div>
    )
  }
  return <input value={s} onChange={(e) => onChange(e.target.value)} style={style} />
}

const pill = (on: boolean): React.CSSProperties => ({
  background: on ? ACCENT : '#fff', color: on ? '#fff' : '#5C5950',
  border: '1px solid ' + (on ? ACCENT : 'rgba(35,34,32,.16)'), borderRadius: 999,
  padding: '9px 17px', fontSize: 13, fontWeight: 500, cursor: 'pointer', fontFamily: 'inherit',
})

/* ---- Types structurés : mêmes formats de valeur que l'espace candidat ---- */

const monthToLabel = (m: string) => {          // "2026-01" -> "01/2026"
  const [y, mo] = m.split('-'); return mo && y ? `${mo}/${y}` : ''
}
const labelToMonth = (l: string) => {          // "01/2026" -> "2026-01"
  const [mo, y] = (l || '').split('/'); return mo && y ? `${y}-${mo}` : ''
}

/** Période « de … à … » — deux mois. */
function PeriodeField({ value, onChange, style }: { value: string; onChange: (v: string) => void; style: React.CSSProperties }) {
  const m = value.match(/^de (\S+) à (\S+)$/)
  const from = m ? labelToMonth(m[1]) : ''
  const to = m ? labelToMonth(m[2]) : ''
  const emit = (f: string, t: string) => onChange(f && t ? `de ${monthToLabel(f)} à ${monthToLabel(t)}` : f ? `de ${monthToLabel(f)} à …` : '')
  return (
    <div style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap' }}>
      <label style={{ fontSize: 12.5, color: MUT, display: 'flex', alignItems: 'center', gap: 7 }}>
        De <input type="month" value={from} onChange={(e) => emit(e.target.value, to)} style={{ ...style, width: 'auto' }} />
      </label>
      <label style={{ fontSize: 12.5, color: MUT, display: 'flex', alignItems: 'center', gap: 7 }}>
        à <input type="month" value={to} onChange={(e) => emit(from, e.target.value)} style={{ ...style, width: 'auto' }} />
      </label>
    </div>
  )
}

/** « Dès que possible » puis les 6 prochains trimestres, en toutes lettres. */
function quarterOptions(): string[] {
  const names = ['1er', '2e', '3e', '4e']
  const out = ['Dès que possible']
  const now = new Date()
  let q = Math.floor(now.getMonth() / 3) + 1
  let y = now.getFullYear()
  for (let i = 0; i < 6; i++) {
    out.push(`${names[q - 1]} Trimestre ${y}`)
    q++; if (q > 4) { q = 1; y++ }
  }
  return out
}

type Exp = { from: string; to: string; poste: string; resp: string }
const EXP_SEP = ' · '
const RESP_PREFIX = 'Responsabilités : '
const expToLine = (e: Exp) =>
  `${monthToLabel(e.from) || '…'} → ${e.to ? monthToLabel(e.to) : "aujourd'hui"}${EXP_SEP}${e.poste.trim()}${e.resp.trim() ? EXP_SEP + RESP_PREFIX + e.resp.trim() : ''}`

/** Parcours professionnel : 3 expériences max (période, poste, responsabilités). */
const MAX_EXPERIENCES = 3
function ExperienceField({ value, onChange, style }: { value: string; onChange: (v: string) => void; style: React.CSSProperties }) {
  void value
  const [entries, setEntries] = useState<Exp[]>([{ from: '', to: '', poste: '', resp: '' }])
  const emit = (list: Exp[]) => {
    setEntries(list)
    onChange(list.filter((e) => e.poste.trim() !== '' || e.from !== '').map(expToLine).join('\n'))
  }
  const patch = (i: number, p: Partial<Exp>) => emit(entries.map((e, ei) => (ei === i ? { ...e, ...p } : e)))
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
      <div style={{ fontSize: 12.5, color: MUT, lineHeight: 1.5 }}>
        Les <b style={{ color: INK }}>3 dernières expériences</b> du candidat, de la plus récente à la plus ancienne.
      </div>
      {entries.map((e, i) => (
        <div key={i} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.14)', borderRadius: 12, padding: '12px 13px' }}>
          <div style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap', marginBottom: 9 }}>
            <label style={{ fontSize: 12.5, color: MUT, display: 'flex', alignItems: 'center', gap: 6 }}>
              De <input type="month" value={e.from} onChange={(ev) => patch(i, { from: ev.target.value })} style={{ ...style, width: 'auto', padding: '8px 10px' }} />
            </label>
            {!(i === 0 && e.to === '') && (
              <label style={{ fontSize: 12.5, color: MUT, display: 'flex', alignItems: 'center', gap: 6 }}>
                à <input type="month" value={e.to} onChange={(ev) => patch(i, { to: ev.target.value })} style={{ ...style, width: 'auto', padding: '8px 10px' }} />
              </label>
            )}
            {i === 0 && (
              <label style={{ fontSize: 12.5, color: INK, display: 'flex', alignItems: 'center', gap: 6, cursor: 'pointer' }}>
                <input type="checkbox" checked={e.to === ''} onChange={(ev) => patch(i, { to: ev.target.checked ? '' : e.from })} style={{ width: 15, height: 15, accentColor: ACCENT }} />
                Poste actuel
              </label>
            )}
          </div>
          <input value={e.poste} onChange={(ev) => patch(i, { poste: ev.target.value })} placeholder="Poste occupé — ex. Responsable de magasin" style={{ ...style, marginBottom: 9 }} />
          <input value={e.resp} onChange={(ev) => patch(i, { resp: ev.target.value })}
            placeholder="Responsabilités — ex. équipe de 6 personnes, gestion des stocks" style={style} />
          {entries.length > 1 && (
            <button type="button" onClick={() => emit(entries.filter((_, ei) => ei !== i))}
              style={{ marginTop: 9, background: 'transparent', border: 'none', color: ACCENT, fontSize: 12, fontWeight: 600, cursor: 'pointer', padding: 0, fontFamily: 'inherit' }}>
              Retirer cette expérience
            </button>
          )}
        </div>
      ))}
      {entries.length < MAX_EXPERIENCES ? (
        <button type="button" onClick={() => emit([...entries, { from: '', to: '', poste: '', resp: '' }])}
          style={{ alignSelf: 'flex-start', background: '#fff', border: '1px solid rgba(35,34,32,.16)', color: '#5C5950', borderRadius: 999, padding: '8px 16px', fontSize: 12.5, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
          + Ajouter une expérience ({entries.length}/{MAX_EXPERIENCES})
        </button>
      ) : (
        <div style={{ fontSize: 12, color: '#B8B2A8' }}>Maximum {MAX_EXPERIENCES} expériences — les plus significatives.</div>
      )}
    </div>
  )
}
