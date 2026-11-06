/**
 * LE formulaire de rendez-vous — création (depuis la fiche candidat) et
 * modification (depuis l'agenda).
 *
 * Il y en avait deux : « Valider le rendez-vous » sur la fiche, et « Nouveau /
 * Modifier le rendez-vous » sur l'écran Rendez-vous. Mêmes champs, écrits
 * deux fois, et pas les mêmes règles : modifier une date dans l'agenda
 * prévenait le candidat sans case pour l'en empêcher, et créer depuis
 * l'agenda ne connaissait ni l'étape ni la langue. Une seule fenêtre
 * désormais, et une seule règle : dès qu'un e-mail peut partir au candidat,
 * une case le dit, et c'est elle qui décide.
 *
 * Confirmation par SMS (client, oct. 2026 : « rajouter confirmation de contact
 * par SMS ») : une seconde case, sous celle de l'e-mail, dans les mêmes cas
 * (création, horaire ou statut changé). Texte FIXE dans la langue du candidat
 * (`rdv.sms*`, langue.tsx — relu, jamais d'IA, tout en GSM-7 : 1 SMS), modifiable
 * avant l'envoi ; il part par POST /sms (fil de la fiche, copie de supervision,
 * accusé de réception), étiqueté « Rendez-vous ». Grisée, avec sa raison, sans
 * SMS connecté, sans numéro ou sur un fixe (`smsMobile`, la règle du serveur).
 */
import { useEffect, useState } from 'react'
import FrDateTimeInput from './FrDateTimeInput'
import {
  APPT_TYPES, listDocuments, locationText, saveAppointmentNotify, sendSms, telLisible,
  type AppLocation, type Appointment, type ApptStatus, type ApptType, type DocItem,
} from './api'
import { fixe, localeOf, nomLangue, type Lang } from './langue'
import { coutSms } from './EcrireGroupe'
import { e164, smsMobile } from './PremierMailGroupe'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"

const STATUTS: { value: ApptStatus; label: string }[] = [
  { value: 'prevu', label: 'Prévu' },
  { value: 'confirme', label: 'Confirmé' },
  { value: 'termine', label: 'Terminé' },
  { value: 'annule', label: 'Annulé' },
]
const DUREES = [15, 30, 45, 60, 90, 120, 180, 240]

