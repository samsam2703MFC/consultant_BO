/**
 * Immersion — la section Analyse.
 *
 * Deux lectures, et elles ne servent pas la même chose :
 *
 *  1. La LECTURE DU SCORE croise les paliers du document métier avec les
 *     décisions réellement prises. C'est là qu'on voit si le barème et les
 *     décisions racontent la même histoire — un palier « 40-50 » où l'on
 *     refuse, ou un palier « < 20 » où l'on accepte, mérite d'être regardé.
 *
 *  2. Le CALIBRAGE compare les accompagnants entre eux. Le document le dit :
 *     le score sert aussi à repérer les évaluateurs trop indulgents ou trop
 *     durs. Un écart n'est pas une faute — c'est une conversation à avoir.
 *
 * Sous quatre journées, l'écart d'un accompagnant n'est pas affiché : sur
 * deux évaluations, il ne voudrait rien dire et se lirait quand même comme
 * un jugement.
 */
import { useEffect, useState } from 'react'
import { listImmersions, type ImmersionDay } from './api'

const VERT = '#1A6629'
const AMBRE = '#8A6215'
const ROUGE = '#9B2C2C'
const MUT = '#8A847C'
const BD = 'rgba(35,34,32,.1)'

/** Sous ce nombre de journées, on n'affiche pas l'écart d'un accompagnant. */
const MINI_CALIBRAGE = 4

const eyebrow: React.CSSProperties = { fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, margin: 0 }
const card: React.CSSProperties = { background: '#fff', border: '1px solid ' + BD, borderRadius: 16, padding: '18px 20px' }
const cardTitle: React.CSSProperties = { fontSize: '13px', fontWeight: 600, color: '#232220', margin: '0 0 14px' }
const th: React.CSSProperties = { textAlign: 'left', fontSize: '10.5px', letterSpacing: '.1em', textTransform: 'uppercase', color: MUT, fontWeight: 600, padding: '0 10px 9px', borderBottom: '1px solid ' + BD }
const td: React.CSSProperties = { padding: '11px 10px', borderBottom: '1px solid rgba(35,34,32,.06)', fontSize: '12.5px' }

const PALIERS = [
  { min: 40, max: 50, label: '40 – 50', couleur: VERT, texte: "Profil solide. Enchaîner rapidement sur le rendez-vous avec le conjoint." },
  { min: 30, max: 39, label: '30 – 39', couleur: '#5C5950', texte: "GO possible, mais avec un point identifié à creuser. La justification écrite devient déterminante." },
  { min: 20, max: 29, label: '20 – 29', couleur: AMBRE, texte: "Doute sérieux. Un GO à ce niveau doit être argumenté par écrit et validé par le responsable recrutement." },
  { min: 0, max: 19, label: '< 20', couleur: ROUGE, texte: "NO GO. On ne prolonge pas un dossier pour ne pas décevoir quelqu'un." },
]

function Stat({ label, value, accent }: { label: string; value: string | number; accent?: string }) {
  return (
    <div style={card}>
      <div style={{ fontSize: '24px', fontWeight: 600, letterSpacing: '-.02em', color: accent ?? '#232220' }}>{value}</div>
      <div style={{ fontSize: '11.5px', color: MUT, marginTop: 3 }}>{label}</div>
    </div>
  )
}

