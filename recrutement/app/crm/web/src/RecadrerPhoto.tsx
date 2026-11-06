/**
 * Recadrer et réduire une photo AVANT de la déposer (client, 31 oct. 2026 : « faire un
 * cropping pour avoir le bon format à l'import de la photo, plus un resize, pour que la
 * photo ne soit pas trop grosse »). Le cadre a le format choisi (paysage 3:2 par défaut,
 * 4:3, carré, portrait 3:4) ; on déplace la photo (souris, doigt) et on zoome (curseur,
 * molette). Sortie : un JPEG de 1600 px au plus sur le grand côté (qualité 0,85) — une
 * photo de téléphone de 4 à 8 Mo en fait 200 à 400 Ko. Jamais agrandie.
 * Utilisée par « Éditer l'emplacement » → Présentation du point de vente (DIP).
 * Échap ferme cette fenêtre seule (z-index 270, au-dessus de la fiche d'emplacement).
 */
import { useEffect, useMemo, useRef, useState } from 'react'
import { createPortal } from 'react-dom'

const ACCENT = '#8D1D2C'
const MUT = '#7A736A'
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"
export type FormatPhoto = '3:2' | '4:3' | '1:1' | '3:4' | 'libre'
const FORMATS: { k: FormatPhoto; r: number; l: string }[] = [
  { k: '3:2', r: 3 / 2, l: 'Paysage 3:2' },
  { k: '4:3', r: 4 / 3, l: '4:3' },
  { k: '1:1', r: 1, l: 'Carré' },
  { k: '3:4', r: 3 / 4, l: 'Portrait 3:4' },
  // un plan : rien n'est coupé d'office (le zoom recadre si besoin)
  { k: 'libre', r: 0, l: 'Format d’origine' },
]
const COTE_MAX = 1600
const Z_MAX = 4

