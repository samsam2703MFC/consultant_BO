import type { Personne2 } from './etatCivil'
export type Doc = { name: string; required: boolean }
export type Stage = {
  name: string; blocking: boolean; subject: string; body: string; docs: Doc[]
  needsAppointment?: boolean; apptDurationMin?: number; apptLocation?: string
  // Date de RDV proposée par défaut pour cette étape (YYYY-MM-DD) — pré-remplit la prise de RDV.
  apptDate?: string
  // Rétro-agenda : durée indicative de l'étape en jours, affichée au candidat.
  durationDays?: number | null
  // Bouton « Remplir le questionnaire » ajouté tout seul à l'e-mail d'étape
  // quand l'étape a un micro-module Questionnaire (true/absent = oui).
  formButton?: boolean
  // Lien de connexion directe dans l'e-mail de l'étape : le candidat entre dans
  // son espace en un clic, sans mot de passe, et en choisit un s'il n'en a pas.
  directLink?: boolean
  // Pièces jointes de l'e-mail d'étape : trois sources, trois interrupteurs
  // (absent = oui, c'est ce que faisaient toutes les étapes avant le réglage).
  // 1. les documents générés POUR CE CANDIDAT et rangés sur l'étape ;
  // 2. les annexes fixes téléversées sur l'étape, les mêmes pour tous ;
  // 3. les annexes fixes de l'étape SUIVANTE, préfixées « Préparation — ».
  attachCandidateDocs?: boolean
  attachStageFiles?: boolean
  attachNextPrep?: boolean
  // Canaux prévenant le candidat à la validation. Le texte court est PARTAGÉ
  // entre SMS et WhatsApp : le même message n'a pas de raison de différer
  // selon le tuyau emprunté.
  notifyEmail?: boolean; notifySms?: boolean; notifyWhatsapp?: boolean
  smsBody?: string
  /** Rappel envoyé AVANT l'échéance de l'étape — 0 = aucun. À ne pas confondre
   *  avec les relances, qui courent APRÈS un silence du candidat. */
  remindDays?: number
  remindEmail?: boolean
  remindSms?: boolean
  remindWhatsapp?: boolean
  remindSubject?: string
  remindBody?: string
  // Ancienne configuration de relance de l'étape (moteur retiré) : gardée telle quelle à l'aller-retour.
  fu?: Record<string, unknown> | null
  /** Étape dont la validation transforme le contact en candidat (une seule). */
  isBascule?: boolean
  /** Qui s'en occupe : consultants (crm_users.id) ; [] = personne. Absent =
   *  le serveur garde ce qu'il a (onglet d'avant ce réglage). */
  ownerIds?: number[]
  /** Étape en attente du CANDIDAT (dossier à remettre, formulaire à remplir) :
   *  l'équipe n'a rien à y faire qu'attendre — rendue en contour dans la barre. */
  awaitsCandidate?: boolean
  /** Étape qui déclenche la notification « dossier remis » (WhatsApp/SMS). */
  triggersDossierNotify?: boolean
  /** Cases à cocher de l'étape (la feuille du parcours, oct. 2026). Absent =
   *  le serveur garde ce qu'il a ; [] = aucune. */
  jalons?: Jalon[]
  /** Délai minimum avant de pouvoir VALIDER l'étape, compté depuis son début
   *  (= la validation de l'étape précédente) — le mois légal entre la remise
   *  du DIP et la signature. null/0 = aucun. */
  delaiMin?: number | null
  delaiUnite?: 'jours' | 'mois'
  /** Le délai court depuis la validation de CETTE étape (index, antérieure) ;
   *  null/absent = l'étape précédente. Le mois légal part du DIP même quand
   *  une autre étape (Bail) s'intercale avant la signature. */
  delaiDepuis?: number | null
}

/* ---- La feuille du parcours (client, oct. 2026) ----------------------------
 * Une étape porte ses cases à cocher. Certaines se cochent toutes seules à
 * partir de ce que le CRM sait déjà (e-mail de l'étape parti, rendez-vous
 * posé, questionnaire rempli, évaluations d'immersion rendues) ; les autres
 * se cochent à la main, et gardent la date et le nom de qui l'a fait. Une case
 * « requise » grise « Valider l'étape » tant qu'elle n'est pas cochée. */
export type JalonType = 'case' | 'mail' | 'rdv' | 'presence' | 'resume' | 'remis' | 'montant' | 'formulaire' | 'immersion' | 'franchises'
export type Jalon = { k: string; label: string; type: JalonType; requis?: boolean }
/** Une case cochée à la main : quand, par qui, un mot, une valeur
 *  (présence : 'present' | 'absent' ; montant : le montant saisi). */
export type JalonEtat = { at: string; par?: string; mot?: string; valeur?: string }
export const JALON_TYPES: { type: JalonType; label: string; aide: string; auto?: boolean }[] = [
  { type: 'case', label: 'Case à cocher', aide: 'Cochée à la main (date et nom gardés), avec un mot si besoin.' },
  { type: 'mail', label: "E-mail de l'étape parti", aide: "Coché tout seul quand l'e-mail de l'étape est parti.", auto: true },
  { type: 'rdv', label: 'Rendez-vous posé', aide: "Coché tout seul quand un rendez-vous au nom de l'étape est posé (ou une journée d'immersion).", auto: true },
  { type: 'presence', label: 'Présent / annulé', aide: 'Après le rendez-vous : présent ou annulé (le rendez-vous de l’agenda suit).' },
  { type: 'resume', label: 'Résumé à rédiger', aide: 'Un résumé écrit, rangé dans le fil du candidat.' },
  { type: 'remis', label: 'Document remis', aide: 'Coché quand le document est remis (envoyé ou en main propre).' },
  { type: 'montant', label: 'Date + montant', aide: 'Une date et un montant (ex. droit d’entrée versé).' },
  { type: 'formulaire', label: 'Questionnaire rempli', aide: 'Coché tout seul quand le candidat a rempli un questionnaire.', auto: true },
  { type: 'immersion', label: 'Évaluations d’immersion', aide: 'Coché tout seul quand tous les accompagnants ont rendu leur évaluation.', auto: true },
  { type: 'franchises', label: 'Appels aux franchisés', aide: 'Le candidat reçoit les coordonnées de franchisés du réseau ; coché tout seul quand 2 d’entre eux ont confirmé son appel.', auto: true },
]
/** `type`/`subType` : notes générées par une action (ex. type 'appel',
 *  sous-type 'repondu' | 'sans_reponse') — rendues avec leur pictogramme
 *  au code couleur, sinon note libre classique. */
export type Note = { text: string; private: boolean; author: string; date: string; stageIdx?: number | null; starred?: boolean; type?: string | null; subType?: string | null }
export type DocState = Record<string, { received: boolean; file: string }>
/**
 * Les trois façons d'ouvrir une boutique (document d'entretien « Devenir
 * franchisé : choisir sa formule », oct. 2026). Client : « seulement le choix
 * de formule avec une explication, c'est tout, pas plus de chiffres » — les
 * montants restent dans le document d'entretien, pas dans le CRM.
 */
