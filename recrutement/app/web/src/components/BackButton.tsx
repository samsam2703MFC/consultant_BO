import { MUT, FONT } from '../lib/theme'

export default function BackButton({ onClick }: { onClick: () => void }) {
  return (
    <button
      onClick={onClick}
      style={{
        display: 'inline-flex',
        alignItems: 'center',
        gap: 7,
        background: 'none',
        border: 'none',
        cursor: 'pointer',
        fontFamily: FONT,
        fontSize: '12.5px',
        color: MUT,
        padding: 0,
        marginBottom: 22,
        whiteSpace: 'nowrap',
      }}
    >
      ← Tableau de bord
    </button>
  )
}
