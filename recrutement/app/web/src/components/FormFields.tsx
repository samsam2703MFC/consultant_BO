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
import { useEffect, useState } from 'react'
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
