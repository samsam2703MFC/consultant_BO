/**
 * « 📁 Fichiers » — le Drive des projets (client, oct. 2026 : « par projet tous
 * les business plans à date, les derniers plans d'implantation… pas dans le
 * Google Drive, dans l'application — ça devrait ressembler à un drive » ;
 * maquette validée).
 *
 * Un projet = un emplacement (0 = « Réseau » : modèles, dossier type — jamais
 * montré à un candidat). Six dossiers FIXES. Les devis, photos et annexes des
 * implantations et les études de marché de l'emplacement y figurent d'office :
 * ce sont les MÊMES fichiers que les écrans Implantations et Emplacements (les
 * supprimer ici les supprime là-bas). Règles serveur : lib/projets.php.
 *
 * « Visible par » : Équipe seulement · Candidats du lieu (son espace candidat,
 * « Documents de votre projet ») · 🔒 Après signature. Un PLAN n'est jamais
 * « Candidats du lieu » (client : rien au candidat avant sa signature) — le
 * serveur l'impose, à l'affichage comme à l'envoi.
 */
import { useEffect, useMemo, useRef, useState } from 'react'
import {
  listProjets, listFichiersProjet, deposerFichierProjet, majFichierProjet, supprimerFichierProjet, urlFichierProjet, getImplantation,
  type ComptesProjets, type DossierProjet, type FichierProjet, type VisibleProjet, type Opportunity, type ImplListItem, type Implantation,
} from './api'
import { aSigne, type Candidate } from './data'
import DossierImpl, { ChoixLangueDossier, useLangueDossier } from './DossierImpl'
import { calculerDossier } from './implref'

const ACCENT = '#8D1D2C'
const MUT = '#8A847C'
const LIGNE = 'rgba(35,34,32,.1)'
const ROUGE = '#9B2C2C'
const BLEU = '#2E5E8C'

export const DOSSIERS: { k: DossierProjet; label: string; icone: string; aide: string }[] = [
  { k: 'bp', label: 'Business plans', icone: '📊', aide: 'Toutes les versions, la plus récente marquée ★' },
  { k: 'plans', label: "Plans d'implantation", icone: '📐', aide: 'Rien au candidat avant sa signature' },
  { k: 'etudes', label: 'Études de marché', icone: '🔎', aide: "Pré-étude et étude de l'emplacement" },
  { k: 'devis', label: 'Devis & factures', icone: '🧾', aide: "Dont ceux du dossier d'implantation" },
  { k: 'photos', label: 'Photos', icone: '📷', aide: 'Le local, les travaux' },
  { k: 'autres', label: 'Autres pièces', icone: '📎', aide: 'Bail, compromis, divers' },
]
const VIS: Record<VisibleProjet, { label: string; bg: string; fg: string; aide: string }> = {
  equipe: { label: 'Équipe seulement', bg: '#F1ECE4', fg: '#5C5950', aide: "Seule l'équipe le voit." },
  candidats: { label: 'Candidats du lieu', bg: '#EEF3FA', fg: BLEU, aide: 'Les candidats de ce lieu le trouvent dans leur espace candidat.' },
  signature: { label: '🔒 Après signature', bg: '#FBEEEF', fg: ROUGE, aide: "Dans l'espace d'un candidat seulement une fois l'étape « Signature » validée." },
}
const ext = (n: string) => (n.split('.').pop() ?? '').toLowerCase()
const icone = (f: FichierProjet) => {
  const e = ext(f.nom)
  if (e === 'pdf') return '📕'
  if (f.mime.startsWith('image/') && !['dwg', 'dxf'].includes(e)) return '🖼'
  if (['xlsx', 'xls', 'xlsm', 'csv', 'ods'].includes(e)) return '📗'
  if (['docx', 'doc', 'odt', 'txt'].includes(e)) return '📘'
  if (['pptx', 'ppt', 'odp'].includes(e)) return '📙'
  if (['dwg', 'dxf'].includes(e)) return '📐'
  if (e === 'zip') return '🗜'
  return '📄'
}
const poids = (n: number) => (n >= 1048576 ? `${(n / 1048576).toFixed(1).replace('.', ',')} Mo` : `${Math.max(1, Math.round(n / 1024))} Ko`)
const jour = (s: string) => {
  const t = s ? Date.parse(s.replace(' ', 'T')) : NaN
  return Number.isFinite(t) ? new Date(t).toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit', year: 'numeric' }) : '—'
}
/** Un fichier qu'un candidat ne peut recevoir qu'une fois signé. */
export const verrouille = (f: FichierProjet) => f.dossier === 'plans' || f.visible === 'signature'

