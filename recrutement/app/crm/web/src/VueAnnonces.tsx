/**
 * Biens proposés → « Annonces trouvées » (client, 11 nov. 2026 : maquette validée, « ok code la maquette avec les
 * sites des agences »). Les commerces à louer lus sur le SITE de chaque agence déjà en fiche (lib/annonces.php) :
 * une carte par annonce (photo, surface, loyer, parking, distance au lieu de l'Assistant expansion le plus proche,
 * trois critères en badges de largeur fixe), « ＋ Créer la fiche » (le bien de l'agence, photos cochées copiées),
 * « Voir l'annonce ↗ », « Ignorer ». Rien n'est créé tout seul.
 * Rangées TOUJOURS par province puis arrondissement (client, 11 nov. 2026, maquette validée) : filtres en puces Province ›
 * Arrondissement › Ville, une carte par province, un en-tête par arrondissement, une LIGNE par annonce avec son carrousel
 * de photos et des colonnes de largeur fixe (surface · loyer · parking · localité — score et CA du Scouting · actions).
 */
import { useEffect, useMemo, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import {
  listerAnnonces, chercherAnnonces, statutAnnonce, ecrireCriteresAnnonces, creerBienAnnonce, urlPhotoAnnonce, listerExpansions, lireEstimationsLocalites,
  type Annonce, type AnnonceCriteres, type AnnonceSite, type Expansion, type BienStatut, type AgenceBien, type LocEstimation,
} from './api'
import { STATUTS_BIEN, etudierBien } from './VueAgences'
import { chargerContours, type Contour } from './contoursCp'
import { centreDuCp } from './carteZone'
import { useGeoBe, SANS_LIEU } from './geoBe'

const MUT = '#7A736A'
const SEC = '#5C5852'
const FAINT = '#B8B2A8'
const FILET = '#E6E0D8'
const ACCENT = '#8D1D2C'
const btn: React.CSSProperties = { border: `1px solid ${FILET}`, background: '#fff', borderRadius: 8, padding: '7px 12px', fontFamily: 'inherit', fontSize: 12.5, color: '#1C1A17', cursor: 'pointer', whiteSpace: 'nowrap', fontWeight: 400 }
const btnP: React.CSSProperties = { ...btn, background: ACCENT, borderColor: ACCENT, color: '#fff' }
const puce = (on = false): React.CSSProperties => ({ border: `1px solid ${on ? ACCENT : FILET}`, background: on ? ACCENT : '#fff', color: on ? '#fff' : SEC, borderRadius: 8, padding: '5px 11px', fontSize: 12, display: 'inline-flex', gap: 7, alignItems: 'center', cursor: 'pointer', fontFamily: 'inherit', fontWeight: 400, whiteSpace: 'nowrap' })
const TONS = { ok: { background: '#E7F1E8', color: '#3F7A52' }, am: { background: '#F6E7CE', color: '#7A5207' }, ko: { background: '#F6E2E0', color: '#B3261E' }, neu: { background: '#EDE7DE', color: SEC } }
type Ton = keyof typeof TONS
const badge = (t: Ton, w = 92): React.CSSProperties => ({ ...TONS[t], width: w, flex: '0 0 auto', textAlign: 'center', borderRadius: 6, padding: '3px 6px', fontSize: 11, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', boxSizing: 'border-box' })
const nb = (n: number) => n.toLocaleString('fr-BE')
const sansAccent = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const km = (a: [number, number], b: [number, number]) => {
  const R = 6371, r = Math.PI / 180
  const dLa = (b[0] - a[0]) * r, dLo = (b[1] - a[1]) * r
  const x = Math.sin(dLa / 2) ** 2 + Math.cos(a[0] * r) * Math.cos(b[0] * r) * Math.sin(dLo / 2) ** 2
  return 2 * R * Math.asin(Math.sqrt(x))
}
const ilYa = (d: string) => {
  const t = Date.parse(d.replace(' ', 'T'))
  if (!t) return ''
  const m = Math.round((Date.now() - t) / 60000)
  if (m < 60) return `il y a ${Math.max(1, m)} min`
  if (m < 48 * 60) return `il y a ${Math.round(m / 60)} h`
  return `il y a ${Math.round(m / 1440)} j`
}
const dateCourte = (d: string) => { const t = Date.parse(d.replace(' ', 'T')); return t ? new Date(t).toLocaleString('fr-BE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : '' }

/** Les trois critères d'une annonce (surface, loyer, parking) : le ton de chaque badge et son texte. */
export function criteresDe(a: { surface: number | null; loyer: number | null; parking: number | null }, c: AnnonceCriteres) {
  const s: [Ton, string] = a.surface == null ? ['neu', 'surface ?'] : a.surface >= c.surfMin && a.surface <= c.surfMax ? ['ok', `${c.surfMin}–${c.surfMax} m²`] : ['am', `${nb(a.surface)} m²`]
  const l: [Ton, string] = a.loyer == null ? ['neu', 'loyer ?'] : a.loyer <= c.loyerMax ? ['ok', `≤ ${nb(c.loyerMax)} €`] : ['ko', `${nb(a.loyer)} €`]
  const p: [Ton, string] = a.parking == null ? ['neu', 'parking ?'] : a.parking >= c.parkingMin ? ['ok', `${a.parking} places`] : ['am', `${a.parking} places`]
  const ok = [s, l, p].filter((x) => x[0] === 'ok').length
  // « dans les critères » : surface et loyer bons, et un parking qui n'est pas trop petit (inconnu accepté)
  const dans = s[0] === 'ok' && l[0] === 'ok' && p[0] !== 'am'
  return { s, l, p, ok, dans }
}

type Filtre = 'trier' | 'criteres' | 'creees' | 'ignorees'
type Lieu = { id: number; nom: string; pos: [number, number]; score: number | null; ca: number | null }

export default function VueAnnonces({ onEtudier, onAgence, onCompte, onBienCree }: {
  onEtudier: (lat: number, lng: number) => void
  onAgence: (id: number) => void
  /** Le nombre d'annonces à trier (onglet). */
  onCompte?: (n: number) => void
  /** Un bien vient d'être créé : le tableau des biens se relit. */
  onBienCree?: () => void
}) {
  const [annonces, setAnnonces] = useState<Annonce[] | null>(null)
  const [crit, setCrit] = useState<AnnonceCriteres>({ surfMin: 150, surfMax: 200, loyerMax: 4000, parkingMin: 10, rayon: 15 })
  const [sites, setSites] = useState<AnnonceSite[]>([])
  const [derniere, setDerniere] = useState('')
  const [erreur, setErreur] = useState('')
  const [filtre, setFiltre] = useState<Filtre>('trier')
  const [autour, setAutour] = useState(true)
  const [lieuF, setLieuF] = useState(0)
  const [tri, setTri] = useState<'recent' | 'proche'>('recent')
  const [cherche, setCherche] = useState('')
  const [contours, setContours] = useState<Contour[]>([])
  const [expansions, setExpansions] = useState<Expansion[]>([])
  const [lecture, setLecture] = useState<{ i: number; n: number; trouvees: number; nouvelles: number; nom: string } | null>(null)
  const arret = useRef(false)
  const [bilan, setBilan] = useState('')
  const [editCrit, setEditCrit] = useState(false)
  const [voirSites, setVoirSites] = useState(false)
  const [creer, setCreer] = useState<Annonce | null>(null)
  const geo = useGeoBe()
  const [est, setEst] = useState<Record<string, LocEstimation>>({})
  const [fProv, setFProv] = useState('')
  const [fArr, setFArr] = useState('')
  const [fVille, setFVille] = useState('')
  const [replies, setReplies] = useState<Set<string>>(new Set())

  const relire = async () => {
    const r = await listerAnnonces()
    if (!r.d) { setErreur(r.erreur); return }
    setErreur(''); setAnnonces(r.d.annonces); setCrit(r.d.criteres); setSites(r.d.sites); setDerniere(r.d.derniere)
  }
  useEffect(() => {
    void relire()
    void chargerContours().then(setContours).catch(() => setContours([]))
    void listerExpansions().then((r) => setExpansions(r.d?.expansions ?? []))
    void lireEstimationsLocalites().then((r) => setEst(r.d?.estimations ?? {}))
  }, [])
  useEffect(() => { onCompte?.((annonces ?? []).filter((a) => a.statut === 'nouvelle').length) }, [annonces, onCompte])

  const lieux: Lieu[] = useMemo(() => expansions.filter((e) => !e.archive && e.lat != null && e.lng != null)
    .map((e) => ({ id: e.id, nom: e.communeLocale || e.commune || e.nom, pos: [e.lat as number, e.lng as number] as [number, number], score: e.score, ca: e.ca })), [expansions])
  const posDe = useMemo(() => { const m = new Map<number, [number, number] | null>(); for (const a of annonces ?? []) m.set(a.id, centreDuCp(a.cp, contours)); return m }, [annonces, contours])
  const procheDe = (a: Annonce): { lieu: Lieu; d: number } | null => {
    const p = posDe.get(a.id)
    if (!p || !lieux.length) return null
    let m: { lieu: Lieu; d: number } | null = null
    for (const l of lieux) { const d = km(p, l.pos); if (!m || d < m.d) m = { lieu: l, d } }
    return m
  }

  const t = sansAccent(cherche.trim())
  const base = (annonces ?? []).filter((a) => {
    if (t && !sansAccent([a.titre, a.adresse, a.cp, a.ville, a.agence].join(' ')).includes(t)) return false
    const p = posDe.get(a.id)
    if (lieuF) { const l = lieux.find((x) => x.id === lieuF); if (!l || !p || km(p, l.pos) > crit.rayon) return false }
    else if (autour && lieux.length && p) { const pr = procheDe(a); if (pr && pr.d > crit.rayon) return false }
    return true
  })
  const compte = {
    trier: base.filter((a) => a.statut === 'nouvelle').length,
    criteres: base.filter((a) => a.statut === 'nouvelle' && criteresDe(a, crit).dans).length,
    creees: base.filter((a) => a.statut === 'creee').length,
    ignorees: base.filter((a) => a.statut === 'ignoree').length,
  }
  const vues = base.filter((a) => filtre === 'trier' ? a.statut === 'nouvelle' : filtre === 'criteres' ? a.statut === 'nouvelle' && criteresDe(a, crit).dans
    : filtre === 'creees' ? a.statut === 'creee' : a.statut === 'ignoree')
  if (tri === 'proche') vues.sort((x, y) => (procheDe(x)?.d ?? 1e9) - (procheDe(y)?.d ?? 1e9))

  // Province › arrondissement › ville de chaque annonce (code postal, sinon nom de la ville) : la règle de geoBe.ts
  const ouA = (a: Annonce) => {
    const i = geo?.infoDe(a.cp, a.ville)
    return i ? { prov: i.province || SANS_LIEU, arr: geo!.arrDe(i.commune), ville: i.commune } : { prov: SANS_LIEU, arr: SANS_LIEU, ville: SANS_LIEU }
  }
  const compter = (l: Annonce[], k: 'prov' | 'arr' | 'ville') => { const m = new Map<string, number>(); for (const a of l) { const v = ouA(a)[k]; m.set(v, (m.get(v) ?? 0) + 1) } return m }
  const frTri = (a: string, b: string) => Number(a === SANS_LIEU) - Number(b === SANS_LIEU) || a.localeCompare(b, 'fr')
  const nProv = compter(vues, 'prov')
  const dansProv = vues.filter((a) => !fProv || ouA(a).prov === fProv)
  const nArr = compter(dansProv, 'arr')
  const dansArr = dansProv.filter((a) => !fArr || ouA(a).arr === fArr)
  const nVille = compter(dansArr, 'ville')
  const listees = dansArr.filter((a) => !fVille || ouA(a).ville === fVille)
  const provsPuces = [...new Set([...(geo?.provinces ?? []), ...nProv.keys()])].sort(frTri)
  const groupes = (() => {
    const m = new Map<string, Map<string, Annonce[]>>()
    for (const a of listees) {
      const o = ouA(a)
      if (!m.has(o.prov)) m.set(o.prov, new Map())
      const pa = m.get(o.prov)!
      if (!pa.has(o.arr)) pa.set(o.arr, [])
      pa.get(o.arr)!.push(a)
    }
    return [...m.entries()].sort((a, b) => frTri(a[0], b[0])).map(([prov, pa]) => ({ prov, arrs: [...pa.entries()].sort((a, b) => frTri(a[0], b[0])) }))
  })()
  const estDe = (ville: string) => { const e = est['c:' + ville]; return { score: e?.manuel?.score ?? e?.scouting?.score ?? null, ca: e?.manuel?.caHt ?? e?.scouting?.caHt ?? null } }
  const deArr = (n: string) => n === SANS_LIEU || n === 'Arrondissement inconnu' ? n : `Arrondissement ${/^[AEIOUYÉÈ]/i.test(n) ? 'd’' : 'de '}${n}`
  const choisirProv = (v: string) => { setFProv(v); setFArr(''); setFVille('') }
  const choisirArr = (v: string) => { setFArr(v); setFVille('') }

  const chercher = async () => {
    const liste = sites.filter((s) => s.id)
    if (!liste.length) return
    arret.current = false
    setBilan('')
    let tr = 0, nv = 0, ko = 0
    for (let i = 0; i < liste.length; i++) {
      if (arret.current) break
      setLecture({ i, n: liste.length, trouvees: tr, nouvelles: nv, nom: liste[i].nom })
      const r = await chercherAnnonces(liste[i].id)
      if (r.d) { tr += r.d.site.trouvees; nv += r.d.site.nouvelles; if (['illisible'].includes(r.d.site.etat)) ko++ } else ko++
      if (i % 4 === 3) void relire()
    }
    setLecture(null)
    setBilan(`${arret.current ? 'Recherche arrêtée' : 'Recherche terminée'} — ${tr} annonce${tr > 1 ? 's' : ''} de commerce à louer${nv ? ` · ${nv} nouvelle${nv > 1 ? 's' : ''}` : ''}${ko ? ` · ${ko} site${ko > 1 ? 's' : ''} illisible${ko > 1 ? 's' : ''}` : ''}`)
    void relire()
  }
  const relireSite = async (id: number) => {
    setLecture({ i: 0, n: 1, trouvees: 0, nouvelles: 0, nom: sites.find((s) => s.id === id)?.nom ?? '' })
    const r = await chercherAnnonces(id)
    setLecture(null)
    setBilan(r.d ? `${r.d.site.agence ?? ''} : ${r.d.site.trouvees} annonce${r.d.site.trouvees > 1 ? 's' : ''}${r.d.site.nouvelles ? ` (${r.d.site.nouvelles} nouvelle${r.d.site.nouvelles > 1 ? 's' : ''})` : ''}` : `Lecture impossible (${r.erreur}).`)
    void relire()
  }
  const changerStatut = async (a: Annonce, s: 'nouvelle' | 'ignoree') => {
    setAnnonces((l) => l && l.map((x) => (x.id === a.id ? { ...x, statut: s } : x)))
    const r = await statutAnnonce(a.id, s)
    if (!r.d) { setAnnonces((l) => l && l.map((x) => (x.id === a.id ? { ...x, statut: a.statut } : x))); setBilan(`Le statut n’a pas pu être enregistré (${r.erreur}).`) }
  }

  const nSites = sites.length
  const luS = sites.filter((s) => s.luLe).length

  return (
    <div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', marginBottom: 12 }}>
        <span style={{ fontSize: 12, color: MUT }} title="Les sites sont aussi relus en tâche de fond : un site par heure, chacun une fois par jour">
          {lecture ? `Lecture de « ${lecture.nom} »… ${lecture.i + 1} / ${lecture.n} · ${lecture.trouvees} annonce${lecture.trouvees > 1 ? 's' : ''}`
            : derniere ? `Dernière recherche le ${dateCourte(derniere)}` : 'Aucune recherche encore'}
        </span>
        <span style={{ flex: 1 }} />
        {lecture ? <button type="button" style={btn} onClick={() => { arret.current = true }}>■ Arrêter</button>
          : <button type="button" style={btnP} onClick={() => void chercher()} disabled={!nSites} title={nSites ? `Lire les sites des ${nSites} agences` : 'Aucune agence n’a de site'}>↻ Chercher maintenant</button>}
      </div>

      <div style={{ background: '#fff', border: `1px solid ${FILET}`, borderRadius: 12, padding: '12px 14px', display: 'flex', flexWrap: 'wrap', gap: 10, alignItems: 'center', marginBottom: 12 }}>
        <span style={{ fontSize: 11, letterSpacing: '.08em', color: MUT }}>RECHERCHE</span>
        <span style={puce()}>Commerce à louer</span>
        <button type="button" style={puce(editCrit)} onClick={() => setEditCrit((v) => !v)} title="Modifier les critères">{crit.surfMin} – {crit.surfMax} m²</button>
        <button type="button" style={puce(editCrit)} onClick={() => setEditCrit((v) => !v)} title="Modifier les critères">≤ {nb(crit.loyerMax)} € / mois</button>
        <button type="button" style={puce(editCrit)} onClick={() => setEditCrit((v) => !v)} title="Modifier les critères">{crit.parkingMin} places de parking</button>
        {lieux.length > 0 && (
          <button type="button" style={{ ...puce(autour), whiteSpace: 'normal', textAlign: 'left' }} aria-pressed={autour} onClick={() => setAutour((v) => !v)}
            title={autour ? 'Seulement les annonces proches d’un lieu de l’Assistant expansion (une annonce sans code postal reste)' : 'Toutes les annonces'}>
            📍 Autour des lieux de l’Assistant expansion · {crit.rayon} km · {lieux.length} lieu{lieux.length > 1 ? 'x' : ''}
          </button>
        )}
        <span style={{ flex: 1 }} />
        <span style={{ fontSize: 12, color: MUT }}>Sources :</span>
        <button type="button" style={puce(voirSites)} onClick={() => setVoirSites((v) => !v)}
          title="Immoweb, Zimmo et Immovlan interdisent la récupération automatique : seuls les sites des agences sont lus">
          Sites des {nSites} agences connues{luS ? ` · ${luS} lus` : ''}
        </button>
      </div>

      {editCrit && <EditeurCriteres crit={crit} onFermer={() => setEditCrit(false)} onEnregistre={(c) => { setCrit(c); setEditCrit(false) }} />}
      {voirSites && <ListeSites sites={sites} occupe={!!lecture} onRelire={(id) => void relireSite(id)} onAgence={onAgence} />}

      {bilan && <div style={{ fontSize: 12.5, color: SEC, marginBottom: 10 }}>{bilan}</div>}
      {erreur && <div style={{ fontSize: 13, color: '#B3261E', marginBottom: 10 }}>⚠ Les annonces n’ont pas pu être lues ({erreur}).</div>}

      <div style={{ display: 'flex', gap: 8, marginBottom: 14, flexWrap: 'wrap', alignItems: 'center' }}>
        {([['trier', 'À trier'], ['criteres', 'Dans les critères'], ['creees', 'Fiches créées'], ['ignorees', 'Ignorées']] as [Filtre, string][]).map(([k, l]) => (
          <button key={k} type="button" style={puce(filtre === k)} aria-pressed={filtre === k} onClick={() => setFiltre(k)}>{l} <span style={{ opacity: .75 }}>{compte[k]}</span></button>
        ))}
        <span style={{ flex: 1 }} />
        <input value={cherche} onChange={(e) => setCherche(e.target.value)} placeholder="🔍 Rechercher…" title="Titre, adresse, ville, agence" aria-label="Chercher une annonce"
          style={{ ...btn, width: 170, cursor: 'text', padding: '6px 9px' }} />
        {lieux.length > 0 && (
          <select value={lieuF} onChange={(e) => setLieuF(Number(e.target.value))} aria-label="Lieu" style={{ ...btn, padding: '6px 8px', maxWidth: 220 }}>
            <option value={0}>Tous les lieux</option>
            {lieux.map((l) => <option key={l.id} value={l.id}>{l.nom}</option>)}
          </select>
        )}
        <select value={tri} onChange={(e) => setTri(e.target.value as 'recent' | 'proche')} aria-label="Tri" style={{ ...btn, padding: '6px 8px' }}>
          <option value="recent">Les plus récentes</option>
          {lieux.length > 0 && <option value="proche">Les plus proches d’un lieu</option>}
        </select>
      </div>

      {annonces === null && !erreur && <div style={{ fontSize: 13, color: MUT }}>Lecture des annonces…</div>}
      {annonces && !nSites && <div style={{ fontSize: 13, color: MUT }}>Aucune agence n’a de site renseigné (fiche de l’agence → Site).</div>}
      {annonces && nSites > 0 && vues.length === 0 && (
        <div style={{ fontSize: 13, color: MUT }}>{annonces.length === 0 ? '« ↻ Chercher maintenant » lit les sites des agences.' : 'Aucune annonce ici.'}</div>
      )}

      {geo && vues.length > 0 && (
        <div style={{ background: '#fff', border: `1px solid ${FILET}`, borderRadius: 12, padding: '12px 14px 4px', marginBottom: 14 }}>
          {(fProv || fArr || fVille) && (
            <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 10, fontSize: 12, color: SEC }}>
              Filtre : {[fProv, fArr, fVille].filter(Boolean).join(' › ')}
              <span style={{ flex: 1 }} />
              <button type="button" onClick={() => choisirProv('')} style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, fontFamily: 'inherit', fontSize: 12, cursor: 'pointer' }}>✕ Tout effacer</button>
            </div>
          )}
          <LignePuces titre="Province" tous="Toutes" n={vues.length} actif={fProv} onChoix={choisirProv}
            items={provsPuces.map((p) => [p, nProv.get(p) ?? 0] as [string, number])} />
          <LignePuces titre="Arrondissement" tous="Tous" n={dansProv.length} actif={fArr} onChoix={choisirArr}
            items={[...nArr.entries()].sort((a, b) => frTri(a[0], b[0]))} />
          <LignePuces titre="Ville" tous="Toutes" n={dansArr.length} actif={fVille} onChoix={setFVille}
            items={[...nVille.entries()].sort((a, b) => frTri(a[0], b[0]))} />
        </div>
      )}
      {groupes.length > 1 && (
        <div style={{ display: 'flex', justifyContent: 'flex-end', marginTop: -6, marginBottom: 8 }}>
          <button type="button" style={{ ...btn, padding: '5px 10px', fontSize: 12 }}
            onClick={() => setReplies(replies.size ? new Set() : new Set(groupes.map((g) => g.prov)))}>{replies.size ? 'Tout déplier' : 'Tout replier'}</button>
        </div>
      )}

      {groupes.map((g) => {
        const toutes = g.arrs.flatMap(([, l]) => l)
        const crit_ = toutes.filter((a) => criteresDe(a, crit).dans).length
        const nv = toutes.filter((a) => estNouvelle(a)).length
        const ferme = replies.has(g.prov)
        return (
          <section key={g.prov} style={{ background: '#fff', border: `1px solid ${FILET}`, borderRadius: 12, marginBottom: 12, overflow: 'hidden' }}>
            <button type="button" className="crm-ann-prov" aria-expanded={!ferme}
              onClick={() => setReplies((s) => { const n = new Set(s); if (n.has(g.prov)) n.delete(g.prov); else n.add(g.prov); return n })}
              style={{ display: 'flex', alignItems: 'center', gap: 12, width: '100%', padding: '12px 16px', background: '#FBF9F5', border: 'none', borderBottom: ferme ? 'none' : `1px solid ${FILET}`, fontFamily: 'inherit', cursor: 'pointer', textAlign: 'left', color: '#1C1A17' }}>
              <span style={{ width: 12, color: MUT, flex: '0 0 auto' }}>{ferme ? '▸' : '▾'}</span>
              <span className="crm-ann-pnom" style={{ flex: '0 0 240px', fontSize: 15, color: g.prov === SANS_LIEU ? SEC : '#1C1A17' }}>{g.prov}</span>
              <span style={{ flex: '0 0 110px', fontSize: 12, color: SEC }}>{toutes.length} annonce{toutes.length > 1 ? 's' : ''}</span>
              <span className="crm-ann-pcrit" style={{ flex: '0 0 140px', fontSize: 12, color: crit_ ? '#3F7A52' : MUT }}>{g.prov === SANS_LIEU ? 'code postal illisible' : `${crit_} dans les critères`}</span>
              <span style={{ width: 96, flex: '0 0 auto' }}>{nv > 0 && <span style={{ ...badge('am', 96), background: '#F7D9C4', color: '#8A4413', display: 'inline-block' }}>{nv} nouvelle{nv > 1 ? 's' : ''}</span>}</span>
              <span style={{ flex: 1 }} />
              {g.prov !== SANS_LIEU && <span className="crm-ann-parr" style={{ fontSize: 12, color: MUT }}>{g.arrs.length} arrondissement{g.arrs.length > 1 ? 's' : ''}</span>}
            </button>
            {!ferme && g.arrs.map(([arr, liste]) => {
              const coms = [...new Set(liste.map((a) => ouA(a).ville))].map((v) => ({ v, s: estDe(v).score })).filter((x) => x.s != null).sort((a, b) => (b.s ?? 0) - (a.s ?? 0)).slice(0, 4)
              return (
                <div key={arr}>
                  {g.prov !== SANS_LIEU && (
                    <div className="crm-ann-arr" style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '9px 16px 9px 40px', borderBottom: '1px solid rgba(34,34,34,.06)', fontSize: 11.5, letterSpacing: '.06em', textTransform: 'uppercase', color: SEC }}>
                      {deArr(arr)} <span style={{ textTransform: 'none', letterSpacing: 0, color: MUT }}>· {liste.length} annonce{liste.length > 1 ? 's' : ''}</span>
                      <span style={{ flex: 1 }} />
                      {coms.length > 0 && <span className="crm-ann-arrsc" style={{ textTransform: 'none', letterSpacing: 0, color: MUT }} title="Localisations › Par province">Score des localités : {coms.map((x) => `${x.v} ${x.s}`).join(' · ')}</span>}
                    </div>
                  )}
                  {liste.map((a) => <LigneAnnonce key={a.id} a={a} crit={crit} proche={procheDe(a)} loc={g.prov === SANS_LIEU ? null : { ville: ouA(a).ville, ...estDe(ouA(a).ville) }}
                    onCreer={() => setCreer(a)} onStatut={(s) => void changerStatut(a, s)} onAgence={onAgence} />)}
                </div>
              )
            })}
          </section>
        )
      })}

      {creer && (
        <CreerFicheAnnonce annonce={creer} crit={crit} lieux={lieux} pos={posDe.get(creer.id) ?? null} proche={procheDe(creer)}
          onFermer={() => setCreer(null)}
          onCree={async (bien, etudier) => {
            setAnnonces((l) => l && l.map((x) => (x.id === creer.id ? { ...x, statut: 'creee', bienId: bien.id } : x)))
            setCreer(null)
            onBienCree?.()
            if (etudier) {
              const r = await etudierBien(bien)
              if (r) onEtudier(r.lat, r.lng)
              else setBilan('Fiche créée, mais le bien n’a pas pu être situé : ajoutez son code postal (fiche de l’agence).')
            } else setBilan(`Fiche créée : « ${bien.titre} » est dans le tableau des biens.`)
          }} />
      )}
    </div>
  )
}

