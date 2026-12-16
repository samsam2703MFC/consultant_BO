/**
 * L'app d'ouverture du franchisé (PWA, /crm/app/) — client, oct. 2026 : « une
 * fois le contrat signé, un countdown, une app mobile PWA, avec tous les points
 * et l'agenda, type frise historique verticale » ; « design system de la marque,
 * fond crème, minimaliste Apple, touche ruby red » ; « le PWA est relié à un
 * dossier, accès via PIN only ».
 *
 * Une seule adresse ; le code PIN du dossier ouvre une session sur l'appareil
 * (jeton gardé ici, envoyé en X-App-Token ; cookie aussi posé pour le service
 * worker). Deux onglets (client, 6 nov. 2026 : « 1. le rétro-agenda, 2. les compétences à
 * signer via les formations par les formateurs ; bien séparer les paramètres et les agendas ») :
 * Rétro-agenda = Frise (compte à rebours + points dans le temps) · Agenda (mois / semaine) ·
 * Documents (annexes des points) ; Compétences = sa formation (blocs validés et signés par ses
 * formateurs, profil, rapport, attestation — lecture). Les Paramètres (son consultant, rappels,
 * langue, déconnexion) s'ouvrent à part, par le bouton de l'en-tête. Le franchisé coche ses points et
 * leurs étapes : l'équipe le voit dans le CRM (Développement → Countdown).
 * Serveur : formation/src/suivi_franchise/countdown.php (routes /app/*).
 */
import { useEffect, useMemo, useRef, useState } from 'react'
import { LIGNES, LOCALE, RESP, TYPES, t, type Cle, type Lang } from './textes'
import { VueCandidatFormation, type VueC } from '../formation/AppFormation'
import Examen from './Examen'

const API = '../api'
const CLE_JETON = 'atelierby.app.jeton'
const CLE_LANG = 'atelierby.lang'
const COUL: Record<string, string> = { A: '#78554B', D: '#8A847C', F: '#C08A57', C: '#8D1D2C' }

type Sous = { t: string; info: string; ok?: boolean; par?: string; le?: string }
type Point = {
  id: number; n: number; ligne: string; titre: string; type: 'T' | 'R' | 'J'; date: string | null; rec: string[] | null
  resp: string; respNom?: string; statut: 'todo' | 'doing' | 'done'; faitLe: string | null; faitPar: string | null
  note: string; description: string; sous: Sous[]; liens: { l: string; u: string }[]
}
/** « L'Atelier By · Pierre » : le responsable, avec son consultant quand il est nommé. */
const respDe = (p: Point, lang: Lang) => (RESP[p.resp]?.[lang] ?? '') + (p.respNom && p.resp !== 'franchise' ? ' · ' + p.respNom : '')
type Piece = { id: number; nom: string; mime: string; taille: number; q: string }
type Vue = {
  projet: { id: number; nom: string; ouverture: string | null }
  points: Point[]; pieces: Record<string, Piece[]>; moi: string; lang: Lang
  contact: { nom: string; email: string; tel: string }; vapid: string
}
type Etat = 'done' | 'doing' | 'todo' | 'late' | 'undated'

const lire = (k: string) => { try { return localStorage.getItem(k) || '' } catch { return '' } }
const ecrire = (k: string, v: string) => { try { if (v) localStorage.setItem(k, v); else localStorage.removeItem(k) } catch { /* stockage fermé : la session vaut pour l'onglet (cookie) */ } }
const langNav = (): Lang => { const l = lire(CLE_LANG) || navigator.language.slice(0, 2); return l === 'nl' || l === 'en' ? l : 'fr' }

async function appel<T>(chemin: string, opts: { method?: string; body?: unknown } = {}): Promise<{ ok: boolean; code: number; d: T | null; msg: string }> {
  const h: Record<string, string> = {}
  const jeton = lire(CLE_JETON)
  if (jeton) h['X-App-Token'] = jeton
  if (opts.body !== undefined) h['Content-Type'] = 'application/json'
  try {
    const r = await fetch(API + chemin, { method: opts.method ?? 'GET', headers: h, credentials: 'include', body: opts.body !== undefined ? JSON.stringify(opts.body) : undefined })
    const d = await r.json().catch(() => null)
    return { ok: r.ok, code: r.status, d: r.ok ? (d as T) : null, msg: (d && (d.message || d.error)) || '' }
  } catch { return { ok: false, code: 0, d: null, msg: '' } }
}

const pad = (n: number) => String(n).padStart(2, '0')
const isoDe = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
const dateDe = (iso: string) => new Date(iso.slice(0, 10) + 'T12:00:00')
const joursEntre = (a: string, b: string) => Math.round((Date.UTC(+b.slice(0, 4), +b.slice(5, 7) - 1, +b.slice(8, 10)) - Date.UTC(+a.slice(0, 4), +a.slice(5, 7) - 1, +a.slice(8, 10))) / 864e5)
const datesDe = (p: Point, ouv: string | null) => (p.type === 'J' ? (ouv ? [ouv] : []) : p.rec?.length ? p.rec : p.date ? [p.date] : [])
function etatDe(p: Point, ouv: string | null, auj: string): Etat {
  if (p.statut === 'done') return 'done'
  const d = datesDe(p, ouv)
  if (!d.length) return 'undated'
  if (d[d.length - 1] < auj) return 'late'
  return p.statut
}
const LIB_ETAT: Record<Etat, Cle> = { done: 'fait', doing: 'enCours', todo: 'aFaire', late: 'retard', undated: 'aDaterL' }

