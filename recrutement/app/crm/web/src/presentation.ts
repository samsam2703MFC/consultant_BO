/**
 * Page « Présentation du point de vente proposé » du DIP (client, 31 oct. 2026 :
 * « dans l'impression du DIP rajouter une page de présentation du magasin — photo de
 * l'emplacement, photo intérieure, ou plusieurs — à récupérer dans la fiche
 * d'emplacement : visualisation extérieure, situation, visualisation intérieure »).
 *
 * Les photos vivent dans le Drive du projet (📁 Fichiers, dossier Photos), avec leur
 * « vue » (`crm_proj_vues`) posée depuis « Éditer l'emplacement ». À la génération,
 * `<section data-presentation="magasin">` — depuis la lib v18, celle de l'ANNEXE 0
 * « Présentation du projet » (client, 31 oct. 2026 : « rajouter une annexe 0 :
 * Présentation projet, avec les photos ») ; avant, une page du chapitre II du DIP — reçoit les photos de l'emplacement
 * du candidat, RÉDUITES dans le navigateur (1000 px, JPEG) et intégrées au document :
 * le PDF du serveur n'a rien à aller chercher, et le document reste léger (la limite
 * d'envoi de PHP est basse). Sans photo, la page est retirée. Mise en page en
 * tableaux et en millimètres : wkhtmltopdf (le moteur PDF de production) ne lit ni
 * flexbox ni grid.
 */
import { urlFichierProjet, type FichierProjet } from './api'

export type VuePhoto = 'exterieur' | 'situation' | 'interieur' | 'plan'
export const VUES_PHOTO: { v: VuePhoto; l: string }[] = [
  { v: 'exterieur', l: 'Visualisation extérieure' },
  { v: 'situation', l: 'Situation' },
  { v: 'interieur', l: 'Visualisation intérieure' },
  // client : « et plan d'implantation aussi » — rangé dans Plans d'implantation, imprimé pleine largeur
  { v: 'plan', l: 'Plan d’implantation' },
]
export const PRES_MAX_PAR_VUE = 2
export const PRES_MAX = 8
export type PhotoPres = { vue: VuePhoto; src: string; w: number; h: number; legende: string }
export const MARQUE_PRESENTATION = /<section data-presentation="magasin"[^>]*>[\s\S]*?<\/section>/g

const estImage = (f: FichierProjet) => /^image\//.test(f.mime) && !f.manquant
/** Une légende utile : le nom du fichier sans extension, sauf un nom d'appareil photo (IMG_2345). */
const legendeDe = (nom: string) => {
  const n = nom.replace(/\.[a-z0-9]+$/i, '').trim()
  return /^(img|dsc|dscn|pxl|photo|image|whatsapp|screenshot|capture)[\s_-]*[\d\s_-]/i.test(n) || /^\d+$/.test(n) ? '' : n
}

/** Les photos de la page, par vue (deux au plus par vue) ; à défaut d'extérieur, la photo de présentation de l'emplacement. */
export function photosDePresentation(fichiers: FichierProjet[]): { vue: VuePhoto; f: FichierProjet }[] {
  const out: { vue: VuePhoto; f: FichierProjet }[] = []
  for (const { v } of VUES_PHOTO) {
    const l = fichiers.filter((f) => f.vue === v && estImage(f)).sort((a, b) => a.at.localeCompare(b.at)).slice(0, PRES_MAX_PAR_VUE)
    if (!l.length && v === 'exterieur') {
      const pres = fichiers.find((f) => /^om:\d+:photo$/.test(f.ref) && estImage(f))
      if (pres) l.push(pres)
    }
    out.push(...l.map((f) => ({ vue: v, f })))
  }
  return out.slice(0, PRES_MAX)
}

/** Une photo du projet, réduite (1000 px au plus — 1600 pour un plan, qui doit rester lisible — JPEG) en data: ; null si illisible. */
async function reduire(opp: number, f: FichierProjet, cote = 1000): Promise<{ src: string; w: number; h: number } | null> {
  try {
    const r = await fetch(urlFichierProjet(opp, f.ref), { credentials: 'include' })
    if (!r.ok) return null
    const bmp = await createImageBitmap(await r.blob())
    const k = Math.min(1, cote / Math.max(bmp.width, bmp.height))
    const w = Math.round(bmp.width * k), h = Math.round(bmp.height * k)
    const cv = document.createElement('canvas'); cv.width = w; cv.height = h
    const ctx = cv.getContext('2d'); if (!ctx) return null
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, w, h)
    ctx.drawImage(bmp, 0, 0, w, h)
    bmp.close?.()
    return { src: cv.toDataURL('image/jpeg', cote > 1000 ? 0.8 : 0.72), w, h }
  } catch { return null }
}

export async function chargerPhotosPresentation(opp: number, fichiers: FichierProjet[]): Promise<PhotoPres[]> {
  const choix = photosDePresentation(fichiers)
  const lues = await Promise.all(choix.map(async ({ vue, f }) => { const x = await reduire(opp, f, vue === 'plan' ? 1600 : 1000); return x ? { vue, ...x, legende: legendeDe(f.nom) } : null }))
  return lues.filter((x): x is PhotoPres => !!x)
}

