/* Le Scouting (Étude de faisabilité) en arrière-plan, pour la fiche d'un emplacement (client,
 * 1er nov. 2026 : « générer via le Scouting une réponse rapide du potentiel de chiffre d'affaires,
 * créer une étude de potentiel sur les codes postaux validés et enregistrer le PDF dans la
 * pré-étude »). UNE instance par session, partagée avec l'écran Étude de faisabilité : si l'écran
 * n'est pas affiché, elle vit dans un hôte invisible (la carte Leaflet exige une taille) et
 * l'écran la reprend tel quel à son prochain affichage. Rien n'est recalculé ici : le modèle
 * est celui du Scouting (`evaluateZone`, `dossierPdfBlob`). */
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import './scouting/scouting-bo.css'
import './scouting/scouting.css'
import { Scouting } from './scouting/scouting.js'

let instance: Scouting | null = null
let reglages: () => void = () => {}
let hote: HTMLDivElement | null = null

/** L'instance de la session (créée au premier appel). */
export function scoutingInstance(allerReglages?: () => void): Scouting {
  if (allerReglages) reglages = allerReglages
  ;(window as unknown as { L: typeof L }).L = L
  if (!instance) instance = new Scouting({ source: 'api', allerReglages: () => reglages() })
  return instance
}

/** TVA des produits de boulangerie (Belgique) : le Scouting compte en TTC, la fiche en HT. */
export const TVA_BOULANGERIE = 0.06

export type Estimation = { caTtc: number; caHt: number; score: number; hh: number; marche: number; emprise: number; n: number; forts: number; bloque: number; commune: string; codes: number }

/** Attend que le Scouting ait chargé communes, commerces et grille de population. */
export async function scoutingPret(onProgress?: (t: string) => void, maxMs = 240_000): Promise<Scouting> {
  const sc = scoutingInstance()
  if (!sc.el.isConnected) {
    if (!hote) {
      hote = document.createElement('div')
      hote.setAttribute('aria-hidden', 'true')
      hote.style.cssText = 'position:fixed;left:-20000px;top:0;width:1200px;height:800px;display:flex;pointer-events:none;visibility:hidden'
      document.body.appendChild(hote)
    }
    sc.mount(hote)
  }
  const debut = Date.now()
  while (sc.state.busy || !sc.state.communes.length) {
    if (sc.state.err && !sc.state.busy) throw new Error(String(sc.state.err))
    onProgress?.(String(sc.state.progress || 'Chargement du Scouting…'))
    if (Date.now() - debut > maxMs) throw new Error('le Scouting ne répond pas (délai dépassé)')
    await new Promise((r) => setTimeout(r, 400))
  }
  onProgress?.('Population du recensement…')
  await sc.loadGrid()
  return sc
}

/** Ce que le Scouting a calculé pour la zone étudiée (null si autre chose est sélectionné). */
export function lireEstimation(sc: Scouting, codes: number): Estimation | null {
  const x = sc.state.sel
  if (!x || (codes > 0 && !x.zone)) return null
  return {
    caTtc: x.ca, caHt: x.ca / (1 + TVA_BOULANGERIE), score: x.score, hh: x.hh, marche: x.market, emprise: x.emprise,
    n: x.near.length, forts: x.near.filter((o: { b: unknown }) => sc.isStrong(o.b)).length, bloque: x.blocked.length,
    commune: x.commune, codes,
  }
}

/** Étudie une zone (anneau [lat, lng]) : la même évaluation qu'un polygone dessiné dans le Scouting. */
export function estimerZone(sc: Scouting, poly: [number, number][], centre: [number, number] | null, codes: number): Estimation | null {
  sc.evaluateZone({ type: 'polygone', poly, ...(centre ? { centre } : {}) })
  return lireEstimation(sc, codes)
}

/** Le dossier PDF du Scouting pour la zone étudiée, dans la langue choisie. */
export async function pdfZone(sc: Scouting, lang: 'fr' | 'nl', onProgress?: (t: string) => void): Promise<{ blob: Blob; nom: string; note: string }> {
  sc.dossierLangue(lang)
  sc.ouvrirDossier(null)
  const t = window.setInterval(() => { const m = sc.state.dossierBusyTxt; if (m) onProgress?.(String(m)) }, 300)
  try {
    const r = await sc.dossierPdfBlob()
    return { blob: r.blob, nom: r.nom, note: r.note }
  } finally {
    window.clearInterval(t)
    sc.setState({ dossier: false })
  }
}

/** L'image de la carte du dossier (zone, concurrents) : la même que dans le PDF. */
export function carteZone(sc: Scouting): Promise<string> { return sc.carteStatique() }

/** La zone de chalandise (codes postaux) étudiée par le Scouting ; sans zone, le rayon autour du lieu. */
export async function etudierZone(cps: string[], centre: [number, number] | null, onProgress?: (t: string) => void): Promise<{ sc: Scouting; est: Estimation; poly: [number, number][] }> {
  const { chargerContours, contourZone } = await import('./contoursCp')
  let poly: [number, number][] = []
  if (cps.length) {
    onProgress?.('Contours des codes postaux…')
    const set = new Set(cps)
    poly = contourZone((await chargerContours()).filter((c) => set.has(c.cp)))
  }
  if (poly.length < 3 && !centre) throw new Error('ni zone de chalandise ni position du lieu')
  const sc = await scoutingPret(onProgress)
  onProgress?.('Calcul du potentiel…')
  let est: Estimation | null
  if (poly.length >= 3) est = estimerZone(sc, poly, centre, cps.length)
  else { sc.evaluate((centre as [number, number])[0], (centre as [number, number])[1]); est = lireEstimation(sc, 0) }
  if (!est) throw new Error('le Scouting n’a rien rendu pour cette zone')
  return { sc, est, poly }
}
