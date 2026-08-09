import { useEffect, useMemo, useState } from 'react'
import type { Stage } from './data'
import { followupDryRun, followupStats, listDocuments, saveSettings, type AiSettings, type DocItem, type FollowupCfg, type FollowupRunResult, type FollowupStat } from './api'

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"
const lbl: React.CSSProperties = { display: 'block', fontSize: '11.5px', color: '#8A847C', fontWeight: 600, marginBottom: 4 }
const inp: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '13px', color: '#232220', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 9, padding: '7px 10px' }
const mini: React.CSSProperties = { background: '#fff', border: '1px solid rgba(35,34,32,.15)', color: '#5C5950', borderRadius: 999, padding: '2px 9px', fontSize: '10.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }

/** Chip d'état d'un champ : hérité des défauts globaux, ou personnalisé ici. */
function Chip({ custom, onReset }: { custom: boolean; onReset: () => void }) {
  return custom
    ? <button onClick={onReset} title="Revenir à la valeur par défaut (héritée)" style={{ ...mini, color: ACCENT, borderColor: 'rgba(141,29,44,.35)', background: '#F9EEF0' }}>personnalisé ↺</button>
    : <span style={{ ...mini, cursor: 'default', color: '#8A847C', background: '#F1ECE4', border: 'none' }}>hérité</span>
}

/**
 * Documents joignables à une relance : la bibliothèque, restreinte aux documents
 * génériques (sans prospect). Un document personnalisé appartient à UN candidat
 * et n'a rien à faire en pièce jointe d'une relance envoyée à un autre — le
 * serveur applique la même règle, la liste n'est qu'un garde-fou d'affichage.
 */
function useAttachableDocs(): DocItem[] {
  const [docs, setDocs] = useState<DocItem[]>([])
  useEffect(() => { void listDocuments().then((all) => setDocs(all.filter((d) => !d.prospect))) }, [])
  return docs
}
const docNameOf = (docs: DocItem[], id?: number | null): string => {
  const n = Number(id ?? 0)
  if (!n) return 'aucun'
  return docs.find((x) => x.id === n)?.name ?? `document #${n}`
}

/**
 * Bloc « Relance & inactivité » des paramètres d'une étape : chaque champ vide
 * hérite des défauts globaux ; saisir une valeur la personnalise pour l'étape.
 */
export function FollowUpBlock({ fu, onChange, defaults, stageIdx, stageName }: {
  fu: Record<string, unknown> | null | undefined
  onChange: (fu: Record<string, unknown> | null) => void
  defaults: FollowupCfg
  stageIdx: number
  stageName: string
}) {
  const v = (fu ?? {}) as FollowupCfg
  const set = (k: keyof FollowupCfg, val: unknown) => {
    const next: Record<string, unknown> = { ...(fu ?? {}) }
    if (val === null || val === '' || val === undefined) delete next[k as string]
    else next[k as string] = val
    onChange(Object.keys(next).length ? next : null)
  }
  const eff = <K extends keyof FollowupCfg>(k: K): FollowupCfg[K] => (v[k] ?? defaults[k]) as FollowupCfg[K]
  const has = (k: keyof FollowupCfg) => v[k] !== undefined && v[k] !== null

  const docs = useAttachableDocs()
  // Aperçu en direct : ce que le moteur ferait aujourd'hui pour CETTE étape.
  const [dry, setDry] = useState<FollowupRunResult | null>(null)
  useEffect(() => { if (eff('enabled')) void followupDryRun().then(setDry) }, [fu])   // eslint-disable-line react-hooks/exhaustive-deps
  const mine = dry ? Object.values(dry.byStage ?? {}).find((g) => g.stageIdx === stageIdx) : null

  const num = (k: keyof FollowupCfg, label: string, ph: number) => (
    <div>
      <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 6 }}>
        <label style={lbl}>{label}</label><Chip custom={has(k)} onReset={() => set(k, null)} />
      </div>
      <input type="number" min={0} max={365} value={has(k) ? String(v[k]) : ''} placeholder={String(defaults[k] ?? ph)}
        onChange={(e) => set(k, e.target.value === '' ? null : Math.max(0, parseInt(e.target.value, 10) || 0))} style={inp} />
    </div>
  )
  const check = (k: keyof FollowupCfg, label: string, help: string) => (
    <label title={help} style={{ display: 'inline-flex', alignItems: 'center', gap: 6, fontSize: '12px', color: '#5C5950', cursor: 'pointer' }}>
      <input type="checkbox" checked={!!eff(k)} onChange={(e) => set(k, e.target.checked === !!defaults[k] ? null : e.target.checked)} />
      {label}{has(k) && <button onClick={(e) => { e.preventDefault(); set(k, null) }} style={{ ...mini, color: ACCENT, padding: '0 6px' }} title="Revenir au défaut">↺</button>}
    </label>
  )

  return (
    <section style={{ marginBottom: 28, borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 24 }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 9, marginBottom: 6 }}>
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke={ACCENT} strokeWidth={1.7} strokeLinecap="round" strokeLinejoin="round"><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 3" /></svg>
        <span style={{ fontSize: '11px', letterSpacing: '.14em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600 }}>Relance & inactivité</span>
      </div>
      <div style={{ fontSize: '11.5px', color: '#B8B2A8', lineHeight: 1.5, marginBottom: 12 }}>
        Sans réponse du candidat, le CRM relance puis archive tout seul — selon les réglages de CETTE étape.
        Un champ vide <b>hérite</b> des défauts globaux (vue d'ensemble, liste des étapes) ; une valeur saisie le <b>personnalise</b>.
      </div>
      <label style={{ display: 'flex', alignItems: 'center', gap: 8, background: eff('enabled') ? '#E7F2EA' : '#F9F8F5', border: '1px solid ' + (eff('enabled') ? 'rgba(26,102,41,.3)' : 'rgba(35,34,32,.1)'), borderRadius: 10, padding: '10px 12px', cursor: 'pointer', marginBottom: 12 }}>
        <input type="checkbox" checked={!!eff('enabled')} onChange={(e) => set('enabled', e.target.checked)} />
        <span style={{ fontSize: '12.5px', fontWeight: 600, color: eff('enabled') ? '#1A6629' : '#5C5950' }}>Automatisation activée sur cette étape</span>
      </label>
      {!!eff('enabled') && (
        <>
          <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 10, marginBottom: 12 }}>
            {num('delayDays', '1re relance après (jours)', 5)}
            {num('max', 'Nombre de relances', 1)}
            {num('intervalDays', 'Intervalle entre relances (j)', 5)}
            {num('archiveDays', 'Archivage après (j) sans activité', 21)}
          </div>
          <div style={{ marginBottom: 12 }}>
            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 6 }}>
              <label style={lbl}>Motif d'archivage</label><Chip custom={has('archiveReason')} onReset={() => set('archiveReason', null)} />
            </div>
            <input value={has('archiveReason') ? String(v.archiveReason) : ''} placeholder={String(defaults.archiveReason ?? '')} onChange={(e) => set('archiveReason', e.target.value || null)} style={inp} />
          </div>
          <div style={{ marginBottom: 12 }}>
            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 6 }}>
              <label style={lbl}>E-mail de relance — objet</label><Chip custom={has('subject')} onReset={() => set('subject', null)} />
            </div>
            <input value={has('subject') ? String(v.subject) : ''} placeholder={String(defaults.subject ?? '')} onChange={(e) => set('subject', e.target.value || null)} style={inp} />
          </div>
          <div style={{ marginBottom: 12 }}>
            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 6 }}>
              <label style={lbl}>E-mail de relance — corps <span style={{ fontWeight: 400 }}>(variables : {'{prenom} {nom} {etape} {zone} {date} {portail} {formulaire}'} — le questionnaire de l'étape est ajouté en bouton connecté si absent)</span></label>
              <Chip custom={has('body')} onReset={() => set('body', null)} />
            </div>
            <textarea rows={5} value={has('body') ? String(v.body) : ''} placeholder={String(defaults.body ?? '')} onChange={(e) => set('body', e.target.value || null)} style={{ ...inp, resize: 'vertical', lineHeight: 1.5 }} />
          </div>
          <div style={{ marginBottom: 12 }}>
            <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 6 }}>
              <label style={lbl}>Document joint à la relance</label><Chip custom={has('documentId')} onReset={() => set('documentId', null)} />
            </div>
            <select value={has('documentId') ? String(v.documentId) : ''} style={{ ...inp, appearance: 'auto', cursor: 'pointer' }}
              onChange={(e) => set('documentId', e.target.value === '' ? null : Number(e.target.value))}>
              <option value="">Hérité — {docNameOf(docs, defaults.documentId)}</option>
              <option value="0">Aucun document</option>
              {docs.map((d) => <option key={d.id} value={d.id}>{d.name}{d.typeLabel ? ` · ${d.typeLabel}` : ''}</option>)}
            </select>
            <div style={{ fontSize: '11px', color: '#B8B2A8', marginTop: 4, lineHeight: 1.45 }}>
              Bibliothèque « Paramètres → Documents ». Seuls les documents <b>génériques</b> (non rattachés à un candidat) sont proposés — une plaquette, un guide, un dossier type.
              {docs.length === 0 && ' Aucun pour l\'instant : téléversez-en un dans le Lexique des documents.'}
            </div>
          </div>
          <div style={{ display: 'flex', gap: 16, flexWrap: 'wrap', marginBottom: 12 }}>
            {check('notifyConsultant', 'Prévenir aussi le recruteur', 'Copie de chaque relance au recruteur (Paramètres → Contacts)')}
            {check('businessDays', 'Compter en jours ouvrés', 'Lun-ven au lieu de jours calendaires')}
          </div>
          <div style={{ background: '#F9F6F1', border: '1px solid rgba(35,34,32,.1)', borderRadius: 10, padding: '9px 12px', fontSize: '12px', color: '#5C5950' }}>
            Avec ces réglages, aujourd'hui : <b style={{ color: ACCENT }}>{mine?.reminded.length ?? 0}</b> candidat{(mine?.reminded.length ?? 0) > 1 ? 's' : ''} de « {stageName} » relancé{(mine?.reminded.length ?? 0) > 1 ? 's' : ''}, <b style={{ color: ACCENT }}>{mine?.archived.length ?? 0}</b> archivé{(mine?.archived.length ?? 0) > 1 ? 's' : ''}.
            {dry === null && ' (calcul…)'}
          </div>
        </>
      )}
    </section>
  )
}

