import { useEffect, useRef, useState } from 'react'
import { FORMULES, formuleDe, type Formule } from './data'

/**
 * Le choix de la formule franchisé, dans l'en-tête de la fiche (client, oct.
 * 2026 : maquette A, « seulement le choix de formule avec une explication,
 * c'est tout, pas plus de chiffres »). Une pastille à la couleur de la formule ;
 * un clic ouvre les trois formules, chacune avec son explication.
 */
export default function ChoixFormule({ valeur, onChange, desactive }: {
  valeur: Formule | null | undefined
  onChange: (f: Formule | null) => void
  desactive?: boolean
}) {
  const [ouvert, setOuvert] = useState(false)
  const boite = useRef<HTMLDivElement>(null)
  const f = formuleDe(valeur)

  // Clic dehors ou Échap : la liste se referme (Échap ne ferme pas la fiche).
  useEffect(() => {
    if (!ouvert) return
    const clic = (e: MouseEvent) => { if (boite.current && !boite.current.contains(e.target as Node)) setOuvert(false) }
    const touche = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); setOuvert(false) } }
    document.addEventListener('mousedown', clic)
    window.addEventListener('keydown', touche, true)
    return () => { document.removeEventListener('mousedown', clic); window.removeEventListener('keydown', touche, true) }
  }, [ouvert])

  const choisir = (n: Formule | null) => { setOuvert(false); if (n !== (valeur ?? null)) onChange(n) }

  return (
    <div ref={boite} style={{ position: 'relative', display: 'inline-block' }}>
      <button type="button" onClick={() => setOuvert((v) => !v)} disabled={desactive} aria-haspopup="listbox" aria-expanded={ouvert}
        title={f ? f.explication : 'Formule pas encore choisie'}
        style={{ display: 'inline-flex', alignItems: 'center', gap: 6, height: 24, boxSizing: 'border-box', border: '1px solid ' + (f ? f.couleur : 'rgba(60,60,67,.2)'), background: f ? f.fond : '#fff', color: f ? f.couleur : '#86868B', borderRadius: 6, padding: '0 9px', fontSize: '12px', fontWeight: 600, cursor: desactive ? 'default' : 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>
        {f ? <>Formule {f.n} · « {f.titre} »</> : 'Formule ?'}{!desactive && <span aria-hidden style={{ fontSize: 9 }}>▾</span>}
      </button>
      {ouvert && (
        <div role="listbox" aria-label="Formule" style={{ position: 'absolute', top: 'calc(100% + 6px)', left: 0, zIndex: 20, width: 380, maxWidth: '86vw', background: '#fff', border: '1px solid rgba(60,60,67,.16)', borderRadius: 12, boxShadow: '0 14px 34px rgba(0,0,0,.16)', padding: 6 }}>
          {FORMULES.map((x) => (
            <button key={x.n} type="button" role="option" aria-selected={valeur === x.n} onClick={() => choisir(x.n)}
              style={{ display: 'grid', gridTemplateColumns: '28px 1fr', columnGap: 9, width: '100%', textAlign: 'left', border: 'none', background: valeur === x.n ? '#F6EEEE' : 'transparent', borderRadius: 9, padding: '8px 9px', cursor: 'pointer', fontFamily: 'inherit', color: '#1D1D1F' }}>
              <span style={{ gridRow: 'span 2', width: 24, height: 24, borderRadius: 6, background: x.couleur, color: '#fff', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontWeight: 600, fontSize: '12px' }}>{x.n}</span>
              <b style={{ fontSize: '12.5px' }}>« {x.titre} »{x.nom ? ` · ${x.nom}` : ''}</b>
              <span style={{ fontSize: '11.5px', color: '#5A5A5F', lineHeight: 1.45, marginTop: 2 }}>{x.explication}</span>
            </button>
          ))}
          {valeur != null && (
            <button type="button" onClick={() => choisir(null)}
              style={{ display: 'block', width: '100%', textAlign: 'left', border: 'none', borderTop: '1px solid rgba(60,60,67,.1)', background: 'none', padding: '8px 9px 4px', marginTop: 4, cursor: 'pointer', fontFamily: 'inherit', fontSize: '12px', color: '#86868B' }}>
              Retirer la formule
            </button>
          )}
        </div>
      )}
    </div>
  )
}