export type Formule = 1 | 2 | 3
export const FORMULES: { n: Formule; nom: string; titre: string; explication: string; couleur: string; fond: string }[] = [
  { n: 1, nom: 'Référence', titre: "J'ai l'apport et le crédit", couleur: '#1A6629', fond: '#E7F2EA',
    explication: "Il apporte lui-même sa part ; la banque prête le reste, à son nom. Le magasin est à lui dès l'ouverture. Pour qui a des économies et l'accord de sa banque." },
  { n: 2, nom: '', titre: "Pas d'apport, mais je prends le crédit", couleur: '#2E5E8C', fond: '#E8F0F8',
    explication: "La marque lui prête l'apport ; la banque prête le reste, à son nom. Le magasin est à lui dès l'ouverture. Pour qui n'a pas d'économies mais obtient le crédit." },
  { n: 3, nom: 'Locataire-gérant', titre: "Je n'ai rien", couleur: '#8A5A12', fond: '#FBF1DE',
    explication: "La marque finance tout. Il exploite la boutique en locataire-gérant, se constitue une tirelire et en devient propriétaire au bout de cinq ans, avec billets à ordre et tirelire bloquée en garantie. Pour un vrai profil de patron, sans économies ni crédit." },
]
export const formuleDe = (n?: number | null) => FORMULES.find((f) => f.n === n) ?? null

/** Données saisies par le candidat dans le portail (lecture seule côté CRM). */
export type PortalProfile = {
  parcours?: string | null; expBoul?: string | null; dispo?: string | null; zone?: string | null
  apport?: number | null; needBank?: string | null; needSubord?: string | null; motivation?: string | null
  age?: number | null; level?: number | null; completion?: number | null; appliedOn?: string | null
}
export type Candidate = {
  /** N° de la fiche (crm_candidates.id) — rendu seulement une fois le Suivi franchisé basculé (lu, jamais écrit). */
  id?: number
  // email : clé de liaison avec le lead de la landing et le compte portail.
  name: string; email?: string; zone: string; stageIdx: number; waiting: boolean; updated: string
  /** Emplacement visé, par identifiant (`crm_cd_opportunities.id`). `zone` n'est que
   *  le libellé affiché : trois orthographes d'une ville y sont trois endroits.
   *  Absent = le serveur conserve le rattachement existant ; null = on l'efface. */
  oppId?: number | null
  /** Langue du candidat : tout ce qu'on lui envoie part dans cette langue
   *  (fr par défaut). Absente = le serveur conserve celle qu'il a. */
  lang?: 'fr' | 'nl' | 'en'
  docState: DocState; notes: Note[]
  closed?: boolean; closureNote?: string; closureReason?: string; closedDate?: string
  // Arrêt du parcours : étape exacte où le candidat s'est arrêté + utilisateur ayant clôturé (audit).
  closedStageIdx?: number | null; closedBy?: string
  portal?: PortalProfile | null
  // Saisie manuelle & rattachement marketing (module Analyse).
  firstName?: string; lastName?: string; phone?: string; postalCode?: string
  /** Localité (commune ou section) choisie parmi celles du code postal —
   *  la province, elle, se déduit du code (cpBelgique.ts). Absente = le
   *  serveur conserve celle qu'il a. */
  localite?: string
  /** Identité pour le DIP et le contrat (date AAAA-MM-JJ, lieu, adresse du domicile) — absents = conservés. */
  naissanceDate?: string; naissanceLieu?: string; adresse?: string
  /** État civil (etatCivil.tsx) : un code (« BE », « marie_legal ») ou un texte libre — absents = conservés. */
  nationalite?: string; situationMatrimoniale?: string
  /** Deuxième personne du DIP (co-candidat, etatCivil.tsx) — absente = conservée, null = jamais renseignée. */
  personne2?: Personne2 | null
  /** Appels aux franchisés : proposés, confirmés, avis (serveur, lecture seule). */
  fvAppels?: { n: number; oui: number; bon: number; creuser: number; reserve: number } | null
  /** Formule pour devenir franchisé (1 · 2 · 3, `FORMULES`) ; null = pas encore
   *  choisie, absente = le serveur conserve la sienne. */
  formule?: Formule | null
  /** Désinscrit des newsletters (lien du pied) — posé par le serveur seul. */
  nlStop?: boolean
  /** Date du désabonnement (vide = abonné) — lu, jamais écrit. */
  nlStopAt?: string
  /** Liste de diffusion des newsletters : '' reçoit · 'non' · 'retire' — lu, jamais écrit (POST /nl/liste). */
  nlChoix?: '' | 'non' | 'retire'
  /** « 🙋 Je suis intéressé(e) » confirmé dans une newsletter : quand ('' =
   *  jamais) et pour quoi (« Formule 2 · Tubize ») — lu, jamais écrit. */
  reactiveAt?: string
  reactiveMotif?: string
  /** Photo du candidat : date de dépôt ('' = aucune) — lu, jamais écrit (GET/POST/DELETE /candidates/photo). */
  photoAt?: string
  leadStatus?: string; source?: string; campaignId?: number | null
  manual?: boolean; notesText?: string; createdBy?: string; createdAt?: string
  // Badges de fraîcheur : date de la dernière validation d'étape (absente = jamais).
  stageChangedAt?: string
  /** Date de validation de chaque étape franchie, par index d'étape. Absent =
   *  le serveur garde ce qu'il a. Les dossiers d'avant n'ont que la dernière
   *  (stageChangedAt) : voir `dateEtape`. */
  stageDates?: Record<string, string>
  /** Cases cochées à la main, par index d'étape puis clé de case. */
  jalons?: Record<string, Record<string, JalonEtat>>
  // Profil : sexe + tranche d'âge (badges de la fiche).
  gender?: 'homme' | 'femme' | ''
  ageBracket?: string
  // Priorité commerciale A/B/C/D choisie à l'encodage ('' = non classé).
  priority?: string
  // Relances : dernière activité côté fiche (notes, appels, documents reçus…)
  // + marqueur d'archivage automatique (réversible via « Réactiver »).
  lastActivityAt?: string
  /** Dernière arrivée du lead par lui-même (page franchise, Meta) — serveur seul. */
  leadAt?: string
  /** Premier e-mail réellement parti vers lui (serveur, lecture seule) : il n'est plus « Nouveau ». */
  premierMailAt?: string
  /** Ce qu'il est advenu du premier e-mail de contact (serveur, lecture seule
   *  — `premier_mail_etats`) : colonne « 1er e-mail » du Parcours. */
  premierMail?: PremierMail | null
  /** Badge « Nouveau » retiré d'un bloc à cette date (serveur, lecture seule ;
   *  client, oct. 2026 : « retire tout le badge Nouveau, one shot »). */
  nouveauRetire?: string
  /** Réponses SMS pas encore lues (serveur, lecture seule) : nombre, dernier texte, date. */
  smsNonLu?: { n: number; texte: string; at: string } | null
  /** Ses réponses au questionnaire ouvertes par l'équipe ('' = jamais ; serveur,
   *  lecture seule — POST /forms/lu) : un questionnaire rempli avant n'est plus « à lire ». */
  questLuAt?: string
  /** Passé au Suivi franchisé du cockpit le ('' = pas encore ; serveur, lecture seule — plan 4). */
  suiviFranchiseLe?: string
  /** Dernier SMS jamais remis sur son téléphone (accusé de l'opérateur ; serveur, lecture seule). */
  smsNonDelivre?: { statut: string; at: string; to: string } | null
  /** Archivé automatiquement : aucun mouvement depuis le seuil (90 jours, serveur, `crm_archivage_immobiles`).
   *  Réversible — « Réactiver » le remet à false. Un dossier archivé compte partout comme un dossier arrêté :
   *  lire `estFerme(c)`, jamais `!c.closed` seul. */
  autoArchived?: boolean
  /** Contact tant que l'appel n'a pas eu lieu, candidat une fois l'étape de
   *  bascule franchie. **Décidé par le serveur** (write_state) : le navigateur
   *  le lit pour trier ses écrans, il ne l'écrit jamais lui-même. */
  personStatus?: PersonStatus
  convertedAt?: string
  convertedBy?: string
}

/** Les deux moments du parcours — voir `personStatus`. */
export type PersonStatus = 'contact' | 'candidat'

