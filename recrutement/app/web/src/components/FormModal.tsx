import { useEffect, useState } from 'react'
import { createPortal } from 'react-dom'
import { api, ApiError, type FormDef, type FormField } from '../lib/api'
import { RUBY, INK, MUT, FNT, HAIR } from '../lib/theme'

/**
 * Questionnaire d'une étape. Les questions viennent du CRM (Paramètres →
 * Formulaires) : rien n'est écrit en dur ici, chaque type de réponse a son
 * champ. Les réponses déjà données reviennent pré-remplies — le candidat peut
 * les corriger tant que l'étape lui reste ouverte.
 */
export default function FormModal({ formId, onClose, onSaved }: {
  formId: number
  onClose: () => void
  onSaved: () => void
}) {
  const [def, setDef] = useState<FormDef | null>(null)
  const [values, setValues] = useState<Record<string, string | string[]>>({})
  const [loadErr, setLoadErr] = useState('')
  const [err, setErr] = useState('')
  const [busy, setBusy] = useState(false)
  const [done, setDone] = useState(false)

  useEffect(() => {
    let alive = true
    api.form(formId).then((d) => {
      if (!alive) return
      setDef(d)
      const v: Record<string, string | string[]> = {}
      d.fields.forEach((f) => {
        const raw = d.answers[String(f.id)] ?? ''
        v[String(f.id)] = f.ftype === 'multi' ? (raw ? raw.split(' · ') : []) : raw
      })
      setValues(v)
    }).catch((e) => {
      if (!alive) return
      setLoadErr(e instanceof ApiError && e.status === 403
        ? "Ce questionnaire n'est pas encore ouvert pour votre parcours."
        : 'Questionnaire indisponible pour le moment.')
    })
    return () => { alive = false }
  }, [formId])

  // Échap ferme, comme partout ailleurs dans l'espace.
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose() }
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [onClose])

  const set = (id: number, v: string | string[]) => setValues((s) => ({ ...s, [String(id)]: v }))
  const toggleMulti = (id: number, opt: string) => setValues((s) => {
    const cur = Array.isArray(s[String(id)]) ? (s[String(id)] as string[]) : []
    return { ...s, [String(id)]: cur.includes(opt) ? cur.filter((o) => o !== opt) : [...cur, opt] }
  })

  const submit = async () => {
    if (!def || busy) return
    // Contrôle local pour éviter un aller-retour ; le serveur revérifie.
    const missing = def.fields.find((f) => {
      const v = values[String(f.id)]
      return f.required && (Array.isArray(v) ? v.length === 0 : !String(v ?? '').trim())
    })
    if (missing) { setErr(`« ${missing.label} » est obligatoire.`); return }
    setBusy(true); setErr('')
    try {
      await api.submitForm(def.id, values)
      setDone(true)
      onSaved()
    } catch {
      setErr("Envoi impossible pour le moment. Réessayez dans un instant.")
    } finally {
      setBusy(false)
    }
  }

  const inputStyle: React.CSSProperties = {
    width: '100%', boxSizing: 'border-box', font: 'inherit', fontSize: 14, color: INK,
    background: '#fff', border: '1px solid rgba(35,34,32,.16)', borderRadius: 10, padding: '11px 13px',
  }

  // Rendue via un portail vers <body> : ouverte depuis la surcouche profil
  // (elle-même en position fixe), la modale sortait dans le même contexte
  // d'empilement et entrait en collision avec les formulaires affichés
  // derrière. Au niveau du document, au-dessus de tout (z 500), le problème
  // disparaît quel que soit l'endroit d'où on l'ouvre.
  return createPortal(
    // Montée sur <body>, la modale sort du conteneur de l'app qui porte la
    // police et la couleur de texte : on les redéclare ici, sinon le
    // questionnaire retombe sur la police système.
    <div style={{ position: 'fixed', inset: 0, zIndex: 500, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 18, fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: INK, WebkitFontSmoothing: 'antialiased' }}>
      <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(27,26,24,.55)', backdropFilter: 'blur(3px)' }} />
      <div style={{ position: 'relative', width: '100%', maxWidth: 560, maxHeight: '90vh', overflowY: 'auto', background: '#FCFBF8', borderRadius: 18, padding: '30px 30px 24px', boxShadow: '0 40px 90px -30px rgba(0,0,0,.5)' }}>
        <button onClick={onClose} aria-label="Fermer" style={{ position: 'absolute', top: 12, right: 14, width: 34, height: 34, borderRadius: '50%', border: 'none', background: 'transparent', color: MUT, fontSize: 22, lineHeight: 1, cursor: 'pointer' }}>×</button>

        {loadErr && <p style={{ fontSize: 14, color: RUBY, margin: 0, lineHeight: 1.6 }}>{loadErr}</p>}
        {!loadErr && !def && <p style={{ fontSize: 14, color: MUT, margin: 0 }}>Chargement…</p>}

        {def && done && (
          <div style={{ textAlign: 'center', padding: '10px 0' }}>
            <div style={{ width: 52, height: 52, margin: '0 auto 18px', borderRadius: '50%', background: RUBY, display: 'inline-flex', alignItems: 'center', justifyContent: 'center' }}>
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#F2C9A0" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round"><path d="M5 13l4 4L19 7" /></svg>
            </div>
            <h3 style={{ fontWeight: 400, fontSize: 22, margin: '0 0 10px' }}>Merci, vos réponses sont enregistrées.</h3>
            <p style={{ fontSize: 14, color: MUT, lineHeight: 1.6, margin: '0 auto', maxWidth: '34ch' }}>
              Notre équipe en prend connaissance. Vous pouvez les modifier tant que cette étape reste ouverte.
            </p>
            <button onClick={onClose} style={{ marginTop: 22, background: RUBY, color: '#fff', border: 'none', borderRadius: 999, padding: '12px 26px', fontSize: 13.5, fontWeight: 600, cursor: 'pointer', font: 'inherit', fontFamily: 'inherit' }}>Fermer</button>
          </div>
        )}

        {def && !done && (
          <>
            <p style={{ fontSize: 11, letterSpacing: '.22em', textTransform: 'uppercase', color: MUT, fontWeight: 500, margin: '0 0 12px' }}>Questionnaire</p>
            <h3 style={{ fontWeight: 400, fontSize: 25, letterSpacing: '-.02em', lineHeight: 1.2, margin: 0 }}>{def.name}</h3>
            {def.intro && <p style={{ fontSize: 14, color: MUT, lineHeight: 1.6, margin: '10px 0 0' }}>{def.intro}</p>}
            {def.submittedAt && (
              <span style={{ display: 'inline-flex', alignItems: 'center', gap: 7, marginTop: 14, background: '#E7F2EA', border: '1px solid rgba(26,102,41,.2)', color: '#1A6629', borderRadius: 999, padding: '6px 13px', fontSize: 12, fontWeight: 600 }}>
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2.2} strokeLinecap="round" strokeLinejoin="round"><path d="M5 13l4 4L19 7" /></svg>
                Déjà envoyé le {frDate(def.submittedAt)} — vous pouvez corriger vos réponses.
              </span>
            )}

            {def.fields.length === 0 && (
              <p style={{ fontSize: 14, color: MUT, lineHeight: 1.6, marginTop: 20 }}>
                Ce questionnaire ne contient encore aucune question.
              </p>
            )}

            {/* Une question = un bloc aéré : numéro rubis, intitulé net, aide en
                retrait — la hiérarchie visuelle suit celle du reste du portail. */}
            <div style={{ display: 'flex', flexDirection: 'column', gap: 26, marginTop: 26 }}>
              {def.fields.map((f, i) => (
                <div key={f.id}>
                  <label style={{ display: 'flex', alignItems: 'baseline', gap: 9, fontSize: 15, color: INK, fontWeight: 600, marginBottom: 10, lineHeight: 1.4, letterSpacing: '-.01em' }}>
                    <span style={{ color: RUBY, fontWeight: 600, flex: '0 0 auto', fontVariantNumeric: 'tabular-nums' }}>{i + 1}.</span>
                    <span style={{ minWidth: 0 }}>
                      {f.label}
                      {f.required && <span style={{ color: RUBY, marginLeft: 4 }}>*</span>}
                    </span>
                  </label>
                  <Field f={f} value={values[String(f.id)]} onChange={(v) => set(f.id, v)} onToggle={(o) => toggleMulti(f.id, o)} style={inputStyle} />
                  {f.help && <div style={{ fontSize: 12.5, color: MUT, marginTop: 7, lineHeight: 1.5 }}>{f.help}</div>}
                </div>
              ))}
            </div>

            {err && <p style={{ fontSize: 13, color: RUBY, margin: '18px 0 0', fontWeight: 500 }}>{err}</p>}

            {def.fields.length > 0 && (
              <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 10, marginTop: 24, paddingTop: 18, borderTop: '1px solid ' + HAIR }}>
                <button onClick={onClose} style={{ background: 'transparent', border: '1px solid rgba(35,34,32,.16)', color: '#5C5950', borderRadius: 999, padding: '11px 20px', fontSize: 13.5, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>Annuler</button>
                <button onClick={submit} disabled={busy} style={{ background: RUBY, color: '#fff', border: 'none', borderRadius: 999, padding: '11px 24px', fontSize: 13.5, fontWeight: 600, cursor: busy ? 'default' : 'pointer', opacity: busy ? 0.7 : 1, fontFamily: 'inherit' }}>
                  {busy ? 'Envoi…' : 'Envoyer mes réponses'}
                </button>
              </div>
            )}
          </>
        )}
      </div>
    </div>,
    document.body
  )
}