export default function Fichiers(p: {
  opportunities: Opportunity[]
  oppName: (o: { city: string; spot: string }) => string
  /** Les candidats d'un lieu — même clé que le filtre Lieu (`lieuDe`). */
  candidatsDu: (oppId: number) => Candidate[]
  implList: ImplListItem[]
  selection: number | null
  onSelection: (opp: number) => void
  /** « ✉ Envoyer la sélection » : le composeur groupé, fichiers joints. */
  onEnvoyer: (titre: string, fiches: Candidate[], pieces: FichierProjet[], etapeSig: number | null, opp: number) => void
  onFlash: (ok: boolean, t: string) => void
  /** Avance après un envoi (visibilité et date d'envoi changées côté serveur) : on relit. */
  tick: number
}) {
  const [comptes, setComptes] = useState<ComptesProjets | null>(null)
  const [fichiers, setFichiers] = useState<FichierProjet[] | null | 'erreur'>(null)
  const [dossier, setDossier] = useState<DossierProjet>('bp')
  const [sel, setSel] = useState<string | null>(null)
  const [coches, setCoches] = useState<Set<string>>(new Set())
  const [depots, setDepots] = useState<{ nom: string; pct: number; err?: string }[]>([])
  const [survol, setSurvol] = useState(false)
  const [chercheProjet, setChercheProjet] = useState('')
  const [nomEdite, setNomEdite] = useState('')
  const [print, setPrint] = useState<{ d: Implantation; mode: 'complet' | 'synthese' } | null>(null)
  const [printBusy, setPrintBusy] = useState(false)
  const [langDos, setLangDos] = useLangueDossier()
  const inputRef = useRef<HTMLInputElement | null>(null)

  /* Les projets : emplacements actifs et attribués (par nom), puis les archivés
     qui ont des fichiers, puis « Réseau ». */
  const projets = useMemo(() => {
    const nb = (id: number) => comptes?.comptes[String(id)]?.total ?? 0
    const parNom = (a: Opportunity, b: Opportunity) => p.oppName(a).localeCompare(p.oppName(b), 'fr')
    const actifs = p.opportunities.filter((o) => !o.archived || o.assignedCandidateId).sort(parNom)
    const archives = p.opportunities.filter((o) => o.archived && !o.assignedCandidateId && nb(o.id) > 0).sort(parNom)
    return { actifs, archives, nb }
  }, [p.opportunities, comptes, p.oppName])
  const opp = p.selection ?? projets.actifs[0]?.id ?? 0
  const oppObj = p.opportunities.find((o) => o.id === opp) ?? null
  const nomProjet = opp === 0 ? 'Réseau' : oppObj ? p.oppName(oppObj) : `Emplacement ${opp}`
  const candidats = useMemo(() => (opp > 0 ? p.candidatsDu(opp) : []), [opp, p.candidatsDu])
  const ouverts = candidats.filter((c) => !c.closed)
  const etapeSig = comptes?.signature.etape ?? null
  const signes = ouverts.filter((c) => aSigne(c, etapeSig)).length
  const impl = opp > 0 ? p.implList.find((x) => x.oppId === opp) ?? null : null

  const relireComptes = () => { listProjets().then((c) => { if (c) setComptes(c) }) }
  useEffect(relireComptes, [p.tick])
  useEffect(() => {
    let vivant = true
    setFichiers(null); setSel(null); setCoches(new Set())
    listFichiersProjet(opp).then((f) => { if (vivant) setFichiers(f ?? 'erreur') })
    return () => { vivant = false }
  }, [opp, p.tick])

  const liste = Array.isArray(fichiers) ? fichiers : []
  const parDossier = (k: DossierProjet) => liste.filter((f) => f.dossier === k)
  const lignes = parDossier(dossier)
  /** Le business plan le plus récent : celui qu'on envoie, celui que voit le candidat. */
  const dernierBp = parDossier('bp')[0]?.ref ?? null
  const choisi = liste.find((f) => f.ref === sel) ?? null
  useEffect(() => { setNomEdite(choisi ? choisi.nom : '') }, [choisi?.ref, choisi?.nom])

  const appliquer = (f: FichierProjet[] | null, ok: string, ko: string) => {
    if (!f) { p.onFlash(false, ko); return }
    setFichiers(f); relireComptes(); if (ok) p.onFlash(true, ok)
  }
  const deposer = async (files: File[]) => {
    if (!files.length) return
    setDepots(files.map((f) => ({ nom: f.name, pct: 0 })))
    let fin: FichierProjet[] | null = null
    for (let i = 0; i < files.length; i++) {
      const r = await deposerFichierProjet(opp, files[i], dossier, (pct) => setDepots((xs) => xs.map((x, k) => (k === i ? { ...x, pct } : x))))
      if (r.ok && r.fichiers) fin = r.fichiers
      else setDepots((xs) => xs.map((x, k) => (k === i ? { ...x, err: r.error || 'refusé' } : x)))
    }
    if (fin) { setFichiers(fin); relireComptes() }
    setDepots((xs) => xs.filter((x) => x.err))
  }
  const maj = async (f: FichierProjet, ch: { nom?: string; dossier?: DossierProjet; visible?: VisibleProjet }) => {
    const r = await majFichierProjet(opp, { ref: f.ref, ...ch })
    appliquer(r, '', "La modification n'a pas pu être enregistrée.")
    if (r && ch.dossier && ch.dossier !== dossier) setSel(null)
  }
  const supprimer = async (f: FichierProjet) => {
    const ou = f.source === 'implantation' ? "\n\nC'est aussi une pièce du dossier d'implantation : elle en disparaîtra aussi."
      : f.source === 'emplacement' ? "\n\nC'est le fichier de la fiche de l'emplacement : il en sera retiré aussi." : ''
    if (!window.confirm(`Supprimer « ${f.nom} » ?${ou}\n\nCette suppression est définitive.`)) return
    const r = await supprimerFichierProjet(opp, f.ref)
    appliquer(r, `« ${f.nom} » supprimé.`, 'Suppression impossible.')
    setSel(null); setCoches((xs) => { const n = new Set(xs); n.delete(f.ref); return n })
  }
  const ouvrirDossier = async (mode: 'complet' | 'synthese') => {
    if (!impl || printBusy) return
    setPrintBusy(true)
    const d = await getImplantation(impl.id)
    setPrintBusy(false)
    if (!d) { p.onFlash(false, "Le dossier d'implantation n'a pas pu être chargé — réessayez."); return }
    setPrint({ d, mode })
  }
  const envoyer = () => {
    const pieces = liste.filter((f) => coches.has(f.ref))
    if (!pieces.length) return
    p.onEnvoyer(nomProjet, candidats, pieces, etapeSig, opp)
  }

  const bouton = (plein: boolean): React.CSSProperties => ({
    border: plein ? 'none' : '1px solid rgba(35,34,32,.16)', background: plein ? ACCENT : '#fff', color: plein ? '#fff' : '#3A3833',
    borderRadius: 999, padding: '7px 14px', fontSize: '12.5px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap', flex: '0 0 auto',
  })
  const petit: React.CSSProperties = { border: `1px solid ${LIGNE}`, background: '#fff', borderRadius: 999, width: 30, height: 26, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: '12px', cursor: 'pointer', textDecoration: 'none', color: '#3A3833', flex: '0 0 auto' }
  const bandeau = (fond: string, bord: string, fg: string): React.CSSProperties => ({ background: fond, border: `1px solid ${bord}`, color: fg, borderRadius: 12, padding: '10px 14px', fontSize: '12.5px', lineHeight: 1.55, marginBottom: 12 })

  const entreeProjet = (id: number, label: string, sous?: string) => {
    const on = id === opp
    return (
      <button key={id} type="button" onClick={() => { p.onSelection(id); setDossier('bp') }} title={label}
        style={{ display: 'flex', alignItems: 'center', gap: 8, width: '100%', border: 'none', borderRadius: 8, padding: '7px 9px', background: on ? '#F6EEEE' : 'none', color: on ? ACCENT : '#232220', fontWeight: on ? 700 : 600, fontSize: '13px', cursor: 'pointer', fontFamily: 'inherit', textAlign: 'left' }}>
        <span style={{ flex: '0 0 auto' }}>{on ? '📂' : '📁'}</span>
        <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{label}{sous && <span style={{ color: MUT, fontWeight: 500 }}> · {sous}</span>}</span>
        <span style={{ flex: '0 0 auto', width: 24, textAlign: 'right', fontSize: '11px', color: MUT, fontWeight: 600 }}>{projets.nb(id) || ''}</span>
      </button>
    )
  }
  const q = chercheProjet.trim().toLowerCase()
  const filtre = (o: Opportunity) => !q || p.oppName(o).toLowerCase().includes(q) || (o.postalCode ?? '').includes(q)

  return (
    <div style={{ animation: 'crmUp .3s ease' }}>
      <div style={{ display: 'flex', alignItems: 'baseline', gap: 12, flexWrap: 'wrap', marginBottom: 14 }}>
        <h1 style={{ margin: 0, fontSize: 24, fontWeight: 700 }}>📁 Fichiers</h1>
        <span style={{ fontSize: '12.5px', color: MUT }}>Par projet : business plans, plans d'implantation, études, devis, photos. Tout s'ouvre ici, rien n'a d'adresse publique.</span>
      </div>
      {comptes?.stockage === 'aucun' && (
        <div style={bandeau('#FBEEEF', 'rgba(155,44,44,.3)', ROUGE)}><b>Le serveur ne peut pas ranger de fichiers</b> (dossier non inscriptible) : les dépôts échoueront. Les fichiers des implantations et des emplacements restent lisibles.</div>
      )}
      <div className="crm-fich">
        {/* ---- Les projets ---- */}
        <div className="crm-fich-arbre">
          <input value={chercheProjet} onChange={(e) => setChercheProjet(e.target.value)} placeholder="🔍 Chercher un lieu…"
            style={{ width: '100%', boxSizing: 'border-box', border: `1px solid ${LIGNE}`, borderRadius: 8, padding: '7px 10px', fontSize: '12.5px', fontFamily: 'inherit', marginBottom: 8 }} />
          <div style={{ fontSize: '10.5px', letterSpacing: '.12em', textTransform: 'uppercase', color: MUT, fontWeight: 700, margin: '4px 9px 6px' }}>Projets</div>
          {projets.actifs.filter(filtre).map((o) => entreeProjet(o.id, p.oppName(o), o.assignedName ? '★ attribué' : undefined))}
          {projets.archives.filter(filtre).length > 0 && <div style={{ fontSize: '10.5px', letterSpacing: '.12em', textTransform: 'uppercase', color: MUT, fontWeight: 700, margin: '12px 9px 6px' }}>Archivés</div>}
          {projets.archives.filter(filtre).map((o) => entreeProjet(o.id, p.oppName(o)))}
          <div style={{ borderTop: `1px solid ${LIGNE}`, margin: '10px 4px' }} />
          {entreeProjet(0, 'Réseau', 'modèles, dossier type')}
        </div>
        {/* Sous 900 px : la liste des projets devient une liste déroulante. */}
        <select className="crm-fich-choix" value={opp} onChange={(e) => { p.onSelection(Number(e.target.value)); setDossier('bp') }}
          style={{ border: `1px solid ${LIGNE}`, borderRadius: 10, padding: '9px 12px', fontSize: '13.5px', fontFamily: 'inherit', fontWeight: 600, background: '#fff' }}>
          {projets.actifs.map((o) => <option key={o.id} value={o.id}>{p.oppName(o)}{projets.nb(o.id) ? ` (${projets.nb(o.id)})` : ''}</option>)}
          {projets.archives.map((o) => <option key={o.id} value={o.id}>{p.oppName(o)} — archivé</option>)}
          <option value={0}>Réseau — modèles, dossier type</option>
        </select>

        {/* ---- Le projet ouvert ---- */}
        <div className="crm-fich-contenu"
          onDragOver={(e) => { if (e.dataTransfer.types.includes('Files')) { e.preventDefault(); setSurvol(true) } }}
          onDragLeave={(e) => { if (e.currentTarget === e.target) setSurvol(false) }}
          onDrop={(e) => { e.preventDefault(); setSurvol(false); deposer(Array.from(e.dataTransfer.files)) }}
          style={{ outline: survol ? `2px dashed ${ACCENT}` : 'none', outlineOffset: 4, borderRadius: 12 }}>
          <div style={{ fontSize: '12.5px', color: MUT }}>Fichiers › {nomProjet} › <b style={{ color: '#232220' }}>{DOSSIERS.find((d) => d.k === dossier)?.label}</b></div>
          <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', margin: '8px 0 12px' }}>
            <h2 style={{ margin: 0, fontSize: 20 }}>{nomProjet}</h2>
            {opp > 0 && <span style={{ fontSize: '11.5px', fontWeight: 700, background: '#F1ECE4', color: '#5C5950', borderRadius: 5, padding: '2px 8px' }}>{ouverts.length} candidat{ouverts.length > 1 ? 's' : ''} sur ce lieu{ouverts.length ? ` · ${signes} signé${signes > 1 ? 's' : ''}` : ''}</span>}
            <span style={{ marginLeft: 'auto' }} />
            <input ref={inputRef} type="file" multiple hidden onChange={(e) => { deposer(Array.from(e.target.files ?? [])); e.target.value = '' }} />
            <button type="button" onClick={() => inputRef.current?.click()} style={bouton(false)}>＋ Déposer</button>
            {opp > 0 && (
              <button type="button" onClick={envoyer} disabled={!coches.size || !candidats.length} style={{ ...bouton(true), opacity: !coches.size || !candidats.length ? 0.45 : 1, cursor: !coches.size || !candidats.length ? 'default' : 'pointer' }}
                title={!candidats.length ? 'Aucun candidat sur ce lieu' : !coches.size ? 'Cochez les fichiers à envoyer' : 'Envoyer les fichiers cochés aux candidats de ce lieu'}>
                ✉ Envoyer la sélection{coches.size ? ` (${coches.size})` : ''}
              </button>
            )}
          </div>

          {/* Les six dossiers */}
          <div className="crm-fich-dossiers" style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(170px, 1fr))', gap: 8, marginBottom: 14 }}>
            {DOSSIERS.map((d) => {
              const on = d.k === dossier
              const n = parDossier(d.k).length
              return (
                <button key={d.k} type="button" onClick={() => { setDossier(d.k); setSel(null) }}
                  style={{ display: 'grid', gridTemplateColumns: '28px 1fr', columnGap: 8, alignItems: 'center', textAlign: 'left', background: d.k === 'plans' && !on ? '#FBF7F7' : '#fff', border: on ? `1.5px solid ${ACCENT}` : `1px solid ${LIGNE}`, borderRadius: 12, padding: '8px 11px', cursor: 'pointer', fontFamily: 'inherit', color: '#232220' }}>
                  <span style={{ gridRow: 'span 2', fontSize: 20 }}>{d.icone}</span>
                  <b style={{ fontSize: '13px' }}>{d.label}{d.k === 'plans' ? ' 🔒' : ''}</b>
                  <span style={{ fontSize: '11px', color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{n ? `${n} fichier${n > 1 ? 's' : ''}` : 'vide'}{d.k === 'bp' && n ? ` · dernier ${jour(parDossier('bp')[0].at)}` : ''}</span>
                </button>
              )
            })}
          </div>

          {dossier === 'plans' && opp > 0 && (
            <div style={bandeau('#FBF7F7', 'rgba(155,44,44,.25)', '#5C3A3A')}>
              🔒 <b>Rien de ce dossier ne part à un candidat avant sa signature</b> — ni par e-mail, ni dans son espace.
              {etapeSig != null
                ? <> Une fois l'étape « {comptes?.signature.nom} » validée, les fichiers réglés « Après signature » apparaissent d'eux-mêmes dans son espace candidat.</>
                : <> <b style={{ color: ROUGE }}>Aucune étape « Signature » dans le parcours</b> : les plans restent fermés à tous les candidats.</>}
            </div>
          )}
          {dossier === 'bp' && opp > 0 && (
            <div style={{ ...bandeau('#fff', LIGNE, '#3A3833'), display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
              <span style={{ fontSize: 18 }}>🖨</span>
              <span style={{ flex: '1 1 320px', minWidth: 0 }}>
                <b>Business plan à jour du CRM</b> — ouvrez le dossier d'implantation, « Enregistrer en PDF », puis glissez le PDF ici : il devient « ★ Dernier ».
                <span style={{ display: 'block', fontSize: '11.5px', color: MUT }}>Pour un candidat, préférez « 1 page » : le dossier complet reprend toutes les annexes de l'implantation — vérifiez qu'aucun plan n'y figure.</span>
              </span>
              {impl ? (
                <span style={{ display: 'inline-flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
                  <ChoixLangueDossier lang={langDos} onChange={setLangDos} />
                  <button type="button" disabled={printBusy} onClick={() => ouvrirDossier('synthese')} style={bouton(false)}>1 page</button>
                  <button type="button" disabled={printBusy} onClick={() => ouvrirDossier('complet')} style={bouton(false)}>Dossier complet</button>
                </span>
              ) : <span style={{ fontSize: '12px', color: MUT }}>Pas de dossier d'implantation pour ce lieu.</span>}
            </div>
          )}

          {depots.length > 0 && (
            <div style={{ ...bandeau('#fff', LIGNE, '#3A3833'), padding: '8px 12px' }}>
              {depots.map((d, k) => (
                <div key={k} style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '3px 0' }}>
                  <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{d.nom}</span>
                  {d.err ? <span style={{ color: ROUGE, fontWeight: 700 }}>✗ {d.err}</span> : (
                    <span style={{ width: 160, height: 6, background: '#ECE7DF', borderRadius: 3, overflow: 'hidden', flex: '0 0 auto' }}><i style={{ display: 'block', height: '100%', width: `${d.pct}%`, background: ACCENT }} /></span>
                  )}
                  {d.err && <button type="button" onClick={() => setDepots((xs) => xs.filter((_, i) => i !== k))} style={{ ...petit, width: 26 }}>✕</button>}
                </div>
              ))}
            </div>
          )}

          {/* La liste : colonnes FIXES (case · icône · nom · ★ · date · visible · actions). */}
          <div style={{ background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 12, overflow: 'hidden' }}>
            <div className="crm-fich-tete" style={{ display: 'flex', alignItems: 'center', gap: 10, height: 30, padding: '0 12px', fontSize: '10.5px', fontWeight: 800, letterSpacing: '.08em', textTransform: 'uppercase', color: MUT, background: '#FBF9F5', borderBottom: `1px solid ${LIGNE}` }}>
              <span style={{ width: 16, flex: '0 0 auto' }} /><span style={{ width: 26, flex: '0 0 auto' }} />
              <span style={{ flex: 1 }}>Nom</span><span className="crm-fich-c-et" style={{ width: 84, flex: '0 0 auto' }} />
              <span className="crm-fich-c-date" style={{ width: 86, flex: '0 0 auto' }}>Date</span>
              <span className="crm-fich-vis" style={{ flex: '0 0 auto' }}>Visible par</span><span style={{ width: 66, flex: '0 0 auto' }} />
            </div>
            {fichiers === null && <div style={{ padding: 16, fontSize: '12.5px', color: MUT }}>Lecture des fichiers…</div>}
            {fichiers === 'erreur' && (
              <div style={{ padding: 16, fontSize: '12.5px', color: ROUGE }}>Les fichiers n'ont pas pu être lus. <button type="button" onClick={() => { setFichiers(null); listFichiersProjet(opp).then((f) => setFichiers(f ?? 'erreur')) }} style={{ ...bouton(false), padding: '3px 10px', marginLeft: 6 }}>Réessayer</button></div>
            )}
            {Array.isArray(fichiers) && lignes.length === 0 && (
              <div style={{ padding: '18px 16px', fontSize: '12.5px', color: MUT }}>Aucun fichier dans « {DOSSIERS.find((d) => d.k === dossier)?.label} ». Glissez-en un dans cette page, ou « ＋ Déposer ».</div>
            )}
            {lignes.map((f) => {
              const on = coches.has(f.ref)
              const v = VIS[f.visible]
              return (
                <div key={f.ref} onClick={() => setSel(f.ref === sel ? null : f.ref)}
                  style={{ display: 'flex', alignItems: 'center', gap: 10, minHeight: 50, padding: '4px 12px', borderBottom: `1px solid ${LIGNE}`, background: f.ref === sel ? '#F6EEEE' : on ? '#FBF8F6' : '#fff', cursor: 'pointer' }}>
                  <input type="checkbox" checked={on} onClick={(e) => e.stopPropagation()} disabled={f.manquant}
                    onChange={() => setCoches((xs) => { const n = new Set(xs); if (n.has(f.ref)) n.delete(f.ref); else n.add(f.ref); return n })}
                    title="Cocher pour envoyer" style={{ width: 16, height: 16, margin: 0, flex: '0 0 auto', accentColor: ACCENT }} />
                  <span style={{ width: 26, flex: '0 0 auto', fontSize: 19, textAlign: 'center' }}>{icone(f)}</span>
                  <span style={{ flex: 1, minWidth: 0 }}>
                    <b style={{ display: 'block', fontSize: '13px', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }} title={f.nom}>{f.nom}</b>
                    <span style={{ display: 'block', fontSize: '11.5px', color: f.manquant ? ROUGE : MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
                      {f.manquant ? 'Fichier introuvable sur le serveur' : [f.origine || (f.par ? `Déposé par ${f.par}` : 'Déposé ici'), poids(f.taille), f.envoyeLe ? `envoyé le ${jour(f.envoyeLe)}` : ''].filter(Boolean).join(' · ')}
                    </span>
                  </span>
                  <span className="crm-fich-c-et" style={{ width: 84, flex: '0 0 auto' }}>
                    {f.ref === dernierBp && dossier === 'bp' && <span style={{ display: 'inline-flex', width: 84, height: 20, alignItems: 'center', justifyContent: 'center', borderRadius: 5, fontSize: '11px', fontWeight: 700, background: '#F6EBD3', color: '#7A5A1C' }}>★ Dernier</span>}
                  </span>
                  <span className="crm-fich-c-date" style={{ width: 86, flex: '0 0 auto', fontSize: '12.5px', color: '#4A4640' }}>{jour(f.at)}</span>
                  <span className="crm-fich-vis" style={{ flex: '0 0 auto' }} onClick={(e) => e.stopPropagation()}>
                    <select value={f.visible} disabled={opp === 0} title={v.aide} onChange={(e) => maj(f, { visible: e.target.value as VisibleProjet })}
                      style={{ width: '100%', height: 22, border: 'none', borderRadius: 5, background: v.bg, color: v.fg, fontSize: '11px', fontWeight: 700, fontFamily: 'inherit', cursor: opp === 0 ? 'default' : 'pointer', padding: '0 6px' }}>
                      {(Object.keys(VIS) as VisibleProjet[]).filter((k) => !(k === 'candidats' && f.dossier === 'plans')).map((k) => <option key={k} value={k}>{VIS[k].label}</option>)}
                    </select>
                  </span>
                  <span style={{ width: 66, flex: '0 0 auto', display: 'inline-flex', gap: 6, justifyContent: 'flex-end' }} onClick={(e) => e.stopPropagation()}>
                    {!f.manquant && <a href={urlFichierProjet(opp, f.ref)} target="_blank" rel="noopener" title="Ouvrir" style={petit}>👁</a>}
                    {!f.manquant && <a href={urlFichierProjet(opp, f.ref, true)} title="Télécharger" style={petit}>⬇</a>}
                  </span>
                </div>
              )
            })}
          </div>
          <div style={{ border: '1.5px dashed rgba(35,34,32,.2)', borderRadius: 10, padding: '9px 12px', fontSize: '12px', color: MUT, textAlign: 'center', marginTop: 10 }}>
            ⤓ Glissez des fichiers ici (PDF, Excel, Word, PowerPoint, images, DWG…) — ils rejoignent « {DOSSIERS.find((d) => d.k === dossier)?.label} » de {nomProjet}
          </div>
        </div>

        {/* ---- Aperçu et réglages du fichier choisi ---- */}
        {choisi && (
          <div className="crm-fich-apercu">
            <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 8 }}>
              <span style={{ fontSize: '10.5px', letterSpacing: '.12em', textTransform: 'uppercase', color: MUT, fontWeight: 700, flex: 1 }}>Aperçu</span>
              <button type="button" onClick={() => setSel(null)} style={{ ...petit, width: 26 }} title="Fermer">✕</button>
            </div>
            {choisi.manquant ? (
              <div style={{ fontSize: '12.5px', color: ROUGE, padding: '20px 0' }}>Fichier introuvable sur le serveur.</div>
            ) : choisi.mime === 'application/pdf' ? (
              <iframe title="aperçu" src={urlFichierProjet(opp, choisi.ref)} style={{ width: '100%', height: 380, border: `1px solid ${LIGNE}`, borderRadius: 8, background: '#F7F4EF' }} />
            ) : choisi.mime.startsWith('image/') && !['dwg', 'dxf', 'heic'].includes(ext(choisi.nom)) ? (
              <img src={urlFichierProjet(opp, choisi.ref)} alt={choisi.nom} style={{ width: '100%', maxHeight: 380, objectFit: 'contain', border: `1px solid ${LIGNE}`, borderRadius: 8, background: '#F7F4EF' }} />
            ) : (
              <div style={{ height: 160, border: `1px solid ${LIGNE}`, borderRadius: 8, background: '#F7F4EF', display: 'flex', flexDirection: 'column', alignItems: 'center', justifyContent: 'center', gap: 8, fontSize: '12px', color: MUT }}>
                <span style={{ fontSize: 34 }}>{icone(choisi)}</span>Pas d'aperçu pour ce type de fichier
                <a href={urlFichierProjet(opp, choisi.ref, true)} style={{ color: ACCENT, fontWeight: 700 }}>⬇ Télécharger</a>
              </div>
            )}
            <div style={{ marginTop: 12, fontSize: '12px' }}>
              {[
                ['Type', `${ext(choisi.nom).toUpperCase() || '—'} · ${poids(choisi.taille)}`],
                ['Ajouté', `${jour(choisi.at)}${choisi.par ? ` par ${choisi.par}` : ''}`],
                ['Origine', choisi.origine || 'Déposé dans Fichiers'],
                ['Envoyé', choisi.envoyeLe ? `le ${jour(choisi.envoyeLe)}` : '—'],
              ].map(([k, val]) => (
                <div key={k} style={{ display: 'flex', justifyContent: 'space-between', gap: 10, padding: '6px 0', borderBottom: `1px solid ${LIGNE}` }}>
                  <span style={{ color: MUT }}>{k}</span><b style={{ textAlign: 'right' }}>{val}</b>
                </div>
              ))}
            </div>
            <label style={{ display: 'block', fontSize: '11.5px', color: MUT, margin: '12px 0 4px' }}>Dossier</label>
            <select value={choisi.dossier} onChange={(e) => maj(choisi, { dossier: e.target.value as DossierProjet })}
              style={{ width: '100%', border: `1px solid ${LIGNE}`, borderRadius: 8, padding: '7px 9px', fontSize: '12.5px', fontFamily: 'inherit' }}>
              {DOSSIERS.map((d) => <option key={d.k} value={d.k}>{d.icone} {d.label}</option>)}
            </select>
            <div style={{ fontSize: '11.5px', color: MUT, marginTop: 8, lineHeight: 1.5 }}>{VIS[choisi.visible].aide}{choisi.dossier === 'plans' ? ' Un plan n’est jamais visible avant la signature.' : ''}</div>
            {choisi.source !== 'emplacement' && (
              <>
                <label style={{ display: 'block', fontSize: '11.5px', color: MUT, margin: '12px 0 4px' }}>Nom</label>
                <div style={{ display: 'flex', gap: 6 }}>
                  <input value={nomEdite} onChange={(e) => setNomEdite(e.target.value)} style={{ flex: 1, minWidth: 0, border: `1px solid ${LIGNE}`, borderRadius: 8, padding: '7px 9px', fontSize: '12.5px', fontFamily: 'inherit' }} />
                  <button type="button" disabled={!nomEdite.trim() || nomEdite.trim() === choisi.nom} onClick={() => maj(choisi, { nom: nomEdite.trim() })} style={{ ...bouton(false), padding: '5px 11px', opacity: !nomEdite.trim() || nomEdite.trim() === choisi.nom ? 0.45 : 1 }}>Renommer</button>
                </div>
              </>
            )}
            <button type="button" onClick={() => supprimer(choisi)} style={{ ...bouton(false), color: ROUGE, borderColor: 'rgba(155,44,44,.35)', marginTop: 14 }}>🗑 Supprimer</button>
          </div>
        )}
      </div>
      {print && <DossierImpl d={print.d} c={calculerDossier(print.d)} mode={print.mode} langInitiale={langDos} onLang={setLangDos} candidats={[]} stages={[]} editePar="" onClose={() => setPrint(null)} />}
    </div>
  )
}
