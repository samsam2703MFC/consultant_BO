import { useEffect, useState } from 'react'
import { RUBY, ABR, INK, MUT, FNT, PLUM, fmt } from '../lib/theme'
import { Lock } from '../components/Icons'
import type { Investor } from '../lib/types'
import { api, type MonImplantation } from '../lib/api'

export default function Investors({
  investors,
  level,
  onBack,
}: {
  investors: Investor[]
  level: number
  onBack: () => void
}) {
  const n1 = level < 2
  const [apport, setApport] = useState(40)
  // Étape 3 : le montage se base sur le scénario PUBLIÉ de l'implantation du
  // candidat (back-office Implantations du CRM). À défaut : projet type 220 k€.
  const [impl, setImpl] = useState<MonImplantation | null>(null)
  useEffect(() => {
    api.maImplantation().then((m) => {
      setImpl(m)
      if (m.available && m.apportExige) setApport(Math.max(20, Math.round(m.apportExige / 1000)))
    }).catch(() => setImpl({ available: false }))
  }, [])
  const total = impl?.available && impl.investissementTotal ? Math.round(impl.investissementTotal / 1000) : 220
  const sliderMax = Math.max(100, Math.round(total * 0.6))
  const rem = Math.max(0, total - apport)
  // Répartition banque / marque : proportions réelles du scénario publié, sinon
  // l'illustration réseau historique (50 % / 28 %).
  const pubRem = impl?.available ? Math.max(1, (impl.creditMontant ?? 0) + (impl.leasingMontant ?? 0) + (impl.pretMarque ?? 0)) : 0
  const bankShare = impl?.available && pubRem > 1 ? ((impl.creditMontant ?? 0) + (impl.leasingMontant ?? 0)) / pubRem * 0.78 : 0.5
  const marqueShare = impl?.available && pubRem > 1 ? Math.max(0.1, (impl.pretMarque ?? 0) / pubRem) : 0.28
  const bank = Math.round(rem * bankShare)
  const marque = Math.round(rem * marqueShare)
  const invest = Math.max(0, rem - bank - marque)
  const segs = [
    { label: 'Votre apport personnel', k: apport, color: RUBY },
    { label: 'Prêt bancaire', k: bank, color: INK },
    { label: 'Prêt subordonné — la marque', k: marque, color: ABR },
    { label: 'Investisseur partenaire', k: invest, color: PLUM },
  ]

  return (
    <main className="la-pad" style={{ maxWidth: 1180, margin: '0 auto', padding: '32px 28px 72px', animation: 'laUp .35s ease both' }}>
      <div style={{ maxWidth: 620, marginBottom: 28 }}>
        <p style={{ fontSize: '11px', letterSpacing: '.22em', textTransform: 'uppercase', color: MUT, fontWeight: 500, margin: '0 0 12px' }}>Financement</p>
        <h1 style={{ fontWeight: 400, fontSize: '32px', letterSpacing: '-.02em', margin: '0 0 14px' }}>Investisseurs disponibles pour votre entreprise</h1>
        <p style={{ fontSize: '15px', lineHeight: 1.6, color: MUT, margin: 0 }}>
          Chez L'Atelier By, votre apport n'est pas une barrière. La marque et ses partenaires co-financent votre ouverture — vous n'êtes jamais seul face à la banque.
        </p>
      </div>

      <div style={{ position: 'relative' }}>
        {investors.length === 0 && (
          <p style={{ fontSize: '14px', lineHeight: 1.6, color: MUT, margin: '0 0 26px', maxWidth: '56ch' }}>
            Les partenaires investisseurs vous seront présentés par votre interlocuteur au moment du montage financier.
          </p>
        )}
        <div className="la-mods" style={{ display: 'grid', gridTemplateColumns: '1fr 1fr 1fr', gap: 16, marginBottom: 26 }}>
          {investors.map((iv) => (
            <div key={iv.letter} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: 22, display: 'flex', flexDirection: 'column', gap: 12 }}>
              <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between' }}>
                <span style={{ width: 38, height: 38, borderRadius: '50%', background: PLUM, color: '#fff', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '15px', fontWeight: 600 }}>{iv.letter}</span>
                <span style={{ fontSize: '10px', letterSpacing: '.12em', textTransform: 'uppercase', color: MUT }}>Anonymisé</span>
              </div>
              <div style={{ fontSize: '12px', color: MUT }}>{iv.kind}</div>
              <div style={{ fontSize: '22px', fontWeight: 400, letterSpacing: '-.01em', color: INK }}>{iv.amount}</div>
              <div style={{ fontSize: '12.5px', color: '#5C5950', borderTop: '1px solid rgba(35,34,32,.07)', paddingTop: 11 }}>Zones : {iv.zones}</div>
              <button className="la-cta" style={{ marginTop: 6, justifyContent: 'center', display: 'inline-flex', alignItems: 'center', gap: 8, background: RUBY, color: '#fff', border: 'none', borderRadius: 999, padding: 11, fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', transition: 'filter .2s,gap .25s' }}>
                Demander une mise en relation
              </button>
            </div>
          ))}
        </div>

        <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, padding: '28px 30px' }}>
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', gap: 20, flexWrap: 'wrap', marginBottom: 22 }}>
            <div>
              <h2 style={{ fontWeight: 400, fontSize: '20px', letterSpacing: '-.01em', margin: '0 0 4px' }}>Simulateur de montage</h2>
              <p style={{ fontSize: '13px', color: MUT, margin: 0 }}>
                {impl?.available
                  ? <>Scénario publié pour <b style={{ color: INK }}>{impl.ville}</b> — investissement {fmt(total)}. Déplacez votre apport pour voir le montage se recomposer.</>
                  : <>Projet type d'ouverture — {fmt(total)}. Déplacez votre apport pour voir le montage se recomposer.</>}
              </p>
            </div>
            <div style={{ textAlign: 'right' }}>
              <div style={{ fontSize: '10.5px', letterSpacing: '.14em', textTransform: 'uppercase', color: MUT, fontWeight: 500 }}>Votre apport</div>
              <div style={{ fontSize: '36px', fontWeight: 400, letterSpacing: '-.02em', color: RUBY, lineHeight: 1.1 }}>{fmt(apport)}</div>
            </div>
          </div>
          <input type="range" min={20} max={sliderMax} step={5} value={apport} onInput={(e) => setApport(parseInt((e.target as HTMLInputElement).value, 10))} style={{ width: '100%', accentColor: RUBY, marginBottom: 6 }} />
          <div style={{ display: 'flex', justifyContent: 'space-between', fontSize: '11px', color: FNT, marginBottom: 22 }}>
            <span>20 000 €</span><span>100 000 €</span>
          </div>
          <div style={{ display: 'flex', height: 30, borderRadius: 8, overflow: 'hidden', marginBottom: 18 }}>
            {segs.map((s) => (
              <div key={s.label} style={{ width: (s.k / total) * 100 + '%', background: s.color, height: '100%', transition: 'width .25s ease' }} />
            ))}
          </div>
          <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '10px 24px' }}>
            {segs.map((s) => (
              <div key={s.label} style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
                <span style={{ width: 11, height: 11, borderRadius: 3, background: s.color, flex: '0 0 auto' }} />
                <span style={{ fontSize: '12.5px', color: '#5C5950', flex: 1 }}>{s.label}</span>
                <span style={{ fontSize: '13px', color: INK, fontWeight: 600 }}>{fmt(s.k)}</span>
              </div>
            ))}
          </div>
          <p style={{ fontSize: '11px', lineHeight: 1.5, color: FNT, margin: '22px 0 0', borderTop: '1px solid rgba(35,34,32,.07)', paddingTop: 14 }}>
            Montages indicatifs, sous réserve de validation bancaire et du document d'information précontractuelle (DIP).
          </p>
        </div>

        {n1 && (
          <div style={{ position: 'absolute', inset: 0, background: 'rgba(252,251,248,.7)', backdropFilter: 'blur(6px)', borderRadius: 18, display: 'flex', flexDirection: 'column', alignItems: 'center', justifyContent: 'center', textAlign: 'center', padding: 30, gap: 14 }}>
            <span style={{ width: 52, height: 52, borderRadius: '50%', background: RUBY, display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
              <Lock size={22} stroke="#fff" width={1.7} />
            </span>
            <h3 style={{ fontWeight: 400, fontSize: '22px', letterSpacing: '-.01em', margin: 0, maxWidth: '26ch' }}>Le montage financier s'ouvre après validation</h3>
            <p style={{ fontSize: '13.5px', color: MUT, margin: 0, maxWidth: '42ch', lineHeight: 1.55 }}>
              Investisseurs partenaires et simulateur de co-financement sont dévoilés dès que votre dossier est validé. Vous y êtes presque.
            </p>
          </div>
        )}
      </div>
    </main>
  )
}