const estNouvelle = (a: Annonce) => a.statut === 'nouvelle' && Date.now() - Date.parse(a.vuLe.replace(' ', 'T')) < 48 * 3600e3

/** Une ligne de filtres : « Toutes » puis chaque valeur avec son nombre ; une valeur à 0 est grisée. */
function LignePuces({ titre, tous, n, items, actif, onChoix }: { titre: string; tous: string; n: number; items: [string, number][]; actif: string; onChoix: (v: string) => void }) {
  return (
    <div className="crm-ann-fl" style={{ display: 'flex', alignItems: 'center', gap: 6, marginBottom: 8 }}>
      <span className="crm-ann-fll" style={{ flex: '0 0 118px', fontSize: 10.5, letterSpacing: '.08em', textTransform: 'uppercase', color: MUT, alignSelf: 'flex-start', paddingTop: 7 }}>{titre}</span>
      <span style={{ flex: 1, minWidth: 0, display: 'flex', gap: 6, flexWrap: 'wrap' }}>
      <button type="button" style={puce(!actif)} aria-pressed={!actif} onClick={() => onChoix('')}>{tous} <span style={{ opacity: .75 }}>{n}</span></button>
      {items.map(([v, c]) => (
        <button key={v} type="button" className={!c && actif !== v ? 'crm-ann-zero' : undefined} disabled={!c && actif !== v} aria-pressed={actif === v} onClick={() => onChoix(actif === v ? '' : v)}
          style={{ ...puce(actif === v), ...(!c && actif !== v ? { color: FAINT, background: 'transparent', cursor: 'default' } : {}) }}>
          {v} <span style={{ opacity: .75 }}>{c}</span>
        </button>
      ))}
      </span>
    </div>
  )
}

