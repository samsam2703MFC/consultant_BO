import { useEffect, useMemo, useRef, useState } from 'react'
import {
  sendNewsletter, sendSmsBroadcast, listDocuments, listForms,
  listMsgTemplates, saveMsgTemplate, deleteMsgTemplate,
  type AiSettings, type DocItem, type CrmForm, type MsgTemplate,
} from './api'
import { applyMailLayout, textToEmailHtml } from './docmerge'
import type { Candidate } from './data'

/**
 * Écrire à un groupe de candidats — un emplacement entier, ou une sélection.
 *
 * Trois partis pris :
 *  · UN composeur pour DEUX canaux. Écrire la même annonce deux fois, dans
 *    deux écrans différents, c'est la garantie que les deux versions finissent
 *    par diverger.
 *  · Personne n'est écarté en silence. Un candidat sans e-mail, ou sans
 *    mobile, est compté et nommé — une diffusion qui oublie discrètement le
 *    tiers de la liste est pire qu'une diffusion qui échoue franchement.
 *  · Le SMS dit son coût AVANT l'envoi. Un seul accent fait passer la limite
 *    de 160 à 70 caractères chez SMSAPI : le compteur l'annonce en direct
 *    plutôt que de le faire découvrir sur la facture.
 */

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

/** Un SMS sans accent tient sur 160 caractères ; avec, sur 70 (GSM-7 → UCS-2). */
export function coutSms(texte: string): { unicode: boolean; parts: number; limite: number } {
  // Hors ASCII = hors alphabet GSM-7, donc UCS-2. L'euro fait exception :
  // il vit dans la table d'extension GSM et ne force pas le basculement.
  const unicode = /[^\x00-\x7F]/.test(texte.replace(/€/g, ''))
  const limite = unicode ? 70 : 160
  const suite = unicode ? 67 : 153   // en plusieurs morceaux, l'en-tête mange des caractères
  const n = texte.length
  const parts = n === 0 ? 0 : n <= limite ? 1 : Math.ceil(n / suite)
  return { unicode, parts, limite }
}

