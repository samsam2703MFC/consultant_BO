/**
 * Exploitation → Manuel opératoire (client, 4 nov. 2026 : « rajouter dans le CRM le
 * module Manuel opératoire qui reprend les SOP opérationnelles, avec édition ; l'output
 * sera sur une application tablette ; renvoyer du manuel vers les formations et le guide
 * de formation » ; trois maquettes — Classeur, Pas à pas, Ma journée —, « combine les 3,
 * édition dans le CRM »).
 *
 * Trois onglets :
 * - « Par partie » (Classeur) : les quatre parties en puces, le sommaire (chapitres →
 *   procédures) au milieu, l'éditeur à droite — objectif, étapes en cartes (photo,
 *   consigne, point critique, durée, formation de l'étape, vidéo), formations liées
 *   (« Guide › » = la fiche du Cockpit), publication sur les tablettes.
 * - « Par poste et moment » (Ma journée) : la matrice procédure × poste, rangée par
 *   moment de la journée ; un clic sur un rond pose / retire le poste.
 * - « Tablettes » : un magasin = un code PIN ; appareils connectés, procédures faites
 *   aujourd'hui, nouveau PIN.
 * Le brouillon s'enregistre tout seul ; la tablette ne lit que la version PUBLIÉE.
 * Serveur : lib/manuel.php (routes /manuel*, tablette /mo/*).
 */
import { useEffect, useMemo, useRef, useState } from 'react'
import {
  creerChapitreMo, creerMagasinMo, creerProcedureMo, deconnecterAppareilMo, deposerMediaMo, dupliquerProcedureMo, importTfbuddyMo,
  lireBoutiquesMo, lireManuel, majChapitreMo, majMagasinMo, majProcedureMo, nouveauPinMo, publierProcedureMo, reduirePhoto,
  retirerProcedureMo, supprimerChapitreMo, supprimerProcedureMo, urlMediaMo,
  type MoChapitre, type MoEditable, type MoEtape, type MoMagasin, type MoProcedure, type MoVue,
} from './api'

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const AMBRE = '#A0610A'
const BLEU = '#2457A6'
const MUT = '#7A736A'
const SEC = '#5C5852'
const FILET = '#E6E0D8'
const LIGNE = '#EDE7DE'

export type OngletManuel = 'partie' | 'postes' | 'tablettes'
const PARTIES = ['preouverture', 'ouverture', 'operationnel', 'formation']

const btnG: React.CSSProperties = { border: '0.5px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '7px 13px', fontSize: 13, fontWeight: 500, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap', display: 'inline-flex', alignItems: 'center', gap: 6 }
const btnP: React.CSSProperties = { ...btnG, background: ACCENT, color: '#fff' }
const btnS: React.CSSProperties = { ...btnG, padding: '4px 9px', fontSize: 12, borderRadius: 8 }
const puce = (on: boolean): React.CSSProperties => ({ border: '0.5px solid transparent', background: on ? ACCENT : '#EDE7DE', color: on ? '#fff' : '#1C1A17', borderRadius: 8, padding: '5px 10px', fontSize: 12.5, fontWeight: 500, cursor: 'pointer', fontFamily: 'inherit', display: 'inline-flex', alignItems: 'center', gap: 6 })
const compte = (on: boolean): React.CSSProperties => ({ background: on ? 'rgba(255,255,255,.22)' : '#fff', color: on ? '#fff' : '#1C1A17', borderRadius: 4, padding: '0 5px', fontSize: 11, fontWeight: 600 })
const champ: React.CSSProperties = { width: '100%', boxSizing: 'border-box', border: `1px solid ${FILET}`, borderRadius: 8, padding: '6px 9px', fontSize: 13, fontFamily: 'inherit', color: '#1C1A17', background: '#fff', outline: 'none' }
const lbl: React.CSSProperties = { fontSize: 11, color: MUT, marginBottom: 4, fontWeight: 500 }
const titreSec: React.CSSProperties = { fontSize: 10.5, fontWeight: 600, letterSpacing: '.12em', textTransform: 'uppercase', color: MUT, margin: 0 }
const carte: React.CSSProperties = { border: `1px solid ${FILET}`, borderRadius: 12, background: '#fff' }
const badge = (bg: string, fg: string, w?: number): React.CSSProperties => ({ display: 'inline-flex', alignItems: 'center', justifyContent: 'center', height: 20, borderRadius: 999, fontSize: 11, fontWeight: 600, padding: '0 6px', background: bg, color: fg, flex: '0 0 auto', width: w, boxSizing: 'border-box', whiteSpace: 'nowrap' })

const heureCourte = (iso?: string | null) => (iso ? iso.slice(11, 16) : '')
const dateCourte = (iso?: string | null) => (iso ? new Date(iso.replace(' ', 'T')).toLocaleDateString('fr-BE', { day: 'numeric', month: 'short', year: 'numeric' }) : '')
const sansAccent = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const etapeVide = (): MoEtape => ({ titre: '', t: '', crit: '', duree: null, fo: '', media: null, video: '' })

/** L'état de diffusion d'une procédure, dans sa colonne fixe. */
function Etat({ p, w = 86 }: { p: MoProcedure; w?: number }) {
  if (p.publie && p.modifie) return <span style={badge('#FBEFD9', AMBRE, w)} title={`Publiée en v${p.version} ; le brouillon a changé depuis — « Publier » pour l'envoyer aux tablettes`}>Modifié</span>
  if (p.publie) return <span style={badge('#E8F3EA', VERT, w)} title={`Publiée le ${dateCourte(p.publieLe)}${p.publiePar ? ' par ' + p.publiePar : ''}`}>Publié v{p.version}</span>
  return <span style={badge('#EDE7DE', SEC, w)} title="Brouillon : pas encore sur les tablettes">Brouillon</span>
}

