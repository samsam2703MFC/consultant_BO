/**
 * Menu latéral du CRM (refonte « visuel 3 », client, oct. 2026 : menu à
 * gauche, liste au milieu, détail à droite). Il remplace la barre du haut
 * (logo, recherche, onglets, menu du compte) : tout y est, sans menu caché.
 * Sous 1000 px il redevient une barre en haut, ses entrées sur une ligne qui
 * défile (`.crm-nav*`, styles.css).
 */
const ACCENT = '#8D1D2C'

export type EntreeNav = {
  k: string
  label: string
  /** Contenu d'un <svg viewBox="0 0 24 24"> (traits). */
  icone: React.ReactNode
  actif: boolean
  onClick: () => void
  /** Pastille chiffrée (à traiter, messages non lus) ; 0 = rien. */
  badge?: number
  titre?: string
  /** Entrée dorée (« Nouveaux », client oct. 2026). */
  or?: boolean
}

const Icone = ({ children }: { children: React.ReactNode }) => (
  <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.7} strokeLinecap="round" strokeLinejoin="round" style={{ flex: '0 0 auto' }}>{children}</svg>
)

function Entree({ e }: { e: EntreeNav }) {
  return (
    <button type="button" onClick={e.onClick} title={e.titre} aria-current={e.actif ? 'page' : undefined}
      className={'crm-nav-it' + (e.or ? ' crm-nav-or' : '') + (e.actif ? ' crm-nav-on' : '')}>
      <Icone>{e.icone}</Icone>
      <span className="crm-nav-lbl">{e.label}</span>
      {!!e.badge && e.badge > 0 && <span className="crm-nav-badge">{e.badge > 99 ? '99+' : e.badge}</span>}
    </button>
  )
}

export function NavLaterale({ entrees, bas, recherche, utilisateur, onDeconnexion }: {
  entrees: EntreeNav[]
  /** Entrées de second rang, en bas : implantations, réglages, aide. */
  bas: EntreeNav[]
  /** La recherche globale (champ + résultats), rendue par le parent. */
  recherche: React.ReactNode
  utilisateur: { nom: string; email?: string; initiales: string }
  onDeconnexion: () => void
}) {
  return (
    <aside className="crm-nav" aria-label="Menu principal">
      <div className="crm-nav-tete">
        <div className="crm-nav-marque">
          <span style={{ fontSize: 13, fontWeight: 800, letterSpacing: '.2em', color: '#fff' }}>L'ATELIER</span>
          <span className="crm-nav-sous">CRM · Recrutement</span>
        </div>
        <div className="crm-nav-cherche">{recherche}</div>
      </div>
      <nav className="crm-nav-liste">
        {entrees.map((e) => <Entree key={e.k} e={e} />)}
        <span className="crm-nav-sep" aria-hidden />
        {bas.map((e) => <Entree key={e.k} e={e} />)}
      </nav>
      <div className="crm-nav-pied">
        <span style={{ width: 30, height: 30, borderRadius: '50%', background: ACCENT, color: '#fff', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 11, fontWeight: 700, flex: '0 0 auto' }}>{utilisateur.initiales}</span>
        <span style={{ flex: 1, minWidth: 0 }} className="crm-nav-qui">
          <span style={{ display: 'block', fontSize: 12.5, fontWeight: 600, color: '#fff', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{utilisateur.nom}</span>
          {utilisateur.email && <span style={{ display: 'block', fontSize: 11, color: '#9C958C', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{utilisateur.email}</span>}
        </span>
        <button type="button" onClick={onDeconnexion} title="Déconnexion" aria-label="Déconnexion"
          style={{ flex: '0 0 auto', border: 'none', background: 'transparent', color: '#9C958C', cursor: 'pointer', padding: 4, display: 'inline-flex' }}>
          <Icone><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" /><polyline points="16 17 21 12 16 7" /><line x1="21" y1="12" x2="9" y2="12" /></Icone>
        </button>
      </div>
    </aside>
  )
}
