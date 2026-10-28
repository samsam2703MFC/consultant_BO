/**
 * Leads → « Réponses & tri » (client, oct. 2026 — maquette A retenue parmi
 * quatre : « un tableau avec tous les leads et les réponses aux questions du
 * form, pour les classer par après en prospect formule 3 ou à recontacter »).
 *
 * Une ligne par fiche, une colonne par question : les trois réponses Facebook
 * (les MÊMES dans chaque formulaire franchise, FR comme NL — codes rendus par
 * `GET /leads/reponses`) et, quand il est rempli, ce que le questionnaire du
 * CRM dit de ses moyens. « Tri proposé » se DÉDUIT (`triDe`), jamais saisi :
 * il ne fait que proposer. Ce qu'on décide passe par les gestes qui existent
 * déjà — la formule 1·2·3 de la fiche, le statut « À recontacter » + un rappel,
 * le statut « Newsletter », « Écrire » —, donc « À traiter », l'envoi groupé et
 * les newsletters en profitent sans ressaisie.
 */
import { useEffect, useMemo, useState } from 'react'
import { listLeadsReponses, type LeadReponses } from './api'
import { arriveeDossier, celluleCsv, clamp, formuleDe, FORMULES, type Candidate, type Formule } from './data'

const ACCENT = '#8D1D2C'
const MUT = '#8A847C'
const PALE = '#B8B2A8'
const LIGNE = 'rgba(35,34,32,.09)'
const VERT = '#1A6629'
const BLEU = '#2E5E8C'
const AMBRE = '#8A5A12'
const VIOLET = '#6B5B95'

type Col = 'd' | 'i' | 'm' | 'fonds' | 'proprio'
export type Tri = 'appeler' | 'f3' | 'recontacter' | 'newsletter' | 'qualifier'

const DEM: Record<string, [string, string, string]> = {
  bientot: ['🚀 Démarre bientôt', '#E7F2EA', VERT], echanger: ['💬 Veut échanger', '#E8F0F8', BLEU],
  reflexion: ['🤔 En réflexion', '#FBF1DE', AMBRE], rien: ['Pas de projet', '#F1ECE4', MUT],
}
const INV: Record<string, [string, string, string]> = {
  pret: ['✓ Prêt', '#E7F2EA', VERT], cond: ['Oui, conditions d’abord', '#E8F0F8', BLEU],
  tard: ['Pas tout de suite', '#FBF1DE', AMBRE], non: ['Non', '#FBEEEF', '#9B2C2C'],
}
const MOT: Record<string, [string, string, string]> = {
  creer: ['Créer mon entreprise', '#E7F2EA', VERT], local: ['Commerce local', '#E8F0F8', BLEU],
  concept: ['Concept existant', '#E8F0F8', BLEU], decouvrir: ['Découvrir le concept', '#F1ECE4', MUT],
}
export const TRIS: Record<Tri, [string, string, string]> = {
  appeler: ['📞 À appeler', '#E7F2EA', VERT], f3: ['Formule 3 probable', '#FBF1DE', AMBRE],
  recontacter: ['⏰ À recontacter', '#E8F0F8', BLEU], newsletter: ['✉ Newsletter', '#EFEAF7', VIOLET],
  qualifier: ['? À qualifier', '#F1ECE4', MUT],
}
const ORDRE_TRI: Tri[] = ['appeler', 'f3', 'recontacter', 'newsletter', 'qualifier']
const RANG: Record<string, string[]> = {
  d: ['bientot', 'echanger', 'reflexion', 'rien', ''], i: ['pret', 'cond', 'tard', 'non', ''],
  m: ['creer', 'local', 'concept', 'decouvrir', ''], fonds: ['70+', '40-70', '10-40', '0-10', 'ad', ''],
}
const STATUT_COUL: Record<string, [string, string]> = {
  'Newsletter': ['#EFEAF7', VIOLET], 'À recontacter': ['#E8F0F8', BLEU], 'Mauvais moment': ['#FBF1DE', AMBRE], 'Profil à revoir': ['#F1ECE4', MUT],
}

