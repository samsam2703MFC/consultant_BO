import { useEffect, useMemo, useState } from 'react'
import FrDateTimeInput from './FrDateTimeInput'
import {
  listAppointments, saveAppointment, deleteAppointment, getSettings, saveSettings, locationText,
  APPT_TYPES, apptTypeLabel, inviteToAppointment, uninviteFromAppointment,
  type Appointment, type ApptStatus, type ApptType, type AiSettings, type AppLocation,
} from './api'
import type { Stage } from './data'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

export type ProspectLite = { name: string; zone: string; stageIdx?: number }

const STATUSES: { value: ApptStatus; label: string; bg: string; fg: string }[] = [
  { value: 'prevu', label: 'Prévu', bg: '#F1ECE4', fg: '#5C5950' },
  { value: 'confirme', label: 'Confirmé', bg: '#E7F2EA', fg: '#1A6629' },
  { value: 'termine', label: 'Terminé', bg: '#EFEDF6', fg: '#4B3F7A' },
  { value: 'annule', label: 'Annulé', bg: '#F7E6E6', fg: '#9B2C2C' },
]
const statusStyle = (s: string): React.CSSProperties => {
  const o = STATUSES.find((x) => x.value === s)
  return { display: 'inline-flex', borderRadius: 999, padding: '3px 10px', fontSize: '11px', fontWeight: 600, background: o?.bg ?? '#EFEAE1', color: o?.fg ?? '#5C5950', whiteSpace: 'nowrap' }
}

