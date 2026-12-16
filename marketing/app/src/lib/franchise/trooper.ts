/**
 * Trooper, le community manager du réseau, dans « Créer un post » de l'espace franchisé (04/12/2026, Sam : « Trooper par
 * défaut ; tous les visuels des gabarits acceptés ; affiche A4 en output possible ; les posts peuvent être différents »).
 * Le serveur (api/social/src/trooper.php) propose et écrit ; ici, on dessine.
 *
 * Les visuels :
 *  - les deux modèles de l'agent de Troop (consultant_BO/trooper/visuel/modeles : `annonce-4x5`, `produit-4x5`, et
 *    `annonce-a4` pour l'affiche), redessinés sur un canevas aux mêmes places, tailles et couleurs, avec ses polices ;
 *    la façade du magasin des modèles est remplacée par les produits choisis (ou la photo de la boutique) ;
 *  - le visuel des posts du réseau (`VisuelPost`, ses styles) ;
 *  - les 7 gabarits du carrousel bilan du design system (§14, `Montages.bilan`, « Halle op repeat » : couverture,
 *    photo et titre, duo et produit, question et chiffre, classement, grand chiffre, merci), en image seule ou en
 *    carrousel (plusieurs diapositives dans un post, 04/12/2026, Sam : « quid de ces gabarits et de tous les autres ? ») ;
 *  - les collages du réseau (`Montages.collage` : duo, trio, quatuor) ;
 *  - les styles et les 16 montages du Studio du réseau que `VisuelPost` ne dessine pas (`StudioVisuel`, rendu hors de
 *    l'écran par `./studio.tsx`). Un collage ou un montage demande la moitié de ses photos (deux au moins).
 *    Restent au Studio du siège : le panorama (une photo très large, découpée) et la frise de la grille Instagram.
 * Une photo du webshop est détourée comme Troop la détoure (`tr_visuel_detourer` : la médiane des quatre coins est le
 * fond ; écart ≤ 10 transparent, ≥ 42 opaque, linéaire entre les deux).
 *
 * Les sorties : le post (4:5, ou le format choisi pour le visuel du réseau), la story (9:16) et l'affiche A4 (PDF, une
 * page 210 × 297 mm écrite ici, l'image en JPEG).
 */
import { dessiner } from '../../views/franchise/VisuelPost'
import { control, STYLES } from './visuel'
import type { ReglagesVisuel } from './visuel'
import * as Montages from '../../views/social/montage'
import { MONTAGES_STUDIO, STYLES_STUDIO, controleStudio, rendreStudio } from './studio'
import type { DiapoBilan, GabaritBilan } from '../../views/social/montage'

// ---------------------------------------------------------------------------
// Ce que le serveur rend
// ---------------------------------------------------------------------------

export interface ProduitTr {
  id: string
  apiId: number | null
  nom: string
  nomNl: string
  prix: string
  photo: string | null
  img: string
  gamme: string
}
export interface LigneChiffre {
  nom: string
  nomNl: string
  valeur: number
  parJour: number
  produit: string | null
  photo: string | null
}
export interface ChiffreTr {
  mois: string
  moisNl: string
  jours: number
  tickets: number | null
  lignes: LigneChiffre[]
}
export interface OffreTr {
  genre: 'promotion'
  id: number
  nom: string
  libelle: string
  court: string
  du: string | null
  au: string | null
  mention: string
  mentionNl: string
}
export interface LienLu {
  url: string
  reseau: 'instagram' | 'facebook'
  genre: string
  auteur: string
  texte: string
  image: string | null
  titre: string
  lu: 'oembed' | 'og' | 'rien'
}
export interface AnalyseLien {
  sujet: string
  ton: string
  miseEnPage: string
  idee: string
}
export interface Proposition {
  id: string
  type: string
  titre: string
  pourquoi: string
  source: string
  du: string | null
  au: string | null
  description?: string
  produits: ProduitTr[]
  offre?: OffreTr
  chiffre?: ChiffreTr
  lien?: LienLu
  analyse?: AnalyseLien | null
  note?: string
  phrase?: string
  gabarits: string[]
  postType: string
}
export interface SourceLue {
  nom: string
  detail: string
  lu: boolean
}
export interface Propositions {
  le: string
  propositions: Proposition[]
  sources: SourceLue[]
  ia: boolean
}
export interface TextesVisuel {
  surtitre: string
  titre: string
  quand: string
  grand: string
  phrase: string
  encadre: string
  fin: string
}
export interface TextesTr {
  proposition: Proposition
  textes: Record<string, string[]>
  serie: Record<string, string[]> | null
  visuel: Record<string, TextesVisuel>
  /** Une série : les textes du visuel de chaque date, et ses produits (celui qu'elle met en avant d'abord). */
  serieVisuel?: Record<string, TextesVisuel[]> | null
  serieProduits?: string[][] | null
  ia: boolean
  motif: string | null
}
export interface LienPartage {
  lien: LienLu
  analyse: AnalyseLien | null
  erreur: string | null
  proposition: Proposition
}
/** Un budget pub proposé par Trooper (`GET /franchise/trooper/pub`) : 1 est « Sans pub ». */
export interface OptionPub {
  n: number
  nom: string
  /** Le montant montré à la boutique, en euros. */
  montant: number
  jours: number
  rayon: number
  /** Les personnes touchées, selon l'estimation de Meta pour la boutique (null : sans pub, ou pas d'estimation). */
  portee: number | null
  /** Le montant par jour, en euros payés à Meta (12/12/2026 ; absent d'un serveur plus ancien). */
  parJour?: number
}
/** La grille de la pub (12/12/2026) : un montant par jour × une durée, au budget pub du mois de la boutique, à part du budget IA. */
export interface GrillePub {
  montants: number[]
  durees: number[]
  /** La durée au plus pour ce post (la fin de la promotion) : une durée plus longue n'est pas proposée. */
  joursMax: number
  jourMax: number
  rayon: number
  conseil: { parJour: number; jours: number }
  mois: { mois: string; plafond: number; engage: number; reste: number; posts: number }
}
export interface BudgetsPub {
  options: OptionPub[]
  conseil: number
  /** Fermé : la raison (un espace ouvert sans l'ERP, Meta non configuré…), et seul « Sans pub » reste. */
  ouvert: boolean
  raison: string | null
  budget: { mois: string; montant: number; depense: number; pct: number; epuise: boolean }
  /** null : un Troop d'avant le 12/12/2026, les options sont des cartes. */
  grille?: GrillePub | null
}

