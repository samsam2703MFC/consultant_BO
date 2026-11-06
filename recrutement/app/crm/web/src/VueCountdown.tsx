/**
 * Développement → Countdown d'ouverture (client, oct. 2026 : « une fois le contrat
 * signé, un countdown — app mobile PWA — avec édition dans le CRM Développement,
 * tous les points et l'agenda » ; les deux cochent, J-7 / J-1, e-mail de retard,
 * modèle Sombreffe modifiable avec annexes, créé à la validation de « Signature »,
 * date d'ouverture saisie par l'équipe, accès spécifique au franchisé).
 *
 * Au milieu les projets (un par candidat signé) et le modèle ; à droite l'éditeur :
 * ouverture, avancement, retards, puis chaque point en colonnes FIXES (type, date,
 * J-, responsable, statut, annexes) ; « › » ouvre le détail d'un point
 * (description, sous-tâches, liens, annexes, journal). L'app s'ouvre avec le
 * code PIN du dossier (« le PWA est relié à un dossier, accès via PIN only ») :
 * « ✉ Envoyer l'accès » envoie l'adresse et le PIN (e-mail + SMS), « ↻ Nouveau
 * PIN » déconnecte les appareils. Serveur : lib/countdown.php.
 * L'état « en retard » / « à dater » est DÉDUIT de la date, jamais saisi.
 */
import { useEffect, useMemo, useRef, useState } from 'react'
import {
  ajouterCdnModele, ajouterCdnPoint, creerCountdown, deconnecterAppareil, deposerCdnPiece, envoyerAccesApp, lireCdnModele, lireCountdown, lireCountdowns,
  majCdnModele, majCdnPoint, majCountdown, nouveauPinApp, ordreCdnModele, ordreCdnPoints, retirerCdnModele, retirerCdnPiece, retirerCdnPoint,
  listEquipe, urlCdnPiece,
  type CdnLigne, type CdnLien, type CdnModelePoint, type CdnPiece, type CdnPoint, type CdnProjet, type CdnProjetLigne, type CdnResp, type CdnSous, type CdnStatut, type CdnType, type Membre,
} from './api'
import { aSigne, type Candidate, type Stage } from './data'

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const AMBRE = '#A4520F'
const ROUGE = '#9B2C2C'
const MUT = '#7A736A'
const SEC = '#5C5852'
const LIGNE = 'rgba(34,34,34,.1)'
const LIGNES: CdnLigne[] = ['A', 'D', 'F', 'C']
const NOM_LIGNE: Record<CdnLigne, string> = { A: 'Aménagement', D: 'Administration', F: 'Formations', C: 'Communication' }
const COUL_LIGNE: Record<CdnLigne, string> = { A: '#2E5E8C', D: '#8A5A12', F: '#3F5B4C', C: '#7A2E4A' }
const TYPES: Record<CdnType, string> = { T: 'Tâche', R: 'Rendez-vous', J: 'Jalon' }
const RESP: Record<CdnResp, string> = { franchise: 'Franchisé', atelier: "L'Atelier By", ensemble: 'Ensemble' }
type Etat = 'done' | 'doing' | 'todo' | 'late' | 'undated' | 'na'
const ETAT: Record<Etat, { l: string; bg: string; fg: string; bord?: string }> = {
  done: { l: 'Fait', bg: '#E7F2EA', fg: VERT },
  doing: { l: 'En cours', bg: '#F9EEF0', fg: ACCENT },
  todo: { l: 'À faire', bg: '#EDE7DE', fg: SEC },
  late: { l: 'En retard', bg: '#FDF5F5', fg: ROUGE, bord: ROUGE },
  undated: { l: 'À dater', bg: '#FBF1DE', fg: '#8A5A12' },
  na: { l: 'Pas nécessaire', bg: '#F6F3EE', fg: '#B8B2A8' },
}

