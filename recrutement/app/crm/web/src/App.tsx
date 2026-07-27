import { useEffect, useRef, useState } from 'react'
import {
  STAGES, ZONES, CANDIDATES, PENDING_ZONE, type Stage, type Candidate, type Note, type Zone, type Opportunity,
  initials, zoneShort, docLabel, clamp, avatar, status, chip,
} from './data'
import { getState, saveState, getOpportunities, setOpportunityLanding } from './api'

const ACCENT = '#8D1D2C'
type View = 'candidates' | 'locations' | 'settings'

interface State {
  view: View
  openIdx: number | null
  openCand: number | null
  stageModalOpen: boolean
  noteDraft: string
  notePrivate: boolean
  showClosure: boolean
  closureNote: string
  stages: Stage[]
  candidates: Candidate[]
  zones: Zone[]
}

const today = () => new Date().toLocaleDateString('fr-BE', { day: '2-digit', month: 'long', year: 'numeric' })

export default function App() {
  const [s, setS] = useState<State>({
    view: 'candidates', openIdx: null, openCand: null, stageModalOpen: false,
    noteDraft: '', notePrivate: false, showClosure: false, closureNote: '',
    stages: STAGES.map((x) => ({ ...x, docs: x.docs.map((d) => ({ ...d })) })),
    candidates: CANDIDATES.map((c) => ({ ...c, docState: { ...c.docState }, notes: c.notes.map((n) => ({ ...n })) })),
    zones: ZONES.map((z) => ({ ...z })),
  })
  // opportunités : hors de l'état persisté du CRM, elles viennent du portail
  const [opps, setOpps] = useState<Opportunity[]>([])
  const modalRef = useRef<HTMLDivElement>(null)
  const N = s.stages.length
  const set = (patch: Partial<State> | ((st: State) => Partial<State>)) =>
    setS((st) => ({ ...st, ...(typeof patch === 'function' ? patch(st) : patch) }))

  // ---- persistence: load from server on mount, save (debounced) on change ----
  const loaded = useRef(false)
  useEffect(() => {
    getState().then((d) => {
      if (d) set({ stages: d.stages, candidates: d.candidates, zones: d.zones && d.zones.length ? d.zones : ZONES })
      loaded.current = true
    })
    getOpportunities().then(setOpps)
  }, [])
  useEffect(() => {
    if (!loaded.current) return
    const t = setTimeout(() => { saveState({ stages: s.stages, candidates: s.candidates, zones: s.zones }) }, 600)
    return () => clearTimeout(t)
  }, [s.stages, s.candidates, s.zones])

  // reload when the tab regains focus (so candidates created by the landing
  // form show up) — but not while a drawer/modal is open mid-edit
  const editingRef = useRef(false)
  editingRef.current = s.openIdx != null || s.openCand != null || s.stageModalOpen || s.showClosure
  useEffect(() => {
    const onFocus = () => {
      if (editingRef.current) return
      getState().then((d) => { if (d) set({ stages: d.stages, candidates: d.candidates, zones: d.zones && d.zones.length ? d.zones : ZONES }) })
      getOpportunities().then(setOpps)
    }
    window.addEventListener('focus', onFocus)
    return () => window.removeEventListener('focus', onFocus)
  }, [])

  useEffect(() => {
    if (s.stageModalOpen && modalRef.current) {
      try { modalRef.current.focus({ preventScroll: true }) } catch { modalRef.current.focus() }
      modalRef.current.scrollTop = 0
    }
  }, [s.stageModalOpen])

  // ---- stage config mutations ----
  const patchCur = (patch: Partial<Stage> | ((c: Stage) => Partial<Stage>)) => set((st) => {
    if (st.openIdx == null) return {}
    const stages = st.stages.slice(); const cur = { ...stages[st.openIdx] }
    Object.assign(cur, typeof patch === 'function' ? patch(cur) : patch); stages[st.openIdx] = cur
    return { stages }
  })
  const patchDocs = (fn: (d: Stage['docs']) => Stage['docs']) => set((st) => {
    if (st.openIdx == null) return {}
    const stages = st.stages.slice(); const cur = { ...stages[st.openIdx] }
    cur.docs = fn(cur.docs.slice()); stages[st.openIdx] = cur; return { stages }
  })
  const addStage = () => set((st) => {
    const stages = st.stages.concat([{ name: 'Nouvelle étape', blocking: false, subject: "Objet de l'e-mail", body: 'Bonjour {prenom},\n\n', docs: [] }])
    return { stages, view: 'settings', openIdx: stages.length - 1 }
  })
  const deleteStage = () => set((st) => {
    if (st.openIdx == null || st.stages.length <= 1) return {}
    const stages = st.stages.slice(); stages.splice(st.openIdx, 1)
    const candidates = st.candidates.map((c) => ({ ...c, stageIdx: clamp(c.stageIdx, stages.length) }))
    return { stages, candidates, openIdx: null }
  })
  const moveStage = (i: number, dir: number) => set((st) => {
    const j = i + dir; if (j < 0 || j >= st.stages.length) return {}
    const stages = st.stages.slice(); const tmp = stages[i]; stages[i] = stages[j]; stages[j] = tmp
    const candidates = st.candidates.map((c) => { let k = c.stageIdx; if (k === i) k = j; else if (k === j) k = i; return { ...c, stageIdx: k } })
    let openIdx = st.openIdx; if (openIdx === i) openIdx = j; else if (openIdx === j) openIdx = i
    return { stages, candidates, openIdx }
  })

  // ---- candidate mutations ----
  const patchCand = (fn: (c: Candidate) => void) => set((st) => {
    if (st.openCand == null) return {}
    const candidates = st.candidates.slice(); const c = { ...candidates[st.openCand], docState: { ...candidates[st.openCand].docState }, notes: candidates[st.openCand].notes.slice() }
    fn(c); candidates[st.openCand] = c; return { candidates }
  })
  const submitNote = () => {
    const t = s.noteDraft.trim(); if (!t) return
    const priv = s.notePrivate
    patchCand((c) => { c.notes = [{ text: t, private: priv, author: 'Vous', date: "à l'instant" } as Note, ...c.notes] })
    set({ noteDraft: '', notePrivate: false })
  }
  const advanceStage = () => { patchCand((c) => { c.stageIdx = Math.min(N - 1, c.stageIdx + 1) }); set({ stageModalOpen: false }) }
  const setCandZone = (zone: string) => patchCand((c) => { c.zone = zone })
  const toggleOppLanding = (o: Opportunity) => {
    setOpps((list) => list.map((x) => (x.id === o.id ? { ...x, onLanding: !x.onLanding } : x)))
    setOpportunityLanding(o.id, !o.onLanding)
  }
  const confirmClosure = () => {
    const note = s.closureNote.trim()
    patchCand((c) => { c.closed = true; c.closureNote = note; c.closedDate = today(); c.waiting = false })
    set({ showClosure: false, stageModalOpen: false, closureNote: '' })
  }

  // ================= derived =================
  const cur = s.openIdx == null ? null : s.stages[s.openIdx]
  const ci = s.openCand
  const cd = ci == null ? null : s.candidates[ci]
  const csidx = cd ? clamp(cd.stageIdx, N) : 0
  const mStage = cd ? s.stages[csidx] : null
  let missingReq = 0
  if (cd && mStage) mStage.docs.forEach((d) => { const ds = cd.docState[csidx + '|' + d.name]; if (d.required && !(ds && ds.received)) missingReq++ })
  const candClosed = cd?.closed ?? false
  const atLast = cd ? csidx >= N - 1 && !candClosed : false
  const canAdvance = cd ? csidx < N - 1 && !(mStage!.blocking && missingReq > 0) && !candClosed : false
  const canClose = atLast && !(mStage!.blocking && missingReq > 0)
  const advanceHint = cd && mStage!.blocking && missingReq > 0 ? `Étape bloquante : ${missingReq} document(s) requis manquant(s).` : ''
  const countWaiting = s.candidates.filter((c) => c.waiting && s.stages[clamp(c.stageIdx, N)].blocking).length
  // candidats sans emplacement attribué (landing « emplacement de mon choix ») —
  // regroupés à part pour qu'ils restent visibles dans la vue par localisation
  const isPending = (z: string) => !z || z === PENDING_ZONE
  const pendingCands = s.candidates.map((c, i) => ({ c, i })).filter((o) => isPending(o.c.zone))
  // un candidat peut être positionné sur une opportunité absente de crm_zones :
  // on lui crée une carte pour qu'il n'échappe pas à la vue
  const zoneNames = new Set(s.zones.map((z) => z.name))
  const extraZones: Zone[] = [...new Set(s.candidates.map((c) => c.zone).filter((z) => !isPending(z) && !zoneNames.has(z)))]
    .map((name) => {
      const o = opps.find((x) => x.name === name)
      return { name, type: o ? 'Emplacement disponible' : 'Emplacement', kind: o ? 'available' : 'target', meta: o?.meta ?? '' }
    })
  const zoneCards = [...s.zones, ...extraZones]
  // choix proposés dans la fiche candidat : zones du CRM + opportunités disponibles
  const zoneOptions = [...new Set([
    ...s.zones.map((z) => z.name),
    ...opps.map((o) => o.name),
    ...(cd && !isPending(cd.zone) ? [cd.zone] : []),
  ])]

  return (
    <>
      <div className="crm-app" style={{ fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: '#232220', background: '#FCFBF8', minHeight: '100vh', WebkitFontSmoothing: 'antialiased' }}>
        {/* HEADER */}
        <header style={{ position: 'sticky', top: 0, zIndex: 50, background: 'rgba(252,251,248,.92)', backdropFilter: 'blur(12px)', borderBottom: '1px solid rgba(35,34,32,.07)' }}>
          <div style={{ maxWidth: 1120, margin: '0 auto', padding: '13px 28px', display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 18 }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: 16, minWidth: 0 }}>
              <img src="img/logo.png" alt="L'Atelier By" style={{ height: 19, width: 'auto', display: 'block' }} />
              <span style={{ width: 1, height: 20, background: 'rgba(35,34,32,.14)' }} />
              <span style={{ fontSize: '10.5px', letterSpacing: '.2em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, whiteSpace: 'nowrap' }}>CRM · Recrutement</span>
            </div>
            <div style={{ display: 'flex', alignItems: 'center', gap: 6 }}>
              <Tab active={s.view === 'candidates'} onClick={() => set({ view: 'candidates', openIdx: null, openCand: null })} icon={<><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" /><circle cx="9" cy="7" r="4" /><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13A4 4 0 0 1 16 11" /></>}>Candidats</Tab>
              <Tab active={s.view === 'locations'} onClick={() => set({ view: 'locations', openIdx: null, openCand: null })} icon={<><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0Z" /><circle cx="12" cy="10" r="3" /></>}>Par localisation</Tab>
              <span style={{ width: 1, height: 22, background: 'rgba(35,34,32,.12)', margin: '0 6px' }} />
              <button className="crm-gear" onClick={() => set({ view: 'settings', openIdx: null, openCand: null })} aria-label="Paramètres des étapes" style={{ width: 38, height: 38, flex: '0 0 auto', borderRadius: 10, border: '1px solid ' + (s.view === 'settings' ? ACCENT : 'rgba(35,34,32,.12)'), background: s.view === 'settings' ? ACCENT : '#fff', color: s.view === 'settings' ? '#fff' : '#5C5950', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center', transition: 'all .2s' }}>
                <Gear />
              </button>
            </div>
          </div>
        </header>

        <main style={{ maxWidth: 1120, margin: '0 auto', padding: '38px 28px 90px' }}>
          {s.view === 'candidates' && (
            <div style={{ animation: 'crmUp .3s ease' }}>
              <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 16, flexWrap: 'wrap', marginBottom: 24 }}>
                <div>
                  <p style={eyebrow}>Pipeline de recrutement</p>
                  <h1 style={h1}>Candidats en suivi</h1>
                </div>
                <div style={{ display: 'flex', gap: 20 }}>
                  <div style={{ textAlign: 'right' }}><div style={{ fontSize: '26px', fontWeight: 600, letterSpacing: '-.02em' }}>{s.candidates.length}</div><div style={{ fontSize: '11.5px', color: '#8A847C' }}>en cours</div></div>
                  <div style={{ textAlign: 'right' }}><div style={{ fontSize: '26px', fontWeight: 600, letterSpacing: '-.02em', color: ACCENT }}>{countWaiting}</div><div style={{ fontSize: '11.5px', color: '#8A847C' }}>en attente</div></div>
                </div>
              </div>
              <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, overflow: 'hidden', boxShadow: '0 1px 2px rgba(28,59,46,.04),0 6px 22px rgba(28,59,46,.04)' }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 16, padding: '12px 22px', background: '#F9F8F5', borderBottom: '1px solid rgba(35,34,32,.08)', fontSize: '10.5px', letterSpacing: '.1em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600 }}>
                  <span style={{ flex: 1, minWidth: 0 }}>Candidat</span>
                  <span className="crm-hidecol" style={{ width: 150, flex: '0 0 auto' }}>Localisation</span>
                  <span style={{ width: 210, flex: '0 0 auto' }}>Étape actuelle</span>
                  <span style={{ width: 120, flex: '0 0 auto' }}>Statut</span>
                  <span className="crm-hidecol" style={{ width: 34, flex: '0 0 auto' }} />
                </div>
                {s.candidates.map((c, i) => {
                  const sidx = clamp(c.stageIdx, N); const stg = s.stages[sidx]; const st = status(c, s.stages)
                  return (
                    <div key={i} className="crm-row" onClick={() => set({ openCand: i })} style={{ display: 'flex', alignItems: 'center', gap: 16, padding: '15px 22px', borderBottom: '1px solid rgba(35,34,32,.06)', cursor: 'pointer', transition: 'background .18s' }}>
                      <div style={{ flex: 1, minWidth: 0, display: 'flex', alignItems: 'center', gap: 13 }}>
                        <span style={avatar(i)}>{initials(c.name)}</span>
                        <div style={{ minWidth: 0 }}>
                          <div style={{ fontSize: '14.5px', fontWeight: 600, letterSpacing: '-.01em', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{c.name}</div>
                          <div style={{ fontSize: '12px', color: '#8A847C', marginTop: 1 }}>Mis à jour {c.updated}</div>
                        </div>
                      </div>
                      <div className="crm-hidecol" style={{ width: 150, flex: '0 0 auto', fontSize: '12.5px', color: '#5C5950', display: 'flex', alignItems: 'center', gap: 6 }}>
                        <Pin sm /><span style={{ whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', color: isPending(c.zone) ? '#B8B2A8' : undefined }}>{c.zone ? zoneShort(c.zone) : PENDING_ZONE}</span>
                      </div>
                      <div style={{ width: 210, flex: '0 0 auto' }}>
                        <div style={{ display: 'flex', alignItems: 'baseline', justifyContent: 'space-between', gap: 8, marginBottom: 6 }}><span style={{ fontSize: '12.5px', fontWeight: 600, color: '#232220', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{stg.name}</span><span style={{ fontSize: '11px', color: '#B8B2A8', flex: '0 0 auto' }}>{sidx + 1}/{N}</span></div>
                        <div style={{ height: 5, borderRadius: 5, background: '#EFEAE1', overflow: 'hidden' }}><div style={{ width: ((sidx + 1) / N * 100) + '%', height: '100%', background: ACCENT, borderRadius: 5, transition: 'width .3s' }} /></div>
                      </div>
                      <div style={{ width: 120, flex: '0 0 auto' }}><span style={chip(st)}>{st.label}</span></div>
                      <div className="crm-hidecol" style={{ width: 34, flex: '0 0 auto', display: 'flex', justifyContent: 'flex-end' }}><Chevron /></div>
                    </div>
                  )
                })}
              </div>
            </div>
          )}

          {s.view === 'locations' && (
            <div style={{ animation: 'crmUp .3s ease' }}>
              <div style={{ marginBottom: 24 }}>
                <p style={eyebrow}>Répartition géographique</p>
                <h1 style={{ ...h1, marginBottom: 10 }}>Candidats par localisation</h1>
                <p style={{ fontSize: '14.5px', lineHeight: 1.6, color: '#8A847C', margin: 0, maxWidth: '58ch' }}>Quels candidats sont positionnés sur quel emplacement ou quelle zone de développement.</p>
              </div>
              <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill,minmax(320px,1fr))', gap: 16 }}>
                {zoneCards.map((z) => {
                  const list = s.candidates.map((c, i) => ({ c, i })).filter((o) => o.c.zone === z.name)
                  const typeStyle: React.CSSProperties = z.kind === 'available'
                    ? { fontSize: '11px', fontWeight: 600, color: '#6b4420', background: '#F7EFE6', borderRadius: 6, padding: '2px 8px' }
                    : z.kind === 'shop' ? { fontSize: '11px', fontWeight: 600, color: '#1A6629', background: '#E7F2EA', borderRadius: 6, padding: '2px 8px' }
                      : { fontSize: '11px', fontWeight: 600, color: '#8A847C', background: '#F1ECE4', borderRadius: 6, padding: '2px 8px' }
                  return (
                    <div key={z.name} className="crm-card" style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: 20, boxShadow: '0 1px 2px rgba(28,59,46,.04)', transition: 'border-color .2s,box-shadow .25s' }}>
                      <div style={{ display: 'flex', alignItems: 'flex-start', justifyContent: 'space-between', gap: 12, marginBottom: 16 }}>
                        <div style={{ minWidth: 0 }}>
                          <div style={{ fontSize: '15.5px', fontWeight: 600, letterSpacing: '-.01em' }}>{z.name}</div>
                          <div style={{ display: 'inline-flex', alignItems: 'center', gap: 6, marginTop: 6 }}><span style={typeStyle}>{z.type}</span><span style={{ fontSize: '11.5px', color: '#B8B2A8' }}>{z.meta}</span></div>
                        </div>
                        <span style={{ width: 34, height: 34, flex: '0 0 auto', borderRadius: 10, background: '#232220', color: '#FCFBF8', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '14px', fontWeight: 600 }}>{list.length}</span>
                      </div>
                      <div style={{ display: 'flex', flexDirection: 'column', gap: 9 }}>
                        {list.map(({ c, i }) => <ZoneCandRow key={i} c={c} i={i} stages={s.stages} onOpen={() => set({ openCand: i })} />)}
                        {list.length === 0 && <div style={{ fontSize: '12.5px', color: '#B8B2A8', padding: '6px 10px' }}>Aucun candidat positionné.</div>}
                      </div>
                    </div>
                  )
                })}
                {pendingCands.length > 0 && (
                  <div className="crm-card" style={{ background: '#fff', border: '1px dashed rgba(35,34,32,.2)', borderRadius: 16, padding: 20, transition: 'border-color .2s,box-shadow .25s' }}>
                    <div style={{ display: 'flex', alignItems: 'flex-start', justifyContent: 'space-between', gap: 12, marginBottom: 16 }}>
                      <div style={{ minWidth: 0 }}>
                        <div style={{ fontSize: '15.5px', fontWeight: 600, letterSpacing: '-.01em' }}>{PENDING_ZONE}</div>
                        <div style={{ display: 'inline-flex', alignItems: 'center', gap: 6, marginTop: 6 }}>
                          <span style={{ fontSize: '11px', fontWeight: 600, color: '#8A847C', background: '#F1ECE4', borderRadius: 6, padding: '2px 8px', whiteSpace: 'nowrap' }}>Emplacement à définir</span>
                        </div>
                      </div>
                      <span style={{ width: 34, height: 34, flex: '0 0 auto', borderRadius: 10, background: '#F1ECE4', color: '#5C5950', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '14px', fontWeight: 600 }}>{pendingCands.length}</span>
                    </div>
                    <div style={{ display: 'flex', flexDirection: 'column', gap: 9 }}>
                      {pendingCands.map(({ c, i }) => <ZoneCandRow key={i} c={c} i={i} stages={s.stages} onOpen={() => set({ openCand: i })} />)}
                    </div>
                    <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 14, paddingTop: 12, borderTop: '1px solid rgba(35,34,32,.08)', lineHeight: 1.45 }}>Ouvrez un candidat pour lui attribuer un emplacement.</div>
                  </div>
                )}
              </div>

              {/* Emplacements proposés aux visiteurs de la page franchise */}
              <div className="crm-card" style={{ marginTop: 28, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: 22, boxShadow: '0 1px 2px rgba(28,59,46,.04)', transition: 'border-color .2s,box-shadow .25s' }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 9, marginBottom: 8, color: ACCENT }}><Pin /><span style={sectionLabel}>Proposés sur la page franchise</span></div>
                <p style={{ fontSize: '13px', lineHeight: 1.55, color: '#8A847C', margin: '0 0 6px', maxWidth: '68ch' }}>
                  Les emplacements cochés apparaissent dans la liste « Emplacement souhaité » du formulaire de contact. Ils viennent des opportunités marquées « Disponible ».
                </p>
                {opps.length > 0 && opps[0].ready === false && (
                  <div style={{ display: 'flex', alignItems: 'flex-start', gap: 10, background: '#F9EEF0', border: '1px solid rgba(141,29,44,.16)', borderRadius: 12, padding: '12px 14px', margin: '10px 0 4px' }}>
                    <Alert />
                    <span style={{ fontSize: '12.5px', lineHeight: 1.5, color: '#5C5950' }}>
                      <b style={{ color: ACCENT, fontWeight: 600 }}>Migration à passer.</b> Importez <code style={{ fontSize: '11.5px', background: '#F4EFE8', borderRadius: 4, padding: '1px 5px' }}>db/landing-zones.sql</code> dans phpMyAdmin pour pouvoir publier des emplacements sur la page franchise.
                    </span>
                  </div>
                )}
                {opps.map((o) => (
                  <label key={o.id} style={{ display: 'flex', alignItems: 'flex-start', gap: 12, padding: '13px 0', borderTop: '1px solid rgba(35,34,32,.07)', cursor: o.ready === false ? 'default' : 'pointer', opacity: o.ready === false ? 0.6 : 1 }}>
                    <input type="checkbox" checked={o.onLanding} disabled={o.ready === false} onChange={() => toggleOppLanding(o)} style={{ width: 16, height: 16, flex: '0 0 auto', marginTop: 2, accentColor: ACCENT, cursor: o.ready === false ? 'default' : 'pointer' }} />
                    <span style={{ flex: 1, minWidth: 0 }}>
                      <span style={{ display: 'block', fontSize: '14px', fontWeight: 600, letterSpacing: '-.01em' }}>{o.name}</span>
                      <span style={{ display: 'block', fontSize: '12px', color: '#8A847C', marginTop: 2 }}>{o.meta} · {o.status}</span>
                    </span>
                    <span style={{ flex: '0 0 auto', fontSize: '11px', fontWeight: 600, borderRadius: 999, padding: '3px 10px', ...(o.onLanding ? { color: '#1A6629', background: '#E7F2EA' } : { color: '#8A847C', background: '#F1ECE4' }) }}>
                      {o.onLanding ? 'Sur le site' : 'Masqué'}
                    </span>
                  </label>
                ))}
                {opps.length === 0 && <div style={{ fontSize: '12.5px', color: '#B8B2A8', paddingTop: 12, borderTop: '1px solid rgba(35,34,32,.07)' }}>Aucune opportunité disponible pour le moment.</div>}
              </div>
            </div>
          )}

          {s.view === 'settings' && (
            <div style={{ animation: 'crmUp .3s ease' }}>
              <div style={{ marginBottom: 24 }}>
                <p style={eyebrow}>Paramètres</p>
                <h1 style={{ ...h1, marginBottom: 10 }}>Les étapes du parcours</h1>
                <p style={{ fontSize: '14.5px', lineHeight: 1.6, color: '#8A847C', margin: 0, maxWidth: '60ch' }}>Un modèle d'e-mail, les documents à fournir et le caractère bloquant — configurés une fois, appliqués à tous les candidats. Cliquez sur l'engrenage d'une étape.</p>
              </div>
              <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
                {s.stages.map((stg, i) => (
                  <div key={i} className="crm-card" style={{ position: 'relative', display: 'flex', alignItems: 'center', gap: 18, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '18px 20px', boxShadow: '0 1px 2px rgba(28,59,46,.04)', transition: 'border-color .2s,box-shadow .25s' }}>
                    {s.openIdx === i && <span style={{ position: 'absolute', left: 0, top: 14, bottom: 14, width: 3, borderRadius: '0 3px 3px 0', background: ACCENT }} />}
                    <div style={{ width: 40, height: 40, borderRadius: '50%', display: 'flex', alignItems: 'center', justifyContent: 'center', fontWeight: 600, fontSize: '15px', flex: '0 0 auto', letterSpacing: '-.01em', background: s.openIdx === i ? ACCENT : '#232220', color: '#FCFBF8' }}>{i + 1}</div>
                    <div style={{ flex: 1, minWidth: 0 }}>
                      <div style={{ fontSize: '15.5px', fontWeight: 600, letterSpacing: '-.01em' }}>{stg.name}</div>
                      <div style={{ display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: 8, marginTop: 10 }}>
                        <span style={{ display: 'inline-flex', alignItems: 'center', gap: 7, maxWidth: 340, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.08)', borderRadius: 8, padding: '5px 11px', fontSize: '12px', color: '#5C5950', minWidth: 0 }}>
                          <MailSm /><span style={{ overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{stg.subject}</span>
                        </span>
                        <span style={stg.docs.length === 0 ? { display: 'inline-flex', alignItems: 'center', gap: 7, borderRadius: 8, padding: '5px 11px', fontSize: '12px', color: '#B8B2A8' } : { display: 'inline-flex', alignItems: 'center', gap: 7, background: '#F7EFE6', border: '1px solid rgba(107,68,32,.14)', borderRadius: 8, padding: '5px 11px', fontSize: '12px', fontWeight: 500, color: '#6b4420' }}>
                          <FileSm />{docLabel(stg.docs.length)}
                        </span>
                        {stg.blocking
                          ? <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, background: '#F9EEF0', border: '1px solid rgba(141,29,44,.16)', borderRadius: 8, padding: '5px 11px', fontSize: '12px', fontWeight: 600, color: ACCENT }}><LockSm />Bloquant</span>
                          : <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, borderRadius: 8, padding: '5px 4px', fontSize: '12px', color: '#B8B2A8' }}>Non bloquant</span>}
                      </div>
                    </div>
                    <div style={{ display: 'flex', flexDirection: 'column', gap: 2, flex: '0 0 auto' }}>
                      <button onClick={() => moveStage(i, -1)} aria-label="Monter" style={arrowBtn(i === 0)}><ChevUp /></button>
                      <button onClick={() => moveStage(i, 1)} aria-label="Descendre" style={arrowBtn(i === N - 1)}><ChevDown /></button>
                    </div>
                    <button className="crm-gear" onClick={() => set({ openIdx: i })} aria-label="Configurer l'étape" style={{ width: 38, height: 38, flex: '0 0 auto', borderRadius: 10, border: '1px solid rgba(35,34,32,.12)', background: '#fff', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center', transition: 'all .2s' }}><Gear stroke="#5C5950" /></button>
                  </div>
                ))}
                <button className="crm-add" onClick={addStage} style={{ display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 8, border: '1px dashed rgba(35,34,32,.2)', background: '#F9F8F5', color: '#8A847C', borderRadius: 16, padding: 16, fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', transition: 'all .2s' }}><Plus />Ajouter une étape</button>
              </div>
            </div>
          )}
        </main>

        {/* STAGE CONFIG DRAWER */}
        {cur && (
          <Drawer onClose={() => set({ openIdx: null })} title={cur.name} eyebrowText={`Étape ${s.openIdx! + 1} · Paramètres`}>
            <section style={{ marginBottom: 24 }}>
              <label style={drawerLabel}>Nom de l'étape</label>
              <input className="crm-in" value={cur.name} onChange={(e) => patchCur({ name: e.target.value })} style={{ ...drawerInput, fontSize: '15px', fontWeight: 600 }} />
            </section>
            <section style={{ marginBottom: 28 }}>
              <SectionHead icon={<><rect x="3" y="5" width="18" height="14" rx="2" /><path d="m3 7 9 6 9-6" /></>}>Modèle d'e-mail</SectionHead>
              <label style={{ display: 'block', fontSize: '12px', color: '#8A847C', marginBottom: 6 }}>Objet</label>
              <input className="crm-in" value={cur.subject} onChange={(e) => patchCur({ subject: e.target.value })} style={{ ...drawerInput, fontSize: '14px', fontWeight: 600, marginBottom: 14 }} />
              <label style={{ display: 'block', fontSize: '12px', color: '#8A847C', marginBottom: 6 }}>Corps du message</label>
              <textarea className="crm-in" rows={8} value={cur.body} onChange={(e) => patchCur({ body: e.target.value })} style={{ ...drawerInput, fontSize: '13.5px', lineHeight: 1.6, color: '#5C5950', resize: 'vertical' }} />
              <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6, marginTop: 10 }}>
                <span style={{ fontSize: '11px', color: '#B8B2A8', marginRight: 2 }}>Variables :</span>
                {['{prenom}', '{nom}', '{zone}', '{date}'].map((v) => <code key={v} style={{ fontSize: '11px', background: '#F4EFE8', color: '#6b4420', borderRadius: 5, padding: '2px 7px' }}>{v}</code>)}
              </div>
            </section>
            <section style={{ marginBottom: 28, borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 24 }}>
              <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, marginBottom: 14 }}>
                <SectionHead icon={<><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><path d="M14 2v6h6" /></>} noMargin>Documents à fournir</SectionHead>
                <span style={{ fontSize: '11.5px', color: '#B8B2A8' }}>{docLabel(cur.docs.length)}</span>
              </div>
              <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
                {cur.docs.map((d, di) => (
                  <div key={di} style={{ display: 'flex', alignItems: 'center', gap: 12, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '11px 12px 11px 14px' }}>
                    <span style={{ width: 32, height: 32, flex: '0 0 auto', borderRadius: 9, background: '#F4EFE8', display: 'flex', alignItems: 'center', justifyContent: 'center' }}><FileSm stroke="#6b4420" big /></span>
                    <div style={{ flex: 1, minWidth: 0 }}>
                      <input className="crm-in" value={d.name} onChange={(e) => patchDocs((docs) => { docs[di] = { ...docs[di], name: e.target.value }; return docs })} style={{ width: '100%', boxSizing: 'border-box', border: '1px solid transparent', background: 'none', borderRadius: 7, fontSize: '14px', fontWeight: 600, color: '#232220', outline: 'none', padding: '3px 6px', margin: '-3px -6px 3px', transition: 'border-color .2s,background .2s' }} />
                      {d.required
                        ? <button onClick={() => patchDocs((docs) => { docs[di] = { ...docs[di], required: false }; return docs })} style={{ display: 'inline-flex', alignItems: 'center', gap: 6, border: 'none', cursor: 'pointer', background: '#F9EEF0', color: ACCENT, borderRadius: 999, padding: '4px 10px', fontSize: '11.5px', fontWeight: 600 }}><span style={{ width: 6, height: 6, borderRadius: '50%', background: ACCENT }} />Obligatoire</button>
                        : <button onClick={() => patchDocs((docs) => { docs[di] = { ...docs[di], required: true }; return docs })} style={{ display: 'inline-flex', alignItems: 'center', gap: 6, border: '1px solid rgba(35,34,32,.14)', cursor: 'pointer', background: '#fff', color: '#8A847C', borderRadius: 999, padding: '3px 10px', fontSize: '11.5px', fontWeight: 500 }}><span style={{ width: 6, height: 6, borderRadius: '50%', border: '1.5px solid #B8B2A8' }} />Facultatif</button>}
                    </div>
                    <button className="crm-trash" onClick={() => patchDocs((docs) => { docs.splice(di, 1); return docs })} aria-label="Supprimer" style={{ width: 32, height: 32, flex: '0 0 auto', borderRadius: 8, border: 'none', background: '#F9F8F5', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center', transition: 'background .2s' }}><Trash /></button>
                  </div>
                ))}
                {cur.docs.length === 0 && <div style={{ textAlign: 'center', padding: 14, fontSize: '13px', color: '#B8B2A8', border: '1px dashed rgba(35,34,32,.14)', borderRadius: 12 }}>Aucun document requis à cette étape.</div>}
                <button className="crm-add" onClick={() => patchDocs((docs) => { docs.push({ name: 'Nouveau document', required: true }); return docs })} style={{ display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 8, border: '1px dashed rgba(35,34,32,.2)', background: '#F9F8F5', color: '#8A847C', borderRadius: 12, padding: 12, fontSize: '13px', fontWeight: 600, cursor: 'pointer', transition: 'all .2s' }}><Plus />Ajouter un document</button>
              </div>
            </section>
            <section style={{ borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 24, marginBottom: 26 }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 14, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 14, padding: '16px 18px' }}>
                <span style={{ width: 38, height: 38, flex: '0 0 auto', borderRadius: 10, background: '#F9EEF0', display: 'flex', alignItems: 'center', justifyContent: 'center' }}><LockSm big /></span>
                <div style={{ flex: 1, minWidth: 0 }}><div style={{ fontSize: '14.5px', fontWeight: 600 }}>Étape bloquante</div><div style={{ fontSize: '12px', color: '#8A847C', marginTop: 2, lineHeight: 1.45 }}>Le candidat ne peut pas avancer tant que cette étape n'est pas validée.</div></div>
                <button onClick={() => patchCur((c) => ({ blocking: !c.blocking }))} aria-label="Basculer" style={{ width: 46, height: 27, flex: '0 0 auto', borderRadius: 999, border: 'none', cursor: 'pointer', background: cur.blocking ? ACCENT : '#DDD8CF', position: 'relative', transition: 'background .2s' }}><span style={{ position: 'absolute', top: 3, left: cur.blocking ? 22 : 3, width: 21, height: 21, borderRadius: '50%', background: '#fff', transition: 'left .2s' }} /></button>
              </div>
            </section>
            <button className="crm-cta" onClick={() => set({ openIdx: null })} style={{ width: '100%', background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: 14, fontSize: '14px', fontWeight: 600, cursor: 'pointer', transition: 'filter .2s' }}>Terminé</button>
            {N > 1 && <button className="crm-trash" onClick={deleteStage} style={{ width: '100%', marginTop: 10, background: 'none', border: 'none', color: '#8A847C', borderRadius: 999, padding: 10, fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 7, transition: 'background .2s' }}><Trash />Supprimer cette étape</button>}
            <p style={{ textAlign: 'center', fontSize: '11.5px', color: '#B8B2A8', margin: '12px 0 0' }}>Les modifications sont enregistrées automatiquement.</p>
          </Drawer>
        )}

        {/* CANDIDATE DRAWER */}
        {cd && (
          <div style={{ position: 'fixed', inset: 0, zIndex: 100 }}>
            <div onClick={() => set({ openCand: null, stageModalOpen: false })} style={overlay} />
            <div style={drawerPanel}>
              <div style={{ ...drawerHead, alignItems: 'center' }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 13, minWidth: 0 }}>
                  <span style={avatar(ci!, 44)}>{initials(cd.name)}</span>
                  <div style={{ minWidth: 0 }}>
                    <div style={{ fontSize: '20px', fontWeight: 400, letterSpacing: '-.01em', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{cd.name}</div>
                    <div style={{ fontSize: '12px', color: '#8A847C', display: 'flex', alignItems: 'center', gap: 5, marginTop: 2 }}><Pin sm />{cd.zone || PENDING_ZONE}</div>
                  </div>
                </div>
                <div style={{ display: 'flex', alignItems: 'center', gap: 8, flex: '0 0 auto' }}>
                  <button className="crm-gear" onClick={() => window.print()} aria-label="Imprimer le parcours" style={{ width: 34, height: 34, borderRadius: 9, border: '1px solid rgba(35,34,32,.12)', background: '#fff', color: '#5C5950', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center', transition: 'all .2s' }}><Printer /></button>
                  <button onClick={() => set({ openCand: null, stageModalOpen: false })} aria-label="Fermer" style={closeBtn}><Close /></button>
                </div>
              </div>
              <div style={{ padding: 24 }}>
                {candClosed && (
                  <div style={{ background: '#E7F2EA', border: '1px solid rgba(26,102,41,.2)', borderRadius: 14, padding: '16px 18px', marginBottom: 20 }}>
                    <div style={{ display: 'flex', alignItems: 'center', gap: 9, marginBottom: 8 }}><CheckCircle /><span style={{ fontSize: '13.5px', fontWeight: 600, color: '#1A6629' }}>Parcours clôturé · {cd.closedDate}</span></div>
                    <div style={{ fontSize: '13px', lineHeight: 1.55, color: '#3F5B4C' }}>{cd.closureNote}</div>
                    <button className="crm-add" onClick={() => window.print()} style={{ marginTop: 12, display: 'inline-flex', alignItems: 'center', gap: 7, border: '1px solid rgba(26,102,41,.3)', background: '#fff', color: '#1A6629', borderRadius: 999, padding: '8px 14px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer' }}><Printer sm />Imprimer le dossier complet</button>
                  </div>
                )}
                <button className="crm-card" onClick={() => set({ stageModalOpen: true })} style={{ width: '100%', textAlign: 'left', display: 'flex', alignItems: 'center', gap: 12, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 14, padding: '15px 18px', marginBottom: 24, cursor: 'pointer', transition: 'border-color .2s,box-shadow .25s' }}>
                  <span style={chip(status(cd, s.stages))}>{status(cd, s.stages).label}</span>
                  <div style={{ flex: 1, minWidth: 0 }}>
                    <div style={{ fontSize: '13px', color: '#5C5950' }}>Étape {csidx + 1}/{N} · <b style={{ color: '#232220', fontWeight: 600 }}>{mStage!.name}</b></div>
                    <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 2 }}>Gérer les documents & annotations</div>
                  </div>
                  <Chevron />
                </button>
                <div style={{ display: 'flex', alignItems: 'center', gap: 9, marginBottom: 14, color: ACCENT }}><Pin /><span style={sectionLabel}>Localisation</span></div>
                <select className="crm-in" value={cd.zone || PENDING_ZONE} onChange={(e) => setCandZone(e.target.value)} style={{ ...drawerInput, fontSize: '14px', fontWeight: 600, cursor: 'pointer', marginBottom: 8 }}>
                  <option value={PENDING_ZONE}>{PENDING_ZONE}</option>
                  {zoneOptions.map((n) => <option key={n} value={n}>{n}</option>)}
                </select>
                <div style={{ fontSize: '11.5px', color: '#8A847C', marginBottom: 24, lineHeight: 1.45 }}>« {PENDING_ZONE} » tant que le candidat n'a pas d'emplacement attribué.</div>
                <div style={{ display: 'flex', alignItems: 'center', gap: 9, marginBottom: 16 }}><CheckCircle stroke={ACCENT} /><span style={sectionLabel}>Progression du parcours</span></div>
                <div style={{ display: 'flex', flexDirection: 'column' }}>
                  {s.stages.map((stg, i) => {
                    const done = i < csidx, current = i === csidx
                    return (
                      <div key={i} style={{ display: 'flex', gap: 14 }}>
                        <div style={{ display: 'flex', flexDirection: 'column', alignItems: 'center', flex: '0 0 auto' }}>
                          <span style={{ width: 24, height: 24, borderRadius: '50%', flex: '0 0 auto', display: 'flex', alignItems: 'center', justifyContent: 'center', background: done ? '#1A6629' : current ? ACCENT : '#EFEAE1', border: done || current ? 'none' : '1px solid rgba(35,34,32,.12)' }}>
                            {done && <Check white />}{current && <span style={{ width: 8, height: 8, borderRadius: '50%', background: '#fff' }} />}
                          </span>
                          {i < N - 1 && <span style={{ width: 2, flex: 1, minHeight: 14, background: done ? '#1A6629' : '#EFEAE1', margin: '2px 0' }} />}
                        </div>
                        <div style={{ paddingBottom: 16, minWidth: 0 }}>
                          <div style={{ fontSize: '13.5px', fontWeight: current ? 600 : 500, color: current ? '#232220' : done ? '#5C5950' : '#B8B2A8' }}>{stg.name}</div>
                          {current && <div style={{ fontSize: '12px', color: ACCENT, marginTop: 2 }}>Étape en cours</div>}
                        </div>
                      </div>
                    )
                  })}
                </div>
                <div style={{ borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 22, marginTop: 6 }}>
                  <div style={{ display: 'flex', alignItems: 'center', gap: 9, marginBottom: 14 }}><FileSm stroke={ACCENT} big /><span style={sectionLabel}>Documents · étape en cours</span></div>
                  <div style={{ display: 'flex', flexDirection: 'column', gap: 9 }}>
                    {mStage!.docs.map((d, i) => (
                      <div key={i} style={{ display: 'flex', alignItems: 'center', gap: 11, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 11, padding: '11px 14px' }}>
                        <span style={{ width: 30, height: 30, flex: '0 0 auto', borderRadius: 8, background: '#F4EFE8', display: 'flex', alignItems: 'center', justifyContent: 'center' }}><FileSm stroke="#6b4420" big /></span>
                        <div style={{ flex: 1, minWidth: 0 }}><div style={{ fontSize: '13.5px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{d.name}</div></div>
                        <span style={d.required ? reqBadge : optBadge}>{d.required ? 'Requis' : 'Facultatif'}</span>
                      </div>
                    ))}
                    {mStage!.docs.length === 0 && <div style={{ fontSize: '12.5px', color: '#B8B2A8', padding: '4px 2px' }}>Aucun document requis à cette étape.</div>}
                  </div>
                </div>
              </div>
            </div>
          </div>
        )}

        {/* STAGE MODAL */}
        {cd && s.stageModalOpen && (
          <div style={{ position: 'fixed', inset: 0, zIndex: 120, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20 }}>
            <div onClick={() => set({ stageModalOpen: false, noteDraft: '', notePrivate: false })} style={{ position: 'absolute', inset: 0, background: 'rgba(35,34,32,.46)', backdropFilter: 'blur(3px)' }} />
            <div ref={modalRef} tabIndex={-1} style={{ position: 'relative', width: 'min(560px,96vw)', maxHeight: '88vh', overflowY: 'auto', background: '#FCFBF8', borderRadius: 16, boxShadow: '0 24px 60px rgba(28,59,46,.26)', outline: 'none', animation: 'crmUp .25s ease' }}>
              <div style={{ position: 'sticky', top: 0, zIndex: 2, background: 'rgba(252,251,248,.96)', backdropFilter: 'blur(10px)', borderBottom: '1px solid rgba(35,34,32,.08)', padding: '20px 24px', display: 'flex', alignItems: 'flex-start', justifyContent: 'space-between', gap: 14 }}>
                <div style={{ minWidth: 0 }}>
                  <div style={{ fontSize: '10.5px', letterSpacing: '.18em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 6 }}>Étape en cours · {cd.name}</div>
                  <div style={{ fontSize: '20px', fontWeight: 400, letterSpacing: '-.01em' }}>Étape {csidx + 1} · {mStage!.name}</div>
                </div>
                <button onClick={() => set({ stageModalOpen: false, noteDraft: '', notePrivate: false })} aria-label="Fermer" style={closeBtn}><Close /></button>
              </div>
              <div style={{ padding: '22px 24px' }}>
                <section style={{ marginBottom: 26 }}>
                  <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 10, marginBottom: 14 }}>
                    <SectionHead icon={<><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><path d="M14 2v6h6" /></>} noMargin>Documents</SectionHead>
                    <span style={{ fontSize: '11.5px', color: '#8A847C' }}>{missingReq === 0 ? 'Tous les documents requis sont réunis' : `${missingReq} document(s) requis manquant(s)`}</span>
                  </div>
                  <div style={{ display: 'flex', flexDirection: 'column', gap: 9 }}>
                    {mStage!.docs.map((d, i) => {
                      const key = csidx + '|' + d.name; const ds = cd.docState[key]; const received = !!(ds && ds.received)
                      return (
                        <div key={i} style={{ display: 'flex', alignItems: 'center', gap: 12, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '11px 14px' }}>
                          <span style={{ width: 30, height: 30, flex: '0 0 auto', borderRadius: 8, background: received ? '#E7F2EA' : '#F9EEF0', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>{received ? <Check stroke="#1A6629" /> : <Alert />}</span>
                          <div style={{ flex: 1, minWidth: 0 }}>
                            <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}><span style={{ fontSize: '13.5px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{d.name}</span><span style={d.required ? reqBadgeSm : optBadgeSm}>{d.required ? 'Requis' : 'Facultatif'}</span></div>
                            {received ? <div style={{ fontSize: '11.5px', color: '#1A6629', marginTop: 2, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>Reçu · {ds.file}</div> : <div style={{ fontSize: '11.5px', color: ACCENT, marginTop: 2 }}>Manquant</div>}
                          </div>
                          {received
                            ? <button onClick={() => patchCand((c) => { const o = { ...c.docState }; delete o[key]; c.docState = o })} style={{ flex: '0 0 auto', border: '1px solid rgba(35,34,32,.14)', background: '#fff', color: '#8A847C', borderRadius: 8, padding: '6px 11px', fontSize: '12px', fontWeight: 600, cursor: 'pointer' }}>Retirer</button>
                            : <label style={{ flex: '0 0 auto', display: 'inline-flex', alignItems: 'center', gap: 6, border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '7px 12px', fontSize: '12px', fontWeight: 600, cursor: 'pointer' }}><Paperclip />Joindre<input type="file" onChange={(e) => { const f = e.target.files?.[0]; if (f) { const nm = f.name; patchCand((c) => { c.docState = { ...c.docState, [key]: { received: true, file: nm } } }) } }} style={{ display: 'none' }} /></label>}
                        </div>
                      )
                    })}
                    {mStage!.docs.length === 0 && <div style={{ textAlign: 'center', padding: 14, fontSize: '13px', color: '#B8B2A8', border: '1px dashed rgba(35,34,32,.14)', borderRadius: 12 }}>Aucun document requis à cette étape.</div>}
                  </div>
                </section>
                <section style={{ borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 22 }}>
                  <div style={{ display: 'flex', alignItems: 'center', gap: 9, marginBottom: 14 }}><Speech /><span style={sectionLabel}>Annotations</span></div>
                  <div style={{ display: 'flex', flexDirection: 'column', gap: 10, marginBottom: 16 }}>
                    {cd.notes.map((n, i) => (
                      <div key={i} style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '12px 14px' }}>
                        <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 6 }}>
                          <span style={{ fontSize: '12.5px', fontWeight: 600, color: '#232220' }}>{n.author}</span>
                          <span style={{ fontSize: '11px', color: '#B8B2A8' }}>{n.date}</span>
                          <span style={{ flex: 1 }} />
                          <span style={n.private ? notePrivBadge : notePubBadge}>{n.private ? <><LockTiny />Privée</> : <><EyeTiny />Publique</>}</span>
                        </div>
                        <div style={{ fontSize: '13px', lineHeight: 1.5, color: '#5C5950' }}>{n.text}</div>
                      </div>
                    ))}
                    {cd.notes.length === 0 && <div style={{ fontSize: '12.5px', color: '#B8B2A8', padding: 2 }}>Aucune annotation pour le moment.</div>}
                  </div>
                  <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.12)', borderRadius: 12, padding: 12 }}>
                    <textarea className="crm-in" rows={2} value={s.noteDraft} onChange={(e) => set({ noteDraft: e.target.value })} placeholder="Ajouter une annotation…" style={{ width: '100%', boxSizing: 'border-box', border: 'none', background: 'none', fontSize: '13.5px', lineHeight: 1.5, color: '#232220', outline: 'none', resize: 'vertical' }} />
                    <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginTop: 8 }}>
                      <div style={{ display: 'flex', gap: 3, background: '#F4EFE8', borderRadius: 9, padding: 3, flex: 1, maxWidth: 230 }}>
                        <button onClick={() => set({ notePrivate: false })} style={s.notePrivate ? segOff : { ...segBase, color: '#1A6629', background: '#E7F2EA' }}><EyeTiny />Publique</button>
                        <button onClick={() => set({ notePrivate: true })} style={s.notePrivate ? { ...segBase, color: '#5C5950', background: '#F1ECE4' } : segOff}><LockTiny />Privée</button>
                      </div>
                      <span style={{ flex: 1 }} />
                      <button className="crm-cta" onClick={submitNote} style={{ border: 'none', background: '#232220', color: '#fff', borderRadius: 9, padding: '9px 16px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', transition: 'filter .2s' }}>Ajouter</button>
                    </div>
                    <div style={{ fontSize: '11px', color: '#B8B2A8', marginTop: 8, lineHeight: 1.4 }}>Une annotation <b style={{ color: '#1A6629', fontWeight: 600 }}>publique</b> est visible par le candidat ; une <b style={{ color: '#5C5950', fontWeight: 600 }}>privée</b> reste interne à l'équipe.</div>
                  </div>
                </section>
                <section style={{ borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 20, marginTop: 22 }}>
                  {canAdvance && <button className="crm-cta" onClick={advanceStage} style={{ width: '100%', background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: 14, fontSize: '14px', fontWeight: 600, cursor: 'pointer', transition: 'filter .2s', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 8 }}>Valider l'étape & passer à la suivante<ArrowR /></button>}
                  {canClose && <button className="crm-cta" onClick={() => set({ showClosure: true, closureNote: '' })} style={{ width: '100%', background: '#1A6629', color: '#fff', border: 'none', borderRadius: 999, padding: 14, fontSize: '14px', fontWeight: 600, cursor: 'pointer', transition: 'filter .2s', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 8 }}><CheckCircle white />Clôturer le parcours</button>}
                  {!canAdvance && !canClose && advanceHint && <div style={{ width: '100%', boxSizing: 'border-box', background: '#F4EFE8', color: '#8A847C', borderRadius: 999, padding: 13, fontSize: '13px', fontWeight: 600, textAlign: 'center' }}>{advanceHint}</div>}
                </section>
              </div>
            </div>
          </div>
        )}

        {/* CLOSURE MODAL */}
        {cd && s.showClosure && (
          <div style={{ position: 'fixed', inset: 0, zIndex: 130, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 20 }}>
            <div onClick={() => set({ showClosure: false })} style={{ position: 'absolute', inset: 0, background: 'rgba(35,34,32,.46)', backdropFilter: 'blur(3px)' }} />
            <div style={{ position: 'relative', width: 'min(460px,96vw)', background: '#FCFBF8', borderRadius: 16, boxShadow: '0 24px 60px rgba(28,59,46,.26)', overflow: 'hidden', animation: 'crmUp .25s ease' }}>
              <div style={{ padding: '24px 24px 0' }}>
                <span style={{ width: 44, height: 44, borderRadius: 12, background: '#E7F2EA', display: 'flex', alignItems: 'center', justifyContent: 'center', marginBottom: 14 }}><CheckCircle big /></span>
                <div style={{ fontSize: '21px', fontWeight: 400, letterSpacing: '-.01em', marginBottom: 6 }}>Clôturer le parcours</div>
                <div style={{ fontSize: '13.5px', lineHeight: 1.55, color: '#8A847C', marginBottom: 18 }}>Le parcours de <b style={{ color: '#232220', fontWeight: 600 }}>{cd.name}</b> sera marqué comme terminé. Ajoutez une note de clôture (visible dans le dossier imprimé).</div>
                <label style={{ display: 'block', fontSize: '12px', color: '#8A847C', marginBottom: 6 }}>Note de clôture</label>
                <textarea className="crm-in" rows={4} value={s.closureNote} onChange={(e) => set({ closureNote: e.target.value })} placeholder="Ex. : Boutique ouverte le 12/09. Dossier complet, franchisé opérationnel." style={{ ...drawerInput, fontSize: '13.5px', lineHeight: 1.55, resize: 'vertical' }} />
              </div>
              <div style={{ display: 'flex', gap: 10, padding: '18px 24px 22px' }}>
                <button onClick={() => set({ showClosure: false })} style={{ flex: '0 0 auto', border: '1px solid rgba(35,34,32,.14)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '12px 20px', fontSize: '13.5px', fontWeight: 600, cursor: 'pointer' }}>Annuler</button>
                <button className="crm-cta" onClick={confirmClosure} style={{ flex: 1, background: '#1A6629', color: '#fff', border: 'none', borderRadius: 999, padding: 12, fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', transition: 'filter .2s' }}>Clôturer & valider</button>
              </div>
            </div>
          </div>
        )}
      </div>

      {/* PRINT DOSSIER */}
      <div className="crm-print" style={{ fontFamily: "'Gotham',-apple-system,system-ui,sans-serif", color: '#232220' }}>
        {cd && <PrintDossier cd={cd} stages={s.stages} csidx={csidx} candClosed={candClosed} />}
      </div>
    </>
  )
}

/* ================= print ================= */
function PrintDossier({ cd, stages, csidx, candClosed }: { cd: Candidate; stages: Stage[]; csidx: number; candClosed: boolean }) {
  const N = stages.length
  return (
    <div>
      <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 20, borderBottom: '2px solid #232220', paddingBottom: 16, marginBottom: 24 }}>
        <div>
          <div style={{ fontSize: '11px', letterSpacing: '.2em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 700, marginBottom: 8 }}>L'Atelier By · Dossier candidat</div>
          <div style={{ fontSize: '26px', letterSpacing: '-.01em' }}>{cd.name}</div>
          <div style={{ fontSize: '13px', color: '#5C5950', marginTop: 4 }}>{cd.zone || PENDING_ZONE} · Étape {csidx + 1}/{N} — {stages[csidx].name}</div>
        </div>
        <div style={{ textAlign: 'right', fontSize: '12px', color: '#8A847C' }}>Édité le {today()}</div>
      </div>
      {candClosed && (
        <div style={{ border: '1px solid rgba(26,102,41,.3)', borderRadius: 10, padding: '14px 16px', marginBottom: 24 }}>
          <div style={{ fontSize: '12px', fontWeight: 700, letterSpacing: '.06em', textTransform: 'uppercase', color: '#1A6629', marginBottom: 6 }}>Parcours clôturé · {cd.closedDate}</div>
          <div style={{ fontSize: '13px', lineHeight: 1.55, color: '#3F5B4C' }}>{cd.closureNote}</div>
        </div>
      )}
      {stages.map((stg, i) => {
        const done = i < csidx || candClosed
        const current = i === csidx && !candClosed
        const statusText = done ? 'Terminée' : current ? 'En cours' : 'À venir'
        const stColor = done ? '#1A6629' : current ? '#8D1D2C' : '#B8B2A8'
        const docs = stg.docs.map((d) => {
          const ds = cd.docState[i + '|' + d.name]; const received = !!(ds && ds.received)
          return { name: d.name, required: d.required, received, fileName: received ? ds.file : '', statusLabel: received ? 'Joint' : d.required ? 'Manquant' : 'Non fourni' }
        })
        const attached = docs.filter((x) => x.received)
        return (
          <div key={i}>
            <div style={{ pageBreakInside: 'avoid', marginBottom: 22 }}>
              <div style={{ display: 'flex', alignItems: 'baseline', gap: 12, borderBottom: '1px solid rgba(35,34,32,.15)', paddingBottom: 8, marginBottom: 12 }}>
                <span style={{ fontSize: '16px', fontWeight: 600 }}>Étape {i + 1} — {stg.name}</span>
                <span style={{ flex: 1 }} />
                <span style={{ fontSize: '11px', fontWeight: 700, letterSpacing: '.08em', textTransform: 'uppercase', color: stColor }}>{statusText}</span>
              </div>
              <div style={{ fontSize: '12px', color: '#8A847C', marginBottom: 4 }}>E-mail type — objet</div>
              <div style={{ fontSize: '13.5px', fontWeight: 600, marginBottom: 12 }}>{stg.subject}</div>
              {stg.docs.length > 0 && (
                <>
                  <div style={{ fontSize: '12px', color: '#8A847C', marginBottom: 6 }}>Documents</div>
                  {docs.map((d, di) => (
                    <div key={di} style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '6px 0', borderBottom: '1px dotted rgba(35,34,32,.14)' }}>
                      <span style={{ fontSize: '13px', fontWeight: 600, flex: 1 }}>{d.name} <span style={{ fontWeight: 400, color: '#8A847C' }}>· {d.required ? 'Requis' : 'Facultatif'}</span></span>
                      {d.received && <span style={{ fontSize: '12px', color: '#5C5950' }}>{d.fileName}</span>}
                      <span style={{ fontSize: '11px', fontWeight: 600, color: d.received ? '#1A6629' : '#8D1D2C', border: '1px solid ' + (d.received ? 'rgba(26,102,41,.3)' : 'rgba(141,29,44,.3)'), borderRadius: 999, padding: '2px 9px' }}>{d.statusLabel}</span>
                    </div>
                  ))}
                </>
              )}
            </div>
            {attached.map((a, ai) => (
              <div key={ai} style={{ pageBreakBefore: 'always', border: '1.5px solid #232220', borderRadius: 12, minHeight: '220mm', display: 'flex', flexDirection: 'column', alignItems: 'center', justifyContent: 'center', textAlign: 'center', padding: 40 }}>
                <div style={{ fontSize: '11px', letterSpacing: '.2em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 700, marginBottom: 18 }}>Pièce jointe — Étape {i + 1} · {stg.name}</div>
                <svg width="56" height="56" viewBox="0 0 24 24" fill="none" stroke="#8D1D2C" strokeWidth={1.4} strokeLinecap="round" strokeLinejoin="round" style={{ marginBottom: 18 }}><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><path d="M14 2v6h6" /></svg>
                <div style={{ fontSize: '22px', letterSpacing: '-.01em', marginBottom: 8 }}>{a.name}</div>
                <div style={{ fontSize: '14px', color: '#5C5950' }}>{a.fileName}</div>
                <div style={{ fontSize: '12px', color: '#B8B2A8', marginTop: 24 }}>Le document PDF est inséré ici dans le dossier relié.</div>
              </div>
            ))}
          </div>
        )
      })}
    </div>
  )
}

/* ================= small pieces ================= */
const eyebrow: React.CSSProperties = { fontSize: '11px', letterSpacing: '.22em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, margin: '0 0 10px' }
const h1: React.CSSProperties = { fontWeight: 400, fontSize: '32px', lineHeight: 1.1, letterSpacing: '-.02em', margin: 0 }
const sectionLabel: React.CSSProperties = { fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600 }
const overlay: React.CSSProperties = { position: 'absolute', inset: 0, background: 'rgba(35,34,32,.34)', backdropFilter: 'blur(2px)' }
const drawerPanel: React.CSSProperties = { position: 'absolute', top: 0, right: 0, bottom: 0, width: 'min(468px,94vw)', background: '#FCFBF8', boxShadow: '-16px 0 40px rgba(28,59,46,.14)', overflowY: 'auto', animation: 'crmSlide .28s ease' }
const drawerHead: React.CSSProperties = { position: 'sticky', top: 0, zIndex: 2, background: 'rgba(252,251,248,.94)', backdropFilter: 'blur(10px)', borderBottom: '1px solid rgba(35,34,32,.08)', padding: '20px 24px', display: 'flex', justifyContent: 'space-between', gap: 14 }
const drawerLabel: React.CSSProperties = { display: 'block', fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 8 }
const drawerInput: React.CSSProperties = { width: '100%', boxSizing: 'border-box', border: '1px solid rgba(35,34,32,.14)', background: '#fff', borderRadius: 10, padding: '11px 13px', color: '#232220', outline: 'none', transition: 'border-color .2s' }
const closeBtn: React.CSSProperties = { width: 34, height: 34, flex: '0 0 auto', borderRadius: 9, border: '1px solid rgba(35,34,32,.12)', background: '#fff', cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center' }
const reqBadge: React.CSSProperties = { fontSize: '11px', fontWeight: 600, color: '#8D1D2C', background: '#F9EEF0', borderRadius: 999, padding: '3px 10px', flex: '0 0 auto' }
const optBadge: React.CSSProperties = { fontSize: '11px', fontWeight: 500, color: '#8A847C', background: '#F1ECE4', borderRadius: 999, padding: '3px 10px', flex: '0 0 auto' }
const reqBadgeSm: React.CSSProperties = { fontSize: '10.5px', fontWeight: 600, color: '#8D1D2C', background: '#F9EEF0', borderRadius: 999, padding: '2px 8px' }
const optBadgeSm: React.CSSProperties = { fontSize: '10.5px', fontWeight: 500, color: '#8A847C', background: '#F1ECE4', borderRadius: 999, padding: '2px 8px' }
const notePubBadge: React.CSSProperties = { display: 'inline-flex', alignItems: 'center', gap: 5, fontSize: '10.5px', fontWeight: 600, color: '#1A6629', background: '#E7F2EA', borderRadius: 999, padding: '2px 9px' }
const notePrivBadge: React.CSSProperties = { display: 'inline-flex', alignItems: 'center', gap: 5, fontSize: '10.5px', fontWeight: 600, color: '#8A847C', background: '#F1ECE4', borderRadius: 999, padding: '2px 9px' }
const segBase: React.CSSProperties = { flex: 1, textAlign: 'center', border: 'none', cursor: 'pointer', font: 'inherit', fontSize: '12.5px', fontWeight: 600, padding: '8px 10px', borderRadius: 8, transition: 'all .18s', display: 'inline-flex', alignItems: 'center', justifyContent: 'center', gap: 6 }
const segOff: React.CSSProperties = { ...segBase, color: '#8A847C', background: 'transparent' }
const arrowBtn = (dis: boolean): React.CSSProperties => ({ width: 26, height: 18, borderRadius: 6, border: '1px solid rgba(35,34,32,.12)', background: '#fff', cursor: dis ? 'default' : 'pointer', color: dis ? '#D8D3CA' : '#8A847C', display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 0 })

function Tab({ active, onClick, icon, children }: { active: boolean; onClick: () => void; icon: React.ReactNode; children: React.ReactNode }) {
  return <button className="crm-tab" onClick={onClick} style={{ display: 'inline-flex', alignItems: 'center', gap: 7, border: 'none', background: active ? '#F1ECE4' : 'none', cursor: 'pointer', font: 'inherit', fontSize: '13px', fontWeight: 600, padding: '8px 12px', borderRadius: 9, color: active ? '#232220' : '#8A847C', transition: 'color .2s,background .2s' }}><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={1.7} strokeLinecap="round" strokeLinejoin="round">{icon}</svg>{children}</button>
}
function Drawer({ onClose, title, eyebrowText, children }: { onClose: () => void; title: string; eyebrowText: string; children: React.ReactNode }) {
  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 100 }}>
      <div onClick={onClose} style={overlay} />
      <div style={drawerPanel}>
        <div style={{ ...drawerHead, alignItems: 'flex-start' }}>
          <div style={{ minWidth: 0 }}>
            <div style={{ fontSize: '10.5px', letterSpacing: '.18em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600, marginBottom: 6 }}>{eyebrowText}</div>
            <div style={{ fontSize: '21px', fontWeight: 400, letterSpacing: '-.01em' }}>{title}</div>
          </div>
          <button onClick={onClose} aria-label="Fermer" style={closeBtn}><Close /></button>
        </div>
        <div style={{ padding: 24 }}>{children}</div>
      </div>
    </div>
  )
}
function ZoneCandRow({ c, i, stages, onOpen }: { c: Candidate; i: number; stages: Stage[]; onOpen: () => void }) {
  const n = stages.length
  const sidx = clamp(c.stageIdx, n)
  const st = status(c, stages)
  return (
    <div onClick={onOpen} className="crm-row" style={{ display: 'flex', alignItems: 'center', gap: 11, padding: '9px 10px', borderRadius: 10, cursor: 'pointer', transition: 'background .18s' }}>
      <span style={avatar(i, 30)}>{initials(c.name)}</span>
      <div style={{ flex: 1, minWidth: 0 }}>
        <div style={{ fontSize: '13.5px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{c.name}</div>
        <div style={{ fontSize: '11.5px', color: '#8A847C' }}>{stages[sidx].name} · {sidx + 1}/{n}</div>
      </div>
      <span style={{ width: 9, height: 9, borderRadius: '50%', background: st.dot, flex: '0 0 auto' }} />
    </div>
  )
}
function SectionHead({ icon, children, noMargin }: { icon: React.ReactNode; children: React.ReactNode; noMargin?: boolean }) {
  return <div style={{ display: 'flex', alignItems: 'center', gap: 9, marginBottom: noMargin ? 0 : 14 }}><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke={ACCENT} strokeWidth={1.7} strokeLinecap="round" strokeLinejoin="round">{icon}</svg><span style={sectionLabel}>{children}</span></div>
}

/* icons */
const sv = (c: React.ReactNode, p: any = {}) => <svg width={p.w || 16} height={p.w || 16} viewBox="0 0 24 24" fill="none" stroke={p.s || 'currentColor'} strokeWidth={p.sw || 1.7} strokeLinecap="round" strokeLinejoin="round" style={p.style}>{c}</svg>
const Gear = ({ stroke = 'currentColor' }: { stroke?: string }) => sv(<><circle cx="12" cy="12" r="3" /><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z" /></>, { w: 17, s: stroke, sw: 1.6 })
const Pin = ({ sm }: { sm?: boolean }) => sv(<><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0Z" /><circle cx="12" cy="10" r="3" /></>, { w: sm ? 11 : 15, s: sm ? '#B8B2A8' : 'currentColor', sw: 1.8, style: { flex: '0 0 auto' } })
const Chevron = () => sv(<path d="m9 18 6-6-6-6" />, { w: 18, s: '#C7C1B7', sw: 1.8, style: { flex: '0 0 auto' } })
const ChevUp = () => sv(<path d="m18 15-6-6-6 6" />, { w: 14, sw: 2 })
const ChevDown = () => sv(<path d="m6 9 6 6 6-6" />, { w: 14, sw: 2 })
const MailSm = () => sv(<><rect x="3" y="5" width="18" height="14" rx="2" /><path d="m3 7 9 6 9-6" /></>, { w: 13, s: '#8A847C' })
const FileSm = ({ stroke = 'currentColor', big }: { stroke?: string; big?: boolean }) => sv(<><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" /><path d="M14 2v6h6" /></>, { w: big ? 15 : 13, s: stroke })
const LockSm = ({ big }: { big?: boolean }) => sv(<><rect x="5" y="11" width="14" height="9" rx="2" /><path d="M8 11V8a4 4 0 0 1 8 0v3" /></>, { w: big ? 18 : 12, s: ACCENT, sw: big ? 1.7 : 1.9 })
const Plus = () => sv(<path d="M12 5v14M5 12h14" />, { w: 16, sw: 1.9 })
const Trash = () => sv(<path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2m3 0v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6" />, { w: 15, s: '#8A847C' })
const Close = () => sv(<path d="M18 6 6 18M6 6l12 12" />, { w: 16, s: '#5C5950', sw: 1.8 })
const Printer = ({ sm }: { sm?: boolean }) => sv(<><path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2" /><path d="M6 14h12v8H6z" /></>, { w: sm ? 14 : 16 })
const CheckCircle = ({ stroke = '#1A6629', white, big }: { stroke?: string; white?: boolean; big?: boolean }) => sv(<><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14" /><path d="m9 11 3 3L22 4" /></>, { w: big ? 22 : 16, s: white ? '#fff' : stroke, sw: white ? 2 : 1.9 })
const Check = ({ white, stroke = '#fff' }: { white?: boolean; stroke?: string }) => sv(<path d="M20 6 9 17l-5-5" />, { w: 12, s: white ? '#fff' : stroke, sw: white ? 3 : 2.2 })
const Alert = () => sv(<path d="M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />, { w: 15, s: ACCENT, sw: 1.9 })
const Paperclip = () => sv(<path d="M21.44 11.05 12.25 20.24a5 5 0 0 1-7.07-7.07l9.19-9.19a3 3 0 0 1 4.24 4.24l-9.2 9.19a1 1 0 0 1-1.41-1.41l8.49-8.49" />, { w: 13, s: '#fff', sw: 1.9 })
const Speech = () => sv(<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" />, { w: 16, s: ACCENT })
const ArrowR = () => sv(<path d="M5 12h14M13 6l6 6-6 6" />, { w: 16, s: '#fff', sw: 2 })
const EyeTiny = () => sv(<><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z" /><circle cx="12" cy="12" r="3" /></>, { w: 10, sw: 2 })
const LockTiny = () => sv(<><rect x="5" y="11" width="14" height="9" rx="2" /><path d="M8 11V8a4 4 0 0 1 8 0v3" /></>, { w: 10, sw: 2 })
