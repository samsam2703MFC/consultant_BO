import { useEffect, useRef } from 'react'

/* Chargement unique de l'API Google Maps JS (bibliothèque Places). */
let mapsPromise: Promise<any> | null = null
export function loadGoogleMaps(key: string): Promise<any> {
  const w = window as any
  if (w.google?.maps?.places) return Promise.resolve(w.google)
  if (mapsPromise) return mapsPromise
  mapsPromise = new Promise((resolve, reject) => {
    const s = document.createElement('script')
    s.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(key)}&libraries=places&language=fr&region=BE&loading=async`
    s.async = true
    s.onload = () => resolve((window as any).google)
    s.onerror = () => { mapsPromise = null; reject(new Error('maps_load_failed')) }
    document.head.appendChild(s)
  })
  return mapsPromise
}

/** Champ adresse : autocomplétion Google Places si une clé Maps est fournie, sinon input simple. */
export default function AddressAutocomplete({ value, onChange, apiKey, placeholder, style, inputRef }: {
  value: string; onChange: (v: string) => void; apiKey?: string; placeholder?: string
  style?: React.CSSProperties; inputRef?: React.RefObject<HTMLInputElement>
}) {
  const localRef = useRef<HTMLInputElement>(null)
  const ref = inputRef ?? localRef
  const acRef = useRef<any>(null)
  const onChangeRef = useRef(onChange); onChangeRef.current = onChange

  useEffect(() => {
    if (!apiKey || !ref.current || acRef.current) return
    let cancelled = false
    loadGoogleMaps(apiKey).then((g) => {
      if (cancelled || !ref.current || acRef.current || !g?.maps?.places?.Autocomplete) return
      const ac = new g.maps.places.Autocomplete(ref.current, {
        fields: ['formatted_address', 'name'],
        componentRestrictions: { country: ['be', 'fr', 'lu'] },
      })
      ac.addListener('place_changed', () => {
        const p = ac.getPlace()
        const addr = (p && (p.formatted_address || p.name)) || (ref.current ? ref.current.value : '')
        onChangeRef.current(addr)
      })
      acRef.current = ac
    }).catch(() => { /* clé invalide / réseau : on garde la saisie manuelle */ })
    return () => { cancelled = true }
  }, [apiKey, ref])

  return <input ref={ref} value={value} onChange={(e) => onChange(e.target.value)} placeholder={placeholder} style={style} autoComplete="off" />
}