// ---------------------------------------------------------------------------
// Les gabarits : tous acceptés
// ---------------------------------------------------------------------------

export type Famille = 'agent' | 'reseau' | 'bilan' | 'collage' | 'studio'
export interface Gabarit {
  id: string
  nom: string
  famille: Famille
  /**
   * Ce que le gabarit demande : un produit (le modèle produit), les chiffres de la caisse (le classement), un nombre
   * (la caisse, un prix ou une promotion), une photo (de la boutique, ou celle d'un produit).
   */
  besoin?: 'produit' | 'chiffre' | 'nombre' | 'photo'
  /** Les photos différentes qu'il faut au moins (un collage, un montage : elles se répètent au-delà). */
  photos?: number
}
/** Un collage ou un montage montre n photos : il en faut la moitié (deux au moins), elles se répètent au-delà. */
const assez = (n: number) => Math.max(2, Math.ceil(n / 2))
/** Les 7 gabarits du carrousel bilan (DESIGN_SYSTEM.md §14), dans l'ordre du carrousel de Halle. */
export const GABARITS_BILAN: [GabaritBilan, string, Gabarit['besoin']][] = [
  ['couverture', 'Couverture', 'photo'],
  ['photo-titre', 'Photo et titre', 'photo'],
  ['duo-produit', 'Duo et produit', 'photo'],
  ['question-chiffre', 'Question et chiffre', 'nombre'],
  ['classement', 'Classement', 'chiffre'],
  ['grand-chiffre', 'Grand chiffre', 'nombre'],
  ['merci', 'Merci', 'photo'],
]
export const GABARITS: Gabarit[] = [
  { id: 'annonce-4x5', nom: 'L’annonce', famille: 'agent' },
  { id: 'produit-4x5', nom: 'Le produit', famille: 'agent', besoin: 'produit' },
  ...STYLES.map(([k, nom]): Gabarit => ({ id: `reseau:${k}`, nom, famille: 'reseau' })),
  ...GABARITS_BILAN.map(([k, nom, besoin]): Gabarit => ({ id: `bilan:${k}`, nom, famille: 'bilan', besoin })),
  ...Montages.TEMPLATES.map(([k, nom, n]): Gabarit => ({ id: `collage:${k}`, nom, famille: 'collage', besoin: 'photo', photos: assez(n) })),
  ...STYLES_STUDIO.map(([k, nom]): Gabarit => ({ id: `studio:${k}`, nom, famille: 'studio', besoin: 'photo' })),
  ...MONTAGES_STUDIO.map(([k, nom, n]): Gabarit => ({ id: `studio:${k}`, nom, famille: 'studio', besoin: 'photo', photos: assez(n) })),
]
export const FAMILLES: Record<Famille, string> = {
  agent: 'Les modèles de Trooper',
  reseau: 'Le visuel des posts du réseau',
  bilan: 'Les gabarits du carrousel bilan',
  collage: 'Les collages',
  studio: 'Les styles et les montages du Studio',
}
/** Un gabarit d'avant le 04/12 au soir (`chiffre:classement`) sous son nom d'aujourd'hui (`bilan:classement`). */
const actuel = (id: string) => id.replace(/^chiffre:/, 'bilan:')
/** Le gabarit tel que le serveur le connaît (`reseau:ruby` → `reseau`). */
export const gabaritServeur = (id: string) => (/^(reseau|studio|collage):/.test(id) ? id.split(':')[0] : actuel(id))

/** Ce qu'une proposition offre aux gabarits : des produits, une photo, des chiffres de caisse, un nombre. */
function offre(p: Proposition, aPhoto: boolean) {
  return {
    produit: p.produits.length > 0 || aPhoto,
    photo: aPhoto || p.produits.some((x) => !!x.photo) || !!p.chiffre?.lignes.some((l) => !!l.photo),
    chiffre: !!p.chiffre,
    nombre: !!p.chiffre || !!p.offre || p.produits.some((x) => !!x.prix),
    nPhotos: (aPhoto ? 1 : 0) + new Set(p.produits.map((x) => x.photo).filter(Boolean)).size,
  }
}

/** Les gabarits possibles pour une proposition : ceux qu'elle conseille d'abord, puis tous les autres qu'elle permet. */
export function gabaritsPour(p: Proposition, aPhoto: boolean): Gabarit[] {
  const o = offre(p, aPhoto)
  const ok = (g: Gabarit) => (!g.besoin || o[g.besoin]) && (!g.photos || o.nPhotos >= g.photos)
  const conseils = p.gabarits.map(actuel)
  const rang = (g: Gabarit) => {
    const i = conseils.indexOf(g.id)
    const j = conseils.indexOf(gabaritServeur(g.id))
    return i >= 0 ? i : j >= 0 ? j + 0.5 : 99
  }
  return GABARITS.filter(ok).sort((a, b) => rang(a) - rang(b))
}

// ---------------------------------------------------------------------------
// Polices, images, détourage
// ---------------------------------------------------------------------------

const BASE = (() => {
  const b = import.meta.env.BASE_URL || '/'
  return b.endsWith('/') ? b : `${b}/`
})()
const POL = { vank: "'TrVank', sans-serif", medium: "'TrGothamMedium', sans-serif", light: "'TrGothamLight', sans-serif", script: "'TrPlaywrite', cursive" }
let polices: Promise<void> | null = null
/** Les polices des modèles de Troop (trooper/visuel/polices : les mêmes fichiers, servis par le Marketing). */
function chargerPolices(): Promise<void> {
  polices ??= Promise.all(
    (
      [
        ['TrVank', 'fonts/GC_Vank.ttf'],
        ['TrGothamMedium', 'fonts/Gotham_Medium.otf'],
        ['TrGothamLight', 'fonts/Gotham_Light.otf'],
        ['TrPlaywrite', 'fonts/PlaywriteDEVA-Light.ttf'],
      ] as [string, string][]
    ).map(async ([nom, f]) => {
      try {
        const ff = new FontFace(nom, `url(${BASE}${f})`)
        await ff.load()
        document.fonts.add(ff)
      } catch {
        /* police absente : celle du système */
      }
    }),
  ).then(() => undefined)
  return polices
}

