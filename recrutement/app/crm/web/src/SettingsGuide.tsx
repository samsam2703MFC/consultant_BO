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

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"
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
}

const card: React.CSSProperties = {
  background: '#FCFBF8', border: '1px solid rgba(35,34,32,.08)', borderRadius: 14,
  padding: '16px 18px', fontFamily: FONT,
}

/* --- Registre de recherche : un réglage, l'onglet qui le porte, ses synonymes.
 *     Les mots-clés comptent autant que le libellé : on cherche « mot de passe »
 *     en pensant à l'espace candidat, « facture » en pensant aux documents. --- */
const INDEX: { label: string; tab: string; where: string; keys: string }[] = [
  { label: 'Envoi des e-mails (SMTP)', tab: 'integrations', where: 'Intégrations', keys: 'mail smtp serveur expéditeur envoi courriel port ssl tls mot de passe' },
  { label: 'SMS (SMSAPI)', tab: 'integrations', where: 'Intégrations', keys: 'sms smsapi jeton token téléphone numéro test pays' },
  // La CONNEXION seulement (ouverte à tout compte). Le jeton collé est celui de
  // l'utilisateur système : « Connecter et tester » en tire le jeton de la Page.
  { label: 'Connexion Facebook / Instagram (Lead Ads)', tab: 'integrations', where: 'Intégrations', keys: 'facebook instagram meta lead ads connexion connecter tester webhook adresse de rappel publicité jeton utilisateur système page app application clé secrète' },
  // Ce qu'on fait des leads vit hors des Paramètres, dans l'onglet Leads :
  // App ouvre l'écran (onGo('leads')) au lieu d'un onglet de réglages.
  { label: 'Leads Facebook / Instagram reçus', tab: 'leads', where: 'Onglet Leads (barre du haut)', keys: 'leads reçus journal liste rafraîchir rattrapage récupérer sans e-mail erreur facebook instagram meta cron' },
  { label: 'Formulaires Meta : emplacement et langue à valider', tab: 'leads', where: 'Onglet Leads (barre du haut)', keys: 'formulaire formulaires meta facebook instagram emplacement langue valider anglais en_us mapping suggestion' },
  { label: "Importer l'historique des leads", tab: 'leads', where: 'Onglet Leads (barre du haut)', keys: 'import importer historique leads passés silencieux accusé récupérer facebook instagram meta' },
  { label: 'Prévenir à chaque nouveau lead', tab: 'integrations', where: 'Intégrations › Formulaires Facebook / Instagram', keys: 'destinataire notification nouveau lead candidature demande page franchise alerte équipe e-mail' },
  { label: 'Google Agenda', tab: 'integrations', where: 'Intégrations', keys: 'google agenda calendrier rendez-vous synchronisation gcal' },
  { label: 'Assistant IA', tab: 'integrations', where: 'Intégrations', keys: 'ia intelligence anthropic claude note reformulation' },
  { label: 'Signature électronique (DocuSign)', tab: 'integrations', where: 'Intégrations', keys: 'docusign signature contrat électronique' },
  { label: 'Adresse du site', tab: 'integrations', where: 'Intégrations › E-mail', keys: 'url site lien portail espace candidat domaine adresse' },
  { label: 'Étapes du parcours', tab: 'etapes', where: 'Étapes du parcours', keys: 'étape parcours modèle e-mail bloquant documents durée ordre' },
  { label: 'Leads sans réponse (relance J+7, clôture J+14)', tab: 'general', where: 'Paramètres généraux', keys: 'relance suivi inactivité rappel automatique délai lead silence' },
  { label: 'Traductions NL / EN des e-mails', tab: 'etapes', where: 'Étapes du parcours › 2. Envois', keys: 'traduction langue néerlandais anglais nl en' },
  { label: "Lien direct vers l'espace candidat", tab: 'etapes', where: 'Étapes du parcours', keys: 'lien direct connexion sans mot de passe espace candidat étape' },
  { label: 'Formulaires & pondération', tab: 'formulaires', where: 'Formulaires', keys: 'formulaire questionnaire question points pondération score public lien test' },
  { label: "Sections de l'espace candidat", tab: 'portail', where: 'Espace candidat & page franchise', keys: 'portail espace candidat sections vidéos badges carte agenda investisseurs' },
  { label: 'Contenus de la page franchise', tab: 'portail', where: 'Espace candidat & page franchise', keys: 'landing page franchise offre chiffres équipe photos vidéos site public' },
  { label: 'Vidéothèque du candidat', tab: 'portail', where: 'Espace candidat & page franchise', keys: 'vidéo vidéothèque youtube documents candidat téléchargement' },
  { label: 'Modèles de documents', tab: 'documents', where: 'Documents & mise en page', keys: 'document modèle contrat dip dossier variables pdf mise en page' },
  { label: 'Coordonnées & consultants référents', tab: 'general', where: 'Paramètres généraux', keys: 'contact recruteur e-mail référent marque' },
  { label: 'Lieux de rendez-vous', tab: 'general', where: 'Paramètres généraux', keys: 'lieu rendez-vous adresse entretien visio bureau couleur' },
  { label: "Motifs d'arrêt du parcours", tab: 'general', where: 'Paramètres généraux', keys: 'arrêt abandon motif raison clôture stop' },
  { label: 'Campagnes (coût, plateforme, magasins)', tab: 'general', where: 'Paramètres généraux', keys: 'campagne publicité marketing budget facebook google meta source coût lead magasin' },
  { label: 'Notifications', tab: 'general', where: 'Paramètres généraux', keys: 'notification alerte push navigateur' },
  { label: 'Mise en page des e-mails', tab: 'documents', where: 'Documents & mise en page', keys: 'mise en page e-mail html signature entête pied' },
  { label: 'Consultants & droits', tab: 'consultants', where: 'Consultants', keys: 'consultant utilisateur compte droit administrateur journal traçabilité' },
]

