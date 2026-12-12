import { useEffect, useRef } from 'react'
import { scoutingInstance } from './moteurScouting'

/* Développement → Étude de faisabilité : le Scouting du BO consultant, recopié
 * dans le CRM (client, oct. 2026 : « copie tout le module scouting dans le CRM,
 * il restera là pour toujours »). Une seule instance par session, comme dans
 * le BO : son élément racine est ré-attaché à chaque affichage, la carte
 * Leaflet n'est jamais recréée et garde sa vue, ses couches et ses popups. */
// l'instance vit dans moteurScouting.ts : la fiche d'un emplacement s'en sert aussi (estimation, pré-étude)

/** Un point à étudier dès l'ouverture (bien d'une agence, emplacement, lien `#scouting=`). */
export type CibleScouting = { lat: number; lng: number; n: number }

export default function VueScouting({ allerReglages, cible }: { allerReglages: () => void; cible?: CibleScouting | null }) {
  const hote = useRef<HTMLDivElement>(null)
  const instance = scoutingInstance(allerReglages)
  useEffect(() => { instance.mount(hote.current) }, [instance])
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