const IMAGES = new Map<string, Promise<HTMLImageElement | null>>()
function charger(src: string): Promise<HTMLImageElement | null> {
  if (!src) return Promise.resolve(null)
  const deja = IMAGES.get(src)
  if (deja) return deja
  const p = new Promise<HTMLImageElement | null>((ok) => {
    const i = new Image()
    i.onload = () => ok(i)
    i.onerror = () => ok(null)
    i.src = src
  })
  IMAGES.set(src, p)
  return p
}

const DETOURES = new Map<string, Promise<HTMLCanvasElement | null>>()
/** Une photo détourée comme Troop la détoure (tr_visuel_detourer). `src` : une image de même origine (data:). */
export function detourer(src: string): Promise<HTMLCanvasElement | null> {
  const deja = DETOURES.get(src)
  if (deja) return deja
  const p = charger(src).then((img) => {
    if (!img) return null
    const k = Math.min(1, 1600 / (img.naturalWidth || 1))
    const w = Math.max(1, Math.round(img.naturalWidth * k))
    const h = Math.max(1, Math.round(img.naturalHeight * k))
    const c = document.createElement('canvas')
    c.width = w
    c.height = h
    const g = c.getContext('2d', { willReadFrequently: true })
    if (!g) return null
    g.drawImage(img, 0, 0, w, h)
    const data = g.getImageData(0, 0, w, h)
    const px = data.data
    const coin = (x: number, y: number) => {
      const i = (y * w + x) * 4
      return [px[i], px[i + 1], px[i + 2]]
    }
    const cs = [coin(Math.min(2, w - 1), Math.min(2, h - 1)), coin(Math.max(0, w - 3), Math.min(2, h - 1)), coin(Math.min(2, w - 1), Math.max(0, h - 3)), coin(Math.max(0, w - 3), Math.max(0, h - 3))]
    const fond = [0, 1, 2].map((k2) => {
      const v = cs.map((c2) => c2[k2]).sort((a, b) => a - b)
      return (v[1] + v[2]) / 2
    })
    for (let i = 0; i < px.length; i += 4) {
      const d = Math.max(Math.abs(px[i] - fond[0]), Math.abs(px[i + 1] - fond[1]), Math.abs(px[i + 2] - fond[2]))
      px[i + 3] = d <= 10 ? 0 : d >= 42 ? 255 : Math.round((255 * (d - 10)) / 32)
    }
    g.putImageData(data, 0, 0)
    return c
  })
  DETOURES.set(src, p)
  return p
}

// ---------------------------------------------------------------------------
// Les modèles de l'agent, sur un canevas
// ---------------------------------------------------------------------------

const C = { creme: '#F5EFE4', ruby: '#8D1D2C', abricot: '#F2C9A0', brun: '#78554B', cacao: '#6B4420', encre: '#232220' }

export interface DonneesVisuel {
  boutique: { nom: string; adresse: string }
  /** Les langues du visuel : celle de la Page d'abord (une boutique néerlandophone garde le français dessous). */
  langues: string[]
  textes: Record<string, TextesVisuel>
  produits: ProduitTr[]
  /** Les photos du webshop rapatriées (adresse R2 → data:), pour le canevas. */
  photos: Record<string, string>
  /** La photo de la boutique (data:), à la place des produits. */
  photoBoutique?: string | null
  chiffre?: ChiffreTr
}

type G = CanvasRenderingContext2D

/** Un texte centré, réduit (au plus d'un quart) puis raccourci pour tenir dans la largeur. */
function texte(g: G, t: string, x: number, y: number, taille: number, police: string, couleur: string, o: { ls?: number; max?: number; capitales?: boolean } = {}) {
  let s = o.capitales ? t.toLocaleUpperCase('fr-BE') : t
  if (!s.trim()) return
  const max = o.max ?? 960
  let f = taille
  const poser = () => {
    g.font = `${f}px ${police}`
    if ('letterSpacing' in g) (g as G & { letterSpacing: string }).letterSpacing = `${((o.ls ?? 0) * f) / taille}px`
  }
  poser()
  while (g.measureText(s).width > max && f > taille * 0.75) {
    f -= 1
    poser()
  }
  while (g.measureText(s).width > max && s.length > 4) s = `${s.slice(0, -2).trimEnd()}…`
  g.fillStyle = couleur
  g.textAlign = 'center'
  g.textBaseline = 'alphabetic'
  g.fillText(s, x, y)
  if ('letterSpacing' in g) (g as G & { letterSpacing: string }).letterSpacing = '0px'
}

function rectArrondi(g: G, x: number, y: number, w: number, h: number, r: number) {
  g.beginPath()
  g.moveTo(x + r, y)
  g.arcTo(x + w, y, x + w, y + h, r)
  g.arcTo(x + w, y + h, x, y + h, r)
  g.arcTo(x, y + h, x, y, r)
  g.arcTo(x, y, x + w, y, r)
  g.closePath()
}

/** Une image posée en entier (contain) ou recadrée (cover) dans une case. */
function poser(g: G, img: CanvasImageSource & { width: number; height: number }, x: number, y: number, w: number, h: number, couvrir: boolean) {
  const r = couvrir ? Math.max(w / img.width, h / img.height) : Math.min(w / img.width, h / img.height)
  const dw = img.width * r
  const dh = img.height * r
  g.save()
  g.beginPath()
  g.rect(x, y, w, h)
  g.clip()
  g.drawImage(img, x + (w - dw) / 2, y + (h - dh) / 2, dw, dh)
  g.restore()
}

/** Les images d'un visuel : la photo de la boutique, sinon les produits détourés (dans l'ordre choisi). */
async function images(d: DonneesVisuel, n: number): Promise<{ boutique: HTMLImageElement | null; produits: HTMLCanvasElement[] }> {
  if (d.photoBoutique) return { boutique: await charger(d.photoBoutique), produits: [] }
  const srcs = d.produits.map((p) => (p.photo ? d.photos[p.photo] : '') || '').filter(Boolean).slice(0, n)
  const out = (await Promise.all(srcs.map((s) => detourer(s)))).filter((c): c is HTMLCanvasElement => !!c)
  return { boutique: null, produits: out }
}

