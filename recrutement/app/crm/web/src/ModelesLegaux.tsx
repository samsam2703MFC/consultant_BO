/**
 * Légal → Registre légal → « DIP et contrat » (client, oct. 2026 : « dans le
 * registre légal je dois avoir le DIP et le contrat de franchise, avec les
 * variables et ce qui a été fait précédemment »).
 *
 * Une LECTURE de ce qui existe ailleurs — rien n'est saisi ici :
 *  - les deux modèles (DIP `dip`, Contrat de franchise `dip-annexe-7`) : mise à
 *    jour, étapes, aperçu (valeurs du réseau posées, le reste en surligné) ;
 *  - les annexes du DIP (texte · pièces jointes · étude de marché) et du
 *    contrat (documents du registre « Annexe du contrat ») ;
 *  - TOUTES les variables : où elles servent (DIP / contrat), d'où vient la
 *    valeur (candidat, condition du contrat, saisie à la génération) et la
 *    valeur du réseau (Conditions du contrat) ;
 *  - l'historique : chaque DIP / contrat déjà généré, par candidat.
 * Le texte se modifie dans Paramètres → Documents & mise en page, les
 * conditions dans Contrats → Conditions du contrat.
 */
import { useEffect, useMemo, useState } from 'react'
import { listDocuments, lireDocTermes, type DocItem, type DocTemplate, type DocTermes, type LegalDoc } from './api'
import { GROUPES } from './ConditionsContrat'
import { printAsPdf } from './Documents'
import { useBudget, useTfbuddy } from './tfbuddy'
import { applyLayout, appliquerSi, expandDocCharts, mergeDoc, sanitizeDocHtml, DOC_REGISTRY } from './docmerge'

const MUT = '#86868B'
const SEC = '#5A5A5F'
const LIGNE = 'rgba(60,60,67,.1)'
const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const AMBRE = '#A4520F'
const bouton: React.CSSProperties = { border: '0.5px solid transparent', background: '#F2F2F7', color: '#1D1D1F', borderRadius: 6, padding: '5px 10px', fontSize: 12, fontWeight: 500, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }
const carte: React.CSSProperties = { background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 14, overflow: 'hidden' }
const titreBloc: React.CSSProperties = { padding: '10px 14px', borderBottom: `1px solid ${LIGNE}`, fontSize: 10.5, fontWeight: 600, letterSpacing: '.08em', textTransform: 'uppercase', color: MUT, display: 'flex', alignItems: 'center', gap: 8 }
const tete: React.CSSProperties = { display: 'flex', alignItems: 'center', gap: 10, padding: '7px 14px', borderBottom: `1px solid ${LIGNE}`, fontSize: 10, fontWeight: 600, letterSpacing: '.06em', textTransform: 'uppercase', color: MUT, background: '#FBFBFD' }
const ligne: React.CSSProperties = { display: 'flex', alignItems: 'center', gap: 10, padding: '8px 14px', borderTop: `1px solid ${LIGNE}`, fontSize: 12.5 }
const court = (s: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s ?? ''); return m ? `${m[3]}/${m[2]}/${m[1].slice(2)}` : '' }
const STATUTS: Record<string, { l: string; c: string }> = { brouillon: { l: 'Brouillon', c: MUT }, genere: { l: 'Généré', c: '#1D1D1F' }, envoye: { l: 'Envoyé', c: '#2457A6' }, signe: { l: '✓ Signé', c: VERT } }
const CONDITIONS = new Set(GROUPES.flatMap((g) => g.cles))
/** Libellé d'une source automatique (« candidate.name » → « Nom complet »). */
const LIB_SOURCE = new Map(DOC_REGISTRY.flatMap((c) => c.items.map((i) => [i.source, i.label] as const)))
const badge = (t: string, bg: string, fg: string, w = 64) => <span style={{ width: w, flex: '0 0 auto', textAlign: 'center', fontSize: 10.5, fontWeight: 600, borderRadius: 5, padding: '3px 0', background: bg, color: fg }}>{t}</span>

