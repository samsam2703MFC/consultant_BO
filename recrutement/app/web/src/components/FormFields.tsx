/**
 * Les champs de réponse d'un questionnaire — une seule implémentation.
 *
 * Les mêmes questions sont posées à deux endroits : dans l'espace candidat
 * (FormModal) et sur la page publique (PublicForm). En avoir deux rendus
 * séparés a produit exactement ce qu'on pouvait craindre — la page publique
 * ignorait « période », « trimestre » et « parcours professionnel », et les
 * ramenait à une simple ligne de texte. Un type de réponse s'ajoute désormais
 * ici, et il apparaît partout.
 */
import { useEffect, useRef, useState } from 'react'
import type { FormField } from '../lib/api'
import { RUBY, INK, MUT, FNT } from '../lib/theme'
import { locale, t, useLang, type Lang, type Strings } from '../lib/i18n'

/**
 * Le champ de saisie correspondant au type de réponse choisi dans le CRM.
 *
 * `lang` ne change QUE l'affichage. Les valeurs émises restent en français —
 * « Oui »/« Non » et les options portent la pondération, les trimestres et les
 * périodes sont relus tels quels par la fiche CRM. Sans `lang`, le champ suit
 * la langue courante de l'espace.
 */
export type Slot = {
  id: number; startsAt: string; dayLabel: string; timeLabel: string; durationMin: number; location: string
}

export function Field({ f, value, onChange, onToggle, style, lang: langProp, slots = [], slotId = 0, onSlot }: {
  f: FormField
  value: string | string[] | undefined
  onChange: (v: string) => void
  onToggle: (opt: string) => void
  style: React.CSSProperties
  lang?: Lang
  /** Créneaux encore libres — pour le type « rendez-vous ». */
  slots?: Slot[]
  slotId?: number
  onSlot?: (id: number) => void
}) {
  const cur = useLang()
  const lang = langProp ?? cur
  const L = t(lang)
  // Libellé affiché d'une option : la traduction servie par le serveur, à la
  // même position — la valeur émise reste l'option française.
  const optLabel = (i: number, o: string) => f.optionLabels?.[i] || o
  const s = typeof value === 'string' ? value : ''
  const arr = Array.isArray(value) ? value : []

  if (f.ftype === 'textarea') {
    return <textarea value={s} onChange={(e) => onChange(e.target.value)} style={{ ...style, minHeight: 96, resize: 'vertical', lineHeight: 1.5 }} />
  }
  if (f.ftype === 'number') {
    return <input value={s} onChange={(e) => onChange(e.target.value)} inputMode="numeric" style={style} />
  }
  if (f.ftype === 'date') {
    return <DateSelect value={s} onChange={onChange} style={style} L={L} />
  }
  if (f.ftype === 'datetime') {
    return <DateHeureSelect value={s} onChange={onChange} L={L} />
  }
  if (f.ftype === 'bool') {
    return (
      <div style={{ display: 'flex', gap: 8 }}>
        {/* La valeur reste « Oui »/« Non » : les points y sont indexés. */}
        {([['Oui', L.yes], ['Non', L.no]] as const).map(([val, label]) => (
          <button key={val} type="button" onClick={() => onChange(val)} style={pill(s === val)}>{label}</button>
        ))}
      </div>
    )
  }
  if (f.ftype === 'choice') {
    return (
      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
        {f.options.map((o, i) => (
          <button key={o} type="button" onClick={() => onChange(o)} style={pill(s === o)}>{optLabel(i, o)}</button>
        ))}
      </div>
    )
  }
  if (f.ftype === 'periode') {
    return <PeriodeField value={s} onChange={onChange} style={style} L={L} />
  }
  if (f.ftype === 'trimestre') {
    // Liste verticale : un trimestre par ligne, plus lisible qu'un nuage de pastilles.
    return (
      <div style={{ display: 'flex', flexDirection: 'column', gap: 7, alignItems: 'stretch' }}>
        {quarterOptions(L).map(({ value: val, label }) => (
          <button key={val} type="button" onClick={() => onChange(val)} style={{ ...pill(s === val), textAlign: 'left', borderRadius: 10, width: '100%' }}>{label}</button>
        ))}
      </div>
    )
  }
  if (f.ftype === 'rendezvous') {
    return <SlotPicker slots={slots} chosen={slotId} onPick={(id) => onSlot?.(id)} L={L} lang={lang} />
  }
  if (f.ftype === 'experience') {
    return <ExperienceField value={s} onChange={onChange} style={style} L={L} />
  }
  if (f.ftype === 'dispo') {
    return <DispoField options={f.options} optLabel={optLabel} value={s} onChange={onChange} lang={lang} L={L} />
  }
  if (f.ftype === 'photo') {
    return <PhotoField value={s} onChange={onChange} L={L} />
  }
  // Un titre de section n'a pas de champ : il est rendu par SectionTitre.
  if (f.ftype === 'section') return null
  if (f.ftype === 'multi') {
    return (
      <div style={{ display: 'flex', flexDirection: 'column', gap: 7 }}>
        {f.options.map((o, i) => (
          <label key={o} style={{ display: 'flex', alignItems: 'center', gap: 10, fontSize: 13.5, color: INK, cursor: 'pointer', background: '#fff', border: '1px solid ' + (arr.includes(o) ? RUBY : 'rgba(35,34,32,.16)'), borderRadius: 10, padding: '10px 13px' }}>
            <input type="checkbox" checked={arr.includes(o)} onChange={() => onToggle(o)} style={{ width: 16, height: 16, accentColor: RUBY }} />
            {optLabel(i, o)}
          </label>
        ))}
      </div>
    )
  }
  return <input value={s} onChange={(e) => onChange(e.target.value)} style={style} />
}