const esc = (s: string) => s.replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]!))
/** Largeur (mm) d'une photo dans sa case, hauteur plafonnée (une photo portrait ne mange pas la page). */
const largeur = (p: { w: number; h: number }, case_mm: number, hmax: number) => Math.round(Math.min(case_mm, (hmax * p.w) / Math.max(1, p.h)))

/**
 * La section du DIP (déjà fusionnée : titre, phrase d'introduction) complétée par
 * « Le point de vente en bref » — les informations de la fiche d'emplacement qu'il faut
 * savoir (client : « avec aussi le CA cible à maturité… toutes les infos de la fiche
 * importantes à savoir ») — puis les photos, vue par vue. `'apercu'` (Registre légal) :
 * des « — » et des cadres vides, pour valider la mise en page. Ni information ni
 * photo : la page est retirée.
 */
/** Un PDF (plan d'architecte…) → l'image de sa première page (2400 px), à recadrer ensuite. */
export async function premierePagePdf(f: File): Promise<File> {
  const pdfjs = await import('pdfjs-dist')
  pdfjs.GlobalWorkerOptions.workerSrc = (await import('pdfjs-dist/build/pdf.worker.min.mjs?url')).default
  const doc = await pdfjs.getDocument({ data: new Uint8Array(await f.arrayBuffer()) }).promise
  try {
    const page = await doc.getPage(1)
    const base = page.getViewport({ scale: 1 })
    const vp = page.getViewport({ scale: 2400 / Math.max(base.width, base.height) })
    const cv = document.createElement('canvas'); cv.width = Math.round(vp.width); cv.height = Math.round(vp.height)
    const ctx = cv.getContext('2d', { alpha: false })
    if (!ctx) throw new Error('canvas')
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, cv.width, cv.height)
    await page.render({ canvasContext: ctx, viewport: vp }).promise
    const blob = await new Promise<Blob | null>((ok) => cv.toBlob(ok, 'image/jpeg', 0.92))
    if (!blob) throw new Error('image')
    return new File([blob], f.name.replace(/\.pdf$/i, '') + '.jpg', { type: 'image/jpeg' })
  } finally { void doc.destroy() }
}

/** Les titres des vues et du bloc « en bref » dans la langue du document (textes fixes, relus). */
const VUES_NL: Record<VuePhoto, string> = { exterieur: 'Buitenaanzicht', situation: 'Ligging', interieur: 'Binnenaanzicht', plan: 'Inrichtingsplan' }
/** Les libellés de « Le point de vente en bref » en NL (même ordre que INFOS_APERCU). */
export const INFOS_NL: Record<string, string> = {
  'Adresse': 'Adres', 'Localité': 'Plaats', 'Statut de l’emplacement': 'Status van de vestigingsplaats', 'Surface': 'Oppervlakte',
  'CA cible à maturité (5e année)': 'Beoogde omzet op kruissnelheid (5e jaar)', 'Investissement global de départ': 'Globale startinvestering',
  'Ouverture visée': 'Beoogde opening', 'Zone de chalandise': 'Verzorgingsgebied',
}
export const INFOS_APERCU: [string, string][] = [['Adresse', '—'], ['Localité', '—'], ['Statut de l’emplacement', '—'], ['Surface', '—'],
  ['CA cible à maturité (5e année)', '—'], ['Investissement estimé', '—'], ['Ouverture visée', '—'], ['Zone de chalandise', '—']]
