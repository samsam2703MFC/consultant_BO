import { RUBY, MUT, FONT } from '../lib/theme'
import { Lock } from './Icons'
import type { View } from '../App'
import type { Bootstrap } from '../lib/types'
import { useT, type Lang } from '../lib/i18n'
import LangSwitch from './LangSwitch'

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
  completion,
  sections,
  onNav,
  onProfil,
  onLogout,
  onLang,
}: {
  view: View
  isN1: boolean
  initials: string
  /** Avancement du dossier (%) — badge « Mon dossier » du header. */
  completion: number
  sections: NonNullable<Bootstrap['sections']>
  onNav: (v: View) => void
  onProfil: () => void
  onLogout: () => void
  /** Choix de langue : enregistré sur la fiche du candidat par l'appelant. */
  onLang: (l: Lang) => void
}) {
  const T = useT()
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
          <span className="la-hidesm" style={{ width: 1, height: 20, background: 'rgba(35,34,32,.14)' }} />
          <span
            className="la-hidesm"
            style={{
              fontSize: '10.5px',
              letterSpacing: '.2em',
              textTransform: 'uppercase',
              color: MUT,
              fontWeight: 500,
              whiteSpace: 'nowrap',
            }}
          >
            {T.portalName}
          </span>
        </div>

        <nav className="la-nav-wrap" style={{ display: 'flex', alignItems: 'center', gap: 30, overflowX: 'auto', scrollbarWidth: 'none' }}>
          <button className="la-nav" onClick={() => onNav('dashboard')} style={navStyle(view === 'dashboard')}>
            {T.navHome}
          </button>
          <button className="la-nav" onClick={() => onNav('parcours')} style={navStyle(view === 'parcours')}>
            {T.navParcours}
          </button>
          {sections.videos && (
            <button className="la-nav" onClick={() => onNav('videos')} style={navStyle(view === 'videos')}>
              {T.navVideos}
            </button>
          )}
          {sections.map && (
            <button
              className="la-nav"
              onClick={() => !isN1 && onNav('map')}
              style={navStyle(view === 'map')}
            >
              {T.navMap}
              {isN1 && (
                <Lock size={11} width={1.9} style={{ marginLeft: 5, verticalAlign: -1, opacity: 0.6 }} />
              )}
            </button>
          )}
          {sections.documents && (
            <button className="la-nav" onClick={() => onNav('documents')} style={navStyle(view === 'documents')}>
              {T.navDocs}
            </button>
          )}
        </nav>

        <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
          {/* Langue du candidat : FR · NL · EN, enregistrée sur sa fiche. */}
          <LangSwitch onChange={onLang} />
          {/* Mon dossier : l'avancement vit dans le header, pas dans la page. */}
          <button
            onClick={onProfil}
            title={T.myFileTitle}
            className="la-hidecol"
            style={{ display: 'inline-flex', alignItems: 'center', gap: 8, background: '#fff', border: '1px solid rgba(35,34,32,.12)', borderRadius: 999, padding: '7px 13px', cursor: 'pointer', fontFamily: FONT, whiteSpace: 'nowrap' }}
          >
            <span style={{ fontSize: '11.5px', color: MUT, fontWeight: 500 }}>{T.myFile}</span>
            <span style={{ fontSize: '12.5px', color: RUBY, fontWeight: 600 }}>{completion}%</span>
          </button>
          <button
            onClick={onProfil}
            title={T.profileTitle}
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
          <button
            onClick={onLogout}
            title={T.logout}
            aria-label={T.logout}
            style={{
              width: 34,
              height: 34,
              borderRadius: '50%',
              border: '1px solid rgba(35,34,32,.12)',
              background: '#fff',
              cursor: 'pointer',
              display: 'flex',
              alignItems: 'center',
              justifyContent: 'center',
              color: '#5C5950',
            }}
          >
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.8} strokeLinecap="round" strokeLinejoin="round">
              <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
              <path d="M16 17l5-5-5-5M21 12H9" />
            </svg>
          </button>
        </div>
      </div>
    </header>
  )
}
