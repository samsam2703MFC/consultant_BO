/**
 * L'entonnoir DANS une étape (client, oct. 2026 : « l'entonnoir dans chaque
 * étape » — proposition C). Les paliers sont les cases « À cocher » de
 * l'étape (Paramètres → Étapes du parcours → 5. À cocher), dans leur ordre :
 * combien de dossiers ont franchi chacune, qui est bloqué à laquelle, et UN
 * geste pour faire avancer tout le groupe. La validation de l'étape reste dans
 * la fiche (pièces, délai, e-mail relu) : ici, on l'ouvre.
 *
 * Les cases sont calculées par `casesPour` (App.tsx), la règle de la fiche —
 * jamais une seconde.
 */
import type { CaseEtape } from './FicheCandidat'
import type { Candidate, Phase, Stage } from './data'
import { phaseInk } from './data'

const ACCENT = '#8D1D2C'
const MUT = '#8A847C'
const LIGNE = 'rgba(35,34,32,.1)'
const VERT = '#1A6629'
const ROUGE = '#9B2C2C'

export type DossierEtape = { c: Candidate; idx: number; cases: CaseEtape[] | null; delai: string | null }

/** Pourquoi on est bloqué à une case, selon son type. */
const POURQUOI: Record<string, string> = {
  mail: "l'e-mail de l'étape n'est pas parti",
  rdv: 'aucun rendez-vous posé',
  presence: 'présence à noter après le rendez-vous',
  resume: 'résumé à rédiger',
  formulaire: 'questionnaire pas encore rempli',
  immersion: 'évaluations pas toutes rendues',
  montant: 'date et montant à noter',
  remis: 'à remettre au candidat',
  case: 'à cocher dans la fiche',
}

