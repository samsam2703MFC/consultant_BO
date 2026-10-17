import { useEffect, useState } from 'react'
import { createPortal } from 'react-dom'
import { apercuAccuse, urlPiece, type ApercuAccuse as Apercu } from './api'

/**
 * « 👁 Voir l'e-mail automatique » (Paramètres → Étapes du parcours →
 * Dossier reçu → 2. Envois). Client, oct. 2026 : « avant l'envoi, donner la
 * possibilité de visualiser le mail et les annexes ».
 *
 * L'accusé d'une nouvelle demande (page franchise, Facebook / Instagram) part
 * tout seul : personne ne le relit avant qu'il parte. Cette fenêtre montre
 * EXACTEMENT ce que reçoit le candidat — composé par l'API de la page
 * franchise, celle qui l'envoie (fl_accuse_composer), sur un candidat
 * d'exemple — dans chacune des trois langues, annexes comprises et
 * ouvrables. Rien n'est envoyé ni écrit.
 */
const ACCENT = '#8D1D2C'
const MUT = '#8A847C'
const LANGUES = [['fr', 'Français'], ['nl', 'Néerlandais'], ['en', 'Anglais']] as const
type Lg = typeof LANGUES[number][0]

const ko = (n: number) => n >= 1024 * 1024 ? (n / 1024 / 1024).toFixed(1).replace('.', ',') + ' Mo' : Math.max(1, Math.round(n / 1024)) + ' Ko'

