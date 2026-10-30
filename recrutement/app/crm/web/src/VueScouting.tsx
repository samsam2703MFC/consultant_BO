import { useEffect, useRef } from 'react'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import './scouting/scouting-bo.css'
import './scouting/scouting.css'
import { Scouting } from './scouting/scouting.js'

/* Développement → Étude de faisabilité : le Scouting du BO consultant, recopié
 * dans le CRM (client, oct. 2026 : « copie tout le module scouting dans le CRM,
 * il restera là pour toujours »). Une seule instance par session, comme dans
 * le BO : son élément racine est ré-attaché à chaque affichage, la carte
 * Leaflet n'est jamais recréée et garde sa vue, ses couches et ses popups. */
let instance: Scouting | null = null
let reglages: () => void = () => {}

/** Un point à étudier dès l'ouverture (bien d'une agence, emplacement, lien `#scouting=`). */
export type CibleScouting = { lat: number; lng: number; n: number }

export default function VueScouting({ allerReglages, cible }: { allerReglages: () => void; cible?: CibleScouting | null }) {
  const hote = useRef<HTMLDivElement>(null)
  reglages = allerReglages
  useEffect(() => {
    // le code recopié lit Leaflet sur window (le BO le chargeait à la demande)
    ;(window as unknown as { L: typeof L }).L = L
    if (!instance) instance = new Scouting({ source: 'api', allerReglages: () => reglages() })
    instance.mount(hote.current)
  }, [])
  // La fiche du point, une fois la carte et les commerces chargés (le premier
  // chargement lit neuf secteurs OpenStreetMap : on attend, deux minutes au plus).
  useEffect(() => {
    if (!cible) return
    let fini = false
    const debut = Date.now()
    const essai = () => {
      if (fini) return
      const sc = instance
      if (sc && sc.map && !sc.state.busy) {
        sc.setState({ view: 'map', reseau: false, compare: false, plan: false })
        window.setTimeout(() => { if (!sc.map) return; sc.map.setView([cible.lat, cible.lng], 14); sc.evaluate(cible.lat, cible.lng) }, 80)
        return
      }
      if (Date.now() - debut < 120_000) window.setTimeout(essai, 400)
    }
    essai()
    return () => { fini = true }
  }, [cible])
  return <div ref={hote} className="crm-scout" />
}
