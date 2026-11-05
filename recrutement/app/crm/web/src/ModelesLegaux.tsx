/**
 * Légal → Registre légal → « DIP et contrat » (client, oct. 2026 : « dans le
 * registre légal je dois avoir le DIP et le contrat de franchise, avec les
 * variables et ce qui a été fait précédemment » ; 31 oct. 2026 : « une liste drag
 * and drop avec les conditions et déclencheurs pour la suite des contrats, et en
 * toggle un tableau avec les données communes et pour chaque contrat » — maquette
 * validée « ok code la maquette »).
 *
 * Deux présentations (bascule, choix du poste) :
 *  - « ⇅ Chaîne des contrats » : la chaîne ENREGISTRÉE (lib/chaine.php,
 *    /contrats/chaine) — ordre glissé-déposé, déclencheur (une étape · avec un autre
 *    maillon · à la demande), condition, obligatoire ; « Enregistrer » relie aussi
 *    chaque modèle à l'étape de son déclencheur. Un dossier (simulé, ou un vrai
 *    candidat : ses valeurs retenues) éteint les maillons dont la condition n'est
 *    pas remplie. L'assistant franchisé lit la même chaîne. Dessous : annexes du DIP
 *    et du contrat, déjà générés.
 *  - « ▦ Données » : chaque variable des modèles de la chaîne, une colonne par
 *    maillon — communes ou propres, d'où vient la valeur, celle du réseau ou du
 *    dossier choisi.
 * Le texte se modifie dans Paramètres → Documents & mise en page, les conditions
 * dans Contrats → Conditions du contrat.
 */
import { useEffect, useMemo, useRef, useState } from 'react'
import {
  ecrireChaine, lireChaine, lireDocValeurs, listDocuments, rangAnnexe,
  lireDocTermes, type ChaineContrats, type DocItem, type DocTemplate, type DocTermes, type LegalDoc, type MaillonChaine,
} from './api'
import { GROUPES } from './ConditionsContrat'
import { printAsPdf } from './Documents'
import { useBudget, useTfbuddy } from './tfbuddy'
import { applyLayout, appliquerSi, corpsModele, expandDocCharts, mergeDoc, nomModele, sanitizeDocHtml, valeursAffichees, DOC_REGISTRY, type LangDoc } from './docmerge'
import { CONDS_CHAINE, condRemplie, dossierDe, etapeDuModele, geste, nomCourt, nomMaillon, racine, type DossierChaine } from './chaine'
import { aSigne, clamp, type Candidate, type Stage } from './data'
import { couvertureHtml, MARQUE_COUV, MARQUE_PRESENTATION, presentationHtml } from './presentation'
import { appliquerReseauDip, lireReseauDip, MARQUE_RESEAU_DIP, RESEAU_DIP_CLE } from './reseauDip'
import VariablesAnnexe, { ANNEXE_VARS } from './VariablesAnnexe'
import { associeDe, civiliteDe, naissanceDe, nationaliteDe, personne2De, situationDe } from './etatCivil'
import { CLES_DOSSIER } from './DonneesDossier'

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
const choix: React.CSSProperties = { width: '100%', appearance: 'auto', border: '1px solid transparent', background: '#F2F2F7', borderRadius: 6, padding: '6px 8px', fontSize: 12.5, fontWeight: 500, fontFamily: 'inherit', color: '#1D1D1F' }
const court = (s: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s ?? ''); return m ? `${m[3]}/${m[2]}/${m[1].slice(2)}` : '' }
const STATUTS: Record<string, { l: string; c: string }> = { brouillon: { l: 'Brouillon', c: MUT }, genere: { l: 'Généré', c: '#1D1D1F' }, envoye: { l: 'Envoyé', c: '#2457A6' }, signe: { l: '✓ Signé', c: VERT } }
const CONDITIONS = new Set(GROUPES.flatMap((g) => g.cles))

