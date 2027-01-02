/**
 * La fiche candidat — le seul endroit où l'on regarde et où l'on agit.
 *
 * Trois principes, empruntés aux ATS qui tiennent la route (Lever, Greenhouse,
 * Recruitee), contre les trois défauts de l'ancienne fiche :
 *
 *  1. Ce qui ne change pas reste FIXE. Le nom, les coordonnées et la ligne du
 *     parcours ne défilent jamais — on ne cherche pas ce qu'on relit sans arrêt.
 *  2. Le contenu lourd passe en ONGLETS, pas en empilement. L'ancienne fiche
 *     mettait le fil, les documents et les questionnaires l'un sous l'autre :
 *     il fallait descendre pour savoir s'il manquait une pièce. Chaque onglet
 *     porte son compteur, ce qui répond à la question sans cliquer.
 *  3. Une seule DÉCISION, toujours au même endroit. La barre du bas ne bouge
 *     pas : on valide (ou, à la dernière étape, on clôture), ou on arrête.
 *
 * C'est l'UNIQUE surface du parcours : l'ancien tiroir, l'ancienne modale
 * d'étape et la fenêtre « Requalifier » ont été retirés — ils faisaient la
 * même chose par trois chemins différents, et l'arrêt s'y perdait.
 */
import { useEffect, useRef, useState } from 'react'
import type { Candidate, Stage, Phase, JalonType, Formule } from './data'
import ChoixFormule from './ChoixFormule'
import { BadgeLangue } from './langueLieu'
import { bouge, clamp, estFerme, isSuccessClosure, dateEtape, jjmm } from './data'
import { ParcoursLigne } from './ParcoursLigne'
import { CarteLead, type NoteLead } from './noteLead'
import { smsStatutVue, libelleSmsStatut, type DossierSuivi, type PropositionAppel } from './api'
import ResumeAppel, { type ChoixAppel, type IssueAppel } from './ResumeAppel'

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const AMBRE = '#8A6215'
const BD = 'rgba(34,34,34,.09)'
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"

/** Une ligne du fil. `note` : c'est une annotation (index dans c.notes) —
 *  elle peut alors être épinglée en tête du fil, ou désépinglée. */
export type FilItem = {
  icon: string; title: string; sub: string; when: string; note?: { idx: number; private?: boolean; starred?: boolean }
  /** Un SMS (envoyé ou reçu) : il se lit en bulle, comme sur un téléphone ; `nouveau` = reçu pas encore lu. */
  sms?: { sens: 'out' | 'in'; texte: string; nouveau?: boolean; par?: string; statut?: string | null; statutAt?: string | null }
  /** La note d'arrivée d'un lead Facebook / Instagram, relue : elle se lit en carte (`CarteLead`). */
  lead?: NoteLead
}
/** Une pièce attendue à l'étape en cours. */
export type PieceDoc = { nom: string; requis: boolean; recu: boolean; quand?: string }
/**
 * Un questionnaire de l'étape. Soit le candidat y a répondu — on montre alors
 * ses réponses —, soit il est encore attendu, et on peut le remplir avec lui
 * au téléphone. Les deux cas vivaient dans deux écrans différents.
 */
export type Questionnaire = {
  nom: string
  quand?: string
  reponses?: number
  detail?: { label: string; value: string; ftype?: string }[]
  /** Attendu à l'étape mais pas encore rempli. */
  attendu?: boolean
  formId?: number
}

/** Une case de la feuille du parcours (étape consultée), prête à afficher. */
export type CaseEtape = {
  k: string; label: string; type: JalonType; requis: boolean
  fait: boolean
  /** Cochée par le CRM lui-même (e-mail parti, rendez-vous posé…) : rien à faire. */
  auto: boolean
  /** « envoyé le 02/10 à 09:14 », « lun. 12/10 · 10:00 · Corbais »… */
  detail: string
  mot?: string; valeur?: string
}
export type ActionCase =
  | { type: 'cocher'; mot?: string; valeur?: string; at?: string }
  | { type: 'decocher' }
  | { type: 'presence'; valeur: 'present' | 'absent' }
  | { type: 'resume'; texte: string }
/** Délai minimum avant de valider l'étape consultée (le mois DIP → signature). */
export type DelaiEtape = {
  /** « 1 mois après « Remise du DIP » ». */
  regle: string
  /** Début du délai (jj/mm) ; '' = inconnu (dossier d'avant). */
  depuis: string
  /** Premier jour où l'on peut valider (jj/mm) ; '' si le début est inconnu. */
  des: string
  /** Jours restants (≤ 0 = écoulé) ; null si le début est inconnu. */
  restant: number | null
  ecoule: number; total: number
  /** Corriger le début (le DIP remis en main propre un autre jour) : 'AAAA-MM-JJ'. */
  onDepuis?: (jour: string) => void
}

/** Un modèle de document relié à l'étape, générable pour ce candidat. */
export type ModeleDoc = { id: number; nom: string; auto: boolean; annexes?: number }

/** Les props de la fiche : App les calcule pour le dossier ouvert ; les assistants du parcours s'en servent (mêmes gestes). */
/**
 * Suivi franchisé basculé (plan 4) : le CRM s'arrête à l'étape « Signature », le suivi jusqu'à l'ouverture se fait au
 * cockpit. Absent = éteint : la fiche est celle d'avant.
 */
export type SuiviFiche = {
  /** L'étape « Signature » du parcours (-1 : aucune). */
  etapeSig: number
  /** Passé au Suivi franchisé (suiviFranchiseLe posé). */
  passe: boolean
  /** Pas encore passé mais signé selon la règle du serveur (pièce DocuSign comprise) : « Envoyer » se propose même avant
   *  l'étape Signature — un passage automatique raté se relance à la main. */
  signe: boolean
  /** Le dossier au cockpit (la pastille) ; null = en lecture ou illisible. */
  dossier: DossierSuivi | null
  /** Le passage de relais part (le cockpit peut mettre 15 s à répondre). */
  enCours: boolean
  /** Le dernier refus du passage ('' = aucun). */
  erreur: string
  /** « Envoyer au Suivi franchisé » ; `valider` = la validation de l'étape « Signature ». */
  onEnvoyer: (valider: boolean) => void
  /** Ouvre le dossier au cockpit (lien signé, nouvel onglet). */
  onOuvrir: () => void
  /** Relire l'état après un passage fait par le serveur (dépôt du contrat signé). */
  relire: () => void
}

/** Ce que la barre du bas propose à la place de « Valider l'étape » une fois basculé ; null = la barre d'avant. */
export function gesteSuivi(s: SuiviFiche | undefined, ici: number, clos: boolean): { ouvrir: boolean; valider: boolean; libelle: string; message: string } | null {
  if (!s || clos || s.etapeSig < 0) return null
  if (s.passe) return { ouvrir: true, valider: false, libelle: 'Ouvrir dans le Suivi franchisé ↗', message: '' }
  if (ici < s.etapeSig && !s.signe) return null
  return {
    ouvrir: false, valider: ici === s.etapeSig,
    libelle: s.enCours ? 'Envoi au Suivi franchisé…' : s.erreur ? '↻ Réessayer l’envoi au Suivi franchisé' : '→ Envoyer au Suivi franchisé',
    message: s.enCours ? 'Envoi au Suivi franchisé… (jusqu’à 15 s)' : s.erreur ? `Pas encore dans le Suivi franchisé · ${s.erreur}` : '',
  }
}

/** « J-12 » / « aujourd'hui » / « J+3 » : les jours jusqu'à l'ouverture. */
const joursOuverture = (n: number | null | undefined) => n == null ? '' : n > 0 ? `J-${n}` : n === 0 ? 'aujourd’hui' : `J+${-n}`

/** La pastille « Suivi franchisé · <étape> · J-n ↗ » de la fiche passée (236 px au plus, à côté de la formule ; dans le
 *  volet étroit de l'écran Candidats, sous le nom). Un clic ouvre le dossier. */
