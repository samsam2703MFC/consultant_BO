import { useState } from 'react'
import { api } from '../lib/api'
import { RUBY, INK, MUT, FNT, HAIR } from '../lib/theme'
import type { Candidate, Opportunity } from '../lib/types'

/**
 * Emplacement du candidat — remplace l'ancienne carte du réseau.
 *
 *   · Emplacement choisi : sa carte, seule.
 *   · Pas encore choisi  : un carrousel des emplacements proposés ; un clic
 *     suffit pour choisir (confirmation avant l'envoi). Le choix remonte sur
 *     le compte ET sur la fiche CRM.
 */
export default function Emplacement({ candidate, opportunities, onChosen }: {
  candidate: Candidate
  opportunities: Opportunity[]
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

  return (
    <main className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '36px 28px 56px' }}>
      <p style={{ fontSize: 11, letterSpacing: '.16em', textTransform: 'uppercase', color: FNT, fontWeight: 600, margin: 0 }}>Votre boutique</p>
      <h2 style={{ fontWeight: 400, fontSize: 26, letterSpacing: '-.02em', margin: '5px 0 18px' }}>
        {hasChosen && !changing ? 'Votre emplacement' : 'Choisissez votre emplacement'}
      </h2>

      {hasChosen && !changing ? (
        <div style={{ background: '#fff', border: '1.5px solid ' + RUBY, borderRadius: 18, overflow: 'hidden', maxWidth: 520, boxShadow: '0 8px 28px rgba(141,29,44,.1)' }}>
          {chosenOpp?.photo && <img src={chosenOpp.photo} alt={zone} style={{ width: '100%', height: 190, objectFit: 'cover', display: 'block' }} />}
          <div style={{ padding: '20px 24px 22px' }}>
            <div style={{ fontSize: 11, letterSpacing: '.16em', textTransform: 'uppercase', color: RUBY, fontWeight: 600, marginBottom: 6 }}>Emplacement souhaité</div>
            <div style={{ fontSize: 21, fontWeight: 400, letterSpacing: '-.01em', color: INK }}>{zone}</div>
            {chosenOpp && (
              <div style={{ fontSize: 13, color: MUT, marginTop: 6, lineHeight: 1.55 }}>
                {[chosenOpp.surf, chosenOpp.status].filter(Boolean).join(' · ')}
              </div>
            )}
            <button onClick={() => setChanging(true)}
              style={{ marginTop: 16, background: 'transparent', border: '1px solid rgba(35,34,32,.16)', color: '#5C5950', borderRadius: 999, padding: '9px 18px', fontSize: 12.5, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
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
          <p style={{ fontSize: 13.5, color: MUT, margin: '0 0 16px', maxWidth: '58ch', lineHeight: 1.6 }}>
            Un clic suffit : votre choix est transmis à votre interlocuteur, vous pourrez en reparler ensemble.
          </p>
          {/* Carrousel : défilement horizontal des emplacements disponibles. */}
          <div style={{ display: 'flex', gap: 14, overflowX: 'auto', paddingBottom: 10, scrollSnapType: 'x mandatory' }}>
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
    </main>
  )
}
