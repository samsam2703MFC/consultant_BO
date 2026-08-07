import { useEffect, useMemo, useState } from 'react'
import { listMessages, listDocuments, followupReactivate, type Message, type DocItem } from './api'
import { type Candidate, type Stage, initials, stopStage } from './data'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

const eyebrow: React.CSSProperties = { fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, margin: 0 }
const h1: React.CSSProperties = { fontSize: '30px', fontWeight: 400, letterSpacing: '-.02em', margin: '4px 0 0' }
const input: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: '#232220', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '10px 12px' }
const btn = (): React.CSSProperties => ({ background: '#fff', border: '1px solid rgba(35,34,32,.14)', color: '#5C5950', borderRadius: 8, padding: '7px 13px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT })

const fmt = (s: string) => { try { return new Date(s.replace(' ', 'T')).toLocaleString('fr-BE', { day: '2-digit', month: 'short', year: '2-digit', hour: '2-digit', minute: '2-digit' }) } catch { return s } }
const fmtDay = (s: string) => { try { return new Date(s.replace(' ', 'T')).toLocaleDateString('fr-BE', { day: '2-digit', month: 'long', year: 'numeric' }) } catch { return s } }
const dirLabel = (m: Message) => m.channel === 'note' ? 'Note' : m.direction === 'sortant' ? 'Envoyé' : 'Reçu'
const snippet = (s: string, n = 90) => { const t = (s || '').replace(/\s+/g, ' ').trim(); return t.length > n ? t.slice(0, n) + '…' : t }

type Bucket = { name: string; cand: Candidate | null; zone: string; emails: Message[]; docs: DocItem[]; provided: { stage: string; name: string; file: string }[] }

export default function Archives({ candidates, stages }: { candidates: Candidate[]; stages: Stage[] }) {
  const [messages, setMessages] = useState<Message[]>([])
  const [documents, setDocuments] = useState<DocItem[]>([])
  const [loading, setLoading] = useState(true)
  const [mode, setMode] = useState<'candidat' | 'localisation' | 'auto'>('candidat')
  const [selected, setSelected] = useState<string>('')     // candidate name or zone
  const [q, setQ] = useState('')
  const [printTarget, setPrintTarget] = useState<{ kind: 'dossier' | 'emails' | 'zone'; id: string } | null>(null)

  useEffect(() => {
    (async () => {
      const [m, d] = await Promise.all([listMessages(), listDocuments()])
      setMessages(m.messages); setDocuments(d); setLoading(false)
    })()
  }, [])

  // Print: render the hidden .crm-print block, then trigger the browser dialog.
  useEffect(() => {
    if (!printTarget) return
    const t = setTimeout(() => { window.print(); setPrintTarget(null) }, 60)
    return () => clearTimeout(t)
  }, [printTarget])

  // One bucket per candidate, aggregating emails + documents + provided files.
  const buckets = useMemo<Bucket[]>(() => candidates.map((c) => {
    const emails = messages.filter((m) => (m.prospect ?? '') === c.name)
    const docs = documents.filter((d) => (d.prospect ?? '') === c.name)
    const provided: { stage: string; name: string; file: string }[] = []
    Object.entries(c.docState || {}).forEach(([key, v]) => {
      if (!v || !v.received) return
      const [si, ...rest] = key.split('|'); const stg = stages[Number(si)]?.name ?? `Étape ${si}`
      provided.push({ stage: stg, name: rest.join('|'), file: v.file })
    })
    return { name: c.name, cand: c, zone: c.zone || '—', emails, docs, provided }
  }), [candidates, messages, documents, stages])

  const byName = useMemo(() => Object.fromEntries(buckets.map((b) => [b.name, b])), [buckets])
  // Zones -> candidate buckets
  const zones = useMemo(() => {
    const map = new Map<string, Bucket[]>()
    for (const b of buckets) { const z = b.zone || '—'; if (!map.has(z)) map.set(z, []); map.get(z)!.push(b) }
    return [...map.entries()].sort((a, b) => a[0].localeCompare(b[0]))
  }, [buckets])

  const ql = q.trim().toLowerCase()
  const matchEmail = (m: Message) => !ql || [m.prospect, m.subject, m.body, m.to, m.from].some((x) => (x || '').toLowerCase().includes(ql))

  // Left list, filtered by the search box.
  const leftCandidates = useMemo(() => buckets
    .filter((b) => !ql || b.name.toLowerCase().includes(ql) || b.zone.toLowerCase().includes(ql) || b.emails.some(matchEmail))
    .sort((a, b) => (b.emails.length + b.docs.length) - (a.emails.length + a.docs.length) || a.name.localeCompare(b.name)),
    [buckets, ql])

  const allEmails = useMemo(() => messages.filter(matchEmail)
    .sort((a, b) => (b.createdAt || '').localeCompare(a.createdAt || '')), [messages, ql])

  const sel = mode === 'candidat' ? byName[selected] : null
  const selZone = mode === 'localisation' ? zones.find(([z]) => z === selected) : null

  return (
    <div className="crm-archives crm-compact" style={{ animation: 'crmUp .3s ease' }}>
      <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 16, flexWrap: 'wrap', marginBottom: 18 }}>
        <div>
          <p style={eyebrow}>Dossiers</p>
          <h1 style={h1}>Archives</h1>
          <p style={{ fontSize: '14.5px', lineHeight: 1.6, color: '#8A847C', margin: '8px 0 0', maxWidth: '62ch' }}>
            Toute la correspondance, les documents et le dossier — par candidat et par localisation. Recherchez, consultez, imprimez en PDF.
          </p>
        </div>
        <div style={{ display: 'flex', gap: 4, background: '#F1ECE4', borderRadius: 11, padding: 3 }}>
          {(['candidat', 'localisation', 'auto'] as const).map((m) => (
            <button key={m} onClick={() => { setMode(m); setSelected('') }} style={{ border: 'none', cursor: 'pointer', fontFamily: FONT, fontSize: '12.5px', fontWeight: 600, padding: '7px 14px', borderRadius: 9, background: mode === m ? '#fff' : 'transparent', color: mode === m ? ACCENT : '#8A847C', boxShadow: mode === m ? '0 1px 3px rgba(35,34,32,.12)' : 'none' }}>{m === 'candidat' ? 'Par candidat' : m === 'localisation' ? 'Par localisation' : 'Archivés auto'}</button>
          ))}
        </div>
      </div>

      <input style={{ ...input, marginBottom: 16 }} placeholder="Rechercher un candidat, un objet, un contenu d'e-mail…" value={q} onChange={(e) => setQ(e.target.value)} />

      {loading ? <div style={{ fontSize: '13.5px', color: '#B8B2A8' }}>Chargement…</div> : mode === 'auto' ? (
        <AutoArchivedPanel candidates={candidates} stages={stages} q={ql} onOpen={(name) => { setMode('candidat'); setSelected(name) }} />
      ) : (
        <div style={{ display: 'grid', gridTemplateColumns: 'minmax(210px, 280px) 1fr', gap: 18, alignItems: 'start' }} className="crm-msg-grid">
          {/* Left list */}
          <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.09)', borderRadius: 14, overflow: 'hidden', maxHeight: 560, overflowY: 'auto' }}>
            {mode === 'candidat' ? (
              leftCandidates.length === 0 ? <Empty t="Aucun candidat." />
                : leftCandidates.map((b) => (
                  <Row key={b.name} active={selected === b.name} title={b.name} sub={b.zone} counts={`✉ ${b.emails.length} · 📄 ${b.docs.length}`} onClick={() => setSelected(b.name)} />
                ))
            ) : (
              zones.map(([z, list]) => (
                <Row key={z} active={selected === z} title={z} sub={`${list.length} candidat(s)`} counts={`✉ ${list.reduce((n, b) => n + b.emails.length, 0)}`} onClick={() => setSelected(z)} />
              ))
            )}
          </div>

          {/* Right detail */}
          <div style={{ minWidth: 0 }}>
            {mode === 'candidat' && sel && (
              <CandidateArchive b={sel} stages={stages} matchEmail={matchEmail}
                onPrintDossier={() => setPrintTarget({ kind: 'dossier', id: sel.name })}
                onPrintEmails={() => setPrintTarget({ kind: 'emails', id: sel.name })} />
            )}
            {mode === 'localisation' && selZone && (
              <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.09)', borderRadius: 14, padding: 20 }}>
                <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, flexWrap: 'wrap', marginBottom: 14 }}>
                  <div style={{ fontSize: '17px', fontWeight: 600 }}>{selZone[0]}</div>
                  <button style={btn()} onClick={() => setPrintTarget({ kind: 'zone', id: selZone[0] })}>🖨 Imprimer l'archive (PDF)</button>
                </div>
                <div style={{ display: 'flex', flexDirection: 'column', gap: 10 }}>
                  {selZone[1].map((b) => (
                    <button key={b.name} onClick={() => { setMode('candidat'); setSelected(b.name) }} style={{ textAlign: 'left', cursor: 'pointer', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.08)', borderRadius: 12, padding: '12px 14px', fontFamily: FONT }}>
                      <div style={{ fontSize: '14px', fontWeight: 600, color: '#232220' }}>{b.name}</div>
                      <div style={{ fontSize: '12px', color: '#8A847C', marginTop: 3 }}>✉ {b.emails.length} e-mail(s) · 📄 {b.docs.length} document(s){b.cand?.email ? ` · ${b.cand.email}` : ''}</div>
                    </button>
                  ))}
                </div>
              </div>
            )}
            {!sel && !selZone && (
              <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.09)', borderRadius: 14, padding: 18 }}>
                <div style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, marginBottom: 12 }}>Correspondance — {allEmails.length} e-mail(s){ql ? ' (filtrés)' : ''}</div>
                <CorrespondenceTable emails={allEmails} onPick={(name) => { setMode('candidat'); setSelected(name) }} showProspect />
              </div>
            )}
          </div>
        </div>
      )}

      {/* PRINT AREA */}
      <div className="crm-print" style={{ fontFamily: FONT, color: '#232220' }}>
        {printTarget && (() => {
          if (printTarget.kind === 'zone') {
            const z = zones.find(([zz]) => zz === printTarget.id)
            return z ? <div><PrintTitle t={`Archive — ${z[0]}`} />{z[1].map((b) => <PrintCandidate key={b.name} b={b} stages={stages} />)}</div> : null
          }
          const b = byName[printTarget.id]
          if (!b) return null
          return <PrintCandidate b={b} stages={stages} emailsOnly={printTarget.kind === 'emails'} />
        })()}
      </div>
    </div>
  )
}

