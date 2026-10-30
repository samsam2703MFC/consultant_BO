/* Le Scouting recopié du BO est du JavaScript : sa seule face vue du CRM. */
export class Scouting {
  constructor(app: { source: 'api'; allerReglages?: () => void })
  /** Attache l'écran (et sa carte, gardée d'un affichage à l'autre) dans `host`. */
  mount(host: HTMLElement | null): void
  state: { busy: boolean; view: string }
  setState(patch: Record<string, unknown>): void
  /** La fiche d'un point : zone, ménages, concurrence, CA estimé (comme un clic sur la carte). */
  evaluate(lat: number, lng: number): void
  map?: { invalidateSize(): void; setView(c: [number, number], z: number): void } | null
}
