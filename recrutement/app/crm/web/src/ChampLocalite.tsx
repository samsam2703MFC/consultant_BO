/**
 * Localité et province à côté du code postal — UN seul jeu de champs, lu par
 * le formulaire « Nouveau candidat / Compléter la fiche » et par l'onglet
 * Profil de la fiche. Règles dans cpBelgique.ts.
 */
import React from 'react'
import { type TableCp, cpBelge, infoCp, localiteDuCode, localiteDuCp } from './cpBelgique'

/**
 * Code postal belge à plusieurs localités : liste (la saisie d'origine,
 * absente de la liste, reste proposée telle quelle). Une seule : le champ la
 * montre, modifiable. Code inconnu ou étranger : saisie libre.
 */
export function ChampLocalite({ table, cp, value, onChange, style }: {
  table: TableCp | null; cp: string; value: string; onChange: (v: string) => void; style: React.CSSProperties
}) {
  const i = infoCp(table, cp)
  if (i && i.localites.length > 1) {
    const dans = localiteDuCp(i, value)
    const libre = value.trim() && !dans ? value.trim() : ''
    const courant = dans ?? (libre || localiteDuCode(i))
    return (
      <select className="crm-in" style={{ ...style, appearance: 'auto', cursor: 'pointer' }} value={courant}
        onChange={(e) => onChange(e.target.value)} title={`Localités du code postal ${i.cp} (commune de ${i.commune})`}>
        {libre && <option value={libre}>{libre} (saisi)</option>}
        {!i.localites.includes(i.commune) && <option value={i.commune}>{i.commune} (commune)</option>}
        {i.localites.map((l) => <option key={l} value={l}>{l !== i.commune ? `${l} — ${i.commune}` : l}</option>)}
      </select>
    )
  }
  const attendu = !!cpBelge(cp) && !i && !!table
  return (
    <input className="crm-in" style={style} maxLength={80} value={value || (i ? localiteDuCode(i) : '')}
      onChange={(e) => onChange(e.target.value)}
      placeholder={attendu ? 'Code postal inconnu — tapez la localité' : 'Localité'} />
  )
}

/** La province : déduite du code postal, jamais saisie. */
export function ChampProvince({ province, cp, style }: { province: string; cp: string; style: React.CSSProperties }) {
  return (
    <div style={{ ...style, background: '#EDE7DE', color: province ? '#1C1A17' : '#B8B2A8', cursor: 'default', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}
      title={province ? 'Déduite du code postal' : cp.trim() ? 'Code postal hors Belgique ou inconnu' : 'Se déduit du code postal'}>
      {province || '—'}
    </div>
  )
}
