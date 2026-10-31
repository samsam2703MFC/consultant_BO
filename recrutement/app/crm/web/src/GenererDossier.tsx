import { useEffect, useMemo, useState } from 'react'
import { listDocuments, saveDocument, urlPiece, lireDocValeurs, retenirDocValeurs, lireDocTermes, listZones, lireOpportunites, type DocItem, type DocTemplate, type DocTermes, type Opportunity, type ZoneLieu } from './api'
import { chargerCp, type TableCp } from './cpBelgique'
import { useBudget, useTfbuddy } from './tfbuddy'
import { texteTerritoire } from './contoursCp'
import { autoValue, applyLayout, conditionsDe, effectiveVars, expandDocCharts, mergeDocStrict, nombreFr, sanitizeDocHtml, type DocVar } from './docmerge'
import { FitPreview, printAsPdf, type ProspectLite } from './Documents'

/**
 * Générer un modèle ET ses annexes en un seul geste (le DIP et ses huit
 * annexes, client oct. 2026 : « les annexes, créées dans le CRM, requises
 * dans le DIP »). Un seul formulaire de variables pour tous les documents —
 * une clé partagée (droit d'entrée, garantie bancaire…) a donc la MÊME valeur
 * dans le DIP et dans le projet de contrat —, l'aperçu de chaque document, et
 * ce qui manque à chaque annexe (fichier à déposer, étude de l'emplacement).
 * Sert aussi à un modèle sans annexe dont une variable est à saisir.
 */

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const AMBRE = '#8A6215'
const FONT = "'Inter',-apple-system,system-ui,sans-serif"
const label: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5A5A5F', fontWeight: 500, marginBottom: 4 }
const input: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '13px', color: '#1D1D1F', background: '#fff', border: '1px solid rgba(60,60,67,.14)', borderRadius: 9, padding: '8px 10px' }
const btn: React.CSSProperties = { background: '#F2F2F7', border: '1px solid transparent', color: '#1D1D1F', borderRadius: 9, padding: '10px 16px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }
const primary: React.CSSProperties = { background: ACCENT, color: '#fff', border: 'none', borderRadius: 9, padding: '11px 18px', fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }

type VarDossier = DocVar & { docs: string[] }

/** Nom court d'un document du dossier : « DIP », « Annexe 7 ». */
export const nomCourt = (t: DocTemplate, principal: DocTemplate) =>
  t.id === principal.id ? (principal.code === 'dip' ? 'DIP' : principal.code === 'dip-annexe-7' ? 'Contrat' : 'Document')
    : t.annexeDe ? `Annexe ${t.annexeNo ?? '?'}` : t.code === 'contrat-associe' ? 'Contrat d’associé' : t.name

/** Une date écrite à la française (« 1er décembre 2025 », « 26 déc. 2025 »,
 *  « 26/12/2025 ») ; null si on ne la lit pas (« [-] »). */
const MOIS = ['janv', 'fev', 'mars', 'avr', 'mai', 'juin', 'juil', 'aout', 'sep', 'oct', 'nov', 'dec']
export function dateFr(s?: string): Date | null {
  const t = (s ?? '').trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\b1er\b/, '1')
  let m = /^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$/.exec(t)
  if (m) return new Date(+m[3], +m[2] - 1, +m[1])
  m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(t)
  if (m) return new Date(+m[1], +m[2] - 1, +m[3])
  m = /^(\d{1,2})\s+([a-z]+)\.?\s+(\d{4})$/.exec(t)
  if (m) { const mot = m[2]; const i = MOIS.findIndex((p) => mot.startsWith(p)); if (i >= 0) return new Date(+m[3], i, +m[1]) }
  return null
}
/** Délai entre la remise du DIP et la signature du contrat : 31 jours (client, oct. 2026 :
 *  « on a la période de 31 jours de blocage ») — jamais moins qu'un mois de calendrier
 *  (art. X.27 CDE). Partagé par l'assistant DIP → contrat et Légal → Contrats. */
