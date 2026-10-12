/**
 * Écrire un SMS à UN candidat — un seul composeur, deux entrées : la fenêtre
 * « ✉️ Écrire » (choix « 💬 Envoyer un SMS ») et la réponse sous les bulles du
 * Fil de la fiche (réponses SMS, maquette validée par le client, oct. 2026).
 *
 * Modèles « intelligents » (client : « une drop list de templates qui
 * s'enregistre quand on en fait un nouveau ») : la liste des modèles SMS
 * (`crm_msg_templates`, canal sms — les mêmes que la diffusion groupée), le
 * dernier servi en tête ; choisir un modèle le remplit pour CE candidat
 * ({prenom}, {nom}, {ville}, {lieu}). Un texte nouveau s'enregistre en
 * partant, rendu générique (son prénom redevient {prenom}…) et nommé de ses
 * premiers mots ; un texte identique à un modèle ne crée pas de doublon.
 */
import { useEffect, useMemo, useState } from 'react'
import { sendSms, listMsgTemplates, saveMsgTemplate, deleteMsgTemplate, utiliserMsgTemplate, marquerSmsLu, type MsgTemplate } from './api'
import { BandeauLangue } from './langue'
import { coutSms } from './EcrireGroupe'
import type { Candidate } from './data'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"
const input: React.CSSProperties = {
  width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '13.5px', color: '#232220',
  background: '#fff', border: '1px solid rgba(35,34,32,.16)', borderRadius: 10, padding: '10px 12px',
}
const lbl: React.CSSProperties = { display: 'block', fontSize: '10.5px', letterSpacing: '.06em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 700, marginBottom: 5 }

const echapRe = (x: string) => x.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')
/** « Hannut — Place Henri Hallet » → « Hannut » (variable {ville}, même règle que `lieu_ville` côté serveur). */
const villeDe = (lieu: string) => { const v = lieu.split(/\s+[—–-]\s+/)[0].trim(); return v.toLowerCase() === 'en attente' ? '' : v }
/** Les valeurs du candidat redeviennent des variables : le modèle enregistré sert à tous. */
export function generaliser(t: string, c: Candidate): string {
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
export function remplir(t: string, c: Candidate): string {
  const nom = c.name.trim()
  return t.replace(/\{prenom\}/g, nom.split(/\s+/)[0] ?? '').replace(/\{nom\}/g, nom).replace(/\{lieu\}/g, (c.zone ?? '').trim()).replace(/\{ville\}/g, villeDe((c.zone ?? '').trim()))
}
const memeTexte = (a: string, b: string) => a.replace(/\s+/g, ' ').trim() === b.replace(/\s+/g, ' ').trim()
/** Le nom d'un nouveau modèle : ses premiers mots, sur une ligne. */
const nomAuto = (t: string) => { const l = t.replace(/\s+/g, ' ').trim(); return l.length > 46 ? l.slice(0, 44).trimEnd() + '…' : l }

export function ComposeurSms({ cand, onFlash, onSent, retour, onAnnuler, compact = false }: {
  cand: Candidate
  onFlash: (ok: boolean, msg: string) => void
  /** Le SMS est parti (par le nom) — ses réponses non lues sont alors lues. */
  onSent: (candidat: string) => void
  /** Bouton « ‹ Retour » à gauche de l'envoi (fenêtre Écrire). */
  retour?: () => void
  /** Bouton « Annuler » (réponse dans le Fil). */
  onAnnuler?: () => void
  /** Version resserrée : la réponse sous les bulles du Fil. */
  compact?: boolean
}) {
  const [modeles, setModeles] = useState<MsgTemplate[]>([])
  const [modeleId, setModeleId] = useState(0)
  const [sms, setSms] = useState('')
  const [garder, setGarder] = useState(true)
  const [nomModele, setNomModele] = useState('')
  const [busy, setBusy] = useState(false)
  useEffect(() => { void listMsgTemplates().then(setModeles) }, [])
  const modelesSms = useMemo(() => modeles.filter((m) => m.canal === 'sms'), [modeles])

  const choisirModele = (id: number) => {
    setModeleId(id)
    const m = modelesSms.find((x) => x.id === id)
    setSms(m ? remplir(m.body, cand) : '')
  }
  // Le texte tel qu'il serait enregistré, et le modèle qu'il reprend déjà.
  const generique = generaliser(sms, cand)
  const dejaModele = modelesSms.find((m) => memeTexte(m.body, generique))
  const nouveau = !!sms.trim() && !dejaModele
  const cout = coutSms(sms)
  const tel = (cand.phone ?? '').trim()

  const envoyer = async () => {
    if (busy || !sms.trim()) return
    if (!tel) { onFlash(false, `Renseignez le mobile de ${cand.name} dans sa fiche.`); return }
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
    // Répondre, c'est avoir lu : il quitte « À traiter ».
    void marquerSmsLu(cand.name)
    setBusy(false)
    onFlash(true, `SMS envoyé à ${cand.name} (${r.to ?? tel}).${note}`)
    setSms(''); setModeleId(0); setNomModele('')
    onSent(cand.name)
  }
  const retirerModele = async () => {
    const m = modelesSms.find((x) => x.id === modeleId)
    if (!m || !window.confirm(`Retirer le modèle « ${m.name} » de la liste ? (Pour toute l'équipe.)`)) return
    if (await deleteMsgTemplate(m.id)) { setModeles((l) => l.filter((x) => x.id !== m.id)); setModeleId(0) }
  }
  const pret = !busy && !!sms.trim() && !!tel

  return (
    <div style={{ fontFamily: FONT }}>
      {!compact && <div style={{ fontSize: '12px', color: '#8A847C', marginBottom: 12 }}>À : <b style={{ color: '#232220' }}>{tel || '—'}</b></div>}
      <BandeauLangue lang={cand.lang} nom={cand.name} genre="sms" textes={[sms]} onTraduit={([a]) => setSms(a)} />
      <div style={{ marginBottom: compact ? 8 : 12 }}>
        {!compact && <label style={lbl}>Modèle</label>}
        <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
          <select value={modeleId} onChange={(e) => choisirModele(Number(e.target.value))} aria-label="Modèle de SMS"
            style={{ ...input, flex: 1, minWidth: 0, appearance: 'auto', cursor: 'pointer', ...(compact ? { padding: '7px 10px', fontSize: '12.5px' } : {}) }}>
            <option value={0}>{compact ? 'Modèle ▾ — ou écrivez' : '✍ Nouveau message'}</option>
            {modelesSms.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
          </select>
          {modeleId > 0 && (
            <button type="button" onClick={() => void retirerModele()} title="Retirer ce modèle de la liste"
              style={{ flex: '0 0 auto', border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#8A847C', borderRadius: 10, width: compact ? 34 : 40, height: compact ? 34 : 40, cursor: 'pointer', fontFamily: FONT }}>🗑</button>
          )}
        </div>
        {!compact && modelesSms.length === 0 && <div style={{ fontSize: '11.5px', color: '#B8B2A8', marginTop: 5 }}>Aucun modèle encore : le premier SMS que vous écrivez ici en deviendra un.</div>}
      </div>
      <div style={{ marginBottom: 6 }}>
        {!compact && <label style={lbl}>Message</label>}
        <textarea autoFocus rows={compact ? 2 : 5} value={sms} onChange={(e) => setSms(e.target.value)}
          onKeyDown={(e) => { if (compact && e.key === 'Enter' && (e.metaKey || e.ctrlKey)) { e.preventDefault(); void envoyer() } }}
          placeholder={compact ? `Votre réponse à ${cand.name.split(' ')[0]}…` : `Bonjour ${cand.name.split(' ')[0]}, …`}
          style={{ ...input, lineHeight: 1.55, resize: 'vertical', ...(compact ? { padding: '8px 10px', fontSize: '13px' } : {}) }} />
      </div>
      <div style={{ display: 'flex', justifyContent: 'space-between', gap: 10, flexWrap: 'wrap', fontSize: '11.5px', color: cout.parts > 1 ? '#8A6215' : '#8A847C', marginBottom: compact ? 8 : 12 }}>
        <span>{sms.length} caractère{sms.length > 1 ? 's' : ''} · {cout.parts} SMS{cout.unicode ? ` (accents : ${cout.limite} caractères par SMS)` : ''}</span>
        {!compact && <span style={{ color: '#B8B2A8' }}>Variables d'un modèle : {'{prenom}'} {'{nom}'} {'{ville}'} {'{lieu}'}</span>}
      </div>
      {nouveau && (
        <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap', background: '#F4F0EA', borderRadius: 10, padding: compact ? '6px 9px' : '9px 11px', marginBottom: compact ? 8 : 14, fontSize: '12.5px' }}>
          <label style={{ display: 'inline-flex', alignItems: 'center', gap: 7, cursor: 'pointer', flex: '0 0 auto' }}>
            <input type="checkbox" checked={garder} onChange={(e) => setGarder(e.target.checked)} style={{ accentColor: ACCENT }} />
            Ajouter à mes modèles
          </label>
          {garder && <input value={nomModele} onChange={(e) => setNomModele(e.target.value)} placeholder={nomAuto(generique)} aria-label="Nom du modèle"
            style={{ ...input, flex: '1 1 200px', padding: '6px 10px', fontSize: '12.5px' }} />}
          {garder && !compact && generique !== sms.trim() && <span style={{ flexBasis: '100%', fontSize: '11.5px', color: '#8A847C' }}>Enregistré pour tous : « {generique.length > 90 ? generique.slice(0, 88) + '…' : generique} »</span>}
        </div>
      )}
      <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap', justifyContent: compact ? 'flex-end' : undefined }}>
        {retour && <button type="button" onClick={retour} style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '11px 18px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }}>‹ Retour</button>}
        {onAnnuler && <button type="button" onClick={onAnnuler} style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '7px 14px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }}>Annuler</button>}
        <button className="crm-cta" onClick={() => void envoyer()} disabled={!pret}
          style={{ flex: compact ? '0 0 auto' : 1, border: 'none', background: pret ? ACCENT : '#C7C1B6', color: '#fff', borderRadius: 999, padding: compact ? '7px 16px' : '12px 18px', fontSize: compact ? '12.5px' : '13.5px', fontWeight: 600, cursor: pret ? 'pointer' : 'default', fontFamily: FONT }}>
          {busy ? 'Envoi…' : `${compact ? 'Envoyer' : 'Envoyer le SMS'}${cout.parts > 1 ? ` (${cout.parts} SMS)` : ''}`}
        </button>
      </div>
    </div>
  )
}
