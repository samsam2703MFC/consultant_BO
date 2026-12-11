/**
 * « Questionnaires » du rail (client, nov. 2026 : « lorsqu'un candidat a rempli son questionnaire, je dois le voir
 * dans le rail, comme les nouveaux candidats » — maquette B retenue : un rond vert dans les raccourcis + l'entrée
 * du menu). La liste du milieu est celle de l'écran Candidats (périmètre `questionnaires`) ; ce volet de droite montre
 * les réponses du candidat choisi, le questionnaire le plus récent d'abord. On AGIT sur la fiche
 * (« Ouvrir la fiche › ») : la règle « une seule surface pour le parcours » tient.
 */
import { useEffect, useRef, useState } from 'react'
import { listFormAnswers, type FormAnswerSet } from './api'
import { type Candidate } from './data'
import { initialesDe } from './VueCandidats'
import { BasculeLangue, ManquantsTrad, useReponsesTraduites } from './reponsesLangue'
import type { Lang } from './langue'

export const VERT = '#1A6629'
const MUT = '#7A736A'
const LIGNE = '#E6E0D8'

const quand = (iso: string): string => {
  const t = new Date(iso.replace(' ', 'T')).getTime()
  if (!Number.isFinite(t)) return iso
  const d = new Date(t), auj = new Date()
  const hm = d.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })
  if (d.toDateString() === auj.toDateString()) return `aujourd’hui à ${hm}`
  const hier = new Date(auj); hier.setDate(auj.getDate() - 1)
  if (d.toDateString() === hier.toDateString()) return `hier à ${hm}`
  return `le ${d.toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit', year: 'numeric' })} à ${hm}`
}

