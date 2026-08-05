import { useState } from 'react'
import { api } from '../lib/api'
import { RUBY, ABR, INK, MUT, FNT, HAIR } from '../lib/theme'
import type { Candidate, Opportunity, MapLocation } from '../lib/types'

/**
 * Emplacement du candidat — remplace l'ancienne carte du réseau.
 *
 *   · Emplacement choisi : sa carte, seule.
 *   · Pas encore choisi  : un carrousel des emplacements proposés ; un clic
 *     suffit pour choisir (confirmation avant l'envoi). Le choix remonte sur
 *     le compte ET sur la fiche CRM.
 */
export default function Emplacement({ candidate, opportunities, locations, onChosen }: {
  candidate: Candidate
  opportunities: Opportunity[]
  /** Épingles de la carte du réseau (réglées dans le CRM). */
  locations: MapLocation[]
  onChosen: () => void
}) {
  const [busy, setBusy] = useState<string | null>(null)
  const [err, setErr] = useState('')
  const [changing, setChanging] = useState(false)

  const label = (o: Opportunity) => `${o.city}${o.spot ? ' — ' + o.spot : ''}`
  // Seuls les emplacements disponibles se choisissent.
  const choices = opportunities.filter((o) => o.kind === 'avail')
  const zone = (candidate.zone || '').trim()
  const hasChosen = zone !== '' && zone.toLowerCase() !== 'en attente'
  const chosenOpp = hasChosen ? opportunities.find((o) => label(o) === zone || o.city === zone) ?? null : null

  const pick = async (o: Opportunity) => {
    if (busy) return
    if (!confirm(`Choisir « ${label(o)} » comme emplacement souhaité ?`)) return
    setBusy(label(o)); setErr('')
    try {
      await api.chooseLocation(label(o))
      setChanging(false)
      onChosen()
    } catch {
      setErr("Choix impossible pour le moment — réessayez dans un instant.")
    } finally {
      setBusy(null)
    }
  }

  // Flèches du carrousel : défilement d'une carte, au clic.
  const scrollBy = (dir: number) => {
    const el = document.getElementById('empl-carousel')
    if (el) el.scrollBy({ left: dir * 268, behavior: 'smooth' })
  }

  return (
    <main className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '36px 28px 56px' }}>
      <p style={{ fontSize: 11, letterSpacing: '.22em', textTransform: 'uppercase', color: MUT, fontWeight: 500, margin: '0 0 12px' }}>Votre boutique</p>
      <h2 style={{ fontWeight: 400, fontSize: 30, letterSpacing: '-.02em', margin: '0 0 8px' }}>
        {hasChosen && !changing ? 'Votre emplacement' : 'Choisissez votre emplacement'}
      </h2>

      {/* Deux colonnes : le contenu (carte choisie ou carrousel) et la carte du
          réseau à côté — repères visuels immédiats. */}
      <div className="la-cols" style={{ display: 'grid', gridTemplateColumns: locations.length ? '1fr 1fr' : '1fr', gap: 20, alignItems: 'start' }}>
      <div style={{ minWidth: 0 }}>
      {hasChosen && !changing ? (
        <div style={{ background: '#fff', border: '1.5px solid ' + RUBY, borderRadius: 18, overflow: 'hidden', boxShadow: '0 8px 28px rgba(141,29,44,.1)', display: 'flex', flexWrap: 'wrap' }}>
          {chosenOpp?.photo
            ? <img src={chosenOpp.photo} alt={zone} style={{ flex: '1 1 260px', minHeight: 200, maxHeight: 260, objectFit: 'cover', display: 'block' }} />
            : <div style={{ flex: '1 1 260px', minHeight: 200, background: '#F4EFE8', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke={FNT} strokeWidth={1.4} strokeLinecap="round" strokeLinejoin="round"><path d="M2 20h20" /><path d="M4 20V8l8-5 8 5v12" /><path d="M9 20v-6h6v6" /></svg>
              </div>}
          <div style={{ flex: '1 1 280px', padding: '22px 26px 24px', display: 'flex', flexDirection: 'column' }}>
            <div style={{ fontSize: 11, letterSpacing: '.16em', textTransform: 'uppercase', color: RUBY, fontWeight: 600, marginBottom: 6 }}>Emplacement souhaité</div>
            <div style={{ fontSize: 22, fontWeight: 400, letterSpacing: '-.01em', color: INK }}>{zone}</div>
            {chosenOpp && (
              <div style={{ fontSize: 13, color: MUT, marginTop: 6, lineHeight: 1.55 }}>
                {[chosenOpp.surf, chosenOpp.status].filter(Boolean).join(' · ')}
              </div>
            )}
            <div style={{ fontSize: 12.5, color: '#1A6629', fontWeight: 600, marginTop: 10 }}>
              ✓ Transmis à votre interlocuteur — vous en parlerez ensemble.
            </div>
            <button onClick={() => setChanging(true)}
              style={{ marginTop: 'auto', alignSelf: 'flex-start', paddingTop: 14, background: 'transparent', border: 'none', color: MUT, fontSize: 12.5, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', textDecoration: 'underline', textUnderlineOffset: 3 }}>
              Changer d'emplacement
            </button>
          </div>
        </div>
      ) : choices.length === 0 ? (
        <div style={{ background: '#fff', border: '1px solid ' + HAIR, borderRadius: 16, padding: '22px 24px', fontSize: 14, color: MUT, lineHeight: 1.6, maxWidth: 560 }}>
          Aucun emplacement n'est proposé pour le moment. Notre équipe vous présentera les opportunités disponibles lors de votre prochain échange.
        </div>
      ) : (
        <>
          <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 14, margin: '0 0 16px' }}>
            <p style={{ fontSize: 13.5, color: MUT, margin: 0, maxWidth: '58ch', lineHeight: 1.6 }}>
              Un clic suffit : votre choix est transmis à votre interlocuteur, vous pourrez en reparler ensemble.
            </p>
            {choices.length > 3 && (
              <div style={{ display: 'flex', gap: 8, flex: '0 0 auto' }}>
                {[-1, 1].map((d) => (
                  <button key={d} onClick={() => scrollBy(d)} aria-label={d < 0 ? 'Précédent' : 'Suivant'}
                    style={{ width: 36, height: 36, borderRadius: '50%', border: '1px solid rgba(35,34,32,.14)', background: '#fff', color: '#5C5950', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">{d < 0 ? <path d="m15 18-6-6 6-6" /> : <path d="m9 18 6-6-6-6" />}</svg>
                  </button>
                ))}
              </div>
            )}
          </div>
          {/* Carrousel : défilement horizontal des emplacements disponibles. */}
          <div id="empl-carousel" style={{ display: 'flex', gap: 14, overflowX: 'auto', paddingBottom: 10, scrollSnapType: 'x mandatory' }}>
            {choices.map((o) => {
              const l = label(o)
              const loading = busy === l
              return (
                <div key={l} role="button" tabIndex={0}
                  onClick={() => pick(o)}
                  onKeyDown={(e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); void pick(o) } }}
                  style={{
                    flex: '0 0 250px', scrollSnapAlign: 'start', background: '#fff', borderRadius: 16, overflow: 'hidden',
                    border: '1px solid rgba(35,34,32,.12)', cursor: loading ? 'default' : 'pointer',
                    transition: 'transform .2s, box-shadow .25s', opacity: loading ? 0.6 : 1,
                  }}
                  onMouseEnter={(e) => { e.currentTarget.style.boxShadow = '0 10px 30px rgba(141,29,44,.16)'; e.currentTarget.style.transform = 'translateY(-2px)' }}
                  onMouseLeave={(e) => { e.currentTarget.style.boxShadow = 'none'; e.currentTarget.style.transform = 'none' }}>
                  {o.photo
                    ? <img src={o.photo} alt={l} style={{ width: '100%', height: 130, objectFit: 'cover', display: 'block' }} />
                    : <div style={{ width: '100%', height: 130, background: '#F4EFE8', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
                        <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke={FNT} strokeWidth={1.4} strokeLinecap="round" strokeLinejoin="round"><path d="M2 20h20" /><path d="M4 20V8l8-5 8 5v12" /><path d="M9 20v-6h6v6" /></svg>
                      </div>}
                  <div style={{ padding: '13px 15px 15px' }}>
                    <div style={{ fontSize: 14.5, fontWeight: 600, color: INK }}>{o.city}</div>
                    {o.spot && <div style={{ fontSize: 12, color: MUT, marginTop: 2 }}>{o.spot}</div>}
                    {(o.surf || o.status) && (
                      <div style={{ fontSize: 11.5, color: FNT, marginTop: 5 }}>{[o.surf, o.status].filter(Boolean).join(' · ')}</div>
                    )}
                    <div style={{ marginTop: 10, fontSize: 12, fontWeight: 600, color: RUBY }}>
                      {loading ? 'Enregistrement…' : 'Choisir cet emplacement →'}
                    </div>
                  </div>
                </div>
              )
            })}
          </div>
          {changing && (
            <button onClick={() => setChanging(false)}
              style={{ marginTop: 8, background: 'none', border: 'none', color: MUT, fontSize: 12.5, cursor: 'pointer', textDecoration: 'underline', textUnderlineOffset: 3, fontFamily: 'inherit', padding: 0 }}>
              Garder « {zone} »
            </button>
          )}
        </>
      )}
      {err && <p style={{ fontSize: 13, color: RUBY, fontWeight: 500, marginTop: 12 }}>{err}</p>}
      </div>

      {locations.length > 0 && <MiniMap locations={locations} chosenZone={hasChosen ? zone : ''} />}
      </div>
    </main>
  )
}

/** Carte du réseau : boutiques ouvertes (rubis) et zones disponibles (abricot).
 *  L'emplacement choisi par le candidat est mis en évidence. */
function MiniMap({ locations, chosenZone }: { locations: MapLocation[]; chosenZone: string }) {
  const cz = chosenZone.toLowerCase()
  return (
    <div style={{ position: 'relative', background: '#F4EFE8', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, overflow: 'hidden', aspectRatio: '4/3', minHeight: 300 }}>
      <svg viewBox="0 0 100 100" preserveAspectRatio="none" style={{ position: 'absolute', inset: 0, width: '100%', height: '100%' }}>
        <path d="M18 30 Q26 20 38 22 Q46 16 56 22 Q66 20 70 30 Q80 34 76 46 Q82 58 72 66 Q70 80 56 82 Q46 90 38 82 Q26 82 24 70 Q14 62 20 50 Q12 40 18 30 Z" fill="#FBF3EC" stroke="rgba(141,29,44,.16)" strokeWidth={0.5} />
      </svg>
      {locations.map((p) => {
        const mine = cz !== '' && cz.includes(p.name.toLowerCase())
        return (
          <div key={p.name} title={p.name} style={{ position: 'absolute', left: p.x + '%', top: p.y + '%', transform: 'translate(-50%,-100%)', zIndex: mine ? 3 : 2 }}>
            {p.type === 'shop' ? (
              <svg width="22" height="27" viewBox="0 0 24 30" fill={RUBY}><path d="M12 0C6 0 2 4 2 10c0 7 10 20 10 20s10-13 10-20C22 4 18 0 12 0z" /><circle cx="12" cy="10" r="4" fill="#fff" /></svg>
            ) : (
              <svg width="24" height="29" viewBox="0 0 24 30" fill={mine ? RUBY : ABR} stroke={mine ? RUBY : '#c17a2a'} strokeWidth={1.2}><path d="M12 0C6 0 2 4 2 10c0 7 10 20 10 20s10-13 10-20C22 4 18 0 12 0z" /><circle cx="12" cy="10" r="3.6" fill="#fff" stroke="none" /></svg>
            )}
            {(p.type !== 'shop' || mine) && (
              <span style={{ position: 'absolute', top: 1, left: '50%', transform: 'translateX(-50%)', fontSize: '9.5px', fontWeight: 600, color: mine ? RUBY : '#6b4420', whiteSpace: 'nowrap', pointerEvents: 'none', textShadow: '0 1px 2px rgba(252,251,248,.9)' }}>{p.name}</span>
            )}
          </div>
        )
      })}
      <div style={{ position: 'absolute', left: 12, bottom: 10, display: 'flex', gap: 14, fontSize: 10.5, color: MUT }}>
        <span style={{ display: 'inline-flex', alignItems: 'center', gap: 5 }}><span style={{ width: 8, height: 8, borderRadius: '50%', background: RUBY }} />Boutiques</span>
        <span style={{ display: 'inline-flex', alignItems: 'center', gap: 5 }}><span style={{ width: 8, height: 8, borderRadius: '50%', background: ABR, border: '1px solid #c17a2a' }} />Disponibles</span>
      </div>
    </div>
  )
}