export const DELAI_DIP_JOURS = 31
export const finDelaiDip = (d: Date) => new Date(d.getFullYear(), d.getMonth(), d.getDate() + DELAI_DIP_JOURS)
const jour = (d: Date) => d.toLocaleDateString('fr-BE', { day: 'numeric', month: 'long', year: 'numeric' })

/** Une annexe qui sert AUSSI seule — le contrat de franchise : annexe 7 du DIP et contrat
 *  de l'étape « Signature » (client : « le contrat de franchise n'est pas dans les modèles »)
 *  — a aussi sa propre ligne dans les listes de modèles : elle est reliée à une étape où son
 *  modèle principal ne l'est pas. Même modèle, même texte. */
export const aussiSeul = (t: DocTemplate, tous: DocTemplate[]): boolean => {
  const p = t.annexeDe ? tous.find((x) => x.id === t.annexeDe) : undefined
  if (!p) return false
  const liens = (m: DocTemplate) => (m.stages?.length ? m.stages.map((l) => l.stageLabel) : (m.stageLabel ? [m.stageLabel] : []))
  const chezLui = new Set(liens(p))
  return liens(t).some((e) => !chezLui.has(e))
}

/** Annexes d'un modèle, actives, dans l'ordre de leur numéro. */
export const annexesDe = (t: DocTemplate, tous: DocTemplate[]) =>
  tous.filter((x) => x.annexeDe === t.id && x.active !== false)
    .sort((a, b) => (a.annexeNo ?? 99) - (b.annexeNo ?? 99) || a.name.localeCompare(b.name))

