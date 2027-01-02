/**
 * Assistant franchisé (client, oct. 2026 : « un assistant par franchisé : DIP → contrat
 * (+ associé, prêt, pacte) → countdown et PIN » ; maquette validée, « construis la vue
 * Franchisés et l'assistant »). Il a commencé comme l'assistant DIP → contrat (« créer un
 * DIP avec les variables générales, une fois le DIP signé le contrat et ses variables ;
 * la période de 31 jours de blocage »).
 *
 * Six étapes pour UN candidat, au rail vertical (titre + où il en est) :
 *  1. le DIP — les conditions du réseau / de son lieu qui s'appliqueront, puis Générer ;
 *  2. remise et DocuSign — n° du DIP, date de remise (retenue pour le candidat : le contrat
 *     la cite, art. 28 ; les 31 jours en partent), envoi pour signature sous trois jours ;
 *  3. les 31 jours de blocage (art. X.27) ;
 *  4. le contrat — la société du franchisé (en formation / constituée) et ses données,
 *     « Contrat d'associé » (interrupteur, `associe_contrat`) et « Prêt de la marque »
 *     (`pacte_pret` : la convention de prêt et le pacte d'actionnaires suivent le contrat ;
 *     client : « le prêt est après les jours ») ; chaque champ est RETENU pour le candidat
 *     (crm_doc_valeurs) dès qu'on le quitte : la fenêtre Générer le reprend ;
 *  5. la signature — envoi DocuSign du contrat, signé (étape « Signature » validée sur la
 *     fiche), puis les avenants ;
 *  6. countdown et PIN — date d'ouverture, création depuis le modèle, code PIN de l'app,
 *     envoi de l'accès (e-mail et SMS, textes fixes dans sa langue), premiers points.
 * Rien ne se génère ici : chaque document passe par LA fenêtre Générer (GenererDossier,
 * par App) ; la validation d'une étape du parcours reste sur la fiche.
 */
import { useEffect, useMemo, useRef, useState } from 'react'
import {
  creerCountdown, deposerPieceLegale, envoyerAccesApp, lireBoutiquesReseau, lireChaine, type MaillonChaine, lireCountdown, lireCountdowns, lireDocTermes, lireDocValeurs, listDocuments, majCountdown, nouveauPinApp, retenirDocValeurs, telechargerPdf,
  type BoutiquesReseau, type CdnProjet, type CdnProjetLigne, type CdnResp, type DocItem, type DocTemplate, type DocTermes, type LegalSuivi, type PieceLegaleCle,
} from './api'
import { CHAINE_DEFAUT, condRemplie, dossierDe, etapeDuModele, geste, nomCourt, nomMaillon, racine, siCond } from './chaine'
import { aSigne, clamp, dateEtape, estFerme, formuleDe, lieuDuNomDoc, phaseDe, type Candidate, type Phase, type Stage } from './data'
import type { FicheProps } from './FicheCandidat'
import { PanneauEtape, useEchapAssistant } from './PanneauEtape'
import { PanneauBail, PanneauExamen, PanneauFormation } from './PanneauxFranchise'
import { defsConditions, GROUPES } from './ConditionsContrat'
import { ChampEtatCivil, lireNationalite, lireSituation } from './etatCivil'
import { annexesDe, associeDe, CLES_COCKPIT, dateFr, DELAI_DIP_JOURS, effetDuDip, finDelaiDip, texteVerrouDip, verrouDip } from './GenererDossier'
import { smsMobile } from './PremierMailGroupe'
import { DocumentsGeneres, dossiersDe, piecesDossier } from './DocumentsGeneres'
import { dipOfficiel } from './dipTraduction'

/** Une génération demandée à App : le modèle (par son code), le candidat, l'étape. */
export type DemandeGeneration = { code: string; cand: string; etape: string; avec?: string[]; initiales?: Record<string, string>; sansDeja?: boolean; /** « ↻ Mettre à jour » : générer seul si rien ne manque, puis le PDF. */ express?: boolean
  /** Période 3 : la version adaptée du DIP remis (le verrou ne joue pas). */ revision?: boolean
  /** « Ajouter la traduction NL » : seule la passe NL du DIP (le FR est déjà classé). */ traductionSeule?: boolean }

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const AMBRE = '#A4520F'
const MUT = '#7A736A'
const SEC = '#5C5852'
const LIGNE = 'rgba(34,34,34,.1)'
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"
const btn = (plein: boolean, actif = true): React.CSSProperties => ({ border: '0.5px solid transparent', borderRadius: 8, padding: '9px 15px', fontSize: 13, fontWeight: 400, fontFamily: FONT, cursor: actif ? 'pointer' : 'default', opacity: actif ? 1 : .55, background: plein ? ACCENT : '#EDE7DE', color: plein ? '#fff' : '#1C1A17' })
const input: React.CSSProperties = { boxSizing: 'border-box', fontFamily: FONT, fontSize: 13, color: '#1C1A17', background: '#fff', border: '1px solid rgba(34,34,34,.14)', borderRadius: 8, padding: '7px 10px' }
const surtitre: React.CSSProperties = { fontSize: 11, letterSpacing: '.08em', textTransform: 'uppercase', color: MUT, fontWeight: 400 }
const carte: React.CSSProperties = { border: `1px solid ${LIGNE}`, borderRadius: 12, padding: '14px 16px' }

const jourLong = (d: Date) => d.toLocaleDateString('fr-BE', { day: 'numeric', month: 'long', year: 'numeric' })
const court = (d: Date | null) => (d ? d.toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit', year: 'numeric' }) : '')
const jm = (d: Date | null) => (d ? d.toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit' }) : '')
const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
const deIso = (s?: string | null): Date | null => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s ?? ''); return m ? new Date(+m[1], +m[2] - 1, +m[3]) : null }
const ecart = (de: Date, a: Date) => Math.round((a.getTime() - de.getTime()) / 86400000)
const initiales = (n: string) => n.split(/\s+/).filter(Boolean).slice(0, 2).map((x) => x[0]?.toUpperCase() ?? '').join('')
const RESP: Record<CdnResp, string> = { franchise: 'Franchisé', atelier: "L'Atelier By", ensemble: 'Ensemble' }

const ETAPES = ['DIP et annexes', 'Remise et DocuSign', `Délai de ${DELAI_DIP_JOURS} jours`, 'Contrat', 'Signature', 'Countdown et PIN'] as const

/** Données des parties du contrat : retenues pour le candidat, reprises par Générer. */
const SOCIETE: { k: string; l: string; constituee?: boolean }[] = [
  { k: 'franchise_denomination', l: 'Dénomination' }, { k: 'franchise_forme', l: 'Forme' }, { k: 'franchise_capital', l: 'Capital' },
  { k: 'franchise_bce', l: 'N° BCE', constituee: true }, { k: 'franchise_siege', l: 'Siège social' }, { k: 'franchise_representant', l: 'Représentant et qualité' },
]
const ASSOCIE: { k: string; l: string }[] = [
  { k: 'associe', l: 'Associé' }, { k: 'nationalite', l: 'Nationalité' }, { k: 'situation_matrimoniale', l: 'Situation matrimoniale' }, { k: 'associe_parts', l: 'Parts du capital' },
]
const PRET: { k: string; l: string; long?: boolean }[] = [
  { k: 'preteur_texte', l: 'Prêteur', long: true }, { k: 'pret_montant', l: 'Montant' }, { k: 'pret_objet', l: 'Ce que le prêt finance' },
  { k: 'pret_taux', l: 'Taux annuel' }, { k: 'pret_actions_franchiseur', l: 'Actions du Franchiseur' }, { k: 'pret_actionnaires', l: 'Actionnaires garants' },
]
const vide = (v?: string) => !v || /^\[.*\]$/.test(v.trim())

/** Frise datée : f = fait, c = maintenant, a = à surveiller, s = seulement si une case est cochée, v = à venir. */
type Ton = 'f' | 'c' | 'a' | 's' | 'v'
type LigneFrise =
  | { t: 'mois'; titre: string }
  | { t: 'auj' }
  | { t: 'etape'; n: number; date: Date | null; sous: string; ton: Ton }
  | { t: 'doc'; n: number; date: Date | null; nom: string; ton: Ton; etat: string; icone: string }
  | { t: 'barre' }
  | { t: 'fin'; date: Date | null }
const TONS: Record<Ton, { point: string; pointBord: string; carte: string; bord: string; texte: string; icone: string; fond: string; etat: string }> = {
  f: { point: VERT, pointBord: VERT, carte: '#fff', bord: '#E6E0D8', texte: '#1C1A17', icone: VERT, fond: '#E7F2EA', etat: VERT },
  c: { point: ACCENT, pointBord: ACCENT, carte: '#fff', bord: 'rgba(141,29,44,.35)', texte: '#1C1A17', icone: ACCENT, fond: '#F9EEF0', etat: ACCENT },
  a: { point: AMBRE, pointBord: AMBRE, carte: '#fff', bord: 'rgba(164,82,15,.35)', texte: '#1C1A17', icone: AMBRE, fond: '#FBF1DE', etat: '#8A5A12' },
  s: { point: '#fff', pointBord: ACCENT, carte: 'transparent', bord: 'rgba(141,29,44,.5)', texte: '#1C1A17', icone: ACCENT, fond: '#F9EEF0', etat: ACCENT },
  v: { point: '#fff', pointBord: '#B8B2A8', carte: 'transparent', bord: '#E6E0D8', texte: SEC, icone: '#7A736A', fond: '#EDE7DE', etat: SEC },
}
const I_DOC = 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6'
const I_PILE = 'M8 2h10a2 2 0 0 1 2 2v12M4 6h10a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2z'
const I_PLUME = 'M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z'
const I_ENVOI = 'M22 2 11 13M22 2l-7 20-4-9-9-4z'
const I_TEL = 'M7 2h10a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zM11 18h2'

