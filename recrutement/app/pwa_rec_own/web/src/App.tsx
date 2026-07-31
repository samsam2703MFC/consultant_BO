import { useEffect, useState } from 'react'

/* Suivi recrutement — vue LECTURE SEULE du propriétaire de la marque.
   Un seul écran : le bilan du recrutement en ce moment, rien d'opérationnel. */

const RUBY = '#8D1D2C'
const INK = '#232220'
const MUT = '#8A847C'
const SERIES = ['#8D1D2C', '#6b4420', '#3F5B4C', '#4B3F7A', '#B8842E', '#2E5E8C', '#9B6A2F', '#5C5950']

type Bilan = {
  generatedAt: string
  totals: { candidates: number; active: number; waiting: number; signed: number; dropped: number; conversion: number }
  stages: { name: string; active: number; closed: number }[]
  zones: { label: string; count: number }[]
  reasons: { label: string; count: number }[]
  leads: { d7: number; d30: number; total: number; last: { name: string; zone: string; at: string }[] }
  portal: { accounts: number; badges: number }
  costs: {
    fixed: number; signaturePrime: number; ads: number; fairs: number
    campaigns: { name: string; provider: string; amount: number }[]
    campaignsTotal: number; grandTotal: number; perCandidate: number | null; perSignature: number | null
  }
}

const api = (path: string, init?: RequestInit) =>
  fetch('./api/index.php' + path, { credentials: 'include', ...init })

const eur = (n: number) => new Intl.NumberFormat('fr-BE', { maximumFractionDigits: 0 }).format(Math.round(n)) + ' €'
const fmtAt = (s: string) => {
  const d = new Date(s.replace(' ', 'T'))
  return d.toLocaleDateString('fr-BE', { day: '2-digit', month: 'short' }) + ' · ' + d.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })
}

export default function App() {
  const [auth, setAuth] = useState<'checking' | 'out' | 'in'>('checking')
  const [bilan, setBilan] = useState<Bilan | null>(null)
  const [busy, setBusy] = useState(false)

  const load = async () => {
    setBusy(true)
    try {
      const r = await api('/bilan')
      if (r.status === 401) { setAuth('out'); setBilan(null); return }
      const d = await r.json()
      if (d && d.totals) { setBilan(d); setAuth('in') }
    } catch { /* réseau : on garde l'affichage courant */ }
    finally { setBusy(false) }
  }

  useEffect(() => {
    api('/session').then((r) => r.json()).then((d) => {
      if (d?.authenticated) { setAuth('in'); void load() } else setAuth('out')
    }).catch(() => setAuth('out'))
  }, [])

  // Données toujours fraîches : re-chargement au retour sur l'app + toutes les 5 min.
  useEffect(() => {
    if (auth !== 'in') return
    const onFocus = () => void load()
    window.addEventListener('focus', onFocus)
    const iv = setInterval(() => void load(), 300000)
    return () => { window.removeEventListener('focus', onFocus); clearInterval(iv) }
  }, [auth])

  if (auth === 'checking') return <Center><Spinner /></Center>
  if (auth === 'out') return <Login onDone={() => { setAuth('in'); void load() }} />
  return <Dashboard bilan={bilan} busy={busy} onRefresh={() => void load()} onLogout={async () => { await api('/logout', { method: 'POST' }); setAuth('out'); setBilan(null) }} />
}

function Center({ children }: { children: React.ReactNode }) {
  return <div style={{ minHeight: '100dvh', display: 'grid', placeItems: 'center' }}>{children}</div>
}
function Spinner() {
  return <div style={{ width: 26, height: 26, border: '3px solid rgba(141,29,44,.2)', borderTopColor: RUBY, borderRadius: '50%', animation: 'recSpin .8s linear infinite' }} />
}

