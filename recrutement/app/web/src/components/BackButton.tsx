import { MUT, FONT } from '../lib/theme'
import { useT } from '../lib/i18n'

export default function BackButton({ onClick }: { onClick: () => void }) {
  const T = useT()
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
      {T.backDashboard}
    </button>
  )
}
