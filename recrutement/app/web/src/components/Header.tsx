import { RUBY, MUT, FONT } from '../lib/theme'
import { Bell, Lock } from './Icons'
import type { View } from '../App'

const navStyle = (active: boolean): React.CSSProperties => ({
  fontSize: '12.5px',
  letterSpacing: '.02em',
  padding: '5px 0',
  cursor: 'pointer',
  background: 'none',
  border: 'none',
  fontFamily: FONT,
  whiteSpace: 'nowrap',
  borderBottom: '1.5px solid ' + (active ? RUBY : 'transparent'),
  color: active ? RUBY : MUT,
  fontWeight: active ? 500 : 400,
  transition: 'color .2s',
})

export default function Header({
  view,
  isN1,
  initials,
  onNav,
  onProfil,
}: {
  view: View
  isN1: boolean
  initials: string
  onNav: (v: View) => void
  onProfil: () => void
}) {
  return (
    <header
      style={{
        position: 'sticky',
        top: 0,
        zIndex: 50,
        background: 'rgba(252,251,248,.9)',
        backdropFilter: 'blur(12px)',
        borderBottom: '1px solid rgba(35,34,32,.07)',
      }}
    >
      <div
        className="la-pad"
        style={{
          maxWidth: 1180,
          margin: '0 auto',
          padding: '13px 28px',
          display: 'flex',
          alignItems: 'center',
          justifyContent: 'space-between',
          gap: 18,
        }}
      >
        <div style={{ display: 'flex', alignItems: 'center', gap: 18, minWidth: 0 }}>
          <img src="img/logo.png" alt="L'Atelier By" style={{ height: 19, width: 'auto', display: 'block' }} />
          <span style={{ width: 1, height: 20, background: 'rgba(35,34,32,.14)' }} />
          <span
            style={{
              fontSize: '10.5px',
              letterSpacing: '.2em',
              textTransform: 'uppercase',
              color: MUT,
              fontWeight: 500,
              whiteSpace: 'nowrap',
            }}
          >
            Espace candidat
          </span>
        </div>

        <nav className="la-nav-wrap" style={{ display: 'flex', alignItems: 'center', gap: 30 }}>
          <button className="la-nav" onClick={() => onNav('dashboard')} style={navStyle(view === 'dashboard')}>
            Tableau de bord
          </button>
          <button className="la-nav" onClick={() => onNav('videos')} style={navStyle(view === 'videos')}>
            Vidéothèque
          </button>
          <button
            className="la-nav"
            onClick={() => !isN1 && onNav('map')}
            style={navStyle(view === 'map')}
          >
            Emplacements
            {isN1 && (
              <Lock size={11} width={1.9} style={{ marginLeft: 5, verticalAlign: -1, opacity: 0.6 }} />
            )}
          </button>
          <button className="la-nav" onClick={() => onNav('documents')} style={navStyle(view === 'documents')}>
            Documents
          </button>
        </nav>

        <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
          <button
            aria-label="Notifications"
            style={{
              position: 'relative',
              width: 34,
              height: 34,
              borderRadius: '50%',
              border: '1px solid rgba(35,34,32,.12)',
              background: '#fff',
              cursor: 'pointer',
              display: 'flex',
              alignItems: 'center',
              justifyContent: 'center',
            }}
          >
            <Bell size={16} stroke="#5C5950" />
            <span
              style={{
                position: 'absolute',
                top: 5,
                right: 6,
                width: 7,
                height: 7,
                borderRadius: '50%',
                background: RUBY,
                border: '1.5px solid #fff',
              }}
            />
          </button>
          <button
            onClick={onProfil}
            title="Ma fiche profil"
            style={{
              width: 34,
              height: 34,
              borderRadius: '50%',
              background: RUBY,
              color: '#fff',
              display: 'flex',
              alignItems: 'center',
              justifyContent: 'center',
              fontSize: '12px',
              fontWeight: 600,
              letterSpacing: '.02em',
              border: '2px solid transparent',
              cursor: 'pointer',
              transition: 'border-color .2s',
            }}
          >
            {initials}
          </button>
        </div>
      </div>
    </header>
  )
}
