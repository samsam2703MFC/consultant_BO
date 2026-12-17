import { createContext, useContext, useEffect, useRef, useState } from 'react'
import { ancreDe } from './route'
import { metaConnect, repriseSocial, getSettings, type MetaEtape, saveSettings, testEmail, testGcal, enableWebPush, disableWebPush, testWebPush, listSitePhotos, saveSitePhoto, deleteSitePhoto, uploadSitePhotoImage, listSiteVideos, saveSiteVideo, deleteSiteVideo, uploadLandingTeamPhoto, getOpportunities, listCampaigns, saveCampaign, deleteCampaign, type AiSettings, type GcalCalendar, type AppLocation, type SitePhoto, type SiteVideo, type LandingOfferItem, type LandingNumbers, type LandingTeamGroup, type Campaign, type CampaignSave, type CampaignConflict, testSms, linkCandidatesToOpps, type RapportLiens, listNlTypes, reglagesNl, magasinsCockpit, lireTfbuddy, type TfbReferentiel, lireScoutingReglages, majScoutingReglages, type ScoutingReglages, lireMetaAds, reglerMetaAds, lireCles, lireEtatDeepl, lireEtatSuivi, basculerSuivi, type EtatSuivi, type EtatDeepl, type MetaAdsEtat, type CleIntegration } from './api'
import { CAMPAIGN_TYPES, CAMPAIGN_PLATFORMS, CLOSURE_REASONS } from './data'
import { coutSms } from './EcrireGroupe'
import { TraductionsModele } from './Traductions'
import { DEFAULT_DOC_LAYOUT, DEFAULT_MAIL_LAYOUT, applyMailLayout, textToEmailHtml } from './docmerge'
import AddressAutocomplete from './AddressAutocomplete'
import FormsBlock from './FormsBlock'
import SlotsBlock from './SlotsBlock'
import type { Rubrique } from './parametres'
import DocTemplatesTab from './DocSettings'
import type { ProspectLite } from './Documents'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"

const label: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5852', fontWeight: 400, marginBottom: 6 }
const input: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: '#1C1A17', background: '#FBF9F5', border: '1px solid rgba(34,34,34,.12)', borderRadius: 10, padding: '10px 12px' }
const btn: React.CSSProperties = { background: '#EDE7DE', border: '1px solid transparent', color: '#1C1A17', borderRadius: 8, padding: '8px 14px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }
const primary: React.CSSProperties = { background: ACCENT, color: '#fff', border: 'none', borderRadius: 8, padding: '9px 18px', fontSize: '13px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }

function Dot({ on }: { on: boolean }) {
  return <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, fontSize: '11.5px', fontWeight: 400, color: on ? '#1A6629' : '#B8B2A8' }}>
    <span style={{ width: 8, height: 8, borderRadius: 999, background: on ? '#1A6629' : '#E6E0D8' }} />{on ? 'Configuré' : 'Non configuré'}
  </span>
}

/** Un bloc pliable pour une intégration. `help` = explication ⓘ du paramètre
 *  (à la demande : plus de sous-titre explicatif sous le titre). */
/** Le bloc nommé par l'adresse (#/parametres/<onglet>/<bloc>) et qui la tient à jour. */
/** `seul` : la page ne montre qu'UN bloc (son sous-menu) — il est ouvert d'office et ne se replie pas. */
const AncreCtx = createContext<{ ancre: string; onAncre?: (a: string | null) => void; seul?: boolean }>({ ancre: '' })

function Section({ icon, title, status, children, defaultOpen, help }: {
  icon: string; title: string; status?: React.ReactNode; children: React.ReactNode; defaultOpen?: boolean; help?: React.ReactNode
}) {
  const { ancre, onAncre, seul } = useContext(AncreCtx)
  const id = ancreDe(title)
  const [openEtat, setOpenEtat] = useState(!!defaultOpen || (ancre !== '' && ancre === id))
  const open = seul || openEtat
  const [showHelp, setShowHelp] = useState(false)
  const boite = useRef<HTMLDivElement>(null)
  // Lien direct vers ce bloc : il s'ouvre et vient à l'écran.
  useEffect(() => {
    if (!ancre || ancre !== id) return
    setOpenEtat(true)
    const t = window.setTimeout(() => boite.current?.scrollIntoView({ block: 'start', behavior: 'smooth' }), 120)
    return () => window.clearTimeout(t)
  }, [ancre, id])
  const setOpen = (f: (v: boolean) => boolean) => {
    if (seul) return
    const n = f(open)
    setOpenEtat(n)
    if (n) onAncre?.(id); else if (ancre === id) onAncre?.(null)
  }
  return (
    <div ref={boite} id={'reglage-' + id} className="crm-section" style={{ background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, overflow: 'hidden', scrollMarginTop: 16 }}>
      <div role={seul ? undefined : 'button'} tabIndex={seul ? undefined : 0} title={seul ? undefined : `Lien direct : #/…/${id}`} onClick={() => setOpen((v) => !v)} onKeyDown={(e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); setOpen((v) => !v) } }}
        style={{ width: '100%', textAlign: 'left', cursor: seul ? 'default' : 'pointer', fontFamily: FONT, display: 'flex', alignItems: 'center', gap: 14, padding: '16px 20px' }}>
        <span style={{ fontSize: 20, flex: '0 0 auto' }}>{icon}</span>
        <span style={{ flex: 1, minWidth: 0 }}>
          <span style={{ display: 'flex', alignItems: 'center', gap: 9, flexWrap: 'wrap' }}>
            <span style={{ fontSize: '15.5px', fontWeight: 400, color: '#1C1A17' }}>{title}</span>
            {help && (
              <button onClick={(e) => { e.stopPropagation(); setShowHelp((v) => !v) }} title="À quoi sert ce réglage ?" aria-label="Aide"
                style={{ width: 18, height: 18, flex: '0 0 auto', borderRadius: '50%', border: '1px solid ' + (showHelp ? ACCENT : 'transparent'), background: showHelp ? ACCENT : '#EDE7DE', color: showHelp ? '#fff' : '#7A736A', cursor: 'pointer', fontSize: '11px', fontWeight: 400, fontStyle: 'italic', fontFamily: 'Georgia,serif', lineHeight: 1, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', padding: 0 }}>i</button>
            )}
            {status}
          </span>
        </span>
        {!seul && <span style={{ fontSize: 14, color: '#7A736A', flex: '0 0 auto', transform: open ? 'rotate(90deg)' : 'none', transition: 'transform .15s' }}>▸</span>}
      </div>
      {help && showHelp && <div style={{ padding: '0 20px 14px' }}><InfoNote>{help}</InfoNote></div>}
      {open && <div style={{ padding: '4px 20px 20px', borderTop: '1px solid rgba(34,34,34,.07)' }}>{children}</div>}
    </div>
  )
}

function Saved({ msg }: { msg: { ok: boolean; text: string } | null }) {
  if (!msg) return null
  return <div style={{ fontSize: '12.5px', fontWeight: 400, color: msg.ok ? '#1A6629' : '#9B2C2C' }}>{msg.ok ? '✓ ' : '⚠ '}{msg.text}</div>
}

/** Note explicative — icône ⓘ. Pour le contexte / la marche à suivre. */
function InfoNote({ children }: { children: React.ReactNode }) {
  return (
    <div style={{ display: 'flex', gap: 9, fontSize: '11.5px', color: '#7A736A', lineHeight: 1.5, background: '#FBF9F5', border: '1px solid rgba(34,34,34,.08)', borderRadius: 10, padding: '9px 12px' }}>
      <span style={{ flex: '0 0 auto', width: 16, height: 16, marginTop: 1, borderRadius: '50%', border: '1.5px solid #B8B2A8', color: '#7A736A', fontSize: 10, fontWeight: 400, fontStyle: 'italic', display: 'inline-flex', alignItems: 'center', justifyContent: 'center' }}>i</span>
      <span>{children}</span>
    </div>
  )
}

/** Valeur technique à copier (URL, jeton, redirection…) — icône code ⟨⟩. */
function CodeNote({ label, value, hint, href, action }: { label?: string; value?: string; hint?: React.ReactNode; href?: string; action?: string }) {
  const [copied, setCopied] = useState(false)
  const copy = async () => { if (!value) return; try { await navigator.clipboard.writeText(value); setCopied(true); setTimeout(() => setCopied(false), 1500) } catch { /* clipboard indisponible */ } }
  return (
    <div style={{ background: '#F6F2FA', border: '1px solid rgba(90,60,120,.16)', borderRadius: 10, padding: '9px 12px' }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: (label || hint) ? 6 : 0 }}>
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#6B4A8A" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round" style={{ flex: '0 0 auto' }}><path d="m18 16 4-4-4-4M6 8l-4 4 4 4M14.5 4l-5 16" /></svg>
        {label && <span style={{ fontSize: '11.5px', fontWeight: 400, color: '#5A3C78', letterSpacing: '.01em' }}>{label}</span>}
      </div>
      {hint && <div style={{ fontSize: '11.5px', color: '#7A7488', lineHeight: 1.5, marginBottom: 7 }}>{hint}</div>}
      {value && (
        <div style={{ display: 'flex', gap: 8, alignItems: 'stretch' }}>
          <code style={{ flex: 1, minWidth: 0, fontFamily: 'ui-monospace,Menlo,monospace', fontSize: '11px', color: '#4A4458', background: '#fff', border: '1px solid rgba(90,60,120,.18)', borderRadius: 8, padding: '7px 9px', wordBreak: 'break-all', display: 'flex', alignItems: 'center' }}>{value}</code>
          <button onClick={copy} style={{ flex: '0 0 auto', background: '#fff', border: '1px solid rgba(90,60,120,.28)', color: '#5A3C78', borderRadius: 8, padding: '0 12px', fontSize: '12px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }}>{copied ? '✓ Copié' : 'Copier'}</button>
        </div>
      )}
      {href && (
        <a href={href} target="_blank" rel="noreferrer" style={{ display: 'inline-flex', alignItems: 'center', gap: 7, marginTop: value ? 8 : 0, background: '#5A3C78', color: '#fff', borderRadius: 8, padding: '8px 16px', fontSize: '12.5px', fontWeight: 400, textDecoration: 'none' }}>🔓 {action || 'Ouvrir'}</a>
      )}
    </div>
  )
}

export default function SettingsHub({ settings, onSaved, rubrique: tab, sous = '', stageNames, candidates, user, isAdmin, onDocTemplatesChanged, onVoirLeads, ancre = '', onAncre, onOuvrirSuivi }: {
  /** Ouvre le Suivi franchisé du cockpit (nouvel onglet). */
  onOuvrirSuivi?: () => void
  settings: AiSettings; onSaved: (s: AiSettings) => void; rubrique: Rubrique; stageNames: string[]
  /** Le sous-menu choisi (sousDe, parametres.ts) : UN bloc par page (client, 6 nov. 2026 : « paramètre › sous-paramètre »). */
  sous?: string
  candidates?: ProspectLite[]; user?: string; isAdmin?: boolean; onDocTemplatesChanged?: () => void
  /** Ouvre l'onglet Leads (formulaires à valider, journal, import). */
  onVoirLeads?: () => void
  /** Ouvre Légal → Contrats → Conditions du contrat (elles y vivent désormais). */
  onConditions?: () => void
  /** Bloc nommé par l'adresse (ancreDe du titre) ; onAncre suit le bloc ouvert. */
  ancre?: string
  onAncre?: (a: string | null) => void
}) {
  return (
    <AncreCtx.Provider value={{ ancre, onAncre, seul: true }}>
    <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
      {/* Un onglet = une question. Documents : tout ce qui se met en page
          (modèles, papier, e-mails). Page franchise : ses contenus, photos et
          vidéos (l'espace candidat a été retiré, oct. 2026). */}
      {/* Une rubrique = un sujet (parametres.ts, client, 5 nov. 2026 : « quelque chose de logique et construit »). */}
      {tab === 'questionnaires' && <FormsBlock settings={settings} onSaved={onSaved} />}
      {tab === 'rendezvous' && (sous === 'lieux' ? <LocationsBlock settings={settings} onSaved={onSaved} /> : <SlotsBlock settings={settings} onSaved={onSaved} />)}
      {tab === 'campagnes' && <CampaignsBlock />}
      {tab === 'franchise' && (sous === 'photos' ? <SitePhotosBlock /> : sous === 'videos' ? <SiteVideosBlock /> : <LandingContentBlock settings={settings} onSaved={onSaved} />)}
      {tab === 'modeles' && <DocTemplatesTab settings={settings} stageNames={stageNames} candidates={candidates ?? []} user={user ?? ''} onChanged={onDocTemplatesChanged} />}
      {tab === 'miseenpage' && (sous === 'emails' ? <MailLayoutBlock settings={settings} onSaved={onSaved} /> : <DocLayoutBlock settings={settings} onSaved={onSaved} />)}
      {tab === 'email' && <EmailBlock settings={settings} onSaved={onSaved} />}
      {tab === 'sms' && <SmsBlock settings={settings} onSaved={onSaved} />}
      {/* Jetons Meta, adresse de rappel et destinataires des nouveaux leads : ouverts à tout compte connecté
          (décision client). Les leads eux-mêmes ont leur écran (Leads). */}
      {tab === 'meta' && (sous === 'publicites' ? <MetaAdsBlock /> : <MetaLeadsBlock settings={settings} onSaved={onSaved} onVoirLeads={onVoirLeads} />)}
      {tab === 'google' && <GoogleBlock settings={settings} onSaved={onSaved} />}
      {tab === 'signature' && <DocusignBlock settings={settings} onSaved={onSaved} />}
      {tab === 'ia' && <AiBlock settings={settings} onSaved={onSaved} />}
      {tab === 'donnees' && (sous === 'tfbuddy' ? <TfbuddyBlock /> : sous === 'scouting' ? <ScoutingBlock />
        : sous === 'suivi' ? (isAdmin ? <SuiviFranchiseBlock settings={settings} onSaved={onSaved} onOuvrir={onOuvrirSuivi} /> : <p style={{ fontSize: 13, color: '#7A736A', margin: 0 }}>Réservé à un administrateur.</p>) : <CockpitBlock />)}
      {tab === 'cles' && isAdmin && <ClesBlock />}
      {tab === 'contacts' && (sous === 'notifications' ? <NotificationsBlock settings={settings} /> : <ContactsBlock settings={settings} onSaved={onSaved} />)}
      {/* Parcours : ses deux blocs de règles (les étapes elles-mêmes vivent dans App). */}
      {tab === 'parcours' && (sous === 'arrivee' ? <ArriveeLeadBlock settings={settings} onSaved={onSaved} /> : <ClosureReasonsBlock settings={settings} onSaved={onSaved} />)}
      {/* Outil de reprise (une fois), pas un réglage : réservé à l'admin. */}
      {tab === 'outils' && isAdmin && <LienEmplacementsBlock />}
    </div>
    </AncreCtx.Provider>
  )
}

/* ---------------- Contenus de la landing : offre, chiffres, équipe ---------------- */
const LC_OFFER: LandingOfferItem[] = [
  { t: 'Production 100 % interne', b: 'Des produits premium et artisanaux, exclusifs, préparés et livrés par le franchiseur. Vous vendez, nous produisons.', tNl: '100 % interne productie', bNl: 'Premium en ambachtelijke producten, exclusief, bereid en geleverd door de franchisegever. U verkoopt, wij produceren.' },
  { t: 'Outil de gestion en temps réel', b: 'Franchise Buddy : pilotage financier quotidien, food-cost et planification, en un coup d’œil.', tNl: 'Beheertool in realtime', bNl: 'Franchise Buddy: dagelijkse financiële sturing, food-cost en planning, in één oogopslag.' },
  { t: 'Accompagnement de bout en bout', b: "Un interlocuteur dédié, du premier contact jusqu'au jour de l'ouverture — et au-delà.", tNl: 'Begeleiding van a tot z', bNl: 'Een vaste contactpersoon, van het eerste contact tot de opening — en daarna.' },
  { label: 'Financement facilité', labelNl: 'Vlotte financiering', t: "Démarrez dès 15 000 € d'apport", b: "Grâce à un système de prêts subordonnés accordés par le franchiseur, l'apport de départ peut descendre à 15 000 € — sous conditions, selon dossier (apport standard : 100 000 €).", tNl: 'Start vanaf 15.000 € inbreng', bNl: 'Dankzij een systeem van achtergestelde leningen van de franchisegever kan de startinbreng dalen tot 15.000 € — onder voorwaarden, afhankelijk van het dossier (standaardinbreng: 100.000 €).', accent: true },
  { t: 'Marketing commun', b: "Une marque forte et des campagnes nationales, avec l'opportunité de communiquer localement.", tNl: 'Gemeenschappelijke marketing', bNl: 'Een sterk merk en nationale campagnes, met de kans om lokaal te communiceren.' },
  { t: "Étude d'implantation experte", b: "Analyse d'emplacement par Geoconsulting, conforme à la loi Laruelle et au DIP.", tNl: 'Vestigingsstudie door experts', bNl: 'Locatieanalyse door Geoconsulting, conform de wet-Laruelle en het PID.' },
  { t: 'Contrat éthique et transparent', b: 'Conforme à la Fédération Belge et Européenne de la Franchise.', tNl: 'Ethisch en transparant contract', bNl: 'Conform de Belgische en Europese Franchisefederatie.' },
  { t: 'Suivi marketing par des agences de qualité', b: 'Un accompagnement marketing assuré par des agences partenaires reconnues, au service de votre boutique.', tNl: 'Marketingopvolging door kwaliteitsbureaus', bNl: 'Marketingbegeleiding door erkende partnerbureaus, ten dienste van uw winkel.' },
]
const LC_NUMBERS: LandingNumbers = {
  items: [
    { value: 5, suffix: ' %', label: 'de royalties', labelNl: "royalty's" },
    { value: 20000, suffix: ' €', label: "de droit d'entrée", labelNl: 'instapvergoeding' },
    { value: 9, suffix: ' ans', suffixNl: ' jaar', label: 'de durée de contrat', labelNl: 'contractduur' },
    { value: 15000, suffix: ' €', label: 'pour démarrer votre boutique*', labelNl: 'om uw winkel te starten*' },
  ],
  note: '*grâce à notre système de prêts subordonnés, sous conditions et selon dossier (apport standard : 100 000 €).',
  noteNl: '*dankzij ons systeem van achtergestelde leningen, onder voorwaarden en afhankelijk van het dossier (standaardinbreng: 100.000 €).',
}
const LC_TEAM: LandingTeamGroup[] = [
  { label: 'Notre équipe', labelNl: 'Ons team', members: [
    { avatar: 'SV', name: 'Sam Verheyden', role: 'Stratégie', roleNl: 'Strategie' },
    { avatar: 'PB', name: 'Pierre Boseret', role: 'Recrutement', roleNl: 'Rekrutering' },
    { avatar: 'LV', name: 'Loïc Verheyden', role: 'Opérations', roleNl: 'Operations' },
  ] },
  { label: 'Les consultants', labelNl: 'De consultants', members: [
    { avatar: 'S', name: 'Stephano', role: 'Formation', roleNl: 'Opleiding' },
    { avatar: 'JB', name: 'Jean-Luc Bourchant', role: 'Produit', roleNl: 'Product' },
    { avatar: 'net', name: 'Collectif Marketing', role: 'Réseaux sociaux', roleNl: 'Sociale media' },
  ] },
]
const lcHead: React.CSSProperties = { fontSize: '12.5px', fontWeight: 400, color: '#1C1A17', margin: '18px 0 10px', paddingTop: 14, borderTop: '1px solid rgba(34,34,34,.08)' }
const lcLabel: React.CSSProperties = { display: 'block', fontSize: '11px', letterSpacing: '.08em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400, marginBottom: 5 }
const lcHint: React.CSSProperties = { fontSize: '11.5px', color: '#7A736A', margin: '0 0 10px', lineHeight: 1.5 }
const lcRow: React.CSSProperties = { border: '1px solid rgba(34,34,34,.12)', borderRadius: 10, padding: 10, background: '#fff', display: 'flex', flexDirection: 'column', gap: 6 }
const lcMini: React.CSSProperties = { border: 'none', background: '#EDE7DE', borderRadius: 7, padding: '3px 9px', cursor: 'pointer', fontFamily: 'inherit', fontSize: '12px' }

function LandingContentBlock({ settings, onSaved }: { settings: AiSettings; onSaved: (s: AiSettings) => void }) {
  const [offer, setOffer] = useState<LandingOfferItem[]>(settings.landingOffer ?? LC_OFFER)
  const [nums, setNums] = useState<LandingNumbers>(settings.landingNumbers ?? LC_NUMBERS)
  const [team, setTeam] = useState<LandingTeamGroup[]>(settings.landingTeam ?? LC_TEAM)
  const [saving, setSaving] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  const configured = !!(settings.landingOffer || settings.landingNumbers || settings.landingTeam)
  const save = async () => {
    setSaving(true); setMsg(null)
    const r = await saveSettings({ landingOffer: offer, landingNumbers: nums, landingTeam: team })
    setSaving(false)
    if (r) { onSaved(r); setMsg({ ok: true, text: 'Contenus enregistrés — visibles sur la page franchise.' }) } else setMsg({ ok: false, text: "Échec de l'enregistrement." })
  }
  const move = <T,>(list: T[], i: number, dir: number): T[] => {
    const j = i + dir
    if (j < 0 || j >= list.length) return list
    const c = list.slice(); const tmp = c[i]; c[i] = c[j]; c[j] = tmp
    return c
  }
  const patchOffer = (i: number, p: Partial<LandingOfferItem>) => setOffer((l) => l.map((c, ci) => (ci === i ? { ...c, ...p } : c)))
  const patchNum = (i: number, p: Partial<LandingNumbers['items'][number]>) => setNums((n) => ({ ...n, items: n.items.map((it, ii) => (ii === i ? { ...it, ...p } : it)) }))
  const patchGroup = (gi: number, p: Partial<LandingTeamGroup>) => setTeam((t) => t.map((g, i) => (i === gi ? { ...g, ...p } : g)))
  const patchMember = (gi: number, mi: number, p: Partial<LandingTeamGroup['members'][number]>) =>
    setTeam((t) => t.map((g, i) => (i === gi ? { ...g, members: g.members.map((m, j) => (j === mi ? { ...m, ...p } : m)) } : g)))
  const [photoBusy, setPhotoBusy] = useState<string | null>(null)
  const memberPhoto = async (gi: number, mi: number, file: File | null) => {
    if (!file) return
    setPhotoBusy(`${gi}-${mi}`); setMsg(null)
    const r = await uploadLandingTeamPhoto(file)
    setPhotoBusy(null)
    if (r.url) { patchMember(gi, mi, { photo: r.url }); setMsg({ ok: true, text: 'Photo ajoutée — pensez à « Enregistrer les contenus ».' }) }
    else setMsg({ ok: false, text: r.error || 'Échec du téléversement.' })
  }
  return (
    <Section icon="🖋" title="Contenus de la landing (offre, chiffres, équipe)" status={<Dot on={configured} />}
      help={<>Ces trois sections de la <b>page franchise</b> se gèrent ici, en FR et NL — aucun code, aucune migration. « Rétablir » recharge le contenu d'origine du site (il faut ensuite <b>Enregistrer</b>). Vider une liste masque la section correspondante sur la page. La carte <b>mise en avant</b> (rubis, sur 2 colonnes) est celle cochée « accent » ; le <b>dernier</b> chiffre clé est affiché en rubis ; l'avatar est le texte du rond (2-3 lettres — « net » affiche l'icône réseau).</>}>

      <div style={lcHead}>Ce que nous offrons <span style={{ color: '#B8B2A8', fontWeight: 400 }}>{offer.length}/9</span></div>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
        {offer.map((c, i) => (
          <div key={i} style={lcRow}>
            <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
              <span style={{ fontSize: '11px', color: '#B8B2A8', width: 16, textAlign: 'right' }}>{i + 1}</span>
              <input style={{ ...input, flex: 1 }} value={c.t} onChange={(e) => patchOffer(i, { t: e.target.value })} placeholder="Titre (FR)" />
              <input style={{ ...input, flex: 1 }} value={c.tNl ?? ''} onChange={(e) => patchOffer(i, { tNl: e.target.value })} placeholder="Titel (NL)" />
              <label title="Grande carte rubis, étiquette au-dessus du titre" style={{ display: 'inline-flex', alignItems: 'center', gap: 5, fontSize: '11.5px', fontWeight: 400, cursor: 'pointer', whiteSpace: 'nowrap' }}>
                <input type="checkbox" checked={!!c.accent} onChange={(e) => patchOffer(i, { accent: e.target.checked })} style={{ width: 14, height: 14, accentColor: ACCENT }} />accent
              </label>
              <button style={lcMini} disabled={i === 0} onClick={() => setOffer((l) => move(l, i, -1))} aria-label="Monter">↑</button>
              <button style={lcMini} disabled={i === offer.length - 1} onClick={() => setOffer((l) => move(l, i, 1))} aria-label="Descendre">↓</button>
              <button style={{ ...lcMini, color: ACCENT }} onClick={() => setOffer((l) => l.filter((_, ci) => ci !== i))}>✕</button>
            </div>
            {c.accent && (
              <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 8 }}>
                <input style={input} value={c.label ?? ''} onChange={(e) => patchOffer(i, { label: e.target.value })} placeholder="Étiquette (FR) — ex. Financement facilité" />
                <input style={input} value={c.labelNl ?? ''} onChange={(e) => patchOffer(i, { labelNl: e.target.value })} placeholder="Etiket (NL)" />
              </div>
            )}
            <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 8 }}>
              <textarea style={{ ...input, minHeight: 44, resize: 'vertical' }} value={c.b} onChange={(e) => patchOffer(i, { b: e.target.value })} placeholder="Texte (FR)" />
              <textarea style={{ ...input, minHeight: 44, resize: 'vertical' }} value={c.bNl ?? ''} onChange={(e) => patchOffer(i, { bNl: e.target.value })} placeholder="Tekst (NL)" />
            </div>
          </div>
        ))}
      </div>
      <div style={{ display: 'flex', gap: 8, marginTop: 8 }}>
        <button style={btn} disabled={offer.length >= 9} onClick={() => setOffer((l) => [...l, { t: 'Nouvel atout', b: '' }])}>+ Ajouter une carte</button>
        <button style={btn} onClick={() => setOffer(LC_OFFER)}>Rétablir</button>
      </div>

      <div style={lcHead}>Chiffres clés <span style={{ color: '#B8B2A8', fontWeight: 400 }}>{nums.items.length}/6</span></div>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
        {nums.items.map((n, i) => (
          <div key={i} style={{ ...lcRow, flexDirection: 'row', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
            <input style={{ ...input, width: 90 }} type="number" value={Number.isFinite(n.value) ? n.value : 0} onChange={(e) => patchNum(i, { value: Number(e.target.value) })} placeholder="Valeur" />
            <input style={{ ...input, width: 70 }} value={n.suffix} onChange={(e) => patchNum(i, { suffix: e.target.value })} placeholder="Suffixe" />
            <input style={{ ...input, flex: 1, minWidth: 140 }} value={n.label} onChange={(e) => patchNum(i, { label: e.target.value })} placeholder="Libellé (FR)" />
            <input style={{ ...input, flex: 1, minWidth: 140 }} value={n.labelNl ?? ''} onChange={(e) => patchNum(i, { labelNl: e.target.value })} placeholder="Label (NL)" />
            <button style={lcMini} disabled={i === 0} onClick={() => setNums((v) => ({ ...v, items: move(v.items, i, -1) }))} aria-label="Monter">↑</button>
            <button style={lcMini} disabled={i === nums.items.length - 1} onClick={() => setNums((v) => ({ ...v, items: move(v.items, i, 1) }))} aria-label="Descendre">↓</button>
            <button style={{ ...lcMini, color: ACCENT }} onClick={() => setNums((v) => ({ ...v, items: v.items.filter((_, ii) => ii !== i) }))}>✕</button>
          </div>
        ))}
      </div>
      <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 8, marginTop: 8 }}>
        <input style={input} value={nums.note} onChange={(e) => setNums((v) => ({ ...v, note: e.target.value }))} placeholder="Note sous les chiffres (FR) — vide = masquée" />
        <input style={input} value={nums.noteNl ?? ''} onChange={(e) => setNums((v) => ({ ...v, noteNl: e.target.value }))} placeholder="Noot (NL)" />
      </div>
      <div style={{ display: 'flex', gap: 8, marginTop: 8 }}>
        <button style={btn} disabled={nums.items.length >= 6} onClick={() => setNums((v) => ({ ...v, items: [...v.items, { value: 0, suffix: '', label: 'Nouveau chiffre' }] }))}>+ Ajouter un chiffre</button>
        <button style={btn} onClick={() => setNums(LC_NUMBERS)}>Rétablir</button>
      </div>

      <div style={lcHead}>Notre équipe <span style={{ color: '#B8B2A8', fontWeight: 400 }}>{team.length} groupe{team.length > 1 ? 's' : ''}/3</span></div>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
        {team.map((g, gi) => (
          <div key={gi} style={{ ...lcRow, background: '#FBF9F5' }}>
            <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
              <input style={{ ...input, flex: 1, fontWeight: 400 }} value={g.label} onChange={(e) => patchGroup(gi, { label: e.target.value })} placeholder="Nom du groupe (FR)" />
              <input style={{ ...input, flex: 1 }} value={g.labelNl ?? ''} onChange={(e) => patchGroup(gi, { labelNl: e.target.value })} placeholder="Groepsnaam (NL)" />
              <button style={lcMini} disabled={gi === 0} onClick={() => setTeam((t) => move(t, gi, -1))} aria-label="Monter">↑</button>
              <button style={lcMini} disabled={gi === team.length - 1} onClick={() => setTeam((t) => move(t, gi, 1))} aria-label="Descendre">↓</button>
              <button style={{ ...lcMini, color: ACCENT }} onClick={() => setTeam((t) => t.filter((_, i) => i !== gi))}>✕ groupe</button>
            </div>
            {g.members.map((m, mi) => (
              <div key={mi} style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
                <span style={{ width: 34, height: 34, borderRadius: '50%', overflow: 'hidden', flex: '0 0 auto', background: '#EFE1D2', color: ACCENT, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: '12px', fontWeight: 400, border: '1px solid rgba(34,34,34,.12)' }}>
                  {m.photo ? <img src={m.photo} alt="" style={{ width: '100%', height: '100%', objectFit: 'cover' }} /> : (m.avatar || '·')}
                </span>
                <label style={{ ...lcMini, cursor: 'pointer', opacity: photoBusy === `${gi}-${mi}` ? 0.5 : 1 }} title="Téléverser une photo (jpg/png/webp) — affichée en rond sur la page">
                  {photoBusy === `${gi}-${mi}` ? '…' : '📷'}
                  <input type="file" accept="image/jpeg,image/png,image/webp" disabled={photoBusy !== null} style={{ display: 'none' }}
                    onChange={(e) => { memberPhoto(gi, mi, e.target.files?.[0] ?? null); e.target.value = '' }} />
                </label>
                {m.photo ? (
                  <button style={{ ...lcMini, color: ACCENT }} title="Retirer la photo (retour aux initiales)" onClick={() => patchMember(gi, mi, { photo: '' })}>✕📷</button>
                ) : null}
                <input style={{ ...input, width: 70 }} value={m.avatar} onChange={(e) => patchMember(gi, mi, { avatar: e.target.value })} placeholder="Avatar" title="2-3 lettres affichées dans le rond quand il n'y a pas de photo (« net » = icône réseau)" />
                <input style={{ ...input, flex: 1, minWidth: 130 }} value={m.name} onChange={(e) => patchMember(gi, mi, { name: e.target.value })} placeholder="Nom" />
                <input style={{ ...input, flex: 1, minWidth: 120 }} value={m.role} onChange={(e) => patchMember(gi, mi, { role: e.target.value })} placeholder="Spécialité (FR)" />
                <input style={{ ...input, flex: 1, minWidth: 120 }} value={m.roleNl ?? ''} onChange={(e) => patchMember(gi, mi, { roleNl: e.target.value })} placeholder="Specialiteit (NL)" />
                <button style={lcMini} disabled={mi === 0} onClick={() => patchGroup(gi, { members: move(g.members, mi, -1) })} aria-label="Monter">↑</button>
                <button style={lcMini} disabled={mi === g.members.length - 1} onClick={() => patchGroup(gi, { members: move(g.members, mi, 1) })} aria-label="Descendre">↓</button>
                <button style={{ ...lcMini, color: ACCENT }} onClick={() => patchGroup(gi, { members: g.members.filter((_, j) => j !== mi) })}>✕</button>
              </div>
            ))}
            <button style={{ ...btn, alignSelf: 'flex-start' }} disabled={g.members.length >= 6} onClick={() => patchGroup(gi, { members: [...g.members, { avatar: '', name: '', role: '' }] })}>+ Ajouter un membre</button>
          </div>
        ))}
      </div>
      <div style={{ display: 'flex', gap: 8, marginTop: 8 }}>
        <button style={btn} disabled={team.length >= 3} onClick={() => setTeam((t) => [...t, { label: 'Nouveau groupe', members: [] }])}>+ Ajouter un groupe</button>
        <button style={btn} onClick={() => setTeam(LC_TEAM)}>Rétablir</button>
      </div>

      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, marginTop: 16, paddingTop: 12, borderTop: '1px solid rgba(34,34,34,.08)' }}>
        <Saved msg={msg} />
        <button style={{ ...primary, opacity: saving ? 0.6 : 1 }} disabled={saving} onClick={save}>{saving ? '…' : 'Enregistrer les contenus'}</button>
      </div>
    </Section>
  )
}

