import { useEffect, useState } from 'react'
import { RUBY, INK, MUT, FNT } from '../lib/theme'
import { api } from '../lib/api'
import type { Candidate } from '../lib/types'
import type { FormDef, FormField } from '../lib/api'
import FormModal from '../components/FormModal'
import { lireDispo, jourLong } from '../components/FormFields'
import { t, useLang, useT, type Lang } from '../lib/i18n'

/** « 2026-07-30 » → « 30 juillet 2026 » (« 30 juli 2026 », « 30 July 2026 »). */
const longDate = (iso: string, lang: Lang): string => {
  const [y, m, d] = iso.split('-').map(Number)
  const months = t(lang).months
  return m >= 1 && m <= 12 ? `${d} ${months[m - 1]} ${y}` : iso
}

/**
 * Une réponse enregistrée, relue dans la langue du candidat. La valeur stockée
 * est française (c'est elle que le CRM note) : on retrouve son libellé traduit
 * parmi les options de la question, et « Oui »/« Non » dans le dictionnaire.
 * Le texte libre reste tel que le candidat l'a écrit.
 */
const shownAnswer = (f: FormField, v: string, lang: Lang): string => {
  if (lang === 'fr') return v
  const L = t(lang)
  if (f.ftype === 'bool') return v === 'Oui' ? L.yes : v === 'Non' ? L.no : v
  if (f.ftype === 'choice' || f.ftype === 'multi') {
    const one = (x: string) => { const i = f.options.indexOf(x); return i >= 0 ? (f.optionLabels?.[i] || x) : x }
    return f.ftype === 'multi' ? v.split(' · ').map(one).join(' · ') : one(v)
  }
  // Formats écrits par les champs structurés (FormFields), en français.
  if (f.ftype === 'periode') {
    const m = v.match(/^de (\S+) à (\S+)$/)
    return m ? `${L.from} ${m[1]} ${L.to} ${m[2]}` : v
  }
  if (f.ftype === 'trimestre') {
    if (v === 'Dès que possible') return L.asap
    const m = v.match(/^(1er|2e|3e|4e) Trimestre (\d{4})$/)
    return m ? L.quarter(['1er', '2e', '3e', '4e'].indexOf(m[1]) + 1, Number(m[2])) : v
  }
  if (f.ftype === 'photo') return v === 'Photo jointe' ? L.photoAttached : v
  if (f.ftype === 'experience') {
    return v.split('\n').map((l) => l.replace(" → aujourd'hui", ` → ${L.today}`).replace(' · Responsabilités : ', ' · ' + L.respPrefix)).join('\n')
  }
  if (f.ftype === 'dispo') {
    // « Mercredi 21/10/2026 : Matin (9 h – 12 h) » → « Woensdag 21 oktober : Ochtend (9 u – 12 u) ».
    const one = (x: string) => { const i = f.options.indexOf(x); return i >= 0 ? (f.optionLabels?.[i] || x) : x }
    const jours = lireDispo(v)
    return jours.length ? jours.map((j) => jourLong(j.date, lang) + (j.moments.length ? ' : ' + j.moments.map(one).join(', ') : '')).join('\n') : v
  }
  return v
}

/**
 * Profil du candidat — son identité et tout ce qu'il a déjà transmis.
 *
 * L'ancien formulaire « Complétez votre candidature » (8 champs figés dans le
 * code) a disparu : les questions vivent dans les formulaires composés depuis
 * le CRM, et les réponses données se relisent et se corrigent ici. Ses
 * documents s'affichent à la suite (section montée par la page unique).
 */
