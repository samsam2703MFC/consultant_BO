import type { ReactNode } from 'react'
import { RUBY, MUT } from '../lib/theme'
import { Lock } from './Icons'

export default function ModuleCard({
  icon,
  title,
  subtitle,
  cta,
  locked = false,
  onClick,
}: {
  icon: ReactNode
  title: string
  subtitle: string
  cta: string
  locked?: boolean
  onClick: () => void
}) {
  return (
    <div
      onClick={onClick}
      className="la-mod"
      style={{
        textAlign: 'left',
        position: 'relative',
        background: '#fff',
        border: '1px solid rgba(35,34,32,.1)',
        borderRadius: 16,
        padding: 22,
        cursor: 'pointer',
        transition: 'border-color .25s,transform .25s',
        display: 'flex',
        flexDirection: 'column',
        gap: 14,
        overflow: 'hidden',
      }}
    >
      <span
        style={{
          width: 44,
          height: 44,
          borderRadius: '50%',
          background: '#F9EEF0',
          display: 'flex',
          alignItems: 'center',
          justifyContent: 'center',
        }}
      >
        {icon}
      </span>
      <div>
        <div style={{ fontSize: '15px', fontWeight: 600, marginBottom: 3 }}>{title}</div>
        <div style={{ fontSize: '12.5px', color: MUT }}>{subtitle}</div>
      </div>
      <span style={{ marginTop: 'auto', fontSize: '12px', color: RUBY, display: 'inline-flex', alignItems: 'center', gap: 6 }}>
        {cta} →
      </span>

      {locked && (
        <div
          style={{
            position: 'absolute',
            inset: 0,
            background: 'rgba(252,251,248,.72)',
            backdropFilter: 'blur(4px)',
            display: 'flex',
            flexDirection: 'column',
            alignItems: 'center',
            justifyContent: 'center',
            textAlign: 'center',
            padding: 18,
            gap: 9,
          }}
        >
          <span style={{ width: 40, height: 40, borderRadius: '50%', background: RUBY, display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
            <Lock size={17} stroke="#fff" width={1.8} />
          </span>
          <span style={{ fontSize: '12px', color: '#232220', fontWeight: 500, lineHeight: 1.4, maxWidth: '22ch' }}>
            Débloqué après validation de votre dossier
          </span>
        </div>
      )}
    </div>
  )
}
