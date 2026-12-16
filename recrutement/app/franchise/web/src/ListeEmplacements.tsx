// Liste « Emplacement souhaité » du formulaire, au design system de la landing
// (16/12/2026, Sam : « la listbox ne rend pas bien »). Remplace le <select>
// natif : un bouton, puis une carte blanche qui s'ouvre dessous. La valeur
// envoyée reste le nom exact de l'emplacement (champ caché `zone`) : le
// serveur la compare telle quelle à sa liste.
import { useEffect, useRef, useState } from 'react'

type Zone = { name: string; meta: string }
type L_ = (key: string, fr: string) => string

/** Nom lisible : sans « L'Atelier By » ni ville répétée.
 *  « Vlaams-Brabant — L'Atelier By — Vlaams-Brabant » → « Vlaams-Brabant ». */
export function libelleLieu(nom: string): string {
  const vus = new Set<string>()
  const parts = nom.split(/\s+[—–-]\s+/).map((p) => p.trim()).filter((p) => {
    const k = p.toLowerCase().replace(/[’']/g, "'")
    if (!k || /^l'atelier\s*by$/.test(k) || vus.has(k)) return false
    vus.add(k)
    return true
  })
  return parts.join(' — ') || nom
}

const Chevron = () => <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.9} strokeLinecap="round" strokeLinejoin="round"><path d="m6 9 6 6 6-6" /></svg>
const Check = () => <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round"><path d="M5 12l5 5 9-10" /></svg>
const Pin = () => <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.6} strokeLinecap="round" strokeLinejoin="round"><path d="M21 10c0 7-9 12-9 12s-9-5-9-12a9 9 0 0 1 18 0z" /><circle cx="12" cy="10" r="3" /></svg>

export function ListeEmplacements({ L, zones, valeur, onChange, propre }: { L: L_; zones: Zone[]; valeur: string; onChange: (v: string) => void; propre: string }) {
  const [ouvert, setOuvert] = useState(false)
  const [actif, setActif] = useState(0)
  const boite = useRef<HTMLDivElement>(null)
  const opts: { v: string; t: string; s?: string; own?: boolean }[] = [
    ...zones.map((z) => ({ v: z.name, t: libelleLieu(z.name), s: z.meta || undefined })),
    { v: propre, t: L('form.zone.own', "L'emplacement de mon choix"), s: L('form.zone.own.s', 'Dites-nous la commune qui vous intéresse'), own: true },
  ]
  const choisi = opts.find((o) => o.v === valeur)

  useEffect(() => {
    if (!ouvert) return
    const dehors = (e: MouseEvent) => { if (boite.current && !boite.current.contains(e.target as Node)) setOuvert(false) }
    document.addEventListener('mousedown', dehors)
    return () => document.removeEventListener('mousedown', dehors)
  }, [ouvert])

  const ouvrir = () => { setActif(Math.max(0, opts.findIndex((o) => o.v === valeur))); setOuvert(true) }
  const prendre = (v: string) => { onChange(v); setOuvert(false) }
  const clavier = (e: React.KeyboardEvent) => {
    if (!ouvert) {
      if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(e.key)) { e.preventDefault(); ouvrir() }
      return
    }
    if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); setOuvert(false) }
    else if (e.key === 'ArrowDown') { e.preventDefault(); setActif((i) => Math.min(opts.length - 1, i + 1)) }
    else if (e.key === 'ArrowUp') { e.preventDefault(); setActif((i) => Math.max(0, i - 1)) }
    else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); prendre(opts[actif].v) }
    else if (e.key === 'Tab') setOuvert(false)
  }

  return (
    <div className="fo-lb" ref={boite}>
      <input type="hidden" name="zone" value={valeur} />
      <button type="button" className={ouvert ? 'fo-lb-btn on' : 'fo-lb-btn'} aria-haspopup="listbox" aria-expanded={ouvert}
        aria-label={L('form.zone', 'Emplacement souhaité')} onClick={() => (ouvert ? setOuvert(false) : ouvrir())} onKeyDown={clavier}>
        <span className="ic"><Pin /></span>
        {choisi
          ? <span className="txt"><span className="t">{choisi.t}</span>{choisi.s && <span className="s">{choisi.s}</span>}</span>
          : <span className="txt ph">{L('form.zone.ph', 'Choisissez un emplacement…')}</span>}
        <span className="chev"><Chevron /></span>
      </button>
      {ouvert && (
        <div className="fo-lb-pop" role="listbox" aria-label={L('form.zone', 'Emplacement souhaité')}>
          {zones.length > 0 && <div className="fo-kick fo-lb-grp">{L('form.zone.group', 'Emplacements disponibles')}</div>}
          {opts.map((o, i) => (
            <div key={o.v} role="option" aria-selected={o.v === valeur}
              className={'fo-lb-opt' + (i === actif ? ' actif' : '') + (o.v === valeur ? ' sel' : '') + (o.own ? ' own' : '')}
              onMouseEnter={() => setActif(i)} onMouseDown={(e) => e.preventDefault()} onClick={() => prendre(o.v)}>
              <span className="txt"><span className="t">{o.t}</span>{o.s && <span className="s">{o.s}</span>}</span>
              <span className="ok">{o.v === valeur && <Check />}</span>
            </div>
          ))}
        </div>
      )}
    </div>
  )
}
