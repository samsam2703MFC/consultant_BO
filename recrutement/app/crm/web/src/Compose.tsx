/**
 * Écrire au candidat — un seul chemin.
 *
 * Il existait quatre façons d'envoyer un e-mail (modèle de priorité, e-mail
 * d'étape, document généré, message libre), chacune avec son bouton, son
 * aperçu et ses variables. On ne savait plus laquelle prendre, ni si le
 * message était déjà parti.
 *
 * SMS (client, oct. 2026 : « rajouter envoyer un SMS, avec une drop list de
 * templates intelligente, qui s'enregistre quand on en fait un nouveau ») :
 * la liste des modèles SMS (`crm_msg_templates`, canal sms — les mêmes que la
 * diffusion groupée), le dernier servi en tête ; choisir un modèle le remplit
 * pour CE candidat ({prenom}, {nom}, {ville}, {lieu}). Un texte nouveau s'enregistre en
 * partant, rendu générique (son prénom redevient {prenom}…) et nommé de ses
 * premiers mots ; un texte identique à un modèle ne crée pas de doublon.
 *
 * Ce composant fournit l'entrée unique et la DÉCISION : à qui · quel message.
 * La relecture, elle, reste confiée aux aperçus existants — celui de la
 * priorité et celui de l'étape sont déjà éprouvés (variables résolues, annexes,
 * mot de passe masqué dans la copie). Les fusionner en un aperçu neuf ferait
 * courir un risque pour un gain nul. Seul le message libre, qui n'avait aucun
 * écran, obtient le sien ici.
 */
import { useEffect, useMemo, useState } from 'react'
import { listDocuments, sendMessage, sendSms, listMsgTemplates, saveMsgTemplate, deleteMsgTemplate, utiliserMsgTemplate, type DocItem, type MsgTemplate, type Reminder } from './api'
import { coutSms } from './EcrireGroupe'
import { BandeauLangue, langOf } from './langue'
import { clamp, isAbandoned, type Candidate, type Stage } from './data'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"
const norm = (s: string) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '')

/** Ce que la modale rend à l'application quand la relecture lui revient. */
export type ComposeChoice =
  | { kind: 'priority'; candidate: string }
  | { kind: 'stage'; candidate: string }
  | { kind: 'document'; candidate: string; documentId: number }

