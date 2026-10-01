import { Fragment } from 'react'
import { RUBY, INK, MUT, FNT, FONT } from '../lib/theme'
import { DocIcon, Check, Lock, Clock } from '../components/Icons'
import BackButton from '../components/BackButton'
import type { Doc } from '../lib/types'
import { useT } from '../lib/i18n'

/** Largeurs des colonnes « état » et « action » de la liste (alignement des pastilles). */
const PILL_COL = 96
const BTN_COL = 150

function StatusPill({ status }: { status: Doc['status'] }) {
  const T = useT()
  if (status === 'lu') {
    return (
      <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, padding: '5px 11px', borderRadius: 999, background: '#F3E7D8', color: '#6b4420', fontSize: '11px', fontWeight: 500, whiteSpace: 'nowrap' }}>
        <Check size={11} width={2.6} stroke="#6b4420" />{T.docRead}
      </span>
    )
  }
  return (
    <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, padding: '5px 11px', borderRadius: 999, background: '#F9EEF0', color: RUBY, fontSize: '11px', fontWeight: 500, whiteSpace: 'nowrap' }}>
      <span style={{ width: 6, height: 6, borderRadius: '50%', background: RUBY }} />{T.docToRead}
    </span>
  )
}

export default function Documents({ documents, onBack }: { documents: Doc[]; onBack: () => void }) {
  const T = useT()
  const rowBorder = (last: boolean): React.CSSProperties =>
    last ? {} : { borderBottom: '1px solid rgba(35,34,32,.06)' }

  return (
    <main className="la-pad" style={{ maxWidth: 920, margin: '0 auto', padding: '32px 28px 72px', animation: 'laUp .35s ease both' }}>
      <BackButton onClick={onBack} />
      <div style={{ marginBottom: 22 }}>
        <p style={{ fontSize: '11px', letterSpacing: '.22em', textTransform: 'uppercase', color: MUT, fontWeight: 500, margin: '0 0 12px' }}>{T.yourFile}</p>
        <h1 style={{ fontWeight: 400, fontSize: '32px', letterSpacing: '-.02em', margin: '0 0 10px' }}>{T.myDocs}</h1>
        <p style={{ fontSize: '14.5px', lineHeight: 1.55, color: MUT, margin: 0, maxWidth: '52ch' }}>{T.docsLede}</p>
      </div>

      <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, overflow: 'hidden', boxShadow: '0 1px 2px rgba(28,59,46,.04)' }}>
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', padding: '13px 22px', background: '#F9F8F5', borderBottom: '1px solid rgba(35,34,32,.07)' }}>
          <span style={{ fontSize: '10.5px', letterSpacing: '.14em', textTransform: 'uppercase', color: MUT, fontWeight: 600 }}>{T.docCount(documents.length)}</span>
          <span style={{ fontSize: '11.5px', color: FNT }}>{T.docsUpdated}</span>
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
                  <div style={{ fontSize: '12px', color: FNT }}>{T.unlockAfter}</div>
                </div>
                {/* Mêmes colonnes fixes que les lignes ouvertes : la pastille
                    « Niveau 2 » s'aligne sur les pastilles d'état. */}
                <div style={{ display: 'flex', alignItems: 'center', gap: 12, flex: '0 0 auto' }}>
                  <span style={{ width: PILL_COL, flex: '0 0 auto', display: 'flex', justifyContent: 'flex-start' }}>
                    <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, padding: '5px 11px', borderRadius: 999, background: '#F2EFE9', color: MUT, fontSize: '11px', fontWeight: 500, whiteSpace: 'nowrap' }}>
                      <Lock size={10} stroke="#8A847C" width={2} />{T.level2}
                    </span>
                  </span>
                  <span style={{ width: BTN_COL, flex: '0 0 auto' }} />
                </div>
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
                  {/* Pastille et bouton dans des colonnes de largeur fixe : « Lu »,
                      « Gelezen » ou « To read » n'ont pas la même longueur, les
                      pastilles restent alignées d'une ligne à l'autre. */}
                  <span style={{ width: PILL_COL, flex: '0 0 auto', display: 'flex', justifyContent: 'flex-start' }}><StatusPill status={d.status} /></span>
                  <span style={{ width: BTN_COL, flex: '0 0 auto', display: 'flex', justifyContent: 'flex-end' }}>
                  {isDip ? (
                    <button className="la-cta" style={{ background: RUBY, color: '#fff', border: 'none', borderRadius: 999, padding: '8px 16px', fontFamily: FONT, fontSize: '12px', fontWeight: 600, cursor: 'pointer', transition: 'filter .2s,gap .25s', whiteSpace: 'nowrap' }}>
                      {T.readAck}
                    </button>
                  ) : (
                    <button className="la-ghost" style={{ background: 'none', border: '1px solid rgba(35,34,32,.16)', borderRadius: 999, padding: '8px 16px', fontFamily: FONT, fontSize: '12px', color: INK, cursor: 'pointer', transition: 'border-color .2s,color .2s', whiteSpace: 'nowrap' }}>
                      {T.open}
                    </button>
                  )}
                  </span>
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
