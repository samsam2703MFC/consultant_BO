/**
 * Localisations → « Par province » (client, 11 nov. 2026 : « diviser, pour les candidats et les emplacements, les
 * provinces, ensuite arrondissement, ensuite localité ; sur un bouton directement dans cette liste, générer un score et
 * un CA via le Scouting, avec édition ou correction manuelle possible » ; maquettes a et b validées).
 *
 * Tout est DÉDUIT : la localité = la commune du code postal (table bpost) — pour un candidat, celle de l'emplacement
 * qu'il vise (son propre code postal quand il vise une zone ou rien), pour un emplacement, la sienne ; l'arrondissement
 * vient du code INS de la commune (arrondissements.data.ts), la province du code postal. Le score et le CA sont ceux du
 * modèle du Scouting (moteurScouting.ts : la commune entière, ou la zone de chalandise de l'emplacement) ; le serveur les
 * garde (lib/localites.php) avec la correction de l'équipe, qui l'emporte et que relancer le Scouting n'écrase pas.
 */
import { useEffect, useMemo, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import type { Opportunity, LocEstimation } from './api'
import { ecrireCorrectionLocalite, ecrireEstimationScouting, lireEstimationsLocalites, listZones } from './api'
import type { Candidate, Phase, Stage } from './data'
import { clamp } from './data'
import { BadgeEtape } from './VueCandidats'
import { useTableCp, type InfoCp, type TableCp } from './cpBelgique'

const ACCENT = '#8D1D2C'
const MUT = '#7A736A'
const FAINT = '#B8B2A8'
const FILET = '#E6E0D8'
const SEP = 'rgba(34,34,34,.06)'
const SANS = 'Sans localité'

const STATUT: Record<string, string> = { avail: 'Disponible', prospect: 'Prospection', dip: 'DIP signé', signed: 'Contrat signé', works: 'En travaux', open: 'Ouvert' }

type Cand = { c: Candidate; idx: number; lieu: string }
type Loc = { com: string; cps: string[]; cands: Cand[]; opps: Opportunity[] }
type Arr = { nom: string; locs: Loc[] }
type Prov = { nom: string; arrs: Arr[] }

const norm = (t: string) => t.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim()

/** Commune → nom de l'arrondissement (chargé à la demande : ~10 Ko). */
let arrCache: Map<string, string> | null = null
function useArrondissements(): Map<string, string> | null {
  const [m, setM] = useState(arrCache)
  useEffect(() => {
    if (arrCache) return
    void import('./arrondissements.data').then((d) => {
      const x = new Map<string, string>()
      for (const e of d.ARR_COMMUNES.split(';')) { const [c, n] = e.split('|'); if (c) x.set(c, d.ARRONDISSEMENTS_BE[Number(n)] ?? '') }
      arrCache = x; setM(x)
    })
  }, [])
  return m
}

/** Valeur affichée : la correction de l'équipe, sinon le Scouting. */
const valeur = (e: LocEstimation | undefined) => ({
  score: e?.manuel?.score ?? e?.scouting?.score ?? null,
  ca: e?.manuel?.caHt ?? e?.scouting?.caHt ?? null,
  corrige: !!e?.manuel,
})
const kEuro = (n: number | null) => n == null ? '—' : `${Math.round(n / 1000).toLocaleString('fr-BE')} k€`
const dateCourte = (s: string) => s ? new Date(s.replace(' ', 'T')).toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit' }) : ''

function Score({ v }: { v: number | null }) {
  const st = v == null ? { background: '#EDE7DE', color: FAINT } : v >= 65 ? { background: '#E7F1E8', color: '#3F7A52' } : v >= 50 ? { background: '#F6E7CE', color: '#7A5207' } : { background: '#F6E2E0', color: '#B3261E' }
  return <span style={{ display: 'inline-block', width: 46, textAlign: 'center', borderRadius: 6, padding: '3px 0', fontSize: '11.5px', ...st }}>{v ?? '—'}</span>
}

export function VueProvinces(p: {
  candidates: Candidate[]
  opportunities: Opportunity[]
  stages: Stage[]; phases: Phase[]
  /** L'emplacement que vise la fiche (oppDe d'App). */
  oppDe: (c: Candidate) => Opportunity | null
  /** Le lieu de la fiche, en clair. */
  lieuDe: (c: Candidate) => string
  onOuvrirCandidat: (idx: number) => void
  onOuvrirLieu: (k: string) => void
  onFlash: (t: string) => void
  /** « ◧ Liste des lieux » : la vue en volets de Localisations. */
  onListe: () => void
}) {
  const table = useTableCp()
  const arrs = useArrondissements()
  const [est, setEst] = useState<Record<string, LocEstimation>>({})
  const [estLu, setEstLu] = useState<'lecture' | 'ok' | string>('lecture')
  const [afficher, setAfficher] = useState<'tous' | 'candidats' | 'emplacements'>('tous')
  const [ouv, setOuv] = useState<Set<string>>(new Set())
  const [cherche, setCherche] = useState('')
  const [file, setFile] = useState<string[]>([])
  const [enCours, setEnCours] = useState<{ cle: string; msg: string } | null>(null)
  const [corr, setCorr] = useState<{ cle: string; nom: string } | null>(null)
  const arret = useRef(false)
  const zonesRef = useRef<Map<number, string[]> | null>(null)

  useEffect(() => {
    void lireEstimationsLocalites().then((r) => { if (r.d) { setEst(r.d.estimations ?? {}); setEstLu('ok') } else setEstLu(r.erreur) })
  }, [])

  const arbre = useMemo((): Prov[] | null => {
    if (!table || !arrs) return null
    const parNom = new Map<string, InfoCp>()
    for (const i of table.values()) {
      if (!parNom.has(norm(i.commune))) parNom.set(norm(i.commune), i)
      for (const l of i.localites) if (!parNom.has(norm(l))) parNom.set(norm(l), i)
    }
    const cpsDe = new Map<string, string[]>()
    for (const i of table.values()) { const a = cpsDe.get(i.commune) ?? []; a.push(i.cp); cpsDe.set(i.commune, a) }
    const infoDe = (cp: string | null | undefined, nom: string | null | undefined): InfoCp | null => {
      const c = (cp ?? '').trim()
      if (/^\d{4}$/.test(c) && table.get(c)) return table.get(c)!
      const n = norm((nom ?? '').split(/\s+[—–-]\s+|,/)[0] ?? '')
      return n ? parNom.get(n) ?? null : null
    }
    const provs = new Map<string, Map<string, Map<string, Loc>>>()
    const loc = (prov: string, com: string): Loc => {
      const arr = com === SANS ? SANS : (arrs.get(com) || 'Arrondissement inconnu')
      if (!provs.has(prov)) provs.set(prov, new Map())
      const pa = provs.get(prov)!
      if (!pa.has(arr)) pa.set(arr, new Map())
      const pl = pa.get(arr)!
      if (!pl.has(com)) pl.set(com, { com, cps: com === SANS ? [] : cpsDe.get(com) ?? [], cands: [], opps: [] })
      return pl.get(com)!
    }
    for (const o of p.opportunities) {
      if (o.archived || o.nature === 'zone') continue
      const i = infoDe(o.postalCode, o.city)
      loc(i?.province || SANS, i?.commune || SANS).opps.push(o)
    }
    p.candidates.forEach((c, idx) => {
      if (c.closed || c.autoArchived) return
      const o = p.oppDe(c)
      // l'emplacement visé ; une zone (province) ou rien : son propre code postal, à défaut la province de la zone
      let i = o && o.nature !== 'zone' ? infoDe(o.postalCode, o.city) : null
      if (!i) i = infoDe(c.postalCode, c.localite)
      if (!i && !o) i = infoDe(null, c.zone)
      const prov = i?.province || (o?.nature === 'zone' ? infoDe(o.postalCode, null)?.province : '') || SANS
      loc(prov, i?.commune || SANS).cands.push({ c, idx, lieu: p.lieuDe(c) })
    })
    const fr = (a: string, b: string) => Number(a === SANS) - Number(b === SANS) || a.localeCompare(b, 'fr')
    return [...provs.entries()].sort((a, b) => fr(a[0], b[0])).map(([nom, pa]) => ({
      nom, arrs: [...pa.entries()].sort((a, b) => fr(a[0], b[0])).map(([an, pl]) => ({ nom: an, locs: [...pl.values()].sort((a, b) => fr(a.com, b.com)) })),
    }))
  // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [table, arrs, p.candidates, p.opportunities])

  // Afficher + recherche : une localité reste si elle a ce qu'on montre (ou un nom qui répond)
  const t = norm(cherche)
  const vue = useMemo(() => (arbre ?? []).map((pr) => ({
    ...pr, arrs: pr.arrs.map((a) => ({
      ...a, locs: a.locs.map((l) => {
        const cands = afficher === 'emplacements' ? [] : l.cands.filter((x) => !t || norm(x.c.name).includes(t) || norm(l.com).includes(t) || norm(a.nom).includes(t) || norm(pr.nom).includes(t))
        const opps = afficher === 'candidats' ? [] : l.opps.filter((o) => !t || norm(`${o.city} ${o.spot}`).includes(t) || norm(l.com).includes(t) || norm(a.nom).includes(t) || norm(pr.nom).includes(t))
        return { ...l, cands, opps }
      }).filter((l) => l.cands.length || l.opps.length),
    })).filter((a) => a.locs.length),
  })).filter((pr) => pr.arrs.length), [arbre, afficher, t])

  const toutesLocs = vue.flatMap((pr) => pr.arrs.flatMap((a) => a.locs.filter((l) => l.com !== SANS)))
  const estimees = toutesLocs.filter((l) => est[`c:${l.com}`]?.scouting || est[`c:${l.com}`]?.manuel).length
  const dernier = Object.values(est).map((e) => e.scouting?.le ?? '').sort().pop() ?? ''

  /* ---- Le Scouting, une localité (ou un emplacement) à la fois ---- */
  const lancer = (cles: string[]) => {
    const nouv = cles.filter((k) => !file.includes(k) && enCours?.cle !== k)
    if (!nouv.length) return
    arret.current = false
    setFile((f) => [...f, ...nouv])
  }
  useEffect(() => {
    if (enCours || !file.length) return
    const cle = file[0]
    setFile((f) => f.slice(1))
    if (arret.current) return
    setEnCours({ cle, msg: 'Chargement du Scouting…' })
    void (async () => {
      try {
        const m = await import('./moteurScouting')
        let cps: string[] = []
        let centre: [number, number] | null = null
        if (cle.startsWith('c:')) {
          const com = cle.slice(2)
          cps = toutesLocs.find((l) => l.com === com)?.cps ?? arbre?.flatMap((x) => x.arrs.flatMap((a) => a.locs)).find((l) => l.com === com)?.cps ?? []
        } else {
          const id = Number(cle.slice(2))
          const o = p.opportunities.find((x) => x.id === id)
          if (!zonesRef.current) { const z = await listZones(); zonesRef.current = new Map((z ?? []).map((x) => [x.oppId, x.cps.map((c) => c.cp)])) }
          cps = zonesRef.current.get(id) ?? []
          if (o?.lat != null && o?.lng != null) centre = [Number(o.lat), Number(o.lng)]
          if (!cps.length && !centre && o?.postalCode) cps = [o.postalCode.trim()]
        }
        if (!cps.length && !centre) throw new Error('ni code postal ni position')
        const r = await m.etudierZone(cps, centre, (msg) => setEnCours({ cle, msg }))
        // le Scouting affine quelques secondes (distances par la route) : relu jusqu'à ce qu'il ne bouge plus
        let e = r.est, stable = 0
        for (let n = 0; n < 12 && stable < 3 && !arret.current; n++) {
          await new Promise((ok) => setTimeout(ok, 1000))
          const e2 = m.lireEstimation(r.sc, cps.length)
          if (e2 && (Math.round(e2.caTtc) !== Math.round(e.caTtc) || e2.score !== e.score)) { e = e2; stable = 0 } else stable++
        }
        const w = await ecrireEstimationScouting(cle, { score: Math.round(e.score), caTtc: Math.round(e.caTtc), menages: Math.round(e.hh), concurrents: e.n, codes: cps.length })
        if (w.d?.estimation) setEst((x) => ({ ...x, [cle]: w.d!.estimation }))
        else p.onFlash(`Scouting de « ${cle.slice(2)} » : ${w.erreur}`)
      } catch (err) {
        p.onFlash(`Scouting impossible pour « ${cle.startsWith('c:') ? cle.slice(2) : 'l’emplacement'} » : ${(err as Error).message}`)
      } finally { setEnCours(null) }
    })()
  // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [file, enCours])
  const attend = (k: string) => enCours?.cle === k || file.includes(k)
  const travail = !!enCours || file.length > 0

  const basc = (k: string) => setOuv((s) => { const n = new Set(s); if (n.has(k)) n.delete(k); else n.add(k); return n })
  const deplier = (niveau: 0 | 1 | 2) => {
    const n = new Set<string>()
    for (const pr of vue) {
      if (niveau >= 1) n.add(`p:${pr.nom}`)
      for (const a of pr.arrs) {
        if (niveau >= 2) n.add(`a:${pr.nom}|${a.nom}`)
      }
    }
    setOuv(n)
  }
  // une recherche déplie ce qu'elle trouve
  const ouvert = (k: string) => !!t || ouv.has(k)

  const cCand = 72, cEmp = 96, cSc = 58, cCa = 104, cBtn = 158
  const tr: React.CSSProperties = { display: 'flex', alignItems: 'center', gap: 10, padding: '0 14px', minHeight: 40, borderBottom: `1px solid ${SEP}`, fontSize: 13 }
  const nb = (n: number, w: number) => <span className={'crm-lp-c crm-lp-nb' + (n ? '' : ' crm-lp-zero')} data-l={w === cCand ? 'cand.' : 'empl.'} style={{ width: w, flex: '0 0 auto', textAlign: 'right', color: n ? '#1C1A17' : FAINT }}>{n || '—'}</span>
  const mini: React.CSSProperties = { border: `1px solid ${FILET}`, background: '#fff', borderRadius: 8, padding: '4px 9px', fontSize: '11.5px', color: '#5C5852', whiteSpace: 'nowrap', cursor: 'pointer', fontFamily: 'inherit' }
  const chev = (on: boolean) => <span style={{ width: 14, color: MUT, fontSize: 11, flex: '0 0 auto' }}>{on ? '▾' : '▸'}</span>

  /** Les colonnes score · CA · Scouting d'une localité ou d'un emplacement. */
  const cols = (cle: string, nom: string) => {
    const e = est[cle]
    const v = valeur(e)
    const t2 = e?.manuel ? `Corrigé par ${e.manuel.par || '—'} le ${dateCourte(e.manuel.le)}${e.manuel.motif ? ` : ${e.manuel.motif}` : ''}${e.scouting ? ` · Scouting : ${e.scouting.score ?? '—'} · ${kEuro(e.scouting.caHt)}` : ''}`
      : e?.scouting ? `Scouting du ${dateCourte(e.scouting.le)}${e.scouting.par ? ` (${e.scouting.par})` : ''} · ${e.scouting.menages ?? '?'} ménages · ${e.scouting.concurrents ?? '?'} concurrents · ${kEuro(e.scouting.caTtc)} TTC` : ''
    return (
      <>
        <button type="button" onClick={() => setCorr({ cle, nom })} title={t2 || 'Saisir un score ou un CA à la main'} className="crm-lp-c crm-lp-sc"
          style={{ width: cSc + cCa + 10, flex: '0 0 auto', display: 'inline-flex', alignItems: 'center', gap: 10, border: 'none', background: 'none', padding: 0, cursor: 'pointer', fontFamily: 'inherit', fontSize: 13, color: '#1C1A17' }}>
          <span style={{ width: cSc, textAlign: 'right' }}><Score v={v.score} /></span>
          <span style={{ width: cCa, textAlign: 'right', color: v.ca == null ? FAINT : '#1C1A17' }}>{kEuro(v.ca)}</span>
        </button>
        <span className="crm-lp-btn" style={{ width: cBtn, flex: '0 0 auto', textAlign: 'right' }}>
          {attend(cle) ? <span style={{ fontSize: '11.5px', color: MUT }} title={enCours?.cle === cle ? enCours.msg : 'En attente'}>⏳ {enCours?.cle === cle ? 'Scouting…' : 'en attente'}</span>
            : v.corrige ? <button type="button" onClick={() => setCorr({ cle, nom })} style={{ ...mini, color: ACCENT, border: 'none', padding: '4px 0' }} title={t2}>✎ corrigé</button>
            : e?.scouting ? <button type="button" onClick={() => lancer([cle])} style={mini} title={`${t2} — relancer le Scouting`}>↻</button>
            : <button type="button" onClick={() => lancer([cle])} style={mini}>⚡ Estimer</button>}
        </span>
      </>
    )
  }

  return (
    <div style={{ padding: '20px 24px 40px', maxWidth: 1180, margin: '0 auto' }} className="crm-lp">
      <div style={{ display: 'flex', alignItems: 'baseline', gap: 12, flexWrap: 'wrap', marginBottom: 8 }}>
        <h1 style={{ margin: 0, fontSize: 22, fontWeight: 400 }}>Localisations</h1>
        <span style={{ fontSize: '12.5px', color: MUT }}>par province</span>
        <button type="button" onClick={p.onListe} title="La liste des lieux et le détail de chacun" style={{ marginLeft: 'auto', border: 'none', background: 'none', padding: 0, color: ACCENT, fontSize: '12.5px', cursor: 'pointer', fontFamily: 'inherit' }}>◧ Liste des lieux</button>
      </div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap', marginBottom: 12 }}>
        <span style={{ fontSize: '12.5px', color: MUT }}>
          {estLu === 'lecture' ? 'Lecture des estimations…' : estLu !== 'ok' ? `⚠ Estimations illisibles (${estLu})`
            : `${dernier ? `Scouting relu le ${dateCourte(dernier)} · ` : ''}${estimees} localité${estimees > 1 ? 's' : ''} estimée${estimees > 1 ? 's' : ''} sur ${toutesLocs.length}`}
        </span>
        <span style={{ marginLeft: 'auto', display: 'inline-flex', gap: 8, alignItems: 'center' }}>
          {travail && <span style={{ fontSize: '12px', color: MUT }} title={enCours?.msg}>⏳ {enCours?.cle.startsWith('c:') ? enCours.cle.slice(2) : 'Emplacement'} · {file.length} en attente</span>}
          {travail && <button type="button" onClick={() => { arret.current = true; setFile([]) }} style={mini}>■ Arrêter</button>}
          <button type="button" disabled={travail || !toutesLocs.some((l) => !est[`c:${l.com}`])} onClick={() => lancer(toutesLocs.filter((l) => !est[`c:${l.com}`]).map((l) => `c:${l.com}`))}
            title="Le score et le CA du Scouting pour chaque localité qui n’en a pas encore"
            style={{ border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '7px 14px', fontSize: '12.5px', cursor: 'pointer', fontFamily: 'inherit', opacity: travail || !toutesLocs.some((l) => !est[`c:${l.com}`]) ? 0.45 : 1 }}>
            ⚡ Estimer tout le réseau
          </button>
        </span>
      </div>
      <div style={{ display: 'flex', gap: 14, flexWrap: 'wrap', alignItems: 'center', marginBottom: 12 }}>
        <span style={{ display: 'inline-flex', gap: 6, alignItems: 'center', flexWrap: 'wrap' }}>
          <span style={{ fontSize: 10, letterSpacing: '.12em', color: FAINT }}>AFFICHER</span>
          {([['tous', 'Candidats et emplacements'], ['candidats', 'Candidats'], ['emplacements', 'Emplacements']] as const).map(([k, l]) => (
            <button key={k} type="button" onClick={() => setAfficher(k)} aria-pressed={afficher === k}
              style={{ border: `1px solid ${afficher === k ? ACCENT : FILET}`, background: afficher === k ? ACCENT : '#fff', color: afficher === k ? '#fff' : '#5C5852', borderRadius: 8, padding: '5px 11px', fontSize: 12, cursor: 'pointer', fontFamily: 'inherit' }}>{l}</button>
          ))}
        </span>
        <span style={{ display: 'inline-flex', gap: 6, alignItems: 'center', flexWrap: 'wrap' }}>
          <span style={{ fontSize: 10, letterSpacing: '.12em', color: FAINT }}>DÉPLIER</span>
          {(['Provinces', 'Arrondissements', 'Localités'] as const).map((l, n) => (
            <button key={l} type="button" onClick={() => deplier(n as 0 | 1 | 2)} style={{ border: `1px solid ${FILET}`, background: '#fff', color: '#5C5852', borderRadius: 8, padding: '5px 11px', fontSize: 12, cursor: 'pointer', fontFamily: 'inherit' }}
              title={n === 0 ? 'Seulement les provinces' : n === 1 ? 'Provinces et leurs arrondissements' : 'Jusqu’aux localités'}>{l}</button>
          ))}
        </span>
        <input value={cherche} onChange={(e) => setCherche(e.target.value)} placeholder="🔍 Rechercher…" title="Une province, un arrondissement, une localité, un candidat" aria-label="Rechercher"
          style={{ marginLeft: 'auto', width: 220, border: `1px solid ${FILET}`, borderRadius: 8, padding: '6px 9px', fontSize: '12.5px', fontFamily: 'inherit', background: '#fff' }} />
      </div>

      <div style={{ background: '#fff', border: `1px solid ${FILET}`, borderRadius: 12, overflow: 'hidden' }}>
        <div className="crm-lp-th" style={{ ...tr, minHeight: 34, background: '#FBF9F5', color: MUT, fontSize: 11, letterSpacing: '.04em' }}>
          <span style={{ flex: 1 }}>PROVINCE › ARRONDISSEMENT › LOCALITÉ</span>
          <span style={{ width: cCand, textAlign: 'right' }}>CANDIDATS</span>
          <span style={{ width: cEmp, textAlign: 'right' }}>EMPLACEMENTS</span>
          <span style={{ width: cSc, textAlign: 'right' }}>SCORE</span>
          <span style={{ width: cCa, textAlign: 'right' }}>CA / AN (HT)</span>
          <span style={{ width: cBtn, textAlign: 'right' }}>SCOUTING</span>
        </div>
        {!arbre && <div style={{ padding: 18, fontSize: '12.5px', color: MUT }}>Lecture des codes postaux…</div>}
        {arbre && vue.length === 0 && <div style={{ padding: 18, fontSize: '12.5px', color: MUT }}>Rien à afficher.</div>}
        {vue.map((pr) => {
          const kp = `p:${pr.nom}`, op = ouvert(kp)
          const locsP = pr.arrs.flatMap((a) => a.locs)
          const aEstimer = locsP.filter((l) => l.com !== SANS && !est[`c:${l.com}`])
          return (
            <div key={pr.nom}>
              <div className="crm-lp-tr" style={{ ...tr, background: '#FBF9F5' }}>
                <button type="button" onClick={() => basc(kp)} aria-expanded={op} className="crm-lp-nm" style={{ flex: 1, minWidth: 0, display: 'flex', alignItems: 'center', gap: 8, border: 'none', background: 'none', padding: 0, cursor: 'pointer', fontFamily: 'inherit', fontSize: '13.5px', color: '#1C1A17', textAlign: 'left' }}>
                  {chev(op)}<span style={{ whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', fontStyle: pr.nom === SANS ? 'italic' : undefined }}>{pr.nom}</span>
                </button>
                {nb(locsP.reduce((n, l) => n + l.cands.length, 0), cCand)}
                {nb(locsP.reduce((n, l) => n + l.opps.length, 0), cEmp)}
                <span className="crm-lp-c crm-lp-ag" style={{ width: cSc, flex: '0 0 auto', textAlign: 'right' }}><Score v={null} /></span>
                <span className="crm-lp-c crm-lp-ag" style={{ width: cCa, flex: '0 0 auto', textAlign: 'right', color: FAINT }}>—</span>
                <span className="crm-lp-btn" style={{ width: cBtn, flex: '0 0 auto', textAlign: 'right' }}>
                  {aEstimer.length > 0 ? <button type="button" onClick={() => lancer(aEstimer.map((l) => `c:${l.com}`))} style={mini}>⚡ Estimer {aEstimer.length > 1 ? `les ${aEstimer.length}` : '1'}</button>
                    : pr.nom !== SANS && <span style={{ fontSize: '11.5px', color: FAINT }}>✓ estimée{locsP.length > 1 ? 's' : ''}</span>}
                </span>
              </div>
              {op && pr.arrs.map((a) => {
                const ka = `a:${pr.nom}|${a.nom}`, oa = ouvert(ka)
                return (
                  <div key={a.nom}>
                    {a.nom !== SANS && (
                      <div className="crm-lp-tr" style={tr}>
                        <button type="button" onClick={() => basc(ka)} aria-expanded={oa} className="crm-lp-nm" style={{ flex: 1, minWidth: 0, display: 'flex', alignItems: 'center', gap: 8, paddingLeft: 18, border: 'none', background: 'none', cursor: 'pointer', fontFamily: 'inherit', fontSize: 13, color: '#1C1A17', textAlign: 'left' }}>
                          {chev(oa)}<span style={{ whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{a.nom === 'Arrondissement inconnu' ? a.nom : `Arrondissement ${/^[AEIOUÉH]/i.test(a.nom) ? 'd’' : 'de '}${a.nom}`}</span>
                        </button>
                        {nb(a.locs.reduce((n, l) => n + l.cands.length, 0), cCand)}
                        {nb(a.locs.reduce((n, l) => n + l.opps.length, 0), cEmp)}
                        <span className="crm-lp-c crm-lp-ag" style={{ width: cSc, flex: '0 0 auto', textAlign: 'right' }}><Score v={null} /></span>
                        <span className="crm-lp-c crm-lp-ag" style={{ width: cCa, flex: '0 0 auto', textAlign: 'right', color: FAINT }}>—</span>
                        <span className="crm-lp-btn crm-lp-ag" style={{ width: cBtn, flex: '0 0 auto' }} />
                      </div>
                    )}
                    {(oa || a.nom === SANS) && a.locs.map((l) => {
                      const kl = `l:${pr.nom}|${l.com}`, ol = ouv.has(kl)
                      const e = est[`c:${l.com}`]
                      return (
                        <div key={l.com}>
                          <div className="crm-lp-tr" style={tr}>
                            <button type="button" onClick={() => basc(kl)} aria-expanded={ol} className="crm-lp-nm" style={{ flex: 1, minWidth: 0, display: 'flex', alignItems: 'center', gap: 8, paddingLeft: a.nom === SANS ? 18 : 40, border: 'none', background: 'none', cursor: 'pointer', fontFamily: 'inherit', fontSize: 13, color: '#1C1A17', textAlign: 'left' }}>
                              {chev(ol)}<span style={{ whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', fontStyle: l.com === SANS ? 'italic' : undefined }}>{l.com === SANS ? 'Sans localité précise' : l.com}</span>
                              {e?.manuel && e.scouting && <span style={{ fontSize: 11, color: ACCENT, whiteSpace: 'nowrap' }} className="crm-lp-note">· corrigé à la main (Scouting : {kEuro(e.scouting.caHt)})</span>}
                            </button>
                            {nb(l.cands.length, cCand)}
                            {nb(l.opps.length, cEmp)}
                            {l.com === SANS ? <><span className="crm-lp-c crm-lp-ag" style={{ width: cSc + cCa + 10, flex: '0 0 auto' }} /><span className="crm-lp-btn crm-lp-ag" style={{ width: cBtn, flex: '0 0 auto' }} /></> : cols(`c:${l.com}`, l.com)}
                          </div>
                          {ol && <DetailLocalite l={l} p={p} cols={cols} />}
                        </div>
                      )
                    })}
                  </div>
                )
              })}
            </div>
          )
        })}
      </div>
      {corr && <Correction cle={corr.cle} nom={corr.nom} e={est[corr.cle]} onFermer={() => setCorr(null)} onFlash={p.onFlash}
        onEcrit={(e) => setEst((x) => ({ ...x, [corr.cle]: e }))} onRelancer={() => { lancer([corr.cle]); setCorr(null) }} />}
    </div>
  )
}

function DetailLocalite({ l, p, cols }: { l: Loc; p: Parameters<typeof VueProvinces>[0]; cols: (cle: string, nom: string) => React.ReactNode }) {
  const N = p.stages.length
  const kick: React.CSSProperties = { fontSize: 10, letterSpacing: '.12em', color: FAINT, padding: '10px 14px 4px 66px' }
  const ligne: React.CSSProperties = { display: 'flex', alignItems: 'center', gap: 10, padding: '0 14px 0 66px', minHeight: 36, borderBottom: `1px solid ${SEP}`, fontSize: '12.5px', background: '#FDFCFA' }
  const cands = [...l.cands].sort((a, b) => clamp(b.c.stageIdx, N) - clamp(a.c.stageIdx, N) || a.c.name.localeCompare(b.c.name, 'fr'))
  return (
    <div style={{ background: '#FDFCFA', borderBottom: `1px solid ${SEP}` }}>
      {l.opps.length > 0 && <div style={kick}>EMPLACEMENTS · {l.opps.length}</div>}
      {l.opps.map((o) => (
        <div key={o.id} className="crm-lp-tr" style={ligne}>
          <span style={{ width: 96, flex: '0 0 auto' }}><span style={{ display: 'inline-block', width: 96, textAlign: 'center', boxSizing: 'border-box', borderRadius: 6, padding: '3px 0', fontSize: 11, background: '#EDE7DE', color: '#5C5852' }}>{STATUT[o.kind] ?? o.kind}</span></span>
          <button type="button" onClick={() => p.onOuvrirLieu(`o:${o.id}`)} className="crm-lp-nm" title="Ouvrir le lieu dans Localisations"
            style={{ flex: 1, minWidth: 0, border: 'none', background: 'none', padding: 0, cursor: 'pointer', fontFamily: 'inherit', fontSize: '12.5px', color: '#1C1A17', textAlign: 'left', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
            {[o.city, o.spot].filter(Boolean).join(' — ')}
          </button>
          {cols(`o:${o.id}`, [o.city, o.spot].filter(Boolean).join(' — '))}
        </div>
      ))}
      {cands.length > 0 && <div style={kick}>CANDIDATS · {cands.length}</div>}
      {cands.map((x) => (
        <button key={x.idx} type="button" onClick={() => p.onOuvrirCandidat(x.idx)} className="crm-lp-cand" style={{ ...ligne, width: '100%', border: 'none', borderBottom: `1px solid ${SEP}`, cursor: 'pointer', fontFamily: 'inherit', textAlign: 'left', color: '#1C1A17' }}>
          <BadgeEtape i={clamp(x.c.stageIdx, N)} N={N} phases={p.phases} />
          <span style={{ width: 200, flex: '0 1 auto', minWidth: 0, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{x.c.name}</span>
          <span style={{ flex: 1, minWidth: 0, color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{x.lieu}</span>
        </button>
      ))}
    </div>
  )
}

/** Fenêtre de correction (maquette b) : la valeur du Scouting, puis score et CA à la main, et pourquoi. */
function Correction(p: { cle: string; nom: string; e?: LocEstimation; onFermer: () => void; onEcrit: (e: LocEstimation) => void; onRelancer: () => void; onFlash: (t: string) => void }) {
  const [score, setScore] = useState(p.e?.manuel?.score != null ? String(p.e.manuel.score) : p.e?.scouting?.score != null ? String(p.e.scouting.score) : '')
  const [ca, setCa] = useState(p.e?.manuel?.caHt != null ? String(p.e.manuel.caHt) : p.e?.scouting?.caHt != null ? String(p.e.scouting.caHt) : '')
  const [motif, setMotif] = useState(p.e?.manuel?.motif ?? '')
  const [envoi, setEnvoi] = useState(false)
  useEffect(() => {
    const k = (ev: KeyboardEvent) => { if (ev.key === 'Escape') { ev.stopPropagation(); p.onFermer() } }
    window.addEventListener('keydown', k, true)
    return () => window.removeEventListener('keydown', k, true)
  }, [p])
  const n = (t: string) => { const x = t.replace(/[\s.€]/g, '').replace(',', '.'); return x === '' ? null : Number.isFinite(Number(x)) ? Math.round(Number(x)) : NaN }
  const sc = n(score), c = n(ca)
  const invalide = Number.isNaN(sc) || Number.isNaN(c) || (sc != null && (sc < 0 || sc > 100)) || (sc == null && c == null)
  const ecrire = async (m: { score: number | null; caHt: number | null; motif: string } | null) => {
    setEnvoi(true)
    const r = await ecrireCorrectionLocalite(p.cle, m)
    setEnvoi(false)
    if (r.d?.estimation) { p.onEcrit(r.d.estimation); p.onFermer() } else if (r.d?.ok) { p.onFermer() } else p.onFlash(`Correction non enregistrée : ${r.erreur}`)
  }
  const champ: React.CSSProperties = { width: '100%', boxSizing: 'border-box', border: `1px solid ${FILET}`, borderRadius: 8, padding: '7px 9px', fontSize: 13, fontFamily: 'inherit', background: '#fff' }
  const lab: React.CSSProperties = { display: 'block', fontSize: '11.5px', color: MUT, margin: '10px 0 4px' }
  return createPortal(
    <div onClick={p.onFermer} style={{ position: 'fixed', inset: 0, background: 'rgba(28,26,23,.32)', zIndex: 250, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16 }}>
      <div onClick={(e) => e.stopPropagation()} role="dialog" aria-label={`${p.nom} · score et CA`}
        style={{ background: '#fff', border: `1px solid ${FILET}`, borderRadius: 12, width: 380, maxWidth: '100%', padding: '16px 18px', fontFamily: "'Gotham UI', system-ui", color: '#1C1A17' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
          <span style={{ fontSize: 15, flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{p.nom} · score et CA</span>
          <button type="button" onClick={p.onFermer} aria-label="Fermer" style={{ border: 'none', background: 'none', fontSize: 16, color: MUT, cursor: 'pointer' }}>✕</button>
        </div>
        <div style={{ marginTop: 10, padding: '8px 10px', background: '#FBF9F5', borderRadius: 8, fontSize: '12.5px', display: 'flex', gap: 8, alignItems: 'center' }}>
          <span style={{ color: MUT }}>Scouting{p.e?.scouting ? ` (${dateCourte(p.e.scouting.le)})` : ''}</span>
          <span style={{ marginLeft: 'auto' }}>{p.e?.scouting ? `${p.e.scouting.score ?? '—'} · ${kEuro(p.e.scouting.caHt)} HT` : 'pas encore estimé'}</span>
          <button type="button" onClick={p.onRelancer} title={p.e?.scouting ? 'Relancer le Scouting' : 'Lancer le Scouting'} style={{ border: `1px solid ${FILET}`, background: '#fff', borderRadius: 8, padding: '3px 8px', fontSize: '11.5px', cursor: 'pointer', fontFamily: 'inherit' }}>{p.e?.scouting ? '↻' : '⚡'}</button>
        </div>
        <label style={lab}>Score (0 à 100)</label>
        <input value={score} onChange={(e) => setScore(e.target.value)} inputMode="numeric" style={champ} />
        <label style={lab}>CA / an HT{p.e?.manuel ? ' (corrigé)' : ''}</label>
        <input value={ca} onChange={(e) => setCa(e.target.value)} inputMode="numeric" placeholder="890000" style={champ} />
        <label style={lab}>Pourquoi (facultatif)</label>
        <input value={motif} onChange={(e) => setMotif(e.target.value)} maxLength={255} style={champ} />
        {p.e?.manuel && <div style={{ fontSize: '11.5px', color: MUT, marginTop: 8 }}>Corrigé par {p.e.manuel.par || '—'} le {dateCourte(p.e.manuel.le)} · relancer le Scouting ne l’écrase pas</div>}
        {invalide && (score !== '' || ca !== '') && <div style={{ fontSize: '11.5px', color: '#B3261E', marginTop: 8 }}>Score entre 0 et 100, CA en euros.</div>}
        <div style={{ display: 'flex', gap: 8, marginTop: 14, alignItems: 'center' }}>
          {p.e?.manuel && <button type="button" disabled={envoi} onClick={() => void ecrire(null)} style={{ border: 'none', background: 'none', color: ACCENT, fontSize: '12.5px', cursor: 'pointer', fontFamily: 'inherit', padding: 0 }}>↺ Valeur du Scouting</button>}
          <button type="button" disabled={envoi || invalide} onClick={() => void ecrire({ score: sc as number | null, caHt: c as number | null, motif: motif.trim() })}
            style={{ marginLeft: 'auto', border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '7px 14px', fontSize: '12.5px', cursor: 'pointer', fontFamily: 'inherit', opacity: envoi || invalide ? 0.45 : 1 }}>Enregistrer</button>
        </div>
      </div>
    </div>, document.body)
}

export type { TableCp }