const Ico = ({ d, cls = 'ico' }: { d: string; cls?: string }) => <svg className={cls} viewBox="0 0 24 24" aria-hidden="true"><path d={d} /></svg>
const I = {
  frise: 'M6 3v18M6 6.5h.01M6 12h.01M6 17.5h.01M10 6.5h10M10 12h7M10 17.5h9',
  cal: 'M5 5h14a1.5 1.5 0 0 1 1.5 1.5v12.5A1.5 1.5 0 0 1 19 20.5H5A1.5 1.5 0 0 1 3.5 19V6.5A1.5 1.5 0 0 1 5 5zM3.5 10h17M8 3v4M16 3v4',
  folder: 'M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z',
  chat: 'M21 12a8 8 0 0 1-11.6 7.1L4 20.5l1.4-4.9A8 8 0 1 1 21 12z',
  reglages: 'M4 7h9M17 7h3M4 17h3M11 17h9M15 5v4M9 15v4',
  comp: 'M12 3l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.4l-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z',
  chevL: 'M15 6l-6 6 6 6', chevR: 'M9 6l6 6-6 6',
  check: 'M5 12.5l4.5 4.5L19 7.5', flag: 'M5 21V4M5 4h11l-2 4 2 4H5',
  file: 'M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8zM14 3v5h5', out: 'M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5',
  task: 'M8 4h8a4 4 0 0 1 4 4v8a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4V8a4 4 0 0 1 4-4zM8.5 12l2.5 2.5 4.5-5',
  rdv: 'M12 7v5l3 2M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z', mail: 'M4 6h16v12H4zM4 7l8 6 8-6', tel: 'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2',
}

