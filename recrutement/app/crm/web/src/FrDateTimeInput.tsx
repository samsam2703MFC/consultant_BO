import { useEffect, useRef, useState } from 'react'

/**
 * Champ date + heure au format BELGE : saisie et affichage « jj/mm/aaaa hh:mm »
 * (24 h, jamais de AM/PM), quel que soit la langue du navigateur. Le bouton 📅
 * ouvre le calendrier natif (input datetime-local invisible) ; la valeur
 * échangée avec le parent reste l'ISO « YYYY-MM-DDTHH:mm » attendu par l'API.
 */
/** Variante DATE SEULE : « jj/mm/aaaa », même principe (valeur ISO YYYY-MM-DD). */
export function FrDateInput({ value, onChange, style }: {
  value: string; onChange: (iso: string) => void; style?: React.CSSProperties
}) {
  const toFr = (iso: string): string => {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso)
    return m ? `${m[3]}/${m[2]}/${m[1]}` : ''
  }
  const [text, setText] = useState(toFr(value))
  const [bad, setBad] = useState(false)
  const nativeRef = useRef<HTMLInputElement>(null)
  useEffect(() => { setText(toFr(value)); setBad(false) }, [value])
  const parse = (t: string): string | null => {
    const m = /^\s*(\d{1,2})[/.\- ](\d{1,2})[/.\- ](\d{4})\s*$/.exec(t)
    if (!m) return null
    const dd = +m[1], mo = +m[2]
    if (dd < 1 || dd > 31 || mo < 1 || mo > 12) return null
    const p = (n: number) => String(n).padStart(2, '0')
    return `${m[3]}-${p(mo)}-${p(dd)}`
  }
  return (
    <span style={{ position: 'relative', display: 'flex', minWidth: 0, ...style }}>
      <input
        value={text} placeholder="jj/mm/aaaa" inputMode="numeric"
        onChange={(e) => { setText(e.target.value); const iso = parse(e.target.value); setBad(false); if (iso) onChange(iso) }}
        onBlur={() => { const iso = parse(text); if (iso) { setBad(false); setText(toFr(iso)) } else if (text.trim() === '') { setBad(false); onChange('') } else setBad(true) }}
        style={{ flex: 1, minWidth: 0, boxSizing: 'border-box', border: '1px solid ' + (bad ? 'rgba(155,44,44,.55)' : 'rgba(35,34,32,.14)'), background: '#fff', borderRadius: '9px 0 0 9px', padding: '9px 11px', fontSize: '13px', fontFamily: 'inherit', color: '#232220', outline: 'none' }} />
      <button type="button" title="Ouvrir le calendrier" aria-label="Ouvrir le calendrier"
        onClick={() => { const el = nativeRef.current; if (!el) return; try { el.showPicker() } catch { el.focus() } }}
        style={{ flex: '0 0 auto', border: '1px solid rgba(35,34,32,.14)', borderLeft: 'none', background: '#fff', borderRadius: '0 9px 9px 0', padding: '0 12px', cursor: 'pointer', fontSize: '15px', lineHeight: 1 }}>📅</button>
      <input ref={nativeRef} type="date" value={value} onChange={(e) => onChange(e.target.value)} tabIndex={-1} aria-hidden
        style={{ position: 'absolute', left: 0, bottom: 0, width: 1, height: 1, opacity: 0, pointerEvents: 'none', border: 'none', padding: 0 }} />
    </span>
  )
}

export default function FrDateTimeInput({ value, onChange, style, inputRef, id, ariaLabel }: {
  value: string; onChange: (iso: string) => void; style?: React.CSSProperties
  /** Accès au champ visible : pour y poser le curseur à l'ouverture d'un écran. */
  inputRef?: React.Ref<HTMLInputElement>
  id?: string; ariaLabel?: string
}) {
  const toFr = (iso: string): string => {
    const m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(iso)
    return m ? `${m[3]}/${m[2]}/${m[1]} ${m[4]}:${m[5]}` : ''
  }
  const [text, setText] = useState(toFr(value))
  const [bad, setBad] = useState(false)
  const nativeRef = useRef<HTMLInputElement>(null)
  useEffect(() => { setText(toFr(value)); setBad(false) }, [value])

  /** « jj/mm/aaaa hh:mm » (séparateurs tolérants, heure 24 h) → ISO, ou null. */
  const parse = (t: string): string | null => {
    const m = /^\s*(\d{1,2})[/.\- ](\d{1,2})[/.\- ](\d{4})[ T,]+(\d{1,2})[:hH](\d{2})\s*$/.exec(t)
    if (!m) return null
    const dd = +m[1], mo = +m[2], hh = +m[4], mi = +m[5]
    if (dd < 1 || dd > 31 || mo < 1 || mo > 12 || hh > 23 || mi > 59) return null
    const p = (n: number) => String(n).padStart(2, '0')
    return `${m[3]}-${p(mo)}-${p(dd)}T${p(hh)}:${p(mi)}`
  }

  return (
    <span style={{ position: 'relative', display: 'flex', minWidth: 0, ...style }}>
      <input
        ref={inputRef} id={id} aria-label={ariaLabel}
        value={text} placeholder="jj/mm/aaaa hh:mm" inputMode="numeric"
        onChange={(e) => { setText(e.target.value); const iso = parse(e.target.value); setBad(false); if (iso) onChange(iso) }}
        onBlur={() => { const iso = parse(text); if (iso) { setBad(false); setText(toFr(iso)) } else if (text.trim() === '') { setBad(false); onChange('') } else setBad(true) }}
        style={{ flex: 1, minWidth: 0, boxSizing: 'border-box', border: '1px solid ' + (bad ? 'rgba(155,44,44,.55)' : 'rgba(35,34,32,.14)'), background: '#fff', borderRadius: '9px 0 0 9px', padding: '9px 11px', fontSize: '13px', fontFamily: 'inherit', color: '#232220', outline: 'none' }} />
      <button type="button" title="Ouvrir le calendrier" aria-label="Ouvrir le calendrier"
        onClick={() => { const el = nativeRef.current; if (!el) return; try { el.showPicker() } catch { el.focus() } }}
        style={{ flex: '0 0 auto', border: '1px solid rgba(35,34,32,.14)', borderLeft: 'none', background: '#fff', borderRadius: '0 9px 9px 0', padding: '0 12px', cursor: 'pointer', fontSize: '15px', lineHeight: 1 }}>📅</button>
      {/* Sélecteur natif invisible : sert uniquement de calendrier (showPicker). */}
      <input ref={nativeRef} type="datetime-local" value={value} onChange={(e) => onChange(e.target.value)} tabIndex={-1} aria-hidden
        style={{ position: 'absolute', left: 0, bottom: 0, width: 1, height: 1, opacity: 0, pointerEvents: 'none', border: 'none', padding: 0 }} />
    </span>
  )
}