/* ---------------- Campagnes marketing (crm_campaigns) : entité complète ---------------- */
/** `_note` : le retour du dernier enregistrement de CETTE ligne (leads rattachés,
 *  ID Facebook refusé…), affiché sous elle ; `reprendre` : la campagne qui
 *  détient déjà l'ID et peut être reprise ici (bouton « Reprendre ses leads ici »). */
type CampRow = Campaign & { _new?: boolean; _note?: { ok: boolean; text: string; reprendre?: CampaignConflict } }

/** Une liste de noms lisible : les huit premiers, puis le compte. */
const nomsLisibles = (n: string[]) => (n.length <= 8 ? n.join(', ') : `${n.slice(0, 8).join(', ')} et ${n.length - 8} autre${n.length - 8 > 1 ? 's' : ''}`)
/** Ce que l'enregistrement d'une campagne a fait de ses leads déjà reçus — chacun nommé. */
function bilanCampagne(res: CampaignSave, repriseDe?: string): string {
  const t: string[] = []
  const r = res.repris, a = res.rattaches.length, l = res.laisses.length
  if (repriseDe && res.absorbed) t.push(`« ${repriseDe} » reprise ici${r > 0 ? ` avec ${r} lead${r > 1 ? 's' : ''}` : ''}, puis retirée.`)
  if (a > 0) t.push(`${a} lead${a > 1 ? 's' : ''} déjà reçu${a > 1 ? 's' : ''} rattaché${a > 1 ? 's' : ''} à ${res.rattacheA} : ${nomsLisibles(res.rattaches)}.`)
  if (l > 0) t.push(`Reste${l > 1 ? 'nt' : ''} « En attente » — sa réponse ou sa ville désigne un autre lieu, à trancher : ${nomsLisibles(res.laisses)}.`)
  return t.join(' ')
}
/**
 * App relit /state (et les campagnes) quand l'onglet reprend le focus : même
 * relecture, tout de suite. Rattacher, reprendre ou détacher des leads fait
 * avancer state_rev côté serveur ; sans elle, les leads rattachés
 * n'apparaissaient sous leur emplacement (Parcours, carte) qu'au cycle suivant
 * (60 s), et la sauvegarde suivante de CET onglet prenait un 409 « un autre
 * consultant… » causé par lui-même. Relire, pas adopter la révision : l'état
 * en mémoire porte encore `oppId: null` et le réécrirait.
 */
const relireEtat = () => window.dispatchEvent(new Event('focus'))

/**
 * Arrivée d'un lead (client, 11 nov. 2026 : « retire l'envoi par mail automatique des candidats », « retire aussi la
 * relance » ; maquette validée). Plus rien ne part tout seul au candidat : le lead attend dans ✦ Nouveaux et son
 * premier e-mail part de l'envoi groupé, aperçu d'abord. L'ancienne relance « Leads sans réponse » est retirée.
 */
function ArriveeLeadBlock({ settings, onSaved }: { settings: AiSettings; onSaved: (s: AiSettings) => void }) {
  const [auto, setAuto] = useState(!!settings.leadAccuseAuto)
  const [sms, setSms] = useState(settings.smsPremierAuto !== false)
  const [saving, setSaving] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  const ecrire = async (p: { leadAccuseAuto?: boolean; smsPremierAuto?: boolean }) => {
    setSaving(true); setMsg(null)
    const r = await saveSettings(p)
    setSaving(false)
    if (!r) { setMsg({ ok: false, text: "Échec de l'enregistrement." }); return false }
    onSaved(r); return true
  }
  const Inter = ({ on, actif = true, onClick, titre }: { on: boolean; actif?: boolean; onClick: () => void; titre: string }) => (
    <button type="button" role="switch" aria-checked={on} aria-label={titre} disabled={!actif || saving} onClick={onClick}
      style={{ width: 46, height: 27, borderRadius: 14, border: 'none', background: on ? ACCENT : '#EDE7DE', position: 'relative', cursor: actif ? 'pointer' : 'default', flex: '0 0 auto', opacity: actif ? 1 : 0.5, padding: 0 }}>
      <span style={{ position: 'absolute', top: 3, left: on ? 22 : 3, width: 21, height: 21, borderRadius: '50%', background: '#fff', boxShadow: '0 1px 2px rgba(0,0,0,.2)', transition: 'left .15s' }} />
    </button>
  )
  const ligne = (titre: string, sous: string, inter: React.ReactNode, etat: boolean, tip: string) => (
    <div style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '12px 0', borderBottom: '1px solid rgba(34,34,34,.06)' }} title={tip}>
      {inter}
      <div style={{ flex: 1, minWidth: 0 }}><div style={{ fontSize: 13.5, color: '#1C1A17' }}>{titre}</div><div style={{ fontSize: 12, color: '#7A736A' }}>{sous}</div></div>
      <span style={{ width: 64, flex: '0 0 auto', textAlign: 'center', borderRadius: 6, padding: '3px 0', fontSize: 11, background: etat ? '#E7F1E8' : '#EDE7DE', color: etat ? '#3F7A52' : '#5C5852' }}>{etat ? 'actif' : 'éteint'}</span>
    </div>
  )
  return (
    <Section icon="✦" title="Arrivée d'un lead" status={<Dot on={!auto} />}
      help={<>Quand un lead arrive (page franchise, Facebook, Instagram), rien ne part tout seul : il attend dans <b>✦ Nouveaux</b>,
        et son premier e-mail part de « Envoyer aux N — aperçu d'abord ». Ce qui part encore au candidat : l'e-mail d'étape validé
        sur sa fiche, l'envoi groupé du premier e-mail, les messages écrits à la main, les rendez-vous confirmés. La relance
        « Leads sans réponse » (J+7, clôture J+14) a été retirée.</>}>
      {ligne('E-mail « Dossier reçu » envoyé tout seul', auto ? 'Il part à l’arrivée du lead' : 'Éteint — le lead attend dans ✦ Nouveaux',
        <Inter on={auto} titre="E-mail envoyé tout seul" onClick={async () => { const v = !auto; if (await ecrire({ leadAccuseAuto: v })) { setAuto(v); setMsg({ ok: true, text: v ? 'L’e-mail repart tout seul à l’arrivée d’un lead.' : 'Plus aucun e-mail ne part tout seul.' }) } }} />,
        auto, "L'accusé de la 1re étape, à l'arrivée d'un NOUVEAU lead (jamais sur un import silencieux)")}
      {ligne('SMS « je viens de vous envoyer un e-mail » tout seul', auto ? 'Suit l’e-mail, de 8 h à 21 h' : 'Éteint avec l’e-mail',
        <Inter on={auto && sms} actif={auto} titre="SMS envoyé tout seul" onClick={async () => { const v = !sms; if (await ecrire({ smsPremierAuto: v })) setSms(v) }} />,
        auto && sms, "Le SMS ne suit qu'un e-mail parti : éteint quand l'e-mail l'est")}
      <div style={{ marginTop: 12 }}><Saved msg={msg} /></div>
    </Section>
  )
}

/* ---------------- Motifs d'arrêt du parcours candidat (liste paramétrable) ---------------- */
function ClosureReasonsBlock({ settings, onSaved }: { settings: AiSettings; onSaved: (s: AiSettings) => void }) {
  const [rows, setRows] = useState<string[]>(settings.closureReasons?.length ? settings.closureReasons : CLOSURE_REASONS)
  const [saving, setSaving] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  const patch = (i: number, v: string) => setRows((l) => l.map((r, ri) => (ri === i ? v : r)))
  const save = async () => {
    setSaving(true); setMsg(null)
    const clean = rows.map((r) => r.trim()).filter((r, i, a) => r !== '' && a.indexOf(r) === i)
    const r = await saveSettings({ closureReasons: clean })
    setSaving(false)
    if (r) { onSaved(r); setRows(r.closureReasons?.length ? r.closureReasons : CLOSURE_REASONS); setMsg({ ok: true, text: "Motifs enregistrés — repris dans la modale « Arrêter le parcours »." }) }
    else setMsg({ ok: false, text: "Échec de l'enregistrement." })
  }
  return (
    <Section icon="🛑" title="Motifs d'arrêt du parcours" status={<Dot on={rows.length > 0} />}
      help={<>Ces motifs alimentent la <b>liste déroulante</b> de la modale « Arrêter le parcours candidat » (fiche candidat). Ajoutez, modifiez ou retirez des motifs : ils sont repris tels quels dans la fiche, les rapports imprimés et l'Analyse (motifs d'abandon). Sans personnalisation, la liste par défaut de L'Atelier By s'applique.</>}>
      {rows.length === 0 && <p style={lcHint}>Aucun motif.</p>}
      <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
        {rows.map((r, i) => (
          <div key={i} style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
            <input style={{ ...input, flex: 1 }} value={r} onChange={(e) => patch(i, e.target.value)} placeholder="Motif d'arrêt — ex. Financement refusé" />
            <button style={{ ...btn, color: ACCENT }} onClick={() => setRows((l) => l.filter((_, ri) => ri !== i))} title="Retirer ce motif">✕</button>
          </div>
        ))}
      </div>
      <div style={{ display: 'flex', gap: 8, marginTop: 8 }}>
        <button style={btn} disabled={rows.length >= 40} onClick={() => setRows((l) => [...l, ''])}>+ Ajouter un motif</button>
        <button style={btn} onClick={() => setRows([...CLOSURE_REASONS])}>Réinitialiser par défaut</button>
      </div>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, marginTop: 16, paddingTop: 12, borderTop: '1px solid rgba(34,34,34,.08)' }}>
        <Saved msg={msg} />
        <button style={{ ...primary, opacity: saving ? 0.6 : 1 }} disabled={saving} onClick={save}>{saving ? '…' : 'Enregistrer les motifs'}</button>
      </div>
    </Section>
  )
}

/**
 * Modèles par priorité — le geste commercial attaché à A, B, C et D : délai du
 * rappel interne, document joint et e-mail proposé au candidat. Un objet vide
 * = pas d'e-mail pour cette priorité (cas de A et B, qui se traitent au
 * téléphone). L'envoi reste manuel : le consultant relit avant d'expédier.
 */
