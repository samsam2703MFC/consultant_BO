import { useCallback, useEffect, useState } from 'react'
import { api, ApiError } from './lib/api'
import { RUBY, MUT } from './lib/theme'
import type { Bootstrap } from './lib/types'
import Header from './components/Header'
import LoginScreen from './components/LoginScreen'
import Footer from './components/Footer'
import QuizModal from './components/QuizModal'
import Dashboard from './views/Dashboard'
import Parcours from './views/Parcours'
import Badges from './views/Badges'
import Videos from './views/Videos'
import Emplacement from './views/Emplacement'
import Investors from './views/Investors'
import Documents from './views/Documents'
import Agenda from './views/Agenda'
import Profile from './views/Profile'

export type View =
  | 'dashboard' | 'parcours' | 'badges' | 'videos' | 'map'
  | 'investisseurs' | 'documents' | 'agenda' | 'profil'

export default function App() {
  const [data, setData] = useState<Bootstrap | null>(null)
  const [error, setError] = useState(false)
  const [needLogin, setNeedLogin] = useState(false)
  const [view, setView] = useState<View>('dashboard')
  const [quiz, setQuiz] = useState(false)

  const load = useCallback(async () => {
    try {
      setError(false); setNeedLogin(false)
      setData(await api.bootstrap())
    } catch (e) {
      if (e instanceof ApiError && e.status === 401) setNeedLogin(true)
      else setError(true)
    }
  }, [])

  useEffect(() => { load() }, [load])

  if (needLogin) return <LoginScreen onDone={load} />

  // Espace « one page » : toutes les sections vivent sur la même page, la
  // navigation fait défiler jusqu'à l'ancre demandée au lieu de changer d'écran.
  const nav = (v: View) => {
    setView(v)
    setQuiz(false)
    try {
      const el = document.getElementById('sec-' + v)
      if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' })
      else window.scrollTo({ top: 0, behavior: 'smooth' })
    } catch { /* ignore */ }
  }

  const goDash = () => nav('dashboard')

  if (error) {
    return (
      <div style={{ minHeight: '100vh', display: 'grid', placeItems: 'center', color: MUT, fontFamily: "'Gotham',sans-serif", padding: 24, textAlign: 'center' }}>
        <div>
          <div style={{ fontSize: 18, color: RUBY, marginBottom: 8 }}>Connexion au serveur impossible</div>
          <div style={{ fontSize: 13 }}>Vérifiez que l'API PHP et MySQL sont démarrés, puis rechargez la page.</div>
        </div>
      </div>
    )
  }

  if (!data) {
    return <div style={{ minHeight: '100vh', display: 'grid', placeItems: 'center', color: MUT, fontFamily: "'Gotham',sans-serif" }}>Chargement…</div>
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
      <Header view={effView} isN1={n1} initials={candidate.initials} sections={sections} onNav={nav} onProfil={() => nav('profil')} onLogout={logout} />

      {/* Page unique. Ordre voulu : bandeaux + questionnaire à compléter, le
          parcours tout en haut, puis interlocuteur & dossier, l'agenda en
          première section (grisé s'il est coupé), et le profil qui regroupe
          réponses et documents. */}
      <div id="sec-dashboard"><Dashboard candidate={candidate} data={data} zone="top" /></div>
      <div id="sec-parcours" style={{ scrollMarginTop: 76 }}><Parcours /></div>
      <Dashboard candidate={candidate} data={data} zone="infos" />
      <div id="sec-agenda" style={{ scrollMarginTop: 76 }}>
        {sections.agenda ? (
          <Agenda agenda={data.agenda} level={candidate.level} onBack={goDash} onBooked={load} />
        ) : (
          /* Section coupée dans le CRM : grisée plutôt qu'absente. */
          <div className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '30px 28px' }}>
            <div style={{ background: 'rgba(35,34,32,.035)', border: '1px dashed rgba(35,34,32,.16)', borderRadius: 18, padding: '26px 28px', opacity: 0.7 }}>
              <p style={{ fontSize: 11, letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, margin: 0 }}>Rendez-vous & entretien</p>
              <p style={{ fontSize: 13.5, color: MUT, margin: '8px 0 0', lineHeight: 1.6 }}>La prise de rendez-vous n'est pas encore ouverte pour votre parcours — votre interlocuteur vous proposera un créneau.</p>
            </div>
          </div>
        )}
      </div>
      {sections.videos && <div id="sec-videos" style={{ scrollMarginTop: 76 }}><Videos videos={data.videos} onBack={goDash} onOpenQuiz={() => setQuiz(true)} onWatched={load} /></div>}
      {sections.badges && <div id="sec-badges" style={{ scrollMarginTop: 76 }}><Badges badges={data.badges} onBack={goDash} /></div>}
      {sections.map && <div id="sec-map" style={{ scrollMarginTop: 76 }}><Emplacement candidate={candidate} opportunities={data.opportunities} onChosen={load} /></div>}
      {sections.investors && <div id="sec-investisseurs" style={{ scrollMarginTop: 76 }}><Investors investors={data.investors} level={candidate.level} onBack={goDash} /></div>}
      <div id="sec-profil" style={{ scrollMarginTop: 76 }}>
        <Profile candidate={candidate} />
        {/* Mes documents vivent dans le profil du candidat. */}
        {sections.documents && <div id="sec-documents" style={{ scrollMarginTop: 76 }}><Documents documents={data.documents} onBack={goDash} /></div>}
      </div>

      <Footer />

      {quiz && sections.videos && (
        <QuizModal
          name={candidate.firstName}
          onClose={() => setQuiz(false)}
          onGoBadges={() => nav('badges')}
          onEarned={load}
        />
      )}

    </div>
  )
}

