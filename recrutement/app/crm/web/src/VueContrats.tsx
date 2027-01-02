/**
 * Légal → Contrats (client, oct. 2026 : « une section légal, contrat et autres »).
 *
 * « Suivi des contrats » : chaque candidat arrivé au DIP, sur une ligne aux
 * colonnes fixes — DIP généré · DIP remis (validation de l'étape DIP) · date à
 * partir de laquelle le contrat peut être signé (le délai réglé sur l'étape
 * « Signature », sinon le mois légal de l'art. X.27 CDE compté depuis le DIP) ·
 * contrat généré · envoi DocuSign · signé (validation de l'étape Signature).
 * Tout est DÉDUIT : dates d'étape de l'état du CRM, documents générés et
 * envois DocuSign lus par GET /legal/suivi. Un clic ouvre la fiche, où l'on
 * agit (générer, valider l'étape).
 *
 * « Conditions du contrat » : le réglage du réseau et des emplacements
 * (ConditionsContrat), qui vivait dans Paramètres.
 *
 * Client, oct. 2026 : « un assistant : créer un DIP (variables générales), une fois le DIP
 * signé le contrat et ses variables, la période de 31 jours de blocage » et « des avenants
 * au contrat après le DIP : sélectionner la ligne, mettre l'avenant, générer le document ».
 * Un clic SÉLECTIONNE la ligne (« Fiche ↗ » l'ouvre) ; « ✍ Assistant DIP → contrat »
 * (AssistantContrat) et « ＋ Avenant » agissent sur elle. La génération passe par LA
 * fenêtre Générer (GenererDossier, ouverte par App via onGenerer).
 *
 * Colonne « Prêt » (client, 31 oct. 2026) : le prêt de la marque, posé après les 31 jours
 * (assistant, étape Contrat) — « — » sans prêt ; avec, la convention de prêt et le pacte
 * d'actionnaires à générer avec le contrat (« à générer », « 1/2 », « ✓ date »).
 */
import { useEffect, useMemo, useState } from 'react'
import { lireLegalSuivi, type DocTemplate, type LegalSuivi } from './api'
import { aSigne, clamp, dateEtape, delaiEtape, estFerme, type Candidate, type Phase, type Stage } from './data'
import { BadgeEtape } from './VueCandidats'
import ConditionsContrat from './ConditionsContrat'
import type { FicheProps } from './FicheCandidat'
import AssistantContrat, { type DemandeGeneration } from './AssistantContrat'
import { dateFr, finDelaiDip } from './GenererDossier'

const MUT = '#7A736A'
const LIGNE = 'rgba(34,34,34,.1)'
const ACCENT = '#8D1D2C'
const VERT = '#1A6629'

