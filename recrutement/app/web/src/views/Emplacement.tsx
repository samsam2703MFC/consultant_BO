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
  // Adresse réelle géocodable : ville + rue/emplacement, séparés par une virgule.
  const addrOf = (o: Opportunity) => [o.spot, [o.zip, o.city].filter(Boolean).join(' ')].filter(Boolean).join(', ')
  // Seuls les emplacements disponibles se choisissent.
  const choices = opportunities.filter((o) => o.kind === 'avail' && !o.retained)
  const zone = (candidate.zone || '').trim()
  const hasChosen = (zone !== '' && zone.toLowerCase() !== 'en attente') || opportunities.some((o) => o.retained)
  // L'emplacement attribué au candidat prime sur le libellé : c'est le serveur qui le dit.
  const retained = opportunities.find((o) => o.retained) ?? null
  const chosenOpp = retained ?? (hasChosen ? opportunities.find((o) => label(o) === zone || o.city === zone) ?? null : null)
  // Adresse survolée dans le carrousel : la carte suit le doigt du candidat.
  const [preview, setPreview] = useState<string | null>(null)
  const chosenAddr = chosenOpp ? addrOf(chosenOpp) : (hasChosen ? zone : null)
  // Ce que la carte affiche : l'emplacement choisi, sinon celui survolé, sinon
  // le premier disponible — toujours une vraie adresse, jamais un dessin.
  const mapQuery = (hasChosen && !changing)
    ? chosenAddr
    : (preview ?? (choices[0] ? addrOf(choices[0]) : chosenAddr))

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
      <div className="la-cols" style={{ display: 'grid', gridTemplateColumns: mapQuery ? '1fr 1fr' : '1fr', gap: 20, alignItems: 'start' }}>
      <div style={{ minWidth: 0 }}>
      {hasChosen && !changing ? (
        <div style={{ background: '#fff', border: '1.5px solid ' + RUBY, borderRadius: 18, overflow: 'hidden', boxShadow: '0 8px 28px rgba(141,29,44,.1)', display: 'flex', flexWrap: 'wrap' }}>
          {chosenOpp?.photo
            ? <img src={chosenOpp.photo} alt={zone} style={{ flex: '1 1 260px', minHeight: 200, maxHeight: 260, objectFit: 'cover', display: 'block' }} />
            : <div style={{ flex: '1 1 260px', minHeight: 200, background: '#F4EFE8', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke={FNT} strokeWidth={1.4} strokeLinecap="round" strokeLinejoin="round"><path d="M2 20h20" /><path d="M4 20V8l8-5 8 5v12" /><path d="M9 20v-6h6v6" /></svg>
              </div>}
          <div style={{ flex: '1 1 280px', padding: '22px 26px 24px', display: 'flex', flexDirection: 'column' }}>
            <div style={{ fontSize: 11, letterSpacing: '.16em', textTransform: 'uppercase', color: RUBY, fontWeight: 600, marginBottom: 6 }}>{retained ? 'Votre boutique' : 'Emplacement souhaité'}</div>
            <div style={{ fontSize: 22, fontWeight: 400, letterSpacing: '-.01em', color: INK }}>{retained ? label(retained) : zone}</div>
            {chosenOpp && (
              <div style={{ fontSize: 13, color: MUT, marginTop: 6, lineHeight: 1.55 }}>
                {[chosenOpp.surf, chosenOpp.status].filter(Boolean).join(' · ')}
              </div>
            )}
            <div style={{ fontSize: 12.5, color: '#1A6629', fontWeight: 600, marginTop: 10 }}>
              {retained ? '★ Cet emplacement vous est attribué — votre parcours continue ici, vers l’ouverture.' : '✓ Transmis à votre interlocuteur — vous en parlerez ensemble.'}
            </div>
            {/* Une boutique attribuée ne se « change » plus d'un clic : c'est un
                contrat, pas un souhait. */}
            {!retained && (
              <button onClick={() => setChanging(true)}
                style={{ marginTop: 'auto', alignSelf: 'flex-start', paddingTop: 14, background: 'transparent', border: 'none', color: MUT, fontSize: 12.5, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', textDecoration: 'underline', textUnderlineOffset: 3 }}>
                Changer d'emplacement
              </button>
            )}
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
                  onMouseEnter={(e) => { e.currentTarget.style.boxShadow = '0 10px 30px rgba(141,29,44,.16)'; e.currentTarget.style.transform = 'translateY(-2px)'; setPreview(addrOf(o)) }}
                  onFocus={() => setPreview(addrOf(o))}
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

      {mapQuery && <RealMap query={mapQuery} />}
      </div>
    </main>
  )
}

/** Vraie carte de l'emplacement, géocodée depuis l'adresse (ville + rue).
 *  Google Maps en intégration sans clé : le champ `q` géocode le texte, la
 *  carte se recentre à chaque changement d'adresse (survol du carrousel). */
function RealMap({ query }: { query: string }) {
  const enc = encodeURIComponent(query)
  const embed = `https://www.google.com/maps?q=${enc}&z=15&hl=fr&output=embed`
  const open = `https://www.google.com/maps/search/?api=1&query=${enc}`
  return (
    <div style={{ position: 'relative', background: '#F4EFE8', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, overflow: 'hidden', aspectRatio: '4/3', minHeight: 300 }}>
      {/* key = URL : forcer le rechargement de l'iframe quand l'adresse change. */}
      <iframe key={embed} title={`Carte — ${query}`} src={embed} loading="lazy" referrerPolicy="no-referrer-when-downgrade" allowFullScreen
        style={{ position: 'absolute', inset: 0, width: '100%', height: '100%', border: 'none', display: 'block' }} />
      <div style={{ position: 'absolute', left: 12, right: 12, bottom: 12, display: 'flex', alignItems: 'center', gap: 10, justifyContent: 'space-between', pointerEvents: 'none' }}>
        <span style={{ pointerEvents: 'auto', display: 'inline-flex', alignItems: 'center', gap: 6, maxWidth: '70%', background: 'rgba(255,255,255,.95)', border: '1px solid rgba(35,34,32,.12)', borderRadius: 999, padding: '6px 12px', fontSize: 12, fontWeight: 600, color: INK, boxShadow: '0 2px 10px rgba(28,59,46,.12)' }}>
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke={RUBY} strokeWidth={1.8} strokeLinecap="round" strokeLinejoin="round" style={{ flex: '0 0 auto' }}><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z" /><circle cx="12" cy="10" r="3" /></svg>
          <span style={{ overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{query}</span>
        </span>
        <a href={open} target="_blank" rel="noreferrer" style={{ pointerEvents: 'auto', flex: '0 0 auto', background: RUBY, color: '#fff', borderRadius: 999, padding: '6px 13px', fontSize: 11.5, fontWeight: 600, textDecoration: 'none', boxShadow: '0 2px 10px rgba(141,29,44,.2)' }}>Agrandir</a>
      </div>
    </div>
  )
}
