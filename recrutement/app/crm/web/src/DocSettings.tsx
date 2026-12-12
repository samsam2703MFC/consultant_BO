import { useEffect, useMemo, useRef, useState } from 'react'
import { useBudget, useTfbuddy } from './tfbuddy'
import { rangAnnexe, listTemplates, saveTemplate, deleteTemplate, uploadDocument, uploadTemplateFile, deleteTemplateFile, listTemplateFiles, urlPiece, type DocTemplate, type TemplateVar, type TplStageLink, type AiSettings, type TemplateFile } from './api'
import {
  PLACEHOLDER_RE, escapeHtml, mergeDoc, mergeDocStrict, applyLayout, withDocBreaks, resolveDocValues, expandDocCharts,
  DOC_REGISTRY, REGISTRY_BY_KEY, effectiveVars, sanitizeDocHtml, slugify, docFileName, unbundleHtml, conditionsDe,
  corpsModele, defautDe, keysInBody, langDocDe, rendreDoc, type LangDoc,
} from './docmerge'
import { FitPreview, printAsPdf, type ProspectLite } from './Documents'
import { aussiSeul } from './GenererDossier'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"

const label: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5852', fontWeight: 400, marginBottom: 6 }
const input: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: '#1C1A17', background: '#FBF9F5', border: '1px solid rgba(34,34,34,.12)', borderRadius: 10, padding: '10px 12px' }
const btn = (): React.CSSProperties => ({ background: '#EDE7DE', border: '1px solid transparent', color: '#1C1A17', borderRadius: 8, padding: '8px 15px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT })
const primary: React.CSSProperties = { background: ACCENT, color: '#fff', border: 'none', borderRadius: 8, padding: '9px 18px', fontSize: '13px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }
const mini: React.CSSProperties = { background: '#EDE7DE', border: '1px solid transparent', color: '#1C1A17', borderRadius: 8, padding: '3px 10px', fontSize: '11px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }
const card: React.CSSProperties = { background: '#fff', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, boxShadow: 'none' }
const badge = (bg: string, fg: string, extra?: React.CSSProperties): React.CSSProperties => ({ display: 'inline-block', fontSize: '10px', fontWeight: 400, borderRadius: 8, padding: '2px 9px', background: bg, color: fg, whiteSpace: 'nowrap', ...extra })

/** Liens d'étape effectifs d'un modèle (retombe sur l'ancien champ 1-étape). */
export const tplStageLinks = (t: Partial<DocTemplate>): TplStageLink[] =>
  (t.stages && t.stages.length) ? t.stages : (t.stageLabel ? [{ stageLabel: t.stageLabel, required: false, trigger: 'manuel' }] : [])

const trigLabel = (tr: string) => tr === 'entree_etape' ? "à l'entrée de l'étape" : 'manuel'
const fmtDate = (s?: string) => {
  if (!s) return '—'
  const d = new Date(s.replace(' ', 'T'))
  return isNaN(d.getTime()) ? '—' : d.toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit', year: 'numeric' })
}

/** Occurrences de chaque {{clé}} du corps, dans l'ordre d'apparition. */
const bodyKeyCounts = (body: string): { key: string; n: number }[] => {
  const counts = new Map<string, number>()
  const re = new RegExp(PLACEHOLDER_RE.source, 'g')
  let m: RegExpExecArray | null
  while ((m = re.exec(body))) {
    const k = m[1] ?? m[2]
    counts.set(k, (counts.get(k) ?? 0) + 1)
  }
  // Variables de condition (<section data-si="clé=valeur">) : utilisées elles aussi.
  for (const k of Object.keys(conditionsDe(body))) counts.set(k, (counts.get(k) ?? 0) + 1)
  return [...counts.entries()].map(([key, n]) => ({ key, n }))
}

/* =================== Onglet Paramètres → Documents =================== */
export default function DocTemplatesTab({ settings, stageNames, candidates, user, onChanged }: {
  settings: AiSettings; stageNames: string[]; candidates: ProspectLite[]; user: string
  /** Prévenu à chaque modification : l'app recharge sa liste de modèles (panneau d'étape). */
  onChanged?: () => void
}) {
  const [templates, setTemplates] = useState<DocTemplate[]>([])
  const [editing, setEditing] = useState<Partial<DocTemplate> | null>(null)
  const [previewing, setPreviewing] = useState<DocTemplate | null>(null)
  const [q, setQ] = useState('')
  const [stageF, setStageF] = useState('')
  const [busyId, setBusyId] = useState<number | null>(null)
  const importRef = useRef<HTMLInputElement>(null)
  // Import d'un PDF « tel quel » : ce n'est pas un modèle, il rejoint la
  // bibliothèque des documents génériques.
  const pdfRef = useRef<HTMLInputElement>(null)
  const [pdfMsg, setPdfMsg] = useState('')
  const layout = withDocBreaks(settings.docLayout, settings.docBreakChapters, settings.docBreakSubchapters)

  const reload = () => { void listTemplates().then(setTemplates); onChanged?.() }
  useEffect(reload, [])   // eslint-disable-line react-hooks/exhaustive-deps

  const estAnnexe = (t: DocTemplate) => !!t.annexeDe && templates.some((p) => p.id === t.annexeDe)
  // Une annexe qui sert aussi seule (le contrat de franchise) a en plus sa propre ligne.
  const ordre = templates.filter((t) => !estAnnexe(t) || aussiSeul(t, templates))
    .flatMap((t) => estAnnexe(t) ? [{ t, sous: false }] : [{ t, sous: false }, ...templates.filter((x) => x.annexeDe === t.id).sort((a, b) => rangAnnexe(a) - rangAnnexe(b)).map((x) => ({ t: x, sous: true }))])
  const filtered = ordre.filter(({ t }) => {
    const links = tplStageLinks(t)
    if (stageF && !links.some((l) => l.stageLabel === stageF)) return false
    const needle = q.trim().toLowerCase()
    if (needle && !((t.name || '').toLowerCase().includes(needle) || (t.code || '').toLowerCase().includes(needle))) return false
    return true
  })

  const duplicate = async (t: DocTemplate) => {
    if (busyId) return
    setBusyId(t.id)
    await saveTemplate(null, {
      name: t.name + ' (copie)', code: t.code ? t.code + '-copie' : '', description: t.description,
      format: t.format ?? 'pdf', active: t.active ?? true, typeId: t.typeId, body: t.body,
      stages: tplStageLinks(t), variables: t.variables,
    })
    setBusyId(null)
    reload()
  }
  const setActive = async (t: DocTemplate, active: boolean) => {
    if (busyId) return
    setBusyId(t.id)
    await saveTemplate(t.id, { ...t, active, stages: tplStageLinks(t) })
    setBusyId(null)
    reload()
  }
  const remove = async (t: DocTemplate) => {
    if (!window.confirm(`Supprimer définitivement le modèle « ${t.name} » ? (Préférez « Archiver » pour le garder sous la main.)`)) return
    await deleteTemplate(t.id)
    reload()
  }
  const onImport = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const f = e.target.files?.[0]
    if (importRef.current) importRef.current.value = ''
    if (!f) return
    // Bundle auto-extractible (export d'outil de mise en page) : le vrai
    // document + ses ressources sont reconstruits ; un HTML simple passe tel quel.
    const body = await unbundleHtml(await f.text())
    const name = f.name.replace(/^[0-9a-f]{8}(-[0-9a-f]{4}){0,3}(-[0-9a-f]{12})?-/i, '').replace(/\.html?$/i, '').replace(/[-_]+/g, ' ').trim() || 'Document importé'
    setEditing({ name, code: slugify(name), format: 'pdf', active: true, body, variables: [], stages: [] })
  }

  if (editing) {
    return (
      <TemplateEditorV2
        value={editing} stageNames={stageNames} candidates={candidates} user={user} layout={layout} tous={templates}
        onClose={() => setEditing(null)}
        onSaved={() => { setEditing(null); reload() }}
      />
    )
  }

  const icoBtn = (title: string, onClick: () => void, dim?: boolean): React.CSSProperties => ({
    width: 30, height: 30, flex: '0 0 auto', borderRadius: 8, border: '1px solid transparent', background: '#EDE7DE',
    display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: '13px', color: '#1C1A17',
    cursor: 'pointer', fontFamily: FONT, opacity: dim ? 0.55 : 1,
  })

  return (
    <div style={{ ...card, padding: '22px 24px' }}>
      <div style={{ fontSize: '16px', fontWeight: 400, marginBottom: 14 }}>📄 Modèles de documents</div>

      <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 14, flexWrap: 'wrap' }}>
        <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="🔍 Rechercher un modèle…" style={{ ...input, maxWidth: 260, padding: '8px 12px', fontSize: '13px' }} />
        <select value={stageF} onChange={(e) => setStageF(e.target.value)} style={{ ...input, maxWidth: 230, width: 'auto', padding: '8px 10px', fontSize: '13px', appearance: 'auto' }}>
          <option value="">Filtrer par étape : toutes</option>
          {stageNames.map((n, i) => <option key={i} value={n}>{n}</option>)}
        </select>
        <span style={{ flex: 1 }} />
        <input ref={importRef} type="file" accept=".html,.htm,text/html" onChange={onImport} style={{ display: 'none' }} />
        <button onClick={() => importRef.current?.click()} style={btn()} title="Créer un modèle à partir d'un fichier HTML">⬆ Importer un HTML…</button>
        {/* Un PDF n'est pas un modèle : il n'a ni variable ni fusion. Il est
            déposé tel quel dans la bibliothèque, sans candidat rattaché, ce qui
            le rend joignable aux priorités et aux relances. */}
        <input ref={pdfRef} type="file" accept=".pdf,application/pdf" style={{ display: 'none' }}
          onChange={async (e) => {
            const f = e.target.files?.[0]
            if (pdfRef.current) pdfRef.current.value = ''
            if (!f) return
            setPdfMsg('Téléversement…')
            const id = await uploadDocument(f, { name: f.name.replace(/\.pdf$/i, '') })
            setPdfMsg(id != null
              ? `« ${f.name} » importé comme document générique — disponible en pièce jointe des priorités et des relances.`
              : 'Échec du téléversement (PDF de 25 Mo maximum).')
          }} />
        <button onClick={() => pdfRef.current?.click()} style={btn()} title="Déposer un PDF existant (brochure, plaquette…) dans la bibliothèque, sans en faire un modèle">📎 Importer un PDF…</button>
        <button onClick={() => setEditing({ name: '', code: '', format: 'pdf', active: true, body: '<h1>Titre du document</h1>\n<p>Bonjour {{prenom}},</p>\n', variables: [], stages: [] })} style={primary}>＋ Nouveau modèle</button>
      </div>
      {pdfMsg && (
        <div style={{ display: 'flex', alignItems: 'center', gap: 9, background: '#FBF9F5', border: '1px solid rgba(34,34,34,.1)', borderRadius: 10, padding: '9px 12px', marginBottom: 14, fontSize: '12.5px', color: '#5C5852' }}>
          <span style={{ flex: 1 }}>{pdfMsg}</span>
          <button onClick={() => setPdfMsg('')} style={mini} aria-label="Masquer">✕</button>
        </div>
      )}

      <div style={{ border: '1px solid rgba(34,34,34,.08)', borderRadius: 12, overflow: 'hidden' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 14, padding: '10px 16px', background: '#FBF9F5', borderBottom: '1px solid rgba(34,34,34,.08)', fontSize: '10.5px', letterSpacing: '.1em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400 }}>
          <span style={{ flex: 1, minWidth: 0 }}>Modèle</span>
          <span style={{ width: 250, flex: '0 0 auto' }}>Étapes reliées</span>
          <span style={{ width: 52, flex: '0 0 auto' }}>Format</span>
          <span style={{ width: 62, flex: '0 0 auto' }}>Statut</span>
          <span style={{ width: 78, flex: '0 0 auto' }}>Mis à jour</span>
          <span style={{ width: 140, flex: '0 0 auto' }} />
        </div>
        {filtered.length === 0 && <div style={{ padding: '24px 18px', textAlign: 'center', color: '#B8B2A8', fontSize: '13px' }}>Aucun modèle{q || stageF ? ' ne correspond à la recherche' : ''}.</div>}
        {filtered.map(({ t, sous: annexe }, i) => {
          const links = tplStageLinks(t)
          const archived = t.active === false
          const nVars = bodyKeyCounts(t.body).length
          const nAnn = annexe ? 0 : templates.filter((x) => x.annexeDe === t.id).length
          const parent = !annexe && t.annexeDe ? templates.find((p) => p.id === t.annexeDe) : undefined
          const nPj = t.annexes?.length ?? 0
          return (
            <div key={t.id + (annexe ? '-a' : '')} style={{ display: 'flex', alignItems: 'center', gap: 14, padding: annexe ? '8px 16px 8px 30px' : '11px 16px', borderTop: i ? '1px solid rgba(34,34,34,.06)' : 'none', opacity: archived ? 0.55 : 1, background: annexe ? '#FBF9F5' : '#fff' }}>
              {annexe && <span style={{ ...badge('#EDE7DE', '#5C5852'), width: 64, flex: '0 0 auto', textAlign: 'center', boxSizing: 'border-box' }}>{t.code === 'dip-page-garde' ? 'Garde' : `Annexe ${t.annexeNo ?? '?'}`}</span>}
              <div style={{ flex: 1, minWidth: 0 }}>
                <div style={{ fontSize: annexe ? '13px' : '13.5px', fontWeight: annexe ? 400 : 400, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{t.name || '(sans nom)'}</div>
                <div style={{ fontSize: '11px', color: '#B8B2A8', fontFamily: 'ui-monospace,monospace', marginTop: 1 }}>
                  {t.code || slugify(t.name)} · {nVars} variable{nVars > 1 ? 's' : ''}{nAnn ? ` · ${nAnn} annexes` : ''}{(t.bodyNl ?? '').trim() ? ' · FR + NL' : ''}
                  {parent && <span style={{ fontFamily: FONT }}> · aussi annexe {t.annexeNo ?? '?'} du {parent.code === 'dip' ? 'DIP' : `« ${parent.name} »`}</span>}
                  {nPj > 0 && ` · 📎 ${nPj}`}
                  {t.pieceExigee && nPj === 0 && <span style={{ color: '#8A6215', fontFamily: FONT, fontWeight: 400 }}> · ⚠ fichier à déposer</span>}
                  {t.jointEtude && <span style={{ fontFamily: FONT }}> · {t.etude === 'pre' ? 'pré-étude' : t.etude === 'cert' ? 'étude certifiée' : 'étude'} de l’emplacement jointe</span>}
                </div>
              </div>
              <div style={{ width: 250, flex: '0 0 auto', display: 'flex', gap: 5, flexWrap: 'wrap' }}>
                {links.length === 0 && <span style={{ fontSize: '11.5px', color: '#B8B2A8' }}>aucune</span>}
                {links.map((l, j) => <span key={j} style={badge('#EDE7DE', '#5C5852')} title={`${l.required ? 'obligatoire' : 'facultatif'} · ${trigLabel(l.trigger)}`}>{l.stageLabel}</span>)}
              </div>
              <div style={{ width: 52, flex: '0 0 auto' }}><span style={badge((t.format ?? 'pdf') === 'pdf' ? '#EFEDF6' : '#EDE7DE', (t.format ?? 'pdf') === 'pdf' ? '#4B3F7A' : '#5C5852')}>{(t.format ?? 'pdf').toUpperCase()}</span></div>
              <div style={{ width: 62, flex: '0 0 auto' }}><span style={badge(archived ? '#EDE7DE' : '#E7F2EA', archived ? '#7A736A' : '#1A6629')}>{archived ? 'Archivé' : 'Actif'}</span></div>
              <div style={{ width: 78, flex: '0 0 auto', fontSize: '11.5px', color: '#7A736A' }}>{fmtDate(t.updatedAt)}</div>
              <div style={{ width: 140, flex: '0 0 auto', display: 'flex', gap: 5, justifyContent: 'flex-end' }}>
                <button title="Éditer" onClick={() => setEditing({ ...t, stages: links })} style={icoBtn('Éditer', () => {})}>✎</button>
                <button title="Dupliquer" onClick={() => duplicate(t)} style={icoBtn('Dupliquer', () => {}, busyId === t.id)}>⧉</button>
                <button title="Prévisualiser" onClick={() => setPreviewing(t)} style={icoBtn('Prévisualiser', () => {})}>👁</button>
                {archived
                  ? <button title="Restaurer" onClick={() => setActive(t, true)} style={icoBtn('Restaurer', () => {}, busyId === t.id)}>↩</button>
                  : <button title="Archiver (le modèle disparaît des étapes sans être supprimé)" onClick={() => setActive(t, false)} style={icoBtn('Archiver', () => {}, busyId === t.id)}>🗄</button>}
                {archived && <button title="Supprimer définitivement" onClick={() => remove(t)} style={{ ...icoBtn('Supprimer', () => {}), color: ACCENT }}>✕</button>}
              </div>
            </div>
          )
        })}
      </div>

      {previewing && (
        <PreviewModal template={previewing} candidates={candidates} stageNames={stageNames} user={user} layout={layout} onClose={() => setPreviewing(null)} />
      )}
    </div>
  )
}

/* =================== Écran 2 — édition d'un modèle =================== */
function TemplateEditorV2({ value, stageNames, candidates, user, layout, tous, onClose, onSaved }: {
  value: Partial<DocTemplate>; stageNames: string[]; candidates: ProspectLite[]; user: string; layout: string
  /** Tous les modèles : pour « Annexe de » et la liste des annexes d'un modèle. */
  tous: DocTemplate[]
  onClose: () => void; onSaved: () => void
}) {
  const [t, setT] = useState<Partial<DocTemplate>>({ variables: [], stages: [], format: 'pdf', active: true, ...value })
  const [busy, setBusy] = useState(false)
  const [preview, setPreview] = useState(false)
  const [linking, setLinking] = useState(false)
  const taRef = useRef<HTMLTextAreaElement>(null)
  const importRef = useRef<HTMLInputElement>(null)
  const set = (patch: Partial<DocTemplate>) => setT((x) => ({ ...x, ...patch }))

  const body = t.body ?? ''
  // Version néerlandaise du texte (registre légal bilingue) : même squelette, mêmes variables.
  const [langEd, setLangEd] = useState<'fr' | 'nl'>('fr')
  const bodyNl = t.bodyNl ?? ''
  const texte = langEd === 'nl' ? bodyNl : body
  const setTexte = (v: string) => set(langEd === 'nl' ? { bodyNl: v } : { body: v })
  const declared = t.variables ?? []
  const links = t.stages ?? []
  const setVars = (v: TemplateVar[]) => set({ variables: v })

  // ---- analyse du corps : statut de chaque variable ----
  const found = useMemo(() => bodyKeyCounts(body), [body])
  const declaredKeys = useMemo(() => new Set(declared.map((v) => v.key)), [declared])
  const rows = found.map((f) => ({
    ...f,
    status: REGISTRY_BY_KEY[f.key] ? 'reconnue' as const : declaredKeys.has(f.key) ? 'custom' as const : 'inconnue' as const,
  }))
  const foundKeys = new Set(found.map((f) => f.key))
  const unused = declared.filter((v) => !foundKeys.has(v.key))
  const unknown = rows.filter((r) => r.status === 'inconnue')

  const insertAtCursor = (key: string) => {
    const token = `{{${key}}}`
    const ta = taRef.current
    const s = ta?.selectionStart ?? texte.length
    const e = ta?.selectionEnd ?? texte.length
    setTexte(texte.slice(0, s) + token + texte.slice(e))
    setTimeout(() => { if (ta) { ta.focus(); const pos = s + token.length; ta.setSelectionRange(pos, pos) } }, 0)
  }
  const declare = (key: string) => {
    if (!declaredKeys.has(key)) setVars([...declared, { key, label: key, source: 'manual', required: false }])
  }
  const cleanup = (key: string) => setVars(declared.filter((v) => v.key !== key))

  const onImport = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const f = e.target.files?.[0]
    if (importRef.current) importRef.current.value = ''
    if (!f) return
    setTexte(await unbundleHtml(await f.text()))
  }

  const save = async () => {
    if (busy) return
    if (!(t.name ?? '').trim()) { window.alert('Donnez un nom au modèle.'); return }
    if (unknown.length) {
      const list = unknown.map((u) => `{{${u.key}}}`).join(', ')
      if (!window.confirm(`⚠ ${unknown.length} variable${unknown.length > 1 ? 's' : ''} inconnue${unknown.length > 1 ? 's' : ''} dans le document : ${list}\n\nElles resteront vides à la génération tant qu'elles ne sont pas déclarées (bouton « Déclarer » dans le panneau Variables).\n\nEnregistrer quand même ?`)) return
    }
    setBusy(true)
    const id = await saveTemplate(t.id ?? null, {
      name: t.name, code: (t.code ?? '').trim() || slugify(t.name ?? ''), description: t.description ?? '',
      format: t.format ?? 'pdf', active: t.active ?? true, typeId: t.typeId ?? null,
      body, stages: links, variables: declared, bodyNl, nameNl: t.nameNl ?? '',
      annexeDe: t.annexeDe ?? null, annexeNo: t.annexeDe ? (t.annexeNo ?? 1) : null,
      pieceExigee: !!t.pieceExigee, jointEtude: !!t.jointEtude, etude: t.etude || (t.jointEtude ? 'full' : ''),
    })
    setBusy(false)
    if (id == null) { window.alert('Échec de l’enregistrement du modèle.'); return }
    onSaved()
  }

  const st = (s: 'reconnue' | 'custom' | 'inconnue') =>
    s === 'reconnue' ? badge('#E7F2EA', '#1A6629') : s === 'custom' ? badge('#EFEDF6', '#4B3F7A') : badge('#F9EEF0', ACCENT, { border: '1px solid rgba(141,29,44,.3)' })

  const vrow: React.CSSProperties = { display: 'flex', alignItems: 'center', gap: 8, padding: '7px 0', borderBottom: '1px dotted rgba(34,34,34,.12)', fontSize: '12px' }
  const vkey: React.CSSProperties = { fontFamily: 'ui-monospace,monospace', fontSize: '11.5px', color: '#1C1A17', flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis' }
  const seclbl: React.CSSProperties = { fontSize: '11px', letterSpacing: '.12em', textTransform: 'uppercase', color: ACCENT, fontWeight: 400, margin: '0 0 10px' }

  return (
    <div style={{ animation: 'crmUp .3s ease' }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 16, flexWrap: 'wrap' }}>
        <button onClick={onClose} style={btn()}>← Retour à la liste</button>
        <span style={{ fontSize: '17px', fontWeight: 400, marginLeft: 6, flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{t.name || 'Nouveau modèle'}</span>
        <button onClick={() => setPreview(true)} style={btn()}>👁 Prévisualiser</button>
        <button onClick={save} disabled={busy} style={{ ...primary, opacity: busy ? 0.7 : 1 }}>{busy ? 'Enregistrement…' : 'Enregistrer'}</button>
      </div>

      {/* 1 · Infos générales */}
      <div style={{ ...card, padding: '16px 20px', marginBottom: 16 }}>
        <p style={seclbl}>1 · Infos générales</p>
        <div style={{ display: 'grid', gridTemplateColumns: '2fr 1.4fr 1fr 1fr', gap: 12 }}>
          <div><label style={label}>Nom</label><input style={input} value={t.name ?? ''} onChange={(e) => set({ name: e.target.value })} placeholder="ex. Introduction Franchise autonome" /></div>
          <div><label style={label}>Code (slug)</label><input style={{ ...input, fontFamily: 'ui-monospace,monospace', fontSize: '12.5px' }} value={t.code ?? ''} onChange={(e) => set({ code: slugify(e.target.value) || e.target.value })} placeholder={slugify(t.name ?? '') || 'auto'} /></div>
          <div><label style={label}>Format de sortie</label>
            <select style={{ ...input, appearance: 'auto' }} value={t.format ?? 'pdf'} onChange={(e) => set({ format: e.target.value as 'pdf' | 'html' })}>
              <option value="pdf">PDF</option><option value="html">HTML</option>
            </select></div>
          <div><label style={label}>Statut</label>
            <select style={{ ...input, appearance: 'auto' }} value={t.active === false ? '0' : '1'} onChange={(e) => set({ active: e.target.value === '1' })}>
              <option value="1">Actif</option><option value="0">Archivé</option>
            </select></div>
        </div>
        <div style={{ marginTop: 10 }}><label style={label}>Description</label><input style={input} value={t.description ?? ''} onChange={(e) => set({ description: e.target.value })} placeholder="ex. Présentation du concept remise au candidat lors de l'entretien découverte." /></div>
        <div style={{ marginTop: 10 }}><label style={label} title="Nom du document généré pour un candidat néerlandophone">Nom en néerlandais</label><input style={input} lang="nl" value={t.nameNl ?? ''} onChange={(e) => set({ nameNl: e.target.value })} placeholder={t.name || '—'} /></div>
        <div style={{ marginTop: 12 }}>
          <label style={label} title="Le document apparaît dans le panneau de ces étapes">Étapes reliées</label>
          <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', alignItems: 'center' }}>
            {links.map((l, i) => (
              <span key={i} style={{ ...badge('#EDE7DE', '#5C5852', { padding: '5px 11px', fontSize: '11px', display: 'inline-flex', alignItems: 'center', gap: 6 }) }}>
                {l.stageLabel} · <b>{l.required ? 'obligatoire' : 'facultatif'}</b> · {trigLabel(l.trigger)}
                <button title="Obligatoire / facultatif" onClick={() => set({ stages: links.map((x, j) => j === i ? { ...x, required: !x.required } : x) })} style={{ ...mini, padding: '1px 7px', fontSize: '10px' }}>{l.required ? '→ facultatif' : '→ obligatoire'}</button>
                <button title="Changer le déclencheur" onClick={() => set({ stages: links.map((x, j) => j === i ? { ...x, trigger: x.trigger === 'manuel' ? 'entree_etape' : 'manuel' } : x) })} style={{ ...mini, padding: '1px 7px', fontSize: '10px' }}>↻</button>
                <button title="Détacher" onClick={() => set({ stages: links.filter((_, j) => j !== i) })} style={{ border: 'none', background: 'none', cursor: 'pointer', color: ACCENT, fontSize: '11px', padding: 0, fontFamily: FONT }}>✕</button>
              </span>
            ))}
            {linking ? (
              <select autoFocus style={{ ...input, width: 'auto', padding: '5px 9px', fontSize: '12px', appearance: 'auto' }}
                onBlur={() => setLinking(false)}
                onChange={(e) => {
                  const v = e.target.value
                  if (v && !links.some((l) => l.stageLabel === v)) set({ stages: [...links, { stageLabel: v, required: false, trigger: 'manuel' }] })
                  setLinking(false)
                }}>
                <option value="">— choisir une étape —</option>
                {stageNames.filter((n) => !links.some((l) => l.stageLabel === n)).map((n, i) => <option key={i} value={n}>{n}</option>)}
              </select>
            ) : (
              <button onClick={() => setLinking(true)} style={mini}>＋ Relier une étape…</button>
            )}
          </div>
        </div>
      </div>

      <div className="crm-docs-edgrid">
        {/* 2 · Éditeur HTML */}
        <div style={{ minWidth: 0 }}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 10, margin: '0 0 10px' }}>
            <p style={{ ...seclbl, margin: 0 }}>2 · Éditeur HTML</p>
            <div role="group" aria-label="Langue du texte" title="Le texte français et sa version néerlandaise (même squelette, mêmes variables) : un candidat néerlandophone reçoit la NL"
              style={{ display: 'inline-flex', background: '#EDE7DE', borderRadius: 7, padding: 3, gap: 2 }}>
              {(['fr', 'nl'] as const).map((l) => (
                <button key={l} type="button" aria-pressed={langEd === l} onClick={() => setLangEd(l)}
                  style={{ border: 'none', borderRadius: 6, padding: '4px 11px', fontSize: '11.5px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT, background: langEd === l ? '#fff' : 'transparent', color: langEd === l ? '#1C1A17' : '#7A736A', boxShadow: langEd === l ? '0 1px 2px rgba(34,34,34,.14)' : 'none' }}>
                  {l.toUpperCase()}{l === 'nl' && !bodyNl.trim() ? ' ·' : ''}
                </button>
              ))}
            </div>
            {langEd === 'nl' && !bodyNl.trim() && <button onClick={() => set({ bodyNl: body })} style={mini} title="Copier le texte français comme point de départ de la traduction">Partir du texte français</button>}
            {langEd === 'nl' && bodyNl.trim() && keysInBody(bodyNl).sort().join(',') !== keysInBody(body).sort().join(',') && (
              <span style={{ fontSize: '11px', color: '#8A6215', fontWeight: 400 }} title={`FR : ${keysInBody(body).filter((k) => !keysInBody(bodyNl).includes(k)).join(', ') || '—'} · NL : ${keysInBody(bodyNl).filter((k) => !keysInBody(body).includes(k)).join(', ') || '—'}`}>⚠ Variables différentes du français</span>
            )}
          </div>
          <CodeEditor value={texte} onChange={setTexte} taRef={taRef}
            toolbar={
              <>
                <input ref={importRef} type="file" accept=".html,.htm,text/html" onChange={onImport} style={{ display: 'none' }} />
                <button onClick={() => importRef.current?.click()} style={{ border: 'none', background: 'none', color: '#B8B2A8', fontSize: '11px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }}>⬆ Importer un .html</button>
              </>
            } />
        </div>

        {/* 3 · Variables */}
        <div style={{ minWidth: 0 }}>
          <p style={seclbl}>3 · Variables</p>
          <div style={{ ...card, padding: '14px 16px', marginBottom: 12 }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: 6, fontSize: '12px', fontWeight: 400, marginBottom: 6, flexWrap: 'wrap' }}>
              <span>Variables détectées dans ce document</span>
              {unknown.length > 0 && <span style={st('inconnue')}>{unknown.length} inconnue{unknown.length > 1 ? 's' : ''}</span>}
              {unknown.length > 1 && <button onClick={() => setVars([...declared, ...unknown.map((u) => ({ key: u.key, label: u.key, source: 'manual', required: false }))])} style={mini}>Tout déclarer</button>}
            </div>
            {rows.length === 0 && <div style={{ fontSize: '12px', color: '#B8B2A8' }}>Aucune variable <code>{'{{…}}'}</code> dans le corps pour l'instant.</div>}
            {rows.map((r) => (
              <div key={r.key} style={vrow}>
                <span style={st(r.status)}>{r.status}</span>
                <span style={vkey}>{`{{${r.key}}}`}</span>
                <span style={{ fontSize: '10px', color: '#B8B2A8', flex: '0 0 auto' }}>
                  ×{r.n}{REGISTRY_BY_KEY[r.key] ? ' · ' + REGISTRY_BY_KEY[r.key].label : declaredKeys.has(r.key) ? ' · ' + (declared.find((v) => v.key === r.key)?.label || '') : ''}
                </span>
                {r.status === 'inconnue' && <button onClick={() => declare(r.key)} style={mini}>Déclarer</button>}
              </div>
            ))}
            {unused.map((v) => (
              <div key={'u' + v.key} style={{ ...vrow, opacity: 0.6 }}>
                <span style={badge('#EDE7DE', '#7A736A')}>non utilisée</span>
                <span style={vkey}>{`{{${v.key}}}`}</span>
                <button onClick={() => cleanup(v.key)} style={mini}>Nettoyer</button>
              </div>
            ))}
            {unknown.length > 0 && <div style={{ fontSize: '10.5px', color: ACCENT, marginTop: 8 }}>⚠ Non déclarées : vides à la génération.</div>}
          </div>

          <div style={{ ...card, padding: '14px 16px', marginBottom: 12 }}>
            <div style={{ fontSize: '12px', fontWeight: 400, marginBottom: 4 }}>Registre système — insérer au curseur</div>
            {DOC_REGISTRY.map((g) => (
              <div key={g.cat}>
                <div style={{ fontSize: '10px', letterSpacing: '.1em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400, margin: '12px 0 4px' }}>{g.cat}</div>
                {g.items.map((it) => (
                  <div key={it.key} style={vrow}>
                    <span style={vkey}>{`{{${it.key}}}`}</span>
                    <span style={{ fontSize: '10px', color: '#B8B2A8', flex: '0 0 auto' }}>{it.label}</span>
                    <button onClick={() => insertAtCursor(it.key)} style={mini}>Insérer</button>
                  </div>
                ))}
              </div>
            ))}
          </div>

          <div style={{ ...card, padding: '14px 16px' }}>
            <div style={{ fontSize: '12px', fontWeight: 400, marginBottom: 6 }}>Variables personnalisées du document</div>
            {declared.length === 0 && <div style={{ fontSize: '12px', color: '#B8B2A8', marginBottom: 6 }}>Aucune.</div>}
            {declared.map((v, i) => (
              <div key={i} style={{ display: 'grid', gridTemplateColumns: '1fr 1fr 1fr 1fr auto auto', gap: 6, alignItems: 'center', marginBottom: 6 }}>
                <input value={v.key} onChange={(e) => setVars(declared.map((x, j) => j === i ? { ...x, key: e.target.value.trim() } : x))} placeholder="clé" style={{ ...input, padding: '6px 9px', fontSize: '11.5px', fontFamily: 'ui-monospace,monospace' }} />
                <input value={v.label} onChange={(e) => setVars(declared.map((x, j) => j === i ? { ...x, label: e.target.value } : x))} placeholder="libellé (aide à la saisie)" style={{ ...input, padding: '6px 9px', fontSize: '11.5px' }} />
                <input value={v.defaultValue ?? ''} onChange={(e) => setVars(declared.map((x, j) => j === i ? { ...x, defaultValue: e.target.value } : x))} placeholder="valeur par défaut" title="Valeur appliquée à la génération (ajustable par candidat dans le panneau d'étape). Vide = à saisir." style={{ ...input, padding: '6px 9px', fontSize: '11.5px', background: (v.defaultValue ?? '') !== '' ? '#EDE7DE' : '#FBF9F5' }} />
                <input value={v.defaultValueNl ?? ''} lang="nl" onChange={(e) => setVars(declared.map((x, j) => j === i ? { ...x, defaultValueNl: e.target.value } : x))} placeholder="défaut NL" title="Valeur par défaut dans la version néerlandaise du document. Vide = la valeur française." style={{ ...input, padding: '6px 9px', fontSize: '11.5px', background: (v.defaultValueNl ?? '') !== '' ? '#EDE7DE' : '#FBF9F5' }} />
                <label style={{ display: 'inline-flex', alignItems: 'center', gap: 4, fontSize: '10.5px', color: '#5C5852' }} title="Bloque la génération tant que la valeur n'est pas remplie">
                  <input type="checkbox" checked={v.required} onChange={(e) => setVars(declared.map((x, j) => j === i ? { ...x, required: e.target.checked } : x))} />oblig.
                </label>
                <button onClick={() => cleanup(v.key)} title="Retirer" style={{ ...mini, color: ACCENT }}>✕</button>
              </div>
            ))}
            <button onClick={() => setVars([...declared, { key: '', label: '', source: 'manual', required: false }])} style={{ ...mini, marginTop: 4 }}>＋ Ajouter une variable</button>
          </div>
        </div>
      </div>

      <AnnexesModele t={t} set={set} tous={tous} />

      {preview && (
        <PreviewModal template={{ ...(t as DocTemplate), body }} candidates={candidates} stageNames={stageNames} user={user} layout={layout} onClose={() => setPreview(false)} />
      )}
    </div>
  )
}

/* =================== 4 · Annexe d'un autre modèle, pièces jointes =================== */
/** Un modèle peut être l'annexe n° N d'un autre (le DIP et ses huit annexes) :
 *  il se génère avec lui, dans la même fenêtre. Ses pièces jointes (PDF…)
 *  partent avec chaque document généré depuis ce modèle. */
function AnnexesModele({ t, set, tous }: { t: Partial<DocTemplate>; set: (p: Partial<DocTemplate>) => void; tous: DocTemplate[] }) {
  const [files, setFiles] = useState<TemplateFile[]>(t.annexes ?? [])
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState('')
  const fileRef = useRef<HTMLInputElement>(null)
  useEffect(() => { if (t.id) void listTemplateFiles(t.id).then(setFiles) }, [t.id])
  const parents = tous.filter((x) => x.id !== t.id && !x.annexeDe)
  const sesAnnexes = t.id ? tous.filter((x) => x.annexeDe === t.id).sort((a, b) => rangAnnexe(a) - rangAnnexe(b)) : []
  const seclbl: React.CSSProperties = { fontSize: '11px', letterSpacing: '.12em', textTransform: 'uppercase', color: ACCENT, fontWeight: 400, margin: '0 0 10px' }
  const deposer = async (f: File) => {
    if (!t.id) return
    setBusy(true); setMsg('')
    const r = await uploadTemplateFile(t.id, f, f.name)
    setBusy(false)
    if (r.id == null) { setMsg(r.error || 'Échec du dépôt.'); return }
    setFiles(await listTemplateFiles(t.id))
  }
  const retirer = async (f: TemplateFile) => {
    if (!window.confirm(`Retirer « ${f.name} » des pièces jointes de ce modèle ?`)) return
    if (await deleteTemplateFile(f.id) && t.id) setFiles(await listTemplateFiles(t.id))
  }
  return (
    <div style={{ ...card, padding: '16px 20px', marginTop: 16 }}>
      <p style={seclbl}>4 · Annexe et pièces jointes</p>
      <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap', alignItems: 'flex-end' }}>
        <div style={{ minWidth: 260, flex: '1 1 260px' }}>
          <label style={label} title="Une annexe se génère avec son modèle, dans la même fenêtre, avec les mêmes valeurs">Annexe de</label>
          <select style={{ ...input, appearance: 'auto' }} value={t.annexeDe ?? ''} disabled={sesAnnexes.length > 0}
            onChange={(e) => { const v = e.target.value ? parseInt(e.target.value, 10) : null; set({ annexeDe: v, annexeNo: v ? (t.annexeNo ?? 1) : null }) }}>
            <option value="">— modèle autonome —</option>
            {parents.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
          </select>
        </div>
        {t.annexeDe && (
          <div style={{ width: 90 }}><label style={label}>N°</label>
            <input type="number" min={0} max={99} style={input} value={t.annexeNo ?? 1} onChange={(e) => { const n = parseInt(e.target.value, 10); set({ annexeNo: Math.max(0, Math.min(99, Number.isNaN(n) ? 1 : n)) }) }} /></div>
        )}
        <label style={{ display: 'inline-flex', alignItems: 'center', gap: 6, fontSize: '12.5px', color: '#1C1A17', padding: '9px 0' }} title="Sans fichier joint, la génération le signale">
          <input type="checkbox" checked={!!t.pieceExigee} onChange={(e) => set({ pieceExigee: e.target.checked })} /> Exige une pièce jointe
        </label>
        <div style={{ width: 230 }} title="L'étude de l'emplacement rattaché au candidat (Emplacements → Éditer → Études de marché) qui part avec ce document"><label style={label}>Joint l’étude de marché</label>
          <select style={input} value={t.etude || (t.jointEtude ? 'full' : '')} onChange={(e) => { const v = e.target.value as '' | 'pre' | 'full' | 'cert'; set({ etude: v, jointEtude: v !== '' }) }}>
            <option value="">Aucune</option><option value="pre">Pré-étude de marché</option><option value="full">Étude de marché complète</option><option value="cert">Étude de marché certifiée</option>
          </select></div>
      </div>
      {sesAnnexes.length > 0 && (
        <div style={{ marginTop: 12 }}>
          <label style={label}>Ses annexes</label>
          <div style={{ display: 'flex', flexDirection: 'column', gap: 4 }}>
            {sesAnnexes.map((a) => (
              <div key={a.id} style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: '12.5px' }}>
                <span style={{ ...badge('#EDE7DE', '#5C5852'), width: 64, textAlign: 'center', boxSizing: 'border-box', flex: '0 0 auto' }}>{a.code === 'dip-page-garde' ? 'Garde' : `Annexe ${a.annexeNo ?? '?'}`}</span>
                <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{a.name}</span>
                <span style={{ width: 150, flex: '0 0 auto', fontSize: '11.5px', color: a.pieceExigee && !(a.annexes?.length) ? '#8A6215' : '#7A736A', fontWeight: a.pieceExigee && !(a.annexes?.length) ? 400 : 400 }}>
                  {a.jointEtude ? (a.etude === 'pre' ? 'pré-étude de l’emplacement' : a.etude === 'cert' ? 'étude certifiée' : 'étude de l’emplacement') : (a.annexes?.length ? `📎 ${a.annexes.length} pièce${a.annexes.length > 1 ? 's' : ''}` : (a.pieceExigee ? '⚠ fichier à déposer' : 'texte'))}
                </span>
              </div>
            ))}
          </div>
        </div>
      )}
      <div style={{ marginTop: 14 }}>
        <label style={label} title="Elles partent avec chaque document généré depuis ce modèle (e-mail d'étape)">Pièces jointes du modèle</label>
        {!t.id && <div style={{ fontSize: '12px', color: '#7A736A' }}>Enregistrez le modèle pour y joindre des fichiers.</div>}
        {t.id && (
          <>
            {files.map((f) => (
              <div key={f.id} style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '6px 0', borderBottom: '1px dotted rgba(34,34,34,.12)', fontSize: '12.5px' }}>
                <span>📄</span>
                <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{f.name}</span>
                <a href={urlPiece('tf:' + f.id)} target="_blank" rel="noreferrer" style={{ ...mini, textDecoration: 'none', width: 64, textAlign: 'center', flex: '0 0 auto', whiteSpace: 'nowrap', boxSizing: 'border-box' }}>👁 Voir</a>
                <button onClick={() => retirer(f)} title="Retirer" style={{ ...mini, color: ACCENT, flex: '0 0 auto' }}>✕</button>
              </div>
            ))}
            <input ref={fileRef} type="file" accept=".pdf,.png,.jpg,.jpeg,.webp,.docx" style={{ display: 'none' }}
              onChange={(e) => { const f = e.target.files?.[0]; if (fileRef.current) fileRef.current.value = ''; if (f) void deposer(f) }} />
            <button onClick={() => fileRef.current?.click()} disabled={busy} style={{ ...mini, marginTop: 8, padding: '5px 12px' }}>{busy ? 'Dépôt…' : '＋ Joindre un fichier'}</button>
            {msg && <span style={{ fontSize: '12px', color: ACCENT, marginLeft: 10 }}>{msg}</span>}
          </>
        )}
      </div>
    </div>
  )
}

/* =================== Éditeur de code (numéros de ligne + coloration) =================== */
const HL_LIMIT = 150_000   // au-delà, texte brut (pas de coloration) pour rester fluide
const hlHtml = (src: string): string => {
  let s = escapeHtml(src)
  s = s.replace(/(&lt;!--[\s\S]*?--&gt;)/g, '<span class="cm">$1</span>')
  s = s.replace(/(&lt;\/?[a-zA-Z](?:(?!&gt;)[\s\S])*?&gt;)/g, '<span class="tg">$1</span>')
  s = s.replace(/(\{\{\s*[\w.-]+\s*\}\})/g, '<span class="vr">$1</span>')
  return s
}
function CodeEditor({ value, onChange, taRef, toolbar }: {
  value: string; onChange: (v: string) => void; taRef: React.RefObject<HTMLTextAreaElement | null>; toolbar?: React.ReactNode
}) {
  const preRef = useRef<HTMLPreElement>(null)
  const gutRef = useRef<HTMLPreElement>(null)
  const big = value.length > HL_LIMIT
  const lineCount = useMemo(() => value.split('\n').length, [value])
  const highlighted = useMemo(() => (big ? null : hlHtml(value)), [value, big])
  const gutter = useMemo(() => Array.from({ length: lineCount }, (_, i) => i + 1).join('\n'), [lineCount])
  const sync = () => {
    const ta = taRef.current
    if (!ta) return
    if (preRef.current) { preRef.current.scrollTop = ta.scrollTop; preRef.current.scrollLeft = ta.scrollLeft }
    if (gutRef.current) gutRef.current.scrollTop = ta.scrollTop
  }
  const mono: React.CSSProperties = { fontFamily: "ui-monospace,'Cascadia Code',SFMono-Regular,Menlo,monospace", fontSize: '12px', lineHeight: 1.6, tabSize: 2 as unknown as number }
  return (
    <div className="crm-code" style={{ background: '#1C1A17', borderRadius: 12, overflow: 'hidden' }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, background: '#2E2C29', padding: '8px 12px' }}>
        <span style={{ fontSize: '11px', color: '#B8B2A8', fontFamily: FONT }}>contenu_html · {lineCount.toLocaleString('fr-BE')} ligne{lineCount > 1 ? 's' : ''}{big ? ' · document volumineux : coloration désactivée' : ''}</span>
        <span style={{ flex: 1 }} />
        {toolbar}
      </div>
      <div style={{ display: 'flex', height: 480 }}>
        <pre ref={gutRef} aria-hidden style={{ ...mono, margin: 0, padding: '10px 10px 10px 0', width: 46, flex: '0 0 auto', textAlign: 'right', color: '#6b675f', background: '#1C1A17', overflow: 'hidden', userSelect: 'none' }}>{gutter}</pre>
        <div style={{ position: 'relative', flex: 1, minWidth: 0 }}>
          {!big && (
            <pre ref={preRef} aria-hidden dangerouslySetInnerHTML={{ __html: (highlighted ?? '') + '\n' }}
              style={{ ...mono, margin: 0, padding: '10px 14px', position: 'absolute', inset: 0, overflow: 'hidden', color: '#E6E0D8', whiteSpace: 'pre', pointerEvents: 'none' }} />
          )}
          <textarea ref={taRef as React.RefObject<HTMLTextAreaElement>} value={value} onChange={(e) => onChange(e.target.value)} onScroll={sync} spellCheck={false}
            style={{ ...mono, position: 'absolute', inset: 0, width: '100%', height: '100%', boxSizing: 'border-box', padding: '10px 14px', border: 'none', outline: 'none', resize: 'none', background: 'transparent', color: big ? '#E6E0D8' : 'transparent', caretColor: '#E6E0D8', whiteSpace: 'pre', overflow: 'auto' }} />
        </div>
      </div>
    </div>
  )
}

/* =================== Prévisualisation (candidat réel ou exemples) =================== */
export function PreviewModal({ template, candidates, stageNames, user, layout, onClose }: {
  template: DocTemplate; candidates: ProspectLite[]; stageNames: string[]; user: string; layout: string; onClose: () => void
}) {
  const [candIdx, setCandIdx] = useState(-1)
  const cand = candIdx >= 0 ? candidates[candIdx] : null
  const [lang, setLang] = useState<LangDoc>('fr')
  useEffect(() => { if (cand) setLang(langDocDe(cand.lang)) }, [cand])
  const version = corpsModele(template, lang)
  const links = tplStageLinks(template)
  const stageName = links[0]?.stageLabel ?? (cand ? stageNames[cand.stageIdx] ?? '' : stageNames[0] ?? '')
  const tfb = useTfbuddy(/data-(tfbuddy|formation)/.test(template.body))
  const bud = useBudget(template.body.includes('data-budget'))

  const html = useMemo(() => {
    const vars = effectiveVars(template.body, template.variables ?? [])
    let values: Record<string, string>
    if (cand) {
      // Candidat réel : rendu FIDÈLE au document final — une variable sans
      // valeur reste vide (pas de « guillemets d'exemple » dans le PDF).
      values = resolveDocValues(vars, { name: cand.name, zone: cand.zone, email: cand.email, phone: cand.phone, portal: cand.portal, lang: version.lang }, stageNames[cand.stageIdx] ?? stageName, user)
      return applyLayout(layout, sanitizeDocHtml(rendreDoc(expandDocCharts(version.body, values, version.lang), values, version.lang)), version.lang)
    }
    // Mode « valeurs d'exemple » : chaque variable montre son libellé entre « » —
    // pour vérifier la structure, pas pour imprimer.
    values = Object.fromEntries(vars.map((v) => [v.key, defautDe(v, version.lang).trim() || `«${v.label || v.key}»`]))
    return applyLayout(layout, sanitizeDocHtml(mergeDoc(expandDocCharts(version.body, values, version.lang), values)), version.lang)
  }, [template, cand, layout, stageName, user, stageNames, tfb, bud, version.body, version.lang])

  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 130, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: '20px 16px' }}>
      <div onClick={onClose} style={{ position: 'fixed', inset: 0, background: 'rgba(0,0,0,.42)', backdropFilter: 'blur(2px)' }} />
      <div style={{ position: 'relative', width: '100%', maxWidth: 'min(1100px, 92vw)', height: 'min(860px, 90vh)', display: 'flex', flexDirection: 'column', background: '#FFFFFF', border: '1px solid rgba(34,34,34,.1)', borderRadius: 12, padding: 22, boxShadow: '0 30px 60px -20px rgba(0,0,0,.4)' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 12, flexWrap: 'wrap' }}>
          <div style={{ fontSize: '16px', fontWeight: 400, flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>Prévisualiser — {template.name}</div>
          <div role="group" aria-label="Langue" title={(template.bodyNl ?? '').trim() ? 'Version française ou néerlandaise' : 'Pas de version néerlandaise : le français s’affiche'}
            style={{ display: 'inline-flex', background: '#EDE7DE', borderRadius: 7, padding: 3, gap: 2 }}>
            {(['fr', 'nl'] as const).map((l) => (
              <button key={l} type="button" aria-pressed={lang === l} onClick={() => setLang(l)}
                style={{ border: 'none', borderRadius: 6, padding: '5px 11px', fontSize: '12px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT, background: lang === l ? '#fff' : 'transparent', color: lang === l ? '#1C1A17' : '#7A736A' }}>{l.toUpperCase()}</button>
            ))}
          </div>
          <select value={candIdx} onChange={(e) => setCandIdx(parseInt(e.target.value, 10))} style={{ ...input, width: 'auto', padding: '7px 10px', fontSize: '12.5px', appearance: 'auto' }}>
            <option value={-1}>Valeurs d'exemple («libellés»)</option>
            {candidates.map((c, i) => <option key={i} value={i}>{c.name}</option>)}
          </select>
          <button onClick={() => printAsPdf(cand ? docFileName(template, cand.name).replace(/\.pdf$/, '') : template.name, html)} style={btn()} title="Aperçu A4 → imprimer ou enregistrer en PDF">🖨 PDF</button>
          <button onClick={onClose} aria-label="Fermer" style={{ ...btn(), fontSize: '15px' }}>✕</button>
        </div>
        <div style={{ flex: '1 1 auto', minHeight: 0 }}><FitPreview html={html} /></div>
      </div>
    </div>
  )
}
