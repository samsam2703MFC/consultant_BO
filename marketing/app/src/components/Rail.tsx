// Le rail commun des portails, en React (17/12/2026, Sam : « il faut que la structure et le rail soient les mêmes : logo,
// nom du module, liste… », puis « ajoute les compteurs »). Spec : docs/superpowers/specs/2026-12-17-rail-unifie-portails-design.md ;
// dessin et contenu : docs/maquettes/rail-unifie/apres.html. L'équivalent de shared/public/assets/js/rail.js : MÊME
// markup, MÊMES classes, MÊME jeu d'icônes (ICO, mêmes noms et mêmes tracés), et la copie identique de rail.css à côté
// (src/styles/rail.css, vérifiée par shared/bin/tests_portails.php).
//
// COPIE IDENTIQUE dans le Marketing (marketing/app/src/components/Rail.tsx) et le CRM : rien ici n'est propre à une
// application. Le sélecteur des portails (Portails.tsx, existant) et la navigation arrivent par les props.
//
//   - <Rail def actif onNavigate onQuitter?> : le rail entier, suivi du voile du tiroir. def = { portail, logo?,
//     portails? (le sélecteur, un élément React), recherche? (un élément React), action? {label, id?, href?},
//     groupes: [{titre, items: [{id, label, ico, href?, n?, ext?, ecrans?}]}], compte? {nom, role, onClick?}, version?,
//     quitter? {href?} }. Une entrée est active si son id, ou l'un de ses écrans, vaut `actif`. Une entrée sans adresse
//     est un bouton ; son choix appelle onNavigate(id). « Se déconnecter » appelle onQuitter (ou suit quitter.href).
//   - <BoutonMenu /> : le bouton « Menu » du tiroir, à poser en tête de l'en-tête de la page (caché au-dessus de 1023 px).
//   - entreesDeclarees(def) : les entrées à déclarer au registre du cockpit (sans les liens vers d'autres applications),
//     pour l'écran « Usage des portails » ; l'envoi (une fois par jour) et le comptage des écrans restent à l'application,
//     qui relaie par sa propre API.
//   - Le tiroir (sous 1024 px) : l'état est la classe `rail-ouvert` de <html>, comme rail.js. Le bouton Menu l'ouvre ou
//     le ferme ; Échap, le voile, un choix d'entrée ou une fenêtre élargie au-delà de 1023 px le ferment. Ouvert, le focus
//     va à l'entrée active ; fermé, il revient au bouton Menu. En mode incorporé (html.is-embedded), rail.css cache le
//     rail, le bouton et le voile.
import { useEffect, useSyncExternalStore } from 'react'
import type { MouseEvent, ReactNode } from 'react'

export type RailItem = {
  id: string
  label: string
  /** Le nom de l'icône dans ICO ; un nom inconnu garde la place de l'icône, sans tracé. */
  ico: string
  href?: string
  /** Le compteur : un chiffre de 11 px, jamais une pastille ; rien à 0. */
  n?: number
  /** Un lien vers une autre application (flèche ↗, nouvel onglet). */
  ext?: boolean
  /** Les écrans (onglets) que l'entrée porte : l'un d'eux actif l'allume. */
  ecrans?: string[]
}

export type RailGroupe = { titre: string; items: RailItem[] }

export type RailDef = {
  portail: string
  logo?: string
  /** Le sélecteur des portails (Portails.tsx de l'application). */
  portails?: ReactNode
  recherche?: ReactNode
  action?: { label: string; id?: string; href?: string }
  groupes: RailGroupe[]
  compte?: { nom: string; role: string; onClick?: () => void }
  version?: string
  quitter?: { href?: string }
}

const NOMS: Record<string, string> = { marketing: 'Marketing', recrutement: 'Recrutement', formation: 'Formation', ouvertures: 'Ouvertures', pilotage: 'Pilotage', agents: 'Agents IA', commercial: 'Commercial' }