function CampaignsBlock() {
  const [rows, setRows] = useState<CampRow[]>([])
  const [loaded, setLoaded] = useState(false)
  // Emplacements actifs : la « localisation unique » de chaque campagne.
  const [opps, setOpps] = useState<{ id: number; label: string }[]>([])
  const [oppsLus, setOppsLus] = useState(false)
  useEffect(() => { getOpportunities().then((l) => { setOpps(l.filter((o) => !o.archived).map((o) => ({ id: o.id, label: (o.spot || '').trim() ? `${o.city} — ${o.spot}` : o.city }))); setOppsLus(true) }) }, [])
  const [saving, setSaving] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  // ID Facebook tel que lu du serveur : on ne le renvoie que s'il a été modifié
  // (clé absente = conservé). Le premier lead d'une campagne le remplit tout
  // seul, peut-être pendant que cet écran est ouvert : l'enregistrer ne doit
  // pas l'effacer.
  const metaLu = useRef(new Map<number, string>())
  const retenirMeta = (l: Campaign[]) => { for (const c of l) metaLu.current.set(c.id, c.metaCampaignId ?? '') }
  useEffect(() => { listCampaigns().then((l) => { retenirMeta(l); setRows(l); setLoaded(true) }) }, [])
  // Toute modification efface le retour du dernier enregistrement de la ligne.
  const patch = (i: number, p: Partial<CampRow>) => setRows((l) => l.map((c, ci) => (ci === i ? { ...c, ...p, _note: undefined } : c)))
  const addRow = () => setRows((l) => [...l, { id: 0, _new: true, name: '', ctype: '', platform: '', startDate: '', endDate: '', spend: 0, emplacementIds: [], metaCampaignId: '' }])
  const removeRow = async (i: number) => {
    const row = rows[i]
    if (row.id && !row._new) {
      // Ses leads restent dans le CRM, sans campagne : ils ne rejoindraient
      // plus jamais son emplacement. Pour réunir deux campagnes du même ID,
      // « Reprendre ses leads ici » sur celle qu'on garde.
      if ((metaLu.current.get(row.id) ?? '') !== '' && !window.confirm(`Supprimer « ${row.name} » ? Ses leads Facebook restent dans le CRM mais ne sont plus rattachés à aucune campagne — ni à son emplacement, ni au coût par lead.\n\nPour la réunir à une autre campagne, saisissez plutôt son ID Facebook sur celle que vous gardez : « Reprendre ses leads ici ».`)) return
      const ok = await deleteCampaign(row.id); if (!ok) { setMsg({ ok: false, text: "Suppression impossible." }); return }
      relireEtat()
    }
    setRows((l) => l.filter((_, ci) => ci !== i))
  }
  const total = rows.reduce((s, c) => s + (Number.isFinite(c.spend) ? c.spend : 0), 0)
  const eurTot = total.toLocaleString('fr-BE', { style: 'currency', currency: 'EUR', maximumFractionDigits: 0 })
  /** Enregistre une ligne. L'ID Facebook ne part que s'il a changé (ou pour une
   *  reprise, qui porte sur lui). */
  const enregistrer = (c: CampRow, absorbCampaignId?: number) => {
    const meta = (c.metaCampaignId ?? '').replace(/\s+/g, '')
    const metaChange = c._new || absorbCampaignId != null || meta !== (metaLu.current.get(c.id) ?? '')
    return saveCampaign(c._new ? null : c.id, { name: c.name, ctype: c.ctype, platform: c.platform, startDate: c.startDate, endDate: c.endDate, spend: c.spend, emplacementIds: c.emplacementIds ?? (c.emplacementId != null ? [c.emplacementId] : []), ...(metaChange ? { metaCampaignId: meta } : {}), ...(absorbCampaignId != null ? { absorbCampaignId } : {}) })
  }
  /** La ligne après son enregistrement : le bilan des leads en cas de succès ;
   *  sinon telle qu'on l'a saisie (rien ne se perd), avec la raison. */
  const apres = (c: CampRow, res: CampaignSave, repriseDe?: string): CampRow => {
    if (res.campaign) {
      retenirMeta([res.campaign])
      const t = bilanCampagne(res, repriseDe)
      return t ? { ...res.campaign, _note: { ok: true, text: t } } : res.campaign
    }
    return { ...c, _note: { ok: false, text: res.message || "Cette campagne n'a pas pu être enregistrée.", reprendre: res.conflict?.absorbable ? res.conflict : undefined } }
  }
  const touche = (res: CampaignSave) => res.rattaches.length > 0 || res.absorbed != null
  const save = async () => {
    setSaving(true); setMsg(null)
    const toSave = rows.filter((c) => c.name.trim() !== '')
    let ok = true, etat = false
    const saved: CampRow[] = []
    for (const c of toSave) {
      const res = await enregistrer(c)
      if (!res.campaign) ok = false
      if (touche(res)) etat = true
      saved.push(apres(c, res))
    }
    setSaving(false)
    setRows(saved)
    if (etat) relireEtat()
    setMsg(ok ? { ok: true, text: 'Campagnes enregistrées — reprises dans la page Analyse.' } : { ok: false, text: "Certaines campagnes n'ont pas pu être enregistrées — voir la ligne concernée." })
  }
  /** « Reprendre ses leads ici » : l'ID Facebook est déjà celui d'une campagne
   *  sans coût ni magasin (créée par son premier lead) — ses leads passent sur
   *  cette ligne, l'autre est retirée de la liste. */
  const reprendre = async (i: number) => {
    const c = rows[i]
    const k = c._note?.reprendre
    if (!k) return
    setSaving(true); setMsg(null)
    const res = await enregistrer(c, k.id)
    setSaving(false)
    setRows((l) => l.map((r, ri) => (ri === i ? apres(r, res, k.name) : r)).filter((r) => !(res.absorbed != null && r.id === res.absorbed)))
    if (touche(res)) relireEtat()
  }
  /** Où vont les leads d'une campagne Facebook : la même règle que le serveur
   *  (emplacements actifs seulement). Un seul = certain ; plusieurs = c'est le
   *  lead qui tranche ; aucun = « En attente ». */
  const destination = (c: CampRow): { text: string; bg: string; fg: string; title: string } => {
    const actifs = (c.emplacementIds ?? (c.emplacementId != null ? [c.emplacementId] : [])).filter((id) => opps.some((o) => o.id === id))
    if (actifs.length === 1) {
      const lieu = opps.find((o) => o.id === actifs[0])?.label ?? ''
      return { text: `→ ${lieu}`, bg: '#E7F2EA', fg: '#1A6629', title: `Les leads de cette campagne rejoignent ${lieu}. Ceux déjà reçus « En attente » le rejoignent à l'enregistrement qui relie ce magasin — sauf si leur réponse (ou leur ville) désigne un autre lieu : ils sont alors nommés, à trancher.` }
    }
    if (actifs.length === 0) return { text: 'aucun magasin : leads « En attente »', bg: '#FBF1E2', fg: '#8F5A12', title: "Ajoutez un magasin à la campagne : ses leads le rejoindront, ceux déjà reçus aussi — sauf si leur réponse (ou leur ville) désigne un autre lieu." }
    return { text: `${actifs.length} magasins : la réponse ou la ville tranche`, bg: '#EDE7DE', fg: '#5C5852', title: 'Plusieurs magasins : un lead ne rejoint un emplacement que si sa réponse (ou sa ville) en désigne un seul.' }
  }
  return (
    <Section icon="🎯" title="Campagnes" status={<Dot on={rows.length > 0} />}
      help={<>Chaque ligne est une <b>campagne marketing</b> à part entière : <b>nom</b>, <b>type</b> (acquisition, notoriété, retargeting…), <b>plateforme/source</b> (Facebook, Google, Instagram, référence, site web, événement…), <b>dates</b> de début et de fin et <b>coût publicitaire</b>. À l'encodage d'un candidat (« + Nouveau candidat » dans le Parcours), vous pouvez le <b>rattacher à une campagne</b>. La page <b>Analyse</b> en tire les <b>leads par campagne</b>, le <b>coût par lead</b>, le <b>taux de conversion</b>, le <b>total des coûts de recrutement</b> et la répartition du coût <b>par magasin</b> (à parts égales entre les magasins de la campagne). C'est la seule liste de campagnes : l'ancienne liste « Publicité » y a été reprise.</>}>
      {!loaded && <p style={lcHint}>Chargement…</p>}
      {loaded && rows.length === 0 && <p style={lcHint}>Aucune campagne.</p>}
      <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
        {rows.map((c, i) => (
          <div key={c.id || 'new' + i} style={lcRow}>
            <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
              <input style={{ ...input, flex: 2, minWidth: 150 }} value={c.name} onChange={(e) => patch(i, { name: e.target.value })} placeholder="Nom de la campagne — ex. Lancement Namur" />
              <select style={{ ...input, width: 150 }} value={c.ctype} onChange={(e) => patch(i, { ctype: e.target.value })}>
                <option value="">Type…</option>
                {[...CAMPAIGN_TYPES, ...(c.ctype && !CAMPAIGN_TYPES.includes(c.ctype) ? [c.ctype] : [])].map((t) => <option key={t} value={t}>{t}</option>)}
              </select>
              <select style={{ ...input, width: 150 }} value={c.platform} onChange={(e) => patch(i, { platform: e.target.value })}>
                <option value="">Plateforme…</option>
                {[...CAMPAIGN_PLATFORMS, ...(c.platform && !CAMPAIGN_PLATFORMS.includes(c.platform) ? [c.platform] : [])].map((p) => <option key={p} value={p}>{p}</option>)}
              </select>
              <button style={{ ...lcMini, color: ACCENT }} onClick={() => removeRow(i)} title="Supprimer la campagne">✕</button>
            </div>
            <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
              <label style={{ fontSize: '11px', color: '#7A736A', fontWeight: 400 }}>Du</label>
              <input style={{ ...input, width: 150 }} type="date" value={c.startDate || ''} onChange={(e) => patch(i, { startDate: e.target.value })} />
              <label style={{ fontSize: '11px', color: '#7A736A', fontWeight: 400 }}>au</label>
              <input style={{ ...input, width: 150 }} type="date" value={c.endDate || ''} onChange={(e) => patch(i, { endDate: e.target.value })} />
              <label style={{ fontSize: '11px', color: '#7A736A', fontWeight: 400, marginLeft: 6 }}>Coût pub.</label>
              <input style={{ ...input, width: 110 }} type="number" min={0} step={50} value={Number.isFinite(c.spend) ? c.spend : 0} onChange={(e) => patch(i, { spend: Math.max(0, Number(e.target.value) || 0) })} />
              <span style={{ fontSize: '12px', color: '#7A736A' }}>€</span>
              <label style={{ fontSize: '11px', color: '#7A736A', fontWeight: 400, marginLeft: 6 }} title="Les magasins concernés par la campagne — base de l'analyse de localisation">Magasins</label>
              {(c.emplacementIds ?? (c.emplacementId != null ? [c.emplacementId] : [])).map((eid) => (
                <span key={eid} style={{ display: 'inline-flex', alignItems: 'center', gap: 6, fontSize: '11.5px', fontWeight: 400, background: '#F9EEF0', color: ACCENT, border: '1px solid rgba(141,29,44,.18)', borderRadius: 8, padding: '4px 6px 4px 11px' }}>
                  {opps.find((o) => o.id === eid)?.label ?? '#' + eid}
                  <button onClick={() => patch(i, { emplacementIds: (c.emplacementIds ?? []).filter((x) => x !== eid) })} aria-label="Retirer"
                    style={{ border: 'none', background: 'none', color: ACCENT, cursor: 'pointer', fontSize: 13, lineHeight: 1, padding: 0 }}>×</button>
                </span>
              ))}
              <select style={{ ...input, width: 180 }} value="" onChange={(e) => {
                const id = Number(e.target.value); if (!id) return
                const cur = c.emplacementIds ?? (c.emplacementId != null ? [c.emplacementId] : [])
                if (!cur.includes(id)) patch(i, { emplacementIds: [...cur, id] })
              }}>
                <option value="">+ Ajouter un magasin…</option>
                {opps.filter((o) => !(c.emplacementIds ?? []).includes(o.id)).map((o) => <option key={o.id} value={o.id}>{o.label}</option>)}
              </select>
            </div>
            {/* Campagne Facebook / Instagram : son ID relie ses leads à CETTE
                campagne, donc à son emplacement. */}
            <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
              <label style={{ fontSize: '11px', color: '#7A736A', fontWeight: 400 }} title="Ads Manager → colonne « ID de la campagne ». Rempli tout seul par le premier lead reçu.">ID campagne Facebook</label>
              <input style={{ ...input, width: 210, fontVariantNumeric: 'tabular-nums' }} inputMode="numeric" value={c.metaCampaignId ?? ''}
                onChange={(e) => patch(i, { metaCampaignId: e.target.value })} placeholder="ex. 120210000000000000" />
              {/* Destination des leads dans SA colonne de largeur fixe (règle d'interface). */}
              <span style={{ flex: '0 0 auto', width: 330, display: 'flex' }}>
                {(c.metaCampaignId ?? '').trim() !== '' && oppsLus && (() => {
                  const d = destination(c)
                  return <span title={d.title} style={{ fontSize: '11.5px', fontWeight: 400, background: d.bg, color: d.fg, borderRadius: 8, padding: '4px 11px', lineHeight: 1.35 }}>{d.text}</span>
                })()}
              </span>
            </div>
            {c._note && (
              <div style={{ display: 'flex', gap: 10, alignItems: 'baseline', flexWrap: 'wrap', fontSize: '12px', fontWeight: 400, color: c._note.ok ? '#1A6629' : '#9B2C2C' }}>
                <span style={{ flex: '1 1 320px' }}>{c._note.ok ? '✓ ' : '⚠ '}{c._note.text}</span>
                {c._note.reprendre && (
                  <button style={{ ...lcMini, color: ACCENT, flex: '0 0 auto' }} disabled={saving} onClick={() => reprendre(i)}
                    title={`Les ${c._note.reprendre.leads} lead(s) de « ${c._note.reprendre.name} » passent sur cette campagne (et rejoignent son magasin s'il est seul), puis « ${c._note.reprendre.name} » est retirée.`}>
                    Reprendre ses leads ici
                  </button>
                )}
              </div>
            )}
          </div>
        ))}
      </div>
      <div style={{ display: 'flex', gap: 8, marginTop: 8, alignItems: 'center' }}>
        <button style={btn} disabled={rows.length >= 60} onClick={addRow}>+ Ajouter une campagne</button>
        {rows.length > 0 && <span style={{ fontSize: '12px', color: '#7A736A' }}>Budget total : <b style={{ color: '#1C1A17' }}>{eurTot}</b></span>}
      </div>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, marginTop: 16, paddingTop: 12, borderTop: '1px solid rgba(34,34,34,.08)' }}>
        <Saved msg={msg} />
        <button style={{ ...primary, opacity: saving ? 0.6 : 1 }} disabled={saving} onClick={save}>{saving ? '…' : 'Enregistrer les campagnes'}</button>
      </div>
    </Section>
  )
}

/* ---------------- Carrousel photos de la page franchise ---------------- */
function SitePhotosBlock() {
  const [ready, setReady] = useState(true)
  const [rows, setRows] = useState<SitePhoto[]>([])
  const [busy, setBusy] = useState<number | null>(null)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  const load = () => listSitePhotos().then((d) => { setReady(d.ready); setRows(d.photos) })
  useEffect(() => { load() }, [])
  const patch = (id: number, p: Partial<SitePhoto>) => setRows((l) => l.map((r) => (r.id === id ? { ...r, ...p } : r)))
  const save = async (r: SitePhoto) => {
    setBusy(r.id); setMsg(null)
    const ok = await saveSitePhoto(r.id, r)
    setBusy(null)
    setMsg(ok != null ? { ok: true, text: 'Diapositive enregistrée — visible sur le site.' } : { ok: false, text: "Échec de l'enregistrement." })
  }
  const move = async (i: number, dir: number) => {
    const j = i + dir
    if (j < 0 || j >= rows.length) return
    const a = { ...rows[i], position: j }, b = { ...rows[j], position: i }
    setRows((l) => { const c = l.slice(); c[i] = b; c[j] = a; return c })
    await Promise.all([saveSitePhoto(a.id, a), saveSitePhoto(b.id, b)])
  }
  const add = async () => {
    const id = await saveSitePhoto(null, { position: rows.length, titleFr: 'Nouvelle photo', active: true, src: 'img/croissant.png', tint: '#F6E7D6', imgW: '54%' })
    if (id != null) load()
  }
  const remove = async (r: SitePhoto) => {
    if (!window.confirm(`Supprimer « ${r.titleFr} » du carrousel ?`)) return
    await deleteSitePhoto(r.id); load()
  }
  const upload = async (r: SitePhoto, f: File | null) => {
    if (!f) return
    setBusy(r.id)
    const src = await uploadSitePhotoImage(r.id, f)
    setBusy(null)
    if (src) { patch(r.id, { src, imgW: null }); setMsg({ ok: true, text: 'Photo téléversée — plein cadre sur le site.' }) }
    else setMsg({ ok: false, text: 'Échec du téléversement.' })
  }
  const thumb = (src: string) => (/^(https?:)?\//.test(src) ? src : '/franchise-landing/' + src)
  return (
    <Section icon="🖼" title="Carrousel photos (page franchise)" status={<Dot on={ready && rows.some((r) => r.active)} />}
      help={<>Chaque ligne est une diapositive du carrousel de la page franchise, stockée en base (<code>crm_fl_photos</code>) — rien n'est codé en dur. <b>Téléversez une photo</b> pour un plein cadre, ou gardez un visuel détouré (src <code>img/…</code> + fond + largeur). Décochez pour retirer du site sans supprimer ; les flèches changent l'ordre d'affichage.</>}>
      {!ready && (
        <div style={{ marginTop: 10, background: '#F9EEF0', border: '1px solid rgba(141,29,44,.16)', borderRadius: 10, padding: '10px 12px', fontSize: '12.5px', lineHeight: 1.5, color: '#5C5852' }}>
          <b style={{ color: ACCENT }}>Migration à passer.</b> Importez <code>app/db/landing-photos.sql</code> dans phpMyAdmin pour activer la gestion du carrousel.
        </div>
      )}
      <div style={{ display: 'flex', flexDirection: 'column', gap: 12, marginTop: 12 }}>
        {rows.map((r, i) => (
          <div key={r.id} style={{ border: '1px solid rgba(34,34,34,.12)', borderRadius: 12, padding: 12, background: '#fff', opacity: r.active ? 1 : 0.55 }}>
            <div style={{ display: 'flex', gap: 12, alignItems: 'flex-start' }}>
              <div style={{ width: 86, flex: '0 0 auto' }}>
                <div style={{ width: 86, height: 64, borderRadius: 8, background: r.tint || '#F1E3D0', display: 'flex', alignItems: 'center', justifyContent: 'center', overflow: 'hidden', border: '1px solid rgba(34,34,34,.1)' }}>
                  <img src={thumb(r.src)} alt="" style={/^(https?:)?\//.test(r.src) ? { width: '100%', height: '100%', objectFit: 'cover' } : { width: '62%' }} />
                </div>
                <label style={{ ...btn, display: 'block', textAlign: 'center', marginTop: 6, fontSize: '11px', padding: '5px 6px' }}>
                  {busy === r.id ? '…' : 'Photo…'}
                  <input type="file" accept="image/*" style={{ display: 'none' }} onChange={(e) => upload(r, e.target.files?.[0] ?? null)} />
                </label>
              </div>
              <div style={{ flex: 1, minWidth: 0, display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 8 }}>
                <input style={input} value={r.titleFr} onChange={(e) => patch(r.id, { titleFr: e.target.value })} placeholder="Titre (FR)" />
                <input style={input} value={r.subFr ?? ''} onChange={(e) => patch(r.id, { subFr: e.target.value })} placeholder="Sous-titre (FR)" />
                <input style={input} value={r.titleNl ?? ''} onChange={(e) => patch(r.id, { titleNl: e.target.value })} placeholder="Titel (NL)" />
                <input style={input} value={r.subNl ?? ''} onChange={(e) => patch(r.id, { subNl: e.target.value })} placeholder="Ondertitel (NL)" />
              </div>
              <div style={{ display: 'flex', flexDirection: 'column', gap: 4, flex: '0 0 auto', alignItems: 'center' }}>
                <button style={{ ...btn, padding: '3px 9px' }} disabled={i === 0} onClick={() => move(i, -1)} aria-label="Monter">↑</button>
                <button style={{ ...btn, padding: '3px 9px' }} disabled={i === rows.length - 1} onClick={() => move(i, 1)} aria-label="Descendre">↓</button>
              </div>
            </div>
            <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginTop: 10 }}>
              <label style={{ display: 'inline-flex', alignItems: 'center', gap: 7, fontSize: '12.5px', fontWeight: 400, cursor: 'pointer' }}>
                <input type="checkbox" checked={r.active} onChange={(e) => patch(r.id, { active: e.target.checked })} style={{ width: 15, height: 15, accentColor: ACCENT }} />
                Visible sur le site
              </label>
              <span style={{ flex: 1 }} />
              <button style={{ ...btn, color: ACCENT }} onClick={() => remove(r)}>Supprimer</button>
              <button style={{ ...primary, opacity: busy === r.id ? 0.6 : 1 }} disabled={busy === r.id} onClick={() => save(r)}>{busy === r.id ? '…' : 'Enregistrer'}</button>
            </div>
          </div>
        ))}
        {ready && rows.length === 0 && <div style={{ fontSize: '12.5px', color: '#B8B2A8' }}>Aucune diapositive — ajoutez-en une.</div>}
      </div>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, marginTop: 12 }}>
        <Saved msg={msg} />
        <button style={btn} disabled={!ready} onClick={add}>+ Ajouter une diapositive</button>
      </div>
    </Section>
  )
}

