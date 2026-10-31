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
 */
import { useEffect, useMemo, useState } from 'react'
import { lireLegalSuivi, type LegalSuivi } from './api'
import { aSigne, clamp, dateEtape, delaiEtape, type Candidate, type Phase, type Stage } from './data'
import { BadgeEtape } from './VueCandidats'
import ConditionsContrat from './ConditionsContrat'

const MUT = '#86868B'
const LIGNE = 'rgba(60,60,67,.1)'
const ACCENT = '#8D1D2C'
const VERT = '#1A6629'

const sansAccent = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const jour = (s?: string | null): Date | null => {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s ?? '')
  return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : null
}
const court = (d: Date | null) => (d ? d.toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit', year: '2-digit' }) : '')
/** Même jour du mois suivant (un mois = jamais 30 jours, comme `delaiEtape`). */
const plusUnMois = (d: Date) => {
  const x = new Date(d.getFullYear(), d.getMonth(), 1)
  x.setMonth(x.getMonth() + 1)
  x.setDate(Math.min(d.getDate(), new Date(x.getFullYear(), x.getMonth() + 1, 0).getDate()))
  return x
}

type Ligne = {
  c: Candidate; idx: number; i: number
  dipGenere: Date | null; dipRemis: Date | null; possibleDes: Date | null
  contratGenere: Date | null; docusign: { le: Date | null; doc: string } | null; signe: Date | null; estSigne: boolean
  groupe: 'attente' | 'possible' | 'signe' | 'arrete' | 'avant'
}
type Filtre = 'encours' | 'attente' | 'possible' | 'signe' | 'tous'

export default function VueContrats({ candidates, stages, phases, onOuvrir, onglet, onOnglet }: {
  candidates: Candidate[]; stages: Stage[]; phases: Phase[]
  onOuvrir: (idx: number) => void
  onglet: 'suivi' | 'conditions'; onOnglet: (o: 'suivi' | 'conditions') => void
}) {
  const [suivi, setSuivi] = useState<LegalSuivi | null>(null)
  const [erreur, setErreur] = useState('')
  const [filtre, setFiltre] = useState<Filtre>('encours')
  const [cherche, setCherche] = useState('')
  useEffect(() => { void lireLegalSuivi().then((r) => { setSuivi(r.d); setErreur(r.erreur) }) }, [])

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
      const dipRemis = dipIdx >= 0 && i > dipIdx ? jour(dateEtape(c, dipIdx)) : null
      const estSigne = aSigne(c, sigIdx >= 0 ? sigIdx : null)
      const signe = estSigne && sigIdx >= 0 ? jour(dateEtape(c, sigIdx)) : null
      let possibleDes: Date | null = null
      if (sigIdx >= 0 && stages[sigIdx]) {
        const d = delaiEtape(stages[sigIdx], c, sigIdx)
        if (d) possibleDes = d.des
      }
      if (!possibleDes && dipRemis) possibleDes = plusUnMois(dipRemis)
      const dernier = ds[ds.length - 1]
      const groupe: Ligne['groupe'] = estSigne ? 'signe' : c.closed ? 'arrete' : !dipRemis ? 'avant'
        : possibleDes && possibleDes.getTime() <= aujourdhui.getTime() ? 'possible' : 'attente'
      out.push({ c, idx, i, dipGenere: jour(docs.dip), dipRemis, possibleDes, contratGenere: jour(docs.contrat),
        docusign: dernier ? { le: jour(dernier.le), doc: dernier.doc } : null, signe, estSigne, groupe })
    })
    return out.sort((a, b) => b.i - a.i || a.c.name.localeCompare(b.c.name, 'fr'))
  }, [candidates, suivi, stages, dipIdx, sigIdx, N])

  const compte = (f: Filtre) => lignes.filter((l) => dansFiltre(l, f)).length
  const t = sansAccent(cherche.trim())
  const vues = lignes.filter((l) => dansFiltre(l, filtre) && (!t || sansAccent(l.c.name + ' ' + (l.c.zone ?? '')).includes(t)))

  const onglets = (
    <div style={{ display: 'flex', gap: 6, marginBottom: 16 }}>
      {([['suivi', 'Suivi des contrats'], ['conditions', 'Conditions du contrat']] as const).map(([k, l]) => (
        <button key={k} type="button" onClick={() => onOnglet(k)} aria-pressed={onglet === k}
          style={{ border: '0.5px solid transparent', background: onglet === k ? ACCENT : '#F2F2F7', color: onglet === k ? '#fff' : '#1D1D1F', borderRadius: 9, padding: '7px 13px', fontSize: 13, fontWeight: 500, cursor: 'pointer', fontFamily: 'inherit' }}>{l}</button>
      ))}
    </div>
  )

  return (
    <div>
      <div style={{ display: 'flex', alignItems: 'baseline', gap: 10, marginBottom: 12 }}>
        <h1 style={{ margin: 0, fontSize: 24, fontWeight: 600 }} title="Le DIP et le contrat de chaque candidat : remis, délai légal, généré, envoyé, signé">Contrats</h1>
        {onglet === 'suivi' && <span style={{ fontSize: 13, color: MUT }}>{lignes.length}</span>}
      </div>
      {onglets}
      {onglet === 'conditions' ? <ConditionsContrat /> : (<>
        {dipIdx < 0 && <div style={{ fontSize: 13, color: '#A4520F', marginBottom: 10 }}>⚠ Aucune étape du parcours ne s'appelle « DIP » : seuls les documents générés et les envois DocuSign sont suivis.</div>}
        {sigIdx < 0 && <div style={{ fontSize: 13, color: '#A4520F', marginBottom: 10 }}>⚠ Aucune étape du parcours ne s'appelle « Signature » : la signature ne se lit pas.</div>}
        {erreur && <div style={{ fontSize: 13, color: '#9B2C2C', marginBottom: 10 }}>⚠ Les documents générés n'ont pas pu être lus ({erreur}).</div>}
        <div className="crm-ct-tuiles" style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(170px, 1fr))', gap: 10, marginBottom: 14 }}>
          {([['attente', 'Délai légal en cours', '#A4520F'], ['possible', 'Signature possible', VERT], ['signe', 'Signés', '#1D1D1F']] as const).map(([k, l, col]) => (
            <button key={k} type="button" onClick={() => setFiltre(filtre === k ? 'encours' : k)} aria-pressed={filtre === k}
              style={{ textAlign: 'left', background: '#fff', border: `1px solid ${filtre === k ? ACCENT : LIGNE}`, borderRadius: 14, padding: '11px 14px', cursor: 'pointer', fontFamily: 'inherit' }}
              title={k === 'attente' ? 'DIP remis, le contrat ne peut pas encore être signé' : k === 'possible' ? 'Le délai est passé : le contrat peut être signé' : 'Étape « Signature » validée ou parcours abouti'}>
              <div style={{ fontSize: 22, fontWeight: 600, color: col, lineHeight: 1.15 }}>{compte(k)}</div>
              <div style={{ fontSize: 12, color: MUT, fontWeight: 500 }}>{l}</div>
            </button>
          ))}
        </div>
        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', alignItems: 'center', marginBottom: 10 }}>
          {([['encours', 'En cours'], ['tous', 'Tous, arrêtés compris']] as const).map(([k, l]) => (
            <button key={k} type="button" onClick={() => setFiltre(k)} aria-pressed={filtre === k}
              style={{ border: '0.5px solid transparent', background: filtre === k ? ACCENT : '#F2F2F7', color: filtre === k ? '#fff' : '#1D1D1F', borderRadius: 6, padding: '4px 10px', fontSize: 12, fontWeight: 500, cursor: 'pointer', fontFamily: 'inherit' }}>
              {l} <span style={{ opacity: .75, marginLeft: 3 }}>{compte(k)}</span>
            </button>
          ))}
          <input value={cherche} onChange={(e) => setCherche(e.target.value)} placeholder="🔍 Un candidat, un lieu…" aria-label="Chercher un candidat"
            style={{ marginLeft: 'auto', width: 220, maxWidth: '100%', border: '1px solid rgba(60,60,67,.16)', borderRadius: 8, padding: '6px 9px', fontSize: 12.5, fontFamily: 'inherit' }} />
        </div>
        <div style={{ background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 14, overflow: 'hidden' }}>
          <div className="crm-ct-tete" style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '8px 14px', borderBottom: `1px solid ${LIGNE}`, fontSize: 10.5, fontWeight: 600, letterSpacing: '.06em', textTransform: 'uppercase', color: MUT }}>
            <span style={{ flex: '1 1 auto' }}>Candidat</span>
            <span style={{ width: 44, flex: '0 0 auto' }}>Étape</span>
            <span style={COL} title="Date du DIP généré (Documents)">DIP généré</span>
            <span style={COL} title="Validation de l’étape DIP">DIP remis</span>
            <span style={COLL} title="Le délai réglé sur l’étape « Signature », sinon un mois après le DIP (art. X.27 CDE)">Signature possible</span>
            <span style={COL}>Contrat généré</span>
            <span style={COL} title="Dernier envoi pour signature électronique">DocuSign</span>
            <span style={COL}>Signé</span>
          </div>
          {suivi === null && !erreur && <div style={{ padding: 16, fontSize: 13, color: MUT }}>Lecture des contrats…</div>}
          {suivi !== null && vues.length === 0 && <div style={{ padding: 16, fontSize: 13, color: MUT }}>{lignes.length ? 'Aucun candidat ne correspond.' : 'Aucun candidat n’est encore arrivé au DIP.'}</div>}
          {vues.map((l) => <LigneContrat key={l.idx} l={l} N={N} phases={phases} aujourdhui={aujourdhui} onOuvrir={() => onOuvrir(l.idx)} />)}
        </div>
      </>)}
    </div>
  )
}