/** Le carrousel des photos d'une annonce : la grande photo, ‹ ›, « n / N », et les vignettes dessous. */
function Carrousel({ a }: { a: Annonce }) {
  const [i, setI] = useState(0)
  const n = a.photos
  const nouvelle = estNouvelle(a)
  const debut = Math.max(0, Math.min(i - 2, n - 5))
  const fleche = (g: boolean): React.CSSProperties => ({ position: 'absolute', top: '50%', transform: 'translateY(-50%)', [g ? 'left' : 'right']: 8, width: 30, height: 30, borderRadius: '50%', border: 'none', background: 'rgba(255,255,255,.92)', color: '#1C1A17', fontSize: 16, lineHeight: '30px', padding: 0, cursor: 'pointer', boxShadow: '0 1px 3px rgba(0,0,0,.18)', fontFamily: 'inherit' })
  return (
    <div className="crm-ann-car" style={{ flex: '0 0 300px', width: 300 }}>
      <div style={{ position: 'relative', height: 168, borderRadius: 8, overflow: 'hidden', background: '#EDE7DE' }}>
        {n > 0
          ? <img key={i} src={urlPhotoAnnonce(a.id, i, 640)} alt={`Photo ${i + 1} sur ${n}`} loading="lazy" style={{ width: '100%', height: '100%', objectFit: 'cover', display: 'block' }}
              onError={(e) => { (e.currentTarget as HTMLImageElement).style.visibility = 'hidden' }} />
          : <div style={{ position: 'absolute', inset: 0, display: 'flex', alignItems: 'center', justifyContent: 'center', color: FAINT, fontSize: 12 }}>Pas de photo</div>}
        {n > 1 && <>
          <button type="button" aria-label="Photo précédente" style={fleche(true)} onClick={() => setI((i - 1 + n) % n)}>‹</button>
          <button type="button" aria-label="Photo suivante" style={fleche(false)} onClick={() => setI((i + 1) % n)}>›</button>
        </>}
        {n > 0 && <span style={{ position: 'absolute', right: 8, bottom: 8, background: 'rgba(28,26,23,.72)', color: '#fff', borderRadius: 6, padding: '3px 7px', fontSize: 11 }}>{i + 1} / {n}</span>}
        {nouvelle && <span style={{ position: 'absolute', left: 8, top: 8, background: '#F7D9C4', color: '#8A4413', borderRadius: 6, padding: '3px 8px', fontSize: 11 }}>Nouvelle</span>}
        {a.statut === 'creee' && <span style={{ position: 'absolute', left: 8, top: 8, ...TONS.ok, borderRadius: 6, padding: '3px 8px', fontSize: 11 }}>✓ Fiche créée</span>}
      </div>
      {n > 1 && (
        <div style={{ display: 'flex', gap: 5, marginTop: 6 }}>
          {Array.from({ length: Math.min(5, n) }, (_, k) => debut + k).map((k) => (
            <button key={k} type="button" aria-label={`Photo ${k + 1}`} onClick={() => setI(k)}
              style={{ flex: 1, height: 38, padding: 0, border: 'none', borderRadius: 5, overflow: 'hidden', cursor: 'pointer', background: '#EDE7DE', opacity: k === i ? 1 : .6, outline: k === i ? `2px solid ${ACCENT}` : 'none', outlineOffset: -2 }}>
              <img src={urlPhotoAnnonce(a.id, k, 160)} alt="" loading="lazy" style={{ width: '100%', height: '100%', objectFit: 'cover', display: 'block' }} />
            </button>
          ))}
        </div>
      )}
    </div>
  )
}

