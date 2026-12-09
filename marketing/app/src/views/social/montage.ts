import { ASSET } from './studio-ds'
import { imageSocial } from '../../lib/social/refs'

/**
 * Moteur des montages Instagram (dessin sur canvas, dans le navigateur), repris de social/public/montage.js :
 *
 *  - carrousel panoramique : un visuel large (n × 1080 × 1350) découpé en n images 4:5 ; la photo et le bandeau
 *    traversent les découpes, le titre et la pastille prix restent entiers dans la 1re image ;
 *  - frise de grille : un visuel découpé en 3 posts qui forment une ligne du profil (recadrage 3:4 de la grille
 *    pris en compte) ; Facebook reçoit le visuel entier ;
 *  - collage : gabarits Duo, Trio, Quatuor en une image 1080 × 1350, aux couleurs de la marque ;
 *  - carrousel bilan : jusqu'à 10 diapositives 1080 × 1350, chacune sur l'un des 7 gabarits du design system
 *    (DESIGN_SYSTEM.md §14 : couverture, photo et titre, duo et produit, question et chiffre, classement, grand
 *    chiffre, merci).
 *
 * Les photos détourées (`cut`) sont posées en entier sur fond crème ; les autres remplissent leur case.
 */
export const W = 1080
export const H = 1350
const C = { ruby: '#8D1D2C', cream: '#F5EFE4', sand: '#EAE4DC', ink: '#232220', white: '#FFFFFF' }
const FONT = '"SAM Gotham", "Gotham", "Helvetica Neue", Arial, sans-serif'

export const TEMPLATES: [string, string, number][] = [
  ['duo', 'Duo', 2],
  ['trio', 'Trio', 3],
  ['quatuor', 'Quatuor', 4],
]

export interface Montage {
  n: number
  tpl: string
  title: string
  band: string
  price: string
  sign: string
  /** Carrousel bilan : ses diapositives, dans l'ordre (DESIGN_SYSTEM.md §14). */
  diapos?: DiapoBilan[]
}
export interface EntreeMontage extends Montage {
  photos: { src: string; cut?: boolean }[]
}

let fontsReady: Promise<unknown> | null = null
function fonts() {
  if (fontsReady) return fontsReady
  const defs: [string, string][] = [
    ['fonts/Gotham_Medium.otf', '500'],
    ['fonts/Gotham_Regular_New.otf', '400'],
    ['fonts/Gotham_Light.otf', '300'],
  ]
  fontsReady = Promise.all(
    defs.map(([u, w]) => {
      try {
        const f = new FontFace('SAM Gotham', `url(${ASSET}${u})`, { weight: w })
        document.fonts.add(f)
        return f.load().catch(() => null)
      } catch {
        return Promise.resolve(null)
      }
    }),
  )
  return fontsReady
}

const cache = new Map<string, Promise<HTMLImageElement | null>>()
function load(src: string): Promise<HTMLImageElement | null> {
  if (!src) return Promise.resolve(null)
  const u = imageSocial(src)
  const deja = cache.get(u)
  if (deja) return deja
  const p = new Promise<HTMLImageElement | null>((res) => {
    const i = new Image()
    i.onload = () => res(i)
    i.onerror = () => res(null)
    i.src = u
  })
  cache.set(u, p)
  return p
}

type Ctx = CanvasRenderingContext2D

/** Une photo dans une case : recadrée (cover) ou posée en entier sur crème (contain). */
function place(ctx: Ctx, img: HTMLImageElement | null, x: number, y: number, w: number, h: number, contain: boolean | undefined) {
  ctx.save()
  ctx.beginPath()
  ctx.rect(x, y, w, h)
  ctx.clip()
  ctx.fillStyle = contain ? C.cream : C.sand
  ctx.fillRect(x, y, w, h)
  if (img) {
    const r = contain ? Math.min(w / img.width, h / img.height) * 0.82 : Math.max(w / img.width, h / img.height)
    const dw = img.width * r
    const dh = img.height * r
    ctx.drawImage(img, x + (w - dw) / 2, y + (h - dh) / 2, dw, dh)
  }
  ctx.restore()
}

/** Texte réduit jusqu'à tenir dans la largeur. Rend la taille retenue. */
function fit(ctx: Ctx, text: string, maxW: number, size: number, weight: string, min?: number) {
  let s = size
  for (; s > (min || 18); s -= 2) {
    ctx.font = `${weight} ${s}px ${FONT}`
    if (ctx.measureText(text).width <= maxW) break
  }
  ctx.font = `${weight} ${s}px ${FONT}`
  return s
}

/** Titre sur une ou deux lignes (coupure la plus équilibrée), à la plus grande taille qui tient. */
function wrap(ctx: Ctx, text: string, maxW: number, size: number, min: number, weight: string) {
  const words = text.split(/\s+/)
  for (let s = size; s >= min; s -= 4) {
    ctx.font = `${weight} ${s}px ${FONT}`
    if (ctx.measureText(text).width <= maxW) return { lines: [text], size: s }
    let best: { w: number; lines: string[] } | null = null
    for (let i = 1; i < words.length; i++) {
      const a = words.slice(0, i).join(' ')
      const b = words.slice(i).join(' ')
      const wa = ctx.measureText(a).width
      const wb = ctx.measureText(b).width
      if (wa <= maxW && wb <= maxW && (!best || Math.max(wa, wb) < best.w)) best = { w: Math.max(wa, wb), lines: [a, b] }
    }
    if (best) return { lines: best.lines, size: s }
  }
  ctx.font = `${weight} ${min}px ${FONT}`
  return { lines: [text], size: min }
}

function roundRect(ctx: Ctx, x: number, y: number, w: number, h: number, r: number) {
  ctx.beginPath()
  ctx.moveTo(x + r, y)
  ctx.arcTo(x + w, y, x + w, y + h, r)
  ctx.arcTo(x + w, y + h, x, y + h, r)
  ctx.arcTo(x, y + h, x, y, r)
  ctx.arcTo(x, y, x + w, y, r)
  ctx.closePath()
}