export function VueEtape(p: {
  i: number
  stage: Stage
  N: number
  phases: Phase[]
  dossiers: DossierEtape[]
  /** Les cases ne sont pas encore lues (e-mails, rendez-vous, immersions). */
  chargement: boolean
  onOuvrir: (idx: number) => void
  onEcrire: (titre: string, fiches: Candidate[]) => void
  /** Étape 1 : l'envoi groupé du 1er e-mail (aperçu d'abord). */
  onPremierMail?: (fiches: Candidate[]) => void
  onRetour: () => void
  onReglages: () => void
}) {
  const jalons = p.stage.jalons ?? []
  const J = jalons.length
  const col = p.phases.filter((ph) => ph.start <= p.i).pop()?.color ?? ACCENT
  const n = p.dossiers.length
  // Premier palier manqué de chaque dossier (J = tout est coché).
  const premierManque = (d: DossierEtape) => {
    if (!d.cases) return 0
    const k = d.cases.findIndex((x) => !x.fait)
    return k < 0 ? J : k
  }
  const franchis = jalons.map((_, k) => p.dossiers.filter((d) => premierManque(d) > k).length)
  const bloques = jalons.map((_, k) => p.dossiers.filter((d) => premierManque(d) === k))
  const prets = p.dossiers.filter((d) => premierManque(d) === J)
  const carte: React.CSSProperties = { background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 14, padding: '13px 15px' }
  const noms = (l: DossierEtape[], max = 8) => (
    <div style={{ display: 'flex', flexWrap: 'wrap', gap: '4px 6px', margin: '8px 0 10px' }}>
      {l.slice(0, max).map((d) => (
        <button key={d.idx} type="button" onClick={() => p.onOuvrir(d.idx)} title={`Ouvrir la fiche de ${d.c.name}`}
          style={{ border: `1px solid ${LIGNE}`, background: '#FBF9F5', borderRadius: 999, padding: '3px 9px', fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', color: '#232220' }}>
          {d.c.name}{d.delai ? <span style={{ color: '#B4690E', fontWeight: 700 }}> · {d.delai}</span> : null}
        </button>
      ))}
      {l.length > max && <span style={{ fontSize: '12px', color: MUT, alignSelf: 'center' }}>+ {l.length - max} autres (liste à gauche)</span>}
    </div>
  )
  const bouton = (plein: boolean): React.CSSProperties => ({ border: plein ? 'none' : `1px solid ${ACCENT}`, background: plein ? ACCENT : '#fff', color: plein ? '#fff' : ACCENT, borderRadius: 999, padding: '6px 13px', fontSize: '12px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit', marginRight: 6 })

  return (
    <div style={{ padding: '20px 24px 40px' }}>
      <button type="button" onClick={p.onRetour} style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', marginBottom: 10 }}>‹ Vue d'ensemble</button>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
        <span style={{ fontSize: '12px', fontWeight: 800, background: col, color: phaseInk(col), borderRadius: 6, padding: '3px 9px' }}>{p.i + 1}/{p.N}</span>
        <h2 style={{ margin: 0, fontSize: 21 }}>{p.stage.name}</h2>
        <span style={{ fontSize: '13px', color: MUT }}>{n} dossier{n > 1 ? 's' : ''} en cours</span>
      </div>
      <p style={{ margin: '6px 0 16px', fontSize: '12.5px', color: MUT, maxWidth: '80ch' }}>
        Les paliers sont les cases « À cocher » de l'étape, dans leur ordre. Sous chacune : qui y est bloqué, et le geste qui les fait avancer.
        La validation de l'étape se fait dans la fiche (e-mail relu, pièces, délai).
      </p>

      {n === 0 && <div style={{ ...carte, fontSize: '13px', color: MUT }}>Aucun dossier en cours à cette étape.</div>}
      {n > 0 && J === 0 && (
        <div style={carte}>
          <div style={{ fontSize: '13px', lineHeight: 1.5 }}>Cette étape n'a <b>pas de cases à cocher</b> : l'entonnoir ne peut pas dire où chacun en est. <button type="button" onClick={p.onReglages} style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit', fontSize: '13px' }}>Les régler →</button></div>
          {noms(p.dossiers, 30)}
        </div>
      )}
      {n > 0 && J > 0 && (
        <>
          {/* Les paliers, en chevrons : du plus large au plus étroit. */}
          <div style={{ display: 'flex', overflowX: 'auto', paddingBottom: 4, marginBottom: 16 }}>
            {[{ v: n, l: "à l'étape", fond: '#5A1220' }, ...jalons.map((j, k) => ({ v: franchis[k], l: j.label, fond: k % 2 ? '#A84A55' : ACCENT })), { v: prets.length, l: 'prêts à valider', fond: VERT }].map((x, k, all) => (
              <div key={k} title={x.l} style={{ flex: '1 0 112px', minWidth: 112, background: x.fond, color: '#fff', padding: '11px 24px 11px 18px', marginLeft: k ? -8 : 0,
                clipPath: k === 0 ? 'polygon(0 0,calc(100% - 14px) 0,100% 50%,calc(100% - 14px) 100%,0 100%)' : k === all.length - 1 ? 'polygon(0 0,100% 0,100% 100%,0 100%,14px 50%)' : 'polygon(0 0,calc(100% - 14px) 0,100% 50%,calc(100% - 14px) 100%,0 100%,14px 50%)' }}>
                <div style={{ fontSize: 22, fontWeight: 800, lineHeight: 1 }}>{p.chargement && k > 0 ? '…' : x.v}</div>
                <div style={{ fontSize: '11.5px', fontWeight: 700, marginTop: 4, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{x.l}</div>
              </div>
            ))}
          </div>
          {p.chargement && <div style={{ fontSize: '12.5px', color: MUT, marginBottom: 12 }}>Lecture des e-mails, rendez-vous et immersions…</div>}
          {!p.chargement && (
            <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(290px, 1fr))', gap: 12 }}>
              {jalons.map((j, k) => {
                const l = bloques[k]
                if (!l.length) return null
                const fiches = l.map((d) => d.c)
                return (
                  <div key={j.k} style={{ ...carte, borderColor: j.requis ? 'rgba(155,44,44,.3)' : LIGNE }}>
                    <div style={{ fontSize: '13px', fontWeight: 800, color: ROUGE }}>{l.length} bloqué{l.length > 1 ? 's' : ''} à « {j.label} »{j.requis && <span style={{ marginLeft: 6, fontSize: '10px', fontWeight: 800, background: '#FBEEEF', color: ROUGE, borderRadius: 4, padding: '1px 5px' }}>REQUIS</span>}</div>
                    <div style={{ fontSize: '11.5px', color: MUT, marginTop: 2 }}>{POURQUOI[j.type] ?? 'à faire dans la fiche'}</div>
                    {noms(l)}
                    {j.type === 'mail' && p.i === 0 && p.onPremierMail
                      ? <button type="button" onClick={() => p.onPremierMail!(fiches)} style={bouton(true)}>✉ Envoyer le 1er e-mail ({l.length})</button>
                      : j.type === 'formulaire'
                        ? <button type="button" onClick={() => p.onEcrire(`${p.stage.name} — questionnaire à remplir`, fiches)} style={bouton(true)}>✉ Relancer les {l.length}</button>
                        : <button type="button" onClick={() => p.onOuvrir(l[0].idx)} style={bouton(true)}>Ouvrir le premier</button>}
                    <button type="button" onClick={() => p.onEcrire(`${p.stage.name} — ${j.label}`, fiches)} style={bouton(false)}>✉ Écrire aux {l.length}</button>
                  </div>
                )
              })}
              <div style={{ ...carte, borderColor: 'rgba(26,102,41,.35)' }}>
                <div style={{ fontSize: '13px', fontWeight: 800, color: VERT }}>{prets.length ? `${prets.length} prêt${prets.length > 1 ? 's' : ''} à valider` : 'Personne n’est encore prêt à valider'}</div>
                <div style={{ fontSize: '11.5px', color: MUT, marginTop: 2 }}>{prets.length ? 'Tout est coché : ouvrez la fiche pour valider l’étape (l’e-mail suivant est relu avant de partir).' : 'Les cases ci-contre se cochent d’elles-mêmes (e-mail, rendez-vous, questionnaire) ou dans la fiche.'}</div>
                {prets.length > 0 && noms(prets, 12)}
              </div>
            </div>
          )}
          <button type="button" onClick={p.onReglages} style={{ border: 'none', background: 'none', padding: 0, color: MUT, fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', marginTop: 14 }}>⚙ Modifier les cases de cette étape</button>
        </>
      )}
    </div>
  )
}