export function PastilleSuivi({ s }: { s: SuiviFiche }) {
  const d = s.dossier
  const bits = ['Suivi franchisé', d?.passe ? d.etapeNom || (d.etape ? `étape ${d.etape}` : '') : '', d?.passe ? joursOuverture(d.joursRestants) : ''].filter(Boolean)
  const ouv = d?.ouverture ? d.ouverture.split('-').reverse().join('/') : ''
  const titre = d?.passe
    ? `Dans le Suivi franchisé (cockpit) — étape ${d.etape ?? '?'}${d.total ? ` sur ${d.total}` : ''}${ouv ? ` · ouverture le ${ouv}` : ' · ouverture à dater'} — ouvrir le dossier`
    : 'Dans le Suivi franchisé (cockpit) — ouvrir le dossier'
  return (
    <button type="button" onClick={s.onOuvrir} title={titre} className="crm-fiche-suivi"
      style={{ flex: '0 1 236px', minWidth: 96, maxWidth: 236, boxSizing: 'border-box', textAlign: 'left', fontSize: '11px', fontWeight: 400, color: '#3f7a52', background: '#EEF5F0', border: '1px solid rgba(63,122,82,.28)', borderRadius: 6, padding: '3px 9px', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', cursor: 'pointer', fontFamily: FONT }}>
      {bits.join(' · ')} ↗
    </button>
  )
}

export type FicheProps = Parameters<typeof FicheCandidat>[0]

type Onglet = 'fil' | 'docs' | 'forms' | 'imm' | 'profil'

export function FicheCandidat({
  c, stages, fil, docs, forms, modeles = [], generes, busy,
  onEncore, onRamener, onFormule, onStop, onCloturer, bloque = '', profil, onEcrire, onRdv, onNote, onPolir, onEpingler, onImprimerDossier, etapeArret = '', onPlanifier, onDoc, onRemplir, onRenvoyerForm, onQuestionnairesLus, onRenvoyer, onGenerer, onRouvrir, rappel = null, onRappelTraite, vue = null, onVue, phases = [], immersion, immersionCount = 0, agendaAction, onClose,
  retenir = null, qui, onAssistant, composeurSms, smsEnAttente = false, cases = [], onCase, delai = null, inline = false, photo, lieuLangue, resumeAppel, onFranchises, suivi,
}: {
  /** Suivi franchisé basculé : la pastille, « Envoyer au Suivi franchisé » à la Signature. Absent = éteint. */
  suivi?: SuiviFiche
  /** « ✦ Assistant » : ouvre l'assistant du dossier (candidat avant le DIP, candidat franchisé ensuite). */
  onAssistant?: () => void
  /** Case « Appels aux franchisés » : ouvre la liste des franchisés proposés et leurs avis. */
  onFranchises?: () => void
  /** « Que s'est-il passé ? » → dicter le résumé : l'IA propose, le parent enregistre ce qui est gardé. */
  resumeAppel?: { proposer: (texte: string, issue: IssueAppel) => Promise<{ p?: PropositionAppel; erreur?: string }>; enregistrer: (c: ChoixAppel) => Promise<boolean> }
  /** La photo du candidat (questionnaire, ou déposée ici par le recruteur) :
   *  `url` null = pas encore de photo. Dépôt et retrait passent par le parent. */
  photo?: { url: string | null; deposer: (f: File) => void; retirer: () => void }
  /** Rendue dans le volet de droite de l'écran Candidats (refonte « visuel 3 »)
   *  au lieu d'une modale : mêmes onglets, mêmes gestes, sans voile ni cadre. */
  inline?: boolean
  /** La feuille du parcours : les cases de l'étape consultée. */
  cases?: CaseEtape[]
  onCase?: (k: string, a: ActionCase) => void
  /** Délai minimum avant de valider l'étape consultée ; null = aucun. */
  delai?: DelaiEtape | null
  /** La réponse par SMS sous les bulles du Fil (rendue par le parent : le même
   *  composeur que « Écrire → SMS ») ; absente sans mobile ou sans SMS connecté. */
  composeurSms?: (fermer: () => void) => React.ReactNode
  /** Il a répondu par SMS et c'est encore non lu : la réponse s'ouvre d'office. */
  smsEnAttente?: boolean
  /** « Pierre · Loïc » : qui s'occupe de l'étape i (Paramètres → Étapes) ; '' = personne. */
  qui?: (i: number) => string
  /** « ★ Retenir pour <lieu> » : proposé quand la fiche vise un emplacement encore
   *  ouvert ; `deja` = ce candidat est déjà le retenu (on affiche le fait, pas le bouton). */
  retenir?: { lieu: string; deja: boolean; onRetenir: () => void } | null
  c: Candidate
  stages: Stage[]
  fil: FilItem[]
  docs: PieceDoc[]
  forms: Questionnaire[]
  /** Modèles de document reliés à l'étape en cours. */
  modeles?: ModeleDoc[]
  /** Les documents déjà générés pour ce candidat (lire, PDF) — sous les modèles de l'onglet Documents. */
  generes?: React.ReactNode
  busy?: boolean
  onEncore: () => void
  /** Ramener le dossier à une étape antérieure (index) — confirmation et note au fil côté parent. */
  onRamener?: (idx: number) => void
  /** La formule franchisé choisie (1 · 2 · 3) ou retirée (null) — enregistrée et notée au fil côté parent. */
  onFormule?: (f: Formule | null) => void
  /** Le lieu visé (emplacement rattaché, sinon le libellé saisi) : son badge de langue à côté du lieu souhaité. */
  lieuLangue?: { cp?: string | null; nom: string } | null
  /** Arrêter le parcours : ouvre LA fenêtre d'arrêt (motif, note, e-mail au candidat). */
  onStop: () => void
  /** Dernière étape franchie : clôturer le dossier comme abouti. */
  onCloturer?: () => void
  /** Pourquoi on ne peut pas valider (pièces ou questionnaire requis manquants) ; '' = rien ne bloque. */
  bloque?: string
  /** Onglet « Profil » : identité, coordonnées, emplacement — rendu par le parent. */
  profil?: React.ReactNode
  /** Message libre au candidat (éditeur « Écrire »). */
  onEcrire: () => void
  /** Poser un rendez-vous : ouvre LA fenêtre complète (type, visio, accueil,
   *  confirmation au candidat) — la fiche ne garde pas de saisie réduite. */
  onRdv: () => void
  /** Ajouter une annotation ; `prive` = interne (défaut), sinon publique. */
  onNote: (texte: string, prive: boolean) => void
  /** ✨ Corriger l'orthographe et la mise en forme d'une note (IA). */
  onPolir?: (texte: string) => Promise<{ text?: string; error?: string }>
  /** Épingler / désépingler une annotation (index dans c.notes). */
  onEpingler?: (idx: number) => void
  /** Imprimer le dossier complet (dossier clos : motif, note, auteur). */
  onImprimerDossier?: () => void
  /** Nom de l'étape où le parcours s'est arrêté (dossier clos). */
  etapeArret?: string
  /** Poser un rappel interne : quand, et pourquoi. */
  onPlanifier: (quand: string, motif: string) => void
  /** Le rappel ouvert le plus proche, s'il y en a un. */
  rappel?: { quand: string; motif: string; retard: boolean } | null
  /**
   * Traiter l'appel : ce qui s'est passé, et quand on relance. Refermer le
   * rappel sans dire l'un ni l'autre laissait le dossier sortir de la file du
   * jour sans trace et sans prochain geste.
   */
  onRappelTraite?: (issue: 'repondu' | 'attente' | 'sans_reponse', quand: string | null) => void
  /** Marquer une pièce reçue (avec le nom du fichier joint) ou la retirer.
   *  C'était la seule raison d'aller dans l'ancienne fiche détaillée. */
  onDoc: (nom: string, recu: boolean, fichier?: string) => void
  /** Le candidat est au téléphone : on saisit ses réponses à sa place. */
  onRemplir: (formId: number) => void
  /** Renvoyer un questionnaire en attente au candidat (e-mail + SMS, son lien nominatif). */
  onRenvoyerForm?: (formId: number, nom: string) => void
  /** L'onglet Questionnaires est ouvert et porte des réponses : elles sont lues. */
  onQuestionnairesLus?: () => void
  /** Renvoyer l'e-mail de l'étape en cours (avec son aperçu). */
  onRenvoyer: () => void
  /** Générer un document de l'étape pour ce candidat (et l'envoyer à signer). */
  onGenerer?: (modeleId: number, signer: boolean) => void
  /** Rouvrir un parcours arrêté — la dernière raison d'aller voir ailleurs. */
  onRouvrir?: () => void
  /** Étape passée consultée (null = celle en cours) et son sélecteur. */
  vue?: number | null
  /** Phases du parcours, pour la bande colorée au-dessus de la ligne. */
  phases?: Phase[]
  /** Contenu de l'onglet « Immersion » — rendu par le parent, qui détient les
   *  données et les actions. Absent = l'onglet n'existe pas. */
  immersion?: React.ReactNode
  /** Nombre de journées, pour le compteur de l'onglet. */
  immersionCount?: number
  /** Rendu de l'action « mettre à l'agenda » d'une réponse, fourni par le parent. */
  agendaAction?: (r: { label: string; value: string; ftype?: string }) => React.ReactNode
  onVue?: (i: number | null) => void
  onClose: () => void
}) {
  const [onglet, setOnglet] = useState<Onglet>('fil')
  const repondus = forms.filter((f) => !f.attendu).length
  useEffect(() => {
    if (onglet === 'forms' && repondus) onQuestionnairesLus?.()
  }, [onglet, repondus]) // eslint-disable-line react-hooks/exhaustive-deps
  const [noteOuverte, setNoteOuverte] = useState(false)
  // Notes de lead dépliées (clé : candidat + texte de la note — l'index bouge quand une note s'ajoute).
  const [leadsOuverts, setLeadsOuverts] = useState<Record<string, boolean>>({})
  const [note, setNote] = useState('')
  // Privée par défaut, comme l'ancien panneau d'étape : une remarque interne
  // ne doit pas sortir « publique » par simple oubli.
  const [notePrivee, setNotePrivee] = useState(true)
  const [polissage, setPolissage] = useState(false)
  const [erreurPolir, setErreurPolir] = useState('')
  const [formOuvert, setFormOuvert] = useState<number | null>(null)
  const rappelEnRetard = !!rappel?.retard
  const [traiteOuvert, setTraiteOuvert] = useState(false)
  // Réponse SMS : ouverte d'office quand une réponse attend, à chaque fiche.
  const [smsOuvert, setSmsOuvert] = useState(false)
  useEffect(() => { setSmsOuvert(smsEnAttente && !!composeurSms) }, [c.name])   // eslint-disable-line react-hooks/exhaustive-deps
  const [rappelOuvert, setRappelOuvert] = useState(false)
  const [rappelQuand, setRappelQuand] = useState('')
  const [rappelMotif, setRappelMotif] = useState('')

  const N = stages.length
  const ici = clamp(c.stageIdx, N)
  // L'étape MONTRÉE par les onglets : celle en cours, ou une étape passée
  // qu'on est venu consulter en cliquant sa pastille sur le rail.
  const vueIdx = vue != null && vue !== ici ? vue : ici
  const consultation = vueIdx !== ici
  const etape = stages[vueIdx]
  const suivante = ici + 1 < N ? stages[ici + 1] : null
  // Archivé = clos : mêmes gestes, même barre du bas. La seule différence est ce qu'on lit et le mot du bouton
  // (client, 02/01/2027 : « les mettre en archivé » — c'est réversible, et personne ne l'a décidé à la main).
  const clos = estFerme(c)
  const archive = !c.closed && !!c.autoArchived
  const joursImmobile = (() => { const t = bouge(c); return t ? Math.floor((Date.now() - t) / 86400000) : 0 })()
  // Basculé : à la Signature (et après), le geste du jour part au Suivi franchisé ; passé, on l'y ouvre.
  const gs = gesteSuivi(suivi, ici, clos)
  const abouti = isSuccessClosure(c.closureReason)
  const manquants = docs.filter((d) => d.requis && !d.recu).length

  const initiales = c.name.split(/\s+/).filter(Boolean).slice(0, 2).map((m) => m[0]?.toUpperCase() ?? '').join('')

  const poserNote = () => {
    const t = note.trim()
    if (!t) { setNoteOuverte(false); return }
    onNote(t, notePrivee); setNote(''); setNoteOuverte(false); setNotePrivee(true); setErreurPolir('')
  }
  const polir = async () => {
    const t = note.trim()
    if (!t || !onPolir || polissage) return
    setPolissage(true); setErreurPolir('')
    const r = await onPolir(t)
    setPolissage(false)
    if (r.text) setNote(r.text)
    else setErreurPolir(r.error?.startsWith('ai_not_configured') ? 'IA non configurée — renseignez la clé dans les Paramètres.' : 'Correction indisponible pour le moment — réessayez.')
  }

  // Une seule façon de consigner un appel : l'issue, puis la suite (PanneauAppel, partagé avec les assistants).
  const panneauAppel = onRappelTraite && traiteOuvert ? (
    <PanneauAppel nom={c.name} cases={cases} busy={busy} onRappelTraite={onRappelTraite} resumeAppel={resumeAppel} onFermer={() => setTraiteOuvert(false)} />
  ) : null
  const lb: React.CSSProperties = { fontSize: '10px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400, margin: '0 0 8px' }
  const ic: React.CSSProperties = { border: '1px solid transparent', background: '#EDE7DE', borderRadius: 8, height: 34, padding: '0 12px', display: 'inline-flex', alignItems: 'center', gap: 6, fontSize: '12.5px', fontWeight: 400, color: '#1C1A17', cursor: 'pointer', fontFamily: FONT, flex: '0 0 auto' }
  const chip: React.CSSProperties = { border: '1px solid transparent', background: '#EDE7DE', borderRadius: 8, padding: '7px 13px', fontSize: '12px', fontWeight: 400, color: '#1C1A17', cursor: 'pointer', fontFamily: FONT }
  const champ: React.CSSProperties = { border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '9px 12px', fontSize: '13px', fontFamily: FONT, background: '#fff' }
  const tab = (k: Onglet, titre: string, n?: React.ReactNode): React.ReactNode => (
    <button onClick={() => setOnglet(k)}
      style={{
        padding: '13px 15px', fontSize: '13px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT,
        background: 'none', border: 'none', borderBottom: '2px solid ' + (onglet === k ? ACCENT : 'transparent'),
        color: onglet === k ? '#1C1A17' : '#7A736A', marginBottom: -1,
      }}>
      {titre}{n != null && <span style={{ fontSize: '11px', color: '#B8B2A8', marginLeft: 5 }}>{n}</span>}
    </button>
  )

  return (
    <div className={inline ? undefined : 'crm-fiche-fond'} style={inline ? { position: 'relative', height: '100%', display: 'flex' } : { position: 'fixed', inset: 0, zIndex: 240, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20 }}>
      {!inline && <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(0,0,0,.5)', backdropFilter: 'blur(2px)' }} />}
      <div className={inline ? undefined : 'crm-fiche-carte'} style={{ position: 'relative', width: inline ? '100%' : 'min(1080px, 97vw)', height: inline ? '100%' : 'min(760px, 94vh)', display: 'flex', flexDirection: 'column', background: '#FFFFFF', borderRadius: inline ? 0 : 16, overflow: 'hidden', boxShadow: inline ? 'none' : '0 24px 60px rgba(0,0,0,.34)', animation: inline ? undefined : 'crmUp .22s ease', fontFamily: FONT, color: '#1C1A17', WebkitFontSmoothing: 'antialiased' }}>

        {/* ---- Barre de titre : qui, et les deux gestes de contact ---- */}
        <div className="crm-fiche-tete" style={{ background: '#fff', borderBottom: '1px solid ' + BD, padding: '14px 20px', display: 'flex', alignItems: 'center', gap: 14, flex: '0 0 auto' }}>
          {/* Une seule sortie, le ✕ à droite : « ‹ Parcours » mentait quand la
              fiche s'ouvrait depuis un emplacement, la recherche ou un lien. */}
          {photo
            ? <AvatarPhoto initiales={initiales} nom={c.name} {...photo} />
            : <span className="crm-fiche-av" style={{ width: 40, height: 40, borderRadius: '50%', background: ACCENT, color: '#fff', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '13px', fontWeight: 400, flex: '0 0 auto' }}>{initiales}</span>}
          <div className="crm-fiche-qui" style={{ flex: 1, minWidth: 0 }}>
            <div className="crm-fiche-nomligne" style={{ display: 'flex', alignItems: 'center', gap: 9, minWidth: 0 }}>
              <span className="crm-fiche-nom" style={{ fontSize: '18px', fontWeight: 400, letterSpacing: '-.01em', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', minWidth: 0 }}>{c.name}</span>
              {/* Statut du dossier (« gardé autrement », immersion GO…) : il
                  était enregistré mais plus affiché nulle part. */}
              {/* Langue : visible d'emblée, avant d'écrire ou d'appeler. */}
              {c.lang && c.lang !== 'fr' && (
                <span title={`Langue du candidat : ${c.lang === 'nl' ? 'néerlandais' : 'anglais'} — tout lui est envoyé dans cette langue (réglable dans Profil).`}
                  style={{ flex: '0 0 auto', fontSize: '11px', fontWeight: 400, color: '#2E5E8C', background: '#EEF3FA', border: '1px solid rgba(46,94,140,.24)', borderRadius: 8, padding: '3px 9px', whiteSpace: 'nowrap', letterSpacing: '.04em' }}>
                  {c.lang.toUpperCase()}
                </span>
              )}
              {/* Le lieu souhaité à côté du nom (la carte « Candidat X — Lieu
                  souhaité » de la feuille du client) : on le lit avant d'appeler. */}
              <span title={`Lieu souhaité : ${c.zone || 'à définir'} — se change dans Profil → Emplacement visé`} className="crm-fiche-lieu"
                style={{ flex: '0 1 auto', minWidth: 0, maxWidth: 340, fontSize: '11.5px', fontWeight: 400, color: c.zone ? ACCENT : '#7A736A', background: c.zone ? '#F9EEF0' : '#F4F1EC', border: '1px solid ' + (c.zone ? 'rgba(141,29,44,.22)' : 'rgba(34,34,34,.12)'), borderRadius: 8, padding: '3px 9px', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
                📍 Lieu souhaité : {c.zone || 'à définir'}
              </span>
              {/* Langue du lieu visé (FR, NL, FR · NL, DE) — la même que dans Emplacements et Localisations. */}
              {lieuLangue && lieuLangue.nom && <span style={{ flex: '0 0 auto' }}><BadgeLangue cp={lieuLangue.cp} nom={lieuLangue.nom} /></span>}
              {/* La formule pour devenir franchisé : le choix et son explication (pas de chiffres). */}
              <span style={{ flex: '0 0 auto' }}><ChoixFormule valeur={c.formule} onChange={(f) => onFormule?.(f)} desactive={!onFormule} /></span>
              {suivi?.passe && !inline && <PastilleSuivi s={suivi} />}
              {c.leadStatus && !clos && (
                <span title="Statut du dossier — se change par « Arrêter le parcours » → « Le garder autrement »."
                  style={{ flex: '0 0 auto', fontSize: '11px', fontWeight: 400, color: AMBRE, background: '#FBF6EC', border: '1px solid rgba(138,98,21,.22)', borderRadius: 8, padding: '3px 10px', whiteSpace: 'nowrap' }}>
                  {c.leadStatus}
                </span>
              )}
            </div>
            {/* Dans le volet étroit de l'écran Candidats, la pastille du Suivi franchisé passe sous le nom (sinon elle l'écrase). */}
            {suivi?.passe && inline ? (
              <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginTop: 3, minWidth: 0 }}>
                <PastilleSuivi s={suivi} />
                <span className="crm-fiche-sous" style={{ fontSize: '12px', color: '#7A736A', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', minWidth: 0 }}>
                  {c.createdAt ? `Dossier ouvert le ${jour(c.createdAt)}` : ''}</span>
              </div>
            ) : (
            <div className="crm-fiche-sous" style={{ fontSize: '12px', color: '#7A736A', marginTop: 2, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
              {[c.createdAt ? `Dossier ouvert le ${jour(c.createdAt)}` : '', (c.source || '').trim()].filter(Boolean).join(' · ') || ' '}
            </div>
            )}
          </div>
          {c.phone ? <a href={`tel:${c.phone}`} className="crm-fiche-act" style={{ ...ic, textDecoration: 'none' }}>📞 Appeler</a> : null}
          {onAssistant && <button onClick={onAssistant} className="crm-fiche-act" style={ic} title="Tout le parcours, étape par étape, avec les mêmes gestes que la fiche">✦ Assistant</button>}
          <button onClick={onEcrire} className="crm-fiche-act" style={ic}>✉ Écrire</button>
          <button onClick={onClose} aria-label="Fermer" className="crm-fiche-x" style={{ ...ic, padding: '0 11px' }}>✕</button>
        </div>

        {/* ---- La ligne, toujours visible : « où en est-on » ne se cherche pas ---- */}
        <div className="crm-fiche-rail" style={{ background: '#FBF9F5', borderBottom: '1px solid ' + BD, padding: '14px 20px', display: 'flex', alignItems: 'center', gap: 18, flex: '0 0 auto' }}>
          <div style={{ flex: 1, minWidth: 0 }}>
            <ParcoursLigne c={c} stages={stages} phases={phases} nomsPhases="toutes" onEtape={onVue ? (i) => onVue(i === ici ? null : i) : undefined} actif={vue}
              dates={(i) => (i < ici || (clos && abouti)) ? jjmm(dateEtape(c, i)) : (i === ici && !clos ? 'en cours' : '')} />
            {/* Chaque étape est cliquable (info-bulle « Voir l'étape n ») : la
                phrase d'aide qui le disait sous le rail a été retirée (client,
                oct. 2026 : affiner l'UX). */}
          </div>
          <div className="crm-fiche-etape" style={{ flex: '0 0 auto', fontSize: '12.5px', maxWidth: 300, textAlign: 'right' }}>
            {clos
              ? <b style={{ color: abouti ? VERT : ACCENT }}>{abouti ? 'Parcours abouti' : (c.closureReason || 'Parcours arrêté')}</b>
              : <><b style={{ fontWeight: 400 }}>{etape?.name ?? ''}</b></>}
            {/* Qui fait cette étape — réglé dans Paramètres → Recrutement → Parcours. */}
            {!clos && qui && (
              <div title="Qui s'occupe de cette étape — Paramètres → Recrutement → Parcours → l'étape → « Qui s'en occupe »"
                style={{ marginTop: 3, fontSize: '11.5px', color: qui(vueIdx) ? '#5C5852' : '#B8B2A8', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
                👤 {qui(vueIdx) || 'personne de désigné'}
              </div>
            )}
          </div>
        </div>

        {/* ---- Deux colonnes : le permanent à gauche, le travail à droite ---- */}
        <div className="crm-fiche-cols" style={{ flex: 1, minHeight: 0, display: 'flex' }}>
          <div className="crm-fiche-gauche" style={{ flex: '0 0 292px', borderRight: '1px solid ' + BD, background: '#FBF9F5', padding: '18px 20px', overflowY: 'auto' }}>
            <p style={lb}>Coordonnées</p>
            <Ligne icone="📞" texte={c.phone || '—'} />
            {/* Son dernier SMS n'est jamais arrivé (accusé de l'opérateur) : le numéro est à vérifier. */}
            {c.smsNonDelivre && (
              <div title={`Réponse de l'opérateur : ${c.smsNonDelivre.statut}`} style={{ fontSize: '11.5px', fontWeight: 400, color: '#9B2C2C', margin: '0 0 4px 26px' }}>
                📵 Dernier SMS non reçu · {libelleSmsStatut(c.smsNonDelivre.statut)}
              </div>
            )}
            <Ligne icone="✉" texte={c.email || '—'} />
            <Ligne icone="📍" texte={c.zone || 'En attente'} />
            {profil && (
              <button onClick={() => setOnglet('profil')}
                style={{ border: 'none', background: 'none', padding: '4px 0 0', fontSize: '12px', fontWeight: 400, color: ACCENT, cursor: 'pointer', fontFamily: FONT }}>
                Modifier le profil ›
              </button>
            )}
            {(cases.length > 0 || delai) && (
              <>
                <div style={{ height: 1, background: BD, margin: '16px 0' }} />
                <CarteACocher key={c.name + '|' + vueIdx} cases={cases} onCase={clos ? undefined : onCase} delai={delai}
                  no={vueIdx + 1} nom={etape?.name ?? ''} busy={busy}
                  onRdv={onRdv} onRenvoyer={onRenvoyer} onEcrire={onEcrire} onFranchises={onFranchises} />
              </>
            )}
            <div style={{ height: 1, background: BD, margin: '16px 0' }} />
            <p style={lb}>Arrivée</p>
            <Ligne icone="🌐" texte={[(c.source || '').trim() || 'Saisie manuelle', c.createdAt ? jour(c.createdAt) : ''].filter(Boolean).join(' · ')} />
            <div style={{ height: 1, background: BD, margin: '16px 0' }} />
            {/* La carte la plus importante : sans rien de prévu, un dossier
                disparaît. On le dit, et on propose de le rattraper. */}
            <p style={lb}>Prochaine étape</p>
            <div style={{ border: '1px solid ' + (rappel ? (rappelEnRetard ? 'rgba(155,44,44,.3)' : 'rgba(26,102,41,.28)') : 'rgba(34,34,34,.14)'), background: rappel ? (rappelEnRetard ? '#FDF5F5' : '#F4FAF5') : '#fff', borderRadius: 10, padding: '11px 13px', fontSize: '12.5px' }}>
              {/* Un rappel EXISTANT s'affichait « Rien de prévu » : la carte ne
                  lisait que l'absence, jamais la présence. */}
              {rappel ? (
                <>
                  <b style={{ fontWeight: 400, color: rappelEnRetard ? '#9B2C2C' : '#1A6629' }}>{rappel.quand}</b>
                  <div style={{ color: '#5C5852', marginTop: 3, lineHeight: 1.5 }}>{rappel.motif}</div>
                  {/* Refermer un rappel ne disait RIEN de ce qui s'est passé, et
                      ne posait pas la suite : le dossier quittait la file du
                      jour sans trace ni prochain geste. On demande donc l'issue
                      de l'appel, et on propose aussitôt le rappel suivant. */}
                  {onRappelTraite && !traiteOuvert && (
                    <button onClick={() => setTraiteOuvert(true)} disabled={busy}
                      style={{ width: '100%', marginTop: 9, border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '9px 12px', fontSize: '12.5px', fontWeight: 400, cursor: busy ? 'default' : 'pointer', fontFamily: FONT }}>
                      📞 Traiter l'appel
                    </button>
                  )}
                  {panneauAppel}
                </>
              ) : (
                <>
              <b style={{ fontWeight: 400 }} title="Sans rappel, ce dossier ne reviendra pas de lui-même.">Rien de prévu</b>
              {panneauAppel}
              {/* Poser un rappel fermait la fiche pour ouvrir l'ancienne
                  modale. Deux champs suffisent : quand, et pourquoi. */}
              {traiteOuvert ? null : !rappelOuvert ? (
                <button onClick={() => setRappelOuvert(true)}
                  style={{ width: '100%', marginTop: 9, border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '9px 14px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }}>
                  + Planifier un rappel
                </button>
              ) : (
                <div style={{ marginTop: 9, display: 'flex', flexDirection: 'column', gap: 7 }}>
                  <input type="datetime-local" value={rappelQuand} onChange={(e) => setRappelQuand(e.target.value)}
                    style={{ width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '12.5px', border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '7px 9px' }} />
                  <input value={rappelMotif} onChange={(e) => setRappelMotif(e.target.value)} placeholder="Motif (rappeler, relancer…)"
                    style={{ width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '12.5px', border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '7px 9px' }} />
                  <div style={{ display: 'flex', gap: 6 }}>
                    <button onClick={() => { setRappelOuvert(false); setRappelQuand(''); setRappelMotif('') }}
                      style={{ flex: '0 0 auto', border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '7px 11px', fontSize: '12px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }}>Annuler</button>
                    <button disabled={!rappelQuand || busy}
                      onClick={() => { onPlanifier(rappelQuand, rappelMotif.trim() || 'À rappeler'); setRappelOuvert(false); setRappelQuand(''); setRappelMotif('') }}
                      style={{ flex: 1, border: 'none', background: rappelQuand ? ACCENT : '#B8B2A8', color: '#fff', borderRadius: 8, padding: '7px 11px', fontSize: '12px', fontWeight: 400, cursor: rappelQuand && !busy ? 'pointer' : 'default', fontFamily: FONT }}>Poser le rappel</button>
                  </div>
                </div>
              )}
                </>
              )}
            </div>
          </div>

          <div className="crm-fiche-droite" style={{ flex: 1, minWidth: 0, display: 'flex', flexDirection: 'column' }}>
            <div className="crm-fiche-onglets" style={{ display: 'flex', gap: 2, padding: '0 20px', borderBottom: '1px solid ' + BD, background: '#fff', flex: '0 0 auto' }}>
              {tab('fil', 'Fil', fil.length || undefined)}
              {tab('docs', 'Documents', docs.length ? `${docs.filter((d) => d.recu).length}/${docs.length}` : undefined)}
              {tab('forms', 'Questionnaires', forms.length || undefined)}
              {/* L'immersion n'apparaît que si le parent sait la rendre : la
                  fiche reste utilisable telle quelle sans ce bloc. */}
              {immersion ? tab('imm', 'Immersion', immersionCount || undefined) : null}
              {profil ? tab('profil', 'Profil') : null}
            </div>

            <div className="crm-fiche-contenu" style={{ flex: 1, minHeight: 0, overflowY: 'auto', padding: '16px 20px' }}>
              {/* On consulte une étape passée : le dire, sinon on croit agir
                  sur l'étape en cours. */}
              {consultation && (
                <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', background: '#EFEDF6', border: '1px solid rgba(75,63,122,.2)', borderRadius: 10, padding: '10px 13px', marginBottom: 12 }}>
                  <span style={{ fontSize: '12.5px', color: '#4B3F7A', fontWeight: 400 }}>
                    Consultation de l'étape {vueIdx + 1} · {etape?.name} — {vueIdx < ici ? 'déjà franchie' : 'à venir : le candidat reste à l’étape ' + (ici + 1)}.
                  </span>
                  {onVue && (
                    <button onClick={() => onVue(null)}
                      style={{ marginLeft: 'auto', border: '1px solid rgba(75,63,122,.3)', background: '#fff', color: '#4B3F7A', borderRadius: 8, padding: '5px 12px', fontSize: '11.5px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }}>
                      Revenir à l'étape en cours
                    </button>
                  )}
                  {/* Étape déjà franchie : on peut y RAMENER le dossier (pas
                      seulement la consulter). */}
                  {onRamener && vueIdx < ici && !c.closed && (
                    <button onClick={() => onRamener(vueIdx)} disabled={busy}
                      title={`Le dossier repasse à l'étape ${vueIdx + 1} ; les étapes suivantes redeviennent à faire. Rien n'est envoyé au candidat.`}
                      style={{ border: 'none', background: '#4B3F7A', color: '#fff', borderRadius: 8, padding: '5px 12px', fontSize: '11.5px', fontWeight: 400, cursor: busy ? 'default' : 'pointer', fontFamily: FONT }}>
                      ↩ Ramener le dossier à cette étape
                    </button>
                  )}
                </div>
              )}
              {onglet === 'fil' && (
                <>
                  <div style={{ display: 'flex', gap: 7, marginBottom: 14, flexWrap: 'wrap' }}>
                    {/* UN bouton d'appel : il ouvre « Que s'est-il passé ? » dans
                        la carte Prochaine étape, qui consigne ET pose la suite.
                        « Écrire » vit dans l'en-tête (message libre) ; ici on
                        ne garde que le renvoi du message de l'étape. */}
                    {onRappelTraite && <button onClick={() => setTraiteOuvert(true)} style={traiteOuvert ? { ...chip, borderColor: ACCENT, color: ACCENT } : chip}>📞 Appel</button>}
                    {/* Renvoyer l'e-mail de l'étape : il fallait ouvrir
                        l'ancienne modale pour le retrouver. */}
                    {/* En consultation, « Renvoyer l'e-mail » sans plus de
                        précision laissait croire qu'on renvoyait celui de
                        l'étape en cours. Il renvoyait bien celui de l'étape
                        consultée — c'est le libellé qui mentait. */}
                    <button onClick={onRenvoyer}
                      title={consultation
                        ? `Renvoyer l'e-mail de l'étape ${vueIdx + 1} · ${etape?.name ?? ''} (aperçu avant envoi)`
                        : "Renvoyer l'e-mail de cette étape (aperçu avant envoi)"}
                      style={consultation ? { ...chip, borderColor: 'rgba(75,63,122,.35)', color: '#4B3F7A', fontWeight: 400 } : chip}>
                      ↻ Renvoyer l'e-mail{consultation ? ` de l'étape ${vueIdx + 1}` : ''}
                    </button>
                    {/* Un rendez-vous ouvre LA fenêtre complète (type, visio,
                        accueil, confirmation au candidat) : la saisie réduite
                        qui vivait ici n'envoyait rien au candidat. */}
                    <button onClick={onRdv} style={chip}>📅 Rendez-vous</button>
                    <button onClick={() => setNoteOuverte((v) => !v)} style={chip}>✎ Note</button>
                    {composeurSms && <button onClick={() => setSmsOuvert((v) => !v)} style={smsOuvert ? { ...chip, borderColor: '#2E5E8C', color: '#2E5E8C' } : chip}>💬 SMS</button>}
                  </div>
                  {smsOuvert && composeurSms && (
                    <div style={{ border: '1px solid rgba(46,94,140,.25)', borderRadius: 10, background: '#fff', padding: 10, marginBottom: 12 }}>
                      {composeurSms(() => setSmsOuvert(false))}
                    </div>
                  )}
                  {noteOuverte && (
                    <div style={{ border: '1px solid rgba(34,34,34,.14)', borderRadius: 10, background: '#fff', padding: 10, marginBottom: 12 }}>
                      <textarea autoFocus rows={2} value={note} onChange={(e) => setNote(e.target.value)}
                        onKeyDown={(e) => {
                          if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); poserNote() }
                          if (e.key === 'Escape') { setNote(''); setNoteOuverte(false) }
                        }}
                        placeholder="Ce qu'il faut retenir… (Entrée pour ajouter, Maj+Entrée pour aller à la ligne)"
                        style={{ ...champ, width: '100%', boxSizing: 'border-box', resize: 'vertical', lineHeight: 1.5, border: 'none', padding: '4px 2px', outline: 'none' }} />
                      <div style={{ display: 'flex', alignItems: 'center', gap: 7, flexWrap: 'wrap', marginTop: 6 }}>
                        {/* Privée = interne à l'équipe ; publique = peut figurer
                            sur les documents de suivi imprimés. */}
                        <div role="radiogroup" aria-label="Visibilité de la note" style={{ display: 'inline-flex', background: '#EDE7DE', borderRadius: 8, padding: 3 }}>
                          {([[true, '🔒 Privée'], [false, '👁 Publique']] as const).map(([v, lbl]) => (
                            <button key={String(v)} role="radio" aria-checked={notePrivee === v} onClick={() => setNotePrivee(v)}
                              title={v ? 'Interne à l’équipe — jamais sur un document remis au candidat.' : 'Peut figurer sur le document de suivi imprimé.'}
                              style={{ border: 'none', borderRadius: 8, padding: '5px 11px', fontSize: '11.5px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT, background: notePrivee === v ? '#fff' : 'transparent', color: notePrivee === v ? '#1C1A17' : '#7A736A', boxShadow: notePrivee === v ? '0 1px 2px rgba(34,34,34,.14)' : 'none' }}>
                              {lbl}
                            </button>
                          ))}
                        </div>
                        {onPolir && (
                          <button onClick={() => void polir()} disabled={polissage || !note.trim()} title="Corriger l'orthographe et mettre en forme la note (IA)"
                            style={{ ...chip, padding: '5px 11px', fontSize: '11.5px', opacity: polissage || !note.trim() ? 0.5 : 1, cursor: polissage || !note.trim() ? 'default' : 'pointer' }}>
                            ✨ {polissage ? 'Correction…' : 'Corriger'}
                          </button>
                        )}
                        <span style={{ flex: 1 }} />
                        <button onClick={() => { setNote(''); setNoteOuverte(false); setErreurPolir('') }} style={{ ...chip, padding: '6px 12px' }}>Annuler</button>
                        <button onClick={poserNote} disabled={!note.trim()} style={{ ...chip, padding: '6px 14px', background: note.trim() ? '#1C1A17' : '#B8B2A8', borderColor: note.trim() ? '#1C1A17' : '#B8B2A8', color: '#fff', cursor: note.trim() ? 'pointer' : 'default' }}>Ajouter</button>
                      </div>
                      {erreurPolir && <div style={{ fontSize: '11.5px', color: '#9B2C2C', marginTop: 6 }}>{erreurPolir}</div>}
                    </div>
                  )}
                  {fil.length === 0
                    ? <Vide texte="Rien d'échangé pour l'instant." />
                    : fil.map((f, i) => f.sms ? (
                      /* Un SMS se lit en bulle : envoyé à droite, reçu à gauche
                         (maquette validée). La date reste dans la colonne de gauche. */
                      <div key={i} style={{ display: 'flex', gap: 13, padding: '8px 0', fontSize: '13px', borderTop: i === 0 ? 'none' : '1px solid rgba(34,34,34,.07)' }}>
                        <span style={{ flex: '0 0 88px', color: '#7A736A', fontSize: '12px' }}>{f.when}</span>
                        <div style={{ flex: 1, minWidth: 0, display: 'flex', justifyContent: f.sms.sens === 'out' ? 'flex-end' : 'flex-start' }}>
                          <div style={{ maxWidth: '82%', padding: '8px 11px', borderRadius: 12, lineHeight: 1.45, overflowWrap: 'anywhere', whiteSpace: 'pre-wrap',
                            ...(f.sms.sens === 'out'
                              ? { background: '#F9EEF0', borderBottomRightRadius: 4 }
                              : { background: '#fff', border: '1px solid rgba(34,34,34,.12)', borderBottomLeftRadius: 4, boxShadow: f.sms.nouveau ? '0 0 0 2px #2E5E8C' : undefined }) }}>
                            {f.sms.texte}
                            <div style={{ fontSize: '10.5px', color: '#7A736A', marginTop: 3 }}>
                              {f.sms.sens === 'out' ? `SMS envoyé${f.sms.par ? ` · ${f.sms.par}` : ''}` : 'SMS reçu'}
                              {/* Accusé de l'opérateur (maquette validée, oct. 2026) : arrivé ou pas sur son téléphone. */}
                              {(() => {
                                const v = f.sms.sens === 'out' ? smsStatutVue(f.sms.statut, f.sms.statutAt) : null
                                return v && <> · <span title={v.titre} style={{ display: 'inline-flex', alignItems: 'center', height: 17, borderRadius: 6, padding: '0 6px', fontWeight: 400,
                                  background: v.ton === 'ok' ? '#E7F2EA' : v.ton === 'ko' ? '#FBEEEF' : '#EDE7DE', color: v.ton === 'ok' ? '#1A6629' : v.ton === 'ko' ? '#9B2C2C' : '#5C5852' }}>{v.label}</span></>
                              })()}
                              {f.sms.nouveau && <b style={{ color: '#2E5E8C' }}> · nouveau</b>}
                              {f.sms.sens === 'in' && composeurSms && !smsOuvert && <> · <button onClick={() => setSmsOuvert(true)} style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, fontWeight: 400, fontSize: '10.5px', cursor: 'pointer', fontFamily: FONT }}>Répondre</button></>}
                            </div>
                          </div>
                        </div>
                        <span style={{ flex: '0 0 auto', width: 30 }} />
                      </div>
                    ) : (
                      <div key={i} style={{ display: 'flex', gap: 13, padding: '10px 0', fontSize: '13px', borderTop: i === 0 ? 'none' : '1px solid rgba(34,34,34,.07)', background: f.note?.starred ? '#FEFBF4' : undefined }}>
                        <span style={{ flex: '0 0 88px', color: '#7A736A', fontSize: '12px' }}>{f.note?.starred ? <b style={{ color: AMBRE }}>★ Épinglée</b> : f.when}</span>
                        <div style={{ flex: 1, minWidth: 0 }}>
                          {f.lead
                            // Note d'un lead Meta : provenance, badges, réponses au clic (maquette B).
                            ? <CarteLead lead={f.lead} ouvert={!!leadsOuverts[c.name + '\n' + f.title]} onBascule={() => setLeadsOuverts((o) => ({ ...o, [c.name + '\n' + f.title]: !o[c.name + '\n' + f.title] }))} />
                            : <>
                              <div style={{ fontWeight: 400, overflowWrap: 'anywhere' }}>{f.icon} {f.title}</div>
                              {f.sub ? <div style={{ color: '#7A736A', fontSize: '12.5px', marginTop: 2 }}>{f.sub}</div> : null}
                            </>}
                        </div>
                        {/* Colonne fixe : l'étoile reste alignée d'une ligne à
                            l'autre, et n'existe que pour les annotations. */}
                        <span style={{ flex: '0 0 auto', width: 30, display: 'flex', justifyContent: 'center' }}>
                          {f.note && onEpingler && (
                            <button onClick={() => onEpingler(f.note!.idx)} aria-pressed={!!f.note.starred}
                              title={f.note.starred ? 'Désépingler — la note reprend sa place dans le fil' : 'Épingler en tête du fil'}
                              style={{ width: 28, height: 28, borderRadius: 8, border: '1px solid ' + (f.note.starred ? 'rgba(138,98,21,.3)' : 'rgba(34,34,34,.12)'), background: f.note.starred ? '#FBF6EC' : '#fff', color: f.note.starred ? AMBRE : '#B8B2A8', cursor: 'pointer', fontSize: 14, lineHeight: 1, fontFamily: FONT, padding: 0 }}>
                              {f.note.starred ? '★' : '☆'}
                            </button>
                          )}
                        </span>
                      </div>
                    ))}
                </>
              )}

              {onglet === 'docs' && (
                docs.length === 0
                  ? <><Vide texte={`Aucun document attendu à l'étape « ${etape?.name ?? ''} ».`} /><BlocModeles modeles={modeles} onGenerer={onGenerer} busy={busy} />{generes && <div style={{ marginTop: 18, borderTop: '1px solid ' + BD, paddingTop: 14 }}>{generes}</div>}</>
                  : (
                    <>
                      {docs.map((d, i) => (
                        <div key={i} style={{ display: 'flex', alignItems: 'center', gap: 12, border: '1px solid rgba(34,34,34,.12)', borderRadius: 10, padding: '12px 14px', marginBottom: 8, fontSize: '13px', background: '#fff' }}>
                          <span>📄</span>
                          <span style={{ flex: 1, minWidth: 0 }}>
                            <span style={{ fontWeight: 400 }}>{d.nom}</span>
                            {!d.requis && <span style={{ color: '#B8B2A8', fontWeight: 400 }}> · facultatif</span>}
                            {d.recu && d.quand && <span style={{ display: 'block', fontSize: '11.5px', color: VERT, marginTop: 2 }}>Reçu · {d.quand}</span>}
                          </span>
                          <span style={{ borderRadius: 8, padding: '3px 10px', fontSize: '11px', fontWeight: 400, flex: '0 0 auto', background: d.recu ? '#E7F2EA' : '#FBF6EC', color: d.recu ? VERT : AMBRE }}>
                            {d.recu ? 'reçu' : 'à recevoir'}
                          </span>
                          {/* Recevoir une pièce se fait ICI. C'était la seule
                              raison d'ouvrir l'ancienne fiche détaillée, donc
                              d'empiler une deuxième surface d'action. */}
                          {d.recu
                            ? <button onClick={() => onDoc(d.nom, false)} title="Marquer comme non reçu"
                                style={{ flex: '0 0 auto', border: '1px solid transparent', background: '#EDE7DE', color: '#7A736A', borderRadius: 8, padding: '6px 11px', fontSize: '12px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }}>Retirer</button>
                            : (
                              <span style={{ flex: '0 0 auto', display: 'inline-flex', gap: 6 }}>
                                <label title="Joindre le fichier reçu"
                                  style={{ display: 'inline-flex', alignItems: 'center', gap: 6, border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '7px 12px', fontSize: '12px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }}>
                                  📎 Joindre
                                  <input type="file" onChange={(e) => { const f = e.target.files?.[0]; if (f) onDoc(d.nom, true, f.name) }} style={{ display: 'none' }} />
                                </label>
                                <button onClick={() => onDoc(d.nom, true)} title="Reçu par un autre canal (courrier, remise en main propre…)"
                                  style={{ border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '7px 11px', fontSize: '12px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }}>✓ Reçu</button>
                              </span>
                            )}
                        </div>
                      ))}
                      <BlocModeles modeles={modeles} onGenerer={onGenerer} busy={busy} />
                      {generes && <div style={{ marginTop: 18, borderTop: '1px solid ' + BD, paddingTop: 14 }}>{generes}</div>}
                    </>
                  )
              )}

              {onglet === 'imm' && immersion}
              {onglet === 'profil' && profil}
              {onglet === 'forms' && (
                forms.length === 0
                  ? <Vide texte="Aucun questionnaire à cette étape." />
                  : forms.map((f, i) => {
                    const ouvert = formOuvert === i
                    return (
                      <div key={i} style={{ border: '1px solid ' + (f.attendu ? 'rgba(138,98,21,.28)' : 'rgba(34,34,34,.12)'), borderRadius: 10, marginBottom: 8, fontSize: '13px', background: f.attendu ? '#FEFBF4' : '#fff', overflow: 'hidden' }}>
                        {/* Les réponses se lisent ICI, et un questionnaire encore
                            attendu se remplit ICI : les deux n'existaient que
                            dans l'ancienne modale d'étape. */}
                        <button onClick={() => !f.attendu && setFormOuvert(ouvert ? null : i)} aria-expanded={ouvert}
                          style={{ width: '100%', display: 'flex', alignItems: 'center', gap: 12, padding: '12px 14px', border: 'none', background: 'none', cursor: !f.attendu && f.detail?.length ? 'pointer' : 'default', fontFamily: FONT, textAlign: 'left' }}>
                          <span>📝</span>
                          <span style={{ flex: 1, minWidth: 0, fontWeight: 400 }}>{f.nom}</span>
                          {f.attendu ? (
                            <>
                              <span style={{ borderRadius: 8, padding: '3px 10px', fontSize: '11px', fontWeight: 400, background: '#FBF6EC', color: AMBRE, flex: '0 0 auto' }}>en attente</span>
                              {f.formId != null && onRenvoyerForm && (
                                <span onClick={(e) => { e.stopPropagation(); onRenvoyerForm(f.formId!, f.nom) }} role="button" tabIndex={0}
                                  onKeyDown={(e) => { if (e.key === 'Enter') { e.stopPropagation(); onRenvoyerForm(f.formId!, f.nom) } }}
                                  title="Lui renvoyer le lien du questionnaire par e-mail et par SMS"
                                  style={{ flex: '0 0 auto', border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '6px 12px', fontSize: '11.5px', fontWeight: 400, cursor: 'pointer', whiteSpace: 'nowrap' }}>↻ Renvoyer</span>
                              )}
                              {f.formId != null && (
                                <span onClick={(e) => { e.stopPropagation(); onRemplir(f.formId!) }} role="button" tabIndex={0}
                                  onKeyDown={(e) => { if (e.key === 'Enter') { e.stopPropagation(); onRemplir(f.formId!) } }}
                                  title="Le candidat est au téléphone ? Posez-lui les questions et saisissez ses réponses."
                                  style={{ flex: '0 0 auto', border: '1px solid rgba(141,29,44,.3)', background: '#fff', color: ACCENT, borderRadius: 8, padding: '6px 12px', fontSize: '11.5px', fontWeight: 400, cursor: 'pointer', whiteSpace: 'nowrap' }}>📞 Remplir avec le candidat</span>
                              )}
                            </>
                          ) : (
                            <>
                              <span style={{ color: '#7A736A', fontSize: '12px' }}>{f.reponses} réponse{(f.reponses ?? 0) > 1 ? 's' : ''} · {f.quand}</span>
                              {!!f.detail?.length && <span style={{ color: '#B8B2A8', transform: ouvert ? 'rotate(90deg)' : 'none', transition: 'transform .15s' }}>▸</span>}
                            </>
                          )}
                        </button>
                        {ouvert && !!f.detail?.length && (
                          <div style={{ borderTop: '1px dashed rgba(34,34,34,.14)', padding: '12px 14px', display: 'flex', flexDirection: 'column', gap: 10, background: '#FFFFFF' }}>
                            {f.detail.map((r, ri) => (
                              <div key={ri}>
                                <div style={{ fontSize: '11.5px', color: '#7A736A', marginBottom: 2 }}>{r.label}</div>
                                {/* L'action « mettre à l'agenda » vient du parent : la
                                    fiche affiche une réponse, elle n'a pas à savoir
                                    ce qu'est un rendez-vous. */}
                                <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
                                  <div style={{ fontSize: '13px', color: '#1C1A17', lineHeight: 1.5, whiteSpace: 'pre-wrap', flex: 1, minWidth: 140 }}>
                                    {r.value.trim() === 'Photo jointe' && photo?.url
                                      ? <img src={photo.url} alt="" style={{ width: 96, height: 96, objectFit: 'cover', borderRadius: 10, display: 'block', border: '1px solid ' + BD }} />
                                      : r.value.trim() !== '' ? r.value : <span style={{ color: '#B8B2A8' }}>— sans réponse —</span>}
                                  </div>
                                  {agendaAction?.(r)}
                                </div>
                              </div>
                            ))}
                          </div>
                        )}
                      </div>
                    )
                  })
              )}
            </div>
          </div>
        </div>

        {/* ---- La décision, toujours au même endroit ---- */}
        <div className="crm-fiche-bas" style={{ borderTop: '1px solid ' + BD, background: '#fff', padding: '13px 20px', display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', flex: '0 0 auto' }}>
          {clos
            ? (
              <>
                {/* Pourquoi, où et par qui : un dossier clos sans ces trois
                    réponses est un dossier qu'on ne sait plus expliquer. Les
                    clôtures anciennes (et celles de « Retenir ») n'ont leur
                    note QUE sur la fiche, pas dans le fil. */}
                <span className="crm-fb-msg" style={{ flex: '1 1 0', minWidth: 0, fontSize: '12.5px', color: '#7A736A', lineHeight: 1.45 }}>
                  <b style={{ color: archive ? '#7A736A' : abouti ? VERT : ACCENT, fontWeight: 400 }}>{archive ? 'Archivé automatiquement' : abouti ? 'Dossier clôturé' : 'Parcours arrêté'}</b>
                  {archive ? ` — aucun mouvement depuis ${joursImmobile} jours. Rien n'est parti au candidat.` : ''}
                  {c.closedDate ? ` le ${c.closedDate}` : ''}{c.closureReason ? ` — ${c.closureReason}` : ''}
                  {etapeArret ? <> · à l'étape « {etapeArret} »</> : null}
                  {c.closedBy ? <> · par {c.closedBy}</> : null}
                  {c.closureNote?.trim()
                    ? <span style={{ display: 'block', color: '#5C5852', marginTop: 2, whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>{c.closureNote.trim()}</span>
                    : null}
                </span>
                {onImprimerDossier && (
                  <button onClick={onImprimerDossier} title="Imprimer le dossier complet (étapes, documents, motif et note de clôture)" className="crm-fb-sec"
                    style={{ flex: '0 0 auto', border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 10, padding: '10px 14px', fontSize: '13px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }}>
                    🖨 Imprimer le dossier
                  </button>
                )}
                {/* Rouvrir se faisait dans l'ancienne fiche détaillée : c'était
                    la dernière raison d'en sortir. */}
                {onRouvrir && (
                  <button onClick={onRouvrir} disabled={busy} className="crm-fb-sec"
                    style={{ flex: '0 0 auto', border: 'none', background: ACCENT, color: '#fff', borderRadius: 10, padding: '10px 16px', fontSize: '13px', fontWeight: 400, cursor: busy ? 'default' : 'pointer', fontFamily: FONT }}>
                    {archive ? '↺ Réactiver' : '↺ Rouvrir le parcours'}
                  </button>
                )}
              </>
            )
            : (
              <>
                {/* Revenir d'un cran : une étape validée trop vite. Discret, à
                    gauche du geste du jour ; plus loin en arrière, consulter
                    l'étape sur le rail puis « Ramener le dossier à cette étape ». */}
                {onRamener && ici > 0 && (
                  <button onClick={() => onRamener(ici - 1)} disabled={busy}
                    title={`Ramener le dossier à l'étape ${ici} · ${stages[ici - 1]?.name ?? ''} — rien n'est envoyé au candidat. Plus loin en arrière : cliquez l'étape sur le rail.`}
                    className="crm-fb-sec" style={{ flex: '0 0 auto', borderRadius: 10, padding: '12px 14px', fontSize: '13px', fontWeight: 400, background: '#EDE7DE', border: '1px solid transparent', color: '#1C1A17', cursor: busy ? 'default' : 'pointer', fontFamily: FONT }}>
                    ↩ <span className="crm-m-long">Étape précédente</span><span className="crm-m-court">Précédente</span>
                  </button>
                )}
                {/* Le geste du jour : valider l'étape, ou — à la dernière —
                    clôturer le dossier. Un seul bouton plein, toujours à gauche. */}
                {gs ? (
                  gs.ouvrir ? (
                    <button onClick={suivi!.onOuvrir} className="crm-fb-valider" title="Le dossier se suit jusqu’à l’ouverture dans le Suivi franchisé (cockpit)"
                      style={{ border: 'none', borderRadius: 10, padding: '12px 18px', fontSize: '13.5px', fontWeight: 400, background: ACCENT, color: '#fff', cursor: 'pointer', fontFamily: FONT }}>
                      {gs.libelle}
                    </button>
                  ) : (
                    <button onClick={() => suivi!.onEnvoyer(gs.valider)} disabled={busy || suivi!.enCours || (gs.valider && !!bloque)} title={(gs.valider && bloque) || 'Le contrat est signé : le dossier passe au Suivi franchisé du cockpit (rien n’est envoyé au candidat)'} className="crm-fb-valider"
                      style={{ border: 'none', borderRadius: 10, padding: '12px 18px', fontSize: '13.5px', fontWeight: 400, background: (gs.valider && bloque) || suivi!.enCours ? '#B8B2A8' : ACCENT, color: '#fff', cursor: busy || suivi!.enCours || (gs.valider && bloque) ? 'default' : 'pointer', fontFamily: FONT }}>
                      {gs.libelle}
                    </button>
                  )
                ) : suivante ? (
                  <button onClick={onEncore} disabled={busy || !!bloque} title={bloque || undefined} className="crm-fb-valider"
                    style={{ border: 'none', borderRadius: 10, padding: '12px 18px', fontSize: '13.5px', fontWeight: 400, background: bloque ? '#B8B2A8' : ACCENT, color: '#fff', cursor: busy || bloque ? 'default' : 'pointer', fontFamily: FONT }}>
                    ✓ Valider l'étape {ici + 1} → {suivante.name}
                  </button>
                ) : (
                  <button onClick={onCloturer} disabled={busy || !onCloturer || !!bloque} title={bloque || undefined} className="crm-fb-valider"
                    style={{ border: 'none', borderRadius: 10, padding: '12px 18px', fontSize: '13.5px', fontWeight: 400, background: bloque ? '#B8B2A8' : VERT, color: '#fff', cursor: busy || bloque ? 'default' : 'pointer', fontFamily: FONT }}>
                    🏁 Clôturer — parcours abouti
                  </button>
                )}
                {/* Le candidat final de l'emplacement : un seul geste ferme le lieu
                    aux autres et les prévient. Quand c'est fait, on le dit. */}
                {retenir && !retenir.deja && (
                  <button onClick={retenir.onRetenir} disabled={busy} title={`Retenir ${c.name} pour ${retenir.lieu} : l'emplacement est fermé aux autres candidats, qui sont prévenus.`}
                    className="crm-fb-sec" style={{ borderRadius: 10, padding: '12px 18px', fontSize: '13.5px', fontWeight: 400, background: '#fff', border: '1px solid rgba(26,102,41,.35)', color: '#1A6629', cursor: busy ? 'default' : 'pointer', fontFamily: FONT }}>
                    ★ Retenir<span className="crm-m-long"> pour {retenir.lieu}</span>
                  </button>
                )}
                {retenir && retenir.deja && (
                  <span style={{ fontSize: '12px', fontWeight: 400, color: '#1A6629', background: '#E7F2EA', borderRadius: 8, padding: '6px 12px' }}>★ Retenu(e) pour {retenir.lieu}</span>
                )}
                <span className="crm-fb-msg" style={{ flex: '1 1 160px', minWidth: 0, fontSize: '12px', lineHeight: 1.4, color: gs?.message && suivi?.erreur ? ACCENT : bloque || manquants > 0 ? AMBRE : '#7A736A' }}>
                  {gs?.message
                    || (gs && !gs.valider ? '' : bloque)
                    || (manquants > 0
                      ? `${manquants} document${manquants > 1 ? 's' : ''} encore attendu${manquants > 1 ? 's' : ''}.`
                      : '')}
                </span>
                {/* Arrêter : toujours présent, toujours à droite, jamais caché
                    derrière un autre écran. */}
                <button onClick={onStop} disabled={busy} className="crm-fb-sec"
                  style={{ marginLeft: 'auto', flex: '0 0 auto', borderRadius: 10, padding: '12px 18px', fontSize: '13.5px', fontWeight: 400, background: '#fff', border: '1px solid rgba(141,29,44,.32)', color: ACCENT, cursor: busy ? 'default' : 'pointer', fontFamily: FONT }}>
                  ⛔ Arrêter<span className="crm-m-long"> le parcours</span>
                </button>
              </>
            )}
        </div>
      </div>
    </div>
  )
}

/**
 * L'avatar de la fiche = la photo du candidat (client, oct. 2026 : « la
 * demande de photo dans le formulaire ; s'il ne la met pas, l'opérateur
 * recruteur doit pouvoir la mettre via la fiche »). Sans photo : les
 * initiales et un 📷 — un clic choisit une image (au téléphone : l'appareil
 * photo ou la galerie). Avec : un clic l'agrandit, « Remplacer » / « Retirer ».
 * La fenêtre est au-dessus de la fiche (258 > 240) ; Échap la ferme seule.
 */
function AvatarPhoto({ initiales, nom, url, deposer, retirer }: {
  initiales: string; nom: string; url: string | null; deposer: (f: File) => void; retirer: () => void
}) {
  const ref = useRef<HTMLInputElement>(null)
  const [grand, setGrand] = useState(false)
  const [rate, setRate] = useState(false)
  useEffect(() => { setRate(false) }, [url])
  useEffect(() => {
    if (!grand) return
    const f = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); e.preventDefault(); setGrand(false) } }
    window.addEventListener('keydown', f, true)
    return () => window.removeEventListener('keydown', f, true)
  }, [grand])
  const choisir = () => ref.current?.click()
  const vue = url && !rate
  const btn = (plein: boolean): React.CSSProperties => ({ border: plein ? 'none' : '1px solid transparent', background: plein ? ACCENT : '#EDE7DE', color: plein ? '#fff' : '#5C5852', borderRadius: 8, padding: '9px 14px', fontSize: '13px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT })
  return (
    <>
      <input ref={ref} type="file" accept="image/*" style={{ display: 'none' }}
        onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) { setGrand(false); deposer(f) } }} />
      <button type="button" className="crm-fiche-av" onClick={() => (vue ? setGrand(true) : choisir())}
        title={vue ? `Photo de ${nom} — agrandir, remplacer ou retirer` : `Ajouter la photo de ${nom}`}
        aria-label={vue ? `Photo de ${nom}` : `Ajouter la photo de ${nom}`}
        style={{ position: 'relative', width: 40, height: 40, borderRadius: '50%', background: ACCENT, color: '#fff', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '13px', fontWeight: 400, flex: '0 0 auto', border: 'none', padding: 0, cursor: 'pointer', fontFamily: FONT, overflow: 'visible' }}>
        {vue
          ? <img src={url!} alt="" onError={() => setRate(true)} style={{ width: '100%', height: '100%', borderRadius: '50%', objectFit: 'cover', display: 'block' }} />
          : initiales}
        {!vue && <span aria-hidden style={{ position: 'absolute', right: -4, bottom: -4, width: 19, height: 19, borderRadius: '50%', background: '#fff', border: '1px solid rgba(34,34,34,.16)', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '10px', lineHeight: 1 }}>📷</span>}
      </button>
      {grand && vue && (
        <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex: 258, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20 }}>
          <div onClick={() => setGrand(false)} style={{ position: 'absolute', inset: 0, background: 'rgba(0,0,0,.6)' }} />
          <div style={{ position: 'relative', width: 'min(460px, 94vw)', background: '#FFFFFF', borderRadius: 12, padding: 16, boxShadow: '0 24px 60px rgba(0,0,0,.34)', fontFamily: FONT, display: 'flex', flexDirection: 'column', gap: 12 }}>
            <div style={{ fontSize: '15px', fontWeight: 400, color: '#1C1A17' }}>{nom}</div>
            <img src={url!} alt={`Photo de ${nom}`} style={{ width: '100%', maxHeight: '62vh', objectFit: 'contain', borderRadius: 12, background: '#EDE7DE' }} />
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
              <button type="button" onClick={choisir} style={btn(true)}>📷 Remplacer</button>
              <button type="button" onClick={() => { setGrand(false); retirer() }} style={{ ...btn(false), color: '#9B2C2C' }}>Retirer</button>
              <button type="button" onClick={() => setGrand(false)} style={{ ...btn(false), marginLeft: 'auto' }}>Fermer</button>
            </div>
          </div>
        </div>
      )}
    </>
  )
}

/**
 * « Que s'est-il passé ? » — consigner un appel : l'issue, la relance, ou dicter le résumé (IA).
 * Le même bloc sur la fiche et dans les assistants du parcours (un seul geste, deux endroits).
 */
export function PanneauAppel({ nom, cases, busy, onRappelTraite, resumeAppel, onFermer }: {
  nom: string; cases: CaseEtape[]; busy?: boolean
  onRappelTraite: (issue: 'repondu' | 'attente' | 'sans_reponse', quand: string | null) => void
  resumeAppel?: { proposer: (texte: string, issue: IssueAppel) => Promise<{ p?: PropositionAppel; erreur?: string }>; enregistrer: (c: ChoixAppel) => Promise<boolean> }
  onFermer: () => void
}) {
  const [issue, setIssue] = useState<'repondu' | 'attente' | 'sans_reponse' | null>(null)
  const [resumeOuvert, setResumeOuvert] = useState(false)
  const [quandSuite, setQuandSuite] = useState('')
  const dansNJours = (n: number) => {
    if (n <= 0) return ''
    const d = new Date(); d.setDate(d.getDate() + n); d.setHours(9, 0, 0, 0)
    const p = (x: number) => String(x).padStart(2, '0')
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`
  }
  const c = { name: nom }
  return (
                    <div style={{ marginTop: 10, display: 'flex', flexDirection: 'column', gap: 8 }}>
                      <div style={{ fontSize: '11.5px', color: '#5C5852' }}>Que s'est-il passé ?</div>
                      {([
                        ['repondu', '📞 A répondu', 0],
                        ['attente', "⏳ En attente de sa réponse", 7],
                        ['sans_reponse', '📵 Pas de réponse', 2],
                      ] as const).map(([k, lbl, j]) => (
                        <button key={k} onClick={() => { setIssue(k); setQuandSuite(dansNJours(j)) }}
                          style={{ textAlign: 'left', border: '1px solid ' + (issue === k ? ACCENT : 'rgba(34,34,34,.16)'), background: issue === k ? '#F9EEF0' : '#fff', color: issue === k ? ACCENT : '#5C5852', borderRadius: 8, padding: '8px 11px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }}>{lbl}</button>
                      ))}
                      {resumeAppel && (
                        <button onClick={() => setResumeOuvert(true)} title="Dictez ce qui s’est dit : l’IA propose la note, les cases, le rappel et les champs de la fiche — rien n’est écrit avant « Enregistrer »"
                          style={{ textAlign: 'left', border: '1px solid rgba(34,34,34,.16)', background: '#fff', color: '#1C1A17', borderRadius: 8, padding: '8px 11px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }}>🎙 Dicter le résumé de l’appel</button>
                      )}
                      {resumeOuvert && resumeAppel && (
                        <ResumeAppel nom={c.name} issue={issue}
                          cases={cases.filter((x) => !x.fait && (x.type === 'case' || x.type === 'remis')).map((x) => ({ k: x.k, label: x.label }))}
                          onProposer={resumeAppel.proposer}
                          onEnregistrer={async (ch) => { const ok = await resumeAppel.enregistrer(ch); if (ok) { onFermer(); setIssue(null); setQuandSuite('') } return ok }}
                          onFermer={() => setResumeOuvert(false)} />
                      )}
                      {issue && (
                        <>
                          <div style={{ fontSize: '11.5px', color: '#5C5852', marginTop: 2 }}>
                            {issue === 'repondu' ? 'Prochain rappel (facultatif)' : 'On le relance quand ?'}
                          </div>
                          <input type="datetime-local" value={quandSuite} onChange={(e) => setQuandSuite(e.target.value)}
                            style={{ width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '12.5px', border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '7px 9px' }} />
                        </>
                      )}
                      <div style={{ display: 'flex', gap: 6 }}>
                        <button onClick={() => { onFermer(); setIssue(null); setQuandSuite('') }}
                          style={{ flex: '0 0 auto', border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '7px 11px', fontSize: '12px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }}>Annuler</button>
                        <button disabled={!issue || busy}
                          onClick={() => { onRappelTraite(issue!, quandSuite || null); onFermer(); setIssue(null); setQuandSuite('') }}
                          style={{ flex: 1, border: 'none', background: issue ? '#1A6629' : '#B8B2A8', color: '#fff', borderRadius: 8, padding: '7px 11px', fontSize: '12px', fontWeight: 400, cursor: issue && !busy ? 'pointer' : 'default', fontFamily: FONT }}>Enregistrer</button>
                      </div>
                    </div>
  )
}

/**
 * « À cocher » — la feuille du parcours du client (oct. 2026) : pour l'étape
 * consultée, ce qu'il faut avoir fait. Ce que le CRM sait déjà se coche tout
 * seul (« auto ») ; le reste se coche ici, et garde sa date et son auteur.
 * Une case « requise » grise « Valider l'étape » tant qu'elle ne l'est pas ;
 * le délai minimum aussi, jusqu'à sa date.
 */
export function CarteACocher({ cases, onCase, delai, no, nom, busy, onRdv, onRenvoyer, onEcrire, onFranchises }: {
  onFranchises?: () => void
  cases: CaseEtape[]; onCase?: (k: string, a: ActionCase) => void; delai: DelaiEtape | null
  no: number; nom: string; busy?: boolean
  onRdv: () => void; onRenvoyer: () => void; onEcrire: () => void
}) {
  const [ouvert, setOuvert] = useState<{ k: string; mode: 'mot' | 'resume' | 'montant' } | null>(null)
  const [texte, setTexte] = useState('')
  const [jourM, setJourM] = useState('')
  const [corrige, setCorrige] = useState(false)
  const [jourD, setJourD] = useState('')
  const faites = cases.filter((x) => x.fait).length
  const auj = () => { const d = new Date(); const p = (n: number) => String(n).padStart(2, '0'); return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}` }
  const ouvrir = (k: string, mode: 'mot' | 'resume' | 'montant') => { setOuvert({ k, mode }); setTexte(''); setJourM(auj()) }
  const fermer = () => { setOuvert(null); setTexte(''); setJourM('') }
  const btn = (couleur?: string): React.CSSProperties => ({ border: '1px solid ' + (couleur ? couleur + '55' : 'transparent'), background: '#EDE7DE', color: couleur ?? '#5C5852', borderRadius: 8, padding: '4px 10px', fontSize: '11.5px', fontWeight: 400, cursor: busy ? 'default' : 'pointer', fontFamily: FONT, whiteSpace: 'nowrap' })
  const pastille = (txt: string, fond: string, encre: string) => (
    <span style={{ fontSize: '9px', fontWeight: 400, letterSpacing: '.08em', textTransform: 'uppercase', color: encre, background: fond, borderRadius: 4, padding: '1px 5px', marginLeft: 5, verticalAlign: 1 }}>{txt}</span>
  )
  const champ: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '12.5px', border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '7px 9px', background: '#fff' }
  const saisie = (x: CaseEtape) => {
    if (!ouvert || ouvert.k !== x.k || !onCase) return null
    const valider = () => {
      const v = texte.trim()
      if (ouvert.mode === 'resume') { if (!v) return; onCase(x.k, { type: 'resume', texte: v }) }
      else if (ouvert.mode === 'montant') { if (!jourM) return; onCase(x.k, { type: 'cocher', at: jourM + ' 12:00:00', ...(v ? { valeur: v } : {}) }) }
      else onCase(x.k, { type: 'cocher', ...(v ? { mot: v } : {}) })
      fermer()
    }
    return (
      <div style={{ marginTop: 7, display: 'flex', flexDirection: 'column', gap: 6 }}>
        {ouvert.mode === 'montant' && <input type="date" value={jourM} onChange={(e) => setJourM(e.target.value)} style={champ} />}
        {ouvert.mode === 'resume'
          ? <textarea autoFocus rows={4} value={texte} onChange={(e) => setTexte(e.target.value)} placeholder="Ce qui s'est dit, l'impression laissée, la suite…" style={{ ...champ, resize: 'vertical' }} />
          : <input autoFocus value={texte} onChange={(e) => setTexte(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') valider() }}
              placeholder={ouvert.mode === 'montant' ? 'Montant (facultatif) — ex. 25 000 €' : 'Un mot (facultatif)'} style={champ} />}
        <div style={{ display: 'flex', gap: 6 }}>
          <button onClick={fermer} style={btn()}>Annuler</button>
          <button onClick={valider} disabled={busy || (ouvert.mode === 'resume' && !texte.trim()) || (ouvert.mode === 'montant' && !jourM)}
            style={{ ...btn(), flex: 1, border: 'none', background: VERT, color: '#fff' }}>{ouvert.mode === 'resume' ? 'Ranger dans le fil' : 'Cocher'}</button>
        </div>
      </div>
    )
  }
  const actions = (x: CaseEtape) => {
    // Appels aux franchisés : la liste et les avis s'ouvrent toujours (fait ou non).
    if (x.type === 'franchises' && onFranchises) return (
      <div style={{ display: 'flex', flexWrap: 'wrap', gap: 5, marginTop: 6 }}>
        <button onClick={onFranchises} disabled={busy} style={btn(x.fait ? undefined : ACCENT)}>{x.fait ? 'Voir les avis ›' : 'Franchisés à appeler ›'}</button>
        {!x.fait && onCase && <button onClick={() => onCase(x.k, { type: 'cocher' })} disabled={busy} style={btn()} title="Cocher à la main (fait autrement)">✓ Fait</button>}
      </div>
    )
    if (!onCase || x.fait || (ouvert && ouvert.k === x.k)) return null
    const main = <button onClick={() => onCase(x.k, { type: 'cocher' })} disabled={busy} style={btn()} title="Cocher à la main (fait autrement)">✓ Fait</button>
    let b: React.ReactNode
    switch (x.type) {
      case 'mail': b = <><button onClick={onRenvoyer} disabled={busy} style={btn(ACCENT)}>↻ Envoyer l'e-mail</button>{main}</>; break
      case 'rdv': b = <><button onClick={onRdv} disabled={busy} style={btn(ACCENT)}>📅 Planifier</button>{main}</>; break
      case 'presence': b = <><button onClick={() => onCase(x.k, { type: 'presence', valeur: 'present' })} disabled={busy} style={btn(VERT)}>✓ Présent</button>
        <button onClick={() => onCase(x.k, { type: 'presence', valeur: 'absent' })} disabled={busy} style={btn('#9B2C2C')}>Annulé</button></>; break
      case 'resume': b = <button onClick={() => ouvrir(x.k, 'resume')} disabled={busy} style={btn(ACCENT)}>✎ Rédiger le résumé</button>; break
      case 'remis': b = <><button onClick={() => onCase(x.k, { type: 'cocher' })} disabled={busy} style={btn(VERT)}>✓ Remis</button><button onClick={onEcrire} disabled={busy} style={btn()}>✉ Envoyer</button></>; break
      case 'montant': b = <button onClick={() => ouvrir(x.k, 'montant')} disabled={busy} style={btn(ACCENT)}>Saisir la date{' '}et le montant</button>; break
      case 'formulaire': case 'immersion': case 'franchises': b = main; break
      default: b = <><button onClick={() => onCase(x.k, { type: 'cocher' })} disabled={busy} style={btn(VERT)}>✓ Cocher</button><button onClick={() => ouvrir(x.k, 'mot')} disabled={busy} style={btn()}>+ un mot</button></>
    }
    return <div style={{ display: 'flex', flexWrap: 'wrap', gap: 5, marginTop: 6 }}>{b}</div>
  }
  return (
    <div style={{ border: '1px solid rgba(34,34,34,.12)', borderRadius: 12, overflow: 'hidden', background: '#fff' }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '9px 12px', background: '#F9EEF0', borderBottom: '1px solid rgba(141,29,44,.14)' }}>
        <span style={{ flex: '0 0 auto', minWidth: 22, height: 20, borderRadius: 6, background: ACCENT, color: '#fff', fontSize: '11px', fontWeight: 400, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', padding: '0 4px' }}>{no}</span>
        <b style={{ flex: 1, minWidth: 0, fontSize: '12.5px', color: ACCENT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }} title={nom}>À cocher — {nom}</b>
        {cases.length > 0 && <span style={{ flex: '0 0 auto', fontSize: '11px', fontWeight: 400, color: faites === cases.length ? VERT : ACCENT }}>{faites} / {cases.length}</span>}
      </div>
      {delai && (
        <div style={{ padding: '10px 12px', borderBottom: cases.length ? '1px solid ' + BD : undefined, background: delai.restant != null && delai.restant <= 0 ? '#F4FAF5' : '#FFF8EC' }}>
          <div style={{ fontSize: '12px', fontWeight: 400, color: '#1C1A17' }}>⏳ {delai.regle}</div>
          {delai.restant == null ? (
            <div style={{ fontSize: '11.5px', color: '#9B2C2C', marginTop: 4, lineHeight: 1.45 }}>Date de départ inconnue : à saisir pour valider.</div>
          ) : (
            <>
              <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8, fontSize: '11.5px', marginTop: 4 }}>
                <span style={{ color: '#5C5852' }}>depuis le {delai.depuis}</span>
                <b style={{ color: delai.restant <= 0 ? VERT : '#9A5418' }}>{delai.restant <= 0 ? '✓ écoulé' : `dès le ${delai.des}`}</b>
              </div>
              <div style={{ height: 7, borderRadius: 4, background: '#EEE9E1', overflow: 'hidden', margin: '6px 0 4px' }}>
                <div style={{ height: '100%', width: `${Math.max(3, Math.min(100, delai.total > 0 ? (delai.ecoule / delai.total) * 100 : 100))}%`, background: delai.restant <= 0 ? VERT : '#E38A3C', borderRadius: 4 }} />
              </div>
              <div style={{ fontSize: '11px', color: '#7A736A' }}>{delai.restant <= 0 ? 'La validation est possible.' : `J+${delai.ecoule} · encore ${delai.restant} jour${delai.restant > 1 ? 's' : ''}`}</div>
            </>
          )}
          {delai.onDepuis && onCase && (corrige || delai.restant == null ? (
            <div style={{ display: 'flex', gap: 6, marginTop: 7 }}>
              <input type="date" value={jourD} onChange={(e) => setJourD(e.target.value)} style={{ ...champ, flex: 1 }} />
              <button disabled={!jourD} onClick={() => { delai.onDepuis!(jourD); setCorrige(false); setJourD('') }} style={{ ...btn(), border: 'none', background: jourD ? ACCENT : '#B8B2A8', color: '#fff' }}>OK</button>
            </div>
          ) : (
            <button onClick={() => setCorrige(true)} style={{ border: 'none', background: 'none', padding: 0, marginTop: 5, fontSize: '11px', color: ACCENT, fontWeight: 400, cursor: 'pointer', fontFamily: FONT }}>✎ Corriger la date de départ</button>
          ))}
        </div>
      )}
      {cases.map((x, n) => (
        <div key={x.k} style={{ display: 'grid', gridTemplateColumns: '18px 1fr auto', gap: 9, padding: '9px 12px', borderTop: n ? '1px solid ' + BD : undefined, alignItems: 'start' }}>
          <span style={{ width: 18, height: 18, marginTop: 1, borderRadius: 999, boxSizing: 'border-box', border: '1.5px solid ' + (x.fait ? (x.valeur === 'absent' ? '#9B2C2C' : VERT) : '#CFC8BE'), background: x.fait ? (x.valeur === 'absent' ? '#9B2C2C' : VERT) : '#fff', color: '#fff', fontSize: '11px', fontWeight: 400, display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
            {x.fait ? (x.valeur === 'absent' ? '✕' : '✓') : ''}
          </span>
          <div style={{ minWidth: 0 }}>
            <div style={{ fontSize: '12.5px', fontWeight: 400, lineHeight: 1.35 }}>
              {x.label}
              {x.auto && x.fait && pastille('auto', '#E6F0E4', '#4E7A55')}
              {x.requis && !x.fait && pastille('requis', '#F9EEF0', ACCENT)}
            </div>
            {x.detail && <div style={{ fontSize: '11px', marginTop: 2, lineHeight: 1.4, color: x.fait ? (x.valeur === 'absent' ? '#9B2C2C' : VERT) : '#7A736A', fontWeight: x.fait ? 400 : 400 }}>{x.detail}</div>}
            {x.mot && <div style={{ fontSize: '11.5px', marginTop: 3, color: '#5C5852', fontStyle: 'italic', lineHeight: 1.4, overflowWrap: 'anywhere' }}>« {x.mot.length > 160 ? x.mot.slice(0, 157) + '…' : x.mot} »</div>}
            {actions(x)}
            {saisie(x)}
          </div>
          {x.fait && !x.auto && onCase && x.type !== 'resume' ? (
            <button onClick={() => onCase(x.k, { type: 'decocher' })} disabled={busy} title="Décocher" aria-label={`Décocher « ${x.label} »`}
              style={{ border: 'none', background: 'none', color: '#B8B2A8', fontSize: '12px', cursor: busy ? 'default' : 'pointer', padding: '0 2px', fontFamily: FONT }}>✕</button>
          ) : <span />}
        </div>
      ))}
    </div>
  )
}

function Ligne({ icone, texte }: { icone: string; texte: string }) {
  return (
    <div style={{ fontSize: '13px', padding: '4px 0', display: 'flex', gap: 8 }}>
      <span style={{ flex: '0 0 18px', color: '#B8B2A8' }}>{icone}</span>
      <span style={{ flex: 1, minWidth: 0, overflowWrap: 'anywhere' }}>{texte}</span>
    </div>
  )
}

/**
 * Les documents à produire pour ce candidat à cette étape. Générer un DIP ou
 * une convention imposait d'ouvrir l'ancienne modale d'étape : c'est une
 * action quotidienne, elle appartient à la fiche.
 *
 * Le réglage du modèle (variables, mise en page, aperçu A4) reste dans
 * Paramètres → Documents — on le règle une fois, on l'utilise cent fois.
 */
export function BlocModeles({ modeles, onGenerer, busy }: { modeles: ModeleDoc[]; onGenerer?: (id: number, signer: boolean) => void; busy?: boolean }) {
  if (!modeles.length || !onGenerer) return null
  return (
    <div style={{ marginTop: 18, borderTop: '1px solid ' + BD, paddingTop: 14 }}>
      <div style={{ fontSize: '10.5px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400, marginBottom: 9 }}>À générer pour ce candidat</div>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
        {modeles.map((m) => (
          <div key={m.id} style={{ display: 'flex', alignItems: 'center', gap: 12, border: '1px solid rgba(34,34,34,.12)', borderRadius: 10, padding: '11px 14px', background: '#fff', flexWrap: 'wrap' }}>
            <span>📄</span>
            <span style={{ flex: 1, minWidth: 120 }}>
              <span style={{ fontWeight: 400, fontSize: '13px' }}>{m.nom}</span>
              {(m.annexes ?? 0) > 0 && <span style={{ display: 'block', fontSize: '11.5px', color: '#7A736A', marginTop: 2 }}>+ {m.annexes} annexes, générées avec</span>}
              {m.auto && <span style={{ display: 'block', fontSize: '11.5px', color: VERT, marginTop: 2 }}>Joint automatiquement à la validation</span>}
            </span>
            <button disabled={busy} onClick={() => onGenerer(m.id, false)}
              style={{ flex: '0 0 auto', border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '7px 12px', fontSize: '12px', fontWeight: 400, cursor: busy ? 'default' : 'pointer', fontFamily: FONT }}>Générer</button>
            <button disabled={busy} onClick={() => onGenerer(m.id, true)} title="Générer puis envoyer au candidat pour signature"
              style={{ flex: '0 0 auto', border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '7px 12px', fontSize: '12px', fontWeight: 400, cursor: busy ? 'default' : 'pointer', fontFamily: FONT }}>✍ À signer</button>
          </div>
        ))}
      </div>
    </div>
  )
}

function Vide({ texte }: { texte: string }) {
  return <div style={{ fontSize: '12.5px', color: '#7A736A', lineHeight: 1.6 }}>{texte}</div>
}


/** Date courte, à la française. */
function jour(brut: string): string {
  const t = new Date(brut.replace(' ', 'T')).getTime()
  if (!Number.isFinite(t)) return ''
  return new Date(t).toLocaleDateString('fr-BE', { day: 'numeric', month: 'long' })
}