function priceDisc(ctx: Ctx, cx: number, cy: number, r: number, price: string, k: number) {
  ctx.beginPath()
  ctx.arc(cx, cy, r, 0, Math.PI * 2)
  ctx.fillStyle = C.white
  ctx.fill()
  ctx.lineWidth = 6 * k
  ctx.strokeStyle = C.ruby
  ctx.stroke()
  ctx.fillStyle = C.ruby
  ctx.textAlign = 'center'
  ctx.textBaseline = 'middle'
  const m = String(price).match(/^(dès|vanaf|à partir de)\s+(.*)$/i)
  if (m) {
    ctx.font = `500 ${Math.round(r * 0.26)}px ${FONT}`
    ctx.fillText(m[1], cx, cy - r * 0.32)
    fit(ctx, m[2], r * 1.6, Math.round(r * 0.5), '500', 16)
    ctx.fillText(m[2], cx, cy + r * 0.12)
  } else {
    fit(ctx, String(price), r * 1.6, Math.round(r * 0.5), '500', 16)
    ctx.fillText(String(price), cx, cy)
  }
}

const exportCanvas = (cv: HTMLCanvasElement, preview: boolean) => cv.toDataURL('image/jpeg', preview ? 0.78 : 0.9)

function toile(w: number, h: number): [HTMLCanvasElement, Ctx] {
  const cv = document.createElement('canvas')
  cv.width = Math.round(w)
  cv.height = Math.round(h)
  const ctx = cv.getContext('2d')
  if (!ctx) throw new Error('canvas indisponible')
  return [cv, ctx]
}

const segments = (band: string) =>
  String(band || '')
    .split(/\s+[·•|]\s+|\s*\n\s*/)
    .map((x) => x.trim())
    .filter(Boolean)

/** Carrousel panoramique ; scale 1 = 1080 px par image. */
export async function panorama(o: EntreeMontage, scale?: number) {
  await fonts()
  const k = scale || 1
  const n = Math.max(2, Math.min(10, o.n || 3))
  const TW = W * n * k
  const TH = H * k
  const w1 = W * k
  const [cv, ctx] = toile(TW, TH)
  ctx.fillStyle = C.cream
  ctx.fillRect(0, 0, TW, TH)
  const photos = (o.photos || []).filter((p) => p && p.src)
  const imgs = await Promise.all(photos.map((p) => load(p.src)))
  if (imgs.length === 1) place(ctx, imgs[0], 0, 0, TW, TH, photos[0].cut)
  else if (imgs.length > 1) {
    // Plusieurs photos : des panneaux égaux sur toute la largeur, qui ne tombent pas forcément sur les découpes.
    const pw = TW / imgs.length
    imgs.forEach((img, i) => place(ctx, img, i * pw, 0, pw + 1, TH, photos[i].cut))
  }
  // La 1re image est la seule visible sur le profil : le titre et la pastille prix y restent entiers.
  const title = String(o.title || '').toUpperCase().trim()
  if (title) {
    const t = wrap(ctx, title, w1 - 140 * k, 120 * k, 52 * k, '500')
    const lh = t.size * 1.08
    const padY = t.size * 0.34
    ctx.fillStyle = 'rgba(245,239,228,0.94)'
    ctx.fillRect(0, 96 * k, n > 1 ? w1 + 170 * k : w1, t.lines.length * lh + 2 * padY)
    ctx.fillStyle = C.ruby
    ctx.textAlign = 'left'
    ctx.textBaseline = 'middle'
    t.lines.forEach((l, i) => ctx.fillText(l, 70 * k, 96 * k + padY + lh * i + lh / 2))
  }
  // Bandeau bordeaux continu ; ses éléments (séparés par « · ») sont répartis un par image, centrés.
  const bandH = 170 * k
  const bandY = TH - 330 * k
  const price = String(o.price || '').trim()
  const disc = price ? { cx: w1 - 200 * k, cy: bandY - 40 * k, r: 150 * k } : null
  ctx.fillStyle = C.ruby
  ctx.fillRect(0, bandY, TW, bandH)
  const segs = segments(o.band)
  const per: string[][] = Array.from({ length: n }, () => [])
  segs.forEach((x, j) => per[Math.min(n - 1, Math.floor((j * n) / segs.length))].push(x))
  ctx.fillStyle = C.white
  ctx.textAlign = 'center'
  ctx.textBaseline = 'middle'
  per.forEach((list, i) => {
    if (!list.length) return
    const txt = list.join('  ·  ')
    const x0 = i * w1 + 60 * k
    const x1 = i === 0 && disc ? disc.cx - disc.r - 30 * k : (i + 1) * w1 - 60 * k
    fit(ctx, txt, x1 - x0, 62 * k, '400', 22 * k)
    ctx.fillText(txt, (x0 + x1) / 2, bandY + bandH / 2)
  })
  // Signature, sous le bandeau, dans la 1re image.
  const sign = String(o.sign || '').trim()
  if (sign) {
    ctx.fillStyle = 'rgba(245,239,228,0.94)'
    ctx.fillRect(0, bandY + bandH, TW, TH - bandY - bandH)
    ctx.fillStyle = C.ink
    ctx.textAlign = 'left'
    ctx.textBaseline = 'middle'
    fit(ctx, sign, w1 * 0.86, 44 * k, '500', 20 * k)
    ctx.fillText(sign, 70 * k, bandY + bandH + (TH - bandY - bandH) / 2)
  }
  if (disc) priceDisc(ctx, disc.cx, disc.cy, disc.r, price, k)

  const slices: string[] = []
  for (let i = 0; i < n; i++) {
    const [s, g] = toile(w1, TH)
    g.drawImage(cv, -Math.round(i * w1), 0)
    slices.push(exportCanvas(s, k < 1))
  }
  return { slices, size: { w: Math.round(w1), h: Math.round(TH) } }
}