/* Les icônes linéaires du rail (DESIGN_SYSTEM §7.12 et §8.4) : le jeu ICO de rail.js, mêmes noms, mêmes tracés. */
export const ICO: Record<string, string> = {
  // Les tracés du cockpit (shared/public/assets/js/templates.js, ICO).
  board: 'M3 3h7v7H3zM14 3h7v7h-7zM14 14h7v7h-7zM3 14h7v7H3z',
  cal: 'M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z',
  calEd: 'M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zM8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01',
  camp: 'M3 11l14-7v16L3 13zM7 14v5',
  offres: 'M19 5L5 19M7 7a1.5 1.5 0 1 0 .01 0M17 17a1.5 1.5 0 1 0 .01 0',
  bundles: 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8M12 13v8',
  ecran: 'M3 4h18v12H3zM8 20h8M12 16v4',
  agences: 'M4 7h16v13H4zM9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M3 12h18',
  analyse: 'M4 20V10M10 20V4M16 20v-7M22 20H2',
  crm: 'M17 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M22 21v-2a4 4 0 0 0-3-3.9',
  fonds: 'M3 7h18v12H3zM3 7l3-4h12l3 4M16 13h.5',
  creer: 'M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z',
  controle: 'M9 11l3 3L22 4M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11',
  liens: 'M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7',
  perf: 'M3 17l6-6 4 4 8-8M15 7h6v6',
  form: 'M4 4h16v16H4zM8 8h8M8 12h8M8 16h5',
  bilan: 'M3 3v18h18M7 15l4-4 3 3 5-6',
  avis: 'M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z',
  messages: 'M4 4h16v12H5.17L4 17.17V4zM22 2H2v22l4-4h16V2z',
  recherche: 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM21 21l-5.2-5.2',
  cadenas: 'M7 11V7a5 5 0 0 1 10 0v4M5 11h14v10H5zM12 15v2',
  adresse: 'M12 22s7-6.2 7-12a7 7 0 1 0-14 0c0 5.8 7 12 7 12zM12 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
  droits: 'M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21v-1a6 6 0 0 1 12 0v1M19 8v6M22 11h-6',
  journal: 'M12 8v4l3 3M3 12a9 9 0 1 0 9-9 9 9 0 0 0-9 9',
  modeles: 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h5',
  retour: 'M19 12H5M12 19l-7-7 7-7',
  reglages: 'M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0M14 4v4M8 10v4M16 16v4',
  balance: 'M12 3v18M7 21h10M4 7h16M4 7l-2.5 6a2.5 2.5 0 0 0 5 0zM20 7l-2.5 6a2.5 2.5 0 0 0 5 0z',
  // Ceux de la maquette du rail unifié (docs/maquettes/rail-unifie/apres.html).
  home: 'M3 11l9-8 9 8M5 9v12h14V9M10 21v-6h4v6',
  cap: 'M2 9l10-5 10 5-10 5zM6 11v5c3 2 9 2 12 0v-5M22 9v6',
  groupe: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8',
  poubelle: 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13',
  euro: 'M18 6.5A7 7 0 1 0 18 17.5M4 10h10M4 14h10',
  coche: 'M4 4h16v16H4zM8 12l3 3 5-6',
  tablette: 'M6 2h12a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1zM11 18h2',
  etincelle: 'M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5L18 18M6 18l2.5-2.5M15.5 8.5L18 6',
  livre: 'M4 4h6a3 3 0 0 1 3 3v13a2 2 0 0 0-2-2H4zM20 4h-6a3 3 0 0 0-3 3v13a2 2 0 0 1 2-2h7z',
  rapport: 'M4 20V4h16v16zM8 16v-4M12 16V8M16 16v-6',
  aube: 'M3 18h18M7 18a5 5 0 0 1 10 0M12 3v4M4.2 10.2l1.4 1.4M18.4 11.6l1.4-1.4',
  soleil: 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4',
  lune: 'M21 13A9 9 0 1 1 11 3a7 7 0 0 0 10 10z',
  etoile: 'M12 3l2.6 5.6 6.1.6-4.6 4.1 1.3 6-5.4-3.1-5.4 3.1 1.3-6L3.3 9.2l6.1-.6z',
  video: 'M3 5h18v14H3zM10 9l5 3-5 3z',
  photo: 'M3 5h18v14H3zM3 16l5-5 4 4 3-3 6 6M15 9h.01',
  dossier: 'M3 6h6l2 2h10v11H3z',
  horloge: 'M12 7v5l3 2M3 12a9 9 0 1 0 18 0 9 9 0 0 0-18 0',
  question: 'M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 1-1 1.7v.5M12 17h.01M3 12a9 9 0 1 0 18 0 9 9 0 0 0-18 0',
  boucle: 'M17 2l4 4-4 4M3 11V9a3 3 0 0 1 3-3h15M7 22l-4-4 4-4M21 13v2a3 3 0 0 1-3 3H3',
  carte: 'M9 4l-6 2v14l6-2 6 2 6-2V4l-6 2zM9 4v14M15 6v14',
  mail: 'M3 5h18v14H3zM3 6l9 7 9-7',
  boite: 'M21 8l-9-5-9 5v8l9 5 9-5zM3 8l9 5 9-5M12 13v8',
  humeur: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM8.5 14.5c1.9 2 5.1 2 7 0M9 9.5h.01M15 9.5h.01',
  direct: 'M12 10a2 2 0 1 0 0 4 2 2 0 0 0 0-4zM7.8 7.8a6 6 0 0 0 0 8.4M16.2 7.8a6 6 0 0 1 0 8.4M5 5a10 10 0 0 0 0 14M19 5a10 10 0 0 1 0 14',
  grille: 'M3 3h18v18H3zM3 9h18M3 15h18M9 3v18M15 3v18',
  filtre: 'M3 4h18l-7 8v6l-4 2v-8z',
  globe: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18',
  signe: 'M14 3H6v18h12V7zM14 3v4h4M8 17c2-2 3 1 5-1',
  ext: 'M14 4h6v6M20 4l-9 9M18 14v6H4V6h6',
  quitter: 'M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10',
  plus: 'M12 5v14M5 12h14',
  menu: 'M4 6h16M4 12h16M4 18h16'
}
// Les mêmes notions sous un second nom (la maquette dit « maison », les réglages « engrenage »).
ICO.maison = ICO.home
ICO.engrenage = ICO.reglages