/** Index de l'étape de bascule ; -1 si aucune n'est marquée (parcours non configuré). */
export const basculeIdx = (stages: Stage[]): number => stages.findIndex((s) => s.isBascule)

/** Une personne est-elle déjà candidate ? On se fie au statut serveur quand il
 *  existe ; à défaut (fiche pas encore réenregistrée) on retombe sur l'étape. */
export const isCandidat = (c: Candidate, stages: Stage[]): boolean => {
  if (c.personStatus) return c.personStatus === 'candidat'
  const b = basculeIdx(stages)
  return b >= 0 && c.stageIdx > b
}
export const isContact = (c: Candidate, stages: Stage[]): boolean => !isCandidat(c, stages)

/** Tranches d'âge proposées dans la fiche (badges à sélection unique). */
export const AGE_BRACKETS = ['<25', '25-35', '35-45', '45-55', '55+']

/** Provenances proposées pour un candidat (source / plateforme). */
export const CANDIDATE_SOURCES = ['Facebook', 'Google', 'Instagram', 'Référence', 'Site web', 'Événement', 'LinkedIn', 'Autre']

/** Types de campagne marketing proposés. */
export const CAMPAIGN_TYPES = ['Acquisition', 'Notoriété', 'Retargeting', 'Référence', 'Événement', 'Autre']

/** Plateformes / sources d'une campagne marketing. */
export const CAMPAIGN_PLATFORMS = ['Facebook', 'Google', 'Instagram', 'Référence', 'Site web', 'Événement', 'LinkedIn', 'Autre']
/** Motifs de clôture / d'abandon d'un dossier candidat. */
export const CLOSURE_REASONS = [
  'Parcours abouti — boutique ouverte',
  'Financement refusé',
  'Apport insuffisant',
  'Candidat non retenu',
  'Désistement du candidat',
  'Injoignable / sans réponse',
  'Projet reporté',
  'Zone indisponible',
  'Emplacement attribué à un autre candidat',
  'Autre',
]
/** Clôture « aboutie » (succès) vs abandon : la boutique a ouvert. */
/**
 * « Le garder autrement » (fenêtre d'arrêt) : ce qu'on fait d'un candidat
 * qu'on ne fait plus avancer, sans couper le lien. Le parcours reste OUVERT ;
 * seul `leadStatus` change, et une note datée rejoint le fil.
 */
export const STATUTS_GARDER = [
  { value: 'Newsletter', hint: 'On garde le lien par la newsletter, sans parcours actif.' },
  { value: 'À recontacter', hint: 'Le projet tient, mais plus tard — on reprendra contact.' },
  { value: 'Mauvais moment', hint: 'Intéressé, indisponible aujourd’hui (financement, emploi…).' },
  { value: 'Profil à revoir', hint: 'À reprendre quand un élément du dossier aura changé.' },
]
/** Choix « retirer le statut » : proposé seulement quand le dossier en porte un. */
export const GARDER_AUCUN = '__aucun__'
export const isSuccessClosure = (r?: string) => !!r && /abouti|ouverte/i.test(r)
/** Candidat converti : parcours abouti (boutique ouverte) ou statut « Converti ». */
export const isConverted = (c: Candidate) => isSuccessClosure(c.closureReason) || /converti/i.test(c.leadStatus || '')
/** Candidat ayant arrêté/abandonné son parcours (dossier clôturé sans aboutir). */
export const isAbandoned = (c: Candidate) => !!c.closed && !isSuccessClosure(c.closureReason)
/**
 * A-t-il signé ? L'étape « Signature » (`etapeSig`, donnée par le serveur) est
 * VALIDÉE — son étape courante est au-delà —, ou le dossier est passé au Suivi
 * franchisé du cockpit (`suiviFranchiseLe`, plan 4 : il reste sur l'étape
 * « Signature »), ou le parcours a abouti. Même règle que `proj_a_signe`
 * (lib/projets.php) : c'est elle qui ouvre les plans d'implantation au candidat
 * (client : rien avant la signature).
 */
export const aSigne = (c: Candidate, etapeSig: number | null) =>
  etapeSig != null && (c.closed ? isSuccessClosure(c.closureReason) : (!!c.suiviFranchiseLe || c.stageIdx > etapeSig))
/** Étape exacte où le candidat s'est arrêté (fige closedStageIdx, sinon l'étape courante). */
export const stopStage = (c: Candidate) => (c.closedStageIdx ?? c.stageIdx)

/* ---- Badges de fraîcheur (pipeline & « Par localisation ») ----------------
 * « Nouveau » pendant les 24 h qui suivent l'encodage, puis J+n selon
 * l'INACTIVITÉ : le compteur repart à zéro à chaque validation d'étape
 * (stageChangedAt), sinon il court depuis l'encodage. Paliers de couleur :
 * 2 j neutre, 4 j ambre, 7 j bordeaux, 10 j piste morte (💀).
 * Aucun badge pour un dossier clôturé ou sans date d'encodage. */
export type Freshness = { kind: 'new' } | { kind: 'age'; days: number; tier: 0 | 2 | 4 | 7 | 10 }

const parseDbDate = (s?: string): Date | null => {
  if (!s) return null
  const m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?/.exec(s.trim())
  if (!m) return null
  return new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]), Number(m[4] ?? 0), Number(m[5] ?? 0), Number(m[6] ?? 0))
}

export function freshness(c: Candidate, now = Date.now()): Freshness | null {
  if (c.closed) return null
  const created = parseDbDate(c.createdAt)
  if (!created) return null
  if (now - created.getTime() < 24 * 3600_000) return { kind: 'new' }
  const ref = parseDbDate(c.stageChangedAt) ?? created
  const days = Math.floor((now - ref.getTime()) / 86_400_000)
  // Badge toujours allumé (demande client) : avant 2 j d'inactivité, palier 0
  // — pastille neutre très claire, « tout va bien ».
  return { kind: 'age', days, tier: days >= 10 ? 10 : days >= 7 ? 7 : days >= 4 ? 4 : days >= 2 ? 2 : 0 }
}

/** Info-bulle du badge : « Encodé le 28/07/2026 par Pierre · dernière étape validée le 04/08/2026 ». */
export function freshTip(c: Candidate): string {
  const fmt = (s?: string) => {
    const d = parseDbDate(s)
    return d ? `${String(d.getDate()).padStart(2, '0')}/${String(d.getMonth() + 1).padStart(2, '0')}/${d.getFullYear()}` : ''
  }
  const parts: string[] = []
  const enc = fmt(c.createdAt)
  if (enc) parts.push(`Encodé le ${enc}${c.createdBy ? ` par ${c.createdBy}` : ''}`)
  const st = fmt(c.stageChangedAt)
  if (st) parts.push(`dernière étape validée le ${st}`)
  const f = freshness(c)
  if (f?.kind === 'age' && f.tier === 10) parts.push('piste morte ?')
  return parts.join(' · ')
}

/** Horodatage « maintenant » au format DATETIME de la base (heure locale). */
export const nowDb = () => {
  const d = new Date(); const p = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}:${p(d.getSeconds())}`
}

/** « 21/08 » (ou « 21/08/2025 » hors de l'année en cours) ; '' sans date. */
export const jjmm = (s?: string | null): string => {
  const d = parseDbDate(s ?? undefined)
  if (!d) return ''
  const p = (n: number) => String(n).padStart(2, '0')
  return `${p(d.getDate())}/${p(d.getMonth() + 1)}${d.getFullYear() !== new Date().getFullYear() ? '/' + d.getFullYear() : ''}`
}
/** Date (format base) d'un objet Date. */
export const enDb = (d: Date) => {
  const p = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())} ${p(d.getHours())}:${p(d.getMinutes())}:${p(d.getSeconds())}`
}

