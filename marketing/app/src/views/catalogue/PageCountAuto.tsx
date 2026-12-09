import type { ReactNode } from 'react'
import type { Catalogue, CatalogueUpdate } from '../../lib/api/module'

/**
 * Le nombre de pages d'un catalogue (02/12/2026, client : « le catalogue doit s'adapter au nombre de pages des catégories
 * cochées, par paire, car c'est comme ça que ça s'imprime ») : une INFORMATION — « 12 pages (calculé) » — et la case
 * « Fixer le nombre de pages », qui montre alors le choix à la main d'avant (`children`). Décocher la case rend le
 * nombre au calcul : le serveur recompte aussitôt.
 */
export function PageCountAuto({ cat, onChange, disabled = false, children }: {
  cat: Pick<Catalogue, 'pageCount' | 'pageCountFixed'>
  onChange: (patch: CatalogueUpdate) => void
  disabled?: boolean
  /** Le choix à la main, montré quand le nombre est fixé. */
  children?: ReactNode
}) {
  const fixed = cat.pageCountFixed === true
  return (
    <span className="catv-pageauto">
      {fixed ? children : (
        <span
          className="catv-pageauto__n"
          title="Les 4 pages de la marque + les pages des catégories cochées (selon leur mise en page) + les présentations de gamme, arrondi au nombre pair supérieur — 8 à 16 pages. Cocher ou décocher une catégorie le fait suivre."
        >
          {cat.pageCount} pages <small>(calculé)</small>
        </span>
      )}
      <label className="catv-pageauto__fix" title="Garder ce nombre de pages quoi qu’on coche (l’ancienne règle) ; décoché, il se calcule.">
        <input
          type="checkbox"
          checked={fixed}
          disabled={disabled}
          onChange={(event) => onChange(event.target.checked ? { pageCountFixed: true, pageCount: cat.pageCount } : { pageCountFixed: false })}
        />
        Fixer le nombre de pages
      </label>
    </span>
  )
}