/** Libellé d'une source automatique (« candidate.name » → « Nom complet »). */
const LIB_SOURCE = new Map(DOC_REGISTRY.flatMap((c) => c.items.map((i) => [i.source, i.label] as const)))
const badge = (t: string, bg: string, fg: string, w = 64, titre?: string) => <span title={titre} style={{ width: w, flex: '0 0 auto', textAlign: 'center', fontSize: 10.5, fontWeight: 600, borderRadius: 5, padding: '3px 0', background: bg, color: fg, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{t}</span>
const sansAccent = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const VUE_CLE = 'atelierby.crm.registreVue'

/** D'où vient la valeur d'une variable (colonne « Source » du tableau des données). */
/** Données de la fiche (onglet Profil) que Générer relit : civilité, naissance, domicile, état civil. */
const FICHE_ETAT = new Set(['civilite', 'naissance', 'adresse_domicile', 'nationalite', 'situation_matrimoniale', 'deuxieme_personne', 'civilite_2', 'nom_2', 'naissance_2', 'adresse_domicile_2', 'email_2', 'telephone_2'])
function sourceDe(key: string, source: string): { l: string; bg: string; fg: string; titre: string } {
  if (key === 'reseau_points_vente' || key === 'reseau_franchises') return { l: 'Cockpit', bg: '#E3F1E6', fg: VERT, titre: 'Boutiques actives du Cockpit' }
  if (key === 'territoire' || key === 'ca_maturite') return { l: 'Emplacement', bg: '#E3F1E6', fg: VERT, titre: key === 'territoire' ? 'La zone de chalandise de l’emplacement' : 'Le CA du dossier d’implantation ou de l’emplacement' }
  if (source === 'system.today') return { l: 'Date du jour', bg: '#F2F2F7', fg: SEC, titre: 'Posée à la génération, modifiable' }
  if (source !== 'manual' || FICHE_ETAT.has(key)) return { l: 'Fiche', bg: '#EAF0FB', fg: '#2457A6', titre: key === 'civilite' ? 'Le sexe de la fiche' : FICHE_ETAT.has(key) ? 'Onglet Profil de la fiche du candidat' : (LIB_SOURCE.get(source) ?? source) }
  if (CONDITIONS.has(key)) return { l: 'Conditions', bg: '#F6E8EA', fg: ACCENT, titre: 'Contrats → Conditions du contrat (réseau, adaptées par lieu)' }
  if (CLES_DOSSIER.has(key)) return { l: 'Fiche', bg: '#EAF0FB', fg: '#2457A6', titre: 'Fiche → Profil → « Dossier DIP et contrat » (aussi dans l’assistant franchisé et Générer)' }
  return { l: 'À la génération', bg: '#F2F2F7', fg: SEC, titre: 'Saisi dans la fenêtre Générer, retenu pour le candidat' }
}
/** Groupes du tableau des données (dans l'ordre). */
const GROUPES_DONNEES: [string, RegExp][] = [
  ['Le candidat', /^(civilite|nom|naissance|adresse_domicile|email|telephone|zone|date|nationalite|situation_matrimoniale)$/],
  ['Deuxième personne', /(_2|^deuxieme_personne)$/],
  ['Société du franchisé', /^(franchise_|fiduciaire|comptable|apport_)/],
  ['L’associé', /^associe/],
  ['Le lieu', /^(territoire|ref_territoire|pdv_|ca_maturite|croissance_ca)/],
  ['Montants et redevances', /^(droit_entree|acompte|com_|garantie|redevance_)/],
  ['Formation, mobilier, bail', /^(formation_|delai_mobilier|bail_)/],
  ['Réseau', /^reseau_/],
  ['Dates, numéros, remise', /^(date_|dip_numero|lieu_remise|mode_remise)/],
  ['Convention de prêt', /^(pret_|preteur)/],
  ['Pacte d’actionnaires', /^(pacte_|franchiseur_)/],
  ['Avenant', /^avenant_/],
]
const groupeDe = (k: string) => GROUPES_DONNEES.find(([, re]) => re.test(k))?.[0] ?? 'Autres'

type Maillon = MaillonChaine & { etape?: string }

export default function ModelesLegaux({ templates, templatesLus = 'ok', onRelireModeles, docsRegistre, layout, onOuvrir, onReglages, onConditions, stages = [], candidates = [], onModeles }: {
  templates: DocTemplate[]
  templatesLus?: 'lecture' | 'ok' | 'echec'
  onRelireModeles?: () => void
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
  /** Les étapes du parcours (déclencheurs, délais) et les candidats (dossier simulé). */
  stages?: Stage[]
  candidates?: Candidate[]
  /** Les liens d'étape des modèles ont changé (chaîne enregistrée) : relire les modèles. */
  onModeles?: () => void
}) {
  const [termes, setTermes] = useState<DocTermes | null>(null)
  const [generes, setGeneres] = useState<DocItem[] | null>(null)
  const [apercu, setApercu] = useState<DocTemplate | null>(null)
  const [annexeVars, setAnnexeVars] = useState<string | null>(null)
  const [tout, setTout] = useState(false)
  useEffect(() => { void lireDocTermes().then(setTermes); void listDocuments().then(setGeneres) }, [])
  // Annexe 9 (TF Buddy) et 11 (budget) : lus d'avance, l'aperçu et le PDF les développent.
  useTfbuddy(true)
  useBudget(true)
  const [vise, setVise] = useState('')
  const [vue, setVueEtat] = useState<'chaine' | 'donnees'>(() => { try { return localStorage.getItem(VUE_CLE) === 'donnees' ? 'donnees' : 'chaine' } catch { return 'chaine' } })
  const setVue = (v: 'chaine' | 'donnees') => { setVueEtat(v); try { localStorage.setItem(VUE_CLE, v) } catch { /* poste sans stockage */ } }

  const parCode = (code: string) => templates.find((t) => t.code === code)
  const dip = parCode('dip') ?? null
  const contrat = parCode('dip-annexe-7') ?? null
  const annexes = useMemo(() => (dip ? templates.filter((t) => t.annexeDe === dip.id).sort((a, b) => rangAnnexe(a) - rangAnnexe(b)) : []), [templates, dip])
  const reseau = termes?.reseau ?? {}

  /* ---- la chaîne : enregistrée, et le brouillon en cours (null = rien de modifié) ---- */
  const [srv, setSrv] = useState<ChaineContrats | null>(null)
  const [erreurChaine, setErreurChaine] = useState(false)
  const [brouillon, setBrouillon] = useState<Maillon[] | null>(null)
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState('')
  useEffect(() => { void lireChaine().then((d) => { if (d) setSrv(d); else setErreurChaine(true) }) }, [])
  const avecEtapes = (l: MaillonChaine[]): Maillon[] => l.map((m) => (m.dec === 'etape' ? { ...m, etape: etapeDuModele(parCode(m.code), templates) } : { ...m }))
  const chaine: Maillon[] = useMemo(() => brouillon ?? avecEtapes(srv?.chaine ?? []), [brouillon, srv, templates])   // eslint-disable-line react-hooks/exhaustive-deps
  const changer = (fn: (l: Maillon[]) => Maillon[]) => { setMsg(''); setBrouillon(fn(chaine.map((m) => ({ ...m })))) }
  const enregistrer = async () => {
    setBusy(true)
    const r = await ecrireChaine(chaine)
    setBusy(false)
    if (!r.ok) {
      setMsg(r.error === 'etape' ? `⚠ Choisissez l’étape de « ${nomMaillon(r.code ?? '', parCode(r.code ?? ''))} ».` : '⚠ La chaîne n’a pas été enregistrée — réessayez.')
      return
    }
    setSrv(r.d); setBrouillon(null); setMsg('✓ Chaîne enregistrée')
    onModeles?.()
  }

  /* ---- le dossier : simulé (interrupteurs) ou un vrai candidat (ses valeurs retenues) ---- */
  const dipIdx = useMemo(() => stages.findIndex((s) => /\bdip\b/.test(sansAccent(s.name))), [stages])
  const sigIdx = useMemo(() => stages.findIndex((s) => /\bsignature\b/.test(sansAccent(s.name))), [stages])
  const dossiers = useMemo(() => candidates.filter((c) => dipIdx >= 0 && clamp(c.closed ? (c.closedStageIdx ?? c.stageIdx) : c.stageIdx, stages.length) >= dipIdx)
    .sort((a, b) => a.name.localeCompare(b.name, 'fr')), [candidates, dipIdx, stages.length])
  const [dossierNom, setDossierNom] = useState('')
  const [simu, setSimu] = useState<DossierChaine>({ pret: false, associe: true, constituee: false, deux: false, signe: false })
  const [valsDossier, setValsDossier] = useState<Record<string, string>>({})
  const [docsDossier, setDocsDossier] = useState<DocItem[]>([])
  const cand = dossierNom ? candidates.find((c) => c.name === dossierNom) : undefined
  useEffect(() => {
    setValsDossier({}); setDocsDossier([])
    if (!cand) { setSimu({ pret: false, associe: true, constituee: false, deux: false, signe: false }); return }
    let vivant = true
    void lireDocValeurs(cand.name).then((v) => { if (vivant) { setValsDossier(v); setSimu(dossierDe(v, aSigne(cand, sigIdx >= 0 ? sigIdx : null))) } })
    void listDocuments({ prospect: cand.name }).then((d) => { if (vivant) setDocsDossier(d) })
    return () => { vivant = false }
  }, [cand?.name, sigIdx])   // eslint-disable-line react-hooks/exhaustive-deps

  /* ---- les variables de chaque maillon (le DIP avec ses annexes qui ne sont pas des maillons) ---- */
  const codesChaine = new Set(chaine.map((m) => m.code))
  const varsDe = (m: Maillon): DocTemplate['variables'] => {
    const t = parCode(m.code)
    if (!t) return []
    const l = [...t.variables]
    for (const a of templates.filter((x) => x.annexeDe === t.id && !codesChaine.has(x.code ?? ''))) l.push(...a.variables)
    return l
  }
  const variables = useMemo(() => {
    const m = new Map<string, { key: string; label: string; source: string; defaut: string; defautNl: string; dans: Set<string> }>()
    for (const it of chaine) {
      for (const v of varsDe(it)) {
        const x = m.get(v.key) ?? { key: v.key, label: v.label || v.key, source: String(v.source || 'manual'), defaut: v.defaultValue ?? '', defautNl: v.defaultValueNl ?? '', dans: new Set<string>() }
        if (!x.defaut && v.defaultValue) x.defaut = v.defaultValue
        if (!x.defautNl && v.defaultValueNl) x.defautNl = v.defaultValueNl
        x.dans.add(it.code)
        m.set(v.key, x)
      }
    }
    return [...m.values()]
  }, [chaine, templates])   // eslint-disable-line react-hooks/exhaustive-deps
  const nVars = (code: string) => variables.filter((v) => v.dans.has(code)).length
  const nCommunes = (code: string) => variables.filter((v) => v.dans.has(code) && v.dans.size > 1).length

  const idsModeles = new Set(chaine.map((m) => parCode(m.code)?.id).filter((x): x is number => x != null))
  const historique = (generes ?? []).filter((d) => d.templateId != null && idsModeles.has(d.templateId)).sort((a, b) => b.createdAt.localeCompare(a.createdAt))
  const annexesContrat = docsRegistre.filter((x) => x.contratAnnexe).sort((a, b) => (a.contratAnnexe ?? 0) - (b.contratAnnexe ?? 0))
  const varsApercu = useMemo(() => variables.map((v) => ({ key: v.key, defaut: v.defaut, defautNl: v.defautNl })), [variables])

  /* Imprimer en PDF (client, oct. 2026 : « un bouton imprimer en PDF, que je puisse
     valider les sauts de page ») : la mise en page des documents (marges, n° de page,
     paraphe sur chaque feuille), les valeurs du réseau et les défauts ; les données du
     candidat restent surlignées. Le DIP part avec toutes ses annexes, comme le dossier
     généré (annexe 7 = « Projet de contrat ») ; les autres modèles seuls. */
  const imprimer = (t: DocTemplate, lang: LangDoc = 'fr') => {
    const docs = dip && t.id === dip.id ? [...annexes.filter((a) => a.code === 'dip-page-garde'), dip, ...annexes.filter((a) => a.code !== 'dip-page-garde')] : [t]
    const saut = '<div style="break-before:page;page-break-before:always"></div>'
    const nom = nomModele(t, lang)
    printAsPdf(docs.length > 1 ? `${nom} et ses ${docs.length - 1} annexes` : nom,
      applyLayout(layout, docs.map((d) => rendreModele(d, varsApercu, reseau, docs.length > 1, lang)).join(saut), lang))
  }

  if (!dip && !contrat) {
    if (templatesLus === 'lecture') return <div style={{ fontSize: 13, color: '#86868B' }}>Lecture des modèles…</div>
    if (templatesLus === 'echec') return (
      <div style={{ fontSize: 13, color: '#9B2C2C', display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
        ⚠ Les modèles de documents n’ont pas pu être lus (le serveur n’a pas répondu).
        {onRelireModeles && <button type="button" onClick={onRelireModeles} style={{ border: 0, background: '#F2F2F7', color: '#1D1D1F', borderRadius: 6, padding: '5px 10px', fontSize: 12.5, fontWeight: 500, cursor: 'pointer', fontFamily: 'inherit' }}>↻ Réessayer</button>}
      </div>)
    return <div style={{ fontSize: 13, color: '#9B2C2C' }}>⚠ Les modèles du DIP et du contrat de franchise sont introuvables — Paramètres → Documents & mise en page.</div>
  }

  const nApplique = chaine.filter((m) => condRemplie(m.cond, simu)).length
  return (
    <div style={{ display: 'grid', gap: 14 }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
        <div role="group" aria-label="Présentation" style={{ display: 'inline-flex', background: '#F2F2F7', borderRadius: 9, padding: 3, gap: 2 }}>
          {([['chaine', '⇅ Chaîne des contrats'], ['donnees', '▦ Données']] as const).map(([k, l]) => (
            <button key={k} type="button" aria-pressed={vue === k} onClick={() => setVue(k)}
              style={{ border: 'none', borderRadius: 7, padding: '6px 14px', fontSize: 13, fontFamily: 'inherit', cursor: 'pointer', background: vue === k ? '#fff' : 'transparent', fontWeight: 500, color: vue === k ? '#1D1D1F' : SEC, boxShadow: vue === k ? '0 1px 2px rgba(0,0,0,.08)' : 'none' }}>{l}</button>
          ))}
        </div>
        <span style={{ flex: 1 }} />
        <span style={{ fontSize: 12, color: MUT }}>{chaine.length} contrats · {nApplique} pour ce dossier · {variables.length} données</span>
      </div>

      {/* Le dossier : il éteint les maillons dont la condition n'est pas remplie, et donne ses valeurs au tableau. */}
      <div className="crm-ch-dossier" style={{ display: 'flex', alignItems: 'center', gap: 14, flexWrap: 'wrap', background: '#F8F8FA', border: `1px solid ${LIGNE}`, borderRadius: 12, padding: '9px 14px' }}>
        <span style={{ fontSize: 13, fontWeight: 600 }} title="Les contrats dont la condition n’est pas remplie pour ce dossier s’éteignent ; un vrai candidat donne ses valeurs retenues (assistant franchisé, Générer)">Dossier</span>
        <select value={dossierNom} onChange={(e) => setDossierNom(e.target.value)} aria-label="Dossier" style={{ ...choix, width: 'auto', minWidth: 220, background: '#fff', border: `1px solid ${LIGNE}` }}>
          <option value="">Dossier simulé</option>
          {dossiers.map((c) => <option key={c.name} value={c.name}>{c.name}{c.closed ? ' (arrêté)' : ''}</option>)}
        </select>
        {cand && <button type="button" style={bouton} onClick={() => onOuvrir(cand.name)}>Fiche ↗</button>}
        <span style={{ flex: 1 }} />
        {([['pret', 'Prêt de la marque'], ['associe', 'Contrat d’associé'], ['constituee', 'Société constituée'], ['deux', 'Deuxième personne'], ['signe', 'Contrat signé']] as const).map(([k, l]) => (
          <button key={k} type="button" role="switch" aria-checked={simu[k]} onClick={() => setSimu((s) => ({ ...s, [k]: !s[k] }))}
            title={cand ? 'Valeur du dossier — basculer ici ne change rien au dossier' : undefined}
            style={{ display: 'inline-flex', alignItems: 'center', gap: 8, border: 'none', background: 'none', padding: 0, fontSize: 12.5, fontWeight: 500, color: SEC, cursor: 'pointer', fontFamily: 'inherit' }}>
            <Interrupteur oui={simu[k]} />{l}
          </button>
        ))}
      </div>

      {vue === 'chaine'
        ? <>
          {erreurChaine && <div style={{ fontSize: 12.5, color: '#9B2C2C' }}>⚠ La chaîne des contrats n’a pas pu être lue — rechargez la page.</div>}
          {srv && <Chaine chaine={chaine} templates={templates} stages={stages} simu={simu} docsDossier={cand ? docsDossier : null}
            nVars={nVars} nCommunes={nCommunes} changer={changer} historique={historique}
            onApercu={setApercu} onImprimer={imprimer} onReglages={onReglages} onConditions={onConditions} onDonnees={(code) => { setVue('donnees'); setVise(code) }} />}
          {srv && (
            <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
              <AjouterMaillon templates={templates} chaine={chaine} onAjouter={(code) => changer((l) => [...l, { code, dec: 'demande', cond: 'toujours', oblig: false }])} />
              <span style={{ flex: 1 }} />
              {msg && <span style={{ fontSize: 12.5, fontWeight: 500, color: msg.startsWith('✓') ? VERT : '#9B2C2C' }}>{msg}</span>}
              {brouillon && <button type="button" style={{ ...bouton, padding: '8px 14px', fontSize: 13 }} onClick={() => { setBrouillon(null); setMsg('') }}>Annuler</button>}
              <button type="button" disabled={!brouillon || busy} onClick={() => void enregistrer()}
                title="Enregistre l’ordre, les déclencheurs, les conditions et relie chaque modèle à l’étape de son déclencheur"
                style={{ border: 'none', background: ACCENT, color: '#fff', borderRadius: 9, padding: '9px 18px', fontSize: 13, fontWeight: 600, fontFamily: 'inherit', cursor: !brouillon || busy ? 'default' : 'pointer', opacity: !brouillon || busy ? 0.5 : 1 }}>
                {busy ? 'Enregistrement…' : 'Enregistrer la chaîne'}
              </button>
            </div>
          )}

          {/* Annexes du DIP */}
          {dip && (
            <div style={carte}>
              <div style={titreBloc}>Annexes du DIP <span style={{ fontWeight: 400, letterSpacing: 0, textTransform: 'none' }}>{annexes.length}</span></div>
              <div className="crm-ml-tete" style={tete}>
                <span style={{ width: 70, flex: '0 0 auto' }}>N°</span><span style={{ flex: '1 1 auto' }}>Annexe</span>
                <span style={{ width: 170, flex: '0 0 auto' }}>Contenu</span><span style={{ width: 128, flex: '0 0 auto' }}>Variables</span><span style={{ width: 240, flex: '0 0 auto' }}>Alimentée par le registre</span>
              </div>
              {annexes.map((a) => {
                const pieces = a.annexes?.length ?? 0
                const contenu = a.code === 'dip-annexe-7' ? badge('Le contrat', '#F2F2F7', '#1D1D1F', 170)
                  : a.pieceExigee ? (pieces ? badge(`📎 ${pieces} pièce${pieces > 1 ? 's' : ''}`, '#E3F1E6', VERT, 170) : badge('⚠ fichier à déposer', '#FBEBD9', AMBRE, 170))
                  : a.jointEtude ? badge(a.etude === 'pre' ? 'texte + pré-étude' : 'texte + étude de marché', '#EAF0FB', '#2457A6', 170) : badge('texte', '#F2F2F7', SEC, 170)
                const regs = docsRegistre.filter((x) => x.annexe === a.code)
                return (
                  <div key={a.id} className="crm-ml-ligne" style={ligne}>
                    <span style={{ width: 70, flex: '0 0 auto', fontWeight: 600 }}>{a.code === 'dip-page-garde' ? 'Page de garde' : `Annexe ${a.annexeNo}`}</span>
                    <span style={{ flex: '1 1 auto', minWidth: 0 }}>{a.name.replace(/^DIP · Annexe \d+ — /, '')}</span>
                    {contenu}
                    <span style={{ width: 128, flex: '0 0 auto' }}>{(() => {
                      const av = ANNEXE_VARS.find((x) => x.code === a.code)
                      if (!av) return null
                      const cles = av.champs.filter((c) => !c.cle.endsWith('.nl'))
                      const ok = cles.filter((c) => (termes?.reseau?.[c.cle] ?? '').trim()).length
                      return <button type="button" onClick={() => setAnnexeVars(av.code)} title="Les données de l’annexe (les mêmes pour chaque DIP), lues dans le certificat déposé"
                        style={{ width: 120, border: 'none', borderRadius: 5, padding: '3px 6px', fontSize: 11, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', ...(ok < cles.length ? { background: '#FDF0EF', color: '#B42318' } : { background: '#E3F1E6', color: VERT }) }}>⚙ {ok}/{cles.length} variables</button>
                    })()}</span>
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
              <div style={titreBloc}>Annexes du contrat <span style={{ fontWeight: 400, letterSpacing: 0, textTransform: 'none' }}>{annexesContrat.length + 3}</span></div>
              {/* la série unique (DIP et contrat) : celles que le CRM produit, puis les pièces du registre, par numéro */}
              {[
                { n: 1, cle: 'zone', nom: 'Territoire concédé (zone de chalandise)', el: badge('d’après la zone du lieu', '#EAF0FB', '#2457A6', 170), title: 'La carte et les codes postaux de la zone de chalandise de l’emplacement' },
                { n: 14, cle: 'cert', nom: 'Étude de marché certifiée', el: badge('d’après l’emplacement', '#EAF0FB', '#2457A6', 170), title: 'Le PDF déposé sur l’emplacement du candidat (Emplacements → Éditer → Études de marché), joint au contrat généré seul' },
                { n: 15, cle: 'apport', nom: 'Déclaration d’apport personnel', el: badge('texte du contrat', '#EAF0FB', '#2457A6', 170), title: 'Rédigée dans le contrat (montant, détail, compte), signée avec lui' },
                ...annexesContrat.map((x) => ({ n: x.contratAnnexe ?? 0, cle: 'd' + x.id, nom: x.nom, el: x.jointAuContrat ? badge('📎 joint', '#E3F1E6', VERT, 170) : badge('⚠ fichier à déposer', '#FBEBD9', AMBRE, 170), title: undefined as string | undefined })),
              ].sort((a, b) => a.n - b.n).map((x) => (
                <div key={x.cle} className="crm-ml-ligne" style={ligne} title={x.title}>
                  <span style={{ width: 70, flex: '0 0 auto', fontWeight: 600 }}>Annexe {x.n}</span>
                  <span style={{ flex: '1 1 auto', minWidth: 0 }}>{x.nom}</span>
                  {x.el}
                </div>
              ))}
            </div>
          )}

          {/* Ce qui a déjà été fait : les documents de la chaîne générés */}
          <div style={carte}>
            <div style={titreBloc}>Déjà générés <span style={{ fontWeight: 400, letterSpacing: 0, textTransform: 'none' }}>{generes === null ? '…' : historique.length}</span></div>
            {generes !== null && historique.length === 0 && <div style={{ padding: 14, fontSize: 12.5, color: MUT }}>Aucun document de la chaîne généré pour l’instant.</div>}
            {historique.length > 0 && (
              <div className="crm-ml-tete" style={tete}>
                <span style={{ flex: '1 1 auto' }}>Candidat</span><span style={{ width: 92, flex: '0 0 auto' }}>Document</span>
                <span style={{ width: 150, flex: '0 0 auto' }}>Étape</span><span style={{ width: 76, flex: '0 0 auto' }}>Statut</span>
                <span style={{ width: 76, flex: '0 0 auto' }}>Le</span><span style={{ width: 120, flex: '0 0 auto' }}>Par</span>
              </div>
            )}
            {(tout ? historique : historique.slice(0, 30)).map((d) => {
              const st = STATUTS[d.status] ?? { l: d.status, c: SEC }
              const t = templates.find((x) => x.id === d.templateId)
              return (
                <div key={d.id} className="crm-ml-ligne" style={ligne}>
                  <span style={{ flex: '1 1 auto', minWidth: 0 }}>
                    {d.prospect ? <button type="button" onClick={() => onOuvrir(d.prospect ?? '')} style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, fontWeight: 600, fontSize: 12.5, cursor: 'pointer', fontFamily: 'inherit', textAlign: 'left' }} title="Ouvrir sa fiche">{d.prospect}</button> : <span style={{ color: MUT }}>—</span>}
                  </span>
                  {badge(nomCourt(t?.code ?? '', t), t?.code === 'dip' ? '#F2F2F7' : '#F6E8EA', t?.code === 'dip' ? '#1D1D1F' : ACCENT, 92, t?.name)}
                  <span className="crm-ml-c" style={{ width: 150, flex: '0 0 auto', fontSize: 11.5, color: SEC, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{d.stageLabel || '—'}</span>
                  <span className="crm-ml-c" style={{ width: 76, flex: '0 0 auto', fontSize: 11.5, fontWeight: 600, color: st.c }}>{st.l}</span>
                  <span className="crm-ml-c" style={{ width: 76, flex: '0 0 auto', fontSize: 11.5 }}>{court(d.createdAt)}</span>
                  <span className="crm-ml-c" style={{ width: 120, flex: '0 0 auto', fontSize: 11.5, color: MUT, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{d.createdBy || ''}</span>
                </div>
              )
            })}
            {!tout && historique.length > 30 && <div style={{ padding: '8px 14px', borderTop: `1px solid ${LIGNE}` }}><button type="button" style={bouton} onClick={() => setTout(true)}>Afficher les {historique.length}</button></div>}
          </div>
        </>
        : <Donnees chaine={chaine} templates={templates} variables={variables} reseau={reseau} cand={cand} vals={valsDossier} vise={vise} setVise={setVise} />}

      {apercu && <Apercu modele={apercu} variables={varsApercu} reseau={reseau} layout={layout} onClose={() => setApercu(null)} onImprimer={(lg) => printAsPdf(nomModele(apercu, lg), applyLayout(layout, rendreModele(apercu, varsApercu, reseau, false, lg), lg))} />}
      {annexeVars && <VariablesAnnexe code={annexeVars} onClose={() => setAnnexeVars(null)} onSaved={() => { void lireDocTermes().then(setTermes) }} />}
    </div>
  )
}

const Interrupteur = ({ oui }: { oui: boolean }) => (
  <span aria-hidden="true" style={{ width: 46, height: 27, flex: '0 0 auto', borderRadius: 14, background: oui ? VERT : '#E5E5EA', position: 'relative', transition: 'background .15s' }}>
    <span style={{ position: 'absolute', top: 3, left: oui ? 22 : 3, width: 21, height: 21, borderRadius: '50%', background: '#fff', boxShadow: '0 1px 2px rgba(0,0,0,.2)', transition: 'left .15s' }} />
  </span>
)

/** « ＋ Ajouter un modèle à la chaîne » : un modèle actif, principal (pas une annexe — sauf le contrat), pas encore dans la chaîne. */
function AjouterMaillon({ templates, chaine, onAjouter }: { templates: DocTemplate[]; chaine: Maillon[]; onAjouter: (code: string) => void }) {
  const dans = new Set(chaine.map((m) => m.code))
  const libres = templates.filter((t) => t.active !== false && (t.code ?? '') !== '' && !dans.has(t.code ?? '') && (!t.annexeDe || t.code === 'dip-annexe-7'))
    .sort((a, b) => a.name.localeCompare(b.name, 'fr'))
  if (!libres.length) return null
  return (
    <select value="" onChange={(e) => { if (e.target.value) onAjouter(e.target.value) }} aria-label="Ajouter un modèle à la chaîne"
      style={{ ...choix, width: 'auto', maxWidth: 340 }} title="Un modèle de Paramètres → Documents qui a un code">
      <option value="">＋ Ajouter un modèle à la chaîne…</option>
      {libres.map((t) => <option key={t.id} value={t.code}>{t.name}</option>)}
    </select>
  )
}

/* ================= la chaîne : liste ordonnée, glissée-déposée ================= */
function Chaine({ chaine, templates, stages, simu, docsDossier, nVars, nCommunes, changer, historique, onApercu, onImprimer, onReglages, onConditions, onDonnees }: {
  chaine: Maillon[]; templates: DocTemplate[]; stages: Stage[]; simu: DossierChaine
  /** Les documents du candidat choisi (null = dossier simulé). */
  docsDossier: DocItem[] | null
  nVars: (code: string) => number; nCommunes: (code: string) => number
  changer: (fn: (l: Maillon[]) => Maillon[]) => void
  historique: DocItem[]
  onApercu: (t: DocTemplate) => void; onImprimer: (t: DocTemplate, lang?: LangDoc) => void
  onReglages: () => void; onConditions: () => void; onDonnees: (code: string) => void
}) {
  const parCode = (code: string) => templates.find((t) => t.code === code)
  const [ouverts, setOuverts] = useState<Set<string>>(new Set())
  const basculer = (code: string) => setOuverts((s) => { const n = new Set(s); if (n.has(code)) n.delete(code); else n.add(code); return n })
  const idxEtape = (nom?: string) => (nom ? stages.findIndex((s) => s.name === nom) : -1)
  // l'étape où se génère un maillon (la sienne, ou celle de sa racine) ; « à la demande » = après tout
  const rangEtape = (m: Maillon) => { const r = racine(chaine, m.code); return !r ? -1 : r.dec === 'demande' ? 1e9 : idxEtape(r.etape) }

  /* --- glisser-déposer par la poignée (souris et doigt) ; flèches ↑ ↓ au clavier --- */
  const listeRef = useRef<HTMLDivElement>(null)
  const [glisse, setGlisse] = useState<{ code: string; ordre: string[]; y0: number; dy: number; top: number; left: number; width: number; h: number } | null>(null)
  const commencer = (e: React.PointerEvent, code: string) => {
    if (e.button !== 0) return
    e.preventDefault()
    const el = (e.currentTarget as HTMLElement).closest('[data-maillon]') as HTMLElement
    const r = el.getBoundingClientRect()
    setGlisse({ code, ordre: chaine.map((m) => m.code), y0: e.clientY, dy: 0, top: r.top, left: r.left, width: r.width, h: r.height })
  }
  useEffect(() => {
    if (!glisse) return
    const bouge = (ev: PointerEvent) => {
      const autres = [...(listeRef.current?.querySelectorAll<HTMLElement>('[data-maillon]') ?? [])].filter((x) => x.dataset.maillon !== glisse.code)
      const avant = autres.find((x) => { const b = x.getBoundingClientRect(); return ev.clientY < b.top + b.height / 2 })
      const sans = glisse.ordre.filter((c) => c !== glisse.code)
      const pos = avant ? sans.indexOf(avant.dataset.maillon ?? '') : sans.length
      const ordre = [...sans.slice(0, pos), glisse.code, ...sans.slice(pos)]
      setGlisse((g) => g && { ...g, dy: ev.clientY - g.y0, ordre: ordre.join() === g.ordre.join() ? g.ordre : ordre })
    }
    const lache = () => {
      const ordre = glisse.ordre
      setGlisse(null)
      if (ordre.join() !== chaine.map((m) => m.code).join()) changer((l) => ordre.map((c) => l.find((m) => m.code === c)!).filter(Boolean))
    }
    window.addEventListener('pointermove', bouge); window.addEventListener('pointerup', lache); window.addEventListener('pointercancel', lache)
    return () => { window.removeEventListener('pointermove', bouge); window.removeEventListener('pointerup', lache); window.removeEventListener('pointercancel', lache) }
  }, [glisse?.code, glisse?.ordre.join()])   // eslint-disable-line react-hooks/exhaustive-deps
  const deplacer = (code: string, d: -1 | 1) => changer((l) => {
    const i = l.findIndex((m) => m.code === code), j = i + d
    if (i < 0 || j < 0 || j >= l.length) return l
    const n = l.slice(); [n[i], n[j]] = [n[j], n[i]]; return n
  })
  const ordre = glisse ? glisse.ordre.map((c) => chaine.find((m) => m.code === c)!).filter(Boolean) : chaine
  let flottante: React.ReactNode = null

  /** Ce qui relie un maillon au précédent : son étape (et le délai qu'elle impose), « avec », « à la demande ». */
  const lien = (m: Maillon) => {
    if (m.dec === 'avec') return { t: `Dans le même geste que « ${nomMaillon(m.avec ?? '', parCode(m.avec ?? ''))} »`, delai: false }
    if (m.dec === 'demande') return { t: 'À la demande, après la signature', delai: false }
    const i = idxEtape(m.etape), st = stages[i]
    if (i < 0 || !st) return { t: 'Étape à choisir', delai: false }
    if (st.delaiMin && st.delaiMin > 0) {
      const ref = st.delaiDepuis != null && st.delaiDepuis >= 0 && st.delaiDepuis < i ? st.delaiDepuis : i - 1
      return { t: `${st.delaiMin} ${st.delaiUnite === 'mois' ? 'mois' : 'jours'} de blocage depuis « ${stages[ref]?.name ?? ''} » · étape ${i + 1} · ${st.name}`, delai: true }
    }
    return { t: `À l’étape ${i + 1} · ${st.name}`, delai: false }
  }
  const valeurDec = (m: Maillon) => (m.dec === 'etape' ? `etape:${m.etape ?? ''}` : m.dec === 'avec' ? `avec:${m.avec ?? ''}` : 'demande')
  const poserDec = (code: string, v: string) => changer((l) => l.map((m) => {
    if (m.code !== code) return m
    if (v.startsWith('etape:')) return { code: m.code, cond: m.cond, oblig: m.oblig, dec: 'etape', etape: v.slice(6) }
    if (v.startsWith('avec:')) return { code: m.code, cond: m.cond, oblig: m.oblig, dec: 'avec', avec: v.slice(5) }
    return { code: m.code, cond: m.cond, oblig: m.oblig, dec: 'demande' }
  }))

  return (
    <div>
      <div className="crm-ch-tete" style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '0 14px 6px', fontSize: 10.5, fontWeight: 600, letterSpacing: '.08em', textTransform: 'uppercase', color: MUT }}>
        <span style={{ width: 22, flex: '0 0 auto' }} /><span style={{ width: 24, flex: '0 0 auto' }} />
        <span style={{ flex: '1 1 auto', minWidth: 0 }}>Contrat</span>
        <span style={{ width: 250, flex: '0 0 auto' }}>Déclencheur</span><span style={{ width: 200, flex: '0 0 auto' }}>Condition</span>
        <span style={{ width: 96, flex: '0 0 auto' }} title="Le dossier n’est pas complet sans lui (quand sa condition est remplie)">Obligatoire</span>
        <span style={{ width: 118, flex: '0 0 auto' }}>Pour ce dossier</span><span style={{ width: 28, flex: '0 0 auto' }} />
      </div>
      <div ref={listeRef} style={{ display: 'flex', flexDirection: 'column' }}>
        {ordre.map((m, i) => {
          const t = parCode(m.code)
          const glisseIci = glisse?.code === m.code
          const ok = condRemplie(m.cond, simu)
          const avecApres = m.dec === 'avec' && ordre.findIndex((x) => x.code === m.avec) > i
          const rang = rangEtape(m)
          const plusTot = ordre.slice(0, i).find((x) => rangEtape(x) > rang && rang >= 0)
          const alerte = avecApres ? `Placé avant « ${nomMaillon(m.avec ?? '', parCode(m.avec ?? ''))} », avec lequel il se génère`
            : plusTot ? `Son étape vient avant celle de « ${nomMaillon(plusTot.code, parCode(plusTot.code))} »`
            : m.dec === 'etape' && idxEtape(m.etape) < 0 ? 'Étape à choisir' : ''
          const gen = docsDossier && t ? docsDossier.filter((d) => d.templateId === t.id).sort((a, b) => b.createdAt.localeCompare(a.createdAt))[0] : undefined
          const etat = !ok ? badge('Pas pour ce dossier', '#F2F2F7', MUT, 118, 'Sa condition n’est pas remplie pour ce dossier')
            : alerte ? badge('⚠ ordre', '#FBEBD9', AMBRE, 118, alerte)
            : gen ? badge(`✓ ${court(gen.createdAt)}`, '#E3F1E6', VERT, 118, `Généré le ${court(gen.createdAt)}${gen.createdBy ? ' par ' + gen.createdBy : ''}`)
            : m.dec === 'demande' && !m.oblig ? badge('À la demande', '#F2F2F7', SEC, 118)
            : m.oblig ? badge('À générer', '#F6E8EA', ACCENT, 118) : badge('Si besoin', '#E3F1E6', VERT, 118)
          const l = lien(m)
          const ouvert = ouverts.has(m.code)
          const membres = geste(chaine, m.code).filter((x) => x.code !== m.code)
          const nbAnnexes = t ? templates.filter((x) => x.annexeDe === t.id).length : 0
          const generesIci = t ? historique.filter((d) => d.templateId === t.id).length : 0
          return (
            <div key={m.code}>
              {i > 0 && (
                <div aria-hidden="true" style={{ display: 'flex', alignItems: 'stretch', gap: 10, padding: '0 0 0 46px', minHeight: 24, fontSize: 12, color: l.delai ? ACCENT : MUT, fontWeight: l.delai ? 500 : 400, opacity: glisseIci ? 0 : 1 }}>
                  <span style={{ width: 2, borderRadius: 1, background: l.delai ? ACCENT : '#E5E5EA', marginLeft: 11 }} />
                  <span style={{ alignSelf: 'center' }}>{l.t}</span>
                </div>
              )}
              {(() => {
                const corps = (<>
                <div className="crm-ch-ligne" style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
                  <button type="button" onPointerDown={(e) => commencer(e, m.code)} aria-label={`Déplacer « ${nomMaillon(m.code, t)} » (glisser, ou flèches haut et bas)`} title="Glisser pour changer l’ordre"
                    onKeyDown={(e) => { if (e.key === 'ArrowUp' || e.key === 'ArrowDown') { e.preventDefault(); deplacer(m.code, e.key === 'ArrowUp' ? -1 : 1) } }}
                    style={{ width: 22, height: 30, flex: '0 0 auto', border: 'none', background: 'none', color: MUT, borderRadius: 5, cursor: glisseIci ? 'grabbing' : 'grab', fontSize: 15, letterSpacing: -2, touchAction: 'none', padding: 0 }}>⋮⋮</button>
                  <span style={{ width: 24, height: 24, flex: '0 0 auto', borderRadius: '50%', background: ok ? ACCENT : '#C7C7CC', color: '#fff', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 12, fontWeight: 600 }}>{i + 1}</span>
                  <span className="crm-ch-nom" style={{ flex: '1 1 auto', minWidth: 0, opacity: ok ? 1 : 0.45 }}>
                    <span style={{ fontSize: 14, fontWeight: 600 }}>{nomMaillon(m.code, t)}</span>
                    {!t && <span style={{ fontSize: 11.5, color: '#9B2C2C', marginLeft: 6 }}>⚠ modèle introuvable</span>}
                    {t && t.active === false && <span style={{ fontSize: 11.5, color: AMBRE, marginLeft: 6 }}>désactivé</span>}
                    <span style={{ display: 'block', fontSize: 12, color: MUT }}>{[nbAnnexes ? `${nbAnnexes} annexes` : '', `${nVars(m.code)} données dont ${nCommunes(m.code)} communes`].filter(Boolean).join(' · ')}</span>
                    {alerte && ok && <span style={{ display: 'block', fontSize: 12, color: AMBRE, fontWeight: 500 }}>⚠ {alerte}</span>}
                  </span>
                  <span className="crm-ch-dec" style={{ width: 250, flex: '0 0 auto', opacity: ok ? 1 : 0.45 }}>
                    <select value={valeurDec(m)} onChange={(e) => poserDec(m.code, e.target.value)} aria-label="Déclencheur" style={choix}>
                      {m.dec === 'etape' && idxEtape(m.etape) < 0 && <option value={valeurDec(m)}>Étape à choisir</option>}
                      <optgroup label="À l’étape">
                        {stages.map((s, k) => <option key={s.name} value={`etape:${s.name}`}>Étape {k + 1} · {s.name}</option>)}
                      </optgroup>
                      {chaine.some((x) => x.code !== m.code) && (
                        <optgroup label="Dans le même geste que">
                          {chaine.filter((x) => x.code !== m.code).map((x) => <option key={x.code} value={`avec:${x.code}`}>Avec « {nomMaillon(x.code, parCode(x.code))} »</option>)}
                        </optgroup>
                      )}
                      <option value="demande">À la demande, après la signature</option>
                    </select>
                  </span>
                  <span className="crm-ch-cond" style={{ width: 200, flex: '0 0 auto', opacity: ok ? 1 : 0.45 }}>
                    <select value={m.cond} onChange={(e) => { const v = e.target.value as Maillon['cond']; changer((l) => l.map((x) => (x.code === m.code ? { ...x, cond: v } : x))) }}
                      aria-label="Condition" title={CONDS_CHAINE.find((x) => x.v === m.cond)?.titre} style={choix}>
                      {CONDS_CHAINE.map((c) => <option key={c.v} value={c.v}>{c.l}</option>)}
                    </select>
                  </span>
                  <span className="crm-ch-oblig" style={{ width: 96, flex: '0 0 auto' }}>
                    <button type="button" role="switch" aria-checked={m.oblig} aria-label="Obligatoire" onClick={() => changer((l) => l.map((x) => (x.code === m.code ? { ...x, oblig: !x.oblig } : x)))}
                      style={{ display: 'inline-flex', alignItems: 'center', gap: 8, border: 'none', background: 'none', padding: 0, fontSize: 12.5, fontWeight: 500, color: SEC, cursor: 'pointer', fontFamily: 'inherit' }}>
                      <Interrupteur oui={m.oblig} />{m.oblig ? 'Oui' : 'Non'}
                    </button>
                  </span>
                  {etat}
                  <button type="button" onClick={() => basculer(m.code)} aria-expanded={ouvert} aria-label="Détail"
                    style={{ width: 28, height: 28, flex: '0 0 auto', border: 'none', background: '#F2F2F7', borderRadius: 6, color: SEC, cursor: 'pointer', transform: ouvert ? 'rotate(90deg)' : 'none', transition: 'transform .15s' }}>›</button>
                </div>
                {ouvert && (
                  <div className="crm-ch-detail" style={{ display: 'grid', gridTemplateColumns: 'repeat(3, minmax(0, 1fr))', gap: 16, marginTop: 12, paddingTop: 12, borderTop: `1px solid ${LIGNE}`, fontSize: 12.5 }}>
                    <div>
                      <div style={surtitre}>Déclencheur</div>
                      <div>{l.t}</div>
                      {m.dec === 'etape' && t && (() => {
                        const lk = (t.stages ?? []).find((x) => x.stageLabel === m.etape)
                        return lk ? <div style={{ color: MUT, marginTop: 4 }}>{lk.trigger === 'entree_etape' ? 'Généré tout seul à l’entrée de l’étape' : 'Généré à la main (fiche, assistant)'}</div> : <div style={{ color: AMBRE, marginTop: 4 }}>Relié à cette étape à l’enregistrement</div>
                      })()}
                      <div style={{ ...surtitre, marginTop: 12 }}>Condition</div>
                      <div>{CONDS_CHAINE.find((x) => x.v === m.cond)?.titre}</div>
                    </div>
                    <div>
                      <div style={surtitre}>Généré avec</div>
                      <div style={{ display: 'flex', flexWrap: 'wrap', gap: 4 }}>
                        {nbAnnexes > 0 && <span style={etiq}>{nbAnnexes} annexes</span>}
                        {membres.map((x) => <span key={x.code} style={{ ...etiq, opacity: condRemplie(x.cond, simu) ? 1 : 0.5 }} title={CONDS_CHAINE.find((c) => c.v === x.cond)?.l}>{nomMaillon(x.code, parCode(x.code))}</span>)}
                        {!nbAnnexes && !membres.length && <span style={{ color: MUT }}>—</span>}
                      </div>
                      <div style={{ ...surtitre, marginTop: 12 }}>Déjà générés</div>
                      <div>{generesIci ? `${generesIci} document${generesIci > 1 ? 's' : ''}` : 'Aucun'}</div>
                    </div>
                    <div style={{ display: 'flex', flexDirection: 'column', gap: 6, alignItems: 'flex-start' }}>
                      <div style={surtitre}>Le modèle</div>
                      {t && <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                        <button type="button" style={bouton} onClick={() => onApercu(t)} title="Le texte avec les valeurs du réseau ; les données du candidat restent surlignées">👁 Aperçu</button>
                        <button type="button" style={bouton} onClick={() => onImprimer(t)} title="Tel qu’il s’imprime : sauts de page, n° de page, paraphe">🖨 {m.code === 'dip' ? `PDF + ${nbAnnexes} annexes` : 'PDF'}</button>
                        {(t.bodyNl ?? '').trim()
                          ? <button type="button" style={bouton} onClick={() => onImprimer(t, 'nl')} title="La version néerlandaise, telle qu’elle s’imprime">🖨 NL</button>
                          : <span style={{ ...bouton, cursor: 'default', color: AMBRE, background: '#FBF3E6' }} title="Pas de version néerlandaise : un candidat néerlandophone recevrait le français (Paramètres → Documents → le modèle → NL)">⚠ pas de NL</span>}
                        <button type="button" style={bouton} onClick={onReglages}>✎ Modifier le texte</button>
                      </div>}
                      <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                        <button type="button" style={bouton} onClick={() => onDonnees(m.code)}>▦ Ses {nVars(m.code)} données →</button>
                        <button type="button" style={bouton} onClick={onConditions}>Conditions du contrat →</button>
                      </div>
                      <button type="button" style={{ ...bouton, color: '#9B2C2C' }}
                        onClick={() => { if (window.confirm(`Retirer « ${nomMaillon(m.code, t)} » de la chaîne ? Le modèle reste dans Paramètres → Documents.`)) changer((ll) => ll.filter((x) => x.code !== m.code).map((x) => (x.dec === 'avec' && x.avec === m.code ? { ...x, dec: 'demande', avec: undefined } : x))) }}>
                        ✕ Retirer de la chaîne
                      </button>
                    </div>
                  </div>
                )}
                </>)
                if (glisseIci) {
                  flottante = <div style={{ ...carteMaillon, position: 'fixed', top: glisse!.top + glisse!.dy, left: glisse!.left, width: glisse!.width, zIndex: 60, pointerEvents: 'none', borderColor: ACCENT, boxShadow: '0 12px 32px rgba(0,0,0,.18)' }}>{corps}</div>
                  return <div data-maillon={m.code} style={{ height: glisse!.h, border: `2px dashed ${ACCENT}`, borderRadius: 12, background: '#FBF3F4', opacity: 0.6, boxSizing: 'border-box' }} />
                }
                return <div data-maillon={m.code} style={carteMaillon}>{corps}</div>
              })()}
            </div>
          )
        })}
      </div>
      {flottante}
    </div>
  )
}
const carteMaillon: React.CSSProperties = { background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 12, padding: '10px 14px' }
const surtitre: React.CSSProperties = { fontSize: 10.5, fontWeight: 600, letterSpacing: '.08em', textTransform: 'uppercase', color: MUT, marginBottom: 4 }
const etiq: React.CSSProperties = { background: '#F2F2F7', borderRadius: 5, padding: '2px 7px', fontSize: 12, fontWeight: 500 }

/* ================= les données : une ligne par variable, une colonne par maillon ================= */
function Donnees({ chaine, templates, variables, reseau, cand, vals, vise, setVise }: {
  chaine: Maillon[]; templates: DocTemplate[]
  variables: { key: string; label: string; source: string; defaut: string; dans: Set<string> }[]
  reseau: Record<string, string>
  cand?: Candidate; vals: Record<string, string>
  vise: string; setVise: (c: string) => void
}) {
  const [filtre, setFiltre] = useState<'tout' | 'commune' | 'propre'>('tout')
  const [cherche, setCherche] = useState('')
  const q = sansAccent(cherche.trim())
  const liste = variables.filter((v) => (filtre === 'tout' || (filtre === 'commune' ? v.dans.size > 1 : v.dans.size === 1))
    && (!vise || v.dans.has(vise)) && (!q || sansAccent(`${v.label} ${v.key}`).includes(q)))
  const parGroupe = new Map<string, typeof liste>()
  for (const v of liste) { const g = groupeDe(v.key); if (!parGroupe.has(g)) parGroupe.set(g, []); parGroupe.get(g)!.push(v) }
  const ordreG = [...GROUPES_DONNEES.map(([g]) => g), 'Autres']
  const duCand: Record<string, string> = cand ? { 'candidate.name': cand.name, 'candidate.email': cand.email ?? '', 'candidate.phone': cand.phone ?? '', 'candidate.zone': cand.zone ?? '' } : {}
  // La règle de Générer : la fiche d'abord pour l'état civil, l'Associé après une valeur retenue.
  const deLaFiche = (k: string): string => !cand ? ''
    : k === 'civilite' ? civiliteDe(cand.gender) : k === 'naissance' ? naissanceDe(cand, 'fr')
      : k === 'adresse_domicile' ? (cand.adresse ?? '').trim() : k === 'nationalite' ? nationaliteDe(cand, 'fr')
        : k === 'situation_matrimoniale' ? situationDe(cand, 'fr')
          : k === 'deuxieme_personne' || /_2$/.test(k) ? personne2De(cand, k, 'fr') : ''
  const valeur = (v: typeof variables[number]): { t: string; o: string; c: string } => {
    if (deLaFiche(v.key)) return { t: deLaFiche(v.key), o: 'fiche', c: '#1D1D1F' }
    if (cand && (vals[v.key] ?? '').trim()) return { t: vals[v.key], o: 'ce candidat', c: '#1D1D1F' }
    if (cand && v.key === 'associe' && associeDe(cand, 'fr')) return { t: associeDe(cand, 'fr'), o: 'fiche', c: '#1D1D1F' }
    if (cand && duCand[v.source]) return { t: duCand[v.source], o: 'fiche', c: '#1D1D1F' }
    if (CONDITIONS.has(v.key)) {
      if ((reseau[v.key] ?? '').trim()) return { t: reseau[v.key], o: 'réseau', c: '#1D1D1F' }
      if (v.defaut) return { t: v.defaut, o: 'défaut', c: '#1D1D1F' }
      return { t: 'non fixée', o: '', c: AMBRE }
    }
    if (v.source !== 'manual') return { t: LIB_SOURCE.get(v.source) ?? v.source, o: '', c: SEC }
    if (v.defaut && !/^\[|^_+$|^…+$/.test(v.defaut)) return { t: v.defaut, o: 'défaut', c: '#1D1D1F' }
    return { t: 'à saisir', o: '', c: MUT }
  }
  const n = { tout: variables.length, commune: variables.filter((v) => v.dans.size > 1).length, propre: variables.filter((v) => v.dans.size === 1).length }
  const COL = 74
  return (
    <div style={{ display: 'grid', gap: 10 }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
        {([['tout', 'Toutes'], ['commune', 'Communes'], ['propre', 'Propres à un contrat']] as const).map(([k, l]) => (
          <button key={k} type="button" onClick={() => setFiltre(k)}
            title={k === 'commune' ? 'Citées par au moins deux contrats : une seule valeur pour tous' : k === 'propre' ? 'Citées par un seul contrat' : undefined}
            style={{ display: 'inline-flex', alignItems: 'center', gap: 6, border: 'none', borderRadius: 6, padding: '6px 10px', fontSize: 12.5, fontWeight: 500, fontFamily: 'inherit', cursor: 'pointer', background: filtre === k ? ACCENT : '#F2F2F7', color: filtre === k ? '#fff' : '#1D1D1F' }}>
            {l}<span style={{ fontSize: 11, borderRadius: 5, padding: '0 6px', minWidth: 22, textAlign: 'center', background: filtre === k ? 'rgba(255,255,255,.22)' : '#fff', color: filtre === k ? '#fff' : SEC }}>{n[k]}</span>
          </button>
        ))}
        {vise && <button type="button" onClick={() => setVise('')} style={{ ...bouton, background: '#F6E8EA', color: ACCENT }}>Seulement « {nomMaillon(vise, templates.find((t) => t.code === vise))} » ✕</button>}
        <span style={{ flex: 1 }} />
        <input type="search" value={cherche} onChange={(e) => setCherche(e.target.value)} placeholder="Chercher une donnée…" aria-label="Chercher une donnée"
          style={{ border: `1px solid ${LIGNE}`, borderRadius: 8, padding: '7px 10px', fontSize: 13, fontFamily: 'inherit', width: 240, maxWidth: '100%' }} />
      </div>
      <div style={{ ...carte, overflowX: 'auto' }}>
        <div style={{ minWidth: 300 + 150 + 250 + COL * chaine.length + 44 }}>
          <div style={{ ...tete, position: 'sticky', top: 0, zIndex: 1 }}>
            <span style={{ flex: '1 1 auto', minWidth: 260 }}>Donnée</span>
            <span style={{ width: 140, flex: '0 0 auto' }}>Source</span>
            <span style={{ width: 240, flex: '0 0 auto' }}>{cand ? `Valeur — ${cand.name}` : 'Valeur'}</span>
            {chaine.map((m) => (
              <button key={m.code} type="button" onClick={() => setVise(vise === m.code ? '' : m.code)} title={`${nomMaillon(m.code, templates.find((t) => t.code === m.code))} — un clic : seulement ses données`}
                style={{ width: COL, flex: '0 0 auto', border: 'none', borderRadius: 5, padding: '3px 0', background: vise === m.code ? '#F6E8EA' : 'transparent', color: vise === m.code ? ACCENT : MUT, fontSize: 10, fontWeight: 600, letterSpacing: '.06em', textTransform: 'uppercase', cursor: 'pointer', fontFamily: 'inherit' }}>
                {nomCourt(m.code, templates.find((t) => t.code === m.code))}
              </button>
            ))}
            <span style={{ width: 34, flex: '0 0 auto', textAlign: 'center' }} title="Nombre de contrats qui la citent">N</span>
          </div>
          {ordreG.filter((g) => parGroupe.has(g)).map((g) => (
            <div key={g}>
              <div style={{ padding: '10px 14px 4px', fontSize: 11, fontWeight: 600, letterSpacing: '.06em', textTransform: 'uppercase', color: SEC, background: '#FBFBFD', borderTop: `1px solid ${LIGNE}` }}>{g} · {parGroupe.get(g)!.length}</div>
              {parGroupe.get(g)!.map((v) => {
                const src = sourceDe(v.key, v.source)
                const val = valeur(v)
                return (
                  <div key={v.key} style={{ ...ligne, boxShadow: v.dans.size > 1 ? `inset 3px 0 0 ${ACCENT}` : 'none' }}>
                    <span style={{ flex: '1 1 auto', minWidth: 260 }}>
                      <span style={{ display: 'block' }}>{v.label}</span>
                      <code style={{ fontSize: 11, color: MUT }}>{`{{ ${v.key} }}`}</code>
                    </span>
                    {badge(src.l, src.bg, src.fg, 140, src.titre)}
                    <span style={{ width: 240, flex: '0 0 auto', fontSize: 11.5, color: val.c, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }} title={val.t}>
                      {val.t}{val.o ? <span style={{ color: MUT }}> · {val.o}</span> : null}
                    </span>
                    {chaine.map((m) => (
                      <span key={m.code} style={{ width: COL, flex: '0 0 auto', textAlign: 'center', alignSelf: 'stretch', display: 'flex', alignItems: 'center', justifyContent: 'center', background: vise === m.code ? '#FBF3F4' : undefined }}>
                        {v.dans.has(m.code) ? <span title={nomMaillon(m.code, templates.find((t) => t.code === m.code))} style={{ width: 8, height: 8, borderRadius: '50%', background: ACCENT }} /> : null}
                      </span>
                    ))}
                    <span style={{ width: 34, flex: '0 0 auto', textAlign: 'center', fontVariantNumeric: 'tabular-nums' }}>{v.dans.size}</span>
                  </div>
                )
              })}
            </div>
          ))}
          {!liste.length && <div style={{ padding: 16, fontSize: 12.5, color: MUT }}>Aucune donnée.</div>}
        </div>
      </div>
    </div>
  )
}


/** Le texte d'un modèle : valeurs du réseau et défauts posés, paragraphes conditionnels
 *  appliqués, données du candidat surlignées. `dansDossier` : imprimé avec le DIP (le
 *  contrat s'ouvre alors sur « ANNEXE 7 : PROJET DE CONTRAT ») ; seul, le contrat est
 *  celui de l'étape Signature (« CONTRAT DE FRANCHISE »). */
function rendreModele(modele: DocTemplate, variables: { key: string; defaut: string; defautNl?: string }[], reseau: Record<string, string>, dansDossier: boolean, lang: LangDoc = 'fr'): string {
  const { body, lang: lg } = corpsModele(modele, lang)
  const vals: Record<string, string> = {}
  for (const v of variables) {
    // en NL : la condition NL du réseau (« <clé>.nl »), puis le défaut NL, sinon le français
    const r = ((lg === 'nl' ? reseau[v.key + '.nl'] || reseau[v.key] : reseau[v.key]) ?? '').trim()
    const d = lg === 'nl' ? v.defautNl || v.defaut : v.defaut
    if (r) vals[v.key] = r; else if (d) vals[v.key] = d
  }
  vals.dans_dossier = dansDossier ? 'oui' : ''
  const corps = mergeDoc(appliquerSi(expandDocCharts(body, vals, lg), vals), valeursAffichees(vals, lg))
    .replace(/\{\{\s*([\w.-]+)\s*\}\}/g, '<mark style="background:#FDF0C8;padding:0 2px;border-radius:3px">{{ $1 }}</mark>')
  // la page « Présentation du point de vente » du DIP : des cadres à la place des photos de l'emplacement
  return sanitizeDocHtml(corps).replace(MARQUE_PRESENTATION, (m) => presentationHtml(m, 'apercu', [], lg)).replace(MARQUE_COUV, (_m, c: string) => couvertureHtml(c, 'apercu'))
    .replace(MARQUE_RESEAU_DIP, (m) => appliquerReseauDip(m, lireReseauDip(reseau[RESEAU_DIP_CLE]), lg))
}

/** L'aperçu d'un modèle : valeurs du réseau et défauts posés, données du candidat surlignées. */
function Apercu({ modele, variables, reseau, layout, onClose, onImprimer }: {
  modele: DocTemplate
  variables: { key: string; defaut: string; defautNl?: string }[]
  reseau: Record<string, string>
  layout?: string
  onClose: () => void
  onImprimer: (lang: LangDoc) => void
}) {
  const [lang, setLang] = useState<LangDoc>('fr')
  const aNl = !!(modele.bodyNl ?? '').trim()
  useEffect(() => {
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); onClose() } }
    window.addEventListener('keydown', k, true)
    return () => window.removeEventListener('keydown', k, true)
  }, [onClose])
  // le contrat seul (étape Signature) ; le DIP tel qu'il part
  const html = useMemo(() => applyLayout(layout, rendreModele(modele, variables, reseau, false, lang), aNl ? lang : 'fr'), [modele, variables, reseau, layout, lang, aNl])
  return (
    <div className="crm-plein-fond" onClick={onClose} style={{ position: 'fixed', inset: 0, zIndex: 250, background: 'rgba(0,0,0,.35)', display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16 }}>
      <div onClick={(e) => e.stopPropagation()} style={{ background: '#fff', borderRadius: 14, width: 'min(920px, 100%)', height: 'min(92vh, 1100px)', display: 'flex', flexDirection: 'column', overflow: 'hidden', boxShadow: '0 20px 60px rgba(0,0,0,.25)' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '10px 14px', borderBottom: `1px solid ${LIGNE}` }}>
          <span style={{ fontSize: 14, fontWeight: 600, flex: 1, minWidth: 0 }} title="Valeurs du réseau et défauts posés ; les données du candidat restent surlignées">Aperçu — {modele.name}</span>
          <div role="group" aria-label="Langue" title={aNl ? 'Version française ou néerlandaise' : 'Pas de version néerlandaise'} style={{ display: 'inline-flex', background: '#F2F2F7', borderRadius: 7, padding: 3, gap: 2 }}>
            {(['fr', 'nl'] as const).map((l) => (
              <button key={l} type="button" aria-pressed={lang === l} disabled={l === 'nl' && !aNl} onClick={() => setLang(l)}
                style={{ border: 'none', borderRadius: 5, padding: '4px 10px', fontSize: 12, fontWeight: 600, cursor: l === 'nl' && !aNl ? 'default' : 'pointer', fontFamily: 'inherit', background: lang === l ? '#fff' : 'transparent', color: lang === l ? '#1D1D1F' : '#86868B', opacity: l === 'nl' && !aNl ? 0.45 : 1 }}>{l.toUpperCase()}</button>
            ))}
          </div>
          <button type="button" onClick={() => onImprimer(lang)} style={bouton} title="Tel qu’il s’imprime : sauts de page, n° de page, paraphe">🖨 Imprimer en PDF</button>
          <button type="button" onClick={onClose} aria-label="Fermer" style={{ ...bouton, width: 28, height: 28, padding: 0 }}>✕</button>
        </div>
        <iframe title={`Aperçu — ${modele.name}`} srcDoc={html} sandbox="" style={{ flex: 1, border: 'none', width: '100%' }} />
      </div>
    </div>
  )
}