/** Le champ de saisie correspondant au type de réponse choisi dans le CRM. */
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
    return <textarea value={s} onChange={(e) => onChange(e.target.value)} style={{ ...style, minHeight: 96, resize: 'vertical', lineHeight: 1.5 }} />
  }
  if (f.ftype === 'number') {
    return <input value={s} onChange={(e) => onChange(e.target.value)} inputMode="numeric" style={style} />
  }
  if (f.ftype === 'date') {
    return <input type="date" value={s} onChange={(e) => onChange(e.target.value)} style={style} />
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
    // Liste verticale : un trimestre par ligne, plus lisible qu'un nuage de pastilles.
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
          <label key={o} style={{ display: 'flex', alignItems: 'center', gap: 10, fontSize: 13.5, color: INK, cursor: 'pointer', background: '#fff', border: '1px solid ' + (arr.includes(o) ? RUBY : 'rgba(35,34,32,.16)'), borderRadius: 10, padding: '10px 13px' }}>
            <input type="checkbox" checked={arr.includes(o)} onChange={() => onToggle(o)} style={{ width: 16, height: 16, accentColor: RUBY }} />
            {o}
          </label>
        ))}
      </div>
    )
  }
  return <input value={s} onChange={(e) => onChange(e.target.value)} style={style} />
}