/** Fonds propres déclarés (options FRANÇAISES du questionnaire) → code. */
export const fondsCode = (v?: string): '' | '0-10' | '10-40' | '40-70' | '70+' | 'ad' => {
  const t = (v ?? '').toLowerCase()
  if (!t) return ''
  if (/^plus de 70/.test(t)) return '70+'
  if (/^40\s?000/.test(t)) return '40-70'
  if (/^10\s?000/.test(t)) return '10-40'
  if (/^0 à 10/.test(t)) return '0-10'
  return 'ad'
}
const FONDS_COURT: Record<string, string> = { '0-10': '0–10 k€', '10-40': '10–40 k€', '40-70': '40–70 k€', '70+': '70 k€ +', ad: 'à déterminer' }
/** La formule que ses fonds propres désignent : ≥ 40 k€ → 1 · 10–40 k€ ou
 *  propriétaire → 2 · 0–10 k€ sans être propriétaire → 3. Sans questionnaire : rien. */
export const formuleSuggeree = (r?: LeadReponses): Formule | null => {
  const f = fondsCode(r?.fonds)
  if (f === '70+' || f === '40-70') return 1
  if (f === '10-40') return 2
  if (f === '0-10') return /^oui/i.test(r?.proprio ?? '') ? 2 : 3
  return null
}
/**
 * Le tri proposé — la règle présentée au client avec les maquettes, dans cet
 * ordre : pas de réponse → à qualifier ; motivé (veut échanger / démarre) mais
 * « pas tout de suite » ou « non » à investir, ou 0–10 k€ sans être
 * propriétaire → formule 3 probable ; questionnaire rempli, ou motivé et prêt /
 * oui sous conditions sans venir seulement « découvrir » → à appeler ; en
 * réflexion mais ouvert → à recontacter ; pas de projet, « découvrir le
 * concept » ou « non » → newsletter.
 */
export const triDe = (r?: LeadReponses): Tri => {
  if (!r || (!r.d && !r.i && !r.m && !r.fonds)) return 'qualifier'
  const motive = r.d === 'echanger' || r.d === 'bientot'
  if ((motive && (r.i === 'tard' || r.i === 'non')) || formuleSuggeree(r) === 3) return 'f3'
  if (r.fonds && fondsCode(r.fonds) !== 'ad') return 'appeler'
  if (motive && r.i !== 'tard' && r.i !== 'non' && r.m !== 'decouvrir') return 'appeler'
  if (r.d === 'reflexion' && r.i !== 'non' && r.m !== 'decouvrir') return 'recontacter'
  if (r.d === 'rien' || r.m === 'decouvrir' || r.i === 'non') return 'newsletter'
  return 'recontacter'
}

type Ligne = { c: Candidate; idx: number; r?: LeadReponses; tri: Tri; sugg: Formule | null; arrivee: number }
type Tris = 'nom' | 'lieu' | 'etape' | 'arrivee' | 'd' | 'i' | 'm' | 'fonds' | 'tri' | 'formule'

