// Banc de la maquette (17/12/2026) — PAS du module : les réglages du visuel que le serveur calcule pour chaque magasin
// (banc/reglages.json, socVisReglages), dessinés par le STUDIO du siège (src/views/social/StudioVisuel.tsx), celui de
// « Créer un post » › Moi-même. Le capturer lit window.__studio[magasin].toImage().
import { createRoot } from 'react-dom/client'
import { useEffect, useState } from 'react'
import StudioVisuel from '../../../src/views/social/StudioVisuel'
import type { ControleStudio, StudioApi } from '../../../src/views/social/StudioVisuel'
import reglages from './banc/reglages.json'

declare global { interface Window { __studio: Record<string, StudioApi>; __pret: boolean } }
window.__studio = {}

const base = {
  textes: [], logo: 'auto', phraseColor: 'auto', noEdit: [], txtSel: null, texteSel: null,
  nl: { eyebrow: '', title: '', phrase: '', unit: 'Per stuk', promoSub: '' },
}

function Banc() {
  const [photo, setPhoto] = useState('')
  const [det, setDet] = useState('')
  const lire = (u: string) => fetch(u).then((r) => r.blob()).then((b) => new Promise<string>((ok) => { const f = new FileReader(); f.onload = () => ok(String(f.result)); f.readAsDataURL(b) }))
  useEffect(() => {
    void lire('./banc/buche.webp').then(setPhoto)
    void lire('./banc/buche-detouree.png').then(setDet)
  }, [])
  if (!photo || !det) return null
  return (
    <div style={{ display: 'flex', gap: 24, padding: 24 }}>
      {Object.entries(reglages as Record<string, { magasin: string; reglages: Record<string, unknown> }>).flatMap(([id, x]) => [[id, x, false], [`${id}d`, x, true]] as const).map(([id, x, cut]) => {
        const control = { ...base, ...x.reglages, photos: [{ src: cut ? det : photo, cut, name: 'Bûche Chocolat' }] } as unknown as ControleStudio
        return (
          <div key={id} style={{ width: 540 }}>
            <StudioVisuel control={control} onApi={(a) => { window.__studio[id] = a; window.__pret = Object.keys(window.__studio).length === 4 }} />
          </div>
        )
      })}
    </div>
  )
}
createRoot(document.getElementById('racine')!).render(<Banc />)
