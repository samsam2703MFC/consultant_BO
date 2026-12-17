import { addDays, d2, datesPeriode, finPeriode, iso, langues, media, pad, remplir } from '../../lib/franchise/store'
import type { EtatFranchise, Modele, Produit, SaisiePost } from '../../lib/franchise/store'
import { control, fill, vars } from '../../lib/franchise/visuel'
import type { ChampsVisuel, ReglagesVisuel } from '../../lib/franchise/visuel'

/**
 * La saisie d'un post de « Créer un post » (espace franchisé) et ce qu'on en tire : le visuel, le texte, le corps envoyé
 * au serveur. Partagée par le pas-à-pas (PublierView) et par le community manager de Troop (AssistantCM), pour que ses
 * propositions donnent exactement les posts du pas-à-pas.
 */

export interface Promo {
  id: number | string
  type?: string
  nom: string
  libelle: string
  court?: string
  du?: string | null
  au?: string | null
  portee?: string
  mention?: string
  mentionNl?: string
}
export interface Formule {
  nom: string
  court?: string
  libelle: string
  choix?: string[]
  mention?: string
  mentionNl?: string
}
export interface Offres {
  promotions?: Promo[]
  formules?: Formule[]
  erreur?: string
}
export type OffreActive = ((Promo & { genre: 'promotion' }) | (Formule & { genre: 'formule'; id?: undefined; du?: undefined; au?: undefined })) & { produit: string }
export type Etape = 'modele' | 'offre' | 'texte' | 'visuel' | 'pub'
export type Format = 'post' | 'story' | 'post_story'
export type Langue = string

export interface Saisie {
  tpl: string | null
  filter: 'promo' | 'all'
  q: string
  product: string | null
  discount: number
  offer: string
  promoPrice: string
  from: string
  to: string
  free: string
  photo: string | null
  fb: boolean
  ig: boolean
  date: string
  time: string
  lang: Langue
  link: string
  /** La photo : null = la photo détourée du webshop (sinon celle avec son fond), puis l'illustration du catalogue. */
  pmode: 'mine' | 'illus' | 'webshop' | null
  pv: 'fb' | 'story'
  tel: boolean
  format: Format
  rec: string
  /** La dernière date d'une série (« entre le … et le … ») ; vide : la fin du mois en cours. */
  au: string
  wz: Etape
  apiOffre: OffreActive | null
  /** Réglages du visuel par-dessus celui du modèle ; textes par langue ; zoom et cadrage de la photo. */
  vo: Partial<ReglagesVisuel>
  vt: Record<string, Partial<ReglagesVisuel>>
  adj: { zoom?: number; x?: number; y?: number }
}

export const param = (k: string) => new URLSearchParams(window.location.search).get(k)
export const estFixe = (t: Modele | null | undefined) => t?.visual?.style === 'fixe'
export const aPromo = (t: Modele) => (t.promo?.kind || 'aucune') !== 'aucune'

/** Le premier créneau permis par les règles du réseau. */
export function premierCreneau(e: EtatFranchise): { date: string; time: string } {
  const r = e.rules
  const start = new Date(Date.now() + r.delaiMinHeures * 3600000 + 5 * 60000)
  for (let i = 0; i <= r.horizonJours; i++) {
    const d = new Date(start)
    d.setDate(start.getDate() + i)
    if (!(r.jours || []).includes(d.getDay())) continue
    let t = i === 0 ? `${pad(d.getHours())}:${pad((Math.ceil(d.getMinutes() / 15) * 15) % 60)}` : ''
    if (i === 0 && d.getMinutes() > 45) t = `${pad(d.getHours() + 1)}:00`
    if (!t || t < r.heureMin) t = r.heureMin < '09:00' && r.heureMax >= '09:00' ? '09:00' : r.heureMin
    if (t > r.heureMax) continue
    return { date: iso(d), time: t }
  }
  return { date: iso(start), time: r.heureMin }
}

/** Un jour choisi (calendrier « + », kit du mois) : ce jour-là, s'il est dans les règles du réseau. */
export function creneauDuJour(e: EtatFranchise, jour: string | null) {
  const r = e.rules
  const slot = premierCreneau(e)
  if (/^\d{4}-\d{2}-\d{2}$/.test(jour || '') && String(jour) > slot.date && String(jour) <= addDays(e.today, r.horizonJours) && (r.jours || []).includes(d2(String(jour)).getDay()))
    return { date: String(jour), time: r.heureMin < '09:00' && r.heureMax >= '09:00' ? '09:00' : r.heureMin }
  return slot
}

