import { useEffect, useMemo, useState } from 'react'
import {
  listAppointments, saveAppointmentNotify, deleteAppointment, getSettings,
  APPT_TYPES, apptTypeLabel, inviteToAppointment, uninviteFromAppointment,
  type Appointment, type ApptStatus, type ApptType, type AiSettings,
} from './api'
import type { Stage } from './data'
import { RendezVousForm } from './RendezVousForm'
import { langOf } from './langue'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

export type ProspectLite = { name: string; zone: string; stageIdx?: number; email?: string | null; lang?: string | null }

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
const input: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: '#232220', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '10px 12px' }
const btn = (): React.CSSProperties => ({ background: '#fff', border: '1px solid rgba(35,34,32,.14)', color: '#5C5950', borderRadius: 8, padding: '7px 13px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT })

/** MySQL 'YYYY-MM-DD HH:MM:SS' → Date. */
const toDate = (s: string): Date => new Date(s.replace(' ', 'T'))
const fmtDay = (d: Date) => d.toLocaleDateString('fr-BE', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' })
const fmtTime = (d: Date) => d.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })

/** Pastille du type de rendez-vous — reprise dans l'agenda, la fiche et l'historique. */
export const apptTypeChip = (t?: string | null): React.CSSProperties => ({
  display: 'inline-flex', alignItems: 'center', gap: 4, borderRadius: 999, padding: '3px 9px',
  fontSize: '11px', fontWeight: 600, whiteSpace: 'nowrap',
  background: t === 'visio' ? '#EFEDF6' : t === 'telephone' ? '#F7EFE6' : '#E7F2EA',
  color: t === 'visio' ? '#4B3F7A' : t === 'telephone' ? '#6b4420' : '#1A6629',
})

export default function Appointments({ candidates, onReglages, onFlash }: {
  candidates: ProspectLite[]; stages: Stage[]
  /** Paramètres → Intégrations (Google Agenda) — un seul endroit pour ce réglage. */
  onReglages?: () => void
  onFlash?: (ok: boolean, msg: string) => void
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
  /** Rendez-vous ouvert dans LE formulaire (RendezVousForm). */
  const [edition, setEdition] = useState<{ appt: Appointment; statut?: ApptStatus } | null>(null)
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
    // Annuler peut prévenir le candidat : ça passe par le formulaire, où une
    // case le dit et en décide. Les autres statuts (confirmé, terminé) sont du
    // suivi interne — le serveur réécrivait au candidat à chaque changement.
    if (status === 'annule' && a.prospect) { setEdition({ appt: a, statut: 'annule' }); return }
    setItems((xs) => xs.map((x) => (x.id === a.id ? { ...x, status } : x)))   // réponse immédiate
    const r = await saveAppointmentNotify(a.id, { ...a, status, notifyCandidate: false })
    if (r.id == null) { await reload() }                                      // échec : on remet la vérité du serveur
  }

  const openEdit = (a: Appointment) => setEdition({ appt: a })

  const onDelete = async (a: Appointment) => {
    // Supprimer ne prévient personne : pour annoncer l'annulation au
    // candidat, on passe le statut à « Annulé » (le formulaire le propose).
    const avenir = !!a.prospect && a.status !== 'annule' && toDate(a.startsAt).getTime() > Date.now()
    if (!confirm(`Supprimer le rendez-vous « ${a.title} » ?` + (avenir ? `\n\n${a.prospect} n'en sera pas prévenu(e). Pour lui annoncer l'annulation, choisissez plutôt le statut « Annulé ».` : ''))) return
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
          {onReglages && <button style={btn()} onClick={onReglages} title="Paramètres → Intégrations → Google Agenda">⚙ Google Agenda</button>}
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

      {edition && (() => {
        const c = candidates.find((x) => x.name === edition.appt.prospect)
        return (
          <RendezVousForm
            cible={{ kind: 'modifier', appt: edition.appt, statut: edition.statut }}
            email={c?.email || null} lang={langOf(c?.lang)} lieux={locations}
            onClose={() => setEdition(null)}
            onDone={async (msg) => { setEdition(null); onFlash?.(true, msg); await reload() }}
          />
        )
      })()}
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

function Segmented<T extends string>({ value, onChange, options }: { value: T; onChange: (v: T) => void; options: { v: T; label: string }[] }) {
  return (
    <div style={{ display: 'inline-flex', background: '#F1ECE4', borderRadius: 999, padding: 3, gap: 2 }}>
      {options.map((o) => (
        <button key={o.v} onClick={() => onChange(o.v)} style={{ border: 'none', cursor: 'pointer', fontFamily: FONT, fontSize: '12.5px', fontWeight: 600, borderRadius: 999, padding: '6px 15px', background: value === o.v ? '#fff' : 'transparent', color: value === o.v ? '#232220' : '#8A847C', boxShadow: value === o.v ? '0 1px 2px rgba(28,59,46,.12)' : 'none', transition: 'background .15s' }}>{o.label}</button>
      ))}
    </div>
  )
}