const eyebrow: React.CSSProperties = { fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, margin: 0 }
const h1: React.CSSProperties = { fontSize: '30px', fontWeight: 400, letterSpacing: '-.02em', margin: '4px 0 0' }
const label: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 6 }
const input: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: '#232220', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '10px 12px' }
const btn = (): React.CSSProperties => ({ background: '#fff', border: '1px solid rgba(35,34,32,.14)', color: '#5C5950', borderRadius: 8, padding: '7px 13px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT })
const primary: React.CSSProperties = { background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '10px 18px', fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }

/** MySQL 'YYYY-MM-DD HH:MM:SS' → Date. */
const toDate = (s: string): Date => new Date(s.replace(' ', 'T'))
/** MySQL datetime → value for <input type="datetime-local"> (YYYY-MM-DDTHH:MM). */
const toLocalInput = (s: string | null): string => (s ? s.replace(' ', 'T').slice(0, 16) : '')
const fmtDay = (d: Date) => d.toLocaleDateString('fr-BE', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' })
const fmtTime = (d: Date) => d.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })

type Draft = {
  id: number | null; prospect: string; title: string
  startsAt: string; endsAt: string; location: string; notes: string; status: ApptStatus
  apptType: ApptType | ''; meetUrl: string; hostName: string; hostEmail: string; hostPhone: string
}
const emptyDraft = (): Draft => ({
  id: null, prospect: '', title: '', startsAt: '', endsAt: '', location: '', notes: '', status: 'prevu',
  apptType: '', meetUrl: '', hostName: '', hostEmail: '', hostPhone: '',
})
/** Pastille du type de rendez-vous — reprise dans l'agenda, la fiche et l'historique. */
export const apptTypeChip = (t?: string | null): React.CSSProperties => ({
  display: 'inline-flex', alignItems: 'center', gap: 4, borderRadius: 999, padding: '3px 9px',
  fontSize: '11px', fontWeight: 600, whiteSpace: 'nowrap',
  background: t === 'visio' ? '#EFEDF6' : t === 'telephone' ? '#F7EFE6' : '#E7F2EA',
  color: t === 'visio' ? '#4B3F7A' : t === 'telephone' ? '#6b4420' : '#1A6629',
})

export default function Appointments({ candidates, stages, focusProspect, onFocusConsumed }: {
  candidates: ProspectLite[]; stages: Stage[]
  /** Ouvre d'emblée un brouillon de rendez-vous pour ce candidat (file du jour). */
  focusProspect?: string | null
  onFocusConsumed?: () => void
}) {
  /* Pour QUEL emplacement ce rendez-vous a-t-il lieu ? Le lieu affiché est
     celui de la rencontre (souvent le magasin pilote, le même pour tout le
     monde) ; l'emplacement visé par le candidat, lui, est ce qui distingue
     un dossier d'un autre. On le lit sur la fiche, jamais sur le rendez-vous. */
  const zoneOf = useMemo(() => {
    const m = new Map<string, string>()
    for (const c of candidates) if (c.zone) m.set(c.name, c.zone)
    return (nom: string) => m.get(nom) ?? ''
  }, [candidates])

  /** Délai de la priorité, tel que réglé dans Paramètres (« 15 jours »…). */
  const [items, setItems] = useState<Appointment[]>([])
  const [loading, setLoading] = useState(true)
  const [gcalConfigured, setGcalConfigured] = useState(false)
  const [draft, setDraft] = useState<Draft | null>(null)
  const [showSettings, setShowSettings] = useState(false)
  const [settings, setSettings] = useState<AiSettings | null>(null)
  const [tab, setTab] = useState<'list' | 'cal'>('list')
  const [calMode, setCalMode] = useState<'WEEK' | 'MONTH'>('MONTH')
  const [help, setHelp] = useState(false)
  const reload = async () => {
    setLoading(true)
    const { appointments, gcalConfigured } = await listAppointments()
    setItems(appointments)
    setGcalConfigured(gcalConfigured)
    setLoading(false)
  }
  useEffect(() => { void reload(); getSettings().then(setSettings) }, [])
  const calId = settings?.gcalCalendarId ?? ''
  const locations = settings?.apptLocations ?? []
  const embedSrc = calId
    ? `https://calendar.google.com/calendar/embed?src=${encodeURIComponent(calId)}&ctz=Europe%2FBrussels&mode=${calMode}&wkst=2&hl=fr&showTitle=0&showPrint=0&showTz=0`
    : ''

  // Un rendez-vous du jour reste visible en tête jusqu'au soir : le comparer à
  // l'instant présent le faisait basculer en « passé » dès son heure de début,
  // alors qu'il est encore en cours — ou qu'on en sort à peine.
  // Filtres : sans eux, retrouver « le RDV de Chloé » demandait de parcourir
  // l'écran à l'œil dès qu'il y avait plus d'une quinzaine de lignes.
  const [q, setQ] = useState('')
  const [fType, setFType] = useState<'tous' | ApptType>('tous')
  const [voirAnnules, setVoirAnnules] = useState(false)
  const [voirPasses, setVoirPasses] = useState(false)

  const {  today, tomorrow, week, later, past, annules } = useMemo(() => {
    const now = new Date()
    const jour = (n: number) => { const d = new Date(now); d.setDate(d.getDate() + n); return d.toLocaleDateString('sv-SE') }
    const k = jour(0), kd = jour(1), fin = jour(7)
    const t = q.trim().toLowerCase()
    const garde = (a: Appointment) => {
      if (fType !== 'tous' && (a.apptType ?? 'physique') !== fType) return false
      if (!t) return true
      return [a.title, a.prospect ?? '', a.location ?? '', a.hostName ?? ''].join(' ').toLowerCase().includes(t)
    }
    const td: Appointment[] = []; const tm: Appointment[] = []; const wk: Appointment[] = []
    const lt: Appointment[] = []; const pa: Appointment[] = []; const an: Appointment[] = []
    for (const a of items) {
      if (!garde(a)) continue
      // Un rendez-vous annulé n'est PAS un rendez-vous à venir : il était
      // compté dans « À venir » et préparait une journée qui n'aurait pas lieu.
      if (a.status === 'annule') { an.push(a); continue }
      const d = a.startsAt.slice(0, 10)
      if (d === k) td.push(a)
      else if (d === kd) tm.push(a)
      else if (d > k && d <= fin) wk.push(a)
      else if (d > fin) lt.push(a)
      else pa.push(a)
    }
    const asc = (x: Appointment, y: Appointment) => toDate(x.startsAt).getTime() - toDate(y.startsAt).getTime()
    const desc = (x: Appointment, y: Appointment) => toDate(y.startsAt).getTime() - toDate(x.startsAt).getTime()
    td.sort(asc); tm.sort(asc); wk.sort(asc); lt.sort(asc); pa.sort(desc); an.sort(desc)
    return { today: td, tomorrow: tm, week: wk, later: lt, past: pa, annules: an }
  }, [items, q, fType])

  /** Changer le statut depuis la liste : c'est le geste le plus fréquent après
   *  un rendez-vous, et il imposait d'ouvrir l'éditeur pour trouver un menu. */
  const setStatut = async (a: Appointment, status: ApptStatus) => {
    setItems((xs) => xs.map((x) => (x.id === a.id ? { ...x, status } : x)))   // réponse immédiate
    const ok = await saveAppointment(a.id, { ...a, status })
    if (ok == null) { await reload() }                                        // échec : on remet la vérité du serveur
  }

  // Arrivée depuis la file du jour : le brouillon s'ouvre déjà rattaché au
  // candidat, sinon il faudrait le retrouver dans la liste déroulante.
  useEffect(() => {
    if (!focusProspect) return
    setDraft({ ...emptyDraft(), prospect: focusProspect })
    onFocusConsumed?.()
  }, [focusProspect])
  const openEdit = (a: Appointment) => setDraft({
    id: a.id, prospect: a.prospect ?? '', title: a.title,
    startsAt: toLocalInput(a.startsAt), endsAt: toLocalInput(a.endsAt),
    location: a.location ?? '', notes: a.notes ?? '', status: a.status,
    apptType: a.apptType ?? 'physique', meetUrl: a.meetUrl ?? '',
    hostName: a.hostName ?? '', hostEmail: a.hostEmail ?? '', hostPhone: a.hostPhone ?? '',
  })

  const onDelete = async (a: Appointment) => {
    if (!confirm(`Supprimer le rendez-vous « ${a.title} » ?`)) return
    if (await deleteAppointment(a.id)) setItems((xs) => xs.filter((x) => x.id !== a.id))
  }

  return (
    <div style={{ animation: 'crmUp .3s ease' }}>
      <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 16, flexWrap: 'wrap', marginBottom: 22 }}>
        <div>
          <p style={eyebrow}>Agenda</p>
          <div style={{ display: 'flex', alignItems: 'center', gap: 9, position: 'relative' }}>
            <h1 style={h1}>Rendez-vous</h1>
            <button onClick={() => setHelp((v) => !v)} title="Comment marchent les RDV ?" aria-label="Aide"
              style={{ width: 20, height: 20, flex: '0 0 auto', borderRadius: '50%', border: '1px solid ' + (help ? ACCENT : 'rgba(35,34,32,.28)'), background: help ? ACCENT : '#fff', color: help ? '#fff' : '#8A847C', cursor: 'pointer', fontSize: '12px', fontWeight: 700, fontStyle: 'italic', fontFamily: 'Georgia,serif', lineHeight: 1, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', padding: 0 }}>i</button>
          </div>
          {help && (
            <div style={{ background: '#F6F2FA', border: '1px solid rgba(90,60,120,.16)', borderRadius: 12, padding: '13px 16px', margin: '10px 0 0', maxWidth: '64ch', fontSize: '12.5px', lineHeight: 1.6, color: '#4A4458' }}>
              <p style={{ margin: '0 0 6px' }}>Un rendez-vous se prend depuis la <b>fiche du candidat</b>, bouton « 📅 Rendez-vous » — il porte ainsi son étape, son titre et sa durée, et la confirmation part au candidat. Cet écran sert à <b>consulter, déplacer et annuler</b>.</p>
              <p style={{ margin: '0 0 6px' }}>Le candidat reçoit une <b>invitation .ics par e-mail</b> quand il retient un créneau. {gcalConfigured ? <>Les rendez-vous sont <b>synchronisés dans Google Agenda</b>.</> : <>Google Agenda n'est pas connecté : rien n'y est synchronisé pour l'instant.</>}</p>
              <p style={{ margin: '0 0 6px' }}><b>Aucun rappel automatique n'est envoyé</b> — ni la veille, ni ailleurs. Ce qu'on veut ne pas oublier se note en rappel interne (bloc ci-dessous), qui ne part jamais au candidat.</p>
              <p style={{ margin: 0 }}>Basculez <b>Liste / 🗓 Agenda</b> pour voir l'agenda intégré (Semaine/Mois). Les <b>lieux</b> réutilisables se gèrent dans Paramètres.</p>
            </div>
          )}
          <p style={{ fontSize: '14.5px', lineHeight: 1.6, color: '#8A847C', margin: '8px 0 0', maxWidth: '60ch' }}>
            Tous les entretiens et visites planifiés. {gcalConfigured
              ? 'Chaque rendez-vous est synchronisé avec Google Agenda.'
              : 'Connectez Google Agenda pour synchroniser automatiquement les créneaux.'}
          </p>
        </div>
        <div style={{ display: 'flex', gap: 9, alignItems: 'center' }}>
          <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, fontSize: '11.5px', fontWeight: 600, color: gcalConfigured ? '#1A6629' : '#B8B2A8' }}>
            <span style={{ width: 8, height: 8, borderRadius: 999, background: gcalConfigured ? '#1A6629' : '#CFC8BC' }} />
            {gcalConfigured ? 'Google Agenda connecté' : 'Google Agenda non connecté'}
          </span>
          <button style={btn()} onClick={async () => { setSettings(await getSettings()); setShowSettings(true) }}>⚙ Google Agenda</button>
          {/* Plus de création ici : un rendez-vous se prend depuis la fiche du
              candidat (« 📅 Rendez-vous », pour l'étape qu'il prépare). Deux points de
              saisie donnaient deux rendez-vous pour la même rencontre, et celui
              pris ici ne savait rien de l'étape. Cet écran voit, déplace, annule. */}
        </div>
      </div>

      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap', marginBottom: 18 }}>
        <Segmented value={tab} onChange={setTab} options={[{ v: 'list', label: '☰ Liste' }, { v: 'cal', label: '🗓 Agenda' }]} />
        {tab === 'cal' && embedSrc && (
          <Segmented value={calMode} onChange={setCalMode} options={[{ v: 'WEEK', label: 'Semaine' }, { v: 'MONTH', label: 'Mois' }]} />
        )}
      </div>

      {/* Les rappels ne vivent plus ici. Une date de rappel se lit sur la
          ligne du candidat, dans le Parcours, avec un tri dédié : c'est le
          dossier qui la porte, pas l'agenda. Un rendez-vous engage le
          candidat ; un rappel n'engage que nous. Les mélanger dans le même
          écran était la première cause d'incompréhension. */}

      {/* Recherche et filtres : la liste devient vite trop longue pour l'œil. */}
      {tab === 'list' && items.length > 0 && (
        <div style={{ display: 'flex', gap: 9, flexWrap: 'wrap', alignItems: 'center', marginBottom: 16 }}>
          <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Candidat, titre, lieu, personne d'accueil…"
            style={{ ...input, flex: '1 1 260px', maxWidth: 380, background: '#fff' }} />
          <Segmented value={fType} onChange={setFType} options={[{ v: 'tous' as const, label: 'Tous' }, ...APPT_TYPES.map((t) => ({ v: t.value, label: `${t.icon} ${t.label}` }))]} />
        </div>
      )}
      {tab === 'cal' ? (
        embedSrc ? (
          <div>
            <iframe title="Google Agenda" src={embedSrc} style={{ width: '100%', height: '72vh', minHeight: 460, border: '1px solid rgba(35,34,32,.12)', borderRadius: 14, background: '#fff' }} />
            <div style={{ fontSize: '11.5px', color: '#B8B2A8', marginTop: 8, lineHeight: 1.5 }}>
              Vue intégrée de l'agenda « Atelier by - Recrutement ». Les événements n'apparaissent que si vous êtes connecté au compte Google qui possède cet agenda (ou s'il est rendu public).
            </div>
          </div>
        ) : (
          <div style={{ border: '1px dashed rgba(35,34,32,.18)', borderRadius: 14, padding: '40px 20px', textAlign: 'center', color: '#8A847C' }}>
            <div style={{ fontSize: '15px', fontWeight: 500, color: '#5C5950' }}>Google Agenda non connecté</div>
            <div style={{ fontSize: '13.5px', marginTop: 6 }}>Renseignez l'ID de l'agenda dans « ⚙ Google Agenda » pour afficher la vue intégrée.</div>
          </div>
        )
      ) : loading ? (
        <div style={{ fontSize: '13.5px', color: '#B8B2A8', padding: '8px 2px' }}>Chargement…</div>
      ) : items.length === 0 ? (
        <div style={{ border: '1px dashed rgba(35,34,32,.18)', borderRadius: 14, padding: '40px 20px', textAlign: 'center', color: '#8A847C' }}>
          <div style={{ fontSize: '15px', fontWeight: 500, color: '#5C5950' }}>Aucun rendez-vous</div>
          <div style={{ fontSize: '13.5px', marginTop: 6 }}>Ouvrez la fiche d'un candidat et cliquez « 📅 Rendez-vous ».</div>
        </div>
      ) : (
        <>
          {/* Aujourd'hui, demain, la semaine, plus tard : « À venir » mettait
              demain et dans trois mois sur le même plan. */}
          {today.length > 0 && <Section title={`Aujourd'hui (${today.length})`} rows={today} onEdit={openEdit} onDelete={onDelete} onStatut={setStatut} zoneOf={zoneOf} />}
          {tomorrow.length > 0 && <Section title={`Demain (${tomorrow.length})`} rows={tomorrow} onEdit={openEdit} onDelete={onDelete} onStatut={setStatut} zoneOf={zoneOf} />}
          {week.length > 0 && <Section title={`Cette semaine (${week.length})`} rows={week} onEdit={openEdit} onDelete={onDelete} onStatut={setStatut} zoneOf={zoneOf} />}
          {later.length > 0 && <Section title={`Plus tard (${later.length})`} rows={later} onEdit={openEdit} onDelete={onDelete} onStatut={setStatut} zoneOf={zoneOf} />}
          {today.length + tomorrow.length + week.length + later.length === 0 && (
            <div style={{ fontSize: '13.5px', color: '#8A847C', padding: '10px 2px 22px' }}>
              Aucun rendez-vous à venir{q || fType !== 'tous' ? ' pour ce filtre' : ''}.
            </div>
          )}
          {/* Annulés et passés : repliés. Ils encombraient la page sans limite
              — un an d'historique déroulait des centaines de lignes. */}
          {annules.length > 0 && (
            <Repli titre={`Annulés (${annules.length})`} ouvert={voirAnnules} onToggle={() => setVoirAnnules((v) => !v)}>
              <Section title="" rows={annules} onEdit={openEdit} onDelete={onDelete} onStatut={setStatut} zoneOf={zoneOf} dim />
            </Repli>
          )}
          {past.length > 0 && (
            <Repli titre={`Passés (${past.length})`} ouvert={voirPasses} onToggle={() => setVoirPasses((v) => !v)}>
              <Section title="" rows={voirPasses ? past.slice(0, 40) : []} onEdit={openEdit} onDelete={onDelete} onStatut={setStatut} zoneOf={zoneOf} dim />
              {past.length > 40 && <div style={{ fontSize: '12px', color: '#B8B2A8', padding: '0 2px 10px' }}>40 plus récents affichés sur {past.length}.</div>}
            </Repli>
          )}
        </>
      )}

      {draft && (
        <ApptDrawer
          draft={draft} candidates={candidates} stages={stages} gcalConfigured={gcalConfigured} locations={locations}
          onClose={() => setDraft(null)}
          onSaved={async () => { setDraft(null); await reload() }}
        />
      )}
      {showSettings && settings && (
        <GcalSettingsModal
          settings={settings}
          onClose={() => setShowSettings(false)}
          onSaved={(s) => { setSettings(s); setGcalConfigured(!!s.gcalConfigured); setShowSettings(false) }}
        />
      )}
    </div>
  )
}

/** Bloc replié — pour ce qu'on veut pouvoir consulter sans l'avoir sous les yeux. */
function Repli({ titre, ouvert, onToggle, children }: { titre: string; ouvert: boolean; onToggle: () => void; children: React.ReactNode }) {
  return (
    <div style={{ marginBottom: 18 }}>
      <button onClick={onToggle} aria-expanded={ouvert}
        style={{ display: 'inline-flex', alignItems: 'center', gap: 8, border: '1px solid rgba(35,34,32,.14)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '7px 14px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }}>
        <span style={{ transform: ouvert ? 'rotate(90deg)' : 'none', transition: 'transform .2s', display: 'inline-block' }}>▸</span>{titre}
      </button>
      {ouvert && <div style={{ marginTop: 12 }}>{children}</div>}
    </div>
  )
}

function Section({ title, rows, onEdit, onDelete, onStatut, zoneOf, dim }: {
  title: string; rows: Appointment[]; onEdit: (a: Appointment) => void; onDelete: (a: Appointment) => void
  onStatut: (a: Appointment, s: ApptStatus) => void; zoneOf: (nom: string) => string; dim?: boolean
}) {
  // Group by calendar day.
  const groups = useMemo(() => {
    const map = new Map<string, Appointment[]>()
    for (const a of rows) {
      const key = a.startsAt.slice(0, 10)
      if (!map.has(key)) map.set(key, [])
      map.get(key)!.push(a)
    }
    return [...map.entries()]
  }, [rows])

  return (
    <div style={{ marginBottom: 26, opacity: dim ? 0.72 : 1 }}>
      {title && <div style={{ fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, margin: '0 0 12px' }}>{title}</div>}
      <div style={{ display: 'flex', flexDirection: 'column', gap: 16 }}>
        {groups.map(([day, list]) => (
          <div key={day}>
            <div style={{ fontSize: '12.5px', fontWeight: 600, color: '#5C5950', textTransform: 'capitalize', marginBottom: 8 }}>{fmtDay(toDate(day + ' 00:00:00'))}</div>
            <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
              {list.map((a) => <ApptRow key={a.id} a={a} onEdit={onEdit} onDelete={onDelete} onStatut={onStatut} zone={zoneOf(a.prospect ?? '')} />)}
            </div>
          </div>
        ))}
      </div>
    </div>
  )
}

function ApptRow({ a, onEdit, onDelete, onStatut, zone }: {
  a: Appointment; onEdit: (a: Appointment) => void; onDelete: (a: Appointment) => void
  onStatut: (a: Appointment, s: ApptStatus) => void
  /** Emplacement visé par le candidat — vide s'il n'en a pas encore choisi. */
  zone: string
}) {
  const start = toDate(a.startsAt)
  const end = a.endsAt ? toDate(a.endsAt) : null
  // Les invités vivent en local une fois la ligne montée : le serveur renvoie
  // la liste à jour à chaque geste, inutile de recharger tout l'agenda.
  const [invites, setInvites] = useState(a.guests ?? [])
  const [ouvert, setOuvert] = useState(false)
  const [nom, setNom] = useState('')
  const [mail, setMail] = useState('')
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')
  // Le retour vit DANS le panneau : un bandeau flottant en bas d'écran se
  // lit mal quand on vient d'agir sur une ligne au milieu d'une longue liste.
  const [info, setInfo] = useState('')
  return (
    <div style={{ background: a.status === 'annule' ? '#FBF6F6' : '#fff', border: '1px solid rgba(35,34,32,.09)', borderRadius: 12, padding: '13px 16px' }}>
    <div style={{ display: 'flex', alignItems: 'center', gap: 14 }}>
      <div style={{ flex: '0 0 auto', textAlign: 'center', minWidth: 66, paddingRight: 14, borderRight: '1px solid rgba(35,34,32,.09)' }}>
        <div style={{ fontSize: '16px', fontWeight: 600, color: a.status === 'annule' ? '#B8B2A8' : ACCENT, textDecoration: a.status === 'annule' ? 'line-through' : undefined }}>{fmtTime(start)}</div>
        {end && <div style={{ fontSize: '11.5px', color: '#B8B2A8', marginTop: 2 }}>→ {fmtTime(end)}</div>}
      </div>
      <div style={{ flex: 1, minWidth: 0 }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
          <span style={{ fontSize: '14.5px', fontWeight: 600, color: a.status === 'annule' ? '#8A847C' : '#232220', textDecoration: a.status === 'annule' ? 'line-through' : undefined }}>{a.title}</span>
          <span style={apptTypeChip(a.apptType)}>{APPT_TYPES.find((t) => t.value === a.apptType)?.icon} {apptTypeLabel(a.apptType)}</span>
          {/* Le statut se change ICI : après un rendez-vous, le marquer
              « Terminé » ou « Annulé » est le geste courant — il imposait
              d'ouvrir l'éditeur et d'y chercher un menu. */}
          <select value={a.status} onChange={(e) => onStatut(a, e.target.value as ApptStatus)} aria-label="Statut du rendez-vous"
            title="Changer le statut" style={{ ...statusStyle(a.status), border: '1px solid rgba(35,34,32,.14)', cursor: 'pointer', fontFamily: FONT, padding: '3px 8px', appearance: 'auto' }}>
            {STATUSES.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
          </select>
          {a.synced && (
            a.gcalLink
              ? <a href={a.gcalLink} target="_blank" rel="noreferrer" title="Ouvrir dans Google Agenda" style={{ fontSize: '11px', fontWeight: 600, color: '#1A6629', textDecoration: 'none' }}>🗓 Agenda</a>
              : <span title="Synchronisé avec Google Agenda" style={{ fontSize: '11px', fontWeight: 600, color: '#1A6629' }}>🗓 Agenda</span>
          )}
        </div>
        <div style={{ fontSize: '12.5px', color: '#8A847C', marginTop: 3, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
          {a.prospect && <span style={{ fontWeight: 600, color: '#5C5950' }}>{a.prospect}</span>}
          {a.prospect && a.location ? ' · ' : ''}
          {a.location}
          {a.hostName && <span> · accueil : <b style={{ fontWeight: 600, color: '#5C5950' }}>{a.hostName}</b>{a.hostPhone ? ` (${a.hostPhone})` : ''}</span>}
          {a.apptType === 'visio' && a.meetUrl && <> · <a href={a.meetUrl} target="_blank" rel="noreferrer" style={{ color: '#4B3F7A', fontWeight: 600, textDecoration: 'none' }}>lien visio</a></>}
          {invites.length > 0 && <span> · <b style={{ fontWeight: 600, color: '#4B3F7A' }}>👤 {invites.length} invité{invites.length > 1 ? 's' : ''}</b></span>}
        </div>
      </div>
      {/* Colonne FIXE (règle client) : l'emplacement reste aligné d'une ligne à
          l'autre, quelle que soit la longueur du titre ou du lieu de rencontre. */}
      <div style={{ flex: '0 0 auto', width: 152, textAlign: 'right', paddingRight: 4 }}>
        {zone
          ? <span title={`Emplacement visé par le candidat : ${zone}`}
              style={{ display: 'inline-block', maxWidth: '100%', boxSizing: 'border-box', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', verticalAlign: 'middle', background: '#F4EFE7', color: '#5C5950', border: '1px solid rgba(35,34,32,.08)', borderRadius: 999, padding: '3px 10px', fontSize: '11.5px', fontWeight: 600 }}>{zone}</span>
          : <span title="Aucun emplacement choisi sur la fiche du candidat" style={{ fontSize: '11.5px', color: '#D2CCC2' }}>—</span>}
      </div>
      <div style={{ flex: '0 0 auto', display: 'flex', gap: 7 }}>
        {/* Inviter quelqu'un d'autre : le conjoint, un franchisé, un collègue.
            Une icône et non un mot — la rangée d'actions est déjà chargée. */}
        <button style={{ ...btn(), ...(ouvert || invites.length ? { color: '#4B3F7A', borderColor: 'rgba(75,63,122,.35)' } : {}) }}
          onClick={() => { setOuvert((v) => !v); setErr('') }}
          title={invites.length ? `${invites.length} invité(s) — ajouter ou retirer` : 'Inviter quelqu\'un à ce rendez-vous'}
          aria-label="Inviter quelqu'un">👤+</button>
        <button style={btn()} onClick={() => onEdit(a)}>Éditer</button>
        <button style={{ ...btn(), color: '#9B2C2C', borderColor: 'rgba(155,44,44,.25)' }} onClick={() => onDelete(a)} aria-label="Supprimer">✕</button>
      </div>
    </div>

    {ouvert && (
      <div style={{ marginTop: 12, paddingTop: 12, borderTop: '1px dashed rgba(35,34,32,.14)' }}>
        {invites.length > 0 && (
          <div style={{ display: 'flex', flexDirection: 'column', gap: 6, marginBottom: 11 }}>
            {invites.map((g) => (
              <div key={g.email} style={{ display: 'flex', alignItems: 'center', gap: 10, fontSize: '12.5px' }}>
                <span style={{ flex: 1, minWidth: 0 }}>
                  {g.name ? <b style={{ fontWeight: 600 }}>{g.name}</b> : null}
                  <span style={{ color: '#8A847C' }}>{g.name ? ' · ' : ''}{g.email}</span>
                  {g.invitedAt ? <span style={{ color: '#B8B2A8' }}> · invité le {g.invitedAt.slice(0, 10)}</span> : null}
                </span>
                <button style={{ ...btn(), color: '#9B2C2C', borderColor: 'rgba(155,44,44,.2)' }}
                  onClick={async () => {
                    const r = await uninviteFromAppointment(a.id, g.email)
                    if (typeof r === 'string') { setErr(r); return }
                    setInvites(r ?? [])
                    setInfo(`${g.email} retiré. Prévenez-le de vive voix — aucun message n'est parti.`)
                  }}>Retirer</button>
              </div>
            ))}
          </div>
        )}
        <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
          <input value={nom} onChange={(e) => { setErr(''); setNom(e.target.value) }} placeholder="Nom (facultatif)"
            style={{ flex: '1 1 150px', border: '1px solid rgba(35,34,32,.16)', borderRadius: 9, padding: '8px 11px', fontSize: '12.5px', fontFamily: FONT }} />
          <input value={mail} onChange={(e) => { setErr(''); setMail(e.target.value) }} placeholder="adresse@exemple.be" type="email"
            style={{ flex: '1 1 200px', border: '1px solid rgba(35,34,32,.16)', borderRadius: 9, padding: '8px 11px', fontSize: '12.5px', fontFamily: FONT }} />
          <button style={{ ...btn(), background: '#4B3F7A', borderColor: '#4B3F7A', color: '#fff', opacity: busy ? 0.6 : 1 }} disabled={busy}
            onClick={async () => {
              setErr(''); setInfo(''); setBusy(true)
              const r = await inviteToAppointment(a.id, { name: nom.trim(), email: mail.trim() })
              setBusy(false)
              if (typeof r === 'string') { setErr(r); return }
              const envoye = mail.trim()
              setInvites(r ?? []); setNom(''); setMail('')
              setInfo(`Invitation envoyée à ${envoye}.`)
            }}>{busy ? '…' : "✉ Inviter"}</button>
        </div>
        <p style={{ fontSize: '11.5px', color: '#8A847C', lineHeight: 1.5, margin: '9px 0 0' }}>
          L'invité reçoit la date, l'heure, le type et le lieu. <b>Le candidat n'est pas prévenu de cette invitation.</b>
        </p>
        {err && <p style={{ fontSize: '12.5px', color: '#9B2C2C', fontWeight: 600, margin: '8px 0 0' }}>⚠ {err}</p>}
        {info && !err && <p style={{ fontSize: '12.5px', color: '#1A6629', fontWeight: 600, margin: '8px 0 0' }}>✓ {info}</p>}
      </div>
    )}
    </div>
  )
}

/** Puces numérotées reliées par un trait — même grammaire visuelle que le
 *  wizard d'étape (App.tsx) : réutilisée ici pour la création d'un RDV. */
const WIZ_LABELS = ['Qui, quand', 'Type & lieu', 'Accueil & notes'] as const
function WizardSteps({ step }: { step: 1 | 2 | 3 }) {
  return (
    <div style={{ display: 'flex', alignItems: 'center', padding: '11px 0', margin: '-4px 0 18px', borderBottom: '1px solid rgba(35,34,32,.08)' }}>
      {WIZ_LABELS.map((lbl, i) => {
        const n = (i + 1) as 1 | 2 | 3
        const st = n < step ? 'done' : n === step ? 'on' : 'off'
        return (
          <span key={lbl} style={{ display: 'contents' }}>
            {i > 0 && <span style={{ flex: 1, height: 1, background: 'rgba(35,34,32,.14)', margin: '0 9px' }} />}
            <span style={{ display: 'inline-flex', alignItems: 'center', gap: 7, fontSize: '11.5px', fontWeight: 600, whiteSpace: 'nowrap', color: st === 'on' ? '#232220' : st === 'done' ? '#5C5950' : '#B8B2A8' }}>
              <span style={{ width: 19, height: 19, flex: '0 0 auto', borderRadius: '50%', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: '10.5px', fontWeight: 700, background: st === 'on' ? ACCENT : st === 'done' ? '#E7F2EA' : '#E4DFD6', color: st === 'on' ? '#fff' : st === 'done' ? '#1A6629' : '#8A847C' }}>{st === 'done' ? '✓' : n}</span>
              {lbl}
            </span>
          </span>
        )
      })}
    </div>
  )
}

function ApptDrawer({ draft, candidates, stages, gcalConfigured, locations, onClose, onSaved }: {
  draft: Draft; candidates: ProspectLite[]; stages: Stage[]; gcalConfigured: boolean; locations: AppLocation[]; onClose: () => void; onSaved: () => void
}) {
  const isNew = draft.id == null
  const [d, setD] = useState<Draft>(draft)
  const [stageIdx, setStageIdx] = useState<number | ''>('')
  // La création seule est guidée pas à pas (une décision à la fois) ; modifier
  // un RDV existant garde tous les champs sous les yeux, pour corriger vite.
  const [step, setStep] = useState<1 | 2 | 3>(1)
  const [saving, setSaving] = useState(false)
  const [err, setErr] = useState('')
  const patch = (p: Partial<Draft>) => setD((x) => ({ ...x, ...p }))

  // datetime-local (YYYY-MM-DDTHH:mm) sans décalage de fuseau.
  const toInput = (dt: Date) => {
    const p = (n: number) => String(n).padStart(2, '0')
    return `${dt.getFullYear()}-${p(dt.getMonth() + 1)}-${p(dt.getDate())}T${p(dt.getHours())}:${p(dt.getMinutes())}`
  }
  // Applique une étape : titre + lieu + durée + description pré-remplie (agenda).
  const applyStage = (idx: number, cur: Draft) => {
    const stg = stages[idx]; if (!stg) return {} as Partial<Draft>
    const p: Partial<Draft> = { title: stg.name }
    if (stg.apptLocation) p.location = stg.apptLocation
    if (!cur.notes.trim()) p.notes = `Rendez-vous — étape « ${stg.name} ».\n\nNote du recruteur : `
    if (cur.startsAt && stg.apptDurationMin) p.endsAt = toInput(new Date(new Date(cur.startsAt).getTime() + stg.apptDurationMin * 60000))
    return p
  }
  const onStage = (v: string) => {
    if (v === '') { setStageIdx(''); return }
    const idx = parseInt(v, 10); setStageIdx(idx); setD((x) => ({ ...x, ...applyStage(idx, x) }))
  }
  // Choix du prospect : présélectionne son étape en cours (sans écraser un titre saisi).
  const onProspect = (name: string) => {
    const c = candidates.find((x) => x.name === name)
    setD((x) => {
      const next = { ...x, prospect: name }
      if (c && typeof c.stageIdx === 'number') { setStageIdx(c.stageIdx); if (!x.title.trim()) Object.assign(next, applyStage(c.stageIdx, next)) }
      return next
    })
  }

  const validStep1 = () => {
    if (!d.title.trim()) { setErr('Le titre est requis.'); return false }
    if (!d.startsAt) { setErr('La date et l\'heure de début sont requises.'); return false }
    setErr(''); return true
  }
  const validStep2 = () => {
    if (!d.apptType) { setErr('Le type de rendez-vous est obligatoire.'); return false }
    if (d.apptType === 'visio' && !d.meetUrl.trim()) { setErr('Indiquez le lien de visioconférence.'); return false }
    setErr(''); return true
  }
  const goNext = () => {
    if (step === 1 && validStep1()) setStep(2)
    else if (step === 2 && validStep2()) setStep(3)
  }
  const goBack = () => setStep((s) => (s === 3 ? 2 : 1))

  const save = async () => {
    if (!d.title.trim()) { setErr('Le titre est requis.'); return }
    if (!d.startsAt) { setErr('La date et l\'heure de début sont requises.'); return }
    if (!d.apptType) { setErr('Le type de rendez-vous est obligatoire.'); return }
    if (d.apptType === 'visio' && !d.meetUrl.trim()) { setErr('Indiquez le lien de visioconférence.'); return }
    if (d.hostEmail.trim() && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(d.hostEmail.trim())) { setErr("L'e-mail de la personne d'accueil est invalide.") ; return }
    setSaving(true); setErr('')
    const id = await saveAppointment(d.id, {
      prospect: d.prospect || null, title: d.title.trim(),
      startsAt: d.startsAt, endsAt: d.endsAt || null,
      location: d.location || null, notes: d.notes || null, status: d.status,
      apptType: d.apptType, meetUrl: d.meetUrl.trim() || null,
      hostName: d.hostName.trim() || null, hostEmail: d.hostEmail.trim() || null, hostPhone: d.hostPhone.trim() || null,
    })
    setSaving(false)
    if (id == null) { setErr('Échec de l\'enregistrement. Réessayez.'); return }
    onSaved()
  }

  // Groupes de champs, chacun écrit une seule fois : la création (par étapes)
  // et la modification (tout sous les yeux) les recomposent différemment.
  const fWhen = (
    <>
      <div>
        <label style={label}>Titre *</label>
        <input style={input} value={d.title} onChange={(e) => patch({ title: e.target.value })} placeholder="Entretien découverte, visite d'emplacement…" />
      </div>
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 12 }}>
        <div>
          <label style={label}>Prospect</label>
          <input style={input} list="crm-prospects" value={d.prospect} onChange={(e) => onProspect(e.target.value)} placeholder="Nom du prospect (facultatif)" />
          <datalist id="crm-prospects">
            {candidates.map((c) => <option key={c.name} value={c.name}>{c.zone}</option>)}
          </datalist>
        </div>
        <div>
          <label style={label}>Étape</label>
          <select style={input} value={stageIdx} onChange={(e) => onStage(e.target.value)}>
            <option value="">— Choisir une étape —</option>
            {stages.map((stg, i) => <option key={i} value={i}>{i + 1}. {stg.name}</option>)}
          </select>
        </div>
      </div>
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 12 }}>
        <div>
          <label style={label}>Début *</label>
          <FrDateTimeInput value={d.startsAt} onChange={(v) => patch({ startsAt: v })} />
        </div>
        <div>
          <label style={label}>Fin</label>
          <FrDateTimeInput value={d.endsAt} onChange={(v) => patch({ endsAt: v })} />
        </div>
      </div>
    </>
  )
  const fTypeLieu = (
    <>
      {/* Type de rendez-vous — obligatoire (#7) */}
      <div>
        <label style={label}>Type de rendez-vous *</label>
        <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
          {APPT_TYPES.map((t) => {
            const on = d.apptType === t.value
            return (
              <button key={t.value} type="button" onClick={() => patch({ apptType: t.value })}
                style={{ flex: '1 1 120px', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 7, border: '1px solid ' + (on ? ACCENT : 'rgba(35,34,32,.16)'), background: on ? '#F9EEF0' : '#fff', color: on ? ACCENT : '#5C5950', borderRadius: 10, padding: '11px 10px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }}>
                <span>{t.icon}</span>{t.label}
              </button>
            )
          })}
        </div>
      </div>
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 12 }}>
        <div>
          <label style={label}>Lieu</label>
          <input style={input} list="crm-appt-lieux" value={d.location} onChange={(e) => patch({ location: e.target.value })} placeholder="Adresse, visio…" />
          <datalist id="crm-appt-lieux">{locations.map((l) => <option key={locationText(l)} value={locationText(l)} />)}</datalist>
        </div>
        <div>
          <label style={label}>Statut</label>
          <select style={input} value={d.status} onChange={(e) => patch({ status: e.target.value as ApptStatus })}>
            {STATUSES.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
          </select>
        </div>
      </div>
      {d.apptType === 'visio' && (
        <div>
          <label style={label}>Lien de visioconférence *</label>
          <input style={input} value={d.meetUrl} onChange={(e) => patch({ meetUrl: e.target.value })} placeholder="https://meet.google.com/…" />
        </div>
      )}
    </>
  )
  const fAccueilNotes = (
    <>
      {/* Personne d'accueil — reçoit l'e-mail automatique (#9) */}
      <div style={{ borderTop: isNew ? undefined : '1px solid rgba(35,34,32,.08)', paddingTop: isNew ? 0 : 14 }}>
        <div style={{ fontSize: '12.5px', fontWeight: 700, color: '#232220', marginBottom: 10 }}>Personne d'accueil <span style={{ fontWeight: 400, color: '#8A847C' }}>— côté équipe, pas le candidat</span></div>
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 12 }}>
          <div>
            <label style={label}>Nom</label>
            <input style={input} value={d.hostName} onChange={(e) => patch({ hostName: e.target.value })} placeholder="Qui accueille le candidat" />
          </div>
          <div>
            <label style={label}>E-mail de l'accueil (interne)</label>
            <input type="email" style={input} value={d.hostEmail} onChange={(e) => patch({ hostEmail: e.target.value })} placeholder="reçoit « Rendez-vous à assurer »" />
          </div>
          <div>
            <label style={label}>Téléphone</label>
            <input style={input} value={d.hostPhone} onChange={(e) => patch({ hostPhone: e.target.value })} placeholder="+32 4 …" />
          </div>
        </div>
        <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 7, lineHeight: 1.45 }}>
          Avec un e-mail renseigné, la personne d'accueil reçoit automatiquement le rendez-vous (infos candidat, date, heure, type, informations pratiques et lien calendrier).
        </div>
      </div>
      <div>
        <label style={label}>Notes</label>
        <textarea style={{ ...input, minHeight: 78, resize: 'vertical' }} value={d.notes} onChange={(e) => patch({ notes: e.target.value })} placeholder="Ordre du jour, informations utiles…" />
      </div>
    </>
  )
  const fGcalNotice = !gcalConfigured && (
    <div style={{ fontSize: '12px', color: '#8A847C', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.08)', borderRadius: 10, padding: '9px 12px' }}>
      Google Agenda n'est pas connecté : le rendez-vous sera enregistré dans le CRM mais pas encore dans l'agenda.
    </div>
  )
  const STEP_INTRO: Record<1 | 2 | 3, string> = {
    1: "Le prospect et l'étape préremplissent le titre, le lieu et la durée.",
    2: "Choisissez le type — le lien visio ne s'affiche que si besoin.",
    3: "Qui accueille le candidat, et ce qu'il faut savoir avant d'y aller.",
  }

  return (
    <Overlay onClose={onClose}>
      <div style={{ width: 'min(560px, 94vw)', maxHeight: '92vh', overflowY: 'auto', background: '#fff', borderRadius: 16, padding: '26px 26px 22px' }} onClick={(e) => e.stopPropagation()}>
        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: isNew ? 6 : 18 }}>
          <h2 style={{ fontSize: '20px', fontWeight: 500, margin: 0 }}>{isNew ? 'Nouveau rendez-vous' : 'Modifier le rendez-vous'}</h2>
          <button onClick={onClose} aria-label="Fermer" style={{ background: 'none', border: 'none', fontSize: 22, color: '#B8B2A8', cursor: 'pointer', lineHeight: 1 }}>×</button>
        </div>

        {isNew ? (
          <>
            <WizardSteps step={step} />
            <p style={{ fontSize: '12px', color: '#8A847C', lineHeight: 1.5, margin: '-8px 0 14px' }}>{STEP_INTRO[step]}</p>
            <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
              {step === 1 && fWhen}
              {step === 2 && fTypeLieu}
              {step === 3 && <>{fAccueilNotes}{fGcalNotice}</>}
              {err && <div style={{ fontSize: '12.5px', color: '#9B2C2C', fontWeight: 500 }}>{err}</div>}
            </div>
            <div style={{ display: 'flex', justifyContent: 'space-between', gap: 10, marginTop: 20 }}>
              <button style={btn()} onClick={step === 1 ? onClose : goBack}>{step === 1 ? 'Annuler' : '‹ Retour'}</button>
              {step < 3
                ? <button style={primary} onClick={goNext}>Continuer →</button>
                : <button style={{ ...primary, opacity: saving ? 0.6 : 1 }} disabled={saving} onClick={save}>{saving ? 'Enregistrement…' : 'Enregistrer'}</button>}
            </div>
          </>
        ) : (
          <>
            <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
              {fWhen}
              {fTypeLieu}
              {fAccueilNotes}
              {err && <div style={{ fontSize: '12.5px', color: '#9B2C2C', fontWeight: 500 }}>{err}</div>}
              {fGcalNotice}
            </div>
            <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 10, marginTop: 20 }}>
              <button style={btn()} onClick={onClose}>Annuler</button>
              <button style={{ ...primary, opacity: saving ? 0.6 : 1 }} disabled={saving} onClick={save}>{saving ? 'Enregistrement…' : 'Enregistrer'}</button>
            </div>
          </>
        )}
      </div>
    </Overlay>
  )
}