/** Lien direct du dossier (« /app/#pin=123456 », envoyé par l'équipe ou lu dans un QR) : connexion d'office, puis le PIN quitte l'adresse. */
const PIN_LIEN = (() => { const m = /[#&]pin=(\d{6})\b/.exec(window.location.hash); return m ? m[1] : '' })()
if (PIN_LIEN) { try { window.history.replaceState(null, '', window.location.pathname + window.location.search) } catch { /* sans historique */ } }

export default function AppOuverture() {
  const [lang, setLangEtat] = useState<Lang>(langNav)
  const [vue, setVue] = useState<Vue | null>(null)
  const [etape, setEtape] = useState<'charge' | 'pin' | 'app'>(() => (PIN_LIEN || lire(CLE_JETON) ? 'charge' : 'pin'))
  const [section, setSection] = useState<'retro' | 'comp' | 'reglages'>('retro')
  const [onglet, setOnglet] = useState<'frise' | 'agenda' | 'docs'>('frise')
  const [detail, setDetail] = useState<number | null>(null)
  const [toast, setToast] = useState('')
  const setLang = (l: Lang) => { setLangEtat(l); ecrire(CLE_LANG, l); document.documentElement.lang = l }
  const montrer = (m: string) => { setToast(m); window.setTimeout(() => setToast(''), 2600) }

  const charger = async () => {
    const r = await appel<Vue>('/app/projet')
    if (r.d) { setVue(r.d); setEtape('app'); if (!lire(CLE_LANG)) setLangEtat(r.d.lang); return true }
    if (r.code === 401) { ecrire(CLE_JETON, ''); setEtape('pin') }
    else if (!vue) { setEtape('pin'); montrer(t('reseau', lang)) }
    return false
  }
  useEffect(() => {
    if (etape !== 'charge') return
    if (!PIN_LIEN) { void charger(); return }
    void (async () => {
      const r = await appel<{ ok: boolean; token: string }>('/app/connexion', { method: 'POST', body: { pin: PIN_LIEN } })
      if (r.d?.token) { ecrire(CLE_JETON, r.d.token); await charger(); return }
      // Lien périmé (nouveau PIN) : une session déjà ouverte reste valable, sinon on demande le code.
      if (!(lire(CLE_JETON) && await charger())) { setEtape('pin'); montrer(r.code === 0 ? t('reseau', lang) : r.msg || t('pinFaux', lang)) }
    })()
  }, [])   // eslint-disable-line react-hooks/exhaustive-deps
  // Relire en revenant sur l'app (l'équipe a pu changer une date) et toutes les 5 minutes.
  useEffect(() => {
    if (etape !== 'app') return
    const on = () => { if (document.visibilityState === 'visible') void charger() }
    document.addEventListener('visibilitychange', on)
    const iv = window.setInterval(on, 5 * 60 * 1000)
    return () => { document.removeEventListener('visibilitychange', on); window.clearInterval(iv) }
  }, [etape])   // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { if ('serviceWorker' in navigator) void navigator.serviceWorker.register('sw.js').catch(() => {}) }, [])

  const majPoint = async (id: number, b: { statut?: string; sousI?: number; ok?: boolean }) => {
    if (!vue) return
    // Optimiste : la coche se voit tout de suite, le serveur renvoie l'état.
    setVue({ ...vue, points: vue.points.map((p) => p.id !== id ? p : b.statut ? { ...p, statut: b.statut as Point['statut'] } : { ...p, sous: p.sous.map((s, i) => (i === b.sousI ? { ...s, ok: b.ok } : s)) }) })
    const r = await appel<Vue & { ok: boolean }>(`/app/points/${id}`, { method: 'POST', body: b })
    if (r.d) setVue(r.d)
    else { montrer(t('nonEnregistre', lang)); void charger() }
  }
  const deconnecter = async () => {
    await appel('/app/deconnexion', { method: 'POST', body: {} })
    ecrire(CLE_JETON, ''); setVue(null); setEtape('pin'); setSection('retro'); setOnglet('frise'); setDetail(null)
  }

  if (etape === 'charge') return <div className="charge">{t('chargement', lang)}</div>
  if (etape === 'pin' || !vue) return <EcranPin lang={lang} setLang={setLang} onOk={async () => { setEtape('charge'); await charger() }} />

  const pt = detail != null ? vue.points.find((p) => p.id === detail) ?? null : null
  const aller = (k: 'retro' | 'comp') => { setSection(k); setDetail(null); window.scrollTo(0, 0) }
  return (
    <div className="ouv">
      <main className="ouv-corps">
        {pt ? <Detail p={pt} vue={vue} lang={lang} onRetour={() => setDetail(null)} onMaj={majPoint} />
          : section === 'reglages' ? <>
            <div className="app-top">
              <button type="button" className="app-retour" onClick={() => setSection('retro')}><Ico d={I.chevL} />{t('retour', lang)}</button>
            </div>
            <h1 className="pg-h">{t('parametres', lang)}</h1>
            <Contact vue={vue} lang={lang} setLang={setLang} onDeconnexion={deconnecter} montrer={montrer} />
          </>
          : <>
            <Tete vue={vue} lang={lang} onReglages={() => { setSection('reglages'); window.scrollTo(0, 0) }} />
            {section === 'retro' ? <>
              <div className="app-seg">
                <div className="seg" role="tablist">
                  {([['frise', 'frise'], ['agenda', 'agenda'], ['docs', 'documents']] as const).map(([k, lib]) => (
                    <button key={k} type="button" role="tab" aria-selected={onglet === k} className={onglet === k ? 'on' : ''} onClick={() => { setOnglet(k); window.scrollTo(0, 0) }}>{t(lib, lang)}</button>
                  ))}
                </div>
              </div>
              {onglet === 'frise' ? <Frise vue={vue} lang={lang} onOuvrir={setDetail} />
                : onglet === 'agenda' ? <Agenda vue={vue} lang={lang} onOuvrir={setDetail} />
                  : <Documents vue={vue} lang={lang} onOuvrir={setDetail} />}
            </> : <Competences lang={lang} />}
          </>}
      </main>
      {!pt && section !== 'reglages' && (
        <nav className="tabs tabs-2" aria-label={t('appNom', lang)}>
          {([['retro', I.frise, 'retroAgenda'], ['comp', I.comp, 'competences']] as const).map(([k, ic, lib]) => (
            <button key={k} type="button" className={'tab' + (section === k ? ' on' : '')} aria-current={section === k ? 'page' : undefined} onClick={() => aller(k)}>
              <Ico d={ic} />{t(lib, lang)}
            </button>
          ))}
        </nav>
      )}
      {toast && <div className="toast" role="status">{toast}</div>}
    </div>
  )
}

/* ---------- Compétences : sa formation, validée et signée par ses formateurs (lecture) ---------- */
function Competences({ lang }: { lang: Lang }) {
  const [v, setV] = useState<(VueC & { tok: string }) | { vide: true } | null | 'erreur'>(null)
  // Deux sous-onglets (26 nov. 2026) : la formation (blocs signés par les formateurs) et l'examen théorique.
  const [sous, setSous] = useState<'formation' | 'examen'>(() => (lire('atelierby.app.competences') === 'examen' ? 'examen' : 'formation'))
  useEffect(() => {
    void appel<(VueC & { tok: string }) | { vide: true }>('/app/formation').then((r) => setV(r.d ?? 'erreur'))
  }, [])
  const choisir = (s: 'formation' | 'examen') => { setSous(s); ecrire('atelierby.app.competences', s); window.scrollTo(0, 0) }
  const seg = (
    <div className="app-seg">
      <div className="seg" role="tablist">
        {([['formation', 'formations'], ['examen', 'examenTheorique']] as const).map(([k, lib]) => (
          <button key={k} type="button" role="tab" aria-selected={sous === k} className={sous === k ? 'on' : ''} onClick={() => choisir(k)}>{t(lib, lang)}</button>
        ))}
      </div>
    </div>
  )
  if (sous === 'examen') return <>{seg}<Examen lang={lang} appel={appel} /></>
  if (v === null) return <>{seg}<div className="vide">{t('chargement', lang)}</div></>
  if (v === 'erreur') return <>{seg}<div className="vide">{t('reseau', lang)}</div></>
  if ('vide' in v) return <>{seg}<div className="vide">{t('formationVide', lang)}</div></>
  return <>{seg}<VueCandidatFormation vue={v} lang={lang === 'nl' ? 'nl' : 'fr'} tok={v.tok} entete={null} /></>
}

/* ---------- Connexion : le code PIN du dossier ---------- */
function EcranPin({ lang, setLang, onOk }: { lang: Lang; setLang: (l: Lang) => void; onOk: () => void }) {
  const [pin, setPin] = useState('')
  const [err, setErr] = useState('')
  const [busy, setBusy] = useState(false)
  const [focus, setFocus] = useState(false)
  const champ = useRef<HTMLInputElement | null>(null)
  useEffect(() => { champ.current?.focus() }, [])
  const valider = async (code = pin) => {
    if (code.length !== 6 || busy) return
    setBusy(true); setErr('')
    const r = await appel<{ ok: boolean; token: string }>('/app/connexion', { method: 'POST', body: { pin: code } })
    setBusy(false)
    if (r.d?.token) { ecrire(CLE_JETON, r.d.token); onOk(); return }
    setPin('')
    setErr(r.code === 401 && r.msg === 'Code PIN inconnu.' ? t('pinFaux', lang) : r.code === 0 ? t('reseau', lang) : r.msg || t('pinFaux', lang))
    champ.current?.focus()
  }
  return (
    <form className="pin" onSubmit={(e) => { e.preventDefault(); void valider() }}>
      <img className="pin-logo" src="../img/logo.png" alt="L'Atelier By" />
      <div>
        <h1>{t('appNom', lang)}</h1>
        <p>{t('pinAide', lang)}</p>
      </div>
      <label className="pin-cases" aria-label={t('pinTitre', lang)}>
        {Array.from({ length: 6 }, (_, i) => <span key={i} className={'pin-case' + (i < pin.length ? ' plein' : '') + (focus && i === Math.min(pin.length, 5) ? ' on' : '')} />)}
        <input ref={champ} type="tel" inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={pin} disabled={busy}
          onFocus={() => setFocus(true)} onBlur={() => setFocus(false)}
          onChange={(e) => { const v = e.target.value.replace(/\D/g, '').slice(0, 6); setPin(v); setErr(''); if (v.length === 6) void valider(v) }} />
      </label>
      <div className="pin-err" role="alert">{err}</div>
      <button type="submit" className="btn-big" disabled={pin.length !== 6 || busy}>{busy ? t('chargement', lang) : t('pinOuvrir', lang)}</button>
      <div className="langs" role="group" aria-label={t('langue', lang)}>
        {(['fr', 'nl', 'en'] as Lang[]).map((l) => <button key={l} type="button" className={l === lang ? 'on' : ''} onClick={() => setLang(l)}>{l.toUpperCase()}</button>)}
      </div>
    </form>
  )
}

/* ---------- En-tête commun ---------- */
function Tete({ vue, lang, onReglages }: { vue: Vue; lang: Lang; onReglages: () => void }) {
  return (
    <div className="app-top">
      <img className="app-ic" src="../img/icone-192.png" alt="" />
      <div className="app-t"><b>{vue.projet.nom}</b><span>{t('appNom', lang)}</span></div>
      <button type="button" className="avatar" aria-label={t('parametres', lang)} title={t('parametres', lang)} onClick={onReglages}><Ico d={I.reglages} /></button>
    </div>
  )
}

/* ---------- Frise : compte à rebours + points dans le temps ---------- */
function Frise({ vue, lang, onOuvrir }: { vue: Vue; lang: Lang; onOuvrir: (id: number) => void }) {
  const [mode, setMode] = useState<'mois' | 'ligne'>('mois')
  const [ouverts, setOuverts] = useState<Record<string, boolean>>({})
  const [now, setNow] = useState(() => Date.now())
  useEffect(() => { const iv = window.setInterval(() => setNow(Date.now()), 1000); return () => window.clearInterval(iv) }, [])
  const auj = isoDe(new Date(now))
  const ouv = vue.projet.ouverture
  const loc = LOCALE[lang]
  const etats = useMemo(() => new Map(vue.points.map((p) => [p.id, etatDe(p, ouv, auj)])), [vue.points, ouv, auj])
  const faits = vue.points.filter((p) => etats.get(p.id) === 'done').length
  const retards = vue.points.filter((p) => etats.get(p.id) === 'late').length
  const adater = vue.points.filter((p) => etats.get(p.id) === 'undated').length
  const pct = Math.round(100 * faits / Math.max(1, vue.points.length))

  // Compte à rebours jusqu'à l'ouverture (minuit, heure du téléphone).
  let cd: JSX.Element
  if (!ouv) cd = <div className="cd"><div className="cd-k">{t('ouverture', lang)}</div><div className="cd-big petit">{t('sansDate', lang)}</div></div>
  else {
    const j = joursEntre(auj, ouv)
    const reste = Math.max(0, new Date(ouv + 'T00:00:00').getTime() - now)
    const d = Math.floor(reste / 864e5), h = Math.floor(reste / 36e5) % 24, m = Math.floor(reste / 6e4) % 60, s = Math.floor(reste / 1e3) % 60
    const od = dateDe(ouv)
    cd = (
      <div className="cd">
        <div className="cd-k">{j > 0 ? t('ouvertureDans', lang) : j === 0 ? t('ouvertureAujourdhui', lang) : t('ouvertureFaite', lang)}</div>
        <div className="cd-row">
          <div className="cd-big">{j === 0 ? <span>J</span> : <><span>J</span>{j > 0 ? `-${j}` : `+${-j}`}</>}</div>
          <div className="cd-date"><b>{od.toLocaleDateString(loc, { weekday: 'long' })}</b>{od.toLocaleDateString(loc, { day: 'numeric', month: 'long', year: 'numeric' })}</div>
        </div>
        {j > 0 && (
          <div className="cd-units">
            {([[d, 'jours'], [h, 'heures'], [m, 'minutes'], [s, 'secondes']] as const).map(([v, k]) => <div key={k} className="cd-u"><b>{pad(v)}</b><span>{t(k, lang)}</span></div>)}
          </div>
        )}
      </div>
    )
  }

  // Une entrée par date (une réunion de chantier chaque samedi = autant d'entrées).
  type Entree = { p: Point; d: string | null; occ: number }
  const entrees: Entree[] = []
  for (const p of vue.points) {
    const ds = datesDe(p, ouv)
    if (!ds.length) entrees.push({ p, d: null, occ: 0 })
    else ds.forEach((d, i) => entrees.push({ p, d, occ: i }))
  }
  entrees.sort((a, b) => (a.d ?? '9999') < (b.d ?? '9999') ? -1 : (a.d ?? '9999') > (b.d ?? '9999') ? 1 : a.p.type === 'J' ? 1 : b.p.type === 'J' ? -1 : a.p.n - b.p.n)

  const groupes: { k: string; titre: string; items: Entree[] }[] = []
  if (mode === 'mois') {
    for (const e of entrees) {
      const k = e.d ? e.d.slice(0, 7) : 'x'
      let g = groupes.find((x) => x.k === k)
      if (!g) { g = { k, titre: e.d ? dateDe(e.d).toLocaleDateString(loc, { month: 'long', year: 'numeric' }) : t('aDaterL', lang), items: [] }; groupes.push(g) }
      g.items.push(e)
    }
  } else {
    for (const l of ['A', 'D', 'F', 'C']) {
      const items = entrees.filter((e) => e.p.ligne === l)
      if (items.length) groupes.push({ k: l, titre: LIGNES[l][lang], items })
    }
  }

  const ligneEntree = (e: Entree, i: number) => {
    const p = e.p
    const et = etats.get(p.id)!
    const passe = e.d != null && e.d < auj
    const jalon = p.type === 'J'
    const dd = e.d ? dateDe(e.d) : null
    return (
      <li key={p.id + ':' + e.occ + ':' + i} className={`fi e-${et}${passe ? ' passe' : ''}${jalon ? ' jalon' : ''}`}>
        <div className="fi-d">{dd ? <><b>{dd.getDate()}</b><span>{dd.toLocaleDateString(loc, { month: 'short' }).replace('.', '')}</span></> : <span>—</span>}</div>
        <div className="fi-n"><span className={'node' + (p.type === 'R' ? ' rdv' : '')}>{jalon && <Ico d={I.flag} />}</span></div>
        <button type="button" className="fi-c" onClick={() => onOuvrir(p.id)}>
          <span className="fi-t">{p.titre}{p.rec && p.rec.length > 1 ? ` · ${e.occ + 1}/${p.rec.length}` : ''}</span>
          {!jalon && (
            <span className="fi-m">
              <span className="phb" style={{ ['--c' as string]: COUL[p.ligne] }}>{LIGNES[p.ligne]?.[lang] ?? p.ligne}</span>
              <span className="fi-r">{respDe(p, lang)}{p.type === 'R' ? ' · ' + TYPES.R[lang] : ''}</span>
              <span className={'stb st-' + et}>{t(LIB_ETAT[et], lang)}</span>
            </span>
          )}
        </button>
      </li>
    )
  }

  return (
    <>
      {cd}
      <div className="pg">
        <div className="pg-top">{t('pointsFaits', lang)}<span>{faits} / {vue.points.length} · {pct} %</span></div>
        <span className="bar"><i style={{ width: `${pct}%` }} /></span>
        {(retards > 0 || adater > 0) && (
          <div className="pg-tags">
            {retards > 0 && <span className="tag retard">{retards} {t('enRetard', lang)}</span>}
            {adater > 0 && <span className="tag adater">{adater} {t('aDater', lang)}</span>}
          </div>
        )}
      </div>
      <div className="fr-head">
        <h2>{t('frise', lang)}</h2>
        <div className="seg" role="group">
          <button type="button" className={mode === 'mois' ? 'on' : ''} onClick={() => setMode('mois')}>{t('mois', lang)}</button>
          <button type="button" className={mode === 'ligne' ? 'on' : ''} onClick={() => setMode('ligne')}>{t('ligne', lang)}</button>
        </div>
      </div>
      <ol className="fr">
        {groupes.map((g) => {
          // Les points faits d'un mois passé se replient : la frise montre d'abord ce qui reste.
          const moisPasse = mode === 'mois' && g.k !== 'x' && g.k < auj.slice(0, 7)
          const faitsG = g.items.filter((e) => etats.get(e.p.id) === 'done')
          const replie = moisPasse && faitsG.length > 0 && !ouverts[g.k]
          const visibles = replie ? g.items.filter((e) => etats.get(e.p.id) !== 'done') : g.items
          const nFaits = new Set(g.items.filter((e) => etats.get(e.p.id) === 'done').map((e) => e.p.id)).size
          const nTous = new Set(g.items.map((e) => e.p.id)).size
          let aujPose = false
          return (
            <li key={g.k} style={{ listStyle: 'none' }}>
              <div className="fr-g"><span>{g.titre}</span><span>{nFaits} / {nTous}</span></div>
              <ol style={{ listStyle: 'none', margin: 0, padding: 0 }}>
                {moisPasse && faitsG.length > 0 && (
                  <li style={{ listStyle: 'none' }}>
                    <button type="button" className="fi-bucket" aria-expanded={!replie} onClick={() => setOuverts((o) => ({ ...o, [g.k]: !o[g.k] }))}>
                      <Ico d={I.check} /><span>{t('faitsCaches', lang, { n: new Set(faitsG.map((e) => e.p.id)).size })}</span><Ico cls="ico chev" d={I.chevR} />
                    </button>
                  </li>
                )}
                {visibles.map((e, i) => {
                  const avant = mode === 'mois' && !aujPose && e.d != null && e.d >= auj && g.k === auj.slice(0, 7)
                  if (avant) aujPose = true
                  return [
                    avant ? <li key={'auj' + g.k} className="today-l" style={{ listStyle: 'none' }}>{t('aujourdhui', lang)}<i /></li> : null,
                    ligneEntree(e, i),
                  ]
                })}
              </ol>
            </li>
          )
        })}
      </ol>
    </>
  )
}

/* ---------- Agenda : mois ou semaine ---------- */
function Agenda({ vue, lang, onOuvrir }: { vue: Vue; lang: Lang; onOuvrir: (id: number) => void }) {
  const auj = isoDe(new Date())
  const ouv = vue.projet.ouverture
  const loc = LOCALE[lang]
  const [mode, setMode] = useState<'mois' | 'semaine'>('mois')
  const [curseur, setCurseur] = useState(() => dateDe(auj))
  const [sel, setSel] = useState<string | null>(auj)
  const parJour = useMemo(() => {
    const m = new Map<string, Point[]>()
    for (const p of vue.points) for (const d of datesDe(p, ouv)) { const l = m.get(d) ?? []; l.push(p); m.set(d, l) }
    return m
  }, [vue.points, ouv])
  const lundi = (d: Date) => { const x = new Date(d); x.setDate(x.getDate() - ((x.getDay() + 6) % 7)); return x }
  const jours: Date[] = []
  if (mode === 'mois') {
    const debut = lundi(new Date(curseur.getFullYear(), curseur.getMonth(), 1, 12))
    for (let i = 0; i < 42; i++) { const d = new Date(debut); d.setDate(debut.getDate() + i); jours.push(d) }
    while (jours.length > 35 && jours[jours.length - 7].getMonth() !== curseur.getMonth()) jours.splice(-7)
  } else {
    const debut = lundi(curseur)
    for (let i = 0; i < 7; i++) { const d = new Date(debut); d.setDate(debut.getDate() + i); jours.push(d) }
  }
  const bouger = (n: number) => { const d = new Date(curseur); if (mode === 'mois') d.setMonth(d.getMonth() + n, 1); else d.setDate(d.getDate() + 7 * n); setCurseur(d); setSel(null) }
  const titre = mode === 'mois' ? curseur.toLocaleDateString(loc, { month: 'long', year: 'numeric' })
    : `${jours[0].toLocaleDateString(loc, { day: 'numeric', month: 'short' })} – ${jours[6].toLocaleDateString(loc, { day: 'numeric', month: 'short', year: 'numeric' })}`
  const point = (iso: string) => {
    const l = parJour.get(iso) ?? []
    return l.slice(0, 3).map((p, i) => {
      const e = etatDe(p, ouv, auj)
      return <i key={i} className={'dot' + (p.type === 'R' ? ' rdv' : '') + (e === 'done' ? ' done' : e === 'late' ? ' late' : '')} />
    })
  }
  // La liste sous le calendrier : le jour choisi, sinon toute la période affichée.
  const periode = sel ? [sel] : jours.filter((d) => mode === 'semaine' || d.getMonth() === curseur.getMonth()).map(isoDe)
  const avec = periode.filter((d) => parJour.has(d))
  const dows = Array.from({ length: 7 }, (_, i) => new Date(2024, 0, 1 + i, 12).toLocaleDateString(loc, { weekday: 'short' }).replace('.', ''))
  return (
    <>
      <div className="ag-top">
        <h2>{t('agenda', lang)}</h2>
        <div className="seg" role="group">
          <button type="button" className={mode === 'semaine' ? 'on' : ''} onClick={() => { setMode('semaine'); setCurseur(dateDe(sel ?? auj)) }}>{t('semaine', lang)}</button>
          <button type="button" className={mode === 'mois' ? 'on' : ''} onClick={() => setMode('mois')}>{t('mois', lang)}</button>
        </div>
      </div>
      <div className="ag-nav">
        <b>{titre}</b>
        <div>
          <button type="button" className="nav-b" aria-label="‹" onClick={() => bouger(-1)}><Ico d={I.chevL} /></button>
          <button type="button" className="nav-b" aria-label="›" onClick={() => bouger(1)}><Ico d={I.chevR} /></button>
        </div>
      </div>
      {mode === 'mois' && <div className="ag-grid">{dows.map((d) => <div key={d} className="ag-dow">{d}</div>)}</div>}
      <div className={mode === 'mois' ? 'ag-grid' : 'ag-grid ag-week'}>
        {jours.map((d) => {
          const iso = isoDe(d)
          const cls = 'ag-day' + (mode === 'mois' && d.getMonth() !== curseur.getMonth() ? ' hors' : '') + (iso === auj ? ' today' : '') + (iso === sel ? ' sel' : '') + (iso === ouv ? ' ouv' : '')
          return (
            <button key={iso} type="button" className={cls} onClick={() => setSel(sel === iso ? null : iso)}>
              {mode === 'semaine' && <small>{d.toLocaleDateString(loc, { weekday: 'short' }).replace('.', '')}</small>}
              <b>{d.getDate()}</b><span className="dots">{point(iso)}</span>
            </button>
          )
        })}
      </div>
      <div className="ag-list">
        {avec.length === 0 && <div className="vide" style={{ padding: '14px 0' }}>{t(sel ? 'rienCeJour' : 'rienCeMois', lang)}</div>}
        {avec.map((d) => (
          <div key={d}>
            <div className={'ag-dh' + (d === auj ? ' auj' : '')}>{dateDe(d).toLocaleDateString(loc, { weekday: 'long', day: 'numeric', month: 'long' })}{d === auj ? ' · ' + t('aujourdhui', lang) : ''}</div>
            {(parJour.get(d) ?? []).map((p) => {
              const e = etatDe(p, ouv, auj)
              return (
                <button key={p.id} type="button" className="ag-it" onClick={() => onOuvrir(p.id)}>
                  <span className={'ag-ic' + (p.type === 'R' ? ' rdv' : p.type === 'J' ? ' jalon' : '')}><Ico d={p.type === 'R' ? I.rdv : p.type === 'J' ? I.flag : I.task} /></span>
                  <span style={{ minWidth: 0 }}><span className="ag-t">{p.titre}</span><span className="ag-m">{LIGNES[p.ligne]?.[lang]} · {respDe(p, lang)}</span></span>
                  <span className={'stb st-' + e}>{t(LIB_ETAT[e], lang)}</span>
                </button>
              )
            })}
          </div>
        ))}
      </div>
    </>
  )
}

/* ---------- Détail d'un point ---------- */
function Detail({ p, vue, lang, onRetour, onMaj }: { p: Point; vue: Vue; lang: Lang; onRetour: () => void; onMaj: (id: number, b: { statut?: string; sousI?: number; ok?: boolean }) => void }) {
  const auj = isoDe(new Date())
  const ouv = vue.projet.ouverture
  const loc = LOCALE[lang]
  const e = etatDe(p, ouv, auj)
  const ds = datesDe(p, ouv)
  const pieces = vue.pieces[String(p.id)] ?? []
  useEffect(() => { window.scrollTo(0, 0) }, [p.id])
  useEffect(() => {
    const k = (ev: KeyboardEvent) => { if (ev.key === 'Escape') onRetour() }
    window.addEventListener('keydown', k)
    return () => window.removeEventListener('keydown', k)
  }, [onRetour])
  const faitLe = p.faitLe ? new Date(p.faitLe.replace(' ', 'T')).toLocaleDateString(loc, { day: 'numeric', month: 'long' }) : ''
  return (
    <>
      <div className="dt-top">
        <button type="button" className="dt-back" onClick={onRetour}><Ico d={I.chevL} />{t('retour', lang)}</button>
        <span className="dt-no">#{p.n}</span>
      </div>
      <div className="dt" style={{ paddingBottom: p.type === 'J' ? 24 : 96 }}>
        <div className="dt-badges">
          <span className="phb" style={{ ['--c' as string]: COUL[p.ligne] }}>{LIGNES[p.ligne]?.[lang]}</span>
          <span className={'stb st-' + e}>{t(LIB_ETAT[e], lang)}</span>
        </div>
        <h1>{p.titre}</h1>
        <dl>
          <dt>{ds.length > 1 ? t('dates', lang) : t('date', lang)}</dt>
          <dd>{ds.length ? ds.map((d) => dateDe(d).toLocaleDateString(loc, { weekday: 'short', day: 'numeric', month: 'long' })).join(' · ') : t('aDaterL', lang)}
            {ouv && ds.length === 1 && ds[0] !== ouv ? <span style={{ color: 'var(--ink3)' }}> · J-{joursEntre(ds[0], ouv)}</span> : null}</dd>
          <dt>{t('responsable', lang)}</dt><dd>{respDe(p, lang)}</dd>
          <dt>{t('statut', lang)}</dt><dd>{t(LIB_ETAT[e], lang)}{p.statut === 'done' && p.faitPar ? ` · ${t('faitLe', lang, { d: faitLe, qui: p.faitPar })}` : ''}</dd>
          {p.note && <><dt>{t('note', lang)}</dt><dd>{p.note}</dd></>}
        </dl>
        {p.description && <div className="dt-sec"><h2>{t('description', lang)}</h2><p>{p.description}</p></div>}
        {p.sous.length > 0 && (
          <div className="dt-sec">
            <h2><span>{t('sousTaches', lang)}</span><span>{p.sous.filter((s) => s.ok).length} / {p.sous.length}</span></h2>
            {p.sous.map((s, i) => (
              <button key={i} type="button" className={'sub' + (s.ok ? ' ok' : '')} aria-pressed={!!s.ok} onClick={() => onMaj(p.id, { sousI: i, ok: !s.ok })}>
                <span className="box"><Ico d={I.check} /></span>
                <span><b>{s.t}</b>{s.info && <span>{s.info}</span>}</span>
              </button>
            ))}
          </div>
        )}
        {p.liens.length > 0 && (
          <div className="dt-sec">
            <h2>{t('liens', lang)}</h2>
            {p.liens.map((l, i) => <a key={i} className="piece" href={l.u} target="_blank" rel="noreferrer"><Ico d={I.out} /><span>{l.l}</span></a>)}
          </div>
        )}
        {pieces.length > 0 && (
          <div className="dt-sec">
            <h2>{t('annexes', lang)}</h2>
            {pieces.map((f) => <a key={f.id} className="piece" href={`${API}/app/pieces/${f.id}?${f.q}`} target="_blank" rel="noreferrer"><Ico d={I.file} /><span>{f.nom}</span><small>{taille(f.taille)}</small></a>)}
          </div>
        )}
      </div>
      {p.type !== 'J' && (
        <div className="dt-foot">
          {p.statut === 'done'
            ? <button type="button" className="btn-big fait" onClick={() => onMaj(p.id, { statut: 'todo' })}><Ico d={I.check} />{t('fait', lang)} · {t('annuler', lang)}</button>
            : <button type="button" className="btn-big" onClick={() => onMaj(p.id, { statut: 'done' })}><Ico d={I.check} />{t('marquerFait', lang)}</button>}
        </div>
      )}
    </>
  )
}
const taille = (n: number) => (n > 1048576 ? `${(n / 1048576).toFixed(1)} Mo` : `${Math.max(1, Math.round(n / 1024))} Ko`)

/* ---------- Documents : les annexes de tous les points ---------- */
function Documents({ vue, lang, onOuvrir }: { vue: Vue; lang: Lang; onOuvrir: (id: number) => void }) {
  const avec = vue.points.filter((p) => (vue.pieces[String(p.id)] ?? []).length > 0)
  return (
    <>
      {avec.length === 0 && <div className="vide">{t('aucunDoc', lang)}</div>}
      {avec.map((p) => (
        <div key={p.id} className="doc-g">
          <h3><button type="button" onClick={() => onOuvrir(p.id)} style={{ border: 0, background: 'none', padding: 0, color: 'inherit', font: 'inherit' }}>{p.titre} ›</button></h3>
          {(vue.pieces[String(p.id)] ?? []).map((f) => <a key={f.id} className="piece" href={`${API}/app/pieces/${f.id}?${f.q}`} target="_blank" rel="noreferrer"><Ico d={I.file} /><span>{f.nom}</span><small>{taille(f.taille)}</small></a>)}
        </div>
      ))}
    </>
  )
}

/* ---------- Contact, rappels, langue, déconnexion ---------- */
const b64 = (s: string) => { const p = '='.repeat((4 - (s.length % 4)) % 4); const r = atob((s + p).replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from(r, (c) => c.charCodeAt(0)) }
function Contact({ vue, lang, setLang, onDeconnexion, montrer }: { vue: Vue; lang: Lang; setLang: (l: Lang) => void; onDeconnexion: () => void; montrer: (m: string) => void }) {
  const [push, setPush] = useState<'on' | 'off' | 'ios' | 'refus' | 'indispo'>('off')
  const ios = /iPhone|iPad/.test(navigator.userAgent)
  const installee = window.matchMedia?.('(display-mode: standalone)').matches || (navigator as unknown as { standalone?: boolean }).standalone === true
  useEffect(() => {
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !vue.vapid) { setPush(ios && !installee ? 'ios' : 'indispo'); return }
    if (typeof Notification !== 'undefined' && Notification.permission === 'denied') { setPush('refus'); return }
    void navigator.serviceWorker.ready.then((r) => r.pushManager.getSubscription()).then((s) => setPush(s ? 'on' : 'off')).catch(() => {})
  }, [])   // eslint-disable-line react-hooks/exhaustive-deps
  const activer = async () => {
    try {
      const perm = await Notification.requestPermission()
      if (perm !== 'granted') { setPush('refus'); return }
      const reg = await navigator.serviceWorker.ready
      const sub = (await reg.pushManager.getSubscription()) ?? await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64(vue.vapid) })
      const r = await appel('/app/push', { method: 'POST', body: { endpoint: sub.endpoint } })
      if (r.ok) { setPush('on'); montrer(t('enregistre', lang)) } else montrer(t('nonEnregistre', lang))
    } catch { montrer(t('nonEnregistre', lang)) }
  }
  const sousTitre = push === 'on' ? t('rappelsOn', lang) : push === 'ios' ? t('rappelsIos', lang) : push === 'refus' ? t('rappelsRefus', lang) : push === 'indispo' ? t('rappelsIndispo', lang) : ''
  return (
    <>
      <div className="carte">
        <p>{t('votreContact', lang)}</p>
        <h3>{vue.contact.nom}</h3>
        {vue.contact.email && <a className="btn-big" style={{ textDecoration: 'none' }} href={`mailto:${vue.contact.email}?subject=${encodeURIComponent(vue.projet.nom)}`}><Ico d={I.mail} />{t('ecrire', lang)}</a>}
        {vue.contact.tel && <a className="btn-gris" href={`tel:${vue.contact.tel.replace(/\s/g, '')}`}><Ico d={I.tel} />{t('appeler', lang)}</a>}
      </div>
      <div className="carte">
        <div className="reglage">
          <div><b>{t('rappels', lang)}</b>{sousTitre && <span>{sousTitre}</span>}</div>
          {(push === 'on' || push === 'off') && <button type="button" className={'inter' + (push === 'on' ? ' on' : '')} role="switch" aria-checked={push === 'on'} aria-label={t('rappels', lang)} onClick={() => { if (push === 'off') void activer() }} />}
        </div>
      </div>
      <div className="carte">
        <div className="reglage">
          <div><b>{t('langue', lang)}</b></div>
          <div className="langs" role="group" style={{ flex: '0 0 auto' }}>
            {(['fr', 'nl', 'en'] as Lang[]).map((l) => <button key={l} type="button" className={l === lang ? 'on' : ''} onClick={() => setLang(l)}>{l.toUpperCase()}</button>)}
          </div>
        </div>
        <button type="button" className="btn-gris" onClick={onDeconnexion}>{t('deconnexion', lang)}</button>
      </div>
    </>
  )
}