export function ReponsesVolet({ c, sousTitre, aLire, photo, action, onFiche, onLu, rev }: {
  c: Candidate
  /** « Anderlues · étape 4/8 · Prise de contact… » */
  sousTitre: string
  aLire: boolean
  photo: string | null
  /** « 📅 Mettre à l'agenda » d'une réponse de créneau (la même que la fenêtre des réponses). */
  action: (a: { label: string; value: string; ftype?: string }) => React.ReactNode
  onFiche: () => void
  /** Ses réponses sont restées affichées : elles sont LUES (il quitte « À lire »). */
  onLu?: () => void
  /** Change quand une réponse arrive : on relit. */
  rev: number
}) {
  const email = (c.email ?? '').trim()
  const [sets, setSets] = useState<FormAnswerSet[] | null>(null)
  const [choix, setChoix] = useState(0)
  useEffect(() => {
    let vivant = true
    setSets(null); setChoix(0)
    void listFormAnswers(email).then((l) => {
      if (!vivant) return
      setSets([...l].sort((a, b) => (new Date(b.submittedAt.replace(' ', 'T')).getTime() || 0) - (new Date(a.submittedAt.replace(' ', 'T')).getTime() || 0)))
    })
    return () => { vivant = false }
  }, [email, rev])
  const set = sets?.[choix] ?? null
  // Les questions dans la langue du candidat d'office (FR | NL), ce qu'il a lu en remplissant.
  const langC: Lang = c.lang === 'nl' || c.lang === 'en' ? c.lang : 'fr'
  const [langL, setLangL] = useState<Lang>(langC)
  useEffect(() => setLangL(langC), [c.name, langC])
  const tr = useReponsesTraduites(set, langL)
  // Lu = ses réponses affichées un instant (pas un simple passage de la souris
  // sur la liste) : le volet garde ce candidat, la liste « À lire » le perd.
  const luRef = useRef(onLu)
  luRef.current = onLu
  const charge = !!sets?.length
  useEffect(() => {
    if (!charge || !aLire) return
    const t = window.setTimeout(() => luRef.current?.(), 1500)
    return () => window.clearTimeout(t)
  }, [charge, aLire, c.name])
  const tel = (c.phone ?? '').replace(/[^\d+]/g, '')
  return (
    <div style={{ padding: '22px 26px 40px' }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap' }}>
        {photo
          ? <img src={photo} alt="" style={{ width: 44, height: 44, borderRadius: '50%', objectFit: 'cover', flex: '0 0 auto' }} />
          : <span style={{ width: 44, height: 44, borderRadius: '50%', background: '#E6E0D8', color: '#5C5852', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 13, flex: '0 0 auto' }}>{initialesDe(c.name)}</span>}
        <div style={{ flex: '1 1 220px', minWidth: 0 }}>
          <div style={{ fontSize: 20, display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
            {c.name}
            {aLire && <span title="Rempli, et ses réponses n'ont pas encore été lues : il quitte « À lire » dès qu'on les lit (ou au premier geste : appel consigné, note, e-mail, étape)"
              style={{ width: 64, textAlign: 'center', fontSize: '10.5px', background: VERT, color: '#fff', borderRadius: 6, padding: '2px 0' }}>À lire</span>}
          </div>
          <div style={{ fontSize: 12, color: MUT, marginTop: 2 }}>{sousTitre}</div>
        </div>
        {tel && <a href={`tel:${tel}`} style={{ border: `1px solid ${LIGNE}`, background: '#fff', color: '#1C1A17', borderRadius: 8, padding: '7px 12px', fontSize: '12.5px', textDecoration: 'none', whiteSpace: 'nowrap' }}>📞 {c.phone}</a>}
        <button type="button" onClick={onFiche} style={{ border: 'none', background: '#8D1D2C', color: '#fff', borderRadius: 8, padding: '8px 14px', fontSize: '12.5px', cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>Ouvrir la fiche ›</button>
      </div>
      {sets && sets.length > 1 && (
        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginTop: 16 }}>
          {sets.map((x, i) => (
            <button key={x.formId + x.submittedAt} type="button" onClick={() => setChoix(i)} aria-pressed={i === choix}
              style={{ border: `1px solid ${i === choix ? VERT : LIGNE}`, background: i === choix ? VERT : '#fff', color: i === choix ? '#fff' : '#5C5852', borderRadius: 8, padding: '5px 11px', fontSize: 12, cursor: 'pointer', fontFamily: 'inherit' }}>
              {x.formName}
            </button>
          ))}
        </div>
      )}
      <div style={{ marginTop: 16, background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 12, overflow: 'hidden' }}>
        {sets == null && <div style={{ padding: 18, fontSize: 13, color: MUT }}>Lecture des réponses…</div>}
        {sets != null && !set && <div style={{ padding: 18, fontSize: 13, color: MUT }}>{email ? 'Aucune réponse trouvée pour cette adresse.' : 'Pas d’adresse e-mail sur la fiche : ses réponses ne peuvent pas lui être rattachées.'}</div>}
        {set && <>
          <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '12px 16px', background: '#F1F7F2', borderBottom: '1px solid rgba(26,102,41,.18)', color: VERT, flexWrap: 'wrap' }}>
            <span aria-hidden>📝</span>
            <span style={{ flex: '1 1 200px', fontSize: 15 }}>{tr.tx(set.formName)}</span>
            <span style={{ fontSize: 12, color: MUT }}>rempli {quand(set.submittedAt)}</span>
            <BasculeLangue langCandidat={langC} lang={langL} onLang={setLangL} />
          </div>
          {langL !== 'fr' && <div style={{ padding: '0 16px 8px' }}><ManquantsTrad r={tr} /></div>}
          {set.answers.map((a, i) => {
            const act = action(a)
            return (
              <div key={i} className="crm-qv-ligne" style={{ display: 'flex', gap: 16, padding: '9px 16px', borderTop: i ? '1px solid rgba(34,34,34,.06)' : 'none', fontSize: 13, alignItems: 'baseline' }}>
                <span className="crm-qv-q" style={{ width: 240, flex: '0 0 auto', color: MUT }}>{tr.tx(a.label)}</span>
                <span style={{ flex: '1 1 auto', minWidth: 0, whiteSpace: 'pre-wrap', lineHeight: 1.5 }}>
                  {a.ftype === 'photo' && a.value.trim() !== '' && photo
                    ? <img src={photo} alt={`Photo de ${c.name}`} style={{ width: 120, height: 120, objectFit: 'cover', borderRadius: 10, display: 'block', border: `1px solid ${LIGNE}` }} />
                    : a.value.trim() !== '' ? tr.valeur(a) : <span style={{ color: '#B8B2A8' }}>— sans réponse —</span>}
                </span>
                {act && <span style={{ flex: '0 0 auto' }}>{act}</span>}
              </div>
            )
          })}
        </>}
      </div>
    </div>
  )
}
