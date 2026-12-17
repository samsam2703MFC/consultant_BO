// Banc de la maquette « verification-cm-information » : les vrais composants de la vérification du community manager
// de la marque (src/views/social/VerificationCm.tsx), sans le reste de l'application. Les réponses de l'API sont
// simulées par capturer.cjs (page.route). `?vue=post | reglages | rapport`.
import { createRoot } from 'react-dom/client'
import '../../../../src/styles/global.css'
import { CarteVerificationPost, RapportSemaine, ReglagesVerification } from '../../../../src/views/social/VerificationCm'

const vue = new URLSearchParams(location.search).get('vue') ?? 'post'
createRoot(document.getElementById('banc')!).render(
  <div style={{ padding: 24, width: vue === 'post' ? 720 : 1180, display: 'grid', gap: 16 }}>
    {vue === 'post' ? <CarteVerificationPost postId="troop-20261217-corbais" /> : vue === 'reglages' ? <ReglagesVerification /> : <RapportSemaine />}
  </div>,
)