/* ---- Photo du candidat ----------------------------------------------------
 * Prise avec le téléphone ou choisie dans les fichiers, RÉDUITE ici (1280 px
 * au plus, JPEG) avant l'envoi : une photo de téléphone pèse 3 à 8 Mo. La
 * valeur émise est l'image (« data:image/jpeg;base64,… ») ; le serveur la
 * range sur la fiche du CRM et garde « Photo jointe » comme réponse — valeur
 * qui revient ici quand le questionnaire est rouvert. */

/** Réduit une image à `max` px sur son plus grand côté, en JPEG. */
export function reduirePhoto(file: File, max = 1280): Promise<string> {
  return new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file)
    const img = new Image()
    img.onload = () => {
      try {
        const k = Math.min(1, max / Math.max(img.naturalWidth || 1, img.naturalHeight || 1))
        const w = Math.max(1, Math.round(img.naturalWidth * k)), h = Math.max(1, Math.round(img.naturalHeight * k))
        const cv = document.createElement('canvas')
        cv.width = w; cv.height = h
        const ctx = cv.getContext('2d')
        if (!ctx) throw new Error('canvas')
        ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, w, h)
        ctx.drawImage(img, 0, 0, w, h)
        resolve(cv.toDataURL('image/jpeg', 0.85))
      } catch (e) { reject(e) } finally { URL.revokeObjectURL(url) }
    }
    img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('image')) }
    img.src = url
  })
}

function PhotoField({ value, onChange, L }: { value: string; onChange: (v: string) => void; L: Strings }) {
  const ref = useRef<HTMLInputElement>(null)
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState(false)
  const image = value.startsWith('data:image/')
  const jointe = value !== '' && !image
  const choisir = async (file: File | undefined) => {
    if (!file) return
    setBusy(true); setErr(false)
    try { onChange(await reduirePhoto(file)) } catch { setErr(true) } finally { setBusy(false) }
  }
  const bouton: React.CSSProperties = { border: '1px solid ' + RUBY, background: '#fff', color: RUBY, borderRadius: 10, padding: '10px 14px', fontSize: 13.5, fontWeight: 700, cursor: 'pointer', fontFamily: FNT }
  return (
    <div style={{ display: 'flex', alignItems: 'center', gap: 14, flexWrap: 'wrap' }}>
      <input ref={ref} type="file" accept="image/*" style={{ display: 'none' }}
        onChange={(e) => { void choisir(e.target.files?.[0]); e.target.value = '' }} />
      {image && <img src={value} alt="" style={{ width: 96, height: 96, objectFit: 'cover', borderRadius: 12, border: '1px solid rgba(35,34,32,.12)' }} />}
      {jointe && <span style={{ fontSize: 13.5, fontWeight: 700, color: '#1A6629' }}>{L.photoAttached}</span>}
      <span style={{ display: 'inline-flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' }}>
        <button type="button" disabled={busy} onClick={() => ref.current?.click()} style={bouton}>
          {busy ? L.photoBusy : value ? L.photoChange : L.photoPick}
        </button>
        {value && !busy && (
          <button type="button" onClick={() => onChange('')} style={{ border: 'none', background: 'none', color: MUT, fontSize: 12.5, cursor: 'pointer', fontFamily: FNT, padding: 0 }}>{L.photoRemove}</button>
        )}
      </span>
      {err && <span style={{ flex: '1 1 100%', fontSize: 12.5, color: '#9B2C2C' }}>{L.photoError}</span>}
    </div>
  )
}

/* ---- Titres de section --------------------------------------------------
 * Un titre découpe un long questionnaire (« Section 2 sur 9 — Situation
 * professionnelle »). Ce n'est pas une question : ni réponse, ni obligation,
 * et il ne compte pas dans la numérotation des questions. */

/** Repères d'un questionnaire : numéro de chaque titre, numéro de chaque question. */
export function reperes(fields: { ftype: string }[]): { total: number; par: { section?: number; question?: number }[] } {
  let sec = 0
  let q = 0
  const total = fields.filter((f) => f.ftype === 'section').length
  return { total, par: fields.map((f) => (f.ftype === 'section' ? { section: ++sec } : { question: ++q })) }
}