export default function AssistantContrat({ candidates, stages, templates, suivi, initial, dipIdx, sigIdx, onGenerer, onAvenant, onOuvrir, onClose, onMaj, onCountdown, onFlash, onConditions, onCandidat, onRecommencer, onEffacer, onEtatCivil, onDateDip, fiche = null, couvert = false, onFiche, phases = [], basculeSuivi: suiviSu = false }: {
  /** Suivi franchisé basculé (plan 4) : l'assistant s'arrête à la Signature — le countdown, l'application et la suite
   *  vivent au Suivi franchisé du cockpit (le passage de relais et l'ouverture passent par `fiche.suivi`). null = pas
   *  encore su (réglages en lecture) : rien n'est lu au countdown en attendant. */
  basculeSuivi?: boolean | null
  candidates: Candidate[]; stages: Stage[]; templates: DocTemplate[]; suivi: LegalSuivi | null
  /** Candidat de la ligne choisie ('' = à choisir). */
  initial: string
  dipIdx: number; sigIdx: number
  onGenerer: (d: DemandeGeneration) => void
  onAvenant: (nom: string) => void
  onOuvrir: (idx: number) => void
  onClose: () => void
  /** Le candidat affiché (l'adresse le suit). */
  onCandidat?: (nom: string) => void
  /** Un réglage retenu pour le candidat ou son countdown a changé : le suivi se relit. */
  onMaj?: () => void
  /** Ouvre l'écran Countdown sur ce projet. */
  onCountdown?: (id: number) => void
  onFlash?: (ok: boolean, m: string) => void
  /** Une condition manque ou se modifie : Légal → Contrats → Conditions du contrat. */
  onConditions?: (cle: string, portee: string) => void
  /** Zone sensible (administrateur seulement, sinon absents) : « Recommencer le parcours — tout
   *  effacer » (la fiche reste, le dossier repart à l'étape 1) et « Effacer le candidat » (RGPD).
   *  Les fenêtres sont celles de la fiche (App), au-dessus de l'assistant. */
  onRecommencer?: (nom: string) => void
  onEffacer?: (nom: string, email: string) => void
  /** Nationalité et situation matrimoniale : elles vivent sur la fiche (onglet Profil) ; les changer ici
   *  les écrit sur la fiche, que Générer relit. */
  onEtatCivil?: (nom: string, patch: { nationalite?: string; situationMatrimoniale?: string }) => void
  /** Date de signature réelle du DIP (DocuSign) : la date de validation de l'étape « DIP » de la fiche suit
   *  (le délai de 31 jours de l'étape « Signature » part d'elle). jour = AAAA-MM-JJ. */
  onDateDip?: (nom: string, jour: string) => void
  /** Les props de la fiche du dossier ouvert (App) : « Valider l'étape », l'aperçu de l'e-mail d'étape, Écrire,
   *  rendez-vous, questionnaires, cases, documents — les gestes de la fiche, appelés d'ici (client, 12 déc. 2026). */
  fiche?: FicheProps | null
  /** Une fenêtre est ouverte par-dessus (aperçu d'e-mail, Générer, Écrire…) : Échap et le fond sont pour elle. */
  couvert?: boolean
  /** Afficher la fiche par-dessus l'assistant. */
  onFiche?: () => void
  /** Les phases du parcours : leurs couleurs bordent les étapes (client, 12 déc. 2026 : « garder les codes couleur »). */
  phases?: Phase[]
}) {
  const ouverts = useMemo(() => candidates.map((c, idx) => ({ c, idx })).filter(({ c }) => !estFerme(c) || c.name === initial || aSigne(c, sigIdx >= 0 ? sigIdx : null))
    .sort((a, b) => b.c.stageIdx - a.c.stageIdx || a.c.name.localeCompare(b.c.name, 'fr')), [candidates, initial, sigIdx])
  const [nom, setNom] = useState(initial)
  const sel = ouverts.find((x) => x.c.name === nom) ?? null
  const c = sel?.c ?? null
  const [vals, setVals] = useState<Record<string, string>>({})
  const [termes, setTermes] = useState<DocTermes | null>(null)
  useEffect(() => { void lireDocTermes().then(setTermes) }, [])
  useEffect(() => { let v = true; if (!nom) { setVals({}); return } void lireDocValeurs(nom).then((x) => { if (v) setVals(x) }); return () => { v = false } }, [nom, suivi])
  const flash = (ok: boolean, m: string) => onFlash?.(ok, m)
  const basculeSuivi = suiviSu === true
  // Basculé : le passage de relais et l'ouverture du dossier au cockpit (les gestes de la fiche de ce dossier).
  const sf = basculeSuivi && fiche?.c.name === nom ? fiche.suivi ?? null : null

  // Le countdown du candidat (s'il existe) : la liste pour l'état, le détail pour l'étape 6.
  const [cdns, setCdns] = useState<CdnProjetLigne[] | null>(null)
  const [cdnTick, setCdnTick] = useState(0)
  // Éteint (ou réglages pas encore lus), les countdowns se lisent tout de suite, comme avant la bascule ; basculé, ils vivent au
  // Suivi franchisé : pas lus, et un résultat déjà en route est ignoré.
  const basculeRef = useRef(basculeSuivi)
  basculeRef.current = basculeSuivi
  useEffect(() => {
    if (basculeSuivi) { setCdns([]); return }
    void lireCountdowns().then((r) => { if (!basculeRef.current) setCdns(r.d?.projets ?? []) })
  }, [cdnTick, basculeSuivi])
  const cdn = (c && cdns?.find((p) => p.prospect === c.name)) || null
  const [proj, setProj] = useState<CdnProjet | null>(null)
  useEffect(() => { setProj(null); if (cdn) void lireCountdown(cdn.id).then((r) => { if (r.d) setProj(r.d) }) }, [cdn?.id])   // eslint-disable-line react-hooks/exhaustive-deps

  const docs = (c && suivi?.docs[c.name]) || {}
  const ds = (c && suivi?.docusign[c.name]) || []
  const N = stages.length
  const i = c ? clamp(c.closed ? (c.closedStageIdx ?? c.stageIdx) : c.stageIdx, N) : 0
  const dipRemis = c && dipIdx >= 0 && i > dipIdx ? deIso(dateEtape(c, dipIdx)) : null
  const remise = dateFr(vals.date_signature_dip) ?? dipRemis
  const fin = remise ? finDelaiDip(remise) : null
  const auj = new Date(); auj.setHours(0, 0, 0, 0)
  const delaiPasse = !!fin && fin.getTime() <= auj.getTime()
  // Signé = l'étape « Signature » validée sur la fiche, OU le contrat signé (DocuSign) déposé à l'étape 5 (client,
  // 12 déc. 2026 : « le contrat est signé, je n'arrive pas à créer le countdown » — le dépôt ne comptait pas).
  const etapeSignee = !!c && aSigne(c, sigIdx >= 0 ? sigIdx : null)
  const ctrDepose = (c && suivi?.pieces?.[c.name]?.['contrat-docusign']) || null
  const estSigne = etapeSignee || !!ctrDepose
  const signeLe = etapeSignee && c && sigIdx >= 0 ? deIso(dateEtape(c, sigIdx)) : ctrDepose ? deIso(ctrDepose.le) : null
  const aContrat = !!docs.contrat || estSigne
  // Prêt de la marque et contrat d'associé : retenus pour le candidat.
  const pret = (vals.pacte_pret ?? '').trim().toLowerCase() === 'oui'
  const associeOui = (vals.associe_contrat ?? 'oui').trim().toLowerCase() !== 'non'
  const dsDip = ds.filter((x) => /\bdip\b|pr[ée]contractuel/i.test(x.doc))
  const dsContrat = ds.filter((x) => /contrat/i.test(x.doc) && !/associ/i.test(x.doc))
  const dernier = <T,>(l: T[]) => l[l.length - 1]
  // Pièces signées déposées à la main (DocuSign se fait hors du CRM) : DIP signé, scan de la
  // confirmation de remise, contrat signé — renommées par le serveur.
  const pcs = (c && suivi?.pieces?.[c.name]) || {}
  // DIP signé ou scan de remise déposé : le DIP ne se régénère plus.
  const verrou = verrouDip(pcs)
  const [docsCand, setDocsCand] = useState<DocItem[]>([])
  useEffect(() => { setDocsCand([]); if (c) void listDocuments({ prospect: c.name }).then(setDocsCand) }, [c?.name, suivi])   // eslint-disable-line react-hooks/exhaustive-deps
  const dossierDip = dipOfficiel(dossiersDe(docsCand, templates))
  // La chaîne des contrats (Registre légal) : ce qui se génère avec le contrat, à quelle condition.
  const [chaine, setChaine] = useState<MaillonChaine[] | null>(null)
  useEffect(() => { void lireChaine().then((d) => setChaine(d?.chaine ?? null)) }, [])
  const ch = chaine ?? CHAINE_DEFAUT
  const dossier = dossierDe(vals, estSigne)
  /** Date de génération d'un maillon pour ce candidat (le suivi légal pour les connus, sinon ses documents). */
  const dateDocCode = (code: string): string | undefined => {
    if (code === 'dip-annexe-7') return docs.contrat
    if (code === 'contrat-associe') return docs.associe
    if (code === 'convention-pret') return docs.pret
    if (code === 'pacte-actionnaires') return docs.pacte
    const t = templates.find((x) => x.code === code)
    return t ? docsCand.filter((d) => d.templateId === t.id).sort((a, b) => b.createdAt.localeCompare(a.createdAt))[0]?.createdAt : undefined
  }
  // Générés AVEC le contrat (dans l'ordre de la chaîne) ; ceux dont la condition est remplie partent avec lui.
  const avecContrat = geste(ch, 'dip-annexe-7').filter((m) => m.code !== 'dip-annexe-7')
  const avecApplic = avecContrat.filter((m) => condRemplie(m.cond, dossier))
  // Les autres maillons de ce dossier, à une autre étape (convention de prêt déplacée au bail…).
  const autresEtapes = ch.filter((m) => m.code !== 'dip' && m.code !== 'dip-annexe-7' && !avecContrat.some((x) => x.code === m.code)
    && racine(ch, m.code)?.dec === 'etape' && condRemplie(m.cond, dossier))
    .map((m) => ({ m, etape: etapeDuModele(templates.find((t) => t.code === racine(ch, m.code)?.code), templates) }))
  const docsChaine = avecApplic.filter((m) => m.oblig).every((m) => !!dateDocCode(m.code) || (m.code === 'contrat-associe' && estSigne))
  const [depot, setDepot] = useState<{ cle: PieceLegaleCle | 'pdf'; msg?: string } | null>(null)
  const deposer = async (cle: PieceLegaleCle, f: File | undefined) => {
    if (!c || !f) return
    setDepot({ cle })
    const r = await deposerPieceLegale(c.name, cle, f)
    setDepot(r.ok ? null : { cle, msg: r.erreur })
    if (!r.ok) return
    onFlash?.(true, `« ${r.nom} » déposé dans les documents de ${c.name}.`)
    // Basculé : le serveur a passé le dossier au Suivi franchisé (ou dit pourquoi pas) ; pas de countdown ici.
    if (basculeSuivi) {
      if (r.suivi) onFlash?.(r.suivi.ok, r.suivi.ok ? `${c.name} est passé(e) au Suivi franchisé : le suivi jusqu’à l’ouverture se fait désormais là.` : (r.suivi.message || 'Pas encore dans le Suivi franchisé : réessayez depuis la fiche.'))
      sf?.relire()
      onMaj?.()
      return
    }
    // Contrat signé déposé : le countdown et l'application (PIN) se créent dans la foulée, comme à la validation de
    // l'étape « Signature » sur la fiche (idempotent : un dossier qui en a déjà un le garde).
    if (cle === 'contrat-docusign' && !cdn) {
      const k = await creerCountdown(c.name)
      if (k.d?.id && ouverture) await majCountdown(k.d.id, { ouverture })
      if (k.d) onFlash?.(true, k.d.deja ? 'Ce dossier avait déjà son countdown.' : 'Contrat signé : countdown et application créés (PIN). Posez la date d’ouverture et envoyez l’accès.')
      else onFlash?.(false, `Countdown non créé : ${k.erreur}`)
      setCdnTick((n) => n + 1)
      if (k.d) setEtape(5)
    }
    onMaj?.()
  }
  const pdfDip = async () => {
    if (!c || !dossierDip) return
    setDepot({ cle: 'pdf' })
    const num = !vide(vals.dip_numero) ? vals.dip_numero.trim() : 'DIP'
    const lieu = lieuDuNomDoc(null, c.zone)
    const err = await telechargerPdf(piecesDossier(dossierDip).map((d) => d.id), `${c.name} ${num} - DIP${lieu ? ' - ' + lieu : ''}`)
    setDepot(err ? { cle: 'pdf', msg: err } : null)
  }
  /** Une pièce à déposer : son état, le fichier déposé (ouvrable), le bouton de dépôt. */
  // Appelée comme une FONCTION (jamais <Depot />) : un composant déclaré ici changerait d'identité à chaque rendu,
  // React remplacerait le champ fichier pendant que la fenêtre de choix est ouverte et le fichier choisi se perdrait.
  const depotCarte = ({ cle, titre, accept, aide }: { cle: PieceLegaleCle; titre: string; accept: string; aide: string }) => {
    const p = pcs[cle]
    return (
      <div style={carte}>
        <div style={{ fontSize: 12, color: MUT, marginBottom: 6 }} title={aide}>{titre}</div>
        {p
          ? <div style={{ fontSize: 13, fontWeight: 400, color: VERT, overflowWrap: 'anywhere' }}>✓ <a href={p.url} target="_blank" rel="noreferrer" style={{ color: VERT }}>{p.nom}</a> · {court(deIso(p.le))}</div>
          : <div style={{ fontSize: 13, color: MUT }}>Pas encore déposé</div>}
        <label style={{ ...btn(false, depot?.cle !== cle), display: 'inline-block', marginTop: 8, padding: '6px 11px', fontSize: 12 }}>
          {depot?.cle === cle && !depot.msg ? (basculeSuivi && cle === 'contrat-docusign' ? 'Envoi au Suivi franchisé…' : 'Dépôt…') : p ? '↻ Remplacer' : '⬆ Déposer le fichier'}
          <input type="file" accept={accept} style={{ display: 'none' }} disabled={depot?.cle === cle && !depot.msg}
            onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; void deposer(cle, f) }} />
        </label>
        {depot?.cle === cle && depot.msg && <div style={{ fontSize: 12, color: ACCENT, marginTop: 6 }}>⚠ {depot.msg}</div>}
      </div>
    )
  }

  // Après la signature : une entrée par étape réelle du parcours (Montage financier, Formation… Ouverture).
  // Basculé : l'assistant s'arrête à la Signature (la suite est au Suivi franchisé du cockpit).
  const postes = sigIdx >= 0 && !basculeSuivi ? stages.slice(sigIdx + 1).map((st, k) => ({ st, idx: sigIdx + 1 + k })) : []
  const PAS: string[] = [...(basculeSuivi ? ETAPES.slice(0, 5) : ETAPES), ...postes.map((p) => p.st.name)]
  const faits = [!!docs.dip, !!remise, delaiPasse, aContrat && docsChaine, estSigne, ...(basculeSuivi ? [] : [!!cdn?.ouverture && !!cdn?.accesEnvoye]),
    ...postes.map((p) => !!c && i > p.idx)]
  // Une étape dépassée (DIP → signature) est faite, même sans trace dans le CRM (dossier d'avant).
  for (let n = 0; n < 4; n++) if (!faits[n] && faits.slice(n + 1, 5).some(Boolean)) faits[n] = true
  const premierAFaire = Math.max(0, faits.findIndex((f) => !f))
  const [etape, setEtape] = useState<number | null>(null)
  const vue = etape ?? (c ? (faits.every(Boolean) ? PAS.length - 1 : premierAFaire) : 0)
  /** L'étape du parcours derrière la section affichée (null = la section n'en porte pas : génération du DIP, countdown). */
  const bailIdx = dipIdx >= 0 && sigIdx > dipIdx + 1 ? dipIdx + 1 : -1
  const reelle: number | null = vue === 1 ? (dipIdx >= 0 ? dipIdx : null) : vue === 2 ? (bailIdx >= 0 ? bailIdx : null)
    : vue === 4 ? (sigIdx >= 0 ? sigIdx : null) : vue >= 6 ? (postes[vue - 6]?.idx ?? null) : null
  /** La phase d'une section (sa couleur) : celle de l'étape réelle qu'elle couvre — le countdown, celle de la signature. */
  const etapeSection = (n: number): number => n <= 1 ? dipIdx : n === 2 ? (bailIdx >= 0 ? bailIdx : dipIdx) : n <= 5 ? sigIdx : (postes[n - 6]?.idx ?? -1)
  const phaseSection = (n: number) => { const k = etapeSection(n); return k >= 0 ? phaseDe(phases, k) : null }
  const debutPhase = (n: number) => { const p = phaseSection(n); return !!p && (n === 0 || phaseSection(n - 1)?.name !== p.name) }
  // La fiche du dossier « consulte » cette étape : ses cases, ses questionnaires et son e-mail sont ceux de l'étape.
  useEffect(() => { if (fiche?.onVue) fiche.onVue(reelle == null || reelle === i ? null : reelle) }, [reelle, i, !!fiche])   // eslint-disable-line react-hooks/exhaustive-deps
  // Au téléphone le rail est une ligne qui défile : l'étape affichée reste visible.
  const rail = useRef<HTMLOListElement>(null)
  const friseRef = useRef<HTMLDivElement>(null)
  useEffect(() => {
    rail.current?.querySelector('[aria-current="step"]')?.scrollIntoView?.({ block: 'nearest', inline: 'nearest' })
    friseRef.current?.querySelector('[aria-current="step"]')?.scrollIntoView?.({ block: 'nearest' })
  }, [vue, nom])

  // Échap ferme l'assistant (la fenêtre Générer, au-dessus, garde le sien).
  useEchapAssistant(couvert, onClose)

  const dip = templates.find((t) => t.code === 'dip' && t.active !== false)
  const nbAnnexes = dip ? annexesDe(dip, templates).length : 0
  const etapeDip = dipIdx >= 0 ? stages[dipIdx].name : (c ? stages[i]?.name ?? '' : '')
  const etapeSig = sigIdx >= 0 ? stages[sigIdx].name : (c ? stages[i]?.name ?? '' : '')
  const convention = templates.find((t) => t.code === 'convention-pret' && t.active !== false)
  const pacte = templates.find((t) => t.code === 'pacte-actionnaires' && t.active !== false)
  const contratAssocie = templates.find((t) => t.code === 'contrat-associe' && t.active !== false)

  // Variables générales : les conditions du réseau, adaptées par son lieu.
  const defs = useMemo(() => defsConditions(templates), [templates])
  const reseau = termes?.reseau ?? {}
  const duLieu = (c?.oppId && termes?.lieux[String(c.oppId)]) || {}
  // Points de vente du réseau : comptés par le Cockpit (boutiques actives), comme Générer.
  const [boutiques, setBoutiques] = useState<BoutiquesReseau | null>(null)
  useEffect(() => { void lireBoutiquesReseau().then(setBoutiques) }, [])
  const conditions = GROUPES.filter((g) => g.titre !== 'Le lieu').flatMap((g) => g.cles.filter((k) => defs.has(k)).map((k) => {
    const d = defs.get(k)!
    const n = CLES_COCKPIT[k] && boutiques?.ok ? boutiques[CLES_COCKPIT[k]] : null
    const v = n != null ? { val: String(n), src: 'Cockpit' } : duLieu[k] ? { val: duLieu[k], src: '📍 lieu' } : reseau[k] ? { val: reseau[k], src: 'réseau' } : d.defaut ? { val: d.defaut, src: 'défaut' } : { val: '', src: 'à fixer' }
    return { k, label: d.label, groupe: g.titre, ...v }
  }))
  // Libellés complets et valeurs par défaut des variables du contrat (info-bulles, exemples).
  const varsContrat = useMemo(() => {
    const m = new Map<string, { label: string; defaut: string }>()
    for (const t of templates) {
      if (!/^(dip-annexe-7|contrat-associe|convention-pret|pacte-actionnaires)$/.test(t.code ?? '')) continue
      for (const v of t.variables) if (!m.has(v.key)) m.set(v.key, { label: v.label || v.key, defaut: v.defaultValue ?? '' })
    }
    return m
  }, [templates])

  // Saisie des parties : retenue pour le candidat dès qu'on quitte le champ.
  const [saisie, setSaisie] = useState<Record<string, string>>({})
  useEffect(() => { setSaisie({}) }, [nom])
  const [etatSaisie, setEtatSaisie] = useState('')
  const valeur = (k: string) => saisie[k] ?? (vide(vals[k]) ? '' : vals[k] ?? '')
  const retenir = async (champs: Record<string, string>, quoi?: string) => {
    if (!c) return false
    setEtatSaisie('…')
    const ok = await retenirDocValeurs(c.name, champs)
    if (ok) { setVals((x) => ({ ...x, ...champs })); setEtatSaisie(quoi ? `✓ ${quoi}` : '✓ Enregistré'); onMaj?.() } else setEtatSaisie('⚠ Échec de l’enregistrement')
    return ok
  }
  const quitter = (k: string) => {
    const v = (saisie[k] ?? '').trim()
    if (saisie[k] === undefined || v === (vide(vals[k]) ? '' : (vals[k] ?? '').trim())) return
    void retenir({ [k]: v })
  }
  const champ = (f: { k: string; l: string; long?: boolean }) => {
    const d = varsContrat.get(f.k)
    // État civil : le champ de la fiche (liste + « Autre… »), écrit sur la fiche. Une valeur retenue
    // avant (tapée ici quand elle n'était pas sur la fiche) s'affiche tant que la fiche est vide.
    if (c && onEtatCivil && (f.k === 'nationalite' || f.k === 'situation_matrimoniale')) {
      const nat = f.k === 'nationalite'
      const surFiche = nat ? c.nationalite ?? '' : c.situationMatrimoniale ?? ''
      const retenu = vide(vals[f.k]) ? '' : (nat ? lireNationalite(vals[f.k] ?? '') : lireSituation(vals[f.k] ?? ''))
      return (
        <label key={f.k} title="Sur la fiche du candidat (onglet Profil), repris par le contrat" style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 12, color: SEC }}>
          {f.l}
          <ChampEtatCivil quoi={nat ? 'nationalite' : 'situation'} valeur={surFiche || retenu} gender={c.gender} style={{ ...input, width: '100%' }}
            onChange={(v) => onEtatCivil(c.name, nat ? { nationalite: v } : { situationMatrimoniale: v })} />
        </label>
      )
    }
    // l'Associé est en général le candidat : son nom (fiche) en exemple, Générer le propose s'il reste vide
    const ex = f.k === 'associe' && c ? associeDe(c, 'fr') : d?.defaut && !vide(d.defaut) ? d.defaut : ''
    const props = { value: valeur(f.k), placeholder: ex, 'aria-label': f.l,
      onChange: (e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => { const v = e.target.value; setSaisie((s) => ({ ...s, [f.k]: v })) },
      onBlur: () => quitter(f.k), style: { ...input, width: '100%' } }
    return (
      <label key={f.k} className={f.long ? 'crm-af-plein' : undefined} title={d?.label} style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 12, color: SEC, gridColumn: f.long ? '1 / -1' : undefined }}>
        {f.l}
        {f.long ? <textarea rows={2} {...props} style={{ ...props.style, resize: 'vertical' }} /> : <input {...props} />}
      </label>
    )
  }
  const statut = (vals.franchise_statut ?? '').trim().toLowerCase().startsWith('constitu') ? 'constituée' : 'en formation'

  // Remise du DIP : date saisie ici, retenue pour le candidat (le contrat la cite, art. 28).
  const [dateSaisie, setDateSaisie] = useState('')
  useEffect(() => { setDateSaisie(remise ? iso(remise) : '') }, [nom, vals.date_signature_dip])   // eslint-disable-line react-hooks/exhaustive-deps
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState('')
  // un autre candidat venu de l'adresse (retour du navigateur, lien collé) ; le choix d'ici remonte
  useEffect(() => { if (initial !== nom) { setNom(initial); setEtape(null); setMsg(''); setEtatSaisie('') } }, [initial]) // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { onCandidat?.(nom) }, [nom]) // eslint-disable-line react-hooks/exhaustive-deps
  /** La remise du DIP datée : retenue pour le candidat (le contrat la cite, art. 28 ; les 31 jours partent d'elle),
   *  la date d'effet du contrat (art. 25) suit — remise + 31 jours, sauf une date choisie autrement —, et la date de
   *  l'étape « DIP » de la fiche aussi (le délai de l'étape « Signature »). */
  const poserRemise = async (jourIso: string): Promise<boolean> => {
    const d = deIso(jourIso)
    if (!c || !d) return false
    const patch: Record<string, string> = { date_signature_dip: jourLong(d) }
    const ef = (vals.date_effet ?? '').trim()
    if (!ef || !/\d/.test(ef) || ef === effetDuDip(vals.date_signature_dip)) patch.date_effet = effetDuDip(patch.date_signature_dip)
    const ok = await retenirDocValeurs(c.name, patch)
    if (ok) { setVals((x) => ({ ...x, ...patch })); onDateDip?.(c.name, jourIso.slice(0, 10)) }
    return ok
  }
  const enregistrerRemise = async () => {
    if (!c || !dateSaisie || busy) return
    setBusy(true); setMsg('')
    const ok = await poserRemise(dateSaisie)
    setBusy(false)
    if (ok) { setMsg('✓ Date de remise enregistrée'); onMaj?.() } else setMsg('⚠ Échec de l’enregistrement')
  }
  // DIP signé par DocuSign (client, 6 nov. 2026 : « au dépôt de la version DocuSign, mettre en input la date de
  // signature réelle du DIP — c'est là que commencent les 31 jours ») : la date se saisit AVEC le fichier.
  const [dateDs, setDateDs] = useState('')
  useEffect(() => { setDateDs(remise ? iso(remise) : iso(new Date())) }, [nom, vals.date_signature_dip])   // eslint-disable-line react-hooks/exhaustive-deps
  const [msgDs, setMsgDs] = useState('')
  const deposerDocusign = async (f: File | undefined) => {
    if (!c || !f || !dateDs) return
    setMsgDs('')
    setDepot({ cle: 'dip-docusign' })
    const r = await deposerPieceLegale(c.name, 'dip-docusign', f)
    if (!r.ok) { setDepot({ cle: 'dip-docusign', msg: r.erreur }); return }
    const ok = await poserRemise(dateDs)
    setDepot(null)
    const d = deIso(dateDs)
    onFlash?.(true, `« ${r.nom} » déposé — DIP signé le ${d ? jourLong(d) : dateDs}${d ? ` : les ${DELAI_DIP_JOURS} jours courent jusqu’au ${jourLong(finDelaiDip(d))}` : ''}.`)
    if (!ok) setMsgDs('⚠ Fichier déposé, mais la date n’a pas pu être enregistrée : corrigez-la ci-dessus.')
    onMaj?.()
  }
  const corrigerDateDs = async () => {
    if (!c || !dateDs || busy) return
    setBusy(true); setMsgDs('')
    const ok = await poserRemise(dateDs)
    setBusy(false)
    setMsgDs(ok ? '✓ Date de signature enregistrée' : '⚠ Échec de l’enregistrement')
    if (ok) onMaj?.()
  }

  // Interrupteurs du contrat.
  const [busyInter, setBusyInter] = useState('')
  const basculer = async (cle: 'pacte_pret' | 'associe_contrat', oui: boolean) => {
    if (!c || busyInter) return
    setBusyInter(cle)
    await retenir({ [cle]: oui ? 'non' : 'oui' }, cle === 'pacte_pret' ? `Prêt de la marque : ${oui ? 'non' : 'oui'}` : `Contrat d’associé : ${oui ? 'non' : 'oui'}`)
    setBusyInter('')
  }

  // Étape 6 : countdown, PIN, accès.
  const [ouverture, setOuverture] = useState('')
  useEffect(() => { setOuverture(cdn?.ouverture ?? '') }, [cdn?.id, cdn?.ouverture])
  const [busyCdn, setBusyCdn] = useState('')
  const [parMail, setParMail] = useState(true)
  const [parSms, setParSms] = useState(true)
  const tel = proj?.envoi?.tel || c?.phone || ''
  const smsOk = !!tel && smsMobile(tel)
  const mailOk = !!(proj?.envoi?.email || c?.email)
  useEffect(() => { setParMail(mailOk); setParSms(smsOk) }, [nom, mailOk, smsOk])
  const relireCdn = () => { setCdnTick((n) => n + 1); onMaj?.() }
  const creer = async () => {
    if (!c || busyCdn) return
    setBusyCdn('creer')
    const r = await creerCountdown(c.name)
    if (r.d?.id && ouverture) await majCountdown(r.d.id, { ouverture })
    setBusyCdn('')
    if (!r.d) { flash(false, `Countdown non créé : ${r.erreur}`); return }
    flash(true, r.d.deja ? 'Ce dossier avait déjà son countdown.' : `Countdown et application créés depuis le modèle${ouverture ? ', datés' : ''} : envoyez l’accès (PIN).`)
    relireCdn()
  }
  const dater = async () => {
    if (!cdn || busyCdn || ouverture === (cdn.ouverture ?? '')) return
    setBusyCdn('dater')
    const r = await majCountdown(cdn.id, { ouverture: ouverture || null })
    setBusyCdn('')
    if (r.d) { setProj(r.d); flash(true, ouverture ? `Ouverture le ${court(deIso(ouverture))} : les points du countdown sont datés.` : 'Date d’ouverture retirée.'); relireCdn() } else flash(false, `Date non enregistrée : ${r.erreur}`)
  }
  const nouveauPin = async () => {
    if (!proj || busyCdn) return
    if (!window.confirm(`Donner un nouveau code PIN à « ${proj.projet.nom} » ? L'ancien ne marchera plus et les ${proj.acces.length || ''} appareil(s) connecté(s) devront saisir le nouveau.`)) return
    setBusyCdn('pin')
    const r = await nouveauPinApp(proj.projet.id)
    setBusyCdn('')
    if (r.d) { setProj(r.d); flash(true, `Nouveau PIN : ${r.d.pin.slice(0, 3)} ${r.d.pin.slice(3)}`); relireCdn() } else flash(false, r.erreur)
  }
  const envoyerAcces = async () => {
    if (!proj || busyCdn || (!parMail && !parSms)) return
    setBusyCdn('acces')
    const r = await envoyerAccesApp(proj.projet.id, { mail: parMail, sms: parSms })
    setBusyCdn('')
    if (!r.d) { flash(false, `Accès non envoyé : ${r.erreur}`); return }
    setProj(r.d)
    const bits: string[] = []
    if (r.d.mail) bits.push(r.d.mail === 'ok' ? 'e-mail parti' : `e-mail non parti (${r.d.mail})`)
    if (r.d.sms) bits.push(r.d.sms === 'ok' ? 'SMS parti' : `SMS non parti (${r.d.sms})`)
    if (r.d.avertissement) bits.push(r.d.avertissement)
    flash((!r.d.mail || r.d.mail === 'ok') && (!r.d.sms || r.d.sms === 'ok'), `Accès de l'app — ${bits.join(' · ') || 'rien envoyé'}`)
    relireCdn()
  }
  const copier = (t: string, m: string) => void navigator.clipboard?.writeText(t).then(() => flash(true, m))

  /* ---------- Rail : une ligne par étape, titre + où il en est ---------- */
  const dateGen = (s?: string) => court(deIso(s))
  const sousEtape = (n: number): string => {
    if (!c) return ''
    switch (n) {
      case 0: return docs.dip ? `Généré le ${jm(deIso(docs.dip))}${nbAnnexes ? ` · ${nbAnnexes} annexes` : ''}` : 'à générer'
      case 1: return remise ? `Remis le ${jm(remise)} · DocuSign ${dsDip.length ? '✓' : 'à déposer'}` : 'date de remise à enregistrer'
      case 2: return !fin ? 'part de la remise' : delaiPasse ? `Écoulé le ${jm(fin)}` : `J-${ecart(auj, fin)} · le ${jm(fin)}`
      case 3: return docs.contrat ? `Généré le ${jm(deIso(docs.contrat))}` : ['Contrat', ...avecApplic.map((m) => nomCourt(m.code).toLowerCase())].join(' + ')
      case 4: return estSigne ? (signeLe ? `Signé le ${jm(signeLe)}` : 'Signé') : dsContrat.length ? `DocuSign le ${jm(deIso(dernier(dsContrat).le))}` : 'DocuSign, puis signé'
      case 5: return !cdn ? 'à créer à la signature' : cdn.ouverture ? `Ouverture le ${court(deIso(cdn.ouverture))}` : 'date d’ouverture à poser'
      default: { const p = postes[n - 6]; if (!p) return ''; const d = i > p.idx ? deIso(dateEtape(c, p.idx)) : null
        return i > p.idx ? `Validée${d ? ` le ${jm(d)}` : ''}` : i === p.idx && !c.closed ? 'en cours' : 'à venir' }
    }
  }
  const pas = (n: number) => {
    const fait = c ? faits[n] : false
    const actif = vue === n
    const ph = phaseSection(n)
    return (
      <li key={n} style={ph ? { borderLeft: `3px solid ${ph.color}`, borderRadius: 2, paddingLeft: 3 } : undefined}>
        <button type="button" onClick={() => c && setEtape(n)} disabled={!c} className="crm-af-pas" aria-current={actif ? 'step' : undefined}
          style={{ width: '100%', display: 'flex', alignItems: 'flex-start', gap: 10, border: 'none', background: actif ? '#F6EDEE' : 'transparent', borderRadius: 8, padding: '9px 10px', cursor: c ? 'pointer' : 'default', fontFamily: FONT, textAlign: 'left' }}>
          <span style={{ width: 24, height: 24, flex: '0 0 auto', borderRadius: '50%', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 12, fontWeight: 400,
            background: fait ? '#E7F2EA' : actif ? ACCENT : '#EDE7DE', color: fait ? VERT : actif ? '#fff' : SEC }}>{fait ? '✓' : n + 1}</span>
          <span style={{ minWidth: 0 }}>
            <span style={{ display: 'block', fontSize: 13, fontWeight: actif ? 400 : 400, color: '#1C1A17' }}>{PAS[n]}</span>
            <span className="crm-af-sous" style={{ display: 'block', fontSize: 11.5, color: MUT, marginTop: 1 }}>{sousEtape(n)}</span>
          </span>
        </button>
      </li>
    )
  }
  /* ---------- Frise datée (client : « quel document arrive à quel moment », frise 4) ---------- */
  const cur = faits.every(Boolean) ? PAS.length : premierAFaire
  const frise = useMemo<LigneFrise[]>(() => {
    if (!c) return []
    const etapeTon = (n: number): Ton => faits[n] ? 'f' : n === cur ? 'c' : 'v'
    // Un document resté à faire derrière l'étape en cours (prêt posé après coup…) se signale en ambre.
    const docTon = (fait: boolean, n: number): [Ton, string] => fait ? ['f', '✓'] : n === cur ? ['c', 'à générer'] : n < cur ? ['a', 'à générer'] : ['v', 'à venir']
    const L: LigneFrise[] = []
    const etape = (n: number, date: Date | null, sous: string) => L.push({ t: 'etape', n, date, sous, ton: etapeTon(n) })
    const doc = (n: number, date: Date | null, nom: string, ton: Ton, etat: string, icone = I_DOC) => L.push({ t: 'doc', n, date, nom, ton, etat, icone })
    const docStd = (n: number, date: Date | null, nom: string, fait: boolean, icone = I_DOC, etatCourant?: string) => {
      const [ton, etat] = docTon(fait, n)
      doc(n, fait ? date : null, nom, ton, ton === 'c' && etatCourant ? etatCourant : etat, icone)
    }
    const dDip = deIso(docs.dip)
    // 1. DIP et annexes
    etape(0, dDip, docs.dip ? `généré le ${jm(dDip)}` : faits[0] ? 'avant le CRM' : 'à générer')
    docStd(0, dDip, `DIP${nbAnnexes ? ` + ${nbAnnexes} annexes` : ''}`, faits[0], I_PILE)
    // 2. Remise et DocuSign
    etape(1, remise, remise ? `remis le ${jm(remise)}` : faits[1] ? 'avant le CRM' : 'date de remise à enregistrer')
    const dScan = pcs['dip-remise'] ? deIso(pcs['dip-remise'].le) : null
    if (dScan) doc(1, dScan, 'Confirmation de remise (scan)', 'f', '✓', I_PLUME)
    else if (remise) doc(1, null, 'Confirmation de remise (scan)', 'a', 'à déposer', I_PLUME)
    else docStd(1, null, 'Confirmation de remise (scan)', faits[1], I_PLUME, 'à déposer')
    const dDs = dsDip.length ? deIso(dernier(dsDip).le) : null
    if (dDs) doc(1, dDs, 'DIP signé (DocuSign)', 'f', '✓', I_ENVOI)
    else if (aContrat || estSigne) doc(1, null, 'DIP signé (DocuSign)', 'f', '✓', I_ENVOI)
    else if (remise) doc(1, null, 'DIP signé (DocuSign)', 'a', `avant le ${jm(new Date(remise.getFullYear(), remise.getMonth(), remise.getDate() + 3))}`, I_ENVOI)
    else docStd(1, null, 'DIP signé (DocuSign)', false, I_ENVOI, 'à déposer')
    // 3. Délai de 31 jours
    // la relecture du DIP s'y fait : complément signé (avant / après, hors série des annexes) et DIP adapté, s'il y en a (période 3)
    const dComp = pcs['dip-complement'] ? deIso(pcs['dip-complement'].le) : null
    const dAdapte = verrou && docs.dip && docs.dip > verrou.le ? dDip : null
    etape(2, fin, fin && remise ? `du ${jm(remise)} au ${jm(fin)} · relecture du DIP` : 'art. X.27 · relecture du DIP')
    if (remise && fin) L.push({ t: 'barre' })
    if (dComp) doc(2, dComp, 'Complément au DIP (signé)', 'f', '✓', I_PLUME)
    if (dAdapte) doc(2, dAdapte, `DIP adapté${nbAnnexes ? ` + ${nbAnnexes} annexes` : ''}`, 'f', '✓', I_PILE)
    // 4. Contrat (+ associé, + prêt)
    const dCtr = deIso(docs.contrat)
    const ctrFait = !!docs.contrat || estSigne
    etape(3, dCtr, docs.contrat ? `généré le ${jm(dCtr)}` : cur === 3 ? 'à générer maintenant' : 'après les 31 jours')
    docStd(3, dCtr, 'Contrat de franchise', ctrFait)
    docStd(3, dCtr, 'Déclaration d’apport (annexe)', ctrFait)
    // les documents générés avec le contrat, dans l'ordre de la chaîne (Registre légal)
    for (const m of avecContrat) {
      const t = templates.find((x) => x.code === m.code)
      if (!condRemplie(m.cond, dossier)) { doc(3, null, nomMaillon(m.code, t), 's', siCond[m.cond] || 'si besoin'); continue }
      const d = dateDocCode(m.code)
      docStd(3, deIso(d), nomMaillon(m.code, t), !!d || (m.code === 'contrat-associe' && estSigne))
    }
    // 5. Signature (+ avenants)
    const dDsC = dsContrat.length ? deIso(dernier(dsContrat).le) : null
    etape(4, signeLe, estSigne ? (signeLe ? `signé le ${jm(signeLe)}` : 'signé') : fin && !delaiPasse ? `au plus tôt le ${jm(fin)}` : 'à faire signer')
    docStd(4, dDsC, 'Contrat signé (DocuSign)', !!dDsC || estSigne, I_ENVOI, 'à déposer')
    docStd(4, signeLe, 'Contrat signé', estSigne, I_PLUME, 'à signer')
    // les guides (hors DIP et contrat), s'ils sont dans la chaîne : remis après la signature
    for (const guide of ch.filter((m) => m.code.startsWith('guide-'))) {
      const t = templates.find((x) => x.code === guide.code)
      const d = dateDocCode(guide.code)
      if (!d && !condRemplie(guide.cond, dossier)) doc(4, null, nomMaillon(guide.code, t), 's', siCond[guide.cond] || 'si besoin')
      else docStd(4, deIso(d), nomMaillon(guide.code, t), !!d, I_DOC, 'à générer')
    }
    if (docs.avenants) doc(4, deIso(docs.avenantLe), `${docs.avenants} avenant${docs.avenants > 1 ? 's' : ''}`, 'f', '✓')
    else doc(4, null, 'Avenants', 's', 'si besoin')
    // Basculé : la suite (countdown, application, ouverture) vit au Suivi franchisé du cockpit — la frise s'arrête au
    // passage de relais.
    if (basculeSuivi) {
      const passe = !!c.suiviFranchiseLe
      doc(4, passe ? deIso(c.suiviFranchiseLe) : null, 'Passé au Suivi franchisé', passe ? 'f' : estSigne ? 'c' : 'v', passe ? '✓' : estSigne ? 'à envoyer' : 'à la signature', I_ENVOI)
    } else {
      // 6. Countdown et PIN, puis les points datés qui comptent (bail, permis)
      const dCree = deIso(cdn?.creeLe)
      etape(5, dCree, !cdn ? 'créé à la signature' : cdn.ouverture ? `ouverture le ${jm(deIso(cdn.ouverture))}` : 'date d’ouverture à poser')
      docStd(5, dCree, 'Countdown créé', !!cdn, I_DOC, 'à créer')
      docStd(5, deIso(cdn?.accesEnvoye), 'Accès à l’app (e-mail, SMS)', !!cdn?.accesEnvoye, I_TEL, 'à envoyer')
      const pts = proj?.points ?? []
      for (const [re, nom, j] of [[/bail commercial/i, 'Bail commercial signé', 120], [/permis socio/i, 'Permis socio-économique', 90]] as [RegExp, string, number][]) {
        const p = pts.find((x) => re.test(x.titre))
        const d = deIso(p?.date)
        const titre = `${nom} · J-${p?.jAvant ?? j}`
        if (p?.statut === 'done') doc(5, d, titre, 'f', '✓', I_PLUME)
        else if (d && d < auj) doc(5, d, titre, 'a', 'en retard', I_PLUME)
        else doc(5, d, titre, 'v', 'à venir', I_PLUME)
      }
      const reste = pts.filter((x) => x.statut !== 'done' && x.type !== 'J').length - pts.filter((x) => /bail commercial|permis socio/i.test(x.titre) && x.statut !== 'done').length
      if (proj && reste > 0) doc(5, null, `${reste} autres points du countdown`, 'v', 'à venir', I_PILE)
      // Après la signature : les étapes réelles du parcours, datées à leur validation (la dernière = l'ouverture).
      postes.forEach((p, k) => {
        const d = i > p.idx ? deIso(dateEtape(c, p.idx)) : null
        etape(6 + k, d, i > p.idx ? `validée${d ? ` le ${jm(d)}` : ''}` : i === p.idx && !c.closed ? 'en cours' : 'à venir')
      })
      L.push({ t: 'fin', date: deIso(cdn?.ouverture) })
    }

    // Aujourd'hui : avant l'étape en cours (après l'ouverture si elle est passée).
    const out: LigneFrise[] = []
    const ouv = deIso(cdn?.ouverture)
    let posee = false
    const poser = () => { if (!posee) { out.push({ t: 'auj' }); posee = true } }
    for (const l of L) {
      if (!posee && l.t === 'etape' && l.n === cur) poser()
      if (!posee && l.t === 'fin' && (!ouv || ouv >= auj)) poser()
      out.push(l)
    }
    poser()
    // Les mois : un séparateur quand le mois change d'une date à la suivante (un document
    // régénéré plus tard garde sa vraie date : la frise le dit).
    const avecMois: LigneFrise[] = []
    let dernierMois = -1; let derniereAnnee = -1
    for (const l of out) {
      const d = l.t === 'auj' ? auj : l.t === 'etape' || l.t === 'doc' || l.t === 'fin' ? l.date : null
      if (d) {
        const k = d.getFullYear() * 12 + d.getMonth()
        if (k !== dernierMois) {
          const nomMois = d.toLocaleDateString('fr-BE', { month: 'long' })
          avecMois.push({ t: 'mois', titre: (d.getFullYear() !== derniereAnnee ? `${nomMois} ${d.getFullYear()}` : nomMois).toUpperCase() })
          dernierMois = k; derniereAnnee = d.getFullYear()
        }
      }
      avecMois.push(l)
    }
    return avecMois
  }, [c, docs, ds, remise, fin, delaiPasse, estSigne, signeLe, associeOui, pret, cdn, proj, cur, nbAnnexes, chaine, vals, docsCand, basculeSuivi])   // eslint-disable-line react-hooks/exhaustive-deps
  // Et ensuite : les trois prochains documents après l'étape en cours.
  const ensuite = frise.filter((l): l is Extract<LigneFrise, { t: 'doc' }> => l.t === 'doc' && l.n > cur && l.ton !== 'f' && l.ton !== 's').slice(0, 3)
  const ligneFrise = (l: LigneFrise, k: number, avant: boolean, montrerDate = true) => {
    const trait = avant ? '#B9DCC2' : '#E6E0D8'
    const date = !montrerDate ? '' : l.t === 'auj' ? jm(auj) : (l.t === 'etape' || l.t === 'doc' || l.t === 'fin') && l.date ? jm(l.date) : ''
    const col = (contenu: React.ReactNode, axe: React.ReactNode, onClick?: () => void, actif = false) => {
      const corps = (<>
        <span style={{ width: 40, flex: '0 0 auto', textAlign: 'right', fontSize: 11, paddingTop: l.t === 'etape' || l.t === 'fin' ? 10 : 7, color: l.t === 'auj' ? ACCENT : MUT, fontWeight: l.t === 'auj' ? 400 : 400, fontVariantNumeric: 'tabular-nums' }}>{date}</span>
        <span style={{ width: 24, flex: '0 0 auto', position: 'relative', display: 'flex', justifyContent: 'center' }}>
          <span aria-hidden="true" style={{ position: 'absolute', top: 0, bottom: 0, left: 11, width: 2, background: l.t === 'fin' ? 'transparent' : trait }} />
          {axe}
        </span>
        <span style={{ flex: '1 1 auto', minWidth: 0, display: 'flex', flexDirection: 'column' }}>{contenu}</span>
      </>)
      return onClick
        ? <li key={k}><button type="button" onClick={onClick} aria-current={actif ? 'step' : undefined} style={{ width: '100%', display: 'flex', alignItems: 'stretch', gap: 8, border: 'none', background: actif ? '#F6EDEE' : 'transparent', borderRadius: 8, padding: '0 6px 0 0', cursor: 'pointer', fontFamily: FONT, textAlign: 'left', color: '#1C1A17' }}>{corps}</button></li>
        : <li key={k} style={{ display: 'flex', alignItems: 'stretch', gap: 8, paddingRight: 6 }}>{corps}</li>
    }
    switch (l.t) {
      case 'mois': return col(<span style={{ fontSize: 10.5, letterSpacing: '.1em', color: MUT, fontWeight: 400, padding: '10px 0 3px' }}>{l.titre}</span>, null)
      case 'auj': return col(
        <span style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '6px 0' }}>
          <span style={{ background: ACCENT, color: '#fff', borderRadius: 6, fontSize: 11, fontWeight: 400, padding: '2px 7px' }}>Aujourd’hui</span>
          <span style={{ flex: 1, height: 2, background: 'rgba(141,29,44,.4)' }} />
        </span>, null)
      case 'etape': {
        const s = l.ton === 'f' ? { bg: '#E7F2EA', fg: VERT, bord: '#E7F2EA' } : l.ton === 'c' ? { bg: ACCENT, fg: '#fff', bord: ACCENT } : { bg: '#fff', fg: SEC, bord: '#E6E0D8' }
        return col(
          <span style={{ padding: '7px 0 4px', ...(phaseSection(l.n) ? { borderLeft: `3px solid ${phaseSection(l.n)!.color}`, paddingLeft: 7 } : {}) }}>
            {debutPhase(l.n) && <span style={{ display: 'block', fontSize: 10, letterSpacing: '.08em', textTransform: 'uppercase', color: phaseSection(l.n)!.color }}>{phaseSection(l.n)!.name}</span>}
            <span style={{ display: 'block', fontSize: 13.5, fontWeight: 400 }}>{PAS[l.n]}</span>
            <span style={{ display: 'block', fontSize: 11.5, color: l.ton === 'c' ? ACCENT : MUT }}>{l.sous}</span>
          </span>,
          <span aria-hidden="true" style={{ position: 'relative', marginTop: 6, width: 24, height: 24, borderRadius: '50%', boxSizing: 'border-box', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 11.5, fontWeight: 400, background: s.bg, color: s.fg, border: `1.5px solid ${s.bord}` }}>{l.ton === 'f' ? '✓' : l.n + 1}</span>,
          () => setEtape(l.n), vue === l.n)
      }
      case 'doc': {
        const s = TONS[l.ton]
        return col(
          <span style={{ display: 'flex', alignItems: 'center', gap: 7, padding: '3px 7px', margin: '2px 0', borderRadius: 7, fontSize: 12, background: s.carte, border: `1px ${l.ton === 's' ? 'dashed' : 'solid'} ${s.bord}` }}>
            <svg aria-hidden="true" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke={s.icone} strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" style={{ flex: '0 0 auto' }}><path d={l.icone} /></svg>
            <span style={{ flex: '1 1 auto', minWidth: 0, color: s.texte, lineHeight: 1.3 }}>{l.nom}</span>
            <span style={{ width: 74, flex: '0 0 auto', textAlign: 'center', borderRadius: 6, fontSize: 10.5, fontWeight: 400, padding: '2px 0', background: s.fond, color: s.etat, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{l.etat}</span>
          </span>,
          <span aria-hidden="true" style={{ position: 'relative', marginTop: 10, width: 9, height: 9, borderRadius: '50%', boxSizing: 'border-box', background: s.point, border: `1.5px ${l.ton === 's' ? 'dashed' : 'solid'} ${s.pointBord}` }} />,
          () => setEtape(l.n))
      }
      case 'barre': {
        const total = DELAI_DIP_JOURS
        const ec = remise ? Math.max(0, Math.min(total, ecart(remise, auj))) : 0
        return col(
          <span style={{ display: 'flex', flexDirection: 'column', gap: 4, padding: '2px 0 6px' }}>
            <span style={{ height: 7, borderRadius: 4, background: '#EDE7DE', overflow: 'hidden' }}><span style={{ display: 'block', height: '100%', width: `${(ec / total) * 100}%`, background: delaiPasse ? VERT : AMBRE, opacity: .6 }} /></span>
            <span style={{ fontSize: 11, color: delaiPasse ? VERT : AMBRE, fontWeight: 400 }}>{ec} / {total} jours · signature possible {delaiPasse ? 'depuis' : ''} le {jm(fin)}</span>
          </span>, null)
      }
      default: {
        const ouv = l.date
        const j = ouv ? ecart(auj, ouv) : null
        return col(
          <span style={{ padding: '7px 0 4px' }}>
            <span style={{ display: 'block', fontSize: 13.5, fontWeight: 400, color: ACCENT }}>Ouverture{cdn ? ` de ${cdn.nom}` : ''}</span>
            <span style={{ display: 'block', fontSize: 11.5, color: MUT }}>{ouv ? `${ouv.toLocaleDateString('fr-BE', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}${j !== null && j > 0 ? ` · J-${j}` : ''}` : 'date posée au countdown'}</span>
          </span>,
          <span aria-hidden="true" style={{ position: 'relative', marginTop: 6, width: 24, height: 24, borderRadius: 8, background: ouv ? ACCENT : '#EDE7DE', color: ouv ? '#fff' : SEC, display: 'inline-flex', alignItems: 'center', justifyContent: 'center' }}>
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M4 22V4M4 4h13l-2 4 2 4H4" /></svg>
          </span>,
          () => setEtape(5))
      }
    }
  }
  const etat = (ok: boolean, txt: string) => <div style={{ fontSize: 13, fontWeight: 400, color: ok ? VERT : AMBRE }}>{ok ? '✓ ' : ''}{txt}</div>
  const tete = (n: number, titre: string, sous?: React.ReactNode) => (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
      <span style={surtitre}>Étape {n + 1} sur {PAS.length}</span>
      <h2 style={{ margin: 0, fontSize: 21, fontWeight: 400 }}>{titre}</h2>
      {sous}
    </div>
  )
  const interrupteur = (oui: boolean, cle: 'pacte_pret' | 'associe_contrat', libelle: string) => (
    <button type="button" role="switch" aria-checked={oui} aria-label={libelle} onClick={() => void basculer(cle, oui)} disabled={!!busyInter}
      style={{ width: 46, height: 27, flex: '0 0 auto', borderRadius: 999, border: 'none', cursor: busyInter ? 'default' : 'pointer', background: oui ? ACCENT : '#E6E0D8', position: 'relative', opacity: busyInter === cle ? .6 : 1 }}>
      <span style={{ position: 'absolute', top: 3, left: oui ? 22 : 3, width: 21, height: 21, borderRadius: '50%', background: '#fff', transition: 'left .2s' }} />
    </button>
  )
  const precedente = vue > 0 && <button type="button" onClick={() => setEtape(vue - 1)} style={btn(false)}>↩ Étape précédente</button>
  // Zone sensible (client, 31 oct. 2026 : « ici je dois avoir annuler le parcours et effacer le
  // candidat, et toutes les données qui vont avec ») : en bas de la frise ; au téléphone, en bas
  // de l'étape (la frise y est masquée). Irréversible : à l'écart du chemin, en dernier.
  const btnZs: React.CSSProperties = { border: '1px solid rgba(155,44,44,.35)', background: '#fff', color: '#9B2C2C', borderRadius: 8, padding: '8px 12px', fontSize: 12.5, fontWeight: 400, cursor: 'pointer', fontFamily: FONT, textAlign: 'left' }
  const zoneSensible = (cls: string) => (c && (onRecommencer || onEffacer) ? (
    <div className={cls} style={{ marginTop: 'auto', borderTop: '1px solid rgba(155,44,44,.18)', padding: '12px 14px 14px', display: 'flex', flexDirection: 'column', gap: 8 }}>
      <span style={{ fontSize: 10.5, letterSpacing: '.12em', textTransform: 'uppercase', color: '#9B2C2C', fontWeight: 400 }}>Zone sensible</span>
      {onRecommencer && <button type="button" onClick={() => onRecommencer(c.name)} style={btnZs}
        title="Annule tout le parcours : fil, documents (DIP signé compris), valeurs retenues, countdown et son PIN, rappels, rendez-vous, questionnaires. La fiche garde la personne et repart à l'étape 1. Rien n'est envoyé au candidat.">⟲ Recommencer le parcours — tout effacer</button>}
      {onEffacer && <button type="button" onClick={() => onEffacer(c.name, c.email ?? '')} style={btnZs}
        title="À la demande de la personne (RGPD) : efface définitivement sa fiche, son fil, ses rendez-vous, ses documents, son countdown (code PIN compris) et ses demandes reçues.">🗑 Effacer le candidat (RGPD)</button>}
    </div>
  ) : null)
  const pied = (droite: React.ReactNode) => (<>
    {vue === cur && ensuite.length > 0 && (
      <div style={{ display: 'flex', flexDirection: 'column', gap: 8, marginTop: 'auto' }}>
        <span style={surtitre}>Et ensuite</span>
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(170px, 1fr))', gap: 10 }}>
          {ensuite.map((x, k) => (
            <button key={k} type="button" onClick={() => setEtape(x.n)} style={{ textAlign: 'left', border: 'none', background: '#FBF9F5', borderRadius: 10, padding: '9px 12px', cursor: 'pointer', fontFamily: FONT, color: '#1C1A17' }}>
              <span style={{ display: 'block', fontSize: 11.5, color: MUT }}>{x.date ? `Le ${jm(x.date)}` : PAS[x.n]}</span>
              <span style={{ display: 'block', fontSize: 12.5, fontWeight: 400 }}>{x.nom}</span>
            </button>
          ))}
        </div>
      </div>
    )}
    <div style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap', marginTop: vue === cur && ensuite.length > 0 ? 0 : 'auto', paddingTop: 8 }}>
      {precedente}
      <span style={{ flex: 1 }} />
      {droite}
    </div>
  </>)

  const f = c ? formuleDe(c.formule) : null

  return (
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex: 230, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: '20px 16px' }}>
      <div onClick={onClose} style={{ position: 'fixed', inset: 0, background: 'rgba(0,0,0,.42)', backdropFilter: 'blur(2px)' }} />
      <div className="crm-modal-card crm-af" style={{ position: 'relative', width: 'min(1240px, 96vw)', height: 'min(860px, 92vh)', display: 'flex', flexDirection: 'column', boxSizing: 'border-box', background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, boxShadow: '0 30px 60px -20px rgba(0,0,0,.4)', fontFamily: FONT, color: '#1C1A17', overflow: 'hidden' }}>
        <header className="crm-af-tete" style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '14px 20px', borderBottom: `1px solid ${LIGNE}`, flexWrap: 'wrap' }}>
          <span aria-hidden="true" style={{ width: 40, height: 40, flex: '0 0 auto', borderRadius: '50%', background: '#EDE7DE', color: SEC, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontWeight: 400, fontSize: 14 }}>{c ? initiales(c.name) : '·'}</span>
          <span style={{ display: 'flex', flexDirection: 'column', flex: '1 1 220px', minWidth: 0 }}>
            <span style={{ fontSize: 17, fontWeight: 400 }} title="Le DIP, le contrat, la signature, puis le countdown d’ouverture et l’app du franchisé">{c ? c.name : 'Assistant franchisé'}</span>
            <span style={{ fontSize: 12.5, color: SEC, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{c ? `Dossier candidat franchisé${cdn ? ` · ${cdn.nom}` : c.zone ? ` · ${c.zone}` : ''}` : 'DIP → contrat → countdown'}</span>
          </span>
          {c?.zone && <span style={{ borderRadius: 6, background: '#EDE7DE', fontSize: 12, fontWeight: 400, padding: '4px 8px', maxWidth: 220, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>📍 {c.zone}</span>}
          {f && <span style={{ borderRadius: 6, background: f.fond, color: f.couleur, fontSize: 12, fontWeight: 400, padding: '4px 8px' }} title={f.titre}>Formule {f.n}</span>}
          {estSigne && <span style={{ borderRadius: 6, background: '#E7F2EA', color: VERT, fontSize: 12, fontWeight: 400, padding: '4px 8px' }}>✓ Signé{signeLe ? ` le ${jm(signeLe)}` : ''}</span>}
          {(() => { const o = deIso(cdn?.ouverture); const j = o ? ecart(auj, o) : null; return j !== null && j >= 0 ? <span style={{ borderRadius: 6, background: '#F9EEF0', color: ACCENT, fontSize: 12, fontWeight: 400, padding: '4px 8px' }} title={`Ouverture le ${court(o)}`}>Ouverture J-{j}</span> : null })()}
          <select value={nom} onChange={(e) => { setNom(e.target.value); setEtape(null); setMsg(''); setEtatSaisie('') }} aria-label="Candidat"
            style={{ ...input, appearance: 'auto', width: c ? 190 : 300, maxWidth: '100%' }}>
            <option value="">Choisir un candidat</option>
            {ouverts.map(({ c: x }) => <option key={x.name} value={x.name}>{x.name}{x.zone ? ` · ${x.zone}` : ''} — étape {clamp(x.stageIdx, N) + 1}/{N}</option>)}
          </select>
          <button type="button" onClick={onClose} aria-label="Fermer l’assistant" style={{ width: 32, height: 32, border: 'none', borderRadius: 8, background: '#EDE7DE', cursor: 'pointer', fontSize: 14 }}>✕</button>
        </header>

        <div className="crm-af-corps" style={{ display: 'flex', flex: '1 1 auto', minHeight: 0 }}>
          <div ref={friseRef} className="crm-af-frise" style={{ width: 360, flex: '0 0 auto', boxSizing: 'border-box', background: '#FBF9F5', borderRight: `1px solid ${LIGNE}`, overflowY: 'auto', display: 'flex', flexDirection: 'column' }}>
            {!c && <ol aria-label="Étapes du dossier" style={{ listStyle: 'none', margin: 0, padding: '16px 12px', display: 'flex', flexDirection: 'column', gap: 2 }}>{PAS.map((_, n) => pas(n))}</ol>}
            {c && (<>
              <div style={{ display: 'flex', alignItems: 'center', gap: 9, padding: '12px 14px 8px', borderBottom: `1px solid ${LIGNE}` }}>
                <span style={{ ...surtitre, fontSize: 10.5, flex: 1 }} title="Chaque étape et ses documents, à leur date ; un clic affiche l’étape">Le dossier, date par date</span>
                {([['f', 'fait'], ['c', 'maintenant'], ['s', 'si coché']] as [Ton, string][]).map(([k, l]) => (
                  <span key={k} style={{ display: 'inline-flex', alignItems: 'center', gap: 4, fontSize: 10.5, color: SEC }}>
                    <span style={{ width: 7, height: 7, borderRadius: '50%', boxSizing: 'border-box', background: TONS[k].point, border: `1.5px ${k === 's' ? 'dashed' : 'solid'} ${TONS[k].pointBord}` }} />{l}</span>
                ))}
              </div>
              <ol aria-label="Frise datée du dossier et de ses documents" style={{ listStyle: 'none', margin: 0, padding: '6px 8px 18px 4px', display: 'flex', flexDirection: 'column' }}>
                {(() => {
                  let avant = true; let precedente = ''
                  return frise.map((l, k) => {
                    if (l.t === 'auj') avant = false
                    const d = l.t === 'auj' ? jm(auj) : (l.t === 'etape' || l.t === 'doc' || l.t === 'fin') && l.date ? jm(l.date) : ''
                    const montrer = l.t !== 'doc' || d !== precedente
                    if (d) precedente = d
                    if (l.t === 'mois') precedente = ''
                    return ligneFrise(l, k, avant, montrer)
                  })
                })()}
              </ol>
              {zoneSensible('crm-af-zs-frise')}
            </>)}
          </div>
          <ol ref={rail} aria-label="Étapes du dossier" className="crm-af-rail" style={{ listStyle: 'none', margin: 0, padding: '16px 12px', width: 250, flex: '0 0 auto', boxSizing: 'border-box', background: '#FBF9F5', borderRight: `1px solid ${LIGNE}`, display: 'flex', flexDirection: 'column', gap: 2, overflowY: 'auto' }}>
            {PAS.map((_, n) => pas(n))}
          </ol>

          <section className="crm-af-centre" style={{ flex: '1 1 auto', minWidth: 0, padding: '22px 26px', display: 'flex', flexDirection: 'column', gap: 16, overflowY: 'auto', boxSizing: 'border-box' }}>
            {!c && <div style={{ fontSize: 13, color: MUT, padding: '18px 0' }}>Aucun candidat choisi.</div>}

            {c && vue === 0 && (<>
              {tete(0, 'DIP et ses annexes', etat(!!docs.dip, docs.dip ? `DIP généré le ${dateGen(docs.dip)}` : 'Le DIP n’est pas encore généré'))}
              <DocumentsGeneres prospect={c.name} lieu={lieuDuNomDoc(null, c.zone)} templates={templates} codes={['dip']} titre="Généré" maj={suivi}
                onMettreAJour={verrou ? undefined : () => onGenerer({ code: 'dip', cand: c.name, etape: etapeDip, express: true })}
                onTraduire={verrou || !suivi ? undefined : () => onGenerer({ code: 'dip', cand: c.name, etape: etapeDip, express: true, traductionSeule: true })} />
              <div style={surtitre} title="Les conditions du réseau, adaptées pour son emplacement quand il le faut (Légal → Contrats → Conditions du contrat)">Variables générales</div>
              <div style={{ border: `1px solid ${LIGNE}`, borderRadius: 12, overflow: 'hidden' }}>
                {conditions.map((x, n) => (
                  <button key={x.k} type="button" className="crm-ac-cond" disabled={!onConditions || x.src === 'Cockpit'}
                    onClick={() => onConditions?.(x.k, x.src === '📍 lieu' && c.oppId ? `opp:${c.oppId}` : 'reseau')}
                    title={x.src === 'Cockpit' ? 'Boutiques actives du Cockpit' : onConditions ? (x.val ? 'Modifier dans Légal → Contrats → Conditions du contrat' : 'À fixer dans Légal → Contrats → Conditions du contrat') : undefined}
                    style={{ display: 'flex', gap: 10, alignItems: 'baseline', width: '100%', textAlign: 'left', padding: '7px 12px', border: 'none', borderTop: n ? `1px solid ${LIGNE}` : 'none', background: '#fff', fontSize: 12.5, fontFamily: FONT, cursor: onConditions && x.src !== 'Cockpit' ? 'pointer' : 'default' }}>
                    <span style={{ flex: '1 1 auto', minWidth: 0, color: SEC }}>{x.label}</span>
                    <span style={{ width: 340, flex: '0 0 auto', color: x.val ? '#1C1A17' : ACCENT, fontWeight: x.val ? 400 : 400 }}>{x.val || 'À fixer →'}</span>
                    <span style={{ width: 70, flex: '0 0 auto', fontSize: 11, fontWeight: 400, color: x.src === '📍 lieu' ? ACCENT : x.src === 'à fixer' ? AMBRE : MUT, textAlign: 'right' }}>{x.src}</span>
                  </button>
                ))}
              </div>
              {verrou && <div style={{ marginTop: 12, fontSize: 12.5, lineHeight: 1.5, color: '#9B2C2C', fontWeight: 400, background: '#FCEBEC', border: '1px solid rgba(155,44,44,.25)', borderRadius: 8, padding: '8px 12px' }}>🔒 {texteVerrouDip(verrou)}</div>}
              {pied(<button type="button" disabled={!dip || !!verrou} style={btn(true, !!dip && !verrou)} title={verrou ? texteVerrouDip(verrou) : dip ? '' : 'Modèle « DIP » introuvable (Paramètres → Documents)'}
                onClick={() => { if (!verrou) onGenerer({ code: 'dip', cand: c.name, etape: etapeDip }) }}>
                {verrou ? '🔒 DIP remis' : `${docs.dip ? 'Régénérer' : 'Générer'} le DIP${nbAnnexes ? ` et ses ${nbAnnexes} annexes` : ''} →`}</button>)}
            </>)}

            {c && vue === 1 && (<>
              {tete(1, 'Remise du DIP et DocuSign', etat(!!remise, remise ? `DIP remis le ${jourLong(remise)}` : 'Date de remise du DIP à enregistrer'))}
              <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(230px, 1fr))', gap: 12 }}>
                <div style={carte}>
                  <div style={{ fontSize: 12, color: MUT, marginBottom: 6 }}>Numéro du DIP</div>
                  <div style={{ fontSize: 14, fontWeight: 400 }}>{!vide(vals.dip_numero) ? vals.dip_numero : <span style={{ color: AMBRE }}>donné à la génération du DIP</span>}</div>
                </div>
                <div style={carte}>
                  <div style={{ fontSize: 12, color: MUT, marginBottom: 6 }} title="Date de l’accusé de réception (annexe 13) : les 31 jours partent d’elle, le contrat la cite (article 28)">Date de remise du DIP</div>
                  <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                    <input type="date" value={dateSaisie} onChange={(e) => setDateSaisie(e.target.value)} style={input} aria-label="Date de remise du DIP" />
                    <button type="button" onClick={() => void enregistrerRemise()} disabled={!dateSaisie || busy} style={btn(false, !!dateSaisie && !busy)}>{busy ? '…' : 'Enregistrer'}</button>
                  </div>
                  {dipRemis && <div style={{ fontSize: 12, color: MUT, marginTop: 6 }}>Étape « {stages[dipIdx]?.name} » validée le {court(dipRemis)}</div>}
                  {msg && <div style={{ fontSize: 12, marginTop: 6, color: msg.startsWith('✓') ? VERT : ACCENT }}>{msg}</div>}
                </div>
                <div style={carte}>
                  <div style={{ fontSize: 12, color: MUT, marginBottom: 6 }} title="Le dossier entier en un PDF plat (DIP et annexes) : c'est lui qu'on charge dans DocuSign">PDF du DIP pour DocuSign</div>
                  {dossierDip
                    ? <div style={{ fontSize: 13, color: '#1C1A17' }}>DIP + {dossierDip.annexes.length} annexes · {court(deIso(dossierDip.principal.createdAt))}</div>
                    : <div style={{ fontSize: 13, color: AMBRE }}>Le DIP n’est pas encore généré (étape 1)</div>}
                  {!pcs['dip-docusign'] && remise && <div style={{ fontSize: 12, color: AMBRE, marginTop: 3 }}>Signature DocuSign au plus tard le {court(new Date(remise.getFullYear(), remise.getMonth(), remise.getDate() + 3))}</div>}
                  <button type="button" disabled={!dossierDip || depot?.cle === 'pdf'} onClick={() => void pdfDip()} style={{ ...btn(true, !!dossierDip && depot?.cle !== 'pdf'), marginTop: 8, padding: '6px 11px', fontSize: 12 }}>
                    {depot?.cle === 'pdf' && !depot.msg ? 'PDF…' : '⬇ Télécharger le PDF'}</button>
                  {dossierDip && !verrou && (
                    <button type="button" onClick={() => onGenerer({ code: 'dip', cand: c.name, etape: etapeDip, express: true })} style={{ ...btn(false, true), marginTop: 8, marginLeft: 6, padding: '6px 11px', fontSize: 12 }}
                      title="La fiche a changé (date de naissance, adresse…) : régénérer le DIP et ses annexes avec elle, puis télécharger le PDF — possible tant que le DIP signé (DocuSign) n’est pas déposé">↻ Mettre à jour</button>
                  )}
                  {depot?.cle === 'pdf' && depot.msg && <div style={{ fontSize: 12, color: ACCENT, marginTop: 6 }}>⚠ PDF impossible : {depot.msg}</div>}
                </div>
                {(() => {
                  // DIP signé (DocuSign) : la date de signature RÉELLE se saisit avec le fichier — les 31 jours partent d'elle.
                  const p = pcs['dip-docusign']
                  const dd = deIso(dateDs)
                  const enCours = depot?.cle === 'dip-docusign' && !depot.msg
                  return (
                    <div style={carte}>
                      <div style={{ fontSize: 12, color: MUT, marginBottom: 6 }} title="Le PDF signé téléchargé de DocuSign : il est renommé « candidat n° du DIP - DocuSign.pdf » et classé dans ses documents. Une fois déposé, le DIP ne se régénère plus.">DIP signé (DocuSign)</div>
                      {p
                        ? <div style={{ fontSize: 13, fontWeight: 400, color: VERT, overflowWrap: 'anywhere' }}>✓ <a href={p.url} target="_blank" rel="noreferrer" style={{ color: VERT }}>{p.nom}</a> · {court(deIso(p.le))}</div>
                        : <div style={{ fontSize: 13, color: MUT }}>Pas encore déposé</div>}
                      <label style={{ display: 'flex', flexDirection: 'column', gap: 4, fontSize: 12, color: SEC, marginTop: 8 }} title={`Le jour où le candidat a signé le DIP dans DocuSign : les ${DELAI_DIP_JOURS} jours avant le contrat partent de cette date`}>
                        Date de signature réelle du DIP
                        <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                          <input type="date" value={dateDs} max={iso(new Date())} onChange={(e) => setDateDs(e.target.value)} style={input} aria-label="Date de signature réelle du DIP (DocuSign)" />
                          {p && <button type="button" onClick={() => void corrigerDateDs()} disabled={!dateDs || busy} style={btn(false, !!dateDs && !busy)}>{busy ? '…' : 'Enregistrer'}</button>}
                        </div>
                      </label>
                      {dd && <div style={{ fontSize: 12, color: MUT, marginTop: 4 }}>{DELAI_DIP_JOURS} jours → contrat possible dès le {court(finDelaiDip(dd))}</div>}
                      <label style={{ ...btn(false, !enCours && !!dateDs), display: 'inline-block', marginTop: 8, padding: '6px 11px', fontSize: 12 }}>
                        {enCours ? 'Dépôt…' : p ? '↻ Remplacer' : '⬆ Déposer le fichier'}
                        <input type="file" accept="application/pdf,.pdf" style={{ display: 'none' }} disabled={enCours || !dateDs}
                          onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; void deposerDocusign(f) }} />
                      </label>
                      {depot?.cle === 'dip-docusign' && depot.msg && <div style={{ fontSize: 12, color: ACCENT, marginTop: 6 }}>⚠ {depot.msg}</div>}
                      {msgDs && <div style={{ fontSize: 12, marginTop: 6, color: msgDs.startsWith('✓') ? VERT : ACCENT }}>{msgDs}</div>}
                    </div>
                  )
                })()}
                {depotCarte({ cle: "dip-remise", titre: "Confirmation de remise (scan)", accept: "application/pdf,.pdf,image/jpeg,image/png", aide: "Le scan de l'accusé de réception signé (annexe 13) : PDF, JPG ou PNG" })}
              </div>
            </>)}

            {c && vue === 2 && (<>
              {tete(2, `Délai de ${DELAI_DIP_JOURS} jours`, !remise ? etat(false, 'Le délai part de la remise du DIP : enregistrez d’abord sa date (étape 2)')
                : etat(delaiPasse, delaiPasse ? `Signature possible depuis le ${jourLong(fin!)}` : `Signature possible à partir du ${jourLong(fin!)}`))}
              {remise && fin && (() => {
                const total = DELAI_DIP_JOURS
                const ecoules = Math.max(0, Math.min(total, ecart(remise, auj)))
                return (
                  <div style={carte}>
                    <div style={{ display: 'flex', justifyContent: 'space-between', fontSize: 12.5, color: MUT, marginBottom: 8 }}>
                      <span>Remis le {court(remise)}</span>
                      <span style={{ fontWeight: 400, color: delaiPasse ? VERT : AMBRE }}>{delaiPasse ? '✓ délai écoulé' : `J-${ecart(auj, fin)}`}</span>
                      <span>Fin le {court(fin)}</span>
                    </div>
                    <div style={{ height: 10, background: '#EDE7DE', borderRadius: 6, overflow: 'hidden' }}>
                      <div style={{ width: `${(ecoules / total) * 100}%`, height: '100%', background: delaiPasse ? VERT : AMBRE, borderRadius: 6 }} />
                    </div>
                    <div style={{ fontSize: 12, color: MUT, marginTop: 8 }} title="Article X.27 du Code de droit économique : un mois au moins entre la remise du DIP et la conclusion du contrat">{ecoules} / {total} jours</div>
                  </div>
                )
              })()}
              {/* Relecture et adaptation du DIP (client, 25 nov. 2026 : « regénérer le DIP complet, à mettre dans son dossier en
                  période 3 — période de relecture et d'adaptation du DIP —, avec les annexes ; standardiser la procédure ») :
                  1. le complément signé (avant / après) qui formalise les adaptations, 2. le DIP adapté et toutes ses annexes,
                  aux textes d'aujourd'hui (le verrou ne joue pas, la date de remise et les 31 jours restent), 3. le dossier. */}
              {(() => {
                const ctrSigne = !!pcs['contrat-docusign']
                const raison = !verrou ? 'Le DIP n’est pas encore remis : il se génère à l’étape 1.' : ctrSigne ? 'Le contrat signé est déposé : le DIP ne s’adapte plus (avenant au contrat, étape 5).' : ''
                return (<>
                  <div style={surtitre} title="Pendant le délai : le candidat relit le DIP ; les adaptations convenues sont formalisées dans un complément au DIP signé par les parties (chaque adaptation, avant / après), puis le DIP est régénéré avec ses annexes. Ni la date de remise ni le délai de 31 jours ne changent.">Relecture et adaptation du DIP</div>
                  <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(240px, 1fr))', gap: 12 }}>
                    {depotCarte({ cle: "dip-complement", titre: "1 · Complément au DIP (adaptations, signé)", accept: "application/pdf,.pdf", aide: "Le complément signé par les parties (chaque adaptation, avant / après) — PDF" })}
                    <div style={carte}>
                      <div style={{ fontSize: 12, color: MUT, marginBottom: 6 }} title="Le DIP et toutes ses annexes, aux textes d’aujourd’hui, avec la mention « Version adaptée » sur la page de garde et en tête du DIP">2 · DIP adapté et ses annexes</div>
                      <div style={{ fontSize: 13, color: raison ? MUT : '#1C1A17' }}>{raison || (docs.dip ? `Dernière version générée le ${dateGen(docs.dip)}` : '—')}</div>
                      <button type="button" disabled={!!raison} title={raison || undefined}
                        onClick={() => { if (!raison) onGenerer({ code: 'dip', cand: c.name, etape: etapeDip, revision: true }) }}
                        style={{ ...btn(!raison, !raison), marginTop: 8, padding: '6px 11px', fontSize: 12 }}>↻ Générer le DIP adapté</button>
                    </div>
                  </div>
                  <DocumentsGeneres prospect={c.name} lieu={lieuDuNomDoc(null, c.zone)} templates={templates} codes={['dip']} titre="3 · Le dossier du candidat" maj={suivi} />
                </>)
              })()}
            </>)}

            {c && vue === 3 && (() => {
              // la chaîne des contrats : ce qui part avec le contrat pour CE dossier, dans son ordre
              const liste: [string, string | undefined, boolean][] = [['Contrat de franchise', docs.contrat, true],
                ...avecApplic.map((m): [string, string | undefined, boolean] => { const t = templates.find((x) => x.code === m.code && x.active !== false); return [nomMaillon(m.code, t), dateDocCode(m.code), !!t] })]
              const avec = avecApplic.map((m) => m.code)
              return (<>
                {tete(3, 'Contrat de franchise', delaiPasse
                  ? <div style={{ fontSize: 13, color: VERT, fontWeight: 400 }}>✓ {DELAI_DIP_JOURS} jours écoulés depuis le DIP ({jm(fin)})</div>
                  : <div style={{ fontSize: 13, color: ACCENT }}>⚠ {remise ? `Délai de ${DELAI_DIP_JOURS} jours en cours : le contrat ne peut pas être conclu avant le ${jourLong(fin!)}.` : 'La date de remise du DIP n’est pas enregistrée (étape 2).'}</div>)}

                <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap' }}>
                  <span style={{ fontSize: 13, fontWeight: 400 }} title="L’en-tête et l’article 20 du contrat changent selon que la société est en formation ou déjà constituée">La société du franchisé</span>
                  <div role="radiogroup" aria-label="La société du franchisé" style={{ display: 'inline-flex', background: '#EDE7DE', borderRadius: 8, padding: 3, gap: 2 }}>
                    {(['en formation', 'constituée'] as const).map((s) => (
                      <button key={s} type="button" role="radio" aria-checked={statut === s} onClick={() => { if (statut !== s) void retenir({ franchise_statut: s }, `Société ${s}`) }}
                        style={{ border: 'none', borderRadius: 7, padding: '5px 12px', fontSize: 13, fontFamily: FONT, cursor: 'pointer', background: statut === s ? '#fff' : 'transparent', fontWeight: statut === s ? 400 : 400, color: '#1C1A17' }}>
                        {s === 'en formation' ? 'En formation' : 'Constituée'}</button>
                    ))}
                  </div>
                  {etatSaisie && <span style={{ fontSize: 12, color: etatSaisie.startsWith('⚠') ? ACCENT : etatSaisie === '…' ? MUT : VERT }}>{etatSaisie}</span>}
                </div>
                <div className="crm-af-champs" style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: 10 }}>
                  {SOCIETE.filter((x) => !x.constituee || statut === 'constituée').map(champ)}
                </div>

                <div style={{ ...carte, borderColor: associeOui ? 'rgba(141,29,44,.35)' : LIGNE, display: 'flex', flexDirection: 'column', gap: 12 }}>
                  <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
                    <span style={{ flex: '1 1 auto', minWidth: 0 }}>
                      <span style={{ display: 'block', fontSize: 13, fontWeight: 400 }} title="Un associé de la société s’engage personnellement aux côtés du franchisé (solidarité, art. 21) : le contrat d’associé est généré avec le contrat">Contrat d’associé</span>
                      <span style={{ display: 'block', fontSize: 12.5, color: associeOui ? ACCENT : MUT }}>{associeOui ? 'Oui' : 'Non'}</span>
                      {associeOui && !contratAssocie && <span style={{ display: 'block', fontSize: 12, color: ACCENT, marginTop: 2 }}>⚠ Modèle « Contrat d’associé » introuvable (Paramètres → Documents)</span>}
                    </span>
                    {interrupteur(associeOui, 'associe_contrat', 'Contrat d’associé')}
                  </div>
                  {associeOui && <div className="crm-af-champs" style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: 10 }}>{ASSOCIE.map(champ)}</div>}
                </div>

                <div style={{ ...carte, borderColor: pret ? 'rgba(141,29,44,.35)' : LIGNE, display: 'flex', flexDirection: 'column', gap: 12 }}>
                  <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
                    <span style={{ flex: '1 1 auto', minWidth: 0 }}>
                      <span style={{ display: 'block', fontSize: 13, fontWeight: 400 }} title="La marque prête à la société du franchisé : la convention de prêt et le pacte d’actionnaires sont générés avec le contrat">Prêt de la marque</span>
                      <span style={{ display: 'block', fontSize: 12.5, color: pret ? ACCENT : MUT }}>{pret ? 'Oui · convention de prêt et pacte d’actionnaires' : 'Non'}</span>
                      {pret && (!convention || !pacte) && <span style={{ display: 'block', fontSize: 12, color: ACCENT, marginTop: 2 }}>⚠ Modèle introuvable : {[!convention && 'convention de prêt', !pacte && 'pacte d’actionnaires'].filter(Boolean).join(', ')} (Paramètres → Documents)</span>}
                    </span>
                    {interrupteur(pret, 'pacte_pret', 'Prêt de la marque')}
                  </div>
                  {pret && <div className="crm-af-champs" style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(200px, 1fr))', gap: 10 }}>{PRET.map(champ)}</div>}
                </div>

                <div style={surtitre}>Documents</div>
                <div style={{ border: `1px solid ${LIGNE}`, borderRadius: 12, overflow: 'hidden' }}>
                  {liste.map(([n, d, existe], k) => (
                    <div key={n} style={{ display: 'flex', gap: 10, alignItems: 'center', padding: '8px 12px', borderTop: k ? `1px solid ${LIGNE}` : 'none', fontSize: 13 }}>
                      <span style={{ flex: '1 1 auto', minWidth: 0 }}>{n}</span>
                      <span style={{ width: 130, flex: '0 0 auto', textAlign: 'right', fontWeight: 400, color: !existe ? ACCENT : d ? VERT : AMBRE }}>{!existe ? '⚠ modèle absent' : d ? `✓ ${dateGen(d)}` : 'à générer'}</span>
                    </div>
                  ))}
                  {autresEtapes.map(({ m, etape }) => {
                    const d = dateDocCode(m.code)
                    return (
                      <div key={m.code} style={{ display: 'flex', gap: 10, alignItems: 'center', padding: '8px 12px', borderTop: `1px solid ${LIGNE}`, fontSize: 13, color: SEC }}
                        title="Chaîne des contrats (Registre légal) : il se génère à cette étape, depuis la fiche">
                        <span style={{ flex: '1 1 auto', minWidth: 0 }}>{nomMaillon(m.code, templates.find((x) => x.code === m.code))}</span>
                        <span style={{ width: 200, flex: '0 0 auto', textAlign: 'right', fontWeight: 400, color: d ? VERT : MUT }}>{d ? `✓ ${dateGen(d)}` : `à l’étape « ${etape} »`}</span>
                      </div>
                    )
                  })}
                </div>
                <DocumentsGeneres prospect={c.name} lieu={lieuDuNomDoc(null, c.zone)} templates={templates} codes={['dip-annexe-7', ...avecContrat.map((m) => m.code), ...autresEtapes.map((x) => x.m.code)]} titre="Générés" maj={suivi} />
                {pied(<button type="button" disabled={!delaiPasse} style={btn(true, delaiPasse)}
                  title={delaiPasse ? 'La fenêtre Générer reprend les données saisies ici ; les autres variables (fiduciaire, apport…) s’y complètent' : `Le délai de ${DELAI_DIP_JOURS} jours n’est pas écoulé`}
                  onClick={() => onGenerer({ code: 'dip-annexe-7', cand: c.name, etape: etapeSig, avec, ...(pret ? { initiales: { pacte_pret: 'oui' } } : {}) })}>
                  {docs.contrat ? 'Régénérer' : 'Générer'} {liste.length > 1 ? `les ${liste.length} documents` : 'le contrat'} →</button>)}
              </>)
            })()}

            {c && vue === 4 && (<>
              {tete(4, 'Signature du contrat', etat(estSigne, estSigne ? `Contrat signé${signeLe ? ` le ${jourLong(signeLe)}` : ''}` : aContrat ? 'Contrat généré, à faire signer' : 'Le contrat n’est pas encore généré (étape 4)'))}
              <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(260px, 1fr))', gap: 12 }}>
                {depotCarte({ cle: "contrat-docusign", titre: "Contrat signé (DocuSign)", accept: "application/pdf,.pdf", aide: "Le contrat signé téléchargé de DocuSign : renommé « candidat n° du DIP - Contrat - DocuSign.pdf » (le PDF du contrat à charger dans DocuSign : étape 4, « ⬇ PDF »)" })}
                <div style={carte}>
                  <div style={{ fontSize: 12, color: MUT, marginBottom: 6 }}>Contrat signé</div>
                  {etapeSignee
                    ? <div style={{ fontSize: 13, fontWeight: 400, color: VERT }}>✓ {sigIdx >= 0 ? `« ${stages[sigIdx].name} » validée` : 'Parcours abouti'}{signeLe ? ` le ${court(signeLe)}` : ''}</div>
                    : ctrDepose
                      ? <div style={{ fontSize: 13, color: VERT }}>✓ Contrat signé déposé le {court(deIso(ctrDepose.le))}{sigIdx >= 0 ? <span style={{ display: 'block', color: MUT, marginTop: 2 }}>Étape « {stages[sigIdx].name} » encore à valider sur la fiche</span> : null}</div>
                      : <div style={{ fontSize: 13, color: MUT }}>{sigIdx >= 0 ? `Étape « ${stages[sigIdx].name} » à valider` : 'Aucune étape « Signature » dans le parcours'}</div>}
                  {!etapeSignee && !basculeSuivi && <button type="button" onClick={() => { if (fiche && onFiche) onFiche(); else if (sel) onOuvrir(sel.idx) }} style={{ ...btn(false), marginTop: 8, padding: '6px 11px', fontSize: 12 }} title="Une fois le contrat signé, validez l’étape sur la fiche : le countdown d’ouverture se crée">Valider sur la fiche ↗</button>}
                </div>
                {/* Basculé : où en est le passage de relais (le geste lui-même est en bas, « Envoyer au Suivi franchisé »). */}
                {basculeSuivi && (
                  <div style={carte}>
                    <div style={{ fontSize: 12, color: MUT, marginBottom: 6 }} title="Après la signature, le dossier se suit jusqu’à l’ouverture dans le Suivi franchisé du cockpit (countdown, application, formation)">Suivi franchisé</div>
                    {c.suiviFranchiseLe
                      ? <div style={{ fontSize: 13, color: VERT }}>✓ Passé le {court(deIso(c.suiviFranchiseLe))}</div>
                      : sf?.enCours ? <div style={{ fontSize: 13, color: MUT }}>Envoi au Suivi franchisé…</div>
                      : <div style={{ fontSize: 13, color: sf?.erreur ? ACCENT : MUT }}>{sf?.erreur ? `Pas encore dans le Suivi franchisé · ${sf.erreur}` : 'Pas encore dans le Suivi franchisé'}</div>}
                  </div>
                )}
              </div>
              <div style={{ ...carte, display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap' }}>
                <span style={{ flex: '1 1 auto', minWidth: 0 }}>
                  <span style={{ display: 'block', fontSize: 13, fontWeight: 400 }}>Avenants</span>
                  <span style={{ display: 'block', fontSize: 12.5, color: MUT }}>{docs.avenants ? `${docs.avenants} avenant${docs.avenants > 1 ? 's' : ''} — le dernier le ${dateGen(docs.avenantLe)}` : 'Aucun'}</span>
                </span>
                <button type="button" disabled={!aContrat} style={btn(false, aContrat)} title={aContrat ? 'Modifier un ou plusieurs articles du contrat' : 'Pas encore de contrat pour ce candidat'}
                  onClick={() => onAvenant(c.name)}>＋ Nouvel avenant</button>
              </div>
              <DocumentsGeneres prospect={c.name} lieu={lieuDuNomDoc(null, c.zone)} templates={templates} codes={['avenant-contrat']} titre="Avenants générés" maj={suivi} />
              {basculeSuivi
                ? pied(c.suiviFranchiseLe ? <>
                    <span style={{ fontSize: 13, color: VERT }}>✓ Le contrat est signé</span>
                    <button type="button" onClick={() => sf?.onOuvrir()} disabled={!sf} style={btn(false, !!sf)} title="Countdown, application, formation et ouverture : dans le Suivi franchisé du cockpit (nouvel onglet)">Ouvrir dans le Suivi franchisé ↗</button>
                  </> : null)
                : pied(<button type="button" onClick={() => setEtape(5)} style={btn(true)}>Countdown et PIN →</button>)}
            </>)}

            {c && vue === 5 && (() => {
              const ouv = deIso(cdn?.ouverture)
              const pts = (proj?.points ?? []).filter((p) => p.statut !== 'done' && p.date && p.type !== 'J').sort((a, b) => (a.date! < b.date! ? -1 : a.date! > b.date! ? 1 : 0)).slice(0, 4)
              const pin = proj?.pin ? `${proj.pin.slice(0, 3)} ${proj.pin.slice(3)}` : '—'
              const canaux = [parMail && 'e-mail', parSms && 'SMS'].filter(Boolean) as string[]
              return (<>
                {tete(5, 'Countdown et accès à l’app', !cdn
                  ? etat(false, estSigne ? 'Pas encore de countdown pour ce dossier' : 'Le countdown se crée à la signature du contrat')
                  : etat(!!cdn.ouverture && !!cdn.accesEnvoye, !cdn.ouverture ? 'Date d’ouverture à poser' : !cdn.accesEnvoye ? 'Accès à l’app pas encore envoyé' : `Accès envoyé le ${court(deIso(cdn.accesEnvoye))} · ${cdn.appareils ? `${cdn.appareils} appareil${cdn.appareils > 1 ? 's' : ''} connecté${cdn.appareils > 1 ? 's' : ''}` : 'app pas encore ouverte'}`))}
                {!cdn && (
                  <div style={{ ...carte, display: 'flex', alignItems: 'flex-end', gap: 12, flexWrap: 'wrap' }}>
                    <label style={{ display: 'flex', flexDirection: 'column', gap: 5, fontSize: 12.5, color: SEC }}>Ouverture prévue
                      <input type="date" value={ouverture} onChange={(e) => setOuverture(e.target.value)} style={input} />
                    </label>
                    <button type="button" onClick={() => void creer()} disabled={!estSigne || !!busyCdn} style={btn(true, estSigne && !busyCdn)}
                      title={estSigne ? 'Depuis le modèle (Suivi Candidat Franchisé → Countdown → Modèle par défaut) : le code PIN de l’application est créé avec lui' : 'Le contrat n’est pas encore signé : déposez le contrat signé (DocuSign) à l’étape 5, ou validez l’étape sur la fiche'}>{busyCdn === 'creer' ? '…' : 'Créer le countdown et l’application'}</button>
                  </div>
                )}
                {cdn && (<>
                  <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(260px, 1fr))', gap: 12 }}>
                    <div style={{ ...carte, display: 'flex', flexDirection: 'column', gap: 10 }}>
                      <span style={surtitre}>1 · Date d’ouverture</span>
                      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                        <input type="date" value={ouverture} onChange={(e) => setOuverture(e.target.value)} style={input} aria-label="Ouverture prévue" />
                        <button type="button" onClick={() => void dater()} disabled={ouverture === (cdn.ouverture ?? '') || !!busyCdn} style={btn(false, ouverture !== (cdn.ouverture ?? '') && !busyCdn)}>{busyCdn === 'dater' ? '…' : 'Enregistrer'}</button>
                      </div>
                      <span style={{ fontSize: 13 }}>{ouv ? `${ecart(auj, ouv) >= 0 ? `J-${ecart(auj, ouv)}` : `ouvert depuis ${-ecart(auj, ouv)} j`} · ${cdn.total - cdn.adater} points datés sur ${cdn.total}` : `${cdn.total} points, datés dès que l’ouverture est posée`}</span>
                      {cdn.retard > 0 && <span style={{ fontSize: 12.5, color: '#9B2C2C', fontWeight: 400 }}>{cdn.retard} point{cdn.retard > 1 ? 's' : ''} en retard</span>}
                    </div>
                    <div style={{ ...carte, display: 'flex', flexDirection: 'column', gap: 8 }}>
                      <span style={surtitre} title="Une seule adresse pour tous les franchisés : c’est le code PIN qui ouvre ce dossier">2 · Code PIN du dossier</span>
                      <span style={{ fontSize: 30, fontWeight: 700, letterSpacing: '.14em', fontVariantNumeric: 'tabular-nums' }}>{pin}</span>
                      <span style={{ fontSize: 12.5, color: SEC, wordBreak: 'break-all' }}>{proj?.appUrl ?? '…'} · {proj ? (proj.acces.length ? `${proj.acces.length} appareil${proj.acces.length > 1 ? 's' : ''} connecté${proj.acces.length > 1 ? 's' : ''}` : 'aucun appareil connecté') : ''}</span>
                      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                        <button type="button" disabled={!proj?.pin} onClick={() => proj && copier(`${proj.appUrl} · PIN ${proj.pin}`, 'Adresse et PIN copiés')} style={{ ...btn(false, !!proj?.pin), padding: '6px 11px', fontSize: 12.5 }}>⧉ Copier</button>
                        <button type="button" disabled={!proj || !!busyCdn} onClick={() => void nouveauPin()} style={{ ...btn(false, !!proj && !busyCdn), padding: '6px 11px', fontSize: 12.5 }} title="L’ancien PIN ne marchera plus, les appareils connectés sont déconnectés">↻ Nouveau PIN</button>
                      </div>
                    </div>
                  </div>

                  <div style={{ ...carte, display: 'flex', flexDirection: 'column', gap: 10 }}>
                    <span style={surtitre}>3 · Envoyer l’accès au franchisé</span>
                    <div style={{ display: 'flex', gap: 18, flexWrap: 'wrap' }}>
                      <label style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 13, cursor: mailOk ? 'pointer' : 'default', color: mailOk ? '#1C1A17' : MUT }}>
                        <input type="checkbox" checked={parMail && mailOk} disabled={!mailOk} onChange={(e) => setParMail(e.target.checked)} style={{ width: 16, height: 16, accentColor: ACCENT }} />
                        E-mail · {proj?.envoi?.email || c.email || 'pas d’adresse sur la fiche'}
                      </label>
                      <label style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 13, cursor: smsOk ? 'pointer' : 'default', color: smsOk ? '#1C1A17' : MUT }}>
                        <input type="checkbox" checked={parSms && smsOk} disabled={!smsOk} onChange={(e) => setParSms(e.target.checked)} style={{ width: 16, height: 16, accentColor: ACCENT }} />
                        SMS · {tel ? (smsOk ? tel : `${tel} (fixe)`) : 'pas de numéro sur la fiche'}
                      </label>
                    </div>
                    {proj?.envoi && (parMail || parSms) && (
                      <div style={{ background: '#FBF9F5', borderRadius: 10, padding: '10px 12px', fontSize: 13, lineHeight: 1.5, display: 'flex', flexDirection: 'column', gap: 6 }}>
                        {parSms && smsOk && <span><b style={{ fontWeight: 400 }}>SMS</b> · {proj.envoi.sms}</span>}
                        {parMail && mailOk && <span><b style={{ fontWeight: 400 }}>E-mail</b> · {proj.envoi.objet}</span>}
                      </div>
                    )}
                    {cdn.accesEnvoye && <span style={{ fontSize: 12.5, color: VERT }}>✓ Déjà envoyé le {court(deIso(cdn.accesEnvoye))}</span>}
                  </div>

                  {pts.length > 0 && (<>
                    <div style={surtitre}>Les prochains points du countdown</div>
                    <div style={{ border: `1px solid ${LIGNE}`, borderRadius: 12, overflow: 'hidden' }}>
                      {pts.map((p, k) => {
                        const d = deIso(p.date)
                        return (
                          <div key={p.id} className="crm-af-point" style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '9px 14px', borderTop: k ? `1px solid ${LIGNE}` : 'none', fontSize: 13 }}>
                            <span style={{ width: 52, flex: '0 0 auto', color: SEC }}>{jm(d)}</span>
                            <span style={{ width: 56, flex: '0 0 auto', fontWeight: 400, color: d && d < auj ? '#9B2C2C' : '#1C1A17' }}>{d && ouv ? `J-${ecart(d, ouv)}` : ''}</span>
                            <span style={{ flex: '1 1 auto', minWidth: 0 }}>{p.titre}</span>
                            <span style={{ width: 96, flex: '0 0 auto', textAlign: 'center', borderRadius: 6, background: '#EDE7DE', fontSize: 11.5, padding: '3px 0' }}>{RESP[p.resp]}</span>
                          </div>
                        )
                      })}
                    </div>
                  </>)}
                </>)}
                {pied(<>
                  {cdn && onCountdown && <button type="button" onClick={() => onCountdown(cdn.id)} style={btn(false)}>Ouvrir le countdown ›</button>}
                  {cdn && <button type="button" onClick={() => void envoyerAcces()} disabled={!proj || !!busyCdn || !canaux.length} style={btn(true, !!proj && !busyCdn && !!canaux.length)}>
                    {busyCdn === 'acces' ? 'Envoi…' : canaux.length ? `Envoyer l’accès par ${canaux.join(' et ')}` : 'Choisir un canal'}</button>}
                </>)}
              </>)
            })()}
            {/* L'étape RÉELLE du parcours derrière la section affichée : ses gestes de fiche (cases, e-mail d'étape,
                questionnaires, documents, « Valider l'étape »). DIP + remise = l'étape DIP ; 31 jours = le Bail ;
                contrat + signature = la Signature ; puis une entrée par étape après la signature. */}
            {c && reelle != null && (
              <div style={{ borderTop: vue >= 6 ? 'none' : `1px solid ${LIGNE}`, paddingTop: vue >= 6 ? 0 : 16 }}>
                {!fiche ? <div style={{ fontSize: 13, color: MUT }}>Ouverture du dossier…</div> : (
                  <PanneauEtape c={c} stages={stages} i={reelle} a={fiche} contact={vue >= 6}
                    dedie={vue === 2 ? <PanneauBail c={c} />
                      : vue >= 6 && /\bformation\b/i.test(stages[reelle]?.name ?? '') ? <PanneauFormation nom={c.name} onFlash={onFlash} />
                      : vue >= 6 && /\bexamen\b|journ[ée]e test/i.test(stages[reelle]?.name ?? '') ? <PanneauExamen nom={c.name} onFlash={onFlash} />
                      : vue >= 6 && /^\s*ouverture\b/i.test(stages[reelle]?.name ?? '') ? <PanneauExamen nom={c.name} ouverture onFlash={onFlash} />
                      : undefined} />
                )}
              </div>
            )}
            {zoneSensible('crm-af-zs-centre')}
          </section>

        </div>
      </div>
    </div>
  )
}