export default function VueManuel({ onglet, onOnglet, procInitiale, onProc, onFlash }: {
  onglet: OngletManuel; onOnglet: (o: OngletManuel) => void
  procInitiale: number | null; onProc: (id: number | null) => void
  onFlash: (ok: boolean, msg: string) => void
}) {
  const [vue, setVue] = useState<MoVue | null>(null)
  const [erreur, setErreur] = useState('')
  const [partie, setPartie] = useState('operationnel')
  const [cherche, setCherche] = useState('')
  const [selId, setSelId] = useState<number | null>(procInitiale)
  const [proc, setProc] = useState<MoProcedure | null>(null)
  const [etatSave, setEtatSave] = useState<'' | 'attente' | 'ok' | 'erreur'>('')
  const [apercu, setApercu] = useState<number | null>(null)
  const [chapEdit, setChapEdit] = useState<MoChapitre | 'nouveau' | null>(null)
  const [occupe, setOccupe] = useState('')
  const sale = useRef<MoEditable>({})
  const minuteur = useRef<number | undefined>(undefined)
  const procRef = useRef<MoProcedure | null>(null)
  procRef.current = proc

  const relire = async () => {
    const r = await lireManuel()
    if (r.d) { setVue(r.d); setErreur('') } else setErreur(r.erreur)
    return r.d
  }
  useEffect(() => { relire() }, [])

  // La procédure ouverte : choisie dans l'adresse, sinon la première de la partie.
  useEffect(() => {
    if (!vue) return
    const p = selId != null ? vue.procedures.find((x) => x.id === selId) : null
    if (p) { if (proc?.id !== p.id) { setProc(p); setPartie(p.partie) } }
    else if (selId != null) setSelId(null)
  }, [vue, selId])
  useEffect(() => { onProc(selId) }, [selId])

  /** Remplace une procédure dans la liste (réponse du serveur). */
  const remplacer = (p: MoProcedure) => setVue((v) => (v ? { ...v, procedures: v.procedures.map((x) => (x.id === p.id ? p : x)) } : v))

  async function flush(): Promise<boolean> {
    window.clearTimeout(minuteur.current)
    const b = sale.current
    const id = procRef.current?.id
    if (!id || !Object.keys(b).length) return true
    sale.current = {}
    setEtatSave('attente')
    const r = await majProcedureMo(id, b)
    if (!r.d) {
      setEtatSave('erreur')
      onFlash(false, r.erreur || 'Enregistrement impossible.')
      if ('code' in b) { const v = await relire(); const p = v?.procedures.find((x) => x.id === id); if (p) setProc((x) => (x && x.id === id ? { ...x, code: p.code } : x)) }
      return false
    }
    const s = r.d.procedure
    remplacer(s)
    setProc((x) => (x && x.id === s.id ? { ...x, version: s.version, publie: s.publie, modifie: s.modifie, publieLe: s.publieLe, publiePar: s.publiePar, majLe: s.majLe, majPar: s.majPar, chapitre: s.chapitre } : x))
    setEtatSave('ok')
    return true
  }
  /** Une saisie dans l'éditeur : à l'écran tout de suite, au serveur 0,7 s après la dernière frappe. */
  function changer(b: MoEditable) {
    setProc((x) => (x ? { ...x, ...b } : x))
    sale.current = { ...sale.current, ...b }
    setEtatSave('attente')
    window.clearTimeout(minuteur.current)
    minuteur.current = window.setTimeout(() => { flush() }, 700)
  }
  /** Une modification venue d'une autre vue (matrice des postes) : la procédure ouverte passe par l'éditeur. */
  async function majProc(id: number, b: MoEditable) {
    if (proc?.id === id) { changer(b); return }
    const r = await majProcedureMo(id, b)
    if (r.d) remplacer(r.d.procedure); else onFlash(false, r.erreur)
  }
  async function ouvrir(id: number | null) {
    if (id === selId) return
    await flush()
    setProc(null)
    setSelId(id)
    setEtatSave('')
  }
  useEffect(() => () => { window.clearTimeout(minuteur.current); if (Object.keys(sale.current).length && procRef.current) majProcedureMo(procRef.current.id, sale.current) }, [])

  async function nouvelle(chapitreId: number | null) {
    await flush()
    setOccupe('nouvelle')
    const r = await creerProcedureMo({ titre: 'Nouvelle procédure', partie, chapitreId })
    setOccupe('')
    if (!r.d) { onFlash(false, r.erreur); return }
    const p = r.d.procedure
    setVue((v) => (v ? { ...v, procedures: [...v.procedures, p] } : v))
    setProc(p); setSelId(p.id); onOnglet('partie')
  }
  async function publier() {
    if (!proc) return
    if (!(await flush())) return
    setOccupe('publier')
    const r = await publierProcedureMo(proc.id)
    setOccupe('')
    if (!r.d) { onFlash(false, r.erreur); return }
    remplacer(r.d.procedure); setProc(r.d.procedure)
    onFlash(true, `« ${r.d.procedure.titre} » publiée en v${r.d.procedure.version} sur les tablettes.`)
  }
  async function retirer() {
    if (!proc || !window.confirm(`Retirer « ${proc.titre} » des tablettes ? Le brouillon reste ici.`)) return
    await flush()
    const r = await retirerProcedureMo(proc.id)
    if (!r.d) { onFlash(false, r.erreur); return }
    remplacer(r.d.procedure); setProc(r.d.procedure)
  }
  async function dupliquer() {
    if (!proc) return
    await flush()
    const r = await dupliquerProcedureMo(proc.id)
    if (!r.d) { onFlash(false, r.erreur); return }
    const p = r.d.procedure
    setVue((v) => (v ? { ...v, procedures: [...v.procedures, p] } : v))
    setProc(p); setSelId(p.id)
  }
  async function supprimer() {
    if (!proc || !window.confirm(`Supprimer « ${proc.code} · ${proc.titre} » ? ${proc.publie ? 'Elle disparaît aussi des tablettes. ' : ''}C'est définitif.`)) return
    window.clearTimeout(minuteur.current); sale.current = {}
    const r = await supprimerProcedureMo(proc.id)
    if (!r.d) { onFlash(false, r.erreur); return }
    setVue((v) => (v ? { ...v, procedures: v.procedures.filter((x) => x.id !== proc.id) } : v))
    setProc(null); setSelId(null)
  }
  async function reprendreTfb() {
    setOccupe('tfb')
    const r = await importTfbuddyMo()
    setOccupe('')
    if (!r.d) { onFlash(false, r.erreur); return }
    await relire()
    onFlash(true, r.d.reprises.length ? `${r.d.reprises.length} procédure(s) reprise(s) de TF Buddy, en brouillon.` : `Rien de nouveau dans TF Buddy (${r.d.deja} déjà reprise(s)).`)
  }

  const procs = useMemo(() => (vue ? vue.procedures.map((p) => (proc && p.id === proc.id ? { ...p, ...proc } : p)) : []), [vue, proc])
  if (erreur && !vue) return <div style={{ padding: 24 }}><p style={{ color: ACCENT }}>⚠ Le manuel n'a pas pu être lu : {erreur}</p><button style={btnG} onClick={relire}>↻ Réessayer</button></div>
  if (!vue) return <div style={{ padding: 24, color: MUT }}>Lecture du manuel…</div>

  const guide = (code: string) => `${vue.guide}?tablette=1#/manuel/formation/${code}`
  const nbPartie = (pt: string) => procs.filter((p) => p.partie === pt).length

  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 12, minHeight: 'calc(100vh - 60px)' }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
        <h2 style={{ margin: 0, fontSize: 22, fontWeight: 600, letterSpacing: '-.01em' }}>Manuel opératoire</h2>
        <div style={{ display: 'flex', gap: 4, background: '#EDE7DE', borderRadius: 8, padding: 3, marginLeft: 8 }}>
          {([['partie', 'Par partie'], ['postes', 'Par poste et moment'], ['tablettes', 'Tablettes']] as [OngletManuel, string][]).map(([k, l]) => (
            <button key={k} onClick={() => onOnglet(k)} style={{ border: 'none', borderRadius: 7, padding: '5px 12px', fontSize: 12.5, fontWeight: 500, cursor: 'pointer', fontFamily: 'inherit', background: onglet === k ? '#fff' : 'transparent', color: '#1C1A17', boxShadow: onglet === k ? '0 1px 2px rgba(0,0,0,.08)' : 'none' }}>{l}</button>
          ))}
        </div>
        <span style={{ flex: 1 }} />
        <button style={btnG} onClick={reprendreTfb} disabled={occupe === 'tfb'}
          title={`Reprendre en brouillon les procédures opérationnelles du panel TF Buddy (lues par le Cockpit) — une procédure déjà reprise ne l'est pas deux fois${vue.tfbuddy.fait ? ` · dernière reprise le ${dateCourte(vue.tfbuddy.fait)}` : ''}`}>
          {occupe === 'tfb' ? 'Lecture de TF Buddy…' : `↻ TF Buddy${vue.tfbuddy.repris ? ` · ${vue.tfbuddy.repris} reprises` : ''}`}
        </button>
        <button style={btnP} onClick={() => nouvelle(null)} disabled={occupe === 'nouvelle'}>＋ Nouvelle procédure</button>
      </div>
      {vue.formationsErreur && <div style={{ fontSize: 12.5, color: AMBRE }}>⚠ Formations du Cockpit illisibles ({vue.formationsErreur}) : les codes restent, sans leur nom.</div>}

      {onglet === 'partie' && (
        <div style={{ display: 'flex', flexDirection: 'column', gap: 10, flex: 1, minHeight: 0 }}>
          <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
            {PARTIES.map((pt) => <button key={pt} style={puce(partie === pt)} onClick={() => setPartie(pt)}>{vue.parties[pt]}<span style={compte(partie === pt)}>{nbPartie(pt)}</span></button>)}
          </div>
          <div style={{ display: 'flex', gap: 0, border: `1px solid ${FILET}`, borderRadius: 12, background: '#fff', flex: 1, minHeight: 600, overflow: 'hidden' }} className="crm-mo-cols">
            <Sommaire vue={vue} procs={procs} partie={partie} cherche={cherche} onCherche={setCherche} selId={selId} onOuvrir={ouvrir}
              onNouvelle={nouvelle} onChapitre={(c) => setChapEdit(c)} />
            <div style={{ flex: 1, minWidth: 0, padding: '18px 22px', overflow: 'auto' }}>
              {proc ? (
                <Editeur vue={vue} p={proc} etatSave={etatSave} occupe={occupe} guide={guide} faits={vue.faits[String(proc.id)] ?? []}
                  onChanger={changer} onPublier={publier} onRetirer={retirer} onDupliquer={dupliquer} onSupprimer={supprimer}
                  onApercu={async () => { await flush(); setApercu(proc.id) }} onFlash={onFlash} />
              ) : (
                <div style={{ color: MUT, fontSize: 13.5, padding: 20 }}>
                  {procs.filter((p) => p.partie === partie).length ? 'Aucune procédure ouverte.' : `Aucune procédure en ${vue.parties[partie]}.`}
                </div>
              )}
            </div>
          </div>
        </div>
      )}

      {onglet === 'postes' && (
        <MatricePostes vue={vue} procs={procs} selId={selId} onSel={(id) => ouvrir(id)} onMaj={majProc}
          onEditeur={(id) => { ouvrir(id).then(() => onOnglet('partie')) }} guide={guide} />
      )}

      {onglet === 'tablettes' && <Tablettes vue={vue} onVue={setVue} onFlash={onFlash} />}

      {apercu != null && <Apercu id={apercu} onFermer={() => setApercu(null)} />}
      {chapEdit && (
        <EditChapitre vue={vue} c={chapEdit === 'nouveau' ? null : chapEdit} partie={partie}
          onFermer={() => setChapEdit(null)} onFait={async () => { setChapEdit(null); await relire() }} onFlash={onFlash} />
      )}
    </div>
  )
}

