import { useEffect, useMemo, useRef, useState } from 'react'
import {
  listDocTypes, addDocType, listTemplates, saveTemplate, deleteTemplate,
  listDocuments, getDocument, saveDocument, setDocumentStatus, deleteDocument,
  uploadDocument, analyzeDocument, sendToDocuSign, getSettings, saveSettings,
  listTemplateFiles, uploadTemplateFile, deleteTemplateFile,
  type DocType, type DocTemplate, type TemplateVar, type DocItem, type DocFull, type DocStatus,
  type DocAI, type AiSettings, type TemplateFile,
} from './api'
import type { PortalProfile } from './data'
import { mergeDoc, mergeDocStrict, keysInBody, todayFR, autoValue, applyLayout, withDocBreaks, PLACEHOLDER_RE, escapeHtml, effectiveVars, sanitizeDocHtml, expandDocCharts } from './docmerge'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

/** Candidate/stage data the CRM already holds — passed down so generation can
 *  resolve the prospect-based merge variables without a second fetch. */
export type ProspectLite = { name: string; zone: string; stageIdx: number; email?: string; portal?: PortalProfile | null }

/** Sources de variables + clé suggérée pour l'insertion assistée. */
const SOURCES: { value: string; label: string; key?: string }[] = [
  { value: 'manual', label: 'Saisie manuelle' },
  { value: 'candidate.name', label: 'Prospect — nom complet', key: 'nom' },
  { value: 'candidate.firstName', label: 'Prospect — prénom', key: 'prenom' },
  { value: 'candidate.email', label: 'Prospect — e-mail', key: 'email' },
  { value: 'candidate.zone', label: 'Prospect — emplacement / zone', key: 'zone' },
  { value: 'candidate.stage', label: 'Étape courante', key: 'etape' },
  { value: 'candidate.age', label: 'Profil — âge', key: 'age' },
  { value: 'candidate.dispo', label: 'Profil — disponibilité', key: 'disponibilite' },
  { value: 'candidate.parcours', label: 'Profil — parcours professionnel', key: 'parcours' },
  { value: 'candidate.expBoul', label: 'Profil — expérience boulangerie', key: 'experience' },
  { value: 'candidate.apport', label: 'Financement — apport (€)', key: 'apport' },
  { value: 'candidate.needBank', label: 'Financement — prêt bancaire', key: 'pret_bancaire' },
  { value: 'candidate.needSubord', label: 'Financement — prêt subordonné', key: 'pret_subordonne' },
  { value: 'candidate.motivation', label: 'Motivation', key: 'motivation' },
  { value: 'system.today', label: 'Date du jour', key: 'date' },
  { value: 'system.user', label: 'Consultant connecté', key: 'consultant' },
]
const sourceLabel = (s: string) => SOURCES.find((x) => x.value === s)?.label ?? s
/** Palette d'insertion assistée (toutes les sources auto, hors saisie manuelle). */
const PALETTE = SOURCES.filter((s) => s.value !== 'manual' && s.key)

const STATUSES: { value: DocStatus; label: string; bg: string; fg: string }[] = [
  { value: 'brouillon', label: 'Brouillon', bg: '#F1ECE4', fg: '#5C5950' },
  { value: 'genere', label: 'Généré', bg: '#F7EFE6', fg: '#6b4420' },
  { value: 'envoye', label: 'Envoyé', bg: '#EFEDF6', fg: '#4B3F7A' },
  { value: 'signe', label: 'Signé', bg: '#E7F2EA', fg: '#1A6629' },
]
const statusStyle = (s: string): React.CSSProperties => {
  const o = STATUSES.find((x) => x.value === s)
  return { display: 'inline-flex', borderRadius: 999, padding: '3px 10px', fontSize: '11px', fontWeight: 600, background: o?.bg ?? '#EFEAE1', color: o?.fg ?? '#5C5950', whiteSpace: 'nowrap' }
}
const statusLabel = (s: string) => STATUSES.find((x) => x.value === s)?.label ?? s

// Fusion & résolution des variables : logique partagée (docmerge.ts).
const merge = mergeDoc

/** Ouvre une vue A4 imprimable (en-tête logo, pied de page) et lance l'impression → PDF.
 *  Le <title> injecté devient le nom de fichier proposé par « Enregistrer en PDF ». */
const PRINT_JS = '<script>window.onload=function(){setTimeout(function(){window.focus();window.print();},350);};<\/script>'
export function printAsPdf(name: string, bodyHtml: string) {
  const w = window.open('', '_blank')
  if (!w) { window.alert('Autorisez les fenêtres pop-up pour générer le PDF.'); return }
  // Si le document porte déjà sa mise en page (papier à en-tête), on l'imprime tel quel.
  if (/<!doctype|<style|@page/i.test(bodyHtml)) {
    const t = '<title>' + escapeHtml(name) + '</title>'
    const withTitle = /<title[\s>]/i.test(bodyHtml)
      ? bodyHtml.replace(/<title[\s>][\s\S]*?<\/title>/i, () => t)
      : (/<head[\s>]/i.test(bodyHtml) ? bodyHtml.replace(/<head(\s[^>]*)?>/i, (m0) => m0 + t) : t + bodyHtml)
    w.document.write(withTitle + PRINT_JS)
    w.document.close()
    return
  }
  const logo = new URL('img/logo.png', document.baseURI).href
  const esc = (s: string) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
  w.document.write(`<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>${esc(name)}</title>
<style>
  @page { size: A4; margin: 18mm 18mm 20mm; }
  * { box-sizing: border-box; }
  body { font-family: Georgia,'Times New Roman',serif; color:#232220; line-height:1.55; font-size:12pt; margin:0; }
  .doc-head { display:flex; align-items:center; justify-content:space-between; gap:16px; border-bottom:2px solid #8D1D2C; padding-bottom:10px; margin-bottom:22px; }
  .doc-head img { height:22px; width:auto; }
  .doc-head .t { font-size:9pt; letter-spacing:.16em; text-transform:uppercase; color:#8A847C; }
  .doc-body h1 { font-size:18pt; } .doc-body h2 { font-size:14pt; }
  .doc-body img, .doc-body table { max-width:100%; }
  .doc-foot { position:fixed; bottom:8mm; left:18mm; right:18mm; text-align:center; font-size:8.5pt; color:#8A847C; border-top:1px solid rgba(35,34,32,.15); padding-top:5px; }
</style></head><body>
  <div class="doc-head"><img src="${logo}" alt="L'Atelier By" onerror="this.style.display='none'"><span class="t">${esc(name)}</span></div>
  <div class="doc-body">${bodyHtml}</div>
  <div class="doc-foot">L'Atelier By — ${esc(name)} · édité le ${todayFR()}</div>
  <script>window.onload=function(){setTimeout(function(){window.focus();window.print();},350);};</script>
</body></html>`)
  w.document.close()
}