function GcalSettingsModal({ settings, onClose, onSaved }: {
  settings: AiSettings; onClose: () => void; onSaved: (s: AiSettings) => void
}) {
  const [calId, setCalId] = useState(settings.gcalCalendarId ?? '')
  const [sa, setSa] = useState('')
  const [saving, setSaving] = useState(false)
  const [err, setErr] = useState('')

  const save = async () => {
    setSaving(true); setErr('')
    const payload: { googleCalendarId?: string; googleServiceAccount?: string } = { googleCalendarId: calId.trim() }
    if (sa.trim()) payload.googleServiceAccount = sa.trim()
    const res = await saveSettings(payload)
    setSaving(false)
    if (!res) { setErr('Clé de service invalide (JSON attendu avec client_email et private_key) ou échec réseau.'); return }
    onSaved(res)
  }

  return (
    <Overlay onClose={onClose}>
      <div style={{ width: 'min(560px, 94vw)', maxHeight: '92vh', overflowY: 'auto', background: '#fff', borderRadius: 16, padding: '26px 26px 22px' }} onClick={(e) => e.stopPropagation()}>
        <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 8 }}>
          <h2 style={{ fontSize: '20px', fontWeight: 500, margin: 0 }}>Connexion Google Agenda</h2>
          <button onClick={onClose} aria-label="Fermer" style={{ background: 'none', border: 'none', fontSize: 22, color: '#B8B2A8', cursor: 'pointer', lineHeight: 1 }}>×</button>
        </div>
        <p style={{ fontSize: '13px', lineHeight: 1.6, color: '#8A847C', margin: '0 0 18px' }}>
          Synchronisez les rendez-vous avec un agenda Google via un <b>compte de service</b>.
          Créez-en un dans Google Cloud, partagez votre agenda avec son adresse e-mail (droit « Apporter des modifications »),
          puis collez ci-dessous la clé JSON et l'identifiant de l'agenda.
          {settings.gcalConfigured && <><br /><span style={{ color: '#1A6629', fontWeight: 600 }}>✓ Un compte de service est déjà enregistré</span> — laissez le champ vide pour le conserver.</>}
        </p>

        <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
          <div>
            <label style={label}>Identifiant de l'agenda</label>
            <input style={input} value={calId} onChange={(e) => setCalId(e.target.value)} placeholder="ex. agenda@latelierby.be ou …@group.calendar.google.com" />
          </div>
          <div>
            <label style={label}>Clé JSON du compte de service {settings.gcalConfigured ? '(laisser vide pour conserver)' : ''}</label>
            <textarea style={{ ...input, minHeight: 120, resize: 'vertical', fontFamily: 'ui-monospace,SFMono-Regular,Menlo,monospace', fontSize: '12px' }} value={sa} onChange={(e) => setSa(e.target.value)} placeholder='{ "type": "service_account", "client_email": "...", "private_key": "-----BEGIN PRIVATE KEY-----\n..." }' />
          </div>
          {err && <div style={{ fontSize: '12.5px', color: '#9B2C2C', fontWeight: 500 }}>{err}</div>}
          <div style={{ fontSize: '11.5px', color: '#B8B2A8' }}>La clé est stockée côté serveur et n'est jamais réaffichée.</div>
        </div>

        <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 10, marginTop: 20 }}>
          <button style={btn()} onClick={onClose}>Annuler</button>
          <button style={{ ...primary, opacity: saving ? 0.6 : 1 }} disabled={saving} onClick={save}>{saving ? 'Enregistrement…' : 'Enregistrer'}</button>
        </div>
      </div>
    </Overlay>
  )
}

function Overlay({ children, onClose }: { children: React.ReactNode; onClose: () => void }) {
  return (
    <div onClick={onClose} style={{ position: 'fixed', inset: 0, background: 'rgba(20,19,18,.44)', display: 'flex', alignItems: 'center', justifyContent: 'center', zIndex: 60, padding: 16, animation: 'crmFade .2s ease' }}>
      {children}
    </div>
  )
}

function Segmented<T extends string>({ value, onChange, options }: { value: T; onChange: (v: T) => void; options: { v: T; label: string }[] }) {
  return (
    <div style={{ display: 'inline-flex', background: '#F1ECE4', borderRadius: 999, padding: 3, gap: 2 }}>
      {options.map((o) => (
        <button key={o.v} onClick={() => onChange(o.v)} style={{ border: 'none', cursor: 'pointer', fontFamily: FONT, fontSize: '12.5px', fontWeight: 600, borderRadius: 999, padding: '6px 15px', background: value === o.v ? '#fff' : 'transparent', color: value === o.v ? '#232220' : '#8A847C', boxShadow: value === o.v ? '0 1px 2px rgba(28,59,46,.12)' : 'none', transition: 'background .15s' }}>{o.label}</button>
      ))}
    </div>
  )
}
