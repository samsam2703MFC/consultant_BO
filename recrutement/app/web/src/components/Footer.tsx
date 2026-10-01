import { INK, FNT } from '../lib/theme'
import { useT } from '../lib/i18n'

export default function Footer() {
  const T = useT()
  return (
    <footer style={{ borderTop: '1px solid rgba(35,34,32,.08)', marginTop: 12 }}>
      <div
        className="la-pad"
        style={{
          maxWidth: 1180,
          margin: '0 auto',
          padding: '26px 28px',
          display: 'flex',
          alignItems: 'center',
          justifyContent: 'space-between',
          gap: 16,
          flexWrap: 'wrap',
        }}
      >
        <span style={{ fontSize: '15px', color: INK, fontStyle: 'italic', letterSpacing: '.01em' }}>
          {T.footerQuote}
        </span>
        <span style={{ fontSize: '11px', color: FNT, letterSpacing: '.04em' }}>
          {T.footerLine}
        </span>
      </div>
    </footer>
  )
}
