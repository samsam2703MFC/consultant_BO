/**
 * En-tête des Paramètres : « où est ce réglage ? » et « est-ce que tout marche ? ».
 *
 * Les réglages sont répartis sur neuf onglets. Deux questions revenaient sans
 * cesse et qu'aucun onglet ne pouvait résoudre, parce qu'elles portent sur
 * l'ensemble : retrouver un réglage dont on ne sait plus l'onglet, et savoir ce
 * qui manque encore pour que le parcours fonctionne de bout en bout.
 *
 * Le diagnostic ne se contente pas de lister ce qui est vide : il dit ce que
 * l'absence empêche. « Adresse du site non renseignée » n'apprend rien ;
 * « les liens vers l'espace candidat partiront cassés » se corrige.
 */
import { useEffect, useMemo, useState } from 'react'
import { listForms, listTemplates, type AiSettings, type CrmForm } from './api'
import { RUBRIQUES } from './parametres'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"
const OK = '#1A6629'
const WARN = '#8a6d3b'

type Stage = { name: string; subject?: string; body?: string; needsAppointment?: boolean }
type Level = 'ok' | 'todo' | 'info'
type Check = {
  level: Level
  /** « Indispensable » : sans lui, une brique du parcours ne fonctionne pas. */
  critical: boolean
  title: string
  detail: string
  tab: string
  sous?: string
}

const card: React.CSSProperties = {
  background: '#FFFFFF', border: '1px solid rgba(34,34,34,.08)', borderRadius: 12,
  padding: '16px 18px', fontFamily: FONT,
}

/* --- Registre de recherche : un réglage, l'onglet qui le porte, ses synonymes.
 *     Les mots-clés comptent autant que le libellé : on cherche « mot de passe »
 *     en pensant à l'espace candidat, « facture » en pensant aux documents. --- */