/** Les deux langues d'un champ : celle de la Page, l'autre (ou rien). */
function deux(d: DonneesVisuel, k: keyof TextesVisuel): [string, string] {
  const [l0, l1] = d.langues
  const a = d.textes[l0]?.[k] ?? ''
  const b = l1 ? (d.textes[l1]?.[k] ?? '') : ''
  return [a, b && b !== a ? b : '']
}
const ensemble = (a: string, b: string) => [a, b].filter(Boolean).join(' · ')

interface PlanAnnonce {
  W: number
  H: number
  k: number
  cadre: [number, number, number]
  logo: [number, number, number, number]
  boutique: number
  filet: [number, number, number, number]
  titre: number
  titre2: number
  quand: number
  grand: number
  phrase: number
  phrase2: number
  boite: [number, number, number, number, number]
  encadre: number
  encadre2: number
  fin: number
  zone: [number, number, number, number]
  pied: number
}
/** Les places de annonce-4x5 et de annonce-a4 (trooper/visuel/modeles), telles quelles. */
const ANNONCE: Record<'post' | 'a4', PlanAnnonce> = {
  post: { W: 1080, H: 1350, k: 1, cadre: [30, 2, 12], logo: [375, 76, 330, 56], boutique: 172, filet: [512, 198, 56, 2], titre: 290, titre2: 340, quand: 410, grand: 560,
    phrase: 626, phrase2: 664, boite: [215, 700, 650, 92, 10], encadre: 738, encadre2: 772, fin: 842, zone: [60, 880, 960, 351], pied: 1282 },
  a4: { W: 1240, H: 1754, k: 1240 / 1080, cadre: [47, 3, 18], logo: [410, 122, 420, 72], boutique: 246, filet: [587, 280, 66, 3], titre: 404, titre2: 466, quand: 562, grand: 766,
    phrase: 852, phrase2: 898, boite: [230, 944, 780, 112, 12], encadre: 991, encadre2: 1032, fin: 1128, zone: [70, 1172, 1100, 402], pied: 1652 },
}
const TAILLES_ANNONCE = { post: [17, 66, 32, 19, 176, 25, 22, 24, 17], a4: [22, 82, 40, 24, 232, 31, 27, 29, 21] }

async function annonce(c: HTMLCanvasElement, d: DonneesVisuel, sortie: 'post' | 'a4') {
  const P = ANNONCE[sortie]
  const [tBoutique, tTitre, tTitre2, tQuand, tGrand, tPhrase, tEncadre, tFin, tPied] = TAILLES_ANNONCE[sortie]
  const [im, logo] = await Promise.all([images(d, 3), charger(`${BASE}img/logo.png`)])
  c.width = P.W
  c.height = P.H
  const g = c.getContext('2d')
  if (!g) return
  const cx = P.W / 2
  const larg = P.W - 2 * P.zone[0]
  g.fillStyle = C.creme
  g.fillRect(0, 0, P.W, P.H)
  // Sans grand chiffre, tout remonte et l'image gagne la place.
  const [grand] = deux(d, 'grand')
  const dy = grand ? 0 : -Math.round(150 * P.k)
  const [titre, titre2] = deux(d, 'titre')
  const [phrase, phrase2] = deux(d, 'phrase')
  const [enc, enc2] = deux(d, 'encadre')
  texte(g, d.boutique.nom, cx, P.boutique, tBoutique, POL.medium, C.ruby, { ls: tBoutique * 0.32, capitales: true, max: larg })
  g.fillStyle = C.ruby
  g.fillRect(...P.filet)
  texte(g, titre, cx, P.titre, tTitre, POL.vank, C.ruby, { capitales: true, max: larg })
  texte(g, titre2, cx, P.titre2, tTitre2, POL.light, C.ruby, { max: larg })
  texte(g, ensemble(...deux(d, 'quand')), cx, P.quand, tQuand, POL.medium, C.brun, { ls: tQuand * 0.28, capitales: true, max: larg })
  if (grand) texte(g, grand, cx, P.grand, tGrand, POL.medium, C.ruby, { ls: -tGrand * 0.02, max: larg })
  texte(g, phrase, cx, P.phrase + dy, tPhrase, POL.light, C.encre, { max: larg })
  texte(g, phrase2, cx, P.phrase2 + dy, tPhrase, POL.light, C.brun, { max: larg })
  if (enc || enc2) {
    const [bx, by, bw, bh, br] = P.boite
    g.fillStyle = C.abricot
    rectArrondi(g, bx, by + dy, bw, bh, br)
    g.fill()
    if (enc && enc2) {
      texte(g, enc, cx, P.encadre + dy, tEncadre, POL.light, C.cacao, { max: bw - 40 })
      texte(g, enc2, cx, P.encadre2 + dy, tEncadre, POL.light, C.cacao, { max: bw - 40 })
    } else texte(g, enc || enc2, cx, by + dy + bh / 2 + tEncadre * 0.36, tEncadre, POL.light, C.cacao, { max: bw - 40 })
  }
  texte(g, ensemble(...deux(d, 'fin')), cx, P.fin + dy, tFin, POL.script, C.ruby, { max: larg })
  // L'image : la photo de la boutique (recadrée), sinon les produits détourés côte à côte.
  const [zx, zy0, zw, zh0] = P.zone
  const zy = zy0 + dy
  const zh = zh0 - dy
  if (im.boutique) {
    g.save()
    rectArrondi(g, zx, zy, zw, zh, 10 * P.k)
    g.clip()
    poser(g, im.boutique, zx, zy, zw, zh, true)
    g.restore()
  } else if (im.produits.length) {
    const n = im.produits.length
    const pas = zw / n
    im.produits.forEach((p, i) => poser(g, p, zx + i * pas + pas * 0.04, zy, pas * 0.92, zh, false))
  }
  if (logo) g.drawImage(logo, ...P.logo)
  texte(g, ensemble(d.boutique.adresse, 'atelierby.be').replace(' · ', '  |  '), cx, P.pied, tPied, POL.light, C.brun, { ls: tPied * 0.06, max: larg })
  g.strokeStyle = C.ruby
  g.lineWidth = P.cadre[1]
  rectArrondi(g, P.cadre[0], P.cadre[0], P.W - 2 * P.cadre[0], P.H - 2 * P.cadre[0], P.cadre[2])
  g.stroke()
}