export function SectionTitre({ label, help, n, total, premier, L }: {
  label: string; help: string; n: number; total: number; premier: boolean; L: Strings
}) {
  return (
    <div style={{ margin: premier ? '4px 0 16px' : '32px 0 16px', paddingTop: premier ? 0 : 16, borderTop: premier ? 'none' : '2px solid rgba(141,29,44,.18)' }}>
      {total > 1 && (
        <div style={{ fontSize: 10.5, letterSpacing: '.16em', textTransform: 'uppercase', color: MUT, fontWeight: 700 }}>{L.sectionOf(n, total)}</div>
      )}
      <div style={{ fontSize: 17, fontWeight: 700, color: RUBY, marginTop: 2, lineHeight: 1.3 }}>{label}</div>
      {help && (
        <div style={{ fontSize: 12, color: MUT, background: '#F1EEE8', borderRadius: 9, padding: '9px 12px', marginTop: 10, lineHeight: 1.5 }}>{help}</div>
      )}
    </div>
  )
}

/* ---- Brouillon -------------------------------------------------------------
 * Un long questionnaire ne se remplit pas d'une traite : les réponses sont
 * gardées sur l'appareil à chaque frappe et reprises au retour, jusqu'à
 * l'envoi. Stockage du navigateur seulement (rien ne part au serveur avant
 * « Envoyer ») ; navigation privée ou stockage bloqué : le formulaire marche
 * simplement sans. */
const BROUILLON = 'atelierby.brouillon.'
const BROUILLON_JOURS = 60
export type Reponses = Record<string, string | string[]>

export function lireBrouillon(cle: string): Reponses | null {
  try {
    const raw = localStorage.getItem(BROUILLON + cle)
    if (!raw) return null
    const d = JSON.parse(raw) as { at?: number; v?: Reponses } | null
    if (!d || typeof d.at !== 'number' || Date.now() - d.at > BROUILLON_JOURS * 86400000 || !d.v || typeof d.v !== 'object') {
      localStorage.removeItem(BROUILLON + cle)
      return null
    }
    return d.v
  } catch { return null }
}
export function ecrireBrouillon(cle: string, v: Reponses): void {
  try { localStorage.setItem(BROUILLON + cle, JSON.stringify({ at: Date.now(), v })) } catch { /* stockage indisponible */ }
}
export function effacerBrouillon(cle: string): void {
  try { localStorage.removeItem(BROUILLON + cle) } catch { /* stockage indisponible */ }
}
/** Un brouillon qui contient au moins une réponse. */
export const brouillonUtile = (v: Reponses | null): v is Reponses =>
  !!v && Object.values(v).some((x) => (Array.isArray(x) ? x.length > 0 : String(x ?? '').trim() !== ''))

export const pill = (on: boolean): React.CSSProperties => ({
  background: on ? RUBY : '#fff', color: on ? '#fff' : '#5C5950',
  border: '1px solid ' + (on ? RUBY : 'rgba(35,34,32,.16)'), borderRadius: 999,
  padding: '9px 18px', fontSize: 13.5, fontWeight: 500, cursor: 'pointer', fontFamily: 'inherit',
})



/* ---- Types structurés ----------------------------------------------------
 * Les valeurs restent des chaînes lisibles : c'est ce que la fiche CRM
 * affiche telle quelle, et ce que le candidat retrouve pré-rempli. */

const monthToLabel = (m: string) => {          // "2026-01" -> "01/2026"
  const [y, mo] = m.split('-'); return mo && y ? `${mo}/${y}` : ''
}
const labelToMonth = (l: string) => {          // "01/2026" -> "2026-01"
  const [mo, y] = (l || '').split('/'); return mo && y ? `${y}-${mo}` : ''
}

/**
 * Choix d'un mois, écrit en toutes lettres.
 *
 * `<input type="month">` s'affiche dans la langue du NAVIGATEUR, pas dans
 * celle de la page : un candidat sous Windows en anglais lisait « August 2026 »
 * et un gabarit « ----- ---- » au lieu du format attendu. Deux listes rendent
 * l'affichage indépendant du poste du candidat, et suivent la langue choisie.
 * La valeur émise ne change pas — « AAAA-MM » — donc rien en aval n'est touché.
 */
function MonthSelect({ value, onChange, style, L }: {
  value: string; onChange: (v: string) => void; style: React.CSSProperties; L: Strings
}) {
  const [y, m] = value ? value.split('-') : ['', '']
  const now = new Date().getFullYear()
  // Assez large pour un parcours professionnel comme pour un projet à venir.
  const years = Array.from({ length: 56 }, (_, i) => now + 5 - i)
  const emit = (ny: string, nm: string) => onChange(ny && nm ? `${ny}-${nm}` : '')
  const sel: React.CSSProperties = { ...style, width: 'auto', padding: '8px 10px', cursor: 'pointer' }
  return (
    <span style={{ display: 'inline-flex', gap: 6 }}>
      <select value={m} onChange={(e) => emit(y || String(now), e.target.value)} style={sel} aria-label={L.month}>
        <option value="">{L.month}</option>
        {L.months.map((label, i) => (
          <option key={label} value={String(i + 1).padStart(2, '0')}>{label}</option>
        ))}
      </select>
      <select value={y} onChange={(e) => emit(e.target.value, m || '01')} style={sel} aria-label={L.year}>
        <option value="">{L.year}</option>
        {years.map((yy) => <option key={yy} value={String(yy)}>{yy}</option>)}
      </select>
    </span>
  )
}

