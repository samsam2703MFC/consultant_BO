import { useEffect, useMemo, useState } from 'react'
import type { Campaign } from './api'
import { clamp, isConverted, isAbandoned, stopStage, type Candidate, type Stage } from './data'
import GeoSection from './GeoAnalysis'

/**
 * Analyse — 6 tuiles analytiques (2 par ligne), chacune ouvrant une vue
 * détaillée : définition de l'indicateur, chiffres par segment, évolution,
 * tableau sous-jacent et lecture recommandée. Le « Retour » est double :
 * bouton visible en haut à gauche ET bouton retour du navigateur (routage
 * par hash #analyse/<tuile>, les filtres restant en mémoire du parent).
 */

const ACCENT = '#8D1D2C'
const RUBY = '#9B2C2C'
const GREEN = '#1A6629'
const FR_MONTHS_S = ['jan', 'fév', 'mar', 'avr', 'mai', 'juin', 'juil', 'août', 'sep', 'oct', 'nov', 'déc']
const FR_MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']

function parseFrDate(s?: string): Date | null {
  if (!s) return null
  const t = s.trim()
  const iso = /^(\d{4})-(\d{2})-(\d{2})/.exec(t)
  if (iso) return new Date(Number(iso[1]), Number(iso[2]) - 1, Number(iso[3]))
  const m = /^(\d{1,2})\s+([A-Za-zÀ-ÿ]+)\.?\s+(\d{4})$/.exec(t)
  if (m) { const mi = FR_MONTHS.findIndex((x) => x === m[2].toLowerCase()); if (mi >= 0) return new Date(Number(m[3]), mi, Number(m[1])) }
  return null
}
const eur = (n: number) => new Intl.NumberFormat('fr-BE', { maximumFractionDigits: 0 }).format(Math.round(n)) + ' €'
const zoneKey = (z: string) => (z || '').trim().replace(/\s*[—–-]\s*$/, '').toLowerCase()

export type TileKey = 'pipeline' | 'conversion' | 'abandons' | 'vitesse' | 'campagnes' | 'geo'
const TILE_ORDER: TileKey[] = ['pipeline', 'conversion', 'abandons', 'vitesse', 'campagnes', 'geo']

type Delta = { now: number; prev: number } | null
type MonthPoint = { label: string; value: number }

/* ---- calculs partagés ---------------------------------------------------- */
function monthSeries(dates: (Date | null)[], months = 12): MonthPoint[] {
  const now = new Date()
  const out: MonthPoint[] = []
  for (let k = months - 1; k >= 0; k--) {
    const d = new Date(now.getFullYear(), now.getMonth() - k, 1)
    const next = new Date(now.getFullYear(), now.getMonth() - k + 1, 1)
    out.push({
      label: FR_MONTHS_S[d.getMonth()] + (d.getMonth() === 0 ? ' ' + String(d.getFullYear()).slice(2) : ''),
      value: dates.filter((x) => x && x >= d && x < next).length,
    })
  }
  return out
}
const median = (xs: number[]): number => {
  if (!xs.length) return 0
  const s = [...xs].sort((a, b) => a - b)
  const m = Math.floor(s.length / 2)
  return s.length % 2 ? s[m] : (s[m - 1] + s[m]) / 2
}

