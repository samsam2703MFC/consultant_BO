/**
 * Les styles du Studio du réseau (« Posts Facebook », `StudioVisuel` : les pleins cadres et les 16 montages) pour
 * Trooper, dans l'espace boutique (04/12/2026, Sam : « quid de ces gabarits et de tous les autres ? »). La planche du
 * Studio est montée hors de l'écran avec les textes, les produits et les photos de Trooper, exportée par le même
 * moteur que le Studio (html-to-image, mêmes dimensions, même rendu), puis démontée. Un rendu à la fois.
 */
import { createRoot } from 'react-dom/client'
import StudioVisuel from '../../views/social/StudioVisuel'
import type { ControleStudio, StudioApi } from '../../views/social/StudioVisuel'
import type { DonneesVisuel, TextesVisuel } from './trooper'

/** Les styles du Studio que le visuel des posts du réseau (`VisuelPost`) ne dessine pas : Trooper les rend ici. */
export const STYLES_STUDIO: [string, string][] = [
  ['pleinbandeau', 'Plein · bandeau'],
  ['pleinencart', 'Plein · encart'],
  ['pleinhaut', 'Plein · titre haut'],
  ['pleinfilet', 'Plein · filet'],
]
/** Les 16 montages du Studio, chacun avec le nombre de photos qu'il montre (les photos se répètent s'il en manque). */
export const MONTAGES_STUDIO: [string, string, number][] = [
  ['trio', 'Trio', 3],
  ['bandes', 'Bandes', 3],
  ['epinglees', 'Épinglées', 3],
  ['diagonale', 'Diagonale', 3],
  ['nuit', 'Nuit', 3],
  ['grille', 'Grille 2×2', 4],
  ['frise', 'Frise', 4],
  ['pastilles', 'Pastilles', 4],
  ['encadre', 'Encadré', 4],
  ['collage', 'Collage', 5],
  ['puzzle', 'Puzzle', 5],
  ['vedette', 'Vedette', 5],
  ['etagere', 'Étagère', 6],
  ['damier', 'Damier', 8],
  ['galerie', 'Galerie 3×3', 9],
  ['mosaique', 'Mosaïque', 12],
]

/**
 * La planche du Studio avec ce que Trooper sait : la mention, le nom, la phrase, le prix du premier produit (sans
 * unité : TF Buddy ne la donne pas), le chiffre mis en avant s'il n'est pas un prix, les photos (la boutique en
 * entier, les produits du webshop détourés par le Studio).
 */
export function controleStudio(style: string, d: DonneesVisuel, format: string): ControleStudio {
  const L = d.langues[0]
  const t: Partial<TextesVisuel> = d.textes[L] ?? {}
  const p0 = d.produits.find((x) => !!x.prix) ?? null
  const grand = String(t.grand ?? '').trim()
  const promo = grand && !grand.includes('€') && grand !== p0?.prix ? grand : ''
  const photos = [
    ...(d.photoBoutique ? [{ src: d.photoBoutique, cut: false, name: 'boutique' }] : []),
    ...d.produits.filter((x) => x.photo && d.photos[x.photo]).map((x) => ({ src: d.photos[String(x.photo)], cut: true, name: L === 'nl' ? x.nomNl : x.nom })),
  ].filter((x, i, l) => l.findIndex((y) => y.src === x.src) === i)
  const titre = String(t.titre ?? '').trim()
  const phrase = String(t.phrase ?? '').trim()
  const surtitre = String(t.surtitre ?? '').trim()
  return {
    style,
    format,
    textes: [],
    fondu: 60,
    logo: 'auto',
    cutMode: 'auto',
    fond: null,
    illus: null,
    showLogo: true,
    showEyebrow: !!surtitre,
    showTitle: !!titre,
    showPhrase: !!phrase,
    showPrice: !!p0?.prix,
    showPromo: !!promo,
    showSite: true,
    eyebrow: surtitre,
    title: titre,
    phrase,
    price: p0?.prix ?? '',
    unit: '',
    promo,
    promoSub: String(t.encadre ?? '').trim(),
    site: 'www.latelierby.be',
    phraseFont: 'script',
    phraseColor: 'auto',
    photos,
    noEdit: [],
    txtSel: null,
    texteSel: null,
  }
}

let file: Promise<unknown> = Promise.resolve()

/** La planche du Studio exportée en data: JPEG, aux dimensions de Meta pour son format. */
export function rendreStudio(control: ControleStudio): Promise<string> {
  const tour = file.then(() => unRendu(control))
  file = tour.catch(() => null)
  return tour
}

async function unRendu(control: ControleStudio): Promise<string> {
  const hote = document.createElement('div')
  hote.setAttribute('aria-hidden', 'true')
  Object.assign(hote.style, { position: 'fixed', left: '-40000px', top: '0', width: '540px', pointerEvents: 'none' })
  document.body.appendChild(hote)
  const racine = createRoot(hote)
  try {
    const api = await new Promise<StudioApi>((ok, ko) => {
      const t = setTimeout(() => ko(new Error('Le Studio ne répond pas : rechargez la page.')), 15000)
      racine.render(
        <StudioVisuel
          control={control}
          onApi={(a) => {
            clearTimeout(t)
            ok(a)
          }}
        />,
      )
    })
    await new Promise((r) => setTimeout(r, 30))
    await Promise.all(
      [...hote.querySelectorAll('img')].map((im) =>
        im.complete
          ? null
          : new Promise((r) => {
              im.addEventListener('load', r, { once: true })
              im.addEventListener('error', r, { once: true })
            }),
      ),
    )
    return await api.toImage({ jpeg: true, quality: 0.9 })
  } finally {
    racine.unmount()
    hote.remove()
  }
}