/** Date de VALIDATION de l'étape i ('' = inconnue ou pas franchie). Un dossier
 *  d'avant la feuille du parcours n'a que la dernière : stageChangedAt, qui est
 *  la date de validation de l'étape qui précède celle en cours. */
export function dateEtape(c: Candidate, i: number): string {
  if (i < 0) return ''
  const d = (c.stageDates ?? {})[String(i)]
  if (d) return d
  return i === c.stageIdx - 1 ? (c.stageChangedAt ?? '') : ''
}
/** Début de l'étape i : la validation de la précédente ; pour la première,
 *  l'arrivée du dossier. */
export function debutEtape(c: Candidate, i: number): string {
  if (i <= 0) return c.leadAt || c.createdAt || ''
  return dateEtape(c, i - 1)
}
/**
 * Délai minimum de l'étape i : depuis quand il court, à partir de quand on
 * peut valider. `des` null quand le début est inconnu (dossier d'avant) — la
 * fiche le dit et propose de saisir la date. Un mois = le même jour du mois
 * suivant (jamais 30 jours : du 1er octobre, ce serait le 31, un jour trop tôt).
 */
export function delaiEtape(stage: Stage | undefined, c: Candidate, i: number): { n: number; unite: 'jours' | 'mois'; depuis: string; des: Date | null; ref: number } | null {
  const n = stage?.delaiMin ?? 0
  if (!stage || !n || n <= 0) return null
  const unite = stage.delaiUnite === 'mois' ? 'mois' : 'jours'
  // L'étape dont la validation fait partir le délai : celle réglée (antérieure),
  // sinon la précédente ; -1 = l'arrivée du dossier.
  const ref = stage.delaiDepuis != null && stage.delaiDepuis >= 0 && stage.delaiDepuis < i ? stage.delaiDepuis : i - 1
  const depuis = ref >= 0 ? dateEtape(c, ref) : debutEtape(c, 0)
  const d0 = parseDbDate(depuis)
  if (!d0) return { n, unite, depuis: '', des: null, ref }
  const des = new Date(d0.getFullYear(), d0.getMonth(), d0.getDate())
  if (unite === 'mois') {
    const jour = des.getDate()
    des.setDate(1); des.setMonth(des.getMonth() + n)
    des.setDate(Math.min(jour, new Date(des.getFullYear(), des.getMonth() + 1, 0).getDate()))
  } else des.setDate(des.getDate() + n)
  return { n, unite, depuis, des, ref }
}

/** Réécrit les clés d'étape d'une table {idx: …} quand une étape bouge ou
 *  disparaît (null = étape supprimée → entrée retirée). */
export function remapEtapes<T>(o: Record<string, T> | undefined, map: (idx: number) => number | null): Record<string, T> | undefined {
  if (!o) return o
  const out: Record<string, T> = {}
  Object.entries(o).forEach(([k, v]) => { const j = map(Number(k)); if (j !== null && Number.isFinite(j)) out[String(j)] = v })
  return out
}

export type Zone = { name: string; type: string; kind: 'available' | 'shop' | 'target'; meta: string }

// Localisation d'un candidat qui n'a pas encore d'emplacement attribué.
export const PENDING_ZONE = 'En attente'

export const AV = ['#8D1D2C', '#1C1A17', '#7A2E4A', '#6b4420', '#3F5B4C']

export const STAGES: Stage[] = [
  { name: 'Dossier reçu', blocking: false, subject: 'Votre projet de boulangerie L’Atelier by…',
    body: "Bonjour {prenom},\n\nNous vous remercions pour l’intérêt que vous portez à notre concept de boulangerie « L’Atelier by… ». Nous sommes ravis d’apprendre que vous envisagez d’ouvrir votre propre boulangerie avec notre concept.\n\nComme nous envisageons de partager votre projet, et avant de vous contacter, nous vous demandons de répondre aux questions suivantes qui nous permettront de cerner vos ambitions :\n1. Quel âge avez-vous ?\n2. Quelle est votre situation professionnelle actuelle ?\n3. Êtes-vous ou avez-vous été indépendant ?\n4. Envisagez-vous d’exploiter votre business en famille ?\n5. Avez-vous une expérience managériale ?\n6. Quels sont les fonds propres dont vous disposez pour investir dans votre business ?\n\nLors de notre entretien, nous aurons l’occasion de parler de toutes les étapes et de préparer la suite de votre projet.\n\nDès votre retour de mail, nous vous rappelons.\nNous serons ravis de vous rencontrer par la suite.\n\n👉 Découvrir notre concept : https://franchise.atelierby.be/\n\nBien cordialement\n\nPierre Boseret\nChercheur de Franchisés talentueux pour L’Atelier by…",
    docs: [{ name: 'CV', required: true }, { name: 'Lettre de motivation', required: true }] },
  { name: 'Analyse & validation du dossier', blocking: true, subject: 'Votre dossier est validé',
    body: "Bonjour {prenom},\n\nBonne nouvelle : votre dossier est validé ! Nous aimerions vous rencontrer. Répondez à cet e-mail pour convenir d'un créneau d'entretien.\n\nPierre Boseret — L'Atelier By",
    docs: [{ name: "Pièce d'identité", required: true }, { name: "Justificatif de capacité d'apport", required: true }] },
  { name: 'Entretien découverte', blocking: true, subject: 'Confirmation de votre entretien découverte',
    body: "Bonjour {prenom},\n\nVotre entretien découverte est confirmé le {date}. Nous parlerons de votre projet, de votre zone ({zone}) et répondrons à toutes vos questions.\n\nÀ bientôt,\nL'équipe recrutement",
    docs: [] },
  { name: 'Immersion en boutique', blocking: false, subject: "Votre programme d'immersion",
    body: "Bonjour {prenom},\n\nVoici le programme de votre immersion en boutique. Merci de nous retourner la convention signée avant votre premier jour.\n\nL'équipe L'Atelier By",
    docs: [{ name: "Convention d'immersion signée", required: true }] },
  { name: 'Formation aux 3 métiers', blocking: false, subject: 'Votre planning de formation',
    body: "Bonjour {prenom},\n\nVotre formation aux 3 métiers démarre bientôt. Vous trouverez le planning détaillé en pièce jointe.\n\nL'équipe formation",
    docs: [{ name: "Attestation sur l'honneur", required: false }] },
  { name: 'DIP & signature du contrat', blocking: true, subject: 'Remise du DIP et du contrat de franchise',
    body: "Bonjour {prenom},\n\nVeuillez trouver le Document d'Information Précontractuelle (DIP) et le contrat de franchise. Le délai légal de réflexion est de 1 mois avant la signature.\n\nL'équipe L'Atelier By",
    docs: [{ name: 'DIP signé', required: true }, { name: 'Contrat de franchise signé', required: true }, { name: "Justificatif d'apport", required: true }] },
  { name: 'Montage financier', blocking: true, subject: 'Validation de votre montage financier',
    body: "Bonjour {prenom},\n\nFélicitations, votre montage financier est validé. Nous pouvons avancer vers la signature du bail et la préparation de l'ouverture.\n\nL'équipe L'Atelier By",
    docs: [{ name: 'Business plan', required: true }, { name: 'Accord de principe bancaire', required: true }] },
  { name: 'Ouverture de la boutique', blocking: false, subject: "Félicitations — préparons l'ouverture",
    body: "Bonjour {prenom},\n\nLe grand jour approche ! Voici la checklist finale avant l'ouverture de votre boutique ({zone}).\n\nToute l'équipe L'Atelier By",
    docs: [{ name: 'Bail commercial', required: true }, { name: "Attestations d'assurance", required: true }, { name: 'Enregistrement AFSCA', required: true }] },
]

