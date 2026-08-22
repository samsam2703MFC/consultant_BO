/**
 * La fiche d'évaluation, telle que la remplit l'accompagnant.
 *
 * Elle s'ouvre par un lien nominatif (#immersion=<jeton>) et se rend AVANT
 * l'écran de connexion : l'accompagnant est souvent un franchisé qui n'a pas
 * de compte CRM, et lui demander d'en créer un le jour de l'immersion serait
 * le meilleur moyen de ne jamais recevoir sa fiche.
 *
 * Deux principes du document métier, tenus ici :
 *  – le score se calcule et ne se saisit pas ;
 *  – le score ne décide pas. Un GO à 22/50 passe, il exige seulement une
 *    justification écrite. Verrouiller aurait contredit la consigne
 *    « un score n'est pas une décision ».
 */
import { useEffect, useState } from 'react'
import { getImmersionInvite, submitImmersion, type ImmersionInvite } from './api'

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const AMBRE = '#8A6215'
const INK = '#232220'
const MUT = '#8A847C'
const BD = 'rgba(35,34,32,.1)'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

const QUESTIONS: { titre: string; aide: string }[] = [
  { titre: 'Tenue du rythme et présence physique', aide: "A-t-il tenu la journée du début à la fin, sans décrocher, sans écourter, sans multiplier les pauses ?" },
  { titre: 'Contact client et posture commerciale', aide: "Va-t-il vers le client ? Souriant, à l'aise, audible — y compris pendant le rush ?" },
  { titre: 'Engagement dans le travail réel', aide: "A-t-il mis la main à la pâte, y compris sur les tâches ingrates (nettoyage, port de charges), sans se faire prier ?" },
  { titre: 'Qualité des questions et curiosité métier', aide: "Ses questions portent-elles sur l'organisation, l'équipe, les chiffres, les process — ou seulement sur son confort ?" },
  { titre: 'Lucidité et projection', aide: "A-t-il compris la difficulté réelle du métier et se projette-t-il quand même, avec un discours cohérent (famille, horaires, durée d'engagement) ?" },
]

/** Teinte de fond d'une note non choisie — le barème se lit sans le relire. */
const teinteNote = (n: number) =>
  n <= 3 ? '#FBEEEF' : n <= 5 ? '#FBF6EC' : n <= 7 ? '#F4F6F2' : '#E7F2EA'

const lectureDuScore = (s: number) =>
  s >= 40 ? { c: VERT, t: "Profil solide. Enchaîner rapidement sur le rendez-vous avec le conjoint." }
    : s >= 30 ? { c: '#5C5950', t: "GO possible, mais avec un point identifié à creuser. La justification écrite devient déterminante." }
      : s >= 20 ? { c: AMBRE, t: "Doute sérieux. Un GO à ce niveau doit être argumenté par écrit et validé par le responsable recrutement." }
        : { c: '#9B2C2C', t: "NO GO. On ne prolonge pas un dossier pour ne pas décevoir quelqu'un." }

const champ: React.CSSProperties = {
  border: '1px solid rgba(35,34,32,.16)', borderRadius: 10, padding: '10px 12px',
  fontSize: '13.5px', fontFamily: FONT, background: '#fff', color: INK, width: '100%', boxSizing: 'border-box',
}
const lb: React.CSSProperties = { display: 'block', fontSize: '10px', letterSpacing: '.1em', textTransform: 'uppercase', color: MUT, fontWeight: 600, marginBottom: 6 }
const carte: React.CSSProperties = { background: '#fff', border: '1px solid ' + BD, borderRadius: 16, padding: '18px 20px', marginBottom: 14 }

function Ecran({ children }: { children: React.ReactNode }) {
  return (
    <div style={{ minHeight: '100vh', background: '#EDEAE3', fontFamily: FONT, color: INK, padding: '26px 16px 60px', WebkitFontSmoothing: 'antialiased' }}>
      <div style={{ maxWidth: 780, margin: '0 auto' }}>{children}</div>
    </div>
  )
}