/** Une annonce sur UNE ligne : carrousel, texte, puis des colonnes de largeur fixe (règle des badges alignés). */
function LigneAnnonce({ a, crit, proche, loc, onCreer, onStatut, onAgence }: {
  a: Annonce; crit: AnnonceCriteres; proche: { lieu: Lieu; d: number } | null
  loc: { ville: string; score: number | null; ca: number | null } | null
  onCreer: () => void; onStatut: (s: 'nouvelle' | 'ignoree') => void; onAgence: (id: number) => void
}) {
  const c = criteresDe(a, crit)
  const col = (lab: string, v: string, t: [Ton, string]) => (
    <div className="crm-ann-col" style={{ flex: '0 0 96px', width: 96, display: 'flex', flexDirection: 'column', gap: 4 }}>
      <span style={{ fontSize: 10.5, color: MUT, textTransform: 'uppercase', letterSpacing: '.06em' }}>{lab}</span>
      <span style={{ fontSize: 14 }}>{v}</span>
      <span style={badge(t[0], 96)} title={t[1]}>{t[0] === 'ok' ? '✓ critère' : t[0] === 'ko' ? 'trop cher' : t[0] === 'am' ? 'hors critère' : 'inconnu'}</span>
    </div>
  )
  const sc = loc?.score ?? null
  const extrait = (a.texte || '').replace(/\s+/g, ' ').trim().slice(0, 180)
  return (
    <div className="crm-ann-row" style={{ display: 'flex', alignItems: 'stretch', gap: 16, padding: '14px 16px 14px 40px', borderBottom: '1px solid rgba(34,34,34,.06)' }}>
      <Carrousel a={a} />
      <div className="crm-ann-droite" style={{ flex: 1, minWidth: 0, display: 'flex', flexWrap: 'wrap', alignItems: 'flex-start', gap: '12px 16px' }}>
      <div className="crm-ann-info" style={{ flex: '1 1 260px', minWidth: 0, alignSelf: 'stretch', display: 'flex', flexDirection: 'column', gap: 5, paddingTop: 2 }}>
        <div style={{ fontSize: 15, lineHeight: 1.3 }}>{a.titre}</div>
        <div style={{ fontSize: 12.5, color: SEC }}>{[a.adresse, [a.cp, a.ville].filter(Boolean).join(' ')].filter(Boolean).join(' · ') || 'Adresse à lire dans l’annonce'}</div>
        {proche && <div style={{ fontSize: 12.5, color: ACCENT }}>{proche.d.toLocaleString('fr-BE', { maximumFractionDigits: 1 })} km de {proche.lieu.nom}</div>}
        {extrait && <div style={{ fontSize: 12, color: MUT, lineHeight: 1.45, maxWidth: 520 }}>{extrait}{a.texte.length > 180 ? '…' : ''}</div>}
        <div style={{ fontSize: 11.5, color: MUT, marginTop: 'auto', paddingTop: 4 }}>
          Site de l’agence · <button type="button" onClick={() => onAgence(a.agenceId)} style={{ border: 'none', background: 'none', padding: 0, color: SEC, fontSize: 11.5, fontFamily: 'inherit', cursor: 'pointer', textDecoration: 'underline' }}>{a.agence}</button> · vue {ilYa(a.vuLe)}
        </div>
      </div>
      <div className="crm-ann-cols" style={{ display: 'flex', gap: 14, flex: '0 0 auto' }}>
        {col('Surface', a.surface ? `${nb(a.surface)} m²` : '—', c.s)}
        {col('Loyer / mois', a.loyer ? `${nb(a.loyer)} €` : '—', c.l)}
        {col('Parking', a.parking != null ? `${a.parking} place${a.parking > 1 ? 's' : ''}` : '—', c.p)}
        <div className="crm-ann-col" style={{ flex: '0 0 104px', width: 104, display: 'flex', flexDirection: 'column', gap: 4 }} title={loc ? `${loc.ville} — score et CA de Localisations › Par province` : ''}>
          <span style={{ fontSize: 10.5, color: MUT, textTransform: 'uppercase', letterSpacing: '.06em' }}>Localité</span>
          <span style={{ ...badge(sc == null ? 'neu' : sc >= 65 ? 'ok' : sc >= 50 ? 'am' : 'ko', 58), color: sc == null ? FAINT : undefined }}>{sc ?? '—'}</span>
          <span style={{ fontSize: 12, color: SEC }}>{loc?.ca != null ? `${nb(Math.round(loc.ca / 1000))} k€ HT/an` : loc ? 'à estimer' : ''}</span>
        </div>
      </div>
      <div className="crm-ann-act" style={{ flex: '0 0 172px', width: 172, display: 'flex', flexDirection: 'column', gap: 6, paddingTop: 2 }}>
        {a.statut === 'creee'
          ? <span style={{ ...btn, textAlign: 'center', color: '#3F7A52', cursor: 'default' }}>Bien dans le tableau</span>
          : <button type="button" style={{ ...btn, borderColor: ACCENT, color: ACCENT }} onClick={onCreer}>＋ Créer la fiche</button>}
        <a href={a.url} target="_blank" rel="noopener noreferrer" style={{ ...btn, textDecoration: 'none', textAlign: 'center' }}>Voir l’annonce ↗</a>
        {a.statut === 'nouvelle' && <button type="button" style={btn} onClick={() => onStatut('ignoree')}>Ignorer</button>}
        {a.statut === 'ignoree' && <button type="button" style={btn} onClick={() => onStatut('nouvelle')}>↺ Remettre</button>}
      </div>
      </div>
    </div>
  )
}

