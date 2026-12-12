import { useEffect, useState } from 'react'
import { ecrireDocTermes, lireAnnexe, lireDocTermes, urlPiece, type LectureAnnexe } from './api'

/**
 * Variables d'une annexe à pièce (client, 1er nov. 2026 : « les variables de la marque ne sont
 * pas des variables de contrat : les mettre dans l'annexe, dans une fenêtre « variables de
 * l'annexe », avec lecture du PDF qui reconnaît les champs » ; « les variables du DIP sont
 * seulement celles de ce DIP, pas des données générales qui sont les mêmes à chaque DIP »).
 * Annexe 2 « Certificats d'enregistrement de la marque » : office, titulaire, date, numéro,
 * classes. Rangées comme valeurs du réseau (`crm_doc_termes`, « reseau ») ; Générer les lit
 * sans les montrer. Lues dans le certificat déposé (GET /legal/annexe-lire/<code>, pdftotext).
 */
export const ANNEXE_VARS: { code: string; no: number; titre: string; champs: { cle: string; label: string; ex: string }[] }[] = [
  {
    code: 'dip-annexe-2', no: 2, titre: 'Certificats d’enregistrement de la marque',
    champs: [
      { cle: 'marque_description', label: 'Signe et type, tels qu’au certificat (limitation comprise)', ex: 'de l’Union européenne « L’ATELIER BY », marque figurative' },
      { cle: 'marque_description.nl', label: 'Signe et type (NL)', ex: 'van de Europese Unie “L’ATELIER BY”, beeldmerk' },
      { cle: 'marque_office', label: 'Office d’enregistrement', ex: 'l’Office de l’Union européenne pour la propriété intellectuelle (EUIPO)' },
      { cle: 'marque_office.nl', label: 'Office d’enregistrement (NL)', ex: 'het Bureau voor Intellectuele Eigendom van de Europese Unie (EUIPO)' },
      { cle: 'marque_titulaire', label: 'Titulaire', ex: 'la société Asima sp. z o.o.' },
      { cle: 'marque_date', label: 'Date d’enregistrement', ex: '12/05/2023' },
      { cle: 'marque_numero', label: 'Numéro d’enregistrement', ex: '018812345' },
      { cle: 'marque_classes', label: 'Classes de Nice', ex: '30, 35, 43' },
    ],
  },
]
/** Clé de variable → l'annexe qui la porte (ces clés ne se saisissent pas dans Générer). */
export const CLES_ANNEXE = new Map(ANNEXE_VARS.flatMap((a) => a.champs.filter((c) => !c.cle.endsWith('.nl')).map((c) => [c.cle, a] as const)))

const FONT = "'Gotham UI',-apple-system,system-ui,sans-serif"
const ACCENT = '#8D1D2C'
const AMBRE = '#8A6215'
const input: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '13px', color: '#1C1A17', background: '#fff', border: '1px solid rgba(34,34,34,.14)', borderRadius: 8, padding: '7px 9px' }
const btn: React.CSSProperties = { background: '#EDE7DE', border: '1px solid transparent', color: '#1C1A17', borderRadius: 8, padding: '8px 14px', fontSize: '13px', fontWeight: 400, cursor: 'pointer', fontFamily: FONT }

