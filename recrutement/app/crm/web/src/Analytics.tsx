import { Fragment, useMemo, useState } from 'react'
import { type Candidate, type Stage, isSuccessClosure, isConverted, stopStage, AGE_BRACKETS } from './data'
import { saveSettings, type AiSettings, type Campaign } from './api'
import GeoSection from './GeoAnalysis'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"
const SERIES = ['#8D1D2C', '#6b4420', '#3F5B4C', '#4B3F7A', '#B8842E', '#2E5E8C', '#9B6A2F', '#5C5950']

const eyebrow: React.CSSProperties = { fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, margin: 0 }
const h1: React.CSSProperties = { fontSize: '30px', fontWeight: 400, letterSpacing: '-.02em', margin: '4px 0 0' }
const card: React.CSSProperties = { background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '18px 20px' }
const cardTitle: React.CSSProperties = { fontSize: '13px', fontWeight: 600, color: '#232220', margin: '0 0 14px' }
const eur = (n: number) => new Intl.NumberFormat('fr-BE', { maximumFractionDigits: 0 }).format(Math.round(n)) + ' €'

// Les dates de clôture sont stockées au format français long (« 3 août 2026 »).
// On les reparse pour l'évolution mensuelle des abandons (ISO accepté aussi).
const FR_MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']
const FR_MONTHS_SHORT = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
function parseFrDate(s?: string): Date | null {
  if (!s) return null
  const t = s.trim()
  const iso = /^(\d{4})-(\d{2})-(\d{2})/.exec(t)
  if (iso) return new Date(Number(iso[1]), Number(iso[2]) - 1, Number(iso[3]))
  const m = /^(\d{1,2})\s+([A-Za-zÀ-ÿ]+)\.?\s+(\d{4})$/.exec(t)
  if (m) {
    const mi = FR_MONTHS.findIndex((x) => x === m[2].toLowerCase())
    if (mi >= 0) return new Date(Number(m[3]), mi, Number(m[1]))
  }
  return null
}