/* ---------------- Carrousel vidéos de la page franchise ---------------- */
const ytThumb = (url: string) => {
  const m = url.match(/(?:youtube(?:-nocookie)?\.com\/(?:watch\?[^#]*v=|shorts\/|embed\/|live\/|v\/)|youtu\.be\/)([\w-]{6,})/)
    || url.match(/youtube(?:-nocookie)?\.com\/[^#\s]*[?&]v=([\w-]{6,})/)
  return m ? `https://img.youtube.com/vi/${m[1]}/mqdefault.jpg` : null
}

function SiteVideosBlock() {
  const [ready, setReady] = useState(true)
  const [portraitReady, setPortraitReady] = useState(true)
  const [rows, setRows] = useState<SiteVideo[]>([])
  const [busy, setBusy] = useState<number | null>(null)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  const load = () => listSiteVideos().then((d) => { setReady(d.ready); setPortraitReady(d.portraitReady); setRows(d.videos) })
  useEffect(() => { load() }, [])
  const patch = (id: number, p: Partial<SiteVideo>) => setRows((l) => l.map((r) => (r.id === id ? { ...r, ...p } : r)))
  const save = async (r: SiteVideo) => {
    setBusy(r.id); setMsg(null)
    const res = await saveSiteVideo(r.id, r)
    setBusy(null)
    if (res.id != null) setMsg({ ok: true, text: 'Vidéo enregistrée — visible sur le site.' })
    else { setMsg({ ok: false, text: res.error || "Échec de l'enregistrement." }); load() }
  }
  const move = async (i: number, dir: number) => {
    const j = i + dir
    if (j < 0 || j >= rows.length) return
    const a = { ...rows[i], position: j }, b = { ...rows[j], position: i }
    setRows((l) => { const c = l.slice(); c[i] = b; c[j] = a; return c })
    await Promise.all([saveSiteVideo(a.id, a), saveSiteVideo(b.id, b)])
  }
  const add = async () => {
    setMsg(null)
    const res = await saveSiteVideo(null, { position: rows.length, titleFr: 'Nouvelle vidéo', active: true, url: '' })
    if (res.id != null) load(); else setMsg({ ok: false, text: res.error || 'Échec.' })
  }
  const remove = async (r: SiteVideo) => {
    if (!window.confirm(`Supprimer « ${r.titleFr} » du carrousel ?`)) return
    setMsg(null)
    const res = await deleteSiteVideo(r.id)
    if (res.ok) load(); else setMsg({ ok: false, text: res.error || 'Échec.' })
  }
  return (
    <Section icon="🎬" title="Carrousel vidéos (page franchise)" status={<Dot on={ready && rows.some((r) => r.active)} />}
      help={<>Chaque ligne est une vidéo du carrousel de la page franchise, stockée en base (<code>crm_fl_videos</code>). Collez un lien <b>YouTube</b> (toutes formes : watch, youtu.be, Shorts, live…), <b>Vimeo</b>, <b>Google Drive</b>, <b>Dailymotion</b>, <b>Dropbox</b> ou un fichier <b>.mp4</b> — la vidéo se lit dans un <b>lecteur intégré</b> à la page, au clic (l'habillage interne dépend du fournisseur ; YouTube donne le rendu le plus propre). Cochez <b>« Format portrait (9:16) »</b> pour une vidéo verticale. Un champ vide affiche la carte « Bientôt ». Le carrousel garde toujours <b>entre 1 et 5</b> vidéos.</>}>
      {!ready && (
        <div style={{ marginTop: 10, background: '#F9EEF0', border: '1px solid rgba(141,29,44,.16)', borderRadius: 10, padding: '10px 12px', fontSize: '12.5px', lineHeight: 1.5, color: '#5C5852' }}>
          <b style={{ color: ACCENT }}>Migration à passer.</b> Importez <code>app/db/landing-videos.sql</code> dans phpMyAdmin pour activer la gestion des vidéos.
        </div>
      )}
      <div style={{ display: 'flex', flexDirection: 'column', gap: 12, marginTop: 12 }}>
        {rows.map((r, i) => (
          <div key={r.id} style={{ border: '1px solid rgba(34,34,34,.12)', borderRadius: 12, padding: 12, background: '#fff', opacity: r.active ? 1 : 0.55 }}>
            <div style={{ display: 'flex', gap: 12, alignItems: 'flex-start' }}>
              <div style={{ width: 104, height: 64, flex: '0 0 auto', borderRadius: 8, background: ytThumb(r.url) ? `#000 center/cover no-repeat url("${ytThumb(r.url)}")` : 'linear-gradient(135deg,#3a2f2b,#1f1a18)', border: '1px solid rgba(34,34,34,.1)', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
                <span style={{ width: 26, height: 26, borderRadius: '50%', background: 'rgba(255,255,255,.92)', color: ACCENT, display: 'flex', alignItems: 'center', justifyContent: 'center' }}><svg width="11" height="11" viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z" /></svg></span>
              </div>
              <div style={{ flex: 1, minWidth: 0, display: 'flex', flexDirection: 'column', gap: 8 }}>
                <input style={input} value={r.url} onChange={(e) => patch(r.id, { url: e.target.value })} placeholder="Lien YouTube, Vimeo ou fichier .mp4 — vide = « Bientôt »" />
                <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 8 }}>
                  <input style={input} value={r.titleFr} onChange={(e) => patch(r.id, { titleFr: e.target.value })} placeholder="Titre (FR)" />
                  <input style={input} value={r.subFr ?? ''} onChange={(e) => patch(r.id, { subFr: e.target.value })} placeholder="Sous-titre (FR)" />
                  <input style={input} value={r.titleNl ?? ''} onChange={(e) => patch(r.id, { titleNl: e.target.value })} placeholder="Titel (NL)" />
                  <input style={input} value={r.subNl ?? ''} onChange={(e) => patch(r.id, { subNl: e.target.value })} placeholder="Ondertitel (NL)" />
                </div>
              </div>
              <div style={{ display: 'flex', flexDirection: 'column', gap: 4, flex: '0 0 auto', alignItems: 'center' }}>
                <button style={{ ...btn, padding: '3px 9px' }} disabled={i === 0} onClick={() => move(i, -1)} aria-label="Monter">↑</button>
                <button style={{ ...btn, padding: '3px 9px' }} disabled={i === rows.length - 1} onClick={() => move(i, 1)} aria-label="Descendre">↓</button>
              </div>
            </div>
            <div style={{ display: 'flex', alignItems: 'center', gap: 14, marginTop: 10, flexWrap: 'wrap' }}>
              <label style={{ display: 'inline-flex', alignItems: 'center', gap: 7, fontSize: '12.5px', fontWeight: 400, cursor: 'pointer' }}>
                <input type="checkbox" checked={r.active} onChange={(e) => patch(r.id, { active: e.target.checked })} style={{ width: 15, height: 15, accentColor: ACCENT }} />
                Visible sur le site
              </label>
              <label title={portraitReady ? 'Vidéo verticale (téléphone) : carte et lecteur en 9:16' : 'Importez app/db/landing-videos-portrait.sql pour activer ce réglage'}
                style={{ display: 'inline-flex', alignItems: 'center', gap: 7, fontSize: '12.5px', fontWeight: 400, cursor: portraitReady ? 'pointer' : 'not-allowed', opacity: portraitReady ? 1 : 0.45 }}>
                <input type="checkbox" disabled={!portraitReady} checked={!!r.portrait} onChange={(e) => patch(r.id, { portrait: e.target.checked })} style={{ width: 15, height: 15, accentColor: ACCENT }} />
                Format portrait (9:16)
              </label>
              <span style={{ flex: 1 }} />
              <button style={{ ...btn, color: ACCENT, opacity: rows.length <= 1 ? 0.5 : 1 }} disabled={rows.length <= 1} title={rows.length <= 1 ? 'Le carrousel garde au moins une vidéo' : undefined} onClick={() => remove(r)}>Supprimer</button>
              <button style={{ ...primary, opacity: busy === r.id ? 0.6 : 1 }} disabled={busy === r.id} onClick={() => save(r)}>{busy === r.id ? '…' : 'Enregistrer'}</button>
            </div>
          </div>
        ))}
      </div>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, marginTop: 12 }}>
        <Saved msg={msg} />
        <span style={{ display: 'inline-flex', alignItems: 'center', gap: 10 }}>
          <span style={{ fontSize: '11.5px', color: '#B8B2A8' }}>{rows.length}/5</span>
          <button style={{ ...btn, opacity: !ready || rows.length >= 5 ? 0.5 : 1 }} disabled={!ready || rows.length >= 5} onClick={add}>+ Ajouter une vidéo</button>
        </span>
      </div>
    </Section>
  )
}

/* ---------------- Contacts ---------------- */
function ContactsBlock({ settings, onSaved }: { settings: AiSettings; onSaved: (s: AiSettings) => void }) {
  const [rec, setRec] = useState(settings.recruiterEmail ?? '')
  const [rep, setRep] = useState(settings.brandRepEmail ?? '')
  const [name, setName] = useState(settings.brandRepName ?? '')
  const [saving, setSaving] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  const save = async () => {
    setSaving(true); setMsg(null)
    const r = await saveSettings({ recruiterEmail: rec.trim(), brandRepEmail: rep.trim(), brandRepName: name.trim() })
    setSaving(false)
    if (r) { onSaved(r); setMsg({ ok: true, text: 'Contacts enregistrés.' }) } else setMsg({ ok: false, text: 'Échec de l\'enregistrement.' })
  }
  const ok = !!(settings.recruiterEmail || settings.brandRepEmail)
  return (
    <Section icon="👤" title="Contacts" status={<Dot on={ok} />} defaultOpen
      help={<>Ces adresses/noms alimentent les <b>variables</b> des e-mails d'étape (ex. <code>{'{email_recruteur}'}</code>, <code>{'{representant}'}</code>). Renseignez-les une fois : elles seront insérées automatiquement dans chaque e-mail envoyé aux candidats.</>}>
      <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 12, marginTop: 10 }} className="crm-contacts-grid">
        <div><label style={label}>E-mail du recruteur</label><input style={input} type="email" value={rec} onChange={(e) => setRec(e.target.value)} placeholder="franchise@atelierby.be" /></div>
        <div><label style={label}>E-mail du représentant</label><input style={input} type="email" value={rep} onChange={(e) => setRep(e.target.value)} placeholder="sam@atelierby.be" /></div>
        <div><label style={label}>Nom du représentant</label><input style={input} value={name} onChange={(e) => setName(e.target.value)} placeholder="Sam / Loïc" /></div>
      </div>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, marginTop: 14 }}>
        <Saved msg={msg} />
        <button style={{ ...primary, opacity: saving ? 0.6 : 1 }} disabled={saving} onClick={save}>{saving ? 'Enregistrement…' : 'Enregistrer'}</button>
      </div>
    </Section>
  )
}

/* ---------------- E-mail (SMTP + IMAP) ---------------- */
/**
 * SMS (SMSAPI) — accompagne l'envoi du dossier.
 *
 * Le candidat qui reçoit un SMS « votre dossier part par e-mail » ne le
 * cherche pas trois jours plus tard dans ses indésirables. Le jeton
 * d'authentification n'est jamais renvoyé par le serveur : le champ reste vide
 * et n'écrase l'existant que si l'on saisit quelque chose.
 */
function SmsBlock({ settings, onSaved }: { settings: AiSettings; onSaved: (s: AiSettings) => void }) {
  const [token, setToken] = useState('')
  const [from, setFrom] = useState(settings.smsFrom ?? '')
  const [region, setRegion] = useState(settings.smsRegion === 'pl' ? 'pl' : 'com')
  const [body, setBody] = useState(settings.smsDossierBody || settings.smsDossierDefault || '')
  const [bcc, setBcc] = useState(settings.smsBcc ?? '')
  // L'accusé automatique d'un nouveau lead : suivi du SMS de 8 h à 21 h (maquette C).
  const [auto, setAuto] = useState(settings.smsPremierAuto !== false)
  const [moi, setMoi] = useState(settings.smsPremierMoi ?? 'Pierre')
  // Réponses des candidats (numéro 2-way SMSAPI) — maquette validée, oct. 2026.
  const [reponses, setReponses] = useState(!!settings.smsReponses)
  const [reponseFrom, setReponseFrom] = useState(settings.smsReponseFrom ?? '')
  const [copie, setCopie] = useState(false)
  const [testTo, setTestTo] = useState('')
  const [saving, setSaving] = useState(false)
  const [testing, setTesting] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  const hasToken = !!settings.smsHasToken

  const save = async () => {
    setSaving(true); setMsg(null)
    const p: Record<string, string | boolean> = { smsFrom: from.trim(), smsDossierBody: body.trim() === (settings.smsDossierDefault ?? '').trim() ? '' : body, smsBcc: bcc.trim(), smsRegion: region, smsReponses: reponses, smsReponseFrom: reponseFrom.trim(), smsPremierAuto: auto, smsPremierMoi: moi.trim() }
    if (token.trim()) p.smsToken = token.trim()
    const r = await saveSettings(p as Parameters<typeof saveSettings>[0])
    setSaving(false)
    if (r) { onSaved(r); setToken(''); setMsg({ ok: true, text: 'Réglages SMS enregistrés.' }) }
    else setMsg({ ok: false, text: "Échec de l'enregistrement." })
  }
  // Le test envoie un VRAI SMS : c'est la seule façon de savoir si le compte
  // est opérationnel (numéro vérifié, crédit, expéditeur autorisé). En compte
  // SMSAPI refuse un expéditeur non validé ou un crédit épuisé — refus remonté tel quel.
  // Ce qui est saisi mais pas encore enregistré. Le test interroge le
  // SERVEUR : il utilise les valeurs stockées, pas celles à l'écran. Sans ce
  // garde-fou, on change la plateforme, on teste, on relit le même échec et
  // on cherche la panne ailleurs — alors qu'il manquait juste un clic.
  const enAttente = region !== (settings.smsRegion === 'pl' ? 'pl' : 'com')
    || from.trim() !== (settings.smsFrom ?? '').trim()
    || reponses !== !!settings.smsReponses || reponseFrom.trim() !== (settings.smsReponseFrom ?? '').trim()
    || token.trim() !== ''

  const test = async () => {
    if (!testTo.trim()) { setMsg({ ok: false, text: 'Indiquez un numéro de test.' }); return }
    if (enAttente) {
      setMsg({ ok: false, text: "Enregistrez d'abord : le test utilise les réglages du serveur, pas ceux affichés ici." })
      return
    }
    setTesting(true); setMsg(null)
    const r = await testSms(testTo.trim())
    setTesting(false)
    setMsg(r.ok
      ? { ok: true, text: `SMS de test envoyé au ${r.to}. Vérifiez le téléphone.` }
      : { ok: false, text: `Échec : ${r.error === 'sms_not_configured' ? 'enregistrez d’abord le jeton et l’expéditeur.' : r.error}` })
  }

  return (
    <Section icon="📱" title="SMS (SMSAPI)"
      status={<Dot on={!!settings.smsConfigured} />}
      help={<>Le <b>jeton</b> se crée dans SMSAPI, sous <b>Paramètres → Autorisation API → jetons OAuth</b>. L'<b>expéditeur</b> est un <b>nom</b> de 11 caractères maximum (ex. <code>AtelierBy</code>), qui doit être <b>validé chez SMSAPI</b> avant de servir — un nom non validé fait refuser l'envoi. Le jeton n'est jamais réaffiché : laissez le champ vide pour conserver celui qui est enregistré. Variables du SMS qui suit le premier e-mail : {'{prenom} {nom} {moi}'}.</>}>
      <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap', marginBottom: 12 }}>
        <div style={{ flex: '1 1 240px', minWidth: 200 }}>
          <label style={label}>Jeton OAuth {hasToken && <span style={{ color: '#1A6629', fontWeight: 400 }}>— enregistré</span>}</label>
          <input style={input} type="password" value={token} onChange={(e) => setToken(e.target.value)} placeholder={hasToken ? 'Laisser vide pour conserver' : 'Jeton SMSAPI'} autoComplete="new-password" />
          {/* La confusion la plus fréquente, et elle donne le même message
              qu'un jeton absent : « Authorization failed (101) ». */}
          <div style={lcHint}>
            Jeton <b>OAuth</b> (pas le mot de passe API), avec la permission <b>sms</b>.
          </div>
        </div>
        <div style={{ flex: '1 1 200px', minWidth: 180 }}>
          <label style={label}>Expéditeur</label>
          <input style={input} value={from} onChange={(e) => setFrom(e.target.value)} maxLength={11} placeholder="AtelierBy" autoComplete="off" />
        </div>
        <div style={{ flex: '1 1 200px', minWidth: 180 }}>
          <label style={label}>Plateforme</label>
          <select style={{ ...input, cursor: 'pointer' }} value={region} onChange={(e) => setRegion(e.target.value)}>
            <option value="com">smsapi.com — international</option>
            <option value="pl">smsapi.pl — Pologne</option>
          </select>
        </div>
      </div>
      {/* .com et .pl sont deux plateformes séparées : un jeton créé sur l'une
          n'existe pas sur l'autre. Envoyé à la mauvaise adresse, il répond
          « authorization failed » — la configuration paraît bonne et rien ne
          part jamais. C'est la première chose à vérifier si le test échoue. */}
      <div style={{ ...lcHint, marginTop: -6, marginBottom: 12 }}>
        Celle où le compte a été créé : un jeton <b>smsapi.pl</b> échoue sur <b>smsapi.com</b> (et inversement) — « authorization failed ».
      </div>
      {/* Le SMS du premier e-mail (maquette C) : suit l'accusé automatique d'un
          nouveau lead (8 h – 21 h) et, case cochée, l'envoi groupé du 1er e-mail
          et l'e-mail d'étape 1 de la fiche. Règles : lib/sms.php. */}
      <div style={{ marginBottom: 12 }}>
        <label style={label} title="Part après le premier e-mail : accusé automatique d'un nouveau lead (de 8 h à 21 h), envoi groupé « ✦ Nouveaux » et e-mail d'étape 1 depuis la fiche (case « + SMS »). {prenom} = son prénom, {moi} = le prénom de celui qui envoie.">SMS qui suit le premier e-mail</label>
        <textarea style={{ ...input, lineHeight: 1.55, resize: 'vertical' }} rows={3} value={body} onChange={(e) => setBody(e.target.value)} />
        {(() => {
          const k = coutSms(body.trim())
          return (
            <div style={{ ...lcHint, color: k.parts > 1 ? '#8A5A12' : undefined }}>
              {body.trim().length} caractères · {k.parts} SMS{k.unicode ? ' (caractère hors alphabet SMS — À, ç, ï, ’… : 70 par SMS)' : ''} · variables {'{prenom} {nom} {moi}'}
            </div>
          )
        })()}
        <TraductionsModele genre="sms" intro="Néerlandais et anglais"
          textes={[{ label: 'SMS du premier e-mail', fr: body.trim(), lignes: 3, sms: true }]} />
      </div>
      <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap', alignItems: 'flex-end', marginBottom: 12 }}>
        <label style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: '13px', fontWeight: 400, color: '#1C1A17', cursor: 'pointer', flex: '1 1 320px' }}
          title="Un nouveau lead (page franchise, Facebook / Instagram) reçoit l'accusé automatique, puis ce SMS — seulement de 8 h à 21 h, heure de Bruxelles. La nuit, rien ne part : il attend dans « ✦ Nouveaux ».">
          <input type="checkbox" checked={auto} onChange={(e) => setAuto(e.target.checked)} style={{ accentColor: '#8D1D2C' }} />
          Accusé automatique d'un nouveau lead : SMS de 8 h à 21 h
        </label>
        <div style={{ flex: '0 1 220px', minWidth: 160 }}>
          <label style={label} title="L'accusé automatique n'est envoyé par personne : {moi} prend ce prénom (celui qui signe l'e-mail de l'étape 1).">{'{moi}'} de l'accusé automatique</label>
          <input style={input} value={moi} onChange={(e) => setMoi(e.target.value)} maxLength={40} placeholder="Pierre" autoComplete="off" />
        </div>
      </div>
      <div style={{ marginBottom: 12 }}>
        <label style={label}>Copie de chaque SMS <span style={{ fontWeight: 400, color: '#B8B2A8' }}>— supervision</span></label>
        <input style={input} value={bcc} onChange={(e) => setBcc(e.target.value)} placeholder="+32470000000" autoComplete="off"
          title="Chaque SMS envoyé à un candidat est répété à ce numéro, précédé du nom et du numéro du destinataire." />
        <div style={lcHint}>Facturée comme un second SMS · vide = aucune copie.</div>
      </div>
      {/* Accusés de réception de l'opérateur (maquette validée, oct. 2026) : ils
          partent avec chaque SMS (notify_url) dès que le CRM connaît son adresse. */}
      <div title="Chaque SMS envoyé à un candidat demande à SMSAPI l'accusé de l'opérateur : il s'affiche sous la bulle du SMS dans le fil, et un SMS non reçu remonte dans « À traiter ». La copie de supervision n'est pas suivie."
        style={{ fontSize: '12.5px', fontWeight: 400, borderRadius: 10, padding: '8px 11px', marginBottom: 12,
          background: settings.smsSuivi ? '#E7F2EA' : '#FBF1DE', color: settings.smsSuivi ? '#1A6629' : '#8A5A12' }}>
        {settings.smsSuivi
          ? <>● Accusés de réception : actifs{settings.smsStatutDernier
              ? ` — dernier reçu le ${new Date(settings.smsStatutDernier.replace(' ', 'T')).toLocaleString('fr-BE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }).replace(' ', ' à ')}`
              : ' — aucun reçu pour l’instant'}</>
          : <>⚠ Accusés de réception inactifs : ouvrez le CRM une fois par son adresse https (il ne connaît pas encore son adresse publique).</>}
      </div>
      {/* Réponses des candidats : un NOM d'expéditeur ne peut pas recevoir de
          réponse — il faut un numéro « 2-way » activé par SMSAPI, puis
          l'adresse ci-dessous collée dans leur panneau (Callback « 2Way SMS »). */}
      <div style={{ border: '1px solid rgba(46,94,140,.22)', background: '#F6F9FD', borderRadius: 12, padding: '12px 14px', marginBottom: 14 }}>
        <label style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: '13px', fontWeight: 400, color: '#1C1A17', cursor: 'pointer', marginBottom: 8 }}>
          <input type="checkbox" checked={reponses} onChange={(e) => setReponses(e.target.checked)} style={{ accentColor: '#2E5E8C' }} />
          💬 Recevoir les réponses des candidats
        </label>
        <div style={{ ...lcHint, marginTop: 0, marginBottom: 10 }}>
          Un nom (« {from || 'AtelierBy'} ») ne reçoit pas de réponse : demandez à SMSAPI un <b>numéro 2-way</b>.
        </div>
        <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap', alignItems: 'flex-end' }}>
          <div style={{ flex: '1 1 200px', minWidth: 180 }}>
            <label style={label}>Numéro 2-way (fourni par SMSAPI)</label>
            <input style={input} value={reponseFrom} onChange={(e) => setReponseFrom(e.target.value)} maxLength={20} placeholder="ex. 32460200000" autoComplete="off" />
          </div>
          <div style={{ flex: '2 1 320px', minWidth: 220 }}>
            <label style={label}>Adresse à coller chez SMSAPI → Callback « 2Way SMS »</label>
            {settings.smsReponseUrl
              ? <div style={{ display: 'flex', gap: 8 }}>
                  <input style={{ ...input, fontFamily: 'ui-monospace,monospace', fontSize: '11.5px' }} readOnly value={settings.smsReponseUrl} onFocus={(e) => e.currentTarget.select()} />
                  <button type="button" onClick={() => { void navigator.clipboard?.writeText(settings.smsReponseUrl ?? '').then(() => { setCopie(true); setTimeout(() => setCopie(false), 1800) }) }}
                    style={{ ...btn, flex: '0 0 auto' }}>{copie ? '✓ Copiée' : 'Copier'}</button>
                </div>
              : <div style={{ ...lcHint, marginTop: 0 }}>Pas encore connue : ouvrez le CRM par son adresse https (pas en local).</div>}
          </div>
        </div>
        <div style={{ fontSize: '12px', fontWeight: 400, marginTop: 10, color: settings.smsReponseDernier ? '#1A6629' : '#7A736A' }}>
          {settings.smsReponseDernier ? `● Dernière réponse reçue le ${new Date(settings.smsReponseDernier.replace(' ', 'T')).toLocaleString('fr-BE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }).replace(' ', ' à ')}` : '○ Aucune réponse reçue pour l’instant.'}
          {reponses && !reponseFrom.trim() && <span style={{ color: '#9B2C2C' }}> — indiquez le numéro 2-way : sans lui, les SMS partent encore sous « {from || 'AtelierBy'} ».</span>}
        </div>
      </div>
      {/* Numéro de test + bouton : vérifier sans écrire à un candidat. */}
      <div style={{ display: 'flex', gap: 10, alignItems: 'flex-end', flexWrap: 'wrap', marginBottom: 10 }}>
        <div style={{ flex: '1 1 220px', minWidth: 180 }}>
          <label style={label}>Numéro de test</label>
          <input style={input} value={testTo} onChange={(e) => setTestTo(e.target.value)} placeholder="0470 12 34 56 ou +32 470 12 34 56" autoComplete="off" />
        </div>
        <button onClick={test} disabled={testing || !settings.smsConfigured}
          title={enAttente
            ? "Des modifications ne sont pas enregistrées — le test utiliserait les anciens réglages."
            : settings.smsConfigured ? 'Envoyer un vrai SMS de test à ce numéro' : "Enregistrez d'abord les identifiants"}
          style={{ ...btn, flex: '0 0 auto', opacity: testing || !settings.smsConfigured ? .55 : 1 }}>
          {testing ? 'Envoi…' : '📱 Envoyer un SMS de test'}
        </button>
      </div>
      <div style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap' }}>
        <button onClick={save} disabled={saving} style={{ ...primary, opacity: saving ? .6 : 1 }}>{saving ? 'Enregistrement…' : 'Enregistrer'}</button>
        {msg && <span style={{ fontSize: '12.5px', fontWeight: 400, color: msg.ok ? '#1A6629' : '#9B2C2C' }}>{msg.ok ? '✓' : '⚠'} {msg.text}</span>}
      </div>
    </Section>
  )
}