/* ---------------- Connexion (comptes consultants du CRM) ---------------- */
function Login({ onDone }: { onDone: () => void }) {
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')
  const input: React.CSSProperties = {
    width: '100%', boxSizing: 'border-box', fontSize: '15px', color: INK,
    background: '#F9F8F5', border: '1px solid rgba(35,34,32,.14)', borderRadius: 11, padding: '13px 14px',
  }
  const submit = async (e: React.FormEvent) => {
    e.preventDefault()
    setBusy(true); setErr('')
    try {
      const r = await api('/login', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ email: email.trim(), password }) })
      if (!r.ok) { setErr('E-mail ou mot de passe incorrect.'); setBusy(false); return }
      onDone()
    } catch { setErr('Réseau indisponible.'); setBusy(false) }
  }
  return (
    <Center>
      <div style={{ width: '100%', maxWidth: 380, padding: 22 }}>
        <div style={{ textAlign: 'center', marginBottom: 22 }}>
          <div style={{ width: 58, height: 58, borderRadius: 15, background: RUBY, color: '#FCFBF8', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 30, fontFamily: 'Georgia,serif', marginBottom: 14 }}>A</div>
          <div style={{ fontSize: '11px', letterSpacing: '.2em', textTransform: 'uppercase', color: MUT, fontWeight: 600 }}>L'Atelier By</div>
          <h1 style={{ fontWeight: 500, fontSize: '22px', letterSpacing: '-.01em', margin: '8px 0 4px' }}>Suivi recrutement</h1>
          <p style={{ fontSize: '13px', color: MUT, margin: 0 }}>Bilan en lecture seule — compte consultant requis.</p>
        </div>
        <form onSubmit={submit} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: 22, boxShadow: '0 10px 30px -18px rgba(28,59,46,.3)' }}>
          <input type="email" required autoComplete="email" placeholder="E-mail" value={email} onChange={(e) => setEmail(e.target.value)} style={{ ...input, marginBottom: 10 }} />
          <input type="password" required autoComplete="current-password" placeholder="Mot de passe" value={password} onChange={(e) => setPassword(e.target.value)} style={{ ...input, marginBottom: err ? 8 : 14 }} />
          {err && <div style={{ fontSize: '12.5px', color: RUBY, marginBottom: 12 }}>{err}</div>}
          <button type="submit" disabled={busy} style={{ width: '100%', background: RUBY, color: '#fff', border: 'none', borderRadius: 999, padding: '13px', fontSize: '14.5px', fontWeight: 600, cursor: 'pointer', opacity: busy ? 0.7 : 1 }}>
            {busy ? 'Connexion…' : 'Se connecter'}
          </button>
        </form>
      </div>
    </Center>
  )
}