const pill = (on: boolean): React.CSSProperties => ({
  background: on ? RUBY : '#fff', color: on ? '#fff' : '#5C5950',
  border: '1px solid ' + (on ? RUBY : 'rgba(35,34,32,.16)'), borderRadius: 999,
  padding: '9px 18px', fontSize: 13.5, fontWeight: 500, cursor: 'pointer', fontFamily: 'inherit',
})

const frDate = (iso: string) => {
  const d = new Date(iso.replace(' ', 'T'))
  return isNaN(d.getTime()) ? iso : d.toLocaleDateString('fr-BE', { day: '2-digit', month: 'long', year: 'numeric' })
}


/* ---- Types structurés ----------------------------------------------------
 * Les valeurs restent des chaînes lisibles : c'est ce que la fiche CRM
 * affiche telle quelle, et ce que le candidat retrouve pré-rempli. */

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

/** Trimestres proposés : « Dès que possible » puis les 6 prochains, en toutes
 *  lettres (« 1er Trimestre 2026 ») — affichés en liste, l'un au-dessus de
 *  l'autre. */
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
const lineToExp = (l: string): Exp => {
  const parts = l.split(EXP_SEP)
  const range = (parts[0] || '').split(' → ')
  const respPart = parts.slice(2).find((p) => p.startsWith(RESP_PREFIX))
  return {
    from: labelToMonth(range[0] || ''),
    to: range[1] === "aujourd'hui" ? '' : labelToMonth(range[1] || ''),
    poste: parts[1] || '',
    // Anciennes réponses : la case cochée s'écrivait « responsabilités d'équipe ».
    resp: respPart ? respPart.slice(RESP_PREFIX.length) : (parts.includes("responsabilités d'équipe") ? "responsabilités d'équipe" : ''),
  }
}