/** Le modèle produit 4:5 de Troop : accroche manuscrite, titre, le produit en grand et détouré, la pastille du prix. */
async function produit(c: HTMLCanvasElement, d: DonneesVisuel) {
  const [im, logo] = await Promise.all([images(d, 1), charger(`${BASE}img/logo.png`)])
  c.width = 1080
  c.height = 1350
  const g = c.getContext('2d')
  if (!g) return
  const L = d.langues[0]
  const t = d.textes[L] ?? ({} as TextesVisuel)
  const p0 = d.photoBoutique ? null : d.produits[0]
  g.fillStyle = C.creme
  g.fillRect(0, 0, 1080, 1350)
  g.fillStyle = C.ruby
  g.fillRect(512, 172, 56, 2)
  texte(g, t.surtitre || '', 540, 246, 34, POL.script, C.ruby)
  texte(g, t.titre || '', 540, 352, 96, POL.vank, C.ruby, { capitales: true })
  texte(g, t.phrase || '', 540, 404, 30, POL.light, C.encre)
  if (im.boutique) {
    g.save()
    rectArrondi(g, 110, 440, 860, 680, 14)
    g.clip()
    poser(g, im.boutique, 110, 440, 860, 680, true)
    g.restore()
  } else if (im.produits[0]) poser(g, im.produits[0], 60, 430, 960, 700, false)
  const prix = p0?.prix ? `${p0.prix} €` : ''
  if (prix) {
    g.save()
    g.translate(860, 500)
    g.rotate((-8 * Math.PI) / 180)
    g.fillStyle = C.ruby
    g.beginPath()
    g.arc(0, 0, 96, 0, Math.PI * 2)
    g.fill()
    texte(g, prix, 0, 21, 60, POL.vank, '#FFFFFF', { max: 172 })
    g.restore()
  }
  if (t.encadre) {
    g.fillStyle = C.abricot
    rectArrondi(g, 290, 1140, 500, 70, 10)
    g.fill()
    texte(g, t.encadre, 540, 1184, 22, POL.medium, C.cacao, { ls: 1.3, capitales: true, max: 470 })
  }
  if (logo) g.drawImage(logo, 375, 76, 330, 56)
  texte(g, ensemble('atelierby.be', d.boutique.adresse).replace(' · ', '  |  '), 540, 1282, 17, POL.light, C.brun, { ls: 1 })
  g.strokeStyle = C.ruby
  g.lineWidth = 2
  rectArrondi(g, 30, 30, 1020, 1290, 12)
  g.stroke()
}

// ---------------------------------------------------------------------------
// Le visuel du réseau et les gabarits chiffre
// ---------------------------------------------------------------------------

/** Le visuel des posts du réseau (`VisuelPost`) dans un style, avec les textes de Trooper. */
export function reglagesReseau(style: string, d: DonneesVisuel, format: string): ReglagesVisuel {
  const L = d.langues[0]
  const t = d.textes[L] ?? ({} as TextesVisuel)
  const p0 = d.photoBoutique ? null : (d.produits[0] ?? null)
  const photo = p0?.photo ? d.photos[p0.photo] : undefined
  const base = control(
    { visual: { style, eyebrow: t.surtitre }, product: p0 ? 'choix' : 'aucun', promo: { kind: 'aucune' } },
    { product: p0 ? { name: p0.nom, nameNl: p0.nomNl, price: p0.prix, img: p0.img } : null, photo: d.photoBoutique || null, free: t.phrase },
    L,
    photo,
  )
  return { ...base, format, title: t.titre || base.title, showTitle: !!(t.titre || base.title), showEyebrow: !!t.surtitre, eyebrow: t.surtitre }
}

const fmtNombre = (n: number, L: string) => new Intl.NumberFormat(L === 'nl' ? 'nl-BE' : 'fr-BE').format(n)

/** Les photos d'un carrousel bilan : chacune une fois (détourée ou non), désignée par son rang. */
export interface Banque {
  photos: { src: string }[]
  cles: Map<string, number>
}
export const banque = (): Banque => ({ photos: [], cles: new Map() })
/** Le rang d'une photo dans la banque (détourée comme Troop la détoure pour un produit). */
async function photoBilan(b: Banque, src: string | null | undefined, cut = false): Promise<number | null> {
  if (!src) return null
  const cle = `${cut ? 'cut' : 'plein'}:${src}`
  const deja = b.cles.get(cle)
  if (deja != null) return deja
  let x = src
  if (cut) {
    const c = await detourer(src).catch(() => null)
    if (c) x = c.toDataURL('image/png')
  }
  b.photos.push({ src: x })
  b.cles.set(cle, b.photos.length - 1)
  return b.photos.length - 1
}

/** Les photos d'un visuel : celle de la boutique d'abord, puis celles des produits (data:). */
export const photosDe = (d: DonneesVisuel): string[] =>
  [d.photoBoutique || '', ...d.produits.map((p) => (p.photo ? d.photos[p.photo] || '' : ''))].filter((x, i, l) => !!x && l.indexOf(x) === i)

/** Un titre de deux mots ou plus sur deux lignes à peu près égales (« Halle / op repeat »), sauf s'il en a déjà. */
export function deuxLignes(t: string): string {
  const x = String(t || '').trim()
  const m = x.split(/\s+/)
  if (m.length < 2 || x.includes('\n')) return x
  let k = 1
  let ecart = Infinity
  for (let i = 1; i < m.length; i++) {
    const e = Math.abs(m.slice(0, i).join(' ').length - m.slice(i).join(' ').length)
    if (e < ecart) {
      ecart = e
      k = i
    }
  }
  return `${m.slice(0, k).join(' ')}\n${m.slice(k).join(' ')}`
}

/**
 * Une diapositive du carrousel bilan (§14), remplie avec ce que Trooper sait : les textes du visuel, les produits, la
 * photo de la boutique, les chiffres de la caisse (jamais un chiffre inventé : sans caisse, le nombre est celui des
 * textes du visuel, « En grand »).
 */