const sansAccent = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const jour = (s?: string | null): Date | null => {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s ?? '')
  return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : null
}
const court = (d: Date | null) => (d ? d.toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit', year: '2-digit' }) : '')

type Ligne = {
  c: Candidate; idx: number; i: number
  dipGenere: Date | null; dipRemis: Date | null; possibleDes: Date | null
  contratGenere: Date | null; associe: Date | null; avenants: number
  pretMarque: boolean; convention: Date | null; pacte: Date | null
  docusign: { le: Date | null; doc: string } | null; signe: Date | null; estSigne: boolean
  groupe: 'attente' | 'possible' | 'signe' | 'arrete' | 'avant'
}
type Filtre = 'encours' | 'attente' | 'possible' | 'signe' | 'tous'

export default function VueContrats({ candidates, stages, phases, onOuvrir, onglet, onOnglet, templates, onGenerer, rev, onCountdown, onFlash, cible, onConditions, assistant: assistantProp, onAssistant, onEmplacement, onRecommencer, onEffacer, onEtatCivil, onDateDip, dossier, couvert, onFiche, basculeSuivi = false }: {
  /** Suivi franchisé basculé : l'assistant franchisé s'arrête à la Signature (null = pas encore su). */
  basculeSuivi?: boolean | null
  candidates: Candidate[]; stages: Stage[]; phases: Phase[]
  onOuvrir: (idx: number) => void
  onglet: 'suivi' | 'conditions'; onOnglet: (o: 'suivi' | 'conditions') => void
  templates: DocTemplate[]
  /** Ouvre la fenêtre Générer (App) sur un modèle, pour un candidat. */
  onGenerer: (d: DemandeGeneration) => void
  /** Avance après chaque génération : le suivi se relit. */
  rev: number
  /** Assistant, étape Countdown et PIN : ouvrir le countdown, dire le résultat d'un envoi. */
  onCountdown?: (id: number) => void
  onFlash?: (ok: boolean, m: string) => void
  /** Venu de la génération : la condition à fixer (clé, portée « reseau » | « opp:<id> »). */
  cible?: { cle: string; portee: string; t: number } | null
  onConditions?: (cle: string, portee: string) => void
  /** L'assistant franchisé ouvert sur ce candidat ('' = sans candidat, null = fermé), tenu par App : l'adresse le suit (`?candidat=`). */
  assistant?: string | null
  onAssistant?: (nom: string | null) => void
  /** Conditions du contrat → « Territoire concédé » : l'emplacement et sa zone de chalandise. */
  onEmplacement?: (oppId: number) => void
  /** Zone sensible de l'assistant (administrateur) : recommencer le parcours, effacer le candidat. */
  onRecommencer?: (nom: string) => void
  onEffacer?: (nom: string, email: string) => void
  /** Nationalité / situation matrimoniale saisies dans l'assistant : écrites sur la fiche. */
  onEtatCivil?: (nom: string, patch: { nationalite?: string; situationMatrimoniale?: string }) => void
  onDateDip?: (nom: string, jour: string) => void
  /** Les props de la fiche du dossier ouvert par l'assistant (App) ; fenêtre ouverte par-dessus ; montrer la fiche. */
  dossier?: FicheProps | null
  couvert?: boolean
  onFiche?: () => void
}) {
  const [suivi, setSuivi] = useState<LegalSuivi | null>(null)
  const [erreur, setErreur] = useState('')
  const [filtre, setFiltre] = useState<Filtre>('encours')
  const [cherche, setCherche] = useState('')
  const [choisi, setChoisi] = useState<string | null>(null)
  const [assistantLocal, setAssistantLocal] = useState<string | null>(null)
  const assistant = assistantProp !== undefined ? assistantProp : assistantLocal
  const setAssistant = onAssistant ?? setAssistantLocal
  const [relire, setRelire] = useState(0)
  useEffect(() => { void lireLegalSuivi().then((r) => { setSuivi(r.d); setErreur(r.erreur) }) }, [rev, relire])

  const N = stages.length
  const dipIdx = useMemo(() => stages.findIndex((s) => /\bdip\b/.test(sansAccent(s.name))), [stages])
  const sigIdx = useMemo(() => stages.findIndex((s) => /\bsignature\b/.test(sansAccent(s.name))), [stages])
  const aujourdhui = new Date(); aujourdhui.setHours(0, 0, 0, 0)

  const lignes = useMemo<Ligne[]>(() => {
    const out: Ligne[] = []
    candidates.forEach((c, idx) => {
      const docs = suivi?.docs[c.name] ?? {}
      const ds = suivi?.docusign[c.name] ?? []
      const i = clamp(c.closed ? (c.closedStageIdx ?? c.stageIdx) : c.stageIdx, N)
      const auDip = dipIdx >= 0 && i >= dipIdx
      if (!auDip && !docs.dip && !docs.contrat && !ds.length) return
      // Remise du DIP : la validation de l'étape DIP, sinon la date saisie dans l'assistant (retenue pour le candidat).
      const dipRemis = (dipIdx >= 0 && i > dipIdx ? jour(dateEtape(c, dipIdx)) : null) ?? dateFr(suivi?.remise?.[c.name])
      const estSigne = aSigne(c, sigIdx >= 0 ? sigIdx : null)
      const signe = estSigne && sigIdx >= 0 ? jour(dateEtape(c, sigIdx)) : null
      let possibleDes: Date | null = null
      if (sigIdx >= 0 && stages[sigIdx]) {
        const d = delaiEtape(stages[sigIdx], c, sigIdx)
        if (d?.des) possibleDes = d.des
      }
      if (!possibleDes && dipRemis) possibleDes = finDelaiDip(dipRemis)
      const dernier = ds[ds.length - 1]
      const groupe: Ligne['groupe'] = estSigne ? 'signe' : estFerme(c) ? 'arrete' : !dipRemis ? 'avant'
        : possibleDes && possibleDes.getTime() <= aujourdhui.getTime() ? 'possible' : 'attente'
      out.push({ c, idx, i, dipGenere: jour(docs.dip), dipRemis, possibleDes, contratGenere: jour(docs.contrat), associe: jour(docs.associe), avenants: docs.avenants ?? 0,
        pretMarque: !!suivi?.pretMarque?.[c.name], convention: jour(docs.pret), pacte: jour(docs.pacte),
        docusign: dernier ? { le: jour(dernier.le), doc: dernier.doc } : null, signe, estSigne, groupe })
    })
    return out.sort((a, b) => b.i - a.i || a.c.name.localeCompare(b.c.name, 'fr'))
  }, [candidates, suivi, stages, dipIdx, sigIdx, N])

  const compte = (f: Filtre) => lignes.filter((l) => dansFiltre(l, f)).length
  const t = sansAccent(cherche.trim())
  const vues = lignes.filter((l) => dansFiltre(l, filtre) && (!t || sansAccent(l.c.name + ' ' + (l.c.zone ?? '')).includes(t)))

  const onglets = (
    <div style={{ display: 'flex', gap: 6, marginBottom: 16 }}>
      {/* Les Conditions du contrat vivent dans les Paramètres (client, 6 nov. 2026) : ce bouton y mène. */}
      <button type="button" onClick={() => onOnglet('conditions')} title="Paramètres → Légal & documents → Conditions du contrat"
        style={{ marginLeft: 'auto', border: '1px solid #E6E0D8', background: '#fff', color: '#5C5852', borderRadius: 8, padding: '7px 13px', fontSize: 13, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>Conditions du contrat ↗</button>
    </div>
  )

  return (
    <div>
      <div style={{ display: 'flex', alignItems: 'baseline', gap: 10, marginBottom: 12 }}>
        <h1 style={{ margin: 0, fontSize: 24, fontWeight: 400 }} title="Le DIP et le contrat de chaque candidat : remis, délai légal, généré, envoyé, signé">Contrats</h1>
        {onglet === 'suivi' && <span style={{ fontSize: 13, color: MUT }}>{lignes.length}</span>}
      </div>
      {onglets}
      {onglet === 'conditions' ? <ConditionsContrat cible={cible} onEmplacement={onEmplacement} /> : (<>
        {dipIdx < 0 && <div style={{ fontSize: 13, color: '#A4520F', marginBottom: 10 }}>⚠ Aucune étape du parcours ne s'appelle « DIP » : seuls les documents générés et les envois DocuSign sont suivis.</div>}
        {sigIdx < 0 && <div style={{ fontSize: 13, color: '#A4520F', marginBottom: 10 }}>⚠ Aucune étape du parcours ne s'appelle « Signature » : la signature ne se lit pas.</div>}
        {erreur && <div style={{ fontSize: 13, color: '#9B2C2C', marginBottom: 10 }}>⚠ Les documents générés n'ont pas pu être lus ({erreur}).</div>}
        <div className="crm-ct-tuiles" style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(170px, 1fr))', gap: 10, marginBottom: 14 }}>
          {([['attente', 'Délai légal en cours', '#A4520F'], ['possible', 'Signature possible', VERT], ['signe', 'Signés', '#1C1A17']] as const).map(([k, l, col]) => (
            <button key={k} type="button" onClick={() => setFiltre(filtre === k ? 'encours' : k)} aria-pressed={filtre === k}
              style={{ textAlign: 'left', background: '#fff', border: `1px solid ${filtre === k ? ACCENT : LIGNE}`, borderRadius: 12, padding: '11px 14px', cursor: 'pointer', fontFamily: 'inherit' }}
              title={k === 'attente' ? 'DIP remis, le contrat ne peut pas encore être signé' : k === 'possible' ? 'Le délai est passé : le contrat peut être signé' : 'Étape « Signature » validée ou parcours abouti'}>
              <div style={{ fontSize: 22, fontWeight: 700, color: col, lineHeight: 1.15 }}>{compte(k)}</div>
              <div style={{ fontSize: 12, color: MUT, fontWeight: 400 }}>{l}</div>
            </button>
          ))}
        </div>
        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', alignItems: 'center', marginBottom: 10 }}>
          {([['encours', 'En cours'], ['tous', 'Tous, arrêtés compris']] as const).map(([k, l]) => (
            <button key={k} type="button" onClick={() => setFiltre(k)} aria-pressed={filtre === k}
              style={{ border: '0.5px solid transparent', background: filtre === k ? ACCENT : '#EDE7DE', color: filtre === k ? '#fff' : '#1C1A17', borderRadius: 8, padding: '4px 10px', fontSize: 12, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>
              {l} <span style={{ opacity: .75, marginLeft: 3 }}>{compte(k)}</span>
            </button>
          ))}
          <input value={cherche} onChange={(e) => setCherche(e.target.value)} placeholder="🔍 Un candidat, un lieu…" aria-label="Chercher un candidat"
            style={{ marginLeft: 'auto', width: 220, maxWidth: '100%', border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '6px 9px', fontSize: 12.5, fontFamily: 'inherit' }} />
        </div>
        {(() => {
          const l = lignes.find((x) => x.c.name === choisi) ?? null
          const sansContrat = !l || (!l.contratGenere && !l.estSigne)
          const btn = (actif: boolean, plein: boolean): React.CSSProperties => ({ border: '0.5px solid transparent', borderRadius: 8, padding: '7px 13px', fontSize: 13, fontWeight: 400, fontFamily: 'inherit', cursor: actif ? 'pointer' : 'default', opacity: actif ? 1 : .55, background: plein ? ACCENT : '#EDE7DE', color: plein ? '#fff' : '#1C1A17' })
          return (
            <div className="crm-ct-actions" style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center', marginBottom: 10 }}>
              <button type="button" onClick={() => setAssistant(choisi ?? '')} style={btn(true, true)}
                title="Le DIP et ses variables générales, sa remise, les 31 jours de blocage, le contrat (associé, prêt de la marque), la signature, puis le countdown et l’accès à l’app">✍ Assistant franchisé</button>
              <button type="button" disabled={sansContrat} style={btn(!sansContrat, false)}
                title={!l ? 'Choisissez d’abord une ligne' : sansContrat ? 'Pas encore de contrat pour ce candidat' : `Un avenant au contrat de ${l.c.name}`}
                onClick={() => { if (l && !sansContrat) onGenerer(demandeAvenant(l)) }}>＋ Avenant</button>
              {l && <span style={{ fontSize: 12.5, color: MUT }}>{l.c.name}{l.avenants ? ` · ${l.avenants} avenant${l.avenants > 1 ? 's' : ''}` : ''}</span>}
            </div>
          )
        })()}
        <div style={{ background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 12, overflow: 'hidden' }}>
          <div className="crm-ct-tete" style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '8px 14px', borderBottom: `1px solid ${LIGNE}`, fontSize: 10.5, fontWeight: 400, letterSpacing: '.06em', textTransform: 'uppercase', color: MUT }}>
            <span style={{ flex: '1 1 auto' }}>Candidat</span>
            <span style={{ width: 44, flex: '0 0 auto' }}>Étape</span>
            <span style={COL} title="Date du DIP généré (Documents)">DIP généré</span>
            <span style={COL} title="Validation de l’étape DIP">DIP remis</span>
            <span style={COLL} title="Le délai réglé sur l’étape « Signature », sinon un mois après le DIP (art. X.27 CDE)">Signature possible</span>
            <span style={COL}>Contrat généré</span>
            <span style={COL} title="Contrat d’associé généré">Associé</span>
            <span style={COL} title="Prêt de la marque (posé après les 31 jours, assistant → Contrat) : convention de prêt et pacte d’actionnaires">Prêt</span>
            <span style={COLA} title="Avenants au contrat générés">Avenants</span>
            <span style={COL} title="Dernier envoi pour signature électronique">DocuSign</span>
            <span style={COL}>Signé</span>
            <span style={COLF} />
          </div>
          {suivi === null && !erreur && <div style={{ padding: 16, fontSize: 13, color: MUT }}>Lecture des contrats…</div>}
          {suivi !== null && vues.length === 0 && <div style={{ padding: 16, fontSize: 13, color: MUT }}>{lignes.length ? 'Aucun candidat ne correspond.' : 'Aucun candidat n’est encore arrivé au DIP.'}</div>}
          {vues.map((l) => <LigneContrat key={l.idx} l={l} N={N} phases={phases} aujourdhui={aujourdhui} choisi={choisi === l.c.name}
            onChoisir={() => setChoisi(choisi === l.c.name ? null : l.c.name)} onOuvrir={() => onOuvrir(l.idx)} />)}
        </div>
      </>)}
      {assistant !== null && (
        <AssistantContrat candidates={candidates} stages={stages} templates={templates} suivi={suivi} initial={assistant} onCandidat={setAssistant}
          dipIdx={dipIdx} sigIdx={sigIdx} onGenerer={onGenerer} onAvenant={(nom) => { const l = lignes.find((x) => x.c.name === nom); if (l) onGenerer(demandeAvenant(l)) }}
          onOuvrir={onOuvrir} onClose={() => setAssistant(null)} onMaj={() => setRelire((n) => n + 1)}
          onCountdown={onCountdown ? (id) => { setAssistant(null); onCountdown(id) } : undefined} onFlash={onFlash}
          onConditions={onConditions ? (k, p) => { setAssistant(null); onConditions(k, p) } : undefined}
          onRecommencer={onRecommencer} onEffacer={onEffacer} onEtatCivil={onEtatCivil} onDateDip={onDateDip} fiche={dossier} couvert={couvert} onFiche={onFiche} phases={phases} basculeSuivi={basculeSuivi} />
      )}
    </div>
  )

  /** Un avenant de plus : son numéro, la date du contrat qu'il modifie. */
  function demandeAvenant(l: Ligne): DemandeGeneration {
    const dateCtr = l.signe ?? l.contratGenere
    return {
      code: 'avenant-contrat', cand: l.c.name, etape: sigIdx >= 0 ? stages[sigIdx].name : (stages[l.i]?.name ?? ''), sansDeja: true,
      initiales: { avenant_no: String(l.avenants + 1), ...(dateCtr ? { date_contrat: dateCtr.toLocaleDateString('fr-BE', { day: 'numeric', month: 'long', year: 'numeric' }) } : {}) },
    }
  }
}

const COL: React.CSSProperties = { width: 92, flex: '0 0 auto' }
const COLL: React.CSSProperties = { width: 132, flex: '0 0 auto' }
const COLA: React.CSSProperties = { width: 70, flex: '0 0 auto', textAlign: 'center' }
const COLF: React.CSSProperties = { width: 64, flex: '0 0 auto' }

function dansFiltre(l: Ligne, f: Filtre): boolean {
  if (f === 'tous') return true
  if (f === 'encours') return l.groupe === 'attente' || l.groupe === 'possible' || l.groupe === 'avant'
  return l.groupe === f
}

/** Prêt de la marque : « — » sans prêt ; avec, la convention de prêt et le pacte d'actionnaires. */
function CelPret({ l }: { l: Ligne }) {
  if (!l.pretMarque) return <span className="crm-ct-c" data-l="Prêt" style={{ ...COL, color: '#B8B2A8' }} title="Pas de prêt de la marque">—</span>
  const faits = [l.convention, l.pacte].filter((d): d is Date => !!d)
  const titre = `Prêt de la marque · convention de prêt ${l.convention ? `le ${court(l.convention)}` : 'à générer'} · pacte d’actionnaires ${l.pacte ? `le ${court(l.pacte)}` : 'à générer'}`
  if (faits.length === 2) {
    const d = faits[0].getTime() >= faits[1].getTime() ? faits[0] : faits[1]
    return <span className="crm-ct-c" data-l="Prêt" style={{ ...COL, color: VERT, fontWeight: 400 }} title={titre}>✓ {court(d)}</span>
  }
  return <span className="crm-ct-c" data-l="Prêt" style={{ ...COL, color: '#A4520F', fontWeight: 400 }} title={titre}>{faits.length ? 'Prêt · 1/2' : 'Prêt · à faire'}</span>
}

function LigneContrat({ l, N, phases, aujourdhui, choisi, onChoisir, onOuvrir }: { l: Ligne; N: number; phases: Phase[]; aujourdhui: Date; choisi: boolean; onChoisir: () => void; onOuvrir: () => void }) {
  const date = (d: Date | null, l: string) => <span className="crm-ct-c" data-l={l} style={{ ...COL, color: d ? '#1C1A17' : '#B8B2A8' }}>{d ? court(d) : '—'}</span>
  let possible: React.ReactNode
  if (l.estSigne) possible = <span style={{ color: '#B8B2A8' }}>—</span>
  else if (!l.possibleDes) possible = <span style={{ color: MUT }} title="Le délai part de la remise du DIP">après le DIP</span>
  else if (l.possibleDes.getTime() <= aujourdhui.getTime()) possible = <span style={{ color: VERT, fontWeight: 400 }}>✓ depuis le {court(l.possibleDes)}</span>
  else {
    const j = Math.round((l.possibleDes.getTime() - aujourdhui.getTime()) / 86400000)
    possible = <span style={{ color: '#A4520F', fontWeight: 400 }} title={`Le contrat ne peut pas être signé avant le ${court(l.possibleDes)}`}>le {court(l.possibleDes)} · J-{j}</span>
  }
  return (
    <div role="button" tabIndex={0} aria-pressed={choisi} onClick={onChoisir} onDoubleClick={onOuvrir} onKeyDown={(e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); onChoisir() } }} className="crm-ct-ligne"
      style={{ width: '100%', boxSizing: 'border-box', display: 'flex', alignItems: 'center', gap: 10, padding: '9px 14px', border: 'none', borderTop: `1px solid ${LIGNE}`, background: choisi ? '#F6EDEE' : '#fff', cursor: 'pointer', textAlign: 'left', fontFamily: 'inherit', fontSize: 12.5, color: '#1C1A17' }}>
      <span className="crm-ct-nom" style={{ flex: '1 1 auto', minWidth: 0 }}>
        <span style={{ display: 'block', fontWeight: 400, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{l.c.name}</span>
        <span style={{ display: 'block', fontSize: 11.5, color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
          {[l.c.zone, l.c.closed && !l.estSigne ? `arrêté${l.c.closureReason ? ` — ${l.c.closureReason}` : ''}` : ''].filter(Boolean).join(' · ')}
        </span>
      </span>
      <BadgeEtape i={l.i} N={N} phases={phases} gris={!!l.c.closed && !l.estSigne} />
      {date(l.dipGenere, 'DIP généré')}
      {date(l.dipRemis, 'DIP remis')}
      <span className="crm-ct-c" data-l="Signature possible" style={COLL}>{possible}</span>
      {date(l.contratGenere, 'Contrat généré')}
      {date(l.associe, 'Contrat d’associé')}
      <CelPret l={l} />
      <span className="crm-ct-c" data-l="Avenants" style={{ ...COLA, color: l.avenants ? '#1C1A17' : '#B8B2A8', fontWeight: l.avenants ? 400 : 400 }}>{l.avenants || '—'}</span>
      <span className="crm-ct-c" data-l="DocuSign" style={{ ...COL, color: l.docusign ? '#1C1A17' : '#B8B2A8' }} title={l.docusign ? `« ${l.docusign.doc} » envoyé pour signature` : undefined}>{l.docusign ? `✍ ${court(l.docusign.le)}` : '—'}</span>
      <span className="crm-ct-c" data-l="Signé" style={{ ...COL, color: l.estSigne ? VERT : '#B8B2A8', fontWeight: l.estSigne ? 400 : 400 }}>{l.estSigne ? (l.signe ? `✓ ${court(l.signe)}` : '✓') : '—'}</span>
      <span style={COLF}>
        <button type="button" onClick={(e) => { e.stopPropagation(); onOuvrir() }} title="Ouvrir la fiche du candidat"
          style={{ border: '0.5px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '3px 8px', fontSize: 11.5, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>Fiche ↗</button>
      </span>
    </div>
  )
}