export default function Profile({ candidate }: { candidate: Candidate }) {
  const n2 = candidate.level === 2
  // Réponses déjà données aux questionnaires du parcours.
  const [answered, setAnswered] = useState<FormDef[]>([])
  const [editFormId, setEditFormId] = useState<number | null>(null)
  const lang = useLang()
  const T = useT()
  const loadAnswered = () => {
    api.parcours().then(async (p) => {
      if (!p.ready) return
      const ids: number[] = []
      p.steps.forEach((st) => st.accessible && st.modules.forEach((m) => {
        const fid = Number((m.config as { formId?: number } | null)?.formId ?? 0)
        if (m.moduleKey === 'questionnaire' && fid > 0 && m.answeredAt && !ids.includes(fid)) ids.push(fid)
      }))
      const defs = await Promise.all(ids.map((id) => api.form(id).catch(() => null)))
      setAnswered(defs.filter((d): d is FormDef => !!d))
    }).catch(() => { /* le profil vit sans */ })
  }
  // Relu au changement de langue : intitulés traduits par le serveur.
  useEffect(loadAnswered, [lang])

  return (
    <main className="la-pad" style={{ maxWidth: 1000, margin: '0 auto', padding: '32px 28px 10px', animation: 'laUp .35s ease both' }}>
      <div style={{ marginBottom: 20 }}>
        <p style={{ fontSize: '11px', letterSpacing: '.22em', textTransform: 'uppercase', color: MUT, fontWeight: 500, margin: '0 0 12px' }}>{T.myProfile}</p>
      </div>

      <div style={{ display: 'flex', alignItems: 'center', gap: 20, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.08)', borderRadius: 18, padding: '22px 26px', flexWrap: 'wrap', marginBottom: 22 }}>
        <div style={{ width: 62, height: 62, borderRadius: '50%', background: RUBY, color: '#fff', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '19px', fontWeight: 600, flex: '0 0 auto' }}>{candidate.initials}</div>
        <div style={{ flex: 1, minWidth: 0 }}>
          <div style={{ fontSize: '22px', fontWeight: 400, letterSpacing: '-.01em' }}>{candidate.firstName} {candidate.lastName}</div>
          <div style={{ fontSize: '13px', color: MUT, marginTop: 3 }}>
            {[candidate.age ? T.ageYears(candidate.age) : '',
              // « En attente » est la valeur technique d'une zone pas encore choisie.
              (candidate.zone || '').trim().toLowerCase() === 'en attente' ? T.zonePending : candidate.zone,
              candidate.appliedOn ? T.candidateSince(longDate(candidate.appliedOn, lang)) : ''].filter(Boolean).join(' · ')}
          </div>
        </div>
        <span style={{ display: 'inline-flex', alignItems: 'center', gap: 8, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 999, padding: '9px 16px', whiteSpace: 'nowrap' }}>
          <span style={{ width: 8, height: 8, borderRadius: '50%', background: n2 ? '#1A6629' : RUBY, flex: '0 0 auto' }} />
          <span style={{ fontSize: '12.5px', color: INK, fontWeight: 500 }}>{candidate.statusLabel}</span>
        </span>
      </div>

      {answered.length > 0 ? (
        <section style={{ marginBottom: 10 }}>
          <p style={{ fontSize: '11px', letterSpacing: '.22em', textTransform: 'uppercase', color: MUT, fontWeight: 500, margin: '0 0 12px' }}>{T.yourAnswers}</p>
          <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
            {answered.map((d) => (
              <div key={d.id} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '20px 24px' }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap', marginBottom: 14 }}>
                  <span style={{ fontSize: 17 }}>📝</span>
                  <span style={{ fontSize: '15.5px', fontWeight: 600, color: INK, flex: 1, minWidth: 160 }}>{d.name}</span>
                  <button onClick={() => setEditFormId(d.id)}
                    style={{ background: '#fff', border: '1px solid rgba(35,34,32,.16)', color: '#5C5950', borderRadius: 999, padding: '8px 16px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
                    {T.editAnswers}
                  </button>
                </div>
                <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
                  {d.fields.filter((f) => f.ftype !== 'section').map((f) => {
                    const v = (d.answers[String(f.id)] ?? '').trim()
                    return (
                      <div key={f.id}>
                        <div style={{ fontSize: '12px', color: FNT, marginBottom: 2 }}>{f.label}</div>
                        <div style={{ fontSize: '13.5px', color: INK, lineHeight: 1.55, whiteSpace: 'pre-wrap' }}>
                          {v !== '' ? shownAnswer(f, v, lang) : <span style={{ color: FNT }}>{T.noAnswer}</span>}
                        </div>
                      </div>
                    )
                  })}
                </div>
              </div>
            ))}
          </div>
        </section>
      ) : (
        <p style={{ fontSize: 13.5, color: MUT, lineHeight: 1.6, margin: '0 0 10px' }}>
          {T.answersHint}
        </p>
      )}

      {editFormId !== null && (
        <FormModal formId={editFormId} onClose={() => setEditFormId(null)} onSaved={loadAnswered} />
      )}
    </main>
  )
}
