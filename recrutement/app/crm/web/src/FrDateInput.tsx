import { useEffect, useRef, useState } from 'react'

/**
 * Champ date au format BELGE « jj/mm/aaaa », quelle que soit la langue du navigateur
 * (client, 5 nov. 2026 : « change le format d'input de la date de naissance dd mm yyyy » —
 * le champ natif s'affichait en mm/dd/yyyy sur un navigateur anglais). On tape les
 * chiffres, les « / » se posent seuls ; 📅 ouvre le calendrier natif (champ invisible).
 * La valeur échangée avec le parent reste l'ISO « YYYY-MM-DD » ('' = vide).
 */
export default function FrDateInput({ value, onChange, style, className, max, id, ariaLabel }: {
  value: string; onChange: (iso: string) => void
  style?: React.CSSProperties; className?: string
  /** Date maximale (ISO) : une date de naissance n'est jamais dans le futur. */
  max?: string
  id?: string; ariaLabel?: string
}) {
  const toFr = (iso: string): string => {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso || '')
    return m ? `${m[3]}/${m[2]}/${m[1]}` : ''
  }
  const [text, setText] = useState(toFr(value))
  const [bad, setBad] = useState(false)
  const nativeRef = useRef<HTMLInputElement>(null)
  useEffect(() => { setText(toFr(value)); setBad(false) }, [value])

  /** « jj/mm/aaaa » (séparateurs / . - ou espace) → ISO, ou null si la date n'existe pas. */
  const parse = (t: string): string | null => {
    const m = /^\s*(\d{1,2})[/.\- ](\d{1,2})[/.\- ](\d{4})\s*$/.exec(t)
    if (!m) return null
    const dd = +m[1], mo = +m[2], yy = +m[3]
    const d = new Date(Date.UTC(yy, mo - 1, dd))
    if (d.getUTCFullYear() !== yy || d.getUTCMonth() !== mo - 1 || d.getUTCDate() !== dd || yy < 1900) return null
    const iso = `${yy}-${String(mo).padStart(2, '0')}-${String(dd).padStart(2, '0')}`
    if (max && iso > max) return null
    return iso
  }

  /** Les « / » se posent pendant la frappe : « 02051986 » → « 02/05/1986 ». */
  const masque = (brut: string): string => {
    // Saisie libre (« 2/5/1986 », « 2.5.1986 ») : gardée telle quelle. Sinon les « / » sont ceux du masque.
    if (!/^(\d{0,2}|\d{2}\/\d{0,2}|\d{2}\/\d{2}\/?\d*|\d{3,})$/.test(brut)) return brut.slice(0, 10)
    const c = brut.replace(/\D/g, '').slice(0, 8)
    return c.length > 4 ? `${c.slice(0, 2)}/${c.slice(2, 4)}/${c.slice(4)}` : c.length > 2 ? `${c.slice(0, 2)}/${c.slice(2)}` : c
  }

  return (
    <span style={{ position: 'relative', display: 'flex', minWidth: 0 }}>
      <input
        id={id} aria-label={ariaLabel} className={className}
        value={text} placeholder="jj/mm/aaaa" inputMode="numeric" maxLength={10}
        onChange={(e) => {
          const t = masque(e.target.value)
          setText(t); setBad(false)
          const iso = parse(t)
          if (iso) onChange(iso)
        }}
        onBlur={() => {
          const iso = parse(text)
          if (iso) { setBad(false); setText(toFr(iso)) }
          else if (text.trim() === '') { setBad(false); if (value) onChange('') }
          else setBad(true)
        }}
        title={bad ? 'Date illisible : jj/mm/aaaa (ex. 02/05/1986)' : undefined}
        style={{ ...style, flex: 1, minWidth: 0, borderTopRightRadius: 0, borderBottomRightRadius: 0, ...(bad ? { borderColor: 'rgba(155,44,44,.55)' } : {}) }} />
      <button type="button" title="Ouvrir le calendrier" aria-label="Ouvrir le calendrier"
        onClick={() => { const el = nativeRef.current; if (!el) return; try { el.showPicker() } catch { el.focus() } }}
        style={{ flex: '0 0 auto', border: '1px solid rgba(34,34,34,.14)', borderLeft: 'none', background: '#fff', borderRadius: '0 9px 9px 0', padding: '0 11px', cursor: 'pointer', fontSize: '14px', lineHeight: 1 }}>📅</button>
      {/* Sélecteur natif invisible : seulement le calendrier (showPicker). */}
      <input ref={nativeRef} type="date" value={value || ''} max={max} onChange={(e) => onChange(e.target.value)} tabIndex={-1} aria-hidden
        style={{ position: 'absolute', left: 0, bottom: 0, width: 1, height: 1, opacity: 0, pointerEvents: 'none', border: 'none', padding: 0 }} />
    </span>
  )
}
