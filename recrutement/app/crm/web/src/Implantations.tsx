import { useEffect, useMemo, useState } from 'react'
import { createPortal } from 'react-dom'
import {
  listImplantations, getImplantation, saveImplantation, saveImplReseau, listConsultantNames,
  addImplLigne, updateImplLigne, deleteImplLigne, publishImplScenario, saveImplPoste, saveImplPrixM2, addImplPrixM2, deleteImplPrixM2, saveImplFournisseur,
  saveImplOverrides, uploadImplFile, deleteImplFile, renameImplFile, type ImplListItem, type Implantation, type ImplReseau, type ImplOverride, type ImplFile,
} from './api'
import type { Candidate } from './data'
import { estFerme } from './data'
import { OPT, SECTIONS, fmtE, posteBrut, calculerDossier, SOURCE_LABEL, pnlLabels, type Champ } from './implref'
import { NATURES_ANNEXE8 } from './amenagement'
import DossierImpl, { ChoixLangueDossier, useLangueDossier } from './DossierImpl'
import PnlEditor from './PnlEditor'

/* Back-office des implantations — maquette v4 validée (livraison-implantations.zip).
 * Une seule vue « dossier » (le spécifique) ; le référentiel réseau (fixe pour
 * toutes les implantations) vit dans son onglet dédié (accès via la synthèse).
 * Chaque champ affiche sa colonne crm_loc_… — toutes les implantations
 * suivent le référentiel réseau (pas de surcharge locale). */

const ACCENT = '#8D1D2C'
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"
const card: React.CSSProperties = { background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: '20px 24px', marginBottom: 14, scrollMarginTop: 14 }
const mono: React.CSSProperties = { fontFamily: 'ui-monospace,SFMono-Regular,Menlo,monospace', fontSize: '10.5px', color: '#B08A8F', fontWeight: 400 }
const inpS: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '13.5px', fontWeight: 400, color: '#1C1A17', background: '#FBF9F5', border: '1px solid rgba(34,34,34,.12)', borderRadius: 8, padding: '9px 11px' }
const th: React.CSSProperties = { fontSize: '9.5px', letterSpacing: '.08em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 400, textAlign: 'left', padding: '0 8px 7px 0', borderBottom: '1px solid #E6E0D8' }
const td: React.CSSProperties = { padding: '8px 8px 8px 0', borderBottom: '1px solid #FBF9F5', fontSize: '12.5px', verticalAlign: 'middle' }


/* Icônes au trait du design system (stroke, couleur courante) — pas d'emoji. */
const Ic = ({ d, size = 15 }: { d: string; size?: number }) => (
  <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.8} strokeLinecap="round" strokeLinejoin="round" style={{ flex: '0 0 auto' }}><path d={d} /></svg>
)
const IC_CHART = 'M3 3v18h18M7 14v3M12 9v8M17 5v12'
const IC_USERS = 'M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75'
const IC_GEAR = 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h0a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51h0a1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v0a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z'
const IC_SEND = 'M12 19V5M5 12l7-7 7 7'
const IC_DOC = 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M9 13h6M9 17h6'

/** Bulle d'aide — même composant que l'écran Candidats (App.tsx), redéfini
 *  ici localement (convention du fichier : pas de module d'UI partagé). */