export type Entree = { label: string; tab: string; sous?: string; where?: string; keys: string }
export const INDEX: Entree[] = [
  { label: 'Envoi des e-mails (SMTP)', tab: 'email', keys: 'mail smtp serveur expéditeur envoi courriel port ssl tls mot de passe imap réception relève' },
  { label: 'Adresse du site', tab: 'email', keys: 'url site lien questionnaire domaine adresse' },
  { label: 'SMS (SMSAPI)', tab: 'sms', keys: 'sms smsapi jeton token téléphone numéro test pays réponses accusé réception 2-way' },
  // La CONNEXION seulement (ouverte à tout compte). Le jeton collé est celui de
  // l'utilisateur système : « Connecter et tester » en tire le jeton de la Page.
  { label: 'Connexion Facebook / Instagram (Lead Ads)', tab: 'meta', sous: 'formulaires', keys: 'facebook instagram meta lead ads connexion connecter tester webhook adresse de rappel jeton utilisateur système page app application clé secrète' },
  { label: 'Prévenir à chaque nouveau lead', tab: 'meta', sous: 'formulaires', keys: 'destinataire notification nouveau lead candidature demande page franchise alerte équipe e-mail' },
  { label: 'Publicités Meta (compte publicitaire, Page, DSA)', tab: 'meta', sous: 'publicites', keys: 'publicité pub meta ads compte publicitaire dsa campagne budget social' },
  // Ce qu'on fait des leads vit hors des Paramètres, dans l'écran Leads :
  // App ouvre l'écran (onGo('leads')) au lieu d'une rubrique.
  { label: 'Leads Facebook / Instagram reçus', tab: 'leads', where: 'Écran Leads', keys: 'leads reçus journal liste rafraîchir rattrapage récupérer sans e-mail erreur facebook instagram meta cron' },
  { label: 'Formulaires Meta : emplacement et langue à valider', tab: 'leads', where: 'Écran Leads', keys: 'formulaire formulaires meta facebook instagram emplacement langue valider anglais en_us mapping suggestion' },
  { label: "Importer l'historique des leads", tab: 'leads', where: 'Écran Leads', keys: 'import importer historique leads passés silencieux accusé récupérer facebook instagram meta' },
  { label: 'Google Agenda', tab: 'google', keys: 'google agenda calendrier rendez-vous synchronisation gcal adresses maps' },
  { label: 'Assistant IA', tab: 'ia', keys: 'ia intelligence anthropic claude note reformulation traduction' },
  { label: 'Signature électronique (DocuSign)', tab: 'signature', keys: 'docusign signature contrat électronique' },
  { label: 'Cockpit (chiffres des boutiques)', tab: 'donnees', sous: 'cockpit', keys: 'cockpit chiffres boutiques ca bo consultant api' },
  { label: 'TF Buddy (référentiel de formation)', tab: 'donnees', sous: 'tfbuddy', keys: 'tf buddy tfbuddy compétences formation évaluations' },
  { label: 'Étude de faisabilité (clé Google Places)', tab: 'donnees', sous: 'scouting', keys: 'scouting étude faisabilité google places clé concurrents' },
  { label: "Clés d'intégration", tab: 'cles', keys: 'clés clé secret jeton erp_cles intégration' },
  { label: 'Étapes du parcours', tab: 'parcours', sous: 'etapes', keys: 'étape parcours modèle e-mail bloquant documents durée ordre phases cases à cocher délai' },
  { label: 'Qui fait quoi (consultant par étape)', tab: 'parcours', sous: 'etapes', keys: 'qui fait quoi consultant responsable étape' },
  { label: 'Traductions NL / EN des e-mails', tab: 'parcours', sous: 'etapes', where: 'Recrutement › Parcours › une étape › 2. Envois', keys: 'traduction langue néerlandais anglais nl en' },
  { label: "Motifs d'arrêt du parcours", tab: 'parcours', sous: 'motifs', keys: 'arrêt abandon motif raison clôture stop' },
  { label: 'Leads sans réponse (relance J+7, clôture J+14)', tab: 'parcours', sous: 'silence', keys: 'relance suivi inactivité rappel automatique délai lead silence' },
  { label: 'Formulaires & pondération', tab: 'questionnaires', keys: 'formulaire questionnaire question points pondération score public lien test' },
  { label: 'Créneaux de rendez-vous', tab: 'rendezvous', sous: 'creneaux', keys: 'créneau créneaux horaire disponibilité agenda rendez-vous' },
  { label: 'Lieux de rendez-vous & responsables de site', tab: 'rendezvous', sous: 'lieux', keys: 'lieu rendez-vous adresse entretien visio bureau couleur responsable site' },
  { label: 'Campagnes (coût, plateforme, magasins)', tab: 'campagnes', keys: 'campagne publicité marketing budget facebook google meta source coût lead magasin' },
  { label: 'Contenus de la page franchise', tab: 'franchise', sous: 'contenus', keys: 'landing page franchise offre chiffres équipe site public' },
  { label: 'Photos et vidéos de la page franchise', tab: 'franchise', sous: 'photos', keys: 'photos vidéos carrousel page franchise' },
  { label: 'Conditions du contrat (montants, redevances…)', tab: 'conditions', keys: 'conditions contrat redevance droit entrée montants formation bail dip réseau lieu' },
  { label: 'Registre légal (documents de la marque)', tab: 'registre', sous: 'docs', keys: 'registre légal marque certificat bilan expiration annexe' },
  { label: 'Chaîne des contrats (DIP → contrat)', tab: 'registre', sous: 'modeles', keys: 'chaîne contrats dip contrat variables données' },
  { label: 'Modèles de documents', tab: 'modeles', keys: 'document modèle contrat dip dossier variables pdf annexes guide' },
  { label: 'Mise en page des documents', tab: 'miseenpage', sous: 'documents', keys: 'mise en page document papier marges logo en-tête pied police' },
  { label: 'Mise en page des e-mails', tab: 'miseenpage', sous: 'emails', keys: 'mise en page e-mail html signature entête pied' },
  { label: "Référentiel d'implantation", tab: 'referentiel', keys: 'référentiel implantation compte de résultat financement catalogue postes prix m² fournisseurs' },
  { label: 'Countdown : modèle par défaut', tab: 'countdown', sous: 'modele', keys: 'countdown compte à rebours ouverture modèle points' },
  { label: 'Coordonnées & consultants référents', tab: 'contacts', sous: 'contacts', keys: 'contact recruteur e-mail référent marque' },
  { label: 'Notifications', tab: 'contacts', sous: 'notifications', keys: 'notification alerte push navigateur' },
  { label: 'Consultants & droits', tab: 'consultants', keys: 'consultant utilisateur compte droit administrateur journal traçabilité' },
]