export default function GenererDossier({ modele, tous, candidats, fixe, etapes, etape, user, layout, etudeDe, signer, avec, initiales, sansDeja, zIndex = 250, onClose, onDone }: {
  modele: DocTemplate
  /** Tous les modèles : les annexes du modèle s'en déduisent. */
  tous: DocTemplate[]
  candidats: ProspectLite[]
  /** Candidat imposé (fiche) : pas de choix. */
  fixe?: ProspectLite | null
  etapes: string[]
  etape?: string
  user: string
  layout?: string
  /** L'étude de marché complète de l'emplacement du candidat existe-t-elle ? */
  etudeDe?: (c: ProspectLite) => { lieu: string; ok: boolean } | null
  /** « Générer et envoyer à signer » (fiche) : le libellé du bouton le dit. */
  signer?: boolean
  /** Documents générés en même temps (assistant : le contrat ET le contrat d'associé). */
  avec?: DocTemplate[]
  /** Valeurs posées d'office, avant celles retenues pour le candidat (n° d'un avenant). */
  initiales?: Record<string, string>
  /** Pas d'avertissement « déjà généré » (un avenant de plus n'en remplace aucun). */
  sansDeja?: boolean
  zIndex?: number
  onClose: () => void
  onDone: (ids: number[], prospect: string) => void
}) {
  const annexes = useMemo(() => annexesDe(modele, tous), [modele, tous])
  const docs = useMemo(() => [modele, ...annexes, ...(avec ?? []).filter((t) => t.id !== modele.id)], [modele, annexes, avec])
  const [candIdx, setCandIdx] = useState<number>(fixe ? -2 : (candidats.length ? 0 : -1))
  const cand: ProspectLite | null = fixe ?? (candIdx >= 0 ? candidats[candIdx] : null)
  const [prospect, setProspect] = useState(cand?.name ?? '')
  const [stageName, setStageName] = useState(etape ?? etapes[cand?.stageIdx ?? 0] ?? etapes[0] ?? '')
  const [values, setValues] = useState<Record<string, string>>({})
  const [onglet, setOnglet] = useState(0)
  const [busy, setBusy] = useState(false)
  const [deja, setDeja] = useState<DocItem[]>([])
  // Valeurs déjà saisies pour CE candidat (son DIP, son contrat) : elles
  // reviennent telles quelles, les documents ne peuvent pas se contredire.
  const [retenues, setRetenues] = useState<Record<string, string>>({})
  useEffect(() => {
    let vivant = true
    const n = prospect.trim()
    if (!n) { setRetenues({}); return }
    void lireDocValeurs(n).then((v) => { if (vivant) setRetenues(v) })
    return () => { vivant = false }
  }, [prospect])
  // Conditions du contrat (Paramètres → Documents) : celles de l'emplacement du
  // candidat, sinon celles du réseau — les mêmes pour tous les DIP.
  const [termes, setTermes] = useState<DocTermes | null>(null)
  useEffect(() => { void lireDocTermes().then(setTermes) }, [])
  const duLieu = (cand?.oppId && termes?.lieux[String(cand.oppId)]) || {}
  const duReseau = termes?.reseau ?? {}
  // Territoire concédé (annexe 1) : la zone de chalandise de son emplacement, quand elle existe.
  const [zones, setZones] = useState<ZoneLieu[] | null>(null)
  const [tableCp, setTableCp] = useState<TableCp | null>(null)
  useEffect(() => { void listZones().then(setZones); void chargerCp().then(setTableCp) }, [])
  /** D'où vient la valeur proposée : le candidat (son DIP), son lieu, sa zone, le réseau. */
  // Budget indicatif (annexe 11) : le CA à maturité = le CA de son emplacement (Emplacements → le lieu → CA,
  // celui de l'étude de faisabilité), quand le lieu n'a pas sa propre condition.
  const aBudget = docs.some((d) => d.body.includes('data-budget'))
  const [opps, setOpps] = useState<Opportunity[] | null>(null)
  useEffect(() => { if (aBudget) void lireOpportunites().then(setOpps) }, [aBudget])
  const deLaZoneBase: Record<string, string> = (() => {
    const z = cand?.oppId ? zones?.find((x) => x.oppId === cand.oppId) : undefined
    if (!z?.cps.length) return {} as Record<string, string>
    return { territoire: texteTerritoire(z.cps.map((c) => c.cp), (cp) => tableCp?.get(cp)?.commune) }
  })()
  // « 640 k€ », « 1,2 M€ », « 640 000 € » : le CA saisi sur l'emplacement.
  const montant = (txt?: string) => { const t = (txt ?? '').toLowerCase(); const n = nombreFr(t); return /\d\s*k/.test(t) ? n * 1000 : /\d\s*(m€|m\b|million)/.test(t) ? n * 1e6 : n }
  const caLieu = (() => { const o = cand?.oppId ? opps?.find((x) => x.id === cand.oppId) : undefined; const n = montant(o?.revenue); return n > 0 ? String(Math.round(n)) : '' })()
  const deLaZone: Record<string, string> = caLieu ? { ...deLaZoneBase, ca_maturite: caLieu } : deLaZoneBase
  // N° du DIP proposé : DIP-AAAA-MMJJ-INITIALES (retenu ensuite pour le candidat, repris par le contrat).
  const numeroDip = (() => {
    const d = new Date(); const p = (n: number) => String(n).padStart(2, '0')
    const ini = prospect.trim().split(/\s+/).map((m) => m[0] ?? '').join('').normalize('NFD').replace(/[^A-Za-z]/g, '').toUpperCase().slice(0, 3)
    return `DIP-${d.getFullYear()}-${p(d.getMonth() + 1)}${p(d.getDate())}${ini ? '-' + ini : ''}`
  })()
  const source = (k: string): string => initiales?.[k] ? '' : retenues[k] ? 'ce candidat' : duLieu[k] ? 'lieu' : deLaZone[k] ? (k === 'ca_maturite' ? 'emplacement' : 'zone') : duReseau[k] ? 'réseau' : ''
  // Variables de condition (<section data-si>) : un choix dans une liste.
  const choix = useMemo(() => {
    const out: Record<string, string[]> = {}
    for (const d of docs) for (const [k, l] of Object.entries(conditionsDe(d.body))) for (const v of l) { const x = (out[k] ??= []); if (!x.includes(v)) x.push(v) }
    delete out.dans_dossier
    return out
  }, [docs])

  // Une variable par clé, quel que soit le nombre de documents qui la citent :
  // obligatoire dès qu'un document l'exige, valeur par défaut la première donnée.
  const vars = useMemo(() => {
    const m = new Map<string, VarDossier>()
    for (const d of docs) {
      for (const v of effectiveVars(d.body, d.variables)) {
        const x = m.get(v.key)
        if (!x) { m.set(v.key, { ...v, docs: [nomCourt(d, modele)] }); continue }
        x.docs.push(nomCourt(d, modele))
        if (v.required) x.required = true
        if (!(x.defaultValue ?? '').trim() && (v.defaultValue ?? '').trim()) x.defaultValue = v.defaultValue
      }
    }
    return [...m.values()]
  }, [docs, modele])
  const ctx = { name: prospect, zone: cand?.zone, email: cand?.email, phone: cand?.phone, portal: cand?.portal }
  const auto = (source: string) => autoValue(source, ctx, stageName, user)
  useEffect(() => {
    setValues((prev) => {
      const next: Record<string, string> = {}
      for (const v of vars) {
        const a = auto(v.source)
        next[v.key] = (a !== null && a !== '') ? a : (initiales?.[v.key] ?? retenues[v.key] ?? duLieu[v.key] ?? deLaZone[v.key] ?? duReseau[v.key] ?? prev[v.key] ?? (v.key === 'dip_numero' ? numeroDip : undefined) ?? v.defaultValue ?? '')
      }
      return next
    })
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [candIdx, prospect, stageName, vars, retenues, termes, zones, tableCp, opps])

  // Déjà généré pour ce candidat ? Une nouvelle génération ajoute une version.
  useEffect(() => {
    let vivant = true
    if (!prospect.trim() || sansDeja) { setDeja([]); return }
    const ids = new Set(docs.map((d) => d.id))
    void listDocuments({ prospect }).then((l) => { if (vivant) setDeja(l.filter((d) => d.templateId != null && ids.has(d.templateId))) })
    return () => { vivant = false }
  }, [prospect, docs])

  // Échap ferme cette fenêtre seule (pas la fiche dessous).
  useEffect(() => {
    const k = (e: KeyboardEvent) => {
      if (e.key !== 'Escape') return
      const t = e.target as HTMLElement | null
      e.stopImmediatePropagation(); e.preventDefault()
      if (t && /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)) { t.blur(); return }
      onClose()
    }
    window.addEventListener('keydown', k, true)
    return () => window.removeEventListener('keydown', k, true)
  }, [onClose])

  // « dans_dossier » : le contrat généré avec le DIP porte le titre « Annexe 7 » ; seul (ou avec
  // le contrat d'associé), non.
  const valeursRendu = useMemo(() => (annexes.length > 0 ? { ...values, dans_dossier: 'oui' } : values), [values, annexes.length])
  // Annexe 9 : le référentiel de formation vient de TF Buddy (repli : la liste du modèle).
  const tfb = useTfbuddy(docs.some((d) => d.body.includes('data-tfbuddy')))
  const bud = useBudget(aBudget)
  const contenu = (d: DocTemplate) => sanitizeDocHtml(mergeDocStrict(expandDocCharts(d.body, valeursRendu), valeursRendu))
  const html = useMemo(() => applyLayout(layout, contenu(docs[Math.min(onglet, docs.length - 1)])),   // eslint-disable-line react-hooks/exhaustive-deps
    [docs, onglet, valeursRendu, layout, tfb, bud])
  const manque = vars.filter((v) => v.required && !(values[v.key] ?? '').trim())
  // Délai légal (art. X.27 CDE) : le contrat se conclut 31 jours au moins après la remise du DIP.
  // Seulement pour un contrat (pas pour le DIP lui-même, ni un avenant : le contrat est déjà signé).
  const estContrat = docs.some((d) => d.code === 'dip-annexe-7' || d.code === 'contrat-associe') && !annexes.length
  const delai = (() => {
    const dip = dateFr(values.date_signature_dip), ctr = dateFr(values.date_contrat)
    if (!estContrat || !dip || !ctr) return ''
    const min = finDelaiDip(dip)
    return ctr < min ? `Délai de ${DELAI_DIP_JOURS} jours (art. X.27 du Code de droit économique) : DIP remis le ${jour(dip)}, le contrat ne peut être daté qu’à partir du ${jour(min)}.` : ''
  })()
  const bloque = manque.length > 0 || !!delai
  const etude = cand && etudeDe ? etudeDe(cand) : null

  /** Ce que porte chaque annexe en plus de son texte, et ce qui lui manque. */
  const etat = (d: DocTemplate): { txt: string; ton: 'ok' | 'ko' | 'neutre'; titre?: string } => {
    const n = d.annexes?.length ?? 0
    if (d.jointEtude) {
      if (!cand) return { txt: '📎 étude du lieu', ton: 'neutre' }
      if (!etude) return { txt: '⚠ sans emplacement', ton: 'ko', titre: 'Le candidat n’est rattaché à aucun emplacement : son étude de marché ne peut pas être jointe.' }
      return etude.ok
        ? { txt: '📎 étude jointe', ton: 'ok', titre: `Étude de marché complète de ${etude.lieu}` }
        : { txt: '⚠ pas d’étude', ton: 'ko', titre: `${etude.lieu} n’a pas d’étude complète : Emplacements → le lieu → Étude complète.` }
    }
    if (d.body.includes('data-budget')) {
      if (bud === undefined) return { txt: 'référentiel…', ton: 'neutre' }
      if (!bud) return { txt: '⚠ référentiel', ton: 'ko', titre: 'Le compte de résultat du référentiel n’a pas pu être lu (Implantations → Référentiel).' }
      if (!(nombreFr(values.ca_maturite) > 0)) return { txt: '⚠ CA à saisir', ton: 'ko', titre: 'Chiffre d’affaires à maturité (5e année) à saisir — ou le CA de son emplacement.' }
      return { txt: '📊 budget 5 ans', ton: 'ok', titre: `CA de la 5e année : ${values.ca_maturite} € HT, ${values.croissance_ca || '7,5'} % par an` }
    }
    if (d.body.includes('data-tfbuddy')) {
      if (tfb === undefined) return { txt: 'TF Buddy…', ton: 'neutre' }
      if (tfb?.ok && tfb.competences.length) return { txt: `🔗 TF Buddy · ${tfb.competences.length}`, ton: 'ok', titre: `Compétences (${tfb.competences.length}) et évaluations (${tfb.formations.length}) lues dans Franchise Buddy${tfb.at ? ` le ${new Date(tfb.at.replace(' ', 'T')).toLocaleString('fr-BE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })}` : ''}${tfb.perime ? ` — dernière lecture : ${tfb.erreur}` : ''}` }
      return { txt: '⚠ liste du modèle', ton: 'neutre', titre: `TF Buddy n’a pas répondu (${tfb?.erreur || 'lecture impossible'}) : l’annexe garde la liste de compétences du modèle.` }
    }
    if (d.pieceExigee && n === 0) return { txt: '⚠ fichier à déposer', ton: 'ko', titre: `Paramètres → Documents & mise en page → « ${d.name} » → Pièces jointes` }
    if (n > 0) return { txt: `📎 ${n} pièce${n > 1 ? 's' : ''}`, ton: 'ok', titre: (d.annexes ?? []).map((a) => a.name).join(' · ') }
    return { txt: '✓ texte', ton: 'ok' }
  }
  const aFaire = annexes.filter((a) => etat(a).ton === 'ko')

  const generer = async () => {
    if (busy || bloque || !prospect.trim()) return
    setBusy(true)
    // Ce qui a été saisi est retenu pour ce candidat (le contrat, plus tard, reprend les mêmes termes).
    const manuelles = Object.fromEntries(vars.filter((v) => v.source === 'manual' && !v.key.startsWith('avenant_')).map((v) => [v.key, values[v.key] ?? '']))
    await retenirDocValeurs(prospect, manuelles)
    const ids: number[] = []
    for (const d of docs) {
      const nom = d.code === 'avenant-contrat' ? `Avenant n° ${(values.avenant_no ?? '').trim() || '?'} — ${prospect}` : `${d.name} — ${prospect}`
      const id = await saveDocument({ templateId: d.id, typeId: d.typeId, name: nom, prospect, stageLabel: stageName || null, status: 'genere', body: applyLayout(layout, contenu(d)) })
      if (id == null) { setBusy(false); window.alert(`Échec de la génération de « ${d.name} » — ${ids.length} document(s) déjà classé(s).`); return }
      ids.push(id)
    }
    setBusy(false)
    onDone(ids, prospect)
  }
  const imprimerTout = () => {
    const saut = '<div style="break-before:page;page-break-before:always"></div>'
    printAsPdf(`${modele.name}${prospect ? ' — ' + prospect : ''}`, applyLayout(layout, docs.map(contenu).join(saut)))
  }
  const ton = (t: 'ok' | 'ko' | 'neutre') => t === 'ok' ? { background: '#E7F2EA', color: VERT } : t === 'ko' ? { background: '#FBF3E6', color: AMBRE } : { background: '#F2F2F7', color: '#5A5A5F' }
  const dateCourte = (s: string) => { const d = new Date(s.replace(' ', 'T')); return isNaN(d.getTime()) ? s : d.toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit', year: 'numeric' }) }
  const libelleBouton = busy ? 'Génération…'
    : (annexes.length ? `Générer ${nomCourt(modele, modele) === 'DIP' ? 'le DIP' : 'le document'} et ses ${annexes.length} annexes` : docs.length > 1 ? `Générer les ${docs.length} documents` : 'Générer')
      + (signer && !busy ? ' — puis à signer' : '')

  return (
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: '20px 16px' }}>
      <div onClick={onClose} style={{ position: 'fixed', inset: 0, background: 'rgba(0,0,0,.42)', backdropFilter: 'blur(2px)' }} />
      <div className="crm-modal-card" style={{ position: 'relative', width: '100%', maxWidth: 'min(1500px, 94vw)', height: 'min(940px, 92vh)', display: 'flex', flexDirection: 'column', background: '#fff', border: '1px solid rgba(60,60,67,.1)', borderRadius: 18, padding: 22, boxShadow: '0 30px 60px -20px rgba(0,0,0,.4)', fontFamily: FONT }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 12, flex: '0 0 auto' }}>
          <div style={{ fontSize: '18px', fontWeight: 600, flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
            Générer — {modele.name}{fixe ? ` · ${fixe.name}` : ''}
          </div>
          <button onClick={onClose} aria-label="Fermer" style={{ ...btn, padding: '6px 11px', fontSize: '15px' }}>✕</button>
        </div>
        <div className="crm-gen-grid">
          <div className="crm-gen-form" style={{ display: 'flex', flexDirection: 'column', minHeight: 0, overflowY: 'auto', paddingRight: 6 }}>
            {!fixe && (
              <div style={{ display: 'grid', gap: 10, marginBottom: 12 }}>
                <div><label style={label}>Candidat</label>
                  <select style={{ ...input, appearance: 'auto' }} value={candIdx} onChange={(e) => { const i = parseInt(e.target.value, 10); setCandIdx(i); const c = i >= 0 ? candidats[i] : null; if (c) { setProspect(c.name); setStageName(etape ?? etapes[c.stageIdx] ?? stageName) } }}>
                    <option value={-1}>— Aucun / saisie libre —</option>
                    {candidats.map((c, i) => <option key={i} value={i}>{c.name}</option>)}
                  </select>
                </div>
                {candIdx < 0 && <div><label style={label}>Nom du candidat</label><input style={input} value={prospect} onChange={(e) => setProspect(e.target.value)} /></div>}
                <div><label style={label}>Étape</label>
                  <select style={{ ...input, appearance: 'auto' }} value={stageName} onChange={(e) => setStageName(e.target.value)}>
                    {etapes.map((s, i) => <option key={i} value={s}>{s}</option>)}
                  </select>
                </div>
              </div>
            )}

            {deja.length > 0 && (
              <div style={{ background: '#FBF3E6', border: '1px solid rgba(138,98,21,.25)', borderRadius: 10, padding: '9px 12px', fontSize: '12px', color: AMBRE, marginBottom: 12, lineHeight: 1.5 }}>
                ⚠ Déjà généré le {dateCourte(deja[0].createdAt)} ({deja.length} document{deja.length > 1 ? 's' : ''}) : une nouvelle génération ajoute une version — décochez l’ancienne dans l’aperçu de l’e-mail d’étape.
              </div>
            )}

            <div style={{ fontSize: '11px', letterSpacing: '.12em', textTransform: 'uppercase', color: '#86868B', fontWeight: 600, margin: '2px 0 8px' }}>Variables</div>
            <div style={{ display: 'flex', flexDirection: 'column', gap: 9 }}>
              {vars.length === 0 && <div style={{ fontSize: '12.5px', color: '#AEAEB2' }}>Aucune variable.</div>}
              {vars.map((v) => {
                const a = auto(v.source)
                const vide = v.required && !(values[v.key] ?? '').trim()
                return (
                  <div key={v.key}>
                    <label style={{ ...label, display: 'flex', gap: 6, alignItems: 'baseline' }} title={'Utilisée dans : ' + v.docs.join(', ')}>
                      <span style={{ flex: 1, minWidth: 0 }}>{v.label || v.key}{v.required && <span style={{ color: ACCENT }}> *</span>}</span>
                      {a === null && source(v.key) && (values[v.key] ?? '') === (retenues[v.key] ?? duLieu[v.key] ?? deLaZone[v.key] ?? duReseau[v.key]) && (
                        <span style={{ fontSize: '10px', color: ['lieu', 'zone', 'emplacement'].includes(source(v.key)) ? ACCENT : '#86868B', fontWeight: 600, flex: '0 0 auto' }}
                          title={source(v.key) === 'ce candidat' ? 'Valeur déjà retenue pour ce candidat (son DIP)' : source(v.key) === 'lieu' ? 'Condition adaptée pour son emplacement' : source(v.key) === 'zone' ? 'Zone de chalandise de son emplacement (Emplacements → Éditer)' : source(v.key) === 'emplacement' ? 'CA de son emplacement (Emplacements → le lieu → CA)' : 'Condition du réseau (Légal → Conditions du contrat)'}>
                          {source(v.key) === 'lieu' ? '📍 lieu' : source(v.key) === 'zone' ? '🗺 zone' : source(v.key) === 'emplacement' ? '📍 emplacement' : source(v.key)}
                        </span>
                      )}
                      {docs.length > 1 && <span style={{ fontSize: '10px', color: '#AEAEB2', flex: '0 0 auto' }}>{v.docs.length > 2 ? `${v.docs.length} documents` : v.docs.join(' · ')}</span>}
                    </label>
                    {choix[v.key]
                      ? <select style={{ ...input, appearance: 'auto' }} value={values[v.key] ?? ''} onChange={(e) => setValues((x) => ({ ...x, [v.key]: e.target.value }))}>
                          {!choix[v.key].includes(values[v.key] ?? '') && <option value={values[v.key] ?? ''}>{values[v.key] || '— choisir —'}</option>}
                          {choix[v.key].map((o) => <option key={o} value={o}>{o}</option>)}
                        </select>
                      : v.key.endsWith('_texte')
                        ? <textarea rows={8} style={{ ...input, resize: 'vertical', lineHeight: 1.45, borderColor: vide ? 'rgba(141,29,44,.45)' : 'rgba(60,60,67,.14)' }}
                            value={values[v.key] ?? ''} onChange={(e) => setValues((x) => ({ ...x, [v.key]: e.target.value }))} />
                        : <input style={{ ...input, background: a !== null ? '#F2F2F7' : '#fff', borderColor: vide ? 'rgba(141,29,44,.45)' : 'rgba(60,60,67,.14)' }}
                          value={values[v.key] ?? ''} onChange={(e) => setValues((x) => ({ ...x, [v.key]: e.target.value }))} />}
                  </div>
                )
              })}
            </div>

            {annexes.length > 0 && (
              <>
                <div style={{ fontSize: '11px', letterSpacing: '.12em', textTransform: 'uppercase', color: '#86868B', fontWeight: 600, margin: '18px 0 8px' }}>Annexes générées avec</div>
                <div style={{ border: '1px solid rgba(60,60,67,.1)', borderRadius: 10, overflow: 'hidden' }}>
                  {annexes.map((d, i) => {
                    const e = etat(d)
                    return (
                      <div key={d.id} style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '7px 10px', borderTop: i ? '1px solid rgba(60,60,67,.06)' : 'none', fontSize: '12.5px', cursor: 'pointer', background: onglet === i + 1 ? '#EDEDF2' : '#fff' }}
                        onClick={() => setOnglet(i + 1)}>
                        <span style={{ width: 22, flex: '0 0 auto', fontWeight: 600, color: '#86868B' }}>{d.annexeNo ?? '·'}</span>
                        <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{d.name.replace(/^DIP · Annexe \d+ — /, '')}</span>
                        <span title={e.titre} style={{ width: 128, flex: '0 0 auto', textAlign: 'center', borderRadius: 5, padding: '2px 6px', fontSize: '11px', fontWeight: 600, ...ton(e.ton) }}>{e.txt}</span>
                        <span style={{ width: 22, flex: '0 0 auto', textAlign: 'center' }}>
                          {(d.annexes?.length ?? 0) > 0 && <a href={urlPiece('tf:' + d.annexes![0].id)} target="_blank" rel="noreferrer" title="Ouvrir la pièce jointe" onClick={(ev) => ev.stopPropagation()} style={{ textDecoration: 'none' }}>👁</a>}
                        </span>
                      </div>
                    )
                  })}
                </div>
              </>
            )}
          </div>

          <div className="crm-gen-preview" style={{ minWidth: 0, display: 'flex', flexDirection: 'column', minHeight: 0 }}>
            {docs.length > 1 && (
              <div style={{ display: 'flex', gap: 5, flexWrap: 'wrap', marginBottom: 8, flex: '0 0 auto' }}>
                {docs.map((d, i) => (
                  <button key={d.id} onClick={() => setOnglet(i)} title={d.name}
                    style={{ border: 'none', borderRadius: 6, padding: '5px 10px', fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT, background: onglet === i ? ACCENT : '#F2F2F7', color: onglet === i ? '#fff' : '#1D1D1F' }}>
                    {nomCourt(d, modele)}
                  </button>
                ))}
              </div>
            )}
            <div style={{ flex: '1 1 auto', minHeight: 0 }}><FitPreview html={html} /></div>
          </div>
        </div>
        {(manque.length > 0 || aFaire.length > 0 || delai) && (
          <div style={{ fontSize: '12px', marginTop: 10, flex: '0 0 auto', lineHeight: 1.5 }}>
            {delai && <div style={{ color: ACCENT, fontWeight: 600 }}>⚠ {delai}</div>}
            {manque.length > 0 && <div style={{ color: ACCENT }}>À saisir : {manque.map((v) => v.label || v.key).join(' · ')}</div>}
            {aFaire.length > 0 && <div style={{ color: AMBRE }}>⚠ {aFaire.map((a) => `Annexe ${a.annexeNo} : ${etat(a).txt.replace('⚠ ', '')}`).join(' · ')}</div>}
          </div>
        )}
        <div style={{ display: 'flex', gap: 10, marginTop: 12, flex: '0 0 auto', flexWrap: 'wrap' }}>
          <button onClick={generer} disabled={busy || bloque || !prospect.trim()} title={delai || (manque.length ? 'Des variables obligatoires sont vides' : '')}
            style={{ ...primary, flex: 1, opacity: (busy || bloque || !prospect.trim()) ? 0.6 : 1, cursor: (busy || bloque) ? 'default' : 'pointer' }}>{libelleBouton}</button>
          <button onClick={imprimerTout} disabled={bloque} title={docs.length > 1 ? 'Le document et ses annexes en un PDF (sans les fichiers joints)' : 'Aperçu A4 → PDF'}
            style={{ ...btn, opacity: bloque ? 0.6 : 1 }}>🖨 PDF</button>
          <button onClick={onClose} style={btn}>Annuler</button>
        </div>
      </div>
    </div>
  )
}