export function useHomeStats(candidates: Candidate[], stages: Stage[], campaigns: Campaign[], periodDays: number | null, loc: string, camp: string) {
  return useMemo(() => {
    const cutoff = periodDays != null ? Date.now() - periodDays * 86400000 : null
    const prevCutoff = periodDays != null ? Date.now() - 2 * periodDays * 86400000 : null
    const inPeriod = (s?: string) => { if (cutoff == null) return true; const d = parseFrDate(s); return d ? d.getTime() >= cutoff : false }
    const inPrev = (s?: string) => { if (cutoff == null || prevCutoff == null) return false; const d = parseFrDate(s); return d ? d.getTime() >= prevCutoff && d.getTime() < cutoff : false }
    const matchLC = (c: Candidate) => (loc === 'all' || c.zone === loc) && (camp === 'all' || String(c.campaignId ?? '') === camp)

    const all = candidates.filter(matchLC)
    const cohort = all.filter((c) => inPeriod(c.createdAt))
    const active = all.filter((c) => !c.closed)
    const converted = cohort.filter(isConverted)
    const abandons = all.filter((c) => isAbandoned(c) && inPeriod(c.closedDate))

    /* 1 — pipeline */
    const arrivals: Delta = periodDays == null ? null : { now: cohort.length, prev: all.filter((c) => inPrev(c.createdAt)).length }
    const funnel = stages.map((s, i) => ({ label: s.name, value: active.filter((c) => clamp(c.stageIdx, stages.length) === i).length }))
    const arrivalsByMonth = monthSeries(all.map((c) => parseFrDate(c.createdAt)))

    /* 2 — conversion */
    const closedInWindow = all.filter((c) => c.closed && inPeriod(c.closedDate))
    const convInWindow = closedInWindow.filter(isConverted)
    const convRate = closedInWindow.length ? Math.round(convInWindow.length / closedInWindow.length * 100) : null
    const convDelta: Delta = periodDays == null ? null : { now: convInWindow.length, prev: all.filter((c) => isConverted(c) && inPrev(c.closedDate)).length }
    const convByMonth = monthSeries(all.filter(isConverted).map((c) => parseFrDate(c.closedDate)))

    /* 3 — abandons */
    const abDelta: Delta = periodDays == null ? null : { now: abandons.length, prev: all.filter((c) => isAbandoned(c) && inPrev(c.closedDate)).length }
    const byReason = new Map<string, number>()
    abandons.forEach((c) => { const r = c.closureReason || 'Non précisé'; byReason.set(r, (byReason.get(r) ?? 0) + 1) })
    const reasons = [...byReason.entries()].map(([label, value]) => ({ label, value })).sort((a, b) => b.value - a.value)
    const abByStage = stages.map((s, i) => ({ label: s.name, value: all.filter((c) => isAbandoned(c) && stopStage(c) === i && inPeriod(c.closedDate)).length }))
    const worstStage = abByStage.reduce<MonthPoint | null>((b, f) => (f.value > 0 && (!b || f.value > b.value) ? f : b), null)
    const abByMonth = monthSeries(all.filter(isAbandoned).map((c) => parseFrDate(c.closedDate)))

    /* 4 — vitesse (création → clôture) */
    const durations = (list: Candidate[]) => list
      .map((c) => { const a = parseFrDate(c.createdAt); const b = parseFrDate(c.closedDate); return a && b ? Math.max(0, Math.round((b.getTime() - a.getTime()) / 86400000)) : null })
      .filter((n): n is number => n != null)
    const convDur = durations(all.filter((c) => isConverted(c) && inPeriod(c.closedDate)))
    const abDur = durations(abandons)
    const speedBuckets = [
      { label: '< 30 j', value: convDur.filter((d) => d < 30).length },
      { label: '30–60 j', value: convDur.filter((d) => d >= 30 && d < 60).length },
      { label: '60–90 j', value: convDur.filter((d) => d >= 60 && d < 90).length },
      { label: '90 j +', value: convDur.filter((d) => d >= 90).length },
    ]

    /* 5 — campagnes */
    const perCampaign = campaigns.map((k) => {
      const cands = all.filter((c) => c.campaignId === k.id && inPeriod(c.createdAt))
      const conv = cands.filter(isConverted).length
      return { campaign: k, count: cands.length, converted: conv, costPerLead: cands.length ? k.spend / cands.length : null }
    }).filter((r) => r.count > 0 || r.campaign.spend > 0)
    const totalSpend = perCampaign.reduce((n, r) => n + r.campaign.spend, 0)
    const totalCampCands = perCampaign.reduce((n, r) => n + r.count, 0)
    const costPerLead = totalCampCands ? totalSpend / totalCampCands : null

    /* 6 — géo */
    const byZone = new Map<string, { label: string; value: number }>()
    cohort.forEach((c) => {
      const raw = (c.zone || '').trim()
      const pending = raw === '' || raw.toLowerCase() === 'en attente'
      const key = pending ? '__pending' : zoneKey(raw)
      const cur = byZone.get(key)
      if (cur) cur.value++
      else byZone.set(key, { label: pending ? 'Non positionnés' : raw.replace(/\s*[—–-]\s*$/, ''), value: 1 })
    })
    const zones = [...byZone.values()].sort((a, b) => b.value - a.value)
    const coveredZones = zones.filter((z) => z.label !== 'Non positionnés').length

    return {
      cohort, active, converted, abandons,
      arrivals, funnel, arrivalsByMonth,
      convRate, convDelta, convByMonth, closedInWindow, convInWindow,
      abDelta, reasons, abByStage, worstStage, abByMonth,
      convDur, abDur, speedBuckets,
      perCampaign, totalSpend, costPerLead,
      zones, coveredZones,
    }
  }, [candidates, stages, campaigns, periodDays, loc, camp])
}
export type HomeStats = ReturnType<typeof useHomeStats>