export default function Analytics({ candidates, stages, settings, onSettings, campaigns = [] }: {
  candidates: Candidate[]; stages: Stage[]; settings: AiSettings; onSettings: (s: AiSettings) => void; campaigns?: Campaign[]
}) {
  const m = useMemo(() => {
    const total = candidates.length
    const closed = candidates.filter((c) => c.closed)
    const success = closed.filter((c) => isSuccessClosure(c.closureReason))
    const abandons = closed.filter((c) => !isSuccessClosure(c.closureReason))
    const active = candidates.filter((c) => !c.closed)
    const byZone = new Map<string, number>()
    candidates.forEach((c) => { const z = c.zone || '—'; byZone.set(z, (byZone.get(z) ?? 0) + 1) })
    const byStage = stages.map((s, i) => ({ label: s.name, value: active.filter((c) => c.stageIdx === i).length }))
    const closuresByStage = stages.map((s, i) => ({ label: s.name, value: closed.filter((c) => c.stageIdx === i).length }))
    // Abandons rapportés à l'étape EXACTE où le candidat s'est arrêté (closedStageIdx figé).
    const abandonsByStage = stages.map((s, i) => ({ label: s.name, value: abandons.filter((c) => stopStage(c) === i).length }))
    const byReason = new Map<string, number>()
    abandons.forEach((c) => { const r = c.closureReason || 'Non précisé'; byReason.set(r, (byReason.get(r) ?? 0) + 1) })
    // Évolution des abandons dans le temps : regroupement par mois (12 derniers mois renseignés).
    const byMonth = new Map<string, number>()
    abandons.forEach((c) => {
      const d = parseFrDate(c.closedDate)
      if (!d) return
      const key = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
      byMonth.set(key, (byMonth.get(key) ?? 0) + 1)
    })
    const overTime = [...byMonth.entries()].sort((a, b) => (a[0] < b[0] ? -1 : 1)).slice(-12)
      .map(([k, value]) => { const [y, mo] = k.split('-'); return { label: `${FR_MONTHS_SHORT[Number(mo) - 1]} ${y.slice(2)}`, value } })
    // Profil : sexe et tranche d'âge (badges de la fiche / de l'encodage).
    const count = (list: Candidate[]) => list.length
    const byGender = [
      { label: 'Hommes', value: count(candidates.filter((c) => c.gender === 'homme')) },
      { label: 'Femmes', value: count(candidates.filter((c) => c.gender === 'femme')) },
      { label: 'Non renseigné', value: count(candidates.filter((c) => !c.gender)) },
    ]
    const byAge = [
      ...AGE_BRACKETS.map((b) => ({ label: b, value: count(candidates.filter((c) => c.ageBracket === b)) })),
      { label: 'Non renseigné', value: count(candidates.filter((c) => !c.ageBracket)) },
    ]
    return {
      total, active: active.length, success: success.length, abandons: abandons.length,
      conv: total ? Math.round((success.length / total) * 100) : 0,
      byZone: [...byZone.entries()].map(([label, value]) => ({ label, value })).sort((a, b) => b.value - a.value),
      byStage, closuresByStage, abandonsByStage, abandonsOverTime: overTime,
      byReason: [...byReason.entries()].map(([label, value]) => ({ label, value })).sort((a, b) => b.value - a.value),
      byGender, byAge,
    }
  }, [candidates, stages])

  const nSign = m.success || 0
  const costs = { fixed: settings.costFixed ?? 0, sign: settings.costSignature ?? 0, ads: settings.costAds ?? 0, fairs: settings.costFairs ?? 0 }
  const signTotal = costs.sign * nSign
  const camps = (settings.adCampaigns ?? []).filter((c) => c && c.name)
  const campsTotal = camps.reduce((s, c) => s + (Number.isFinite(c.amount) ? c.amount : 0), 0)
  const grandTotal = costs.fixed + signTotal + costs.ads + costs.fairs + campsTotal
  const costPerSign = nSign ? grandTotal / nSign : 0
  const costPerLead = m.total ? grandTotal / m.total : 0

  // Dépense publicitaire par emplacement : le montant d'une campagne (Paramètres → Publicité)
  // est réparti à parts égales entre ses emplacements cochés ; sans emplacement → « non ciblé ».
  const normZone = (s: string) => s.replace(/\s*—\s*$/, '').trim().toLowerCase()
  const adByZone = (() => {
    const spend = new Map<string, number>()
    let untargeted = 0
    camps.forEach((c) => {
      const zs = (c.zones ?? []).filter((z) => z.trim() !== '')
      const amount = Number.isFinite(c.amount) ? c.amount : 0
      if (zs.length === 0) { untargeted += amount; return }
      zs.forEach((z) => spend.set(z, (spend.get(z) ?? 0) + amount / zs.length))
    })
    const rows = [...spend.entries()].map(([zone, amount]) => {
      const cand = m.byZone.find((b) => normZone(b.label) === normZone(zone))?.value ?? 0
      return { zone, amount, cand, per: cand > 0 ? amount / cand : null }
    }).sort((a, b) => b.amount - a.amount)
    return { rows, untargeted }
  })()

  // ---- Marketing : leads par campagne, coût/lead, conversion, source, manuel vs auto ----
  const mk = useMemo(() => {
    const manual = candidates.filter((c) => c.manual)
    const auto = candidates.filter((c) => !c.manual)
    // Provenance (source) — renseignée surtout pour les leads manuels.
    const bySource = new Map<string, number>()
    candidates.forEach((c) => { const s = (c.source || '').trim() || '—'; bySource.set(s, (bySource.get(s) ?? 0) + 1) })
    // Une ligne par campagne : leads rattachés, conversions, dépense, coûts.
    const perCampaign = campaigns.map((camp) => {
      const leads = candidates.filter((c) => c.campaignId === camp.id)
      const conv = leads.filter(isConverted).length
      const spend = Number.isFinite(camp.spend) ? camp.spend : 0
      return {
        id: camp.id, name: camp.name, platform: camp.platform, ctype: camp.ctype, spend,
        leads: leads.length, conv,
        costPerLead: leads.length ? spend / leads.length : null,
        convRate: leads.length ? Math.round((conv / leads.length) * 100) : 0,
      }
    }).sort((a, b) => b.leads - a.leads)
    const linked = candidates.filter((c) => c.campaignId != null && campaigns.some((k) => k.id === c.campaignId)).length
    const campaignSpend = campaigns.reduce((s, c) => s + (Number.isFinite(c.spend) ? c.spend : 0), 0)
    return {
      manual: manual.length, auto: auto.length,
      bySource: [...bySource.entries()].map(([label, value]) => ({ label, value })).sort((a, b) => b.value - a.value),
      perCampaign, linked, campaignSpend,
      costPerCampaignLead: linked ? campaignSpend / linked : null,
    }
  }, [candidates, campaigns])

  // Étape qui fait le plus perdre (plus fort volume d'arrêts).
  const worstStage = m.abandonsByStage.reduce<{ label: string; value: number } | null>((best, s) => (s.value > 0 && (!best || s.value > best.value) ? s : best), null)

  return (
    <div style={{ animation: 'crmUp .3s ease' }}>
      <div style={{ marginBottom: 22 }}>
        <p style={eyebrow}>Pilotage</p>
        <h1 style={h1}>Analyse</h1>
        <p style={{ fontSize: '14.5px', lineHeight: 1.6, color: '#8A847C', margin: '8px 0 0', maxWidth: '60ch' }}>Vue d'ensemble du recrutement : volume par emplacement, progression et clôtures par étape, motifs d'abandon et coûts.</p>
      </div>

      {/* KPIs */}
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 12, marginBottom: 16 }}>
        <Stat label="Candidats" value={m.total} />
        <Stat label="En cours" value={m.active} accent="#6b4420" />
        <Stat label="Signatures" value={m.success} accent="#1A6629" />
        <Stat label="Abandons" value={m.abandons} accent="#9B2C2C" />
        <Stat label="Taux de conversion" value={m.conv + ' %'} accent={ACCENT} />
      </div>

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(320px, 1fr))', gap: 16, alignItems: 'start' }}>
        <div style={card}><h3 style={cardTitle}>Candidats par emplacement</h3><Bars data={m.byZone} empty="Aucun candidat." /></div>
        <div style={card}><h3 style={cardTitle}>Candidats en cours par étape</h3><Bars data={m.byStage} indexColor empty="Aucun candidat en cours." /></div>
        <div style={card}><h3 style={cardTitle}>Clôtures par étape</h3><Bars data={m.closuresByStage} indexColor empty="Aucune clôture." /></div>
        <div style={card}><h3 style={cardTitle}>Motifs d'abandon</h3><Bars data={m.byReason} color="#9B2C2C" empty="Aucun abandon enregistré." /></div>
        <div style={card}><h3 style={cardTitle}>Répartition Hommes / Femmes</h3><Bars data={m.byGender} indexColor empty="Renseignez le sexe dans les fiches candidats." /></div>
        <div style={card}><h3 style={cardTitle}>Répartition par tranche d'âge</h3><Bars data={m.byAge} color="#6b4420" empty="Renseignez la tranche d'âge dans les fiches candidats." /></div>
      </div>

      {/* ---- Abandons du parcours : étape d'arrêt, motifs, évolution ---- */}
      <div style={{ marginTop: 26, marginBottom: 14 }}>
        <p style={eyebrow}>Funnel candidat</p>
        <h2 style={{ fontSize: '20px', fontWeight: 400, letterSpacing: '-.01em', margin: '4px 0 0' }}>Analyse des abandons</h2>
        <p style={{ fontSize: '13.5px', lineHeight: 1.6, color: '#8A847C', margin: '6px 0 0', maxWidth: '60ch' }}>Où les candidats arrêtent leur parcours, pour quels motifs et comment les abandons évoluent dans le temps — de quoi repérer l'étape qui fait le plus perdre.</p>
      </div>

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(320px, 1fr))', gap: 16, alignItems: 'start' }}>
        <div style={card}>
          <h3 style={cardTitle}>Abandons par étape</h3>
          <Bars data={m.abandonsByStage} color="#9B2C2C" empty="Aucun abandon enregistré." />
          {worstStage && <p style={{ fontSize: '11.5px', color: '#8A847C', margin: '12px 0 0', lineHeight: 1.5 }}>Étape la plus à risque : <b style={{ color: '#9B2C2C' }}>{worstStage.label}</b> ({worstStage.value} arrêt{worstStage.value > 1 ? 's' : ''}).</p>}
        </div>
        <div style={card}>
          <h3 style={cardTitle}>Principales raisons d'arrêt</h3>
          <Bars data={m.byReason} color="#9B2C2C" empty="Aucun abandon enregistré." />
        </div>
        <div style={card}>
          <h3 style={cardTitle}>Évolution des abandons</h3>
          <Bars data={m.abandonsOverTime} color="#6b4420" empty="Pas encore d'historique daté." />
        </div>
      </div>

      {/* Coûts de recrutement */}
      <div style={{ ...card, marginTop: 16 }}>
        <h3 style={cardTitle}>Coûts de recrutement</h3>
        <CostEditor settings={settings} onSettings={onSettings} />
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(160px, 1fr))', gap: 12, marginTop: 16 }}>
          <Stat label="Coût total" value={eur(grandTotal)} accent={ACCENT} small />
          <Stat label="Coût / signature" value={nSign ? eur(costPerSign) : '—'} accent="#1A6629" small />
          <Stat label="Coût / candidat" value={m.total ? eur(costPerLead) : '—'} accent="#6b4420" small />
        </div>
        <div style={{ marginTop: 16 }}>
          <Bars data={[
            { label: 'Fixe', value: costs.fixed },
            { label: `Primes signature (${nSign}×${eur(costs.sign)})`, value: signTotal },
            ...camps.map((c) => ({ label: `Pub · ${c.name}${c.provider ? ` — ${c.provider}` : ''}`, value: Number.isFinite(c.amount) ? c.amount : 0 })),
            { label: camps.length ? 'Publicité (hors campagnes)' : 'Publicité', value: costs.ads },
            { label: 'Foires & salons', value: costs.fairs },
          ]} indexColor money empty="Renseignez les coûts ci-dessus." />
        </div>
      </div>

      {/* Coût publicitaire par emplacement (campagnes des Paramètres → Publicité) */}
      {camps.length > 0 && (
        <div style={{ ...card, marginTop: 16 }}>
          <h3 style={cardTitle}>Publicité par emplacement</h3>
          <p style={{ fontSize: '12px', color: '#8A847C', margin: '0 0 14px', lineHeight: 1.5 }}>
            Le montant de chaque campagne est réparti à parts égales entre les emplacements cochés, puis rapproché des candidats reçus par emplacement.
          </p>
          {adByZone.rows.length === 0 ? (
            <div style={{ fontSize: '12.5px', color: '#B8B2A8', padding: '6px 0' }}>Aucune campagne n'a d'emplacement coché — cochez-les dans Paramètres → Publicité.</div>
          ) : (
            <div style={{ display: 'grid', gridTemplateColumns: '1fr auto auto auto', gap: '8px 18px', alignItems: 'baseline' }}>
              <span style={{ fontSize: '11px', letterSpacing: '.08em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600 }}>Emplacement</span>
              <span style={{ fontSize: '11px', letterSpacing: '.08em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, textAlign: 'right' }}>Dépense</span>
              <span style={{ fontSize: '11px', letterSpacing: '.08em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, textAlign: 'right' }}>Candidats</span>
              <span style={{ fontSize: '11px', letterSpacing: '.08em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, textAlign: 'right' }}>Coût pub / candidat</span>
              {adByZone.rows.map((r) => (
                <Fragment key={r.zone}>
                  <span style={{ fontSize: '13px', color: '#3A3833', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{r.zone}</span>
                  <span style={{ fontSize: '13px', fontWeight: 600, color: '#232220', textAlign: 'right' }}>{eur(r.amount)}</span>
                  <span style={{ fontSize: '13px', color: '#3A3833', textAlign: 'right' }}>{r.cand}</span>
                  <span style={{ fontSize: '13px', fontWeight: 600, color: r.per !== null ? ACCENT : '#B8B2A8', textAlign: 'right' }}>{r.per !== null ? eur(r.per) : '—'}</span>
                </Fragment>
              ))}
            </div>
          )}
          {adByZone.untargeted > 0 && (
            <p style={{ fontSize: '11.5px', color: '#8A847C', margin: '12px 0 0' }}>+ {eur(adByZone.untargeted)} de campagnes sans emplacement coché (comptés dans le coût total, sans répartition).</p>
          )}
        </div>
      )}

      {/* ---- Marketing : campagnes, source, manuel vs automatique ---- */}
      <div style={{ marginTop: 26, marginBottom: 14 }}>
        <p style={eyebrow}>Marketing</p>
        <h2 style={{ fontSize: '20px', fontWeight: 400, letterSpacing: '-.01em', margin: '4px 0 0' }}>Campagnes & provenance des candidats</h2>
        <p style={{ fontSize: '13.5px', lineHeight: 1.6, color: '#8A847C', margin: '6px 0 0', maxWidth: '60ch' }}>Leads par campagne, coût par lead, taux de conversion et répartition manuel / automatique. Les candidats saisis à la main et reliés à une campagne (Paramètres → Campagnes marketing) alimentent ces indicateurs.</p>
      </div>

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 12, marginBottom: 16 }}>
        <Stat label="Leads manuels" value={mk.manual} accent="#4B3F7A" />
        <Stat label="Leads automatiques" value={mk.auto} accent="#2E5E8C" />
        <Stat label="Reliés à une campagne" value={mk.linked} accent="#6b4420" />
        <Stat label="Budget campagnes" value={eur(mk.campaignSpend)} accent={ACCENT} small />
        <Stat label="Coût / lead campagne" value={mk.costPerCampaignLead !== null ? eur(mk.costPerCampaignLead) : '—'} accent="#1A6629" small />
      </div>

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(320px, 1fr))', gap: 16, alignItems: 'start' }}>
        <div style={card}>
          <h3 style={cardTitle}>Manuel vs automatique</h3>
          <Bars data={[{ label: 'Saisis manuellement', value: mk.manual }, { label: 'Leads automatiques (portail/landing)', value: mk.auto }]} indexColor empty="Aucun candidat." />
        </div>
        <div style={card}>
          <h3 style={cardTitle}>Candidats par provenance</h3>
          <Bars data={mk.bySource} indexColor empty="Aucune provenance renseignée." />
        </div>
      </div>

      {/* Performance par campagne */}
      <div style={{ ...card, marginTop: 16 }}>
        <h3 style={cardTitle}>Performance par campagne</h3>
        {mk.perCampaign.length === 0 ? (
          <div style={{ fontSize: '12.5px', color: '#B8B2A8', padding: '6px 0' }}>Aucune campagne. Créez-en dans Paramètres → Campagnes marketing, puis reliez-y vos candidats.</div>
        ) : (
          <div style={{ display: 'grid', gridTemplateColumns: '1fr auto auto auto auto', gap: '8px 16px', alignItems: 'baseline' }}>
            <span style={hcell}>Campagne</span>
            <span style={{ ...hcell, textAlign: 'right' }}>Leads</span>
            <span style={{ ...hcell, textAlign: 'right' }}>Dépense</span>
            <span style={{ ...hcell, textAlign: 'right' }}>Coût / lead</span>
            <span style={{ ...hcell, textAlign: 'right' }}>Conversion</span>
            {mk.perCampaign.map((r) => (
              <Fragment key={r.id}>
                <span style={{ fontSize: '13px', color: '#3A3833', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{r.name}{r.platform ? <span style={{ color: '#B8B2A8' }}> · {r.platform}</span> : null}</span>
                <span style={{ fontSize: '13px', color: '#3A3833', textAlign: 'right' }}>{r.leads}</span>
                <span style={{ fontSize: '13px', fontWeight: 600, color: '#232220', textAlign: 'right' }}>{eur(r.spend)}</span>
                <span style={{ fontSize: '13px', fontWeight: 600, color: r.costPerLead !== null ? ACCENT : '#B8B2A8', textAlign: 'right' }}>{r.costPerLead !== null ? eur(r.costPerLead) : '—'}</span>
                <span style={{ fontSize: '13px', fontWeight: 600, color: '#1A6629', textAlign: 'right' }}>{r.leads ? r.convRate + ' %' : '—'}</span>
              </Fragment>
            ))}
          </div>
        )}
        <p style={{ fontSize: '11.5px', color: '#8A847C', margin: '14px 0 0', lineHeight: 1.5 }}>Le coût par lead rapporte la dépense de la campagne au nombre de candidats qui y sont rattachés. La conversion compte les candidats aboutis (boutique ouverte) ou marqués « Converti ».</p>
      </div>

      {/* Analyse géographique par campagne : carte OSM, distances, régions. */}
      <GeoSection campaigns={campaigns} />
    </div>
  )
}

const hcell: React.CSSProperties = { fontSize: '11px', letterSpacing: '.08em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600 }

function Stat({ label, value, accent, small }: { label: string; value: number | string; accent?: string; small?: boolean }) {
  return (
    <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 14, padding: '15px 17px' }}>
      <div style={{ fontSize: '11.5px', color: '#8A847C', fontWeight: 500, marginBottom: 6 }}>{label}</div>
      <div style={{ fontSize: small ? '20px' : '28px', fontWeight: 400, letterSpacing: '-.02em', color: accent ?? '#232220' }}>{value}</div>
    </div>
  )
}

/** Barres horizontales minimalistes. */
function Bars({ data, color, indexColor, money, empty }: { data: { label: string; value: number }[]; color?: string; indexColor?: boolean; money?: boolean; empty?: string }) {
  const max = Math.max(1, ...data.map((d) => d.value))
  const shown = data.filter((d) => d.value > 0 || !money)
  if (shown.length === 0 || shown.every((d) => d.value === 0)) return <div style={{ fontSize: '12.5px', color: '#B8B2A8', padding: '6px 0' }}>{empty ?? 'Aucune donnée.'}</div>
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
      {shown.map((d, i) => (
        <div key={d.label + i}>
          <div style={{ display: 'flex', justifyContent: 'space-between', gap: 10, marginBottom: 4 }}>
            <span style={{ fontSize: '12.5px', color: '#3A3833', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{d.label}</span>
            <span style={{ fontSize: '12.5px', fontWeight: 600, color: '#232220', flex: '0 0 auto' }}>{money ? eur(d.value) : d.value}</span>
          </div>
          <div style={{ height: 8, borderRadius: 999, background: '#F1ECE4', overflow: 'hidden' }}>
            <div style={{ height: '100%', width: Math.max(2, (d.value / max) * 100) + '%', borderRadius: 999, background: indexColor ? SERIES[i % SERIES.length] : (color ?? ACCENT), transition: 'width .35s ease' }} />
          </div>
        </div>
      ))}
    </div>
  )
}

function CostEditor({ settings, onSettings }: { settings: AiSettings; onSettings: (s: AiSettings) => void }) {
  const [fixed, setFixed] = useState(String(settings.costFixed ?? ''))
  const [sign, setSign] = useState(String(settings.costSignature ?? ''))
  const [ads, setAds] = useState(String(settings.costAds ?? ''))
  const [fairs, setFairs] = useState(String(settings.costFairs ?? ''))
  const [saving, setSaving] = useState(false)
  const [msg, setMsg] = useState('')
  const num = (v: string) => { const n = parseFloat(v.replace(',', '.')); return isFinite(n) ? n : 0 }
  const save = async () => {
    setSaving(true); setMsg('')
    const r = await saveSettings({ costFixed: num(fixed), costSignature: num(sign), costAds: num(ads), costFairs: num(fairs) })
    setSaving(false)
    if (r) { onSettings(r); setMsg('Enregistré ✓') } else setMsg('Échec')
  }
  const field = (label: string, hint: string, v: string, set: (x: string) => void) => (
    <div>
      <label style={{ display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 6 }}>{label}</label>
      <div style={{ position: 'relative' }}>
        <input inputMode="decimal" value={v} onChange={(e) => set(e.target.value)} placeholder="0" style={{ width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: '#232220', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '10px 28px 10px 12px' }} />
        <span style={{ position: 'absolute', right: 11, top: '50%', transform: 'translateY(-50%)', fontSize: '13px', color: '#B8B2A8' }}>€</span>
      </div>
      <div style={{ fontSize: '10.5px', color: '#B8B2A8', marginTop: 4 }}>{hint}</div>
    </div>
  )
  return (
    <div>
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(160px, 1fr))', gap: 12 }}>
        {field('Coût fixe', 'Salaires, outils, structure', fixed, setFixed)}
        {field('Prime à la signature', 'Par signature de franchise', sign, setSign)}
        {field('Publicité', 'Hors campagnes (Paramètres → Publicité)', ads, setAds)}
        {field('Foires & salons', 'Stands, déplacements', fairs, setFairs)}
      </div>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'flex-end', gap: 12, marginTop: 12 }}>
        {msg && <span style={{ fontSize: '12.5px', fontWeight: 500, color: msg.includes('✓') ? '#1A6629' : '#9B2C2C' }}>{msg}</span>}
        <button onClick={save} disabled={saving} style={{ background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '9px 18px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT, opacity: saving ? 0.6 : 1 }}>{saving ? 'Enregistrement…' : 'Enregistrer les coûts'}</button>
      </div>
    </div>
  )
}