/* ---------------- Tableau de bord (bilan) ---------------- */
function Dashboard({ bilan, busy, onRefresh, onLogout }: { bilan: Bilan | null; busy: boolean; onRefresh: () => void; onLogout: () => void }) {
  if (!bilan) return <Center><Spinner /></Center>
  const t = bilan.totals
  const c = bilan.costs
  return (
    <div style={{ maxWidth: 1060, margin: '0 auto', padding: '18px 16px 40px', animation: 'recUp .3s ease' }}>
      {/* En-tête */}
      <div style={{ display: 'flex', alignItems: 'center', gap: 12, marginBottom: 18 }}>
        <div style={{ width: 40, height: 40, borderRadius: 11, background: RUBY, color: '#FCFBF8', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 21, fontFamily: 'Georgia,serif', flex: '0 0 auto' }}>A</div>
        <div style={{ flex: 1, minWidth: 0 }}>
          <div style={{ fontSize: '10.5px', letterSpacing: '.18em', textTransform: 'uppercase', color: MUT, fontWeight: 600 }}>L'Atelier By</div>
          <div style={{ fontSize: '18px', fontWeight: 600, letterSpacing: '-.01em' }}>Suivi recrutement</div>
        </div>
        <button onClick={onRefresh} aria-label="Actualiser" title="Actualiser" style={{ width: 38, height: 38, borderRadius: '50%', border: '1px solid rgba(35,34,32,.14)', background: '#fff', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
          <span style={{ display: 'inline-block', fontSize: 16, animation: busy ? 'recSpin .8s linear infinite' : 'none' }}>⟳</span>
        </button>
        <button onClick={onLogout} aria-label="Déconnexion" title="Déconnexion" style={{ width: 38, height: 38, borderRadius: '50%', border: '1px solid rgba(35,34,32,.14)', background: '#fff', cursor: 'pointer', fontSize: 15 }}>⎋</button>
      </div>

      {/* KPI */}
      <div className="rec-kpis" style={{ marginBottom: 14 }}>
        <Kpi label="Candidats" value={t.candidates} />
        <Kpi label="En cours" value={t.active} accent="#6b4420" />
        <Kpi label="En attente" value={t.waiting} accent="#B8842E" />
        <Kpi label="Signatures" value={t.signed} accent="#1A6629" />
        <Kpi label="Abandons" value={t.dropped} accent="#9B2C2C" />
        <Kpi label="Conversion" value={t.conversion + ' %'} accent={RUBY} />
      </div>

      <div className="rec-cards">
        {/* Demandes récentes */}
        <Card title="Nouvelles demandes (formulaire franchise)">
          <div style={{ display: 'flex', gap: 10, marginBottom: bilan.leads.last.length ? 14 : 0 }}>
            <Pill big label="7 derniers jours" value={bilan.leads.d7} />
            <Pill big label="30 jours" value={bilan.leads.d30} />
            <Pill big label="Depuis le début" value={bilan.leads.total} />
          </div>
          {bilan.leads.last.map((l, i) => (
            <div key={i} style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '8px 0', borderTop: i ? '1px solid rgba(35,34,32,.07)' : 'none' }}>
              <span style={{ width: 8, height: 8, borderRadius: 999, background: RUBY, flex: '0 0 auto' }} />
              <span style={{ flex: 1, minWidth: 0, fontSize: '13.5px', fontWeight: 600, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{l.name}</span>
              <span style={{ fontSize: '12px', color: MUT, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', maxWidth: '38%' }}>{l.zone}</span>
              <span style={{ fontSize: '11.5px', color: '#B8B2A8', flex: '0 0 auto' }}>{fmtAt(l.at)}</span>
            </div>
          ))}
          {bilan.leads.last.length === 0 && <Empty>Aucune demande pour l'instant.</Empty>}
        </Card>

        {/* Pipeline par étape */}
        <Card title="Pipeline — candidats en cours par étape">
          <Bars data={bilan.stages.map((s) => ({ label: s.name, value: s.active }))} empty="Aucun candidat en cours." />
        </Card>

        {/* Par emplacement */}
        <Card title="Candidats par emplacement">
          <Bars data={bilan.zones.map((z) => ({ label: z.label, value: z.count }))} empty="Aucun candidat." />
        </Card>

        {/* Coûts */}
        <Card title="Coût de recrutement">
          <div style={{ display: 'flex', gap: 10, marginBottom: 12, flexWrap: 'wrap' }}>
            <Pill big label="Total engagé" value={eur(c.grandTotal)} accent={RUBY} />
            <Pill big label="Par candidat" value={c.perCandidate !== null ? eur(c.perCandidate) : '—'} />
            <Pill big label="Par signature" value={c.perSignature !== null ? eur(c.perSignature) : '—'} accent="#1A6629" />
          </div>
          <Bars money data={[
            { label: 'Fixe', value: c.fixed },
            { label: 'Primes signature', value: c.signaturePrime * t.signed },
            ...c.campaigns.map((k) => ({ label: `Pub · ${k.name}${k.provider ? ` (${k.provider})` : ''}`, value: k.amount })),
            { label: c.campaigns.length ? 'Publicité (autre)' : 'Publicité', value: c.ads },
            { label: 'Foires & salons', value: c.fairs },
          ]} empty="Coûts non renseignés (CRM → Analyse)." />
        </Card>

        {/* Motifs d'abandon */}
        <Card title="Motifs d'abandon">
          <Bars color="#9B2C2C" data={bilan.reasons.map((r) => ({ label: r.label, value: r.count }))} empty="Aucun abandon enregistré." />
        </Card>

        {/* Espace candidat */}
        <Card title="Espace candidat">
          <div style={{ display: 'flex', gap: 10 }}>
            <Pill big label="Comptes ouverts" value={bilan.portal.accounts} />
            <Pill big label="Badges gagnés" value={bilan.portal.badges} accent="#B8842E" />
          </div>
        </Card>
      </div>

      <p style={{ textAlign: 'center', fontSize: '11.5px', color: '#B8B2A8', margin: '22px 0 0', lineHeight: 1.6 }}>
        Lecture seule · données en direct de la base — actualisé {fmtAt(bilan.generatedAt)}.<br />
        Gestion des candidats : dans le CRM.
      </p>
    </div>
  )
}

function Kpi({ label, value, accent }: { label: string; value: number | string; accent?: string }) {
  return (
    <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 14, padding: '13px 14px' }}>
      <div style={{ fontSize: '11px', color: MUT, fontWeight: 500, marginBottom: 4, whiteSpace: 'nowrap' }}>{label}</div>
      <div style={{ fontSize: '24px', fontWeight: 500, letterSpacing: '-.02em', color: accent ?? INK }}>{value}</div>
    </div>
  )
}

function Card({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '16px 17px' }}>
      <h3 style={{ fontSize: '13px', fontWeight: 600, color: INK, margin: '0 0 12px' }}>{title}</h3>
      {children}
    </div>
  )
}

function Pill({ label, value, accent, big }: { label: string; value: number | string; accent?: string; big?: boolean }) {
  return (
    <div style={{ flex: 1, minWidth: 0, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.08)', borderRadius: 12, padding: big ? '10px 12px' : '7px 10px', textAlign: 'center' }}>
      <div style={{ fontSize: big ? '17px' : '14px', fontWeight: 600, color: accent ?? INK, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{value}</div>
      <div style={{ fontSize: '10.5px', color: MUT, marginTop: 2, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{label}</div>
    </div>
  )
}

function Empty({ children }: { children: React.ReactNode }) {
  return <div style={{ fontSize: '12.5px', color: '#B8B2A8', padding: '4px 0' }}>{children}</div>
}

/** Barres horizontales minimalistes (mêmes codes visuels que l'Analyse du CRM). */
function Bars({ data, color, money, empty }: { data: { label: string; value: number }[]; color?: string; money?: boolean; empty?: string }) {
  const shown = data.filter((d) => d.value > 0)
  const max = Math.max(1, ...shown.map((d) => d.value))
  if (shown.length === 0) return <Empty>{empty ?? 'Aucune donnée.'}</Empty>
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 9 }}>
      {shown.map((d, i) => (
        <div key={d.label + i}>
          <div style={{ display: 'flex', justifyContent: 'space-between', gap: 10, marginBottom: 3 }}>
            <span style={{ fontSize: '12.5px', color: '#3A3833', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{d.label}</span>
            <span style={{ fontSize: '12.5px', fontWeight: 600, color: INK, flex: '0 0 auto' }}>{money ? eur(d.value) : d.value}</span>
          </div>
          <div style={{ height: 7, borderRadius: 999, background: '#F1ECE4', overflow: 'hidden' }}>
            <div style={{ height: '100%', width: Math.max(2, (d.value / max) * 100) + '%', borderRadius: 999, background: color ?? SERIES[i % SERIES.length], transition: 'width .35s ease' }} />
          </div>
        </div>
      ))}
    </div>
  )
}