/** Candidats archivés automatiquement (relances sans réponse) : filtre par étape
 *  de sortie + réactivation individuelle ou en masse. La réactivation remet le
 *  candidat à l'étape où il s'était arrêté (serveur : /followup/reactivate). */
function AutoArchivedPanel({ candidates, stages, q, onOpen }: { candidates: Candidate[]; stages: Stage[]; q: string; onOpen: (name: string) => void }) {
  const [stageFilter, setStageFilter] = useState<string>('')   // '' = toutes, sinon index en texte
  const [checked, setChecked] = useState<Record<string, boolean>>({})
  const [busy, setBusy] = useState(false)
  const list = useMemo(() => candidates
    .filter((c) => c.closed && c.autoArchived)
    .filter((c) => !q || c.name.toLowerCase().includes(q) || (c.zone || '').toLowerCase().includes(q))
    .filter((c) => stageFilter === '' || stopStage(c) === Number(stageFilter))
    .sort((a, b) => (b.closedDate || '').localeCompare(a.closedDate || '') || a.name.localeCompare(b.name)),
    [candidates, q, stageFilter])
  const selNames = list.filter((c) => checked[c.name]).map((c) => c.name)
  const allChecked = list.length > 0 && selNames.length === list.length
  const reactivate = async (names: string[]) => {
    if (busy || names.length === 0) return
    setBusy(true)
    const n = await followupReactivate(names)
    if (n > 0) window.location.reload()
    else { setBusy(false); alert('Réactivation impossible — vérifiez la connexion et réessayez.') }
  }
  const chip: React.CSSProperties = { fontSize: '11px', fontWeight: 600, background: '#F7EFE6', border: '1px solid rgba(141,29,44,.18)', color: ACCENT, borderRadius: 999, padding: '3px 10px', display: 'inline-block', maxWidth: '100%', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }
  return (
    <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.09)', borderRadius: 14, padding: 18 }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap', marginBottom: 14 }}>
        <div style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, flex: '1 1 auto' }}>
          Archivés automatiquement — {list.length} candidat(s)
        </div>
        <select value={stageFilter} onChange={(e) => { setStageFilter(e.target.value); setChecked({}) }} style={{ fontFamily: FONT, fontSize: '12.5px', color: '#3A3833', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 9, padding: '7px 10px', cursor: 'pointer', flex: '0 0 auto' }}>
          <option value="">Toutes les étapes de sortie</option>
          {stages.map((s, i) => <option key={i} value={i}>{s.name}</option>)}
        </select>
        <button disabled={busy || selNames.length === 0} onClick={() => reactivate(selNames)}
          style={{ border: 'none', background: selNames.length ? ACCENT : '#C7C1B6', color: '#fff', borderRadius: 999, padding: '8px 16px', fontSize: '12.5px', fontWeight: 600, cursor: selNames.length && !busy ? 'pointer' : 'default', fontFamily: FONT, flex: '0 0 auto' }}>
          {busy ? 'Réactivation…' : `Réactiver la sélection${selNames.length ? ` (${selNames.length})` : ''}`}
        </button>
      </div>
      {list.length === 0 ? <Empty t="Aucun candidat archivé automatiquement (avec ce filtre)." /> : (
        <div style={{ display: 'flex', flexDirection: 'column' }}>
          <label style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '6px 4px 10px', fontSize: '12px', color: '#8A847C', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }}>
            <input type="checkbox" checked={allChecked} onChange={(e) => { const on = e.target.checked; const next: Record<string, boolean> = {}; if (on) list.forEach((c) => { next[c.name] = true }); setChecked(next) }} style={{ flex: '0 0 auto' }} />
            Tout sélectionner
          </label>
          {list.map((c) => {
            const stg = stages[stopStage(c)]?.name ?? '—'
            return (
              <div key={c.name} style={{ display: 'flex', alignItems: 'center', gap: 10, borderTop: '1px solid rgba(35,34,32,.06)', padding: '10px 4px' }}>
                <input type="checkbox" checked={!!checked[c.name]} onChange={(e) => setChecked({ ...checked, [c.name]: e.target.checked })} style={{ flex: '0 0 auto' }} />
                <button onClick={() => onOpen(c.name)} style={{ flex: 1, minWidth: 0, textAlign: 'left', border: 'none', background: 'none', cursor: 'pointer', padding: 0, fontFamily: FONT }}>
                  <div style={{ fontSize: '13.5px', fontWeight: 600, color: '#232220', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{c.name}</div>
                  <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 2, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{c.zone || '—'}{c.closureReason ? ` · ${c.closureReason}` : ''}</div>
                </button>
                {/* Colonnes fixes : étape de sortie, date, action — badges alignés. */}
                <div style={{ width: 170, flex: '0 0 auto' }}><span style={chip}>{stg}</span></div>
                <div style={{ width: 84, flex: '0 0 auto', fontSize: '11.5px', color: '#8A847C' }}>{c.closedDate || '—'}</div>
                <div style={{ width: 92, flex: '0 0 auto' }}>
                  <button disabled={busy} onClick={() => reactivate([c.name])} style={{ width: '100%', border: '1px solid rgba(141,29,44,.3)', background: '#fff', color: ACCENT, borderRadius: 999, padding: '6px 0', fontSize: '11.5px', fontWeight: 600, cursor: busy ? 'default' : 'pointer', fontFamily: FONT }}>Réactiver</button>
                </div>
              </div>
            )
          })}
        </div>
      )}
    </div>
  )
}

