import { useState } from 'react'
import PublicForm from './components/PublicForm'
import LangSwitch from './components/LangSwitch'
import { setLang, useLang, type Lang } from './lib/i18n'

/* L'espace candidat n'existe plus (oct. 2026 ; retiré au lot 2 de l'audit du
 * 7 nov. 2026). Cette application ne sert plus que le questionnaire nominatif
 * envoyé par le CRM (#q=<jeton>). Toute autre adresse — ancien lien de
 * connexion, ancien favori — montre la page ci-dessous. */
export default function App() {
  const [token] = useState(() => /[#&]q=([^&]+)/.exec(window.location.hash)?.[1] ?? '')
  if (token) return <PublicForm token={token} />
  return <PlusDEspace />
}

/* Textes fixes, relus (jamais d'IA). */
const TXT: Record<Lang, { titre: string; texte: string; lien: string }> = {
  fr: {
    titre: "L'espace candidat n'existe plus",
    texte: "Votre consultant L'Atelier By vous écrit directement par e-mail : les questionnaires et les documents de votre dossier arrivent dans votre boîte de réception.",
    lien: 'Découvrir la franchise',
  },
  nl: {
    titre: 'De kandidatenruimte bestaat niet meer',
    texte: 'Uw consultant van L’Atelier By schrijft u rechtstreeks per e-mail: de vragenlijsten en de documenten van uw dossier komen in uw inbox terecht.',
    lien: 'Ontdek de franchise',
  },
  en: {
    titre: 'The candidate area no longer exists',
    texte: 'Your L’Atelier By consultant writes to you directly by e-mail: the questionnaires and the documents of your file arrive in your inbox.',
    lien: 'Discover the franchise',
  },
}

function PlusDEspace() {
  const lang = useLang()
  const T = TXT[lang] ?? TXT.fr
  const [logoKo, setLogoKo] = useState(false)
  return (
    <div style={{ minHeight: '100vh', background: '#EDEAE4', fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: '#232220', WebkitFontSmoothing: 'antialiased', padding: '28px 16px 40px' }}>
      <div style={{ maxWidth: 700, margin: '0 auto', background: '#FCFBF8', borderRadius: 12, overflow: 'hidden' }}>
        <div style={{ background: '#232220', padding: '24px 30px', display: 'flex', alignItems: 'center', gap: 16 }}>
          {logoKo
            ? <div style={{ color: '#fff', fontSize: 15, letterSpacing: '.34em' }}>L'ATELIER</div>
            : <img src="img/logo-white.png" alt="L'Atelier By" onError={() => setLogoKo(true)} style={{ height: 34, width: 'auto', display: 'block' }} />}
          <div style={{ marginLeft: 'auto' }}><LangSwitch dark onChange={(code) => setLang(code)} /></div>
        </div>
        <div style={{ padding: '26px 30px 30px' }}>
          <h1 style={{ fontSize: 21, fontWeight: 400, margin: '0 0 8px' }}>{T.titre}</h1>
          <p style={{ fontSize: 13.5, color: '#7A736A', lineHeight: 1.6, margin: '0 0 18px' }}>{T.texte}</p>
          <a href="https://franchise.atelierby.be/" style={{ display: 'inline-block', background: '#8D1D2C', color: '#fff', borderRadius: 8, padding: '10px 18px', fontSize: 13, textDecoration: 'none' }}>{T.lien} →</a>
        </div>
      </div>
    </div>
  )
}
