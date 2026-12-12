/**
 * Coût d'ouverture — ce qu'une boutique ouverte a réellement coûté.
 *
 * Deux chiffres côte à côte, et c'est leur ÉCART qui est l'information :
 *
 *  · le coût DIRECT — sa part de la campagne qui l'a amené, plus les frais
 *    de signature. Traçable, attribuable, et largement sous-estimé ;
 *  · sa part du TUNNEL COMPLET — tous les frais de la période divisés par le
 *    nombre d'ouvertures. Y compris l'argent dépensé sur les dossiers qui
 *    n'ont jamais signé, parce qu'il a bien fallu les traiter pour arriver
 *    à celui-là.
 *
 * L'écart entre les deux chiffre ce que coûtent les huit dossiers sur dix
 * qui ne donnent pas suite. C'est le seul chiffre qui dit combien coûte
 * vraiment une ouverture, et il ne se lit nulle part ailleurs.
 */
import type { Candidate } from './data'
import { isSuccessClosure } from './data'
import type { AiSettings, Campaign } from './api'

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const AMBRE = '#8A6215'
const MUT = '#7A736A'
const BD = 'rgba(34,34,34,.1)'

const eyebrow: React.CSSProperties = { fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 400, margin: 0 }
const card: React.CSSProperties = { background: '#fff', border: '1px solid ' + BD, borderRadius: 12, padding: '18px 20px' }
const cardTitle: React.CSSProperties = { fontSize: '13px', fontWeight: 400, color: '#1C1A17', margin: '0 0 14px' }
const th: React.CSSProperties = { textAlign: 'left', fontSize: '10.5px', letterSpacing: '.1em', textTransform: 'uppercase', color: MUT, fontWeight: 400, padding: '0 10px 9px', borderBottom: '1px solid ' + BD }
const td: React.CSSProperties = { padding: '11px 10px', borderBottom: '1px solid rgba(34,34,34,.06)', fontSize: '12.5px' }

const eur = (n: number) => new Intl.NumberFormat('fr-BE', { maximumFractionDigits: 0 }).format(Math.round(n)) + ' €'

function Stat({ label, value, accent, aide }: { label: string; value: string | number; accent?: string; aide?: string }) {
  return (
    <div style={card} title={aide}>
      <div style={{ fontSize: '24px', fontWeight: 700, letterSpacing: '-.02em', color: accent ?? '#1C1A17' }}>{value}</div>
      <div style={{ fontSize: '11.5px', color: MUT, marginTop: 3, lineHeight: 1.4 }}>{label}</div>
    </div>
  )
}