/* ---- petits graphiques SVG ---------------------------------------------- */
function Spark({ points, color = ACCENT }: { points: MonthPoint[]; color?: string }) {
  const w = 130; const h = 34
  const max = Math.max(1, ...points.map((p) => p.value))
  const step = points.length > 1 ? w / (points.length - 1) : w
  const d = points.map((p, i) => `${i === 0 ? 'M' : 'L'}${(i * step).toFixed(1)},${(h - 3 - (p.value / max) * (h - 8)).toFixed(1)}`).join(' ')
  return (
    <svg width={w} height={h} viewBox={`0 0 ${w} ${h}`} aria-hidden="true" style={{ display: 'block' }}>
      <path d={d} fill="none" stroke={color} strokeWidth={1.8} strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  )
}
function Bars({ data, color = ACCENT, height = 120, labelWidth = 130 }: { data: MonthPoint[]; color?: string; height?: number; labelWidth?: number }) {
  const max = Math.max(1, ...data.map((d) => d.value))
  void height
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 7 }}>
      {data.map((d, i) => (
        <div key={i} style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
          <span style={{ flex: `0 0 ${labelWidth}px`, fontSize: '12px', color: '#5C5950', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{d.label}</span>
          <div style={{ flex: 1, height: 9, borderRadius: 999, background: '#F1ECE4', overflow: 'hidden' }}>
            <div style={{ height: '100%', width: (d.value / max * 100) + '%', background: color, transition: 'width .35s ease' }} />
          </div>
          <span style={{ flex: '0 0 34px', textAlign: 'right', fontSize: '12px', fontWeight: 600, color: '#232220' }}>{d.value}</span>
        </div>
      ))}
    </div>
  )
}
function MonthCols({ data, color = ACCENT }: { data: MonthPoint[]; color?: string }) {
  const max = Math.max(1, ...data.map((d) => d.value))
  return (
    <div style={{ display: 'flex', alignItems: 'flex-end', gap: 6, height: 130, padding: '4px 2px 0' }}>
      {data.map((d, i) => (
        <div key={i} style={{ flex: 1, display: 'flex', flexDirection: 'column', alignItems: 'center', gap: 4, minWidth: 0 }} title={`${d.label} : ${d.value}`}>
          <span style={{ fontSize: '10.5px', fontWeight: 600, color: d.value ? '#232220' : '#C9C3B8' }}>{d.value || ''}</span>
          <div style={{ width: '100%', maxWidth: 26, height: Math.max(3, d.value / max * 92), borderRadius: 5, background: d.value ? color : '#F1ECE4' }} />
          <span style={{ fontSize: '9.5px', color: '#8A847C', whiteSpace: 'nowrap' }}>{d.label}</span>
        </div>
      ))}
    </div>
  )
}