function EmailBlock({ settings, onSaved }: { settings: AiSettings; onSaved: (s: AiSettings) => void }) {
  const [host, setHost] = useState(settings.smtpHost ?? '')
  const [port, setPort] = useState(settings.smtpPort ?? '587')
  const [secure, setSecure] = useState(settings.smtpSecure ?? 'tls')
  const [secureEdited, setSecureEdited] = useState(false)
  const [userName, setUserName] = useState(settings.smtpUser ?? '')
  const [pass, setPass] = useState('')
  const [from, setFrom] = useState(settings.smtpFrom ?? '')
  const [fromEdited, setFromEdited] = useState(!!settings.smtpFrom)
  const [fromName, setFromName] = useState(settings.smtpFromName || "L'Atelier By")
  // Copie cachée de tous les envois : une archive de l'équipe qui existe sans
  // que personne ait à y penser. Vider le champ la désactive.
  const [bcc, setBcc] = useState(settings.mailBcc ?? '')
  const [imapEnabled, setImapEnabled] = useState(!!settings.imapEnabled)
  const [imapHost, setImapHost] = useState(settings.imapHost ?? '')
  const [imapPort, setImapPort] = useState(settings.imapPort ?? '993')
  const [pollSec, setPollSec] = useState(String(settings.mailPollSeconds ?? 10))
  const [testTo, setTestTo] = useState(settings.smtpFrom ?? '')
  const [testTouched, setTestTouched] = useState(!!settings.smtpFrom)
  const [saving, setSaving] = useState(false)
  const [testing, setTesting] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)

  const onUser = (v: string) => { setUserName(v); if (!fromEdited) setFrom(v); if (!testTouched) setTestTo(v) }
  const onPort = (v: string) => { setPort(v); if (!secureEdited) { const p = parseInt(v, 10); setSecure(p === 465 ? 'ssl' : p === 25 ? 'none' : 'tls') } }

  const payload = () => {
    const p: Record<string, string | boolean | number> = { smtpHost: host.trim(), smtpPort: port.trim(), smtpSecure: secure, smtpUser: userName.trim(), smtpFrom: (from || userName).trim(), smtpFromName: fromName.trim(), imapEnabled, imapHost: imapHost.trim(), imapPort: imapPort.trim(), mailPollSeconds: Math.max(3, parseInt(pollSec, 10) || 10) }
    if (pass.trim()) p.smtpPass = pass
    return p as Parameters<typeof saveSettings>[0]
  }
  const persist = async () => { const r = await saveSettings(payload()); if (r) onSaved(r); return r }
  const save = async () => {
    if (!host.trim() || !(from || userName).trim()) { setMsg({ ok: false, text: 'Serveur et adresse expéditeur requis.' }); return }
    setSaving(true); setMsg(null)
    const r = await persist(); setSaving(false)
    if (r) { setPass(''); setMsg({ ok: true, text: 'Connexion e-mail enregistrée.' }) } else setMsg({ ok: false, text: 'Échec de l\'enregistrement.' })
  }
  const runTest = async () => {
    if (!host.trim() || !(from || userName).trim()) { setMsg({ ok: false, text: 'Renseignez serveur et expéditeur avant de tester.' }); return }
    setTesting(true); setMsg(null)
    const r = await persist()
    if (!r) { setTesting(false); setMsg({ ok: false, text: 'Impossible d\'enregistrer avant le test.' }); return }
    const t = await testEmail(testTo.trim() || undefined)
    setTesting(false); setPass('')
    setMsg(t.ok
      ? { ok: true, text: `Accepté par ${t.host || 'le serveur'} pour ${t.to || testTo}, expédié depuis ${t.from || '?'}.`
          + (t.reply ? ` Réponse : « ${t.reply} ».` : '')
          + (t.html === false ? ' ⚠ Habillage HTML désactivé : les liens partiront en toutes lettres.' : '') }
      : { ok: false, text: `Échec de l'envoi : ${t.error || 'erreur'}` })
  }

  return (
    <Section icon="✉" title="E-mail (envoi & réception)" status={<Dot on={!!settings.smtpConfigured} />}
      help={<>Connecte votre boîte e-mail au CRM. <b>SMTP</b> = envoi (e-mails d'étape, invitations RDV, rappels) ; <b>IMAP</b> = réception (les réponses des candidats remontent dans la Messagerie). <b>Port/Sécurité</b> : 587=STARTTLS, 465=SSL (réglé automatiquement). Le mot de passe est stocké côté serveur et jamais réaffiché. Utilisez « Envoyer un test » pour valider.</>}>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 12, marginTop: 12 }}>
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(140px, 1fr))', gap: 10 }}>
          <div><label style={label}>Serveur SMTP</label><input style={input} value={host} onChange={(e) => setHost(e.target.value)} placeholder="ssl0.ovh.net" /></div>
          <div><label style={label}>Port</label><input style={input} value={port} onChange={(e) => onPort(e.target.value)} placeholder="587" /></div>
          <div><label style={label}>Sécurité</label>
            <select style={input} value={secure} onChange={(e) => { setSecureEdited(true); setSecure(e.target.value) }}>
              <option value="tls">STARTTLS</option><option value="ssl">SSL</option><option value="none">Aucune</option>
            </select>
          </div>
        </div>
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(190px, 1fr))', gap: 10 }}>
          <div><label style={label}>Utilisateur</label><input style={input} value={userName} onChange={(e) => onUser(e.target.value)} placeholder="franchise@atelierby.be" /></div>
          <div><label style={label}>Mot de passe {settings.smtpConfigured ? '(laisser vide pour conserver)' : ''}</label><input style={input} type="password" value={pass} onChange={(e) => setPass(e.target.value)} placeholder="••••••••" autoComplete="new-password" /></div>
        </div>
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(190px, 1fr))', gap: 10 }}>
          <div><label style={label}>Adresse expéditeur</label><input style={input} type="email" value={from} onChange={(e) => { setFromEdited(true); setFrom(e.target.value) }} placeholder="franchise@atelierby.be" /></div>
          <div><label style={label}>Nom affiché</label><input style={input} value={fromName} onChange={(e) => setFromName(e.target.value)} placeholder="L'Atelier By" /></div>
          <div style={{ gridColumn: '1 / -1' }}>
            <label style={label}>Copie cachée (Cci) de tous les envois</label>
            {/* L'adresse de l'équipe se met et s'enlève d'une case : la retaper
                sans faute dans un champ libre à chaque changement d'avis n'est
                pas un réglage, c'est un piège. Le champ reste la vérité — la
                case ne fait qu'y ajouter ou retirer cette adresse. */}
            {(() => {
              const EQUIPE = 'franchise@atelierby.be'
              const liste = bcc.split(/[,;\s]+/).map((a) => a.trim()).filter(Boolean)
              const on = liste.some((a) => a.toLowerCase() === EQUIPE)
              return (
                <label style={{ display: 'inline-flex', alignItems: 'center', gap: 8, marginBottom: 8, fontSize: '12.5px', fontWeight: 400, color: on ? '#1C1A17' : '#7A736A', cursor: 'pointer' }}>
                  <input type="checkbox" checked={on} style={{ margin: 0, accentColor: ACCENT, cursor: 'pointer' }}
                    onChange={() => setBcc((on ? liste.filter((a) => a.toLowerCase() !== EQUIPE) : [...liste, EQUIPE]).join(', '))} />
                  Mettre <code style={{ fontFamily: 'ui-monospace,monospace' }}>{EQUIPE}</code> en copie cachée de tous les envois
                </label>
              )
            })()}
            <input style={input} value={bcc} onChange={(e) => setBcc(e.target.value)} placeholder="franchise@atelierby.be"
              title="Plusieurs adresses séparées par des virgules ; vide = désactivée" />
          </div>
        </div>

        <div style={{ borderTop: '1px solid rgba(34,34,34,.08)', paddingTop: 12 }}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 12 }}>
            <div style={{ flex: 1 }}>
              <div style={{ fontSize: '13.5px', fontWeight: 400 }}>Recevoir les réponses (IMAP)</div>
              {settings.imapAvailable === false && <div style={{ fontSize: '11.5px', color: '#7A736A', marginTop: 2 }}>Indisponible : extension IMAP absente du serveur.</div>}
            </div>
            <button onClick={() => setImapEnabled((v) => !v)} disabled={settings.imapAvailable === false} aria-label="Basculer" style={{ width: 46, height: 27, flex: '0 0 auto', borderRadius: 999, border: 'none', cursor: settings.imapAvailable === false ? 'not-allowed' : 'pointer', background: imapEnabled ? ACCENT : '#E6E0D8', position: 'relative', opacity: settings.imapAvailable === false ? 0.5 : 1 }}><span style={{ position: 'absolute', top: 3, left: imapEnabled ? 22 : 3, width: 21, height: 21, borderRadius: '50%', background: '#fff', transition: 'left .2s' }} /></button>
          </div>
          {imapEnabled && (
            <div style={{ display: 'grid', gridTemplateColumns: '2fr 1fr', gap: 10, marginTop: 12 }}>
              <div><label style={label}>Serveur IMAP</label><input style={input} value={imapHost} onChange={(e) => setImapHost(e.target.value)} placeholder="ssl0.ovh.net (défaut : serveur SMTP)" /></div>
              <div><label style={label}>Port</label><input style={input} value={imapPort} onChange={(e) => setImapPort(e.target.value)} placeholder="993" /></div>
              <div style={{ gridColumn: '1 / -1' }}><label style={label}>Actualiser la Messagerie toutes les … secondes</label><input style={{ ...input, width: 110 }} type="number" min={3} max={3600} value={pollSec} onChange={(e) => setPollSec(e.target.value)} /></div>
            </div>
          )}
        </div>

        <div style={{ borderTop: '1px solid rgba(34,34,34,.08)', paddingTop: 12 }}>
          <label style={label}>Tester l'envoi</label>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
            <input style={{ ...input, flex: '1 1 200px' }} type="email" value={testTo} onChange={(e) => { setTestTouched(true); setTestTo(e.target.value) }} placeholder="destinataire du test" />
            <button style={{ ...btn, opacity: testing ? 0.6 : 1 }} disabled={testing} onClick={runTest}>{testing ? 'Envoi…' : '✉ Envoyer un test'}</button>
          </div>
        </div>

        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12 }}>
          <Saved msg={msg} />
          <button style={{ ...primary, opacity: saving ? 0.6 : 1 }} disabled={saving} onClick={save}>{saving ? 'Enregistrement…' : 'Enregistrer'}</button>
        </div>
      </div>
    </Section>
  )
}

/* ---------------- Notifications navigateur + Web Push ---------------- */
function NotificationsBlock({ settings }: { settings: AiSettings }) {
  const supported = typeof window !== 'undefined' && 'Notification' in window
  const secure = typeof window !== 'undefined' && window.isSecureContext
  const [on, setOn] = useState(supported && localStorage.getItem('crm_notif') === '1' && Notification.permission === 'granted')
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  const cronUrl = settings.cronToken ? new URL('api/cron/fetch?token=' + settings.cronToken, document.baseURI).href : ''
  const toggle = async () => {
    setMsg(null)
    if (!supported) { setMsg({ ok: false, text: 'Ce navigateur ne supporte pas les notifications.' }); return }
    if (!secure) { setMsg({ ok: false, text: 'Notifications indisponibles : le CRM doit être ouvert en HTTPS. Il est actuellement en http:// — le navigateur bloque alors les notifications et le push.' }); return }
    if (on) { localStorage.setItem('crm_notif', ''); setOn(false); await disableWebPush(); return }
    setBusy(true)
    let perm = Notification.permission
    if (perm !== 'granted') perm = await Notification.requestPermission()
    if (perm !== 'granted') { setBusy(false); localStorage.setItem('crm_notif', ''); setOn(false); setMsg({ ok: false, text: 'Permission refusée. Cliquez sur le cadenas 🔒 à gauche de l’adresse → Notifications → Autoriser, puis réessayez.' }); return }
    localStorage.setItem('crm_notif', '1'); setOn(true)
    const p = await enableWebPush()   // abonnement Web Push (app fermée)
    setBusy(false)
    try { new Notification("L'Atelier By", { body: 'Notifications activées 🔔' }) } catch { /* ignore */ }
    setMsg(p.ok ? { ok: true, text: 'Notifications activées (y compris app fermée si le cron est en place).' } : { ok: true, text: 'Notifications en page activées. Push app-fermée indisponible : ' + (p.error || '') + '.' })
  }
  const test = async () => { setBusy(true); const r = await testWebPush(); setBusy(false); setMsg(r.ok ? { ok: true, text: `Push de test envoyé à ${r.sent ?? 0} appareil(s).` } : { ok: false, text: 'Échec du push de test.' }) }
  return (
    <Section icon="🔔" title="Notifications" status={<Dot on={on} />}
      help={<>Reçoit une alerte du navigateur quand un candidat répond. Fonctionne <b>CRM ouvert</b>, et <b>même fermé</b> (Web Push) si le <b>cron</b> ci-dessous est programmé. ⚠ Nécessite que le CRM soit ouvert en <b>HTTPS</b> — sinon le navigateur bloque.</>}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 12, marginTop: 12 }}>
        <div style={{ flex: 1 }}>
          <div style={{ fontSize: '13.5px', fontWeight: 400, color: '#1C1A17' }}>Notifications à l'arrivée d'un e-mail</div>
        </div>
        <button onClick={toggle} disabled={busy || !secure} aria-label="Basculer" style={{ width: 46, height: 27, flex: '0 0 auto', borderRadius: 999, border: 'none', cursor: (busy || !secure) ? 'not-allowed' : 'pointer', background: on ? ACCENT : '#E6E0D8', position: 'relative', opacity: (busy || !secure) ? 0.5 : 1 }}><span style={{ position: 'absolute', top: 3, left: on ? 22 : 3, width: 21, height: 21, borderRadius: '50%', background: '#fff', transition: 'left .2s' }} /></button>
      </div>
      {!secure && (
        <div style={{ marginTop: 12 }}>
          <InfoNote>CRM ouvert en <b>http://</b> : le navigateur bloque notifications et push. Publiez-le en <b>https://</b> (domaine + certificat SSL) pour les activer.</InfoNote>
        </div>
      )}
      {on && (
        <div style={{ marginTop: 12 }}>
          <button onClick={test} disabled={busy} style={{ ...btn, opacity: busy ? 0.6 : 1 }}>🔔 Envoyer un push de test</button>
        </div>
      )}
      {cronUrl && (
        <div style={{ marginTop: 12 }}>
          <CodeNote
            label="Cron « push app fermée »"
            hint={<>Hébergement (OVH → Tâches planifiées / cron) : appeler cette commande <b>toutes les 5 min</b>.</>}
            value={`curl -s "${cronUrl}"`}
          />
        </div>
      )}
      {msg && <div style={{ fontSize: '12px', fontWeight: 400, marginTop: 8, color: msg.ok ? '#1A6629' : '#9B2C2C' }}>{msg.ok ? '✓ ' : '⚠ '}{msg.text}</div>}
    </Section>
  )
}

/* ---------------- Cockpit (consultant_BO) : chiffres des boutiques des newsletters ---------------- */
function CockpitBlock() {
  const [url, setUrl] = useState('')
  const [defaut, setDefaut] = useState('')
  const [etat, setEtat] = useState<{ ok: boolean; text: string } | null>(null)
  const [busy, setBusy] = useState(false)
  useEffect(() => { listNlTypes().then((d) => { if (d) { setUrl(d.reglages.cockpitApi); setDefaut(d.reglages.cockpitDefaut) } }) }, [])
  const dire = (m: { ok: boolean; magasins: { statut: string; dernierMois: string }[]; erreur: string | null } | null) => {
    if (!m || !m.ok) { setEtat({ ok: false, text: m?.erreur || 'Cockpit injoignable.' }); return }
    const ouverts = m.magasins.filter((x) => x.statut === 'Ouvert').length
    const dernier = m.magasins.map((x) => x.dernierMois).filter(Boolean).sort().pop()
    const mois = dernier ? new Date(Number(dernier.slice(0, 4)), Number(dernier.slice(5, 7)) - 1, 15).toLocaleDateString('fr-BE', { month: 'long', year: 'numeric' }) : ''
    setEtat({ ok: !m.erreur, text: `${m.magasins.length} boutique${m.magasins.length > 1 ? 's' : ''} (${ouverts} ouverte${ouverts > 1 ? 's' : ''})${mois ? ` · chiffres jusqu’à ${mois}` : ' · aucun chiffre'}${m.erreur ? ` — ${m.erreur}` : ''}` })
  }
  const tester = async () => {
    setBusy(true); setEtat(null)
    const r = await reglagesNl({ cockpitApi: url.trim() })
    if (!r.ok) { setBusy(false); setEtat({ ok: false, text: r.message || 'Adresse refusée.' }); return }
    setUrl(r.d?.cockpitApi ?? url.trim())
    dire(r.d ?? (await magasinsCockpit(true)))
    setBusy(false)
  }
  return (
    <Section icon="📊" title="Cockpit — chiffres des boutiques" status={etat ? <Dot on={etat.ok} /> : undefined}
      help={<>Les <b>newsletters</b> lisent les chiffres des boutiques (chiffre d’affaires, tickets, panier moyen, marge) dans le <b>Cockpit</b> du back-office consultant : <code>/stores</code> et <code>/stores/perf</code>, en lecture seule, de serveur à serveur. Laissez vide pour l’adresse par défaut.</>}>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 12, marginTop: 12 }}>
        <div>
          <label style={label}>Adresse de l’API du Cockpit</label>
          <input style={input} value={url} onChange={(e) => setUrl(e.target.value)} placeholder={defaut} autoComplete="off" />
        </div>
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap' }}>
          <Saved msg={etat} />
          <button style={{ ...primary, opacity: busy ? 0.6 : 1 }} disabled={busy} onClick={tester}>{busy ? 'Lecture du Cockpit…' : 'Enregistrer et tester'}</button>
        </div>
      </div>
    </Section>
  )
}

/* ---------------- Suivi franchisé — la bascule des dossiers signés vers le cockpit (plan 4) ---------------- */
function SuiviFranchiseBlock({ settings, onSaved, onOuvrir }: { settings: AiSettings; onSaved: (s: AiSettings) => void; onOuvrir?: () => void }) {
  const [e, setE] = useState<EtatSuivi | null | undefined>(undefined)
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  const lire = async () => setE(await lireEtatSuivi())
  useEffect(() => { void lire() }, [])
  const actif = e ? e.actif : !!settings.suiviFranchise?.actif
  const basculer = async () => {
    const vers = !actif
    if (!window.confirm(vers
      ? 'Basculer le Suivi franchisé vers le cockpit ?\n\nLes dossiers signés passent au Suivi franchisé du cockpit ; le CRM s’arrête à l’étape « Signature » et ne montre plus le countdown, l’application mobile ni le pack et l’examen.'
      : 'Revenir au CRM ?\n\nLe CRM reprend le countdown, l’application mobile et le pack et l’examen ; plus aucun dossier n’est envoyé au cockpit.')) return
    setBusy(true); setMsg(null)
    const r = await basculerSuivi(vers)
    if (r.ok) {
      const ra = r.rattrapage
      setMsg({ ok: !ra?.erreur && !(ra?.echecs), text: r.actif
        ? `Basculé.${ra ? ` ${ra.passes} dossier${ra.passes > 1 ? 's' : ''} signé${ra.passes > 1 ? 's' : ''} passé${ra.passes > 1 ? 's' : ''} au Suivi franchisé${ra.echecs ? `, ${ra.echecs} à reprendre (rattrapage horaire)` : ''}.${ra.erreur ? ' ' + ra.erreur : ''}` : ''}`
        : 'Revenu au CRM : le countdown, l’application mobile et le pack et l’examen sont de retour.' })
      onSaved(await getSettings())
    } else setMsg({ ok: false, text: r.message || (r.error === 'forbidden' ? 'Réservé à un administrateur.' : 'Rien n’a été basculé : réessayez.') })
    await lire()
    setBusy(false)
  }
  const ck = e?.cockpit
  const ligne = (lib: string, ok: boolean | null, txt: string) => (
    <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '7px 0', borderTop: '1px solid rgba(34,34,34,.06)' }}>
      <span style={{ width: 220, flex: '0 0 auto', fontSize: '12.5px', color: '#5C5852' }}>{lib}</span>
      <span style={{ width: 96, flex: '0 0 auto', textAlign: 'center', fontSize: '11.5px', borderRadius: 6, padding: '2px 0', background: ok == null ? '#EDE7DE' : ok ? '#E7F2EA' : '#F6EDEE', color: ok == null ? '#5C5852' : ok ? '#3f7a52' : '#8D1D2C' }}>{txt}</span>
    </div>
  )
  return (
    <Section icon="🏁" title="Suivi franchisé" status={e ? <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, fontSize: '11.5px', color: e.actif ? '#1A6629' : '#7A736A' }}><span style={{ width: 8, height: 8, borderRadius: 999, background: e.actif ? '#1A6629' : '#E6E0D8' }} />{e.actif ? 'Basculé' : 'Au CRM'}</span> : undefined}
      help={<>Une fois basculé, le CRM s’arrête à l’étape <b>Signature</b> : « Valider l’étape » devient « Envoyer au Suivi franchisé », et le countdown, l’application du franchisé, la formation et l’examen se suivent dans le <b>Suivi franchisé du cockpit</b>. Le cockpit doit être allumé (sf.actif) et sa reprise faite. « Revenir au CRM » remet tout comme avant.</>}>
      <div style={{ marginTop: 12 }}>
        {e === undefined && <div style={{ fontSize: '12.5px', color: '#7A736A' }}>Lecture de l’état…</div>}
        {e === null && <div style={{ fontSize: '12.5px', color: '#9B2C2C' }}>⚠ L’état n’a pas pu être lu — réessayez.</div>}
        {e && (<>
          {ligne('Le CRM', e.actif, e.actif ? 'basculé' : 'avant')}
          {ligne('Cockpit joignable', ck!.joignable, ck!.joignable ? 'oui' : 'non')}
          {ligne('Reprise faite au cockpit', ck!.joignable ? ck!.migration : null, ck!.joignable ? (ck!.migration ? 'oui' : 'non') : '—')}
          {ligne('Suivi franchisé allumé au cockpit', ck!.joignable ? ck!.actif : null, ck!.joignable ? (ck!.actif ? 'oui' : 'non') : '—')}
        </>)}
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap', marginTop: 12 }}>
          <Saved msg={msg} />
          <span style={{ display: 'inline-flex', gap: 8, marginLeft: 'auto' }}>
            {actif && onOuvrir && <button type="button" onClick={onOuvrir} style={{ background: '#fff', color: '#1C1A17', border: '1px solid #e6e0d8', borderRadius: 8, padding: '9px 16px', fontSize: '13px', cursor: 'pointer', fontFamily: FONT }}>Ouvrir ↗</button>}
            <button type="button" style={{ ...primary, opacity: busy || e === undefined ? 0.6 : 1 }} disabled={busy || e === undefined} onClick={() => void basculer()}
              title={actif ? 'Le CRM reprend le suivi d’après la signature' : 'Le cockpit doit être joignable, allumé et repris'}>
              {busy ? '…' : actif ? 'Revenir au CRM' : 'Basculer'}</button>
          </span>
        </div>
      </div>
    </Section>
  )
}