export default function EcrireGroupe({ destinataires, titre, settings, user, onClose, onFlash }: {
  /** Les fiches visées — la liste complète, y compris celles sans e-mail ni mobile. */
  destinataires: Candidate[]
  /** Ce qu'on vise : « Namur — Centre », « la sélection »… */
  titre: string
  settings: AiSettings | null
  user: string
  onClose: () => void
  onFlash: (ok: boolean, text: string) => void
}) {
  const [canal, setCanal] = useState<'email' | 'sms'>('email')
  const [sujet, setSujet] = useState('')
  const [corps, setCorps] = useState('')
  const [texteSms, setTexteSms] = useState('')
  const [envoi, setEnvoi] = useState(false)
  const [apercu, setApercu] = useState(false)
  const [docs, setDocs] = useState<DocItem[]>([])
  const [forms, setForms] = useState<CrmForm[]>([])
  const [docsChoisis, setDocsChoisis] = useState<number[]>([])
  const [formId, setFormId] = useState<number | ''>('')
  const [modeles, setModeles] = useState<MsgTemplate[]>([])
  const [modeleId, setModeleId] = useState<number | ''>('')
  /* Les dossiers arrêtés sont écartés PAR DÉFAUT (décision client) : informer
     d'une ouverture quelqu'un dont on a clos le parcours se lit comme une
     maladresse. La case les rend visibles et les ramène en un clic — écarter
     en silence serait le vrai défaut. */
  const [inclureClos, setInclureClos] = useState(false)
  const corpsRef = useRef<HTMLTextAreaElement | null>(null)
  const smsRef = useRef<HTMLTextAreaElement | null>(null)

  useEffect(() => {
    listDocuments().then((d) => setDocs(d.slice(0, 200)))
    listForms().then(setForms)
    listMsgTemplates().then(setModeles)
  }, [])

  const clos = useMemo(() => destinataires.filter((c) => !!c.closed), [destinataires])
  /** Les fiches réellement visées, une fois les dossiers arrêtés écartés. */
  const vises = useMemo(() => (inclureClos ? destinataires : destinataires.filter((c) => !c.closed)), [destinataires, inclureClos])

  // Qui est joignable, et par quoi. Les deux nombres sont affichés côte à côte :
  // le consultant choisit son canal en connaissance de cause.
  const avecMail = useMemo(() => vises.filter((c) => (c.email ?? '').trim() !== ''), [vises])
  const avecTel = useMemo(() => vises.filter((c) => (c.phone ?? '').trim() !== ''), [vises])
  const sansMail = vises.length - avecMail.length
  const sansTel = vises.length - avecTel.length
  const cible = canal === 'email' ? avecMail : avecTel

  const modelesDuCanal = modeles.filter((m) => m.canal === canal)
  const sms = coutSms(texteSms)

  /** Insère une variable à l'endroit du curseur — jamais en fin de texte. */
  const inserer = (jeton: string) => {
    const el = canal === 'email' ? corpsRef.current : smsRef.current
    const val = canal === 'email' ? corps : texteSms
    const set = canal === 'email' ? setCorps : setTexteSms
    if (!el) { set(val + jeton); return }
    const a = el.selectionStart ?? val.length
    const b = el.selectionEnd ?? a
    set(val.slice(0, a) + jeton + val.slice(b))
    requestAnimationFrame(() => { el.focus(); el.setSelectionRange(a + jeton.length, a + jeton.length) })
  }

  const appliquerModele = (id: number | '') => {
    setModeleId(id)
    if (id === '') return
    const m = modeles.find((x) => x.id === id)
    if (!m) return
    if (m.canal === 'email') { setSujet(m.subject); setCorps(m.body) } else setTexteSms(m.body)
  }

  const enregistrerModele = async () => {
    const texte = canal === 'email' ? corps : texteSms
    if (!texte.trim()) { onFlash(false, 'Écrivez le message avant de l’enregistrer.'); return }
    const nom = window.prompt('Nom du modèle (le même nom remplace le modèle existant) :',
      modeles.find((m) => m.id === modeleId)?.name ?? '')
    if (nom === null || !nom.trim()) return
    const m = await saveMsgTemplate({ canal, name: nom.trim(), subject: canal === 'email' ? sujet : '', body: texte })
    if (!m) { onFlash(false, "Le modèle n'a pas pu être enregistré."); return }
    setModeles((xs) => [...xs.filter((x) => x.id !== m.id), m].sort((a, b) => a.name.localeCompare(b.name, 'fr')))
    setModeleId(m.id)
    onFlash(true, `Modèle « ${m.name} » enregistré.`)
  }

  const supprimerModele = async () => {
    if (modeleId === '') return
    const m = modeles.find((x) => x.id === modeleId)
    if (!m || !window.confirm(`Supprimer le modèle « ${m.name} » ?`)) return
    if (!(await deleteMsgTemplate(m.id))) { onFlash(false, 'Suppression impossible.'); return }
    setModeles((xs) => xs.filter((x) => x.id !== m.id))
    setModeleId('')
  }

  const envoyer = async () => {
    if (envoi) return
    if (cible.length === 0) { onFlash(false, canal === 'email' ? 'Aucun destinataire avec une adresse e-mail.' : 'Aucun destinataire avec un mobile.'); return }
    const quoi = canal === 'email'
      ? `Envoyer « ${sujet.trim() || '(sans objet)'} » à ${cible.length} candidat(s) ?`
      : `Envoyer ce SMS à ${cible.length} candidat(s) ? ${sms.parts * cible.length} SMS seront facturés.`
    if (!window.confirm(`${quoi}\n\nChaque envoi laisse une trace dans le fil du candidat.`)) return
    setEnvoi(true)
    if (canal === 'email') {
      const r = await sendNewsletter({
        subject: sujet.trim(), body: corps, to: cible.map((c) => c.email!.trim()),
        documentIds: docsChoisis, formId: formId === '' ? null : Number(formId),
      })
      setEnvoi(false)
      if (!r.ok) { onFlash(false, `Envoi refusé : ${r.error}.`); return }
      const nt = r.untranslated ?? []
      onFlash(r.failed === 0 && nt.length === 0, [
        r.failed === 0 ? `Lettre envoyée à ${r.sent} candidat(s).` : `${r.sent} envoi(s) réussi(s), ${r.failed} échec(s) — détail dans la Messagerie.`,
        // Pas de français envoyé en silence à qui lit une autre langue.
        nt.length ? `Non envoyée à ${nt.length} candidat(s) faute de traduction dans leur langue : ${nt.slice(0, 6).join(', ')}${nt.length > 6 ? '…' : ''}.` : '',
      ].filter(Boolean).join(' '))
      if (r.failed === 0 && nt.length === 0) onClose()
    } else {
      const r = await sendSmsBroadcast({ text: texteSms, to: cible.map((c) => c.name) })
      setEnvoi(false)
      if (!r.ok) { onFlash(false, `Envoi refusé : ${r.error}.`); return }
      const restes = (r.noPhone ?? []).length
      const nt = r.untranslated ?? []
      onFlash(r.failed === 0 && nt.length === 0, [
        `${r.sent} SMS envoyé(s)`,
        r.failed ? `${r.failed} échec(s)` : '',
        restes ? `${restes} sans numéro exploitable` : '',
        nt.length ? `${nt.length} non envoyé(s) faute de traduction : ${nt.slice(0, 6).join(', ')}` : '',
      ].filter(Boolean).join(' · '))
      if (r.failed === 0 && nt.length === 0) onClose()
    }
  }

  const champ: React.CSSProperties = {
    width: '100%', boxSizing: 'border-box', border: '1px solid rgba(35,34,32,.16)', borderRadius: 10,
    padding: '10px 12px', fontSize: '13.5px', fontFamily: 'inherit', color: '#232220', background: '#fff',
  }
  const lbl: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#8A847C', margin: '14px 0 6px' }
  const onglet = (on: boolean): React.CSSProperties => ({
    border: 'none', cursor: 'pointer', fontFamily: FONT, fontSize: '12.5px', fontWeight: 600,
    padding: '7px 16px', borderRadius: 9, background: on ? '#fff' : 'transparent',
    color: on ? ACCENT : '#8A847C', boxShadow: on ? '0 1px 3px rgba(35,34,32,.12)' : 'none',
  })

  const pret = canal === 'email' ? !!sujet.trim() && !!corps.trim() : !!texteSms.trim()

  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 240, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16 }}>
      <div onClick={() => !envoi && onClose()} style={{ position: 'absolute', inset: 0, background: 'rgba(35,34,32,.5)', backdropFilter: 'blur(3px)' }} />
      <div style={{ position: 'relative', width: 'min(680px, 96vw)', maxHeight: '92vh', overflowY: 'auto', background: '#fff', borderRadius: 16, padding: '22px 24px 20px', boxShadow: '0 20px 60px rgba(20,19,18,.3)', fontFamily: FONT, color: '#232220' }}>

        <div style={{ fontSize: '10.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 5 }}>Informer un groupe</div>
        <div style={{ fontSize: '20px', fontWeight: 400, letterSpacing: '-.01em', marginBottom: 4 }}>
          À {vises.length} candidat{vises.length > 1 ? 's' : ''} · {titre}
        </div>
        <div style={{ fontSize: '12px', color: '#8A847C', marginBottom: 14, lineHeight: 1.6 }}>
          <b>{avecMail.length}</b> ont une adresse e-mail · <b>{avecTel.length}</b> ont un mobile.
          Chaque envoi est personnalisé et tracé dans le fil du candidat.
        </div>

        <div style={{ display: 'inline-flex', gap: 4, background: '#F1ECE4', borderRadius: 11, padding: 3, marginBottom: 4 }}>
          <button onClick={() => { setCanal('email'); setModeleId('') }} style={onglet(canal === 'email')}>✉ E-mail ({avecMail.length})</button>
          <button onClick={() => { setCanal('sms'); setModeleId('') }} style={onglet(canal === 'sms')}>💬 SMS ({avecTel.length})</button>
        </div>
        {/* Les laissés-pour-compte, NOMMÉS : c'est le seul moyen de les
            rattraper autrement (un appel, un courrier). */}
        {(canal === 'email' ? sansMail : sansTel) > 0 && (
          <div style={{ fontSize: '11.5px', color: '#8A6215', background: '#FBF6EC', border: '1px solid #EAD9B8', borderRadius: 10, padding: '8px 12px', marginTop: 8, lineHeight: 1.5 }}>
            {canal === 'email'
              ? <><b>{sansMail}</b> candidat{sansMail > 1 ? 's n’ont' : ' n’a'} pas d’adresse e-mail : {vises.filter((c) => !(c.email ?? '').trim()).map((c) => c.name).slice(0, 6).join(', ')}{sansMail > 6 ? `, +${sansMail - 6}` : ''}.</>
              : <><b>{sansTel}</b> candidat{sansTel > 1 ? 's n’ont' : ' n’a'} pas de mobile : {vises.filter((c) => !(c.phone ?? '').trim()).map((c) => c.name).slice(0, 6).join(', ')}{sansTel > 6 ? `, +${sansTel - 6}` : ''}.</>}
          </div>
        )}

        {/* Langues : chacun reçoit le message dans SA langue. On le dit avant
            l'envoi, avec le nombre de destinataires concernés. */}
        {(() => {
          const autres = cible.filter((c) => c.lang === 'nl' || c.lang === 'en')
          if (!autres.length) return null
          const nl = autres.filter((c) => c.lang === 'nl').length, en = autres.filter((c) => c.lang === 'en').length
          return (
            <div style={{ fontSize: '11.5px', color: '#2E5E8C', background: '#EEF3FA', border: '1px solid rgba(46,94,140,.22)', borderRadius: 10, padding: '8px 12px', marginTop: 8, lineHeight: 1.5 }}>
              Écrivez en français : {[nl ? `${nl} destinataire${nl > 1 ? 's' : ''} le recevr${nl > 1 ? 'ont' : 'a'} en néerlandais` : '', en ? `${en} en anglais` : ''].filter(Boolean).join(', ')} — traduit automatiquement, une fois par langue, variables {'{prenom}'} {'{lieu}'} conservées.
            </div>
          )
        })()}
        {clos.length > 0 && (
          <label title={clos.map((c) => c.name).slice(0, 12).join(', ')}
            style={{ display: 'flex', alignItems: 'center', gap: 8, marginTop: 10, fontSize: '12px', color: '#5C5950', cursor: 'pointer' }}>
            <input type="checkbox" checked={inclureClos} onChange={(e) => setInclureClos(e.target.checked)} style={{ accentColor: ACCENT }} />
            Inclure les <b>{clos.length}</b> dossier{clos.length > 1 ? 's' : ''} arrêté{clos.length > 1 ? 's' : ''}
            <span style={{ color: '#B8B2A8' }}>— écarté{clos.length > 1 ? 's' : ''} par défaut</span>
          </label>
        )}

        <label style={lbl}>Partir d’un modèle</label>
        <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
          <select value={modeleId} onChange={(e) => appliquerModele(e.target.value === '' ? '' : Number(e.target.value))}
            style={{ ...champ, flex: 1, appearance: 'auto', cursor: 'pointer' }}>
            <option value="">— nouveau message —</option>
            {modelesDuCanal.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
          </select>
          {modeleId !== '' && (
            <button onClick={supprimerModele} title="Supprimer ce modèle"
              style={{ border: '1px solid rgba(35,34,32,.18)', background: '#fff', color: '#9B2C2C', borderRadius: 999, padding: '9px 13px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>Supprimer</button>
          )}
        </div>
        {modelesDuCanal.length === 0 && (
          <div style={{ fontSize: '11px', color: '#B8B2A8', marginTop: 6 }}>Aucun modèle {canal === 'email' ? 'd’e-mail' : 'de SMS'} enregistré — écrivez le vôtre et gardez-le avec « ☆ Enregistrer comme modèle ».</div>
        )}

        {canal === 'email' ? (
          <>
            <label style={lbl}>Objet</label>
            <input value={sujet} onChange={(e) => setSujet(e.target.value)} style={{ ...champ, fontWeight: 600 }} placeholder="Une nouvelle boutique ouvre près de chez vous" />
            <label style={lbl}>Message</label>
            <textarea ref={corpsRef} value={corps} onChange={(e) => setCorps(e.target.value)} rows={9}
              style={{ ...champ, lineHeight: 1.6, resize: 'vertical' }}
              placeholder={"Bonjour {prenom},\n\nNous ouvrons un Atelier By à {lieu}…\n\nL'équipe L'Atelier By"} />
            <div style={{ fontSize: '11px', color: '#B8B2A8', margin: '7px 2px 0', lineHeight: 1.5 }}>
              Le message part dans l’habillage HTML de la marque. Une ligne qui n’est qu’une adresse devient un bouton.
            </div>
          </>
        ) : (
          <>
            <label style={lbl}>Texte du SMS</label>
            <textarea ref={smsRef} value={texteSms} onChange={(e) => setTexteSms(e.target.value)} rows={5}
              style={{ ...champ, lineHeight: 1.6, resize: 'vertical' }}
              placeholder={'Bonjour {prenom}, seance d\'info L\'Atelier By a {lieu} le 18/09 a 19h.'} />
            <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 6 }}>
              {texteSms.length} caractère{texteSms.length > 1 ? 's' : ''} · <b>{sms.parts || 0} SMS</b> par destinataire
              {cible.length > 0 && <> · <b>{sms.parts * cible.length} SMS</b> au total</>}
            </div>
            {sms.unicode && (
              <div style={{ borderLeft: '3px solid #E38A3C', background: '#FBF8F3', padding: '9px 13px', fontSize: '11.5px', lineHeight: 1.55, color: '#5C5950', marginTop: 8 }}>
                <b>Un accent a été détecté.</b> La limite passe de 160 à {sms.limite} caractères par SMS — le coût double souvent. Écrire « seance d’info a Namur » sans accent tient en un seul message.
              </div>
            )}
          </>
        )}

        {/* Variables : cliquables, insérées au curseur. */}
        <div style={{ marginTop: 10 }}>
          <div style={{ fontSize: '11px', color: '#B8B2A8', marginBottom: 6 }}>Variables — cliquez pour insérer au curseur :</div>
          <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6 }}>
            {(canal === 'email'
              ? [['prenom', 'Prénom du candidat'], ['nom', 'Nom complet'], ['email', 'Son adresse e-mail'], ['lieu', 'Emplacement visé, tel qu’il est sur sa fiche'], ['formulaire', 'Lien vers le questionnaire choisi ci-dessous — propre à chaque destinataire']]
              : [['prenom', 'Prénom du candidat'], ['nom', 'Nom complet'], ['lieu', 'Emplacement visé, tel qu’il est sur sa fiche']]
            ).map(([k, aide]) => (
              <button key={k} type="button" title={aide} onClick={() => inserer(`{${k}}`)}
                style={{ fontSize: '11px', background: '#F4EFE8', color: '#6b4420', border: '1px solid rgba(107,68,32,.15)', borderRadius: 6, padding: '3px 8px', cursor: 'pointer', fontFamily: 'ui-monospace,Menlo,monospace' }}>{`{${k}}`}</button>
            ))}
          </div>
        </div>

        {canal === 'email' && (
          <>
            {/* Questionnaire : un lien NOMINATIF par destinataire — un lien
                unique partagé enregistrerait toutes les réponses sur la même
                personne. */}
            <label style={lbl}>Joindre un questionnaire</label>
            <select value={formId} onChange={(e) => setFormId(e.target.value === '' ? '' : Number(e.target.value))} style={{ ...champ, appearance: 'auto', cursor: 'pointer' }}>
              <option value="">— aucun —</option>
              {forms.map((f) => <option key={f.id} value={f.id}>{f.name}</option>)}
            </select>
            {formId !== '' && (
              <div style={{ fontSize: '11.5px', color: '#5C5950', marginTop: 6, lineHeight: 1.5 }}>
                Chaque candidat reçoit <b>son propre lien</b>, valable 60 jours. Placez <code style={{ fontFamily: 'ui-monospace,monospace' }}>{'{formulaire}'}</code> dans le message pour choisir où il apparaît — sinon il est ajouté en bouton, en pied.
              </div>
            )}

            <label style={lbl}>
              Joindre un document {docsChoisis.length > 0 && <span style={{ color: ACCENT, fontWeight: 600 }}>· {docsChoisis.length} sur 5</span>}
            </label>
            {docs.length === 0 && <div style={{ fontSize: '12px', color: '#B8B2A8' }}>Aucun document disponible (onglet Documents).</div>}
            {docs.length > 0 && (
              <div style={{ maxHeight: 150, overflowY: 'auto', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '8px 10px', display: 'flex', flexDirection: 'column', gap: 6 }}>
                {docs.map((d) => {
                  const on = docsChoisis.includes(d.id)
                  const plein = !on && docsChoisis.length >= 5
                  return (
                    <label key={d.id} title={plein ? 'Cinq pièces jointes au maximum' : ''} style={{ display: 'flex', alignItems: 'flex-start', gap: 8, cursor: plein ? 'default' : 'pointer', opacity: plein ? 0.45 : 1 }}>
                      <input type="checkbox" checked={on} disabled={plein}
                        onChange={() => setDocsChoisis((xs) => on ? xs.filter((x) => x !== d.id) : [...xs, d.id])}
                        style={{ marginTop: 2, accentColor: ACCENT }} />
                      <span style={{ fontSize: '12.5px', color: '#3A3833', lineHeight: 1.45 }}>
                        {d.name}{d.prospect && <span style={{ color: '#8A847C' }}> · {d.prospect}</span>}
                      </span>
                    </label>
                  )
                })}
              </div>
            )}
            {docsChoisis.some((id) => docs.find((d) => d.id === id)?.prospect) && (
              <div style={{ fontSize: '11.5px', color: ACCENT, marginTop: 6, lineHeight: 1.5, fontWeight: 600 }}>
                ⚠ Un des documents choisis a été généré pour un candidat précis : il partira tel quel à TOUTE la liste.
              </div>
            )}

            <div style={{ marginTop: 12 }}>
              <button onClick={() => setApercu((a) => !a)}
                style={{ border: '1px solid ' + (apercu ? ACCENT : 'rgba(35,34,32,.16)'), background: apercu ? ACCENT : '#fff', color: apercu ? '#fff' : '#5C5950', borderRadius: 999, padding: '6px 14px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
                {apercu ? "Masquer l'aperçu" : "Voir l'aperçu"}
              </button>
            </div>
            {apercu && (
              <div style={{ border: '1px solid rgba(35,34,32,.12)', borderRadius: 12, overflow: 'hidden', marginTop: 12 }}>
                <div style={{ padding: '11px 14px', background: '#F9F8F5', borderBottom: '1px solid rgba(35,34,32,.1)', fontSize: '14px', fontWeight: 600 }}>{sujet.trim() || <span style={{ color: '#B8B2A8' }}>(sans objet)</span>}</div>
                <iframe title="aperçu-lettre" sandbox=""
                  srcDoc={applyMailLayout(settings?.mailLayout, textToEmailHtml(corps.replace(/\{prenom\}/g, 'Marie').replace(/\{nom\}/g, 'Marie Dupont').replace(/\{lieu\}/g, titre)))}
                  style={{ width: '100%', height: '38vh', border: 'none', background: '#fff', display: 'block' }} />
              </div>
            )}
          </>
        )}

        <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginTop: 18, flexWrap: 'wrap', borderTop: '1px solid #EFEAE2', paddingTop: 14 }}>
          <button onClick={enregistrerModele}
            style={{ border: '1px solid rgba(141,29,44,.3)', background: 'none', color: ACCENT, borderRadius: 999, padding: '9px 15px', fontSize: '12px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>☆ Enregistrer comme modèle</button>
          <button disabled={envoi} onClick={onClose} style={{ marginLeft: 'auto', border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '11px 20px', fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>Annuler</button>
          <button disabled={envoi || !pret || cible.length === 0} onClick={envoyer}
            style={{ border: 'none', background: envoi || !pret || cible.length === 0 ? '#D8D2C8' : ACCENT, color: '#fff', borderRadius: 999, padding: '11px 22px', fontSize: '13.5px', fontWeight: 600, cursor: envoi ? 'default' : 'pointer', fontFamily: 'inherit' }}>
            {envoi ? 'Envoi en cours…' : canal === 'email' ? `Envoyer à ${cible.length}` : `Envoyer ${cible.length} SMS`}
          </button>
        </div>
        <div style={{ fontSize: '10.5px', color: '#B8B2A8', textAlign: 'right', marginTop: 8 }}>Envoyé par {user || 'vous'}</div>
      </div>
    </div>
  )
}