/**
 * Frise de grille : 3 posts 1080 × 1350 qui forment une ligne du profil Instagram. Le profil montre chaque post
 * recadré au centre en 3:4 (1012,5 × 1350) : le visuel est dessiné sur la largeur visible et chaque tuile déborde
 * de 33,75 px de chaque côté sur ses voisines. Facebook reçoit le visuel entier (`full`).
 */
export async function frise(o: EntreeMontage, scale?: number) {
  await fonts()
  const k = scale || 1
  const V = (H * 3) / 4
  const B = (W - V) / 2
  const v = V * k
  const b = B * k
  const w1 = W * k
  const TW = 3 * v + 2 * b
  const TH = H * k
  const [cv, ctx] = toile(TW, TH)
  ctx.fillStyle = C.cream
  ctx.fillRect(0, 0, TW, TH)
  const photos = (o.photos || []).filter((p) => p && p.src)
  const imgs = await Promise.all(photos.map((p) => load(p.src)))
  if (imgs.length === 1) place(ctx, imgs[0], 0, 0, TW, TH, photos[0].cut)
  else if (imgs.length > 1) {
    // Des panneaux égaux sur la largeur visible ; les deux du bord prennent aussi le débord extérieur.
    const pw = (3 * v) / imgs.length
    imgs.forEach((img, i) => {
      const x0 = i === 0 ? 0 : b + i * pw
      const x1 = i === imgs.length - 1 ? TW : b + (i + 1) * pw
      place(ctx, img, x0, 0, x1 - x0 + 1, TH, photos[i].cut)
    })
  }
  // Sur le profil, la ligne se lit d'un coup : le titre s'étale sur les trois tuiles.
  const title = String(o.title || '').toUpperCase().trim()
  if (title) {
    const size = fit(ctx, title, 3 * v * 0.86, 190 * k, '500', 60 * k)
    ctx.fillStyle = 'rgba(245,239,228,0.94)'
    ctx.fillRect(0, 110 * k, TW, size * 1.5)
    ctx.fillStyle = C.ruby
    ctx.textAlign = 'center'
    ctx.textBaseline = 'middle'
    ctx.fillText(title, TW / 2, 110 * k + size * 0.78)
  }
  const bandH = 170 * k
  const bandY = TH - 330 * k
  const price = String(o.price || '').trim()
  // Pastille posée sur le bandeau, dans la tuile de droite ; les éléments du bandeau vont un par tuile, centrés.
  const disc = price ? { cx: b + 2.5 * v, cy: bandY - 150 * k, r: 140 * k } : null
  ctx.fillStyle = C.ruby
  ctx.fillRect(0, bandY, TW, bandH)
  const segs = segments(o.band)
  const per: string[][] = [[], [], []]
  segs.forEach((x, j) => per[Math.min(2, Math.floor((j * 3) / segs.length))].push(x))
  ctx.fillStyle = C.white
  ctx.textAlign = 'center'
  ctx.textBaseline = 'middle'
  per.forEach((list, i) => {
    if (!list.length) return
    const txt = list.join('  ·  ')
    const x0 = b + i * v + 50 * k
    const x1 = b + (i + 1) * v - 50 * k
    fit(ctx, txt, x1 - x0, 62 * k, '400', 22 * k)
    ctx.fillText(txt, (x0 + x1) / 2, bandY + bandH / 2)
  })
  const sign = String(o.sign || '').trim()
  if (sign) {
    ctx.fillStyle = 'rgba(245,239,228,0.94)'
    ctx.fillRect(0, bandY + bandH, TW, TH - bandY - bandH)
    ctx.fillStyle = C.ink
    ctx.textAlign = 'left'
    ctx.textBaseline = 'middle'
    fit(ctx, sign, v * 0.86, 44 * k, '500', 20 * k)
    ctx.fillText(sign, b + 70 * k, bandY + bandH + (TH - bandY - bandH) / 2)
  }
  if (disc) priceDisc(ctx, disc.cx, disc.cy, disc.r, price, k)

  const tiles = [0, 1, 2].map((i) => {
    const [s, g] = toile(w1, TH)
    g.drawImage(cv, -Math.round(i * v), 0)
    return exportCanvas(s, k < 1)
  })
  const [f, gf] = toile(3 * v, TH)
  gf.drawImage(cv, -Math.round(b), 0)
  return { tiles, full: exportCanvas(f, k < 1), size: { w: Math.round(w1), h: Math.round(TH) } }
}