/* ---------------- TF Buddy — référentiel de formation ---------------- */
function TfbuddyBlock() {
  const [r, setR] = useState<TfbReferentiel | null | undefined>(undefined)
  const [busy, setBusy] = useState(false)
  useEffect(() => { void lireTfbuddy().then(setR) }, [])
  const relire = async () => { setBusy(true); setR(await lireTfbuddy(true)); setBusy(false) }
  const quand = (at?: string) => { const d = at ? new Date(at.replace(' ', 'T')) : null; return d && !isNaN(d.getTime()) ? d.toLocaleString('fr-BE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : '' }
  const etat = r === undefined ? null
    : !r ? { ok: false, text: 'Lecture impossible — réessayez.' }
    : r.ok && r.competences.length
      ? { ok: !r.perime, text: `${r.competences.length} compétences · ${r.formations.length} évaluations · lu le ${quand(r.at)}${r.perime ? ` — TF Buddy ne répond plus : ${r.erreur}` : ''}` }
      : { ok: false, text: r.erreur || 'TF Buddy n’a rien renvoyé.' }
  return (
    <Section icon="🎓" title="TF Buddy — référentiel de formation" status={etat ? <Dot on={etat.ok} /> : undefined}
      help={<>L’<b>annexe 9 du DIP</b> (programme de formation et compétences à acquérir) reprend à la génération les <b>compétences</b> et les <b>évaluations de validation</b> tenues dans TF Buddy (Franchise Buddy). Connexion par le <b>compte consultant de l’ERP</b>, rangé dans la table commune erp_cles (saisi dans le Cockpit → Mon compte) : rien à saisir ici. Lecture seule, gardée 6 h ; sans réponse, l’annexe garde la liste de son modèle.</>}>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap', marginTop: 12 }}>
        {etat ? <Saved msg={etat} /> : <span style={{ fontSize: '12.5px', color: '#7A736A' }}>Lecture de TF Buddy…</span>}
        <button style={{ ...primary, opacity: busy ? 0.6 : 1 }} disabled={busy} onClick={() => void relire()}>{busy ? 'Lecture…' : '↻ Relire TF Buddy'}</button>
      </div>
    </Section>
  )
}

/* ---------------- Publicités Meta (Assistant expansion) ---------------- */
function MetaAdsBlock() {
  const [r, setR] = useState<MetaAdsEtat | null | undefined>(undefined)
  const [f, setF] = useState({ pageId: '', act: '', dsaBeneficiaire: '', dsaPayeur: '', confidentialite: '' })
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  const poser = (x: MetaAdsEtat | null) => {
    setR(x)
    if (x) setF({ pageId: x.pageId, act: x.act, dsaBeneficiaire: x.dsaBeneficiaire, dsaPayeur: x.dsaPayeur, confidentialite: x.confidentialite })
  }
  useEffect(() => { void lireMetaAds().then((x) => poser(x.d)) }, [])
  const verifier = async () => { setBusy(true); setMsg(null); const x = await lireMetaAds(true); setBusy(false); poser(x.d); if (!x.d) setMsg({ ok: false, text: x.erreur }) }
  const enregistrer = async () => {
    setBusy(true); setMsg(null)
    const x = await reglerMetaAds({ ...f, verifier: true })
    setBusy(false)
    if (!x.d) { setMsg({ ok: false, text: x.erreur }); return }
    poser(x.d); setMsg({ ok: !x.d.erreur, text: x.d.erreur ? 'Enregistré — Meta répond : ' + x.d.erreur : 'Enregistré et vérifié chez Meta.' })
  }
  const j = r?.jeton
  return (
    <Section icon="📣" title="Publicités Meta" status={r ? <Dot on={r.pret} /> : undefined}
      help={<>Les publicités de l’<b>Assistant expansion</b> (formulaire de prospects, campagne, pub) sont créées par le CRM lui-même, avec l’<b>application Meta commune</b> de l’ERP — celle de Social & Ads : son jeton d’utilisateur système (gardé dans erp_cles, jamais renvoyé à l’écran) doit avoir le compte publicitaire et la Page parmi ses ressources. Tout est créé <b>en pause</b> ; « Publier » se fait dans l’assistant.</>}>
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 12 }}>
        <div><label style={label} title="L’application commune de l’ERP se règle dans Connexions › Meta › Formulaires de prospects">Application Meta</label>
          <div style={{ ...input, background: '#FBF9F5', color: r?.appId && r.tokenSet ? '#1C1A17' : '#9B2C2C' }}>
            {r?.appId ? `${r.appId}${r.appSource ? ` · ${r.appSource}` : ''}${r.tokenSet ? '' : ' · jeton absent'}` : '⚠ connexion commune absente'}
          </div></div>
        <div><label style={label}>Compte publicitaire</label>
          {r?.comptes?.length ? <select style={input} value={f.act} onChange={(e) => setF({ ...f, act: e.target.value })}><option value="">—</option>{r.comptes.map((c) => <option key={c.id} value={c.id}>{c.nom} ({c.id})</option>)}</select>
            : <input style={input} placeholder="act_123…" value={f.act} onChange={(e) => setF({ ...f, act: e.target.value })} />}</div>
        <div><label style={label}>Page Facebook</label>
          {r?.pages?.length ? <select style={input} value={f.pageId} onChange={(e) => setF({ ...f, pageId: e.target.value })}><option value="">—</option>{r.pages.map((p) => <option key={p.id} value={p.id}>{p.nom}</option>)}</select>
            : <input style={input} value={f.pageId} onChange={(e) => setF({ ...f, pageId: e.target.value })} />}</div>
        <div><label style={label} title="Règlement européen sur les services numériques : qui bénéficie de la publicité et qui la paie">DSA : bénéficiaire</label><input style={input} value={f.dsaBeneficiaire} onChange={(e) => setF({ ...f, dsaBeneficiaire: e.target.value })} /></div>
        <div><label style={label}>DSA : payeur</label><input style={input} value={f.dsaPayeur} onChange={(e) => setF({ ...f, dsaPayeur: e.target.value })} /></div>
        <div><label style={label}>Page de confidentialité (formulaire)</label><input style={input} value={f.confidentialite} onChange={(e) => setF({ ...f, confidentialite: e.target.value })} /></div>
      </div>
      {j && (
        <div style={{ fontSize: '12.5px', marginTop: 12, color: j.valide && !j.manque.length ? '#1A6629' : '#9B2C2C' }}>
          {j.valide ? '✓ Jeton valide' : '⚠ Jeton refusé par Meta'}{j.expire ? ` · expire le ${new Date(j.expire * 1000).toLocaleDateString('fr-BE')}` : ' · n’expire pas'}
          {!j.appOk && ' · ⚠ créé pour une autre application'}{j.manque.length ? ` · permissions manquantes : ${j.manque.join(', ')}` : ''}
        </div>
      )}
      {r?.erreur && <div style={{ fontSize: '12.5px', marginTop: 8, color: '#9B2C2C' }}>⚠ {r.erreur}</div>}
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap', marginTop: 14 }}>
        <Saved msg={msg} />
        <span style={{ display: 'flex', gap: 8 }}>
          <button style={{ ...primary, background: '#EDE7DE', color: '#1C1A17', opacity: busy ? 0.6 : 1 }} disabled={busy} onClick={() => void verifier()}>Vérifier chez Meta</button>
          <button style={{ ...primary, opacity: busy ? 0.6 : 1 }} disabled={busy} onClick={() => void enregistrer()}>Enregistrer</button>
        </span>
      </div>
    </Section>
  )
}

/* ---------------- Clés d'intégration (table commune erp_cles) ---------------- */
function ClesBlock() {
  const [r, setR] = useState<{ cles: CleIntegration[]; reprise: { le?: string; passees?: string[]; echecs?: string[]; illisibles?: string[]; erreur?: string } | null } | null | undefined>(undefined)
  useEffect(() => { void lireCles().then((x) => setR(x.d)) }, [])
  return (
    <Section icon="🔐" title="Clés d’intégration" status={r ? <Dot on={r.cles.every((c) => c.lisible)} /> : undefined}
      help={<>Toutes les clés d’intégration (Meta, e-mail, SMS, IA, Google, TF Buddy, Cockpit, DocuSign…) et les secrets internes sont rangés dans la base, dans <b>erp_cles</b>, la table commune de l’ERP (une ligne par clé, avec sa valeur) : les portails Marketing, Pilotage et Formations y lisent les clés <b>communes</b> (Meta, e-mail, SMS, IA, Google), jamais les réglages du Recrutement. La sauvegarde de la base les emporte. À l’écran, seuls les quatre derniers caractères s’affichent. Pour changer une clé : son bloc, ici dans Connexions.</>}>
      {r === undefined ? <div style={{ fontSize: '12.5px', color: '#7A736A', marginTop: 12 }}>Lecture…</div> : !r ? <div style={{ fontSize: '12.5px', color: '#9B2C2C', marginTop: 12 }}>Lecture impossible.</div> : (
        <div style={{ marginTop: 12 }}>
          {!!r.reprise?.illisibles?.length && <div style={{ fontSize: '12.5px', color: '#9B2C2C', marginBottom: 8 }}>⚠ Clés chiffrées par la première version, illisibles : {r.reprise.illisibles.join(', ')} — ressaisissez-les dans leur bloc.</div>}
          {r.reprise?.erreur && <div style={{ fontSize: '12.5px', color: '#9B2C2C', marginBottom: 8 }}>⚠ {r.reprise.erreur}</div>}
          {r.cles.map((c) => (
            <div key={c.nom} style={{ display: 'flex', gap: 10, alignItems: 'center', padding: '5px 0', borderTop: '1px solid rgba(34,34,34,.07)', fontSize: '13px' }}>
              <span style={{ width: 200, flex: '0 0 auto', color: '#5C5852' }}>{c.integration}</span>
              <span title={c.portail === 'commun' ? 'Clé commune : lue aussi par les autres portails' : 'Propre à ce portail'} style={{ width: 92, flex: '0 0 auto', height: 20, lineHeight: '20px', textAlign: 'center', borderRadius: 6, fontSize: '11.5px', background: c.portail === 'commun' ? '#F6E7CE' : '#EDE7DE', color: c.portail === 'commun' ? '#7A5207' : '#5C5852' }}>{({ commun: 'Commune', rec: 'Recrutement', mar: 'Marketing', pil: 'Pilotage', frm: 'Formations' } as Record<string, string>)[c.portail] ?? c.portail}</span>
              <code style={{ flex: 1, minWidth: 0, fontSize: '12.5px' }}>{c.nom}</code>
              <span style={{ width: 70, flex: '0 0 auto', textAlign: 'right' }}>{c.indice}</span>
              <span style={{ width: 96, flex: '0 0 auto', textAlign: 'right', color: '#7A736A', fontSize: '12px' }}>{c.le.slice(8, 10)}/{c.le.slice(5, 7)}/{c.le.slice(0, 4)}</span>
              <span style={{ width: 70, flex: '0 0 auto', textAlign: 'right', fontSize: '12px', color: c.lisible ? '#1A6629' : '#9B2C2C' }}>{c.lisible ? '✓ lisible' : '⚠ illisible'}</span>
            </div>
          ))}
          {!r.cles.length && <div style={{ fontSize: '12.5px', color: '#7A736A' }}>Aucune clé pour l’instant.</div>}
        </div>
      )}
    </Section>
  )
}

/* ---------------- Étude de faisabilité (Scouting recopié du BO) ---------------- */
function ScoutingBlock() {
  const [r, setR] = useState<ScoutingReglages | null | undefined>(undefined)
  const [cle, setCle] = useState('')
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  useEffect(() => { void lireScoutingReglages().then((x) => setR(x.d)) }, [])
  const ecrire = async (k: string) => {
    setBusy(true); setMsg(null)
    const x = await majScoutingReglages(k)
    setBusy(false)
    if (!x.d) { setMsg({ ok: false, text: x.erreur }); return }
    setR(x.d); setCle(''); setMsg({ ok: true, text: k ? 'Clé Google enregistrée.' : 'Clé Google retirée.' })
  }
  const SOURCE: Record<string, string> = { crm: 'clé de l’ERP', env: 'clé du serveur', '': '' }
  const etat = r === undefined ? null : !r ? { ok: false, text: 'Lecture impossible.' }
    : r.google.configure ? { ok: true, text: `Google Places : ${SOURCE[r.source]} (${r.google.empreinte}) · ${r.secteurs}/9 secteurs OpenStreetMap en cache · ${r.zones} zone${r.zones > 1 ? 's' : ''} retenue${r.zones > 1 ? 's' : ''}` }
    : { ok: false, text: 'Aucune clé Google : les notes et avis des concurrents ne se lisent pas.' }
  return (
    <Section icon="🔎" title="Étude de faisabilité (Scouting)" status={etat ? <Dot on={etat.ok} /> : undefined}
      help={<>Le module Scouting, <b>propre au Recrutement</b> (Développement → Étude de faisabilité) : ses zones retenues, notes, hypothèses et son cache OpenStreetMap vivent dans ses tables <b>crm_scouting_*</b> (reprises une fois du Cockpit, qui garde les siennes). La <b>clé Google Places</b> sert aux notes et avis des concurrents : c’est la clé Google commune de l’ERP (table erp_cles).</>}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', marginTop: 12 }}>
        <input value={cle} onChange={(e) => setCle(e.target.value)} placeholder={r?.source === 'crm' ? 'Nouvelle clé Google (remplace)' : 'Clé Google Places'} autoComplete="off"
          style={{ flex: '1 1 260px', minWidth: 0, border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '7px 10px', fontSize: 13, fontFamily: 'inherit' }} />
        <button style={{ ...primary, opacity: busy || !cle.trim() ? 0.6 : 1 }} disabled={busy || !cle.trim()} onClick={() => void ecrire(cle.trim())}>Enregistrer</button>
        {r?.source === 'crm' && <button style={{ ...primary, background: '#EDE7DE', color: '#1C1A17' }} disabled={busy} onClick={() => void ecrire('')}>Retirer la clé</button>}
      </div>
      <div style={{ marginTop: 10 }}>{msg ? <Saved msg={msg} /> : etat ? <Saved msg={etat} /> : <span style={{ fontSize: '12.5px', color: '#7A736A' }}>Lecture…</span>}</div>
    </Section>
  )
}

