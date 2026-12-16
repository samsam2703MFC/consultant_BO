/**
 * L'examen théorique du candidat franchisé, dans l'app (onglet Compétences › Examen théorique) — 26 nov. 2026, maquette
 * docs/maquettes/examens-theoriques/. Les questions viennent du portail de formation ; le tirage et la correction se font
 * sur le serveur (formation/src/suivi_franchise/examens.php, routes /app/examen*) : l'app ne reçoit jamais une bonne réponse avant
 * d'avoir répondu. Entraînement libre par thème (corrigé, non noté) ; examen final ouvert par le consultant (deux essais,
 * le 2e ne reprend que les thèmes à refaire). Les réponses en cours sont gardées sur l'appareil (un passage final repris
 * tel quel si l'app se ferme).
 */
import { useEffect, useState } from 'react'
import type { Lang } from './textes'

type Appel = <T>(chemin: string, opts?: { method?: string; body?: unknown }) => Promise<{ ok: boolean; code: number; d: T | null; msg: string }>
type Theme = { code: string; nom: string; questions: number; meilleur: number | null; reussi: boolean }
type Final = { ouvert: boolean; essais: number; essaisFaits: number; enCours: number | null; reussi: boolean; reussiLe: string; aRefaire: string[]; peutPasser: boolean; questions: number }
type Vue = { themes: Theme[]; final: Final; lang: string } | { indisponible: true; message: string }
type Question = { i: number; theme: string; themeNom?: string; type: string; multi: boolean; enonce: string; choix: string[]; retiree?: boolean }
type Passage = { id: number; mode: 'entrainement' | 'final'; essai: number; theme: string | null; questions: Question[] }
type ResQ = { code: string; theme: string; juste: boolean; bonnes: number[]; choisies: number[]; explication: string; source: string }
type ResT = { code: string; nom: Record<string, string>; n: number; bons: number; pct: number; seuil: number; bloqRatee: boolean; reussi: boolean; arelire: string[] }
type Resultat = { resultat: { themes: ResT[]; questions: ResQ[]; reussi: boolean }; mode: string; etat: Final }

