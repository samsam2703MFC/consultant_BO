/**
 * Menu latéral du CRM (refonte « visuel 3 », client, oct. 2026 : menu à
 * gauche, liste au milieu, détail à droite). Il remplace la barre du haut
 * (logo, recherche, onglets, menu du compte) : tout y est, sans menu caché.
 * Sous 1000 px il redevient une barre en haut, ses entrées sur une ligne qui
 * défile (`.crm-nav*`, styles.css). Sur TÉLÉPHONE (≤ 760 px, client, oct.
 * 2026 : « retravailler toutes les vues mobiles ») : en haut le logo et la
 * recherche seulement, les écrans dans une barre d'onglets EN BAS, comme une
 * application (`.crm-tabbar`) — les plus utilisés (`onglets`), le reste et le
 * compte dans « Plus » (`.crm-plus`).
 *
 * Deux MENUS (client, oct. 2026 : « le CRM devient un portail de recrutement
 * et développement — dans le rail deux menus ») : RECRUTEMENT (les écrans
 * d'avant, inchangés) et DÉVELOPPEMENT (Étude de faisabilité, Agences). Chaque
 * groupe se replie par son titre (choix retenu sur le poste) ; replié, il
 * garde la somme de ses pastilles, et le groupe de l'écran affiché reste
 * ouvert. Au téléphone, la feuille « Plus » range ses écrans sous les mêmes
 * titres.
 *
 * Rail A (client, 6 nov. 2026 : « réorganiser le rail, les actions les plus
 * utilisées en icônes rondes » — trois maquettes, A retenue — et « tout le CRM
 * au design system du Marketing ») : rail BLANC de 280 px ; en tête, sous le
 * logo et la recherche, les écrans les plus ouverts en RONDS (`favoris`, avec
 * leur pastille) et trois actions rapides (`actions`) ; puis les menus, DÉPLIÉS
 * d'office comme avant le rail A (client, 6 nov. 2026 : « revenir au rail
 * précédent, fonctionnement ») : un titre replie son menu, choix du poste
 * `atelierby.crm.navReplies2` — clé neuve : tout repart déplié —, celui de l'écran affiché reste ouvert.
 */
import { useEffect, useState } from 'react'
import { Portails, type Portail } from './Portails'

const ACCENT = '#8D1D2C'

export type GroupeNav = { k: string; titre: string; entrees: EntreeNav[] }

const CLE_REPLIES = 'atelierby.crm.navReplies2'
const lireReplies = (): string[] => { try { const v = JSON.parse(localStorage.getItem(CLE_REPLIES) || '[]'); return Array.isArray(v) ? v : [] } catch { return [] } }

/** Une action rapide du rail (sous les ronds) : ＋ Candidat, Note, Commande. */
export type ActionNav = { k: string; label: string; icone: React.ReactNode; onClick: () => void; titre?: string }
/** Libellé court sous un rond (la place est comptée). */
const COURT: Record<string, string> = { lieux: 'Lieux', rendezvous: 'Agenda', messagerie: 'Messages', questionnaires: 'Questionnaires' }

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
  /** Entrée verte (« Questionnaires » remplis à lire, client nov. 2026). */
  vert?: boolean
}

const Icone = ({ children }: { children: React.ReactNode }) => (
  <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.7} strokeLinecap="round" strokeLinejoin="round" style={{ flex: '0 0 auto' }}>{children}</svg>
)

function Entree({ e }: { e: EntreeNav }) {
  return (
    <button type="button" onClick={e.onClick} title={e.titre} aria-current={e.actif ? 'page' : undefined}
      className={'crm-nav-it' + (e.or ? ' crm-nav-or' : '') + (e.vert ? ' crm-nav-vert' : '') + (e.actif ? ' crm-nav-on' : '')}>
      <Icone>{e.icone}</Icone>
      <span className="crm-nav-lbl">{e.label}</span>
      {!!e.badge && e.badge > 0 && <span className="crm-nav-compte">{e.badge > 99 ? '99+' : e.badge}</span>}
    </button>
  )
}

/** Un écran favori : le rond (pastille comprise) et son nom dessous. */
function Rond({ e }: { e: EntreeNav }) {
  return (
    <button type="button" onClick={e.onClick} title={e.titre || e.label} aria-current={e.actif ? 'page' : undefined}
      className={'crm-nav-fav' + (e.actif ? ' crm-nav-fav-on' : '') + (e.or ? ' crm-nav-fav-or' : '') + (e.vert ? ' crm-nav-fav-vert' : '')}>
      <span className="crm-nav-rond">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.7} strokeLinecap="round" strokeLinejoin="round" aria-hidden>{e.icone}</svg>
        {!!e.badge && e.badge > 0 && <span className="crm-nav-rbadge">{e.badge > 99 ? '99+' : e.badge}</span>}
      </span>
      <span className="crm-nav-flbl">{COURT[e.k] || e.label}</span>
    </button>
  )
}