export default function ReponsesTri({ candidates, N, lieuLabel, onOuvrir, onFormule, onStatut, onEcrire }: {
  candidates: Candidate[]
  N: number
  lieuLabel: (c: Candidate) => string
  onOuvrir: (idx: number) => void
  /** Pose la formule sur ces fiches (note au fil de chacune). */
  onFormule: (fiches: Candidate[], f: Formule) => void
  /** Statut « Le garder autrement » (+ rappel dans N mois) sur ces fiches. */
  onStatut: (fiches: Candidate[], statut: string, rappelMois: number | null) => Promise<void>
  onEcrire: (fiches: Candidate[]) => void
}) {
  const [reps, setReps] = useState<Map<string, LeadReponses> | null | 'erreur'>(null)
  const lire = () => { setReps(null); void listLeadsReponses().then((l) => setReps(l ? new Map(l.map((x) => [x.email, x])) : 'erreur')) }
  useEffect(lire, [])
  const [triVue, setTriVue] = useState<Tri | ''>('')
  const [lieu, setLieu] = useState('')
  const [cherche, setCherche] = useState('')
  const [arretes, setArretes] = useState(false)
  const [filtres, setFiltres] = useState<{ col: Col; val: string }[]>([])
  const [ordre, setOrdre] = useState<{ k: Tris; asc: boolean }>({ k: 'tri', asc: true })
  const [sel, setSel] = useState<Set<number>>(new Set())
  const [busy, setBusy] = useState(false)
  const [aide, setAide] = useState(false)

  const lignes = useMemo((): Ligne[] => {
    const m = reps instanceof Map ? reps : new Map<string, LeadReponses>()
    return candidates.map((c, idx) => ({ c, idx }))
      .filter(({ c }) => arretes || (!c.closed && !c.autoArchived))
      .map(({ c, idx }) => {
        const r = m.get((c.email ?? '').trim().toLowerCase())
        return { c, idx, r, tri: triDe(r), sugg: formuleSuggeree(r), arrivee: arriveeDossier(c) || 0 }
      })
  }, [candidates, reps, arretes])

  const valeur = (l: Ligne, col: Col): string => col === 'fonds' ? fondsCode(l.r?.fonds) : col === 'proprio' ? (l.r?.proprio ?? '') : (l.r?.[col] ?? '')
  const q = cherche.trim().toLowerCase()
  const avantTri = lignes.filter((l) => (!lieu || lieuLabel(l.c) === lieu)
    && filtres.every((f) => valeur(l, f.col) === f.val)
    && (!q || l.c.name.toLowerCase().includes(q) || (l.c.email ?? '').toLowerCase().includes(q) || lieuLabel(l.c).toLowerCase().includes(q)))
  const compte = (t: Tri | '') => t ? avantTri.filter((l) => l.tri === t).length : avantTri.length
  const rang = (k: string, v: string) => { const i = RANG[k].indexOf(v); return i < 0 ? 99 : i }
  const cle = (l: Ligne, k: Tris): number | string => {
    switch (k) {
      case 'nom': return l.c.name.toLowerCase()
      case 'lieu': return lieuLabel(l.c).toLowerCase()
      case 'etape': return -clamp(l.c.stageIdx, N)
      case 'arrivee': return -l.arrivee
      case 'd': case 'i': case 'm': return rang(k, l.r?.[k] ?? '')
      case 'fonds': return rang('fonds', fondsCode(l.r?.fonds))
      case 'tri': return ORDRE_TRI.indexOf(l.tri)
      case 'formule': return l.c.formule ?? l.sugg ?? 9
    }
  }
  const affichees = avantTri.filter((l) => !triVue || l.tri === triVue).sort((a, b) => {
    const x = cle(a, ordre.k), y = cle(b, ordre.k)
    const c = x < y ? -1 : x > y ? 1 : 0
    return (ordre.asc ? c : -c) || b.arrivee - a.arrivee
  })
  const lieux = useMemo(() => Array.from(new Set(lignes.map((l) => lieuLabel(l.c)))).sort((a, b) => a.localeCompare(b, 'fr')), [lignes])
  const coches = affichees.filter((l) => sel.has(l.idx))
  const tout = affichees.length > 0 && coches.length === affichees.length
  const repondu = lignes.filter((l) => l.r && (l.r.d || l.r.i || l.r.m || l.r.fonds)).length

  const filtrer = (col: Col, val: string) => { if (val && !filtres.some((f) => f.col === col)) setFiltres((fs) => [...fs, { col, val }]) }
  const trierPar = (k: Tris) => setOrdre((o) => (o.k === k ? { k, asc: !o.asc } : { k, asc: true }))
  const fiches = () => coches.map((l) => l.c)
  const agir = async (fn: () => Promise<void> | void) => { if (busy) return; setBusy(true); try { await fn() } finally { setBusy(false); setSel(new Set()) } }

  const exporter = () => {
    const tete = ['Nom', 'E-mail', 'Téléphone', 'Lieu', 'Étape', 'Arrivé le', 'Formulaire', 'Démarche', 'Prêt à investir', 'Motivation', 'Fonds propres', 'Propriétaire', 'Échéance', 'Activité principale', 'Tri proposé', 'Formule', 'Statut']
    const rows = affichees.map((l) => [l.c.name, l.c.email ?? '', l.c.phone ?? '', lieuLabel(l.c), l.c.closed ? 'arrêté' : `${clamp(l.c.stageIdx, N) + 1}/${N}`,
      l.arrivee ? new Date(l.arrivee).toLocaleDateString('fr-BE') : '', l.r?.form ?? '',
      l.r?.brut.d?.[1] ?? '', l.r?.brut.i?.[1] ?? '', l.r?.brut.m?.[1] ?? '', l.r?.fonds ?? '', l.r?.proprio ?? '', l.r?.echeance ?? '', l.r?.activite ?? '',
      TRIS[l.tri][0].replace(/^\S+\s(?=[A-ZÀ-Ü])/u, ''), l.c.formule ? `Formule ${l.c.formule}` : l.sugg ? `Formule ${l.sugg} (suggérée)` : '', l.c.leadStatus ?? ''])
    const csv = [tete, ...rows].map((r) => r.map((v) => celluleCsv(String(v ?? ''))).join(';')).join('\r\n')
    const url = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }))
    const a = document.createElement('a')
    const j = new Date()
    a.href = url; a.download = `leads-reponses-tri-${j.getFullYear()}-${String(j.getMonth() + 1).padStart(2, '0')}-${String(j.getDate()).padStart(2, '0')}.csv`
    document.body.appendChild(a); a.click(); a.remove()
    setTimeout(() => URL.revokeObjectURL(url), 2000)
  }

  const col = (w: number): React.CSSProperties => ({ width: w, flex: '0 0 auto', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' })
  const puce = (on: boolean): React.CSSProperties => ({ border: `1px solid ${on ? '#232220' : 'rgba(35,34,32,.16)'}`, background: on ? '#232220' : '#fff', color: on ? '#fff' : '#5C5950', borderRadius: 8, padding: '5px 11px', fontSize: 12.5, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', display: 'inline-flex', alignItems: 'center', gap: 6 })
  const champ: React.CSSProperties = { border: '1px solid rgba(35,34,32,.16)', borderRadius: 8, padding: '6px 10px', fontSize: 12.5, fontFamily: 'inherit', background: '#fff', color: '#232220' }
  const action = (fond: string, plein = true): React.CSSProperties => ({ border: plein ? 'none' : `1px solid ${fond}`, background: plein ? fond : '#fff', color: plein ? '#fff' : fond, borderRadius: 8, padding: '6px 11px', fontSize: 12, fontWeight: 700, cursor: busy ? 'wait' : 'pointer', fontFamily: 'inherit' })
  // `cls` : la place de la cellule dans la carte du téléphone (`.crm-rt-*`, styles.css).
  const badge = (txt: string, fond: string, fg: string, w: number, titre?: string, onClick?: () => void, cls?: string) => (
    <span className={cls} style={col(w)}>
      <button type="button" disabled={!onClick} onClick={onClick} title={titre}
        style={{ display: 'inline-block', width: w, height: 20, lineHeight: '20px', border: 'none', borderRadius: 5, background: fond, color: fg, fontSize: 10.5, fontWeight: 700, padding: '0 5px', fontFamily: 'inherit', cursor: onClick ? 'pointer' : 'default', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', textAlign: 'center' }}>{txt}</button>
    </span>
  )
  const reponse = (l: Ligne, k: 'd' | 'i' | 'm', table: Record<string, [string, string, string]>, w: number) => {
    const v = l.r?.[k] ?? ''
    if (!v) return <span className="crm-rt-rep crm-rt-vide" style={{ ...col(w), textAlign: 'center', color: '#D6D0C6' }}>—</span>
    const [t, f, g] = table[v]
    const b = l.r?.brut[k]
    return badge(t, f, g, w, b ? `${b[0]}\n« ${b[1]} »\n(un clic : seulement cette réponse)` : undefined, () => filtrer(k, v), 'crm-rt-rep')
  }
  const entete = (k: Tris, label: string, w: number | null, titre?: string) => (
    <button type="button" onClick={() => trierPar(k)} title={titre} className={k === 'nom' || k === 'tri' ? undefined : 'crm-rt-x'}
      style={{ ...(w ? col(w) : { flex: '1 1 auto', minWidth: 150 }), border: 'none', background: 'none', padding: 0, textAlign: 'left', fontFamily: 'inherit', fontSize: 10, fontWeight: 800, letterSpacing: '.08em', textTransform: 'uppercase', color: ordre.k === k ? '#232220' : PALE, cursor: 'pointer' }}>
      {label}{ordre.k === k ? (ordre.asc ? ' ▴' : ' ▾') : ''}
    </button>
  )
  const NOM_COL: Record<Col, string> = { d: 'Démarche', i: 'Prêt à investir', m: 'Motivation', fonds: 'Fonds propres', proprio: 'Propriétaire' }
  const libelleFiltre = (f: { col: Col; val: string }) => f.col === 'd' ? DEM[f.val]?.[0] : f.col === 'i' ? INV[f.val]?.[0] : f.col === 'm' ? MOT[f.val]?.[0] : f.col === 'fonds' ? FONDS_COURT[f.val] : f.val

  if (reps === null) return <div style={{ fontSize: 13, color: MUT, padding: '8px 0' }}>Lecture des réponses…</div>
  if (reps === 'erreur') return (
    <div style={{ fontSize: 13, color: '#9B2C2C', background: '#FBEFEF', border: '1px solid #EBCACA', borderRadius: 10, padding: '10px 14px' }}>
      Les réponses n'ont pas pu être lues. <button type="button" onClick={lire} style={{ border: 'none', background: 'none', color: ACCENT, fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit', padding: 0 }}>Réessayer</button>
    </div>
  )

  return (
    <div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', marginBottom: 10 }}>
        <span style={{ fontSize: 13, color: MUT }}><b style={{ color: '#232220' }}>{lignes.length}</b> {arretes ? 'fiches' : 'dossiers ouverts'} · <b style={{ color: '#232220' }}>{repondu}</b> ont répondu</span>
        <button type="button" onClick={() => setAide((a) => !a)} aria-expanded={aide} title="Comment le tri est calculé"
          style={{ width: 22, height: 22, borderRadius: '50%', border: '1px solid rgba(35,34,32,.2)', background: aide ? '#232220' : '#fff', color: aide ? '#fff' : MUT, fontSize: 12, fontWeight: 800, cursor: 'pointer', fontFamily: 'inherit', padding: 0 }}>?</button>
        <span style={{ marginLeft: 'auto', display: 'inline-flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
          <label style={{ display: 'inline-flex', alignItems: 'center', gap: 6, fontSize: 12.5, color: '#5C5950', cursor: 'pointer' }}>
            <input type="checkbox" checked={arretes} onChange={(e) => { setArretes(e.target.checked); setSel(new Set()) }} style={{ accentColor: ACCENT }} />Avec les dossiers arrêtés
          </label>
          <select value={lieu} onChange={(e) => { setLieu(e.target.value); setSel(new Set()) }} aria-label="Lieu" style={{ ...champ, maxWidth: 220 }}>
            <option value="">📍 Tous les lieux</option>
            {lieux.map((x) => <option key={x} value={x}>{x}</option>)}
          </select>
          <input value={cherche} onChange={(e) => setCherche(e.target.value)} placeholder="🔍 Nom, e-mail, lieu…" style={{ ...champ, width: 200 }} />
          <button type="button" onClick={exporter} disabled={!affichees.length} style={{ ...action('#5C5950', false), borderColor: 'rgba(35,34,32,.16)' }} title="La liste affichée, pour Excel">⬇ Exporter ({affichees.length})</button>
        </span>
      </div>

      {aide && (
        <div style={{ fontSize: 12.5, color: '#3A3833', background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 12, padding: '12px 14px', marginBottom: 12, lineHeight: 1.6 }}>
          <b>Tri proposé</b> — déduit des réponses, dans cet ordre : <b>? À qualifier</b> aucune réponse · <b>Formule 3 probable</b> veut échanger ou démarre, mais « pas tout de suite » ou « non » à investir — ou 0–10 k€ de fonds propres sans être propriétaire · <b>📞 À appeler</b> questionnaire rempli, ou veut échanger / démarre, prêt ou « oui, conditions d’abord », sans venir seulement découvrir · <b>⏰ À recontacter</b> en réflexion, ouvert à investir · <b>✉ Newsletter</b> pas de projet, vient découvrir le concept, ou « non ».<br />
          <b>Formule</b> — celle posée sur la fiche ; sinon, en pointillés, celle que désignent ses fonds propres (≥ 40 k€ → 1 · 10–40 k€ ou propriétaire → 2 · 0–10 k€ → 3). Un clic sur une réponse ne garde que les leads qui l’ont donnée ; un clic sur un titre de colonne trie.
        </div>
      )}

      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center', marginBottom: 10 }}>
        <button type="button" onClick={() => { setTriVue(''); setSel(new Set()) }} style={puce(triVue === '')}>Tous <span style={{ fontSize: 11, fontWeight: 800, opacity: .7 }}>{compte('')}</span></button>
        {ORDRE_TRI.map((t) => (
          <button key={t} type="button" onClick={() => { setTriVue(triVue === t ? '' : t); setSel(new Set()) }} style={puce(triVue === t)}>
            {TRIS[t][0]} <span style={{ fontSize: 11, fontWeight: 800, opacity: .7 }}>{compte(t)}</span>
          </button>
        ))}
        {filtres.map((f) => (
          <span key={f.col} style={{ display: 'inline-flex', alignItems: 'center', gap: 6, background: '#F6EEEE', color: ACCENT, borderRadius: 8, padding: '5px 10px', fontSize: 12, fontWeight: 700 }}>
            {NOM_COL[f.col]} : {libelleFiltre(f)}
            <button type="button" onClick={() => setFiltres((fs) => fs.filter((x) => x.col !== f.col))} aria-label={`Retirer le filtre ${NOM_COL[f.col]}`}
              style={{ border: 'none', background: 'none', color: ACCENT, cursor: 'pointer', fontSize: 14, lineHeight: 1, padding: 0 }}>×</button>
          </span>
        ))}
      </div>

      {coches.length > 0 && (
        <div role="status" style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap', background: '#F6F3EE', border: `1px solid ${LIGNE}`, borderRadius: 10, padding: '8px 12px', marginBottom: 10, fontSize: 12.5 }}>
          <b>{coches.length} sélectionné{coches.length > 1 ? 's' : ''}</b>
          <span style={{ marginLeft: 'auto', display: 'inline-flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' }}>
            <span style={{ fontSize: 12, color: MUT, fontWeight: 700 }}>Formule</span>
            {FORMULES.map((f) => (
              <button key={f.n} type="button" disabled={busy} title={`Formule ${f.n} · « ${f.titre} » sur les ${coches.length} fiches`}
                onClick={() => void agir(() => onFormule(fiches(), f.n))} style={{ ...action(f.couleur), padding: '6px 10px' }}>{f.n}</button>
            ))}
            <button type="button" disabled={busy} onClick={() => void agir(() => onStatut(fiches(), 'À recontacter', 3))} style={action(BLEU)}
              title="Statut « À recontacter » et un rappel dans 3 mois sur chaque fiche">⏰ À recontacter · 3 mois</button>
            <button type="button" disabled={busy} onClick={() => void agir(() => onStatut(fiches(), 'Newsletter', null))} style={action(VIOLET)}
              title="Statut « Newsletter » : ils reçoivent les newsletters au public « Statut Newsletter »">✉ Newsletter</button>
            <button type="button" disabled={busy} onClick={() => onEcrire(fiches())} style={action(ACCENT, false)}>✉ Écrire aux {coches.length}</button>
          </span>
        </div>
      )}

      <div style={{ overflowX: 'auto' }}>
        <div className="crm-rt-table" style={{ minWidth: 1380 }}>
          <div className="crm-rt-tete" style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '0 8px 8px', borderBottom: `1px solid ${LIGNE}` }}>
            <span style={col(20)}><input type="checkbox" checked={tout} disabled={!affichees.length} aria-label="Tout sélectionner"
              onChange={() => setSel(tout ? new Set() : new Set(affichees.map((l) => l.idx)))} style={{ accentColor: ACCENT }} /></span>
            {entete('nom', 'Nom', null)}
            {entete('lieu', 'Lieu', 130)}
            {entete('etape', 'Étape', 46)}
            {entete('arrivee', 'Arrivé', 52)}
            {entete('d', 'Démarche', 128, 'Où en êtes-vous dans votre démarche ? (formulaire Facebook)')}
            {entete('i', 'Prêt à investir', 146, 'Prêt(e) à vous investir personnellement et financièrement ? (formulaire Facebook)')}
            {entete('m', 'Motivation', 136, 'Qu’est-ce qui vous motive ? (formulaire Facebook)')}
            {entete('fonds', 'Fonds', 82, 'Fonds propres déclarés (questionnaire du CRM)')}
            <span className="crm-rt-x" style={{ ...col(56), fontSize: 10, fontWeight: 800, letterSpacing: '.06em', textTransform: 'uppercase', color: PALE }} title="Propriétaire de son logement (questionnaire du CRM)">Proprio</span>
            {entete('tri', 'Tri proposé', 134)}
            {entete('formule', 'Form.', 40, 'Formule posée sur la fiche, ou suggérée (pointillés)')}
            <span className="crm-rt-x" style={{ ...col(108), fontSize: 10, fontWeight: 800, letterSpacing: '.08em', textTransform: 'uppercase', color: PALE }}>Statut</span>
          </div>
          {affichees.length === 0 && <div style={{ padding: '18px 8px', fontSize: 13, color: PALE }}>Personne ne correspond.</div>}
          {affichees.map((l) => {
            const { c } = l
            const on = sel.has(l.idx)
            const fc = fondsCode(l.r?.fonds)
            const posee = formuleDe(c.formule)
            const st = (c.leadStatus ?? '').trim()
            const [tt, tf, tg] = TRIS[l.tri]
            return (
              <div key={l.idx} className="crm-rt-ligne" style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '6px 8px', borderBottom: `1px solid ${LIGNE}`, fontSize: 13, background: on ? '#FBF8F3' : 'transparent' }}>
                <span style={col(20)}><input type="checkbox" checked={on} aria-label={`Sélectionner ${c.name}`} style={{ accentColor: ACCENT }}
                  onChange={() => setSel((s) => { const n = new Set(s); if (n.has(l.idx)) n.delete(l.idx); else n.add(l.idx); return n })} /></span>
                <button type="button" onClick={() => onOuvrir(l.idx)} title={`Ouvrir la fiche${l.r?.form ? ` — formulaire « ${l.r.form} »` : ''}`} className="crm-rt-nom"
                  style={{ flex: '1 1 auto', minWidth: 150, border: 'none', background: 'none', padding: 0, textAlign: 'left', fontFamily: 'inherit', fontSize: 13, fontWeight: 700, color: c.closed ? MUT : '#232220', cursor: 'pointer', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{c.name}</button>
                <span className="crm-rt-lieu" style={{ ...col(130), fontSize: 12.5, color: '#5C5950' }} title={lieuLabel(c)}>{lieuLabel(c)}</span>
                <span className="crm-rt-info" style={{ ...col(46), fontSize: 11.5, fontWeight: 700, color: c.closed ? PALE : '#5C5950' }} title={c.closed ? `Arrêté${c.closureReason ? ` — ${c.closureReason}` : ''}` : undefined}>{c.closed ? 'arrêté' : `${clamp(c.stageIdx, N) + 1}/${N}`}</span>
                <span className="crm-rt-info" style={{ ...col(52), fontSize: 12, color: MUT }}>{l.arrivee ? new Date(l.arrivee).toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit' }) : ''}</span>
                {reponse(l, 'd', DEM, 128)}
                {reponse(l, 'i', INV, 146)}
                {reponse(l, 'm', MOT, 136)}
                {fc
                  ? badge(FONDS_COURT[fc], '#fff', '#232220', 82, `Fonds propres : ${l.r?.fonds}${l.r?.echeance ? `\nÉchéance : ${l.r.echeance}` : ''}${l.r?.activite ? `\nActivité principale : ${l.r.activite}` : ''}\n(un clic : seulement cette réponse)`, () => filtrer('fonds', fc), 'crm-rt-rep')
                  : <span className="crm-rt-rep crm-rt-vide" style={{ ...col(82), textAlign: 'center', color: '#D6D0C6' }}>—</span>}
                <span className={'crm-rt-rep' + (l.r?.proprio ? '' : ' crm-rt-vide')} style={{ ...col(56), fontSize: 12, color: l.r?.proprio ? '#3A3833' : '#D6D0C6' }}>
                  {l.r?.proprio ? <button type="button" onClick={() => filtrer('proprio', l.r!.proprio!)} title="Un clic : seulement cette réponse" style={{ border: 'none', background: 'none', padding: 0, fontFamily: 'inherit', fontSize: 12, color: '#3A3833', cursor: 'pointer' }}>{/^je préfère/i.test(l.r.proprio) ? '—' : l.r.proprio}</button> : '—'}
                </span>
                {badge(tt, tf, tg, 134, undefined, () => { setTriVue(l.tri); setSel(new Set()) }, 'crm-rt-tri')}
                <span className={'crm-rt-form' + (posee || l.sugg ? '' : ' crm-rt-vide')} style={col(40)}>
                  {posee
                    ? <span title={`Formule ${posee.n} · « ${posee.titre} » (posée sur la fiche)`} style={{ display: 'inline-block', width: 34, height: 20, lineHeight: '20px', textAlign: 'center', borderRadius: 5, background: posee.fond, color: posee.couleur, fontSize: 10.5, fontWeight: 800 }}>F{posee.n}</span>
                    : l.sugg
                      ? <span title={`Formule ${l.sugg} suggérée d'après ses fonds propres — pas encore posée`} style={{ display: 'inline-block', width: 34, height: 20, lineHeight: '18px', textAlign: 'center', borderRadius: 5, border: `1px dashed ${formuleDe(l.sugg)!.couleur}`, color: formuleDe(l.sugg)!.couleur, fontSize: 10.5, fontWeight: 800, boxSizing: 'border-box' }}>F{l.sugg}?</span>
                      : null}
                </span>
                <span className={'crm-rt-info' + (st ? '' : ' crm-rt-vide')} style={col(108)}>
                  {st && <span title="Statut « Le garder autrement » de la fiche" style={{ display: 'inline-block', width: 104, height: 20, lineHeight: '20px', textAlign: 'center', borderRadius: 5, background: STATUT_COUL[st]?.[0] ?? '#F1ECE4', color: STATUT_COUL[st]?.[1] ?? MUT, fontSize: 10.5, fontWeight: 700, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{st}</span>}
                </span>
              </div>
            )
          })}
        </div>
      </div>
    </div>
  )
}