const X = {
  titre: { fr: 'Examen théorique', nl: 'Theoretisch examen', en: 'Theory exam' },
  final: { fr: 'Examen final', nl: 'Eindexamen', en: 'Final exam' },
  ferme: { fr: 'S’ouvre quand votre consultant l’autorise, avant la Journée test.', nl: 'Wordt geopend wanneer uw consultant het toelaat, vóór de testdag.', en: 'Opens when your consultant allows it, before the test day.' },
  nq: { fr: '{n} questions · environ {m} min', nl: '{n} vragen · ongeveer {m} min', en: '{n} questions · about {m} min' },
  commencer: { fr: 'Commencer l’examen final', nl: 'Eindexamen starten', en: 'Start the final exam' },
  essai2: { fr: 'Commencer le 2e essai · {n} thème(s) à refaire', nl: '2e poging starten · {n} thema(’s) opnieuw', en: 'Start attempt 2 · {n} topic(s) to retake' },
  reprendre: { fr: 'Reprendre l’examen', nl: 'Examen hervatten', en: 'Resume the exam' },
  reussi: { fr: '✓ Réussi le {d}', nl: '✓ Geslaagd op {d}', en: '✓ Passed on {d}' },
  epuise: { fr: 'Vos essais sont faits : votre consultant revoit les thèmes avec vous.', nl: 'Uw pogingen zijn gedaan: uw consultant overloopt de thema’s met u.', en: 'Your attempts are used: your consultant will go over the topics with you.' },
  entrainer: { fr: 'S’entraîner · non noté', nl: 'Oefenen · zonder punten', en: 'Practice · not graded' },
  meilleur: { fr: 'Meilleur score {p} %', nl: 'Beste score {p} %', en: 'Best score {p} %' },
  pasFait: { fr: 'Pas encore fait', nl: 'Nog niet gedaan', en: 'Not done yet' },
  pret: { fr: 'Prêt', nl: 'Klaar', en: 'Ready' },
  revoir: { fr: 'À revoir', nl: 'Herzien', en: 'Review' },
  reussiT: { fr: 'Réussi', nl: 'Geslaagd', en: 'Passed' },
  refaire: { fr: 'À refaire', nl: 'Opnieuw', en: 'Retake' },
  question: { fr: 'Question {i} sur {n}', nl: 'Vraag {i} van {n}', en: 'Question {i} of {n}' },
  plusieurs: { fr: 'Plusieurs réponses possibles', nl: 'Meerdere antwoorden mogelijk', en: 'Several answers possible' },
  suivant: { fr: 'Suivant', nl: 'Volgende', en: 'Next' },
  terminer: { fr: 'Terminer et corriger', nl: 'Beëindigen en verbeteren', en: 'Finish and grade' },
  quitter: { fr: 'Quitter', nl: 'Verlaten', en: 'Leave' },
  resultat: { fr: 'Résultat', nl: 'Resultaat', en: 'Result' },
  bravo: { fr: 'Examen réussi. Bravo !', nl: 'Examen geslaagd. Proficiat!', en: 'Exam passed. Well done!' },
  pasEncore: { fr: 'Pas encore', nl: 'Nog niet', en: 'Not yet' },
  bloq: { fr: '1 question bloquante ratée', nl: '1 blokkerende vraag fout', en: '1 blocking question missed' },
  relire: { fr: 'À relire avant le prochain essai : {s}.', nl: 'Te herlezen vóór de volgende poging: {s}.', en: 'To reread before the next attempt: {s}.' },
  retour: { fr: 'Retour', nl: 'Terug', en: 'Back' },
  juste: { fr: 'Juste', nl: 'Juist', en: 'Correct' },
  faux: { fr: 'Faux', nl: 'Fout', en: 'Wrong' },
  bonne: { fr: 'Bonne réponse', nl: 'Juist antwoord', en: 'Correct answer' },
  score: { fr: '{b} sur {n}', nl: '{b} op {n}', en: '{b} of {n}' },
  chargement: { fr: 'Chargement…', nl: 'Laden…', en: 'Loading…' },
  reseau: { fr: 'Pas de connexion. Réessayez.', nl: 'Geen verbinding. Probeer opnieuw.', en: 'No connection. Try again.' },
  vide: { fr: 'Pas encore de questions.', nl: 'Nog geen vragen.', en: 'No questions yet.' },
  sur: { fr: 'Terminer maintenant ? Les questions sans réponse comptent comme fausses.', nl: 'Nu beëindigen? Vragen zonder antwoord tellen als fout.', en: 'Finish now? Unanswered questions count as wrong.' },
} as const
type K = keyof typeof X
const tx = (k: K, l: Lang, v: Record<string, string | number> = {}): string => Object.entries(v).reduce<string>((s, [a, b]) => s.split('{' + a + '}').join(String(b)), (X[k] as Record<Lang, string>)[l] ?? X[k].fr)
const jj = (iso: string) => (iso ? `${iso.slice(8, 10)}/${iso.slice(5, 7)}/${iso.slice(0, 4)}` : '')
const CLE = (id: number) => 'atelierby.examen.' + id
const lireRep = (id: number): number[][] => { try { const v = JSON.parse(localStorage.getItem(CLE(id)) || '[]'); return Array.isArray(v) ? v : [] } catch { return [] } }
const ecrireRep = (id: number, r: number[][]) => { try { localStorage.setItem(CLE(id), JSON.stringify(r)) } catch { /* sans stockage */ } }
const oublierRep = (id: number) => { try { localStorage.removeItem(CLE(id)) } catch { /* rien */ } }