/* ---------------- Google Agenda ---------------- */
function GoogleBlock({ settings, onSaved }: { settings: AiSettings; onSaved: (s: AiSettings) => void }) {
  const [json, setJson] = useState('')
  const [cal, setCal] = useState(settings.gcalCalendarId ?? '')
  const [cal2, setCal2] = useState(settings.gcalCalendarId2 ?? '')
  const [mapsKey, setMapsKey] = useState(settings.mapsApiKey ?? '')
  const [saving, setSaving] = useState(false)
  const [testing, setTesting] = useState(false)
  const [accessible, setAccessible] = useState<GcalCalendar[] | null>(null)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  const payload = (): Parameters<typeof saveSettings>[0] => {
    const d: Parameters<typeof saveSettings>[0] = { googleCalendarId: cal.trim(), googleCalendarId2: cal2.trim(), mapsApiKey: mapsKey.trim() }
    if (json.trim()) d.googleServiceAccount = json.trim()
    return d
  }
  const save = async () => {
    setSaving(true); setMsg(null)
    const r = await saveSettings(payload())
    setSaving(false)
    if (r) { setJson(''); onSaved(r); setMsg({ ok: true, text: 'Google Agenda enregistré.' }) } else setMsg({ ok: false, text: 'Échec (vérifiez le JSON du compte de service).' })
  }
  const runTest = async () => {
    setTesting(true); setMsg(null); setAccessible(null)
    const saved = await saveSettings(payload())   // enregistre d'abord la config saisie
    if (saved) { setJson(''); onSaved(saved) }
    const t = await testGcal()
    setTesting(false)
    if (t.ok) { setMsg({ ok: true, text: 'Connexion Google Agenda OK ✓' + (t.secondary ? ' (agenda principal + 2ᵉ)' : '') }); return }
    setAccessible(t.accessible ?? [])
    const parts: string[] = []
    if (t.primary && !t.primary.ok) parts.push('Principal : ' + (t.primary.error || 'échec'))
    if (t.secondary && !t.secondary.ok) parts.push('2ᵉ agenda : ' + (t.secondary.error || 'échec'))
    setMsg({ ok: false, text: parts.join(' · ') || (t.error === 'gcal_not_configured' ? 'Renseignez le compte de service et l’ID d’agenda avant de tester.' : t.error) || 'Échec du test.' })
  }
  return (
    <Section icon="📅" title="Google — Agenda & adresses" status={<Dot on={!!settings.gcalConfigured} />}
      help={<><b>Agenda</b> : le CRM crée vos RDV dans Google Agenda via un <b>compte de service</b> (JSON) ; collez-le, indiquez l'<b>ID de l'agenda</b> et <b>partagez cet agenda</b> avec l'adresse du compte de service. Le <b>2ᵉ agenda</b> est une copie facultative. <b>Adresses</b> : une <b>clé Google Maps</b> active la saisie assistée d'adresses (Places) dans les Lieux et les RDV. Tous les réglages Google sont regroupés ici.</>}>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 12, marginTop: 12 }}>
        <div>
          <label style={label}>Compte de service (JSON) {settings.gcalConfigured ? '— laisser vide pour conserver' : ''}</label>
          <textarea style={{ ...input, minHeight: 96, resize: 'vertical', fontFamily: 'ui-monospace,Menlo,monospace', fontSize: '12px' }} value={json} onChange={(e) => setJson(e.target.value)} placeholder='{ "type": "service_account", "project_id": … }' />
        </div>
        <div><label style={label}>ID de l'agenda (recruteur)</label><input style={input} value={cal} onChange={(e) => setCal(e.target.value)} placeholder="agenda@group.calendar.google.com" /></div>
        <div><label style={label}>2ᵉ agenda — copie (facultatif)</label><input style={input} value={cal2} onChange={(e) => setCal2(e.target.value)} placeholder="agenda-equipe@group.calendar.google.com" /></div>
        <InfoNote>Google Cloud : compte de service + API Calendar activée ; partagez chaque agenda avec son adresse (droit « Apporter des modifications »).</InfoNote>
        {settings.gcalServiceEmail && (
          <CodeNote
            label="Adresse à partager sur vos agendas"
            hint={<>Dans Google Agenda → <b>Paramètres de l'agenda → Partager avec…</b>, ajoutez cette adresse avec le droit <b>« Apporter des modifications aux événements »</b>.</>}
            value={settings.gcalServiceEmail}
          />
        )}
        <div style={{ borderTop: '1px solid rgba(34,34,34,.08)', paddingTop: 12 }}>
          <label style={label}>Clé Google Maps — autocomplétion d'adresses (Places)</label>
          <input style={input} value={mapsKey} onChange={(e) => setMapsKey(e.target.value)} placeholder="AIza…" autoComplete="off" />
          <div style={{ fontSize: '11px', color: '#B8B2A8', marginTop: 6, lineHeight: 1.5 }}>Clé « navigateur » : activez <b>Places API</b> + <b>Maps JavaScript API</b> + la facturation ; restreignez-la par référent.</div>
        </div>
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap' }}>
          <Saved msg={msg} />
          <div style={{ display: 'flex', gap: 8 }}>
            <button style={{ ...btn, opacity: testing || saving ? 0.6 : 1 }} disabled={testing || saving} onClick={runTest}>{testing ? 'Test…' : '📅 Tester l\'agenda'}</button>
            <button style={{ ...primary, opacity: saving ? 0.6 : 1 }} disabled={saving} onClick={save}>{saving ? 'Enregistrement…' : 'Enregistrer'}</button>
          </div>
        </div>
        {accessible !== null && (
          accessible.length > 0 ? (
            <div style={{ background: '#F6F2FA', border: '1px solid rgba(90,60,120,.16)', borderRadius: 10, padding: '10px 12px' }}>
              <div style={{ fontSize: '11.5px', fontWeight: 400, color: '#5A3C78', marginBottom: 7 }}>Agendas accessibles au compte de service</div>
              <div style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
                {accessible.map((c) => (
                  <div key={c.id} style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                    <div style={{ flex: 1, minWidth: 0 }}>
                      <div style={{ fontSize: '12.5px', fontWeight: 400, color: '#1C1A17', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{c.summary || c.id}</div>
                      <div style={{ fontFamily: 'ui-monospace,Menlo,monospace', fontSize: '10.5px', color: '#7A7488', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{c.id} · {c.accessRole}</div>
                    </div>
                    <button onClick={() => setCal(c.id)} style={{ flex: '0 0 auto', background: '#fff', border: '1px solid rgba(90,60,120,.28)', color: '#5A3C78', borderRadius: 8, padding: '5px 11px', fontSize: '11.5px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }}>Utiliser</button>
                  </div>
                ))}
              </div>
              <div style={{ fontSize: '11px', color: '#7A7488', marginTop: 8 }}>Droit « writer » ou « owner » requis pour créer des RDV.</div>
            </div>
          ) : (
            <InfoNote><b>« Agenda introuvable »</b> = mauvais ID ou agenda non partagé ; <b>« Accès refusé »</b> = partagé en lecture seule → passez le partage en <b>« Apporter des modifications aux événements »</b>.</InfoNote>
          )
        )}
      </div>
    </Section>
  )
}

/* ---------------- Lieux de rendez-vous ---------------- */
function LocationsBlock({ settings, onSaved }: { settings: AiSettings; onSaved: (s: AiSettings) => void }) {
  const [list, setList] = useState<AppLocation[]>(settings.apptLocations ?? [])
  const [label, setLabelDraft] = useState('')
  const [address, setAddress] = useState('')
  const [saving, setSaving] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  const addrRef = useRef<HTMLInputElement>(null)
  const persist = async (next: AppLocation[]) => {
    setSaving(true); setMsg(null)
    const r = await saveSettings({ apptLocations: next })
    setSaving(false)
    if (r) { setList(r.apptLocations ?? next); onSaved(r); setMsg({ ok: true, text: 'Lieux enregistrés.' }) } else setMsg({ ok: false, text: 'Échec de l\'enregistrement.' })
  }
  const add = async () => {
    const lab = label.trim(); const adr = address.trim()
    if (!lab && !adr) return
    setLabelDraft(''); setAddress('')
    await persist([...list, { label: lab, address: adr }])
  }
  const remove = async (i: number) => { await persist(list.filter((_, j) => j !== i)) }
  // Responsable du site : enregistré à la sortie du champ (pas à chaque frappe).
  const patchManager = async (i: number, p: Partial<AppLocation>) => {
    const next = list.map((l, j) => (j === i ? { ...l, ...p } : l))
    setList(next)
    await persist(next)
  }
  const suggest = (name: string) => { setLabelDraft(name); setTimeout(() => addrRef.current?.focus(), 0) }
  const existingLabels = list.map((l) => l.label)
  const mgrInput: React.CSSProperties = { ...input, fontSize: '12.5px', padding: '8px 10px' }
  return (
    <Section icon="📍" title="Lieux de rendez-vous & responsables de site" status={<Dot on={list.length > 0} />}
      help={<>Chaque lieu = un <b>nom</b> (ex. « Centrale ») et son <b>adresse</b> réelle. L'adresse est utilisée par Google Agenda (carte) et dans l'invitation du candidat ; le nom sert juste à le reconnaître. Ces lieux sont ensuite <b>proposés en autocomplétion</b> dans le champ « Lieu » d'un RDV et d'une étape. Le <b>responsable du site</b> (nom, téléphone, e-mail) alimente les variables <b>{'{responsable_site}'}</b>, <b>{'{tel_responsable_site}'}</b> et <b>{'{email_responsable_site}'}</b> des e-mails d'étape — résolues d'après le lieu du prochain rendez-vous du candidat.</>}>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 12, marginTop: 12 }}>
        <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
          {list.map((l, i) => (
            <div key={i} style={{ background: '#FBF9F5', border: '1px solid rgba(34,34,34,.1)', borderRadius: 10, padding: '9px 12px' }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
                <span style={{ flex: '0 0 auto', fontSize: 14 }}>📍</span>
                <span style={{ flex: 1, minWidth: 0 }}>
                  {l.label && <span style={{ display: 'block', fontSize: '13px', fontWeight: 400, color: '#1C1A17', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{l.label}</span>}
                  <span style={{ display: 'block', fontSize: l.label ? '11.5px' : '13px', color: l.address ? '#7A736A' : '#B8B2A8', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{l.address || 'adresse à préciser au RDV'}</span>
                </span>
                <button onClick={() => remove(i)} disabled={saving} aria-label="Retirer" style={{ flex: '0 0 auto', background: 'none', border: 'none', color: '#9B2C2C', fontSize: 16, cursor: 'pointer', lineHeight: 1 }}>✕</button>
              </div>
              <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 8, marginTop: 8 }}>
                <input key={'m' + i + (l.manager ?? '')} style={mgrInput} defaultValue={l.manager ?? ''} placeholder="Responsable du site"
                  onBlur={(e) => { const v = e.target.value.trim(); if (v !== (l.manager ?? '')) void patchManager(i, { manager: v }) }} />
                <input key={'p' + i + (l.managerPhone ?? '')} style={mgrInput} defaultValue={l.managerPhone ?? ''} placeholder="Téléphone — +32 4 …"
                  onBlur={(e) => { const v = e.target.value.trim(); if (v !== (l.managerPhone ?? '')) void patchManager(i, { managerPhone: v }) }} />
                <input key={'e' + i + (l.managerEmail ?? '')} type="email" style={mgrInput} defaultValue={l.managerEmail ?? ''} placeholder="E-mail du responsable"
                  onBlur={(e) => { const v = e.target.value.trim(); if (v !== (l.managerEmail ?? '')) void patchManager(i, { managerEmail: v }) }} />
              </div>
            </div>
          ))}
          {list.length === 0 && <div style={{ fontSize: '12.5px', color: '#B8B2A8', textAlign: 'center', padding: '10px', border: '1px dashed rgba(34,34,34,.14)', borderRadius: 10 }}>Aucun lieu enregistré.</div>}
        </div>
        {['Centrale', 'Magasin Pilote (Maison Mère)', 'Franchisé'].some((s) => !existingLabels.includes(s)) && (
          <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6, alignItems: 'center' }}>
            <span style={{ fontSize: '11px', color: '#7A736A', marginRight: 2 }}>Pré-remplir un nom :</span>
            {['Centrale', 'Magasin Pilote (Maison Mère)', 'Franchisé'].filter((s) => !existingLabels.includes(s)).map((s) => (
              <button key={s} onClick={() => suggest(s)}
                style={{ fontSize: '11.5px', background: '#EDE7DE', color: '#6b4420', border: '1px solid rgba(107,68,32,.15)', borderRadius: 8, padding: '4px 11px', cursor: 'pointer', fontFamily: FONT }}>{s}</button>
            ))}
          </div>
        )}
        <div style={{ display: 'grid', gridTemplateColumns: '160px 1fr auto', gap: 8 }} className="crm-loc-grid">
          <input style={input} value={label} onChange={(e) => setLabelDraft(e.target.value)} placeholder="Nom (ex. Centrale)" />
          <AddressAutocomplete value={address} onChange={setAddress} apiKey={settings.mapsApiKey} inputRef={addrRef} style={input} placeholder={settings.mapsApiKey ? 'Tapez pour rechercher une adresse…' : 'Adresse — ex. Rue de l\'Industrie 5, 1400 Nivelles'} />
          <button style={{ ...primary, opacity: saving ? 0.6 : 1 }} disabled={saving} onClick={add}>+ Ajouter</button>
        </div>
        <Saved msg={msg} />
      </div>
    </Section>
  )
}

/* ---------------- Rattachement des fiches à leur emplacement ----------------
 * La localisation d'un candidat est saisie en texte : « Tubize », « Tubize — »
 * et « tubize » y désignent le même endroit sans que la base le sache. Ce bloc
 * remplace ce texte par un vrai lien, sans jamais deviner à la place du métier :
 * il montre d'abord ce qu'il ferait, et n'écrit que les fiches certaines. */
function LienEmplacementsBlock() {
  const [rap, setRap] = useState<RapportLiens | null>(null)
  const [enCours, setEnCours] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)

  const simuler = async () => {
    setEnCours(true); setMsg(null)
    const r = await linkCandidatesToOpps(false)
    setEnCours(false)
    if (r) setRap(r); else setMsg({ ok: false, text: 'Impossible de lire les fiches.' })
  }
  const appliquer = async () => {
    setEnCours(true); setMsg(null)
    const r = await linkCandidatesToOpps(true)
    if (!r) { setEnCours(false); setMsg({ ok: false, text: "Échec du rattachement." }); return }
    // Le POST rapporte ce qu'il VIENT de faire ; l'afficher tel quel laisserait
    // « 4 à rattacher » à l'écran alors qu'il n'en reste aucune. On relit donc
    // l'état réel — c'est ce qui reste à faire qui intéresse, pas le bilan.
    const apres = await linkCandidatesToOpps(false)
    setEnCours(false)
    setRap(apres ?? r)
    setMsg({ ok: true, text: `${r.lies.length} fiche${r.lies.length > 1 ? 's' : ''} rattachée${r.lies.length > 1 ? 's' : ''}.` })
  }

  const aFaire = rap ? rap.lies.length : 0
  const reste = rap ? rap.ambigus.length + rap.orphelins.length : 0

  return (
    <Section icon="📍" title="Rattacher les fiches à leur emplacement"
      status={<Dot on={rap !== null && aFaire === 0 && rap.deja > 0} />}
      help={<>La localisation d'une fiche est du <b>texte libre</b> : « Tubize », « Tubize — » et « tubize » sont trois endroits différents pour la base. Ce bouton établit le <b>vrai lien</b>. Trois règles, de la plus sûre à la plus large : <b>libellé exact</b>, <b>code postal</b>, puis <b>ville seule</b>. Dès qu'une fiche peut correspondre à <b>plusieurs</b> emplacements, elle est déclarée <b>ambiguë</b> et laissée telle quelle — c'est à vous de trancher, depuis la fiche. <b>Voir ce qui serait fait</b> n'écrit rien.</>}>
      <div style={{ padding: '4px 20px 18px', display: 'flex', flexDirection: 'column', gap: 12 }}>
        <div style={{ display: 'flex', gap: 9, flexWrap: 'wrap' }}>
          <button onClick={simuler} disabled={enCours}
            style={{ border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '9px 18px', fontSize: '13px', fontWeight: 400, cursor: enCours ? 'default' : 'pointer', fontFamily: FONT }}>
            {enCours ? '…' : 'Voir ce qui serait fait'}
          </button>
          {aFaire > 0 && (
            <button onClick={appliquer} disabled={enCours}
              style={{ border: 'none', background: '#8D1D2C', color: '#fff', borderRadius: 8, padding: '9px 18px', fontSize: '13px', fontWeight: 400, cursor: enCours ? 'default' : 'pointer', fontFamily: FONT }}>
              Rattacher les {aFaire} fiche{aFaire > 1 ? 's' : ''} certaine{aFaire > 1 ? 's' : ''}
            </button>
          )}
        </div>

        {rap && (
          <>
            <div style={{ display: 'flex', gap: 18, flexWrap: 'wrap', fontSize: '12.5px' }}>
              <span><b>{rap.lies.length}</b> à rattacher</span>
              <span style={{ color: rap.ambigus.length ? '#8A6215' : '#7A736A' }}><b>{rap.ambigus.length}</b> ambiguë{rap.ambigus.length > 1 ? 's' : ''}</span>
              <span style={{ color: rap.orphelins.length ? '#8D1D2C' : '#7A736A' }}><b>{rap.orphelins.length}</b> sans emplacement</span>
              <span style={{ color: '#7A736A' }}><b>{rap.deja}</b> déjà rattachée{rap.deja > 1 ? 's' : ''}</span>
            </div>

            {/* Ce qui demande une décision passe AVANT ce qui est acquis : une
                liste de succès qu'il faut faire défiler cache le vrai travail. */}
            {rap.ambigus.length > 0 && (
              <ListeLiens titre="À trancher — plusieurs emplacements possibles" ton="#8A6215"
                lignes={rap.ambigus.map((a) => ({ id: a.id, gauche: a.nom, zone: a.zone, droite: a.choix.map((c) => c.emplacement).join('  ou  ') }))} />
            )}
            {rap.orphelins.length > 0 && (
              <ListeLiens titre="Sans emplacement — à corriger sur la fiche" ton="#8D1D2C"
                lignes={rap.orphelins.map((o) => ({ id: o.id, gauche: o.nom, zone: o.zone, droite: o.raison }))} />
            )}
            {rap.lies.length > 0 && (
              <ListeLiens titre={rap.applique ? 'Rattachées' : 'Seront rattachées'} ton="#1A6629"
                lignes={rap.lies.map((l) => ({ id: l.id, gauche: l.nom, zone: l.zone, droite: `${l.emplacement}  ·  ${l.regle}` }))} />
            )}
            {rap.lies.length === 0 && reste === 0 && (
              <div style={{ fontSize: '12.5px', color: '#7A736A' }}>Tout est déjà rattaché — rien à faire.</div>
            )}
          </>
        )}
        <Saved msg={msg} />
      </div>
    </Section>
  )
}

/** Liste repliée dans une hauteur fixe : 300 fiches ne doivent pas noyer la page. */
function ListeLiens({ titre, ton, lignes }: {
  titre: string; ton: string; lignes: { id: number; gauche: string; zone: string; droite: string }[]
}) {
  return (
    <div>
      <div style={{ fontSize: '10.5px', letterSpacing: '.14em', textTransform: 'uppercase', color: ton, fontWeight: 400, marginBottom: 7 }}>
        {titre} · {lignes.length}
      </div>
      <div style={{ maxHeight: 210, overflowY: 'auto', border: '1px solid rgba(34,34,34,.1)', borderRadius: 10 }}>
        {lignes.map((l, i) => (
          <div key={l.id} style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '7px 12px', fontSize: '12.5px', borderTop: i === 0 ? 'none' : '1px solid rgba(34,34,34,.07)' }}>
            <span style={{ flex: '0 0 190px', fontWeight: 400, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{l.gauche}</span>
            <span style={{ flex: '0 0 180px', color: '#7A736A', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>« {l.zone} »</span>
            <span style={{ flex: 1, minWidth: 0, color: ton, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{l.droite}</span>
          </div>
        ))}
      </div>
    </div>
  )
}

/* ---------------- Mise en page des documents (papier à en-tête) ---------------- */
function DocLayoutBlock({ settings, onSaved }: { settings: AiSettings; onSaved: (s: AiSettings) => void }) {
  const [html, setHtml] = useState(settings.docLayout || '')
  const [brkCh, setBrkCh] = useState(!!settings.docBreakChapters)
  const [brkSub, setBrkSub] = useState(!!settings.docBreakSubchapters)
  const [saving, setSaving] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  const logo = (() => { try { return new URL('img/logo.png', document.baseURI).href } catch { return 'img/logo.png' } })()
  const effective = (html.trim() || DEFAULT_DOC_LAYOUT).replace(/\{\{?\s*logo\s*\}?\}/g, logo)
  const preview = effective.replace(/\{\{?\s*contenu\s*\}?\}/, '<p class="doc-kicker">Attestation</p><h1>Objet du document</h1><p>Bonjour «Prénom du candidat»,</p><p>Ceci est un aperçu : votre texte de modèle s\'affichera ici, <b>habillé de cette mise en page</b>. Les variables seront remplacées à la génération.</p><p>Cordialement,</p><div class="doc-sign"><span class="doc-sign__name">«Représentant»</span><span class="doc-sign__role">L\'Atelier By</span></div>')
  const save = async () => {
    setSaving(true); setMsg(null)
    const r = await saveSettings({ docLayout: html, docBreakChapters: brkCh, docBreakSubchapters: brkSub })
    setSaving(false)
    if (r) { onSaved(r); setMsg({ ok: true, text: 'Mise en page enregistrée.' }) } else setMsg({ ok: false, text: 'Échec de l\'enregistrement.' })
  }
  return (
    <Section icon="🎨" title="Mise en page des documents" status={<Dot on={!!settings.docLayout} />}
      help={<>Séparez le <b>design</b> du <b>contenu</b> : l'habillage (logo, polices, marges, en-tête/pied) se règle ici <b>une seule fois</b>. Placez <code>{'{{contenu}}'}</code> là où le texte de vos modèles doit s'insérer. Vos modèles ne contiennent alors que le <b>texte + les variables</b> ; l'aperçu et le PDF appliquent automatiquement cette mise en page. Champ vide = mise en page par défaut L'Atelier By.</>}>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 12, marginTop: 12 }}>
        <div>
          <label style={label}>Gabarit HTML/CSS — <code style={{ background: '#EDE7DE', borderRadius: 4, padding: '1px 5px' }}>{'{{contenu}}'}</code> pour le texte</label>
          <textarea style={{ ...input, minHeight: 190, fontFamily: 'ui-monospace,Menlo,monospace', fontSize: '12px', lineHeight: 1.5, resize: 'vertical' }} value={html} onChange={(e) => setHtml(e.target.value)} placeholder={DEFAULT_DOC_LAYOUT} />
        </div>
        <div>
          <div style={{ fontSize: '11px', color: '#7A736A', marginBottom: 6 }}>Aperçu (avec un contenu d'exemple) :</div>
          <iframe title="aperçu-mise-en-page" srcDoc={preview} sandbox="" style={{ width: '100%', height: 300, border: '1px solid rgba(34,34,34,.14)', borderRadius: 10, background: '#fff' }} />
        </div>
        <div style={{ background: '#FBF9F5', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: '13px 15px' }}>
          <div style={{ fontSize: '12.5px', fontWeight: 400, color: '#1C1A17', marginBottom: 10 }} title="S'applique au PDF / à l'impression">Sauts de page automatiques</div>
          <label style={{ display: 'flex', alignItems: 'center', gap: 9, cursor: 'pointer', marginBottom: 8 }}>
            <input type="checkbox" checked={brkCh} onChange={(e) => setBrkCh(e.target.checked)} style={{ width: 16, height: 16, accentColor: ACCENT }} />
            <span style={{ fontSize: '13px' }}>Saut de page avant chaque <b>chapitre</b> <span style={{ color: '#7A736A' }}>(titre de niveau 2 — H2)</span></span>
          </label>
          <label style={{ display: 'flex', alignItems: 'center', gap: 9, cursor: 'pointer' }}>
            <input type="checkbox" checked={brkSub} onChange={(e) => setBrkSub(e.target.checked)} style={{ width: 16, height: 16, accentColor: ACCENT }} />
            <span style={{ fontSize: '13px' }}>Saut de page avant chaque <b>sous-chapitre</b> <span style={{ color: '#7A736A' }}>(titre de niveau 3 — H3)</span></span>
          </label>
        </div>
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap' }}>
          <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
            <button style={btn} onClick={() => setHtml(DEFAULT_DOC_LAYOUT)}>Charger le modèle par défaut</button>
            <Saved msg={msg} />
          </div>
          <button style={{ ...primary, opacity: saving ? 0.6 : 1 }} disabled={saving} onClick={save}>{saving ? 'Enregistrement…' : 'Enregistrer'}</button>
        </div>
      </div>
    </Section>
  )
}

/* ---------------- Mise en page des e-mails ---------------- */
function MailLayoutBlock({ settings, onSaved }: { settings: AiSettings; onSaved: (s: AiSettings) => void }) {
  const [html, setHtml] = useState(settings.mailLayout || '')
  const [htmlOn, setHtmlOn] = useState(settings.mailHtml !== false)
  const [saving, setSaving] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  const example = textToEmailHtml("Bonjour Prénom,\n\nVoici les informations pour la prochaine étape de votre parcours de franchise avec L'Atelier By. N'hésitez pas à revenir vers nous pour toute question.\n\nÀ très bientôt,\nL'équipe recrutement")
  const preview = applyMailLayout(html, example)
  const save = async () => {
    setSaving(true); setMsg(null)
    const r = await saveSettings({ mailLayout: html, mailHtml: htmlOn })
    setSaving(false)
    if (r) { onSaved(r); setMsg({ ok: true, text: 'Mise en page e-mail enregistrée.' }) } else setMsg({ ok: false, text: 'Échec de l\'enregistrement.' })
  }
  return (
    <Section icon="✉" title="Mise en page des e-mails" status={<Dot on={htmlOn} />}
      help={<>Vos e-mails d'étape et invitations RDV partent habillés de la charte L'Atelier By. <b>Attention :</b> les messageries (Gmail, Outlook, Apple Mail) ne comprennent <b>pas</b> le même CSS que les documents PDF — d'où une mise en page e-mail <b>dédiée</b> (tableaux HTML, styles en ligne). Placez <code>{'{{contenu}}'}</code> à l'endroit du texte et <code>{'{{logo}}'}</code> pour le logo. Le texte que vous tapez reste en clair ; il est converti en paragraphes puis inséré ici. Champ vide = habillage par défaut. Vous pouvez aussi tout désactiver pour repasser en texte brut.</>}>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 12, marginTop: 12 }}>
        <label style={{ display: 'flex', alignItems: 'center', gap: 10, cursor: 'pointer' }}>
          <button type="button" onClick={() => setHtmlOn((v) => !v)} aria-label="Basculer l'habillage HTML"
            style={{ width: 46, height: 27, flex: '0 0 auto', borderRadius: 999, border: 'none', cursor: 'pointer', background: htmlOn ? ACCENT : '#E6E0D8', position: 'relative' }}>
            <span style={{ position: 'absolute', top: 3, left: htmlOn ? 22 : 3, width: 21, height: 21, borderRadius: '50%', background: '#fff', transition: 'left .2s' }} />
          </button>
          <span style={{ fontSize: '13.5px' }}>Envoyer les e-mails <b>habillés en HTML</b> (sinon : texte brut)</span>
        </label>
        <div style={{ opacity: htmlOn ? 1 : 0.5, pointerEvents: htmlOn ? 'auto' : 'none', display: 'flex', flexDirection: 'column', gap: 12 }}>
          <div>
            <label style={label}>Gabarit HTML e-mail — <code style={{ background: '#EDE7DE', borderRadius: 4, padding: '1px 5px' }}>{'{{contenu}}'}</code> pour le texte, <code style={{ background: '#EDE7DE', borderRadius: 4, padding: '1px 5px' }}>{'{{logo}}'}</code> pour le logo</label>
            <textarea style={{ ...input, minHeight: 180, fontFamily: 'ui-monospace,Menlo,monospace', fontSize: '12px', lineHeight: 1.5, resize: 'vertical' }} value={html} onChange={(e) => setHtml(e.target.value)} placeholder={DEFAULT_MAIL_LAYOUT} />
          </div>
          <div>
            <div style={{ fontSize: '11px', color: '#7A736A', marginBottom: 6 }}>Aperçu (tel que le candidat le reçoit) :</div>
            <iframe title="aperçu-mail" srcDoc={preview} sandbox="" style={{ width: '100%', height: 320, border: '1px solid rgba(34,34,34,.14)', borderRadius: 10, background: '#fff' }} />
          </div>
        </div>
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap' }}>
          <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
            <button style={btn} onClick={() => setHtml(DEFAULT_MAIL_LAYOUT)}>Charger le modèle par défaut</button>
            <Saved msg={msg} />
          </div>
          <button style={{ ...primary, opacity: saving ? 0.6 : 1 }} disabled={saving} onClick={save}>{saving ? 'Enregistrement…' : 'Enregistrer'}</button>
        </div>
      </div>
    </Section>
  )
}

/* ---------------- Intelligence artificielle ---------------- */
function AiBlock({ settings, onSaved }: { settings: AiSettings; onSaved: (s: AiSettings) => void }) {
  const [key, setKey] = useState('')
  const [deepl, setDeepl] = useState('')
  const [etatDeepl, setEtatDeepl] = useState<EtatDeepl | null>(null)
  useEffect(() => { if (settings.deeplConfigured) lireEtatDeepl().then(setEtatDeepl) }, [settings.deeplConfigured])
  const [model, setModel] = useState(settings.aiModel || 'claude-opus-5')
  const [polish, setPolish] = useState(settings.notePolishPrompt ?? '')
  const [saving, setSaving] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  const save = async () => {
    setSaving(true); setMsg(null)
    const data: Parameters<typeof saveSettings>[0] = { aiModel: model.trim(), notePolishPrompt: polish.trim() }
    if (key.trim()) data.anthropicApiKey = key.trim()
    if (deepl.trim()) data.deeplApiKey = deepl.trim()
    const r = await saveSettings(data)
    setSaving(false)
    if (r) { setKey(''); setDeepl(''); onSaved(r); if (r.deeplConfigured) lireEtatDeepl().then(setEtatDeepl); setMsg({ ok: true, text: 'Intelligence artificielle enregistrée.' }) } else setMsg({ ok: false, text: 'Échec de l\'enregistrement.' })
  }
  return (
    <Section icon="🤖" title="Intelligence artificielle" status={<Dot on={!!settings.aiConfigured} />}
      help={<>Clé <b>Anthropic</b> (Claude) qui permet au CRM de <b>lire et résumer</b> les documents téléversés (extraction d'infos, points d'attention). Sans clé, le reste du CRM fonctionne normalement — seule l'analyse IA des documents est désactivée. La clé est stockée côté serveur et jamais réaffichée.</>}>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 12, marginTop: 12 }}>
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(190px, 1fr))', gap: 10 }}>
          <div><label style={label}>Clé API Anthropic {settings.aiConfigured ? '(laisser vide pour conserver)' : ''}</label><input style={input} type="password" value={key} onChange={(e) => setKey(e.target.value)} placeholder="sk-ant-…" autoComplete="new-password" /></div>
          <div><label style={label}>Modèle</label><input style={input} value={model} onChange={(e) => setModel(e.target.value)} placeholder="claude-opus-5" /></div>
          <div><label style={label} title="Traductions néerlandaises et anglaises (e-mails, SMS, questionnaires, documents) : DeepL d'abord, l'IA Anthropic ensuite.">Clé API DeepL {settings.deeplConfigured ? '(laisser vide pour conserver)' : ''}</label><input style={input} type="password" value={deepl} onChange={(e) => setDeepl(e.target.value)} placeholder="…:fx" autoComplete="new-password" /></div>
        </div>
        {settings.deeplConfigured && (
          <div style={{ fontSize: 12.5, color: etatDeepl && !etatDeepl.ok ? '#b3261e' : '#5c5852' }}>
            {!etatDeepl ? 'DeepL : lecture du compte…'
              : !etatDeepl.ok ? `⚠ DeepL refuse la clé (HTTP ${etatDeepl.code}${etatDeepl.code === 456 ? ' : quota du mois épuisé' : etatDeepl.code === 403 ? ' : clé refusée' : ''}).`
              : `DeepL ${etatDeepl.plan === 'free' ? 'Free' : 'Pro'} · ${(etatDeepl.utilise ?? 0).toLocaleString('fr-BE')} caractères ce mois-ci${etatDeepl.limite ? ` sur ${etatDeepl.limite.toLocaleString('fr-BE')}` : ''}`}
          </div>
        )}
        <div>
          <label style={label}>Prompt du bouton « ✨ Corriger » des annotations <span style={{ color: '#B8B2A8', fontWeight: 400 }}>(vide = prompt par défaut)</span></label>
          <textarea style={{ ...input, minHeight: 96, resize: 'vertical', lineHeight: 1.5 }} value={polish} onChange={(e) => setPolish(e.target.value)}
            placeholder="Corrige l'orthographe et met en forme…" />
        </div>
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12 }}>
          <Saved msg={msg} />
          <button style={{ ...primary, opacity: saving ? 0.6 : 1 }} disabled={saving} onClick={save}>{saving ? 'Enregistrement…' : 'Enregistrer'}</button>
        </div>
      </div>
    </Section>
  )
}

/* ---------------- Signature électronique (DocuSign) ---------------- */
function DocusignBlock({ settings, onSaved }: { settings: AiSettings; onSaved: (s: AiSettings) => void }) {
  const [ik, setIk] = useState(settings.dsIntegrationKey ?? '')
  const [uid, setUid] = useState(settings.dsUserId ?? '')
  const [acc, setAcc] = useState(settings.dsAccountId ?? '')
  const [base, setBase] = useState(settings.dsBaseUri ?? '')
  const [authBase, setAuthBase] = useState(settings.dsAuthBase || 'account-d.docusign.com')
  const [key, setKey] = useState('')
  const [saving, setSaving] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  const save = async () => {
    setSaving(true); setMsg(null)
    const data: Parameters<typeof saveSettings>[0] = { dsIntegrationKey: ik.trim(), dsUserId: uid.trim(), dsAccountId: acc.trim(), dsBaseUri: base.trim(), dsAuthBase: authBase.trim() }
    if (key.trim()) data.dsPrivateKey = key.trim()
    const r = await saveSettings(data)
    setSaving(false)
    if (r) { setKey(''); onSaved(r); setMsg({ ok: true, text: 'DocuSign enregistré.' }) } else setMsg({ ok: false, text: 'Échec de l\'enregistrement.' })
  }
  return (
    <Section icon="✍" title="Signature électronique (DocuSign)" status={<Dot on={!!settings.dsConfigured} />}
      help={<>Permet d'envoyer un document <b>à signer</b> en 1 clic (bouton « ✍ Envoyer à signer »). On relie votre compte DocuSign via une app <b>JWT</b> : Integration Key, User ID, Account ID, Base API, et la clé privée RSA. <b>Démo</b> pour tester, <b>Production</b> pour le réel. Après enregistrement, cliquez « Autoriser l'accès » une fois (consentement).</>}>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 12, marginTop: 12 }}>
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(190px, 1fr))', gap: 10 }}>
          <div><label style={label}>Clé d'intégration (Integration Key)</label><input style={input} value={ik} onChange={(e) => setIk(e.target.value)} placeholder="xxxxxxxx-xxxx-…" /></div>
          <div><label style={label}>User ID (API Username, GUID)</label><input style={input} value={uid} onChange={(e) => setUid(e.target.value)} placeholder="xxxxxxxx-xxxx-…" /></div>
          <div><label style={label}>Account ID</label><input style={input} value={acc} onChange={(e) => setAcc(e.target.value)} placeholder="xxxxxxxx-xxxx-…" /></div>
          <div><label style={label}>Base API</label><input style={input} value={base} onChange={(e) => setBase(e.target.value)} placeholder="https://demo.docusign.net" /></div>
          <div><label style={label}>Serveur d'authentification</label>
            <select style={input} value={authBase} onChange={(e) => setAuthBase(e.target.value)}>
              <option value="account-d.docusign.com">Démo (account-d.docusign.com)</option>
              <option value="account.docusign.com">Production (account.docusign.com)</option>
            </select>
          </div>
        </div>
        <div>
          <label style={label}>Clé privée RSA {settings.dsConfigured ? '— laisser vide pour conserver' : ''}</label>
          <textarea style={{ ...input, minHeight: 90, resize: 'vertical', fontFamily: 'ui-monospace,Menlo,monospace', fontSize: '12px' }} value={key} onChange={(e) => setKey(e.target.value)} placeholder="-----BEGIN RSA PRIVATE KEY-----&#10;…" />
        </div>
        <InfoNote>DocuSign : application « JWT », paire de clés RSA (clé privée ci-dessus), URL de redirection ci-dessous, puis autoriser l'accès une fois.</InfoNote>
        {settings.dsRedirectUri && (
          <CodeNote
            label="URL de redirection à déclarer dans DocuSign"
            hint={<>App DocuSign → <b>Redirect URIs</b> : ajoutez exactement cette adresse.</>}
            value={settings.dsRedirectUri}
          />
        )}
        {settings.dsConfigured && settings.dsConsentUrl && (
          <CodeNote
            label="Autorisation d'accès (à faire une seule fois)"
            hint="À refaire seulement si la clé d'intégration change."
            href={settings.dsConsentUrl}
            action="Autoriser l'accès DocuSign"
          />
        )}
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12 }}>
          <Saved msg={msg} />
          <button style={{ ...primary, opacity: saving ? 0.6 : 1 }} disabled={saving} onClick={save}>{saving ? 'Enregistrement…' : 'Enregistrer'}</button>
        </div>
      </div>
    </Section>
  )
}


