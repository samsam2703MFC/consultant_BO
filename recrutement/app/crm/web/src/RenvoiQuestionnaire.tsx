/**
 * Fiche → Questionnaires → « ↻ Renvoyer » (client, oct. 2026 : « rajouter pour
 * les questionnaires : renvoyer au candidat, e-mail + SMS »). Un questionnaire
 * encore en attente repart au candidat avec SON lien nominatif (#q=, le même que
 * l'e-mail d'étape), par e-mail et/ou par SMS, dans sa langue — textes FIXES
 * relus (`quest.*`, langue.tsx), modifiables avant l'envoi. L'e-mail passe par
 * POST /messages (fil, étiquettes « Questionnaire, Renvoi »), le SMS par POST /sms
 * (fil, copie de supervision, accusé de réception). Fenêtre au-dessus de la
 * fiche (z-index 255), Échap la ferme seule.
 */
import { useEffect, useState } from 'react'
import { formPublicLink, sendMessage, sendSms } from './api'
import { fixe, langOf, nomLangue, traduire } from './langue'
import { coutSms } from './EcrireGroupe'
import { e164, smsMobile } from './PremierMailGroupe'

const ACCENT = '#8D1D2C'
const MUT = '#86868B'
const AMBRE = '#8A5A12'

export default function RenvoiQuestionnaire({ cand, formId, nom, smsPret, mailPret, onClose, onFlash, onFait }: {
  cand: { name: string; email?: string | null; phone?: string | null; lang?: string | null }
  formId: number; nom: string; smsPret: boolean; mailPret: boolean
  onClose: () => void; onFlash: (ok: boolean, m: string) => void; onFait: () => void
}) {
  const lang = langOf(cand.lang)
  const email = (cand.email ?? '').trim()
  const tel = (cand.phone ?? '').trim()
  const prenom = cand.name.trim().split(/\s+/)[0] ?? ''
  const raisonMail = !email ? `Aucune adresse e-mail sur la fiche — le lien du questionnaire en dépend.` : !mailPret ? 'L’e-mail n’est pas connecté (Paramètres → Intégrations).' : ''
  const raisonSms = !email ? 'Le lien du questionnaire dépend de l’adresse e-mail de la fiche.' : !tel ? 'Aucun numéro sur la fiche.'
    : !smsMobile(e164(tel)) ? 'Numéro fixe : un SMS ne peut pas y arriver.' : !smsPret ? 'Le SMS n’est pas connecté (Paramètres → Intégrations).' : ''
  const [parMail, setParMail] = useState(!raisonMail)
  const [parSms, setParSms] = useState(!raisonSms)
  const [lien, setLien] = useState('')
  const [objet, setObjet] = useState('')
  const [corps, setCorps] = useState('')
  const [sms, setSms] = useState('')
  const [nomTrad, setNomTrad] = useState<string | null>(lang === 'fr' ? nom : null)
  const [busy, setBusy] = useState(false)
  const [pret, setPret] = useState(false)

  useEffect(() => {
    const k = (e: KeyboardEvent) => {
      if (e.key !== 'Escape') return
      const t = e.target as HTMLElement | null
      e.stopPropagation()
      if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA')) { t.blur(); return }
      onClose()
    }
    window.addEventListener('keydown', k, true)
    return () => window.removeEventListener('keydown', k, true)
  }, [onClose])

  // Le lien nominatif du questionnaire, puis les textes dans la langue du candidat.
  useEffect(() => {
    let vivant = true
    void (async () => {
      const l = email ? await formPublicLink(formId, email, cand.name) : ''
      // Le nom du questionnaire n'est cité que traduit (sinon la phrase sans son nom) : pas de français en silence.
      let nt: string | null = lang === 'fr' ? nom : null
      if (lang !== 'fr') { const r = await traduire([nom], lang); if (r.ok && r.textes[0]?.trim()) nt = r.textes[0] }
      if (!vivant) return
      setLien(l); setNomTrad(nt)
      const v = { prenom, lien: l || '{lien}', questionnaire: nt ?? '' }
      setObjet(fixe('quest.objet', lang, v))
      setCorps(fixe(nt ? 'quest.corps' : 'quest.corps.court', lang, v))
      setSms(fixe('quest.sms', lang, v))
      setPret(true)
    })()
    return () => { vivant = false }
  }, [formId])   // eslint-disable-line react-hooks/exhaustive-deps

  const cout = coutSms(sms)
  const lienManque = (t: string) => !!lien && !t.includes(lien)
  const envoyer = async () => {
    if (!lien) { onFlash(false, 'Lien du questionnaire non créé — réessayez.'); return }
    setBusy(true)
    const bilan: string[] = []
    let ok = true
    if (parMail && !raisonMail) {
      const r = await sendMessage({ prospect: cand.name, direction: 'sortant', channel: 'email', to: email, subject: objet.trim(), body: corps, tags: ['Questionnaire', 'Renvoi'], lang })
      if (r.ok && r.status === 'envoye') bilan.push('e-mail parti')
      else { ok = false; bilan.push(r.ok ? `e-mail en ${r.status ?? 'brouillon'}` : `e-mail non parti (${r.error || 'erreur'})`) }
    }
    if (parSms && !raisonSms) {
      const r = await sendSms(cand.name, sms.trim(), 'sms', ['Questionnaire', 'Renvoi'])
      if (r.ok) bilan.push('SMS parti')
      else { ok = false; bilan.push(`SMS non parti (${r.error || 'erreur'})`) }
    }
    setBusy(false)
    onFlash(ok, `« ${nom} » renvoyé à ${cand.name} — ${bilan.join(' · ')}.`)
    onFait()
    if (ok) onClose()
  }

  const champ: React.CSSProperties = { width: '100%', boxSizing: 'border-box', border: '1px solid rgba(60,60,67,.14)', borderRadius: 10, padding: '9px 12px', fontSize: 13.5, fontFamily: 'inherit', color: '#1D1D1F', background: '#fff' }
  const titre: React.CSSProperties = { display: 'flex', alignItems: 'center', gap: 8, fontSize: 13.5, fontWeight: 600, cursor: 'pointer' }
  const rien = (!parMail || !!raisonMail) && (!parSms || !!raisonSms)
  return (
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex: 255, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16 }}>
      <div onClick={onClose} style={{ position: 'fixed', inset: 0, background: 'rgba(0,0,0,.42)' }} />
      <div className="crm-modal-card" style={{ position: 'relative', width: 'min(600px, 96vw)', maxHeight: '92vh', overflowY: 'auto', background: '#fff', borderRadius: 16, padding: 20, boxShadow: '0 30px 60px -20px rgba(0,0,0,.4)' }}>
        <div style={{ display: 'flex', alignItems: 'flex-start', gap: 8, marginBottom: 14 }}>
          <div style={{ flex: 1, minWidth: 0 }}>
            <div style={{ fontSize: 17, fontWeight: 600 }}>Renvoyer « {nom} »</div>
            <div style={{ fontSize: 12.5, color: MUT, marginTop: 2 }}>{cand.name}{lang !== 'fr' ? ` · lit le ${nomLangue(lang)}` : ''}</div>
          </div>
          <button type="button" onClick={onClose} aria-label="Fermer" style={{ width: 30, height: 30, border: 'none', borderRadius: 8, background: '#F2F2F7', cursor: 'pointer' }}>✕</button>
        </div>
        {!pret && <div style={{ fontSize: 13, color: MUT, padding: '12px 0' }}>Préparation du lien…</div>}
        {pret && (
          <>
            {!lien && email && <div style={{ fontSize: 12.5, color: '#9B2C2C', marginBottom: 10 }}>⚠ Le lien du questionnaire n'a pas pu être créé.</div>}
            {lang !== 'fr' && !nomTrad && <div style={{ fontSize: 12.5, color: AMBRE, marginBottom: 10 }} title="Le nom du questionnaire n'a pas de traduction : le message ne le cite pas">⚠ Nom du questionnaire non traduit en {nomLangue(lang)} : le message dit « notre questionnaire ».</div>}

            <label style={{ ...titre, opacity: raisonMail ? .5 : 1, cursor: raisonMail ? 'not-allowed' : 'pointer' }} title={raisonMail || undefined}>
              <input type="checkbox" checked={parMail && !raisonMail} disabled={!!raisonMail} onChange={(e) => setParMail(e.target.checked)} style={{ width: 16, height: 16, accentColor: ACCENT }} />
              ✉ Par e-mail <span style={{ fontWeight: 400, color: MUT, fontSize: 12.5 }}>{email || '—'}</span>
            </label>
            {raisonMail && <div style={{ fontSize: 12, color: AMBRE, margin: '4px 0 0 24px' }}>{raisonMail}</div>}
            {parMail && !raisonMail && (
              <div style={{ display: 'flex', flexDirection: 'column', gap: 6, margin: '8px 0 0 24px' }}>
                <input style={champ} value={objet} onChange={(e) => setObjet(e.target.value)} aria-label="Objet" />
                <textarea style={{ ...champ, resize: 'vertical', lineHeight: 1.5 }} rows={8} value={corps} onChange={(e) => setCorps(e.target.value)} aria-label="Message" />
                {lienManque(corps) && <div style={{ fontSize: 12, color: '#9B2C2C' }}>⚠ Le lien du questionnaire n'est plus dans le message.</div>}
              </div>
            )}

            <div style={{ height: 14 }} />
            <label style={{ ...titre, opacity: raisonSms ? .5 : 1, cursor: raisonSms ? 'not-allowed' : 'pointer' }} title={raisonSms || undefined}>
              <input type="checkbox" checked={parSms && !raisonSms} disabled={!!raisonSms} onChange={(e) => setParSms(e.target.checked)} style={{ width: 16, height: 16, accentColor: ACCENT }} />
              💬 Par SMS <span style={{ fontWeight: 400, color: MUT, fontSize: 12.5 }}>{tel || '—'}</span>
            </label>
            {raisonSms && <div style={{ fontSize: 12, color: AMBRE, margin: '4px 0 0 24px' }}>{raisonSms}</div>}
            {parSms && !raisonSms && (
              <div style={{ display: 'flex', flexDirection: 'column', gap: 6, margin: '8px 0 0 24px' }}>
                <textarea style={{ ...champ, resize: 'vertical', lineHeight: 1.5 }} rows={4} value={sms} onChange={(e) => setSms(e.target.value)} aria-label="SMS" />
                <div style={{ display: 'flex', gap: 10, fontSize: 12, color: cout.parts > 2 ? AMBRE : MUT }}>
                  <span>{sms.length} caractères · {cout.parts} SMS{cout.unicode ? ' · accents hors GSM : 70 car. par SMS' : ''}</span>
                  <span style={{ flex: 1 }} />
                  <button type="button" onClick={() => setSms(fixe('quest.sms', lang, { prenom, lien, questionnaire: nomTrad ?? '' }))} style={{ border: 'none', background: 'none', color: ACCENT, cursor: 'pointer', fontFamily: 'inherit', fontSize: 12, padding: 0 }}>↺ Texte proposé</button>
                </div>
                {lienManque(sms) && <div style={{ fontSize: 12, color: '#9B2C2C' }}>⚠ Le lien du questionnaire n'est plus dans le SMS.</div>}
              </div>
            )}

            <div style={{ display: 'flex', gap: 8, marginTop: 18 }}>
              <button type="button" onClick={onClose} style={{ border: '0.5px solid transparent', background: '#F2F2F7', color: '#1D1D1F', borderRadius: 9, padding: '11px 16px', fontSize: 13.5, fontWeight: 500, cursor: 'pointer', fontFamily: 'inherit' }}>Annuler</button>
              <button type="button" disabled={busy || rien || !lien} onClick={() => void envoyer()}
                title={rien ? 'Cochez l’e-mail ou le SMS' : !lien ? 'Lien du questionnaire non créé' : undefined}
                style={{ flex: 1, border: 'none', background: ACCENT, color: '#fff', borderRadius: 9, padding: '11px 16px', fontSize: 13.5, fontWeight: 600, cursor: busy || rien || !lien ? 'not-allowed' : 'pointer', opacity: busy || rien || !lien ? .5 : 1, fontFamily: 'inherit' }}>
                {busy ? 'Envoi…' : `Renvoyer${parMail && !raisonMail && parSms && !raisonSms ? ' par e-mail + SMS' : parMail && !raisonMail ? ' par e-mail' : parSms && !raisonSms ? ' par SMS' : ''}`}
              </button>
            </div>
          </>
        )}
      </div>
    </div>
  )
}