export default function SettingsGuide({ settings, stages, onGo }: {
  settings: AiSettings; stages: Stage[]; onGo: (tab: string) => void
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
    return INDEX.filter((e) => (e.label + ' ' + e.where + ' ' + e.keys).toLowerCase().includes(n)).slice(0, 8)
  }, [q])

  const checks = useMemo<Check[]>(() => {
    const out: Check[] = []
    const add = (level: Level, critical: boolean, title: string, detail: string, tab: string) =>
      out.push({ level, critical, title, detail, tab })

    // 1. E-mail : tout le parcours candidat passe par là.
    add(settings.smtpConfigured ? 'ok' : 'todo', true, 'Envoi des e-mails',
      settings.smtpConfigured
        ? `Configuré, expéditeur ${settings.smtpFrom || 'non précisé'}.`
        : "Aucun serveur d'envoi : les e-mails d'étape, les relances et les mots de passe ne partiront pas.",
      'integrations')

    // 2. Adresse du site : sans elle, chaque lien envoyé au candidat est cassé.
    add(settings.siteUrl ? 'ok' : 'todo', true, 'Adresse du site',
      settings.siteUrl
        ? `Les liens candidats pointent vers ${settings.siteUrl}.`
        : "Non renseignée : les liens vers l'espace candidat et vers les questionnaires publics partiront incomplets.",
      'integrations')

    // 3. Étapes : une étape sans modèle d'e-mail se valide en silence.
    const noMail = stages.filter((s) => !String(s.subject ?? '').trim() || !String(s.body ?? '').trim())
    add(stages.length === 0 ? 'todo' : noMail.length ? 'info' : 'ok', true, 'Étapes du parcours',
      stages.length === 0 ? 'Aucune étape définie : le parcours candidat est vide.'
        : noMail.length ? `${noMail.length} étape(s) sans modèle d'e-mail (${noMail.map((s) => s.name).join(', ')}) : leur validation n'écrira rien au candidat.`
          : `${stages.length} étapes, toutes avec un modèle d'e-mail.`,
      'etapes')

    // 4. Où arrivent les candidatures (page franchise, Facebook, Instagram).
    //    Réglé dans « Prévenir à chaque nouveau lead » (Intégrations, admin).
    const to = settings.leadMailTo || settings.recruiterEmail || ''
    add(to ? 'ok' : 'todo', true, 'Destinataire des candidatures',
      to ? `Les nouveaux leads (page franchise, Facebook, Instagram) sont annoncés à ${to}.`
        : 'Aucune adresse : un nouveau lead (page franchise, Facebook, Instagram) ne préviendra personne. Réglage : Intégrations › Formulaires Facebook / Instagram.',
      'integrations')

    // 5. Lieux de rendez-vous — seulement si une étape en demande un.
    const needsAppt = stages.some((s) => s.needsAppointment)
    const locs = settings.apptLocations?.length ?? 0
    if (needsAppt) {
      // Gênant, pas bloquant : le consultant peut toujours taper l'adresse.
      add(locs ? 'ok' : 'todo', false, 'Lieux de rendez-vous',
        locs ? `${locs} lieu(x) proposés à la prise de rendez-vous.`
          : "Des étapes demandent un rendez-vous mais aucun lieu n'est proposé : le consultant devra le taper à chaque fois.",
        'general')
    }

    // 6. Agenda Google : confort, pas vital — le CRM garde ses rappels seul.
    add(settings.gcalConfigured && settings.gcalCalendarId ? 'ok' : 'info', false, 'Google Agenda',
      settings.gcalConfigured && settings.gcalCalendarId
        ? 'Rendez-vous et relances se synchronisent avec votre agenda.'
        : "Non relié : les rendez-vous restent dans le CRM et n'apparaîtront pas dans votre agenda Google.",
      'integrations')

    // 7. SMS : optionnel, mais à moitié configuré il échouera à l'envoi.
    const smsOn = settings.smsConfigured && settings.smsFrom
    add(smsOn ? 'ok' : 'info', false, 'SMS (SMSAPI)',
      smsOn ? `SMS actifs sous l'expéditeur « ${settings.smsFrom} ».`
        : "Non configuré : la case « envoyer un SMS » de l'envoi du dossier restera sans effet.",
      'integrations')

    return out
  }, [settings, stages, forms, docs])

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
    <div style={{ display: 'flex', flexDirection: 'column', gap: 12, marginBottom: 20 }}>
      {/* ---- Retrouver un réglage sans savoir dans quel onglet il vit ---- */}
      <div style={card}>
        <input
          value={q} onChange={(e) => setQ(e.target.value)} placeholder="Rechercher un réglage — « sms », « mot de passe », « pondération »…"
          style={{
            width: '100%', boxSizing: 'border-box', border: '1px solid rgba(35,34,32,.14)', background: '#fff',
            borderRadius: 10, padding: '10px 13px', fontSize: '13.5px', fontFamily: FONT, color: '#232220',
          }}
        />
        {q.trim().length >= 2 && (
          <div style={{ marginTop: 10, display: 'flex', flexDirection: 'column', gap: 2 }}>
            {hits.length === 0 && <div style={{ fontSize: '12.5px', color: '#8A847C', padding: '6px 2px' }}>Aucun réglage ne correspond.</div>}
            {hits.map((h) => (
              <button key={h.label} onClick={() => { onGo(h.tab); setQ('') }}
                style={{
                  display: 'flex', alignItems: 'center', gap: 10, textAlign: 'left', width: '100%',
                  border: 'none', background: 'transparent', borderRadius: 8, padding: '8px 8px',
                  cursor: 'pointer', fontFamily: FONT, color: '#232220',
                }}
                onMouseEnter={(e) => { e.currentTarget.style.background = '#F1ECE4' }}
                onMouseLeave={(e) => { e.currentTarget.style.background = 'transparent' }}>
                <span style={{ fontSize: '13.5px', fontWeight: 600 }}>{h.label}</span>
                <span style={{ fontSize: '11.5px', color: '#8A847C' }}>{h.where}</span>
              </button>
            ))}
          </div>
        )}
      </div>

      {/* ---- Ce qui manque encore, et ce que ça empêche ---- */}
      <div style={card}>
        <button onClick={() => setOpen((o) => !o)}
          style={{ display: 'flex', alignItems: 'center', gap: 10, width: '100%', border: 'none', background: 'transparent', padding: 0, cursor: 'pointer', fontFamily: FONT, textAlign: 'left' }}>
          <span style={{ fontSize: '14px', fontWeight: 600, color: '#232220' }}>Votre configuration</span>
          <span style={{ fontSize: '12.5px', color: '#8A847C' }}>
            {ready} prêt{ready > 1 ? 's' : ''}
            {todo.length > 0 && <> · <b style={{ color: ACCENT }}>{todo.length} à régler</b></>}
            {info.length > 0 && <> · <span style={{ color: WARN }}>{info.length} facultatif{info.length > 1 ? 's' : ''}</span></>}
          </span>
          <span style={{ marginLeft: 'auto', fontSize: '12px', color: '#8A847C' }}>{open ? 'Masquer' : 'Voir le détail'}</span>
        </button>

        {!open && blocking > 0 && (
          <div style={{ marginTop: 10, fontSize: '12.5px', color: ACCENT, lineHeight: 1.6 }}>
            {blocking} réglage{blocking > 1 ? 's' : ''} indispensable{blocking > 1 ? 's' : ''} manque{blocking > 1 ? 'nt' : ''} — une partie du parcours ne fonctionnera pas.
          </div>
        )}

        {open && (
          <div style={{ marginTop: 12, display: 'flex', flexDirection: 'column', gap: 2 }}>
            {[...todo, ...info, ...checks.filter((c) => c.level === 'ok')].map((c) => (
              <div key={c.title} style={{ display: 'flex', gap: 10, alignItems: 'flex-start', padding: '9px 0', borderTop: '1px solid rgba(35,34,32,.06)' }}>
                {dot(c.level)}
                <div style={{ flex: 1, minWidth: 0 }}>
                  <div style={{ fontSize: '13px', fontWeight: 600, color: '#232220' }}>
                    {c.title}
                    {/* Le badge accompagne le rouge seulement : « indispensable »
                        sur une pastille ambre se contredit à l'œil. */}
                    {c.critical && c.level === 'todo' && <span style={{ fontSize: '10.5px', color: ACCENT, marginLeft: 7, fontWeight: 600 }}>INDISPENSABLE</span>}
                  </div>
                  <div style={{ fontSize: '12.5px', color: '#8A847C', lineHeight: 1.55, marginTop: 2 }}>{c.detail}</div>
                </div>
                {c.level !== 'ok' && (
                  <button onClick={() => onGo(c.tab)}
                    style={{ flex: '0 0 auto', border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#232220', borderRadius: 999, padding: '5px 13px', fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }}>
                    Régler
                  </button>
                )}
              </div>
            ))}
          </div>
        )}
      </div>

      {/* Version chargée par CE navigateur. Une nouveauté « absente » est le plus
          souvent un fichier gardé en cache : cette ligne le rend vérifiable. */}
      <div style={{ fontSize: '11.5px', color: '#B8B2A8', fontFamily: FONT, paddingLeft: 2 }}>
        Application compilée le {buildStamp()} · si une nouveauté manque, rechargez avec Ctrl+Maj+R (⌘+Maj+R sur Mac).
      </div>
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