export function NavLaterale({ groupes, bas, recherche, utilisateur, onDeconnexion, onglets = ['parcours', 'nouveaux', 'leads', 'messagerie'],
  favoris = ['parcours', 'nouveaux', 'messagerie', 'leads', 'rendezvous', 'questionnaires'], actions = [], rafraichir, portails }: {
  /** Les menus du rail : Recrutement, Développement. */
  groupes: GroupeNav[]
  /** Entrées de second rang, en bas : implantations, réglages, aide. */
  bas: EntreeNav[]
  /** La recherche globale (champ + résultats), rendue par le parent. */
  recherche: React.ReactNode
  utilisateur: { nom: string; email?: string; initiales: string }
  onDeconnexion: () => void
  /** Téléphone : les entrées de la barre du bas (clés), le reste va dans « Plus ». */
  onglets?: string[]
  /** Rail A : les écrans montrés en ronds sous la recherche (clés). */
  favoris?: string[]
  /** Rail A : les actions rapides sous les ronds. */
  /** « ↻ Rafraîchir » sous le logo : tout ce qui se relit (boîte e-mail, leads Meta, état, écran affiché). */
  rafraichir?: { onClick: () => void; occupe: boolean }
  actions?: ActionNav[]
  /** Les portails du siège (12/12/2026) : la liste déroulante sous le logo ; null = pas encore lus. */
  portails?: Portail[] | null
}) {
  const [plus, setPlus] = useState(false)
  const [replies, setReplies] = useState<string[]>(lireReplies)
  const basculer = (k: string) => setReplies((l) => {
    const n = l.includes(k) ? l.filter((x) => x !== k) : [...l, k]
    try { localStorage.setItem(CLE_REPLIES, JSON.stringify(n)) } catch { /* poste sans stockage */ }
    return n
  })
  const entrees = groupes.flatMap((g) => g.entrees)
  const tous = [...entrees, ...bas]
  const ronds = favoris.map((k) => tous.find((e) => e.k === k)).filter((e): e is EntreeNav => !!e)
  const enBas = onglets.map((k) => tous.find((e) => e.k === k)).filter((e): e is EntreeNav => !!e)
  const autres = tous.filter((e) => !onglets.includes(e.k))
  const plusActif = autres.some((e) => e.actif)
  const plusBadge = autres.reduce((n, e) => n + (e.badge || 0), 0)
  useEffect(() => {
    if (!plus) return
    const f = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); setPlus(false) } }
    window.addEventListener('keydown', f, true)
    return () => window.removeEventListener('keydown', f, true)
  }, [plus])
  return (
    <>
    <aside className="crm-nav" aria-label="Menu principal">
      <div className="crm-nav-tete">
        <div className="crm-nav-marque">
          <img src="img/logo.png" alt="L'Atelier By" className="crm-nav-logo" />
          <span className="crm-nav-sous">Recrutement & Développement</span>
          {rafraichir && (
            <button type="button" className="crm-nav-rafraichir" aria-label="Rafraîchir" onClick={rafraichir.onClick} disabled={rafraichir.occupe}
              title="Relève la boîte e-mail (candidats et agences), relit les leads Facebook / Instagram des 3 derniers jours, les candidats, les rappels et l'écran affiché">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.8} strokeLinecap="round" strokeLinejoin="round" aria-hidden className={rafraichir.occupe ? 'crm-tourne' : undefined}><path d="M21 12a9 9 0 1 1-2.6-6.4M21 4v5h-5" /></svg>
              <span className="crm-nav-rafraichir-txt">{rafraichir.occupe ? 'Rafraîchissement…' : 'Rafraîchir'}</span>
            </button>
          )}
        </div>
        <div className="crm-nav-portails"><Portails courant="recrutement" liste={portails} /></div>
        <div className="crm-nav-cherche">{recherche}</div>
      </div>
      {ronds.length > 0 && <div className="crm-nav-favs">{ronds.map((e) => <Rond key={e.k} e={e} />)}</div>}
      {actions.length > 0 && (
        <div className="crm-nav-actions">
          {actions.map((a) => (
            <button key={a.k} type="button" onClick={a.onClick} title={a.titre || a.label} className="crm-nav-act">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.7} strokeLinecap="round" strokeLinejoin="round" aria-hidden>{a.icone}</svg>
              {a.label}
            </button>
          ))}
        </div>
      )}
      <nav className="crm-nav-liste">
        {groupes.map((g) => {
          const actif = g.entrees.some((e) => e.actif)
          const ouvert = actif || !replies.includes(g.k)
          const somme = g.entrees.reduce((n, e) => n + (e.badge || 0), 0)
          return (
            <div key={g.k} className="crm-nav-groupe">
              <button type="button" className="crm-nav-gtitre" onClick={() => basculer(g.k)} aria-expanded={ouvert}
                title={actif ? 'L’écran affiché est dans ce menu' : ouvert ? 'Replier' : 'Déplier'}>
                <span>{g.titre}</span>
                {!ouvert && somme > 0 && <span className="crm-nav-compte">{somme > 99 ? '99+' : somme}</span>}
                <span className="crm-nav-gfl" aria-hidden>{ouvert ? '⌄' : '›'}</span>
              </button>
              {ouvert && g.entrees.map((e) => <Entree key={e.k} e={e} />)}
            </div>
          )
        })}
        <span className="crm-nav-sep" aria-hidden />
        {bas.map((e) => <Entree key={e.k} e={e} />)}
      </nav>
      <div className="crm-nav-pied">
        <span style={{ width: 30, height: 30, borderRadius: '50%', background: ACCENT, color: '#fff', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 11, fontWeight: 400, flex: '0 0 auto' }}>{utilisateur.initiales}</span>
        <span style={{ flex: 1, minWidth: 0 }} className="crm-nav-qui">
          <span style={{ display: 'block', fontSize: 12.5, fontWeight: 400, color: '#1C1A17', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{utilisateur.nom}</span>
          {utilisateur.email && <span style={{ display: 'block', fontSize: 11, color: '#7A736A', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{utilisateur.email}</span>}
        </span>
        <button type="button" onClick={onDeconnexion} title="Déconnexion" aria-label="Déconnexion"
          style={{ flex: '0 0 auto', border: 'none', background: 'transparent', color: '#7A736A', cursor: 'pointer', padding: 4, display: 'inline-flex' }}>
          <Icone><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" /><polyline points="16 17 21 12 16 7" /><line x1="21" y1="12" x2="9" y2="12" /></Icone>
        </button>
      </div>
    </aside>
    {/* Téléphone : la barre d'onglets du bas (masquée au-delà de 760 px). */}
    <nav className="crm-tabbar" aria-label="Écrans">
      {enBas.map((e) => (
        <button key={e.k} type="button" onClick={() => { setPlus(false); e.onClick() }} aria-current={e.actif && !plus ? 'page' : undefined}
          className={'crm-ong' + (e.or ? ' crm-ong-or' : '') + (e.vert ? ' crm-ong-vert' : '') + (e.actif && !plus ? ' crm-ong-on' : '')}>
          <span className="crm-ong-ic"><Icone>{e.icone}</Icone>{!!e.badge && e.badge > 0 && <span className="crm-ong-badge">{e.badge > 99 ? '99+' : e.badge}</span>}</span>
          <span className="crm-ong-lbl">{e.label}</span>
        </button>
      ))}
      <button type="button" onClick={() => setPlus((v) => !v)} aria-expanded={plus}
        className={'crm-ong' + (plusActif || plus ? ' crm-ong-on' : '')}>
        <span className="crm-ong-ic"><Icone><circle cx="5" cy="12" r="1.6" /><circle cx="12" cy="12" r="1.6" /><circle cx="19" cy="12" r="1.6" /></Icone>{plusBadge > 0 && <span className="crm-ong-badge">{plusBadge > 99 ? '99+' : plusBadge}</span>}</span>
        <span className="crm-ong-lbl">{plusActif && !plus ? autres.find((e) => e.actif)?.label : 'Plus'}</span>
      </button>
    </nav>
    {plus && (
      <div className="crm-plus" onClick={() => setPlus(false)}>
        <div className="crm-plus-feuille" onClick={(ev) => ev.stopPropagation()} role="dialog" aria-label="Tous les écrans">
          {[...groupes.map((g) => ({ k: g.k, titre: g.titre, l: g.entrees })), { k: 'bas', titre: 'Outils', l: bas }].map((g) => {
            const l = g.l.filter((e) => !onglets.includes(e.k))
            if (!l.length) return null
            return (
              <div key={g.k}>
                <div className="crm-plus-titre">{g.titre}</div>
                <div className="crm-plus-grille">
                  {l.map((e) => (
                    <button key={e.k} type="button" onClick={() => { setPlus(false); e.onClick() }} className={'crm-plus-it' + (e.actif ? ' crm-plus-on' : '')}>
                      <span className="crm-ong-ic"><Icone>{e.icone}</Icone>{!!e.badge && e.badge > 0 && <span className="crm-ong-badge">{e.badge > 99 ? '99+' : e.badge}</span>}</span>
                      <span>{e.label}</span>
                    </button>
                  ))}
                </div>
              </div>
            )
          })}
          <div className="crm-plus-pied">
            <span style={{ width: 32, height: 32, borderRadius: '50%', background: ACCENT, color: '#fff', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 11, fontWeight: 400, flex: '0 0 auto' }}>{utilisateur.initiales}</span>
            <span style={{ flex: 1, minWidth: 0 }}>
              <span style={{ display: 'block', fontSize: 13, fontWeight: 400, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{utilisateur.nom}</span>
              {utilisateur.email && <span style={{ display: 'block', fontSize: 11.5, color: '#7A736A', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{utilisateur.email}</span>}
            </span>
            <button type="button" onClick={() => { setPlus(false); onDeconnexion() }} className="crm-plus-sortir">Déconnexion</button>
          </div>
        </div>
      </div>
    )}
    </>
  )
}