/* ------------------------------------------------------------------ sommaire */

function Sommaire({ vue, procs, partie, cherche, onCherche, selId, onOuvrir, onNouvelle, onChapitre }: {
  vue: MoVue; procs: MoProcedure[]; partie: string; cherche: string; onCherche: (s: string) => void; selId: number | null
  onOuvrir: (id: number) => void; onNouvelle: (chap: number | null) => void; onChapitre: (c: MoChapitre | 'nouveau') => void
}) {
  const q = sansAccent(cherche.trim())
  const garde = (p: MoProcedure) => (q ? sansAccent(`${p.code} ${p.titre} ${p.objectif}`).includes(q) : p.partie === partie)
  const chaps = vue.chapitres.filter((c) => q || c.partie === partie)
  const sansChap = procs.filter((p) => garde(p) && (p.chapitreId == null || !vue.chapitres.some((c) => c.id === p.chapitreId)))
  const ligne = (p: MoProcedure) => (
    <button key={p.id} onClick={() => onOuvrir(p.id)}
      style={{ display: 'flex', alignItems: 'center', gap: 8, width: '100%', border: 'none', background: p.id === selId ? '#F6EDEE' : 'transparent', borderRadius: 8, padding: '7px 8px', cursor: 'pointer', fontFamily: 'inherit', textAlign: 'left', color: '#1C1A17' }}>
      <span style={{ width: 52, flex: '0 0 52px', fontSize: 11.5, fontWeight: 600, color: MUT, fontVariantNumeric: 'tabular-nums' }}>{p.code}</span>
      <span style={{ flex: 1, minWidth: 0, fontSize: 13, fontWeight: p.id === selId ? 600 : 500, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{p.titre || 'Sans titre'}</span>
      <Etat p={p} w={74} />
    </button>
  )
  return (
    <div style={{ width: 320, flex: '0 0 320px', borderRight: `1px solid ${FILET}`, padding: 12, overflow: 'auto', boxSizing: 'border-box' }} className="crm-mo-som">
      <input value={cherche} onChange={(e) => onCherche(e.target.value)} placeholder="Chercher une procédure…" style={{ ...champ, marginBottom: 4 }} />
      {chaps.map((c) => {
        const l = procs.filter((p) => p.chapitreId === c.id && garde(p))
        if (q && !l.length) return null
        return (
          <div key={c.id}>
            <div style={{ display: 'flex', alignItems: 'center', gap: 6, padding: '12px 8px 4px' }}>
              <span style={{ ...titreSec, flex: 1 }} title={c.description}>{c.nom}{q ? ` · ${vue.parties[c.partie]}` : ''}</span>
              <button onClick={() => onChapitre(c)} title="Modifier le chapitre (nom, partie, formations du chapitre)" style={{ border: 'none', background: 'transparent', color: MUT, cursor: 'pointer', fontSize: 12, padding: '0 3px' }}>✎</button>
              <button onClick={() => onNouvelle(c.id)} title="Nouvelle procédure dans ce chapitre" style={{ border: 'none', background: 'transparent', color: ACCENT, cursor: 'pointer', fontSize: 14, padding: '0 3px' }}>＋</button>
            </div>
            {l.map(ligne)}
          </div>
        )
      })}
      {sansChap.length > 0 && (
        <div>
          <div style={{ ...titreSec, padding: '12px 8px 4px' }}>Sans chapitre</div>
          {sansChap.map(ligne)}
        </div>
      )}
      {!q && <button onClick={() => onChapitre('nouveau')} style={{ ...btnS, marginTop: 12 }}>＋ Chapitre</button>}
    </div>
  )
}

/* ------------------------------------------------------------------ éditeur */

function Editeur({ vue, p, etatSave, occupe, guide, faits, onChanger, onPublier, onRetirer, onDupliquer, onSupprimer, onApercu, onFlash }: {
  vue: MoVue; p: MoProcedure; etatSave: string; occupe: string; guide: (c: string) => string
  faits: { magasin: string; fin: string; signe: string; poste: string }[]
  onChanger: (b: MoEditable) => void; onPublier: () => void; onRetirer: () => void; onDupliquer: () => void; onSupprimer: () => void
  onApercu: () => void; onFlash: (ok: boolean, msg: string) => void
}) {
  const [plus, setPlus] = useState(false)
  const [charge, setCharge] = useState<number | null>(null)
  const chap = vue.chapitres.find((c) => c.id === p.chapitreId)
  const codesFo = Object.keys(vue.formations).sort((a, b) => Number(a.slice(3)) - Number(b.slice(3)))
  const suggerees = (chap?.formations ?? []).filter((c) => !p.formations.includes(c))
  const nomFo = (c: string) => vue.formations[c]?.nom ?? c
  const majEtape = (i: number, b: Partial<MoEtape>) => onChanger({ etapes: p.etapes.map((e, k) => (k === i ? { ...e, ...b } : e)) })
  const deplacer = (i: number, d: number) => {
    const j = i + d
    if (j < 0 || j >= p.etapes.length) return
    const l = [...p.etapes]; [l[i], l[j]] = [l[j], l[i]]
    onChanger({ etapes: l })
  }
  async function photo(i: number, f: File | undefined) {
    if (!f) return
    setCharge(i)
    try {
      const data = await reduirePhoto(f, 1400)
      const r = await deposerMediaMo(p.id, data, f.name)
      if (r.d) majEtape(i, { media: r.d.id }); else onFlash(false, r.erreur)
    } catch { onFlash(false, 'Image illisible — essayez une photo JPEG ou PNG.') } finally { setCharge(null) }
  }
  const dureeTotale = p.etapes.reduce((n, e) => n + (e.duree ?? 0), 0)
  const foEtapes = p.etapes.map((e, i) => ({ fo: e.fo, i })).filter((x) => x.fo && !p.formations.includes(x.fo))

  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
        <input value={p.code} onChange={(e) => onChanger({ code: e.target.value.toUpperCase() })} title="Code de la procédure (AC-01, SOP-12…)"
          style={{ ...champ, width: 84, fontWeight: 600, color: BLEU, background: '#EEF2FA', border: '1px solid transparent', textAlign: 'center' }} />
        <input value={p.titre} onChange={(e) => onChanger({ titre: e.target.value })} placeholder="Titre de la procédure"
          style={{ ...champ, flex: '1 1 260px', fontSize: 20, fontWeight: 600, border: '1px solid transparent', padding: '4px 6px' }} />
        <Etat p={p} />
        <span style={{ fontSize: 11.5, color: etatSave === 'erreur' ? ACCENT : MUT, width: 92 }}>
          {etatSave === 'attente' ? 'Enregistrement…' : etatSave === 'erreur' ? '⚠ non enregistré' : etatSave === 'ok' ? '✓ Enregistré' : ''}
        </span>
        <button style={btnG} onClick={onApercu}>Aperçu tablette</button>
        <button style={btnP} onClick={onPublier} disabled={occupe === 'publier' || (p.publie && !p.modifie)}
          title={p.publie && !p.modifie ? 'La version publiée est à jour' : 'Envoyer cette version aux tablettes des magasins'}>
          {occupe === 'publier' ? 'Publication…' : p.publie && !p.modifie ? `✓ v${p.version} sur les tablettes` : `Publier la v${p.version + 1}`}
        </button>
        <div style={{ position: 'relative' }}>
          <button style={btnG} onClick={() => setPlus((v) => !v)} aria-label="Plus">•••</button>
          {plus && (
            <div style={{ position: 'absolute', right: 0, top: 36, zIndex: 20, ...carte, boxShadow: '0 8px 24px rgba(0,0,0,.12)', padding: 6, minWidth: 210 }} onMouseLeave={() => setPlus(false)}>
              {[['Dupliquer', onDupliquer, true], ['Retirer des tablettes', onRetirer, p.publie], ['Supprimer', onSupprimer, true]].map(([l, f, ok]) => ok ? (
                <button key={l as string} onClick={() => { setPlus(false); (f as () => void)() }}
                  style={{ display: 'block', width: '100%', textAlign: 'left', border: 'none', background: 'transparent', padding: '7px 10px', borderRadius: 8, cursor: 'pointer', fontFamily: 'inherit', fontSize: 13, color: l === 'Supprimer' ? ACCENT : '#1C1A17' }}>{l as string}</button>
              ) : null)}
            </div>
          )}
        </div>
      </div>

      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 10 }}>
        <div><div style={lbl}>Partie</div>
          <select value={p.partie} onChange={(e) => onChanger({ partie: e.target.value, chapitreId: vue.chapitres.find((c) => c.partie === e.target.value)?.id ?? null })} style={champ}>
            {PARTIES.map((pt) => <option key={pt} value={pt}>{vue.parties[pt]}</option>)}
          </select></div>
        <div><div style={lbl}>Chapitre</div>
          <select value={p.chapitreId ?? ''} onChange={(e) => onChanger({ chapitreId: e.target.value ? Number(e.target.value) : null })} style={champ}>
            <option value="">Sans chapitre</option>
            {vue.chapitres.filter((c) => c.partie === p.partie).map((c) => <option key={c.id} value={c.id}>{c.nom}</option>)}
          </select></div>
        <div><div style={lbl}>Moment</div>
          <select value={p.moment} onChange={(e) => onChanger({ moment: e.target.value })} style={champ}>
            <option value="">—</option>
            {Object.entries(vue.moments).map(([k, l]) => <option key={k} value={k}>{l}</option>)}
          </select></div>
        <div><div style={lbl}>Heure</div><input type="time" value={p.heure} onChange={(e) => onChanger({ heure: e.target.value })} style={champ} /></div>
        <div><div style={lbl} title={dureeTotale ? `Somme des étapes : ${dureeTotale} min` : undefined}>Durée (min)</div>
          <input type="number" min={0} value={p.duree ?? ''} placeholder={dureeTotale ? String(dureeTotale) : ''} onChange={(e) => onChanger({ duree: e.target.value ? Number(e.target.value) : null })} style={champ} /></div>
        <div><div style={lbl}>Qui (rôle)</div><input value={p.qui} onChange={(e) => onChanger({ qui: e.target.value })} placeholder="Vendeur d'ouverture" style={champ} /></div>
        <div><div style={lbl} title="Le rôle qui signe la fin de la procédure sur la tablette">Signée par</div><input value={p.signePar} onChange={(e) => onChanger({ signePar: e.target.value })} placeholder="Le responsable" style={champ} /></div>
      </div>
      <div style={{ display: 'flex', gap: 6, alignItems: 'center', flexWrap: 'wrap' }}>
        <span style={{ ...lbl, marginBottom: 0, marginRight: 4 }} title="Les postes qui voient cette procédure dans « Ma journée » sur la tablette">Postes</span>
        {Object.entries(vue.postes).map(([k, l]) => {
          const on = p.postes.includes(k)
          return <button key={k} style={puce(on)} onClick={() => onChanger({ postes: on ? p.postes.filter((x) => x !== k) : [...p.postes, k] })}>{l}</button>
        })}
      </div>

      <div style={{ display: 'flex', gap: 18, alignItems: 'flex-start', flexWrap: 'wrap' }}>
        <div style={{ flex: '1 1 440px', minWidth: 0, display: 'flex', flexDirection: 'column', gap: 12 }}>
          <div><div style={lbl}>Objectif</div>
            <textarea value={p.objectif} onChange={(e) => onChanger({ objectif: e.target.value })} rows={2} style={{ ...champ, resize: 'vertical', lineHeight: 1.45 }} /></div>
          <div style={{ display: 'flex', alignItems: 'center' }}>
            <span style={titreSec}>Étapes · {p.etapes.length}{dureeTotale ? ` · ${dureeTotale} min` : ''}</span>
            <span style={{ flex: 1 }} />
            <button style={btnS} onClick={() => onChanger({ etapes: [...p.etapes, etapeVide()] })}>＋ Étape</button>
          </div>
          {p.etapes.map((e, i) => (
            <div key={i} style={{ ...carte, padding: 12, display: 'flex', gap: 12, borderColor: e.crit ? '#EBC98F' : FILET }}>
              <div style={{ display: 'flex', flexDirection: 'column', alignItems: 'center', gap: 4, flex: '0 0 auto' }}>
                <span style={{ width: 26, height: 26, borderRadius: '50%', background: '#EDE7DE', fontSize: 12, fontWeight: 600, display: 'flex', alignItems: 'center', justifyContent: 'center' }}>{i + 1}</span>
                <button onClick={() => deplacer(i, -1)} disabled={i === 0} title="Monter" style={{ border: 'none', background: 'transparent', cursor: 'pointer', color: MUT, fontSize: 12 }}>↑</button>
                <button onClick={() => deplacer(i, 1)} disabled={i === p.etapes.length - 1} title="Descendre" style={{ border: 'none', background: 'transparent', cursor: 'pointer', color: MUT, fontSize: 12 }}>↓</button>
              </div>
              <label style={{ width: 120, height: 90, flex: '0 0 120px', borderRadius: 8, background: e.media ? `#EDE7DE url(${urlMediaMo(e.media)}) center/cover` : '#FBF9F5', border: e.media ? 'none' : `1px dashed #E6E0D8`, display: 'flex', alignItems: 'center', justifyContent: 'center', cursor: 'pointer', fontSize: 12, color: MUT, position: 'relative' }}
                title={e.media ? 'Remplacer la photo' : 'Ajouter une photo du geste'}>
                {!e.media && (charge === i ? 'Envoi…' : '＋ Photo')}
                <input type="file" accept="image/*" style={{ display: 'none' }} onChange={(ev) => { photo(i, ev.target.files?.[0]); ev.target.value = '' }} />
                {e.media && <button onClick={(ev) => { ev.preventDefault(); majEtape(i, { media: null }) }} title="Retirer la photo"
                  style={{ position: 'absolute', top: 4, right: 4, width: 20, height: 20, borderRadius: 999, border: 'none', background: 'rgba(0,0,0,.55)', color: '#fff', cursor: 'pointer', fontSize: 11 }}>✕</button>}
              </label>
              <div style={{ flex: 1, minWidth: 0, display: 'flex', flexDirection: 'column', gap: 6 }}>
                <div style={{ display: 'flex', gap: 6 }}>
                  <input value={e.titre} onChange={(ev) => majEtape(i, { titre: ev.target.value })} placeholder="Titre court (ex. Températures)" style={{ ...champ, fontWeight: 600, flex: 1 }} />
                  <input type="number" min={0} value={e.duree ?? ''} onChange={(ev) => majEtape(i, { duree: ev.target.value ? Number(ev.target.value) : null })} placeholder="min" title="Durée de l'étape (minutes)" style={{ ...champ, width: 66, flex: '0 0 66px' }} />
                  <button onClick={() => { if (!e.t && !e.titre && !e.media || window.confirm(`Retirer l'étape ${i + 1} ?`)) onChanger({ etapes: p.etapes.filter((_, k) => k !== i) }) }} title="Retirer l'étape"
                    style={{ border: 'none', background: 'transparent', color: MUT, cursor: 'pointer', fontSize: 13, flex: '0 0 auto' }}>✕</button>
                </div>
                <textarea value={e.t} onChange={(ev) => majEtape(i, { t: ev.target.value })} rows={2} placeholder="La consigne, telle qu'elle s'affichera sur la tablette" style={{ ...champ, resize: 'vertical', lineHeight: 1.45 }} />
                <input value={e.crit} onChange={(ev) => majEtape(i, { crit: ev.target.value })} placeholder="⚠ Point critique (laisser vide s'il n'y en a pas)"
                  style={{ ...champ, background: e.crit ? '#FBEFD9' : '#fff', color: e.crit ? '#7A4A06' : '#1C1A17' }} />
                <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                  <select value={e.fo} onChange={(ev) => majEtape(i, { fo: ev.target.value })} style={{ ...champ, flex: '1 1 200px', width: 0, minWidth: 160 }} title="La formation à revoir pour cette étape (« Pas sûr ? » sur la tablette)">
                    <option value="">Formation de l'étape : aucune</option>
                    {codesFo.map((c) => <option key={c} value={c}>{c} · {nomFo(c)}</option>)}
                  </select>
                  <input value={e.video} onChange={(ev) => majEtape(i, { video: ev.target.value.trim() })} placeholder="Vidéo (lien https YouTube, Vimeo…)" style={{ ...champ, flex: '1 1 200px', width: 0, minWidth: 160 }} />
                </div>
              </div>
            </div>
          ))}
          {!p.etapes.length && <div style={{ ...carte, padding: 16, color: MUT, fontSize: 13 }}>Aucune étape. <button style={btnS} onClick={() => onChanger({ etapes: [etapeVide()] })}>＋ Première étape</button></div>}
        </div>

        <div style={{ flex: '0 0 300px', display: 'flex', flexDirection: 'column', gap: 12 }} className="crm-mo-droite">
          <div style={carte}>
            <div style={{ padding: '10px 12px 6px' }}><span style={titreSec}>Formations liées · guide</span></div>
            {p.formations.map((c) => (
              <div key={c} style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '7px 12px', borderTop: `1px solid ${LIGNE}` }}>
                <span style={badge('#F6E8E9', ACCENT, 52)}>{c}</span>
                <span style={{ flex: 1, minWidth: 0 }}>
                  <span style={{ display: 'block', fontSize: 12.5, fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{nomFo(c)}</span>
                  <span style={{ display: 'block', fontSize: 11, color: MUT }}>{[vue.formations[c]?.mo, 'toute la procédure'].filter(Boolean).join(' · ')}</span>
                </span>
                <a href={guide(c)} target="_blank" rel="noopener" style={{ fontSize: 12, color: ACCENT, fontWeight: 500, textDecoration: 'none', whiteSpace: 'nowrap' }} title="Le guide de formation (Cockpit)">Guide ›</a>
                <button onClick={() => onChanger({ formations: p.formations.filter((x) => x !== c) })} title="Délier" style={{ border: 'none', background: 'transparent', color: MUT, cursor: 'pointer', fontSize: 11 }}>✕</button>
              </div>
            ))}
            {foEtapes.map(({ fo, i }) => (
              <div key={'e' + i} style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '7px 12px', borderTop: `1px solid ${LIGNE}` }}>
                <span style={badge('#F6E8E9', ACCENT, 52)}>{fo}</span>
                <span style={{ flex: 1, minWidth: 0 }}>
                  <span style={{ display: 'block', fontSize: 12.5, fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{nomFo(fo)}</span>
                  <span style={{ display: 'block', fontSize: 11, color: MUT }}>{[vue.formations[fo]?.mo, `étape ${i + 1}`].filter(Boolean).join(' · ')}</span>
                </span>
                <a href={guide(fo)} target="_blank" rel="noopener" style={{ fontSize: 12, color: ACCENT, fontWeight: 500, textDecoration: 'none', whiteSpace: 'nowrap' }}>Guide ›</a>
              </div>
            ))}
            {suggerees.length > 0 && (
              <div style={{ padding: '8px 12px', borderTop: `1px solid ${LIGNE}`, display: 'flex', gap: 5, flexWrap: 'wrap', alignItems: 'center' }}>
                <span style={{ fontSize: 11, color: MUT }} title={`Les formations du chapitre « ${chap?.nom ?? ''} »`}>Du chapitre :</span>
                {suggerees.map((c) => <button key={c} style={{ ...btnS, padding: '2px 7px', fontSize: 11 }} title={nomFo(c)} onClick={() => onChanger({ formations: [...p.formations, c] })}>＋ {c}</button>)}
              </div>
            )}
            <div style={{ padding: '8px 12px', borderTop: `1px solid ${LIGNE}` }}>
              <select value="" onChange={(e) => { if (e.target.value) onChanger({ formations: [...p.formations, e.target.value] }) }} style={champ}>
                <option value="">＋ Lier une formation…</option>
                {codesFo.filter((c) => !p.formations.includes(c)).map((c) => <option key={c} value={c}>{c} · {nomFo(c)}</option>)}
              </select>
            </div>
          </div>
          <div style={{ ...carte, padding: '10px 12px' }}>
            <div style={{ ...titreSec, marginBottom: 6 }}>Compétence évaluée (TF Buddy)</div>
            <input value={p.competence} onChange={(e) => onChanger({ competence: e.target.value })} placeholder="ex. Ouvrir le magasin" style={champ} />
          </div>
          <div style={{ ...carte, padding: '10px 12px', fontSize: 12.5, lineHeight: 1.6 }}>
            <div style={{ ...titreSec, marginBottom: 6 }}>Diffusion</div>
            {p.publie ? <div>v{p.version} publiée le {dateCourte(p.publieLe)}{p.publiePar ? ` par ${p.publiePar}` : ''}</div> : <div style={{ color: MUT }}>Pas encore sur les tablettes.</div>}
            {p.majLe && <div style={{ color: MUT }}>Brouillon modifié le {dateCourte(p.majLe)}{p.majPar ? ` par ${p.majPar}` : ''}</div>}
            {p.source.startsWith('tfbuddy:') && <div style={{ color: MUT }}>Reprise de TF Buddy (procédure n° {p.source.slice(8)})</div>}
          </div>
          <div style={{ ...carte, padding: '10px 12px', fontSize: 12.5, lineHeight: 1.6 }}>
            <div style={{ ...titreSec, marginBottom: 6 }}>Faite aujourd'hui</div>
            {faits.length ? faits.map((f, k) => <div key={k}>{f.magasin} · {heureCourte(f.fin)}{f.signe ? ` · ${f.signe}` : ''}</div>) : <div style={{ color: MUT }}>Pas encore.</div>}
          </div>
        </div>
      </div>
    </div>
  )
}

