import { INK, FNT } from '../lib/theme'

export default function Footer() {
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
          « Ceci n'est pas une boulangerie »
        </span>
        <span style={{ fontSize: '11px', color: FNT, letterSpacing: '.04em' }}>
          L'Atelier By · Espace candidat franchisé · Belgique
        </span>
      </div>
    </footer>
  )
}