function EditeurCriteres({ crit, onFermer, onEnregistre }: { crit: AnnonceCriteres; onFermer: () => void; onEnregistre: (c: AnnonceCriteres) => void }) {
  const [c, setC] = useState(crit)
  const [err, setErr] = useState('')
  const champ = (k: keyof AnnonceCriteres, l: string, u: string) => (
    <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 11, color: MUT }}>
      {l}
      <span style={{ display: 'flex', alignItems: 'center', gap: 5 }}>
        <input type="number" min={0} value={c[k]} onChange={(e) => setC({ ...c, [k]: Math.max(0, Number(e.target.value) || 0) })}
          style={{ ...btn, width: 90, cursor: 'text', padding: '6px 8px' }} />
        <span style={{ fontSize: 12, color: SEC }}>{u}</span>
      </span>
    </label>
  )
  return (
    <div style={{ background: '#FBF9F5', border: `1px solid ${FILET}`, borderRadius: 12, padding: '12px 14px', display: 'flex', gap: 16, flexWrap: 'wrap', alignItems: 'flex-end', marginBottom: 12 }}>
      {champ('surfMin', 'Surface min.', 'm²')}{champ('surfMax', 'Surface max.', 'm²')}{champ('loyerMax', 'Loyer max.', '€ / mois')}
      {champ('parkingMin', 'Parking min.', 'places')}{champ('rayon', 'Autour des lieux', 'km')}
      <span style={{ flex: 1 }} />
      {err && <span style={{ fontSize: 12, color: '#B3261E' }}>⚠ {err}</span>}
      <button type="button" style={btn} onClick={onFermer}>Annuler</button>
      <button type="button" style={btnP} onClick={async () => {
        if (c.surfMin > c.surfMax) { setErr('la surface min. dépasse la max.'); return }
        const r = await ecrireCriteresAnnonces(c)
        if (r.d) onEnregistre(r.d.criteres); else setErr(r.erreur)
      }}>Enregistrer</button>
    </div>
  )
}