/** 'YYYY-MM-DD HH:MM:SS' ou 'YYYY-MM-DDTHH:MM' → 'YYYY-MM-DDTHH:MM'. */
const versSaisie = (s?: string | null) => (s ? s.replace(' ', 'T').slice(0, 16) : '')
const plusMinutes = (local: string, min: number): string => {
  const d = new Date(local); d.setMinutes(d.getMinutes() + min)
  const p = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`
}

export type RendezVousCible =
  /** Nouveau rendez-vous d'un candidat (fiche, réponse de questionnaire, aperçu d'e-mail). */
  | { kind: 'nouveau'; candidat: string; titre: string; quand: string; dureeMin: number; lieu?: string; type?: ApptType }
  /** Rendez-vous existant (agenda). `statut` : statut proposé d'emblée (« Annulé » depuis la liste). */
  | { kind: 'modifier'; appt: Appointment; statut?: ApptStatus }
type Nouveau = Extract<RendezVousCible, { kind: 'nouveau' }>

export function RendezVousForm({ cible, email, telephone, smsPret = false, lang = 'fr', lieux, prevenirParDefaut = true, avertissement, onClose, onDone }: {
  cible: RendezVousCible
  /** E-mail du candidat : sans lui, rien ne peut lui partir. */
  email?: string | null
  /** Téléphone de la fiche : la confirmation par SMS y part (un mobile seulement). */
  telephone?: string | null
  /** SMS connecté (Paramètres → Connexions → SMS). */
  smsPret?: boolean
  /** Langue du candidat : la confirmation part dans sa langue (serveur). */
  lang?: Lang
  lieux: AppLocation[]
  /** Case « prévenir le candidat » cochée d'emblée ? Non quand un autre
   *  e-mail annonce déjà le rendez-vous, ou quand on pose un créneau à
   *  vérifier avant de confirmer. */
  prevenirParDefaut?: boolean
  /** Bandeau d'attention en tête (date lue dans un texte libre…). */
  avertissement?: string
  onClose: () => void
  /** Message de fin (toast) et ce qui a été enregistré ; la fenêtre se ferme côté appelant. */
  onDone: (msg: string, r: { id: number; debut: string; candidat: string }) => void
}) {
  const a = cible.kind === 'modifier' ? cible.appt : null
  const nouveau = a == null
  const n = cible.kind === 'nouveau' ? (cible as Nouveau) : null
  const candidat = a ? (a.prospect ?? '') : n!.candidat
  const dureeInit = (() => {
    if (cible.kind === 'nouveau') return cible.dureeMin || 60
    if (!a?.endsAt) return 60
    const m = Math.round((new Date(a.endsAt.replace(' ', 'T')).getTime() - new Date(a.startsAt.replace(' ', 'T')).getTime()) / 60000)
    return m > 0 ? m : 60
  })()

  const [titre, setTitre] = useState(a ? a.title : n!.titre)
  const [debut, setDebut] = useState(a ? versSaisie(a.startsAt) : n!.quand)
  const [duree, setDuree] = useState(dureeInit)
  const [type, setType] = useState<ApptType | ''>(a ? a.apptType : (n!.type ?? ''))
  const [lieu, setLieu] = useState(a ? (a.location ?? '') : (n!.lieu ?? ''))
  const [visio, setVisio] = useState(a?.meetUrl ?? '')
  const [statut, setStatut] = useState<ApptStatus>(a ? (cible.kind === 'modifier' && cible.statut) || a.status : 'prevu')
  const [hote, setHote] = useState(a?.hostName ?? '')
  const [hoteMail, setHoteMail] = useState(a?.hostEmail ?? '')
  const [hoteTel, setHoteTel] = useState(a?.hostPhone ?? '')
  const [notes, setNotes] = useState(a?.notes ?? '')
  const [prevenir, setPrevenir] = useState(!!email && prevenirParDefaut)
  // SMS : un mobile, et le SMS connecté. Cochée comme l'e-mail.
  const numero = e164(telephone ?? '')
  const smsRaison = !smsPret ? 'SMS non connecté — Paramètres → Connexions → SMS' : !numero ? 'Aucun numéro de téléphone sur sa fiche' : !smsMobile(numero) ? `${telLisible(numero)} est un fixe : un SMS n’y arrive pas` : ''
  const smsPossible = !!candidat && !smsRaison
  const [parSms, setParSms] = useState(smsPossible && prevenirParDefaut)
  const [smsTexte, setSmsTexte] = useState('')
  const [smsEdite, setSmsEdite] = useState(false)
  const [docs, setDocs] = useState<DocItem[]>([])
  const [joints, setJoints] = useState<number[]>([])
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')
  useEffect(() => { listDocuments().then((d) => setDocs(d.filter((x) => x.sourceKind !== 'televerse' || x.fileUrl))) }, [])
  // Échap ferme CETTE fenêtre et rien d'autre : capturé avant les écouteurs
  // de l'application (fiche, aperçu d'e-mail), qui sont dessous.
  useEffect(() => {
    const h = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); onClose() } }
    window.addEventListener('keydown', h, true)
    return () => window.removeEventListener('keydown', h, true)
  }, [onClose])

  // Le serveur n'écrit au candidat qu'à la création, ou quand l'horaire ou le
  // statut change. Hors de ces cas, la case n'aurait rien à décider : on la tait.
  const changeVisible = nouveau || debut !== versSaisie(a!.startsAt) || statut !== a!.status
  const mailPossible = !!candidat && !!email
  const joli = (() => { try { return new Date(debut).toLocaleString('fr-BE', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' }) } catch { return debut } })()
  // Le SMS proposé, dans sa langue : confirmé / déplacé / annulé, la date, et où.
  const heureChangee = !nouveau && debut !== versSaisie(a!.startsAt)
  const smsVisible = statut !== 'termine'
  const smsAuto = (() => {
    const d = new Date(debut)
    const quand = isNaN(d.getTime()) ? debut
      : d.toLocaleDateString(localeOf(lang), { weekday: 'long', day: '2-digit', month: '2-digit' }) + fixe('rdv.sms.a', lang) + d.toLocaleTimeString(localeOf(lang), { hour: '2-digit', minute: '2-digit' })
    const ou = type === 'telephone' ? fixe('rdv.sms.tel', lang)
      : type === 'visio' ? (visio.trim() ? fixe('rdv.sms.visio', lang, { lien: visio.trim() }) : '')
        : lieu.trim() ? fixe('rdv.sms.lieu', lang, { lieu: lieu.trim() }) : ''
    const cle = statut === 'annule' && !nouveau ? 'rdv.sms.annule' : heureChangee ? 'rdv.sms.modif' : 'rdv.sms'
    return fixe(cle, lang, { prenom: candidat.split(/\s+/)[0] ?? '', quand, ou })
  })()
  useEffect(() => { if (!smsEdite) setSmsTexte(smsAuto) }, [smsAuto, smsEdite])
  const cout = coutSms(smsTexte)

  const valider = async () => {
    if (!titre.trim()) { setErr('Le titre est requis.'); return }
    if (!debut) { setErr("La date et l'heure sont requises."); return }
    if (!type) { setErr('Le type de rendez-vous est obligatoire.'); return }
    if (type === 'visio' && !visio.trim()) { setErr('Indiquez le lien de visioconférence.'); return }
    if (hoteMail.trim() && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(hoteMail.trim())) { setErr("L'e-mail de la personne d'accueil est invalide."); return }
    setBusy(true); setErr('')
    const demande = changeVisible && mailPossible && prevenir
    const { id, notified } = await saveAppointmentNotify(a?.id ?? null, {
      prospect: candidat || null, title: titre.trim(),
      startsAt: debut, endsAt: plusMinutes(debut, duree),
      location: lieu.trim() || null, notes: notes.trim() || null, status: statut,
      apptType: type, meetUrl: visio.trim() || null,
      hostName: hote.trim() || null, hostEmail: hoteMail.trim() || null, hostPhone: hoteTel.trim() || null,
      notifyCandidate: demande, attachDocumentIds: demande ? joints : [],
    })
    setBusy(false)
    if (id == null) { setErr(nouveau ? 'Échec de la planification. Réessayez.' : "Échec de l'enregistrement. Réessayez."); return }
    const bits = [nouveau ? `Rendez-vous planifié — ${joli}` : `Rendez-vous enregistré — ${joli}`]
    if (notified === true) bits.push(joints.length ? `${candidat} prévenu(e) avec ${joints.length} annexe${joints.length > 1 ? 's' : ''}` : `${candidat} prévenu(e)`)
    else if (demande) bits.push(`l'e-mail à ${candidat} n'est pas parti`)
    if (hoteMail.trim()) bits.push(`${hote.trim() || "la personne d'accueil"} a été prévenu(e)`)
    // Le SMS ne part qu'une fois le rendez-vous enregistré.
    if (changeVisible && smsVisible && smsPossible && parSms && smsTexte.trim()) {
      setBusy(true)
      const r = await sendSms(candidat, smsTexte.trim(), 'sms', ['Rendez-vous'])
      setBusy(false)
      bits.push(r.ok ? `SMS envoyé au ${telLisible(r.to || numero)}` : `le SMS n'est pas parti (${r.error || 'refusé'})`)
    }
    onDone(bits.join(' — ') + '.', { id, debut, candidat })
  }

  const lbl: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5852', fontWeight: 500, marginBottom: 5 }
  const fld: React.CSSProperties = { width: '100%', boxSizing: 'border-box', border: '1px solid rgba(34,34,34,.14)', background: '#fff', borderRadius: 10, padding: '11px 13px', color: '#1C1A17', outline: 'none', fontSize: '14px', fontFamily: FONT }
  const sep: React.CSSProperties = { borderTop: '1px solid rgba(34,34,34,.08)', paddingTop: 14 }
  const libCase = statut === 'annule' && !nouveau ? "Prévenir le candidat de l'annulation"
    : nouveau ? 'Envoyer la confirmation au candidat' : 'Prévenir le candidat du changement'

  return (
    /* 265 : elle s'ouvre depuis la fiche (240), les réponses au
       questionnaire (255) et l'aperçu d'e-mail (260) — elle doit passer devant
       chacun. À 258 elle s'ouvrait SOUS l'aperçu : « Planifier le
       rendez-vous » semblait ne rien faire (client, oct. 2026 : « je dois
       pouvoir insérer là le lieu, la date et l'heure »). */
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex: 265, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20 }}>
      <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(0,0,0,.5)', backdropFilter: 'blur(2px)' }} />
      <div role="dialog" aria-label={nouveau ? 'Nouveau rendez-vous' : 'Modifier le rendez-vous'}
        style={{ position: 'relative', width: 'min(560px, 96vw)', maxHeight: '90vh', overflowY: 'auto', background: '#FFFFFF', borderRadius: 12, padding: '22px 22px 24px', boxShadow: '0 24px 60px rgba(0,0,0,.34)', animation: 'crmUp .22s ease', fontFamily: FONT, color: '#1C1A17' }}>
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 4 }}>
          <div style={{ fontSize: '21px', fontWeight: 400, letterSpacing: '-.01em' }}>{nouveau ? 'Nouveau rendez-vous' : 'Modifier le rendez-vous'}</div>
          <button onClick={onClose} aria-label="Fermer" style={{ border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 999, width: 34, height: 34, cursor: 'pointer', fontFamily: 'inherit' }}>✕</button>
        </div>
        <div style={{ fontSize: '12.5px', color: '#7A736A', margin: '0 0 16px', lineHeight: 1.5 }}>
          {candidat ? <>Avec <b style={{ color: '#1C1A17' }}>{candidat}</b> — </> : null}{joli}.
        </div>
        {avertissement && (
          <div style={{ background: '#FBF6EC', border: '1px solid rgba(138,98,21,.22)', borderRadius: 10, padding: '9px 12px', marginBottom: 14, fontSize: '12px', color: '#8A6215', lineHeight: 1.5 }}>⚠ {avertissement}</div>
        )}
        <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
          <div>
            <label style={lbl}>Titre *</label>
            <input className="crm-in" style={fld} value={titre} onChange={(e) => setTitre(e.target.value)} />
          </div>
          <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
            <div style={{ flex: '2 1 240px' }}>
              <label style={lbl}>Date et heure *</label>
              <FrDateTimeInput value={debut} onChange={setDebut} />
            </div>
            <div style={{ flex: '1 1 110px' }}>
              <label style={lbl}>Durée</label>
              <select className="crm-in" style={fld} value={duree} onChange={(e) => setDuree(Number(e.target.value))}>
                {[...new Set([...DUREES, duree])].sort((x, y) => x - y).map((m) => (
                  <option key={m} value={m}>{m < 60 ? `${m} min` : `${Math.floor(m / 60)} h${m % 60 ? String(m % 60).padStart(2, '0') : ''}`}</option>
                ))}
              </select>
            </div>
            {!nouveau && (
              <div style={{ flex: '1 1 120px' }}>
                <label style={lbl}>Statut</label>
                <select className="crm-in" style={fld} value={statut} onChange={(e) => setStatut(e.target.value as ApptStatus)}>
                  {STATUTS.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
                </select>
              </div>
            )}
          </div>
          <div>
            <label style={lbl}>Type de rendez-vous *</label>
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
              {APPT_TYPES.map((t) => {
                const on = type === t.value
                return (
                  <button key={t.value} type="button" onClick={() => setType(t.value)}
                    style={{ flex: '1 1 120px', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 7, border: '1px solid ' + (on ? ACCENT : 'rgba(34,34,34,.16)'), background: on ? '#F9EEF0' : '#fff', color: on ? ACCENT : '#5C5852', borderRadius: 10, padding: '11px 10px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
                    <span>{t.icon}</span>{t.label}
                  </button>
                )
              })}
            </div>
          </div>
          {type === 'visio' && (
            <div>
              <label style={lbl}>Lien de visioconférence *</label>
              <input className="crm-in" style={fld} value={visio} onChange={(e) => setVisio(e.target.value)} placeholder="https://meet.google.com/…" />
            </div>
          )}
          <div>
            <label style={lbl}>Lieu</label>
            <input className="crm-in" list="rdv-lieux" style={fld} value={lieu} onChange={(e) => setLieu(e.target.value)} placeholder="Adresse du rendez-vous" />
            <datalist id="rdv-lieux">{lieux.map((l) => <option key={locationText(l)} value={locationText(l)} />)}</datalist>
          </div>

          {/* Le candidat : une case, visible chaque fois qu'un e-mail peut lui partir. */}
          {candidat && changeVisible && (
            <div style={sep}>
              <label title={mailPossible ? "Date, heure et lieu, avec l'invitation calendrier." : undefined}
                style={{ display: 'flex', gap: 9, alignItems: 'flex-start', cursor: mailPossible ? 'pointer' : 'default', opacity: mailPossible ? 1 : 0.55 }}>
                <input type="checkbox" checked={prevenir && mailPossible} disabled={!mailPossible}
                  onChange={(e) => setPrevenir(e.target.checked)}
                  style={{ width: 16, height: 16, accentColor: ACCENT, marginTop: 1, flex: '0 0 auto' }} />
                <span style={{ fontSize: '13px', fontWeight: 600 }}>
                  {libCase}
                  <span style={{ display: 'block', fontSize: '11.5px', color: '#7A736A', fontWeight: 400, lineHeight: 1.5, marginTop: 2 }}>
                    {mailPossible
                      ? <>À <b>{email}</b>{lang !== 'fr' ? <> — en <b>{nomLangue(lang)}</b></> : null}</>
                      : <>Aucune adresse e-mail sur sa fiche — rien ne peut partir.</>}
                  </span>
                </span>
              </label>
              {smsVisible && (
                <div style={{ marginTop: 12 }}>
                  <label title={smsPossible ? 'Un SMS court dans sa langue, en plus de l’e-mail' : smsRaison}
                    style={{ display: 'flex', gap: 9, alignItems: 'flex-start', cursor: smsPossible ? 'pointer' : 'default', opacity: smsPossible ? 1 : 0.55 }}>
                    <input type="checkbox" checked={parSms && smsPossible} disabled={!smsPossible}
                      onChange={(e) => setParSms(e.target.checked)}
                      style={{ width: 16, height: 16, accentColor: ACCENT, marginTop: 1, flex: '0 0 auto' }} />
                    <span style={{ fontSize: '13px', fontWeight: 600 }}>
                      {statut === 'annule' && !nouveau ? 'Prévenir aussi par SMS' : 'Confirmer aussi par SMS'}
                      <span style={{ display: 'block', fontSize: '11.5px', color: '#7A736A', fontWeight: 400, lineHeight: 1.5, marginTop: 2 }}>
                        {smsPossible
                          ? <>Au <b>{telLisible(numero)}</b>{lang !== 'fr' ? <> — en <b>{nomLangue(lang)}</b></> : null}</>
                          : <>{smsRaison}.</>}
                      </span>
                    </span>
                  </label>
                  {parSms && smsPossible && (
                    <div style={{ marginTop: 8, marginLeft: 25 }}>
                      <textarea className="crm-in" rows={3} value={smsTexte} aria-label="Texte du SMS"
                        onChange={(e) => { setSmsTexte(e.target.value); setSmsEdite(true) }}
                        style={{ ...fld, padding: '9px 11px', fontSize: '13px', lineHeight: 1.45, resize: 'vertical' }} />
                      <div style={{ display: 'flex', gap: 10, alignItems: 'center', fontSize: '11.5px', marginTop: 4 }}>
                        <span style={{ color: cout.parts > 1 ? '#A4520F' : '#7A736A', fontWeight: cout.parts > 1 ? 600 : 400 }}
                          title={cout.unicode ? 'Un caractère spécial fait passer la limite à 70 caractères par SMS' : undefined}>
                          {cout.parts > 1 ? '⚠ ' : ''}{cout.parts} SMS · {[...smsTexte].length} car.
                        </span>
                        {smsEdite && <button type="button" onClick={() => setSmsEdite(false)}
                          style={{ border: 'none', background: 'none', color: ACCENT, fontSize: '11.5px', cursor: 'pointer', padding: 0, fontFamily: FONT }}>↺ Texte proposé</button>}
                      </div>
                    </div>
                  )}
                </div>
              )}
              {prevenir && mailPossible && statut !== 'annule' && (
                <div style={{ marginTop: 12 }}>
                  <label style={lbl}>Annexes à joindre <span style={{ color: '#B8B2A8', fontWeight: 400 }}>({joints.length} sur 10 au plus)</span></label>
                  {docs.length === 0 ? (
                    <div style={{ fontSize: '12px', color: '#7A736A' }}>Aucun document dans la bibliothèque (onglet Documents).</div>
                  ) : (
                    <div style={{ maxHeight: 168, overflowY: 'auto', border: '1px solid rgba(34,34,34,.14)', borderRadius: 10, background: '#fff' }}>
                      {docs.map((d) => {
                        const on = joints.includes(d.id)
                        return (
                          <label key={d.id} style={{ display: 'flex', gap: 9, alignItems: 'center', padding: '8px 11px', cursor: 'pointer', borderBottom: '1px solid rgba(34,34,34,.05)', fontSize: '12.5px' }}>
                            <input type="checkbox" checked={on}
                              onChange={() => setJoints((l) => (on ? l.filter((x) => x !== d.id) : l.length >= 10 ? l : [...l, d.id]))}
                              style={{ width: 15, height: 15, accentColor: ACCENT, flex: '0 0 auto' }} />
                            <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{d.name}</span>
                            {d.typeLabel && <span style={{ flex: '0 0 auto', fontSize: '10.5px', color: '#7A736A' }}>{d.typeLabel}</span>}
                          </label>
                        )
                      })}
                    </div>
                  )}
                </div>
              )}
            </div>
          )}

          <div style={sep}>
            <div title="Côté équipe, pas le candidat" style={{ fontSize: '12.5px', fontWeight: 600, marginBottom: 10 }}>Personne d'accueil</div>
            <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
              <div style={{ flex: 1, minWidth: 140 }}><label style={lbl}>Nom</label><input className="crm-in" style={fld} value={hote} onChange={(e) => setHote(e.target.value)} placeholder="Qui accueille" /></div>
              <div style={{ flex: 1, minWidth: 140 }}><label style={lbl}>E-mail de l'accueil (interne)</label><input type="email" className="crm-in" style={fld} value={hoteMail} onChange={(e) => setHoteMail(e.target.value)} placeholder="reçoit « Rendez-vous à assurer »" /></div>
              <div style={{ flex: 1, minWidth: 140 }}><label style={lbl}>Téléphone</label><input className="crm-in" style={fld} value={hoteTel} onChange={(e) => setHoteTel(e.target.value)} placeholder="+32 4 …" /></div>
            </div>
          </div>
          <div>
            <label style={lbl}>Informations pratiques</label>
            <textarea className="crm-in" rows={3} style={{ ...fld, resize: 'vertical', lineHeight: 1.5 }} value={notes} onChange={(e) => setNotes(e.target.value)} placeholder="Accès, étage, code, documents à apporter…" />
          </div>
          {err && <div style={{ fontSize: '12.5px', color: '#9B2C2C', fontWeight: 500 }}>⚠ {err}</div>}
          <div style={{ display: 'flex', gap: 10, justifyContent: 'flex-end' }}>
            <button onClick={onClose} style={{ border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '12px 20px', fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>Annuler</button>
            <button className="crm-cta" onClick={() => void valider()} disabled={busy} style={{ border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '12px 22px', fontSize: '13.5px', fontWeight: 600, cursor: busy ? 'default' : 'pointer', fontFamily: 'inherit', opacity: busy ? 0.6 : 1 }}>
              {busy ? 'Enregistrement…' : nouveau ? 'Valider le rendez-vous' : 'Enregistrer'}
            </button>
          </div>
        </div>
      </div>
    </div>
  )
}
