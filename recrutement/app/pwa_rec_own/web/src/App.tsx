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

type Mois = {
  month: string; label: string
  leads: { count: number; byZone: { label: string; count: number }[]; last: { name: string; zone: string; at: string }[] }
  newCandidates: number; mails: { in: number; out: number }
}
type Rapport = { file: string; month: string; label: string; at: string }

const MOIS_FR = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre']
const ymNow = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}` }
const ymShift = (m: string, delta: number) => {
  const [y, n] = m.split('-').map(Number)
  const d = new Date(y, n - 1 + delta, 1)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
}
const ymLabel = (m: string) => { const [y, n] = m.split('-').map(Number); return `${MOIS_FR[n - 1]} ${y}` }

const eur = (n: number) => new Intl.NumberFormat('fr-BE', { maximumFractionDigits: 0 }).format(Math.round(n)) + ' €'
const fmtAt = (s: string) => {
  const d = new Date(s.replace(' ', 'T'))
  return d.toLocaleDateString('fr-BE', { day: '2-digit', month: 'short' }) + ' · ' + d.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })
}

type User = { name: string; email: string; role: string }

export default function App() {
  const [auth, setAuth] = useState<'checking' | 'out' | 'in'>('checking')
  const [user, setUser] = useState<User | null>(null)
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

  const tokenLogin = async (t: string): Promise<boolean> => {
    try {
      const r = await api('/token-login', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ token: t }) })
      if (!r.ok) return false
      const d = await r.json().catch(() => null)
      if (d?.user) setUser(d.user)
      return true
    } catch { return false }
  }

  // Ordre d'entrée : 1. token du lien (#t=…) · 2. session en cours · 3. token
  // mémorisé (PWA installée sur l'écran d'accueil) · 4. écran de connexion.
  useEffect(() => {
    const boot = async () => {
      const mHash = /(?:^|[#&])t=([a-f0-9]{32,64})/.exec(window.location.hash)
      if (mHash) {
        history.replaceState(null, '', window.location.pathname + window.location.search)
        if (await tokenLogin(mHash[1])) { try { localStorage.setItem('owner_t', mHash[1]) } catch { /* privé */ } setAuth('in'); void load(); return }
      }
      try {
        const s = await api('/session').then((r) => r.json())
        if (s?.authenticated) { if (s.user) setUser(s.user); setAuth('in'); void load(); return }
      } catch { /* réseau */ }
      const t = localStorage.getItem('owner_t')
      if (t && await tokenLogin(t)) { setAuth('in'); void load(); return }
      if (t) try { localStorage.removeItem('owner_t') } catch { /* lien révoqué */ }
      setAuth('out')
    }
    void boot()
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
  if (auth === 'out') return <Login onDone={(u) => { setUser(u); setAuth('in'); void load() }} />
  return <Dashboard bilan={bilan} busy={busy} isAdmin={user?.role === 'admin'} onRefresh={() => void load()}
    onLogout={async () => { try { localStorage.removeItem('owner_t') } catch { /* privé */ } await api('/logout', { method: 'POST' }); setUser(null); setAuth('out'); setBilan(null) }} />
}

function Center({ children }: { children: React.ReactNode }) {
  return <div style={{ minHeight: '100dvh', display: 'grid', placeItems: 'center' }}>{children}</div>
}
function Spinner() {
  return <div style={{ width: 26, height: 26, border: '3px solid rgba(141,29,44,.2)', borderTopColor: RUBY, borderRadius: '50%', animation: 'recSpin .8s linear infinite' }} />
}

/* ---------------- Connexion (comptes consultants du CRM) ---------------- */
function Login({ onDone }: { onDone: (u: User | null) => void }) {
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
      const d = await r.json().catch(() => null)
      onDone(d?.user ?? null)
    } catch { setErr('Réseau indisponible.'); setBusy(false) }
  }
  return (
    <Center>
      <div style={{ width: '100%', maxWidth: 380, padding: 22 }}>
        <div style={{ textAlign: 'center', marginBottom: 22 }}>
          <img src="img/logo.png" alt="L'Atelier" style={{ height: 34, marginBottom: 16 }} />
          <h1 style={{ fontWeight: 500, fontSize: '22px', letterSpacing: '-.01em', margin: '0 0 4px' }}>Suivi recrutement</h1>
          <p style={{ fontSize: '13px', color: MUT, margin: 0 }}>Propriétaire : utilisez votre lien d'accès direct.<br />Équipe : compte consultant ci-dessous.</p>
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
function Dashboard({ bilan, busy, isAdmin, onRefresh, onLogout }: { bilan: Bilan | null; busy: boolean; isAdmin: boolean; onRefresh: () => void; onLogout: () => void }) {
  if (!bilan) return <Center><Spinner /></Center>
  const t = bilan.totals
  const c = bilan.costs
  return (
    <div style={{ maxWidth: 1060, margin: '0 auto', padding: '18px 16px 40px', animation: 'recUp .3s ease' }}>
      {/* En-tête */}
      <div style={{ display: 'flex', alignItems: 'center', gap: 12, marginBottom: 18 }}>
        <div style={{ flex: 1, minWidth: 0 }}>
          <img src="img/logo.png" alt="L'Atelier" style={{ height: 20, display: 'block', marginBottom: 5 }} />
          <div style={{ fontSize: '17px', fontWeight: 600, letterSpacing: '-.01em' }}>Suivi recrutement</div>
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

        {/* Bilan du mois : chiffres mensuels + archivage dans le dossier dédié */}
        <MonthCard />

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

        {/* Lien d'accès du propriétaire (gestion réservée aux admins) */}
        {isAdmin && <OwnerLinkCard />}
      </div>

      <p style={{ textAlign: 'center', fontSize: '11.5px', color: '#B8B2A8', margin: '22px 0 0', lineHeight: 1.6 }}>
        Lecture seule · données en direct de la base — actualisé {fmtAt(bilan.generatedAt)}.<br />
        Gestion des candidats : dans le CRM.
      </p>
    </div>
  )
}

/* Bilan mensuel : navigation ‹ mois ›, chiffres du mois, archivage du rapport
   dans le dossier dédié du serveur (téléchargeable ici, connecté uniquement). */
function MonthCard() {
  const [mois, setMois] = useState(ymNow())
  const [data, setData] = useState<Mois | null>(null)
  const [rapports, setRapports] = useState<Rapport[]>([])
  const [gen, setGen] = useState(false)
  const [flash, setFlash] = useState('')
  const loadMois = (m: string) => api('/mois?m=' + m).then((r) => r.json()).then((d) => { if (d?.month) setData(d) }).catch(() => {})
  const loadRapports = () => api('/rapports').then((r) => r.json()).then((d) => setRapports(Array.isArray(d?.rapports) ? d.rapports : [])).catch(() => {})
  useEffect(() => { void loadMois(mois) }, [mois])
  useEffect(() => { void loadRapports() }, [])
  const archiver = async () => {
    setGen(true); setFlash('')
    try {
      const r = await api('/rapport', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ m: mois }) })
      const d = await r.json().catch(() => null)
      if (r.ok && d?.ok) { setFlash(`✓ Bilan de ${ymLabel(mois)} archivé.`); void loadRapports() }
      else setFlash('⚠ ' + (d?.message || 'Échec de la génération.'))
    } catch { setFlash('⚠ Réseau indisponible.') }
    finally { setGen(false) }
  }
  const navBtn: React.CSSProperties = { width: 30, height: 30, borderRadius: '50%', border: '1px solid rgba(35,34,32,.14)', background: '#fff', cursor: 'pointer', fontSize: 14, color: INK }
  const atFuture = mois >= ymNow()
  return (
    <Card title="Bilan du mois — archivé dans son dossier">
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 12 }}>
        <button style={navBtn} onClick={() => setMois((m) => ymShift(m, -1))} aria-label="Mois précédent">‹</button>
        <div style={{ flex: 1, textAlign: 'center', fontSize: '14px', fontWeight: 600, textTransform: 'capitalize' }}>{ymLabel(mois)}</div>
        <button style={{ ...navBtn, opacity: atFuture ? 0.35 : 1 }} disabled={atFuture} onClick={() => setMois((m) => ymShift(m, 1))} aria-label="Mois suivant">›</button>
      </div>
      {data && data.month === mois ? (
        <>
          <div style={{ display: 'flex', gap: 10, marginBottom: 12 }}>
            <Pill big label="Demandes" value={data.leads.count} accent={RUBY} />
            <Pill big label="Nouveaux candidats" value={data.newCandidates} />
            <Pill big label="E-mails reçus / envoyés" value={`${data.mails.in} / ${data.mails.out}`} />
          </div>
          <Bars data={data.leads.byZone.map((z) => ({ label: z.label, value: z.count }))} empty="Aucune demande ce mois-ci." />
        </>
      ) : (
        <div style={{ padding: '10px 0' }}><Spinner /></div>
      )}
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginTop: 14, flexWrap: 'wrap' }}>
        <button onClick={archiver} disabled={gen} style={{ background: RUBY, color: '#fff', border: 'none', borderRadius: 999, padding: '10px 18px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', opacity: gen ? 0.6 : 1 }}>
          {gen ? 'Génération…' : `📄 Archiver le bilan de ${ymLabel(mois)}`}
        </button>
        <span style={{ fontSize: '12px', fontWeight: 500, color: flash.startsWith('⚠') ? '#9B2C2C' : '#1A6629' }}>{flash}</span>
      </div>
      {rapports.length > 0 && (
        <div style={{ marginTop: 14, borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 12 }}>
          <div style={{ fontSize: '11px', letterSpacing: '.08em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 700, marginBottom: 8 }}>Dossier des bilans</div>
          {rapports.map((r) => (
            <div key={r.file} style={{ display: 'flex', alignItems: 'center', gap: 9, padding: '7px 0', borderTop: '1px solid rgba(35,34,32,.06)' }}>
              <span style={{ fontSize: 14 }}>📄</span>
              <span style={{ flex: 1, fontSize: '13px', fontWeight: 600, textTransform: 'capitalize' }}>{r.label}</span>
              <span style={{ fontSize: '11px', color: '#B8B2A8' }}>{r.at}</span>
              <a href={'./api/index.php/rapport?f=' + encodeURIComponent(r.file)} target="_blank" rel="noreferrer"
                style={{ fontSize: '12px', fontWeight: 600, color: RUBY, textDecoration: 'none', border: '1px solid rgba(141,29,44,.3)', borderRadius: 999, padding: '4px 12px' }}>
                Ouvrir
              </a>
            </div>
          ))}
        </div>
      )}
    </Card>
  )
}

/* Lien secret du propriétaire : généré ici, montré une seule fois, révocable.
   Le token voyage en #hash (jamais dans les journaux serveur). */
function OwnerLinkCard() {
  const [exists, setExists] = useState<boolean | null>(null)
  const [link, setLink] = useState('')
  const [busy, setBusy] = useState(false)
  const [copied, setCopied] = useState(false)
  useEffect(() => { api('/owner-link').then((r) => r.json()).then((d) => setExists(!!d?.exists)).catch(() => setExists(null)) }, [])
  const generate = async () => {
    setBusy(true)
    try {
      const r = await api('/owner-link', { method: 'POST' })
      const d = await r.json().catch(() => null)
      if (d?.token) {
        setLink(`${window.location.origin}${window.location.pathname}#t=${d.token}`)
        setExists(true)
      }
    } catch { /* réseau */ }
    finally { setBusy(false) }
  }
  const revoke = async () => {
    if (!window.confirm('Révoquer le lien du propriétaire ? L’ancien lien cessera de fonctionner immédiatement.')) return
    setBusy(true)
    try { await api('/owner-link', { method: 'DELETE' }); setExists(false); setLink('') } catch { /* réseau */ }
    finally { setBusy(false) }
  }
  const copy = async () => { try { await navigator.clipboard.writeText(link); setCopied(true); setTimeout(() => setCopied(false), 1600) } catch { /* presse-papiers indisponible */ } }
  return (
    <Card title="Lien d'accès du propriétaire">
      <p style={{ fontSize: '12.5px', color: MUT, lineHeight: 1.55, margin: '0 0 12px' }}>
        Le propriétaire ouvre cette page par un <b>lien direct avec jeton</b> — sans mot de passe.
        Le lien n'est affiché qu'une seule fois : copiez-le et transmettez-le lui. Regénérer ou révoquer coupe l'ancien lien.
      </p>
      {link ? (
        <div style={{ marginBottom: 12 }}>
          <div style={{ display: 'flex', gap: 8, alignItems: 'stretch' }}>
            <code style={{ flex: 1, minWidth: 0, fontSize: '11px', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '9px 10px', wordBreak: 'break-all' }}>{link}</code>
            <button onClick={copy} style={{ flex: '0 0 auto', background: '#fff', border: '1px solid rgba(141,29,44,.35)', color: RUBY, borderRadius: 10, padding: '0 14px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer' }}>{copied ? '✓ Copié' : 'Copier'}</button>
          </div>
          <div style={{ fontSize: '11px', color: '#B8842E', marginTop: 6 }}>⚠ Notez-le maintenant — il ne sera plus réaffiché.</div>
        </div>
      ) : (
        <div style={{ fontSize: '12.5px', fontWeight: 600, color: exists ? '#1A6629' : MUT, marginBottom: 12 }}>
          {exists === null ? '…' : exists ? '● Un lien est actif.' : '○ Aucun lien actif pour l’instant.'}
        </div>
      )}
      <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
        <button onClick={generate} disabled={busy} style={{ background: RUBY, color: '#fff', border: 'none', borderRadius: 999, padding: '9px 16px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', opacity: busy ? 0.6 : 1 }}>
          {exists ? '↻ Regénérer le lien' : '🔗 Générer le lien'}
        </button>
        {exists && (
          <button onClick={revoke} disabled={busy} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.16)', color: '#9B2C2C', borderRadius: 999, padding: '9px 16px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', opacity: busy ? 0.6 : 1 }}>
            ✕ Révoquer
          </button>
        )}
      </div>
    </Card>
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