/** Choix d'une date complète, en français — même raison que MonthSelect.
 *  La valeur reste au format ISO « AAAA-MM-JJ » déjà enregistré. */
function DateSelect({ value, onChange, style, L }: {
  value: string; onChange: (v: string) => void; style: React.CSSProperties; L: Strings
}) {
  const [y, m, d] = value ? value.split('-') : ['', '', '']
  const now = new Date().getFullYear()
  const days = new Date(Number(y || now), Number(m || 1), 0).getDate()
  const emit = (nd: string, nm: string, ny: string) => onChange(nd && nm && ny ? `${ny}-${nm}-${nd}` : '')
  const sel: React.CSSProperties = { ...style, width: 'auto', padding: '8px 10px', cursor: 'pointer' }
  return (
    <span style={{ display: 'inline-flex', gap: 6, flexWrap: 'wrap' }}>
      <select value={d} onChange={(e) => emit(e.target.value, m || '01', y || String(now))} style={sel} aria-label={L.day}>
        <option value="">{L.day}</option>
        {Array.from({ length: days }, (_, i) => String(i + 1).padStart(2, '0')).map((dd) => (
          <option key={dd} value={dd}>{Number(dd)}</option>
        ))}
      </select>
      <select value={m} onChange={(e) => emit(d || '01', e.target.value, y || String(now))} style={sel} aria-label={L.month}>
        <option value="">{L.month}</option>
        {L.months.map((label, i) => <option key={label} value={String(i + 1).padStart(2, '0')}>{label}</option>)}
      </select>
      <select value={y} onChange={(e) => emit(d || '01', m || '01', e.target.value)} style={sel} aria-label={L.year}>
        <option value="">{L.year}</option>
        {Array.from({ length: 106 }, (_, i) => now + 5 - i).map((yy) => (
          <option key={yy} value={String(yy)}>{yy}</option>
        ))}
      </select>
    </span>
  )
}

/**
 * Jour + heure, sous forme de calendrier.
 *
 * Un calendrier dessiné ici plutôt que le champ natif « datetime-local » :
 * celui du navigateur change d'apparence à chaque marque de téléphone et se
 * traduit dans la langue du système, pas dans celle du formulaire. Le
 * candidat néerlandophone doit lire « maart », pas « March ».
 *
 * Deux temps : on choisit un jour, les heures apparaissent ensuite. Afficher
 * les deux d'emblée remplirait l'écran d'un mur d'heures avant même qu'on
 * sache quel jour on regarde.
 *
 * Valeur émise : « YYYY-MM-DD HH:MM », et rien tant que l'heure manque — une
 * date seule sur une question « date et heure » serait une demi-réponse qui
 * passerait pour complète.
 */