/** Les champs d'un modèle choisi (changer de modèle repart de lui). */
export function pourModele(t: Modele, e: EtatFranchise): Partial<Saisie> {
  const p = t.promo || {}
  const r = e.rules
  return {
    tpl: t.id,
    product: null,
    apiOffre: null,
    format: 'post',
    rec: 'une',
    discount: p.kind === 'remise' ? Math.min(Number(p.max), Number(r.remiseMax), Math.max(Number(p.min), 20)) : 0,
    offer: p.kind === 'offre' ? (p.offres || [])[0] || '' : '',
    promoPrice: '',
    free: '',
    photo: null,
    pmode: null,
    vo: {},
    vt: {},
    adj: {},
    link: t.link ? 'modele' : 'aucun',
    fb: !!(t.fb && r.fb && e.shop.fb === 'connected'),
    // Instagram est retiré de l'espace boutique (17/12/2026) : le post de la boutique part sur sa Page seule.
    ig: false,
  }
}

export function initiale(e: EtatFranchise): Saisie {
  const filtre = param('promo') ? 'promo' : 'all'
  const slot = creneauDuJour(e, param('date'))
  const base: Saisie = {
    tpl: null,
    filter: filtre,
    q: '',
    product: null,
    discount: 0,
    offer: '',
    promoPrice: '',
    from: slot.date,
    to: addDays(slot.date, Math.min(6, e.rules.promoDureeMax - 1)),
    free: '',
    photo: null,
    fb: true,
    ig: false,
    date: slot.date,
    time: slot.time,
    lang: langues(e)[0],
    link: 'aucun',
    pmode: null,
    pv: 'fb',
    tel: false,
    format: 'post',
    rec: 'une',
    au: '',
    wz: 'modele',
    apiOffre: null,
    vo: {},
    vt: {},
    adj: {},
  }
  const voulu = param('template')
  const t = (voulu && e.templates.find((x) => x.id === voulu)) || (filtre === 'promo' && e.templates.find(aPromo)) || e.templates[0]
  return t ? { ...base, ...pourModele(t, e) } : base
}


/** Où ranger, dans les photos rapatriées, la version détourée d'une photo du webshop ('' : pas de détourage possible). */
export const detoureeCle = (src: string) => `detouree:${src}`

/**
 * La façon dont la photo du post est prise : la sienne, la photo du webshop détourée (par défaut, 04/12/2026), la même
 * avec son fond (choisie, ou quand le détourage n'est pas possible), ou l'illustration du catalogue.
 */
export function photoModeDe(t: Modele | null, s: Saisie, prod: Produit | null, ws?: Record<string, string>): 'mine' | 'detouree' | 'webshop' | 'illus' {
  if (!t) return 'illus'
  if (t.photo === 'upload' || (t.photo === 'choix' && s.pmode === 'mine')) return 'mine'
  if (s.pmode !== 'illus' && prod?.photo) return s.pmode === 'webshop' || ws?.[detoureeCle(prod.photo)] === '' ? 'webshop' : 'detouree'
  return 'illus'
}

/** Le produit choisi, et l'offre du réseau (TFBuddy) si elle vaut pour lui. */
export const produitDe = (etat: EtatFranchise, s: Saisie): Produit | null => (s.product ? (etat.catalogue.find((p) => p.id === s.product) ?? null) : null)
export const offreDe = (s: Saisie): OffreActive | null => (s.apiOffre && s.apiOffre.produit === s.product ? s.apiOffre : null)

/** Les champs que le modèle ouvre, tels que le visuel et le texte les lisent. */
export function champsDe(t: Modele | null, s: Saisie, prod: Produit | null, ao: OffreActive | null): ChampsVisuel {
  const kind = t?.promo?.kind || 'aucune'
  const aoDates = !!(ao && ao.du && ao.au)
  return {
    product: prod,
    discount: s.discount,
    offer: kind === 'offre' && ao ? ao.court || ao.nom : s.offer,
    promoPrice: s.promoPrice,
    from: t?.period ? (aoDates ? String(ao?.du) : s.from) : '',
    to: t?.period ? (aoDates ? String(ao?.au) : s.to) : '',
    free: s.free,
    photo: s.photo,
  }
}

/**
 * Le visuel : celui du modèle (avec les champs saisis), l'offre du réseau, puis les réglages du franchisé. `ws` : les
 * photos du webshop déjà rapatriées (adresse → data:).
 */