const input: React.CSSProperties = {
  width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '13.5px', color: '#232220',
  background: '#fff', border: '1px solid rgba(35,34,32,.16)', borderRadius: 10, padding: '10px 12px',
}
const lbl: React.CSSProperties = { display: 'block', fontSize: '10.5px', letterSpacing: '.06em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 700, marginBottom: 5 }

const echapRe = (x: string) => x.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
/** « Hannut — Place Henri Hallet » → « Hannut » (variable {ville}, même règle que `lieu_ville` côté serveur). */
const villeDe = (lieu: string) => { const v = lieu.split(/\s+[—–-]\s+/)[0].trim(); return v.toLowerCase() === 'en attente' ? '' : v }
/** Les valeurs du candidat redeviennent des variables : le modèle enregistré sert à tous. */
function generaliser(t: string, c: Candidate): string {
  const nom = c.name.trim()
  const prenom = nom.split(/\s+/)[0] ?? ''
  const lieu = (c.zone ?? '').trim()
  let s = t
  if (nom.includes(' ')) s = s.replace(new RegExp(echapRe(nom), 'g'), '{nom}')
  if (lieu.length >= 3 && lieu.toLowerCase() !== 'en attente') s = s.replace(new RegExp(echapRe(lieu), 'g'), '{lieu}')
  const ville = villeDe(lieu)
  if (ville.length >= 3 && ville !== lieu) s = s.replace(new RegExp(`(^|[^\\p{L}])${echapRe(ville)}(?=[^\\p{L}]|$)`, 'gu'), '$1{ville}')
  if (prenom.length >= 2) s = s.replace(new RegExp(`(^|[^\\p{L}])${echapRe(prenom)}(?=[^\\p{L}]|$)`, 'gu'), '$1{prenom}')
  return s
}
/** …et un modèle se remplit pour CE candidat. */
function remplir(t: string, c: Candidate): string {
  const nom = c.name.trim()
  return t.replace(/\{prenom\}/g, nom.split(/\s+/)[0] ?? '').replace(/\{nom\}/g, nom).replace(/\{lieu\}/g, (c.zone ?? '').trim()).replace(/\{ville\}/g, villeDe((c.zone ?? '').trim()))
}
const memeTexte = (a: string, b: string) => a.replace(/\s+/g, ' ').trim() === b.replace(/\s+/g, ' ').trim()
/** Le nom d'un nouveau modèle : ses premiers mots, sur une ligne. */
const nomAuto = (t: string) => { const l = t.replace(/\s+/g, ' ').trim(); return l.length > 46 ? l.slice(0, 44).trimEnd() + '…' : l }

export default function Compose({ open, candidates, stages, reminders, initial, onClose, onPick, onFlash, onSent, smsPret = true }: {
  open: boolean
  /** Le SMS est-il connecté (Paramètres → Intégrations) ? */
  smsPret?: boolean
  candidates: Candidate[]
  stages: Stage[]
  reminders: Reminder[]
  /** Candidat pré-choisi (ouverture depuis une fiche ou la barre de commande). */
  initial?: string | null
  onClose: () => void
  /** Relecture déléguée à l'aperçu correspondant. */
  onPick: (c: ComposeChoice) => void
  onFlash: (ok: boolean, msg: string) => void
  /** Un message libre est parti : c'est un mouvement du dossier (par le nom). */
  /** `parti` : l'e-mail est réellement parti (pas un brouillon). */
  onSent?: (candidat: string, parti: boolean) => void
}) {
  const [step, setStep] = useState<0 | 1 | 2>(0)
  const [who, setWho] = useState('')
  const [q, setQ] = useState('')
  const [docs, setDocs] = useState<DocItem[]>([])
  // Plusieurs pièces possibles (dix au plus, limite serveur) : un plan d'accès
  // ET une brochure partent souvent ensemble.
  const [docIds, setDocIds] = useState<number[]>([])
  const [subject, setSubject] = useState('')
  const [body, setBody] = useState('')
  const [busy, setBusy] = useState(false)
  // Étape 3 : e-mail libre ou SMS.
  const [mode, setMode] = useState<'email' | 'sms'>('email')
  const [modeles, setModeles] = useState<MsgTemplate[]>([])
  const [modeleId, setModeleId] = useState(0)
  const [sms, setSms] = useState('')
  const [garder, setGarder] = useState(true)
  const [nomModele, setNomModele] = useState('')

  useEffect(() => {
    if (!open) return
    setWho(initial ?? ''); setStep(initial ? 1 : 0); setQ('')
    setDocIds([]); setSubject(''); setBody(''); setBusy(false)
    setMode('email'); setModeleId(0); setSms(''); setGarder(true); setNomModele('')
    // Documents GÉNÉRIQUES et ceux DU candidat choisi : joindre le document
    // personnalisé d'un autre candidat serait une fuite de données.
    void listDocuments().then(setDocs)
  }, [open, initial])
  // La liste des pièces proposées dépend du candidat choisi à l'étape 1.
  const joignables = useMemo(() => docs.filter((d) => !d.prospect || d.prospect === who), [docs, who])

  const cand = candidates.find((c) => c.name === who)
  const sidx = cand ? clamp(cand.stageIdx, stages.length) : 0
  const stage = cand ? stages[sidx] : undefined

  const hits = useMemo(() => {
    const n = norm(q.trim())
    return candidates
      .filter((c) => !n || norm(c.name).includes(n) || norm(c.email ?? '').includes(n) || norm(c.zone ?? '').includes(n))
      .sort((a, b) => Number(isAbandoned(a)) - Number(isAbandoned(b)))
      .slice(0, 8)
  }, [q, candidates])

  const modelesSms = useMemo(() => modeles.filter((m) => m.canal === 'sms'), [modeles])
  if (!open) return null

  const ouvrirSms = () => {
    setMode('sms'); setStep(2); setModeleId(0); setSms(''); setGarder(true); setNomModele('')
    void listMsgTemplates().then(setModeles)
  }
  const choisirModele = (id: number) => {
    setModeleId(id)
    const m = modelesSms.find((x) => x.id === id)
    if (m && cand) setSms(remplir(m.body, cand))
    else setSms('')
  }
  // Le texte tel qu'il serait enregistré, et le modèle qu'il reprend déjà.
  const generique = cand ? generaliser(sms, cand) : sms
  const dejaModele = modelesSms.find((m) => memeTexte(m.body, generique))
  const nouveau = !!sms.trim() && !dejaModele
  const cout = coutSms(sms)

  const sendSmsLibre = async () => {
    if (!cand || busy || !sms.trim()) return
    if (!(cand.phone ?? '').trim()) { onFlash(false, `Renseignez le mobile de ${cand.name} dans sa fiche.`); return }
    setBusy(true)
    const r = await sendSms(cand.name, sms.trim(), 'sms', ['Message libre'])
    if (!r.ok) {
      setBusy(false)
      onFlash(false, r.error === 'sms_not_configured' ? 'Le SMS n’est pas connecté (Paramètres → Intégrations).' : r.error === 'no_phone' ? `Aucun numéro exploitable pour ${cand.name}.` : `Échec de l'envoi du SMS : ${r.error || 'erreur'}.`)
      return
    }
    // La liste apprend : un texte nouveau devient un modèle (générique), un
    // modèle repris remonte en tête.
    let note = ''
    if (dejaModele) void utiliserMsgTemplate(dejaModele.id)
    else if (garder) {
      const base = (nomModele.trim() || nomAuto(generique)).slice(0, 150)
      const pris = new Set(modelesSms.map((m) => m.name))
      let nom = base, k = 2
      while (pris.has(nom)) nom = `${base} (${k++})`
      const t = await saveMsgTemplate({ canal: 'sms', name: nom, body: generique })
      if (t) { void utiliserMsgTemplate(t.id); note = ` Ajouté à vos modèles : « ${nom} ».` }
    }
    setBusy(false)
    onFlash(true, `SMS envoyé à ${cand.name} (${r.to ?? cand.phone}).${note}`)
    onSent?.(cand.name, false)
    onClose()
  }
  const retirerModele = async () => {
    const m = modelesSms.find((x) => x.id === modeleId)
    if (!m || !window.confirm(`Retirer le modèle « ${m.name} » de la liste ? (Pour toute l'équipe.)`)) return
    if (await deleteMsgTemplate(m.id)) { setModeles((l) => l.filter((x) => x.id !== m.id)); setModeleId(0) }
  }

  const sendFree = async () => {
    if (!cand || busy) return
    if (!cand.email) { onFlash(false, `Renseignez l'e-mail de ${cand.name} dans sa fiche.`); return }
    if (!subject.trim() || !body.trim()) { onFlash(false, 'Objet et message sont requis.'); return }
    setBusy(true)
    const r = await sendMessage({
      prospect: cand.name, direction: 'sortant', channel: 'email', to: cand.email,
      subject: subject.trim(), body, tags: ['Message libre'], lang: langOf(cand.lang),
      ...(docIds.length ? { attachDocumentIds: docIds } : {}),
    })
    setBusy(false)
    if (r.ok && r.status === 'envoye') onFlash(true, `Message envoyé à ${cand.name}.`)
    else if (r.ok) onFlash(false, `Message enregistré en ${r.status ?? 'brouillon'} — à vérifier dans Messagerie.`)
    else { onFlash(false, `Échec de l'envoi : ${r.error || 'erreur'}.`); return }
    onSent?.(cand.name, r.status === 'envoye')
    onClose()
  }

  const Choice = ({ icon, bg, title, sub, badge, on, dim }: { icon: string; bg?: string; title: string; sub: React.ReactNode; badge?: React.ReactNode; on: () => void; dim?: boolean }) => (
    <button onClick={dim ? undefined : on} disabled={dim} className={dim ? undefined : 'crm-card'}
      style={{ width: '100%', boxSizing: 'border-box', textAlign: 'left', display: 'flex', gap: 11, alignItems: 'flex-start', background: '#fff', border: '1px solid rgba(35,34,32,.12)', borderRadius: 12, padding: '12px 13px', marginBottom: 8, cursor: dim ? 'default' : 'pointer', fontFamily: FONT, opacity: dim ? .55 : 1, transition: 'border-color .2s,box-shadow .25s' }}>
      <span style={{ width: 32, height: 32, flex: '0 0 auto', borderRadius: 9, display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '15px', background: bg ?? '#F4EFE8' }}>{icon}</span>
      <span style={{ flex: 1, minWidth: 0 }}>
        <span style={{ display: 'block', fontSize: '13px', fontWeight: 600 }}>{title}</span>
        <span style={{ display: 'block', fontSize: '11.5px', color: '#8A847C', lineHeight: 1.5, marginTop: 2 }}>{sub}</span>
      </span>
      {badge}
    </button>
  )

  return (
    /* 250 : « Écrire… » s'ouvre aussi par Ctrl+K pendant qu'une fiche (240) est
       ouverte ; à égalité, la fiche peinte après la recouvrait. */
    <div style={{ position: 'fixed', inset: 0, zIndex: 250, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20 }}>
      <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(35,34,32,.46)', backdropFilter: 'blur(3px)' }} />
      <div style={{ position: 'relative', width: 'min(620px,96vw)', maxHeight: '88vh', overflowY: 'auto', background: '#FCFBF8', borderRadius: 16, boxShadow: '0 24px 60px rgba(28,59,46,.26)', animation: 'crmUp .22s ease', fontFamily: FONT, color: '#232220' }}>
        <div style={{ padding: '20px 22px 0' }}>
          <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12 }}>
            <div style={{ fontSize: '20px', fontWeight: 400, letterSpacing: '-.01em' }}>{step === 0 ? 'Écrire à…' : step === 1 ? `Écrire à ${who}` : mode === 'sms' ? `SMS à ${who}` : 'Message libre'}</div>
            <button onClick={onClose} aria-label="Fermer" style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, width: 34, height: 34, cursor: 'pointer', fontFamily: 'inherit', flex: '0 0 auto' }}>✕</button>
          </div>
          <div style={{ display: 'flex', alignItems: 'center', margin: '14px 0 16px' }}>
            {(['À qui', 'Quel message', 'Relecture & envoi'] as const).map((t, i) => (
              <span key={t} style={{ display: 'contents' }}>
                {i > 0 && <span style={{ flex: 1, height: 1, background: 'rgba(35,34,32,.14)', margin: '0 9px' }} />}
                <button onClick={() => i < step && setStep(i as 0 | 1)}
                  style={{ display: 'inline-flex', alignItems: 'center', gap: 7, border: 'none', background: 'none', padding: 0, fontFamily: 'inherit', fontSize: '11.5px', fontWeight: 600, whiteSpace: 'nowrap', cursor: i < step ? 'pointer' : 'default', color: i === step ? '#232220' : i < step ? '#5C5950' : '#B8B2A8' }}>
                  <span style={{ width: 19, height: 19, borderRadius: '50%', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: '10.5px', fontWeight: 700, background: i === step ? ACCENT : i < step ? '#E7F2EA' : '#E4DFD6', color: i === step ? '#fff' : i < step ? '#1A6629' : '#8A847C' }}>{i < step ? '✓' : i + 1}</span>
                  {t}
                </button>
              </span>
            ))}
          </div>
        </div>

        <div style={{ padding: '0 22px 22px' }}>
          {/* ---------- 1 · à qui ---------- */}
          {step === 0 && (
            <>
              <input autoFocus value={q} onChange={(e) => setQ(e.target.value)} placeholder="Un nom, un e-mail, une localisation…" style={{ ...input, marginBottom: 12 }} />
              {hits.length === 0 && <div style={{ fontSize: '13px', color: '#B8B2A8', padding: '18px 0', textAlign: 'center' }}>Aucun candidat pour « {q} ».</div>}
              {hits.map((c) => (
                <button key={c.name} className="crm-card" onClick={() => { setWho(c.name); setStep(1) }}
                  style={{ width: '100%', boxSizing: 'border-box', textAlign: 'left', display: 'flex', alignItems: 'center', gap: 11, background: '#fff', border: '1px solid rgba(35,34,32,.12)', borderRadius: 12, padding: '10px 13px', marginBottom: 7, cursor: 'pointer', fontFamily: FONT }}>
                  <span style={{ flex: 1, minWidth: 0 }}>
                    <span style={{ display: 'block', fontSize: '13px', fontWeight: 600, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{c.name}</span>
                    <span style={{ display: 'block', fontSize: '11.5px', color: c.email ? '#8A847C' : '#9B2C2C' }}>{c.email || "pas d'e-mail — à renseigner dans sa fiche"}</span>
                  </span>
                  <span style={{ flex: '0 0 auto', fontSize: '11.5px', color: '#8A847C' }}>{c.zone}</span>
                </button>
              ))}
            </>
          )}

          {/* ---------- 2 · quel message ---------- */}
          {step === 1 && cand && (
            <>
              {!cand.email && (
                <div style={{ background: '#FBEEEF', border: '1px solid rgba(155,44,44,.24)', color: '#9B2C2C', borderRadius: 10, padding: '10px 12px', fontSize: '12.5px', lineHeight: 1.5, marginBottom: 12 }}>
                  {cand.name} n'a pas d'adresse e-mail : renseignez-la dans sa fiche pour lui écrire{(cand.phone ?? '').trim() ? ' — le SMS, lui, est possible' : ''}.
                </div>
              )}

              <Choice icon="📍" bg="#EEF3FA" title={`E-mail de l'étape ${sidx + 1} — ${stage?.name ?? ''}`}
                sub="Variables résolues (rendez-vous, espace candidat) et annexes de l'étape."
                on={() => onPick({ kind: 'stage', candidate: cand.name })} />
              <Choice icon="📄" title="Un document de la bibliothèque"
                sub="Généré avec les données du candidat, puis joint à l'e-mail."
                on={() => onPick({ kind: 'document', candidate: cand.name, documentId: 0 })} />
              <Choice icon="✍" title="Message libre"
                sub="Page blanche, avec pièce jointe facultative."
                on={() => { setMode('email'); setStep(2) }} />
              <Choice icon="💬" bg="#E7F2EA" title="Envoyer un SMS"
                sub={!smsPret ? 'Le SMS n’est pas connecté (Paramètres → Intégrations).'
                  : (cand.phone ?? '').trim() ? <>Sur son mobile ({cand.phone}) — vos modèles en un clic, un texte nouveau s'y ajoute en partant.</>
                  : <span style={{ color: '#9B2C2C' }}>Pas de numéro de mobile : renseignez-le dans sa fiche.</span>}
                dim={!smsPret || !(cand.phone ?? '').trim()}
                on={ouvrirSms} />
            </>
          )}

          {/* ---------- 3 · message libre (les autres modèles ont leur aperçu) ---------- */}
          {step === 2 && cand && mode === 'sms' && (
            <>
              <div style={{ fontSize: '12px', color: '#8A847C', marginBottom: 12 }}>À : <b style={{ color: '#232220' }}>{cand.phone || '—'}</b></div>
              <BandeauLangue lang={cand.lang} nom={cand.name} genre="sms" textes={[sms]} onTraduit={([a]) => setSms(a)} />
              <div style={{ marginBottom: 12 }}>
                <label style={lbl}>Modèle</label>
                <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
                  <select value={modeleId} onChange={(e) => choisirModele(Number(e.target.value))} style={{ ...input, flex: 1, minWidth: 0, appearance: 'auto', cursor: 'pointer' }}>
                    <option value={0}>✍ Nouveau message</option>
                    {modelesSms.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
                  </select>
                  {modeleId > 0 && (
                    <button type="button" onClick={() => void retirerModele()} title="Retirer ce modèle de la liste"
                      style={{ flex: '0 0 auto', border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#8A847C', borderRadius: 10, width: 40, height: 40, cursor: 'pointer', fontFamily: FONT }}>🗑</button>
                  )}
                </div>
                {modelesSms.length === 0 && <div style={{ fontSize: '11.5px', color: '#B8B2A8', marginTop: 5 }}>Aucun modèle encore : le premier SMS que vous écrivez ici en deviendra un.</div>}
              </div>
              <div style={{ marginBottom: 6 }}>
                <label style={lbl}>Message</label>
                <textarea autoFocus rows={5} value={sms} onChange={(e) => setSms(e.target.value)} placeholder={`Bonjour ${cand.name.split(' ')[0]}, …`} style={{ ...input, lineHeight: 1.55, resize: 'vertical' }} />
              </div>
              <div style={{ display: 'flex', justifyContent: 'space-between', gap: 10, flexWrap: 'wrap', fontSize: '11.5px', color: cout.parts > 1 ? '#8A6215' : '#8A847C', marginBottom: 12 }}>
                <span>{sms.length} caractère{sms.length > 1 ? 's' : ''} · {cout.parts} SMS{cout.unicode ? ` (accents : ${cout.limite} caractères par SMS)` : ''}</span>
                <span style={{ color: '#B8B2A8' }}>Variables d'un modèle : {'{prenom}'} {'{nom}'} {'{ville}'} {'{lieu}'}</span>
              </div>
              {nouveau && (
                <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap', background: '#F4F0EA', borderRadius: 10, padding: '9px 11px', marginBottom: 14, fontSize: '12.5px' }}>
                  <label style={{ display: 'inline-flex', alignItems: 'center', gap: 7, cursor: 'pointer', flex: '0 0 auto' }}>
                    <input type="checkbox" checked={garder} onChange={(e) => setGarder(e.target.checked)} style={{ accentColor: ACCENT }} />
                    Ajouter à mes modèles
                  </label>
                  {garder && <input value={nomModele} onChange={(e) => setNomModele(e.target.value)} placeholder={nomAuto(generique)} aria-label="Nom du modèle"
                    style={{ ...input, flex: '1 1 200px', padding: '6px 10px', fontSize: '12.5px' }} />}
                  {garder && generique !== sms.trim() && <span style={{ flexBasis: '100%', fontSize: '11.5px', color: '#8A847C' }}>Enregistré pour tous : « {generique.length > 90 ? generique.slice(0, 88) + '…' : generique} »</span>}
                </div>
              )}
            </>
          )}

          {step === 2 && cand && mode === 'email' && (
            <>
              <div style={{ fontSize: '12px', color: '#8A847C', marginBottom: 12 }}>À : <b style={{ color: '#232220' }}>{cand.email || '—'}</b></div>
              <div style={{ marginBottom: 12 }}>
                <label style={lbl}>Objet</label>
                <BandeauLangue lang={cand.lang} nom={cand.name} textes={[subject, body]} onTraduit={([a, b]) => { setSubject(a); setBody(b) }} />
                <input autoFocus value={subject} onChange={(e) => setSubject(e.target.value)} placeholder="Objet du message" style={input} />
              </div>
              <div style={{ marginBottom: 12 }}>
                <label style={lbl}>Message</label>
                <textarea rows={12} value={body} onChange={(e) => setBody(e.target.value)} placeholder={`Bonjour ${cand.name.split(' ')[0]},\n\n…`} style={{ ...input, lineHeight: 1.55, resize: 'vertical' }} />
              </div>
              <div style={{ marginBottom: 14 }}>
                <label style={lbl}>Pièces jointes{docIds.length ? ` (${docIds.length})` : ''} <span style={{ textTransform: 'none', letterSpacing: 0, fontWeight: 400, color: '#B8B2A8' }}>— documents de {cand.name.split(' ')[0]} et documents génériques</span></label>
                {joignables.length === 0 && <div style={{ fontSize: '12.5px', color: '#B8B2A8' }}>Aucun document disponible.</div>}
                {/* Cochées = jointes. Les documents du candidat d'abord, les génériques ensuite. */}
                <div style={{ display: 'flex', flexDirection: 'column', gap: 4, maxHeight: 180, overflowY: 'auto' }}>
                  {[...joignables.filter((d) => d.prospect), ...joignables.filter((d) => !d.prospect)].map((d) => {
                    const on = docIds.includes(d.id)
                    const plein = !on && docIds.length >= 10
                    return (
                      <label key={d.id} style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: '12.5px', color: plein ? '#B8B2A8' : '#232220', cursor: plein ? 'default' : 'pointer' }}>
                        <input type="checkbox" checked={on} disabled={plein} onChange={(e) => setDocIds((prev) => e.target.checked ? [...prev, d.id] : prev.filter((x) => x !== d.id))} style={{ accentColor: ACCENT }} />
                        <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{d.name}{d.stageLabel ? <span style={{ color: '#8A847C' }}> — {d.stageLabel}</span> : null}</span>
                        <span style={{ flex: '0 0 auto', fontSize: '10.5px', fontWeight: 600, color: d.prospect ? '#1A6629' : '#5C5950', background: d.prospect ? '#E7F2EA' : '#F1ECE4', borderRadius: 999, padding: '2px 8px' }}>{d.prospect ? 'du candidat' : 'générique'}</span>
                      </label>
                    )
                  })}
                </div>
                {docIds.length >= 10 && <div style={{ fontSize: '11.5px', color: '#8A6215', marginTop: 6 }}>Dix pièces au plus par e-mail.</div>}
              </div>
            </>
          )}

          <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap', marginTop: 4 }}>
            {step > 0 && <button onClick={() => setStep((step - 1) as 0 | 1)} style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '11px 18px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }}>‹ Retour</button>}
            {step === 2 && mode === 'sms' && (
              <button className="crm-cta" onClick={() => void sendSmsLibre()} disabled={busy || !sms.trim() || !(cand?.phone ?? '').trim()}
                style={{ flex: 1, border: 'none', background: busy || !sms.trim() || !(cand?.phone ?? '').trim() ? '#C7C1B6' : ACCENT, color: '#fff', borderRadius: 999, padding: '12px 18px', fontSize: '13.5px', fontWeight: 600, cursor: busy ? 'default' : 'pointer', fontFamily: FONT }}>
                {busy ? 'Envoi…' : `Envoyer le SMS${cout.parts > 1 ? ` (${cout.parts} SMS)` : ''}`}
              </button>
            )}
            {step === 2 && mode === 'email' && (
              <button className="crm-cta" onClick={sendFree} disabled={busy || !cand?.email || !subject.trim() || !body.trim()}
                style={{ flex: 1, border: 'none', background: busy || !cand?.email || !subject.trim() || !body.trim() ? '#C7C1B6' : ACCENT, color: '#fff', borderRadius: 999, padding: '12px 18px', fontSize: '13.5px', fontWeight: 600, cursor: busy ? 'default' : 'pointer', fontFamily: FONT }}>
                {busy ? 'Envoi…' : 'Envoyer'}
              </button>
            )}
          </div>
        </div>
      </div>
    </div>
  )
}
