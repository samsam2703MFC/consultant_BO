import { isValidElement, cloneElement, lazy, Suspense, useEffect, useMemo, useRef, useState } from 'react'
import {
  STAGES, ZONES, CANDIDATES, CLOSURE_REASONS, PENDING_ZONE, CANDIDATE_SOURCES, AGE_BRACKETS, type Stage, type Candidate, type Note, type Zone, type DocState,
  initials, docLabel, clamp, isSuccessClosure, stopStage,
  freshness, freshTip, nowDb,
  isContact, basculeIdx,
  normalizePhases, DEFAULT_PHASES, lireCreneau, reponseLisible, STATUTS_GARDER, GARDER_AUCUN, bouge,
  motifATraiter, RANG_A_TRAITER, arriveeLead, origineLead, estReactive, ilYa, estNouveauDossier, arriveeDossier, quandMs, NOUVEAU_DOSSIER_JOURS, type MotifATraiter,
  rienRecu, mailRevenu, importeEnSilence, groupeNouveau, GROUPES_NOUVEAU,
  remapEtapes, delaiEtape, lieuDuNomDoc, jjmm, enDb, JALON_TYPES, formuleDe, type Jalon, type JalonEtat, type Formule } from './data'
import { dueLabel } from './Priority'
import { ComposeurSms } from './ComposeurSms'
import { ChoixLangue, LANGS, langOf, nomLangue, localeOf, traduire, fixe, type Lang } from './langue'
import { TraductionsModele } from './Traductions'
import { VueCarte, type Lieu } from './LieuxVues'
import { ListeParcours } from './ParcoursListe'
import { FicheCandidat, type CaseEtape, type ActionCase, type DelaiEtape, type FicheProps } from './FicheCandidat'
import AssistantCandidat, { indexDip } from './AssistantCandidat'
import { ReconcileBlock } from './ReconcileBlock'
import { PhasesBlock } from './PhasesBlock'
import { ImmersionTab } from './Immersion'
import { ImmersionForm } from './ImmersionForm'
import { MettreAgenda, libelleCreneau } from './MettreAgenda'
import { RendezVousForm, type RendezVousCible } from './RendezVousForm'
import { ActivityLog } from './ActivityLog'
import { StageResendModal } from './StageResend'
import CommandBar, { type Command } from './CommandBar'
import { lireRoute, ecrireRoute, PAGES, PAGES_ASSISTANT, type Route } from './route'
import Compose, { type ComposeChoice } from './Compose'
import ImporterPiece from './ImporterPiece'
import { CorpsReponses } from './reponsesLangue'
import { formPublicLink, getState, STATE_UNCHANGED, saveState, saveAppointmentNotify, currentStateRev, getSession, echangerTicket, logout, setUnauthorizedHandler, listOpportunities, geocodeOpportunities, listAppointments, getSettings, saveSettings, sendMessage, sendSms, unreadMessages, listStageFiles, stageAttachments, uploadStageFile, setStageFileLang, deleteStageFile, listMessages, listTemplates, lireTemplates, listDocuments, saveDocument, preparerPdf, sendToDocuSign, globalSearch, locationText, listCampaigns, createCandidate, renameCandidate, APPT_TYPES, apptTypeLabel, listStageModules, saveStageModule, deleteStageModule, remapStages, listForms, listFormAnswers, listAnsweredForms, STAGE_MODULE_KINDS, stageModuleKind, polishNote, resumerAppel, retenirDocValeurs as retenirValeursDossier, followupReactivate, fetchInbox, lancerPasses, metaRefresh, listReminders, reminderDone, createReminder, metaLead, metaLierLead, listEquipe, rcCompte, marquerSmsLu, marquerQuestionnaireLu, listNlTypes, choixListeNl, localiserLieu, lireLegalDocs, retoursLieux, type Membre, type MetaLeadDetail, type MetaLeadLog, type Reminder, type CrmUser, type DocItem, type Opportunity, type AiSettings, type StageFile, type Message, type DocTemplate, type Appointment, type SearchResult, type AppLocation, type Campaign, type StageModule, type StageModuleKey, type CrmForm, type FormAnswerSet, type MailAttachment, type ReponseForm } from './api'
import { chargerBudget, chargerTfbuddy } from './tfbuddy'
import { resolveDocValues, missingRequired, applyLayout, withDocBreaks, applyMailLayout, apercuEtroit, textToEmailHtml, mailLinkLabel, mailLinkColors, effectiveVars, sanitizeDocHtml, expandDocCharts, corpsModele, nomModele, rendreDoc, langDocDe } from './docmerge'
import LoginGate from './LoginGate'
import Emplacements from './Emplacements'
import Documents from './Documents'
import { tplStageLinks } from './DocSettings'
import GenererDossier, { annexesDe, verrouDip, type PatchFiche } from './GenererDossier'
import Appointments from './Appointments'
import { Indicateurs } from './Dashboard'
import GuideCenter from './Guide'
import Messagerie from './Messagerie'
import Analytics from './Analytics'
import Leads, { suggererLieux, type LieuActif } from './Leads'
import { estNoteLead, lireNoteLead, GrilleReponses, type NoteLead } from './noteLead'
import SettingsHub from './SettingsHub'
import { famillesVisibles, RUBRIQUES, rubriqueDe, sousDe, SOUS_PAR_ANCRE, type Rubrique } from './parametres'
import RechercheGlobale, { type EcranCherchable } from './RechercheGlobale'
type OngletParcours = 'etapes' | 'motifs' | 'arrivee'
import SettingsGuide, { rubriquesARegler, INDEX as INDEX_REGLAGES, cheminDe as cheminReglage } from './SettingsGuide'
import FormFillModal from './FormFill'
import ApercuAccuse from './ApercuAccuse'
import PremierMailGroupe, { e164, smsMobile } from './PremierMailGroupe'
import Visionneuse, { ongletValide, type PieceVue } from './Visionneuse'
import { NavLaterale, type EntreeNav, type GroupeNav } from './Navigation'
import VueAgences from './VueAgences'
import VueBiens from './VueBiens'
import VueReseau from './VueReseau'
import VueCountdown from './VueCountdown'
import ConditionsContrat from './ConditionsContrat'
import VueAppMobile from './VueAppMobile'
import VueGuides, { raisonGuides, type OngletGuides } from './VueGuides'
import VueExpansion, { type PointExpansion } from './VueExpansion'
import VueRetours from './VueRetours'
import VueCommerciaux from './VueCommerciaux'
import RenvoiQuestionnaire from './RenvoiQuestionnaire'
import AppelsFranchises from './AppelsFranchises'
import VueContrats from './VueContrats'
import VueFranchises from './VueFranchises'
import type { DemandeGeneration } from './AssistantContrat'
import VueMarque, { type OngletRegistre } from './VueMarque'
import type { CibleScouting } from './VueScouting'
// le Scouting (6 000 lignes recopiées du BO) ne se charge qu'à l'ouverture de l'écran
const VueScouting = lazy(() => import('./VueScouting'))
import { VueCandidats, VueEnsemble, type FormsLieu, type LigneCand, type Portee } from './VueCandidats'
import { ReponsesVolet } from './VueQuestionnaires'
import { VueLieux, type LieuVue } from './VueLieux'
import { VueProvinces } from './VueProvinces'
import { VueEtape, type DossierEtape } from './VueEtape'
import { VueNouveaux } from './VueNouveaux'
import { listImmersions, listImplantations, mailsEtapes, retirerAnnexeEtape, smsPremierMail, envoyerSmsPremierMail, raisonSmsPremier, telLisible, libelleSmsStatut, type ImmersionDay, type ImplListItem, type FichierProjet, type SmsPremier } from './api'
import { lireEtatGuides, lireLegalSuivi, type GdEtat } from './api'
import { urlPhotoCandidat, deposerPhotoCandidat, retirerPhotoCandidat, reduirePhoto, type PremierMailEnvoi } from './api'
import { creerCountdown, lireCountdowns, lienSuivi, passerSuivi, statutSuivi, lireDossierSuivi, type DossierSuivi } from './api'
import Consultants from './Consultants'
import Implantations from './Implantations'
import EcrireGroupe, { coutSms } from './EcrireGroupe'
import Fichiers from './Fichiers'
import Newsletters from './Newsletters'
import EffacerCandidat from './EffacerCandidat'
import { DocumentsGeneres } from './DocumentsGeneres'
import RemiseDip, { debutRemise } from './RemiseDip'
import RecommencerParcours from './RecommencerParcours'
import { ChampLocalite, ChampProvince } from './ChampLocalite'
import { BlocPersonne2, ChampEtatCivil, lireNationalite, lireSituation } from './etatCivil'
import DonneesDossier from './DonneesDossier'
import FrDateInput from './FrDateInput'
import { useTableCp, infoCp, localiteDuCp, lieuDeVie, localiteAEnregistrer } from './cpBelgique'
import RetenirCandidat from './RetenirCandidat'

const ACCENT = '#8D1D2C'
/** Ce qui coche les cases automatiques d'une étape (`casesPour`). */
type SourcesCases = {
  mails: { tags: string[]; at: string }[]
  appts: Appointment[]
  forms: { formName: string; submittedAt: string }[]
  immersions: ImmersionDay[]
}
type View = 'parcours' | 'lieux' | 'fichiers' | 'leads' | 'newsletters' | 'locations' | 'emplacements' | 'documents' | 'rendezvous' | 'messagerie' | 'analyse' | 'settings' | 'implantations' | 'scouting' | 'agences' | 'biens' | 'reseau' | 'countdown' | 'appmobile' | 'guides' | 'franchises' | 'contrats' | 'marque' | 'manuel' | 'expansion' | 'retours' | 'commerciaux'

// ---- onglets du back office « Paramètres » (#3) ----
type SettingsTab = Rubrique

/** Les six haltes du panneau d'étape — une question par halte. Les titres sont
 *  courts pour que le fil tienne sur une ligne ; le détail est en info-bulle. */
const STAGE_TABS = [
  { t: "L'étape", d: 'Nom, rôle dans le parcours, durée indicative' },
  { t: 'Envois', d: 'Canaux de notification et modèle d’e-mail' },
  { t: 'Attendus', d: 'Documents à fournir, annexes, micro-modules' },
  { t: 'Rendez-vous', d: 'Rendez-vous requis à cette étape' },
  // La feuille du parcours (client, oct. 2026) : ce qu'il faut avoir fait à
  // l'étape, coché sur la fiche, et le délai minimum avant de la valider.
  { t: 'À cocher', d: 'Cases à cocher sur la fiche, délai minimum avant validation' },
  // « Relances » retirée : le moteur qui lisait ses réglages (rappel avant
  // l'échéance) est éteint depuis longtemps — on réglait des envois qui ne
  // partaient jamais. Une relance = un rappel posé sur la fiche.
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
/** Le site (Paramètres → Lieux) du lieu d'un rendez-vous — « Nom — adresse »
 *  ou l'un des deux seuls ; -1 s'il n'en désigne aucun. */
const siteDuRdv = (settings: AiSettings | null, appt?: Appointment | null): number => {
  const apptLoc = (appt?.location || '').trim().toLowerCase()
  if (!apptLoc) return -1
  return (settings?.apptLocations ?? []).findIndex((l) => {
    const lab = (l.label || '').trim().toLowerCase(); const adr = (l.address || '').trim().toLowerCase()
    return (lab !== '' && apptLoc.includes(lab)) || (adr !== '' && apptLoc.includes(adr))
  })
}
const buildVars = (c: Candidate, stage: Stage, settings: AiSettings | null, appt?: Appointment | null, siteChoisi?: AppLocation): Record<string, string> => {
  const at = appt ? new Date(appt.startsAt.replace(' ', 'T')) : null
  // Responsable du site : celui du lieu du prochain rendez-vous (Paramètres →
  // Lieux). Le lieu du RDV peut être « Nom — adresse » ou l'un des deux seuls.
  // `siteChoisi` : le site choisi dans l'aperçu (« Compléter maintenant »).
  const site = siteChoisi ?? (settings?.apptLocations ?? [])[siteDuRdv(settings, appt)]
  return {
    responsable_site: site?.manager || '',
    tel_responsable_site: site?.managerPhone || '',
    email_responsable_site: site?.managerEmail || '',
    prenom: firstName(c.name),
    nom: c.name,
    email: c.email || '',
    zone: c.zone,
    // Dates dans la LANGUE du candidat : « 14 oktober 2026 » pour un
    // néerlandophone, pas « 14 octobre » au milieu d'un e-mail néerlandais.
    date: new Date().toLocaleDateString(localeOf(c.lang), { day: '2-digit', month: 'long', year: 'numeric' }),
    etape: stage.name,
    email_recruteur: settings?.recruiterEmail || '',
    recruteur: settings?.recruiterEmail || '',
    email_marque: settings?.brandRepEmail || '',
    representant: settings?.brandRepName || '',
    representant_marque: settings?.brandRepName || '',
    // Rendez-vous (#8) — vides tant qu'aucun RDV n'est planifié pour ce candidat.
    rdv_date: at ? at.toLocaleDateString(localeOf(c.lang), { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' }) : '',
    rdv_heure: at ? at.toLocaleTimeString(localeOf(c.lang), { hour: '2-digit', minute: '2-digit' }) : '',
    rdv_type: appt ? typeRdvLangue(appt.apptType, c.lang) : '',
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
  formulaire: { ou: 'etape' },
}

/** Variables de l'ancien espace candidat (retiré, oct. 2026) : vides, et la ligne qui les porte disparaît. */
const VARS_ESPACE = ['mdp', 'portail', 'lien_direct', 'acces_portail', 'login'] as const
const RE_VARS_ESPACE = /\{(mdp|portail|lien_direct|acces_portail|login)\}/g
const RE_LIGNE_ESPACE = /^.*\{(mdp|portail|lien_direct|acces_portail|login)\}.*(\r?\n)?/gm

/** Variables reconnues, pour l'aide affichée dans l'éditeur d'étape. */
const STAGE_VARS: { key: string; desc: string }[] = [
  { key: 'prenom', desc: 'Prénom du candidat' },
  { key: 'nom', desc: 'Nom complet du candidat' },
  { key: 'email', desc: 'E-mail du candidat' },
  { key: 'zone', desc: 'Zone / emplacement' },
  { key: 'date', desc: 'Date du jour' },
  { key: 'etape', desc: 'Nom de l’étape' },
  { key: 'formulaire', desc: 'Lien direct vers le questionnaire de l’étape (ajouté tout seul en bouton si absent du modèle)' },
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
/** Type de rendez-vous dans la langue du candidat (variable {rdv_type}). */
const typeRdvLangue = (t: string | null | undefined, lang?: string | null): string => {
  const l = langOf(lang)
  if (l === 'fr') return apptTypeLabel(t as never)
  const m: Record<string, { nl: string; en: string }> = {
    telephone: { nl: 'Telefoon', en: 'Phone call' }, visio: { nl: 'Videogesprek', en: 'Video call' }, physique: { nl: 'Bezoek ter plaatse', en: 'In-person visit' },
  }
  return m[t ?? '']?.[l] ?? apptTypeLabel(t as never)
}
const gcalUrl = (a: Appointment, lang?: string | null): string => {
  const p = (n: number) => String(n).padStart(2, '0')
  const f = (d: Date) => `${d.getFullYear()}${p(d.getMonth() + 1)}${p(d.getDate())}T${p(d.getHours())}${p(d.getMinutes())}00`
  const st = new Date(a.startsAt.replace(' ', 'T'))
  const en = a.endsAt ? new Date(a.endsAt.replace(' ', 'T')) : new Date(st.getTime() + 3600_000)
  const q = new URLSearchParams({
    // Le titre interne du rendez-vous (« Étape — Nom ») est en français :
    // l'agenda du candidat reçoit un titre dans sa langue.
    action: 'TEMPLATE', text: langOf(lang) === 'fr' ? (a.title || "Rendez-vous — L'Atelier By") : ({ nl: "Afspraak — L'Atelier By", en: "Appointment — L'Atelier By" } as const)[langOf(lang) as 'nl' | 'en'],
    dates: `${f(st)}/${f(en)}`, ctz: 'Europe/Brussels',
    location: a.location || a.meetUrl || '',
    details: ({ fr: "Rendez-vous L'Atelier By", nl: "Afspraak L'Atelier By", en: "L'Atelier By appointment" } as const)[langOf(lang)] + (a.meetUrl ? `\n${({ fr: 'Visioconférence', nl: 'Videogesprek', en: 'Video call' } as const)[langOf(lang)]} : ${a.meetUrl}` : ''),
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

/**
 * Templates d'e-mails prédéfinis à l'arrêt du parcours (surchargables via
 * settings.closureTemplates). Textes FIXES du code : leurs versions
 * néerlandaise et anglaise sont écrites ici, relues, jamais demandées à l'IA
 * (client, oct. 2026 : un candidat néerlandophone recevait le français, l'IA
 * étant à court de crédit, sous un bandeau qui le disait « traduit »).
 */
type ModeleArret = { name: string; subject: string; body: string; nl?: { subject: string; body: string }; en?: { subject: string; body: string } }
const CLOSURE_TEMPLATES: ModeleArret[] = [
  { name: 'Candidature non retenue', subject: "Votre candidature — L'Atelier By",
    body: "Bonjour {prenom},\n\nNous vous remercions pour l'intérêt que vous portez à L'Atelier By et pour le temps consacré à votre candidature.\n\nAprès étude attentive de votre dossier, nous ne sommes pas en mesure d'y donner une suite favorable à ce stade. Nous vous souhaitons beaucoup de réussite dans vos projets.\n\nBien à vous,\nL'équipe recrutement — L'Atelier By",
    nl: { subject: "Uw kandidatuur — L'Atelier By",
      body: "Hallo {prenom},\n\nWe danken u voor uw interesse in L'Atelier By en voor de tijd die u in uw kandidatuur hebt gestoken.\n\nNa een zorgvuldige analyse van uw dossier kunnen we er in dit stadium helaas geen positief gevolg aan geven. We wensen u veel succes met uw plannen.\n\nMet vriendelijke groeten,\nHet rekruteringsteam — L'Atelier By" },
    en: { subject: "Your application — L'Atelier By",
      body: "Hello {prenom},\n\nThank you for your interest in L'Atelier By and for the time you devoted to your application.\n\nAfter careful review of your file, we are unable to take it further at this stage. We wish you every success with your plans.\n\nKind regards,\nThe recruitment team — L'Atelier By" } },
  { name: 'Désistement du candidat', subject: "Suite à votre décision — L'Atelier By",
    body: "Bonjour {prenom},\n\nNous prenons note de votre décision de ne pas poursuivre le parcours de franchise L'Atelier By. Nous respectons ce choix et restons à votre disposition si votre projet venait à évoluer.\n\nBien à vous,\nL'équipe L'Atelier By",
    nl: { subject: "Naar aanleiding van uw beslissing — L'Atelier By",
      body: "Hallo {prenom},\n\nWe nemen kennis van uw beslissing om het franchisetraject bij L'Atelier By niet verder te zetten. We respecteren die keuze en blijven graag tot uw beschikking als uw project in de toekomst zou evolueren.\n\nMet vriendelijke groeten,\nHet team van L'Atelier By" },
    en: { subject: "Following your decision — L'Atelier By",
      body: "Hello {prenom},\n\nWe acknowledge your decision not to continue the L'Atelier By franchise process. We respect your choice and remain at your disposal should your plans change.\n\nKind regards,\nThe L'Atelier By team" } },
  { name: 'Projet reporté', subject: "Votre projet — L'Atelier By",
    body: "Bonjour {prenom},\n\nComme convenu, nous mettons votre dossier en pause. Recontactez-nous dès que vous souhaiterez reprendre votre projet : nous serons ravis de poursuivre l'aventure avec vous.\n\nBien à vous,\nL'équipe L'Atelier By",
    nl: { subject: "Uw project — L'Atelier By",
      body: "Hallo {prenom},\n\nZoals afgesproken zetten we uw dossier even on hold. Neem gerust opnieuw contact met ons op zodra u uw project wilt hervatten: we zetten het avontuur graag samen met u verder.\n\nMet vriendelijke groeten,\nHet team van L'Atelier By" },
    en: { subject: "Your project — L'Atelier By",
      body: "Hello {prenom},\n\nAs agreed, we are putting your file on hold. Get back in touch whenever you wish to resume your project: we will be delighted to continue the journey with you.\n\nKind regards,\nThe L'Atelier By team" } },
]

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

/** Libellé d'un emplacement, identique à celui de l'écran Emplacements. */
// Libellé canonique d'un emplacement — IDENTIQUE partout (menu Localisation,
// formulaire manuel, colonnes « Par localisation », portail candidat) : sans
// spot, PAS de tiret orphelin (« Tubize — » ≠ « Tubize » envoyait le candidat
// dans « Non positionnés »).
const oppName = (o: { city: string; spot: string }) => ((o.spot || '').trim() ? `${o.city} — ${o.spot}` : o.city).trim()
// Comparaison tolérante des zones : espaces, casse et tiret final ignorés —
// répare aussi les fiches déjà enregistrées avec l'ancien « Ville — ».
const zoneKey = (z: string) => (z || '').trim().replace(/\s*[—–-]\s*$/, '').toLowerCase()
/** Ce que saisit le formulaire « Nouveau candidat » (création ou complément). */
type ValeursCandidat = {
  firstName: string; lastName: string; email: string; phone: string; postalCode: string; localite: string
  zone: string; source: string; campaignId: number | null; gender: string; ageBracket: string; lang: Lang; notes: string
}
/**
 * Lead Facebook / Instagram à transformer en candidat, depuis l'écran Leads :
 * le formulaire « Nouveau candidat » s'ouvre prérempli. Avec `fiche` (créée
 * à l'arrivée du lead), il la COMPLÈTE — jamais une seconde fiche pour la
 * même personne ; sans (lead « sans e-mail »), il la crée.
 */
type LeadPourFormulaire = {
  leadId: string; plateforme: string; form: string; campaign: string
  fiche: Candidate | null
  initial: Partial<ValeursCandidat>
  /** Ses réponses déjà sur la fiche (notes d'arrivée) — à défaut de Meta. */
  notes: { text: string; date?: string }[]
  /** Emplacements que ces notes nomment. */
  suggestions: string[]
}
/**
 * Fiche d'une adresse e-mail (minuscules, sans espaces, comme le lien
 * #candidat=). Plusieurs fiches pour une adresse : la première OUVERTE (ni
 * arrêtée ni auto-archivée), sinon la première — la règle du serveur pour le
 * journal des leads, sinon une ligne montrerait une fiche et le clic en
 * ouvrirait une autre. -1 si aucune.
 */
const indexParEmail = (liste: Candidate[], email: string): number => {
  const cle = email.trim().toLowerCase()
  if (!cle) return -1
  let premiere = -1
  for (let i = 0; i < liste.length; i++) {
    if ((liste[i].email || '').trim().toLowerCase() !== cle) continue
    if (!liste[i].closed && !liste[i].autoArchived) return i
    if (premiere < 0) premiere = i
  }
  return premiere
}
/** Clé réservée au filtre « lieu » : les dossiers sans emplacement choisi. */
const SANS_LIEU = '\u0000sans-lieu'

/** L'écran que désigne un lien `#/…` (route.ts) ; null = inconnu. */
function vueDeRoute(r: Route): View | null {
  if (r.page === 'nouveaux' || r.page === 'questionnaires') return 'parcours'
  if (r.page === 'emplacements') return r.section === 'locations' ? 'locations' : 'emplacements'
  const v = (Object.keys(PAGES) as View[]).find((k) => PAGES[k] === r.page && k !== 'locations')
  return v ?? null
}
/** Le lien ouvert au chargement (il survit à l'écran de connexion). */
const ROUTE_INITIALE = lireRoute(window.location.hash)
const ROUTE_VUE = ROUTE_INITIALE ? vueDeRoute(ROUTE_INITIALE) : null
const routeSection = (page: string) => (ROUTE_INITIALE && ROUTE_INITIALE.page === page ? ROUTE_INITIALE.section : '')
const routeId = (page: string) => (ROUTE_INITIALE && ROUTE_INITIALE.page === page ? ROUTE_INITIALE.id : '')

/** Une fiche passée au Suivi franchisé ne se clôture pas « abouti » au CRM : le cockpit le pose à l'étape Ouverture. */
const ABOUTI_AU_COCKPIT = 'Ce dossier est suivi dans le Suivi franchisé (cockpit) : « Parcours abouti » s’y pose à l’étape Ouverture. Ici, seulement « Arrêter » (avec ou sans e-mail).'

export default function App() {
  const [s, setS] = useState<State>({
    // On arrive sur le Parcours : l'Accueil a été retiré (« il ne sert à
    // rien »), sa file d'actions est devenue le filtre « À traiter ». Un lien
    // vers une tuile d'Analyse (#analyse/<tuile>) ouvre l'Analyse.
    view: /^#analyse\//.test(window.location.hash) ? 'analyse' : ROUTE_VUE ?? 'parcours', openIdx: null, openCand: null, stageModalOpen: false, viewStage: null,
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
  // Mini bouton ✨ « Corriger » : correction orthographe + mise en forme par l'IA.
  const [notePolishing, setNotePolishing] = useState(false)
  // 🖨 Document de suivi : rendu d'impression dédié + annexes PDF fusionnées.
  const [printSuivi, setPrintSuivi] = useState(false)
  const [annexDocs, setAnnexDocs] = useState<DocItem[]>([])
  const [settings, setSettings] = useState<AiSettings | null>(null)
  const [campaigns, setCampaigns] = useState<Campaign[]>([])
  // L'équipe (id, nom) : « qui s'occupe de quelle étape » se règle par id.
  const [equipe, setEquipe] = useState<Membre[]>([])
  // file des rappels internes ouverts.
  /** Étape dont on renvoie le message depuis le fil (index), null = fermé. */
  const [resendIdx, setResendIdx] = useState<number | null>(null)
  /** Questionnaire en attente à renvoyer (fiche → Questionnaires → « ↻ Renvoyer »). */
  const [renvoiForm, setRenvoiForm] = useState<{ fid: number; nom: string } | null>(null)
  /** Rendez-vous posé depuis la fiche : LA fenêtre complète (type, visio,
   *  personne d'accueil, durée de l'étape, confirmation au candidat avec
   *  annexes). La fiche avait une saisie réduite qui n'envoyait rien au
   *  candidat — deux formulaires pour un geste, dont un appauvri. */
  /** LE formulaire de rendez-vous, quel que soit l'endroit d'où on l'ouvre
   *  (fiche, réponse de questionnaire, aperçu d'e-mail, barre de commande).
   *  `apres` : ce que l'appelant fait une fois le rendez-vous enregistré. */
  const [rdvForm, setRdvForm] = useState<{
    cible: RendezVousCible; candidat: string; prevenir?: boolean; avertissement?: string
    apres?: (r: { id: number; debut: string; candidat: string }) => void
  } | null>(null)
  // « Retenir » : le candidat final d'un emplacement (modale RetenirCandidat).
  const [retenir, setRetenir] = useState<{ cand: Candidate; opp: Opportunity } | null>(null)
  // Effacement RGPD en cours de confirmation (fiche → Profil, administrateur).
  const [effacer, setEffacer] = useState<{ nom: string; email: string } | null>(null)
  /** « Remettre le dossier au DIP » : le nom du candidat visé. */
  const [remiseDip, setRemiseDip] = useState<string | null>(null)
  /** « Recommencer le parcours — tout effacer » (Profil → Zone sensible, administrateur) : le nom du candidat. */
  const [recommencer, setRecommencer] = useState<string | null>(null)
  /** Même lieu ? Par identifiant d'abord ; sinon par le libellé complet
   *  (« Namur — Rue de Fer 10 »), sinon par la ville seule (« Namur ») — les
   *  fiches anciennes ne portent souvent que la ville. */
  const memeLieu = (c: Candidate, o: Opportunity) => {
    if (c.oppId) return c.oppId === o.id
    const k = zoneKey(c.zone)
    return k !== '' && (k === zoneKey(oppName(o)) || k === zoneKey(o.city))
  }
  /** L'emplacement d'une fiche : identifiant, puis libellé complet, puis ville. */
  /** Le lieu visé, pour son badge de langue (fiche, liste des candidats) : l'emplacement rattaché, sinon le libellé saisi. */
  const lieuLangueDe = (c: Candidate): { cp?: string | null; nom: string } | null => {
    const o = oppDe(c)
    return o ? { cp: o.postalCode, nom: o.city } : c.zone && c.zone !== 'En attente' ? { cp: null, nom: c.zone } : null
  }
  const oppDe = (c: Candidate): Opportunity | null =>
    (c.oppId ? s.opportunities.find((o) => o.id === c.oppId) : undefined)
    ?? s.opportunities.find((o) => zoneKey(c.zone) !== '' && zoneKey(oppName(o)) === zoneKey(c.zone))
    ?? s.opportunities.find((o) => zoneKey(c.zone) !== '' && zoneKey(o.city) === zoneKey(c.zone))
    ?? null
  /**
   * Le LIEU d'une fiche, une seule clé pour le filtre Lieu du Parcours ET la
   * Carte des emplacements (sinon les deux écrans annonçaient des nombres
   * différents) : l'emplacement (`oppDe` — identifiant, libellé, ville) →
   * `o:<id>` ; à défaut le libellé saisi, normalisé (`zoneKey`) → `z:<clé>` ;
   * sinon « sans lieu ».
   */
  const lieuDe = (c: Candidate): { k: string; label: string } => {
    const o = oppDe(c)
    if (o) return { k: `o:${o.id}`, label: oppName(o) }
    const z = zoneKey(c.zone)
    return z ? { k: `z:${z}`, label: (c.zone || '').trim().replace(/\s*[—–-]\s*$/, '') } : { k: SANS_LIEU, label: 'Sans lieu' }
  }
  /** Le parcours ouvert dans la modale unique (index dans s.candidates). */
  const [wizCand, setWizCand] = useState<number | null>(null)
  /** Étape passée consultée dans la fiche (null = l'étape en cours). */
  const [ficheVue, setFicheVue] = useState<number | null>(null)
  const [reminders, setReminders] = useState<Reminder[]>([])
  const [addOpen, setAddOpen] = useState(false)
  /** Formulaire « Nouveau candidat » ouvert depuis l'écran Leads (prérempli). */
  const [formLead, setFormLead] = useState<LeadPourFormulaire | null>(null)
  // Codes postaux belges (localité, province) : chargés à la première fiche ou au premier formulaire.
  const tableCp = useTableCp()
  /** Fait relire le journal de l'écran Leads (fiche créée ou adresse changée). */
  const [journalTick, setJournalTick] = useState(0)
  /** Bascule contact → candidat qui vient d'avoir lieu : annonce le changement
   *  de contexte (fin de la qualification, début du parcours guidé). */
  const [bascule, setBascule] = useState<{ name: string; stage: string } | null>(null)
  const [stageFiles, setStageFiles] = useState<StageFile[]>([])
  const [stageModules, setStageModules] = useState<StageModule[]>([])
  const reloadStageModules = () => { listStageModules().then(setStageModules) }
  const [unread, setUnread] = useState(0)
  // « Ouvrir l'implantation » depuis la modale d'un emplacement : le dossier
  // à sélectionner en arrivant sur l'écran Implantations.
  // Assistant du dossier d'implantation d'un emplacement précis (client, 5 nov. 2026 : « Implantation, c'est le wizard de
  // remplissage d'emplacement ») : ouvert depuis Gérer les emplacements, la recherche, Générer, Localisations.
  const [implAssistant, setImplAssistant] = useState<{ implId?: string; oppId?: number } | null>(null)
  /** Emplacement à ouvrir en édition (Générer → CA à maturité d'un lieu sans dossier d'implantation). */
  const [emplEditer, setEmplEditer] = useState<number | null>(null)
  const [emplDepuisReseau, setEmplDepuisReseau] = useState(false)
  const [emplNouveau, setEmplNouveau] = useState<{ city: string; postalCode: string; storeId: string } | null>(null)
  /* Informer tout un emplacement : la tuile porte le bouton, le composeur
     est le même que celui du Répertoire (un seul texte, deux canaux). */
  const [groupe, setGroupe] = useState<{ titre: string; fiches: Candidate[]; pieces?: { opp: number; fichiers: FichierProjet[]; etapeSig: number | null } } | null>(null)
  /** « 📁 Fichiers » : le projet ouvert (id d'emplacement, 0 = Réseau) ; `fichiersTick` fait relire après un envoi. */
  const [projetSel, setProjetSel] = useState<number | null>(() => { const id = routeId('fichiers'); return /^\d+$/.test(id) ? Number(id) : null })
  /** Countdown d'ouverture affiché (0 = le modèle) ; points en retard de tous les dossiers (pastille du menu). */
  const [cdnSel, setCdnSel] = useState<number | null>(() => { const id = routeId('countdown') || (routeSection('parametres') === 'countdown' ? routeId('parametres') : ''); return id === 'modele' ? 0 : /^\d+$/.test(id) ? Number(id) : null })
  // Manuel du réseau : l'onglet et le standard ouvert (#/manuel-du-reseau[/tablettes][/<id du standard>] ; #/manuel-operatoire y mène).
  const [mnOnglet, setMnOnglet] = useState<'classeur' | 'tablettes'>(() => (routeSection('manuel-du-reseau') || 'classeur') as 'classeur' | 'tablettes')
  const [gdOnglet, setGdOnglet] = useState<OngletGuides>(() => (routeSection('guides') === 'examen' ? 'examen' : 'dossiers'))
  /** Guides : l'état de formation du candidat ouvert, pour les règles « journée test » et « ouverture ». */
  const [etatGuides, setEtatGuides] = useState<GdEtat | null>(null)
  const [mnStd, setMnStd] = useState<string | null>(() => routeId('manuel-du-reseau') || null)
  const [cdnRetard, setCdnRetard] = useState(0)
  /** Suivi franchisé basculé (plan 4) : le passage de relais en cours ou refusé, par fiche (nom) ; la pastille, par n° de fiche. */
  const [sfEnvoi, setSfEnvoi] = useState<Record<string, { enCours: boolean; erreur: string }>>({})
  const [sfDossiers, setSfDossiers] = useState<Record<number, DossierSuivi | null>>({})
  /** Éditions de newsletter à préparer maintenant (pastille du menu). */
  const [nlAPreparer, setNlAPreparer] = useState(0)
  const [fichiersTick, setFichiersTick] = useState(0)
  /* Envoi groupé du 1er e-mail aux dossiers qui n'ont rien reçu (bandeau du
     Parcours) : la liste, figée à l'ouverture. */
  const [premierGroupe, setPremierGroupe] = useState<Candidate[] | null>(null)
  /* « Renvoyer l'étape 1 » (e-mail + SMS) aux dossiers ouverts d'un lieu : la
     clé du lieu choisi à l'ouverture ('' = tous) ; null = fermé. */
  const [renvoiE1, setRenvoiE1] = useState<string | null>(null)
  // Barre de commande (Ctrl/⌘ + K) : atteindre une personne ou un écran, et
  // agir dessus, sans passer par les menus ni les filtres.
  const [cmdOpen, setCmdOpen] = useState(false)
  // Écriture au candidat : entrée unique (fiche, barre de commande, agenda).
  // `null` = fermée ; une chaîne vide = ouverte sans destinataire choisi.
  const [compose, setCompose] = useState<string | null>(null)
  const [candMsgs, setCandMsgs] = useState<Message[]>([])
  const [openStageEmail, setOpenStageEmail] = useState<number | null>(null)
  const [templates, setTemplatesEtat] = useState<DocTemplate[]>([])
  // 'lecture' tant que la première lecture n'est pas revenue, 'echec' si elle a raté : une lecture ratée n'est jamais « aucun modèle »
  const [templatesLus, setTemplatesLus] = useState<'lecture' | 'ok' | 'echec'>('lecture')
  const setTemplates = (t: DocTemplate[]) => { setTemplatesEtat(t); setTemplatesLus('ok') }
  // une seconde tentative après 4 s (une mise en ligne en cours fait rater la première), puis « Réessayer »
  const relireTemplates = () => {
    setTemplatesLus('lecture')
    void lireTemplates().then((t) => t ?? new Promise<DocTemplate[] | null>((ok) => setTimeout(() => { void lireTemplates().then(ok) }, 4000)))
      .then((t) => { if (t) setTemplates(t); else setTemplatesLus('echec') })
  }
  const [genBusy, setGenBusy] = useState(false)
  // Génération dans sa fenêtre : un modèle qui a des annexes (le DIP), ou
  // dont une variable reste à saisir — « Générer » ne peut plus échouer en silence.
  const [genDossier, setGenDossier] = useState<{ tplId: number; cand: string; etape: string; signer: boolean; avec?: number[]; initiales?: Record<string, string>; sansDeja?: boolean; express?: boolean; revision?: boolean; traductionSeule?: boolean } | null>(null)
  // Légal → Contrats : relit son suivi après chaque génération lancée depuis lui (assistant, avenant).
  const [contratsRev, setContratsRev] = useState(0)
  // Fiche ouverte : le DIP est-il remis (DIP signé ou scan de remise déposé) ? Alors « Ajouter la traduction NL » n'est plus offert.
  const nomFiche = wizCand != null ? s.candidates[wizCand]?.name ?? '' : ''
  const [verrouFiche, setVerrouFiche] = useState<{ nom: string; v: { libelle: string; le: string } | null } | null>(null)
  useEffect(() => {
    let vivant = true
    if (nomFiche) void lireLegalSuivi().then(({ d }) => { if (vivant) setVerrouFiche(d ? { nom: nomFiche, v: verrouDip(d.pieces?.[nomFiche]) } : null) })
    return () => { vivant = false }
  }, [nomFiche, contratsRev])
  // (lecture échouée : d nul → état vidé ; le bouton exige une lecture réussie qui dit « pas remis »)
  // Bloc « Appel au candidat » de la modale d'étape : anti-double-clic.
  const [callBusy, setCallBusy] = useState(false)
  const [settingsTab, setSettingsTab] = useState<SettingsTab>(() => rubriqueDe(routeSection('parametres') || 'parcours', routeId('parametres')))
  // Parcours : « Étapes & phases » ou « Règles » (motifs d'arrêt, leads sans réponse).
  const [parcoursOnglet, setParcoursOnglet] = useState<OngletParcours>(() => sousDe('parcours', routeId('parametres')) as OngletParcours)
  /** Paramètres → Référentiel implantation : la partie du sous-menu (#/parametres/referentiel/<partie>). */
  const [refPartie, setRefPartie] = useState<'pnl' | 'financement' | 'catalogue' | 'references'>(() => {
    const id = routeSection('parametres') === 'referentiel' ? routeId('parametres') : ''
    return (['pnl', 'financement', 'catalogue', 'references'] as const).find((x) => x === id) ?? 'pnl'
  })
  /** Familles des Paramètres repliées (choix du poste). */
  const [paramReplies, setParamReplies] = useState<string[]>(() => { try { const v = JSON.parse(localStorage.getItem('atelierby.crm.paramReplies') || '[]'); return Array.isArray(v) ? v : [] } catch { return [] } })
  const basculerFamille = (t: string) => setParamReplies((l) => { const n = l.includes(t) ? l.filter((x) => x !== t) : [...l, t]; try { localStorage.setItem('atelierby.crm.paramReplies', JSON.stringify(n)) } catch { /* poste sans stockage */ } return n })
  // L'ancien écran « Implantations » (#/implantations) vit désormais dans Paramètres → Référentiel implantation.
  useEffect(() => { if (s.view === 'implantations') { setSettingsTab('referentiel'); set({ view: 'settings', openIdx: null, openCand: null }) } }, [s.view])   // eslint-disable-line react-hooks/exhaustive-deps
  /** Bloc des Paramètres nommé par l'adresse (#/parametres/<onglet>/<bloc>), pour l'onglet `tab`. */
  const [reglagesAncre, setReglagesAncre] = useState<{ tab: string; a: string }>(() => ({ tab: rubriqueDe(routeSection('parametres') || 'parcours', routeId('parametres')), a: routeId('parametres') }))
  const [leadsOnglet, setLeadsOnglet] = useState<'journal' | 'tri'>(() => (routeSection('leads') || 'journal') as 'journal' | 'tri')
  const [fvOuvert, setFvOuvert] = useState<string | null>(null)
  const [reseauOnglet, setReseauOnglet] = useState<'tableau' | 'baux'>(() => (routeSection('reseau') === 'baux' ? 'baux' : 'tableau'))
  const [lieuxOnglet, setLieuxOnglet] = useState<'liste' | 'provinces'>(() => (routeSection('localisations') === 'provinces' ? 'provinces' : 'liste'))
  const [biensOnglet, setBiensOnglet] = useState<'tableau' | 'annonces'>(() => (routeSection('biens-proposes') === 'annonces' ? 'annonces' : 'tableau'))
  const [nlOnglet, setNlOnglet] = useState<'types' | 'calendrier' | 'envoyees' | 'liste'>(() => (routeSection('newsletters') || 'calendrier') as 'types' | 'calendrier' | 'envoyees' | 'liste')
  const [nlOuvrir, setNlOuvrir] = useState<number | null>(null)
  /** Ouvre Paramètres sur un onglet : chaque réglage n'existe qu'à un endroit,
   *  les écrans y renvoient au lieu d'en garder une copie. */
  /** Paramètres : une rubrique, ou un ancien onglet (« integrations »…) et son bloc — `rubriqueDe` (parametres.ts). */
  const allerReglages = (t: string, ancre = '') => {
    const rb = rubriqueDe(t, ancre); setSettingsTab(rb)
    if (rb === 'parcours') setParcoursOnglet(sousDe('parcours', ancre) as OngletParcours)
    if (SOUS_PAR_ANCRE.has(rb)) setReglagesAncre({ tab: rb, a: sousDe(rb, ancre) })
    if (rb === 'registre' && ancre) setRegistreOnglet(ancre === 'modeles' || ancre === 'dip-et-contrat' ? 'modeles' : 'docs')
    if (rb === 'countdown' && ancre === 'modele') setCdnSel(0)
    if (rb === 'countdown' && ancre === 'projets') setCdnSel((x) => (x === 0 ? null : x))
    if (rb === 'referentiel' && ancre) setRefPartie((['financement', 'catalogue', 'references'] as const).find((x) => x === ancre) ?? 'pnl')
    set({ view: 'settings', openIdx: null, openCand: null }); window.scrollTo({ top: 0 })
  }
  /** Écran Leads, en haut de page : on y arrive aussi du bas des Paramètres
   *  (bloc Facebook, sous E-mail et SMS) — sans remonter, on atterrissait au
   *  milieu de la liste au lieu des formulaires à valider. */
  const allerLeads = () => { set({ view: 'leads', openIdx: null, openCand: null }); window.scrollTo({ top: 0 }) }
  /** Rubriques des Paramètres où il reste quelque chose d'indispensable à régler (point bordeaux dans le menu). */
  const aReglerParam = useMemo(() => settings ? rubriquesARegler(settings, s.stages) : new Map<string, string>(), [settings, s.stages])
  /** Le sous-menu affiché d'une rubrique des Paramètres (un seul bloc par page). */
  const sousCourant = (k: Rubrique): string => k === 'parcours' ? parcoursOnglet : k === 'registre' ? registreOnglet : k === 'referentiel' ? refPartie
    : k === 'countdown' ? (cdnSel === 0 ? 'modele' : 'projets') : SOUS_PAR_ANCRE.has(k) ? sousDe(k, reglagesAncre.tab === k ? reglagesAncre.a : '') : ''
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
  const [candAppts, setCandAppts] = useState<Appointment[]>([])
  /** Jeton d'évaluation d'immersion présent dans l'URL, lu une seule fois. */
  const [jetonImmersion] = useState(() => /[#&]immersion=([^&]+)/.exec(window.location.hash)?.[1] ?? '')
  const [candFormAnswers, setCandFormAnswers] = useState<FormAnswerSet[]>([])
  /** Journées d'immersion du candidat ouvert — document interne, jamais exposé au candidat. */
  const [candImmersions, setCandImmersions] = useState<ImmersionDay[]>([])
  // Visionneuse des réponses d'un formulaire (clic sur une pastille verte).
  const [answersView, setAnswersView] = useState<{ cand: string; set: FormAnswerSet } | null>(null)
  const openAnswers = async (candName: string, email: string, formId: number) => {
    // Fiche ouverte : les réponses sont déjà chargées ; sinon on va les chercher.
    // Celles d'une AUTRE fiche ouverte ne valent pas : même formulaire, autre personne.
    let set = cd?.name === candName ? candFormAnswers.find((a) => a.formId === formId) : undefined
    if (!set && email) set = (await listFormAnswers(email)).find((a) => a.formId === formId)
    if (set) { setAnswersView({ cand: candName, set }); questLu(candName) }
  }
  // Couples « email|formId » déjà remplis, tous candidats — pastilles du Suivi.
  const [answeredForms, setAnsweredForms] = useState<Map<string, ReponseForm>>(new Map())
  // Saisie d'un questionnaire PAR LE CONSULTANT (entretien téléphonique) :
  // le candidat n'a pas répondu en ligne, on remplit le formulaire à sa place
  // depuis la modale de validation d'étape.
  const [formFill, setFormFill] = useState<{ form: CrmForm; email: string; cand: string } | null>(null)
  // Wizard du panneau d'étape : neuf blocs sur un seul rouleau, personne ne
  // les lisait jusqu'en bas. On repart de la première halte à chaque ouverture.
  const [stageTab, setStageTab] = useState(0)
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
      // Traiter un rappel change souvent le reste de la file « À traiter » (un
      // blocage levé, une étape validée dans la foulée). On relit tout de suite.
      rafraichirATraiter()
      showFlash(true, `Rappel de ${r?.candidate ?? 'ce candidat'} traité.`)
    })
  }
  const [stagePreview, setStagePreview] = useState<{ c: Candidate; stage: Stage; stageIdx: number; subject: string; body: string; secret?: string; origine?: 'encodage'; manques?: { vides: string[]; brutes: string[]; rdvPasse: string; questionnaireAbsent?: boolean }; liens?: { label: string; url: string; origine: string }[]; lang?: Lang; trad?: { ok: boolean; ia: boolean }
    /** Le rendez-vous dont l'e-mail tire ses {rdv_*} et {responsable_site}. */
    appt?: Appointment | null
    /** Le questionnaire dont l'e-mail porte le lien (0 = aucun) : montré à droite, dans sa langue. */
    formId?: number
    /** L'e-mail tel que composé depuis le modèle : « ✎ Modifier » le retouche
     *  pour CET envoi, « ↺ Revenir au texte du modèle » le rend. */
    orig?: { subject: string; body: string }
    /** Lien nominatif du questionnaire de l'étape (relu sur le texte retouché). */
    formUrl?: string }| null>(null)
  const [stagePreviewMode, setStagePreviewMode] = useState<'render' | 'text'>('render')
  // « + SMS » de l'aperçu de l'e-mail d'étape 1 (client, oct. 2026 — maquette
  // C) : le SMS « je viens de vous envoyer un e-mail » composé pour CE candidat
  // (lib/sms.php), case cochée d'office tant qu'aucun e-mail ne lui est parti.
  const [pvSms, setPvSms] = useState<{ nom: string; sms: SmsPremier | null; coche: boolean } | null>(null)
  /** Aperçu en mode édition : objet et texte modifiables avant l'envoi. */
  const [pvEdit, setPvEdit] = useState(false)
  /** Assistant « ＋ Importer un fichier » ouvert depuis l'aperçu. */
  const [pvImport, setPvImport] = useState(false)
  /** Volet de droite de l'aperçu : `pj:<clé>` (une pièce jointe) ou `q` (le questionnaire). */
  const [pvOnglet, setPvOnglet] = useState('')
  /** Pièces jointes réelles de l'aperçu en cours (calculées par le serveur). */
  const [previewAnnexes, setPreviewAnnexes] = useState<{ items: MailAttachment[]; total: number; limit: number } | null>(null)
  // « 👁 Voir l'e-mail automatique » (étape 1) : l'accusé tel qu'il part.
  const [apercuAccuseOuvert, setApercuAccuseOuvert] = useState(false)
  /* Validation des pièces dans l'aperçu (demande client) : ce que le consultant
     a DÉCOCHÉ (clés), et ce qu'il a AJOUTÉ (documents de la bibliothèque :
     ceux du candidat et les génériques). Remis à zéro à chaque aperçu. */
  const [annexesExclues, setAnnexesExclues] = useState<Set<string>>(new Set())
  const [annexesAjout, setAnnexesAjout] = useState<DocItem[]>([])
  const [annexesChoix, setAnnexesChoix] = useState<DocItem[]>([])
  /** Saisie en cours dans le bloc « Compléter » de l'aperçu. */
  const [complet, setComplet] = useState<Record<string, string>>({})
  /** Choix du site dans l'aperçu (variables {responsable_site}…) : index dans Paramètres → Lieux, « nouveau », ou rien. */
  const [siteSel, setSiteSel] = useState<string>('')
  const [siteForm, setSiteForm] = useState<AppLocation>({ label: '', address: '' })
  const [siteSurRdv, setSiteSurRdv] = useState(true)
  const [completBusy, setCompletBusy] = useState(false)
  const reloadStageFiles = () => { listStageFiles().then(setStageFiles) }
  // `msgFocus` = candidat vers lequel ouvrir la messagerie (null = toutes).
  const [msgFocus, setMsgFocus] = useState<string | null>(null)
  // Arrêt du parcours : e-mail d'information au candidat (template prédéfini, éditable).
  const [stopMail, setStopMail] = useState(false)
  // Arrêt du parcours en deux temps : le motif, puis le message au candidat.
  // C'est le seul geste qu'on ne défait pas d'un clic — le scinder évite les
  // arrêts posés dans la foulée, et les candidats laissés sans nouvelle.
  const [closureStep, setClosureStep] = useState<'why' | 'mail'>('why')
  // « stop » = arrêter le parcours ; « abouti » = clôturer un dossier réussi
  // (dernière étape). Même fenêtre, deux titres : le motif fait le reste.
  const [closureKind, setClosureKind] = useState<'stop' | 'abouti'>('stop')
  // Dans la fenêtre d'arrêt : arrêter (Archives) ou « le garder autrement »
  // (statut + rappel éventuel, parcours ouvert). Arrêter reste le choix par
  // défaut : c'est le bouton sur lequel on a cliqué.
  const [arretMode, setArretMode] = useState<'arreter' | 'garder'>('arreter')
  const [garderStatut, setGarderStatut] = useState('')
  const [garderQuand, setGarderQuand] = useState('')
  const [stopTpl, setStopTpl] = useState('')
  const [stopSubject, setStopSubject] = useState('')
  const [stopBody, setStopBody] = useState('')
  /** Dans quelle langue est vraiment le message d'arrêt : 'fixe' = la version
   *  écrite du modèle, 'ia' = traduit à la volée, 'echec' = RESTÉ EN FRANÇAIS
   *  (le bandeau le dit en rouge), null = rien de choisi / candidat francophone. */
  const [stopTrad, setStopTrad] = useState<null | 'encours' | 'fixe' | 'ia' | 'echec'>(null)
  /** Le français posé faute de traduction : tant qu'il n'est pas retouché, il ne part pas. */
  const [stopFr, setStopFr] = useState<{ s: string; b: string } | null>(null)

  /** Ouvre la fiche du candidat et, par-dessus, la fenêtre d'arrêt (barre de
   *  commande « Arrêter le parcours… »). */
  const openCandidateStop = (name: string) => {
    const idx = s.candidates.findIndex((c) => c.name === name)
    if (idx < 0) { showFlash(false, `Fiche introuvable pour « ${name} ».`); return }
    ouvrirParcours(idx)
    // Un dossier déjà clos (abouti compris) ne se ré-arrête pas : on
    // réécrivait son motif, sa date et son auteur. La fiche s'ouvre sur
    // « Rouvrir », qui est le seul geste possible sur un dossier clos.
    if (s.candidates[idx].closed) { showFlash(false, `Le dossier de ${name} est déjà clôturé — rouvrez-le d'abord si besoin.`); return }
    ouvrirArret('stop')
  }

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
    // Contrats / Franchisés : `?candidat=` = l'assistant franchisé (la frise), `?fiche=` = la fiche par-dessus
    const ra = lireRoute(location.hash)
    if (ra && PAGES_ASSISTANT.has(ra.page) && (ra.candidat || ra.fiche)) {
      deepDone.current = true
      appliquerRoute.current()
      return
    }
    const m = /[#&?](candidat|nom)=([^&]+)/.exec(location.hash)
    // aucun lien de fiche à l'arrivée : c'est fait aussi (sinon l'adresse se figeait dès qu'une fiche ouverte l'écrivait)
    deepDone.current = true
    if (!m) return
    const email = decodeURIComponent(m[2].replace(/\+/g, ' ')).trim().toLowerCase()
    const fm = /[#&?]form=(\d+)/.exec(location.hash)
    // un lien `#/…?candidat=` garde son écran (l'effet des liens directs réécrit l'adresse)
    if (!location.hash.startsWith('#/')) history.replaceState(null, '', location.pathname + location.search)
    const idx = s.candidates.findIndex((c) => (m[1] === 'nom' ? c.name.trim().toLowerCase() : (c.email || '').trim().toLowerCase()) === email)
    if (idx < 0) { showFlash(false, m[1] === 'nom' ? `Lien : aucun candidat nommé ${email}.` : `Lien : aucun candidat avec l'adresse ${email}.`); return }
    ouvrirParcours(idx)
    if (fm) { const c = s.candidates[idx]; void openAnswers(c.name, c.email ?? '', Number(fm[1])) }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [user, s.candidates])

  useEffect(() => { if (user) void lireLegalDocs().then((r) => { if (r.d) setLegalRenouveler(r.d.aRenouveler) }) }, [user])
  // Développement → Retours agences : la pastille du rail = réponses d'agences à traiter + biens à valider
  const [expAValider, setExpAValider] = useState(0)
  // Recrutement → Commerciaux : candidatures « Reçu » (pastille du rail) et la candidature ouverte (#/commerciaux/<id>).
  const [rcATraiter, setRcATraiter] = useState(0)
  const [rcSel, setRcSel] = useState<number | null>(() => /^\d+$/.test(routeId('commerciaux')) ? Number(routeId('commerciaux')) : null)
  const lireExpAValider = () => { void retoursLieux().then((r) => { if (r.d) setExpAValider(r.d.lieux.reduce((t, l) => t + l.aValider + l.nonTraitees, 0)) }) }
  useEffect(() => { if (user) lireExpAValider() }, [user])
  useEffect(() => { if (user) void rcCompte().then(setRcATraiter) }, [user])
  // Éteint, la lecture du countdown part tout de suite (comme avant la bascule), sans attendre les réglages ; basculé (le
  // countdown vit au Suivi franchisé du cockpit), elle n'est pas faite et un résultat déjà en route est ignoré (pastille à 0).
  const cdnBascule = settings?.suiviFranchise?.actif === true
  const cdnBasculeRef = useRef(cdnBascule)
  cdnBasculeRef.current = cdnBascule
  useEffect(() => {
    if (!user) return
    if (cdnBascule) { setCdnRetard(0); return }
    void lireCountdowns().then((r) => { if (r.d && !cdnBasculeRef.current) setCdnRetard(r.d.retard) })
  }, [user, cdnBascule])

  // Lien `#scouting=lat,lng` (ou `#scouting=&cp=1480`) : l'Étude de faisabilité
  // sur ce point — ouvert en nouvel onglet depuis l'assistant d'un emplacement.
  useEffect(() => {
    if (!user) return
    const m = /[#&]scouting=([-\d.]*),?([-\d.]*)/.exec(location.hash)
    if (!m) return
    const cp = /[#&]cp=(\d{4})/.exec(location.hash)?.[1] ?? ''
    const lieu = decodeURIComponent(/[#&]lieu=([^&]*)/.exec(location.hash)?.[1] ?? '').replace(/\+/g, ' ')
    history.replaceState(null, '', location.pathname + location.search)
    const lat = parseFloat(m[1]), lng = parseFloat(m[2])
    if (Number.isFinite(lat) && Number.isFinite(lng)) { etudierPoint(lat, lng); return }
    set({ view: 'scouting', openIdx: null, openCand: null })
    if (cp) void localiserLieu({ city: lieu.split(' — ')[0] || '', postalCode: cp }).then((p) => { if (p) etudierPoint(p.lat, p.lng) })
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [user])

  // L'arrêt du parcours repart de son premier écran, sans traîner le message
  // préparé pour le candidat précédent.
  useEffect(() => {
    if (s.showClosure) {
      setClosureStep('why'); setStopMail(false); setStopTpl(''); setStopSubject(''); setStopBody(''); setStopTrad(null); setStopFr(null)
      setArretMode('arreter'); setGarderQuand('')
      setGarderStatut(STATUTS_GARDER.some((x) => x.value === cd?.leadStatus) ? (cd?.leadStatus ?? '') : '')
    }
  }, [s.showClosure, s.openCand])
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

  // Applique un état relu du serveur SANS le réenregistrer aussitôt : le prochain
  // passage de l'effet d'autosave est neutralisé (voir skipSave). Toute relecture
  // (chargement, focus, refresh périodique, reprise après conflit) passe par ici.
  /** Renvoie false quand l'instantané, périmé, a été ignoré. */
  const applyServerState = (d: { stages: State['stages']; candidates: State['candidates']; zones?: State['zones']; rev?: number }): boolean => {
    // Instantané périmé : une lecture partie avant notre dernier enregistrement
    // a pu revenir avec une révision plus ancienne. L'appliquer annulerait
    // visuellement ce qu'on vient de sauvegarder — on l'ignore (getState a déjà
    // gardé la révision la plus récente, monotone).
    if (typeof d.rev === 'number' && currentStateRev() != null && d.rev < (currentStateRev() as number)) return false
    skipSave.current = true
    set({ stages: d.stages, candidates: d.candidates, zones: d.zones && d.zones.length ? d.zones : ZONES })
    return true
  }

  // Lus par le gestionnaire Échap, qui n'est pas réabonné à chaque frappe : il
  // faut une réf (sa fermeture retiendrait sinon une valeur périmée).
  const stagePreviewRef = useRef<typeof stagePreview>(null); stagePreviewRef.current = stagePreview
  const guideOpenRef = useRef(false); guideOpenRef.current = guideOpen
  /** Fermer l'aperçu sans envoyer : l'étape reste validée, on le dit clairement. */
  useEffect(() => {
    const p = stagePreview
    if (!p || p.stageIdx !== 0 || !settings?.smsConfigured) { setPvSms(null); return }
    if (pvSms?.nom === p.c.name) return
    const nom = p.c.name
    const coche = !(p.c.premierMailAt ?? '').trim()
    setPvSms({ nom, sms: null, coche })
    void smsPremierMail(nom).then((sms) => setPvSms((x) => (x && x.nom === nom ? { ...x, sms } : x)))
  // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [stagePreview?.c.name, stagePreview?.stageIdx, settings?.smsConfigured])
  const dismissStagePreview = () => {
    const p = stagePreviewRef.current
    if (!p) return
    // Un texte retouché ne se perd pas d'un clic à côté ou d'un Échap.
    const retouche = !!p.orig && (p.subject !== p.orig.subject || p.body !== p.orig.body)
    if (retouche && !window.confirm("Renoncer à cet e-mail ? Le texte que vous avez modifié sera perdu.")) return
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
      // Déjà traité par un assistant (il écoute en capture et ferme le premier) : rien d'autre ne se ferme.
      if (e.defaultPrevented) return
      // La barre de commande gère Échap elle-même (retour au candidat retenu).
      if (cmdOpen) return
      // L'aperçu de l'e-mail d'étape est la couche la plus haute (z-index 210) :
      // Échap doit le fermer en premier, pas la modale qui se trouve dessous.
      if (stagePreviewRef.current) {
        // Échap dans l'objet ou le texte en cours de modification quitte le champ, pas l'aperçu.
        const t = e.target as HTMLElement | null
        if (t && t.closest?.('input, textarea, select')) { t.blur(); return }
        dismissStagePreview(); return
      }
      if (guideOpenRef.current) { setGuideOpen(false); return }
      if (s.showClosure) { set({ showClosure: false }); return }
      if (openStageEmail != null) { setOpenStageEmail(null); return }
      // Les fenêtres ouvertes PAR-DESSUS la fiche se ferment d'abord, une à
      // la fois. Sans ces lignes, Échap fermait la fiche en dessous — et la
      // fenêtre de renvoi resurgissait sur le candidat suivant.
      if (retenir) return                        // RetenirCandidat gère Échap lui-même
      if (effacer) return                        // EffacerCandidat aussi
      if (remiseDip) return                      // RemiseDip aussi
      if (recommencer) return                    // RecommencerParcours aussi
      if (renvoiForm) return                     // RenvoiQuestionnaire aussi
      if (resendIdx != null) { setResendIdx(null); return }
      if (formFill) { setFormFill(null); return }
      if (answersView) { setAnswersView(null); return }
      if (compose !== null) { setCompose(null); return }
      if (groupe) { setGroupe(null); return }
      // Un assistant tient le dossier : Échap ferme la fiche montrée par-dessus, sinon c'est l'assistant qui la gère.
      if (assistantEsc.current.nom) {
        if (!assistantEsc.current.fiche) return
        // Échap dans un champ de la fiche montrée par-dessus quitte le champ, pas la fiche (la saisie resterait perdue).
        const t = e.target as HTMLElement | null
        if (t && t.closest?.('input, textarea, select, [contenteditable="true"]')) { t.blur(); return }
        setFicheSurAssistant(false); return
      }
      if (s.openCand != null) {
        // Échap dans un champ de la fiche (note, rendez-vous…) quitte le champ,
        // pas la fiche : on perdait la saisie et le dossier d'un seul geste.
        const t = e.target as HTMLElement | null
        if (t && t.closest?.('input, textarea, select, [contenteditable="true"]')) { t.blur(); return }
        fermerParcours(); return
      }
      if (s.openIdx != null) { set({ openIdx: null }) }
    }
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [acctOpen, cmdOpen, s.showClosure, openStageEmail, s.stageModalOpen, s.openCand, s.openIdx, retenir, effacer, renvoiForm, resendIdx, formFill, answersView, compose, groupe])

  // ---- Recherche globale (RechercheGlobale.tsx, lib/recherche.php) : un résultat → sa fiche ou son écran ----
  const openResult = (res: SearchResult) => {
    // un dossier d'implantation : l'assistant (plein écran)
    if (res.lien.startsWith('impl:')) { setImplAssistant({ implId: res.lien.slice(5) }); return }
    // une réponse à un questionnaire : la fiche ET ses réponses (l'ancien lien #candidat=…&form=…)
    if (res.type === 'reponse' && res.lien.startsWith('#candidat=')) {
      const i = s.candidates.findIndex((c) => c.name === res.cand)
      const fm = /[#&]form=(\d+)/.exec(res.lien)
      if (i >= 0) { ouvrirParcours(i); if (fm) { const c = s.candidates[i]; void openAnswers(c.name, c.email ?? '', Number(fm[1])) } return }
    }
    // tout ce qui appartient à une fiche : la fiche (même sans e-mail — le nom suffit)
    if (res.cand) {
      const i = s.candidates.findIndex((c) => c.name === res.cand)
      if (i >= 0) { ouvrirParcours(i); return }
    }
    if (!res.lien) return
    // un lien #/… : l'adresse le dit, appliquerRoute l'ouvre (même adresse = la relire)
    if (window.location.hash === res.lien) appliquerRoute.current()
    else window.location.hash = res.lien
  }

  // ---- auth gate: verify the consultant session before loading anything ----
  const loaded = useRef(false)
  const [lierEmail, setLierEmail] = useState('')   // connexion commune : compte du CRM à relier par son mot de passe
  useEffect(() => {
    setUnauthorizedHandler(() => { loaded.current = false; setUser(null); setAuth('out') })
    // La connexion commune (12/12/2026) : arrivé du cockpit avec un ticket, on l'échange d'abord, puis on le retire de l'adresse.
    const url = new URL(window.location.href)
    const ticket = url.searchParams.get('erp_ticket')
    const avant = ticket
      ? (url.searchParams.delete('erp_ticket'), window.history.replaceState(null, '', url.pathname + url.search + url.hash), echangerTicket(ticket))
      : Promise.resolve(null)
    avant.then((r) => { if (r && 'lier' in r) setLierEmail(r.lier); return getSession() })
      .then((sess) => { setUser(sess.user); setAuth(sess.authenticated ? 'in' : 'out') })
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
    listEquipe().then(setEquipe)
    listReminders().then(setReminders)
    reloadStageFiles()
    reloadStageModules()
    listAnsweredForms().then(setAnsweredForms)
    relireTemplates()
    listNlTypes().then((d) => { if (d) setNlAPreparer(d.aPreparer) })
  }, [auth])
  const doLogout = async () => { await logout(); loaded.current = false; setUser(null); setAuth('out') }

  // À l'ouverture de la modale d'arrêt : proposer l'e-mail si le candidat a une
  // adresse et le SMTP est connecté ; réinitialiser le template.
  useEffect(() => {
    if (!s.showClosure) return
    setStopTpl(''); setStopSubject(''); setStopBody(''); setStopTrad(null); setStopFr(null)
    // Seul l'arrêt prévient le candidat : une clôture « abouti » n'a pas
    // d'écran « Prévenir », la case ne doit donc pas y être cochée d'office.
    setStopMail(closureKind === 'stop' && !!(cd?.email && settings?.smtpConfigured))
  }, [s.showClosure, closureKind])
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
   * Rafraîchit ce qui alimente « À traiter » du Parcours, sans attendre le
   * cycle de 60 secondes.
   *
   * La file a deux moitiés qui ne vivent pas au même rythme : les rappels
   * sont en mémoire et disparaissent aussitôt traités, mais les blocages du
   * parcours et les nouveaux leads viennent de /state et restaient affichés
   * jusqu'à la minute suivante. On voyait donc le compteur mentir après avoir
   * agi.
   *
   * Seul /state est rechargé : les campagnes, réglages et annexes n'ont rien
   * à voir avec cette file et coûteraient cinq requêtes pour rien.
   */
  const rafraichirATraiter = () => {
    if (authRef.current !== 'in' || editingRef.current) return
    void getState().then(applyIfChanged)
  }
  /* « ↻ Rafraîchir » sous le logo (client, 6 nov. 2026 : « un bouton en haut qui rafraîchit les leads Facebook,
   * les mails et les boîtes mail — tout ce qui a à rafraîchir ») : relève IMAP (réponses des candidats et des
   * agences), rattrapage Meta (3 jours, la même règle que le cron), puis l'état, les rappels, les non lus, et
   * l'écran affiché est remonté (`rafraichi`, clé du <main>) pour qu'il relise ses propres données. Pendant une
   * saisie, l'état et l'écran ne sont pas touchés (rien ne se perd). */
  const [rafraichi, setRafraichi] = useState(0)
  const [enRafraichi, setEnRafraichi] = useState(false)
  const toutRafraichir = async () => {
    if (enRafraichi || authRef.current !== 'in') return
    setEnRafraichi(true)
    try {
      const [boite, meta] = await Promise.all([fetchInbox(), metaRefresh()])
      // Puis ce que ferait le cron (pas installé chez l'hébergeur) : après la relève, pour qu'une réponse
      // reçue compte comme signe de vie avant les relances « leads sans réponse ».
      const passes = await lancerPasses()
      const saisie = editingRef.current
      const [etat, rest, n] = await Promise.all([saisie ? Promise.resolve(null) : getState(), listReminders(), unreadMessages()])
      if (etat) applyIfChanged(etat)
      if (rest) setReminders(rest)
      prevUnread.current = n; setUnread(n)
      if (!saisie) setRafraichi((x) => x + 1)
      lireExpAValider()
      const morceaux: string[] = []
      morceaux.push(boite.ok ? `${boite.added ?? 0} e-mail${(boite.added ?? 0) > 1 ? 's' : ''} reçu${(boite.added ?? 0) > 1 ? 's' : ''}` : `boîte e-mail : ${boite.error === 'network' ? 'injoignable' : boite.error}`)
      if (meta.ok) {
        const nouv = (meta.crees ?? 0)
        morceaux.push(`${nouv} lead${nouv > 1 ? 's' : ''} Facebook${nouv ? ' → ✦ Nouveaux' : ''}${meta.enAttente ? ` · ${meta.enAttente} en attente de validation` : ''}`)
      } else morceaux.push(`leads Facebook : ${meta.error || 'échec'}`)
      if (passes.ok && passes.relances) morceaux.push(`${passes.relances} relance${passes.relances > 1 ? 's' : ''} envoyée${passes.relances > 1 ? 's' : ''}`)
      if (passes.ok && passes.clotures) morceaux.push(`${passes.clotures} dossier${passes.clotures > 1 ? 's' : ''} clôturé${passes.clotures > 1 ? 's' : ''} sans réponse`)
      if (!passes.ok) morceaux.push('tâches de fond : échec')
      if (n) morceaux.push(`${n} non lu${n > 1 ? 's' : ''}`)
      showFlash(boite.ok && meta.ok && passes.ok, `Rafraîchi — ${morceaux.join(' · ')}`)
    } finally { setEnRafraichi(false) }
  }
  // Arriver sur le Parcours relit l'état : on y revient justement pour voir
  // l'effet de ce qu'on vient de faire ailleurs. Le Parcours étant l'écran
  // d'arrivée, cet effet tourne AU CHARGEMENT, session pas encore vérifiée :
  // la garde `authRef` de rafraichirATraiter est vitale. Une lecture partie
  // avant celle de [auth] lui faisait répondre « rien de neuf », la
  // sauvegarde automatique ne se débloquait jamais et toute saisie se perdait
  // au rechargement. Ne pas recréer de relecture sans cette garde.
  useEffect(() => { if (s.view === 'parcours') rafraichirATraiter() }, [s.view])
  // Le hash d'une tuile (#analyse/<tuile>) ne vit que le temps de l'Analyse.
  // Quitter l'Analyse par un onglet le laissait dans l'adresse, et chaque
  // rechargement rouvrait alors la tuile au lieu du Parcours, l'écran
  // d'arrivée. replaceState : pas d'entrée d'historique, pas de hashchange.
  useEffect(() => {
    if (s.view !== 'analyse' && /^#analyse\//.test(window.location.hash))
      history.replaceState(history.state, '', window.location.pathname + window.location.search)
  }, [s.view])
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
      listEquipe().then((e) => { if (e.length) setEquipe(e) })
      reloadStageFiles()
      reloadStageModules()
      listAnsweredForms().then(setAnsweredForms)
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
  // Charger les e-mails du candidat à l'ouverture.
  useEffect(() => {
    setOpenStageEmail(null)
    const c = s.openCand != null ? s.candidates[s.openCand] : null
    if (c?.name) {
      listMessages({ prospect: c.name }).then((r) => {
        setCandMsgs(r.messages)
        // Ouvrir la fiche, c'est lire ses réponses SMS : il quitte « À traiter ».
        // La liste chargée garde « nouveau » sur la bulle le temps de la lecture.
        if (r.messages.some((m) => m.direction === 'entrant' && m.channel === 'sms' && m.read === false)) smsLu(c.name)
      })
      listAppointments(c.name).then((r) => setCandAppts(r.appointments))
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
  /** « Pierre · Loïc » : qui s'occupe de l'étape i ('' = personne). Un compte
   *  désactivé resté sur l'étape est nommé, marqué « (inactif) ». */
  const quiEtape = (i: number) => (s.stages[i]?.ownerIds ?? [])
    .map((id) => { const m = equipe.find((x) => x.id === id); return m ? m.name + (m.active ? '' : ' (inactif)') : '' })
    .filter(Boolean).join(' · ')
  const patchDocs = (fn: (d: Stage['docs']) => Stage['docs']) => set((st) => {
    if (st.openIdx == null) return {}
    const stages = st.stages.slice(); const cur = { ...stages[st.openIdx] }
    cur.docs = fn(cur.docs.slice()); stages[st.openIdx] = cur; return { stages }
  })
  const addStage = () => set((st) => {
    const stages = st.stages.concat([{ name: 'Nouvelle étape', blocking: false, subject: "Objet de l'e-mail", body: 'Bonjour {prenom},\n\n', docs: [], ownerIds: [], jalons: [], delaiMin: null, delaiUnite: 'jours' }])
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
      const shift = (k: number) => (k === idx ? null : k > idx ? k - 1 : k)
      // Le départ d'un délai pointe une étape : il la suit (supprimée → l'étape précédente).
      const stages = st.stages.filter((_, j) => j !== idx).map((sg) => (sg.delaiDepuis == null ? sg : { ...sg, delaiDepuis: shift(sg.delaiDepuis) }))
      const candidates = st.candidates.map((c) => ({
        ...c,
        stageIdx: clamp(c.stageIdx > idx ? c.stageIdx - 1 : c.stageIdx, stages.length),
        closedStageIdx: c.closedStageIdx == null ? c.closedStageIdx : (shift(c.closedStageIdx) ?? clamp(c.closedStageIdx, stages.length)),
        docState: remapDocState(c.docState, shift),
        stageDates: remapEtapes(c.stageDates, shift),
        jalons: remapEtapes(c.jalons, shift),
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
      for (let k = 0; k < stages.length; k++) if (stages[k].delaiDepuis != null) stages[k] = { ...stages[k], delaiDepuis: swap(stages[k].delaiDepuis!) }
      const candidates = st.candidates.map((c) => ({
        ...c,
        stageIdx: swap(c.stageIdx),
        closedStageIdx: c.closedStageIdx == null ? c.closedStageIdx : swap(c.closedStageIdx),
        docState: remapDocState(c.docState, swap),
        stageDates: remapEtapes(c.stageDates, swap),
        jalons: remapEtapes(c.jalons, swap),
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
  /** Un e-mail vient de PARTIR vers lui : il n'est plus « Nouveau » — tout de
   *  suite, sans attendre la prochaine lecture de l'état (l'envoi d'un e-mail
   *  ne fait pas avancer la révision). Le serveur dit la même chose ensuite. */
  /** Ses réponses SMS sont lues (fiche ouverte, réponse envoyée) : il quitte
   *  « À traiter » tout de suite ; `serveur` = le dire aussi à la base. */
  const smsLu = (nom: string, serveur = true) => {
    if (serveur) void marquerSmsLu(nom)
    set((st) => ({ candidates: st.candidates.map((c) => (c.name === nom && c.smsNonLu ? { ...c, smsNonLu: null } : c)) }))
  }
  /** Ses réponses au questionnaire sont LUES (modale des réponses, volet de
   *  l'écran Questionnaires, onglet Questionnaires de la fiche ; client, déc.
   *  2026 : « une fois lu, il ne se remet plus en nouveau questionnaire
   *  rempli ») : le badge 📝 Nouveau s'éteint et il quitte « À lire » tout de
   *  suite, pour toute l'équipe ensuite (serveur). Un questionnaire rempli
   *  APRÈS redevient nouveau. */
  const questLu = (nom: string) => {
    const c = s.candidates.find((x) => x.name === nom)
    if (!c || formulaireBadge(c)?.etat !== 'nouveau') return
    void marquerQuestionnaireLu(nom)
    set((st) => ({ candidates: st.candidates.map((x) => (x.name === nom ? { ...x, questLuAt: nowDb() } : x)) }))
  }
  const marquerMailParti = (nom: string) => set((st) => ({
    candidates: st.candidates.map((c) => {
      if (c.name !== nom) return c
      const at = nowDb()
      const pm = c.premierMail
      return {
        ...c,
        premierMailAt: (c.premierMailAt ?? '').trim() ? c.premierMailAt : at,
        // La colonne « 1er e-mail » suit tout de suite ; la prochaine lecture
        // de l'état dira le reste (rebond, preuve de réception).
        premierMail: !pm || pm.statut === 'jamais' || pm.statut === 'echec' || pm.statut === 'revenu'
          ? { statut: 'parti' as const, at: pm?.statut === 'revenu' && pm.at ? pm.at : at, par: user?.name ?? '', n: (pm?.statut === 'revenu' ? pm.n ?? 1 : 0) + 1, dernier: at }
          : { ...pm, n: (pm.n ?? 1) + 1, dernier: at },
      }
    }),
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
  /** Les questionnaires que le candidat a REÇUS : ceux des étapes qu'il a
   *  atteintes (la sienne comprise), un par formulaire. Ne regarder que l'étape
   *  en cours rendait la colonne vide dès l'étape suivante — le formulaire de
   *  l'étape 1 n'était plus suivi nulle part (client : « je dois pouvoir voir
   *  s'ils ont répondu au formulaire »). */
  const questionnairesRecus = (c: Candidate): { fid: number; nom: string; etape: number }[] => {
    const ici = clamp(c.stageIdx, s.stages.length)
    const vus = new Set<number>()
    const out: { fid: number; nom: string; etape: number }[] = []
    for (const m of stageModules.slice().sort((a, b) => a.stageIdx - b.stageIdx)) {
      if (!m.enabled || m.moduleKey !== 'questionnaire' || m.stageIdx > ici) continue
      const fid = Number((m.config as { formId?: number } | null)?.formId ?? 0)
      if (fid <= 0 || vus.has(fid)) continue
      vus.add(fid)
      out.push({ fid, nom: m.title || `Questionnaire n° ${fid}`, etape: m.stageIdx })
    }
    return out
  }

  /** Les formulaires remplis par chaque adresse, le plus récent d'abord. */
  const formulairesDe = useMemo(() => {
    const m = new Map<string, ReponseForm[]>()
    for (const [k, r] of answeredForms) {
      const e = k.slice(0, k.lastIndexOf('|'))
      const l = m.get(e) ?? []
      l.push(r)
      m.set(e, l)
    }
    for (const l of m.values()) l.sort((a, b) => (quandMs(b.at) || 0) - (quandMs(a.at) || 0))
    return m
  }, [answeredForms])
  /**
   * Le badge « Formulaire » d'une ligne du Parcours (client, oct. 2026 :
   * « un badge si un nouveau formulaire a été rempli », puis « je dois pouvoir
   * voir s'ils ont répondu au formulaire ») :
   *  · 📝 Nouveau — un formulaire rempli, et RIEN n'a bougé sur le dossier
   *    depuis (la réponse elle-même avance la date d'activité : on compare à
   *    deux minutes près). Le premier geste du consultant — note, e-mail,
   *    appel, étape — le fait passer à la suite. 30 jours au plus.
   *  · ✓ Rempli — tous les questionnaires reçus sont remplis.
   *  · ✓ 1/2 — une partie seulement (lesquels : info-bulle).
   *  · Pas rempli — il en a reçu, il n'en a rempli aucun.
   * « Reçus » = ceux des étapes qu'il a atteintes (`questionnairesRecus`) ;
   * un formulaire rempli hors parcours compte aussi.
   */
  const formulaireBadge = (c: Candidate): { etat: 'nouveau' | 'attente' | 'partiel' | 'rempli'; titre: string; fait: number; total: number } | null => {
    const em = (c.email ?? '').trim().toLowerCase()
    const reps = em ? formulairesDe.get(em) ?? [] : []
    const le = (r: ReponseForm) => { const t = quandMs(r.at); return Number.isFinite(t) ? new Date(t).toLocaleString('fr-BE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }).replace(' ', ' à ') : '' }
    const nom = (r: ReponseForm) => `« ${r.nom || `Formulaire n° ${r.formId}`} »`
    const recus = questionnairesRecus(c)
    const parFid = new Map(reps.map((r) => [r.formId, r]))
    const horsParcours = reps.filter((r) => !recus.some((q) => q.fid === r.formId))
    const lignes = [
      ...recus.map((q) => { const r = parFid.get(q.fid); return r ? `✓ ${nom(r)} — rempli le ${le(r)}` : `✗ « ${q.nom} » (étape ${q.etape + 1}) — pas encore rempli` }),
      ...horsParcours.map((r) => `✓ ${nom(r)} — rempli le ${le(r)}`),
    ]
    const total = recus.length + horsParcours.length
    const fait = recus.filter((q) => parFid.has(q.fid)).length + horsParcours.length
    if (!total) return null
    const der = reps[0]
    if (der && !c.closed) {
      const t = quandMs(der.at)
      const depuis = Math.max(quandMs(c.lastActivityAt) || 0, quandMs(c.stageChangedAt) || 0)
      // Réponses déjà ouvertes par l'équipe : plus « nouveau » (le serveur et le
      // navigateur n'ont pas la même horloge : une minute de marge).
      const lu = quandMs(c.questLuAt)
      if (Number.isFinite(t) && horloge - t < 30 * 86400000 && t >= depuis - 2 * 60000 && !(Number.isFinite(lu) && lu >= t - 60000))
        return { etat: 'nouveau', fait, total, titre: `Nouveau formulaire rempli : ${nom(der)}, le ${le(der)} — rien n'a bougé sur le dossier depuis. Ouvrez la fiche pour lire ses réponses.\n${lignes.join('\n')}` }
    }
    const sansMail = em ? '' : '\nPas d’adresse e-mail sur la fiche : ses réponses ne peuvent pas lui être rattachées.'
    if (!fait) return { etat: 'attente', fait, total, titre: `Pas encore rempli.\n${lignes.join('\n')}${sansMail}` }
    if (fait < total) return { etat: 'partiel', fait, total, titre: `${fait} questionnaire${fait > 1 ? 's' : ''} rempli${fait > 1 ? 's' : ''} sur ${total}.\n${lignes.join('\n')}` }
    return { etat: 'rempli', fait, total, titre: `Rempli.\n${lignes.join('\n')}` }
  }

  /** La réponse la plus récente d'un candidat (tous questionnaires). */
  const derniereReponse = (c: Candidate): ReponseForm | null => {
    const em = (c.email ?? '').trim().toLowerCase()
    return em ? formulairesDe.get(em)?.[0] ?? null : null
  }
  const derniereReponseMs = (c: Candidate): number => { const r = derniereReponse(c); return r ? quandMs(r.at) : NaN }
  /** « Questionnaires » du rail (client, nov. 2026) — À lire = la règle du badge « 📝 Nouveau » : rempli, rien n'a bougé depuis. */
  const questALire = (c: Candidate): boolean => !c.closed && !c.autoArchived && formulaireBadge(c)?.etat === 'nouveau'
  /** Tous les remplis : un questionnaire rempli ces 30 derniers jours, dossier ouvert. */
  const questRempli = (c: Candidate): boolean => {
    if (c.closed || c.autoArchived) return false
    const t = derniereReponseMs(c)
    return Number.isFinite(t) && horloge - t < 30 * 86400000
  }

  /**
   * « Renvoyer l'étape 1 » : pourquoi un dossier n'est PAS coché d'office
   * (client, oct. 2026 — règles validées : étape 1 seulement, questionnaire
   * pas rempli, 7 jours de pause). null = coché.
   */
  const raisonRenvoiE1 = (c: Candidate): string | null => {
    const i = clamp(c.stageIdx, s.stages.length)
    if (i > 0) return `déjà à l'étape ${i + 1}`
    const pm = c.premierMail
    if (pm?.statut === 'revenu') return 'adresse revenue — à corriger'
    const em = (c.email ?? '').trim().toLowerCase()
    for (const m of stageModules) {
      if (!m.enabled || m.moduleKey !== 'questionnaire' || m.stageIdx !== 0) continue
      const r = answeredForms.get(`${em}|${Number((m.config as { formId?: number } | null)?.formId ?? 0)}`)
      if (r) return `questionnaire rempli le ${jjmm(r.at)}`
    }
    const der = quandMs(pm?.dernier)
    if (Number.isFinite(der) && horloge - der < 7 * 86400000) return `e-mail parti le ${jjmm(pm?.dernier)}`
    return null
  }
  /** Après un envoi groupé du 1er e-mail ou un renvoi de l'étape 1 : la colonne
   *  suit tout de suite ; la relecture (l'API franchise a fait avancer
   *  `state_seen`) donne la vérité du serveur. */
  const apresPremierMail = (res: PremierMailEnvoi[], renvoi: boolean) => {
    const at = nowDb()
    const parAdr = new Map(res.map((r) => [r.email, r]))
    set((st) => ({
      candidates: st.candidates.map((c) => {
        const r = parAdr.get((c.email ?? '').trim().toLowerCase())
        if (!r) return c
        const pm = c.premierMail
        if (r.statut === 'envoye' && pm && (pm.statut === 'parti' || pm.statut === 'recu' || pm.statut === 'revenu'))
          return { ...c, premierMail: { ...pm, statut: pm.statut === 'revenu' ? 'parti' as const : pm.statut, n: (pm.n ?? 1) + 1, dernier: at } }
        if (r.statut === 'envoye') return { ...c, premierMailAt: (c.premierMailAt ?? '').trim() ? c.premierMailAt : at, premierMail: { statut: 'parti' as const, at, par: user?.name ?? '', sujet: r.sujet, n: 1, dernier: at } }
        if (r.statut === 'echec' && (!pm || pm.statut === 'jamais' || pm.statut === 'echec')) return { ...c, premierMail: { statut: 'echec' as const, at, n: (pm?.n ?? 0) + 1, motif: r.erreur ?? '' } }
        return c
      }),
    }))
    const n = res.filter((r) => r.statut === 'envoye').length
    const nSms = res.filter((r) => r.sms?.statut === 'envoye').length
    if (n) showFlash(true, renvoi
      ? `Étape 1 renvoyée à ${n} candidat${n > 1 ? 's' : ''}${nSms ? ` · ${nSms} SMS` : ''}.`
      : `${n} premier${n > 1 ? 's' : ''} e-mail${n > 1 ? 's' : ''} envoyé${n > 1 ? 's' : ''}${nSms ? ` · ${nSms} SMS` : ''}.`)
    rafraichirATraiter()
  }

  // Changer de fiche, c'est repartir à blanc : la fenêtre d'arrêt et celle de
  // renvoi appartiennent au candidat précédent. Restées ouvertes (ou en
  // attente, invisibles), elles resurgissaient sur le suivant — pré-remplies
  // avec son motif, sa note, l'étape à renvoyer.
  /** Rendez-vous pour une étape d'un candidat : titre, durée et lieu de
   *  l'étape, demain 10 h par défaut (une date à corriger vaut mieux qu'un
   *  champ vide). */
  const rdvPourEtape = (c: Candidate, stageIdx: number) => {
    const stg = s.stages[clamp(stageIdx, N)]
    const d = new Date(); d.setDate(d.getDate() + 1); d.setHours(10, 0, 0, 0)
    const p2 = (x: number) => String(x).padStart(2, '0')
    const quand = `${d.getFullYear()}-${p2(d.getMonth() + 1)}-${p2(d.getDate())}T10:00`
    return {
      candidat: c.name,
      cible: { kind: 'nouveau' as const, candidat: c.name, titre: `${stg?.name ?? 'Rendez-vous'} — ${c.name}`, quand, dureeMin: stg?.apptDurationMin ?? 60, lieu: stg?.apptLocation || '' },
    }
  }
  /** L'étape pour laquelle on prend rendez-vous : la suivante si elle en exige
   *  un (c'est elle qu'on prépare), sinon celle affichée. */
  const etapeRdv = (c: Candidate, affichee: number) => {
    const ici = clamp(c.stageIdx, N)
    const suiv = ici + 1 < N ? s.stages[ici + 1] : null
    return suiv?.needsAppointment && affichee === ici ? ici + 1 : affichee
  }
  const ouvrirParcours = (idx: number) => { setResendIdx(null); setRenvoiForm(null); setRdvForm(null); setEffacer(null); setRemiseDip(null); setRecommencer(null); setWizCand(idx); setFicheVue(null); set({ openCand: idx, stageModalOpen: false, viewStage: null, showClosure: false, closureNote: '', closureReason: '' }) }
  /**
   * Écran Leads : ouvre la fiche d'un lead d'après son e-mail (comparé comme le
   * lien #candidat=, minuscules et sans espaces). Plusieurs fiches pour une
   * adresse : la première OUVERTE, sinon la première — la règle du serveur
   * pour la colonne Emplacement, sinon la ligne montrerait une fiche et le
   * clic en ouvrirait une autre. Fiche créée à l'instant, pas encore dans
   * l'état chargé : on relit /state une fois. La vue ne change pas — la fiche
   * se pose par-dessus n'importe quel écran.
   */
  const ouvrirFicheParEmail = async (email: string) => {
    const cle = email.trim().toLowerCase()
    if (!cle) return
    let idx = indexParEmail(s.candidates, cle)
    if (idx < 0) {
      const d = await getState()
      if (d && d !== STATE_UNCHANGED && applyServerState(d)) idx = indexParEmail(d.candidates, cle)
    }
    if (idx < 0) { showFlash(false, `Aucune fiche avec l'adresse ${cle} — rechargez la page (Ctrl+Maj+R) si elle vient d'être créée.`); return }
    ouvrirParcours(idx)
  }
  /**
   * Après « Nouveau candidat » : la fiche rejoint l'état et s'ouvre ; l'e-mail
   * de son étape est proposé si on l'a demandé. `resterIci` : créée depuis
   * l'écran Leads, la fiche s'ouvre par-dessus sans quitter l'écran.
   */
  const apresCreation = (c: Candidate, envoyerMail: boolean, resterIci = false) => {
    // Une fiche neuve rejoint le Parcours, l'unique écran des
    // personnes : « Contacts » et « Candidats » n'existent plus, y
    // envoyer la vue laissait un écran vide après l'encodage.
    // Sa fiche s'ouvre aussitôt — la même que partout ailleurs, et non
    // l'ancien tiroir : un encodage se termine sur le dossier, prêt à
    // valider la première étape.
    setWizCand(s.candidates.length)
    set((st) => ({ candidates: [...st.candidates, c], view: resterIci ? st.view : 'parcours', openCand: st.candidates.length, stageModalOpen: false, viewStage: null }))
    showFlash(true, `Candidat « ${c.name} » ajouté${c.campaignId ? ' et relié à sa campagne' : ''}. ${resterIci ? 'Sa fiche est ouverte.' : 'Sa ligne s\'ouvre dans le Parcours.'}`)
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
      noSmtp: `Candidat « ${c.name} » ajouté. Connectez l'e-mail (Paramètres → Connexions → E-mail) pour envoyer l'e-mail de l'étape ${idx + 1} « ${etapeArrivee.name} ».`,
    })
  }
  /** Emplacements actifs (ni archivés ni attribués), triés : ceux qu'on peut donner à un lead. */
  const lieuxActifs: LieuActif[] = s.opportunities.filter((o) => !o.archived)
    .map((o) => ({ id: o.id, label: oppName(o), city: o.city, spot: o.spot }))
    .sort((a, b) => a.label.localeCompare(b.label, 'fr'))
  /**
   * Écran Leads → formulaire « Nouveau candidat », prérempli avec ce que la
   * fiche porte déjà, à défaut ce que le journal sait du lead (le formulaire
   * complète ensuite les champs restés vides avec la lecture chez Meta).
   */
  const ouvrirFormulaireLead = (l: MetaLeadLog, fiche: Candidate | null, notes: { text: string; date?: string }[], suggestions: string[]) => {
    const plateforme = /insta/i.test(l.platform) ? 'Instagram' : 'Facebook'
    const [p0 = '', ...reste] = (fiche?.name || l.name || '').trim().split(/\s+/)
    const aNoms = !!((fiche?.firstName || '').trim() || (fiche?.lastName || '').trim())
    const lieu = fiche?.oppId != null ? s.opportunities.find((o) => o.id === fiche.oppId && !o.archived) ?? null : null
    // Langue : celle de la fiche ; sans fiche, celle réglée sur le formulaire Meta.
    const langForm = l.formId ? settings?.metaForms?.[l.formId]?.lang : undefined
    setFormLead({
      leadId: l.id, plateforme, form: l.form, campaign: l.campaign, fiche, notes, suggestions,
      initial: {
        firstName: aNoms ? (fiche?.firstName || '').trim() : p0,
        lastName: aNoms ? (fiche?.lastName || '').trim() : reste.join(' '),
        email: (fiche?.email || l.email || '').trim(),
        phone: (fiche?.phone || l.phone || '').trim(),
        postalCode: (fiche?.postalCode || '').trim(),
        localite: (fiche?.localite || '').trim(),
        zone: lieu ? oppName(lieu) : fiche && fiche.zone.trim() && fiche.zone !== PENDING_ZONE ? fiche.zone.trim() : '',
        source: (fiche?.source || '').trim() || plateforme,
        campaignId: fiche ? fiche.campaignId ?? null : (l.campaign.trim() ? campaigns.find((k) => k.name.trim() === l.campaign.trim())?.id ?? null : null),
        gender: fiche?.gender || '', ageBracket: fiche?.ageBracket || '',
        lang: fiche?.lang || (langForm === 'fr' || langForm === 'nl' || langForm === 'en' ? langForm : 'fr'),
        notes: '',
      },
    })
  }
  /**
   * « Compléter la fiche » (formulaire ouvert depuis l'écran Leads) : écrit sur
   * la fiche EXISTANTE — mêmes règles que l'onglet Profil : renommage par le
   * serveur (rendez-vous, rappels, messages, documents suivent), `zone` et
   * `oppId` ensemble, note privée. Ne compte comme un mouvement que si une
   * note est posée : compléter des coordonnées n'est pas avoir appelé.
   * @returns une raison lisible quand rien n'a été fait, sinon null.
   */
  const completerLead = async (fl: LeadPourFormulaire, v: ValeursCandidat): Promise<string | null> => {
    const ancienEmail = (fl.fiche?.email || '').trim().toLowerCase()
    const idx = indexParEmail(s.candidates, ancienEmail)
    if (idx < 0) return 'Fiche introuvable — rechargez la page.'
    const ancienNom = s.candidates[idx].name
    const prenom = v.firstName.trim(); const nomFam = v.lastName.trim()
    const nom = `${prenom} ${nomFam}`.trim()
    if (!nom) return 'Renseignez au moins un prénom ou un nom.'
    const em = v.email.trim().toLowerCase()
    if (!em) return "L'e-mail est la clé de la fiche (étapes, espace candidat, journal des leads) : il ne peut pas être vidé."
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(em)) return "Cette adresse e-mail n'est pas valide."
    if (em !== ancienEmail && s.candidates.some((x, i) => i !== idx && (x.email || '').trim().toLowerCase() === em)) return `Une autre fiche porte déjà l'adresse ${em}.`
    if (nom !== ancienNom) {
      const ok = await renameCandidate({ oldName: ancienNom, newName: nom, firstName: prenom, lastName: nomFam })
      if (ok !== true) return ok
      setReminders((rs) => rs.map((r) => (r.candidate === ancienNom ? { ...r, candidate: nom } : r)))
    }
    const o = v.zone ? s.opportunities.find((x) => !x.archived && oppName(x) === v.zone) ?? null : null
    const note = v.notes.trim()
    const author = user?.name || user?.email || 'Consultant'
    set((st) => {
      // Par l'ANCIENNE adresse, relue dans le setter : l'index du rendu a pu bouger.
      const i = indexParEmail(st.candidates, ancienEmail)
      if (i < 0) return {}
      return {
        candidates: st.candidates.map((x, j) => (j !== i ? x : {
          ...x, name: nom, firstName: prenom, lastName: nomFam, email: em, phone: v.phone.trim(), postalCode: v.postalCode.trim(),
          localite: v.localite.trim(),
          source: v.source.trim(), campaignId: v.campaignId, gender: v.gender as Candidate['gender'], ageBracket: v.ageBracket, lang: v.lang,
          // Vide = « En attente » ; un emplacement actif = libellé ET opp_id ;
          // un ancien libellé gardé tel quel = rien ne bouge.
          ...(!v.zone ? { zone: PENDING_ZONE, oppId: null } : o ? { zone: oppName(o), oppId: o.id } : {}),
          ...(note ? { notes: [{ text: note, private: true, author, date: "à l'instant" } as Note, ...x.notes], lastActivityAt: nowDb() } : {}),
        })),
      }
    })
    // Adresse corrigée : la ligne du journal la suit, sinon elle perdrait sa fiche.
    if (em !== ancienEmail) void metaLierLead(fl.leadId, em).then(() => setJournalTick((t) => t + 1))
    setFormLead(null)
    ouvrirParcours(idx)
    showFlash(true, `Fiche de ${nom} complétée${o ? ` — ${oppName(o)}` : !v.zone ? ' — emplacement en attente' : ''}. Elle est ouverte : appelez, puis validez l'étape.`)
    return null
  }
  /** Fiche passée au Suivi franchisé (interrupteur allumé) : son parcours se termine au cockpit. */
  const passeAuSuivi = (c?: Candidate | null) => !!(sfActif && c?.suiviFranchiseLe)
  const fermerParcours = () => { setResendIdx(null); setRenvoiForm(null); setRdvForm(null); setEffacer(null); setRemiseDip(null); setRecommencer(null); setWizCand(null); setFicheVue(null); set({ openCand: null, showClosure: false, closureNote: '', closureReason: '' }) }
  /** Arrêter (ou clôturer) : une seule fenêtre, ouverte depuis la fiche. */
  const ouvrirArret = (kind: 'stop' | 'abouti') => {
    // Passée au Suivi franchisé : « Parcours abouti » se pose au cockpit, à l'étape Ouverture — ici, seulement « Arrêter ».
    if (kind === 'abouti' && passeAuSuivi(cd)) { showFlash(false, ABOUTI_AU_COCKPIT); return }
    setClosureKind(kind)
    set({ showClosure: true, closureNote: '', closureReason: kind === 'abouti' ? 'Parcours abouti — boutique ouverte' : '' })
  }
  // La fiche lit ses données via `openCand`. Tout ce qui le remet à null
  // (Échap, recherche, raccourcis de navigation) ferme aussi la fiche :
  // sinon elle restait affichée avec des boutons qui ne faisaient plus rien.
  useEffect(() => {
    setResendIdx(null)
    // Un rendez-vous ouvert POUR la fiche qu'on affiche reste ouvert (barre de
    // commande : on ouvre la fiche et le formulaire d'un même geste) ; un
    // formulaire d'un autre candidat ne doit pas resurgir sur celui-ci.
    setRdvForm((f) => (f && s.openCand != null && s.candidates[s.openCand]?.name === f.candidat ? f : null))
    if (s.openCand == null && wizCand != null) { setWizCand(null); setFicheVue(null) }
    if (s.openCand == null && s.showClosure) set({ showClosure: false, closureNote: '', closureReason: '' })
  }, [s.openCand])
  /** Nom du candidat dont la fiche est ouverte — pour qu'une réponse réseau
   *  tardive ne remplisse pas le fil d'un AUTRE candidat ouvert entre-temps. */
  const ficheNomRef = useRef<string | null>(null)
  ficheNomRef.current = s.openCand != null ? s.candidates[s.openCand]?.name ?? null : null
  const rafraichirFil = (nom: string) => listMessages({ prospect: nom }).then((r) => { if (ficheNomRef.current === nom) setCandMsgs(r.messages) })

  // Épingle / désépingle une annotation. Une note étoilée est mise à part
  // (section « épinglées ») ; la retirer la renvoie dans le fil d'activité.
  const toggleNoteStar = (idx: number) => patchCand((c) => { c.notes = c.notes.map((n, i) => (i === idx ? { ...n, starred: !n.starred } : n)) })
  /**
   * Ouvre l'aperçu de l'e-mail de l'étape pour le candidat (variables résolues),
   * prêt à l'envoi. Renvoie true si l'aperçu s'affiche, false sinon (pas d'e-mail
   * configuré, pas d'adresse candidat, ou SMTP non connecté). Les messages
   * d'invite (`msg`) permettent d'adapter le libellé selon le contexte
   * (validation d'étape vs encodage manuel d'un nouveau candidat).
   */
  /** `msg.withForm === false` : on n'attache pas le questionnaire — relancer
   *  quelqu'un qui a déjà répondu en lui redemandant de remplir agace. */
  const sendStageEmail = async (c: Candidate, stage: Stage, stageIdx: number, msg?: { noEmail?: string; noSmtp?: string; withForm?: boolean; origine?: 'encodage'
    /** Réglages tout juste enregistrés depuis l'aperçu : `settings` de cette closure serait encore l'ancien. */
    reglages?: AiSettings
    /** Site choisi dans l'aperçu : ses coordonnées remplissent {responsable_site}… même sans rendez-vous qui le désigne. */
    site?: AppLocation }): Promise<boolean> => {
    const reglages = msg?.reglages ?? settings
    let subjTpl = (stage.subject || '').trim()
    let bodyTpl = (stage.body || '').trim()
    if (!subjTpl && !bodyTpl) return false                 // pas d'e-mail configuré pour cette étape
    // Langue du candidat : le gabarit FRANÇAIS est traduit AVANT d'y placer
    // les {variables} (elles traversent la traduction intactes, et le cache
    // sert à tous les candidats de la même langue). Le nom de l'étape aussi :
    // {etape} ne doit pas rester en français au milieu d'un e-mail néerlandais.
    const lang = langOf(c.lang)
    let trad: { ok: boolean; ia: boolean } = { ok: true, ia: false }
    let etapeLangue = stage.name
    if (lang !== 'fr') {
      // Le nom de l'étape n'est demandé que si le modèle le cite : sa
      // traduction manquante marquait tout l'e-mail « non traduit » (comme
      // pour le SMS d'étape).
      const avecEtape = /\{etape\}/.test(subjTpl + bodyTpl)
      const t = await traduire(avecEtape ? [subjTpl, bodyTpl, stage.name] : [subjTpl, bodyTpl], lang)
      ;[subjTpl, bodyTpl] = t.textes
      if (avecEtape) etapeLangue = t.textes[2]
      trad = { ok: t.ok, ia: t.ia }
    }
    if (!c.email) { showFlash(false, msg?.noEmail ?? `Étape validée. Renseignez l'e-mail de ${c.name} dans son dossier pour l'envoi automatique.`); return false }
    if (!settings?.smtpConfigured) { showFlash(false, msg?.noSmtp ?? `Étape validée. Connectez l'e-mail (Paramètres → Connexions → E-mail) pour l'envoi automatique.`); return false }
    // Rendez-vous du candidat → alimente les variables {rdv_*} du modèle.
    const appts = (await listAppointments(c.name)).appointments
    const apptVu = nextAppointment(appts)
    const vars = buildVars(c, stage, reglages, apptVu, msg?.site)
    vars.etape = etapeLangue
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
    }
    // L'espace candidat n'existe plus (client, oct. 2026) : plus de compte ouvert,
    // de mot de passe ni de lien de connexion dans un e-mail. Une ligne d'un
    // ancien modèle qui cite {mdp} {portail} {lien_direct} {acces_portail} {login}
    // disparaît (le modèle n'est pas réécrit : ses traductions restent valables).
    const used = varsUsed(subjTpl + '\n' + bodyTpl)
    const secret: string | undefined = undefined
    for (const k of VARS_ESPACE) vars[k] = ''
    subjTpl = subjTpl.replace(RE_VARS_ESPACE, '').replace(/\s{2,}/g, ' ').trim()
    bodyTpl = bodyTpl.replace(RE_LIGNE_ESPACE, '')
    // Pas de lien de questionnaire (renvoi « simple rappel », ou aucun
    // questionnaire relié) : la ligne qui le portait disparaît plutôt que de
    // partir vide (« 👉 Compléter le formulaire : ») — la règle de l'accusé
    // automatique de la page franchise.
    if (!vars.formulaire && used.has('formulaire')) bodyTpl = bodyTpl.replace(/^.*\{formulaire\}.*(\r?\n)?/gm, '')
    const subject = applyVars(subjTpl, vars)
    let body = applyVars(bodyTpl, vars)
    // Questionnaire de l'étape : si le modèle ne place pas {formulaire} lui-même,
    // le bouton « Remplir le questionnaire » est ajouté automatiquement — sauf si
    // l'étape l'a désactivé (case dans Paramètres → Recrutement → Parcours).
    if (vars.formulaire && !used.has('formulaire') && stage.formButton !== false) body += `\n\n${fixe('lien.questionnaire', lang)} : ${vars.formulaire}`
    // Plus rien n'est ajouté d'office : le lien vers l'espace candidat partait
    // en pied de CHAQUE e-mail d'étape sans qu'aucun réglage ne le commande —
    // y compris le tout premier, où on ne veut pas encore envoyer le candidat
    // dans son espace. Pour l'y mettre, deux chemins explicites : écrire
    // {portail} (ou {mdp}) dans le modèle, ou cocher « Lien de connexion
    // directe » sur l'étape.
    // E-mail avec rendez-vous : bouton « Ajouter à mon calendrier » (Google Agenda).
    const apptForMail = nextAppointment(appts)
    if (apptForMail && (stage.needsAppointment || used.has('rdv_date') || used.has('rdv_heure'))) body += `\n\n${fixe('lien.calendrier', lang)} : ${gcalUrl(apptForMail, lang)}`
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
        : apptForMail && u === gcalUrl(apptForMail, lang) ? 'ajouté avec le rendez-vous'
        : 'écrit dans le modèle'
      liens.push({ label: mailLinkLabel(u), url: u, origine })
    }
    // Les pièces jointes, calculées par le serveur avec LA MÊME règle que
    // l'envoi : c'est la seule façon que l'aperçu ne mente pas sur ce qu'il
    // annonce en pied de fenêtre depuis toujours.
    setPreviewAnnexes(null)
    setAnnexesExclues(new Set()); setAnnexesAjout([]); setAnnexesChoix([])
    // Ce qu'on peut AJOUTER à la main : les documents du candidat (toutes
    // étapes) et les documents génériques de la bibliothèque — jamais le
    // document personnalisé d'un autre candidat (fuite de données).
    void listDocuments().then((all) => setAnnexesChoix(all.filter((d) => !d.prospect || d.prospect === c.name)))
    setComplet({})
    // Le site du rendez-vous, présélectionné dans « Compléter maintenant ».
    const iSite = msg?.site
      ? (reglages?.apptLocations ?? []).findIndex((l) => l.label === msg.site!.label && l.address === msg.site!.address)
      : siteDuRdv(reglages, apptVu)
    setSiteSel(iSite >= 0 ? String(iSite) : '')
    setSiteForm(iSite >= 0 ? { ...(reglages?.apptLocations ?? [])[iSite] } : { label: '', address: '' })
    setSiteSurRdv(true)
    // Les documents reliés à l'étape et cochés « joint à l'e-mail » sont
    // produits ICI, avant de compter les pièces jointes. Ils ne l'étaient qu'à
    // la validation d'étape : un simple renvoi partait donc sans la brochure,
    // et l'aperçu n'avait rien à annoncer.
    await autoGenStageDocs(c, stage.name)
    const nextIdx = Math.min(N - 1, stageIdx + 1)
    void stageAttachments({ prospect: c.name, stage: stage.name, stageIdx, nextIdx: nextIdx > stageIdx ? nextIdx : undefined, lang: langOf(c.lang) })
      .then((r) => setPreviewAnnexes({ items: r.attachments, total: r.total, limit: r.limit }))
    setPvOnglet(''); setPvEdit(false); setPvImport(false)
    setStagePreview({ c, stage, stageIdx, subject, body, secret, origine: msg?.origine, manques: { vides, brutes, rdvPasse, questionnaireAbsent }, liens, lang, trad, appt: apptVu,
      formId: stageForm && vars.formulaire ? Number((stageForm.config as { formId?: number }).formId) : 0,
      orig: { subject, body }, formUrl: vars.formulaire || '' })   // aperçu avant envoi
    return true
  }
  /** Ce que le volet de droite de l'aperçu montre : les pièces automatiques
   *  (décochées comprises, marquées) puis les documents ajoutés à la main. */
  const piecesPv: PieceVue[] = stagePreview ? [
    ...(previewAnnexes?.items ?? []).filter((a) => a.key).map((a) => ({ key: a.key, name: a.name, size: a.size, lang: a.lang, repli: a.repli, exclue: annexesExclues.has(a.key) })),
    ...annexesAjout.map((d) => ({ key: 'doc:' + d.id, name: d.name })),
  ] : []
  const ongletPv = ongletValide(pvOnglet, piecesPv, stagePreview?.formId ?? 0)
  /** Texte retouché à la main (« ✎ Modifier ») : pour CET envoi, le modèle ne change pas. */
  const pvModifie = !!stagePreview?.orig && (stagePreview.subject !== stagePreview.orig.subject || stagePreview.body !== stagePreview.orig.body)
  const majPv = (patch: { subject?: string; body?: string }) => setStagePreview((p) => (p ? { ...p, ...patch } : p))
  // Trous et liens relus sur le texte RETOUCHÉ : une accolade restée, ou le
  // lien du questionnaire effacé, se voient encore avant l'envoi. Les données
  // vides du modèle (`vides`) restent dites — le texte a pu les combler.
  const manquesPv = stagePreview?.manques && pvModifie ? {
    ...stagePreview.manques,
    brutes: [...varsUsed(stagePreview.subject + '\n' + stagePreview.body)].sort(),
    questionnaireAbsent: !!stagePreview.formUrl && !stagePreview.body.includes(stagePreview.formUrl),
  } : stagePreview?.manques
  const liensPv = stagePreview && pvModifie ? (() => {
    const avant = new Map((stagePreview.liens ?? []).map((l) => [l.url, l]))
    const out: { label: string; url: string; origine: string }[] = []
    const fu = stagePreview.formUrl
    if (fu && !stagePreview.body.includes(fu)) out.push({ label: avant.get(fu)?.label ?? "Questionnaire de l'étape", url: fu, origine: 'PAS dans le message' })
    for (const u of [...new Set(stagePreview.body.match(/https?:\/\/[^\s<>)"']+/g) ?? [])]) {
      const l = avant.get(u)
      out.push({ label: mailLinkLabel(u), url: u, origine: l && l.origine !== 'PAS dans le message' ? l.origine : 'ajouté à la main' })
    }
    return out
  })() : stagePreview?.liens
  /** Recomposer l'e-mail (données complétées) remplace un texte retouché : on le dit avant. */
  const garderRetouches = () => !pvModifie || window.confirm("Vos modifications du texte seront remplacées : l'e-mail est recomposé avec les données complétées.\n\nContinuer ?")
  /** ✕ sur une annexe d'étape de l'aperçu : retirée de SON étape (pour tous les
   *  candidats), après confirmation ; le fichier reste dans la bibliothèque. */
  const retirerAnnexePv = async (f: MailAttachment) => {
    const p = stagePreview
    const id = Number(f.key.slice(3))
    if (!p || !f.key.startsWith('sf:') || !id) return
    const etape = f.origine === 'suivante' ? s.stages[Math.min(N - 1, p.stageIdx + 1)] : p.stage
    if (!window.confirm(`Retirer « ${f.name} » des annexes de l'étape « ${etape?.name ?? ''} » ?\n\nElle ne partira plus avec les e-mails de cette étape, pour aucun candidat. Le fichier reste dans la bibliothèque des documents.`)) return
    const r = await retirerAnnexeEtape(id)
    if (!r.ok) { showFlash(false, r.error ?? "L'annexe n'a pas pu être retirée."); return }
    setAnnexesExclues((prev) => { const n = new Set(prev); n.delete(f.key); return n })
    setPreviewAnnexes((prev) => (prev ? { ...prev, items: prev.items.filter((x) => x.key !== f.key), total: Math.max(0, prev.total - f.size) } : prev))
    if (pvOnglet === 'pj:' + f.key) setPvOnglet('')
    showFlash(true, `« ${f.name} » retirée de l'étape « ${etape?.name ?? ''} »${r.bibliotheque === 'copie' ? ' — gardée dans la bibliothèque des documents' : ''}.`)
  }
  /** « Annexes de l'étape » réactivées (Paramètres) quand l'assistant y ajoute un fichier. */
  const activerAnnexesEtape = (idx: number) => set((st) => {
    if (!st.stages[idx] || st.stages[idx].attachStageFiles !== false) return {}
    const stages = st.stages.slice(); stages[idx] = { ...stages[idx], attachStageFiles: true }
    return { stages }
  })
  /** Envoi effectif de l'e-mail d'étape, après l'aperçu. */
  const confirmSendStageEmail = async () => {
    const p = stagePreview; if (!p) return
    setStagePreview(null)
    const { c, stage, stageIdx, subject, body, secret } = p
    // La case « + SMS » de l'étape 1, lue AVANT de fermer l'aperçu.
    const smsVoulu = stageIdx === 0 && !!pvSms && pvSms.nom === c.name && pvSms.coche && pvSms.sms?.statut === 'pret'
    setPvSms(null)
    const nextIdx = Math.min(N - 1, stageIdx + 1)
    // `lang` : la mise en page (pied, libellés des boutons) suit la langue du corps.
    // La sélection de l'aperçu : les pièces automatiques laissées cochées
    // (seulement si la liste a été calculée — sinon tout part, comme avant)
    // et les documents ajoutés à la main.
    const attachKeys = previewAnnexes ? previewAnnexes.items.filter((a) => !annexesExclues.has(a.key)).map((a) => a.key) : undefined
    const attachDocumentIds = annexesAjout.length ? annexesAjout.map((d) => d.id) : undefined
    const res = await sendMessage({ prospect: c.name, direction: 'sortant', channel: 'email', to: c.email, subject, body, secret, tags: ['Étape', stage.name], annexesStage: stage.name, stageFileIdx: stageIdx, nextStageFileIdx: nextIdx > stageIdx ? nextIdx : undefined, lang: langOf(c.lang), attachKeys, attachDocumentIds })
    // Un e-mail parti, c'est du mouvement sur le dossier — c'est même le
    // mouvement le plus fréquent. Il ne comptait pas.
    if (res.ok) marquerActivite(c.name)
    if (res.ok && res.status === 'envoye') marquerMailParti(c.name)
    // Un e-mail parti solde le rappel qui réclamait ce contact — échu ou
    // pas : c'est la consigne, « le rappel se ferme quand on relance ».
    const suffixe = res.ok ? await soldeRappels(c.name) : ''
    // Le SMS suit l'e-mail PARTI, jamais un brouillon ni un échec.
    let smsMot = ''
    if (smsVoulu && res.ok && res.status === 'envoye') {
      const r = await envoyerSmsPremierMail(c.name)
      smsMot = r.statut === 'envoye' ? ` SMS envoyé au ${telLisible(r.to ?? '')}${r.copie ? ` (copie ${telLisible(r.copie)})` : ''}.` : ` ⚠ SMS non parti : ${raisonSmsPremier(r)}.`
    }
    if (res.ok && res.status === 'envoye') showFlash(true, `E-mail « ${subject} » envoyé à ${c.name}.${smsMot}${suffixe}`)
    else if (res.ok) showFlash(false, `E-mail enregistré en ${res.status}. À vérifier dans Messagerie.`)
    else showFlash(false, `Échec de l'envoi : ${res.error || 'erreur'}.`)
    listMessages({ prospect: c.name }).then((r) => setCandMsgs(r.messages))   // rafraîchir l'indicateur ✉
  }
  /** Génère (et éventuellement envoie à signer) un modèle d'étape pour un candidat, en 1 clic. */
  const genStageDoc = async (c: Candidate, stageName: string, tpl: DocTemplate, sign: boolean, manual?: Record<string, string>) => {
    if (genBusy) return
    // La version du modèle dans la langue du candidat (NL pour un néerlandophone), le français à défaut.
    const { body: corps, lang: lg } = corpsModele(tpl, langDocDe(c.lang))
    const ctx = { name: c.name, zone: c.zone, email: c.email, phone: c.phone, portal: c.portal, lang: lg }
    const allVars = effectiveVars(tpl.body, tpl.variables)
    const values = resolveDocValues(allVars, ctx, stageName, user?.name ?? '')
    for (const [k, v] of Object.entries(manual ?? {})) if (!(values[k] ?? '').trim()) values[k] = v
    const miss = missingRequired(allVars, values)
    if (miss.length) { showFlash(false, `Variables à saisir pour « ${tpl.name} » : ${miss.join(', ')}.`); return }
    setGenBusy(true)
    if (tpl.body.match(/data-(tfbuddy|formation)/)) await chargerTfbuddy()
    if (tpl.body.includes('data-budget') || tpl.body.includes('data-amenagement')) await chargerBudget()
    const name = `${nomModele(tpl, lg)} — ${c.name}`
    const id = await saveDocument({ templateId: tpl.id, typeId: tpl.typeId, name, prospect: c.name, stageLabel: stageName, status: 'genere', lang: lg, body: applyLayout(withDocBreaks(settings?.docLayout, settings?.docBreakChapters, settings?.docBreakSubchapters), sanitizeDocHtml(rendreDoc(expandDocCharts(corps, values, lg), values, lg)), lg) })
    if (id == null) { setGenBusy(false); showFlash(false, 'Échec de la génération du document.'); return }
    // Le PDF plat du document, rendu et vérifié tout de suite : c'est lui qui part, jamais le HTML.
    const pdf = await preparerPdf(id)
    if (!pdf.ok) { setGenBusy(false); showFlash(false, `« ${tpl.name} » généré, mais son PDF n’a pas pu être produit : ${pdf.err ?? 'échec'}. Il ne partira pas tant que ce n’est pas réglé.`); return }
    if (sign) {
      if (!c.email) { setGenBusy(false); showFlash(false, `Document généré. Renseignez l'e-mail de ${c.name} pour l'envoyer à signer.`); return }
      const r = await sendToDocuSign({ documentId: id, signerEmail: c.email, signerName: c.name, prospect: c.name, subject: fixe('sign.objet', c.lang, { doc: name }) })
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
    if (aFaire.some((t) => t.body.match(/data-(tfbuddy|formation)/))) await chargerTfbuddy()
    if (aFaire.some((t) => t.body.includes('data-budget') || t.body.includes('data-amenagement'))) await chargerBudget()
    for (const t of aFaire) {
      if (deja.has(t.id)) continue
      const allVars = effectiveVars(t.body, t.variables)
      const { body: corps, lang: lg } = corpsModele(t, langDocDe(c.lang))
      const values = resolveDocValues(allVars, { name: c.name, zone: c.zone, email: c.email, phone: c.phone, portal: c.portal, lang: lg }, stageName, user?.name ?? '')
      if (missingRequired(allVars, values).length) continue
      const id = await saveDocument({ templateId: t.id, typeId: t.typeId, name: `${nomModele(t, lg)} — ${c.name}`, prospect: c.name, stageLabel: stageName, status: 'genere', lang: lg, body: applyLayout(withDocBreaks(settings?.docLayout, settings?.docBreakChapters, settings?.docBreakSubchapters), sanitizeDocHtml(rendreDoc(expandDocCharts(corps, values, lg), values, lg)), lg) })
      // Son PDF tout de suite : l'e-mail d'étape le joint (un échec y est dit et bloque l'envoi).
      if (id != null) await preparerPdf(id)
    }
  }
  const advanceStage = async () => {
    if (!cd) return
    const c = cd
    // Suivi franchisé basculé : le CRM s'arrête à la Signature — la valider = passer le dossier au cockpit (le serveur
    // pose la date de l'étape, stageIdx reste sur Signature, rien ne part au candidat) ; au-delà, plus aucune validation ici.
    if (sfActif && etapeSigIdx >= 0 && (csidx >= etapeSigIdx || cd.suiviFranchiseLe)) {
      if (!cd.suiviFranchiseLe) await envoyerAuSuivi(cd, csidx === etapeSigIdx)
      else showFlash(false, `${cd.name} est dans le Suivi franchisé : le dossier se suit là jusqu’à l’ouverture.`)
      return
    }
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
    // La feuille du parcours : chaque étape franchie garde SA date (le rail de
    // la fiche, la grille du lieu, le délai qui court depuis elle).
    patchCand((x) => {
      const maintenant = nowDb()
      const dates = { ...(x.stageDates ?? {}) }
      // Dossier d'avant la feuille : la date de l'étape précédente n'était que
      // déduite de stageChangedAt, qu'on va écraser — on la fige d'abord.
      if (x.stageIdx > 0 && !dates[String(x.stageIdx - 1)] && x.stageChangedAt) dates[String(x.stageIdx - 1)] = x.stageChangedAt
      dates[String(x.stageIdx)] = maintenant
      x.stageDates = dates
      x.stageIdx = Math.min(N - 1, x.stageIdx + 1); x.stageChangedAt = maintenant
    }); set({ stageModalOpen: false, viewStage: null })
    if (franchitBascule) setBascule({ name: c.name, stage: nextStage.name })
    // Chatbox : si la nouvelle étape a des questions configurées, Mr Pierre les
    // pose tout seul dans la bulle du candidat (silencieux s'il n'y en a pas).
    // Documents « à l'entrée de l'étape » générés AVANT l'e-mail : ils partent en pièces jointes.
    await autoGenStageDocs(c, nextStage.name)
    // Chaque canal coché sur l'étape part de son côté : décocher l'e-mail ne
    // doit pas empêcher le SMS, et l'inverse non plus.
    if (nextStage.notifyEmail !== false) void sendStageEmail(c, nextStage, nextIdx)
    void sendStageShortMessage(c, nextStage, nextIdx, { prefix: 'Étape validée, mais ' })
    // Countdown d'ouverture (client, oct. 2026) : créé depuis le modèle quand
    // l'étape « Signature » est validée — l'équipe y pose la date d'ouverture.
    const sigIdx = s.stages.findIndex((x) => /\bsignature\b/.test(x.name.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()))
    if (!sfActif && sigIdx >= 0 && csidx === sigIdx) {
      void creerCountdown(c.name).then((r) => {
        if (r.d && !r.d.deja) showFlash(true, `Countdown d'ouverture créé pour ${c.name} — Suivi Candidat Franchisé → Countdown, posez la date d'ouverture.`)
        else if (!r.d) showFlash(false, `Countdown non créé : ${r.erreur}`)
      })
    }
  }

  /**
   * Ramener le dossier à une étape antérieure (client, oct. 2026 : « réajouter
   * revenir à une étape précédente » — le geste avait disparu avec l'ancienne
   * modale d'étape). Rien ne part au candidat ; les dates de validation des
   * étapes rouvertes sont retirées (la grille, le rail et les délais le
   * reflètent), les cases déjà cochées restent (ce sont des faits) ; une note
   * « Retour d'étape » dans le fil dit d'où et par qui.
   */
  const ramenerEtape = (k: number) => {
    if (!cd || cd.closed) return
    if (sfActif && cd.suiviFranchiseLe) { showFlash(false, `${cd.name} est dans le Suivi franchisé : pour revenir en arrière, « Remettre le dossier au DIP » (fiche → Profil), qui retire aussi le dossier du cockpit.`); return }
    const c = cd
    const de = clamp(c.stageIdx, N)
    if (k < 0 || k >= de || !s.stages[k]) return
    const rouvertes = de - k > 1 ? `Les étapes ${k + 1} à ${de} redeviennent à faire` : `L'étape ${k + 1} redevient à faire`
    if (!window.confirm(`Ramener ${c.name} à l'étape ${k + 1} · ${s.stages[k].name} ?\n\nIl est aujourd'hui à l'étape ${de + 1} · ${s.stages[de].name}. ${rouvertes} (leurs dates de validation sont retirées ; les cases déjà cochées restent).\n\nAucun e-mail ni SMS n'est envoyé au candidat.`)) return
    patchCand((x) => {
      const dates = { ...(x.stageDates ?? {}) }
      for (const key of Object.keys(dates)) { if (Number(key) >= k) delete dates[key] }
      x.stageDates = dates
      x.stageIdx = k; x.stageChangedAt = nowDb(); x.lastActivityAt = nowDb(); x.waiting = false
    })
    setFicheVue(null)
    void sendMessage({
      prospect: c.name, direction: 'sortant', channel: 'note',
      subject: `Retour à l'étape ${k + 1} — ${s.stages[k].name}`,
      body: `Le dossier était à l'étape ${de + 1} · ${s.stages[de].name}.${user?.name ? ` Ramené par ${user.name}.` : ''}`,
      tags: ["Retour d'étape"],
    }).then(() => rafraichirFil(c.name))
    showFlash(true, `${c.name} est revenu(e) à l'étape ${k + 1} · ${s.stages[k].name} — rien n'a été envoyé.`)
  }

  /** La formule franchisé (1 · 2 · 3, ou retirée) : enregistrée sur la fiche,
   *  et une ligne au fil dit qui l'a choisie et d'où elle venait. */
  /** La formule posée sur une ou plusieurs fiches (la fiche ouverte, ou le tri
   *  des réponses de l'écran Leads) : une note « Formule » au fil de chacune. */
  const poserFormule = (fiches: Candidate[], f: Formule | null, origine = ''): number => {
    const noms = new Set(fiches.filter((c) => (c.formule ?? null) !== f).map((c) => c.name))
    if (!noms.size) return 0
    const apres = formuleDe(f)
    set((st) => ({ candidates: st.candidates.map((x) => (noms.has(x.name) ? { ...x, formule: f } : x)) }))
    for (const c of fiches) {
      if (!noms.has(c.name)) continue
      const avant = formuleDe(c.formule)
      void sendMessage({
        prospect: c.name, direction: 'sortant', channel: 'note',
        subject: apres ? `Formule ${apres.n} · « ${apres.titre} »` : 'Formule retirée',
        body: `${avant ? `Avant : formule ${avant.n} · « ${avant.titre} ».` : 'Première formule choisie.'}${origine}${user?.name ? ` Par ${user.name}.` : ''}`,
        tags: ['Formule'],
      }).then(() => rafraichirFil(c.name))
    }
    return noms.size
  }
  const choisirFormule = (f: Formule | null) => { if (cd) poserFormule([cd], f) }
  /** Leads → « Réponses & tri » : « Le garder autrement » sur plusieurs fiches —
   *  le même effet que la fenêtre d'arrêt (statut, note « Requalification »,
   *  rappel facultatif dans N mois, qui ramène le dossier dans « En cours »). */
  const garderGroupe = async (fiches: Candidate[], statut: string, rappelMois: number | null) => {
    if (!fiches.length) return
    if (fiches.length > 1 && !window.confirm(`Statut « ${statut} »${rappelMois ? ` et un rappel dans ${rappelMois} mois` : ''} sur ${fiches.length} fiches ?`)) return
    const noms = new Set(fiches.map((c) => c.name))
    set((st) => ({ candidates: st.candidates.map((x) => (noms.has(x.name) ? { ...x, leadStatus: statut, lastActivityAt: nowDb() } : x)) }))
    const d = new Date(); d.setMonth(d.getMonth() + (rappelMois ?? 0))
    const p2 = (x: number) => String(x).padStart(2, '0')
    const due = `${d.getFullYear()}-${p2(d.getMonth() + 1)}-${p2(d.getDate())} 10:00:00`
    let rest: Reminder[] | null = null
    const rates: string[] = []
    for (const c of fiches) {
      const avant = (c.leadStatus ?? '').trim()
      void sendMessage({
        prospect: c.name, direction: 'sortant', channel: 'note',
        subject: `Gardé autrement — ${statut}`,
        body: `Tri des réponses (écran Leads)${avant && avant !== statut ? ` — avant : ${avant}` : ''}.`, tags: ['Requalification'],
      }).then(() => rafraichirFil(c.name))
      if (rappelMois) {
        const r = await createReminder(c.name, due, `${statut} — reprendre contact`)
        if (r) rest = r; else rates.push(c.name)
      }
    }
    if (rest) setReminders(rest)
    if (rates.length) showFlash(false, `Statut posé, mais le rappel n'a pas pu être posé pour ${rates.slice(0, 5).join(', ')}${rates.length > 5 ? '…' : ''}.`)
    else showFlash(true, `« ${statut} » sur ${fiches.length} fiche${fiches.length > 1 ? 's' : ''}${rappelMois ? ` · rappel le ${p2(d.getDate())}/${p2(d.getMonth() + 1)}/${d.getFullYear()}` : ''}.`)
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
    let tpl = (stage.smsBody ?? '').trim()
    if (!tpl) return
    // Langue du candidat. Un SMS n'a pas d'aperçu : s'il ne peut pas partir
    // dans sa langue, il ne part pas — on le dit, au lieu d'envoyer du
    // français à un néerlandophone sans que personne ne le voie.
    const langSms = langOf(c.lang)
    let etapeSms = stage.name
    if (langSms !== 'fr') {
      // Le texte en SMS (bref) ; le nom de l'étape seulement s'il y figure
      // ({etape}), traduit comme pour l'e-mail — même cache.
      const avecEtape = varsUsed(tpl).has('etape')
      const [tSms, tNom] = await Promise.all([traduire([tpl], langSms, 'sms'), avecEtape ? traduire([stage.name], langSms) : Promise.resolve(null)])
      if (!tSms.ok || (tNom && !tNom.ok)) { showFlash(false, `SMS non envoyé à ${c.name} : sa langue est le ${nomLangue(langSms)} et la traduction du modèle n'a pas pu être produite. Traduisez-le dans Paramètres → Recrutement → Parcours → 2. Envois → SMS → « Traductions ».`); return }
      tpl = tSms.textes[0]
      if (tNom) etapeSms = tNom.textes[0]
    }
    // Mêmes variables que l'e-mail, résolues de la même façon. Le SMS n'en
    // connaissait que quatre : un modèle citant {rdv_date} partait avec les
    // accolades dans le texte, chez le candidat, et personne ne le voyait —
    // un SMS n'a pas d'aperçu.
    const apptsSms = (await listAppointments(c.name)).appointments
    const varsSms = buildVars(c, stage, settings, nextAppointment(apptsSms))
    varsSms.etape = etapeSms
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
  /** `sansMail` : « Arrêter sans e-mail » du premier écran — rien ne part, quoi que dise la case. */
  const confirmClosure = async (opts?: { sansMail?: boolean }) => {
    const reason = s.closureReason.trim()
    if (!reason) return                       // motif requis
    const note = s.closureNote.trim()
    const by = user?.name || user?.email || ''
    const c = cd
    // Le candidat n'est prévenu que sur le chemin « Arrêter » : la clôture
    // « abouti » n'affiche ni la case ni le modèle. Sans ce garde-fou, un
    // `stopMail` coché d'office (e-mail connu + SMTP branché) bloquait la
    // clôture sur « choisissez un modèle » — sans case à décocher.
    const mailPossible = closureKind === 'stop' && !!c?.email && !opts?.sansMail
    // « Prévenir le candidat » coché mais aucun modèle choisi : l'envoi était
    // abandonné en silence et le consultant croyait le message parti. On
    // contrôle AVANT d'arrêter le parcours, pour qu'il puisse corriger.
    if (mailPossible && stopMail && (stopSubject.trim() === '' || stopBody.trim() === '')) {
      showFlash(false, "Choisissez un modèle d'e-mail (ou décochez « Prévenir le candidat ») avant de confirmer l'arrêt.")
      return
    }
    // Pas de français en silence : un texte resté en français faute de
    // traduction ne part pas tel quel à un candidat qui lit une autre langue.
    if (mailPossible && stopMail && stopEnFrancais) {
      showFlash(false, `Le texte est encore en français : réécrivez-le en ${nomLangue(cd?.lang)} (ou décochez l'e-mail).`)
      return
    }
    // Basculé, une fiche passée au Suivi franchisé : son dossier du cockpit s'arrête D'ABORD (rappels, e-mails d'étape et
    // application s'arrêtent avec lui). Le cockpit refuse ou se tait : rien n'est changé ici, le message le dit.
    if (passeAuSuivi(c) && (closureKind === 'abouti' || isSuccessClosure(reason))) { showFlash(false, ABOUTI_AU_COCKPIT); return }
    if (closureKind === 'stop' && sfActif && c?.suiviFranchiseLe && c.id) {
      const rs = await statutSuivi(c.id, 'arrete', note ? `${reason} — ${note}` : reason)
      if (!rs.ok) { showFlash(false, rs.message); return }
    }
    // On fige l'étape exacte où le candidat s'arrête + l'auteur de l'action (audit).
    patchCand((x) => {
      x.closed = true; x.closureNote = note; x.closureReason = reason; x.closedDate = today()
      x.closedStageIdx = clamp(x.stageIdx, N); x.closedBy = by; x.waiting = false
    })
    const send = mailPossible && stopMail
    set({ showClosure: false, closureNote: '', closureReason: '' })
    // La trace dans le fil : un dossier qui s'arrête sans note est un dossier
    // qu'on ne saura plus expliquer dans trois mois. Note INTERNE : « sortant »,
    // comme la note rapide — en « entrant » elle comptait comme un e-mail non lu.
    if (c) void sendMessage({
      prospect: c.name, direction: 'sortant', channel: 'note',
      subject: isSuccessClosure(reason) ? `Dossier clôturé — ${reason}` : `Parcours arrêté — ${reason}`,
      body: note || 'Sans commentaire.', tags: ['Arrêt parcours'],
    }).then(() => rafraichirFil(c.name))
    if (!send && c) showFlash(true, isSuccessClosure(reason)
      ? `Dossier de ${c.name} clôturé — parcours abouti.`
      : `Parcours de ${c.name} arrêté — ${reason}. Aucun e-mail envoyé ; le dossier rejoint les « Arrêtés » (réouvrable).`)
    // Envoi automatique de l'e-mail d'information au candidat (template d'arrêt).
    if (send && c) {
      const res = await sendMessage({ prospect: c.name, direction: 'sortant', channel: 'email', to: c.email, subject: stopSubject, body: stopBody, tags: ['Arrêt parcours'], lang: langOf(c.lang) })
      if (res.ok && res.status === 'envoye') showFlash(true, `Parcours de ${c.name} arrêté — e-mail envoyé.`)
      else if (res.ok) showFlash(false, `Parcours arrêté. E-mail enregistré en ${res.status} (Messagerie).`)
      else showFlash(false, `Parcours arrêté. Échec de l'e-mail : ${res.error || 'erreur'}.`)
    }
  }
  /**
   * « Le garder autrement » : le parcours reste ouvert, on note ce qu'on fait
   * du dossier (newsletter, à recontacter…) et, si une date est donnée, on pose
   * le rappel — c'est lui qui le fera revenir dans la file du jour.
   */
  const confirmGarder = async () => {
    const c = cd
    if (!c || !garderStatut) return
    const retirer = garderStatut === GARDER_AUCUN
    const statut = retirer ? '' : garderStatut
    const avant = (c.leadStatus ?? '').trim()
    const note = s.closureNote.trim()
    const quand = garderQuand
    patchCand((x) => { x.leadStatus = statut; x.lastActivityAt = nowDb() })
    set({ showClosure: false, closureNote: '', closureReason: '' })
    void sendMessage({
      prospect: c.name, direction: 'sortant', channel: 'note',
      subject: retirer ? `Statut retiré${avant ? ` — ${avant}` : ''}` : `Gardé autrement — ${statut}`,
      body: note || 'Sans commentaire.', tags: ['Requalification'],
    }).then(() => rafraichirFil(c.name))
    let suffixe = ''
    if (quand) {
      const due = quand.replace('T', ' ') + ':00'
      const rest = await createReminder(c.name, due, retirer ? 'Reprendre contact' : `${statut} — reprendre contact`)
      if (!rest) { showFlash(false, `Statut enregistré, mais le rappel de ${c.name} n'a pas pu être posé. Posez-le depuis la fiche.`); return }
      setReminders(rest)
      suffixe = ` Rappel posé : ${dueLabel(due)}.`
    }
    showFlash(true, retirer
      ? `Statut retiré pour ${c.name} — le parcours continue normalement.${suffixe}`
      : `${c.name} gardé autrement — ${statut}. Le parcours reste ouvert.${suffixe}`)
  }
  // Templates d'arrêt (surchargeables via settings), et remplissage objet/corps.
  const closureTemplates = settings?.closureTemplates?.length ? settings.closureTemplates : CLOSURE_TEMPLATES
  const pickStopTemplate = async (name: string) => {
    setStopTpl(name)
    const t: ModeleArret | undefined = closureTemplates.find((x) => x.name === name)
    if (!t || !cd || !mStage) return
    const l = langOf(cd.lang)
    const vars = buildVars(cd, mStage, settings, nextAppointment(candAppts))
    // Dans la langue du candidat : d'abord la version ÉCRITE du modèle.
    const ecrit = l === 'nl' ? t.nl : l === 'en' ? t.en : undefined
    if (l === 'fr' || ecrit) {
      const v = ecrit ?? t
      setStopSubject(applyVars(v.subject, vars)); setStopBody(applyVars(v.body, vars))
      setStopTrad(l === 'fr' ? null : 'fixe'); setStopFr(null)
      return
    }
    // Sinon (modèle personnalisé), traduit avant que les variables y soient
    // placées. Le nom de l'étape n'est demandé que si le texte le cite : sa
    // traduction manquante faisait échouer tout le modèle.
    setStopTrad('encours')
    const avecEtape = /\{etape\}/.test(t.subject + t.body)
    const tr = await traduire(avecEtape ? [t.subject, t.body, mStage.name] : [t.subject, t.body], cd.lang)
    if (avecEtape) vars.etape = tr.textes[2]
    const sujet = applyVars(tr.textes[0], vars), corps = applyVars(tr.textes[1], vars)
    setStopSubject(sujet); setStopBody(corps)
    setStopTrad(tr.ok ? 'ia' : 'echec'); setStopFr(tr.ok ? null : { s: sujet, b: corps })
  }
  /** Le message d'arrêt est encore le français posé faute de traduction : il ne part pas tel quel. */
  const stopEnFrancais = !!stopFr && stopSubject === stopFr.s && stopBody === stopFr.b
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
    if (best) { void pickStopTemplate(best.name); setStopMail(true) }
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
  const [triCle, setTriCle] = useState<'mouvement' | 'rappel'>('mouvement')
  // Sections du Parcours : par emplacement (défaut) ou par étape, tous magasins
  // confondus (client, oct. 2026). Retenu sur ce poste.
  const [rangement, setRangementEtat] = useState<'lieu' | 'etape'>(() => { try { return localStorage.getItem('atelierby.crm.parcoursRangement') === 'etape' ? 'etape' : 'lieu' } catch { return 'lieu' } })
  const setRangement = (r: 'lieu' | 'etape') => { setRangementEtat(r); try { localStorage.setItem('atelierby.crm.parcoursRangement', r) } catch { /* stockage indisponible : le choix vaut pour cette session */ } }
  /** Périmètre de la liste : ce qui attend un geste (ex-Accueil), ce qu'on
   *  travaille, ce qui dort, tout l'ouvert, ou les dossiers arrêtés
   *  (ex-Archives). */
  const [portee, setPorteeEtat] = useState<Portee>(() => (ROUTE_INITIALE?.page === 'nouveaux' ? 'nouveaux' : ROUTE_INITIALE?.page === 'questionnaires' ? 'questionnaires' : (routeSection('candidats') || 'vivants') as Portee))
  /** Entrée verte « Questionnaires » : à lire (rien n'a bougé depuis) ou tous les remplis des 30 derniers jours. */
  const [questVue, setQuestVue] = useState<'alire' | 'tous'>(() => (ROUTE_INITIALE?.page === 'questionnaires' && ROUTE_INITIALE.section === 'tous' ? 'tous' : 'alire'))
  /** Le candidat dont les réponses sont montrées à droite (null = le premier de la liste). */
  const [questSel, setQuestSel] = useState<number | null>(null)
  /** « Voir les N » du bandeau du 1er e-mail : la file « À traiter » réduite
   *  aux dossiers qui n'ont rien reçu ou dont l'e-mail est revenu. Changer de
   *  périmètre l'enlève. */
  const [filtreMail, setFiltreMail] = useState(false)
  const setPortee = (p: typeof portee) => { setPorteeEtat(p); setFiltreMail(false) }
  /** Recherche dans la liste (ex-Répertoire) : nom, e-mail, téléphone, lieu,
   *  et les notes — souvent la seule trace de ce qu'on cherche. */
  const [cherche, setCherche] = useState('')
  /**
   * L'heure à laquelle « À traiter » est lu. Ses deux règles dépendent de
   * l'heure (rappel dû avant ce soir, lead de moins de 30 jours) : le
   * compteur de la pastille, recalculé à chaque rendu, et la liste,
   * mémorisée, lisaient chacun la leur — après minuit, « À traiter 5 » au-
   * dessus de « 4 dossiers à traiter ». Une seule horloge pour les deux,
   * remise à l'heure à l'arrivée sur le Parcours puis chaque minute.
   */
  const [horloge, setHorloge] = useState(() => Date.now())
  useEffect(() => {
    if (s.view !== 'parcours') return
    setHorloge(Date.now())
    const iv = setInterval(() => setHorloge(Date.now()), 60000)
    return () => clearInterval(iv)
  }, [s.view])
  /** Pourquoi chaque dossier attend un geste (null = rien) — règle de
   *  `data.ts`, calculée UNE fois par dossier, à l'heure `horloge`, pour la
   *  pastille, la liste, son titre et ses badges. Indexé comme s.candidates. */
  const motifs = useMemo(
    () => s.candidates.map((c) => motifATraiter(c, s.stages, prochainRappel.get(c.name), horloge)),
    [s.candidates, s.stages, prochainRappel, horloge],
  )
  const dansPortee = (c: Candidate, idx: number) => {
    if (portee === 'atraiter') return motifs[idx] != null && (!filtreMail || rienRecu(c) || mailRevenu(c))
    // Onglet doré « Nouveaux » : la 1re étape, sans premier e-mail reçu.
    if (portee === 'nouveaux') return groupeNouveau(c) != null
    if (portee === 'questionnaires') return questVue === 'alire' ? questALire(c) : questRempli(c)
    const arrete = !!c.closed || !!c.autoArchived
    if (portee === 'arretes') return arrete
    if (arrete) return false
    if (portee === 'tous') return true
    return (portee === 'vivants') === estVivant(c, prochainRappel.has(c.name))
  }
  /**
   * Filtre par lieu. On stocke la CLÉ (`lieuDe` : l'emplacement, à défaut le
   * libellé normalisé), jamais le libellé : « Tubize », « Tubize — » et une
   * fiche rattachée à l'emplacement de Tubize sont le même endroit. C'est la
   * clé de la Carte des emplacements : mêmes lieux, mêmes nombres.
   * '' = tous les lieux ; SANS_LIEU = les dossiers dont l'emplacement n'est pas
   * encore choisi, qui méritent d'être isolables (c'est une file de travail).
   */
  const [lieuFiltre, setLieuFiltre] = useState('')
  /** L'ordre de « À traiter » : par motif, puis le plus ancien (arrivée, retard) d'abord. */
  const ordreUrgence = (x: { c: Candidate; motif: MotifATraiter | null }, y: { c: Candidate; motif: MotifATraiter | null }): number => {
    const dans = ({ c, motif }: { c: Candidate; motif: MotifATraiter | null }): number => {
      if (motif === 'nouveau') return (estReactive(c, horloge) ? quandMs(c.reactiveAt) : arriveeLead(c)) || 0
      if (motif === 'sms') return quandMs(c.smsNonLu?.at) || 0
      // Le plus ancien d'abord : il attend son premier e-mail depuis le plus longtemps.
      if (motif === 'revenu') return quandMs(c.premierMail?.revenuAt) || 0
      if (motif === 'sms_ko') return quandMs(c.smsNonDelivre?.at) || 0
      if (motif === 'rien_recu') return arriveeDossier(c) || 0
      const r = prochainRappel.get(c.name)
      if (motif === 'rappel' && r) return new Date(r.dueAt.replace(' ', 'T')).getTime() || 0
      return bouge(c)
    }
    return (RANG_A_TRAITER[x.motif ?? 'sans_email'] - RANG_A_TRAITER[y.motif ?? 'sans_email']) || (dans(x) - dans(y))
  }
  const lignes = useMemo(() => {
    const base = s.candidates
      // Le motif est calculé pour TOUTES les lignes : sa colonne garde les
      // lignes alignées dans chaque périmètre, pas seulement dans « À traiter ».
      .map((c, idx) => ({ c, idx, motif: motifs[idx] ?? null }))
      .filter(({ c, idx }) => dansPortee(c, idx))
      .filter(({ c }) => !lieuFiltre || lieuDe(c).k === lieuFiltre)
      .filter(({ c }) => {
        const t = cherche.trim().toLowerCase()
        if (!t) return true
        const notes = [c.notesText ?? '', ...(c.notes ?? []).map((n) => n.text)].join(' ')
        return [c.name, c.email ?? '', c.phone ?? '', c.zone ?? '', notes].join(' ').toLowerCase().includes(t)
      })
    // « À traiter » a son ordre à lui, quel que soit le tri choisi : le
    // nouveau lead qui attend depuis le plus longtemps, puis le rappel le plus
    // en retard, puis les blocages, puis les e-mails manquants (ces deux-là du
    // plus immobile au plus récent). C'est l'ordre dans lequel on les traite.
    if (portee === 'atraiter') {
      return base.sort(ordreUrgence)
    }
    // « Nouveaux » : par geste (envoyer, corriger, demander), puis celui qui
    // attend depuis le plus longtemps — l'ordre de « À traiter ».
    // « Questionnaires » : le plus récemment rempli en haut.
    if (portee === 'questionnaires') return base.sort((x, y) => (derniereReponseMs(y.c) || 0) - (derniereReponseMs(x.c) || 0))
    if (portee === 'nouveaux') {
      const rang = (c: Candidate) => GROUPES_NOUVEAU[groupeNouveau(c) ?? 'adresse'].rang
      return base.sort((x, y) => (rang(x.c) - rang(y.c)) || ((arriveeDossier(x.c) || 0) - (arriveeDossier(y.c) || 0)))
    }
    // Deux tris, chacun dans son sens naturel : ce qui dort le plus en tête,
    // ou le rappel le plus proche en tête. Le tri « par lieu » et le bouton
    // de sens ont été retirés : le filtre Lieu rassemble déjà un endroit.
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
      return a - b
    })
  // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [s.candidates, s.opportunities, motifs, triCle, prochainRappel, portee, lieuFiltre, cherche, filtreMail, questVue, formulairesDe, horloge])

  /* ---- Refonte « visuel 3 » (client, oct. 2026) : menu à gauche, liste au
     milieu, détail à droite ; « le plus avancé = l'étape la plus haute » ; à
     l'arrivée, les candidats ET les localisations. ---- */
  /** L'ancienne liste en tableau (colonnes, grille du lieu) reste à un clic ; choix retenu sur ce poste. */
  const [vueTableau, setVueTableauEtat] = useState(() => { try { return localStorage.getItem('atelierby.crm.vueTableau') === '1' } catch { return false } })
  const setVueTableau = (v: boolean) => { setVueTableauEtat(v); try { localStorage.setItem('atelierby.crm.vueTableau', v ? '1' : '0') } catch { /* stockage indisponible : le choix vaut pour la session */ } }
  /** Étape choisie dans l'entonnoir de la vue d'ensemble (null = toutes). */
  const [etapeFiltre, setEtapeFiltre] = useState<number | null>(null)
  /** Lieu montré par l'écran Localisations ; sous 1000 px, son détail remplace la liste. */
  const [lieuSel, setLieuSel] = useState<string | null>(() => routeId('localisations') || null)
  const [lieuDetailMobile, setLieuDetailMobile] = useState(() => routeId('localisations') !== '')
  const [agDetailMobile, setAgDetailMobile] = useState(() => /^\d+$/.test(routeId('agences')))
  /** Une agence à ouvrir (depuis le tableau des biens). */
  const [agenceOuvrir, setAgenceOuvrir] = useState<{ id: number; n: number } | null>(() => { const id = routeId('agences'); return /^\d+$/.test(id) ? { id: Number(id), n: 0 } : null })
  /** L'agence affichée (l'adresse la suit). */
  const [agenceSel, setAgenceSel] = useState<number | null>(null)
  const [contratsOnglet, setContratsOnglet] = useState<'suivi' | 'conditions'>(() => (routeSection('contrats') || 'suivi') as 'suivi' | 'conditions')
  /** L'assistant franchisé ouvert (Contrats ou Franchisés) et sur qui ('' = sans candidat) : l'adresse le suit (`?candidat=`). */
  const [assistantDe, setAssistantDe] = useState<{ vue: string; nom: string } | null>(null)
  /** Assistant candidat (du contact au DIP) ouvert sur ce candidat (client, 12 déc. 2026). */
  const [assistantCand, setAssistantCand] = useState<string | null>(null)
  /** La fiche affichée par-dessus un assistant (« Ouvrir la fiche ↗ ») ; son ✕ revient à l'assistant. */
  const [ficheSurAssistant, setFicheSurAssistant] = useState(false)
  /** Le dossier qu'un assistant tient ouvert : ses gestes sont ceux de la fiche de ce dossier (wizCand). */
  const nomAssistant = assistantCand ?? (assistantDe?.nom || null)
  /** Ouvert depuis la fiche : fermer l'assistant y ramène (le dossier reste ouvert). */
  const assistantDepuisFiche = useRef(false)
  /** Lu par le gestionnaire d'Échap (installé plus haut) : quel assistant tient le dossier, fiche montrée ou non. */
  const assistantEsc = useRef<{ nom: string | null; fiche: boolean }>({ nom: null, fiche: false })
  assistantEsc.current = { nom: nomAssistant, fiche: ficheSurAssistant }
  const assistantPour = (vue: string) => ({
    assistant: assistantDe?.vue === vue ? assistantDe.nom : null,
    onAssistant: (nom: string | null) => setAssistantDe((a) => (nom === null ? null : a && a.vue === vue && a.nom === nom ? a : { vue, nom })),
    // Zone sensible de l'assistant : les MÊMES fenêtres que la fiche (Profil), administrateur seulement.
    onRecommencer: user?.role === 'admin' ? (nom: string) => setRecommencer(nom) : undefined,
    onEffacer: user?.role === 'admin' ? (nom: string, email: string) => setEffacer({ nom, email: email.trim().toLowerCase() }) : undefined,
    onEtatCivil: etatCivilFiche,
    // Les gestes de la fiche du dossier ouvert (mêmes fonctions) ; la fiche s'affiche par-dessus sur demande.
    dossier: assistantDe?.vue === vue ? dossierAssistant() : null,
    couvert: assistantCouvert,
    onFiche: () => setFicheSurAssistant(true),
    // Date de signature réelle du DIP (DocuSign) : l'étape « DIP » de la fiche prend cette date si elle est
    // franchie — le délai de l'étape « Signature » (31 jours) part d'elle, comme dans l'assistant.
    onDateDip: (nom: string, jour: string) => {
      const di = s.stages.findIndex((st) => /\bdip\b/.test(st.name.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()))
      if (di < 0 || !/^\d{4}-\d{2}-\d{2}$/.test(jour)) return
      set((st) => ({ candidates: st.candidates.map((x) => (x.name === nom && x.stageIdx > di ? { ...x, stageDates: { ...(x.stageDates ?? {}), [String(di)]: `${jour} 12:00:00` } } : x)) }))
    },
  })
  useEffect(() => { setAssistantDe((a) => (a && a.vue !== s.view ? null : a)) }, [s.view])
  // Un assistant tient SON dossier ouvert (la fiche n'est pas dessinée) : chaque geste de l'assistant est celui de la
  // fiche de ce dossier — validation et aperçu de l'e-mail d'étape, Écrire, rendez-vous, questionnaires, documents.
  useEffect(() => {
    if (!nomAssistant) return
    const idx = s.candidates.findIndex((x) => x.name === nomAssistant)
    if (idx >= 0 && (wizCand == null || s.candidates[wizCand]?.name !== nomAssistant)) { ouvrirParcours(idx); setFicheSurAssistant(false) }
  }, [nomAssistant])   // eslint-disable-line react-hooks/exhaustive-deps
  // Le dossier refermé par ailleurs (barre de commande, retour du navigateur, effacement) : l'assistant se ferme aussi
  // — sinon il restait affiché sans aucun geste (« Ouverture du dossier… »).
  const wizAvant = useRef<number | null>(wizCand)
  useEffect(() => {
    if (wizAvant.current != null && wizCand == null && nomAssistant) { assistantDepuisFiche.current = false; setAssistantCand(null); setAssistantDe(null) }
    wizAvant.current = wizCand
  }, [wizCand])   // eslint-disable-line react-hooks/exhaustive-deps
  const assistantAvant = useRef<string | null>(null)
  useEffect(() => {
    // L'assistant se ferme : son dossier aussi, sauf s'il venait de la fiche (on y revient).
    if (assistantAvant.current && !nomAssistant) {
      setFicheSurAssistant(false)
      if (!assistantDepuisFiche.current) fermerParcours()
      assistantDepuisFiche.current = false
    }
    assistantAvant.current = nomAssistant
  }, [nomAssistant])   // eslint-disable-line react-hooks/exhaustive-deps
  /** « ✦ Assistant » (fiche, barre de commande) : candidat avant l'étape DIP, candidat franchisé ensuite. */
  const ouvrirAssistantDossier = (nom: string, depuisFiche = false) => {
    const c = s.candidates.find((x) => x.name === nom)
    if (!c) return
    assistantDepuisFiche.current = depuisFiche
    const di = indexDip(s.stages)
    setFicheSurAssistant(false)
    if (di < 0 || clamp(c.stageIdx, N) < di) { setAssistantDe(null); setAssistantCand(nom); return }
    setAssistantCand(null)
    if (s.view !== 'franchises' && s.view !== 'contrats') set({ view: 'franchises' })
    setAssistantDe({ vue: s.view === 'contrats' ? 'contrats' : 'franchises', nom })
  }
  /** Les props de la fiche du dossier tenu par un assistant (null le temps qu'il s'ouvre). */
  const dossierAssistant = (): FicheProps | null => {
    if (!nomAssistant || wizCand == null || s.candidates[wizCand]?.name !== nomAssistant) return null
    const el = ficheEl(false)
    return isValidElement(el) ? (el.props as FicheProps) : null
  }
  /** Une fenêtre est ouverte par-dessus l'assistant : Échap et le clic sur le fond sont pour elle. */
  const assistantCouvert = !!(cmdOpen || guideOpen || openStageEmail != null || bascule || stagePreview || compose !== null || rdvForm || resendIdx != null || renvoiForm || s.showClosure || ficheSurAssistant
    || fvOuvert || genDossier || formFill || answersView || retenir || effacer || remiseDip || recommencer || groupe)
  /** Venu de la génération : la condition du contrat à fixer (clé, portée). */
  const [conditionsCible, setConditionsCible] = useState<{ cle: string; portee: string; t: number } | null>(null)
  const [registreOnglet, setRegistreOnglet] = useState<OngletRegistre>(() => (routeSection('registre-legal') || (routeSection('parametres') === 'registre' && routeId('parametres') === 'dip-et-contrat' ? 'modeles' : '') || 'docs') as OngletRegistre)
  /** Documents de la marque expirés ou à renouveler (pastille du menu Légal). */
  const [legalRenouveler, setLegalRenouveler] = useState(0)

  // ---- Liens directs (route.ts) : l'adresse dit l'écran, l'onglet, ce qui est ouvert ----
  const routeCourante = (): Route => {
    const v = s.view
    let page = PAGES[v] ?? 'candidats', section = '', id = ''
    if (v === 'parcours') { if (portee === 'nouveaux') page = 'nouveaux'; else if (portee === 'questionnaires') { page = 'questionnaires'; section = questVue } else section = portee }
    if (v === 'locations' || v === 'emplacements') section = v
    if (v === 'contrats') section = contratsOnglet
    if (v === 'marque') section = registreOnglet
    if (v === 'leads') section = leadsOnglet
    if (v === 'newsletters') section = nlOnglet
    if (v === 'reseau') section = reseauOnglet
    if (v === 'biens') section = biensOnglet
    if (v === 'lieux') section = lieuxOnglet === 'provinces' ? 'provinces' : ''
    if (v === 'settings') {
      section = settingsTab
      if (reglagesAncre.tab === settingsTab) id = reglagesAncre.a
      // les sous-menus des Paramètres ont leur adresse : #/parametres/registre/dip-et-contrat, /countdown/12, /referentiel/financement
      if (settingsTab === 'registre') id = registreOnglet === 'modeles' ? 'dip-et-contrat' : ''
      if (settingsTab === 'countdown') id = cdnSel === 0 ? 'modele' : cdnSel != null ? String(cdnSel) : ''
      if (settingsTab === 'referentiel') id = refPartie === 'pnl' ? '' : refPartie
      if (settingsTab === 'parcours') id = parcoursOnglet === 'etapes' ? '' : parcoursOnglet
      if (SOUS_PAR_ANCRE.has(settingsTab)) { const k = sousDe(settingsTab, id); id = k === RUBRIQUES.find((x) => x.k === settingsTab)?.sous?.[0].k ? '' : k }
    }
    if (v === 'lieux' && lieuSel) id = lieuSel
    if (v === 'agences' && agenceSel) id = String(agenceSel)
    if (v === 'commerciaux' && rcSel != null) id = String(rcSel)
    if (v === 'fichiers' && projetSel != null) id = String(projetSel)
    if (v === 'countdown' && cdnSel != null) id = cdnSel === 0 ? 'modele' : String(cdnSel)
    if (v === 'manuel') { section = mnOnglet; if (mnStd && mnOnglet === 'classeur') id = mnStd }
    if (v === 'guides') section = gdOnglet
    const c = s.openCand != null ? s.candidates[s.openCand] : null
    const cle = (x: Candidate) => (x.email ?? '').trim() || x.name
    if (PAGES_ASSISTANT.has(page)) {
      // l'adresse dit l'assistant ouvert (sa frise) ; la fiche ouverte par-dessus va dans `fiche`
      const a = assistantDe?.vue === v && assistantDe.nom ? s.candidates.find((x) => x.name === assistantDe.nom) : undefined
      return { page, section, id, candidat: a ? cle(a) : '', form: '', fiche: c ? cle(c) : '' }
    }
    return { page, section, id, candidat: c ? cle(c) : '', form: '' }
  }
  const cleEcran = (r: Route) => ecrireRoute({ ...r, id: '', candidat: '', fiche: '' })
  const dernierEcran = useRef('')
  useEffect(() => {
    if (!user) return
    const h = window.location.hash
    if (/[#&?](candidat|nom|fiche)=/.test(h) && !deepDone.current) return   // le lien d'une fiche attend les candidats
    if (/[#&](scouting|immersion)=/.test(h)) return                   // consommés par leurs propres effets
    if (s.view === 'analyse' && /^#analyse\//.test(h)) return         // la tuile ouverte tient l'adresse
    if (s.view === 'marque' || s.view === 'countdown' || (s.view === 'contrats' && contratsOnglet === 'conditions')) return   // en route vers les Paramètres
    const r = routeCourante()
    const adresse = ecrireRoute(r)
    if (adresse === h) { dernierEcran.current = cleEcran(r); return }
    const url = window.location.pathname + window.location.search + adresse
    // un autre écran ou onglet = une entrée d'historique (retour navigateur) ; un élément ouvert la remplace
    if (dernierEcran.current && dernierEcran.current !== cleEcran(r)) history.pushState(null, '', url)
    else history.replaceState(history.state, '', url)
    dernierEcran.current = cleEcran(r)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [user, s.view, portee, settingsTab, reglagesAncre, contratsOnglet, leadsOnglet, nlOnglet, reseauOnglet, biensOnglet, lieuxOnglet, lieuSel, agenceSel, rcSel, projetSel, cdnSel, mnOnglet, mnStd, gdOnglet, s.openCand, s.candidates, registreOnglet, assistantDe, refPartie, parcoursOnglet, questVue])
  // Conditions du contrat, Registre légal et Countdown vivent dans les Paramètres (client, 6 nov. 2026) : les
  // anciens chemins (liens, raccourcis, barre de commande, #/registre-legal, #/countdown/1) y mènent.
  useEffect(() => {
    if (s.view === 'marque') { setSettingsTab('registre'); set({ view: 'settings' }) }
    else if (s.view === 'countdown') { setSettingsTab('countdown'); set({ view: 'settings' }) }
    else if (s.view === 'contrats' && contratsOnglet === 'conditions') { setSettingsTab('conditions'); setContratsOnglet('suivi'); set({ view: 'settings' }) }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [s.view, contratsOnglet])
  const appliquerRoute = useRef<() => void>(() => {})
  appliquerRoute.current = () => {
    // ancien format tapé ou collé dans un onglet ouvert : #candidat=<e-mail>[&form=<id>]
    const vieux = /^#candidat=([^&]+)/.exec(window.location.hash)
    if (vieux) {
      const email = decodeURIComponent(vieux[1]).trim().toLowerCase()
      const fm = /[#&]form=(\d+)/.exec(window.location.hash)
      const i = s.candidates.findIndex((c) => (c.email ?? '').trim().toLowerCase() === email)
      if (i < 0) { showFlash(false, `Lien : aucun candidat avec l'adresse ${email}.`); return }
      history.replaceState(history.state, '', window.location.pathname + window.location.search)
      ouvrirParcours(i)
      if (fm) { const c = s.candidates[i]; void openAnswers(c.name, c.email ?? '', Number(fm[1])) }
      return
    }
    // une tuile d'Analyse (#analyse/<tuile>) : l'écran Analyse, qui lit sa tuile lui-même
    if (/^#analyse\//.test(window.location.hash)) { if (s.view !== 'analyse') set({ view: 'analyse', openIdx: null, openCand: null }); return }
    const r = lireRoute(window.location.hash)
    if (!r) return
    const v = vueDeRoute(r)
    if (!v) return
    dernierEcran.current = cleEcran(r)
    if (v === 'parcours') {
      setPortee(r.page === 'nouveaux' ? 'nouveaux' : r.page === 'questionnaires' ? 'questionnaires' : ((r.section || 'vivants') as Portee))
      if (r.page === 'questionnaires') setQuestVue(r.section === 'tous' ? 'tous' : 'alire')
    }
    if (v === 'settings') {
      const rb = rubriqueDe(r.section || 'parcours', r.id); setSettingsTab(rb); setReglagesAncre({ tab: rb, a: r.id })
      if (rb === 'parcours') setParcoursOnglet(sousDe('parcours', r.id) as OngletParcours)
      if (rb === 'registre') setRegistreOnglet(r.id === 'dip-et-contrat' ? 'modeles' : 'docs')
      if (rb === 'countdown') setCdnSel(r.id === 'modele' ? 0 : /^\d+$/.test(r.id) ? Number(r.id) : null)
      if (rb === 'referentiel') setRefPartie((['financement', 'catalogue', 'references'] as const).find((x) => x === r.id) ?? 'pnl')
    }
    if (v === 'contrats') setContratsOnglet((r.section || 'suivi') as 'suivi' | 'conditions')
    if (v === 'marque') setRegistreOnglet((r.section || 'docs') as OngletRegistre)
    if (v === 'leads') setLeadsOnglet((r.section || 'journal') as 'journal' | 'tri')
    if (v === 'newsletters') setNlOnglet((r.section || 'calendrier') as 'types' | 'calendrier' | 'envoyees' | 'liste')
    if (v === 'reseau') setReseauOnglet(r.section === 'baux' ? 'baux' : 'tableau')
    if (v === 'biens') setBiensOnglet(r.section === 'annonces' ? 'annonces' : 'tableau')
    if (v === 'lieux') { setLieuSel(r.id || null); setLieuxOnglet(r.section === 'provinces' ? 'provinces' : 'liste') }
    if (v === 'commerciaux') setRcSel(/^\d+$/.test(r.id) ? Number(r.id) : null)
    if (v === 'agences' && /^\d+$/.test(r.id)) { setAgenceOuvrir({ id: Number(r.id), n: Date.now() }); setAgDetailMobile(true) }
    if (v === 'fichiers' && /^\d+$/.test(r.id)) setProjetSel(Number(r.id))
    if (v === 'countdown') setCdnSel(r.id === 'modele' ? 0 : /^\d+$/.test(r.id) ? Number(r.id) : null)
    if (v === 'manuel') { setMnOnglet((r.section || 'classeur') as 'classeur' | 'tablettes'); setMnStd(r.id || null) }
    if (v === 'guides') setGdOnglet(r.section === 'examen' ? 'examen' : 'dossiers')
    const trouver = (k: string) => { const t = k.trim().toLowerCase(); return t ? s.candidates.findIndex((c) => (c.email ?? '').trim().toLowerCase() === t || c.name.trim().toLowerCase() === t) : -1 }
    const assistantIci = PAGES_ASSISTANT.has(r.page)
    const idx = trouver(assistantIci ? (r.fiche ?? '') : r.candidat)
    if (s.view !== v) set({ view: v, openIdx: null, openCand: null })
    if (assistantIci) {
      // `?candidat=` : l'assistant franchisé (la frise datée) sur ce candidat, pas sa fiche
      const ia = trouver(r.candidat)
      if (r.candidat && ia < 0) showFlash(false, `Lien : aucun candidat ${r.candidat.includes('@') ? 'avec l’adresse' : 'nommé'} ${r.candidat}.`)
      setAssistantDe(ia >= 0 ? { vue: v, nom: s.candidates[ia].name } : null)
    }
    if (idx >= 0) { if (s.openCand !== idx) ouvrirParcours(idx) }
    else if (s.openCand != null && s.view === v) fermerParcours()
  }
  useEffect(() => {
    const on = () => appliquerRoute.current()
    window.addEventListener('popstate', on)
    window.addEventListener('hashchange', on)
    return () => { window.removeEventListener('popstate', on); window.removeEventListener('hashchange', on) }
  }, [])
  /** Le point que l'Étude de faisabilité doit étudier en s'ouvrant (bien d'agence, lien `#scouting=`). */
  const [cibleScouting, setCibleScouting] = useState<CibleScouting | null>(null)
  /** Assistant expansion : les points envoyés par le plan d'expansion du Scouting (« ✦ Assistant expansion »). */
  const [expPoints, setExpPoints] = useState<PointExpansion[] | null>(null)
  useEffect(() => {
    const ecoute = (ev: Event) => {
      const pts = (ev as CustomEvent<{ points: PointExpansion[] }>).detail?.points
      if (!pts?.length) return
      setExpPoints(pts); set({ view: 'expansion', openIdx: null, openCand: null }); window.scrollTo({ top: 0 })
    }
    window.addEventListener('crm-expansion', ecoute)
    return () => window.removeEventListener('crm-expansion', ecoute)
  }, [])
  const etudierPoint = (lat: number, lng: number) => { setCibleScouting({ lat, lng, n: Date.now() }); set({ view: 'scouting', openIdx: null, openCand: null }) }
  const [chercheLieu, setChercheLieu] = useState('')
  const [implList, setImplList] = useState<ImplListItem[]>([])
  useEffect(() => { if (s.view === 'lieux' && auth === 'in') void listImplantations().then(setImplList) }, [s.view, auth])
  const [largeur, setLargeur] = useState(() => window.innerWidth)
  useEffect(() => { const f = () => setLargeur(window.innerWidth); window.addEventListener('resize', f); return () => window.removeEventListener('resize', f) }, [])
  /** Ce qui coche les cases automatiques, pour TOUS les dossiers (entonnoir d'une
   *  étape) : e-mails d'étape partis, rendez-vous, immersions. Relu à chaque
   *  étape choisie et au retour d'une fiche. */
  const [sourcesEtape, setSourcesEtape] = useState<{ mails: Map<string, { tags: string[]; at: string }[]>; appts: Appointment[]; immersions: ImmersionDay[] } | null>(null)
  useEffect(() => {
    if (s.view !== 'parcours' || etapeFiltre == null || auth !== 'in' || wizCand != null) return
    let vivant = true
    void Promise.all([mailsEtapes(), listAppointments(), listImmersions()]).then(([m, a, im]) => { if (vivant) setSourcesEtape({ mails: m, appts: a.appointments, immersions: im }) })
    return () => { vivant = false }
  }, [s.view, etapeFiltre, auth, wizCand])
  /** La fiche s'ouvre DANS le volet de droite quand la place le permet ; sinon en modale, comme avant. */
  const ficheInline = s.view === 'parcours' && !vueTableau && largeur >= 1280
  /** La liste du milieu : la plus haute étape d'abord, puis le mouvement le plus
   *  récent — « À traiter » garde l'ordre de ses motifs. */
  const lignesClassees = useMemo((): LigneCand[] => {
    const N = s.stages.length
    const base = lignes.filter(({ c }) => etapeFiltre == null || clamp(c.stageIdx, N) === etapeFiltre)
    if (portee === 'atraiter' || portee === 'nouveaux' || portee === 'questionnaires') return base
    return [...base].sort((a, b) => (clamp(b.c.stageIdx, N) - clamp(a.c.stageIdx, N)) || ((bouge(b.c) || 0) - (bouge(a.c) || 0)))
  }, [lignes, etapeFiltre, portee, s.stages.length])
  /** « Questionnaires » : le candidat dont les réponses sont à droite — celui cliqué s'il est encore dans la liste, sinon le premier. */
  const questChoisi = portee === 'questionnaires'
    // Le candidat qu'on vient de lire reste affiché à droite, même s'il a quitté « À lire ».
    ? (questSel != null && (lignesClassees.some((l) => l.idx === questSel) || (s.candidates[questSel] && questRempli(s.candidates[questSel]))) ? questSel : lignesClassees[0]?.idx ?? null)
    : null
  /** Compteurs des périmètres — ils obéissent au filtre de lieu, comme la liste. */
  const compteurs = useMemo((): Record<Portee, number> => {
    let atraiter = 0, nouveaux = 0, questionnaires = 0, vivants = 0, dormants = 0, arretes = 0
    s.candidates.forEach((c, i) => {
      if (lieuFiltre && lieuDe(c).k !== lieuFiltre) return
      if (motifs[i] != null) atraiter++
      if (groupeNouveau(c)) nouveaux++
      if (questALire(c)) questionnaires++
      if (c.closed || c.autoArchived) { arretes++; return }
      if (estVivant(c, prochainRappel.has(c.name))) vivants++; else dormants++
    })
    return { atraiter, nouveaux, questionnaires, vivants, dormants, tous: vivants + dormants, arretes }
  // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [s.candidates, s.opportunities, motifs, prochainRappel, lieuFiltre, formulairesDe, horloge])
  /** Les lieux du périmètre choisi, pour la liste déroulante « 📍 Lieu ». */
  const lieuxOptions = useMemo(() => {
    const m = new Map<string, { k: string; label: string; n: number }>()
    s.candidates.forEach((c, i) => {
      if (!dansPortee(c, i)) return
      const { k, label } = lieuDe(c)
      const v = m.get(k) ?? { k, label, n: 0 }
      v.n++
      m.set(k, v)
    })
    if (lieuFiltre && !m.has(lieuFiltre)) m.set(lieuFiltre, { k: lieuFiltre, label: lieuFiltre === SANS_LIEU ? 'Sans lieu' : (s.opportunities.find((o) => `o:${o.id}` === lieuFiltre) ? oppName(s.opportunities.find((o) => `o:${o.id}` === lieuFiltre)!) : 'Ce lieu'), n: 0 })
    return [...m.values()].sort((a, b) => Number(a.k === SANS_LIEU) - Number(b.k === SANS_LIEU) || a.label.localeCompare(b.label, 'fr'))
  // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [s.candidates, s.opportunities, motifs, portee, filtreMail, prochainRappel, lieuFiltre])
  /** Les lieux : chaque emplacement actif (même sans candidat — il est à
   *  développer), chaque libellé saisi, « Sans lieu », puis les attribués.
   *  Même clé que partout (`lieuDe`). Classés par leur candidat le plus avancé. */
  const lieuxVue = useMemo((): LieuVue[] => {
    const N = s.stages.length
    const m = new Map<string, LieuVue>()
    const campsDe = (id: number) => campaigns.filter((cp) => (cp.emplacementIds?.length ? cp.emplacementIds : cp.emplacementId ? [cp.emplacementId] : []).includes(id))
    for (const o of s.opportunities) {
      if (o.archived && !o.assignedCandidateId) continue
      m.set(`o:${o.id}`, { k: `o:${o.id}`, label: oppName(o), opp: o, sansLieu: false, ouverts: [], arretes: 0, aFaire: 0, recents: 0, campagnes: campsDe(o.id), implantation: implList.find((x) => x.oppId === o.id) ?? null })
    }
    s.candidates.forEach((c, idx) => {
      const { k, label } = lieuDe(c)
      let L = m.get(k)
      if (!L) { L = { k, label, opp: null, sansLieu: k === SANS_LIEU, ouverts: [], arretes: 0, aFaire: 0, recents: 0, campagnes: [], implantation: null }; m.set(k, L) }
      if (c.closed || c.autoArchived) { L.arretes++; return }
      const motif = motifs[idx] ?? null
      L.ouverts.push({ c, idx, motif })
      if (motif) L.aFaire++
      const a = arriveeDossier(c)
      if (Number.isFinite(a) && horloge - a < 30 * 86400000) L.recents++
    })
    const best = (L: LieuVue) => L.ouverts.length ? clamp(L.ouverts[0].c.stageIdx, N) : -1
    // Emplacements actifs, puis libellés saisis, puis « Sans lieu », puis attribués.
    const groupe = (L: LieuVue) => L.sansLieu ? 2 : L.opp?.archived ? 3 : L.opp ? 0 : 1
    for (const L of m.values()) L.ouverts.sort((a, b) => (clamp(b.c.stageIdx, N) - clamp(a.c.stageIdx, N)) || ((bouge(b.c) || 0) - (bouge(a.c) || 0)))
    return [...m.values()].sort((a, b) => groupe(a) - groupe(b) || best(b) - best(a) || b.ouverts.length - a.ouverts.length || a.label.localeCompare(b.label, 'fr'))
  // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [s.candidates, s.opportunities, s.stages, motifs, campaigns, implList, horloge])
  /** Le lieu, court : « Tubize » plutôt que « Tubize — Rue de Mons 12 ». */
  const lieuCourt = (c: Candidate): string => {
    const { k, label } = lieuDe(c)
    return k === SANS_LIEU ? 'sans lieu' : label.split(/\s+[—–-]\s+/)[0]
  }
  /** Le geste qu'attend un dossier, en clair (« Pour développer » d'un lieu). */
  const gesteDe = (l: LigneCand): string => {
    const { c } = l
    const r = prochainRappel.get(c.name)
    switch (l.motif) {
      case 'nouveau': return estReactive(c, horloge)
        ? `intéressé(e) via la newsletter (${c.reactiveMotif || 'newsletter'}, ${ilYa(quandMs(c.reactiveAt), horloge)}) : l'appeler`
        : `nouveau lead (${origineLead(c)}, arrivé ${ilYa(arriveeLead(c), horloge)}) : l'appeler`
      case 'sms': return `a répondu par SMS : « ${c.smsNonLu?.texte ?? ''} »`
      case 'revenu': return "son e-mail est revenu : corriger l'adresse"
      case 'sms_ko': return "son SMS n'est pas arrivé sur son téléphone : vérifier le numéro"
      case 'rien_recu': return "n'a jamais reçu le 1er e-mail : l'envoyer"
      case 'rappel': return r ? `rappel ${new Date(r.dueAt.replace(' ', 'T')).getTime() < horloge ? 'échu' : 'du jour'} : ${r.reason}` : 'rappel du jour'
      case 'bloque': return `bloqué à l'étape « ${s.stages[clamp(c.stageIdx, s.stages.length)]?.name ?? ''} » : il manque une pièce`
      case 'sans_email': return "pas d'adresse e-mail : la demander"
      default: return ''
    }
  }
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
    // Une date de naissance n'est pas un créneau (elle proposait « Mettre à l'agenda » en 1985).
    if (/naissance|geboorte|birth/i.test(r.label)) return null
    const creneau = lireCreneau(r.value, r.ftype)
    if (!creneau) return null
    if (creneau.date < new Date(Date.now() - 30 * 86400000).toISOString().slice(0, 10)) return null
    // Déjà posé ? On compare à la minute : c'est ce qui empêche le doublon
    // quand deux consultants ouvrent la même fiche.
    const debut = creneau.heure ? `${creneau.date} ${creneau.heure}` : null
    const pose = debut ? candAppts.find((x) => x.prospect === candidat && String(x.startsAt).slice(0, 16) === debut) : undefined
    return (
      <MettreAgenda
        dejaPose={pose ? { quand: String(pose.startsAt) } : null}
        onVoir={() => { setAnswersView(null); set({ view: 'rendezvous', openIdx: null, openCand: null }) }}
        onOuvrir={() => setRdvForm({
          candidat,
          // Poser un créneau proposé reste un geste interne : la case
          // « prévenir » part décochée, on confirme quand le créneau convient.
          prevenir: false,
          avertissement: creneau.sur === 'probable'
            ? "Date lue dans une réponse en texte libre — vérifiez avant d'enregistrer." + (!creneau.heure ? " L'heure n'a pas été trouvée : indiquez-la." : '')
            : undefined,
          cible: {
            kind: 'nouveau', candidat, titre: `Rendez-vous · ${r.label}`,
            quand: `${creneau.date}T${creneau.heure || '10:00'}`, dureeMin: 30, type: 'telephone',
            lieu: s.candidates.find((c) => c.name === candidat)?.phone || '',
          },
          apres: async ({ debut }) => {
            // Le rappel de la veille à 9 h : un rendez-vous qu'on découvre le
            // matin même n'est pas un rendez-vous préparé.
            const p2 = (n: number) => String(n).padStart(2, '0')
            const [jour, heure] = debut.split('T')
            const veille = new Date(`${jour}T09:00:00`)
            veille.setDate(veille.getDate() - 1)
            const quandRappel = `${veille.getFullYear()}-${p2(veille.getMonth() + 1)}-${p2(veille.getDate())} 09:00:00`
            const libelle = libelleCreneau({ date: jour, heure: heure ?? '', sur: 'certain' })
            const rest = await createReminder(candidat, quandRappel, `Rendez-vous demain — ${libelle}`)
            if (rest) { setReminders(rest); showFlash(true, `Rendez-vous posé pour ${candidat} — ${libelle}. Rappel la veille.`) }
            listAppointments(candidat).then((x) => setCandAppts(x.appointments))
          },
        })}
      />
    )
  }

  const cur = s.openIdx == null ? null : s.stages[s.openIdx]
  const ci = s.openCand
  const cd = ci == null ? null : s.candidates[ci]
  const csidx = cd ? clamp(cd.stageIdx, N) : 0
  const mStage = cd ? s.stages[csidx] : null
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
  // Étape bloquante : ni document ni module requis ne doit manquer pour avancer.
  const blockedByReq = !!(cd && mStage && mStage.blocking && (missingReq + missingReqMods) > 0)

  /* ---- La feuille du parcours (client, oct. 2026) ----------------------------
   * Les cases de l'étape i, prêtes à afficher. Ce que le CRM sait déjà se coche
   * tout seul (e-mail de l'étape parti, rendez-vous posé, questionnaire rempli,
   * évaluations d'immersion rendues) ; le reste vient de c.jalons (coché à la
   * main : date et auteur gardés). Les messages, rendez-vous, réponses et
   * journées d'immersion lus ici sont ceux du candidat OUVERT : la fonction
   * n'est appelée que pour lui. */
  const normTxt = (x: string) => x.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, ' ').trim()
  const quandRdv = (v: string) => {
    const d = new Date(v.replace(' ', 'T'))
    if (!Number.isFinite(d.getTime())) return v
    return `${d.toLocaleDateString('fr-BE', { weekday: 'short' })} ${jjmm(v)} · ${d.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })}`
  }
  /** Le rendez-vous de l'étape : celui dont le titre porte le nom de l'étape
   *  (le formulaire de rendez-vous le titre « <étape> — <candidat> »). Le plus
   *  récent qui n'est pas annulé, sinon le plus récent. */
  const rdvPour = (c: Candidate, i: number, appts: Appointment[]): Appointment | null => {
    const nomEtape = normTxt(s.stages[i]?.name ?? '')
    if (!nomEtape) return null
    const tri = appts.filter((a) => a.prospect === c.name && normTxt(a.title).includes(nomEtape))
      .sort((a, b) => b.startsAt.localeCompare(a.startsAt))
    return tri.find((a) => a.status !== 'annule') ?? tri[0] ?? null
  }
  const rdvDeLEtape = (c: Candidate, i: number): Appointment | null => rdvPour(c, i, candAppts)
  /**
   * Les cases de l'étape i pour un candidat — UNE règle, pour la fiche (données
   * du candidat ouvert) ET pour l'entonnoir d'une étape (données de tous ses
   * dossiers, `sourcesEtape`) : deux calculs finiraient par se contredire.
   */
  const casesPour = (c: Candidate, i: number, src: SourcesCases): CaseEtape[] => {
    const st = s.stages[i]
    if (!st?.jalons?.length) return []
    const etat = (c.jalons ?? {})[String(i)] ?? {}
    const a = rdvPour(c, i, src.appts)
    return st.jalons.map((j): CaseEtape => {
      const m = etat[j.k]
      const base = { k: j.k, label: j.label, type: j.type, requis: !!j.requis, mot: m?.mot, valeur: m?.valeur }
      const main: CaseEtape | null = m ? { ...base, fait: true, auto: false, detail: `coché le ${jjmm(m.at)}${m.par ? ' par ' + m.par : ''}` } : null
      const reste = (detail: string): CaseEtape => main ?? { ...base, fait: false, auto: false, detail }
      switch (j.type) {
        case 'mail': {
          const parti = src.mails.filter((x) => x.tags.includes(st.name)).sort((x, y) => y.at.localeCompare(x.at))[0]
          const at = parti?.at || (i === 0 ? (c.premierMailAt ?? '') : '')
          // Le premier e-mail est revenu (adresse refusée) : parti n'est pas reçu.
          if (i === 0 && c.premierMail?.statut === 'revenu') return reste(`↩ revenu le ${jjmm(c.premierMail.revenuAt ?? '')} — adresse refusée${c.premierMail.motif ? ` (« ${c.premierMail.motif} »)` : ''} : corrigez-la, puis renvoyez`)
          return at ? { ...base, fait: true, auto: true, detail: `envoyé le ${jjmm(at)} à ${at.slice(11, 16)}` } : reste("pas encore parti")
        }
        case 'rdv': {
          if (/immersion/i.test(st.name)) {
            const d = src.immersions.slice().sort((x, y) => y.date.localeCompare(x.date))[0]
            if (d) return { ...base, fait: true, auto: true, detail: `journée du ${jjmm(d.date)}${d.spot ? ' · ' + d.spot : ''}` }
          }
          if (a && a.status !== 'annule') return { ...base, fait: true, auto: true, detail: [quandRdv(a.startsAt), a.location].filter(Boolean).join(' · ') }
          return reste('aucun rendez-vous posé pour cette étape')
        }
        case 'presence': {
          if (m?.valeur === 'present' || m?.valeur === 'absent') return { ...base, fait: true, auto: false, detail: `${m.valeur === 'present' ? 'présent' : 'annulé / absent'} — noté le ${jjmm(m.at)}${m.par ? ' par ' + m.par : ''}` }
          if (a?.status === 'termine') return { ...base, fait: true, auto: true, valeur: 'present', detail: `présent — rendez-vous du ${jjmm(a.startsAt)} terminé` }
          if (a?.status === 'annule') return { ...base, fait: true, auto: true, valeur: 'absent', detail: `annulé — rendez-vous du ${jjmm(a.startsAt)}` }
          const passe = !!a && new Date(a.startsAt.replace(' ', 'T')).getTime() < Date.now()
          return { ...base, fait: false, auto: false, detail: a ? (passe ? 'le rendez-vous est passé' : `après le rendez-vous du ${jjmm(a.startsAt)}`) : 'après le rendez-vous' }
        }
        case 'resume': {
          const n = c.notes.find((x) => x.type === 'resume' && x.subType === j.k && x.stageIdx === i)
          return n ? { ...base, fait: true, auto: false, mot: n.text.startsWith(j.label + ' — ') ? n.text.slice(j.label.length + 3) : n.text, detail: `rédigé par ${n.author}${n.date ? ' · ' + n.date : ''}` }
            : { ...base, fait: false, auto: false, detail: 'rangé dans le fil du candidat' }
        }
        case 'formulaire': {
          const f = src.forms.slice().sort((x, y) => y.submittedAt.localeCompare(x.submittedAt))[0]
          return f ? { ...base, fait: true, auto: true, detail: `« ${f.formName} » rempli le ${jjmm(f.submittedAt)}` } : reste('pas encore rempli')
        }
        case 'immersion': {
          const d = src.immersions.find((x) => x.decision !== 'partiel')
          if (d) return { ...base, fait: true, auto: true, detail: `évaluations rendues — ${d.decision === 'GO' ? 'GO' : d.decision === 'NOGO' ? 'NO GO' : 'avis partagés'}` }
          return reste(src.immersions.length ? "un accompagnant n'a pas encore rendu" : "pas encore de journée d'immersion")
        }
        case 'franchises': {
          // Appels aux franchisés : coché tout seul à 2 appels confirmés par les franchisés (leur lien).
          const v = c.fvAppels
          const avis = v ? [v.bon ? `${v.bon} très bon${v.bon > 1 ? 's' : ''}` : '', v.creuser ? `${v.creuser} à creuser` : '', v.reserve ? `${v.reserve} réservé${v.reserve > 1 ? 's' : ''}` : ''].filter(Boolean).join(' · ') : ''
          if (v && v.oui >= 2) return { ...base, fait: true, auto: true, detail: `${v.oui} franchisés appelés${avis ? ' · ' + avis : ''}` }
          return reste(v?.n ? `${v.oui} / 2 appels confirmés${avis ? ' · ' + avis : ''}` : 'aucun franchisé proposé')
        }
        case 'montant':
          return m ? { ...base, fait: true, auto: false, detail: `le ${jjmm(m.at)}${m.valeur ? ' · ' + m.valeur : ''}${m.par ? ' · ' + m.par : ''}` } : { ...base, fait: false, auto: false, detail: 'date et montant' }
        case 'remis':
          return reste('envoyé ou remis en main propre')
        default:
          return reste('')
      }
    })
  }
  /** Les cases du candidat OUVERT, avec ses données chargées par la fiche. */
  const casesEtape = (c: Candidate, i: number): CaseEtape[] => casesPour(c, i, {
    mails: candMsgs.filter((x) => x.direction === 'sortant' && x.channel === 'email' && (x.status === 'envoye' || (x.status as string) === 'sent')).map((x) => ({ tags: x.tags ?? [], at: x.createdAt })),
    appts: candAppts,
    forms: candFormAnswers.map((f) => ({ formName: f.formName, submittedAt: f.submittedAt })),
    immersions: candImmersions,
  })
  /** Le délai minimum de l'étape i, mis en forme pour la fiche. */
  const delaiPourFiche = (c: Candidate, i: number): DelaiEtape | null => {
    const d = delaiEtape(s.stages[i], c, i)
    if (!d) return null
    const prev = d.ref >= 0 ? s.stages[d.ref]?.name ?? '' : ''
    const regle = `${d.n} ${d.unite === 'mois' ? 'mois' : d.n > 1 ? 'jours' : 'jour'} après ${prev ? `« ${prev} »` : "l'arrivée"}`
    const onDepuis = d.ref >= 0 ? (jour: string) => {
      const nom = c.name
      set((st) => ({ candidates: st.candidates.map((x) => (x.name === nom ? { ...x, stageDates: { ...(x.stageDates ?? {}), [String(d.ref)]: `${jour} 12:00:00` } } : x)) }))
      showFlash(true, `Date de départ du délai : ${jjmm(jour)}.`)
    } : undefined
    if (!d.des || !d.depuis) return { regle, depuis: '', des: '', restant: null, ecoule: 0, total: 0, onDepuis }
    const jour0 = (x: Date) => new Date(x.getFullYear(), x.getMonth(), x.getDate()).getTime()
    const debut = jour0(new Date(d.depuis.replace(' ', 'T')))
    const auj = jour0(new Date())
    const fin = d.des.getTime()
    return { regle, depuis: jjmm(d.depuis), des: jjmm(enDb(d.des)), restant: Math.round((fin - auj) / 86400000), ecoule: Math.max(0, Math.round((auj - debut) / 86400000)), total: Math.max(1, Math.round((fin - debut) / 86400000)), onDepuis }
  }
  /** Ce qui empêche de valider l'étape EN COURS du candidat ouvert : cases
   *  requises non cochées, délai pas écoulé. '' = rien. */
  // Guides → règles du parcours : journée test (bloc 10 validé) et ouverture (attestation, équipe formée).
  // La règle « formation » vaut pour la PREMIÈRE étape dont le nom contient le mot « formation » (gd_etape côté serveur).
  const etapeFormation = s.stages.findIndex((st) => /\bformation\b/i.test(st.name))
  const quoiGuides: 'examen' | 'formation' | 'ouverture' | null = mStage ? (/\bexamen\b|journ[ée]e test/i.test(mStage.name) ? 'examen' : /^\s*ouverture\b/i.test(mStage.name) ? 'ouverture' : cd && etapeFormation >= 0 && csidx === etapeFormation ? 'formation' : null) : null
  const nomGuides = cd && quoiGuides && !cd.closed ? cd.name : ''
  useEffect(() => {
    if (!nomGuides) { setEtatGuides(null); return }
    let vivant = true
    void lireEtatGuides(nomGuides).then((r) => { if (vivant) setEtatGuides(r.d) })
    return () => { vivant = false }
  }, [nomGuides])
  const bloqueFeuille = (() => {
    if (!cd || cd.closed || !mStage) return ''
    const manque = casesEtape(cd, csidx).filter((x) => x.requis && !x.fait).map((x) => `« ${x.label} »`)
    const d = delaiPourFiche(cd, csidx)
    const raisons: string[] = []
    if (manque.length) raisons.push(`À cocher : ${manque.join(', ')}.`)
    if (d && d.restant == null) raisons.push(`Délai (${d.regle}) : date de départ inconnue — saisissez-la dans « À cocher ».`)
    else if (d && d.restant != null && d.restant > 0) raisons.push(`Délai : validation possible à partir du ${d.des}.`)
    const g = quoiGuides && nomGuides ? raisonGuides(etatGuides, quoiGuides) : null
    if (g) raisons.push(g)
    return raisons.join(' ')
  })()
  /** Coche / décoche une case, PAR LE NOM (la fiche a pu changer entre-temps). */
  const majJalon = (nom: string, i: number, k: string, val: JalonEtat | null) => set((st) => ({
    candidates: st.candidates.map((c) => {
      if (c.name !== nom) return c
      const parEtape = { ...((c.jalons ?? {})[String(i)] ?? {}) }
      if (val) parEtape[k] = val; else delete parEtape[k]
      const jalons = { ...(c.jalons ?? {}), [String(i)]: parEtape }
      if (!Object.keys(parEtape).length) delete jalons[String(i)]
      return { ...c, jalons, lastActivityAt: nowDb() }
    }),
  }))
  // Localisations proposées dans la fiche candidat : emplacements réels
  // (crm_cd_opportunities) et zones du CRM. « En attente » couvre les candidats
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

  /**
   * Fiche d'évaluation d'immersion (#immersion=<jeton>) — rendue AVANT
   * l'écran de connexion et avant même le test de session : l'accompagnant
   * est souvent un franchisé sans compte CRM. Lui demander de se connecter
   * le jour de l'immersion serait le meilleur moyen de ne jamais recevoir sa
   * fiche. C'est le jeton qui autorise, et il n'ouvre que cette évaluation.
   */
  /** Les écrans en trois volets (menu · liste · détail) prennent toute la hauteur. */
  const volets = (s.view === 'parcours' && !vueTableau) || s.view === 'lieux' || s.view === 'scouting' || s.view === 'agences'
  const aller = (v: View) => set({ view: v, openIdx: null, openCand: null })
  /** Ouvre l'écran Countdown sur un projet (vue Franchisés, assistant franchisé). */
  const allerCountdown = (id: number) => { setCdnSel(id); aller('countdown') }
  /** Une génération demandée par Contrats, Franchisés ou l'assistant : LA fenêtre Générer. */
  /** Une condition du contrat manque ou se modifie (fenêtre Générer) : Légal → Contrats →
   *  Conditions du contrat, sur cette clé et à la portée d'où vient sa valeur. */
  /** Le CA d'un emplacement (annexe 11 du DIP) se corrige LÀ : son dossier d'implantation
   *  (CA plan) s'il en a un, sinon la fiche de l'emplacement (CA prévu). */
  const allerEmplacement = (oppId: number, implId: string | null) => {
    setGenDossier(null)
    fermerParcours()
    if (implId) setImplAssistant({ implId })
    else { setEmplEditer(oppId); aller('emplacements') }
  }
  const allerConditions = (cle: string, portee: string) => {
    setGenDossier(null)
    fermerParcours()
    setConditionsCible({ cle, portee, t: Date.now() })
    setSettingsTab('conditions')   // elles vivent dans les Paramètres (client, 6 nov. 2026)
    aller('settings')
  }
  /** Téléphone, sexe (de la civilité), naissance, domicile, nationalité ou situation matrimoniale tapés à la
   *  génération d'un document quand la fiche ne les avait pas : ils y retournent (la sauvegarde suit). */
  const completerFiche = (nom: string, patch: PatchFiche) =>
    set((st) => ({ candidates: st.candidates.map((x) => (x.name === nom ? { ...x, ...(patch.phone && !(x.phone ?? '').trim() ? { phone: patch.phone } : {}), ...(patch.gender && !x.gender ? { gender: patch.gender } : {}),
      ...(patch.naissanceDate && !x.naissanceDate ? { naissanceDate: patch.naissanceDate } : {}), ...(patch.naissanceLieu && !(x.naissanceLieu ?? '').trim() ? { naissanceLieu: patch.naissanceLieu } : {}),
      ...(patch.adresse && !(x.adresse ?? '').trim() ? { adresse: patch.adresse } : {}),
      ...(patch.nationalite && !(x.nationalite ?? '').trim() ? { nationalite: patch.nationalite } : {}),
      ...(patch.situationMatrimoniale && !(x.situationMatrimoniale ?? '').trim() ? { situationMatrimoniale: patch.situationMatrimoniale } : {}),
      // la deuxième personne arrive déjà complétée par Générer (seuls ses champs vides y ont été remplis)
      ...(patch.personne2 ? { personne2: patch.personne2 } : {}) } : x)) }))
  /** L'assistant franchisé (étape Contrat) écrit la nationalité et la situation matrimoniale SUR la fiche :
   *  un seul endroit pour l'état civil, repris par Générer. */
  const etatCivilFiche = (nom: string, patch: { nationalite?: string; situationMatrimoniale?: string }) =>
    set((st) => ({ candidates: st.candidates.map((x) => (x.name === nom ? { ...x, ...patch } : x)) }))
  const demanderGeneration = (d: DemandeGeneration) => {
    const parCode = (code: string) => templates.find((t) => t.code === code && t.active !== false)
    const t = parCode(d.code)
    if (!t) { showFlash(false, `Modèle « ${d.code} » introuvable (Paramètres → Documents → Modèles).`); return }
    const avec = (d.avec ?? []).map(parCode).filter((x): x is DocTemplate => !!x).map((x) => x.id)
    setGenDossier({ tplId: t.id, cand: d.cand, etape: d.etape, signer: false, avec, initiales: d.initiales, sansDeja: d.sansDeja, express: d.express, revision: d.revision, traductionSeule: d.traductionSeule })
  }
  /** Position de l'étape « Signature » (même règle que `proj_etape_signature`, lib/projets.php). */
  const etapeSignature = useMemo(() => {
    const i = s.stages.findIndex((st) => /\bsignature\b/.test(st.name.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()))
    return i >= 0 ? i : null
  }, [s.stages])
  /** Tous lieux confondus, comme la pastille de Candidats. */
  const nouveauxTotal = useMemo(() => s.candidates.filter((c) => groupeNouveau(c) != null).length, [s.candidates])
  const allerNouveaux = () => { setPortee('nouveaux'); setEtapeFiltre(null); setCherche(''); aller('parcours') }
  /** Tous lieux confondus : les questionnaires remplis à lire. */
  const questTotal = useMemo(() => s.candidates.filter(questALire).length,
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [s.candidates, formulairesDe, horloge])
  const questTous = useMemo(() => s.candidates.filter((c) => (!lieuFiltre || lieuDe(c).k === lieuFiltre) && questRempli(c)).length,
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [s.candidates, formulairesDe, horloge, lieuFiltre])
  const allerQuestionnaires = () => { setPortee('questionnaires'); setQuestSel(null); setEtapeFiltre(null); setCherche(''); aller('parcours') }
  /** L'adresse de la photo d'un candidat (par son nom), null s'il n'en a pas. */
  const photoDe = (nom: string): string | null => {
    const c = s.candidates.find((x) => x.name === nom)
    return c?.photoAt ? urlPhotoCandidat(nom, c.photoAt) : null
  }
  const navEntrees: EntreeNav[] = [
    { k: 'parcours', label: 'Candidats', actif: s.view === 'parcours' && portee !== 'nouveaux' && portee !== 'questionnaires', onClick: () => { if (portee === 'nouveaux' || portee === 'questionnaires') setPortee('vivants'); aller('parcours') }, badge: motifs.filter((m) => m != null).length,
      titre: 'Les candidats, le plus avancé en haut — la pastille compte ceux qui attendent un geste',
      icone: <><circle cx="12" cy="8" r="4" /><path d="M4 21c0-4 3.6-6 8-6s8 2 8 6" /></> },
    // Onglet doré (client, oct. 2026) : les nouveaux à qui envoyer le premier e-mail.
    { k: 'nouveaux', label: 'Nouveaux', or: true, actif: s.view === 'parcours' && portee === 'nouveaux', onClick: allerNouveaux, badge: nouveauxTotal,
      titre: 'Les nouveaux dossiers à qui le premier e-mail n’est pas encore parti (ou est revenu)',
      icone: <path d="M12 2.5l2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.4l-5.9 3.1 1.2-6.5L2.5 9.4l6.6-.9L12 2.5z" /> },
    // Onglet vert (client, nov. 2026 — maquette B) : les questionnaires remplis à lire.
    { k: 'questionnaires', label: 'Questionnaires', vert: true, actif: s.view === 'parcours' && portee === 'questionnaires', onClick: allerQuestionnaires, badge: questTotal,
      titre: 'Les questionnaires que les candidats viennent de remplir — à lire : rien n’a bougé sur le dossier depuis',
      icone: <><path d="M9 3h6v3H9z" /><path d="M9 4.5H6.5A1.5 1.5 0 0 0 5 6v14a1.5 1.5 0 0 0 1.5 1.5h11A1.5 1.5 0 0 0 19 20V6a1.5 1.5 0 0 0-1.5-1.5H15" /><path d="m9 14 2 2 4-4" /></> },
    { k: 'lieux', label: 'Localisations', actif: s.view === 'lieux', onClick: () => aller('lieux'),
      titre: 'Chaque lieu : ses candidats et ce qu’il faut faire pour le développer',
      icone: <><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0Z" /><circle cx="12" cy="10" r="3" /></> },
    { k: 'fichiers', label: 'Fichiers', actif: s.view === 'fichiers', onClick: () => aller('fichiers'),
      titre: 'Le Drive des projets : business plans, plans d’implantation, études, devis, photos de chaque lieu',
      icone: <path d="M3 6a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6z" /> },
    { k: 'leads', label: 'Leads', actif: s.view === 'leads', onClick: allerLeads, icone: <path d="M3 4h18l-7 8.5V19l-4 2v-8.5L3 4z" /> },
    { k: 'commerciaux', label: 'Commerciaux', actif: s.view === 'commerciaux', onClick: () => aller('commerciaux'), badge: rcATraiter,
      titre: 'Le recrutement des commerciaux : un poste par secteur relié à son formulaire Meta, les candidatures, les entrevues, la feuille de mission — la pastille compte les candidatures à traiter',
      icone: <><rect x="3" y="7" width="18" height="13" rx="2" /><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M3 13h18" /></> },
    { k: 'rendezvous', label: 'Rendez-vous', actif: s.view === 'rendezvous', onClick: () => aller('rendezvous'), icone: <><rect x="3" y="4" width="18" height="18" rx="2" /><path d="M16 2v4M8 2v4M3 10h18" /></> },
    { k: 'messagerie', label: 'Messagerie', actif: s.view === 'messagerie', onClick: () => { setMsgFocus(null); aller('messagerie') }, badge: unread,
      icone: <><path d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z" /><path d="m22 6-10 7L2 6" /></> },
    { k: 'newsletters', label: 'Newsletters', actif: s.view === 'newsletters', onClick: () => aller('newsletters'), badge: nlAPreparer,
      titre: 'Les newsletters : leurs types, le calendrier de l’année, l’éditeur — la pastille compte les éditions à préparer',
      icone: <><path d="M4 4h16v16H4z" /><path d="M8 8h8M8 12h8M8 16h5" /></> },
    { k: 'documents', label: 'Documents', actif: s.view === 'documents', onClick: () => aller('documents'), icone: <><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><path d="M14 2v6h6M9 13h6M9 17h6" /></> },
    { k: 'analyse', label: 'Analyse', actif: s.view === 'analyse', onClick: () => aller('analyse'), icone: <><path d="M3 3v18h18" /><rect x="7" y="12" width="3" height="5" /><rect x="12" y="8" width="3" height="9" /><rect x="17" y="5" width="3" height="12" /></> },
  ]
  /* Les deux menus du rail (client, oct. 2026 : « le CRM devient un portail de
     recrutement et développement ») : Recrutement = les écrans d'avant ;
     Développement = l'Étude de faisabilité (le Scouting du BO, recopié) et les
     Agences. */
  /** Le portail de formation (module Formation du Cockpit, futur `formations/`) : Manuel du réseau, tablettes, guides. */
  const ouvrirPortailFormation = (ancre = '') => {
    const u = settings?.portailFormation || ''
    if (!u) { showFlash(false, 'Adresse du portail de formation inconnue : réglez l’adresse du Cockpit (Paramètres › Données du réseau › Cockpit).'); return }
    window.open(u + ancre, '_blank', 'noopener')
  }
  /* ---- Suivi franchisé basculé (plan 4, réglage sf_apps_cockpit) : le CRM s'arrête à la Signature, le suivi jusqu'à
     l'ouverture se fait au cockpit. Éteint (sfActif faux), rien de ce qui suit ne change un écran. ---- */
  const sfActif = !!settings?.suiviFranchise?.actif
  const etapeSigIdx = s.stages.findIndex((x) => /\bsignature\b/.test(x.name.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()))
  /** Ouvre le Suivi franchisé (nouvel onglet) : le dossier de la fiche passée (lien signé), sinon la page des dossiers.
   *  L'onglet s'ouvre AVANT la lecture du lien (un onglet ouvert après une attente serait bloqué par le navigateur). */
  const ouvrirSuivi = async (candId = 0) => {
    const w = window.open('', '_blank')
    if (w) w.opener = null
    let r = await lienSuivi(candId)
    if (!r.ok && candId > 0) r = await lienSuivi(0)   // pas encore passé, ou n° illisible : la page des dossiers
    const url = r.ok ? r.url : (settings?.suiviFranchise?.page || '')
    if (!url) { w?.close(); showFlash(false, 'Le lien du Suivi franchisé n’a pas pu être lu : réessayez.'); return }
    if (w) w.location.href = url; else window.open(url, '_blank', 'noopener')
  }
  /** Un ancien écran d'après la signature (Countdown, Application mobile, Pack et examen), basculé : il vit au Suivi franchisé. */
  const carteSuivi = (titre: string) => (
    <div style={{ background: '#fff', border: '1px solid #E6E0D8', borderRadius: 12, padding: '22px 24px', maxWidth: 620 }}>
      <h1 style={{ margin: '0 0 8px', fontSize: 22, fontWeight: 400 }}>{titre}</h1>
      <p style={{ margin: '0 0 14px', fontSize: 14, color: '#5C5852' }}>Dans le Suivi franchisé.</p>
      <button type="button" onClick={() => { void ouvrirSuivi(0) }} title="Le Suivi franchisé du cockpit (nouvel onglet)"
        style={{ border: 'none', borderRadius: 8, padding: '8px 14px', fontSize: 13, fontFamily: 'inherit', cursor: 'pointer', background: '#8D1D2C', color: '#fff' }}>Ouvrir ↗</button>
    </div>
  )
  /** Après un passage de relais (fait ici ou par le serveur au dépôt du contrat signé) : l'état relu (state_rev a avancé :
   *  la date de Signature, la marque, la note au fil), la pastille relue, le suivi légal relu. */
  /** Oublie ce qu'on sait du dossier d'une fiche au Suivi franchisé : si la fiche est ouverte, l'effet plus bas le relit
   *  aussitôt (la pastille, `signe`). */
  const oublierDossierSuivi = (id: number | undefined) => {
    if (!id) return
    setSfDossiers((m) => { if (!(id in m)) return m; const x = { ...m }; delete x[id]; return x })
  }
  const relireApresSuivi = async (c: Candidate) => {
    const d = await getState()
    if (d && d !== STATE_UNCHANGED) applyServerState(d)
    oublierDossierSuivi(c.id)
    rafraichirFil(c.name)
    setContratsRev((v) => v + 1)
  }
  /** Le passage de relais (« Envoyer au Suivi franchisé ») : `valider` = la validation de l'étape « Signature » (le
   *  serveur pose sa date). Réussi, l'état est relu (state_rev a avancé : la date, la marque, la note au fil). Rien n'est
   *  envoyé au candidat. */
  const envoyerAuSuivi = async (c: Candidate, valider: boolean) => {
    if (!c.id) { showFlash(false, 'Fiche sans numéro : rechargez la page, puis réessayez.'); return }
    if (sfEnvoi[c.name]?.enCours) return
    setSfEnvoi((m) => ({ ...m, [c.name]: { enCours: true, erreur: '' } }))
    const r = await passerSuivi(c.id, valider)
    setSfEnvoi((m) => ({ ...m, [c.name]: { enCours: false, erreur: r.ok ? '' : r.message } }))
    if (!r.ok) { showFlash(false, r.message); return }
    await relireApresSuivi(c)
    showFlash(true, `${c.name} est passé(e) au Suivi franchisé : le suivi jusqu’à l’ouverture se fait désormais là. Rien n’a été envoyé au candidat.`)
  }
  // Basculé : les fiches portent leur n° (read_state) — une bascule faite pendant la session ne fait pas avancer la
  // révision : l'état est relu en entier une fois.
  useEffect(() => {
    if (!sfActif || !s.candidates.some((c) => c.id == null)) return
    void getState(true).then((d) => { if (d && d !== STATE_UNCHANGED) applyServerState(d) })
  }, [sfActif])   // eslint-disable-line react-hooks/exhaustive-deps
  // La fiche ouverte : passée, son dossier au cockpit (la pastille, gardé 60 s par le serveur) ; pas encore, si elle est
  // signée selon la règle du serveur (« Envoyer au Suivi franchisé » se propose alors). Relu à chaque ouverture de la
  // fiche, et dès que son entrée est oubliée (`oublierDossierSuivi` : après un passage, une remise au DIP, un
  // recommencement, le dépôt du contrat signé). Une lecture ratée (null) est retentée à la prochaine ouverture.
  const ficheSf = wizCand != null ? s.candidates[wizCand] : null
  const ficheSfId = sfActif && ficheSf?.id ? ficheSf.id : 0
  useEffect(() => { oublierDossierSuivi(ficheSfId) }, [ficheSfId])   // eslint-disable-line react-hooks/exhaustive-deps
  const ficheSfLue = ficheSfId ? ficheSfId in sfDossiers : false
  useEffect(() => {
    if (!ficheSfId || ficheSfLue) return
    let vivant = true
    void lireDossierSuivi(ficheSfId).then((d) => { if (vivant) setSfDossiers((m) => ({ ...m, [ficheSfId]: d })) })
    return () => { vivant = false }
  }, [ficheSfId, ficheSfLue])
  const navGroupes: GroupeNav[] = [
    { k: 'recrutement', titre: 'Recrutement', entrees: navEntrees },
    { k: 'developpement', titre: 'Développement', entrees: [
      { k: 'scouting', label: 'Étude de faisabilité', actif: s.view === 'scouting', onClick: () => aller('scouting'),
        titre: 'Scouting : où ouvrir, pour combien — ménages, concurrence, CA estimé, dossier d’implantation PDF',
        icone: <><circle cx="11" cy="11" r="7" /><path d="m21 21-4.3-4.3" /><path d="M11 8v6M8 11h6" /></> },
      { k: 'expansion', label: 'Assistant expansion', actif: s.view === 'expansion', onClick: () => aller('expansion'),
        titre: 'Un point du plan d’expansion → les agences immobilières du rayon (e-mail + brochure dans la langue du lieu) → une publicité Meta avec formulaire → le suivi',
        icone: <><path d="M12 3l1.8 4.6L18.5 9l-4.7 1.5L12 15l-1.8-4.5L5.5 9l4.7-1.4z" /><path d="M18 15l.8 2 2 .7-2 .8L18 21l-.8-2.5-2-.8 2-.7z" /></> },
      { k: 'retours', label: 'Retours agences', actif: s.view === 'retours', onClick: () => aller('retours'), badge: expAValider,
        titre: 'Les réponses des agences écrites par l’Assistant expansion, par lieu : biens à valider → emplacement, refus, relance',
        icone: <><path d="M4 4h16v12H5.2L4 17.2z" /><path d="m9 10-2-2 2-2" /><path d="M7 8h6a3 3 0 0 1 3 3" /></> },
      { k: 'agences', label: 'Agences', actif: s.view === 'agences', onClick: () => { setAgDetailMobile(false); aller('agences') },
        titre: 'Agences immobilières et promoteurs : contacts, biens proposés, e-mails, newsletter des nouvelles localisations',
        icone: <><path d="M3 21h18" /><path d="M5 21V5a1 1 0 0 1 1-1h8a1 1 0 0 1 1 1v16" /><path d="M15 9h3a1 1 0 0 1 1 1v11" /><path d="M8 8h3M8 12h3M8 16h3" /></> },
      { k: 'biens', label: 'Biens proposés', actif: s.view === 'biens', onClick: () => aller('biens'),
        titre: 'Tous les locaux proposés par les agences, par statut : proposé, à étudier, visité, retenu',
        icone: <><path d="M3 10.5 12 4l9 6.5" /><path d="M5 9.5V20h14V9.5" /><path d="M10 20v-5h4v5" /></> },
      // Emplacements et Implantations rejoignent Développement (client, oct. 2026) :
      // agence → bien → étude → emplacement → implantation.
      { k: 'emplacements', label: 'Emplacements', actif: s.view === 'locations' || s.view === 'emplacements', onClick: () => aller('emplacements'),
        titre: 'Gérer les emplacements et leur carte', icone: <path d="M3 9l1.5-5h15L21 9M4 9v11h16V9M9 20v-6h6v6" /> },
      // Réseau (client, 1er nov. 2026) : magasins ouverts, en ouverture, en recherche — et l'annexe 6 du DIP.
      { k: 'reseau', label: 'Réseau', actif: s.view === 'reseau', onClick: () => aller('reseau'),
        titre: 'La carte et le tableau des magasins ouverts, en ouverture, en recherche (CA par année) — l’annexe 6 du DIP',
        icone: <><circle cx="12" cy="12" r="9" /><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18" /></> },
    ] },
    /* Légal (client, oct. 2026 : « une section légal, contrat et autres ») :
       le suivi DIP → signature et les Conditions du contrat ; le registre des
       documents de la marque (pastille = expirés ou à renouveler). */
    { k: 'legal', titre: 'Légal', entrees: [
      { k: 'contrats', label: 'Contrats', actif: s.view === 'contrats', onClick: () => { setContratsOnglet('suivi'); aller('contrats') },
        titre: 'DIP remis, délai légal, contrat généré, envoyé, signé — et les conditions du contrat',
        icone: <><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><path d="M14 2v6h6" /><path d="M8 17c1.5-2 2.5-2 3.5 0s2 2 3.5 0" /></> },
    ] },
    /* Suivi Candidat Franchisé (client, oct. 2026 : « Countdown doit être dans un
       nouveau menu (Suivi Candidat Franchisé) ») : après la signature, le compte à
       rebours de chaque ouverture et l'app du franchisé. */
    { k: 'suivi', titre: 'Suivi Candidat Franchisé', entrees: [
      { k: 'franchises', label: 'Candidats franchisés', actif: s.view === 'franchises' || s.view === 'guides', onClick: () => aller('franchises'),
        titre: 'Où en est chaque candidat franchisé — DIP, remise, 31 jours, contrat, signé, countdown, ouverture — et son assistant',
        icone: <><circle cx="9" cy="8" r="3.5" /><path d="M2.5 20c.8-3.6 3.4-5.5 6.5-5.5s5.7 1.9 6.5 5.5" /><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.8c1.9.7 3.1 2.4 3.5 5.2" /></> },
      // Basculé (plan 4) : countdown, application, formation et examen vivent au Suivi franchisé du cockpit (nouvel onglet).
      sfActif
        ? { k: 'suivi-franchise', label: 'Suivi franchisé ↗', actif: false, onClick: () => { void ouvrirSuivi(0) },
          titre: 'Les dossiers signés jusqu’à l’ouverture : countdown, application du franchisé, formation, examen — dans le Suivi franchisé du cockpit (nouvel onglet)',
          icone: <><path d="M4 19V5" /><path d="M4 5h11l-2 3.5L15 12H4" /><path d="M14 19h6" /><path d="m17 16 3 3-3 3" /></> }
        : { k: 'appmobile', label: 'Application mobile', actif: s.view === 'appmobile', onClick: () => aller('appmobile'),
        titre: 'La formation des candidats franchisés : l’application du candidat et le lien de chaque formateur (QR code), l’avancement, le rapport PDF',
        icone: <><rect x="6" y="2.5" width="12" height="19" rx="2.5" /><path d="M10.5 18.5h3" /></> },
      // Guides, Manuel du réseau et Tablettes sont sortis du CRM (client, 6 nov. 2026 : « doivent sortir complètement
      // pour aller dans le portail de formation ») : un lien vers le portail, nouvel onglet.
      { k: 'portail-formation', label: 'Portail de formation ↗', actif: false, onClick: () => ouvrirPortailFormation(),
        titre: 'Le Manuel du réseau, les tablettes des magasins, le Guide pré-ouverture et les Formations et compétences : dans le portail de formation (nouvel onglet)',
        icone: <><path d="M3 9l9-5 9 5-9 5z" /><path d="M7 11.2V16c1.4 1.3 3 2 5 2s3.6-.7 5-2v-4.8" /><path d="M21 9v5" /></> },
    ] },
  ]
  const navBas: EntreeNav[] = [
    // « Pilotage de marque ↗ » (lien vers le consultant_BO) retiré du rail à la
    // demande du client (oct. 2026) — PILOTAGE_MARQUE_URL reste dans data.ts.
    { k: 'settings', label: 'Paramètres', actif: s.view === 'settings', onClick: () => aller('settings'), badge: legalRenouveler + cdnRetard,
      titre: 'Les réglages — dont les Conditions du contrat, le Registre légal (la pastille : documents à renouveler) et le Countdown (points en retard)',
      icone: <><circle cx="12" cy="12" r="3" /><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z" /></> },
    { k: 'aide', label: 'Aide', actif: false, onClick: () => setGuideOpen(true), icone: <><circle cx="12" cy="12" r="10" /><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3" /><line x1="12" y1="17" x2="12.01" y2="17" /></> },
  ]

  /** Ce que la recherche du rail trouve par son TITRE : les écrans du rail et les réglages des Paramètres. */
  const ecransCherchables: EcranCherchable[] = [
    ...navGroupes.flatMap((g) => g.entrees.map((e) => ({ titre: e.label.replace(/ ↗$/, ''), chemin: g.titre, mots: e.titre, aller: e.onClick }))),
    ...navBas.filter((e) => e.k !== 'aide').map((e) => ({ titre: e.label, chemin: 'Rail', mots: e.titre, aller: e.onClick })),
    ...famillesVisibles(user?.role === 'admin', sfActif).flatMap((f) => f.items.flatMap((it) => [
      { titre: it.label, chemin: `Paramètres › ${f.titre}`, mots: it.tip, aller: () => allerReglages(it.k) },
      ...(it.sous ?? []).map((so) => ({ titre: so.label, chemin: `Paramètres › ${f.titre} › ${it.label}`, mots: so.tip, aller: () => allerReglages(it.k, so.k) })),
    ])),
    ...INDEX_REGLAGES.map((e) => ({ titre: e.label, chemin: cheminReglage(e), mots: e.keys,
      aller: () => (e.tab === 'leads' ? allerLeads() : allerReglages(e.tab, e.sous ?? '')) })),
  ]

  /** La fiche du candidat ouvert — LA surface du parcours. En modale, ou dans le
   *  volet de droite de l'écran Candidats (refonte « visuel 3 », oct. 2026) :
   *  la même fiche, elle change seulement de place. */
  const ficheEl = (inline: boolean): React.ReactNode => {
    if (wizCand == null || !s.candidates[wizCand]) return null
    return (() => {
          const w = s.candidates[wizCand]
          const wIci = clamp(w.stageIdx, N)
          // L'étape que la fiche MONTRE : celle en cours, ou une autre (passée ou
          // à venir) qu'on consulte en cliquant sa pastille sur le rail. Tout ce
          // que les onglets affichent en découle — sinon la consultation
          // mentirait, en montrant les pièces de l'étape en cours sous le nom
          // d'une autre.
          const wi = ficheVue != null && ficheVue >= 0 && ficheVue < N ? ficheVue : wIci
          const wst = s.stages[wi]
          return (
            <FicheCandidat
              // une fiche par candidat : un brouillon (note, issue d'appel, rappel) ne passe jamais au suivant
              key={w.name}
              inline={inline}
              c={w}
              suivi={sfActif ? {
                etapeSig: etapeSigIdx, passe: !!w.suiviFranchiseLe, signe: !!(w.id && sfDossiers[w.id]?.signe), dossier: (w.id && sfDossiers[w.id]) || null,
                enCours: !!sfEnvoi[w.name]?.enCours, erreur: sfEnvoi[w.name]?.erreur ?? '',
                onEnvoyer: (valider) => { void envoyerAuSuivi(w, valider) }, onOuvrir: () => { void ouvrirSuivi(w.suiviFranchiseLe ? w.id ?? 0 : 0) },
                relire: () => { void relireApresSuivi(w) },
              } : undefined}
              lieuLangue={lieuLangueDe(w)}
              // Répondre par SMS sous les bulles du Fil : le même composeur que
              // « Écrire → SMS » (modèles qui apprennent).
              composeurSms={settings?.smsConfigured && (w.phone ?? '').trim() ? (fermer) => (
                <ComposeurSms compact cand={w} onFlash={showFlash} onAnnuler={fermer}
                  onSent={(n) => { marquerActivite(n); smsLu(n, false); rafraichirFil(n); fermer() }} />
              ) : undefined}
              smsEnAttente={(w.smsNonLu?.n ?? 0) > 0}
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
              qui={quiEtape}
              onAssistant={() => ouvrirAssistantDossier(w.name, true)}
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
              profil={(
                <div>
                  {/* Tout ce qui se réglait dans l'ancien tiroir « voir la fiche »,
                      désormais ici : un seul endroit pour le candidat. */}
                    <div style={{ animation: 'crmUp .2s ease', marginBottom: 20 }}>
                      {/* Langue en tête du profil : elle décide de la langue de TOUT
                          ce qui part vers le candidat — e-mails, SMS, rendez-vous,
                          espace candidat. */}
                      <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap', background: '#FBF9F5', border: '1px solid rgba(34,34,34,.09)', borderRadius: 12, padding: '11px 14px', marginBottom: 16 }}>
                        <span style={{ fontSize: '12px', color: '#5C5852', fontWeight: 400 }} title="E-mails, SMS, rendez-vous et espace candidat partent dans cette langue.">Langue du candidat</span>
                        <ChoixLangue value={w.lang} onChange={(l) => { patchCand((c) => { c.lang = l }); showFlash(true, `${w.name} : tout lui sera désormais envoyé en ${nomLangue(l)}.`) }} />
                      </div>
                      {/* Identité éditable : le renommage re-pointe côté serveur les
                          rendez-vous, rappels, messages et documents rattachés au nom. */}
                      <div style={{ display: 'flex', gap: 10, marginBottom: 12, flexWrap: 'wrap' }}>
                        {([['Prénom', 'firstName'], ['Nom', 'lastName']] as const).map(([lab, key]) => (
                          <div key={key} style={{ flex: 1, minWidth: 150 }}>
                            <label style={{ display: 'block', fontSize: '11px', color: '#7A736A', fontWeight: 400, marginBottom: 4 }}>{lab}</label>
                            <input className="crm-in" defaultValue={(w[key] as string) ?? ''} key={w.name + key}
                              onBlur={async (e) => {
                                const v = e.target.value.trim()
                                if (v === ((w[key] as string) ?? '').trim()) return
                                const first = key === 'firstName' ? v : (w.firstName ?? '').trim()
                                const last = key === 'lastName' ? v : (w.lastName ?? '').trim()
                                const newName = `${first} ${last}`.trim()
                                if (!newName) { showFlash(false, 'Le candidat doit garder au moins un prénom ou un nom.'); return }
                                const ancien = w.name
                                const ok = await renameCandidate({ oldName: ancien, newName, firstName: first, lastName: last })
                                if (ok !== true) { showFlash(false, ok); return }
                                // Par l'ANCIEN nom, pas par la fiche ouverte : si la fiche a été
                                // fermée (ou une autre ouverte) pendant la requête, patchCand
                                // n'écrivait rien — ou renommait le mauvais candidat — et la
                                // sauvegarde suivante réécrivait l'ancien nom côté serveur.
                                set((st) => ({ candidates: st.candidates.map((c) => (c.name === ancien ? { ...c, firstName: first, lastName: last, name: newName } : c)) }))
                                // Les rappels se rattachent au NOM : le serveur les a
                                // suivis, l'écran aussi — sinon « À traiter », la
                                // colonne Rappel et la fiche le perdaient de vue.
                                setReminders((rs) => rs.map((r) => (r.candidate === ancien ? { ...r, candidate: newName } : r)))
                                showFlash(true, `Fiche renommée : ${newName} (rendez-vous, rappels, messages et documents suivent).`)
                              }}
                              style={{ width: '100%', boxSizing: 'border-box', background: '#FBF9F5', border: '1px solid rgba(34,34,34,.09)', borderRadius: 10, fontSize: '13.5px', color: '#1C1A17', outline: 'none', fontFamily: 'inherit', padding: '8px 10px' }} />
                          </div>
                        ))}
                      </div>
                      {/* Coordonnées : champs étiquetés sur une grille fixe (même style que
                          Prénom/Nom) — fini le repli hasardeux e-mail/téléphone/CP. */}
                      {(() => {
                        const coordLbl: React.CSSProperties = { display: 'flex', alignItems: 'center', gap: 5, fontSize: '11px', color: '#7A736A', fontWeight: 400, marginBottom: 4 }
                        const coordIn: React.CSSProperties = { width: '100%', boxSizing: 'border-box', background: '#FBF9F5', border: '1px solid rgba(34,34,34,.09)', borderRadius: 10, fontSize: '13.5px', color: '#1C1A17', outline: 'none', fontFamily: 'inherit', padding: '8px 10px' }
                        return (
                          <div className="crm-rgrid" style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 10, marginBottom: 16 }}>
                            <div style={{ gridColumn: '1 / -1' }}>
                              <label style={coordLbl}><MailSm />E-mail <span style={{ fontWeight: 400 }}>· envoi automatique des étapes</span></label>
                              <input type="email" className="crm-in" style={coordIn} value={w.email ?? ''} onChange={(e) => patchCand((c) => { c.email = e.target.value })} placeholder="prenom.nom@exemple.be" />
                            </div>
                            <div>
                              <label style={coordLbl}><PhoneSm />Téléphone</label>
                              <input type="tel" className="crm-in" style={coordIn} value={w.phone ?? ''} onChange={(e) => patchCand((c) => { c.phone = e.target.value })} placeholder="+32 470 12 34 56" />
                            </div>
                            <div>
                              <label style={coordLbl}><Pin sm />Code postal</label>
                              <input className="crm-in" style={coordIn} value={w.postalCode ?? ''} placeholder="1435" inputMode="numeric" maxLength={12}
                                onChange={(e) => patchCand((c) => {
                                  c.postalCode = e.target.value
                                  // Une localité qui n'est pas de ce code postal laisse place à la sienne.
                                  const i = infoCp(tableCp, c.postalCode)
                                  if (i && (c.localite || '').trim() && !localiteDuCp(i, c.localite)) c.localite = ''
                                })} />
                            </div>
                            {/* Localité (parmi celles du code postal) et province (déduite). */}
                            <div>
                              <label style={coordLbl}>Localité</label>
                              <ChampLocalite table={tableCp} cp={w.postalCode ?? ''} value={w.localite ?? ''} style={coordIn}
                                onChange={(v) => patchCand((c) => { c.localite = v })} />
                            </div>
                            <div>
                              <label style={coordLbl}>Province</label>
                              <ChampProvince cp={w.postalCode ?? ''} province={lieuDeVie(tableCp, w.postalCode, w.localite).province} style={coordIn} />
                            </div>
                            {/* Identité reprise par le DIP et le contrat (Générer) — et ce qui y est tapé revient ici. */}
                            <div style={{ gridColumn: '1 / -1' }}>
                              <label style={coordLbl} title="Repris dans le DIP et le contrat de franchise">Adresse du domicile</label>
                              <input className="crm-in" style={coordIn} value={w.adresse ?? ''} maxLength={255} placeholder={`Rue de la Station 1, ${(w.postalCode ?? '').trim() || '1480'} ${lieuDeVie(tableCp, w.postalCode, w.localite).localite || 'Tubize'}`}
                                onChange={(e) => patchCand((c) => { c.adresse = e.target.value })} />
                            </div>
                            <div>
                              <label style={coordLbl} title="Repris dans le DIP et le contrat de franchise">Date de naissance</label>
                              <FrDateInput className="crm-in" style={coordIn} value={w.naissanceDate ?? ''} max={new Date().toISOString().slice(0, 10)}
                                ariaLabel="Date de naissance" onChange={(iso) => patchCand((c) => { c.naissanceDate = iso })} />
                            </div>
                            <div>
                              <label style={coordLbl} title="Repris dans le DIP et le contrat de franchise">Lieu de naissance</label>
                              <input className="crm-in" style={coordIn} value={w.naissanceLieu ?? ''} maxLength={120} placeholder="Namur"
                                onChange={(e) => patchCand((c) => { c.naissanceLieu = e.target.value })} />
                            </div>
                            <div>
                              <label style={coordLbl} title="Repris dans le contrat de franchise (« de nationalité … ») et le projet joint au DIP">Nationalité</label>
                              <ChampEtatCivil quoi="nationalite" valeur={w.nationalite ?? ''} style={coordIn}
                                onChange={(v) => patchCand((c) => { c.nationalite = v })} />
                            </div>
                            <div>
                              <label style={coordLbl} title="Repris dans le contrat de franchise, au genre de la fiche (« mariée sous le régime légal »)">Situation matrimoniale</label>
                              <ChampEtatCivil quoi="situation" valeur={w.situationMatrimoniale ?? ''} gender={w.gender} style={coordIn}
                                onChange={(v) => patchCand((c) => { c.situationMatrimoniale = v })} />
                            </div>
                            <BlocPersonne2 valeur={w.personne2} styleLbl={coordLbl} styleIn={coordIn} accent={ACCENT}
                              onChange={(p) => patchCand((c) => { c.personne2 = p })} />
                            {/* Profil : sexe + tranche d'âge — badges à sélection unique
                                (re-cliquer désélectionne), alignés sur leur propre ligne. */}
                            {(() => {
                              const chipStyle = (on: boolean): React.CSSProperties => ({
                                border: '1px solid ' + (on ? ACCENT : 'transparent'), background: on ? ACCENT : '#EDE7DE', color: on ? '#fff' : '#5C5852',
                                borderRadius: 8, padding: '6px 13px', fontSize: '12px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', flex: '0 0 auto',
                              })
                              return (
                                <>
                                  <div>
                                    <label style={coordLbl}>Sexe</label>
                                    <div style={{ display: 'flex', gap: 6 }}>
                                      {([['homme', 'Homme'], ['femme', 'Femme']] as const).map(([v, lbl]) => (
                                        <button key={v} onClick={() => patchCand((c) => { c.gender = c.gender === v ? '' : v })} style={chipStyle(w.gender === v)}>{lbl}</button>
                                      ))}
                                    </div>
                                  </div>
                                  <div>
                                    <label style={coordLbl}>Tranche d'âge</label>
                                    <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                                      {AGE_BRACKETS.map((b) => (
                                        <button key={b} onClick={() => patchCand((c) => { c.ageBracket = c.ageBracket === b ? '' : b })} style={chipStyle(w.ageBracket === b)}>{b}</button>
                                      ))}
                                    </div>
                                  </div>
                                </>
                              )
                            })()}
                          </div>
                        )
                      })()}
                      {/* Données du dossier que l'identité ne porte pas (société, comptable, apport, associé,
                          remise du DIP, contrat, prêt, formateurs) : retenues pour le candidat, les MÊMES que
                          Générer et l'assistant franchisé. */}
                      <DonneesDossier key={w.name} nom={w.name} gender={w.gender} styleLbl={{ display: 'flex', alignItems: 'center', gap: 5, fontSize: '11px', color: '#7A736A', fontWeight: 400, marginBottom: 4 }}
                        styleIn={{ width: '100%', boxSizing: 'border-box', background: '#FBF9F5', border: '1px solid rgba(34,34,34,.09)', borderRadius: 10, fontSize: '13.5px', color: '#1C1A17', outline: 'none', fontFamily: 'inherit', padding: '8px 10px' }} accent={ACCENT}
                        onAppMobile={() => set({ view: 'appmobile', openIdx: null, openCand: null })} />
                      <ApptColorPicker name={w.name} settings={settings} onSettings={setSettings} />
                      {/* Les données du portail (expérience, financement, motivation…)
                          faisaient double emploi avec les réponses aux questionnaires,
                          qui sont désormais la source unique affichée ici. */}
                      <CandidateFormAnswers email={w.email ?? ''} />
                      {/* Journal des ACTES du dossier — qui a fait quoi, et quand.
                          Le fil au-dessus dit ce qu'on s'est écrit ; celui-ci dit
                          ce qui a été fait. La réponse n'existait que dans l'écran
                          d'administration, donc pour les seuls administrateurs. */}
                      <section style={{ marginTop: 22 }}>
                        <div style={{ display: 'flex', alignItems: 'center', gap: 9, marginBottom: 12 }}>
                          <CheckCircle stroke={ACCENT} /><span style={sectionLabel}>Journal d'activité</span>
                        </div>
                        <ActivityLog candidate={w.name} />
                      </section>
                  </div>
                  <div style={{ display: 'flex', alignItems: 'center', gap: 9, margin: '6px 0 12px', color: ACCENT }}><Pin /><span style={sectionLabel}>Emplacement visé</span></div>
                  <select className="crm-in" value={cdZoneCanonical || PENDING_ZONE} onChange={(e) => {
                    const v = e.target.value
                    // Le libellé et l'identifiant bougent ENSEMBLE : « qui travaille
                    // sur X ? » se lit par opp_id. Ne changer que le libellé laissait
                    // le candidat rattaché à l'ancien emplacement (tuiles, Retenir).
                    const actives = s.opportunities.filter((o) => !o.archived)
                    const o = v === PENDING_ZONE ? null
                      : actives.find((x) => oppName(x) === v) ?? actives.find((x) => zoneKey(oppName(x)) === zoneKey(v)) ?? null
                    patchCand((c) => { c.zone = v; c.oppId = o ? o.id : null })
                  }} title={`« ${PENDING_ZONE} » tant que le candidat n'a pas d'emplacement attribué.`} style={{ ...drawerInput, fontSize: '14px', fontWeight: 400, cursor: 'pointer', marginBottom: 22 }}>
                    <option value={PENDING_ZONE}>{PENDING_ZONE}</option>
                    {zoneOptions.map((n) => <option key={n} value={n}>{n}</option>)}
                  </select>
                  <button className="crm-add" onClick={() => void doPrintSuivi()} title="Imprimer le document de suivi (étapes, annotations, e-mails + annexes PDF)"
                    style={{ display: 'inline-flex', alignItems: 'center', gap: 7, border: '1px solid rgba(141,29,44,.3)', background: '#fff', color: ACCENT, borderRadius: 8, padding: '8px 14px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', marginTop: 4 }}>
                    <Printer sm />Imprimer le document de suivi
                  </button>
                  {/* Effacement RGPD : administrateur seulement, tout en bas —
                      irréversible, il ne doit pas se trouver sur le chemin. */}
                  {user?.role === 'admin' && (
                    <div style={{ marginTop: 26, paddingTop: 14, borderTop: '1px solid rgba(155,44,44,.18)' }}>
                      <div style={{ fontSize: '11px', letterSpacing: '.12em', textTransform: 'uppercase', color: '#9B2C2C', fontWeight: 400, marginBottom: 8 }}>Zone sensible</div>
                      {s.stages.some((st) => /\bdip\b/.test(st.name.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase())) && (
                        <button onClick={() => setRemiseDip(w.name)}
                          title="Après des essais ou pour reprendre un dossier : retire le contrat et ce qui suit le DIP (documents, valeurs retenues, countdown et son PIN, envois DocuSign notés) et ramène l'étape. Rien n'est envoyé au candidat."
                          style={{ display: 'inline-flex', alignItems: 'center', gap: 7, border: '1px solid rgba(155,44,44,.35)', background: '#fff', color: '#9B2C2C', borderRadius: 8, padding: '8px 14px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', marginRight: 8, marginBottom: 8 }}>
                          ↩ Remettre le dossier au DIP
                        </button>
                      )}
                      <button onClick={() => setRecommencer(w.name)}
                        title="Annule tout le parcours : fil, documents (DIP signé compris), valeurs retenues, countdown et son PIN, rappels, rendez-vous, questionnaires. La fiche garde la personne et repart à l'étape 1. Rien n'est envoyé au candidat."
                        style={{ display: 'inline-flex', alignItems: 'center', gap: 7, border: '1px solid rgba(155,44,44,.35)', background: '#fff', color: '#9B2C2C', borderRadius: 8, padding: '8px 14px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', marginRight: 8, marginBottom: 8 }}>
                        ⟲ Recommencer le parcours
                      </button>
                      <button onClick={() => setEffacer({ nom: w.name, email: (w.email || '').trim().toLowerCase() })}
                        title="À la demande de la personne (RGPD) : efface définitivement sa fiche, son fil, ses rendez-vous, ses documents, son countdown (code PIN compris) et ses demandes reçues."
                        style={{ display: 'inline-flex', alignItems: 'center', gap: 7, border: '1px solid rgba(155,44,44,.35)', background: '#fff', color: '#9B2C2C', borderRadius: 8, padding: '8px 14px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>
                        🗑 Effacer ce candidat (RGPD)
                      </button>
                    </div>
                  )}
                </div>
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
                // À l'étape en cours : TOUS les questionnaires reçus jusque-là (celui
                // de l'étape 1 ne disparaît plus à l'étape 2) ; une autre étape
                // consultée : les siens.
                const attendus = (wi === wIci
                  ? questionnairesRecus(w).map((q) => ({ nom: q.nom, fid: q.fid }))
                  : stageModules
                    .filter((sm) => sm.stageIdx === wi && sm.enabled && sm.moduleKey === 'questionnaire')
                    .map((sm) => ({ nom: sm.title, fid: Number((sm.config as { formId?: number } | null)?.formId ?? 0) })))
                  .filter(({ fid }) => fid > 0 && !dejaLa.has(fid))
                  .map(({ nom, fid }) => ({ nom: nom || `Questionnaire #${fid}`, attendu: true, formId: fid }))
                return [...attendus, ...repondus]
              })()}
              onRemplir={async (fid) => {
                if (!w.email) { showFlash(false, `Renseignez l'e-mail de ${w.name} dans sa fiche pour saisir ses réponses.`); return }
                const f = (await listForms(true)).find((x) => x.id === fid)
                if (!f) { showFlash(false, 'Questionnaire introuvable — vérifiez Paramètres → Recrutement → Questionnaires.'); return }
                setFormFill({ form: f, email: w.email, cand: w.name })
              }}
              onRenvoyerForm={(fid, nom) => setRenvoiForm({ fid, nom })}
              onQuestionnairesLus={() => questLu(w.name)}
              /* Renvoyer : e-mail, SMS ou WhatsApp, avec ou sans questionnaire —
                 la fenêtre de choix que seul l'ancien tiroir savait ouvrir. */
              onRenvoyer={() => setResendIdx(wi)}
              /* Les modèles reliés à cette étape — générer un DIP ou une
                 convention est quotidien, ça n'a pas à vivre dans un autre écran. */
              modeles={wst ? templates
                .filter((t) => t.active !== false && tplStageLinks(t).some((l) => l.stageLabel === wst.name))
                // Une annexe (du DIP…) se génère avec son modèle quand il est relié à la
                // même étape : pas de ligne à part. Seule à son étape (le contrat à
                // « Signature »), elle a sa ligne.
                .filter((t) => !(t.annexeDe && templates.some((p) => p.id === t.annexeDe && p.active !== false && tplStageLinks(p).some((l) => l.stageLabel === wst.name))))
                .map((t) => ({ id: t.id, nom: t.name, auto: tplStageLinks(t).some((l) => l.stageLabel === wst.name && l.trigger === 'entree_etape'), annexes: annexesDe(t, templates).length }))
                : []}
              generes={<DocumentsGeneres prospect={w.name} lieu={lieuDuNomDoc(oppDe(w)?.city, w.zone)} templates={templates} titre="Générés pour ce candidat" maj={`${contratsRev}-${genBusy}`}
                onMettreAJour={(d) => demanderGeneration({ code: 'dip', cand: w.name, etape: d.principal.stageLabel || (s.stages.find((st) => /\bdip\b/i.test(st.name))?.name ?? ''), express: true })}
                /* Seulement quand le verrou est lu ET nul : pas de traduction après la remise (le serveur refuse aussi). */
                onTraduire={verrouFiche?.nom === w.name && verrouFiche.v === null ? (d) => demanderGeneration({ code: 'dip', cand: w.name, etape: d.principal.stageLabel || (s.stages.find((st) => /\bdip\b/i.test(st.name))?.name ?? ''), express: true, traductionSeule: true }) : undefined} />}
              onGenerer={(id, signer) => {
                const t = templates.find((x) => x.id === id)
                if (!t || !wst) return
                const vars = effectiveVars(t.body, t.variables)
                const vals = resolveDocValues(vars, { name: w.name, zone: w.zone, email: w.email, phone: w.phone, portal: w.portal }, wst.name, user?.name ?? '')
                if (annexesDe(t, templates).length || missingRequired(vars, vals).length) setGenDossier({ tplId: t.id, cand: w.name, etape: wst.name, signer })
                else void genStageDoc(w, wst.name, t, signer)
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
                // Anti double-clic : un appel = une note, un rappel.
                if (callBusy) return
                setCallBusy(true)
                window.setTimeout(() => setCallBusy(false), 900)
                const r = prochainRappel.get(w.name)
                // L'appel est un mouvement, posé tout de suite et PAR LE NOM : après
                // les attentes réseau, la fiche ouverte peut être une autre (ou
                // aucune), et un « a répondu » sans rappel laissait le lead en
                // « Nouveau » dans « À traiter » du Parcours.
                marquerActivite(w.name)
                const texte = issue === 'repondu' ? 'Appel — le candidat a répondu.'
                  : issue === 'attente' ? "Appel passé — en attente de sa réponse."
                  : 'Appel — pas de réponse.'
                await sendMessage({
                  prospect: w.name, direction: 'sortant', channel: 'note',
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
                showFlash(true, quand ? `Appel consigné — ${w.name} revient dans la file au prochain rappel.` : `Appel consigné pour ${w.name}.`)
              }}
              /* « Que s'est-il passé ? » → la dictée résumée par l'IA : on garde ce qu'on veut, puis
                 UNE note « Appel » au fil (l'issue + le résumé), le rappel, les cases, la fiche, le dossier. */
              onFranchises={() => setFvOuvert(w.name)}
              resumeAppel={{
                proposer: (texte, issue) => resumerAppel({ nom: w.name, texte, issue, etape: wst?.name ?? '',
                  cases: casesEtape(w, wi).filter((x) => !x.fait && (x.type === 'case' || x.type === 'remis')).map((x) => ({ k: x.k, label: x.label })) }),
                enregistrer: async (ch) => {
                  if (callBusy) return false
                  setCallBusy(true)
                  window.setTimeout(() => setCallBusy(false), 900)
                  const nom = w.name
                  const par = user?.name || user?.email || 'Consultant'
                  const r = prochainRappel.get(nom)
                  marquerActivite(nom)
                  const titre = ch.issue === 'repondu' ? 'Appel — le candidat a répondu.' : ch.issue === 'attente' ? 'Appel passé — en attente de sa réponse.' : 'Appel — pas de réponse.'
                  const m = await sendMessage({ prospect: nom, direction: 'sortant', channel: 'note', subject: titre, body: ch.note ? `${titre}\n\n${ch.note}` : titre, tags: ['Appel', 'Résumé'] })
                  if (!m.ok) { showFlash(false, `L'appel de ${nom} n'a pas pu être consigné — rien n'a été écrit.`); return false }
                  listMessages({ prospect: nom }).then((x) => setCandMsgs(x.messages))
                  if (r) onReminderDone(r.id)
                  const manques: string[] = []
                  if (ch.rappel) {
                    const rest = await createReminder(nom, ch.rappel.quand + ':00', ch.rappel.motif || 'Prochain point')
                    if (rest) setReminders(rest); else manques.push('le rappel')
                  }
                  for (const k of ch.cases) majJalon(nom, wi, k, { at: nowDb(), par, mot: 'appel' })
                  const f = ch.fiche
                  if (Object.keys(f).length) set((st) => ({ candidates: st.candidates.map((x) => {
                    if (x.name !== nom) return x
                    const y = { ...x }
                    if (f.phone) y.phone = f.phone
                    if (f.postalCode) y.postalCode = f.postalCode
                    if (f.localite) y.localite = f.localite
                    if (f.adresse) y.adresse = f.adresse
                    if (f.naissanceDate) y.naissanceDate = f.naissanceDate
                    if (f.naissanceLieu) y.naissanceLieu = f.naissanceLieu
                    if (f.nationalite) y.nationalite = lireNationalite(f.nationalite)
                    if (f.situationMatrimoniale) y.situationMatrimoniale = lireSituation(f.situationMatrimoniale)
                    if (f.personne2Nom) y.personne2 = { ...(x.personne2 ?? {}), actif: true, nom: f.personne2Nom }
                    return y
                  }) }))
                  if (Object.keys(ch.dossier).length && !(await retenirValeursDossier(nom, ch.dossier))) manques.push('les valeurs du dossier DIP')
                  if (manques.length) showFlash(false, `Appel consigné, mais pas ${manques.join(' ni ')} — à refaire.`)
                  else showFlash(true, `Appel consigné pour ${nom}${ch.cases.length ? ` · ${ch.cases.length} case${ch.cases.length > 1 ? 's' : ''}` : ''}${ch.rappel ? ' · rappel posé' : ''}.`)
                  return true
                },
              }}
              vue={ficheVue}
              onVue={setFicheVue}
              onRouvrir={async () => {
                // Basculé, une fiche passée : le dossier du Suivi franchisé se rouvre d'abord ; refusé, rien n'est rouvert ici.
                if (sfActif && w.suiviFranchiseLe && w.id) {
                  const rs = await statutSuivi(w.id, 'ouvert', '')
                  if (!rs.ok) { showFlash(false, rs.message); return }
                }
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
              // Passé au Suivi franchisé : plus de retour d'étape (le cockpit garderait le dossier) — « Remettre au DIP » le retire aussi.
              onRamener={sfActif && w.suiviFranchiseLe ? undefined : ramenerEtape}
              onFormule={choisirFormule}
              onStop={() => ouvrirArret('stop')}
              // Passée au Suivi franchisé : « Parcours abouti » se pose au cockpit (étape Ouverture), jamais ici.
              onCloturer={sfActif && w.suiviFranchiseLe ? undefined : () => ouvrirArret('abouti')}
              bloque={[blockedByReq ? `${missingReq + missingReqMods} élément${missingReq + missingReqMods > 1 ? 's' : ''} requis manquant${missingReq + missingReqMods > 1 ? 's' : ''} à cette étape (documents ou questionnaire).` : '', bloqueFeuille].filter(Boolean).join(' ')}
              /* La feuille du parcours : les cases de l'étape consultée et son délai. */
              cases={casesEtape(w, wi)}
              delai={delaiPourFiche(w, wi)}
              onCase={async (k: string, act: ActionCase) => {
                const par = user?.name || user?.email || 'Consultant'
                const j = wst?.jalons?.find((x) => x.k === k)
                if (!j) return
                if (act.type === 'decocher') { majJalon(w.name, wi, k, null); return }
                if (act.type === 'resume') {
                  // Le résumé est une NOTE du fil (privée) : imprimée avec le
                  // dossier, cherchable, épinglable — la case le retrouve par
                  // son type et sa clé.
                  const nom = w.name
                  set((st) => ({ candidates: st.candidates.map((x) => (x.name === nom ? { ...x, lastActivityAt: nowDb(), notes: [{ text: `${j.label} — ${act.texte}`, private: true, author: par, date: frDateTime(nowDb()), stageIdx: wi, type: 'resume', subType: k } as Note, ...x.notes] } : x)) }))
                  showFlash(true, `« ${j.label} » rangé dans le fil de ${nom}.`)
                  return
                }
                if (act.type === 'presence') {
                  majJalon(w.name, wi, k, { at: nowDb(), par, valeur: act.valeur })
                  // Le rendez-vous de l'agenda suit (suivi interne : le candidat
                  // n'est PAS prévenu — « Annulé » de l'agenda le propose, lui).
                  const a = rdvDeLEtape(w, wi)
                  const statut = act.valeur === 'present' ? 'termine' : 'annule'
                  if (a && a.status !== statut) {
                    const r = await saveAppointmentNotify(a.id, { ...a, status: statut, notifyCandidate: false })
                    if (r.id != null) listAppointments(w.name).then((x) => setCandAppts(x.appointments))
                    else showFlash(false, `Présence notée, mais le rendez-vous de l'agenda n'a pas pu être mis à jour.`)
                  }
                  return
                }
                majJalon(w.name, wi, k, { at: act.at || nowDb(), par, ...(act.mot ? { mot: act.mot } : {}), ...(act.valeur ? { valeur: act.valeur } : {}) })
              }}
              onEcrire={() => setCompose(w.name)}
              /* Le rendez-vous se prend pour l'étape qui le demande : la suivante
                 si elle exige un rendez-vous (c'est elle qu'on prépare), sinon
                 l'étape affichée. */
              onRdv={() => setRdvForm(rdvPourEtape(w, etapeRdv(w, wi)))}
              /* Une note est PRIVÉE par défaut, comme dans l'ancien panneau
                 d'étape : la publier est un choix, pas un oubli. */
              onNote={(texte, prive) => {
                const author = user?.name || user?.email || 'Consultant'
                patchCand((x) => { x.notes = [{ text: texte, private: prive, author, date: "à l'instant", stageIdx: wi } as Note, ...x.notes]; x.lastActivityAt = nowDb() })
              }}
              onPolir={polishNote}
              etapeArret={w.closed ? s.stages[clamp(stopStage(w), N)]?.name ?? '' : ''}
              /* Le dossier complet (PrintDossier) ne s'imprimait plus qu'à
                 l'aveugle (Ctrl+P) : l'ancien tiroir portait son bouton. */
              onImprimerDossier={() => { setPrintSuivi(false); window.setTimeout(() => window.print(), 60) }}
              onEpingler={toggleNoteStar}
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
              /* La photo du candidat : celle du questionnaire, ou déposée ici par le
                 recruteur (client, oct. 2026). Rangée par le serveur, hors de l'état. */
              photo={{
                url: w.photoAt ? urlPhotoCandidat(w.name, w.photoAt) : null,
                deposer: async (file) => {
                  const nom = w.name
                  let data: string
                  try { data = await reduirePhoto(file) } catch { showFlash(false, 'Image illisible — essayez une photo JPEG ou PNG.'); return }
                  const r = await deposerPhotoCandidat(nom, data)
                  if ('error' in r) { showFlash(false, r.error); return }
                  set((st) => ({ candidates: st.candidates.map((x) => (x.name === nom ? { ...x, photoAt: r.at } : x)) }))
                  showFlash(true, `Photo de ${nom} enregistrée.`)
                },
                retirer: async () => {
                  const nom = w.name
                  if (!window.confirm(`Retirer la photo de ${nom} ?`)) return
                  if (!(await retirerPhotoCandidat(nom))) { showFlash(false, `La photo de ${nom} n'a pas pu être retirée — réessayez.`); return }
                  set((st) => ({ candidates: st.candidates.map((x) => (x.name === nom ? { ...x, photoAt: '' } : x)) }))
                  showFlash(true, `Photo de ${nom} retirée.`)
                },
              }}
              onClose={fermerParcours}
            />
          )
    })()
  }

  if (jetonImmersion) return <ImmersionForm token={jetonImmersion} />

  if (auth === 'checking') return <div style={{ minHeight: '100vh', background: '#FAF7F2' }} />
  if (auth === 'out') return <LoginGate lier={lierEmail} onDone={(u) => { setUser(u); setAuth('in'); setLierEmail('') }} />

  return (
    <>
      <div className="crm-app" style={{ fontFamily: "'Gotham UI',-apple-system,system-ui,sans-serif", color: '#1C1A17', background: '#FAF7F2', minHeight: '100vh', WebkitFontSmoothing: 'antialiased' }}>
        {/* MENU LATÉRAL (refonte « visuel 3 », oct. 2026) — il remplace la barre
            du haut : logo, recherche, écrans, compte. Sous 1000 px, une barre. */}
        <div className="crm-shell">
        <NavLaterale
          recherche={<RechercheGlobale ecrans={ecransCherchables} onResultat={openResult} />}
          groupes={navGroupes}
          bas={navBas}
          actions={[
            { k: 'ajout', label: 'Candidat', titre: 'Encoder un nouveau candidat', onClick: () => setAddOpen(true), icone: <path d="M12 5v14M5 12h14" /> },
            { k: 'note', label: 'Note', titre: 'Note rapide sur un candidat', onClick: () => setQuickNote(true), icone: <path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z" /> },
            { k: 'cmd', label: 'Aller à', titre: 'Barre de commande (Ctrl / ⌘ K) : un écran, un candidat, une action', onClick: () => setCmdOpen(true), icone: <path d="M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM21 21l-5.2-5.2" /> },
          ]}
          utilisateur={{ nom: user?.name || user?.email || '—', email: user?.email, initiales: initials(user?.name || user?.email || '?') }}
          onDeconnexion={doLogout}
          rafraichir={{ onClick: () => void toutRafraichir(), occupe: enRafraichi }}
          portails={settings ? (settings.portails || []) : null}
        />
        <div className="crm-corps">

        <main key={rafraichi} className={volets ? 'crm-main-volets' : 'crm-main'} style={volets ? undefined : { maxWidth: LARGEUR_VUE[s.view] ?? 1120, margin: '0 auto' }}>
          {/* ---- PARCOURS : une ligne par candidat ----
              Le CRM ne pose qu'une question — où en est chacun, et qu'est-ce
              qu'on en fait. Une ligne y répond d'un coup d'œil ; le clic ouvre
              la modale, toujours la même, où l'on agit. */}
          {/* ---- CANDIDATS (refonte « visuel 3 ») : liste classée au milieu,
              fiche ou vue d'ensemble à droite. ---- */}
          {s.view === 'parcours' && !vueTableau && (() => {
            const dansLeLieu = (c: Candidate) => !lieuFiltre || lieuDe(c).k === lieuFiltre
            const rien = s.candidates.filter((c) => dansLeLieu(c) && rienRecu(c))
            const revenus = s.candidates.filter((c) => dansLeLieu(c) && mailRevenu(c)).length
            // Qui a rempli un questionnaire, par lieu (dossiers ouverts, même clé `lieuDe`).
            const formsLieux: FormsLieu[] = lieuxVue.filter((l) => l.ouverts.length).map((l) => ({
              k: l.k, label: l.label,
              fiches: l.ouverts.map(({ c, idx }) => ({
                idx, nom: c.name, etape: clamp(c.stageIdx, s.stages.length),
                nouveau: formulaireBadge(c)?.etat === 'nouveau',
                reponses: (formulairesDe.get((c.email ?? '').trim().toLowerCase()) ?? []).map((r) => ({ formId: r.formId, nom: r.nom, ms: quandMs(r.at) })).filter((r) => Number.isFinite(r.ms)),
              })),
            }))
            return (
              <VueCandidats
                lignes={lignesClassees}
                selection={ficheInline ? (wizCand ?? (portee === 'questionnaires' ? questChoisi : null)) : null}
                onOuvrir={(i) => {
                  // « Questionnaires » : un clic montre ses réponses à droite ; sans la place, la fiche et ses réponses.
                  if (portee !== 'questionnaires') { ouvrirParcours(i); return }
                  if (ficheInline) { if (wizCand != null) fermerParcours(); setQuestSel(i); return }
                  const c = s.candidates[i], r = c ? derniereReponse(c) : null
                  ouvrirParcours(i)
                  if (c && r) void openAnswers(c.name, c.email ?? '', r.formId)
                }}
                stages={s.stages} phases={phases}
                portee={portee} onPortee={setPortee} compteurs={compteurs}
                lieux={lieuxOptions} lieuFiltre={lieuFiltre} onLieu={setLieuFiltre}
                cherche={cherche} onCherche={setCherche}
                etapeFiltre={etapeFiltre} onEtape={setEtapeFiltre}
                onNouveau={() => setAddOpen(true)}
                onEcrire={(fiches) => setGroupe({ titre: lieuFiltre && lieuFiltre !== SANS_LIEU && fiches.length ? lieuDe(fiches[0]).label : 'la sélection', fiches })}
                onRenvoyerEtape1={() => setRenvoiE1(lieuFiltre)}
                onTableau={() => { fermerParcours(); setVueTableau(true) }}
                bandeau={portee !== 'nouveaux' && portee !== 'questionnaires' && (rien.length || revenus) ? { rien: rien.length, revenus, onVoir: () => { setPortee('atraiter'); setFiltreMail(true) }, onEnvoyer: () => setPremierGroupe(rien) } : null}
                barreNouveaux={portee === 'nouveaux' ? { envoyer: rien.length, onEnvoyer: () => setPremierGroupe(rien) } : null}
                filtreMail={portee === 'atraiter' && filtreMail} onFiltreMail={setFiltreMail}
                lieuCourt={lieuCourt}
                lieuLangue={lieuLangueDe}
                estNouveau={(c) => estNouveauDossier(c, horloge)}
                quest={{
                  vue: questVue, onVue: (v) => { setQuestVue(v); setQuestSel(null) }, n: { alire: compteurs.questionnaires, tous: questTous },
                  info: (c) => { const r = derniereReponse(c); return r ? { nom: r.nom || `Formulaire n° ${r.formId}`, quand: ilYa(quandMs(r.at), horloge) } : null },
                }}
                detailFiche={ficheInline && wizCand != null}
                detail={ficheInline && wizCand != null ? ficheEl(true) : portee === 'questionnaires' ? (() => {
                  const c = questChoisi != null ? s.candidates[questChoisi] : null
                  if (!c) return <div style={{ padding: '22px 26px', fontSize: 13, color: '#7A736A' }}>{questVue === 'alire' ? '✓ Aucun questionnaire à lire.' : 'Aucun questionnaire rempli ces 30 derniers jours.'}</div>
                  const i = clamp(c.stageIdx, s.stages.length)
                  return (
                    <ReponsesVolet key={c.name} c={c} rev={answeredForms.size} aLire={questALire(c)} photo={photoDe(c.name)}
                      sousTitre={[lieuCourt(c), `étape ${i + 1}/${s.stages.length} · ${s.stages[i]?.name ?? ''}`].filter(Boolean).join(' · ')}
                      action={(a) => actionAgenda(c.name, a)}
                      onFiche={() => ouvrirParcours(questChoisi!)}
                      onLu={() => { setQuestSel(questChoisi); questLu(c.name) }} />
                  )
                })() : portee === 'nouveaux' ? (
                  <VueNouveaux etape={s.stages[0]?.name ?? 'Dossier reçu'} horloge={horloge}
                    dossiers={lignesClassees.map(({ c, idx }) => ({ c, idx, groupe: groupeNouveau(c)! })).filter((d) => d.groupe)}
                    onOuvrir={(i) => ouvrirParcours(i)}
                    onEnvoyer={(fiches) => setPremierGroupe(fiches)} />
                ) : etapeFiltre != null && s.stages[etapeFiltre] ? (() => {
                  const ei = etapeFiltre
                  // Les réponses aux questionnaires, par adresse (« email|formId »).
                  const formsPar = new Map<string, { formName: string; submittedAt: string }[]>()
                  for (const [cle, r] of answeredForms) {
                    const e = cle.slice(0, cle.lastIndexOf('|'))
                    formsPar.set(e, [...(formsPar.get(e) ?? []), { formName: r.nom, submittedAt: r.at }])
                  }
                  const dossiers: DossierEtape[] = s.candidates.map((c, idx) => ({ c, idx }))
                    .filter(({ c }) => !c.closed && !c.autoArchived && clamp(c.stageIdx, s.stages.length) === ei && (!lieuFiltre || lieuDe(c).k === lieuFiltre))
                    .map(({ c, idx }) => {
                      const d = delaiEtape(s.stages[ei], c, ei)
                      const delai = d ? (!d.des ? 'délai : départ inconnu' : d.des.getTime() > horloge ? `dès le ${jjmm(enDb(d.des))}` : null) : null
                      return {
                        c, idx, delai,
                        cases: sourcesEtape ? casesPour(c, ei, {
                          mails: sourcesEtape.mails.get(c.name) ?? [],
                          appts: sourcesEtape.appts,
                          forms: formsPar.get((c.email ?? '').trim().toLowerCase()) ?? [],
                          immersions: sourcesEtape.immersions.filter((x) => x.candidate === c.name),
                        }) : null,
                      }
                    })
                  return (
                    <VueEtape i={ei} stage={s.stages[ei]} N={s.stages.length} phases={phases} dossiers={dossiers} chargement={!sourcesEtape}
                      onOuvrir={(i) => ouvrirParcours(i)}
                      onEcrire={(titre, fiches) => setGroupe({ titre, fiches })}
                      onPremierMail={(fiches) => {
                        // Seulement ceux qui n'ont rien reçu : une adresse revenue se corrige d'abord.
                        const r = fiches.filter(rienRecu)
                        if (r.length) setPremierGroupe(r)
                        else showFlash(false, 'Ces dossiers ont déjà reçu un e-mail, ou leur adresse est revenue : ouvrez leur fiche.')
                      }}
                      onRetour={() => setEtapeFiltre(null)}
                      onReglages={() => allerReglages('parcours')} />
                  )
                })() : (
                  <VueEnsemble stages={s.stages} phases={phases}
                    formsLieux={formsLieux} onFiltrerLieu={(k) => { setEtapeFiltre(null); setLieuFiltre(k) }}
                    onReponses={(i, fid) => { const c = s.candidates[i]; if (!c) return; ouvrirParcours(i); void openAnswers(c.name, c.email ?? '', fid) }} />
                )}
              />
            )
          })()}
          {/* ---- FICHIERS : le Drive des projets (un projet = un emplacement) ---- */}
          {/* ---- DÉVELOPPEMENT : Étude de faisabilité (Scouting recopié du BO) et Agences ---- */}
          {s.view === 'scouting' && (
            <Suspense fallback={<div style={{ padding: 24, fontSize: 13, color: '#7A736A' }}>Chargement de l'Étude de faisabilité…</div>}>
              <VueScouting allerReglages={() => allerReglages('donnees')} cible={cibleScouting} />
            </Suspense>
          )}
          {s.view === 'expansion' && (
            <VueExpansion points={expPoints} onPointsLus={() => setExpPoints(null)} mapsKey={settings?.mapsApiKey ?? ''} onFlash={showFlash}
              onScouting={() => aller('scouting')}
              onEtudier={etudierPoint} onAValider={setExpAValider}
              onAgence={(id) => { setAgenceOuvrir({ id, n: Date.now() }); setAgDetailMobile(true); aller('agences') }}
              onReglages={() => { setReglagesAncre({ tab: 'meta', a: 'publicites-meta' }); allerReglages('meta') }} />
          )}
          {s.view === 'commerciaux' && (
            <VueCommerciaux onFlash={showFlash} onCompte={setRcATraiter} sel={rcSel} onSel={setRcSel} onLeads={allerLeads} />
          )}
          {s.view === 'retours' && (
            <VueRetours onFlash={showFlash} onEtudier={etudierPoint} mapsKey={settings?.mapsApiKey ?? ''} onCompte={setExpAValider}
              onAgence={(id) => { setAgenceOuvrir({ id, n: Date.now() }); setAgDetailMobile(true); aller('agences') }} />
          )}
          {s.view === 'agences' && (
            <VueAgences mapsKey={settings?.mapsApiKey ?? ''} onEtudier={etudierPoint} onNewsletter={() => aller('newsletters')}
              detailMobile={agDetailMobile} onDetailMobile={setAgDetailMobile} ouvrir={agenceOuvrir} onSel={setAgenceSel} />
          )}
          {s.view === 'biens' && (
            <VueBiens mapsKey={settings?.mapsApiKey ?? ''} onEtudier={etudierPoint} onglet={biensOnglet} onOnglet={setBiensOnglet}
              onAgence={(id) => { setAgenceOuvrir({ id, n: Date.now() }); setAgDetailMobile(true); aller('agences') }} />
          )}
          {s.view === 'reseau' && (
            <VueReseau onglet={reseauOnglet} onOnglet={setReseauOnglet} onEmplacement={(id) => { setEmplDepuisReseau(true); allerEmplacement(id, null) }} basculeSuivi={sfActif}
              // Basculé : le countdown d'une ligne est celui du cockpit — le dossier de la fiche au Suivi franchisé (lien signé), sinon sa page.
              onCountdown={sfActif ? (_id, nom) => { const f = nom ? s.candidates.find((x) => x.name === nom) : undefined; void ouvrirSuivi(f?.suiviFranchiseLe && f.id ? f.id : 0) } : allerCountdown} onFlash={showFlash}
              onNouvelEmplacement={(v) => { setEmplNouveau(v); aller('emplacements') }} />
          )}
          {s.view === 'manuel' && (
            // Le Manuel du réseau et les tablettes ont quitté le CRM (client, 6 nov. 2026) : un ancien lien y mène encore.
            <div style={{ background: '#fff', border: '1px solid #E6E0D8', borderRadius: 12, padding: '22px 24px', maxWidth: 620 }}>
              <h1 style={{ margin: '0 0 8px', fontSize: 22, fontWeight: 400 }}>{mnOnglet === 'tablettes' ? 'Tablettes des magasins' : 'Manuel du réseau'}</h1>
              <p style={{ margin: '0 0 14px', fontSize: 14, color: '#5C5852' }}>Dans le portail de formation.</p>
              <button type="button" onClick={() => ouvrirPortailFormation(mnOnglet === 'tablettes' ? '#/tablettes' : '')}
                style={{ border: 'none', borderRadius: 8, padding: '8px 14px', fontSize: 13, fontFamily: 'inherit', cursor: 'pointer', background: '#8D1D2C', color: '#fff' }}>Ouvrir le portail de formation ↗</button>
            </div>
          )}
          {s.view === 'countdown' && sfActif && carteSuivi('Countdown')}
          {s.view === 'countdown' && !sfActif && (
            <VueCountdown candidates={s.candidates} stages={s.stages} projetInitial={cdnSel} onProjet={setCdnSel} onRetard={setCdnRetard} onFlash={showFlash}
              onOuvrirFiche={(nom) => { const i = s.candidates.findIndex((c) => c.name === nom); if (i >= 0) ouvrirParcours(i); else showFlash(false, `Aucune fiche « ${nom} ».`) }} />
          )}
          {s.view === 'appmobile' && sfActif && carteSuivi('Application mobile')}
          {s.view === 'appmobile' && !sfActif && (
            <VueAppMobile candidates={s.candidates} onFlash={showFlash} smsPret={!!settings?.smsConfigured} moi={user?.name ?? ''}
              onOuvrirFiche={(nom) => { const i = s.candidates.findIndex((c) => c.name === nom); if (i >= 0) ouvrirParcours(i); else showFlash(false, `Aucune fiche « ${nom} ».`) }}
              onGuides={() => ouvrirPortailFormation('#/rfform')} />
          )}
          {/* ---- LÉGAL : contrats (suivi + conditions), documents de la marque ---- */}
          {s.view === 'contrats' && (
            <VueContrats candidates={s.candidates} stages={s.stages} phases={phases} onOuvrir={ouvrirParcours} {...assistantPour('contrats')} basculeSuivi={settings ? sfActif : null}
              onglet={contratsOnglet} onOnglet={setContratsOnglet} templates={templates} rev={contratsRev} cible={conditionsCible}
              onGenerer={demanderGeneration} onCountdown={allerCountdown} onFlash={showFlash} onConditions={allerConditions}
              onEmplacement={(id) => allerEmplacement(id, null)} />
          )}
          {/* ---- SUIVI CANDIDAT FRANCHISÉ : où en est chaque franchisé (grille ↔ countdown et tâches) ---- */}
          {s.view === 'guides' && sfActif && carteSuivi('Pack et examen')}
          {(s.view === 'franchises' || (s.view === 'guides' && !sfActif)) && (
            <VueFranchises candidates={s.candidates} stages={s.stages} phases={phases} templates={templates} rev={contratsRev} {...assistantPour('franchises')}
              basculeSuivi={settings ? sfActif : null}
              onOuvrir={ouvrirParcours} onArreter={(i) => { ouvrirParcours(i); ouvrirArret('stop') }} onGenerer={demanderGeneration} onCountdown={allerCountdown} onFlash={showFlash} onConditions={allerConditions}
              lieuCle={(c) => lieuDe(c).k} lieuLabel={(c) => lieuDe(c).k === SANS_LIEU ? 'Sans lieu' : lieuDe(c).label}
              // « Pack et examen » (l'ancien écran Guides, ses onglets propres au dossier) : la vue `guides`, #/guides[/examen].
              pack={s.view === 'guides'} onPack={sfActif ? undefined : (oui) => set({ view: oui ? 'guides' : 'franchises', openIdx: null, openCand: null })}
              packContenu={s.view === 'guides' ? (
                <VueGuides onglet={gdOnglet} onOnglet={setGdOnglet} stages={s.stages} onFlash={showFlash} onGenerer={demanderGeneration}
                  onCountdown={(id) => { setCdnSel(id); set({ view: 'countdown', openIdx: null, openCand: null }) }}
                  onAppMobile={() => set({ view: 'appmobile', openIdx: null, openCand: null })}
                  onOuvrirFiche={(nom) => { const i = s.candidates.findIndex((c) => c.name === nom); if (i >= 0) ouvrirParcours(i); else showFlash(false, `Aucune fiche « ${nom} ».`) }} />
              ) : null} />
          )}
          {s.view === 'marque' && <VueMarque onCompte={setLegalRenouveler} onglet={registreOnglet} onOnglet={setRegistreOnglet}
            templates={templates} templatesLus={templatesLus} onRelireModeles={relireTemplates} layout={withDocBreaks(settings?.docLayout, settings?.docBreakChapters, settings?.docBreakSubchapters)}
            onOuvrir={(nom) => { const i = s.candidates.findIndex((c) => c.name === nom); if (i >= 0) ouvrirParcours(i); else showFlash(false, `« ${nom} » n’est plus dans les fiches.`) }}
            onReglages={() => allerReglages('documents')} onConditions={() => { setContratsOnglet('conditions'); aller('contrats') }}
            stages={s.stages} candidates={s.candidates} onModeles={() => { void listTemplates().then(setTemplates) }} />}
          {s.view === 'fichiers' && (
            <Fichiers
              opportunities={s.opportunities} oppName={oppName}
              candidatsDu={(id) => s.candidates.filter((c) => lieuDe(c).k === `o:${id}`)}
              implList={implList}
              selection={projetSel} onSelection={setProjetSel}
              onEnvoyer={(titre, fiches, fichiers, etapeSig, opp) => setGroupe({ titre, fiches, pieces: { opp, fichiers, etapeSig } })}
              onFlash={showFlash}
              tick={fichiersTick}
            />
          )}
          {/* ---- NEWSLETTERS : types, calendrier déduit, éditeur glisser-déposer ---- */}
          {s.view === 'newsletters' && (
            <Newsletters
              candidats={s.candidates}
              lieuCle={(c) => lieuDe(c).k}
              lieuLabel={(c) => lieuDe(c).k === SANS_LIEU ? 'Sans lieu' : lieuDe(c).label}
              nEtapes={s.stages.length}
              onChoixListe={async (emails, choix) => {
                const r = await choixListeNl(emails, choix)
                if (!r.ok) { showFlash(false, `Liste de diffusion non enregistrée : ${r.message ?? 'erreur'}.`); return false }
                // Colonne serveur seule (hors write_state) : la fiche suit tout de suite, la relecture confirmera.
                const vises = new Set(emails.map((e) => e.trim().toLowerCase()))
                set((st) => ({ candidates: st.candidates.map((c) => vises.has((c.email ?? '').trim().toLowerCase()) ? { ...c, nlChoix: choix } : c) }))
                showFlash(true, choix === '' ? `${emails.length > 1 ? `${emails.length} adresses reçoivent` : 'Reçoit'} les newsletters.` : choix === 'non' ? `${emails.length > 1 ? `${emails.length} adresses ne reçoivent` : 'Ne reçoit'} plus les newsletters.` : `${emails.length > 1 ? `${emails.length} adresses retirées` : 'Retiré'} de la liste de diffusion.`)
                return true
              }}
              vivant={(c) => estVivant(c, prochainRappel.has(c.name))}
              etapeSig={etapeSignature}
              onFlash={showFlash}
              onglet={nlOnglet} onOnglet={setNlOnglet}
              ouvrirEdition={nlOuvrir} onOuvertLu={() => setNlOuvrir(null)}
              onAPreparer={setNlAPreparer}
              onReglages={() => allerReglages('donnees')}
            />
          )}
          {/* ---- LOCALISATIONS : chaque lieu et ce qu'il faut faire pour le développer ---- */}
          {s.view === 'lieux' && lieuxOnglet === 'provinces' && (
            <VueProvinces
              candidates={s.candidates} opportunities={s.opportunities} stages={s.stages} phases={phases}
              oppDe={oppDe} lieuDe={(c) => lieuDe(c).label}
              onOuvrirCandidat={(i) => ouvrirParcours(i)}
              onOuvrirLieu={(k) => { setLieuSel(k); setLieuDetailMobile(true); setLieuxOnglet('liste') }}
              onFlash={(t) => showFlash(false, t)}
              onListe={() => setLieuxOnglet('liste')}
            />
          )}
          {s.view === 'lieux' && lieuxOnglet === 'liste' && (
            <VueLieux
              lieux={lieuxVue}
              selection={lieuSel && lieuxVue.some((l) => l.k === lieuSel) ? lieuSel : lieuxVue[0]?.k ?? null}
              onChoisir={(k) => { setLieuSel(k); setLieuDetailMobile(true) }}
              detailMobile={lieuDetailMobile} onRetour={() => setLieuDetailMobile(false)}
              stages={s.stages} phases={phases}
              cherche={chercheLieu} onCherche={setChercheLieu}
              onOuvrirCandidat={(i) => ouvrirParcours(i)}
              onEcrire={(titre, fiches) => setGroupe({ titre, fiches })}
              onRenvoyerEtape1={(k) => setRenvoiE1(k)}
              onCarte={() => aller('locations')}
              onGerer={() => aller('emplacements')}
              onProvinces={() => setLieuxOnglet('provinces')}
              onImplantation={(id) => { if (id) setImplAssistant({ implId: id }); else aller('emplacements') }}
              onFichiers={(id) => { setProjetSel(id); aller('fichiers') }}
              onCampagnes={() => allerReglages('campagnes')}
              geste={gesteDe}
              vivant={(c) => estVivant(c, prochainRappel.has(c.name))}
            />
          )}
          {s.view === 'parcours' && vueTableau && (
            <div style={{ animation: 'crmUp .3s ease' }}>
              <div style={{ display: 'flex', justifyContent: 'flex-end', marginBottom: 12 }}>
                <button type="button" onClick={() => setVueTableau(false)} title="Revenir à la liste classée et à la fiche dans le volet de droite"
                  style={{ border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '7px 14px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>◧ Vue en volets</button>
              </div>
              {/* Premier e-mail de contact (maquette B, oct. 2026 : « je ne
                  sais pas qui a reçu le premier et qui ne l'a pas reçu ») :
                  rouge tant qu'un dossier de la 1re étape n'a rien reçu ou
                  qu'un e-mail est revenu. Il obéit au filtre de lieu, comme
                  les compteurs. */}
              {(() => {
                const dansLeLieu = (c: Candidate) => !lieuFiltre || lieuDe(c).k === lieuFiltre
                const rien = s.candidates.filter((c) => dansLeLieu(c) && rienRecu(c))
                const revenus = s.candidates.filter((c) => dansLeLieu(c) && mailRevenu(c))
                if (!rien.length && !revenus.length) return null
                const importes = rien.filter(importeEnSilence).length
                const total = rien.length + revenus.length
                // Or, comme l'onglet ✦ Nouveaux, tant qu'il y a des nouveaux à qui écrire (client, 7 nov. 2026) ;
                // rouge seulement quand il ne reste que des e-mails revenus (une erreur à corriger).
                const k = rien.length > 0
                  ? { fond: '#FBF3E4', filet: 'rgba(176,121,42,.35)', fort: '#7A5207', texte: '#5E4310', plein: '#B0792A' }
                  : { fond: '#FBEEEF', filet: 'rgba(155,44,44,.22)', fort: '#9B2C2C', texte: '#5C2A2A', plein: '#9B2C2C' }
                return (
                  <div role="status" style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap', background: k.fond, border: `1px solid ${k.filet}`, borderRadius: 12, padding: '11px 14px', marginBottom: 20 }}>
                    <span aria-hidden style={{ flex: '0 0 auto', fontSize: 18, color: k.plein }}>✉</span>
                    <span style={{ flex: '1 1 320px', fontSize: '13px', lineHeight: 1.5, color: k.texte }}>
                      {rien.length > 0 && <><b style={{ color: k.fort }}>{rien.length} dossier{rien.length > 1 ? 's' : ''} de la 1re étape n'{rien.length > 1 ? 'ont' : 'a'} jamais reçu le premier e-mail</b>{importes > 0 ? ` (dont ${importes} importé${importes > 1 ? 's' : ''} de Facebook en silence)` : ''}</>}
                      {rien.length > 0 && revenus.length > 0 && ' et '}
                      {revenus.length > 0 && <><b style={{ color: '#9B2C2C' }}>{revenus.length} e-mail{revenus.length > 1 ? 's sont revenus' : ' est revenu'}</b> (adresse refusée)</>}.
                    </span>
                    <span style={{ display: 'inline-flex', gap: 8, flexWrap: 'wrap', flex: '0 0 auto' }}>
                      <button type="button" onClick={() => { setPortee('atraiter'); setFiltreMail(true) }}
                        title="La file « À traiter », réduite à ces dossiers. Un dossier en sort quand son e-mail part."
                        style={{ border: `1px solid ${k.filet}`, background: '#fff', color: k.fort, borderRadius: 8, padding: '8px 15px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>Voir {total > 1 ? `les ${total}` : 'le dossier'}</button>
                      {rien.length > 0 && (
                        <button type="button" onClick={() => setPremierGroupe(rien)}
                          title="L'e-mail « Dossier reçu » de chacun, dans sa langue, avec ses annexes et son questionnaire — vous le lisez avant que rien ne parte."
                          style={{ border: 'none', background: k.plein, color: '#fff', borderRadius: 8, padding: '9px 16px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>✉ Envoyer aux {rien.length} — aperçu d'abord</button>
                      )}
                    </span>
                  </div>
                )
              })()}
              {/* Le bouton d'encodage vit ICI : c'est le seul écran des
                  personnes depuis que Contacts et Candidats ont fusionné. */}
              <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 16, flexWrap: 'wrap', marginBottom: 22 }}>
                <div>
                  <p style={eyebrow}>Candidats</p>
                  <h1 style={h1}>{lignes.length} {portee === 'nouveaux' ? (lignes.length > 1 ? 'nouveaux sans 1er e-mail' : 'nouveau sans 1er e-mail') : portee === 'questionnaires' ? (questVue === 'alire' ? (lignes.length > 1 ? 'questionnaires à lire' : 'questionnaire à lire') : (lignes.length > 1 ? 'questionnaires remplis' : 'questionnaire rempli')) : portee === 'atraiter' ? (lignes.length > 1 ? 'dossiers à traiter' : 'dossier à traiter') : portee === 'dormants' ? (lignes.length > 1 ? 'dossiers dormants' : 'dossier dormant') : portee === 'arretes' ? (lignes.length > 1 ? 'dossiers arrêtés' : 'dossier arrêté') : portee === 'tous' ? 'parcours' : 'parcours en cours'}</h1>
                  {/* Le périmètre AVANT le tri : sur dix contacts, huit ne
                      donnent jamais suite. Les garder dans la même liste que
                      les dossiers qu'on travaille vidait la liste de son sens. */}
                  {(() => {
                    // Les compteurs obéissent au filtre de lieu : afficher
                    // « En cours 40 » au-dessus d'une liste de 3 dossiers
                    // tubiziens ferait douter du filtre, pas du compteur.
                    const dansLeLieu = (c: Candidate) => !lieuFiltre || lieuDe(c).k === lieuFiltre
                    const vivants = s.candidates.filter((c) => !c.closed && !c.autoArchived && dansLeLieu(c) && estVivant(c, prochainRappel.has(c.name))).length
                    const dormants = s.candidates.filter((c) => !c.closed && !c.autoArchived && dansLeLieu(c) && !estVivant(c, prochainRappel.has(c.name))).length
                    const arretes = s.candidates.filter((c) => (c.closed || c.autoArchived) && dansLeLieu(c)).length
                    // Mêmes motifs que la liste (même horloge) : la pastille
                    // et le titre ne peuvent plus annoncer deux nombres.
                    const aTraiter = s.candidates.filter((c, i) => dansLeLieu(c) && motifs[i] != null).length
                    return (
                      <div style={{ display: 'flex', alignItems: 'center', gap: 7, marginTop: 12, flexWrap: 'wrap' }}>
                        {([
                          // En tête : ce qui attend un geste du consultant,
                          // et seulement ça.
                          ['atraiter', 'À traiter', aTraiter, 'Les nouveaux leads à appeler, les réponses SMS, les premiers e-mails revenus ou jamais partis, les rappels échus ou du jour, les dossiers bloqués sur une étape et les fiches sans e-mail — chacun en sort par le geste qu’il attend, pas par une croix. Ordre fixe : nouveaux leads (le plus ancien d’abord), réponses SMS, e-mails revenus, premiers e-mails jamais partis, rappels (le plus en retard d’abord), blocages, e-mails manquants.'],
                          ['vivants', 'En cours', vivants, "Un rappel posé, un mouvement récent, ou une étape franchie."],
                          ['dormants', 'Dormants', dormants, `Aucun rappel, aucun mouvement depuis ${JOURS_DORMANT} jours, jamais sortis de la 1re étape.`],
                          ['tous', 'Tous', vivants + dormants, 'Tous les dossiers ouverts.'],
                          ['arretes', 'Arrêtés', arretes, 'Les parcours arrêtés ou aboutis — ce qu’étaient les Archives. La fiche se rouvre d’un clic.'],
                        ] as const).map(([k, lbl, n, aide]) => (
                          <button key={k} onClick={() => setPortee(k)} title={aide}
                            style={{ display: 'inline-flex', alignItems: 'center', gap: 7, border: '1px solid ' + (portee === k ? ACCENT : 'transparent'), background: portee === k ? ACCENT : '#EDE7DE', color: portee === k ? '#fff' : '#5C5852', borderRadius: 8, padding: '6px 11px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>
                            {lbl}
                            {/* « À traiter » non vide : son compteur passe à la
                                couleur d'accent, il doit accrocher l'œil sans
                                être ouvert. */}
                            <span style={{ fontSize: '11px', fontWeight: 400, background: portee === k ? 'rgba(255,255,255,.22)' : k === 'atraiter' && n > 0 ? ACCENT : '#fff', color: portee === k || (k === 'atraiter' && n > 0) ? '#fff' : '#7A736A', borderRadius: 8, padding: '1px 6px', minWidth: 22, textAlign: 'center', boxSizing: 'border-box' }}>{n}</span>
                          </button>
                        ))}
                      </div>
                    )
                  })()}
                  {portee === 'atraiter' && filtreMail && (
                    <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginTop: 9 }}>
                      <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, background: '#FBEEEF', color: '#9B2C2C', border: '1px solid rgba(155,44,44,.25)', borderRadius: 8, padding: '4px 6px 4px 10px', fontSize: '12px', fontWeight: 400 }}>
                        Seulement : 1er e-mail jamais parti ou revenu
                        <button type="button" onClick={() => setFiltreMail(false)} aria-label="Retirer ce filtre" title="Toute la file « À traiter »"
                          style={{ border: 'none', background: 'none', color: '#9B2C2C', cursor: 'pointer', fontSize: 15, lineHeight: 1, padding: '0 3px' }}>×</button>
                      </span>
                    </div>
                  )}
                  {/* Le tri : par immobilité (ce qui dort) ou par rappel (ce
                      qui est prévu). Les rappels vivaient dans l'écran
                      Rendez-vous, loin des dossiers qu'ils concernent. */}
                  <div style={{ display: 'flex', alignItems: 'center', gap: 7, marginTop: 10, flexWrap: 'wrap' }}>
                    <input value={cherche} onChange={(e) => setCherche(e.target.value)} placeholder="Chercher : nom, e-mail, téléphone, note…" aria-label="Chercher dans la liste"
                      style={{ border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '5px 12px', fontSize: '12px', fontFamily: 'inherit', width: 240, background: '#fff', marginRight: 8 }} />
                    {/* « À traiter » a son ordre fixe : des boutons de tri
                        qui ne trient rien seraient un piège. L'ordre est dit
                        dans l'info-bulle du filtre « À traiter ». */}
                    {portee === 'atraiter'
                      ? null
                      : <>
                        <span style={{ fontSize: '11.5px', color: '#7A736A', fontWeight: 400 }}>Trier par</span>
                        {([
                          ['mouvement', 'Immobilité', "Du dossier qui a bougé le plus anciennement au plus récent."],
                          ['rappel', 'Prochain rappel', "Par date de rappel ; les dossiers sans rappel ferment la liste."],
                        ] as const).map(([k, lbl, aide]) => (
                          <button key={k} onClick={() => setTriCle(k)} title={aide}
                            style={{ border: '1px solid ' + (triCle === k ? ACCENT : 'transparent'), background: triCle === k ? ACCENT : '#EDE7DE', color: triCle === k ? '#fff' : '#5C5852', borderRadius: 8, padding: '5px 11px', fontSize: '12px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>{lbl}</button>
                        ))}
                      </>}
                  </div>
                </div>
                <div style={{ display: 'flex', gap: 10, alignItems: 'center', flex: '0 0 auto' }}>
                  {/* Écrire à la liste AFFICHÉE (périmètre, lieu, recherche) :
                      c'est ce que faisait le Répertoire, depuis un autre écran. */}
                  {lignes.length > 0 && (
                    <button onClick={() => setGroupe({ titre: lieuFiltre && lieuFiltre !== SANS_LIEU ? (lignes.length ? lieuDe(lignes[0].c).label : 'la sélection') : 'la sélection', fiches: lignes.map((x) => x.c) })}
                      title="E-mail ou SMS à tous les dossiers de la liste affichée — les sans-adresse sont nommés avant l'envoi."
                      style={{ border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '11px 16px', fontSize: '13px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>
                      ✉ Écrire à ces {lignes.length}
                    </button>
                  )}
                  <button className="crm-cta" onClick={() => setAddOpen(true)}
                    style={{ border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '12px 20px', fontSize: '13.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>
                    + Nouveau candidat
                  </button>
                </div>
              </div>
              {/* Filtrer par lieu : trier rassemble, filtrer isole. Sur une
                  liste longue, « qui travaille sur Tubize ? » ne doit pas
                  obliger à faire défiler jusqu'au bon bloc. Des badges
                  (demande client, oct. 2026 — c'était une liste déroulante)
                  en GRILLE sur toute la largeur : les colonnes sont égales,
                  les badges restent alignés, et la grille ajoute des rangées
                  quand le nombre d'emplacements grandit. */}
              {(() => {
                const ouverts = s.candidates.filter((c, i) => dansPortee(c, i))
                // Un compte par CLÉ, pas par libellé, et on affiche le nom
                // de l'emplacement quand la fiche y est rattachée (`lieuDe`) :
                // sinon « Tubize » et « Tubize — » feraient deux lignes, et la
                // carte des emplacements ne dirait pas les mêmes nombres.
                const par = new Map<string, { label: string; n: number }>()
                let sans = 0
                // Les « Nouveau » par lieu : visibles AVANT d'ouvrir quoi que ce
                // soit (client : sinon invisibles, les sections étant repliées).
                const neufs = new Map<string, number>()
                for (const c of ouverts) {
                  const { k, label } = lieuDe(c)
                  if (estNouveauDossier(c, horloge)) { neufs.set(k, (neufs.get(k) ?? 0) + 1); neufs.set('', (neufs.get('') ?? 0) + 1) }
                  if (k === SANS_LIEU) { sans++; continue }
                  par.set(k, { label: par.get(k)?.label ?? label, n: (par.get(k)?.n ?? 0) + 1 })
                }
                const liste = [...par.entries()].sort((a, b) => a[1].label.localeCompare(b[1].label, 'fr'))
                // Un lieu choisi qui n'a plus personne dans ce périmètre reste
                // dans la liste : sinon le filtre se viderait en silence et on
                // croirait à un bug plutôt qu'à un « zéro » légitime.
                const orphelin = lieuFiltre && lieuFiltre !== SANS_LIEU && !par.has(lieuFiltre)
                return (
                  <div style={{ margin: '-8px 0 16px' }}>
                    <div style={{ fontSize: '10.5px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400, marginBottom: 6 }}>Lieu</div>
                    <div role="group" aria-label="Filtrer par lieu" style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(160px, 1fr))', gap: 6 }}>
                      {([
                        ['', 'Tous les lieux', ouverts.length, "Tous les dossiers de ce périmètre, quel que soit l'emplacement."],
                        ...liste.map(([k, v]) => [k, v.label, v.n, `N'afficher que les dossiers qui visent ${v.label}.`] as const),
                        ...(orphelin ? [[lieuFiltre, s.opportunities.find((o) => `o:${o.id}` === lieuFiltre) ? oppName(s.opportunities.find((o) => `o:${o.id}` === lieuFiltre)!) : 'Ce lieu', 0, "Plus personne de ce périmètre ne vise ce lieu."] as const] : []),
                        ...(sans > 0 || lieuFiltre === SANS_LIEU ? [[SANS_LIEU, 'Sans lieu', sans, "Dossiers sans emplacement visé."] as const] : []),
                      ] as const).map(([k, lbl, n, aide]) => {
                        const on = lieuFiltre === k
                        return (
                          <button key={k || '*'} onClick={() => setLieuFiltre(on && k !== '' ? '' : k)} title={aide} aria-pressed={on}
                            style={{ display: 'flex', alignItems: 'center', gap: 6, minWidth: 0, border: '1px solid ' + (on ? ACCENT : 'transparent'), background: on ? ACCENT : '#EDE7DE', color: on ? '#fff' : '#5C5852', borderRadius: 8, padding: '6px 9px', fontSize: '12px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', textAlign: 'left' }}>
                            <span style={{ flex: '1 1 auto', minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', fontStyle: k === SANS_LIEU ? 'italic' : undefined }}>{lbl}</span>
                            {(neufs.get(k) ?? 0) > 0 && (
                              <span title={`${neufs.get(k)} nouveau${neufs.get(k)! > 1 ? 'x' : ''} (encore à la 1re étape, arrivé${neufs.get(k)! > 1 ? 's' : ''} il y a moins de ${NOUVEAU_DOSSIER_JOURS} jours)`}
                                style={{ flex: '0 0 auto', minWidth: 22, textAlign: 'center', fontSize: '11px', fontWeight: 400, background: '#E38A3C', color: '#fff', borderRadius: 8, padding: '1px 6px', boxShadow: on ? '0 0 0 1px rgba(255,255,255,.6)' : undefined }}>+{neufs.get(k)}</span>
                            )}
                            <span style={{ flex: '0 0 auto', minWidth: 22, textAlign: 'center', fontSize: '11px', fontWeight: 400, background: on ? 'rgba(255,255,255,.22)' : '#fff', color: on ? '#fff' : '#7A736A', borderRadius: 8, padding: '1px 6px' }}>{n}</span>
                          </button>
                        )
                      })}
                    </div>
                  </div>
                )
              })()}
              {lignes.length === 0 && (
                <div style={{ fontSize: '13px', color: '#7A736A' }}>{cherche.trim() ? `Aucun dossier ne correspond à « ${cherche.trim()} » dans cette liste.` : portee === 'atraiter' ? 'Rien à traiter — tout est à jour.' : portee === 'nouveaux' ? '✓ Le premier e-mail est parti à tous les nouveaux.' : portee === 'arretes' ? 'Aucun dossier arrêté.' : 'Aucun parcours en cours.'}</div>
              )}
              {/* Une ligne par candidat, rangées par emplacement dans des
                  sections dépliables (client, oct. 2026 : « comme le A, avec
                  des drop lists par emplacement et une sélection rapide en
                  badges au-dessus »). Les cellules gardent leurs règles
                  d'ici : motif « À traiter » (même horloge), questionnaire,
                  fraîcheur. « À traiter » reste une file, sans sections. */}
              <ListeParcours lignes={lignes} grouper={portee !== 'atraiter'} rangement={rangement} lieuDe={lieuDe}
                // Ranger : par emplacement (sections de lieu) ou par étape, tous
                // magasins confondus — sur la ligne de la liste, à gauche de « Tout déplier ».
                outils={<span style={{ display: 'inline-flex', alignItems: 'center', gap: 7 }}>
                        <span style={{ fontSize: '11.5px', color: '#7A736A', fontWeight: 400 }}>Ranger par</span>
                        <span role="radiogroup" aria-label="Ranger le Parcours par" style={{ display: 'inline-flex', background: '#EDE7DE', borderRadius: 8, padding: 3, gap: 2, }}>
                          {([['lieu', '📍 Lieu', 'Une section par emplacement — dépliez celui que vous travaillez.'], ['etape', '🪜 Étape', 'Une section par étape du parcours, tous magasins confondus — le lieu reste sous chaque nom.']] as const).map(([k, lbl, aide]) => (
                            <button key={k} type="button" role="radio" aria-checked={rangement === k} onClick={() => setRangement(k)} title={aide}
                              style={{ border: 'none', borderRadius: 7, padding: '4px 10px', fontSize: '12px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', background: rangement === k ? '#fff' : 'transparent', color: rangement === k ? '#1C1A17' : '#7A736A', boxShadow: rangement === k ? '0 1px 2px rgba(34,34,34,.14)' : 'none' }}>{lbl}</button>
                          ))}
                        </span>
                </span>}
                stages={s.stages} phases={phases} horloge={horloge}
                onOuvrir={(i) => ouvrirParcours(i)}
                onEcrire={(titre, fiches) => setGroupe({ titre, fiches })}
                motif={({ c, motif }) => {
                  if (!motif) return null
                  const b = MOTIF_BADGE[motif]
                  const r = prochainRappel.get(c.name)
                  const st = s.stages[clamp(c.stageIdx, s.stages.length)]
                  // « Rappel » couvre l'échu ET celui de ce soir. Un rappel
                  // de 17 h vu à 9 h n'est pas « échu » : la colonne Rappel
                  // de la même ligne le dit à l'heure, pas « en retard ».
                  // Le badge dit donc l'heure tant qu'elle n'est pas passée
                  // — même horloge que la colonne et que la file.
                  const du = r ? new Date(r.dueAt.replace(' ', 'T')) : null
                  const echu = !!du && du.getTime() < horloge
                  const label = motif === 'rappel' && du && !echu
                    ? `Rappel ${du.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })}`
                    : b.label
                  const aide = motif === 'nouveau' && estReactive(c, horloge) ? `🙋 Intéressé(e) — ${c.reactiveMotif || 'newsletter'}, ${ilYa(quandMs(c.reactiveAt), horloge)}. Un appel consigné, une note ou un e-mail le fait sortir d'ici.`
                    : motif === 'nouveau' ? `Nouveau lead à appeler — ${origineLead(c)}, arrivé ${ilYa(arriveeLead(c), horloge)}. Un appel consigné, une note, un e-mail ou un rappel le fait sortir d'ici.`
                    : motif === 'sms' ? `Il a répondu par SMS : « ${c.smsNonLu?.texte ?? ''} »${(c.smsNonLu?.n ?? 0) > 1 ? ` (${c.smsNonLu!.n} SMS non lus)` : ''}. Ouvrir sa fiche le marque comme lu ; répondez sous la bulle, onglet Fil.`
                    : motif === 'revenu' ? `Son e-mail est revenu${c.premierMail?.revenuAt ? ` le ${jjmm(c.premierMail.revenuAt)}` : ''} : l'adresse ${c.email} a été refusée${c.premierMail?.motif ? ` (« ${c.premierMail.motif} »)` : ''}. Corrigez-la dans l'onglet Profil, puis renvoyez l'e-mail (Fil → ↻).`
                    : motif === 'sms_ko' ? `Son dernier SMS n'est jamais arrivé sur son téléphone (${libelleSmsStatut(c.smsNonDelivre?.statut ?? '')}${c.smsNonDelivre?.to ? `, ${c.smsNonDelivre.to}` : ''}) : le numéro est sans doute faux. Il sort d'ici par un appel consigné, une note, un numéro corrigé ou un SMS suivant reçu.`
                    : motif === 'rien_recu' ? `Il n'a jamais reçu le premier e-mail${importeEnSilence(c) ? ' — importé de Facebook en silence, sans accusé' : ''}${c.premierMail?.statut === 'echec' ? ` — l'envoi a échoué : ${c.premierMail.motif ?? ''}` : ''}. Il sort d'ici dès qu'un e-mail lui part (bandeau rouge → « Envoyer », ou depuis sa fiche).`
                    : motif === 'rappel' && r ? `Rappel ${echu ? 'échu' : 'du jour'} : ${r.reason} · ${dueLabel(r.dueAt)}.`
                    : motif === 'bloque' ? `En attente à l'étape bloquante « ${st?.name ?? ''} » : elle ne se valide pas tant que ce qu'elle attend n'est pas là.`
                    : "Pas d'adresse e-mail : aucun message d'étape ne peut partir. Renseignez-la dans l'onglet Profil de la fiche."
                  return <span title={aide} style={{ ...BADGE_LIGNE, background: b.bg, color: b.fg }}>{label}</span>
                }}
                quest={(c) => {
                  const f = formulaireBadge(c)
                  if (!f) return null
                  return f.etat === 'nouveau' ? <span title={f.titre} style={{ ...BADGE_LIGNE, background: '#1A6629', color: '#fff' }}>📝 Nouveau</span>
                    : f.etat === 'rempli' ? <span title={f.titre} style={{ ...BADGE_LIGNE, background: '#E7F2EA', color: '#1A6629' }}>✓ Rempli</span>
                    : f.etat === 'partiel' ? <span title={f.titre} style={{ ...BADGE_LIGNE, background: '#FBF1DE', color: '#8A5A12' }}>✓ {f.fait}/{f.total}</span>
                    : <span title={f.titre} style={{ ...BADGE_LIGNE, background: '#fff', color: '#9B2C2C', border: '1px solid #E5C9C9' }}>✗ Pas rempli</span>
                }}
                fresh={(c) => <FreshBadge c={c} now={horloge} />}
                mail={(c) => <PremierMailBadge c={c} />}
                estNouveau={(c) => estNouveauDossier(c, horloge)}
                smsNonLu={(c) => !c.closed && (c.smsNonLu?.n ?? 0) > 0}
                formulaireNouveau={(c) => formulaireBadge(c)?.etat === 'nouveau'}
                rappel={(c) => prochainRappel.get(c.name)}
                // Un nouveau lead n'a encore rien vécu : on dit d'où il vient
                // et depuis quand il attend son premier appel. Un dossier
                // arrêté dit pourquoi. Sinon, le lieu tel qu'il a été saisi.
                sousTitre={({ c, motif }) => motif === 'nouveau' && estReactive(c, horloge)
                  ? `🙋 ${c.reactiveMotif || 'Newsletter'} · ${ilYa(quandMs(c.reactiveAt), horloge)}`
                  : motif === 'nouveau'
                  ? `${origineLead(c)} · arrivé ${ilYa(arriveeLead(c), horloge)}`
                  : motif === 'sms' && c.smsNonLu ? `« ${c.smsNonLu.texte} » · ${ilYa(quandMs(c.smsNonLu.at) || horloge, horloge)}`
                  : c.closed ? ouLigne(c, s.stages) : (c.zone || 'En attente')} />
            </div>
          )}
          {/* ---- PAR LOCALISATION ---- */}
          {s.view === 'locations' && (
            <div style={{ animation: 'crmUp .3s ease' }}>
              <VuesLieux vue="locations" onVue={(v) => set({ view: v, openIdx: null, openCand: null })} />
              <div style={{ marginBottom: 20 }}>
                <p style={eyebrow}>Répartition géographique</p>
                <h1 style={h1}>Carte des emplacements</h1>
              </div>
              {(() => {
                // UNE seule liste de candidats dans le CRM, le Parcours
                // (décision client, oct. 2026, proposition A) : l'ancien
                // tableau qui les listait une seconde fois a été retiré. Ici,
                // la carte seule. Un emplacement attribué est archivé pour les
                // propositions mais reste sur la carte (★ son candidat retenu).
                // Mêmes lieux, même clé (`lieuDe`) et même « en cours » que le
                // Parcours : les deux écrans disent les mêmes nombres.
                const enCours = s.candidates.map((c, i) => ({ c, i })).filter(({ c }) => !c.closed && !c.autoArchived && estVivant(c, prochainRappel.has(c.name)))
                const lieux: Lieu[] = s.opportunities.filter((o) => !o.archived || o.assignedCandidateId).map((o) => ({
                  id: o.id, name: oppName(o), lat: o.lat, lng: o.lng,
                  list: enCours.filter(({ c }) => lieuDe(c).k === `o:${o.id}`),
                }))
                if (!lieux.length) return <div style={{ fontSize: '13.5px', color: '#B8B2A8', padding: '8px 2px' }}>Aucun emplacement. Ajoutez-en dans « Gérer les emplacements ».</div>
                return <VueCarte lieux={lieux} phases={phases}
                  onLocaliser={async () => { const r = await geocodeOpportunities(); if (r?.trouves.length) set({ opportunities: await listOpportunities() }); return r }}
                  onVoir={(l) => { setPortee('vivants'); setCherche(''); setLieuFiltre(`o:${l.id}`); set({ view: 'parcours', openIdx: null, openCand: null }) }} />
              })()}
            </div>
          )}
          {s.view === 'emplacements' && <VuesLieux vue="emplacements" onVue={(v) => set({ view: v, openIdx: null, openCand: null })} />}
          {s.view === 'emplacements' && <Emplacements onOpenImplantation={(implId) => setImplAssistant({ implId })} onAssistant={(oppId) => setImplAssistant({ oppId })}
            candidates={s.candidates} oppDe={oppDe} nEtapes={s.stages.length} phases={phases} onFlash={showFlash}
            onEditeurNl={(id) => { setNlOuvrir(id); aller('newsletters') }} smsPret={!!settings?.smsConfigured} moi={user?.name ?? ''} editer={emplEditer} nouveau={emplNouveau} depuisReseau={emplDepuisReseau} onEditerLu={() => { setEmplEditer(null); setEmplNouveau(null); setEmplDepuisReseau(false) }} />}

          {s.view === 'documents' && <Documents candidates={s.candidates} stages={s.stages} user={user?.name ?? ''} onReglages={(t) => allerReglages(t)} onConditions={allerConditions} onFiche={completerFiche} onEmplacement={allerEmplacement} />}

          {s.view === 'rendezvous' && (
            <Appointments
              onReglages={() => allerReglages('google')}
              candidates={s.candidates} stages={s.stages} smsPret={!!settings?.smsConfigured}
              onFlash={showFlash}
            />
          )}

          {s.view === 'messagerie' && <Messagerie candidates={s.candidates} user={user?.name ?? ''} onReglages={() => allerReglages('email')} initialProspect={msgFocus} onUnread={(n) => { setUnread(n); prevUnread.current = n }} />}

          {/* Leads Facebook / Instagram. La connexion reste dans Paramètres →
              Intégrations ; un clic sur un lead ouvre SA fiche, la seule
              surface d'action (ouvrirParcours). */}
          {s.view === 'leads' && settings && (
            <Leads settings={settings} onSettings={setSettings} onglet={leadsOnglet} onOnglet={setLeadsOnglet}
              candidates={s.candidates}
              lieux={lieuxActifs}
              version={journalTick}
              onFormulaire={ouvrirFormulaireLead}
              onOuvrirFiche={(email) => { void ouvrirFicheParEmail(email) }}
              onReglages={(t) => allerReglages(t)}
              onFichesChangees={rafraichirATraiter}
              tri={{
                N: s.stages.length,
                lieuLabel: (c) => (lieuDe(c).k === SANS_LIEU ? 'Sans lieu' : lieuDe(c).label),
                onOuvrir: (i) => ouvrirParcours(i),
                onFormule: (fiches, f) => {
                  const n = poserFormule(fiches, f, ' Tri des réponses (écran Leads).')
                  showFlash(true, n ? `Formule ${f} posée sur ${n} fiche${n > 1 ? 's' : ''}.` : `Ces fiches portaient déjà la formule ${f}.`)
                },
                onStatut: garderGroupe,
                onEcrire: (fiches) => setGroupe({ titre: 'la sélection', fiches }),
              }} />
          )}


          {implAssistant && <Implantations key={(implAssistant.implId ?? '') + ':' + (implAssistant.oppId ?? '')} isAdmin={user?.role === 'admin'} candidates={s.candidates} stages={s.stages.map((st) => st.name)} userName={user?.name || ''} assistant={implAssistant} onCloseAssistant={() => setImplAssistant(null)} />}

          {s.view === 'analyse' && settings && (
            <Indicateurs candidates={s.candidates} stages={s.stages} campaigns={campaigns} ready={loaded.current} onOpenCandidate={(idx) => ouvrirParcours(idx)}>
              <div style={{ marginTop: 28 }}><Analytics candidates={s.candidates} stages={s.stages} settings={settings} onSettings={setSettings} campaigns={campaigns} lieux={s.opportunities.map((o) => ({ id: o.id, label: oppName(o) }))} /></div>
            </Indicateurs>
          )}

          {s.view === 'settings' && (
            <div style={{ animation: 'crmUp .3s ease' }}>
              <h1 style={{ ...h1, marginBottom: 14 }}>Paramètres</h1>
              {/* Recherche d'un réglage + état de la configuration : les deux
                  questions qui portent sur l'ensemble des onglets, donc au-dessus. */}
              {settings && (
                <SettingsGuide settings={settings} stages={s.stages} onGo={(t, sous) => {
                  // Formulaires Meta, journal et import des leads vivent dans
                  // l'écran Leads, plus dans les Paramètres.
                  if (t === 'leads') { allerLeads(); return }
                  allerReglages(t, sous ?? '')
                }} />
              )}
              {/* Les Paramètres en cinq familles (parametres.ts, maquette A) : sous-menu à gauche, la rubrique à droite. */}
              <div className="crm-param">
              <nav className="crm-param-nav" aria-label="Rubriques des paramètres">
                {/* Familles dépliables, sous-menus sous la rubrique (client, 6 nov. 2026 : « élargir et reconstruire le menu
                    Paramètres avec des sous-menus »). Une famille se replie (choix du poste) ; celle de la rubrique affichée reste ouverte. */}
                {famillesVisibles(user?.role === 'admin', sfActif).map((f) => {
                  const items = f.items
                  const active = items.some((it) => it.k === settingsTab)
                  const ouverte = active || !paramReplies.includes(f.titre)
                  return (
                    <div key={f.titre} className="crm-param-fam">
                      <button type="button" className="crm-param-famt" aria-expanded={ouverte} onClick={() => { if (!active) basculerFamille(f.titre) }}
                        title={active ? undefined : ouverte ? 'Replier' : 'Déplier'}>
                        <span>{f.titre}</span>{!active && <span aria-hidden className="crm-param-chev">{ouverte ? '▾' : '▸'}</span>}
                      </button>
                      {ouverte && items.map((it) => {
                        const on = settingsTab === it.k
                        const sousActif = sousCourant(it.k)
                        const pastille = it.k === 'registre' ? legalRenouveler : it.k === 'countdown' ? cdnRetard : 0
                        const aRegler = aReglerParam.get(it.k)
                        const choisirSous = (k: string) => {
                          if (it.k === 'parcours') setParcoursOnglet(k as OngletParcours)
                          if (SOUS_PAR_ANCRE.has(it.k)) setReglagesAncre({ tab: it.k, a: k })
                          if (it.k === 'registre') setRegistreOnglet(k as OngletRegistre)
                          if (it.k === 'referentiel') setRefPartie(k as 'pnl' | 'financement' | 'catalogue' | 'references')
                          if (it.k === 'countdown') setCdnSel(k === 'modele' ? 0 : (cdnSel === 0 ? null : cdnSel))
                        }
                        return (
                          <div key={it.k}>
                            <button type="button" title={it.tip} aria-current={on && !it.sous ? 'page' : undefined}
                              className={'crm-param-it' + (on ? ' on' : '')}
                              onClick={() => { setSettingsTab(it.k); window.scrollTo({ top: 0 }) }}>
                              <span>{it.label}</span>
                              {pastille > 0 && <span className="crm-param-n">{pastille}</span>}
                              {aRegler && !pastille && <span className="crm-param-dot" title={`À régler : ${aRegler}`} />}
                              {it.sous && <span aria-hidden className="crm-param-chev">{on ? '▾' : '▸'}</span>}
                            </button>
                            {on && it.sous && (
                              <div className="crm-param-sous">
                                {it.sous.map((x) => (
                                  <button key={x.k} type="button" title={x.tip} aria-current={sousActif === x.k ? 'page' : undefined}
                                    className={'crm-param-sit' + (sousActif === x.k ? ' on' : '')} onClick={() => { choisirSous(x.k); window.scrollTo({ top: 0 }) }}>
                                    {x.label}
                                  </button>
                                ))}
                              </div>
                            )}
                          </div>
                        )
                      })}
                    </div>
                  )
                })}
              </nav>
              {/* Tablette et téléphone : une liste des rubriques (par famille) et la ligne de ses sous-menus. */}
              <div className="crm-param-mob">
                <select aria-label="Rubrique des paramètres" value={settingsTab} onChange={(e) => { setSettingsTab(e.target.value as Rubrique); window.scrollTo({ top: 0 }) }}>
                  {famillesVisibles(user?.role === 'admin', sfActif).map((f) => {
                    const items = f.items
                    return items.length ? <optgroup key={f.titre} label={f.titre}>{items.map((it) => <option key={it.k} value={it.k}>{it.label}</option>)}</optgroup> : null
                  })}
                </select>
                {(() => {
                  const it = famillesVisibles(user?.role === 'admin', sfActif).flatMap((f) => f.items).find((x) => x.k === settingsTab)
                  if (!it?.sous) return null
                  const sk = sousCourant(it.k)
                  return (
                    <div className="crm-param-sous">
                      {it.sous.map((x) => (
                        <button key={x.k} type="button" className={'crm-param-sit' + (sk === x.k ? ' on' : '')} aria-current={sk === x.k ? 'page' : undefined}
                          ref={(el) => { if (el && sk === x.k && el.offsetParent) el.scrollIntoView({ block: 'nearest', inline: 'nearest' }) }}
                          onClick={() => allerReglages(it.k, x.k)}>{x.label}</button>
                      ))}
                    </div>
                  )
                })()}
              </div>
              <div className="crm-param-corps">
                {(() => {
                  const r = RUBRIQUES.find((x) => x.k === settingsTab)
                  if (!r) return null
                  const sk = sousCourant(r.k)
                  const sous = r.sous?.find((x) => x.k === sk)
                  return (
                    <div style={{ marginBottom: 16 }}>
                      <div style={{ fontSize: '12px', color: '#7A736A' }}>{r.famille} ›{sous ? ` ${r.label} ›` : ''}</div>
                      <h2 title={r.tip} style={{ fontSize: '22px', fontWeight: 400, letterSpacing: '-.01em', margin: '2px 0 0' }}>{sous ? sous.label : r.label}</h2>
                    </div>
                  )
                })()}

              {settingsTab === 'parcours' && parcoursOnglet === 'etapes' ? (
                <div>
                  <PhasesBlock stages={s.stages} settings={settings} onSaved={setSettings} />
                  {/* Qui fait quoi : la répartition des étapes entre consultants,
                      lisible d'un coup d'œil (réglée dans chaque étape). */}
                  {(() => {
                    const parMembre = equipe.map((m) => ({ m, etapes: s.stages.map((st, i) => ({ st, i })).filter(({ st }) => (st.ownerIds ?? []).includes(m.id)) })).filter((x) => x.etapes.length)
                    const sans = s.stages.map((st, i) => ({ st, i })).filter(({ st }) => !(st.ownerIds ?? []).some((id) => equipe.some((m) => m.id === id)))
                    const puce = (i: number, nom: string) => (
                      <button key={i} type="button" onClick={() => set({ openIdx: i })} title="Ouvrir l'étape"
                        style={{ display: 'inline-flex', alignItems: 'center', gap: 6, border: '1px solid transparent', background: '#EDE7DE', borderRadius: 8, padding: '4px 10px', fontSize: '12px', color: '#1C1A17', cursor: 'pointer', fontFamily: 'inherit' }}>
                        <span style={{ fontWeight: 400, color: '#7A736A', fontVariantNumeric: 'tabular-nums' }}>{i + 1}</span>{nom}
                      </button>
                    )
                    return (
                      <div style={{ background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: '16px 18px', marginBottom: 14 }}>
                        <div style={{ fontSize: '14.5px', fontWeight: 400, marginBottom: 12 }} title="Chaque étape se confie à un ou plusieurs consultants : engrenage de l'étape → « Qui s'en occupe ».">👤 Qui fait quoi</div>
                        {parMembre.map(({ m, etapes }) => (
                          <div key={m.id} className="crm-qfq-ligne" style={{ display: 'flex', alignItems: 'flex-start', gap: 12, padding: '8px 0', borderTop: '1px solid rgba(34,34,34,.07)' }}>
                            <span className="crm-qfq-nom" style={{ flex: '0 0 auto', width: 170, fontSize: '13px', fontWeight: 400, paddingTop: 4, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', color: m.active ? '#1C1A17' : '#7A736A' }}>{m.name}{m.active ? '' : ' (inactif)'}</span>
                            <span style={{ flex: '0 0 auto', width: 64, fontSize: '11.5px', color: '#7A736A', paddingTop: 5 }}>{etapes.length} étape{etapes.length > 1 ? 's' : ''}</span>
                            <div className="crm-qfq-puces" style={{ flex: 1, minWidth: 0, display: 'flex', flexWrap: 'wrap', gap: 6 }}>{etapes.map(({ st, i }) => puce(i, st.name))}</div>
                          </div>
                        ))}
                        {sans.length > 0 && (
                          <div className="crm-qfq-ligne" style={{ display: 'flex', alignItems: 'flex-start', gap: 12, padding: '8px 0', borderTop: '1px solid rgba(34,34,34,.07)' }}>
                            <span className="crm-qfq-nom" style={{ flex: '0 0 auto', width: 170, fontSize: '13px', fontWeight: 400, paddingTop: 4, color: '#8A6215' }}>Personne de désigné</span>
                            <span style={{ flex: '0 0 auto', width: 64, fontSize: '11.5px', color: '#7A736A', paddingTop: 5 }}>{sans.length} étape{sans.length > 1 ? 's' : ''}</span>
                            <div className="crm-qfq-puces" style={{ flex: 1, minWidth: 0, display: 'flex', flexWrap: 'wrap', gap: 6 }}>{sans.map(({ st, i }) => puce(i, st.name))}</div>
                          </div>
                        )}
                      </div>
                    )
                  })()}
                  <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
                    {s.stages.map((stg, i) => (
                      /* L'étape de bascule contact → candidat se repère à sa
                         teinte abricot : dans une liste de quatorze étapes, le
                         point de passage doit se trouver sans rien lire. Aucun
                         texte ajouté — le réglage reste dans l'engrenage. */
                      <div key={i} className="crm-card" style={{ position: 'relative', display: 'flex', alignItems: 'center', gap: 18, background: stg.isBascule ? '#FDFAF6' : '#fff', border: '1px solid ' + (stg.isBascule ? 'rgba(227,138,60,.34)' : 'rgba(34,34,34,.1)'), borderRadius: 12, padding: '18px 20px', boxShadow: 'none', transition: 'border-color .2s,box-shadow .25s' }}>
                        {(s.openIdx === i || stg.isBascule) && <span style={{ position: 'absolute', left: 0, top: 14, bottom: 14, width: 3, borderRadius: '0 3px 3px 0', background: s.openIdx === i ? ACCENT : APRICOT }} />}
                        <div title={stg.isBascule ? 'Le contact devient candidat en validant cette étape' : undefined}
                          style={{ width: 40, height: 40, borderRadius: '50%', display: 'flex', alignItems: 'center', justifyContent: 'center', fontWeight: 400, fontSize: '15px', flex: '0 0 auto', letterSpacing: '-.01em', background: s.openIdx === i ? ACCENT : stg.isBascule ? APRICOT : '#1C1A17', color: '#FFFFFF' }}>{i + 1}</div>
                        <div style={{ flex: 1, minWidth: 0 }}>
                          <div style={{ fontSize: '15.5px', fontWeight: 400, letterSpacing: '-.01em' }}>{stg.name}</div>
                          <div style={{ display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: 8, marginTop: 10 }}>
                            <span style={{ display: 'inline-flex', alignItems: 'center', gap: 7, maxWidth: 340, background: '#FBF9F5', border: '1px solid rgba(34,34,34,.08)', borderRadius: 8, padding: '5px 11px', fontSize: '12px', color: '#5C5852', minWidth: 0 }}>
                              <MailSm /><span style={{ overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{stg.subject}</span>
                            </span>
                            <span style={stg.docs.length === 0 ? { display: 'inline-flex', alignItems: 'center', gap: 7, borderRadius: 8, padding: '5px 11px', fontSize: '12px', color: '#B8B2A8' } : { display: 'inline-flex', alignItems: 'center', gap: 7, background: '#F7EFE6', border: '1px solid rgba(107,68,32,.14)', borderRadius: 8, padding: '5px 11px', fontSize: '12px', fontWeight: 400, color: '#6b4420' }}>
                              <FileSm />{docLabel(stg.docs.length)}
                            </span>
                            {stg.blocking
                              ? <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, background: '#F9EEF0', border: '1px solid rgba(141,29,44,.16)', borderRadius: 8, padding: '5px 11px', fontSize: '12px', fontWeight: 400, color: ACCENT }}><LockSm />Bloquant</span>
                              : <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, borderRadius: 8, padding: '5px 4px', fontSize: '12px', color: '#B8B2A8' }}>Non bloquant</span>}
                            {/* Sur téléphone, la colonne « qui » passe ici. */}
                            <span className="crm-etape-qui-m" style={{ fontSize: '12px', color: quiEtape(i) ? '#5C5852' : '#B8B2A8' }}>👤 {quiEtape(i) || 'Personne'}</span>
                          </div>
                        </div>
                        {/* Qui s'en occupe — colonne de largeur fixe (règle d'interface). */}
                        <div className="crm-etape-qui" title={quiEtape(i) ? `S'en occupe : ${quiEtape(i)}` : "Personne de désigné — engrenage → « Qui s'en occupe »"}
                          style={{ flex: '0 0 auto', width: 170, fontSize: '12.5px', fontWeight: quiEtape(i) ? 400 : 400, color: quiEtape(i) ? '#1C1A17' : '#B8B2A8', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                          👤 {quiEtape(i) || 'Personne'}
                        </div>
                        <div style={{ display: 'flex', flexDirection: 'column', gap: 2, flex: '0 0 auto' }}>
                          <button onClick={() => moveStage(i, -1)} aria-label="Monter" style={arrowBtn(i === 0)}><ChevUp /></button>
                          <button onClick={() => moveStage(i, 1)} aria-label="Descendre" style={arrowBtn(i === N - 1)}><ChevDown /></button>
                        </div>
                        <button className="crm-gear" onClick={() => set({ openIdx: i })} aria-label="Configurer l'étape" style={{ width: 38, height: 38, flex: '0 0 auto', borderRadius: 10, border: '1px solid transparent', background: '#EDE7DE', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center', transition: 'all .2s' }}><Gear stroke="#5C5852" /></button>
                        {N > 1 && (
                          <button className="crm-trash" onClick={() => askDeleteStage(i)} aria-label="Supprimer cette étape"
                            title={deleteArm === i ? 'Cliquez à nouveau pour confirmer' : 'Supprimer cette étape'}
                            style={{ height: 38, minWidth: 38, flex: '0 0 auto', borderRadius: 10, border: '1px solid rgba(155,44,44,' + (deleteArm === i ? '.6' : '.2') + ')', background: deleteArm === i ? '#9B2C2C' : '#fff', color: deleteArm === i ? '#fff' : '#9B2C2C', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center', gap: 6, padding: deleteArm === i ? '0 12px' : 0, fontSize: '12px', fontWeight: 400, fontFamily: 'inherit', transition: 'all .2s' }}>
                            <Trash />{deleteArm === i ? 'Confirmer ?' : ''}
                          </button>
                        )}
                      </div>
                    ))}
                    <button className="crm-add" onClick={addStage} style={{ display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 8, border: '1px dashed rgba(34,34,34,.2)', background: '#FBF9F5', color: '#7A736A', borderRadius: 12, padding: 16, fontSize: '13.5px', fontWeight: 400, cursor: 'pointer', transition: 'all .2s' }}><Plus />Ajouter une étape</button>
                  </div>
                </div>
              ) : settingsTab === 'outils' ? (
                <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
                  {/* Correction appliquée côté serveur : on relit l'état, sinon les écrans afficheraient l'ancien partage. */}
                  {user?.role === 'admin' && <ReconcileBlock onFixed={() => { void getState().then(applyIfChanged) }} />}
                  {settings && <SettingsHub settings={settings} onSaved={setSettings} rubrique="outils" stageNames={s.stages.map((st) => st.name)} isAdmin={user?.role === 'admin'} />}
                </div>
              ) : settingsTab === 'referentiel' ? (
                <Implantations isAdmin={user?.role === 'admin'} candidates={s.candidates} stages={s.stages.map((st) => st.name)} userName={user?.name || ''} partie={refPartie} />
              ) : settingsTab === 'conditions' ? (
                <ConditionsContrat cible={conditionsCible} onEmplacement={(id) => allerEmplacement(id, null)} />
              ) : settingsTab === 'registre' ? (
                <VueMarque integre onCompte={setLegalRenouveler} onglet={registreOnglet} onOnglet={setRegistreOnglet}
                  templates={templates} templatesLus={templatesLus} onRelireModeles={relireTemplates} layout={withDocBreaks(settings?.docLayout, settings?.docBreakChapters, settings?.docBreakSubchapters)}
                  onOuvrir={(nom) => { const i = s.candidates.findIndex((c) => c.name === nom); if (i >= 0) ouvrirParcours(i); else showFlash(false, `« ${nom} » n’est plus dans les fiches.`) }}
                  onReglages={() => allerReglages('modeles')} onConditions={() => setSettingsTab('conditions')}
                  stages={s.stages} candidates={s.candidates} onModeles={() => { void listTemplates().then(setTemplates) }} />
              ) : settingsTab === 'countdown' && sfActif ? (
                carteSuivi('Countdown')
              ) : settingsTab === 'countdown' ? (
                <VueCountdown integre candidates={s.candidates} stages={s.stages} projetInitial={cdnSel} onProjet={setCdnSel} onRetard={setCdnRetard} onFlash={showFlash}
                  onOuvrirFiche={(nom) => { const i = s.candidates.findIndex((c) => c.name === nom); if (i >= 0) ouvrirParcours(i); else showFlash(false, `Aucune fiche « ${nom} ».`) }} />
              ) : settingsTab === 'consultants' ? (
                user?.role === 'admin' && settings
                  ? <Consultants settings={settings} user={user} />
                  : <p style={{ fontSize: '13.5px', color: '#7A736A' }}>Réservé aux administrateurs.</p>
              ) : (
                settings && <SettingsHub settings={settings} onSaved={setSettings} rubrique={settingsTab} sous={sousCourant(settingsTab)} onOuvrirSuivi={() => { void ouvrirSuivi(0) }} stageNames={s.stages.map((st) => st.name)} candidates={s.candidates} user={user?.name ?? ''} isAdmin={user?.role === 'admin'} onDocTemplatesChanged={() => { listTemplates().then(setTemplates) }} onVoirLeads={allerLeads}
                  onConditions={() => setSettingsTab('conditions')}
                  ancre={reglagesAncre.tab === settingsTab ? reglagesAncre.a : ''} onAncre={(a) => setReglagesAncre({ tab: settingsTab, a: a ?? '' })} />
              )}
              </div>
              </div>
            </div>
          )}
        </main>
        </div>
        </div>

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
                    borderBottom: '2px solid ' + (actif ? ACCENT : 'rgba(34,34,34,.1)'),
                  }}>
                    <div style={{ fontSize: '11.5px', fontWeight: 400, color: actif ? '#1C1A17' : '#B8B2A8', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{i + 1}. {t.t}</div>
                  </button>
                )
              })}
            </div>
            {stageTab === 0 && (<>
            <section style={{ marginBottom: 24 }}>
              <label style={drawerLabel}>Nom de l'étape</label>
              <input className="crm-in" value={cur.name} onChange={(e) => patchCur({ name: e.target.value })} style={{ ...drawerInput, fontSize: '15px', fontWeight: 400 }} />
            </section>
            {/* Qui fait cette étape : un ou plusieurs consultants (par id). Lu
                par la fiche du candidat et par « Qui fait quoi ». */}
            <section style={{ marginBottom: 24 }}>
              <label style={drawerLabel} title="Le ou les consultants qui font cette étape — affiché sur la fiche du candidat et dans « Qui fait quoi ». Re-cliquer retire.">Qui s'en occupe</label>
              {(() => {
                const ids = cur.ownerIds ?? []
                const proposes = equipe.filter((m) => m.active || ids.includes(m.id))
                if (!proposes.length) return <div style={{ fontSize: '12.5px', color: '#B8B2A8' }}>{equipe.length ? 'Aucun compte actif.' : 'Liste des consultants en cours de lecture…'} Les comptes se créent dans Paramètres → Consultants (administrateur).</div>
                return (
                  <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6 }}>
                    {proposes.map((m) => {
                      const on = ids.includes(m.id)
                      return (
                        <button key={m.id} type="button" aria-pressed={on}
                          onClick={() => patchCur((c) => ({ ownerIds: on ? (c.ownerIds ?? []).filter((x) => x !== m.id) : [...(c.ownerIds ?? []), m.id] }))}
                          style={{ border: '1px solid ' + (on ? ACCENT : 'transparent'), background: on ? ACCENT : '#EDE7DE', color: on ? '#fff' : '#5C5852', borderRadius: 8, padding: '6px 13px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>
                          {on ? '✓ ' : ''}{m.name}{m.active ? '' : ' (inactif)'}
                        </button>
                      )
                    })}
                  </div>
                )
              })()}
            </section>
            {/* Rétro-agenda : durée indicative de l'étape, reprise sur le parcours
                du candidat (« Semaine 2-3 », total du voyage). Vide = non annoncée. */}
            <section style={{ borderTop: '1px solid rgba(34,34,34,.08)', paddingTop: 24, marginBottom: 28 }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 14, background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: '16px 18px' }}>
                <span style={{ width: 38, height: 38, flex: '0 0 auto', borderRadius: 10, background: '#F3EFE7', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8a6d3b" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round"><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 3" /></svg>
                </span>
                <div style={{ flex: 1, minWidth: 0 }}>
                  <div style={{ fontSize: '13.5px', fontWeight: 400 }} title="Rétro-agenda affiché au candidat sur son parcours. Vide = rien d'annoncé.">Durée prévue de l'étape</div>
                </div>
                <input className="crm-in" type="number" min={1} max={365} placeholder="—"
                  value={cur.durationDays ?? ''}
                  onChange={(e) => { const v = parseInt(e.target.value, 10); patchCur({ durationDays: isFinite(v) && v > 0 ? Math.min(365, v) : null }) }}
                  style={{ ...drawerInput, width: 74, textAlign: 'center', flex: '0 0 auto' }} />
                <span style={{ fontSize: '12.5px', color: '#7A736A', flex: '0 0 auto' }}>jours</span>
              </div>
            </section>
            <section style={{ borderTop: '1px solid rgba(34,34,34,.08)', paddingTop: 24, marginBottom: 26 }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 14, background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: '16px 18px' }}>
                <span style={{ width: 38, height: 38, flex: '0 0 auto', borderRadius: 10, background: '#F9EEF0', display: 'flex', alignItems: 'center', justifyContent: 'center' }}><LockSm big /></span>
                <div style={{ flex: 1, minWidth: 0 }}><div style={{ fontSize: '14.5px', fontWeight: 400 }} title="Le candidat ne peut pas avancer tant que cette étape n'est pas validée.">Étape bloquante</div></div>
                <button onClick={() => patchCur((c) => ({ blocking: !c.blocking }))} aria-label="Basculer" style={{ width: 46, height: 27, flex: '0 0 auto', borderRadius: 999, border: 'none', cursor: 'pointer', background: cur.blocking ? ACCENT : '#E6E0D8', position: 'relative', transition: 'background .2s' }}><span style={{ position: 'absolute', top: 3, left: cur.blocking ? 22 : 3, width: 21, height: 21, borderRadius: '50%', background: '#fff', transition: 'left .2s' }} /></button>
              </div>
              {/* Rôle de l'étape dans le parcours. Ces trois réglages sont des
                  DRAPEAUX portés par l'étape : déplacer une étape emmène son
                  rôle avec elle, rien n'est indexé sur un numéro. */}
              <div style={{ marginTop: 12, background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: '6px 18px' }}>
                {([
                  { key: 'isBascule' as const, titre: 'Le contact devient candidat ici',
                    aide: "Valider cette étape compte la personne comme « candidat » (et non plus simple contact) dans l'Analyse. Une seule étape porte ce rôle — l'activer ailleurs la déplace." },
                  // « En attente du candidat » retiré : seule l'ancienne barre de
                  // parcours le dessinait, et elle n'est plus affichée nulle part.
                  // « Déclenche la notification dossier remis » a été retiré : le
                  // réglage promettait un envoi WhatsApp/SMS que rien n'exécutait.
                  // Les canaux de la halte « Envois » font ce travail, eux, pour de bon.
                ]).map(({ key, titre, aide }, k) => {
                  const on = !!cur[key]
                  return (
                    <div key={key} style={{ display: 'flex', alignItems: 'center', gap: 14, padding: '13px 0', borderTop: k === 0 ? undefined : '1px solid rgba(34,34,34,.07)' }}>
                      <div style={{ flex: 1, minWidth: 0 }}>
                        <div style={{ fontSize: '13.5px', fontWeight: 400 }} title={aide}>{titre}</div>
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
                        style={{ width: 46, height: 27, flex: '0 0 auto', borderRadius: 999, border: 'none', cursor: 'pointer', background: on ? ACCENT : '#E6E0D8', position: 'relative', transition: 'background .2s' }}>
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
                  return (
                    <label key={c.key} title={c.aide}
                      style={{ display: 'flex', gap: 11, alignItems: 'flex-start', cursor: 'pointer', background: on ? '#FBF9F5' : '#fff', border: '1px solid ' + (on ? 'rgba(141,29,44,.22)' : 'rgba(34,34,34,.12)'), borderRadius: 12, padding: '12px 14px' }}>
                      <input type="checkbox" checked={on} onChange={() => patchCur((x) => ({ [c.key]: c.key === 'notifyEmail' ? x.notifyEmail === false : !x[c.key] }) as Partial<Stage>)}
                        style={{ width: 16, height: 16, accentColor: ACCENT, marginTop: 2, flex: '0 0 auto' }} />
                      <span style={{ minWidth: 0 }}>
                        <span style={{ fontSize: '13.5px', fontWeight: 400 }}>{c.icone} {c.nom}</span>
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
                  <label style={drawerLabel}>Texte court — SMS</label>
                  <textarea className="crm-in" rows={3} value={cur.smsBody ?? ''} onChange={(e) => patchCur({ smsBody: e.target.value })}
                    placeholder="Bonjour {prenom}, votre dossier avance — nous revenons vers vous très vite."
                    style={{ ...drawerInput, fontSize: '13.5px', lineHeight: 1.55, resize: 'vertical' }} />
                  {/* Même calcul que la diffusion groupée et que les traductions :
                      un caractère hors GSM-7 (À, ç, ï, ’) fait passer la limite de 160 à 70. */}
                  {(() => {
                    const k = coutSms((cur.smsBody ?? '').trim())
                    return (
                      <div style={{ fontSize: '11px', color: k.parts > 1 ? '#8A6215' : '#B8B2A8', marginTop: 6 }}>
                        {(cur.smsBody ?? '').trim().length}/{k.limite} caractères{k.unicode ? ' (caractère hors alphabet SMS — À, ç, ï, ’… : 70 par SMS)' : ''}{k.parts > 1 ? ` — ${k.parts} SMS facturés` : ''}.
                      </div>
                    )
                  })()}
                  {(() => {
                    const fautes = [...varsUsed(cur.smsBody ?? '')].filter((k) => !STAGE_VARS.some((v) => v.key === k)).sort()
                    if (!fautes.length) return null
                    return (
                      <div style={{ fontSize: '12px', color: ACCENT, lineHeight: 1.55, background: '#FBF1F2', border: '1px solid rgba(141,29,44,.22)', borderRadius: 10, padding: '9px 12px', marginTop: 8 }}>
                        ⚠ {fautes.map((k) => `{${k}}`).join(' ')} : variable{fautes.length > 1 ? 's' : ''} inconnue{fautes.length > 1 ? 's' : ''}. Le message court ne partira pas tant qu'elle{fautes.length > 1 ? 's' : ''} y figure{fautes.length > 1 ? 'nt' : ''}.
                      </div>
                    )
                  })()}
                  {/* Versions NL / EN du SMS, comme pour l'e-mail : à relire ici.
                      Le nom de l'étape n'y figure que si le SMS le cite. */}
                  <TraductionsModele genre="sms"
                    intro="Néerlandais et anglais"
                    textes={[
                      { label: 'Message court (SMS)', fr: (cur.smsBody ?? '').trim(), lignes: 3, sms: true },
                      ...(varsUsed(cur.smsBody ?? '').has('etape') ? [{ label: "Nom de l'étape ({etape})", fr: cur.name ?? '' }] : []),
                    ]} />
                </div>
              )}
            </section>
            <section style={{ marginBottom: 28 }}>
              <SectionHead icon={<><rect x="3" y="5" width="18" height="14" rx="2" /><path d="m3 7 9 6 9-6" /></>}>Modèle d'e-mail</SectionHead>
              {/* L'étape 1 part TOUTE SEULE à chaque nouvelle demande : personne
                  ne relit l'accusé avant qu'il parte. On le montre tel quel. */}
              {s.openIdx === 0 && (
                <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', background: '#EDE7DE', border: '1px solid rgba(107,68,32,.18)', borderRadius: 10, padding: '10px 13px', marginBottom: 14 }}>
                  <span style={{ flex: '1 1 260px', fontSize: '12.5px', color: '#6b4420', lineHeight: 1.5 }}>
                    {settings?.leadAccuseAuto ? <>Part <b>tout seul</b> à chaque nouvelle demande (page franchise, Facebook / Instagram).</> : <>Part depuis ✦ Nouveaux → « Envoyer aux N — aperçu d'abord » : plus rien ne part tout seul.</>}
                  </span>
                  <button onClick={() => setApercuAccuseOuvert(true)} title="Ce que reçoit le candidat, dans sa langue, annexes comprises"
                    style={{ flex: '0 0 auto', border: '1px solid ' + ACCENT, background: '#fff', color: ACCENT, borderRadius: 8, padding: '8px 16px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>
                    👁 Voir le premier e-mail
                  </button>
                </div>
              )}
              {/* Le modèle reste modifiable même canal décoché : il sert encore
                  au bouton « Renvoyer l'e-mail d'étape » de la fiche. On dit
                  simplement qu'il ne part plus tout seul. */}
              {cur.notifyEmail === false && (
                <div style={{ fontSize: '12.5px', color: '#5C5852', background: '#FBF9F5', border: '1px solid rgba(34,34,34,.1)', borderRadius: 10, padding: '10px 12px', marginBottom: 14, lineHeight: 1.5 }}>
                  Canal e-mail décoché : ce modèle <b>ne part plus automatiquement</b> à la validation.
                </div>
              )}
              <label style={{ display: 'block', fontSize: '12px', color: '#7A736A', marginBottom: 6 }}>Objet</label>
              <input className="crm-in" value={cur.subject} onChange={(e) => patchCur({ subject: e.target.value })} style={{ ...drawerInput, fontSize: '14px', fontWeight: 400, marginBottom: 14 }} />
              <label style={{ display: 'block', fontSize: '12px', color: '#7A736A', marginBottom: 6 }}>Corps du message</label>
              <textarea className="crm-in" rows={8} value={cur.body} onChange={(e) => patchCur({ body: e.target.value })} style={{ ...drawerInput, fontSize: '13.5px', lineHeight: 1.6, color: '#5C5852', resize: 'vertical' }} />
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
                <div style={{ fontSize: '11px', color: '#B8B2A8', marginBottom: 6 }}>Variables disponibles</div>
                <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6 }}>
                  {STAGE_VARS.map((v) => (
                    <button key={v.key} type="button" title={v.desc}
                      onClick={() => patchCur((c) => ({ body: (c.body ?? '') + `{${v.key}}` }))}
                      style={{ fontSize: '11px', background: '#EDE7DE', color: '#6b4420', border: '1px solid rgba(107,68,32,.15)', borderRadius: 8, padding: '3px 8px', cursor: 'pointer', fontFamily: 'ui-monospace,Menlo,monospace' }}>{`{${v.key}}`}</button>
                  ))}
                </div>
                {/* Versions NL / EN du modèle, à relire. Le français reste la
                    seule source ; la traduction suit le texte ENREGISTRÉ —
                    tel que l'envoi le traduit (sans blancs autour), sinon le
                    bloc et l'envoi ne liraient pas la même traduction. */}
                <TraductionsModele textes={[
                  { label: "Nom de l'étape ({etape})", fr: cur.name ?? '' },
                  { label: 'Objet', fr: (cur.subject ?? '').trim() },
                  { label: 'Corps du message', fr: (cur.body ?? '').trim(), lignes: 8 },
                ]} />
                {/* Deux liens, deux cases, une seule question : qu'est-ce que
                    le message emporte ? Les explications longues (jeton, durée,
                    emplacement de la variable) vivaient ici et noyaient le
                    choix — elles sont passées en info-bulle. */}
                <div style={{ marginTop: 14 }}>
                  {/* Ces deux cases sont la SEULE façon d'ajouter un lien
                      automatiquement. Rien d'autre ne s'invite dans l'e-mail
                      (dit dans l'info-bulle du titre). */}
                  <div style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400, marginBottom: 8 }}
                    title="Le seul lien ajouté automatiquement. Tout le reste doit être écrit dans le modèle ({formulaire}…).">Liens joints au message</div>
                  <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
                    <label title="Le lien mène à la page publique du questionnaire : ni compte ni mot de passe. Placez {formulaire} dans le corps pour choisir son emplacement, sinon il est ajouté en pied de message. Sans effet si l'étape ne porte pas de questionnaire (halte 3)."
                      style={{ display: 'flex', alignItems: 'flex-start', gap: 9, background: '#FBF9F5', border: '1px solid rgba(34,34,34,.09)', borderRadius: 10, padding: '11px 13px', cursor: 'pointer' }}>
                      <input type="checkbox" checked={cur.formButton !== false} onChange={(e) => patchCur({ formButton: e.target.checked })} style={{ marginTop: 2, accentColor: ACCENT }} />
                      <span style={{ fontSize: '12.5px', color: '#5C5852', lineHeight: 1.5 }}>
                        <b>Lien vers le questionnaire</b>
                      </span>
                    </label>
                  </div>
                </div>
                {/* Pièces jointes : trois sources se cumulaient sans que rien
                    ne les commande ni ne les montre. Même règle que les liens
                    — ce qui part est coché ici, et nulle part ailleurs. */}
                <div style={{ marginTop: 14 }}>
                  <div style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400, marginBottom: 8 }}
                    title="Trois sources se cumulent. L'aperçu de l'e-mail liste celles qui partiront vraiment, avec leur poids.">Pièces jointes</div>
                  <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
                    {([
                      ['attachCandidateDocs', 'Documents du candidat', "ceux générés pour lui et rangés sur cette étape — DIP, contrat, convention…"],
                      ['attachStageFiles', "Annexes de l'étape", 'les fichiers téléversés sur cette étape, les mêmes pour tout le monde.'],
                      ['attachNextPrep', "Préparation de l'étape suivante", "les annexes de l'étape d'après, pour qu'il arrive préparé."],
                    ] as const).map(([cle, titre, aide]) => (
                      <label key={cle} title={aide}
                        style={{ display: 'flex', alignItems: 'flex-start', gap: 9, background: '#FBF9F5', border: '1px solid rgba(34,34,34,.09)', borderRadius: 10, padding: '11px 13px', cursor: 'pointer' }}>
                        <input type="checkbox" checked={cur[cle] !== false} onChange={(e) => patchCur({ [cle]: e.target.checked })} style={{ marginTop: 2, accentColor: ACCENT }} />
                        <span style={{ fontSize: '12.5px', color: '#5C5852', lineHeight: 1.5 }}>
                          <b>{titre}</b>
                        </span>
                      </label>
                    ))}
                  </div>
                </div>
              </div>
            </section>
            </>)}
            {stageTab === 2 && (<>
            <section style={{ marginBottom: 28, borderTop: '1px solid rgba(34,34,34,.08)', paddingTop: 24 }}>
              <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, marginBottom: 14 }}>
                <SectionHead icon={<><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><path d="M14 2v6h6" /></>} noMargin>Documents à fournir</SectionHead>
                <span style={{ fontSize: '11.5px', color: '#B8B2A8' }}>{docLabel(cur.docs.length)}</span>
              </div>
              <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
                {cur.docs.map((d, di) => (
                  <div key={di} style={{ display: 'flex', alignItems: 'center', gap: 12, background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: '11px 12px 11px 14px' }}>
                    <span style={{ width: 32, height: 32, flex: '0 0 auto', borderRadius: 8, background: '#EDE7DE', display: 'flex', alignItems: 'center', justifyContent: 'center' }}><FileSm stroke="#6b4420" big /></span>
                    <div style={{ flex: 1, minWidth: 0 }}>
                      <input className="crm-in" value={d.name} onChange={(e) => patchDocs((docs) => { docs[di] = { ...docs[di], name: e.target.value }; return docs })} style={{ width: '100%', boxSizing: 'border-box', border: '1px solid transparent', background: 'none', borderRadius: 7, fontSize: '14px', fontWeight: 400, color: '#1C1A17', outline: 'none', padding: '3px 6px', margin: '-3px -6px 3px', transition: 'border-color .2s,background .2s' }} />
                      {d.required
                        ? <button onClick={() => patchDocs((docs) => { docs[di] = { ...docs[di], required: false }; return docs })} style={{ display: 'inline-flex', alignItems: 'center', gap: 6, border: 'none', cursor: 'pointer', background: '#F9EEF0', color: ACCENT, borderRadius: 8, padding: '4px 10px', fontSize: '11.5px', fontWeight: 400 }}><span style={{ width: 6, height: 6, borderRadius: '50%', background: ACCENT }} />Obligatoire</button>
                        : <button onClick={() => patchDocs((docs) => { docs[di] = { ...docs[di], required: true }; return docs })} style={{ display: 'inline-flex', alignItems: 'center', gap: 6, border: '1px solid transparent', cursor: 'pointer', background: '#EDE7DE', color: '#7A736A', borderRadius: 8, padding: '3px 10px', fontSize: '11.5px', fontWeight: 400 }}><span style={{ width: 6, height: 6, borderRadius: '50%', border: '1.5px solid #B8B2A8' }} />Facultatif</button>}
                    </div>
                    <button className="crm-trash" onClick={() => patchDocs((docs) => { docs.splice(di, 1); return docs })} aria-label="Supprimer" style={{ width: 32, height: 32, flex: '0 0 auto', borderRadius: 8, border: 'none', background: '#FBF9F5', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center', transition: 'background .2s' }}><Trash /></button>
                  </div>
                ))}
                {cur.docs.length === 0 && <div style={{ textAlign: 'center', padding: 14, fontSize: '13px', color: '#B8B2A8', border: '1px dashed rgba(34,34,34,.14)', borderRadius: 12 }}>Aucun document requis à cette étape.</div>}
                <button className="crm-add" onClick={() => patchDocs((docs) => { docs.push({ name: 'Nouveau document', required: true }); return docs })} style={{ display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 8, border: '1px dashed rgba(34,34,34,.2)', background: '#FBF9F5', color: '#7A736A', borderRadius: 12, padding: 12, fontSize: '13px', fontWeight: 400, cursor: 'pointer', transition: 'all .2s' }}><Plus />Ajouter un document</button>
              </div>
            </section>
            <StageAnnexes stageIdx={s.openIdx!} files={stageFiles.filter((f) => f.stageIdx === s.openIdx)} onChange={reloadStageFiles} />
            <StageModules stageIdx={s.openIdx!} modules={stageModules.filter((m) => m.stageIdx === s.openIdx)} onChange={reloadStageModules} />
            </>)}
            {stageTab === 3 && (<>
            <section style={{ borderTop: '1px solid rgba(34,34,34,.08)', paddingTop: 24, marginBottom: 28 }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 14, background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: '16px 18px', marginBottom: cur.needsAppointment ? 14 : 0 }}>
                <span style={{ width: 38, height: 38, flex: '0 0 auto', borderRadius: 10, background: '#EEF2FA', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#3F5B7A" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" /><path d="M16 2v4M8 2v4M3 10h18" /></svg>
                </span>
                <div style={{ flex: 1, minWidth: 0 }}><div style={{ fontSize: '14.5px', fontWeight: 400 }} title="Cette étape déclenche la prise d'un rendez-vous avec le prospect (entretien, visite…).">Nécessite un rendez-vous</div></div>
                <button onClick={() => patchCur((c) => ({ needsAppointment: !c.needsAppointment }))} aria-label="Basculer" style={{ width: 46, height: 27, flex: '0 0 auto', borderRadius: 999, border: 'none', cursor: 'pointer', background: cur.needsAppointment ? ACCENT : '#E6E0D8', position: 'relative', transition: 'background .2s' }}><span style={{ position: 'absolute', top: 3, left: cur.needsAppointment ? 22 : 3, width: 21, height: 21, borderRadius: '50%', background: '#fff', transition: 'left .2s' }} /></button>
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
                        style={{ flex: '0 0 auto', width: 44, borderRadius: 10, border: '1px solid rgba(34,34,34,.16)', background: '#EDE7DE', color: '#6b4420', fontSize: 20, fontWeight: 400, cursor: 'pointer' }}>+</button>
                    </div>
                    <datalist id="crm-lieux">{(settings?.apptLocations ?? []).map((l) => <option key={locationText(l)} value={locationText(l)} />)}</datalist>
                  </div>
                </div>
              )}
            </section>
            </>)}
            {stageTab === 4 && (() => {
              const cases = cur.jalons ?? []
              const majCases = (fn: (l: Jalon[]) => Jalon[]) => patchCur((c) => ({ jalons: fn((c.jalons ?? []).slice()) }))
              const nouvelleCle = () => {
                const prises = new Set(cases.map((x) => x.k))
                for (let n = cases.length + 1; ; n++) { const k = 'c' + n; if (!prises.has(k)) return k }
              }
              const prev = s.openIdx != null && s.openIdx > 0 ? s.stages[s.openIdx - 1]?.name ?? '' : ''
              return (<>
                <section style={{ marginBottom: 26 }}>
                  <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, marginBottom: 12 }}
                    title="Ce qu'il faut avoir fait à cette étape — affiché sur la fiche du candidat, dans « À cocher ». Les cases auto se cochent toutes seules (e-mail parti, rendez-vous posé, questionnaire rempli…) ; les autres se cochent à la main, avec la date et le nom. Une case requise grise « Valider l'étape » tant qu'elle ne l'est pas.">
                    <SectionHead icon={<><path d="M9 11l3 3L22 4" /><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11" /></>} noMargin>Cases à cocher sur la fiche</SectionHead>
                    <span style={{ fontSize: '11.5px', color: '#B8B2A8' }}>{cases.length ? `${cases.length} case${cases.length > 1 ? 's' : ''}` : 'aucune'}</span>
                  </div>
                  <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
                    {cases.map((x, n) => (
                      <div key={x.k} style={{ display: 'flex', alignItems: 'center', gap: 8, background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: '9px 10px', flexWrap: 'wrap' }}>
                        <input className="crm-in" value={x.label} onChange={(e) => majCases((l) => { l[n] = { ...l[n], label: e.target.value }; return l })}
                          style={{ flex: '1 1 200px', minWidth: 0, boxSizing: 'border-box', border: '1px solid rgba(34,34,34,.12)', background: '#FBF9F5', borderRadius: 8, fontSize: '13px', fontWeight: 400, color: '#1C1A17', outline: 'none', padding: '7px 9px', fontFamily: 'inherit' }} />
                        <select className="crm-in" value={x.type} onChange={(e) => majCases((l) => { l[n] = { ...l[n], type: e.target.value as Jalon['type'] }; return l })}
                          title={JALON_TYPES.find((y) => y.type === x.type)?.aide}
                          style={{ flex: '0 0 212px', width: 212, boxSizing: 'border-box', border: '1px solid rgba(34,34,34,.12)', background: '#fff', borderRadius: 8, fontSize: '12px', color: '#5C5852', padding: '7px 8px', fontFamily: 'inherit' }}>
                          {JALON_TYPES.map((y) => <option key={y.type} value={y.type}>{y.label}{y.auto ? ' (auto)' : ''}</option>)}
                        </select>
                        <button type="button" aria-pressed={!!x.requis} onClick={() => majCases((l) => { l[n] = { ...l[n], requis: !l[n].requis }; return l })}
                          title={x.requis ? 'Requise : « Valider l’étape » attend cette case' : 'Facultative : affichée, ne bloque pas'}
                          style={{ flex: '0 0 92px', width: 92, border: x.requis ? 'none' : '1px solid rgba(34,34,34,.14)', background: x.requis ? '#F9EEF0' : '#fff', color: x.requis ? ACCENT : '#7A736A', borderRadius: 8, padding: '5px 0', fontSize: '11.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>
                          {x.requis ? '● Requise' : '○ Facultative'}
                        </button>
                        <span style={{ flex: '0 0 auto', display: 'inline-flex', gap: 2 }}>
                          <button type="button" aria-label="Monter" disabled={n === 0} onClick={() => majCases((l) => { [l[n - 1], l[n]] = [l[n], l[n - 1]]; return l })} style={arrowBtn(n === 0)}><ChevUp /></button>
                          <button type="button" aria-label="Descendre" disabled={n === cases.length - 1} onClick={() => majCases((l) => { [l[n + 1], l[n]] = [l[n], l[n + 1]]; return l })} style={arrowBtn(n === cases.length - 1)}><ChevDown /></button>
                        </span>
                        <button type="button" className="crm-trash" aria-label="Retirer la case" onClick={() => majCases((l) => { l.splice(n, 1); return l })}
                          style={{ width: 30, height: 30, flex: '0 0 auto', borderRadius: 8, border: 'none', background: '#FBF9F5', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center' }}><Trash /></button>
                      </div>
                    ))}
                    {cases.length === 0 && <div style={{ textAlign: 'center', padding: 14, fontSize: '13px', color: '#B8B2A8', border: '1px dashed rgba(34,34,34,.14)', borderRadius: 12 }}>Aucune case pour cette étape.</div>}
                    <button className="crm-add" onClick={() => majCases((l) => { l.push({ k: nouvelleCle(), label: 'Nouvelle case', type: 'case', requis: false }); return l })}
                      style={{ display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 8, border: '1px dashed rgba(34,34,34,.2)', background: '#FBF9F5', color: '#7A736A', borderRadius: 12, padding: 12, fontSize: '13px', fontWeight: 400, cursor: 'pointer' }}><Plus />Ajouter une case</button>
                  </div>
                </section>
                <section style={{ borderTop: '1px solid rgba(34,34,34,.08)', paddingTop: 24, marginBottom: 28 }}>
                  <div style={{ display: 'flex', alignItems: 'center', gap: 12, background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: '16px 18px', flexWrap: 'wrap' }}>
                    <span style={{ width: 38, height: 38, flex: '0 0 auto', borderRadius: 10, background: '#FBF1DE', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 18 }}>⏳</span>
                    <div style={{ flex: '1 1 220px', minWidth: 0 }}>
                      <div style={{ fontSize: '13.5px', fontWeight: 400 }}
                        title={`Compté depuis la validation de ${cur.delaiDepuis != null && s.openIdx != null && cur.delaiDepuis < s.openIdx ? `« ${s.stages[cur.delaiDepuis]?.name ?? ''} »` : prev ? `« ${prev} »` : "l'arrivée du dossier"}. « Valider l'étape » reste grisé jusqu'à la date — ex. un mois entre la remise du DIP et la signature (délai légal). Vide = aucun.`}>Délai minimum avant de valider</div>
                    </div>
                    <input className="crm-in" type="number" min={1} max={365} placeholder="—" value={cur.delaiMin ?? ''}
                      onChange={(e) => { const v = parseInt(e.target.value, 10); patchCur({ delaiMin: isFinite(v) && v > 0 ? Math.min(365, v) : null }) }}
                      style={{ ...drawerInput, width: 70, textAlign: 'center', flex: '0 0 auto' }} />
                    <select className="crm-in" value={cur.delaiUnite === 'mois' ? 'mois' : 'jours'} onChange={(e) => patchCur({ delaiUnite: e.target.value === 'mois' ? 'mois' : 'jours' })}
                      style={{ ...drawerInput, width: 92, flex: '0 0 auto' }}>
                      <option value="jours">jours</option>
                      <option value="mois">mois</option>
                    </select>
                    {/* Depuis QUELLE étape : le mois légal part du DIP, même si
                        le Bail s'intercale avant la signature. */}
                    {s.openIdx != null && s.openIdx > 0 && (
                      <div style={{ flex: '1 1 100%', display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
                        <span style={{ fontSize: '12px', color: '#5C5852', fontWeight: 400 }}>Compté depuis la validation de</span>
                        <select className="crm-in" value={cur.delaiDepuis != null && cur.delaiDepuis < s.openIdx ? String(cur.delaiDepuis) : ''}
                          onChange={(e) => patchCur({ delaiDepuis: e.target.value === '' ? null : Number(e.target.value) })}
                          style={{ ...drawerInput, flex: '1 1 220px', minWidth: 0 }}>
                          <option value="">l'étape précédente{prev ? ` (« ${prev} »)` : ''}</option>
                          {s.stages.slice(0, s.openIdx - 1).map((sg, k) => <option key={k} value={k}>{k + 1}. {sg.name}</option>)}
                        </select>
                      </div>
                    )}
                  </div>
                </section>
              </>)
            })()}
            {/* Pied du wizard : on avance de halte en halte plutôt que de
                deviner qu'il reste des réglages plus bas. La dernière halte
                referme le panneau — tout est déjà enregistré au fil de la saisie. */}
            <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
              {stageTab > 0 && (
                <button className="crm-gear" onClick={() => setStageTab(stageTab - 1)}
                  style={{ flex: '0 0 auto', border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '14px 18px', fontSize: '13px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>‹ Retour</button>
              )}
              <button className="crm-cta" title="Les modifications sont enregistrées automatiquement."
                onClick={() => { if (stageTab < STAGE_TABS.length - 1) setStageTab(stageTab + 1); else set({ openIdx: null }) }}
                style={{ flex: 1, background: ACCENT, color: '#fff', border: 'none', borderRadius: 8, padding: 14, fontSize: '14px', fontWeight: 400, cursor: 'pointer', transition: 'filter .2s' }}>
                {stageTab < STAGE_TABS.length - 1 ? `Suivant · ${STAGE_TABS[stageTab + 1].t} ›` : 'Terminé'}
              </button>
            </div>
            {N > 1 && <button className="crm-trash" onClick={deleteStage} style={{ width: '100%', marginTop: 10, background: s.openIdx != null && deleteArm === s.openIdx ? '#9B2C2C' : 'none', border: 'none', color: s.openIdx != null && deleteArm === s.openIdx ? '#fff' : '#7A736A', borderRadius: 8, padding: 10, fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 7, transition: 'background .2s' }}><Trash />{s.openIdx != null && deleteArm === s.openIdx ? 'Confirmer la suppression ?' : 'Supprimer cette étape'}</button>}
          </Drawer>
        )}

      </div>

      {effacer && (
        <EffacerCandidat nom={effacer.nom} email={effacer.email}
          onClose={() => setEffacer(null)}
          onEfface={() => {
            // Effacé côté serveur (révision déjà adoptée) : on sort la fiche de
            // l'écran dans le même geste que sa fermeture — par l'e-mail quand
            // il existe (deux homonymes ne partent pas ensemble), sinon le nom.
            const { nom, email } = effacer
            const vise = (c: Candidate) => (email ? (c.email || '').trim().toLowerCase() === email : c.name === nom)
            setEffacer(null)
            fermerParcours()
            setAssistantDe(null); setAssistantCand(null)   // ouvert depuis un assistant : il n'a plus de candidat
            set((st) => ({ candidates: st.candidates.filter((c) => !vise(c)), openCand: null }))
            setReminders((rs) => rs.filter((r) => r.candidate !== nom))
            showFlash(true, `${nom} a été effacé du CRM.`)
          }} />
      )}
      {recommencer && (
        <RecommencerParcours nom={recommencer}
          onClose={() => setRecommencer(null)}
          onFait={() => {
            // Tout a été effacé côté serveur (fiche remise à l'étape 1, annotations
            // comprises, révision avancée) : on relit l'état ENTIER puis on rouvre la
            // fiche — son fil, ses rendez-vous et ses documents se rechargent.
            const nom = recommencer
            setRecommencer(null)
            oublierDossierSuivi(s.candidates.find((x) => x.name === nom)?.id)
            fermerParcours()
            setAssistantDe(null); setAssistantCand(null)   // ouvert depuis un assistant : le dossier n'est plus au DIP
            setContratsRev((v) => v + 1)
            void listReminders().then(setReminders)
            void getState().then((d) => {
              if (!d || d === STATE_UNCHANGED) return
              applyServerState(d)
              const i = d.candidates.findIndex((c) => c.name === nom)
              if (i >= 0) ouvrirParcours(i)
            })
            showFlash(true, `${nom} : parcours recommencé à l'étape 1.`)
          }} />
      )}
      {remiseDip && (() => {
        const c = s.candidates.find((x) => x.name === remiseDip)
        if (!c) return null
        return (
          <RemiseDip nom={c.name} etapes={s.stages.map((st) => st.name)} stageIdx={clamp(c.stageIdx, N)} dates={c.stageDates} jalons={c.jalons}
            onClose={() => setRemiseDip(null)}
            onFait={(r) => {
              // Le serveur a retiré documents, valeurs, countdown et envois DocuSign
              // notés ; la fiche ramène ici l'étape, ses dates et ses cases.
              const nom = c.name
              const debut = debutRemise(r)
              const avant = clamp(c.stageIdx, N)
              const recule = r.cible != null && avant > r.cible
              setRemiseDip(null)
              oublierDossierSuivi(c.id)
              set((st) => ({ candidates: st.candidates.map((x) => {
                if (x.name !== nom) return x
                const dates = { ...(x.stageDates ?? {}) }
                for (const k of Object.keys(dates)) if (Number(k) >= debut) delete dates[k]
                const jalons = { ...(x.jalons ?? {}) }
                for (const k of Object.keys(jalons)) if (Number(k) >= debut) delete jalons[k]
                return { ...x, stageDates: dates, jalons, lastActivityAt: nowDb(),
                  ...(recule ? { stageIdx: r.cible as number, stageChangedAt: nowDb(), waiting: false } : {}) }
              }) }))
              setFicheVue(null)
              setContratsRev((v) => v + 1)
              const parts = [
                r.documents.length ? `${r.documents.length} document${r.documents.length > 1 ? 's' : ''} (${r.documents.map((d) => d.nom).join(' ; ')})` : '',
                r.valeurs.length ? `${r.valeurs.length} valeur${r.valeurs.length > 1 ? 's' : ''} retenue${r.valeurs.length > 1 ? 's' : ''}` : '',
                r.countdown ? `le countdown « ${r.countdown.nom} » et son code PIN` : '',
                r.docusign.length ? `${r.docusign.length} envoi${r.docusign.length > 1 ? 's' : ''} DocuSign noté${r.docusign.length > 1 ? 's' : ''}` : '',
              ].filter(Boolean)
              void sendMessage({
                prospect: nom, direction: 'sortant', channel: 'note',
                subject: `Dossier remis au DIP (${r.tout ? 'depuis' : 'après'} le DIP)`,
                body: `${recule ? `Le dossier était à l'étape ${avant + 1} · ${s.stages[avant]?.name ?? ''} ; il revient à l'étape ${(r.cible ?? 0) + 1} · ${s.stages[r.cible ?? 0]?.name ?? ''}. ` : ''}${parts.length ? `Retirés : ${parts.join(', ')}.` : ''}${user?.name ? ` Par ${user.name}.` : ''} Rien n'a été envoyé au candidat.`,
                tags: ["Retour d'étape"],
              }).then(() => rafraichirFil(nom))
              showFlash(true, `${nom} : dossier remis au DIP — rien n'a été envoyé.`)
            }} />
        )
      })()}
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
          pieces={groupe.pieces} onEnvoye={groupe.pieces ? () => setFichiersTick((t) => t + 1) : undefined}
          onClose={() => setGroupe(null)} onFlash={showFlash} />
      )}
      {premierGroupe && (
        <PremierMailGroupe fiches={premierGroupe} smsPret={!!settings?.smsConfigured} onClose={() => setPremierGroupe(null)}
          onTermine={(res) => apresPremierMail(res, false)} />
      )}
      {renvoiE1 !== null && (
        <PremierMailGroupe fiches={[]} smsPret={!!settings?.smsConfigured} onClose={() => setRenvoiE1(null)}
          renvoi={{ tous: s.candidates.filter((c) => !c.closed && !c.autoArchived), lieuDe, lieu: renvoiE1, raison: raisonRenvoiE1 }}
          onTermine={(res) => apresPremierMail(res, true)} />
      )}
      {genDossier && (() => {
        const t = templates.find((x) => x.id === genDossier.tplId)
        const c = s.candidates.find((x) => x.name === genDossier.cand)
        if (!t || !c) return null
        return (
          <GenererDossier modele={t} tous={templates} candidats={[]} fixe={c} etapes={s.stages.map((st) => st.name)} etape={genDossier.etape}
            user={user?.name ?? ''} layout={withDocBreaks(settings?.docLayout, settings?.docBreakChapters, settings?.docBreakSubchapters)}
            signer={genDossier.signer} avec={(genDossier.avec ?? []).map((id) => templates.find((x) => x.id === id)).filter((x): x is DocTemplate => !!x)}
            initiales={genDossier.initiales} sansDeja={genDossier.sansDeja} express={genDossier.express} revision={genDossier.revision} traductionSeule={genDossier.traductionSeule}
            // Annexe 4 du DIP : le serveur joint l'étude de l'emplacement RATTACHÉ (opp_id).
            etudeDe={(x) => { const o = x.oppId != null ? s.opportunities.find((op) => op.id === x.oppId) : undefined; return o ? { lieu: oppName(o), pre: !!o.marketPre, full: !!o.marketFull, cert: !!o.marketCert } : null }}
            onClose={() => setGenDossier(null)}
            onConditions={allerConditions}
            onFiche={completerFiche}
            onEmplacement={allerEmplacement}
            onDone={async (ids, _prospect, traduits, nlManquante) => {
              // Une traduction seule ne part jamais à DocuSign : seul le DIP français est envoyé à signer.
              const signer = genDossier.signer && !genDossier.traductionSeule
              setGenDossier(null)
              setContratsRev((r) => r + 1)
              marquerActivite(c.name)
              const n = ids.length
              const quoi = genDossier.avec?.length ? 'document' : 'annexe'
              // La case était cochée mais la traduction n'a pas été faite : on le dit à la place du message ordinaire.
              if (nlManquante && !signer) { showFlash(false, `DIP FR généré — ${n} document${n > 1 ? 's' : ''} (${c.name}) — traduction NL non générée : « Ajouter la traduction NL » sur la fiche.`); return }
              // Avec la traduction : on le dit (signer = FR + NL a part, le message d'envoi DocuSign suit alors).
              if (traduits && !signer) { showFlash(true, genDossier.traductionSeule ? `Traduction NL générée — ${n} document${n > 1 ? 's' : ''} (${c.name}).` : `DIP FR + traduction NL générés — ${n} document${n > 1 ? 's' : ''} (${c.name}).`); return }
              if (genDossier.express) { showFlash(true, `« ${t.name} » mis à jour avec la fiche de ${c.name}${n > 1 ? ` (${n} documents)` : ''}.`); return }
              if (!signer) { showFlash(true, `« ${t.name} »${n > 1 ? ` et ${n - 1} ${quoi}${n > 2 ? 's' : ''}` : ''} généré${n > 1 ? 's' : ''} pour ${c.name} (onglet Documents).`); return }
              if (!c.email) { showFlash(false, `Document généré. Renseignez l'e-mail de ${c.name} pour l'envoyer à signer.`); return }
              const r = await sendToDocuSign({ documentId: ids[0], signerEmail: c.email, signerName: c.name, prospect: c.name, subject: fixe('sign.objet', c.lang, { doc: `${t.name} — ${c.name}` }) })
              showFlash(r.ok, r.ok ? `« ${t.name} » généré et envoyé à signer à ${c.name}.` : `Document généré. Envoi DocuSign échoué : ${r.error || ''}.`)
            }} />
        )
      })()}

      {/* PRINT DOSSIER */}
      <div className="crm-print" style={{ fontFamily: "'Gotham UI',-apple-system,system-ui,sans-serif", color: '#1C1A17' }}>
        {cd && (printSuivi
          ? <PrintSuivi cd={cd} stages={s.stages} csidx={csidx} msgs={candMsgs} appt={nextAppointment(candAppts)} annexes={annexDocs} printedBy={user?.name || ''} />
          : <PrintDossier cd={cd} stages={s.stages} csidx={csidx} candClosed={candClosed} />)}
      </div>

      {/* TOAST */}
      {stagePreview && (
        /* Au-dessus de la fiche candidat (240) : l'aperçu s'ouvre depuis elle
           — validation d'étape, encodage — et passait derrière, invisible. */
        <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex: 260, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16 }}>
          <div onClick={dismissStagePreview} style={{ position: 'absolute', inset: 0, background: 'rgba(34,34,34,.5)', backdropFilter: 'blur(3px)' }} />
          <div style={{ position: 'relative', width: 'min(1440px, 97vw)', maxHeight: '92vh', overflowY: 'auto', background: '#fff', borderRadius: 12, padding: '24px 24px 20px', boxShadow: '0 20px 60px rgba(0,0,0,.3)', boxSizing: 'border-box' }}>
            {/* Deux colonnes : l'e-mail et ce qu'il emporte à gauche ; à droite
                ce que le candidat OUVRIRA — pièces jointes et questionnaire,
                dans sa langue (`Visionneuse`, la même que l'envoi groupé). */}
            <div style={{ display: 'flex', gap: 22, alignItems: 'flex-start', flexWrap: 'wrap' }}>
            <div style={{ flex: '1 1 560px', minWidth: 0, maxWidth: '100%' }}>
            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, marginBottom: 6 }}>
              <div style={{ fontSize: '10.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400 }}>Aperçu · e-mail de l'étape « {stagePreview.stage.name} »</div>
              <div style={{ display: 'inline-flex', gap: 4, flex: '0 0 auto' }}>
                {!pvEdit && settings?.mailHtml !== false && (['render', 'text'] as const).map((m) => (
                  <button key={m} onClick={() => setStagePreviewMode(m)} style={{ border: '1px solid ' + (stagePreviewMode === m ? ACCENT : 'transparent'), background: stagePreviewMode === m ? ACCENT : '#EDE7DE', color: stagePreviewMode === m ? '#fff' : '#7A736A', borderRadius: 8, padding: '3px 10px', fontSize: '11px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>{m === 'render' ? 'Rendu' : 'Texte'}</button>
                ))}
                {/* Retoucher CET e-mail avant l'envoi (client, oct. 2026 :
                    « pouvoir éditer un mail venant d'un template avant de
                    l'envoyer ») — le modèle de l'étape ne change pas. */}
                <button onClick={() => setPvEdit((v) => !v)} aria-pressed={pvEdit}
                  title={pvEdit ? "Revenir à l'aperçu de l'e-mail" : "Modifier l'objet et le texte de cet e-mail, pour cet envoi seulement — le modèle de l'étape ne change pas."}
                  style={{ border: '1px solid ' + (pvEdit ? '#1A6629' : ACCENT), background: pvEdit ? '#1A6629' : '#fff', color: pvEdit ? '#fff' : ACCENT, borderRadius: 8, padding: '3px 11px', fontSize: '11px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>
                  {pvEdit ? '✓ Aperçu' : '✎ Modifier'}
                </button>
              </div>
            </div>
            <div style={{ fontSize: '13px', color: '#7A736A', marginBottom: 14 }}>À&nbsp;: <b style={{ color: '#1C1A17' }}>{stagePreview.c.name}</b> &lt;{stagePreview.c.email}&gt;</div>
            {/* Langue : on dit dans quelle langue part le message, et si la
                traduction est relue, automatique, ou impossible (dans ce cas
                le texte est resté en français — on le dit avant l'envoi). */}
            {stagePreview.lang && stagePreview.lang !== 'fr' && (
              <div style={{ display: 'flex', alignItems: 'flex-start', gap: 9, background: stagePreview.trad?.ok === false ? '#FBF1F2' : '#EEF3FA', border: '1px solid ' + (stagePreview.trad?.ok === false ? 'rgba(141,29,44,.22)' : 'rgba(46,94,140,.22)'), borderRadius: 12, padding: '10px 13px', marginBottom: 14, fontSize: '12.5px', lineHeight: 1.55, color: '#5C5852' }}>
                <b style={{ flex: '0 0 auto', color: stagePreview.trad?.ok === false ? ACCENT : '#2E5E8C' }}>{stagePreview.lang.toUpperCase()}</b>
                <span>
                  {stagePreview.trad?.ok === false
                    ? <>Ce candidat lit le <b>{nomLangue(stagePreview.lang)}</b>, mais la traduction n'a pas pu être produite : <b>le message est resté en français</b>. Traduisez le modèle (Paramètres → Recrutement → Parcours → « Traductions »), puis renvoyez.</>
                    : <>Envoyé en <b>{nomLangue(stagePreview.lang)}</b> — {stagePreview.trad?.ia ? <>traduit <b>automatiquement à l'instant</b>, à relire.</> : <>traduction enregistrée.</>}</>}
                </span>
              </div>
            )}
            {/* Données manquantes : ce que le modèle réclame et que le dossier
                n'a pas. Le candidat lirait « votre rendez-vous du  à  » — on le
                dit ici, où c'est encore réparable. */}
            {(() => {
              const m = manquesPv
              if (!m || (!m.vides.length && !m.brutes.length && !m.rdvPasse && !m.questionnaireAbsent)) return null
              const nom = (k: string) => STAGE_VARS.find((v) => v.key === k)?.desc ?? k
              const rdv = m.vides.filter((k) => k.startsWith('rdv_'))
              const autres = m.vides.filter((k) => !k.startsWith('rdv_'))
              return (
                <div style={{ background: '#FBF1F2', border: '1px solid rgba(141,29,44,.22)', borderRadius: 12, padding: '13px 15px', marginBottom: 14 }}>
                  <div style={{ fontSize: '12.5px', fontWeight: 400, color: ACCENT, marginBottom: 7 }}>{pvModifie ? '⚠ Le modèle avait des trous — vérifiez votre texte' : '⚠ Cet e-mail part avec des trous'}</div>
                  <ul style={{ margin: 0, paddingLeft: 18, fontSize: '12.5px', lineHeight: 1.65, color: '#5C5852' }}>
                    {rdv.length > 0 && (
                      <li><b>Aucun rendez-vous planifié</b> pour {firstName(stagePreview.c.name)} : {rdv.map(nom).join(', ').toLowerCase()} {rdv.length > 1 ? 'partiront vides' : 'partira vide'}.</li>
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
                      <li><b>Variables inconnues</b> : {m.brutes.filter((k) => !STAGE_VARS.some((v) => v.key === k)).map((k) => `{${k}}`).join(' ')} — sans doute une faute de frappe ; elles partiront accolades comprises. Corrigez le modèle dans Paramètres → Recrutement → Parcours.</li>
                    )}
                    {m.rdvPasse && (
                      <li>{pvModifie
                        // Texte retouché : la date a pu y être corrigée à la main,
                        // mais l'agenda et le lien « Ajouter à mon calendrier » de
                        // l'e-mail gardent l'ancienne.
                        ? <><b>Le rendez-vous enregistré est passé</b> ({m.rdvPasse}) : l'agenda et le lien « Ajouter à mon calendrier » de l'e-mail gardent cette date.</>
                        : <><b>Le rendez-vous cité est passé</b> ({m.rdvPasse}) : l'e-mail convoquerait le candidat à une date révolue.</>}
                        {/* Réparable ici (client, oct. 2026 : « je dois pouvoir
                            adapter la date avec le date picker, régénérer le mail
                            avec les bonnes dates ») : LE formulaire de rendez-vous
                            sur CE rendez-vous, case « prévenir » décochée — c'est
                            cet e-mail qui annonce la nouvelle date —, puis l'e-mail
                            est recomposé avec elle. */}
                        {stagePreview.appt && (
                          <button type="button" onClick={() => {
                            const p = stagePreview
                            if (!p.appt || !garderRetouches()) return
                            setRdvForm({
                              candidat: p.c.name, cible: { kind: 'modifier', appt: p.appt }, prevenir: false,
                              avertissement: `Rendez-vous du ${m.rdvPasse}, déjà passé : choisissez la nouvelle date — l'e-mail sera recomposé avec elle.`,
                              apres: () => {
                                setStagePreview(null)
                                const cFrais = s.candidates.find((x) => x.name === p.c.name) ?? p.c
                                setTimeout(() => { void sendStageEmail(cFrais, p.stage, p.stageIdx, { origine: p.origine }) }, 350)
                              },
                            })
                          }}
                            style={{ display: 'block', marginTop: 7, border: 'none', background: '#1A6629', color: '#fff', borderRadius: 8, padding: '7px 15px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>
                            📅 Changer la date et recomposer l'e-mail
                          </button>
                        )}
                      </li>
                    )}
                    {m.questionnaireAbsent && (
                      <li><b>Le lien du questionnaire n'est pas dans le message</b> — le candidat n'a aucun moyen d'y accéder. Placez {'{formulaire}'} dans le modèle, ou recochez « Lien vers le questionnaire » sur l'étape (Paramètres → Recrutement → Parcours).</li>
                    )}
                  </ul>
                </div>
              )
            })()}
            {pvEdit ? (
              <div style={{ border: '1px solid rgba(141,29,44,.4)', borderRadius: 12, overflow: 'hidden' }}>
                <input aria-label="Objet de l'e-mail" value={stagePreview.subject} onChange={(e) => majPv({ subject: e.target.value })} placeholder="Objet"
                  style={{ display: 'block', width: '100%', boxSizing: 'border-box', padding: '11px 14px', background: '#FBF9F5', border: 'none', borderBottom: '1px solid rgba(34,34,34,.1)', fontSize: '14px', fontWeight: 400, color: '#1C1A17', fontFamily: 'inherit', outline: 'none' }} />
                <textarea aria-label="Texte de l'e-mail" value={stagePreview.body} onChange={(e) => majPv({ body: e.target.value })} autoFocus
                  title="Une ligne « 👉 Libellé : adresse » devient un bouton dans l'e-mail."
                  style={{ display: 'block', width: '100%', boxSizing: 'border-box', minHeight: '46vh', padding: 14, border: 'none', fontSize: '13.5px', lineHeight: 1.6, color: '#5C5852', fontFamily: 'inherit', resize: 'vertical', outline: 'none' }} />
              </div>
            ) : (
            <div style={{ border: '1px solid rgba(34,34,34,.12)', borderRadius: 12, overflow: 'hidden' }}>
              <div style={{ padding: '11px 14px', background: '#FBF9F5', borderBottom: '1px solid rgba(34,34,34,.1)', fontSize: '14px', fontWeight: 400, color: '#1C1A17' }}>{stagePreview.subject || <span style={{ color: '#B8B2A8' }}>(sans objet)</span>}</div>
              {settings?.mailHtml !== false && stagePreviewMode === 'render'
                ? <iframe title="aperçu-email" srcDoc={apercuEtroit(applyMailLayout(settings?.mailLayout, textToEmailHtml(stagePreview.body, stagePreview.lang), stagePreview.lang))} sandbox="" style={{ width: '100%', height: '46vh', border: 'none', background: '#fff', display: 'block' }} />
                : <div style={{ padding: '14px', fontSize: '13.5px', lineHeight: 1.6, color: '#5C5852', whiteSpace: 'pre-wrap', maxHeight: '46vh', overflowY: 'auto' }}>{stagePreview.body}</div>}
            </div>
            )}
            {pvModifie && (
              <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', marginTop: 7 }}>
                <span title="Pour cet envoi seulement : le modèle de l'étape ne change pas." style={{ flex: '0 0 auto', fontSize: '11px', fontWeight: 400, color: '#8A6215', background: '#FBF3E3', borderRadius: 8, padding: '3px 9px' }}>✎ Texte modifié</span>
                <button type="button" onClick={() => stagePreview.orig && majPv({ subject: stagePreview.orig.subject, body: stagePreview.orig.body })}
                  style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, fontWeight: 400, fontSize: '12px', cursor: 'pointer', fontFamily: 'inherit', textDecoration: 'underline' }}>↺ Revenir au texte du modèle</button>
              </div>
            )}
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
              const pretChamps = champs.every((c) => v(c.k).trim() !== '')
              return (
                <div style={{ background: '#F4FAF5', border: '1px solid rgba(26,102,41,.24)', borderRadius: 12, padding: '13px 15px', marginBottom: 14 }}>
                  <div style={{ fontSize: '12.5px', fontWeight: 400, color: '#1A6629', marginBottom: 9 }}>✎ Compléter maintenant</div>
                  {/* Le rendez-vous que l'e-mail annonce se prend dans LE
                      formulaire de rendez-vous ; l'e-mail est recomposé
                      ensuite avec ses vraies valeurs. La case « prévenir »
                      part décochée : c'est cet e-mail-ci qui l'annoncera. */}
                  {rdvManquant && (
                    <div style={{ marginBottom: 11, display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
                      <span style={{ flex: '1 1 220px', fontSize: '11.5px', color: '#5C5852' }}>Rendez-vous annoncé, pas encore à l'agenda.</span>
                      <button onClick={() => {
                        if (!garderRetouches()) return
                        const base = rdvPourEtape(p.c, p.stageIdx)
                        // L'e-mail cite un lieu : c'est une visite, pas un appel.
                        const visite = m.vides.includes('rdv_lieu')
                        setRdvForm({
                        ...base, cible: visite ? { ...base.cible, type: 'physique' as const } : base.cible, prevenir: false,
                        apres: () => {
                          setStagePreview(null)
                          const cFrais = s.candidates.find((x) => x.name === p.c.name) ?? p.c
                          setTimeout(() => { void sendStageEmail(cFrais, p.stage, p.stageIdx, { origine: p.origine }) }, 350)
                        },
                      })
                      }}
                        style={{ flex: '0 0 auto', border: 'none', background: '#1A6629', color: '#fff', borderRadius: 8, padding: '8px 16px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>
                        📅 Saisir lieu, date et heure
                      </button>
                    </div>
                  )}
                  {champs.map(({ k, r }) => (
                    <div key={k} style={{ marginBottom: 9 }}>
                      <label style={{ display: 'block', fontSize: '11.5px', color: '#5C5852', marginBottom: 4 }}
                        title={r.ou === 'candidat' ? 'Enregistré sur la fiche du candidat' : 'Enregistré dans Paramètres → Contacts'}>
                        {r.label} <span style={{ color: '#B8B2A8', fontFamily: 'ui-monospace,monospace' }}>{`{${k}}`}</span>
                      </label>
                      <input type={r.type ?? 'text'} value={v(k)} onChange={(e) => maj(k, e.target.value)}
                        style={{ width: '100%', boxSizing: 'border-box', fontFamily: 'inherit', fontSize: '13px', border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '8px 10px' }} />
                    </div>
                  ))}
                  {/* Le responsable d'un SITE (client, oct. 2026 : « mettre un
                      picker qui met directement les bonnes données dans le
                      mail ») : on choisit le site du rendez-vous dans la liste
                      de Paramètres → Lieux ; ses coordonnées remplissent
                      l'e-mail, ce qui manque se saisit ici et s'enregistre SUR
                      CE SITE (la prochaine fois, il se remplit tout seul), et le
                      rendez-vous reçoit ce lieu s'il en portait un autre. */}
                  {parLieu.length > 0 && (() => {
                    const lieux = settings?.apptLocations ?? []
                    const appt = p.appt ?? null
                    const nouveau = siteSel === 'nouveau'
                    const i = siteSel === '' || nouveau ? -1 : Number(siteSel)
                    const choisi: AppLocation | null = nouveau ? siteForm : i >= 0 ? lieux[i] ?? null : null
                    const lieuRdv = (appt?.location || '').trim()
                    const rdvAutreLieu = !!appt && !!choisi && siteDuRdv({ ...(settings as AiSettings), apptLocations: [siteForm] }, appt) !== 0
                    const pret = !!choisi && !!(siteForm.manager ?? '').trim() && (!nouveau || !!(siteForm.label.trim() || siteForm.address.trim()))
                    const jourRdv = appt ? new Date(appt.startsAt.replace(' ', 'T')).toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit' }) : ''
                    const champSite = (k: 'label' | 'address' | 'manager' | 'managerPhone' | 'managerEmail', label: string, type = 'text') => (
                      <label key={k} style={{ flex: '1 1 150px', minWidth: 0, fontSize: '11px', color: '#5C5852' }}>
                        {label}
                        <input type={type} value={siteForm[k] ?? ''} onChange={(e) => setSiteForm((f) => ({ ...f, [k]: e.target.value }))}
                          style={{ display: 'block', width: '100%', boxSizing: 'border-box', marginTop: 3, fontFamily: 'inherit', fontSize: '13px', border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '7px 9px' }} />
                      </label>
                    )
                    const appliquerSite = async () => {
                      if (!choisi || !pret || completBusy || !garderRetouches()) return
                      setCompletBusy(true)
                      const site: AppLocation = {
                        label: siteForm.label.trim(), address: siteForm.address.trim(), manager: (siteForm.manager ?? '').trim(),
                        managerPhone: (siteForm.managerPhone ?? '').trim(), managerEmail: (siteForm.managerEmail ?? '').trim(),
                      }
                      let reglagesNeufs: AiSettings | undefined
                      const avant = nouveau ? null : lieux[i]
                      if (nouveau || JSON.stringify(avant) !== JSON.stringify({ ...avant, ...site })) {
                        const liste = nouveau ? [...lieux, site] : lieux.map((l, k) => (k === i ? { ...l, ...site } : l))
                        const r = await saveSettings({ apptLocations: liste })
                        if (!r) { setCompletBusy(false); showFlash(false, "Le site n'a pas pu être enregistré — rien n'a été modifié."); return }
                        setSettings(r); reglagesNeufs = r
                      }
                      if (appt && rdvAutreLieu && siteSurRdv) {
                        // Le formulaire de rendez-vous envoie la fiche ENTIÈRE ; on fait de même.
                        // Le candidat n'est pas prévenu : c'est cet e-mail-ci qui annonce le lieu.
                        const res = await saveAppointmentNotify(appt.id, { ...appt, location: locationText(site), notifyCandidate: false })
                        if (res.id == null) { setCompletBusy(false); showFlash(false, "Le rendez-vous n'a pas pu recevoir ce lieu — réessayez."); return }
                      }
                      setCompletBusy(false)
                      setStagePreview(null)
                      showFlash(true, `Site « ${locationText(site)} » appliqué — l'e-mail est recomposé avec.`)
                      const cFrais = s.candidates.find((x) => x.name === p.c.name) ?? p.c
                      setTimeout(() => { void sendStageEmail(cFrais, p.stage, p.stageIdx, { origine: p.origine, reglages: reglagesNeufs, site }) }, 350)
                    }
                    return (
                      <div style={{ borderTop: champs.length || rdvManquant ? '1px solid rgba(26,102,41,.18)' : 'none', paddingTop: champs.length || rdvManquant ? 10 : 0, marginBottom: 9 }}>
                        <div style={{ fontSize: '11.5px', color: '#5C5852', marginBottom: 6, lineHeight: 1.5 }}>
                          <b>Site du rendez-vous</b> <span style={{ color: '#B8B2A8', fontFamily: 'ui-monospace,monospace' }}>{parLieu.map((k) => `{${k}}`).join(' ')}</span>
                          {appt && lieuRdv && siteDuRdv(settings, appt) < 0 && <> Le lieu du rendez-vous (« {lieuRdv} ») ne correspond à aucun site de Paramètres → Lieux.</>}
                        </div>
                        <select value={siteSel} onChange={(e) => {
                          const v = e.target.value
                          setSiteSel(v)
                          setSiteForm(v === '' || v === 'nouveau' ? { label: '', address: '' } : { ...lieux[Number(v)] })
                        }} style={{ width: '100%', boxSizing: 'border-box', fontFamily: 'inherit', fontSize: '13px', border: '1px solid rgba(34,34,34,.2)', borderRadius: 8, padding: '8px 10px', background: '#fff' }}>
                          <option value="">— Choisir le site du rendez-vous —</option>
                          {lieux.map((l, k) => <option key={k} value={String(k)}>{locationText(l)}{l.manager ? ` · ${l.manager}` : ' · responsable à renseigner'}</option>)}
                          <option value="nouveau">＋ Nouveau site…</option>
                        </select>
                        {choisi && (
                          <>
                            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap', marginTop: 8 }}>
                              {nouveau && [champSite('label', 'Nom du site'), champSite('address', 'Adresse')]}
                              {champSite('manager', 'Responsable du site')}
                              {champSite('managerPhone', 'Téléphone', 'tel')}
                              {champSite('managerEmail', 'E-mail', 'email')}
                            </div>
                            {appt && rdvAutreLieu && (
                              <label title="Le candidat n'en est pas prévenu à part : c'est cet e-mail qui l'annonce."
                                style={{ display: 'flex', gap: 7, alignItems: 'flex-start', fontSize: '11.5px', color: '#5C5852', marginTop: 8, cursor: 'pointer', lineHeight: 1.45 }}>
                                <input type="checkbox" checked={siteSurRdv} onChange={(e) => setSiteSurRdv(e.target.checked)} style={{ marginTop: 2, accentColor: '#1A6629' }} />
                                <span>Mettre ce site sur le rendez-vous du {jourRdv}{lieuRdv ? <> (lieu actuel : « {lieuRdv} »)</> : ''}</span>
                              </label>
                            )}
                            {!appt && <div style={{ fontSize: '11.5px', color: '#8A6215', marginTop: 8 }}>Aucun rendez-vous à l'agenda : le site vaut pour cet e-mail seulement.</div>}
                          </>
                        )}
                        <button type="button" disabled={!pret || completBusy} onClick={() => { void appliquerSite() }}
                          style={{ marginTop: 10, border: 'none', background: !pret || completBusy ? '#B8B2A8' : '#1A6629', color: '#fff', borderRadius: 8, padding: '9px 18px', fontSize: '13px', fontWeight: 400, cursor: !pret || completBusy ? 'default' : 'pointer', fontFamily: 'inherit' }}
                          title={!choisi ? 'Choisissez le site' : !pret ? 'Le nom du responsable est nécessaire' : 'Enregistré sur ce site dans Paramètres → Lieux : la prochaine fois, il se remplit tout seul.'}>
                          {completBusy ? 'Enregistrement…' : 'Appliquer et compléter l’e-mail'}
                        </button>
                      </div>
                    )
                  })()}
                  {champs.length > 0 && (
                    <button disabled={completBusy || !pretChamps}
                      onClick={async () => {
                        if (!garderRetouches()) return
                        setCompletBusy(true)
                        try {
                          const surFiche = champs.filter((c) => c.r.ou === 'candidat')
                          if (surFiche.length) {
                            // `set` déclenche l'enregistrement du state complet
                            // — la fiche du candidat part en base avec.
                            set((st) => ({ candidates: st.candidates.map((x) => x.name === p.c.name
                              ? surFiche.reduce((acc, c) => ({ ...acc, [(c.r as Extract<Remede, { ou: 'candidat' }>).champ]: v(c.k) }), { ...x })
                              : x) }))
                          }
                          const enReglages = champs.filter((c) => c.r.ou === 'reglage')
                          let reglagesNeufs: AiSettings | undefined
                          if (enReglages.length) {
                            const patch: Record<string, string> = {}
                            for (const c of enReglages) patch[(c.r as Extract<Remede, { ou: 'reglage' }>).cle] = v(c.k)
                            const maj = await saveSettings(patch)
                            if (maj) { setSettings(maj); reglagesNeufs = maj }
                            else { showFlash(false, "Les réglages n'ont pas pu être enregistrés — rien n'a été modifié."); setCompletBusy(false); return }
                          }
                          setCompletBusy(false)
                          setStagePreview(null)
                          showFlash(true, 'Données enregistrées — l\'e-mail est recomposé avec.')
                          // Recomposer : c'est le seul moyen d'être sûr que
                          // l'e-mail porte VRAIMENT les valeurs qu'on vient
                          // d'écrire, plutôt que de les recoller à la main ici.
                          const cFrais = s.candidates.find((x) => x.name === p.c.name) ?? p.c
                          setTimeout(() => { void sendStageEmail({ ...cFrais, ...(surFiche.length ? surFiche.reduce((acc, c) => ({ ...acc, [(c.r as Extract<Remede, { ou: 'candidat' }>).champ]: v(c.k) }), {}) : {}) } as Candidate, p.stage, p.stageIdx, { origine: p.origine, reglages: reglagesNeufs }) }, 350)
                        } catch { setCompletBusy(false); showFlash(false, 'Enregistrement impossible — réessayez.') }
                      }}
                      style={{ border: 'none', background: (!pretChamps || completBusy) ? '#B8B2A8' : '#1A6629', color: '#fff', borderRadius: 8, padding: '9px 18px', fontSize: '13px', fontWeight: 400, cursor: (!pretChamps || completBusy) ? 'default' : 'pointer', fontFamily: 'inherit' }}>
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
            {liensPv && liensPv.length > 0 && (
              <div style={{ marginTop: 12, background: '#FBF9F5', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: '11px 14px' }}>
                <div style={{ fontSize: '10.5px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400, marginBottom: 8 }}>Liens de ce message</div>
                <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
                  {liensPv.map((l, i) => (
                    <div key={i}>
                      <div style={{ display: 'flex', alignItems: 'baseline', gap: 8, flexWrap: 'wrap' }}>
                        {/* La même couleur que le bouton dans l'e-mail : la
                            liste et le message se lisent ensemble, sans avoir
                            à les comparer de mémoire. */}
                        <span title="Couleur du bouton dans l'e-mail" style={{ width: 9, height: 9, borderRadius: '50%', background: mailLinkColors(l.url).bg, flex: '0 0 auto', alignSelf: 'center' }} />
                        <span style={{ fontSize: '12.5px', fontWeight: 400, color: '#1C1A17' }}>{l.label}</span>
                        {/* D'où sort ce bouton : une case de l'étape, ou une
                            adresse écrite dans le modèle. C'est la question
                            qu'on se pose en voyant un lien qu'on n'a pas
                            demandé. */}
                        <span title={l.origine === 'écrit dans le modèle' ? 'Adresse tapée dans le corps du message : elle devient un bouton, et aucune case de l’étape ne la commande.' : undefined}
                          style={{ fontSize: '10.5px', fontWeight: 400, color: l.origine === 'écrit dans le modèle' ? '#8A6215' : l.origine === 'PAS dans le message' ? ACCENT : '#5C5852', background: l.origine === 'écrit dans le modèle' ? '#FBF3E3' : l.origine === 'PAS dans le message' ? '#FBF1F2' : '#EDE7DE', borderRadius: 8, padding: '2px 8px' }}>{l.origine}</span>
                      </div>
                      <a href={l.url} target="_blank" rel="noreferrer" title="L'adresse exacte que le candidat recevra" style={{ fontSize: '11.5px', color: ACCENT, wordBreak: 'break-all', lineHeight: 1.45, fontFamily: 'ui-monospace,Menlo,monospace' }}>{l.url}</a>
                    </div>
                  ))}
                </div>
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
              // Ce qui part vraiment : les automatiques cochées + les ajoutées.
              const gardees = a ? a.items.filter((x) => !annexesExclues.has(x.key)) : []
              const total = gardees.reduce((s, x) => s + x.size, 0)
              const nb = gardees.length + annexesAjout.length
              const dejaJointes = new Set(a ? a.items.map((x) => x.key) : [])
              const ajoutables = annexesChoix.filter((d) => !dejaJointes.has('doc:' + d.id) && !annexesAjout.some((x) => x.id === d.id))
              const basculer = (k: string) => setAnnexesExclues((prev) => { const n = new Set(prev); if (n.has(k)) n.delete(k); else n.add(k); return n })
              return (
                <div style={{ marginTop: 12, background: '#FBF9F5', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: '11px 14px' }}>
                  <div style={{ fontSize: '10.5px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400, marginBottom: 8 }}>
                    Pièces jointes{a ? ` (${nb})${gardees.length ? ' · ' + ko(total) : ''}` : ''}
                  </div>
                  {!a && <div style={{ fontSize: '12px', color: '#B8B2A8' }}>Calcul en cours…</div>}
                  {a && a.items.length === 0 && annexesAjout.length === 0 && (
                    <div style={{ fontSize: '12.5px', color: '#5C5852', lineHeight: 1.5 }} title="Réglage : Paramètres → Recrutement → Parcours → Pièces jointes">Aucune pièce automatique.</div>
                  )}
                  {/* Chaque pièce automatique a sa case : décochée, elle ne part
                      pas — c'est le serveur qui applique la sélection, par clé. */}
                  {a && a.items.length > 0 && (
                    <div style={{ display: 'flex', flexDirection: 'column', gap: 5 }}>
                      {a.items.map((f, i) => {
                        const ok = !annexesExclues.has(f.key)
                        return (
                          <label key={f.key || i} style={{ display: 'flex', alignItems: 'baseline', gap: 8, flexWrap: 'wrap', cursor: f.key ? 'pointer' : 'default', opacity: ok ? 1 : 0.55 }}>
                            <input type="checkbox" checked={ok} disabled={!f.key} onChange={() => f.key && basculer(f.key)} style={{ accentColor: ACCENT, alignSelf: 'center' }} />
                            {/* ✕ = retirer l'annexe de SON étape (client, oct. 2026 : « une
                                petite croix sur les annexes — l'enlever de l'étape ? oui,
                                confirmer ») ; la case, elle, ne vaut que pour cet envoi.
                                Colonne fixe, vide pour les autres pièces. */}
                            {f.key.startsWith('sf:')
                              ? <button type="button" onClick={(e) => { e.preventDefault(); e.stopPropagation(); void retirerAnnexePv(f) }}
                                  title="Retirer l'annexe de l'étape" aria-label={`Retirer ${f.name} de l'étape`}
                                  style={{ flex: '0 0 auto', width: 18, border: 'none', background: 'none', color: '#9B2C2C', cursor: 'pointer', fontFamily: 'inherit', fontSize: '13px', padding: 0, alignSelf: 'center' }}>✕</button>
                              : <span style={{ flex: '0 0 auto', width: 18 }} />}
                            {/* Lire la pièce AVANT qu'elle parte (client, oct. 2026). */}
                            {f.key ? <VoirPiece on={ongletPv === 'pj:' + f.key} onClick={() => setPvOnglet('pj:' + f.key)} /> : <span style={{ width: 82, flex: '0 0 auto' }} />}
                            <span style={{ fontSize: '12.5px', fontWeight: 400, color: '#1C1A17', wordBreak: 'break-word', textDecoration: ok ? 'none' : 'line-through' }}>📄 {f.name}</span>
                            {f.erreur
                              ? <span style={{ fontSize: '11.5px', fontWeight: 400, color: '#9B2C2C' }} title="Le document ne part jamais en HTML : régénérez-le, ou décochez-le pour envoyer le reste">⚠ PDF impossible : {f.erreur}</span>
                              : <span style={{ fontSize: '11px', color: '#7A736A' }}>{ko(f.size)}</span>}
                            <span style={{ fontSize: '10.5px', fontWeight: 400, color: '#5C5852', background: '#EDE7DE', borderRadius: 8, padding: '2px 8px' }}>{source(f.origine)}</span>
                            {/* Annexe réservée à une langue : celle du candidat, ou
                                la française faute de version dans la sienne — dit,
                                jamais en silence. */}
                            {f.repli
                              ? <span style={{ fontSize: '11px', fontWeight: 400, color: '#B4690E' }}>version française — pas de version en {nomLangue(stagePreview?.lang)}</span>
                              : f.lang ? <span style={{ fontSize: '10.5px', fontWeight: 400, color: '#1A6629', background: '#E7F2EA', borderRadius: 8, padding: '2px 8px' }}>version {f.lang.toUpperCase()}</span> : null}
                          </label>
                        )
                      })}
                    </div>
                  )}
                  {/* Les documents ajoutés à la main, retirables d'un clic. */}
                  {annexesAjout.length > 0 && (
                    <div style={{ display: 'flex', flexDirection: 'column', gap: 5, marginTop: a && a.items.length ? 6 : 0 }}>
                      {annexesAjout.map((d) => (
                        <div key={d.id} style={{ display: 'flex', alignItems: 'baseline', gap: 8, flexWrap: 'wrap' }}>
                          <button onClick={() => setAnnexesAjout((prev) => prev.filter((x) => x.id !== d.id))} title="Retirer cette pièce" aria-label="Retirer" style={{ border: 'none', background: 'none', color: ACCENT, cursor: 'pointer', fontFamily: 'inherit', fontSize: '13px', padding: 0, alignSelf: 'center' }}>✕</button>
                          <VoirPiece on={ongletPv === 'pj:doc:' + d.id} onClick={() => setPvOnglet('pj:doc:' + d.id)} />
                          <span style={{ fontSize: '12.5px', fontWeight: 400, color: '#1C1A17', wordBreak: 'break-word' }}>📎 {d.name}</span>
                          <span style={{ fontSize: '10.5px', fontWeight: 400, color: '#1A6629', background: '#E7F2EA', borderRadius: 8, padding: '2px 8px' }}>{d.prospect ? 'document du candidat' : 'bibliothèque'} · ajouté</span>
                        </div>
                      ))}
                    </div>
                  )}
                  {/* Ajouter une pièce : les documents du candidat et les
                      génériques de la bibliothèque. Dix au plus (limite serveur). */}
                  {a && ajoutables.length > 0 && annexesAjout.length < 10 && (
                    <select value="" onChange={(e) => { const d = ajoutables.find((x) => String(x.id) === e.target.value); if (d) setAnnexesAjout((prev) => [...prev, d]) }}
                      style={{ marginTop: 9, width: '100%', boxSizing: 'border-box', fontFamily: 'inherit', fontSize: '12.5px', color: '#1C1A17', background: '#EDE7DE', border: '1px solid transparent', borderRadius: 10, padding: '8px 10px', cursor: 'pointer' }}>
                      <option value="">＋ Joindre un document…</option>
                      {ajoutables.some((d) => d.prospect) && <optgroup label={`Documents de ${stagePreview.c.name}`}>{ajoutables.filter((d) => d.prospect).map((d) => <option key={d.id} value={d.id}>{d.name}{d.stageLabel ? ` — ${d.stageLabel}` : ''}</option>)}</optgroup>}
                      {ajoutables.some((d) => !d.prospect) && <optgroup label="Bibliothèque (documents génériques)">{ajoutables.filter((d) => !d.prospect).map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}</optgroup>}
                    </select>
                  )}
                  {/* Le fichier n'est pas dans la bibliothèque : l'importer (nom FR /
                      NL), puis choisir s'il part avec tous les e-mails de l'étape. */}
                  {a && annexesAjout.length < 10 && (
                    <button type="button" onClick={() => setPvImport(true)}
                      title="Le fichier n'est pas dans la liste : il entre dans la bibliothèque des documents (nom en français et en néerlandais), puis il est joint à cet e-mail."
                      style={{ marginTop: 8, border: '1px dashed transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 10, padding: '7px 12px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>＋ Importer un fichier</button>
                  )}
                  {pvImport && (
                    <ImporterPiece langue={langOf(stagePreview.lang ?? stagePreview.c.lang)}
                      etape={{ idx: stagePreview.stageIdx, nom: stagePreview.stage.name, annexesActives: stagePreview.stage.attachStageFiles !== false }}
                      onActiverAnnexes={() => activerAnnexesEtape(stagePreview.stageIdx)}
                      onClose={() => setPvImport(false)}
                      onTermine={async (r) => {
                        setPvImport(false)
                        const p = stagePreview
                        const tous = await listDocuments()
                        setAnnexesChoix(tous.filter((d) => !d.prospect || d.prospect === p.c.name))
                        if (r.etape) {
                          // Devenue annexe de l'étape : elle revient dans la liste
                          // automatique (`sf:`), avec sa case et son ✕.
                          const nextIdx = Math.min(N - 1, p.stageIdx + 1)
                          void stageAttachments({ prospect: p.c.name, stage: p.stage.name, stageIdx: p.stageIdx, nextIdx: nextIdx > p.stageIdx ? nextIdx : undefined, lang: langOf(p.c.lang) })
                            .then((x) => setPreviewAnnexes({ items: x.attachments, total: x.total, limit: x.limit }))
                          showFlash(true, `« ${r.fr.name} » ajouté à la bibliothèque et aux annexes de l'étape « ${p.stage.name} ».`)
                        } else {
                          const d = tous.find((x) => x.id === r.pourEnvoi.id)
                          if (d) setAnnexesAjout((prev) => (prev.some((x) => x.id === d.id) ? prev : [...prev, d]))
                          showFlash(true, `« ${r.pourEnvoi.name} » ajouté à la bibliothèque — joint à cet e-mail.`)
                        }
                      }} />
                  )}
                  {a && total > a.limit && (
                    <div style={{ fontSize: '12px', color: ACCENT, fontWeight: 400, lineHeight: 1.5, marginTop: 8 }}>
                      ⚠ {ko(total)} au total, au-delà de la limite de {ko(a.limit)} : les pièces en trop seront écartées à l'envoi. Décochez-en.
                    </div>
                  )}
                </div>
              )
            })()}
            {pvSms && pvSms.nom === stagePreview.c.name && (
              // Le SMS qui suivra l'e-mail : case cochée d'office tant qu'aucun
              // e-mail n'est parti, le texte tel qu'il partira (sa langue, son
              // prénom, le vôtre), ou la raison pour laquelle il ne part pas.
              <div style={{ marginTop: 14, border: '1px solid rgba(34,34,34,.12)', borderRadius: 12, background: '#fff', padding: '10px 13px' }}>
                {!pvSms.sms
                  ? <div style={{ fontSize: '12.5px', color: '#7A736A' }}>💬 Composition du SMS…</div>
                  : pvSms.sms.statut !== 'pret'
                    ? <div style={{ fontSize: '12.5px', color: '#8A5A12' }}>💬 Pas de SMS « je viens de vous envoyer un e-mail » : {raisonSmsPremier(pvSms.sms)}.</div>
                    : (() => {
                        const k = coutSms(pvSms.sms.texte ?? '')
                        return (
                          <>
                            <label style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: '13px', fontWeight: 400, cursor: 'pointer', marginBottom: pvSms.coche ? 8 : 0 }}
                              title="Après l'e-mail : « je viens de vous envoyer un e-mail », dans sa langue, signé de votre prénom. Copie complète au numéro de supervision.">
                              <input type="checkbox" checked={pvSms.coche} onChange={(e) => setPvSms((x) => (x ? { ...x, coche: e.target.checked } : x))} style={{ width: 16, height: 16, margin: 0, accentColor: ACCENT, flex: '0 0 auto' }} />
                              + SMS à {telLisible(pvSms.sms.to ?? '')}
                              <span style={{ marginLeft: 'auto', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', width: 64, height: 20, borderRadius: 6, fontSize: '11px', fontWeight: 400, background: k.parts > 1 ? '#FBF1DE' : '#E7F2EA', color: k.parts > 1 ? '#8A5A12' : '#1A6629' }}>{k.parts} SMS</span>
                            </label>
                            {pvSms.coche && (
                              <>
                                <div style={{ background: '#E6E0D8', borderRadius: 12, padding: '8px 12px', fontSize: '13px', lineHeight: 1.45, color: '#1C1A17' }}>{pvSms.sms.texte}</div>
                                {pvSms.sms.copie && <div style={{ fontSize: '11px', color: '#7A736A', marginTop: 6 }}>Copie à {telLisible(pvSms.sms.copie)}</div>}
                              </>
                            )}
                          </>
                        )
                      })()}
              </div>
            )}
            </div>
            <div style={{ flex: '1 1 420px', minWidth: 0, maxWidth: '100%', position: 'sticky', top: 0 }}>
              <Visionneuse pieces={piecesPv} formId={stagePreview.formId ?? 0} lang={langOf(stagePreview.lang)} prenom={firstName(stagePreview.c.name)}
                onglet={pvOnglet} onOnglet={setPvOnglet}
                noteQuestionnaire={manquesPv?.questionnaireAbsent
                  ? <div style={{ fontSize: '12px', fontWeight: 400, color: ACCENT, marginBottom: 6 }}>⚠ Le lien de ce questionnaire n'est pas dans le message : le candidat ne pourra pas l'ouvrir.</div>
                  : undefined} />
            </div>
            </div>
            <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 10, marginTop: 18 }}>
              {/* L'étape a déjà été validée : « Annuler » laissait croire au contraire. */}
              <button onClick={dismissStagePreview}
                title={stagePreview.origine === 'encodage' ? "Le dossier est créé : fermer cette fenêtre ne le supprime pas, cela renonce seulement à l'e-mail." : "L'étape est déjà validée : fermer cette fenêtre ne l'annule pas, cela renonce seulement à l'e-mail."}
                style={{ border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '11px 20px', fontSize: '13.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>Passer sans e-mail</button>
              {/* Un trou RÉPARABLE ICI bloque l'envoi : le bloc « Compléter »
                  est juste au-dessus, il n'y a aucune raison d'envoyer troué.
                  Les autres — faute de frappe dans le modèle, option non
                  cochée sur l'étape — ne se réparent pas depuis cette fenêtre :
                  on nomme, et on laisse décider. */}
              {(() => {
                const m = manquesPv
                // Texte retouché à la main : le consultant a pu combler les
                // trous lui-même — ils restent dits, ils ne bloquent plus.
                const reparable = !pvModifie && (m?.vides ?? []).some((k) => {
                  const r = REMEDES[k]
                  return r?.ou === 'rdv' || r?.ou === 'candidat' || r?.ou === 'reglage'
                })
                const troue = !!m && (m.vides.length > 0 || m.brutes.length > 0 || !!m.rdvPasse || !!m.questionnaireAbsent)
                if (reparable) {
                  return (
                    <button disabled title="Complétez les données manquantes ci-dessus — elles seront enregistrées, puis l'e-mail sera recomposé."
                      style={{ border: 'none', background: '#B8B2A8', color: '#fff', borderRadius: 8, padding: '11px 22px', fontSize: '13.5px', fontWeight: 400, cursor: 'default', fontFamily: 'inherit', display: 'inline-flex', alignItems: 'center', gap: 8 }}>
                      <Paperclip />Complétez d'abord
                    </button>
                  )
                }
                return (
                  <button onClick={confirmSendStageEmail} style={{ border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '11px 22px', fontSize: '13.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', display: 'inline-flex', alignItems: 'center', gap: 8 }}>
                    <Paperclip />{troue ? 'Envoyer quand même' : pvModifie ? "Envoyer l'e-mail modifié" : "Envoyer l'e-mail"}{pvSms?.nom === stagePreview.c.name && pvSms.coche && pvSms.sms?.statut === 'pret' ? ' + SMS' : ''}
                  </button>
                )
              })()}
            </div>
          </div>
        </div>
      )}
      {/* Réponses d'un formulaire — ouverte d'un clic sur une pastille verte. */}
      {/* 255 : au-dessus de la fiche (240), qu'ouvre aussi le lien
          #candidat=…&form=… des e-mails « micro-module validé ». */}
      {apercuAccuseOuvert && <ApercuAccuse onClose={() => setApercuAccuseOuvert(false)} />}
      {answersView && (
        <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex: 255, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16 }}>
          <div onClick={() => setAnswersView(null)} style={{ position: 'absolute', inset: 0, background: 'rgba(34,34,34,.5)', backdropFilter: 'blur(3px)' }} />
          {/* Rendue hors du conteneur .crm-app : la police et la couleur doivent
              être redéclarées ici, comme sur les autres modales flottantes. */}
          <div style={{ position: 'relative', width: 'min(520px, 96vw)', maxHeight: '86vh', overflowY: 'auto', background: '#FFFFFF', borderRadius: 12, padding: '22px 24px 20px', boxShadow: '0 24px 60px rgba(0,0,0,.28)', animation: 'crmUp .22s ease', fontFamily: "'Gotham UI',-apple-system,system-ui,sans-serif", color: '#1C1A17', WebkitFontSmoothing: 'antialiased' }}>
            <button onClick={() => setAnswersView(null)} aria-label="Fermer" style={{ position: 'absolute', top: 12, right: 14, ...closeBtn }}><Close /></button>
            {(() => {
              const lc = s.candidates.find((x) => x.name === answersView.cand)?.lang
              return <CorpsReponses key={answersView.cand + '|' + answersView.set.formId} cand={answersView.cand} set={answersView.set}
                langCandidat={lc === 'nl' || lc === 'en' ? lc : 'fr'} recues={frDateTime(answersView.set.submittedAt)}
                photo={photoDe(answersView.cand)} action={(a) => actionAgenda(answersView.cand, a)} />
            })()}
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
        // Écrire au candidat est un mouvement : le dossier perd son motif
        // « Nouveau » (Parcours → À traiter) et ne glisse pas vers « Dormants ».
        onSent={(nom, parti, canal) => { marquerActivite(nom); if (parti) marquerMailParti(nom); if (canal === 'sms') { smsLu(nom, false); rafraichirFil(nom) } }}
        smsPret={!!settings?.smsConfigured}
        onActiverAnnexes={activerAnnexesEtape}
        onPick={(c: ComposeChoice) => {
          setCompose(null)
          const idx = s.candidates.findIndex((x) => x.name === c.candidate)
          const cc = idx >= 0 ? s.candidates[idx] : null
          if (c.kind === 'stage') {
            if (!cc) return
            const si = clamp(cc.stageIdx, N)
            void sendStageEmail(cc, s.stages[si], si, {
              noEmail: `Renseignez l'e-mail de ${cc.name} dans sa fiche pour lui écrire.`,
              noSmtp: "Connectez l'e-mail (Paramètres → Connexions → E-mail) pour envoyer ce message.",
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
        candidates={s.candidates} stages={s.stages} reminders={reminders} suiviFranchise={sfActif}
        onRun={(c: Command) => {
          const idx = c.candidate ? s.candidates.findIndex((x) => x.name === c.candidate) : -1
          switch (c.kind) {
            case 'fiche': if (idx >= 0) ouvrirParcours(idx); break
            // « Ouvrir l'étape » saute la question du wizard : la décision de
            // venir ici a déjà été prise dans la barre.
            case 'etape': if (idx >= 0) ouvrirParcours(idx); break
            case 'compose': if (c.candidate) setCompose(c.candidate); break
            case 'stop': if (c.candidate) openCandidateStop(c.candidate); break
            // Le rendez-vous se prend sur la fiche : on l'ouvre, et le
            // formulaire avec, pour l'étape que le candidat prépare.
            case 'rendezvous': if (idx >= 0) { const cc = s.candidates[idx]; ouvrirParcours(idx); setRdvForm(rdvPourEtape(cc, etapeRdv(cc, clamp(cc.stageIdx, N)))) } break
            case 'reminderDone': {
              const end = new Date(); end.setHours(23, 59, 59, 999)
              const r = reminders.find((x) => x.candidate === c.candidate && new Date(x.dueAt.replace(' ', 'T')).getTime() <= end.getTime())
              if (r) onReminderDone(r.id)
              break
            }
            case 'goto-atraiter': setPortee('atraiter'); set({ view: 'parcours', openIdx: null, openCand: null }); break
            case 'goto-nouveaux': allerNouveaux(); break
            case 'goto-questionnaires': allerQuestionnaires(); break
            case 'renvoi-etape1': setRenvoiE1(s.view === 'parcours' ? lieuFiltre : ''); break
            case 'goto-parcours': set({ view: 'parcours', openIdx: null, openCand: null }); break
            case 'goto-fichiers': set({ view: 'fichiers', openIdx: null, openCand: null }); break
            case 'goto-newsletters': set({ view: 'newsletters', openIdx: null, openCand: null }); break
            case 'goto-leads': allerLeads(); break
            case 'goto-rendezvous': set({ view: 'rendezvous', openIdx: null, openCand: null }); break
            case 'goto-messagerie': set({ view: 'messagerie', openIdx: null, openCand: null }); break
            case 'goto-locations': set({ view: 'locations', openIdx: null, openCand: null }); break
            case 'goto-analyse': set({ view: 'analyse', openIdx: null, openCand: null }); break
            case 'goto-scouting': set({ view: 'scouting', openIdx: null, openCand: null }); break
            case 'goto-expansion': set({ view: 'expansion', openIdx: null, openCand: null }); break
            case 'goto-retours': set({ view: 'retours', openIdx: null, openCand: null }); break
            case 'goto-commerciaux': set({ view: 'commerciaux', openIdx: null, openCand: null }); break
            case 'goto-agences': setAgDetailMobile(false); set({ view: 'agences', openIdx: null, openCand: null }); break
            case 'goto-biens': set({ view: 'biens', openIdx: null, openCand: null }); break
            case 'goto-reseau': set({ view: 'reseau', openIdx: null, openCand: null }); break
            case 'goto-countdown': set({ view: 'countdown', openIdx: null, openCand: null }); break
            case 'goto-portail': ouvrirPortailFormation(); break
            case 'goto-suivi': void ouvrirSuivi(0); break
            case 'goto-appmobile': set({ view: 'appmobile', openIdx: null, openCand: null }); break
            case 'goto-guides': setGdOnglet('dossiers'); set({ view: 'guides', openIdx: null, openCand: null }); break
            case 'goto-franchises': set({ view: 'franchises', openIdx: null, openCand: null }); break
            case 'goto-contrats': setContratsOnglet('suivi'); set({ view: 'contrats', openIdx: null, openCand: null }); break
            case 'goto-marque': set({ view: 'marque', openIdx: null, openCand: null }); break
            case 'copier-lien': void navigator.clipboard?.writeText(window.location.href).then(() => showFlash(true, `Lien copié : ${window.location.hash || '#/'}`), () => showFlash(false, window.location.href)); break
          }
        }} />

      {/* La fiche candidat — le seul endroit où l'on regarde ET où l'on agit.
          Elle remplace la modale du parcours : deux objets qui répondaient à la
          même question, c'était un de trop. */}
      {!ficheInline && !nomAssistant && ficheEl(false)}
      {/* Sous un assistant, la fiche n'apparaît que sur « Ouvrir la fiche ↗ » ; son ✕ ramène à l'assistant. */}
      {nomAssistant && ficheSurAssistant && (() => { const el = ficheEl(false); return isValidElement(el) ? cloneElement(el as React.ReactElement<FicheProps>, { onClose: () => setFicheSurAssistant(false) }) : null })()}
      {assistantCand && (
        <AssistantCandidat candidates={s.candidates} stages={s.stages} phases={phases} nom={assistantCand} a={dossierAssistant()} couvert={assistantCouvert}
          onCandidat={(n) => { setFicheSurAssistant(false); setAssistantCand(n) }}
          onClose={() => setAssistantCand(null)}
          onFiche={() => setFicheSurAssistant(true)}
          onSuivant={(n) => ouvrirAssistantDossier(n, assistantDepuisFiche.current)} />
      )}
      {/* RENDEZ-VOUS — LE formulaire, d'où qu'on l'ouvre (258 : au-dessus de la
          fiche, de l'aperçu d'e-mail et des réponses au questionnaire). */}
      {rdvForm && (() => {
        const f = rdvForm
        const c = s.candidates.find((x) => x.name === f.candidat)
        return (
          <RendezVousForm
            cible={f.cible} email={c?.email || null} telephone={c?.phone || null} smsPret={!!settings?.smsConfigured} lang={langOf(c?.lang)}
            lieux={settings?.apptLocations ?? []} prevenirParDefaut={f.prevenir ?? true} avertissement={f.avertissement}
            onClose={() => setRdvForm(null)}
            onDone={(msg, r) => {
              setRdvForm(null)
              showFlash(true, msg)
              if (r.candidat) {
                listAppointments(r.candidat).then((x) => { if (ficheNomRef.current === r.candidat) setCandAppts(x.appointments) })
                rafraichirFil(r.candidat)
                marquerActivite(r.candidat)
              }
              f.apres?.(r)
            }}
          />
        )
      })()}
      {/* ARRÊT / CLÔTURE — au-dessus de la fiche (240) : il s'ouvre depuis elle.
          C'était la seule fenêtre capable de prévenir le candidat, mais elle
          s'affichait SOUS la fiche (130) : on cliquait « Arrêter » ailleurs
          et rien ne semblait se passer. */}
      {cd && s.showClosure && (
        <div style={{ position: 'fixed', inset: 0, zIndex: 250, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20 }}>
          <div onClick={() => set({ showClosure: false })} style={{ position: 'absolute', inset: 0, background: 'rgba(34,34,34,.46)', backdropFilter: 'blur(3px)' }} />
          <div style={{ position: 'relative', width: 'min(460px,96vw)', maxHeight: 'calc(100vh - 40px)', overflowY: 'auto', background: '#FFFFFF', borderRadius: 12, boxShadow: '0 24px 60px rgba(0,0,0,.26)', animation: 'crmUp .25s ease' }}>
            <div style={{ padding: '24px 24px 0' }}>
              <span style={{ width: 44, height: 44, borderRadius: 12, background: '#E7F2EA', display: 'flex', alignItems: 'center', justifyContent: 'center', marginBottom: 14 }}><CheckCircle big /></span>
              {/* Arrêter, ou le garder autrement : deux issues à la même
                  question (« on ne le fait plus avancer »). Une seule fenêtre. */}
              {closureKind === 'stop' && closureStep === 'why' && !passeAuSuivi(cd) && (
                <div role="tablist" style={{ display: 'flex', gap: 4, background: '#EDE7DE', borderRadius: 12, padding: 4, marginBottom: 16 }}>
                  {([['arreter', '■ Arrêter', 'Le dossier rejoint les « Arrêtés » du Parcours, avec son motif.'], ['garder', '↻ Le garder autrement', 'Pas de parcours actif pour l’instant, sans couper le lien.']] as const).map(([k, lbl, aide]) => (
                    <button key={k} role="tab" aria-selected={arretMode === k} onClick={() => setArretMode(k)} title={aide}
                      style={{ flex: 1, border: 'none', borderRadius: 8, padding: '9px 10px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', background: arretMode === k ? '#fff' : 'transparent', color: arretMode === k ? (k === 'arreter' ? '#9B2C2C' : ACCENT) : '#7A736A', boxShadow: arretMode === k ? '0 1px 3px rgba(34,34,34,.14)' : 'none' }}>
                      {lbl}
                    </button>
                  ))}
                </div>
              )}
              {/* Fil du wizard : « pourquoi » puis « prévenir ». Sans e-mail
                  connu, le second temps n'existe pas — on ne l'affiche pas. */}
              {cd.email && closureKind === 'stop' && arretMode === 'arreter' && (
                <div style={{ display: 'flex', alignItems: 'center', marginBottom: 14 }}>
                  {([['Pourquoi', closureStep === 'why'], ['Prévenir le candidat', closureStep === 'mail']] as const).map(([lbl, on], i) => (
                    <span key={lbl} style={{ display: 'contents' }}>
                      {i > 0 && <span style={{ flex: 1, height: 1, background: 'rgba(34,34,34,.14)', margin: '0 9px' }} />}
                      <span style={{ display: 'inline-flex', alignItems: 'center', gap: 7, fontSize: '11.5px', fontWeight: 400, whiteSpace: 'nowrap', color: on ? '#1C1A17' : i === 0 ? '#5C5852' : '#B8B2A8' }}>
                        <span style={{ width: 19, height: 19, borderRadius: '50%', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: '10.5px', fontWeight: 400, background: on ? '#9B2C2C' : i === 0 ? '#E7F2EA' : '#E6E0D8', color: on ? '#fff' : i === 0 ? '#1A6629' : '#7A736A' }}>{!on && i === 0 ? '✓' : i + 1}</span>
                        {lbl}
                      </span>
                    </span>
                  ))}
                </div>
              )}
              <div style={{ fontSize: '21px', fontWeight: 400, letterSpacing: '-.01em', marginBottom: 6 }}>{closureStep === 'mail' ? 'Prévenir le candidat' : closureKind === 'abouti' ? 'Clôturer — parcours abouti' : arretMode === 'garder' ? 'Le garder autrement' : 'Arrêter le parcours'}</div>
              <div style={{ fontSize: '13.5px', lineHeight: 1.55, color: '#7A736A', marginBottom: 18 }}>
                {closureKind === 'stop' && arretMode === 'garder'
                  ? <>Le parcours de <b style={{ color: '#1C1A17', fontWeight: 400 }}>{cd.name}</b> reste ouvert à l'étape « {mStage!.name} », sans avancer.</>
                  : <>Le parcours de <b style={{ color: '#1C1A17', fontWeight: 400 }}>{cd.name}</b> sera {closureKind === 'abouti' ? 'clôturé' : 'arrêté'} à l'étape « {mStage!.name} ».</>}
              </div>
              <div style={{ display: closureStep === 'why' ? undefined : 'none' }}>
              {(closureKind === 'abouti' || arretMode === 'arreter') ? (
                <>
                  <label style={{ display: 'block', fontSize: '12px', color: '#7A736A', marginBottom: 6 }}>{closureKind === 'abouti' ? 'Motif *' : "Motif d'arrêt *"}</label>
                  <select className="crm-in" value={s.closureReason} onChange={(e) => set({ closureReason: e.target.value })} style={{ ...drawerInput, fontSize: '13.5px', marginBottom: 14, appearance: 'auto' }}>
                    <option value="">— Choisir un motif —</option>
                    {(settings?.closureReasons?.length ? settings.closureReasons : CLOSURE_REASONS).filter((r) => !(passeAuSuivi(cd) && isSuccessClosure(r))).map((r) => <option key={r} value={r}>{r}</option>)}
                  </select>
                </>
              ) : (
                <div style={{ marginBottom: 14 }}>
                  <div style={{ fontSize: '12px', color: '#7A736A', marginBottom: 6 }}>Que devient ce dossier ? *</div>
                  <div style={{ display: 'flex', flexDirection: 'column', gap: 7 }}>
                    {[...STATUTS_GARDER, ...(cd.leadStatus ? [{ value: GARDER_AUCUN, hint: `Retire « ${cd.leadStatus} » : le parcours continue normalement.` }] : [])].map((r) => {
                      const on = garderStatut === r.value
                      return (
                        <label key={r.value} title={r.hint} style={{ display: 'flex', gap: 10, alignItems: 'flex-start', cursor: 'pointer', background: on ? '#FBF9F5' : '#fff', border: '1px solid ' + (on ? 'rgba(141,29,44,.28)' : 'rgba(34,34,34,.12)'), borderRadius: 11, padding: '9px 12px' }}>
                          <input type="radio" name="garder-statut" checked={on} onChange={() => setGarderStatut(r.value)} style={{ marginTop: 3, accentColor: ACCENT }} />
                          <span style={{ minWidth: 0 }}>
                            <span style={{ fontSize: '13px', fontWeight: 400, color: '#1C1A17' }}>{r.value === GARDER_AUCUN ? 'Aucun statut' : r.value}{r.value === cd.leadStatus ? <span style={{ fontWeight: 400, color: '#7A736A' }}> · actuel</span> : null}</span>
                          </span>
                        </label>
                      )
                    })}
                  </div>
                  <label style={{ display: 'block', fontSize: '12px', color: '#7A736A', margin: '12px 0 6px' }}>Reprendre contact le <span style={{ color: '#B8B2A8' }}>· facultatif, pose un rappel</span></label>
                  <input type="datetime-local" className="crm-in" value={garderQuand} onChange={(e) => setGarderQuand(e.target.value)} style={{ ...drawerInput, fontSize: '13.5px' }} />
                </div>
              )}
              {/* Même assistant ✨ que la zone d'annotations : corrige et met en
                  forme la note de clôture avant l'arrêt du parcours. */}
              <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 6 }}>
                <label style={{ fontSize: '12px', color: '#7A736A' }}>{closureKind === 'stop' && arretMode === 'garder' ? "Ce qu'il faut retenir" : 'Note de clôture'}</label>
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
                  style={{ display: 'inline-flex', alignItems: 'center', gap: 5, marginLeft: 'auto', flex: '0 0 auto', border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '4px 10px', fontSize: '11px', fontWeight: 400, cursor: notePolishing || !s.closureNote.trim() ? 'default' : 'pointer', fontFamily: 'inherit', opacity: notePolishing || !s.closureNote.trim() ? .5 : 1 }}>
                  ✨ {notePolishing ? 'Correction…' : 'Corriger'}
                </button>
              </div>
              <textarea className="crm-in" rows={4} value={s.closureNote} onChange={(e) => set({ closureNote: e.target.value })} placeholder={closureKind === 'stop' && arretMode === 'garder' ? 'Ex. : Projet décalé à 2027, attend la vente de sa maison.' : 'Ex. : Boutique ouverte le 12/09 — dossier complet. Ou : financement refusé par la banque le 03/07.'} style={{ ...drawerInput, fontSize: '13.5px', lineHeight: 1.55, resize: 'vertical' }} />
              </div>
              {cd.email && closureKind === 'stop' && arretMode === 'arreter' && (
                <div style={{ display: closureStep === 'mail' ? undefined : 'none' }}>
                  <div style={{ fontSize: '12.5px', color: '#7A736A', lineHeight: 1.55, marginBottom: 12 }}>
                    Motif retenu : <b style={{ color: '#1C1A17' }}>{s.closureReason || '—'}</b>
                  </div>
                  {/* Ce bandeau dit la langue RÉELLE du texte ci-dessous — il disait
                      « traduit » même quand la traduction avait échoué. */}
                  {langOf(cd.lang) !== 'fr' && (stopTrad === 'echec' && stopMail ? (
                    <div role="alert" style={{ fontSize: '12px', lineHeight: 1.5, color: '#9B2C2C', background: '#FBEEEF', border: '1px solid rgba(155,44,44,.3)', borderRadius: 10, padding: '8px 11px', marginBottom: 12 }}>
                      ⚠ Langue du candidat : <b>{nomLangue(cd.lang)}</b>. Pas de version ni de traduction automatique : <b>le texte ci-dessous est en français.</b>{' '}
                      {stopEnFrancais ? <>Réécrivez-le en {nomLangue(cd.lang)} (il ne partira pas tel quel), ou décochez l'e-mail.{' '}
                        <button type="button" onClick={() => setStopFr(null)} style={{ border: 'none', background: 'none', padding: 0, color: '#9B2C2C', fontWeight: 400, textDecoration: 'underline', cursor: 'pointer', fontFamily: 'inherit', fontSize: '12px' }}>Il lit le français : l'envoyer tel quel</button></>
                        : <>Vérifiez qu'il est bien dans sa langue avant l'envoi.</>}
                    </div>
                  ) : (
                    <div style={{ fontSize: '12px', color: '#2E5E8C', background: '#EEF3FA', border: '1px solid rgba(46,94,140,.22)', borderRadius: 10, padding: '8px 11px', marginBottom: 12 }}>
                      Langue du candidat : <b>{nomLangue(cd.lang)}</b> — {stopTrad === 'encours' ? `traduction du modèle en ${nomLangue(cd.lang)}…`
                        : stopTrad === 'fixe' ? `modèle dans sa version en ${nomLangue(cd.lang)}.`
                          : stopTrad === 'ia' ? 'traduit automatiquement, à relire.'
                            : `écrivez-lui en ${nomLangue(cd.lang)}.`}
                    </div>
                  ))}
                  <label style={{ display: 'flex', alignItems: 'center', gap: 9, fontSize: '13px', color: '#1C1A17', fontWeight: 400, cursor: 'pointer' }}>
                    <input type="checkbox" checked={stopMail} onChange={(e) => setStopMail(e.target.checked)} style={{ width: 15, height: 15, accentColor: ACCENT }} />
                    Envoyer un e-mail d'information au candidat
                  </label>
                  {stopMail && (
                    <div style={{ marginTop: 10, display: 'flex', flexDirection: 'column', gap: 8 }}>
                      <select className="crm-in" value={stopTpl} onChange={(e) => void pickStopTemplate(e.target.value)} style={{ ...drawerInput, fontSize: '13px', appearance: 'auto' }}>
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
            <div style={{ display: 'flex', flexWrap: 'wrap', gap: 10, padding: '18px 24px 22px' }}>
              <button onClick={() => closureStep === 'mail' ? setClosureStep('why') : set({ showClosure: false })} style={{ flex: '0 0 auto', border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '12px 20px', fontSize: '13.5px', fontWeight: 400, cursor: 'pointer' }}>{closureStep === 'mail' ? '‹ Retour' : 'Annuler'}</button>
              {/* Sans e-mail connu, il n'y a rien à préparer : on confirme
                  directement depuis le premier écran. */}
              {closureKind === 'stop' && arretMode === 'garder'
                ? <button className="crm-cta" onClick={() => void confirmGarder()} disabled={!garderStatut} style={{ flex: 1, background: garderStatut ? ACCENT : '#B8B2A8', color: '#fff', border: 'none', borderRadius: 8, padding: 12, fontSize: '13.5px', fontWeight: 400, cursor: garderStatut ? 'pointer' : 'default' }}>{garderQuand ? 'Enregistrer et poser le rappel' : 'Enregistrer'}</button>
                : closureStep === 'why' && cd.email && closureKind === 'stop'
                // Deux issues dès le premier écran (client, oct. 2026 : « la
                // possibilité d'arrêter le parcours en n'envoyant pas de
                // mail ») : arrêter tout de suite, sans rien envoyer, ou
                // préparer l'e-mail au candidat.
                ? <>
                    <button onClick={() => void confirmClosure({ sansMail: true })} disabled={!s.closureReason.trim()} title="Le dossier est arrêté avec son motif et sa note ; le candidat ne reçoit rien." style={{ flex: '1 1 auto', border: '1px solid ' + (s.closureReason.trim() ? 'rgba(155,44,44,.45)' : 'transparent'), background: '#EDE7DE', color: s.closureReason.trim() ? '#9B2C2C' : '#B8B2A8', borderRadius: 8, padding: '12px 16px', fontSize: '13.5px', fontWeight: 400, cursor: s.closureReason.trim() ? 'pointer' : 'default', whiteSpace: 'nowrap' }}>Arrêter sans e-mail</button>
                    <button className="crm-cta" onClick={() => { suggestStopTemplate(s.closureReason); setClosureStep('mail') }} disabled={!s.closureReason.trim()} style={{ flex: '1 1 auto', background: s.closureReason.trim() ? '#1C1A17' : '#B8B2A8', color: '#fff', border: 'none', borderRadius: 8, padding: '12px 16px', fontSize: '13.5px', fontWeight: 400, cursor: s.closureReason.trim() ? 'pointer' : 'default', whiteSpace: 'nowrap' }}>E-mail au candidat →</button>
                  </>
                : (() => { const bloque = !s.closureReason.trim() || (closureKind === 'stop' && stopMail && !!cd.email && (stopEnFrancais || stopTrad === 'encours')); return <button className="crm-cta" onClick={() => void confirmClosure()} disabled={bloque} title={stopEnFrancais ? `Le texte est encore en français : réécrivez-le en ${nomLangue(cd.lang)}` : undefined} style={{ flex: 1, background: !bloque ? (closureKind === 'abouti' ? '#1A6629' : '#9B2C2C') : '#B8B2A8', color: '#fff', border: 'none', borderRadius: 8, padding: 12, fontSize: '13.5px', fontWeight: 400, cursor: !bloque ? 'pointer' : 'default', transition: 'filter .2s' }}>{closureKind === 'abouti' ? 'Clôturer le dossier' : stopMail && cd.email ? "Arrêter & envoyer l'e-mail" : "Arrêter sans e-mail"}</button> })()}
            </div>
          </div>
        </div>
      )}
      {addOpen && (
        <AddCandidateModal
          campaigns={campaigns}
          stages={s.stages}
         
          zones={[...new Set(s.opportunities.filter((o) => !o.archived).map(oppName))]}
          onClose={() => setAddOpen(false)}
          onCreated={(c, envoyerMail) => { setAddOpen(false); apresCreation(c, envoyerMail) }}
        />
      )}
      {/* Le même formulaire, ouvert depuis l'écran Leads : prérempli, il
          complète la fiche du lead ou crée celle d'un lead sans e-mail. */}
      {formLead && (
        <AddCandidateModal
          key={formLead.leadId}
          campaigns={campaigns}
          stages={s.stages}
          zones={[...new Set([...lieuxActifs.map((o) => o.label), ...(formLead.initial.zone ? [formLead.initial.zone] : [])])]}
          lead={formLead}
          lieux={lieuxActifs}
          existe={(em) => { const i = indexParEmail(s.candidates, em); return i >= 0 ? s.candidates[i].name : null }}
          onClose={() => setFormLead(null)}
          onCreated={(c, envoyerMail) => {
            const id = formLead.leadId
            setFormLead(null)
            apresCreation(c, envoyerMail, true)
            // Le lead « sans e-mail » a maintenant sa fiche : il quitte « À rappeler ».
            if (c.email) void metaLierLead(id, c.email).then(() => setJournalTick((t) => t + 1))
          }}
          onCompleted={(v) => completerLead(formLead, v)}
        />
      )}
      {/* Case « Appels aux franchisés » : franchisés proposés, envoi, avis — la case se coche avec eux. */}
      {fvOuvert && (() => {
        const c = s.candidates.find((x) => x.name === fvOuvert)
        const mobile = smsMobile(e164(c?.phone ?? ''))
        return (
          <AppelsFranchises key={fvOuvert} nom={fvOuvert} aMail={!!c?.email?.trim()} aMobile={mobile}
            onFermer={() => setFvOuvert(null)} onFlash={showFlash}
            onMaj={(d) => {
              const n = fvOuvert
              const t = { n: d.appels.length, oui: 0, bon: 0, creuser: 0, reserve: 0 }
              for (const a of d.appels) { if (a.appel === 'oui') t.oui++; if (a.avis) t[a.avis]++ }
              set((st) => ({ candidates: st.candidates.map((x) => (x.name === n ? { ...x, fvAppels: t } : x)) }))
              rafraichirFil(n)
            }} />
        )
      })()}
      {renvoiForm && cd && (
        <RenvoiQuestionnaire key={cd.name + renvoiForm.fid} cand={cd} formId={renvoiForm.fid} nom={renvoiForm.nom}
          smsPret={!!settings?.smsConfigured} mailPret={!!settings?.smtpConfigured}
          onClose={() => setRenvoiForm(null)} onFlash={showFlash} onFait={() => rafraichirFil(cd.name)} />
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
          : !smsPret ? 'Le SMS n’est pas connecté (Paramètres → Connexions).'
            : !tpl ? `Aucun texte court sur « ${stg.name} » — rédigez-le dans Paramètres → Étapes.` : ''
        const hasForm = stageModules.some((m) => m.stageIdx === resendIdx && m.enabled && m.moduleKey === 'questionnaire' && Number((m.config as { formId?: number } | null)?.formId ?? 0) > 0)
        return (
          <StageResendModal
            candidate={cd.name} stageName={stg.name} hasForm={hasForm} hasShortText={!!tpl}
            // Étape 1 : SMS décoché au renvoi (maquette C) — le premier e-mail a
            // déjà eu son SMS « je viens de vous envoyer un e-mail ».
            defaults={{ email: stg.notifyEmail !== false, sms: resendIdx === 0 ? false : !!stg.notifySms, whatsapp: !!stg.notifyWhatsapp }}
            caps={{
              email: !cd.email ? { ok: false, raison: `Aucune adresse e-mail sur la fiche de ${cd.name}.` }
                : !settings?.smtpConfigured ? { ok: false, raison: 'L’e-mail n’est pas connecté (Paramètres → Connexions → E-mail).' }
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
      {/* Bascule contact → candidat : on change de mode de travail, pas
          seulement de statut. Un bandeau discret le dirait mal ; on s'arrête
          une seconde pour l'annoncer, et on propose la suite. */}
      {bascule && (
        <div style={{ position: 'fixed', inset: 0, zIndex: 240, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20 }}>
          <div onClick={() => setBascule(null)} style={{ position: 'absolute', inset: 0, background: 'rgba(0,0,0,.5)', backdropFilter: 'blur(2px)' }} />
          <div style={{ position: 'relative', width: 'min(460px, 94vw)', background: '#FFFFFF', borderRadius: 12, padding: '26px 26px 22px', boxShadow: '0 24px 60px rgba(0,0,0,.34)', animation: 'crmUp .22s ease', textAlign: 'center' }}>
            <div style={{ width: 46, height: 46, borderRadius: '50%', background: '#E7F2EA', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', marginBottom: 12 }}>
              <CheckCircle big />
            </div>
            <div style={{ fontSize: '10.5px', letterSpacing: '.18em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400, marginBottom: 6 }}>Contact → Candidat</div>
            <div style={{ fontSize: '20px', fontWeight: 400, letterSpacing: '-.01em', marginBottom: 8 }}>{bascule.name} devient candidat</div>
            <p style={{ fontSize: '13px', color: '#5C5852', lineHeight: 1.6, margin: '0 0 18px' }}>
              Parcours guidé à partir de « {bascule.stage} ».
            </p>
            <div style={{ display: 'flex', gap: 10 }}>
              <button onClick={() => setBascule(null)} style={{ flex: '0 0 auto', border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '12px 20px', fontSize: '13.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>Rester ici</button>
              <button className="crm-cta" onClick={() => { setBascule(null); set({ view: 'parcours' }) }} style={{ flex: 1, border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '13px 18px', fontSize: '14px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>Voir le parcours →</button>
            </div>
          </div>
        </div>
      )}
      {flash && (
        <div onClick={() => setFlash(null)} className="crm-flash" style={{ position: 'fixed', left: '50%', bottom: 24, transform: 'translateX(-50%)', zIndex: 300, maxWidth: 'min(560px, 92vw)', background: flash.ok ? '#12321F' : '#3A1417', color: '#fff', borderRadius: 12, padding: '13px 18px', fontSize: '13.5px', fontWeight: 400, lineHeight: 1.5, boxShadow: '0 12px 32px rgba(0,0,0,.28)', cursor: 'pointer', display: 'flex', alignItems: 'flex-start', gap: 10, animation: 'crmUp .2s ease' }}>
          <span style={{ flex: '0 0 auto', marginTop: 1 }}>{flash.ok ? '✓' : '⚠'}</span>
          <span>{flash.msg}</span>
        </div>
      )}
      {staleConflict ? (
        /* 280 : la fiche (240) et ses fenêtres (250-260) sont l'endroit où l'on
           travaille ; un conflit d'enregistrement caché dessous laissait
           continuer à saisir des modifications qui ne partaient plus. */
        <div className="crm-flash" style={{ position: 'fixed', right: 20, bottom: 20, zIndex: 280, maxWidth: 'min(420px, 92vw)', background: '#3A1417', color: '#fff', borderRadius: 12, padding: '13px 16px', fontSize: '13px', lineHeight: 1.55, boxShadow: '0 12px 32px rgba(0,0,0,.28)' }}>
          <div style={{ fontWeight: 400, marginBottom: 4 }}>⚠ Un autre consultant a enregistré</div>
          <div style={{ opacity: .88 }}>Enregistrement automatique suspendu. Recharger fera perdre vos modifications non enregistrées.</div>
          <button onClick={reloadAfterConflict} style={{ marginTop: 10, background: '#fff', color: '#3A1417', border: 0, borderRadius: 8, padding: '7px 13px', fontSize: '12.5px', fontWeight: 400, fontFamily: 'inherit', cursor: 'pointer' }}>Recharger l'état du serveur</button>
        </div>
      ) : saveErr && (
        <div title="Vérifiez votre connexion — vos dernières modifications ne sont pas sauvegardées." className="crm-flash" style={{ position: 'fixed', right: 20, bottom: 20, zIndex: 280, display: 'inline-flex', alignItems: 'center', gap: 8, background: '#3A1417', color: '#fff', borderRadius: 8, padding: '9px 15px', fontSize: '12.5px', fontWeight: 400, boxShadow: '0 8px 24px rgba(0,0,0,.28)' }}>
          <span style={{ width: 7, height: 7, borderRadius: '50%', background: '#E38A3C', flex: '0 0 auto' }} />
          Non enregistré
        </div>
      )}
    </>
  )
}


/* ===== rendez-vous requis par l'étape (alimente le Module 5 + Google Agenda) ===== */

/**
 * Modale de validation d'un rendez-vous (#8) — toute date ajoutée y passe.
 * Enregistre : date, heure, lieu, lien visioconférence, personne d'accueil et
 * son téléphone ; le type de rendez-vous est obligatoire (#7). Ces données
 * alimentent les variables des modèles ({rdv_date}, {rdv_heure}, {rdv_type}…)
 * et déclenchent l'e-mail automatique à la personne d'accueil (#9).
 */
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
  const ruby = '#8D1D2C', mut = '#7A736A', faint = '#B8B2A8', rule = '1px solid rgba(34,34,34,.14)'
  const h2: React.CSSProperties = { fontSize: '11px', fontWeight: 400, textTransform: 'uppercase', letterSpacing: '.18em', color: ruby, borderBottom: rule, paddingBottom: 6, margin: '26px 0 12px' }
  const badge = (priv: boolean): React.CSSProperties => ({ display: 'inline-block', fontSize: '9px', fontWeight: 400, letterSpacing: '.08em', textTransform: 'uppercase', borderRadius: 8, padding: '1px 8px', color: priv ? ruby : '#1A6629', border: '1px solid ' + (priv ? 'rgba(141,29,44,.35)' : 'rgba(26,102,41,.35)') })
  const now = new Date(); const pp = (n: number) => String(n).padStart(2, '0')
  return (
    <div className="crm-print crm-sv" style={{ fontSize: '13px', lineHeight: 1.55, color: '#1C1A17' }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', borderBottom: '3px solid ' + ruby, paddingBottom: 14, marginBottom: 18 }}>
        {/* Logo officiel (demande client) — le même que le CRM et les e-mails. */}
        <img src="img/logo.png" alt="L'Atelier By" style={{ width: 150, height: 'auto', display: 'block' }} />
        <div style={{ textAlign: 'right', fontSize: '10.5px', color: mut, lineHeight: 1.6 }}>Document interne — recrutement franchise<br />Imprimé le {pp(now.getDate())}/{pp(now.getMonth() + 1)}/{now.getFullYear()} à {pp(now.getHours())}h{pp(now.getMinutes())}{printedBy ? ` par ${printedBy}` : ''}</div>
      </div>
      <div style={{ fontSize: '24px', fontWeight: 400, letterSpacing: '-.01em', marginBottom: 4 }}>Document de suivi — {cd.name}</div>
      <div style={{ fontSize: '13px', color: mut, marginBottom: 18 }}>Étape actuelle : <b style={{ color: '#1C1A17' }}>{csidx + 1}/{stages.length} · {stg.name}</b>{cd.zone ? <> · {cd.zone}</> : null}</div>
      <div className="sv-item" style={{ display: 'grid', gridTemplateColumns: 'repeat(4,1fr)', gap: '8px 16px', background: '#FBF9F5', border: rule, borderRadius: 10, padding: '12px 16px', marginBottom: 8 }}>
        {([['Téléphone', cd.phone || '—'], ['E-mail', cd.email || '—'], ['Localisation', cd.zone || '—'], ['Encodé le', fmtD(cd.createdAt) || '—']] as const).map(([k, v]) => (
          <div key={k}><div style={{ fontSize: '9px', textTransform: 'uppercase', letterSpacing: '.14em', color: mut }}>{k}</div><div style={{ fontWeight: 400 }}>{v}</div></div>
        ))}
      </div>
      <div className="sv-h" style={h2}>1. Étape actuelle &amp; documents</div>
      <div className="sv-item" style={{ display: 'flex', alignItems: 'center', gap: 14, border: rule, borderLeft: '4px solid ' + ruby, borderRadius: 8, padding: '12px 16px', marginBottom: 10 }}>
        <span style={{ width: 34, height: 34, borderRadius: '50%', background: ruby, color: '#fff', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '15px', fontWeight: 400, flex: '0 0 auto' }}>{csidx + 1}</span>
        <div>
          <div style={{ fontSize: '16px', fontWeight: 400 }}>{stg.name}</div>
          <div style={{ fontSize: '12px', color: mut }}>{cd.waiting ? 'En attente' : 'En cours'}{appt ? <> · rendez-vous le {fmtD(appt.startsAt)}{appt.location ? ` — ${appt.location}` : ''}</> : null}</div>
        </div>
      </div>
      {stg.docs.length === 0 && <div style={{ fontSize: '12px', color: faint }}>Aucun document requis à cette étape.</div>}
      {stg.docs.map((d, i) => { const ds = cd.docState[csidx + '|' + d.name]; const ok = !!(ds && ds.received); return (
        <div key={i} style={{ display: 'flex', alignItems: 'baseline', gap: 8, padding: '5px 0', borderBottom: '1px dotted rgba(34,34,34,.14)', fontSize: '12.5px' }}>
          <span style={{ color: ok ? '#1A6629' : ruby, fontWeight: 400 }}>{ok ? '✓' : '✕'}</span>
          <span style={{ flex: 1 }}>{d.name} <span style={{ fontSize: '9px', color: d.required && stg.blocking ? ruby : mut, border: '1px solid ' + (d.required && stg.blocking ? 'rgba(141,29,44,.4)' : 'rgba(34,34,34,.18)'), borderRadius: 8, padding: '0 7px', textTransform: 'uppercase', letterSpacing: '.06em', fontWeight: d.required && stg.blocking ? 400 : 400 }}>{d.required ? (stg.blocking ? 'requis · bloquant' : 'requis') : 'facultatif'}</span></span>
          <span style={{ color: mut, fontSize: '11px' }}>{ok ? ds.file : 'manquant'}</span>
        </div>
      ) })}
      {/* Étape SUIVANTE : nom, caractère bloquant et documents à prévoir. */}
      {csidx + 1 < stages.length && (() => { const nxt = stages[csidx + 1]; return (
        <>
          <div className="sv-item" style={{ display: 'flex', alignItems: 'center', gap: 14, border: rule, borderRadius: 8, padding: '10px 16px', margin: '14px 0 8px', background: '#FBF9F5' }}>
            <span style={{ width: 34, height: 34, borderRadius: '50%', background: '#E6E0D8', color: '#5C5852', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '15px', fontWeight: 400, flex: '0 0 auto' }}>{csidx + 2}</span>
            <div>
              <div style={{ fontSize: '14px', fontWeight: 400 }}>Étape suivante : {nxt.name} {nxt.blocking && <span style={{ fontSize: '9px', color: ruby, border: '1px solid rgba(141,29,44,.4)', borderRadius: 8, padding: '0 7px', textTransform: 'uppercase', letterSpacing: '.06em', fontWeight: 400, verticalAlign: '2px' }}>étape bloquante</span>}</div>
              <div style={{ fontSize: '11px', color: mut }}>{nxt.needsAppointment ? 'Rendez-vous requis · ' : ''}{nxt.docs.length ? `${nxt.docs.length} document(s) à prévoir` : 'aucun document à prévoir'}</div>
            </div>
          </div>
          {nxt.docs.map((d, i) => { const ds = cd.docState[(csidx + 1) + '|' + d.name]; const ok = !!(ds && ds.received); return (
            <div key={'n' + i} style={{ display: 'flex', alignItems: 'baseline', gap: 8, padding: '5px 0', borderBottom: '1px dotted rgba(34,34,34,.14)', fontSize: '12.5px' }}>
              <span style={{ color: ok ? '#1A6629' : faint, fontWeight: 400 }}>{ok ? '✓' : '○'}</span>
              <span style={{ flex: 1 }}>{d.name} <span style={{ fontSize: '9px', color: d.required && nxt.blocking ? ruby : mut, border: '1px solid ' + (d.required && nxt.blocking ? 'rgba(141,29,44,.4)' : 'rgba(34,34,34,.18)'), borderRadius: 8, padding: '0 7px', textTransform: 'uppercase', letterSpacing: '.06em', fontWeight: d.required && nxt.blocking ? 400 : 400 }}>{d.required ? (nxt.blocking ? 'requis · bloquant' : 'requis') : 'facultatif'}</span></span>
              <span style={{ color: mut, fontSize: '11px' }}>{ok ? ds.file : 'à prévoir'}</span>
            </div>
          ) })}
        </>
      ) })()}
      <div className="sv-h" style={h2}>2. Fil des annotations (publiques &amp; privées)</div>
      {cd.notes.length === 0 && <div style={{ fontSize: '12px', color: faint }}>Aucune annotation.</div>}
      {cd.notes.map((n, i) => (
        <div key={i} className="sv-item" style={{ border: rule, borderRadius: 8, padding: '10px 14px', marginBottom: 8 }}>
          <div style={{ display: 'flex', alignItems: 'baseline', gap: 8, marginBottom: 4, fontSize: '11px', color: mut, flexWrap: 'wrap' }}>
            <b style={{ color: '#1C1A17', fontSize: '12.5px' }}>{n.author}</b><span style={{ color: faint }}>{n.date}</span>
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
        <div key={i} className="sv-item" style={{ display: 'flex', alignItems: 'baseline', gap: 8, padding: '6px 0', borderBottom: '1px dotted rgba(34,34,34,.14)', fontSize: '12.5px' }}>
          <span style={{ fontSize: '9px', fontWeight: 400, letterSpacing: '.08em', textTransform: 'uppercase', color: m.direction === 'sortant' ? ruby : '#1A6629', flex: '0 0 44px' }}>{m.direction === 'sortant' ? 'Envoyé' : 'Reçu'}</span>
          <b style={{ flex: 1, color: '#1C1A17' }}>{m.subject || '(sans objet)'}</b>
          <span style={{ color: mut, fontSize: '11px', flex: '0 0 auto' }}>{fmtD(m.createdAt)}</span>
        </div>
      ))}
      <div className="sv-h" style={h2}>4. Documents annexes du dossier</div>
      {annexes.length === 0 && <div style={{ fontSize: '12px', color: faint }}>Aucune annexe.</div>}
      {annexes.map((d) => (
        <div key={d.id} style={{ display: 'flex', gap: 8, padding: '5px 0', borderBottom: '1px dotted rgba(34,34,34,.14)', fontSize: '12.5px' }}>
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
      <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 20, borderBottom: '2px solid #1C1A17', paddingBottom: 16, marginBottom: 24 }}>
        <div>
          <div style={{ fontSize: '11px', letterSpacing: '.2em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400, marginBottom: 8 }}>L'Atelier By · Dossier candidat</div>
          <div style={{ fontSize: '26px', letterSpacing: '-.01em' }}>{cd.name}</div>
          <div style={{ fontSize: '13px', color: '#5C5852', marginTop: 4 }}>{cd.zone || PENDING_ZONE} · Étape {csidx + 1}/{N} — {stages[csidx].name}</div>
        </div>
        <div style={{ textAlign: 'right', fontSize: '12px', color: '#7A736A' }}>Édité le {today()}</div>
      </div>
      {candClosed && (() => {
        const ok = isSuccessClosure(cd.closureReason)
        const stopName = stages[stopStage(cd)]?.name
        return (
        <div style={{ border: `1px solid ${ok ? 'rgba(26,102,41,.3)' : 'rgba(155,44,44,.3)'}`, borderRadius: 10, padding: '14px 16px', marginBottom: 24 }}>
          <div style={{ fontSize: '12px', fontWeight: 400, letterSpacing: '.06em', textTransform: 'uppercase', color: ok ? '#1A6629' : '#9B2C2C', marginBottom: 6 }}>{ok ? 'Dossier clôturé' : 'Parcours arrêté'} · {cd.closedDate}{cd.closureReason ? ' — ' + cd.closureReason : ''}</div>
          <div style={{ fontSize: '12px', color: '#5C5852', marginBottom: cd.closureNote ? 6 : 0 }}>{stopName ? `Arrêté à l'étape « ${stopName} »` : ''}{cd.closedBy ? ` · par ${cd.closedBy}` : ''}</div>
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
          <div style={{ pageBreakInside: 'avoid', border: '1px solid rgba(34,34,34,.15)', borderRadius: 10, padding: '14px 16px', marginBottom: 24 }}>
            <div style={{ fontSize: '12px', fontWeight: 400, letterSpacing: '.06em', textTransform: 'uppercase', color: '#5C5852', marginBottom: 10 }}>Annotations du dossier</div>
            {groups.map((g, gi) => (
              <div key={gi} style={{ marginTop: gi ? 12 : 0 }}>
                <div style={{ fontSize: '11px', fontWeight: 400, color: '#8D1D2C', marginBottom: 4 }}>{g.title}</div>
                {g.notes.map((n, ni) => (
                  <div key={ni} style={{ padding: '6px 0', borderTop: ni ? '1px dotted rgba(34,34,34,.12)' : 'none' }}>
                    <div style={{ fontSize: '11.5px', color: '#7A736A', marginBottom: 2 }}>
                      {n.author}{n.date ? ' · ' + n.date : ''}{n.private ? ' · privée (interne)' : ''}{n.starred ? ' · ★ épinglée' : ''}
                    </div>
                    <div style={{ fontSize: '13px', lineHeight: 1.5, color: '#5C5852' }}>{n.text}</div>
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
              <div style={{ display: 'flex', alignItems: 'baseline', gap: 12, borderBottom: '1px solid rgba(34,34,34,.15)', paddingBottom: 8, marginBottom: 12 }}>
                <span style={{ fontSize: '16px', fontWeight: 400 }}>Étape {i + 1} — {stg.name}</span>
                <span style={{ flex: 1 }} />
                <span style={{ fontSize: '11px', fontWeight: 400, letterSpacing: '.08em', textTransform: 'uppercase', color: stColor }}>{statusText}</span>
              </div>
              <div style={{ fontSize: '12px', color: '#7A736A', marginBottom: 4 }}>E-mail type — objet</div>
              <div style={{ fontSize: '13.5px', fontWeight: 400, marginBottom: 12 }}>{stg.subject}</div>
              {stg.docs.length > 0 && (
                <>
                  <div style={{ fontSize: '12px', color: '#7A736A', marginBottom: 6 }}>Documents</div>
                  {docs.map((d, di) => (
                    <div key={di} style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '6px 0', borderBottom: '1px dotted rgba(34,34,34,.14)' }}>
                      <span style={{ fontSize: '13px', fontWeight: 400, flex: 1 }}>{d.name} <span style={{ fontWeight: 400, color: '#7A736A' }}>· {d.required ? 'Requis' : 'Facultatif'}</span></span>
                      {d.received && <span style={{ fontSize: '12px', color: '#5C5852' }}>{d.fileName}</span>}
                      <span style={{ fontSize: '11px', fontWeight: 400, color: d.received ? '#1A6629' : '#8D1D2C', border: '1px solid ' + (d.received ? 'rgba(26,102,41,.3)' : 'rgba(141,29,44,.3)'), borderRadius: 8, padding: '2px 9px' }}>{d.statusLabel}</span>
                    </div>
                  ))}
                </>
              )}
            </div>
            {attached.map((a, ai) => (
              <div key={ai} style={{ pageBreakBefore: 'always', border: '1.5px solid #1C1A17', borderRadius: 12, minHeight: '220mm', display: 'flex', flexDirection: 'column', alignItems: 'center', justifyContent: 'center', textAlign: 'center', padding: 40 }}>
                <div style={{ fontSize: '11px', letterSpacing: '.2em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400, marginBottom: 18 }}>Pièce jointe — Étape {i + 1} · {stg.name}</div>
                <svg width="56" height="56" viewBox="0 0 24 24" fill="none" stroke="#8D1D2C" strokeWidth={1.4} strokeLinecap="round" strokeLinejoin="round" style={{ marginBottom: 18 }}><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><path d="M14 2v6h6" /></svg>
                <div style={{ fontSize: '22px', letterSpacing: '-.01em', marginBottom: 8 }}>{a.name}</div>
                <div style={{ fontSize: '14px', color: '#5C5852' }}>{a.fileName}</div>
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
/** Les deux vues de l'onglet Emplacements : qui vise quoi · gérer les lieux. */
function VuesLieux({ vue, onVue }: { vue: 'locations' | 'emplacements'; onVue: (v: 'locations' | 'emplacements') => void }) {
  return (
    <div role="tablist" style={{ display: 'inline-flex', gap: 4, background: '#EDE7DE', borderRadius: 8, padding: 4, marginBottom: 18 }}>
      {([['locations', 'Carte des emplacements'], ['emplacements', 'Gérer les emplacements']] as const).map(([k, lbl]) => (
        <button key={k} role="tab" aria-selected={vue === k} onClick={() => onVue(k)}
          style={{ border: 'none', cursor: 'pointer', fontFamily: 'inherit', fontSize: '13px', fontWeight: 400, borderRadius: 8, padding: '7px 16px', background: vue === k ? '#fff' : 'transparent', color: vue === k ? '#1C1A17' : '#7A736A', boxShadow: vue === k ? '0 1px 2px rgba(0,0,0,.08)' : 'none' }}>
          {lbl}
        </button>
      ))}
    </div>
  )
}

const eyebrow: React.CSSProperties = { fontSize: '11px', letterSpacing: '.22em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400, margin: '0 0 10px' }
const h1: React.CSSProperties = { fontWeight: 400, fontSize: '32px', lineHeight: 1.1, letterSpacing: '-.02em', margin: 0 }

/** Un dossier sans rappel et immobile depuis ce délai est tenu pour dormant. */
const JOURS_DORMANT = 30

/** Badge du motif « À traiter » sur la ligne du Parcours. Les règles vivent
 *  dans `data.ts` (`motifATraiter`) ; ici, seulement l'habit. Largeur fixe,
 *  taillée pour « Rappel 23:59 » (≈ 71 px en Gotham Black 10,5), le plus
 *  long : un rappel dû plus tard dans la journée affiche son heure à la place
 *  de « Rappel échu », qu'il n'est pas encore. */
/** Habit commun des badges d'une ligne du Parcours (client, oct. 2026 :
 *  « en rectangle avec coins arrondis ») : même hauteur, même coin, la largeur
 *  de sa colonne — les badges restent alignés d'une ligne à l'autre. */
const BADGE_LIGNE: React.CSSProperties = {
  display: 'inline-flex', alignItems: 'center', justifyContent: 'center', width: '100%', height: 20, boxSizing: 'border-box',
  borderRadius: 6, fontSize: '10.5px', fontWeight: 400, whiteSpace: 'nowrap', overflow: 'hidden', padding: '0 4px',
}

const MOTIF_BADGE: Record<MotifATraiter, { label: string; bg: string; fg: string }> = {
  // « À appeler » (c'était « Nouveau ») : le mot « Nouveau » est le badge
  // abricot de la colonne Fraîcheur, qui dure jusqu'à la 2e étape.
  nouveau: { label: 'À appeler', bg: '#FBEEEF', fg: '#9B2C2C' },
  // Il a répondu par SMS (maquette validée, oct. 2026) — bleu, comme la bulle.
  sms: { label: '💬 Réponse SMS', bg: '#EEF3FA', fg: '#2E5E8C' },
  // Premier e-mail (maquette B, oct. 2026) : revenu (adresse refusée) ou jamais parti.
  revenu: { label: 'Mail revenu', bg: '#9B2C2C', fg: '#fff' },
  // Son dernier SMS n'est jamais arrivé sur son téléphone (accusé de l'opérateur).
  sms_ko: { label: 'SMS non reçu', bg: '#FBEEEF', fg: '#9B2C2C' },
  rien_recu: { label: 'Rien reçu', bg: '#FBEEEF', fg: '#9B2C2C' },
  rappel: { label: 'Rappel échu', bg: '#FBF1E4', fg: '#8A5A12' },
  bloque: { label: 'Bloqué', bg: '#EFEDF6', fg: '#4B3F7A' },
  sans_email: { label: 'Sans e-mail', bg: '#EDE7DE', fg: '#5C5852' },
}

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
const sectionLabel: React.CSSProperties = { fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400 }
const overlay: React.CSSProperties = { position: 'absolute', inset: 0, background: 'rgba(34,34,34,.34)', backdropFilter: 'blur(2px)' }
const drawerPanel: React.CSSProperties = { position: 'absolute', top: 0, right: 0, bottom: 0, width: 'min(1020px,94vw)', background: '#FFFFFF', boxShadow: '-16px 0 40px rgba(0,0,0,.14)', overflowY: 'auto', animation: 'crmSlide .28s ease' }
const drawerHead: React.CSSProperties = { position: 'sticky', top: 0, zIndex: 2, background: 'rgba(252,251,248,.94)', backdropFilter: 'blur(10px)', borderBottom: '1px solid rgba(34,34,34,.08)', padding: '20px 24px', display: 'flex', justifyContent: 'space-between', gap: 14 }
const drawerLabel: React.CSSProperties = { display: 'block', fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400, marginBottom: 8 }
const drawerInput: React.CSSProperties = { width: '100%', boxSizing: 'border-box', border: '1px solid rgba(34,34,34,.14)', background: '#fff', borderRadius: 10, padding: '11px 13px', color: '#1C1A17', outline: 'none', transition: 'border-color .2s' }
const closeBtn: React.CSSProperties = { width: 34, height: 34, flex: '0 0 auto', borderRadius: 8, border: '1px solid transparent', background: '#EDE7DE', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center' }
const arrowBtn = (dis: boolean): React.CSSProperties => ({ width: 26, height: 18, borderRadius: 8, border: '1px solid transparent', background: '#EDE7DE', cursor: dis ? 'default' : 'pointer', color: dis ? '#E6E0D8' : '#7A736A', display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 0 })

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
        <span aria-hidden="true" style={{ position: 'absolute', left: 11, top: '50%', transform: 'translateY(-50%)', fontSize: '13px', color: '#7A736A', pointerEvents: 'none' }}>🔎</span>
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
            style={{ position: 'absolute', right: 6, top: '50%', transform: 'translateY(-50%)', border: 'none', background: 'none', color: '#7A736A', fontSize: '15px', cursor: 'pointer', padding: '4px 7px', fontFamily: 'inherit' }}>✕</button>
        )}
      </div>
      {open && (
        <div style={{ position: 'absolute', zIndex: 5, left: 0, right: 0, top: 'calc(100% + 4px)', maxHeight: 210, overflowY: 'auto', background: '#fff', border: '1px solid rgba(34,34,34,.14)', borderRadius: 10, boxShadow: '0 8px 24px rgba(0,0,0,.14)' }}>
          {shown.length === 0
            ? <div style={{ padding: '11px 12px', fontSize: '12.5px', color: '#B8B2A8' }}>{emptyLabel ?? 'Aucun résultat'}</div>
            : shown.map((o) => (
              <button key={o.value || '__none'} onMouseDown={(e) => { e.preventDefault(); pick(o) }} className="crm-menuitem"
                style={{ display: 'block', width: '100%', textAlign: 'left', border: 'none', background: 'none', padding: '9px 12px', cursor: 'pointer', fontFamily: 'inherit' }}>
                <span style={{ display: 'block', fontSize: '13.5px', color: '#1C1A17', fontWeight: o.value ? 400 : 400 }}>{o.label}</span>
                {o.hint && <span style={{ display: 'block', fontSize: '11.5px', color: '#7A736A', marginTop: 1 }}>{o.hint}</span>}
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
  const lbl: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5852', fontWeight: 400, marginBottom: 5 }
  const inp: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: 'inherit', fontSize: '14px', color: '#1C1A17', background: '#FBF9F5', border: '1px solid rgba(34,34,34,.12)', borderRadius: 10, padding: '11px 12px' }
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
      <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(0,0,0,.5)', backdropFilter: 'blur(2px)' }} />
      <div className="crm-sheet" style={{ position: 'relative', width: 'min(560px, 100vw)', maxHeight: '92vh', overflowY: 'auto', background: '#FFFFFF', borderRadius: '12px 18px 0 0', padding: '18px 18px 22px', boxShadow: '0 -12px 40px rgba(0,0,0,.3)', animation: 'crmUp .22s ease' }}>
        <div style={{ width: 40, height: 4, borderRadius: 4, background: 'rgba(34,34,34,.14)', margin: '0 auto 14px' }} />
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 14 }}>
          <div style={{ fontSize: '17px', fontWeight: 400, color: '#1C1A17' }}>✏ Note rapide</div>
          <button onClick={onClose} aria-label="Fermer" style={{ border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 999, width: 34, height: 34, cursor: 'pointer', fontFamily: 'inherit' }}>✕</button>
        </div>
        <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
          {/* Retrouver une note déjà consignée — sans quitter la modale. */}
          <div>
            <div style={{ position: 'relative' }}>
              <span aria-hidden="true" style={{ position: 'absolute', left: 11, top: '50%', transform: 'translateY(-50%)', fontSize: '13px', color: '#7A736A', pointerEvents: 'none' }}>🔎</span>
              <input value={find} onChange={(e) => { setFind(e.target.value); setOpenNote(null) }}
                placeholder="Rechercher une note existante (candidat, lieu, contenu…)"
                style={{ ...inp, background: '#fff', paddingLeft: 32, paddingRight: find ? 34 : 12 }} />
              {find && (
                <button onClick={() => { setFind(''); setOpenNote(null) }} aria-label="Effacer la recherche"
                  style={{ position: 'absolute', right: 6, top: '50%', transform: 'translateY(-50%)', border: 'none', background: 'none', color: '#7A736A', fontSize: '15px', cursor: 'pointer', padding: '4px 7px', fontFamily: 'inherit' }}>✕</button>
              )}
            </div>
            {find.trim() && (
              <div style={{ marginTop: 6, border: '1px solid rgba(34,34,34,.12)', borderRadius: 10, background: '#fff', maxHeight: 240, overflowY: 'auto' }}>
                {notes === null
                  ? <div style={{ padding: '11px 12px', fontSize: '12.5px', color: '#B8B2A8' }}>Recherche…</div>
                  : found.length === 0
                    ? <div style={{ padding: '11px 12px', fontSize: '12.5px', color: '#B8B2A8' }}>Aucune note ne correspond.</div>
                    : found.map((m) => (
                      <button key={m.id} onClick={() => setOpenNote(openNote === m.id ? null : m.id)} className="crm-menuitem"
                        style={{ display: 'block', width: '100%', textAlign: 'left', border: 'none', background: 'none', borderBottom: '1px solid rgba(34,34,34,.06)', padding: '9px 12px', cursor: 'pointer', fontFamily: 'inherit' }}>
                        <span style={{ display: 'block', fontSize: '13px', fontWeight: 400, color: '#1C1A17' }}>{m.subject || 'Note'}</span>
                        <span style={{ display: 'block', fontSize: '11.5px', color: '#7A736A', marginTop: 1 }}>
                          {[m.prospect || 'Sans candidat', m.createdAt?.slice(0, 10), m.createdBy].filter(Boolean).join(' · ')}
                        </span>
                        <span style={{ display: 'block', fontSize: '12.5px', color: '#5C5852', marginTop: 4, lineHeight: 1.45, ...(openNote === m.id ? { whiteSpace: 'pre-wrap' } : { overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }) }}>{m.body}</span>
                      </button>
                    ))}
              </div>
            )}
          </div>
          <div style={{ height: 1, background: 'rgba(34,34,34,.1)' }} />
          <div>
            <label style={lbl}>Type</label>
            <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
              {NOTE_TYPES.map((t) => (
                <button key={t} onClick={() => setType(t)} style={{ border: '1px solid ' + (type === t ? ACCENT : 'rgba(34,34,34,.16)'), background: type === t ? '#F9EEF0' : '#fff', color: type === t ? ACCENT : '#5C5852', borderRadius: 8, padding: '8px 13px', fontSize: '13px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>{t}</button>
              ))}
            </div>
          </div>
          <div>
            <label style={lbl}>Candidat (facultatif)</label>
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
              <button onClick={() => setPriv(false)} style={{ flex: 1, border: '1px solid ' + (!priv ? ACCENT : 'rgba(34,34,34,.16)'), background: !priv ? '#F9EEF0' : '#fff', color: !priv ? ACCENT : '#5C5852', borderRadius: 10, padding: '10px 0', fontSize: '13px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>🌐 Public (équipe)</button>
              <button onClick={() => setPriv(true)} style={{ flex: 1, border: '1px solid ' + (priv ? ACCENT : 'rgba(34,34,34,.16)'), background: priv ? '#F9EEF0' : '#fff', color: priv ? ACCENT : '#5C5852', borderRadius: 10, padding: '10px 0', fontSize: '13px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>🔒 Privé (étiquette)</button>
            </div>
          </div>
          <div>
            <label style={lbl}>Note</label>
            <textarea autoFocus rows={4} style={{ ...inp, resize: 'vertical', lineHeight: 1.5 }} value={body} onChange={(e) => setBody(e.target.value)} placeholder="ex. Appel avec le candidat : très motivé, relancer la banque avant vendredi…" />
          </div>
          <button onClick={save} disabled={busy || !body.trim()} title="Consignée dans la Messagerie (étiquette « Note ») et dans le fil d'activité du candidat." style={{ border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '14px 0', fontSize: '14.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', opacity: (busy || !body.trim()) ? 0.6 : 1 }}>{busy ? 'Enregistrement…' : 'Enregistrer la note'}</button>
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
function AddCandidateModal({ campaigns, stages, zones, onClose, onCreated, lead, lieux, existe, onCompleted }: {
  campaigns: Campaign[]; stages: Stage[]
  /** Emplacements actifs — mêmes intitulés que la fiche et que la landing. */
  zones: string[]
  /** `envoyerMail` : proposer l'e-mail de la 1re étape après création. */
  onClose: () => void; onCreated: (c: Candidate, envoyerMail: boolean) => void
  /** Ouvert depuis l'écran Leads : prérempli, avec les réponses du lead. Avec
   *  `lead.fiche`, le formulaire COMPLÈTE cette fiche (onCompleted). */
  lead?: LeadPourFormulaire
  /** Emplacements actifs (ville, quartier) : suggestions tirées des réponses. */
  lieux?: LieuActif[]
  /** Nom de la fiche qui porte déjà cette adresse, sinon null. */
  existe?: (email: string) => string | null
  /** « Compléter la fiche » : renvoie une raison lisible, ou null si c'est fait. */
  onCompleted?: (v: ValeursCandidat) => Promise<string | null>
}) {
  const ini = lead?.initial ?? {}
  const completer = !!(lead?.fiche && onCompleted)
  const [step, setStep] = useState<0 | 1 | 2>(0)
  const [firstName, setFirstName] = useState(ini.firstName ?? '')
  const [lastName, setLastName] = useState(ini.lastName ?? '')
  const [email, setEmail] = useState(ini.email ?? '')
  const [phone, setPhone] = useState(ini.phone ?? '')
  const [postalCode, setPostalCode] = useState(ini.postalCode ?? '')
  const [localite, setLocalite] = useState(ini.localite ?? '')
  const tableCp = useTableCp()
  // Une localité qui n'est pas de ce code postal laisse place à la sienne.
  const changerCp = (v: string) => {
    setPostalCode(v)
    const i = infoCp(tableCp, v)
    if (i && localite.trim() && !localiteDuCp(i, localite)) setLocalite('')
  }
  const [zone, setZone] = useState(ini.zone ?? '')
  const [source, setSource] = useState(ini.source ?? '')
  const [campaignId, setCampaignId] = useState<string>(ini.campaignId != null ? String(ini.campaignId) : '')
  const [gender, setGender] = useState(ini.gender ?? '')
  const [ageBracket, setAgeBracket] = useState(ini.ageBracket ?? '')
  // Langue du candidat : tout ce qu'on lui enverra, dès le premier e-mail.
  const [lang, setLang] = useState<Lang>(ini.lang ?? 'fr')
  const [notes, setNotes] = useState('')
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')
  /*
   * Lead : ses réponses relues chez Meta (toutes, y compris celles d'un lead
   * « sans e-mail », qui n'a pas de fiche). Elles ne remplissent que les
   * champs restés VIDES — ce que la fiche porte, ou ce qu'on vient de taper,
   * l'emporte — et chaque champ ainsi rempli le dit.
   */
  const [meta, setMeta] = useState<MetaLeadDetail | null>(null)
  const [repris, setRepris] = useState<Set<string>>(new Set())
  const valeurs = useRef({ firstName, lastName, email, phone, postalCode, localite }); valeurs.current = { firstName, lastName, email, phone, postalCode, localite }
  useEffect(() => {
    if (!lead) return
    let vivant = true
    void metaLead(lead.leadId).then((d) => {
      if (!vivant) return
      setMeta(d)
      if (!d.ok || !d.coord) return
      const co = d.coord; const v = valeurs.current; const pris = new Set<string>()
      const remplir = (cle: keyof typeof v, val: string, fixer: (x: string) => void) => { if (!v[cle].trim() && val.trim()) { fixer(val.trim()); pris.add(cle) } }
      if (!v.firstName.trim() && !v.lastName.trim()) { remplir('firstName', co.first, setFirstName); remplir('lastName', co.last, setLastName) }
      remplir('email', co.email, setEmail)
      // Adresse tapée de travers (« marie@exemple ») : posée telle quelle, à
      // corriger d'un geste plutôt qu'à redemander.
      if (!co.email && co.emailBrut && !v.email.trim()) { setEmail(co.emailBrut); pris.add('emailBrut') }
      remplir('phone', co.phone, setPhone)
      remplir('postalCode', co.cp, setPostalCode)
      remplir('localite', co.ville, setLocalite)
      setRepris(pris)
      // Fiche CRÉÉE ici (lead sans e-mail) : ses réponses n'existent nulle part
      // dans le CRM — elles partent dans la note de la fiche, comme à l'arrivée
      // d'un lead. Une fiche complétée les a déjà dans son fil.
      if (!lead.fiche && d.reponses?.length) {
        setNotes((n) => n.trim() ? n : `Lead ${lead.plateforme}${lead.form ? ` — formulaire « ${lead.form} »` : ''}${lead.campaign ? `\nCampagne : ${lead.campaign}` : ''}\n\n${d.reponses!.map((r) => `${r.label} : ${r.valeur}`).join('\n')}`)
      }
    })
    return () => { vivant = false }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [lead?.leadId])
  // Emplacements que nomme ce que la personne a écrit — relu chez Meta s'il a
  // répondu, sinon d'après les notes de la fiche. Jamais présélectionnés.
  const suggestions = useMemo(() => {
    if (!lead) return []
    if (meta?.ok && meta.reponses?.length && lieux) {
      return suggererLieux(meta.reponses.map((r) => `${r.label} : ${r.valeur}`), [lead.form, lead.campaign], lieux).map((o) => o.label)
    }
    return lead.suggestions
  }, [lead, meta, lieux])
  const Repris = ({ champ }: { champ: string }) => repris.has(champ)
    ? <span style={{ display: 'block', fontSize: '11px', color: '#1F4E8C', marginTop: 4 }}>↙ repris du formulaire {lead?.plateforme}</span> : null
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
    if (completer && onCompleted) {
      setBusy(true); setErr('')
      const raison = await onCompleted({
        firstName, lastName, email, phone, postalCode, localite: localiteAEnregistrer(tableCp, postalCode, localite), zone, source,
        campaignId: campaignId ? Number(campaignId) : null, gender, ageBracket, lang, notes,
      })
      setBusy(false)
      if (raison) setErr(raison)
      return
    }
    // Lead sans e-mail devenu candidat : une adresse déjà suivie ne donne pas
    // une seconde fiche — c'est la même personne, à reprendre sur sa fiche.
    const deja = lead && email.trim() && existe ? existe(email.trim()) : null
    if (deja) { setStep(0); setErr(`Une fiche existe déjà pour ${email.trim()} : « ${deja} ». Ouvrez-la depuis le Parcours plutôt que d'en créer une seconde.`); return }
    setBusy(true); setErr('')
    // Étape 0 imposée + date d'encodage côté serveur (createdAt non transmis).
    const c = await createCandidate({
      firstName: firstName.trim(), lastName: lastName.trim(), email: email.trim(), phone: phone.trim(),
      postalCode: postalCode.trim(), localite: localiteAEnregistrer(tableCp, postalCode, localite),
      source: source.trim(), campaignId: campaignId ? Number(campaignId) : null,
      // Localisation facultative : « En attente » tant qu'elle n'est pas décidée.
      zone: zone.trim(), stageIdx: 0, notes: notes.trim(),
      gender, ageBracket, lang,
    })
    setBusy(false)
    if (c) onCreated(c, envoyerMail && !!email.trim()); else setErr("Échec de l'enregistrement. Vérifiez votre connexion et réessayez.")
  }
  return (
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex: 230, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20 }}>
      <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(0,0,0,.5)', backdropFilter: 'blur(2px)' }} />
      <div style={{ position: 'relative', width: 'min(600px, 96vw)', maxHeight: '90vh', overflowY: 'auto', background: '#FFFFFF', borderRadius: 12, padding: '22px 22px 24px', boxShadow: '0 24px 60px rgba(0,0,0,.34)', animation: 'crmUp .22s ease', fontFamily: "'Gotham UI',-apple-system,system-ui,sans-serif", color: '#1C1A17', WebkitFontSmoothing: 'antialiased' }}>
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 4 }}>
          <div style={{ minWidth: 0 }}>
            <div style={{ fontSize: '21px', fontWeight: 400, letterSpacing: '-.01em', color: '#1C1A17' }}>{completer ? 'Compléter la fiche' : 'Nouveau candidat'}</div>
            {lead && <div style={{ fontSize: '12px', color: '#7A736A', marginTop: 2 }}>Lead {lead.plateforme}{lead.form ? ` — formulaire « ${lead.form} »` : ''}</div>}
          </div>
          <button onClick={onClose} aria-label="Fermer" style={{ border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 999, width: 34, height: 34, cursor: 'pointer', fontFamily: 'inherit' }}>✕</button>
        </div>
        <div style={{ display: 'flex', alignItems: 'center', margin: '14px 0 18px' }}>
          {(['Qui', 'Où', 'Et après'] as const).map((t, i) => (
            <span key={t} style={{ display: 'contents' }}>
              {i > 0 && <span style={{ flex: 1, height: 1, background: 'rgba(34,34,34,.14)', margin: '0 9px' }} />}
              <button onClick={() => i < step && setStep(i as 0 | 1 | 2)}
                style={{ display: 'inline-flex', alignItems: 'center', gap: 7, border: 'none', background: 'none', padding: 0, fontFamily: 'inherit', fontSize: '11.5px', fontWeight: 400, whiteSpace: 'nowrap', cursor: i < step ? 'pointer' : 'default', color: i === step ? '#1C1A17' : i < step ? '#5C5852' : '#B8B2A8' }}>
                <span style={{ width: 19, height: 19, borderRadius: '50%', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: '10.5px', fontWeight: 400, background: i === step ? ACCENT : i < step ? '#E7F2EA' : '#E6E0D8', color: i === step ? '#fff' : i < step ? '#1A6629' : '#7A736A' }}>{i < step ? '✓' : i + 1}</span>
                {t}
              </button>
            </span>
          ))}
        </div>
        <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
          {/* Ce que la personne a répondu : la source des champs à vérifier. */}
          {lead && step < 2 && (
            <details key={step} open={step === 0} style={{ background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: '10px 13px' }}>
              <summary style={{ cursor: 'pointer', fontSize: '12.5px', fontWeight: 400, color: '#1C1A17' }}>Ses réponses au formulaire {lead.plateforme}</summary>
              <div style={{ maxHeight: 190, overflowY: 'auto', marginTop: 8, fontSize: '12.5px', lineHeight: 1.5 }}>
                {meta === null ? <span style={{ color: '#7A736A' }}>Lecture chez Meta…</span>
                  : meta.ok && meta.reponses?.length ? (
                    <GrilleReponses reponses={meta.reponses} />
                  ) : lead.notes.length ? (
                    <>
                      {lead.notes.map((n, i) => {
                        // La note d'arrivée relue : ses réponses en grille, comme sur la fiche.
                        const nl = lireNoteLead(n.text)
                        return nl && nl.reponses.length
                          ? <div key={i} style={{ marginBottom: 6 }}><GrilleReponses reponses={nl.reponses} /></div>
                          : <div key={i} style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere', color: '#1C1A17', marginBottom: 6 }}>{n.text}</div>
                      })}
                      {!meta.ok && meta.error && <div style={{ fontSize: '11px', color: '#B8B2A8' }}>Relues sur la fiche — Meta : {meta.error}</div>}
                    </>
                  ) : <span style={{ color: '#7A736A' }}>Aucune réponse lisible{!meta.ok && meta.error ? ` — Meta : ${meta.error}` : ''}.</span>}
              </div>
            </details>
          )}
          <div style={{ display: step === 0 ? 'flex' : 'none', gap: 12, flexWrap: 'wrap' }}>
            <div style={{ flex: 1, minWidth: 150 }}><label style={lbl}>Prénom</label><input className="crm-in" autoFocus style={field} value={firstName} onChange={(e) => setFirstName(e.target.value)} placeholder="Marie" /><Repris champ="firstName" /></div>
            <div style={{ flex: 1, minWidth: 150 }}><label style={lbl}>Nom</label><input className="crm-in" style={field} value={lastName} onChange={(e) => setLastName(e.target.value)} placeholder="Dupont" /><Repris champ="lastName" /></div>
          </div>
          <div style={{ display: step === 0 ? 'flex' : 'none', gap: 12, flexWrap: 'wrap' }}>
            <div style={{ flex: 1, minWidth: 150 }}><label style={lbl}>E-mail</label><input className="crm-in" type="email" style={field} value={email} onChange={(e) => setEmail(e.target.value)} placeholder="marie.dupont@email.be" /><Repris champ="email" />{repris.has('emailBrut') && <span style={{ display: 'block', fontSize: '11px', color: '#9B2C2C', marginTop: 4 }}>Tapée ainsi dans le formulaire {lead?.plateforme} : ce n'est pas une adresse valide — corrigez-la.</span>}{lead && !lead.fiche && !email.trim() && <span style={{ display: 'block', fontSize: '11px', color: '#9A5B00', marginTop: 4 }}>À demander au téléphone : sans e-mail, aucune étape ne peut lui être envoyée.</span>}</div>
            <div style={{ flex: 1, minWidth: 150 }}><label style={lbl}>Téléphone</label><input className="crm-in" style={field} value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="+32 4 …" /><Repris champ="phone" /></div>
            <div style={{ flex: '0 1 130px', minWidth: 110 }}><label style={lbl}>Code postal</label><input className="crm-in" inputMode="numeric" maxLength={12} style={field} value={postalCode} onChange={(e) => changerCp(e.target.value)} placeholder="1435" /><Repris champ="postalCode" /></div>
          </div>
          {/* Localité (parmi celles du code postal) et province (déduite du code). */}
          <div style={{ display: step === 0 ? 'flex' : 'none', gap: 12, flexWrap: 'wrap' }}>
            <div style={{ flex: 1, minWidth: 150 }}><label style={lbl}>Localité</label><ChampLocalite table={tableCp} cp={postalCode} value={localite} onChange={setLocalite} style={field} /><Repris champ="localite" /></div>
            <div style={{ flex: 1, minWidth: 150 }}><label style={lbl}>Province</label><ChampProvince cp={postalCode} province={lieuDeVie(tableCp, postalCode, localite).province} style={field} /></div>
          </div>
          <div style={{ display: step === 0 ? 'block' : 'none' }}>
            <label style={lbl} title="E-mails, SMS, rendez-vous et espace candidat partiront dans cette langue.">Langue du candidat</label>
            <ChoixLangue value={lang} onChange={setLang} />
          </div>
          {/* Profil : mêmes badges que la fiche candidat (re-cliquer désélectionne). */}
          {(() => {
            const chipStyle = (on: boolean): React.CSSProperties => ({
              border: '1px solid ' + (on ? ACCENT : 'transparent'), background: on ? ACCENT : '#EDE7DE', color: on ? '#fff' : '#5C5852',
              borderRadius: 8, padding: '6px 13px', fontSize: '12px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', flex: '0 0 auto',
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
          {/* Dernier écran : le récapitulatif et la décision (les boutons
              disent ce qui part). Plus de priorité — elle datait un rappel
              automatique dont personne ne voulait, et obligeait à classer
              quelqu'un qu'on n'a pas encore appelé. Les rappels se posent à
              la main, quand on sait quoi en faire. */}
          <div style={{ display: step === 2 ? undefined : 'none' }}>
            <div style={{ fontSize: '15px', fontWeight: 400, marginBottom: 3 }}>Et maintenant ?</div>
            <div style={{ fontSize: '12px', color: '#7A736A', lineHeight: 1.55 }}>
              {[firstName, lastName].filter(Boolean).join(' ') || 'Ce candidat'}{email ? ` · ${email}` : ''} · {zone || 'localisation en attente'}{completer ? '' : ` · étape 1 « ${firstStage} »`}
            </div>
            {!completer && !email && (
              <div style={{ fontSize: '12px', color: '#9A5B00', marginTop: 8 }}>Sans e-mail, aucun message ne peut partir.</div>
            )}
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
              {campaigns.length === 0 && <div style={{ fontSize: '11.5px', color: '#7A736A', marginTop: 5 }}>Aucune campagne — créez-en dans Paramètres → Recrutement → Campagnes.</div>}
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
            {zones.length === 0 && <div style={{ fontSize: '11.5px', color: '#7A736A', marginTop: 5 }}>Aucun emplacement actif — créez-en dans l'écran Emplacements.</div>}
            {/* Une suggestion se prend d'un clic, jamais d'office. */}
            {suggestions.length > 0 && !suggestions.includes(zone) && (
              <div style={{ display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: 6, marginTop: 8, fontSize: '11.5px', color: '#9A5B00' }}>
                Nommé dans ses réponses :
                {suggestions.map((z) => (
                  <button key={z} type="button" onClick={() => setZone(z)}
                    style={{ border: 'none', background: '#FFF4E0', color: '#9A5B00', borderRadius: 7, padding: '3px 9px', cursor: 'pointer', fontFamily: 'inherit', fontSize: '12px', fontWeight: 400 }}>{z}</button>
                ))}
              </div>
            )}
          </div>
          <div style={{ display: step === 1 ? undefined : 'none' }}>
            <label style={lbl}>Notes</label>
            <textarea className="crm-in" rows={3} style={{ ...field, resize: 'vertical', lineHeight: 1.5 }} value={notes} onChange={(e) => setNotes(e.target.value)} placeholder="Contexte, premier échange, prochaine action…" />
          </div>
          {err && <div style={{ fontSize: '12.5px', color: '#9B2C2C', fontWeight: 400 }}>⚠ {err}</div>}
          {(() => {
            const ghost: React.CSSProperties = { border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '12px 20px', fontSize: '13.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', flex: '0 0 auto' }
            const cta = (on: boolean): React.CSSProperties => ({ flex: 1, border: 'none', background: on ? ACCENT : '#B8B2A8', color: '#fff', borderRadius: 8, padding: '13px 18px', fontSize: '14px', fontWeight: 400, cursor: on ? 'pointer' : 'default', fontFamily: 'inherit' })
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
                {step === 2 && completer && (
                  <button className="crm-cta" onClick={() => submit(false)} disabled={busy} style={cta(!busy)}>
                    {busy ? 'Enregistrement…' : 'Enregistrer et ouvrir la fiche →'}
                  </button>
                )}
                {step === 2 && !completer && (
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
  const color = active ? ACCENT : badge ? ACCENT : notify ? APRICOT : '#7A736A'
  return <button className="crm-tab" data-active={active || undefined} onClick={onClick} style={{ display: 'inline-flex', alignItems: 'center', gap: 7, border: 'none', background: active ? '#fff' : 'transparent', cursor: 'pointer', font: 'inherit', fontSize: '13px', fontWeight: 400, padding: '8px 15px', borderRadius: 8, whiteSpace: 'nowrap', color, boxShadow: active ? '0 1px 3px rgba(34,34,34,.12)' : 'none', transition: 'color .2s,background .2s,box-shadow .2s' }}>
    <span style={{ position: 'relative', display: 'inline-flex' }}>
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.7} strokeLinecap="round" strokeLinejoin="round">{icon}</svg>
      {notify && !active && !badge && <span style={{ position: 'absolute', top: -3, right: -4, width: 8, height: 8, borderRadius: '50%', background: APRICOT, border: '1.5px solid #EDE7DE' }} />}
      {badge && (
        <span
          title={count === 1 ? '1 nouveau candidat' : `${count} nouveaux candidats`}
          style={{ position: 'absolute', top: -7, right: -9, minWidth: 17, height: 17, padding: '0 4px', boxSizing: 'border-box', borderRadius: 8, background: ACCENT, color: '#fff', fontSize: '10.5px', fontWeight: 400, lineHeight: 1, display: 'flex', alignItems: 'center', justifyContent: 'center', border: '1.5px solid #EDE7DE' }}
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
          <div key={s.formId} style={{ background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: '13px 15px' }}>
            <div style={{ display: 'flex', alignItems: 'baseline', gap: 8, flexWrap: 'wrap', marginBottom: 10 }}>
              <span style={{ fontSize: '13.5px', fontWeight: 400, color: '#1C1A17' }}>{s.formName}</span>
              <span style={{ fontSize: '11.5px', color: '#7A736A' }}>répondu le {frDateTime(s.submittedAt)}</span>
            </div>
            <div style={{ display: 'flex', flexDirection: 'column', gap: 9 }}>
              {s.answers.map((a, i) => (
                <div key={i}>
                  <div style={{ fontSize: '11.5px', color: '#7A736A', marginBottom: 2 }}>{a.label}</div>
                  <div style={{ fontSize: '13px', color: '#1C1A17', lineHeight: 1.5, whiteSpace: 'pre-wrap' }}>
                    {a.value.trim() !== '' ? reponseLisible(a) : <span style={{ color: '#B8B2A8' }}>— sans réponse —</span>}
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
/** « 👁 Ouvrir » une pièce jointe par sa clé, dans un nouvel onglet — colonne
 *  fixe de 82 px, pour que les noms restent alignés d'une ligne à l'autre. */
/** « 👁 Voir » : affiche la pièce dans le volet de droite de l'aperçu (colonne fixe de 82 px). */
function VoirPiece({ on, onClick }: { on: boolean; onClick: () => void }) {
  return (
    <button type="button" onClick={(e) => { e.preventDefault(); e.stopPropagation(); onClick() }} title="L'afficher à droite, telle qu'elle partira"
      style={{ width: 82, flex: '0 0 auto', boxSizing: 'border-box', textAlign: 'center', border: '1px solid rgba(141,29,44,.3)', color: on ? '#fff' : ACCENT, background: on ? ACCENT : '#fff', borderRadius: 8, padding: '2px 0', fontSize: '11.5px', fontWeight: 400, alignSelf: 'center', cursor: 'pointer', fontFamily: 'inherit' }}>
      👁 Voir
    </button>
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
  { id: 7, hex: '#039BE5', name: 'Paon' }, { id: 8, hex: '#5C5852', name: 'Graphite' },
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
      <span style={{ fontSize: '12px', color: '#7A736A', fontWeight: 400, marginRight: 3 }}>Couleur agenda</span>
      {GCAL_COLORS.map((c) => (
        <button key={c.id} title={c.name} onClick={() => pick(c.id)} aria-label={c.name}
          style={{ width: 22, height: 22, borderRadius: '50%', background: c.hex, border: current === c.id ? '2.5px solid #1C1A17' : '2px solid #fff', boxShadow: '0 0 0 1px rgba(34,34,34,.15)', cursor: 'pointer', padding: 0, flex: '0 0 auto' }} />
      ))}
      <button onClick={() => pick(null)} title="Couleur automatique (par défaut)"
        style={{ fontSize: '11px', fontWeight: 400, color: current == null ? '#1C1A17' : '#7A736A', background: current == null ? '#EDE7DE' : 'none', border: '1px solid rgba(34,34,34,.14)', borderRadius: 8, padding: '3px 11px', cursor: 'pointer' }}>Auto</button>
    </div>
  )
}

/** Élément du fil d'activité. Un e-mail est rattaché à l'étape dont il porte
 *  le nom en tag (les e-mails d'étape le portent) ; sinon -1 (« Hors étape »).
 *  Les rendez-vous suivent l'étape du candidat au moment où on l'ouvre. */
type TimelineItem = { icon: string; title: string; sub: string; when: string; sort: number; stage: number; note?: { idx: number; private: boolean; starred?: boolean }; call?: boolean; sms?: { sens: 'out' | 'in'; texte: string; nouveau?: boolean; par?: string; statut?: string | null; statutAt?: string | null }; lead?: NoteLead }

/** Le fil d'un dossier, à plat et trié du plus récent au plus ancien. */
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
    const isSms = (m.tags ?? []).includes('SMS') || m.channel === 'sms'
    // Une note interne (appel consigné, arrêt du parcours) n'est pas un e-mail
    // reçu : elle se lisait « E-mail reçu » dans le fil. On montre son texte.
    const isNote = m.channel === 'note'
    const texteNote = (m.body || '').trim()
    items.push({
      icon: isNote ? '✎' : isSms ? '📱' : inb ? '📥' : prio ? '🎯' : '📤',
      title: m.subject || '(sans objet)',
      sub: isNote ? (texteNote && texteNote !== m.subject ? (texteNote.length > 160 ? texteNote.slice(0, 157) + '…' : texteNote) : 'Note interne')
        : isSms ? (m.status === 'echec' ? '⚠ SMS non parti (échec)' : 'SMS envoyé') : inb ? 'E-mail reçu'
          // Un échec ou un brouillon n'est PAS parti : « E-mail envoyé » faisait
          // croire au consultant que le candidat l'avait reçu.
          : m.status === 'echec' ? `⚠ E-mail non parti (échec${m.error ? ` : ${m.error.length > 90 ? m.error.slice(0, 87) + '…' : m.error}` : ''})` : m.status === 'brouillon' ? '⚠ Brouillon — non envoyé'
          : prio ? `E-mail envoyé · modèle ${prio}` : 'E-mail envoyé',
      when: isFinite(t) ? fmt(t) : '', sort: isFinite(t) ? t : 0, stage: stageOf(m.tags),
      // Un SMS se lit en bulle (envoyé à droite, reçu à gauche) — réponses SMS.
      ...(isSms && (m.body || '').trim() ? { sms: { sens: inb ? 'in' as const : 'out' as const, texte: (m.body || '').trim(), nouveau: inb && m.read === false, par: inb ? undefined : (m.createdBy || undefined), statut: inb ? null : (m.smsStatut ?? null), statutAt: m.smsStatutAt ?? null } } : {}),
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
  // Les ÉPINGLÉES vivent dans le même fil, en tête : la fiche est désormais le
  // seul écran du candidat, et le bloc à part qui les montrait (ancien tiroir)
  // a disparu — les filtrer ici les rendait invisibles, et indésépinglables.
  notes.forEach((n, gi) => {
    const stage = (n.stageIdx != null && stages[n.stageIdx]) ? n.stageIdx : -1
    const isCall = n.type === 'appel'
    // Note d'arrivée d'un lead Facebook / Instagram : relue pour se lire en
    // carte (provenance, badges, réponses au clic) ; datée du formulaire rempli.
    const lead = !isCall && estNoteLead(n) ? lireNoteLead(n.text) : null
    items.push({
      icon: isCall ? '' : '📝',
      // Appel : libellé court sur une ligne (le détail complet reste dans la note).
      title: isCall ? (n.subType === 'repondu' ? 'Appel — réponse obtenue' : 'Appel — pas de réponse') : n.text,
      sub: `${isCall ? 'Appel' : n.type === 'resume' ? 'Résumé' : 'Note'} · ${n.author}${n.private ? ' · privée' : ''} · ${n.date}`,
      when: lead?.rempliAt ? fmt(lead.rempliAt) : '', sort: (n.starred ? 9.5e15 : 9e15) - gi, stage, note: { idx: gi, private: n.private, starred: !!n.starred }, call: isCall ? n.subType === 'repondu' : undefined,
      ...(lead ? { lead } : {}),
    })
  })
  items.sort((x, y) => y.sort - x.sort)
  return items
}

/** Choix de langue d'une annexe d'étape ('' = toutes les langues). */
const LANGUES_ANNEXE: [string, string][] = [['', 'Toutes les langues'], ['fr', 'Français'], ['nl', 'Néerlandais'], ['en', 'Anglais']]

function StageAnnexes({ stageIdx, files, onChange }: { stageIdx: number; files: StageFile[]; onChange: () => void }) {
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')
  // Label personnalisé du document ; à défaut, le nom du fichier téléversé.
  const [docLabel, setDocLabel] = useState('')
  // Langue du candidat qui la reçoit ('' = toutes) : la présentation NL ne
  // part qu'aux néerlandophones (règle serveur : tr_annexes_langue).
  const [docLang, setDocLang] = useState('')
  const onPick = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const f = e.target.files?.[0]; e.target.value = ''
    if (!f) return
    setBusy(true); setErr('')
    const name = docLabel.trim() || f.name.replace(/\.[^.]+$/, '')
    const res = await uploadStageFile(stageIdx, f, name, docLang)
    setBusy(false)
    if (res.id == null) { setErr(res.error || 'Échec de l\'envoi (PDF/JPG/PNG/DOCX, max 25 Mo).'); return }
    setDocLabel(''); setDocLang(''); onChange()
  }
  const changerLangue = async (id: number, nom: string, lang: string) => {
    setBusy(true); setErr('')
    const ok = await setStageFileLang(id, lang)
    setBusy(false)
    if (!ok) { setErr(`La langue de « ${nom} » n'a pas pu être enregistrée. Rechargez la page (Ctrl+Maj+R) : votre session a peut-être expiré.`); return }
    onChange()
  }
  // Annexes réservées à une langue : qui reçoit quoi, dit en clair.
  const reservees = new Set(files.map((f) => f.lang || '').filter(Boolean))
  const manques = reservees.size === 0 ? [] : LANGS.filter((l) => !reservees.has(l.v)).map((l) => (
    reservees.has('fr') && l.v !== 'fr'
      ? `${l.nom} : pas de version — la française partira`
      : `${l.nom} : aucune version, aucune annexe réservée ne partira`
  ))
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
    <section style={{ borderTop: '1px solid rgba(34,34,34,.08)', paddingTop: 24, marginBottom: 28 }}>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, marginBottom: 12 }}
        title="Joints automatiquement à l'e-mail de cette étape. Ceux de l'étape suivante partent aussi, en « préparation ».">
        <SectionHead icon={<><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><path d="M14 2v6h6M9 15h6M9 18h4" /></>} noMargin>Annexes PDF de l'étape</SectionHead>
        <span style={{ fontSize: '11.5px', color: '#B8B2A8' }}>{files.length} fichier{files.length > 1 ? 's' : ''}</span>
      </div>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
        {files.map((f) => (
          // Sur téléphone, la langue et la corbeille passent sous le nom (wrap) :
          // le nom reste lisible, les colonnes restent alignées entre elles.
          <div key={f.id} style={{ display: 'flex', alignItems: 'center', flexWrap: 'wrap', gap: 11, background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 11, padding: '9px 10px 9px 13px' }}>
            <span style={{ width: 30, height: 30, flex: '0 0 auto', borderRadius: 8, background: '#EDE7DE', display: 'flex', alignItems: 'center', justifyContent: 'center' }}><FileSm stroke="#6b4420" big /></span>
            <a href={f.fileUrl} target="_blank" rel="noreferrer" style={{ flex: '1 1 160px', minWidth: 0, fontSize: '13.5px', fontWeight: 400, color: '#1C1A17', textDecoration: 'none', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{f.name}</a>
            {/* Colonne de largeur fixe : la langue reste alignée d'une ligne à l'autre. */}
            <select aria-label={`Langue de ${f.name}`} title="Candidats qui reçoivent cette annexe" disabled={busy} value={f.lang || ''} onChange={(e) => void changerLangue(f.id, f.name, e.target.value)}
              style={{ width: 150, flex: '0 0 auto', marginLeft: 'auto', fontFamily: 'inherit', fontSize: '12px', color: f.lang ? '#1A6629' : '#5C5852', fontWeight: f.lang ? 400 : 400, background: '#fff', border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '5px 6px' }}>
              {LANGUES_ANNEXE.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
            </select>
            <button className="crm-trash" disabled={busy} onClick={() => remove(f.id, f.name)} aria-label={`Supprimer ${f.name}`} title="Retirer cette annexe" style={{ width: 30, height: 30, flex: '0 0 auto', borderRadius: 8, border: 'none', background: '#FBF9F5', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center' }}><Trash /></button>
          </div>
        ))}
        {files.length === 0 && <div style={{ textAlign: 'center', padding: 12, fontSize: '12.5px', color: '#B8B2A8', border: '1px dashed rgba(34,34,34,.14)', borderRadius: 12 }}>Aucune annexe pour cette étape.</div>}
        {/* Label personnalisé du document + upload (ex. « Étude de marché » ➡ + Upload PDF). */}
        <div style={{ display: 'flex', gap: 8, alignItems: 'stretch', flexWrap: 'wrap' }}>
          <input className="crm-in" value={docLabel} onChange={(e) => setDocLabel(e.target.value)} placeholder="Nom du document (ex. Étude de marché)"
            style={{ flex: '1 1 220px', minWidth: 0, boxSizing: 'border-box', fontFamily: 'inherit', fontSize: '13px', color: '#1C1A17', background: '#fff', border: '1px solid rgba(34,34,34,.16)', borderRadius: 12, padding: '11px 13px' }} />
          <select aria-label="Langue du document à ajouter" value={docLang} onChange={(e) => setDocLang(e.target.value)} disabled={busy}
            title="« Toutes les langues » part à chaque candidat ; une annexe réservée (ex. la présentation en néerlandais) ne part qu'aux candidats de cette langue — e-mails d'étape, accusé automatique et espace candidat. Sans version dans sa langue, le candidat reçoit la version française, et l'aperçu de l'e-mail le dit."
            style={{ flex: '0 0 auto', width: 170, fontFamily: 'inherit', fontSize: '13px', color: '#1C1A17', background: '#fff', border: '1px solid rgba(34,34,34,.16)', borderRadius: 12, padding: '0 10px' }}>
            {LANGUES_ANNEXE.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
          </select>
          <label className="crm-add" title="Sans nom, le nom du fichier est utilisé. PDF/JPG/PNG/DOCX, 25 Mo max." style={{ display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 8, border: '1px dashed rgba(34,34,34,.2)', background: '#FBF9F5', color: '#7A736A', borderRadius: 12, padding: '11px 16px', fontSize: '13px', fontWeight: 400, cursor: busy ? 'default' : 'pointer', opacity: busy ? 0.6 : 1, whiteSpace: 'nowrap', flex: '0 0 auto' }}>
            <Plus />{busy ? 'Envoi…' : 'Upload PDF'}
            <input type="file" accept=".pdf,.png,.jpg,.jpeg,.webp,.docx" onChange={onPick} disabled={busy} style={{ display: 'none' }} />
          </label>
        </div>
        {manques.length > 0 && <div style={{ fontSize: '11.5px', color: '#B4690E', lineHeight: 1.5 }}>{manques.join(' · ')}.</div>}
        {err && <div style={{ fontSize: '12px', color: '#9B2C2C', fontWeight: 400 }}>{err}</div>}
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
    <section style={{ borderTop: '1px solid rgba(34,34,34,.08)', paddingTop: 24, marginBottom: 28 }}>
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
            <div style={{ display: 'flex', alignItems: 'center', gap: 12, background: on ? '#F9EEF0' : '#fff', border: '1px solid ' + (on ? 'rgba(141,29,44,.25)' : 'rgba(34,34,34,.12)'), borderBottom: hasPanel ? 'none' : undefined, borderRadius: hasPanel ? '12px 12px 0 0' : 12, padding: '11px 13px', transition: 'background .15s,border-color .15s' }}>
              <label title={k.value === 'questionnaire' ? `${k.hint} — visible dans l'espace candidat dès que l'étape est atteinte.` : k.hint}
                style={{ display: 'flex', alignItems: 'center', gap: 12, flex: 1, minWidth: 0, cursor: loading ? 'default' : 'pointer' }}>
                <input type="checkbox" checked={on} disabled={loading} onChange={() => toggle(k.value)}
                  style={{ width: 17, height: 17, flex: '0 0 auto', accentColor: ACCENT, cursor: loading ? 'default' : 'pointer' }} />
                <span style={{ fontSize: 18, flex: '0 0 auto' }}>{k.icon}</span>
                <span style={{ flex: 1, minWidth: 0 }}>
                  <span style={{ display: 'block', fontSize: '13.5px', fontWeight: 400, color: on ? '#1C1A17' : '#5C5852' }}>{k.label}</span>
                </span>
              </label>
              {on && m && (
                <button onClick={() => toggleRequired(m)} disabled={loading} title="Rendre ce module obligatoire pour l'étape"
                  style={{ flex: '0 0 auto', border: '1px solid ' + (m.required ? ACCENT : 'transparent'), background: m.required ? ACCENT : '#EDE7DE', color: m.required ? '#fff' : '#7A736A', borderRadius: 8, padding: '5px 12px', fontSize: '11px', fontWeight: 400, cursor: loading ? 'default' : 'pointer', fontFamily: 'inherit' }}>
                  {m.required ? 'REQUIS' : 'Facultatif'}
                </button>
              )}
            </div>
          )
          // Le questionnaire n'a de sens qu'avec un formulaire : on le choisit ici,
          // dans la bibliothèque composée sous Paramètres → Recrutement → Questionnaires.
          const picked = hasPanel && k.value === 'questionnaire' ? Number((m!.config as { formId?: number } | null)?.formId ?? 0) : 0
          const linked = hasPanel && m
            ? (
              <div key="mod-cfg" style={{ padding: '11px 13px 13px 42px', background: '#F9EEF0', border: '1px solid rgba(141,29,44,.25)', borderTop: '1px dashed rgba(141,29,44,.3)', borderRadius: '0 0 12px 12px', display: 'flex', flexDirection: 'column', gap: 9 }}>
                {k.value === 'questionnaire' && (<>
                  <div>
                    <label style={{ display: 'block', fontSize: '11.5px', color: '#5C5852', fontWeight: 400, marginBottom: 6 }}>Formulaire posé au candidat</label>
                    <select value={picked} disabled={loading}
                      onChange={(e) => pickForm(m, Number(e.target.value))}
                      style={{ width: '100%', boxSizing: 'border-box', fontFamily: 'inherit', fontSize: '13px', fontWeight: picked ? 400 : 400, color: picked ? '#1C1A17' : '#7A736A', background: '#fff', border: '1px solid ' + (picked ? 'rgba(34,34,34,.14)' : 'rgba(141,29,44,.4)'), borderRadius: 8, padding: '9px 11px', cursor: 'pointer' }}>
                      <option value={0}>Choisir un formulaire…</option>
                      {forms.map((f) => <option key={f.id} value={f.id}>{f.name} — {f.fields.length} question{f.fields.length > 1 ? 's' : ''}</option>)}
                    </select>
                    {!picked && (
                      <div style={{ fontSize: '11.5px', color: '#9B2C2C', lineHeight: 1.5, marginTop: 7 }}>
                        Tant qu'aucun formulaire n'est choisi, le candidat voit une carte vide.
                        {forms.length === 0 && <> Aucun formulaire : composez-le dans <b>Paramètres → Recrutement → Questionnaires</b>.</>}
                      </div>
                    )}
                  </div>
                </>)}
                {/* Réglages communs : ce que le candidat lit sur la carte du module.
                    Enregistrés à la sortie du champ, pas à chaque frappe. */}
                <div style={{ display: 'grid', gridTemplateColumns: '1fr 1.4fr', gap: 9 }} className="crm-contacts-grid">
                  <div>
                    <label style={{ display: 'block', fontSize: '11.5px', color: '#5C5852', fontWeight: 400, marginBottom: 6 }}>Titre affiché au candidat</label>
                    <input key={'t' + m.id + m.title} defaultValue={m.title} disabled={loading}
                      onBlur={(e) => { const v = e.target.value.trim(); if (v !== '' && v !== m.title) void saveStageModule(m.id, { title: v }).then((ok) => { if (ok) onChange(); else setErr('Échec de la mise à jour. Réessayez.') }) }}
                      style={{ width: '100%', boxSizing: 'border-box', fontFamily: 'inherit', fontSize: '13px', color: '#1C1A17', background: '#fff', border: '1px solid rgba(34,34,34,.14)', borderRadius: 8, padding: '9px 11px' }} />
                  </div>
                  <div>
                    <label style={{ display: 'block', fontSize: '11.5px', color: '#5C5852', fontWeight: 400, marginBottom: 6 }}>Sous-titre <span style={{ fontWeight: 400, color: '#B8B2A8' }}>(consigne, facultatif)</span></label>
                    <input key={'s' + m.id + m.subtitle} defaultValue={m.subtitle} disabled={loading} placeholder="Ex. À compléter avant notre premier échange"
                      onBlur={(e) => { const v = e.target.value.trim(); if (v !== m.subtitle) void saveStageModule(m.id, { subtitle: v }).then((ok) => { if (ok) onChange(); else setErr('Échec de la mise à jour. Réessayez.') }) }}
                      style={{ width: '100%', boxSizing: 'border-box', fontFamily: 'inherit', fontSize: '13px', color: '#1C1A17', background: '#fff', border: '1px solid rgba(34,34,34,.14)', borderRadius: 8, padding: '9px 11px' }} />
                  </div>
                </div>
              </div>
            ) : null
          return <div key={k.value}>{row}{linked}</div>
        })}
      </div>
      {err && <div style={{ fontSize: '12.5px', color: '#9B2C2C', fontWeight: 400, marginTop: 10 }}>⚠ {err}</div>}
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
            <div style={{ fontSize: '10.5px', letterSpacing: '.18em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400, marginBottom: 6 }}>{eyebrowText}</div>
            <div style={{ fontSize: '21px', fontWeight: 400, letterSpacing: '-.01em' }}>{title}</div>
          </div>
          <button onClick={onClose} aria-label="Fermer" style={closeBtn}><Close /></button>
        </div>
        <div style={{ padding: 24 }}>{children}</div>
      </div>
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
function FreshBadge({ c, now = Date.now() }: { c: Candidate; now?: number }) {
  // « Nouveau » en abricot (client, oct. 2026) : tant que le dossier n'a pas
  // quitté la 1re étape, NOUVEAU_DOSSIER_JOURS après son arrivée — et toute
  // fiche encodée depuis moins de 24 h (l'ancien point vert).
  if (estNouveauDossier(c, now)) {
    const t = arriveeDossier(c)
    return <span className="crm-fresh crm-fresh--new" title={`Nouveau dossier — arrivé ${Number.isFinite(t) ? ilYa(t, now) : 'récemment'}${c.stageIdx === 0 ? `, encore à la 1re étape (badge pendant ${NOUVEAU_DOSSIER_JOURS} jours)` : ''}. ${freshTip(c)}`}>Nouveau</span>
  }
  const f = freshness(c, now)
  if (!f) return null
  const j = f.kind === 'age' ? Math.min(f.days, 99) : 0
  return <span className={`crm-fresh crm-fresh--t${f.kind === 'age' ? f.tier : 0}`} title={`${j} jour${j > 1 ? 's' : ''} depuis la dernière étape validée (ou l'encodage). ${freshTip(c)}`}>{f.kind === 'age' && f.tier === 10 ? `💀 ${j} j` : `${j} j`}</span>
}

/** Le Parcours est plus large que les autres écrans : la colonne « 1er
 *  e-mail » (oct. 2026) s'est ajoutée aux colonnes fixes de la ligne, le nom
 *  et l'étape gardent ainsi leur place. */
const LARGEUR_PARCOURS = 1240
/** Largeur utile de chaque écran sur un grand moniteur (client, oct. 2026 :
 *  « optimaliser toutes les pages pour desktop view »). Les tableaux (Leads,
 *  Messagerie, Emplacements) gagnent des colonnes lisibles ; les réglages,
 *  faits de phrases et de champs, restent plus étroits pour se lire. */
const LARGEUR_VUE: Partial<Record<View, number>> = {
  parcours: LARGEUR_PARCOURS,
  commerciaux: 1560,
  biens: 1640,
  reseau: 1480,
  countdown: 1560,
  manuel: 1640,
  appmobile: 1320,
  guides: 1640,
  expansion: 1600,
  retours: 1600,
  franchises: 1640,
  contrats: 1320,
  marque: 1460,
  leads: 1680,
  fichiers: 1640,
  newsletters: 1480,
  messagerie: 1680,
  rendezvous: 1440,
  documents: 1440,
  analyse: 1480,
  locations: 1600,
  emplacements: 1480,
  implantations: 1520,
  settings: 1640,
}
const PREUVE: Record<'formulaire' | 'reponse' | 'lien', string> = {
  formulaire: 'il a rempli le questionnaire', reponse: 'il a répondu par e-mail', lien: 'il a ouvert le lien de son questionnaire',
}
const heureDe = (at?: string) => (at ?? '').slice(11, 16)
/**
 * Colonne « 1er e-mail » du Parcours (maquette B, oct. 2026 : « je ne sais
 * pas qui a reçu le premier et qui ne l'a pas reçu »). L'état vient du
 * serveur (`premier_mail_etats`) ; ici, l'habit et l'info-bulle. Du plus sûr
 * au plus inquiétant : 📝 Reçu (preuve) · ✓ date (parti) · ↩ Revenu (adresse
 * refusée) · ✗ Échec · ✉ Jamais · sans adresse. Largeur fixe (règle client).
 */
function PremierMailBadge({ c }: { c: Candidate }) {
  const pm = c.premierMail
  if (!pm) return null
  const envoi = pm.at ? `« ${pm.sujet || 'e-mail'} » parti le ${jjmm(pm.at)} à ${heureDe(pm.at)}${pm.par ? ` par ${pm.par}` : ''}${(pm.n ?? 1) > 1 ? ` (${pm.n} e-mails depuis)` : ''}.` : ''
  switch (pm.statut) {
    case 'recu':
      return <span title={`Reçu : ${pm.preuve ? `${PREUVE[pm.preuve.type]} le ${jjmm(pm.preuve.at)}` : 'preuve de réception'}. ${envoi}`} style={{ ...BADGE_LIGNE, background: '#1A6629', color: '#fff' }}>📝 Reçu</span>
    case 'parti':
      return <span title={`${envoi} Accepté par le serveur d'envoi ; pas encore de signe qu'il l'a lu (questionnaire rempli, lien ouvert ou réponse).`} style={{ ...BADGE_LIGNE, background: '#E7F2EA', color: '#1A6629' }}>✓ {jjmm(pm.at ?? '')}</span>
    case 'revenu':
      return <span title={`Revenu le ${jjmm(pm.revenuAt ?? '')} : l'adresse ${c.email} a été refusée${pm.motif ? ` — « ${pm.motif} »` : ''}. ${envoi} Corrigez l'adresse (onglet Profil), puis renvoyez l'e-mail.`} style={{ ...BADGE_LIGNE, background: '#9B2C2C', color: '#fff' }}>↩ Revenu</span>
    case 'echec':
      return <span title={`Rien n'est parti : ${pm.motif || "refusé par le serveur d'envoi"} (dernier essai le ${jjmm(pm.at ?? '')} à ${heureDe(pm.at)}).`} style={{ ...BADGE_LIGNE, background: '#FBEEEF', color: '#9B2C2C' }}>✗ Échec</span>
    case 'jamais':
      return <span title={pm.ancienne ? `Jamais à cette adresse : le dernier e-mail est parti à l'ancienne (${pm.ancienne}) le ${jjmm(pm.at ?? '')}.` : importeEnSilence(c) ? "Jamais envoyé : importé de Facebook en silence, sans accusé." : "Aucun e-mail ne lui est jamais parti."}
        style={{ ...BADGE_LIGNE, background: '#fff', color: ACCENT, border: '1px solid #E5C9C9' }}>✉ Jamais</span>
    default:
      return <span title="Pas d'adresse e-mail sur la fiche : à appeler pour la demander." style={{ ...BADGE_LIGNE, background: '#EDE7DE', color: '#7A736A' }}>Sans adresse</span>
  }
}

/* icons */
const sv = (c: React.ReactNode, p: any = {}) => <svg width={p.w || 16} height={p.w || 16} viewBox="0 0 24 24" fill="none" stroke={p.s || 'currentColor'} strokeWidth={p.sw || 1.7} strokeLinecap="round" strokeLinejoin="round" style={p.style}>{c}</svg>
const Gear = ({ stroke = 'currentColor' }: { stroke?: string }) => sv(<><circle cx="12" cy="12" r="3" /><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z" /></>, { w: 17, s: stroke, sw: 1.6 })
const Pin = ({ sm }: { sm?: boolean }) => sv(<><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0Z" /><circle cx="12" cy="10" r="3" /></>, { w: sm ? 11 : 15, s: sm ? '#B8B2A8' : 'currentColor', sw: 1.8, style: { flex: '0 0 auto' } })
const ChevUp = () => sv(<path d="m18 15-6-6-6 6" />, { w: 14, sw: 2 })
const ChevDown = () => sv(<path d="m6 9 6 6 6-6" />, { w: 14, sw: 2 })
const MailSm = () => sv(<><rect x="3" y="5" width="18" height="14" rx="2" /><path d="m3 7 9 6 9-6" /></>, { w: 13, s: '#7A736A' })
const PhoneSm = () => sv(<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z" />, { w: 12, s: '#7A736A', style: { flex: '0 0 auto' } })
const FileSm = ({ stroke = 'currentColor', big }: { stroke?: string; big?: boolean }) => sv(<><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><path d="M14 2v6h6" /></>, { w: big ? 15 : 13, s: stroke })
const LockSm = ({ big }: { big?: boolean }) => sv(<><rect x="5" y="11" width="14" height="9" rx="2" /><path d="M8 11V8a4 4 0 0 1 8 0v3" /></>, { w: big ? 18 : 12, s: ACCENT, sw: big ? 1.7 : 1.9 })
const Plus = () => sv(<path d="M12 5v14M5 12h14" />, { w: 16, sw: 1.9 })
const Trash = () => sv(<path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2m3 0v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6" />, { w: 15, s: '#7A736A' })
const Close = () => sv(<path d="M18 6 6 18M6 6l12 12" />, { w: 16, s: '#5C5852', sw: 1.8 })
const Printer = ({ sm }: { sm?: boolean }) => sv(<><path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2" /><path d="M6 14h12v8H6z" /></>, { w: sm ? 14 : 16 })
const CheckCircle = ({ stroke = '#1A6629', white, big }: { stroke?: string; white?: boolean; big?: boolean }) => sv(<><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14" /><path d="m9 11 3 3L22 4" /></>, { w: big ? 22 : 16, s: white ? '#fff' : stroke, sw: white ? 2 : 1.9 })
const Paperclip = () => sv(<path d="M21.44 11.05 12.25 20.24a5 5 0 0 1-7.07-7.07l9.19-9.19a3 3 0 0 1 4.24 4.24l-9.2 9.19a1 1 0 0 1-1.41-1.41l8.49-8.49" />, { w: 13, s: '#fff', sw: 1.9 })