export default function VariablesAnnexe({ code, zIndex = 270, onClose, onSaved }: { code: string; zIndex?: number; onClose: () => void; onSaved?: () => void }) {
  const def = ANNEXE_VARS.find((a) => a.code === code)
  const [val, setVal] = useState<Record<string, string>>({})
  const [avant, setAvant] = useState<Record<string, string>>({})
  const [lu, setLu] = useState<LectureAnnexe | null | undefined>(undefined)
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')
  const [extrait, setExtrait] = useState<number | null>(null)

  useEffect(() => {
    void lireDocTermes().then((t) => {
      const r = t?.reseau ?? {}
      const v: Record<string, string> = {}
      for (const c of def?.champs ?? []) v[c.cle] = r[c.cle] ?? ''
      setVal(v); setAvant(v)
    })
    void lireAnnexe(code).then(setLu)
  }, [code])   // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); e.preventDefault(); onClose() } }
    window.addEventListener('keydown', onKey, true)
    return () => window.removeEventListener('keydown', onKey, true)
  }, [onClose])

  if (!def) return null
  const reconnus = lu?.champs ?? {}
  const aReprendre = def.champs.filter((c) => reconnus[c.cle] && reconnus[c.cle] !== val[c.cle])
  const change = def.champs.some((c) => (val[c.cle] ?? '') !== (avant[c.cle] ?? ''))
  const enregistrer = async () => {
    setBusy(true); setErr('')
    const r = await ecrireDocTermes('reseau', Object.fromEntries(def.champs.map((c) => [c.cle, (val[c.cle] ?? '').trim()])))
    setBusy(false)
    if (!r) { setErr('Enregistrement impossible — réessayez.'); return }
    onSaved?.(); onClose()
  }

  return (
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, zIndex, background: 'rgba(29,29,31,.32)', display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16, fontFamily: FONT, color: '#1C1A17' }}
      onMouseDown={(e) => { if (e.target === e.currentTarget) onClose() }}>
      <div style={{ background: '#fff', borderRadius: 12, width: 'min(920px, 100%)', maxHeight: 'calc(100vh - 32px)', display: 'flex', flexDirection: 'column', boxShadow: '0 20px 60px rgba(0,0,0,.25)' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '16px 20px', borderBottom: '1px solid #E6E0D8' }}>
          <div style={{ flex: 1, minWidth: 0 }}>
            <div style={{ fontSize: '16px', fontWeight: 400 }} title="Les mêmes pour chaque DIP : lues dans le certificat déposé pour l’annexe, enregistrées une fois, jamais demandées dans Générer">Variables de l’annexe {def.no} — {def.titre}</div>
          </div>
          <button onClick={onClose} aria-label="Fermer" style={{ width: 30, height: 30, borderRadius: 8, border: 'none', background: '#EDE7DE', cursor: 'pointer', fontSize: '15px' }}>✕</button>
        </div>
        <div style={{ padding: '14px 20px', overflowY: 'auto', flex: '1 1 auto' }}>
          {/* Les fichiers de l'annexe, lus */}
          <div style={{ fontSize: '11px', letterSpacing: '.12em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400, marginBottom: 6 }}>Certificats déposés</div>
          {lu === undefined && <div style={{ fontSize: '12.5px', color: '#7A736A' }}>Lecture des certificats…</div>}
          {lu === null && <div style={{ fontSize: '12.5px', color: '#B42318' }}>⚠ Les certificats n’ont pas pu être lus.</div>}
          {lu && !lu.fichiers.length && <div style={{ fontSize: '12.5px', color: '#B42318' }}>⚠ Aucun certificat déposé pour l’annexe : Registre légal → le document → « Annexe du DIP ».</div>}
          {lu && !lu.outil && lu.fichiers.length > 0 && <div style={{ fontSize: '12.5px', color: AMBRE }}>⚠ Le serveur ne sait pas lire le texte des PDF (pdftotext absent) : saisie à la main.</div>}
          {lu && lu.fichiers.length > 0 && (
            <div style={{ border: '1px solid rgba(34,34,34,.1)', borderRadius: 10, overflow: 'hidden', marginBottom: 14 }}>
              {lu.fichiers.map((f, i) => (
                <div key={f.key} style={{ borderTop: i ? '1px solid rgba(34,34,34,.06)' : 'none' }}>
                  <div style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '7px 10px', fontSize: '12.5px' }}>
                    <span style={{ flex: 1, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>📄 {f.nom}</span>
                    <span style={{ width: 40, flex: '0 0 auto', textAlign: 'center', fontSize: '11px', color: '#5C5852' }}>{f.lang ? f.lang.toUpperCase() : 'tous'}</span>
                    <span style={{ width: 150, flex: '0 0 auto', textAlign: 'center', borderRadius: 6, padding: '2px 6px', fontSize: '11px', fontWeight: 400,
                      ...(f.lisible ? (Object.keys(f.champs).length ? { background: '#E7F4EC', color: '#1F7A45' } : { background: '#FBF3E6', color: AMBRE }) : { background: '#FDF0EF', color: '#B42318' }) }}
                      title={f.lisible ? undefined : 'Pas de texte dans ce PDF (un scan) : saisie à la main'}>
                      {f.lisible ? (Object.keys(f.champs).length ? `${Object.keys(f.champs).filter((k) => !k.endsWith('.nl')).length} champ(s) reconnu(s)` : 'rien reconnu') : 'scan · illisible'}
                    </span>
                    <button type="button" onClick={() => setExtrait(extrait === i ? null : i)} disabled={!f.lisible} style={{ ...btn, width: 74, flex: '0 0 auto', padding: '4px 8px', fontSize: '11.5px', opacity: f.lisible ? 1 : .5 }}>{extrait === i ? 'Masquer' : 'Texte'}</button>
                    <a href={urlPiece(f.key)} target="_blank" rel="noreferrer" style={{ width: 54, flex: '0 0 auto', textAlign: 'center', fontSize: '12px', color: '#5C5852', textDecoration: 'none' }}>👁 Voir</a>
                  </div>
                  {extrait === i && <pre style={{ margin: 0, padding: '8px 12px', background: '#FBF9F5', fontSize: '11px', lineHeight: 1.45, whiteSpace: 'pre-wrap', maxHeight: 220, overflowY: 'auto', fontFamily: 'ui-monospace, Menlo, monospace' }}>{f.extrait}</pre>}
                </div>
              ))}
            </div>
          )}

          {/* Les variables : valeur enregistrée · ce qui est lu dans le certificat */}
          <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 6 }}>
            <div style={{ flex: 1, fontSize: '11px', letterSpacing: '.12em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400 }}>Variables</div>
            {aReprendre.length > 0 && <button type="button" onClick={() => setVal((v) => ({ ...v, ...Object.fromEntries(aReprendre.map((c) => [c.cle, reconnus[c.cle]])) }))} style={{ ...btn, padding: '5px 10px', fontSize: '12px' }}>↙ Reprendre tout ce qui est lu ({aReprendre.length})</button>}
          </div>
          <div style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
            {def.champs.map((c) => {
              const r = reconnus[c.cle]
              const vide = !c.cle.endsWith('.nl') && !(val[c.cle] ?? '').trim()
              return (
                <div key={c.cle} style={{ display: 'flex', gap: 10, alignItems: 'center' }}>
                  <label style={{ width: 190, flex: '0 0 auto', fontSize: '12.5px', color: '#5C5852' }}>{c.label}{!c.cle.endsWith('.nl') && <span style={{ color: ACCENT }}> *</span>}</label>
                  <input style={{ ...input, flex: 1, borderColor: vide ? 'rgba(141,29,44,.45)' : 'rgba(34,34,34,.14)' }} value={val[c.cle] ?? ''} placeholder={c.ex}
                    onChange={(e) => setVal((v) => ({ ...v, [c.cle]: e.target.value }))} />
                  <span style={{ width: 210, flex: '0 0 auto', fontSize: '11.5px', color: r ? '#1F7A45' : '#B8B2A8', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }} title={r ? `Lu dans le certificat : ${r}` : 'Rien de lu dans le certificat'}>
                    {r ? (r === val[c.cle] ? `✓ lu : ${r}` : <button type="button" onClick={() => setVal((v) => ({ ...v, [c.cle]: r }))} style={{ border: 'none', background: 'none', padding: 0, color: '#1F7A45', cursor: 'pointer', font: 'inherit', textDecoration: 'underline' }}>↙ {r}</button>) : '—'}
                  </span>
                </div>
              )
            })}
          </div>
          {err && <div style={{ color: '#B42318', fontSize: '12.5px', marginTop: 10 }}>{err}</div>}
        </div>
        <div style={{ display: 'flex', gap: 10, justifyContent: 'flex-end', padding: '12px 20px', borderTop: '1px solid #E6E0D8' }}>
          <button onClick={onClose} style={btn}>Annuler</button>
          <button onClick={enregistrer} disabled={busy || !change} style={{ ...btn, background: ACCENT, color: '#fff', opacity: busy || !change ? .55 : 1 }}>{busy ? 'Enregistrement…' : 'Enregistrer'}</button>
        </div>
      </div>
    </div>
  )
}