/** « Famille › Rubrique › Sous-menu », lu dans parametres.ts : le chemin dit toujours ce que montre le menu. */
export function cheminDe(e: Entree): string {
  if (e.where) return e.where
  const r = RUBRIQUES.find((x) => x.k === e.tab)
  if (!r) return ''
  const so = r.sous?.find((x) => x.k === e.sous)
  return `${r.famille} › ${r.label}${so ? ' › ' + so.label : ''}`
}

/** Ce qui manque encore pour que le parcours fonctionne — lu aussi par le menu (point bordeaux sur la rubrique). */
export function controles(settings: AiSettings, stages: Stage[]): Check[] {
    const out: Check[] = []
    const add = (level: Level, critical: boolean, title: string, detail: string, tab: string, sous?: string) =>
      out.push({ level, critical, title, detail, tab, sous })

    // 1. E-mail : tout le parcours candidat passe par là.
    add(settings.smtpConfigured ? 'ok' : 'todo', true, 'Envoi des e-mails',
      settings.smtpConfigured
        ? `Configuré, expéditeur ${settings.smtpFrom || 'non précisé'}.`
        : "Aucun serveur d'envoi : les e-mails d'étape et les relances ne partiront pas.",
      'email')

    // 2. Adresse du site : sans elle, chaque lien envoyé au candidat est cassé.
    add(settings.siteUrl ? 'ok' : 'todo', true, 'Adresse du site',
      settings.siteUrl
        ? `Les liens candidats pointent vers ${settings.siteUrl}.`
        : "Non renseignée : les liens vers les questionnaires publics partiront incomplets.",
      'email')

    // 3. Étapes : une étape sans modèle d'e-mail se valide en silence.
    const noMail = stages.filter((s) => !String(s.subject ?? '').trim() || !String(s.body ?? '').trim())
    add(stages.length === 0 ? 'todo' : noMail.length ? 'info' : 'ok', true, 'Étapes du parcours',
      stages.length === 0 ? 'Aucune étape définie : le parcours candidat est vide.'
        : noMail.length ? `${noMail.length} étape(s) sans modèle d'e-mail (${noMail.map((s) => s.name).join(', ')}) : leur validation n'écrira rien au candidat.`
          : `${stages.length} étapes, toutes avec un modèle d'e-mail.`,
      'parcours', 'etapes')

    // 4. Où arrivent les candidatures (page franchise, Facebook, Instagram).
    //    Réglé dans « Prévenir à chaque nouveau lead » (Intégrations, admin).
    const to = settings.leadMailTo || settings.recruiterEmail || ''
    add(to ? 'ok' : 'todo', true, 'Destinataire des candidatures',
      to ? `Les nouveaux leads (page franchise, Facebook, Instagram) sont annoncés à ${to}.`
        : 'Aucune adresse : un nouveau lead (page franchise, Facebook, Instagram) ne préviendra personne. Réglage : Connexions › Meta › Formulaires de prospects.',
      'meta', 'formulaires')

    // 5. Lieux de rendez-vous — seulement si une étape en demande un.
    const needsAppt = stages.some((s) => s.needsAppointment)
    const locs = settings.apptLocations?.length ?? 0
    if (needsAppt) {
      // Gênant, pas bloquant : le consultant peut toujours taper l'adresse.
      add(locs ? 'ok' : 'todo', false, 'Lieux de rendez-vous',
        locs ? `${locs} lieu(x) proposés à la prise de rendez-vous.`
          : "Des étapes demandent un rendez-vous mais aucun lieu n'est proposé : le consultant devra le taper à chaque fois.",
        'rendezvous', 'lieux')
    }

    // 6. Agenda Google : confort, pas vital — le CRM garde ses rappels seul.
    add(settings.gcalConfigured && settings.gcalCalendarId ? 'ok' : 'info', false, 'Google Agenda',
      settings.gcalConfigured && settings.gcalCalendarId
        ? 'Rendez-vous et relances se synchronisent avec votre agenda.'
        : "Non relié : les rendez-vous restent dans le CRM et n'apparaîtront pas dans votre agenda Google.",
      'google')

    // 7. SMS : optionnel, mais à moitié configuré il échouera à l'envoi.
    const smsOn = settings.smsConfigured && settings.smsFrom
    add(smsOn ? 'ok' : 'info', false, 'SMS (SMSAPI)',
      smsOn ? `SMS actifs sous l'expéditeur « ${settings.smsFrom} ».`
        : "Non configuré : la case « envoyer un SMS » de l'envoi du dossier restera sans effet.",
      'sms')

    return out
}

