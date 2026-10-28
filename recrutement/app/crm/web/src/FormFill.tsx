import { useEffect, useState } from 'react'
import { createPortal } from 'react-dom'
import { fillFormAnswers, reduirePhoto, type CrmForm, type FillResult, type FormField } from './api'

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
      if (f.ftype === 'section') return false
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
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex: 500, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 18, fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: INK, WebkitFontSmoothing: 'antialiased' }}>
      <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(27,26,24,.55)', backdropFilter: 'blur(3px)' }} />
      <div style={{ position: 'relative', width: '100%', maxWidth: 560, maxHeight: '90vh', overflowY: 'auto', background: '#FCFBF8', borderRadius: 18, padding: '28px 28px 22px', boxShadow: '0 40px 90px -30px rgba(0,0,0,.5)' }}>
        <button onClick={onClose} aria-label="Fermer" style={{ position: 'absolute', top: 12, right: 14, width: 34, height: 34, borderRadius: '50%', border: 'none', background: 'transparent', color: MUT, fontSize: 22, lineHeight: 1, cursor: 'pointer' }}>×</button>

        <p title="Les réponses seront enregistrées comme les siennes et valideront le micro-module."
          style={{ fontSize: 10.5, letterSpacing: '.2em', textTransform: 'uppercase', color: MUT, fontWeight: 600, margin: '0 0 10px' }}>📞 Saisie par le consultant · {candName}</p>
        <h3 style={{ fontWeight: 400, fontSize: 23, letterSpacing: '-.02em', lineHeight: 1.2, margin: 0 }}>{form.name}</h3>

        {form.fields.length === 0 && (
          <p style={{ fontSize: 13.5, color: MUT, lineHeight: 1.6, marginTop: 18 }}>Ce questionnaire ne contient encore aucune question.</p>
        )}

        <div style={{ display: 'flex', flexDirection: 'column', gap: 24, marginTop: 24 }}>
          {form.fields.map((f, i) => f.ftype === 'section' ? (
            // Titre de section : il découpe le questionnaire, il n'attend rien.
            <div key={f.id ?? i} style={{ borderTop: i === 0 ? 'none' : '2px solid rgba(141,29,44,.18)', paddingTop: i === 0 ? 0 : 14, marginBottom: -8 }}>
              <div style={{ fontSize: 16, fontWeight: 700, color: ACCENT }}>{f.label}</div>
              {f.help && <div style={{ fontSize: 12, color: MUT, marginTop: 6, lineHeight: 1.5 }}>{f.help}</div>}
            </div>
          ) : (
            <div key={f.id ?? i}>
              <label style={{ display: 'flex', alignItems: 'baseline', gap: 9, fontSize: 14.5, color: INK, fontWeight: 600, marginBottom: 9, lineHeight: 1.4, letterSpacing: '-.01em' }}>
                <span style={{ color: ACCENT, fontWeight: 600, flex: '0 0 auto', fontVariantNumeric: 'tabular-nums' }}>{form.fields.slice(0, i + 1).filter((x) => x.ftype !== 'section').length}.</span>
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
    return <DateHeureCalendrier value={s} onChange={onChange} />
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
  if (f.ftype === 'dispo') {
    return <DispoSaisie options={f.options} value={s} onChange={onChange} style={style} />
  }
  if (f.ftype === 'photo') {
    return <PhotoSaisie value={s} onChange={onChange} />
  }
  if (f.ftype === 'section') return null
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

/**
 * Photo du candidat, déposée par le consultant (reçue par e-mail, prise lors
 * d'un rendez-vous) : réduite ici, rangée sur la fiche par le serveur — la
 * même que celle de « Profil ». Un « Photo jointe » déjà là est gardé.
 */
function PhotoSaisie({ value, onChange }: { value: string; onChange: (v: string) => void }) {
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState(false)
  const image = value.startsWith('data:image/')
  return (
    <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap' }}>
      {image && <img src={value} alt="" style={{ width: 72, height: 72, objectFit: 'cover', borderRadius: 10, border: '1px solid rgba(35,34,32,.12)' }} />}
      {value && !image && <span style={{ fontSize: 13, fontWeight: 700, color: '#1A6629' }}>✓ {value}</span>}
      <label style={{ display: 'inline-flex', alignItems: 'center', gap: 6, border: '1px solid ' + ACCENT, color: ACCENT, background: '#fff', borderRadius: 9, padding: '8px 13px', fontSize: 12.5, fontWeight: 700, cursor: busy ? 'wait' : 'pointer' }}>
        {busy ? 'Préparation…' : value ? '📷 Changer la photo' : '📷 Choisir une photo'}
        <input type="file" accept="image/*" style={{ display: 'none' }} disabled={busy}
          onChange={async (e) => {
            const file = e.target.files?.[0]; e.target.value = ''
            if (!file) return
            setBusy(true); setErr(false)
            try { onChange(await reduirePhoto(file)) } catch { setErr(true) } finally { setBusy(false) }
          }} />
      </label>
      {value && !busy && <button type="button" onClick={() => onChange('')} style={{ border: 'none', background: 'none', color: '#8A847C', fontSize: 12, cursor: 'pointer', padding: 0, fontFamily: 'inherit' }}>✕ retirer</button>}
      {err && <span style={{ flex: '1 1 100%', fontSize: 12, color: '#9B2C2C' }}>Image illisible — essayez une photo JPEG ou PNG.</span>}
    </div>
  )
}

/**
 * « Disponibilités », saisies par le consultant au téléphone : jusqu'à trois
 * jours (champ date) et leurs moments. Plus sobre que le calendrier du
 * candidat — on y écrit ce qu'il dicte, on ne lui fait pas choisir —, mais la
 * MÊME valeur : « Mercredi 21/10/2026 : Matin (9 h – 12 h) · Soir (17 h – 20 h) »,
 * une ligne par jour, que le serveur remet d'aplomb (lib/formulaires.php) et
 * dont le CRM tire le rappel « 📞 Appeler ».
 */
const DISPO_MAX = 3
const JOURS_LONGS = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi']
type JourDispo = { date: string; moments: string[] }
const lireDispo = (v: string): JourDispo[] => (v || '').split('\n').flatMap((l) => {
  const m = l.trim().match(/(\d{1,2})\/(\d{1,2})\/(\d{4})\s*(?::\s*(.*))?$/)
  return m ? [{ date: `${m[3]}-${m[2].padStart(2, '0')}-${m[1].padStart(2, '0')}`, moments: (m[4] ?? '').split(' · ').map((x) => x.trim()).filter(Boolean) }] : []
})
const ecrireDispo = (jours: JourDispo[]) => jours.filter((j) => /^\d{4}-\d{2}-\d{2}$/.test(j.date)).map((j) => {
  const [y, mo, d] = j.date.split('-').map(Number)
  return `${JOURS_LONGS[new Date(y, mo - 1, d).getDay()]} ${String(d).padStart(2, '0')}/${String(mo).padStart(2, '0')}/${y}${j.moments.length ? ' : ' + j.moments.join(' · ') : ''}`
}).join('\n')

function DispoSaisie({ options, value, onChange, style }: { options: string[]; value: string; onChange: (v: string) => void; style: React.CSSProperties }) {
  const [jours, setJours] = useState<JourDispo[]>(() => { const l = lireDispo(value); return l.length ? l : [{ date: '', moments: [] }] })
  const emit = (l: JourDispo[]) => {
    setJours(l)
    onChange(ecrireDispo(options.length ? l.filter((j) => j.moments.length > 0) : l))
  }
  const patch = (i: number, p: Partial<JourDispo>) => emit(jours.map((j, k) => (k === i ? { ...j, ...p } : j)))
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 9 }}>
      {jours.map((j, i) => (
        <div key={i} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.14)', borderRadius: 12, padding: '10px 12px' }}>
          <div style={{ display: 'flex', gap: 8, alignItems: 'center', marginBottom: options.length ? 8 : 0 }}>
            <input type="date" value={j.date} onChange={(e) => patch(i, { date: e.target.value })} style={{ ...style, width: 'auto', flex: '0 0 auto' }} />
            {jours.length > 1 && (
              <button type="button" onClick={() => emit(jours.filter((_, k) => k !== i))}
                style={{ border: 'none', background: 'transparent', color: MUT, fontSize: 12, cursor: 'pointer', fontFamily: 'inherit' }}>✕ retirer</button>
            )}
          </div>
          {options.length > 0 && (
            <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6 }}>
              {options.map((o) => {
                const on = j.moments.includes(o)
                return (
                  <button key={o} type="button" style={{ ...pill(on), padding: '6px 11px', fontSize: 12 }}
                    onClick={() => patch(i, { moments: options.filter((x) => (x === o ? !on : j.moments.includes(x))) })}>{o}</button>
                )
              })}
            </div>
          )}
        </div>
      ))}
      {jours.length < DISPO_MAX && (
        <button type="button" onClick={() => setJours([...jours, { date: '', moments: [] }])}
          style={{ alignSelf: 'flex-start', border: 'none', background: 'transparent', color: ACCENT, fontSize: 12.5, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', padding: 0 }}>
          + Ajouter un jour ({jours.length}/{DISPO_MAX})
        </button>
      )}
    </div>
  )
}

