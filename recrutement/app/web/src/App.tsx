import { useCallback, useEffect, useState } from 'react'
import { api, ApiError, setUnauthorizedHandler } from './lib/api'
import { RUBY, MUT } from './lib/theme'
import type { Bootstrap } from './lib/types'
import { asLang, setLang, takePreLoginChoice, useT, type Lang } from './lib/i18n'
import Header from './components/Header'
import LoginScreen from './components/LoginScreen'
import ChoosePassword from './components/ChoosePassword'
import PublicForm from './components/PublicForm'
import Footer from './components/Footer'
import Dashboard from './views/Dashboard'
import Parcours from './views/Parcours'
import Videos from './views/Videos'
import Emplacement from './views/Emplacement'
import Investors from './views/Investors'
import Documents, { DocumentsProjet } from './views/Documents'
import Profile from './views/Profile'

export type View =
  | 'dashboard' | 'parcours' | 'videos' | 'map'
  | 'investisseurs' | 'documents' | 'profil'

export default function App() {
  const [data, setData] = useState<Bootstrap | null>(null)
  const [error, setError] = useState(false)
  const [needLogin, setNeedLogin] = useState(false)
  // Arrivée par lien direct sur un compte sans mot de passe : on lui propose
  // d'en choisir un, sans l'y obliger (voir ChoosePassword).
  const [choosePw, setChoosePw] = useState(false)
  // Jeton d'un questionnaire public, lu une fois à l'ouverture de la page.
  const [publicForm] = useState(() => /[#&]q=([^&]+)/.exec(window.location.hash)?.[1] ?? '')
  const [view, setView] = useState<View>('dashboard')
  // Profil en surcouche : identité, réponses, documents — ouvert depuis le header.
  const [profilOpen, setProfilOpen] = useState(false)
  const T = useT()

  const load = useCallback(async () => {
    try {
      setError(false); setNeedLogin(false)
      let d = await api.bootstrap()
      // Langue choisie d'un clic sur l'écran de connexion : elle devient celle
      // de la fiche (puis le dossier est relu, traduit dans cette langue).
      const wanted = takePreLoginChoice()
      if (wanted && wanted !== asLang(d.candidate?.lang)) {
        try { await api.setLang(wanted); d = await api.bootstrap() } catch { /* la fiche garde sa langue */ }
      }
      // Connecté, la langue est celle de la fiche du candidat (le CRM lui
      // écrit dans celle-là) ; on la retient aussi sur l'appareil pour que
      // l'écran de connexion de la prochaine visite parle déjà la sienne.
      if (d.candidate?.lang) setLang(asLang(d.candidate.lang))
      setData(d)
    } catch (e) {
      if (e instanceof ApiError && e.status === 401) setNeedLogin(true)
      else setError(true)
    }
  }, [])

  useEffect(() => {
    // Deeplink « avec mot de passe » des e-mails d'étape :
    // #form=<id>&u=<email>&k=<mot de passe> connecte le candidat tout seul,
    // puis le questionnaire s'ouvre (le #form=… reste, u/k sont retirés de
    // l'URL immédiatement pour ne pas laisser le mot de passe dans la barre
    // d'adresse ni l'historique).
    const h = window.location.hash
    // Lien direct des e-mails (#acces=<jeton>) : un clic connecte, sans mot de
    // passe ni code à recopier. Le jeton quitte l'URL aussitôt — il ne doit
    // rester ni dans la barre d'adresse ni dans l'historique.
    const ma = /[#&]acces=([^&]+)/.exec(h)
    if (ma) {
      const cleaned = '#' + h.slice(1).split('&').filter((p) => !/^acces=/.test(p)).join('&')
      window.history.replaceState(null, '', window.location.pathname + window.location.search + (cleaned === '#' ? '' : cleaned))
      api.linkLogin(decodeURIComponent(ma[1]))
        .then((r) => { if (r.needsPassword) setChoosePw(true); return load() })
        .catch(() => load())   // lien expiré : écran de connexion classique
      return
    }
    const mu = /[#&]u=([^&]+)/.exec(h)
    const mk = /[#&]k=([^&]+)/.exec(h)
    if (mu && mk) {
      const cleaned = '#' + h.slice(1).split('&').filter((p) => !/^[uk]=/.test(p)).join('&')
      window.history.replaceState(null, '', window.location.pathname + window.location.search + (cleaned === '#' ? '' : cleaned))
      api.login(decodeURIComponent(mu[1]), decodeURIComponent(mk[1]))
        .then(() => load())
        .catch(() => load())   // identifiants périmés : écran de connexion classique
      return
    }
    load()
  }, [load])

  // Session expirée pendant l'utilisation (onglet resté ouvert) : n'importe
  // quel appel API en 401 ramène l'écran de connexion, au lieu de laisser des
  // sections se vider ou afficher des messages trompeurs.
  useEffect(() => {
    setUnauthorizedHandler(() => setNeedLogin(true))
    return () => setUnauthorizedHandler(null)
  }, [])

  // Scroll-spy : en page unique, le menu du header suit la section visible.
  useEffect(() => {
    if (!data) return
    const ids = ['dashboard', 'parcours', 'map', 'videos', 'investisseurs']
    const obs = new IntersectionObserver((entries) => {
      const hit = entries.filter((e) => e.isIntersecting)
        .sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)[0]
      if (hit) setView(hit.target.id.replace('sec-', '') as View)
    }, { rootMargin: '-30% 0px -60% 0px' })
    ids.forEach((id) => { const el = document.getElementById('sec-' + id); if (el) obs.observe(el) })
    return () => obs.disconnect()
  }, [data])

  // Questionnaire public (#q=<jeton>) : page à part, rendue AVANT tout le
  // reste — pas de session à charger, rien à demander au candidat.
  if (publicForm) return <PublicForm token={publicForm} />
  if (needLogin) return <LoginScreen onDone={load} />

  // Espace « one page » : toutes les sections vivent sur la même page, la
  // navigation fait défiler jusqu'à l'ancre demandée au lieu de changer d'écran.
  const nav = (v: View) => {
    setView(v)
    // Profil et documents ne sont plus des sections de la page : ils vivent
    // dans la surcouche « utilisateur », ouverte depuis le header.
    if (v === 'profil' || v === 'documents') { setProfilOpen(true); return }
    try {
      const el = document.getElementById('sec-' + v)
      if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' })
      else window.scrollTo({ top: 0, behavior: 'smooth' })
    } catch { /* ignore */ }
  }

  const goDash = () => nav('dashboard')

  /* Sélecteur de langue du bandeau : enregistré sur la fiche AVANT de changer
   * l'affichage, pour que les vues qui se rechargent (parcours, questionnaires)
   * reçoivent déjà les contenus traduits. Hors ligne, l'affichage change quand
   * même — seul l'enregistrement est perdu. */
  const changeLang = async (l: Lang) => {
    try { await api.setLang(l) } catch { /* l'affichage suit malgré tout */ }
    setLang(l)
    void load()
  }

  if (error) {
    return (
      <div style={{ minHeight: '100vh', display: 'grid', placeItems: 'center', color: MUT, fontFamily: "'Gotham',sans-serif", padding: 24, textAlign: 'center' }}>
        <div>
          <div style={{ fontSize: 18, color: RUBY, marginBottom: 8 }}>{T.serverDown}</div>
          <div style={{ fontSize: 13 }}>{T.serverDownHint}</div>
        </div>
      </div>
    )
  }

  if (!data) {
    return <div style={{ minHeight: '100vh', display: 'grid', placeItems: 'center', color: MUT, fontFamily: "'Gotham',sans-serif" }}>{T.loading}</div>
  }

  const { candidate } = data
  const n1 = candidate.level < 2
  // Sections activées/désactivées depuis les paramètres du CRM (tout ouvert par défaut).
  const sections = {
    videos: data.sections?.videos !== false,
    badges: data.sections?.badges !== false,
    documents: data.sections?.documents !== false,
    map: data.sections?.map !== false,
    investors: data.sections?.investors !== false,
    agenda: data.sections?.agenda !== false,
  }
  const effView: View = view

  const logout = async () => {
    try { await api.logout() } catch { /* la session locale suffit */ }
    setData(null)
    setNeedLogin(true)
    setView('dashboard')
  }

  return (
    <div style={{ fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: '#232220', background: '#FCFBF8', minHeight: '100vh', WebkitFontSmoothing: 'antialiased' }}>
      {/* Premier accès par lien : le mot de passe se choisit par-dessus le
          dossier, déjà chargé — on ne bloque pas l'entrée derrière un formulaire. */}
      {choosePw && <ChoosePassword firstName={candidate.firstName} onDone={() => setChoosePw(false)} />}
      <Header view={effView} isN1={n1} initials={candidate.initials} completion={candidate.completion} sections={sections} onNav={nav} onProfil={() => setProfilOpen(true)} onLogout={logout} onLang={changeLang} />

      {/* Page unique, dans l'ordre logique du candidat :
          1. ce qu'on lui demande (questionnaire à compléter)
          2. le voyage qu'il a devant lui (parcours, particularités des étapes)
          3. son interlocuteur, ses rendez-vous, son emplacement
          4. les informations sur le groupe (vidéos, badges, investisseurs)
          Le profil (dossier, réponses, documents) vit dans le header. */}
      <div id="sec-dashboard"><Dashboard candidate={candidate} data={data} zone="top" sections={sections} onNav={(v) => nav(v as View)} /></div>
      {/* La prise de rendez-vous en ligne est retirée : le rendez-vous fixé par
          le consultant (CRM) s'affiche dans le parcours et dans le dossier. */}
      <div id="sec-parcours" style={{ scrollMarginTop: 76 }}><Parcours rdv={data.rdv ?? null} /></div>
      <Dashboard candidate={candidate} data={data} zone="infos" />
      {sections.map && <div id="sec-map" style={{ scrollMarginTop: 76 }}><Emplacement candidate={candidate} opportunities={data.opportunities} locations={data.locations} onChosen={load} /></div>}
      {/* Documents de SON projet (« 📁 Fichiers » du CRM) : business plan en tête, plans verrouillés jusqu'à la signature. */}
      <div id="sec-projet" style={{ scrollMarginTop: 76 }}><DocumentsProjet cadre /></div>
      {/* Zone « Découvrir le groupe » : bande de fond légèrement plus chaude,
          pour que l'œil sépare d'instinct « mon projet » des contenus L'Atelier By. */}
      {(sections.videos || sections.investors) && (
        <div style={{ background: '#F7F4EF', borderTop: '1px solid rgba(35,34,32,.07)', marginTop: 34 }}>
          <div className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '30px 28px 0' }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: 16 }}>
              <span style={{ flex: 1, height: 1, background: 'rgba(35,34,32,.1)' }} />
              <span style={{ fontSize: 11, letterSpacing: '.22em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, whiteSpace: 'nowrap' }}>{T.discover}</span>
              <span style={{ flex: 1, height: 1, background: 'rgba(35,34,32,.1)' }} />
            </div>
          </div>
          {sections.videos && <div id="sec-videos" style={{ scrollMarginTop: 76 }}><Videos videos={data.videos} onBack={goDash} onWatched={load} /></div>}
          {sections.investors && <div id="sec-investisseurs" style={{ scrollMarginTop: 76 }}><Investors investors={data.investors} level={candidate.level} onBack={goDash} /></div>}
        </div>
      )}
      {/* Retour en haut — la page est longue, un geste doit suffire. */}
      <BackToTop />

      {/* Chatbox : le candidat écrit quand ça l'arrange, tout arrive dans la
          fiche candidat du CRM (les candidats décrochent moins au téléphone). */}

      {/* Surcouche « utilisateur » : identité, réponses aux formulaires et
          documents — ouverte depuis l'avatar ou le badge « Mon dossier ». */}
      {profilOpen && (
        <div style={{ position: 'fixed', inset: 0, zIndex: 300 }}>
          <div onClick={() => setProfilOpen(false)} style={{ position: 'absolute', inset: 0, background: 'rgba(27,26,24,.5)', backdropFilter: 'blur(3px)' }} />
          <div style={{ position: 'absolute', top: 0, right: 0, bottom: 0, width: 'min(720px, 96vw)', background: '#FCFBF8', boxShadow: '-16px 0 40px rgba(28,25,22,.2)', overflowY: 'auto' }}>
            <button onClick={() => setProfilOpen(false)} aria-label={T.close}
              style={{ position: 'sticky', top: 14, marginLeft: 'calc(100% - 52px)', width: 36, height: 36, borderRadius: '50%', border: '1px solid rgba(35,34,32,.12)', background: '#fff', color: MUT, fontSize: 20, lineHeight: 1, cursor: 'pointer', zIndex: 2 }}>×</button>
            <Profile candidate={candidate} />
            {/* Prochain rendez-vous (fixé par le consultant) — dans le dossier. */}
            {data.rdv && (
              <div className="la-pad" style={{ maxWidth: 920, margin: '0 auto', padding: '0 28px 8px' }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 14, background: '#fff', border: '1.5px solid ' + RUBY, borderRadius: 16, padding: '16px 20px', flexWrap: 'wrap' }}>
                  <span style={{ width: 40, height: 40, flex: '0 0 auto', borderRadius: 12, background: '#F9EEF0', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
                    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke={RUBY} strokeWidth={1.6} strokeLinecap="round" strokeLinejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" /><path d="M16 2v4M8 2v4M3 10h18" /></svg>
                  </span>
                  <div style={{ flex: 1, minWidth: 200 }}>
                    <div style={{ fontSize: 11, letterSpacing: '.16em', textTransform: 'uppercase', color: RUBY, fontWeight: 600 }}>{T.nextRdv}</div>
                    <div style={{ fontSize: 15, fontWeight: 600, color: '#232220', marginTop: 3 }}>{data.rdv.when}</div>
                    <div style={{ fontSize: 12.5, color: MUT, marginTop: 2 }}>
                      {[data.rdv.type, data.rdv.location, data.rdv.host ? T.withHost(data.rdv.host) : ''].filter(Boolean).join(' · ')}
                    </div>
                  </div>
                  {data.rdv.meetUrl && (
                    <a href={data.rdv.meetUrl} target="_blank" rel="noreferrer" style={{ flex: '0 0 auto', background: RUBY, color: '#fff', borderRadius: 999, padding: '10px 18px', fontSize: 12.5, fontWeight: 600, textDecoration: 'none' }}>{T.joinVideo}</a>
                  )}
                </div>
              </div>
            )}
            {sections.documents && <Documents documents={data.documents} onBack={() => setProfilOpen(false)} />}
          </div>
        </div>
      )}

      <Footer />
    </div>
  )
}

/** Bouton flottant « retour en haut », visible après un vrai défilement. */
function BackToTop() {
  const [show, setShow] = useState(false)
  const T = useT()
  useEffect(() => {
    const onScroll = () => setShow(window.scrollY > 600)
    window.addEventListener('scroll', onScroll, { passive: true })
    return () => window.removeEventListener('scroll', onScroll)
  }, [])
  if (!show) return null
  return (
    <button onClick={() => window.scrollTo({ top: 0, behavior: 'smooth' })} aria-label={T.backToTop}
      /* Décalé au-dessus de la bulle de la chatbox, qui occupe le coin. */
      style={{ position: 'fixed', right: 35, bottom: 104, zIndex: 90, width: 44, height: 44, borderRadius: '50%', border: '1px solid rgba(35,34,32,.12)', background: '#fff', color: '#5C5950', cursor: 'pointer', boxShadow: '0 8px 24px rgba(28,25,22,.16)', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
      <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round"><path d="m18 15-6-6-6 6" /></svg>
    </button>
  )
}
