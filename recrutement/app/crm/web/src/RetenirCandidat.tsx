import { useEffect, useMemo, useState } from 'react'
import { listMsgTemplates, retenirCandidat, sendNewsletter, type MsgTemplate, type Opportunity } from './api'
import type { Candidate } from './data'

/* « Retenir ce candidat pour l'emplacement » — LE geste de fin de sélection.
 *
 * Un emplacement se joue entre plusieurs candidats ; le jour où l'un signe,
 * il faut faire trois choses d'un coup, et elles n'existaient qu'éparpillées :
 *  1. fermer l'emplacement (plus proposé à personne, badge « Attribué à … »),
 *  2. dire aux autres candidats que c'est attribué — et arrêter leur dossier,
 *     sauf ceux qu'on préfère garder pour un autre lieu,
 *  3. continuer le parcours avec le seul candidat retenu.
 * Rien ne part avant le clic final ; tout passe par les mécaniques existantes
 * (clôture avec motif, lettre groupée, journal) pour rester tracé au même
 * endroit que le reste. */

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"
export const MOTIF_ATTRIBUE = 'Emplacement attribué à un autre candidat'

const MODELE_DEFAUT = {
  subject: "L'Atelier By — l'emplacement de {lieu} est attribué",
  body: "Bonjour {prenom},\n\nL'emplacement de {lieu} vient d'être attribué. Votre candidature reste précieuse : d'autres emplacements ouvrent régulièrement et nous reviendrons vers vous dès qu'une opportunité proche correspond à votre projet.\n\nBien à vous,\n{consultant}\nL'Atelier By",
}

type Decision = 'cloturer' | 'garder'