/**
 * Vue d'ensemble (lecture seule) des relances de toutes les étapes + défauts
 * globaux éditables — au-dessus de la liste des étapes des Paramètres.
 */
export function FollowupOverview({ stages, settings, onSaved, onOpenStage }: {
  stages: Stage[]; settings: AiSettings; onSaved: (s: AiSettings) => void; onOpenStage: (i: number) => void
}) {
  const [open, setOpen] = useState(false)
  const [stats, setStats] = useState<FollowupStat[]>([])
  const [dry, setDry] = useState<FollowupRunResult | null>(null)
  const docs = useAttachableDocs()
  const d = settings.followupDefaults ?? {}
  useEffect(() => { if (open) { void followupStats().then(setStats); void followupDryRun().then(setDry) } }, [open])

  const [def, setDef] = useState<FollowupCfg>(d)
  const [busy, setBusy] = useState(false)
  useEffect(() => { setDef(settings.followupDefaults ?? {}) }, [settings])
  const saveDefaults = async () => {
    setBusy(true)
    const s = await saveSettings({ followupDefaults: def })
    setBusy(false)
    if (s) onSaved(s)
  }

  const eff = (fu: Record<string, unknown> | null | undefined, k: keyof FollowupCfg) => ((fu as FollowupCfg | null)?.[k] ?? d[k])
  const rows = useMemo(() => stages.map((st, i) => {
    const g = dry ? Object.values(dry.byStage ?? {}).find((x) => x.stageIdx === i) : null
    const s2 = stats.find((x) => x.stageIdx === i)
    return { i, name: st.name, on: !!eff(st.fu, 'enabled'), delay: eff(st.fu, 'delayDays'), max: eff(st.fu, 'max'), arch: eff(st.fu, 'archiveDays'), custom: st.fu ? Object.keys(st.fu).length : 0, today: g, stat: s2 }
  }), [stages, dry, stats, d])

  return (
    <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 14, marginBottom: 16, overflow: 'hidden' }}>
      <button onClick={() => setOpen((o) => !o)} style={{ width: '100%', display: 'flex', alignItems: 'center', gap: 9, padding: '13px 16px', border: 'none', background: 'none', cursor: 'pointer', fontFamily: FONT, textAlign: 'left' }}>
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke={ACCENT} strokeWidth={1.7} strokeLinecap="round" strokeLinejoin="round"><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 3" /></svg>
        <span style={{ fontSize: '13.5px', fontWeight: 600, color: '#232220' }}>Relances & inactivité — vue d'ensemble</span>
        <span style={{ fontSize: '11.5px', color: '#8A847C' }}>· réglés étape par étape (engrenage), défauts globaux ici</span>
        <span style={{ marginLeft: 'auto', color: '#B8B2A8' }}>{open ? '▴' : '▾'}</span>
      </button>
      {open && (
        <div style={{ padding: '0 16px 16px' }}>
          <div style={{ border: '1px solid rgba(35,34,32,.08)', borderRadius: 10, overflow: 'hidden', marginBottom: 14 }}>
            <div style={{ display: 'flex', gap: 10, padding: '8px 12px', background: '#F9F8F5', fontSize: '10px', letterSpacing: '.08em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 600 }}>
              <span style={{ flex: 1 }}>Étape</span><span style={{ width: 52 }}>Actif</span><span style={{ width: 62 }}>Relance</span><span style={{ width: 52 }}>Nb</span><span style={{ width: 68 }}>Archivage</span><span style={{ width: 110 }}>Aujourd'hui</span><span style={{ width: 150 }}>Historique (rel. / rép. / arch.)</span>
            </div>
            {rows.map((r) => (
              <button key={r.i} onClick={() => onOpenStage(r.i)} title="Ouvrir les paramètres de l'étape" style={{ width: '100%', display: 'flex', gap: 10, alignItems: 'center', padding: '8px 12px', border: 'none', borderTop: '1px solid rgba(35,34,32,.06)', background: 'none', cursor: 'pointer', fontFamily: FONT, fontSize: '12px', textAlign: 'left', color: '#232220' }}>
                <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', fontWeight: 600 }}>{r.i + 1} · {r.name}{r.custom > 0 && <span style={{ color: ACCENT, fontWeight: 600 }}> · {r.custom} perso</span>}</span>
                <span style={{ width: 52 }}>{r.on ? <b style={{ color: '#1A6629' }}>oui</b> : <span style={{ color: '#B8B2A8' }}>non</span>}</span>
                <span style={{ width: 62 }}>{String(r.delay ?? 5)} j</span>
                <span style={{ width: 52 }}>{String(r.max ?? 1)}</span>
                <span style={{ width: 68 }}>{String(r.arch ?? 21)} j</span>
                <span style={{ width: 110, color: '#5C5950' }}>{r.on ? `${r.today?.reminded.length ?? 0} rel. · ${r.today?.archived.length ?? 0} arch.` : '—'}</span>
                <span style={{ width: 150, color: '#8A847C' }}>{r.stat ? `${r.stat.reminders} / ${r.stat.replied} / ${r.stat.archived}` : '—'}</span>
              </button>
            ))}
          </div>
          <div style={{ fontSize: '11.5px', fontWeight: 700, color: '#232220', marginBottom: 8 }}>Défauts globaux (hérités par toute étape non personnalisée)</div>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))', gap: 10, marginBottom: 10 }}>
            <div><label style={lbl}>1re relance (jours)</label><input type="number" min={1} value={def.delayDays ?? 5} onChange={(e) => setDef({ ...def, delayDays: parseInt(e.target.value, 10) || 5 })} style={inp} /></div>
            <div><label style={lbl}>Nb de relances</label><input type="number" min={0} value={def.max ?? 1} onChange={(e) => setDef({ ...def, max: parseInt(e.target.value, 10) || 0 })} style={inp} /></div>
            <div><label style={lbl}>Intervalle (jours)</label><input type="number" min={1} value={def.intervalDays ?? 5} onChange={(e) => setDef({ ...def, intervalDays: parseInt(e.target.value, 10) || 5 })} style={inp} /></div>
            <div><label style={lbl}>Archivage (jours)</label><input type="number" min={1} value={def.archiveDays ?? 21} onChange={(e) => setDef({ ...def, archiveDays: parseInt(e.target.value, 10) || 21 })} style={inp} /></div>
            <div><label style={lbl}>Heure du passage</label><input type="number" min={0} max={23} value={def.runHour ?? 8} onChange={(e) => setDef({ ...def, runHour: parseInt(e.target.value, 10) || 8 })} style={inp} /></div>
          </div>
          <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 10, marginBottom: 10 }}>
            <div><label style={lbl}>Motif d'archivage</label><input value={def.archiveReason ?? ''} onChange={(e) => setDef({ ...def, archiveReason: e.target.value })} style={inp} /></div>
            <div><label style={lbl}>Statuts exclus (séparés par des virgules)</label><input value={(def.excludedStatuses ?? []).join(', ')} onChange={(e) => setDef({ ...def, excludedStatuses: e.target.value.split(',').map((x) => x.trim()).filter(Boolean) })} style={inp} /></div>
          </div>
          <div style={{ marginBottom: 10 }}><label style={lbl}>Objet de relance par défaut</label><input value={def.subject ?? ''} onChange={(e) => setDef({ ...def, subject: e.target.value })} style={inp} /></div>
          <div style={{ marginBottom: 12 }}><label style={lbl}>Corps de relance par défaut</label><textarea rows={4} value={def.body ?? ''} onChange={(e) => setDef({ ...def, body: e.target.value })} style={{ ...inp, resize: 'vertical', lineHeight: 1.5 }} /></div>
          <div style={{ marginBottom: 12 }}>
            <label style={lbl}>Document joint par défaut</label>
            <select value={String(def.documentId ?? 0)} style={{ ...inp, appearance: 'auto', cursor: 'pointer' }}
              onChange={(e) => setDef({ ...def, documentId: Number(e.target.value) })}>
              <option value="0">Aucun document</option>
              {docs.map((d) => <option key={d.id} value={d.id}>{d.name}{d.typeLabel ? ` · ${d.typeLabel}` : ''}</option>)}
            </select>
            <div style={{ fontSize: '11px', color: '#B8B2A8', marginTop: 4 }}>Joint à chaque relance des étapes qui n'ont pas leur propre choix. Documents génériques uniquement (sans candidat rattaché).</div>
          </div>
          <button onClick={saveDefaults} disabled={busy} style={{ background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '9px 18px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT, opacity: busy ? 0.7 : 1 }}>{busy ? 'Enregistrement…' : 'Enregistrer les défauts'}</button>
        </div>
      )}
    </div>
  )
}