export default function ImmersionSection() {
  const [days, setDays] = useState<ImmersionDay[] | null>(null)
  useEffect(() => { listImmersions().then(setDays) }, [])

  if (days === null) return null
  // Toutes les évaluations RENDUES, à plat : c'est l'unité d'analyse, pas la
  // journée — une journée à trois accompagnants porte trois regards.
  const rendues = days.flatMap((d) => d.evals.filter((e) => e.submittedAt && e.score !== null))
  if (!days.length) return null

  const nGo = rendues.filter((e) => e.decision === 'GO').length
  const moyenne = rendues.length ? rendues.reduce((s, e) => s + (e.score ?? 0), 0) / rendues.length : 0

  // Par accompagnant, sur le NOM saisi : deux orthographes feraient deux
  // lignes, mais inventer un rapprochement flou sur des noms propres ferait
  // pire — on fusionnerait deux personnes différentes.
  const parHote = new Map<string, { n: number; total: number; go: number }>()
  for (const e of rendues) {
    const k = e.hostName.trim()
    const c = parHote.get(k) ?? { n: 0, total: 0, go: 0 }
    c.n++; c.total += e.score ?? 0; if (e.decision === 'GO') c.go++
    parHote.set(k, c)
  }
  const hotes = [...parHote.entries()]
    .map(([nom, c]) => ({ nom, n: c.n, moy: c.total / c.n, go: c.go, ecart: c.total / c.n - moyenne }))
    .sort((a, b) => b.n - a.n)
  const ecartMax = Math.max(1, ...hotes.filter((h) => h.n >= MINI_CALIBRAGE).map((h) => Math.abs(h.ecart)))

  return (
    <>
      <div style={{ marginTop: 26, marginBottom: 14 }}>
        <p style={eyebrow}>Immersion</p>
        <h2 style={{ fontSize: '20px', fontWeight: 400, letterSpacing: '-.01em', margin: '4px 0 0' }}>Journées en boutique : lecture du score et calibrage</h2>
        <p style={{ fontSize: '13.5px', lineHeight: 1.6, color: MUT, margin: '6px 0 0', maxWidth: '64ch' }}>
          Le score sert à comparer les candidats entre eux et à repérer les accompagnants qui notent nettement plus haut ou plus bas que les autres.
          Il ne remplace jamais la décision écrite : c'est l'accompagnant qui tranche et qui l'assume.
        </p>
      </div>

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 12, marginBottom: 16 }}>
        <Stat label={`journée${days.length > 1 ? 's' : ''} organisée${days.length > 1 ? 's' : ''}`} value={days.length} />
        <Stat label={`évaluation${rendues.length > 1 ? 's' : ''} rendue${rendues.length > 1 ? 's' : ''}`} value={rendues.length} />
        <Stat label="de GO" value={rendues.length ? Math.round((nGo / rendues.length) * 100) + ' %' : '—'} accent={VERT} />
        <Stat label="score moyen" value={rendues.length ? moyenne.toFixed(1) + '/50' : '—'} />
      </div>

      {rendues.length === 0 ? (
        <div style={{ ...card, color: MUT, fontSize: '13px', lineHeight: 1.6 }}>
          {days.length} journée{days.length > 1 ? 's' : ''} organisée{days.length > 1 ? 's' : ''}, aucune évaluation rendue pour l'instant.
          Les accompagnants sont relancés à J+1, puis le responsable recrutement à J+3.
        </div>
      ) : (
        <div style={{ display: 'grid', gap: 16 }}>
          <div style={card}>
            <h3 style={cardTitle}>Lecture du score</h3>
            <table style={{ width: '100%', borderCollapse: 'collapse' }}>
              <thead>
                <tr><th style={{ ...th, width: 90 }}>Score</th><th style={th}>Lecture</th><th style={{ ...th, width: 160 }}>Décisions prises</th></tr>
              </thead>
              <tbody>
                {PALIERS.map((p) => {
                  const dans = rendues.filter((e) => (e.score ?? 0) >= p.min && (e.score ?? 0) <= p.max)
                  const go = dans.filter((e) => e.decision === 'GO').length
                  return (
                    <tr key={p.label}>
                      <td style={{ ...td, fontWeight: 600, color: p.couleur, whiteSpace: 'nowrap' }}>{p.label}</td>
                      <td style={{ ...td, color: '#5C5950', lineHeight: 1.5 }}>{p.texte}</td>
                      <td style={{ ...td, color: dans.length ? '#232220' : '#C9C4BB' }}>
                        {dans.length ? <>{go} GO · {dans.length - go} NO GO</> : '—'}
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
            <p style={{ fontSize: '11.5px', color: MUT, margin: '13px 0 0', lineHeight: 1.5 }}>
              Un GO sous 30 ou un NO GO au-dessus de 40 n'est pas une erreur — c'est un écart entre le barème et le
              terrain, et la justification écrite est là pour l'expliquer.
            </p>
          </div>

          <div style={card}>
            <h3 style={{ ...cardTitle, marginBottom: 4 }}>Calibrage des accompagnants</h3>
            <p style={{ fontSize: '12px', color: MUT, margin: '0 0 14px', lineHeight: 1.5 }}>
              Score moyen donné par chacun, comparé à la moyenne générale ({moyenne.toFixed(1)}/50).
              Un écart n'est pas une faute — c'est une conversation à avoir.
            </p>
            <table style={{ width: '100%', borderCollapse: 'collapse' }}>
              <thead>
                <tr>
                  <th style={th}>Accompagnant</th>
                  <th style={{ ...th, width: 90 }}>Rendues</th>
                  <th style={{ ...th, width: 90 }}>Moyenne</th>
                  <th style={th}>Écart à la moyenne générale</th>
                  <th style={{ ...th, width: 80 }}>GO</th>
                </tr>
              </thead>
              <tbody>
                {hotes.map((h) => {
                  const assez = h.n >= MINI_CALIBRAGE
                  const col = h.ecart > 0 ? AMBRE : h.ecart < 0 ? ROUGE : VERT
                  // « note plus haut » plutôt que « plus indulgent » : la
                  // seconde formulation accorde en genre sur un nom propre,
                  // ce qu'un prénom ne permet pas de deviner. Et c'est plus
                  // juste — l'écart est un fait, l'indulgence une intention.
                  const mot = Math.abs(h.ecart) < 1 ? 'dans la moyenne' : h.ecart > 0 ? 'note plus haut' : 'note plus bas'
                  return (
                    <tr key={h.nom}>
                      <td style={{ ...td, fontWeight: 600 }}>{h.nom}</td>
                      <td style={{ ...td, color: MUT }}>{h.n}</td>
                      <td style={{ ...td, fontWeight: 600 }}>{h.moy.toFixed(1)}</td>
                      <td style={td}>
                        {assez ? (
                          <>
                            <div style={{ height: 8, borderRadius: 999, background: '#F1ECE4', maxWidth: 220, overflow: 'hidden' }}>
                              <i style={{ display: 'block', height: '100%', borderRadius: 999, width: `${Math.min(100, (Math.abs(h.ecart) / ecartMax) * 100)}%`, background: col }} />
                            </div>
                            <span style={{ fontSize: '11px', color: col, fontWeight: 600 }}>
                              {h.ecart >= 0 ? '+ ' : '− '}{Math.abs(h.ecart).toFixed(1)} — {mot}
                            </span>
                          </>
                        ) : (
                          <span style={{ fontSize: '11.5px', color: '#C9C4BB' }}>
                            {MINI_CALIBRAGE - h.n} évaluation{MINI_CALIBRAGE - h.n > 1 ? 's' : ''} de plus pour comparer
                          </span>
                        )}
                      </td>
                      <td style={{ ...td, color: MUT }}>{Math.round((h.go / h.n) * 100)} %</td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
            <p style={{ fontSize: '11.5px', color: MUT, margin: '13px 0 0', lineHeight: 1.5 }}>
              Sous {MINI_CALIBRAGE} évaluations rendues, l'écart n'est pas affiché : il ne voudrait rien dire, et se
              lirait quand même comme un jugement.
            </p>
          </div>

          {days.some((d) => d.decision === 'divergent') && (
            <div style={{ ...card, borderColor: 'rgba(75,63,122,.25)', background: '#FCFBFE' }}>
              <h3 style={{ ...cardTitle, color: '#4B3F7A' }}>Journées à arbitrer</h3>
              {days.filter((d) => d.decision === 'divergent').map((d) => (
                <div key={d.id} style={{ fontSize: '12.5px', color: '#5C5950', lineHeight: 1.6, marginBottom: 6 }}>
                  <b style={{ color: '#232220' }}>{d.candidate}</b> — {d.date}
                  {d.spot ? ` · ${d.spot}` : ''} : {d.evals.filter((e) => e.decision === 'GO').length} GO ·{' '}
                  {d.evals.filter((e) => e.decision === 'NOGO').length} NO GO. Rien n'a été décidé automatiquement.
                </div>
              ))}
            </div>
          )}
        </div>
      )}
    </>
  )
}
