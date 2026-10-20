import { useEffect, useMemo, useRef, useState } from 'react'
import {
  sendNewsletter, sendSmsBroadcast, listDocuments, listForms,
  listMsgTemplates, saveMsgTemplate, deleteMsgTemplate,
  urlFichierProjet,
  type AiSettings, type DocItem, type CrmForm, type MsgTemplate, type FichierProjet,
} from './api'
import { applyMailLayout, textToEmailHtml } from './docmerge'
import { aSigne, type Candidate } from './data'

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
/** Clé d'un destinataire dans la liste à cocher : son adresse, à défaut son nom. */
const cleDest = (c: Candidate) => (c.email ?? '').trim().toLowerCase() || 'n:' + c.name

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

/** Un fichier qui ne part qu'aux candidats ayant signé : un plan, ou un fichier réglé « après signature ». */
const verrouille = (f: FichierProjet) => f.dossier === 'plans' || f.visible === 'signature'
const LIMITE_PJ = 18 * 1024 * 1024

export default function EcrireGroupe({ destinataires, titre, settings, user, onClose, onFlash, pieces, onEnvoye }: {
  /** Les fiches visées — la liste complète, y compris celles sans e-mail ni mobile. */
  destinataires: Candidate[]
  /** Ce qu'on vise : « Namur — Centre », « la sélection »… */
  titre: string
  settings: AiSettings | null
  user: string
  onClose: () => void
  onFlash: (ok: boolean, text: string) => void
  /** Fichiers du projet à joindre (« 📁 Fichiers » → « Envoyer la sélection ») ;
   *  `etapeSig` : l'étape « Signature » — un plan ne part qu'à qui l'a passée. */
  pieces?: { opp: number; fichiers: FichierProjet[]; etapeSig: number | null }
  /** Prévenu après un envoi réussi (l'écran Fichiers relit dates et visibilités). */
  onEnvoye?: () => void
}) {
  const [canal, setCanal] = useState<'email' | 'sms'>('email')
  const avecBp = !!pieces?.fichiers.some((f) => f.dossier === 'bp')
  const [sujet, setSujet] = useState(() => pieces ? (avecBp ? 'Votre business plan — L’Atelier By {ville}' : 'Votre projet L’Atelier By à {ville}') : '')
  const [corps, setCorps] = useState(() => pieces
    ? `Bonjour {prenom},\n\nVous trouverez ci-joint ${avecBp ? 'le business plan mis à jour' : 'les documents'} de notre projet de {ville}.\n\nNous restons à votre disposition pour le parcourir ensemble.\n\nL’équipe L’Atelier By`
    : '')
  const [piecesChoisies, setPiecesChoisies] = useState<Set<string>>(() => new Set(pieces?.fichiers.map((f) => f.ref) ?? []))
  const [texteSms, setTexteSms] = useState('')
  const [envoi, setEnvoi] = useState(false)
  const [apercu, setApercu] = useState(false)
  const [docs, setDocs] = useState<DocItem[]>([])
  const [forms, setForms] = useState<CrmForm[]>([])
  const [docsChoisis, setDocsChoisis] = useState<number[]>([])
  const [formId, setFormId] = useState<number | ''>('')
  const [modeles, setModeles] = useState<MsgTemplate[]>([])
  const [modeleId, setModeleId] = useState<number | ''>('')
  /* Qui reçoit : chaque fiche se coche ou se décoche (client, oct. 2026 :
     « cocher ou décocher des candidats pour le mail groupé, cochés par
     défaut »). Les dossiers arrêtés restent DÉCOCHÉS d'office (décision
     client) : informer d'une ouverture quelqu'un dont on a clos le parcours se
     lit comme une maladresse — ils sont dans la liste, un clic les ramène. */
  const [coches, setCoches] = useState<Set<string>>(() => new Set(destinataires.filter((c) => !c.closed).map(cleDest)))
  const [chercheDest, setChercheDest] = useState('')
  const corpsRef = useRef<HTMLTextAreaElement | null>(null)
  const smsRef = useRef<HTMLTextAreaElement | null>(null)

  useEffect(() => {
    listDocuments().then((d) => setDocs(d.slice(0, 200)))
    listForms().then(setForms)
    listMsgTemplates().then(setModeles)
  }, [])

  /** Les fiches réellement visées : celles qui sont cochées. */
  const vises = useMemo(() => destinataires.filter((c) => coches.has(cleDest(c))), [destinataires, coches])
  /** La liste à cocher : dossiers ouverts d'abord, arrêtés ensuite, chacun par nom. */
  const liste = useMemo(() => [...destinataires].sort((a, b) => Number(!!a.closed) - Number(!!b.closed) || a.name.localeCompare(b.name, 'fr')), [destinataires])
  const basculer = (c: Candidate) => setCoches((xs) => { const n = new Set(xs); const k = cleDest(c); if (n.has(k)) n.delete(k); else n.add(k); return n })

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
        pieceKeys: piecesJointes.map((f) => f.ref),
      })
      setEnvoi(false)
      if (!r.ok) { onFlash(false, `Envoi refusé : ${r.error}.`); return }
      if (r.sent > 0) onEnvoye?.()
      const nt = r.untranslated ?? []
      const sp = r.sansPlans ?? []
      onFlash(r.failed === 0 && nt.length === 0, [
        r.failed === 0 ? `Lettre envoyée à ${r.sent} candidat(s).` : `${r.sent} envoi(s) réussi(s), ${r.failed} échec(s) — détail dans la Messagerie.`,
        // Pas de français envoyé en silence à qui lit une autre langue.
        nt.length ? `Non envoyée à ${nt.length} candidat(s) faute de traduction dans leur langue : ${nt.slice(0, 6).join(', ')}${nt.length > 6 ? '…' : ''}.` : '',
        sp.length ? `Sans les plans (pas encore signé) : ${sp.slice(0, 6).join(', ')}${sp.length > 6 ? '…' : ''}.` : '',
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

  /* Fichiers du projet : ceux qui restent cochés. Un plan ne part qu'aux
     destinataires qui ont signé — dit ICI, avant l'envoi, et revérifié par le serveur. */
  const piecesJointes = (pieces?.fichiers ?? []).filter((f) => piecesChoisies.has(f.ref))
  const nSignes = pieces ? cible.filter((c) => aSigne(c, pieces.etapeSig)).length : 0
  const poidsPj = piecesJointes.reduce((t, f) => t + f.taille, 0)
  const tropLourd = canal === 'email' && poidsPj > LIMITE_PJ
  const pret = canal === 'email' ? !!sujet.trim() && !!corps.trim() && !tropLourd : !!texteSms.trim()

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

        {/* Destinataires : une ligne par fiche, cochée d'office (sauf dossier
            arrêté). Colonnes de largeur fixe : case · nom · e-mail ou mobile ·
            langue · état — les lignes restent alignées. */}
        {(() => {
          const q = chercheDest.trim().toLowerCase()
          const montres = q ? liste.filter((c) => [c.name, c.email, c.phone].some((v) => (v ?? '').toLowerCase().includes(q))) : liste
          const contact = (c: Candidate) => (canal === 'email' ? (c.email ?? '') : (c.phone ?? '')).trim()
          const tous = (on: boolean) => setCoches((xs) => { const n = new Set(xs); for (const c of montres) { if (on) n.add(cleDest(c)); else n.delete(cleDest(c)) } return n })
          const col: React.CSSProperties = { flex: '0 0 auto', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }
          const pastille = (t: string, fond: string, fg: string): React.ReactNode => (
            <span style={{ ...col, width: 92, textAlign: 'center', fontSize: '10.5px', fontWeight: 700, background: fond, color: fg, borderRadius: 999, padding: '2px 0' }}>{t}</span>
          )
          const lien: React.CSSProperties = { border: 'none', background: 'none', padding: 0, color: ACCENT, fontWeight: 600, fontSize: '12px', cursor: 'pointer', fontFamily: 'inherit' }
          return (
            <div style={{ border: '1px solid rgba(35,34,32,.12)', borderRadius: 12, marginTop: 12, overflow: 'hidden' }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', padding: '9px 12px', background: '#F9F8F5', borderBottom: '1px solid rgba(35,34,32,.08)' }}>
                <span style={{ fontSize: '12.5px', fontWeight: 700 }}>Destinataires</span>
                <span style={{ fontSize: '12px', color: '#8A847C' }}><b style={{ color: '#232220' }}>{vises.length}</b> coché{vises.length > 1 ? 's' : ''} sur {destinataires.length}</span>
                <span style={{ marginLeft: 'auto', display: 'inline-flex', gap: 12 }}>
                  <button type="button" style={lien} onClick={() => tous(true)}>Tout cocher</button>
                  <button type="button" style={lien} onClick={() => tous(false)}>Tout décocher</button>
                </span>
              </div>
              {liste.length > 8 && (
                <div style={{ padding: '8px 12px 0' }}>
                  <input value={chercheDest} onChange={(e) => setChercheDest(e.target.value)} placeholder="🔍 Chercher un nom, une adresse, un numéro…"
                    style={{ width: '100%', boxSizing: 'border-box', border: '1px solid rgba(35,34,32,.14)', borderRadius: 8, padding: '7px 10px', fontSize: '12.5px', fontFamily: 'inherit' }} />
                </div>
              )}
              <div style={{ maxHeight: 232, overflowY: 'auto', padding: '4px 0' }}>
                {montres.map((c) => {
                  const on = coches.has(cleDest(c))
                  const joignable = !!contact(c)
                  return (
                    <label key={cleDest(c)} style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '6px 12px', cursor: 'pointer', opacity: on ? 1 : 0.55 }}>
                      <input type="checkbox" checked={on} onChange={() => basculer(c)} style={{ flex: '0 0 auto', width: 16, height: 16, margin: 0, accentColor: ACCENT }} />
                      <span style={{ flex: '1 1 0', minWidth: 0, fontSize: '13px', fontWeight: 600, color: '#232220', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{c.name}</span>
                      <span title={contact(c) || undefined} style={{ ...col, width: 200, fontSize: '12px', color: joignable ? '#5C5950' : '#B8B2A8' }}>{contact(c) || (canal === 'email' ? 'pas d’adresse e-mail' : 'pas de mobile')}</span>
                      <span style={{ ...col, width: 26, fontSize: '10.5px', fontWeight: 700, color: '#2E5E8C' }}>{c.lang && c.lang !== 'fr' ? c.lang.toUpperCase() : ''}</span>
                      {c.closed ? pastille('arrêté', '#F1ECE4', '#8A847C')
                        : !joignable ? pastille(canal === 'email' ? 'sans e-mail' : 'sans mobile', '#FBF6EC', '#8A6215')
                        : <span style={{ ...col, width: 92 }} />}
                    </label>
                  )
                })}
                {montres.length === 0 && <div style={{ padding: '10px 12px', fontSize: '12px', color: '#B8B2A8' }}>Personne ne correspond à « {chercheDest} ».</div>}
              </div>
              {liste.some((c) => c.closed) && (
                <div style={{ padding: '7px 12px', borderTop: '1px solid rgba(35,34,32,.07)', fontSize: '11px', color: '#B8B2A8' }}>Les dossiers arrêtés sont décochés d’office — cochez-les pour les inclure.</div>
              )}
            </div>
          )
        })()}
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
              ? [['prenom', 'Prénom du candidat'], ['nom', 'Nom complet'], ['email', 'Son adresse e-mail'], ['lieu', 'Emplacement visé, tel qu’il est sur sa fiche'], ['ville', 'Ville de l’emplacement (« Hannut »)'], ['formulaire', 'Lien vers le questionnaire choisi ci-dessous — propre à chaque destinataire']]
              : [['prenom', 'Prénom du candidat'], ['nom', 'Nom complet'], ['lieu', 'Emplacement visé, tel qu’il est sur sa fiche'], ['ville', 'Ville de l’emplacement (« Hannut »)']]
            ).map(([k, aide]) => (
              <button key={k} type="button" title={aide} onClick={() => inserer(`{${k}}`)}
                style={{ fontSize: '11px', background: '#F4EFE8', color: '#6b4420', border: '1px solid rgba(107,68,32,.15)', borderRadius: 6, padding: '3px 8px', cursor: 'pointer', fontFamily: 'ui-monospace,Menlo,monospace' }}>{`{${k}}`}</button>
            ))}
          </div>
        </div>

        {pieces && canal === 'sms' && (
          <div style={{ fontSize: '11.5px', color: '#8A6215', background: '#FBF6EC', border: '1px solid #EAD9B8', borderRadius: 10, padding: '8px 12px', marginTop: 12, lineHeight: 1.5 }}>
            Les fichiers ne partent pas par SMS — repassez sur l’onglet E-mail pour les joindre.
          </div>
        )}
        {pieces && canal === 'email' && (
          <>
            <label style={lbl}>Fichiers du projet <span style={{ color: ACCENT, fontWeight: 600 }}>· {piecesJointes.length} joint{piecesJointes.length > 1 ? 's' : ''}</span></label>
            <div style={{ border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '4px 10px' }}>
              {pieces.fichiers.map((f) => {
                const on = piecesChoisies.has(f.ref)
                const lock = verrouille(f)
                const etat = !lock ? { t: '✓ part à tous', bg: '#E7F2EA', fg: '#1A6629' }
                  : nSignes === 0 ? { t: '🔒 personne n’a signé', bg: '#FBEEEF', fg: '#9B2C2C' }
                  : { t: `🔒 aux ${nSignes} signé${nSignes > 1 ? 's' : ''}`, bg: '#FBF1DE', fg: '#8A5A12' }
                return (
                  <label key={f.ref} style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '7px 0', borderTop: '1px solid rgba(35,34,32,.06)', cursor: 'pointer', opacity: on ? 1 : 0.55 }}>
                    <input type="checkbox" checked={on} onChange={() => setPiecesChoisies((xs) => { const n = new Set(xs); if (n.has(f.ref)) n.delete(f.ref); else n.add(f.ref); return n })}
                      style={{ flex: '0 0 auto', width: 16, height: 16, margin: 0, accentColor: ACCENT }} />
                    <span style={{ flex: '1 1 0', minWidth: 0, fontSize: '12.5px', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }} title={f.nom}><b>{f.nom}</b> <span style={{ color: '#8A847C' }}>· {f.taille >= 1048576 ? `${(f.taille / 1048576).toFixed(1).replace('.', ',')} Mo` : `${Math.max(1, Math.round(f.taille / 1024))} Ko`}</span></span>
                    <a href={urlFichierProjet(pieces.opp, f.ref)} target="_blank" rel="noopener" onClick={(e) => e.stopPropagation()}
                      style={{ flex: '0 0 auto', fontSize: '11.5px', fontWeight: 700, color: ACCENT, textDecoration: 'none' }}>👁 Ouvrir</a>
                    <span style={{ flex: '0 0 auto', width: 150, textAlign: 'center', fontSize: '10.5px', fontWeight: 700, background: etat.bg, color: etat.fg, borderRadius: 5, padding: '3px 0' }}>{etat.t}</span>
                  </label>
                )
              })}
            </div>
            {piecesJointes.some(verrouille) && (
              <div style={{ fontSize: '11.5px', color: '#5C5950', marginTop: 6, lineHeight: 1.5 }}>
                🔒 Un plan (ou un fichier « après signature ») ne part qu’aux candidats dont l’étape « Signature » est validée ; les autres reçoivent le message sans lui.
              </div>
            )}
            {tropLourd && (
              <div style={{ fontSize: '11.5px', color: '#9B2C2C', background: '#FBEEEF', border: '1px solid rgba(155,44,44,.25)', borderRadius: 10, padding: '8px 12px', marginTop: 8, lineHeight: 1.5 }}>
                <b>{(poidsPj / 1048576).toFixed(1).replace('.', ',')} Mo de pièces jointes</b> : la limite d’un e-mail est de 18 Mo. Décochez un fichier lourd et rendez-le plutôt visible dans l’espace candidat (« Visible par » dans Fichiers).
              </div>
            )}
          </>
        )}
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
                  srcDoc={applyMailLayout(settings?.mailLayout, textToEmailHtml(corps.replace(/\{prenom\}/g, 'Marie').replace(/\{nom\}/g, 'Marie Dupont').replace(/\{lieu\}/g, titre).replace(/\{ville\}/g, titre.split(/\s+[—–-]\s+/)[0])))}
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
