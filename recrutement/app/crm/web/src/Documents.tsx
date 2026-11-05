import { useEffect, useMemo, useRef, useState } from 'react'
import { rangAnnexe,   listDocTypes, listTemplates,
  listDocuments, getDocument, saveDocument, setDocumentStatus, deleteDocument, telechargerPdf,
  uploadDocument, analyzeDocument, sendToDocuSign, getSettings,
  type DocType, type DocTemplate, type DocItem, type DocFull, type DocStatus,
  type DocAI, type AiSettings,
} from './api'
import type { PortalProfile } from './data'
import GenererDossier, { annexesDe, aussiSeul, type PatchFiche } from './GenererDossier'
import type { Personne2 } from './etatCivil'
import { useBudget, useTfbuddy } from './tfbuddy'
import { mergeDocStrict, todayFR, autoValue, applyLayout, withDocBreaks, escapeHtml, effectiveVars, sanitizeDocHtml, expandDocCharts, corpsModele, langDocDe, nomModele, rendreDoc } from './docmerge'

const ACCENT = '#8D1D2C'
const FONT = "'Inter',-apple-system,system-ui,sans-serif"

/** Candidate/stage data the CRM already holds — passed down so generation can
 *  resolve the prospect-based merge variables without a second fetch. */
export type ProspectLite = { name: string; zone: string; stageIdx: number; email?: string; phone?: string; gender?: string; naissanceDate?: string; naissanceLieu?: string; adresse?: string; nationalite?: string; situationMatrimoniale?: string; personne2?: Personne2 | null; oppId?: number | null; portal?: PortalProfile | null; /** langue de la fiche : le document se génère en NL pour un néerlandophone */ lang?: string }