/** Collage en une image 4:5 : gabarit duo, trio ou quatuor. */
export async function collage(o: EntreeMontage, scale?: number) {
  await fonts()
  const k = scale || 1
  const cw = W * k
  const ch = H * k
  const g = 12 * k
  const [cv, ctx] = toile(cw, ch)
  ctx.fillStyle = C.white
  ctx.fillRect(0, 0, cw, ch)
  const photos = (o.photos || []).filter((p) => p && p.src)
  const imgs = await Promise.all(photos.map((p) => load(p.src)))
  const at = (i: number) => (imgs.length ? imgs[i % imgs.length] : null)
  const cut = (i: number) => (photos.length ? !!photos[i % photos.length].cut : false)
  const title = String(o.title || '').toUpperCase().trim()
  const price = String(o.price || '').trim()
  const sign = String(o.sign || '').trim()
  const tpl = o.tpl || 'trio'

  if (tpl === 'duo') {
    const bandH = 250 * k
    const cellW = (cw - 3 * g) / 2
    const cellH = ch - bandH - 3 * g
    place(ctx, at(0), g, g, cellW, cellH, cut(0))
    place(ctx, at(1), 2 * g + cellW, g, cellW, cellH, cut(1))
    ctx.fillStyle = C.ruby
    ctx.fillRect(g, ch - bandH - g, cw - 2 * g, bandH)
    ctx.fillStyle = C.white
    ctx.textAlign = 'left'
    ctx.textBaseline = 'middle'
    if (title) {
      fit(ctx, title, cw * (price ? 0.58 : 0.86), 76 * k, '500', 28 * k)
      ctx.fillText(title, 60 * k, ch - g - bandH / 2 - (sign ? 26 * k : 0))
    }
    if (sign) {
      ctx.font = `400 ${Math.round(36 * k)}px ${FONT}`
      ctx.fillText(sign, 60 * k, ch - g - bandH / 2 + 48 * k)
    }
    if (price) {
      ctx.textAlign = 'right'
      fit(ctx, price, cw * 0.3, 64 * k, '500', 26 * k)
      ctx.fillText(price, cw - 60 * k, ch - g - bandH / 2)
    }
  } else if (tpl === 'quatuor') {
    const cellW = (cw - 3 * g) / 2
    const cellH = (ch - 3 * g) / 2
    ;[
      [0, 0],
      [1, 0],
      [0, 1],
      [1, 1],
    ].forEach(([c, r], i) => place(ctx, at(i), g + c * (cellW + g), g + r * (cellH + g), cellW, cellH, cut(i)))
    const R = 210 * k
    const cx = cw / 2
    const cy = ch / 2
    ctx.beginPath()
    ctx.arc(cx, cy, R + 12 * k, 0, Math.PI * 2)
    ctx.fillStyle = C.white
    ctx.fill()
    ctx.beginPath()
    ctx.arc(cx, cy, R, 0, Math.PI * 2)
    ctx.fillStyle = C.ruby
    ctx.fill()
    ctx.fillStyle = C.white
    ctx.textAlign = 'center'
    ctx.textBaseline = 'middle'
    if (title) {
      fit(ctx, title, R * 1.7, 62 * k, '500', 24 * k)
      ctx.fillText(title, cx, cy - (price ? 30 * k : 0))
    }
    if (price) {
      fit(ctx, price, R * 1.5, 46 * k, '400', 20 * k)
      ctx.fillText(price, cx, cy + 46 * k)
    }
    if (sign) {
      ctx.font = `500 ${Math.round(32 * k)}px ${FONT}`
      const sw = ctx.measureText(sign).width + 44 * k
      ctx.fillStyle = C.white
      roundRect(ctx, cx - sw / 2, ch - 100 * k, sw, 64 * k, 10 * k)
      ctx.fill()
      ctx.fillStyle = C.ink
      ctx.fillText(sign, cx, ch - 68 * k)
    }
  } else {
    const bigW = (cw - 3 * g) * 0.6
    const smallW = cw - 3 * g - bigW
    const smallH = (ch - 3 * g) / 2
    place(ctx, at(0), g, g, bigW, ch - 2 * g, cut(0))
    place(ctx, at(1), 2 * g + bigW, g, smallW, smallH, cut(1))
    place(ctx, at(2), 2 * g + bigW, 2 * g + smallH, smallW, smallH, cut(2))
    if (title || price || sign) {
      ctx.font = `500 ${Math.round(60 * k)}px ${FONT}`
      const boxW = bigW - 70 * k
      const lines = (title ? 1 : 0) + (price || sign ? 1 : 0)
      const boxH = (lines === 2 ? 190 : 120) * k
      const bx = g + 35 * k
      const by = ch - g - 35 * k - boxH
      ctx.fillStyle = C.white
      roundRect(ctx, bx, by, boxW, boxH, 14 * k)
      ctx.fill()
      ctx.textAlign = 'left'
      ctx.textBaseline = 'middle'
      if (title) {
        ctx.fillStyle = C.ink
        fit(ctx, title, boxW - 60 * k, 60 * k, '500', 24 * k)
        ctx.fillText(title, bx + 30 * k, by + (lines === 2 ? 62 : 60) * k)
      }
      const second = [price, sign].filter(Boolean).join(' · ')
      if (second) {
        ctx.fillStyle = C.ruby
        fit(ctx, second, boxW - 60 * k, 40 * k, '500', 18 * k)
        ctx.fillText(second, bx + 30 * k, by + (lines === 2 ? 138 : 60) * k)
      }
    }
  }
  return { image: exportCanvas(cv, k < 1), size: { w: Math.round(cw), h: Math.round(ch) } }
}

// ── Carrousel bilan (DESIGN_SYSTEM.md §14, gabarits de docs/design-system/carrousel-bilan/) ──────────────────

export type GabaritBilan = 'couverture' | 'photo-titre' | 'duo-produit' | 'question-chiffre' | 'classement' | 'grand-chiffre' | 'merci'

/** Une ligne d'un classement : le chiffre, le nom, la photo (détourée de préférence). */
export interface LigneBilan {
  valeur: string
  nom: string
  photo?: number | null
}

/**
 * Une diapositive du carrousel bilan. Les photos sont désignées par leur rang dans les photos du post (0 = la n°1).
 * Les titres vont à la ligne où l'on va à la ligne ; ils rapetissent s'ils ne tiennent pas dans la largeur.
 */
export interface DiapoBilan {
  gabarit: GabaritBilan
  /** Photo et titre : le fond de l'aplat. */
  ton?: 'ruby' | 'creme'
  /** Le surtitre, en haut à gauche (qui et quoi). */
  haut?: string
  /** La ligne du bas (source et période d'un chiffre, moment d'une photo). */
  bas?: string
  titre?: string
  chiffre?: string
  unite?: string
  /** L'accroche manuscrite (Playwrite). */
  accroche?: string
  /** Couverture : l'année ; duo et produit : le mot final. */
  mot?: string
  /** Couverture : l'étiquette Abricot. */
  etiquette?: string
  /** Merci : la question posée aux clients. */
  question?: string
  photo?: number | null
  /** Photo et titre : la photo encadrée, en haut à droite. */
  encart?: number | null
  lignes?: LigneBilan[]
}