export default function RecadrerPhoto({ fichier, titre, format: formatInitial = '3:2', position, onValider, onAnnuler, zIndex = 270, coteMax = COTE_MAX }: {
  fichier: File
  titre: string
  format?: FormatPhoto
  /** « Photo 2 sur 3 » quand plusieurs photos ont été choisies d'un coup. */
  position?: string
  onValider: (f: File) => void
  onAnnuler: () => void
  zIndex?: number
  /** Grand côté de la sortie (1600 px ; un plan : 2000, il doit rester lisible). */
  coteMax?: number
}) {
  const [img, setImg] = useState<HTMLImageElement | null>(null)
  const [erreur, setErreur] = useState('')
  const [format, setFormat] = useState<FormatPhoto>(formatInitial)
  const [zoom, setZoom] = useState(1)
  const [dx, setDx] = useState(0)
  const [dy, setDy] = useState(0)
  const [occupe, setOccupe] = useState(false)
  const url = useMemo(() => URL.createObjectURL(fichier), [fichier])
  useEffect(() => {
    setImg(null); setErreur(''); setZoom(1); setDx(0); setDy(0); setFormat(formatInitial)
    const i = new Image()
    i.onload = () => setImg(i)
    i.onerror = () => setErreur('Cette image ne peut pas être lue (format non reconnu).')
    i.src = url
    return () => URL.revokeObjectURL(url)
  }, [url])   // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => {
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); onAnnuler() } }
    window.addEventListener('keydown', k, true)
    return () => window.removeEventListener('keydown', k, true)
  }, [onAnnuler])

  // Le cadre : sa largeur suit l'écran, sa hauteur le format.
  const [largeurEcran, setLargeurEcran] = useState(() => window.innerWidth)
  useEffect(() => { const f = () => setLargeurEcran(window.innerWidth); window.addEventListener('resize', f); return () => window.removeEventListener('resize', f) }, [])
  const iw = img?.naturalWidth ?? 1, ih = img?.naturalHeight ?? 1
  const r = format === 'libre' ? (img ? iw / ih : 3 / 2) : FORMATS.find((f) => f.k === format)!.r
  const W = Math.min(560, largeurEcran - 64, r >= 1 ? 560 : 420 * r)
  const H = W / r
  const s0 = Math.max(W / iw, H / ih)          // la photo couvre le cadre à zoom 1
  const s = s0 * zoom
  const dw = iw * s, dh = ih * s
  const borne = (v: number, max: number) => Math.max(-max, Math.min(max, v))
  const ox = borne(dx, (dw - W) / 2), oy = borne(dy, (dh - H) / 2)
  const gauche = W / 2 - dw / 2 + ox, haut = H / 2 - dh / 2 + oy
  // Ce que le cadre garde, en pixels de la photo d'origine, et la taille de sortie.
  const sw = W / s, sh = H / s
  const long = Math.min(coteMax, Math.round(Math.max(sw, sh)))
  const outW = Math.round(r >= 1 ? long : long * r), outH = Math.round(outW / r)

  const changerFormat = (k: FormatPhoto) => { setFormat(k); setZoom(1); setDx(0); setDy(0) }
  const glisse = useRef<{ x: number; y: number; dx: number; dy: number } | null>(null)
  const valider = async () => {
    if (!img) return
    setOccupe(true)
    const cv = document.createElement('canvas'); cv.width = outW; cv.height = outH
    const ctx = cv.getContext('2d')
    if (!ctx) { setOccupe(false); setErreur('Recadrage impossible sur ce navigateur.'); return }
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, outW, outH)
    ctx.imageSmoothingQuality = 'high'
    ctx.drawImage(img, -gauche / s, -haut / s, sw, sh, 0, 0, outW, outH)
    const blob = await new Promise<Blob | null>((ok) => cv.toBlob(ok, 'image/jpeg', 0.85))
    setOccupe(false)
    if (!blob) { setErreur('Recadrage impossible.'); return }
    const nom = fichier.name.replace(/\.[a-z0-9]+$/i, '') + '.jpg'
    onValider(new File([blob], nom, { type: 'image/jpeg' }))
  }
  const mo = (n: number) => (n >= 1048576 ? `${(n / 1048576).toFixed(1).replace('.', ',')} Mo` : `${Math.max(1, Math.round(n / 1024))} Ko`)

  // Rendue dans <body> : ouverte depuis la fiche d'un emplacement, elle passerait sous les calques de sa carte (Leaflet).
  return createPortal(
    <div className="crm-plein-fond" onClick={onAnnuler} style={{ position: 'fixed', inset: 0, zIndex, background: 'rgba(0,0,0,.45)', display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16, fontFamily: FONT }}>
      <div onClick={(e) => e.stopPropagation()} style={{ background: '#fff', borderRadius: 12, padding: 18, width: W + 36, maxWidth: '100%', boxSizing: 'border-box', display: 'flex', flexDirection: 'column', gap: 12, boxShadow: '0 20px 60px rgba(0,0,0,.25)' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
          <span style={{ flex: 1, minWidth: 0 }}>
            <span style={{ display: 'block', fontSize: 15, fontWeight: 400 }}>Recadrer — {titre}</span>
            <span style={{ display: 'block', fontSize: 12, color: MUT, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{position ? `${position} · ` : ''}{fichier.name} · {mo(fichier.size)}{img ? ` · ${iw} × ${ih} px` : ''}</span>
          </span>
          <button type="button" onClick={onAnnuler} aria-label="Fermer" style={{ width: 28, height: 28, border: 'none', borderRadius: 8, background: '#EDE7DE', cursor: 'pointer' }}>✕</button>
        </div>
        <div role="group" aria-label="Format" style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
          {FORMATS.map((f) => (
            <button key={f.k} type="button" aria-pressed={format === f.k} onClick={() => changerFormat(f.k)}
              style={{ border: 'none', borderRadius: 8, padding: '6px 10px', fontSize: 12.5, fontWeight: 400, fontFamily: FONT, cursor: 'pointer', background: format === f.k ? ACCENT : '#EDE7DE', color: format === f.k ? '#fff' : '#1C1A17' }}>{f.l}</button>
          ))}
        </div>
        <div title="Glisser pour cadrer · molette ou curseur pour zoomer"
          onPointerDown={(e) => { if (!img) return; (e.currentTarget as HTMLElement).setPointerCapture(e.pointerId); glisse.current = { x: e.clientX, y: e.clientY, dx: ox, dy: oy } }}
          onPointerMove={(e) => { const g = glisse.current; if (!g) return; setDx(g.dx + e.clientX - g.x); setDy(g.dy + e.clientY - g.y) }}
          onPointerUp={() => { glisse.current = null }} onPointerCancel={() => { glisse.current = null }}
          onWheel={(e) => { if (!img) return; setZoom((z) => Math.max(1, Math.min(Z_MAX, z * (e.deltaY < 0 ? 1.08 : 1 / 1.08)))) }}
          style={{ position: 'relative', width: W, height: H, maxWidth: '100%', overflow: 'hidden', borderRadius: 8, background: '#EDE7DE', alignSelf: 'center', cursor: img ? 'grab' : 'default', touchAction: 'none', userSelect: 'none' }}>
          {img && <img src={url} alt="" draggable={false} style={{ position: 'absolute', left: gauche, top: haut, width: dw, height: dh, maxWidth: 'none', pointerEvents: 'none' }} />}
          {!img && <div style={{ position: 'absolute', inset: 0, display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 12.5, color: erreur ? '#9B2C2C' : MUT, padding: 12, textAlign: 'center' }}>{erreur || 'Lecture de la photo…'}</div>}
          {img && <div aria-hidden="true" style={{ position: 'absolute', inset: 0, pointerEvents: 'none', backgroundImage: 'linear-gradient(rgba(255,255,255,.35) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.35) 1px, transparent 1px)', backgroundSize: `${W / 3}px ${H / 3}px`, backgroundPosition: '-1px -1px' }} />}
        </div>
        <label style={{ display: 'flex', alignItems: 'center', gap: 10, fontSize: 12.5, color: MUT }}>
          Zoom
          <input type="range" min={1} max={Z_MAX} step={0.01} value={zoom} onChange={(e) => setZoom(Number(e.target.value))} disabled={!img} style={{ flex: 1, accentColor: ACCENT }} aria-label="Zoom" />
          <span style={{ width: 92, flex: '0 0 auto', textAlign: 'right', fontVariantNumeric: 'tabular-nums' }} title="Taille de la photo enregistrée">{img ? `${outW} × ${outH}` : ''}</span>
        </label>
        {erreur && img && <div style={{ fontSize: 12, color: '#9B2C2C' }}>⚠ {erreur}</div>}
        <div style={{ display: 'flex', gap: 10, justifyContent: 'flex-end' }}>
          <button type="button" onClick={onAnnuler} style={{ border: 'none', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '9px 16px', fontSize: 13, fontWeight: 400, fontFamily: FONT, cursor: 'pointer' }}>Annuler</button>
          <button type="button" onClick={() => void valider()} disabled={!img || occupe}
            style={{ border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '9px 18px', fontSize: 13, fontWeight: 400, fontFamily: FONT, cursor: !img || occupe ? 'default' : 'pointer', opacity: !img || occupe ? 0.5 : 1 }}>
            {occupe ? 'Recadrage…' : 'Recadrer et ajouter'}
          </button>
        </div>
      </div>
    </div>,
    document.body,
  )
}
