/**
 * Lire les réponses à un questionnaire dans la langue du candidat (client, déc. 2026 : « dans le questionnaire,
 * mettre les questions dans le CRM en néerlandais » — choix : la lecture des réponses, bascule FR | NL).
 *
 * Le questionnaire est écrit en français dans le CRM ; le candidat néerlandophone l'a lu en néerlandais (le cache
 * des traductions, `crm_translations`, contexte « questionnaire »). Les réponses arrivent avec le libellé FRANÇAIS
 * de chaque question, et les VALEURS des choix en français (le score en dépend) : on les remet ici dans sa langue,
 * en lisant le MÊME cache (`/translations/lire`). Rien n'est traduit à l'ouverture : un texte sans traduction reste
 * en français, surligné et compté, avec « ✨ Traduire les N » (même règle que l'aperçu du questionnaire).
 * Ce que le candidat a TAPÉ lui-même (texte libre) reste tel quel.
 */
import { useEffect, useState } from 'react'
import type { FormAnswerSet } from './api'
import { reponseLisible } from './data'
import { lireTraductions, traduireLot, type Lang } from './langue'

type Reponse = { label: string; value: string; ftype: string }

/** Les types dont la valeur est un texte du questionnaire (option), pas une saisie du candidat. */
const A_OPTIONS = new Set(['choice', 'multi', 'dispo'])
const SEP = ' · '

const OUI_NON: Record<Lang, Record<string, string>> = {
  fr: {}, nl: { Oui: 'Ja', Non: 'Nee' }, en: { Oui: 'Yes', Non: 'No' },
}
const JOURS: Record<string, [string, string]> = {
  Lundi: ['Maandag', 'Monday'], Mardi: ['Dinsdag', 'Tuesday'], Mercredi: ['Woensdag', 'Wednesday'],
  Jeudi: ['Donderdag', 'Thursday'], Vendredi: ['Vrijdag', 'Friday'], Samedi: ['Zaterdag', 'Saturday'], Dimanche: ['Zondag', 'Sunday'],
}

/** Une ligne de disponibilités : « Mercredi 21/10/2026 : Matin (9 h – 12 h) · Soir » → jour, date, moments. */
const ligneDispo = (l: string) => /^(\S+)\s+(\S+)\s*:\s*(.*)$/.exec(l)

/** Les textes du questionnaire que porte une série de réponses (nom, questions, options choisies). */
function textesDe(set: FormAnswerSet): string[] {
  const t: string[] = [set.formName]
  for (const a of set.answers) {
    t.push(a.label)
    if (!A_OPTIONS.has(a.ftype) || !a.value.trim()) continue
    if (a.ftype === 'dispo') {
      for (const l of a.value.split('\n')) { const m = ligneDispo(l.trim()); if (m) t.push(...m[3].split(SEP)) }
    } else t.push(...a.value.split(SEP))
  }
  return [...new Set(t.map((x) => x.trim()).filter(Boolean))]
}

export function useReponsesTraduites(set: FormAnswerSet | null, lang: Lang) {
  const [trad, setTrad] = useState<Map<string, string> | null>(null)
  const [tour, setTour] = useState(0)
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState('')
  const textes = set ? textesDe(set) : []
  const cle = lang + '|' + textes.join('\u0001')

  useEffect(() => {
    let vivant = true
    if (lang === 'fr' || !textes.length) { setTrad(new Map()); return }
    setTrad(null)
    void lireTraductions(textes, lang).then((l) => {
      if (vivant) setTrad(new Map(l.filter((x) => x.txt.trim()).map((x) => [x.fr, x.txt])))
    })
    return () => { vivant = false }
  }, [cle, tour]) // eslint-disable-line react-hooks/exhaustive-deps

  const t = trad ?? new Map<string, string>()
  const manquants = lang === 'fr' ? [] : textes.filter((x) => !t.has(x))

  /** Un texte du questionnaire dans la langue choisie ; surligné s'il reste en français. */
  const tx = (fr: string): React.ReactNode => {
    const v = fr.trim()
    if (!v || lang === 'fr') return fr
    const d = t.get(v)
    return d ?? <mark title="Pas encore traduit : en français pour l'instant" style={{ background: '#FBE7C2', color: 'inherit', borderRadius: 3, padding: '0 2px' }}>{fr}</mark>
  }
  /** La valeur d'une réponse : options traduites, saisie du candidat telle quelle. */
  const valeur = (a: Reponse): React.ReactNode => {
    const brut = reponseLisible(a)
    if (lang === 'fr') return brut
    if (a.ftype === 'bool') return OUI_NON[lang][a.value.trim()] ?? brut
    if (a.ftype === 'date') return brut.replace(/ ans\)$/, lang === 'nl' ? ' jaar)' : ' years)')
    if (!A_OPTIONS.has(a.ftype)) return brut
    const parts = (s: string) => s.split(SEP).map((p, i) => <span key={i}>{i ? SEP : ''}{tx(p)}</span>)
    if (a.ftype === 'dispo') {
      return a.value.split('\n').map((l, i) => {
        const m = ligneDispo(l.trim())
        if (!m) return <div key={i}>{l}</div>
        const j = JOURS[m[1]]
        return <div key={i}>{j ? j[lang === 'nl' ? 0 : 1] : m[1]} {m[2]} : {parts(m[3])}</div>
      })
    }
    return parts(a.value)
  }
  const traduire = async () => {
    setBusy(true); setMsg('')
    const r = await traduireLot(manquants, lang, undefined, 'questionnaire')
    setBusy(false)
    if (!r.ok) setMsg("La traduction automatique n'a pas abouti (IA non configurée ou sans crédit). Écrivez-les dans Paramètres → Recrutement → Questionnaires → le questionnaire → 🌐 Traductions.")
    setTour((n) => n + 1)
  }
  return { pret: trad != null, tx, valeur, manquants, traduire, busy, msg }
}

