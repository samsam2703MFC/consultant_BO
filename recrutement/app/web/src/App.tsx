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
import Map from './views/Map'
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

  const nav = (v: View) => {
    setView(v)
    setQuiz(false)
    try { window.scrollTo(0, 0) } catch { /* ignore */ }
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
  const viewSection: Partial<Record<View, keyof typeof sections>> = {
    videos: 'videos', badges: 'badges', documents: 'documents',
    map: 'map', investisseurs: 'investors', agenda: 'agenda',
  }
  const sectionKey = viewSection[view]
  const effView: View = sectionKey && !sections[sectionKey] ? 'dashboard' : view

  const logout = async () => {
    try { await api.logout() } catch { /* la session locale suffit */ }
    setData(null)
    setNeedLogin(true)
    setView('dashboard')
  }

  return (
    <div style={{ fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: '#232220', background: '#FCFBF8', minHeight: '100vh', WebkitFontSmoothing: 'antialiased' }}>
      <Header view={effView} isN1={n1} initials={candidate.initials} sections={sections} onNav={nav} onProfil={() => nav('profil')} onLogout={logout} />

      {effView === 'dashboard' && <Dashboard candidate={candidate} steps={data.journey} data={data} sections={sections} onNav={nav} />}
      {effView === 'parcours' && <Parcours />}
      {effView === 'badges' && sections.badges && <Badges badges={data.badges} onBack={goDash} />}
      {effView === 'videos' && sections.videos && <Videos videos={data.videos} onBack={goDash} onOpenQuiz={() => setQuiz(true)} onWatched={load} />}
      {effView === 'map' && sections.map && <Map locations={data.locations} opportunities={data.opportunities} level={candidate.level} onBack={goDash} />}
      {effView === 'investisseurs' && sections.investors && <Investors investors={data.investors} level={candidate.level} onBack={goDash} />}
      {effView === 'documents' && sections.documents && <Documents documents={data.documents} onBack={goDash} />}
      {effView === 'agenda' && sections.agenda && <Agenda agenda={data.agenda} level={candidate.level} onBack={goDash} onBooked={load} />}
      {effView === 'profil' && <Profile candidate={candidate} onBack={goDash} onApplied={load} />}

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