export default function RetenirCandidat({ candidat, opp, autres, reasons, user, onClose, onCloturer, onDone, onFlash }: {
  candidat: Candidate
  opp: Opportunity
  /** Les autres fiches rattachées au même emplacement, arrêtées comprises. */
  autres: Candidate[]
  reasons: string[]
  user: string
  onClose: () => void
  /** Arrête ces dossiers dans l'état du CRM (même geste que « Arrêter le parcours »). */
  onCloturer: (names: string[], reason: string) => void
  /** L'attribution est faite côté serveur : rafraîchir les emplacements et
   *  rattacher la fiche (oppId) dans l'état local — sinon la prochaine
   *  sauvegarde d'état renverrait `null` et effacerait le rattachement. */
  onDone: () => void
  onFlash: (ok: boolean, text: string) => void
}) {
  const lieu = ((opp.spot || '').trim() ? `${opp.city} — ${opp.spot}` : opp.city).trim()
  const vivants = useMemo(() => autres.filter((c) => !c.closed), [autres])
  const arretes = useMemo(() => autres.filter((c) => c.closed), [autres])
  const [decision, setDecision] = useState<Record<string, Decision>>({})
  const [prevenir, setPrevenir] = useState<Record<string, boolean>>({})
  // Le motif est TOUJOURS « emplacement attribué » au départ — même si la liste
  // personnalisée des motifs ne le contient pas encore (il y est alors ajouté).
  const [motif, setMotif] = useState(MOTIF_ATTRIBUE)
  const [modeles, setModeles] = useState<MsgTemplate[]>([])
  const [modeleId, setModeleId] = useState<string>('defaut')
  const [sujet, setSujet] = useState(MODELE_DEFAUT.subject)
  const [corps, setCorps] = useState(MODELE_DEFAUT.body)
  const [busy, setBusy] = useState(false)

  useEffect(() => { void listMsgTemplates().then((m) => setModeles(m.filter((x) => x.canal === 'email'))) }, [])
  useEffect(() => {
    const esc = (e: KeyboardEvent) => { if (e.key === 'Escape' && !busy) onClose() }
    window.addEventListener('keydown', esc)
    return () => window.removeEventListener('keydown', esc)
  }, [onClose, busy])

  const dec = (c: Candidate): Decision => decision[c.name] ?? 'cloturer'
  const prev = (c: Candidate) => prevenir[c.name] ?? !!c.email
  const aCloturer = vivants.filter((c) => dec(c) === 'cloturer')
  const aPrevenir = vivants.filter((c) => prev(c) && !!c.email)
  const sansMail = vivants.filter((c) => !c.email)

  const choisirModele = (id: string) => {
    setModeleId(id)
    if (id === 'defaut') { setSujet(MODELE_DEFAUT.subject); setCorps(MODELE_DEFAUT.body); return }
    const m = modeles.find((x) => String(x.id) === id)
    if (m) { setSujet(m.subject); setCorps(m.body) }
  }

  const retenir = async () => {
    if (busy) return
    if (aPrevenir.length > 0 && (!sujet.trim() || !corps.trim())) { onFlash(false, "Écrivez l'objet et le message avant de retenir — ou décochez « prévenir »."); return }
    if (!window.confirm(`Retenir ${candidat.name} pour « ${lieu} » ?\n\n· l'emplacement est fermé aux autres candidats\n· ${aCloturer.length} dossier(s) arrêté(s) — motif « ${motif} »\n· ${aPrevenir.length} e-mail(s) envoyé(s)\n\nRéversible : « Libérer » dans Emplacements rouvre l'emplacement ; un dossier arrêté se rouvre depuis sa fiche.`)) return
    setBusy(true)
    // 1 · l'emplacement — c'est le serveur qui attribue, pour que la règle
    //     « un seul retenu » soit tenue même à deux consultants.
    const r = await retenirCandidat(opp.id, candidat.name)
    if (!r.ok) { setBusy(false); onFlash(false, `Attribution refusée : ${r.error}`); return }
    // 2 · les autres — arrêt par la mécanique habituelle, puis la lettre.
    if (aCloturer.length) onCloturer(aCloturer.map((c) => c.name), motif)
    let mailInfo = ''
    if (aPrevenir.length) {
      // {consultant} n'est pas une variable serveur : même signataire pour tous, on le pose ici.
      const rr = await sendNewsletter({ subject: sujet.trim().replace(/\{consultant\}/g, user), body: corps.replace(/\{consultant\}/g, user), to: aPrevenir.map((c) => c.email!.trim()) })
      mailInfo = rr.ok ? (rr.failed === 0 ? ` · ${rr.sent} candidat(s) prévenu(s)` : ` · ${rr.sent} prévenu(s), ${rr.failed} échec(s) (Messagerie)`) : ` · e-mails NON envoyés (${rr.error})`
      // Chacun est prévenu dans SA langue (traduction côté serveur) ; ceux dont
      // la langue n'a pas pu être servie sont nommés, pas oubliés.
      const nt = rr.untranslated ?? []
      if (rr.ok && nt.length) mailInfo += ` · non prévenu(s) faute de traduction : ${nt.join(', ')}`
    }
    setBusy(false)
    onDone()
    onFlash(true, `${candidat.name} retenu(e) pour ${lieu} — emplacement fermé${aCloturer.length ? ` · ${aCloturer.length} dossier(s) arrêté(s)` : ''}${mailInfo}.`)
    onClose()
  }

  const champ: React.CSSProperties = { width: '100%', boxSizing: 'border-box', border: '1px solid rgba(35,34,32,.16)', borderRadius: 10, padding: '9px 12px', fontSize: '13px', fontFamily: 'inherit', color: '#232220', background: '#fff' }
  const h = (t: string) => <div style={{ fontSize: '10px', letterSpacing: '.1em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 700, margin: '16px 0 6px' }}>{t}</div>
  const pill = (on: boolean, txt: string, bg: string, fg: string, onClick: () => void, title: string) => (
    <button type="button" onClick={onClick} title={title} style={{ border: '1px solid ' + (on ? 'transparent' : 'rgba(35,34,32,.14)'), background: on ? bg : '#fff', color: on ? fg : '#B8B2A8', borderRadius: 999, padding: '3px 10px', fontSize: '10.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }}>{txt}</button>
  )

  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 260, display: 'flex', alignItems: 'center', justifyContent: 'center', fontFamily: FONT }}>
      <div onClick={() => !busy && onClose()} style={{ position: 'absolute', inset: 0, background: 'rgba(35,34,32,.5)', backdropFilter: 'blur(3px)' }} />
      <div style={{ position: 'relative', width: 'min(760px, 94vw)', maxHeight: '92vh', overflow: 'auto', background: '#fff', borderRadius: 18, boxShadow: '0 24px 60px rgba(0,0,0,.25)', display: 'flex', flexDirection: 'column' }}>
        <div style={{ padding: '18px 24px 14px', borderBottom: '1px solid #EFEAE2' }}>
          <div style={{ fontSize: '16px', fontWeight: 600 }}>Retenir <span style={{ color: ACCENT }}>{candidat.name}</span> pour {lieu}</div>
          <div style={{ fontSize: '12px', color: '#8A847C', marginTop: 3 }}>
            {vivants.length === 0 ? 'Aucun autre candidat en cours sur cet emplacement.' : `${vivants.length} autre${vivants.length > 1 ? 's' : ''} candidat${vivants.length > 1 ? 's' : ''} en cours sur cet emplacement`}{arretes.length ? ` · ${arretes.length} déjà arrêté${arretes.length > 1 ? 's' : ''}` : ''}
          </div>
        </div>
        <div style={{ padding: '4px 24px 18px' }}>
          {h("1 · L'emplacement")}
          <div style={{ fontSize: '12.5px', lineHeight: 1.5 }}>
            <b>Fermé aux autres candidats</b> — retiré de l'espace candidat et des propositions, badge « Attribué à {candidat.name} » dans Emplacements. {candidat.name} continue seul(e) les étapes suivantes ; le dossier d'implantation reste ouvert.
          </div>

          {vivants.length > 0 && (
            <>
              {h(`2 · Les ${vivants.length} autre${vivants.length > 1 ? 's' : ''} candidat${vivants.length > 1 ? 's' : ''}`)}
              {vivants.map((c) => (
                <div key={c.name} style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '7px 0', borderBottom: '1px solid #F5F1EA' }}>
                  <span style={{ flex: 1, minWidth: 0 }}>
                    <span style={{ fontSize: '12.5px', fontWeight: 600, display: 'block', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{c.name}</span>
                    <span style={{ fontSize: '10.5px', color: '#B8B2A8' }}>étape {c.stageIdx + 1}{c.email ? ` · ${c.email}` : ' · sans e-mail'}</span>
                  </span>
                  <span style={{ width: 118, flex: '0 0 auto', textAlign: 'right' }}>
                    {dec(c) === 'cloturer'
                      ? pill(true, 'arrêter le dossier', '#F9EEF0', ACCENT, () => setDecision({ ...decision, [c.name]: 'garder' }), 'Cliquer pour garder ce dossier ouvert (il vise peut-être un autre lieu)')
                      : pill(true, 'garder ouvert', '#FBF6EC', '#8A6215', () => setDecision({ ...decision, [c.name]: 'cloturer' }), 'Cliquer pour arrêter ce dossier')}
                  </span>
                  <span style={{ width: 84, flex: '0 0 auto', textAlign: 'right' }}>
                    {c.email
                      ? pill(prev(c), prev(c) ? '✉ prévenir' : 'sans e-mail', '#E7F2EA', '#1A6629', () => setPrevenir({ ...prevenir, [c.name]: !prev(c) }), prev(c) ? 'Cliquer pour ne pas envoyer le message' : 'Cliquer pour envoyer le message')
                      : <span style={{ fontSize: '10.5px', color: '#B8B2A8' }}>pas d'e-mail</span>}
                  </span>
                </div>
              ))}
              {arretes.map((c) => (
                <div key={c.name} style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '7px 0', borderBottom: '1px solid #F5F1EA', opacity: 0.5 }}>
                  <span style={{ flex: 1, fontSize: '12.5px' }}>{c.name} <span style={{ fontSize: '10.5px', color: '#B8B2A8' }}>— déjà arrêté ({c.closureReason || 'sans motif'}), écarté</span></span>
                </div>
              ))}
              {aCloturer.length > 0 && (
                <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginTop: 10, fontSize: '12px' }}>
                  <span style={{ color: '#8A847C', flex: '0 0 auto' }}>Motif d'arrêt :</span>
                  <select value={motif} onChange={(e) => setMotif(e.target.value)} style={{ ...champ, width: 'auto', minWidth: 280, appearance: 'auto', cursor: 'pointer' }}>
                    {(reasons.includes(MOTIF_ATTRIBUE) ? reasons : [MOTIF_ATTRIBUE, ...reasons]).map((r) => <option key={r} value={r}>{r}</option>)}
                  </select>
                </div>
              )}
              {sansMail.length > 0 && <div style={{ fontSize: '11.5px', color: '#8A6215', background: '#FBF6EC', borderRadius: 9, padding: '7px 11px', marginTop: 10 }}>Sans e-mail, donc pas prévenu(s) par ce message : <b>{sansMail.map((c) => c.name).join(', ')}</b>. Un appel ou un SMS depuis la fiche.</div>}

              {aPrevenir.length > 0 && (
                <>
                  {h(`3 · Le message envoyé à ${aPrevenir.length} candidat${aPrevenir.length > 1 ? 's' : ''}`)}
                  <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 8, fontSize: '12px' }}>
                    <span style={{ color: '#8A847C', flex: '0 0 auto' }}>Modèle :</span>
                    <select value={modeleId} onChange={(e) => choisirModele(e.target.value)} style={{ ...champ, width: 'auto', minWidth: 280, appearance: 'auto', cursor: 'pointer' }}>
                      <option value="defaut">Emplacement attribué — on reste en contact (proposé)</option>
                      {modeles.map((m) => <option key={m.id} value={String(m.id)}>{m.name}</option>)}
                    </select>
                    <span style={{ fontSize: '10.5px', color: '#B8B2A8' }}>variables : {'{prenom}'} {'{lieu}'} {'{consultant}'}</span>
                  </div>
                  <input value={sujet} onChange={(e) => setSujet(e.target.value)} placeholder="Objet" style={{ ...champ, fontWeight: 600, marginBottom: 6 }} />
                  <textarea value={corps} onChange={(e) => setCorps(e.target.value)} rows={7} style={{ ...champ, resize: 'vertical', lineHeight: 1.5 }} />
                  <div style={{ fontSize: '11px', color: '#B8B2A8', marginTop: 4 }}>Chaque envoi laisse une trace dans le fil du candidat. Vous pouvez enregistrer ce texte comme modèle depuis « Écrire aux candidats ».</div>
                </>
              )}
            </>
          )}
        </div>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '14px 24px', borderTop: '1px solid #EFEAE2', background: '#FCFBF8', borderRadius: '0 0 18px 18px' }}>
          <span style={{ flex: 1, fontSize: '11.5px', color: '#8A847C' }}>1 emplacement fermé · {aCloturer.length} dossier{aCloturer.length > 1 ? 's' : ''} arrêté{aCloturer.length > 1 ? 's' : ''} · {aPrevenir.length} e-mail{aPrevenir.length > 1 ? 's' : ''}</span>
          <button onClick={onClose} disabled={busy} style={{ border: '1px solid rgba(35,34,32,.18)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '9px 16px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>Annuler</button>
          <button onClick={() => void retenir()} disabled={busy} style={{ border: 'none', background: ACCENT, color: '#fff', borderRadius: 999, padding: '9px 20px', fontSize: '12.5px', fontWeight: 700, cursor: busy ? 'wait' : 'pointer', fontFamily: 'inherit', opacity: busy ? 0.6 : 1 }}>{busy ? 'En cours…' : `★ Retenir ${candidat.name}`}</button>
        </div>
      </div>
    </div>
  )
}
