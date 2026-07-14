import { Fragment } from 'react'
import { RUBY, INK, MUT, FNT, FONT } from '../lib/theme'
import { DocIcon, Check, Lock, Clock } from '../components/Icons'
import BackButton from '../components/BackButton'
import type { Doc } from '../lib/types'

function StatusPill({ status }: { status: Doc['status'] }) {
  if (status === 'lu') {
    return (
      <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, padding: '5px 11px', borderRadius: 999, background: '#F3E7D8', color: '#6b4420', fontSize: '11px', fontWeight: 500, whiteSpace: 'nowrap' }}>
        <Check size={11} width={2.6} stroke="#6b4420" />Lu
      </span>
    )
  }
  return (
    <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, padding: '5px 11px', borderRadius: 999, background: '#F9EEF0', color: RUBY, fontSize: '11px', fontWeight: 500, whiteSpace: 'nowrap' }}>
      <span style={{ width: 6, height: 6, borderRadius: '50%', background: RUBY }} />À lire
    </span>
  )
}

export default function Documents({ documents, onBack }: { documents: Doc[]; onBack: () => void }) {
  const rowBorder = (last: boolean): React.CSSProperties =>
    last ? {} : { borderBottom: '1px solid rgba(35,34,32,.06)' }

  return (
    <main className="la-pad" style={{ maxWidth: 920, margin: '0 auto', padding: '32px 28px 72px', animation: 'laUp .35s ease both' }}>
      <BackButton onClick={onBack} />
      <div style={{ marginBottom: 22 }}>
        <p style={{ fontSize: '11px', letterSpacing: '.22em', textTransform: 'uppercase', color: MUT, fontWeight: 500, margin: '0 0 12px' }}>Votre dossier</p>
        <h1 style={{ fontWeight: 400, fontSize: '32px', letterSpacing: '-.02em', margin: '0 0 10px' }}>Mes documents</h1>
        <p style={{ fontSize: '14.5px', lineHeight: 1.55, color: MUT, margin: 0, maxWidth: '52ch' }}>Tout ce qu'il vous faut pour avancer, réuni au même endroit.</p>
      </div>

      <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, overflow: 'hidden', boxShadow: '0 1px 2px rgba(28,59,46,.04)' }}>
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', padding: '13px 22px', background: '#F9F8F5', borderBottom: '1px solid rgba(35,34,32,.07)' }}>
          <span style={{ fontSize: '10.5px', letterSpacing: '.14em', textTransform: 'uppercase', color: MUT, fontWeight: 600 }}>{documents.length} documents</span>
          <span style={{ fontSize: '11.5px', color: FNT }}>Mis à jour le 28 juin</span>
        </div>

        {documents.map((d, i) => {
          const last = i === documents.length - 1
          if (d.locked) {
            return (
              <div key={d.title} className="la-drow" style={{ display: 'flex', alignItems: 'center', gap: 16, padding: '16px 22px', ...rowBorder(last) }}>
                <span style={{ width: 42, height: 42, borderRadius: 11, background: '#F4EFE8', display: 'flex', alignItems: 'center', justifyContent: 'center', flex: '0 0 auto' }}>
                  <Lock size={17} stroke="#B8B2A8" width={1.6} />
                </span>
                <div style={{ flex: 1, minWidth: 0 }}>
                  <div style={{ fontSize: '14.5px', fontWeight: 600, color: MUT }}>{d.title}</div>
                  <div style={{ fontSize: '12px', color: FNT }}>Débloqué après validation de votre dossier</div>
                </div>
                <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, padding: '5px 11px', borderRadius: 999, background: '#F2EFE9', color: MUT, fontSize: '11px', fontWeight: 500, whiteSpace: 'nowrap', flex: '0 0 auto' }}>
                  <Lock size={10} stroke="#8A847C" width={2} />Niveau 2
                </span>
              </div>
            )
          }

          const isDip = !!d.legalNote
          return (
            <Fragment key={d.title}>
              <div className="la-drow" style={{ display: 'flex', alignItems: 'center', gap: 16, padding: '16px 22px', transition: 'background .2s', ...rowBorder(last && !isDip) }}>
                <span style={{ width: 42, height: 42, borderRadius: 11, background: '#F9EEF0', display: 'flex', alignItems: 'center', justifyContent: 'center', flex: '0 0 auto' }}>
                  <DocIcon name={d.icon} size={19} stroke={RUBY} />
                </span>
                <div style={{ flex: 1, minWidth: 0 }}>
                  <div style={{ fontSize: '14.5px', fontWeight: 600 }}>{d.title}</div>
                  <div style={{ fontSize: '12px', color: MUT }}>{d.meta}</div>
                </div>
                <div className="la-dright" style={{ display: 'flex', alignItems: 'center', gap: 12, flex: '0 0 auto' }}>
                  <StatusPill status={d.status} />
                  {isDip ? (
                    <button className="la-cta" style={{ background: RUBY, color: '#fff', border: 'none', borderRadius: 999, padding: '8px 16px', fontFamily: FONT, fontSize: '12px', fontWeight: 600, cursor: 'pointer', transition: 'filter .2s,gap .25s', whiteSpace: 'nowrap' }}>
                      Lire & accuser
                    </button>
                  ) : (
                    <button className="la-ghost" style={{ background: 'none', border: '1px solid rgba(35,34,32,.16)', borderRadius: 999, padding: '8px 16px', fontFamily: FONT, fontSize: '12px', color: INK, cursor: 'pointer', transition: 'border-color .2s,color .2s', whiteSpace: 'nowrap' }}>
                      Ouvrir
                    </button>
                  )}
                </div>
              </div>
              {isDip && (
                <div style={{ display: 'flex', alignItems: 'flex-start', gap: 9, padding: '12px 22px 16px 80px', ...rowBorder(last), background: '#FBF7F0' }}>
                  <Clock size={14} width={1.6} stroke={RUBY} style={{ flex: '0 0 auto', marginTop: 1 }} />
                  <span style={{ fontSize: '11.5px', color: '#6b4420', lineHeight: 1.5 }}>{d.legalNote}</span>
                </div>
              )}
            </Fragment>
          )
        })}
      </div>
    </main>
  )
}