export function presentationHtml(section: string, photos: PhotoPres[] | 'apercu', infos: [string, string][] = [], lang: 'fr' | 'nl' = 'fr'): string {
  const nl = lang === 'nl'
  const parVue = (v: VuePhoto) => (photos === 'apercu' ? [] : photos.filter((p) => p.vue === v))
  const lignes = (photos === 'apercu' ? INFOS_APERCU : infos.filter(([, v]) => v.trim())).map(([l, v]): [string, string] => [nl ? INFOS_NL[l] ?? l : l, v])
  if (photos !== 'apercu' && !photos.length && !lignes.length) return ''
  const bref = lignes.length
    ? `<div style="page-break-inside:avoid;break-inside:avoid;margin:4px 0 16px"><p style="font-weight:bold;font-size:11pt;margin:0 0 6px">${nl ? 'Het verkooppunt in het kort' : 'Le point de vente en bref'}</p>`
      + `<table style="width:100%;border-collapse:collapse;font-size:10pt">${lignes.map(([l, v]) =>
        `<tr><td style="width:42%;padding:5px 8px;border-bottom:1px solid #E5E5EA;color:#555;vertical-align:top">${esc(l)}</td><td style="padding:5px 8px;border-bottom:1px solid #E5E5EA;font-weight:bold;vertical-align:top">${esc(v)}</td></tr>`).join('')}</table></div>`
    : ''
  const titre = (l: string) => `<p style="font-weight:bold;font-size:11pt;margin:0 0 6px;page-break-after:avoid;break-after:avoid">${esc(l)}</p>`
  const cadre = (l: string) => `<div style="height:62mm;border:1px dashed #B9B9BF;border-radius:3px;background:#F6F6F8;color:#8A8A90;font-size:9pt;text-align:center;line-height:62mm">${esc(l)}${nl ? ': foto van de vestigingsplaats' : ' — photo de l’emplacement'}</div>`
  const cellule = (p: PhotoPres, case_mm: number, hmax: number) =>
    `<img src="${p.src}" alt="" style="width:${largeur(p, case_mm, hmax)}mm;max-width:100%;height:auto;border-radius:3px;display:block;margin:0 auto">`
    + (p.legende ? `<div style="font-size:8.5pt;color:#666;margin-top:3px;text-align:center">${esc(p.legende)}</div>` : '')
  const blocs = VUES_PHOTO.map(({ v, l: lFr }) => {
    const l = nl ? VUES_NL[v] : lFr
    const ps = parVue(v)
    if (photos === 'apercu') return `<div style="page-break-inside:avoid;break-inside:avoid;margin:0 0 14px">${titre(l)}${cadre(l)}</div>`
    if (!ps.length) return ''
    // un plan : pleine largeur, un par ligne, plus haut (il doit se lire)
    const rangee = v === 'plan'
      ? ps.map((p) => `<tr><td style="padding:0 0 6px;text-align:center">${cellule(p, 165, ps.length > 1 ? 115 : 190)}</td></tr>`).join('')
      : ps.length === 1
      ? `<tr><td style="padding:0 0 6px;text-align:center">${cellule(ps[0], 165, 105)}</td></tr>`
      : `<tr>${ps.map((p) => `<td style="width:50%;vertical-align:top;padding:0 3mm 6px;text-align:center">${cellule(p, 80, 80)}</td>`).join('')}</tr>`
    return `<div style="page-break-inside:avoid;break-inside:avoid;margin:0 0 14px">${titre(l)}<table style="width:100%;border-collapse:collapse;table-layout:fixed">${rangee}</table></div>`
  }).join('')
  return section.replace(/<\/section>\s*$/, `<div class="dip-presentation">${bref}${blocs}</div></section>`)
}

/**
 * Page de garde du DIP (lib v41 ; client, 5 nov. 2026 : « rajouter dans la page de garde les photos
 * de l'annexe 0 (la principale) », maquette A « bandeau » retenue) : `<section data-couv="photo">`
 * reçoit la photo principale de la présentation — la vue extérieure (à défaut la photo de
 * présentation de l'emplacement, déjà mise là par `photosDePresentation`), sinon la première photo
 * qui n'est pas un plan — recadrée au format du bandeau (178 × 80 mm) dans le navigateur :
 * wkhtmltopdf ne connaît pas object-fit. Sans photo, le bandeau laisse place à un espace.
 */
export const MARQUE_COUV = /<section data-couv="photo"[^>]*>([\s\S]*?)<\/section>/g
export type PhotoCouv = { src: string; exterieur: boolean }
const COUV_RATIO = 178 / 80
export async function photoCouverture(photos: PhotoPres[]): Promise<PhotoCouv | null> {
  const p = photos.find((x) => x.vue === 'exterieur') ?? photos.find((x) => x.vue !== 'plan')
  if (!p) return null
  try {
    const img = new Image()
    await new Promise<void>((ok, ko) => { img.onload = () => ok(); img.onerror = () => ko(new Error('image')); img.src = p.src })
    const w0 = img.naturalWidth, h0 = img.naturalHeight
    let sw = w0, sh = Math.round(w0 / COUV_RATIO)
    if (sh > h0) { sh = h0; sw = Math.round(h0 * COUV_RATIO) }
    const sx = Math.round((w0 - sw) / 2), sy = Math.round((h0 - sh) / 2)
    const W = Math.min(sw, 1400), H = Math.round(W / COUV_RATIO)
    const cv = document.createElement('canvas'); cv.width = W; cv.height = H
    const ctx = cv.getContext('2d'); if (!ctx) return null
    ctx.drawImage(img, sx, sy, sw, sh, 0, 0, W, H)
    return { src: cv.toDataURL('image/jpeg', 0.82), exterieur: p.vue === 'exterieur' }
  } catch { return null }
}
/** La section de la page de garde : photo posée, sans photo un espace, `'apercu'` (Registre légal) : le cadre gris. */
export function couvertureHtml(contenu: string, photo: PhotoCouv | null | 'apercu'): string {
  if (photo === 'apercu') return contenu
  if (!photo) return '<div class="dip-couv-sans"></div>'
  const c = photo.exterieur ? contenu : contenu.replace(/<span class="dip-couv-tag">[\s\S]*?<\/span>/, '')
  return c.replace('<div class="dip-couv-photo">', `<div class="dip-couv-photo"><img src="${photo.src}" alt="">`)
}