/** L'icône `nom` ; une notion inconnue garde la place de l'icône (alignement des libellés), sans tracé. */
export function Ico({ nom }: { nom: string }) {
  const d = Object.prototype.hasOwnProperty.call(ICO, nom) ? ICO[nom] : ''
  return <svg className="ico" viewBox="0 0 24 24" aria-hidden="true">{d ? <path d={d} /> : null}</svg>
}

function estActive(it: RailItem, actif: string): boolean {
  if (!actif) return false
  return it.id === actif || (Array.isArray(it.ecrans) && it.ecrans.includes(actif))
}

/* --- Le tiroir (sous 1024 px) : la classe `rail-ouvert` de <html> fait l'état, partagé avec le bouton Menu ------- */

const abonnes = new Set<() => void>()
function estOuvert(): boolean {
  return typeof document !== 'undefined' && document.documentElement.classList.contains('rail-ouvert')
}
function abonner(f: () => void): () => void {
  abonnes.add(f)
  return () => { abonnes.delete(f) }
}

/** Ouvre ou ferme le tiroir. Ouvert : le focus va à l'entrée active ; fermé (rendreFocus), il revient au bouton Menu. */
export function basculerTiroir(on: boolean, rendreFocus: boolean): void {
  if (typeof document === 'undefined' || estOuvert() === on) return
  document.documentElement.classList.toggle('rail-ouvert', on)
  abonnes.forEach((f) => f())
  if (on) {
    const cible = document.querySelector<HTMLElement>('.rail .sidebar__item.is-active') || document.querySelector<HTMLElement>('.rail .sidebar__item')
    cible?.focus({ preventScroll: true })
  } else if (rendreFocus) {
    document.querySelector<HTMLElement>('[data-rail="menu"]')?.focus()
  }
}

/** Le bouton « Menu » du tiroir, en tête de l'en-tête de la page ; caché au-dessus de 1023 px (rail.css). */
export function BoutonMenu() {
  const ouvert = useSyncExternalStore(abonner, estOuvert, () => false)
  return (
    <button type="button" className="rail-menu" data-rail="menu" aria-label="Menu" aria-expanded={ouvert}
      onClick={(e) => { e.preventDefault(); basculerTiroir(!estOuvert(), true) }}>
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d={ICO.menu} /></svg>
    </button>
  )
}

/** Un clic simple (sans touche ni bouton du milieu) : l'application navigue elle-même ; sinon le navigateur suit le lien. */
function clicSimple(e: MouseEvent): boolean {
  return e.button === 0 && !e.metaKey && !e.ctrlKey && !e.shiftKey && !e.altKey
}