/* ------------------------------------------------------------------ par poste et moment */

function MatricePostes({ vue, procs, selId, onSel, onMaj, onEditeur, guide }: {
  vue: MoVue; procs: MoProcedure[]; selId: number | null; onSel: (id: number) => void
  onMaj: (id: number, b: MoEditable) => void; onEditeur: (id: number) => void; guide: (c: string) => string
}) {
  const postes = Object.entries(vue.postes)
  const groupes: [string, string][] = [...Object.entries(vue.moments), ['', 'Sans moment']]
  const sel = procs.find((p) => p.id === selId) ?? null
  const fosDe = (p: MoProcedure) => [...new Set([...p.formations, ...p.etapes.map((e) => e.fo).filter(Boolean)])]
  return (
    <div style={{ display: 'flex', border: `1px solid ${FILET}`, borderRadius: 12, background: '#fff', minHeight: 560, overflow: 'hidden' }} className="crm-mo-cols">
      <div style={{ flex: 1, minWidth: 0, padding: '8px 14px', overflow: 'auto' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '6px 10px', fontSize: 11, color: MUT, fontWeight: 600 }}>
          <span style={{ width: 46, flex: '0 0 46px' }}>Heure</span><span style={{ width: 56, flex: '0 0 56px' }}>Code</span><span style={{ flex: 1 }}>Procédure</span>
          {postes.map(([k, l]) => <span key={k} style={{ width: 84, flex: '0 0 84px', textAlign: 'center' }}>{l}</span>)}
          <span style={{ width: 130, flex: '0 0 130px' }}>Formations</span><span style={{ width: 86, flex: '0 0 86px' }}>État</span>
        </div>
        {groupes.map(([m, nom]) => {
          const l = procs.filter((p) => (p.moment || '') === m).sort((a, b) => (a.heure || '99').localeCompare(b.heure || '99') || a.code.localeCompare(b.code))
          if (!l.length) return null
          return (
            <div key={m || 'aucun'}>
              <div style={{ ...titreSec, padding: '12px 10px 5px' }}>{nom}</div>
              {l.map((p) => (
                <div key={p.id} onClick={() => onSel(p.id)} style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '7px 10px', borderTop: `1px solid ${LIGNE}`, borderRadius: 8, cursor: 'pointer', background: p.id === selId ? '#F6EDEE' : 'transparent' }}>
                  <span style={{ width: 46, flex: '0 0 46px', fontSize: 12.5, color: SEC, fontVariantNumeric: 'tabular-nums' }}>{p.heure || '—'}</span>
                  <span style={{ width: 56, flex: '0 0 56px', fontSize: 11.5, fontWeight: 600, color: MUT }}>{p.code}</span>
                  <span style={{ flex: 1, minWidth: 0, fontSize: 13, fontWeight: 500, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{p.titre}</span>
                  {postes.map(([k, lp]) => {
                    const on = p.postes.includes(k)
                    return (
                      <span key={k} style={{ width: 84, flex: '0 0 84px', textAlign: 'center' }}>
                        <button onClick={(e) => { e.stopPropagation(); onMaj(p.id, { postes: on ? p.postes.filter((x) => x !== k) : [...p.postes, k] }) }}
                          title={`${on ? 'Retirer de' : 'Ajouter à'} « Ma journée » du poste ${lp}`} aria-pressed={on}
                          style={{ width: 22, height: 22, borderRadius: '50%', border: 'none', background: 'transparent', cursor: 'pointer', display: 'inline-flex', alignItems: 'center', justifyContent: 'center' }}>
                          <i style={{ width: 12, height: 12, borderRadius: '50%', display: 'block', boxSizing: 'border-box', background: on ? ACCENT : 'transparent', border: on ? 'none' : '1.5px solid #E6E0D8' }} />
                        </button>
                      </span>
                    )
                  })}
                  <span style={{ width: 130, flex: '0 0 130px', display: 'flex', gap: 4, overflow: 'hidden' }}>
                    {fosDe(p).slice(0, 2).map((c) => <span key={c} style={badge('#F6E8E9', ACCENT, 52)} title={vue.formations[c]?.nom ?? c}>{c}</span>)}
                    {fosDe(p).length > 2 && <span style={{ fontSize: 11, color: MUT }}>+{fosDe(p).length - 2}</span>}
                  </span>
                  <Etat p={p} />
                </div>
              ))}
            </div>
          )
        })}
      </div>
      <div style={{ width: 320, flex: '0 0 320px', borderLeft: `1px solid ${FILET}`, padding: 16, background: '#FBF9F5', boxSizing: 'border-box' }} className="crm-mo-tiroir">
        {!sel ? <div style={{ color: MUT, fontSize: 13 }}>Aucune procédure choisie.</div> : (
          <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
            <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}><span style={badge('#EEF2FA', BLEU)}>{sel.code}</span><span style={{ fontSize: 16, fontWeight: 600 }}>{sel.titre}</span></div>
            <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 10 }}>
              <div><div style={lbl}>Moment</div>
                <select value={sel.moment} onChange={(e) => onMaj(sel.id, { moment: e.target.value })} style={champ}>
                  <option value="">—</option>{Object.entries(vue.moments).map(([k, l]) => <option key={k} value={k}>{l}</option>)}
                </select></div>
              <div><div style={lbl}>Heure</div><input type="time" value={sel.heure} onChange={(e) => onMaj(sel.id, { heure: e.target.value })} style={champ} /></div>
            </div>
            <div><div style={lbl}>Signée par</div><input value={sel.signePar} onChange={(e) => onMaj(sel.id, { signePar: e.target.value })} style={champ} /></div>
            <div style={{ ...carte, padding: '10px 12px', fontSize: 12.5, lineHeight: 1.6 }}>
              <div style={{ ...titreSec, marginBottom: 4 }}>Contenu</div>
              {sel.etapes.length} étape{sel.etapes.length > 1 ? 's' : ''} · {sel.etapes.filter((e) => e.crit).length} point(s) critique(s) · {sel.etapes.filter((e) => e.media).length} photo(s)
              <div style={{ marginTop: 6 }}><button style={btnS} onClick={() => onEditeur(sel.id)}>Ouvrir l'éditeur ›</button></div>
            </div>
            <div style={carte}>
              <div style={{ padding: '10px 12px 6px' }}><span style={titreSec}>Formations liées</span></div>
              {fosDe(sel).length ? fosDe(sel).map((c) => (
                <div key={c} style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '7px 12px', borderTop: `1px solid ${LIGNE}` }}>
                  <span style={badge('#F6E8E9', ACCENT, 52)}>{c}</span>
                  <span style={{ flex: 1, minWidth: 0, fontSize: 12.5, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{vue.formations[c]?.nom ?? c}</span>
                  <a href={guide(c)} target="_blank" rel="noopener" style={{ fontSize: 12, color: ACCENT, textDecoration: 'none' }}>Guide ›</a>
                </div>
              )) : <div style={{ padding: '4px 12px 10px', fontSize: 12.5, color: MUT }}>Aucune.</div>}
            </div>
            <div style={{ ...carte, padding: '10px 12px', fontSize: 12.5, lineHeight: 1.6 }}>
              <div style={{ ...titreSec, marginBottom: 4 }}>Faite aujourd'hui</div>
              {(vue.faits[String(sel.id)] ?? []).map((f, k) => <div key={k}>{f.magasin} · {heureCourte(f.fin)}{f.signe ? ` · ${f.signe}` : ''}</div>)}
              {!(vue.faits[String(sel.id)] ?? []).length && <div style={{ color: MUT }}>Pas encore.</div>}
            </div>
          </div>
        )}
      </div>
    </div>
  )
}