const COL: React.CSSProperties = { width: 92, flex: '0 0 auto' }
const COLL: React.CSSProperties = { width: 132, flex: '0 0 auto' }

function dansFiltre(l: Ligne, f: Filtre): boolean {
  if (f === 'tous') return true
  if (f === 'encours') return l.groupe === 'attente' || l.groupe === 'possible' || l.groupe === 'avant'
  return l.groupe === f
}

function LigneContrat({ l, N, phases, aujourdhui, onOuvrir }: { l: Ligne; N: number; phases: Phase[]; aujourdhui: Date; onOuvrir: () => void }) {
  const date = (d: Date | null, l: string) => <span className="crm-ct-c" data-l={l} style={{ ...COL, color: d ? '#1D1D1F' : '#C7C7CC' }}>{d ? court(d) : '—'}</span>
  let possible: React.ReactNode
  if (l.estSigne) possible = <span style={{ color: '#C7C7CC' }}>—</span>
  else if (!l.possibleDes) possible = <span style={{ color: MUT }} title="Le délai part de la remise du DIP">après le DIP</span>
  else if (l.possibleDes.getTime() <= aujourdhui.getTime()) possible = <span style={{ color: VERT, fontWeight: 600 }}>✓ depuis le {court(l.possibleDes)}</span>
  else {
    const j = Math.round((l.possibleDes.getTime() - aujourdhui.getTime()) / 86400000)
    possible = <span style={{ color: '#A4520F', fontWeight: 600 }} title={`Le contrat ne peut pas être signé avant le ${court(l.possibleDes)}`}>le {court(l.possibleDes)} · J-{j}</span>
  }
  return (
    <button type="button" onClick={onOuvrir} className="crm-ct-ligne"
      style={{ width: '100%', display: 'flex', alignItems: 'center', gap: 10, padding: '9px 14px', border: 'none', borderTop: `1px solid ${LIGNE}`, background: '#fff', cursor: 'pointer', textAlign: 'left', fontFamily: 'inherit', fontSize: 12.5, color: '#1D1D1F' }}>
      <span className="crm-ct-nom" style={{ flex: '1 1 auto', minWidth: 0 }}>
        <span style={{ display: 'block', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{l.c.name}</span>
        <span style={{ display: 'block', fontSize: 11.5, color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
          {[l.c.zone, l.c.closed && !l.estSigne ? `arrêté${l.c.closureReason ? ` — ${l.c.closureReason}` : ''}` : ''].filter(Boolean).join(' · ')}
        </span>
      </span>
      <BadgeEtape i={l.i} N={N} phases={phases} gris={!!l.c.closed && !l.estSigne} />
      {date(l.dipGenere, 'DIP généré')}
      {date(l.dipRemis, 'DIP remis')}
      <span className="crm-ct-c" data-l="Signature possible" style={COLL}>{possible}</span>
      {date(l.contratGenere, 'Contrat généré')}
      <span className="crm-ct-c" data-l="DocuSign" style={{ ...COL, color: l.docusign ? '#1D1D1F' : '#C7C7CC' }} title={l.docusign ? `« ${l.docusign.doc} » envoyé pour signature` : undefined}>{l.docusign ? `✍ ${court(l.docusign.le)}` : '—'}</span>
      <span className="crm-ct-c" data-l="Signé" style={{ ...COL, color: l.estSigne ? VERT : '#C7C7CC', fontWeight: l.estSigne ? 600 : 400 }}>{l.estSigne ? (l.signe ? `✓ ${court(l.signe)}` : '✓') : '—'}</span>
    </button>
  )
}

