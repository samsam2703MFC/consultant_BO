/**
 * La description sous les photos (v1.30, maquettes D1-D4) : coupée AU MOT, avec « … », pour tenir dans ses lignes —
 * jamais un mot tronqué. La case a sa hauteur (`max-height` = lignes × interligne, feuille `catalogue-pages.css`) ; ici,
 * on retire des mots tant que le texte déborde. Le texte complet reste dans `data-full` : on peut refaire la coupe
 * (polices chargées, fenêtre d'impression). Le dashboard franchisé fait la même chose (`panel/public/dashboard/catalogue.js`).
 */

const ELLIPSIS = '…'

/** Coupe une description (`.cat-desc[data-full]`) pour qu'elle tienne dans sa case ; rien à faire si elle tient. */
export function fitDescription(el: HTMLElement): void {
  const full = el.dataset.full ?? el.textContent ?? ''
  if (el.dataset.full === undefined) el.dataset.full = full
  el.textContent = full
  // 0 ligne au plus = tout le texte ; une case hors de la page (rendu détaché) ne se mesure pas.
  if (!el.isConnected || el.dataset.lines === '0' || el.clientHeight === 0) return
  const overflows = () => el.scrollHeight > el.clientHeight + 1
  if (!overflows()) return
  const words = full.split(/\s+/).filter(Boolean)
  let lo = 0
  let hi = words.length - 1
  // Le plus grand nombre de mots qui tient avec « … ».
  while (lo < hi) {
    const mid = Math.ceil((lo + hi) / 2)
    el.textContent = cut(words, mid)
    if (overflows()) hi = mid - 1
    else lo = mid
  }
  el.textContent = cut(words, lo)
}

const cut = (words: string[], n: number): string => (n <= 0 ? ELLIPSIS : words.slice(0, n).join(' ').replace(/[\s,;:.–—-]+$/u, '') + ELLIPSIS)

/** Toutes les descriptions d'une page, d'une fenêtre d'impression ou d'un aperçu. */
export function fitDescriptions(root: ParentNode): void {
  root.querySelectorAll<HTMLElement>('.cat-desc[data-full]').forEach(fitDescription)
}