/** FR | NL (ou FR | EN) : la langue de lecture des réponses — celle du candidat d'office. */
export function BasculeLangue({ langCandidat, lang, onLang }: { langCandidat: Lang; lang: Lang; onLang: (l: Lang) => void }) {
  if (langCandidat === 'fr') return null
  return (
    <span role="group" aria-label="Langue des questions" title="Les questions et les choix dans la langue du candidat, ou en français"
      style={{ display: 'inline-flex', border: '1px solid #E6E0D8', borderRadius: 7, overflow: 'hidden', flex: '0 0 auto' }}>
      {(['fr', langCandidat] as Lang[]).map((l) => (
        <button key={l} type="button" onClick={() => onLang(l)} aria-pressed={lang === l}
          style={{ border: 'none', background: lang === l ? '#8D1D2C' : '#fff', color: lang === l ? '#fff' : '#5C5852', padding: '4px 10px', fontSize: 11.5, cursor: 'pointer', fontFamily: 'inherit' }}>
          {l.toUpperCase()}
        </button>
      ))}
    </span>
  )
}

/** « N textes pas encore traduits · ✨ Traduire les N » sous l'en-tête, seulement quand il en manque. */
export function ManquantsTrad({ r }: { r: ReturnType<typeof useReponsesTraduites> }) {
  if (!r.pret || !r.manquants.length) return r.msg ? <div style={{ fontSize: 12, color: '#9B2C2C', marginTop: 8 }}>{r.msg}</div> : null
  return (
    <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', marginTop: 8, fontSize: 12, color: '#7A5207' }}>
      <span>{r.manquants.length} texte{r.manquants.length > 1 ? 's' : ''} du questionnaire pas encore traduit{r.manquants.length > 1 ? 's' : ''} : en français, surligné{r.manquants.length > 1 ? 's' : ''}.</span>
      <button type="button" onClick={() => void r.traduire()} disabled={r.busy}
        style={{ border: '1px solid #E6E0D8', background: '#fff', color: '#5C5852', borderRadius: 8, padding: '4px 10px', fontSize: 12, cursor: r.busy ? 'default' : 'pointer', fontFamily: 'inherit' }}>
        {r.busy ? 'Traduction…' : `✨ Traduire les ${r.manquants.length}`}
      </button>
      {r.msg && <span style={{ color: '#9B2C2C' }}>{r.msg}</span>}
    </div>
  )
}

/** Le corps de la fenêtre des réponses (fiche, lien `#candidat=…&form=`) : en-tête, bascule FR | NL, réponses. */
export function CorpsReponses({ cand, set, langCandidat, recues, photo, action }: {
  cand: string; set: FormAnswerSet; langCandidat: Lang; recues: string
  photo: string | null
  action: (a: Reponse) => React.ReactNode
}) {
  const [lang, setLang] = useState<Lang>(langCandidat)
  const tr = useReponsesTraduites(set, lang)
  return <>
    <div style={{ fontSize: '10.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400, marginBottom: 5 }}>Réponses · {cand}</div>
    <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', paddingRight: 30 }}>
      <div style={{ fontSize: '18px', fontWeight: 400, letterSpacing: '-.01em', flex: '1 1 200px' }}>{tr.tx(set.formName)}</div>
      <BasculeLangue langCandidat={langCandidat} lang={lang} onLang={setLang} />
    </div>
    <div style={{ fontSize: '11.5px', color: '#7A736A', marginTop: 3, marginBottom: lang !== 'fr' && tr.manquants.length ? 4 : 16 }}>Reçues le {recues}</div>
    {lang !== 'fr' && <div style={{ marginBottom: 12 }}><ManquantsTrad r={tr} /></div>}
    <div style={{ display: 'flex', flexDirection: 'column', gap: 11 }}>
      {set.answers.map((a, i) => {
        const act = action(a)
        return (
          <div key={i} style={{ background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 10, padding: '10px 13px', ...(act ? { borderColor: 'rgba(141,29,44,.28)', background: '#FBF9F5' } : {}) }}>
            <div style={{ fontSize: '11.5px', color: '#7A736A', marginBottom: 3 }}>{tr.tx(a.label)}</div>
            <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap' }}>
              <div style={{ fontSize: '13.5px', color: '#1C1A17', lineHeight: 1.55, whiteSpace: 'pre-wrap', flex: 1, minWidth: 150 }}>
                {a.ftype === 'photo' && a.value.trim() !== '' && photo
                  ? <img src={photo} alt={`Photo de ${cand}`} style={{ width: 140, height: 140, objectFit: 'cover', borderRadius: 10, display: 'block', border: '1px solid rgba(34,34,34,.1)' }} />
                  : a.value.trim() !== '' ? tr.valeur(a) : <span style={{ color: '#B8B2A8' }}>— sans réponse —</span>}
              </div>
              {act}
            </div>
          </div>
        )
      })}
    </div>
  </>
}
