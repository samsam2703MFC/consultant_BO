import { useState } from 'react'
import { ABR } from '../lib/theme'

/**
 * Portrait de l'interlocuteur recrutement : la photo réglée dans le CRM
 * (équipe), sinon — ou si elle ne charge pas — ses initiales.
 *
 * L'`alt` est vide à dessein : le nom est toujours écrit juste à côté, et une
 * photo cassée ne doit pas le répéter (texte alternatif) sur une 2ᵉ ligne.
 */
export default function HostAvatar({ photo, name, size }: { photo?: string; name: string; size: number }) {
  const [broken, setBroken] = useState(false)
  const initials = name.trim().split(/\s+/).map((w) => w[0] ?? '').join('').slice(0, 2).toUpperCase() || 'LB'
  if (photo && !broken) {
    return <img src={photo} alt="" onError={() => setBroken(true)}
      style={{ width: size, height: size, borderRadius: '50%', objectFit: 'cover', flex: '0 0 auto', border: '1px solid rgba(35,34,32,.1)' }} />
  }
  return (
    <span style={{ width: size, height: size, borderRadius: '50%', background: ABR, color: '#6b4420', display: 'flex', alignItems: 'center', justifyContent: 'center', flex: '0 0 auto', fontSize: Math.round(size * 0.36), fontWeight: 600 }}>
      {initials}
    </span>
  )
}
