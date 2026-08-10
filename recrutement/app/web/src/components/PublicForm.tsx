/**
 * Questionnaire public — page à part, sans compte ni mot de passe.
 *
 * Rendue à la place de tout le reste quand l'URL porte #q=<jeton>. Le jeton est
 * nominatif : un formulaire, un candidat. Il n'ouvre que ce questionnaire,
 * jamais l'espace — contrairement à l'ancien lien d'étape, qui transportait le
 * vrai mot de passe du candidat dans l'URL.
 *
 * Le score et les pondérations ne descendent JAMAIS jusqu'ici : le candidat n'a
 * pas à savoir quelle réponse « rapporte » le plus.
 */
import { useEffect, useState } from 'react'
import { API_BASE } from '../lib/api'

const ACCENT = '#8D1D2C'
// L'espace candidat est servi sous un sous-chemin (/espace-candidat/). Un
// « /api » absolu viserait la racine du domaine, où il n'y a pas d'API : on
// reprend donc la base relative utilisée par tout le reste du portail.
const API = API_BASE

type Field = {
  id: number; label: string; ftype: string; options: string[]; required: boolean; help: string
}
type Def = { name: string; intro: string; fields: Field[]; firstName: string; done: boolean }

export default function PublicForm({ token }: { token: string }) {
  const [def, setDef] = useState<Def | null>(null)
  const [err, setErr] = useState('')
  const [answers, setAnswers] = useState<Record<number, string | string[]>>({})
  const [busy, setBusy] = useState(false)
  const [sent, setSent] = useState(false)
  const [missing, setMissing] = useState<number | null>(null)
  const [logoKo, setLogoKo] = useState(false)

  useEffect(() => {
    // Une réponse qui n'est pas du JSON signale presque toujours une adresse
    // d'API erronée (page 404 du serveur). On le dit avec son code : un
    // « connexion impossible » générique a coûté deux allers-retours à
    // diagnostiquer, alors que le serveur répondait parfaitement.
    fetch(`${API}/public/form?t=${encodeURIComponent(token)}`)
      .then(async (r) => {
        const d = await r.json().catch(() => null)
        if (d?.ok) { setDef(d as Def); return }
        if (d?.message) { setErr(d.message); return }
        setErr(d ? "Ce lien n'est plus valable." : `Le serveur n'a pas répondu comme prévu (erreur ${r.status}).`)
      })
      .catch(() => setErr('Connexion impossible. Réessayez dans un instant.'))
  }, [token])

  const set = (id: number, v: string | string[]) => { setAnswers((a) => ({ ...a, [id]: v })); setMissing(null) }
  const toggleMulti = (id: number, opt: string) => {
    const cur = Array.isArray(answers[id]) ? (answers[id] as string[]) : []
    set(id, cur.includes(opt) ? cur.filter((x) => x !== opt) : [...cur, opt])
  }

  const submit = async () => {
    if (!def || busy) return
    // Les champs obligatoires sont bloqués ici ET revérifiés par le serveur :
    // un formulaire se contourne toujours depuis le navigateur.
    const gap = def.fields.find((f) => {
      if (!f.required) return false
      const v = answers[f.id]
      return Array.isArray(v) ? v.length === 0 : !String(v ?? '').trim()
    })
    if (gap) {
      setMissing(gap.id)
      document.getElementById('q-' + gap.id)?.scrollIntoView({ block: 'center', behavior: 'smooth' })
      return
    }
    setBusy(true); setErr('')
    try {
      const r = await fetch(`${API}/public/form`, {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ t: token, answers }),
      })
      const d = await r.json().catch(() => null)
      if (d?.ok) setSent(true)
      else { setBusy(false); setErr(d?.message || `L'envoi a échoué (erreur ${r.status}). Réessayez.`) }
    } catch { setBusy(false); setErr('Connexion impossible. Réessayez dans un instant.') }
  }

  const shell = (inner: React.ReactNode) => (
    <div style={{ minHeight: '100vh', background: '#EDEAE4', fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: '#232220', WebkitFontSmoothing: 'antialiased', padding: '28px 16px 40px' }}>
      <div style={{ maxWidth: 700, margin: '0 auto', background: '#FCFBF8', borderRadius: 16, overflow: 'hidden', boxShadow: '0 8px 30px rgba(28,25,22,.12)' }}>
        <div style={{ background: '#232220', padding: '24px 30px' }}>
          {/* Le vrai logo de la marque. Si le fichier manque (déploiement
              partiel), on retombe sur le mot-clé composé : un bandeau vide
              donnerait au candidat une page qui ne ressemble à personne. */}
          {logoKo ? (
            <div style={{ color: '#fff' }}>
              <div style={{ fontSize: 15, letterSpacing: '.34em', fontWeight: 600 }}>L'ATELIER</div>
              <div style={{ fontSize: 8, letterSpacing: '.22em', color: '#B8B2A8', marginTop: 3 }}>SUCRÉ · SALÉ · À EMPORTER</div>
            </div>
          ) : (
            <img src="img/logo-white.png" alt="L'Atelier By" onError={() => setLogoKo(true)}
              style={{ height: 34, width: 'auto', display: 'block' }} />
          )}
        </div>
        <div style={{ padding: '26px 30px 30px' }}>{inner}</div>
      </div>
    </div>
  )

  if (err && !def) return shell(
    <>
      <h1 style={{ fontSize: 21, fontWeight: 400, margin: '0 0 6px' }}>Lien indisponible</h1>
      <p style={{ fontSize: 13.5, color: '#8A847C', lineHeight: 1.6, margin: 0 }}>{err}</p>
    </>
  )
  if (!def) return shell(<p style={{ fontSize: 13.5, color: '#B8B2A8' }}>Chargement…</p>)

  if (sent) return shell(
    <>
      <div style={{ fontSize: 34, marginBottom: 8 }}>✓</div>
      <h1 style={{ fontSize: 22, fontWeight: 400, margin: '0 0 6px' }}>Merci{def.firstName ? `, ${def.firstName}` : ''} !</h1>
      <p style={{ fontSize: 13.5, color: '#8A847C', lineHeight: 1.6, margin: 0 }}>
        Vos réponses nous sont bien parvenues. Nous revenons vers vous très vite pour la suite.
      </p>
    </>
  )

  const lbl: React.CSSProperties = { fontSize: 14, fontWeight: 600, marginBottom: 3 }
  const hint: React.CSSProperties = { fontSize: 11.5, color: '#8A847C', marginBottom: 10, lineHeight: 1.5 }
  const chip = (on: boolean): React.CSSProperties => ({
    border: '1px solid ' + (on ? ACCENT : 'rgba(35,34,32,.16)'), background: on ? '#F9EEF0' : '#fff',
    color: on ? ACCENT : '#3A3833', borderRadius: 999, padding: '9px 15px', fontSize: 13,
    fontWeight: on ? 600 : 400, cursor: 'pointer', fontFamily: 'inherit',
  })
  const box: React.CSSProperties = {
    width: '100%', boxSizing: 'border-box', border: '1px solid rgba(35,34,32,.16)', background: '#fff',
    borderRadius: 10, padding: '11px 13px', fontSize: 13.5, fontFamily: 'inherit', color: '#232220',
  }

  return shell(
    <>
      <h1 style={{ fontSize: 22, fontWeight: 400, letterSpacing: '-.01em', margin: '0 0 5px' }}>
        Bonjour{def.firstName ? ` ${def.firstName}` : ''} 👋
      </h1>
      <p style={{ fontSize: 13, color: '#8A847C', lineHeight: 1.6, margin: '0 0 22px' }}>
        {def.intro || "Quelques questions pour préparer notre échange. Vos réponses nous permettent de vous proposer l'emplacement et l'accompagnement qui vous correspondent."}
      </p>

      {def.fields.map((f) => {
        const v = answers[f.id]
        const bad = missing === f.id
        return (
          <div key={f.id} id={'q-' + f.id} style={{ marginBottom: 20, scrollMarginTop: 24 }}>
            <div style={lbl}>{f.label}{f.required && <span style={{ color: ACCENT }}> *</span>}</div>
            {f.help && <div style={hint}>{f.help}</div>}
            {f.ftype === 'choice' && (
              <div style={{ display: 'flex', gap: 9, flexWrap: 'wrap' }}>
                {f.options.map((o) => <button key={o} onClick={() => set(f.id, o)} style={chip(v === o)}>{o}</button>)}
              </div>
            )}
            {f.ftype === 'multi' && (
              <div style={{ display: 'flex', gap: 9, flexWrap: 'wrap' }}>
                {f.options.map((o) => <button key={o} onClick={() => toggleMulti(f.id, o)} style={chip(Array.isArray(v) && v.includes(o))}>{o}</button>)}
              </div>
            )}
            {f.ftype === 'bool' && (
              <div style={{ display: 'flex', gap: 9 }}>
                {['Oui', 'Non'].map((o) => <button key={o} onClick={() => set(f.id, o)} style={chip(v === o)}>{o}</button>)}
              </div>
            )}
            {f.ftype === 'textarea' && (
              <textarea rows={4} value={String(v ?? '')} onChange={(e) => set(f.id, e.target.value)}
                placeholder="Votre réponse…" style={{ ...box, lineHeight: 1.55, resize: 'vertical' }} />
            )}
            {!['choice', 'multi', 'bool', 'textarea'].includes(f.ftype) && (
              <input type={f.ftype === 'number' ? 'number' : f.ftype === 'date' ? 'date' : 'text'}
                value={String(v ?? '')} onChange={(e) => set(f.id, e.target.value)}
                placeholder="Votre réponse…" style={box} />
            )}
            {bad && <div style={{ fontSize: 12, color: ACCENT, marginTop: 7, fontWeight: 500 }}>⚠ Cette question est obligatoire.</div>}
          </div>
        )
      })}

      {err && <div style={{ background: '#FBEEEF', border: '1px solid rgba(155,44,44,.24)', color: '#9B2C2C', borderRadius: 10, padding: '10px 12px', fontSize: 12.5, marginBottom: 12 }}>{err}</div>}
      <button onClick={submit} disabled={busy}
        style={{ width: '100%', border: 'none', background: busy ? '#C7C1B6' : ACCENT, color: '#fff', borderRadius: 999, padding: 14, fontSize: 14.5, fontWeight: 600, cursor: busy ? 'default' : 'pointer', fontFamily: 'inherit' }}>
        {busy ? 'Envoi…' : 'Envoyer mes réponses'}
      </button>
      <p style={{ fontSize: 11.5, color: '#B8B2A8', textAlign: 'center', margin: '12px 0 0', lineHeight: 1.6 }}>
        Vos réponses ne sont visibles que par l'équipe L'Atelier By.<br />
        Ce lien vous est personnel — ne le transférez pas.
      </p>
    </>
  )
}