/** Le rail du portail `def.portail`, l'entrée `actif` allumée, puis le voile du tiroir. */
export function Rail({ def, actif, onNavigate, onQuitter }: { def: RailDef; actif: string; onNavigate: (id: string) => void; onQuitter?: () => void }) {
  const nom = NOMS[def.portail] || def.portail || ''

  // Échap et une fenêtre élargie au-delà de 1023 px ferment le tiroir ; le rail retiré (déconnexion) aussi.
  useEffect(() => {
    const cle = (e: KeyboardEvent) => {
      if (e.key === 'Escape' && estOuvert()) { e.preventDefault(); basculerTiroir(false, true) }
    }
    const taille = () => { if (estOuvert() && window.innerWidth > 1023) basculerTiroir(false, false) }
    document.addEventListener('keydown', cle)
    window.addEventListener('resize', taille)
    return () => {
      document.removeEventListener('keydown', cle)
      window.removeEventListener('resize', taille)
      basculerTiroir(false, false)
    }
  }, [])

  /**
   * Le choix d'une entrée (ou de l'action) : le tiroir se ferme, l'application navigue. Un lien ouvert autrement que par
   * un clic simple (Ctrl, milieu) suit son adresse.
   */
  const choisir = (id: string) => (e: MouseEvent) => {
    if (estOuvert()) basculerTiroir(false, true)
    if (e.currentTarget instanceof HTMLAnchorElement && !clicSimple(e)) return
    e.preventDefault()
    onNavigate(id)
  }

  const entree = (it: RailItem) => {
    const on = estActive(it, actif)
    const cls = 'sidebar__item' + (on ? ' is-active' : '')
    const corps = (
      <>
        <Ico nom={it.ico} />
        <span className="sidebar__item-label">{it.label}</span>
        {Number(it.n) > 0 ? <span className="sidebar__count">{it.n}</span> : null}
        {it.ext ? <svg className="rail__ext" viewBox="0 0 24 24" aria-hidden="true"><path d={ICO.ext} /></svg> : null}
      </>
    )
    if (it.href) {
      return it.ext
        ? <a key={it.id} className={cls} aria-current={on ? 'page' : undefined} href={it.href} target="_blank" rel="noopener"
            onClick={() => { if (estOuvert()) basculerTiroir(false, true) }}>{corps}</a>
        : <a key={it.id} className={cls} aria-current={on ? 'page' : undefined} href={it.href} onClick={choisir(it.id)}>{corps}</a>
    }
    return <button key={it.id} type="button" className={cls} aria-current={on ? 'page' : undefined} onClick={choisir(it.id)}>{corps}</button>
  }

  const a = def.action
  const actionCorps = a ? <><Ico nom="plus" />{a.label}</> : null
  const actionCls = 'sidebar__action rail__action' + (a?.id && a.id === actif ? ' is-active' : '')
  const c = def.compte
  const q = def.quitter || (onQuitter ? {} : null)
  const quitterSvg = <svg viewBox="0 0 24 24" aria-hidden="true"><path d={ICO.quitter} /></svg>
  const compteTxt = <><span className="rail__compte__nom">{c?.nom ?? ''}</span><span className="rail__compte__role">{c?.role ?? ''}</span></>

  return (
    <>
      <nav className="sidebar rail" data-rail={def.portail} aria-label={'Navigation ' + nom}>
        <div className="rail__haut">
          <div className="sidebar__head"><img className="sidebar__logo" src={def.logo || 'img/logo.png'} alt="L’Atelier By" /></div>
          {def.portails ?? null}
          {def.recherche ?? null}
          {a && a.label ? (
            a.href
              ? <a className={actionCls} href={a.href} onClick={a.id ? choisir(a.id) : undefined}>{actionCorps}</a>
              : <button type="button" className={actionCls} onClick={a.id ? choisir(a.id) : undefined}>{actionCorps}</button>
          ) : null}
        </div>
        <div className="sidebar__groups rail__groupes">
          {def.groupes.map((g) => (
            <div key={g.titre} className="sidebar__group">
              <div className="sidebar__group-label">{g.titre}</div>
              {g.items.map(entree)}
            </div>
          ))}
        </div>
        <div className="rail__bas">
          {c || q ? (
            <div className="rail__compte">
              {c?.onClick
                ? <button type="button" className="rail__compte__txt" onClick={c.onClick}>{compteTxt}</button>
                : <div className="rail__compte__txt">{compteTxt}</div>}
              {q ? (
                q.href
                  ? <a className="rail__quitter" href={q.href} data-rail="quitter" title="Se déconnecter" aria-label="Se déconnecter">{quitterSvg}</a>
                  : <button type="button" className="rail__quitter" data-rail="quitter" title="Se déconnecter" aria-label="Se déconnecter" onClick={onQuitter}>{quitterSvg}</button>
              ) : null}
            </div>
          ) : null}
          <span className="rail__version">{nom + (def.version ? ' · v' + def.version : '')}</span>
        </div>
      </nav>
      <div className="rail-voile" data-rail="voile" onClick={() => basculerTiroir(false, true)} />
    </>
  )
}

/**
 * Les entrées à déclarer au registre du cockpit (POST /ecrans/rail), comme Rail.declarer de rail.js : sans les liens vers
 * d'autres applications ; une entrée à onglets porte la liste de ses écrans.
 */
export function entreesDeclarees(def: RailDef): Array<{ id: string; label: string; groupe: string; ecrans?: string[] }> {
  const out: Array<{ id: string; label: string; groupe: string; ecrans?: string[] }> = []
  def.groupes.forEach((g) => {
    g.items.forEach((it) => {
      if (!it || it.ext || !it.id) return
      const e: { id: string; label: string; groupe: string; ecrans?: string[] } = { id: String(it.id), label: String(it.label ?? ''), groupe: String(g.titre ?? '') }
      if (Array.isArray(it.ecrans) && it.ecrans.length) e.ecrans = it.ecrans.map(String)
      out.push(e)
    })
  })
  return out
}