/* ---------------- Formulaires Facebook / Instagram (Meta Lead Ads) ----------------
 * Chaque formulaire de prospects rempli sur une publicité Meta devient une
 * fiche, par le MÊME chemin qu'une demande de la page franchise (fiche CRM,
 * espace candidat, langue du formulaire, accusé, notification, campagne).
 * Le webhook vit dans l'API de la page franchise ; ce bloc ne règle que la
 * CONNEXION. Ce qu'on fait des leads — Rafraîchir, formulaires à valider,
 * journal, import de l'historique, santé du cron — vit dans l'onglet Leads
 * (Leads.tsx) : un réglage, un seul endroit. */
/** Destinataires des nouveaux leads : une ou plusieurs adresses, séparées
 *  par des virgules ('' = adresse par défaut du serveur), normalisées en
 *  « a, b » — ou la raison du refus. La page franchise ET l'espace candidat
 *  (chatbox, « micro-module validé ») découpent la liste et écrivent à
 *  chacun. */
function lireDestinataires(v: string): { liste: string; refus: string | null } {
  const adresses = v.split(/[,;\s]+/).map((a) => a.trim()).filter(Boolean)
  const faute = adresses.find((a) => !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(a))
  if (faute) return { liste: v, refus: `« ${faute} » n'est pas une adresse e-mail valide (Prévenir à chaque nouveau lead).` }
  return { liste: adresses.join(', '), refus: null }
}
function MetaLeadsBlock({ settings, onSaved, onVoirLeads }: { settings: AiSettings; onSaved: (s: AiSettings) => void; onVoirLeads?: () => void }) {
  const [appId, setAppId] = useState(settings.metaAppId ?? '')
  const [secret, setSecret] = useState('')
  const [pageId, setPageId] = useState(settings.metaPageId ?? '')
  const [jeton, setJeton] = useState('')
  // Valeur ENREGISTRÉE de l'adresse de rappel ('' = rien de figé : le serveur
  // propose l'adresse détectée). « Connecter et tester » peut la figer côté
  // serveur : le champ suit alors, tant qu'on ne l'a pas retouché — sinon
  // l'écran garderait '' et le prochain « Enregistrer » la défigerait.
  const rappelServeur = settings.metaCallbackAuto ? '' : (settings.metaCallbackUrl ?? '')
  const [rappel, setRappel] = useState(rappelServeur)
  const rappelVu = useRef(rappelServeur)
  useEffect(() => {
    if (rappelVu.current === rappelServeur) return
    const avant = rappelVu.current
    rappelVu.current = rappelServeur
    setRappel((v) => (v.trim() === avant ? rappelServeur : v))
  }, [rappelServeur])
  // Destinataire des nouveaux leads (page franchise ET Meta) : le seul endroit
  // où ce réglage se modifie. Même règle de suivi que l'adresse de rappel.
  const avertirServeur = settings.leadMailTo ?? ''
  const [avertir, setAvertir] = useState(avertirServeur)
  const avertirVu = useRef(avertirServeur)
  useEffect(() => {
    if (avertirVu.current === avertirServeur) return
    const avant = avertirVu.current
    avertirVu.current = avertirServeur
    setAvertir((v) => (v.trim() === avant ? avertirServeur : v))
  }, [avertirServeur])
  const [saving, setSaving] = useState(false)
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null)
  const [etapes, setEtapes] = useState<MetaEtape[] | null>(null)
  const [connexion, setConnexion] = useState(false)
  // Connexion entièrement verte : la suite se passe dans l'onglet Leads
  // (valider les formulaires, puis importer l'historique) — on le dit.
  const [suite, setSuite] = useState(false)

  // Le test interroge le SERVEUR : il lit les réglages enregistrés, pas ceux
  // affichés. On refuse donc de tester une saisie en attente — sinon on teste
  // l'ancien jeton sans le savoir. Les destinataires n'entrent pas dans le
  // test : ils ne changent rien à la connexion Meta.
  const enAttente = appId.trim() !== (settings.metaAppId ?? '') || pageId.trim() !== (settings.metaPageId ?? '')
    || secret.trim() !== '' || jeton.trim() !== '' || rappel.trim() !== rappelServeur
  const save = async () => {
    // Le destinataire ne part que s'il a été RETOUCHÉ. Rien d'enregistré, le
    // serveur affiche quand même franchise@atelierby.be ; le renvoyer tel quel
    // l'écrirait en base, et l'espace candidat — qui retombe sinon sur l'adresse
    // du recruteur (Coordonnées) — enverrait dès lors chatbox et questionnaires
    // ailleurs, sans que personne ait touché au champ.
    const avertirTouche = avertir.trim() !== avertirServeur.trim()
    const dest = lireDestinataires(avertir)
    if (avertirTouche && dest.refus) { setMsg({ ok: false, text: dest.refus }); return }
    setSaving(true); setMsg(null)
    const p: Parameters<typeof saveSettings>[0] = {
      metaAppId: appId.trim(), metaPageId: pageId.trim(), metaCallbackUrl: rappel.trim(),
    }
    if (avertirTouche) p.leadMailTo = dest.liste
    if (secret.trim()) p.metaAppSecret = secret.trim()
    if (jeton.trim()) p.metaPageToken = jeton.trim()
    const r = await saveSettings(p)
    setSaving(false)
    if (r) {
      onSaved(r); setSecret(''); setJeton('')
      // Champ vidé : le serveur répond avec son adresse par défaut. On affiche
      // ce qu'il renvoie, et c'est la nouvelle référence du « retouché ».
      avertirVu.current = r.leadMailTo ?? ''; setAvertir(r.leadMailTo ?? '')
      setMsg({ ok: true, text: 'Réglages enregistrés — cliquez « Connecter et tester ».' })
    }
    else setMsg({ ok: false, text: "Échec de l'enregistrement." })
  }
  const connecter = async () => {
    if (enAttente) { setMsg({ ok: false, text: "Enregistrez d'abord : la connexion utilise les réglages du serveur." }); return }
    await lancerConnexion()
  }
  const lancerConnexion = async () => {
    setConnexion(true); setEtapes(null); setMsg(null); setSuite(false)
    const r = await metaConnect()
    setConnexion(false); setEtapes(r.etapes)
    setSuite(r.ok && r.etapes.length > 0 && r.etapes.every((e) => e.ok))
    // Une connexion réussie fige l'adresse de rappel vérifiée par Meta : les
    // réglages repartent avec le bilan, pour que l'écran le dise (et que le
    // champ la montre). Arrêtée avant (réglages manquants), on les relit.
    const frais = r.settings ?? await getSettings()
    if (frais && frais.metaVerifyToken !== undefined) onSaved(frais)
  }
  // Revenir à l'application gardée avant l'ancienne reprise de celle de Social & Ads.
  const reprise = async () => {
    const p = settings.metaPartage
    if (!window.confirm(`Revenir à l'application Meta ${p?.avant?.appId || 'précédente'} ? Social & Ads garde la sienne ; la connexion commune redevient l'ancienne.`)) return
    setConnexion(true); setMsg(null); setEtapes(null)
    const r = await repriseSocial(true)
    setConnexion(false)
    if (!r.ok || !r.settings) { setMsg({ ok: false, text: r.error || 'Échec.' }); return }
    onSaved(r.settings); setAppId(r.settings.metaAppId ?? ''); setSecret(''); setJeton('')
    setMsg({ ok: true, text: "Application précédente remise — « Connecter et tester » (son jeton d'utilisateur système, s'il n'a pas été gardé, se recolle dans « Jeton »)." })
  }
  const copier = (t: string) => { void navigator.clipboard?.writeText(t) }
  const champ = (lib: React.ReactNode, el: React.ReactNode, aide?: React.ReactNode) => (
    <div style={{ flex: '1 1 260px', minWidth: 220 }}>
      <label style={label}>{lib}</label>{el}{aide && <div style={{ ...lcHint, margin: '5px 0 0' }}>{aide}</div>}
    </div>
  )
  const fait = <span style={{ color: '#1A6629', fontWeight: 400 }}> — enregistré</span>
  const partage = settings.metaPartage
  const jjmmaa = (v: string) => { const d = new Date(v.replace(' ', 'T')); return isNaN(d.getTime()) ? v : d.toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit', year: 'numeric' }) }

  return (
    <Section icon="📣" title="Formulaires Facebook / Instagram"
      status={<Dot on={!!settings.metaConfigured} />}
      help={<>Le lead arrive en quelques secondes : fiche CRM à l'étape 1, compte espace candidat, accusé de réception <b>dans la langue de son formulaire</b>, notification à l'équipe, rattachement à l'<b>emplacement de son formulaire</b> (validé dans l'onglet <b>Leads</b>) et à sa <b>campagne</b> (créée dans « Campagnes » si elle n'existe pas — renseignez-y son coût pour le coût par lead). Les réponses aux questions du formulaire rejoignent le fil de la fiche. Un lead n'est jamais créé deux fois ; un candidat déjà suivi reçoit une note, pas une seconde fiche. Ici, la connexion seulement ; les leads reçus, les formulaires à valider et l'import de l'historique sont dans l'onglet Leads.</>}>
      <details style={{ background: '#FBF9F5', border: '1px solid rgba(34,34,34,.08)', borderRadius: 10, padding: '10px 13px', marginBottom: 14 }}>
        <summary style={{ cursor: 'pointer', fontSize: '12.5px', fontWeight: 400, color: '#1C1A17' }}>À faire une fois, chez Meta</summary>
        <ol style={{ fontSize: '12px', color: '#5C5852', lineHeight: 1.65, margin: '8px 0 0', paddingLeft: 20 }}>
          <li><b>Business Suite</b> : Page Facebook et compte publicitaire dans le même portefeuille business, en <b>contrôle total</b> (Instagram passe par la Page liée).</li>
          <li><b>developers.facebook.com</b> → Créer une app → cas d'usage <b>« Capturer et gérer les prospects publicitaires »</b> (Capture &amp; manage ad leads with Marketing API), rattachée à ce portefeuille. Cas d'usage → Personnaliser → ajoutez <code>pages_manage_metadata</code>. Paramètres de l'app → Général : <b>ID</b> et <b>clé secrète</b> ; URL de politique de confidentialité, catégorie, icône ; puis <b>Publier</b> l'app (en mode développement, seuls les leads des administrateurs arrivent).</li>
          <li>Business Suite → Paramètres → <b>Utilisateurs système</b> : un utilisateur système (rôle Employé), à qui vous attribuez l'app, la Page et le compte publicitaire ; puis « Générer un jeton » : votre app, expiration <b>Jamais</b>, permissions <code>leads_retrieval</code>, <code>pages_manage_metadata</code>, <code>pages_manage_ads</code>, <code>pages_show_list</code>, <code>pages_read_engagement</code>, <code>ads_management</code>. Collez ce jeton ici : le CRM en tire lui-même le jeton de la Page.</li>
          <li>Paramètres → Connexions → <b>Accès aux prospects</b> : si l'accès a été personnalisé, ajoutez l'app (onglet CRM) et l'utilisateur système (Personnes). Sinon, rien à faire.</li>
          <li>Ici : <b>Enregistrer</b>, puis <b>Connecter et tester</b> ; dans <b>Leads</b>, validez chaque formulaire, puis « Récupérer tous mes leads chez Meta ». Test : <b>Lead Ads Testing Tool</b>, puis un vrai formulaire rempli par quelqu'un <b>sans rôle</b> sur l'app.</li>
        </ol>
      </details>
      <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap', marginBottom: 12 }}>
        {champ("ID de l'application", <input style={input} value={appId} onChange={(e) => setAppId(e.target.value)} placeholder="ex. 1234567890123456" inputMode="numeric" autoComplete="off" />)}
        {champ(<>Clé secrète de l'application {settings.metaAppSecretSet && fait}</>,
          <input style={input} type="password" value={secret} onChange={(e) => setSecret(e.target.value)} placeholder={settings.metaAppSecretSet ? 'Laisser vide pour conserver' : 'Clé secrète'} autoComplete="new-password" />)}
        {champ('ID de la Page Facebook', <input style={input} value={pageId} onChange={(e) => setPageId(e.target.value)} placeholder="ex. 102345678901234" inputMode="numeric" autoComplete="off" />,
          'Page → À propos → Transparence de la Page, ou Business Manager → Pages.')}
        {champ(<>Jeton {settings.metaPageTokenSet && fait}</>,
          <input style={input} type="password" value={jeton} onChange={(e) => setJeton(e.target.value)} placeholder={settings.metaPageTokenSet ? 'Laisser vide pour conserver' : 'EAAG…'} autoComplete="new-password" />,
          'Jeton de l’utilisateur système (ou un jeton de Page).')}
      </div>
      <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap', marginBottom: 12 }}>
        {champ('Adresse de rappel (webhook)',
          <div style={{ display: 'flex', gap: 6 }}>
            <input style={input} value={rappel} onChange={(e) => setRappel(e.target.value)} placeholder={settings.metaCallbackAuto && settings.metaCallbackUrl ? settings.metaCallbackUrl : "https://…/api/meta/leads"} autoComplete="off" />
            {settings.metaCallbackUrl && <button type="button" style={btn} onClick={() => copier(settings.metaCallbackUrl!)}>Copier</button>}
          </div>,
          // Figée = enregistrée côté serveur : saisie à la main, ou retenue par
          // une connexion réussie. Le serveur ne distingue pas les deux ; seule
          // une adresse figée sert au rattrapage.
          settings.metaCallbackFrozen
            ? 'Figée (vérifiée par Meta ou saisie) · vide = adresse détectée.'
            : settings.metaCallbackAuto
              ? (settings.metaCallbackUrl ? 'Détectée depuis la page franchise.' : 'Pas encore détectée : ouvrez une fois la page franchise, ou saisissez l’adresse de son API suivie de /meta/leads.')
              : 'Saisie à la main · vide = adresse détectée.')}
        {champ('Jeton de vérification',
          <div style={{ display: 'flex', gap: 6 }}>
            <input style={{ ...input, color: '#7A736A' }} value={settings.metaVerifyToken ?? ''} readOnly />
            <button type="button" style={btn} onClick={() => copier(settings.metaVerifyToken ?? '')}>Copier</button>
          </div>,
          'À recopier seulement pour un webhook réglé à la main.')}
      </div>
      <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap', marginBottom: 12 }}>
        {champ('Prévenir à chaque nouveau lead',
          <input style={input} value={avertir} onChange={(e) => setAvertir(e.target.value)} placeholder="franchise@atelierby.be" autoComplete="off"
            title="Page franchise, Facebook et Instagram : un e-mail avec le lien direct vers la fiche. Les mêmes adresses reçoivent les alertes de l’espace candidat (chatbox, micro-module validé)." />,
          'Plusieurs adresses séparées par des virgules.')}
      </div>
      {/* Connexion Meta commune (table erp_cles) : revenir à l'application gardée
          avant l'ancienne reprise de celle de Social & Ads. */}
      {partage?.avant && (
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', fontSize: '12.5px', marginBottom: 10 }}>
          <button type="button" style={{ ...btn, color: '#5C5852' }} disabled={connexion} onClick={() => void reprise()}
            title={`Gardée le ${jjmmaa(partage.avant.at)}${partage.avant.par ? ` par ${partage.avant.par}` : ''}.`}>
            ↩ Revenir à l'application précédente{partage.avant.appId ? ` (${partage.avant.appId})` : ''}
          </button>
        </div>
      )}
      {partage && settings.metaConfigured && (
        <div style={{ fontSize: '12.5px', lineHeight: 1.6, marginBottom: 12 }}>
          {partage.aReconnecter && (
            <div style={{ color: '#9A5B00', fontWeight: 400 }} title="Une seule application Meta pour tout l'ERP : son jeton d'utilisateur système est déjà dans la connexion commune ; le CRM en tire le jeton de la Page et y abonne l'application.">
              ⚠ Application Meta changée{partage.appSource ? ` (celle de ${partage.appSource})` : ''} : « Connecter et tester » pour y rattacher la Page et l'adresse de rappel.
            </div>
          )}
          {partage.systemToken
            ? <div style={{ color: '#1A6629' }} title={`Table commune erp_cles : Social (Marketing) et MétaDonnée (Pilotage) la lisent quand leurs propres champs sont vides.${partage.systemTokenLe ? ` Jeton gardé le ${jjmmaa(partage.systemTokenLe)}.` : ''}`}>
                ✓ Connexion commune (Marketing, Pilotage) — jeton de l'utilisateur système {partage.systemTokenExpire ? `(expire le ${jjmmaa(partage.systemTokenExpire)})` : "(n'expire pas)"}
              </div>
            : <div style={{ color: '#9A5B00', fontWeight: 400 }}>⚠ Les autres portails ne peuvent pas encore s'en servir : collez le jeton de l'utilisateur système dans « Jeton », Enregistrer, puis « Connecter et tester ».</div>}
          {partage.relaisSocial && (
            <div style={{ color: partage.relaisDernier && !partage.relaisDernier.ok ? '#9B2C2C' : '#5C5852' }} title={`Une application Meta n'a qu'une adresse de webhook : l'API franchise reçoit tout et relaie à Social & Ads (${partage.relaisSocial}) ce qui le concerne.`}>
              {partage.relaisDernier
                ? (partage.relaisDernier.ok ? `Webhooks relayés à Social & Ads · dernier le ${jjmmaa(partage.relaisDernier.at)}` : `⚠ Dernier relais à Social & Ads refusé le ${jjmmaa(partage.relaisDernier.at)} : ${partage.relaisDernier.erreur}`)
                : 'Webhooks relayés à Social & Ads · aucun pour l’instant'}
            </div>
          )}
        </div>
      )}
      <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap', paddingTop: 12, borderTop: '1px solid rgba(34,34,34,.08)' }}>
        <button style={{ ...primary, opacity: saving ? 0.6 : 1 }} disabled={saving} onClick={() => void save()}>{saving ? '…' : 'Enregistrer'}</button>
        <button style={btn} disabled={connexion} onClick={() => void connecter()}>{connexion ? 'Connexion…' : '🔌 Connecter et tester'}</button>
        {/* Les leads eux-mêmes (liste, formulaires à valider, import) ont leur
            onglet : on y renvoie au lieu d'en garder une copie ici. */}
        {onVoirLeads && <button type="button" style={{ ...btn, marginLeft: 'auto', color: ACCENT }} onClick={onVoirLeads}>Voir les leads →</button>}
      </div>
      <Saved msg={msg} />
      {etapes && (
        <div style={{ marginTop: 12, display: 'flex', flexDirection: 'column', gap: 6 }}>
          {etapes.map((e) => (
            <div key={e.titre} style={{ display: 'flex', gap: 10, alignItems: 'baseline', fontSize: '12.5px' }}>
              <span style={{ flex: '0 0 auto', width: 22, color: e.ok ? '#1A6629' : '#9B2C2C', fontWeight: 400 }}>{e.ok ? '✓' : '✕'}</span>
              <span style={{ flex: '0 0 auto', width: 190, fontWeight: 400 }}>{e.titre}</span>
              <span style={{ flex: 1, minWidth: 0, color: e.ok ? '#5C5852' : '#9B2C2C', lineHeight: 1.5 }}>{e.detail}</span>
            </div>
          ))}
        </div>
      )}
      {suite && (
        <div style={{ marginTop: 12, fontSize: '13px', fontWeight: 400, color: '#1A6629' }}>
          ✓ Connecté.{' '}
          {onVoirLeads
            ? <button type="button" onClick={onVoirLeads} style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', fontSize: 'inherit', textDecoration: 'underline' }}>Valider les formulaires dans Leads →</button>
            : <>Formulaires à valider dans Leads.</>}
        </div>
      )}
    </Section>
  )
}