export interface ModeleBilan {
  id: GabaritBilan
  nom: string
  fond: string
  /** Les champs que le gabarit dessine, dans l'ordre de l'écran. */
  champs: (keyof DiapoBilan)[]
}

export const GABARITS_BILAN: ModeleBilan[] = [
  { id: 'couverture', nom: 'Couverture', fond: 'Crème', champs: ['haut', 'titre', 'mot', 'etiquette', 'photo'] },
  { id: 'photo-titre', nom: 'Photo et titre', fond: 'Ruby ou Crème', champs: ['ton', 'titre', 'bas', 'photo', 'encart'] },
  { id: 'duo-produit', nom: 'Duo et produit', fond: 'Noir', champs: ['haut', 'titre', 'mot', 'photo'] },
  { id: 'question-chiffre', nom: 'Question et chiffre', fond: 'Abricot', champs: ['haut', 'titre', 'chiffre', 'unite', 'accroche'] },
  { id: 'classement', nom: 'Classement', fond: 'Ruby', champs: ['haut', 'titre', 'lignes', 'bas'] },
  { id: 'grand-chiffre', nom: 'Grand chiffre', fond: 'Noir', champs: ['haut', 'chiffre', 'titre', 'bas'] },
  { id: 'merci', nom: 'Merci', fond: 'Ruby', champs: ['haut', 'titre', 'photo', 'question'] },
]

/** Une diapositive vide d'un gabarit (aucun texte d'exemple : l'écran les montre en indication). */
export const diapoVide = (gabarit: GabaritBilan): DiapoBilan =>
  gabarit === 'classement'
    ? { gabarit, lignes: [0, 1, 2].map(() => ({ valeur: '', nom: '', photo: null })) }
    : gabarit === 'photo-titre'
      ? { gabarit, ton: 'ruby', photo: null, encart: null }
      : { gabarit, photo: null }

/** La suite type d'un bilan, celle du carrousel de Halle (8 diapositives). */
export const bilanDefaut = (): DiapoBilan[] => [
  diapoVide('couverture'),
  diapoVide('photo-titre'),
  diapoVide('duo-produit'),
  diapoVide('question-chiffre'),
  diapoVide('classement'),
  diapoVide('grand-chiffre'),
  { ...diapoVide('photo-titre'), ton: 'creme' },
  diapoVide('merci'),
]

const CB = { ruby: '#8D1D2C', rubyFonce: '#6f1622', creme: '#F5EFE4', beige: '#EAE4DC', abricot: '#F2C9A0', noir: '#232220', photo: '#2b2724' }
const VANK = '"SAM Vank", "SAM Gotham", sans-serif'
const SCRIPT = '"SAM Playwrite", "SAM Gotham", cursive'
const MARGE = 64

let fontsBilanPrets: Promise<unknown> | null = null
function fontsBilan() {
  fontsBilanPrets ??= Promise.all(
    [fonts()].concat(
      (
        [
          ['SAM Vank', 'fonts/GC_Vank.ttf'],
          ['SAM Playwrite', 'fonts/PlaywriteDEVA-Regular.ttf'],
        ] as [string, string][]
      ).map(([nom, u]) => {
        try {
          const f = new FontFace(nom, `url(${ASSET}${u})`, { weight: '400' })
          document.fonts.add(f)
          return f.load().catch(() => null)
        } catch {
          return Promise.resolve(null)
        }
      }),
    ),
  )
  return fontsBilanPrets
}

/** Les illustrations au trait (masques : seul l'alpha compte) et le logo, recolorés au dessin. */
const TRAITS_BILAN = ['spirale', 'baguette', 'boisson-chaude', 'croissant', 'fleche'] as const
type TraitBilan = (typeof TRAITS_BILAN)[number]
const srcTrait = (t: TraitBilan) => `${ASSET}img/carrousel/${t}.png`
const SRC_LOGO = `${ASSET}img/logo-white.png`

interface Boite {
  x: number
  y: number
  w: number
  h: number
}

/** Le contexte d'une diapositive : l'échelle k (1 = 1080 px) et les images chargées. */
interface Planche {
  ctx: Ctx
  k: number
  photos: (HTMLImageElement | null)[]
  traits: Record<string, HTMLImageElement | null>
  logo: HTMLImageElement | null
}

const espace = (ctx: Ctx, px: number) => {
  ;(ctx as Ctx & { letterSpacing?: string }).letterSpacing = `${px}px`
}

const lignesDe = (t?: string) =>
  String(t || '')
    .split(/\n/)
    .map((x) => x.trim())
    .filter(Boolean)

/** Polygone en % de la boîte (comme un clip-path CSS). */
function polygone(ctx: Ctx, b: Boite, pts: [number, number][]) {
  ctx.beginPath()
  pts.forEach(([px, py], i) => (i ? ctx.lineTo : ctx.moveTo).call(ctx, b.x + (b.w * px) / 100, b.y + (b.h * py) / 100))
  ctx.closePath()
}

/** Rotation autour du centre d'une boîte. */
function tourne(ctx: Ctx, b: Boite, deg: number) {
  ctx.translate(b.x + b.w / 2, b.y + b.h / 2)
  ctx.rotate((deg * Math.PI) / 180)
  ctx.translate(-(b.x + b.w / 2), -(b.y + b.h / 2))
}

/** Une photo qui remplit sa boîte (cover), cadrée au centre ; sans photo, un aplat brun foncé. */
function couvre(ctx: Ctx, img: HTMLImageElement | null, b: Boite) {
  ctx.fillStyle = CB.photo
  ctx.fillRect(b.x, b.y, b.w, b.h)
  if (!img) return
  const r = Math.max(b.w / img.width, b.h / img.height)
  const dw = img.width * r
  const dh = img.height * r
  ctx.drawImage(img, b.x + (b.w - dw) / 2, b.y + (b.h - dh) / 2, dw, dh)
}

