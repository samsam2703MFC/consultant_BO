import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import './styles.css'
import App from './App'

/* Mode incorporé (design system Marketing, §9) : ouvert par le module Marketing
   dans un cadre avec ?embed=1, le CRM masque son rail (celui du Marketing est
   déjà à gauche). Les liens internes du CRM changent le #… de l'adresse : le
   ?embed=1 reste en place, la page suivante reste sans rail. */
try {
  if (new URLSearchParams(location.search).get('embed') === '1' && window.parent !== window) {
    document.documentElement.classList.add('is-embedded')
  }
} catch { /* cadre d'une autre origine : on ne peut pas comparer, rien à faire */ }

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <App />
  </StrictMode>,
)
