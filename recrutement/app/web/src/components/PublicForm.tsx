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
import { Field, SectionTitre, reperes, lireBrouillon, ecrireBrouillon, effacerBrouillon, brouillonUtile, type Slot } from './FormFields'
import { asLang, rememberedLang, setLang, t, useLang, type Lang } from '../lib/i18n'
import LangSwitch from './LangSwitch'

const ACCENT = '#8D1D2C'
// L'espace candidat est servi sous un sous-chemin (/espace-candidat/). Un
// « /api » absolu viserait la racine du domaine, où il n'y a pas d'API : on
// reprend donc la base relative utilisée par tout le reste du portail.
const API = API_BASE

type Field = {
  id: number; label: string; ftype: string; options: string[]; required: boolean; help: string
  /** Libellés traduits des options (même ordre) — les valeurs restent françaises. */
  optionLabels?: string[]
}
type Def = { name: string; intro: string; fields: Field[]; firstName: string; done: boolean; slots?: Slot[]; lang?: Lang }

export default function PublicForm({ token }: { token: string }) {
  const [def, setDef] = useState<Def | null>(null)
  const [err, setErr] = useState('')
  const [answers, setAnswers] = useState<Record<number, string | string[]>>({})
  const [busy, setBusy] = useState(false)
  const [sent, setSent] = useState(false)
  const [missing, setMissing] = useState<number | null>(null)
  const [logoKo, setLogoKo] = useState(false)
  // Le créneau ne vit pas dans les réponses : le serveur le verrouille à part.
  const [slotId, setSlotId] = useState(0)
  // Langue : le choix mémorisé sur cet appareil s'il existe ; sinon le
  // serveur répond dans la langue de la fiche du candidat (celle de l'e-mail
  // qui portait ce lien) et la page s'y range. Le bandeau permet de forcer.
  const lang = useLang()
  const L = t(lang)
  const [asked, setAsked] = useState<Lang | null>(rememberedLang)
  // Choix fait d'un clic ici : il sera enregistré sur la fiche à l'envoi.
  const [chosen, setChosen] = useState(false)
  // Brouillon gardé sur l'appareil, propre à CE lien (le jeton est nominatif).
  const cleBrouillon = 'q.' + token.slice(0, 32)
  const [repris, setRepris] = useState(false)
  useEffect(() => {
    const b = lireBrouillon(cleBrouillon)
    if (brouillonUtile(b)) { setAnswers(b as Record<number, string | string[]>); setRepris(true) }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [token])
  useEffect(() => {
    if (!sent && brouillonUtile(answers as Record<string, string | string[]>)) ecrireBrouillon(cleBrouillon, answers as Record<string, string | string[]>)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [answers, sent])

  useEffect(() => {
    // Une réponse qui n'est pas du JSON signale presque toujours une adresse
    // d'API erronée (page 404 du serveur). On le dit avec son code : un
    // « connexion impossible » générique a coûté deux allers-retours à
    // diagnostiquer, alors que le serveur répondait parfaitement.
    fetch(`${API}/public/form?t=${encodeURIComponent(token)}${asked ? `&lang=${asked}` : ''}`)
      .then(async (r) => {
        const d = await r.json().catch(() => null)
        // Les réponses déjà saisies survivent au changement de langue : ce
        // sont des valeurs françaises, indépendantes de l'affichage.
        if (d?.ok) { setDef(d as Def); setErr(''); if (d.lang) setLang(asLang(d.lang), false); return }
        // Jeton refusé : le serveur répond en français, on affiche notre
        // version traduite ; les autres messages restent tels quels.
        if (d?.error === 'bad_token') { setErr(L.linkDead); return }
        if (d?.message) { setErr(d.message); return }
        setErr(d ? L.linkDead : L.unexpected(r.status))
      })
      .catch(() => setErr(L.offline))
    // Seule une langue DEMANDÉE relance l'appel (textes traduits par le serveur).
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [token, asked])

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
      // Le créneau d'abord, et sans condition : c'est LA réponse attendue par
      // un questionnaire de rendez-vous. Deux dépôts vides le 3 septembre
      // venaient de ce champ laissé facultatif.
      if (f.ftype === 'rendezvous') return slotId <= 0
      if (f.ftype === 'section' || !f.required) return false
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
        body: JSON.stringify({ t: token, answers, ...(slotId ? { slot: slotId } : {}), lang, ...(chosen ? { langChosen: true } : {}) }),
      })
      const d = await r.json().catch(() => null)
      if (d?.ok) { effacerBrouillon(cleBrouillon); setSent(true) }
      else { setBusy(false); setErr(d?.message || L.sendFailed(r.status)) }
    } catch { setBusy(false); setErr(L.offline) }
  }

  const shell = (inner: React.ReactNode) => (
    <div style={{ minHeight: '100vh', background: '#EDEAE4', fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: '#232220', WebkitFontSmoothing: 'antialiased', padding: '28px 16px 40px' }}>
      <div style={{ maxWidth: 700, margin: '0 auto', background: '#FCFBF8', borderRadius: 16, overflow: 'hidden', boxShadow: '0 8px 30px rgba(28,25,22,.12)' }}>
        <div style={{ background: '#232220', padding: '24px 30px', display: 'flex', alignItems: 'center', gap: 16 }}>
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
          {/* La langue du navigateur n'est pas toujours celle qu'on veut lire :
              un poste partagé, un ordinateur du travail. Le choix reste offert. */}
          <div style={{ marginLeft: 'auto' }}>
            <LangSwitch dark onChange={(code) => { setChosen(true); setLang(code); setAsked(code) }} />
          </div>
        </div>
        <div style={{ padding: '26px 30px 30px' }}>{inner}</div>
      </div>
    </div>
  )

  if (err && !def) return shell(
    <>
      <h1 style={{ fontSize: 21, fontWeight: 400, margin: '0 0 6px' }}>{L.linkTitle}</h1>
      <p style={{ fontSize: 13.5, color: '#8A847C', lineHeight: 1.6, margin: 0 }}>{err}</p>
    </>
  )
  if (!def) return shell(<p style={{ fontSize: 13.5, color: '#B8B2A8' }}>{L.loading}</p>)

  if (sent) return shell(
    <>
      <div style={{ fontSize: 34, marginBottom: 8 }}>✓</div>
      <h1 style={{ fontSize: 22, fontWeight: 400, margin: '0 0 6px' }}>{L.thanks}{def.firstName ? `, ${def.firstName}` : ''} !</h1>
      <p style={{ fontSize: 13.5, color: '#8A847C', lineHeight: 1.6, margin: 0 }}>
        {L.thanksBody}
      </p>
    </>
  )

  const lbl: React.CSSProperties = { fontSize: 14, fontWeight: 600, marginBottom: 3 }
  const hint: React.CSSProperties = { fontSize: 11.5, color: '#8A847C', marginBottom: 10, lineHeight: 1.5 }
  const box: React.CSSProperties = {
    width: '100%', boxSizing: 'border-box', border: '1px solid rgba(35,34,32,.16)', background: '#fff',
    borderRadius: 10, padding: '11px 13px', fontSize: 13.5, fontFamily: 'inherit', color: '#232220',
  }

  return shell(
    <>
      <h1 style={{ fontSize: 22, fontWeight: 400, letterSpacing: '-.01em', margin: '0 0 5px' }}>
        {L.hello}{def.firstName ? ` ${def.firstName}` : ''} 👋
      </h1>
      <p style={{ fontSize: 13, color: '#8A847C', lineHeight: 1.6, margin: '0 0 22px', whiteSpace: 'pre-line' }}>
        {def.intro || L.introDefault}
      </p>
      {/* Long questionnaire : on dit qu'il peut se remplir en plusieurs fois. */}
      {(repris || def.fields.length > 8) && (
        <div style={{ background: '#E6F0E4', color: '#1A6629', borderRadius: 9, padding: '8px 12px', fontSize: 12, fontWeight: 600, lineHeight: 1.5, margin: '-8px 0 22px' }}>
          {repris ? L.draftRestored + ' ' : ''}{L.draftKept}
        </div>
      )}

      {def.fields.map((f, i) => {
        const v = answers[f.id]
        const bad = missing === f.id
        if (f.ftype === 'section') {
          const r = reperes(def.fields)
          return <SectionTitre key={f.id} label={f.label} help={f.help} n={r.par[i].section ?? 0} total={r.total} premier={i === 0} L={L} />
        }
        return (
          <div key={f.id} id={'q-' + f.id} style={{ marginBottom: 20, scrollMarginTop: 24 }}>
            <div style={lbl}>{f.label}{f.required && <span style={{ color: ACCENT }}> *</span>}</div>
            {f.help && <div style={hint}>{f.help}</div>}
            {/* Exactement les champs de l'espace candidat : « période »,
                « trimestre » et « parcours professionnel » compris. */}
            <Field f={f as never} value={v} style={box} lang={lang}
              slots={def.slots ?? []} slotId={slotId} onSlot={(id) => { setSlotId(id); setMissing(null) }}
              onChange={(nv) => set(f.id, nv)} onToggle={(o) => toggleMulti(f.id, o)} />
            {bad && <div style={{ fontSize: 12, color: ACCENT, marginTop: 7, fontWeight: 500 }}>{L.required}</div>}
          </div>
        )
      })}

      {err && <div style={{ background: '#FBEEEF', border: '1px solid rgba(155,44,44,.24)', color: '#9B2C2C', borderRadius: 10, padding: '10px 12px', fontSize: 12.5, marginBottom: 12 }}>{err}</div>}
      <button onClick={submit} disabled={busy}
        style={{ width: '100%', border: 'none', background: busy ? '#C7C1B6' : ACCENT, color: '#fff', borderRadius: 999, padding: 14, fontSize: 14.5, fontWeight: 600, cursor: busy ? 'default' : 'pointer', fontFamily: 'inherit' }}>
        {busy ? L.sending : L.send}
      </button>
      <p style={{ fontSize: 11.5, color: '#B8B2A8', textAlign: 'center', margin: '12px 0 0', lineHeight: 1.6 }}>
        {L.privacy}<br />
        {L.personal}
      </p>
    </>
  )
}