export async function diapoBilan(gabarit: GabaritBilan, d: DonneesVisuel, b: Banque, o: { photo?: string | null; produit?: ProduitTr | null } = {}): Promise<DiapoBilan> {
  const L = d.langues[0]
  const nl = L === 'nl'
  const c = d.chiffre
  const t = d.textes[L] ?? ({} as TextesVisuel)
  const ville = d.boutique.nom
  const haut = `L’Atelier By / ${ville}`
  const mois = c ? (nl ? c.moisNl : c.mois) : ''
  const bas = c ? (nl ? `Kassa · ${mois}` : `Caisse · ${mois}`) : t.quand
  const l0 = c?.lignes[0]
  const nom0 = l0 ? (nl ? l0.nomNl : l0.nom) : ''
  const p0 = o.produit !== undefined ? o.produit : (d.produits[0] ?? null)
  const nomP = p0 ? (nl ? p0.nomNl : p0.nom).replace(/\s+[-–].*$/, '') : ''
  const photoProduit = (p0?.photo ? d.photos[p0.photo] : '') || (l0?.photo ? d.photos[l0.photo] : '') || ''
  const ph = photosDe(d)
  const photo = o.photo !== undefined ? o.photo : (ph[0] ?? photoProduit)
  const titre = t.titre || nomP || nom0
  switch (gabarit) {
    case 'couverture':
      return { gabarit, haut, titre: deuxLignes(titre), mot: t.grand || String(new Date().getFullYear()), etiquette: t.surtitre, photo: await photoBilan(b, photo) }
    case 'photo-titre': {
      const enc = ph.find((x) => x !== photo) ?? null
      return { gabarit, ton: 'ruby', titre: deuxLignes(titre), bas: t.quand || bas, photo: await photoBilan(b, photo), encart: await photoBilan(b, enc) }
    }
    case 'duo-produit': {
      // Le produit détouré ; une photo de la boutique reste entière.
      const src = o.photo !== undefined ? o.photo : photoProduit || photo
      return { gabarit, haut, titre: deuxLignes(titre), mot: t.fin, photo: await photoBilan(b, src, !!src && src !== d.photoBoutique) }
    }
    case 'merci':
      return { gabarit, haut, titre: nl ? `Bedankt,\n${ville}.` : `Merci,\n${ville}.`, photo: await photoBilan(b, photo), question: t.encadre || t.phrase }
    case 'classement': {
      const lignes = await Promise.all(
        (c?.lignes ?? []).slice(0, 3).map(async (l) => ({ valeur: fmtNombre(l.valeur, L), nom: nl ? l.nomNl : l.nom, photo: await photoBilan(b, l.photo ? d.photos[l.photo] : '', true) })),
      )
      return { gabarit, haut, titre: t.titre || (nl ? `Uw favorieten in ${mois}` : `Vos préférés en ${mois}`), lignes, bas }
    }
    case 'question-chiffre':
      return l0
        ? { gabarit, haut, titre: t.phrase || (nl ? `Hoeveel ${nom0} in ${mois}?` : `Combien de ${nom0} en ${mois} ?`), chiffre: fmtNombre(l0.valeur, L), unite: nom0, accroche: t.fin || t.surtitre }
        : { gabarit, haut, titre: t.phrase || titre, chiffre: t.grand, unite: t.phrase ? titre : '', accroche: t.fin || t.surtitre }
    default:
      return { gabarit: 'grand-chiffre', haut, chiffre: l0 ? fmtNombre(l0.valeur, L) : t.grand, titre: deuxLignes(t.titre || nom0 || nomP), bas }
  }
}

/** Les diapositives d'un carrousel bilan, une image 1080 × 1350 chacune (data: JPEG), avec leur compteur « 01 / 05 ». */
export async function rendreCarrousel(diapos: DiapoBilan[], b: Banque): Promise<string[]> {
  await chargerPolices()
  const r = await Montages.bilan({ n: diapos.length, tpl: '', title: '', band: '', price: '', sign: '', diapos, photos: b.photos }, 1)
  return r.slices
}

// ---------------------------------------------------------------------------
// Le carrousel : plusieurs diapositives dans un post (le format de « Halle op repeat »)
// ---------------------------------------------------------------------------

/** Les textes d'une diapositive que la boutique peut réécrire (les autres viennent des chiffres et des photos). */
export type ChampDiapo = 'haut' | 'titre' | 'bas' | 'chiffre' | 'unite' | 'accroche' | 'mot' | 'etiquette' | 'question'
export const CHAMPS_DIAPO: Record<ChampDiapo, string> = {
  haut: 'Surtitre',
  titre: 'Titre',
  chiffre: 'Chiffre',
  unite: 'Unité',
  mot: 'Mot en grand',
  etiquette: 'Étiquette',
  accroche: 'Accroche',
  question: 'Question',
  bas: 'Ligne du bas',
}
/**
 * Une diapositive du carrousel de Trooper : son gabarit, sa photo (`boutique`, l'id d'un produit, null : aucune ;
 * absente : celle que Trooper choisit), le produit qu'elle montre (duo et produit) et les textes réécrits par la boutique
 * (absents : ceux de Trooper).
 */
export interface DiapoTr {
  gabarit: GabaritBilan
  photo?: string | null
  produit?: string | null
  champs: Partial<Record<ChampDiapo, string>>
}

/** Le carrousel est possible quand il y a une photo à montrer (la couverture et le merci en demandent une). */
export const carrouselPossible = (p: Proposition, aPhoto: boolean) => offre(p, aPhoto).photo

/**
 * Le carrousel que Trooper propose, construit comme celui de Halle avec ce qu'il sait (jamais un chiffre inventé) :
 * la caisse (couverture, question et chiffre sur l'écart des deux premiers, classement, passages en caisse, merci) ; une
 * gamme, une promotion, un produit (couverture, un duo et produit par produit choisi, l'offre en grand, merci).
 */