/* ---- éléments de tuile --------------------------------------------------- */
function DeltaChip({ d, invert = false }: { d: Delta; invert?: boolean }) {
  if (!d || (d.now === 0 && d.prev === 0)) return null
  const diff = d.now - d.prev
  const up = diff > 0
  const good = invert ? !up : up
  const col = diff === 0 ? '#8A847C' : good ? GREEN : RUBY
  const bg = diff === 0 ? '#F1ECE4' : good ? '#E7F2EA' : '#FBEEEF'
  return (
    <span style={{ display: 'inline-flex', alignItems: 'center', gap: 4, fontSize: '11px', fontWeight: 700, color: col, background: bg, borderRadius: 999, padding: '2px 9px' }}>
      {diff === 0 ? '=' : up ? '▲' : '▼'} {diff === 0 ? 'stable' : `${diff > 0 ? '+' : ''}${diff}`}
      <span style={{ fontWeight: 500, color: '#8A847C' }}>vs période préc.</span>
    </span>
  )
}

/* ---- la grille de 6 tuiles ------------------------------------------------ */
export function HomeTileGrid({ stats, ready, periodDays, onOpen }: {
  stats: HomeStats; ready: boolean; periodDays: number | null; onOpen: (k: TileKey) => void
}) {
  const t = tileSummaries(stats, periodDays)
  if (!ready) {
    return (
      <div className="crm-tiles crm-tiles-6">
        {TILE_ORDER.map((k) => (
          <div key={k} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '18px 20px', minHeight: 148 }}>
            <div className="crm-skel" style={{ width: 130, height: 12, marginBottom: 14 }} />
            <div className="crm-skel" style={{ width: 90, height: 30, marginBottom: 12 }} />
            <div className="crm-skel" style={{ width: '80%', height: 10 }} />
          </div>
        ))}
      </div>
    )
  }
  return (
    <div className="crm-tiles crm-tiles-6">
      {TILE_ORDER.map((k) => {
        const s = t[k]
        return (
          <button key={k} className="crm-tile" onClick={() => onOpen(k)} aria-label={`${s.title} — voir le détail`}
            style={{ textAlign: 'left', background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '18px 20px', cursor: 'pointer', fontFamily: 'inherit', boxShadow: '0 1px 2px rgba(28,59,46,.04)', minHeight: 148, display: 'flex', flexDirection: 'column', gap: 8 }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: 9 }}>
              <span style={{ width: 30, height: 30, borderRadius: 9, background: s.iconBg, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 15, flex: '0 0 auto' }}>{s.icon}</span>
              <span style={{ fontSize: '12px', letterSpacing: '.08em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 700 }}>{s.title}</span>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#B8B2A8" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round" style={{ marginLeft: 'auto', flex: '0 0 auto' }}><path d="m9 18 6-6-6-6" /></svg>
            </div>
            <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap' }}>
              <div>
                <div style={{ fontSize: '30px', fontWeight: 600, letterSpacing: '-.02em', color: s.tone ?? '#232220', lineHeight: 1.1 }}>{s.value}</div>
                <div style={{ marginTop: 6 }}><DeltaChip d={s.delta} invert={s.deltaInvert} /></div>
              </div>
              {s.spark && <Spark points={s.spark} color={s.tone ?? ACCENT} />}
            </div>
            <div style={{ fontSize: '12px', color: '#8A847C', lineHeight: 1.5, marginTop: 'auto' }}>{s.context}</div>
          </button>
        )
      })}
    </div>
  )
}