export default function Examen({ lang, appel }: { lang: Lang; appel: Appel }) {
  const [vue, setVue] = useState<Vue | null | 'erreur'>(null)
  const [pas, setPas] = useState<Passage | null>(null)
  const [i, setI] = useState(0)
  const [rep, setRep] = useState<number[][]>([])
  const [res, setRes] = useState<{ r: Resultat; p: Passage; rep: number[][] } | null>(null)
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')
  const lire = () => { void appel<Vue>('/app/examen').then((r) => setVue(r.d ?? 'erreur')) }
  useEffect(lire, [])

  const commencer = async (corps: { mode: 'final' } | { mode: 'entrainement'; theme: string }) => {
    setBusy(true); setErr('')
    const r = await appel<Passage>('/app/examen/commencer', { method: 'POST', body: corps })
    setBusy(false)
    if (!r.d) { setErr(r.msg || tx('reseau', lang)); return }
    const deja = lireRep(r.d.id)
    setPas(r.d); setRep(deja); setI(Math.min(deja.filter((x) => x && x.length).length, r.d.questions.length - 1)); setRes(null)
    window.scrollTo(0, 0)
  }
  const choisir = (k: number) => {
    if (!pas) return
    const q = pas.questions[i]
    const cur = rep[i] ?? []
    const nv = q.multi ? (cur.includes(k) ? cur.filter((x) => x !== k) : [...cur, k]) : [k]
    const tout = [...rep]; tout[i] = nv
    setRep(tout); ecrireRep(pas.id, tout)
  }
  const terminer = async () => {
    if (!pas) return
    const manque = pas.questions.some((q, k) => !q.retiree && !(rep[k] && rep[k].length))
    if (manque && !window.confirm(tx('sur', lang))) return
    setBusy(true); setErr('')
    const r = await appel<Resultat>('/app/examen/terminer', { method: 'POST', body: { id: pas.id, reponses: pas.questions.map((_, k) => rep[k] ?? []) } })
    setBusy(false)
    if (!r.d) { setErr(r.msg || tx('reseau', lang)); return }
    oublierRep(pas.id)
    setRes({ r: r.d, p: pas, rep }); setPas(null); lire(); window.scrollTo(0, 0)
  }

  if (vue === null) return <div className="vide">{tx('chargement', lang)}</div>
  if (vue === 'erreur') return <div className="vide">{tx('reseau', lang)}</div>
  if ('indisponible' in vue) return <div className="vide">{vue.message}</div>

  /* ---------- une question ---------- */
  if (pas) {
    const q = pas.questions[i]
    const n = pas.questions.length
    const derniere = i === n - 1
    const choisi = rep[i] ?? []
    return (
      <div className="exa">
        <div className="exa-h"><b>{q.themeNom || (pas.mode === 'final' ? tx('final', lang) : '')}</b><span>{tx('question', lang, { i: i + 1, n })}</span></div>
        <div className="exa-jauge"><i style={{ width: `${Math.round(100 * (i + 1) / n)}%` }} /></div>
        <p className="exa-q">{q.enonce}</p>
        {q.multi && <p className="exa-aide">{tx('plusieurs', lang)}</p>}
        <div className="exa-rep" role={q.multi ? 'group' : 'radiogroup'}>
          {q.choix.map((c, k) => (
            <button key={k} type="button" role={q.multi ? 'checkbox' : 'radio'} aria-checked={choisi.includes(k)} className={'exa-choix' + (choisi.includes(k) ? ' on' : '')} onClick={() => choisir(k)}>{c}</button>
          ))}
        </div>
        {err && <p className="exa-err">{err}</p>}
        {derniere
          ? <button type="button" className="btn-big exa-btn" disabled={busy} onClick={() => void terminer()}>{tx('terminer', lang)}</button>
          : <button type="button" className="btn-big exa-btn" disabled={!q.retiree && !choisi.length} onClick={() => { setI(i + 1); window.scrollTo(0, 0) }}>{tx('suivant', lang)}</button>}
        <div className="exa-pied">
          {i > 0 && <button type="button" className="exa-lien" onClick={() => setI(i - 1)}>‹ {tx('retour', lang)}</button>}
          <span style={{ flex: 1 }} />
          <button type="button" className="exa-lien" onClick={() => { setPas(null); lire() }}>{tx('quitter', lang)}</button>
        </div>
      </div>
    )
  }

  /* ---------- un résultat ---------- */
  if (res) {
    const R = res.r.resultat
    const final = res.r.mode === 'final'
    const relire = [...new Set(R.themes.filter((t) => !t.reussi).flatMap((t) => t.arelire))]
    return (
      <div className="exa">
        <div className="exa-h"><b>{tx('resultat', lang)}{final ? ` · ${tx('final', lang)}` : ''}</b><span className={'exa-st ' + (R.reussi ? 'ok' : 'ko')}>{R.reussi ? tx('reussiT', lang) : tx('pasEncore', lang)}</span></div>
        {final && res.r.etat.reussi && <p className="exa-bravo">{tx('bravo', lang)}</p>}
        {R.themes.map((t) => (
          <div key={t.code} className="exa-th">
            <div><b>{t.nom[lang] || t.nom.fr}</b><small>{tx('score', lang, { b: t.bons, n: t.n })}{t.bloqRatee ? ' · ' + tx('bloq', lang) : ''}</small></div>
            <span className={'exa-st ' + (t.reussi ? 'ok' : 'ko')}>{t.reussi ? tx('reussiT', lang) : tx('refaire', lang)}</span>
          </div>
        ))}
        {final && relire.length > 0 && <p className="exa-src">{tx('relire', lang, { s: relire.join(' · ') })}</p>}
        {!final && R.questions.map((q, k) => {
          const pq = res.p.questions[k]
          if (!pq) return null
          return (
            <div key={k} className={'exa-corr ' + (q.juste ? 'ok' : 'ko')}>
              <div className="exa-corr-h"><span>{k + 1}. {pq.enonce}</span><span className={'exa-st ' + (q.juste ? 'ok' : 'ko')}>{q.juste ? tx('juste', lang) : tx('faux', lang)}</span></div>
              {!q.juste && <p><b>{tx('bonne', lang)} :</b> {q.bonnes.map((b) => pq.choix[b]).join(' · ')}</p>}
              {q.explication && <p className="exa-expl">{q.explication}</p>}
            </div>
          )
        })}
        <button type="button" className="btn-gris" onClick={() => setRes(null)}>{tx('retour', lang)}</button>
      </div>
    )
  }

  /* ---------- l'accueil : examen final, puis l'entraînement par thème ---------- */
  if (!vue.themes.length) return <div className="vide">{tx('vide', lang)}</div>
  const F = vue.final
  const min = Math.max(10, Math.round(F.questions * 0.6))
  return (
    <div className="exa">
      <div className="carte exa-final">
        <h3>{tx('final', lang)}</h3>
        {F.reussi ? <p className="exa-ok">{tx('reussi', lang, { d: jj(F.reussiLe) })}</p>
          : F.peutPasser ? <>
            <p>{tx('nq', lang, { n: F.essaisFaits ? vue.themes.filter((t) => F.aRefaire.includes(t.code)).reduce((s, t) => s + t.questions, 0) : F.questions, m: min })}</p>
            <button type="button" className="btn-big" disabled={busy} onClick={() => void commencer({ mode: 'final' })}>
              {F.enCours ? tx('reprendre', lang) : F.essaisFaits ? tx('essai2', lang, { n: F.aRefaire.length }) : tx('commencer', lang)}
            </button>
          </>
            : F.ouvert && F.essaisFaits >= F.essais ? <p>{tx('epuise', lang)}</p>
              : <p>{tx('ferme', lang)} {tx('nq', lang, { n: F.questions, m: min })}</p>}
        {err && <p className="exa-err">{err}</p>}
      </div>
      <div className="exa-cap">{tx('entrainer', lang)}</div>
      {vue.themes.map((t) => (
        <button key={t.code} type="button" className="exa-th exa-th-b" disabled={busy || !t.questions} onClick={() => void commencer({ mode: 'entrainement', theme: t.code })}>
          <div>
            <b>{t.nom}</b>
            <span className="exa-jauge"><i style={{ width: `${t.meilleur ?? 0}%` }} /></span>
            <small>{!t.questions ? tx('vide', lang) : t.meilleur == null ? tx('pasFait', lang) : tx('meilleur', lang, { p: t.meilleur })}</small>
          </div>
          <span className={'exa-st ' + (t.reussi ? 'ok' : t.meilleur == null ? '' : t.meilleur >= 80 ? 'ok' : 'av')}>{t.reussi ? tx('reussiT', lang) : t.meilleur == null ? '—' : t.meilleur >= 80 ? tx('pret', lang) : tx('revoir', lang)}</span>
        </button>
      ))}
    </div>
  )
}