export function carrouselPropose(p: Proposition, d: DonneesVisuel): DiapoTr[] {
  const L = d.langues[0]
  const nl = L === 'nl'
  const ville = d.boutique.nom
  const c = d.chiffre
  const photo = photosDe(d).length > 0 || !!c?.lignes.some((l) => !!l.photo)
  const out: DiapoTr[] = []
  if (c && c.lignes.length) {
    const [l0, l1] = c.lignes
    const mois = nl ? c.moisNl : c.mois
    const an = (mois.match(/\d{4}/) ?? [String(new Date().getFullYear())])[0]
    if (photo) out.push({ gabarit: 'couverture', champs: { titre: `${ville}\n${mois.replace(/\s*\d{4}$/, '')}`, mot: an } })
    if (l1)
      out.push({
        gabarit: 'question-chiffre',
        champs: {
          titre: nl ? `${l0.nomNl} of ${l1.nomNl}?` : `${l0.nom} ou ${l1.nom} ?`,
          chiffre: fmtNombre(Math.abs(l0.valeur - l1.valeur), L),
          unite: nl ? 'stuks verschil.' : 'pièces d’écart.',
          accroche: nl ? 'Wie staat er op één?' : 'Qui est votre numéro un ?',
        },
      })
    if (c.lignes.length >= 2) out.push({ gabarit: 'classement', champs: {} })
    out.push(
      c.tickets
        ? { gabarit: 'grand-chiffre', champs: { chiffre: fmtNombre(c.tickets, L), titre: nl ? 'keer aan\nde kassa' : 'passages\nen caisse' } }
        : { gabarit: 'grand-chiffre', champs: {} },
    )
    if (photo) out.push({ gabarit: 'merci', champs: { question: nl ? 'Wat mogen we zeker opnieuw bakken?' : 'Que voulez-vous retrouver sans faute ?' } })
    return out
  }
  // Le nom du produit sans sa précision (« Bûche Chocolat », pas « … - 4/6 personnes ») ; quand les produits ne se
  // distinguent que par elle (« Saint Nicolas - Lait », « - Noir »), elle passe à la ligne.
  const ps = d.produits.slice(0, 3)
  const nom = (x: ProduitTr) => nl ? x.nomNl : x.nom
  const court = (x: ProduitTr) => nom(x).replace(/\s+[-–].*$/, '')
  const memes = ps.length > 1 && new Set(ps.map(court)).size === 1
  const titreDe = (x: ProduitTr) => (memes ? nom(x).replace(/\s+[-–]\s+/, '\n') : deuxLignes(court(x)))
  out.push({ gabarit: 'couverture', champs: { titre: deuxLignes(p.titre) } })
  for (const x of ps) out.push({ gabarit: 'duo-produit', produit: x.id, photo: x.photo ? x.id : undefined, champs: { titre: titreDe(x), mot: x.prix ? `${x.prix} €` : '' } })
  if (p.offre) out.push({ gabarit: 'grand-chiffre', champs: { chiffre: p.offre.court, titre: deuxLignes(p.offre.nom) } })
  out.push({ gabarit: 'merci', champs: {} })
  return out
}

/** La photo d'une diapositive : celle de la boutique, ou celle d'un produit choisi. */
function photoDiapo(cle: string | null | undefined, d: DonneesVisuel): string | null | undefined {
  if (cle === undefined) return undefined
  if (cle === null) return null
  if (cle === 'boutique') return d.photoBoutique || null
  const x = d.produits.find((p) => p.id === cle)
  return (x?.photo ? d.photos[x.photo] : '') || null
}

/** Les diapositives du carrousel, prêtes à dessiner : celles de Trooper, avec les textes réécrits par la boutique. */
export async function diaposCarrousel(ds: DiapoTr[], d: DonneesVisuel): Promise<{ diapos: DiapoBilan[]; banque: Banque }> {
  const b = banque()
  const diapos: DiapoBilan[] = []
  for (const x of ds.slice(0, 10)) {
    const produit = x.produit ? (d.produits.find((p) => p.id === x.produit) ?? null) : undefined
    const base = await diapoBilan(x.gabarit, d, b, { photo: photoDiapo(x.photo, d), produit })
    const champs = Object.fromEntries(Object.entries(x.champs).filter(([, v]) => v !== undefined))
    diapos.push({ ...base, ...champs })
  }
  return { diapos, banque: b }
}

// ---------------------------------------------------------------------------
// Rendre un gabarit
// ---------------------------------------------------------------------------

export type Sortie = 'post' | 'story' | 'a4'
const jpeg = (c: HTMLCanvasElement, q = 0.9) => c.toDataURL('image/jpeg', q)

/** Une image (data:) posée au centre d'une page crème (story 9:16, affiche A4), l'adresse en pied. */
async function surPage(src: string, W: number, H: number, d: DonneesVisuel, pied: boolean): Promise<string> {
  await chargerPolices()
  const img = await charger(src)
  const c = document.createElement('canvas')
  c.width = W
  c.height = H
  const g = c.getContext('2d')
  if (!g || !img) return src
  g.fillStyle = C.creme
  g.fillRect(0, 0, W, H)
  const marge = Math.round(W * 0.06)
  const bas = pied ? Math.round(H * 0.07) : marge
  const r = Math.min((W - 2 * marge) / img.width, (H - marge - bas) / img.height)
  const w = img.width * r
  const h = img.height * r
  g.drawImage(img, (W - w) / 2, marge + (H - marge - bas - h) / 2, w, h)
  if (pied) texte(g, ensemble(d.boutique.adresse, 'atelierby.be').replace(' · ', '  |  '), W / 2, H - bas / 2 + 8, Math.round(W / 58), POL.light, C.brun, { ls: 1 })
  return jpeg(c, 0.92)
}

/** Les photos du webshop détourées (PNG transparent), gardées pour les aperçus suivants. */
const detourees = new Map<string, Promise<string>>()
function detouree(src: string): Promise<string> {
  let p = detourees.get(src)
  if (!p) {
    if (detourees.size > 40) detourees.clear()
    p = detourer(src)
      .then((c) => (c ? c.toDataURL('image/png') : src))
      .catch(() => src)
    detourees.set(src, p)
  }
  return p
}
/** Les données du visuel avec les photos des produits détourées (la photo de la boutique reste entière). */
async function produitsDetoures(d: DonneesVisuel): Promise<DonneesVisuel> {
  const photos = { ...d.photos }
  for (const x of d.produits) if (x.photo && d.photos[x.photo]) photos[x.photo] = await detouree(d.photos[x.photo])
  return { ...d, photos }
}

/**
 * Le visuel d'un gabarit, en data: JPEG. `post` : son format (4:5 ; le visuel du réseau prend `formatReseau`) ; `story` :
 * 9:16 (le visuel du réseau se redessine, les autres sont posés sur une page crème) ; `a4` : l'affiche (l'annonce a son
 * modèle A4, les autres sont posés sur une page A4 avec l'adresse).
 */