function Help({ title, children }: { title?: string; children: React.ReactNode }) {
  const [open, setOpen] = useState(false)
  return (
    <span style={{ position: 'relative', display: 'inline-flex', verticalAlign: 'middle' }}>
      <button onClick={() => setOpen((v) => !v)} title="Aide" aria-label="Aide" style={{ width: 19, height: 19, borderRadius: '50%', border: '1px solid ' + (open ? ACCENT : 'transparent'), background: open ? ACCENT : '#EDE7DE', color: open ? '#fff' : '#7A736A', cursor: 'pointer', fontSize: '11.5px', fontWeight: 400, fontStyle: 'italic', fontFamily: 'Georgia,serif', lineHeight: 1, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', padding: 0 }}>i</button>
      {open && (
        <>
          <span onClick={() => setOpen(false)} style={{ position: 'fixed', inset: 0, zIndex: 79 }} />
          <span style={{ position: 'absolute', top: 'calc(100% + 8px)', left: 0, zIndex: 80, width: 'min(340px, 82vw)', background: '#fff', border: '1px solid rgba(34,34,34,.12)', borderRadius: 12, boxShadow: '0 12px 32px rgba(0,0,0,.16)', padding: '13px 15px', fontSize: '12.5px', lineHeight: 1.6, color: '#5C5852', fontWeight: 400, textAlign: 'left' }}>
            {title && <span style={{ display: 'block', fontWeight: 400, color: '#1C1A17', marginBottom: 5 }}>{title}</span>}
            {children}
          </span>
        </>
      )}
    </span>
  )
}

/** Étapes de l'assistant d'un emplacement : une par section de la fiche, puis photos, investissement, exploitation, dossier. */
type EtapeImpl = { k: string; lb: string; tab: 'impl' | 'invest' | 'exploit' | 'dossier'; sec?: string }
const ETAPES_IMPL: EtapeImpl[] = [
  ...SECTIONS.map((s) => ({ k: 'sec:' + s.id, lb: s.titre.replace(/\s+—.*$/, ''), tab: 'impl' as const, sec: s.id })),
  { k: 'photos', lb: 'Photos', tab: 'impl' }, { k: 'invest', lb: 'Investissement', tab: 'invest' },
  { k: 'exploit', lb: 'Exploitation', tab: 'exploit' }, { k: 'dossier', lb: 'Dossier PDF', tab: 'dossier' },
]

/**
 * Implantations (client, 5 nov. 2026 : « Implantation, c'est le wizard de remplissage d'emplacement ») :
 *  · `assistant` posé = l'ASSISTANT du dossier d'un emplacement précis (plein écran, étapes horizontales), ouvert depuis
 *    Gérer les emplacements (interrupteur « Emplacement » de la ligne) ou par tout lien vers un dossier ;
 *  · sinon = l'écran du menu, réduit aux réglages du réseau (Référentiel, Catalogue des postes).
 */
export default function Implantations({ isAdmin, candidates = [], stages = [], focusId = null, onFocusConsumed, userName = '', assistant = null, onCloseAssistant, partie }: { isAdmin: boolean; candidates?: Candidate[]; stages?: string[]; focusId?: string | null; onFocusConsumed?: () => void; userName?: string; assistant?: { implId?: string; oppId?: number } | null; onCloseAssistant?: () => void
  /** Paramètres → Référentiel implantation : la partie choisie dans le sous-menu des Paramètres (ses onglets disparaissent). */
  partie?: 'pnl' | 'financement' | 'catalogue' | 'references' }) {
  const wiz = !!assistant
  const [etape, setEtape] = useState(0)
  const [list, setList] = useState<ImplListItem[]>([])
  // « Ouvrir l'implantation » depuis un emplacement : on arrive directement
  // sur le bon dossier (le focus est consommé pour les visites suivantes).
  const [id, setId] = useState(assistant?.implId ?? focusId ?? '')
  useEffect(() => { if (focusId) onFocusConsumed?.() }, [])   // eslint-disable-line react-hooks/exhaustive-deps
  const [d, setD] = useState<Implantation | null>(null)
  const [dirty, setDirty] = useState(false)
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState('')
  const [tabEcran, setTab] = useState<'impl' | 'invest' | 'exploit' | 'reseau' | 'catalogue'>('reseau')
  /** Paramètres → Référentiel implantation : ses quatre sous-onglets. */
  const [partieRef, setPartieRef] = useState<'pnl' | 'financement' | 'references'>(partie && partie !== 'catalogue' ? partie : 'pnl')
  useEffect(() => { if (!partie) return; if (partie === 'catalogue') setTab('catalogue'); else { setTab('reseau'); setPartieRef(partie) } }, [partie])
  const et = ETAPES_IMPL[Math.min(etape, ETAPES_IMPL.length - 1)]
  // Dans l'assistant, l'onglet suit l'étape ; l'écran du menu n'a que Référentiel et Catalogue.
  const tab: 'impl' | 'invest' | 'exploit' | 'reseau' | 'catalogue' | 'dossier' = wiz ? et.tab : tabEcran
  /** « Ouvrir l'Investissement → » et consorts : dans l'assistant, l'étape correspondante. */
  const allerTab = (t: 'invest' | 'exploit') => { if (wiz) setEtape(ETAPES_IMPL.findIndex((e) => e.tab === t)); else setTab(t) }
  const [pubBusy, setPubBusy] = useState(false)
  const [dossier, setDossier] = useState<false | 'complet' | 'synthese' | 'type'>(false)   // aperçu A4 + enregistrement PDF
  const dossierRef = { current: dossier }
  const [langDos, setLangDos] = useLangueDossier()   // FR · NL · EN : la langue d'ouverture du dossier, la même qu'Emplacements

  const [consultants, setConsultants] = useState<string[]>([])
  const [introuvable, setIntrouvable] = useState(false)
  useEffect(() => {
    void listImplantations().then((l) => {
      setList(l)
      if (assistant?.oppId != null && !assistant.implId) { const x = l.find((i) => i.oppId === assistant.oppId); if (x) setId(x.id); else setIntrouvable(true) }
      else if (l.length && !id) setId(l[0].id)
    })
    void listConsultantNames().then(setConsultants)
  }, [])   // eslint-disable-line react-hooks/exhaustive-deps
  // Échap ferme l'assistant (après confirmation s'il reste des modifications).
  useEffect(() => {
    if (!wiz) return
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape' && !dossierRef.current) { e.stopPropagation(); fermerWiz() } }
    window.addEventListener('keydown', k, true)
    return () => window.removeEventListener('keydown', k, true)
  })
  useEffect(() => { if (id) { setD(null); setOpenSec(null); void getImplantation(id).then((x) => { setD(x); setDirty(false) }) } }, [id])   // eslint-disable-line react-hooks/exhaustive-deps

  const num = (x: unknown) => { const n = Number(x); return isFinite(n) ? n : 0 }
  // Pas de surcharge locale : toutes les implantations suivent le référentiel réseau.
  const eff = (k: string) => num(d?.reseau.ref[k])

  /* LE calcul du dossier vit dans implref.ts (calculerDossier) : l'écran et le
     dossier PDF lisent la même fonction, donc les mêmes chiffres. Les surcharges
     de projet (devis, factures) y sont déjà appliquées — tout est « affiné ». */
  const c = useMemo(() => (d ? calculerDossier(d) : null), [d])

  /** Pose, remplace ou retire (null) une surcharge de projet. */
  const setOvr = (key: string, o: ImplOverride | null) => {
    setD((x) => {
      if (!x) return x
      const overrides = { ...(x.overrides ?? {}) }
      if (o) overrides[key] = o; else delete overrides[key]
      return { ...x, overrides }
    })
    setDirty(true)
  }
  const patch = (fn: (x: Implantation) => void) => { setD((x) => { if (!x) return x; const y = { ...x, v: { ...x.v }, fours: [...x.fours] }; fn(y); return y }); setDirty(true) }

  /* Pièces jointes (devis PDF…) : elles partent au serveur DÈS le choix du
     fichier, sans passer par « Enregistrer » — un PDF de 8 Mo qui attendrait
     dans le navigateur se perdrait au premier rechargement. La liste renvoyée
     par le serveur remplace la locale : pas de double vérité. */
  const [upKey, setUpKey] = useState<string | null>(null)
  const joindre = async (key: string, file: File | null) => {
    if (!d || !file) return
    setUpKey(key); setMsg('')
    const r = await uploadImplFile(d.v.id, key, file)
    setUpKey(null)
    if (r.ok && r.files) setD((x) => (x ? { ...x, files: r.files! } : x))
    else setMsg('Pièce non jointe : ' + (r.error ?? 'erreur'))
  }
  const legender = async (f: ImplFile, name: string) => {
    if (!d || !name.trim() || name.trim() === f.name) return
    const files = await renameImplFile(d.v.id, f.id, name.trim())
    if (files) setD((x) => (x ? { ...x, files } : x))
  }
  const retirer = async (f: ImplFile) => {
    if (!d || !confirm(`Retirer « ${f.name} » du dossier ?`)) return
    const files = await deleteImplFile(d.v.id, f.id)
    if (files) setD((x) => (x ? { ...x, files } : x)); else setMsg('Pièce non retirée — réessayez.')
  }
  /* Fournisseurs déjà connus : ceux du référentiel réseau, ceux nommés sur ce
     dossier, et ceux tapés sur d'autres postes — la liste apprend au fil des devis. */
  const fournisseursConnus = useMemo(() => {
    if (!d) return [] as string[]
    const set = new Set<string>()
    d.reseau.fournisseurs.forEach((f) => { if (f.entreprise) set.add(f.entreprise.trim()); (f.choix ?? []).forEach((n) => set.add(n.trim())) })
    d.fours.forEach((f) => { if (f.entreprise) set.add(f.entreprise.trim()) })
    Object.values(d.overrides ?? {}).forEach((o) => { if (o.fournisseur) set.add(o.fournisseur.trim()) })
    set.delete('')
    return [...set].sort((a, b) => a.localeCompare(b, 'fr'))
  }, [d])

  /* Complétude par section (prop 3) : champs saisissables remplis / total —
   * les champs calculés et les cases oui/non ne comptent pas. */
  const compl = useMemo(() => {
    if (!d) return null
    const per: Record<string, { filled: number; total: number; missing: string[] }> = {}
    for (const s of SECTIONS) {
      const fs = s.champs.filter((ch) => ch[2] !== 'calc' && ch[2] !== 'bool')
      const missing = fs.filter((ch) => { const v = d.v[ch[0]]; return v === null || v === undefined || String(v).trim() === '' }).map((ch) => ch[1])
      per[s.id] = { filled: fs.length - missing.length, total: fs.length, missing }
    }
    let f = 0; let t = 0
    Object.values(per).forEach((p) => { f += p.filled; t += p.total })
    return { per, pct: t ? Math.round((f / t) * 100) : 0 }
  }, [d])

  // Accordéon : une section ouverte à la fois — la première incomplète à l'arrivée.
  const [openSec, setOpenSec] = useState<string | null>(null)
  useEffect(() => {
    if (!d || !compl) return
    setOpenSec((prev) => prev ?? (SECTIONS.find((s) => compl.per[s.id].filled < compl.per[s.id].total)?.id ?? 'identification'))
  }, [d, compl])
  const secBadge = (p: { filled: number; total: number }, suffix = '') => (
    <span style={{ marginLeft: 'auto', flex: '0 0 auto', fontSize: '10.5px', fontWeight: 400, borderRadius: 8, padding: '3px 10px', background: p.filled >= p.total ? '#E7F2EA' : '#FBF6EC', color: p.filled >= p.total ? '#1A6629' : '#8A6215' }}>
      {p.filled}/{p.total}{suffix}{p.filled >= p.total ? ' — complet' : ''}
    </span>
  )

  const save = async () => {
    if (!d || busy) return
    setBusy(true); setMsg('')
    const ok = await saveImplantation(d.v.id, { v: d.v, fours: d.fours })
    // Les surcharges partent dans le même geste : un « Enregistrer » qui ne
    // sauverait que la moitié de l'écran serait un piège.
    const ovrOk = ok ? (await saveImplOverrides(d.v.id, d.overrides ?? {})) !== null : false
    setBusy(false)
    setMsg(ok && ovrOk ? '✓ Enregistré' : ok ? 'Fiche enregistrée, mais pas les montants affinés — réessayez.' : "Échec de l'enregistrement — vérifiez la connexion.")
    if (ok && ovrOk) { setDirty(false); void listImplantations().then(setList) }
  }

  const fermerWiz = () => { if (dirty && !confirm('Des modifications ne sont pas enregistrées. Fermer quand même ?')) return; onCloseAssistant?.() }

  const plafond = eff('plafond_endettement')

  const field = (ch: Champ) => {
    const [col, lib, type, unit, help, opts] = ch
    const full = 'crm_loc_' + col
    const v = d?.v[col]
    let input: React.ReactNode
    if (type === 'calc') {
      let val = ''
      if (c) { if (col === 'surface_labo_m2') val = String(c.labo); if (col === 'ca_mensuel_plan') val = fmtE(c.caM) }
      input = <input readOnly value={val} style={{ ...inpS, background: '#F4F6F4', borderStyle: 'dashed', color: '#1A6629' }} />
    } else if (type === 'bool') {
      input = (
        <label style={{ ...inpS, display: 'flex', alignItems: 'center', gap: 8, cursor: 'pointer' }}>
          <input type="checkbox" checked={!!v} onChange={(e) => patch((x) => { x.v[col] = e.target.checked })} />
          {v ? 'Oui' : 'Non'}
        </label>
      )
    } else if (type === 'consultant') {
      // Drop-liste des consultants actifs ; la valeur existante reste proposée
      // même si le compte a été désactivé depuis.
      const names = consultants.includes(String(v ?? '')) || !v ? consultants : [String(v), ...consultants]
      input = (
        <select className="crm-in" value={String(v ?? '')} onChange={(e) => patch((x) => { x.v[col] = e.target.value })} style={{ ...inpS, appearance: 'auto', cursor: 'pointer' }}>
          <option value="">— choisir un consultant —</option>
          {names.map((n) => <option key={n} value={n}>{n}</option>)}
        </select>
      )
    } else if (type === 'select') {
      const list2 = col === 'formation_option' ? ['', ...(opts ?? [])] : (opts ?? [])
      input = (
        <select className="crm-in" value={String(v ?? '')} onChange={(e) => patch((x) => { x.v[col] = e.target.value })} style={{ ...inpS, appearance: 'auto', cursor: 'pointer' }}>
          {list2.map((o) => <option key={o} value={o}>{o === '' ? '— défaut réseau —' : OPT[o] ?? o}</option>)}
        </select>
      )
    } else if (type === 'date') {
      input = <input type="date" className="crm-in" value={String(v ?? '')} onChange={(e) => patch((x) => { x.v[col] = e.target.value })} style={inpS} />
    } else {
      const isNum = type !== 'text'
      input = (
        <div style={{ position: 'relative' }}>
          <input type={isNum ? 'number' : 'text'} step="any" className="crm-in" value={v == null ? '' : String(v)}
            onChange={(e) => patch((x) => { x.v[col] = e.target.value === '' ? null : (isNum ? Number(e.target.value) : e.target.value) })}
            style={{ ...inpS, paddingRight: unit ? 46 : 11 }} />
          {unit && <span style={{ position: 'absolute', right: 11, top: '50%', transform: 'translateY(-50%)', fontSize: '10.5px', color: '#B8B2A8', pointerEvents: 'none' }}>{unit}</span>}
        </div>
      )
    }
    return (
      <div key={col}>
        <label style={{ display: 'block', fontSize: '11px', color: '#7A736A', fontWeight: 400, marginBottom: 4 }}>{lib}<span style={{ ...mono, display: 'block', marginTop: 1 }}>{full}</span></label>
        {input}
        {help && <div style={{ fontSize: '10.5px', color: '#B8B2A8', lineHeight: 1.45, marginTop: 4 }}>{help}</div>}
      </div>
    )
  }

  const ecran = (
    <div style={{ animation: 'crmUp .3s ease' }}>
      {/* En-tête : le nom de la boutique EST la drop-liste (une seule source),
          Enregistrer à droite, les 3 onglets sur leur propre ligne dessous. */}
      {wiz && <div style={{ display: 'flex', alignItems: 'flex-end', gap: 16, flexWrap: 'wrap', marginBottom: 12, paddingRight: 40 }}>
        <div style={{ flex: '1 1 340px', minWidth: 0 }}>
          <p style={{ fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 400, margin: '0 0 6px' }}>{wiz ? 'Dossier d’implantation de l’emplacement' : 'Implantations'}</p>
          {wiz ? (
            <h1 style={{ fontSize: '22px', fontWeight: 400, letterSpacing: '-.01em', margin: 0 }}>{String(d?.v.nom ?? '') || (introuvable ? 'Dossier introuvable' : 'Chargement…')}</h1>
          ) : (
            <h1 style={{ fontSize: '24px', fontWeight: 400, letterSpacing: '-.02em', margin: 0 }}>{tab === 'reseau' ? 'Référentiel réseau' : 'Catalogue des postes'}</h1>
          )}
        </div>
        {wiz && (
          <div style={{ marginLeft: 'auto', display: 'flex', alignItems: 'center', gap: 10, flex: '0 0 auto', flexWrap: 'wrap' }}>
            {msg && <span style={{ fontSize: '12px', fontWeight: 400, color: msg.startsWith('✓') ? '#1A6629' : '#9B2C2C' }}>{msg}</span>}
            {/* Le dossier complet : les cinq volets de l'écran mis en pages A4,
                avec un bouton d'enregistrement PDF. Rien n'y est ressaisi. */}
            <ChoixLangueDossier lang={langDos} onChange={setLangDos} />
            <button onClick={() => setDossier('complet')} disabled={!d || !c} title="Le dossier complet en A4 (toutes les pages + annexes) — aperçu et enregistrement PDF"
              style={{ display: 'inline-flex', alignItems: 'center', gap: 7, background: '#EDE7DE', border: '1px solid transparent', color: '#1C1A17', borderRadius: 8, padding: '9px 16px', fontSize: '12.5px', fontWeight: 400, fontFamily: 'inherit', cursor: d && c ? 'pointer' : 'default', opacity: d && c ? 1 : 0.5 }}>
              <Ic d={IC_DOC} size={14} />Dossier complet
            </button>
            <button onClick={() => setDossier('synthese')} disabled={!d || !c} title="Le dossier en UNE page A4 : identité, chiffres clés, financement, compte de résultat, photos"
              style={{ display: 'inline-flex', alignItems: 'center', gap: 7, background: '#EDE7DE', border: '1px solid transparent', color: '#1C1A17', borderRadius: 8, padding: '9px 16px', fontSize: '12.5px', fontWeight: 400, fontFamily: 'inherit', cursor: d && c ? 'pointer' : 'default', opacity: d && c ? 1 : 0.5 }}>
              <Ic d={IC_DOC} size={14} />Dossier 1 page
            </button>
            {/* Le dossier type : la première présentation au candidat — sans nom de
                lieu, sans fiche Implantation, catalogue ni annexes, avec le compte
                d'exploitation sur trois ans (demande client, oct. 2026). */}
            <button onClick={() => setDossier('type')} disabled={!d || !c} title="Le dossier type de première présentation : chiffres clés, investissement, exploitation sur 3 ans, référentiel — sans étude de marché, catalogue ni annexes"
              style={{ display: 'inline-flex', alignItems: 'center', gap: 7, background: '#EDE7DE', border: '1px solid transparent', color: '#1C1A17', borderRadius: 8, padding: '9px 16px', fontSize: '12.5px', fontWeight: 400, fontFamily: 'inherit', cursor: d && c ? 'pointer' : 'default', opacity: d && c ? 1 : 0.5 }}>
              <Ic d={IC_DOC} size={14} />Dossier type
            </button>
            {<span style={{ fontSize: '11px', fontWeight: 400, color: dirty ? '#8A6215' : '#1A6629', background: dirty ? '#FBF6EC' : '#E7F2EA', borderRadius: 8, padding: '4px 11px' }}>{dirty ? 'Modifié' : 'À jour'}</span>}
            {<button onClick={save} disabled={busy || !d} style={{ background: ACCENT, color: '#fff', border: 'none', borderRadius: 8, padding: '10px 22px', fontSize: '13px', fontWeight: 400, fontFamily: 'inherit', cursor: 'pointer', opacity: busy ? 0.6 : 1 }}>{busy ? 'Enregistrement…' : 'Enregistrer'}</button>}
          </div>
        )}
      </div>}
      {/* Assistant : les étapes en ligne (horizontal), chacune avec son état ; Paramètres → Référentiel implantation : ses sous-onglets. */}
      {wiz ? (
        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginBottom: 16 }}>
          {ETAPES_IMPL.map((e, i) => {
            const p = e.sec && compl ? compl.per[e.sec] : null
            const fait = p ? p.filled >= p.total : false
            const cur = i === etape
            return (
              <button key={e.k} onClick={() => setEtape(i)} title={p ? `${p.filled}/${p.total} champs remplis${p.missing.length ? ' — manque : ' + p.missing.join(', ') : ''}` : e.lb}
                style={{ flex: '0 0 auto', display: 'inline-flex', alignItems: 'center', gap: 8, border: cur ? `1px solid ${ACCENT}` : '1px solid rgba(34,34,34,.12)', background: cur ? '#fff' : '#FBF9F5', borderRadius: 8, padding: '7px 12px', cursor: 'pointer', fontFamily: FONT }}>
                <span style={{ width: 22, height: 22, borderRadius: '50%', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: '11px', fontWeight: 400, background: fait ? '#1A6629' : cur ? ACCENT : '#E6E0D8', color: fait || cur ? '#fff' : '#5C5852' }}>{fait ? '✓' : i + 1}</span>
                <span style={{ fontSize: '12.5px', fontWeight: 400, color: cur ? '#1C1A17' : '#5C5852', whiteSpace: 'nowrap' }}>{e.lb}</span>
                {p && <span style={{ fontSize: '10.5px', fontWeight: 400, color: fait ? '#1A6629' : '#8A6215' }}>{p.filled}/{p.total}</span>}
              </button>
            )
          })}
        </div>
      ) : partie ? null : (
        <div style={{ display: 'inline-flex', gap: 4, background: '#EDE7DE', borderRadius: 11, padding: 3, marginBottom: 16 }}>
          {([['pnl', 'Compte de résultat'], ['financement', 'Financement'], ['catalogue', 'Catalogue des postes'], ['references', 'Prix au m² & fournisseurs']] as const).map(([k, lb]) => {
            const actif = k === 'catalogue' ? tab === 'catalogue' : tab === 'reseau' && partieRef === k
            return <button key={k} onClick={() => { if (k === 'catalogue') setTab('catalogue'); else { setTab('reseau'); setPartieRef(k) } }} style={{ border: 'none', cursor: 'pointer', fontFamily: FONT, fontSize: '12.5px', fontWeight: 400, padding: '8px 15px', borderRadius: 8, background: actif ? '#fff' : 'transparent', color: actif ? ACCENT : '#7A736A', boxShadow: actif ? '0 1px 3px rgba(34,34,34,.12)' : 'none' }}>{lb}</button>
          })}
        </div>
      )}
      {wiz && introuvable && <div style={{ ...card, color: '#9B2C2C', fontSize: '13px' }}>Cet emplacement n’a pas encore de dossier d’implantation (un emplacement archivé n’en reçoit pas). Désarchivez-le, ou rouvrez l’assistant dans un instant.</div>}

      {tab === 'reseau' && d && <ReseauTab partie={partieRef} reseau={d.reseau} onSaved={(r) => setD((x) => (x ? { ...x, reseau: r } : x))} />}
      {tab === 'catalogue' && d && <CatalogueTab reseau={d.reseau} onReseau={(r) => setD((x) => (x ? { ...x, reseau: r } : x))} />}
      {(tab === 'reseau' || tab === 'catalogue') && !d && <div style={{ ...card, color: '#B8B2A8', fontSize: '13px' }}>Chargement…</div>}

      {/* Cockpit (prop 2) + complétude (prop 3) : synthèse fixe à gauche,
          accordéon des sections à droite avec badges x/y et « Manque : … ». */}
      {tab === 'impl' && (
      <div style={{ display: 'grid', gridTemplateColumns: 'minmax(260px, 320px) 1fr', gap: 16, alignItems: 'start' }} className="crm-msg-grid">
        <div style={{ position: 'sticky', top: 14, display: 'flex', flexDirection: 'column', gap: 12 }}>
          <div style={{ background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: '16px 18px' }}>
            <div style={{ fontSize: '13px', fontWeight: 400, marginBottom: 8, display: 'flex', alignItems: 'center', gap: 8, color: '#1C1A17' }}>
              <span style={{ color: '#7A736A', display: 'inline-flex' }}><Ic d={IC_CHART} /></span>Le dossier en un œil
              <Help title="Statut, Endettement, Apport, Plafond — en clair">
                <b>Statut</b> — où en est l'implantation : prospect, signé, en travaux, ouvert.<br /><br />
                <b>Budget reconstitué</b> — le coût total du projet (travaux, matériel, stock de départ…), calculé depuis les postes du dossier.<br /><br />
                <b>Apport exigé</b> — la part du budget que le candidat doit financer sur fonds propres, sans emprunt.<br /><br />
                <b>Endettement</b> — la part du budget couverte par de la dette (prêt bancaire, prêt subordonné…), en % du budget. Le <b>plafond</b> est la limite fixée par le réseau (réglée dans le Référentiel) : au-delà, le montage est jugé trop risqué.
              </Help>
            </div>
            {c && d && ([
              ['Statut', String(d.v.statut ?? '—'), ''],
              ['Surface', c.surface.toLocaleString('fr-BE') + ' m²', ''],
              ['CA plan', fmtE(c.caM) + ' / mois', ''],
              [c.nbAffines ? 'Budget affiné' : 'Budget reconstitué', fmtE(c.budget) + (c.nbAffines ? ` (réf. ${fmtE(c.budgetRef)})` : ''), ''],
              ['Apport exigé', fmtE(c.apport), ''],
              ['Endettement', c.endet.toFixed(1).replace('.', ',') + ' % / plafond ' + plafond + ' %', c.endet > plafond ? '#9B2C2C' : '#1A6629'],
            ] as const).map(([l, v, col]) => (
              <div key={l} style={{ display: 'flex', justifyContent: 'space-between', gap: 10, fontSize: '12.5px', padding: '7px 0', borderBottom: '1px dashed rgba(34,34,34,.08)' }}>
                <span style={{ color: '#7A736A' }}>{l}</span><b style={{ whiteSpace: 'nowrap', color: col || '#1C1A17' }}>{v}</b>
              </div>
            ))}
            {/* L'investissement vit dans son propre onglet (séparation demandée) :
                ici, seulement l'état de publication + le raccourci. */}
            {d && (
              <div style={{ background: d.sim.scenario_publie_at ? '#F0F6F1' : '#FBF6EC', border: `1px solid ${d.sim.scenario_publie_at ? '#CDE3D2' : '#EAD9B8'}`, borderRadius: 11, padding: '10px 12px', marginTop: 12 }}>
                <div style={{ fontSize: '11px', lineHeight: 1.5, color: d.sim.scenario_publie_at ? '#1A6629' : '#8A6215' }}>
                  {d.sim.scenario_publie_at
                    ? <>✓ Scénario publié le <b>{String(d.sim.scenario_publie_at).slice(0, 16).replace('T', ' à ')}</b> — {fmtE(Number(d.sim.investissement_total ?? 0))}, lu par l'espace candidat.</>
                    : 'Aucun scénario publié : l’espace candidat ne voit pas encore ce montage.'}
                </div>
                <button onClick={() => allerTab('invest')} style={{ display: 'block', width: '100%', marginTop: 9, background: 'none', border: '1px solid rgba(34,34,34,.18)', color: '#5C5852', borderRadius: 8, padding: 9, fontSize: '12px', fontWeight: 400, fontFamily: 'inherit', cursor: 'pointer' }}>
                  Ouvrir l'Investissement →
                </button>
              </div>
            )}
          </div>
          {/* Candidats rattachés — dans la synthèse, plus dans l'identification. */}
          {d && (() => {
            const ville = String(d.v.ville ?? '').trim().toLowerCase()
            const linked = ville ? candidates.filter((cd) => (cd.zone || '').trim().toLowerCase().startsWith(ville)) : []
            return (
              <div style={{ background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: '16px 18px' }}>
                <div style={{ fontSize: '13px', fontWeight: 400, marginBottom: 10, display: 'flex', alignItems: 'center', gap: 8 }}><span style={{ color: '#7A736A', display: 'inline-flex' }}><Ic d={IC_USERS} /></span>Candidats rattachés ({linked.length})</div>
                {linked.length === 0
                  ? <div style={{ fontSize: '12px', color: '#B8B2A8', lineHeight: 1.5 }}>Aucun candidat n'a choisi cette localisation.</div>
                  : (
                    <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                      {linked.map((cd) => (
                        <span key={cd.name} title={estFerme(cd) ? 'Parcours arrêté' : (stages[cd.stageIdx] ? `Étape ${cd.stageIdx + 1} · ${stages[cd.stageIdx]}` : '')}
                          style={{ display: 'inline-flex', alignItems: 'center', gap: 6, background: estFerme(cd) ? '#EDE7DE' : '#FBF9F5', border: '1px solid rgba(34,34,34,.12)', borderRadius: 8, padding: '5px 11px', fontSize: '11.5px', fontWeight: 400, color: estFerme(cd) ? '#7A736A' : '#1C1A17' }}>
                          {cd.name}
                          <small style={{ color: estFerme(cd) ? '#9B2C2C' : '#B8B2A8', fontWeight: 400 }}>{estFerme(cd) ? 'arch.' : `${cd.stageIdx + 1}/${Math.max(stages.length, cd.stageIdx + 1)}`}</small>
                        </span>
                      ))}
                    </div>
                  )}
              </div>
            )
          })()}
          {!wiz && <button onClick={() => setTab('reseau')} title="Fixe pour toutes les implantations — réglé une fois" style={{ display: 'flex', alignItems: 'center', gap: 9, color: '#7A736A', cursor: 'pointer', background: 'none', border: 'none', textAlign: 'left', fontFamily: 'inherit', padding: '2px 6px' }}>
            <span style={{ width: 32, height: 32, borderRadius: 8, background: '#EDE7DE', display: 'flex', alignItems: 'center', justifyContent: 'center', color: '#7A736A', flex: '0 0 auto' }}><Ic d={IC_GEAR} /></span>
            <span style={{ fontSize: '11px', lineHeight: 1.35 }}><b style={{ display: 'block', color: '#5C5852', fontSize: '12px' }}>Référentiel réseau (verrouillé)</b></span>
          </button>}
        </div>

        <main style={{ minWidth: 0 }}>
          {!d && <div style={{ ...card, color: '#B8B2A8', fontSize: '13px' }}>Chargement de l'implantation…</div>}
          {/* Photos de l'emplacement : elles font une page du dossier PDF. Six au
              plus, envoyées dès le choix du fichier, légende modifiable. */}
          {d && (!wiz || et.k === 'photos') && (() => {
            const photos = (d.files ?? []).filter((f) => f.key === 'photo')
            return (
              <div style={card}>
                <h3 style={{ fontSize: '15px', fontWeight: 400, display: 'flex', alignItems: 'center', gap: 10, margin: 0, flexWrap: 'wrap' }}>
                  Photos pour le dossier <span style={mono}>crm_loc_files · photo</span>
                  <span style={{ marginLeft: 'auto', fontSize: '11.5px', color: '#7A736A', fontWeight: 400 }}>{photos.length} / 6</span>
                </h3>
                <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(170px, 1fr))', gap: 12, marginTop: 14 }}>
                  {photos.map((f) => (
                    <div key={f.id} style={{ border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, overflow: 'hidden', background: '#FBF9F5' }}>
                      <a href={f.url} target="_blank" rel="noreferrer" title="Ouvrir la photo" style={{ display: 'block', height: 118, background: `#E6E0D8 center/cover no-repeat url("${f.url}")` }} />
                      <div style={{ display: 'flex', alignItems: 'center', gap: 6, padding: 6 }}>
                        <input className="crm-in" defaultValue={f.name} placeholder="légende" title="Légende imprimée sous la photo"
                          onBlur={(e) => void legender(f, e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') (e.target as HTMLInputElement).blur() }}
                          style={{ ...inpS, flex: 1, minWidth: 0, padding: '5px 8px', fontSize: '11.5px', fontWeight: 400, background: '#fff' }} />
                        <button onClick={() => void retirer(f)} title="Retirer cette photo" style={{ border: 'none', background: '#EDE7DE', color: '#7A736A', borderRadius: 999, width: 22, height: 22, cursor: 'pointer', fontSize: '11px', lineHeight: 1, padding: 0, flex: '0 0 auto' }}>✕</button>
                      </div>
                    </div>
                  ))}
                  {photos.length < 6 && (
                    <label title="JPEG, PNG ou WebP, 8 Mo max." style={{ display: 'flex', alignItems: 'center', justifyContent: 'center', minHeight: 160, border: `1.5px dashed ${ACCENT}`, borderRadius: 12, color: ACCENT, fontSize: '12.5px', fontWeight: 400, cursor: upKey ? 'wait' : 'pointer', background: '#fff', opacity: upKey ? 0.6 : 1, textAlign: 'center', padding: 10 }}>
                      {upKey === 'photo' ? 'Envoi…' : '+ Ajouter une photo'}
                      <input type="file" accept="image/jpeg,image/png,image/webp" disabled={!!upKey} style={{ display: 'none' }}
                        onChange={(e) => { const f = e.target.files?.[0] ?? null; e.target.value = ''; void joindre('photo', f) }} />
                    </label>
                  )}
                </div>
              </div>
            )
          })()}
          {/* Barre de complétude globale : où en est le dossier, en un regard. */}
          {d && compl && (
            <div style={{ display: 'flex', alignItems: 'center', gap: 10, margin: '2px 2px 14px' }}>
              <div style={{ flex: 1, height: 7, borderRadius: 8, background: '#E6E0D8', overflow: 'hidden' }}>
                <div style={{ width: compl.pct + '%', height: '100%', background: ACCENT, borderRadius: 8, transition: 'width .3s' }} />
              </div>
              <b style={{ fontSize: '12px', color: ACCENT, whiteSpace: 'nowrap' }}>Dossier complété à {compl.pct} %</b>
            </div>
          )}
          {d && compl && SECTIONS.map((s, i) => {
            if (wiz && et.sec !== s.id) return null
            const p = compl.per[s.id]
            const open = wiz || openSec === s.id
            return (
              <div key={s.id} id={'impl-' + s.id} style={{ ...card, padding: 0, overflow: 'hidden', marginBottom: 10 }}>
                <button onClick={() => setOpenSec(open ? '' : s.id)} style={{ width: '100%', display: 'flex', alignItems: 'center', gap: 10, padding: '14px 18px', border: 'none', background: 'none', cursor: 'pointer', fontFamily: FONT, textAlign: 'left' }}>
                  <span style={{ color: '#B8B2A8', width: 14, flex: '0 0 auto' }}>{open ? '▾' : '▸'}</span>
                  <b style={{ fontSize: '13.5px', color: '#1C1A17' }}>{i + 1} · {s.titre}</b>
                  <span style={mono}>{s.table}</span>
                  {secBadge(p)}
                </button>
                {/* Fermée et incomplète : la ligne « Manque : … » dit quoi remplir. */}
                {!open && p.missing.length > 0 && (
                  <div style={{ padding: '0 18px 13px 42px', fontSize: '11.5px', color: '#8A6215' }}>
                    Manque : <b>{p.missing.slice(0, 4).join(' · ')}</b>{p.missing.length > 4 ? ` · +${p.missing.length - 4} autres` : ''}
                  </div>
                )}
                {open && (
                  <div style={{ padding: '0 18px 18px 42px', borderTop: '1px solid #FBF9F5', paddingTop: 14 }}>
                    <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(240px, 1fr))', gap: '14px 22px' }}>{s.champs.map(field)}</div>
                  </div>
                )}
              </div>
            )
          })}

        </main>
      </div>
      )}

      {/* Onglet Investissement : le simulateur du dossier, séparé de la fiche
          (décision client). Montants recalculés en direct, apport saisissable,
          publication vers l'espace candidat. */}
      {tab === 'invest' && d && c && (
        <>
        <div style={card}>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(240px, 1fr))', gap: '14px 22px' }}>
            {([['investissement_total', 'Investissement total', fmtE(c.budget)],
              ['credit_montant', 'Crédit bancaire', fmtE(c.credit)],
              ['leasing_montant', 'Leasing matériel', fmtE(c.leasing)],
              ['apport_exige', 'Apport exigé', fmtE(c.apport)],
              ['pret_marque', 'Prêt de la marque', fmtE(c.pret)],
              ['charge_mensuelle', 'Charge mensuelle', fmtE(c.charge)],
              ['taux_endettement', 'Taux d’endettement (leasing exclu)', c.endet.toFixed(1).replace('.', ',') + ' %']] as const).map(([colName, lib, val]) => (
              <div key={colName}>
                <label style={{ display: 'block', fontSize: '11px', color: '#7A736A', fontWeight: 400, marginBottom: 4 }}>{lib}<span style={{ ...mono, display: 'block', marginTop: 1 }}>crm_loc_{colName}</span></label>
                <input readOnly value={val} style={{ ...inpS, background: '#F4F6F4', borderStyle: 'dashed', color: c.endet > plafond && colName === 'taux_endettement' ? '#9B2C2C' : '#1A6629' }} />
              </div>
            ))}
            {field(['apport_candidat', 'Apport du candidat', 'money', '€', ''])}
          </div>
          {/* Produits bancaires du décompte du DIP : sans apport, mais dans l'investissement global du projet. */}
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(240px, 1fr))', gap: '14px 22px', marginTop: 14, paddingTop: 14, borderTop: '1px solid #E6E0D8' }}>
            {([['Garantie locative', c.garantie, num(d.v.garantie_locative) > 0 ? 'celle du bail' : 'référentiel réseau (pas de garantie au bail)'],
              ['Ligne de crédit opérationnelle', c.ligneCredit, 'référentiel réseau'],
              ['Investissement global du projet', c.global, 'investissement total + produits bancaires — le total du DIP']] as const).map(([lib, val, aide]) => (
              <div key={lib} title={aide}>
                <label style={{ display: 'block', fontSize: '11px', color: '#7A736A', fontWeight: 400, marginBottom: 4 }}>{lib}</label>
                <input readOnly value={fmtE(val)} style={{ ...inpS, background: '#F4F6F4', borderStyle: 'dashed', color: '#1A6629' }} />
              </div>
            ))}
          </div>
          <div style={{ display: 'flex', alignItems: 'center', gap: 12, marginTop: 16, flexWrap: 'wrap', borderTop: '1px solid #FBF9F5', paddingTop: 14 }}>
            <span style={{ fontSize: '12px', color: d.sim.scenario_publie_at ? '#1A6629' : '#7A736A' }}>
              {d.sim.scenario_publie_at
                ? <>✓ Dernier scénario publié le <b>{String(d.sim.scenario_publie_at).slice(0, 16).replace('T', ' à ')}</b> — {fmtE(Number(d.sim.investissement_total ?? 0))} d'investissement, lu par l'espace candidat.</>
                : 'Aucun scénario publié : l’espace candidat ne voit pas encore ce montage.'}
            </span>
            <button disabled={pubBusy} onClick={async () => {
              if (dirty) { setMsg('Enregistrez d’abord vos modifications.'); return }
              setPubBusy(true)
              const sim = await publishImplScenario(String(d.v.id))
              setPubBusy(false)
              if (sim) { setD((x) => (x ? { ...x, sim } : x)); setMsg('✓ Scénario publié') }
              else setMsg('Échec de la publication.')
            }} style={{ marginLeft: 'auto', background: '#1A6629', color: '#fff', border: 'none', borderRadius: 8, padding: '9px 18px', fontSize: '12.5px', fontWeight: 400, fontFamily: 'inherit', cursor: 'pointer', opacity: pubBusy ? 0.6 : 1 }}>
              {pubBusy ? 'Publication…' : <span style={{ display: 'inline-flex', alignItems: 'center', gap: 7, justifyContent: 'center' }}><Ic d={IC_SEND} size={13} />Publier le scénario</span>}
            </button>
          </div>
        </div>

        {/* Détail des postes : la décomposition du budget de CE dossier. Les
            montants viennent du Catalogue (Σ qty × prix net) ; les modules ne
            comptent que si le compteur du dossier les active. Lecture seule —
            l'édition se fait dans l'onglet Catalogue des postes. */}
        <div style={card}>
          <h3 style={{ fontSize: '15px', fontWeight: 400, display: 'flex', alignItems: 'center', gap: 10, margin: 0, flexWrap: 'wrap' }}>
            Détail des postes du catalogue <span style={mono}>crm_loc_ref_postes · crm_loc_ref_lignes</span>
            {!wiz && <button onClick={() => setTab('catalogue')} style={{ marginLeft: 'auto', flex: '0 0 auto', border: '1px solid rgba(34,34,34,.18)', background: 'none', color: '#5C5852', borderRadius: 8, padding: '6px 14px', fontSize: '11.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>
              Modifier dans le Catalogue des postes →
            </button>}
          </h3>
          {(() => {
            const finLbl: Record<string, string> = { credit: 'Crédit', leasing: 'Leasing', garantie: 'Garantie locative', ligne_credit: 'Ligne de crédit', pret_marque: 'Prêt de la marque' }
            const ecart = (x: number) => x === 0 ? <span style={{ color: '#B8B2A8' }}>0 €</span> : <span style={{ color: x < 0 ? '#1A6629' : '#9B2C2C', fontWeight: 400 }}>{x < 0 ? '− ' : '+ '}{fmtE(Math.abs(x))}</span>
            return (
              <div style={{ marginTop: 14 }}>
                {/* En-tête de colonnes — largeurs FIXES, alignées ligne à ligne. */}
                <div style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '0 2px 6px', borderBottom: '1px solid #E6E0D8' }}>
                  <span style={{ flex: 1, ...th, padding: 0, border: 'none' }}>Poste</span>
                  <span style={{ width: 118, flex: '0 0 auto', ...th, padding: 0, border: 'none', textAlign: 'center' }}>Financement</span>
                  <span style={{ width: 96, flex: '0 0 auto', ...th, padding: 0, border: 'none', textAlign: 'right' }}>Référentiel</span>
                  <span style={{ width: 112, flex: '0 0 auto', ...th, padding: 0, border: 'none', textAlign: 'right' }}>Réel du projet</span>
                  <span style={{ width: 96, flex: '0 0 auto', ...th, padding: 0, border: 'none' }}>Source</span>
                  <span style={{ width: 88, flex: '0 0 auto', ...th, padding: 0, border: 'none', textAlign: 'right' }}>Écart</span>
                </div>
                {c.postes.filter((x) => !(x.p.code === 'provision' && !(eff('provision_pct') > 0))).map(({ p, exclu, ref, retenu, ovr }) => {
                  const isProv = p.code === 'provision'
                  const key = 'poste:' + p.code
                  const pieces = (d.files ?? []).filter((f) => f.key === key)
                  return (
                    <div key={p.code}>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '7px 2px', borderBottom: '1px solid #FBF9F5', opacity: exclu ? 0.45 : 1 }}>
                      <span style={{ flex: 1, minWidth: 0 }}>
                        <b style={{ fontSize: '12.5px', color: '#1C1A17', display: 'block', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{p.libelle}{p.module ? <span style={{ marginLeft: 8, fontSize: '10px', fontWeight: 400, background: '#EDE7DE', color: '#7A736A', borderRadius: 8, padding: '2px 9px' }}>module</span> : null}</b>
                        <span style={{ fontSize: '10.5px', color: '#B8B2A8' }}>{isProv ? `provision_pct du référentiel (${eff('provision_pct')} %)` : `${p.lignes.length} ligne${p.lignes.length > 1 ? 's' : ''} au catalogue`}{exclu ? ' — module non activé' : ''}</span>
                      </span>
                      <span style={{ width: 118, flex: '0 0 auto', textAlign: 'center' }}>
                        <span style={{ fontSize: '10.5px', fontWeight: 400, background: p.financement === 'leasing' ? '#EAF0F9' : '#F9EEF0', color: p.financement === 'leasing' ? '#2E5FA6' : ACCENT, borderRadius: 8, padding: '3px 10px', whiteSpace: 'nowrap' }}>{finLbl[p.financement] ?? p.financement}</span>
                      </span>
                      <span style={{ width: 96, flex: '0 0 auto', fontSize: '12.5px', fontWeight: ovr ? 400 : 400, color: ovr ? '#B8B2A8' : '#1C1A17', textAlign: 'right', fontVariantNumeric: 'tabular-nums', textDecoration: exclu ? 'line-through' : 'none' }}>{fmtE(ref)}</span>
                      <span style={{ width: 112, flex: '0 0 auto' }}>
                        {isProv || exclu
                          ? <span style={{ display: 'block', textAlign: 'right', fontSize: '12.5px', fontWeight: 400, fontVariantNumeric: 'tabular-nums', color: isProv ? '#1C1A17' : '#B8B2A8' }}>{isProv ? fmtE(retenu) : '—'}</span>
                          : <input type="number" step="any" className="crm-in" placeholder="référentiel" value={ovr ? ovr.valeur : ''}
                              onChange={(e) => { const t = e.target.value; setOvr(key, t === '' ? null : { valeur: Number(t), unit: 'eur', source: ovr?.source ?? 'devis' }) }}
                              style={{ ...inpS, padding: '6px 9px', fontSize: '12.5px', textAlign: 'right', background: ovr ? '#FBF9F5' : '#fff', fontWeight: ovr ? 400 : 400 }} />}
                      </span>
                      <span style={{ width: 96, flex: '0 0 auto' }}>
                        {ovr && !isProv
                          ? <select className="crm-in" value={ovr.source} onChange={(e) => setOvr(key, { ...ovr, source: e.target.value as ImplOverride['source'] })}
                              style={{ ...inpS, padding: '5px 6px', fontSize: '11px', appearance: 'auto', cursor: 'pointer' }}>
                              {(['devis', 'facture', 'estimation'] as const).map((k) => <option key={k} value={k}>{SOURCE_LABEL[k]}</option>)}
                            </select>
                          : <span style={{ fontSize: '10.5px', fontWeight: 400, background: '#EDE7DE', color: '#7A736A', borderRadius: 8, padding: '3px 10px' }}>référentiel</span>}
                      </span>
                      <span style={{ width: 88, flex: '0 0 auto', fontSize: '12px', textAlign: 'right', fontVariantNumeric: 'tabular-nums' }}>{exclu ? '' : ovr || isProv ? ecart(Math.round(retenu - ref)) : <span style={{ color: '#D2CCC2' }}>—</span>}</span>
                    </div>
                    {/* Le devis derrière le chiffre : son numéro, son fournisseur, son PDF.
                        N'apparaît qu'une fois un réel saisi (ou une pièce déjà jointe) :
                        un poste au référentiel n'a pas de devis à documenter. */}
                    {!exclu && !isProv && (ovr || pieces.length > 0) && (
                      <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '6px 2px 9px 18px', borderBottom: '1px solid #FBF9F5', background: '#FBF9F5', flexWrap: 'wrap' }}>
                        <span style={{ fontSize: '10px', letterSpacing: '.08em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 400, flex: '0 0 auto' }}>{SOURCE_LABEL[ovr?.source ?? 'devis']}</span>
                        <input className="crm-in" placeholder="n° de devis" value={ovr?.devisNo ?? ''} disabled={!ovr}
                          onChange={(e) => ovr && setOvr(key, { ...ovr, devisNo: e.target.value })}
                          style={{ ...inpS, width: 150, padding: '5px 9px', fontSize: '12px', fontWeight: 400 }} />
                        <input className="crm-in" placeholder="fournisseur" list="impl-fournisseurs" value={ovr?.fournisseur ?? ''} disabled={!ovr}
                          onChange={(e) => ovr && setOvr(key, { ...ovr, fournisseur: e.target.value })}
                          style={{ ...inpS, width: 230, padding: '5px 9px', fontSize: '12px', fontWeight: 400 }} />
                        {pieces.map((f) => (
                          <span key={f.id} style={{ display: 'inline-flex', alignItems: 'center', gap: 6, fontSize: '11.5px', background: '#fff', border: '1px solid rgba(34,34,34,.14)', borderRadius: 8, padding: '4px 6px 4px 11px', maxWidth: 260 }}>
                            <a href={f.url} target="_blank" rel="noreferrer" title={`${f.name} · ${Math.round(f.size / 1024)} Ko`} style={{ color: '#1C1A17', textDecoration: 'none', fontWeight: 400, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>📎 {f.name}</a>
                            <button onClick={() => void retirer(f)} title="Retirer cette pièce" style={{ border: 'none', background: '#EDE7DE', color: '#7A736A', borderRadius: 999, width: 18, height: 18, cursor: 'pointer', fontSize: '11px', lineHeight: 1, padding: 0 }}>✕</button>
                          </span>
                        ))}
                        <label style={{ fontSize: '11.5px', fontWeight: 400, color: ACCENT, cursor: upKey ? 'wait' : 'pointer', border: `1px dashed ${ACCENT}`, borderRadius: 8, padding: '4px 12px', background: '#fff', opacity: upKey ? 0.6 : 1 }}>
                          {upKey === key ? 'Envoi…' : pieces.length ? '+ autre PDF' : 'Joindre le devis (PDF)'}
                          <input type="file" accept="application/pdf,.pdf" disabled={!!upKey} style={{ display: 'none' }}
                            onChange={(e) => { const f = e.target.files?.[0] ?? null; e.target.value = ''; void joindre(key, f) }} />
                        </label>
                      </div>
                    )}
                    </div>
                  )
                })}
                <datalist id="impl-fournisseurs">{fournisseursConnus.map((n) => <option key={n} value={n} />)}</datalist>
                {/* Les deux totaux, côte à côte : ce que le réseau estime, ce que le projet coûte. */}
                <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 14, marginTop: 14 }}>
                  <div style={{ background: '#FBF9F5', borderRadius: 11, padding: '11px 14px' }}>
                    <div style={{ fontSize: '9.5px', letterSpacing: '.1em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 400 }}>Budget référentiel</div>
                    <div style={{ fontSize: '18px', fontWeight: 400, color: '#7A736A', marginTop: 3, fontVariantNumeric: 'tabular-nums' }}>{fmtE(c.budgetRef)}</div>
                    {eff('provision_pct') > 0 && <div style={{ fontSize: '11px', color: '#B8B2A8' }}>provision incluse</div>}
                  </div>
                  <div style={{ background: '#F9EEF0', borderRadius: 11, padding: '11px 14px' }}>
                    <div style={{ fontSize: '9.5px', letterSpacing: '.1em', textTransform: 'uppercase', color: ACCENT, fontWeight: 400 }}>Budget affiné — celui qui compte</div>
                    <div style={{ fontSize: '18px', fontWeight: 400, color: ACCENT, marginTop: 3, fontVariantNumeric: 'tabular-nums' }}>{fmtE(c.budget)}</div>
                    <div style={{ fontSize: '11px', color: '#7A736A' }}>
                      {c.nbAffines === 0 ? 'aucune surcharge : identique au référentiel' : <>{ecart(Math.round(c.budget - c.budgetRef))} · {c.postes.filter((x) => x.ovr && !x.exclu).length} poste{c.postes.filter((x) => x.ovr && !x.exclu).length > 1 ? 's' : ''} affiné{c.postes.filter((x) => x.ovr && !x.exclu).length > 1 ? 's' : ''}</>}
                    </div>
                  </div>
                </div>
                {/* Les pièces qui ne se rattachent à aucun poste (bail, plan, offre de
                    la banque) : elles s'impriment aussi en annexe du dossier. */}
                {(() => {
                  const libres = (d.files ?? []).filter((f) => !f.key)
                  const total = (d.files ?? []).filter((f) => f.key !== 'photo').length
                  return (
                    <div style={{ marginTop: 14, borderTop: '1px solid #E6E0D8', paddingTop: 12, display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
                      <span style={{ fontSize: '12px', color: '#5C5852', flex: '0 0 auto' }}>
                        <b>📎 Annexes</b> — {total === 0 ? 'aucune pièce jointe' : `${total} pièce${total > 1 ? 's' : ''} jointe${total > 1 ? 's' : ''}`}
                      </span>
                      {libres.map((f) => (
                        <span key={f.id} style={{ display: 'inline-flex', alignItems: 'center', gap: 6, fontSize: '11.5px', background: '#fff', border: '1px solid rgba(34,34,34,.14)', borderRadius: 8, padding: '4px 6px 4px 11px', maxWidth: 260 }}>
                          <a href={f.url} target="_blank" rel="noreferrer" title={`${f.name} · ${Math.round(f.size / 1024)} Ko`} style={{ color: '#1C1A17', textDecoration: 'none', fontWeight: 400, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>📎 {f.name}</a>
                          <button onClick={() => void retirer(f)} title="Retirer cette pièce" style={{ border: 'none', background: '#EDE7DE', color: '#7A736A', borderRadius: 999, width: 18, height: 18, cursor: 'pointer', fontSize: '11px', lineHeight: 1, padding: 0 }}>✕</button>
                        </span>
                      ))}
                      <label style={{ fontSize: '11.5px', fontWeight: 400, color: '#1C1A17', cursor: upKey ? 'wait' : 'pointer', border: '1px dashed transparent', borderRadius: 8, padding: '4px 12px', background: '#EDE7DE', marginLeft: 'auto', opacity: upKey ? 0.6 : 1 }}>
                        {upKey === '' ? 'Envoi…' : '+ Joindre une autre pièce (PDF)'}
                        <input type="file" accept="application/pdf,.pdf" disabled={!!upKey} style={{ display: 'none' }}
                          onChange={(e) => { const f = e.target.files?.[0] ?? null; e.target.value = ''; void joindre('', f) }} />
                      </label>
                    </div>
                  )
                })()}
              </div>
            )
          })()}
        </div>
        </>
      )}
      {tab === 'invest' && (!d || !c) && <div style={{ ...card, color: '#B8B2A8', fontSize: '13px' }}>Chargement de l'implantation…</div>}

      {/* Onglet Exploitation : le compte d'exploitation prévisionnel du dossier —
          les % du référentiel réseau appliqués au CA annuel plan, le loyer réel
          du bail, puis la charge financière du scénario d'investissement. */}
      {tab === 'exploit' && d && c && (() => {
        const caA = c.caA
        const pctOf = (v: number) => (caA > 0 ? (v / caA * 100).toFixed(1).replace('.', ',') + ' %' : '—')
        const row = (lib: string, sub: string, pctTxt: string, an: number, opts?: { bold?: boolean; color?: string; neg?: boolean; ctrl?: React.ReactNode; indent?: boolean; bg?: string; pcmn?: string; key?: string }) => (
          <div key={opts?.key ?? lib} style={{ display: 'flex', alignItems: 'center', gap: 12, padding: opts?.bold ? '9px 2px' : '6px 2px', paddingLeft: opts?.indent ? 20 : 2, borderBottom: '1px solid #FBF9F5', background: opts?.bg }}>
            <span style={{ flex: 1, minWidth: 0 }}>
              <span style={{ fontSize: opts?.bold ? '13px' : '12.5px', fontWeight: opts?.bold ? 400 : 400, color: opts?.color ?? '#1C1A17', display: 'block' }}>{lib}</span>
              {sub && <span style={{ fontSize: '10.5px', color: '#B8B2A8' }}>{sub}</span>}
            </span>
            {/* Colonnes FIXES : PCMN, réel du projet, % du CA, € / an, € / mois — alignées ligne à ligne. */}
            <span style={{ width: 52, flex: '0 0 auto', fontSize: '11px', color: '#B8B2A8', fontFamily: 'ui-monospace,monospace' }}>{opts?.pcmn ?? ''}</span>
            <span style={{ width: 168, flex: '0 0 auto' }}>{opts?.ctrl ?? null}</span>
            <span style={{ width: 66, flex: '0 0 auto', fontSize: '11.5px', color: '#7A736A', textAlign: 'right', fontVariantNumeric: 'tabular-nums' }}>{pctTxt}</span>
            <span style={{ width: 112, flex: '0 0 auto', fontSize: opts?.bold ? '13.5px' : '12.5px', fontWeight: 400, textAlign: 'right', fontVariantNumeric: 'tabular-nums', color: opts?.color ?? '#1C1A17' }}>{(opts?.neg || an < 0 ? '− ' : '') + fmtE(Math.abs(an))}</span>
            <span style={{ width: 96, flex: '0 0 auto', fontSize: '11.5px', color: '#7A736A', textAlign: 'right', fontVariantNumeric: 'tabular-nums' }}>{(opts?.neg || an < 0 ? '− ' : '') + fmtE(Math.abs(an) / 12)} / m</span>
          </div>
        )
        /* Le contrôle « réel » d'une ligne : un montant en € / an ou un %, et le retour au référentiel. */
        const ctrl = (x: typeof c.exploit[number]) => {
          const key = 'exploit:' + x.k
          const o = x.ovr
          return (
            <span style={{ display: 'flex', gap: 5, alignItems: 'center' }}>
              <input type="number" step="any" className="crm-in" placeholder="réel" value={o ? o.valeur : ''}
                onChange={(e) => { const t = e.target.value; setOvr(key, t === '' ? null : { valeur: Number(t), unit: o?.unit ?? 'eur', source: o?.source ?? 'devis' }) }}
                style={{ ...inpS, padding: '5px 8px', fontSize: '12px', textAlign: 'right', width: 92, background: o ? '#FBF9F5' : '#fff', fontWeight: o ? 400 : 400 }} />
              <select className="crm-in" value={o?.unit ?? 'eur'} disabled={!o} onChange={(e) => o && setOvr(key, { ...o, unit: e.target.value as ImplOverride['unit'] })}
                title={o ? 'Unité du réel' : 'Saisissez un réel d’abord'}
                style={{ ...inpS, padding: '5px 4px', fontSize: '11px', width: 66, appearance: 'auto', cursor: o ? 'pointer' : 'default', opacity: o ? 1 : 0.5 }}>
                <option value="eur">€ / an</option><option value="pct">% CA</option>
              </select>
            </span>
          )
        }
        return (
          <div style={card}>
            <h3 style={{ fontSize: '15px', fontWeight: 400, display: 'flex', alignItems: 'center', gap: 10, margin: 0, flexWrap: 'wrap' }}>
              Compte d'exploitation prévisionnel
              {!wiz && <button onClick={() => setTab('reseau')} style={{ marginLeft: 'auto', flex: '0 0 auto', border: '1px solid rgba(34,34,34,.18)', background: 'none', color: '#5C5852', borderRadius: 8, padding: '6px 14px', fontSize: '11.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>
                Régler la structure dans le Référentiel →
              </button>}
            </h3>
            {caA <= 0 ? (
              <div style={{ fontSize: '13px', color: '#8A6215', background: '#FBF6EC', border: '1px solid #EAD9B8', borderRadius: 11, padding: '12px 15px', marginTop: 14 }}>
                ⚠ <b>CA annuel plan</b> non renseigné (section « Plan de CA » du dossier).
              </div>
            ) : (
              <div style={{ marginTop: 14 }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '0 2px 6px', borderBottom: '1px solid #E6E0D8' }}>
                  <span style={{ flex: 1, ...th, padding: 0, border: 'none' }}>Ligne</span>
                  <span style={{ width: 52, flex: '0 0 auto', ...th, padding: 0, border: 'none' }}>PCMN</span>
                  <span style={{ width: 168, flex: '0 0 auto', ...th, padding: 0, border: 'none' }}>Réel du projet</span>
                  <span style={{ width: 66, flex: '0 0 auto', ...th, padding: 0, border: 'none', textAlign: 'right' }}>% du CA</span>
                  <span style={{ width: 112, flex: '0 0 auto', ...th, padding: 0, border: 'none', textAlign: 'right' }}>€ / an</span>
                  <span style={{ width: 96, flex: '0 0 auto', ...th, padding: 0, border: 'none', textAlign: 'right' }}>€ / mois</span>
                </div>
                {row('Chiffre d’affaires (plan)', 'CA annuel plan du dossier', '100 %', caA, { bold: true, pcmn: '70' })}
                {/* La structure du référentiel : rubriques (total), postes (réel du
                    projet), sous-totaux par formule — recalculés sur l'affiné. */}
                {c.pnl.map((it) => it.kind === 'rubrique' ? (
                  <div key={it.key}>
                    {row(it.libelle, '', pctOf(it.retenuAn), -it.retenuAn, { neg: true, bold: true, bg: '#FBF9F5', key: 'r:' + it.key })}
                    {it.lignes.map((x) => x.poste.special === 'loyer'
                      ? row(x.lib, x.duBail ? 'bail du dossier — loyer + charges par mois, hors TVA' : `bail non renseigné — estimation au % réseau (${x.refPct} %) en attendant`, pctOf(x.retenuAn), -x.retenuAn, { neg: true, indent: true, pcmn: x.poste.pcmn, key: 'l:' + x.k, ctrl: (
                          <span style={{ display: 'flex', gap: 5, alignItems: 'flex-end' }}>
                            {/* Deux cases côte à côte sans nom, c'est « c'est quoi ça ? » garanti :
                                chacune porte son libellé, même quand elle contient un chiffre. */}
                            {([['loyer_mensuel', 'Loyer / mois', 'Loyer mensuel hors charges, hors TVA'], ['charges_mensuelles', 'Charges / mois', 'Charges locatives mensuelles (0 si le bail n’en prévoit pas)']] as const).map(([col, lbl, tip]) => (
                              <label key={col} title={tip} style={{ display: 'flex', flexDirection: 'column', gap: 2, width: 80 }}>
                                <span style={{ fontSize: '9px', letterSpacing: '.06em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 400, whiteSpace: 'nowrap' }}>{lbl}</span>
                                <input type="number" step="any" className="crm-in" placeholder="—"
                                  value={d.v[col] == null || d.v[col] === '' ? '' : String(Number(d.v[col]))}
                                  onChange={(e) => { const t = e.target.value; patch((y) => { y.v[col] = t === '' ? null : Number(t) }) }}
                                  style={{ ...inpS, padding: '5px 8px', fontSize: '12px', textAlign: 'right', width: 80, background: d.v[col] == null || d.v[col] === '' ? '#fff' : '#FBF9F5', fontWeight: 400 }} />
                              </label>
                            ))}
                          </span>
                        ) })
                      : row(x.lib,
                          [x.ovr ? `réel du projet (${SOURCE_LABEL[x.ovr.source]}) — réf. ${x.refPct} % soit ${fmtE(x.refAn)}` : `réf. ${x.refPct} % du CA`, x.poste.description, x.poste.gestion].filter(Boolean).join(' · '),
                          pctOf(x.retenuAn), -x.retenuAn, { neg: true, indent: true, pcmn: x.poste.pcmn, key: 'l:' + x.k, ctrl: ctrl(x) }))}
                  </div>
                ) : (
                  row(it.libelle, it.formule, pctOf(it.retenuAn), it.retenuAn, { bold: true, color: ACCENT, bg: '#F9EEF0', key: 's:' + it.key })
                ))}
                {row(pnlLabels(d.reseau.pnl).ebitda, `chiffre d’affaires − toutes les rubriques — référentiel seul : ${pctOf(c.ebitdaRef)}`, pctOf(c.ebitda), c.ebitda, { bold: true, color: c.ebitda >= 0 ? '#1A6629' : '#9B2C2C', bg: '#F3F8F4' })}
                {row('Charge financière', 'crédit + leasing + prêt marque (plan de financement affiné)', pctOf(c.finA), -c.finA, { neg: true })}
                {row(pnlLabels(d.reseau.pnl).resultat, `${pnlLabels(d.reseau.pnl).ebitda} − charge financière`, pctOf(c.resultat), c.resultat, { bold: true, color: c.resultat >= 0 ? '#1A6629' : '#9B2C2C', bg: '#F3F8F4' })}
              </div>
            )}
          </div>
        )
      })()}
      {tab === 'exploit' && (!d || !c) && <div style={{ ...card, color: '#B8B2A8', fontSize: '13px' }}>Chargement de l'implantation…</div>}

      {/* Dernière étape : les trois formes du dossier imprimable (rien n'y est ressaisi). */}
      {wiz && tab === 'dossier' && (
        <div style={card}>
          <h3 style={{ fontSize: '15px', fontWeight: 400, margin: '0 0 6px' }}>Dossier imprimable</h3>
          <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 14 }}>{compl && <span style={{ fontSize: '12px', color: compl.pct >= 100 ? '#1A6629' : '#8A6215', fontWeight: 400 }}>Fiche complétée à {compl.pct} %</span>}<span style={{ marginLeft: 'auto' }}><ChoixLangueDossier lang={langDos} onChange={setLangDos} /></span></div>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 12 }}>
            {([['complet', 'Dossier complet', 'Toutes les pages + annexes (études, devis)'], ['synthese', 'Dossier 1 page', 'Identité, chiffres clés, financement, compte de résultat'], ['type', 'Dossier type', 'Première présentation au candidat, exploitation sur 3 ans']] as const).map(([m, lb, tip]) => (
              <button key={m} onClick={() => setDossier(m)} disabled={!d || !c}
                style={{ textAlign: 'left', border: '1px solid rgba(34,34,34,.12)', background: '#fff', borderRadius: 12, padding: '14px 16px', cursor: d && c ? 'pointer' : 'default', fontFamily: FONT, opacity: d && c ? 1 : 0.5 }}>
                <span style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: '14px', fontWeight: 400, color: '#1C1A17' }}><Ic d={IC_DOC} size={15} />{lb}</span>
                <span style={{ display: 'block', fontSize: '11.5px', color: '#7A736A', marginTop: 4 }}>{tip}</span>
              </button>
            ))}
          </div>
        </div>
      )}
      {wiz && (
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginTop: 18, paddingTop: 14, borderTop: '1px solid rgba(34,34,34,.08)' }}>
          <button onClick={() => setEtape((x) => Math.max(0, x - 1))} disabled={etape === 0}
            style={{ background: '#EDE7DE', border: '1px solid transparent', color: '#1C1A17', borderRadius: 8, padding: '10px 18px', fontSize: '13px', fontWeight: 400, fontFamily: FONT, cursor: etape === 0 ? 'default' : 'pointer', opacity: etape === 0 ? 0.4 : 1 }}>‹ Précédent</button>
          <span style={{ fontSize: '12px', color: '#7A736A' }}>Étape {etape + 1} sur {ETAPES_IMPL.length}</span>
          <span style={{ marginLeft: 'auto' }} />
          {etape < ETAPES_IMPL.length - 1
            ? <button onClick={() => { if (dirty) void save(); setEtape((x) => x + 1) }} style={{ background: ACCENT, color: '#fff', border: 'none', borderRadius: 8, padding: '10px 20px', fontSize: '13px', fontWeight: 400, fontFamily: FONT, cursor: 'pointer' }}>{dirty ? 'Enregistrer et suivant ›' : 'Suivant ›'}</button>
            : <button onClick={() => { if (dirty) void save().then(() => onCloseAssistant?.()); else onCloseAssistant?.() }} style={{ background: ACCENT, color: '#fff', border: 'none', borderRadius: 8, padding: '10px 20px', fontSize: '13px', fontWeight: 400, fontFamily: FONT, cursor: 'pointer' }}>{dirty ? 'Enregistrer et fermer' : 'Terminer'}</button>}
        </div>
      )}

      {dossier && d && c && <DossierImpl d={d} c={c} mode={dossier} langInitiale={langDos} onLang={setLangDos} candidats={candidates} stages={stages} editePar={userName} onClose={() => setDossier(false)} />}
    </div>
  )
  if (!wiz) return ecran
  // L'assistant : plein écran au-dessus de Gérer les emplacements (z-index 205 : au-dessus de « Éditer », 200).
  return createPortal(
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex: 205, display: 'flex', justifyContent: 'center', overflowY: 'auto', padding: '28px 16px' }}>
      <div onClick={fermerWiz} style={{ position: 'fixed', inset: 0, background: 'rgba(0,0,0,.42)', backdropFilter: 'blur(2px)' }} />
      <div style={{ position: 'relative', width: '100%', maxWidth: 1400, height: 'fit-content', background: '#fff', borderRadius: 12, padding: '22px 26px 24px', boxShadow: '0 30px 60px -20px rgba(0,0,0,.4)' }}>
        <button onClick={fermerWiz} aria-label="Fermer" title="Fermer (Échap)" style={{ position: 'absolute', top: 14, right: 14, width: 30, height: 30, border: 'none', background: '#EDE7DE', borderRadius: 8, cursor: 'pointer', fontSize: '15px', color: '#5C5852', zIndex: 1 }}>✕</button>
        {ecran}
      </div>
    </div>,
    document.body,
  )
}

