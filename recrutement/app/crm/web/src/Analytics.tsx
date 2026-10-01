import { Fragment, useEffect, useMemo, useState } from 'react'
import { type Candidate, type Stage, isSuccessClosure, isConverted, stopStage, AGE_BRACKETS, PENDING_ZONE } from './data'
import { saveSettings, chatStats, type AiSettings, type Campaign, type ChatStats } from './api'
import GeoSection from './GeoAnalysis'
import ImmersionSection from './ImmersionStats'
import CoutOuverture from './CoutOuverture'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"
// Palette des graphiques (validée daltonisme + contraste) : une teinte par
// graphique, l'emphase rubis ne montre que l'information clé.
const DATA_HUE = '#A02D3E'    // rubis données
const DATA_PALE = '#E4CBCF'   // en retrait (l'emphase est ailleurs)
const DATA_GRAY = '#D8D2C7'   // « non renseigné » / hors catégorie
const DATA_TRACK = '#F1ECE4'  // rail des barres
const DATA_RED = '#9B2C2C'    // abandons
const DATA_GOLD = '#C9973B'   // 2e série (jauge Hommes/Femmes)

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

export default function Analytics({ candidates, stages, settings, onSettings, campaigns = [], lieux = [] }: {
  candidates: Candidate[]; stages: Stage[]; settings: AiSettings; onSettings: (s: AiSettings) => void; campaigns?: Campaign[]
  /** Emplacements (id + libellé) : les magasins des campagnes. */
  lieux?: { id: number; label: string }[]
}) {
  // Chatbox : le pouls des 30 derniers jours (messages, candidats actifs, non-lus).
  const [chat, setChat] = useState<ChatStats | null>(null)
  useEffect(() => { void chatStats().then(setChat) }, [])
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
    const byGender = {
      h: candidates.filter((c) => c.gender === 'homme').length,
      f: candidates.filter((c) => c.gender === 'femme').length,
      nr: candidates.filter((c) => !c.gender).length,
    }
    const byAge = [
      ...AGE_BRACKETS.map((b) => ({ label: b, value: candidates.filter((c) => c.ageBracket === b).length, gray: false })),
      { label: 'N. r.', value: candidates.filter((c) => !c.ageBracket).length, gray: true },
    ]
    // Sous-titres des KPI : encodés ce mois-ci, part d'archivages automatiques.
    const now = new Date()
    const ymKey = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`
    const newThisMonth = candidates.filter((c) => (c.createdAt || '').slice(0, 7) === ymKey).length
    const autoArch = abandons.filter((c) => c.autoArchived).length
    return {
      total, active: active.length, success: success.length, abandons: abandons.length,
      conv: total ? Math.round((success.length / total) * 100) : 0,
      byZone: [...byZone.entries()].map(([label, value]) => ({ label, value })).sort((a, b) => b.value - a.value),
      byStage, closuresByStage, abandonsByStage, abandonsOverTime: overTime,
      byReason: [...byReason.entries()].map(([label, value]) => ({ label, value })).sort((a, b) => b.value - a.value),
      byGender, byAge, newThisMonth, autoArch,
    }
  }, [candidates, stages])

  const nSign = m.success || 0
  const costs = { fixed: settings.costFixed ?? 0, sign: settings.costSignature ?? 0, ads: settings.costAds ?? 0, fairs: settings.costFairs ?? 0 }
  const signTotal = costs.sign * nSign
  // UNE liste de campagnes (Paramètres généraux → Campagnes) : la même sert au coût par
  // lead et au total des coûts de recrutement. L'ancienne liste « Publicité »
  // y a été reprise côté serveur.
  const camps = campaigns.filter((c) => c && c.name)
  const campsTotal = camps.reduce((s, c) => s + (Number.isFinite(c.spend) ? c.spend : 0), 0)
  const grandTotal = costs.fixed + signTotal + costs.ads + costs.fairs + campsTotal
  const costPerSign = nSign ? grandTotal / nSign : 0
  const costPerLead = m.total ? grandTotal / m.total : 0

  // Dépense par emplacement : le coût d'une campagne est réparti à parts
  // égales entre ses magasins ; sans magasin → « non ciblé ». Les candidats
  // d'un emplacement se comptent par rattachement (oppId), à défaut par libellé.
  const normZone = (s: string) => s.replace(/\s*[—–-]\s*$/, '').trim().toLowerCase()
  const adByZone = (() => {
    const spend = new Map<number, number>()
    let untargeted = 0
    camps.forEach((c) => {
      const ids = (c.emplacementIds ?? (c.emplacementId != null ? [c.emplacementId] : [])).filter((id) => lieux.some((l) => l.id === id))
      const amount = Number.isFinite(c.spend) ? c.spend : 0
      if (ids.length === 0) { untargeted += amount; return }
      ids.forEach((id) => spend.set(id, (spend.get(id) ?? 0) + amount / ids.length))
    })
    const rows = [...spend.entries()].map(([id, amount]) => {
      const l = lieux.find((x) => x.id === id)!
      const cand = candidates.filter((c) => c.oppId === id || (c.oppId == null && !!c.zone && normZone(c.zone) === normZone(l.label))).length
      return { zone: l.label, amount, cand, per: cand > 0 ? amount / cand : null }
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
        <p style={eyebrow}>En détail</p>
        <h2 style={{ ...h1, fontSize: '24px' }}>Volumes, étapes et motifs</h2>
        <p style={{ fontSize: '14.5px', lineHeight: 1.6, color: '#8A847C', margin: '8px 0 0', maxWidth: '60ch' }}>Vue d'ensemble du recrutement : volume par emplacement, progression et clôtures par étape, motifs d'abandon et coûts.</p>
      </div>

      {/* KPIs */}
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 12, marginBottom: 16 }}>
        <Stat label="Candidats" value={m.total} sub={m.newThisMonth > 0 ? `+${m.newThisMonth} ce mois` : undefined} subColor="#1A6629" />
        <Stat label="En cours" value={m.active} accent="#6b4420" />
        <Stat label="Signatures" value={m.success} accent="#1A6629" />
        <Stat label="Abandons" value={m.abandons} accent="#9B2C2C" sub={m.autoArch > 0 ? `dont ${m.autoArch} automatique${m.autoArch > 1 ? 's' : ''}` : undefined} subColor="#9B2C2C" />
        <Stat label="Taux de conversion" value={m.conv + ' %'} accent={ACCENT} />
      </div>

      {/* Chatbox : activité des 30 derniers jours (l'accusé automatique est exclu). */}
      {chat && (chat.messages30 > 0 || chat.nonLus > 0) && (
        <div style={{ ...card, marginBottom: 16 }}>
          <h3 style={cardTitle}>💬 Chatbox — 30 derniers jours</h3>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 12 }}>
            <Stat small label="Messages échangés" value={chat.messages30} />
            <Stat small label="Candidats ayant écrit" value={chat.candidats30} accent="#6b4420" />
            <Stat small label="Messages de candidats" value={chat.duCandidat30} accent={ACCENT} />
            <Stat small label="Non lus (à traiter)" value={chat.nonLus} accent={chat.nonLus > 0 ? DATA_GOLD : '#1A6629'} />
          </div>
        </div>
      )}

      {/* Colonnes avec axe + emphase : seule l'étape la plus chargée est en rubis. */}
      <div style={card}>
        <h3 style={cardTitle}>Candidats en cours par étape</h3>
        <Cols data={m.byStage} empty="Aucun candidat en cours." />
        {(() => {
          const hot = m.byStage.reduce<{ label: string; value: number } | null>((b, s) => (s.value > 0 && (!b || s.value > b.value) ? s : b), null)
          return hot ? (
            <p style={{ fontSize: '11.5px', color: '#8A847C', margin: '14px 0 0', lineHeight: 1.5 }}>
              <b style={{ color: DATA_HUE }}>{hot.value} candidat{hot.value > 1 ? 's' : ''} en « {hot.label} »</b>
              {m.active > 0 ? ` — ${Math.round((hot.value / m.active) * 100)} % des candidats en cours.` : '.'}
            </p>
          ) : null
        })()}
      </div>

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(360px, 1fr))', gap: 16, alignItems: 'start', marginTop: 16 }}>
        <div style={card}>
          <h3 style={cardTitle}>Profil des candidats</h3>
          {(() => {
            const { h, f, nr } = m.byGender
            const tot = h + f + nr
            if (tot === 0) return <div style={{ fontSize: '12.5px', color: '#B8B2A8', padding: '6px 0' }}>Aucun candidat.</div>
            const pc = (n: number) => Math.round((n / tot) * 100)
            return (
              <>
                <div style={{ display: 'flex', justifyContent: 'space-between', gap: 10, fontSize: '12.5px', color: '#3A3833', marginBottom: 7 }}>
                  <span><b style={{ fontSize: '15px', color: '#232220' }}>{h}</b> Hommes · {pc(h)} %</span>
                  <span>{pc(f)} % · Femmes <b style={{ fontSize: '15px', color: '#232220' }}>{f}</b></span>
                </div>
                <div style={{ display: 'flex', height: 18, gap: 2, borderRadius: 6, overflow: 'hidden', marginBottom: 6 }}>
                  {h > 0 && <div style={{ width: `${(h / tot) * 100}%`, background: DATA_HUE }} />}
                  {f > 0 && <div style={{ width: `${(f / tot) * 100}%`, background: DATA_GOLD }} />}
                  {nr > 0 && <div style={{ width: `${(nr / tot) * 100}%`, background: DATA_GRAY }} />}
                </div>
                {nr > 0 && <div style={{ fontSize: '11px', color: '#B8B2A8', marginBottom: 18 }}>{nr} fiche{nr > 1 ? 's' : ''} sans profil renseigné (gris)</div>}
              </>
            )
          })()}
          <Cols data={m.byAge} height={130} empty="Renseignez la tranche d'âge dans les fiches candidats." />
          {(() => {
            const hot = m.byAge.filter((a) => !a.gray).reduce<{ label: string; value: number } | null>((b, s) => (s.value > 0 && (!b || s.value > b.value) ? s : b), null)
            return hot && m.total > 0 ? (
              <p style={{ fontSize: '11.5px', color: '#8A847C', margin: '14px 0 0', lineHeight: 1.5 }}>
                Le cœur du recrutement : <b style={{ color: DATA_HUE }}>{hot.label} ans</b> ({Math.round((hot.value / m.total) * 100)} % des candidats).
              </p>
            ) : null
          })()}
        </div>
        <div style={card}>
          <h3 style={cardTitle}>Abandons : évolution et motifs</h3>
          <LineChart data={m.abandonsOverTime} />
          <div style={{ marginTop: 18 }}>
            <Bars data={m.byReason} color={DATA_RED} pct empty="Aucun abandon enregistré." />
          </div>
        </div>
      </div>

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(320px, 1fr))', gap: 16, alignItems: 'start', marginTop: 16 }}>
        <div style={card}><h3 style={cardTitle}>Candidats par emplacement</h3><Bars data={m.byZone} pct grayLabels={[PENDING_ZONE]} empty="Aucun candidat." /></div>
        <div style={card}><h3 style={cardTitle}>Clôtures par étape</h3><Bars data={m.closuresByStage} empty="Aucune clôture." /></div>
      </div>

      {/* ---- Abandons du parcours : étape d'arrêt exacte ---- */}
      <div style={{ marginTop: 26, marginBottom: 14 }}>
        <p style={eyebrow}>Funnel candidat</p>
        <h2 style={{ fontSize: '20px', fontWeight: 400, letterSpacing: '-.01em', margin: '4px 0 0' }}>Analyse des abandons</h2>
        <p style={{ fontSize: '13.5px', lineHeight: 1.6, color: '#8A847C', margin: '6px 0 0', maxWidth: '60ch' }}>Où les candidats arrêtent leur parcours — de quoi repérer l'étape qui fait le plus perdre (motifs et évolution ci-dessus).</p>
      </div>

      <div style={card}>
        <h3 style={cardTitle}>Abandons par étape</h3>
        <Cols data={m.abandonsByStage} color={DATA_RED} pale="#E8CFCF" empty="Aucun abandon enregistré." />
        {worstStage && <p style={{ fontSize: '11.5px', color: '#8A847C', margin: '14px 0 0', lineHeight: 1.5 }}>Étape la plus à risque : <b style={{ color: DATA_RED }}>{worstStage.label}</b> ({worstStage.value} arrêt{worstStage.value > 1 ? 's' : ''} sur {m.abandons}).</p>}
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
            ...camps.map((c) => ({ label: `Campagne · ${c.name}${c.platform ? ` — ${c.platform}` : ''}`, value: Number.isFinite(c.spend) ? c.spend : 0 })),
            { label: camps.length ? 'Publicité (hors campagnes)' : 'Publicité', value: costs.ads },
            { label: 'Foires & salons', value: costs.fairs },
          ]} money empty="Renseignez les coûts ci-dessus." />
        </div>
      </div>

      {/* Coût des campagnes par emplacement (Paramètres généraux → Campagnes) */}
      {camps.length > 0 && (
        <div style={{ ...card, marginTop: 16 }}>
          <h3 style={cardTitle}>Campagnes par emplacement</h3>
          <p style={{ fontSize: '12px', color: '#8A847C', margin: '0 0 14px', lineHeight: 1.5 }}>
            Le coût de chaque campagne est réparti à parts égales entre ses magasins, puis rapproché des candidats de chaque emplacement.
          </p>
          {adByZone.rows.length === 0 ? (
            <div style={{ fontSize: '12.5px', color: '#B8B2A8', padding: '6px 0' }}>Aucune campagne n'a de magasin — ajoutez-les dans Paramètres → Paramètres généraux → Campagnes.</div>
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
            <p style={{ fontSize: '11.5px', color: '#8A847C', margin: '12px 0 0' }}>+ {eur(adByZone.untargeted)} de campagnes sans magasin (comptés dans le coût total, sans répartition).</p>
          )}
        </div>
      )}

      {/* ---- Marketing : campagnes, source, manuel vs automatique ---- */}
      <div style={{ marginTop: 26, marginBottom: 14 }}>
        <p style={eyebrow}>Marketing</p>
        <h2 style={{ fontSize: '20px', fontWeight: 400, letterSpacing: '-.01em', margin: '4px 0 0' }}>Campagnes & provenance des candidats</h2>
        <p style={{ fontSize: '13.5px', lineHeight: 1.6, color: '#8A847C', margin: '6px 0 0', maxWidth: '60ch' }}>Leads par campagne, coût par lead, taux de conversion et répartition manuel / automatique. Les candidats saisis à la main et reliés à une campagne (Paramètres → Paramètres généraux → Campagnes) alimentent ces indicateurs.</p>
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
          <Bars data={[{ label: 'Saisis manuellement', value: mk.manual }, { label: 'Leads automatiques (portail/landing)', value: mk.auto }]} empty="Aucun candidat." />
        </div>
        <div style={card}>
          <h3 style={cardTitle}>Candidats par provenance</h3>
          <Bars data={mk.bySource} pct empty="Aucune provenance renseignée." />
        </div>
      </div>

      {/* Performance par campagne */}
      <div style={{ ...card, marginTop: 16 }}>
        <h3 style={cardTitle}>Performance par campagne</h3>
        {mk.perCampaign.length === 0 ? (
          <div style={{ fontSize: '12.5px', color: '#B8B2A8', padding: '6px 0' }}>Aucune campagne. Créez-en dans Paramètres → Paramètres généraux → Campagnes, puis reliez-y vos candidats.</div>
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

      {/* Ce qu'une ouverture a réellement coûté : le direct, le tunnel
          complet, et l'écart entre les deux. */}
      <CoutOuverture candidates={candidates} settings={settings} campaigns={campaigns} />

      {/* Immersion : lecture du score et calibrage des accompagnants. La
          section se retire d'elle-même tant qu'aucune journée n'existe. */}
      <ImmersionSection />

      {/* Analyse géographique par campagne : carte OSM, distances, régions. */}
      <GeoSection campaigns={campaigns} />
    </div>
  )
}

const hcell: React.CSSProperties = { fontSize: '11px', letterSpacing: '.08em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600 }

function Stat({ label, value, accent, small, sub, subColor }: { label: string; value: number | string; accent?: string; small?: boolean; sub?: string; subColor?: string }) {
  return (
    <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 14, padding: '15px 17px' }}>
      <div style={{ fontSize: '11.5px', color: '#8A847C', fontWeight: 500, marginBottom: 6 }}>{label}</div>
      <div style={{ fontSize: small ? '20px' : '28px', fontWeight: 400, letterSpacing: '-.02em', color: accent ?? '#232220' }}>{value}</div>
      {sub && <div style={{ fontSize: '11px', fontWeight: 600, marginTop: 4, color: subColor ?? '#8A847C' }}>{sub}</div>}
    </div>
  )
}

/** Barres horizontales : rail complet, une seule teinte, valeur (et part en %)
 *  alignées à droite en colonne — la couleur ne code plus le rang. */
function Bars({ data, color = DATA_HUE, money, pct, grayLabels, empty }: {
  data: { label: string; value: number }[]; color?: string; money?: boolean; pct?: boolean; grayLabels?: string[]; empty?: string
}) {
  const max = Math.max(1, ...data.map((d) => d.value))
  const total = data.reduce((s, d) => s + d.value, 0)
  const shown = data.filter((d) => d.value > 0 || !money)
  if (shown.length === 0 || shown.every((d) => d.value === 0)) return <div style={{ fontSize: '12.5px', color: '#B8B2A8', padding: '6px 0' }}>{empty ?? 'Aucune donnée.'}</div>
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 11 }}>
      {shown.map((d, i) => {
        const gray = grayLabels?.includes(d.label)
        return (
          <div key={d.label + i} style={{ display: 'grid', gridTemplateColumns: 'minmax(110px, 185px) 1fr auto', gap: 12, alignItems: 'center' }}>
            <span title={d.label} style={{ fontSize: '12.5px', color: gray ? '#8A847C' : '#3A3833', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{d.label}</span>
            <div style={{ height: 14, borderRadius: '0 4px 4px 0', background: DATA_TRACK, overflow: 'hidden' }}>
              <div style={{ height: '100%', width: `${d.value > 0 ? Math.max(2, (d.value / max) * 100) : 0}%`, borderRadius: '0 4px 4px 0', background: gray ? DATA_GRAY : color, transition: 'width .35s ease' }} />
            </div>
            <span style={{ fontSize: '12.5px', fontWeight: 600, color: d.value === 0 ? '#B8B2A8' : '#232220', fontVariantNumeric: 'tabular-nums', textAlign: 'right', whiteSpace: 'nowrap' }}>
              {money ? eur(d.value) : d.value}
              {pct && total > 0 && !money && <span style={{ fontWeight: 400, color: '#8A847C', marginLeft: 6 }}>{Math.round((d.value / total) * 100)} %</span>}
            </span>
          </div>
        )
      })}
    </div>
  )
}

/** Colonnes verticales : axe gradué, grille discrète, emphase automatique sur
 *  le maximum (rubis) — le reste en retrait, le « non renseigné » en gris. */
function Cols({ data, color = DATA_HUE, pale = DATA_PALE, height = 190, empty }: {
  data: { label: string; value: number; gray?: boolean }[]; color?: string; pale?: string; height?: number; empty?: string
}) {
  const max = Math.max(...data.map((d) => d.value), 0)
  if (max === 0) return <div style={{ fontSize: '12.5px', color: '#B8B2A8', padding: '6px 0' }}>{empty ?? 'Aucune donnée.'}</div>
  const step = max <= 4 ? 1 : Math.ceil(max / 3)
  const top = Math.ceil(max / step) * step
  const ticks: number[] = []
  for (let t = 0; t <= top; t += step) ticks.push(t)
  const plot = height - 26   // place pour la valeur au-dessus de la colonne
  return (
    <div style={{ paddingLeft: 26 }}>
      <div style={{ position: 'relative', height, borderBottom: '1px solid #E4DED4' }}>
        {ticks.map((t) => (
          <div key={t} style={{ position: 'absolute', left: 0, right: 0, bottom: (t / top) * plot, height: 1, background: t === 0 ? 'transparent' : '#EFEAE2' }}>
            <span style={{ position: 'absolute', right: '100%', paddingRight: 8, top: -6, fontSize: '11px', color: '#B8B2A8', fontVariantNumeric: 'tabular-nums' }}>{t}</span>
          </div>
        ))}
        <div style={{ position: 'absolute', inset: 0, display: 'flex', alignItems: 'flex-end', gap: 16, padding: '0 8px' }}>
          {data.map((d, i) => (
            <div key={d.label + i} style={{ flex: 1, minWidth: 0, display: 'flex', flexDirection: 'column', alignItems: 'center', justifyContent: 'flex-end', gap: 6 }}>
              <span style={{ fontSize: '12.5px', fontWeight: 600, color: d.gray ? '#8A847C' : d.value === max ? color : d.value === 0 ? '#B8B2A8' : '#232220' }}>{d.value}</span>
              <div style={{ width: '100%', maxWidth: 40, height: Math.max(d.value === 0 ? 2 : 3, Math.round((d.value / top) * plot)), borderRadius: '4px 4px 0 0', background: d.gray ? DATA_GRAY : d.value === max ? color : pale }} />
            </div>
          ))}
        </div>
      </div>
      <div style={{ display: 'flex', gap: 16, padding: '8px 8px 0' }}>
        {data.map((d, i) => <span key={i} style={{ flex: 1, minWidth: 0, textAlign: 'center', fontSize: '11px', color: '#8A847C', lineHeight: 1.3 }}>{d.label}</span>)}
      </div>
    </div>
  )
}

/** Courbe mensuelle : trait 2px, aire légère, point terminal, axe 0..max propre. */
function LineChart({ data, color = DATA_RED, height = 150 }: { data: { label: string; value: number }[]; color?: string; height?: number }) {
  if (data.length < 2) return <div style={{ fontSize: '12.5px', color: '#B8B2A8', padding: '6px 0' }}>Pas encore d'historique daté.</div>
  const W = 340, H = height, padL = 34, padR = 14, padT = 12, padB = 8
  const max = Math.max(...data.map((d) => d.value), 1)
  const step = max <= 4 ? 1 : Math.ceil(max / 3)
  const top = Math.ceil(max / step) * step
  const x = (i: number) => padL + (i * (W - padL - padR)) / (data.length - 1)
  const y = (v: number) => padT + (1 - v / top) * (H - padT - padB)
  const pts = data.map((d, i) => `${x(i)},${y(d.value)}`).join(' ')
  const last = data[data.length - 1]
  const ticks: number[] = []
  for (let t = 0; t <= top; t += step) ticks.push(t)
  return (
    <div>
      <svg width="100%" viewBox={`0 0 ${W} ${H}`} style={{ display: 'block' }}>
        {ticks.map((t) => (
          <g key={t}>
            <line x1={padL} x2={W - padR} y1={y(t)} y2={y(t)} stroke={t === 0 ? '#E4DED4' : '#EFEAE2'} strokeWidth={1} />
            <text x={padL - 8} y={y(t) + 4} textAnchor="end" fontSize={11} fill="#B8B2A8">{t}</text>
          </g>
        ))}
        <polygon points={`${pts} ${x(data.length - 1)},${y(0)} ${x(0)},${y(0)}`} fill={color} opacity={0.08} />
        <polyline points={pts} fill="none" stroke={color} strokeWidth={2} strokeLinejoin="round" strokeLinecap="round" />
        <circle cx={x(data.length - 1)} cy={y(last.value)} r={5} fill={color} stroke="#fff" strokeWidth={2} />
      </svg>
      <div style={{ display: 'flex', justifyContent: 'space-between', padding: `4px ${padR}px 0 ${padL}px` }}>
        {data.map((d, i) => <span key={i} style={{ fontSize: '11px', color: '#8A847C' }}>{d.label}</span>)}
      </div>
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
        {field('Publicité', 'Hors campagnes (Paramètres généraux → Campagnes)', ads, setAds)}
        {field('Foires & salons', 'Stands, déplacements', fairs, setFairs)}
      </div>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'flex-end', gap: 12, marginTop: 12 }}>
        {msg && <span style={{ fontSize: '12.5px', fontWeight: 500, color: msg.includes('✓') ? '#1A6629' : '#9B2C2C' }}>{msg}</span>}
        <button onClick={save} disabled={saving} style={{ background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '9px 18px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT, opacity: saving ? 0.6 : 1 }}>{saving ? 'Enregistrement…' : 'Enregistrer les coûts'}</button>
      </div>
    </div>
  )
}