const pad = (n: number) => String(n).padStart(2, '0')
const aujIso = () => { const d = new Date(); return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}` }
const jours = (a: string, b: string) => Math.round((Date.UTC(+b.slice(0, 4), +b.slice(5, 7) - 1, +b.slice(8, 10)) - Date.UTC(+a.slice(0, 4), +a.slice(5, 7) - 1, +a.slice(8, 10))) / 864e5)
const court = (iso?: string | null) => (iso ? new Date(iso.slice(0, 10) + 'T12:00:00').toLocaleDateString('fr-BE', { weekday: 'short', day: 'numeric', month: 'short' }) : '')
const jLabel = (d: string | null, ouv: string | null) => { if (!d || !ouv) return '—'; const n = jours(d, ouv); return n === 0 ? 'J0' : n > 0 ? `J-${n}` : `J+${-n}` }
const datesDe = (p: CdnPoint) => (p.rec?.length ? p.rec : p.date ? [p.date] : [])
function etatDe(p: CdnPoint, auj: string): Etat {
  if (p.statut === 'done') return 'done'
  if (p.statut === 'na') return 'na'
  const d = datesDe(p)
  if (!d.length) return 'undated'
  if (d[d.length - 1] < auj) return 'late'
  return p.statut
}
const taille = (n: number) => (n > 1048576 ? `${(n / 1048576).toFixed(1)} Mo` : `${Math.max(1, Math.round(n / 1024))} Ko`)

const sel: React.CSSProperties = { width: '100%', height: 28, border: '1px solid transparent', borderRadius: 8, background: 'transparent', fontSize: 12.5, fontFamily: 'inherit', color: '#1C1A17', padding: '0 4px' }
const inp: React.CSSProperties = { width: '100%', height: 28, border: '1px solid transparent', borderRadius: 8, background: 'transparent', fontSize: 13, fontFamily: 'inherit', color: '#1C1A17', padding: '0 7px', boxSizing: 'border-box' }
const btnG: React.CSSProperties = { border: '0.5px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '7px 13px', fontSize: 13, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }
const btnP: React.CSSProperties = { ...btnG, background: ACCENT, color: '#fff' }
const puce = (on: boolean): React.CSSProperties => ({ border: '0.5px solid transparent', background: on ? ACCENT : '#EDE7DE', color: on ? '#fff' : '#1C1A17', borderRadius: 8, padding: '4px 10px', fontSize: 12, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' })
const badgeLigne = (l: CdnLigne, w = 120) => (
  <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, width: w, flex: '0 0 auto', height: 20, padding: '0 7px', borderRadius: 6, background: '#EDE7DE', color: SEC, fontSize: 11, fontWeight: 400, whiteSpace: 'nowrap', overflow: 'hidden', boxSizing: 'border-box' }}>
    <span style={{ width: 7, height: 7, borderRadius: 2, background: COUL_LIGNE[l], flex: '0 0 auto' }} />{NOM_LIGNE[l]}
  </span>
)

type Filtre = 'tous' | 'avenir' | 'retard' | 'dater' | 'faits'

export default function VueCountdown({ candidates, stages, projetInitial, onProjet, onOuvrirFiche, onRetard, onFlash, integre }: {
  /** Dans Paramètres → Countdown : le titre est celui des Paramètres. */
  integre?: boolean
  candidates: Candidate[]; stages: Stage[]
  /** Projet ouvert par l'adresse (#/countdown/<id>) ; 0 = le modèle. */
  projetInitial: number | null
  onProjet: (id: number | null) => void
  onOuvrirFiche: (nom: string) => void
  onRetard?: (n: number) => void
  onFlash: (ok: boolean, msg: string) => void
}) {
  const [liste, setListe] = useState<CdnProjetLigne[] | null>(null)
  const [nbModele, setNbModele] = useState(0)
  const [selId, setSelId] = useState<number | null>(projetInitial)
  const [p, setP] = useState<CdnProjet | null>(null)
  const [modele, setModele] = useState<{ points: CdnModelePoint[]; pieces: Record<string, CdnPiece[]> } | null>(null)
  const [filtre, setFiltre] = useState<Filtre>('tous')
  const [ranger, setRanger] = useState<'ligne' | 'date'>('ligne')
  const [ouverts, setOuverts] = useState<Record<string, boolean>>({ A: true, D: true, F: true, C: true })
  const [detail, setDetail] = useState<number | null>(null)
  const [envoi, setEnvoi] = useState(false)
  const [erreur, setErreur] = useState('')
  const [equipe, setEquipe] = useState<Membre[]>([])
  useEffect(() => { void listEquipe().then((e) => setEquipe(e.filter((m) => m.active))) }, [])
  const auj = aujIso()
  const estModele = selId === 0
  // le sous-menu des Paramètres (Countdowns des franchisés · Modèle par défaut) change le projet affiché
  useEffect(() => { setSelId((x) => (x === projetInitial ? x : projetInitial)) }, [projetInitial])

  const relireListe = async () => {
    const r = await lireCountdowns()
    if (r.d) { setListe(r.d.projets); setNbModele(r.d.modele); onRetard?.(r.d.retard) } else setErreur(r.erreur)
  }
  const relire = async (id = selId) => {
    if (id == null) return
    if (id === 0) { const r = await lireCdnModele(); if (r.d) setModele(r.d); else setErreur(r.erreur); return }
    const r = await lireCountdown(id)
    if (r.d) setP(r.d); else { setErreur(r.erreur); setP(null) }
  }
  useEffect(() => { void relireListe() }, [])   // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { setDetail(null); setP(null); setModele(null); if (selId != null) void relire(selId) }, [selId])   // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { if (selId == null && liste?.length) choisir(liste.find((x) => !x.archive)?.id ?? liste[0].id) }, [liste, selId])   // eslint-disable-line react-hooks/exhaustive-deps
  const choisir = (id: number | null) => { setSelId(id); onProjet(id) }

  // Candidats signés sans countdown : un clic le crée (il se crée aussi seul à la validation de « Signature »).
  const sigIdx = useMemo(() => stages.findIndex((s) => /\bsignature\b/i.test(s.name.normalize('NFD').replace(/[̀-ͯ]/g, ''))), [stages])
  const signesSans = useMemo(() => {
    const avec = new Set((liste ?? []).map((x) => x.prospect))
    return candidates.filter((c) => aSigne(c, sigIdx >= 0 ? sigIdx : null) && !avec.has(c.name))
  }, [candidates, liste, sigIdx])
  const creer = async (nom: string) => {
    const r = await creerCountdown(nom)
    if (!r.d) { onFlash(false, `Countdown non créé : ${r.erreur}`); return }
    onFlash(true, `Countdown de ${nom} créé depuis le modèle — posez la date d'ouverture.`)
    await relireListe(); choisir(r.d.id)
  }

  /* ---------- mise à jour locale + serveur ---------- */
  const majLocal = (id: number, b: Partial<CdnPoint>) => setP((x) => (x ? { ...x, points: x.points.map((q) => (q.id === id ? { ...q, ...b } : q)) } : x))
  const majPoint = async (id: number, b: Partial<CdnPoint> & { auto?: boolean }, relireApres = false) => {
    majLocal(id, b)
    const r = await majCdnPoint(id, b)
    if (!r.d) onFlash(false, `Non enregistré : ${r.erreur}`)
    if (relireApres || !r.d) await relire()
    if ('statut' in b || 'date' in b) void relireListe()
  }
  const majModeleLocal = (id: number, b: Partial<CdnModelePoint>) => setModele((x) => (x ? { ...x, points: x.points.map((q) => (q.id === id ? { ...q, ...b } : q)) } : x))
  const majModele = async (id: number, b: Partial<CdnModelePoint>) => {
    majModeleLocal(id, b)
    const r = await majCdnModele(id, b)
    if (!r.d) { onFlash(false, `Non enregistré : ${r.erreur}`); await relire() }
  }
  const ajouter = async (ligne: CdnLigne) => {
    setFiltre('tous'); setRanger('ligne'); setOuverts((o) => ({ ...o, [ligne]: true }))
    if (estModele) { const r = await ajouterCdnModele({ ligne }); if (r.d) { await relire(); setTimeout(() => focusTitre(r.d!.id), 60) } else onFlash(false, r.erreur); return }
    if (!p) return
    const r = await ajouterCdnPoint(p.projet.id, { ligne })
    if (r.d) { setP(r.d); setTimeout(() => focusTitre(r.d!.id), 60); void relireListe() } else onFlash(false, r.erreur)
  }
  const retirer = async (id: number, titre: string) => {
    if (!window.confirm(`Retirer « ${titre || 'ce point'} »${estModele ? ' du modèle (les countdowns déjà créés ne changent pas)' : ''} ?`)) return
    const r = estModele ? await retirerCdnModele(id) : await retirerCdnPoint(id)
    if (!r.d) { onFlash(false, r.erreur); return }
    if (detail === id) setDetail(null)
    await relire(); void relireListe()
  }
  const focusTitre = (id: number) => (document.querySelector(`input[data-titre="${id}"]`) as HTMLInputElement | null)?.focus()

  /* ---------- glisser pour réordonner (dans une ligne) ---------- */
  const tire = useRef<number | null>(null)
  const deposer = async (cible: number) => {
    const de = tire.current; tire.current = null
    if (de == null || de === cible) return
    if (estModele && modele) {
      const l = [...modele.points]; const a = l.findIndex((x) => x.id === de); const b = l.findIndex((x) => x.id === cible)
      if (a < 0 || b < 0 || l[a].ligne !== l[b].ligne) return
      const [it] = l.splice(a, 1); l.splice(b, 0, it)
      setModele({ ...modele, points: l }); await ordreCdnModele(l.map((x) => x.id)); return
    }
    if (!p) return
    const l = [...p.points]; const a = l.findIndex((x) => x.id === de); const b = l.findIndex((x) => x.id === cible)
    if (a < 0 || b < 0 || l[a].ligne !== l[b].ligne) return
    const [it] = l.splice(a, 1); l.splice(b, 0, it)
    setP({ ...p, points: l }); await ordreCdnPoints(p.projet.id, l.map((x) => x.id))
  }

  /* ---------- chiffres ---------- */
  const pts = p?.points ?? []
  const etats = useMemo(() => new Map(pts.map((x) => [x.id, etatDe(x, auj)])), [pts, auj])
  const c = useMemo(() => {
    const o = { total: pts.length, done: 0, late: 0, undated: 0, avenir: 0 }
    for (const x of pts) { const e = etats.get(x.id)!; if (e === 'na') { o.total--; continue } if (e === 'done') o.done++; else if (e === 'late') o.late++; else if (e === 'undated') o.undated++; else o.avenir++ }
    return o
  }, [pts, etats])
  const prochain = useMemo(() => pts.filter((x) => etats.get(x.id) !== 'done' && etats.get(x.id) !== 'na')
    .map((x) => ({ x, d: datesDe(x).find((d) => d >= auj) })).filter((y) => y.d).sort((a, b) => (a.d! < b.d! ? -1 : 1))[0], [pts, etats, auj])
  const garde = (x: CdnPoint) => {
    const e = etats.get(x.id)!
    return filtre === 'tous' || (filtre === 'avenir' && (e === 'todo' || e === 'doing')) || (filtre === 'retard' && e === 'late') || (filtre === 'dater' && e === 'undated') || (filtre === 'faits' && e === 'done')
  }
  const ouv = p?.projet.ouverture ?? null

  /* ---------- rendu ---------- */
  const enTete = (
    <div className="crm-cdn-tete" style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '8px 10px', borderBottom: `1px solid ${LIGNE}`, fontSize: 10.5, fontWeight: 400, letterSpacing: '.06em', textTransform: 'uppercase', color: MUT }}>
      <span style={{ width: 18, flex: '0 0 auto' }} />
      <span style={{ width: 30, flex: '0 0 auto' }}>N°</span>
      <span style={{ flex: '1 1 auto', minWidth: 160 }}>Point</span>
      <span style={{ width: 112, flex: '0 0 auto' }}>Type</span>
      <span style={{ width: 140, flex: '0 0 auto' }}>{estModele ? 'Jours avant' : 'Date'}</span>
      {!estModele && <span style={{ width: 52, flex: '0 0 auto' }} title="Jours avant l'ouverture">J-</span>}
      <span style={{ width: estModele ? 108 : 150, flex: '0 0 auto' }}>Responsable</span>
      {!estModele && <span style={{ width: 92, flex: '0 0 auto' }}>Statut</span>}
      <span style={{ width: 40, flex: '0 0 auto', textAlign: 'center' }} title="Annexes">📎</span>
      <span style={{ width: 56, flex: '0 0 auto' }} />
    </div>
  )

  const lignePoint = (x: CdnPoint) => {
    const e = etats.get(x.id)!
    const st = ETAT[e]
    const nP = (p?.pieces[String(x.id)] ?? []).length
    return (
      <div key={x.id} className="crm-cdn-ligne" draggable={ranger === 'ligne'} onDragStart={() => { tire.current = x.id }} onDragOver={(ev) => ev.preventDefault()} onDrop={() => void deposer(x.id)}
        style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '4px 10px', borderTop: `1px solid ${LIGNE}`, background: detail === x.id ? '#F6EDEE' : '#fff' }}>
        <span style={{ width: 18, flex: '0 0 auto', color: '#B8B2A8', cursor: ranger === 'ligne' ? 'grab' : 'default', textAlign: 'center' }} title={ranger === 'ligne' ? 'Glisser pour réordonner' : undefined}>{ranger === 'ligne' ? '⋮⋮' : ''}</span>
        <span style={{ width: 30, flex: '0 0 auto', fontSize: 12, color: MUT }}>{x.n}</span>
        <input data-titre={x.id} style={{ ...inp, flex: '1 1 auto', minWidth: 160, fontWeight: 400 }} defaultValue={x.titre} placeholder="Nouveau point" key={'t' + x.id + x.titre}
          onBlur={(ev) => { if (ev.target.value !== x.titre) void majPoint(x.id, { titre: ev.target.value }) }} />
        <span style={{ width: 112, flex: '0 0 auto' }}>
          <select style={sel} value={x.type} onChange={(ev) => void majPoint(x.id, { type: ev.target.value as CdnType }, true)}>
            {(Object.keys(TYPES) as CdnType[]).map((t) => <option key={t} value={t}>{TYPES[t]}</option>)}
          </select>
        </span>
        <span style={{ width: 140, flex: '0 0 auto', display: 'flex', alignItems: 'center', gap: 4 }}>
          {x.type === 'J' ? <span style={{ fontSize: 12.5, color: SEC, padding: '0 7px' }} title="Le jalon suit la date d'ouverture">{ouv ? court(ouv) : 'Ouverture'}</span>
            : x.rec?.length ? <span style={{ fontSize: 12.5, padding: '0 7px', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }} title={x.rec.map((d) => court(d)).join(' · ')}>{x.rec.length} × · {court(x.rec[0])}…</span>
              : <input type="date" style={{ ...inp, width: 124, flex: '0 0 124px' }} value={x.date ?? ''} onChange={(ev) => void majPoint(x.id, { date: ev.target.value })} title={x.manuelle ? 'Date saisie' : x.jAvant != null ? `${-x.jAvant} jours avant l'ouverture (modèle)` : undefined} />}
          {x.manuelle && x.jAvant != null && x.type !== 'J' && <button type="button" title="Revenir à la date du modèle" onClick={() => void majPoint(x.id, { date: '', auto: true } as Partial<CdnPoint> & { auto: boolean }, true)}
            style={{ border: 'none', background: 'none', color: MUT, cursor: 'pointer', padding: 0, fontSize: 12 }}>↺</button>}
        </span>
        <span style={{ width: 52, flex: '0 0 auto', fontSize: 12, color: SEC }}>{x.rec?.length ? `×${x.rec.length}` : jLabel(x.type === 'J' ? ouv : x.date, ouv)}</span>
        <span style={{ width: 150, flex: '0 0 auto' }}>
          {/* Qui fait l'action ; pour L'Atelier By ou Ensemble, le consultant (vide = celui du dossier). */}
          <select style={sel} value={`${x.resp}|${x.resp === 'franchise' ? '' : x.respNom}`} title={x.resp !== 'franchise' && !x.respNom && p?.projet.consultant ? `Consultant du dossier : ${p.projet.consultant}` : undefined}
            onChange={(ev) => { const [r, n] = ev.target.value.split('|'); void majPoint(x.id, { resp: r as CdnResp, respNom: n }) }}>
            <option value="franchise|">{RESP.franchise}</option>
            {(['atelier', 'ensemble'] as CdnResp[]).map((r) => (
              <optgroup key={r} label={RESP[r]}>
                <option value={`${r}|`} title="Le consultant du dossier">{RESP[r]}</option>
                {equipe.filter((m) => m.name !== p?.projet.consultant).map((m) => <option key={m.id} value={`${r}|${m.name}`}>{RESP[r]} · {m.name}</option>)}
                {x.resp === r && x.respNom && !equipe.some((m) => m.name === x.respNom) && <option value={`${r}|${x.respNom}`}>{RESP[r]} · {x.respNom}</option>}
              </optgroup>
            ))}
          </select>
        </span>
        <span style={{ width: 92, flex: '0 0 auto' }}>
          <select value={x.statut} onChange={(ev) => void majPoint(x.id, { statut: ev.target.value as CdnStatut })}
            title={e === 'late' ? 'Date passée, point pas fait' : e === 'undated' ? 'Aucune date' : x.faitPar ? `Fait par ${x.faitPar} le ${new Date(String(x.faitLe).replace(' ', 'T')).toLocaleDateString('fr-BE')}` : undefined}
            style={{ width: '100%', height: 22, borderRadius: 6, border: `1px solid ${st.bord ?? 'transparent'}`, background: st.bg, color: st.fg, fontSize: 11.5, fontWeight: 400, textAlign: 'center', fontFamily: 'inherit', appearance: 'none', cursor: 'pointer' }}>
            <option value="todo">{e === 'late' || e === 'undated' ? st.l : 'À faire'}</option>
            <option value="doing">En cours</option>
            <option value="done">Fait</option>
            <option value="na">Pas nécessaire</option>
          </select>
        </span>
        <span style={{ width: 40, flex: '0 0 auto', textAlign: 'center', fontSize: 12, color: nP ? '#1C1A17' : '#B8B2A8' }}>{nP || '—'}</span>
        <span style={{ width: 56, flex: '0 0 auto', display: 'flex', gap: 2 }}>
          <button type="button" onClick={() => setDetail(detail === x.id ? null : x.id)} title="Détail : description, sous-tâches, liens, annexes"
            style={{ width: 26, height: 24, border: 'none', borderRadius: 8, background: detail === x.id ? ACCENT : '#EDE7DE', color: detail === x.id ? '#fff' : SEC, cursor: 'pointer' }}>›</button>
          <button type="button" onClick={() => void retirer(x.id, x.titre)} title="Retirer le point"
            style={{ width: 26, height: 24, border: 'none', borderRadius: 8, background: 'transparent', color: MUT, cursor: 'pointer' }}>✕</button>
        </span>
      </div>
    )
  }

  const ligneModele = (x: CdnModelePoint) => {
    const nP = (modele?.pieces[String(x.id)] ?? []).length
    return (
      <div key={x.id} className="crm-cdn-ligne" draggable onDragStart={() => { tire.current = x.id }} onDragOver={(ev) => ev.preventDefault()} onDrop={() => void deposer(x.id)}
        style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '4px 10px', borderTop: `1px solid ${LIGNE}`, background: detail === x.id ? '#F6EDEE' : '#fff' }}>
        <span style={{ width: 18, flex: '0 0 auto', color: '#B8B2A8', cursor: 'grab', textAlign: 'center' }} title="Glisser pour réordonner">⋮⋮</span>
        <span style={{ width: 30, flex: '0 0 auto', fontSize: 12, color: MUT }}>{x.n}</span>
        <input data-titre={x.id} style={{ ...inp, flex: '1 1 auto', minWidth: 160, fontWeight: 400 }} defaultValue={x.titre} placeholder="Nouveau point" key={'m' + x.id + x.titre}
          onBlur={(ev) => { if (ev.target.value !== x.titre) void majModele(x.id, { titre: ev.target.value }) }} />
        <span style={{ width: 112, flex: '0 0 auto' }}>
          <select style={sel} value={x.type} onChange={(ev) => void majModele(x.id, { type: ev.target.value as CdnType })}>
            {(Object.keys(TYPES) as CdnType[]).map((t) => <option key={t} value={t}>{TYPES[t]}</option>)}
          </select>
        </span>
        <span style={{ width: 140, flex: '0 0 auto', display: 'flex', alignItems: 'center', gap: 6, fontSize: 12.5 }}>
          {x.type === 'J' ? <span style={{ color: SEC, padding: '0 7px' }}>Ouverture</span>
            : x.recJ.length ? <span style={{ padding: '0 7px' }} title={x.recJ.map((j) => `J${j}`).join(' · ')}>{x.recJ.length} × · J{x.recJ[0]}…</span>
              : <>J- <input type="number" min={0} max={730} style={{ ...inp, width: 70 }} defaultValue={x.jAvant == null ? '' : -x.jAvant} key={'j' + x.id + x.jAvant} placeholder="à dater"
                  onBlur={(ev) => { const v = ev.target.value.trim(); const j = v === '' ? null : -Math.abs(parseInt(v, 10) || 0); if (j !== x.jAvant) void majModele(x.id, { jAvant: j }) }} /></>}
        </span>
        <span style={{ width: 108, flex: '0 0 auto' }}>
          <select style={sel} value={x.resp} onChange={(ev) => void majModele(x.id, { resp: ev.target.value as CdnResp })}>
            {(Object.keys(RESP) as CdnResp[]).map((r) => <option key={r} value={r}>{RESP[r]}</option>)}
          </select>
        </span>
        <span style={{ width: 40, flex: '0 0 auto', textAlign: 'center', fontSize: 12, color: nP ? '#1C1A17' : '#B8B2A8' }}>{nP || '—'}</span>
        <span style={{ width: 56, flex: '0 0 auto', display: 'flex', gap: 2 }}>
          <button type="button" onClick={() => setDetail(detail === x.id ? null : x.id)} title="Détail : description, sous-tâches, liens, annexes"
            style={{ width: 26, height: 24, border: 'none', borderRadius: 8, background: detail === x.id ? ACCENT : '#EDE7DE', color: detail === x.id ? '#fff' : SEC, cursor: 'pointer' }}>›</button>
          <button type="button" onClick={() => void retirer(x.id, x.titre)} title="Retirer du modèle"
            style={{ width: 26, height: 24, border: 'none', borderRadius: 8, background: 'transparent', color: MUT, cursor: 'pointer' }}>✕</button>
        </span>
      </div>
    )
  }

  const tableau = () => {
    if (estModele) {
      const l = modele?.points ?? []
      return LIGNES.map((lg) => {
        const de = l.filter((x) => x.ligne === lg)
        return (
          <div key={lg}>
            <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '8px 10px', background: '#FBF9F5', borderTop: `1px solid ${LIGNE}` }}>
              <button type="button" onClick={() => setOuverts((o) => ({ ...o, [lg]: !o[lg] }))} style={{ border: 'none', background: 'none', cursor: 'pointer', padding: 0, display: 'flex', alignItems: 'center', gap: 8, fontFamily: 'inherit' }}>
                <span style={{ color: MUT, transform: ouverts[lg] ? 'rotate(90deg)' : 'none', display: 'inline-block', width: 10 }}>›</span>{badgeLigne(lg, 132)}
              </button>
              <span style={{ fontSize: 12, color: SEC }}>{de.length} point{de.length > 1 ? 's' : ''}</span>
              <span style={{ flex: 1 }} />
              <button type="button" style={{ ...btnG, padding: '3px 9px', fontSize: 12 }} onClick={() => void ajouter(lg)}>＋ Point</button>
            </div>
            {ouverts[lg] && de.map(ligneModele)}
          </div>
        )
      })
    }
    if (ranger === 'date') {
      const tries = pts.filter(garde).sort((a, b) => { const da = (a.type === 'J' ? ouv : datesDe(a)[0]) ?? '9999'; const db = (b.type === 'J' ? ouv : datesDe(b)[0]) ?? '9999'; return da < db ? -1 : da > db ? 1 : a.n - b.n })
      let mois = ''
      return tries.map((x) => {
        const d = (x.type === 'J' ? ouv : datesDe(x)[0]) ?? ''
        const k = d ? d.slice(0, 7) : 'x'
        const sep = k !== mois ? (mois = k, <div key={'m' + k} style={{ padding: '6px 10px', background: '#FBF9F5', borderTop: `1px solid ${LIGNE}`, fontSize: 10.5, fontWeight: 400, letterSpacing: '.08em', textTransform: 'uppercase', color: MUT }}>
          {d ? new Date(d + 'T12:00:00').toLocaleDateString('fr-BE', { month: 'long', year: 'numeric' }) : 'À dater'}</div>) : null
        return <div key={'g' + x.id}>{sep}{lignePoint(x)}</div>
      })
    }
    return LIGNES.map((lg) => {
      const tous = pts.filter((x) => x.ligne === lg)
      const vus = tous.filter(garde)
      if (filtre !== 'tous' && !vus.length) return null
      const faits = tous.filter((x) => etats.get(x.id) === 'done').length
      const ouvert = filtre !== 'tous' || ouverts[lg]
      return (
        <div key={lg}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '8px 10px', background: '#FBF9F5', borderTop: `1px solid ${LIGNE}`, flexWrap: 'wrap' }}>
            <button type="button" onClick={() => setOuverts((o) => ({ ...o, [lg]: !o[lg] }))} style={{ border: 'none', background: 'none', cursor: 'pointer', padding: 0, display: 'flex', alignItems: 'center', gap: 8, fontFamily: 'inherit' }}>
              <span style={{ color: MUT, transform: ouvert ? 'rotate(90deg)' : 'none', display: 'inline-block', width: 10 }}>›</span>{badgeLigne(lg, 132)}
            </button>
            <span style={{ width: 92, fontSize: 12, color: SEC }}>{faits} / {tous.length} faits</span>
            <span style={{ width: 96, height: 4, borderRadius: 2, background: '#EDE7DE', overflow: 'hidden' }}><span style={{ display: 'block', height: '100%', width: `${Math.round(100 * faits / Math.max(1, tous.length))}%`, background: VERT }} /></span>
            <span style={{ flex: 1 }} />
            <button type="button" style={{ ...btnG, padding: '3px 9px', fontSize: 12 }} onClick={() => void ajouter(lg)}>＋ Point</button>
          </div>
          {ouvert && vus.map(lignePoint)}
        </div>
      )
    })
  }

  const ptDetail = detail == null ? null : estModele ? modele?.points.find((x) => x.id === detail) ?? null : pts.find((x) => x.id === detail) ?? null
  const piecesDetail = detail == null ? [] : (estModele ? modele?.pieces[String(detail)] : p?.pieces[String(detail)]) ?? []

  return (
    <div className="crm-cdn" style={{ display: 'grid', gridTemplateColumns: integre && estModele ? 'minmax(0, 1fr)' : '260px minmax(0, 1fr)', gap: 18, alignItems: 'start' }}>
      {/* ---- Projets ---- (dans les Paramètres, le modèle est un sous-menu : la liste ne s'affiche pas avec lui) */}
      {!(integre && estModele) && <aside className="crm-cdn-liste" style={{ background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 12, overflow: 'hidden' }}>
        <div style={{ display: 'flex', alignItems: 'baseline', gap: 8, padding: '14px 14px 8px' }}>
          {integre
            ? <span style={{ fontSize: 13, color: '#1C1A17' }}>Dossiers</span>
            : <h1 style={{ margin: 0, fontSize: 20, fontWeight: 400 }} title="Le compte à rebours de chaque ouverture : l'équipe règle les points ici, le franchisé les suit dans son app">Countdown</h1>}
          {liste && (() => {
            const actifs = liste.filter((x) => !x.archive).length, arch = liste.length - actifs
            return <span style={{ fontSize: 12, color: MUT }}>{actifs} en cours{arch ? ` · ${arch} archivé${arch > 1 ? 's' : ''}` : ''}</span>
          })()}
        </div>
        {liste === null && !erreur && <div style={{ padding: '6px 14px 14px', fontSize: 13, color: MUT }}>Lecture…</div>}
        {erreur && <div style={{ padding: '6px 14px 14px', fontSize: 13, color: ROUGE }}>⚠ {erreur}</div>}
        {(liste ?? []).map((x) => {
          const pct = Math.round(100 * x.faits / Math.max(1, x.total))
          const j = x.ouverture ? jours(auj, x.ouverture) : null
          return (
            <button key={x.id} type="button" onClick={() => choisir(x.id)}
              style={{ display: 'grid', gridTemplateColumns: 'minmax(0,1fr) 52px', gap: '4px 8px', alignItems: 'center', width: '100%', padding: '10px 14px', border: 'none', borderTop: `1px solid ${LIGNE}`, background: selId === x.id ? '#F6EDEE' : '#fff', textAlign: 'left', cursor: 'pointer', fontFamily: 'inherit', opacity: x.archive ? .55 : 1 }}>
              <span style={{ minWidth: 0 }}>
                <span style={{ display: 'block', fontSize: 13.5, fontWeight: 400, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{x.nom}</span>
                <span style={{ display: 'block', fontSize: 11.5, color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{x.prospect} · {x.faits} / {x.total}</span>
              </span>
              <span style={{ width: 52, height: 20, borderRadius: 6, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 11, fontWeight: 400, background: x.retard ? '#FDF5F5' : j == null ? '#FBF1DE' : '#F9EEF0', color: x.retard ? ROUGE : j == null ? '#8A5A12' : ACCENT }}
                title={x.retard ? `${x.retard} point(s) en retard` : j == null ? "Date d'ouverture à poser" : undefined}>{j == null ? '?' : j >= 0 ? `J-${j}` : `J+${-j}`}</span>
              <span style={{ gridColumn: '1 / -1', height: 4, borderRadius: 2, background: '#EDE7DE', overflow: 'hidden' }}><span style={{ display: 'block', height: '100%', width: `${pct}%`, background: VERT }} /></span>
            </button>
          )
        })}
        {liste && !liste.length && <div style={{ padding: '4px 14px 12px', fontSize: 12.5, color: MUT }}>Aucun countdown.</div>}
        {signesSans.length > 0 && (
          <>
            <div style={{ padding: '7px 14px 5px', fontSize: 10, fontWeight: 400, letterSpacing: '.08em', textTransform: 'uppercase', color: MUT, background: '#FBF9F5', borderTop: `1px solid ${LIGNE}` }}>Signés sans countdown · {signesSans.length}</div>
            {signesSans.map((cand) => (
              <div key={cand.name} style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '8px 14px', borderTop: `1px solid ${LIGNE}`, fontSize: 12.5 }}>
                <span style={{ flex: 1, minWidth: 0, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{cand.name}</span>
                <button type="button" style={{ ...btnG, padding: '3px 9px', fontSize: 12 }} onClick={() => void creer(cand.name)}>＋ Créer</button>
              </div>
            ))}
          </>
        )}
        {!integre && <>
        <div style={{ padding: '7px 14px 5px', fontSize: 10, fontWeight: 400, letterSpacing: '.08em', textTransform: 'uppercase', color: MUT, background: '#FBF9F5', borderTop: `1px solid ${LIGNE}` }}>Modèle</div>
        <button type="button" onClick={() => choisir(0)}
          style={{ display: 'flex', alignItems: 'center', gap: 8, width: '100%', padding: '10px 14px', border: 'none', borderTop: `1px solid ${LIGNE}`, background: estModele ? '#F6EDEE' : '#fff', textAlign: 'left', cursor: 'pointer', fontFamily: 'inherit' }}
          title="Les points de départ de chaque nouveau countdown (repris du fichier Sombreffe)">
          <span style={{ flex: 1, fontSize: 13.5, fontWeight: 400 }}>Modèle par défaut</span>
          <span style={{ fontSize: 11.5, color: MUT }}>{nbModele} points</span>
        </button>
        </>}
      </aside>}

      {/* ---- Éditeur ---- */}
      <section style={{ minWidth: 0 }}>
        {selId == null && <div style={{ fontSize: 13, color: MUT, padding: 20 }}>Aucun countdown choisi.</div>}
        {estModele && (
          <div style={{ display: 'flex', alignItems: 'baseline', gap: 10, marginBottom: 12, flexWrap: 'wrap' }}>
            {!integre && <h2 style={{ margin: 0, fontSize: 22, fontWeight: 400 }} title="Les countdowns déjà créés ne changent pas : le modèle sert aux prochains contrats signés">Modèle par défaut</h2>}
            <span style={{ fontSize: 13, color: MUT }}>{modele?.points.length ?? ''} points · dates en jours avant l'ouverture</span>
          </div>
        )}
        {p && !estModele && (
          <>
            <div style={{ display: 'flex', alignItems: 'flex-start', gap: 12, flexWrap: 'wrap', marginBottom: 12 }}>
              <div style={{ flex: '1 1 260px', minWidth: 0 }}>
                <input key={'n' + p.projet.id + p.projet.nom} defaultValue={p.projet.nom} aria-label="Nom du projet"
                  onBlur={(ev) => { const v = ev.target.value.trim(); if (v && v !== p.projet.nom) void majCountdown(p.projet.id, { nom: v }).then((r) => { if (r.d) { setP(r.d); void relireListe() } }) }}
                  style={{ ...inp, height: 34, fontSize: 22, fontWeight: 700, padding: '0 4px', marginLeft: -4 }} />
                <div style={{ fontSize: 12.5, color: MUT, marginTop: 2 }}>
                  <button type="button" onClick={() => onOuvrirFiche(p.projet.prospect)} style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, cursor: 'pointer', fontFamily: 'inherit', fontSize: 12.5 }}>{p.projet.prospect} ↗</button>
                  {p.projet.consultant ? ` · suivi par ${p.projet.consultant}` : ''}
                  {p.acces.length ? ` · app sur ${p.acces.length} appareil${p.acces.length > 1 ? 's' : ''}${p.push ? ' · rappels activés' : ''}` : ''}
                </div>
              </div>
              <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                <button type="button" style={btnG} onClick={() => setEnvoi(true)} title="Code PIN de l'app du franchisé — un clic pour l'envoyer, le changer, voir les appareils">
                  <span style={{ color: MUT, fontWeight: 400, marginRight: 6 }}>PIN</span><span style={{ fontVariantNumeric: 'tabular-nums', letterSpacing: '.08em' }}>{p.pin ? `${p.pin.slice(0, 3)} ${p.pin.slice(3)}` : '—'}</span>
                </button>
                <button type="button" style={btnP} onClick={() => setEnvoi(true)} title="E-mail et SMS au franchisé : l'adresse de l'app et son code PIN">✉ Envoyer l'accès</button>
                {p.projet.archive
                  ? <button type="button" style={btnG} onClick={() => void majCountdown(p.projet.id, { archive: false }).then((r) => { if (r.d) { setP(r.d); void relireListe() } })}>Désarchiver</button>
                  : <button type="button" style={btnG} title="La boutique est ouverte : le countdown quitte la liste active" onClick={() => void majCountdown(p.projet.id, { archive: true }).then((r) => { if (r.d) { setP(r.d); void relireListe() } })}>Archiver</button>}
              </div>
            </div>

            <div className="crm-cdn-resume" style={{ display: 'flex', flexWrap: 'wrap', border: `1px solid ${LIGNE}`, borderRadius: 12, marginBottom: 12, background: '#fff' }}>
              <div style={{ padding: '10px 14px', borderRight: `1px solid ${LIGNE}` }}>
                <div style={{ fontSize: 11, color: MUT, fontWeight: 400 }}>Ouverture</div>
                <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginTop: 4 }}>
                  <input type="date" value={ouv ?? ''} aria-label="Date d'ouverture" style={{ ...inp, width: 136, border: `1px solid ${ouv ? 'rgba(34,34,34,.14)' : AMBRE}` }}
                    onChange={(ev) => void majCountdown(p.projet.id, { ouverture: ev.target.value || null }).then((r) => { if (r.d) { setP(r.d); void relireListe() } else onFlash(false, r.erreur) })} />
                  <span style={{ width: 52, height: 20, borderRadius: 6, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 11, fontWeight: 400, background: '#F9EEF0', color: ACCENT }}>{ouv ? jLabel(auj, ouv) : '?'}</span>
                </div>
              </div>
              <div style={{ padding: '10px 14px', borderRight: `1px solid ${LIGNE}` }}>
                <div style={{ fontSize: 11, color: MUT, fontWeight: 400 }}>Avancement</div>
                <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginTop: 9 }}>
                  <span style={{ width: 120, height: 6, borderRadius: 3, background: '#EDE7DE', overflow: 'hidden' }}><span style={{ display: 'block', height: '100%', width: `${Math.round(100 * c.done / Math.max(1, c.total))}%`, background: VERT }} /></span>
                  <span style={{ fontSize: 14, fontWeight: 400 }}>{c.done} / {c.total}</span>
                </div>
              </div>
              <div style={{ padding: '10px 14px', borderRight: `1px solid ${LIGNE}` }}><div style={{ fontSize: 11, color: MUT, fontWeight: 400 }}>En retard</div><div style={{ fontSize: 18, fontWeight: 400, color: c.late ? ROUGE : '#B8B2A8', marginTop: 3 }}>{c.late}</div></div>
              <div style={{ padding: '10px 14px', borderRight: `1px solid ${LIGNE}` }}><div style={{ fontSize: 11, color: MUT, fontWeight: 400 }}>À dater</div><div style={{ fontSize: 18, fontWeight: 400, color: c.undated ? '#8A5A12' : '#B8B2A8', marginTop: 3 }}>{c.undated}</div></div>
              <div style={{ padding: '10px 14px', flex: '1 1 220px', minWidth: 0 }}><div style={{ fontSize: 11, color: MUT, fontWeight: 400 }}>Prochain point</div>
                <div style={{ fontSize: 13, fontWeight: 400, marginTop: 6, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{prochain ? `${court(prochain.d)} · ${prochain.x.titre}` : '—'}</div></div>
            </div>
            {!ouv && <div style={{ fontSize: 13, color: AMBRE, marginBottom: 10 }}>⚠ Date d'ouverture à poser : les dates des points en découlent.</div>}

            <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', alignItems: 'center', marginBottom: 10 }}>
              {([['tous', 'Tous', c.total], ['avenir', 'À venir', c.avenir], ['retard', 'En retard', c.late], ['dater', 'À dater', c.undated], ['faits', 'Faits', c.done]] as const).map(([k, l, n]) => (
                <button key={k} type="button" style={puce(filtre === k)} onClick={() => setFiltre(k)}>{l} <span style={{ opacity: .75, marginLeft: 3 }}>{n}</span></button>
              ))}
              <span style={{ flex: 1 }} />
              <span style={{ fontSize: 12, color: MUT }}>Ranger par</span>
              {([['ligne', 'Ligne'], ['date', 'Date']] as const).map(([k, l]) => <button key={k} type="button" style={puce(ranger === k)} onClick={() => setRanger(k)}>{l}</button>)}
            </div>
          </>
        )}
        {(p || (estModele && modele)) && (
          <div style={{ display: 'grid', gridTemplateColumns: ptDetail ? 'minmax(0, 1fr) 340px' : 'minmax(0, 1fr)', gap: 14, alignItems: 'start' }} className="crm-cdn-corps">
            <div style={{ background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 12, overflow: 'hidden', minWidth: 0 }}>
              <div style={{ overflowX: 'auto' }}>
                <div style={{ minWidth: estModele ? 760 : 940 }}>
                  {enTete}
                  {tableau()}
                </div>
              </div>
            </div>
            {ptDetail && (
              <DetailPoint key={(estModele ? 'm' : 'p') + ptDetail.id} point={ptDetail} modele={estModele} pieces={piecesDetail}
                events={(p?.events ?? []).filter((e) => e.point === ptDetail.id)} onClose={() => setDetail(null)}
                onMaj={(b) => (estModele ? majModele(ptDetail.id, b as Partial<CdnModelePoint>) : majPoint(ptDetail.id, b as Partial<CdnPoint>))}
                onPieces={() => void relire()} onFlash={onFlash} />
            )}
          </div>
        )}
        {p && !estModele && p.events.length > 0 && (
          <details style={{ marginTop: 14 }}>
            <summary style={{ cursor: 'pointer', fontSize: 12, fontWeight: 400, letterSpacing: '.06em', textTransform: 'uppercase', color: MUT }}>Activité · {p.events.length}</summary>
            <div style={{ background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 12, marginTop: 8 }}>
              {p.events.map((e, i) => (
                <div key={i} style={{ display: 'flex', gap: 10, padding: '7px 12px', borderTop: i ? `1px solid ${LIGNE}` : 'none', fontSize: 12.5 }}>
                  <span style={{ width: 120, flex: '0 0 auto', color: MUT }}>{new Date(e.le.replace(' ', 'T')).toLocaleString('fr-BE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })}</span>
                  <span style={{ width: 150, flex: '0 0 auto', fontWeight: 400, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{e.qui}</span>
                  <span style={{ flex: 1, minWidth: 0 }}>{e.quoi}</span>
                </div>
              ))}
            </div>
          </details>
        )}
      </section>

      {envoi && p && <EnvoiLien p={p} onClose={() => setEnvoi(false)} onFait={(np) => { setP(np); void relireListe() }} onFlash={onFlash} />}
    </div>
  )
}

/* ---------- Détail d'un point : description, sous-tâches, liens, annexes ---------- */
function DetailPoint({ point, modele, pieces, events, onClose, onMaj, onPieces, onFlash }: {
  point: CdnPoint | CdnModelePoint; modele: boolean; pieces: CdnPiece[]; events: { qui: string; quoi: string; le: string }[]
  onClose: () => void; onMaj: (b: Partial<CdnPoint>) => Promise<void> | void; onPieces: () => void; onFlash: (ok: boolean, m: string) => void
}) {
  const [desc, setDesc] = useState(point.description)
  const [note, setNote] = useState(point.note)
  const [sous, setSous] = useState<CdnSous[]>(point.sous)
  const [liens, setLiens] = useState<CdnLien[]>(point.liens)
  const [nouvelle, setNouvelle] = useState('')
  const [lienL, setLienL] = useState(''); const [lienU, setLienU] = useState('')
  const [depot, setDepot] = useState(false)
  const fichier = useRef<HTMLInputElement | null>(null)
  const enregistrerSous = (l: CdnSous[]) => { setSous(l); void onMaj({ sous: l }) }
  const enregistrerLiens = (l: CdnLien[]) => { setLiens(l); void onMaj({ liens: l }) }
  const deposer = async (f: File | null | undefined) => {
    if (!f) return
    setDepot(true)
    const r = await deposerCdnPiece(modele ? 'modele' : 'point', point.id, f)
    setDepot(false)
    if (!r.ok) { onFlash(false, `Annexe non jointe : ${r.erreur}`); return }
    onPieces()
  }
  const champ: React.CSSProperties = { width: '100%', boxSizing: 'border-box', border: '1px solid rgba(34,34,34,.14)', borderRadius: 8, padding: '8px 10px', fontSize: 13, fontFamily: 'inherit', color: '#1C1A17', background: '#fff' }
  const titre: React.CSSProperties = { fontSize: 11, fontWeight: 400, letterSpacing: '.08em', textTransform: 'uppercase', color: MUT, margin: '14px 0 6px' }
  return (
    <aside className="crm-cdn-detail" style={{ background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 12, padding: 14, position: 'sticky', top: 12, maxHeight: 'calc(100vh - 40px)', overflowY: 'auto' }}>
      <div style={{ display: 'flex', alignItems: 'flex-start', gap: 8 }}>
        <div style={{ flex: 1, minWidth: 0 }}>
          <div style={{ marginBottom: 6 }}>{badgeLigne(point.ligne)}</div>
          <div style={{ fontSize: 16, fontWeight: 400, lineHeight: 1.3 }}>{point.titre || 'Nouveau point'}</div>
          {!modele && (point as CdnPoint).faitPar && <div style={{ fontSize: 12, color: VERT, marginTop: 4 }}>✓ Fait par {(point as CdnPoint).faitPar} le {new Date(String((point as CdnPoint).faitLe).replace(' ', 'T')).toLocaleDateString('fr-BE')}</div>}
        </div>
        <button type="button" onClick={onClose} aria-label="Fermer" style={{ width: 28, height: 28, border: 'none', borderRadius: 7, background: '#EDE7DE', cursor: 'pointer' }}>✕</button>
      </div>
      <div style={titre}>Description</div>
      <textarea rows={4} style={{ ...champ, resize: 'vertical' }} value={desc} onChange={(e) => setDesc(e.target.value)} onBlur={() => { if (desc !== point.description) void onMaj({ description: desc }) }} placeholder="Ce qu'il faut faire, auprès de qui…" />
      <div style={titre}>Note de l'équipe</div>
      <input style={champ} value={note} onChange={(e) => setNote(e.target.value)} onBlur={() => { if (note !== point.note) void onMaj({ note }) }} placeholder="—" />
      <div style={{ ...titre, display: 'flex' }}><span style={{ flex: 1 }}>Sous-tâches</span>{!modele && sous.length > 0 && <span>{sous.filter((s) => s.ok).length} / {sous.length}</span>}</div>
      {sous.map((s, i) => (
        <div key={i} style={{ display: 'flex', alignItems: 'flex-start', gap: 8, padding: '6px 0', borderTop: i ? `1px solid ${LIGNE}` : 'none' }}>
          {!modele && <input type="checkbox" checked={!!s.ok} style={{ width: 16, height: 16, accentColor: ACCENT, marginTop: 2 }}
            onChange={() => enregistrerSous(sous.map((x, j) => (j === i ? { ...x, ok: !x.ok, par: !x.ok ? 'Équipe' : undefined } : x)))} title={s.ok && s.par ? `${s.par}${s.le ? ' · ' + new Date(s.le.replace(' ', 'T')).toLocaleDateString('fr-BE') : ''}` : undefined} />}
          <div style={{ flex: 1, minWidth: 0, fontSize: 13 }}>
            <div style={{ textDecoration: s.ok ? 'line-through' : 'none', color: s.ok ? MUT : '#1C1A17' }}>{s.t}</div>
            {s.info && <div style={{ fontSize: 11.5, color: MUT }}>{s.info}</div>}
          </div>
          <button type="button" onClick={() => enregistrerSous(sous.filter((_, j) => j !== i))} title="Retirer" style={{ border: 'none', background: 'none', color: MUT, cursor: 'pointer' }}>✕</button>
        </div>
      ))}
      <div style={{ display: 'flex', gap: 6, marginTop: 4 }}>
        <input style={champ} value={nouvelle} onChange={(e) => setNouvelle(e.target.value)} placeholder="Nouvelle sous-tâche"
          onKeyDown={(e) => { if (e.key === 'Enter' && nouvelle.trim()) { enregistrerSous([...sous, { t: nouvelle.trim(), info: '' }]); setNouvelle('') } }} />
        <button type="button" style={btnG} disabled={!nouvelle.trim()} onClick={() => { enregistrerSous([...sous, { t: nouvelle.trim(), info: '' }]); setNouvelle('') }}>＋</button>
      </div>
      <div style={titre}>Liens</div>
      {liens.map((l, i) => (
        <div key={i} style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '4px 0', fontSize: 13 }}>
          <a href={l.u} target="_blank" rel="noreferrer" style={{ flex: 1, minWidth: 0, color: ACCENT, textDecoration: 'none', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }} title={l.u}>↗ {l.l}</a>
          <button type="button" onClick={() => enregistrerLiens(liens.filter((_, j) => j !== i))} title="Retirer" style={{ border: 'none', background: 'none', color: MUT, cursor: 'pointer' }}>✕</button>
        </div>
      ))}
      <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr auto', gap: 6, marginTop: 4 }}>
        <input style={champ} value={lienL} onChange={(e) => setLienL(e.target.value)} placeholder="Libellé" />
        <input style={champ} value={lienU} onChange={(e) => setLienU(e.target.value)} placeholder="https://…" />
        <button type="button" style={btnG} disabled={!/^https?:\/\//i.test(lienU.trim())} onClick={() => { enregistrerLiens([...liens, { l: lienL.trim() || lienU.trim(), u: lienU.trim() }]); setLienL(''); setLienU('') }}>＋</button>
      </div>
      <div style={titre}>Annexes</div>
      {pieces.map((f) => (
        <div key={f.id} style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '6px 0', borderTop: `1px solid ${LIGNE}`, fontSize: 13 }}>
          <a href={urlCdnPiece(f.id)} target="_blank" rel="noreferrer" style={{ flex: 1, minWidth: 0, color: '#1C1A17', textDecoration: 'none', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }} title="Ouvrir">📄 {f.nom}</a>
          <span style={{ width: 54, flex: '0 0 auto', fontSize: 11.5, color: MUT, textAlign: 'right' }}>{taille(f.taille)}</span>
          {f.modele && !modele
            ? <span style={{ width: 52, flex: '0 0 auto', fontSize: 10.5, color: MUT, textAlign: 'right' }} title="Annexe du modèle : elle se retire dans le modèle">modèle</span>
            : <button type="button" style={{ width: 52, flex: '0 0 auto', border: 'none', background: 'none', color: MUT, cursor: 'pointer', textAlign: 'right' }} title="Retirer l'annexe"
                onClick={() => { if (window.confirm(`Retirer « ${f.nom} » ?`)) void retirerCdnPiece(f.id).then(() => onPieces()) }}>✕</button>}
        </div>
      ))}
      <input ref={fichier} type="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.docx,.xlsx,.pptx" style={{ display: 'none' }} onChange={(e) => { void deposer(e.target.files?.[0]); e.target.value = '' }} />
      <button type="button" style={{ ...btnG, marginTop: 6, width: '100%' }} disabled={depot} onClick={() => fichier.current?.click()} title="PDF, photo, Word, Excel ou PowerPoint — 8 Mo au plus">{depot ? 'Envoi…' : '＋ Joindre une annexe'}</button>
      {events.length > 0 && (
        <>
          <div style={titre}>Journal</div>
          {events.slice(0, 8).map((e, i) => <div key={i} style={{ fontSize: 12, color: SEC, padding: '3px 0' }}>{new Date(e.le.replace(' ', 'T')).toLocaleDateString('fr-BE')} · {e.qui} {e.quoi}</div>)}
        </>
      )}
    </aside>
  )
}

/* ---------- Accès de l'app : adresse + PIN, envoi, appareils connectés ---------- */
function EnvoiLien({ p, onClose, onFait, onFlash }: { p: CdnProjet; onClose: () => void; onFait: (np: CdnProjet) => void; onFlash: (ok: boolean, m: string) => void }) {
  const [email, setEmail] = useState('')
  const [parMail, setParMail] = useState(true)
  const [parSms, setParSms] = useState(true)
  const [busy, setBusy] = useState(false)
  useEffect(() => {
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); onClose() } }
    window.addEventListener('keydown', k, true)
    return () => window.removeEventListener('keydown', k, true)
  }, [onClose])
  const relire = () => void lireCountdown(p.projet.id).then((r) => { if (r.d) onFait(r.d) })
  const envoyer = async () => {
    setBusy(true)
    const r = await envoyerAccesApp(p.projet.id, { email: email.trim() || undefined, mail: parMail, sms: parSms })
    setBusy(false)
    if (!r.d) { onFlash(false, `Accès non envoyé : ${r.erreur}`); return }
    onFait(r.d)
    const bits: string[] = []
    if (r.d.mail) bits.push(r.d.mail === 'ok' ? 'e-mail parti' : `e-mail non parti (${r.d.mail})`)
    if (r.d.sms) bits.push(r.d.sms === 'ok' ? 'SMS parti' : `SMS non parti (${r.d.sms})`)
    if (r.d.avertissement) bits.push(r.d.avertissement)
    const ok = (!r.d.mail || r.d.mail === 'ok') && (!r.d.sms || r.d.sms === 'ok')
    onFlash(ok, `Accès de l'app — ${bits.join(' · ') || 'rien envoyé'}`)
    if (ok) onClose()
  }
  const nouveau = async () => {
    if (!window.confirm(`Donner un nouveau code PIN à « ${p.projet.nom} » ? L'ancien ne marchera plus et les ${p.acces.length || ''} appareil(s) connecté(s) devront saisir le nouveau.`)) return
    const r = await nouveauPinApp(p.projet.id)
    if (r.d) { onFait(r.d); onFlash(true, `Nouveau PIN : ${r.d.pin.slice(0, 3)} ${r.d.pin.slice(3)}`) } else onFlash(false, r.erreur)
  }
  const pin = p.pin ? `${p.pin.slice(0, 3)} ${p.pin.slice(3)}` : '—'
  const copier = (t: string, m: string) => void navigator.clipboard?.writeText(t).then(() => onFlash(true, m))
  const ligne: React.CSSProperties = { display: 'flex', alignItems: 'center', gap: 10, padding: '10px 12px', borderTop: `1px solid ${LIGNE}`, fontSize: 13 }
  const lien: React.CSSProperties = { border: 'none', background: 'none', color: ACCENT, cursor: 'pointer', fontFamily: 'inherit', fontSize: 12.5, padding: 0, flex: '0 0 auto' }
  return (
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex: 250, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16 }}>
      <div onClick={onClose} style={{ position: 'fixed', inset: 0, background: 'rgba(0,0,0,.42)' }} />
      <div className="crm-modal-card" style={{ position: 'relative', width: 'min(520px, 96vw)', background: '#fff', borderRadius: 12, padding: 20, boxShadow: '0 30px 60px -20px rgba(0,0,0,.4)', maxHeight: '92vh', overflowY: 'auto' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 14 }}>
          <div style={{ flex: 1, fontSize: 17, fontWeight: 400 }} title="Une seule adresse pour tous les franchisés : c'est le code PIN qui ouvre ce dossier">L'app de {p.projet.prospect}</div>
          <button type="button" onClick={onClose} aria-label="Fermer" style={{ width: 30, height: 30, border: 'none', borderRadius: 8, background: '#EDE7DE', cursor: 'pointer' }}>✕</button>
        </div>
        <div style={{ border: `1px solid ${LIGNE}`, borderRadius: 12, overflow: 'hidden' }}>
          <div style={{ ...ligne, borderTop: 'none' }}>
            <span style={{ width: 70, flex: '0 0 auto', color: MUT }}>Adresse</span>
            <span style={{ flex: 1, minWidth: 0, wordBreak: 'break-all' }}>{p.appUrl}</span>
            <button type="button" style={lien} onClick={() => copier(p.appUrl, 'Adresse copiée')}>Copier</button>
          </div>
          <div style={ligne}>
            <span style={{ width: 70, flex: '0 0 auto', color: MUT }}>Code PIN</span>
            <span style={{ flex: 1, fontSize: 22, fontWeight: 700, letterSpacing: '.14em', fontVariantNumeric: 'tabular-nums' }}>{pin}</span>
            <button type="button" style={lien} onClick={() => copier(p.pin, 'PIN copié')}>Copier</button>
            <button type="button" style={{ ...lien, color: SEC }} onClick={() => void nouveau()} title={p.pinLe ? `PIN donné le ${new Date(p.pinLe.replace(' ', 'T')).toLocaleDateString('fr-BE')}` : undefined}>↻ Nouveau PIN</button>
          </div>
        </div>
        <div style={{ fontSize: 11, fontWeight: 400, letterSpacing: '.08em', textTransform: 'uppercase', color: MUT, margin: '16px 0 6px' }}>Envoyer au franchisé</div>
        <label style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 13, cursor: 'pointer', marginBottom: 6 }}>
          <input type="checkbox" checked={parMail} onChange={(e) => setParMail(e.target.checked)} style={{ width: 16, height: 16, accentColor: ACCENT }} />Par e-mail
        </label>
        {parMail && <input value={email} onChange={(e) => setEmail(e.target.value)} placeholder="L'e-mail de sa fiche"
          style={{ width: '100%', boxSizing: 'border-box', border: '1px solid rgba(34,34,34,.14)', borderRadius: 10, padding: '9px 12px', fontSize: 14, fontFamily: 'inherit', marginBottom: 8 }} />}
        <label style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 13, cursor: 'pointer' }}>
          <input type="checkbox" checked={parSms} onChange={(e) => setParSms(e.target.checked)} style={{ width: 16, height: 16, accentColor: ACCENT }} />Par SMS (mobile de sa fiche)
        </label>
        <div style={{ fontSize: 11, fontWeight: 400, letterSpacing: '.08em', textTransform: 'uppercase', color: MUT, margin: '16px 0 6px' }}>Appareils connectés · {p.acces.length}</div>
        {p.acces.length === 0 && <div style={{ fontSize: 12.5, color: MUT }}>Aucun.</div>}
        {p.acces.map((a) => (
          <div key={a.id} style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '7px 0', borderTop: `1px solid ${LIGNE}`, fontSize: 12.5 }}>
            <span style={{ width: 120, flex: '0 0 auto', fontWeight: 400 }}>{a.appareil || 'Navigateur'}</span>
            <span style={{ flex: 1, minWidth: 0, color: MUT }}>vu le {new Date(a.vu.replace(' ', 'T')).toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit', year: 'numeric' })}</span>
            <button type="button" style={{ ...lien, color: ROUGE }} onClick={() => { if (window.confirm('Déconnecter cet appareil ? Il devra ressaisir le PIN.')) void deconnecterAppareil(a.id).then(relire) }}>Déconnecter</button>
          </div>
        ))}
        <div style={{ display: 'flex', gap: 8, marginTop: 16 }}>
          <button type="button" disabled={busy || (!parMail && !parSms)} style={{ ...btnP, flex: 1, padding: '11px 16px', opacity: busy || (!parMail && !parSms) ? .5 : 1 }} onClick={() => void envoyer()}>
            {busy ? 'Envoi…' : `Envoyer l'adresse et le PIN`}
          </button>
        </div>
      </div>
    </div>
  )
}