const ETATS_SITE: Record<string, [Ton, string]> = {
  ok: ['ok', 'lu'], aucune: ['neu', 'aucune annonce'], illisible: ['ko', 'site illisible'], sans_site: ['neu', 'pas de site'], introuvable: ['neu', '—'],
}
function ListeSites({ sites, occupe, onRelire, onAgence }: { sites: AnnonceSite[]; occupe: boolean; onRelire: (id: number) => void; onAgence: (id: number) => void }) {
  return (
    <div style={{ background: '#fff', border: `1px solid ${FILET}`, borderRadius: 12, marginBottom: 12, maxHeight: 320, overflow: 'auto' }}>
      {sites.map((s) => {
        const e = ETATS_SITE[s.etat] ?? (['neu', 'jamais lu'] as [Ton, string])
        return (
          <div key={s.id} style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '7px 12px', borderBottom: '1px solid rgba(34,34,34,.06)', fontSize: 12.5 }}>
            <button type="button" onClick={() => onAgence(s.id)} style={{ border: 'none', background: 'none', padding: 0, fontFamily: 'inherit', fontSize: 12.5, color: '#1C1A17', cursor: 'pointer', flex: '1 1 auto', minWidth: 0, textAlign: 'left', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{s.nom}</button>
            <span style={{ width: 110, flex: '0 0 auto', color: MUT, fontSize: 11.5 }}>{s.luLe ? dateCourte(s.luLe) : ''}</span>
            <span style={badge(e[0], 112)}>{e[1]}</span>
            <span style={{ width: 70, flex: '0 0 auto', color: SEC, fontSize: 11.5, textAlign: 'right' }}>{s.trouvees ? `${s.trouvees} annonce${s.trouvees > 1 ? 's' : ''}` : ''}</span>
            <button type="button" style={{ ...btn, padding: '3px 8px', fontSize: 11.5, width: 36, flex: '0 0 auto' }} disabled={occupe} onClick={() => onRelire(s.id)} title="Relire ce site">↻</button>
          </div>
        )
      })}
    </div>
  )
}