const eyebrow: React.CSSProperties = { fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, margin: 0 }
const h1: React.CSSProperties = { fontSize: '30px', fontWeight: 400, letterSpacing: '-.02em', margin: '4px 0 0' }
const label: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5C5950', fontWeight: 500, marginBottom: 6 }
const input: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: '#232220', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '10px 12px' }
const btn = (): React.CSSProperties => ({ background: '#fff', border: '1px solid rgba(35,34,32,.14)', color: '#5C5950', borderRadius: 8, padding: '6px 11px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT })
const primary: React.CSSProperties = { background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '10px 18px', fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }

export default function Documents({ candidates, stages, user }: { candidates: ProspectLite[]; stages: { name: string }[]; user: string }) {
  const [sub, setSub] = useState<'lexique' | 'modeles'>('lexique')
  const [types, setTypes] = useState<DocType[]>([])
  const [templates, setTemplates] = useState<DocTemplate[]>([])
  const [docs, setDocs] = useState<DocItem[]>([])
  const [filter, setFilter] = useState<{ typeId: number | null; status: string; prospect: string }>({ typeId: null, status: '', prospect: '' })

  const [editing, setEditing] = useState<Partial<DocTemplate> | null>(null)
  const [generating, setGenerating] = useState<DocTemplate | null>(null)
  const [viewing, setViewing] = useState<DocFull | null>(null)
  const [uploading, setUploading] = useState(false)
  const [showSettings, setShowSettings] = useState(false)
  const [modHelp, setModHelp] = useState(false)
  const [settings, setSettings] = useState<AiSettings>({ aiConfigured: false, aiModel: 'claude-opus-5' })

  const typeLabel = (id: number | null) => types.find((t) => t.id === id)?.label ?? '—'

  const loadTypes = () => listDocTypes().then(setTypes)
  const loadTemplates = () => listTemplates().then(setTemplates)
  const loadDocs = () => listDocuments({ typeId: filter.typeId, status: filter.status || undefined, prospect: filter.prospect || undefined }).then(setDocs)
  useEffect(() => { loadTypes(); loadTemplates(); getSettings().then(setSettings) }, [])
  useEffect(() => { loadDocs() }, [filter.typeId, filter.status, filter.prospect])

  return (
    <div style={{ animation: 'crmUp .3s ease' }}>
      <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 16, flexWrap: 'wrap', marginBottom: 20 }}>
        <div>
          <p style={eyebrow}>Publipostage & lexique</p>
          <div style={{ display: 'flex', alignItems: 'center', gap: 9 }}>
            <h1 style={h1}>Documents & contrats</h1>
            <button onClick={() => setModHelp((v) => !v)} title="Comment marche ce module ?" aria-label="Aide"
              style={{ width: 20, height: 20, flex: '0 0 auto', borderRadius: '50%', border: '1px solid ' + (modHelp ? ACCENT : 'rgba(35,34,32,.28)'), background: modHelp ? ACCENT : '#fff', color: modHelp ? '#fff' : '#8A847C', cursor: 'pointer', fontSize: '12px', fontWeight: 700, fontStyle: 'italic', fontFamily: 'Georgia,serif', lineHeight: 1, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', padding: 0 }}>i</button>
          </div>
          <p style={{ fontSize: '14px', color: '#8A847C', margin: '8px 0 0', maxWidth: '64ch', lineHeight: 1.5 }}>Créez des modèles avec des variables de fusion, générez les documents d'un prospect, et retrouvez tout classé par type dans le Lexique.</p>
          {modHelp && (
            <div style={{ background: '#F6F2FA', border: '1px solid rgba(90,60,120,.16)', borderRadius: 12, padding: '13px 16px', margin: '12px 0 0', maxWidth: '68ch', fontSize: '12.5px', lineHeight: 1.6, color: '#4A4458' }}>
              <p style={{ margin: '0 0 6px' }}><b>Modèles</b> : les documents types réutilisables (contrat, attestation…) avec des variables remplies automatiquement. On les crée/édite ici.</p>
              <p style={{ margin: '0 0 6px' }}><b>Lexique</b> : le classement de tous les documents <b>générés ou téléversés</b>, rangés par <b>Type</b> et par prospect. C'est votre archive consultable.</p>
              <p style={{ margin: 0 }}><b>Génération</b> : depuis un modèle (bouton « Générer »), ou en <b>1 clic depuis la fiche d'un candidat</b> si le modèle est rattaché à son étape. L'<b>IA</b> (⚙) peut lire et résumer les documents téléversés.</p>
            </div>
          )}
        </div>
        {/* L'import d'un PDF existant ne demande aucun modèle : le bouton est
            visible depuis les deux sous-onglets, pas seulement le Lexique. */}
        {sub === 'modeles' && (
          <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
            <button onClick={() => setUploading(true)} style={btn()} title="Importer un fichier existant (brochure, plaquette…) sans passer par un modèle">📎 Importer un PDF</button>
            <button onClick={() => setEditing({ name: '', typeId: null, body: '<h1>Titre</h1>\n<p>Bonjour {{nom_prospect}},</p>\n', variables: [] })} style={primary}>+ Nouveau modèle</button>
          </div>
        )}
        {sub === 'lexique' && (
          <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
            <button onClick={() => setShowSettings(true)} style={btn()} title="Configurer l'interprétation IA">⚙ IA {settings.aiConfigured ? '✓' : '—'}</button>
            <button onClick={() => setUploading(true)} style={primary}>📎 Importer un PDF</button>
          </div>
        )}
      </div>

      <div style={{ display: 'inline-flex', gap: 4, background: '#F1ECE4', borderRadius: 999, padding: 4, marginBottom: 20 }}>
        {(['lexique', 'modeles'] as const).map((v) => (
          <button key={v} onClick={() => setSub(v)} style={{ border: 'none', cursor: 'pointer', fontFamily: FONT, fontSize: '13px', fontWeight: 600, borderRadius: 999, padding: '7px 16px', background: sub === v ? '#fff' : 'transparent', color: sub === v ? '#232220' : '#8A847C', boxShadow: sub === v ? '0 1px 2px rgba(0,0,0,.08)' : 'none' }}>
            {v === 'lexique' ? 'Lexique' : 'Modèles'}
          </button>
        ))}
      </div>

      {sub === 'modeles' && (
        <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, overflow: 'hidden', boxShadow: '0 1px 2px rgba(28,59,46,.04),0 6px 22px rgba(28,59,46,.04)' }}>
          {templates.length === 0 && <div style={{ padding: '28px 22px', textAlign: 'center', color: '#B8B2A8', fontSize: '13.5px' }}>Aucun modèle. Cliquez sur « Nouveau modèle » pour en créer un.</div>}
          {templates.map((t, i) => (
            <div key={t.id} style={{ display: 'flex', alignItems: 'center', gap: 14, padding: '13px 18px', borderTop: i ? '1px solid rgba(35,34,32,.06)' : 'none' }}>
              <div style={{ flex: 1, minWidth: 0 }}>
                <div style={{ fontSize: '14.5px', fontWeight: 600 }}>{t.name || '(sans nom)'}</div>
                <div style={{ fontSize: '12px', color: '#8A847C', marginTop: 2 }}>{typeLabel(t.typeId)} · {t.variables.length} variable{t.variables.length > 1 ? 's' : ''}</div>
              </div>
              <div style={{ display: 'flex', gap: 6 }}>
                <button onClick={() => setGenerating(t)} style={{ ...btn(), color: ACCENT, borderColor: 'rgba(141,29,44,.3)' }}>Générer</button>
                <button onClick={() => setEditing({ ...t })} style={btn()}>Éditer</button>
                <button onClick={async () => { if (window.confirm(`Supprimer le modèle « ${t.name} » ?`)) { await deleteTemplate(t.id); loadTemplates() } }} title="Supprimer" style={{ ...btn(), color: ACCENT }}>✕</button>
              </div>
            </div>
          ))}
        </div>
      )}

      {sub === 'lexique' && (
        <>
          <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap', marginBottom: 14 }}>
            <select value={filter.typeId ?? ''} onChange={(e) => setFilter((f) => ({ ...f, typeId: e.target.value ? parseInt(e.target.value, 10) : null }))} style={{ ...input, width: 'auto', appearance: 'auto' }}>
              <option value="">Tous les types</option>
              {types.map((t) => <option key={t.id} value={t.id}>{t.label}</option>)}
            </select>
            <select value={filter.status} onChange={(e) => setFilter((f) => ({ ...f, status: e.target.value }))} style={{ ...input, width: 'auto', appearance: 'auto' }}>
              <option value="">Tous les statuts</option>
              {STATUSES.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
            </select>
            <input value={filter.prospect} onChange={(e) => setFilter((f) => ({ ...f, prospect: e.target.value }))} placeholder="Filtrer par prospect (nom exact)" style={{ ...input, width: 'auto', minWidth: 220, flex: 1 }} />
          </div>
          <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, overflow: 'hidden', boxShadow: '0 1px 2px rgba(28,59,46,.04),0 6px 22px rgba(28,59,46,.04)' }}>
            {docs.length === 0 && <div style={{ padding: '28px 22px', textAlign: 'center', color: '#B8B2A8', fontSize: '13.5px' }}>Aucun document. Générez-en un depuis un modèle (onglet « Modèles »).</div>}
            {docs.map((d, i) => (
              <div key={d.id} style={{ display: 'flex', alignItems: 'center', gap: 14, padding: '13px 18px', borderTop: i ? '1px solid rgba(35,34,32,.06)' : 'none' }}>
                <div style={{ flex: 1, minWidth: 0 }}>
                  <div style={{ fontSize: '14.5px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{d.name}</div>
                  <div style={{ fontSize: '12px', color: '#8A847C', marginTop: 2 }}>{[d.typeLabel, d.prospect, d.stageLabel].filter(Boolean).join(' · ') || '—'}</div>
                </div>
                {d.sourceKind === 'televerse' && <span style={{ ...statusStyle('x'), background: '#EEF3FA', color: '#3A5A8A' }}>Fichier</span>}
                {d.analyzed && <span style={{ ...statusStyle('x'), background: '#E7F2EA', color: '#1A6629' }}>IA ✓</span>}
                <span style={statusStyle(d.status)}>{statusLabel(d.status)}</span>
                <div style={{ display: 'flex', gap: 6 }}>
                  <button onClick={async () => { const full = await getDocument(d.id); if (full) setViewing(full) }} style={btn()}>Voir</button>
                  <button onClick={async () => { if (window.confirm(`Supprimer « ${d.name} » ?`)) { await deleteDocument(d.id); loadDocs() } }} title="Supprimer" style={{ ...btn(), color: ACCENT }}>✕</button>
                </div>
              </div>
            ))}
          </div>
        </>
      )}

      {editing && (
        <TemplateEditor
          value={editing} types={types} stages={stages} layout={withDocBreaks(settings.docLayout, settings.docBreakChapters, settings.docBreakSubchapters)}
          onClose={() => setEditing(null)}
          onSaved={() => { setEditing(null); loadTemplates() }}
        />
      )}
      {generating && (
        <Generate
          template={generating} types={types} candidates={candidates} stages={stages} user={user} layout={withDocBreaks(settings.docLayout, settings.docBreakChapters, settings.docBreakSubchapters)}
          onClose={() => setGenerating(null)}
          onDone={() => { setGenerating(null); setSub('lexique'); loadDocs() }}
        />
      )}
      {viewing && (
        <DocViewer
          doc={viewing} aiConfigured={settings.aiConfigured}
          onClose={() => setViewing(null)}
          onOpenSettings={() => setShowSettings(true)}
          onStatus={async (st) => { await setDocumentStatus(viewing.id, st); setViewing({ ...viewing, status: st }); loadDocs() }}
          onAnalyzed={(ai) => { setViewing({ ...viewing, ai }); loadDocs() }}
        />
      )}
      {uploading && (
        <UploadModal types={types} candidates={candidates} stages={stages}
          onClose={() => setUploading(false)}
          onDone={() => { setUploading(false); setSub('lexique'); loadDocs() }} />
      )}
      {showSettings && (
        <SettingsModal value={settings} onClose={() => setShowSettings(false)} onSaved={(s) => { setSettings(s); setShowSettings(false) }} />
      )}
    </div>
  )
}

// ---------- Upload a document file into the Lexique ----------
function UploadModal({ types, candidates, stages, onClose, onDone }: { types: DocType[]; candidates: ProspectLite[]; stages: { name: string }[]; onClose: () => void; onDone: () => void }) {
  const [file, setFile] = useState<File | null>(null)
  const [name, setName] = useState('')
  const [typeId, setTypeId] = useState<number | null>(null)
  const [prospect, setProspect] = useState('')
  const [stageName, setStageName] = useState('')
  const [busy, setBusy] = useState(false)

  const submit = async () => {
    if (!file || busy) return
    setBusy(true)
    const id = await uploadDocument(file, { name: name || file.name, typeId, prospect: prospect || undefined, stageLabel: stageName || undefined })
    setBusy(false)
    if (id != null) onDone(); else window.alert('Échec du téléversement (type accepté : PDF, image, txt · 25 Mo max).')
  }
  return (
    <Modal onClose={onClose} width={560}>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 16 }}>
        <div style={{ fontSize: '19px', fontWeight: 600 }}>Téléverser un document</div>
        <button onClick={onClose} aria-label="Fermer" style={{ ...btn(), fontSize: '16px' }}>✕</button>
      </div>
      <div style={{ display: 'grid', gap: 12 }}>
        <div><label style={label}>Fichier (PDF, image ou .txt — 25 Mo max)</label>
          <input type="file" accept=".pdf,image/*,.txt" onChange={(e) => { const f = e.target.files?.[0] ?? null; setFile(f); if (f && !name) setName(f.name) }} style={{ fontSize: '13px' }} />
          <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 6, lineHeight: 1.5 }}>
            Une brochure ou une plaquette s'importe telle quelle — aucun modèle à créer.
            Laissez le <b>prospect vide</b> pour en faire un <b>document générique</b>, seul type proposé
            comme pièce jointe des priorités et des relances.
          </div></div>
        <Field label="Nom du document"><input style={input} value={name} onChange={(e) => setName(e.target.value)} placeholder="ex. Bail — Nivelles" /></Field>
        <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 12 }}>
          <Field label="Type (Lexique)">
            <select style={{ ...input, appearance: 'auto' }} value={typeId ?? ''} onChange={(e) => setTypeId(e.target.value ? parseInt(e.target.value, 10) : null)}>
              <option value="">— Aucun —</option>
              {types.map((t) => <option key={t.id} value={t.id}>{t.label}</option>)}
            </select>
          </Field>
          <Field label="Prospect">
            <select style={{ ...input, appearance: 'auto' }} value={prospect} onChange={(e) => setProspect(e.target.value)}>
              <option value="">— Aucun (document générique) —</option>
              {candidates.map((c, i) => <option key={i} value={c.name}>{c.name}</option>)}
            </select>
          </Field>
        </div>
        <Field label="Étape (facultatif)">
          <select style={{ ...input, appearance: 'auto' }} value={stageName} onChange={(e) => setStageName(e.target.value)}>
            <option value="">—</option>
            {stages.map((s, i) => <option key={i} value={s.name}>{s.name}</option>)}
          </select>
        </Field>
      </div>
      <div style={{ display: 'flex', gap: 10, marginTop: 20 }}>
        <button onClick={submit} disabled={!file || busy} style={{ ...primary, flex: 1, padding: 13, opacity: (!file || busy) ? 0.6 : 1 }}>{busy ? 'Téléversement…' : 'Téléverser dans le Lexique'}</button>
        <button onClick={onClose} style={{ ...btn(), padding: '13px 22px', borderRadius: 999 }}>Annuler</button>
      </div>
    </Modal>
  )
}