export function reglagesDe(etat: EtatFranchise, t: Modele | null, s: Saisie, ws: Record<string, string>, L: string): ReglagesVisuel | null {
  if (!t) return null
  const prod = produitDe(etat, s)
  const ao = offreDe(s)
  const fields = champsDe(t, s, prod, ao)
  const mode = photoModeDe(t, s, prod, ws)
  const wsSrc = prod?.photo || ''
  const persoOn = etat.rules.persoVisuel !== false && !estFixe(t)
  const vueStory = s.format === 'story' || (s.format === 'post_story' && s.pv === 'story')
  // Détourée : tant qu'elle n'est pas arrivée, la photo avec son fond tient sa place.
  const det = mode === 'detouree' ? ws[detoureeCle(wsSrc)] || '' : ''
  const photoSrc = det || (mode === 'webshop' || mode === 'detouree' ? ws[wsSrc] || '' : mode === 'illus' ? media(prod?.img) : s.photo || '')
  let c = control(t, { ...fields, photo: mode === 'mine' ? s.photo : null }, L)
  c = { ...c, photos: photoSrc ? [{ src: photoSrc, cut: mode === 'illus' || !!det, detouree: !!det, name: prod?.name || 'Photo de la boutique', ...s.adj }] : [] }
  if (ao) c = { ...c, showPromo: true, promo: ao.court || ao.nom, promoSub: ao.court ? ao.nom : '' }
  const v: ReglagesVisuel = { format: 'carre', fondu: 60, ...c, ...(persoOn ? s.vo : {}), ...(persoOn ? s.vt[L] || {} : {}) }
  if (vueStory) v.format = 'story'
  return {
    ...v,
    showPrice: v.showPrice && !!String(v.price || '').trim(),
    showPromo: v.showPromo && !!String(v.promo || '').trim(),
    showTitle: v.showTitle && !!String(v.title || '').trim(),
    showPhrase: v.showPhrase && !!String(v.phrase || '').trim(),
  }
}

/** Ce qui part au serveur (`POST /franchise/posts`), sans le visuel (dessiné à l'envoi). */
export function corpsDe(etat: EtatFranchise, t: Modele | null, s: Saisie): SaisiePost {
  const prod = produitDe(etat, s)
  const ao = offreDe(s)
  return {
    template: s.tpl,
    product: s.product,
    discount: s.discount,
    offer: s.offer,
    promoPrice: s.promoPrice,
    from: s.from,
    to: s.to,
    free: s.free.trim(),
    photo: photoModeDe(t, s, prod) === 'mine' ? s.photo : null,
    link: s.link || 'aucun',
    fb: s.fb,
    ig: s.ig,
    date: s.date,
    time: s.time,
    // Promotion ou formule de TFBuddy : le serveur la relit (jamais prise telle quelle).
    offre: ao ? (ao.genre === 'formule' ? { genre: 'formule', nom: ao.nom } : { genre: 'promotion', id: ao.id, nom: ao.nom, du: ao.du, au: ao.au }) : null,
    format: s.format || 'post',
    recurrence: s.rec && s.rec !== 'une' ? { freq: s.rec, n: datesPeriode(s.date, s.rec, finPeriode(etat, s.date, s.au, ao?.au)).length } : null,
  }
}

/** Le texte du post dans une langue : celui du modèle, puis l'offre du réseau avant la ligne du lien (comme le serveur). */
export function texteDe(etat: EtatFranchise, t: Modele, s: Saisie, l: string): string {
  const ao = offreDe(s)
  const ajoute = (txt: string, bloc?: string) => {
    const x = String(txt || '')
    const b = String(bloc || '').trim()
    if (!b || x.includes(b)) return x
    const i = x.search(/\n\{lien\}\s*$/)
    return i >= 0 ? `${x.slice(0, i)}\n${b}${x.slice(i)}` : `${x.trim() ? `${x.replace(/\s+$/, '')}\n` : ''}${b}`
  }
  const brut = l === 'nl' ? t.textNl || t.text : t.text
  const x = fill(brut, vars(t, champsDe(t, s, produitDe(etat, s), ao), l))
  if (!ao) return x
  return l === 'nl' ? (t.textNl ? ajoute(x, ao.mentionNl) : x) : ajoute(ajoute(x, ao.libelle), ao.mention)
}

/** Le texte tel qu'il sera publié, dans les langues de la boutique. */
export const texteComplet = (etat: EtatFranchise, t: Modele, s: Saisie) =>
  langues(etat)
    .map((l) => remplir(etat, texteDe(etat, t, s, l), l))
    .filter((x) => x.trim())
    .join('\n\n— — —\n\n')