const MOIS_FR = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']
const JOURS_FR = ['Lu', 'Ma', 'Me', 'Je', 'Ve', 'Sa', 'Di']

/**
 * Jour + heure, sous forme de calendrier — le même que celui de l'espace
 * candidat (FormFields.tsx du portail).
 *
 * Le consultant remplit ce formulaire au téléphone, en lisant les questions
 * au candidat : il doit voir la même chose que lui, sinon il décrit un écran
 * qui n'existe pas. C'est ce qui justifie de dupliquer le composant plutôt
 * que de garder ici le champ natif du navigateur — les deux applications ne
 * partagent aucun code, mais elles doivent partager ce que l'on voit.
 *
 * Valeur émise : « YYYY-MM-DD HH:MM », et rien tant que l'heure manque.
 */
function DateHeureCalendrier({ value, onChange }: { value: string; onChange: (v: string) => void }) {
  // Les deux moitiés vivent EN LOCAL : la valeur remontée reste vide tant que
  // l'heure manque, donc les relire depuis `value` effacerait le jour qu'on
  // vient de choisir.
  const [jour, setJour] = useState(() => value.trim().split(' ')[0] ?? '')
  const [heure, setHeure] = useState(() => value.trim().split(' ')[1] ?? '')
  useEffect(() => {
    const v = value.trim()
    if (!v) return
    const [j, h] = v.split(' ')
    setJour(j ?? ''); setHeure(h ?? '')
  }, [value])

  const today = new Date(); today.setHours(0, 0, 0, 0)
  const [curseur, setCurseur] = useState(() => {
    const d = jour ? new Date(jour + 'T00:00:00') : today
    return new Date(d.getFullYear(), d.getMonth(), 1)
  })
  const emit = (j: string, h: string) => {
    setJour(j); setHeure(h)
    onChange(j && h ? `${j} ${h}` : '')
  }

  const an = curseur.getFullYear()
  const mois = curseur.getMonth()
  // Semaine à l'européenne : lundi en tête. getDay() met dimanche à 0.
  const decalage = (new Date(an, mois, 1).getDay() + 6) % 7
  const nbJours = new Date(an, mois + 1, 0).getDate()
  const cases: (number | null)[] = [
    ...Array.from({ length: decalage }, () => null),
    ...Array.from({ length: nbJours }, (_, i) => i + 1),
  ]
  const iso = (d: number) => `${an}-${String(mois + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`
  const peutReculer = an > today.getFullYear() || (an === today.getFullYear() && mois > today.getMonth())

  const heures: string[] = []
  for (let h = 7; h <= 20; h++) for (const m of ['00', '15', '30', '45']) heures.push(String(h).padStart(2, '0') + ':' + m)

  const nav: React.CSSProperties = {
    border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: INK, borderRadius: 999,
    width: 28, height: 28, fontSize: 14, cursor: 'pointer', fontFamily: 'inherit', lineHeight: 1, padding: 0,
  }
  return (
    <div style={{ border: '1px solid rgba(35,34,32,.16)', borderRadius: 14, padding: 12, background: '#fff', maxWidth: 320 }}>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 9 }}>
        <button type="button" aria-label="Mois précédent" disabled={!peutReculer}
          onClick={() => setCurseur(new Date(an, mois - 1, 1))}
          style={{ ...nav, opacity: peutReculer ? 1 : 0.3, cursor: peutReculer ? 'pointer' : 'not-allowed' }}>‹</button>
        <span style={{ fontSize: '13px', fontWeight: 600, color: INK }}>{MOIS_FR[mois]} {an}</span>
        <button type="button" aria-label="Mois suivant" onClick={() => setCurseur(new Date(an, mois + 1, 1))} style={nav}>›</button>
      </div>
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(7, 1fr)', gap: 3, marginBottom: 4 }}>
        {JOURS_FR.map((w) => <span key={w} style={{ textAlign: 'center', fontSize: '10px', fontWeight: 600, color: MUT }}>{w}</span>)}
      </div>
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(7, 1fr)', gap: 3 }}>
        {cases.map((d, i) => {
          if (d == null) return <span key={'v' + i} />
          const j = iso(d)
          // Un jour passé reste visible mais éteint : le calendrier garde sa
          // forme, et l'on comprend pourquoi il ne répond pas.
          const passe = new Date(an, mois, d) < today
          const choisi = j === jour
          return (
            <button key={j} type="button" disabled={passe} aria-pressed={choisi}
              onClick={() => emit(j, heure)}
              style={{
                aspectRatio: '1', border: '1px solid ' + (choisi ? ACCENT : 'transparent'),
                background: choisi ? ACCENT : 'transparent', color: choisi ? '#fff' : passe ? '#C9C4BB' : INK,
                borderRadius: 999, fontSize: '12px', fontWeight: choisi ? 700 : 500,
                cursor: passe ? 'not-allowed' : 'pointer', fontFamily: 'inherit', padding: 0,
              }}>{d}</button>
          )
        })}
      </div>
      <div style={{ borderTop: '1px solid rgba(35,34,32,.1)', marginTop: 10, paddingTop: 9 }}>
        {!jour ? (
          <p style={{ margin: 0, fontSize: '11.5px', color: MUT }}>Choisissez d'abord un jour</p>
        ) : (
          <>
            <p style={{ margin: '0 0 7px', fontSize: '11.5px', color: MUT }}>Heure</p>
            {/* Liste haute mais bornée : les heures défilent chez elles, sans
                pousser le bas de la modale hors de l'écran. */}
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(4, 1fr)', gap: 5, maxHeight: 126, overflowY: 'auto' }}>
              {heures.map((h) => (
                <button key={h} type="button" onClick={() => emit(jour, h)}
                  style={{
                    border: '1px solid ' + (h === heure ? ACCENT : 'rgba(35,34,32,.16)'),
                    background: h === heure ? ACCENT : '#fff', color: h === heure ? '#fff' : '#5C5950',
                    borderRadius: 8, padding: '6px 0', fontSize: '11.5px', fontWeight: h === heure ? 700 : 500,
                    cursor: 'pointer', fontFamily: 'inherit',
                  }}>{h}</button>
              ))}
            </div>
          </>
        )}
      </div>
    </div>
  )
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