/* ------------------------------------------------------------------ tablettes */

function Tablettes({ vue, onVue, onFlash }: { vue: MoVue; onVue: (v: MoVue) => void; onFlash: (ok: boolean, msg: string) => void }) {
  const [nom, setNom] = useState('')
  const [boutiques, setBoutiques] = useState<{ id: number; nom: string; statut: string }[] | null>(null)
  const [store, setStore] = useState<number | null>(null)
  useEffect(() => { lireBoutiquesMo().then((r) => setBoutiques(r.d ? r.d.boutiques.filter((b) => b.statut !== 'Fermé') : [])) }, [])
  const url = useMemo(() => { try { return new URL('manuel/', window.location.href.split('#')[0]).href } catch { return vue.appUrl } }, [vue.appUrl])
  const poser = (m: MoMagasin[]) => onVue({ ...vue, magasins: m })
  async function creer() {
    const n = nom.trim()
    if (!n) return
    const r = await creerMagasinMo({ nom: n, storeId: store })
    if (!r.d) { onFlash(false, r.erreur); return }
    poser(r.d.magasins); setNom(''); setStore(null)
  }
  const copier = (m: MoMagasin) => {
    const t = `Manuel opératoire — ${m.nom}\n${url}\nCode PIN : ${m.pin}`
    navigator.clipboard?.writeText(t).then(() => onFlash(true, 'Adresse et PIN copiés.'), () => onFlash(false, 'Copie impossible.'))
  }
  const actifs = vue.magasins.filter((m) => !m.archive)
  const archives = vue.magasins.filter((m) => m.archive)
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 12, maxWidth: 1100 }}>
      <div style={{ ...carte, padding: '12px 14px', display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap' }}>
        <span style={{ fontSize: 13 }}>Adresse de l'app</span>
        <a href={url} target="_blank" rel="noopener" style={{ fontSize: 13, color: ACCENT, fontWeight: 500 }}>{url}</a>
        <span style={{ flex: 1 }} />
        <input value={nom} onChange={(e) => setNom(e.target.value)} placeholder="Nom du magasin (ex. L'Atelier By Corbais)" style={{ ...champ, width: 280 }}
          onKeyDown={(e) => { if (e.key === 'Enter') creer() }} />
        {boutiques && boutiques.length > 0 && (
          <select value={store ?? ''} onChange={(e) => { const id = e.target.value ? Number(e.target.value) : null; setStore(id); const b = boutiques.find((x) => x.id === id); if (b && !nom.trim()) setNom(b.nom) }} style={{ ...champ, width: 220 }} title="Boutique du Cockpit (facultatif)">
            <option value="">Boutique du Cockpit…</option>
            {boutiques.map((b) => <option key={b.id} value={b.id}>{b.nom}</option>)}
          </select>
        )}
        <button style={btnP} onClick={creer} disabled={!nom.trim()}>＋ Tablette de magasin</button>
      </div>
      {!actifs.length && <div style={{ color: MUT, fontSize: 13 }}>Aucune tablette de magasin.</div>}
      {actifs.map((m) => (
        <div key={m.id} style={{ ...carte, padding: '14px 16px', display: 'flex', gap: 18, alignItems: 'flex-start', flexWrap: 'wrap' }}>
          <div style={{ flex: '1 1 220px', minWidth: 0 }}>
            <input defaultValue={m.nom} onBlur={async (e) => { const n = e.target.value.trim(); if (n && n !== m.nom) { const r = await majMagasinMo(m.id, { nom: n }); if (r.d) poser(r.d.magasins); else onFlash(false, r.erreur) } }}
              style={{ ...champ, fontSize: 16, fontWeight: 600, border: '1px solid transparent', padding: '2px 4px' }} />
            <div style={{ fontSize: 12, color: MUT, padding: '2px 4px' }}>Créée le {dateCourte(m.creeLe)} · {m.faitsAujourdhui} procédure(s) faite(s) aujourd'hui</div>
          </div>
          <div style={{ width: 170, flex: '0 0 170px' }}>
            <div style={lbl}>Code PIN</div>
            <div style={{ fontSize: 24, fontWeight: 600, letterSpacing: '.12em', fontVariantNumeric: 'tabular-nums' }}>{m.pin.replace(/(\d{3})(\d{3})/, '$1 $2')}</div>
            <div style={{ display: 'flex', gap: 6, marginTop: 6 }}>
              <button style={btnS} onClick={() => copier(m)}>⧉ Copier</button>
              <button style={btnS} onClick={async () => { if (!window.confirm(`Nouveau PIN pour « ${m.nom} » ? Les ${m.appareils.length} appareil(s) connecté(s) seront déconnectés.`)) return; const r = await nouveauPinMo(m.id); if (r.d) poser(r.d.magasins); else onFlash(false, r.erreur) }}>↻ Nouveau PIN</button>
            </div>
          </div>
          <div style={{ flex: '1 1 280px', minWidth: 0 }}>
            <div style={lbl}>Appareils connectés · {m.appareils.length}</div>
            {m.appareils.length ? m.appareils.map((a) => (
              <div key={a.id} style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 12.5, padding: '4px 0', borderTop: `1px solid ${LIGNE}` }}>
                <span style={{ width: 110, flex: '0 0 110px', fontWeight: 500 }}>{a.appareil}</span>
                <span style={{ flex: 1, color: MUT }}>depuis le {dateCourte(a.depuis)}{a.vu ? ` · vu à ${heureCourte(a.vu)}` : ''}</span>
                <button style={btnS} onClick={async () => { const r = await deconnecterAppareilMo(a.id); if (r.d) poser(r.d.magasins); else onFlash(false, r.erreur) }}>Déconnecter</button>
              </div>
            )) : <div style={{ fontSize: 12.5, color: MUT }} title="Saisir le code PIN sur la tablette du magasin, à l'adresse de l'app">Aucun.</div>}
          </div>
          <button style={btnS} onClick={async () => { if (!window.confirm(`Archiver « ${m.nom} » ? Sa tablette est déconnectée.`)) return; const r = await majMagasinMo(m.id, { archive: true }); if (r.d) poser(r.d.magasins); else onFlash(false, r.erreur) }}>Archiver</button>
        </div>
      ))}
      {archives.length > 0 && (
        <div style={{ fontSize: 12.5, color: MUT }}>Archivées : {archives.map((m) => (
          <button key={m.id} style={{ ...btnS, marginLeft: 6 }} onClick={async () => { const r = await majMagasinMo(m.id, { archive: false }); if (r.d) poser(r.d.magasins); else onFlash(false, r.erreur) }} title="Réactiver (le PIN reste le même)">{m.nom} ↺</button>
        ))}</div>
      )}
    </div>
  )
}

