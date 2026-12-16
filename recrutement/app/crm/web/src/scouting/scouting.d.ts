/* Le Scouting recopié du BO est du JavaScript : sa seule face vue du CRM. */
export type ScoutingSel = {
  lat: number; lng: number; hh: number; market: number; emprise: number; ca: number; score: number
  near: { b: unknown; d: number }[]; blocked: { b: unknown; d: number }[]; commune: string
  zone?: { poly: [number, number][] } | null
}
export class Scouting {
  constructor(app: { source: 'api'; allerReglages?: () => void })
  /** L'élément racine de l'écran (ré-attaché à chaque affichage). */
  el: HTMLElement
  /** Attache l'écran (et sa carte, gardée d'un affichage à l'autre) dans `host`. */
  mount(host: HTMLElement | null): void
  state: { busy: boolean; view: string; communes: unknown[]; err: unknown; progress: string; sel: ScoutingSel | null; dossierBusyTxt?: string }
  setState(patch: Record<string, unknown>): void
  /** La fiche d'un point : zone, ménages, concurrence, CA estimé (comme un clic sur la carte). */
  evaluate(lat: number, lng: number): void
  /** La même fiche pour un polygone ([lat, lng]) : ménages, commerces, emprise, CA. */
  evaluateZone(zone: { type: string; poly: [number, number][]; centre?: [number, number] }): void
  /** La grille de population (1 km², recensement 2021). */
  loadGrid(): Promise<unknown>
  isStrong(b: unknown): boolean
  /** Le dossier d'implantation de la sélection : langue, ouverture (étude locale, avis), PDF, carte. */
  dossierLangue(l: 'fr' | 'nl'): void
  ouvrirDossier(cand: unknown): void
  dossierPdfBlob(): Promise<{ blob: Blob; nom: string; note: string }>
  carteStatique(): Promise<string>
  map?: { invalidateSize(): void; setView(c: [number, number], z: number): void } | null
}