/* Onglet « Référentiel » : le fixe réseau, réglé une fois. Défauts numériques
 * éditables par un administrateur ; prix au m² et fournisseurs réseau en lecture. */
function ReseauTab({ reseau, onSaved, partie }: { reseau: ImplReseau; onSaved: (r: ImplReseau) => void; partie: 'pnl' | 'financement' | 'references' }) {
  // Édition ouverte à tous les utilisateurs connectés (décision client) —
  // même règle que le catalogue des postes, l'audit serveur trace les écritures.
  const isAdmin = true
  const [ref, setRef] = useState<Record<string, number | string>>({ ...reseau.ref })
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState('')
  useEffect(() => { setRef({ ...reseau.ref }) }, [reseau])
  const save = async () => {
    setBusy(true); setMsg('')
    const r = await saveImplReseau(ref)
    setBusy(false)
    if (r) { onSaved(r); setMsg('✓ Défauts réseau enregistrés') } else setMsg("Échec de l'enregistrement — vérifiez la connexion.")
  }
  // Étiquettes d'unités en colonne fixe : champs et unités alignés verticalement.
  const numField = (k: string, lib: string, unit: string) => (
    <div key={k} style={{ display: 'grid', gridTemplateColumns: '1fr 82px 62px', gap: 8, alignItems: 'center', padding: '7px 0', borderBottom: '1px solid #FBF9F5', fontSize: '12.5px' }}>
      <span>{lib}<span style={{ ...mono, display: 'block' }}>crm_loc_ref_{k}</span></span>
      <input type="number" step="any" disabled={!isAdmin} value={Number(ref[k] ?? 0)} onChange={(e) => setRef((x) => ({ ...x, [k]: Number(e.target.value) }))}
        style={{ fontFamily: FONT, fontSize: '12.5px', fontWeight: 400, background: isAdmin ? '#FBF9F5' : '#EDE7DE', border: '1px solid rgba(34,34,34,.12)', borderRadius: 8, padding: '5px 9px', width: '100%', boxSizing: 'border-box', textAlign: 'right' }} />
      <span style={{ fontSize: '11px', color: '#7A736A', whiteSpace: 'nowrap' }}>{unit}</span>
    </div>
  )
  const groups: [string, [string, string, string][]][] = [
    ['Conditions de financement', [['credit_taux', 'Taux du crédit', '% / an'], ['credit_duree_mois', 'Durée du crédit', 'mois'], ['leasing_taux', 'Taux du leasing', '% / an'], ['leasing_duree_mois', 'Durée du leasing', 'mois'], ['apport_credit_pct', 'Quotité d’apport — crédit', '%'], ['apport_leasing_pct', 'Quotité d’apport — leasing', '%'], ['pret_marque_pct', 'Prêt de la marque', '% invest.'], ['pret_marque_taux', 'Taux du prêt de la marque', '% / an'], ['pret_marque_duree_mois', 'Durée du prêt de la marque', 'mois'], ['ligne_credit_montant', 'Ligne de crédit opérationnelle', '€'], ['garantie_locative_ref', 'Garantie locative (sans bail)', '€'], ['provision_pct', 'Provision pour imprévus', '% budget'], ['plafond_endettement', 'Plafond d’endettement', '%']]],
  ]
  return (
    <div>
      {/* Le compte de résultat (structure de l'exploitation) : pleine largeur,
          au-dessus des conditions de financement — c'est ce qu'on vient régler. */}
      {partie === 'pnl' && <div style={card}><PnlEditor pnl={reseau.pnl} onSaved={onSaved} /></div>}
      {partie !== 'pnl' && <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(360px, 1fr))', gap: 14, alignItems: 'start' }}>
        {partie === 'financement' && groups.map(([titre, items]) => (
          <div key={titre} style={card}>
            <h3 style={{ fontSize: '14px', fontWeight: 400, margin: '0 0 8px' }}>{titre}</h3>
            {items.map(([k, lib, unit]) => numField(k, lib, unit))}
          </div>
        ))}
        {partie === 'references' && <>
          <PrixM2Carte reseau={reseau} onSaved={onSaved} />
          <FournisseursCarte reseau={reseau} onSaved={onSaved} />
        </>}
      </div>}
      {partie === 'financement' && <>
      <div style={{ background: '#FBF6EC', border: '1px solid rgba(158,113,35,.25)', borderRadius: 10, padding: '10px 13px', fontSize: '11px', color: '#8A6215', lineHeight: 1.5, margin: '2px 0 12px' }}>⚠ Modifier le référentiel change les valeurs de <b>toutes</b> les implantations.</div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
        {msg && <span style={{ fontSize: '12px', fontWeight: 400, color: msg.startsWith('✓') ? '#1A6629' : '#9B2C2C' }}>{msg}</span>}
        {isAdmin && <button onClick={save} disabled={busy} style={{ marginLeft: 'auto', background: ACCENT, color: '#fff', border: 'none', borderRadius: 8, padding: '10px 20px', fontSize: '13px', fontWeight: 400, fontFamily: 'inherit', cursor: 'pointer', opacity: busy ? 0.6 : 1 }}>{busy ? 'Enregistrement…' : 'Enregistrer les défauts réseau'}</button>}
      </div>
      </>}
    </div>
  )
}

