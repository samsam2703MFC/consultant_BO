// Le sélecteur des portails du siège, dans le rail du Marketing (12/12/2026, Sam : « manque drop list », à la place de
// « Retour à l'ERP » ; maquette docs/maquettes/selecteur-portails/). COPIE de Portails.tsx du Recrutement
// (recrutement/app/crm/web/src/Portails.tsx) : même dessin et même clavier que portails.js du Cockpit et de la Formation.
// Liste : `portails` de GET /session (les portails permis au compte venu du cockpit, chacun par l'« aller » du cockpit) ;
// une adresse inconnue = le portail grisé, jamais un lien vide.
import { useEffect, useLayoutEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'

export type Portail = { cle: string; nom: string; role: string; url: string | null }

const SIGLES: Record<string, string> = { marketing: 'M', recrutement: 'R', formation: 'F', ouvertures: 'O', pilotage: 'P', agents: 'IA', commercial: 'C' }
const NOMS: Record<string, string> = { marketing: 'Marketing', recrutement: 'Recrutement', formation: 'Formation', ouvertures: 'Ouvertures', pilotage: 'Pilotage', agents: 'Agents IA', commercial: 'Commercial' }

function Sigle({ cle, actif }: { cle: string; actif?: boolean }) {
  return <span className={'portails__sigle' + (actif ? ' is-active' : '')} aria-hidden>{SIGLES[cle] || '·'}</span>
}

export function Portails({ courant, liste }: { courant: string; liste?: Portail[] | null }) {
  const [ouvert, setOuvert] = useState(false)
  const [pos, setPos] = useState<{ top: number; left: number; width: number } | null>(null)
  const btn = useRef<HTMLButtonElement>(null)
  const menu = useRef<HTMLDivElement>(null)
  // Ouvert au clavier (Entrée, Espace, ↓) : le focus va au portail courant ; à la souris, il reste sur le bouton.
  const clavier = useRef(false)

  const ouvrir = () => {
    const r = btn.current?.getBoundingClientRect()
    if (r) {
      const w = Math.max(r.width, 310)
      setPos({ top: Math.round(r.bottom + 6), left: Math.round(Math.max(8, Math.min(r.left, window.innerWidth - w - 8))), width: Math.round(w) })
    }
    setOuvert(true)
  }
  const fermer = (focus: boolean) => { setOuvert(false); if (focus) btn.current?.focus() }

  // Au clavier : le portail courant (sinon le premier) reçoit le focus à l'ouverture.
  useLayoutEffect(() => {
    if (!ouvert || !menu.current) return
    const actif = menu.current.querySelector<HTMLElement>('a.portails__item.is-active') || menu.current.querySelector<HTMLElement>('a.portails__item')
    if (document.activeElement === btn.current && actif && clavier.current) actif.focus()
  }, [ouvert])

  useEffect(() => {
    if (!ouvert) return
    const cle = (e: KeyboardEvent) => {
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); fermer(true); return }
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        const l = Array.from(menu.current?.querySelectorAll<HTMLElement>('a.portails__item') || [])
        if (!l.length) return
        e.preventDefault()
        let i = l.indexOf(document.activeElement as HTMLElement)
        i = e.key === 'ArrowDown' ? (i + 1) % l.length : (i <= 0 ? l.length - 1 : i - 1)
        l[i].focus()
      }
    }
    const dehors = (e: MouseEvent) => {
      const t = e.target as Node
      if (!menu.current?.contains(t) && !btn.current?.contains(t)) fermer(false)
    }
    const defile = (e: Event) => { if (!menu.current?.contains(e.target as Node)) fermer(false) }
    const taille = () => fermer(false)
    window.addEventListener('keydown', cle, true)
    document.addEventListener('mousedown', dehors)
    window.addEventListener('scroll', defile, true)
    window.addEventListener('resize', taille)
    return () => {
      window.removeEventListener('keydown', cle, true)
      document.removeEventListener('mousedown', dehors)
      window.removeEventListener('scroll', defile, true)
      window.removeEventListener('resize', taille)
    }
  }, [ouvert])

  if (liste && !liste.length) return null
  return (
    <div className={'portails' + (ouvert ? ' is-open' : '')}>
      <button ref={btn} type="button" className="portails__btn" aria-haspopup="true" aria-expanded={ouvert} title="Changer de portail"
        onClick={(e) => { clavier.current = e.detail === 0; if (ouvert) fermer(false); else ouvrir() }}
        onKeyDown={(e) => { if (!ouvert && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) { e.preventDefault(); clavier.current = true; ouvrir() } }}>
        <Sigle cle={courant} actif />
        <span className="portails__txt"><span className="portails__kicker">Portail</span><span className="portails__nom">{NOMS[courant] || courant}</span></span>
        <svg className="portails__chevron" viewBox="0 0 24 24" aria-hidden><path d="M6 9l6 6 6-6" /></svg>
      </button>
      {ouvert && createPortal(
        <div ref={menu} className="portails__menu" role="menu" aria-label="Portails"
          style={pos ? { position: 'fixed', top: pos.top, left: pos.left, width: pos.width } : undefined}>
          {!liste ? <div className="portails__vide">Lecture…</div> : liste.map((p) => {
            const actif = p.cle === courant
            const corps = (
              <>
                <Sigle cle={p.cle} actif={actif} />
                <span className="portails__txt"><span className="portails__item-nom">{p.nom}</span><span className="portails__role">{p.url ? p.role : 'Adresse inconnue'}</span></span>
                {actif && <svg className="portails__coche" viewBox="0 0 24 24" aria-hidden><path d="M20 6L9 17l-5-5" /></svg>}
              </>
            )
            if (!p.url) return <span key={p.cle} className="portails__item is-off" role="menuitem" aria-disabled="true">{corps}</span>
            return (
              <a key={p.cle} className={'portails__item' + (actif ? ' is-active' : '')} role="menuitem" href={actif ? undefined : p.url}
                aria-current={actif ? 'page' : undefined} tabIndex={0}
                onClick={actif ? (e) => { e.preventDefault(); fermer(true) } : undefined}>{corps}</a>
            )
          })}
        </div>, document.body)}
    </div>
  )
}