function tileSummaries(m: HomeStats, periodDays: number | null) {
  const pLabel = periodDays == null ? 'toute la période' : `${periodDays} derniers jours`
  return {
    pipeline: {
      title: 'Pipeline actif', icon: '📥', iconBg: '#EFEDF6', tone: undefined as string | undefined,
      value: String(m.active.length), delta: m.arrivals, deltaInvert: false,
      spark: m.arrivalsByMonth, context: m.active.length === 0 ? `Aucun candidat actif (${pLabel}).` : `${m.cohort.length} arrivée${m.cohort.length > 1 ? 's' : ''} sur ${pLabel} — courbe : arrivées par mois.`,
    },
    conversion: {
      title: 'Conversion', icon: '🏁', iconBg: '#E7F2EA', tone: GREEN,
      value: m.convRate == null ? '—' : m.convRate + ' %', delta: m.convDelta, deltaInvert: false,
      spark: m.convByMonth, context: m.convRate == null ? `Aucun dossier clôturé sur ${pLabel}.` : `${m.convInWindow.length} parcours abouti${m.convInWindow.length > 1 ? 's' : ''} sur ${m.closedInWindow.length} clôturé${m.closedInWindow.length > 1 ? 's' : ''}.`,
    },
    abandons: {
      title: 'Abandons', icon: '🛑', iconBg: '#FBEEEF', tone: m.abandons.length ? RUBY : undefined,
      value: String(m.abandons.length), delta: m.abDelta, deltaInvert: true,
      spark: m.abByMonth, context: m.abandons.length === 0 ? `Aucun arrêt sur ${pLabel}.` : m.worstStage ? `Étape la plus critique : « ${m.worstStage.label} » (${m.worstStage.value} arrêt${m.worstStage.value > 1 ? 's' : ''}).` : 'Voir le détail des motifs.',
    },
    vitesse: {
      title: 'Vitesse du parcours', icon: '⏱', iconBg: '#F7EFE6', tone: '#6b4420',
      value: m.convDur.length ? `${Math.round(median(m.convDur))} j` : '—', delta: null, deltaInvert: true,
      spark: undefined as MonthPoint[] | undefined, context: m.convDur.length ? `Durée médiane d'un parcours abouti (création → ouverture), sur ${m.convDur.length} dossier${m.convDur.length > 1 ? 's' : ''}.` : `Aucun parcours abouti sur ${pLabel} — la médiane apparaîtra dès la première conversion.`,
    },
    campagnes: {
      title: 'Campagnes & coût par lead', icon: '📣', iconBg: '#EFEDF6', tone: undefined,
      value: m.costPerLead == null ? '—' : eur(m.costPerLead), delta: null, deltaInvert: true,
      spark: undefined, context: m.perCampaign.length === 0 ? 'Aucune campagne reliée à des candidats — reliez-les à l\'encodage.' : `${eur(m.totalSpend)} investis · ${m.perCampaign.reduce((n, r) => n + r.count, 0)} candidat(s) rattaché(s) sur ${pLabel}.`,
    },
    geo: {
      title: 'Couverture géographique', icon: '📍', iconBg: '#F9EEF0', tone: ACCENT,
      value: String(m.coveredZones), delta: null, deltaInvert: false,
      spark: undefined, context: m.coveredZones === 0 ? 'Aucun candidat positionné sur un emplacement.' : `emplacement${m.coveredZones > 1 ? 's' : ''} avec candidats — n° 1 : ${m.zones[0]?.label ?? '—'} (${m.zones[0]?.value ?? 0}).`,
    },
  }
}