function Row({ active, title, sub, counts, onClick }: { active: boolean; title: string; sub: string; counts: string; onClick: () => void }) {
  return (
    <button onClick={onClick} style={{ width: '100%', textAlign: 'left', border: 'none', borderBottom: '1px solid rgba(35,34,32,.05)', cursor: 'pointer', background: active ? '#F7EFE6' : 'transparent', padding: '11px 14px', fontFamily: FONT }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8 }}>
        <span style={{ fontSize: '13.5px', fontWeight: 600, color: active ? ACCENT : '#3A3833', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{title}</span>
      </div>
      <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 3, display: 'flex', justifyContent: 'space-between', gap: 8 }}><span style={{ overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{sub}</span><span style={{ flex: '0 0 auto', color: '#B8B2A8' }}>{counts}</span></div>
    </button>
  )
}
const Empty = ({ t }: { t: string }) => <div style={{ padding: 14, fontSize: '12.5px', color: '#B8B2A8' }}>{t}</div>

function CandidateArchive({ b, stages, matchEmail, onPrintDossier, onPrintEmails }: { b: Bucket; stages: Stage[]; matchEmail: (m: Message) => boolean; onPrintDossier: () => void; onPrintEmails: () => void }) {
  const c = b.cand!
  const emails = b.emails.filter(matchEmail).sort((x, y) => (y.createdAt || '').localeCompare(x.createdAt || ''))
  const sidx = Math.min(Math.max(c.stageIdx, 0), stages.length - 1)
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
      <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.09)', borderRadius: 14, padding: 18 }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap' }}>
          <span style={{ width: 40, height: 40, borderRadius: '50%', background: ACCENT, color: '#fff', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '13px', fontWeight: 600, flex: '0 0 auto' }}>{initials(c.name)}</span>
          <div style={{ flex: 1, minWidth: 0 }}>
            <div style={{ fontSize: '17px', fontWeight: 600 }}>{c.name}</div>
            <div style={{ fontSize: '12.5px', color: '#8A847C', marginTop: 2 }}>{c.zone}{c.email ? ` · ${c.email}` : ''} · Étape : {stages[sidx]?.name ?? '—'}{c.closed ? ' · Clôturé' : ''}</div>
          </div>
          <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
            <button style={btn()} onClick={onPrintDossier}>🖨 Dossier complet (PDF)</button>
            <button style={btn()} onClick={onPrintEmails}>🖨 Tous les e-mails</button>
          </div>
        </div>
      </div>

      <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.09)', borderRadius: 14, padding: 18 }}>
        <div style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, marginBottom: 12 }}>Correspondance — {emails.length} e-mail(s)</div>
        {emails.length === 0 ? <Empty t="Aucun e-mail." /> : <CorrespondenceTable emails={emails} />}
      </div>

      <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.09)', borderRadius: 14, padding: 18 }}>
        <div style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, marginBottom: 12 }}>Documents &amp; PDF — {b.docs.length + b.provided.length}</div>
        {b.docs.length === 0 && b.provided.length === 0 ? <Empty t="Aucun document." /> : (
          <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
            {b.docs.map((d) => (
              <div key={'d' + d.id} style={{ display: 'flex', alignItems: 'center', gap: 10, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.07)', borderRadius: 10, padding: '9px 12px' }}>
                <span>📄</span>
                <div style={{ flex: 1, minWidth: 0 }}><div style={{ fontSize: '13px', fontWeight: 600, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{d.name}</div><div style={{ fontSize: '11px', color: '#8A847C' }}>{d.typeLabel || d.sourceKind || 'document'} · {fmtDay(d.createdAt)}</div></div>
                {d.fileUrl && <a href={d.fileUrl} target="_blank" rel="noreferrer" style={{ fontSize: '12px', fontWeight: 600, color: ACCENT, textDecoration: 'none' }}>Ouvrir</a>}
              </div>
            ))}
            {b.provided.map((p, i) => (
              <div key={'p' + i} style={{ display: 'flex', alignItems: 'center', gap: 10, background: '#F9F8F5', border: '1px solid rgba(35,34,32,.07)', borderRadius: 10, padding: '9px 12px' }}>
                <span>📎</span>
                <div style={{ flex: 1, minWidth: 0 }}><div style={{ fontSize: '13px', fontWeight: 600 }}>{p.name}</div><div style={{ fontSize: '11px', color: '#8A847C' }}>Fourni · {p.stage}{p.file ? ` · ${p.file}` : ''}</div></div>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  )
}

function CorrespondenceTable({ emails, onPick, showProspect }: { emails: Message[]; onPick?: (name: string) => void; showProspect?: boolean }) {
  const [open, setOpen] = useState<number | null>(null)
  return (
    <div style={{ display: 'flex', flexDirection: 'column' }}>
      {emails.map((m) => (
        <div key={m.id} style={{ borderBottom: '1px solid rgba(35,34,32,.06)' }}>
          <button className="crm-corr-row" onClick={() => setOpen(open === m.id ? null : m.id)} style={{ width: '100%', textAlign: 'left', border: 'none', background: 'none', cursor: 'pointer', padding: '9px 4px', fontFamily: FONT, display: 'grid', gridTemplateColumns: showProspect ? '116px 74px 1fr' : '116px 1fr', gap: 10, alignItems: 'baseline' }}>
            <span style={{ fontSize: '11.5px', color: '#8A847C' }}>{fmt(m.createdAt)}</span>
            {showProspect && <span onClick={(e) => { if (onPick && m.prospect) { e.stopPropagation(); onPick(m.prospect) } }} style={{ fontSize: '12px', fontWeight: 600, color: ACCENT, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{m.prospect || '—'}</span>}
            <span style={{ minWidth: 0 }}>
              <span style={{ fontSize: '10px', fontWeight: 700, color: m.direction === 'sortant' ? '#4B3F7A' : '#1A6629', marginRight: 7 }}>{dirLabel(m).toUpperCase()}</span>
              <span style={{ fontSize: '13px', fontWeight: 600 }}>{m.subject || '(sans objet)'}</span>
              <span style={{ fontSize: '12px', color: '#8A847C' }}> — {snippet(m.body)}</span>
            </span>
          </button>
          {open === m.id && (
            <div style={{ padding: '4px 6px 14px', fontSize: '13px', color: '#3A3833', whiteSpace: 'pre-wrap', wordBreak: 'break-word', lineHeight: 1.55 }}>
              <div style={{ fontSize: '11.5px', color: '#8A847C', marginBottom: 6 }}>{m.direction === 'sortant' ? `À : ${m.to || '—'}` : `De : ${m.from || '—'}`}{m.status ? ` · ${m.status}` : ''}</div>
              {m.body}
            </div>
          )}
        </div>
      ))}
    </div>
  )
}

/* ---------- print blocks ---------- */
const PrintTitle = ({ t }: { t: string }) => <div style={{ fontSize: '20px', fontWeight: 700, borderBottom: '2px solid ' + ACCENT, paddingBottom: 8, margin: '0 0 16px' }}>{t}</div>

function PrintCandidate({ b, stages, emailsOnly }: { b: Bucket; stages: Stage[]; emailsOnly?: boolean }) {
  const c = b.cand!
  const sidx = Math.min(Math.max(c.stageIdx, 0), stages.length - 1)
  const emails = [...b.emails].sort((x, y) => (x.createdAt || '').localeCompare(y.createdAt || ''))
  return (
    <div style={{ pageBreakInside: 'avoid', marginBottom: 24 }}>
      <PrintTitle t={`${c.name}${emailsOnly ? ' — e-mails' : ' — dossier complet'}`} />
      <div style={{ fontSize: '12px', color: '#333', marginBottom: 14 }}>
        {c.zone}{c.email ? ` · ${c.email}` : ''} · Étape : {stages[sidx]?.name ?? '—'}{c.closed ? ' · Clôturé' : ''}
      </div>
      {!emailsOnly && (
        <>
          <div style={{ fontSize: '13px', fontWeight: 700, margin: '14px 0 6px' }}>Progression</div>
          <ol style={{ fontSize: '12px', margin: '0 0 14px', paddingLeft: 18 }}>
            {stages.map((s, i) => <li key={i} style={{ marginBottom: 2, color: i < sidx ? '#1A6629' : i === sidx ? ACCENT : '#999' }}>{s.name}{i < sidx ? ' ✓' : i === sidx ? ' — en cours' : ''}</li>)}
          </ol>
          <div style={{ fontSize: '13px', fontWeight: 700, margin: '14px 0 6px' }}>Documents ({b.docs.length + b.provided.length})</div>
          <ul style={{ fontSize: '12px', margin: '0 0 14px', paddingLeft: 18 }}>
            {b.docs.map((d) => <li key={'d' + d.id}>{d.name} — {d.typeLabel || d.sourceKind || 'document'} ({fmtDay(d.createdAt)})</li>)}
            {b.provided.map((p, i) => <li key={'p' + i}>{p.name} — fourni ({p.stage})</li>)}
            {b.docs.length + b.provided.length === 0 && <li style={{ color: '#999' }}>Aucun document.</li>}
          </ul>
        </>
      )}
      <div style={{ fontSize: '13px', fontWeight: 700, margin: '14px 0 6px' }}>Correspondance ({emails.length})</div>
      {emails.length === 0 ? <div style={{ fontSize: '12px', color: '#999' }}>Aucun e-mail.</div> : emails.map((m) => (
        <div key={m.id} style={{ borderTop: '1px solid #ddd', padding: '8px 0', pageBreakInside: 'avoid' }}>
          <div style={{ fontSize: '11px', color: '#666' }}>{fmt(m.createdAt)} · {dirLabel(m)} · {m.direction === 'sortant' ? `à ${m.to || '—'}` : `de ${m.from || '—'}`}</div>
          <div style={{ fontSize: '13px', fontWeight: 700 }}>{m.subject || '(sans objet)'}</div>
          <div style={{ fontSize: '12px', whiteSpace: 'pre-wrap', color: '#222', marginTop: 3 }}>{m.body}</div>
        </div>
      ))}
    </div>
  )
}
