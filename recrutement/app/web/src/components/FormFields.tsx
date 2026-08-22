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
import { t, type Lang, type Strings } from '../lib/i18n'

/**
 * Le champ de saisie correspondant au type de réponse choisi dans le CRM.
 *
 * `lang` ne change QUE l'affichage. Les valeurs émises restent en français —
 * « Oui »/« Non » portent la pondération, les trimestres et les périodes sont
 * relus tels quels par la fiche CRM. L'espace candidat reste en français et
 * n'a donc rien à passer.
 */
export type Slot = {
  id: number; startsAt: string; dayLabel: string; timeLabel: string; durationMin: number; location: string
}

export function Field({ f, value, onChange, onToggle, style, lang = 'fr', slots = [], slotId = 0, onSlot }: {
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
  const L = t(lang)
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
    return <DateHeureSelect value={s} onChange={onChange} style={style} L={L} />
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
        {f.options.map((o) => (
          <button key={o} type="button" onClick={() => onChange(o)} style={pill(s === o)}>{o}</button>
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
    return <SlotPicker slots={slots} chosen={slotId} onPick={(id) => onSlot?.(id)} L={L} />
  }
  if (f.ftype === 'experience') {
    return <ExperienceField value={s} onChange={onChange} style={style} L={L} />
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
 * Jour + heure. Les listes déroulantes du jour, et non le champ natif
 * « datetime-local » : DateSelect existe pour une raison — sur les téléphones
 * du candidat, le calendrier natif change d'apparence à chaque marque et se
 * traduit dans la langue du système, pas dans celle du formulaire. On garde
 * donc le même trio jour/mois/année et on lui ajoute l'heure.
 *
 * Valeur émise : « YYYY-MM-DD HH:MM ». Tant que l'heure manque, on n'émet
 * rien — une date sans heure sur une question « date et heure » serait une
 * demi-réponse qui passerait pour complète.
 */
function DateHeureSelect({ value, onChange, style, L }: {
  value: string; onChange: (v: string) => void; style: React.CSSProperties; L: Strings
}) {
  // Les deux moitiés vivent EN LOCAL, et non déduites de `value`. La valeur
  // remontée reste vide tant que l'heure manque — donc si l'on relisait le
  // jour depuis `value`, le jour choisi en premier serait aussitôt effacé et
  // les listes reviendraient à zéro sous le doigt du candidat. C'est
  // exactement ce que faisait ma première version.
  const [jour, setJour] = useState(() => value.trim().split(' ')[0] ?? '')
  const [heure, setHeure] = useState(() => value.trim().split(' ')[1] ?? '')
  // Une réponse déjà enregistrée peut arriver après le premier rendu.
  useEffect(() => {
    const v = value.trim()
    if (!v) return
    const [j, h] = v.split(' ')
    setJour(j ?? ''); setHeure(h ?? '')
  }, [value])
  const emit = (j: string, h: string) => {
    setJour(j); setHeure(h)
    onChange(j && h ? `${j} ${h}` : '')
  }
  const sel: React.CSSProperties = { ...style, width: 'auto', padding: '8px 10px', cursor: 'pointer' }
  // Par quarts d'heure de 07:00 à 20:00 : la liste reste parcourable au pouce,
  // là où 96 entrées d'un quart d'heure sur 24 h ne le seraient pas.
  const heures: string[] = []
  for (let h = 7; h <= 20; h++) for (const m of ['00', '15', '30', '45']) heures.push(String(h).padStart(2, '0') + ':' + m)
  return (
    <span style={{ display: 'inline-flex', gap: 6, flexWrap: 'wrap', alignItems: 'center' }}>
      <DateSelect value={jour} onChange={(j) => emit(j, heure)} style={style} L={L} />
      <select value={heure} onChange={(e) => emit(jour, e.target.value)} style={sel} aria-label={L.hour}>
        <option value="">{L.hour}</option>
        {heures.map((h) => <option key={h} value={h}>{h}</option>)}
      </select>
    </span>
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
function SlotPicker({ slots, chosen, onPick, L }: {
  slots: Slot[]; chosen: number; onPick: (id: number) => void; L: Strings
}) {
  if (!slots.length) {
    return (
      <div style={{ fontSize: 12.5, color: MUT, lineHeight: 1.55, background: '#fff', border: '1px dashed rgba(35,34,32,.18)', borderRadius: 10, padding: '12px 14px' }}>
        {L.noSlot}
      </div>
    )
  }
  // Groupés par jour : une colonne de vingt heures à la suite ne se lit pas.
  const days: { label: string; items: Slot[] }[] = []
  slots.forEach((s) => {
    const last = days[days.length - 1]
    if (last && last.label === s.dayLabel) last.items.push(s)
    else days.push({ label: s.dayLabel, items: [s] })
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
                <span>{s.timeLabel}</span>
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