// ---------- AI settings (Anthropic key + model) ----------
function SettingsModal({ value, onClose, onSaved }: { value: AiSettings; onClose: () => void; onSaved: (s: AiSettings) => void }) {
  const [key, setKey] = useState('')
  const [model, setModel] = useState(value.aiModel || 'claude-opus-5')
  const [busy, setBusy] = useState(false)
  const save = async () => {
    if (busy) return
    setBusy(true)
    const s = await saveSettings({ anthropicApiKey: key.trim() || undefined, aiModel: model })
    setBusy(false)
    if (s) onSaved(s); else window.alert('Échec de l’enregistrement.')
  }
  return (
    <Modal onClose={onClose} width={520}>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 14 }}>
        <div style={{ fontSize: '19px', fontWeight: 600 }}>Interprétation IA — configuration</div>
        <button onClick={onClose} aria-label="Fermer" style={{ ...btn(), fontSize: '16px' }}>✕</button>
      </div>
      <p style={{ fontSize: '13px', color: '#8A847C', lineHeight: 1.55, margin: '0 0 14px' }}>
        L’interprétation des documents utilise l’API Claude (Anthropic). Collez votre clé API pour l’activer — elle est stockée côté serveur et n’est jamais réaffichée. État actuel : <b style={{ color: value.aiConfigured ? '#1A6629' : ACCENT }}>{value.aiConfigured ? 'configurée ✓' : 'non configurée'}</b>.
      </p>
      <div style={{ display: 'grid', gap: 12 }}>
        <Field label="Clé API Anthropic (sk-ant-…)"><input style={input} type="password" value={key} onChange={(e) => setKey(e.target.value)} placeholder={value.aiConfigured ? '•••••••• (laisser vide pour conserver)' : 'sk-ant-...'} autoComplete="off" /></Field>
        <Field label="Modèle">
          <select style={{ ...input, appearance: 'auto' }} value={model} onChange={(e) => setModel(e.target.value)}>
            <option value="claude-opus-5">Claude Opus 5 (le plus capable)</option>
            <option value="claude-sonnet-5">Claude Sonnet 5 (équilibré, moins cher)</option>
            <option value="claude-haiku-4-5">Claude Haiku 4.5 (rapide, économique)</option>
          </select>
        </Field>
      </div>
      <div style={{ display: 'flex', gap: 10, marginTop: 20 }}>
        <button onClick={save} disabled={busy} style={{ ...primary, flex: 1, padding: 13, opacity: busy ? 0.7 : 1 }}>{busy ? 'Enregistrement…' : 'Enregistrer'}</button>
        <button onClick={onClose} style={{ ...btn(), padding: '13px 22px', borderRadius: 999 }}>Fermer</button>
      </div>
    </Modal>
  )
}