/** Les rubriques qui ont quelque chose à régler (niveau « à régler »). */
export function rubriquesARegler(settings: AiSettings, stages: Stage[]): Map<string, string> {
  const m = new Map<string, string>()
  for (const x of controles(settings, stages)) if (x.level === 'todo' && !m.has(x.tab)) m.set(x.tab, x.title)
  return m
}

export default function SettingsGuide({ settings, stages, onGo }: {
  settings: AiSettings; stages: Stage[]; onGo: (tab: string, sous?: string) => void
}) {
  const [q, setQ] = useState('')
  const [forms, setForms] = useState<CrmForm[] | null>(null)
  const [docs, setDocs] = useState<number | null>(null)
  const [open, setOpen] = useState(false)

  useEffect(() => {
    listForms().then(setForms).catch(() => setForms([]))
    listTemplates().then((t) => setDocs(t.length)).catch(() => setDocs(0))
  }, [])

  const hits = useMemo(() => {
    const n = q.trim().toLowerCase()
    if (n.length < 2) return []
    return INDEX.filter((e) => (e.label + ' ' + cheminDe(e) + ' ' + e.keys).toLowerCase().includes(n)).slice(0, 8)
  }, [q])

  const checks = useMemo(() => controles(settings, stages), [settings, stages, forms, docs])

  const todo = checks.filter((c) => c.level === 'todo')
  const info = checks.filter((c) => c.level === 'info')
  const ready = checks.length - todo.length - info.length
  const blocking = todo.filter((c) => c.critical).length

  const dot = (l: Level) => (
    <span style={{
      width: 9, height: 9, borderRadius: '50%', flex: '0 0 auto', marginTop: 5,
      background: l === 'ok' ? OK : l === 'todo' ? ACCENT : '#C7A45A',
    }} />
  )

  return (
    <div style={{ marginBottom: 18, fontFamily: FONT }}>
      {/* Une seule ligne : retrouver un réglage · l'état de la configuration (client, 6 nov. 2026 : « que ce soit lisible ») */}
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
        <div style={{ position: 'relative', flex: '1 1 340px', minWidth: 0 }}>
          <input
            value={q} onChange={(e) => setQ(e.target.value)} placeholder="Rechercher un réglage…" title="Par exemple « sms », « redevance », « créneau »"
            aria-label="Rechercher un réglage" onKeyDown={(e) => { if (e.key === 'Escape') setQ('') }}
            style={{
              width: '100%', boxSizing: 'border-box', border: '1px solid #E6E0D8', background: '#fff',
              borderRadius: 8, padding: '9px 12px', fontSize: '13.5px', fontFamily: FONT, color: '#1C1A17',
            }}
          />
          {q.trim().length >= 2 && (
            <div style={{ position: 'absolute', zIndex: 20, left: 0, right: 0, top: 'calc(100% + 4px)', background: '#fff', border: '1px solid #E6E0D8', borderRadius: 12, padding: 6, boxShadow: '0 10px 28px rgba(34,34,34,.12)', display: 'flex', flexDirection: 'column', gap: 1 }}>
              {hits.length === 0 && <div style={{ fontSize: '12.5px', color: '#7A736A', padding: '6px 8px' }}>Aucun réglage ne correspond.</div>}
              {hits.map((h) => (
                <button key={h.label} onClick={() => { onGo(h.tab, h.sous); setQ('') }}
                  style={{
                    display: 'flex', alignItems: 'baseline', gap: 10, textAlign: 'left', width: '100%',
                    border: 'none', background: 'transparent', borderRadius: 8, padding: '8px 8px',
                    cursor: 'pointer', fontFamily: FONT, color: '#1C1A17',
                  }}
                  onMouseEnter={(e) => { e.currentTarget.style.background = '#EDE7DE' }}
                  onMouseLeave={(e) => { e.currentTarget.style.background = 'transparent' }}>
                  <span style={{ fontSize: '13.5px', fontWeight: 400 }}>{h.label}</span>
                  <span style={{ fontSize: '11.5px', color: '#7A736A', marginLeft: 'auto', textAlign: 'right' }}>{cheminDe(h)}</span>
                </button>
              ))}
            </div>
          )}
        </div>
        <button onClick={() => setOpen((o) => !o)} aria-expanded={open}
          title={`Application compilée le ${buildStamp()} — si une nouveauté manque, rechargez avec Ctrl+Maj+R (⌘+Maj+R sur Mac).`}
          style={{ display: 'inline-flex', alignItems: 'center', gap: 8, flex: '0 0 auto', border: '1px solid #E6E0D8', background: '#fff', borderRadius: 8, padding: '8px 12px', cursor: 'pointer', fontFamily: FONT, fontSize: '12.5px', color: '#5C5852' }}>
          <span style={{ width: 8, height: 8, borderRadius: '50%', background: todo.length ? ACCENT : info.length ? '#B0792A' : OK }} />
          {todo.length ? <span style={{ color: ACCENT }}>{todo.length} à régler</span> : <span>Configuration prête</span>}
          {info.length > 0 && <span style={{ color: '#7A736A' }}>· {info.length} facultatif{info.length > 1 ? 's' : ''}</span>}
          <span aria-hidden style={{ color: '#B8B2A8' }}>{open ? '▾' : '▸'}</span>
        </button>
      </div>

      {open && (
        <div style={{ ...card, marginTop: 10, padding: '6px 18px' }}>
          {blocking > 0 && (
            <div style={{ padding: '8px 0', fontSize: '12.5px', color: ACCENT, lineHeight: 1.6 }}>
              {blocking} réglage{blocking > 1 ? 's' : ''} indispensable{blocking > 1 ? 's' : ''} manque{blocking > 1 ? 'nt' : ''} — une partie du parcours ne fonctionnera pas.
            </div>
          )}
          {[...todo, ...info, ...checks.filter((c) => c.level === 'ok')].map((c, i) => (
            <div key={c.title} style={{ display: 'flex', gap: 10, alignItems: 'flex-start', padding: '9px 0', borderTop: i || blocking > 0 ? '1px solid rgba(34,34,34,.06)' : 'none' }}>
              {dot(c.level)}
              <div style={{ flex: 1, minWidth: 0 }}>
                <div style={{ fontSize: '13px', fontWeight: 400, color: '#1C1A17' }}>
                  {c.title}
                  {c.critical && c.level === 'todo' && <span style={{ fontSize: '10.5px', color: ACCENT, marginLeft: 7, fontWeight: 400 }}>INDISPENSABLE</span>}
                </div>
                <div style={{ fontSize: '12.5px', color: '#7A736A', lineHeight: 1.55, marginTop: 2 }}>{c.detail}</div>
              </div>
              {c.level !== 'ok' && (
                <button onClick={() => { onGo(c.tab, c.sous); setOpen(false) }}
                  style={{ flex: '0 0 auto', border: '1px solid #E6E0D8', background: '#fff', color: '#1C1A17', borderRadius: 8, padding: '5px 13px', fontSize: '12px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }}>
                  Régler ›
                </button>
              )}
            </div>
          ))}
          <div style={{ fontSize: '11.5px', color: '#B8B2A8', padding: '8px 0', borderTop: '1px solid rgba(34,34,34,.06)' }}>
            Application compilée le {buildStamp()} · si une nouveauté manque, rechargez avec Ctrl+Maj+R (⌘+Maj+R sur Mac).
          </div>
        </div>
      )}
    </div>
  )
}

/** Date de compilation en clair — jamais l'ISO brut, illisible à l'écran. */
function buildStamp(): string {
  try {
    const d = new Date(__BUILD_AT__)
    if (isNaN(d.getTime())) return 'date inconnue'
    return d.toLocaleString('fr-BE', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' })
  } catch { return 'date inconnue' }
}
