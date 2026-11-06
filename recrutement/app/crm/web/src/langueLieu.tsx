/* Badge de langue d'un lieu — Emplacements (« Gérer les emplacements ») et Localisations (liste et détail). */
import { useTableCp, type TableCp } from './cpBelgique'

const sansAccent = (x: string) => x.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z]+/g, ' ').trim()
const index = new WeakMap<TableCp, Map<string, string>>()
/** Code postal d'une commune ou localité belge (table bpost), d'après le nom du lieu (« Wavre — Rue du Commerce »). */
function cpDuNom(t: TableCp | null, nom: string): string {
  if (!t) return ''
  let m = index.get(t)
  if (!m) {
    m = new Map()
    for (const i of t.values()) for (const n of [i.commune, ...i.localites]) { const k = sansAccent(n); if (k && !m.has(k)) m.set(k, i.cp) }
    index.set(t, m)
  }
  const tete = nom.split(/\s[—–-]\s/)[0]
  return m.get(sansAccent(tete)) ?? m.get(sansAccent(tete.split(/\s+/)[0])) ?? ''
}

/** Langue d'un lieu (client, 5 nov. 2026 : « un petit badge avec la langue de la province ou de l'emplacement ») :
 * d'après le code postal — Bruxelles (1000-1299) bilingue, Flandre et Brabant flamand (1500-3999, 8000-9999) NL,
 * Communauté germanophone (4700-4791) DE, le reste FR ; sans code postal, le nom d'une province flamande ou wallonne. */
export function langueDuLieu(cp: string | null | undefined, nom: string): { code: string; titre: string } | null {
  const n = Number(String(cp ?? '').replace(/\D/g, '').slice(0, 4))
  if (n >= 1000 && n <= 9999) {
    if (n <= 1299) return { code: 'FR · NL', titre: 'Bruxelles-Capitale : bilingue français / néerlandais' }
    if ((n >= 1500 && n <= 3999) || n >= 8000) return { code: 'NL', titre: `Code postal ${n} : néerlandophone` }
    if (n >= 4700 && n <= 4791) return { code: 'DE', titre: `Code postal ${n} : germanophone (les documents partent en français)` }
    return { code: 'FR', titre: `Code postal ${n} : francophone` }
  }
  const t = nom.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
  if (/vlaanderen|vlaams|antwerpen|anvers|limbu?o?rg|flandre|brabant flamand/.test(t)) return { code: 'NL', titre: 'Province néerlandophone' }
  if (/bruxelles|brussel/.test(t)) return { code: 'FR · NL', titre: 'Bruxelles-Capitale : bilingue' }
  if (/hainaut|namur|liege|luxembourg|brabant wallon|wallonie/.test(t)) return { code: 'FR', titre: 'Province francophone' }
  return null
}

/** Le petit badge (rectangle aux coins arrondis) ; rien quand la langue ne se déduit pas. */
export function BadgeLangue({ cp, nom }: { cp?: string | null; nom: string }) {
  const table = useTableCp()
  const aCp = /\d{4}/.test(String(cp ?? ''))
  const lg = langueDuLieu(aCp ? cp : (langueDuLieu(null, nom) ? null : cpDuNom(table, nom)), nom)
  if (!lg) return null
  return (
    <span title={lg.titre} style={{ display: 'inline-block', minWidth: 30, textAlign: 'center', boxSizing: 'border-box', borderRadius: 999, padding: '3px 6px', fontSize: '10.5px', fontWeight: 600, letterSpacing: '.03em', whiteSpace: 'nowrap', lineHeight: 1.3,
      background: lg.code === 'NL' ? '#EAF1FB' : lg.code === 'FR' ? '#EDE7DE' : '#F4EEF8', color: lg.code === 'NL' ? '#2457A6' : lg.code === 'FR' ? '#1C1A17' : '#5B3A7A' }}>{lg.code}</span>
  )
}