/** Parcours professionnel : les 3 dernières expériences (période, poste,
 *  responsabilités), de la plus récente à la plus ancienne.
 *
 *  Les lignes vivent dans un état local : la valeur sérialisée ne retient que
 *  les expériences renseignées, donc une ligne tout juste ajoutée (encore
 *  vide) disparaissait aussitôt si on la dérivait de la valeur — le bouton
 *  « + Ajouter » semblait ne rien faire. */
const MAX_EXPERIENCES = 3
function ExperienceField({ value, onChange, style }: { value: string; onChange: (v: string) => void; style: React.CSSProperties }) {
  const [entries, setEntries] = useState<Exp[]>(() =>
    (value.trim() ? value.split('\n').map(lineToExp) : [{ from: '', to: '', poste: '', resp: '' }]).slice(0, MAX_EXPERIENCES))
  const emit = (list: Exp[]) => {
    setEntries(list)
    onChange(list.filter((e) => e.poste.trim() !== '' || e.from !== '').map(expToLine).join('\n'))
  }
  const patch = (i: number, p: Partial<Exp>) => emit(entries.map((e, ei) => (ei === i ? { ...e, ...p } : e)))
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
      <div style={{ fontSize: 12.5, color: MUT, lineHeight: 1.5 }}>
        Vos <b style={{ color: INK }}>3 dernières expériences professionnelles</b>, de la plus récente à la plus ancienne.
      </div>
      {entries.map((e, i) => (
        <div key={i} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.14)', borderRadius: 12, padding: '12px 13px' }}>
          <div style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap', marginBottom: 9 }}>
            <label style={{ fontSize: 12.5, color: MUT, display: 'flex', alignItems: 'center', gap: 6 }}>
              De <input type="month" value={e.from} onChange={(ev) => patch(i, { from: ev.target.value })} style={{ ...style, width: 'auto', padding: '8px 10px' }} />
            </label>
            {/* « Poste actuel » n'a de sens que sur l'expérience la plus récente
                (la première) : cochée, elle n'a pas de mois de fin. */}
            {!(i === 0 && e.to === '') && (
              <label style={{ fontSize: 12.5, color: MUT, display: 'flex', alignItems: 'center', gap: 6 }}>
                à <input type="month" value={e.to} onChange={(ev) => patch(i, { to: ev.target.value })} style={{ ...style, width: 'auto', padding: '8px 10px' }} />
              </label>
            )}
            {i === 0 && (
              <label style={{ fontSize: 12.5, color: INK, display: 'flex', alignItems: 'center', gap: 6, cursor: 'pointer' }}>
                <input type="checkbox" checked={e.to === ''} onChange={(ev) => patch(i, { to: ev.target.checked ? '' : e.from })} style={{ width: 15, height: 15, accentColor: RUBY }} />
                Poste actuel
              </label>
            )}
          </div>
          <input value={e.poste} onChange={(ev) => patch(i, { poste: ev.target.value })} placeholder="Poste occupé — ex. Responsable de magasin" style={{ ...style, marginBottom: 9 }} />
          <input value={e.resp} onChange={(ev) => patch(i, { resp: ev.target.value })}
            placeholder="Responsabilités — ex. équipe de 6 personnes, ouverture/fermeture, gestion des stocks" style={style} />
          {entries.length > 1 && (
            <button type="button" onClick={() => emit(entries.filter((_, ei) => ei !== i))}
              style={{ marginTop: 9, background: 'transparent', border: 'none', color: RUBY, fontSize: 12, fontWeight: 600, cursor: 'pointer', padding: 0, fontFamily: 'inherit' }}>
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
        <div style={{ fontSize: 12, color: FNT }}>Maximum {MAX_EXPERIENCES} expériences — indiquez les plus significatives.</div>
      )}
    </div>
  )
}