// Aucune zone de démonstration : les emplacements réels sont créés depuis
// l'onglet « Emplacements » du CRM (crm_cd_opportunities).
export const ZONES: Zone[] = []

// No demo candidates — the CRM loads real candidates from the API.
export const CANDIDATES: Candidate[] = []

export const initials = (n: string) => n.trim().split(/\s+/).map((w) => w[0]).slice(0, 2).join('').toUpperCase()
export const docLabel = (n: number) => (n === 0 ? 'Aucun document' : n + (n > 1 ? ' documents' : ' document'))
export const clamp = (i: number, n: number) => Math.max(0, Math.min(i, n - 1))

export function avatar(i: number, sz = 36): React.CSSProperties {
  return { width: sz, height: sz, borderRadius: '50%', background: AV[i % AV.length], color: '#fff', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: sz < 32 ? '11px' : '12.5px', fontWeight: 600, flex: '0 0 auto', letterSpacing: '.02em' }
}

/* ------------------------------------------------------------------ *
 * Phases du parcours — des tranches d'étapes nommées et colorées.
 *
 * Quatorze étapes alignées se lisent mal : on ne sait pas d'un coup d'œil si
 * le dossier est encore en discussion ou déjà en formation. Une phase groupe
 * des étapes CONTIGUËS sous un nom et une couleur.
 *
 * Une phase se définit par son DÉBUT seulement, jamais par un intervalle : sa
 * fin est le début de la suivante. Ce choix rend les trous et les
 * chevauchements structurellement impossibles — et dans une application où
 * l'on ajoute, déplace et supprime des étapes en permanence, c'est ce qui
 * évite les bandes fantômes après réorganisation.
 * ------------------------------------------------------------------ */
export type Phase = {
  name: string
  /** Couleur de la bande, en hexadécimal (#rrggbb). */
  color: string
  /** Index (0-based) de la première étape de la phase. */
  start: number
}

/** Découpage proposé par défaut — modifiable dans Paramètres → Étapes. */
export const DEFAULT_PHASES: Phase[] = [
  { name: 'Précontrat', color: '#8D1D2C', start: 0 },
  { name: 'Contrat', color: '#E38A3C', start: 5 },
  { name: 'Formation', color: '#1A6629', start: 9 },
]