function DateHeureSelect({ value, onChange, L }: {
  value: string; onChange: (v: string) => void; L: Strings
}) {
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
  // Le mois affiché s'ouvre sur la réponse déjà donnée, sinon sur le mois
  // courant : on rouvre le formulaire là où on l'avait laissé.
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
  const premier = new Date(an, mois, 1)
  // Semaine à l'européenne : lundi en tête. getDay() met dimanche à 0.
  const decalage = (premier.getDay() + 6) % 7
  const nbJours = new Date(an, mois + 1, 0).getDate()
  const cases: (number | null)[] = [
    ...Array.from({ length: decalage }, () => null),
    ...Array.from({ length: nbJours }, (_, i) => i + 1),
  ]
  const iso = (d: number) => `${an}-${String(mois + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`
  // On ne remonte pas avant le mois courant : « quand seriez-vous libre ? »
  // ne se répond pas dans le passé, et un mois vide n'aide personne.
  const peutReculer = an > today.getFullYear() || (an === today.getFullYear() && mois > today.getMonth())

  const heures: string[] = []
  for (let h = 7; h <= 20; h++) for (const m of ['00', '15', '30', '45']) heures.push(String(h).padStart(2, '0') + ':' + m)

  const nav: React.CSSProperties = {
    border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: INK, borderRadius: 999,
    width: 30, height: 30, fontSize: 14, cursor: 'pointer', fontFamily: 'inherit', lineHeight: 1,
  }
  return (
    <div style={{ border: '1px solid rgba(35,34,32,.16)', borderRadius: 14, padding: 12, background: '#fff', maxWidth: 340 }}>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 }}>
        <button type="button" aria-label={L.prevMonth} disabled={!peutReculer}
          onClick={() => setCurseur(new Date(an, mois - 1, 1))}
          style={{ ...nav, opacity: peutReculer ? 1 : 0.3, cursor: peutReculer ? 'pointer' : 'not-allowed' }}>‹</button>
        <span style={{ fontSize: 13.5, fontWeight: 600, color: INK }}>{L.months[mois]} {an}</span>
        <button type="button" aria-label={L.nextMonth} onClick={() => setCurseur(new Date(an, mois + 1, 1))} style={nav}>›</button>
      </div>
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(7, 1fr)', gap: 3, marginBottom: 4 }}>
        {L.weekdays.map((w) => (
          <span key={w} style={{ textAlign: 'center', fontSize: 10.5, fontWeight: 600, color: MUT }}>{w}</span>
        ))}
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
            <button key={j} type="button" disabled={passe}
              onClick={() => emit(j, heure)}
              aria-pressed={choisi}
              style={{
                aspectRatio: '1', border: '1px solid ' + (choisi ? RUBY : 'transparent'),
                background: choisi ? RUBY : 'transparent', color: choisi ? '#fff' : passe ? '#C9C4BB' : INK,
                borderRadius: 999, fontSize: 12.5, fontWeight: choisi ? 700 : 500,
                cursor: passe ? 'not-allowed' : 'pointer', fontFamily: 'inherit', padding: 0,
              }}>{d}</button>
          )
        })}
      </div>
      <div style={{ borderTop: '1px solid rgba(35,34,32,.1)', marginTop: 11, paddingTop: 10 }}>
        {!jour ? (
          <p style={{ margin: 0, fontSize: 12, color: MUT }}>{L.pickDay}</p>
        ) : (
          <>
            <p style={{ margin: '0 0 8px', fontSize: 12, color: MUT }}>{L.hour}</p>
            {/* Liste haute mais bornée : on fait défiler les heures sans
                pousser le reste du formulaire hors de l'écran. */}
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(4, 1fr)', gap: 5, maxHeight: 132, overflowY: 'auto' }}>
              {heures.map((h) => (
                <button key={h} type="button" onClick={() => emit(jour, h)}
                  style={{
                    border: '1px solid ' + (h === heure ? RUBY : 'rgba(35,34,32,.16)'),
                    background: h === heure ? RUBY : '#fff', color: h === heure ? '#fff' : '#5C5950',
                    borderRadius: 8, padding: '6px 0', fontSize: 12, fontWeight: h === heure ? 700 : 500,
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

/* ---- Disponibilités : calendrier + moments --------------------------------
 * « Quand pouvons-nous vous contacter ? » (client, oct. 2026 : « un date
 * picker et plusieurs options ») : jusqu'à DISPO_MAX jours, et pour chacun un
 * ou plusieurs moments — les options de la question (« Matin (9 h – 12 h) »…).
 *
 * Valeur écrite en FRANÇAIS, une ligne par jour :
 * « Mercredi 21/10/2026 : Matin (9 h – 12 h) · Soir (17 h – 20 h) ».
 * Le serveur la remet d'aplomb (lib/formulaires.php, form_dispo_normaliser) et
 * le CRM y lit le premier moment pour poser son rappel. Les jours vivent en
 * local : un jour tout juste cliqué, encore sans moment, n'est pas dans la
 * valeur mais doit rester affiché. */
export const DISPO_MAX = 3
const JOURS_FR = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi']
type JourDispo = { date: string; moments: string[] }

export function lireDispo(v: string): JourDispo[] {
  const out: JourDispo[] = []
  for (const ligne of (v || '').split('\n')) {
    const m = ligne.trim().match(/(\d{1,2})\/(\d{1,2})\/(\d{4})\s*(?::\s*(.*))?$/)
    if (!m) continue
    out.push({
      date: `${m[3]}-${m[2].padStart(2, '0')}-${m[1].padStart(2, '0')}`,
      moments: (m[4] ?? '').split(' · ').map((x) => x.trim()).filter(Boolean),
    })
  }
  return out
}
const ecrireDispo = (jours: JourDispo[]) => jours.map((j) => {
  const [y, mo, d] = j.date.split('-').map(Number)
  const jour = JOURS_FR[new Date(y, mo - 1, d).getDay()]
  return `${jour} ${String(d).padStart(2, '0')}/${String(mo).padStart(2, '0')}/${y}${j.moments.length ? ' : ' + j.moments.join(' · ') : ''}`
}).join('\n')

/** « Matin (9 h – 12 h) » → ['Matin', '9 h – 12 h'] : le nom lisible, les heures en petit. */
export const coupeMoment = (l: string): [string, string] => {
  const m = l.match(/^(.*?)\s*\((.*)\)\s*$/)
  return m ? [m[1], m[2]] : [l, '']
}

/** Jour en toutes lettres, dans la langue de la page : « Mercredi 21 octobre ». */
export const jourLong = (iso: string, lang: Lang): string => {
  const [y, m, d] = iso.split('-').map(Number)
  const s = new Date(y, m - 1, d).toLocaleDateString(locale(lang), { weekday: 'long', day: 'numeric', month: 'long' })
  return s.charAt(0).toUpperCase() + s.slice(1)
}

function DispoField({ options, optLabel, value, onChange, lang, L }: {
  options: string[]; optLabel: (i: number, o: string) => string
  value: string; onChange: (v: string) => void; lang: Lang; L: Strings
}) {
  const avecMoments = options.length > 0
  const [jours, setJours] = useState<JourDispo[]>(() => lireDispo(value))
  const [plein, setPlein] = useState(false)
  // Valeur venue d'ailleurs (réponses relues, brouillon repris) : on s'y range.
  const dernier = useRef(value)
  useEffect(() => {
    if (value !== dernier.current) { dernier.current = value; setJours(lireDispo(value)) }
  }, [value])
  const emit = (l: JourDispo[]) => {
    const tri = [...l].sort((a, b) => a.date.localeCompare(b.date))
    setJours(tri)
    const v = ecrireDispo(avecMoments ? tri.filter((j) => j.moments.length > 0) : tri)
    dernier.current = v
    onChange(v)
  }

  const today = new Date(); today.setHours(0, 0, 0, 0)
  const [curseur, setCurseur] = useState(() => {
    const d = jours[0] ? new Date(jours[0].date + 'T00:00:00') : today
    return new Date(d.getFullYear(), d.getMonth(), 1)
  })
  const an = curseur.getFullYear()
  const mois = curseur.getMonth()
  const decalage = (new Date(an, mois, 1).getDay() + 6) % 7          // lundi en tête
  const nbJours = new Date(an, mois + 1, 0).getDate()
  const cases: (number | null)[] = [...Array.from({ length: decalage }, () => null), ...Array.from({ length: nbJours }, (_, i) => i + 1)]
  const iso = (d: number) => `${an}-${String(mois + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`
  const peutReculer = an > today.getFullYear() || (an === today.getFullYear() && mois > today.getMonth())
  const choisi = (j: string) => jours.some((x) => x.date === j)

  const cliquer = (j: string) => {
    if (choisi(j)) { setPlein(false); emit(jours.filter((x) => x.date !== j)); return }
    if (jours.length >= DISPO_MAX) { setPlein(true); return }
    setPlein(false)
    emit([...jours, { date: j, moments: [] }])
  }
  const basculer = (j: string, o: string) => emit(jours.map((x) => (x.date !== j ? x : {
    ...x, moments: options.filter((opt) => (opt === o ? !x.moments.includes(o) : x.moments.includes(opt))),
  })))

  const nav: React.CSSProperties = {
    border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: INK, borderRadius: 999,
    width: 30, height: 30, fontSize: 14, cursor: 'pointer', fontFamily: 'inherit', lineHeight: 1,
  }
  const vide: React.CSSProperties = { border: '1px dashed rgba(35,34,32,.22)', borderRadius: 12, padding: '11px 12px', fontSize: 12.5, color: MUT }
  return (
    <div style={{ display: 'flex', gap: 14, alignItems: 'flex-start', flexWrap: 'wrap' }}>
      <div style={{ flex: '1 1 260px', maxWidth: 320, border: '1px solid rgba(35,34,32,.16)', borderRadius: 14, padding: 12, background: '#fff' }}>
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 10 }}>
          <button type="button" aria-label={L.prevMonth} disabled={!peutReculer}
            onClick={() => setCurseur(new Date(an, mois - 1, 1))}
            style={{ ...nav, opacity: peutReculer ? 1 : 0.3, cursor: peutReculer ? 'pointer' : 'not-allowed' }}>‹</button>
          <span style={{ fontSize: 13.5, fontWeight: 600, color: INK }}>{L.months[mois]} {an}</span>
          <button type="button" aria-label={L.nextMonth} onClick={() => setCurseur(new Date(an, mois + 1, 1))} style={nav}>›</button>
        </div>
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(7, 1fr)', gap: 3, marginBottom: 4 }}>
          {L.weekdays.map((w) => <span key={w} style={{ textAlign: 'center', fontSize: 10.5, fontWeight: 600, color: MUT }}>{w}</span>)}
        </div>
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(7, 1fr)', gap: 3 }}>
          {cases.map((d, i) => {
            if (d == null) return <span key={'v' + i} />
            const j = iso(d)
            const dt = new Date(an, mois, d)
            // Jour passé ou dimanche : visible mais éteint, le calendrier garde sa forme.
            const off = dt < today || dt.getDay() === 0
            const on = choisi(j)
            return (
              <button key={j} type="button" disabled={off && !on} onClick={() => cliquer(j)} aria-pressed={on}
                style={{
                  aspectRatio: '1', border: '1px solid ' + (on ? RUBY : 'transparent'),
                  background: on ? RUBY : 'transparent', color: on ? '#fff' : off ? '#C9C4BB' : INK,
                  borderRadius: 999, fontSize: 12.5, fontWeight: on ? 700 : 500,
                  cursor: off && !on ? 'not-allowed' : 'pointer', fontFamily: 'inherit', padding: 0,
                }}>{d}</button>
            )
          })}
        </div>
        <div style={{ borderTop: '1px solid rgba(35,34,32,.1)', marginTop: 10, paddingTop: 8, fontSize: 11.5, color: MUT }}>{L.dispoFoot(DISPO_MAX)}</div>
      </div>
      <div style={{ flex: '1 1 260px', minWidth: 0, display: 'flex', flexDirection: 'column', gap: 10 }}>
        {jours.map((j) => (
          <div key={j.date} style={{ background: '#fff', border: '1px solid ' + (avecMoments && !j.moments.length ? 'rgba(217,165,74,.7)' : 'rgba(35,34,32,.14)'), borderRadius: 12, padding: '11px 12px' }}>
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, marginBottom: avecMoments ? 8 : 0 }}>
              <span style={{ fontSize: 13.5, fontWeight: 700, color: INK }}>{jourLong(j.date, lang)}</span>
              <button type="button" onClick={() => cliquer(j.date)}
                style={{ border: 'none', background: 'transparent', color: MUT, fontSize: 12, cursor: 'pointer', fontFamily: 'inherit', padding: 0 }}>{L.dispoRemove}</button>
            </div>
            {avecMoments && (
              <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6 }}>
                {options.map((o, i) => {
                  const [nom, heures] = coupeMoment(optLabel(i, o))
                  const on = j.moments.includes(o)
                  return (
                    <button key={o} type="button" onClick={() => basculer(j.date, o)} aria-pressed={on}
                      style={{ ...pill(on), padding: '7px 12px', fontSize: 12.5 }}>
                      {nom}{heures && <small style={{ opacity: 0.75, fontSize: 11, marginLeft: 4 }}>{heures}</small>}
                    </button>
                  )
                })}
              </div>
            )}
            {avecMoments && !j.moments.length && (
              <div style={{ fontSize: 11.5, color: '#8A5A12', marginTop: 7 }}>{L.dispoMoment}</div>
            )}
          </div>
        ))}
        {jours.length === 0 && <div style={vide}>{L.dispoFirst}</div>}
        {jours.length > 0 && jours.length < DISPO_MAX && <div style={vide}>{L.dispoMore(DISPO_MAX - jours.length)}</div>}
        {plein && <div style={{ fontSize: 12, color: '#8A5A12' }}>{L.dispoFull(DISPO_MAX)}</div>}
      </div>
    </div>
  )
}

/** Période « de … à … » — deux mois. */
function PeriodeField({ value, onChange, style, L }: { value: string; onChange: (v: string) => void; style: React.CSSProperties; L: Strings }) {
  const m = value.match(/^de (\S+) à (\S+)$/)
  const from = m ? labelToMonth(m[1]) : ''
  const to = m ? labelToMonth(m[2]) : ''
  const emit = (f: string, t: string) => onChange(f && t ? `de ${monthToLabel(f)} à ${monthToLabel(t)}` : f ? `de ${monthToLabel(f)} à …` : '')
  return (
    <div style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap' }}>
      <label style={{ fontSize: 12.5, color: MUT, display: 'flex', alignItems: 'center', gap: 7 }}>
        {L.from} <MonthSelect value={from} onChange={(v) => emit(v, to)} style={style} L={L} />
      </label>
      <label style={{ fontSize: 12.5, color: MUT, display: 'flex', alignItems: 'center', gap: 7 }}>
        {L.to} <MonthSelect value={to} onChange={(v) => emit(from, v)} style={style} L={L} />
      </label>
    </div>
  )
}

/** Trimestres proposés : « Dès que possible » puis les 6 prochains, en toutes
 *  lettres (« 1er Trimestre 2026 ») — affichés en liste, l'un au-dessus de
 *  l'autre. */
function quarterOptions(L: Strings): { value: string; label: string }[] {
  const fr = ['1er', '2e', '3e', '4e']
  const out: { value: string; label: string }[] = [{ value: 'Dès que possible', label: L.asap }]
  const now = new Date()
  let q = Math.floor(now.getMonth() / 3) + 1
  let y = now.getFullYear()
  for (let i = 0; i < 6; i++) {
    // Valeur toujours en français : c'est elle que lit la fiche CRM.
    out.push({ value: `${fr[q - 1]} Trimestre ${y}`, label: L.quarter(q, y) })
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
function ExperienceField({ value, onChange, style, L }: { value: string; onChange: (v: string) => void; style: React.CSSProperties; L: Strings }) {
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
        {L.expIntro[0]}<b style={{ color: INK }}>{L.expIntro[1]}</b>{L.expIntro[2]}
      </div>
      {entries.map((e, i) => (
        <div key={i} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.14)', borderRadius: 12, padding: '12px 13px' }}>
          <div style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap', marginBottom: 9 }}>
            <label style={{ fontSize: 12.5, color: MUT, display: 'flex', alignItems: 'center', gap: 6 }}>
              {L.from} <MonthSelect value={e.from} onChange={(v) => patch(i, { from: v })} style={style} L={L} />
            </label>
            {/* « Poste actuel » n'a de sens que sur l'expérience la plus récente
                (la première) : cochée, elle n'a pas de mois de fin. */}
            {!(i === 0 && e.to === '') && (
              <label style={{ fontSize: 12.5, color: MUT, display: 'flex', alignItems: 'center', gap: 6 }}>
                {L.to} <MonthSelect value={e.to} onChange={(v) => patch(i, { to: v })} style={style} L={L} />
              </label>
            )}
            {i === 0 && (
              <label style={{ fontSize: 12.5, color: INK, display: 'flex', alignItems: 'center', gap: 6, cursor: 'pointer' }}>
                <input type="checkbox" checked={e.to === ''} onChange={(ev) => patch(i, { to: ev.target.checked ? '' : e.from })} style={{ width: 15, height: 15, accentColor: RUBY }} />
                {L.currentJob}
              </label>
            )}
          </div>
          <input value={e.poste} onChange={(ev) => patch(i, { poste: ev.target.value })} placeholder={L.expRole} style={{ ...style, marginBottom: 9 }} />
          <input value={e.resp} onChange={(ev) => patch(i, { resp: ev.target.value })}
            placeholder={L.expResp} style={style} />
          {entries.length > 1 && (
            <button type="button" onClick={() => emit(entries.filter((_, ei) => ei !== i))}
              style={{ marginTop: 9, background: 'transparent', border: 'none', color: RUBY, fontSize: 12, fontWeight: 600, cursor: 'pointer', padding: 0, fontFamily: 'inherit' }}>
              {L.expRemove}
            </button>
          )}
        </div>
      ))}
      {entries.length < MAX_EXPERIENCES ? (
        <button type="button" onClick={() => emit([...entries, { from: '', to: '', poste: '', resp: '' }])}
          style={{ alignSelf: 'flex-start', background: '#fff', border: '1px solid rgba(35,34,32,.16)', color: '#5C5950', borderRadius: 999, padding: '8px 16px', fontSize: 12.5, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
          {L.expAdd(entries.length, MAX_EXPERIENCES)}
        </button>
      ) : (
        <div style={{ fontSize: 12, color: FNT }}>{L.expMax(MAX_EXPERIENCES)}</div>
      )}
    </div>
  )
}


/**
 * Choix d'un créneau de rendez-vous.
 *
 * Le candidat ne voit que des créneaux réellement ouverts et encore libres : un
 * calendrier libre laisserait deux candidats retenir la même heure, et
 * personne ne saurait lequel est attendu. Le créneau retenu ne voyage pas dans
 * les réponses mais à part — c'est lui qui sera verrouillé au moment de
 * l'envoi.
 */
function SlotPicker({ slots, chosen, onPick, L, lang }: {
  slots: Slot[]; chosen: number; onPick: (id: number) => void; L: Strings; lang: Lang
}) {
  if (!slots.length) {
    return (
      <div style={{ fontSize: 12.5, color: MUT, lineHeight: 1.55, background: '#fff', border: '1px dashed rgba(35,34,32,.18)', borderRadius: 10, padding: '12px 14px' }}>
        {L.noSlot}
      </div>
    )
  }
  // Groupés par jour : une colonne de vingt heures à la suite ne se lit pas.
  // Le jour et l'heure se recomposent depuis la date réelle, dans la langue du
  // candidat : les libellés saisis dans le CRM (« Mardi 8 juillet ») sont en
  // français — on les garde tels quels en français, et à défaut de date
  // exploitable.
  const dayOf = (s: Slot) => {
    const d = new Date(String(s.startsAt || '').replace(' ', 'T'))
    if (lang === 'fr' || isNaN(d.getTime())) return s.dayLabel
    const txt = d.toLocaleDateString(locale(lang), { weekday: 'long', day: 'numeric', month: 'long' })
    return txt.charAt(0).toUpperCase() + txt.slice(1)
  }
  const timeOf = (s: Slot) => {
    const d = new Date(String(s.startsAt || '').replace(' ', 'T'))
    return lang === 'fr' || isNaN(d.getTime()) ? s.timeLabel : d.toLocaleTimeString(locale(lang), { hour: '2-digit', minute: '2-digit' })
  }
  const days: { label: string; items: Slot[] }[] = []
  slots.forEach((s) => {
    const last = days[days.length - 1]
    const label = dayOf(s)
    if (last && last.label === label) last.items.push(s)
    else days.push({ label, items: [s] })
  })
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
      {days.map((d) => (
        <div key={d.label}>
          <div style={{ fontSize: 12, color: MUT, fontWeight: 600, marginBottom: 6 }}>{d.label}</div>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
            {d.items.map((s) => (
              <button key={s.id} type="button" onClick={() => onPick(s.id)}
                style={{ ...pill(chosen === s.id), display: 'flex', flexDirection: 'column', alignItems: 'flex-start', gap: 1, padding: '8px 15px' }}>
                <span>{timeOf(s)}</span>
                {s.location && (
                  <span style={{ fontSize: 10.5, opacity: chosen === s.id ? 0.85 : 0.7, fontWeight: 400 }}>{s.location}</span>
                )}
              </button>
            ))}
          </div>
        </div>
      ))}
    </div>
  )
}
