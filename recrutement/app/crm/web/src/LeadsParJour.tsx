import { useEffect, useMemo, useRef, useState } from 'react'
import type { Candidate } from './data'

/*
 * Leads par jour (client, 5 nov. 2026 : « dans l'Analyse, un graphique avec le nombre de leads par jour ») : une
 * barre par jour = les fiches arrivées ce jour-là (date de la demande : `createdAt`, que l'import Meta date du jour
 * du formulaire), selon les filtres de l'écran (période, localisation, campagne). « Toute la période » = les
 * 90 derniers jours (une barre par jour au-delà ne se lit plus). Survol : le jour, le nombre, et d'où ils viennent.
 */
const BORDEAUX = '#8D1D2C'
const jour = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
const lireDate = (s?: string): Date | null => {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec((s ?? '').trim())
  return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : null
}
const origineDe = (c: Candidate): string => {
  const s = (c.source ?? '').trim()
  if (/facebook/i.test(s)) return 'Facebook'
  if (/instagram/i.test(s)) return 'Instagram'
  if (/franchise|landing|site/i.test(s)) return 'Page franchise'
  if (c.manual || (c.createdBy ?? '').trim()) return 'Encodé à la main'
  return s || 'Autre'
}
const JOURS = ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.']
const MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']

export function LeadsParJour({ candidates, jours }: { candidates: Candidate[]; jours: number }) {
  const [survol, setSurvol] = useState<number | null>(null)
  const boite = useRef<HTMLDivElement>(null)
  // Dessiné à la largeur réelle (pas un viewBox étiré) : les textes gardent leur taille au téléphone.
  const [W, setW] = useState(960)
  useEffect(() => {
    const el = boite.current
    if (!el) return
    const lire = () => setW(Math.max(280, Math.round(el.clientWidth)))
    lire()
    const ro = new ResizeObserver(lire); ro.observe(el)
    return () => ro.disconnect()
  }, [])
  const donnees = useMemo(() => {
    const fin = new Date(); fin.setHours(0, 0, 0, 0)
    const debut = new Date(fin); debut.setDate(fin.getDate() - (jours - 1))
    const parJour = new Map<string, { n: number; src: Record<string, number> }>()
    for (const c of candidates) {
      const d = lireDate(c.createdAt)
      if (!d || d < debut || d > fin) continue
      const k = jour(d)
      const e = parJour.get(k) ?? { n: 0, src: {} }
      e.n++; const o = origineDe(c); e.src[o] = (e.src[o] ?? 0) + 1
      parJour.set(k, e)
    }
    const out: { d: Date; n: number; src: Record<string, number> }[] = []
    for (let i = 0; i < jours; i++) {
      const d = new Date(debut); d.setDate(debut.getDate() + i)
      const e = parJour.get(jour(d))
      out.push({ d, n: e?.n ?? 0, src: e?.src ?? {} })
    }
    return out
  }, [candidates, jours])

  const total = donnees.reduce((s, x) => s + x.n, 0)
  const max = Math.max(1, ...donnees.map((x) => x.n))
  const record = donnees.reduce((m, x) => (x.n > m.n ? x : m), donnees[0])
  // Échelle : un pas rond (1, 2, 5, 10…) pour 3 à 5 lignes de repère.
  const pas = [1, 2, 5, 10, 20, 50, 100].find((p) => max / p <= 4) ?? 200
  const haut = Math.ceil(max / pas) * pas
  const H = W < 560 ? 170 : 200, G = 30, B = 24, T = 8
  const larg = (W - G) / donnees.length
  const barre = Math.max(1, larg - (larg > 6 ? 2 : 1))
  const y = (v: number) => T + (H - T - B) * (1 - v / haut)
  const lib = (d: Date) => `${JOURS[d.getDay()]} ${d.getDate()} ${MOIS[d.getMonth()]}`
  const sv = survol != null ? donnees[survol] : null

  const ticksX = donnees.map((x, i) => ({ x, i })).filter(({ x, i }) => (jours <= 31 ? x.d.getDay() === 1 && (W >= 560 || x.d.getDate() <= 14) : x.d.getDate() === 1 && (jours <= 120 || W >= 560 || x.d.getMonth() % 2 === 0)) || i === 0)

  const surMouvement = (e: React.MouseEvent<SVGSVGElement>) => {
    const r = e.currentTarget.getBoundingClientRect()
    const vx = ((e.clientX - r.left) / r.width) * W
    const i = Math.floor((vx - G) / larg)
    setSurvol(i >= 0 && i < donnees.length ? i : null)
  }

  return (
    <section style={{ background: '#fff', border: '1px solid #E6E0D8', borderRadius: 12, padding: '18px 20px 14px', marginBottom: 24 }}>
      <div style={{ display: 'flex', alignItems: 'baseline', gap: 14, flexWrap: 'wrap', marginBottom: 10 }}>
        <h2 style={{ fontSize: '15px', fontWeight: 400, margin: 0 }} title="Fiches arrivées chaque jour (date de la demande), selon les filtres de l'écran">Leads par jour</h2>
        <span style={{ fontSize: '12px', color: '#7A736A' }}>{jours} derniers jours</span>
        <span style={{ marginLeft: 'auto', display: 'flex', gap: 18, fontSize: '12px', color: '#5C5852' }}>
          <span><b style={{ fontSize: '15px', fontWeight: 400, color: '#1C1A17' }}>{total}</b> leads</span>
          <span><b style={{ fontSize: '15px', fontWeight: 400, color: '#1C1A17' }}>{(total / jours).toLocaleString('fr-BE', { maximumFractionDigits: 1 })}</b> / jour</span>
          {record && record.n > 0 && <span title={lib(record.d)}>record <b style={{ fontSize: '15px', fontWeight: 400, color: '#1C1A17' }}>{record.n}</b> · {record.d.getDate()} {MOIS[record.d.getMonth()]}</span>}
        </span>
      </div>
      <div ref={boite} style={{ position: 'relative' }}>
        <svg viewBox={`0 0 ${W} ${H}`} width={W} height={H} style={{ display: 'block' }} role="img"
          aria-label={`Leads par jour sur ${jours} jours : ${total} au total`} onMouseMove={surMouvement} onMouseLeave={() => setSurvol(null)}>
          {Array.from({ length: haut / pas + 1 }, (_, k) => k * pas).map((v) => (
            <g key={v}>
              <line x1={G} x2={W} y1={y(v)} y2={y(v)} stroke={v === 0 ? '#B8B2A8' : '#EDE7DE'} strokeWidth={1} />
              <text x={G - 6} y={y(v) + 3.5} textAnchor="end" fontSize="10.5" fill="#7A736A">{v}</text>
            </g>
          ))}
          {donnees.map((x, i) => {
            if (!x.n) return null
            const x0 = G + i * larg + (larg - barre) / 2
            const h = y(0) - y(x.n)
            const r = Math.min(4, barre / 2, h)
            const top = y(x.n)
            return <path key={i} fill={BORDEAUX} opacity={survol == null || survol === i ? 1 : 0.45}
              d={`M${x0},${y(0)} V${top + r} Q${x0},${top} ${x0 + r},${top} H${x0 + barre - r} Q${x0 + barre},${top} ${x0 + barre},${top + r} V${y(0)} Z`} />
          })}
          {survol != null && <rect x={G + survol * larg} y={T} width={larg} height={H - T - B} fill="rgba(34,34,34,.06)" pointerEvents="none" />}
          {ticksX.map(({ x, i }) => (
            <text key={i} x={G + i * larg + larg / 2} y={H - 8} textAnchor="middle" fontSize="10.5" fill="#7A736A">
              {jours <= 31 ? `${x.d.getDate()}/${x.d.getMonth() + 1}` : `${x.d.getDate() === 1 ? '' : x.d.getDate() + ' '}${MOIS[x.d.getMonth()]}`}
            </text>
          ))}
        </svg>
        {sv && survol != null && (
          <div style={{ position: 'absolute', top: 0, left: `${((G + survol * larg + larg / 2) / W) * 100}%`, transform: `translateX(${survol > donnees.length * 0.7 ? '-100%' : '8px'})`,
            pointerEvents: 'none', background: '#fff', border: '1px solid #E6E0D8', borderRadius: 8, boxShadow: '0 4px 14px rgba(0,0,0,.08)', padding: '8px 10px', fontSize: '12px', minWidth: 150, whiteSpace: 'nowrap' }}>
            <div style={{ color: '#5C5852', marginBottom: 3 }}>{lib(sv.d)}</div>
            <div style={{ fontWeight: 400, fontSize: '14px', marginBottom: Object.keys(sv.src).length ? 4 : 0 }}>{sv.n} lead{sv.n > 1 ? 's' : ''}</div>
            {Object.entries(sv.src).sort((a, b) => b[1] - a[1]).map(([o, n]) => (
              <div key={o} style={{ display: 'flex', gap: 10, color: '#5C5852' }}><span style={{ flex: 1 }}>{o}</span><span style={{ width: 24, textAlign: 'right', color: '#1C1A17' }}>{n}</span></div>
            ))}
          </div>
        )}
      </div>
    </section>
  )
}