/** Sources de variables + clé suggérée pour l'insertion assistée. */
const SOURCES: { value: string; label: string; key?: string }[] = [
  { value: 'manual', label: 'Saisie manuelle' },
  { value: 'candidate.name', label: 'Prospect — nom complet', key: 'nom' },
  { value: 'candidate.firstName', label: 'Prospect — prénom', key: 'prenom' },
  { value: 'candidate.email', label: 'Prospect — e-mail', key: 'email' },
  { value: 'candidate.phone', label: 'Prospect — téléphone', key: 'telephone' },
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

const STATUSES: { value: DocStatus; label: string; bg: string; fg: string }[] = [
  { value: 'brouillon', label: 'Brouillon', bg: '#F2F2F7', fg: '#5A5A5F' },
  { value: 'genere', label: 'Généré', bg: '#F7EFE6', fg: '#6b4420' },
  { value: 'envoye', label: 'Envoyé', bg: '#EFEDF6', fg: '#4B3F7A' },
  { value: 'signe', label: 'Signé', bg: '#E7F2EA', fg: '#1A6629' },
]
const statusStyle = (s: string): React.CSSProperties => {
  const o = STATUSES.find((x) => x.value === s)
  return { display: 'inline-flex', borderRadius: 6, padding: '3px 10px', fontSize: '11px', fontWeight: 600, background: o?.bg ?? '#ECECF0', color: o?.fg ?? '#5A5A5F', whiteSpace: 'nowrap' }
}
const statusLabel = (s: string) => STATUSES.find((x) => x.value === s)?.label ?? s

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
  body { font-family: Georgia,'Times New Roman',serif; color:#1D1D1F; line-height:1.55; font-size:12pt; margin:0; }
  .doc-head { display:flex; align-items:center; justify-content:space-between; gap:16px; border-bottom:2px solid #8D1D2C; padding-bottom:10px; margin-bottom:22px; }
  .doc-head img { height:22px; width:auto; }
  .doc-head .t { font-size:9pt; letter-spacing:.16em; text-transform:uppercase; color:#86868B; }
  .doc-body h1 { font-size:18pt; } .doc-body h2 { font-size:14pt; }
  .doc-body img, .doc-body table { max-width:100%; }
  .doc-foot { position:fixed; bottom:8mm; left:18mm; right:18mm; text-align:center; font-size:8.5pt; color:#86868B; border-top:1px solid rgba(60,60,67,.15); padding-top:5px; }
</style></head><body>
  <div class="doc-head"><img src="${logo}" alt="L'Atelier By" onerror="this.style.display='none'"><span class="t">${esc(name)}</span></div>
  <div class="doc-body">${bodyHtml}</div>
  <div class="doc-foot">L'Atelier By — ${esc(name)} · édité le ${todayFR()}</div>
  <script>window.onload=function(){setTimeout(function(){window.focus();window.print();},350);};</script>
</body></html>`)
  w.document.close()
}

const eyebrow: React.CSSProperties = { fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#AEAEB2', fontWeight: 600, margin: 0 }
const h1: React.CSSProperties = { fontSize: '30px', fontWeight: 400, letterSpacing: '-.02em', margin: '4px 0 0' }
const label: React.CSSProperties = { display: 'block', fontSize: '12px', color: '#5A5A5F', fontWeight: 500, marginBottom: 6 }
const input: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '14px', color: '#1D1D1F', background: '#F8F8FA', border: '1px solid rgba(60,60,67,.12)', borderRadius: 10, padding: '10px 12px' }
const btn = (): React.CSSProperties => ({ background: '#F2F2F7', border: '1px solid transparent', color: '#1D1D1F', borderRadius: 8, padding: '6px 11px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT })
const primary: React.CSSProperties = { background: ACCENT, color: '#fff', border: 'none', borderRadius: 9, padding: '10px 18px', fontSize: '13.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }

export default function Documents({ candidates, stages, user, onReglages, onConditions, onFiche, onEmplacement }: { candidates: ProspectLite[]; stages: { name: string }[]; user: string
  /** Ouvre un onglet des Paramètres : l'IA (intégrations) ou les modèles (documents). */
  onReglages?: (onglet: 'integrations' | 'documents') => void
  /** Une condition du contrat à fixer : Légal → Contrats → Conditions du contrat. */
  onConditions?: (cle: string, portee: string) => void
  /** Téléphone ou civilité tapés à la génération quand la fiche ne les avait pas. */
  onFiche?: (nom: string, patch: PatchFiche) => void
  onEmplacement?: (oppId: number, implId: string | null) => void }) {
  const [sub, setSub] = useState<'lexique' | 'modeles'>('lexique')
  const [types, setTypes] = useState<DocType[]>([])
  const [templates, setTemplates] = useState<DocTemplate[]>([])
  const [docs, setDocs] = useState<DocItem[]>([])
  const [filter, setFilter] = useState<{ typeId: number | null; status: string; prospect: string }>({ typeId: null, status: '', prospect: '' })

  const [generating, setGenerating] = useState<DocTemplate | null>(null)
  // Un modèle qui a des annexes (le DIP) se génère avec elles, dans sa fenêtre.
  const [dossier, setDossier] = useState<DocTemplate | null>(null)
  // Chaque annexe sous son modèle, dans l'ordre de son numéro.
  const ordre = useMemo(() => {
    // Une annexe qui sert aussi seule (le contrat de franchise) a en plus sa propre ligne.
    const estAnnexe = (t: DocTemplate) => !!t.annexeDe && templates.some((p) => p.id === t.annexeDe)
    // Un modèle archivé (Paramètres → Documents) ne se propose plus ici.
    return templates.filter((t) => t.active !== false && (!estAnnexe(t) || aussiSeul(t, templates)))
      .flatMap((t) => estAnnexe(t) ? [{ t, sous: false }] : [{ t, sous: false }, ...templates.filter((x) => x.annexeDe === t.id).sort((a, b) => rangAnnexe(a) - rangAnnexe(b)).map((x) => ({ t: x, sous: true }))])
  }, [templates])
  const [viewing, setViewing] = useState<DocFull | null>(null)
  const [uploading, setUploading] = useState(false)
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
              style={{ width: 20, height: 20, flex: '0 0 auto', borderRadius: '50%', border: '1px solid ' + (modHelp ? ACCENT : 'transparent'), background: modHelp ? ACCENT : '#F2F2F7', color: modHelp ? '#fff' : '#86868B', cursor: 'pointer', fontSize: '12px', fontWeight: 600, fontStyle: 'italic', fontFamily: 'Georgia,serif', lineHeight: 1, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', padding: 0 }}>i</button>
          </div>
          {modHelp && (
            <div style={{ background: '#F6F2FA', border: '1px solid rgba(90,60,120,.16)', borderRadius: 12, padding: '13px 16px', margin: '12px 0 0', maxWidth: '68ch', fontSize: '12.5px', lineHeight: 1.6, color: '#4A4458' }}>
              <p style={{ margin: '0 0 6px' }}><b>Modèles</b> : les documents types réutilisables (contrat, attestation…) avec des variables remplies automatiquement. On les <b>génère</b> ici ; on les crée et les modifie dans Paramètres → Documents & mise en page.</p>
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
            {/* Les modèles se créent et s'éditent à UN endroit : Paramètres →
                Documents & mise en page (éditeur complet, étapes liées). Ici on
                les utilise. Deux éditeurs divergeaient. */}
            <button onClick={() => onReglages?.('documents')} style={primary}>✎ Créer / modifier les modèles</button>
          </div>
        )}
        {sub === 'lexique' && (
          <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
            <button onClick={() => onReglages?.('integrations')} style={btn()} title="Paramètres → Intégrations → Assistant IA">⚙ IA {settings.aiConfigured ? '✓' : '—'}</button>
            <button onClick={() => setUploading(true)} style={primary}>📎 Importer un PDF</button>
          </div>
        )}
      </div>

      <div style={{ display: 'inline-flex', gap: 4, background: '#F2F2F7', borderRadius: 6, padding: 4, marginBottom: 20 }}>
        {(['lexique', 'modeles'] as const).map((v) => (
          <button key={v} onClick={() => setSub(v)} style={{ border: 'none', cursor: 'pointer', fontFamily: FONT, fontSize: '13px', fontWeight: 600, borderRadius: 6, padding: '7px 16px', background: sub === v ? '#fff' : 'transparent', color: sub === v ? '#1D1D1F' : '#86868B', boxShadow: sub === v ? '0 1px 2px rgba(0,0,0,.08)' : 'none' }}>
            {v === 'lexique' ? 'Lexique' : 'Modèles'}
          </button>
        ))}
      </div>

      {sub === 'modeles' && (
        <div style={{ background: '#fff', border: '1px solid rgba(60,60,67,.1)', borderRadius: 16, overflow: 'hidden', boxShadow: 'none' }}>
          {templates.length === 0 && <div style={{ padding: '28px 22px', textAlign: 'center', color: '#AEAEB2', fontSize: '13.5px' }}>Aucun modèle.</div>}
          {ordre.map(({ t, sous: annexe }, i) => {
            const nAnn = annexe ? 0 : annexesDe(t, templates).length
            const parent = !annexe && t.annexeDe ? templates.find((p) => p.id === t.annexeDe) : undefined
            return (
              <div key={t.id + (annexe ? '-a' : '')} style={{ display: 'flex', alignItems: 'center', gap: 14, padding: annexe ? '8px 18px 8px 34px' : '13px 18px', borderTop: i ? '1px solid rgba(60,60,67,.06)' : 'none', background: annexe ? '#FBFBFD' : '#fff' }}>
                {annexe && <span style={{ width: 72, flex: '0 0 auto', textAlign: 'center', borderRadius: 5, padding: '2px 0', fontSize: '11px', fontWeight: 600, background: '#F2F2F7', color: '#5A5A5F' }}>{t.code === 'dip-page-garde' ? 'Garde' : `Annexe ${t.annexeNo ?? '?'}`}</span>}
                <div style={{ flex: 1, minWidth: 0 }}>
                  <div style={{ fontSize: annexe ? '13px' : '14.5px', fontWeight: annexe ? 500 : 600 }}>{t.name || '(sans nom)'}</div>
                  {!annexe && <div style={{ fontSize: '12px', color: '#86868B', marginTop: 2 }}>{typeLabel(t.typeId)} · {t.variables.length} variable{t.variables.length > 1 ? 's' : ''}{nAnn ? ` · ${nAnn} annexes` : ''}{parent ? ` · aussi annexe ${t.annexeNo ?? '?'} du ${parent.code === 'dip' ? 'DIP' : `« ${parent.name} »`}` : ''}</div>}
                </div>
                <div style={{ display: 'flex', gap: 6 }}>
                  <button onClick={() => (nAnn || annexe || parent ? setDossier(t) : setGenerating(t))} title={nAnn ? `Le document et ses ${nAnn} annexes` : undefined}
                    style={{ ...btn(), color: ACCENT, borderColor: 'rgba(141,29,44,.3)' }}>{nAnn ? `Générer + ${nAnn} annexes` : 'Générer'}</button>
                </div>
              </div>
            )
          })}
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
          <div style={{ background: '#fff', border: '1px solid rgba(60,60,67,.1)', borderRadius: 16, overflow: 'hidden', boxShadow: 'none' }}>
            {docs.length === 0 && <div style={{ padding: '28px 22px', textAlign: 'center', color: '#AEAEB2', fontSize: '13.5px' }}>Aucun document.</div>}
            {docs.map((d, i) => (
              <div key={d.id} className="crm-doc-ligne" style={{ display: 'flex', alignItems: 'center', gap: 14, padding: '13px 18px', borderTop: i ? '1px solid rgba(60,60,67,.06)' : 'none' }}>
                <div className="crm-doc-nom" style={{ flex: 1, minWidth: 0 }}>
                  <div style={{ fontSize: '14.5px', fontWeight: 600, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{d.name}</div>
                  <div style={{ fontSize: '12px', color: '#86868B', marginTop: 2 }}>{[d.typeLabel, d.prospect, d.stageLabel].filter(Boolean).join(' · ') || '—'}</div>
                </div>
                {d.sourceKind === 'televerse' && <span style={{ ...statusStyle('x'), background: '#EEF3FA', color: '#3A5A8A' }}>Fichier</span>}
                {d.analyzed && <span style={{ ...statusStyle('x'), background: '#E7F2EA', color: '#1A6629' }}>IA ✓</span>}
                <span style={statusStyle(d.status)}>{statusLabel(d.status)}</span>
                <div className="crm-doc-act" style={{ display: 'flex', gap: 6 }}>
                  <button onClick={async () => { const full = await getDocument(d.id); if (full) setViewing(full) }} style={btn()}>Voir</button>
                  <button onClick={async () => { if (window.confirm(`Supprimer « ${d.name} » ?`)) { await deleteDocument(d.id); loadDocs() } }} title="Supprimer" style={{ ...btn(), color: ACCENT }}>✕</button>
                </div>
              </div>
            ))}
          </div>
        </>
      )}

      {dossier && (
        <GenererDossier modele={dossier} tous={templates} candidats={candidates} etapes={stages.map((st) => st.name)}
          etape={dossier.stages?.[0]?.stageLabel} user={user} layout={withDocBreaks(settings.docLayout, settings.docBreakChapters, settings.docBreakSubchapters)}
          onClose={() => setDossier(null)} onConditions={onConditions} onFiche={onFiche} onEmplacement={onEmplacement}
          onDone={() => { setDossier(null); setSub('lexique'); loadDocs() }} />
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
          onOpenSettings={() => onReglages?.('integrations')}
          onStatus={async (st) => { await setDocumentStatus(viewing.id, st); setViewing({ ...viewing, status: st }); loadDocs() }}
          onAnalyzed={(ai) => { setViewing({ ...viewing, ai }); loadDocs() }}
        />
      )}
      {uploading && (
        <UploadModal types={types} candidates={candidates} stages={stages}
          onClose={() => setUploading(false)}
          onDone={() => { setUploading(false); setSub('lexique'); loadDocs() }} />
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
          <input type="file" accept=".pdf,image/*,.txt" onChange={(e) => { const f = e.target.files?.[0] ?? null; setFile(f); if (f && !name) setName(f.name) }} style={{ fontSize: '13px' }} /></div>
        <Field label="Nom du document"><input style={input} value={name} onChange={(e) => setName(e.target.value)} placeholder="ex. Bail — Nivelles" /></Field>
        <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 12 }}>
          <Field label="Type (Lexique)">
            <select style={{ ...input, appearance: 'auto' }} value={typeId ?? ''} onChange={(e) => setTypeId(e.target.value ? parseInt(e.target.value, 10) : null)}>
              <option value="">— Aucun —</option>
              {types.map((t) => <option key={t.id} value={t.id}>{t.label}</option>)}
            </select>
          </Field>
          <Field label="Prospect">
            <select style={{ ...input, appearance: 'auto' }} value={prospect} onChange={(e) => setProspect(e.target.value)} title="Sans prospect : document générique, seul type proposé comme pièce jointe des relances">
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
        <button onClick={onClose} style={{ ...btn(), padding: '13px 22px', borderRadius: 9 }}>Annuler</button>
      </div>
    </Modal>
  )
}

// ---------- AI settings (Anthropic key + model) ----------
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
    <button onClick={() => setMode(m)} style={{ border: '1px solid ' + (mode === m ? ACCENT : 'transparent'), background: mode === m ? ACCENT : '#F2F2F7', color: mode === m ? '#fff' : '#86868B', borderRadius: 6, padding: '4px 11px', fontSize: '11.5px', fontWeight: 600, cursor: 'pointer' }}>{txt}</button>
  )

  return (
    <div style={{ display: 'flex', flexDirection: 'column', height: '100%', minHeight: 0 }}>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 6 }}>
        <label style={{ ...label, marginBottom: 0 }}>Aperçu {pageCount > 1 && <span style={{ color: '#AEAEB2', fontWeight: 500 }}>· {pageCount} pages A4</span>}</label>
        {!simple && <div style={{ display: 'inline-flex', gap: 5 }}>{seg('width', 'Ajuster largeur')}{seg('page', 'Page entière')}</div>}
      </div>
      <div ref={boxRef} style={{ flex: '1 1 auto', minHeight: 0, overflow: 'auto', background: '#EDE7DE', border: '1px solid rgba(60,60,67,.14)', borderRadius: 10, display: 'flex', justifyContent: 'center', alignItems: 'flex-start', padding: 12 }}>
        <div style={{ width: A4W * scale, height: contentH * scale, flex: '0 0 auto', position: 'relative' }}>
          <iframe ref={frameRef} title="aperçu" srcDoc={html} sandbox="allow-same-origin" onLoad={measure}
            style={{ width: A4W, height: contentH, border: 'none', background: '#fff', transform: `scale(${scale})`, transformOrigin: 'top left', boxShadow: '0 2px 18px rgba(0,0,0,.12)', display: 'block' }} />
          {/* Repères de saut de page A4 (tous les 297 mm) */}
          {Array.from({ length: pageCount - 1 }, (_, i) => (
            <div key={i} style={{ position: 'absolute', left: 0, right: 0, top: (i + 1) * A4H * scale, height: 0, borderTop: '1px dashed rgba(141,29,44,.6)', pointerEvents: 'none' }}>
              <span style={{ position: 'absolute', right: 0, top: -9, background: ACCENT, color: '#fff', fontSize: '9px', fontWeight: 600, padding: '1px 6px', borderRadius: '999px 0 0 999px', whiteSpace: 'nowrap' }}>page {i + 2}</span>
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
  // La version du modèle dans la langue du candidat (NL pour un néerlandophone, quand elle existe).
  const version = corpsModele(template, langDocDe(cand?.lang))
  // Variables effectives : les déclarées + les clés du registre système présentes dans le corps.
  const allVars = useMemo(() => effectiveVars(template.body, template.variables), [template])

  // Le nom de prospect est éditable dans ce formulaire → on le passe explicitement.
  const auto = (source: string): string | null =>
    autoValue(source, { name: prospect, zone: cand?.zone, email: cand?.email, phone: cand?.phone, portal: cand?.portal, lang: version.lang }, stageName, user)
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
  const tfb = useTfbuddy(template.body.includes('data-tfbuddy'))
  const bud = useBudget(template.body.includes('data-budget'))
  const html = useMemo(() => applyLayout(layout, sanitizeDocHtml(rendreDoc(expandDocCharts(version.body, values, version.lang), values, version.lang)), version.lang), [version.body, version.lang, values, layout, tfb, bud])

  const generate = async () => {
    if (busy) return
    if (missing.length) { window.alert('Variables obligatoires manquantes : ' + missing.join(', ')); return }
    setBusy(true)
    const name = `${nomModele(template, version.lang)}${prospect ? ' — ' + prospect : ''}`
    const id = await saveDocument({ templateId: template.id, typeId: template.typeId, name, prospect: prospect || null, stageLabel: stageName || null, status: 'genere', body: html, lang: version.lang })
    setBusy(false)
    if (id != null) onDone(); else window.alert('Échec de la génération.')
  }

  return (
    <Modal onClose={onClose} width="min(1500px, 80vw)" height="min(940px, 88vh)">
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', marginBottom: 14, flex: '0 0 auto' }}>
        <div style={{ fontSize: '19px', fontWeight: 600 }}>Générer — {template.name}{version.lang === 'nl' ? ' · NL' : ''}</div>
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
            {allVars.length === 0 && <div style={{ fontSize: '12.5px', color: '#AEAEB2' }}>Ce modèle n'a pas de variable.</div>}
            {allVars.map((v) => {
              const isAuto = auto(v.source) !== null
              return (
                <div key={v.key}>
                  <label style={{ ...label, marginBottom: 4, display: 'flex', gap: 6, alignItems: 'center' }}>
                    {v.label || v.key}{v.required && <span style={{ color: ACCENT }}>*</span>}
                    <span style={{ fontSize: '10px', color: '#AEAEB2', fontWeight: 500 }}>({sourceLabel(v.source)})</span>
                  </label>
                  <input style={{ ...input, padding: '8px 10px', fontSize: '13px', background: isAuto ? '#F2F2F7' : '#F8F8FA' }}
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
        <div style={{ fontSize: '12px', color: '#5A5A5F', marginTop: 12, flex: '0 0 auto', display: 'flex', alignItems: 'center', gap: 6 }}>
          📎 {template.annexes!.length} annexe{template.annexes!.length > 1 ? 's' : ''} du modèle {template.annexes!.length > 1 ? 'seront jointes' : 'sera jointe'} à l'e-mail avec ce document.
        </div>
      )}
      <div style={{ display: 'flex', gap: 10, marginTop: 16, flex: '0 0 auto' }}>
        <button onClick={generate} disabled={busy || missing.length > 0} style={{ ...primary, flex: 1, padding: 13, opacity: (busy || missing.length > 0) ? 0.6 : 1 }}>{busy ? 'Génération…' : 'Générer & classer dans le Lexique'}</button>
        <button onClick={() => printAsPdf(`${template.name}${prospect ? ' — ' + prospect : ''}`, html)} disabled={missing.length > 0} style={{ ...btn(), padding: '13px 18px', borderRadius: 9, opacity: missing.length > 0 ? 0.6 : 1 }} title="Aperçu A4 → PDF">🖨 PDF</button>
        <button onClick={onClose} style={{ ...btn(), padding: '13px 22px', borderRadius: 9 }}>Annuler</button>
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
          <div style={{ fontSize: '12px', color: '#86868B', marginTop: 3 }}>{[doc.prospect, doc.stageLabel, doc.createdBy].filter(Boolean).join(' · ')}</div>
        </div>
        <button onClick={onClose} aria-label="Fermer" style={{ ...btn(), fontSize: '16px' }}>✕</button>
      </div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 12, flexWrap: 'wrap' }}>
        <span style={{ fontSize: '12px', color: '#5A5A5F' }}>Statut</span>
        <select value={doc.status} onChange={(e) => onStatus(e.target.value as DocStatus)} style={{ ...input, width: 'auto', padding: '7px 10px', fontSize: '12.5px', appearance: 'auto' }}>
          {STATUSES.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
        </select>
        <div style={{ flex: 1 }} />
        <button onClick={analyze} disabled={busy} style={{ ...btn(), color: ACCENT, borderColor: 'rgba(141,29,44,.3)', opacity: busy ? 0.6 : 1 }}>{busy ? 'Analyse…' : (ai ? 'Ré-interpréter (IA)' : 'Interpréter (IA)')}</button>
        <button onClick={sign} disabled={busy} style={{ ...btn(), opacity: busy ? 0.6 : 1 }} title="Envoyer à signer via DocuSign">✍ Envoyer à signer</button>
        {!isFile && <button onClick={async () => { const e = await telechargerPdf([doc.id], doc.name); if (e) setErr('PDF impossible : ' + e) }} style={btn()} title="Le PDF plat rendu par le serveur — celui qui part en pièce jointe et qu'on charge dans DocuSign">⬇ PDF</button>}
        {!isFile && <button onClick={() => printAsPdf(doc.name, doc.body)} style={btn()} title="Imprimer depuis le navigateur">🖨</button>}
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
            ? <img src={doc.fileUrl!} alt={doc.name} style={{ width: '100%', maxHeight: 460, objectFit: 'contain', border: '1px solid rgba(60,60,67,.14)', borderRadius: 10, background: '#fff' }} />
            : <iframe title="document" src={isFile ? doc.fileUrl! : undefined} srcDoc={isFile ? undefined : doc.body} sandbox="" style={{ width: '100%', height: 460, border: '1px solid rgba(60,60,67,.14)', borderRadius: 10, background: '#fff' }} />}
        </div>
        {ai && (
          <div style={{ minWidth: 0, overflowY: 'auto', maxHeight: 460, paddingRight: 4 }}>
            <div style={{ fontSize: '11px', letterSpacing: '.12em', textTransform: 'uppercase', color: '#AEAEB2', fontWeight: 600, marginBottom: 6 }}>Interprétation IA {ai.model ? `· ${ai.model}` : ''}</div>
            <div style={{ fontSize: '13.5px', lineHeight: 1.55, color: '#1D1D1F', whiteSpace: 'pre-wrap', marginBottom: 14 }}>{ai.summary}</div>
            {ai.alerts.length > 0 && (
              <div style={{ marginBottom: 14 }}>
                <div style={{ fontSize: '12px', fontWeight: 600, color: ACCENT, marginBottom: 6 }}>⚠ Alertes</div>
                {ai.alerts.map((a, i) => <div key={i} style={{ fontSize: '12.5px', color: '#5A5A5F', padding: '4px 0', borderTop: i ? '1px solid rgba(60,60,67,.06)' : 'none' }}>{a}</div>)}
              </div>
            )}
            {ai.fields.length > 0 && (
              <div>
                <div style={{ fontSize: '12px', fontWeight: 600, color: '#5A5A5F', marginBottom: 6 }}>Champs extraits</div>
                {ai.fields.map((f, i) => (
                  <div key={i} style={{ display: 'flex', gap: 8, fontSize: '12.5px', padding: '5px 0', borderTop: i ? '1px solid rgba(60,60,67,.06)' : 'none' }}>
                    <span style={{ color: '#86868B', flex: '0 0 42%' }}>{f.libelle}</span>
                    <span style={{ color: '#1D1D1F', fontWeight: 500 }}>{f.valeur}</span>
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
      <div onClick={onClose} style={{ position: 'fixed', inset: 0, background: 'rgba(0,0,0,.42)', backdropFilter: 'blur(2px)' }} />
      <div ref={ref} className="crm-modal-card" style={{ position: 'relative', width: '100%', maxWidth: width, ...(height ? { height, maxHeight: 'calc(100vh - 40px)', display: 'flex', flexDirection: 'column' } : null), background: '#FFFFFF', border: '1px solid rgba(60,60,67,.1)', borderRadius: 18, padding: 26, boxShadow: '0 30px 60px -20px rgba(0,0,0,.4)' }}>
        {children}
      </div>
    </div>
  )
}
