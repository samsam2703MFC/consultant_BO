import { useEffect, useMemo, useRef, useState } from 'react'
import FrDateInput from './FrDateInput'
import { choixDocValeur, deleteDocument, estPageGarde, listDocuments, rangAnnexe, saveDocument, urlPiece, lireEtudeCert, piecesDeLangue, lireDocValeurs, retenirDocValeurs, lireDocTermes, ecrireDocTermes, listZones, lireOpportunites, ecrireZone, lireBoutiquesReseau, listImplantations, preparerPdf, telechargerPdf, listFichiersProjet, lireLegalSuivi, lireReseau, lireGuideHtml, type Reseau, type BoutiquesReseau, type PieceLegale, type PieceLegaleCle, type ImplListItem, type DocItem, type DocTemplate, type DocTermes, type Opportunity, type ZoneCp, type ZoneLieu } from './api'
import { chargerCp, provinceDans, type TableCp } from './cpBelgique'
import { chargerTfbuddy, formationSansNl, useBudget, useReferentiel, useTfbuddy } from './tfbuddy'
import { libellesAnnexe8 } from './amenagement'
import { chargerContours, texteTerritoire, type Contour } from './contoursCp'
import { carteZoneHtml, centreDuCp, codesDuTexte, MARQUE_CARTE } from './carteZone'
import { annexeReseauHtml, dateAnnexe, MARQUE_RESEAU } from './reseau'
import { appliquerReseauDip, lireReseauDip, MARQUE_RESEAU_DIP, RESEAU_DIP_CLE } from './reseauDip'
import { chargerPhotosPresentation, couvertureHtml, MARQUE_COUV, MARQUE_PRESENTATION, photoCouverture, presentationHtml, type PhotoCouv, type PhotoPres } from './presentation'
import { KINDS } from './Emplacements'
import { autoValue, applyLayout, conditionsDe, corpsModele, defautDe, effectiveVars, expandDocCharts, langDocDe, libellesBudget, nomModele, nombreFr, poserTraductionsAmenagement, poserTraductionsBudget, rendreDoc, sanitizeDocHtml, type DocVar, type LangDoc } from './docmerge'
import { lireTraductions, traduireLot } from './langue'
import { TraductionsModele } from './Traductions'
import { FitPreview, printAsPdf, type ProspectLite } from './Documents'
import { GROUPES } from './ConditionsContrat'
import ZoneChalandise from './ZoneChalandise'
import VariablesAnnexe, { ANNEXE_VARS, CLES_ANNEXE } from './VariablesAnnexe'
import { avecLieu, lieuDuNomDoc } from './data'
import { avecMentionTraduction, nomTraduit } from './dipTraduction'
import { associeDe, civiliteDe, lireNationalite, lireSituation, naissanceDe, nationaliteDe, personne2De, situationDe, type Personne2 } from './etatCivil'
// L'état civil de la fiche (déplacé dans etatCivil.tsx) : les anciens imports restent valables.
export { associeDe, civiliteDe, naissanceDe } from './etatCivil'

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
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"
/** Les deux passes du DIP : attente au plus de 2 minutes que le dossier se relise dans la langue de la passe. */
const ATTENTE_MAX_MS = 120_000
const label: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5852', fontWeight: 400, marginBottom: 4 }
const input: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '13px', color: '#1C1A17', background: '#fff', border: '1px solid rgba(34,34,34,.14)', borderRadius: 8, padding: '8px 10px' }
const btn: React.CSSProperties = { background: '#EDE7DE', border: '1px solid transparent', color: '#1C1A17', borderRadius: 8, padding: '10px 16px', fontSize: '13px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }
const primary: React.CSSProperties = { background: ACCENT, color: '#fff', border: 'none', borderRadius: 8, padding: '11px 18px', fontSize: '13.5px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }

type VarDossier = DocVar & { docs: string[] }

/** Les conditions du contrat (client, 31 oct. 2026 : « elles doivent venir du référentiel ;
 *  si manquant on clique et on est redirigé vers le référentiel, même chose pour l'éditer ») :
 *  lues dans Légal → Contrats → Conditions du contrat, JAMAIS saisies ici. Le groupe
 *  « Le lieu » (territoire = la zone de chalandise, point de vente, CA) reste propre au
 *  dossier. */
/** Clé d'un lieu saisi (« Tubize — », « tubize ») et nom complet d'un emplacement : la lecture de `zoneKey` / `oppName` (App). */
const cleLieu = (z: string) => (z || '').trim().replace(/\s*[—–-]\s*$/, '').toLowerCase()
const nomOpp = (o: { city: string; spot: string }) => ((o.spot || '').trim() ? `${o.city} — ${o.spot}` : o.city).trim()
const CLES_DU_LIEU = new Set(['territoire', 'pdv_adresse', 'pdv_surface', 'pdv_surface_vente', 'ca_maturite'])
// Les variables de la marque (annexe 2) sont AUSSI dans les Conditions du contrat (même stockage) ; dans
// Générer elles restent celles de l'annexe (« ⚙ Variables de l'annexe »), jamais deux fois.
export const CLES_CONDITIONS = new Set(GROUPES.flatMap((g) => g.cles).filter((k) => !CLES_DU_LIEU.has(k) && !CLES_ANNEXE.has(k)))
/** Comptées par l'API (boutiques actives du Cockpit), la condition du réseau à défaut. */
export const CLES_COCKPIT: Record<string, 'pointsVente' | 'franchises'> = { reseau_points_vente: 'pointsVente', reseau_franchises: 'franchises' }
/** La deuxième personne du DIP (co-candidat) : ses champs n'existent que si elle est là. */
const PERSONNE_2 = ['civilite_2', 'nom_2', 'naissance_2', 'adresse_domicile_2', 'email_2', 'telephone_2']
const CIVILITES = ['Madame', 'Monsieur']
/** Ce que Générer renvoie sur la fiche quand elle ne l'avait pas. */
export type PatchFiche = { phone?: string; gender?: 'homme' | 'femme'; naissanceDate?: string; naissanceLieu?: string; adresse?: string; nationalite?: string; situationMatrimoniale?: string; personne2?: Personne2 }
/** L'inverse : « né le 2 octobre 1992 à Namur », « 02/10/1992 à Namur », « geboren op … te … » → date et lieu. */
export function lireNaissance(t: string): { date: string; lieu: string } | null {
  const m = /(\d{1,2}(?:er)?\s+[A-Za-zÀ-ÿ]+\.?\s+\d{4}|\d{1,2}[/.-]\d{1,2}[/.-]\d{4}|\d{4}-\d{2}-\d{2})(?:\s*,?\s+(?:à|a|te|in)\s+(.+))?\s*$/i.exec((t ?? '').trim())
  if (!m) return null
  const d = dateFr(m[1])
  if (!d || isNaN(d.getTime())) return null
  const iso = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
  return { date: iso, lieu: (m[2] ?? '').trim().replace(/[.;]+$/, '') }
}

/** Nom court d'un document du dossier : « DIP », « Annexe 7 ». */
export const nomCourt = (t: DocTemplate, principal: DocTemplate) =>
  t.id === principal.id ? (principal.code === 'dip' ? 'DIP' : principal.code === 'dip-annexe-7' ? 'Contrat' : 'Document')
    : estPageGarde(t) ? 'Page de garde' : t.annexeDe ? `Annexe ${t.annexeNo ?? '?'}` : t.code === 'contrat-associe' ? 'Contrat d’associé' : t.name

/** Une date écrite à la française (« 1er décembre 2025 », « 26 déc. 2025 »,
 *  « 26/12/2025 ») ; null si on ne la lit pas (« [-] »). */
const MOIS = ['janv', 'fev', 'mars', 'avr', 'mai', 'juin', 'juil', 'aout', 'sep', 'oct', 'nov', 'dec']
const MOIS_NL = ['jan', 'feb', 'maa', 'apr', 'mei', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec']
export function dateFr(s?: string): Date | null {
  const t = (s ?? '').trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\b1er\b/, '1')
  let m = /^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$/.exec(t)
  if (m) return new Date(+m[3], +m[2] - 1, +m[1])
  m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(t)
  if (m) return new Date(+m[1], +m[2] - 1, +m[3])
  m = /^(\d{1,2})\s+([a-z]+)\.?\s+(\d{4})$/.exec(t)
  if (m) {
    const mot = m[2]
    // les mois français, puis néerlandais (« 26 december 2025 », « 1 maart 2026 » : DIP en NL)
    let i = MOIS.findIndex((p) => mot.startsWith(p))
    if (i < 0) i = MOIS_NL.findIndex((p) => mot.startsWith(p))
    if (i >= 0) return new Date(+m[3], i, +m[1])
  }
  return null
}
/** Délai entre la remise du DIP et la signature du contrat : 31 jours (client, oct. 2026 :
 *  « on a la période de 31 jours de blocage ») — jamais moins qu'un mois de calendrier
 *  (art. X.27 CDE). Partagé par l'assistant DIP → contrat et Légal → Contrats. */
/** Lieu de la remise du DIP par défaut (client, 5 nov. 2026 : « par défaut Corbais - Belgique »). */
export const LIEU_REMISE_DEFAUT = { fr: 'Corbais - Belgique', nl: 'Corbais - België' }
/** Les variables de date saisies à la main (« [-] », « ____ » tant qu'elles sont vides) : un calendrier dans Générer. */
export const estVarDate = (k: string) => /^date_|_date$/.test(k)
/** Une date écrite en toutes lettres dans la langue du document (« 5 novembre 2026 », « 5 november 2026 »). */
export const dateLongue = (iso: string, lang: 'fr' | 'nl' = 'fr'): string => {
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso)
  return m ? new Date(+m[1], +m[2] - 1, +m[3]).toLocaleDateString(lang === 'nl' ? 'nl-BE' : 'fr-BE', { day: 'numeric', month: 'long', year: 'numeric' }) : ''
}
/** La mention de la VERSION ADAPTÉE (période 3) : page de garde et tête du DIP. Textes fixes FR / NL, relus. */
export function mentionRevision(lang: 'fr' | 'nl', remise: string, couv: boolean): string {
  const auj = dateLongue(isoDe(new Date()), lang)
  const r = remise.trim() && !/^\[|^_+$/.test(remise.trim()) ? remise.trim() : ''
  const t = lang === 'nl'
    ? `Aangepaste versie van ${auj}, na de periode van nalezing: zij neemt de met de Kandidaat overeengekomen aanpassingen op (aanvulling op het PID, ondertekend door de partijen). De datum van overhandiging van het PID${r ? ` (${r})` : ''} en de termijn van één maand van artikel X.27 WER blijven ongewijzigd.`
    : `Version adaptée du ${auj}, à l’issue de la période de relecture : elle intègre les adaptations convenues avec le Candidat (complément au DIP signé par les parties). La date de remise du DIP${r ? ` (${r})` : ''} et le délai d’un mois de l’article X.27 du CDE restent inchangés.`
  return couv
    ? `<p class="dip-couv-conf" style="color:#8D1D2C;">${t}</p>\n`
    : `<p style="border-left:2.5pt solid #8D1D2C;padding:2mm 0 2mm 4mm;margin:0 0 5mm;font-size:10pt;">${t}</p>\n`
}
const isoDe = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
export const DELAI_DIP_JOURS = 31
/**
 * Le DIP remis ne se régénère plus (client, 31 oct. 2026 : « une fois que Remise du DIP et
 * DocuSign est téléchargé on ne peut plus régénérer le DIP ») : le DIP signé (DocuSign) ou le
 * scan de la confirmation de remise déposé dit quelle version le candidat a reçue, celle dont
 * les 31 jours partent. La première pièce déposée, sinon null. Le serveur refuse aussi
 * (POST /documents → 409 `dip_verrou`). Générer et l'assistant franchisé le lisent.
 */
export function verrouDip(pcs?: Partial<Record<PieceLegaleCle, PieceLegale>> | null): { libelle: string; le: string } | null {
  const l: { libelle: string; le: string }[] = []
  if (pcs?.['dip-docusign']) l.push({ libelle: 'DIP signé (DocuSign)', le: pcs['dip-docusign'].le })
  if (pcs?.['dip-remise']) l.push({ libelle: 'Confirmation de remise (scan)', le: pcs['dip-remise'].le })
  return l.sort((a, b) => a.le.localeCompare(b.le))[0] ?? null
}
const jourVerrou = (s: string) => { const d = new Date(s.replace(' ', 'T')); return Number.isNaN(d.getTime()) ? s : d.toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit', year: 'numeric' }) }
export const texteVerrouDip = (v: { libelle: string; le: string }) =>
  `Le DIP a été remis (« ${v.libelle} » déposé le ${jourVerrou(v.le)}) : il ne se régénère plus. Pour le refaire : fiche → Profil → « Remettre le dossier au DIP » (depuis le DIP) ou « Recommencer le parcours ».`
export const finDelaiDip = (d: Date) => new Date(d.getFullYear(), d.getMonth(), d.getDate() + DELAI_DIP_JOURS)
/** Date d'effet du contrat (art. 25) proposée (client, 5 nov. 2026 : « à partir du 31e jour + date de signature du
 *  DIP ») : la date de remise / signature du DIP + 31 jours, écrite en toutes lettres ; '' si elle ne se lit pas. */
export const effetDuDip = (dip?: string | null, lang: 'fr' | 'nl' = 'fr'): string => {
  const d = dateFr(dip ?? '')
  return d && !isNaN(d.getTime()) ? finDelaiDip(d).toLocaleDateString(lang === 'nl' ? 'nl-BE' : 'fr-BE', { day: 'numeric', month: 'long', year: 'numeric' }) : ''
}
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
    .sort((a, b) => rangAnnexe(a) - rangAnnexe(b) || a.name.localeCompare(b.name))

/** Deux personnes présentent la candidature : le pied « Paraphe des parties » de chaque
 *  document leur donne une case chacune (« Le Candidat » · « Le second Candidat »). */
export const paraphe2 = (html: string, v: Record<string, string>): string =>
  (v.deuxieme_personne ?? '').trim().toLowerCase() !== 'oui' ? html
    : html.replace(/<div class="doc-paraphe"[^>]*>[\s\S]*?<\/table>\s*<\/div>/g, (bloc) => (bloc.includes('<th>Le Candidat</th>')
      ? bloc.replace('<th>Le Candidat</th>', '<th>Le Candidat</th><th>Le second Candidat</th>').replace(/<\/td><\/tr><\/table>/, '</td><td></td></tr></table>')
      : bloc.includes('<th>De Kandidaat</th>')   // version néerlandaise
        ? bloc.replace('<th>De Kandidaat</th>', '<th>De Kandidaat</th><th>De tweede Kandidaat</th>').replace(/<\/td><\/tr><\/table>/, '</td><td></td></tr></table>')
        : bloc))
/** Statut d'un emplacement dans la langue du document (page « Présentation du projet »). */
const KINDS_NL: Record<string, string> = { avail: 'Beschikbaar', prospect: 'Prospectie', dip: 'PID ondertekend', signed: 'Contract ondertekend', works: 'In werken', open: 'Open' }

/** La zone de chalandise de l'emplacement du candidat, éditée depuis la génération du DIP
 *  (annexe 1 « Territoire concédé ») : le MÊME outil qu'« Éditer l'emplacement », la même
 *  écriture (une zone par emplacement, un code postal dans une seule zone). */
function ZoneDip({ opp, zones, zIndex, onClose, onSaved }: {
  opp: Opportunity
  zones: ZoneLieu[]
  zIndex: number
  onClose: () => void
  onSaved: (cps: ZoneCp[], exclusif: boolean) => void
}) {
  const sienne = zones.find((z) => z.oppId === opp.id)
  const [cps, setCps] = useState<ZoneCp[]>(sienne?.cps ?? [])
  const [exclusif, setExclusif] = useState(sienne?.exclusif ?? true)
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState('')
  const nom = [opp.city, opp.spot].filter((x) => (x ?? '').trim()).join(' — ') || `Emplacement ${opp.id}`
  const enregistrer = async () => {
    setBusy(true); setMsg('')
    const r = await ecrireZone(opp.id, cps, exclusif)
    setBusy(false)
    if (r.ok) { onSaved(cps, exclusif); return }
    setMsg(r.conflits?.length ? `⚠ Déjà dans une autre zone : ${r.conflits.map((c) => `${c.cp} (${c.lieu})`).join(', ')}` : '⚠ Zone non enregistrée — réessayez.')
  }
  return (
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: '20px 16px' }}>
      <div onClick={() => { if (!busy) onClose() }} style={{ position: 'fixed', inset: 0, background: 'rgba(0,0,0,.35)' }} />
      <div className="crm-modal-card" role="dialog" aria-modal="true" aria-label="Zone de chalandise"
        style={{ position: 'relative', width: '100%', maxWidth: 'min(1180px, 94vw)', maxHeight: '92vh', overflowY: 'auto', background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: 22, boxShadow: '0 30px 60px -20px rgba(0,0,0,.4)', fontFamily: FONT }}>
        <div style={{ display: 'flex', alignItems: 'flex-start', gap: 10, marginBottom: 12 }}>
          <div style={{ flex: 1, minWidth: 0 }}>
            <div style={{ fontSize: '11px', letterSpacing: '.12em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400 }}>Annexe 1 · Territoire concédé</div>
            <div style={{ fontSize: '18px', fontWeight: 400, marginTop: 2 }}>Zone de chalandise — {nom}</div>
          </div>
          <button onClick={onClose} disabled={busy} aria-label="Fermer" style={{ ...btn, padding: '6px 11px', fontSize: '15px' }}>✕</button>
        </div>
        <ZoneChalandise nom={(opp.city ?? '').trim()} centre={opp.lat != null && opp.lng != null ? [opp.lat, opp.lng] : null}
          cps={cps} exclusif={exclusif} autres={zones.filter((z) => z.oppId !== opp.id)}
          onChange={(c, e) => { setCps(c); setExclusif(e) }} />
        {msg && <div style={{ fontSize: '12.5px', color: ACCENT, marginTop: 10 }}>{msg}</div>}
        <div style={{ display: 'flex', gap: 10, marginTop: 14, flexWrap: 'wrap' }}>
          <button onClick={() => void enregistrer()} disabled={busy} style={{ ...primary, flex: 1, opacity: busy ? .6 : 1 }}>
            {busy ? 'Enregistrement…' : `Enregistrer la zone (${cps.length} code${cps.length > 1 ? 's' : ''} postal${cps.length > 1 ? 'aux' : ''}) et l’utiliser dans le DIP`}
          </button>
          <button onClick={onClose} disabled={busy} style={btn}>Annuler</button>
        </div>
      </div>
    </div>
  )
}

/** Les études de marché de l'emplacement qu'un modèle peut emporter. */
const ETUDES = {
  pre: { court: 'pré-étude', long: 'pré-étude de marché', manque: 'pas de pré-étude' },
  full: { court: 'étude jointe', long: 'étude de marché complète', manque: 'pas d’étude' },
  cert: { court: 'étude certifiée', long: 'étude de marché certifiée', manque: 'pas d’étude certifiée' },
} as const
/** L'étude réellement jointe : l'annexe 4 (pré-étude) prend l'étude complète, sinon la certifiée, quand
 *  l'emplacement n'a pas de pré-étude (client, 12 déc. 2026 : « pas obligatoire si on a une étude officielle »). */
function etudeReelle(sorte: '' | 'pre' | 'full' | 'cert', e: { pre: boolean; full: boolean; cert: boolean } | null | undefined): '' | 'pre' | 'full' | 'cert' {
  if (!sorte || !e) return ''
  if (e[sorte]) return sorte
  if (sorte === 'pre') return e.full ? 'full' : e.cert ? 'cert' : ''
  return ''
}
/** L'étude qui part avec CE document : la certifiée seulement avec le contrat généré seul (son annexe la cite). */
function sorteEtude(d: DocTemplate, dansDossier: boolean): '' | 'pre' | 'full' | 'cert' {
  const s = d.etude || (d.jointEtude ? 'full' : '')
  return s === 'cert' && dansDossier ? '' : s
}

export default function GenererDossier({ modele, tous, candidats, fixe, etapes, etape, user, layout, etudeDe, signer, avec, initiales, sansDeja, express, revision, traductionSeule, zIndex = 250, onClose, onDone, onConditions, onFiche, onEmplacement }: {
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
  etudeDe?: (c: ProspectLite) => { lieu: string; pre: boolean; full: boolean; cert: boolean } | null
  /** « Générer et envoyer à signer » (fiche) : le libellé du bouton le dit. */
  signer?: boolean
  /** Documents générés en même temps (assistant : le contrat ET le contrat d'associé). */
  avec?: DocTemplate[]
  /** Valeurs posées d'office, avant celles retenues pour le candidat (n° d'un avenant). */
  initiales?: Record<string, string>
  /** Pas d'avertissement « déjà généré » (un avenant de plus n'en remplace aucun). */
  sansDeja?: boolean
  /** « ↻ Mettre à jour » (client, 6 nov. 2026 : « je change juste la date de naissance, je dois pouvoir rééditer
   *  le DIP — refresh et télécharge ») : tout lu, rien ne manque → générer tout de suite, puis le PDF du dossier. */
  express?: boolean
  /** Période 3 de l'assistant franchisé (client, 25 nov. 2026 : « regénérer le DIP complet, période de relecture et
   *  d'adaptation du DIP ») : la VERSION ADAPTÉE du DIP remis — le verrou ne joue pas (le serveur vérifie, `revision`),
   *  la page de garde et la tête du DIP le disent ; la date de remise et le délai de 31 jours restent ceux du DIP remis. */
  revision?: boolean
  /** « Ajouter la traduction NL » d'un DIP français déjà généré : seule la passe NL (traduction marquée) est faite. */
  traductionSeule?: boolean
  zIndex?: number
  onClose: () => void
  /** `traduits` : la traduction NL fait partie des `ids` (FR puis NL, ou NL seul). `nlManquante` : la case était cochée
   *  mais la traduction NL n'a pas été faite (fenêtre fermée en route, PDF du français en échec). */
  onDone: (ids: number[], prospect: string, traduits?: boolean, nlManquante?: boolean) => void
  /** Une condition du contrat manque ou se modifie : ouvrir Légal → Contrats → Conditions
   *  du contrat sur cette clé (portée « reseau » ou « opp:<id> »). */
  onConditions?: (cle: string, portee: string) => void
  /** Téléphone ou civilité tapés ici quand la fiche ne les avait pas : ils y retournent. */
  onFiche?: (nom: string, patch: PatchFiche) => void
  /** Le CA de l'emplacement manque ou se corrige : ouvrir son dossier d'implantation, sinon l'emplacement. */
  onEmplacement?: (oppId: number, implId: string | null) => void
}) {
  const annexes = useMemo(() => annexesDe(modele, tous), [modele, tous])
  // Chaque modèle UNE fois (un document « avec » qui serait déjà une annexe du modèle n'est pas généré deux fois).
  // La page de garde passe AVANT le document principal (onglets, aperçu, PDF du dossier).
  const docs = useMemo(() => [...annexes.filter(estPageGarde), modele, ...annexes.filter((a) => !estPageGarde(a)), ...(avec ?? [])].filter((t, i, l) => l.findIndex((x) => x.id === t.id) === i), [modele, annexes, avec])
  const [candIdx, setCandIdx] = useState<number>(fixe ? -2 : (candidats.length ? 0 : -1))
  const cand: ProspectLite | null = fixe ?? (candIdx >= 0 ? candidats[candIdx] : null)
  const [prospect, setProspect] = useState(cand?.name ?? '')
  // Langue du document (client, 31 oct. 2026 : « bilingue, un en FR et un en NL, selon la langue
  // du candidat ») : celle de sa fiche (néerlandais → NL ; français et anglais → FR), modifiable.
  // La traduction seule s'ouvre en néerlandais.
  const [langDoc, setLangDoc] = useState<LangDoc>(traductionSeule ? 'nl' : langDocDe(cand?.lang))
  useEffect(() => { setLangDoc(traductionSeule ? 'nl' : langDocDe(cand?.lang)) }, [cand?.name, cand?.lang, traductionSeule])
  // DIP : le français est TOUJOURS l'officiel ; la case ajoute après lui le dossier NL, marqué traduction sur chaque
  // page. Cochée d'office pour une fiche en néerlandais, jamais retenue d'une fois à l'autre.
  const [avecNl, setAvecNl] = useState(cand?.lang === 'nl')
  useEffect(() => { setAvecNl(cand?.lang === 'nl') }, [cand?.name, cand?.lang])
  /** Les deux passes du DIP : attente du français (aperçu en NL au clic), attente puis enregistrement du NL, échec du NL. */
  const [phase, setPhase] = useState<'idle' | 'attente-fr' | 'attente-nl' | 'revue-nl' | 'nl' | 'erreur-nl'>('idle')
  const [erreurNl, setErreurNl] = useState('')
  /** Documents déjà classés pendant ce geste (FR, puis NL) : fermer en route les rend quand même. */
  const idsClasses = useRef<number[]>([])
  /** Combien de documents de la traduction NL sont classés (dit à `onDone` si les `ids` en contiennent). */
  const nbNlClasses = useRef(0)
  /** Le dossier FR de la passe 1 (ordre du PDF) : téléchargé avec le NL en express / version adaptée. */
  const pdfFr = useRef<{ ids: number[]; nom: string } | null>(null)
  /** Les documents sans version néerlandaise : en NL, ils partent en français (dit). */
  const sansNl = docs.filter((d) => !(d.bodyNl ?? '').trim())
  const [stageName, setStageName] = useState(etape ?? etapes[cand?.stageIdx ?? 0] ?? etapes[0] ?? '')
  const [values, setValues] = useState<Record<string, string>>({})
  const [onglet, setOnglet] = useState(0)
  /** Dans l'aperçu d'une annexe qui porte des fichiers : la page de l'annexe (-1) ou un fichier. */
  const [vuePiece, setVuePiece] = useState(0)
  /** Fenêtre « Variables de l'annexe » ouverte (code du modèle de l'annexe). */
  const [annexeVars, setAnnexeVars] = useState<string | null>(null)
  /** Les conditions générales (les mêmes pour chaque DIP) : repliées. */
  const [pliCond, setPliCond] = useState(true)
  useEffect(() => { setVuePiece(0) }, [onglet, langDoc])
  const [busy, setBusy] = useState(false)
  const [pdfAvance, setPdfAvance] = useState<string | null>(null)
  const [deja, setDeja] = useState<DocItem[]>([])
  // Valeurs déjà saisies pour CE candidat (son DIP, son contrat) : elles
  // reviennent telles quelles, les documents ne peuvent pas se contredire.
  const [retenues, setRetenues] = useState<Record<string, string>>({})
  const [retenuesLues, setRetenuesLues] = useState(false)
  useEffect(() => {
    let vivant = true
    const n = prospect.trim()
    if (!n) { setRetenues({}); return }
    setRetenuesLues(false)
    void lireDocValeurs(n).then((v) => { if (vivant) { setRetenues(v); setRetenuesLues(true) } })
    return () => { vivant = false }
  }, [prospect])
  // Conditions du contrat (Paramètres → Documents) : celles de l'emplacement du
  // candidat, sinon celles du réseau — les mêmes pour tous les DIP.
  const [termes, setTermes] = useState<DocTermes | null>(null)
  useEffect(() => { void lireDocTermes().then(setTermes) }, [])
  const duReseau = termes?.reseau ?? {}
  // Réseau du DIP (chapitre I, B et C) : le tableau des Conditions du contrat (null : texte du modèle).
  const reseauDip = lireReseauDip(duReseau[RESEAU_DIP_CLE])
  // Territoire concédé (annexe 1) : la zone de chalandise de son emplacement, quand elle existe.
  const [zones, setZones] = useState<ZoneLieu[] | null>(null)
  const [tableCp, setTableCp] = useState<TableCp | null>(null)
  useEffect(() => { void listZones().then(setZones); void chargerCp().then(setTableCp) }, [])
  /** D'où vient la valeur proposée : le candidat (son DIP), son lieu, sa zone, le réseau. */
  // Budget indicatif (annexe 11) : le CA à maturité = le CA de son emplacement (Emplacements → le lieu → CA,
  // celui de l'étude de faisabilité), quand le lieu n'a pas sa propre condition.
  const aBudget = docs.some((d) => d.body.includes('data-budget'))
  // Annexe 8 : les frais d'aménagement lus dans le Catalogue des postes (amenagement.ts), surface du point de vente.
  const aAmen = docs.some((d) => d.body.includes('data-amenagement'))
  // Les emplacements : celui du candidat porte ses conditions, sa zone, son CA.
  const [opps, setOpps] = useState<Opportunity[] | null>(null)
  useEffect(() => { void lireOpportunites().then(setOpps) }, [])
  // Le dossier d'implantation de l'emplacement : son « CA plan » est le CA de l'emplacement
  // (Emplacements → Éditer le lit là quand le dossier existe).
  const [impls, setImpls] = useState<ImplListItem[] | null>(null)
  // le CA plan des dossiers d'implantation : annexe 11 (budget) et page de présentation du point de vente
  const lireImpls = aBudget || aAmen || docs.some((d) => d.body.includes('data-presentation="magasin"'))
  useEffect(() => { if (lireImpls) void listImplantations().then(setImpls).catch(() => setImpls([])) }, [lireImpls])
  // Points de vente du réseau (DIP) : les boutiques actives du Cockpit.
  const aCockpit = docs.some((d) => /\{\{\s*reseau_(points_vente|franchises)\s*\}\}/.test(d.body))
  const [boutiques, setBoutiques] = useState<BoutiquesReseau | null>(null)
  useEffect(() => { if (aCockpit) void lireBoutiquesReseau().then(setBoutiques) }, [aCockpit])
  const duCockpit: Record<string, string> = {}
  if (boutiques?.ok) for (const [k, c] of Object.entries(CLES_COCKPIT)) { const n = boutiques[c]; if (n != null) duCockpit[k] = String(n) }
  // Zone de chalandise de l'emplacement du candidat (annexe 1) : éditée d'ici.
  const [zoneOuverte, setZoneOuverte] = useState(false)
  const [zoneEditee, setZoneEditee] = useState(false)
  // L'emplacement du candidat : son rattachement, sinon son lieu saisi (libellé complet, puis
  // ville) — la même lecture que le filtre Lieu (`oppDe`, App) : beaucoup de fiches d'avant ne
  // portent que « Tubize ».
  const oppCand: Opportunity | null = (() => {
    if (!cand || !opps) return null
    if (cand.oppId) return opps.find((x) => x.id === cand.oppId) ?? null
    const k = cleLieu(cand.zone)
    if (!k) return null
    return opps.find((o) => cleLieu(nomOpp(o)) === k) ?? opps.find((o) => cleLieu(o.city) === k) ?? null
  })()
  const oppId: number | null = oppCand?.id ?? cand?.oppId ?? null
  const lieuDoc = lieuDuNomDoc(oppCand?.city, cand?.zone)
  const duLieu = (oppId && termes?.lieux[String(oppId)]) || {}
  const zoneOpp = oppId ? zones?.find((x) => x.oppId === oppId) : undefined
  // Page « Présentation du point de vente proposé » (DIP) : les photos de l'emplacement
  // (vues extérieure, situation, intérieure — Éditer l'emplacement), réduites et intégrées.
  const aCouv = docs.some((d) => (d.body + (d.bodyNl ?? '')).includes('data-couv="photo"'))
  const aPres = aCouv || docs.some((d) => d.body.includes('data-presentation="magasin"'))
  const [photosPres, setPhotosPres] = useState<PhotoPres[] | null>(null)
  // Page de garde du DIP : la photo principale, recadrée au format du bandeau (undefined = en cours).
  const [photoCouv, setPhotoCouv] = useState<PhotoCouv | null | undefined>(undefined)
  useEffect(() => {
    if (!aCouv || photosPres === null) { setPhotoCouv(undefined); return }
    let vivant = true
    void photoCouverture(photosPres).then((p) => { if (vivant) setPhotoCouv(p) })
    return () => { vivant = false }
  }, [aCouv, photosPres])
  const photosEnLecture = aPres && (photosPres === null || (aCouv && photoCouv === undefined))
  useEffect(() => {
    if (!aPres) return
    if (!oppId) { setPhotosPres([]); return }
    let vivant = true
    setPhotosPres(null)
    void listFichiersProjet(oppId).then(async (f) => { const p = f ? await chargerPhotosPresentation(oppId, f) : []; if (vivant) setPhotosPres(p) })
    return () => { vivant = false }
  }, [aPres, oppId])
  // Guide pré-ouverture : les points de chaque section et le rétro-planning, avec les dates du
  // dossier (countdown) — lus au serveur (Guides → Guide pré-ouverture), dans la langue du document.
  const aGuide = docs.some((d) => (d.body + (d.bodyNl ?? '')).includes('data-guide='))
  const [guideHtml, setGuideHtml] = useState<{ preouverture: string; retroplanning: string; calendrier?: string; fidelite?: string; manquants?: string[] } | null | undefined>(undefined)
  // Textes du référentiel (formations, countdown, fidélité) relus : « ↻ Recomposer » relit le serveur.
  const [relireRef, setRelireRef] = useState(0)
  useEffect(() => {
    if (!aGuide) return
    let vivant = true
    setGuideHtml(undefined)
    const t = setTimeout(() => { void lireGuideHtml(prospect.trim(), langDoc).then((r) => { if (vivant) setGuideHtml(r.d ?? null) }) }, 300)
    return () => { vivant = false; clearTimeout(t) }
  }, [aGuide, prospect, langDoc, relireRef])
  // Annexe 1 : la carte de la zone (contours des codes postaux), dessinée dans le document.
  const aCarte = docs.some((d) => d.body.includes('data-carte="zone"'))
  // Annexe 6 : le réseau (magasins ouverts et leur CA par année, en ouverture…), lu au Cockpit.
  const aReseau = docs.some((d) => d.body.includes('data-reseau="annexe"') || (d.bodyNl ?? '').includes('data-reseau="annexe"'))
  const [reseau, setReseau] = useState<Reseau | null | undefined>(undefined)
  // … et le CA potentiel VALIDÉ de l'emplacement (fiche → bloc Réseau) : il fait le CA à maturité.
  const aCaMaturite = docs.some((d) => d.variables.some((v) => v.key === 'ca_maturite')) || aPres
  const attendReseau = aReseau || (aCaMaturite && !!oppId)
  useEffect(() => { if (attendReseau) void lireReseau().then((r) => setReseau(r)) }, [attendReseau])
  const [contours, setContours] = useState<Contour[] | null>(null)
  useEffect(() => { if (aCarte || aReseau) void chargerContours().then(setContours).catch(() => setContours([])) }, [aCarte, aReseau])
  // La carte : la zone de chalandise de l'emplacement ; à défaut les codes postaux cités dans le
  // texte du territoire ; à défaut l'emplacement et ses environs (zone pas encore tracée).
  const territoireTxt = values.territoire ?? ''
  const carteDe = useMemo(() => {
    if (!contours?.length) return null
    const cps = zoneOpp?.cps.length ? zoneOpp.cps : codesDuTexte(territoireTxt, contours)
    const centre: [number, number] | null = oppCand?.lat != null && oppCand?.lng != null ? [oppCand.lat, oppCand.lng]
      : oppCand ? centreDuCp(oppCand.postalCode, contours) : null
    const lieu = oppCand ? (oppCand.city ?? '').trim() : (cand?.zone ?? '')
    const html = carteZoneHtml({ cps, exclusif: zoneOpp?.cps.length ? zoneOpp.exclusif : null, lieu, centre, contours, table: tableCp, lang: langDoc })
    return { html, n: cps.length, deZone: !!zoneOpp?.cps.length }
  }, [zoneOpp, territoireTxt, contours, oppCand, cand?.zone, tableCp, langDoc])
  const carte = carteDe?.html ?? ''
  const annexeReseau = useMemo(() => (aReseau && reseau !== undefined && contours
    ? annexeReseauHtml(reseau, { contours, table: tableCp, zones, lang: langDoc, date: dateAnnexe(langDoc) })
    : ''), [aReseau, reseau, contours, tableCp, zones, langDoc])
  const deLaZoneBase: Record<string, string> = (() => {
    if (!zoneOpp?.cps.length) return {} as Record<string, string>
    return { territoire: texteTerritoire(zoneOpp.cps.map((c) => c.cp), (cp) => tableCp?.get(cp)?.commune, langDoc) }
  })()
  // CA à maturité (annexe 11) = le CA de l'emplacement : le « CA plan » de son dossier
  // d'implantation, sinon le CA saisi sur l'emplacement (« 640 k€ », « 1,2 M€ », « 640 000 € »).
  const montant = (txt?: string) => { const t = (txt ?? '').toLowerCase(); const n = nombreFr(t); return /\d\s*k/.test(t) ? n * 1000 : /\d\s*(m€|m\b|million)/.test(t) ? n * 1e6 : n }
  const implCand = oppId ? impls?.find((x) => x.oppId === oppId) : undefined
  // Client, 1er nov. 2026 (Anderlues : le DIP comptait 600 000 € quand la fiche disait 1 618 000 €) :
  // le CA potentiel VALIDÉ sur la fiche de l'emplacement (bloc Réseau, modifiable à tout moment) passe d'abord.
  const valideReseau = oppId && reseau ? reseau.valides?.[String(oppId)] ?? [...reseau.ouverts, ...reseau.travaux, ...reseau.signes, ...reseau.prospection].find((x) => x.oppId === oppId)?.valide ?? null : null
  const caEmpl: { val: string; quoi: string } | null = (() => {
    if (valideReseau?.potentiel && valideReseau.potentiel > 0) return { val: String(Math.round(valideReseau.potentiel)), quoi: `CA potentiel validé sur la fiche de l’emplacement${valideReseau.le ? ` le ${valideReseau.le.slice(8, 10)}/${valideReseau.le.slice(5, 7)}/${valideReseau.le.slice(0, 4)}` : ''}` }
    if (implCand?.caPlan && implCand.caPlan > 0) return { val: String(Math.round(implCand.caPlan)), quoi: `CA plan du dossier d’implantation ${implCand.code}` }
    const n = montant(oppCand?.revenue)
    return n > 0 ? { val: String(Math.round(n)), quoi: `CA saisi sur l’emplacement (${(oppCand?.revenue ?? '').trim()})` } : null
  })()
  const deLaZone = deLaZoneBase
  // « Le point de vente en bref » (page de présentation du DIP) : ce que la fiche d'emplacement dit d'important.
  const infosPres: [string, string][] = (() => {
    if (!oppCand) return []
    const cp = (oppCand.postalCode ?? '').trim()
    const prov = provinceDans(cp ? tableCp?.get(cp)?.province ?? '' : '', langDoc)
    const surf = (oppCand.surface ?? '').trim()
    const ca = caEmpl ? Math.round(nombreFr(caEmpl.val)) : 0
    const nl = langDoc === 'nl'
    const nz = zoneOpp?.cps.length ?? 0
    return [
      ['Adresse', (oppCand.spot ?? '').trim()],
      ['Localité', [[cp, (oppCand.city ?? '').trim()].filter(Boolean).join(' '), prov].filter(Boolean).join(' · ')],
      ['Statut de l’emplacement', nl ? KINDS_NL[oppCand.kind] ?? '' : KINDS.find((k) => k.value === oppCand.kind)?.label ?? ''],
      ['Surface', surf && /^\d[\d\s.,]*$/.test(surf) ? `${surf} m²` : surf],
      ['CA cible à maturité (5e année)', ca > 0 ? (nl ? `${ca.toLocaleString('nl-BE')} € excl. btw per jaar` : `${ca.toLocaleString('fr-BE')} € HT par an`) : ''],
      ['Investissement global de départ', (values.investissement_global ?? '').trim()],
      ['Ouverture visée', (oppCand.completion ?? '').trim()],
      ['Zone de chalandise', !nz ? '' : nl ? `${nz} ${nz > 1 ? 'postcodes' : 'postcode'}, ${zoneOpp?.exclusif ? 'exclusief' : 'niet-exclusief'} grondgebied`
        : `${nz} ${nz > 1 ? 'codes postaux' : 'code postal'} — territoire ${zoneOpp?.exclusif ? 'exclusif' : 'non exclusif'}`],
    ]
  })()
  // N° du DIP proposé : DIP-AAAA-MMJJ-INITIALES (retenu ensuite pour le candidat, repris par le contrat).
  const numeroDip = (() => {
    const d = new Date(); const p = (n: number) => String(n).padStart(2, '0')
    const ini = prospect.trim().split(/\s+/).map((m) => m[0] ?? '').join('').normalize('NFD').replace(/[^A-Za-z]/g, '').toUpperCase().slice(0, 3)
    return `DIP-${d.getFullYear()}-${p(d.getMonth() + 1)}${p(d.getDate())}${ini ? '-' + ini : ''}`
  })()
  // Générer le DIP lui-même prend les conditions d'AUJOURD'HUI ; le contrat, plus tard,
  // reprend celles de SON DIP (valeurs retenues) — les documents ne se contredisent pas.
  const estDip = modele.code === 'dip'
  // Données de la fiche (client, 1er nov. 2026 : « ces données doivent être reprises dans la fiche candidat »).
  const deLaFiche = (k: string): string =>
    k === 'civilite' ? civiliteDe(cand?.gender)
      : k === 'naissance' ? naissanceDe(cand, langDoc === 'nl' ? 'nl' : 'fr')
        : k === 'adresse_domicile' ? (cand?.adresse ?? '').trim()
          : k === 'nationalite' ? nationaliteDe(cand, langDoc === 'nl' ? 'nl' : 'fr')
            : k === 'situation_matrimoniale' ? situationDe(cand, langDoc === 'nl' ? 'nl' : 'fr')
              // la deuxième personne (co-candidat) de la fiche : l'interrupteur et son identité
              : k === 'deuxieme_personne' || PERSONNE_2.includes(k) ? personne2De(cand, k, langDoc === 'nl' ? 'nl' : 'fr')
                : ''
  /** La valeur proposée et d'où elle vient — une seule règle, lue par le formulaire et l'étiquette. */
  // Dernière date d'effet proposée (remise du DIP + 31 jours) : une saisie à la main n'est pas écrasée.
  const effetAuto = useRef('')
  // Les lieux de remise déjà utilisés (tous candidats) : la liste du champ « Lieu de la remise ».
  const [lieuxRemise, setLieuxRemise] = useState<string[]>([])
  useEffect(() => { void choixDocValeur('lieu_remise').then(setLieuxRemise) }, [])
  /** Document NL : une valeur retenue en français (saisie pour le DIP officiel) qui a sa forme néerlandaise — une date
   *  (« 16 décembre 2026 » → « 16 december 2026 ») ou le lieu de remise par défaut (Corbais - Belgique → België).
   *  Document FR : seule une date ou un lieu écrits EN NÉERLANDAIS (tapés dans l'aperçu NL) repassent en français. */
  const enNl = (k: string, val: string): string => {
    const d = estVarDate(k) ? dateFr(val) : null
    const iso = d && !isNaN(d.getTime()) ? isoDe(d) : ''
    if (langDoc === 'nl') {
      if (iso) return dateLongue(iso, 'nl')
      return k === 'lieu_remise' && val.trim() === LIEU_REMISE_DEFAUT.fr ? LIEU_REMISE_DEFAUT.nl : val
    }
    if (iso && val.trim() === dateLongue(iso, 'nl')) return dateLongue(iso, 'fr')
    return k === 'lieu_remise' && val.trim() === LIEU_REMISE_DEFAUT.nl ? LIEU_REMISE_DEFAUT.fr : val
  }
  const propose = (v: DocVar, prev?: string): { val: string; src: string } => {
    const k = v.key
    const a = auto(v.source)
    if (a !== null && a !== '') return { val: a, src: '' }
    if (initiales?.[k]) return { val: initiales[k], src: '' }
    if (deLaFiche(k)) return { val: deLaFiche(k), src: 'fiche' }
    // Le CA à maturité vient de l'emplacement, jamais d'une saisie ici.
    if (k === 'ca_maturite') {
      if (caEmpl) return { val: caEmpl.val, src: 'emplacement' }
      if (duLieu[k]) return { val: duLieu[k], src: 'lieu' }
      return { val: '', src: '' }
    }
    // Données d'une annexe (la marque : annexe 2) — les mêmes pour chaque DIP, jamais saisies ici.
    if (CLES_ANNEXE.has(k)) {
      if (langDoc === 'nl' && duReseau[k + '.nl']) return { val: duReseau[k + '.nl'], src: 'annexe' }
      return { val: duReseau[k] ?? '', src: duReseau[k] ? 'annexe' : '' }
    }
    if (CLES_CONDITIONS.has(k)) {
      if (!estDip && retenues[k] && !CLES_COCKPIT[k]) return { val: retenues[k], src: 'ce candidat' }
      // « Points de vente en franchise en Belgique » saisi dans le tableau « Réseau du DIP » : il l'emporte sur le Cockpit.
      if (k === 'reseau_franchises' && reseauDip?.franchises) return { val: reseauDip.franchises, src: 'réseau' }
      if (duCockpit[k]) return { val: duCockpit[k], src: 'Cockpit' }
      // Document néerlandais : la version NL de la condition (clé « <clé>.nl » des Conditions du
      // contrat), sinon la française — dite (« FR ») pour qu'elle soit réécrite.
      if (langDoc === 'nl') {
        if (duLieu[k + '.nl']) return { val: duLieu[k + '.nl'], src: 'lieu' }
        if (duLieu[k]) return { val: duLieu[k], src: 'lieu (FR)' }
        if (duReseau[k + '.nl']) return { val: duReseau[k + '.nl'], src: 'réseau' }
        if (duReseau[k]) return { val: duReseau[k], src: 'réseau (FR)' }
        const dn = defautDe(v, 'nl')
        return { val: dn, src: dn ? ((v.defaultValueNl ?? '').trim() ? 'défaut' : 'défaut (FR)') : '' }
      }
      if (duLieu[k]) return { val: duLieu[k], src: 'lieu' }
      if (duReseau[k]) return { val: duReseau[k], src: 'réseau' }
      return { val: v.defaultValue ?? '', src: v.defaultValue ? 'défaut' : '' }
    }
    // Le DIP (ou une zone tout juste retouchée d'ici) prend la zone d'AUJOURD'HUI.
    if (k === 'territoire' && (estDip || zoneEditee) && deLaZone[k]) return { val: deLaZone[k], src: 'zone' }
    // Date d'effet (art. 25) : la remise du DIP + 31 jours — la date retenue pour le candidat si elle en est une ;
    // pour le DIP lui-même (projet de contrat), la remise n'est pas encore datée : le jour du DIP.
    if (k === 'date_effet') {
      if (retenues[k] && /\d/.test(retenues[k])) return { val: enNl(k, retenues[k]), src: 'ce candidat' }
      const e = effetDuDip(retenues.date_signature_dip, langDoc === 'nl' ? 'nl' : 'fr') || (estDip ? effetDuDip(new Date().toLocaleDateString('fr-BE'), langDoc === 'nl' ? 'nl' : 'fr') : '')
      if (e) { effetAuto.current = e; return { val: e, src: 'DIP + 31 j' } }
    }
    if (retenues[k]) return { val: enNl(k, retenues[k]), src: 'ce candidat' }
    // L'Associé (annexe 7, contrat d'associé, pacte) est en général le candidat lui-même : proposé depuis
    // la fiche, APRÈS une valeur retenue (un autre associé saisi dans l'assistant reste le sien).
    if (k === 'associe' && associeDe(cand, langDoc === 'nl' ? 'nl' : 'fr')) return { val: associeDe(cand, langDoc === 'nl' ? 'nl' : 'fr'), src: 'fiche' }
    // le territoire est relié à l'emplacement : sa zone avant une ancienne saisie du lieu
    if (k === 'territoire' && deLaZone[k]) return { val: deLaZone[k], src: 'zone' }
    if (duLieu[k]) return { val: duLieu[k], src: 'lieu' }
    if (deLaZone[k]) return { val: deLaZone[k], src: 'zone' }
    if (duReseau[k]) return { val: duReseau[k], src: 'réseau' }
    if (prev) return { val: enNl(k, prev), src: '' }
    if (k === 'dip_numero') return { val: numeroDip, src: '' }
    // le lieu de la remise : Corbais par défaut (le défaut du modèle était « …………… »)
    if (k === 'lieu_remise') { const d = defautDe(v, langDoc); return { val: d && /[A-Za-zÀ-ÿ]/.test(d) && !(langDoc === 'nl' && d === LIEU_REMISE_DEFAUT.fr) ? d : LIEU_REMISE_DEFAUT[langDoc === 'nl' ? 'nl' : 'fr'], src: '' } }
    return { val: defautDe(v, langDoc), src: '' }
  }
  const source = (k: string): string => { const v = vars.find((x) => x.key === k); return v ? propose(v).src : '' }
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
        if (!(x.defaultValueNl ?? '').trim() && (v.defaultValueNl ?? '').trim()) x.defaultValueNl = v.defaultValueNl
      }
    }
    return [...m.values()]
  }, [docs, modele])
  const ctx = { name: prospect, zone: cand?.zone, email: cand?.email, phone: cand?.phone, portal: cand?.portal, lang: langDoc }
  const auto = (source: string) => autoValue(source, ctx, stageName, user)
  // La date d'effet suit la date de remise du DIP tapée ici, tant qu'elle n'a pas été changée à la main.
  useEffect(() => {
    if (!vars.some((v) => v.key === 'date_effet')) return
    const e = effetDuDip(values.date_signature_dip, langDoc === 'nl' ? 'nl' : 'fr')
    if (!e) return
    setValues((x) => {
      const cur = (x.date_effet ?? '').trim()
      if (cur && /\d/.test(cur) && cur !== effetAuto.current) return x
      effetAuto.current = e
      return cur === e ? x : { ...x, date_effet: e }
    })
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [values.date_signature_dip, langDoc])
  useEffect(() => {
    setValues((prev) => {
      const next: Record<string, string> = {}
      for (const v of vars) next[v.key] = propose(v, prev[v.key]).val
      return next
    })
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [candIdx, prospect, stageName, vars, retenues, termes, zones, tableCp, opps, impls, boutiques, zoneEditee, langDoc, reseau])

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
      if (zoneOuverte) { setZoneOuverte(false); return }
      // pendant un enregistrement, comme ✕ et le fond : rien (la passe doit finir, `onDone` avec ses ids)
      if (busy) return
      fermer()
    }
    window.addEventListener('keydown', k, true)
    return () => window.removeEventListener('keydown', k, true)
  })

  // « dans_dossier » : le contrat généré avec le DIP porte le titre « Annexe 7 » ; seul (ou avec
  // le contrat d'associé), non.
  // Surface du point de vente (annexe 8) : le dossier d'implantation de l'emplacement, sinon la surface saisie sur l'emplacement.
  const surfacePdv = (implCand?.surface && implCand.surface > 0 ? implCand.surface : nombreFr(oppCand?.surface ?? '')) || 0
  const valeursRendu = useMemo(() => {
    const v = annexes.length > 0 ? { ...values, dans_dossier: 'oui' } : values
    const w = aAmen && surfacePdv > 0 ? { ...v, __surface_pdv: String(surfacePdv) } : v
    return w
  }, [values, annexes.length, aAmen, surfacePdv])
  // Annexe 9 : le référentiel de formation vient de TF Buddy (repli : la liste du modèle).
  const tfb = useTfbuddy(docs.some((d) => d.body.match(/data-(tfbuddy|formation)/)))
  const bud = useBudget(aBudget)
  const refAmen = useReferentiel(aAmen)
  // Annexe 8 en NL : postes et lignes du catalogue lus dans le cache des traductions (ceux du dossier d'implantation).
  const [amenNl, setAmenNl] = useState(0)
  /** Traductions de l'annexe 8 et du budget en cours de lecture : la passe NL du DIP les attend. */
  const [tradNlEnCours, setTradNlEnCours] = useState(0)
  useEffect(() => {
    if (langDoc !== 'nl' || !refAmen) return
    const l = libellesAnnexe8(refAmen)
    if (!l.length) return
    setTradNlEnCours((n) => n + 1)
    void lireTraductions(l, 'nl').then((t) => { poserTraductionsAmenagement(Object.fromEntries(t.filter((x) => x.txt).map((x) => [x.fr, x.txt]))); setAmenNl((n) => n + 1) })
      .finally(() => setTradNlEnCours((n) => n - 1))
  }, [langDoc, refAmen])
  // Budget (annexe 11) en NL : les postes du référentiel dans le cache des traductions (ceux du
  // dossier d'implantation) ; un poste sans traduction reste en français.
  const [budNl, setBudNl] = useState(0)
  const [budSansNl, setBudSansNl] = useState<string[]>([])
  useEffect(() => {
    if (langDoc !== 'nl' || !bud) return
    const l = libellesBudget()
    if (!l.length) return
    setTradNlEnCours((n) => n + 1)
    void lireTraductions(l, 'nl').then((t) => { poserTraductionsBudget(Object.fromEntries(t.filter((x) => x.txt).map((x) => [x.fr, x.txt]))); setBudSansNl(t.filter((x) => !x.txt).map((x) => x.fr)); setBudNl((n) => n + 1) })
      .finally(() => setTradNlEnCours((n) => n - 1))
  }, [langDoc, bud, relireRef])
  /** La version (FR / NL) du modèle employée pour ce document et sa langue réelle. */
  const version = (d: DocTemplate) => corpsModele(d, langDoc)
  // Le numéro de l'étude de marché certifiée parmi les annexes du contrat (Registre légal) : écrit
  // dans le titre de son annexe (« ANNEXE 6 : ÉTUDE DE MARCHÉ CERTIFIÉE »), comme sur ses pages.
  const [noEtude, setNoEtude] = useState<number | null>(null)
  const aEtudeCert = docs.some((d) => /ÉTUDE DE MARCHÉ CERTIFIÉE|GECERTIFICEERDE MARKTSTUDIE/.test(d.body + (d.bodyNl ?? '')))
  useEffect(() => { if (aEtudeCert) void lireEtudeCert().then((r) => setNoEtude(r.d?.annexe ?? null)) }, [aEtudeCert])
  const numeroterEtude = (h: string) => noEtude == null ? h
    : h.replace(/ANNEXE ÉTUDE DE MARCHÉ CERTIFIÉE/g, `ANNEXE ${noEtude} : ÉTUDE DE MARCHÉ CERTIFIÉE`).replace(/BIJLAGE GECERTIFICEERDE MARKTSTUDIE/g, `BIJLAGE ${noEtude}: GECERTIFICEERDE MARKTSTUDIE`)
  /** Version adaptée (période 3) : la mention sur la page de garde (avant la mention confidentielle) et en tête du DIP. */
  const avecRevision = (d: DocTemplate, lang: 'fr' | 'nl', h: string) => {
    if (!revision) return h
    const remise = (valeursRendu.date_signature_dip ?? '').trim()
    if (d.code === 'dip-page-garde') return h.replace('<p class="dip-couv-conf">', mentionRevision(lang, remise, true) + '<p class="dip-couv-conf">')
    if (d.code === 'dip') return h.replace(/(<h1[^>]*>[\s\S]*?<\/h1>)/, (m) => m + '\n' + mentionRevision(lang, remise, false))
    return h
  }
  const contenu = (d: DocTemplate) => {
    const { body, lang } = version(d)
    return avecRevision(d, lang, sanitizeDocHtml(paraphe2(rendreDoc(expandDocCharts(numeroterEtude(body), valeursRendu, lang), valeursRendu, lang), valeursRendu))
      .replace(MARQUE_CARTE, () => carte).replace(MARQUE_RESEAU, () => annexeReseau).replace(MARQUE_PRESENTATION, (m) => presentationHtml(m, photosPres ?? [], infosPres, lang))
      .replace(MARQUE_COUV, (_m, c: string) => couvertureHtml(c, photoCouv ?? null))
      .replace(MARQUE_RESEAU_DIP, (m) => appliquerReseauDip(m, reseauDip, lang))
      .replace(/<section data-guide="(preouverture|retroplanning|calendrier|fidelite)"[^>]*>[\s\S]*?<\/section>/g, (m, k: 'preouverture' | 'retroplanning' | 'calendrier' | 'fidelite') => guideHtml?.[k] || m))
  }
  const html = useMemo(() => { const d = docs[Math.min(onglet, docs.length - 1)]; return applyLayout(layout, contenu(d), version(d).lang) },   // eslint-disable-line react-hooks/exhaustive-deps
    [docs, onglet, valeursRendu, layout, tfb, bud, refAmen, amenNl, carte, annexeReseau, photosPres, photoCouv, termes, infosPres, langDoc, budNl, noEtude, guideHtml, revision, relireRef])
  /** Document NL : les valeurs restées en français (conditions sans version NL). */
  /** Document NL : les textes du référentiel (module Formations, countdown, fidélité) sans néerlandais connu. */
  const refSansNl = langDoc === 'nl'
    ? [...new Set([...(tfb !== undefined && docs.some((d) => /data-(tfbuddy|formation)/.test(corpsModele(d, 'nl').body)) ? formationSansNl() : []), ...(aGuide ? guideHtml?.manquants ?? [] : []), ...(aBudget && bud ? budSansNl : [])])]
    : []
  // Une valeur qui ne s'écrit pas (choix d'un bloc <section data-si> : « oui » / « non ») ou qui n'a pas de mot
  // (« 7,5 », « 5% ») est la même dans les deux langues : pas d'alerte.
  const neutre = (k: string, val: string) => !/\p{L}/u.test(val)
    || (k in choix && !docs.some((d) => new RegExp('\\{\\{\\s*' + k + '\\s*\\}\\}').test((d.body ?? '') + (d.bodyNl ?? ''))))
  const enFrancais = langDoc === 'nl' ? vars.filter((v) => /\(FR\)$/.test(propose(v).src) && (values[v.key] ?? '') === propose(v).val && (values[v.key] ?? '').trim() && !neutre(v.key, values[v.key] ?? '')) : []
  /** La version NL de ces valeurs, tapée ici (ou proposée par « ✨ Traduire »), rangée dans les Conditions du contrat à
   *  la portée d'où vient la valeur : le lieu pour une condition adaptée, sinon le réseau. Elle s'y relit ensuite. */
  const [nlSaisie, setNlSaisie] = useState<Record<string, string>>({})
  const [tradCond, setTradCond] = useState<'' | 'encours' | string>('')
  /** Une proposition sans réseau pour un montant ou un pourcentage (« 3000 € HT » → « 3000 € excl. btw »). */
  const proposeNl = (fr: string) => fr.replace(/\bHT\b/g, 'excl. btw').replace(/\bhors taxes\b/gi, 'exclusief btw').replace(/\bpar mois\b/gi, 'per maand')
    .replace(/\bpar an\b/gi, 'per jaar').replace(/\bpour cent\b/gi, 'procent').replace(/\beuros\b/gi, 'euro').replace(/\bjours\b/gi, 'dagen').replace(/\bmois\b/gi, 'maanden')
  const traduireConditions = async () => {
    setTradCond('encours')
    const t = await traduireLot(enFrancais.map((v) => values[v.key] ?? ''), 'nl', undefined, 'documents')
    let n = 0
    setNlSaisie((x) => {
      const y = { ...x }
      enFrancais.forEach((v, i) => {
        const fr = (values[v.key] ?? '').trim(), nl = (t.textes[i] ?? '').trim()
        if (nl && nl !== fr) { y[v.key] = nl; n++ } else if (!(y[v.key] ?? '').trim()) y[v.key] = proposeNl(fr)
      })
      return y
    })
    setTradCond(n ? `${n} traduction${n > 1 ? 's' : ''} proposée${n > 1 ? 's' : ''} : relisez puis « Enregistrer ».`
      : 'DeepL et l’IA ne répondent pas : une proposition est posée pour les montants, complétez puis « Enregistrer ».')
  }
  const enregistrerNl = async () => {
    const parPortee: Record<string, Record<string, string>> = {}
    for (const v of enFrancais) {
      const nl = (nlSaisie[v.key] ?? '').trim()
      if (!nl) continue
      const portee = propose(v).src === 'lieu (FR)' && oppId ? `opp:${oppId}` : 'reseau'
      ;(parPortee[portee] ??= {})[v.key + '.nl'] = nl
    }
    const n = Object.values(parPortee).reduce((a, o) => a + Object.keys(o).length, 0)
    if (!n) return
    setTradCond('encours')
    let res: DocTermes | null = null, echec = false
    for (const [portee, vals] of Object.entries(parPortee)) { const r = await ecrireDocTermes(portee, vals); if (r) res = r; else echec = true }
    if (res) setTermes(res)
    setTradCond(echec ? 'Enregistrement impossible dans les Conditions du contrat.' : `${n} valeur${n > 1 ? 's' : ''} en néerlandais enregistrée${n > 1 ? 's' : ''} dans les Conditions du contrat.`)
  }
  const deux = (values.deuxieme_personne ?? '').trim().toLowerCase() === 'oui'
  const requise = (v: DocVar) => (PERSONNE_2.includes(v.key) ? deux : v.required)
  const manque = vars.filter((v) => requise(v) && !(values[v.key] ?? '').trim())
  const manqueCond = manque.filter((v) => CLES_CONDITIONS.has(v.key))
  const manqueSaisie = manque.filter((v) => !CLES_CONDITIONS.has(v.key) && !CLES_ANNEXE.has(v.key) && v.key !== 'ca_maturite')
  /** Les annexes dont des variables manquent (annexe 2 : la marque). */
  const manqueAnnexe = ANNEXE_VARS.filter((a) => manque.some((v) => CLES_ANNEXE.get(v.key)?.code === a.code))
  const manqueEmpl = manque.some((v) => v.key === 'ca_maturite')
  /** Ouvrir les Conditions du contrat sur cette clé, à la portée d'où vient sa valeur. */
  const versConditions = (k: string) => onConditions?.(k, source(k) === 'lieu' && oppId ? `opp:${oppId}` : 'reseau')
  /** Le CA de l'emplacement se corrige sur l'emplacement (son dossier d'implantation s'il en a un). */
  const versEmplacement = () => { if (oppId && onEmplacement) onEmplacement(oppId, implCand?.id ?? null) }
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
  // Le DIP (ou l'une de ses annexes, hors l'annexe 7 générée seule = le contrat) d'un candidat
  // dont le DIP signé ou le scan de remise est déposé : plus de régénération.
  const verrouillable = docs.some((d) => d.code === 'dip' || (/^dip-annexe-\d+$/.test(d.code ?? '') && d.code !== 'dip-annexe-7') || (d.annexeDe != null && d.annexeDe === modele.id && modele.code === 'dip'))
  const [verrouBrut, setVerrou] = useState<{ libelle: string; le: string } | null>(null)
  // La version adaptée de la période 3 se génère justement APRÈS la remise : le verrou ne joue pas (le serveur vérifie).
  const verrou = revision ? null : verrouBrut
  const [verrouLu, setVerrouLu] = useState(false)
  useEffect(() => {
    let vivant = true
    setVerrou(null)
    setVerrouLu(false)
    const p = prospect.trim()
    if (!verrouillable || !p) { setVerrouLu(true); return }
    void lireLegalSuivi().then(({ d }) => { if (vivant) { setVerrou(verrouDip(d?.pieces?.[p])); setVerrouLu(true) } })
    return () => { vivant = false }
  }, [verrouillable, prospect])
  // l'étude part avec l'emplacement RATTACHÉ (opp_id : la règle du serveur) — lu ici, sinon par l'appelant
  const etude = cand?.oppId != null && oppCand?.id === cand.oppId
    ? { lieu: nomOpp(oppCand), pre: !!oppCand.marketPre, full: !!oppCand.marketFull, cert: !!oppCand.marketCert }
    : cand && etudeDe ? etudeDe(cand) : null

  /** Ce que porte chaque annexe en plus de son texte, et ce qui lui manque. */
  const etat = (d: DocTemplate): { txt: string; ton: 'ok' | 'ko' | 'neutre'; titre?: string } => {
    const pl = piecesDeLangue(d.annexes, langDoc)
    const n = pl.length
    if (d.body.includes('data-presentation="magasin"')) {
      if (!cand) return { txt: '📷 photos du lieu', ton: 'neutre' }
      if (photosPres === null) return { txt: '📷 photos…', ton: 'neutre' }
      if (photosPres.length) return { txt: `📷 ${photosPres.length} photo${photosPres.length > 1 ? 's' : ''}`, ton: 'ok', titre: 'Annexe 0 « Présentation du projet » : la fiche de l’emplacement en bref (CA cible, surface…) et ses photos (extérieur, situation, intérieur, plan)' }
      if (oppId && infosPres.some(([, v]) => v.trim())) return { txt: '⚠ sans photo', ton: 'ko', titre: 'La présentation du projet n’a que la fiche de l’emplacement en bref : ajoutez ses photos (Emplacements → Éditer → Présentation du point de vente).' }
      return { txt: oppId ? '⚠ sans photo' : '⚠ sans emplacement', ton: 'ko', titre: oppId ? 'L’emplacement n’a aucune photo classée (Emplacements → Éditer → Présentation du point de vente) : l’annexe 0 n’aura que son introduction.' : 'Le candidat n’est rattaché à aucun emplacement : l’annexe 0 n’aura que son introduction.' }
    }
    if (d.body.includes('data-amenagement')) {
      if (refAmen === undefined) return { txt: '🧱 catalogue…', ton: 'neutre' }
      const cles = refAmen?.postes.filter((p) => p.annexe8) ?? []
      if (!cles.length) return { txt: '⚠ catalogue illisible', ton: 'ko', titre: 'Le Catalogue des postes (Implantations) n’a pas pu être lu, ou aucun poste n’est classé « Annexe 8 » : l’annexe garde le tableau du modèle.' }
      return { txt: `🧱 ${cles.length} postes${surfacePdv ? ` · ${surfacePdv} m²` : ''}`, ton: surfacePdv ? 'ok' : 'neutre',
        titre: `Frais d’aménagement lus dans Implantations → Catalogue des postes (bâtiment · matériel · enseigne).${surfacePdv ? ` Bâtiment ramené à ${surfacePdv} m².` : ' Surface du point de vente inconnue : pas de € / m².'}` }
    }
    if (d.body.includes('data-reseau="annexe"')) {
      if (reseau === undefined) return { txt: '🗺 réseau…', ton: 'neutre' }
      if (reseau === null) return { txt: '⚠ réseau illisible', ton: 'ko', titre: 'Le réseau (Cockpit, emplacements) n’a pas pu être lu : l’annexe 6 le dira. Réessayez (Développement → Réseau).' }
      return { txt: `🗺 ${reseau.ouverts.length} ouvert${reseau.ouverts.length > 1 ? 's' : ''}${reseau.erreur ? ' · ⚠' : ''}`, ton: reseau.erreur ? 'ko' : 'ok',
        titre: `La carte et le tableau du réseau (Développement → Réseau) : ${reseau.ouverts.length} magasins ouverts avec leur CA par année et l’évolution en %${reseau.annexe.ouverture ? `, ${reseau.travaux.length} en travaux, ${reseau.signes.length} signés` : ''}${reseau.annexe.recherche ? `, ${reseau.prospection.length} en prospection` : ''}.${reseau.erreur ? ` Cockpit : ${reseau.erreur}` : ''}` }
    }
    const sorte = sorteEtude(d, annexes.length > 0)
    if (sorte) {
      const nom = ETUDES[sorte]
      if (!cand) return { txt: '📎 ' + nom.court, ton: 'neutre' }
      if (!etude) return { txt: '⚠ sans emplacement', ton: 'ko', titre: `Le candidat n’est rattaché à aucun emplacement : la ${nom.long} ne peut pas être jointe.` }
      const reel = etudeReelle(sorte, etude)
      if (reel && reel !== sorte) return { txt: '📎 ' + ETUDES[reel].court, ton: 'ok', titre: `Pas de ${nom.long} : l’${ETUDES[reel].long} de ${etude.lieu} est jointe à sa place.` }
      return reel
        ? { txt: '📎 ' + nom.court, ton: 'ok', titre: `${nom.long[0].toUpperCase()}${nom.long.slice(1)} de ${etude.lieu}, jointe` }
        : { txt: '⚠ ' + nom.manque, ton: 'ko', titre: `${etude.lieu} n’a pas de ${nom.long}${sorte === 'pre' ? ' ni d’étude complète ou certifiée' : ''} : Emplacements → Éditer → Études de marché.` }
    }
    if (d.body.includes('data-carte="zone"')) {
      if (!cand) return { txt: '🗺 carte du lieu', ton: 'neutre' }
      if (!carteDe) return { txt: '🗺 carte…', ton: 'neutre' }
      if (carteDe.deZone) return { txt: `🗺 carte · ${carteDe.n} codes`, ton: 'ok', titre: 'La carte de la zone de chalandise et la liste de ses codes postaux' }
      if (carteDe.n) return { txt: `🗺 carte · ${carteDe.n} codes`, ton: 'ok', titre: 'Codes postaux lus dans le texte du territoire. Tracez la zone de l’emplacement pour la garder (« 🗺 Zone de chalandise » sous « Territoire concédé »).' }
      if (carte) return { txt: '⚠ zone à tracer', ton: 'ko', titre: 'La carte montre l’emplacement et ses environs : sa zone de chalandise n’est pas tracée (« 🗺 Zone de chalandise · codes postaux » sous « Territoire concédé »).' }
      if (!oppCand) return { txt: '⚠ sans emplacement', ton: 'ko', titre: 'Le candidat n’est rattaché à aucun emplacement et le territoire ne cite aucun code postal : pas de carte.' }
      return { txt: '⚠ lieu à situer', ton: 'ko', titre: 'L’emplacement n’a ni zone, ni coordonnées, ni code postal : Emplacements → Éditer → « 📍 Localiser par le code postal ».' }
    }
    if (d.body.includes('data-budget')) {
      if (bud === undefined) return { txt: 'référentiel…', ton: 'neutre' }
      if (!bud) return { txt: '⚠ référentiel', ton: 'ko', titre: 'Le compte de résultat du référentiel n’a pas pu être lu (Implantations → Référentiel).' }
      if (!(nombreFr(values.ca_maturite) > 0)) return { txt: '⚠ CA de l’emplacement', ton: 'ko', titre: 'Le CA à maturité vient de l’emplacement : validez son CA potentiel (fiche de l’emplacement → bloc Réseau), sinon le CA plan de son dossier d’implantation ou le CA prévu.' }
      return { txt: '📊 budget 5 ans', ton: 'ok', titre: `CA de la 5e année : ${values.ca_maturite} € HT, ${values.croissance_ca || '7,5'} % par an` }
    }
    if (d.body.includes('data-tfbuddy')) {
      if (tfb === undefined) return { txt: 'TF Buddy…', ton: 'neutre' }
      if (tfb?.ok && tfb.competences.length) return { txt: `🔗 TF Buddy · ${tfb.competences.length}`, ton: 'ok', titre: `Compétences (${tfb.competences.length}) et évaluations (${tfb.formations.length}) lues dans Franchise Buddy${tfb.at ? ` le ${new Date(tfb.at.replace(' ', 'T')).toLocaleString('fr-BE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })}` : ''}${tfb.perime ? ` — dernière lecture : ${tfb.erreur}` : ''}` }
      return { txt: '⚠ liste du modèle', ton: 'neutre', titre: `TF Buddy n’a pas répondu (${tfb?.erreur || 'lecture impossible'}) : l’annexe garde la liste de compétences du modèle.` }
    }
    const av = ANNEXE_VARS.find((a) => a.code === d.code)
    if (av && n > 0 && manqueAnnexe.some((a) => a.code === av.code)) return { txt: '⚠ variables', ton: 'ko', titre: `Variables de l’annexe ${av.no} à compléter (lues dans le certificat) : onglet « Annexe ${av.no} » → « Variables de l’annexe »` }
    if (d.pieceExigee && n === 0) return { txt: '⚠ fichier à déposer', ton: 'ko', titre: `Aucun fichier${(d.annexes?.length ?? 0) ? ` en ${langDoc.toUpperCase()}` : ''} : Registre légal → le document → « Annexe du DIP », ou Paramètres → Documents → Modèles → « ${d.name} » → Pièces jointes` }
    if (n > 0) return { txt: `📎 ${n} pièce${n > 1 ? 's' : ''}${pl.some((p) => p.repli) ? ' · FR' : ''}`, ton: pl.some((p) => p.repli) ? 'neutre' : 'ok', titre: pl.map((a) => `${a.name}${a.lang ? ` (${a.lang.toUpperCase()})` : ''}${a.repli ? ' — version française, pas de version en ' + langDoc.toUpperCase() : ''}`).join(' · ') }
    return { txt: '✓ texte', ton: 'ok' }
  }
  const aFaire = annexes.filter((a) => etat(a).ton === 'ko')
  // Mode express : tout est lu (fiche, valeurs retenues, conditions, emplacement, zone, photos, réseau…)
  // et rien ne manque → la génération part seule, une fois, après un court temps de stabilité.
  const enLecture = termes === null || zones === null || tableCp === null || opps === null || (lireImpls && impls === null)
    || (aCockpit && boutiques === null) || !retenuesLues || !verrouLu || photosEnLecture || (aGuide && guideHtml === undefined)
    || (attendReseau && reseau === undefined) || (aReseau && contours === null) || docs.some((d) => etat(d).txt.endsWith('…'))
  const pretAGenerer = !busy && !bloque && !verrou && !!prospect.trim() && !enLecture
  const lanceExpress = useRef(false)
  const empreinteValeurs = JSON.stringify(values)
  useEffect(() => {
    if (!express || lanceExpress.current || !pretAGenerer) return
    const t = window.setTimeout(() => { if (!lanceExpress.current) { lanceExpress.current = true; lancerRef.current() } }, 1200)
    return () => window.clearTimeout(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [express, pretAGenerer, empreinteValeurs])
  // le contrat généré SEUL (étape Signature) emporte l'étude certifiée de l'emplacement : dit sous le formulaire
  const etudeSeul = annexes.length === 0 && docs[0] && sorteEtude(docs[0], false) ? etat(docs[0]) : null

  /** Le nom d'un document du dossier dans la langue du rendu (avant le lieu). */
  const nomDoc = (d: DocTemplate, lg: LangDoc) => d.code === 'avenant-contrat'
    ? (lg === 'nl' ? `Addendum nr. ${(values.avenant_no ?? '').trim() || '?'} — ${prospect}` : `Avenant n° ${(values.avenant_no ?? '').trim() || '?'} — ${prospect}`)
    : `${nomModele(d, lg)} — ${prospect}`
  /** L'ordre d'enregistrement : le document principal d'abord (les annexes le rejoignent à la lecture : `dossiersDe`). */
  const ordreEnregistrement = () => [modele, ...docs.filter((x) => x.id !== modele.id)].filter((x) => docs.includes(x))
  /** Les ids dans l'ordre de `docs` (page de garde, document, annexes) : LE fichier qu'on charge dans DocuSign. */
  const idsDuDossier = (ids: number[]) => {
    const parTpl = new Map(ordreEnregistrement().map((d, i) => [d.id, ids[i]]))
    return docs.map((d) => parTpl.get(d.id)).filter((x): x is number => x != null)
  }

  const generer = async () => {
    if (busy || bloque || verrou || !prospect.trim() || photosEnLecture) return
    setBusy(true)
    idsClasses.current = []
    nbNlClasses.current = 0
    pdfFr.current = null
    // Ce qui a été saisi est retenu pour ce candidat (le contrat, plus tard, reprend les mêmes termes).
    // Une variable lue sur la fiche (téléphone…) mais tapée ici parce que la fiche était vide
    // est retenue aussi : le contrat la reprendra.
    const manuelles = Object.fromEntries(vars.filter((v) => (v.source === 'manual' || !(auto(v.source) ?? '').trim()) && !v.key.startsWith('avenant_')).map((v) => [v.key, values[v.key] ?? '']))
    await retenirDocValeurs(prospect, manuelles)
    // Ce que la fiche n'avait pas retourne sur la fiche : téléphone, sexe (de la civilité), naissance,
    // domicile, nationalité, situation matrimoniale.
    if (cand && onFiche) {
      const patch: PatchFiche = {}
      const tel = (values.telephone ?? '').trim()
      if (tel && !(cand.phone ?? '').trim()) patch.phone = tel
      const civ = (values.civilite ?? '').trim().toLowerCase()
      if (!cand.gender && (civ === 'madame' || civ === 'monsieur')) patch.gender = civ === 'madame' ? 'femme' : 'homme'
      if (!cand.naissanceDate) {
        const n = lireNaissance(values.naissance ?? '')
        if (n) { patch.naissanceDate = n.date; if (n.lieu && !(cand.naissanceLieu ?? '').trim()) patch.naissanceLieu = n.lieu }
      }
      const adr = (values.adresse_domicile ?? '').trim()
      if (adr && !(cand.adresse ?? '').trim()) patch.adresse = adr
      const nat = lireNationalite(values.nationalite ?? '')
      if (nat && !(cand.nationalite ?? '').trim()) patch.nationalite = nat
      const sit = lireSituation(values.situation_matrimoniale ?? '')
      if (sit && !(cand.situationMatrimoniale ?? '').trim()) patch.situationMatrimoniale = sit
      // Deuxième personne tapée ici : l'interrupteur et chaque champ VIDE de la fiche se remplissent.
      if ((values.deuxieme_personne ?? '').trim().toLowerCase() === 'oui') {
        const avant: Personne2 = cand.personne2 ?? {}
        const p: Personne2 = { ...avant }
        const v = (k: string) => (values[k] ?? '').trim()
        const civ = v('civilite_2').toLowerCase()
        p.actif = true   // un dossier généré à deux : la fiche le dit aussi
        if (!(avant.civilite ?? '').trim() && (civ === 'madame' || civ === 'monsieur')) p.civilite = civ === 'madame' ? 'Madame' : 'Monsieur'
        if (!(avant.nom ?? '').trim() && v('nom_2')) p.nom = v('nom_2')
        if (!avant.naissanceDate) { const n = lireNaissance(v('naissance_2')); if (n) { p.naissanceDate = n.date; if (n.lieu && !(avant.naissanceLieu ?? '').trim()) p.naissanceLieu = n.lieu } }
        if (!(avant.adresse ?? '').trim() && v('adresse_domicile_2')) p.adresse = v('adresse_domicile_2')
        if (!(avant.email ?? '').trim() && v('email_2')) p.email = v('email_2')
        if (!(avant.telephone ?? '').trim() && v('telephone_2')) p.telephone = v('telephone_2')
        if (JSON.stringify(p) !== JSON.stringify(avant)) patch.personne2 = p
      }
      if (Object.keys(patch).length) onFiche(cand.name, patch)
    }
    // Les valeurs retenues sont maintenant celles-ci : la passe NL du DIP reprend les MÊMES (n° du DIP, dates…).
    if (estDip && avecNl) setRetenues((r) => ({ ...r, ...manuelles }))
    const ids: number[] = []
    // Le document principal est enregistré le premier (les annexes, page de garde comprise, le
    // rejoignent à la lecture : `dossiersDe`) ; l'ordre du dossier reste celui de `docs`.
    // DIP : cette passe est toujours la française (`lancer` y ramène l'aperçu).
    for (const d of ordreEnregistrement()) {
      const lg = version(d).lang
      const nomLieu = avecLieu(nomDoc(d, lg), lieuDoc)
      const id = await saveDocument({ templateId: d.id, typeId: d.typeId, name: nomLieu, prospect, stageLabel: stageName || null, status: 'genere', body: applyLayout(layout, contenu(d), lg), lang: lg, ...(revision ? { revision: true } : {}) })
      if (id == null) { setBusy(false); window.alert(`Échec de la génération de « ${d.name} » — ${ids.length} document(s) déjà classé(s).`); return }
      ids.push(id)
      idsClasses.current = [...idsClasses.current, id]
    }
    // Le PDF de chaque document, rendu et vérifié TOUT DE SUITE par le serveur (client,
    // 31 oct. 2026 : « un PDF plat et propre avant envoi ») : un échec se voit ici, pas
    // le jour de l'envoi. Les documents restent classés ; l'envoi refusera un document sans PDF.
    const ko: string[] = []
    for (let i = 0; i < ids.length; i++) {
      setPdfAvance(`PDF ${i + 1}/${ids.length}…`)
      const r = await preparerPdf(ids[i])
      if (!r.ok) ko.push(`« ${docs[i]?.name ?? ids[i]} » : ${r.err ?? 'échec'}`)
    }
    setPdfAvance(null)
    setBusy(false)
    if (ko.length) window.alert(`Documents classés, mais ${ko.length} PDF n’ont pas pu être produits — ils ne partiront pas tant que ce n’est pas réglé :\n\n${ko.join('\n')}`)
    // DIP avec la case : le français est classé, la traduction NL suit (passe 2, rendue dans l'état NL de la fenêtre).
    if (estDip && avecNl && !ko.length) {
      pdfFr.current = { ids: idsDuDossier(ids), nom: nomPdfExpress() }
      demarrerNl()
      return
    }
    // Mise à jour express ET DIP adapté (période 3) : la fenêtre reste ouverte et le PDF du dossier se télécharge.
    if ((express || revision) && !ko.length) {
      const fin = { ids: idsDuDossier(ids), pdfs: [{ ids: idsDuDossier(ids), nom: nomPdfExpress() }] }
      setFini(fin)
      void telechargerExpress(fin)
      return
    }
    onDone(ids, prospect, false, estDip && avecNl)
  }

  /** Passe 2 du DIP : la fenêtre passe en NL et attend que tout s'y relise (`pretAGenerer`), puis `passeNl`. */
  const demarrerNl = () => { setErreurNl(''); setLangDoc('nl'); setPhase('attente-nl') }
  /** La traduction NL n'a pas abouti : le FR reste classé (express / version adaptée : son PDF se télécharge seul). */
  const echecNl = (raison: string) => {
    setErreurNl(raison)
    setPhase('erreur-nl')
    if ((express || revision) && pdfFr.current && !fini) {
      const fin = { ids: idsClasses.current, pdfs: [pdfFr.current] }
      setFini(fin)
      void telechargerExpress(fin)
    }
  }
  /** Passe NL : chaque document du dossier, rendu dans l'état NL de la fenêtre, enregistré comme TRADUCTION
   *  (`lang` nl, `traduction` : une annexe ne rejoint que le principal de même langue et de même marque). */
  const passeNl = async () => {
    if (busy || bloque || verrou || !prospect.trim() || photosEnLecture || langDoc !== 'nl') return
    setBusy(true)
    setPhase('nl')
    const ordre = ordreEnregistrement()
    const ids: number[] = []
    for (const d of ordre) {
      const nom = nomTraduit(avecLieu(nomDoc(d, 'nl'), lieuDoc))
      const body = applyLayout(layout, avecMentionTraduction(d.code ?? '', contenu(d)), 'nl')
      const id = await saveDocument({ templateId: d.id, typeId: d.typeId, name: nom, prospect, stageLabel: stageName || null, status: 'genere', body, lang: 'nl', traduction: true, ...(revision ? { revision: true } : {}) })
      if (id == null) {
        // Une traduction partielle deviendrait « la dernière traduction » (envoi du DIP) : ses documents sont retirés.
        const restes: number[] = []
        for (const x of ids) if (!(await deleteDocument(x))) restes.push(x)
        idsClasses.current = idsClasses.current.filter((x) => !ids.includes(x) || restes.includes(x))
        nbNlClasses.current = restes.length
        setBusy(false)
        echecNl(`échec de l’enregistrement de « ${nomModele(d, 'nl')} »${restes.length ? ` (${restes.length} document${restes.length > 1 ? 's' : ''} NL déjà classé${restes.length > 1 ? 's' : ''} n’ont pas pu être retirés : onglet Documents)` : ''}`)
        return
      }
      ids.push(id)
      nbNlClasses.current += 1
      idsClasses.current = [...idsClasses.current, id]
    }
    const ko: string[] = []
    for (let i = 0; i < ids.length; i++) {
      setPdfAvance(`PDF NL ${i + 1}/${ids.length}…`)
      const r = await preparerPdf(ids[i])
      if (!r.ok) ko.push(`« ${nomModele(ordre[i], 'nl')} » : ${r.err ?? 'échec'}`)
    }
    setPdfAvance(null)
    setBusy(false)
    setPhase('idle')
    if (ko.length) window.alert(`Traduction NL classée, mais ${ko.length} PDF n’ont pas pu être produits — ils ne partiront pas tant que ce n’est pas réglé :\n\n${ko.join('\n')}`)
    if ((express || revision) && !ko.length) {
      const nl = { ids: idsDuDossier(ids), nom: nomPdfExpress() + ' (vertaling)' }
      // le FR déjà téléchargé (traduction d'abord en échec, puis réessayée) ne repart pas
      const dejaFr = !!fini
      const fin = { ids: idsClasses.current, pdfs: [...(pdfFr.current ? [pdfFr.current] : []), nl] }
      setFini(fin)
      void telechargerExpress(fin, dejaFr ? fin.pdfs.length - 1 : 0)
      return
    }
    // PDF de la traduction en échec (dit plus haut) : le dossier FR se télécharge quand même, la traduction reste classée.
    if ((express || revision) && ko.length && pdfFr.current && !fini) {
      const fin = { ids: idsClasses.current, pdfs: [pdfFr.current] }
      setFini(fin)
      void telechargerExpress(fin)
      return
    }
    // `onDone` : les ids FR puis NL, dans l'ordre d'enregistrement.
    onDone(idsClasses.current, prospect, nbNlClasses.current > 0)
  }
  /** Le bouton « Générer » (et le mode express). DIP : la passe 1 est TOUJOURS en français — un aperçu en NL repasse
   *  d'abord en FR et attend que tout s'y relise ; la traduction seule ne fait que la passe NL. */
  const lancer = () => {
    if (estDip && traductionSeule) { idsClasses.current = []; nbNlClasses.current = 0; pdfFr.current = null; demarrerNl(); return }
    if (estDip && langDoc !== 'fr') { setLangDoc('fr'); setPhase('attente-fr'); return }
    void generer()
  }
  // Les attentes rappellent la DERNIÈRE version de ces fonctions (l'état NL, pas celui du clic).
  const lancerRef = useRef(lancer)
  lancerRef.current = lancer
  const genererRef = useRef(generer)
  genererRef.current = generer
  const passeNlRef = useRef(passeNl)
  passeNlRef.current = passeNl
  // Attente du français : aperçu repassé en FR, tout relu et stable → passe 1.
  useEffect(() => {
    if (phase !== 'attente-fr' || langDoc !== 'fr' || !pretAGenerer) return
    const t = window.setTimeout(() => { setPhase('idle'); void genererRef.current() }, 1200)
    return () => window.clearTimeout(t)
  }, [phase, langDoc, pretAGenerer, empreinteValeurs])
  /** Tout est relu en NL : sans texte resté en français, la passe NL part seule ; sinon elle attend la relecture
   *  (le bandeau des textes en français et ses outils, puis « Générer la traduction NL »). */
  const suiteNl = () => {
    if (sansNl.length > 0 || enFrancais.length > 0 || refSansNl.length > 0) setPhase('revue-nl')
    else void passeNl()
  }
  const suiteNlRef = useRef(suiteNl)
  suiteNlRef.current = suiteNl
  // Attente du néerlandais : valeurs NL posées, traductions du référentiel lues, tout stable → passe NL (ou relecture).
  useEffect(() => {
    if (phase !== 'attente-nl' || langDoc !== 'nl' || !pretAGenerer || tradNlEnCours > 0) return
    const t = window.setTimeout(() => { suiteNlRef.current() }, 1200)
    return () => window.clearTimeout(t)
  }, [phase, langDoc, pretAGenerer, empreinteValeurs, tradNlEnCours, amenNl, budNl])
  /** Pourquoi une attente n'aboutit pas (lu à l'échéance). */
  const raisonAttente = () => verrou ? texteVerrouDip(verrou)
    : delai || (manque.length ? `il manque : ${manque.slice(0, 6).map((v) => v.label || v.key).join(', ')}${manque.length > 6 ? '…' : ''}`
      : enLecture || tradNlEnCours > 0 ? 'les données du dossier ne se sont pas relues en 2 minutes' : 'délai de 2 minutes dépassé')
  const raisonAttenteRef = useRef(raisonAttente)
  raisonAttenteRef.current = raisonAttente
  const echecNlRef = useRef(echecNl)
  echecNlRef.current = echecNl
  // Délai maximal d'une attente : le NL passe en échec (le FR reste classé, « Réessayer la traduction NL ») ;
  // le FR (aperçu en NL au clic) revient au repos, rien n'est classé.
  useEffect(() => {
    if (phase !== 'attente-fr' && phase !== 'attente-nl') return
    const t = window.setTimeout(() => {
      const r = raisonAttenteRef.current()
      if (phase === 'attente-nl') echecNlRef.current(r)
      else { setPhase('idle'); window.alert(`Le DIP français n’a pas pu être préparé : ${r}`) }
    }, ATTENTE_MAX_MS)
    return () => window.clearTimeout(t)
  }, [phase])
  /** Mode express : le nom du PDF (DIP : « candidat n° DIP - DIP - lieu », celui de l'assistant). */
  const nomPdfExpress = () => modele.code === 'dip'
    ? `${prospect} ${(values.dip_numero ?? '').trim() || 'DIP'} - DIP${revision ? ' adapté' : ''}${lieuDoc ? ' - ' + lieuDoc : ''}`
    : avecLieu(`${nomModele(modele, version(modele).lang)} — ${prospect}`, lieuDoc)
  /** Fin du mode express / version adaptée : tous les ids (FR puis NL) et les PDF du dossier (FR, puis la traduction). */
  const [fini, setFini] = useState<{ ids: number[]; pdfs: { ids: number[]; nom: string }[] } | null>(null)
  const [telech, setTelech] = useState<'' | 'cours' | 'ok' | string>('')
  const telechargerExpress = async (f: { pdfs: { ids: number[]; nom: string }[] }, depuis = 0) => {
    setTelech('cours')
    for (const p of f.pdfs.slice(depuis)) {
      const err = await telechargerPdf(p.ids, p.nom)
      if (err) { setTelech(err); return }
    }
    setTelech('ok')
  }
  // Fermer en route (FR classé, NL en attente ou en échec) : ce qui est classé l'est, la fiche le relit.
  // tout ce qui suit la passe FR : attente, relecture, enregistrement ou échec du NL
  const frClasseEnRoute = phase !== 'idle' && phase !== 'attente-fr' && idsClasses.current.length > 0
  // la case était cochée et aucun document NL n'est classé : la fiche le dit (« Ajouter la traduction NL »)
  const nlManquante = estDip && avecNl && !traductionSeule && nbNlClasses.current === 0
  const fermer = () => { if (fini) onDone(fini.ids, prospect, nbNlClasses.current > 0, nlManquante); else if (frClasseEnRoute) onDone(idsClasses.current, prospect, nbNlClasses.current > 0, nlManquante); else onClose() }
  const imprimerTout = () => {
    const saut = '<div style="break-before:page;page-break-before:always"></div>'
    printAsPdf(avecLieu(`${nomModele(modele, version(modele).lang)}${prospect ? ' — ' + prospect : ''}`, lieuDoc), applyLayout(layout, docs.map(contenu).join(saut), version(modele).lang))
  }
  const ton = (t: 'ok' | 'ko' | 'neutre') => t === 'ok' ? { background: '#E7F2EA', color: VERT } : t === 'ko' ? { background: '#FBF3E6', color: AMBRE } : { background: '#EDE7DE', color: '#5C5852' }
  const dateCourte = (s: string) => { const d = new Date(s.replace(' ', 'T')); return isNaN(d.getTime()) ? s : d.toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit', year: 'numeric' }) }
  /** Une passe du DIP en cours ou en attente : rien d'autre ne se lance. */
  const enCours = busy || phase === 'attente-fr' || phase === 'attente-nl'
  /** Une passe engagée (ou finie) : la case et la langue de l'aperçu ne bougent plus. */
  const figee = busy || phase !== 'idle' || !!fini
  /** La fin, dite dans les bandeaux de l'express et de la version adaptée. */
  const texteFini = (f: { ids: number[]; pdfs: unknown[] }, sinon: string) => {
    const n = f.ids.length, s = n > 1 ? 's' : ''
    return (f.pdfs.length > 1 ? `✓ DIP FR + traduction NL générés — ${n} document${s}` : traductionSeule ? `✓ Traduction NL générée — ${n} document${s}` : sinon)
      + (telech === 'cours' ? ' · PDF en préparation…' : telech === 'ok' ? ` · PDF téléchargé${f.pdfs.length > 1 ? 's' : ''}` : telech ? ` · ⚠ PDF : ${telech}` : '')
  }
  const libelleBouton = phase === 'attente-fr' ? 'Préparation du DIP français…'
    : phase === 'attente-nl' ? 'Préparation de la traduction NL…'
    : phase === 'revue-nl' && !busy ? 'Générer la traduction NL'
    : busy ? (pdfAvance ?? (phase === 'nl' ? 'Traduction NL…' : 'Génération…'))
    : estDip && traductionSeule ? `Générer la traduction NL${annexes.length ? ` du DIP et de ses ${annexes.length} annexes` : ''}`
    : (annexes.length ? `Générer ${nomCourt(modele, modele) === 'DIP' ? 'le DIP' : 'le document'} et ses ${annexes.length} annexes` : docs.length > 1 ? `Générer les ${docs.length} documents` : 'Générer')
      + (signer && !busy ? ' — puis à signer' : '')

  return (
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: '20px 16px' }}>
      <div onClick={() => { if (!busy) fermer() }} style={{ position: 'fixed', inset: 0, background: 'rgba(0,0,0,.42)', backdropFilter: 'blur(2px)' }} />
      <div className="crm-modal-card" style={{ position: 'relative', width: '100%', maxWidth: 'min(1500px, 94vw)', height: 'min(940px, 92vh)', display: 'flex', flexDirection: 'column', background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: 22, boxShadow: '0 30px 60px -20px rgba(0,0,0,.4)', fontFamily: FONT }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 12, flex: '0 0 auto' }}>
          <div style={{ fontSize: '18px', fontWeight: 400, flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
            Générer — {modele.name}{fixe ? ` · ${fixe.name}` : ''}
          </div>
          <div role="group" aria-label="Langue du document" title={`Langue du document — celle de la fiche du candidat : ${cand?.lang === 'nl' ? 'néerlandais' : cand?.lang === 'en' ? 'anglais (pas de version anglaise : français)' : 'français'}`}
            style={{ display: 'inline-flex', background: '#EDE7DE', borderRadius: 7, padding: 3, gap: 2, flex: '0 0 auto' }}>
            {(['fr', 'nl'] as const).map((l) => (
              <button key={l} type="button" aria-pressed={langDoc === l} disabled={figee && langDoc !== l} onClick={() => setLangDoc(l)}
                style={{ border: 'none', borderRadius: 6, padding: '5px 12px', fontSize: '12px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT, background: langDoc === l ? '#fff' : 'transparent', color: langDoc === l ? '#1C1A17' : '#7A736A', boxShadow: langDoc === l ? '0 1px 2px rgba(34,34,34,.14)' : 'none' }}>
                {l.toUpperCase()}
              </button>
            ))}
          </div>
          {estDip && (traductionSeule
            ? <span title="Le français reste le DIP officiel ; le néerlandais est une traduction, marquée sur chaque page" style={{ fontSize: '12px', color: '#5C5852', fontWeight: 400, flex: '0 0 auto' }}>Traduction NL</span>
            : <label title="Le français reste le DIP officiel ; le néerlandais est une traduction, marquée sur chaque page"
                style={{ display: 'inline-flex', alignItems: 'center', gap: 6, fontSize: '12px', color: '#5C5852', fontWeight: 400, cursor: figee ? 'default' : 'pointer', flex: '0 0 auto', opacity: figee ? 0.6 : 1 }}>
                <input type="checkbox" checked={avecNl} disabled={figee} onChange={(e) => setAvecNl(e.target.checked)} style={{ accentColor: ACCENT, margin: 0 }} />
                Ajouter le DIP en néerlandais (traduction)
              </label>)}
          <button onClick={fermer} disabled={busy} aria-label="Fermer" style={{ ...btn, padding: '6px 11px', fontSize: '15px' }}>✕</button>
        </div>
        {revision && <div role="note" style={{ marginBottom: 12, padding: '10px 14px', borderRadius: 8, background: '#F6EDEE', border: '1px solid rgba(141,29,44,.25)', color: '#8D1D2C', fontSize: 13, flex: '0 0 auto' }}
          title="Le DIP et toutes ses annexes, aux textes d’aujourd’hui ; la mention de la version sur la page de garde et en tête du DIP. Le DIP remis reste dans le dossier, celle-ci devient la dernière version (lecture, PDF). La date de remise et le délai de 31 jours ne changent pas.">
          {fini
            ? <span style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
                <span style={{ flex: '1 1 260px', minWidth: 0 }}>{texteFini(fini, `✓ DIP adapté généré — ${fini.ids.length} document${fini.ids.length > 1 ? 's' : ''}`)}</span>
                <button type="button" disabled={telech === 'cours'} onClick={() => void telechargerExpress(fini)} style={{ ...primary, padding: '7px 14px', opacity: telech === 'cours' ? .6 : 1 }}>{telech === 'cours' ? 'PDF…' : fini.pdfs.length > 1 ? '⬇ Télécharger les PDF' : '⬇ Télécharger le PDF'}</button>
                <button type="button" onClick={fermer} style={btn}>Fermer</button>
              </span>
            : '↻ Version adaptée du DIP · période de relecture'}</div>}
        {express && (() => {
          // Bandeau de la mise à jour express : lecture → génération → PDF ; sinon ce qui l'arrête.
          const raison = verrou ? texteVerrouDip(verrou)
            : delai || (manque.length ? `Il manque : ${manque.slice(0, 6).map((v) => v.label || v.key).join(', ')}${manque.length > 6 ? '…' : ''} — complétez ci-dessous puis « Générer ».` : '')
          const arret = !fini && !busy && !enLecture && !!raison
          const fond = fini ? '#E7F2EA' : arret ? '#FCEBEC' : '#FBF9F5'
          const coul = fini ? VERT : arret ? '#9B2C2C' : '#5C5852'
          return (
            <div role="status" style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', marginBottom: 12, padding: '10px 14px', borderRadius: 8, background: fond, border: '1px solid #E6E0D8', color: coul, fontSize: 13, flex: '0 0 auto' }}>
              <span style={{ flex: '1 1 260px', minWidth: 0 }}>
                {fini ? texteFini(fini, `✓ Mis à jour avec la fiche — ${fini.ids.length} document${fini.ids.length > 1 ? 's' : ''} régénéré${fini.ids.length > 1 ? 's' : ''}`)
                  : busy ? `↻ Mise à jour : ${pdfAvance ?? 'génération…'}`
                  : phase === 'revue-nl' ? '⚠ Traduction NL : textes restés en français à relire, puis « Générer la traduction NL »'
                  : arret ? `⚠ Mise à jour express arrêtée — ${raison}`
                  : '↻ Mise à jour express : lecture de la fiche et des conditions…'}
              </span>
              {fini && <button type="button" disabled={telech === 'cours'} onClick={() => void telechargerExpress(fini)} style={{ ...primary, padding: '7px 14px', opacity: telech === 'cours' ? .6 : 1 }}>{telech === 'cours' ? 'PDF…' : fini.pdfs.length > 1 ? '⬇ Télécharger les PDF' : '⬇ Télécharger le PDF'}</button>}
              {fini && <button type="button" onClick={fermer} style={btn}>Fermer</button>}
            </div>
          )
        })()}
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

            <div style={{ fontSize: '11px', letterSpacing: '.12em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400, margin: '2px 0 8px' }}>Variables</div>
            <div style={{ display: 'flex', flexDirection: 'column', gap: 9 }}>
              {vars.length === 0 && <div style={{ fontSize: '12.5px', color: '#B8B2A8' }}>Aucune variable.</div>}
              {(() => {
                const champ = (v: VarDossier) => {
                const k = v.key
                if (PERSONNE_2.includes(k) && !deux) return null
                const a = auto(v.source)
                const val = values[k] ?? ''
                const req = requise(v)
                const vide = req && !val.trim()
                const p = propose(v)
                const src = p.val === val ? p.src : ''
                const cond = CLES_CONDITIONS.has(k)
                const ORIG: Record<string, [string, string]> = {
                  fiche: ['fiche', 'Lu sur la fiche du candidat'],
                  'DIP + 31 j': ['DIP + 31 j', 'Date de remise / signature du DIP + 31 jours (art. X.27) — modifiable'],
                  'ce candidat': ['ce candidat', 'Valeur déjà retenue pour ce candidat (son DIP)'],
                  lieu: ['📍 lieu', 'Condition adaptée pour son emplacement (Légal → Contrats → Conditions du contrat)'],
                  zone: ['🗺 zone', 'Zone de chalandise de son emplacement'],
                  emplacement: ['📍 emplacement', caEmpl?.quoi ?? 'CA de son emplacement'],
                  'réseau': ['réseau', 'Condition du réseau (Légal → Contrats → Conditions du contrat)'],
                  'défaut': ['défaut', 'Valeur par défaut du modèle : elle se fixe dans Légal → Contrats → Conditions du contrat'],
                  'lieu (FR)': ['📍 lieu · FR', 'Condition adaptée pour son emplacement, sans version néerlandaise : elle s’écrit en français dans le document NL (Conditions du contrat → version NL)'],
                  'réseau (FR)': ['réseau · FR', 'Condition du réseau sans version néerlandaise : elle s’écrit en français dans le document NL (Conditions du contrat → version NL)'],
                  'défaut (FR)': ['défaut · FR', 'Valeur par défaut sans version néerlandaise : elle s’écrit en français dans le document NL'],
                  Cockpit: ['Cockpit', `${boutiques?.pointsVente ?? 0} boutiques actives (Cockpit) : ${(boutiques?.boutiques ?? []).map((b) => b.nom + (b.franchise ? ' · franchise' : '')).join(', ')}${boutiques?.lu ? ' — lu le ' + dateCourte(boutiques.lu) : ''}`],
                }
                const o = src ? ORIG[src] : undefined
                const zoneN = k === 'territoire' ? (zoneOpp?.cps.length ?? 0) : 0
                const cockpitKo = !!CLES_COCKPIT[k] && aCockpit && boutiques != null && !duCockpit[k]
                return (
                  <div key={k}>
                    <label style={{ ...label, display: 'flex', gap: 6, alignItems: 'baseline' }} title={'Utilisée dans : ' + v.docs.join(', ')}>
                      <span style={{ flex: 1, minWidth: 0 }}>{v.label || k}{req && k !== 'deuxieme_personne' && <span style={{ color: ACCENT }}> *</span>}</span>
                      {a === null && o && (
                        <span style={{ fontSize: '10px', color: ['lieu', 'zone', 'emplacement'].includes(src) ? ACCENT : '#7A736A', fontWeight: 400, flex: '0 0 auto' }} title={o[1]}>{o[0]}</span>
                      )}
                      {docs.length > 1 && <span style={{ fontSize: '10px', color: '#B8B2A8', flex: '0 0 auto' }}>{v.docs.length > 2 ? `${v.docs.length} documents` : v.docs.join(' · ')}</span>}
                    </label>
                    {k === 'deuxieme_personne'
                      ? <button type="button" role="switch" aria-checked={deux} onClick={() => setValues((x) => ({ ...x, deuxieme_personne: deux ? 'non' : 'oui' }))}
                          style={{ display: 'inline-flex', alignItems: 'center', gap: 10, border: 'none', background: 'none', padding: 0, cursor: 'pointer', fontFamily: FONT, fontSize: '13px', color: '#1C1A17', textAlign: 'left' }}>
                          <span style={{ width: 46, height: 27, borderRadius: 12, background: deux ? ACCENT : '#E6E0D8', position: 'relative', flex: '0 0 auto', transition: 'background .15s' }}>
                            <span style={{ position: 'absolute', top: 2, left: deux ? 21 : 2, width: 23, height: 23, borderRadius: '50%', background: '#fff', boxShadow: '0 1px 3px rgba(0,0,0,.25)', transition: 'left .15s' }} />
                          </span>
                          {deux ? 'Oui — deux personnes' : 'Non — une seule personne'}
                        </button>
                      : k === 'ca_maturite'
                        ? <button type="button" onClick={versEmplacement} disabled={!oppId || !onEmplacement}
                            title={!oppCand ? undefined : caEmpl ? caEmpl.quoi + (onEmplacement ? ' — modifier sur l’emplacement' : '') : 'À renseigner sur l’emplacement : son CA potentiel (bloc Réseau), sinon le CA plan de son dossier d’implantation'}
                            style={{ ...input, display: 'flex', alignItems: 'center', gap: 8, textAlign: 'left', background: '#FBF9F5', cursor: oppId && onEmplacement ? 'pointer' : 'default', borderColor: vide ? 'rgba(141,29,44,.45)' : 'rgba(34,34,34,.1)' }}>
                            <span style={{ flex: 1, minWidth: 0, color: vide ? ACCENT : '#1C1A17', fontWeight: vide ? 400 : 400 }}>
                              {val ? `${Math.round(nombreFr(val)).toLocaleString('fr-BE')} € HT par an` : !oppCand ? 'Candidat sans emplacement : rattachez-le d’abord' : 'À renseigner sur l’emplacement →'}
                            </span>
                            {oppId && onEmplacement && !vide && <span aria-hidden style={{ flex: '0 0 auto', width: 18, textAlign: 'center', color: '#7A736A' }}>✎</span>}
                          </button>
                      : cond
                        ? <button type="button" onClick={() => versConditions(k)} disabled={!onConditions}
                            title={!onConditions ? undefined : vide ? 'À fixer dans Légal → Contrats → Conditions du contrat' : 'Modifier dans Légal → Contrats → Conditions du contrat'}
                            style={{ ...input, display: 'flex', alignItems: 'center', gap: 8, textAlign: 'left', background: '#FBF9F5', cursor: onConditions ? 'pointer' : 'default', borderColor: vide ? 'rgba(141,29,44,.45)' : 'rgba(34,34,34,.1)' }}>
                            <span style={{ flex: 1, minWidth: 0, whiteSpace: 'pre-line', color: vide ? ACCENT : '#1C1A17', fontWeight: vide ? 400 : 400 }}>{val || 'À fixer dans les Conditions du contrat →'}</span>
                            {onConditions && !vide && <span aria-hidden style={{ flex: '0 0 auto', width: 18, textAlign: 'center', color: '#7A736A' }}>✎</span>}
                          </button>
                        : (k === 'civilite' || k === 'civilite_2')
                          ? <select style={{ ...input, appearance: 'auto', borderColor: vide ? 'rgba(141,29,44,.45)' : 'rgba(34,34,34,.14)' }} value={val} onChange={(e) => setValues((x) => ({ ...x, [k]: e.target.value }))}>
                              {!CIVILITES.includes(val) && <option value={val}>{val || '— choisir —'}</option>}
                              {CIVILITES.map((c) => <option key={c} value={c}>{c}</option>)}
                            </select>
                          : choix[k]
                            ? <select style={{ ...input, appearance: 'auto' }} value={val} onChange={(e) => setValues((x) => ({ ...x, [k]: e.target.value }))}>
                                {!choix[k].includes(val) && <option value={val}>{val || '— choisir —'}</option>}
                                {choix[k].map((c) => <option key={c} value={c}>{c}</option>)}
                              </select>
                            : k.endsWith('_texte') || k === 'territoire'
                              ? <textarea rows={k === 'territoire' ? 3 : 8} style={{ ...input, resize: 'vertical', lineHeight: 1.45, borderColor: vide ? 'rgba(141,29,44,.45)' : 'rgba(34,34,34,.14)' }}
                                  value={val} onChange={(e) => setValues((x) => ({ ...x, [k]: e.target.value }))} />
                              : estVarDate(k) && (a === null || a === '')
                                ? <FrDateInput style={{ ...input, borderColor: vide ? 'rgba(141,29,44,.45)' : 'rgba(34,34,34,.14)' }} ariaLabel={v.label}
                                    value={(() => { const d = dateFr(val); return d && !isNaN(d.getTime()) ? isoDe(d) : '' })()}
                                    onChange={(iso) => setValues((x) => ({ ...x, [k]: iso ? dateLongue(iso, langDoc === 'nl' ? 'nl' : 'fr') : defautDe(v, langDoc) }))} />
                                : k === 'lieu_remise'
                                  ? <>
                                      <input list="gen-lieux-remise" style={{ ...input, borderColor: vide ? 'rgba(141,29,44,.45)' : 'rgba(34,34,34,.14)' }} placeholder={LIEU_REMISE_DEFAUT[langDoc === 'nl' ? 'nl' : 'fr']}
                                        value={val} onChange={(e) => setValues((x) => ({ ...x, [k]: e.target.value }))} title="Les lieux déjà utilisés pour une remise ; un nouveau lieu tapé ici s'y ajoute à la génération" />
                                      <datalist id="gen-lieux-remise">
                                        {[LIEU_REMISE_DEFAUT[langDoc === 'nl' ? 'nl' : 'fr'], ...lieuxRemise].filter((x, i, l) => l.indexOf(x) === i).map((x) => <option key={x} value={x} />)}
                                      </datalist>
                                    </>
                                  : <input style={{ ...input, background: a !== null && a !== '' ? '#EDE7DE' : '#fff', borderColor: vide ? 'rgba(141,29,44,.45)' : 'rgba(34,34,34,.14)' }}
                                      value={val} onChange={(e) => setValues((x) => ({ ...x, [k]: e.target.value }))} />}
                    {cockpitKo && <div style={{ fontSize: '11.5px', color: AMBRE, marginTop: 4 }}>⚠ {boutiques?.ok ? 'Le Cockpit ne dit pas quelles boutiques sont franchisées' : 'Cockpit injoignable'} : valeur des Conditions du contrat.</div>}
                    {k === 'territoire' && (
                      <div style={{ display: 'flex', gap: 8, alignItems: 'center', marginTop: 6, flexWrap: 'wrap' }}>
                        <button type="button" onClick={() => setZoneOuverte(true)} disabled={!oppCand}
                          style={{ ...btn, padding: '6px 12px', fontSize: '12px', opacity: oppCand ? 1 : .55, cursor: oppCand ? 'pointer' : 'default' }}>
                          🗺 Zone de chalandise · codes postaux{zoneN ? ` (${zoneN})` : ''}
                        </button>
                        {cand && opps && !oppCand && <span style={{ fontSize: '11.5px', color: AMBRE }}>{cand.oppId ? '⚠ Emplacement introuvable.' : '⚠ Candidat sans emplacement : rattachez-le d’abord (fiche → Profil → Emplacement visé).'}</span>}
                      </div>
                    )}
                  </div>
                )
                }
                const conds = vars.filter((v) => CLES_CONDITIONS.has(v.key))
                const nVide = conds.filter((v) => requise(v) && !(values[v.key] ?? '').trim()).length
                return (
                  <>
                    {vars.filter((v) => !CLES_CONDITIONS.has(v.key) && !CLES_ANNEXE.has(v.key)).map(champ)}
                    {conds.length > 0 && (
                      <div style={{ border: '1px solid rgba(34,34,34,.1)', borderRadius: 10, marginTop: 4 }}>
                        <button type="button" onClick={() => setPliCond((x) => !x)} title="Les mêmes pour chaque DIP : elles se règlent dans Légal → Contrats → Conditions du contrat (par lieu si besoin), rien à saisir ici"
                          style={{ display: 'flex', alignItems: 'center', gap: 8, width: '100%', border: 'none', background: 'none', padding: '9px 10px', cursor: 'pointer', fontFamily: FONT, fontSize: '12.5px', color: '#1C1A17', textAlign: 'left' }}>
                          <span style={{ width: 12, flex: '0 0 auto', color: '#7A736A' }}>{pliCond ? '▸' : '▾'}</span>
                          <span style={{ flex: 1, minWidth: 0, fontWeight: 400 }}>Conditions générales du réseau</span>
                          <span style={{ width: 84, flex: '0 0 auto', textAlign: 'center', borderRadius: 6, padding: '2px 6px', fontSize: '11px', fontWeight: 400, ...(nVide ? { background: '#FDF0EF', color: '#B42318' } : { background: '#EDE7DE', color: '#5C5852' }) }}>{nVide ? `${nVide} à fixer` : `${conds.length} ✓`}</span>
                        </button>
                        {!pliCond && <div style={{ padding: '2px 10px 10px', display: 'flex', flexDirection: 'column', gap: 9 }}>{conds.map(champ)}</div>}
                      </div>
                    )}
                  </>
                )
              })()}
            </div>

            {annexes.length > 0 && (
              <>
                <div style={{ fontSize: '11px', letterSpacing: '.12em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400, margin: '18px 0 8px' }}>Annexes générées avec</div>
                <div style={{ border: '1px solid rgba(34,34,34,.1)', borderRadius: 10, overflow: 'hidden' }}>
                  {docs[0]?.body.includes('data-presentation="magasin"') && (() => {
                    const e = etat(docs[0])
                    return (
                      <div style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '7px 10px', fontSize: '12.5px', cursor: 'pointer', background: onglet === 0 ? '#F6EDEE' : '#fff', borderBottom: '1px solid rgba(34,34,34,.06)' }}
                        onClick={() => setOnglet(0)} title="Une page du DIP (chapitre II) : la fiche de l’emplacement en bref et ses photos">
                        <span style={{ width: 22, flex: '0 0 auto', fontWeight: 400, color: '#7A736A' }}>·</span>
                        <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>Présentation du point de vente</span>
                        <span title={e.titre} style={{ width: 128, flex: '0 0 auto', textAlign: 'center', borderRadius: 6, padding: '2px 6px', fontSize: '11px', fontWeight: 400, ...ton(e.ton) }}>{e.txt}</span>
                        <span style={{ width: 22, flex: '0 0 auto' }} />
                      </div>
                    )
                  })()}
                  {annexes.map((d, i) => {
                    const e = etat(d)
                    return (
                      <div key={d.id} style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '7px 10px', borderTop: i ? '1px solid rgba(34,34,34,.06)' : 'none', fontSize: '12.5px', cursor: 'pointer', background: onglet === i + 1 ? '#F6EDEE' : '#fff' }}
                        onClick={() => setOnglet(i + 1)}>
                        <span style={{ width: 22, flex: '0 0 auto', fontWeight: 400, color: '#7A736A' }}>{d.annexeNo ?? '·'}</span>
                        <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{d.name.replace(/^DIP · Annexe \d+ — /, '')}</span>
                        <span title={e.titre} style={{ width: 128, flex: '0 0 auto', textAlign: 'center', borderRadius: 6, padding: '2px 6px', fontSize: '11px', fontWeight: 400, ...ton(e.ton) }}>{e.txt}</span>
                        <span style={{ width: 22, flex: '0 0 auto', textAlign: 'center' }}>
                          {piecesDeLangue(d.annexes, langDoc).length > 0 && <a href={urlPiece('tf:' + piecesDeLangue(d.annexes, langDoc)[0].id)} target="_blank" rel="noreferrer" title="Ouvrir la pièce jointe dans un onglet" onClick={(ev) => ev.stopPropagation()} style={{ textDecoration: 'none' }}>👁</a>}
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
                    style={{ border: 'none', borderRadius: 8, padding: '5px 10px', fontSize: '12px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT, background: onglet === i ? ACCENT : '#EDE7DE', color: onglet === i ? '#fff' : '#1C1A17' }}>
                    {nomCourt(d, modele)}
                  </button>
                ))}
              </div>
            )}
            {(() => {
              // L'annexe qui porte des fichiers (certificats, bilans…) : le FICHIER lui-même, dans
              // la langue du document (client, 1er nov. 2026 : « vraiment montrer les annexes en
              // PDF, de la langue du candidat ») ; la page de l'annexe reste à un clic.
              const d = docs[Math.min(onglet, docs.length - 1)]
              // Les fichiers du modèle (tf:) puis l'étude de marché de l'emplacement qu'il emporte —
              // l'annexe 4 = la pré-étude du Scouting (client, 1er nov. 2026 : « c'est la pré-étude ») ;
              // chaque fichier porte « Annexe n° … » en haut de ses pages (posé par le serveur).
              const sorteE = d ? sorteEtude(d, annexes.length > 0) : ''
              const reelE = etudeReelle(sorteE, etude)
              const etudeKey = reelE && cand?.oppId != null ? `etude:${cand.oppId}${reelE === 'full' ? '' : ':' + reelE}` : ''
              const pl: { id: string; key: string; name: string; lang?: string; repli?: boolean }[] = [
                ...(d ? piecesDeLangue(d.annexes, langDoc) : []).map((p) => ({ id: 'tf' + p.id, key: 'tf:' + p.id, name: p.name, lang: p.lang, repli: p.repli })),
                ...(etudeKey && reelE ? [{ id: etudeKey, key: etudeKey, name: `${ETUDES[reelE].long[0].toUpperCase()}${ETUDES[reelE].long.slice(1)}${reelE === 'pre' ? ' (Scouting)' : ''}${reelE !== sorteE ? ' (à la place de la pré-étude)' : ''} — ${etude?.lieu ?? ''}` }] : []),
              ]
              const v = pl.length && vuePiece >= 0 ? pl[Math.min(vuePiece, pl.length - 1)] : null
              const puce = (actif: boolean): React.CSSProperties => ({ border: 'none', borderRadius: 8, padding: '4px 9px', fontSize: '11.5px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT, background: actif ? '#1C1A17' : '#EDE7DE', color: actif ? '#fff' : '#1C1A17', maxWidth: 260, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' })
              return (
                <>
                  {(pl.length > 0 || ANNEXE_VARS.some((a) => a.code === d?.code)) && (
                    <div style={{ display: 'flex', gap: 5, flexWrap: 'wrap', alignItems: 'center', marginBottom: 8, flex: '0 0 auto' }}>
                      {(() => {
                        const av = ANNEXE_VARS.find((a) => a.code === d?.code)
                        if (!av) return null
                        const cles = av.champs.filter((c) => !c.cle.endsWith('.nl'))
                        const ok = cles.filter((c) => (duReseau[c.cle] ?? '').trim()).length
                        return <button type="button" onClick={() => setAnnexeVars(av.code)} title="Les données de l’annexe (les mêmes pour chaque DIP), lues dans le certificat"
                          style={{ ...puce(false), fontWeight: 400, ...(ok < cles.length ? { background: '#FDF0EF', color: '#B42318' } : {}) }}>⚙ Variables de l’annexe {ok}/{cles.length}</button>
                      })()}
                      {pl.map((p, k) => (
                        <button key={p.id} onClick={() => setVuePiece(k)} style={puce(vuePiece === k || (vuePiece >= pl.length && k === pl.length - 1))} title={p.name}>
                          📄 {p.name}{p.lang ? ` · ${p.lang.toUpperCase()}` : ''}
                        </button>
                      ))}
                      <button onClick={() => setVuePiece(-1)} style={puce(vuePiece < 0)}>Page de l’annexe</button>
                      {v && <a href={urlPiece(v.key) + (langDoc === 'nl' ? '&lang=nl' : '')} target="_blank" rel="noreferrer" style={{ fontSize: '11.5px', color: '#5C5852', marginLeft: 'auto', textDecoration: 'none' }}>↗ Ouvrir dans un onglet</a>}
                    </div>
                  )}
                  {v?.repli && <div style={{ fontSize: '11.5px', color: AMBRE, marginBottom: 6, flex: '0 0 auto' }}>⚠ Version française : pas de version en {langDoc.toUpperCase()} pour ce fichier (Registre légal → « Version NL »).</div>}
                  {sorteE && cand && !etudeKey && (
                    <div style={{ fontSize: '12px', color: '#B42318', background: '#FDF0EF', border: '1px solid rgba(180,35,24,.2)', borderRadius: 8, padding: '7px 10px', marginBottom: 8, flex: '0 0 auto' }}>
                      ⚠ {cand.oppId == null ? `Le candidat n’est rattaché à aucun emplacement : la ${ETUDES[sorteE].long} ne peut pas être jointe.` : `${etude?.lieu ?? 'L’emplacement'} n’a pas de ${ETUDES[sorteE].long}`}
                      {cand.oppId != null && sorteE === 'pre' && ' : Emplacements → Éditer → « 🔎 Estimer (Scouting) » → « Créer la pré-étude (PDF) ».'}
                      {cand.oppId != null && sorteE !== 'pre' && ' : Emplacements → Éditer → Études de marché.'}
                      {cand.oppId != null && onEmplacement && <button type="button" onClick={() => onEmplacement(cand.oppId as number, null)} style={{ border: 'none', background: 'none', color: '#B42318', textDecoration: 'underline', cursor: 'pointer', font: 'inherit', padding: 0, marginLeft: 6 }}>Ouvrir l’emplacement →</button>}
                    </div>
                  )}
                  {d?.pieceExigee && pl.length === 0 && <div style={{ fontSize: '12px', color: '#B42318', background: '#FDF0EF', border: '1px solid rgba(180,35,24,.2)', borderRadius: 8, padding: '7px 10px', marginBottom: 8, flex: '0 0 auto' }}>⚠ Aucun fichier déposé{(d.annexes?.length ?? 0) ? ` en ${langDoc.toUpperCase()}` : ''} pour cette annexe : Registre légal → le document → « Annexe du DIP » (ou Paramètres → Documents → « {d.name} » → Pièces jointes).</div>}
                  <div style={{ flex: '1 1 auto', minHeight: 0 }}>
                    {v
                      ? <iframe key={v.id} src={urlPiece(v.key) + (langDoc === 'nl' ? '&lang=nl' : '')} title={v.name} style={{ width: '100%', height: '100%', minHeight: 420, border: '1px solid rgba(34,34,34,.12)', borderRadius: 8, background: '#FBF9F5' }} />
                      : <FitPreview html={html} />}
                  </div>
                </>
              )
            })()}
          </div>
        </div>
        {langDoc === 'nl' && (sansNl.length > 0 || enFrancais.length > 0 || refSansNl.length > 0 || (!!tradCond && tradCond !== 'encours')) && (
          <div style={{ fontSize: '12px', marginTop: 10, flex: '0 0 auto', lineHeight: 1.5, color: AMBRE, background: '#FBF3E6', border: '1px solid rgba(138,98,21,.25)', borderRadius: 8, padding: '8px 12px' }}>
            {sansNl.length > 0 && <div>⚠ Sans version néerlandaise, en français : {sansNl.map((d) => nomCourt(d, modele)).join(' · ')} (Paramètres → Documents → le modèle → NL).</div>}
            {enFrancais.length > 0 && (
              <div>
                <div>⚠ Écrit en français dans le document NL — sa version NL se range dans les Conditions du contrat :</div>
                <div style={{ display: 'grid', gap: 4, marginTop: 6, color: '#1C1A17' }}>
                  {enFrancais.map((v) => (
                    <div key={v.key} className="crm-gd-nlcond" style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
                      <span style={{ flex: '0 0 230px', minWidth: 0 }}>{onConditions
                        ? <button type="button" onClick={() => versConditions(v.key)} title={v.label || v.key} style={{ border: 'none', background: 'none', padding: 0, color: AMBRE, textDecoration: 'underline', cursor: 'pointer', font: 'inherit', textAlign: 'left' }}>{(v.label || v.key).replace(/\s*\(ex\..*$/, '')}</button>
                        : (v.label || v.key).replace(/\s*\(ex\..*$/, '')}</span>
                      <span style={{ flex: '0 0 180px', color: '#7A736A', minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }} title={values[v.key]}>FR : {values[v.key]}</span>
                      <input value={nlSaisie[v.key] ?? ''} onChange={(e) => { const t = e.target.value; setNlSaisie((x) => ({ ...x, [v.key]: t })) }} placeholder="Version NL"
                        style={{ flex: '1 1 220px', minWidth: 0, border: '1px solid #E6E0D8', borderRadius: 8, padding: '5px 8px', font: 'inherit', fontSize: 13, background: '#fff' }} />
                    </div>
                  ))}
                </div>
                <div style={{ display: 'flex', gap: 8, marginTop: 6, flexWrap: 'wrap' }}>
                  <button type="button" disabled={tradCond === 'encours'} onClick={() => { void traduireConditions() }} title="Propose une traduction (DeepL, sinon l’IA ; à défaut une proposition pour les montants). Rien n’est enregistré avant « Enregistrer »." style={{ border: '1px solid #E6E0D8', background: '#fff', color: '#5C5852', borderRadius: 8, padding: '4px 10px', font: 'inherit', fontSize: 12, cursor: 'pointer' }}>{tradCond === 'encours' ? '…' : '✨ Traduire'}</button>
                  <button type="button" disabled={tradCond === 'encours' || !enFrancais.some((v) => (nlSaisie[v.key] ?? '').trim())} onClick={() => { void enregistrerNl() }} title="Range ces versions NL dans les Conditions du contrat : celles du lieu pour une condition adaptée, sinon celles du réseau." style={{ border: '1px solid #E6E0D8', background: '#fff', color: '#5C5852', borderRadius: 8, padding: '4px 10px', font: 'inherit', fontSize: 12, cursor: 'pointer' }}>Enregistrer</button>
                </div>
              </div>
            )}
            {tradCond && tradCond !== 'encours' && <div style={{ marginTop: 4, color: '#1C1A17' }}>{tradCond}</div>}
            {refSansNl.length > 0 && (
              <div style={{ marginTop: sansNl.length || enFrancais.length ? 6 : 0 }}>
                <div>⚠ {refSansNl.length} texte{refSansNl.length > 1 ? 's' : ''} du référentiel (formations, countdown, fidélité, budget) sans néerlandais : en français dans le document.{' '}
                  <button type="button" onClick={() => { void chargerTfbuddy(true).then(() => setRelireRef((n) => n + 1)) }} style={{ border: 'none', background: 'none', padding: 0, color: AMBRE, textDecoration: 'underline', cursor: 'pointer', font: 'inherit' }}>↻ Recomposer</button></div>
                <div style={{ color: '#1C1A17', marginTop: 4 }}>
                  <TraductionsModele key={refSansNl.join('|')} contexte="documents" langInitiale="nl" intro="à traduire ou relire, puis ↻ Recomposer"
                    textes={refSansNl.map((t) => ({ label: t.length > 48 ? t.slice(0, 46) + '…' : t, fr: t }))} />
                </div>
              </div>
            )}
          </div>
        )}
        {phase === 'attente-nl' && !busy && !enLecture && (bloque || !!verrou) && (
          <div role="status" style={{ fontSize: '12px', marginTop: 10, flex: '0 0 auto', lineHeight: 1.5, color: AMBRE }}>⚠ Traduction NL en attente — {raisonAttente()}</div>
        )}
        {phase === 'erreur-nl' && (
          <div role="alert" style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', fontSize: '12.5px', marginTop: 10, flex: '0 0 auto', lineHeight: 1.5, color: '#9B2C2C', fontWeight: 400, background: '#FCEBEC', border: '1px solid rgba(155,44,44,.25)', borderRadius: 8, padding: '8px 12px' }}>
            <span style={{ flex: '1 1 260px', minWidth: 0 }}>{traductionSeule ? 'La traduction NL n’a pas pu être générée' : 'Le DIP français est classé ; la traduction NL n’a pas pu être générée'} : {erreurNl}</span>
            <button type="button" onClick={demarrerNl} style={{ border: '1px solid #E6E0D8', background: '#fff', color: '#5C5852', borderRadius: 8, padding: '6px 12px', font: 'inherit', fontSize: 12.5, cursor: 'pointer', flex: '0 0 auto' }}>Réessayer la traduction NL</button>
          </div>
        )}
        {verrou && (
          <div style={{ fontSize: '12.5px', marginTop: 10, flex: '0 0 auto', lineHeight: 1.5, color: '#9B2C2C', fontWeight: 400, background: '#FCEBEC', border: '1px solid rgba(155,44,44,.25)', borderRadius: 8, padding: '8px 12px' }}>🔒 {texteVerrouDip(verrou)}</div>
        )}
        {etudeSeul && (
          <div title={etudeSeul.titre} style={{ fontSize: '12px', marginTop: 10, flex: '0 0 auto', fontWeight: 400, color: etudeSeul.ton === 'ko' ? AMBRE : etudeSeul.ton === 'ok' ? '#1A6629' : '#5C5852' }}>
            {etudeSeul.titre ? `${etudeSeul.ton === 'ko' ? '⚠ ' : '📎 '}Annexe du contrat : ${etudeSeul.titre}` : etudeSeul.txt}
          </div>
        )}
        {(manque.length > 0 || aFaire.length > 0 || delai) && (
          <div style={{ fontSize: '12px', marginTop: 10, flex: '0 0 auto', lineHeight: 1.5 }}>
            {delai && <div style={{ color: ACCENT, fontWeight: 400 }}>⚠ {delai}</div>}
            {manqueSaisie.length > 0 && <div style={{ color: ACCENT }}>À saisir : {manqueSaisie.map((v) => v.label || v.key).join(' · ')}</div>}
            {manqueEmpl && (
              <div style={{ color: ACCENT }}>À renseigner sur l’emplacement : {oppId && onEmplacement
                ? <button type="button" onClick={versEmplacement} style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, textDecoration: 'underline', cursor: 'pointer', font: 'inherit' }}>CA à maturité ({implCand ? 'CA plan de son dossier d’implantation' : 'CA prévu de l’emplacement'})</button>
                : 'CA à maturité — rattachez d’abord le candidat à un emplacement'}</div>
            )}
            {manqueCond.length > 0 && (
              <div style={{ color: ACCENT }}>À fixer dans les Conditions du contrat : {manqueCond.map((v, i) => (
                <span key={v.key}>{i > 0 && ' · '}{onConditions
                  ? <button type="button" onClick={() => versConditions(v.key)} style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, textDecoration: 'underline', cursor: 'pointer', font: 'inherit' }}>{v.label || v.key}</button>
                  : (v.label || v.key)}</span>
              ))}</div>
            )}
            {manqueAnnexe.length > 0 && (
              <div style={{ color: ACCENT }}>À compléter dans l’annexe : {manqueAnnexe.map((a, i) => (
                <span key={a.code}>{i > 0 && ' · '}<button type="button" onClick={() => setAnnexeVars(a.code)} style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, textDecoration: 'underline', cursor: 'pointer', font: 'inherit' }}>Annexe {a.no} — variables ({a.titre.toLowerCase()})</button></span>
              ))}</div>
            )}
            {aFaire.length > 0 && <div style={{ color: AMBRE }}>⚠ {aFaire.map((a) => `Annexe ${a.annexeNo} : ${etat(a).txt.replace('⚠ ', '')}`).join(' · ')}</div>}
          </div>
        )}
        <div style={{ display: 'flex', gap: 10, marginTop: 12, flex: '0 0 auto', flexWrap: 'wrap' }}>
          <button onClick={() => { if (phase === 'revue-nl') void passeNl(); else lancer() }} disabled={!!fini || enCours || phase === 'erreur-nl' || bloque || !!verrou || !prospect.trim() || photosEnLecture || (aGuide && guideHtml === undefined) || (attendReseau && reseau === undefined) || (aReseau && contours === null)} title={verrou ? texteVerrouDip(verrou) : delai || (manque.length ? 'Des variables obligatoires sont vides' : photosEnLecture ? 'Photos de l’emplacement en cours de lecture' : '')}
            style={{ ...primary, flex: 1, opacity: (enCours || bloque || verrou || !prospect.trim()) ? 0.6 : 1, cursor: (enCours || bloque || verrou) ? 'default' : 'pointer' }}>{libelleBouton}</button>
          <button onClick={imprimerTout} disabled={bloque} title={docs.length > 1 ? 'Le document et ses annexes en un PDF (sans les fichiers joints : ils sont dans le PDF du dossier, « ⬇ PDF » une fois généré)' : 'Aperçu A4 → PDF'}
            style={{ ...btn, opacity: bloque ? 0.6 : 1 }}>🖨 PDF</button>
          <button onClick={fermer} disabled={busy} style={btn}>{fini || frClasseEnRoute ? 'Fermer' : 'Annuler'}</button>
        </div>
      </div>
      {annexeVars && <VariablesAnnexe code={annexeVars} zIndex={zIndex + 10} onClose={() => setAnnexeVars(null)} onSaved={() => { void lireDocTermes().then(setTermes) }} />}
      {zoneOuverte && oppCand && (
        <ZoneDip opp={oppCand} zones={zones ?? []} zIndex={zIndex + 10} onClose={() => setZoneOuverte(false)}
          onSaved={(cps, exclusif) => {
            setZones((zs) => [...(zs ?? []).filter((z) => z.oppId !== oppCand.id), { oppId: oppCand.id, lieu: oppCand.city ?? '', exclusif, cps }])
            setZoneEditee(true)
            setZoneOuverte(false)
          }} />
      )}
    </div>
  )
}