/* ------------------------------------------------------------------ aperçu et chapitres */

function Apercu({ id, onFermer }: { id: number; onFermer: () => void }) {
  const [k, setK] = useState(0.7)
  useEffect(() => {
    const f = () => setK(Math.min(1, (window.innerWidth - 80) / 1180, (window.innerHeight - 120) / 820))
    f(); window.addEventListener('resize', f)
    const esc = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); onFermer() } }
    window.addEventListener('keydown', esc, true)
    return () => { window.removeEventListener('resize', f); window.removeEventListener('keydown', esc, true) }
  }, [])
  return (
    <div onClick={onFermer} style={{ position: 'fixed', inset: 0, zIndex: 250, background: 'rgba(0,0,0,.45)', display: 'flex', flexDirection: 'column', alignItems: 'center', justifyContent: 'center', gap: 10 }}>
      <div onClick={(e) => e.stopPropagation()} style={{ display: 'flex', gap: 10, alignItems: 'center', color: '#fff', fontSize: 13, background: 'rgba(0,0,0,.55)', borderRadius: 10, padding: '5px 6px 5px 12px' }}>
        Aperçu tablette (brouillon) <button style={btnG} onClick={onFermer}>Fermer</button>
      </div>
      <div onClick={(e) => e.stopPropagation()} style={{ width: 1180 * k + 40 * k, height: 820 * k + 40 * k, borderRadius: 40 * k, background: '#1C1A17', padding: 20 * k, boxSizing: 'border-box' }}>
        <div style={{ width: 1180 * k, height: 820 * k, overflow: 'hidden', borderRadius: 12 * k }}>
          <iframe title="Aperçu tablette" src={`manuel/?apercu=${id}`} style={{ width: 1180, height: 820, border: 'none', transform: `scale(${k})`, transformOrigin: '0 0', background: '#FCFBF8' }} />
        </div>
      </div>
    </div>
  )
}