/** Un produit posé en entier dans sa boîte (contain), tourné ; une photo non détourée garde ses coins. */
function pose(ctx: Ctx, img: HTMLImageElement | null, b: Boite, deg: number) {
  if (!img) return
  const r = Math.min(b.w / img.width, b.h / img.height)
  const dw = img.width * r
  const dh = img.height * r
  ctx.save()
  tourne(ctx, b, deg)
  ctx.drawImage(img, b.x + (b.w - dw) / 2, b.y + (b.h - dh) / 2, dw, dh)
  ctx.restore()
}

/** Un masque recoloré (illustration au trait, logo), posé en entier dans sa boîte. */
function masque(p: Planche, img: HTMLImageElement | null, b: Boite, couleur: string, opacite = 1, deg = 0) {
  if (!img) return
  const r = Math.min(b.w / img.width, b.h / img.height)
  const dw = Math.max(1, Math.round(img.width * r))
  const dh = Math.max(1, Math.round(img.height * r))
  const [cv, g] = toile(dw, dh)
  g.drawImage(img, 0, 0, dw, dh)
  g.globalCompositeOperation = 'source-in'
  g.fillStyle = couleur
  g.fillRect(0, 0, dw, dh)
  const { ctx } = p
  ctx.save()
  ctx.globalAlpha = opacite
  if (deg) tourne(ctx, b, deg)
  ctx.drawImage(cv, b.x + (b.w - dw) / 2, b.y + (b.h - dh) / 2)
  ctx.restore()
}

/**
 * Des lignes posées comme en CSS : `haut` est le haut de la boîte de ligne, `lh` l'interligne (× la taille), `police`
 * la police CSS avec « {s} » à la place de la taille. La taille baisse jusqu'à ce que la plus longue ligne tienne dans
 * `maxW`. Rend la taille retenue.
 */
function lignes(ctx: Ctx, l: string[], x: number, haut: number, taille: number, lh: number, police: string, couleurs: string | string[], maxW: number, ls = 0) {
  if (!l.length) return taille
  let s = taille
  for (; s > taille * 0.3; s -= 2) {
    ctx.font = police.replace('{s}', String(s))
    espace(ctx, ls * s)
    if (Math.max(...l.map((x) => ctx.measureText(x).width)) <= maxW) break
  }
  const m = ctx.measureText('H')
  const asc = m.fontBoundingBoxAscent || s * 0.8
  const desc = m.fontBoundingBoxDescent || s * 0.2
  const L = lh * s
  ctx.textBaseline = 'alphabetic'
  l.forEach((t, i) => {
    ctx.fillStyle = Array.isArray(couleurs) ? couleurs[Math.min(i, couleurs.length - 1)] : couleurs
    ctx.fillText(t, x, haut + i * L + (L - (asc + desc)) / 2 + asc)
  })
  espace(ctx, 0)
  return s
}

/** Un bloc de Vank en capitales (titre, chiffre). */
function vank(p: Planche, texte: string | string[], x: number, haut: number, taille: number, couleurs: string | string[], lh = 0.86, maxW = W - 2 * MARGE) {
  const { ctx, k } = p
  const l = (Array.isArray(texte) ? texte : lignesDe(texte)).map((t) => t.toUpperCase())
  ctx.textAlign = 'left'
  return lignes(ctx, l, x * k, haut * k, taille * k, lh, `400 {s}px ${VANK}`, couleurs, maxW * k)
}

/** Hauteur d'un bloc de Vank de n lignes (pour poser un bloc par son bas). */
const hVank = (n: number, taille: number, lh = 0.86) => n * taille * lh

/** Surtitre (en haut) ou ligne de bas, en Gotham Medium capitales espacées, avec le compteur à droite. */
function surtitre(p: Planche, texte: string | undefined, couleur: string, ou: 'haut' | 'bas', compteur: string | null) {
  const { ctx, k } = p
  const taille = 21 * k
  const haut = ou === 'haut' ? 56 * k : (H - 52 - 21) * k
  ctx.textAlign = 'left'
  const t = String(texte || '').toUpperCase().trim()
  if (t) lignes(ctx, [t], MARGE * k, haut, taille, 1, `500 {s}px ${FONT}`, couleur, (W - 2 * MARGE - 140) * k, 0.14)
  if (compteur) {
    ctx.font = `500 ${taille}px ${FONT}`
    espace(ctx, 0.1 * taille)
    const m = ctx.measureText('H')
    const asc = m.fontBoundingBoxAscent || taille * 0.8
    const desc = m.fontBoundingBoxDescent || taille * 0.2
    ctx.textAlign = 'right'
    ctx.fillStyle = couleur
    ctx.fillText(compteur, (W - MARGE) * k, haut + (taille - (asc + desc)) / 2 + asc)
    espace(ctx, 0)
    ctx.textAlign = 'left'
  }
}

/** Coupe un texte en lignes qui tiennent dans maxW (police déjà posée). */
function coupe(ctx: Ctx, texte: string, maxW: number) {
  const mots = texte.split(/\s+/).filter(Boolean)
  const out: string[] = []
  let l = ''
  mots.forEach((m) => {
    const essai = l ? `${l} ${m}` : m
    if (l && ctx.measureText(essai).width > maxW) {
      out.push(l)
      l = m
    } else l = essai
  })
  if (l) out.push(l)
  return out
}

const photoDe = (p: Planche, i: number | null | undefined) => (i != null && i >= 0 && i < p.photos.length ? p.photos[i] : null)
const B = (x: number, y: number, w: number, h: number, k: number): Boite => ({ x: x * k, y: y * k, w: w * k, h: h * k })

type DessinBilan = (p: Planche, d: DiapoBilan, compteur: string) => void