/* Prix de référence (client, 5 nov. 2026 : « mettre un champ éditable min et max », « même les noms doivent être
 * éditables, avec en plus la possibilité de mettre un fournisseur », « et une liste : forfait, m² ou mètre courant ») :
 * chaque ligne se corrige sur place et s'enregistre en quittant le champ (min ≤ max, vérifié par le serveur) ;
 * le fournisseur se tape ou se choisit parmi ceux déjà connus ; « ＋ Ajouter une ligne », ✕ la retire. */
const UNITES_PRIX: [string, string, string][] = [['m2', 'au m²', '€/m²'], ['ml', 'mètre courant', '€/ml'], ['forfait', 'forfait', '€']]
type EdPrix = { libelle: string; fournisseur: string; min: string; max: string }
function PrixM2Carte({ reseau, onSaved }: { reseau: ImplReseau; onSaved: (r: ImplReseau) => void }) {
  const [ed, setEd] = useState<Record<string, EdPrix>>({})
  const [etat, setEtat] = useState<Record<string, string>>({})
  const [focus, setFocus] = useState('')
  useEffect(() => {
    setEd(Object.fromEntries(reseau.prixM2.map((p) => [p.ouvrage, { libelle: p.libelle, fournisseur: p.fournisseur ?? '', min: String(p.prixMin), max: String(p.prixNet) }])))
  }, [reseau])
  const connus = useMemo(() => {
    const set = new Set<string>()
    reseau.fournisseurs.forEach((f) => { if (f.entreprise) set.add(f.entreprise); (f.choix ?? []).forEach((n) => set.add(n)) })
    reseau.prixM2.forEach((p) => { if (p.fournisseur) set.add(p.fournisseur) })
    reseau.postes.forEach((p) => p.lignes.forEach((l) => { if (l.fournisseur) set.add(l.fournisseur) }))
    set.delete('')
    return [...set].sort((a, b) => a.localeCompare(b, 'fr'))
  }, [reseau])
  const dire = (o: string, x: string) => setEtat((e) => ({ ...e, [o]: x }))
  const envoyer = async (o: string, body: Parameters<typeof saveImplPrixM2>[1]) => {
    dire(o, '…')
    const r = await saveImplPrixM2(o, body)
    if (r && !('error' in r)) { onSaved(r); dire(o, '✓') } else dire(o, r && 'message' in r && r.message ? '⚠ ' + r.message : '⚠ échec')
  }
  const enregistrer = (o: string) => {
    const v = ed[o], p = reseau.prixM2.find((x) => x.ouvrage === o)
    if (!v || !p) return
    const min = Number(v.min.replace(',', '.')), max = Number(v.max.replace(',', '.'))
    if (!Number.isFinite(min) || !Number.isFinite(max) || min < 0 || max < 0) { dire(o, '⚠ nombre'); return }
    if (min > max) { dire(o, '⚠ min > max'); return }
    if (!v.libelle.trim()) { dire(o, '⚠ nom vide'); return }
    const body: Parameters<typeof saveImplPrixM2>[1] = {}
    if (min !== p.prixMin || max !== p.prixNet) { body.prixMin = min; body.prixNet = max }
    if (v.libelle.trim() !== p.libelle) body.libelle = v.libelle.trim()
    if (v.fournisseur.trim() !== (p.fournisseur ?? '')) body.fournisseur = v.fournisseur.trim()
    if (Object.keys(body).length) void envoyer(o, body)
  }
  const maj = (o: string, k: keyof EdPrix, x: string) => { setEd((m) => ({ ...m, [o]: { ...m[o], [k]: x } })); dire(o, '') }
  const champ: React.CSSProperties = { boxSizing: 'border-box', fontFamily: 'inherit', fontSize: '12px', background: '#fff', border: '1px solid #E6E0D8', borderRadius: 8, padding: '4px 7px', height: 28 }
  const touche = (e: React.KeyboardEvent<HTMLInputElement>) => { if (e.key === 'Enter') (e.target as HTMLInputElement).blur() }
  const ajouter = async () => {
    const r = await addImplPrixM2('Nouvel ouvrage')
    if (r) { onSaved(r); if (r.nouveau) setFocus(r.nouveau) }
  }
  const retirer = async (p: ImplReseau['prixM2'][number]) => {
    if (!confirm(`Retirer « ${p.libelle} » des prix de référence ?`)) return
    const r = await deleteImplPrixM2(p.ouvrage)
    if (r) onSaved(r); else dire(p.ouvrage, '⚠ échec')
  }
  return (
    <div style={{ ...card, gridColumn: '1 / -1' }}>
      <h3 style={{ fontSize: '14px', fontWeight: 400, margin: '0 0 8px' }}>Prix de référence <span style={mono}>crm_loc_ref_prix_m2</span></h3>
      <datalist id="ref-prix-fournisseurs">{connus.map((n) => <option key={n} value={n} />)}</datalist>
      <div style={{ overflowX: 'auto' }}>
        <div style={{ minWidth: 820 }}>
          <div style={{ display: 'flex', gap: 6, alignItems: 'center', fontSize: '10.5px', color: '#7A736A', padding: '0 0 4px', borderBottom: '1px solid #E6E0D8' }}>
            {[
              <span key="o" style={{ flex: 1 }}>Ouvrage</span>,
              <span key="f" style={{ width: 180, flex: '0 0 auto' }}>Fournisseur</span>,
              <span key="u" style={{ width: 118, flex: '0 0 auto' }}>Unité</span>,
              <span key="mi" style={{ width: 70, flex: '0 0 auto', textAlign: 'right' }}>Min</span>,
              <span key="t" style={{ width: 10, flex: '0 0 auto' }} />,
              <span key="ma" style={{ width: 70, flex: '0 0 auto', textAlign: 'right' }}>Max</span>,
              <span key="ul" style={{ width: 36, flex: '0 0 auto' }} />,
              <span key="s" style={{ width: 80, flex: '0 0 auto', textAlign: 'right' }}>Surface</span>,
              <span key="x" style={{ width: 24, flex: '0 0 auto' }} />,
            ]}
          </div>
          {reseau.prixM2.map((p) => {
            const v = ed[p.ouvrage]
            if (!v) return null
            const u = UNITES_PRIX.find((x) => x[0] === (p.unite ?? 'm2')) ?? UNITES_PRIX[0]
            const st = etat[p.ouvrage] ?? ''
            return (
              <div key={p.ouvrage} style={{ display: 'flex', gap: 6, alignItems: 'center', padding: '4px 0', borderBottom: '1px solid #FBF9F5', fontSize: '12px' }}>
                <input value={v.libelle} aria-label="Ouvrage" autoFocus={focus === p.ouvrage} onFocus={(e) => { if (focus === p.ouvrage) { e.target.select(); setFocus('') } }}
                  onChange={(e) => maj(p.ouvrage, 'libelle', e.target.value)} onBlur={() => enregistrer(p.ouvrage)} onKeyDown={touche}
                  style={{ ...champ, flex: 1, minWidth: 0, fontWeight: 400 }} />
                <input value={v.fournisseur} aria-label="Fournisseur" list="ref-prix-fournisseurs" placeholder="—" maxLength={160}
                  onChange={(e) => maj(p.ouvrage, 'fournisseur', e.target.value)} onBlur={() => enregistrer(p.ouvrage)} onKeyDown={touche}
                  style={{ ...champ, width: 180, flex: '0 0 auto' }} />
                <select value={u[0]} aria-label="Unité" onChange={(e) => void envoyer(p.ouvrage, { unite: e.target.value })}
                  style={{ ...champ, width: 118, flex: '0 0 auto', padding: '4px 4px' }}>
                  {UNITES_PRIX.map(([k, lib]) => <option key={k} value={k}>{lib}</option>)}
                </select>
                <input type="text" inputMode="decimal" value={v.min} aria-label="Minimum" onChange={(e) => maj(p.ouvrage, 'min', e.target.value)}
                  onBlur={() => enregistrer(p.ouvrage)} onKeyDown={touche} style={{ ...champ, width: 70, flex: '0 0 auto', textAlign: 'right', fontWeight: 400 }} />
                <span style={{ width: 10, flex: '0 0 auto', textAlign: 'center', color: '#7A736A' }}>–</span>
                <input type="text" inputMode="decimal" value={v.max} aria-label="Maximum" onChange={(e) => maj(p.ouvrage, 'max', e.target.value)}
                  onBlur={() => enregistrer(p.ouvrage)} onKeyDown={touche} style={{ ...champ, width: 70, flex: '0 0 auto', textAlign: 'right', fontWeight: 400 }} />
                <span style={{ width: 36, flex: '0 0 auto', fontSize: '11px', color: '#7A736A' }}>{u[2]}</span>
                <span title={st.startsWith('⚠') ? st : p.surface} style={{ width: 80, flex: '0 0 auto', textAlign: 'right', fontSize: '11px', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', color: st.startsWith('⚠') ? '#9B2C2C' : st === '✓' ? '#1A6629' : '#7A736A' }}>{st && st !== '…' ? st : p.surface}</span>
                <button type="button" title="Retirer cette ligne" onClick={() => void retirer(p)}
                  style={{ width: 24, height: 24, flex: '0 0 auto', border: 'none', background: '#EDE7DE', borderRadius: 8, cursor: 'pointer', fontFamily: 'inherit', fontSize: '11px', color: '#5C5852', padding: 0 }}>✕</button>
              </div>
            )
          })}
        </div>
      </div>
      <button type="button" onClick={() => void ajouter()}
        style={{ marginTop: 10, background: '#EDE7DE', border: '1px solid transparent', borderRadius: 8, padding: '6px 12px', fontFamily: 'inherit', fontSize: '12px', color: '#1C1A17', cursor: 'pointer' }}>＋ Ajouter une ligne</button>
    </div>
  )
}

/* Fournisseurs réseau (client, 5 nov. 2026 : « une drop list avec la possibilité de rajouter des entrées ») : par corps
 * de métier, une liste des entreprises déjà proposées (crm_loc_ref_four_choix) ; « ＋ Ajouter… » en tape une nouvelle,
 * qui reste dans la liste ; ✕ la retire de la liste. Le choix s'enregistre aussitôt. */
const AJOUTER = '__ajouter__'
function FournisseursCarte({ reseau, onSaved }: { reseau: ImplReseau; onSaved: (r: ImplReseau) => void }) {
  const [saisie, setSaisie] = useState<Record<string, string | null>>({})
  const [etat, setEtat] = useState<Record<string, string>>({})
  const run = async (corps: string, body: { entreprise?: string; retirer?: string }) => {
    setEtat((e) => ({ ...e, [corps]: '…' }))
    const r = await saveImplFournisseur(corps, body)
    if (r) { onSaved(r); setEtat((e) => ({ ...e, [corps]: '✓' })) } else setEtat((e) => ({ ...e, [corps]: '⚠' }))
  }
  const valider = (corps: string) => {
    const n = (saisie[corps] ?? '').trim()
    setSaisie((s) => ({ ...s, [corps]: null }))
    if (n) void run(corps, { entreprise: n })
  }
  const ctl: React.CSSProperties = { width: 200, flex: '0 0 auto', boxSizing: 'border-box', fontFamily: 'inherit', fontSize: '12px', background: '#fff', border: '1px solid #E6E0D8', borderRadius: 8, padding: '4px 6px', height: 28 }
  const petit: React.CSSProperties = { width: 24, height: 24, flex: '0 0 auto', border: 'none', background: '#EDE7DE', borderRadius: 8, cursor: 'pointer', fontFamily: 'inherit', fontSize: '11px', color: '#5C5852', padding: 0 }
  return (
    <div style={card}>
      <h3 style={{ fontSize: '14px', fontWeight: 400, margin: '0 0 8px' }}>Fournisseurs réseau <span style={mono}>crm_loc_ref_fournisseurs</span></h3>
      {reseau.fournisseurs.map((f) => {
        const choix = f.choix ?? (f.entreprise ? [f.entreprise] : [])
        const enSaisie = saisie[f.corps] != null
        return (
          <div key={f.corps} style={{ display: 'flex', gap: 6, alignItems: 'center', padding: '5px 0', borderBottom: '1px solid #FBF9F5', fontSize: '12px' }}>
            <span style={{ flex: 1, minWidth: 0 }}>{f.libelle}</span>
            {enSaisie
              ? <input autoFocus value={saisie[f.corps] ?? ''} placeholder="Nom de l’entreprise" maxLength={160}
                  onChange={(e) => { const x = e.target.value; setSaisie((s) => ({ ...s, [f.corps]: x })) }}
                  onKeyDown={(e) => { if (e.key === 'Enter') valider(f.corps); if (e.key === 'Escape') { e.stopPropagation(); setSaisie((s) => ({ ...s, [f.corps]: null })) } }}
                  onBlur={() => valider(f.corps)} style={ctl} />
              : <select value={f.entreprise ?? ''} style={{ ...ctl, color: f.entreprise ? '#1C1A17' : '#7A736A' }}
                  onChange={(e) => { const v = e.target.value; if (v === AJOUTER) setSaisie((s) => ({ ...s, [f.corps]: '' })); else void run(f.corps, { entreprise: v }) }}>
                  <option value="">à nommer au dossier</option>
                  {choix.map((n) => <option key={n} value={n}>{n}</option>)}
                  <option value={AJOUTER}>＋ Ajouter…</option>
                </select>}
            {!enSaisie && f.entreprise
              ? <button type="button" title={`Retirer « ${f.entreprise} » de la liste`} style={petit}
                  onClick={() => { if (confirm(`Retirer « ${f.entreprise} » de la liste des ${f.libelle.toLowerCase()} ?`)) void run(f.corps, { retirer: f.entreprise! }) }}>✕</button>
              : <span style={{ width: 24, flex: '0 0 auto' }} />}
            <span style={{ width: 14, flex: '0 0 auto', fontSize: '11px', color: etat[f.corps] === '⚠' ? '#9B2C2C' : '#1A6629' }} title={etat[f.corps] === '⚠' ? 'Non enregistré — réessayez' : ''}>{etat[f.corps] === '…' ? '' : etat[f.corps] ?? ''}</span>
          </div>
        )
      })}
    </div>
  )
}

/* Onglet « Catalogue des postes » : la base de l'investissement. Chaque poste
 * se déplie sur ses lignes (produit, fournisseur, prix net) ; le montant du
 * poste est la somme de ses lignes (les échelles ne s'appliquent plus). Le tag
 * Crédit / Leasing du poste se bascule d'un clic et s'enregistre aussitôt. */
function CatalogueTab({ reseau, onReseau }: { reseau: ImplReseau; onReseau: (r: ImplReseau) => void }) {
  const isAdmin = true   // édition ouverte à tous les consultants connectés (décision client)
  const [openPoste, setOpenPoste] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const run = async (p: Promise<ImplReseau | null>) => {
    if (busy) return
    setBusy(true)
    const r = await p
    setBusy(false)
    if (r) onReseau(r)
  }
  const totBrut = reseau.postes.reduce((s, p) => s + posteBrut(p), 0)
  const nLignes = reseau.postes.reduce((s, p) => s + p.lignes.length, 0)
  const finLbl: Record<string, string> = { credit: 'Crédit bancaire', leasing: 'Leasing matériel', garantie: 'Garantie locative', ligne_credit: 'Ligne de crédit', pret_marque: 'Prêt de la marque' }
  const cellIn: React.CSSProperties = { fontFamily: FONT, fontSize: '12.5px', background: '#FBF9F5', border: '1px solid rgba(34,34,34,.12)', borderRadius: 8, padding: '5px 9px', width: '100%', boxSizing: 'border-box' }
  return (
    <div>
      <div style={{ display: 'flex', gap: 10, marginBottom: 16, flexWrap: 'wrap' }}>
        {([['Postes', String(reseau.postes.length)], ['Lignes au catalogue', String(nLignes)], ['Total budget', fmtE(totBrut)]] as const).map(([l, v]) => (
          <div key={l} style={{ background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: '10px 16px' }}>
            <div style={{ fontSize: '9.5px', letterSpacing: '.1em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 400 }}>{l}</div>
            <div style={{ fontSize: '17px', marginTop: 3, fontWeight: 400, whiteSpace: 'nowrap' }}>{v}</div>
          </div>
        ))}
      </div>
      {reseau.postes.map((p) => {
        const open = openPoste === p.code
        const brut = posteBrut(p)
        return (
          <div key={p.code} style={{ ...card, padding: 0, overflow: 'hidden', marginBottom: 10 }}>
            {/* Ligne du poste : libellé à gauche, badges et montants en COLONNES FIXES. */}
            <button onClick={() => setOpenPoste(open ? null : p.code)} style={{ width: '100%', display: 'flex', alignItems: 'center', gap: 12, padding: '13px 18px', border: 'none', background: 'none', cursor: 'pointer', fontFamily: FONT, textAlign: 'left' }}>
              <span style={{ color: '#B8B2A8', flex: '0 0 auto', width: 14 }}>{open ? '▾' : '▸'}</span>
              <span style={{ flex: 1, minWidth: 0 }}>
                <b style={{ fontSize: '13.5px', color: '#1C1A17', display: 'block', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{p.libelle}</b>
                <span style={{ fontSize: '11px', color: '#7A736A' }}>{p.description}</span>
              </span>
              {/* Toggle Crédit / Leasing : un clic bascule le financement du poste et
                  l'enregistre aussitôt. Colonne fixe pour rester aligné ligne à ligne. */}
              <span style={{ width: 148, flex: '0 0 auto' }} onClick={(e) => e.stopPropagation()}>
                {p.financement === 'credit' || p.financement === 'leasing' ? (
                  <span style={{ display: 'inline-flex', border: '1px solid rgba(34,34,34,.14)', borderRadius: 8, overflow: 'hidden' }}>
                    {([['credit', 'Crédit'], ['leasing', 'Leasing']] as const).map(([k, lbl]) => (
                      <span key={k} role="button" title={`Financer ce poste en ${lbl.toLowerCase()}`}
                        onClick={() => { if (p.financement !== k && !busy) void run(saveImplPoste(p.code, { financement: k })) }}
                        style={{ fontSize: '10.5px', fontWeight: 400, padding: '3px 11px', cursor: 'pointer',
                          background: p.financement === k ? (k === 'leasing' ? '#2E5FA6' : ACCENT) : '#fff',
                          color: p.financement === k ? '#fff' : '#B8B2A8' }}>{lbl}</span>
                    ))}
                  </span>
                ) : (
                  <span style={{ fontSize: '10.5px', fontWeight: 400, background: '#EDE7DE', color: '#7A736A', borderRadius: 8, padding: '3px 10px' }}>{finLbl[p.financement] ?? p.financement}</span>
                )}
              </span>
              {/* Annexe 8 du DIP : bâtiment · matériel · enseigne · hors annexe (colonne fixe). */}
              <span style={{ width: 112, flex: '0 0 auto' }} onClick={(e) => e.stopPropagation()}>
                <select value={p.annexe8 ?? ''} disabled={busy} title="Où ce poste figure dans l’annexe 8 du DIP (frais d’aménagement) : finition du bâtiment, matériel et équipements, enseigne — ou pas du tout"
                  onChange={(e) => void run(saveImplPoste(p.code, { annexe8: e.target.value }))}
                  style={{ fontFamily: FONT, fontSize: '11px', fontWeight: 400, width: '100%', background: '#EDE7DE', border: '1px solid transparent', borderRadius: 8, padding: '3px 6px', color: p.annexe8 ? '#1C1A17' : '#7A736A', cursor: 'pointer' }}>
                  {NATURES_ANNEXE8.map(([v, l]) => <option key={v} value={v}>{v ? `Annexe 8 · ${l}` : 'Hors annexe 8'}</option>)}
                </select>
              </span>
              <span style={{ width: 74, flex: '0 0 auto', textAlign: 'center' }}>{p.module ? <span style={{ fontSize: '10.5px', fontWeight: 400, background: '#EDE7DE', color: '#7A736A', borderRadius: 8, padding: '3px 10px' }}>module</span> : ''}</span>
              <span style={{ width: 110, flex: '0 0 auto', fontSize: '13px', fontWeight: 400, textAlign: 'right', fontVariantNumeric: 'tabular-nums' }}>{p.code === 'provision' ? 'calculée' : fmtE(brut)}</span>
            </button>
            {open && (
              <div style={{ padding: '0 18px 16px 44px' }}>
                {p.lignes.length > 0 && (
                  <div style={{ overflowX: 'auto' }}>
                  <table style={{ width: '100%', borderCollapse: 'collapse', minWidth: 720 }}>
                    <thead><tr>
                      <th style={th}>Produit / service</th>
                      <th style={{ ...th, width: 150 }}>Modèle</th>
                      <th style={{ ...th, width: 150 }}>Fournisseur</th>
                      <th style={{ ...th, textAlign: 'right', width: 62 }}>Qté</th>
                      <th style={{ ...th, textAlign: 'right', width: 96 }}>Prix unitaire</th>
                      <th style={{ ...th, textAlign: 'right', width: 92 }}>Total net</th>
                      {isAdmin && <th style={{ ...th, width: 30 }}></th>}
                    </tr></thead>
                    <tbody>
                      {p.lignes.map((l) => (
                        <tr key={l.id}>
                          <td style={td}>{isAdmin ? <input defaultValue={l.produit} onBlur={(e) => { if (e.target.value.trim() !== l.produit) void run(updateImplLigne(l.id, { produit: e.target.value.trim() })) }} style={cellIn} /> : l.produit}</td>
                          <td style={td}>{isAdmin ? <input defaultValue={l.modele} placeholder="réf. / modèle" onBlur={(e) => { if (e.target.value.trim() !== l.modele) void run(updateImplLigne(l.id, { modele: e.target.value.trim() })) }} style={cellIn} /> : (l.modele || '—')}</td>
                          <td style={td}>{isAdmin ? <input defaultValue={l.fournisseur ?? ''} onBlur={(e) => { if ((e.target.value.trim() || null) !== (l.fournisseur ?? null)) void run(updateImplLigne(l.id, { fournisseur: e.target.value.trim() })) }} style={cellIn} /> : (l.fournisseur ?? '—')}</td>
                          <td style={{ ...td, textAlign: 'right' }}>{isAdmin
                            ? <input type="number" step="any" min={0} defaultValue={l.qty} onBlur={(e) => { const n = Number(e.target.value); if (isFinite(n) && n !== l.qty) void run(updateImplLigne(l.id, { qty: n })) }} style={{ ...cellIn, textAlign: 'right', width: 56 }} />
                            : <span style={{ fontVariantNumeric: 'tabular-nums' }}>{l.qty}</span>}</td>
                          <td style={{ ...td, textAlign: 'right' }}>{isAdmin
                            ? <input type="number" step="any" defaultValue={l.prixNet} onBlur={(e) => { const n = Number(e.target.value); if (isFinite(n) && n !== l.prixNet) void run(updateImplLigne(l.id, { prixNet: n })) }} style={{ ...cellIn, textAlign: 'right', width: 88 }} />
                            : <span style={{ fontVariantNumeric: 'tabular-nums' }}>{fmtE(l.prixNet)}</span>}</td>
                          <td style={{ ...td, textAlign: 'right', fontWeight: 400, fontVariantNumeric: 'tabular-nums', whiteSpace: 'nowrap' }}>{fmtE(l.qty * l.prixNet)}</td>
                          {isAdmin && <td style={{ ...td, textAlign: 'center' }}><button title="Supprimer la ligne" onClick={() => { if (window.confirm(`Supprimer « ${l.produit} » ?`)) void run(deleteImplLigne(l.id)) }} style={{ border: 'none', background: 'none', color: '#9B2C2C', cursor: 'pointer', fontSize: '13px', fontFamily: 'inherit' }}>✕</button></td>}
                        </tr>
                      ))}
                    </tbody>
                  </table>
                  </div>
                )}
                {p.lignes.length === 0 && <div style={{ fontSize: '12px', color: '#B8B2A8', padding: '6px 0' }}>{p.code === 'provision' ? 'Poste calculé (provision_pct du référentiel).' : 'Aucune ligne au catalogue pour ce poste.'}</div>}
                {isAdmin && p.code !== 'provision' && (
                  <div style={{ marginTop: 12 }}>
                    <button onClick={() => void run(addImplLigne(p.code, { produit: 'Nouvelle ligne', qty: 1, prixNet: 0 }))} disabled={busy} style={{ border: '1px dashed rgba(34,34,34,.25)', background: 'none', color: '#5C5852', borderRadius: 8, padding: '6px 14px', fontSize: '12px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>＋ Ajouter une ligne</button>
                  </div>
                )}
              </div>
            )}
          </div>
        )
      })}
    </div>
  )
}