export default function ModelesLegaux({ templates, docsRegistre, layout, onOuvrir, onReglages, onConditions }: {
  templates: DocTemplate[]
  /** Le registre (pour les annexes : quel document alimente quelle annexe). */
  docsRegistre: LegalDoc[]
  /** La mise en page des documents (aperçu). */
  layout?: string
  /** Ouvre la fiche d'un candidat (par son nom). */
  onOuvrir: (nom: string) => void
  /** Paramètres → Documents & mise en page (les textes). */
  onReglages: () => void
  /** Contrats → Conditions du contrat. */
  onConditions: () => void
}) {
  const [termes, setTermes] = useState<DocTermes | null>(null)
  const [generes, setGeneres] = useState<DocItem[] | null>(null)
  const [apercu, setApercu] = useState<DocTemplate | null>(null)
  const [tout, setTout] = useState(false)
  useEffect(() => { void lireDocTermes().then(setTermes); void listDocuments().then(setGeneres) }, [])
  // Annexe 9 (TF Buddy) et 11 (budget) : lus d'avance, l'aperçu et le PDF les développent.
  useTfbuddy(true)
  useBudget(true)

  const dip = templates.find((t) => t.code === 'dip') ?? null
  const contrat = templates.find((t) => t.code === 'dip-annexe-7') ?? null
  const associe = templates.find((t) => t.code === 'contrat-associe') ?? null
  const avenant = templates.find((t) => t.code === 'avenant-contrat') ?? null
  const convention = templates.find((t) => t.code === 'convention-pret') ?? null
  const pacte = templates.find((t) => t.code === 'pacte-actionnaires') ?? null
  const annexes = useMemo(() => (dip ? templates.filter((t) => t.annexeDe === dip.id).sort((a, b) => (a.annexeNo ?? 0) - (b.annexeNo ?? 0)) : []), [templates, dip])
  const reseau = termes?.reseau ?? {}

  // Les variables : une ligne par clé, où elle sert, d'où vient sa valeur.
  const variables = useMemo(() => {
    const m = new Map<string, { key: string; label: string; source: string; defaut: string; dip: boolean; contrat: boolean }>()
    const poser = (t: DocTemplate | null, cote: 'dip' | 'contrat') => {
      for (const v of t?.variables ?? []) {
        const x = m.get(v.key) ?? { key: v.key, label: v.label || v.key, source: String(v.source || 'manual'), defaut: v.defaultValue ?? '', dip: false, contrat: false }
        if (!x.defaut && v.defaultValue) x.defaut = v.defaultValue
        x[cote] = true
        m.set(v.key, x)
      }
    }
    poser(dip, 'dip'); annexes.filter((a) => a.code !== 'dip-annexe-7').forEach((a) => poser(a, 'dip')); poser(contrat, 'contrat'); poser(associe, 'contrat'); poser(avenant, 'contrat'); poser(convention, 'contrat'); poser(pacte, 'contrat')
    const l = [...m.values()]
    const rang = (k: string) => { const i = GROUPES.findIndex((g) => g.cles.includes(k)); return i < 0 ? 99 : i }
    return l.sort((a, b) => rang(a.key) - rang(b.key) || a.label.localeCompare(b.label, 'fr'))
  }, [dip, contrat, associe, avenant, convention, pacte, annexes])

  const idsModeles = new Set([dip?.id, contrat?.id, associe?.id, avenant?.id, convention?.id, pacte?.id].filter((x): x is number => x != null))
  const historique = (generes ?? []).filter((d) => d.templateId != null && idsModeles.has(d.templateId)).sort((a, b) => b.createdAt.localeCompare(a.createdAt))
  const annexesContrat = docsRegistre.filter((x) => x.contratAnnexe).sort((a, b) => (a.contratAnnexe ?? 0) - (b.contratAnnexe ?? 0))

  /* Imprimer en PDF (client, oct. 2026 : « un bouton imprimer en PDF, que je puisse
     valider les sauts de page ») : la mise en page des documents (marges, n° de page,
     paraphe sur chaque feuille), les valeurs du réseau et les défauts ; les données du
     candidat restent surlignées. Le DIP part avec toutes ses annexes, comme le dossier
     généré (annexe 7 = « Projet de contrat ») ; les autres modèles seuls. */
  const imprimer = (t: DocTemplate) => {
    const docs = dip && t.id === dip.id ? [dip, ...annexes] : [t]
    const saut = '<div style="break-before:page;page-break-before:always"></div>'
    printAsPdf(docs.length > 1 ? `${t.name} et ses ${docs.length - 1} annexes` : t.name,
      applyLayout(layout, docs.map((d) => rendreModele(d, variables, reseau, docs.length > 1)).join(saut)))
  }

  if (!dip && !contrat) return <div style={{ fontSize: 13, color: '#9B2C2C' }}>⚠ Les modèles du DIP et du contrat de franchise sont introuvables — Paramètres → Documents & mise en page.</div>

  const valeurAffichee = (v: { key: string; source: string; defaut: string }) => {
    if (CONDITIONS.has(v.key)) {
      if ((reseau[v.key] ?? '').trim()) return { t: reseau[v.key], o: 'réseau', c: '#1D1D1F' }
      if (v.defaut) return { t: v.defaut, o: 'défaut', c: '#1D1D1F' }
      return { t: 'non fixée — à saisir à la génération', o: '', c: AMBRE }
    }
    if (v.source !== 'manual') return { t: LIB_SOURCE.get(v.source) ?? v.source, o: 'fiche', c: SEC }
    return v.defaut ? { t: v.defaut, o: 'défaut', c: '#1D1D1F' } : { t: 'à saisir à la génération', o: '', c: MUT }
  }

  const carteModele = (t: DocTemplate | null, icone: string, titre: string, n: { annexes: number }) => t && (
    <div style={{ ...carte, padding: 14, display: 'grid', gap: 8 }} className="crm-ml-carte">
      <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
        <span style={{ fontSize: 20 }}>{icone}</span>
        <span style={{ flex: 1, minWidth: 0 }}>
          <span style={{ display: 'block', fontSize: 15, fontWeight: 600 }}>{titre}</span>
          <span style={{ display: 'block', fontSize: 11.5, color: MUT }} title={t.description || undefined}>{t.name} · mis à jour le {court(t.updatedAt)}</span>
        </span>
      </div>
      <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', fontSize: 11.5 }}>
        {(t.stages ?? []).map((s) => <span key={s.stageLabel} style={{ background: '#F2F2F7', borderRadius: 5, padding: '3px 7px' }} title={s.required ? 'Obligatoire à cette étape' : undefined}>Étape « {s.stageLabel} »{s.required ? ' · obligatoire' : ''}</span>)}
        <span style={{ background: '#F2F2F7', borderRadius: 5, padding: '3px 7px' }}>{t.variables.length} variables</span>
        {n.annexes > 0 && <span style={{ background: '#F2F2F7', borderRadius: 5, padding: '3px 7px' }}>{n.annexes} annexes</span>}
        <span style={{ background: '#F2F2F7', borderRadius: 5, padding: '3px 7px' }}>{historique.filter((d) => d.templateId === t.id).length} généré(s)</span>
      </div>
      <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
        <button type="button" style={bouton} onClick={() => setApercu(t)} title="Le texte avec les valeurs du réseau ; les données du candidat restent surlignées">👁 Aperçu</button>
        <button type="button" style={bouton} onClick={() => imprimer(t)}
          title={(dip && t.id === dip.id ? `Le DIP et ses ${annexes.length} annexes en un PDF, tel qu’il s’imprime` : 'Le document tel qu’il s’imprime')
            + ' : sauts de page, n° de page, paraphe ; valeurs du réseau, données du candidat surlignées'}>
          🖨 {dip && t.id === dip.id ? `PDF du DIP + ${annexes.length} annexes` : 'Imprimer en PDF'}
        </button>
        <button type="button" style={bouton} onClick={onReglages}>✎ Modifier le texte</button>
        <button type="button" style={bouton} onClick={onConditions}>Conditions du contrat →</button>
      </div>
    </div>
  )

  return (
    <div style={{ display: 'grid', gap: 14 }}>
      <div className="crm-ml-cartes" style={{ display: 'grid', gridTemplateColumns: 'repeat(2, minmax(0, 1fr))', gap: 12 }}>
        {carteModele(dip, '📄', 'DIP — Document d’information précontractuelle', { annexes: annexes.length })}
        {carteModele(contrat, '✍️', 'Contrat de franchise', { annexes: annexesContrat.length + 2 })}
        {carteModele(associe, '🤝', 'Contrat d’associé', { annexes: 0 })}
        {carteModele(avenant, '📝', 'Avenant au contrat', { annexes: 0 })}
        {carteModele(convention, '🏦', 'Convention de prêt avec garantie', { annexes: 0 })}
        {carteModele(pacte, '⚖️', 'Pacte d’actionnaires', { annexes: 0 })}
      </div>

      {/* Annexes du DIP */}
      {dip && (
        <div style={carte}>
          <div style={titreBloc}>Annexes du DIP <span style={{ fontWeight: 400, letterSpacing: 0, textTransform: 'none' }}>{annexes.length}</span></div>
          <div className="crm-ml-tete" style={tete}>
            <span style={{ width: 70, flex: '0 0 auto' }}>N°</span><span style={{ flex: '1 1 auto' }}>Annexe</span>
            <span style={{ width: 170, flex: '0 0 auto' }}>Contenu</span><span style={{ width: 240, flex: '0 0 auto' }}>Alimentée par le registre</span>
          </div>
          {annexes.map((a) => {
            const pieces = a.annexes?.length ?? 0
            const contenu = a.code === 'dip-annexe-7' ? badge('Le contrat', '#F2F2F7', '#1D1D1F', 170)
              : a.pieceExigee ? (pieces ? badge(`📎 ${pieces} pièce${pieces > 1 ? 's' : ''}`, '#E3F1E6', VERT, 170) : badge('⚠ fichier à déposer', '#FBEBD9', AMBRE, 170))
              : a.jointEtude ? badge('texte + étude de marché', '#EAF0FB', '#2457A6', 170) : badge('texte', '#F2F2F7', SEC, 170)
            const regs = docsRegistre.filter((x) => x.annexe === a.code)
            return (
              <div key={a.id} className="crm-ml-ligne" style={ligne}>
                <span style={{ width: 70, flex: '0 0 auto', fontWeight: 600 }}>Annexe {a.annexeNo}</span>
                <span style={{ flex: '1 1 auto', minWidth: 0 }}>{a.name.replace(/^DIP · Annexe \d+ — /, '')}</span>
                {contenu}
                <span className="crm-ml-c" style={{ width: 240, flex: '0 0 auto', fontSize: 11.5, color: regs.length ? '#1D1D1F' : '#C7C7CC' }}>
                  {regs.length ? regs.map((x) => `${x.nom}${x.jointAuDip ? ' 📎' : ' (fichier à déposer)'}`).join(' · ') : '—'}
                </span>
              </div>
            )
          })}
        </div>
      )}

      {/* Annexes du contrat */}
      {contrat && (
        <div style={carte}>
          <div style={titreBloc}>Annexes du contrat <span style={{ fontWeight: 400, letterSpacing: 0, textTransform: 'none' }}>{annexesContrat.length + 1}</span></div>
          {annexesContrat.map((x) => (
            <div key={x.id} className="crm-ml-ligne" style={ligne}>
              <span style={{ width: 70, flex: '0 0 auto', fontWeight: 600 }}>Annexe {x.contratAnnexe}</span>
              <span style={{ flex: '1 1 auto', minWidth: 0 }}>{x.nom}</span>
              {x.jointAuContrat ? badge('📎 joint', '#E3F1E6', VERT, 170) : badge('⚠ fichier à déposer', '#FBEBD9', AMBRE, 170)}
            </div>
          ))}
          <div className="crm-ml-ligne" style={ligne}>
            <span style={{ width: 70, flex: '0 0 auto', fontWeight: 600 }}>—</span>
            <span style={{ flex: '1 1 auto', minWidth: 0 }}>Zone de chalandise</span>
            {badge('d’après la zone du lieu', '#EAF0FB', '#2457A6', 170)}
          </div>
        </div>
      )}

      {/* Variables */}
      <div style={carte}>
        <div style={titreBloc}>Variables <span style={{ fontWeight: 400, letterSpacing: 0, textTransform: 'none' }}>{variables.length}</span></div>
        <div className="crm-ml-tete" style={tete}>
          <span style={{ width: 190, flex: '0 0 auto' }}>Variable</span><span style={{ flex: '1 1 auto' }}>Libellé</span>
          <span style={{ width: 44, flex: '0 0 auto', textAlign: 'center' }}>DIP</span><span style={{ width: 58, flex: '0 0 auto', textAlign: 'center' }}>Contrat</span>
          <span style={{ width: 96, flex: '0 0 auto' }}>Source</span><span style={{ width: 280, flex: '0 0 auto' }}>Valeur</span>
        </div>
        {variables.map((v) => {
          const val = valeurAffichee(v)
          const src = CONDITIONS.has(v.key) ? badge('Condition', '#F6E8EA', ACCENT, 96) : v.source !== 'manual' ? badge('Fiche', '#EAF0FB', '#2457A6', 96) : badge('À la génération', '#F2F2F7', SEC, 96)
          return (
            <div key={v.key} className="crm-ml-ligne" style={ligne}>
              <code style={{ width: 190, flex: '0 0 auto', fontSize: 11.5, color: SEC, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }} title={`{{ ${v.key} }}`}>{`{{ ${v.key} }}`}</code>
              <span style={{ flex: '1 1 auto', minWidth: 0 }}>{v.label}</span>
              <span className="crm-ml-c" data-l="DIP" style={{ width: 44, flex: '0 0 auto', textAlign: 'center', color: v.dip ? VERT : '#C7C7CC' }}>{v.dip ? '✓' : '—'}</span>
              <span className="crm-ml-c" data-l="Contrat" style={{ width: 58, flex: '0 0 auto', textAlign: 'center', color: v.contrat ? VERT : '#C7C7CC' }}>{v.contrat ? '✓' : '—'}</span>
              {src}
              <span className="crm-ml-c" style={{ width: 280, flex: '0 0 auto', fontSize: 11.5, color: val.c, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }} title={val.t}>
                {val.t}{val.o ? <span style={{ color: MUT }}> · {val.o}</span> : null}
              </span>
            </div>
          )
        })}
      </div>

      {/* Ce qui a déjà été fait : les DIP et contrats générés */}
      <div style={carte}>
        <div style={titreBloc}>Déjà générés <span style={{ fontWeight: 400, letterSpacing: 0, textTransform: 'none' }}>{generes === null ? '…' : historique.length}</span></div>
        {generes !== null && historique.length === 0 && <div style={{ padding: 14, fontSize: 12.5, color: MUT }}>Aucun DIP ni contrat généré pour l’instant.</div>}
        {historique.length > 0 && (
          <div className="crm-ml-tete" style={tete}>
            <span style={{ flex: '1 1 auto' }}>Candidat</span><span style={{ width: 92, flex: '0 0 auto' }}>Document</span>
            <span style={{ width: 150, flex: '0 0 auto' }}>Étape</span><span style={{ width: 76, flex: '0 0 auto' }}>Statut</span>
            <span style={{ width: 76, flex: '0 0 auto' }}>Le</span><span style={{ width: 120, flex: '0 0 auto' }}>Par</span>
          </div>
        )}
        {(tout ? historique : historique.slice(0, 30)).map((d) => {
          const st = STATUTS[d.status] ?? { l: d.status, c: SEC }
          return (
            <div key={d.id} className="crm-ml-ligne" style={ligne}>
              <span style={{ flex: '1 1 auto', minWidth: 0 }}>
                {d.prospect ? <button type="button" onClick={() => onOuvrir(d.prospect ?? '')} style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, fontWeight: 600, fontSize: 12.5, cursor: 'pointer', fontFamily: 'inherit', textAlign: 'left' }} title="Ouvrir sa fiche">{d.prospect}</button> : <span style={{ color: MUT }}>—</span>}
              </span>
              {d.templateId === dip?.id ? badge('DIP', '#F2F2F7', '#1D1D1F', 92) : d.templateId === associe?.id ? badge('Associé', '#F6E8EA', ACCENT, 92) : d.templateId === avenant?.id ? badge('Avenant', '#FBF3E6', AMBRE, 92) : d.templateId === convention?.id ? badge('Prêt', '#EAF1F8', '#2E5E8C', 92) : d.templateId === pacte?.id ? badge('Pacte', '#EEF0FA', '#3F4A8C', 92) : badge('Contrat', '#F6E8EA', ACCENT, 92)}
              <span className="crm-ml-c" style={{ width: 150, flex: '0 0 auto', fontSize: 11.5, color: SEC, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{d.stageLabel || '—'}</span>
              <span className="crm-ml-c" style={{ width: 76, flex: '0 0 auto', fontSize: 11.5, fontWeight: 600, color: st.c }}>{st.l}</span>
              <span className="crm-ml-c" style={{ width: 76, flex: '0 0 auto', fontSize: 11.5 }}>{court(d.createdAt)}</span>
              <span className="crm-ml-c" style={{ width: 120, flex: '0 0 auto', fontSize: 11.5, color: MUT, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{d.createdBy || ''}</span>
            </div>
          )
        })}
        {!tout && historique.length > 30 && <div style={{ padding: '8px 14px', borderTop: `1px solid ${LIGNE}` }}><button type="button" style={bouton} onClick={() => setTout(true)}>Afficher les {historique.length}</button></div>}
      </div>

      {apercu && <Apercu modele={apercu} variables={variables} reseau={reseau} layout={layout} onClose={() => setApercu(null)} onImprimer={() => printAsPdf(apercu.name, applyLayout(layout, rendreModele(apercu, variables, reseau, false)))} />}
    </div>
  )
}

/** Le texte d'un modèle : valeurs du réseau et défauts posés, paragraphes conditionnels
 *  appliqués, données du candidat surlignées. `dansDossier` : imprimé avec le DIP (le
 *  contrat s'ouvre alors sur « ANNEXE 7 : PROJET DE CONTRAT ») ; seul, le contrat est
 *  celui de l'étape Signature (« CONTRAT DE FRANCHISE »). */
function rendreModele(modele: DocTemplate, variables: { key: string; defaut: string }[], reseau: Record<string, string>, dansDossier: boolean): string {
  const vals: Record<string, string> = {}
  for (const v of variables) { const r = (reseau[v.key] ?? '').trim(); if (r) vals[v.key] = r; else if (v.defaut) vals[v.key] = v.defaut }
  vals.dans_dossier = dansDossier ? 'oui' : ''
  const corps = mergeDoc(appliquerSi(expandDocCharts(modele.body, vals), vals), vals)
    .replace(/\{\{\s*([\w.-]+)\s*\}\}/g, '<mark style="background:#FDF0C8;padding:0 2px;border-radius:3px">{{ $1 }}</mark>')
  return sanitizeDocHtml(corps)
}

/** L'aperçu d'un modèle : valeurs du réseau et défauts posés, données du candidat surlignées. */
function Apercu({ modele, variables, reseau, layout, onClose, onImprimer }: {
  modele: DocTemplate
  variables: { key: string; defaut: string }[]
  reseau: Record<string, string>
  layout?: string
  onClose: () => void
  onImprimer: () => void
}) {
  useEffect(() => {
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); onClose() } }
    window.addEventListener('keydown', k, true)
    return () => window.removeEventListener('keydown', k, true)
  }, [onClose])
  // le contrat seul (étape Signature) ; le DIP tel qu'il part
  const html = useMemo(() => applyLayout(layout, rendreModele(modele, variables, reseau, false)), [modele, variables, reseau, layout])
  return (
    <div className="crm-plein-fond" onClick={onClose} style={{ position: 'fixed', inset: 0, zIndex: 250, background: 'rgba(0,0,0,.35)', display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16 }}>
      <div onClick={(e) => e.stopPropagation()} style={{ background: '#fff', borderRadius: 14, width: 'min(920px, 100%)', height: 'min(92vh, 1100px)', display: 'flex', flexDirection: 'column', overflow: 'hidden', boxShadow: '0 20px 60px rgba(0,0,0,.25)' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '10px 14px', borderBottom: `1px solid ${LIGNE}` }}>
          <span style={{ fontSize: 14, fontWeight: 600, flex: 1, minWidth: 0 }} title="Valeurs du réseau et défauts posés ; les données du candidat restent surlignées">Aperçu — {modele.name}</span>
          <button type="button" onClick={onImprimer} style={bouton} title="Tel qu’il s’imprime : sauts de page, n° de page, paraphe">🖨 Imprimer en PDF</button>
          <button type="button" onClick={onClose} aria-label="Fermer" style={{ ...bouton, width: 28, height: 28, padding: 0 }}>✕</button>
        </div>
        <iframe title={`Aperçu — ${modele.name}`} srcDoc={html} sandbox="" style={{ flex: 1, border: 'none', width: '100%' }} />
      </div>
    </div>
  )
}