/** Une couleur utilisable, ou le gris neutre si la saisie ne dit rien. */
export const phaseColor = (v: unknown): string => {
  const c = String(v ?? '').trim()
  if (/^#[0-9a-f]{6}$/i.test(c)) return c.toLowerCase()
  // #abc → #aabbcc : les sélecteurs de couleur des navigateurs rendent parfois
  // la forme courte, la refuser afficherait du gris sans raison.
  if (/^#[0-9a-f]{3}$/i.test(c)) return ('#' + c[1] + c[1] + c[2] + c[2] + c[3] + c[3]).toLowerCase()
  return '#7A736A'
}

/** La phase d'une étape (index 0-based) : la dernière qui commence avant elle ; null sans phases. */
export const phaseDe = (phases: Phase[], idx: number): Phase | null => {
  let p: Phase | null = null
  for (const x of phases) if (x.start <= idx) p = x
  return p
}

/** Noir ou blanc sur la bande, selon ce qui se lit. */
export const phaseInk = (bg: string): string => {
  const c = phaseColor(bg)
  const [r, g, b] = [1, 3, 5].map((i) => parseInt(c.slice(i, i + 2), 16) / 255)
  // Luminance relative (WCAG) : le vert pèse plus que le bleu à l'œil.
  const lin = (v: number) => (v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4))
  return 0.2126 * lin(r) + 0.7152 * lin(g) + 0.0722 * lin(b) > 0.42 ? '#1C1A17' : '#fff'
}

/**
 * Remet la liste d'aplomb : bornée aux étapes qui existent, triée, sans
 * doublon de départ, et la première phase ramenée à l'étape 1 — sans quoi les
 * premières étapes n'appartiendraient à aucune phase. Liste vide = pas de
 * phases, la fonctionnalité est simplement éteinte.
 */
export function normalizePhases(list: Phase[] | null | undefined, N: number): Phase[] {
  if (!Array.isArray(list) || N <= 0) return []
  const out: Phase[] = []
  const debuts = new Set<number>()
  for (const p of [...list].sort((a, b) => (a?.start ?? 0) - (b?.start ?? 0))) {
    const nom = String(p?.name ?? '').trim().slice(0, 60)
    if (!nom) continue
    const start = Math.max(0, Math.min(N - 1, Math.round(Number(p?.start) || 0)))
    if (debuts.has(start)) continue          // deux phases ne peuvent pas commencer au même endroit
    debuts.add(start)
    out.push({ name: nom, color: phaseColor(p?.color), start })
  }
  if (out.length) out[0] = { ...out[0], start: 0 }
  return out
}

/* ------------------------------------------------------------------ *
 * Lire une date et une heure dans une réponse de questionnaire.
 *
 * Sert à proposer « Mettre à l'agenda » sur les réponses qui portent un
 * créneau. Le principe : on ne propose le geste que quand on sait lire —
 * proposer un encodage sur une lecture douteuse ferait pire que rien.
 *
 * Trois degrés :
 *  – 'certain'  : le type de question garantit la forme (Date et heure,
 *                 Rendez-vous), ou le texte porte une date ET une heure
 *                 sans ambiguïté ;
 *  – 'probable' : une date lue dans du texte libre, ou sans heure. On
 *                 propose, mais l'écran le dit et n'invente pas l'heure ;
 *  – null       : rien de lisible. Pas de bouton, pas de faux-semblant.
 * ------------------------------------------------------------------ */
export type CreneauLu = { date: string; heure: string; sur: 'certain' | 'probable' }

const MOIS_FR: Record<string, number> = {
  janvier: 1, fevrier: 2, mars: 3, avril: 4, mai: 5, juin: 6,
  juillet: 7, aout: 8, septembre: 9, octobre: 10, novembre: 11, decembre: 12,
}
/** Sans accents ni casse : « août » et « Aout » désignent le même mois. */
const platt = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const p2 = (n: number) => String(n).padStart(2, '0')

/**
 * L'année quand elle n'est pas écrite (« lundi 24 août à 11h00 »). On prend
 * celle qui place la date dans les douze mois à venir : une réponse de
 * questionnaire parle d'un rendez-vous futur, jamais de l'an dernier.
 */
function anneeProbable(mois: number, jour: number, aujourdhui = new Date()): number {
  const an = aujourdhui.getFullYear()
  const cetteAnnee = new Date(an, mois - 1, jour)
  const veille = new Date(aujourdhui); veille.setHours(0, 0, 0, 0); veille.setDate(veille.getDate() - 1)
  return cetteAnnee >= veille ? an : an + 1
}

/**
 * Une réponse telle que la fiche l'affiche. Le questionnaire demande la date
 * de naissance, jamais l'âge (il se calcule, et reste juste l'an prochain) :
 * « 12/03/1985 (41 ans) ». Le reste est montré tel quel.
 */
export function reponseLisible(a: { label: string; value: string; ftype?: string }, maintenant = new Date()): string {
  if (a.ftype === 'date' && /naissance|geboorte|birth/i.test(a.label)) {
    const m = a.value.trim().match(/^(\d{4})-(\d{2})-(\d{2})$/)
    if (m) {
      const mo = maintenant.getMonth() + 1
      const age = maintenant.getFullYear() - +m[1] - (mo < +m[2] || (mo === +m[2] && maintenant.getDate() < +m[3]) ? 1 : 0)
      if (age >= 0 && age < 120) return `${m[3]}/${m[2]}/${m[1]} (${age} ans)`
    }
  }
  return a.value
}

export function lireCreneau(valeur: string, ftype?: string): CreneauLu | null {
  const v = (valeur ?? '').trim()
  if (!v) return null
  // Seul le TYPE de question garantit la forme. Une date lue dans du texte
  // libre reste « probable », même quand la lecture paraît nette : c'est le
  // contexte qui manque, pas les chiffres — « le 24/08 » peut être une date
  // de disponibilité comme la date d'un courrier reçu.
  // « Disponibilités » : la première ligne porte le premier jour choisi, et son
  // premier moment l'heure (« Mercredi 21/10/2026 : Matin (9 h – 12 h) »).
  const typeSur = ftype === 'datetime' || ftype === 'rendezvous' || ftype === 'dispo'
  const degre = (heure: string): 'certain' | 'probable' => (typeSur && heure ? 'certain' : 'probable')

  // 1. « 2026-08-24 11:00 » / « 2026-08-24T11:00 » — la forme que nous
  //    écrivons nous-mêmes (question « Date et heure »).
  let m = v.match(/(\d{4})-(\d{2})-(\d{2})[T ](\d{1,2})[:h](\d{2})/)
  if (m) { const h = `${p2(+m[4])}:${m[5]}`; return { date: `${m[1]}-${m[2]}-${m[3]}`, heure: h, sur: degre(h) } }
  m = v.match(/(\d{4})-(\d{2})-(\d{2})/)
  if (m) return { date: `${m[1]}-${m[2]}-${m[3]}`, heure: '', sur: 'probable' }

  // 2. « 24/08/2026 à 11h00 », et « le 24/08 vers 11h » — l'année peut
  //    manquer, l'heure aussi.
  m = v.match(/(\d{1,2})[/.](\d{1,2})(?:[/.](\d{2,4}))?/)
  if (m) {
    const jour = +m[1]
    const mois = +m[2]
    if (mois >= 1 && mois <= 12 && jour >= 1 && jour <= 31) {
      const an = m[3] ? (m[3].length === 2 ? 2000 + +m[3] : +m[3]) : anneeProbable(mois, jour)
      const h = heureDans(v)
      return { date: `${an}-${p2(mois)}-${p2(jour)}`, heure: h, sur: degre(h) }
    }
  }

  // 3. « lundi 24 août à 11h00 », « 24 août 2026 » — le mois en toutes
  //    lettres, l'année éventuellement absente.
  const plat = platt(v)
  m = plat.match(/(\d{1,2})\s+(janvier|fevrier|mars|avril|mai|juin|juillet|aout|septembre|octobre|novembre|decembre)\s*(\d{4})?/)
  if (m) {
    const jour = +m[1]
    const mois = MOIS_FR[m[2]]
    const an = m[3] ? +m[3] : anneeProbable(mois, jour)
    const h = heureDans(plat)
    return { date: `${an}-${p2(mois)}-${p2(jour)}`, heure: h, sur: degre(h) }
  }

  return null
}

/**
 * L'heure d'un texte : « 11h00 », « 11h », « 11:00 ». Rien si elle n'y est
 * pas — on ne devine pas une heure, une réunion à minuit n'a jamais été
 * proposée par personne.
 */
function heureDans(texte: string): string {
  const m = texte.match(/(?:^|[^\d/.-])(\d{1,2})\s*[h:]\s*(\d{2})?(?![\d])/)
  if (!m) return ''
  const h = +m[1]
  if (h > 23) return ''
  return `${p2(h)}:${m[2] ?? '00'}`
}

/**
 * Ce dossier est-il hors des listes de travail ?
 *
 * Parcours arrêté ou abouti (`closed`) OU archivé faute de mouvement (`autoArchived`, client 02/01/2027).
 * Les deux se comportent pareil PARTOUT : hors de « En cours », des compteurs, des lieux, des destinataires
 * d'office. C'est la seule lecture autorisée : un écran qui teste `!c.closed` seul recompte les archivés.
 */
export const estFerme = (c: Pick<Candidate, 'closed' | 'autoArchived'>): boolean => !!c.closed || !!c.autoArchived

/**
 * Quand ce dossier a-t-il bougé pour la dernière fois ?
 *
 * La PLUS RÉCENTE des trois dates, pas la première renseignée. L'ancienne
 * version prenait `stageChangedAt || lastActivityAt || createdAt` : dès qu'une
 * étape avait été validée un jour, la date d'étape gagnait pour toujours et
 * plus rien ne pouvait rafraîchir le compteur. On relançait un candidat, on
 * lui envoyait trois e-mails, et la fiche affichait toujours « 11 jours sans
 * mouvement » — parce que la seule date lue datait de la dernière validation.
 *
 * Une seule mesure pour tout l'écran : la ligne du Parcours, le filtre
 * Dormants et la fiche lisent cette fonction (la fiche avait sa propre
 * copie, restée sur l'ancienne règle).
 */
export function bouge(c: Candidate): number {
  const quand = (v?: string | null) => {
    const brut = (v ?? '').trim()
    if (!brut) return 0
    const t = new Date(brut.replace(' ', 'T')).getTime()
    return Number.isFinite(t) ? t : 0
  }
  return Math.max(quand(c.stageChangedAt), quand(c.lastActivityAt), quand(c.createdAt))
}

/** Horodatage de la base (« 2026-10-08 14:03:00 ») en millisecondes ; NaN si absent. */
export const quandMs = (v?: string | null): number => {
  const brut = (v ?? '').trim()
  if (!brut) return NaN
  return new Date(brut.replace(' ', 'T')).getTime()
}

/* --- Nouveau lead à appeler -------------------------------------------------
 * Un lead de campagne (page franchise, Facebook, Instagram) arrive à l'étape 1
 * sans rappel : rien ne le listait nulle part, et dans le Parcours il coulait
 * en bas, sous les dossiers qu'on travaille. Il n'attend pourtant qu'un appel.
 * La règle est DÉDUITE, jamais saisie — le dossier en sort de lui-même au
 * premier geste du consultant : appel consigné, note, e-mail d'étape,
 * rendez-vous, étape validée, rappel posé, arrêt.
 *
 * Une seule implémentation : le filtre « À traiter » du Parcours, son
 * compteur et son badge la lisent tous. */
const NOUVEAU_JOURS = 30
/** Ce que la création elle-même écrit autour de l'arrivée (accusé, langue…)
 *  n'est pas un geste du consultant. */
const MARGE_ARRIVEE_MS = 5 * 60 * 1000
/**
 * L'heure de sa dernière arrivée par lui-même (page franchise, Meta) : posée
 * à la création ET quand un dossier suivi refait une demande — il revient
 * alors dans la file. Fiches d'avant cette date : la création, si la fiche
 * est arrivée d'elle-même (une fiche encodée au CRM porte son auteur
 * `created_by` et le drapeau `manual`). NaN = pas un lead entrant.
 */
export function arriveeLead(c: Candidate): number {
  return quandMs(c.leadAt)
    || (c.manual || (c.createdBy ?? '').trim() ? NaN : quandMs(c.createdAt))
}
/* --- Réactivé par une newsletter -------------------------------------------
 * Client, oct. 2026 : « un CTA rapide qui réactive le lead en le remettant en
 * nouveau ». Le candidat a confirmé « 🙋 Je suis intéressé(e) » (bloc
 * « Intéressé ? » d'une newsletter, POST /nl/interet) : quelle que soit son
 * étape, il redevient « Nouveau » (badge abricot), « À appeler » (À traiter)
 * et tête de l'onglet Nouveaux (« Intéressés — à rappeler ») jusqu'au premier
 * geste du consultant (appel consigné, note, e-mail, étape…) — comme un
 * nouveau lead. Déduit de `reactiveAt`, jamais saisi. */
export function estReactive(c: Candidate, now = Date.now()): boolean {
  if (c.closed || c.autoArchived) return false
  const r = quandMs(c.reactiveAt)
  if (!Number.isFinite(r) || now - r > NOUVEAU_JOURS * 86400000) return false
  const bouge = Math.max(quandMs(c.lastActivityAt) || 0, quandMs(c.stageChangedAt) || 0)
  return !(bouge > r + MARGE_ARRIVEE_MS)
}
export function estNouveauLead(c: Candidate, aUnRappel: boolean, now = Date.now()): boolean {
  if (c.closed || c.autoArchived) return false
  // Réactivé : à appeler, même avec un ancien rappel (« recontacter dans 3 mois »).
  if (estReactive(c, now)) return true
  if (c.stageIdx !== 0) return false
  const arrive = arriveeLead(c)
  if (!Number.isFinite(arrive) || now - arrive > NOUVEAU_JOURS * 86400000) return false
  if (aUnRappel) return false
  // Le moindre mouvement après l'arrivée le sort de la file.
  const bouge = Math.max(quandMs(c.lastActivityAt) || 0, quandMs(c.stageChangedAt) || 0)
  return !(bouge > arrive + MARGE_ARRIVEE_MS)
}
/* --- Nouveau dossier (badge abricot du Parcours) ----------------------------
 * Client, oct. 2026 : « rajouter un badge abricot si nouveau », puis « une
 * fois que le premier mail a été envoyé, il n'est plus nouveau ». Un dossier
 * est « Nouveau » tant qu'AUCUN e-mail ne lui est parti (`premierMailAt`) —
 * et, au plus, s'il n'a pas quitté la 1re étape, NOUVEAU_DOSSIER_JOURS après
 * son arrivée ; une fiche encodée depuis moins de 24 h l'est quelle que soit
 * son étape (l'ancien point vert). Ce n'est pas le motif « À appeler », qui
 * sort de la file au premier geste. Déduit, jamais saisi. */
export const NOUVEAU_DOSSIER_JOURS = 7
/** Son arrivée : la dernière demande venue d'elle-même, sinon la création. */
export const arriveeDossier = (c: Candidate): number => quandMs(c.leadAt) || quandMs(c.createdAt)
export function estNouveauDossier(c: Candidate, now = Date.now()): boolean {
  if (c.closed || c.autoArchived) return false
  // Réactivé par une newsletter : « Nouveau » de nouveau, NOUVEAU_DOSSIER_JOURS au plus.
  if (estReactive(c, now) && now - quandMs(c.reactiveAt) < NOUVEAU_DOSSIER_JOURS * 86400000) return true
  // Client : « une fois que le premier mail a été envoyé (étape 1 — Dossier
  // reçu), il n'est plus nouveau ». L'accusé automatique compte aussi.
  if ((c.premierMailAt ?? '').trim()) return false
  // Retiré d'un bloc (une fois) : seule une arrivée POSTÉRIEURE le rallume —
  // nouvelle fiche, ou nouvelle demande qui avance lead_at.
  const retire = quandMs(c.nouveauRetire)
  if (Number.isFinite(retire) && !(arriveeDossier(c) > retire)) return false
  const cree = quandMs(c.createdAt)
  if (Number.isFinite(cree) && now - cree < 24 * 3600_000) return true
  const arrive = arriveeDossier(c)
  return c.stageIdx === 0 && Number.isFinite(arrive) && now - arrive < NOUVEAU_DOSSIER_JOURS * 86400000
}

/** D'où il vient : la plateforme Meta, sinon la page franchise (qui ne pose pas de source). */
export const origineLead = (c: Candidate): string => (c.source ?? '').trim() || 'Page franchise'
/** « il y a 3 h » — la durée d'attente d'un lead, en clair. */
export const ilYa = (t: number, now = Date.now()): string => {
  const min = Math.max(0, Math.floor((now - t) / 60000))
  if (min < 1) return "à l'instant"
  if (min < 60) return `il y a ${min} min`
  const h = Math.floor(min / 60)
  if (h < 24) return `il y a ${h} h`
  const j = Math.floor(h / 24)
  return `il y a ${j} jour${j > 1 ? 's' : ''}`
}

/* --- Premier e-mail de contact ---------------------------------------------
 * Client, oct. 2026 : « je ne sais pas qui a reçu le premier et qui ne l'a pas
 * reçu ». Maquette B retenue : une colonne « 1er e-mail » sur chaque ligne du
 * Parcours. Le serveur DÉDUIT l'état de la messagerie (`premier_mail_etats`) ;
 * ici, seulement sa lecture. */
export type PremierMail = {
  statut: 'recu' | 'parti' | 'revenu' | 'echec' | 'jamais' | 'sans_adresse'
  /** 1er envoi réussi (parti / reçu / revenu) ou dernier échec. */
  at?: string
  par?: string
  sujet?: string
  /** Nombre d'e-mails partis à cette adresse (ou d'échecs). */
  n?: number
  dernier?: string
  /** Preuve de réception, postérieure au 1er envoi. */
  preuve?: { type: 'formulaire' | 'reponse' | 'lien'; at: string }
  /** Rebond : arrivé le…, raison donnée par le serveur. Échec : sa raison. */
  revenuAt?: string
  motif?: string
  /** « Jamais » à CETTE adresse, mais parti à une ancienne (corrigée depuis). */
  ancienne?: string
}
/** Importé en silence (historique Meta, fichier) : aucun accusé n'est parti. */
export const importeEnSilence = (c: Candidate): boolean => (c.notes ?? []).some((n) => /Importé depuis /.test(n.text))
/**
 * « Rien reçu » : un dossier OUVERT, encore à la 1re étape, qui a une adresse
 * et à qui rien n'est jamais parti (ou seulement des échecs). C'est la cible
 * de l'envoi groupé du 1er e-mail. Les étapes suivantes n'en sont pas : le
 * premier contact a eu lieu autrement, et l'accusé « Dossier reçu » y serait
 * faux.
 */
export const rienRecu = (c: Candidate): boolean =>
  !c.closed && !c.autoArchived && c.stageIdx === 0 && !!(c.email ?? '').trim()
  && (c.premierMail?.statut === 'jamais' || c.premierMail?.statut === 'echec')
/** Son dernier e-mail est revenu (adresse refusée) — à corriger, à toute étape. */
export const mailRevenu = (c: Candidate): boolean => !c.closed && !c.autoArchived && c.premierMail?.statut === 'revenu'
/**
 * Onglet doré « Nouveaux » du menu (client, oct. 2026 : « les nouveaux — ceux
 * à qui on doit envoyer le premier mail ») : les dossiers OUVERTS, encore à la
 * 1re étape, que le premier e-mail n'a pas atteints. Trois cas, trois gestes :
 * l'envoyer (`rienRecu`), corriger l'adresse (revenu), la demander (aucune).
 */
export type GroupeNouveau = 'interesse' | 'envoyer' | 'revenu' | 'adresse'
export const GROUPES_NOUVEAU: Record<GroupeNouveau, { rang: number; label: string }> = {
  interesse: { rang: 0, label: '🙋 Intéressés — à rappeler' },
  envoyer: { rang: 1, label: 'Premier e-mail à envoyer' },
  revenu: { rang: 2, label: 'E-mail revenu · adresse à corriger' },
  adresse: { rang: 3, label: 'Sans adresse e-mail · à demander' },
}
export function groupeNouveau(c: Candidate): GroupeNouveau | null {
  if (c.closed || c.autoArchived) return null
  // « 🙋 Je suis intéressé(e) » d'une newsletter, à n'importe quelle étape.
  if (estReactive(c)) return 'interesse'
  if (c.stageIdx !== 0) return null
  if (rienRecu(c)) return 'envoyer'
  if (c.premierMail?.statut === 'revenu') return 'revenu'
  if (!(c.email ?? '').trim()) return 'adresse'
  return null
}

/* --- À traiter --------------------------------------------------------------
 * Ce qui attend un geste du consultant, et pourquoi. C'était le panneau
 * « Actions requises » de l'Accueil ; l'Accueil retiré (« il ne sert à
 * rien »), la file devient le premier filtre du Parcours. Des motifs
 * déduits, jamais saisis : pas de croix pour écarter un dossier, il sort
 * d'ici par le geste qu'il attend (appel, note, e-mail, étape, rappel, arrêt).
 *
 * UN motif par dossier, le plus urgent : un nouveau lead n'a par définition
 * aucun rappel ouvert, et un rappel échu dit déjà qu'il faut ouvrir la fiche
 * — y ajouter « bloqué » ne changerait rien au geste.
 */
export type MotifATraiter = 'nouveau' | 'sms' | 'revenu' | 'sms_ko' | 'rien_recu' | 'rappel' | 'bloque' | 'sans_email'
/** L'ordre de la file : celui qui attend un premier appel d'abord, puis celui
 *  qui vient de répondre par SMS (maquette validée, oct. 2026), puis le
 *  premier e-mail revenu ou jamais parti (maquette B, oct. 2026). */
export const RANG_A_TRAITER: Record<MotifATraiter, number> = { nouveau: 0, sms: 1, revenu: 2, sms_ko: 3, rien_recu: 4, rappel: 5, bloque: 6, sans_email: 7 }
/**
 * Son dernier SMS n'est jamais arrivé sur son téléphone (accusé de l'opérateur :
 * non délivré, expiré, refusé) — le numéro est sans doute faux. Il sort de
 * « À traiter » par un geste après l'accusé (appel consigné, note…), par un
 * numéro corrigé ou par un SMS suivant remis (le serveur ne le rend plus).
 */
export const smsNonDelivre = (c: Candidate): boolean =>
  !c.closed && !c.autoArchived && !!c.smsNonDelivre && (quandMs(c.lastActivityAt) || 0) <= (quandMs(c.smsNonDelivre.at) || 0)
/** Fin de la journée en cours : un rappel du jour est à traiter dès le matin. */
const finDuJour = (now: number): number => { const d = new Date(now); d.setHours(23, 59, 59, 999); return d.getTime() }
/** Le rappel ouvert qui tombe le plus tôt — échu, ou dû avant ce soir ? */
export const rappelEchu = (rappel: { dueAt: string } | null | undefined, now = Date.now()): boolean =>
  !!rappel && quandMs(rappel.dueAt) <= finDuJour(now)
/**
 * Pourquoi ce dossier est à traiter (null = rien à faire). `rappel` = son
 * prochain rappel ouvert (le plus tôt), s'il en a un. Dossier arrêté ou
 * auto-archivé : rien — un rappel oublié sur un dossier clos ne le rouvre pas.
 */
export function motifATraiter(c: Candidate, stages: Stage[], rappel: { dueAt: string } | null | undefined, now = Date.now()): MotifATraiter | null {
  if (c.closed || c.autoArchived) return null
  if (estNouveauLead(c, !!rappel, now)) return 'nouveau'
  // Il a répondu par SMS et personne n'a encore ouvert sa fiche.
  if ((c.smsNonLu?.n ?? 0) > 0) return 'sms'
  // Le premier e-mail : revenu (adresse refusée), ou jamais parti — le dossier
  // sort d'ici quand il part (envoi groupé, e-mail d'étape, message libre).
  if (mailRevenu(c)) return 'revenu'
  // Son dernier SMS n'est jamais arrivé (accusé de l'opérateur) : numéro à vérifier.
  if (smsNonDelivre(c)) return 'sms_ko'
  if (rienRecu(c)) return 'rien_recu'
  if (rappelEchu(rappel, now)) return 'rappel'
  if (c.waiting && stages[clamp(c.stageIdx, stages.length)]?.blocking) return 'bloque'
  if (!(c.email ?? '').trim()) return 'sans_email'
  return null
}

/**
 * Cellule d'export CSV (Excel). Un numéro (« +32 470… », « 0470… ») est écrit
 * ="…" : sinon Excel le prend pour un nombre (le 0 et le + disparaissent) ou
 * une formule. Toute autre valeur qui commencerait par = + - @ est neutralisée
 * par une apostrophe : ce sont des réponses venues de l'extérieur, une
 * « formule » glissée dans un formulaire ne doit rien exécuter.
 */
export const celluleCsv = (v: string) => {
  const t = (v ?? '').replace(/\r?\n/g, ' ').trim()
  if (/^[+0][\d\s().\/-]{6,}$/.test(t)) return `"=""${t}"""`
  const sur = /^[=+\-@\t]/.test(t) ? `'${t}` : t
  return `"${sur.replace(/"/g, '""')}"`
}

/** Back office de pilotage de marque (consultant_BO) — entrée « Pilotage de marque ↗ » du menu. */
export const PILOTAGE_MARQUE_URL = 'https://185.180.206.46/consulant_bo/'
/** L'Étude de faisabilité du CRM (le Scouting recopié du BO consultant, Développement) :
 *  c'est LÀ que se génère la pré-étude (dossier d'implantation PDF), à déposer ensuite sur
 *  l'emplacement. Lien `#scouting=lat,lng` (ou `#scouting=&cp=1480`) : le CRM s'ouvre sur
 *  l'écran et étudie le point — dans un nouvel onglet, l'assistant ou la fiche restent ouverts. */
export const scoutingUrl = (p: { lat?: number | null; lng?: number | null; cp?: string; lieu?: string }): string => {
  const q = new URLSearchParams()
  if (p.cp?.trim()) q.set('cp', p.cp.trim())
  if (p.lieu?.trim()) q.set('lieu', p.lieu.trim())
  const pt = p.lat != null && p.lng != null ? `${p.lat.toFixed(5)},${p.lng.toFixed(5)}` : ''
  const s = q.toString()
  return './#scouting=' + pt + (s ? '&' + s : '')
}

/** Emojis au trait (client, oct. 2026 : « éviter les icônes et emojis en
 *  couleur ») : la police monochrome du CRM (styles.css) les dessine, sauf
 *  ceux suivis du sélecteur U+FE0F, que le navigateur repasse en couleur.
 *  Pour un texte venu de la base (icône d'un type de newsletter…). */
export const mono = (s: string | null | undefined): string => (s || '').replace(/\uFE0F/g, '')

/** La localisation dans le nom d'un document ou d'un PDF (client, 5 nov. 2026 : « le nom du fichier doit
 *  intégrer la localisation ») : la ville de l'emplacement, sinon le lieu saisi sans son complément
 *  (« Hannut — Place … » → « Hannut ») ; « En attente » ne compte pas. */
export const lieuDuNomDoc = (ville?: string | null, zone?: string | null): string => {
  const v = (ville ?? '').trim() || ((zone ?? '').split(/\s+[—–-]\s+/)[0] ?? '').trim()
  return /^en attente$/i.test(v) ? '' : v
}
/** « Nom — Candidat » + « — Lieu » quand il est connu et pas déjà dans le nom. */
export const avecLieu = (nom: string, lieu: string): string =>
  lieu && !nom.toLowerCase().endsWith(lieu.toLowerCase()) ? `${nom} — ${lieu}` : nom