export async function rendre(gabarit: string, d: DonneesVisuel, sortie: Sortie = 'post', formatReseau = 'portrait'): Promise<string> {
  await chargerPolices()
  if (gabarit.startsWith('reseau:')) {
    const c = document.createElement('canvas')
    await dessiner(c, reglagesReseau(gabarit.slice(7), d, sortie === 'story' ? 'story' : formatReseau))
    const src = jpeg(c)
    return sortie === 'a4' ? surPage(src, 1240, 1754, d, true) : src
  }
  if (gabarit.startsWith('studio:') || gabarit.startsWith('collage:')) d = await produitsDetoures(d)
  if (gabarit.startsWith('studio:')) {
    // Le Studio a sa story ; l'affiche pose le visuel 4:5 sur une page A4.
    const src = await rendreStudio(controleStudio(gabarit.slice(7), d, sortie === 'story' ? 'story' : 'portrait'))
    return sortie === 'a4' ? surPage(src, 1240, 1754, d, true) : src
  }
  if (gabarit.startsWith('collage:')) {
    const L = d.langues[0]
    const t = d.textes[L] ?? ({} as TextesVisuel)
    const p0 = d.produits.find((x) => !!x.prix)
    const photos = [
      ...(d.photoBoutique ? [{ src: d.photoBoutique, cut: false }] : []),
      ...d.produits.filter((x) => x.photo && d.photos[x.photo]).map((x) => ({ src: d.photos[String(x.photo)], cut: true })),
    ].filter((x, i, l) => l.findIndex((y) => y.src === x.src) === i)
    const tpl = gabarit.slice(8)
    const n = Montages.TEMPLATES.find(([k]) => k === tpl)?.[2] ?? 3
    const r = await Montages.collage({ n, tpl, title: t.titre || '', band: '', price: p0?.prix ? `${p0.prix} €` : '', sign: `L’Atelier By ${d.boutique.nom}`, photos }, 1)
    return sortie === 'post' ? r.image : sortie === 'story' ? surPage(r.image, 1080, 1920, d, false) : surPage(r.image, 1240, 1754, d, true)
  }
  if (gabarit.startsWith('bilan:') || gabarit.startsWith('chiffre:')) {
    const b = banque()
    const diapo = await diapoBilan(actuel(gabarit).slice(6) as GabaritBilan, d, b)
    const src = (await rendreCarrousel([diapo], b))[0] ?? ''
    return sortie === 'post' ? src : sortie === 'story' ? surPage(src, 1080, 1920, d, false) : surPage(src, 1240, 1754, d, true)
  }
  const c = document.createElement('canvas')
  if (gabarit === 'annonce-4x5' && sortie === 'a4') {
    await annonce(c, d, 'a4')
    return jpeg(c, 0.92)
  }
  if (gabarit === 'produit-4x5') await produit(c, d)
  else await annonce(c, d, 'post')
  const src = jpeg(c)
  return sortie === 'post' ? src : sortie === 'story' ? surPage(src, 1080, 1920, d, false) : surPage(src, 1240, 1754, d, true)
}

// ---------------------------------------------------------------------------
// L'affiche A4 en PDF
// ---------------------------------------------------------------------------

/** Un PDF d'une page A4 (210 × 297 mm) qui porte l'image (data: JPEG) en pleine page. */
export function pdfA4(jpegData: string): Blob {
  const b64 = jpegData.slice(jpegData.indexOf(',') + 1)
  const bin = atob(b64)
  const img = new Uint8Array(bin.length)
  for (let i = 0; i < bin.length; i++) img[i] = bin.charCodeAt(i)
  // La taille de l'image : lue dans son en-tête JPEG (segment SOF).
  let w = 1240
  let h = 1754
  for (let i = 2; i < img.length - 9; ) {
    if (img[i] !== 0xff) break
    const m = img[i + 1]
    const len = (img[i + 2] << 8) | img[i + 3]
    if (m >= 0xc0 && m <= 0xc3) {
      h = (img[i + 5] << 8) | img[i + 6]
      w = (img[i + 7] << 8) | img[i + 8]
      break
    }
    i += 2 + len
  }
  const enc = new TextEncoder()
  const morceaux: Uint8Array[] = []
  const offsets: number[] = []
  let n = 0
  const ecrire = (x: string | Uint8Array) => {
    const b = typeof x === 'string' ? enc.encode(x) : x
    morceaux.push(b)
    n += b.length
  }
  const objet = (num: number, corps: string | (() => void)) => {
    offsets[num] = n
    ecrire(`${num} 0 obj\n`)
    if (typeof corps === 'string') ecrire(corps)
    else corps()
    ecrire('\nendobj\n')
  }
  const PW = 595.28
  const PH = 841.89
  const contenu = `q\n${PW} 0 0 ${PH} 0 0 cm\n/Im0 Do\nQ`
  ecrire('%PDF-1.4\n%\xE2\xE3\xCF\xD3\n')
  objet(1, '<< /Type /Catalog /Pages 2 0 R >>')
  objet(2, '<< /Type /Pages /Kids [3 0 R] /Count 1 >>')
  objet(3, `<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${PW} ${PH}] /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>`)
  objet(4, () => {
    ecrire(`<< /Type /XObject /Subtype /Image /Width ${w} /Height ${h} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ${img.length} >>\nstream\n`)
    ecrire(img)
    ecrire('\nendstream')
  })
  objet(5, `<< /Length ${contenu.length} >>\nstream\n${contenu}\nendstream`)
  const xref = n
  ecrire(`xref\n0 6\n0000000000 65535 f \n${[1, 2, 3, 4, 5].map((k) => `${String(offsets[k]).padStart(10, '0')} 00000 n \n`).join('')}`)
  ecrire(`trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`)
  return new Blob(morceaux as BlobPart[], { type: 'application/pdf' })
}

/** Télécharge un fichier (Blob) sous un nom. */
export function telecharger(b: Blob, nom: string) {
  const u = URL.createObjectURL(b)
  const a = document.createElement('a')
  a.href = u
  a.download = nom
  document.body.appendChild(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(u), 4000)
}
