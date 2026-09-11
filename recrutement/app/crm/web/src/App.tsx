import { useEffect, useMemo, useRef, useState } from 'react'
import {
  STAGES, ZONES, CANDIDATES, CLOSURE_REASONS, PENDING_ZONE, CANDIDATE_SOURCES, AGE_BRACKETS, type Stage, type Candidate, type Note, type Zone, type DocState,
  initials, zoneShort, docLabel, clamp, avatar, status, chip, isSuccessClosure, isAbandoned, stopStage,
  freshness, freshTip, nowDb, sinceLabel, lastTouch,
  isCandidat, isContact, basculeIdx,
  normalizePhases, DEFAULT_PHASES, lireCreneau,
} from './data'
import { dueLabel } from './Priority'
import { StageWizard, type WizCanal, type WizCap } from './StageWizard'
import Repertoire from './Repertoire'
import { ParcoursLigne } from './ParcoursLigne'
import { FicheCandidat } from './FicheCandidat'
import { ReconcileBlock } from './ReconcileBlock'
import { PhasesBlock } from './PhasesBlock'
import { ImmersionTab } from './Immersion'
import { ImmersionForm } from './ImmersionForm'
import { MettreAgenda, libelleCreneau } from './MettreAgenda'
import { RequalifyModal, type RequalifyOutcome } from './Requalify'
import { ActivityLog } from './ActivityLog'
import { StageResendModal } from './StageResend'
import ParcoursBar, { ParcoursLegende } from './ParcoursBar'
import CommandBar, { type Command } from './CommandBar'
import Compose, { type ComposeChoice } from './Compose'
import { directLoginLink, formPublicLink, getState, STATE_UNCHANGED, saveState, currentStateRev, getSession, logout, setUnauthorizedHandler, listOpportunities, archiveOpportunity, libererOpportunity, saveAppointment, listAppointments, getSettings, saveSettings, sendMessage, sendSms, unreadMessages, listStageFiles, stageAttachments, uploadStageFile, deleteStageFile, listMessages, listTemplates, saveTemplate, listDocuments, saveDocument, sendToDocuSign, globalSearch, locationText, listCampaigns, createCandidate, renameCandidate, APPT_TYPES, apptTypeLabel, listStageModules, saveStageModule, deleteStageModule, remapStages, issuePortalAccess, listForms, listFormAnswers, listAnsweredForms, STAGE_MODULE_KINDS, stageModuleKind, polishNote, followupLogs, followupReactivate, followupNext, listReminders, reminderDone, createReminder, type Reminder, type FollowupNext, type FollowupLog, type CrmUser, type DocItem, type Opportunity, type AiSettings, type StageFile, type Message, type DocTemplate, type Appointment, type ApptType, type SearchResult, type AppLocation, type Campaign, type StageModule, type StageModuleKey, type CrmForm, type FormAnswerSet, type MailAttachment } from './api'
import { resolveDocValues, mergeDoc, mergeDocStrict, missingRequired, applyLayout, withDocBreaks, applyMailLayout, textToEmailHtml, mailLinkLabel, mailLinkColors, effectiveVars, sanitizeDocHtml, docFileName, expandDocCharts } from './docmerge'
import LoginGate from './LoginGate'
import Emplacements from './Emplacements'
import Documents, { FitPreview, printAsPdf } from './Documents'
import { tplStageLinks } from './DocSettings'
import Appointments from './Appointments'
import Dashboard from './Dashboard'
import GuideCenter from './Guide'
import Messagerie from './Messagerie'
import Archives from './Archives'
import Analytics from './Analytics'
import SettingsHub, { type SettingsHubTab } from './SettingsHub'
import SettingsGuide from './SettingsGuide'
import FormFillModal from './FormFill'
import { listImmersions, type ImmersionDay } from './api'
import Consultants from './Consultants'
import FrDateTimeInput, { FrDateInput } from './FrDateTimeInput'
import Implantations from './Implantations'
import EcrireGroupe from './EcrireGroupe'
import RetenirCandidat from './RetenirCandidat'

const ACCENT = '#8D1D2C'
const SEARCH_CATS: Record<SearchResult['type'], { label: string; color: string; bg: string }> = {
  candidat: { label: 'Candidat', color: '#8D1D2C', bg: '#F9EEF0' },
  mail: { label: 'Mail', color: '#2E5FA6', bg: '#EAF0F9' },
  contrat: { label: 'Contrat', color: '#6b4420', bg: '#F4EFE8' },
  modele: { label: 'Modèle', color: '#4B3F7A', bg: '#EFEDF6' },
  // La recherche fouille AUSSI les annotations (publiques et privées), la
  // chatbox, les emplacements, les implantations et les rendez-vous.
  note: { label: 'Note', color: '#1A6629', bg: '#E7F2EA' },
  emplacement: { label: 'Emplac.', color: '#8A6215', bg: '#FBF6EC' },
  implantation: { label: 'Implant.', color: '#8A6215', bg: '#F4EFE8' },
  rdv: { label: 'RDV', color: '#2E5FA6', bg: '#EFEDF6' },
}
type View = 'accueil' | 'parcours' | 'repertoire' | 'locations' | 'emplacements' | 'documents' | 'rendezvous' | 'messagerie' | 'archives' | 'analyse' | 'settings' | 'implantations'

// ---- onglets du back office « Paramètres » (#3) ----
type SettingsTab = 'etapes' | SettingsHubTab | 'consultants' | 'localisation'
// `adminOnly` : onglet réservé aux administrateurs (gestion des consultants + journal).
const SETTINGS_TABS: { key: SettingsTab; label: string; icon: React.ReactNode; adminOnly?: boolean }[] = [
  { key: 'etapes', label: 'Étapes du parcours', icon: <><path d="M9 11l3 3L22 4" /><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11" /></> },
  { key: 'formulaires', label: 'Formulaires', icon: <><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2" /><rect x="9" y="3" width="6" height="4" rx="1" /></> },
  { key: 'videotheque', label: 'Vidéos & documents', icon: <><rect x="2" y="4" width="20" height="16" rx="2" /><path d="m10 9 5 3-5 3z" /></> },
  { key: 'documents', label: 'Documents', icon: <><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><path d="M14 2v6h6" /><path d="M9 13h6M9 17h6" /></> },
  { key: 'general', label: 'Paramètres généraux', icon: <><circle cx="12" cy="12" r="3" /><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z" /></> },
  { key: 'integrations', label: 'Intégrations', icon: <><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71" /><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71" /></> },
  { key: 'autres', label: 'Autres paramètres', icon: <><path d="M12 2 2 7l10 5 10-5-10-5Z" /><path d="m2 17 10 5 10-5" /><path d="m2 12 10 5 10-5" /></> },
  { key: 'localisation', label: 'Localisation', icon: <><path d="M3 21h18M5 21V7l7-4 7 4v14" /><path d="M9 21v-6h6v6" /></> },
  { key: 'consultants', label: 'Consultants', adminOnly: true, icon: <><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" /><circle cx="9" cy="7" r="4" /><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13A4 4 0 0 1 16 11" /></> },
]

/** Les six haltes du panneau d'étape — une question par halte. Les titres sont
 *  courts pour que le fil tienne sur une ligne ; le détail est en info-bulle. */
const STAGE_TABS = [
  { t: "L'étape", d: 'Nom, rôle dans le parcours, durée indicative' },
  { t: 'Envois', d: 'Canaux de notification et modèle d’e-mail' },
  { t: 'Attendus', d: 'Documents à fournir, annexes, micro-modules' },
  { t: 'Rendez-vous', d: 'Rendez-vous requis à cette étape' },
  { t: 'Relances', d: 'Relances automatiques et délais d’inactivité' },
]
/** Canaux prévenant le candidat à la validation d'une étape. */
const STAGE_CANAUX = [
  { key: 'notifyEmail' as const, icone: '✉', nom: 'E-mail', aide: "Le modèle ci-dessous part à la validation, avec ses annexes." },
  { key: 'notifySms' as const, icone: '💬', nom: 'SMS', aide: 'Texte court, au numéro de la fiche. Via SMSAPI.' },
]

// ---- variables de fusion des e-mails d'étape ----
const firstName = (name: string) => (name || '').trim().split(/\s+/)[0] || ''
const VAR_RE = /\{\{\s*([\w.-]+)\s*\}\}|\{\s*([\w.-]+)\s*\}/g
/** Remplace {clé} / {{clé}} par les valeurs (laisse tel quel si inconnue). */
const applyVars = (text: string, vars: Record<string, string>): string =>
  (text || '').replace(VAR_RE, (m, a, b) => { const k = a ?? b; return k in vars ? vars[k] : m })
/** Variables réellement présentes dans un modèle — même lecture que applyVars,
 *  donc {mdp}, {{mdp}} et { mdp } sont reconnus de la même façon. */
const varsUsed = (text: string): Set<string> => {
  const out = new Set<string>()
  for (const m of (text || '').matchAll(VAR_RE)) out.add(m[1] ?? m[2])
  return out
}
/**
 * Les trous d'un modèle, avant de l'envoyer.
 *
 * `{rdv_date}` sans rendez-vous planifié ne laisse pas un blanc discret : il
 * laisse une phrase fausse — « votre rendez-vous du  à  » — et c'est le
 * candidat qui la lit. Une variable inconnue (une faute de frappe, ou une
 * variable non activée sur l'étape) part pire encore : telle quelle, accolades
 * comprises. On les compte AVANT l'envoi, pas dans la boîte du candidat.
 */
const trousDuModele = (texte: string, vars: Record<string, string>): { vides: string[]; brutes: string[] } => {
  const vides: string[] = []; const brutes: string[] = []
  for (const k of varsUsed(texte)) {
    if (!(k in vars)) brutes.push(k)
    else if ((vars[k] ?? '').trim() === '') vides.push(k)
  }
  return { vides: vides.sort(), brutes: brutes.sort() }
}
const buildVars = (c: Candidate, stage: Stage, settings: AiSettings | null, appt?: Appointment | null): Record<string, string> => {
  const at = appt ? new Date(appt.startsAt.replace(' ', 'T')) : null
  // Responsable du site : celui du lieu du prochain rendez-vous (Paramètres →
  // Lieux). Le lieu du RDV peut être « Nom — adresse » ou l'un des deux seuls.
  const apptLoc = (appt?.location || '').trim().toLowerCase()
  const site = apptLoc
    ? (settings?.apptLocations ?? []).find((l) => {
        const lab = (l.label || '').trim().toLowerCase(); const adr = (l.address || '').trim().toLowerCase()
        return (lab !== '' && apptLoc.includes(lab)) || (adr !== '' && apptLoc.includes(adr))
      })
    : undefined
  return {
    responsable_site: site?.manager || '',
    tel_responsable_site: site?.managerPhone || '',
    email_responsable_site: site?.managerEmail || '',
    prenom: firstName(c.name),
    nom: c.name,
    email: c.email || '',
    zone: c.zone,
    date: new Date().toLocaleDateString('fr-BE', { day: '2-digit', month: 'long', year: 'numeric' }),
    etape: stage.name,
    // Adresse de l'espace candidat, sans ouvrir/renouveler le compte : la vraie
    // URL (avec identifiants) ne remplace celle-ci que si le modèle utilise {mdp}.
    portail: `${location.origin}/espace-candidat/`,
    email_recruteur: settings?.recruiterEmail || '',
    recruteur: settings?.recruiterEmail || '',
    email_marque: settings?.brandRepEmail || '',
    representant: settings?.brandRepName || '',
    representant_marque: settings?.brandRepName || '',
    // Rendez-vous (#8) — vides tant qu'aucun RDV n'est planifié pour ce candidat.
    rdv_date: at ? at.toLocaleDateString('fr-BE', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' }) : '',
    rdv_heure: at ? at.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' }) : '',
    rdv_type: appt ? apptTypeLabel(appt.apptType) : '',
    rdv_lieu: appt?.location || '',
    rdv_lien: appt?.meetUrl || '',
    rdv_accueil: appt?.hostName || '',
    rdv_telephone: appt?.hostPhone || '',
  }
}
/**
 * Comment réparer un trou, variable par variable.
 *
 * Signaler qu'un e-mail part troué ne suffisait pas : il fallait quitter
 * l'aperçu, retrouver le bon écran, saisir la donnée, revenir. Personne ne le
 * fait — on envoie quand même. Chaque variable dit donc ici où sa valeur
 * s'écrit, pour qu'on la saisisse SANS quitter l'aperçu, et qu'elle soit
 * enregistrée là où elle vit vraiment.
 */
type Remede =
  | { ou: 'rdv' }
  | { ou: 'candidat'; champ: 'email' | 'phone' | 'zone'; label: string; type?: string }
  | { ou: 'reglage'; cle: 'recruiterEmail' | 'brandRepEmail' | 'brandRepName'; label: string; type?: string }
  | { ou: 'lieu' }
  | { ou: 'etape' }
const REMEDES: Record<string, Remede> = {
  // Un rendez-vous : toutes ses variables se remplissent d'un coup, en le posant.
  rdv_date: { ou: 'rdv' }, rdv_heure: { ou: 'rdv' }, rdv_type: { ou: 'rdv' },
  rdv_lieu: { ou: 'rdv' }, rdv_lien: { ou: 'rdv' }, rdv_accueil: { ou: 'rdv' }, rdv_telephone: { ou: 'rdv' },
  // La fiche du candidat.
  email: { ou: 'candidat', champ: 'email', label: 'E-mail du candidat', type: 'email' },
  zone: { ou: 'candidat', champ: 'zone', label: 'Emplacement souhaité' },
  // Les Paramètres → Contacts.
  email_recruteur: { ou: 'reglage', cle: 'recruiterEmail', label: 'E-mail du recruteur', type: 'email' },
  recruteur: { ou: 'reglage', cle: 'recruiterEmail', label: 'E-mail du recruteur', type: 'email' },
  email_marque: { ou: 'reglage', cle: 'brandRepEmail', label: 'E-mail du représentant de la marque', type: 'email' },
  representant: { ou: 'reglage', cle: 'brandRepName', label: 'Nom du représentant de la marque' },
  representant_marque: { ou: 'reglage', cle: 'brandRepName', label: 'Nom du représentant de la marque' },
  // Le responsable d'un site dépend du LIEU du rendez-vous : il se règle dans
  // Paramètres → Lieux, pas ici, sinon on écrirait la même valeur pour tous.
  responsable_site: { ou: 'lieu' }, tel_responsable_site: { ou: 'lieu' }, email_responsable_site: { ou: 'lieu' },
  // Options de l'étape : une case à cocher, pas une donnée.
  formulaire: { ou: 'etape' }, lien_direct: { ou: 'etape' }, mdp: { ou: 'etape' }, portail: { ou: 'etape' },
}

/** Variables reconnues, pour l'aide affichée dans l'éditeur d'étape. */
const STAGE_VARS: { key: string; desc: string }[] = [
  { key: 'prenom', desc: 'Prénom du candidat' },
  { key: 'nom', desc: 'Nom complet du candidat' },
  { key: 'email', desc: 'E-mail du candidat' },
  { key: 'zone', desc: 'Zone / emplacement' },
  { key: 'date', desc: 'Date du jour' },
  { key: 'etape', desc: 'Nom de l’étape' },
  // Identifiants de l'espace candidat : le compte est ouvert (ou son mot de
  // passe renouvelé) au moment où l'e-mail est composé.
  { key: 'mdp', desc: 'Mot de passe de l’espace candidat (renouvelé à chaque envoi)' },
  { key: 'portail', desc: 'Adresse de l’espace candidat' },
  { key: 'formulaire', desc: 'Lien direct vers le questionnaire de l’étape (ajouté tout seul en bouton si absent du modèle)' },
  { key: 'lien_direct', desc: 'Connexion en un clic à l’espace candidat — valable 14 jours, sans réinitialiser son mot de passe (à activer sur l’étape)' },
  { key: 'email_recruteur', desc: 'E-mail du recruteur (Paramètres)' },
  { key: 'email_marque', desc: 'E-mail du représentant de la marque (Paramètres)' },
  { key: 'representant', desc: 'Nom du représentant de la marque (Paramètres)' },
  // Rendez-vous à venir du candidat (renseignés à la validation du RDV).
  { key: 'rdv_date', desc: 'Date du prochain rendez-vous' },
  { key: 'rdv_heure', desc: 'Heure du prochain rendez-vous' },
  { key: 'rdv_type', desc: 'Type de rendez-vous (téléphone, visio, visite)' },
  { key: 'rdv_lieu', desc: 'Lieu du rendez-vous' },
  { key: 'rdv_lien', desc: 'Lien de visioconférence' },
  { key: 'rdv_accueil', desc: "Personne d'accueil" },
  { key: 'rdv_telephone', desc: "Téléphone de la personne d'accueil" },
  // Responsable du site du rendez-vous (Paramètres → Lieux de rendez-vous).
  { key: 'responsable_site', desc: 'Responsable du site du rendez-vous (Paramètres → Lieux)' },
  { key: 'tel_responsable_site', desc: 'Téléphone du responsable de site' },
  { key: 'email_responsable_site', desc: 'E-mail du responsable de site' },
]

/** Prochain rendez-vous actif d'un candidat (le plus proche à venir, sinon le dernier). */
/** Lien « Ajouter à Google Agenda » d'un RDV — rendu en bouton charte dans l'e-mail. */
const gcalUrl = (a: Appointment): string => {
  const p = (n: number) => String(n).padStart(2, '0')
  const f = (d: Date) => `${d.getFullYear()}${p(d.getMonth() + 1)}${p(d.getDate())}T${p(d.getHours())}${p(d.getMinutes())}00`
  const st = new Date(a.startsAt.replace(' ', 'T'))
  const en = a.endsAt ? new Date(a.endsAt.replace(' ', 'T')) : new Date(st.getTime() + 3600_000)
  const q = new URLSearchParams({
    action: 'TEMPLATE', text: a.title || "Rendez-vous — L'Atelier By",
    dates: `${f(st)}/${f(en)}`, ctz: 'Europe/Brussels',
    location: a.location || a.meetUrl || '',
    details: `Rendez-vous L'Atelier By${a.meetUrl ? `\nVisioconférence : ${a.meetUrl}` : ''}`,
  })
  return `https://calendar.google.com/calendar/render?${q.toString()}`
}

function nextAppointment(appts: Appointment[]): Appointment | null {
  const live = appts.filter((a) => a.status !== 'annule')
  if (live.length === 0) return null
  const now = Date.now()
  const toTs = (s: string) => new Date(s.replace(' ', 'T')).getTime()
  const upcoming = live.filter((a) => toTs(a.startsAt) >= now).sort((x, y) => toTs(x.startsAt) - toTs(y.startsAt))
  if (upcoming.length) return upcoming[0]
  return [...live].sort((x, y) => toTs(y.startsAt) - toTs(x.startsAt))[0]
}

/** Templates d'e-mails prédéfinis à l'arrêt du parcours (surchargables via settings.closureTemplates). */
const CLOSURE_TEMPLATES: { name: string; subject: string; body: string }[] = [
  { name: 'Candidature non retenue', subject: "Votre candidature — L'Atelier By",
    body: "Bonjour {prenom},\n\nNous vous remercions pour l'intérêt que vous portez à L'Atelier By et pour le temps consacré à votre candidature.\n\nAprès étude attentive de votre dossier, nous ne sommes pas en mesure d'y donner une suite favorable à ce stade. Nous vous souhaitons beaucoup de réussite dans vos projets.\n\nBien à vous,\nL'équipe recrutement — L'Atelier By" },
  { name: 'Désistement du candidat', subject: "Suite à votre décision — L'Atelier By",
    body: "Bonjour {prenom},\n\nNous prenons note de votre décision de ne pas poursuivre le parcours de franchise L'Atelier By. Nous respectons ce choix et restons à votre disposition si votre projet venait à évoluer.\n\nBien à vous,\nL'équipe L'Atelier By" },
  { name: 'Projet reporté', subject: "Votre projet — L'Atelier By",
    body: "Bonjour {prenom},\n\nComme convenu, nous mettons votre dossier en pause. Recontactez-nous dès que vous souhaiterez reprendre votre projet : nous serons ravis de poursuivre l'aventure avec vous.\n\nBien à vous,\nL'équipe L'Atelier By" },
]

/** Écrans du wizard de la modale d'étape. 'ask' = la question d'entrée ;
 *  'dossier' = tout l'écran d'un coup (consultation d'une étape validée). */
type StageStep = 'ask' | 'valider' | 'rdv' | 'contact' | 'dossier'

interface State {
  view: View
  openIdx: number | null
  openCand: number | null
  stageModalOpen: boolean
  // Étape passée ouverte en consultation/édition dans le panneau (null = étape en cours).
  viewStage: number | null
  noteDraft: string
  notePrivate: boolean
  showClosure: boolean
  closureNote: string
  closureReason: string
  stages: Stage[]
  candidates: Candidate[]
  zones: Zone[]
  opportunities: Opportunity[]
}

const today = () => new Date().toLocaleDateString('fr-BE', { day: '2-digit', month: 'long', year: 'numeric' })

/** Identifie un candidat pour le suivi « déjà vu » : e-mail, ou nom à défaut. */
const candKey = (c: { email?: string; name: string }) => (c.email || c.name).trim().toLowerCase()

/** Libellé d'un emplacement, identique à celui de l'écran Emplacements. */
// Libellé canonique d'un emplacement — IDENTIQUE partout (menu Localisation,
// formulaire manuel, colonnes « Par localisation », portail candidat) : sans
// spot, PAS de tiret orphelin (« Tubize — » ≠ « Tubize » envoyait le candidat
// dans « Non positionnés »).
const oppName = (o: { city: string; spot: string }) => ((o.spot || '').trim() ? `${o.city} — ${o.spot}` : o.city).trim()
// Comparaison tolérante des zones : espaces, casse et tiret final ignorés —
// répare aussi les fiches déjà enregistrées avec l'ancien « Ville — ».
const zoneKey = (z: string) => (z || '').trim().replace(/\s*[—–-]\s*$/, '').toLowerCase()
/** Clé réservée au filtre « lieu » : les dossiers sans emplacement choisi. */
const SANS_LIEU = '\u0000sans-lieu'

export default function App() {
  const [s, setS] = useState<State>({
    view: 'accueil', openIdx: null, openCand: null, stageModalOpen: false, viewStage: null,
    noteDraft: '', notePrivate: true, showClosure: false, closureNote: '', closureReason: '',
    stages: STAGES.map((x) => ({ ...x, docs: x.docs.map((d) => ({ ...d })) })),
    candidates: CANDIDATES.map((c) => ({ ...c, docState: { ...c.docState }, notes: c.notes.map((n) => ({ ...n })) })),
    zones: ZONES.map((z) => ({ ...z })),
    opportunities: [],
  })
  // opportunités : hors de l'état persisté du CRM, elles viennent du portail
  const modalRef = useRef<HTMLDivElement>(null)
  const [auth, setAuth] = useState<'checking' | 'in' | 'out'>('checking')
  const [user, setUser] = useState<CrmUser | null>(null)
  const authRef = useRef(auth); authRef.current = auth
  const [acctOpen, setAcctOpen] = useState(false)
  const [guideOpen, setGuideOpen] = useState(false)
  const [quickNote, setQuickNote] = useState(false)
  const navRef = useRef<HTMLDivElement>(null)
  const acctRef = useRef<HTMLDivElement>(null)
  // Zone « Ajouter une annotation » : focalisée et centrée à l'ouverture de la fiche.
  const noteRef = useRef<HTMLTextAreaElement>(null)
  // Mini bouton ✨ « Corriger » : correction orthographe + mise en forme par l'IA.
  const [notePolishing, setNotePolishing] = useState(false)
  // 🖨 Document de suivi : rendu d'impression dédié + annexes PDF fusionnées.
  const [printSuivi, setPrintSuivi] = useState(false)
  const [annexDocs, setAnnexDocs] = useState<DocItem[]>([])
  const [settings, setSettings] = useState<AiSettings | null>(null)
  const [campaigns, setCampaigns] = useState<Campaign[]>([])
  // file des rappels internes ouverts.
  /** Étape dont on renvoie le message depuis le fil (index), null = fermé. */
  const [resendIdx, setResendIdx] = useState<number | null>(null)
  /** Contact en cours de requalification (nom), null = fermé. */
  const [requal, setRequal] = useState<string | null>(null)
  // « Retenir » : le candidat final d'un emplacement (modale RetenirCandidat).
  const [retenir, setRetenir] = useState<{ cand: Candidate; opp: Opportunity } | null>(null)
  /** Même lieu ? Par identifiant d'abord ; sinon par le libellé complet
   *  (« Namur — Rue de Fer 10 »), sinon par la ville seule (« Namur ») — les
   *  fiches anciennes ne portent souvent que la ville. */
  const memeLieu = (c: Candidate, o: Opportunity) => {
    if (c.oppId) return c.oppId === o.id
    const k = zoneKey(c.zone)
    return k !== '' && (k === zoneKey(oppName(o)) || k === zoneKey(o.city))
  }
  /** L'emplacement d'une fiche : identifiant, puis libellé complet, puis ville. */
  const oppDe = (c: Candidate): Opportunity | null =>
    (c.oppId ? s.opportunities.find((o) => o.id === c.oppId) : undefined)
    ?? s.opportunities.find((o) => zoneKey(c.zone) !== '' && zoneKey(oppName(o)) === zoneKey(c.zone))
    ?? s.opportunities.find((o) => zoneKey(c.zone) !== '' && zoneKey(o.city) === zoneKey(c.zone))
    ?? null
  /** Le parcours ouvert dans la modale unique (index dans s.candidates). */
  const [wizCand, setWizCand] = useState<number | null>(null)
  /** Étape passée consultée dans la fiche (null = l'étape en cours). */
  const [ficheVue, setFicheVue] = useState<number | null>(null)
  const [reminders, setReminders] = useState<Reminder[]>([])
  const [addOpen, setAddOpen] = useState(false)
  /** Bascule contact → candidat qui vient d'avoir lieu : annonce le changement
   *  de contexte (fin de la qualification, début du parcours guidé). */
  const [bascule, setBascule] = useState<{ name: string; stage: string } | null>(null)
  const [stageFiles, setStageFiles] = useState<StageFile[]>([])
  const [stageModules, setStageModules] = useState<StageModule[]>([])
  const reloadStageModules = () => { listStageModules().then(setStageModules) }
  const [unread, setUnread] = useState(0)
  const [candInfoOpen, setCandInfoOpen] = useState(false)
  /** Déplier le bloc identité à la prochaine ouverture de fiche (sinon replié). */
  const openInfoRef = useRef(false)
  /** Étape CONSULTÉE dans la fiche (barre de parcours). null = l'étape en
   *  cours. Consulter n'avance pas le candidat : c'est une lecture. */
  const [ficheStep, setFicheStep] = useState<number | null>(null)
  /** Candidat déplié en pleine page (parcours guidé). Le tiroir reste pour le
   *  détail ; ici on travaille l'étape, au large, sans rien recouvrir. */
  // Chatbox : messages candidats non lus (badge 💬 du pipeline, clé = e-mail) —
  // rafraîchi une fois connecté, puis à l'ouverture ET à la fermeture d'une
  // fiche (l'ouverture acquitte). Avant la connexion : 401, on ne tente rien.
  // Relances : prochaine échéance par candidat (« ⏰ J-x », étapes actives seulement).
  const [fuNext, setFuNext] = useState<Record<string, FollowupNext>>({})
  // « Ouvrir l'implantation » depuis la modale d'un emplacement : le dossier
  // à sélectionner en arrivant sur l'écran Implantations.
  const [implFocus, setImplFocus] = useState<string | null>(null)
  /* Informer tout un emplacement : la tuile porte le bouton, le composeur
     est le même que celui du Répertoire (un seul texte, deux canaux). */
  const [groupe, setGroupe] = useState<{ titre: string; fiches: Candidate[] } | null>(null)
  // Candidat pour lequel l'agenda doit ouvrir un brouillon de rendez-vous —
  // posé par la file du jour, consommé par l'écran Rendez-vous.
  const [apptFocus, setApptFocus] = useState<string | null>(null)
  // Barre de commande (Ctrl/⌘ + K) : atteindre une personne ou un écran, et
  // agir dessus, sans passer par les menus ni les filtres.
  const [cmdOpen, setCmdOpen] = useState(false)
  // Écriture au candidat : entrée unique (fiche, barre de commande, agenda).
  // `null` = fermée ; une chaîne vide = ouverte sans destinataire choisi.
  const [compose, setCompose] = useState<string | null>(null)
  useEffect(() => { if (user) void followupNext().then(setFuNext) }, [user, s.openCand])
  const [candMsgs, setCandMsgs] = useState<Message[]>([])
  const [openStageEmail, setOpenStageEmail] = useState<number | null>(null)
  const [templates, setTemplates] = useState<DocTemplate[]>([])
  const [genBusy, setGenBusy] = useState(false)
  // Panneau d'étape → documents reliés : modèle ouvert dans la visionneuse + saisies manuelles.
  const [openDocTpl, setOpenDocTpl] = useState<number | null>(null)
  const [docVals, setDocVals] = useState<Record<string, string>>({})
  // Bloc « Appel au candidat » de la modale d'étape : anti-double-clic.
  const [callBusy, setCallBusy] = useState(false)
  const [settingsTab, setSettingsTab] = useState<SettingsTab>('etapes')
  const [saveErr, setSaveErr] = useState(false)
  // Un autre consultant a enregistré depuis notre lecture : on suspend
  // l'enregistrement automatique jusqu'à ce que l'utilisateur recharge.
  const [staleConflict, setStaleConflict] = useState(false)
  // Ne PAS réécrire un état qui vient d'être relu du serveur (chargement,
  // rafraîchissement au focus / périodique, reprise après conflit) : sans ce
  // garde-fou, chaque relecture déclenchait une sauvegarde « à blanc » qui
  // incrémentait la révision — et l'onglet d'en face voyait alors un faux
  // conflit à chaque rafraîchissement. Seules les vraies modifications locales
  // doivent enregistrer.
  const skipSave = useRef(false)
  // Sérialisation des enregistrements : jamais deux PUT /state en vol en même
  // temps. Le second partirait avec l'ancienne révision (le premier ne l'a pas
  // encore mise à jour) et se ferait rejeter par son propre travail (409).
  const savingRef = useRef(false)
  const saveAgainRef = useRef(false)
  const [search, setSearch] = useState('')
  const [searchResults, setSearchResults] = useState<SearchResult[]>([])
  const [candAppts, setCandAppts] = useState<Appointment[]>([])
  const [candFuLogs, setCandFuLogs] = useState<FollowupLog[]>([])
  /** Jeton d'évaluation d'immersion présent dans l'URL, lu une seule fois. */
  const [jetonImmersion] = useState(() => /[#&]immersion=([^&]+)/.exec(window.location.hash)?.[1] ?? '')
  const [candFormAnswers, setCandFormAnswers] = useState<FormAnswerSet[]>([])
  /** Journées d'immersion du candidat ouvert — document interne, jamais exposé au candidat. */
  const [candImmersions, setCandImmersions] = useState<ImmersionDay[]>([])
  // Module déplié dans la modale « Étape en cours » (menu déroulant des réponses).
  const [stageModalModuleOpen, setStageModalModuleOpen] = useState<number | null>(null)
  // Visionneuse des réponses d'un formulaire (clic sur une pastille verte).
  const [answersView, setAnswersView] = useState<{ cand: string; set: FormAnswerSet } | null>(null)
  const openAnswers = async (candName: string, email: string, formId: number) => {
    // Fiche ouverte : les réponses sont déjà chargées ; sinon on va les chercher.
    let set = candFormAnswers.find((a) => a.formId === formId)
    if (!set && email) set = (await listFormAnswers(email)).find((a) => a.formId === formId)
    if (set) setAnswersView({ cand: candName, set })
  }
  // Couples « email|formId » déjà remplis, tous candidats — pastilles du Suivi.
  const [answeredForms, setAnsweredForms] = useState<Set<string>>(new Set())
  // Saisie d'un questionnaire PAR LE CONSULTANT (entretien téléphonique) :
  // le candidat n'a pas répondu en ligne, on remplit le formulaire à sa place
  // depuis la modale de validation d'étape.
  const [formFill, setFormFill] = useState<{ form: CrmForm; email: string; cand: string } | null>(null)
  // Périmètre du pipeline. « Suivi » (défaut) = la définition commerciale des
  // candidats en suivi : les A et B y sont toujours, les C et D seulement quand
  // leur rappel arrive à échéance — entre deux rappels, un C dort et n'a rien à
  // faire dans la liste de travail. Les non classés restent visibles : les
  // masquer les rendrait introuvables, donc jamais classables. « Tous » lève la
  // règle pour retrouver n'importe quel dossier actif.
  // Contacts à appeler : dans quel ordre décrocher son téléphone. Par priorité
  // (les A d'abord) quand on rappelle les meilleurs dossiers, par localisation
  // quand on traite une région d'un coup. Le filtre isole une localisation.
  // '' = toutes · '-' = les contacts pas encore classés · sinon le code du palier.
  // Suite d'étape : date ET heure du prochain contact convenu avec le candidat
  // (« YYYY-MM-DDTHH:mm »). L'heure compte autant que le jour : « il rappelle
  // jeudi » ne dit pas s'il faut être joignable le matin ou en fin de journée.
  const [nextContactDate, setNextContactDate] = useState('')
  const [nextBusy, setNextBusy] = useState(false)
  // Wizard de la modale d'étape. On ouvre toujours sur la question « on passe à
  // l'étape suivante ? » : la réponse décide de ce qui s'affiche, au lieu de
  // dérouler trois hauteurs d'écran pour atteindre le rendez-vous ou le rappel.
  // Une étape déjà validée (ou un parcours clos) saute la question : il n'y a
  // rien à décider, on ouvre directement le dossier.
  const [stageStep, setStageStep] = useState<StageStep>('ask')
  // Wizard du panneau d'étape : neuf blocs sur un seul rouleau, personne ne
  // les lisait jusqu'en bas. On repart de la première halte à chaque ouverture.
  const [stageTab, setStageTab] = useState(0)
  const nextDateRef = useRef<HTMLInputElement>(null)
  /** Rappel traité : après le contact téléphonique, l'e-mail de la priorité est
   *  proposé dans la foulée — sauf s'il est déjà parti à ce candidat. */
  const onReminderDone = (id: number) => {
    const r = reminders.find((x) => x.id === id)
    void reminderDone(id).then((rest) => {
      // Un refus serveur ne disait rien : la ligne restait, le clic semblait
      // sans effet, et rien n'indiquait pourquoi. On le dit, sinon « le bouton
      // ne marche pas » est la seule conclusion possible côté consultant.
      if (!rest) {
        showFlash(false, `Le rappel de ${r?.candidate ?? 'ce candidat'} n'a pas pu être marqué comme traité. Rechargez la page (Ctrl+Maj+R) : votre session a peut-être expiré.`)
        return
      }
      setReminders(rest)
      // Traiter un rappel change souvent le reste du panneau (un blocage levé,
      // une étape validée dans la foulée). On relit tout de suite.
      rafraichirActions()
      showFlash(true, `Rappel de ${r?.candidate ?? 'ce candidat'} traité.`)
    })
  }
  const [stagePreview, setStagePreview] = useState<{ c: Candidate; stage: Stage; stageIdx: number; subject: string; body: string; secret?: string; origine?: 'encodage'; manques?: { vides: string[]; brutes: string[]; rdvPasse: string; questionnaireAbsent?: boolean }; liens?: { label: string; url: string; origine: string }[] }| null>(null)
  const [stagePreviewMode, setStagePreviewMode] = useState<'render' | 'text'>('render')
  /** Pièces jointes réelles de l'aperçu en cours (calculées par le serveur). */
  const [previewAnnexes, setPreviewAnnexes] = useState<{ items: MailAttachment[]; total: number; limit: number } | null>(null)
  /** Saisie en cours dans le bloc « Compléter » de l'aperçu. */
  const [complet, setComplet] = useState<Record<string, string>>({})
  const [completBusy, setCompletBusy] = useState(false)
  const reloadStageFiles = () => { listStageFiles().then(setStageFiles) }
  // Indicateur e-mail par candidat : ensemble des candidats ayant au moins un
  // e-mail reçu NON LU. La ligne du Suivi candidats affiche l'icône Mail apricot
  // tant qu'un e-mail n'a pas été ouvert ; l'icône disparaît une fois lu.
  // `msgFocus` = candidat vers lequel ouvrir la messagerie au clic sur l'icône.
  const [unreadMailCands, setUnreadMailCands] = useState<Set<string>>(new Set())
  const [msgFocus, setMsgFocus] = useState<string | null>(null)
  // Arrêt du parcours : e-mail d'information au candidat (template prédéfini, éditable).
  const [stopMail, setStopMail] = useState(false)
  // Arrêt du parcours en deux temps : le motif, puis le message au candidat.
  // C'est le seul geste qu'on ne défait pas d'un clic — le scinder évite les
  // arrêts posés dans la foulée, et les candidats laissés sans nouvelle.
  const [closureStep, setClosureStep] = useState<'why' | 'mail'>('why')
  const [stopTpl, setStopTpl] = useState('')
  const [stopSubject, setStopSubject] = useState('')
  const [stopBody, setStopBody] = useState('')
  const refreshUnreadMail = () => {
    listMessages().then((r) => setUnreadMailCands(new Set(
      r.messages.filter((m) => m.direction === 'entrant' && m.read === false && m.prospect).map((m) => m.prospect as string),
    )))
  }
  /** Ouvre la messagerie filtrée sur la conversation du candidat. */
  const openCandidateMail = (name: string) => { setMsgFocus(name); set({ view: 'messagerie', openIdx: null, openCand: null }) }

  /** Ouvre le dossier du candidat et met le bouton « Arrêter le parcours » sous
   *  la main (mis en évidence + focus clavier). Appelé par le ✕ d'une ligne de
   *  l'agenda : effacer un rappel, c'est décider que le candidat sort — la
   *  décision et son motif se prennent sur le dossier, pas dans l'agenda. */
  const stopBtnRef = useRef<HTMLButtonElement | null>(null)
  const [stopHot, setStopHot] = useState(false)
  /** Écran imposé à la prochaine ouverture du panneau d'étape (sinon 'ask'). */
  const forceStepRef = useRef<StageStep | null>(null)
  const openCandidateStop = (name: string) => {
    const idx = s.candidates.findIndex((c) => c.name === name)
    if (idx < 0) { showFlash(false, `Fiche introuvable pour « ${name} ».`); return }
    setStopHot(true)
    forceStepRef.current = 'dossier'
    // Le bouton d'arrêt vit dans la modale d'étape, pas dans la fiche : il faut
    // ouvrir les deux. `dossier` court-circuite la question du wizard — la
    // décision est déjà prise, on ne va pas la redemander.
    ouvrirParcours(idx)
  }
  useEffect(() => {
    if (!stopHot || s.openCand == null || !s.stageModalOpen) return
    // La fiche s'anime à l'ouverture : on attend le rendu avant de viser.
    const t = window.setTimeout(() => {
      stopBtnRef.current?.scrollIntoView({ block: 'center', behavior: 'smooth' })
      stopBtnRef.current?.focus()
    }, 140)
    const off = window.setTimeout(() => setStopHot(false), 4000)
    return () => { window.clearTimeout(t); window.clearTimeout(off) }
  }, [stopHot, s.openCand])
  useEffect(() => { if (s.openCand == null) setStopHot(false) }, [s.openCand])

  /** 🖨 Imprime le document de suivi : étape en cours + documents, fil des
   *  annotations (publiques & privées), fil des e-mails, annexes. Les PDF
   *  annexes s'ouvrent fusionnés dans un onglet à imprimer à la suite. */
  const doPrintSuivi = async () => {
    if (!cd) return
    const docs = (await listDocuments({ prospect: cd.name })).filter((d) => d.fileUrl)
    setAnnexDocs(docs)
    if (docs.length) window.open(`api/documents/annexes.pdf?prospect=${encodeURIComponent(cd.name)}`, '_blank')
    setPrintSuivi(true)
    // window.print() bloque tant que la boîte d'impression est ouverte ; petit
    // délai après retour pour laisser le moteur terminer son rendu.
    setTimeout(() => { window.print(); setTimeout(() => setPrintSuivi(false), 1200) }, 150)
  }

  // Deeplink des e-mails internes : /crm/#candidat=<email>&form=<id> ouvre la
  // fiche du candidat et, si « form » est présent, la modale de ses réponses au
  // questionnaire. Appliqué une fois la session et les candidats chargés (le
  // hash survit à l'écran de connexion), puis retiré de la barre d'adresse.
  const deepDone = useRef(false)
  useEffect(() => {
    if (deepDone.current || !user || s.candidates.length === 0) return
    const m = /[#&]candidat=([^&]+)/.exec(location.hash)
    if (!m) return
    deepDone.current = true
    const email = decodeURIComponent(m[1]).trim().toLowerCase()
    const fm = /[#&]form=(\d+)/.exec(location.hash)
    history.replaceState(null, '', location.pathname + location.search)
    const idx = s.candidates.findIndex((c) => (c.email || '').trim().toLowerCase() === email)
    if (idx < 0) { showFlash(false, `Lien : aucun candidat avec l'adresse ${email}.`); return }
    ouvrirParcours(idx)
    if (fm) { const c = s.candidates[idx]; void openAnswers(c.name, c.email ?? '', Number(fm[1])) }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [user, s.candidates])

  // Le panneau d'étape repart toujours sur sa question d'entrée : une modale
  // rouverte ne doit pas garder la branche du candidat précédent.
  useEffect(() => {
    setStageStep(forceStepRef.current ?? 'ask'); forceStepRef.current = null
    setNextContactDate('')
  }, [s.stageModalOpen, s.viewStage, s.openCand])
  // L'arrêt du parcours repart de son premier écran, sans traîner le message
  // préparé pour le candidat précédent.
  useEffect(() => {
    if (s.showClosure) { setClosureStep('why'); setStopMail(false); setStopTpl(''); setStopSubject(''); setStopBody('') }
  }, [s.showClosure, s.openCand])
  // Branche choisie : on met le curseur là où le travail se fait. « On se
  // recontacte » vise la date. Les branches « valider » et « rendez-vous »
  // remontent en tête : y viser l'annotation ferait défiler la modale et
  // masquerait justement les documents ou le rendez-vous qu'on vient d'appeler.
  // Le dossier complet garde son focus historique sur l'annotation.
  useEffect(() => {
    if (!s.stageModalOpen || stageStep === 'ask') return
    const t = setTimeout(() => {
      if (stageStep === 'valider' || stageStep === 'rdv') { modalRef.current?.scrollTo({ top: 0 }); return }
      const el = stageStep === 'contact' ? nextDateRef.current : noteRef.current
      el?.focus({ preventScroll: true })
      el?.scrollIntoView({ block: 'center', behavior: 'smooth' })
    }, 220)
    return () => clearTimeout(t)
  }, [s.stageModalOpen, stageStep])
  // Visionneuse de documents du panneau d'étape : repartir fermée à chaque ouverture.
  useEffect(() => { setOpenDocTpl(null); setDocVals({}) }, [s.stageModalOpen, s.viewStage, s.openCand])
  useEffect(() => { setStageTab(0) }, [s.openIdx])
  const [flash, setFlash] = useState<{ ok: boolean; msg: string } | null>(null)
  const flashTimer = useRef<ReturnType<typeof setTimeout> | null>(null)
  const showFlash = (ok: boolean, msg: string) => {
    setFlash({ ok, msg })
    if (flashTimer.current) clearTimeout(flashTimer.current)
    flashTimer.current = setTimeout(() => setFlash(null), 6000)
  }
  useEffect(() => {
    if (!acctOpen) return
    const onDoc = (e: MouseEvent) => { if (acctRef.current && !acctRef.current.contains(e.target as Node)) setAcctOpen(false) }
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') setAcctOpen(false) }
    document.addEventListener('mousedown', onDoc)
    document.addEventListener('keydown', onKey)
    return () => { document.removeEventListener('mousedown', onDoc); document.removeEventListener('keydown', onKey) }
  }, [acctOpen])
  const N = s.stages.length
  const set = (patch: Partial<State> | ((st: State) => Partial<State>)) =>
    setS((st) => ({ ...st, ...(typeof patch === 'function' ? patch(st) : patch) }))

  /** Écran d'appartenance d'une fiche : un contact ouvert depuis la recherche
   *  ou la barre de commande doit poser sa liste sur « Contacts », pas sur le
   *  pipeline où il ne figure pas. */
  /* Un seul écran pour les personnes : leur ligne. « Avant l'appel » et
     « après l'appel » étaient deux écrans pour un même dossier — on ouvrait
     l'un en cherchant l'autre. */
  const viewOf = (_idx: number): View => 'parcours'

  // Applique un état relu du serveur SANS le réenregistrer aussitôt : le prochain
  // passage de l'effet d'autosave est neutralisé (voir skipSave). Toute relecture
  // (chargement, focus, refresh périodique, reprise après conflit) passe par ici.
  const applyServerState = (d: { stages: State['stages']; candidates: State['candidates']; zones?: State['zones']; rev?: number }) => {
    // Instantané périmé : une lecture partie avant notre dernier enregistrement
    // a pu revenir avec une révision plus ancienne. L'appliquer annulerait
    // visuellement ce qu'on vient de sauvegarder — on l'ignore (getState a déjà
    // gardé la révision la plus récente, monotone).
    if (typeof d.rev === 'number' && currentStateRev() != null && d.rev < (currentStateRev() as number)) return
    skipSave.current = true
    set({ stages: d.stages, candidates: d.candidates, zones: d.zones && d.zones.length ? d.zones : ZONES })
  }

  // Lus par le gestionnaire Échap, qui n'est pas réabonné à chaque frappe : il
  // faut une réf (sa fermeture retiendrait sinon une valeur périmée).
  const stagePreviewRef = useRef<typeof stagePreview>(null); stagePreviewRef.current = stagePreview
  const guideOpenRef = useRef(false); guideOpenRef.current = guideOpen
  /** Fermer l'aperçu sans envoyer : l'étape reste validée, on le dit clairement. */
  const dismissStagePreview = () => {
    const p = stagePreviewRef.current
    if (!p) return
    setStagePreview(null)
    // Deux origines, deux vérités : une validation d'étape reste acquise, un
    // encodage n'a validé aucune étape. La phrase se contente donc de dire où
    // en est le dossier — exacte dans les deux cas.
    showFlash(false, p.origine === 'encodage'
      ? `Aucun e-mail n'a été envoyé à ${p.c.name}. Son dossier est ouvert à l'étape « ${p.stage.name} ».`
      : `Étape validée pour ${p.c.name}. Aucun e-mail n'a été envoyé.`)
  }

  // ---- Échap ferme l'overlay au premier plan (modale la plus haute d'abord) ----
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      // Ctrl/⌘ + K ouvre la barre de commande, où qu'on soit et quoi qu'on
      // soit en train de faire — y compris depuis un champ de saisie.
      if ((e.metaKey || e.ctrlKey) && (e.key === 'k' || e.key === 'K')) { e.preventDefault(); setCmdOpen((v) => !v); return }
      if (e.key !== 'Escape' || acctOpen) return
      // La barre de commande gère Échap elle-même (retour au candidat retenu).
      if (cmdOpen) return
      // L'aperçu de l'e-mail d'étape est la couche la plus haute (z-index 210) :
      // Échap doit le fermer en premier, pas la modale qui se trouve dessous.
      if (stagePreviewRef.current) { dismissStagePreview(); return }
      if (guideOpenRef.current) { setGuideOpen(false); return }
      if (s.showClosure) { set({ showClosure: false }); return }
      if (openStageEmail != null) { setOpenStageEmail(null); return }
      if (s.stageModalOpen) { set({ stageModalOpen: false, viewStage: null, noteDraft: '', notePrivate: true }); return }
      if (s.openCand != null) { set({ openCand: null, stageModalOpen: false, viewStage: null }); return }
      if (s.openIdx != null) { set({ openIdx: null }) }
    }
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [acctOpen, cmdOpen, s.showClosure, openStageEmail, s.stageModalOpen, s.openCand, s.openIdx])

  // ---- Recherche globale (candidats, e-mails, contrats, modèles) — débounce ----
  useEffect(() => {
    const q = search.trim()
    if (q.length < 2) { setSearchResults([]); return }
    const t = setTimeout(() => { globalSearch(q).then(setSearchResults) }, 220)
    return () => clearTimeout(t)
  }, [search])
  const openResult = (res: SearchResult) => {
    setSearch(''); setSearchResults([])
    if (res.type === 'candidat' || res.type === 'note' || res.type === 'rdv') {
      // Notes, chatbox et RDV mènent à la fiche du candidat concerné ;
      // un RDV sans candidat retombe sur l'écran Rendez-vous.
      const idx = s.candidates.findIndex((c) => c.name === res.ref)
      if (idx < 0 && res.type === 'rdv') { set({ view: 'rendezvous', openIdx: null, openCand: null }); return }
      if (idx >= 0) ouvrirParcours(idx); else set({ view: 'parcours', openIdx: null, openCand: null })
    } else if (res.type === 'mail') set({ view: 'messagerie', openIdx: null, openCand: null })
    else if (res.type === 'emplacement') set({ view: 'emplacements', openIdx: null, openCand: null })
    else if (res.type === 'implantation') { setImplFocus(res.ref); set({ view: 'implantations', openIdx: null, openCand: null }) }
    else set({ view: 'documents', openIdx: null, openCand: null })
  }

  // ---- auth gate: verify the consultant session before loading anything ----
  const loaded = useRef(false)
  useEffect(() => {
    setUnauthorizedHandler(() => { loaded.current = false; setUser(null); setAuth('out') })
    getSession().then((sess) => { setUser(sess.user); setAuth(sess.authenticated ? 'in' : 'out') })
    return () => setUnauthorizedHandler(null)
  }, [])

  // ---- persistence: load from server once authenticated, save (debounced) on change ----
  useEffect(() => {
    if (auth !== 'in') return
    getState().then((d) => {
      // Si la lecture échoue (réseau, 5xx, JSON invalide), on NE débloque PAS la
      // sauvegarde auto : l'état local est encore celui par défaut (aucun candidat,
      // étapes en dur) et un PUT /state écraserait la configuration réelle.
      if (!d || d === STATE_UNCHANGED) { if (!d) setSaveErr(true); return }
      applyServerState(d)
      loaded.current = true
    })
    listOpportunities().then((o) => set({ opportunities: o }))
    getSettings().then(setSettings)
    listCampaigns().then(setCampaigns)
    listReminders().then(setReminders)
    reloadStageFiles()
    reloadStageModules()
    listAnsweredForms().then(setAnsweredForms)
    refreshUnreadMail()
    listTemplates().then(setTemplates)
  }, [auth])
  const doLogout = async () => { await logout(); loaded.current = false; setUser(null); setAuth('out') }

  // ---- pastille « nouveaux candidats » ----
  // Un candidat compte comme nouveau tant que l'onglet Candidats n'a pas été
  // ouvert depuis son arrivée. Le suivi est propre à chaque consultant et vit
  // dans son navigateur : rien à stocker en base, rien à synchroniser.
  const seenStore = `crm.seenCandidates.${user?.email ?? ''}`
  const [seen, setSeen] = useState<Set<string>>(() => new Set())
  const seenReady = useRef(false)
  const markSeen = (list: Candidate[]) => {
    const all = new Set(list.map(candKey))
    setSeen(all)
    try { localStorage.setItem(seenStore, JSON.stringify([...all])) } catch { /* navigation privée */ }
  }
  // Première ouverture : les candidats déjà présents ne sont pas « nouveaux ».
  useEffect(() => {
    if (auth !== 'in' || !user || !loaded.current || seenReady.current) return
    let stored: string[] | null = null
    try { const raw = localStorage.getItem(seenStore); if (raw) stored = JSON.parse(raw) } catch { /* ignore */ }
    if (stored) setSeen(new Set(stored)); else markSeen(s.candidates)
    seenReady.current = true
  }, [auth, user, s.candidates])
  // Ouvrir la section vaut lecture.
  useEffect(() => {
    if (!seenReady.current || s.view !== 'parcours') return
    markSeen(s.candidates)
  }, [s.view, s.candidates])
  // Revenir sur le Suivi candidats réévalue l'indicateur e-mail non lu : après
  // avoir ouvert les e-mails dans la Messagerie, l'icône apricot disparaît.
  useEffect(() => {
    if (s.view !== 'parcours') return
    refreshUnreadMail()
    // Entrer dans le suivi recharge la liste depuis le serveur : les candidats
    // du formulaire landing y apparaissent aussitôt (bug « ne remontent pas »).
    if (!editingRef.current) getState().then(applyIfChanged)
  }, [s.view])
  // À l'ouverture de la modale d'arrêt : proposer l'e-mail si le candidat a une
  // adresse et le SMTP est connecté ; réinitialiser le template.
  useEffect(() => {
    if (!s.showClosure) return
    setStopTpl(''); setStopSubject(''); setStopBody('')
    setStopMail(!!(cd?.email && settings?.smtpConfigured))
  }, [s.showClosure])
  const newCandidates = seenReady.current ? s.candidates.filter((c) => !seen.has(candKey(c))).length : 0
  // Toujours le dernier état sous la main : l'enregistrement re-déclenché après
  // celui en vol part avec les modifications les plus récentes, jamais périmées.
  const stateForSaveRef = useRef({ stages: s.stages, candidates: s.candidates, zones: s.zones })
  stateForSaveRef.current = { stages: s.stages, candidates: s.candidates, zones: s.zones }
  const flushSave = () => {
    if (staleConflict) return
    // Un seul PUT /state en vol : si un autre est déjà parti, on note qu'il
    // faudra rejouer à son retour, avec l'état frais.
    if (savingRef.current) { saveAgainRef.current = true; return }
    savingRef.current = true
    saveState(stateForSaveRef.current).then((r) => {
      savingRef.current = false
      setSaveErr(!r.ok)
      if (!r.ok && r.stale) { setStaleConflict(true); saveAgainRef.current = false; return }
      if (saveAgainRef.current) { saveAgainRef.current = false; flushSave() }
    })
  }
  useEffect(() => {
    if (!loaded.current) return
    // État venant du serveur (relecture) : ne pas le réécrire (voir skipSave).
    if (skipSave.current) { skipSave.current = false; return }
    // Conflit non résolu : on arrête d'écrire. Réessayer ne ferait qu'échouer
    // en boucle, et l'utilisateur doit d'abord décider quoi faire de ses
    // modifications (bouton « Recharger » du bandeau).
    if (staleConflict) return
    const t = setTimeout(flushSave, 600)
    return () => clearTimeout(t)
  }, [s.stages, s.candidates, s.zones, staleConflict])

  // Reprise après conflit : on relit le serveur (ce qui rafraîchit aussi la
  // révision) et on repart de son état. Les modifications non enregistrées de
  // cet onglet sont perdues — c'est le prix pour ne pas effacer celles de l'autre.
  /** « Rien de neuf » n'est pas une erreur : on garde l'état en mémoire. */
  const applyIfChanged = (d: Awaited<ReturnType<typeof getState>>) => {
    if (d && d !== STATE_UNCHANGED) applyServerState(d)
  }
  const reloadAfterConflict = async () => {
    const d = await getState()
    if (!d) { setFlash({ ok: false, msg: 'Rechargement impossible — vérifiez votre connexion.' }); return }
    if (d !== STATE_UNCHANGED) applyServerState(d)
    setStaleConflict(false); setSaveErr(false)
    setFlash({ ok: true, msg: 'État rechargé depuis le serveur.' })
  }

  // reload when the tab regains focus (so candidates created by the landing
  // form show up) — but not while a drawer/modal is open mid-edit
  const editingRef = useRef(false)
  editingRef.current = s.openIdx != null || s.openCand != null || s.stageModalOpen || s.showClosure

  /**
   * Rafraîchit ce qui alimente « Actions requises » de l'Accueil, sans
   * attendre le cycle de 60 secondes.
   *
   * Le panneau a deux moitiés qui ne vivaient pas au même rythme : les
   * rappels sont en mémoire et disparaissaient aussitôt traités, mais les
   * blocages du parcours viennent de /state et restaient affichés jusqu'à la
   * minute suivante. On voyait donc le compteur mentir après avoir agi.
   *
   * Seul /state est rechargé : les campagnes, réglages et annexes n'ont rien
   * à voir avec ce panneau et coûteraient cinq requêtes pour rien.
   */
  const rafraichirActions = () => {
    if (authRef.current !== 'in' || editingRef.current) return
    void getState().then(applyIfChanged)
  }
  // Arriver sur l'Accueil relit l'état : on y revient justement pour voir
  // l'effet de ce qu'on vient de faire ailleurs.
  useEffect(() => { if (s.view === 'accueil') rafraichirActions() }, [s.view])
  useEffect(() => {
    const onFocus = () => {
      if (authRef.current !== 'in' || editingRef.current) return
      getState().then(applyIfChanged)
      listOpportunities().then((o) => set({ opportunities: o }))
      // Les réglages (emplacements de rendez-vous, sections du portail…), les
      // campagnes et les annexes d'étape vivent hors de /state : sans ça, un
      // consultant qui les modifiait restait invisible pour les autres onglets
      // jusqu'au prochain rechargement complet du navigateur.
      getSettings().then((v) => { if (v) setSettings(v) })
      listCampaigns().then(setCampaigns)
      reloadStageFiles()
      reloadStageModules()
      listAnsweredForms().then(setAnsweredForms)
      refreshUnreadMail()
    }
    window.addEventListener('focus', onFocus)
    // Rafraîchissement périodique : les candidats arrivés par le formulaire de la
    // landing remontent automatiquement dans le suivi, sans rechargement manuel.
    const iv = setInterval(onFocus, 60000)
    return () => { clearInterval(iv); window.removeEventListener('focus', onFocus) }
  }, [])

  // ---- e-mails reçus non lus : pastille apricot + notification navigateur ----
  const prevUnread = useRef(0)
  useEffect(() => {
    if (auth !== 'in') return
    let alive = true
    const refresh = () => { if (s.view !== 'messagerie') unreadMessages().then((n) => {
      if (!alive) return
      if (n > prevUnread.current && localStorage.getItem('crm_notif') === '1' && typeof Notification !== 'undefined' && Notification.permission === 'granted') {
        try { new Notification("L'Atelier By — nouvel e-mail", { body: `${n} e-mail(s) reçu(s) non lu(s).`, tag: 'crm-mail' }) } catch { /* ignore */ }
      }
      prevUnread.current = n; setUnread(n)
      if (s.view === 'parcours') refreshUnreadMail()   // garde l'icône Mail des lignes à jour
    }) }
    refresh()
    const iv = setInterval(refresh, 90000)
    return () => { alive = false; clearInterval(iv) }
  }, [auth, s.view])
  useEffect(() => {
    // Téléphone : centre l'onglet actif dans la barre de navigation (défilable).
    if (window.innerWidth <= 820) {
      const el = navRef.current?.querySelector('[data-active]')
      if (el) try { (el as HTMLElement).scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' }) } catch { /* anciens navigateurs */ }
    }
  }, [auth, s.view])
  // Replier la fiche d'infos + charger les e-mails du candidat à l'ouverture.
  useEffect(() => {
    // …sauf si on vient justement d'y être envoyé (rail « Arrivée », deeplink) :
    // sans ce relais, l'effet refermait le bloc dans le même rendu que l'ouverture.
    setCandInfoOpen(openInfoRef.current); openInfoRef.current = false
    setOpenStageEmail(null); setFicheStep(null)
    const c = s.openCand != null ? s.candidates[s.openCand] : null
    if (c?.name) {
      listMessages({ prospect: c.name }).then((r) => setCandMsgs(r.messages))
      listAppointments(c.name).then((r) => setCandAppts(r.appointments))
      followupLogs(c.name).then(setCandFuLogs)
      // Réponses aux questionnaires : colorent l'état des micro-modules de l'étape.
      if (c.email) listFormAnswers(c.email).then(setCandFormAnswers); else setCandFormAnswers([])
      listImmersions(c.name).then(setCandImmersions)
    } else { setCandMsgs([]); setCandAppts([]); setCandFormAnswers([]); setCandImmersions([]) }
  }, [s.openCand])

  useEffect(() => {
    if (s.stageModalOpen && modalRef.current) {
      try { modalRef.current.focus({ preventScroll: true }) } catch { modalRef.current.focus() }
      modalRef.current.scrollTop = 0
    }
  }, [s.stageModalOpen])

  // ---- stage config mutations ----
  const patchCur = (patch: Partial<Stage> | ((c: Stage) => Partial<Stage>)) => set((st) => {
    if (st.openIdx == null) return {}
    const stages = st.stages.slice(); const cur = { ...stages[st.openIdx] }
    Object.assign(cur, typeof patch === 'function' ? patch(cur) : patch); stages[st.openIdx] = cur
    return { stages }
  })
  const patchDocs = (fn: (d: Stage['docs']) => Stage['docs']) => set((st) => {
    if (st.openIdx == null) return {}
    const stages = st.stages.slice(); const cur = { ...stages[st.openIdx] }
    cur.docs = fn(cur.docs.slice()); stages[st.openIdx] = cur; return { stages }
  })
  const addStage = () => set((st) => {
    const stages = st.stages.concat([{ name: 'Nouvelle étape', blocking: false, subject: "Objet de l'e-mail", body: 'Bonjour {prenom},\n\n', docs: [] }])
    return { stages, view: 'settings', openIdx: stages.length - 1 }
  })
  // Les documents reçus sont indexés « étape|nom » : déplacer ou supprimer une
  // étape doit réécrire ces clés, sinon les pièces déjà fournies changent d'étape.
  const remapDocState = (ds: DocState, map: (idx: number) => number | null): DocState => {
    const out: DocState = {}
    Object.entries(ds || {}).forEach(([key, v]) => {
      const sep = key.indexOf('|'); if (sep < 0) return
      const idx = Number(key.slice(0, sep)); const name = key.slice(sep + 1)
      const next = map(idx); if (next === null) return          // étape supprimée → document retiré
      out[`${next}|${name}`] = v
    })
    return out
  }
  // Supprimable depuis le tiroir d'édition (openIdx) ET directement depuis la
  // liste des étapes (corbeille sur la ligne) — même logique, deux accès.
  // Confirmation intégrée (bouton « armé » 5 s) plutôt que confirm() : le
  // navigateur peut supprimer silencieusement les boîtes de dialogue natives
  // (« ne plus afficher ») et la suppression semblait alors ne rien faire.
  const armTimer = useRef<ReturnType<typeof setTimeout> | null>(null)
  const [deleteArm, setDeleteArm] = useState<number | null>(null)
  const askDeleteStage = (idx: number) => {
    if (armTimer.current) clearTimeout(armTimer.current)
    if (deleteArm === idx) { setDeleteArm(null); deleteStageAt(idx); return }
    setDeleteArm(idx)
    armTimer.current = setTimeout(() => setDeleteArm(null), 5000)
  }
  const deleteStage = () => { if (s.openIdx != null) askDeleteStage(s.openIdx) }
  const deleteStageAt = (idx: number) => {
    if (s.stages.length <= 1) return
    set((st) => {
      const stages = st.stages.slice(); stages.splice(idx, 1)
      const shift = (k: number) => (k === idx ? null : k > idx ? k - 1 : k)
      const candidates = st.candidates.map((c) => ({
        ...c,
        stageIdx: clamp(c.stageIdx > idx ? c.stageIdx - 1 : c.stageIdx, stages.length),
        closedStageIdx: c.closedStageIdx == null ? c.closedStageIdx : (shift(c.closedStageIdx) ?? clamp(c.closedStageIdx, stages.length)),
        docState: remapDocState(c.docState, shift),
        // Les annotations suivent leur étape : celles de l'étape supprimée
        // deviennent générales (null), les suivantes se décalent d'un cran.
        notes: c.notes.map((n) => (n.stageIdx == null ? n : { ...n, stageIdx: shift(n.stageIdx) })),
      }))
      return { stages, candidates, openIdx: null }
    })
    // Annexes + micro-modules vivent hors du cycle /state : on les réaligne côté serveur.
    remapStages({ op: 'delete', idx }).then((ok) => { reloadStageFiles(); reloadStageModules(); if (!ok) showFlash(false, "Étape supprimée, mais le réalignement des annexes/modules a échoué.") })
  }
  const moveStage = (i: number, dir: number) => {
    const j = i + dir
    if (j < 0 || j >= s.stages.length) return
    const swap = (k: number) => (k === i ? j : k === j ? i : k)
    set((st) => {
      const stages = st.stages.slice(); const tmp = stages[i]; stages[i] = stages[j]; stages[j] = tmp
      const candidates = st.candidates.map((c) => ({
        ...c,
        stageIdx: swap(c.stageIdx),
        closedStageIdx: c.closedStageIdx == null ? c.closedStageIdx : swap(c.closedStageIdx),
        docState: remapDocState(c.docState, swap),
        // Les annotations restent rattachées à LEUR étape quand elle bouge.
        notes: c.notes.map((n) => (n.stageIdx == null ? n : { ...n, stageIdx: swap(n.stageIdx) })),
      }))
      let openIdx = st.openIdx; if (openIdx === i) openIdx = j; else if (openIdx === j) openIdx = i
      return { stages, candidates, openIdx }
    })
    remapStages({ op: 'move', from: i, to: j }).then((ok) => { reloadStageFiles(); reloadStageModules(); if (!ok) showFlash(false, "Étape déplacée, mais le réalignement des annexes/modules a échoué.") })
  }

  // ---- candidate mutations ----
  const patchCand = (fn: (c: Candidate) => void) => set((st) => {
    if (st.openCand == null) return {}
    const candidates = st.candidates.slice(); const c = { ...candidates[st.openCand], docState: { ...candidates[st.openCand].docState }, notes: candidates[st.openCand].notes.slice() }
    fn(c); candidates[st.openCand] = c; return { candidates }
  })
  /**
   * Le dossier vient d'être touché — on le note, par son NOM.
   *
   * Relancer un candidat ne remettait pas son compteur à zéro : la fiche
   * affichait « 11 jours sans mouvement » sous un e-mail parti la minute
   * d'avant. Pire depuis les dormants : un dossier qu'on relance chaque
   * semaine serait tombé côté « Dormants » au bout de 30 jours, parce que nos
   * envois ne comptaient pas comme du mouvement.
   *
   * Par le nom et non par `openCand` : un envoi part parfois d'un écran où le
   * candidat concerné n'est pas celui qui est ouvert.
   */
  const marquerActivite = (nom: string) => set((st) => ({
    candidates: st.candidates.map((c) => (c.name === nom ? { ...c, lastActivityAt: nowDb() } : c)),
  }))

  /**
   * Une relance solde le rappel qu'elle honore.
   *
   * Une ligne pouvait dire « traité aujourd'hui » et « rappel en retard » dans
   * la même phrase : on venait d'écrire au candidat, et l'écran réclamait
   * toujours le contact qu'on venait d'avoir.
   *
   * Seuls les rappels ÉCHUS sont soldés. Un rappel posé pour le mois prochain
   * n'est pas honoré par l'e-mail d'aujourd'hui — le solder ferait disparaître
   * un engagement qu'on n'a pas tenu.
   *
   * @returns une phrase à accoler au message de confirmation (vide si rien à solder).
   */
  const soldeRappels = async (nom: string): Promise<string> => {
    // Tous les rappels ouverts, échus ou non. J'avais d'abord épargné ceux à
    // venir, en me disant qu'un rappel posé pour la semaine prochaine n'était
    // pas honoré par l'e-mail d'aujourd'hui. C'était une nuance de ma part :
    // la consigne était « le rappel se ferme quand on relance ». Un dossier
    // qu'on vient de relancer n'a pas à réclamer d'être recontacté.
    const ouverts = reminders.filter((r) => r.candidate === nom)
    if (!ouverts.length) return ''
    let reste: Reminder[] | null = null
    for (const r of ouverts) reste = await reminderDone(r.id)
    if (reste) setReminders(reste)
    // Nommer la date soldée : on efface un engagement, ça se voit.
    const quand = ouverts
      .map((r) => new Date(r.dueAt.replace(' ', 'T')))
      .sort((a, b) => a.getTime() - b.getTime())[0]
    const jour = quand.toLocaleDateString('fr-BE', { day: '2-digit', month: 'long' })
    return ouverts.length > 1 ? ` ${ouverts.length} rappels soldés.` : ` Rappel du ${jour} soldé.`
  }

  /** Ouvrir un parcours : la modale a besoin du candidat COURANT (fil, e-mails,
   *  validation d'étape), toutes choses que le CRM rattache déjà à openCand. */
  /**
   * Le questionnaire de l'étape où le candidat se trouve : répondu, en attente,
   * ou aucun. C'est le seul signe qui manquait dans la liste — on apprenait
   * qu'un candidat avait répondu en ouvrant sa fiche, ou pas du tout.
   */
  const etatQuestionnaire = (c: Candidate): 'repondu' | 'attente' | null => {
    const wi = clamp(c.stageIdx, s.stages.length)
    const sm = stageModules.find((m) => m.stageIdx === wi && m.enabled && m.moduleKey === 'questionnaire'
      && Number((m.config as { formId?: number } | null)?.formId ?? 0) > 0)
    if (!sm) return null
    const fid = Number((sm.config as { formId?: number }).formId)
    if (!c.email) return 'attente'
    return answeredForms.has(`${c.email.toLowerCase()}|${fid}`) ? 'repondu' : 'attente'
  }

  const ouvrirParcours = (idx: number) => { setWizCand(idx); setFicheVue(null); set({ openCand: idx, stageModalOpen: false, viewStage: null }) }
  const fermerParcours = () => { setWizCand(null); setFicheVue(null); set({ openCand: null }) }

  const submitNote = () => {
    const t = s.noteDraft.trim(); if (!t) return
    const priv = s.notePrivate
    // Signée par le consultant réellement connecté (et non « Vous ») : la note
    // reste attribuable une fois relue par un autre membre de l'équipe.
    const author = user?.name || user?.email || 'Consultant'
    // Rattachée à l'étape affichée dans le panneau : l'étape passée en
    // consultation si c'est le cas, sinon l'étape où en est le candidat.
    const stageIdx = cd ? (s.viewStage != null ? clamp(s.viewStage, N) : clamp(cd.stageIdx, N)) : null
    patchCand((c) => { c.notes = [{ text: t, private: priv, author, date: "à l'instant", stageIdx } as Note, ...c.notes]; c.lastActivityAt = nowDb() })
    set({ noteDraft: '', notePrivate: true })
  }
  // Épingle / désépingle une annotation. Une note étoilée est mise à part
  // (section « épinglées ») ; la retirer la renvoie dans le fil d'activité.
  const toggleNoteStar = (idx: number) => patchCand((c) => { c.notes = c.notes.map((n, i) => (i === idx ? { ...n, starred: !n.starred } : n)) })
  /** Consigne un appel téléphonique depuis la modale d'étape : chaque clic crée
   *  une NOUVELLE note publique typée (pas un toggle) dans le fil de suivi —
   *  mêmes règles (édition, épingle) que n'importe quelle note publique. */
  const logCall = (sub: 'repondu' | 'sans_reponse') => {
    if (!cd || callBusy) return
    setCallBusy(true)
    const author = user?.name || user?.email || 'Consultant'
    const stageIdx = s.viewStage != null ? clamp(s.viewStage, N) : clamp(cd.stageIdx, N)
    const stageName = s.stages[stageIdx]?.name ?? ''
    const now = new Date()
    const date = now.toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit', year: 'numeric' }) + ' ' + now.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })
    const text = `📞 Appel au candidat — ${sub === 'repondu' ? 'Réponse obtenue' : 'Pas de réponse'} — étape : ${stageName}`
    // Un appel sans réponse est un mouvement lui aussi : le candidat n'a rien
    // fait, mais nous si — et c'est notre travail que le compteur mesure.
    patchCand((c) => { c.notes = [{ text, private: false, author, date, stageIdx, type: 'appel', subType: sub } as Note, ...c.notes]; c.lastActivityAt = nowDb() })
    const nom = cd.name
    void soldeRappels(nom).then((suffixe) => {
      showFlash(true, (sub === 'repondu' ? `Appel consigné : ${nom} a répondu.` : `Appel consigné : pas de réponse de ${nom}.`) + suffixe)
    })
    window.setTimeout(() => setCallBusy(false), 700)
  }
  /**
   * Ouvre l'aperçu de l'e-mail de l'étape pour le candidat (variables résolues),
   * prêt à l'envoi. Renvoie true si l'aperçu s'affiche, false sinon (pas d'e-mail
   * configuré, pas d'adresse candidat, ou SMTP non connecté). Les messages
   * d'invite (`msg`) permettent d'adapter le libellé selon le contexte
   * (validation d'étape vs encodage manuel d'un nouveau candidat).
   */
  /** `msg.withForm === false` : on n'attache pas le questionnaire — relancer
   *  quelqu'un qui a déjà répondu en lui redemandant de remplir agace. */
  const sendStageEmail = async (c: Candidate, stage: Stage, stageIdx: number, msg?: { noEmail?: string; noSmtp?: string; withForm?: boolean; origine?: 'encodage' }): Promise<boolean> => {
    const subjTpl = (stage.subject || '').trim()
    let bodyTpl = (stage.body || '').trim()
    if (!subjTpl && !bodyTpl) return false                 // pas d'e-mail configuré pour cette étape
    if (!c.email) { showFlash(false, msg?.noEmail ?? `Étape validée. Renseignez l'e-mail de ${c.name} dans son dossier pour l'envoi automatique.`); return false }
    if (!settings?.smtpConfigured) { showFlash(false, msg?.noSmtp ?? `Étape validée. Connectez l'e-mail (⚙ dans Messagerie) pour l'envoi automatique.`); return false }
    // Rendez-vous du candidat → alimente les variables {rdv_*} du modèle.
    const appts = (await listAppointments(c.name)).appointments
    const vars = buildVars(c, stage, settings, nextAppointment(appts))
    // Formulaire (micro-module « Questionnaire ») rattaché à l'étape : lien
    // direct vers l'espace candidat, qui ouvre le questionnaire en un clic.
    const stageForm = msg?.withForm === false ? undefined
      : stageModules.find((sm) => sm.stageIdx === stageIdx && sm.enabled && sm.moduleKey === 'questionnaire' && Number((sm.config as { formId?: number } | null)?.formId ?? 0) > 0)
    vars.formulaire = ''
    // Page publique du questionnaire : jeton nominatif, sans compte ni mot de
    // passe. Elle remplace l'ancien deeplink, qui transportait le VRAI mot de
    // passe du candidat dans l'URL et l'obligeait à entrer dans son espace —
    // c'est au premier contact que ce détour faisait abandonner.
    let publicForm = false
    // Nom du questionnaire relié : sans lui, l'aperçu ne montrerait qu'une URL
    // opaque et on ne saurait pas SI c'est le bon module qui part.
    let nomForm = ''
    if (stageForm) {
      const fid0 = Number((stageForm.config as { formId?: number }).formId)
      nomForm = (await listForms(true)).find((f) => f.id === fid0)?.name ?? `Formulaire #${fid0}`
    }
    if (stageForm && c.email) {
      const fid = Number((stageForm.config as { formId?: number }).formId)
      const link = await formPublicLink(fid, c.email, c.name)
      if (link) { vars.formulaire = link; publicForm = true }
      // Lien impossible (table indisponible) : on retombe sur l'ancien chemin,
      // connecté, plutôt que d'envoyer un e-mail sans questionnaire.
      else vars.formulaire = `${location.origin}/espace-candidat/#form=${fid}`
    } else if (stageForm) {
      vars.formulaire = `${location.origin}/espace-candidat/#form=${Number((stageForm.config as { formId?: number }).formId)}`
    }
    // {mdp} / {portail} : le modèle réclame les identifiants de l'espace
    // candidat. On ouvre le compte (ou on lui remet un mot de passe neuf) au
    // moment de composer le message — le serveur ne garde pas le mot de passe
    // en clair, c'est notre seule occasion de le lire. Un candidat encodé à la
    // main n'avait sinon aucun compte, et {mdp} partait tel quel dans l'e-mail.
    let secret: string | undefined
    const used = varsUsed(subjTpl + '\n' + bodyTpl)
    // Identifiants requis : si le modèle les réclame ({mdp}/{portail}), OU si un
    // questionnaire est relié à l'étape — le deeplink du formulaire embarque
    // alors les identifiants (&u=…&k=…) et connecte le candidat tout seul.
    if (used.has('mdp') || used.has('portail') || (vars.formulaire && !publicForm)) {
      const acc = await issuePortalAccess(c.email, { name: c.name, zone: c.zone })
      // Seul {mdp} est bloquant : un mot de passe ne s'invente pas. {portail}
      // n'est qu'une adresse, la même pour tout le monde — elle a déjà sa
      // valeur, et refuser l'e-mail pour ça revenait à interdire d'écrire
      // « votre espace : {portail} » dans un modèle.
      if (!acc && used.has('mdp')) {
        showFlash(false, `Impossible d'ouvrir l'espace candidat de ${c.name} — e-mail non composé.`)
        return false
      }
      if (acc) {
        if (used.has('mdp') || used.has('portail')) { vars.mdp = acc.password; vars.portail = acc.portalUrl }
        if (vars.formulaire && !publicForm) vars.formulaire += `&u=${encodeURIComponent(c.email || '')}&k=${encodeURIComponent(acc.password)}`
        secret = acc.password
      }
      // Compte impossible à ouvrir mais modèle sans {mdp} : le lien du
      // questionnaire part sans identifiants (connexion classique).
    }
    // Lien de connexion directe (case cochée sur l'étape) : un clic depuis
    // l'e-mail ouvre l'espace candidat, sans mot de passe à retenir ni code à
    // recopier. Il ne réinitialise rien — celui qui a déjà un mot de passe le
    // garde, celui qui n'en a pas s'en choisit un à l'arrivée.
    if (stage.directLink && c.email) {
      const link = await directLoginLink(c.email, { name: c.name, zone: c.zone })
      if (link) {
        vars.lien_direct = link
        // Modèle qui ne cite pas la variable : le lien rejoint le pied de
        // l'e-mail, sinon la case cochée n'aurait aucun effet visible.
        if (!used.has('lien_direct')) bodyTpl = bodyTpl.replace(/\s+$/, '') + '\n\n👉 Accéder à mon espace candidat en un clic : {lien_direct}'
      } else {
        showFlash(false, `Le lien direct pour ${c.name} n'a pas pu être créé — l'e-mail part sans lui.`)
      }
    }
    const subject = applyVars(subjTpl, vars)
    let body = applyVars(bodyTpl, vars)
    // Questionnaire de l'étape : si le modèle ne place pas {formulaire} lui-même,
    // le bouton « Remplir le questionnaire » est ajouté automatiquement — sauf si
    // l'étape l'a désactivé (case dans Paramètres → Étapes du parcours).
    if (vars.formulaire && !used.has('formulaire') && stage.formButton !== false) body += `\n\n👉 Remplir le questionnaire de l'étape : ${vars.formulaire}`
    // Plus rien n'est ajouté d'office : le lien vers l'espace candidat partait
    // en pied de CHAQUE e-mail d'étape sans qu'aucun réglage ne le commande —
    // y compris le tout premier, où on ne veut pas encore envoyer le candidat
    // dans son espace. Pour l'y mettre, deux chemins explicites : écrire
    // {portail} (ou {mdp}) dans le modèle, ou cocher « Lien de connexion
    // directe » sur l'étape.
    // E-mail avec rendez-vous : bouton « Ajouter à mon calendrier » (Google Agenda).
    const apptForMail = nextAppointment(appts)
    if (apptForMail && (stage.needsAppointment || used.has('rdv_date') || used.has('rdv_heure'))) body += `\n\n👉 Ajouter à mon calendrier : ${gcalUrl(apptForMail)}`
    // Ce que le modèle réclame et que le dossier n'a pas. Calculé ici, une
    // fois toutes les variables résolues (y compris {mdp}, {portail} et
    // {formulaire}, remplies plus haut), donc valable pour TOUS les chemins
    // d'envoi : validation d'étape, encodage, renvoi depuis le fil.
    const { vides, brutes } = trousDuModele(subjTpl + '\n' + bodyTpl, vars)
    // Un rendez-vous passé n'est pas une donnée manquante — c'est une donnée
    // fausse, et elle est plus dangereuse : l'e-mail convoque le candidat à
    // une date révolue. On la signale au lieu de la laisser filer.
    const citeRdv = [...used].some((k) => k.startsWith('rdv_'))
    const rdvPasse = apptForMail && citeRdv && new Date(apptForMail.startsAt.replace(' ', 'T')).getTime() < Date.now()
      ? dueLabel(apptForMail.startsAt) : ''
    // Les liens que ce message emporte, en clair. Le rendu HTML les cache
    // derrière un bouton ou un texte cliquable, et ils tombent souvent sous la
    // ligne de flottaison de l'aperçu : on ne pouvait pas vérifier QUEL
    // questionnaire partait sans l'avoir d'abord envoyé.
    // Un questionnaire relié à l'étape dont le lien ne figure nulle part dans
    // le message : le candidat n'a aucun moyen d'y arriver. C'est le cas quand
    // le modèle écrit son propre texte cliquable sans poser {formulaire} et que
    // le bouton automatique est décoché sur l'étape.
    const questionnaireAbsent = !!vars.formulaire && !body.includes(vars.formulaire)
    // On ne devine plus quels liens le message porte : on RELIT le corps final
    // et on liste chaque adresse qu'il contient, avec sa provenance. Sans ça,
    // une adresse écrite en dur dans le modèle devenait un gros bouton de
    // marque (« Mon espace candidat », « Ici notre formulaire ») sans que rien
    // ne dise d'où il sortait — et on l'attribuait aux cases de l'étape, qui
    // n'y étaient pour rien.
    const liens: { label: string; url: string; origine: string }[] = []
    if (vars.formulaire && questionnaireAbsent) {
      liens.push({ label: `Questionnaire de l'étape — ${nomForm}`, url: vars.formulaire, origine: 'PAS dans le message' })
    }
    const urlsDuCorps = [...new Set(body.match(/https?:\/\/[^\s<>)"']+/g) ?? [])]
    for (const u of urlsDuCorps) {
      const origine = u === vars.formulaire ? `questionnaire « ${nomForm} » · case de l'étape`
        : u === vars.lien_direct ? "connexion en un clic · case de l'étape"
        : apptForMail && u === gcalUrl(apptForMail) ? 'ajouté avec le rendez-vous'
        : 'écrit dans le modèle'
      liens.push({ label: mailLinkLabel(u), url: u, origine })
    }
    // Les pièces jointes, calculées par le serveur avec LA MÊME règle que
    // l'envoi : c'est la seule façon que l'aperçu ne mente pas sur ce qu'il
    // annonce en pied de fenêtre depuis toujours.
    setPreviewAnnexes(null)
    setComplet({})
    // Les documents reliés à l'étape et cochés « joint à l'e-mail » sont
    // produits ICI, avant de compter les pièces jointes. Ils ne l'étaient qu'à
    // la validation d'étape : un simple renvoi partait donc sans la brochure,
    // et l'aperçu n'avait rien à annoncer.
    await autoGenStageDocs(c, stage.name)
    const nextIdx = Math.min(N - 1, stageIdx + 1)
    void stageAttachments({ prospect: c.name, stage: stage.name, stageIdx, nextIdx: nextIdx > stageIdx ? nextIdx : undefined })
      .then((r) => setPreviewAnnexes({ items: r.attachments, total: r.total, limit: r.limit }))
    setStagePreview({ c, stage, stageIdx, subject, body, secret, origine: msg?.origine, manques: { vides, brutes, rdvPasse, questionnaireAbsent }, liens })   // aperçu avant envoi
    return true
  }
  /** Envoi effectif de l'e-mail d'étape, après l'aperçu. */
  const confirmSendStageEmail = async () => {
    const p = stagePreview; if (!p) return
    setStagePreview(null)
    const { c, stage, stageIdx, subject, body, secret } = p
    const nextIdx = Math.min(N - 1, stageIdx + 1)
    const res = await sendMessage({ prospect: c.name, direction: 'sortant', channel: 'email', to: c.email, subject, body, secret, tags: ['Étape', stage.name], annexesStage: stage.name, stageFileIdx: stageIdx, nextStageFileIdx: nextIdx > stageIdx ? nextIdx : undefined })
    // Un e-mail parti, c'est du mouvement sur le dossier — c'est même le
    // mouvement le plus fréquent. Il ne comptait pas.
    if (res.ok) marquerActivite(c.name)
    // Un e-mail parti solde le rappel qui réclamait ce contact — échu ou
    // pas : c'est la consigne, « le rappel se ferme quand on relance ».
    const suffixe = res.ok ? await soldeRappels(c.name) : ''
    if (res.ok && res.status === 'envoye') showFlash(true, `E-mail « ${subject} » envoyé à ${c.name}.${suffixe}`)
    else if (res.ok) showFlash(false, `E-mail enregistré en ${res.status}. À vérifier dans Messagerie.`)
    else showFlash(false, `Échec de l'envoi : ${res.error || 'erreur'}.`)
    listMessages({ prospect: c.name }).then((r) => setCandMsgs(r.messages))   // rafraîchir l'indicateur ✉
    refreshUnreadMail()                                                    // maj de l'icône Mail de la ligne du candidat
  }
  /** Génère (et éventuellement envoie à signer) un modèle d'étape pour un candidat, en 1 clic. */
  const genStageDoc = async (c: Candidate, stageName: string, tpl: DocTemplate, sign: boolean, manual?: Record<string, string>) => {
    if (genBusy) return
    const ctx = { name: c.name, zone: c.zone, email: c.email, portal: c.portal }
    const allVars = effectiveVars(tpl.body, tpl.variables)
    const values = resolveDocValues(allVars, ctx, stageName, user?.name ?? '')
    for (const [k, v] of Object.entries(manual ?? {})) if (!(values[k] ?? '').trim()) values[k] = v
    const miss = missingRequired(allVars, values)
    if (miss.length) { showFlash(false, `Variables à saisir pour « ${tpl.name} » : ${miss.join(', ')}.`); return }
    setGenBusy(true)
    const name = `${tpl.name} — ${c.name}`
    const id = await saveDocument({ templateId: tpl.id, typeId: tpl.typeId, name, prospect: c.name, stageLabel: stageName, status: 'genere', body: applyLayout(withDocBreaks(settings?.docLayout, settings?.docBreakChapters, settings?.docBreakSubchapters), sanitizeDocHtml(mergeDocStrict(expandDocCharts(tpl.body, values), values))) })
    if (id == null) { setGenBusy(false); showFlash(false, 'Échec de la génération du document.'); return }
    if (sign) {
      if (!c.email) { setGenBusy(false); showFlash(false, `Document généré. Renseignez l'e-mail de ${c.name} pour l'envoyer à signer.`); return }
      const r = await sendToDocuSign({ documentId: id, signerEmail: c.email, signerName: c.name, prospect: c.name, subject: 'À signer : ' + name })
      setGenBusy(false)
      if (r.ok) marquerActivite(c.name)
      showFlash(r.ok, r.ok ? `« ${tpl.name} » généré et envoyé à signer à ${c.name}.` : `Document généré. Envoi DocuSign échoué : ${r.error || ''}.`)
    } else { setGenBusy(false); marquerActivite(c.name); showFlash(true, `« ${tpl.name} » généré pour ${c.name} (onglet Documents).`) }
  }
  /** Déclencheur « à l'entrée de l'étape » : les modèles reliés à l'étape se
   *  génèrent tout seuls à la validation (et partent avec l'e-mail d'étape).
   *  Un modèle dont une variable obligatoire manque reste à générer à la main. */
  const autoGenStageDocs = async (c: Candidate, stageName: string) => {
    const aFaire = templates.filter((t) => t.active !== false
      && tplStageLinks(t).some((l) => l.stageLabel === stageName && l.trigger === 'entree_etape'))
    if (!aFaire.length) return
    // Idempotent : sans cette garde, chaque renvoi d'e-mail recréerait le même
    // document, et le candidat recevrait la brochure en trois exemplaires.
    const deja = new Set((await listDocuments({ prospect: c.name }))
      .filter((d) => d.stageLabel === stageName && d.templateId != null)
      .map((d) => d.templateId as number))
    for (const t of aFaire) {
      if (deja.has(t.id)) continue
      const allVars = effectiveVars(t.body, t.variables)
      const values = resolveDocValues(allVars, { name: c.name, zone: c.zone, email: c.email, portal: c.portal }, stageName, user?.name ?? '')
      if (missingRequired(allVars, values).length) continue
      await saveDocument({ templateId: t.id, typeId: t.typeId, name: `${t.name} — ${c.name}`, prospect: c.name, stageLabel: stageName, status: 'genere', body: applyLayout(withDocBreaks(settings?.docLayout, settings?.docBreakChapters, settings?.docBreakSubchapters), sanitizeDocHtml(mergeDocStrict(expandDocCharts(t.body, values), values))) })
    }
  }
  const advanceStage = async () => {
    if (!cd) return
    const c = cd
    const nextIdx = Math.min(N - 1, csidx + 1)
    const nextStage = s.stages[nextIdx]
    // RDV requis à l'étape suivante : sans rendez-vous planifié, les variables
    // {rdv_*} de l'e-mail partiraient vides — on prévient avant de valider
    // (la planification se fait dans ce même panneau, juste au-dessus).
    if (nextStage.needsAppointment) {
      const appts = (await listAppointments(c.name)).appointments
      if (!nextAppointment(appts)) {
        if (!window.confirm(`« ${nextStage.name} » demande un rendez-vous et aucun n'est planifié pour ${c.name}.\n\nL'e-mail de l'étape partirait sans date, heure ni lieu de rendez-vous. Valider quand même ?`)) return
      }
    }
    // Bascule : franchir l'étape marquée fait passer le contact en candidat.
    // Le serveur la décide (write_state) ; ici on ne fait que l'annoncer, car
    // c'est un changement de CONTEXTE, pas un simple changement de statut —
    // l'interface passe de la qualification au parcours guidé.
    const bIdx = basculeIdx(s.stages)
    const franchitBascule = bIdx >= 0 && c.stageIdx <= bIdx && nextIdx > bIdx && isContact(c, s.stages)
    // Badge de fraîcheur : la validation d'étape remet le compteur d'inactivité à zéro.
    patchCand((x) => { x.stageIdx = Math.min(N - 1, x.stageIdx + 1); x.stageChangedAt = nowDb() }); set({ stageModalOpen: false, viewStage: null })
    if (franchitBascule) setBascule({ name: c.name, stage: nextStage.name })
    // Chatbox : si la nouvelle étape a des questions configurées, Mr Pierre les
    // pose tout seul dans la bulle du candidat (silencieux s'il n'y en a pas).
    // Documents « à l'entrée de l'étape » générés AVANT l'e-mail : ils partent en pièces jointes.
    await autoGenStageDocs(c, nextStage.name)
    // Chaque canal coché sur l'étape part de son côté : décocher l'e-mail ne
    // doit pas empêcher le SMS, et l'inverse non plus.
    if (nextStage.notifyEmail !== false) void sendStageEmail(c, nextStage, nextIdx)
    void sendStageShortMessage(c, nextStage, nextIdx, { prefix: 'Étape validée, mais ' })
  }

  /**
   * SMS et/ou WhatsApp de l'étape — un seul texte pour les deux canaux.
   *
   * Silencieux quand rien n'est coché ou que le texte est vide : une étape sans
   * message court ne doit pas produire d'envoi à blanc. Les variables sont
   * résolues comme celles de l'e-mail, pour que {prenom} veuille dire la même
   * chose partout.
   */
  const sendStageShortMessage = async (c: Candidate, stage: Stage, stageIdx: number, opts?: { canaux?: ('sms' | 'whatsapp')[]; withForm?: boolean; prefix?: string }) => {
    // Un seul tuyau court désormais : le SMS. SMSAPI ne fait pas de repli
    // automatique de WhatsApp vers le SMS, et c'est bien ce que demande le
    // réglage — « préviens-le des deux façons ».
    const canaux = opts?.canaux ?? [
      ...(stage.notifySms ? ['sms' as const] : []),
      ...(stage.notifyWhatsapp ? ['whatsapp' as const] : []),
    ]
    if (!canaux.length) return
    const tpl = (stage.smsBody ?? '').trim()
    if (!tpl) return
    // Mêmes variables que l'e-mail, résolues de la même façon. Le SMS n'en
    // connaissait que quatre : un modèle citant {rdv_date} partait avec les
    // accolades dans le texte, chez le candidat, et personne ne le voyait —
    // un SMS n'a pas d'aperçu.
    const apptsSms = (await listAppointments(c.name)).appointments
    const varsSms = buildVars(c, stage, settings, nextAppointment(apptsSms))
    // Questionnaire de l'étape : la page publique, sans compte ni mot de passe
    // — c'est la seule forme de lien tenable dans un SMS. Résolu AVANT le
    // contrôle, sinon {formulaire} passerait pour une variable inconnue.
    let lienForm = ''
    if (opts?.withForm) {
      const sm = stageModules.find((m) => m.stageIdx === stageIdx && m.enabled && m.moduleKey === 'questionnaire' && Number((m.config as { formId?: number } | null)?.formId ?? 0) > 0)
      const fid = Number((sm?.config as { formId?: number } | undefined)?.formId ?? 0)
      if (fid > 0 && c.email) lienForm = (await formPublicLink(fid, c.email, c.name)) ?? ''
    }
    if (lienForm) varsSms.formulaire = lienForm
    // Un SMS troué ne se rattrape pas : pas d'aperçu, pas de relecture, il
    // part. On refuse plutôt que d'envoyer « rendez-vous le  à  » — le
    // consultant complète et renvoie.
    const { vides, brutes } = trousDuModele(tpl, varsSms)
    if (vides.length || brutes.length) {
      const quoi = [
        ...vides.map((k) => `{${k}} sans valeur`),
        ...brutes.map((k) => `{${k}} inconnue`),
      ].join(' · ')
      showFlash(false, `Message court non envoyé à ${c.name} — il partirait avec des trous : ${quoi}.`)
      return
    }
    let text = applyVars(tpl, varsSms)
    // Modèle qui ne place pas {formulaire} lui-même : le lien rejoint la fin
    // du message, comme dans l'e-mail.
    if (lienForm && !varsUsed(tpl).has('formulaire')) text += `\n${lienForm}`
    // Étiqueté à l'étape : sans ça, l'envoi se rangerait hors du fil.
    const tags = ['Étape', stage.name]
    for (const canal of canaux) {
      const r = await sendSms(c.name, text, canal, tags)
      const quoi = canal === 'sms' ? 'SMS' : 'message WhatsApp'
      if (r.ok) {
        marquerActivite(c.name)
        // Un SMS est un contact lui aussi : il solde le rappel échu, comme
        // l'e-mail et l'appel.
        const suffixe = await soldeRappels(c.name)
        showFlash(true, `${quoi} envoyé à ${c.name}.${suffixe}`)
      }
      else showFlash(false, `${opts?.prefix ?? ''}le ${quoi} n'est pas parti : ${r.error || 'envoi refusé'}.`)
    }
    void listMessages({ prospect: c.name }).then((r) => setCandMsgs(r.messages))
  }
  const confirmClosure = async () => {
    const reason = s.closureReason.trim()
    if (!reason) return                       // motif requis
    const note = s.closureNote.trim()
    const by = user?.name || user?.email || ''
    const c = cd
    // « Prévenir le candidat » coché mais aucun modèle choisi : l'envoi était
    // abandonné en silence et le consultant croyait le message parti. On
    // contrôle AVANT d'arrêter le parcours, pour qu'il puisse corriger.
    if (stopMail && c?.email && (stopSubject.trim() === '' || stopBody.trim() === '')) {
      showFlash(false, "Choisissez un modèle d'e-mail (ou décochez « Prévenir le candidat ») avant de confirmer l'arrêt.")
      return
    }
    // On fige l'étape exacte où le candidat s'arrête + l'auteur de l'action (audit).
    patchCand((x) => {
      x.closed = true; x.closureNote = note; x.closureReason = reason; x.closedDate = today()
      x.closedStageIdx = clamp(x.stageIdx, N); x.closedBy = by; x.waiting = false
    })
    const send = stopMail && !!c?.email
    set({ showClosure: false, stageModalOpen: false, closureNote: '', closureReason: '' })
    // Envoi automatique de l'e-mail d'information au candidat (template d'arrêt).
    if (send && c) {
      const res = await sendMessage({ prospect: c.name, direction: 'sortant', channel: 'email', to: c.email, subject: stopSubject, body: stopBody, tags: ['Arrêt parcours'] })
      if (res.ok && res.status === 'envoye') showFlash(true, `Parcours de ${c.name} arrêté — e-mail envoyé.`)
      else if (res.ok) showFlash(false, `Parcours arrêté. E-mail enregistré en ${res.status} (Messagerie).`)
      else showFlash(false, `Parcours arrêté. Échec de l'e-mail : ${res.error || 'erreur'}.`)
    }
  }
  // Templates d'arrêt (surchargeables via settings), et remplissage objet/corps.
  const closureTemplates = settings?.closureTemplates?.length ? settings.closureTemplates : CLOSURE_TEMPLATES
  const pickStopTemplate = (name: string) => {
    setStopTpl(name)
    const t = closureTemplates.find((x) => x.name === name)
    if (t && cd && mStage) { const vars = buildVars(cd, mStage, settings, nextAppointment(candAppts)); setStopSubject(applyVars(t.subject, vars)); setStopBody(applyVars(t.body, vars)) }
  }
  /**
   * Devine le modèle d'e-mail d'après le motif d'arrêt, à l'entrée du second
   * écran. Un rapprochement par mots communs suffit : les motifs et les
   * modèles sont tous deux réglables, et une correspondance approximative vaut
   * mieux qu'une liste déroulante laissée sur « — choisir — ».
   */
  const suggestStopTemplate = (reason: string) => {
    if (stopTpl) return                                  // choix déjà fait : on n'écrase rien
    const norm = (x: string) => x.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '')
    const words = norm(reason).split(/[^a-z]+/).filter((w) => w.length > 3)
    let best: { name: string; score: number } | null = null
    for (const t of closureTemplates) {
      const n = norm(t.name)
      const score = words.reduce((acc, w) => acc + (n.includes(w) ? 1 : 0), 0)
      if (score > 0 && (!best || score > best.score)) best = { name: t.name, score }
    }
    if (best) { pickStopTemplate(best.name); setStopMail(true) }
  }

  // ================= derived =================
  /* Les lignes de l'écran Parcours : tout le monde sauf les dossiers clos, du
     plus longtemps immobile au plus récent — ce qui n'a pas bougé depuis des
     semaines mérite d'être vu en premier. */
  /** Le prochain rappel ouvert de chaque candidat — celui qui tombe le plus tôt. */
  const prochainRappel = useMemo(() => {
    const m = new Map<string, Reminder>()
    for (const r of reminders) {
      const v = m.get(r.candidate)
      if (!v || r.dueAt < v.dueAt) m.set(r.candidate, r)
    }
    return m
  }, [reminders])
  /** Tri de la liste : par immobilité (défaut), par date de rappel, ou par lieu. */
  const [triCle, setTriCle] = useState<'mouvement' | 'rappel' | 'lieu'>('mouvement')
  const [triAsc, setTriAsc] = useState(true)
  /** Périmètre de la liste : ce qu'on travaille, ce qui dort, ou tout. */
  const [portee, setPortee] = useState<'vivants' | 'dormants' | 'tous'>('vivants')
  /**
   * Filtre par lieu. On stocke la CLÉ (zoneKey), jamais le libellé : « Tubize »
   * et « Tubize — » sont le même endroit et doivent tomber dans le même filtre.
   * '' = tous les lieux ; SANS_LIEU = les dossiers dont l'emplacement n'est pas
   * encore choisi, qui méritent d'être isolables (c'est une file de travail).
   */
  const [lieuFiltre, setLieuFiltre] = useState('')
  const lignes = useMemo(() => {
    const base = s.candidates
      .map((c, idx) => ({ c, idx }))
      .filter(({ c }) => !c.closed && !c.autoArchived)
      .filter(({ c }) => {
        if (portee === 'tous') return true
        const vivant = estVivant(c, prochainRappel.has(c.name))
        return portee === 'vivants' ? vivant : !vivant
      })
      .filter(({ c }) => !lieuFiltre || (lieuFiltre === SANS_LIEU ? !zoneKey(c.zone) : zoneKey(c.zone) === lieuFiltre))
    // Trier par lieu, c'est rassembler : on veut voir d'un bloc les dossiers
    // qui visent le même endroit, pas les lire dans l'ordre du hasard.
    // La comparaison passe par zoneKey (« Tubize » et « Tubize — » sont le
    // même endroit) puis par localeCompare fr, qui range les accents
    // correctement. À lieu égal on retombe sur l'immobilité : dans un même
    // bloc, ce qui dort le plus remonte.
    if (triCle === 'lieu') {
      return base.sort((x, y) => {
        const a = zoneKey(x.c.zone), b = zoneKey(y.c.zone)
        // Les dossiers sans lieu ferment la marche dans les deux sens : un
        // emplacement inconnu n'est pas un emplacement qui commence par « ».
        if (!a !== !b) return a ? -1 : 1
        const d = a.localeCompare(b, 'fr')
        if (d !== 0) return triAsc ? d : -d
        return bouge(x.c) - bouge(y.c)
      })
    }
    const cle = ({ c }: { c: Candidate }) => triCle === 'mouvement'
      ? bouge(c)
      // Sans rappel, la valeur est l'infini : ces dossiers tombent en fin de
      // liste dans les deux sens, plutôt que de squatter la tête en
      // décroissant — ce qu'on trie ici, c'est ce qui est PRÉVU.
      : (prochainRappel.get(c.name) ? new Date(prochainRappel.get(c.name)!.dueAt.replace(' ', 'T')).getTime() : Number.POSITIVE_INFINITY)
    return base.sort((x, y) => {
      const a = cle(x), b = cle(y)
      if (a === b) return 0
      if (!isFinite(a)) return 1
      if (!isFinite(b)) return -1
      return triAsc ? a - b : b - a
    })
  }, [s.candidates, triCle, triAsc, prochainRappel, portee, lieuFiltre])
  /**
   * Phases effectives. Tant que les réglages ne sont pas chargés on prend le
   * découpage proposé : sinon la bande apparaîtrait une seconde après la
   * liste, ce qui donne l'impression que l'écran se répare tout seul.
   * Une liste vide ENREGISTRÉE reste vide — c'est ainsi qu'on les éteint.
   */
  const phases = useMemo(
    () => normalizePhases(settings ? (settings.phases ?? []) : DEFAULT_PHASES, s.stages.length),
    [settings, s.stages.length],
  )
  /**
   * L'action « mettre à l'agenda » d'une réponse de questionnaire.
   *
   * Rendue à DEUX endroits — la modale des réponses et l'onglet
   * Questionnaires de la fiche — parce que les réponses se lisent aux deux.
   * Une seule fonction : deux copies auraient fini par diverger, et c'est
   * toujours celle qu'on ne teste pas qui se met à mentir.
   */
  const actionAgenda = (candidat: string, r: { label: string; value: string; ftype?: string }) => {
    const creneau = lireCreneau(r.value, r.ftype)
    if (!creneau) return null
    // Déjà posé ? On compare à la minute : c'est ce qui empêche le doublon
    // quand deux consultants ouvrent la même fiche.
    const debut = creneau.heure ? `${creneau.date} ${creneau.heure}` : null
    const pose = debut ? candAppts.find((x) => x.prospect === candidat && String(x.startsAt).slice(0, 16) === debut) : undefined
    return (
      <MettreAgenda
        creneau={creneau}
        telephone={s.candidates.find((c) => c.name === candidat)?.phone || ''}
        dejaPose={pose ? { quand: String(pose.startsAt) } : null}
        onVoir={() => { setAnswersView(null); setApptFocus(candidat); set({ view: 'rendezvous', openIdx: null, openCand: null }) }}
        onPoser={async (v) => {
          const p2 = (n: number) => String(n).padStart(2, '0')
          // La durée s'exprime par la fin : l'agenda ne stocke pas de minutes,
          // il stocke deux bornes.
          const fin = new Date(`${v.date}T${v.heure}:00`)
          fin.setMinutes(fin.getMinutes() + v.duree)
          const finStr = `${fin.getFullYear()}-${p2(fin.getMonth() + 1)}-${p2(fin.getDate())} ${p2(fin.getHours())}:${p2(fin.getMinutes())}:00`
          const id = await saveAppointment(null, {
            prospect: candidat, title: `Rendez-vous · ${r.label}`,
            startsAt: `${v.date} ${v.heure}:00`, endsAt: finStr,
            location: v.lieu || null, apptType: v.type,
          })
          if (id == null) return false
          // Le rappel de la veille à 9 h : un rendez-vous qu'on découvre le
          // matin même n'est pas un rendez-vous préparé.
          const veille = new Date(`${v.date}T09:00:00`)
          veille.setDate(veille.getDate() - 1)
          const quandRappel = `${veille.getFullYear()}-${p2(veille.getMonth() + 1)}-${p2(veille.getDate())} 09:00:00`
          const libelle = libelleCreneau({ date: v.date, heure: v.heure, sur: 'certain' })
          const rest = await createReminder(candidat, quandRappel, `Rendez-vous demain — ${libelle}`)
          if (rest) setReminders(rest)
          listAppointments(candidat).then((x) => setCandAppts(x.appointments))
          marquerActivite(candidat)
          showFlash(true, `Rendez-vous posé pour ${candidat} — ${libelle}. Rappel la veille.`)
          return true
        }}
      />
    )
  }

  const cur = s.openIdx == null ? null : s.stages[s.openIdx]
  const ci = s.openCand
  const cd = ci == null ? null : s.candidates[ci]
  const csidx = cd ? clamp(cd.stageIdx, N) : 0
  const mStage = cd ? s.stages[csidx] : null
  // Étape AFFICHÉE dans le panneau : une étape passée en consultation/édition
  // (viewStage) ou l'étape en cours. La progression du candidat ne bouge pas.
  const msidx = s.viewStage != null ? clamp(s.viewStage, N) : csidx
  const vStage = cd ? s.stages[msidx] : null
  const viewingPast = !!cd && s.viewStage != null && msidx !== csidx
  let missingReq = 0
  if (cd && mStage) mStage.docs.forEach((d) => { const ds = cd.docState[csidx + '|' + d.name]; if (d.required && !(ds && ds.received)) missingReq++ })
  // Micro-modules requis non validés par le candidat : un questionnaire marqué
  // « requis » et pas encore rempli est un élément bloquant au même titre qu'un
  // document requis manquant — sinon l'étape se validait sans lui.
  let missingReqMods = 0
  if (cd && mStage) stageModules.forEach((sm) => {
    if (sm.stageIdx !== csidx || !sm.enabled || !sm.required) return
    const fid = Number((sm.config as { formId?: number } | null)?.formId ?? 0)
    // Seul le questionnaire a un signal d'achèvement fiable (réponses du candidat).
    if (sm.moduleKey !== 'questionnaire' || fid <= 0) return
    if (!candFormAnswers.some((a) => a.formId === fid)) missingReqMods++
  })
  const candClosed = cd?.closed ?? false
  const atLast = cd ? csidx >= N - 1 && !candClosed : false
  // Ce qui peut réellement partir depuis l'étape en cours : un canal impossible
  // est barré avec son motif plutôt que d'échouer après le clic. Même règle que
  // la modale de renvoi — c'est la même question posée au même endroit.
  const wizCaps: Record<WizCanal, WizCap> = (() => {
    const vide: WizCap = { ok: false, raison: '' }
    if (!cd || !mStage) return { email: vide, sms: vide, whatsapp: vide }
    const court = (mStage.smsBody ?? '').trim()
    const tel = (cd.phone ?? '').trim()
    const modeleMail = (mStage.subject || '').trim() !== '' || (mStage.body || '').trim() !== ''
    const courtKo = !tel ? `Aucun numéro de téléphone sur la fiche de ${cd.name}.`
      : !settings?.smsConfigured ? 'Le SMS n’est pas connecté (Paramètres → Intégrations).'
        : !court ? `Aucun texte court sur « ${mStage.name} » — rédigez-le dans Paramètres → Étapes.` : ''
    return {
      email: !cd.email ? { ok: false, raison: `Aucune adresse e-mail sur la fiche de ${cd.name}.` }
        : !settings?.smtpConfigured ? { ok: false, raison: 'L’e-mail n’est pas connecté (⚙ dans Messagerie).' }
          : !modeleMail ? { ok: false, raison: `Aucun modèle d’e-mail sur « ${mStage.name} ».` }
            : { ok: true },
      sms: courtKo ? { ok: false, raison: courtKo } : { ok: true },
      // WhatsApp n'existe pas chez SMSAPI : le canal est refusé, avec sa
      // raison, plutôt que proposé puis silencieusement sans effet.
      whatsapp: { ok: false, raison: "WhatsApp n'est pas disponible chez SMSAPI." },
    }
  })()
  const wizHasForm = !!cd && stageModules.some((m) => m.stageIdx === csidx && m.enabled && m.moduleKey === 'questionnaire'
    && Number((m.config as { formId?: number } | null)?.formId ?? 0) > 0)
  // Étape bloquante : ni document ni module requis ne doit manquer pour avancer.
  const blockedByReq = !!(cd && mStage && mStage.blocking && (missingReq + missingReqMods) > 0)
  const canAdvance = cd ? csidx < N - 1 && !blockedByReq && !candClosed : false
  const canClose = atLast && !blockedByReq
  const advanceHint = blockedByReq
    ? `Étape bloquante : ${[missingReq ? `${missingReq} document(s) requis` : '', missingReqMods ? `${missingReqMods} formulaire(s) requis` : ''].filter(Boolean).join(' et ')} manquant(s).`
    : ''
  /**
   * Quelles sections de la modale d'étape la branche choisie affiche. Une étape
   * validée ou un parcours clos n'a pas de wizard : tout est montré, comme avant.
   * Les sections sont masquées en CSS (`display:none`) et non démontées — la
   * saisie en cours d'une annotation survit à un changement de branche.
   */
  const stageShow = (part: 'docs' | 'rdvEtape' | 'rdvSuivant' | 'contact' | 'notes' | 'valider'): boolean => {
    const step: StageStep = (viewingPast || candClosed) ? 'dossier' : stageStep
    switch (part) {
      case 'docs':       return step === 'valider' || step === 'dossier'
      case 'rdvEtape':   return step === 'rdv' || step === 'dossier'
      case 'rdvSuivant': return step === 'valider' || step === 'rdv' || step === 'dossier'
      case 'contact':    return step === 'contact' || step === 'dossier'
      case 'notes':      return step !== 'ask'
      case 'valider':    return step === 'valider' || step === 'dossier'
    }
  }
  // « En attente » ne compte que les candidats encore en course : un parcours
  // arrêté n'attend plus rien de personne.
  const countWaiting = s.candidates.filter((c) => !isAbandoned(c) && c.waiting && s.stages[clamp(c.stageIdx, N)].blocking).length
  // Localisations proposées dans la fiche candidat : emplacements réels
  // (cd_opportunities) et zones du CRM. « En attente » couvre les candidats
  // venus du formulaire sans emplacement choisi.
  // UNIQUEMENT les emplacements actifs (onglet Emplacements, non archivés).
  // La valeur actuelle du candidat est normalisée vers le libellé canonique
  // (« Tubize — » hérité s'affiche « Tubize ») ; une zone historique qui ne
  // correspond à aucun emplacement actif reste proposée pour ne pas mentir
  // sur la fiche, mais rien d'autre ne s'ajoute.
  const activeOppNames = s.opportunities.filter((o) => !o.archived).map(oppName)
  const cdZoneCanonical = cd && cd.zone && cd.zone !== PENDING_ZONE
    ? (activeOppNames.find((n) => zoneKey(n) === zoneKey(cd.zone)) ?? cd.zone)
    : ''
  const zoneOptions = [...new Set([
    ...activeOppNames,
    ...(cdZoneCanonical && !activeOppNames.some((n) => zoneKey(n) === zoneKey(cdZoneCanonical)) ? [cdZoneCanonical] : []),
  ])]
  /** Micro-modules de l'étape : tous faits ? (null = aucun module attendu) */
  const candModsDone = (c: Candidate): boolean | null => {
    const sidx = clamp(c.stageIdx, N)
    const fids = stageModules
      .filter((sm) => sm.stageIdx === sidx && sm.enabled && sm.moduleKey === 'questionnaire')
      .map((sm) => Number((sm.config as { formId?: number } | null)?.formId ?? 0))
      .filter((fid) => fid > 0)
    if (!fids.length) return null
    const em = (c.email ?? '').toLowerCase()
    if (!em) return false
    return fids.every((fid) => answeredForms.has(`${em}|${fid}`))
  }
  // Candidats « à traiter » : ceux dont un rappel de l'agenda est échu ou tombe
  // aujourd'hui. Même source que la file de l'agenda et de l'Accueil.
  const todoNames = useMemo(() => {
    const end = new Date(); end.setHours(23, 59, 59, 999)
    return new Set(reminders.filter((r) => new Date(r.dueAt.replace(' ', 'T')).getTime() <= end.getTime()).map((r) => r.candidate))
  }, [reminders])
  // Tout candidat ayant au moins un rappel ouvert, quelle que soit son échéance.
  const remindedNames = useMemo(() => new Set(reminders.map((r) => r.candidate)), [reminders])

  /**
   * Fiche d'évaluation d'immersion (#immersion=<jeton>) — rendue AVANT
   * l'écran de connexion et avant même le test de session : l'accompagnant
   * est souvent un franchisé sans compte CRM. Lui demander de se connecter
   * le jour de l'immersion serait le meilleur moyen de ne jamais recevoir sa
   * fiche. C'est le jeton qui autorise, et il n'ouvre que cette évaluation.
   */
  if (jetonImmersion) return <ImmersionForm token={jetonImmersion} />

  if (auth === 'checking') return <div style={{ minHeight: '100vh', background: '#FCFBF8' }} />
  if (auth === 'out') return <LoginGate onDone={(u) => { setUser(u); setAuth('in') }} />

  return (
    <>
      <div className="crm-app" style={{ fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: '#232220', background: '#FCFBF8', minHeight: '100vh', WebkitFontSmoothing: 'antialiased' }}>
        {/* HEADER */}
        <header style={{ position: 'sticky', top: 0, zIndex: 50, background: 'rgba(252,251,248,.92)', backdropFilter: 'blur(12px)', borderBottom: '1px solid rgba(35,34,32,.07)' }}>
          <div className="crm-topbar" style={{ maxWidth: 1120, margin: '0 auto', padding: '13px 28px 11px' }}>
            {/* top row : logo + compte */}
            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 18, flexWrap: 'wrap' }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 16, minWidth: 0 }}>
                <img src="img/logo.png" alt="L'Atelier By" style={{ height: 19, width: 'auto', display: 'block' }} />
                <span style={{ width: 1, height: 20, background: 'rgba(35,34,32,.14)' }} />
                <span style={{ fontSize: '10.5px', letterSpacing: '.2em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, whiteSpace: 'nowrap' }}>CRM · Recrutement</span>
              </div>
              <div className="crm-search" style={{ position: 'relative', flex: '1 1 auto', maxWidth: 320, margin: '0 10px' }}>
                <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="🔎 Rechercher : candidat, note, mail, contrat, emplacement…" style={{ width: '100%', boxSizing: 'border-box', border: '1px solid rgba(35,34,32,.12)', background: '#fff', borderRadius: 999, padding: '8px 15px', fontSize: '12.5px', fontFamily: 'inherit', color: '#232220', outline: 'none' }} />
                {search.trim().length >= 2 && (
                  <div style={{ position: 'absolute', top: 'calc(100% + 6px)', left: 0, right: 0, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, boxShadow: '0 12px 32px rgba(28,26,24,.14)', padding: 6, zIndex: 70, maxHeight: 380, overflowY: 'auto' }}>
                    {searchResults.length === 0
                      ? <div style={{ padding: '10px 12px', fontSize: '12.5px', color: '#B8B2A8' }}>Aucun résultat.</div>
                      : searchResults.map((res, k) => {
                        const cat = SEARCH_CATS[res.type]
                        return (
                          <button key={k} onClick={() => openResult(res)} className="crm-menuitem" style={{ width: '100%', textAlign: 'left', display: 'flex', alignItems: 'center', gap: 10, border: 'none', background: 'none', borderRadius: 8, padding: '8px 10px', cursor: 'pointer', fontFamily: 'inherit' }}>
                            <span style={{ flex: '0 0 auto', fontSize: '9.5px', fontWeight: 700, letterSpacing: '.03em', textTransform: 'uppercase', borderRadius: 6, padding: '3px 7px', background: cat.bg, color: cat.color, width: 62, textAlign: 'center' }}>{cat.label}</span>
                            <span style={{ minWidth: 0, flex: 1 }}>
                              <span style={{ display: 'block', fontSize: '13px', fontWeight: 600, color: '#232220', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{res.title}</span>
                              {res.sub && <span style={{ display: 'block', fontSize: '11px', color: '#8A847C', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{res.sub}</span>}
                            </span>
                          </button>
                        )
                      })}
                  </div>
                )}
              </div>
              <div ref={acctRef} style={{ position: 'relative', flex: '0 0 auto' }}>
                <button className="crm-acct-btn" onClick={() => setAcctOpen((o) => !o)} aria-haspopup="menu" aria-expanded={acctOpen} title="Mon compte" style={{ display: 'flex', alignItems: 'center', gap: 9, padding: '5px 9px 5px 6px', borderRadius: 999, border: '1px solid ' + (acctOpen || s.view === 'settings' ? 'rgba(141,29,44,.25)' : 'rgba(35,34,32,.12)'), background: acctOpen ? '#F9EEF0' : '#fff', cursor: 'pointer', fontFamily: 'inherit', transition: 'all .2s' }}>
                  <span className="crm-acct-avatar" style={{ width: 30, height: 30, flex: '0 0 auto', borderRadius: '50%', background: ACCENT, color: '#fff', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '11.5px', fontWeight: 600, letterSpacing: '.02em' }}>{initials(user?.name || user?.email || '?')}</span>
                  <span className="crm-hidecol" style={{ fontSize: '12.5px', fontWeight: 600, color: '#3A3833', maxWidth: 150, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{user?.name || user?.email}</span>
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#8A847C" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" style={{ flex: '0 0 auto', transform: acctOpen ? 'rotate(180deg)' : 'none', transition: 'transform .2s' }}><polyline points="6 9 12 15 18 9" /></svg>
                </button>
                {acctOpen && (
                  <div role="menu" className="crm-acct-menu" style={{ position: 'absolute', top: 'calc(100% + 8px)', right: 0, minWidth: 232, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 14, boxShadow: '0 12px 32px rgba(28,26,24,.14)', padding: 7, zIndex: 60, animation: 'crmUp .16s ease' }}>
                    <div style={{ padding: '9px 11px 11px', borderBottom: '1px solid rgba(35,34,32,.07)', marginBottom: 6 }}>
                      <div style={{ fontSize: '13.5px', fontWeight: 600, color: '#232220', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{user?.name || '—'}</div>
                      {user?.email && <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 2, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{user.email}</div>}
                    </div>
                    <button role="menuitem" onClick={() => { setAcctOpen(false); set({ view: 'repertoire', openIdx: null, openCand: null }) }} className="crm-menuitem" style={acctItem(s.view === 'repertoire')}>
                      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke={s.view === 'repertoire' ? ACCENT : '#5C5950'} strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"><path d="M4 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H4z" /><path d="M4 4v18M8 9h8M8 13h6" /></svg>
                      Répertoire
                    </button>
                    <button role="menuitem" onClick={() => { setAcctOpen(false); set({ view: 'archives', openIdx: null, openCand: null }) }} className="crm-menuitem" style={acctItem(s.view === 'archives')}>
                      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke={s.view === 'archives' ? ACCENT : '#5C5950'} strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"><rect x="3" y="4" width="18" height="4" rx="1" /><path d="M5 8v11a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8M10 12h4" /></svg>
                      <span>Archives</span>
                    </button>
                    <button role="menuitem" onClick={() => { setAcctOpen(false); set({ view: 'implantations', openIdx: null, openCand: null }) }} className="crm-menuitem" style={acctItem(s.view === 'implantations')}>
                      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke={s.view === 'implantations' ? ACCENT : '#5C5950'} strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"><path d="M3 21h18M5 21V7l7-4 7 4v14" /><path d="M9 21v-6h6v6" /></svg>
                      <span>Implantations</span>
                    </button>
                    <button role="menuitem" onClick={() => { setAcctOpen(false); set({ view: 'settings', openIdx: null, openCand: null }) }} className="crm-menuitem" style={acctItem(s.view === 'settings')}>
                      <Gear stroke={s.view === 'settings' ? ACCENT : '#5C5950'} />
                      <span>Paramètres</span>
                    </button>
                    <button role="menuitem" onClick={() => { setAcctOpen(false); setGuideOpen(true) }} className="crm-menuitem" style={acctItem(false)}>
                      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"><circle cx="12" cy="12" r="10" /><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3" /><line x1="12" y1="17" x2="12.01" y2="17" /></svg>
                      <span>Prise en main / Aide</span>
                    </button>
                    <button role="menuitem" onClick={() => { setAcctOpen(false); doLogout() }} className="crm-menuitem" style={acctItem(false)}>
                      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" /><polyline points="16 17 21 12 16 7" /><line x1="21" y1="12" x2="9" y2="12" /></svg>
                      <span>Déconnexion</span>
                    </button>
                  </div>
                )}
              </div>
            </div>
            {/* nav toggle : les vignettes sur une ligne, style segmenté */}
            <nav style={{ display: 'flex', justifyContent: 'center', marginTop: 12 }}>
              <div ref={navRef} className="crm-navtoggle" style={{ display: 'inline-flex', gap: 3, background: '#F1ECE4', border: '1px solid rgba(35,34,32,.07)', borderRadius: 13, padding: 4, maxWidth: '100%', overflowX: 'auto' }}>
                <Tab active={s.view === 'accueil'} onClick={() => set({ view: 'accueil', openIdx: null, openCand: null })} icon={<><path d="M3 9.5 12 3l9 6.5" /><path d="M5 10v10h14V10M9 20v-6h6v6" /></>}>Accueil</Tab>
                {/* Une ligne par candidat, et une seule modale pour agir. */}
                <Tab active={s.view === 'parcours'} onClick={() => set({ view: 'parcours', openIdx: null, openCand: null })} icon={<><path d="M3 12h18" /><circle cx="6" cy="12" r="2.5" /><circle cx="12" cy="12" r="2.5" /><circle cx="18" cy="12" r="2.5" /></>}>Parcours</Tab>
                <Tab active={s.view === 'locations'} onClick={() => set({ view: 'locations', openIdx: null, openCand: null })} icon={<><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0Z" /><circle cx="12" cy="10" r="3" /></>}>Par localisation</Tab>
                <Tab active={s.view === 'emplacements'} onClick={() => set({ view: 'emplacements', openIdx: null, openCand: null })} icon={<><path d="M3 9l1.5-5h15L21 9M4 9v11h16V9M9 20v-6h6v6" /></>}>Emplacements</Tab>
                <Tab active={s.view === 'documents'} onClick={() => set({ view: 'documents', openIdx: null, openCand: null })} icon={<><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><path d="M14 2v6h6M9 13h6M9 17h6" /></>}>Documents</Tab>
                <Tab active={s.view === 'rendezvous'} onClick={() => set({ view: 'rendezvous', openIdx: null, openCand: null })} icon={<><rect x="3" y="4" width="18" height="18" rx="2" /><path d="M16 2v4M8 2v4M3 10h18" /></>}>Rendez-vous</Tab>
                <Tab active={s.view === 'messagerie'} notify={unread > 0} onClick={() => { setMsgFocus(null); set({ view: 'messagerie', openIdx: null, openCand: null }) }} icon={<><path d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z" /><path d="m22 6-10 7L2 6" /></>}>Messagerie</Tab>
                <Tab active={s.view === 'analyse'} onClick={() => set({ view: 'analyse', openIdx: null, openCand: null })} icon={<><path d="M3 3v18h18" /><rect x="7" y="12" width="3" height="5" /><rect x="12" y="8" width="3" height="9" /><rect x="17" y="5" width="3" height="12" /></>}>Analyse</Tab>
              </div>
            </nav>
          </div>
        </header>

        <main className="crm-main" style={{ maxWidth: 1120, margin: '0 auto' }}>
          {s.view === 'accueil' && (
            <Dashboard
              candidates={s.candidates} stages={s.stages} unread={unread} userName={user?.name ?? ''} campaigns={campaigns}
              ready={loaded.current}
              reminders={reminders}
              onReminderDone={onReminderDone}
              onOpenCandidate={(idx) => ouvrirParcours(idx)}
              goto={(v) => set({ view: v, openIdx: null, openCand: null })}
            />
          )}
          {/* ---- PARCOURS : une ligne par candidat ----
              Le CRM ne pose qu'une question — où en est chacun, et qu'est-ce
              qu'on en fait. Une ligne y répond d'un coup d'œil ; le clic ouvre
              la modale, toujours la même, où l'on agit. */}
          {s.view === 'parcours' && (
            <div style={{ animation: 'crmUp .3s ease' }}>
              {/* Le bouton d'encodage vit ICI : c'est le seul écran des
                  personnes depuis que Contacts et Candidats ont fusionné. */}
              <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 16, flexWrap: 'wrap', marginBottom: 22 }}>
                <div>
                  <p style={eyebrow}>Candidats</p>
                  <h1 style={h1}>{lignes.length} {portee === 'dormants' ? (lignes.length > 1 ? 'dossiers dormants' : 'dossier dormant') : portee === 'tous' ? 'parcours' : (lignes.length > 1 ? 'parcours en cours' : 'parcours en cours')}</h1>
                  <p style={{ fontSize: '13px', color: '#8A847C', margin: '6px 0 0', lineHeight: 1.6 }}>
                    Une ligne = un parcours. Le point plein dit où on en est ; cliquez n'importe où sur la ligne.
                  </p>
                  {/* Le périmètre AVANT le tri : sur dix contacts, huit ne
                      donnent jamais suite. Les garder dans la même liste que
                      les dossiers qu'on travaille vidait la liste de son sens. */}
                  {(() => {
                    // Les compteurs obéissent au filtre de lieu : afficher
                    // « En cours 40 » au-dessus d'une liste de 3 dossiers
                    // tubiziens ferait douter du filtre, pas du compteur.
                    const dansLeLieu = (c: Candidate) => !lieuFiltre || (lieuFiltre === SANS_LIEU ? !zoneKey(c.zone) : zoneKey(c.zone) === lieuFiltre)
                    const vivants = s.candidates.filter((c) => !c.closed && !c.autoArchived && dansLeLieu(c) && estVivant(c, prochainRappel.has(c.name))).length
                    const dormants = s.candidates.filter((c) => !c.closed && !c.autoArchived && dansLeLieu(c) && !estVivant(c, prochainRappel.has(c.name))).length
                    return (
                      <div style={{ display: 'flex', alignItems: 'center', gap: 7, marginTop: 12, flexWrap: 'wrap' }}>
                        {([
                          ['vivants', 'En cours', vivants, "Un rappel posé, un mouvement récent, ou une étape franchie."],
                          ['dormants', 'Dormants', dormants, `Aucun rappel, aucun mouvement depuis ${JOURS_DORMANT} jours, jamais sortis de la 1re étape.`],
                          ['tous', 'Tous', vivants + dormants, 'Tous les dossiers ouverts.'],
                        ] as const).map(([k, lbl, n, aide]) => (
                          <button key={k} onClick={() => setPortee(k)} title={aide}
                            style={{ display: 'inline-flex', alignItems: 'center', gap: 7, border: '1px solid ' + (portee === k ? ACCENT : 'rgba(35,34,32,.16)'), background: portee === k ? ACCENT : '#fff', color: portee === k ? '#fff' : '#5C5950', borderRadius: 999, padding: '6px 13px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
                            {lbl}
                            <span style={{ fontSize: '11px', fontWeight: 700, background: portee === k ? 'rgba(255,255,255,.22)' : '#F1ECE4', color: portee === k ? '#fff' : '#8A847C', borderRadius: 999, padding: '1px 7px' }}>{n}</span>
                          </button>
                        ))}
                      </div>
                    )
                  })()}
                  {/* Filtrer par lieu : trier rassemble, filtrer isole. Sur une
                      liste longue, « qui travaille sur Tubize ? » ne doit pas
                      obliger à faire défiler jusqu'au bon bloc. Une liste
                      déroulante et non des pastilles : le nombre d'emplacements
                      grandit, la rangée de pastilles, elle, ne grandit pas bien. */}
                  {(() => {
                    const ouverts = s.candidates
                      .filter((c) => !c.closed && !c.autoArchived)
                      .filter((c) => portee === 'tous' ? true : (portee === 'vivants') === estVivant(c, prochainRappel.has(c.name)))
                    // Un compte par CLÉ, pas par libellé, et on affiche le nom
                    // canonique de l'emplacement quand il en existe un : sinon
                    // « Tubize » et « Tubize — » feraient deux lignes.
                    const par = new Map<string, { label: string; n: number }>()
                    let sans = 0
                    for (const c of ouverts) {
                      const k = zoneKey(c.zone)
                      if (!k) { sans++; continue }
                      const prev = par.get(k)
                      const canon = activeOppNames.find((n) => zoneKey(n) === k)
                      par.set(k, { label: canon ?? prev?.label ?? (c.zone || '').trim().replace(/\s*[—–-]\s*$/, ''), n: (prev?.n ?? 0) + 1 })
                    }
                    const liste = [...par.entries()].sort((a, b) => a[1].label.localeCompare(b[1].label, 'fr'))
                    // Un lieu choisi qui n'a plus personne dans ce périmètre reste
                    // dans la liste : sinon le filtre se viderait en silence et on
                    // croirait à un bug plutôt qu'à un « zéro » légitime.
                    const orphelin = lieuFiltre && lieuFiltre !== SANS_LIEU && !par.has(lieuFiltre)
                    const actif = lieuFiltre !== ''
                    return (
                      <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginTop: 10, flexWrap: 'wrap' }}>
                        <span style={{ fontSize: '11.5px', color: '#8A847C', fontWeight: 600 }}>Lieu</span>
                        <select value={lieuFiltre} onChange={(e) => setLieuFiltre(e.target.value)}
                          title="N'afficher que les dossiers qui visent cet emplacement."
                          style={{ border: '1px solid ' + (actif ? ACCENT : 'rgba(35,34,32,.16)'), background: actif ? ACCENT : '#fff', color: actif ? '#fff' : '#5C5950', borderRadius: 999, padding: '5px 12px', fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', maxWidth: 260 }}>
                          <option value="">Tous les lieux ({ouverts.length})</option>
                          {liste.map(([k, v]) => <option key={k} value={k}>{v.label} ({v.n})</option>)}
                          {orphelin && <option value={lieuFiltre}>Ce lieu (0)</option>}
                          {(sans > 0 || lieuFiltre === SANS_LIEU) && <option value={SANS_LIEU}>Sans lieu ({sans})</option>}
                        </select>
                        {actif && (
                          <button onClick={() => setLieuFiltre('')} title="Retirer le filtre de lieu"
                            style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '5px 11px', fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
                            ✕ Tous les lieux
                          </button>
                        )}
                      </div>
                    )
                  })()}
                  {portee === 'dormants' && (
                    <p style={{ fontSize: '12px', color: '#8A847C', margin: '9px 0 0', lineHeight: 1.55, maxWidth: '62ch' }}>
                      Ces dossiers n'ont aucun rappel, n'ont pas bougé depuis {JOURS_DORMANT} jours et ne sont jamais sortis de la première étape. Poser un rappel sur l'un d'eux le ramène aussitôt dans « En cours ».
                    </p>
                  )}
                  {/* Le tri : par immobilité (ce qui dort) ou par rappel (ce
                      qui est prévu). Les rappels vivaient dans l'écran
                      Rendez-vous, loin des dossiers qu'ils concernent. */}
                  <div style={{ display: 'flex', alignItems: 'center', gap: 7, marginTop: 10, flexWrap: 'wrap' }}>
                    <span style={{ fontSize: '11.5px', color: '#8A847C', fontWeight: 600 }}>Trier par</span>
                    {([
                      ['mouvement', 'Immobilité', "Du dossier qui a bougé le plus anciennement au plus récent."],
                      ['rappel', 'Prochain rappel', "Par date de rappel ; les dossiers sans rappel ferment la liste."],
                      ['lieu', '📍 Localisation', "Regroupe les dossiers qui visent le même endroit ; sans lieu en fin de liste."],
                    ] as const).map(([k, lbl, aide]) => (
                      <button key={k} onClick={() => setTriCle(k)} title={aide}
                        style={{ border: '1px solid ' + (triCle === k ? ACCENT : 'rgba(35,34,32,.16)'), background: triCle === k ? ACCENT : '#fff', color: triCle === k ? '#fff' : '#5C5950', borderRadius: 999, padding: '5px 12px', fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>{lbl}</button>
                    ))}
                    {/* Le sens se dit dans les mots du tri en cours : « croissant »
                        ne veut pas dire la même chose pour une date et pour un nom
                        de commune. */}
                    <button onClick={() => setTriAsc((v) => !v)}
                      title={triCle === 'lieu'
                        ? (triAsc ? 'A → Z — dans l\'ordre alphabétique des lieux' : 'Z → A — dans l\'ordre alphabétique inverse')
                        : (triAsc ? 'Croissant — du plus proche au plus lointain' : 'Décroissant — du plus lointain au plus proche')}
                      style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '5px 11px', fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
                      {triCle === 'lieu' ? (triAsc ? '↑ A → Z' : '↓ Z → A') : (triAsc ? '↑ Croissant' : '↓ Décroissant')}
                    </button>
                  </div>
                </div>
                <div style={{ display: 'flex', gap: 10, alignItems: 'center', flex: '0 0 auto' }}>
                  {/* Le Parcours ne montre que les dossiers vivants : le chemin
                      vers la liste complète part d'ici, sinon personne ne la
                      trouve dans le menu du compte. */}
                  <button onClick={() => set({ view: 'repertoire', openIdx: null, openCand: null })}
                    style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '11px 16px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>
                    Tous les candidats →
                  </button>
                  <button className="crm-cta" onClick={() => setAddOpen(true)}
                    style={{ border: 'none', background: ACCENT, color: '#fff', borderRadius: 999, padding: '12px 20px', fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>
                    + Nouveau candidat
                  </button>
                </div>
              </div>
              {lignes.length === 0 && (
                <div style={{ fontSize: '13px', color: '#8A847C' }}>Aucun parcours en cours.</div>
              )}
              {lignes.map(({ c, idx }) => (
                <button key={idx} onClick={() => ouvrirParcours(idx)}
                  style={{
                    display: 'flex', alignItems: 'center', gap: 20, width: '100%', textAlign: 'left',
                    background: '#fff', border: '1px solid rgba(35,34,32,.11)', borderRadius: 14,
                    padding: '14px 18px', marginBottom: 9, cursor: 'pointer', fontFamily: 'inherit', color: 'inherit',
                  }}>
                  <span style={{ flex: '0 0 190px', minWidth: 0 }}>
                    <span style={{ display: 'block', fontSize: '14.5px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{c.name}</span>
                    <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', marginTop: 2, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{c.zone || 'En attente'}</span>
                  </span>
                  {/* Colonne dédiée, largeur fixe : une pastille accolée à un
                      nom de longueur variable ne s'aligne plus d'une ligne à
                      l'autre et devient illisible. */}
                  <span style={{ flex: '0 0 26px', width: 26, display: 'inline-flex', alignItems: 'center', justifyContent: 'center' }}>
                    {(() => {
                      const q = etatQuestionnaire(c)
                      if (!q) return null
                      const ok = q === 'repondu'
                      return (
                        <span title={ok ? 'Questionnaire de l\'étape : répondu' : "Questionnaire de l'étape : en attente de sa réponse"}
                          style={{ width: 11, height: 11, borderRadius: '50%', background: ok ? '#1A6629' : 'transparent', border: ok ? 'none' : '2px solid #D8D2C8' }} />
                      )
                    })()}
                  </span>
                  <span style={{ flex: 1, minWidth: 0 }}>
                    <ParcoursLigne c={c} stages={s.stages} phases={phases} nomsPhases="courante" />
                    <span style={{ display: 'block', fontSize: '11.5px', color: '#5C5950', marginTop: 7 }}>{ouLigne(c, s.stages)}</span>
                  </span>
                  {/* Colonne dédiée, largeur fixe : la date de rappel doit
                      s'aligner d'une ligne à l'autre pour se comparer d'un
                      coup d'œil. */}
                  <span style={{ flex: '0 0 132px', width: 132, textAlign: 'right' }}>
                    {(() => {
                      const r = prochainRappel.get(c.name)
                      if (!r) return <span style={{ fontSize: '11.5px', color: '#C7C1B6' }}>aucun rappel</span>
                      const t = new Date(r.dueAt.replace(' ', 'T'))
                      const retard = t.getTime() < Date.now()
                      return (
                        <span title={`${r.reason} · ${dueLabel(r.dueAt)}`}>
                          <span style={{ display: 'block', fontSize: '10px', letterSpacing: '.12em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600 }}>Rappel</span>
                          <span style={{ display: 'block', fontSize: '12.5px', fontWeight: 700, color: retard ? '#9B2C2C' : '#232220', marginTop: 2 }}>
                            {t.toLocaleDateString('fr-BE', { day: '2-digit', month: 'short' })}
                          </span>
                          <span style={{ display: 'block', fontSize: '10.5px', color: retard ? '#9B2C2C' : '#8A847C' }}>{retard ? 'en retard' : t.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })}</span>
                        </span>
                      )
                    })()}
                  </span>
                </button>
              ))}
            </div>
          )}
          {/* ---- PAR LOCALISATION ---- */}
          {s.view === 'locations' && (
            <div style={{ animation: 'crmUp .3s ease' }}>
              <div style={{ marginBottom: 24 }}>
                <p style={eyebrow}>Répartition géographique</p>
                <h1 style={{ ...h1, marginBottom: 10 }}>Candidats par localisation</h1>
                <p style={{ fontSize: '14.5px', lineHeight: 1.6, color: '#8A847C', margin: 0, maxWidth: '58ch' }}>Quels candidats sont positionnés sur quel emplacement. Les emplacements affichés proviennent de l'onglet « Emplacements ».</p>
              </div>
              {/* 3 tuiles par ligne (demande client : colonnes ~30 % plus larges). */}
              <div className="crm-loc-grid">
                {(() => {
                  // Buckets derived from the live emplacements (cd_opportunities) so
                  // this view stays in sync with the « Emplacements » tab. Any
                  // candidate whose zone matches no emplacement lands in « Non positionnés ».
                  const KMAP: Record<string, { label: string; bg: string; fg: string }> = {
                    avail: { label: 'Disponible', bg: '#F7EFE6', fg: '#6b4420' },
                    prospect: { label: 'Prospection', bg: '#EFEDF6', fg: '#4B3F7A' },
                    signed: { label: 'Bail signé', bg: '#E7F2EA', fg: '#1A6629' },
                    works: { label: 'Travaux en cours', bg: '#F9EEF0', fg: ACCENT },
                  }
                  const withIdx = s.candidates.map((c, i) => ({ c, i }))
                  // Un emplacement attribué est archivé pour les propositions, mais il
                  // reste ICI : c'est là qu'on suit le candidat retenu.
                  const cards = s.opportunities.filter((o) => !o.archived || o.assignedCandidateId).map((o) => {
                    const name = oppName(o)
                    const k = o.assignedCandidateId ? { label: `★ retenu(e) : ${o.assignedName || '—'}`, bg: '#E7F2EA', fg: '#1A6629' } : (KMAP[o.kind] ?? { label: o.kind, bg: '#F1ECE4', fg: '#8A847C' })
                    // Correspondance tolérante (zoneKey) : « Tubize — » enregistré
                    // hier rejoint bien la colonne « Tubize ».
                    // Rattachement par identifiant d'abord (opp_id), puis libellé, puis ville.
                    return { id: o.id, name, type: k.label, bg: k.bg, fg: k.fg, assigned: !!o.assignedCandidateId, meta: [o.surface, o.completion].filter(Boolean).join(' · '), list: withIdx.filter((x) => memeLieu(x.c, o)) }
                  })
                  const places = new Set(cards.flatMap((c) => c.list.map((x) => x.c.name)))
                  const orphans = withIdx.filter((x) => !places.has(x.c.name))
                  const all = orphans.length
                    ? [...cards, { id: 0, name: 'Non positionnés', type: 'Sans emplacement', bg: '#F1ECE4', fg: '#8A847C', assigned: false, meta: '', list: orphans }]
                    : cards
                  if (!all.length) return <div style={{ fontSize: '13.5px', color: '#B8B2A8', gridColumn: '1 / -1', padding: '8px 2px' }}>Aucun emplacement. Ajoutez-en dans l'onglet « Emplacements ».</div>
                  return all.map((z) => (
                    <div key={z.name} className="crm-card" style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: 20, boxShadow: '0 1px 2px rgba(28,59,46,.04)', transition: 'border-color .2s,box-shadow .25s' }}>
                      <div style={{ display: 'flex', alignItems: 'flex-start', justifyContent: 'space-between', gap: 12, marginBottom: 16 }}>
                        <div style={{ minWidth: 0 }}>
                          <div style={{ fontSize: '15.5px', fontWeight: 600, letterSpacing: '-.01em' }}>{z.name}</div>
                          <div style={{ display: 'flex', alignItems: 'center', gap: 6, marginTop: 6, minWidth: 0 }}><span title={z.type} style={{ fontSize: '11px', fontWeight: 600, color: z.fg, background: z.bg, borderRadius: 6, padding: '2px 8px', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', maxWidth: '100%' }}>{z.type}</span>{z.meta && !z.assigned && <span style={{ fontSize: '11.5px', color: '#B8B2A8', whiteSpace: 'nowrap' }}>{z.meta}</span>}</div>
                        </div>
                        <span style={{ display: 'inline-flex', alignItems: 'center', gap: 8, flex: '0 0 auto' }}>
                          {/* Archiver depuis ICI : l'emplacement se ferme là où
                              on constate qu'il n'a plus de candidat, pas dans un
                              autre onglet qu'il faut penser à aller chercher. */}
                          {z.id > 0 && z.assigned && (
                            <button title="Libérer cet emplacement — il redevient proposable aux candidats. Le dossier du candidat retenu n'est pas modifié."
                              onClick={async (e) => {
                                e.stopPropagation()
                                if (!window.confirm(`Libérer l'emplacement « ${z.name} » ?\n\nIl redevient proposable à tous les candidats. Le dossier du candidat retenu n'est pas modifié : à vous de décider de sa suite.`)) return
                                const ok = await libererOpportunity(z.id)
                                if (!ok) { showFlash(false, `L'emplacement « ${z.name} » n'a pas pu être libéré.`); return }
                                listOpportunities().then((o) => set({ opportunities: o }))
                                showFlash(true, `Emplacement « ${z.name} » libéré — de nouveau proposé aux candidats.`)
                              }}
                              style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#8A847C', borderRadius: 8, padding: '5px 10px', fontSize: '11.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>Libérer</button>
                          )}
                          {z.id > 0 && !z.assigned && (
                            <button title="Archiver cet emplacement — il disparaît de cet écran et des listes de choix, sans rien supprimer."
                              onClick={async (e) => {
                                e.stopPropagation()
                                if (!window.confirm(`Archiver l'emplacement « ${z.name} » ?\n\nIl disparaît de cet écran et des listes de choix. Les ${z.list.length} candidat(s) qui y sont rattachés ne sont pas modifiés. Réversible depuis l'onglet Emplacements.`)) return
                                const ok = await archiveOpportunity(z.id, true)
                                if (!ok) { showFlash(false, `L'emplacement « ${z.name} » n'a pas pu être archivé.`); return }
                                listOpportunities().then((o) => set({ opportunities: o }))
                                showFlash(true, `Emplacement « ${z.name} » archivé. Vous pouvez le rouvrir dans l'onglet Emplacements.`)
                              }}
                              style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#8A847C', borderRadius: 8, padding: '5px 10px', fontSize: '11.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>Archiver</button>
                          )}
                          <span style={{ width: 34, height: 34, flex: '0 0 auto', borderRadius: 10, background: '#232220', color: '#FCFBF8', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '14px', fontWeight: 600 }}>{z.list.length}</span>
                        </span>
                      </div>
                      <div style={{ display: 'flex', flexDirection: 'column', gap: 9 }}>
                        {z.list.map(({ c, i }) => {
                          const sidx = clamp(c.stageIdx, N); const stg = s.stages[sidx]
                          // Micro-modules demandés à l'étape courante : une seule
                          // colonne d'icône (la première pastille, « +n » en info-bulle)
                          // — même logique que les lignes du Suivi.
                          const mods = stageModules.filter((sm) => sm.stageIdx === sidx && sm.enabled)
                          const m0 = mods[0]
                          const fid = m0 ? Number((m0.config as { formId?: number } | null)?.formId ?? 0) : 0
                          const done = !!m0 && m0.moduleKey === 'questionnaire' && fid > 0 && !!c.email && answeredForms.has(`${c.email!.toLowerCase()}|${fid}`)
                          // Un candidat sorti reste listé sur son emplacement —
                          // c'est utile pour juger une zone — mais il ne doit
                          // pas se lire comme un dossier vivant : fond rouge
                          // pâle, nom barré, et le motif à la place de l'étape.
                          const sorti = !!c.closed
                          return (
                            <div key={i} onClick={() => set({ openCand: i })} className="crm-row" style={{ display: 'flex', alignItems: 'center', gap: 9, padding: '9px 10px', borderRadius: 10, cursor: 'pointer', transition: 'background .18s', background: sorti ? '#FBF1F2' : undefined, boxShadow: sorti ? 'inset 3px 0 0 ' + ACCENT : undefined }}>
                              <span style={{ ...avatar(i, 30), opacity: sorti ? 0.5 : 1 }}>{initials(c.name)}</span>
                              <div style={{ flex: 1, minWidth: 0 }}>
                                <div style={{ fontSize: '13.5px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', color: sorti ? ACCENT : undefined, textDecoration: sorti ? 'line-through' : undefined }}>{c.name}</div>
                                <div style={{ fontSize: '11.5px', color: sorti ? ACCENT : '#8A847C', fontWeight: sorti ? 600 : undefined, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
                                  {sorti ? `Sorti${c.closureReason ? ' — ' + c.closureReason : ''}${c.closedDate ? ' · ' + c.closedDate : ''}` : stg.name}
                                </div>
                              </div>
                              {/* Colonnes de largeur FIXE : badge de fraîcheur, icône module
                                  puis badge d'étape restent alignés verticalement sur toutes les tuiles. */}
                              <span style={{ width: 26, flex: '0 0 auto', display: 'inline-flex', alignItems: 'center', justifyContent: 'center' }}><FreshBadge c={c} /></span>
                              <span style={{ width: 24, height: 24, flex: '0 0 auto', display: 'inline-flex', alignItems: 'center', justifyContent: 'center' }}>
                                {m0 && (
                                  <span title={`${mods.map((m) => m.title).join(' · ')} — ${done ? 'validé par le candidat · voir ses réponses' : 'en attente'}${mods.length > 1 ? ` (+${mods.length - 1})` : ''}`}
                                    onClick={done ? (e) => { e.stopPropagation(); void openAnswers(c.name, c.email ?? '', fid) } : undefined}
                                    style={{ width: 24, height: 24, borderRadius: 7, background: done ? '#E7F2EA' : '#F1EFEA', border: '1px solid ' + (done ? 'rgba(26,102,41,.25)' : 'rgba(35,34,32,.1)'), display: 'inline-flex', alignItems: 'center', justifyContent: 'center', cursor: done ? 'pointer' : 'default' }}>
                                    {done ? <Check stroke="#1A6629" /> : <span style={{ fontSize: 12, filter: 'grayscale(1)', opacity: .55 }}>{stageModuleKind(m0.moduleKey).icon}</span>}
                                  </span>
                                )}
                              </span>
                              <span title={stg.name} style={{ width: 46, flex: '0 0 auto', boxSizing: 'border-box', textAlign: 'center', fontSize: '11px', fontWeight: 700, color: '#5C5950', background: '#F1EFEA', border: '1px solid rgba(35,34,32,.08)', borderRadius: 999, padding: '3px 0' }}>{sidx + 1}/{N}</span>
                            </div>
                          )
                        })}
                        {z.list.length === 0 && <div style={{ fontSize: '12.5px', color: '#B8B2A8', padding: '6px 10px' }}>Aucun candidat positionné.</div>}
                      </div>
                      {/* Informer tout l'emplacement d'un coup : c'est le geste
                          qu'on vient faire ici (une ouverture, une séance
                          d'information), et il n'existait nulle part. */}
                      {(() => {
                        // Le bouton annonce le nombre qu'il va RÉELLEMENT
                        // toucher : les dossiers arrêtés sont écartés par
                        // défaut dans le composeur (une case les ramène).
                        const actifs = z.list.filter((x) => !x.c.closed)
                        if (actifs.length === 0) return null
                        return (
                          <button onClick={() => setGroupe({ titre: z.name, fiches: z.list.map((x) => x.c) })}
                            title={`Écrire aux ${actifs.length} candidats en cours de ${z.name} — e-mail ou SMS. Les dossiers arrêtés sont écartés par défaut.`}
                            style={{ marginTop: 14, width: '100%', border: 'none', background: ACCENT, color: '#fff', borderRadius: 999, padding: '10px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
                            ✉ Écrire aux {actifs.length} candidat{actifs.length > 1 ? 's' : ''}
                          </button>
                        )
                      })()}
                    </div>
                  ))
                })()}
              </div>
            </div>
          )}

          {s.view === 'emplacements' && <Emplacements onOpenImplantation={(implId) => { setImplFocus(implId); set({ view: 'implantations', openIdx: null, openCand: null }) }} />}

          {s.view === 'documents' && <Documents candidates={s.candidates} stages={s.stages} user={user?.name ?? ''} />}

          {s.view === 'rendezvous' && (
            <Appointments
              candidates={s.candidates} stages={s.stages}
              focusProspect={apptFocus}
              onFocusConsumed={() => setApptFocus(null)}
            />
          )}

          {s.view === 'messagerie' && <Messagerie candidates={s.candidates} user={user?.name ?? ''} initialProspect={msgFocus} onUnread={(n) => { setUnread(n); prevUnread.current = n }} />}

          {s.view === 'repertoire' && (
            <Repertoire candidates={s.candidates} stages={s.stages} settings={settings} user={user?.name ?? ''}
              onOpen={(idx) => ouvrirParcours(idx)} onFlash={(ok, t) => showFlash(ok, t)} />
          )}
          {s.view === 'archives' && <Archives candidates={s.candidates} stages={s.stages} />}

          {s.view === 'implantations' && <Implantations isAdmin={user?.role === 'admin'} candidates={s.candidates} stages={s.stages.map((st) => st.name)} focusId={implFocus} onFocusConsumed={() => setImplFocus(null)} userName={user?.name || ''} />}

          {s.view === 'analyse' && settings && <Analytics candidates={s.candidates} stages={s.stages} settings={settings} onSettings={setSettings} campaigns={campaigns} />}

          {s.view === 'settings' && (
            <div style={{ animation: 'crmUp .3s ease' }}>
              <div style={{ marginBottom: 20 }}>
                <p style={eyebrow}>Paramètres</p>
                <h1 style={{ ...h1, marginBottom: 10 }}>Paramètres</h1>
                <p style={{ fontSize: '14.5px', lineHeight: 1.6, color: '#8A847C', margin: 0, maxWidth: '60ch' }}>Toutes les intégrations et réglages de L'Atelier By, regroupés par thème.</p>
              </div>
              {/* Recherche d'un réglage + état de la configuration : les deux
                  questions qui portent sur l'ensemble des onglets, donc au-dessus. */}
              {settings && (
                <SettingsGuide settings={settings} stages={s.stages} onGo={(t) => {
                  setSettingsTab(t as SettingsTab)
                  window.scrollTo({ top: 0, behavior: 'smooth' })
                }} />
              )}
              <nav style={{ marginBottom: 22 }}>
                <div className="crm-navtoggle" style={{ display: 'inline-flex', flexWrap: 'wrap', gap: 3, background: '#F1ECE4', border: '1px solid rgba(35,34,32,.07)', borderRadius: 13, padding: 4, maxWidth: '100%' }}>
                  {SETTINGS_TABS.filter((t) => !t.adminOnly || user?.role === 'admin').map((t) => (
                    <Tab key={t.key} active={settingsTab === t.key} onClick={() => setSettingsTab(t.key)} icon={t.icon}>{t.label}</Tab>
                  ))}
                </div>
              </nav>

              {settingsTab === 'etapes' ? (
                <div>
                  <p style={{ fontSize: '13.5px', lineHeight: 1.6, color: '#8A847C', margin: '0 0 16px', maxWidth: '60ch' }}>Un modèle d'e-mail, les documents à fournir et le caractère bloquant — configurés une fois, appliqués à tous les candidats. Cliquez sur l'engrenage d'une étape.</p>
                  {/* Correction appliquée côté serveur : on relit l'état, sinon
                      les deux écrans continueraient d'afficher l'ancien partage. */}
                  <ReconcileBlock onFixed={() => { void getState().then(applyIfChanged) }} />
                  <PhasesBlock stages={s.stages} settings={settings} onSaved={setSettings} />
                  <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
                    {s.stages.map((stg, i) => (
                      /* L'étape de bascule contact → candidat se repère à sa
                         teinte abricot : dans une liste de quatorze étapes, le
                         point de passage doit se trouver sans rien lire. Aucun
                         texte ajouté — le réglage reste dans l'engrenage. */
                      <div key={i} className="crm-card" style={{ position: 'relative', display: 'flex', alignItems: 'center', gap: 18, background: stg.isBascule ? '#FDFAF6' : '#fff', border: '1px solid ' + (stg.isBascule ? 'rgba(227,138,60,.34)' : 'rgba(35,34,32,.1)'), borderRadius: 16, padding: '18px 20px', boxShadow: '0 1px 2px rgba(28,59,46,.04)', transition: 'border-color .2s,box-shadow .25s' }}>
                        {(s.openIdx === i || stg.isBascule) && <span style={{ position: 'absolute', left: 0, top: 14, bottom: 14, width: 3, borderRadius: '0 3px 3px 0', background: s.openIdx === i ? ACCENT : APRICOT }} />}
                        <div title={stg.isBascule ? 'Le contact devient candidat en validant cette étape' : undefined}
                          style={{ width: 40, height: 40, borderRadius: '50%', display: 'flex', alignItems: 'center', justifyContent: 'center', fontWeight: 600, fontSize: '15px', flex: '0 0 auto', letterSpacing: '-.01em', background: s.openIdx === i ? ACCENT : stg.isBascule ? APRICOT : '#232220', color: '#FCFBF8' }}>{i + 1}</div>
                        <div style={{ flex: 1, minWidth: 0 }}>
                          <div style={{ fontSize: '15.5px', fontWeight: 600, letterSpacing: '-.01em' }}>{stg.name}</div>
                          <div style={{ display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: 8, marginTop: 10 }}>
                            <span style={{ display: 'inline-flex', alignItems: 'center', gap: 7, maxWidth: 340, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.08)', borderRadius: 8, padding: '5px 11px', fontSize: '12px', color: '#5C5950', minWidth: 0 }}>
                              <MailSm /><span style={{ overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{stg.subject}</span>
                            </span>
                            <span style={stg.docs.length === 0 ? { display: 'inline-flex', alignItems: 'center', gap: 7, borderRadius: 8, padding: '5px 11px', fontSize: '12px', color: '#B8B2A8' } : { display: 'inline-flex', alignItems: 'center', gap: 7, background: '#F7EFE6', border: '1px solid rgba(107,68,32,.14)', borderRadius: 8, padding: '5px 11px', fontSize: '12px', fontWeight: 500, color: '#6b4420' }}>
                              <FileSm />{docLabel(stg.docs.length)}
                            </span>
                            {stg.blocking
                              ? <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, background: '#F9EEF0', border: '1px solid rgba(141,29,44,.16)', borderRadius: 8, padding: '5px 11px', fontSize: '12px', fontWeight: 600, color: ACCENT }}><LockSm />Bloquant</span>
                              : <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, borderRadius: 8, padding: '5px 4px', fontSize: '12px', color: '#B8B2A8' }}>Non bloquant</span>}
                          </div>
                        </div>
                        <div style={{ display: 'flex', flexDirection: 'column', gap: 2, flex: '0 0 auto' }}>
                          <button onClick={() => moveStage(i, -1)} aria-label="Monter" style={arrowBtn(i === 0)}><ChevUp /></button>
                          <button onClick={() => moveStage(i, 1)} aria-label="Descendre" style={arrowBtn(i === N - 1)}><ChevDown /></button>
                        </div>
                        <button className="crm-gear" onClick={() => set({ openIdx: i })} aria-label="Configurer l'étape" style={{ width: 38, height: 38, flex: '0 0 auto', borderRadius: 10, border: '1px solid rgba(35,34,32,.12)', background: '#fff', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center', transition: 'all .2s' }}><Gear stroke="#5C5950" /></button>
                        {N > 1 && (
                          <button className="crm-trash" onClick={() => askDeleteStage(i)} aria-label="Supprimer cette étape"
                            title={deleteArm === i ? 'Cliquez à nouveau pour confirmer' : 'Supprimer cette étape'}
                            style={{ height: 38, minWidth: 38, flex: '0 0 auto', borderRadius: 10, border: '1px solid rgba(155,44,44,' + (deleteArm === i ? '.6' : '.2') + ')', background: deleteArm === i ? '#9B2C2C' : '#fff', color: deleteArm === i ? '#fff' : '#9B2C2C', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center', gap: 6, padding: deleteArm === i ? '0 12px' : 0, fontSize: '12px', fontWeight: 700, fontFamily: 'inherit', transition: 'all .2s' }}>
                            <Trash />{deleteArm === i ? 'Confirmer ?' : ''}
                          </button>
                        )}
                      </div>
                    ))}
                    <button className="crm-add" onClick={addStage} style={{ display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 8, border: '1px dashed rgba(35,34,32,.2)', background: '#F9F8F5', color: '#8A847C', borderRadius: 16, padding: 16, fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', transition: 'all .2s' }}><Plus />Ajouter une étape</button>
                  </div>
                </div>
              ) : settingsTab === 'localisation' ? (
                <Implantations isAdmin={user?.role === 'admin'} candidates={s.candidates} stages={s.stages.map((st) => st.name)} userName={user?.name || ''} />
              ) : settingsTab === 'consultants' ? (
                user?.role === 'admin' && settings
                  ? <Consultants settings={settings} user={user} />
                  : <p style={{ fontSize: '13.5px', color: '#8A847C' }}>Réservé aux administrateurs.</p>
              ) : (
                settings && <SettingsHub settings={settings} onSaved={setSettings} tab={settingsTab} stageNames={s.stages.map((st) => st.name)} candidates={s.candidates} user={user?.name ?? ''} onDocTemplatesChanged={() => { listTemplates().then(setTemplates) }} />
              )}
            </div>
          )}
        </main>

        {/* STAGE CONFIG DRAWER */}
        {cur && (
          <Drawer onClose={() => set({ openIdx: null })} title={cur.name} eyebrowText={`Étape ${s.openIdx! + 1} · Paramètres`}>
            {/* Fil du wizard : quatre haltes plutôt qu'un rouleau de neuf blocs.
                Chaque halte est cliquable — on revient sur un réglage sans dérouler. */}
            <div style={{ display: 'flex', gap: 4, marginBottom: 22 }}>
              {STAGE_TABS.map((t, i) => {
                const actif = i === stageTab
                return (
                  <button key={t.t} onClick={() => setStageTab(i)} title={t.d} style={{
                    flex: '1 1 0', minWidth: 0, textAlign: 'left', border: 'none', cursor: 'pointer', fontFamily: 'inherit',
                    background: 'transparent', padding: '0 0 9px',
                    borderBottom: '2px solid ' + (actif ? ACCENT : 'rgba(35,34,32,.1)'),
                  }}>
                    <div style={{ fontSize: '11.5px', fontWeight: 700, color: actif ? '#232220' : '#B8B2A8', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{i + 1}. {t.t}</div>
                  </button>
                )
              })}
            </div>
            {stageTab === 0 && (<>
            <section style={{ marginBottom: 24 }}>
              <label style={drawerLabel}>Nom de l'étape</label>
              <input className="crm-in" value={cur.name} onChange={(e) => patchCur({ name: e.target.value })} style={{ ...drawerInput, fontSize: '15px', fontWeight: 600 }} />
            </section>
            {/* Rétro-agenda : durée indicative de l'étape, reprise sur le parcours
                du candidat (« Semaine 2-3 », total du voyage). Vide = non annoncée. */}
            <section style={{ borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 24, marginBottom: 28 }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 14, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 14, padding: '16px 18px' }}>
                <span style={{ width: 38, height: 38, flex: '0 0 auto', borderRadius: 10, background: '#F3EFE7', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8a6d3b" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round"><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 3" /></svg>
                </span>
                <div style={{ flex: 1, minWidth: 0 }}>
                  <div style={{ fontSize: '13.5px', fontWeight: 600 }}>Durée prévue de l'étape</div>
                  <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 2 }}>Rétro-agenda affiché au candidat sur son parcours. Laisser vide pour ne rien annoncer.</div>
                </div>
                <input className="crm-in" type="number" min={1} max={365} placeholder="—"
                  value={cur.durationDays ?? ''}
                  onChange={(e) => { const v = parseInt(e.target.value, 10); patchCur({ durationDays: isFinite(v) && v > 0 ? Math.min(365, v) : null }) }}
                  style={{ ...drawerInput, width: 74, textAlign: 'center', flex: '0 0 auto' }} />
                <span style={{ fontSize: '12.5px', color: '#8A847C', flex: '0 0 auto' }}>jours</span>
              </div>
            </section>
            <section style={{ borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 24, marginBottom: 26 }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 14, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 14, padding: '16px 18px' }}>
                <span style={{ width: 38, height: 38, flex: '0 0 auto', borderRadius: 10, background: '#F9EEF0', display: 'flex', alignItems: 'center', justifyContent: 'center' }}><LockSm big /></span>
                <div style={{ flex: 1, minWidth: 0 }}><div style={{ fontSize: '14.5px', fontWeight: 600 }}>Étape bloquante</div><div style={{ fontSize: '12px', color: '#8A847C', marginTop: 2, lineHeight: 1.45 }}>Le candidat ne peut pas avancer tant que cette étape n'est pas validée.</div></div>
                <button onClick={() => patchCur((c) => ({ blocking: !c.blocking }))} aria-label="Basculer" style={{ width: 46, height: 27, flex: '0 0 auto', borderRadius: 999, border: 'none', cursor: 'pointer', background: cur.blocking ? ACCENT : '#DDD8CF', position: 'relative', transition: 'background .2s' }}><span style={{ position: 'absolute', top: 3, left: cur.blocking ? 22 : 3, width: 21, height: 21, borderRadius: '50%', background: '#fff', transition: 'left .2s' }} /></button>
              </div>
              {/* Rôle de l'étape dans le parcours. Ces trois réglages sont des
                  DRAPEAUX portés par l'étape : déplacer une étape emmène son
                  rôle avec elle, rien n'est indexé sur un numéro. */}
              <div style={{ marginTop: 12, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 14, padding: '6px 18px' }}>
                {([
                  { key: 'isBascule' as const, titre: 'Le contact devient candidat ici',
                    aide: "Valider cette étape fait passer la personne de « Contacts à appeler » au parcours guidé. Une seule étape porte ce rôle — l'activer ailleurs la déplace." },
                  { key: 'awaitsCandidate' as const, titre: 'En attente du candidat',
                    aide: "L'équipe n'a rien à faire à cette étape qu'attendre le candidat (dossier à remettre, formulaire à remplir). Elle apparaît en contour dans la barre de parcours." },
                  // « Déclenche la notification dossier remis » a été retiré : le
                  // réglage promettait un envoi WhatsApp/SMS que rien n'exécutait.
                  // Les canaux de la halte « Envois » font ce travail, eux, pour de bon.
                ]).map(({ key, titre, aide }, k) => {
                  const on = !!cur[key]
                  return (
                    <div key={key} style={{ display: 'flex', alignItems: 'center', gap: 14, padding: '13px 0', borderTop: k === 0 ? undefined : '1px solid rgba(35,34,32,.07)' }}>
                      <div style={{ flex: 1, minWidth: 0 }}>
                        <div style={{ fontSize: '13.5px', fontWeight: 600 }}>{titre}</div>
                        <div style={{ fontSize: '12px', color: '#8A847C', marginTop: 2, lineHeight: 1.45 }}>{aide}</div>
                      </div>
                      <button
                        onClick={() => {
                          // La bascule est unique : l'activer sur une étape la
                          // retire partout ailleurs, sinon le parcours aurait
                          // deux points de bascule et plus aucun sens.
                          if (key === 'isBascule' && !on && s.openIdx != null) {
                            const at = s.openIdx
                            set((st) => ({ stages: st.stages.map((sg, j) => ({ ...sg, isBascule: j === at })) }))
                            return
                          }
                          patchCur((c) => ({ [key]: !c[key] }) as Partial<Stage>)
                        }}
                        aria-label="Basculer" aria-pressed={on}
                        style={{ width: 46, height: 27, flex: '0 0 auto', borderRadius: 999, border: 'none', cursor: 'pointer', background: on ? ACCENT : '#DDD8CF', position: 'relative', transition: 'background .2s' }}>
                        <span style={{ position: 'absolute', top: 3, left: on ? 22 : 3, width: 21, height: 21, borderRadius: '50%', background: '#fff', transition: 'left .2s' }} />
                      </button>
                    </div>
                  )
                })}
              </div>
            </section>
            </>)}
            {stageTab === 1 && (<>
            <section style={{ marginBottom: 26 }}>
              <SectionHead icon={<><path d="M4 4h16v12H5.17L4 17.17z" /></>}>Comment prévenir le candidat</SectionHead>
              <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
                {STAGE_CANAUX.map((c) => {
                  const on = c.key === 'notifyEmail' ? cur.notifyEmail !== false : !!cur[c.key]
                  const bloque = false
                  return (
                    <label key={c.key} title={bloque ? 'Renseignez l’expéditeur WhatsApp dans Paramètres → Rendez-vous' : undefined}
                      style={{ display: 'flex', gap: 11, alignItems: 'flex-start', cursor: bloque ? 'not-allowed' : 'pointer', opacity: bloque ? .6 : 1, background: on ? '#F9F8F5' : '#fff', border: '1px solid ' + (on ? 'rgba(141,29,44,.22)' : 'rgba(35,34,32,.12)'), borderRadius: 12, padding: '12px 14px' }}>
                      <input type="checkbox" checked={on && !bloque} disabled={bloque} onChange={() => patchCur((x) => ({ [c.key]: c.key === 'notifyEmail' ? x.notifyEmail === false : !x[c.key] }) as Partial<Stage>)}
                        style={{ width: 16, height: 16, accentColor: ACCENT, marginTop: 2, flex: '0 0 auto' }} />
                      <span style={{ minWidth: 0 }}>
                        <span style={{ fontSize: '13.5px', fontWeight: 600 }}>{c.icone} {c.nom}</span>
                        <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', lineHeight: 1.5, marginTop: 2 }}>
                          {bloque ? "Aucun expéditeur WhatsApp validé : renseignez-le dans Paramètres → Rendez-vous pour activer ce canal." : c.aide}
                        </span>
                      </span>
                    </label>
                  )
                })}
              </div>
              {!cur.notifySms && !cur.notifyWhatsapp && cur.notifyEmail === false && (
                <div style={{ marginTop: 12, fontSize: '12.5px', color: '#8A6215', background: '#FBF6EC', border: '1px solid rgba(158,113,35,.28)', borderRadius: 10, padding: '12px 14px', lineHeight: 1.5 }}>
                  Aucun canal coché : valider cette étape ne préviendra pas le candidat.
                </div>
              )}
              {(cur.notifySms || cur.notifyWhatsapp) && (
                <div style={{ marginTop: 16 }}>
                  {/* Un seul texte pour les deux : le message ne change pas selon le tuyau. */}
                  <label style={drawerLabel}>Texte court — SMS et WhatsApp</label>
                  <textarea className="crm-in" rows={3} value={cur.smsBody ?? ''} onChange={(e) => patchCur({ smsBody: e.target.value })}
                    placeholder="Bonjour {prenom}, votre dossier avance — nous revenons vers vous très vite."
                    style={{ ...drawerInput, fontSize: '13.5px', lineHeight: 1.55, resize: 'vertical' }} />
                  <div style={{ fontSize: '11px', color: (cur.smsBody ?? '').length > 160 ? '#8A6215' : '#B8B2A8', marginTop: 6 }}>
                    {(cur.smsBody ?? '').length}/160 caractères — au-delà, l'opérateur découpe en plusieurs SMS facturés.
                  </div>
                  {(() => {
                    const fautes = [...varsUsed(cur.smsBody ?? '')].filter((k) => !STAGE_VARS.some((v) => v.key === k)).sort()
                    if (!fautes.length) return null
                    return (
                      <div style={{ fontSize: '12px', color: ACCENT, lineHeight: 1.55, background: '#FBF1F2', border: '1px solid rgba(141,29,44,.22)', borderRadius: 10, padding: '9px 12px', marginTop: 8 }}>
                        ⚠ {fautes.map((k) => `{${k}}`).join(' ')} : variable{fautes.length > 1 ? 's' : ''} inconnue{fautes.length > 1 ? 's' : ''}. Le message court ne partira pas tant qu'elle{fautes.length > 1 ? 's' : ''} y figure{fautes.length > 1 ? 'nt' : ''}.
                      </div>
                    )
                  })()}
                </div>
              )}
            </section>
            <section style={{ marginBottom: 28 }}>
              <SectionHead icon={<><rect x="3" y="5" width="18" height="14" rx="2" /><path d="m3 7 9 6 9-6" /></>}>Modèle d'e-mail</SectionHead>
              {/* Le modèle reste modifiable même canal décoché : il sert encore
                  au bouton « Renvoyer l'e-mail d'étape » de la fiche. On dit
                  simplement qu'il ne part plus tout seul. */}
              {cur.notifyEmail === false && (
                <div style={{ fontSize: '12.5px', color: '#5C5950', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.1)', borderRadius: 10, padding: '10px 12px', marginBottom: 14, lineHeight: 1.5 }}>
                  Canal e-mail décoché : ce modèle <b>ne part plus automatiquement</b> à la validation. Il reste disponible depuis la fiche du candidat (« Renvoyer l'e-mail d'étape »).
                </div>
              )}
              <label style={{ display: 'block', fontSize: '12px', color: '#8A847C', marginBottom: 6 }}>Objet</label>
              <input className="crm-in" value={cur.subject} onChange={(e) => patchCur({ subject: e.target.value })} style={{ ...drawerInput, fontSize: '14px', fontWeight: 600, marginBottom: 14 }} />
              <label style={{ display: 'block', fontSize: '12px', color: '#8A847C', marginBottom: 6 }}>Corps du message</label>
              <textarea className="crm-in" rows={8} value={cur.body} onChange={(e) => patchCur({ body: e.target.value })} style={{ ...drawerInput, fontSize: '13.5px', lineHeight: 1.6, color: '#5C5950', resize: 'vertical' }} />
              {/* Faute de frappe attrapée à l'écriture : {prenon} ne se voit
                  qu'à la lecture du message reçu, où il est trop tard. */}
              {(() => {
                const fautes = [...varsUsed((cur.subject ?? '') + '\n' + (cur.body ?? ''))]
                  .filter((k) => !STAGE_VARS.some((v) => v.key === k)).sort()
                if (!fautes.length) return null
                return (
                  <div style={{ fontSize: '12px', color: ACCENT, lineHeight: 1.55, background: '#FBF1F2', border: '1px solid rgba(141,29,44,.22)', borderRadius: 10, padding: '9px 12px', marginTop: 10 }}>
                    ⚠ {fautes.map((k) => `{${k}}`).join(' ')} {fautes.length > 1 ? 'ne font' : 'ne fait'} pas partie des variables reconnues — {fautes.length > 1 ? 'elles partiront' : 'elle partira'} telle{fautes.length > 1 ? 's' : ''} quelle{fautes.length > 1 ? 's' : ''} dans l'e-mail, accolades comprises.
                  </div>
                )
              })()}
              <div style={{ marginTop: 10 }}>
                <div style={{ fontSize: '11px', color: '#B8B2A8', marginBottom: 6 }}>Variables disponibles (remplacées à l'envoi) — cliquez pour insérer :</div>
                <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6 }}>
                  {STAGE_VARS.map((v) => (
                    <button key={v.key} type="button" title={v.desc}
                      onClick={() => patchCur((c) => ({ body: (c.body ?? '') + `{${v.key}}` }))}
                      style={{ fontSize: '11px', background: '#F4EFE8', color: '#6b4420', border: '1px solid rgba(107,68,32,.15)', borderRadius: 6, padding: '3px 8px', cursor: 'pointer', fontFamily: 'ui-monospace,Menlo,monospace' }}>{`{${v.key}}`}</button>
                  ))}
                </div>
                <div style={{ fontSize: '11px', color: '#B8B2A8', marginTop: 7, lineHeight: 1.5 }}>
                  Les e-mails « recruteur » et « représentant de la marque » se règlent dans <b>Paramètres → Contacts</b>. L'e-mail du candidat se saisit dans sa fiche.
                </div>
                {/* Deux liens, deux cases, une seule question : qu'est-ce que
                    le message emporte ? Les explications longues (jeton, durée,
                    emplacement de la variable) vivaient ici et noyaient le
                    choix — elles sont passées en info-bulle. */}
                <div style={{ marginTop: 14 }}>
                  <div style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 8 }}>Liens joints au message</div>
                  {/* Ces deux cases sont la SEULE façon d'ajouter un lien
                      automatiquement. Rien d'autre ne s'invite dans l'e-mail. */}
                  <div style={{ fontSize: '11.5px', color: '#8A847C', lineHeight: 1.55, marginBottom: 9 }}>
                    Ces deux cases sont les seuls liens ajoutés automatiquement. Tout le reste doit être écrit dans le modèle ({'{portail}'}, {'{formulaire}'}, {'{lien_direct}'}…).
                  </div>
                  <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
                    <label title="Le lien mène à la page publique du questionnaire : ni compte ni mot de passe. Placez {formulaire} dans le corps pour choisir son emplacement, sinon il est ajouté en pied de message."
                      style={{ display: 'flex', alignItems: 'flex-start', gap: 9, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.09)', borderRadius: 10, padding: '11px 13px', cursor: 'pointer' }}>
                      <input type="checkbox" checked={cur.formButton !== false} onChange={(e) => patchCur({ formButton: e.target.checked })} style={{ marginTop: 2, accentColor: ACCENT }} />
                      <span style={{ fontSize: '12.5px', color: '#5C5950', lineHeight: 1.5 }}>
                        <b>Lien vers le questionnaire</b> — sans effet si l'étape n'en porte pas (halte 3).
                      </span>
                    </label>
                    <label title="Valable 14 jours, propre à ce candidat, et sans réinitialiser son mot de passe existant. Placez {lien_direct} dans le corps pour choisir son emplacement, sinon il est ajouté en pied de message."
                      style={{ display: 'flex', alignItems: 'flex-start', gap: 9, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.09)', borderRadius: 10, padding: '11px 13px', cursor: 'pointer' }}>
                      <input type="checkbox" checked={!!cur.directLink} onChange={(e) => patchCur({ directLink: e.target.checked })} style={{ marginTop: 2, accentColor: ACCENT }} />
                      <span style={{ fontSize: '12.5px', color: '#5C5950', lineHeight: 1.5 }}>
                        <b>Lien vers l'espace candidat</b> — entrée en un clic, sans mot de passe à retenir.
                      </span>
                    </label>
                  </div>
                </div>
                {/* Pièces jointes : trois sources se cumulaient sans que rien
                    ne les commande ni ne les montre. Même règle que les liens
                    — ce qui part est coché ici, et nulle part ailleurs. */}
                <div style={{ marginTop: 14 }}>
                  <div style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 8 }}>Pièces jointes</div>
                  <div style={{ fontSize: '11.5px', color: '#8A847C', lineHeight: 1.55, marginBottom: 9 }}>
                    Trois sources se cumulent. L'aperçu de l'e-mail liste celles qui partiront vraiment, avec leur poids.
                  </div>
                  <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
                    {([
                      ['attachCandidateDocs', 'Documents du candidat', "ceux générés pour lui et rangés sur cette étape — DIP, contrat, convention…"],
                      ['attachStageFiles', "Annexes de l'étape", 'les fichiers téléversés sur cette étape, les mêmes pour tout le monde.'],
                      ['attachNextPrep', "Préparation de l'étape suivante", "les annexes de l'étape d'après, pour qu'il arrive préparé."],
                    ] as const).map(([cle, titre, aide]) => (
                      <label key={cle} title={aide}
                        style={{ display: 'flex', alignItems: 'flex-start', gap: 9, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.09)', borderRadius: 10, padding: '11px 13px', cursor: 'pointer' }}>
                        <input type="checkbox" checked={cur[cle] !== false} onChange={(e) => patchCur({ [cle]: e.target.checked })} style={{ marginTop: 2, accentColor: ACCENT }} />
                        <span style={{ fontSize: '12.5px', color: '#5C5950', lineHeight: 1.5 }}>
                          <b>{titre}</b> — {aide}
                        </span>
                      </label>
                    ))}
                  </div>
                </div>
              </div>
            </section>
            </>)}
            {stageTab === 2 && (<>
            <section style={{ marginBottom: 28, borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 24 }}>
              <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, marginBottom: 14 }}>
                <SectionHead icon={<><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><path d="M14 2v6h6" /></>} noMargin>Documents à fournir</SectionHead>
                <span style={{ fontSize: '11.5px', color: '#B8B2A8' }}>{docLabel(cur.docs.length)}</span>
              </div>
              <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
                {cur.docs.map((d, di) => (
                  <div key={di} style={{ display: 'flex', alignItems: 'center', gap: 12, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '11px 12px 11px 14px' }}>
                    <span style={{ width: 32, height: 32, flex: '0 0 auto', borderRadius: 9, background: '#F4EFE8', display: 'flex', alignItems: 'center', justifyContent: 'center' }}><FileSm stroke="#6b4420" big /></span>
                    <div style={{ flex: 1, minWidth: 0 }}>
                      <input className="crm-in" value={d.name} onChange={(e) => patchDocs((docs) => { docs[di] = { ...docs[di], name: e.target.value }; return docs })} style={{ width: '100%', boxSizing: 'border-box', border: '1px solid transparent', background: 'none', borderRadius: 7, fontSize: '14px', fontWeight: 600, color: '#232220', outline: 'none', padding: '3px 6px', margin: '-3px -6px 3px', transition: 'border-color .2s,background .2s' }} />
                      {d.required
                        ? <button onClick={() => patchDocs((docs) => { docs[di] = { ...docs[di], required: false }; return docs })} style={{ display: 'inline-flex', alignItems: 'center', gap: 6, border: 'none', cursor: 'pointer', background: '#F9EEF0', color: ACCENT, borderRadius: 999, padding: '4px 10px', fontSize: '11.5px', fontWeight: 600 }}><span style={{ width: 6, height: 6, borderRadius: '50%', background: ACCENT }} />Obligatoire</button>
                        : <button onClick={() => patchDocs((docs) => { docs[di] = { ...docs[di], required: true }; return docs })} style={{ display: 'inline-flex', alignItems: 'center', gap: 6, border: '1px solid rgba(35,34,32,.14)', cursor: 'pointer', background: '#fff', color: '#8A847C', borderRadius: 999, padding: '3px 10px', fontSize: '11.5px', fontWeight: 500 }}><span style={{ width: 6, height: 6, borderRadius: '50%', border: '1.5px solid #B8B2A8' }} />Facultatif</button>}
                    </div>
                    <button className="crm-trash" onClick={() => patchDocs((docs) => { docs.splice(di, 1); return docs })} aria-label="Supprimer" style={{ width: 32, height: 32, flex: '0 0 auto', borderRadius: 8, border: 'none', background: '#F9F8F5', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center', transition: 'background .2s' }}><Trash /></button>
                  </div>
                ))}
                {cur.docs.length === 0 && <div style={{ textAlign: 'center', padding: 14, fontSize: '13px', color: '#B8B2A8', border: '1px dashed rgba(35,34,32,.14)', borderRadius: 12 }}>Aucun document requis à cette étape.</div>}
                <button className="crm-add" onClick={() => patchDocs((docs) => { docs.push({ name: 'Nouveau document', required: true }); return docs })} style={{ display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 8, border: '1px dashed rgba(35,34,32,.2)', background: '#F9F8F5', color: '#8A847C', borderRadius: 12, padding: 12, fontSize: '13px', fontWeight: 600, cursor: 'pointer', transition: 'all .2s' }}><Plus />Ajouter un document</button>
              </div>
            </section>
            <StageAnnexes stageIdx={s.openIdx!} files={stageFiles.filter((f) => f.stageIdx === s.openIdx)} onChange={reloadStageFiles} />
            <StageModules stageIdx={s.openIdx!} modules={stageModules.filter((m) => m.stageIdx === s.openIdx)} onChange={reloadStageModules} />
            </>)}
            {stageTab === 3 && (<>
            <section style={{ borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 24, marginBottom: 28 }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 14, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 14, padding: '16px 18px', marginBottom: cur.needsAppointment ? 14 : 0 }}>
                <span style={{ width: 38, height: 38, flex: '0 0 auto', borderRadius: 10, background: '#EEF2FA', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#3F5B7A" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" /><path d="M16 2v4M8 2v4M3 10h18" /></svg>
                </span>
                <div style={{ flex: 1, minWidth: 0 }}><div style={{ fontSize: '14.5px', fontWeight: 600 }}>Nécessite un rendez-vous</div><div style={{ fontSize: '12px', color: '#8A847C', marginTop: 2, lineHeight: 1.45 }}>Cette étape déclenche la prise d'un rendez-vous avec le prospect (entretien, visite…).</div></div>
                <button onClick={() => patchCur((c) => ({ needsAppointment: !c.needsAppointment }))} aria-label="Basculer" style={{ width: 46, height: 27, flex: '0 0 auto', borderRadius: 999, border: 'none', cursor: 'pointer', background: cur.needsAppointment ? ACCENT : '#DDD8CF', position: 'relative', transition: 'background .2s' }}><span style={{ position: 'absolute', top: 3, left: cur.needsAppointment ? 22 : 3, width: 21, height: 21, borderRadius: '50%', background: '#fff', transition: 'left .2s' }} /></button>
              </div>
              {cur.needsAppointment && (
                <div style={{ display: 'grid', gridTemplateColumns: '120px 1fr', gap: 12 }}>
                  <div>
                    <label style={drawerLabel}>Durée (heures)</label>
                    <input className="crm-in" type="number" min={0.25} step={0.25} value={Math.round((cur.apptDurationMin ?? 60) / 60 * 100) / 100} onChange={(e) => { const h = parseFloat(e.target.value); patchCur({ apptDurationMin: isFinite(h) && h > 0 ? Math.round(h * 60) : 60 }) }} style={drawerInput} />
                  </div>
                  <div>
                    <label style={drawerLabel}>Lieu (localisation Google / adresse)</label>
                    <div style={{ display: 'flex', gap: 8 }}>
                      <input className="crm-in" list="crm-lieux" value={cur.apptLocation ?? ''} onChange={(e) => patchCur({ apptLocation: e.target.value })} placeholder="ex. 12 rue du Commerce, 1300 Wavre" style={{ ...drawerInput, flex: 1 }} />
                      <button type="button" title="Enregistrer ce lieu dans la liste réutilisable (Paramètres → Lieux)"
                        onClick={async () => {
                          const v = (cur.apptLocation ?? '').trim(); if (!v) return
                          const existing = settings?.apptLocations ?? []
                          if (existing.some((x) => locationText(x) === v)) return
                          const r = await saveSettings({ apptLocations: [...existing, { label: '', address: v }] })
                          if (r) { setSettings(r); showFlash(true, `Lieu « ${v} » ajouté aux lieux enregistrés.`) }
                        }}
                        style={{ flex: '0 0 auto', width: 44, borderRadius: 10, border: '1px solid rgba(35,34,32,.16)', background: '#F4EFE8', color: '#6b4420', fontSize: 20, fontWeight: 700, cursor: 'pointer' }}>+</button>
                    </div>
                    <datalist id="crm-lieux">{(settings?.apptLocations ?? []).map((l) => <option key={locationText(l)} value={locationText(l)} />)}</datalist>
                  </div>
                  <div style={{ gridColumn: '1 / -1' }}>
                    <label style={drawerLabel}>Date proposée du rendez-vous (facultatif)</label>
                    <FrDateInput value={cur.apptDate ?? ''} onChange={(v) => patchCur({ apptDate: v })} style={{ maxWidth: 220 }} />
                    <div style={{ fontSize: '11px', color: '#B8B2A8', marginTop: 4 }}>Pré-remplit la date lors de la prise de rendez-vous à cette étape (heure ajustable).</div>
                  </div>
                </div>
              )}
            </section>
            </>)}
            {/* Les relances ont leur propre halte : c'est un réglage à part
                entière (délais, canaux, arrêt), pas une annexe des documents. */}
            {stageTab === 4 && (<>
            {/* Rappel AVANT l'échéance — l'inverse des relances, qui ne partent
                qu'APRÈS un silence. Prévenir « il vous reste 3 jours » évite
                l'oubli ; relancer après coup constate le retard. */}
            <section style={{ marginBottom: 26 }}>
              <SectionHead icon={<><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 3" /></>}>Rappel avant l'échéance</SectionHead>
              <div style={{ display: 'flex', alignItems: 'center', gap: 14, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 14, padding: '14px 16px' }}>
                <div style={{ flex: 1, minWidth: 0 }}>
                  <div style={{ fontSize: '13.5px', fontWeight: 600 }}>Prévenir le candidat avant la fin de l'étape</div>
                  <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 2, lineHeight: 1.45 }}>
                    {cur.durationDays
                      ? <>Compté sur la durée prévue de l'étape ({cur.durationDays} j, halte 1). 0 = aucun rappel.</>
                      : <>Renseignez d'abord la <b>durée prévue</b> de l'étape (halte 1) : sans échéance, il n'y a rien à devancer.</>}
                  </div>
                </div>
                <input className="crm-in" type="number" min={0} max={365} placeholder="0"
                  value={cur.remindDays ?? ''} onChange={(e) => { const v = parseInt(e.target.value, 10); patchCur({ remindDays: isFinite(v) && v > 0 ? v : 0 }) }}
                  style={{ ...drawerInput, width: 82, flex: '0 0 auto', textAlign: 'center' }} />
                <span style={{ fontSize: '12.5px', color: '#8A847C', flex: '0 0 auto' }}>jours avant</span>
              </div>

              {(cur.remindDays ?? 0) > 0 && (<>
                <div style={{ display: 'flex', flexDirection: 'column', gap: 8, marginTop: 12 }}>
                  {STAGE_CANAUX.map((c) => {
                    const key = ({ notifyEmail: 'remindEmail', notifySms: 'remindSms', notifyWhatsapp: 'remindWhatsapp' } as const)[c.key]
                    const on = key === 'remindEmail' ? cur.remindEmail !== false : !!cur[key]
                    const bloque = false
                    return (
                      <label key={key} title={bloque ? 'Renseignez l’expéditeur WhatsApp dans Paramètres → Rendez-vous' : undefined}
                        style={{ display: 'flex', gap: 11, alignItems: 'center', cursor: bloque ? 'not-allowed' : 'pointer', opacity: bloque ? .6 : 1, background: on && !bloque ? '#F9F8F5' : '#fff', border: '1px solid ' + (on && !bloque ? 'rgba(141,29,44,.22)' : 'rgba(35,34,32,.12)'), borderRadius: 12, padding: '11px 14px' }}>
                        <input type="checkbox" checked={on && !bloque} disabled={bloque}
                          onChange={() => patchCur((x) => ({ [key]: key === 'remindEmail' ? x.remindEmail === false : !x[key] }) as Partial<Stage>)}
                          style={{ width: 16, height: 16, accentColor: ACCENT, flex: '0 0 auto' }} />
                        <span style={{ fontSize: '13.5px', fontWeight: 600 }}>{c.icone} {c.nom}</span>
                      </label>
                    )
                  })}
                </div>
                {cur.remindEmail !== false && (<>
                  <label style={{ ...drawerLabel, marginTop: 16 }}>Objet du rappel</label>
                  <input className="crm-in" value={cur.remindSubject ?? ''} onChange={(e) => patchCur({ remindSubject: e.target.value })}
                    placeholder={`Rappel — ${cur.name}`} style={{ ...drawerInput, fontWeight: 600, marginBottom: 12 }} />
                </>)}
                <label style={drawerLabel}>Message du rappel</label>
                <textarea className="crm-in" rows={4} value={cur.remindBody ?? ''} onChange={(e) => patchCur({ remindBody: e.target.value })}
                  placeholder={"Bonjour {prenom}, il vous reste quelques jours pour finaliser l'étape « {etape} »."}
                  style={{ ...drawerInput, fontSize: '13.5px', lineHeight: 1.55, resize: 'vertical' }} />
                <div style={{ fontSize: '11px', color: '#B8B2A8', marginTop: 6 }}>
                  Variables : {'{prenom}'} · {'{nom}'} · {'{etape}'} · {'{zone}'}. Le même texte sert aux SMS et à WhatsApp.
                </div>
              </>)}
            </section>
            </>)}
            {/* Pied du wizard : on avance de halte en halte plutôt que de
                deviner qu'il reste des réglages plus bas. La dernière halte
                referme le panneau — tout est déjà enregistré au fil de la saisie. */}
            <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
              {stageTab > 0 && (
                <button className="crm-gear" onClick={() => setStageTab(stageTab - 1)}
                  style={{ flex: '0 0 auto', border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '14px 18px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>‹ Retour</button>
              )}
              <button className="crm-cta"
                onClick={() => { if (stageTab < STAGE_TABS.length - 1) setStageTab(stageTab + 1); else set({ openIdx: null }) }}
                style={{ flex: 1, background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: 14, fontSize: '14px', fontWeight: 600, cursor: 'pointer', transition: 'filter .2s' }}>
                {stageTab < STAGE_TABS.length - 1 ? `Suivant · ${STAGE_TABS[stageTab + 1].t} ›` : 'Terminé'}
              </button>
            </div>
            {N > 1 && <button className="crm-trash" onClick={deleteStage} style={{ width: '100%', marginTop: 10, background: s.openIdx != null && deleteArm === s.openIdx ? '#9B2C2C' : 'none', border: 'none', color: s.openIdx != null && deleteArm === s.openIdx ? '#fff' : '#8A847C', borderRadius: 999, padding: 10, fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 7, transition: 'background .2s' }}><Trash />{s.openIdx != null && deleteArm === s.openIdx ? 'Cliquez à nouveau pour confirmer la suppression' : 'Supprimer cette étape'}</button>}
            <p style={{ textAlign: 'center', fontSize: '11.5px', color: '#B8B2A8', margin: '12px 0 0' }}>Les modifications sont enregistrées automatiquement.</p>
          </Drawer>
        )}

        {/* CANDIDATE DRAWER
            Masqué tant que la modale du parcours est ouverte : celle-ci a
            besoin d'openCand pour ses données (fil, validation d'étape), mais
            afficher le tiroir DERRIÈRE elle remettrait deux couches à l'écran
            pour un seul clic — exactement ce qu'on est en train de supprimer. */}
        {cd && wizCand == null && (
          <div style={{ position: 'fixed', inset: 0, zIndex: 100 }}>
            <div onClick={() => set({ openCand: null, stageModalOpen: false, viewStage: null })} style={overlay} />
            <div style={drawerPanel}>
              <div style={{ ...drawerHead, alignItems: 'center' }}>
                <button onClick={() => setCandInfoOpen((v) => !v)} title="Voir la fiche du candidat" style={{ display: 'flex', alignItems: 'center', gap: 13, minWidth: 0, border: 'none', background: 'none', cursor: 'pointer', textAlign: 'left', fontFamily: 'inherit', padding: 0 }}>
                  <span style={{ ...avatar(ci!, 44), position: 'relative' }}>{initials(cd.name)}<span style={{ position: 'absolute', bottom: -2, right: -2, width: 16, height: 16, borderRadius: '50%', background: '#fff', border: '1px solid rgba(35,34,32,.15)', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 9, color: '#5C5950', transform: candInfoOpen ? 'rotate(180deg)' : 'none', transition: 'transform .2s' }}>▾</span></span>
                  <div style={{ minWidth: 0 }}>
                    <div style={{ fontSize: '20px', fontWeight: 400, letterSpacing: '-.01em', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{cd.name}</div>
                    <div style={{ fontSize: '12px', color: '#8A847C', display: 'flex', alignItems: 'center', gap: 5, marginTop: 2, flexWrap: 'wrap' }}>
                      {/* Téléphone sous le nom (demande client) : cliquable pour appeler,
                          sans déclencher l'ouverture/fermeture de la fiche. */}
                      {cd.phone && <><PhoneSm /><span onClick={(e) => { e.stopPropagation(); window.location.href = `tel:${cd.phone!.replace(/[^+\d]/g, '')}` }} title={`Appeler ${cd.name}`} style={{ color: '#5C5950', fontWeight: 600, whiteSpace: 'nowrap' }}>{cd.phone}</span> · </>}
                      <Pin sm />{cd.zone} · <span style={{ color: ACCENT, fontWeight: 600 }}>{candInfoOpen ? 'masquer la fiche' : 'voir la fiche'}</span>
                    </div>
                  </div>
                </button>
                <div style={{ display: 'flex', alignItems: 'center', gap: 8, flex: '0 0 auto' }}>
                  {/* Les actions vivent toutes dans la barre juste dessous :
                      l'en-tête ne garde que la fermeture. */}
                  <button onClick={() => set({ openCand: null, stageModalOpen: false, viewStage: null })} aria-label="Fermer" style={closeBtn}><Close /></button>
                </div>
              </div>
              <div style={{ padding: 24 }}>
                {/* Le rail et le ruban ont vécu ici : deux barres à étapes
                    empilées, deux grammaires pour une seule question. La modale
                    du parcours (écran Parcours) les remplace toutes les deux —
                    la fiche redevient ce qu'elle est, le détail d'un dossier. */}
                {/* « Prochaine étape » : la fiche affiche beaucoup, mais ne
                    concluait nulle part — et surtout, elle ne disait pas QUI
                    doit agir. Le bandeau répond aux deux, toujours, même quand
                    rien n'est prévu : c'est alors le trou qu'il faut voir.
                    Même source que la file du jour et que l'agenda. */}
                {!candClosed && (() => {
                  const ts = (x: string) => new Date(x.replace(' ', 'T')).getTime()
                  // Un candidat n'a qu'un rappel ouvert (règle serveur). Si un
                  // doublon hérité subsistait, c'est la DERNIÈRE décision prise
                  // qui fait foi — pas l'échéance la plus proche, qui pouvait
                  // être un rappel périmé.
                  const mine = reminders.filter((r) => r.candidate === cd.name).sort((a, b) => b.id - a.id)
                  const rem = mine[0]
                  const appt = candAppts.filter((a) => a.status !== 'annule' && ts(a.startsAt) >= Date.now())
                    .sort((a, b) => ts(a.startsAt) - ts(b.startsAt))[0]
                  // On montre l'échéance la plus proche des deux : c'est elle
                  // qui commande la suite du dossier.
                  const remT = rem ? ts(rem.dueAt) : Infinity
                  const apptT = appt ? ts(appt.startsAt) : Infinity
                  const useAppt = apptT < remT
                  const when = useAppt ? apptT : remT
                  const has = isFinite(when)
                  const late = has && when < Date.now()
                  const days = has ? Math.floor((Date.now() - when) / 86400000) : 0
                  const first = cd.name.trim().split(/\s+/)[0] || cd.name
                  // Qui agit ? Le motif du rappel le dit. Formulation sans
                  // pronom : le sexe n'est pas toujours renseigné, et se
                  // tromper de « il / elle » sur une fiche est pire que rien.
                  const who = useAppt
                    ? `Rendez-vous — ${appt!.title}`
                    : !rem ? ''
                      : /candidat doit rappeler/i.test(rem.reason) ? `${first} doit nous recontacter`
                      : /rappeler le candidat|premier contact|relance/i.test(rem.reason) ? `Nous devons recontacter ${first}`
                      : rem.reason
                  const dayLabel = has
                    ? new Date(when).toLocaleDateString('fr-BE', { weekday: 'long', day: '2-digit', month: 'long' })
                      + (useAppt ? ' à ' + new Date(when).toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' }) : '')
                    : ''
                  const tone = !has ? { bg: '#F9F8F5', bd: 'rgba(35,34,32,.12)', fg: '#8A847C' }
                    : late ? { bg: '#F9EEF0', bd: 'rgba(141,29,44,.26)', fg: ACCENT }
                    : { bg: '#EEF3FA', bd: 'rgba(46,94,140,.24)', fg: '#2E5E8C' }
                  const act: React.CSSProperties = { flex: '0 0 auto', borderRadius: 999, padding: '9px 15px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#3A3833' }
                  return (
                    <div style={{ display: 'flex', alignItems: 'center', gap: 13, flexWrap: 'wrap', background: tone.bg, border: `1px solid ${tone.bd}`, borderRadius: 13, padding: '13px 16px', marginBottom: 20 }}>
                      <span style={{ fontSize: '20px', flex: '0 0 auto' }}>{!has ? '○' : useAppt ? '📅' : late ? '⏰' : '📞'}</span>
                      <div style={{ flex: '1 1 240px', minWidth: 0 }}>
                        <div style={{ fontSize: '10px', letterSpacing: '.14em', textTransform: 'uppercase', color: tone.fg, fontWeight: 700, marginBottom: 3 }}>
                          {!has ? 'Prochaine étape' : late ? 'À faire maintenant' : 'Prochaine étape'}
                        </div>
                        <div style={{ fontSize: '14px', fontWeight: 600 }}>
                          {has ? who : 'Rien de prévu — ce dossier ne reviendra pas de lui-même'}
                        </div>
                        <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 2 }}>
                          {has
                            ? <>{late ? `en retard de ${Math.max(1, days)} j — prévu le ${dayLabel}` : dayLabel}</>
                            : 'Planifiez un rappel ou un rendez-vous pour le garder dans la file du jour.'}
                        </div>
                      </div>
                      {has && !useAppt && late && (
                        <button onClick={() => onReminderDone(rem!.id)} style={{ ...act, background: ACCENT, color: '#fff', border: 'none' }}>📞 Traiter</button>
                      )}
                      {/* « Replanifier » et « Rendez-vous » sont dans la barre
                          d'actions ci-dessus : les répéter ici donnait quatre
                          boutons pour deux gestes. Ne reste que ce qui est
                          propre à CE rappel : le traiter, ou envoyer son
                          modèle. Quand rien n'est prévu, le bandeau renvoie
                          vers la barre plutôt que de rouvrir un bouton. */}
                      {!has && (
                        <button onClick={() => { forceStepRef.current = 'contact'; set({ stageModalOpen: true, viewStage: null }) }}
                          style={{ ...act, background: ACCENT, color: '#fff', border: 'none' }}>＋ Planifier la suite</button>
                      )}
                    </div>
                  )
                })()}
                {candClosed && (() => {
                  const ok = isSuccessClosure(cd.closureReason)
                  const t = ok
                    ? { bg: '#E7F2EA', bd: 'rgba(26,102,41,.2)', fg: '#1A6629', chipBd: 'rgba(26,102,41,.25)', note: '#3F5B4C', title: `Dossier clôturé · ${cd.closedDate}` }
                    : { bg: '#FBEEEF', bd: 'rgba(155,44,44,.22)', fg: '#9B2C2C', chipBd: 'rgba(155,44,44,.28)', note: '#7A3A3A', title: `Parcours arrêté · ${cd.closedDate}` }
                  const stopName = s.stages[stopStage(cd)]?.name
                  return (
                  <div style={{ background: t.bg, border: `1px solid ${t.bd}`, borderRadius: 14, padding: '16px 18px', marginBottom: 20 }}>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 9, marginBottom: 8, flexWrap: 'wrap' }}><CheckCircle /><span style={{ fontSize: '13.5px', fontWeight: 600, color: t.fg }}>{t.title}</span>{cd.closureReason && <span style={{ fontSize: '11.5px', fontWeight: 600, background: '#fff', border: `1px solid ${t.chipBd}`, color: t.fg, borderRadius: 999, padding: '2px 10px' }}>{cd.closureReason}</span>}</div>
                    <div style={{ fontSize: '12px', color: '#8A847C', marginBottom: cd.closureNote ? 8 : 0 }}>{stopName ? <>Arrêté à l'étape <b style={{ color: '#5C5950' }}>« {stopName} »</b></> : null}{cd.closedBy ? <> · par <b style={{ color: '#5C5950' }}>{cd.closedBy}</b></> : null}</div>
                    {cd.closureNote && <div style={{ fontSize: '13px', lineHeight: 1.55, color: t.note }}>{cd.closureNote}</div>}
                    <button className="crm-add" onClick={() => window.print()} style={{ marginTop: 12, display: 'inline-flex', alignItems: 'center', gap: 7, border: `1px solid ${t.chipBd}`, background: '#fff', color: t.fg, borderRadius: 999, padding: '8px 14px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer' }}><Printer sm />Imprimer le dossier complet</button>
                  </div>
                  )
                })()}
                {/* Relances automatiques : dernière relance envoyée + archivage auto
                    (traçable via crm_followup_logs) avec réactivation en un clic. */}
                {(() => {
                  const lastRel = candFuLogs.find((l) => l.event === 'relance')
                  const auto = !!cd.closed && !!cd.autoArchived
                  if (!lastRel && !auto) return null
                  const fmt = (dt: string) => { const m = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})/.exec(dt); return m ? `${m[3]}/${m[2]}/${m[1]} à ${m[4]}h${m[5]}` : dt }
                  const stopName = s.stages[stopStage(cd)]?.name
                  const badge = (bd: string, fg: string): React.CSSProperties => ({ fontSize: '11.5px', fontWeight: 600, background: '#fff', border: `1px solid ${bd}`, color: fg, borderRadius: 999, padding: '4px 12px', flex: '0 0 auto' })
                  return (
                    <div style={{ background: '#FBF6EC', border: '1px solid rgba(158,113,35,.22)', borderRadius: 14, padding: '13px 18px', marginBottom: 20, display: 'flex', alignItems: 'center', gap: 9, flexWrap: 'wrap' }}>
                      {lastRel && <span style={badge('rgba(158,113,35,.32)', '#8A6215')}>⏰ Relance n° {lastRel.reminderNo} envoyée le {fmt(lastRel.createdAt)} (étape : {lastRel.stageLabel})</span>}
                      {auto && <span style={badge('rgba(155,44,44,.3)', '#9B2C2C')}>Archivé automatiquement{cd.closedDate ? ` le ${cd.closedDate}` : ''}{stopName ? ` depuis « ${stopName} »` : ''}{cd.closureReason ? ` — ${cd.closureReason}` : ''}</span>}
                      {auto && (
                        <button
                          onClick={async () => {
                            const n = await followupReactivate([cd.name])
                            if (n > 0) { showFlash(true, `Candidat réactivé — il reprend à l'étape « ${stopName ?? '—'} ».`); setTimeout(() => window.location.reload(), 900) }
                            else showFlash(false, 'Réactivation impossible — vérifiez la connexion et réessayez.')
                          }}
                          style={{ marginLeft: 'auto', border: 'none', background: ACCENT, color: '#fff', borderRadius: 999, padding: '7px 16px', fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', flex: '0 0 auto' }}>
                          Réactiver
                        </button>
                      )}
                    </div>
                  )
                })()}
                {/* Chatbox : le fil avec l'espace candidat (bulle 💬). Réservé aux
                    candidats qui ont un e-mail — c'est la clé de leur portail. */}
                {/* Fil d'activité en tête : ouvrir un dossier, c'est d'abord
                    demander « où en est-on avec cette personne ». Il était
                    replié sous « voir la fiche », donc invisible par défaut. */}
                <CandidateTimeline messages={candMsgs} appointments={candAppts} notes={cd.notes} stages={s.stages} currentStage={csidx} onToggleStar={toggleNoteStar} />
                {candInfoOpen && (
                  <div style={{ animation: 'crmUp .2s ease', marginBottom: 20 }}>
                    {/* Identité éditable : le renommage re-pointe côté serveur les
                        rendez-vous, messages et documents rattachés au nom. */}
                    <div style={{ display: 'flex', gap: 10, marginBottom: 12, flexWrap: 'wrap' }}>
                      {([['Prénom', 'firstName'], ['Nom', 'lastName']] as const).map(([lab, key]) => (
                        <div key={key} style={{ flex: 1, minWidth: 150 }}>
                          <label style={{ display: 'block', fontSize: '11px', color: '#8A847C', fontWeight: 600, marginBottom: 4 }}>{lab}</label>
                          <input className="crm-in" defaultValue={(cd[key] as string) ?? ''} key={cd.name + key}
                            onBlur={async (e) => {
                              const v = e.target.value.trim()
                              if (v === ((cd[key] as string) ?? '').trim()) return
                              const first = key === 'firstName' ? v : (cd.firstName ?? '').trim()
                              const last = key === 'lastName' ? v : (cd.lastName ?? '').trim()
                              const newName = `${first} ${last}`.trim()
                              if (!newName) { showFlash(false, 'Le candidat doit garder au moins un prénom ou un nom.'); return }
                              const ok = await renameCandidate({ oldName: cd.name, newName, firstName: first, lastName: last })
                              if (!ok) { showFlash(false, 'Renommage impossible — vérifiez la connexion.'); return }
                              patchCand((c) => { c.firstName = first; c.lastName = last; c.name = newName })
                              showFlash(true, `Fiche renommée : ${newName} (rendez-vous, messages et documents suivent).`)
                            }}
                            style={{ width: '100%', boxSizing: 'border-box', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.09)', borderRadius: 10, fontSize: '13.5px', color: '#232220', outline: 'none', fontFamily: 'inherit', padding: '8px 10px' }} />
                        </div>
                      ))}
                    </div>
                    {/* Coordonnées : champs étiquetés sur une grille fixe (même style que
                        Prénom/Nom) — fini le repli hasardeux e-mail/téléphone/CP. */}
                    {(() => {
                      const coordLbl: React.CSSProperties = { display: 'flex', alignItems: 'center', gap: 5, fontSize: '11px', color: '#8A847C', fontWeight: 600, marginBottom: 4 }
                      const coordIn: React.CSSProperties = { width: '100%', boxSizing: 'border-box', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.09)', borderRadius: 10, fontSize: '13.5px', color: '#232220', outline: 'none', fontFamily: 'inherit', padding: '8px 10px' }
                      return (
                        <div className="crm-rgrid" style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 10, marginBottom: 16 }}>
                          <div style={{ gridColumn: '1 / -1' }}>
                            <label style={coordLbl}><MailSm />E-mail <span style={{ fontWeight: 400 }}>· envoi automatique des étapes</span></label>
                            <input type="email" className="crm-in" style={coordIn} value={cd.email ?? ''} onChange={(e) => patchCand((c) => { c.email = e.target.value })} placeholder="prenom.nom@exemple.be" />
                          </div>
                          <div>
                            <label style={coordLbl}><PhoneSm />Téléphone</label>
                            <input type="tel" className="crm-in" style={coordIn} value={cd.phone ?? ''} onChange={(e) => patchCand((c) => { c.phone = e.target.value })} placeholder="+32 470 12 34 56" />
                          </div>
                          <div>
                            <label style={coordLbl}><Pin sm />Code postal</label>
                            <input className="crm-in" style={coordIn} value={cd.postalCode ?? ''} onChange={(e) => patchCand((c) => { c.postalCode = e.target.value })} placeholder="1435" inputMode="numeric" maxLength={12} />
                          </div>
                          {/* Profil : sexe + tranche d'âge — badges à sélection unique
                              (re-cliquer désélectionne), alignés sur leur propre ligne. */}
                          {(() => {
                            const chipStyle = (on: boolean): React.CSSProperties => ({
                              border: '1px solid ' + (on ? ACCENT : 'rgba(35,34,32,.15)'), background: on ? ACCENT : '#fff', color: on ? '#fff' : '#5C5950',
                              borderRadius: 999, padding: '6px 13px', fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', flex: '0 0 auto',
                            })
                            return (
                              <>
                                <div>
                                  <label style={coordLbl}>Sexe</label>
                                  <div style={{ display: 'flex', gap: 6 }}>
                                    {([['homme', 'Homme'], ['femme', 'Femme']] as const).map(([v, lbl]) => (
                                      <button key={v} onClick={() => patchCand((c) => { c.gender = c.gender === v ? '' : v })} style={chipStyle(cd.gender === v)}>{lbl}</button>
                                    ))}
                                  </div>
                                </div>
                                <div>
                                  <label style={coordLbl}>Tranche d'âge</label>
                                  <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                                    {AGE_BRACKETS.map((b) => (
                                      <button key={b} onClick={() => patchCand((c) => { c.ageBracket = c.ageBracket === b ? '' : b })} style={chipStyle(cd.ageBracket === b)}>{b}</button>
                                    ))}
                                  </div>
                                </div>
                              </>
                            )
                          })()}
                        </div>
                      )
                    })()}
                    <ApptColorPicker name={cd.name} settings={settings} onSettings={setSettings} />
                    {/* Les données du portail (expérience, financement, motivation…)
                        faisaient double emploi avec les réponses aux questionnaires,
                        qui sont désormais la source unique affichée ici. */}
                    <CandidateFormAnswers email={cd.email ?? ''} />
                    {/* Journal des ACTES du dossier — qui a fait quoi, et quand.
                        Le fil au-dessus dit ce qu'on s'est écrit ; celui-ci dit
                        ce qui a été fait. La réponse n'existait que dans l'écran
                        d'administration, donc pour les seuls administrateurs. */}
                    <section style={{ marginTop: 22 }}>
                      <div style={{ display: 'flex', alignItems: 'center', gap: 9, marginBottom: 12 }}>
                        <CheckCircle stroke={ACCENT} /><span style={sectionLabel}>Journal d'activité</span>
                      </div>
                      <ActivityLog candidate={cd.name} />
                    </section>
                    <PinnedNotes notes={cd.notes} onToggleStar={toggleNoteStar} />
                  </div>
                )}
                <button className="crm-card" onClick={() => set({ stageModalOpen: true, viewStage: null })} style={{ width: '100%', boxSizing: 'border-box', textAlign: 'left', display: 'flex', alignItems: 'center', gap: 12, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 14, padding: '16px 18px', marginBottom: 20, cursor: 'pointer', transition: 'border-color .2s,box-shadow .25s' }}>
                  <span style={{ ...chip(status(cd, s.stages)), flex: '0 0 auto' }}>{status(cd, s.stages).label}</span>
                  <div style={{ flex: 1, minWidth: 0 }}>
                    <div style={{ fontSize: '13px', color: '#5C5950' }}>Étape {csidx + 1}/{N} · <b style={{ color: '#232220', fontWeight: 600 }}>{mStage!.name}</b></div>
                    <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 2 }}>Gérer les documents & annotations</div>
                  </div>
                  {/* Micro-modules de l'étape : pastille verte (validé) ou grisée (en
                      attente) visible sans ouvrir la modale. */}
                  {stageModules.filter((sm) => sm.stageIdx === csidx && sm.enabled).map((sm) => {
                    const fid = Number((sm.config as { formId?: number } | null)?.formId ?? 0)
                    const done = sm.moduleKey === 'questionnaire' && fid > 0 && candFormAnswers.some((a) => a.formId === fid)
                    return (
                      <span key={sm.id} title={`${sm.title} — ${done ? 'validé par le candidat · voir ses réponses' : 'en attente'}`}
                        onClick={done ? (e) => { e.stopPropagation(); void openAnswers(cd.name, cd.email ?? '', fid) } : undefined}
                        style={{ width: 26, height: 26, flex: '0 0 auto', borderRadius: 8, background: done ? '#E7F2EA' : '#F1EFEA', border: '1px solid ' + (done ? 'rgba(26,102,41,.25)' : 'rgba(35,34,32,.1)'), display: 'inline-flex', alignItems: 'center', justifyContent: 'center', cursor: done ? 'pointer' : 'default' }}>
                        {done ? <Check stroke="#1A6629" /> : <span style={{ fontSize: 13, filter: 'grayscale(1)', opacity: .55 }}>{stageModuleKind(sm.moduleKey).icon}</span>}
                      </span>
                    )
                  })}
                  <Chevron />
                </button>
                <div style={{ display: 'flex', alignItems: 'center', gap: 9, marginBottom: 12, color: ACCENT }}><Pin /><span style={sectionLabel}>Localisation</span></div>
                <select className="crm-in" value={cdZoneCanonical || PENDING_ZONE} onChange={(e) => { const v = e.target.value; patchCand((c) => { c.zone = v }) }} style={{ ...drawerInput, fontSize: '14px', fontWeight: 600, cursor: 'pointer', marginBottom: 8 }}>
                  <option value={PENDING_ZONE}>{PENDING_ZONE}</option>
                  {zoneOptions.map((n) => <option key={n} value={n}>{n}</option>)}
                </select>
                <div style={{ fontSize: '11.5px', color: '#8A847C', marginBottom: 22, lineHeight: 1.45 }}>« {PENDING_ZONE} » tant que le candidat n'a pas d'emplacement attribué — c'est le cas des demandes venues du formulaire de la page franchise.</div>
                {/* Prise de rendez-vous : UNIQUEMENT dans le panneau de validation
                    d'étape (demande client) — plus de carte ici dans la fiche. */}
                <div style={{ display: 'flex', alignItems: 'center', gap: 9, marginBottom: 16 }}>
                  <CheckCircle stroke={ACCENT} /><span style={sectionLabel}>Progression du parcours</span>
                  {/* Imprimante RUBY (demande client) : imprime le document de suivi
                      (étape actuelle & suivante, annotations, e-mails, annexes PDF). */}
                  <button className="crm-cta" onClick={() => void doPrintSuivi()} title="Imprimer le document de suivi (étapes, annotations, e-mails + annexes PDF)" aria-label="Imprimer le document de suivi"
                    style={{ marginLeft: 'auto', width: 32, height: 32, borderRadius: 9, border: 'none', background: ACCENT, color: '#fff', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center', transition: 'filter .2s', flex: '0 0 auto' }}><Printer sm /></button>
                </div>
                {/* La barre de parcours, dépliée : à la fois l'avancement et la
                    navigation. Cliquer une étape la CONSULTE — le candidat ne
                    bouge pas ; seule la validation le fait avancer. */}
                <div style={{ marginBottom: 18 }}>
                  <ParcoursBar stages={s.stages} candidate={cd} mode="full"
                    viewIdx={ficheStep} onStep={(i) => setFicheStep(i === csidx ? null : i)} />
                  <ParcoursLegende stages={s.stages} />
                  {ficheStep !== null && ficheStep !== csidx && (
                    <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'center', gap: 9, marginTop: 12, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.1)', borderRadius: 999, padding: '7px 14px', fontSize: '12px', color: '#5C5950' }}>
                      Vous consultez une étape {ficheStep < csidx ? 'déjà franchie' : 'à venir'} — le candidat reste à l'étape {csidx + 1}.
                      <button onClick={() => setFicheStep(null)} style={{ border: 'none', background: 'none', padding: 0, fontFamily: 'inherit', fontSize: '12px', fontWeight: 600, color: ACCENT, textDecoration: 'underline', cursor: 'pointer' }}>Revenir à l'étape en cours</button>
                    </div>
                  )}
                </div>
                {/* Une étape par écran : le détail de celle qu'on regarde. */}
                <div style={{ display: 'flex', flexDirection: 'column' }}>
                  {s.stages.map((stg, i) => {
                    if (i !== (ficheStep ?? csidx)) return null
                    const done = i < csidx, current = i === csidx
                    // Le DERNIER e-mail de l'étape : la liste arrive du plus ancien au
                    // plus récent — après un renvoi, c'est la nouvelle version (avec les
                    // variables à jour) qui doit s'afficher dans la progression.
                    const stageMails = candMsgs.filter((m) => m.direction === 'sortant' && (m.tags ?? []).includes('Étape') && (m.tags ?? []).includes(stg.name))
                    const mail = stageMails.length ? stageMails[stageMails.length - 1] : undefined
                    const mailOpen = openStageEmail === i
                    return (
                      <div key={i} style={{ display: 'flex', gap: 14 }}>
                        <div style={{ display: 'flex', flexDirection: 'column', alignItems: 'center', flex: '0 0 auto' }}>
                          <span style={{ width: 24, height: 24, borderRadius: '50%', flex: '0 0 auto', display: 'flex', alignItems: 'center', justifyContent: 'center', background: done ? '#1A6629' : current ? ACCENT : '#EFEAE1', border: done || current ? 'none' : '1px solid rgba(35,34,32,.12)' }}>
                            {done && <Check white />}{current && <span style={{ width: 8, height: 8, borderRadius: '50%', background: '#fff' }} />}
                          </span>
                          {i < N - 1 && <span style={{ width: 2, flex: 1, minHeight: 14, background: done ? '#1A6629' : '#EFEAE1', margin: '2px 0' }} />}
                        </div>
                        <div style={{ paddingBottom: 16, minWidth: 0, flex: 1 }}>
                          <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                            <div style={{ fontSize: '13.5px', fontWeight: current ? 600 : 500, color: current ? '#232220' : done ? '#5C5950' : '#B8B2A8' }}>{stg.name}</div>
                            {mail && <button onClick={() => setOpenStageEmail(mailOpen ? null : i)} title={`E-mail envoyé le ${mail.createdAt.slice(0, 10)} — cliquer pour voir`} style={{ display: 'inline-flex', alignItems: 'center', gap: 4, border: '1px solid rgba(26,102,41,.22)', background: mailOpen ? '#E7F2EA' : '#fff', color: '#1A6629', borderRadius: 999, padding: '1px 8px', fontSize: '10.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}><MailSm />envoyé</button>}
                            {/* Renvoyer, à n'importe quelle étape et par n'importe
                                quel canal : e-mail, SMS, WhatsApp, avec ou sans le
                                questionnaire. Le choix se fait dans la modale, qui
                                barre les canaux impossibles avec leur motif. */}
                            <button title={`Renvoyer le message de « ${stg.name} » — e-mail, SMS ou WhatsApp`}
                              onClick={() => setResendIdx(i)}
                              style={{ display: 'inline-flex', alignItems: 'center', gap: 4, border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#8A847C', borderRadius: 999, padding: '1px 8px', fontSize: '10.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
                              ↻ {mail ? 'renvoyer' : 'envoyer'}
                            </button>
                            {/* Rééditer une étape déjà validée : le candidat revient à cette
                                étape (compteur d'inactivité remis à zéro) et son panneau
                                documents & annotations se rouvre aussitôt. */}
                            {done && !candClosed && (
                              <button title={`Ouvrir l'étape « ${stg.name} » — consulter et annoter, sans modifier la progression`}
                                onClick={() => set({ stageModalOpen: true, viewStage: i })}
                                style={{ display: 'inline-flex', alignItems: 'center', gap: 4, border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#8A847C', borderRadius: 999, padding: '1px 8px', fontSize: '10.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}
                                className="crm-add">
                                ↩ rééditer
                              </button>
                            )}
                          </div>
                          {current && <div style={{ fontSize: '12px', color: ACCENT, marginTop: 2 }}>Étape en cours</div>}
                          {mail && mailOpen && (
                            <div style={{ marginTop: 8, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.09)', borderRadius: 10, padding: '10px 12px' }}>
                              <div style={{ fontSize: '11px', color: '#8A847C', marginBottom: 4 }}>À {mail.to} · {mail.createdAt.slice(0, 16).replace('T', ' ')}</div>
                              {mail.subject && <div style={{ fontSize: '12.5px', fontWeight: 600, color: '#232220', marginBottom: 4 }}>{mail.subject}</div>}
                              <div style={{ fontSize: '12px', lineHeight: 1.5, color: '#5C5950', whiteSpace: 'pre-wrap', maxHeight: 160, overflowY: 'auto' }}>{mail.body}</div>
                              {/* Renvoi : variables re-résolues au moment du clic — {mdp}
                                  ouvre (ou régénère) l'accès portail avec un mot de passe
                                  neuf, comme au premier envoi. Aperçu avant départ. */}
                              <button onClick={() => { void sendStageEmail(cd, stg, i, { noSmtp: 'Connectez l\'e-mail (⚙ dans Messagerie) pour renvoyer ce message.' }) }}
                                style={{ marginTop: 8, display: 'inline-flex', alignItems: 'center', gap: 6, border: '1px solid rgba(141,29,44,.3)', background: '#fff', color: ACCENT, borderRadius: 999, padding: '6px 13px', fontSize: '11.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
                                ↻ Renvoyer cet e-mail (mot de passe régénéré si le modèle contient {'{mdp}'})
                              </button>
                            </div>
                          )}
                        </div>
                      </div>
                    )
                  })}
                </div>
                <div style={{ borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 22, marginTop: 6 }}>
                  <div style={{ display: 'flex', alignItems: 'center', gap: 9, marginBottom: 14 }}><FileSm stroke={ACCENT} big /><span style={sectionLabel}>Documents · étape en cours</span></div>
                  <div style={{ display: 'flex', flexDirection: 'column', gap: 9 }}>
                    {mStage!.docs.map((d, i) => (
                      <div key={i} style={{ display: 'flex', alignItems: 'center', gap: 11, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 11, padding: '11px 14px' }}>
                        <span style={{ width: 30, height: 30, flex: '0 0 auto', borderRadius: 8, background: '#F4EFE8', display: 'flex', alignItems: 'center', justifyContent: 'center' }}><FileSm stroke="#6b4420" big /></span>
                        <div style={{ flex: 1, minWidth: 0 }}><div style={{ fontSize: '13.5px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{d.name}</div></div>
                        <span style={d.required ? reqBadge : optBadge}>{d.required ? 'Requis' : 'Facultatif'}</span>
                      </div>
                    ))}
                    {mStage!.docs.length === 0 && <div style={{ fontSize: '12.5px', color: '#B8B2A8', padding: '4px 2px' }}>Aucun document requis à cette étape.</div>}
                  </div>
                </div>
              </div>
            </div>
          </div>
        )}

        {/* STAGE MODAL */}
        {cd && s.stageModalOpen && (
          <div style={{ position: 'fixed', inset: 0, zIndex: 120 }}>
            <div onClick={() => set({ stageModalOpen: false, viewStage: null, noteDraft: '', notePrivate: true })} style={{ position: 'absolute', inset: 0, background: 'rgba(35,34,32,.46)', backdropFilter: 'blur(3px)' }} />
            {/* Posée à DROITE, dans la même colonne que la fiche : les deux se
                lisent d'un seul mouvement au lieu de se recouvrir en diagonale. */}
            <div ref={modalRef} tabIndex={-1} style={{ position: 'absolute', top: 0, right: 0, bottom: 0, width: 'min(784px,96vw)', overflowY: 'auto', background: '#FCFBF8', boxShadow: '-16px 0 40px rgba(28,59,46,.2)', outline: 'none', animation: 'crmSlide .25s ease' }}>
              <div style={{ position: 'sticky', top: 0, zIndex: 2, background: 'rgba(252,251,248,.96)', backdropFilter: 'blur(10px)', borderBottom: '1px solid rgba(35,34,32,.08)', padding: '20px 24px', display: 'flex', alignItems: 'flex-start', justifyContent: 'space-between', gap: 14 }}>
                <div style={{ minWidth: 0 }}>
                  <div style={{ fontSize: '10.5px', letterSpacing: '.18em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 6 }}>{viewingPast ? 'Étape validée · consultation' : 'Étape en cours'} · {cd.name}</div>
                  <div style={{ fontSize: '20px', fontWeight: 400, letterSpacing: '-.01em' }}>Étape {msidx + 1} · {vStage!.name}</div>
                </div>
                {/* Appel au candidat : chaque clic consigne une note publique dans le fil (pas un toggle). */}
                <div style={{ display: 'flex', alignItems: 'center', gap: 7, flex: '0 0 auto', border: '1px solid rgba(35,34,32,.12)', borderRadius: 12, padding: '6px 10px', background: '#fff' }} title="Consigner un appel téléphonique au candidat">
                  <span style={{ fontSize: '10px', fontWeight: 600, color: '#8A847C', letterSpacing: '.04em', lineHeight: 1.2, maxWidth: 64 }}>Appel au candidat</span>
                  <button disabled={callBusy} onClick={() => logCall('repondu')} aria-label="Appel — le candidat a répondu" title="Appel — le candidat a répondu"
                    style={{ width: 34, height: 34, flex: '0 0 auto', borderRadius: 10, border: '1px solid rgba(26,102,41,.35)', background: '#E7F2EA', cursor: callBusy ? 'default' : 'pointer', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', opacity: callBusy ? 0.55 : 1, padding: 0 }}>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#1A6629" strokeWidth={1.9} strokeLinecap="round" strokeLinejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z" /></svg>
                  </button>
                  <button disabled={callBusy} onClick={() => logCall('sans_reponse')} aria-label="Appel — pas de réponse" title="Appel — pas de réponse"
                    style={{ width: 34, height: 34, flex: '0 0 auto', borderRadius: 10, border: '1px solid rgba(141,29,44,.35)', background: '#F9EEF0', cursor: callBusy ? 'default' : 'pointer', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', opacity: callBusy ? 0.55 : 1, padding: 0 }}>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke={ACCENT} strokeWidth={1.9} strokeLinecap="round" strokeLinejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z" /><path d="M2 2l20 20" /></svg>
                  </button>
                </div>
                <button onClick={() => set({ stageModalOpen: false, viewStage: null, noteDraft: '', notePrivate: true })} aria-label="Fermer" style={closeBtn}><Close /></button>
              </div>
              {/* Fil du wizard. Une étape déjà validée, ou un parcours clos, n'a
                  rien à décider : ni question ni fil, on ouvre le dossier. */}
              {!viewingPast && !candClosed && (
                <div style={{ display: 'flex', alignItems: 'center', padding: '11px 24px', borderBottom: '1px solid rgba(35,34,32,.08)', background: '#F9F8F5' }}>
                  {([
                    ['Où en est-on ?', stageStep === 'ask' ? 'on' : 'done'],
                    [stageStep === 'contact' ? 'Prochain contact' : stageStep === 'rdv' ? 'Rendez-vous' : 'Le nécessaire', stageStep === 'ask' ? 'off' : 'on'],
                    [stageStep === 'valider' ? 'Valider & e-mail' : 'Suite', 'off'],
                  ] as const).map(([lbl, st], i) => (
                    <span key={lbl + i} style={{ display: 'contents' }}>
                      {i > 0 && <span style={{ flex: 1, height: 1, background: 'rgba(35,34,32,.14)', margin: '0 9px' }} />}
                      <span style={{ display: 'inline-flex', alignItems: 'center', gap: 7, fontSize: '11.5px', fontWeight: 600, whiteSpace: 'nowrap', color: st === 'on' ? '#232220' : st === 'done' ? '#5C5950' : '#B8B2A8' }}>
                        <span style={{ width: 19, height: 19, flex: '0 0 auto', borderRadius: '50%', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: '10.5px', fontWeight: 700, background: st === 'on' ? ACCENT : st === 'done' ? '#E7F2EA' : '#E4DFD6', color: st === 'on' ? '#fff' : st === 'done' ? '#1A6629' : '#8A847C' }}>{st === 'done' ? '✓' : i + 1}</span>
                        {lbl}
                      </span>
                    </span>
                  ))}
                </div>
              )}
              {/* ÉCRAN 1 — la question d'entrée. Une seule décision à prendre en
                  sortant de l'appel ; le reste de la modale en découle. */}
              {!viewingPast && !candClosed && stageStep === 'ask' && (
                <div style={{ padding: '22px 24px' }}>
                  <div style={{ fontSize: '16.5px', fontWeight: 600, letterSpacing: '-.01em', marginBottom: 4 }}>On passe à l'étape suivante ?</div>
                  <p style={{ fontSize: '12px', color: '#8A847C', lineHeight: 1.55, margin: '0 0 14px' }}>Une seule réponse à donner. Le reste de la modale s'adapte — rien n'est perdu, tout reste accessible.</p>
                  {([
                    { key: 'valider' as const, icon: '✓', bg: '#E7F2EA', title: canClose ? 'Oui — clôturer le parcours' : `Oui — valider l'étape ${msidx + 1}`,
                      sub: 'Documents, micro-modules et e-mail de l\'étape suivante.',
                      warn: missingReq > 0 ? `⚠ ${missingReq} document requis manquant${missingReq > 1 ? 's' : ''}` : '' },
                    { key: 'rdv' as const, icon: '📅', bg: '#EEF3FA', title: 'Pas encore — on prend rendez-vous',
                      sub: 'Date, heure et lieu. Le rendez-vous rejoint l\'agenda et l\'e-mail de l\'étape.', warn: '' },
                    { key: 'contact' as const, icon: '📞', bg: '#F9EEF0', title: 'Pas encore — on se recontacte',
                      sub: 'Qui rappelle qui, et quand. Une ligne dans l\'agenda, sans valider l\'étape.', warn: '' },
                  ]).map((c) => (
                    <button key={c.key} className="crm-card" onClick={() => setStageStep(c.key)}
                      style={{ width: '100%', boxSizing: 'border-box', textAlign: 'left', display: 'flex', gap: 11, alignItems: 'flex-start', background: '#fff', border: '1px solid rgba(35,34,32,.12)', borderRadius: 13, padding: '13px 14px', marginBottom: 9, cursor: 'pointer', fontFamily: 'inherit', transition: 'border-color .2s,box-shadow .25s' }}>
                      <span style={{ width: 34, height: 34, flex: '0 0 auto', borderRadius: 10, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: '16px', background: c.bg }}>{c.icon}</span>
                      <span style={{ flex: 1, minWidth: 0 }}>
                        <span style={{ display: 'block', fontSize: '13.5px', fontWeight: 600, color: '#232220' }}>{c.title}</span>
                        <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', lineHeight: 1.5, marginTop: 3 }}>{c.sub}</span>
                        {c.warn && <span style={{ display: 'block', fontSize: '11.5px', color: ACCENT, marginTop: 3 }}>{c.warn}</span>}
                      </span>
                      <span style={{ color: '#B8B2A8', fontSize: '14px', alignSelf: 'center', flex: '0 0 auto' }}>›</span>
                    </button>
                  ))}
                  <button onClick={() => set({ showClosure: true, closureNote: '', closureReason: '' })}
                    style={{ width: '100%', boxSizing: 'border-box', textAlign: 'left', display: 'flex', gap: 11, alignItems: 'flex-start', background: '#fff', border: '1px solid rgba(35,34,32,.12)', borderRadius: 13, padding: '13px 14px', marginBottom: 9, cursor: 'pointer', fontFamily: 'inherit', opacity: .72 }}>
                    <span style={{ width: 34, height: 34, flex: '0 0 auto', borderRadius: 10, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: '16px', background: '#F4EFE8' }}>⛔</span>
                    <span style={{ flex: 1, minWidth: 0 }}>
                      <span style={{ display: 'block', fontSize: '13.5px', fontWeight: 600, color: '#232220' }}>Le candidat sort de la course</span>
                      <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', lineHeight: 1.5, marginTop: 3 }}>Ouvre l'arrêt du parcours, avec son motif.</span>
                    </span>
                    <span style={{ color: '#B8B2A8', fontSize: '14px', alignSelf: 'center', flex: '0 0 auto' }}>›</span>
                  </button>
                  <button onClick={() => setStageStep('dossier')}
                    style={{ border: 'none', background: 'none', padding: 0, marginTop: 4, fontFamily: 'inherit', fontSize: '11.5px', color: '#8A847C', textDecoration: 'underline', cursor: 'pointer' }}>
                    Je veux juste consulter le dossier (documents, annotations, fil) →
                  </button>
                </div>
              )}
              {/* Colonne flex : l'ordre des sections suit la branche (`order`),
                  sans dupliquer un seul bloc de JSX. « Prochain contact » et le
                  rendez-vous remontent en tête de leur branche respective — le
                  reste garde l'ordre du dossier. */}
              <div style={{ padding: '22px 24px', display: stageStep === 'ask' && !viewingPast && !candClosed ? 'none' : 'flex', flexDirection: 'column' }}>
                {/* Retour à la question : la décision se change sans refermer. */}
                {!viewingPast && !candClosed && (
                  <button onClick={() => setStageStep('ask')}
                    style={{ order: -2, alignSelf: 'flex-start', border: 'none', background: 'none', padding: 0, marginBottom: 14, fontFamily: 'inherit', fontSize: '11.5px', fontWeight: 600, color: '#8A847C', cursor: 'pointer' }}>‹ Changer de réponse</button>
                )}
                {/* Suite convenue à la fin de l'étape : qui rappelle qui, et
                    quand. Le rappel rejoint la file de l'agenda — c'est la même
                    mécanique que les rappels de priorité. */}
                {!viewingPast && !cd.closed && stageShow('contact') && (
                  <section style={{ order: stageStep === 'contact' ? -1 : 5, marginBottom: 12 }}>
                    <div style={{ background: '#F9F8F5', border: '1px solid ' + (stageStep === 'contact' ? ACCENT : 'rgba(35,34,32,.1)'), boxShadow: stageStep === 'contact' ? '0 0 0 4px rgba(141,29,44,.13)' : undefined, borderRadius: 12, padding: '12px 14px' }}>
                      <div style={{ fontSize: '12.5px', fontWeight: 700, color: '#232220', marginBottom: 3 }}>Prochain contact</div>
                      <div style={{ fontSize: '11.5px', color: '#8A847C', marginBottom: 10, lineHeight: 1.5 }}>Ce qui a été convenu au téléphone — jour <b>et heure</b>. La ligne apparaît dans l'agenda et dans « Actions requises » — l'étape n'est pas validée.</div>
                      {/* Le calendrier natif rend « T00:00 » quand on ne choisit
                          qu'un jour : minuit n'est l'heure de personne, on la
                          ramène à 9 h — l'heure reste modifiable à la frappe. */}
                      <FrDateTimeInput inputRef={nextDateRef} ariaLabel="Date et heure du prochain contact"
                        value={nextContactDate}
                        onChange={(v) => setNextContactDate(v.endsWith('T00:00') ? v.slice(0, 11) + '09:00' : v)}
                        style={{ marginBottom: 9 }} />
                      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                        {([
                          ['Le candidat rappelle', 'Le candidat doit rappeler'],
                          ['Nous le rappelons', 'Rappeler le candidat'],
                        ] as const).map(([label, reason]) => (
                          <button key={reason} disabled={!nextContactDate || nextBusy}
                            onClick={() => {
                              setNextBusy(true)
                              void createReminder(cd.name, nextContactDate, reason).then((rest) => {
                                setNextBusy(false)
                                if (!rest) { showFlash(false, "Le rappel n'a pas pu être créé."); return }
                                setReminders(rest); setNextContactDate('')
                                showFlash(true, `${reason} — ajouté à l'agenda pour le ${dueLabel(nextContactDate)}.`)
                              })
                            }}
                            style={{ flex: '1 1 160px', border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#3A3833', borderRadius: 999, padding: '10px 14px', fontSize: '12.5px', fontWeight: 600, cursor: (!nextContactDate || nextBusy) ? 'default' : 'pointer', fontFamily: 'inherit', opacity: (!nextContactDate || nextBusy) ? 0.5 : 1 }}>
                            {label}
                          </button>
                        ))}
                      </div>
                    </div>
                  </section>
                )}
                <section style={{ marginBottom: 26, display: stageShow('docs') ? undefined : 'none' }}>
                  <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, marginBottom: 14 }}>
                    <SectionHead icon={<><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><path d="M14 2v6h6" /></>} noMargin>Documents</SectionHead>
                    <span style={{ fontSize: '11.5px', color: '#8A847C' }}>{missingReq === 0 ? 'Tous les documents requis sont réunis' : `${missingReq} document(s) requis manquant(s)`}</span>
                  </div>
                  <div style={{ display: 'flex', flexDirection: 'column', gap: 9 }}>
                    {vStage!.docs.map((d, i) => {
                      const key = msidx + '|' + d.name; const ds = cd.docState[key]; const received = !!(ds && ds.received)
                      return (
                        <div key={i} style={{ display: 'flex', alignItems: 'center', gap: 12, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '11px 14px' }}>
                          <span style={{ width: 30, height: 30, flex: '0 0 auto', borderRadius: 8, background: received ? '#E7F2EA' : '#F9EEF0', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>{received ? <Check stroke="#1A6629" /> : <Alert />}</span>
                          <div style={{ flex: 1, minWidth: 0 }}>
                            <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}><span style={{ fontSize: '13.5px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{d.name}</span><span style={d.required ? reqBadgeSm : optBadgeSm}>{d.required ? 'Requis' : 'Facultatif'}</span></div>
                            {received ? <div style={{ fontSize: '11.5px', color: '#1A6629', marginTop: 2, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>Reçu · {ds.file}</div> : <div style={{ fontSize: '11.5px', color: ACCENT, marginTop: 2 }}>Manquant</div>}
                          </div>
                          {received
                            ? <button onClick={() => patchCand((c) => { const o = { ...c.docState }; delete o[key]; c.docState = o })} style={{ flex: '0 0 auto', border: '1px solid rgba(35,34,32,.14)', background: '#fff', color: '#8A847C', borderRadius: 8, padding: '6px 11px', fontSize: '12px', fontWeight: 600, cursor: 'pointer' }}>Retirer</button>
                            : <label style={{ flex: '0 0 auto', display: 'inline-flex', alignItems: 'center', gap: 6, border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '7px 12px', fontSize: '12px', fontWeight: 600, cursor: 'pointer' }}><Paperclip />Joindre<input type="file" onChange={(e) => { const f = e.target.files?.[0]; if (f) { const nm = f.name; patchCand((c) => { c.docState = { ...c.docState, [key]: { received: true, file: nm } }; c.lastActivityAt = nowDb() }) } }} style={{ display: 'none' }} /></label>}
                        </div>
                      )
                    })}
                    {vStage!.docs.length === 0 && <div style={{ textAlign: 'center', padding: 14, fontSize: '13px', color: '#B8B2A8', border: '1px dashed rgba(35,34,32,.14)', borderRadius: 12 }}>Aucun document requis à cette étape.</div>}
                  </div>
                </section>
                {(() => {
                  // Micro-modules de l'étape en cours, avec leur état pour CE candidat.
                  // Vert = validé (questionnaire répondu) ; grisé = en attente. Les
                  // types sans suivi restent grisés jusqu'à leur écran métier.
                  const mods = stageModules.filter((sm) => sm.stageIdx === msidx && sm.enabled)
                  if (!mods.length || !stageShow('docs')) return null
                  return (
                    <section style={{ borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 22, marginBottom: 26 }}>
                      <div style={{ display: 'flex', alignItems: 'center', gap: 9, marginBottom: 14 }}>
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke={ACCENT} strokeWidth={1.7} strokeLinecap="round" strokeLinejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5" /><rect x="14" y="3" width="7" height="7" rx="1.5" /><rect x="3" y="14" width="7" height="7" rx="1.5" /><path d="M17.5 14v7M14 17.5h7" /></svg>
                        <span style={sectionLabel}>Micro-modules</span>
                      </div>
                      <div style={{ display: 'flex', flexDirection: 'column', gap: 9 }}>
                        {mods.map((sm) => {
                          const fid = Number((sm.config as { formId?: number } | null)?.formId ?? 0)
                          const answer = sm.moduleKey === 'questionnaire' && fid
                            ? candFormAnswers.find((a) => a.formId === fid) : undefined
                          const done = !!answer
                          const trackable = sm.moduleKey === 'questionnaire' && fid > 0
                          const expanded = stageModalModuleOpen === sm.id
                          return (
                            <div key={sm.id} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, overflow: 'hidden' }}>
                              <div
                                role={done ? 'button' : undefined} tabIndex={done ? 0 : undefined}
                                onClick={done ? () => setStageModalModuleOpen(expanded ? null : sm.id) : undefined}
                                onKeyDown={done ? (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); setStageModalModuleOpen(expanded ? null : sm.id) } } : undefined}
                                style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '11px 14px', cursor: done ? 'pointer' : 'default' }}>
                                <span title={done ? 'Validé par le candidat' : 'En attente du candidat'} style={{ width: 30, height: 30, flex: '0 0 auto', borderRadius: 8, background: done ? '#E7F2EA' : '#F1EFEA', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
                                  {done ? <Check stroke="#1A6629" /> : <span style={{ fontSize: 15, filter: 'grayscale(1)', opacity: .55 }}>{stageModuleKind(sm.moduleKey).icon}</span>}
                                </span>
                                <div style={{ flex: 1, minWidth: 0 }}>
                                  <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                                    <span style={{ fontSize: '13.5px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{sm.title}</span>
                                    <span style={sm.required ? reqBadgeSm : optBadgeSm}>{sm.required ? 'Requis' : 'Facultatif'}</span>
                                  </div>
                                  <div style={{ fontSize: '11.5px', color: done ? '#1A6629' : '#8A847C', marginTop: 2 }}>
                                    {done ? `Validé · réponses reçues le ${frDateTime(answer!.submittedAt)} — cliquer pour ${expanded ? 'replier' : 'voir les réponses'}`
                                      : trackable ? 'En attente — le candidat n\'a pas encore répondu'
                                      : 'En attente — le suivi de ce module arrive avec son écran'}
                                  </div>
                                </div>
                                {/* Pas encore répondu : le consultant peut poser les
                                    questions (au téléphone) et saisir les réponses à
                                    la place du candidat — mode écriture. */}
                                {trackable && !done && (
                                  <button
                                    onClick={async (e) => {
                                      e.stopPropagation()
                                      if (!cd.email) { showFlash(false, `Renseignez l'e-mail de ${cd.name} dans sa fiche pour saisir ses réponses.`); return }
                                      const f = (await listForms(true)).find((x) => x.id === fid)
                                      if (!f) { showFlash(false, 'Formulaire introuvable — vérifiez Paramètres → Formulaires.'); return }
                                      setFormFill({ form: f, email: cd.email, cand: cd.name })
                                    }}
                                    title="Le candidat est au téléphone ? Posez-lui les questions et saisissez ses réponses à sa place."
                                    style={{ flex: '0 0 auto', display: 'inline-flex', alignItems: 'center', gap: 6, border: '1px solid rgba(141,29,44,.3)', background: '#fff', color: ACCENT, borderRadius: 999, padding: '6px 12px', fontSize: '11.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>
                                    📞 Remplir avec le candidat
                                  </button>
                                )}
                                {done && <span style={{ flex: '0 0 auto', color: '#B8B2A8', fontSize: 13, transform: expanded ? 'rotate(90deg)' : 'none', transition: 'transform .15s' }}>▸</span>}
                              </div>
                              {/* Menu déroulant : les réponses du candidat, question par question. */}
                              {expanded && answer && (
                                <div style={{ borderTop: '1px dashed rgba(35,34,32,.14)', padding: '12px 14px 13px 56px', display: 'flex', flexDirection: 'column', gap: 9, background: '#FCFBF8' }}>
                                  {answer.answers.map((a, ai) => (
                                    <div key={ai}>
                                      <div style={{ fontSize: '11.5px', color: '#8A847C', marginBottom: 2 }}>{a.label}</div>
                                      <div style={{ fontSize: '13px', color: '#232220', lineHeight: 1.5, whiteSpace: 'pre-wrap' }}>
                                        {a.value.trim() !== '' ? a.value : <span style={{ color: '#B8B2A8' }}>— sans réponse —</span>}
                                      </div>
                                    </div>
                                  ))}
                                </div>
                              )}
                            </div>
                          )
                        })}
                      </div>
                    </section>
                  )
                })()}
                {(() => {
                  // Documents de l'étape : modèles reliés (pivot multi-étapes, avec
                  // retombée sur l'ancien champ 1-étape), visionneuse A4 intégrée.
                  if (!stageShow('docs')) return null
                  const tpls = templates.filter((t) => t.active !== false && tplStageLinks(t).some((l) => l.stageLabel === vStage!.name))
                  const open = tpls.find((t) => t.id === openDocTpl) ?? null
                  let viewHtml = ''
                  let missing: string[] = []
                  if (open) {
                    // Les valeurs viennent de la fiche candidat (registre) et des valeurs
                    // par défaut ENCODÉES DANS LE MODÈLE (Paramètres → Documents) — aucune
                    // saisie ici : le panneau ne montre que les actions et l'aperçu.
                    const allVars = effectiveVars(open.body, open.variables)
                    const isChartVar = /<sc-for\b/i.test(open.body) ? (k: string) => k === 'parts' || k.startsWith('p.') : () => false
                    const values = resolveDocValues(allVars, { name: cd.name, zone: cd.zone, email: cd.email, portal: cd.portal }, vStage!.name, user?.name ?? '')
                    missing = allVars.filter((v) => !isChartVar(v.key) && v.required && !(values[v.key] ?? '').trim()).map((v) => v.label || v.key)
                    viewHtml = applyLayout(withDocBreaks(settings?.docLayout, settings?.docBreakChapters, settings?.docBreakSubchapters), sanitizeDocHtml(mergeDocStrict(expandDocCharts(open.body, values), values)))
                  }
                  const sendOpenDoc = async () => {
                    if (!open || genBusy) return
                    if (!cd.email) { showFlash(false, `Renseignez l'e-mail de ${cd.name} pour envoyer le document.`); return }
                    setGenBusy(true)
                    const dname = `${open.name} — ${cd.name}`
                    const id = await saveDocument({ templateId: open.id, typeId: open.typeId, name: dname, prospect: cd.name, stageLabel: vStage!.name, status: 'envoye', body: viewHtml })
                    if (id == null) { setGenBusy(false); showFlash(false, 'Échec de la génération du document.'); return }
                    const res = await sendMessage({ prospect: cd.name, direction: 'sortant', channel: 'email', to: cd.email, subject: open.name, body: `Bonjour ${firstName(cd.name)},\n\nVeuillez trouver en pièce jointe le document « ${open.name} ».\n\nBien à vous,\n${user?.name ?? "L'Atelier By"}`, tags: ['Document', vStage!.name], attachDocumentId: id })
                    setGenBusy(false)
                    if (res.ok && res.status === 'envoye') showFlash(true, `« ${open.name} » envoyé à ${cd.name} (copie classée dans Documents).`)
                    else if (res.ok) showFlash(false, `E-mail enregistré en ${res.status ?? 'brouillon'}. À vérifier dans Messagerie.`)
                    else showFlash(false, `Échec de l'envoi : ${res.error || 'erreur'}.`)
                    listMessages({ prospect: cd.name }).then((r) => setCandMsgs(r.messages))
                  }
                  const actBtn = (dim: boolean): React.CSSProperties => ({ border: '1px solid rgba(35,34,32,.14)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '9px 14px', fontSize: '12.5px', fontWeight: 600, cursor: dim ? 'default' : 'pointer', fontFamily: 'inherit', opacity: dim ? 0.55 : 1, width: '100%' })
                  return (
                    <section style={{ borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 22 }}>
                      <div style={{ display: 'flex', alignItems: 'center', gap: 9, marginBottom: 14 }}><FileSm stroke={ACCENT} big /><span style={sectionLabel}>Documents de l'étape</span></div>
                      {tpls.length === 0 ? (
                        <div style={{ fontSize: '12.5px', color: '#B8B2A8', lineHeight: 1.5 }}>Aucun modèle relié à cette étape.</div>
                      ) : (
                        <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
                          {tpls.map((t) => {
                            const l = tplStageLinks(t).find((x) => x.stageLabel === vStage!.name)!
                            const isOpen = open?.id === t.id
                            return (
                              <div key={t.id} style={{ display: 'flex', alignItems: 'center', gap: 10, background: '#fff', border: '1px solid ' + (isOpen ? ACCENT : 'rgba(35,34,32,.1)'), boxShadow: isOpen ? `0 0 0 1px ${ACCENT} inset` : 'none', borderRadius: 12, padding: '10px 14px', flexWrap: 'wrap' }}>
                                <span style={{ width: 34, height: 34, flex: '0 0 auto', borderRadius: 9, background: isOpen ? '#F9EEF0' : '#F1ECE4', color: isOpen ? ACCENT : '#5C5950', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: '15px' }}>📄</span>
                                <span style={{ flex: 1, minWidth: 140 }}>
                                  <span style={{ display: 'block', fontSize: '13.5px', fontWeight: 600 }}>{t.name}</span>
                                  <span style={{ display: 'block', fontSize: '11px', color: '#8A847C', marginTop: 1 }}>{(t.code || '') && <span style={{ fontFamily: 'ui-monospace,monospace' }}>{t.code} · </span>}{(t.format ?? 'pdf').toUpperCase()} · généré avec les données de {cd.name}</span>
                                </span>
                                {/* Bascule « joint à l'e-mail » : cochée = le document est généré et
                                    joint tout seul à la validation de l'étape (réglage du MODÈLE,
                                    commun à tous les candidats de cette étape). */}
                                <label title="Cochée : le document est généré automatiquement et joint à l'e-mail envoyé au candidat à la validation de l'étape. Décochée : génération manuelle depuis ce panneau." style={{ display: 'inline-flex', alignItems: 'center', gap: 6, flex: '0 0 auto', fontSize: '11.5px', fontWeight: 600, color: l.trigger === 'entree_etape' ? '#1A6629' : '#8A847C', background: l.trigger === 'entree_etape' ? '#E7F2EA' : '#F1ECE4', borderRadius: 999, padding: '6px 12px', cursor: genBusy ? 'default' : 'pointer' }}>
                                  <input type="checkbox" checked={l.trigger === 'entree_etape'} disabled={genBusy}
                                    onChange={async (e) => {
                                      const on = e.target.checked
                                      setGenBusy(true)
                                      await saveTemplate(t.id, { ...t, stages: tplStageLinks(t).map((x) => x.stageLabel === vStage!.name ? { ...x, trigger: on ? 'entree_etape' as const : 'manuel' as const } : x) })
                                      await listTemplates().then(setTemplates)
                                      setGenBusy(false)
                                      showFlash(true, on ? `« ${t.name} » sera joint automatiquement à l'e-mail de l'étape.` : `« ${t.name} » repasse en génération manuelle.`)
                                    }} />
                                  Joint à l'e-mail de l'étape
                                </label>
                                <button onClick={() => { setOpenDocTpl(isOpen ? null : t.id); setDocVals({}) }} style={{ border: isOpen ? 'none' : '1px solid rgba(35,34,32,.14)', background: isOpen ? ACCENT : '#fff', color: isOpen ? '#fff' : '#5C5950', borderRadius: 999, padding: '7px 14px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', flex: '0 0 auto' }}>{isOpen ? 'Fermer ▴' : 'Ouvrir ▾'}</button>
                              </div>
                            )
                          })}
                          {open && (
                            <div className="crm-stagedoc-grid" style={{ marginTop: 6 }}>
                              <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
                                <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '13px 14px' }}>
                                  <div style={{ fontSize: '12px', fontWeight: 600, marginBottom: 9 }}>Actions sur le document</div>
                                  {/* 4 mini-icônes discrètes sur une ligne (demande client). */}
                                  {(() => {
                                    const ico = (dim: boolean, accent?: boolean): React.CSSProperties => ({ width: 38, height: 38, flex: '0 0 auto', borderRadius: 10, border: accent ? 'none' : '1px solid rgba(35,34,32,.14)', background: accent ? ACCENT : '#fff', color: accent ? '#fff' : '#5C5950', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: '15px', cursor: dim ? 'default' : 'pointer', fontFamily: 'inherit', opacity: dim ? 0.5 : 1, padding: 0 })
                                    return (
                                      <div style={{ display: 'flex', gap: 7 }}>
                                        <button disabled={missing.length > 0} onClick={() => printAsPdf(docFileName(open, cd.name).replace(/\.pdf$/, ''), viewHtml)} title="Télécharger le PDF (Enregistrer en PDF dans la fenêtre d'impression)" aria-label="Télécharger le PDF" style={ico(missing.length > 0, true)}>⬇</button>
                                        <button disabled={missing.length > 0} onClick={() => printAsPdf(`${open.name} — ${cd.name}`, viewHtml)} title="Imprimer" aria-label="Imprimer" style={ico(missing.length > 0)}>🖨</button>
                                        <button disabled={genBusy || missing.length > 0} onClick={sendOpenDoc} title="Envoyer par e-mail au candidat" aria-label="Envoyer par e-mail au candidat" style={ico(genBusy || missing.length > 0)}>✉</button>
                                        <button disabled={genBusy || missing.length > 0} onClick={() => genStageDoc(cd, vStage!.name, open, true, docVals)} title="Envoyer à signer (DocuSign)" aria-label="Envoyer à signer" style={ico(genBusy || missing.length > 0)}>✍</button>
                                      </div>
                                    )
                                  })()}
                                  <div style={{ fontSize: '10.5px', color: '#8A847C', marginTop: 10, lineHeight: 1.5, wordBreak: 'break-all' }}>Fichier : <span style={{ fontFamily: 'ui-monospace,monospace', fontSize: '10px' }}>{docFileName(open, cd.name)}</span></div>
                                  {missing.length > 0 && <div style={{ fontSize: '11px', color: ACCENT, marginTop: 8, lineHeight: 1.5 }}>Variables obligatoires sans valeur : {missing.join(', ')} — à encoder dans <b>Paramètres → Documents → ✎ le modèle → Variables personnalisées</b> (colonne « valeur par défaut »).</div>}
                                </div>
                              </div>
                              <div style={{ minWidth: 0, height: 'min(60vh, 560px)', display: 'flex', flexDirection: 'column' }}>
                                <FitPreview html={viewHtml} simple />
                              </div>
                            </div>
                          )}
                        </div>
                      )}
                    </section>
                  )
                })()}
                <section style={{ borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 22, display: stageShow('notes') ? undefined : 'none' }}>
                  <div style={{ display: 'flex', alignItems: 'center', gap: 9, marginBottom: 6 }}><Speech /><span style={sectionLabel}>Annotations de cette étape</span></div>
                  <div style={{ fontSize: '11.5px', color: '#B8B2A8', marginBottom: 14 }}>Le fil complet, étape par étape, est dans la fiche du candidat (« voir la fiche »).</div>
                  {cd.notes.some((n) => n.stageIdx === msidx) && (
                  <div style={{ display: 'flex', flexDirection: 'column', gap: 10, marginBottom: 16 }}>
                    {cd.notes.filter((n) => n.stageIdx === msidx).map((n, i) => n.type === 'appel' ? (
                      // Note d'appel : UNE ligne minimaliste — pastille couleur, résultat, auteur · date.
                      <div key={i} style={{ display: 'flex', alignItems: 'center', gap: 9, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '8px 14px', minWidth: 0 }}>
                        <CallDot ok={n.subType === 'repondu'} size={20} />
                        <span style={{ fontSize: '12.5px', fontWeight: 600, color: '#232220', whiteSpace: 'nowrap', flex: '0 0 auto' }}>{n.subType === 'repondu' ? 'Appel — réponse obtenue' : 'Appel — pas de réponse'}</span>
                        <span style={{ fontSize: '11px', color: '#B8B2A8', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', minWidth: 0 }}>{n.author} · {n.date}</span>
                        <span style={{ flex: 1 }} />
                        <StarToggle on={!!n.starred} onClick={() => toggleNoteStar(cd.notes.indexOf(n))} />
                      </div>
                    ) : (
                      <div key={i} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '12px 14px' }}>
                        <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 6, flexWrap: 'wrap' }}>
                          <span style={{ fontSize: '12.5px', fontWeight: 600, color: '#232220' }}>{n.author}</span>
                          <span style={{ fontSize: '11px', color: '#B8B2A8' }}>{n.date}</span>
                          {n.stageIdx != null && s.stages[n.stageIdx] && (
                            <span style={{ fontSize: '10.5px', fontWeight: 600, color: '#5C5950', background: '#F1ECE4', borderRadius: 999, padding: '2px 9px' }}>Étape {n.stageIdx + 1} · {s.stages[n.stageIdx].name}</span>
                          )}
                          <span style={{ flex: 1 }} />
                          <span style={n.private ? notePrivBadge : notePubBadge}>{n.private ? <><LockTiny />Privée</> : <><EyeTiny />Publique</>}</span>
                          <StarToggle on={!!n.starred} onClick={() => toggleNoteStar(cd.notes.indexOf(n))} />
                        </div>
                        <div style={{ fontSize: '13px', lineHeight: 1.5, color: '#5C5950' }}>{n.text}</div>
                      </div>
                    ))}
                  </div>
                  )}
                  <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.12)', borderRadius: 12, padding: 12 }}>
                    {/* Zone 4× plus grande (8 lignes au lieu de 2) + focus auto centré à l'ouverture. */}
                    <textarea ref={noteRef} className="crm-in" rows={8} value={s.noteDraft} onChange={(e) => set({ noteDraft: e.target.value })} placeholder="Ajouter une annotation…"
                      onFocus={(e) => e.currentTarget.scrollIntoView({ block: 'center', behavior: 'smooth' })}
                      style={{ width: '100%', boxSizing: 'border-box', border: 'none', background: 'none', fontSize: '13.5px', lineHeight: 1.5, color: '#232220', outline: 'none', resize: 'vertical' }} />
                    <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginTop: 8 }}>
                      <div style={{ display: 'flex', gap: 3, background: '#F4EFE8', borderRadius: 9, padding: 3, flex: 1, maxWidth: 230 }}>
                        <button onClick={() => set({ notePrivate: false })} style={s.notePrivate ? segOff : { ...segBase, color: '#1A6629', background: '#E7F2EA' }}><EyeTiny />Publique</button>
                        <button onClick={() => set({ notePrivate: true })} style={s.notePrivate ? { ...segBase, color: ACCENT, background: '#F9EEF0' } : segOff}><LockTiny />Privée</button>
                      </div>
                      <button
                        disabled={notePolishing || !s.noteDraft.trim()}
                        onClick={async () => {
                          const t = s.noteDraft.trim(); if (!t || notePolishing) return
                          setNotePolishing(true)
                          const r = await polishNote(t)
                          setNotePolishing(false)
                          if (r.text) set({ noteDraft: r.text })
                          else showFlash(false, r.error?.startsWith('ai_not_configured') ? 'IA non configurée — renseignez la clé dans les Paramètres.' : 'Correction indisponible pour le moment — réessayez.')
                        }}
                        title="Corriger l'orthographe et mettre en forme l'annotation (IA)"
                        style={{ display: 'inline-flex', alignItems: 'center', gap: 5, flex: '0 0 auto', border: '1px solid rgba(35,34,32,.15)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '5px 10px', fontSize: '11px', fontWeight: 600, cursor: notePolishing || !s.noteDraft.trim() ? 'default' : 'pointer', fontFamily: 'inherit', opacity: notePolishing || !s.noteDraft.trim() ? .5 : 1 }}>
                        ✨ {notePolishing ? 'Correction…' : 'Corriger'}
                      </button>
                      <span style={{ flex: 1 }} />
                      <button className="crm-cta" onClick={submitNote} style={{ border: 'none', background: '#232220', color: '#fff', borderRadius: 9, padding: '9px 16px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', transition: 'filter .2s' }}>Ajouter</button>
                    </div>
                    <div style={{ fontSize: '11px', color: '#B8B2A8', marginTop: 8, lineHeight: 1.4 }}>Une annotation <b style={{ color: '#1A6629', fontWeight: 600 }}>publique</b> peut figurer dans les rapports partagés ; une <b style={{ color: '#5C5950', fontWeight: 600 }}>privée</b> reste sur la fiche, entre consultants.</div>
                  </div>
                </section>
                {/* RDV de l'étape AFFICHÉE (en cours ou validée en consultation) :
                    planification/replanification — la carte n'existe plus dans la
                    fiche, tout se passe dans ce panneau. */}
                {/* La branche « on prend rendez-vous » propose toujours la carte,
                    même si l'étape n'exige pas de rendez-vous : c'est ce qui a
                    été demandé explicitement. */}
                {/* Un rendez-vous se prend pour la SUITE, jamais pour l'étape
                    où l'on est déjà : on convient d'une rencontre à venir, pas
                    d'une rencontre en cours. Déplacer ou annuler un rendez-vous
                    déjà posé se fait depuis l'écran Rendez-vous. */}
                {/* RDV de l'étape suivante : à planifier ICI, avant de valider —
                    l'e-mail composé à la validation reprend ces informations
                    ({rdv_date}, {rdv_heure}, {rdv_lieu}…). */}
                {!viewingPast && canAdvance && s.stages[csidx + 1] && stageShow('rdvSuivant') && (
                  <section style={{ order: stageStep === 'rdv' ? -1 : 0, borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 22, marginTop: 22 }}>
                    <SectionHead icon={<><rect x="3" y="4" width="18" height="18" rx="2" /><path d="M16 2v4M8 2v4M3 10h18" /></>}>Rendez-vous — {s.stages[csidx + 1].name}</SectionHead>
                    <StageAppointmentCard candidate={cd.name} candidateEmail={cd.email} stage={s.stages[csidx + 1]} locations={settings?.apptLocations ?? []} />
                  </section>
                )}
                <section style={{ order: 6, borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 20, marginTop: 22 }}>
                  {/* Étape passée en consultation : la progression ne bouge pas — pas de
                      validation ni d'arrêt depuis ce panneau, juste lecture & annotation. */}
                  {viewingPast && (
                    <>
                      <div style={{ width: '100%', boxSizing: 'border-box', background: '#E7F2EA', color: '#1A6629', border: '1px solid rgba(26,102,41,.2)', borderRadius: 999, padding: 13, fontSize: '13px', fontWeight: 600, textAlign: 'center' }}>Étape déjà validée — consultation & annotation, la progression du candidat n'est pas modifiée.</div>
                      {/* Renvoi de l'e-mail de CETTE étape : variables re-résolues au clic
                          (RDV replanifié compris), aperçu avant l'envoi. */}
                      <button
                        onClick={() => { void sendStageEmail(cd, vStage!, msidx, { noEmail: `Renseignez l'e-mail de ${cd.name} dans sa fiche pour envoyer ce message.`, noSmtp: 'Connectez l\'e-mail (⚙ dans Messagerie) pour envoyer ce message.' }) }}
                        style={{ width: '100%', marginTop: 10, background: 'none', border: '1px solid rgba(141,29,44,.3)', color: ACCENT, borderRadius: 999, padding: 12, fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 7 }}>
                        <MailSm />Renvoyer l'e-mail de cette étape (aperçu avant envoi)
                      </button>
                    </>
                  )}
                  {/* Branches « on prend rendez-vous » et « on se recontacte » :
                      la validation n'a pas lieu, on le dit noir sur blanc plutôt
                      que de laisser le bouton d'avancement à portée de clic. */}
                  {!viewingPast && !candClosed && (stageStep === 'rdv' || stageStep === 'contact') && (
                    <>
                      <div style={{ width: '100%', boxSizing: 'border-box', background: '#F4EFE8', color: '#8A847C', borderRadius: 999, padding: 13, fontSize: '13px', fontWeight: 600, textAlign: 'center' }}>
                        Étape {msidx + 1} non validée — le candidat reste où il est.
                      </div>
                      {/* La 3e étape du fil restait éteinte : une fois le
                          rendez-vous pris, plus rien ne menait nulle part. Le
                          consultant qui décide finalement d'avancer doit
                          pouvoir le faire ici, sans revenir sur la question. */}
                      {canAdvance && (
                        <button className="crm-cta" onClick={() => { setStageStep('valider'); modalRef.current?.scrollTo({ top: 0, behavior: 'smooth' }) }}
                          style={{ width: '100%', marginTop: 10, background: 'none', border: '1px solid rgba(141,29,44,.3)', color: ACCENT, borderRadius: 999, padding: 12, fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 7 }}>
                          Finalement, valider l'étape {msidx + 1} maintenant<ArrowR />
                        </button>
                      )}
                    </>
                  )}
                  {!viewingPast && canAdvance && stageShow('valider') && <button className="crm-cta" onClick={advanceStage} style={{ width: '100%', background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: 14, fontSize: '14px', fontWeight: 600, cursor: 'pointer', transition: 'filter .2s', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 8 }}>Valider l'étape & passer à la suivante<ArrowR /></button>}
                  {!viewingPast && canClose && stageShow('valider') && <button className="crm-cta" onClick={() => set({ showClosure: true, closureNote: '', closureReason: 'Parcours abouti — boutique ouverte' })} style={{ width: '100%', background: '#1A6629', color: '#fff', border: 'none', borderRadius: 999, padding: 14, fontSize: '14px', fontWeight: 600, cursor: 'pointer', transition: 'filter .2s', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 8 }}><CheckCircle white />Clôturer le parcours</button>}
                  {!viewingPast && !canAdvance && !canClose && advanceHint && stageShow('valider') && <div style={{ width: '100%', boxSizing: 'border-box', background: '#F4EFE8', color: '#8A847C', borderRadius: 999, padding: 13, fontSize: '13px', fontWeight: 600, textAlign: 'center' }}>{advanceHint}</div>}
                  {/* stopHot : on arrive du ✕ d'un rappel — le bouton est mis en
                      évidence quelques secondes, sinon il se perd en bas de la
                      colonne et le geste semble n'avoir rien fait. */}
                  {/* Dans les branches « rendez-vous » et « on se recontacte »,
                      l'arrêt du parcours est déjà proposé sur l'écran de la
                      question : un second bouton rouge ici ne ferait que brouiller
                      la décision qui vient d'être prise. */}
                  {!viewingPast && !cd.closed && !canClose && stageShow('valider') && <button ref={stopBtnRef} onClick={() => set({ showClosure: true, closureNote: '', closureReason: '' })} style={{ width: '100%', marginTop: 10, background: stopHot ? '#FBEEEF' : 'none', border: '1px solid ' + (stopHot ? '#9B2C2C' : 'rgba(155,44,44,.28)'), boxShadow: stopHot ? '0 0 0 4px rgba(155,44,44,.16)' : undefined, color: '#9B2C2C', borderRadius: 999, padding: 11, fontSize: '13px', fontWeight: 600, cursor: 'pointer', transition: 'box-shadow .2s, background .2s' }}>Arrêter le parcours candidat…</button>}
                </section>
              </div>
            </div>
          </div>
        )}

        {/* CLOSURE MODAL */}
        {cd && s.showClosure && (
          <div style={{ position: 'fixed', inset: 0, zIndex: 130, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20 }}>
            <div onClick={() => set({ showClosure: false })} style={{ position: 'absolute', inset: 0, background: 'rgba(35,34,32,.46)', backdropFilter: 'blur(3px)' }} />
            <div style={{ position: 'relative', width: 'min(460px,96vw)', background: '#FCFBF8', borderRadius: 16, boxShadow: '0 24px 60px rgba(28,59,46,.26)', overflow: 'hidden', animation: 'crmUp .25s ease' }}>
              <div style={{ padding: '24px 24px 0' }}>
                <span style={{ width: 44, height: 44, borderRadius: 12, background: '#E7F2EA', display: 'flex', alignItems: 'center', justifyContent: 'center', marginBottom: 14 }}><CheckCircle big /></span>
                {/* Fil du wizard : « pourquoi » puis « prévenir ». Sans e-mail
                    connu, le second temps n'existe pas — on ne l'affiche pas. */}
                {cd.email && (
                  <div style={{ display: 'flex', alignItems: 'center', marginBottom: 14 }}>
                    {([['Pourquoi', closureStep === 'why'], ['Prévenir le candidat', closureStep === 'mail']] as const).map(([lbl, on], i) => (
                      <span key={lbl} style={{ display: 'contents' }}>
                        {i > 0 && <span style={{ flex: 1, height: 1, background: 'rgba(35,34,32,.14)', margin: '0 9px' }} />}
                        <span style={{ display: 'inline-flex', alignItems: 'center', gap: 7, fontSize: '11.5px', fontWeight: 600, whiteSpace: 'nowrap', color: on ? '#232220' : i === 0 ? '#5C5950' : '#B8B2A8' }}>
                          <span style={{ width: 19, height: 19, borderRadius: '50%', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: '10.5px', fontWeight: 700, background: on ? '#9B2C2C' : i === 0 ? '#E7F2EA' : '#E4DFD6', color: on ? '#fff' : i === 0 ? '#1A6629' : '#8A847C' }}>{!on && i === 0 ? '✓' : i + 1}</span>
                          {lbl}
                        </span>
                      </span>
                    ))}
                  </div>
                )}
                <div style={{ fontSize: '21px', fontWeight: 400, letterSpacing: '-.01em', marginBottom: 6 }}>{closureStep === 'mail' ? 'Prévenir le candidat' : canClose ? 'Clôturer le dossier' : 'Arrêter le parcours candidat'}</div>
                <div style={{ fontSize: '13.5px', lineHeight: 1.55, color: '#8A847C', marginBottom: 18 }}>Le parcours de <b style={{ color: '#232220', fontWeight: 600 }}>{cd.name}</b> sera {canClose ? 'clôturé' : 'arrêté'} à l'étape « {mStage!.name} ». Indiquez le motif et, si besoin, une note. L'arrêt est enregistré avec la date et votre nom.</div>
                <div style={{ display: closureStep === 'why' ? undefined : 'none' }}>
                <label style={{ display: 'block', fontSize: '12px', color: '#8A847C', marginBottom: 6 }}>Motif d'arrêt *</label>
                <select className="crm-in" value={s.closureReason} onChange={(e) => set({ closureReason: e.target.value })} style={{ ...drawerInput, fontSize: '13.5px', marginBottom: 14, appearance: 'auto' }}>
                  <option value="">— Choisir un motif —</option>
                  {(settings?.closureReasons?.length ? settings.closureReasons : CLOSURE_REASONS).map((r) => <option key={r} value={r}>{r}</option>)}
                </select>
                {/* Même assistant ✨ que la zone d'annotations : corrige et met en
                    forme la note de clôture avant l'arrêt du parcours. */}
                <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 6 }}>
                  <label style={{ fontSize: '12px', color: '#8A847C' }}>Note de clôture</label>
                  <button
                    disabled={notePolishing || !s.closureNote.trim()}
                    onClick={async () => {
                      const t = s.closureNote.trim(); if (!t || notePolishing) return
                      setNotePolishing(true)
                      const r = await polishNote(t)
                      setNotePolishing(false)
                      if (r.text) set({ closureNote: r.text })
                      else showFlash(false, r.error?.startsWith('ai_not_configured') ? 'IA non configurée — renseignez la clé dans les Paramètres.' : 'Correction indisponible pour le moment — réessayez.')
                    }}
                    title="Corriger l'orthographe et mettre en forme la note (IA)"
                    style={{ display: 'inline-flex', alignItems: 'center', gap: 5, marginLeft: 'auto', flex: '0 0 auto', border: '1px solid rgba(35,34,32,.15)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '4px 10px', fontSize: '11px', fontWeight: 600, cursor: notePolishing || !s.closureNote.trim() ? 'default' : 'pointer', fontFamily: 'inherit', opacity: notePolishing || !s.closureNote.trim() ? .5 : 1 }}>
                    ✨ {notePolishing ? 'Correction…' : 'Corriger'}
                  </button>
                </div>
                <textarea className="crm-in" rows={4} value={s.closureNote} onChange={(e) => set({ closureNote: e.target.value })} placeholder="Ex. : Boutique ouverte le 12/09 — dossier complet. Ou : financement refusé par la banque le 03/07." style={{ ...drawerInput, fontSize: '13.5px', lineHeight: 1.55, resize: 'vertical' }} />
                </div>
                {cd.email && (
                  <div style={{ display: closureStep === 'mail' ? undefined : 'none' }}>
                    <div style={{ fontSize: '12.5px', color: '#8A847C', lineHeight: 1.55, marginBottom: 12 }}>
                      Motif retenu : <b style={{ color: '#232220' }}>{s.closureReason || '—'}</b>. Un candidat qu'on arrête sans le prévenir revient tôt ou tard demander où en est son dossier.
                    </div>
                    <label style={{ display: 'flex', alignItems: 'center', gap: 9, fontSize: '13px', color: '#232220', fontWeight: 500, cursor: 'pointer' }}>
                      <input type="checkbox" checked={stopMail} onChange={(e) => setStopMail(e.target.checked)} style={{ width: 15, height: 15, accentColor: ACCENT }} />
                      Envoyer un e-mail d'information au candidat
                    </label>
                    {stopMail && (
                      <div style={{ marginTop: 10, display: 'flex', flexDirection: 'column', gap: 8 }}>
                        <select className="crm-in" value={stopTpl} onChange={(e) => pickStopTemplate(e.target.value)} style={{ ...drawerInput, fontSize: '13px', appearance: 'auto' }}>
                          <option value="">— Template d'e-mail prédéfini —</option>
                          {closureTemplates.map((t) => <option key={t.name} value={t.name}>{t.name}</option>)}
                        </select>
                        <input className="crm-in" value={stopSubject} onChange={(e) => setStopSubject(e.target.value)} placeholder="Objet de l'e-mail" style={{ ...drawerInput, fontSize: '13px' }} />
                        <textarea className="crm-in" rows={5} value={stopBody} onChange={(e) => setStopBody(e.target.value)} placeholder="Choisissez un template ou rédigez le message…" style={{ ...drawerInput, fontSize: '13px', lineHeight: 1.5, resize: 'vertical' }} />
                        {!settings?.smtpConfigured && <div style={{ fontSize: '11.5px', color: '#9B2C2C' }}>E-mail non connecté : le message sera enregistré en brouillon dans la Messagerie.</div>}
                      </div>
                    )}
                  </div>
                )}
              </div>
              <div style={{ display: 'flex', gap: 10, padding: '18px 24px 22px' }}>
                <button onClick={() => closureStep === 'mail' ? setClosureStep('why') : set({ showClosure: false })} style={{ flex: '0 0 auto', border: '1px solid rgba(35,34,32,.14)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '12px 20px', fontSize: '13.5px', fontWeight: 600, cursor: 'pointer' }}>{closureStep === 'mail' ? '‹ Retour' : 'Annuler'}</button>
                {/* Sans e-mail connu, il n'y a rien à préparer : on confirme
                    directement depuis le premier écran. */}
                {closureStep === 'why' && cd.email
                  ? <button className="crm-cta" onClick={() => { suggestStopTemplate(s.closureReason); setClosureStep('mail') }} disabled={!s.closureReason.trim()} style={{ flex: 1, background: s.closureReason.trim() ? '#232220' : '#C7C1B6', color: '#fff', border: 'none', borderRadius: 999, padding: 12, fontSize: '13.5px', fontWeight: 600, cursor: s.closureReason.trim() ? 'pointer' : 'default' }}>Continuer →</button>
                  : <button className="crm-cta" onClick={confirmClosure} disabled={!s.closureReason.trim()} style={{ flex: 1, background: s.closureReason.trim() ? (canClose ? '#1A6629' : '#9B2C2C') : '#C7C1B6', color: '#fff', border: 'none', borderRadius: 999, padding: 12, fontSize: '13.5px', fontWeight: 600, cursor: s.closureReason.trim() ? 'pointer' : 'default', transition: 'filter .2s' }}>{canClose ? 'Clôturer le dossier' : stopMail ? "Arrêter & envoyer l'e-mail" : "Arrêter sans prévenir"}</button>}
              </div>
            </div>
          </div>
        )}
      </div>

      {retenir && (
        <RetenirCandidat
          candidat={retenir.cand}
          opp={retenir.opp}
          autres={s.candidates.filter((c) => c.name !== retenir.cand.name && memeLieu(c, retenir.opp))}
          reasons={settings?.closureReasons?.length ? settings.closureReasons : CLOSURE_REASONS}
          user={user?.name || user?.email || ''}
          onClose={() => setRetenir(null)}
          onCloturer={(names, reason) => {
            const by = user?.name || user?.email || ''
            const set_ = new Set(names)
            set((st) => ({ candidates: st.candidates.map((c) => (set_.has(c.name)
              ? { ...c, closed: true, closureReason: reason, closureNote: `Emplacement « ${oppName(retenir.opp)} » attribué à ${retenir.cand.name}.`, closedDate: today(), closedStageIdx: clamp(c.stageIdx, N), closedBy: by, waiting: false }
              : c)) }))
          }}
          onDone={() => {
            // Le rattachement vit aussi dans l'état du navigateur : write_state
            // enverrait `oppId: null` et effacerait ce que le serveur vient d'écrire.
            set((st) => ({ candidates: st.candidates.map((c) => (c.name === retenir.cand.name ? { ...c, oppId: retenir.opp.id } : c)) }))
            listOpportunities().then((o) => set({ opportunities: o }))
          }}
          onFlash={showFlash}
        />
      )}
      {groupe && (
        <EcrireGroupe destinataires={groupe.fiches} titre={groupe.titre} settings={settings} user={user?.name ?? ''}
          onClose={() => setGroupe(null)} onFlash={showFlash} />
      )}

      {/* PRINT DOSSIER */}
      <div className="crm-print" style={{ fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: '#232220' }}>
        {cd && (printSuivi
          ? <PrintSuivi cd={cd} stages={s.stages} csidx={csidx} msgs={candMsgs} appt={nextAppointment(candAppts)} annexes={annexDocs} printedBy={user?.name || ''} />
          : <PrintDossier cd={cd} stages={s.stages} csidx={csidx} candClosed={candClosed} />)}
      </div>

      {/* TOAST */}
      {stagePreview && (
        /* Au-dessus de la fiche candidat (240) : l'aperçu s'ouvre depuis elle
           — validation d'étape, encodage — et passait derrière, invisible. */
        <div style={{ position: 'fixed', inset: 0, zIndex: 260, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16 }}>
          <div onClick={dismissStagePreview} style={{ position: 'absolute', inset: 0, background: 'rgba(35,34,32,.5)', backdropFilter: 'blur(3px)' }} />
          <div style={{ position: 'relative', width: 'min(640px, 96vw)', maxHeight: '90vh', overflowY: 'auto', background: '#fff', borderRadius: 16, padding: '24px 24px 20px', boxShadow: '0 20px 60px rgba(20,19,18,.3)' }}>
            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, marginBottom: 6 }}>
              <div style={{ fontSize: '10.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600 }}>Aperçu · e-mail de l'étape « {stagePreview.stage.name} »</div>
              {settings?.mailHtml !== false && (
                <div style={{ display: 'inline-flex', gap: 4 }}>
                  {(['render', 'text'] as const).map((m) => (
                    <button key={m} onClick={() => setStagePreviewMode(m)} style={{ border: '1px solid ' + (stagePreviewMode === m ? ACCENT : 'rgba(35,34,32,.18)'), background: stagePreviewMode === m ? ACCENT : '#fff', color: stagePreviewMode === m ? '#fff' : '#8A847C', borderRadius: 999, padding: '3px 10px', fontSize: '11px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>{m === 'render' ? 'Rendu' : 'Texte'}</button>
                  ))}
                </div>
              )}
            </div>
            <div style={{ fontSize: '13px', color: '#8A847C', marginBottom: 14 }}>À&nbsp;: <b style={{ color: '#232220' }}>{stagePreview.c.name}</b> &lt;{stagePreview.c.email}&gt;</div>
            {/* Données manquantes : ce que le modèle réclame et que le dossier
                n'a pas. Le candidat lirait « votre rendez-vous du  à  » — on le
                dit ici, où c'est encore réparable. */}
            {(() => {
              const m = stagePreview.manques
              if (!m || (!m.vides.length && !m.brutes.length && !m.rdvPasse && !m.questionnaireAbsent)) return null
              const nom = (k: string) => STAGE_VARS.find((v) => v.key === k)?.desc ?? k
              const rdv = m.vides.filter((k) => k.startsWith('rdv_'))
              const autres = m.vides.filter((k) => !k.startsWith('rdv_'))
              return (
                <div style={{ background: '#FBF1F2', border: '1px solid rgba(141,29,44,.22)', borderRadius: 12, padding: '13px 15px', marginBottom: 14 }}>
                  <div style={{ fontSize: '12.5px', fontWeight: 700, color: ACCENT, marginBottom: 7 }}>⚠ Cet e-mail part avec des trous</div>
                  <ul style={{ margin: 0, paddingLeft: 18, fontSize: '12.5px', lineHeight: 1.65, color: '#3A3833' }}>
                    {rdv.length > 0 && (
                      <li><b>Aucun rendez-vous planifié</b> pour {firstName(stagePreview.c.name)} : {rdv.map(nom).join(', ').toLowerCase()} {rdv.length > 1 ? 'partiront vides' : 'partira vide'}. Fermez cette fenêtre, posez le rendez-vous dans sa fiche, puis renvoyez l'e-mail (↻).</li>
                    )}
                    {autres.length > 0 && (
                      <li><b>Sans valeur</b> : {autres.map((k) => `${nom(k)} {${k}}`).join(' · ')}. À compléter dans la fiche du candidat ou dans Paramètres.</li>
                    )}
                    {/* Deux causes très différentes derrière une variable non
                        remplacée : une faute de frappe, ou une option non
                        cochée sur l'étape. Le remède n'est pas le même. */}
                    {m.brutes.filter((k) => STAGE_VARS.some((v) => v.key === k)).length > 0 && (
                      <li><b>Non activées sur cette étape</b> : {m.brutes.filter((k) => STAGE_VARS.some((v) => v.key === k)).map((k) => `{${k}}`).join(' ')} — elles partiront telles quelles. Activez l'option correspondante sur l'étape (lien de connexion directe, questionnaire…) ou retirez-les du modèle.</li>
                    )}
                    {m.brutes.filter((k) => !STAGE_VARS.some((v) => v.key === k)).length > 0 && (
                      <li><b>Variables inconnues</b> : {m.brutes.filter((k) => !STAGE_VARS.some((v) => v.key === k)).map((k) => `{${k}}`).join(' ')} — sans doute une faute de frappe ; elles partiront accolades comprises. Corrigez le modèle dans Paramètres → Étapes du parcours.</li>
                    )}
                    {m.rdvPasse && (
                      <li><b>Le rendez-vous cité est passé</b> ({m.rdvPasse}) : l'e-mail convoquerait le candidat à une date révolue.</li>
                    )}
                    {m.questionnaireAbsent && (
                      <li><b>Le lien du questionnaire n'est pas dans le message</b> — le candidat n'a aucun moyen d'y accéder. Placez {'{formulaire}'} dans le modèle, ou recochez « Bouton vers le questionnaire » sur l'étape (Paramètres → Étapes du parcours).</li>
                    )}
                  </ul>
                </div>
              )
            })()}
            <div style={{ border: '1px solid rgba(35,34,32,.12)', borderRadius: 12, overflow: 'hidden' }}>
              <div style={{ padding: '11px 14px', background: '#F9F8F5', borderBottom: '1px solid rgba(35,34,32,.1)', fontSize: '14px', fontWeight: 600, color: '#232220' }}>{stagePreview.subject || <span style={{ color: '#B8B2A8' }}>(sans objet)</span>}</div>
              {settings?.mailHtml !== false && stagePreviewMode === 'render'
                ? <iframe title="aperçu-email" srcDoc={applyMailLayout(settings?.mailLayout, textToEmailHtml(stagePreview.body))} sandbox="" style={{ width: '100%', height: '46vh', border: 'none', background: '#fff', display: 'block' }} />
                : <div style={{ padding: '14px', fontSize: '13.5px', lineHeight: 1.6, color: '#3A3833', whiteSpace: 'pre-wrap', maxHeight: '46vh', overflowY: 'auto' }}>{stagePreview.body}</div>}
            </div>
            {/* On ne se contente plus de signaler : on répare ici. Chaque trou
                remplissable ouvre son champ, la valeur part dans la table où
                elle vit vraiment (rendez-vous, fiche, réglages), et l'e-mail
                est recomposé. Quitter l'aperçu pour aller saisir ailleurs, ça
                ne se fait pas — on envoie troué à la place. */}
            {(() => {
              const m = stagePreview.manques
              if (!m?.vides.length) return null
              const p = stagePreview
              const rdvManquant = m.vides.some((k) => REMEDES[k]?.ou === 'rdv')
              const champs = m.vides
                .map((k) => ({ k, r: REMEDES[k] }))
                .filter((x): x is { k: string; r: Extract<Remede, { ou: 'candidat' | 'reglage' }> } => x.r?.ou === 'candidat' || x.r?.ou === 'reglage')
              const parLieu = m.vides.filter((k) => REMEDES[k]?.ou === 'lieu')
              if (!rdvManquant && !champs.length && !parLieu.length) return null
              const v = (k: string) => complet[k] ?? ''
              const maj = (k: string, val: string) => setComplet((o) => ({ ...o, [k]: val }))
              const pretRdv = !rdvManquant || (!!v('_quand') && !!v('_type'))
              const pretChamps = champs.every((c) => v(c.k).trim() !== '')
              return (
                <div style={{ background: '#F4FAF5', border: '1px solid rgba(26,102,41,.24)', borderRadius: 12, padding: '13px 15px', marginBottom: 14 }}>
                  <div style={{ fontSize: '12.5px', fontWeight: 700, color: '#1A6629', marginBottom: 9 }}>✎ Compléter maintenant</div>
                  {rdvManquant && (
                    <div style={{ marginBottom: 11 }}>
                      <div style={{ fontSize: '11.5px', color: '#5C5950', marginBottom: 6 }}>Le rendez-vous que l'e-mail annonce — il sera enregistré dans l'agenda du candidat.</div>
                      <div style={{ display: 'flex', gap: 7, flexWrap: 'wrap' }}>
                        <input type="datetime-local" value={v('_quand')} onChange={(e) => maj('_quand', e.target.value)}
                          style={{ flex: '1 1 190px', boxSizing: 'border-box', fontFamily: 'inherit', fontSize: '13px', border: '1px solid rgba(35,34,32,.16)', borderRadius: 8, padding: '8px 10px' }} />
                        <select value={v('_type')} onChange={(e) => maj('_type', e.target.value)}
                          style={{ flex: '0 0 auto', fontFamily: 'inherit', fontSize: '13px', border: '1px solid rgba(35,34,32,.16)', borderRadius: 8, padding: '8px 10px', appearance: 'auto', cursor: 'pointer' }}>
                          <option value="">Type…</option>
                          {APPT_TYPES.map((t) => <option key={t.value} value={t.value}>{t.icon} {t.label}</option>)}
                        </select>
                        <input value={v('_lieu')} onChange={(e) => maj('_lieu', e.target.value)} placeholder="Lieu (ou lien visio)"
                          style={{ flex: '1 1 170px', boxSizing: 'border-box', fontFamily: 'inherit', fontSize: '13px', border: '1px solid rgba(35,34,32,.16)', borderRadius: 8, padding: '8px 10px' }} />
                      </div>
                    </div>
                  )}
                  {champs.map(({ k, r }) => (
                    <div key={k} style={{ marginBottom: 9 }}>
                      <label style={{ display: 'block', fontSize: '11.5px', color: '#5C5950', marginBottom: 4 }}>
                        {r.label} <span style={{ color: '#B8B2A8', fontFamily: 'ui-monospace,monospace' }}>{`{${k}}`}</span>
                        <span style={{ color: '#8A847C' }}> — {r.ou === 'candidat' ? 'enregistré sur la fiche du candidat' : 'enregistré dans Paramètres → Contacts'}</span>
                      </label>
                      <input type={r.type ?? 'text'} value={v(k)} onChange={(e) => maj(k, e.target.value)}
                        style={{ width: '100%', boxSizing: 'border-box', fontFamily: 'inherit', fontSize: '13px', border: '1px solid rgba(35,34,32,.16)', borderRadius: 8, padding: '8px 10px' }} />
                    </div>
                  ))}
                  {parLieu.length > 0 && (
                    <div style={{ fontSize: '11.5px', color: '#8A6215', lineHeight: 1.5, marginBottom: 9 }}>
                      {parLieu.map((k) => `{${k}}`).join(' ')} dépendent du <b>lieu</b> du rendez-vous : ils se renseignent une fois pour toutes dans <b>Paramètres → Lieux de rendez-vous</b>, pas ici — sinon la même valeur partirait pour tous les sites.
                    </div>
                  )}
                  {(rdvManquant || champs.length > 0) && (
                    <button disabled={completBusy || !pretRdv || !pretChamps}
                      onClick={async () => {
                        setCompletBusy(true)
                        try {
                          if (rdvManquant) {
                            const debut = v('_quand').replace('T', ' ') + ':00'
                            const id = await saveAppointment(null, {
                              prospect: p.c.name, title: `Rendez-vous · ${p.stage.name}`,
                              startsAt: debut, location: v('_lieu') || null,
                              apptType: v('_type') as ApptType,
                            })
                            if (id == null) { showFlash(false, `Le rendez-vous de ${p.c.name} n'a pas pu être enregistré — rien n'a été modifié.`); setCompletBusy(false); return }
                            listAppointments(p.c.name).then((r) => setCandAppts(r.appointments))
                          }
                          const surFiche = champs.filter((c) => c.r.ou === 'candidat')
                          if (surFiche.length) {
                            // `set` déclenche l'enregistrement du state complet
                            // — la fiche du candidat part en base avec.
                            set((st) => ({ candidates: st.candidates.map((x) => x.name === p.c.name
                              ? surFiche.reduce((acc, c) => ({ ...acc, [(c.r as Extract<Remede, { ou: 'candidat' }>).champ]: v(c.k) }), { ...x })
                              : x) }))
                          }
                          const enReglages = champs.filter((c) => c.r.ou === 'reglage')
                          if (enReglages.length) {
                            const patch: Record<string, string> = {}
                            for (const c of enReglages) patch[(c.r as Extract<Remede, { ou: 'reglage' }>).cle] = v(c.k)
                            const maj = await saveSettings(patch)
                            if (maj) setSettings(maj)
                            else { showFlash(false, "Les réglages n'ont pas pu être enregistrés — rien n'a été modifié."); setCompletBusy(false); return }
                          }
                          setCompletBusy(false)
                          setStagePreview(null)
                          showFlash(true, 'Données enregistrées — l\'e-mail est recomposé avec.')
                          // Recomposer : c'est le seul moyen d'être sûr que
                          // l'e-mail porte VRAIMENT les valeurs qu'on vient
                          // d'écrire, plutôt que de les recoller à la main ici.
                          const cFrais = s.candidates.find((x) => x.name === p.c.name) ?? p.c
                          setTimeout(() => { void sendStageEmail({ ...cFrais, ...(surFiche.length ? surFiche.reduce((acc, c) => ({ ...acc, [(c.r as Extract<Remede, { ou: 'candidat' }>).champ]: v(c.k) }), {}) : {}) } as Candidate, p.stage, p.stageIdx, { origine: p.origine }) }, 350)
                        } catch { setCompletBusy(false); showFlash(false, 'Enregistrement impossible — réessayez.') }
                      }}
                      style={{ border: 'none', background: (!pretRdv || !pretChamps || completBusy) ? '#C7C1B6' : '#1A6629', color: '#fff', borderRadius: 999, padding: '9px 18px', fontSize: '13px', fontWeight: 700, cursor: (!pretRdv || !pretChamps || completBusy) ? 'default' : 'pointer', fontFamily: 'inherit' }}>
                      {completBusy ? 'Enregistrement…' : 'Enregistrer et compléter l\'e-mail'}
                    </button>
                  )}
                </div>
              )
            })()}
            {/* Les liens que le message emporte, en clair et hors de l'aperçu :
                le rendu HTML les cache derrière un bouton, et ils tombent
                souvent sous la ligne de flottaison. C'est ici qu'on vérifie
                QUEL questionnaire part, avant de l'envoyer. */}
            {stagePreview.liens && stagePreview.liens.length > 0 && (
              <div style={{ marginTop: 12, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '11px 14px' }}>
                <div style={{ fontSize: '10.5px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 8 }}>Liens de ce message</div>
                <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
                  {stagePreview.liens.map((l, i) => (
                    <div key={i}>
                      <div style={{ display: 'flex', alignItems: 'baseline', gap: 8, flexWrap: 'wrap' }}>
                        {/* La même couleur que le bouton dans l'e-mail : la
                            liste et le message se lisent ensemble, sans avoir
                            à les comparer de mémoire. */}
                        <span title="Couleur du bouton dans l'e-mail" style={{ width: 9, height: 9, borderRadius: '50%', background: mailLinkColors(l.url).bg, flex: '0 0 auto', alignSelf: 'center' }} />
                        <span style={{ fontSize: '12.5px', fontWeight: 600, color: '#232220' }}>{l.label}</span>
                        {/* D'où sort ce bouton : une case de l'étape, ou une
                            adresse écrite dans le modèle. C'est la question
                            qu'on se pose en voyant un lien qu'on n'a pas
                            demandé. */}
                        <span style={{ fontSize: '10.5px', fontWeight: 600, color: l.origine === 'écrit dans le modèle' ? '#8A6215' : l.origine === 'PAS dans le message' ? ACCENT : '#5C5950', background: l.origine === 'écrit dans le modèle' ? '#FBF3E3' : l.origine === 'PAS dans le message' ? '#FBF1F2' : '#F1ECE4', borderRadius: 999, padding: '2px 8px' }}>{l.origine}</span>
                      </div>
                      <a href={l.url} target="_blank" rel="noreferrer" style={{ fontSize: '11.5px', color: ACCENT, wordBreak: 'break-all', lineHeight: 1.45, fontFamily: 'ui-monospace,Menlo,monospace' }}>{l.url}</a>
                    </div>
                  ))}
                </div>
                <div style={{ fontSize: '11px', color: '#B8B2A8', marginTop: 8, lineHeight: 1.5 }}>Cliquez pour l'ouvrir — c'est exactement l'adresse que le candidat recevra. « Écrit dans le modèle » = une adresse tapée dans le corps du message : elle devient un bouton, et aucune case de l'étape ne la commande.</div>
              </div>
            )}
            {/* Ce que l'e-mail emporte vraiment. Le pied l'annonçait en une
                phrase depuis toujours, sans jamais rien montrer : on ne savait
                ni combien, ni lesquelles, ni si le candidat avait le bon
                document. */}
            {(() => {
              const a = previewAnnexes
              const ko = (n: number) => n >= 1024 * 1024 ? (n / 1024 / 1024).toFixed(1).replace('.', ',') + ' Mo' : Math.max(1, Math.round(n / 1024)) + ' Ko'
              const source = (o: MailAttachment['origine']) => o === 'candidat' ? 'document du candidat' : o === 'etape' ? "annexe de l'étape" : 'étape suivante'
              return (
                <div style={{ marginTop: 12, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '11px 14px' }}>
                  <div style={{ fontSize: '10.5px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 8 }}>
                    Pièces jointes{a ? ` (${a.items.length})${a.items.length ? ' · ' + ko(a.total) : ''}` : ''}
                  </div>
                  {!a && <div style={{ fontSize: '12px', color: '#B8B2A8' }}>Calcul en cours…</div>}
                  {a && a.items.length === 0 && (
                    <div style={{ fontSize: '12.5px', color: '#5C5950', lineHeight: 1.5 }}>Aucune. Réglez ce qui doit partir dans <b>Paramètres → Étapes du parcours → Pièces jointes</b>.</div>
                  )}
                  {a && a.items.length > 0 && (
                    <div style={{ display: 'flex', flexDirection: 'column', gap: 7 }}>
                      {a.items.map((f, i) => (
                        <div key={i} style={{ display: 'flex', alignItems: 'baseline', gap: 8, flexWrap: 'wrap' }}>
                          <span style={{ fontSize: '12.5px', fontWeight: 600, color: '#232220', wordBreak: 'break-word' }}>📄 {f.name}</span>
                          <span style={{ fontSize: '11px', color: '#8A847C' }}>{ko(f.size)}</span>
                          <span style={{ fontSize: '10.5px', fontWeight: 600, color: '#5C5950', background: '#F1ECE4', borderRadius: 999, padding: '2px 8px' }}>{source(f.origine)}</span>
                        </div>
                      ))}
                    </div>
                  )}
                  {a && a.total > a.limit && (
                    <div style={{ fontSize: '12px', color: ACCENT, fontWeight: 600, lineHeight: 1.5, marginTop: 8 }}>
                      ⚠ {ko(a.total)} au total, au-delà de la limite de {ko(a.limit)} : les pièces en trop seront écartées à l'envoi, sans avertissement du serveur de messagerie.
                    </div>
                  )}
                </div>
              )
            })()}
            <div style={{ fontSize: '11.5px', color: '#B8B2A8', margin: '10px 2px 0' }}>Les annexes PDF de l'étape (et les PDF de préparation de l'étape suivante) sont jointes automatiquement. {stagePreview.origine === 'encodage' ? "Le dossier est créé : fermer cette fenêtre ne le supprime pas, cela renonce seulement à l'e-mail." : "L'étape est déjà validée : fermer cette fenêtre ne l'annule pas, cela renonce seulement à l'e-mail."}</div>
            <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 10, marginTop: 18 }}>
              {/* L'étape a déjà été validée : « Annuler » laissait croire au contraire. */}
              <button onClick={dismissStagePreview} style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '11px 20px', fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>Passer sans e-mail</button>
              {/* Un trou RÉPARABLE ICI bloque l'envoi : le bloc « Compléter »
                  est juste au-dessus, il n'y a aucune raison d'envoyer troué.
                  Les autres — faute de frappe dans le modèle, option non
                  cochée sur l'étape — ne se réparent pas depuis cette fenêtre :
                  on nomme, et on laisse décider. */}
              {(() => {
                const m = stagePreview.manques
                const reparable = (m?.vides ?? []).some((k) => {
                  const r = REMEDES[k]
                  return r?.ou === 'rdv' || r?.ou === 'candidat' || r?.ou === 'reglage'
                })
                const troue = !!m && (m.vides.length > 0 || m.brutes.length > 0 || !!m.rdvPasse || !!m.questionnaireAbsent)
                if (reparable) {
                  return (
                    <button disabled title="Complétez les données manquantes ci-dessus — elles seront enregistrées, puis l'e-mail sera recomposé."
                      style={{ border: 'none', background: '#C7C1B6', color: '#fff', borderRadius: 999, padding: '11px 22px', fontSize: '13.5px', fontWeight: 600, cursor: 'default', fontFamily: 'inherit', display: 'inline-flex', alignItems: 'center', gap: 8 }}>
                      <Paperclip />Complétez d'abord
                    </button>
                  )
                }
                return (
                  <button onClick={confirmSendStageEmail} style={{ border: 'none', background: ACCENT, color: '#fff', borderRadius: 999, padding: '11px 22px', fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', display: 'inline-flex', alignItems: 'center', gap: 8 }}>
                    <Paperclip />{troue ? 'Envoyer quand même' : "Envoyer l'e-mail"}
                  </button>
                )
              })()}
            </div>
          </div>
        </div>
      )}
      {/* Réponses d'un formulaire — ouverte d'un clic sur une pastille verte. */}
      {answersView && (
        <div style={{ position: 'fixed', inset: 0, zIndex: 230, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16 }}>
          <div onClick={() => setAnswersView(null)} style={{ position: 'absolute', inset: 0, background: 'rgba(35,34,32,.5)', backdropFilter: 'blur(3px)' }} />
          {/* Rendue hors du conteneur .crm-app : la police et la couleur doivent
              être redéclarées ici, comme sur les autres modales flottantes. */}
          <div style={{ position: 'relative', width: 'min(520px, 96vw)', maxHeight: '86vh', overflowY: 'auto', background: '#FCFBF8', borderRadius: 16, padding: '22px 24px 20px', boxShadow: '0 24px 60px rgba(28,59,46,.28)', animation: 'crmUp .22s ease', fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: '#232220', WebkitFontSmoothing: 'antialiased' }}>
            <button onClick={() => setAnswersView(null)} aria-label="Fermer" style={{ position: 'absolute', top: 12, right: 14, ...closeBtn }}><Close /></button>
            <div style={{ fontSize: '10.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 5 }}>Réponses · {answersView.cand}</div>
            <div style={{ fontSize: '18px', fontWeight: 400, letterSpacing: '-.01em' }}>{answersView.set.formName}</div>
            <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 3, marginBottom: 16 }}>Reçues le {frDateTime(answersView.set.submittedAt)}</div>
            <div style={{ display: 'flex', flexDirection: 'column', gap: 11 }}>
              {answersView.set.answers.map((a, i) => {
                const action = actionAgenda(answersView.cand, a)
                return (
                  <div key={i} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 10, padding: '10px 13px', ...(action ? { borderColor: 'rgba(141,29,44,.28)', background: '#FDFBFA' } : {}) }}>
                    <div style={{ fontSize: '11.5px', color: '#8A847C', marginBottom: 3 }}>{a.label}</div>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap' }}>
                      <div style={{ fontSize: '13.5px', color: '#232220', lineHeight: 1.55, whiteSpace: 'pre-wrap', flex: 1, minWidth: 150 }}>
                        {a.value.trim() !== '' ? a.value : <span style={{ color: '#B8B2A8' }}>— sans réponse —</span>}
                      </div>
                      {action}
                    </div>
                  </div>
                )
              })}
            </div>
          </div>
        </div>
      )}
      {/* Saisie d'un questionnaire par le consultant, à la place du candidat. */}
      {formFill && (
        <FormFillModal
          form={formFill.form} candName={formFill.cand} email={formFill.email}
          onClose={() => setFormFill(null)}
          onSaved={async (r) => {
            setFormFill(null)
            // La réponse vaut « répondu » partout : fiche, pastilles, blocages.
            const [ans, all] = await Promise.all([listFormAnswers(formFill.email), listAnsweredForms()])
            setCandFormAnswers(ans)
            setAnsweredForms(all)
            // Questionnaire pondéré : on annonce le score, et le classement
            // seulement s'il a réellement été posé (candidat non encore classé).
            const score = r.tier
              ? ` · score ${r.score}${r.applied ? ` → priorité ${r.tier}` : ` (priorité déjà fixée, palier suggéré ${r.tier})`}`
              : ''
            showFlash(true, `Réponses enregistrées pour ${formFill.cand} — le micro-module est validé.${score}`)
            // Le classement est posé côté serveur : on relit, mais jamais
            // par-dessus une saisie en cours (le conflit de révision, lui,
            // reste là pour le cas où une modale est ouverte).
            if (r.applied && !editingRef.current) applyIfChanged(await getState())
          }}
        />
      )}
      {guideOpen && <GuideCenter onClose={() => setGuideOpen(false)} onGo={(view) => set({ view: view as View, openIdx: null, openCand: null })} />}
      {/* Note rapide (mobile) : bouton flottant + formulaire. Masqué en Messagerie
          (le composeur « Note interne » y est déjà, et le bouton couvrait ses champs). */}
      {s.view !== 'messagerie' && (
        <button className="crm-fab" onClick={() => setQuickNote(true)} aria-label="Note rapide" title="Note rapide"
          style={{ position: 'fixed', right: 18, bottom: 20, zIndex: 150, width: 54, height: 54, borderRadius: '50%', border: 'none', background: ACCENT, color: '#fff', boxShadow: '0 8px 24px rgba(141,29,44,.4)', cursor: 'pointer', display: 'none', alignItems: 'center', justifyContent: 'center' }}>
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M12 20h9" /><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z" /></svg>
        </button>
      )}
      {quickNote && (
        <QuickNoteModal
          candidates={s.candidates}
          locations={settings?.apptLocations ?? []}
          defaultProspect={s.openCand != null ? s.candidates[s.openCand]?.name ?? '' : ''}
          onClose={() => setQuickNote(false)}
          onSaved={(msg) => { setQuickNote(false); showFlash(true, msg) }}
        />
      )}
      {/* Écrire au candidat — la décision (à qui · quel message) se prend ici ;
          la relecture reste confiée aux aperçus déjà éprouvés. */}
      <Compose open={compose !== null} initial={compose || null}
        candidates={s.candidates} stages={s.stages} reminders={reminders}
        onClose={() => setCompose(null)} onFlash={showFlash}
        onPick={(c: ComposeChoice) => {
          setCompose(null)
          const idx = s.candidates.findIndex((x) => x.name === c.candidate)
          const cc = idx >= 0 ? s.candidates[idx] : null
          if (c.kind === 'stage') {
            if (!cc) return
            const si = clamp(cc.stageIdx, N)
            void sendStageEmail(cc, s.stages[si], si, {
              noEmail: `Renseignez l'e-mail de ${cc.name} dans sa fiche pour lui écrire.`,
              noSmtp: "Connectez l'e-mail (⚙ dans Messagerie) pour envoyer ce message.",
            })
            return
          }
          // Documents : le panneau d'étape porte la visionneuse et les actions
          // (⬇ 🖨 ✉ ✍). On y emmène, plutôt que d'en faire une copie ici.
          if (idx >= 0) ouvrirParcours(idx)
        }} />

      {/* Barre de commande — Ctrl/⌘ + K. Montée au plus haut niveau : elle doit
          s'ouvrir depuis n'importe quel écran, y compris par-dessus une modale. */}
      <CommandBar open={cmdOpen} onClose={() => setCmdOpen(false)}
        candidates={s.candidates} stages={s.stages} reminders={reminders}
        onRun={(c: Command) => {
          const idx = c.candidate ? s.candidates.findIndex((x) => x.name === c.candidate) : -1
          switch (c.kind) {
            case 'fiche': if (idx >= 0) ouvrirParcours(idx); break
            // « Ouvrir l'étape » saute la question du wizard : la décision de
            // venir ici a déjà été prise dans la barre.
            case 'etape': if (idx >= 0) ouvrirParcours(idx); break
            case 'compose': if (c.candidate) setCompose(c.candidate); break
            case 'stop': if (c.candidate) openCandidateStop(c.candidate); break
            case 'rendezvous': if (c.candidate) { setApptFocus(c.candidate); set({ view: 'rendezvous', openIdx: null, openCand: null }) } break
            case 'reminderDone': {
              const end = new Date(); end.setHours(23, 59, 59, 999)
              const r = reminders.find((x) => x.candidate === c.candidate && new Date(x.dueAt.replace(' ', 'T')).getTime() <= end.getTime())
              if (r) onReminderDone(r.id)
              break
            }
            case 'goto-accueil': set({ view: 'accueil', openIdx: null, openCand: null }); break
            case 'goto-parcours': set({ view: 'parcours', openIdx: null, openCand: null }); break
            case 'goto-rendezvous': set({ view: 'rendezvous', openIdx: null, openCand: null }); break
            case 'goto-messagerie': set({ view: 'messagerie', openIdx: null, openCand: null }); break
            case 'goto-locations': set({ view: 'locations', openIdx: null, openCand: null }); break
            case 'goto-analyse': set({ view: 'analyse', openIdx: null, openCand: null }); break
          }
        }} />

      {/* La fiche candidat — le seul endroit où l'on regarde ET où l'on agit.
          Elle remplace la modale du parcours : deux objets qui répondaient à la
          même question, c'était un de trop. */}
      {wizCand != null && s.candidates[wizCand] && (() => {
        const w = s.candidates[wizCand]
        const wIci = clamp(w.stageIdx, N)
        // L'étape que la fiche MONTRE : celle en cours, ou une étape passée
        // qu'on consulte en cliquant sa pastille sur le rail. Tout ce que les
        // onglets affichent en découle — sinon la consultation mentirait, en
        // montrant les pièces de l'étape en cours sous le nom d'une autre.
        const wi = ficheVue != null && ficheVue < wIci ? ficheVue : wIci
        const wst = s.stages[wi]
        return (
          <FicheCandidat
            c={w}
            retenir={(() => {
              const o = oppDe(w)
              if (!o || w.closed) return null
              const deja = !!o.assignedCandidateId && o.assignedName === w.name
              // Attribué à quelqu'un d'autre : rien à proposer ici (Libérer se fait dans Emplacements).
              if (o.assignedCandidateId && !deja) return null
              return { lieu: oppName(o), deja, onRetenir: () => setRetenir({ cand: w, opp: o }) }
            })()}
            stages={s.stages}
            phases={phases}
            immersionCount={candImmersions.length}
            agendaAction={(r) => actionAgenda(w.name, r)}
            immersion={(
              <ImmersionTab
                candidate={w.name}
                days={candImmersions}
                emplacements={s.opportunities.filter((o) => !o.archived).map((o) => ({ id: o.id, label: oppName(o) }))}
                onDays={setCandImmersions}
                onFlash={showFlash}
              />
            )}
            busy={callBusy}
            fil={timelineItems(candMsgs, candAppts, w.notes, s.stages, wi)}
            // Les pièces attendues à l'étape EN COURS : celles des autres
            // étapes ne se travaillent pas maintenant.
            docs={(wst?.docs ?? []).map((d) => {
              const ds = w.docState[wi + '|' + d.name]
              return { nom: d.name, requis: !!d.required, recu: !!(ds && ds.received) }
            })}
            /* Les questionnaires de l'étape : ceux auxquels il a répondu (avec
               leurs réponses) ET ceux encore attendus, qu'on peut remplir avec
               lui au téléphone. Les deux vivaient dans deux écrans séparés. */
            forms={(() => {
              const repondus = candFormAnswers.map((a) => ({
                nom: a.formName,
                quand: frDateTime(a.submittedAt),
                reponses: a.answers.length,
                detail: a.answers.map((r) => ({ label: r.label, value: r.value, ftype: r.ftype })),
                formId: a.formId,
              }))
              const dejaLa = new Set(repondus.map((r) => r.formId))
              const attendus = stageModules
                .filter((sm) => sm.stageIdx === wi && sm.enabled && sm.moduleKey === 'questionnaire')
                .map((sm) => ({ sm, fid: Number((sm.config as { formId?: number } | null)?.formId ?? 0) }))
                .filter(({ fid }) => fid > 0 && !dejaLa.has(fid))
                .map(({ sm, fid }) => ({ nom: sm.title || `Questionnaire #${fid}`, attendu: true, formId: fid }))
              return [...attendus, ...repondus]
            })()}
            onRemplir={async (fid) => {
              if (!w.email) { showFlash(false, `Renseignez l'e-mail de ${w.name} dans sa fiche pour saisir ses réponses.`); return }
              const f = (await listForms(true)).find((x) => x.id === fid)
              if (!f) { showFlash(false, 'Questionnaire introuvable — vérifiez Paramètres → Formulaires.'); return }
              setFormFill({ form: f, email: w.email, cand: w.name })
            }}
            onRenvoyer={() => { if (wst) void sendStageEmail(w, wst, wi, { noEmail: `Renseignez l'e-mail de ${w.name} pour lui renvoyer ce message.` }) }}
            /* Les modèles reliés à cette étape — générer un DIP ou une
               convention est quotidien, ça n'a pas à vivre dans un autre écran. */
            modeles={wst ? templates
              .filter((t) => t.active !== false && tplStageLinks(t).some((l) => l.stageLabel === wst.name))
              .map((t) => ({ id: t.id, nom: t.name, auto: tplStageLinks(t).some((l) => l.stageLabel === wst.name && l.trigger === 'entree_etape') }))
              : []}
            onGenerer={(id, signer) => {
              const t = templates.find((x) => x.id === id)
              if (t && wst) void genStageDoc(w, wst.name, t, signer)
            }}
            rappel={(() => {
              const r = prochainRappel.get(w.name)
              if (!r) return null
              return { quand: dueLabel(r.dueAt), motif: r.reason, retard: new Date(r.dueAt.replace(' ', 'T')).getTime() < Date.now() }
            })()}
            /* Traiter l'appel : on consigne CE QUI S'EST PASSÉ dans le fil,
               on referme le rappel, et on pose le suivant. Les trois gestes
               allaient de pair et n'en formaient aucun. */
            onRappelTraite={async (issue, quand) => {
              const r = prochainRappel.get(w.name)
              const texte = issue === 'repondu' ? 'Appel — le candidat a répondu.'
                : issue === 'attente' ? "Appel passé — en attente de sa réponse."
                : 'Appel — pas de réponse.'
              await sendMessage({
                prospect: w.name, direction: 'entrant', channel: 'note',
                subject: texte, body: texte, tags: ['Appel'],
              })
              listMessages({ prospect: w.name }).then((x) => setCandMsgs(x.messages))
              if (r) onReminderDone(r.id)
              if (quand) {
                const motif = issue === 'attente' ? 'Relancer — sans réponse de sa part'
                  : issue === 'sans_reponse' ? 'Rappeler — injoignable'
                  : 'Prochain point'
                const rest = await createReminder(w.name, quand.replace('T', ' ') + ':00', motif)
                if (rest) setReminders(rest)
                else showFlash(false, `L'appel est consigné, mais le rappel suivant de ${w.name} n'a pas pu être enregistré.`)
              }
              patchCand((x) => { x.lastActivityAt = nowDb() })
              showFlash(true, quand ? `Appel consigné — ${w.name} revient dans la file au prochain rappel.` : `Appel consigné pour ${w.name}.`)
            }}
            vue={ficheVue}
            onVue={setFicheVue}
            onRouvrir={async () => {
              // Le serveur sait où le candidat s'était arrêté ; on ne le
              // devine pas ici. Un échec est dit, pas avalé.
              const n = await followupReactivate([w.name])
              if (n > 0) { showFlash(true, `Parcours de ${w.name} rouvert — il reprend là où il s'était arrêté.`); setTimeout(() => window.location.reload(), 900) }
              else showFlash(false, `Le parcours de ${w.name} n'a pas pu être rouvert. Vérifiez la connexion et réessayez.`)
            }}
            /* Valider ne referme plus la fiche : c'est une boucle — on valide,
               la fiche montre l'étape suivante, on recommence. La fermer
               laissait réapparaître l'ancien tiroir resté ouvert dessous. */
            onEncore={() => { void advanceStage() }}
            onStop={() => { setRequal(w.name) }}
            onAppel={(issue) => logCall(issue)}
            onEcrire={() => { if (wst) void sendStageEmail(w, wst, wi) }}
            onRdv={(quand, lieu, typeRdv) => {
              const debut = quand.replace('T', ' ') + ':00'
              void saveAppointment(null, {
                prospect: w.name, title: wst?.name ? `Rendez-vous · ${wst.name}` : 'Rendez-vous',
                startsAt: debut, location: lieu || null, apptType: typeRdv,
              }).then((id) => {
                if (id == null) { showFlash(false, `Le rendez-vous de ${w.name} n'a pas pu être enregistré.`); return }
                listAppointments(w.name).then((r) => setCandAppts(r.appointments))
                patchCand((x) => { x.lastActivityAt = nowDb() })
                showFlash(true, `Rendez-vous posé pour ${w.name} le ${dueLabel(debut)}${lieu ? ` · ${lieu}` : ''}.`)
              })
            }}
            onNote={(texte) => {
              const author = user?.name || user?.email || 'Consultant'
              patchCand((x) => { x.notes = [{ text: texte, private: false, author, date: "à l'instant", stageIdx: wi } as Note, ...x.notes]; x.lastActivityAt = nowDb() })
            }}
            onPlanifier={async (quand, motif) => {
              // Le rappel se pose SANS quitter la fiche : c'était la dernière
              // action qui la refermait pour ouvrir l'ancienne modale.
              const rest = await createReminder(w.name, quand.replace('T', ' ') + ':00', motif)
              if (rest) { setReminders(rest); showFlash(true, `Rappel posé pour ${w.name} — ${motif}.`) }
              else showFlash(false, `Le rappel de ${w.name} n'a pas pu être enregistré. Vérifiez la connexion et réessayez.`)
            }}
            /* Recevoir une pièce sans quitter la fiche — même écriture que
               l'ancienne fiche détaillée, au même endroit que la décision. */
            onDoc={(nom, recu, fichier) => {
              const cle = wi + '|' + nom
              patchCand((x) => {
                const o = { ...x.docState }
                if (recu) o[cle] = { received: true, file: fichier ?? '' }
                else delete o[cle]
                x.docState = o
                x.lastActivityAt = nowDb()
              })
              showFlash(true, recu
                ? `« ${nom} » marqué reçu pour ${w.name}${fichier ? ` · ${fichier}` : ''}.`
                : `« ${nom} » repasse en attente pour ${w.name}.`)
            }}
            onClose={fermerParcours}
          />
        )
      })()}
      {addOpen && (
        <AddCandidateModal
          campaigns={campaigns}
          stages={s.stages}
         
          zones={[...new Set(s.opportunities.filter((o) => !o.archived).map(oppName))]}
          onClose={() => setAddOpen(false)}
          onCreated={(c, envoyerMail) => {
            setAddOpen(false)
            // Une fiche neuve rejoint le Parcours, l'unique écran des
            // personnes : « Contacts » et « Candidats » n'existent plus, y
            // envoyer la vue laissait un écran vide après l'encodage.
            // Sa fiche s'ouvre aussitôt — la même que partout ailleurs, et non
            // l'ancien tiroir : un encodage se termine sur le dossier, prêt à
            // valider la première étape.
            setWizCand(s.candidates.length)
            set((st) => ({ candidates: [...st.candidates, c], view: 'parcours', openCand: st.candidates.length, stageModalOpen: false, viewStage: null }))
            showFlash(true, `Candidat « ${c.name} » ajouté${c.campaignId ? ' et relié à sa campagne' : ''}. Sa ligne s'ouvre dans le Parcours.`)
            // Une fiche qui naît est à l'étape 1 : l'e-mail proposé est celui
            // de l'étape 1, et aucun autre. Le modèle de la priorité (« le
            // dossier à compléter ») partait ici en guise de premier contact
            // alors qu'il suppose l'appel déjà passé — il reste proposé au bon
            // moment, quand le rappel de premier contact est marqué traité.
            // « Créer sans e-mail » n'en envoie aucun : le bouton le disait
            // déjà, le code envoyait quand même celui de l'étape 1.
            if (!envoyerMail) return
            // L'e-mail proposé est celui de l'étape où la fiche se trouve
            // VRAIMENT, telle que le serveur vient de la renvoyer — et non
            // « la première du parcours » supposée. Les deux coïncident pour
            // un encodage normal ; elles divergent dès qu'une fiche naît plus
            // loin (reprise d'un dossier déjà avancé), et c'est alors l'étape
            // réelle qui a raison.
            const idx = clamp(c.stageIdx, s.stages.length)
            const etapeArrivee = s.stages[idx]
            if (etapeArrivee) void sendStageEmail(c, etapeArrivee, idx, {
              origine: 'encodage',
              noEmail: `Candidat « ${c.name} » ajouté. Renseignez son e-mail pour lui envoyer l'e-mail de l'étape ${idx + 1} « ${etapeArrivee.name} ».`,
              noSmtp: `Candidat « ${c.name} » ajouté. Connectez l'e-mail (⚙ Messagerie) pour envoyer l'e-mail de l'étape ${idx + 1} « ${etapeArrivee.name} ».`,
            })
          }}
        />
      )}
      {/* Dépouillement pondéré d'un contact + arbitrage de sa priorité.
      {/* Renvoi du message d'une étape, depuis le fil du candidat. */}
      {resendIdx != null && cd && s.stages[resendIdx] && (() => {
        const stg = s.stages[resendIdx]
        const tpl = (stg.smsBody ?? '').trim()
        const hasMailTpl = (stg.subject || '').trim() !== '' || (stg.body || '').trim() !== ''
        const tel = (cd.phone ?? '').trim()
        const smsPret = !!settings?.smsConfigured
        // Ce qui empêche un message court de partir ; '' = rien n'empêche.
        const courtKo = !tel ? `Aucun numéro de téléphone sur la fiche de ${cd.name}.`
          : !smsPret ? 'Le SMS n’est pas connecté (Paramètres → Intégrations).'
            : !tpl ? `Aucun texte court sur « ${stg.name} » — rédigez-le dans Paramètres → Étapes.` : ''
        const hasForm = stageModules.some((m) => m.stageIdx === resendIdx && m.enabled && m.moduleKey === 'questionnaire' && Number((m.config as { formId?: number } | null)?.formId ?? 0) > 0)
        return (
          <StageResendModal
            candidate={cd.name} stageName={stg.name} hasForm={hasForm} hasShortText={!!tpl}
            defaults={{ email: stg.notifyEmail !== false, sms: !!stg.notifySms, whatsapp: !!stg.notifyWhatsapp }}
            caps={{
              email: !cd.email ? { ok: false, raison: `Aucune adresse e-mail sur la fiche de ${cd.name}.` }
                : !settings?.smtpConfigured ? { ok: false, raison: 'L’e-mail n’est pas connecté (⚙ dans Messagerie).' }
                  : !hasMailTpl ? { ok: false, raison: `Aucun modèle d’e-mail sur « ${stg.name} » — composez-le dans Paramètres → Étapes.` }
                    : { ok: true },
              sms: courtKo ? { ok: false, raison: courtKo } : { ok: true },
              whatsapp: courtKo ? { ok: false, raison: courtKo }
              : { ok: false, raison: "WhatsApp n'est pas disponible chez SMSAPI." },
            }}
            onClose={() => setResendIdx(null)}
            onSend={(canaux, avecForm) => {
              const idx = resendIdx
              setResendIdx(null)
              if (canaux.includes('email')) void sendStageEmail(cd, stg, idx, { withForm: avecForm })
              const courts = canaux.filter((k): k is 'sms' | 'whatsapp' => k !== 'email')
              if (courts.length) void sendStageShortMessage(cd, stg, idx, { canaux: courts, withForm: avecForm })
            }} />
        )
      })()}
      {/* Requalification d'un contact — depuis la liste, sans ouvrir sa fiche. */}
      {requal && (
        <RequalifyModal
          candidate={requal}
          currentStatus={s.candidates.find((c) => c.name === requal)?.leadStatus ?? ''}
          reasons={settings?.closureReasons?.length ? settings.closureReasons : CLOSURE_REASONS}
          onClose={() => setRequal(null)}
          onConfirm={(o: RequalifyOutcome) => {
            const who = requal
            setRequal(null)
            const by = user?.name || user?.email || ''
            if (o.kind === 'stop') {
              set((st) => ({ candidates: st.candidates.map((c) => (c.name === who
                ? { ...c, closed: true, closureReason: o.reason, closureNote: o.note, closedDate: today(), closedStageIdx: clamp(c.stageIdx, N), closedBy: by, waiting: false }
                : c)) }))
              // Dossier arrêté : sa fiche n'a plus lieu d'être ouverte.
              fermerParcours()
              showFlash(true, `Parcours de ${who} arrêté — ${o.reason}. Retrouvez-le dans les Archives.`)
            } else {
              set((st) => ({ candidates: st.candidates.map((c) => (c.name === who ? { ...c, leadStatus: o.status } : c)) }))
              showFlash(true, `${who} requalifié — ${o.status}.`)
            }
            // La trace : un dossier qui change de nature sans note est un
            // dossier qu'on ne saura plus expliquer dans trois mois.
            void sendMessage({
              prospect: who, direction: 'entrant', channel: 'note',
              subject: o.kind === 'stop' ? `Parcours arrêté — ${o.reason}` : `Requalifié — ${o.status}`,
              body: o.note || (o.kind === 'stop' ? 'Arrêt sans commentaire.' : 'Requalification sans commentaire.'),
              tags: ['Requalification'],
            }).then(() => { if (cd?.name === who) void listMessages({ prospect: who }).then((r) => setCandMsgs(r.messages)) })
          }} />
      )}
      {/* Bascule contact → candidat : on change de mode de travail, pas
          seulement de statut. Un bandeau discret le dirait mal ; on s'arrête
          une seconde pour l'annoncer, et on propose la suite. */}
      {bascule && (
        <div style={{ position: 'fixed', inset: 0, zIndex: 240, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20 }}>
          <div onClick={() => setBascule(null)} style={{ position: 'absolute', inset: 0, background: 'rgba(28,25,22,.5)', backdropFilter: 'blur(2px)' }} />
          <div style={{ position: 'relative', width: 'min(460px, 94vw)', background: '#FCFBF8', borderRadius: 18, padding: '26px 26px 22px', boxShadow: '0 24px 60px rgba(28,25,22,.34)', animation: 'crmUp .22s ease', textAlign: 'center' }}>
            <div style={{ width: 46, height: 46, borderRadius: '50%', background: '#E7F2EA', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', marginBottom: 12 }}>
              <CheckCircle big />
            </div>
            <div style={{ fontSize: '10.5px', letterSpacing: '.18em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 6 }}>Contact → Candidat</div>
            <div style={{ fontSize: '20px', fontWeight: 600, letterSpacing: '-.01em', marginBottom: 8 }}>{bascule.name} devient candidat</div>
            <p style={{ fontSize: '13px', color: '#5C5950', lineHeight: 1.6, margin: '0 0 18px' }}>
              L'appel est validé. {bascule.name.split(' ')[0]} quitte la liste des contacts et entre dans le <b>parcours guidé</b> — documents, e-mails d'étape et rendez-vous s'enchaînent désormais étape par étape, à partir de « {bascule.stage} ».
            </p>
            <div style={{ display: 'flex', gap: 10 }}>
              <button onClick={() => setBascule(null)} style={{ flex: '0 0 auto', border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '12px 20px', fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>Rester ici</button>
              <button className="crm-cta" onClick={() => { setBascule(null); set({ view: 'parcours' }) }} style={{ flex: 1, border: 'none', background: ACCENT, color: '#fff', borderRadius: 999, padding: '13px 18px', fontSize: '14px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>Voir le parcours →</button>
            </div>
          </div>
        </div>
      )}
      {flash && (
        <div onClick={() => setFlash(null)} style={{ position: 'fixed', left: '50%', bottom: 24, transform: 'translateX(-50%)', zIndex: 200, maxWidth: 'min(560px, 92vw)', background: flash.ok ? '#12321F' : '#3A1417', color: '#fff', borderRadius: 12, padding: '13px 18px', fontSize: '13.5px', fontWeight: 500, lineHeight: 1.5, boxShadow: '0 12px 32px rgba(20,19,18,.28)', cursor: 'pointer', display: 'flex', alignItems: 'flex-start', gap: 10, animation: 'crmUp .2s ease' }}>
          <span style={{ flex: '0 0 auto', marginTop: 1 }}>{flash.ok ? '✓' : '⚠'}</span>
          <span>{flash.msg}</span>
        </div>
      )}
      {staleConflict ? (
        <div style={{ position: 'fixed', right: 20, bottom: 20, zIndex: 190, maxWidth: 'min(420px, 92vw)', background: '#3A1417', color: '#fff', borderRadius: 12, padding: '13px 16px', fontSize: '13px', lineHeight: 1.55, boxShadow: '0 12px 32px rgba(20,19,18,.28)' }}>
          <div style={{ fontWeight: 700, marginBottom: 4 }}>⚠ Un autre consultant a enregistré</div>
          <div style={{ opacity: .88 }}>Pour ne pas effacer son travail, l'enregistrement automatique est suspendu. Rechargez l'état du serveur — vos modifications non enregistrées seront perdues.</div>
          <button onClick={reloadAfterConflict} style={{ marginTop: 10, background: '#fff', color: '#3A1417', border: 0, borderRadius: 8, padding: '7px 13px', fontSize: '12.5px', fontWeight: 700, fontFamily: 'inherit', cursor: 'pointer' }}>Recharger l'état du serveur</button>
        </div>
      ) : saveErr && (
        <div title="Vérifiez votre connexion — vos dernières modifications ne sont pas sauvegardées." style={{ position: 'fixed', right: 20, bottom: 20, zIndex: 190, display: 'inline-flex', alignItems: 'center', gap: 8, background: '#3A1417', color: '#fff', borderRadius: 999, padding: '9px 15px', fontSize: '12.5px', fontWeight: 600, boxShadow: '0 8px 24px rgba(20,19,18,.28)' }}>
          <span style={{ width: 7, height: 7, borderRadius: '50%', background: '#E38A3C', flex: '0 0 auto' }} />
          Non enregistré
        </div>
      )}
    </>
  )
}


/* ===== rendez-vous requis par l'étape (alimente le Module 5 + Google Agenda) ===== */
function StageAppointmentCard({ candidate, candidateEmail, stage, locations }: { candidate: string; candidateEmail?: string; stage: Stage; locations: AppLocation[] }) {
  const durMin = stage.apptDurationMin ?? 60
  const durLabel = durMin % 60 === 0 ? `${durMin / 60} h` : `${durMin} min`
  // Date proposée dans les paramètres de l'étape → pré-remplit le sélecteur (heure par défaut 09:00).
  const [when, setWhen] = useState(stage.apptDate ? `${stage.apptDate}T09:00` : '')
  const [confirming, setConfirming] = useState(false)
  const [done, setDone] = useState<{ ok: boolean; msg: string } | null>(null)

  return (
    <div style={{ background: '#EEF2FA', border: '1px solid rgba(63,91,122,.2)', borderRadius: 14, padding: '15px 18px', marginBottom: 24 }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 9, marginBottom: 4 }}>
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#3F5B7A" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" /><path d="M16 2v4M8 2v4M3 10h18" /></svg>
        {/* L'étape peut n'exiger aucun rendez-vous : la carte reste proposée
            (branche « on prend rendez-vous ») mais ne le dit pas « requis ». */}
        <span style={{ fontSize: '13.5px', fontWeight: 600, color: '#2E4763' }}>{stage.needsAppointment ? 'Rendez-vous requis à cette étape' : 'Rendez-vous pour cette étape'}</span>
      </div>
      <div style={{ fontSize: '12.5px', color: '#5C6B7A', marginBottom: 12 }}>
        Durée&nbsp;: <b>{durLabel}</b>{stage.apptLocation ? <> · Lieu&nbsp;: <b>{stage.apptLocation}</b></> : ''}
      </div>
      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', alignItems: 'center' }}>
        <FrDateTimeInput value={when} onChange={setWhen} style={{ flex: '1 1 220px' }} />
        <button onClick={() => { if (!when) { setDone({ ok: false, msg: 'Choisissez une date et une heure.' }); return } setDone(null); setConfirming(true) }}
          style={{ background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '9px 18px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>Planifier…</button>
      </div>
      {done && <div style={{ fontSize: '12px', fontWeight: 500, marginTop: 9, color: done.ok ? '#1A6629' : '#9B2C2C' }}>{done.ok ? '✓ ' : '⚠ '}{done.msg}</div>}
      {confirming && (
        <AppointmentConfirmModal
          candidate={candidate} candidateEmail={candidateEmail} stage={stage} when={when} durMin={durMin} locations={locations}
          onClose={() => setConfirming(false)}
          onDone={(msg) => { setConfirming(false); setDone({ ok: true, msg }); setWhen('') }}
        />
      )}
    </div>
  )
}

/**
 * Modale de validation d'un rendez-vous (#8) — toute date ajoutée y passe.
 * Enregistre : date, heure, lieu, lien visioconférence, personne d'accueil et
 * son téléphone ; le type de rendez-vous est obligatoire (#7). Ces données
 * alimentent les variables des modèles ({rdv_date}, {rdv_heure}, {rdv_type}…)
 * et déclenchent l'e-mail automatique à la personne d'accueil (#9).
 */
function AppointmentConfirmModal({ candidate, candidateEmail, stage, when, durMin, locations, onClose, onDone }: {
  candidate: string; candidateEmail?: string; stage: Stage; when: string; durMin: number; locations: AppLocation[]
  onClose: () => void; onDone: (msg: string) => void
}) {
  const [apptType, setApptType] = useState<ApptType | ''>('')
  const [startsAt, setStartsAt] = useState(when)
  const [location, setLocation] = useState(stage.apptLocation || '')
  const [meetUrl, setMeetUrl] = useState('')
  const [hostName, setHostName] = useState('')
  const [hostEmail, setHostEmail] = useState('')
  const [hostPhone, setHostPhone] = useState('')
  const [notes, setNotes] = useState('')
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')
  // Confirmation au candidat : jusqu'ici, prendre rendez-vous ne lui envoyait
  // rien — il repartait sans trace écrite de la date.
  const [tellCandidate, setTellCandidate] = useState(!!candidateEmail)
  const [docs, setDocs] = useState<DocItem[]>([])
  const [picked, setPicked] = useState<number[]>([])
  useEffect(() => { listDocuments().then((d) => setDocs(d.filter((x) => x.sourceKind !== 'televerse' || x.fileUrl))) }, [])

  const addMinutes = (local: string, min: number): string => {
    const d = new Date(local); d.setMinutes(d.getMinutes() + min)
    const p = (n: number) => String(n).padStart(2, '0')
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`
  }
  const pretty = (() => { try { return new Date(startsAt).toLocaleString('fr-BE', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' }) } catch { return startsAt } })()

  const confirm = async () => {
    if (!startsAt) { setErr('La date et l\'heure sont requises.'); return }
    if (!apptType) { setErr('Le type de rendez-vous est obligatoire.'); return }
    if (apptType === 'visio' && !meetUrl.trim()) { setErr('Indiquez le lien de visioconférence.'); return }
    if (hostEmail.trim() && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(hostEmail.trim())) { setErr("L'e-mail de la personne d'accueil est invalide."); return }
    setBusy(true); setErr('')
    const id = await saveAppointment(null, {
      prospect: candidate, title: `${stage.name} — ${candidate}`,
      startsAt, endsAt: addMinutes(startsAt, durMin),
      location: location.trim() || null, notes: notes.trim() || null, status: 'prevu',
      apptType, meetUrl: meetUrl.trim() || null,
      hostName: hostName.trim() || null, hostEmail: hostEmail.trim() || null, hostPhone: hostPhone.trim() || null,
    })
    let mailed = false
    if (tellCandidate && candidateEmail) {
      const lieu = apptType === 'visio' ? (meetUrl.trim() || 'en visioconférence') : (location.trim() || 'à préciser')
      const res = await sendMessage({
        prospect: candidate, direction: 'sortant', channel: 'email', to: candidateEmail,
        subject: `Votre rendez-vous — ${pretty}`,
        body: `Bonjour,\n\nVotre rendez-vous est confirmé : ${pretty}.\nLieu : ${lieu}\n\n`
          + (picked.length ? `Vous trouverez ci-joint ${picked.length > 1 ? 'les documents utiles' : 'le document utile'} à cet échange.\n\n` : '')
          + `À très bientôt,\nL'équipe L'Atelier By`,
        tags: ['Rendez-vous', stage.name],
        attachDocumentIds: picked,
      })
      mailed = !!res.ok
    }
    setBusy(false)
    if (id == null) { setErr('Échec de la planification. Réessayez.'); return }
    const bits = [`Rendez-vous planifié — ${pretty}`]
    if (mailed) bits.push(picked.length ? `confirmation envoyée au candidat avec ${picked.length} annexe${picked.length > 1 ? 's' : ''}` : 'confirmation envoyée au candidat')
    else if (tellCandidate && candidateEmail) bits.push("la confirmation au candidat n'est pas partie")
    if (hostEmail.trim()) bits.push(`${hostName.trim() || "la personne d'accueil"} a été prévenu(e)`)
    onDone(bits.join(' — ') + '.')
  }

  const lbl: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 5 }
  const fld: React.CSSProperties = { ...drawerInput, fontSize: '14px' }
  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 240, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20 }}>
      <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(28,25,22,.5)', backdropFilter: 'blur(2px)' }} />
      <div style={{ position: 'relative', width: 'min(560px, 96vw)', maxHeight: '90vh', overflowY: 'auto', background: '#FCFBF8', borderRadius: 18, padding: '22px 22px 24px', boxShadow: '0 24px 60px rgba(28,25,22,.34)', animation: 'crmUp .22s ease', fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: '#232220' }}>
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 4 }}>
          <div style={{ fontSize: '21px', fontWeight: 400, letterSpacing: '-.01em' }}>Valider le rendez-vous</div>
          <button onClick={onClose} aria-label="Fermer" style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, width: 34, height: 34, cursor: 'pointer', fontFamily: 'inherit' }}>✕</button>
        </div>
        <div style={{ fontSize: '12.5px', color: '#8A847C', margin: '0 0 16px', lineHeight: 1.5 }}>
          Étape « {stage.name} » avec <b style={{ color: '#232220' }}>{candidate}</b> — {pretty}. Complétez les informations pratiques avant validation.
        </div>
        <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
          <div>
            <label style={lbl}>Date et heure *</label>
            <FrDateTimeInput value={startsAt} onChange={setStartsAt} />
          </div>
          <div>
            <label style={lbl}>Type de rendez-vous *</label>
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
              {APPT_TYPES.map((t) => {
                const on = apptType === t.value
                return (
                  <button key={t.value} type="button" onClick={() => setApptType(t.value)}
                    style={{ flex: '1 1 120px', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 7, border: '1px solid ' + (on ? ACCENT : 'rgba(35,34,32,.16)'), background: on ? '#F9EEF0' : '#fff', color: on ? ACCENT : '#5C5950', borderRadius: 10, padding: '11px 10px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
                    <span>{t.icon}</span>{t.label}
                  </button>
                )
              })}
            </div>
          </div>
          <div>
            <label style={lbl}>Lieu</label>
            <input className="crm-in" list="stage-appt-lieux" style={fld} value={location} onChange={(e) => setLocation(e.target.value)} placeholder="Adresse du rendez-vous" />
            <datalist id="stage-appt-lieux">{locations.map((l) => <option key={locationText(l)} value={locationText(l)} />)}</datalist>
          </div>
          {/* Confirmation au candidat + annexes de la bibliothèque de documents. */}
          <div style={{ borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 14 }}>
            <label style={{ display: 'flex', gap: 9, alignItems: 'flex-start', cursor: candidateEmail ? 'pointer' : 'default', opacity: candidateEmail ? 1 : 0.55 }}>
              <input type="checkbox" checked={tellCandidate} disabled={!candidateEmail}
                onChange={(e) => setTellCandidate(e.target.checked)}
                style={{ width: 16, height: 16, accentColor: ACCENT, marginTop: 1, flex: '0 0 auto' }} />
              <span style={{ fontSize: '13px', fontWeight: 600 }}>
                Envoyer la confirmation au candidat
                <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', fontWeight: 400, lineHeight: 1.5, marginTop: 2 }}>
                  {candidateEmail
                    ? <>Date, heure et lieu, à <b>{candidateEmail}</b>.</>
                    : <>Aucune adresse e-mail sur sa fiche — rien ne peut partir.</>}
                </span>
              </span>
            </label>
            {tellCandidate && candidateEmail && (
              <div style={{ marginTop: 12 }}>
                <label style={lbl}>Annexes à joindre <span style={{ color: '#B8B2A8', fontWeight: 400 }}>({picked.length} sur 10 au plus)</span></label>
                {docs.length === 0 ? (
                  <div style={{ fontSize: '12px', color: '#8A847C' }}>Aucun document dans la bibliothèque (Paramètres → Documents).</div>
                ) : (
                  <div style={{ maxHeight: 168, overflowY: 'auto', border: '1px solid rgba(35,34,32,.14)', borderRadius: 10, background: '#fff' }}>
                    {docs.map((d) => {
                      const on = picked.includes(d.id)
                      return (
                        <label key={d.id} style={{ display: 'flex', gap: 9, alignItems: 'center', padding: '8px 11px', cursor: 'pointer', borderBottom: '1px solid rgba(35,34,32,.05)', fontSize: '12.5px' }}>
                          <input type="checkbox" checked={on}
                            onChange={() => setPicked((l) => (on ? l.filter((x) => x !== d.id) : l.length >= 10 ? l : [...l, d.id]))}
                            style={{ width: 15, height: 15, accentColor: ACCENT, flex: '0 0 auto' }} />
                          <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{d.name}</span>
                          {d.typeLabel && <span style={{ flex: '0 0 auto', fontSize: '10.5px', color: '#8A847C' }}>{d.typeLabel}</span>}
                        </label>
                      )
                    })}
                  </div>
                )}
              </div>
            )}
          </div>
          {apptType === 'visio' && (
            <div>
              <label style={lbl}>Lien de visioconférence *</label>
              <input className="crm-in" style={fld} value={meetUrl} onChange={(e) => setMeetUrl(e.target.value)} placeholder="https://meet.google.com/…" />
            </div>
          )}
          <div style={{ borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 14 }}>
            <div style={{ fontSize: '12.5px', fontWeight: 700, marginBottom: 10 }}>Personne d'accueil <span style={{ fontWeight: 400, color: '#8A847C' }}>— côté équipe, pas le candidat</span></div>
            <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
              <div style={{ flex: 1, minWidth: 140 }}><label style={lbl}>Nom</label><input className="crm-in" style={fld} value={hostName} onChange={(e) => setHostName(e.target.value)} placeholder="Qui accueille" /></div>
              <div style={{ flex: 1, minWidth: 140 }}><label style={lbl}>E-mail de l'accueil (interne)</label><input type="email" className="crm-in" style={fld} value={hostEmail} onChange={(e) => setHostEmail(e.target.value)} placeholder="reçoit « Rendez-vous à assurer »" /></div>
              <div style={{ flex: 1, minWidth: 140 }}><label style={lbl}>Téléphone</label><input className="crm-in" style={fld} value={hostPhone} onChange={(e) => setHostPhone(e.target.value)} placeholder="+32 4 …" /></div>
            </div>
          </div>
          <div>
            <label style={lbl}>Informations pratiques</label>
            <textarea className="crm-in" rows={3} style={{ ...fld, resize: 'vertical', lineHeight: 1.5 }} value={notes} onChange={(e) => setNotes(e.target.value)} placeholder="Accès, étage, code, documents à apporter…" />
          </div>
          {err && <div style={{ fontSize: '12.5px', color: '#9B2C2C', fontWeight: 500 }}>⚠ {err}</div>}
          <div style={{ display: 'flex', gap: 10, justifyContent: 'flex-end' }}>
            <button onClick={onClose} style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '12px 20px', fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>Annuler</button>
            <button className="crm-cta" onClick={confirm} disabled={busy} style={{ border: 'none', background: ACCENT, color: '#fff', borderRadius: 999, padding: '12px 22px', fontSize: '13.5px', fontWeight: 600, cursor: busy ? 'default' : 'pointer', fontFamily: 'inherit', opacity: busy ? 0.6 : 1 }}>{busy ? 'Validation…' : 'Valider le rendez-vous'}</button>
          </div>
        </div>
      </div>
    </div>
  )
}

/* ================= print ================= */

/** « Document de suivi » imprimable (icône 🖨 du panneau d'étape) — maquette
 *  validée par le client : en-tête charte, étape actuelle + documents, fil des
 *  annotations (publiques & privées), fil des e-mails de toutes les étapes,
 *  liste des annexes. Sauts de page maîtrisés via styles.css (.crm-sv). */
function PrintSuivi({ cd, stages, csidx, msgs, appt, annexes, printedBy }: {
  cd: Candidate; stages: Stage[]; csidx: number; msgs: Message[]; appt: Appointment | null; annexes: DocItem[]; printedBy: string
}) {
  const stg = stages[csidx]
  const fmtD = (v?: string | null) => { if (!v) return ''; const m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(v); return m ? `${m[3]}/${m[2]}/${m[1]}${m[4] ? ` · ${m[4]}h${m[5]}` : ''}` : v }
  const emails = msgs.filter((m) => m.channel === 'email').slice().reverse()
  const ruby = '#8D1D2C', mut = '#8A847C', faint = '#B8B2A8', rule = '1px solid rgba(35,34,32,.14)'
  const h2: React.CSSProperties = { fontSize: '11px', fontWeight: 700, textTransform: 'uppercase', letterSpacing: '.18em', color: ruby, borderBottom: rule, paddingBottom: 6, margin: '26px 0 12px' }
  const badge = (priv: boolean): React.CSSProperties => ({ display: 'inline-block', fontSize: '9px', fontWeight: 700, letterSpacing: '.08em', textTransform: 'uppercase', borderRadius: 999, padding: '1px 8px', color: priv ? ruby : '#1A6629', border: '1px solid ' + (priv ? 'rgba(141,29,44,.35)' : 'rgba(26,102,41,.35)') })
  const now = new Date(); const pp = (n: number) => String(n).padStart(2, '0')
  return (
    <div className="crm-print crm-sv" style={{ fontSize: '13px', lineHeight: 1.55, color: '#232220' }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', borderBottom: '3px solid ' + ruby, paddingBottom: 14, marginBottom: 18 }}>
        {/* Logo officiel (demande client) — le même que le CRM et les e-mails. */}
        <img src="img/logo.png" alt="L'Atelier By" style={{ width: 150, height: 'auto', display: 'block' }} />
        <div style={{ textAlign: 'right', fontSize: '10.5px', color: mut, lineHeight: 1.6 }}>Document interne — recrutement franchise<br />Imprimé le {pp(now.getDate())}/{pp(now.getMonth() + 1)}/{now.getFullYear()} à {pp(now.getHours())}h{pp(now.getMinutes())}{printedBy ? ` par ${printedBy}` : ''}</div>
      </div>
      <div style={{ fontSize: '24px', fontWeight: 600, letterSpacing: '-.01em', marginBottom: 4 }}>Document de suivi — {cd.name}</div>
      <div style={{ fontSize: '13px', color: mut, marginBottom: 18 }}>Étape actuelle : <b style={{ color: '#232220' }}>{csidx + 1}/{stages.length} · {stg.name}</b>{cd.zone ? <> · {cd.zone}</> : null}</div>
      <div className="sv-item" style={{ display: 'grid', gridTemplateColumns: 'repeat(4,1fr)', gap: '8px 16px', background: '#F9F6F1', border: rule, borderRadius: 10, padding: '12px 16px', marginBottom: 8 }}>
        {([['Téléphone', cd.phone || '—'], ['E-mail', cd.email || '—'], ['Localisation', cd.zone || '—'], ['Encodé le', fmtD(cd.createdAt) || '—']] as const).map(([k, v]) => (
          <div key={k}><div style={{ fontSize: '9px', textTransform: 'uppercase', letterSpacing: '.14em', color: mut }}>{k}</div><div style={{ fontWeight: 500 }}>{v}</div></div>
        ))}
      </div>
      <div className="sv-h" style={h2}>1. Étape actuelle &amp; documents</div>
      <div className="sv-item" style={{ display: 'flex', alignItems: 'center', gap: 14, border: rule, borderLeft: '4px solid ' + ruby, borderRadius: 9, padding: '12px 16px', marginBottom: 10 }}>
        <span style={{ width: 34, height: 34, borderRadius: '50%', background: ruby, color: '#fff', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '15px', fontWeight: 600, flex: '0 0 auto' }}>{csidx + 1}</span>
        <div>
          <div style={{ fontSize: '16px', fontWeight: 600 }}>{stg.name}</div>
          <div style={{ fontSize: '12px', color: mut }}>{cd.waiting ? 'En attente' : 'En cours'}{appt ? <> · rendez-vous le {fmtD(appt.startsAt)}{appt.location ? ` — ${appt.location}` : ''}</> : null}</div>
        </div>
      </div>
      {stg.docs.length === 0 && <div style={{ fontSize: '12px', color: faint }}>Aucun document requis à cette étape.</div>}
      {stg.docs.map((d, i) => { const ds = cd.docState[csidx + '|' + d.name]; const ok = !!(ds && ds.received); return (
        <div key={i} style={{ display: 'flex', alignItems: 'baseline', gap: 8, padding: '5px 0', borderBottom: '1px dotted rgba(35,34,32,.14)', fontSize: '12.5px' }}>
          <span style={{ color: ok ? '#1A6629' : ruby, fontWeight: 700 }}>{ok ? '✓' : '✕'}</span>
          <span style={{ flex: 1 }}>{d.name} <span style={{ fontSize: '9px', color: d.required && stg.blocking ? ruby : mut, border: '1px solid ' + (d.required && stg.blocking ? 'rgba(141,29,44,.4)' : 'rgba(35,34,32,.18)'), borderRadius: 999, padding: '0 7px', textTransform: 'uppercase', letterSpacing: '.06em', fontWeight: d.required && stg.blocking ? 700 : 400 }}>{d.required ? (stg.blocking ? 'requis · bloquant' : 'requis') : 'facultatif'}</span></span>
          <span style={{ color: mut, fontSize: '11px' }}>{ok ? ds.file : 'manquant'}</span>
        </div>
      ) })}
      {/* Étape SUIVANTE : nom, caractère bloquant et documents à prévoir. */}
      {csidx + 1 < stages.length && (() => { const nxt = stages[csidx + 1]; return (
        <>
          <div className="sv-item" style={{ display: 'flex', alignItems: 'center', gap: 14, border: rule, borderRadius: 9, padding: '10px 16px', margin: '14px 0 8px', background: '#F9F6F1' }}>
            <span style={{ width: 34, height: 34, borderRadius: '50%', background: '#EFEAE1', color: '#5C5950', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '15px', fontWeight: 600, flex: '0 0 auto' }}>{csidx + 2}</span>
            <div>
              <div style={{ fontSize: '14px', fontWeight: 600 }}>Étape suivante : {nxt.name} {nxt.blocking && <span style={{ fontSize: '9px', color: ruby, border: '1px solid rgba(141,29,44,.4)', borderRadius: 999, padding: '0 7px', textTransform: 'uppercase', letterSpacing: '.06em', fontWeight: 700, verticalAlign: '2px' }}>étape bloquante</span>}</div>
              <div style={{ fontSize: '11px', color: mut }}>{nxt.needsAppointment ? 'Rendez-vous requis · ' : ''}{nxt.docs.length ? `${nxt.docs.length} document(s) à prévoir` : 'aucun document à prévoir'}</div>
            </div>
          </div>
          {nxt.docs.map((d, i) => { const ds = cd.docState[(csidx + 1) + '|' + d.name]; const ok = !!(ds && ds.received); return (
            <div key={'n' + i} style={{ display: 'flex', alignItems: 'baseline', gap: 8, padding: '5px 0', borderBottom: '1px dotted rgba(35,34,32,.14)', fontSize: '12.5px' }}>
              <span style={{ color: ok ? '#1A6629' : faint, fontWeight: 700 }}>{ok ? '✓' : '○'}</span>
              <span style={{ flex: 1 }}>{d.name} <span style={{ fontSize: '9px', color: d.required && nxt.blocking ? ruby : mut, border: '1px solid ' + (d.required && nxt.blocking ? 'rgba(141,29,44,.4)' : 'rgba(35,34,32,.18)'), borderRadius: 999, padding: '0 7px', textTransform: 'uppercase', letterSpacing: '.06em', fontWeight: d.required && nxt.blocking ? 700 : 400 }}>{d.required ? (nxt.blocking ? 'requis · bloquant' : 'requis') : 'facultatif'}</span></span>
              <span style={{ color: mut, fontSize: '11px' }}>{ok ? ds.file : 'à prévoir'}</span>
            </div>
          ) })}
        </>
      ) })()}
      <div className="sv-h" style={h2}>2. Fil des annotations (publiques &amp; privées)</div>
      {cd.notes.length === 0 && <div style={{ fontSize: '12px', color: faint }}>Aucune annotation.</div>}
      {cd.notes.map((n, i) => (
        <div key={i} className="sv-item" style={{ border: rule, borderRadius: 9, padding: '10px 14px', marginBottom: 8 }}>
          <div style={{ display: 'flex', alignItems: 'baseline', gap: 8, marginBottom: 4, fontSize: '11px', color: mut, flexWrap: 'wrap' }}>
            <b style={{ color: '#232220', fontSize: '12.5px' }}>{n.author}</b><span style={{ color: faint }}>{n.date}</span>
            <span style={badge(n.private)}>{n.private ? '🔒 Privée' : '👁 Publique'}</span>
            {n.stageIdx != null && stages[n.stageIdx] && <span style={{ marginLeft: 'auto', fontSize: '9.5px', textTransform: 'uppercase', letterSpacing: '.1em' }}>Étape {n.stageIdx + 1} · {stages[n.stageIdx].name}</span>}
          </div>
          <div style={{ fontSize: '12.5px' }}>{n.text}</div>
        </div>
      ))}
      <div className="sv-h" style={h2}>3. Fil des e-mails — toutes étapes</div>
      {emails.length === 0 && <div style={{ fontSize: '12px', color: faint }}>Aucun e-mail échangé.</div>}
      {/* Liste compacte (demande client) : objet + jour et heure d'envoi, sans le corps. */}
      {emails.map((m, i) => (
        <div key={i} className="sv-item" style={{ display: 'flex', alignItems: 'baseline', gap: 8, padding: '6px 0', borderBottom: '1px dotted rgba(35,34,32,.14)', fontSize: '12.5px' }}>
          <span style={{ fontSize: '9px', fontWeight: 700, letterSpacing: '.08em', textTransform: 'uppercase', color: m.direction === 'sortant' ? ruby : '#1A6629', flex: '0 0 44px' }}>{m.direction === 'sortant' ? 'Envoyé' : 'Reçu'}</span>
          <b style={{ flex: 1, color: '#232220' }}>{m.subject || '(sans objet)'}</b>
          <span style={{ color: mut, fontSize: '11px', flex: '0 0 auto' }}>{fmtD(m.createdAt)}</span>
        </div>
      ))}
      <div className="sv-h" style={h2}>4. Documents annexes du dossier</div>
      {annexes.length === 0 && <div style={{ fontSize: '12px', color: faint }}>Aucune annexe.</div>}
      {annexes.map((d) => (
        <div key={d.id} style={{ display: 'flex', gap: 8, padding: '5px 0', borderBottom: '1px dotted rgba(35,34,32,.14)', fontSize: '12.5px' }}>
          <span>📎 {d.name}</span>
          <span style={{ marginLeft: 'auto', color: mut, fontSize: '11px' }}>{d.stageLabel ? d.stageLabel + ' · ' : ''}{fmtD(d.createdAt)}</span>
        </div>
      ))}
      {annexes.length > 0 && <div style={{ fontSize: '10.5px', color: faint, marginTop: 6 }}>Les annexes PDF se sont ouvertes fusionnées dans un onglet séparé — imprimez-les à la suite de ce document.</div>}
      <div style={{ marginTop: 26, paddingTop: 8, borderTop: rule, fontSize: '10px', color: faint, display: 'flex', justifyContent: 'space-between' }}>
        <span>L'Atelier By — Recrutement franchise · document confidentiel (contient des notes privées)</span>
        <span>{cd.name}</span>
      </div>
    </div>
  )
}

function PrintDossier({ cd, stages, csidx, candClosed }: { cd: Candidate; stages: Stage[]; csidx: number; candClosed: boolean }) {
  const N = stages.length
  return (
    <div>
      <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 20, borderBottom: '2px solid #232220', paddingBottom: 16, marginBottom: 24 }}>
        <div>
          <div style={{ fontSize: '11px', letterSpacing: '.2em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 700, marginBottom: 8 }}>L'Atelier By · Dossier candidat</div>
          <div style={{ fontSize: '26px', letterSpacing: '-.01em' }}>{cd.name}</div>
          <div style={{ fontSize: '13px', color: '#5C5950', marginTop: 4 }}>{cd.zone || PENDING_ZONE} · Étape {csidx + 1}/{N} — {stages[csidx].name}</div>
        </div>
        <div style={{ textAlign: 'right', fontSize: '12px', color: '#8A847C' }}>Édité le {today()}</div>
      </div>
      {candClosed && (() => {
        const ok = isSuccessClosure(cd.closureReason)
        const stopName = stages[stopStage(cd)]?.name
        return (
        <div style={{ border: `1px solid ${ok ? 'rgba(26,102,41,.3)' : 'rgba(155,44,44,.3)'}`, borderRadius: 10, padding: '14px 16px', marginBottom: 24 }}>
          <div style={{ fontSize: '12px', fontWeight: 700, letterSpacing: '.06em', textTransform: 'uppercase', color: ok ? '#1A6629' : '#9B2C2C', marginBottom: 6 }}>{ok ? 'Dossier clôturé' : 'Parcours arrêté'} · {cd.closedDate}{cd.closureReason ? ' — ' + cd.closureReason : ''}</div>
          <div style={{ fontSize: '12px', color: '#5C5950', marginBottom: cd.closureNote ? 6 : 0 }}>{stopName ? `Arrêté à l'étape « ${stopName} »` : ''}{cd.closedBy ? ` · par ${cd.closedBy}` : ''}</div>
          {cd.closureNote && <div style={{ fontSize: '13px', lineHeight: 1.55, color: '#3F5B4C' }}>{cd.closureNote}</div>}
        </div>
        )
      })()}
      {cd.notes.length > 0 && (() => {
        // Le dossier PDF est l'outil complet du consultant : il reprend TOUTES
        // les annotations, groupées par étape (les notes générales en tête).
        // Les privées y figurent, clairement marquées « interne ».
        const byStage = new Map<number, typeof cd.notes>()
        const general: typeof cd.notes = []
        cd.notes.forEach((n) => {
          if (n.stageIdx == null || !stages[n.stageIdx]) { general.push(n); return }
          const arr = byStage.get(n.stageIdx) ?? []; arr.push(n); byStage.set(n.stageIdx, arr)
        })
        const groups: { title: string; notes: typeof cd.notes }[] = []
        if (general.length) groups.push({ title: 'Notes générales', notes: general })
        ;[...byStage.keys()].sort((a, b) => a - b).forEach((si) => groups.push({ title: `Étape ${si + 1} — ${stages[si].name}`, notes: byStage.get(si)! }))
        return (
          <div style={{ pageBreakInside: 'avoid', border: '1px solid rgba(35,34,32,.15)', borderRadius: 10, padding: '14px 16px', marginBottom: 24 }}>
            <div style={{ fontSize: '12px', fontWeight: 700, letterSpacing: '.06em', textTransform: 'uppercase', color: '#5C5950', marginBottom: 10 }}>Annotations du dossier</div>
            {groups.map((g, gi) => (
              <div key={gi} style={{ marginTop: gi ? 12 : 0 }}>
                <div style={{ fontSize: '11px', fontWeight: 700, color: '#8D1D2C', marginBottom: 4 }}>{g.title}</div>
                {g.notes.map((n, ni) => (
                  <div key={ni} style={{ padding: '6px 0', borderTop: ni ? '1px dotted rgba(35,34,32,.12)' : 'none' }}>
                    <div style={{ fontSize: '11.5px', color: '#8A847C', marginBottom: 2 }}>
                      {n.author}{n.date ? ' · ' + n.date : ''}{n.private ? ' · privée (interne)' : ''}{n.starred ? ' · ★ épinglée' : ''}
                    </div>
                    <div style={{ fontSize: '13px', lineHeight: 1.5, color: '#3A3833' }}>{n.text}</div>
                  </div>
                ))}
              </div>
            ))}
          </div>
        )
      })()}
      {stages.map((stg, i) => {
        const done = i < csidx || candClosed
        const current = i === csidx && !candClosed
        const statusText = done ? 'Terminée' : current ? 'En cours' : 'À venir'
        const stColor = done ? '#1A6629' : current ? '#8D1D2C' : '#B8B2A8'
        const docs = stg.docs.map((d) => {
          const ds = cd.docState[i + '|' + d.name]; const received = !!(ds && ds.received)
          return { name: d.name, required: d.required, received, fileName: received ? ds.file : '', statusLabel: received ? 'Joint' : d.required ? 'Manquant' : 'Non fourni' }
        })
        const attached = docs.filter((x) => x.received)
        return (
          <div key={i}>
            <div style={{ pageBreakInside: 'avoid', marginBottom: 22 }}>
              <div style={{ display: 'flex', alignItems: 'baseline', gap: 12, borderBottom: '1px solid rgba(35,34,32,.15)', paddingBottom: 8, marginBottom: 12 }}>
                <span style={{ fontSize: '16px', fontWeight: 600 }}>Étape {i + 1} — {stg.name}</span>
                <span style={{ flex: 1 }} />
                <span style={{ fontSize: '11px', fontWeight: 700, letterSpacing: '.08em', textTransform: 'uppercase', color: stColor }}>{statusText}</span>
              </div>
              <div style={{ fontSize: '12px', color: '#8A847C', marginBottom: 4 }}>E-mail type — objet</div>
              <div style={{ fontSize: '13.5px', fontWeight: 600, marginBottom: 12 }}>{stg.subject}</div>
              {stg.docs.length > 0 && (
                <>
                  <div style={{ fontSize: '12px', color: '#8A847C', marginBottom: 6 }}>Documents</div>
                  {docs.map((d, di) => (
                    <div key={di} style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '6px 0', borderBottom: '1px dotted rgba(35,34,32,.14)' }}>
                      <span style={{ fontSize: '13px', fontWeight: 600, flex: 1 }}>{d.name} <span style={{ fontWeight: 400, color: '#8A847C' }}>· {d.required ? 'Requis' : 'Facultatif'}</span></span>
                      {d.received && <span style={{ fontSize: '12px', color: '#5C5950' }}>{d.fileName}</span>}
                      <span style={{ fontSize: '11px', fontWeight: 600, color: d.received ? '#1A6629' : '#8D1D2C', border: '1px solid ' + (d.received ? 'rgba(26,102,41,.3)' : 'rgba(141,29,44,.3)'), borderRadius: 999, padding: '2px 9px' }}>{d.statusLabel}</span>
                    </div>
                  ))}
                </>
              )}
            </div>
            {attached.map((a, ai) => (
              <div key={ai} style={{ pageBreakBefore: 'always', border: '1.5px solid #232220', borderRadius: 12, minHeight: '220mm', display: 'flex', flexDirection: 'column', alignItems: 'center', justifyContent: 'center', textAlign: 'center', padding: 40 }}>
                <div style={{ fontSize: '11px', letterSpacing: '.2em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 700, marginBottom: 18 }}>Pièce jointe — Étape {i + 1} · {stg.name}</div>
                <svg width="56" height="56" viewBox="0 0 24 24" fill="none" stroke="#8D1D2C" strokeWidth={1.4} strokeLinecap="round" strokeLinejoin="round" style={{ marginBottom: 18 }}><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><path d="M14 2v6h6" /></svg>
                <div style={{ fontSize: '22px', letterSpacing: '-.01em', marginBottom: 8 }}>{a.name}</div>
                <div style={{ fontSize: '14px', color: '#5C5950' }}>{a.fileName}</div>
                <div style={{ fontSize: '12px', color: '#B8B2A8', marginTop: 24 }}>Le document PDF est inséré ici dans le dossier relié.</div>
              </div>
            ))}
          </div>
        )
      })}
    </div>
  )
}

/* ================= small pieces ================= */
const eyebrow: React.CSSProperties = { fontSize: '11px', letterSpacing: '.22em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, margin: '0 0 10px' }
const h1: React.CSSProperties = { fontWeight: 400, fontSize: '32px', lineHeight: 1.1, letterSpacing: '-.02em', margin: 0 }

/** Date du dernier mouvement d'un dossier, en millisecondes (0 si inconnue). */
/**
 * Quand ce dossier a-t-il bougé pour la dernière fois ?
 *
 * La PLUS RÉCENTE des trois dates, pas la première renseignée. L'ancienne
 * version prenait `stageChangedAt || lastActivityAt || createdAt` : dès qu'une
 * étape avait été validée un jour, la date d'étape gagnait pour toujours et
 * plus rien ne pouvait rafraîchir le compteur. On relançait un candidat, on
 * lui envoyait trois e-mails, et la fiche affichait toujours « 11 jours sans
 * mouvement » — parce que la seule date lue datait de la dernière validation.
 */
function bouge(c: Candidate): number {
  const quand = (v?: string | null) => {
    const brut = (v ?? '').trim()
    if (!brut) return 0
    const t = new Date(brut.replace(' ', 'T')).getTime()
    return Number.isFinite(t) ? t : 0
  }
  return Math.max(quand(c.stageChangedAt), quand(c.lastActivityAt), quand(c.createdAt))
}

/** Un dossier sans rappel et immobile depuis ce délai est tenu pour dormant. */
const JOURS_DORMANT = 30

/**
 * Vivant ou dormant ?
 *
 * Sur dix contacts, huit ne donnent jamais suite — curiosité, lead mort,
 * quelqu'un qui « regardait ». Ils dormaient au milieu des dossiers qu'on
 * travaille vraiment, et la liste du matin ne voulait plus rien dire.
 *
 * Trois signes suffisent à trancher, sans rien demander à personne : un
 * rappel posé (quelqu'un a prévu d'y revenir), un mouvement récent, ou une
 * étape franchie. Aucun des trois, et le dossier dort.
 */
function estVivant(c: Candidate, aUnRappel: boolean): boolean {
  if (aUnRappel) return true
  if (clamp(c.stageIdx, 99) > 0) return true          // il a dépassé la première étape
  const t = bouge(c)
  if (!t) return false
  return (Date.now() - t) / 86400000 < JOURS_DORMANT
}

/** Où en est cette ligne, en une phrase — ce qui se lit sous les points. */
function ouLigne(c: Candidate, stages: Stage[]): string {
  if (c.closed) return isSuccessClosure(c.closureReason) ? 'Boutique ouverte — parcours terminé' : `Arrêté${c.closureReason ? ' — ' + c.closureReason : ''}`
  const nom = stages[clamp(c.stageIdx, stages.length)]?.name ?? ''
  const t = bouge(c)
  if (!t) return nom
  const j = Math.floor((Date.now() - t) / 86400000)
  if (j <= 1) return `${nom} · depuis aujourd'hui`
  return `${nom} · ${j} jours sans mouvement`
}
const sectionLabel: React.CSSProperties = { fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600 }
const overlay: React.CSSProperties = { position: 'absolute', inset: 0, background: 'rgba(35,34,32,.34)', backdropFilter: 'blur(2px)' }
const drawerPanel: React.CSSProperties = { position: 'absolute', top: 0, right: 0, bottom: 0, width: 'min(1020px,94vw)', background: '#FCFBF8', boxShadow: '-16px 0 40px rgba(28,59,46,.14)', overflowY: 'auto', animation: 'crmSlide .28s ease' }
const drawerHead: React.CSSProperties = { position: 'sticky', top: 0, zIndex: 2, background: 'rgba(252,251,248,.94)', backdropFilter: 'blur(10px)', borderBottom: '1px solid rgba(35,34,32,.08)', padding: '20px 24px', display: 'flex', justifyContent: 'space-between', gap: 14 }
const drawerLabel: React.CSSProperties = { display: 'block', fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 8 }
const drawerInput: React.CSSProperties = { width: '100%', boxSizing: 'border-box', border: '1px solid rgba(35,34,32,.14)', background: '#fff', borderRadius: 10, padding: '11px 13px', color: '#232220', outline: 'none', transition: 'border-color .2s' }
const closeBtn: React.CSSProperties = { width: 34, height: 34, flex: '0 0 auto', borderRadius: 9, border: '1px solid rgba(35,34,32,.12)', background: '#fff', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center' }
const reqBadge: React.CSSProperties = { fontSize: '11px', fontWeight: 600, color: '#8D1D2C', background: '#F9EEF0', borderRadius: 999, padding: '3px 10px', flex: '0 0 auto' }
const optBadge: React.CSSProperties = { fontSize: '11px', fontWeight: 500, color: '#8A847C', background: '#F1ECE4', borderRadius: 999, padding: '3px 10px', flex: '0 0 auto' }
const reqBadgeSm: React.CSSProperties = { fontSize: '10.5px', fontWeight: 600, color: '#8D1D2C', background: '#F9EEF0', borderRadius: 999, padding: '2px 8px' }
const optBadgeSm: React.CSSProperties = { fontSize: '10.5px', fontWeight: 500, color: '#8A847C', background: '#F1ECE4', borderRadius: 999, padding: '2px 8px' }
const notePubBadge: React.CSSProperties = { display: 'inline-flex', alignItems: 'center', gap: 5, fontSize: '10.5px', fontWeight: 600, color: '#1A6629', background: '#E7F2EA', borderRadius: 999, padding: '2px 9px' }
const notePrivBadge: React.CSSProperties = { display: 'inline-flex', alignItems: 'center', gap: 5, fontSize: '10.5px', fontWeight: 600, color: '#8D1D2C', background: '#F9EEF0', borderRadius: 999, padding: '2px 9px' }
const segBase: React.CSSProperties = { flex: 1, textAlign: 'center', border: 'none', cursor: 'pointer', font: 'inherit', fontSize: '12.5px', fontWeight: 600, padding: '8px 10px', borderRadius: 8, transition: 'all .18s', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 6 }
const segOff: React.CSSProperties = { ...segBase, color: '#8A847C', background: 'transparent' }
const arrowBtn = (dis: boolean): React.CSSProperties => ({ width: 26, height: 18, borderRadius: 6, border: '1px solid rgba(35,34,32,.12)', background: '#fff', cursor: dis ? 'default' : 'pointer', color: dis ? '#D8D3CA' : '#8A847C', display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 0 })
const acctItem = (active: boolean): React.CSSProperties => ({ display: 'flex', alignItems: 'center', gap: 11, width: '100%', textAlign: 'left', border: 'none', background: active ? '#F9EEF0' : 'transparent', cursor: 'pointer', borderRadius: 9, padding: '10px 11px', fontSize: '13px', fontWeight: 600, color: active ? ACCENT : '#3A3833', fontFamily: 'inherit', transition: 'background .15s' })

const APRICOT = '#E38A3C'
/* ---- champ de saisie avec recherche (combobox) ----------------------------
 * Un menu déroulant natif devient illisible passé quelques dizaines d'entrées,
 * surtout sur mobile : ici on tape pour filtrer, la liste se réduit en direct.
 * `free` autorise une valeur libre (localisation), sinon seule une entrée de la
 * liste est retenue. */
const searchNorm = (s: string) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '')
function matchesTerms(hay: string, q: string): boolean {
  const terms = searchNorm(q).split(/\s+/).filter(Boolean)
  const h = searchNorm(hay)
  return terms.every((t) => h.includes(t))
}
type PickerOption = { value: string; label: string; hint?: string }
function SearchPicker({ value, onChange, options, placeholder, emptyLabel, free = false, style }: {
  value: string; onChange: (v: string) => void
  options: PickerOption[]; placeholder: string; emptyLabel?: string; free?: boolean
  style: React.CSSProperties
}) {
  const [q, setQ] = useState('')
  const [open, setOpen] = useState(false)
  const box = useRef<HTMLDivElement>(null)
  // Clic en dehors : on referme sans rien changer (le clic sur une entrée est
  // traité avant, via onMouseDown).
  useEffect(() => {
    if (!open) return
    const away = (e: MouseEvent) => { if (box.current && !box.current.contains(e.target as Node)) { setOpen(false); setQ('') } }
    document.addEventListener('mousedown', away)
    return () => document.removeEventListener('mousedown', away)
  }, [open])
  const shown = useMemo(() => {
    const list = q.trim() ? options.filter((o) => matchesTerms(o.label + ' ' + (o.hint ?? ''), q)) : options
    return list.slice(0, 50)
  }, [options, q])
  const pick = (o: PickerOption) => { onChange(o.value); setQ(''); setOpen(false) }
  return (
    <div ref={box} style={{ position: 'relative' }}>
      <div style={{ position: 'relative' }}>
        <span aria-hidden="true" style={{ position: 'absolute', left: 11, top: '50%', transform: 'translateY(-50%)', fontSize: '13px', color: '#8A847C', pointerEvents: 'none' }}>🔎</span>
        <input
          value={open ? q : value}
          onFocus={() => { setOpen(true); setQ('') }}
          onChange={(e) => { setQ(e.target.value); setOpen(true); if (free) onChange(e.target.value) }}
          onKeyDown={(e) => {
            if (e.key === 'Escape') { setOpen(false); setQ('') }
            if (e.key === 'Enter' && open && shown.length > 0) { e.preventDefault(); pick(shown[0]) }
          }}
          placeholder={value || placeholder}
          style={{ ...style, paddingLeft: 32, paddingRight: value ? 34 : 12 }}
        />
        {value && (
          <button onClick={() => { onChange(''); setQ(''); setOpen(false) }} aria-label="Effacer"
            style={{ position: 'absolute', right: 6, top: '50%', transform: 'translateY(-50%)', border: 'none', background: 'none', color: '#8A847C', fontSize: '15px', cursor: 'pointer', padding: '4px 7px', fontFamily: 'inherit' }}>✕</button>
        )}
      </div>
      {open && (
        <div style={{ position: 'absolute', zIndex: 5, left: 0, right: 0, top: 'calc(100% + 4px)', maxHeight: 210, overflowY: 'auto', background: '#fff', border: '1px solid rgba(35,34,32,.14)', borderRadius: 10, boxShadow: '0 8px 24px rgba(28,25,22,.14)' }}>
          {shown.length === 0
            ? <div style={{ padding: '11px 12px', fontSize: '12.5px', color: '#B8B2A8' }}>{emptyLabel ?? 'Aucun résultat'}</div>
            : shown.map((o) => (
              <button key={o.value || '__none'} onMouseDown={(e) => { e.preventDefault(); pick(o) }} className="crm-menuitem"
                style={{ display: 'block', width: '100%', textAlign: 'left', border: 'none', background: 'none', padding: '9px 12px', cursor: 'pointer', fontFamily: 'inherit' }}>
                <span style={{ display: 'block', fontSize: '13.5px', color: '#232220', fontWeight: o.value ? 600 : 400 }}>{o.label}</span>
                {o.hint && <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', marginTop: 1 }}>{o.hint}</span>}
              </button>
            ))}
        </div>
      )}
    </div>
  )
}

/** Note rapide (mobile) : consigner en 10 secondes un appel, une visite, une remarque… */
const NOTE_TYPES = ['📞 Appel', '🏪 Visite', '🤝 Réunion', '💬 Remarque', '📌 Autre']
function QuickNoteModal({ candidates, locations, defaultProspect, onClose, onSaved }: {
  candidates: Candidate[]; locations: AppLocation[]; defaultProspect: string
  onClose: () => void; onSaved: (msg: string) => void
}) {
  const [prospect, setProspect] = useState(defaultProspect)
  const [type, setType] = useState(NOTE_TYPES[0])
  const [loc, setLoc] = useState('')
  const [priv, setPriv] = useState(false)
  const [body, setBody] = useState('')
  const [busy, setBusy] = useState(false)
  // Recherche dans les notes déjà enregistrées (candidat, localisation, contenu).
  // Chargées à la première frappe seulement — inutile de tirer la Messagerie
  // entière si l'utilisateur vient juste consigner un appel.
  const [find, setFind] = useState('')
  const [notes, setNotes] = useState<Message[] | null>(null)
  const [openNote, setOpenNote] = useState<number | null>(null)
  useEffect(() => {
    if (!find.trim() || notes !== null) return
    let alive = true
    void listMessages().then((r) => { if (alive) setNotes(r.messages.filter((m) => m.channel === 'note')) })
    return () => { alive = false }
  }, [find, notes])
  const found = useMemo(() => {
    const q = find.trim()
    if (!q || !notes) return []
    return notes
      .filter((m) => matchesTerms([m.prospect ?? '', m.subject ?? '', m.body, (m.tags ?? []).join(' ')].join(' '), q))
      .slice(0, 8)
  }, [notes, find])
  const lbl: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 5 }
  const inp: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: 'inherit', fontSize: '14px', color: '#232220', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '11px 12px' }
  const save = async () => {
    if (busy || !body.trim()) return
    setBusy(true)
    const typeLabel = type.replace(/^\S+\s/, '')                       // sans l'émoji
    const subject = `Note — ${typeLabel}${loc.trim() ? ' · ' + loc.trim() : ''}`
    const ok = await sendMessage({
      prospect: prospect || null, direction: 'sortant', channel: 'note', subject, body: body.trim(),
      tags: ['Note', typeLabel, priv ? 'Privé' : 'Public'],
    })
    setBusy(false)
    if (ok.ok) onSaved('Note enregistrée' + (prospect ? ` pour ${prospect}` : '') + ' — retrouvez-la dans la Messagerie.')
    else window.alert("Échec de l'enregistrement de la note.")
  }
  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 230, display: 'flex', alignItems: 'flex-end', justifyContent: 'center' }}>
      <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(28,25,22,.5)', backdropFilter: 'blur(2px)' }} />
      <div className="crm-sheet" style={{ position: 'relative', width: 'min(560px, 100vw)', maxHeight: '92vh', overflowY: 'auto', background: '#FCFBF8', borderRadius: '18px 18px 0 0', padding: '18px 18px 22px', boxShadow: '0 -12px 40px rgba(28,25,22,.3)', animation: 'crmUp .22s ease' }}>
        <div style={{ width: 40, height: 4, borderRadius: 4, background: 'rgba(35,34,32,.14)', margin: '0 auto 14px' }} />
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 14 }}>
          <div style={{ fontSize: '17px', fontWeight: 700, color: '#232220' }}>✏️ Note rapide</div>
          <button onClick={onClose} aria-label="Fermer" style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, width: 34, height: 34, cursor: 'pointer', fontFamily: 'inherit' }}>✕</button>
        </div>
        <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
          {/* Retrouver une note déjà consignée — sans quitter la modale. */}
          <div>
            <div style={{ position: 'relative' }}>
              <span aria-hidden="true" style={{ position: 'absolute', left: 11, top: '50%', transform: 'translateY(-50%)', fontSize: '13px', color: '#8A847C', pointerEvents: 'none' }}>🔎</span>
              <input value={find} onChange={(e) => { setFind(e.target.value); setOpenNote(null) }}
                placeholder="Rechercher une note existante (candidat, lieu, contenu…)"
                style={{ ...inp, background: '#fff', paddingLeft: 32, paddingRight: find ? 34 : 12 }} />
              {find && (
                <button onClick={() => { setFind(''); setOpenNote(null) }} aria-label="Effacer la recherche"
                  style={{ position: 'absolute', right: 6, top: '50%', transform: 'translateY(-50%)', border: 'none', background: 'none', color: '#8A847C', fontSize: '15px', cursor: 'pointer', padding: '4px 7px', fontFamily: 'inherit' }}>✕</button>
              )}
            </div>
            {find.trim() && (
              <div style={{ marginTop: 6, border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, background: '#fff', maxHeight: 240, overflowY: 'auto' }}>
                {notes === null
                  ? <div style={{ padding: '11px 12px', fontSize: '12.5px', color: '#B8B2A8' }}>Recherche…</div>
                  : found.length === 0
                    ? <div style={{ padding: '11px 12px', fontSize: '12.5px', color: '#B8B2A8' }}>Aucune note ne correspond.</div>
                    : found.map((m) => (
                      <button key={m.id} onClick={() => setOpenNote(openNote === m.id ? null : m.id)} className="crm-menuitem"
                        style={{ display: 'block', width: '100%', textAlign: 'left', border: 'none', background: 'none', borderBottom: '1px solid rgba(35,34,32,.06)', padding: '9px 12px', cursor: 'pointer', fontFamily: 'inherit' }}>
                        <span style={{ display: 'block', fontSize: '13px', fontWeight: 600, color: '#232220' }}>{m.subject || 'Note'}</span>
                        <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', marginTop: 1 }}>
                          {[m.prospect || 'Sans candidat', m.createdAt?.slice(0, 10), m.createdBy].filter(Boolean).join(' · ')}
                        </span>
                        <span style={{ display: 'block', fontSize: '12.5px', color: '#5C5950', marginTop: 4, lineHeight: 1.45, ...(openNote === m.id ? { whiteSpace: 'pre-wrap' } : { overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }) }}>{m.body}</span>
                      </button>
                    ))}
              </div>
            )}
          </div>
          <div style={{ height: 1, background: 'rgba(35,34,32,.1)' }} />
          <div>
            <label style={lbl}>Type</label>
            <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
              {NOTE_TYPES.map((t) => (
                <button key={t} onClick={() => setType(t)} style={{ border: '1px solid ' + (type === t ? ACCENT : 'rgba(35,34,32,.16)'), background: type === t ? '#F9EEF0' : '#fff', color: type === t ? ACCENT : '#5C5950', borderRadius: 999, padding: '8px 13px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>{t}</button>
              ))}
            </div>
          </div>
          <div>
            <label style={lbl}>Candidat (facultatif — la note sera reliée à sa fiche)</label>
            <SearchPicker value={prospect} onChange={setProspect} style={inp}
              placeholder="Taper un nom, un e-mail, une localisation…"
              emptyLabel="Aucun candidat ne correspond"
              options={candidates.map((c) => ({
                value: c.name, label: c.name,
                hint: [c.email, c.zone, c.closed ? 'dossier clôturé' : null].filter(Boolean).join(' · '),
              }))} />
          </div>
          <div>
            <label style={lbl}>Localisation (facultatif)</label>
            <SearchPicker value={loc} onChange={setLoc} free style={inp}
              placeholder="ex. Centrale, Magasin Pilote, visio…"
              emptyLabel="Aucun emplacement — le texte saisi sera conservé"
              options={locations.map((l) => ({ value: locationText(l), label: l.label || locationText(l), hint: l.address }))} />
          </div>
          <div>
            <label style={lbl}>Visibilité</label>
            <div style={{ display: 'flex', gap: 6 }}>
              <button onClick={() => setPriv(false)} style={{ flex: 1, border: '1px solid ' + (!priv ? ACCENT : 'rgba(35,34,32,.16)'), background: !priv ? '#F9EEF0' : '#fff', color: !priv ? ACCENT : '#5C5950', borderRadius: 10, padding: '10px 0', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>🌐 Public (équipe)</button>
              <button onClick={() => setPriv(true)} style={{ flex: 1, border: '1px solid ' + (priv ? ACCENT : 'rgba(35,34,32,.16)'), background: priv ? '#F9EEF0' : '#fff', color: priv ? ACCENT : '#5C5950', borderRadius: 10, padding: '10px 0', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>🔒 Privé (étiquette)</button>
            </div>
          </div>
          <div>
            <label style={lbl}>Note</label>
            <textarea autoFocus rows={4} style={{ ...inp, resize: 'vertical', lineHeight: 1.5 }} value={body} onChange={(e) => setBody(e.target.value)} placeholder="ex. Appel avec le candidat : très motivé, relancer la banque avant vendredi…" />
          </div>
          <button onClick={save} disabled={busy || !body.trim()} style={{ border: 'none', background: ACCENT, color: '#fff', borderRadius: 999, padding: '14px 0', fontSize: '14.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', opacity: (busy || !body.trim()) ? 0.6 : 1 }}>{busy ? 'Enregistrement…' : 'Enregistrer la note'}</button>
          <div style={{ fontSize: '11.5px', color: '#B8B2A8', textAlign: 'center' }}>La note est consignée dans la Messagerie (étiquette « Note ») et dans le fil d'activité du candidat.</div>
        </div>
      </div>
    </div>
  )
}

/** Formulaire de saisie manuelle d'un candidat — même UX/CSS que la fiche candidat.
 *  Le candidat démarre d'office à la 1re étape et suit tout le parcours ; la date
 *  de création est le jour de l'encodage (posée par le serveur). Pas de statut. */
/**
 * Nouveau candidat, en trois temps : qui · où · et après.
 *
 * Le formulaire d'origine se terminait dans le vide — le candidat existait,
 * mais rien n'était décidé, et il fallait penser à rouvrir sa fiche pour le
 * classer puis lui écrire. Le dernier écran porte la décision et annonce ses
 * conséquences avant qu'on valide.
 *
 * Les écrans sont masqués, pas démontés : revenir en arrière ne perd rien.
 */
function AddCandidateModal({ campaigns, stages, zones, onClose, onCreated }: {
  campaigns: Campaign[]; stages: Stage[]
  /** Emplacements actifs — mêmes intitulés que la fiche et que la landing. */
  zones: string[]
  /** `envoyerMail` : proposer l'e-mail de la 1re étape après création. */
  onClose: () => void; onCreated: (c: Candidate, envoyerMail: boolean) => void
}) {
  const [step, setStep] = useState<0 | 1 | 2>(0)
  const [firstName, setFirstName] = useState('')
  const [lastName, setLastName] = useState('')
  const [email, setEmail] = useState('')
  const [phone, setPhone] = useState('')
  const [postalCode, setPostalCode] = useState('')
  const [zone, setZone] = useState('')
  const [source, setSource] = useState('')
  const [campaignId, setCampaignId] = useState<string>('')
  const [gender, setGender] = useState('')
  const [ageBracket, setAgeBracket] = useState('')
  const [notes, setNotes] = useState('')
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')
  /** L'étape où la fiche va naître — celle dont l'e-mail sera proposé. */
  const firstStage = stages[0]?.name ?? 'Première étape'
  // Champs alignés sur la fiche candidat : mêmes drawerInput + classe crm-in, mêmes intitulés.
  const field: React.CSSProperties = { ...drawerInput, fontSize: '14px' }
  const selField: React.CSSProperties = { ...field, appearance: 'auto', cursor: 'pointer' }
  const lbl: React.CSSProperties = { ...sectionLabel, display: 'block', marginBottom: 7 }
  // Rattacher une campagne pré-remplit la source avec sa plateforme si vide.
  const onCampaign = (v: string) => {
    setCampaignId(v)
    if (v && !source) { const c = campaigns.find((k) => String(k.id) === v); if (c?.platform) setSource(c.platform) }
  }
  const submit = async (envoyerMail = false) => {
    if (busy) return
    if (!firstName.trim() && !lastName.trim()) { setStep(0); setErr('Renseignez au moins un prénom ou un nom.'); return }
    setBusy(true); setErr('')
    // Étape 0 imposée + date d'encodage côté serveur (createdAt non transmis).
    const c = await createCandidate({
      firstName: firstName.trim(), lastName: lastName.trim(), email: email.trim(), phone: phone.trim(),
      postalCode: postalCode.trim(),
      source: source.trim(), campaignId: campaignId ? Number(campaignId) : null,
      // Localisation facultative : « En attente » tant qu'elle n'est pas décidée.
      zone: zone.trim(), stageIdx: 0, notes: notes.trim(),
      gender, ageBracket,
    })
    setBusy(false)
    if (c) onCreated(c, envoyerMail && !!email.trim()); else setErr("Échec de l'enregistrement. Vérifiez votre connexion et réessayez.")
  }
  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 230, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20 }}>
      <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(28,25,22,.5)', backdropFilter: 'blur(2px)' }} />
      <div style={{ position: 'relative', width: 'min(600px, 96vw)', maxHeight: '90vh', overflowY: 'auto', background: '#FCFBF8', borderRadius: 18, padding: '22px 22px 24px', boxShadow: '0 24px 60px rgba(28,25,22,.34)', animation: 'crmUp .22s ease', fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: '#232220', WebkitFontSmoothing: 'antialiased' }}>
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 4 }}>
          <div style={{ fontSize: '21px', fontWeight: 400, letterSpacing: '-.01em', color: '#232220' }}>Nouveau candidat</div>
          <button onClick={onClose} aria-label="Fermer" style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, width: 34, height: 34, cursor: 'pointer', fontFamily: 'inherit' }}>✕</button>
        </div>
        <div style={{ display: 'flex', alignItems: 'center', margin: '14px 0 18px' }}>
          {(['Qui', 'Où', 'Et après'] as const).map((t, i) => (
            <span key={t} style={{ display: 'contents' }}>
              {i > 0 && <span style={{ flex: 1, height: 1, background: 'rgba(35,34,32,.14)', margin: '0 9px' }} />}
              <button onClick={() => i < step && setStep(i as 0 | 1 | 2)}
                style={{ display: 'inline-flex', alignItems: 'center', gap: 7, border: 'none', background: 'none', padding: 0, fontFamily: 'inherit', fontSize: '11.5px', fontWeight: 600, whiteSpace: 'nowrap', cursor: i < step ? 'pointer' : 'default', color: i === step ? '#232220' : i < step ? '#5C5950' : '#B8B2A8' }}>
                <span style={{ width: 19, height: 19, borderRadius: '50%', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: '10.5px', fontWeight: 700, background: i === step ? ACCENT : i < step ? '#E7F2EA' : '#E4DFD6', color: i === step ? '#fff' : i < step ? '#1A6629' : '#8A847C' }}>{i < step ? '✓' : i + 1}</span>
                {t}
              </button>
            </span>
          ))}
        </div>
        <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
          <div style={{ display: step === 0 ? 'flex' : 'none', gap: 12, flexWrap: 'wrap' }}>
            <div style={{ flex: 1, minWidth: 150 }}><label style={lbl}>Prénom</label><input className="crm-in" autoFocus style={field} value={firstName} onChange={(e) => setFirstName(e.target.value)} placeholder="Marie" /></div>
            <div style={{ flex: 1, minWidth: 150 }}><label style={lbl}>Nom</label><input className="crm-in" style={field} value={lastName} onChange={(e) => setLastName(e.target.value)} placeholder="Dupont" /></div>
          </div>
          <div style={{ display: step === 0 ? 'flex' : 'none', gap: 12, flexWrap: 'wrap' }}>
            <div style={{ flex: 1, minWidth: 150 }}><label style={lbl}>E-mail</label><input className="crm-in" type="email" style={field} value={email} onChange={(e) => setEmail(e.target.value)} placeholder="marie.dupont@email.be" /></div>
            <div style={{ flex: 1, minWidth: 150 }}><label style={lbl}>Téléphone</label><input className="crm-in" style={field} value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="+32 4 …" /></div>
            <div style={{ flex: '0 1 130px', minWidth: 110 }}><label style={lbl}>Code postal</label><input className="crm-in" inputMode="numeric" maxLength={12} style={field} value={postalCode} onChange={(e) => setPostalCode(e.target.value)} placeholder="1435" /></div>
          </div>
          {/* Profil : mêmes badges que la fiche candidat (re-cliquer désélectionne). */}
          {(() => {
            const chipStyle = (on: boolean): React.CSSProperties => ({
              border: '1px solid ' + (on ? ACCENT : 'rgba(35,34,32,.15)'), background: on ? ACCENT : '#fff', color: on ? '#fff' : '#5C5950',
              borderRadius: 999, padding: '6px 13px', fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', flex: '0 0 auto',
            })
            return (
              <div style={{ display: step === 0 ? 'flex' : 'none', gap: 12, flexWrap: 'wrap' }}>
                <div style={{ flex: '0 0 auto' }}>
                  <label style={lbl}>Sexe</label>
                  <div style={{ display: 'flex', gap: 6 }}>
                    {([['homme', 'Homme'], ['femme', 'Femme']] as const).map(([v, txt]) => (
                      <button key={v} onClick={() => setGender(gender === v ? '' : v)} style={chipStyle(gender === v)}>{txt}</button>
                    ))}
                  </div>
                </div>
                <div style={{ flex: 1, minWidth: 220 }}>
                  <label style={lbl}>Tranche d'âge</label>
                  <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                    {AGE_BRACKETS.map((b) => (
                      <button key={b} onClick={() => setAgeBracket(ageBracket === b ? '' : b)} style={chipStyle(ageBracket === b)}>{b}</button>
                    ))}
                  </div>
                </div>
              </div>
            )
          })()}
          {/* Dernier écran : ce qui va se passer, en clair. Plus de priorité —
              elle datait un rappel automatique dont personne ne voulait, et
              obligeait à classer quelqu'un qu'on n'a pas encore appelé. Les
              rappels se posent à la main, quand on sait quoi en faire. */}
          <div style={{ display: step === 2 ? undefined : 'none' }}>
            <div style={{ fontSize: '15px', fontWeight: 600, marginBottom: 3 }}>Et maintenant ?</div>
            <div style={{ fontSize: '12px', color: '#8A847C', lineHeight: 1.55, marginBottom: 12 }}>
              {[firstName, lastName].filter(Boolean).join(' ') || 'Ce candidat'}{email ? ` · ${email}` : ''} · {zone || 'localisation en attente'}
            </div>
            <div style={{ background: '#F9F8F5', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '13px 15px' }}>
              <div style={{ fontSize: '12.5px', fontWeight: 700, marginBottom: 5 }}>Ce qui va se passer</div>
              <div style={{ display: 'flex', gap: 11, padding: '5px 0', fontSize: '12.5px', color: '#5C5950', lineHeight: 1.55 }}>
                <span style={{ width: 8, height: 8, borderRadius: '50%', background: ACCENT, marginTop: 6, flex: '0 0 auto' }} />
                <div>Sa ligne démarre à l'étape 1 <b>« {firstStage} »</b> — visible dans <b>Parcours</b>.</div>
              </div>
              <div style={{ display: 'flex', gap: 11, padding: '5px 0', fontSize: '12.5px', color: '#5C5950', lineHeight: 1.55 }}>
                <span style={{ width: 8, height: 8, borderRadius: '50%', background: '#B8B2A8', marginTop: 6, flex: '0 0 auto' }} />
                <div>{email
                  ? <>L'e-mail de cette étape vous est <b>proposé à la relecture</b> — rien ne part sans vous.</>
                  : <>Sans e-mail, aucun message ne peut partir. Vous pourrez l'ajouter depuis sa ligne.</>}</div>
              </div>
            </div>
          </div>
          <div style={{ display: step === 1 ? 'flex' : 'none', gap: 12, flexWrap: 'wrap' }}>
            <div style={{ flex: 1, minWidth: 150 }}>
              <label style={lbl}>Source / provenance</label>
              <input className="crm-in" list="add-cand-sources" style={field} value={source} onChange={(e) => setSource(e.target.value)} placeholder="Facebook, Google, Référence…" />
              <datalist id="add-cand-sources">{CANDIDATE_SOURCES.map((s) => <option key={s} value={s} />)}</datalist>
            </div>
            <div style={{ flex: 1, minWidth: 150 }}>
              <label style={lbl}>Campagne marketing</label>
              <select className="crm-in" style={selField} value={campaignId} onChange={(e) => onCampaign(e.target.value)}>
                <option value="">— Aucune campagne —</option>
                {campaigns.map((c) => <option key={c.id} value={c.id}>{c.name}{c.platform ? ` · ${c.platform}` : ''}</option>)}
              </select>
              {campaigns.length === 0 && <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 5 }}>Aucune campagne — créez-en dans Paramètres → Campagnes marketing.</div>}
            </div>
          </div>
          {/* Localisation souhaitée. Facultative : elle se décide souvent à
              l'appel, et la fiche reste l'endroit où la corriger. Mais quand
              le contact l'a déjà dite — formulaire du site, salon, appel
              entrant — la retaper plus tard n'a aucun intérêt. */}
          <div style={{ display: step === 1 ? undefined : 'none' }}>
            <label style={lbl}>Localisation souhaitée</label>
            <select className="crm-in" style={selField} value={zone} onChange={(e) => setZone(e.target.value)}>
              <option value="">— En attente (à décider à l'appel) —</option>
              {zones.map((z) => <option key={z} value={z}>{z}</option>)}
            </select>
            {zones.length === 0 && <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 5 }}>Aucun emplacement actif — créez-en dans l'écran Emplacements.</div>}
          </div>
          <div style={{ display: step === 1 ? undefined : 'none' }}>
            <label style={lbl}>Notes</label>
            <textarea className="crm-in" rows={3} style={{ ...field, resize: 'vertical', lineHeight: 1.5 }} value={notes} onChange={(e) => setNotes(e.target.value)} placeholder="Contexte, premier échange, prochaine action…" />
          </div>
          {err && <div style={{ fontSize: '12.5px', color: '#9B2C2C', fontWeight: 500 }}>⚠ {err}</div>}
          {(() => {
            const ghost: React.CSSProperties = { border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '12px 20px', fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', flex: '0 0 auto' }
            const cta = (on: boolean): React.CSSProperties => ({ flex: 1, border: 'none', background: on ? ACCENT : '#C7C1B6', color: '#fff', borderRadius: 999, padding: '13px 18px', fontSize: '14px', fontWeight: 600, cursor: on ? 'pointer' : 'default', fontFamily: 'inherit' })
            // L'e-mail proposé à l'encodage est celui de la 1re ÉTAPE, jamais
            // celui de la priorité : le modèle de priorité (« le dossier à
            // compléter ») suppose un appel déjà passé, et partait ici en
            // guise de premier contact. Il reste proposé au bon moment —
            // quand le rappel de premier contact est marqué traité.
            const st0 = stages[0]
            const canMail = !!email.trim() && (!!(st0?.subject ?? '').trim() || !!(st0?.body ?? '').trim())
            return (
              <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
                {step > 0 && <button onClick={() => setStep((step - 1) as 0 | 1)} style={ghost}>‹ Retour</button>}
                {step === 0 && <button className="crm-cta" onClick={() => { setErr(''); if (!firstName.trim() && !lastName.trim()) { setErr('Renseignez au moins un prénom ou un nom.'); return } setStep(1) }} style={cta(true)}>Continuer →</button>}
                {step === 1 && <button className="crm-cta" onClick={() => { setErr(''); setStep(2) }} style={cta(true)}>Continuer →</button>}
                {step === 2 && (
                  <>
                    <button className="crm-cta" onClick={() => submit(canMail)} disabled={busy} style={cta(!busy)}>
                      {busy ? 'Enregistrement…' : canMail ? `Créer & relire l'e-mail « ${firstStage} » →` : 'Créer le candidat'}
                    </button>
                    {canMail && <button onClick={() => submit(false)} disabled={busy} style={ghost}>Créer sans e-mail</button>}
                  </>
                )}
              </div>
            )
          })()}
        </div>
      </div>
    </div>
  )
}

function Tab({ active, onClick, icon, children, notify, count }: { active: boolean; onClick: () => void; icon: React.ReactNode; children: React.ReactNode; notify?: boolean; count?: number }) {
  const badge = !active && !!count && count > 0
  const color = active ? ACCENT : badge ? ACCENT : notify ? APRICOT : '#8A847C'
  return <button className="crm-tab" data-active={active || undefined} onClick={onClick} style={{ display: 'inline-flex', alignItems: 'center', gap: 7, border: 'none', background: active ? '#fff' : 'transparent', cursor: 'pointer', font: 'inherit', fontSize: '13px', fontWeight: 600, padding: '8px 15px', borderRadius: 9, whiteSpace: 'nowrap', color, boxShadow: active ? '0 1px 3px rgba(35,34,32,.12)' : 'none', transition: 'color .2s,background .2s,box-shadow .2s' }}>
    <span style={{ position: 'relative', display: 'inline-flex' }}>
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.7} strokeLinecap="round" strokeLinejoin="round">{icon}</svg>
      {notify && !active && !badge && <span style={{ position: 'absolute', top: -3, right: -4, width: 8, height: 8, borderRadius: '50%', background: APRICOT, border: '1.5px solid #F1ECE4' }} />}
      {badge && (
        <span
          title={count === 1 ? '1 nouveau candidat' : `${count} nouveaux candidats`}
          style={{ position: 'absolute', top: -7, right: -9, minWidth: 17, height: 17, padding: '0 4px', boxSizing: 'border-box', borderRadius: 999, background: ACCENT, color: '#fff', fontSize: '10.5px', fontWeight: 700, lineHeight: 1, display: 'flex', alignItems: 'center', justifyContent: 'center', border: '1.5px solid #F1ECE4' }}
        >{count > 99 ? '99+' : count}</span>
      )}
    </span>
    {children}
  </button>
}

/**
 * Réponses du candidat aux questionnaires de son parcours. Lecture seule : le
 * consultant voit ce qui a été répondu, sans pouvoir le réécrire à sa place.
 */
function CandidateFormAnswers({ email }: { email: string }) {
  const [sets, setSets] = useState<FormAnswerSet[]>([])
  useEffect(() => { if (email) listFormAnswers(email).then(setSets); else setSets([]) }, [email])
  if (!sets.length) return null
  return (
    <section style={{ marginBottom: 22 }}>
      <SectionHead icon={<><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2" /><rect x="9" y="3" width="6" height="4" rx="1" /><path d="M9 12h6M9 16h4" /></>}>Réponses aux questionnaires</SectionHead>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
        {sets.map((s) => (
          <div key={s.formId} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '13px 15px' }}>
            <div style={{ display: 'flex', alignItems: 'baseline', gap: 8, flexWrap: 'wrap', marginBottom: 10 }}>
              <span style={{ fontSize: '13.5px', fontWeight: 600, color: '#232220' }}>{s.formName}</span>
              <span style={{ fontSize: '11.5px', color: '#8A847C' }}>répondu le {frDateTime(s.submittedAt)}</span>
            </div>
            <div style={{ display: 'flex', flexDirection: 'column', gap: 9 }}>
              {s.answers.map((a, i) => (
                <div key={i}>
                  <div style={{ fontSize: '11.5px', color: '#8A847C', marginBottom: 2 }}>{a.label}</div>
                  <div style={{ fontSize: '13px', color: '#232220', lineHeight: 1.5, whiteSpace: 'pre-wrap' }}>
                    {a.value.trim() !== '' ? a.value : <span style={{ color: '#B8B2A8' }}>— sans réponse —</span>}
                  </div>
                </div>
              ))}
            </div>
          </div>
        ))}
      </div>
    </section>
  )
}
const frDateTime = (v: string) => {
  const d = new Date((v || '').replace(' ', 'T'))
  return isNaN(d.getTime()) ? v : d.toLocaleDateString('fr-BE', { day: '2-digit', month: 'long', year: 'numeric' })
}

const GCAL_COLORS: { id: number; hex: string; name: string }[] = [
  { id: 1, hex: '#7986CB', name: 'Lavande' }, { id: 2, hex: '#33B679', name: 'Sauge' },
  { id: 3, hex: '#8E24AA', name: 'Raisin' }, { id: 4, hex: '#E67C73', name: 'Flamant' },
  { id: 5, hex: '#F6BF26', name: 'Banane' }, { id: 6, hex: '#F4511E', name: 'Mandarine' },
  { id: 7, hex: '#039BE5', name: 'Paon' }, { id: 8, hex: '#616161', name: 'Graphite' },
  { id: 9, hex: '#3F51B5', name: 'Myrtille' }, { id: 10, hex: '#0B8043', name: 'Basilic' },
  { id: 11, hex: '#D50000', name: 'Tomate' },
]
function ApptColorPicker({ name, settings, onSettings }: { name: string; settings: AiSettings | null; onSettings: (s: AiSettings) => void }) {
  const current = settings?.apptColors?.[name]
  const pick = async (id: number | null) => {
    const map: Record<string, number> = { ...(settings?.apptColors ?? {}) }
    if (id == null) delete map[name]; else map[name] = id
    const r = await saveSettings({ apptColors: map })
    if (r) onSettings(r)
  }
  return (
    <div style={{ display: 'flex', alignItems: 'center', gap: 7, flexWrap: 'wrap', marginBottom: 16 }}>
      <span style={{ fontSize: '12px', color: '#8A847C', fontWeight: 500, marginRight: 3 }}>Couleur agenda</span>
      {GCAL_COLORS.map((c) => (
        <button key={c.id} title={c.name} onClick={() => pick(c.id)} aria-label={c.name}
          style={{ width: 22, height: 22, borderRadius: '50%', background: c.hex, border: current === c.id ? '2.5px solid #232220' : '2px solid #fff', boxShadow: '0 0 0 1px rgba(35,34,32,.15)', cursor: 'pointer', padding: 0, flex: '0 0 auto' }} />
      ))}
      <button onClick={() => pick(null)} title="Couleur automatique (par défaut)"
        style={{ fontSize: '11px', fontWeight: 600, color: current == null ? '#232220' : '#8A847C', background: current == null ? '#F1ECE4' : 'none', border: '1px solid rgba(35,34,32,.14)', borderRadius: 999, padding: '3px 11px', cursor: 'pointer' }}>Auto</button>
    </div>
  )
}

/** Bulle d'aide réutilisable — petit « i » qui déplie une explication du process. */
function Help({ title, children, align = 'left' }: { title?: string; children: React.ReactNode; align?: 'left' | 'right' }) {
  const [open, setOpen] = useState(false)
  return (
    <span style={{ position: 'relative', display: 'inline-flex', verticalAlign: 'middle' }}>
      <button onClick={() => setOpen((v) => !v)} title="Aide" aria-label="Aide" style={{ width: 19, height: 19, borderRadius: '50%', border: '1px solid ' + (open ? ACCENT : 'rgba(35,34,32,.28)'), background: open ? ACCENT : '#fff', color: open ? '#fff' : '#8A847C', cursor: 'pointer', fontSize: '11.5px', fontWeight: 700, fontStyle: 'italic', fontFamily: 'Georgia,serif', lineHeight: 1, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', padding: 0 }}>i</button>
      {open && (
        <>
          <span onClick={() => setOpen(false)} style={{ position: 'fixed', inset: 0, zIndex: 79 }} />
          <span style={{ position: 'absolute', top: 'calc(100% + 8px)', [align]: 0, zIndex: 80, width: 'min(360px, 82vw)', background: '#fff', border: '1px solid rgba(35,34,32,.12)', borderRadius: 12, boxShadow: '0 12px 32px rgba(28,26,24,.16)', padding: '13px 15px', fontSize: '12.5px', lineHeight: 1.6, color: '#5C5950', fontWeight: 400, textAlign: 'left' }}>
            {title && <span style={{ display: 'block', fontWeight: 700, color: '#232220', marginBottom: 5 }}>{title}</span>}
            {children}
          </span>
        </>
      )}
    </span>
  )
}

/** Bouton étoile pour épingler / désépingler une annotation. Plein = épinglée. */
function StarToggle({ on, onClick }: { on: boolean; onClick: () => void }) {
  return (
    <button onClick={onClick} title={on ? 'Retirer l’épingle (renvoie la note dans le fil d’activité)' : 'Épingler cette note en haut de la fiche'}
      style={{ flex: '0 0 auto', border: 'none', background: 'none', cursor: 'pointer', padding: 2, lineHeight: 0, color: on ? '#E0A81E' : '#C9C3B8' }}>
      <svg width="15" height="15" viewBox="0 0 24 24" fill={on ? 'currentColor' : 'none'} stroke="currentColor" strokeWidth={1.7} strokeLinecap="round" strokeLinejoin="round"><path d="M12 2l2.9 6.3 6.9.8-5.1 4.7 1.4 6.8L12 17.8 5.9 20.6l1.4-6.8L2.2 9.1l6.9-.8z" /></svg>
    </button>
  )
}

/** Notes épinglées (★) — mises à part du fil d'activité. Retirer l'étoile
 *  renvoie la note dans le fil. Les autres annotations vivent dans le fil
 *  d'activité (voir CandidateTimeline). */
function PinnedNotes({ notes, onToggleStar }: { notes: Note[]; onToggleStar: (idx: number) => void }) {
  const pinned = notes.map((n, i) => ({ n, i })).filter((x) => x.n.starred)
  if (pinned.length === 0) return null
  return (
    <section style={{ marginBottom: 22 }}>
      <SectionHead icon={<><path d="M12 2l2.9 6.3 6.9.8-5.1 4.7 1.4 6.8L12 17.8 5.9 20.6l1.4-6.8L2.2 9.1l6.9-.8z" /></>}>Notes épinglées</SectionHead>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
        {pinned.map(({ n, i }) => (
          <div key={i} style={{ background: '#FFFDF5', border: '1px solid rgba(224,168,30,.32)', borderRadius: 12, padding: '11px 13px' }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 5 }}>
              {n.type === 'appel' && <CallDot ok={n.subType === 'repondu'} size={20} />}
              <span style={{ fontSize: '12px', fontWeight: 600, color: '#232220' }}>{n.author}</span>
              <span style={{ fontSize: '11px', color: '#B8B2A8' }}>{n.date}</span>
              <span style={{ flex: 1 }} />
              <span style={n.private ? notePrivBadge : notePubBadge}>{n.private ? <><LockTiny />Privée</> : <><EyeTiny />Publique</>}</span>
              <StarToggle on onClick={() => onToggleStar(i)} />
            </div>
            <div style={{ fontSize: '13px', lineHeight: 1.5, color: '#5C5950' }}>{n.text}</div>
          </div>
        ))}
      </div>
    </section>
  )
}

/** Fil d'activité (e-mails, rendez-vous) regroupé par étape du parcours, en
 *  sections repliables. Un e-mail est rattaché à l'étape dont il porte le nom
 *  en tag (les e-mails d'étape le portent) ; sinon il tombe dans « Hors étape ».
 *  Les rendez-vous suivent l'étape du candidat au moment où on l'ouvre. */
type TimelineItem = { icon: string; title: string; sub: string; when: string; sort: number; stage: number; note?: { idx: number; private: boolean }; call?: boolean }

/** Le fil d'un dossier, à plat et trié du plus récent au plus ancien.
 *  Extrait de CandidateTimeline pour que le ruban de décision montre
 *  EXACTEMENT le même fil, en plus court — deux lectures d'une seule vérité. */
function timelineItems(messages: Message[], appointments: Appointment[], notes: Note[], stages: Stage[], currentStage: number): TimelineItem[] {
  const fmt = (t: number) => new Date(t).toLocaleDateString('fr-BE', { day: '2-digit', month: 'short', year: '2-digit' }) + ' · ' + new Date(t).toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })
  type Item = TimelineItem
  const items: Item[] = []
  const stageOf = (tags?: string[]) => {
    if (!tags) return -1
    for (let i = 0; i < stages.length; i++) if (tags.includes(stages[i].name)) return i
    return -1
  }
  for (const m of messages) {
    const t = new Date((m.createdAt || '').replace(' ', 'T')).getTime(); const inb = m.direction === 'entrant'
    // Un e-mail parti par un modèle de priorité porte son étiquette : on le dit,
    // sans quoi il se confond avec un e-mail d'étape dans le fil.
    const prio = (m.tags ?? []).find((x) => /^Priorité [ABCD]$/.test(x))
    // Un SMS n'est pas un e-mail : il est consigné par la route /sms avec
    // l'étiquette « SMS ». Le dire, sinon il se lit « E-mail envoyé » et
    // personne ne sait plus par quel canal le candidat a été touché.
    const isSms = (m.tags ?? []).includes('SMS')
    items.push({
      icon: isSms ? '📱' : inb ? '📥' : prio ? '🎯' : '📤',
      title: m.subject || '(sans objet)',
      sub: isSms ? 'SMS envoyé' : inb ? 'E-mail reçu' : prio ? `E-mail envoyé · modèle ${prio}` : 'E-mail envoyé',
      when: isFinite(t) ? fmt(t) : '', sort: isFinite(t) ? t : 0, stage: stageOf(m.tags),
    })
  }
  for (const a of appointments) {
    const t = new Date((a.startsAt || '').replace(' ', 'T')).getTime()
    const parts = ['Rendez-vous · ' + apptTypeLabel(a.apptType)]
    if (a.hostName) parts.push('accueil : ' + a.hostName)
    if (a.status === 'annule') parts.push('annulé')
    items.push({ icon: APPT_TYPES.find((x) => x.value === a.apptType)?.icon ?? '🗓', title: a.title, sub: parts.join(' · '), when: isFinite(t) ? fmt(t) : '', sort: isFinite(t) ? t : 0, stage: currentStage })
  }
  // Annotations NON épinglées : elles vivent dans le fil, à l'étape à laquelle
  // elles sont rattachées (sinon « Hors étape »). Faute d'horodatage fiable, on
  // les place en tête de leur groupe, la plus récente d'abord (cd.notes est déjà
  // trié du plus récent au plus ancien). Les épinglées restent à part.
  notes.forEach((n, gi) => {
    if (n.starred) return
    const stage = (n.stageIdx != null && stages[n.stageIdx]) ? n.stageIdx : -1
    const isCall = n.type === 'appel'
    items.push({
      icon: isCall ? '' : '📝',
      // Appel : libellé court sur une ligne (le détail complet reste dans la note).
      title: isCall ? (n.subType === 'repondu' ? 'Appel — réponse obtenue' : 'Appel — pas de réponse') : n.text,
      sub: `${isCall ? 'Appel' : 'Note'} · ${n.author}${n.private ? ' · privée' : ''} · ${n.date}`,
      when: '', sort: 9e15 - gi, stage, note: { idx: gi, private: n.private }, call: isCall ? n.subType === 'repondu' : undefined,
    })
  })
  items.sort((x, y) => y.sort - x.sort)
  return items
}

/** Fil d'activité (e-mails, rendez-vous) regroupé par étape du parcours, en
 *  sections repliables. Un e-mail est rattaché à l'étape dont il porte le nom
 *  en tag (les e-mails d'étape le portent) ; sinon il tombe dans « Hors étape ».
 *  Les rendez-vous suivent l'étape du candidat au moment où on l'ouvre. */
function CandidateTimeline({ messages, appointments, notes, stages, currentStage, onToggleStar }: { messages: Message[]; appointments: Appointment[]; notes: Note[]; stages: Stage[]; currentStage: number; onToggleStar: (idx: number) => void }) {
  type Item = TimelineItem
  const items = timelineItems(messages, appointments, notes, stages, currentStage)
  if (items.length === 0) return null
  // Groupes : une étape par bloc (celles qui ont de l'activité), plus « Hors étape ».
  const groups: { key: string; title: string; items: Item[] }[] = []
  stages.forEach((st, i) => {
    const its = items.filter((it) => it.stage === i)
    if (its.length) groups.push({ key: 's' + i, title: `Étape ${i + 1} · ${st.name}`, items: its })
  })
  const loose = items.filter((it) => it.stage < 0)
  if (loose.length) groups.push({ key: 'x', title: 'Hors étape', items: loose })
  return (
    <section style={{ marginTop: 22, marginBottom: 20 }}>
      <SectionHead icon={<><circle cx="12" cy="12" r="9" /><path d="M12 8v4l3 2" /></>}>Fil d'activité</SectionHead>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
        {groups.map((g, gi) => (
          // Étape courante ouverte par défaut ; les autres repliées.
          <details key={g.key} style={{ border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, background: '#fff', overflow: 'hidden' }}>
            <summary style={{ cursor: 'pointer', listStyle: 'none', display: 'flex', alignItems: 'center', gap: 9, padding: '11px 13px', fontSize: '12.5px', fontWeight: 600, color: '#232220' }}>
              <svg className="crm-caret" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#B8B2A8" strokeWidth={2.2} strokeLinecap="round" strokeLinejoin="round" style={{ flex: '0 0 auto' }}><path d="m9 18 6-6-6-6" /></svg>
              <span style={{ flex: 1, minWidth: 0, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{g.title}</span>
              <span style={{ fontSize: '11px', color: '#B8B2A8', fontWeight: 600, flex: '0 0 auto' }}>{g.items.length}</span>
            </summary>
            <div style={{ padding: '0 13px 8px', display: 'flex', flexDirection: 'column' }}>
              {g.items.map((it, k) => (
                <div key={k} style={{ display: 'flex', gap: 11, padding: '9px 2px', borderTop: '1px solid rgba(35,34,32,.06)' }}>
                  {it.call !== undefined
                    ? <CallDot ok={it.call} size={20} />
                    : <span style={{ flex: '0 0 auto', fontSize: 15, lineHeight: '18px' }}>{it.icon}</span>}
                  <div style={{ flex: 1, minWidth: 0 }}>
                    {it.note ? (
                      <div style={{ fontSize: '13px', lineHeight: 1.5, color: '#232220', whiteSpace: 'pre-wrap', wordBreak: 'break-word' }}>{it.title}</div>
                    ) : (
                      <div style={{ fontSize: '13px', fontWeight: 600, color: '#232220', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{it.title}</div>
                    )}
                    <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 1 }}>{it.sub}{it.when ? ' · ' + it.when : ''}</div>
                  </div>
                  {it.note && <StarToggle on={false} onClick={() => onToggleStar(it.note!.idx)} />}
                </div>
              ))}
            </div>
          </details>
        ))}
      </div>
    </section>
  )
}

function StageAnnexes({ stageIdx, files, onChange }: { stageIdx: number; files: StageFile[]; onChange: () => void }) {
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')
  // Label personnalisé du document ; à défaut, le nom du fichier téléversé.
  const [docLabel, setDocLabel] = useState('')
  const onPick = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const f = e.target.files?.[0]; e.target.value = ''
    if (!f) return
    setBusy(true); setErr('')
    const name = docLabel.trim() || f.name.replace(/\.[^.]+$/, '')
    const res = await uploadStageFile(stageIdx, f, name)
    setBusy(false)
    if (res.id == null) { setErr(res.error || 'Échec de l\'envoi (PDF/JPG/PNG/DOCX, max 25 Mo).'); return }
    setDocLabel(''); onChange()
  }
  /**
   * Retirer une annexe.
   *
   * Deux manques ici : rien ne demandait confirmation d'un geste
   * irréversible, et un refus du serveur ne disait RIEN — le fichier restait
   * à l'écran, le clic semblait sans effet, et « le bouton ne marche pas »
   * était la seule conclusion possible.
   */
  const remove = async (id: number, nom: string) => {
    if (!window.confirm(`Retirer « ${nom} » des annexes de cette étape ?\n\nElle ne partira plus avec l'e-mail. Le fichier est définitivement supprimé.`)) return
    setBusy(true); setErr('')
    const ok = await deleteStageFile(id)
    setBusy(false)
    if (!ok) { setErr(`« ${nom} » n'a pas pu être supprimé. Rechargez la page (Ctrl+Maj+R) : votre session a peut-être expiré.`); return }
    onChange()
  }
  return (
    <section style={{ borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 24, marginBottom: 28 }}>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, marginBottom: 6 }}>
        <SectionHead icon={<><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><path d="M14 2v6h6M9 15h6M9 18h4" /></>} noMargin>Annexes PDF de l'étape</SectionHead>
        <span style={{ fontSize: '11.5px', color: '#B8B2A8' }}>{files.length} fichier{files.length > 1 ? 's' : ''}</span>
      </div>
      <div style={{ fontSize: '11.5px', color: '#8A847C', marginBottom: 12, lineHeight: 1.5 }}>Ces fichiers sont joints automatiquement à l'e-mail de cette étape. Ceux de l'étape suivante partent aussi, en « préparation ».</div>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
        {files.map((f) => (
          <div key={f.id} style={{ display: 'flex', alignItems: 'center', gap: 11, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 11, padding: '9px 10px 9px 13px' }}>
            <span style={{ width: 30, height: 30, flex: '0 0 auto', borderRadius: 8, background: '#F4EFE8', display: 'flex', alignItems: 'center', justifyContent: 'center' }}><FileSm stroke="#6b4420" big /></span>
            <a href={f.fileUrl} target="_blank" rel="noreferrer" style={{ flex: 1, minWidth: 0, fontSize: '13.5px', fontWeight: 600, color: '#232220', textDecoration: 'none', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{f.name}</a>
            <button className="crm-trash" disabled={busy} onClick={() => remove(f.id, f.name)} aria-label={`Supprimer ${f.name}`} title="Retirer cette annexe" style={{ width: 30, height: 30, flex: '0 0 auto', borderRadius: 8, border: 'none', background: '#F9F8F5', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center' }}><Trash /></button>
          </div>
        ))}
        {files.length === 0 && <div style={{ textAlign: 'center', padding: 12, fontSize: '12.5px', color: '#B8B2A8', border: '1px dashed rgba(35,34,32,.14)', borderRadius: 12 }}>Aucune annexe pour cette étape.</div>}
        {/* Label personnalisé du document + upload (ex. « Étude de marché » ➡ + Upload PDF). */}
        <div style={{ display: 'flex', gap: 8, alignItems: 'stretch', flexWrap: 'wrap' }}>
          <input className="crm-in" value={docLabel} onChange={(e) => setDocLabel(e.target.value)} placeholder="Nom du document (ex. Étude de marché)"
            style={{ flex: '1 1 220px', minWidth: 0, boxSizing: 'border-box', fontFamily: 'inherit', fontSize: '13px', color: '#232220', background: '#fff', border: '1px solid rgba(35,34,32,.16)', borderRadius: 12, padding: '11px 13px' }} />
          <label className="crm-add" style={{ display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 8, border: '1px dashed rgba(35,34,32,.2)', background: '#F9F8F5', color: '#8A847C', borderRadius: 12, padding: '11px 16px', fontSize: '13px', fontWeight: 600, cursor: busy ? 'default' : 'pointer', opacity: busy ? 0.6 : 1, whiteSpace: 'nowrap', flex: '0 0 auto' }}>
            <Plus />{busy ? 'Envoi…' : 'Upload PDF'}
            <input type="file" accept=".pdf,.png,.jpg,.jpeg,.webp,.docx" onChange={onPick} disabled={busy} style={{ display: 'none' }} />
          </label>
        </div>
        <div style={{ fontSize: '11px', color: '#B8B2A8' }}>Donnez un nom au document puis choisissez le fichier. Sans nom, le nom du fichier est utilisé. PDF/JPG/PNG/DOCX, 25 Mo max.</div>
        {err && <div style={{ fontSize: '12px', color: '#9B2C2C', fontWeight: 500 }}>{err}</div>}
      </div>
    </section>
  )
}

/**
 * Micro-modules déclenchés par une étape (socle #5).
 * Il suffit de cocher les modules que l'étape déclenche ; leur écran métier sera
 * greffé plus tard (développement spécifique par module). Côté espace candidat,
 * un module coché devient disponible dès que l'étape est atteinte.
 */
function StageModules({ stageIdx, modules, onChange }: { stageIdx: number; modules: StageModule[]; onChange: () => void }) {
  const [busy, setBusy] = useState<string | null>(null)
  const [err, setErr] = useState('')
  // Formulaires disponibles : le module « Questionnaire » en désigne un.
  const [forms, setForms] = useState<CrmForm[]>([])
  useEffect(() => { listForms().then(setForms) }, [])
  /** Rattache (ou détache) un formulaire au module Questionnaire de cette étape. */
  const pickForm = async (m: StageModule, formId: number) => {
    if (busy) return
    setBusy(m.moduleKey); setErr('')
    const f = forms.find((x) => x.id === formId)
    const ok = !!(await saveStageModule(m.id, {
      config: formId ? { ...(m.config ?? {}), formId } : {},
      // Le titre affiché au candidat suit le formulaire choisi.
      title: f ? f.name : stageModuleKind('questionnaire').label,
    }))
    setBusy(null)
    if (!ok) { setErr('Échec de la mise à jour. Réessayez.'); return }
    onChange()
  }
  // Une case = un type de module. Cocher l'attache à l'étape, décocher le retire.
  const attached = (key: StageModuleKey) => modules.find((m) => m.moduleKey === key)

  const toggle = async (key: StageModuleKey) => {
    if (busy) return
    setBusy(key); setErr('')
    const cur = attached(key)
    const ok = cur
      ? await deleteStageModule(cur.id)
      : !!(await saveStageModule(null, { stageIdx, moduleKey: key, title: stageModuleKind(key).label }))
    setBusy(null)
    if (!ok) { setErr('Échec de la mise à jour. Réessayez.'); return }
    onChange()
  }
  const toggleRequired = async (m: StageModule) => {
    if (busy) return
    setBusy(m.moduleKey); setErr('')
    const ok = !!(await saveStageModule(m.id, { required: !m.required }))
    setBusy(null)
    if (!ok) { setErr('Échec de la mise à jour. Réessayez.'); return }
    onChange()
  }

  return (
    <section style={{ borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 24, marginBottom: 28 }}>
      <p style={{ fontSize: '12px', color: '#8A847C', margin: '0 0 14px', lineHeight: 1.5 }}>
        Le questionnaire de cette étape : il apparaît dans l'espace candidat <b>dès que l'étape est atteinte</b>.
      </p>

      <div style={{ display: 'flex', flexDirection: 'column', gap: 7 }}>
        {/* Un seul type proposé : le questionnaire. « Documents » faisait
            double emploi avec la liste juste au-dessus, et les autres ne
            s'ouvraient même pas côté candidat — quatre cases décoratives dans
            un écran déjà chargé. Un module hérité d'un ancien réglage reste
            affiché tant qu'il est attaché, pour pouvoir le retirer. */}
        {STAGE_MODULE_KINDS.filter((k) => k.value === 'questionnaire' || modules.some((m) => m.moduleKey === k.value)).map((k) => {
          const m = attached(k.value)
          const on = !!m
          const loading = busy === k.value
          const hasPanel = on && !!m
          const row = (
            <div style={{ display: 'flex', alignItems: 'center', gap: 12, background: on ? '#F9EEF0' : '#fff', border: '1px solid ' + (on ? 'rgba(141,29,44,.25)' : 'rgba(35,34,32,.12)'), borderBottom: hasPanel ? 'none' : undefined, borderRadius: hasPanel ? '12px 12px 0 0' : 12, padding: '11px 13px', transition: 'background .15s,border-color .15s' }}>
              <label style={{ display: 'flex', alignItems: 'center', gap: 12, flex: 1, minWidth: 0, cursor: loading ? 'default' : 'pointer' }}>
                <input type="checkbox" checked={on} disabled={loading} onChange={() => toggle(k.value)}
                  style={{ width: 17, height: 17, flex: '0 0 auto', accentColor: ACCENT, cursor: loading ? 'default' : 'pointer' }} />
                <span style={{ fontSize: 18, flex: '0 0 auto' }}>{k.icon}</span>
                <span style={{ flex: 1, minWidth: 0 }}>
                  <span style={{ display: 'block', fontSize: '13.5px', fontWeight: 600, color: on ? '#232220' : '#5C5950' }}>{k.label}</span>
                  <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', marginTop: 2 }}>{k.hint}</span>
                </span>
              </label>
              {on && m && (
                <button onClick={() => toggleRequired(m)} disabled={loading} title="Rendre ce module obligatoire pour l'étape"
                  style={{ flex: '0 0 auto', border: '1px solid ' + (m.required ? ACCENT : 'rgba(35,34,32,.16)'), background: m.required ? ACCENT : '#fff', color: m.required ? '#fff' : '#8A847C', borderRadius: 999, padding: '5px 12px', fontSize: '11px', fontWeight: 700, cursor: loading ? 'default' : 'pointer', fontFamily: 'inherit' }}>
                  {m.required ? 'REQUIS' : 'Facultatif'}
                </button>
              )}
            </div>
          )
          // Le questionnaire n'a de sens qu'avec un formulaire : on le choisit ici,
          // dans la bibliothèque composée sous Paramètres → Formulaires.
          const picked = hasPanel && k.value === 'questionnaire' ? Number((m!.config as { formId?: number } | null)?.formId ?? 0) : 0
          const linked = hasPanel && m
            ? (
              <div key="mod-cfg" style={{ padding: '11px 13px 13px 42px', background: '#F9EEF0', border: '1px solid rgba(141,29,44,.25)', borderTop: '1px dashed rgba(141,29,44,.3)', borderRadius: '0 0 12px 12px', display: 'flex', flexDirection: 'column', gap: 9 }}>
                {k.value === 'questionnaire' && (<>
                  <div>
                    <label style={{ display: 'block', fontSize: '11.5px', color: '#5C5950', fontWeight: 600, marginBottom: 6 }}>Formulaire posé au candidat</label>
                    <select value={picked} disabled={loading}
                      onChange={(e) => pickForm(m, Number(e.target.value))}
                      style={{ width: '100%', boxSizing: 'border-box', fontFamily: 'inherit', fontSize: '13px', fontWeight: picked ? 600 : 400, color: picked ? '#232220' : '#8A847C', background: '#fff', border: '1px solid ' + (picked ? 'rgba(35,34,32,.14)' : 'rgba(141,29,44,.4)'), borderRadius: 9, padding: '9px 11px', cursor: 'pointer' }}>
                      <option value={0}>Choisir un formulaire…</option>
                      {forms.map((f) => <option key={f.id} value={f.id}>{f.name} — {f.fields.length} question{f.fields.length > 1 ? 's' : ''}</option>)}
                    </select>
                    {!picked && (
                      <div style={{ fontSize: '11.5px', color: '#9B2C2C', lineHeight: 1.5, marginTop: 7 }}>
                        Tant qu'aucun formulaire n'est choisi, le candidat voit une carte vide.
                        {forms.length === 0 && <> Composez vos questions dans <b>Paramètres → Formulaires</b>, puis revenez le choisir ici.</>}
                      </div>
                    )}
                    {!!picked && (
                      <div style={{ fontSize: '11.5px', color: '#1A6629', fontWeight: 600, marginTop: 7 }}>
                        ✓ Le candidat répond à ce formulaire dès qu'il atteint l'étape.
                      </div>
                    )}
                  </div>
                </>)}
                {/* Réglages communs : ce que le candidat lit sur la carte du module.
                    Enregistrés à la sortie du champ, pas à chaque frappe. */}
                <div style={{ display: 'grid', gridTemplateColumns: '1fr 1.4fr', gap: 9 }} className="crm-contacts-grid">
                  <div>
                    <label style={{ display: 'block', fontSize: '11.5px', color: '#5C5950', fontWeight: 600, marginBottom: 6 }}>Titre affiché au candidat</label>
                    <input key={'t' + m.id + m.title} defaultValue={m.title} disabled={loading}
                      onBlur={(e) => { const v = e.target.value.trim(); if (v !== '' && v !== m.title) void saveStageModule(m.id, { title: v }).then((ok) => { if (ok) onChange(); else setErr('Échec de la mise à jour. Réessayez.') }) }}
                      style={{ width: '100%', boxSizing: 'border-box', fontFamily: 'inherit', fontSize: '13px', color: '#232220', background: '#fff', border: '1px solid rgba(35,34,32,.14)', borderRadius: 9, padding: '9px 11px' }} />
                  </div>
                  <div>
                    <label style={{ display: 'block', fontSize: '11.5px', color: '#5C5950', fontWeight: 600, marginBottom: 6 }}>Sous-titre <span style={{ fontWeight: 400, color: '#B8B2A8' }}>(consigne, facultatif)</span></label>
                    <input key={'s' + m.id + m.subtitle} defaultValue={m.subtitle} disabled={loading} placeholder="Ex. À compléter avant notre premier échange"
                      onBlur={(e) => { const v = e.target.value.trim(); if (v !== m.subtitle) void saveStageModule(m.id, { subtitle: v }).then((ok) => { if (ok) onChange(); else setErr('Échec de la mise à jour. Réessayez.') }) }}
                      style={{ width: '100%', boxSizing: 'border-box', fontFamily: 'inherit', fontSize: '13px', color: '#232220', background: '#fff', border: '1px solid rgba(35,34,32,.14)', borderRadius: 9, padding: '9px 11px' }} />
                  </div>
                </div>
              </div>
            ) : null
          return <div key={k.value}>{row}{linked}</div>
        })}
      </div>
      {err && <div style={{ fontSize: '12.5px', color: '#9B2C2C', fontWeight: 500, marginTop: 10 }}>⚠ {err}</div>}
    </section>
  )
}

function Drawer({ onClose, title, eyebrowText, children }: { onClose: () => void; title: string; eyebrowText: string; children: React.ReactNode }) {
  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 100 }}>
      <div onClick={onClose} style={overlay} />
      <div style={drawerPanel}>
        <div style={{ ...drawerHead, alignItems: 'flex-start' }}>
          <div style={{ minWidth: 0 }}>
            <div style={{ fontSize: '10.5px', letterSpacing: '.18em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 6 }}>{eyebrowText}</div>
            <div style={{ fontSize: '21px', fontWeight: 400, letterSpacing: '-.01em' }}>{title}</div>
          </div>
          <button onClick={onClose} aria-label="Fermer" style={closeBtn}><Close /></button>
        </div>
        <div style={{ padding: 24 }}>{children}</div>
      </div>
    </div>
  )
}
function ZoneCandRow({ c, i, stages, onOpen }: { c: Candidate; i: number; stages: Stage[]; onOpen: () => void }) {
  const n = stages.length
  const sidx = clamp(c.stageIdx, n)
  const st = status(c, stages)
  return (
    <div onClick={onOpen} className="crm-row" style={{ display: 'flex', alignItems: 'center', gap: 11, padding: '9px 10px', borderRadius: 10, cursor: 'pointer', transition: 'background .18s' }}>
      <span style={avatar(i, 30)}>{initials(c.name)}</span>
      <div style={{ flex: 1, minWidth: 0 }}>
        <div style={{ fontSize: '13.5px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{c.name}</div>
        <div style={{ fontSize: '11.5px', color: '#8A847C' }}>{stages[sidx].name} · {sidx + 1}/{n}</div>
      </div>
      <span style={{ width: 9, height: 9, borderRadius: '50%', background: st.dot, flex: '0 0 auto' }} />
    </div>
  )
}
function SectionHead({ icon, children, noMargin }: { icon: React.ReactNode; children: React.ReactNode; noMargin?: boolean }) {
  return <div style={{ display: 'flex', alignItems: 'center', gap: 9, marginBottom: noMargin ? 0 : 14 }}><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke={ACCENT} strokeWidth={1.7} strokeLinecap="round" strokeLinejoin="round">{icon}</svg><span style={sectionLabel}>{children}</span></div>
}

/** Badge de fraîcheur d'un candidat (voir freshness() dans data.ts) : pastille
 *  ronde de TAILLE UNIQUE quel que soit l'état — point vert < 12 h, nombre de
 *  jours d'inactivité coloré par palier, crâne dès 10 j. Toujours rendue dans
 *  une colonne de largeur FIXE pour rester alignée verticalement. Toute
 *  l'apparence (taille, couleurs) se règle dans styles.css (.crm-fresh…). */
function FreshBadge({ c }: { c: Candidate }) {
  const f = freshness(c)
  if (!f) return null
  if (f.kind === 'new') return <span className="crm-fresh crm-fresh--new" title={freshTip(c)} />
  return <span className={`crm-fresh crm-fresh--t${f.tier}`} title={freshTip(c)}>{f.tier === 10 ? '💀' : Math.min(f.days, 99)}</span>
}

/* icons */
const sv = (c: React.ReactNode, p: any = {}) => <svg width={p.w || 16} height={p.w || 16} viewBox="0 0 24 24" fill="none" stroke={p.s || 'currentColor'} strokeWidth={p.sw || 1.7} strokeLinecap="round" strokeLinejoin="round" style={p.style}>{c}</svg>
const Gear = ({ stroke = 'currentColor' }: { stroke?: string }) => sv(<><circle cx="12" cy="12" r="3" /><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z" /></>, { w: 17, s: stroke, sw: 1.6 })
const Pin = ({ sm }: { sm?: boolean }) => sv(<><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0Z" /><circle cx="12" cy="10" r="3" /></>, { w: sm ? 11 : 15, s: sm ? '#B8B2A8' : 'currentColor', sw: 1.8, style: { flex: '0 0 auto' } })
const Chevron = () => sv(<path d="m9 18 6-6-6-6" />, { w: 18, s: '#C7C1B7', sw: 1.8, style: { flex: '0 0 auto' } })
const ChevUp = () => sv(<path d="m18 15-6-6-6 6" />, { w: 14, sw: 2 })
const ChevDown = () => sv(<path d="m6 9 6 6 6-6" />, { w: 14, sw: 2 })
const MailSm = () => sv(<><rect x="3" y="5" width="18" height="14" rx="2" /><path d="m3 7 9 6 9-6" /></>, { w: 13, s: '#8A847C' })
const PhoneSm = () => sv(<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z" />, { w: 12, s: '#8A847C', style: { flex: '0 0 auto' } })
/** Pastille « appel » au code couleur : vert = le candidat a répondu, ruby = sans réponse. */
const CallDot = ({ ok, size = 22 }: { ok: boolean; size?: number }) => (
  <span title={ok ? 'Appel — réponse obtenue' : 'Appel — pas de réponse'} style={{ width: size, height: size, borderRadius: Math.round(size / 3), background: ok ? '#E7F2EA' : '#F9EEF0', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', flex: '0 0 auto' }}>
    <svg width={Math.round(size * 0.55)} height={Math.round(size * 0.55)} viewBox="0 0 24 24" fill="none" stroke={ok ? '#1A6629' : ACCENT} strokeWidth={1.9} strokeLinecap="round" strokeLinejoin="round">
      <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z" />
      {!ok && <path d="M2 2l20 20" />}
    </svg>
  </span>
)
const FileSm = ({ stroke = 'currentColor', big }: { stroke?: string; big?: boolean }) => sv(<><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><path d="M14 2v6h6" /></>, { w: big ? 15 : 13, s: stroke })
const LockSm = ({ big }: { big?: boolean }) => sv(<><rect x="5" y="11" width="14" height="9" rx="2" /><path d="M8 11V8a4 4 0 0 1 8 0v3" /></>, { w: big ? 18 : 12, s: ACCENT, sw: big ? 1.7 : 1.9 })
const Plus = () => sv(<path d="M12 5v14M5 12h14" />, { w: 16, sw: 1.9 })
const Trash = () => sv(<path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2m3 0v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6" />, { w: 15, s: '#8A847C' })
const Close = () => sv(<path d="M18 6 6 18M6 6l12 12" />, { w: 16, s: '#5C5950', sw: 1.8 })
const Printer = ({ sm }: { sm?: boolean }) => sv(<><path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2" /><path d="M6 14h12v8H6z" /></>, { w: sm ? 14 : 16 })
const CheckCircle = ({ stroke = '#1A6629', white, big }: { stroke?: string; white?: boolean; big?: boolean }) => sv(<><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14" /><path d="m9 11 3 3L22 4" /></>, { w: big ? 22 : 16, s: white ? '#fff' : stroke, sw: white ? 2 : 1.9 })
const Check = ({ white, stroke = '#fff' }: { white?: boolean; stroke?: string }) => sv(<path d="M20 6 9 17l-5-5" />, { w: 12, s: white ? '#fff' : stroke, sw: white ? 3 : 2.2 })
const Alert = () => sv(<path d="M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />, { w: 15, s: ACCENT, sw: 1.9 })
const Paperclip = () => sv(<path d="M21.44 11.05 12.25 20.24a5 5 0 0 1-7.07-7.07l9.19-9.19a3 3 0 0 1 4.24 4.24l-9.2 9.19a1 1 0 0 1-1.41-1.41l8.49-8.49" />, { w: 13, s: '#fff', sw: 1.9 })
const Speech = () => sv(<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" />, { w: 16, s: ACCENT })
const ArrowR = () => sv(<path d="M5 12h14M13 6l6 6-6 6" />, { w: 16, s: '#fff', sw: 2 })
const EyeTiny = () => sv(<><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z" /><circle cx="12" cy="12" r="3" /></>, { w: 10, sw: 2 })
const LockTiny = () => sv(<><rect x="5" y="11" width="14" height="9" rx="2" /><path d="M8 11V8a4 4 0 0 1 8 0v3" /></>, { w: 10, sw: 2 })
