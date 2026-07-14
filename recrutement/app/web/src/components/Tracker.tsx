import { RUBY, ABR, INK, MUT, FNT, HAIR } from '../lib/theme'
import { Check, Lock } from './Icons'
import type { Step } from '../lib/types'

function Shop({ size = 16 }: { size?: number }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.6} strokeLinecap="round" strokeLinejoin="round">
      <path d="M4 9l1.4-4h13.2L20 9M4 9v10h16V9M4 9h16" />
      <path d="M9 19v-5h6v5" />
    </svg>
  )
}

export default function Tracker({ steps }: { steps: Step[] }) {
  const active = steps.findIndex((s) => s.state === 'active')
  const fillPct = (active / (steps.length - 1)) * 100

  return (
    <section
      id="parcours"
      style={{
        background: '#fff',
        border: '1px solid rgba(35,34,32,.1)',
        borderRadius: 18,
        padding: '26px 26px 24px',
        boxShadow: '0 1px 2px rgba(28,59,46,.04),0 6px 22px rgba(28,59,46,.05)',
        marginBottom: 26,
      }}
    >
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'baseline', gap: 14, marginBottom: 8 }}>
        <h2 style={{ fontWeight: 400, fontSize: '19px', letterSpacing: '-.01em', margin: 0 }}>
          Votre parcours en {steps.length} étapes
        </h2>
        <span style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: FNT, fontWeight: 500 }}>
          De la candidature à l'ouverture
        </span>
      </div>

      <div style={{ overflowX: 'auto', padding: '14px 2px 4px' }}>
        <div style={{ position: 'relative', minWidth: 812 }}>
          <div style={{ position: 'absolute', left: 28, right: 28, top: 25, height: 2, background: 'rgba(35,34,32,.12)' }} />
          <div
            style={{
              position: 'absolute',
              left: 28,
              top: 25,
              height: 2,
              width: `calc((100% - 56px) * ${fillPct} / 100)`,
              background: 'linear-gradient(90deg,#F2C9A0,#8D1D2C)',
              borderRadius: 999,
              transition: 'width .4s ease',
            }}
          />
          <div style={{ position: 'relative', display: 'flex', justifyContent: 'space-between' }}>
            {steps.map((s) => {
              const done = s.state === 'done'
              const isAct = s.state === 'active'
              const dot: React.CSSProperties = {
                width: 38,
                height: 38,
                borderRadius: '50%',
                display: 'flex',
                alignItems: 'center',
                justifyContent: 'center',
                flex: '0 0 auto',
                transition: 'all .3s ease',
                ...(done
                  ? { background: ABR, color: INK }
                  : isAct
                    ? { background: RUBY, color: '#fff', boxShadow: '0 0 0 6px rgba(141,29,44,.15)', animation: 'laPulse 2.2s ease-in-out infinite' }
                    : { background: '#fff', color: FNT, border: '1.5px solid ' + HAIR }),
              }
              return (
                <div key={s.position} style={{ display: 'flex', flexDirection: 'column', alignItems: 'center', width: '12.5%', textAlign: 'center' }}>
                  <div style={dot}>
                    {done && <Check size={17} width={2.1} />}
                    {isAct && <span style={{ fontSize: '14px', fontWeight: 600 }}>{s.position}</span>}
                    {!done && !isAct && (s.isFinal ? <Shop size={16} /> : <Lock size={13} width={1.7} />)}
                  </div>
                  <div
                    style={{
                      fontSize: '11.5px',
                      fontWeight: 600,
                      lineHeight: 1.2,
                      color: isAct ? RUBY : done ? INK : FNT,
                      margin: '11px 0 3px',
                      padding: '0 2px',
                      whiteSpace: 'nowrap',
                    }}
                  >
                    {s.name}
                  </div>
                  <div
                    style={{
                      fontSize: '10px',
                      letterSpacing: '.01em',
                      color: isAct ? RUBY : MUT,
                      opacity: done || isAct ? 1 : 0.75,
                      padding: '0 2px',
                      whiteSpace: 'nowrap',
                    }}
                  >
                    {s.subtitle}
                  </div>
                </div>
              )
            })}
          </div>
        </div>
      </div>
    </section>
  )
}
