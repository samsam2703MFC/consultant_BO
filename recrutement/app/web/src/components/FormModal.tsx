import { useEffect, useState } from 'react'
import { createPortal } from 'react-dom'
import { api, ApiError, type FormDef, type FormField } from '../lib/api'
import { RUBY, INK, MUT, HAIR } from '../lib/theme'
import { Field, SectionTitre, reperes, lireBrouillon, ecrireBrouillon, effacerBrouillon, brouillonUtile } from './FormFields'
import { locale, t, useLang, useT, type Lang } from '../lib/i18n'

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
  // Le créneau ne vit pas dans `values` : le serveur le verrouille séparément.
  const [slotId, setSlotId] = useState(0)
  const [done, setDone] = useState(false)
  const [repris, setRepris] = useState(false)
  // Le brouillon ne s'écrit qu'après une saisie : relire les réponses
  // envoyées ne doit pas en fabriquer un.
  const [touche, setTouche] = useState(false)
  const lang = useLang()
  const T = useT()
  useEffect(() => {
    if (touche && !done) ecrireBrouillon('f.' + formId, values)
  }, [values, touche, done, formId])

  // Relu quand la langue change : intitulés, aide et options arrivent traduits
  // du serveur. Les réponses déjà saisies sont des valeurs françaises : elles
  // restent valables d'une langue à l'autre.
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
      // Un brouillon resté sur l'appareil l'emporte sur les réponses déjà
      // envoyées : c'est le travail en cours, pas encore parti.
      const b = lireBrouillon('f.' + formId)
      setValues(brouillonUtile(b) ? { ...v, ...b } : v)
      if (brouillonUtile(b)) setRepris(true)
    }).catch((e) => {
      if (!alive) return
      setLoadErr(e instanceof ApiError && e.status === 403 ? T.formNotOpen : T.formUnavailable)
    })
    return () => { alive = false }
    // T suit lang : seule la langue relance la lecture.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [formId, lang])

  // Échap ferme, comme partout ailleurs dans l'espace.
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') onClose() }
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [onClose])

  const set = (id: number, v: string | string[]) => { setTouche(true); setValues((s) => ({ ...s, [String(id)]: v })) }
  const toggleMulti = (id: number, opt: string) => { setTouche(true); setValues((s) => {
    const cur = Array.isArray(s[String(id)]) ? (s[String(id)] as string[]) : []
    return { ...s, [String(id)]: cur.includes(opt) ? cur.filter((o) => o !== opt) : [...cur, opt] }
  }) }

  const submit = async () => {
    if (!def || busy) return
    // Contrôle local pour éviter un aller-retour ; le serveur revérifie.
    const missing = def.fields.find((f) => {
      // Le rendez-vous se vérifie sur le créneau retenu, pas sur `values`.
      // Un créneau demandé DOIT être choisi, que le champ porte ou non la
      // case « obligatoire » : valider sans heure ne veut rien dire, et le
      // serveur refuse désormais aussi (rdv_exiger).
      if (f.ftype === 'rendezvous') return slotId <= 0
      if (f.ftype === 'section') return false
      const v = values[String(f.id)]
      return f.required && (Array.isArray(v) ? v.length === 0 : !String(v ?? '').trim())
    })
    if (missing) {
      setErr(missing.ftype === 'rendezvous' ? T.pickSlot : T.fieldRequired(missing.label))
      return
    }
    setBusy(true); setErr('')
    try {
      await api.submitForm(def.id, values, slotId || undefined)
      effacerBrouillon('f.' + formId)
      setDone(true)
      onSaved()
    } catch (e) {
      const d = e instanceof ApiError ? (e.detail as { message?: string } | null) : null
      setErr(d?.message || T.sendImpossible)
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
        <button onClick={onClose} aria-label={T.close} style={{ position: 'absolute', top: 12, right: 14, width: 34, height: 34, borderRadius: '50%', border: 'none', background: 'transparent', color: MUT, fontSize: 22, lineHeight: 1, cursor: 'pointer' }}>×</button>

        {loadErr && <p style={{ fontSize: 14, color: RUBY, margin: 0, lineHeight: 1.6 }}>{loadErr}</p>}
        {!loadErr && !def && <p style={{ fontSize: 14, color: MUT, margin: 0 }}>{T.loading}</p>}

        {def && done && (
          <div style={{ textAlign: 'center', padding: '10px 0' }}>
            <div style={{ width: 52, height: 52, margin: '0 auto 18px', borderRadius: '50%', background: RUBY, display: 'inline-flex', alignItems: 'center', justifyContent: 'center' }}>
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#F2C9A0" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round"><path d="M5 13l4 4L19 7" /></svg>
            </div>
            <h3 style={{ fontWeight: 400, fontSize: 22, margin: '0 0 10px' }}>{T.savedTitle}</h3>
            <p style={{ fontSize: 14, color: MUT, lineHeight: 1.6, margin: '0 auto', maxWidth: '34ch' }}>
              {T.savedBody}
            </p>
            <button onClick={onClose} style={{ marginTop: 22, background: RUBY, color: '#fff', border: 'none', borderRadius: 999, padding: '12px 26px', fontSize: 13.5, fontWeight: 600, cursor: 'pointer', font: 'inherit', fontFamily: 'inherit' }}>{T.close}</button>
          </div>
        )}

        {def && !done && (
          <>
            <p style={{ fontSize: 11, letterSpacing: '.22em', textTransform: 'uppercase', color: MUT, fontWeight: 500, margin: '0 0 12px' }}>{T.questionnaire}</p>
            <h3 style={{ fontWeight: 400, fontSize: 25, letterSpacing: '-.02em', lineHeight: 1.2, margin: 0 }}>{def.name}</h3>
            {def.intro && <p style={{ fontSize: 14, color: MUT, lineHeight: 1.6, margin: '10px 0 0', whiteSpace: 'pre-line' }}>{def.intro}</p>}
            {(repris || def.fields.length > 8) && (
              <div style={{ background: '#E6F0E4', color: '#1A6629', borderRadius: 9, padding: '8px 12px', fontSize: 12, fontWeight: 600, lineHeight: 1.5, marginTop: 14 }}>
                {repris ? T.draftRestored + ' ' : ''}{T.draftKept}
              </div>
            )}
            {def.submittedAt && (
              <span style={{ display: 'inline-flex', alignItems: 'center', gap: 7, marginTop: 14, background: '#E7F2EA', border: '1px solid rgba(26,102,41,.2)', color: '#1A6629', borderRadius: 999, padding: '6px 13px', fontSize: 12, fontWeight: 600 }}>
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2.2} strokeLinecap="round" strokeLinejoin="round"><path d="M5 13l4 4L19 7" /></svg>
                {T.alreadySent(fmtDate(def.submittedAt, lang))}
              </span>
            )}

            {def.fields.length === 0 && (
              <p style={{ fontSize: 14, color: MUT, lineHeight: 1.6, marginTop: 20 }}>
                {T.noQuestions}
              </p>
            )}

            {/* Une question = un bloc aéré : numéro rubis, intitulé net, aide en
                retrait — la hiérarchie visuelle suit celle du reste du portail. */}
            <div style={{ display: 'flex', flexDirection: 'column', gap: 26, marginTop: 26 }}>
              {def.fields.map((f, i) => f.ftype === 'section' ? (
                <SectionTitre key={f.id} label={f.label} help={f.help} n={reperes(def.fields).par[i].section ?? 0}
                  total={reperes(def.fields).total} premier={i === 0} L={t(lang)} />
              ) : (
                <div key={f.id}>
                  <label style={{ display: 'flex', alignItems: 'baseline', gap: 9, fontSize: 15, color: INK, fontWeight: 600, marginBottom: 10, lineHeight: 1.4, letterSpacing: '-.01em' }}>
                    <span style={{ color: RUBY, fontWeight: 600, flex: '0 0 auto', fontVariantNumeric: 'tabular-nums' }}>{reperes(def.fields).par[i].question}.</span>
                    <span style={{ minWidth: 0 }}>
                      {f.label}
                      {f.required && <span style={{ color: RUBY, marginLeft: 4 }}>*</span>}
                    </span>
                  </label>
                  <Field f={f} value={values[String(f.id)]} onChange={(v) => set(f.id, v)} onToggle={(o) => toggleMulti(f.id, o)} style={inputStyle}
                    slots={def.slots ?? []} slotId={slotId} onSlot={setSlotId} />
                  {f.help && <div style={{ fontSize: 12.5, color: MUT, marginTop: 7, lineHeight: 1.5 }}>{f.help}</div>}
                </div>
              ))}
            </div>

            {err && <p style={{ fontSize: 13, color: RUBY, margin: '18px 0 0', fontWeight: 500 }}>{err}</p>}

            {def.fields.length > 0 && (
              <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 10, marginTop: 24, paddingTop: 18, borderTop: '1px solid ' + HAIR }}>
                <button onClick={onClose} style={{ background: 'transparent', border: '1px solid rgba(35,34,32,.16)', color: '#5C5950', borderRadius: 999, padding: '11px 20px', fontSize: 13.5, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>{T.cancel}</button>
                <button onClick={submit} disabled={busy} style={{ background: RUBY, color: '#fff', border: 'none', borderRadius: 999, padding: '11px 24px', fontSize: 13.5, fontWeight: 600, cursor: busy ? 'default' : 'pointer', opacity: busy ? 0.7 : 1, fontFamily: 'inherit' }}>
                  {busy ? T.sending : T.send}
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

/** Date lisible de l'envoi précédent, pour l'entête du questionnaire. */
const fmtDate = (iso: string, lang: Lang) => {
  const d = new Date(iso.replace(' ', 'T'))
  return isNaN(d.getTime()) ? iso : d.toLocaleDateString(locale(lang), { day: '2-digit', month: 'long', year: 'numeric' })
}
