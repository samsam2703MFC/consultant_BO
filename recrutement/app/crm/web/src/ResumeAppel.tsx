import { useEffect, useRef, useState } from 'react'
import type { PropositionAppel } from './api'

/* Fiche → « Que s'est-il passé ? » → « Dicter le résumé » (client, 7 nov. 2026 : maquette 13 validée).
 * On dicte (ou on tape) ce qui s'est dit ; l'IA propose la note du fil, les cases de l'étape, le rappel et
 * les champs de la fiche ou du dossier DIP qu'elle a entendus. Chaque proposition se coche ou se retire et
 * se corrige ; RIEN n'est écrit avant « Enregistrer » (`onEnregistrer`, App). La dictée est celle du
 * navigateur (reconnaissance vocale de Chrome / Safari) ; sans elle, on tape. */

export type IssueAppel = 'repondu' | 'attente' | 'sans_reponse'
export type ChoixAppel = { issue: IssueAppel; note: string; resume: boolean; cases: string[]; rappel: { quand: string; motif: string } | null; fiche: Record<string, string>; dossier: Record<string, string> }

const ACCENT = '#8D1D2C', SEC = '#5C5852', MUT = '#7A736A', FILET = '#E6E0D8', ROUGE = '#B3261E'
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"
const btn: React.CSSProperties = { border: `1px solid ${FILET}`, background: '#fff', color: SEC, borderRadius: 8, padding: '8px 13px', fontSize: 12.5, cursor: 'pointer', fontFamily: FONT }
const ISSUES: [IssueAppel, string][] = [['repondu', 'A répondu'], ['attente', 'En attente de sa réponse'], ['sans_reponse', 'Pas de réponse']]

type SR = { lang: string; continuous: boolean; interimResults: boolean; start: () => void; stop: () => void
  onresult: ((e: { resultIndex: number; results: ArrayLike<{ isFinal: boolean; 0: { transcript: string } }> }) => void) | null
  onend: (() => void) | null; onerror: ((e: { error: string }) => void) | null }