export default function ApercuAccuse({ onClose }: { onClose: () => void }) {
  const [lang, setLang] = useState<Lg>('fr')
  const [vues, setVues] = useState<Partial<Record<Lg, Apercu>>>({})
  const [rendu, setRendu] = useState(true)
  const d = vues[lang]

  useEffect(() => {
    if (vues[lang]) return
    let vivant = true
    apercuAccuse(lang).then((r) => { if (vivant) setVues((v) => ({ ...v, [lang]: r })) })
    return () => { vivant = false }
  }, [lang, vues])

  // Échap ferme CETTE fenêtre seulement, pas l'étape ouverte dessous.
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); onClose() } }
    window.addEventListener('keydown', onKey, true)
    return () => window.removeEventListener('keydown', onKey, true)
  }, [onClose])

  const nomLangue = LANGUES.find(([k]) => k === lang)?.[1].toLowerCase() ?? ''
  const alerte = (txt: React.ReactNode, rouge = false) => (
    <div style={{ fontSize: '12.5px', lineHeight: 1.5, borderRadius: 10, padding: '9px 12px', marginBottom: 10,
      color: rouge ? '#9B2C2C' : '#8A5A12', background: rouge ? '#FBEEEF' : '#FBF1DE', border: '1px solid ' + (rouge ? 'rgba(155,44,44,.22)' : 'rgba(158,113,35,.25)') }}>{txt}</div>
  )

  return createPortal(
    <div style={{ position: 'fixed', inset: 0, zIndex: 270, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16, fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: '#232220', WebkitFontSmoothing: 'antialiased' }}>
      <div onClick={onClose} style={{ position: 'absolute', inset: 0, background: 'rgba(35,34,32,.5)', backdropFilter: 'blur(3px)' }} />
      <div style={{ position: 'relative', width: 'min(720px, 96vw)', maxHeight: '92vh', overflowY: 'auto', background: '#FCFBF8', borderRadius: 16, padding: '20px 22px 18px', boxShadow: '0 24px 60px rgba(28,59,46,.28)' }}>
        <button onClick={onClose} aria-label="Fermer" style={{ position: 'absolute', top: 12, right: 14, width: 32, height: 32, borderRadius: '50%', border: 'none', background: 'transparent', color: MUT, fontSize: 22, lineHeight: 1, cursor: 'pointer' }}>×</button>
        <div style={{ fontSize: '10.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: MUT, fontWeight: 600, marginBottom: 4 }}>Aperçu · e-mail automatique « Dossier reçu »</div>
        <div style={{ fontSize: '18px', fontWeight: 600, marginBottom: 4 }}>Ce que reçoit un nouveau candidat</div>
        <div style={{ fontSize: '12px', color: MUT, lineHeight: 1.5, marginBottom: 12 }}>
          Il part tout seul à chaque nouvelle demande (page franchise, Facebook / Instagram), dans la langue du candidat.
          Exemple : <b style={{ color: '#5C5950' }}>{d?.exemple?.nom ?? 'Marie Dupont'}</b> — rien n'est envoyé. C'est le modèle <b style={{ color: '#5C5950' }}>enregistré</b> : une modification de l'instant met quelques secondes à s'y voir.
        </div>

        {/* La langue du candidat : chacune se relit à part. */}
        <div style={{ display: 'flex', gap: 6, marginBottom: 12, flexWrap: 'wrap' }}>
          {LANGUES.map(([k, nom]) => (
            <button key={k} onClick={() => setLang(k)} aria-pressed={lang === k}
              style={{ width: 150, flex: '0 0 auto', border: '1px solid ' + (lang === k ? ACCENT : 'rgba(35,34,32,.16)'), background: lang === k ? ACCENT : '#fff', color: lang === k ? '#fff' : '#5C5950', borderRadius: 8, padding: '7px 10px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
              {k.toUpperCase()} · {nom}
            </button>
          ))}
        </div>

        {!d && <div style={{ fontSize: '13px', color: MUT, padding: '24px 0' }}>Composition de l'e-mail…</div>}
        {d && !d.ok && alerte(<>L'aperçu n'a pas pu être composé : {d.error || 'erreur inconnue'}.</>, true)}
        {d?.ok && (
          <>
            {d.etape === false && alerte(<>L'étape 1 n'a <b>pas de modèle d'e-mail</b> : c'est l'ancien accusé générique qui part, sans annexe.</>)}
            {d.traduit === false && alerte(<>Traduction en {nomLangue} incomplète : l'objet ou le texte partirait <b>en français</b>. Ajoutez-la juste en dessous du modèle, « 🌐 Traductions ».</>, true)}
            {d.smtp === false && alerte(<>L'e-mail n'est pas connecté (Paramètres → Intégrations → E-mail) : <b>rien ne part</b> tant qu'il ne l'est pas.</>, true)}
            {(d.manque ?? []).length > 0 && alerte(<>Ne partirai{(d.manque ?? []).length > 1 ? 'en' : ''}t pas : {(d.manque ?? []).join(', ')}.</>, true)}

            <div style={{ border: '1px solid rgba(35,34,32,.12)', borderRadius: 12, overflow: 'hidden', background: '#fff' }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '10px 14px', borderBottom: '1px solid rgba(35,34,32,.1)', background: '#FBF9F5' }}>
                <span style={{ fontSize: '11px', color: MUT, flex: '0 0 auto' }}>Objet</span>
                <span style={{ fontSize: '13.5px', fontWeight: 700, flex: 1, minWidth: 0 }}>{d.subject || <span style={{ color: '#B8B2A8' }}>(sans objet)</span>}</span>
                <span style={{ display: 'inline-flex', flex: '0 0 auto', border: '1px solid rgba(35,34,32,.14)', borderRadius: 999, overflow: 'hidden' }}>
                  {([[true, 'Rendu'], [false, 'Texte']] as const).map(([v, l]) => (
                    <button key={l} onClick={() => setRendu(v)} disabled={v && !d.html}
                      style={{ border: 'none', background: rendu === v ? ACCENT : '#fff', color: rendu === v ? '#fff' : '#5C5950', padding: '4px 11px', fontSize: '11.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>{l}</button>
                  ))}
                </span>
              </div>
              {rendu && d.html
                ? <iframe title="aperçu-accusé" srcDoc={d.html} sandbox="" style={{ width: '100%', height: '48vh', border: 'none', display: 'block', background: '#fff' }} />
                : <pre style={{ margin: 0, padding: '14px 16px', whiteSpace: 'pre-wrap', fontFamily: 'inherit', fontSize: '13px', lineHeight: 1.6, maxHeight: '48vh', overflowY: 'auto' }}>{d.text}</pre>}
            </div>
            <div style={{ fontSize: '11.5px', color: MUT, marginTop: 6 }}>Le lien du questionnaire est un exemple : le vrai, personnel, est créé pour chaque candidat à l'envoi.</div>

            {/* Les pièces qui partent, chacune ouvrable : c'est la question
                qu'on se pose avant qu'un e-mail parte tout seul. */}
            <div style={{ marginTop: 12, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '11px 14px' }}>
              <div style={{ fontSize: '10.5px', letterSpacing: '.14em', textTransform: 'uppercase', color: MUT, fontWeight: 600, marginBottom: 8 }}>
                Pièces jointes ({(d.annexes ?? []).length})
              </div>
              {(d.annexes ?? []).length === 0 && (
                <div style={{ fontSize: '12.5px', color: '#5C5950', lineHeight: 1.5 }}>Aucune annexe. Elles se déposent dans l'onglet <b>Attendus</b> de cette étape (« Annexes PDF de l'étape »).</div>
              )}
              <div style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
                {(d.annexes ?? []).map((a, i) => (
                  <div key={a.key || i} style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
                    {a.key
                      ? <a href={urlPiece(a.key)} target="_blank" rel="noreferrer"
                          style={{ width: 82, flex: '0 0 auto', boxSizing: 'border-box', textAlign: 'center', textDecoration: 'none', border: '1px solid rgba(141,29,44,.3)', color: ACCENT, background: '#fff', borderRadius: 6, padding: '3px 0', fontSize: '11.5px', fontWeight: 700 }}>👁 Ouvrir</a>
                      : <span style={{ width: 82, flex: '0 0 auto' }} />}
                    <span style={{ fontSize: '12.5px', fontWeight: 600, wordBreak: 'break-word' }}>📄 {a.name}</span>
                    <span style={{ fontSize: '11px', color: MUT }}>{ko(a.size)}</span>
                    {a.repli
                      ? <span style={{ fontSize: '11px', fontWeight: 600, color: '#B4690E' }}>version française — pas de version en {nomLangue}</span>
                      : a.lang ? <span style={{ fontSize: '10.5px', fontWeight: 700, color: '#1A6629', background: '#E7F2EA', borderRadius: 999, padding: '2px 8px' }}>version {a.lang.toUpperCase()}</span> : null}
                  </div>
                ))}
              </div>
            </div>
          </>
        )}
        <div style={{ display: 'flex', justifyContent: 'flex-end', marginTop: 16 }}>
          <button onClick={onClose} style={{ border: '1px solid rgba(35,34,32,.16)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '9px 20px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>Fermer</button>
        </div>
      </div>
    </div>,
    document.body
  )
}
