// L'heure toujours en 24 h (18/12/2026, Sam : « mettre le date picker en format 24:00 »). Le champ natif
// <input type="time"> suit la langue du navigateur et du système : sur un poste réglé en anglais, il affiche « 11:00 AM ».
// Une liste « HH:MM » s'affiche partout pareil. La valeur reste une chaîne « HH:MM » (ou '' si rien n'est choisi), comme celle
// du champ natif : les écrans qui l'utilisaient n'ont rien d'autre à changer.

type Props = {
  value: string
  onChange: (v: string) => void
  min?: string
  max?: string
  /** Écart entre deux heures proposées, en minutes (15 par défaut). */
  pas?: number
  /** Ajoute un choix vide (« --:-- ») : pour un champ qui peut rester sans heure. */
  vide?: boolean
  disabled?: boolean
  className?: string
  'aria-label'?: string
  title?: string
}

const enMinutes = (h: string): number | null => {
  const m = /^(\d{1,2}):(\d{2})/.exec(h || '')
  if (!m) return null
  const t = Number(m[1]) * 60 + Number(m[2])
  return t >= 0 && t < 24 * 60 ? t : null
}
const versTexte = (t: number) => `${String(Math.floor(t / 60)).padStart(2, '0')}:${String(t % 60).padStart(2, '0')}`

export function heures24(min = '00:00', max = '23:59', pas = 15, garder?: string): string[] {
  const a = enMinutes(min) ?? 0
  const b = enMinutes(max) ?? 24 * 60 - 1
  const p = Math.max(1, Math.round(pas))
  const out: number[] = []
  for (let t = a; t <= b; t += p) out.push(t)
  const g = enMinutes(garder ?? '')
  if (g !== null && !out.includes(g)) out.push(g)
  return out.sort((x, y) => x - y).map(versTexte)
}

export default function Heure24({ value, onChange, min, max, pas = 15, vide, disabled, className, title, ...aria }: Props) {
  const v = enMinutes(value) === null ? '' : versTexte(enMinutes(value) as number)
  const choix = heures24(min, max, pas, v)
  return (
    <select
      className={`heure24${className ? ' ' + className : ''}`}
      value={v}
      disabled={disabled}
      title={title}
      aria-label={aria['aria-label']}
      onChange={(e) => onChange(e.target.value)}
    >
      {vide || v === '' ? <option value="">--:--</option> : null}
      {choix.map((h) => (
        <option key={h} value={h}>
          {h}
        </option>
      ))}
    </select>
  )
}