/* ---- vues détaillées ------------------------------------------------------ */
export function TileDetail({ tile, stats, periodDays, onBack, onOpenCandidate, candidates, campaigns = [] }: {
  tile: TileKey; stats: HomeStats; periodDays: number | null; onBack: () => void
  onOpenCandidate: (idx: number) => void; candidates: Candidate[]; campaigns?: Campaign[]
}) {
  const m = stats
  const idxOf = (c: Candidate) => candidates.indexOf(c)
  const head = tileSummaries(m, periodDays)[tile]

  const section: React.CSSProperties = { background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '18px 20px', boxShadow: '0 1px 2px rgba(28,59,46,.04)' }
  const h3: React.CSSProperties = { fontSize: '13.5px', fontWeight: 700, color: '#232220', margin: '0 0 12px' }
  const defBox: React.CSSProperties = { ...section, background: '#F9F8F5', fontSize: '13px', lineHeight: 1.6, color: '#5C5950' }
  const th: React.CSSProperties = { textAlign: 'left', fontSize: '11px', letterSpacing: '.06em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 700, padding: '6px 10px', borderBottom: '1px solid rgba(35,34,32,.1)' }
  const td: React.CSSProperties = { fontSize: '12.5px', color: '#3A3833', padding: '7px 10px', borderBottom: '1px solid rgba(35,34,32,.06)' }

  const DEFS: Record<TileKey, { def: string; calc: string; reco?: string }> = {
    pipeline: { def: 'Nombre de candidats dont le parcours est en cours (non clôturés), avec le rythme des arrivées.', calc: 'Actifs = candidats non clôturés (filtres localisation/campagne appliqués). Arrivées = candidats créés dans la période, comparés à la période précédente de même durée.', reco: 'Un pipeline qui se vide sans arrivées neuves annonce un creux de conversions dans 2-3 mois : relancez les campagnes avant que le funnel ne se tarisse.' },
    conversion: { def: 'Part des dossiers clôturés qui aboutissent à une ouverture de boutique.', calc: 'Taux = parcours aboutis ÷ dossiers clôturés dans la période (un dossier encore actif ne compte pas). L\'évolution mensuelle suit la date de clôture.', reco: 'Comparez le taux par campagne ci-dessous : une source qui amène du volume mais ne convertit pas coûte deux fois (budget + temps consultant).' },
    abandons: { def: 'Dossiers arrêtés (hors aboutissements), leurs motifs et l\'étape où ils s\'arrêtent.', calc: 'Un abandon est compté à sa date d\'arrêt. L\'étape critique est celle qui cumule le plus d\'arrêts sur la période.', reco: 'Si une étape concentre les arrêts, examinez son e-mail, son délai et ses prérequis — c\'est le maillon à retravailler en priorité.' },
    vitesse: { def: 'Temps qu\'il faut à un candidat pour aller de la candidature à l\'ouverture.', calc: 'Durée = date de clôture − date de création, pour les parcours aboutis clôturés dans la période. La médiane résiste mieux aux cas extrêmes que la moyenne.', reco: 'Suivez la répartition : si la tranche « 90 j + » grossit, le parcours s\'enlise — regardez la tuile Abandons pour trouver l\'étape qui traîne.' },
    campagnes: { def: 'Ce que coûte l\'acquisition d\'un candidat, campagne par campagne.', calc: 'Coût par lead = budget total de la campagne ÷ candidats rattachés arrivés dans la période. Le budget étant global, le coût est surestimé sur les périodes courtes.', reco: 'Croisez coût par lead ET conversions : la campagne la moins chère au lead n\'est pas forcément celle qui ouvre des boutiques.' },
    geo: { def: 'Où se positionnent les candidats : emplacements couverts et répartition.', calc: 'Chaque candidat compte pour l\'emplacement choisi sur sa fiche (« Non positionnés » sinon), sur les arrivées de la période.', reco: 'Un emplacement disponible sans aucun candidat mérite une campagne locale ciblée — l\'analyse carte/distances arrive dans la section Analyse.' },
  }
  const d = DEFS[tile]

  return (
    <div style={{ animation: 'crmUp .25s ease' }}>
      {/* Retour : bouton visible en haut à gauche + le retour navigateur fait pareil. */}
      <button onClick={onBack} style={{ display: 'inline-flex', alignItems: 'center', gap: 8, border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#3A3833', borderRadius: 999, padding: '9px 18px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', marginBottom: 16 }}>
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round"><path d="M19 12H5M12 19l-7-7 7-7" /></svg>
        Retour à l'Analyse
      </button>

      <div style={{ display: 'flex', alignItems: 'center', gap: 12, marginBottom: 4 }}>
        <span style={{ width: 38, height: 38, borderRadius: 11, background: head.iconBg, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 19 }}>{head.icon}</span>
        <div>
          <h1 style={{ fontSize: '24px', fontWeight: 400, letterSpacing: '-.02em', margin: 0 }}>{head.title}</h1>
          <div style={{ fontSize: '12.5px', color: '#8A847C', marginTop: 2 }}>{head.context}</div>
        </div>
        <div style={{ marginLeft: 'auto', fontSize: '30px', fontWeight: 600, letterSpacing: '-.02em', color: head.tone ?? '#232220' }}>{head.value}</div>
      </div>

      <div style={{ display: 'flex', flexDirection: 'column', gap: 16, marginTop: 16 }}>
        <div style={defBox}>
          <b style={{ color: '#232220' }}>Définition.</b> {d.def}<br />
          <b style={{ color: '#232220' }}>Calcul.</b> {d.calc}
        </div>

        {tile === 'pipeline' && (<>
          <div style={section}><h3 style={h3}>Actifs par étape</h3>{m.active.length === 0 ? <EmptyNote /> : <Bars data={m.funnel} color="#3F5B4C" labelWidth={190} />}</div>
          <div style={section}><h3 style={h3}>Arrivées par mois (12 derniers mois)</h3><MonthCols data={m.arrivalsByMonth} /></div>
        </>)}

        {tile === 'conversion' && (<>
          <div style={section}><h3 style={h3}>Aboutissements par mois</h3><MonthCols data={m.convByMonth} color={GREEN} /></div>
          <div style={section}>
            <h3 style={h3}>Par campagne</h3>
            {m.perCampaign.length === 0 ? <EmptyNote /> : (
              <table style={{ width: '100%', borderCollapse: 'collapse' }}>
                <thead><tr><th style={th}>Campagne</th><th style={th}>Candidats</th><th style={th}>Convertis</th><th style={th}>Taux</th></tr></thead>
                <tbody>{m.perCampaign.map((r) => (
                  <tr key={r.campaign.id}><td style={td}>{r.campaign.name}</td><td style={td}>{r.count}</td><td style={td}>{r.converted}</td><td style={{ ...td, fontWeight: 600 }}>{r.count ? Math.round(r.converted / r.count * 100) + ' %' : '—'}</td></tr>
                ))}</tbody>
              </table>
            )}
          </div>
        </>)}

        {tile === 'abandons' && (<>
          <div className="crm-tiles">
            <div style={section}><h3 style={h3}>Arrêts par étape</h3>{m.abByStage.every((x) => !x.value) ? <EmptyNote /> : <Bars data={m.abByStage.filter((x) => x.value > 0)} color={RUBY} labelWidth={190} />}</div>
            <div style={section}><h3 style={h3}>Par motif</h3>{m.reasons.length === 0 ? <EmptyNote /> : <Bars data={m.reasons} color={RUBY} labelWidth={190} />}</div>
          </div>
          <div style={section}><h3 style={h3}>Évolution mensuelle</h3><MonthCols data={m.abByMonth} color={RUBY} /></div>
          <div style={section}>
            <h3 style={h3}>Dossiers arrêtés ({m.abandons.length})</h3>
            {m.abandons.length === 0 ? <EmptyNote /> : (
              <table style={{ width: '100%', borderCollapse: 'collapse' }}>
                <thead><tr><th style={th}>Candidat</th><th style={th}>Motif</th><th style={th}>Date</th></tr></thead>
                <tbody>{m.abandons.map((c, i) => (
                  <tr key={i} onClick={() => onOpenCandidate(idxOf(c))} style={{ cursor: 'pointer' }} className="crm-menuitem">
                    <td style={{ ...td, fontWeight: 600 }}>{c.name}</td><td style={td}>{c.closureReason || 'Non précisé'}</td><td style={td}>{c.closedDate || '—'}</td>
                  </tr>
                ))}</tbody>
              </table>
            )}
          </div>
        </>)}

        {tile === 'vitesse' && (<>
          <div className="crm-tiles">
            <div style={section}>
              <h3 style={h3}>Chiffres clés</h3>
              <KV k="Durée médiane (aboutis)" v={m.convDur.length ? Math.round(median(m.convDur)) + ' jours' : '—'} />
              <KV k="Durée moyenne (aboutis)" v={m.convDur.length ? Math.round(m.convDur.reduce((a, b) => a + b, 0) / m.convDur.length) + ' jours' : '—'} />
              <KV k="Le plus rapide / le plus long" v={m.convDur.length ? `${Math.min(...m.convDur)} j / ${Math.max(...m.convDur)} j` : '—'} />
              <KV k="Durée médiane avant abandon" v={m.abDur.length ? Math.round(median(m.abDur)) + ' jours' : '—'} />
            </div>
            <div style={section}><h3 style={h3}>Répartition des durées (aboutis)</h3>{m.convDur.length === 0 ? <EmptyNote /> : <Bars data={m.speedBuckets} color="#6b4420" labelWidth={90} />}</div>
          </div>
        </>)}

        {tile === 'campagnes' && (
          <div style={section}>
            <h3 style={h3}>Campagne par campagne</h3>
            {m.perCampaign.length === 0 ? <EmptyNote /> : (
              <table style={{ width: '100%', borderCollapse: 'collapse' }}>
                <thead><tr><th style={th}>Campagne</th><th style={th}>Budget</th><th style={th}>Candidats</th><th style={th}>Coût / lead</th><th style={th}>Convertis</th></tr></thead>
                <tbody>{[...m.perCampaign].sort((a, b) => b.count - a.count).map((r) => (
                  <tr key={r.campaign.id}>
                    <td style={{ ...td, fontWeight: 600 }}>{r.campaign.name}{r.campaign.platform ? <span style={{ color: '#8A847C', fontWeight: 400 }}> · {r.campaign.platform}</span> : ''}</td>
                    <td style={td}>{eur(r.campaign.spend)}</td><td style={td}>{r.count}</td>
                    <td style={{ ...td, fontWeight: 600 }}>{r.costPerLead == null ? '—' : eur(r.costPerLead)}</td><td style={td}>{r.converted}</td>
                  </tr>
                ))}</tbody>
              </table>
            )}
          </div>
        )}

        {tile === 'geo' && (<>
          <div style={section}>
            <h3 style={h3}>Candidats par emplacement</h3>
            {m.zones.length === 0 ? <EmptyNote /> : <Bars data={m.zones} labelWidth={220} />}
          </div>
          {/* L'analyse complète (carte OSM, distances, régions, tableau, filtres)
              vit ICI, dans la tuile — même composant que l'onglet Analyse. */}
          <GeoSection campaigns={campaigns} />
        </>)}

        {d.reco && (
          <div style={{ ...section, borderColor: 'rgba(141,29,44,.22)', background: '#FDF9F6' }}>
            <h3 style={{ ...h3, color: ACCENT }}>💡 Lecture recommandée</h3>
            <div style={{ fontSize: '13px', lineHeight: 1.6, color: '#5C5950' }}>{d.reco}</div>
          </div>
        )}
      </div>
    </div>
  )
}

function KV({ k, v }: { k: string; v: string }) {
  return (
    <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12, padding: '7px 2px', borderBottom: '1px solid rgba(35,34,32,.06)' }}>
      <span style={{ fontSize: '12.5px', color: '#5C5950' }}>{k}</span>
      <span style={{ fontSize: '12.5px', fontWeight: 700, color: '#232220' }}>{v}</span>
    </div>
  )
}
function EmptyNote() {
  return <div style={{ fontSize: '12.5px', color: '#B8B2A8', padding: '14px 4px', textAlign: 'center' }}>Aucune donnée sur la période sélectionnée.</div>
}

/* ---- routage par hash : #analyse/<tuile> ---------------------------------- */
export function useTileRoute(): [TileKey | null, (k: TileKey | null) => void] {
  const read = (): TileKey | null => {
    const m = /^#analyse\/([a-z]+)$/.exec(window.location.hash)
    return m && (TILE_ORDER as string[]).includes(m[1]) ? (m[1] as TileKey) : null
  }
  const [tile, setTile] = useState<TileKey | null>(read)
  useEffect(() => {
    const on = () => setTile(read())
    window.addEventListener('hashchange', on)
    window.addEventListener('popstate', on)
    return () => { window.removeEventListener('hashchange', on); window.removeEventListener('popstate', on) }
  }, [])
  const nav = (k: TileKey | null) => {
    if (k) { window.location.hash = 'analyse/' + k }
    else if (read()) { history.back() }   // le bouton Retour = le retour navigateur
    setTile(k)
  }
  return [tile, nav]
}
