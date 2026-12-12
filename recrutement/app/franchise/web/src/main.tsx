import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import './styles.css'
import App from './App'
import Brochure from './Brochure'

// ?brochure → document imprimable A4 (brochure franchise) ; sinon, la landing.
const isBrochure = new URLSearchParams(location.search).has('brochure')

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    {isBrochure ? <Brochure /> : <App />}
  </StrictMode>,
)