function CreerFicheAnnonce({ annonce: a, crit, lieux, pos, proche, onFermer, onCree }: {
  annonce: Annonce; crit: AnnonceCriteres; lieux: Lieu[]; pos: [number, number] | null; proche: { lieu: Lieu; d: number } | null
  onFermer: () => void; onCree: (b: AgenceBien, etudier: boolean) => void
}) {
  const [f, setF] = useState({ titre: a.titre, adresse: a.adresse, cp: a.cp, ville: a.ville, surface: a.surface ? String(a.surface) : '', loyer: a.loyer ? String(a.loyer) : '',
    parking: a.parking != null ? String(a.parking) : '', dispo: a.dispo, statut: 'propose' as BienStatut })
  const [lieu, setLieu] = useState(proche && proche.d <= crit.rayon * 2 ? proche.lieu.id : 0)
  const [choix, setChoix] = useState<number[]>(() => Array.from({ length: Math.min(a.photos, 6) }, (_, i) => i))
  const [grande, setGrande] = useState(0)
  const [occupe, setOccupe] = useState(false)
  const [err, setErr] = useState('')
  const [casses, setCasses] = useState<Set<number>>(new Set())
  useEffect(() => {
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape' && !occupe) { e.stopPropagation(); onFermer() } }
    window.addEventListener('keydown', k, true)
    return () => window.removeEventListener('keydown', k, true)
  }, [onFermer, occupe])
  const n = (s: string) => (s.trim() === '' ? null : Math.max(0, Math.round(Number(s.replace(/[^\d]/g, '')) || 0)))
  const c = criteresDe({ surface: n(f.surface), loyer: n(f.loyer), parking: n(f.parking) }, crit)
  const lieuChoisi = lieux.find((l) => l.id === lieu)
  const dist = lieuChoisi && pos ? km(pos, lieuChoisi.pos) : null
  const basculer = (i: number) => setChoix((l) => (l.includes(i) ? l.filter((x) => x !== i) : l.length >= 8 ? l : [...l, i].sort((x, y) => x - y)))
  const creer = async (etudier: boolean) => {
    if (!f.titre.trim()) { setErr('Le titre est vide.'); return }
    setOccupe(true); setErr('')
    const r = await creerBienAnnonce(a.id, {
      titre: f.titre.trim(), adresse: f.adresse.trim(), cp: f.cp.trim(), ville: f.ville.trim(), surface: n(f.surface), loyer: n(f.loyer), lien: a.url, statut: f.statut,
      parking: f.parking.trim() ? `${n(f.parking)} places` : '', dispo: f.dispo.trim(), expansionId: lieu || null, photos: choix.filter((i) => !casses.has(i)),
      ...(pos ? { lat: pos[0], lng: pos[1] } : {}),
    })
    setOccupe(false)
    if (!r.d) { setErr(r.erreur); return }
    onCree(r.d.bien, etudier)
  }
  const champ = (k: keyof typeof f, l: string, note = '', type = 'text') => (
    <label style={{ display: 'block', marginBottom: 10 }}>
      <span style={{ display: 'flex', justifyContent: 'space-between', fontSize: 11, color: MUT, marginBottom: 4 }}><span>{l}</span><span style={{ color: FAINT }}>{note}</span></span>
      <input type={type} value={f[k]} onChange={(e) => setF({ ...f, [k]: e.target.value })}
        style={{ width: '100%', boxSizing: 'border-box', border: `1px solid ${FILET}`, borderRadius: 8, padding: '8px 10px', fontFamily: 'inherit', fontSize: 13, background: '#fff' }} />
    </label>
  )
  const marque = (t: Ton, ok: string) => (t === 'ok' ? `✓ ${ok}` : t === 'neu' ? '' : 'hors critère')
  return createPortal(
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, background: 'rgba(28,26,23,.25)', zIndex: 250, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16 }}
      onMouseDown={(e) => { if (e.target === e.currentTarget && !occupe) onFermer() }}>
      <div role="dialog" aria-label="Créer la fiche du bien" style={{ background: '#fff', border: `1px solid ${FILET}`, borderRadius: 12, width: 1100, maxWidth: '100%', maxHeight: '100%', overflow: 'auto', padding: '22px 24px', boxSizing: 'border-box' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 16 }}>
          <span style={{ fontSize: 19 }}>Créer la fiche du bien</span>
          <span style={{ ...TONS.neu, borderRadius: 6, padding: '3px 8px', fontSize: 11, maxWidth: 360, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }} title={a.url}>Site de l’agence · {a.agence}</span>
          <span style={{ flex: 1 }} />
          <button type="button" style={btn} onClick={onFermer} disabled={occupe} aria-label="Fermer">✕</button>
        </div>
        <div className="crm-ann-modale" style={{ display: 'flex', gap: 22, flexWrap: 'wrap' }}>
          <div style={{ width: 470, maxWidth: '100%', flex: '0 0 auto' }}>
            <div style={{ height: 270, borderRadius: 10, overflow: 'hidden', background: '#EDE7DE', position: 'relative' }}>
              {a.photos > 0 && !casses.has(grande)
                ? <img src={urlPhotoAnnonce(a.id, grande, 940)} alt="" style={{ width: '100%', height: '100%', objectFit: 'cover', display: 'block' }} onError={() => setCasses((s) => new Set(s).add(grande))} />
                : <div style={{ position: 'absolute', inset: 0, display: 'flex', alignItems: 'center', justifyContent: 'center', color: FAINT, fontSize: 12 }}>Pas de photo</div>}
            </div>
            {a.photos > 1 && (
              <div style={{ display: 'grid', gridTemplateColumns: 'repeat(5, 1fr)', gap: 6, marginTop: 8 }}>
                {Array.from({ length: a.photos }, (_, i) => i).filter((i) => !casses.has(i)).map((i) => (
                  <div key={i} style={{ position: 'relative', height: 60, borderRadius: 6, overflow: 'hidden', background: '#EDE7DE', outline: grande === i ? `2px solid ${ACCENT}` : 'none', cursor: 'pointer' }} onClick={() => setGrande(i)}>
                    <img src={urlPhotoAnnonce(a.id, i, 220)} alt="" loading="lazy" style={{ width: '100%', height: '100%', objectFit: 'cover', display: 'block', opacity: choix.includes(i) ? 1 : .45 }}
                      onError={() => { setCasses((s) => new Set(s).add(i)); setChoix((l) => l.filter((x) => x !== i)) }} />
                    <input type="checkbox" checked={choix.includes(i)} onChange={() => basculer(i)} onClick={(e) => e.stopPropagation()} aria-label={`Garder la photo ${i + 1}`}
                      style={{ position: 'absolute', left: 4, top: 4, margin: 0, accentColor: ACCENT }} />
                  </div>
                ))}
              </div>
            )}
            <div style={{ fontSize: 11.5, color: MUT, marginTop: 8 }} title="Huit photos au plus">
              {a.photos ? `${choix.filter((i) => !casses.has(i)).length} photo${choix.length > 1 ? 's' : ''} sur ${a.photos - casses.size} gardée${choix.length > 1 ? 's' : ''} · copiées sur la fiche du bien (réduites à 1600 px)` : ''}
            </div>
            {a.texte && (
              <div style={{ background: '#FBF9F5', border: `1px solid ${FILET}`, borderRadius: 12, padding: '10px 12px', marginTop: 12 }}>
                <div style={{ fontSize: 11, color: MUT, marginBottom: 6 }}>TEXTE DE L’ANNONCE</div>
                <div style={{ fontSize: 12, lineHeight: 1.5, color: SEC, maxHeight: 180, overflow: 'auto', whiteSpace: 'pre-line' }}>{a.texte}</div>
              </div>
            )}
          </div>
          <div style={{ flex: '1 1 380px', minWidth: 0 }}>
            <div className="crm-ann-champs" style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '0 14px' }}>
              {champ('titre', 'Titre')}
              <label style={{ display: 'block', marginBottom: 10 }}>
                <span style={{ display: 'flex', justifyContent: 'space-between', fontSize: 11, color: MUT, marginBottom: 4 }}><span>Agence</span><span style={{ color: FAINT }}>✓ fiche existante</span></span>
                <div style={{ border: `1px solid ${FILET}`, borderRadius: 8, padding: '8px 10px', fontSize: 13, background: '#FBF9F5' }}>{a.agence}</div>
              </label>
              {champ('adresse', 'Adresse', a.adresse ? 'lue dans l’annonce' : '')}
              <div style={{ display: 'grid', gridTemplateColumns: '84px 1fr', gap: 8 }}>{champ('cp', 'Code postal')}{champ('ville', 'Ville')}</div>
              {champ('surface', 'Surface (m²)', marque(c.s[0], `${crit.surfMin}–${crit.surfMax}`), 'number')}
              {champ('loyer', 'Loyer / mois (€)', marque(c.l[0], `≤ ${nb(crit.loyerMax)}`), 'number')}
              {champ('parking', 'Parking (places)', marque(c.p[0], `≥ ${crit.parkingMin}`), 'number')}
              {champ('dispo', 'Disponible')}
              <label style={{ display: 'block', marginBottom: 10 }}>
                <span style={{ display: 'flex', justifyContent: 'space-between', fontSize: 11, color: MUT, marginBottom: 4 }}><span>Lieu de l’Assistant expansion</span>
                  <span style={{ color: FAINT }}>{dist != null ? `${dist.toLocaleString('fr-BE', { maximumFractionDigits: 1 })} km du point` : ''}</span></span>
                <select value={lieu} onChange={(e) => setLieu(Number(e.target.value))} style={{ width: '100%', border: `1px solid ${FILET}`, borderRadius: 8, padding: '8px 10px', fontFamily: 'inherit', fontSize: 13, background: '#fff' }}>
                  <option value={0}>Aucun</option>
                  {lieux.map((l) => <option key={l.id} value={l.id}>{l.nom}</option>)}
                </select>
              </label>
              <label style={{ display: 'block', marginBottom: 10 }}>
                <span style={{ display: 'block', fontSize: 11, color: MUT, marginBottom: 4 }}>Statut</span>
                <select value={f.statut} onChange={(e) => setF({ ...f, statut: e.target.value as BienStatut })} style={{ width: '100%', border: `1px solid ${FILET}`, borderRadius: 8, padding: '8px 10px', fontFamily: 'inherit', fontSize: 13, background: '#fff' }}>
                  {(Object.keys(STATUTS_BIEN) as BienStatut[]).filter((k) => k !== 'retenu').map((k) => <option key={k} value={k}>{STATUTS_BIEN[k].label}</option>)}
                </select>
              </label>
            </div>
            <div style={{ marginBottom: 10 }}>
              <div style={{ fontSize: 11, color: MUT, marginBottom: 4 }}>Lien de l’annonce</div>
              <a href={a.url} target="_blank" rel="noopener noreferrer" style={{ display: 'flex', justifyContent: 'space-between', gap: 8, border: `1px solid ${FILET}`, borderRadius: 8, padding: '8px 10px', fontSize: 12.5, color: SEC, textDecoration: 'none' }}>
                <span style={{ overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{a.url.replace(/^https?:\/\/(www\.)?/, '')}</span><span style={{ color: FAINT }}>↗</span>
              </a>
            </div>
            <div style={{ border: `1px solid ${FILET}`, borderRadius: 12, padding: '10px 12px', display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap' }}>
              <span style={badge(c.ok === 3 ? 'ok' : c.ok === 2 ? 'am' : 'neu', 120)}>{c.ok} critère{c.ok > 1 ? 's' : ''} sur 3</span>
              {lieuChoisi && (lieuChoisi.score != null || lieuChoisi.ca != null) && (
                <span style={{ fontSize: 12, color: MUT }}>
                  Lieu « {lieuChoisi.nom} »{lieuChoisi.score != null ? ` : score ${Math.round(lieuChoisi.score)}` : ''}{lieuChoisi.ca != null ? ` · CA potentiel ≈ ${nb(Math.round(lieuChoisi.ca / 1000) * 1000)} € TTC` : ''}
                </span>
              )}
            </div>
            {err && <div style={{ fontSize: 12.5, color: '#B3261E', marginTop: 10 }}>⚠ {err}</div>}
            <div style={{ display: 'flex', gap: 8, justifyContent: 'flex-end', marginTop: 18, flexWrap: 'wrap' }}>
              <button type="button" style={btn} onClick={onFermer} disabled={occupe}>Annuler</button>
              <button type="button" style={btn} onClick={() => void creer(false)} disabled={occupe}>Créer seulement</button>
              <button type="button" style={btnP} onClick={() => void creer(true)} disabled={occupe}>{occupe ? 'Création…' : 'Créer le bien et l’étudier 🔎'}</button>
            </div>
          </div>
        </div>
      </div>
    </div>,
    document.body,
  )
}