function EditChapitre({ vue, c, partie, onFermer, onFait, onFlash }: {
  vue: MoVue; c: MoChapitre | null; partie: string; onFermer: () => void; onFait: () => void; onFlash: (ok: boolean, msg: string) => void
}) {
  const [nom, setNom] = useState(c?.nom ?? '')
  const [pt, setPt] = useState(c?.partie ?? partie)
  const [desc, setDesc] = useState(c?.description ?? '')
  const [fo, setFo] = useState<string[]>(c?.formations ?? [])
  const codes = Object.keys(vue.formations).sort((a, b) => Number(a.slice(3)) - Number(b.slice(3)))
  useEffect(() => { const esc = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); onFermer() } }; window.addEventListener('keydown', esc, true); return () => window.removeEventListener('keydown', esc, true) }, [])
  async function enregistrer() {
    if (!nom.trim()) return
    if (c) {
      const r = await majChapitreMo(c.id, { nom, partie: pt, description: desc, formations: fo })
      if (!r.d) { onFlash(false, r.erreur); return }
    } else {
      const r = await creerChapitreMo({ partie: pt, nom })
      if (!r.d) { onFlash(false, r.erreur); return }
      if (desc || fo.length) await majChapitreMo(r.d.id, { description: desc, formations: fo })
    }
    onFait()
  }
  async function supprimer() {
    if (!c || !window.confirm(`Supprimer le chapitre « ${c.nom} » ?`)) return
    const r = await supprimerChapitreMo(c.id)
    if (!r.d) { onFlash(false, r.erreur); return }
    onFait()
  }
  return (
    <div onClick={onFermer} style={{ position: 'fixed', inset: 0, zIndex: 250, background: 'rgba(0,0,0,.35)', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
      <div onClick={(e) => e.stopPropagation()} style={{ width: 520, maxWidth: 'calc(100vw - 32px)', background: '#fff', borderRadius: 12, padding: 20, boxShadow: '0 20px 60px rgba(0,0,0,.2)', display: 'flex', flexDirection: 'column', gap: 12 }}>
        <div style={{ fontSize: 17, fontWeight: 600 }}>{c ? 'Chapitre' : 'Nouveau chapitre'}</div>
        <div><div style={lbl}>Nom</div><input value={nom} onChange={(e) => setNom(e.target.value)} style={champ} autoFocus /></div>
        <div><div style={lbl}>Partie</div>
          <select value={pt} onChange={(e) => setPt(e.target.value)} style={champ}>{PARTIES.map((x) => <option key={x} value={x}>{vue.parties[x]}</option>)}</select></div>
        <div><div style={lbl}>Ce qu'il couvre</div><textarea value={desc} onChange={(e) => setDesc(e.target.value)} rows={2} style={{ ...champ, resize: 'vertical' }} /></div>
        <div><div style={lbl} title="Proposées en un clic sur chaque procédure du chapitre">Formations du chapitre</div>
          <div style={{ display: 'flex', gap: 5, flexWrap: 'wrap', marginBottom: 6 }}>
            {fo.map((x) => <span key={x} style={{ ...badge('#F6E8E9', ACCENT), gap: 5 }} title={vue.formations[x]?.nom}>{x}<button onClick={() => setFo(fo.filter((y) => y !== x))} style={{ border: 'none', background: 'transparent', color: ACCENT, cursor: 'pointer', fontSize: 10, padding: 0 }}>✕</button></span>)}
          </div>
          <select value="" onChange={(e) => { if (e.target.value) setFo([...fo, e.target.value]) }} style={champ}>
            <option value="">＋ Ajouter une formation…</option>
            {codes.filter((x) => !fo.includes(x)).map((x) => <option key={x} value={x}>{x} · {vue.formations[x]?.nom}</option>)}
          </select></div>
        <div style={{ display: 'flex', gap: 8 }}>
          {c && <button style={{ ...btnG, color: ACCENT }} onClick={supprimer}>Supprimer</button>}
          <span style={{ flex: 1 }} />
          <button style={btnG} onClick={onFermer}>Annuler</button>
          <button style={btnP} onClick={enregistrer} disabled={!nom.trim()}>Enregistrer</button>
        </div>
      </div>
    </div>
  )
}
