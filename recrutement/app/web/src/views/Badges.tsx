import { RUBY, INK, MUT } from '../lib/theme'
import { BadgeIcon, Lock } from '../components/Icons'
import BackButton from '../components/BackButton'
import type { Badge } from '../lib/types'

export default function Badges({ badges, onBack }: { badges: Badge[]; onBack: () => void }) {
  const earnedCount = badges.filter((b) => b.earned).length

  return (
    <main className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '32px 28px 72px', animation: 'laUp .35s ease both' }}>
      <BackButton onClick={onBack} />
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-end', gap: 20, flexWrap: 'wrap', marginBottom: 30 }}>
        <div>
          <p style={{ fontSize: '11px', letterSpacing: '.22em', textTransform: 'uppercase', color: MUT, fontWeight: 500, margin: '0 0 12px' }}>Votre collection</p>
          <h1 style={{ fontWeight: 400, fontSize: '32px', letterSpacing: '-.02em', margin: 0 }}>Mes badges</h1>
        </div>
        <span style={{ fontSize: '12.5px', color: MUT }}>
          {earnedCount} débloqués sur {badges.length} — chaque étape de votre parcours en révèle un nouveau.
        </span>
      </div>

      <div className="la-mods" style={{ display: 'grid', gridTemplateColumns: '1fr 1fr 1fr', gap: '26px 18px' }}>
        {badges.map((b, i) => (
          <div key={b.code} className="la-badge" style={{ display: 'flex', flexDirection: 'column', alignItems: 'center', textAlign: 'center', gap: 12, transition: 'transform .25s' }}>
            {b.earned ? (
              <div
                style={{
                  position: 'relative',
                  width: 88,
                  height: 88,
                  borderRadius: '50%',
                  background: '#F9EEF0',
                  border: '2px solid #8D1D2C',
                  display: 'flex',
                  alignItems: 'center',
                  justifyContent: 'center',
                  overflow: 'hidden',
                  boxShadow: '0 6px 18px rgba(141,29,44,.14)',
                  ...(b.code === 'valide' ? { animation: 'laPop .5s ease both' } : {}),
                }}
              >
                <BadgeIcon name={b.icon} size={40} stroke={RUBY} />
                <div
                  style={{
                    position: 'absolute',
                    top: '-50%',
                    left: 0,
                    width: '26%',
                    height: '200%',
                    background: 'linear-gradient(90deg,transparent,rgba(255,255,255,.85),transparent)',
                    animation: `laShine 4s ease-in-out infinite ${(i % 3) * 0.6}s`,
                  }}
                />
              </div>
            ) : (
              <div style={{ position: 'relative', width: 88, height: 88, borderRadius: '50%', background: '#F4EFE8', border: '2px solid rgba(35,34,32,.1)', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
                <BadgeIcon name={b.icon} size={38} stroke="#BDB6A9" />
                <div style={{ position: 'absolute', bottom: 0, right: 0, width: 22, height: 22, borderRadius: '50%', background: '#fff', border: '1px solid rgba(35,34,32,.1)', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
                  <Lock size={11} stroke="#8A847C" width={1.9} />
                </div>
              </div>
            )}
            <div>
              <div style={{ fontSize: '13.5px', fontWeight: 600, color: b.earned ? INK : '#B8B2A8' }}>{b.name}</div>
              <div style={{ fontSize: '11px', color: MUT, marginTop: 2 }}>{b.label}</div>
            </div>
          </div>
        ))}
      </div>
    </main>
  )
}
