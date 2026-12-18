import { useEffect, useRef, useState } from 'react'
import { ROOTS } from '../lib/api/module'
import { messageRegie } from '../lib/social/api-cm-publication'
import type { Role } from '../lib/navigation'
import ShopSupportsView from './ShopSupportsView'
import { ouvrirPanneauCm, signalerAnimationPrete, useRegieDemandee } from './social/PanneauCm'

/**
 * Le marketing en magasin.
 *
 * - « Écrans des magasins » : la régie d'affichage (dépôt signage), affichée dans un
 *   cadre — ses films, les promotions de l'ERP à l'écran, le planning, le réseau
 *   d'écrans. Elle n'est pas recopiée : elle vit à /signage, avec sa propre connexion.
 *   La version franchisé ouvre l'espace magasin de la régie, au compte du magasin.
 * - « Bâches & affiches » (réseau) : les supports de chaque boutique, que l'assistant
 *   de campagne reprend.
 *
 * La régie parle à son cadre par deux messages (18/12/2026), écoutés seulement s'ils viennent d'elle (origine et
 * cadre vérifiés) : `regie:publier-story` ouvre le community manager avec le film et le magasin, `regie:animation-prete`
 * rend au community manager l'animation créée depuis « Créer une animation ».
 */
export default function InStoreView({ role }: { role: Role }) {
  const [tab, setTab] = useState<'screens' | 'supports'>('screens')
  const [demandee, oublier] = useRegieDemandee()
  // L'éditeur au format Story, demandé par le community manager : ouvert une fois dans le cadre.
  const [src, setSrc] = useState(() => demandee ?? (role === 'FRANCHISEE' ? `${ROOTS.signage}magasin` : ROOTS.signage))
  const cadre = useRef<HTMLIFrameElement>(null)

  useEffect(() => {
    if (!demandee) return
    setSrc(demandee)
    setTab('screens')
    oublier()
  }, [demandee, oublier])

  useEffect(() => {
    if (role !== 'BRAND_ADMIN') return
    const recevoir = (ev: MessageEvent) => {
      if (cadre.current && ev.source !== cadre.current.contentWindow) return
      const m = messageRegie(ev)
      if (!m) return
      if (m.type === 'regie:publier-story') ouvrirPanneauCm({ origine: 'regie', filmId: m.filmId ?? undefined, magasinNom: m.storeName ?? undefined })
      else signalerAnimationPrete(m.filmId, m.conv)
    }
    window.addEventListener('message', recevoir)
    return () => window.removeEventListener('message', recevoir)
  }, [role])

  if (role === 'FRANCHISEE') {
    return (
      <div className="social-frame">
        <iframe className="social-frame__page" title="Marketing en magasin — régie d’affichage" src={src} />
      </div>
    )
  }

  return (
    <>
      {/* Deux pages d'un même écran : des onglets de page (§7.7), pas des pastilles de choix. */}
      <nav className="page-tabs instore-tabs" aria-label="Marketing en magasin">
        <button type="button" className={`page-tabs__tab${tab === 'screens' ? ' is-on' : ''}`} aria-current={tab === 'screens' ? 'page' : undefined} onClick={() => setTab('screens')}>
          Écrans des magasins
        </button>
        <button type="button" className={`page-tabs__tab${tab === 'supports' ? ' is-on' : ''}`} aria-current={tab === 'supports' ? 'page' : undefined} onClick={() => setTab('supports')}>
          Bâches &amp; affiches
        </button>
      </nav>
      {tab === 'screens' ? (
        <div className="social-frame">
          <iframe ref={cadre} className="social-frame__page" title="Marketing en magasin — régie d’affichage" src={src} />
        </div>
      ) : (
        <div className="instore-page">
          <ShopSupportsView />
        </div>
      )}
    </>
  )
}