export default function ResumeAppel(p: {
  nom: string
  issue: IssueAppel | null
  /** Les cases de l'étape qui se cochent à la main et ne le sont pas encore. */
  cases: { k: string; label: string }[]
  onProposer: (texte: string, issue: IssueAppel) => Promise<{ p?: PropositionAppel; erreur?: string }>
  onEnregistrer: (c: ChoixAppel) => Promise<boolean>
  onFermer: () => void
}) {
  const [issue, setIssue] = useState<IssueAppel | null>(p.issue)
  const [texte, setTexte] = useState('')
  const [provisoire, setProvisoire] = useState('')
  const [ecoute, setEcoute] = useState(false)
  const [secondes, setSecondes] = useState(0)
  const [erreur, setErreur] = useState('')
  const [occupe, setOccupe] = useState(false)
  const [prop, setProp] = useState<PropositionAppel | null>(null)
  const [note, setNote] = useState('')
  const [garde, setGarde] = useState<Record<string, boolean>>({})
  const [rappel, setRappel] = useState<{ quand: string; motif: string } | null>(null)
  const [fiche, setFiche] = useState<Record<string, string>>({})
  const [dossier, setDossier] = useState<Record<string, string>>({})
  const reco = useRef<SR | null>(null)
  const Reco = (window as unknown as { SpeechRecognition?: new () => SR; webkitSpeechRecognition?: new () => SR }).SpeechRecognition
    ?? (window as unknown as { webkitSpeechRecognition?: new () => SR }).webkitSpeechRecognition

  useEffect(() => {
    const f = (e: KeyboardEvent) => {
      if (e.key !== 'Escape') return
      e.stopPropagation(); e.preventDefault()
      if ((texte.trim() || prop) && !window.confirm('Fermer sans enregistrer ce résumé ?')) return
      reco.current?.stop(); p.onFermer()
    }
    window.addEventListener('keydown', f, true)
    return () => window.removeEventListener('keydown', f, true)
  }, [texte, prop, p])
  useEffect(() => {
    if (!ecoute) return
    const t = window.setInterval(() => setSecondes((s) => s + 1), 1000)
    return () => window.clearInterval(t)
  }, [ecoute])
  useEffect(() => () => reco.current?.stop(), [])

  const dicter = () => {
    if (ecoute) { reco.current?.stop(); return }
    if (!Reco) return
    const r = new Reco()
    r.lang = 'fr-BE'; r.continuous = true; r.interimResults = true
    r.onresult = (e) => {
      let fin = '', prov = ''
      for (let i = e.resultIndex; i < e.results.length; i++) {
        const x = e.results[i]
        if (x.isFinal) fin += x[0].transcript; else prov += x[0].transcript
      }
      if (fin) setTexte((t) => (t ? t.replace(/\s*$/, ' ') : '') + fin.trim())
      setProvisoire(prov)
    }
    r.onerror = (e) => { setErreur(e.error === 'not-allowed' ? 'Micro refusé par le navigateur : autorisez-le, ou tapez le résumé.' : `Dictée interrompue (${e.error}).`) }
    r.onend = () => { setEcoute(false); setProvisoire('') }
    reco.current = r
    setErreur(''); setSecondes(0); setEcoute(true)
    try { r.start() } catch { setEcoute(false) }
  }

  const proposer = async () => {
    if (!texte.trim() || !issue) return
    reco.current?.stop()
    setOccupe(true); setErreur('')
    const r = await p.onProposer(texte.trim(), issue)
    setOccupe(false)
    if (!r.p) { setErreur(r.erreur ?? 'Résumé indisponible.'); return }
    setProp(r.p); setNote(r.p.note || texte.trim()); setRappel(r.p.rappel); setFiche({ ...r.p.fiche }); setDossier({ ...r.p.dossier })
    const g: Record<string, boolean> = { rappel: true }
    for (const k of r.p.cases) g['c:' + k] = true
    for (const k of Object.keys(r.p.fiche)) g['f:' + k] = true
    for (const k of Object.keys(r.p.dossier)) g['d:' + k] = true
    setGarde(g)
  }

  const enregistrer = async () => {
    if (!issue) return
    setOccupe(true)
    const ok = await p.onEnregistrer({
      issue, resume: true,
      note: (prop ? note : texte).trim(),
      cases: prop ? prop.cases.filter((k) => garde['c:' + k]) : [],
      rappel: prop && rappel && garde.rappel && rappel.quand ? rappel : null,
      fiche: Object.fromEntries(Object.entries(fiche).filter(([k, v]) => garde['f:' + k] && v.trim())),
      dossier: Object.fromEntries(Object.entries(dossier).filter(([k, v]) => garde['d:' + k] && v.trim())),
    })
    setOccupe(false)
    if (ok) p.onFermer()
  }

  const mm = `${Math.floor(secondes / 60)}:${String(secondes % 60).padStart(2, '0')}`
  const libCase = (k: string) => p.cases.find((c) => c.k === k)?.label ?? k
  const ligne = (cle: string, type: string, contenu: React.ReactNode) => (
    <label key={cle} style={{ display: 'flex', alignItems: 'center', gap: 10, fontSize: 13, padding: '8px 0', borderBottom: '1px solid rgba(34,34,34,.06)' }}>
      <input type="checkbox" checked={!!garde[cle]} onChange={(e) => setGarde({ ...garde, [cle]: e.target.checked })} style={{ width: 18, height: 18, accentColor: ACCENT, flex: '0 0 auto' }} />
      <span style={{ width: 104, flex: '0 0 auto', fontSize: 11, textAlign: 'center', borderRadius: 6, padding: '3px 0', background: '#EDE7DE', color: SEC }}>{type}</span>
      <span style={{ flex: 1, minWidth: 0, display: 'flex', alignItems: 'center', gap: 8 }}>{contenu}</span>
    </label>
  )
  const champ: React.CSSProperties = { flex: 1, minWidth: 0, fontFamily: FONT, fontSize: 13, border: `1px solid ${FILET}`, borderRadius: 8, padding: '6px 9px', background: '#fff' }
  const rien = prop && !prop.cases.length && !prop.rappel && !Object.keys(prop.fiche).length && !Object.keys(prop.dossier).length

  return (
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex: 255, background: 'rgba(0,0,0,.35)', display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16, fontFamily: FONT }}>
      <div style={{ background: '#fff', borderRadius: 12, width: 'min(1080px, 100%)', maxHeight: '100%', overflow: 'auto', color: '#1C1A17' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '14px 18px', borderBottom: `1px solid ${FILET}` }}>
          <span style={{ fontSize: 16 }}>Résumé de l’appel · {p.nom}</span>
          <span style={{ flex: 1 }} />
          <button type="button" aria-label="Fermer" onClick={() => { reco.current?.stop(); p.onFermer() }} style={{ ...btn, padding: '6px 10px' }}>✕</button>
        </div>
        <div style={{ display: 'flex', gap: 18, flexWrap: 'wrap', padding: 18, alignItems: 'flex-start' }}>
          {/* À gauche : l'issue et la dictée */}
          <div style={{ flex: '1 1 420px', minWidth: 0, display: 'flex', flexDirection: 'column', gap: 12 }}>
            <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
              {ISSUES.map(([k, l]) => (
                <button key={k} type="button" onClick={() => setIssue(k)} aria-pressed={issue === k}
                  style={{ ...btn, background: issue === k ? ACCENT : '#fff', color: issue === k ? '#fff' : SEC, borderColor: issue === k ? ACCENT : FILET }}>{l}</button>
              ))}
            </div>
            <div style={{ display: 'flex', alignItems: 'center', gap: 14, border: `1px solid ${FILET}`, borderRadius: 12, padding: 12 }}>
              <button type="button" onClick={dicter} disabled={!Reco} aria-label={ecoute ? 'Arrêter la dictée' : 'Dicter'}
                title={Reco ? '' : 'Dictée non disponible sur ce navigateur : tapez le résumé (ou la dictée du clavier du téléphone)'}
                style={{ width: 52, height: 52, flex: '0 0 auto', borderRadius: '50%', border: 0, background: Reco ? ACCENT : '#B8B2A8', color: '#fff', fontSize: 18, cursor: Reco ? 'pointer' : 'default' }}>{ecoute ? '■' : '🎙'}</button>
              <div style={{ flex: 1, fontSize: 13.5 }}>
                {ecoute ? <>Dictée en cours · {mm}<div style={{ fontSize: 12, color: MUT, minHeight: 16 }}>{provisoire}</div></> : <span style={{ color: SEC }}>{Reco ? 'Dicter ce qui s’est dit' : 'Tapez ce qui s’est dit'}</span>}
              </div>
            </div>
            <textarea value={texte} onChange={(e) => setTexte(e.target.value)} rows={8} aria-label="Ce qui s’est dit"
              style={{ fontFamily: FONT, fontSize: 14, lineHeight: 1.5, border: `1px solid ${FILET}`, borderRadius: 8, padding: 12, resize: 'vertical' }} />
            {erreur && <div style={{ fontSize: 12.5, color: ROUGE }}>⚠ {erreur}</div>}
            <div style={{ display: 'flex', gap: 10, justifyContent: 'flex-end' }}>
              <button type="button" onClick={() => void proposer()} disabled={!texte.trim() || !issue || occupe}
                title={!issue ? 'Choisissez d’abord ce qui s’est passé' : ''}
                style={{ ...btn, opacity: !texte.trim() || !issue || occupe ? 0.55 : 1 }}>{occupe && !prop ? 'L’IA lit…' : prop ? '✨ Proposer à nouveau' : '✨ Proposer le résumé'}</button>
            </div>
          </div>

          {/* À droite : ce que l'IA propose, à vérifier */}
          <div style={{ flex: '1.2 1 480px', minWidth: 0, border: `1px solid ${FILET}`, borderRadius: 12, padding: 16, display: 'flex', flexDirection: 'column', gap: 12, opacity: prop ? 1 : 0.55 }}>
            <div style={{ fontSize: 15 }} title="Rien n’est écrit avant « Enregistrer »">Proposé par l’IA, à vérifier</div>
            {!prop ? <div style={{ fontSize: 13, color: MUT }}>La note, les cases, le rappel et les champs proposés s’afficheront ici.</div> : <>
              <label style={{ display: 'flex', flexDirection: 'column', gap: 6, fontSize: 12, color: MUT }}>Note au fil (privée)
                <textarea value={note} onChange={(e) => setNote(e.target.value)} rows={5}
                  style={{ fontFamily: FONT, fontSize: 14, lineHeight: 1.5, color: '#1C1A17', border: `1px solid ${FILET}`, borderRadius: 8, padding: 10, resize: 'vertical' }} />
              </label>
              {!rien && <div style={{ fontSize: 11, color: MUT, letterSpacing: '.06em', textTransform: 'uppercase' }}>Et aussi</div>}
              <div>
                {prop.cases.map((k) => ligne('c:' + k, 'Case cochée', <span>{libCase(k)}</span>))}
                {rappel && ligne('rappel', 'Rappel', <>
                  <input type="datetime-local" value={rappel.quand.replace(' ', 'T')} onChange={(e) => setRappel({ ...rappel, quand: e.target.value.replace('T', ' ') })} style={{ ...champ, flex: '0 0 190px' }} />
                  <input value={rappel.motif} onChange={(e) => setRappel({ ...rappel, motif: e.target.value })} style={champ} aria-label="Motif du rappel" />
                </>)}
                {Object.keys(fiche).map((k) => ligne('f:' + k, 'Fiche', <>
                  <span style={{ flex: '0 0 auto', color: SEC, fontSize: 12.5 }}>{(prop.libelles.fiche[k] ?? k).replace(/\s*\(.*\)$/, '')}</span>
                  <input value={fiche[k]} onChange={(e) => setFiche({ ...fiche, [k]: e.target.value })} style={champ} />
                </>))}
                {Object.keys(dossier).map((k) => ligne('d:' + k, 'Dossier DIP', <>
                  <span style={{ flex: '0 0 auto', color: SEC, fontSize: 12.5 }}>{(prop.libelles.dossier[k] ?? k).replace(/\s*\(.*\)$/, '').replace(/\s*:.*$/, '')}</span>
                  <input value={dossier[k]} onChange={(e) => setDossier({ ...dossier, [k]: e.target.value })} style={champ} />
                </>))}
              </div>
            </>}
            <div style={{ display: 'flex', gap: 10, justifyContent: 'flex-end', marginTop: 4 }}>
              <button type="button" onClick={() => void enregistrer()} disabled={!issue || occupe || (!prop && !texte.trim())}
                title={!issue ? 'Choisissez ce qui s’est passé' : !prop ? 'Enregistre la dictée telle quelle, sans proposition de l’IA' : ''}
                style={{ border: 0, background: ACCENT, color: '#fff', borderRadius: 8, padding: '10px 18px', fontSize: 13, cursor: 'pointer', fontFamily: FONT, opacity: !issue || occupe || (!prop && !texte.trim()) ? 0.55 : 1 }}>Enregistrer</button>
            </div>
          </div>
        </div>
      </div>
    </div>
  )
}
