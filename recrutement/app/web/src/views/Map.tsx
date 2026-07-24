import { useRef, useState } from 'react'
import { RUBY, ABR, INK, MUT, FNT } from '../lib/theme'
import { Lock, Chevron } from '../components/Icons'
import BackButton from '../components/BackButton'
import type { MapLocation, Opportunity } from '../lib/types'

const OPP_BADGE: Record<Opportunity['kind'], { bg: string; c: string }> = {
  avail: { bg: '#F2C9A0', c: '#6b4420' },
  signed: { bg: '#D4EDDA', c: '#1A6629' },
  works: { bg: '#DDEEFF', c: '#1558A0' },
  prospect: { bg: '#EFECE6', c: '#8A847C' },
}

export default function Map({
  locations,
  opportunities,
  level,
  onBack,
}: {
  locations: MapLocation[]
  opportunities: Opportunity[]
  level: number
  onBack: () => void
}) {
  const n2 = level === 2
  const [sel, setSel] = useState<MapLocation | null>(null)
  const track = useRef<HTMLDivElement>(null)

  const targets = locations.filter((l) => l.type === 'target')
  const pins = locations.filter((l) => l.type === 'shop' || l.type === 'available')
  const selLocked = sel?.type === 'available' && !n2

  const scroll = (dx: number) => track.current?.scrollBy({ left: dx, behavior: 'smooth' })

  return (
    <main className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '32px 28px 72px', animation: 'laUp .35s ease both' }}>
      <BackButton onClick={onBack} />
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-end', gap: 20, flexWrap: 'wrap', marginBottom: 22 }}>
        <div>
          <p style={{ fontSize: '11px', letterSpacing: '.22em', textTransform: 'uppercase', color: MUT, fontWeight: 500, margin: '0 0 12px' }}>Réseau & développement · Belgique</p>
          <h1 style={{ fontWeight: 400, fontSize: '32px', letterSpacing: '-.02em', margin: 0 }}>Carte des emplacements</h1>
        </div>
        <span style={{ display: 'inline-flex', alignItems: 'center', gap: 9, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 999, padding: '9px 16px', fontSize: '12.5px', color: INK }}>
          <span style={{ width: 9, height: 9, borderRadius: '50%', background: ABR, border: '1px solid #c17a2a' }} />
          2 emplacements disponibles en Brabant wallon
        </span>
      </div>

      <div className="la-cols" style={{ display: 'grid', gridTemplateColumns: '240px 1fr', gap: 20, alignItems: 'start' }}>
        {/* Filters */}
        <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: 20, display: 'flex', flexDirection: 'column', gap: 18 }}>
          <div>
            <div style={{ fontSize: '10.5px', letterSpacing: '.14em', textTransform: 'uppercase', color: MUT, fontWeight: 500, marginBottom: 8 }}>Province</div>
            <div style={{ position: 'relative' }}>
              <select style={{ width: '100%', appearance: 'none', fontSize: '13px', color: INK, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '11px 14px', fontFamily: 'inherit' }}>
                <option>Toutes les provinces</option><option>Brabant wallon</option><option>Namur</option><option>Hainaut</option><option>Bruxelles</option>
              </select>
              <span style={{ position: 'absolute', right: 13, top: 14, pointerEvents: 'none', color: MUT }}>▾</span>
            </div>
          </div>
          <div>
            <div style={{ fontSize: '10.5px', letterSpacing: '.14em', textTransform: 'uppercase', color: MUT, fontWeight: 500, marginBottom: 10 }}>Disponibilité</div>
            {['Boutiques existantes', 'Emplacements disponibles', 'Zones cibles 2029'].map((l) => (
              <label key={l} style={{ display: 'flex', alignItems: 'center', gap: 9, fontSize: '13px', color: INK, padding: '5px 0', cursor: 'pointer' }}>
                <input type="checkbox" defaultChecked style={{ accentColor: RUBY }} />{l}
              </label>
            ))}
          </div>
          <div>
            <div style={{ fontSize: '10.5px', letterSpacing: '.14em', textTransform: 'uppercase', color: MUT, fontWeight: 500, marginBottom: 10 }}>Surface</div>
            <input type="range" min={60} max={150} defaultValue={95} style={{ width: '100%', accentColor: RUBY }} />
            <div style={{ fontSize: '12px', color: MUT, marginTop: 4 }}>60 – 150 m²</div>
          </div>
          <div style={{ borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 14, display: 'flex', flexDirection: 'column', gap: 9 }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: 9, fontSize: '12px', color: '#5C5950' }}><span style={{ width: 14, height: 14, borderRadius: '50%', background: RUBY }} />Boutique du réseau</div>
            <div style={{ display: 'flex', alignItems: 'center', gap: 9, fontSize: '12px', color: '#5C5950' }}><span style={{ width: 14, height: 14, borderRadius: '50%', background: ABR, border: '1px solid #c17a2a' }} />Disponible</div>
            <div style={{ display: 'flex', alignItems: 'center', gap: 9, fontSize: '12px', color: '#5C5950' }}><span style={{ width: 14, height: 14, borderRadius: '50%', border: '1.5px dashed #8A847C' }} />Zone cible</div>
          </div>
        </div>

        {/* Map */}
        <div style={{ position: 'relative', background: '#F4EFE8', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, overflow: 'hidden', aspectRatio: '4/3', minHeight: 420 }}>
          <svg viewBox="0 0 100 100" preserveAspectRatio="none" style={{ position: 'absolute', inset: 0, width: '100%', height: '100%' }}>
            <path d="M18 30 Q26 20 38 22 Q46 16 56 22 Q66 20 70 30 Q80 34 76 46 Q82 58 72 66 Q70 80 56 82 Q46 90 38 82 Q26 82 24 70 Q14 62 20 50 Q12 40 18 30 Z" fill="#FBF3EC" stroke="rgba(141,29,44,.16)" strokeWidth={0.5} />
          </svg>

          {targets.map((t) => (
            <div key={t.name} style={{ position: 'absolute', left: t.x + '%', top: t.y + '%', transform: 'translate(-50%,-50%)' }}>
              <div style={{ width: 56, height: 56, borderRadius: '50%', border: '1.5px dashed rgba(141,29,44,.4)' }} />
            </div>
          ))}

          {pins.map((p) => {
            const isSelected = sel?.name === p.name
            const showLabel = p.type === 'available' || isSelected
            return (
              <button
                key={p.name}
                className="la-pin"
                onClick={() => setSel(p)}
                style={{ position: 'absolute', left: p.x + '%', top: p.y + '%', transform: 'translate(-50%,-100%)', cursor: 'pointer', background: 'none', border: 'none', padding: 0, zIndex: isSelected ? 3 : 2 }}
              >
                {p.type === 'shop' ? (
                  <svg width="26" height="32" viewBox="0 0 24 30" fill={RUBY}><path d="M12 0C6 0 2 4 2 10c0 7 10 20 10 20s10-13 10-20C22 4 18 0 12 0z" /><circle cx="12" cy="10" r="4" fill="#fff" /></svg>
                ) : (
                  <svg width="28" height="34" viewBox="0 0 24 30" fill={ABR} stroke="#c17a2a" strokeWidth={1.2}><path d="M12 0C6 0 2 4 2 10c0 7 10 20 10 20s10-13 10-20C22 4 18 0 12 0z" /><circle cx="12" cy="10" r="3.6" fill="#fff" stroke="none" /></svg>
                )}
                {showLabel && (
                  <span style={{ position: 'absolute', top: 2, left: '50%', transform: 'translateX(-50%)', fontSize: '9.5px', fontWeight: 600, color: p.type === 'available' ? '#6b4420' : RUBY, whiteSpace: 'nowrap', pointerEvents: 'none', textShadow: '0 1px 2px rgba(252,251,248,.9)' }}>{p.name}</span>
                )}
              </button>
            )
          })}

          {sel && (
            <div style={{ position: 'absolute', top: 14, right: 14, width: 290, maxWidth: 'calc(100% - 28px)', background: '#fff', border: '1px solid rgba(35,34,32,.12)', borderRadius: 14, boxShadow: '0 20px 50px -18px rgba(35,34,32,.35)', overflow: 'hidden', animation: 'laUp .25s ease both' }}>
              {sel.type === 'shop' && (
                <div style={{ padding: 20 }}>
                  <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', gap: 10 }}>
                    <span style={{ display: 'inline-flex', alignItems: 'center', gap: 7, fontSize: '10px', letterSpacing: '.14em', textTransform: 'uppercase', color: RUBY, fontWeight: 600 }}><span style={{ width: 8, height: 8, borderRadius: '50%', background: RUBY }} />Boutique du réseau</span>
                    <button onClick={() => setSel(null)} style={{ background: 'none', border: 'none', cursor: 'pointer', color: MUT, fontSize: 18, lineHeight: 1, padding: 0 }}>×</button>
                  </div>
                  <h3 style={{ fontWeight: 400, fontSize: '21px', letterSpacing: '-.01em', margin: '10px 0 4px' }}>{sel.name}</h3>
                  <div style={{ fontSize: '12.5px', color: RUBY, fontWeight: 500, marginBottom: 8 }}>Ouverte en {sel.year}</div>
                  <p style={{ fontSize: '13px', lineHeight: 1.55, color: MUT, margin: 0 }}>{sel.note}</p>
                </div>
              )}
              {sel.type === 'available' && (
                <div style={{ position: 'relative' }}>
                  <div style={{ padding: 20 }}>
                    <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', gap: 10 }}>
                      <span style={{ display: 'inline-flex', alignItems: 'center', gap: 7, fontSize: '10px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#c17a2a', fontWeight: 600 }}><span style={{ width: 8, height: 8, borderRadius: '50%', background: ABR, border: '1px solid #c17a2a' }} />Emplacement disponible</span>
                      <button onClick={() => setSel(null)} style={{ background: 'none', border: 'none', cursor: 'pointer', color: MUT, fontSize: 18, lineHeight: 1, padding: 0 }}>×</button>
                    </div>
                    <h3 style={{ fontWeight: 400, fontSize: '20px', letterSpacing: '-.01em', margin: '10px 0 12px' }}>{sel.name}</h3>
                    <div style={{ display: 'flex', flexDirection: 'column', gap: 8, marginBottom: 16 }}>
                      {[['Surface', sel.surf], ['Disponibilité', sel.dispo], ['Loyer estimé', sel.loyer], ['Bail', sel.bail], ['Chalandise', sel.chal]].map(([k, v]) => (
                        <div key={k as string} style={{ display: 'flex', justifyContent: 'space-between', gap: 12, fontSize: '12.5px' }}>
                          <span style={{ color: MUT }}>{k}</span>
                          <span style={{ color: INK, fontWeight: 500, textAlign: 'right' }}>{v}</span>
                        </div>
                      ))}
                    </div>
                    <button className="la-cta" style={{ width: '100%', justifyContent: 'center', display: 'inline-flex', alignItems: 'center', gap: 8, background: RUBY, color: '#fff', border: 'none', borderRadius: 999, padding: 12, fontSize: '13px', fontWeight: 600, cursor: 'pointer', transition: 'filter .2s,gap .25s' }}>Je suis intéressé par cet emplacement</button>
                  </div>
                  {selLocked && (
                    <div style={{ position: 'absolute', inset: 0, background: 'rgba(252,251,248,.82)', backdropFilter: 'blur(5px)', display: 'flex', flexDirection: 'column', alignItems: 'center', justifyContent: 'center', textAlign: 'center', padding: 24, gap: 10 }}>
                      <span style={{ width: 42, height: 42, borderRadius: '50%', background: RUBY, display: 'flex', alignItems: 'center', justifyContent: 'center' }}><Lock size={18} stroke="#fff" width={1.8} /></span>
                      <span style={{ fontSize: '12.5px', color: INK, fontWeight: 500, lineHeight: 1.4, maxWidth: '24ch' }}>Détails et loyers dévoilés après validation de votre dossier</span>
                    </div>
                  )}
                </div>
              )}
            </div>
          )}
        </div>
      </div>

      {/* Opportunities carousel */}
      <div style={{ marginTop: 34 }}>
        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-end', gap: 16, marginBottom: 16 }}>
          <div>
            <p style={{ fontSize: '11px', letterSpacing: '.22em', textTransform: 'uppercase', color: MUT, fontWeight: 500, margin: '0 0 10px' }}>Opportunités d'ouverture</p>
            <h2 style={{ fontWeight: 400, fontSize: '22px', letterSpacing: '-.01em', margin: 0 }}>{opportunities.length} projets prêts à démarrer en Belgique</h2>
          </div>
          <div style={{ display: 'flex', gap: 8, flex: '0 0 auto' }}>
            <button onClick={() => scroll(-320)} aria-label="Précédent" style={navBtn}><Chevron dir="left" size={16} /></button>
            <button onClick={() => scroll(320)} aria-label="Suivant" style={navBtn}><Chevron dir="right" size={16} /></button>
          </div>
        </div>
        <div ref={track} className="no-scrollbar" style={{ display: 'flex', gap: 16, overflowX: 'auto', scrollSnapType: 'x mandatory', padding: '4px 2px 14px' }}>
          {opportunities.map((o) => (
            <div key={o.city + o.spot} style={{ flex: '0 0 288px', scrollSnapAlign: 'start', background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, overflow: 'hidden', display: 'flex', flexDirection: 'column', boxShadow: '0 1px 2px rgba(28,59,46,.04)' }}>
              <div style={{ position: 'relative', aspectRatio: '16/10', background: o.photo ? `center/cover no-repeat url("${o.photo}")` : '#F4EFE8', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
                {!o.photo && <span style={{ fontSize: '11px', color: FNT }}>Photo à venir</span>}
                <span style={{ position: 'absolute', top: 10, left: 10, fontSize: '10px', fontWeight: 600, letterSpacing: '.02em', padding: '5px 10px', borderRadius: 999, background: OPP_BADGE[o.kind].bg, color: OPP_BADGE[o.kind].c, boxShadow: '0 1px 5px rgba(0,0,0,.14)' }}>{o.status}</span>
              </div>
              <div style={{ padding: '16px 18px', display: 'flex', flexDirection: 'column', gap: 14, flex: 1 }}>
                <div>
                  <div style={{ fontSize: '17px', fontWeight: 400, letterSpacing: '-.01em' }}>{o.city}</div>
                  <div style={{ fontSize: '12px', color: MUT, marginTop: 2 }}>{o.spot}</div>
                </div>
                <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '13px 12px' }}>
                  <Metric label="CA prévu · an 2">{n2 ? <span style={{ fontSize: '14.5px', fontWeight: 600, color: RUBY }}>{o.ca}</span> : <LockedN2 />}</Metric>
                  <Metric label="Investissement">{n2 ? <span style={{ fontSize: '14.5px', fontWeight: 600, color: INK }}>{o.inv}</span> : <LockedN2 />}</Metric>
                  <Metric label="Surface"><span style={{ fontSize: '14.5px', fontWeight: 600, color: INK }}>{o.surf}</span></Metric>
                  <Metric label="Fin des travaux"><span style={{ fontSize: '14.5px', fontWeight: 600, color: INK }}>{o.fin}</span></Metric>
                </div>
                <button className="la-cta" style={{ marginTop: 'auto', justifyContent: 'center', display: 'inline-flex', alignItems: 'center', gap: 7, background: RUBY, color: '#fff', border: 'none', borderRadius: 999, padding: 10, fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', transition: 'filter .2s,gap .25s' }}>Je suis intéressé →</button>
              </div>
            </div>
          ))}
        </div>
      </div>
    </main>
  )
}

const navBtn: React.CSSProperties = { width: 38, height: 38, borderRadius: '50%', border: '1px solid rgba(35,34,32,.14)', background: '#fff', color: INK, cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center', transition: 'border-color .2s' }

function Metric({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div>
      <div style={{ fontSize: '10.5px', letterSpacing: '.06em', textTransform: 'uppercase', color: FNT, fontWeight: 500, marginBottom: 3 }}>{label}</div>
      {children}
    </div>
  )
}

function LockedN2() {
  return (
    <span style={{ display: 'inline-flex', alignItems: 'center', gap: 5, fontSize: '11px', color: MUT }}>
      <Lock size={11} stroke="#8A847C" width={1.9} />Niveau 2
    </span>
  )
}