export function ImmersionForm({ token }: { token: string }) {
  const [inv, setInv] = useState<ImmersionInvite | null>(null)
  const [err, setErr] = useState('')
  const [charge, setCharge] = useState(true)

  const [arrivee, setArrivee] = useState('')
  const [depart, setDepart] = useState('')
  const [notes, setNotes] = useState<(number | null)[]>([null, null, null, null, null])
  const [decision, setDecision] = useState<'GO' | 'NOGO' | null>(null)
  const [justification, setJustification] = useState('')
  const [verbatim, setVerbatim] = useState('')
  const [aCreuser, setACreuser] = useState('')
  const [envoi, setEnvoi] = useState(false)
  const [fini, setFini] = useState<{ score: number; texte: string } | null>(null)

  useEffect(() => {
    getImmersionInvite(token).then((r) => {
      if (typeof r === 'string') setErr(r); else setInv(r)
      setCharge(false)
    })
  }, [token])

  /**
   * Toute correction efface l'avertissement. Sans cela, « les cinq questions
   * doivent être notées » restait affiché sous cinq notes visiblement
   * remplies — le message contredisait l'écran, et c'est le message qu'on
   * croit.
   */
  const corrige = <T,>(set: (v: T) => void) => (v: T) => { setErr(''); set(v) }

  const complet = notes.every((n) => n !== null)
  const total = complet ? notes.reduce((a, b) => (a ?? 0) + (b ?? 0), 0)! : null
  const lect = total !== null ? lectureDuScore(total) : null
  // La durée sert de CONTRÔLE à la première question, elle ne la corrige pas :
  // c'est l'accompagnant qui note, pas l'horloge.
  const duree = (() => {
    const m = (h: string) => { const [x, y] = h.split(':').map(Number); return Number.isFinite(x) && Number.isFinite(y) ? x * 60 + y : NaN }
    const d = m(depart) - m(arrivee)
    return Number.isFinite(d) && d > 0 ? `${Math.floor(d / 60)} h ${String(d % 60).padStart(2, '0')}` : ''
  })()

  const envoyer = async () => {
    setErr('')
    if (!arrivee || !depart) { setErr("Indiquez les heures d'arrivée et de départ réelles."); return }
    if (!complet) { setErr('Les cinq questions doivent être notées.'); return }
    if (!decision) { setErr('Indiquez votre décision : GO ou NO GO.'); return }
    if (justification.trim().length < 60) { setErr('La justification est obligatoire — trois lignes au minimum.'); return }
    setEnvoi(true)
    const r = await submitImmersion({
      t: token, q1: notes[0]!, q2: notes[1]!, q3: notes[2]!, q4: notes[3]!, q5: notes[4]!,
      decision, arrivee, depart, justification: justification.trim(),
      verbatim: verbatim.trim(), aCreuser: aCreuser.trim(),
    })
    setEnvoi(false)
    if (typeof r === 'string') { setErr(r); return }
    setFini({ score: r.score, texte: r.lecture.texte })
  }

  if (charge) return <Ecran><div style={{ ...carte, color: MUT, fontSize: '13px' }}>Chargement…</div></Ecran>

  if (!inv) {
    return (
      <Ecran>
        <div style={carte}>
          <h1 style={{ fontSize: '19px', fontWeight: 400, margin: '0 0 8px' }}>Lien indisponible</h1>
          <p style={{ fontSize: '13.5px', color: MUT, lineHeight: 1.6, margin: 0 }}>{err || "Ce lien n'est plus valable."}</p>
        </div>
      </Ecran>
    )
  }

  if (fini || inv.done) {
    return (
      <Ecran>
        <div style={{ ...carte, borderColor: 'rgba(26,102,41,.3)' }}>
          <h1 style={{ fontSize: '19px', fontWeight: 400, margin: '0 0 8px', color: VERT }}>Merci — évaluation enregistrée</h1>
          {fini && <p style={{ fontSize: '15px', fontWeight: 600, margin: '0 0 6px' }}>{fini.score}/50 — {fini.texte}</p>}
          <p style={{ fontSize: '13px', color: MUT, lineHeight: 1.6, margin: 0 }}>
            Le responsable recrutement a reçu votre score et votre décision. Vous pouvez fermer cette page — ce lien
            ne peut plus être utilisé.
          </p>
        </div>
      </Ecran>
    )
  }

  const jour = (() => {
    const d = new Date(inv.date + 'T00:00:00')
    return Number.isFinite(d.getTime()) ? d.toLocaleDateString('fr-BE', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' }) : inv.date
  })()

  return (
    <Ecran>
      <p style={{ fontSize: '10.5px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, margin: '0 0 4px' }}>
        L'Atelier By — parcours candidat franchisé
      </p>
      <h1 style={{ fontSize: '22px', fontWeight: 400, letterSpacing: '-.01em', margin: '0 0 6px' }}>Évaluation de la journée d'immersion</h1>
      <p style={{ fontSize: '13.5px', color: MUT, lineHeight: 1.6, margin: '0 0 18px' }}>
        <b style={{ color: INK }}>{inv.candidate}</b> — {jour}{inv.spot ? ` · ${inv.spot}` : ''}.
        Vous remplissez cette fiche en tant que <b style={{ color: INK }}>{inv.hostName}</b>{inv.hostRole ? ` (${inv.hostRole})` : ''}.
      </p>

      <div style={{ background: '#EFEDF6', border: '1px solid rgba(75,63,122,.2)', borderRadius: 12, padding: '12px 15px', marginBottom: 16, fontSize: '12.5px', color: '#4B3F7A', lineHeight: 1.55 }}>
        <b>Ce document reste interne.</b> Il part au responsable recrutement à l'enregistrement — jamais au candidat.
        Notez ce que vous avez vu aujourd'hui, pas ce que le candidat promet.
      </div>

      <div style={carte}>
        <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 14 }}>
          <div>
            <label style={lb}>Heure d'arrivée réelle *</label>
            <input type="time" value={arrivee} onChange={(e) => corrige(setArrivee)(e.target.value)} style={champ} />
          </div>
          <div>
            <label style={lb}>Heure de départ réelle *</label>
            <input type="time" value={depart} onChange={(e) => corrige(setDepart)(e.target.value)} style={champ} />
          </div>
        </div>
        {duree && (
          <p style={{ fontSize: '12px', color: MUT, margin: '9px 0 0' }}>
            <b style={{ color: INK }}>{duree}</b> sur place — c'est le contrôle de la première question.
          </p>
        )}
      </div>

      <div style={carte}>
        <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap', marginBottom: 14 }}>
          <span style={{ fontSize: '13px', fontWeight: 600 }}>Barème</span>
          <span style={{ fontSize: '12px', color: MUT }}>
            <b style={{ color: '#9B2C2C' }}>1–3</b> insuffisant · <b style={{ color: AMBRE }}>4–5</b> fragile ·{' '}
            <b style={{ color: '#5C5950' }}>6–7</b> correct · <b style={{ color: VERT }}>8–10</b> solide
          </span>
        </div>

        {QUESTIONS.map((q, i) => (
          <div key={q.titre} style={{ border: '1px solid ' + BD, borderRadius: 12, padding: '13px 15px', marginBottom: 10 }}>
            <p style={{ fontSize: '14px', fontWeight: 600, margin: '0 0 3px' }}>{i + 1}. {q.titre}</p>
            <p style={{ fontSize: '12px', color: MUT, lineHeight: 1.5, margin: '0 0 11px' }}>{q.aide}</p>
            <div style={{ display: 'flex', gap: 5, flexWrap: 'wrap' }}>
              {Array.from({ length: 10 }, (_, k) => k + 1).map((n) => {
                const on = notes[i] === n
                return (
                  <button key={n} type="button" aria-pressed={on}
                    onClick={() => { setErr(''); setNotes((l) => l.map((v, li) => (li === i ? n : v))) }}
                    style={{
                      width: 36, height: 36, borderRadius: 9, cursor: 'pointer', fontFamily: FONT,
                      border: '1px solid ' + (on ? ACCENT : 'rgba(35,34,32,.16)'),
                      background: on ? ACCENT : teinteNote(n), color: on ? '#fff' : '#5C5950',
                      fontSize: '12.5px', fontWeight: on ? 700 : 600,
                    }}>{n}</button>
                )
              })}
            </div>
          </div>
        ))}

        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 16, flexWrap: 'wrap', background: '#F9F8F5', border: '1px solid ' + BD, borderRadius: 14, padding: '15px 18px' }}>
          <div>
            <div style={lb}>Total — calculé</div>
            <div style={{ fontSize: '12.5px', color: MUT, marginTop: 4 }}>
              {complet ? notes.join(' + ') : 'Les cinq questions doivent être notées.'}
            </div>
          </div>
          {lect && (
            <div style={{ flex: 1, minWidth: 200, maxWidth: 360 }}>
              <div style={{ height: 8, borderRadius: 999, background: '#EFECE6', overflow: 'hidden' }}>
                <i style={{ display: 'block', height: '100%', borderRadius: 999, width: `${((total ?? 0) / 50) * 100}%`, background: lect.c }} />
              </div>
              <div style={{ fontSize: '11.5px', color: lect.c, fontWeight: 600, marginTop: 6, lineHeight: 1.45 }}>{lect.t}</div>
            </div>
          )}
          <div style={{ fontSize: '30px', fontWeight: 600, letterSpacing: '-.02em', color: lect?.c ?? '#C9C4BB' }}>
            {total ?? '—'}<span style={{ fontSize: '16px', color: MUT, fontWeight: 400 }}>/50</span>
          </div>
        </div>
      </div>

      <div style={carte}>
        <label style={lb}>Décision *</label>
        <div style={{ display: 'flex', gap: 10 }}>
          {([['GO', '✓ GO', VERT, '#E7F2EA'], ['NOGO', '⛔ NO GO', '#9B2C2C', '#FBEEEF']] as const).map(([k, txt, col, bg]) => {
            const on = decision === k
            return (
              <button key={k} type="button" onClick={() => corrige(setDecision)(k)} aria-pressed={on}
                style={{
                  flex: 1, borderRadius: 12, padding: '14px', textAlign: 'center', cursor: 'pointer', fontFamily: FONT,
                  border: '2px solid ' + (on ? col : 'rgba(35,34,32,.14)'),
                  background: on ? bg : '#fff', color: on ? col : MUT, fontSize: '15px', fontWeight: 700,
                }}>{txt}</button>
            )
          })}
        </div>
        <p style={{ fontSize: '11.5px', color: MUT, lineHeight: 1.5, margin: '9px 0 0' }}>
          Pas de valeur intermédiaire. <b>Un score n'est pas une décision</b> — c'est vous qui tranchez, et vous l'assumez par écrit.
        </p>

        <div style={{ marginTop: 16 }}>
          <label style={lb}>Justification — 3 lignes minimum *</label>
          <textarea value={justification} onChange={(e) => corrige(setJustification)(e.target.value)} rows={4}
            placeholder="Ce que vous avez observé, concrètement."
            style={{ ...champ, resize: 'vertical', lineHeight: 1.6 }} />
          <p style={{ fontSize: '11.5px', color: justification.trim().length >= 60 ? MUT : AMBRE, margin: '6px 0 0' }}>
            {justification.trim().length >= 60
              ? 'Obligatoire, y compris pour un NO GO : le motif reste consultable dans le dossier du candidat.'
              : `Encore ${60 - justification.trim().length} caractères — la justification est obligatoire, y compris pour un NO GO.`}
          </p>
        </div>

        <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 14, marginTop: 16 }}>
          <div>
            <label style={lb}>Verbatim marquant du candidat</label>
            <textarea value={verbatim} onChange={(e) => setVerbatim(e.target.value)} rows={3}
              placeholder="Une phrase qu'il a dite et qui vous a marqué." style={{ ...champ, resize: 'vertical', lineHeight: 1.6 }} />
          </div>
          <div>
            <label style={lb}>Point à creuser au prochain rendez-vous</label>
            <textarea value={aCreuser} onChange={(e) => setACreuser(e.target.value)} rows={3}
              placeholder="Ce qui reste à vérifier." style={{ ...champ, resize: 'vertical', lineHeight: 1.6 }} />
          </div>
        </div>
      </div>

      {err && (
        <div style={{ background: '#FBEEEF', border: '1px solid rgba(155,44,44,.25)', borderRadius: 12, padding: '11px 14px', marginBottom: 12, fontSize: '13px', color: '#9B2C2C', fontWeight: 600 }}>
          ⚠ {err}
        </div>
      )}

      <button type="button" onClick={envoyer} disabled={envoi}
        style={{
          width: '100%', border: 'none', background: ACCENT, color: '#fff', borderRadius: 999,
          padding: '15px', fontSize: '15px', fontWeight: 700, cursor: envoi ? 'default' : 'pointer',
          fontFamily: FONT, opacity: envoi ? 0.6 : 1,
        }}>{envoi ? 'Enregistrement…' : "Enregistrer l'évaluation"}</button>

      <p style={{ fontSize: '11.5px', color: MUT, textAlign: 'center', lineHeight: 1.6, margin: '14px 0 0' }}>
        Une fois enregistrée, l'évaluation ne peut plus être modifiée depuis ce lien.<br />
        L'Atelier By — journée d'immersion en boutique
      </p>
    </Ecran>
  )
}