// ---------- Template editor (name + type + body + variables) ----------
function TemplateEditor({ value, types, stages, layout, onClose, onSaved }: { value: Partial<DocTemplate>; types: DocType[]; stages: { name: string }[]; layout?: string; onClose: () => void; onSaved: () => void }) {
  const [t, setT] = useState<Partial<DocTemplate>>({ variables: [], ...value })
  const [busy, setBusy] = useState(false)
  const [showInfo, setShowInfo] = useState(false)
  const [showGuide, setShowGuide] = useState(!value.id)   // guide ouvert d'office pour un nouveau modèle
  const [showDetect, setShowDetect] = useState(false)
  const [hlVars, setHlVars] = useState(true)              // surligner les variables dans l'aperçu (vérification)
  const [typeList, setTypeList] = useState<DocType[]>(types)
  const createType = async () => {
    const label = window.prompt('Nom du nouveau type de document (ex. Contrats, Attestations, Courriers)…')?.trim()
    if (!label) return
    const key = label.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '') || ('type_' + Date.now())
    const id = await addDocType(key, label)
    setTypeList(await listDocTypes())
    if (id) set({ typeId: id })
  }
  const bodyRef = useRef<HTMLTextAreaElement>(null)
  const set = (patch: Partial<DocTemplate>) => setT((x) => ({ ...x, ...patch }))
  const vars = t.variables ?? []
  const setVars = (v: TemplateVar[]) => set({ variables: v })

  /** Insertion assistée : ajoute {{clé}} au curseur + la variable (avec sa source) si absente. */
  const insertVar = (item: { value: string; label: string; key?: string }) => {
    const key = item.key || 'variable'
    const token = `{{${key}}}`
    const body = t.body ?? ''
    const ta = bodyRef.current
    const s = ta?.selectionStart ?? body.length
    const e = ta?.selectionEnd ?? body.length
    set({ body: body.slice(0, s) + token + body.slice(e) })
    if (!vars.some((v) => v.key === key)) setVars([...vars, { key, label: item.label.replace(/^[^—]*—\s*/, ''), source: item.value, required: false }])
    setTimeout(() => { if (ta) { ta.focus(); const pos = s + token.length; ta.setSelectionRange(pos, pos) } }, 0)
  }
  // Aperçu : valeur par défaut de la variable si encodée, sinon (surlignage) son libellé.
  const previewValues = Object.fromEntries(vars.filter((v) => v.key).map((v) => [v.key, (v.defaultValue ?? '').trim()])) as Record<string, string>
  // Surlignage coché : chaque variable en gras (valeur par défaut ou libellé — sans guillemets).
  // Décoché : rendu FIDÈLE au document final (variable sans valeur = vide).
  const previewInner = hlVars
    ? (t.body ?? '').replace(new RegExp(PLACEHOLDER_RE.source, 'g'), (_m: string, k1: string, k2: string) => {
        const k = k1 ?? k2
        const v = vars.find((x) => x.key === k)
        const shown = (v?.defaultValue ?? '').trim() || v?.label || k
        return `<b style="color:#8D1D2C;background:#F9EEF0;padding:0 3px;border-radius:3px">${escapeHtml(shown)}</b>`
      })
    : mergeDocStrict(expandDocCharts(t.body ?? '', previewValues), previewValues)
  const previewHtml = applyLayout(layout, previewInner)   // contenu habillé de la mise en page

  const detect = () => {
    const have = new Set(vars.map((v) => v.key))
    const found = keysInBody(t.body ?? '')
    const add = found.filter((k) => !have.has(k)).map((k) => ({ key: k, label: k, source: 'manual', required: false }))
    if (add.length) setVars([...vars, ...add])
    else if (found.length) window.alert('Toutes les variables du corps sont déjà listées.')
    else window.alert('Aucune variable trouvée dans le corps. Placez-les entre accolades, par ex. {nom} ou {{nom}}.')
  }
  const save = async () => {
    if (busy) return
    if (!(t.name ?? '').trim()) { window.alert('Donnez un nom au modèle.'); return }
    setBusy(true)
    await saveTemplate(t.id ?? null, { name: t.name, typeId: t.typeId ?? null, body: t.body ?? '', stageLabel: t.stageLabel ?? '', variables: vars })
    setBusy(false)
    onSaved()
  }

  return (
    <Modal onClose={onClose} width="min(1600px, 80vw)">
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 14 }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 9 }}>
          <div style={{ fontSize: '19px', fontWeight: 600 }}>{t.id ? 'Éditer le modèle' : 'Nouveau modèle'}</div>
          <button onClick={() => setShowGuide((v) => !v)} title="À quoi sert chaque champ ?" aria-label="Aide"
            style={{ width: 20, height: 20, flex: '0 0 auto', borderRadius: '50%', border: '1px solid ' + (showGuide ? ACCENT : 'rgba(35,34,32,.28)'), background: showGuide ? ACCENT : '#fff', color: showGuide ? '#fff' : '#8A847C', cursor: 'pointer', fontSize: '12px', fontWeight: 700, fontStyle: 'italic', fontFamily: 'Georgia,serif', lineHeight: 1, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', padding: 0 }}>i</button>
        </div>
        <button onClick={onClose} aria-label="Fermer" style={{ ...btn(), fontSize: '16px' }}>✕</button>
      </div>
      {showGuide && (
        <div style={{ background: '#F6F2FA', border: '1px solid rgba(90,60,120,.16)', borderRadius: 12, padding: '14px 16px', marginBottom: 16, fontSize: '12.5px', lineHeight: 1.6, color: '#4A4458' }}>
          <div style={{ fontWeight: 700, color: '#3E2E5C', marginBottom: 6 }}>À quoi sert un modèle — et pourquoi relier quoi ?</div>
          <p style={{ margin: '0 0 8px' }}>Un <b>modèle</b> est un document type (contrat, attestation, courrier…) que le CRM <b>personnalise automatiquement</b> pour chaque candidat. On le prépare une fois, on le réutilise à l'infini.</p>
          <ul style={{ margin: '0 0 8px', paddingLeft: 18 }}>
            <li style={{ marginBottom: 4 }}><b>Nom</b> — juste pour vous y retrouver dans la liste.</li>
            <li style={{ marginBottom: 4 }}><b>Type (Lexique)</b> — le <b>classeur</b> où seront rangés les documents générés (ex. « Contrats »). Sert à les filtrer et les retrouver. <i>« ＋ Créer un type… »</i> pour en ajouter un.</li>
            <li style={{ marginBottom: 4 }}><b>Étape rattachée</b> — si vous liez le modèle à une <b>étape du parcours</b>, un bouton <b>« Générer »</b> apparaît directement sur la fiche du candidat <b>à cette étape</b> (génération 1-clic au bon moment). Sinon, génération manuelle depuis l'onglet Documents.</li>
            <li style={{ marginBottom: 4 }}><b>Corps</b> — le <b>texte</b> du document, avec des <b>variables</b> entre accolades, ex. <code style={{ background: '#EFE9F6', borderRadius: 4, padding: '1px 5px' }}>{'{nom_prospect}'}</code>. Pas besoin de gérer le style ici : la <b>mise en page</b> (logo, polices, en-tête/pied) est commune à tous les documents et se règle dans <b>Paramètres → Mise en page</b> ; l'aperçu de droite montre déjà votre texte habillé.</li>
            <li><b>Variables</b> — les « trous » remplis <b>automatiquement</b> (nom, zone, date…) ou <b>à la main</b> à la génération. Détail via le petit <i>i</i> plus bas.</li>
          </ul>
          <p style={{ margin: 0 }}><b>En résumé :</b> on relie un modèle à un <b>Type</b> pour le <b>classer</b>, et à une <b>Étape</b> pour le <b>générer au bon moment</b> — le reste (les valeurs) est rempli tout seul.</p>
        </div>
      )}
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(360px, 1fr))', gap: 20, alignItems: 'start' }}>
      <div style={{ minWidth: 0 }}>
      <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 12, marginBottom: 14 }}>
        <div><label style={label}>Nom du modèle</label><input style={input} value={t.name ?? ''} onChange={(e) => set({ name: e.target.value })} placeholder="ex. Contrat de franchise" /></div>
        <div><label style={label}>Type (Lexique)</label>
          <select style={{ ...input, appearance: 'auto' }} value={t.typeId ?? ''} onChange={(e) => { if (e.target.value === '__new') void createType(); else set({ typeId: e.target.value ? parseInt(e.target.value, 10) : null }) }}>
            <option value="">— Aucun —</option>
            {typeList.map((x) => <option key={x.id} value={x.id}>{x.label}</option>)}
            <option value="__new">＋ Créer un type…</option>
          </select>
        </div>
      </div>
      <div style={{ marginBottom: 14 }}>
        <label style={label}>Étape rattachée (génération 1-clic depuis la fiche candidat)</label>
        <select style={{ ...input, appearance: 'auto' }} value={t.stageLabel ?? ''} onChange={(e) => set({ stageLabel: e.target.value })}>
          <option value="">— Aucune (génération manuelle) —</option>
          {stages.map((s, i) => <option key={i} value={s.name}>{s.name}</option>)}
        </select>
      </div>
      <div style={{ marginBottom: 10 }}>
        <label style={label}>Corps du document (HTML, variables entre <code style={{ background: '#F4EFE8', borderRadius: 4, padding: '1px 5px' }}>{'{ }'}</code> ou <code style={{ background: '#F4EFE8', borderRadius: 4, padding: '1px 5px' }}>{'{{ }}'}</code>)</label>
        <textarea ref={bodyRef} value={t.body ?? ''} onChange={(e) => set({ body: e.target.value })} spellCheck={false}
          style={{ ...input, minHeight: 160, fontFamily: 'ui-monospace,SFMono-Regular,Menlo,monospace', fontSize: '12.5px', lineHeight: 1.5, resize: 'vertical' }} />
      </div>
      {/* Insertion assistée */}
      <div style={{ marginBottom: 14 }}>
        <div style={{ fontSize: '11px', color: '#8A847C', marginBottom: 6 }}>Insérer une variable (clic → ajoutée au curseur et à la liste) :</div>
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6 }}>
          {PALETTE.map((it) => (
            <button key={it.value} type="button" title={it.label} onClick={() => insertVar(it)}
              style={{ fontSize: '11px', background: '#F4EFE8', color: '#6b4420', border: '1px solid rgba(107,68,32,.15)', borderRadius: 6, padding: '3px 9px', cursor: 'pointer', fontFamily: FONT }}>
              {it.label.replace(/^[^—]*—\s*/, '')}
            </button>
          ))}
        </div>
      </div>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 8 }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 7 }}>
          <label style={{ ...label, marginBottom: 0 }}>Variables de fusion</label>
          <button onClick={() => setShowInfo((v) => !v)} aria-label="Comment fonctionnent les variables ?" title="Comment ça fonctionne ?"
            style={{ width: 18, height: 18, flex: '0 0 auto', borderRadius: '50%', border: '1px solid ' + (showInfo ? ACCENT : 'rgba(35,34,32,.28)'), background: showInfo ? ACCENT : '#fff', color: showInfo ? '#fff' : '#8A847C', cursor: 'pointer', fontSize: '11px', fontWeight: 700, fontStyle: 'italic', fontFamily: 'Georgia,serif', lineHeight: 1, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', padding: 0 }}>i</button>
        </div>
        <div style={{ display: 'flex', gap: 6, alignItems: 'center' }}>
          <button onClick={() => setShowDetect((v) => !v)} aria-label="À quoi sert « Détecter » ?" title="À quoi sert « Détecter dans le corps » ?"
            style={{ width: 18, height: 18, flex: '0 0 auto', borderRadius: '50%', border: '1px solid ' + (showDetect ? ACCENT : 'rgba(35,34,32,.28)'), background: showDetect ? ACCENT : '#fff', color: showDetect ? '#fff' : '#8A847C', cursor: 'pointer', fontSize: '11px', fontWeight: 700, fontStyle: 'italic', fontFamily: 'Georgia,serif', lineHeight: 1, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', padding: 0 }}>i</button>
          <button onClick={detect} title="Scanne le corps et liste automatiquement les variables trouvées" style={btn()}>Détecter dans le corps</button>
          <button onClick={() => setVars([...vars, { key: '', label: '', source: 'manual', required: false }])} title="Ajouter une variable à la main" style={btn()}>+ Variable</button>
        </div>
      </div>
      {showDetect && (
        <div style={{ background: '#F9F8F5', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '12px 15px', marginBottom: 14, fontSize: '12.5px', lineHeight: 1.6, color: '#5C5950' }}>
          <div style={{ fontWeight: 600, color: '#232220', marginBottom: 5 }}>« Détecter dans le corps » — comment ça marche</div>
          <p style={{ margin: '0 0 6px' }}>Le bouton <b>lit le corps du document</b>, repère toutes les variables entre accolades — <code style={{ background: '#F1ECE4', borderRadius: 4, padding: '1px 5px' }}>{'{clé}'}</code> ou <code style={{ background: '#F1ECE4', borderRadius: 4, padding: '1px 5px' }}>{'{{clé}}'}</code> — et <b>ajoute à la liste celles qui n'y sont pas encore</b> (source « saisie manuelle » par défaut).</p>
          <p style={{ margin: 0 }}>Le réflexe : tapez d'abord votre texte avec ses <code style={{ background: '#F1ECE4', borderRadius: 4, padding: '1px 5px' }}>{'{variables}'}</code>, puis cliquez <b>Détecter</b> → tout se liste d'un coup ; il ne reste qu'à choisir la <b>source</b> de chacune. Les variables déjà listées ne sont pas dupliquées.</p>
        </div>
      )}
      {showInfo && (
        <div style={{ background: '#F9F8F5', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '14px 16px', marginBottom: 14, fontSize: '12.5px', lineHeight: 1.6, color: '#5C5950' }}>
          <div style={{ fontWeight: 600, color: '#232220', marginBottom: 6 }}>Comment fonctionnent les variables ?</div>
          <p style={{ margin: '0 0 8px' }}>Une variable est un « trou » dans le document que le CRM remplit automatiquement pour chaque prospect. Trois étapes :</p>
          <ol style={{ margin: '0 0 10px', paddingLeft: 18 }}>
            <li style={{ marginBottom: 3 }}>Dans le <b>corps</b>, écrivez la variable entre accolades, ex. <code style={{ background: '#F1ECE4', borderRadius: 4, padding: '1px 5px' }}>{'{nom_prospect}'}</code>.</li>
            <li style={{ marginBottom: 3 }}>Cliquez <b>« Détecter dans le corps »</b> : chaque variable trouvée s'ajoute à la liste ci-dessous.</li>
            <li>Choisissez la <b>source</b> de chaque variable (colonne du milieu) — d'où vient la valeur.</li>
          </ol>
          <div style={{ fontWeight: 600, color: '#232220', margin: '0 0 4px' }}>Les sources possibles</div>
          <ul style={{ margin: '0 0 10px', paddingLeft: 18 }}>
            <li><b>Saisie manuelle</b> — vous tapez la valeur au moment de générer le document.</li>
            <li><b>Prospect — nom / emplacement / étape</b> — repris automatiquement de la fiche du prospect.</li>
            <li><b>Date du jour</b> — la date de génération.</li>
            <li><b>Consultant connecté</b> — votre nom.</li>
          </ul>
          <p style={{ margin: '0 0 8px' }}>À la génération, chaque <code style={{ background: '#F1ECE4', borderRadius: 4, padding: '1px 5px' }}>{'{clé}'}</code> du corps est remplacé par sa valeur. La <b>clé</b> doit être identique dans le corps et dans la liste. Les accolades simples <code style={{ background: '#F1ECE4', borderRadius: 4, padding: '1px 5px' }}>{'{ }'}</code> et doubles <code style={{ background: '#F1ECE4', borderRadius: 4, padding: '1px 5px' }}>{'{{ }}'}</code> fonctionnent toutes les deux.</p>
          <p style={{ margin: 0 }}>La case <b>« obligatoire »</b> rend la variable indispensable : la génération est <b>bloquée</b> tant qu'elle n'est pas remplie (utile pour ne jamais oublier le nom, la date…).</p>
        </div>
      )}
      <div style={{ display: 'flex', flexDirection: 'column', gap: 8, marginBottom: 20 }}>
        {vars.length === 0 && <div style={{ fontSize: '12.5px', color: '#B8B2A8' }}>Aucune variable. « Détecter » scanne le corps, ou ajoutez-en manuellement.</div>}
        {vars.map((v, i) => (
          <div key={i} style={{ display: 'grid', gridTemplateColumns: '1fr 1fr 1.2fr auto auto', gap: 8, alignItems: 'center' }}>
            <input value={v.key} onChange={(e) => setVars(vars.map((x, j) => j === i ? { ...x, key: e.target.value } : x))} placeholder="clé (ex. nom_prospect)" style={{ ...input, padding: '8px 10px', fontSize: '12.5px' }} />
            <input value={v.label} onChange={(e) => setVars(vars.map((x, j) => j === i ? { ...x, label: e.target.value } : x))} placeholder="libellé" style={{ ...input, padding: '8px 10px', fontSize: '12.5px' }} />
            <select value={v.source} onChange={(e) => setVars(vars.map((x, j) => j === i ? { ...x, source: e.target.value } : x))} style={{ ...input, padding: '8px 10px', fontSize: '12.5px', appearance: 'auto' }}>
              {SOURCES.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
            </select>
            <label style={{ display: 'inline-flex', alignItems: 'center', gap: 5, fontSize: '11.5px', color: '#5C5950' }} title="Obligatoire : bloque la génération tant que la variable n'est pas remplie">
              <input type="checkbox" checked={v.required} onChange={(e) => setVars(vars.map((x, j) => j === i ? { ...x, required: e.target.checked } : x))} /> obligatoire
            </label>
            <button onClick={() => setVars(vars.filter((_, j) => j !== i))} title="Retirer" style={{ ...btn(), color: ACCENT }}>✕</button>
          </div>
        ))}
      </div>
      <TemplateAnnexes templateId={value.id} initial={value.annexes} />
      </div>{/* fin colonne gauche */}
      <div className="crm-doc-preview" style={{ minWidth: 0, position: 'sticky', top: 0 }}>
        <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 8, marginBottom: 6 }}>
          <label style={{ ...label, marginBottom: 0 }}>Aperçu en direct</label>
          <label style={{ display: 'inline-flex', alignItems: 'center', gap: 6, fontSize: '11.5px', color: '#5C5950', cursor: 'pointer' }} title="Affiche les variables en gras/surligné pour vérifier qu'elles sont bien placées">
            <input type="checkbox" checked={hlVars} onChange={(e) => setHlVars(e.target.checked)} /> Surligner les variables
          </label>
        </div>
        <iframe title="aperçu-modèle" srcDoc={previewHtml || '<p style="color:#B8B2A8;font-family:sans-serif">Le rendu du document s\'affiche ici…</p>'} sandbox="" style={{ width: '100%', height: 'min(72vh, 640px)', border: '1px solid rgba(35,34,32,.14)', borderRadius: 10, background: '#fff' }} />
        <div style={{ fontSize: '11px', color: '#B8B2A8', marginTop: 6 }}>Surlignage coché : chaque variable montre sa valeur par défaut (ou son libellé). Décoché : rendu fidèle au document final.</div>
      </div>
      </div>{/* fin grille 2 colonnes */}
      <div style={{ display: 'flex', gap: 10, marginTop: 18 }}>
        <button onClick={save} disabled={busy} style={{ ...primary, flex: 1, padding: 13, opacity: busy ? 0.7 : 1 }}>{busy ? 'Enregistrement…' : 'Enregistrer le modèle'}</button>
        <button onClick={onClose} style={{ ...btn(), padding: '13px 22px', borderRadius: 999 }}>Annuler</button>
      </div>
    </Modal>
  )
}

// ---------- Annexes attachées à un modèle (ex. annexes d'un DIP) ----------
function TemplateAnnexes({ templateId, initial }: { templateId?: number; initial?: TemplateFile[] }) {
  const [files, setFiles] = useState<TemplateFile[]>(initial ?? [])
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState<string | null>(null)
  const inputRef = useRef<HTMLInputElement>(null)

  const onPick = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const f = e.target.files?.[0]
    if (!f || !templateId) return
    setBusy(true); setErr(null)
    const r = await uploadTemplateFile(templateId, f)
    setBusy(false)
    if (inputRef.current) inputRef.current.value = ''
    if (r.id == null) { setErr(r.error ?? 'Échec du téléversement.'); return }
    setFiles(await listTemplateFiles(templateId))
  }
  const del = async (id: number) => {
    if (!window.confirm('Retirer cette annexe du modèle ?')) return
    if (await deleteTemplateFile(id)) setFiles((xs) => xs.filter((x) => x.id !== id))
  }

  return (
    <div style={{ marginTop: 16, background: '#F9F6F1', border: '1px solid rgba(35,34,32,.1)', borderRadius: 12, padding: '13px 15px' }}>
      <div style={{ fontSize: '12.5px', fontWeight: 700, color: '#232220', marginBottom: 3 }}>📎 Annexes du document</div>
      <div style={{ fontSize: '11.5px', color: '#8A847C', marginBottom: 10 }}>Fichiers joints automatiquement au document (ex. les annexes d'un DIP) — envoyés avec lui, en pièces jointes séparées, dans l'e-mail d'étape.</div>
      {!templateId ? (
        <div style={{ fontSize: '12.5px', color: '#9A6B1F', background: '#FBF3E6', border: '1px solid rgba(180,120,30,.25)', borderRadius: 8, padding: '9px 11px' }}>Enregistrez d'abord le modèle (bouton ci-dessous) pour pouvoir lui attacher des annexes.</div>
      ) : (
        <>
          {files.length === 0 && <div style={{ fontSize: '12.5px', color: '#B8B2A8', marginBottom: 8 }}>Aucune annexe pour l'instant.</div>}
          {files.length > 0 && (
            <div style={{ display: 'flex', flexDirection: 'column', gap: 6, marginBottom: 10 }}>
              {files.map((f) => (
                <div key={f.id} style={{ display: 'flex', alignItems: 'center', gap: 8, background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 8, padding: '7px 10px' }}>
                  <span style={{ fontSize: '14px' }}>📄</span>
                  <a href={f.fileUrl} target="_blank" rel="noreferrer" style={{ flex: 1, minWidth: 0, fontSize: '12.5px', color: '#232220', textDecoration: 'none', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{f.name}</a>
                  <button onClick={() => del(f.id)} title="Retirer" style={{ ...btn(), color: ACCENT, padding: '3px 8px' }}>✕</button>
                </div>
              ))}
            </div>
          )}
          <input ref={inputRef} type="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.docx" onChange={onPick} style={{ display: 'none' }} />
          <button onClick={() => inputRef.current?.click()} disabled={busy} style={{ ...btn(), opacity: busy ? 0.6 : 1 }}>{busy ? 'Téléversement…' : '＋ Ajouter une annexe'}</button>
          {err && <div style={{ fontSize: '12px', color: ACCENT, marginTop: 8 }}>{err}</div>}
        </>
      )}
    </div>
  )
}

// ---------- Generation (individual publipostage) ----------
// Aperçu A4 mis à l'échelle pour tenir dans la fenêtre (fit-to-window).
// « Ajuster largeur » = pleine largeur + défilement vertical ; « Page entière » = tout visible.
export function FitPreview({ html, simple }: { html: string; simple?: boolean }) {
  const boxRef = useRef<HTMLDivElement>(null)
  const frameRef = useRef<HTMLIFrameElement>(null)
  const [box, setBox] = useState({ w: 0, h: 0 })
  const [contentH, setContentH] = useState(1123)   // hauteur du contenu (px logiques @ largeur A4)
  const [mode, setMode] = useState<'width' | 'page'>('width')
  const A4W = 794                                   // 210 mm @ 96 dpi
  const A4H = 1123                                  // 297 mm @ 96 dpi

  useEffect(() => {
    const el = boxRef.current
    if (!el || typeof ResizeObserver === 'undefined') return
    const ro = new ResizeObserver(() => setBox({ w: el.clientWidth, h: el.clientHeight }))
    ro.observe(el)
    return () => ro.disconnect()
  }, [])

  const measure = () => {
    try {
      const d = frameRef.current?.contentDocument
      if (d) setContentH(Math.max(d.documentElement?.scrollHeight || 0, d.body?.scrollHeight || 0, 200))
    } catch { /* cross-origin : on garde l'estimation */ }
  }
  useEffect(() => { measure() }, [html])

  const pad = 24
  const availW = Math.max(box.w - pad, 40)
  const availH = Math.max(box.h - pad, 40)
  // « Ajuster largeur » : pleine largeur, on défile. « Page entière » : UNE feuille A4 entière tient dans la fenêtre, on défile feuille par feuille.
  const scale = mode === 'width' ? availW / A4W : Math.min(availW / A4W, availH / A4H)
  const pageCount = Math.max(1, Math.ceil((contentH - 8) / A4H))   // nombre de feuilles A4

  const seg = (m: 'width' | 'page', txt: string) => (
    <button onClick={() => setMode(m)} style={{ border: '1px solid ' + (mode === m ? ACCENT : 'rgba(35,34,32,.2)'), background: mode === m ? ACCENT : '#fff', color: mode === m ? '#fff' : '#8A847C', borderRadius: 999, padding: '4px 11px', fontSize: '11.5px', fontWeight: 600, cursor: 'pointer' }}>{txt}</button>
  )

  return (
    <div style={{ display: 'flex', flexDirection: 'column', height: '100%', minHeight: 0 }}>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 6 }}>
        <label style={{ ...label, marginBottom: 0 }}>Aperçu {pageCount > 1 && <span style={{ color: '#B8B2A8', fontWeight: 500 }}>· {pageCount} pages A4</span>}</label>
        {!simple && <div style={{ display: 'inline-flex', gap: 5 }}>{seg('width', 'Ajuster largeur')}{seg('page', 'Page entière')}</div>}
      </div>
      <div ref={boxRef} style={{ flex: '1 1 auto', minHeight: 0, overflow: 'auto', background: '#EDE7DE', border: '1px solid rgba(35,34,32,.14)', borderRadius: 10, display: 'flex', justifyContent: 'center', alignItems: 'flex-start', padding: 12 }}>
        <div style={{ width: A4W * scale, height: contentH * scale, flex: '0 0 auto', position: 'relative' }}>
          <iframe ref={frameRef} title="aperçu" srcDoc={html} sandbox="allow-same-origin" onLoad={measure}
            style={{ width: A4W, height: contentH, border: 'none', background: '#fff', transform: `scale(${scale})`, transformOrigin: 'top left', boxShadow: '0 2px 18px rgba(34,34,34,.12)', display: 'block' }} />
          {/* Repères de saut de page A4 (tous les 297 mm) */}
          {Array.from({ length: pageCount - 1 }, (_, i) => (
            <div key={i} style={{ position: 'absolute', left: 0, right: 0, top: (i + 1) * A4H * scale, height: 0, borderTop: '1px dashed rgba(141,29,44,.6)', pointerEvents: 'none' }}>
              <span style={{ position: 'absolute', right: 0, top: -9, background: ACCENT, color: '#fff', fontSize: '9px', fontWeight: 700, padding: '1px 6px', borderRadius: '999px 0 0 999px', whiteSpace: 'nowrap' }}>page {i + 2}</span>
            </div>
          ))}
        </div>
      </div>
    </div>
  )
}

function Generate({ template, types, candidates, stages, user, layout, onClose, onDone }: {
  template: DocTemplate; types: DocType[]; candidates: ProspectLite[]; stages: { name: string }[]; user: string; layout?: string
  onClose: () => void; onDone: () => void
}) {
  const [candIdx, setCandIdx] = useState<number>(candidates.length ? 0 : -1)
  const cand = candIdx >= 0 ? candidates[candIdx] : null
  const [prospect, setProspect] = useState<string>(cand?.name ?? '')
  const [stageName, setStageName] = useState<string>(stages[cand?.stageIdx ?? 0]?.name ?? stages[0]?.name ?? '')
  const [values, setValues] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)
  // Variables effectives : les déclarées + les clés du registre système présentes dans le corps.
  const allVars = useMemo(() => effectiveVars(template.body, template.variables), [template])

  // Le nom de prospect est éditable dans ce formulaire → on le passe explicitement.
  const auto = (source: string): string | null =>
    autoValue(source, { name: prospect, zone: cand?.zone, email: cand?.email, portal: cand?.portal }, stageName, user)
  // (re)seed values whenever the prospect/stage context changes
  useEffect(() => {
    setValues((prev) => {
      const next: Record<string, string> = {}
      for (const v of allVars) {
        const a = auto(v.source)
        next[v.key] = a !== null ? a : (prev[v.key] ?? '')
      }
      return next
    })
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [candIdx, prospect, stageName, template])

  const missing = allVars.filter((v) => v.required && !(values[v.key] ?? '').trim()).map((v) => v.label || v.key)
  const html = useMemo(() => applyLayout(layout, sanitizeDocHtml(mergeDocStrict(expandDocCharts(template.body, values), values))), [template.body, values, layout])

  const generate = async () => {
    if (busy) return
    if (missing.length) { window.alert('Variables obligatoires manquantes : ' + missing.join(', ')); return }
    setBusy(true)
    const name = `${template.name}${prospect ? ' — ' + prospect : ''}`
    const id = await saveDocument({ templateId: template.id, typeId: template.typeId, name, prospect: prospect || null, stageLabel: stageName || null, status: 'genere', body: html })
    setBusy(false)
    if (id != null) onDone(); else window.alert('Échec de la génération.')
  }

  return (
    <Modal onClose={onClose} width="min(1500px, 80vw)" height="min(940px, 88vh)">
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 14, flex: '0 0 auto' }}>
        <div style={{ fontSize: '19px', fontWeight: 600 }}>Générer — {template.name}</div>
        <button onClick={onClose} aria-label="Fermer" style={{ ...btn(), fontSize: '16px' }}>✕</button>
      </div>
      <div className="crm-gen-grid">
        <div style={{ display: 'flex', flexDirection: 'column', minHeight: 0, overflowY: 'auto', paddingRight: 6 }}>
          <div style={{ display: 'grid', gap: 12, marginBottom: 14 }}>
            <div><label style={label}>Prospect (pré-remplit les variables)</label>
              <select style={{ ...input, appearance: 'auto' }} value={candIdx} onChange={(e) => { const i = parseInt(e.target.value, 10); setCandIdx(i); const c = i >= 0 ? candidates[i] : null; if (c) { setProspect(c.name); setStageName(stages[c.stageIdx]?.name ?? stageName) } }}>
                <option value={-1}>— Aucun / saisie libre —</option>
                {candidates.map((c, i) => <option key={i} value={i}>{c.name}</option>)}
              </select>
            </div>
            <div><label style={label}>Nom du prospect (enregistré)</label><input style={input} value={prospect} onChange={(e) => setProspect(e.target.value)} placeholder="ex. Popo Verheyden" /></div>
            <div><label style={label}>Étape</label>
              <select style={{ ...input, appearance: 'auto' }} value={stageName} onChange={(e) => setStageName(e.target.value)}>
                {stages.map((s, i) => <option key={i} value={s.name}>{s.name}</option>)}
              </select>
            </div>
          </div>
          <label style={label}>Variables</label>
          <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
            {allVars.length === 0 && <div style={{ fontSize: '12.5px', color: '#B8B2A8' }}>Ce modèle n'a pas de variable.</div>}
            {allVars.map((v) => {
              const isAuto = auto(v.source) !== null
              return (
                <div key={v.key}>
                  <label style={{ ...label, marginBottom: 4, display: 'flex', gap: 6, alignItems: 'center' }}>
                    {v.label || v.key}{v.required && <span style={{ color: ACCENT }}>*</span>}
                    <span style={{ fontSize: '10px', color: '#B8B2A8', fontWeight: 500 }}>({sourceLabel(v.source)})</span>
                  </label>
                  <input style={{ ...input, padding: '8px 10px', fontSize: '13px', background: isAuto ? '#F1ECE4' : '#F9F8F5' }}
                    value={values[v.key] ?? ''} onChange={(e) => setValues((x) => ({ ...x, [v.key]: e.target.value }))} placeholder={isAuto ? 'auto' : 'à saisir'} />
                </div>
              )
            })}
          </div>
        </div>
        <div className="crm-gen-preview" style={{ minWidth: 0, display: 'flex', flexDirection: 'column', minHeight: 0 }}>
          <div style={{ flex: '1 1 auto', minHeight: 0 }}><FitPreview html={html} /></div>
          {missing.length > 0 && <div style={{ fontSize: '12px', color: ACCENT, marginTop: 8, flex: '0 0 auto' }}>Variables obligatoires manquantes : {missing.join(', ')}</div>}
        </div>
      </div>
      {(template.annexes?.length ?? 0) > 0 && (
        <div style={{ fontSize: '12px', color: '#5C5950', marginTop: 12, flex: '0 0 auto', display: 'flex', alignItems: 'center', gap: 6 }}>
          📎 {template.annexes!.length} annexe{template.annexes!.length > 1 ? 's' : ''} du modèle {template.annexes!.length > 1 ? 'seront jointes' : 'sera jointe'} à l'e-mail avec ce document.
        </div>
      )}
      <div style={{ display: 'flex', gap: 10, marginTop: 16, flex: '0 0 auto' }}>
        <button onClick={generate} disabled={busy || missing.length > 0} style={{ ...primary, flex: 1, padding: 13, opacity: (busy || missing.length > 0) ? 0.6 : 1 }}>{busy ? 'Génération…' : 'Générer & classer dans le Lexique'}</button>
        <button onClick={() => printAsPdf(`${template.name}${prospect ? ' — ' + prospect : ''}`, html)} disabled={missing.length > 0} style={{ ...btn(), padding: '13px 18px', borderRadius: 999, opacity: missing.length > 0 ? 0.6 : 1 }} title="Aperçu A4 → PDF">🖨 PDF</button>
        <button onClick={onClose} style={{ ...btn(), padding: '13px 22px', borderRadius: 999 }}>Annuler</button>
      </div>
    </Modal>
  )
}

// ---------- Document viewer (Lexique) ----------
function DocViewer({ doc, aiConfigured, onClose, onStatus, onOpenSettings, onAnalyzed }: {
  doc: DocFull; aiConfigured: boolean; onClose: () => void; onStatus: (s: DocStatus) => void
  onOpenSettings: () => void; onAnalyzed: (ai: DocAI) => void
}) {
  const [ai, setAi] = useState<DocAI | null>(doc.ai ?? null)
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState<string | null>(null)
  const isFile = !!doc.fileUrl
  const isImage = isFile && (doc.mime ?? '').startsWith('image/')

  const download = () => {
    if (doc.fileUrl) { window.open(doc.fileUrl, '_blank'); return }
    const blob = new Blob([doc.body], { type: 'text/html;charset=utf-8' })
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = doc.name.replace(/[^\w\-. ]+/g, '_') + '.html'
    a.click()
    URL.revokeObjectURL(url)
  }
  const analyze = async () => {
    if (busy) return
    setErr(null)
    if (!aiConfigured) { setErr('IA non configurée'); return }
    setBusy(true)
    const r = await analyzeDocument(doc.id)
    setBusy(false)
    if (r.ai) { setAi(r.ai); onAnalyzed(r.ai) }
    else setErr(r.error ?? 'Échec de l’analyse')
  }
  const sign = async () => {
    if (busy) return
    const email = window.prompt('E-mail du signataire :', '')
    if (!email) return
    const name = window.prompt('Nom du signataire :', doc.prospect ?? '') ?? ''
    setBusy(true); setErr(null)
    const r = await sendToDocuSign({ documentId: doc.id, signerEmail: email.trim(), signerName: name.trim() || undefined, prospect: doc.prospect ?? undefined, subject: 'À signer : ' + doc.name })
    setBusy(false)
    if (r.ok) window.alert(`Document envoyé à signer (enveloppe ${r.envelopeId}).`)
    else setErr('DocuSign : ' + (r.error || 'échec') + (String(r.error).includes('consent') ? ' — autorisez l\'app DocuSign une première fois.' : ''))
  }

  return (
    <Modal onClose={onClose} width={900}>
      <div style={{ display: 'flex', alignItems: 'flex-start', justifyContent: 'space-between', gap: 12, marginBottom: 14 }}>
        <div style={{ minWidth: 0 }}>
          <div style={{ fontSize: '18px', fontWeight: 600 }}>{doc.name}</div>
          <div style={{ fontSize: '12px', color: '#8A847C', marginTop: 3 }}>{[doc.prospect, doc.stageLabel, doc.createdBy].filter(Boolean).join(' · ')}</div>
        </div>
        <button onClick={onClose} aria-label="Fermer" style={{ ...btn(), fontSize: '16px' }}>✕</button>
      </div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 12, flexWrap: 'wrap' }}>
        <span style={{ fontSize: '12px', color: '#5C5950' }}>Statut</span>
        <select value={doc.status} onChange={(e) => onStatus(e.target.value as DocStatus)} style={{ ...input, width: 'auto', padding: '7px 10px', fontSize: '12.5px', appearance: 'auto' }}>
          {STATUSES.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
        </select>
        <div style={{ flex: 1 }} />
        <button onClick={analyze} disabled={busy} style={{ ...btn(), color: ACCENT, borderColor: 'rgba(141,29,44,.3)', opacity: busy ? 0.6 : 1 }}>{busy ? 'Analyse…' : (ai ? 'Ré-interpréter (IA)' : 'Interpréter (IA)')}</button>
        <button onClick={sign} disabled={busy} style={{ ...btn(), opacity: busy ? 0.6 : 1 }} title="Envoyer à signer via DocuSign">✍ Envoyer à signer</button>
        {!isFile && <button onClick={() => printAsPdf(doc.name, doc.body)} style={btn()} title="Aperçu A4 imprimable → enregistrer en PDF">🖨 PDF</button>}
        <button onClick={download} style={btn()}>{isFile ? 'Ouvrir le fichier' : 'Télécharger (.html)'}</button>
      </div>

      {err && (
        <div style={{ background: '#F9EEF0', color: ACCENT, borderRadius: 10, padding: '10px 12px', fontSize: '12.5px', marginBottom: 12 }}>
          {err === 'IA non configurée' || err.startsWith('ai_not_configured')
            ? <>L’interprétation IA n’est pas configurée. <button onClick={onOpenSettings} style={{ ...btn(), padding: '3px 9px', marginLeft: 6 }}>Configurer la clé</button></>
            : <>Erreur : {err}</>}
        </div>
      )}

      <div style={{ display: 'grid', gridTemplateColumns: ai ? '1fr 1fr' : '1fr', gap: 14 }}>
        <div style={{ minWidth: 0 }}>
          {isImage
            ? <img src={doc.fileUrl!} alt={doc.name} style={{ width: '100%', maxHeight: 460, objectFit: 'contain', border: '1px solid rgba(35,34,32,.14)', borderRadius: 10, background: '#fff' }} />
            : <iframe title="document" src={isFile ? doc.fileUrl! : undefined} srcDoc={isFile ? undefined : doc.body} sandbox="" style={{ width: '100%', height: 460, border: '1px solid rgba(35,34,32,.14)', borderRadius: 10, background: '#fff' }} />}
        </div>
        {ai && (
          <div style={{ minWidth: 0, overflowY: 'auto', maxHeight: 460, paddingRight: 4 }}>
            <div style={{ fontSize: '11px', letterSpacing: '.12em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, marginBottom: 6 }}>Interprétation IA {ai.model ? `· ${ai.model}` : ''}</div>
            <div style={{ fontSize: '13.5px', lineHeight: 1.55, color: '#232220', whiteSpace: 'pre-wrap', marginBottom: 14 }}>{ai.summary}</div>
            {ai.alerts.length > 0 && (
              <div style={{ marginBottom: 14 }}>
                <div style={{ fontSize: '12px', fontWeight: 600, color: ACCENT, marginBottom: 6 }}>⚠ Alertes</div>
                {ai.alerts.map((a, i) => <div key={i} style={{ fontSize: '12.5px', color: '#5C5950', padding: '4px 0', borderTop: i ? '1px solid rgba(35,34,32,.06)' : 'none' }}>{a}</div>)}
              </div>
            )}
            {ai.fields.length > 0 && (
              <div>
                <div style={{ fontSize: '12px', fontWeight: 600, color: '#5C5950', marginBottom: 6 }}>Champs extraits</div>
                {ai.fields.map((f, i) => (
                  <div key={i} style={{ display: 'flex', gap: 8, fontSize: '12.5px', padding: '5px 0', borderTop: i ? '1px solid rgba(35,34,32,.06)' : 'none' }}>
                    <span style={{ color: '#8A847C', flex: '0 0 42%' }}>{f.libelle}</span>
                    <span style={{ color: '#232220', fontWeight: 500 }}>{f.valeur}</span>
                  </div>
                ))}
              </div>
            )}
          </div>
        )}
      </div>
    </Modal>
  )
}

function Field({ label: l, children }: { label: string; children: React.ReactNode }) {
  return <div><label style={label}>{l}</label>{children}</div>
}

// ---------- shared modal shell ----------
function Modal({ children, onClose, width, height }: { children: React.ReactNode; onClose: () => void; width: number | string; height?: number | string }) {
  const ref = useRef<HTMLDivElement>(null)
  return (
    <div style={{ position: 'fixed', inset: 0, zIndex: 120, display: 'flex', alignItems: height ? 'center' : 'flex-start', justifyContent: 'center', overflowY: 'auto', padding: height ? '20px 16px' : '40px 16px' }}>
      <div onClick={onClose} style={{ position: 'fixed', inset: 0, background: 'rgba(28,25,22,.42)', backdropFilter: 'blur(2px)' }} />
      <div ref={ref} className="crm-modal-card" style={{ position: 'relative', width: '100%', maxWidth: width, ...(height ? { height, maxHeight: 'calc(100vh - 40px)', display: 'flex', flexDirection: 'column' } : null), background: '#FCFBF8', border: '1px solid rgba(35,34,32,.1)', borderRadius: 18, padding: 26, boxShadow: '0 30px 60px -20px rgba(28,25,22,.4)' }}>
        {children}
      </div>
    </div>
  )
}