const DESSINS: Record<GabaritBilan, DessinBilan> = {
  couverture(p, d, n) {
    const { ctx, k } = p
    ctx.fillStyle = CB.creme
    ctx.fillRect(0, 0, W * k, H * k)
    masque(p, p.traits.spirale, B(470, -40, 780, 700, k), CB.abricot)
    surtitre(p, d.haut, CB.ruby, 'haut', n)
    vank(p, d.titre || '', MARGE, 128, 250, CB.ruby)
    const ph = B(0, 560, W, 790, k)
    ctx.save()
    polygone(ctx, ph, [[0, 9], [100, 0], [100, 100], [0, 100]])
    ctx.clip()
    couvre(ctx, photoDe(p, d.photo), ph)
    ctx.restore()
    ctx.fillStyle = CB.ruby
    polygone(ctx, B(0, 1050, 600, 300, k), [[0, 14], [100, 0], [92, 100], [0, 100]])
    ctx.fill()
    if (d.mot) vank(p, d.mot, MARGE, H - 58 - hVank(1, 220), 220, CB.creme, 0.86, 470)
    const etq = String(d.etiquette || '').trim()
    if (etq) {
      const t = 40 * k
      ctx.font = `400 ${t}px ${SCRIPT}`
      const w = Math.min(ctx.measureText(etq).width + 56 * k, 560 * k)
      const h = (18 + 20) * k + t * 1.5
      const b = { x: (W - 74) * k - w, y: (H - 96) * k - h, w, h }
      ctx.save()
      tourne(ctx, b, -6)
      ctx.fillStyle = CB.abricot
      roundRect(ctx, b.x, b.y, b.w, b.h, 8 * k)
      ctx.fill()
      lignes(ctx, [etq], b.x + 28 * k, b.y + 18 * k, t, 1.5, `400 {s}px ${SCRIPT}`, CB.ruby, w - 56 * k)
      ctx.restore()
    }
  },
  'photo-titre'(p, d, n) {
    const { ctx, k } = p
    const ruby = d.ton !== 'creme'
    ctx.fillStyle = ruby ? CB.ruby : CB.creme
    ctx.fillRect(0, 0, W * k, H * k)
    couvre(ctx, photoDe(p, d.photo), B(0, 0, W, 900, k))
    const enc = photoDe(p, d.encart)
    if (d.encart != null && enc) {
      const b = B(W - 70 - 330, 70, 330, 420, k)
      ctx.save()
      tourne(ctx, b, 3)
      ctx.fillStyle = CB.creme
      ctx.fillRect(b.x, b.y, b.w, b.h)
      const i = 14 * k
      ctx.beginPath()
      ctx.rect(b.x + i, b.y + i, b.w - 2 * i, b.h - 2 * i)
      ctx.clip()
      couvre(ctx, enc, { x: b.x + i, y: b.y + i, w: b.w - 2 * i, h: b.h - 2 * i })
      ctx.restore()
    }
    ctx.fillStyle = ruby ? CB.ruby : CB.creme
    polygone(ctx, B(0, H - 560, W, 560, k), [[0, 22], [100, 4], [100, 100], [0, 100]])
    ctx.fill()
    if (ruby) masque(p, p.traits.baguette, B(W + 60 - 520, H - 40 - 470, 520, 470, k), CB.creme, 0.22)
    const l = lignesDe(d.titre)
    vank(p, l, MARGE, H - 150 - hVank(l.length, 170), 170, ruby ? CB.creme : CB.ruby)
    surtitre(p, d.bas, ruby ? CB.creme : CB.ruby, 'bas', n)
  },
  'duo-produit'(p, d, n) {
    const { ctx, k } = p
    ctx.fillStyle = CB.noir
    ctx.fillRect(0, 0, W * k, H * k)
    masque(p, p.traits.spirale, B(-330, 520, 820, 740, k), CB.abricot, 0.55)
    surtitre(p, d.haut, CB.creme, 'haut', n)
    vank(p, d.titre || '', MARGE, 128, 190, [CB.creme, CB.abricot])
    const carte = B(330, 520, W - MARGE - 330, 640, k)
    ctx.save()
    roundRect(ctx, carte.x, carte.y, carte.w, carte.h, 16 * k)
    ctx.fillStyle = CB.beige
    ctx.fill()
    ctx.clip()
    masque(p, p.traits['boisson-chaude'], B(330 + 28, 520 + 40, 300, 400, k), CB.ruby, 0.9)
    ctx.restore()
    pose(ctx, photoDe(p, d.photo), B(300, 700, 760, 420, k), -7)
    if (d.mot) vank(p, d.mot, MARGE, H - 64 - hVank(1, 200), 200, CB.creme)
  },
  'question-chiffre'(p, d, n) {
    const { ctx, k } = p
    ctx.fillStyle = CB.abricot
    ctx.fillRect(0, 0, W * k, H * k)
    masque(p, p.traits.spirale, B(440, 330, 900, 820, k), CB.ruby, 0.16)
    surtitre(p, d.haut, CB.noir, 'haut', n)
    vank(p, d.titre || '', MARGE, 132, 112, CB.noir)
    if (d.chiffre) vank(p, d.chiffre, 44, 392, 540, CB.ruby, 0.82, W - 88)
    if (d.unite) vank(p, d.unite, MARGE, 880, 128, CB.noir)
    const acc = String(d.accroche || '').trim()
    if (acc) {
      lignes(ctx, [acc], MARGE * k, (H - 150 - 69) * k, 46 * k, 1.5, `400 {s}px ${SCRIPT}`, CB.noir, (W - 2 * MARGE - 260) * k)
      masque(p, p.traits.fleche, B(W - 96 - 200, H - 96 - 196, 200, 196, k), CB.ruby, 1, 18)
    }
  },
  classement(p, d, n) {
    const { ctx, k } = p
    ctx.fillStyle = CB.ruby
    ctx.fillRect(0, 0, W * k, H * k)
    masque(p, p.traits.spirale, B(480, 730, 900, 820, k), CB.creme, 0.14)
    surtitre(p, d.haut, CB.creme, 'haut', n)
    const [t1, ...t2] = lignesDe(d.titre)
    if (t1) vank(p, [t1], MARGE, 124, 210, CB.creme, 0.84)
    if (t2.length) vank(p, t2, MARGE, 124 + 210 * 0.84, 105, CB.creme, 1)
    ;(d.lignes || []).slice(0, 3).forEach((l, i) => {
      if (!l.valeur && !l.nom && l.photo == null) return
      const top = 470 + i * 250
      const rang = B(MARGE, top + 25.5, 96, 104, k)
      ctx.save()
      tourne(ctx, rang, -4)
      ctx.fillStyle = i === 0 ? CB.creme : CB.rubyFonce
      roundRect(ctx, rang.x, rang.y, rang.w, rang.h, 8 * k)
      ctx.fill()
      ctx.textAlign = 'center'
      ctx.font = `400 ${84 * k}px ${VANK}`
      const m = ctx.measureText('1')
      ctx.fillStyle = i === 0 ? CB.ruby : CB.creme
      ctx.textBaseline = 'alphabetic'
      ctx.fillText(String(i + 1), rang.x + rang.w / 2, rang.y + rang.h / 2 + (m.actualBoundingBoxAscent - m.actualBoundingBoxDescent) / 2)
      ctx.restore()
      const x = MARGE + 96 + 34
      const maxW = i === 0 ? 560 : 640
      if (l.valeur) vank(p, l.valeur, x, top, 122, CB.creme, 0.9, maxW)
      if (l.nom) lignes(ctx, [l.nom], x * k, (top + 122 * 0.9 + 8) * k, 31 * k, 1.2, `400 {s}px ${FONT}`, CB.creme, maxW * k)
      const b = i === 0 ? B(W - 30 - 420, top - 40, 420, 230, k) : B(W - 58 - 300, top - 40, 300, 220, k)
      pose(ctx, photoDe(p, l.photo), b, [-8, 6, -5][i])
    })
    surtitre(p, d.bas, CB.creme, 'bas', null)
  },
  'grand-chiffre'(p, d, n) {
    const { ctx, k } = p
    ctx.fillStyle = CB.noir
    ctx.fillRect(0, 0, W * k, H * k)
    masque(p, p.traits.spirale, B(-120, 120, 1320, 1190, k), CB.abricot, 0.5)
    surtitre(p, d.haut, CB.creme, 'haut', n)
    if (d.chiffre) vank(p, d.chiffre, 40, 360, 400, CB.abricot, 0.82, W - 80)
    vank(p, d.titre || '', MARGE, 740, 190, CB.creme)
    surtitre(p, d.bas, CB.creme, 'bas', null)
  },
  merci(p, d, n) {
    const { ctx, k } = p
    ctx.fillStyle = CB.ruby
    ctx.fillRect(0, 0, W * k, H * k)
    masque(p, p.traits.spirale, B(560, -120, 760, 690, k), CB.creme, 0.16)
    surtitre(p, d.haut, CB.creme, 'haut', n)
    vank(p, d.titre || '', MARGE, 128, 210, CB.creme)
    const ph = B(170, 600, W - 170, 560, k)
    ctx.save()
    polygone(ctx, ph, [[0, 14], [100, 0], [100, 100], [0, 100]])
    ctx.clip()
    couvre(ctx, photoDe(p, d.photo), ph)
    ctx.restore()
    const q = String(d.question || '').trim()
    if (q) {
      const t = 44 * k
      ctx.font = `500 ${t}px ${FONT}`
      const w = (W - 40 - 120) * k
      const l = coupe(ctx, q, w - 112 * k).slice(0, 3)
      const h = (44 + 40) * k + l.length * t * 1.22
      const b = { x: 40 * k, y: (H - 96) * k - h, w, h }
      ctx.save()
      tourne(ctx, b, -3)
      ctx.fillStyle = CB.creme
      roundRect(ctx, b.x, b.y, b.w, b.h, 8 * k)
      ctx.fill()
      lignes(ctx, l, b.x + 56 * k, b.y + 44 * k, t, 1.22, `500 {s}px ${FONT}`, CB.ruby, w - 112 * k)
      ctx.restore()
    }
    if (p.logo) masque(p, p.logo, B(W - MARGE - 230, H - 40 - 230 * (121 / 708), 230, 230 * (121 / 708), k), CB.creme)
  },
}