export default function CoutOuverture({ candidates, settings, campaigns }: {
  candidates: Candidate[]; settings: AiSettings; campaigns: Campaign[]
}) {
  const ouvertures = candidates.filter((c) => c.closed && isSuccessClosure(c.closureReason))
  const leads = candidates.length

  const fixe = settings.costFixed ?? 0
  const parSignature = settings.costSignature ?? 0
  const pub = settings.costAds ?? 0
  const salons = settings.costFairs ?? 0
  const budgetCampagnes = campaigns.reduce((s, c) => s + (Number.isFinite(c.spend) ? c.spend : 0), 0)
  // Tout ce qui a été engagé : les frais de structure, la publicité, les
  // salons, le budget des campagnes, et les frais de signature réellement
  // encourus (un par ouverture).
  const total = fixe + pub + salons + budgetCampagnes + parSignature * ouvertures.length
  const partTunnel = ouvertures.length ? total / ouvertures.length : 0

  /** Le coût directement rattachable à UNE ouverture. */
  const direct = (c: Candidate) => {
    const camp = campaigns.find((k) => k.id === c.campaignId)
    if (!camp) return { part: 0, campagne: null as string | null }
    const leadsCamp = candidates.filter((x) => x.campaignId === camp.id).length
    const depense = Number.isFinite(camp.spend) ? camp.spend : 0
    return { part: leadsCamp ? depense / leadsCamp : 0, campagne: camp.name }
  }

  const lignes = ouvertures.map((c) => {
    const d = direct(c)
    const coutDirect = d.part + parSignature
    return {
      nom: c.name, zone: c.zone || '—', campagne: d.campagne,
      quand: c.closedDate || '',
      coutDirect, ecart: partTunnel - coutDirect,
    }
  }).sort((a, b) => (b.quand || '').localeCompare(a.quand || ''))

  const directMoyen = lignes.length ? lignes.reduce((s, l) => s + l.coutDirect, 0) / lignes.length : 0
  const penetration = leads ? (ouvertures.length / leads) * 100 : 0
  const rattachees = ouvertures.filter((c) => campaigns.some((k) => k.id === c.campaignId)).length

  if (!candidates.length) return null

  return (
    <>
      <div style={{ marginTop: 26, marginBottom: 14 }}>
        <p style={eyebrow}>Rentabilité</p>
        <h2 style={{ fontSize: '20px', fontWeight: 400, letterSpacing: '-.01em', margin: '4px 0 0' }}>Coût d'ouverture d'une boutique</h2>
      </div>

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(160px, 1fr))', gap: 12, marginBottom: 16 }}>
        <Stat label="leads encodés" value={leads} />
        <Stat label={`ouverture${ouvertures.length > 1 ? 's' : ''} (boutique ouverte)`} value={ouvertures.length} accent={VERT} />
        <Stat label="taux de pénétration des leads"
          value={ouvertures.length ? penetration.toFixed(1) + ' %' : '—'}
          accent={ACCENT}
          aide="Part des leads encodés qui aboutissent à une ouverture — y compris les leads récents qui n'ont pas encore eu le temps d'aboutir." />
        <Stat label={ouvertures.length ? `soit 1 ouverture pour ${Math.round(leads / ouvertures.length)} leads` : 'aucune ouverture pour l’instant'}
          value={ouvertures.length ? `1 / ${Math.round(leads / ouvertures.length)}` : '—'} />
      </div>

      {ouvertures.length === 0 ? (
        <div style={{ ...card, color: MUT, fontSize: '13px', lineHeight: 1.6 }}>
          Aucun parcours abouti pour l'instant.
        </div>
      ) : (
        <div style={{ display: 'grid', gap: 16 }}>
          <div style={card}>
            <h3 style={cardTitle} title={"Le coût direct ne compte que ce qui est rattachable à un dossier précis : il sous-estime toujours.\nLe tunnel complet est le vrai coût, identique pour toutes les ouvertures.\nLes frais sont pris en totalité, sans découpage par période : sur un historique court, le coût par ouverture est surestimé."}>Les deux lectures</h3>
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(210px, 1fr))', gap: 14 }}>
              <div style={{ border: '1px solid ' + BD, borderRadius: 12, padding: '14px 16px' }}>
                <div style={{ fontSize: '11px', letterSpacing: '.1em', textTransform: 'uppercase', color: MUT, fontWeight: 400, marginBottom: 7 }}>Coût direct moyen</div>
                <div style={{ fontSize: '26px', fontWeight: 700, letterSpacing: '-.02em' }}>{eur(directMoyen)}</div>
                <div style={{ fontSize: '11.5px', color: MUT, marginTop: 6, lineHeight: 1.5 }}>
                  Sa part de campagne{parSignature > 0 ? ` + ${eur(parSignature)} de signature` : ''}.
                </div>
              </div>
              <div style={{ border: '1px solid rgba(141,29,44,.28)', borderRadius: 12, padding: '14px 16px', background: '#FBF9F5' }}>
                <div style={{ fontSize: '11px', letterSpacing: '.1em', textTransform: 'uppercase', color: MUT, fontWeight: 400, marginBottom: 7 }}>Coût réel — tunnel complet</div>
                <div style={{ fontSize: '26px', fontWeight: 700, letterSpacing: '-.02em', color: ACCENT }}>{eur(partTunnel)}</div>
                <div style={{ fontSize: '11.5px', color: MUT, marginTop: 6, lineHeight: 1.5 }}>
                  {eur(total)} de frais ÷ {ouvertures.length} ouverture{ouvertures.length > 1 ? 's' : ''}.
                </div>
              </div>
              <div style={{ border: '1px solid rgba(138,98,21,.28)', borderRadius: 12, padding: '14px 16px', background: '#FDFBF6' }}>
                <div style={{ fontSize: '11px', letterSpacing: '.1em', textTransform: 'uppercase', color: MUT, fontWeight: 400, marginBottom: 7 }}>L'écart</div>
                <div style={{ fontSize: '26px', fontWeight: 700, letterSpacing: '-.02em', color: AMBRE }}>{eur(Math.max(0, partTunnel - directMoyen))}</div>
                <div style={{ fontSize: '11.5px', color: MUT, marginTop: 6, lineHeight: 1.5 }}>
                  Ce que coûtent, par ouverture, les {Math.max(0, leads - ouvertures.length)} dossiers qui n'ont pas abouti.
                </div>
              </div>
            </div>
          </div>

          <div style={card}>
            <h3 style={cardTitle}>Les frais engagés</h3>
            <table style={{ width: '100%', borderCollapse: 'collapse' }}>
              <tbody>
                {([
                  ['Frais de structure', fixe, 'Paramètres → Coûts de recrutement'],
                  ['Publicité', pub, 'Paramètres → Coûts de recrutement'],
                  ['Salons et événements', salons, 'Paramètres → Coûts de recrutement'],
                  ['Budget des campagnes', budgetCampagnes, `${campaigns.length} campagne${campaigns.length > 1 ? 's' : ''}`],
                  [`Signatures (${eur(parSignature)} × ${ouvertures.length})`, parSignature * ouvertures.length, 'Un par ouverture'],
                ] as const).map(([label, montant, src]) => (
                  <tr key={label}>
                    <td style={{ ...td, fontWeight: montant > 0 ? 400 : 400, color: montant > 0 ? '#1C1A17' : '#B8B2A8' }}>{label}</td>
                    <td style={{ ...td, color: MUT, fontSize: '11.5px' }}>{src}</td>
                    <td style={{ ...td, textAlign: 'right', fontWeight: 400, color: montant > 0 ? '#1C1A17' : '#B8B2A8' }}>{eur(montant)}</td>
                  </tr>
                ))}
                <tr>
                  <td style={{ ...td, fontWeight: 400, borderBottom: 'none' }}>Total engagé</td>
                  <td style={{ ...td, borderBottom: 'none' }} />
                  <td style={{ ...td, textAlign: 'right', fontWeight: 400, color: ACCENT, borderBottom: 'none' }}>{eur(total)}</td>
                </tr>
              </tbody>
            </table>
            {total === 0 && (
              <p style={{ fontSize: '11.5px', color: AMBRE, margin: '12px 0 0', lineHeight: 1.5 }}>
                ⚠ Aucun frais renseigné : les coûts affichés sont nuls.
              </p>
            )}
          </div>

          <div style={card}>
            <h3 style={cardTitle}>Ouverture par ouverture</h3>
            <table style={{ width: '100%', borderCollapse: 'collapse' }}>
              <thead>
                <tr>
                  <th style={th}>Candidat</th>
                  <th style={th}>Emplacement</th>
                  <th style={th}>Campagne</th>
                  <th style={{ ...th, textAlign: 'right' }}>Coût direct</th>
                  <th style={{ ...th, textAlign: 'right' }}>Tout compris</th>
                </tr>
              </thead>
              <tbody>
                {lignes.map((l) => (
                  <tr key={l.nom}>
                    <td style={{ ...td, fontWeight: 400 }}>{l.nom}</td>
                    <td style={{ ...td, color: MUT }}>{l.zone}</td>
                    <td style={{ ...td, color: l.campagne ? '#5C5852' : '#B8B2A8' }}>{l.campagne ?? 'non rattachée'}</td>
                    <td style={{ ...td, textAlign: 'right', fontWeight: 400 }}>{eur(l.coutDirect)}</td>
                    <td style={{ ...td, textAlign: 'right', fontWeight: 400, color: ACCENT }}>{eur(partTunnel)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
            {/* L'accord suit le nombre : « 1 ouverture … leur coût » se lit
                comme une faute et fait douter du reste du tableau. */}
            {rattachees < ouvertures.length && (() => {
              const n = ouvertures.length - rattachees
              const pl = n > 1
              return (
                <p style={{ fontSize: '11.5px', color: AMBRE, margin: '13px 0 0', lineHeight: 1.5 }}>
                  ⚠ {n} ouverture{pl ? 's ne sont' : " n’est"} rattachée{pl ? 's' : ''} à aucune campagne :
                  {pl ? ' leur' : ' son'} coût direct ne compte que la signature.
                </p>
              )
            })()}
          </div>
        </div>
      )}
    </>
  )
}