/** Le carrousel bilan : une image 1080 × 1350 par diapositive (scale 1), dans l'ordre. */
export async function bilan(o: EntreeMontage, scale?: number) {
  await fontsBilan()
  const k = scale || 1
  const diapos = (o.diapos || []).slice(0, 10)
  const photos = o.photos || []
  const [imgs, traits, logo] = await Promise.all([
    Promise.all(photos.map((x) => (x && x.src ? load(x.src) : Promise.resolve(null)))),
    Promise.all(TRAITS_BILAN.map((t) => load(srcTrait(t)))),
    load(SRC_LOGO),
  ])
  const slices = diapos.map((d, i) => {
    const [cv, ctx] = toile(W * k, H * k)
    const p: Planche = { ctx, k, photos: imgs, traits: Object.fromEntries(TRAITS_BILAN.map((t, j) => [t, traits[j]])), logo }
    const n = diapos.length
    const dessin = DESSINS[d.gabarit] || DESSINS['photo-titre']
    // Une image seule (un post, pas un carrousel) n'a pas de compteur « 01 / 01 ».
    dessin(p, d, n > 1 ? `${String(i + 1).padStart(2, '0')} / ${String(n).padStart(2, '0')}` : '')
    return exportCanvas(cv, k < 1)
  })
  return { slices, size: { w: Math.round(W * k), h: Math.round(H * k) } }
}
