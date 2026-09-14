import { useEffect, useMemo, useState } from 'react'
import { saveImplPnl, type ImplPnl, type ImplReseau, type PnlItem, type PnlPoste } from './api'
import { fmtE } from './implref'

/* Éditeur du compte de résultat réseau — la STRUCTURE de l'exploitation,
 * réglée une fois pour tous les dossiers (Référentiel).
 *
 * Trois sortes de lignes : une RUBRIQUE (groupe de postes), un POSTE (un % du
 * CA, son code PCMN, sa description, son mode de gestion) et un SOUS-TOTAL
 * calculé par formule « a − b » — deux listes déroulantes, jamais une formule
 * à taper. Le « CA de lecture » ne sert qu'à lire les € en face des % : chaque
 * dossier applique la structure à SON plan de CA.
 *
 * La clé d'un poste ne change jamais après sa création : c'est elle qui
 * rattache les réels saisis sur les dossiers (« exploit:<key> »). Renommer un
 * poste ne perd donc aucun devis. */

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"
const inp: React.CSSProperties = { fontFamily: FONT, fontSize: '12px', fontWeight: 600, color: '#232220', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 8, padding: '5px 8px', boxSizing: 'border-box' }
const th: React.CSSProperties = { fontSize: '9.5px', letterSpacing: '.08em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, textAlign: 'left', padding: '0 6px 7px 0', borderBottom: '1px solid #EFEAE2', whiteSpace: 'nowrap' }
const td: React.CSSProperties = { padding: '5px 6px 5px 0', borderBottom: '1px solid #F5F1EA', verticalAlign: 'middle', fontSize: '12.5px' }
const ico: React.CSSProperties = { border: 'none', background: 'none', color: '#B8B2A8', cursor: 'pointer', fontSize: '12px', padding: '2px 4px', fontFamily: FONT }
const pill: React.CSSProperties = { border: '1px solid rgba(35,34,32,.18)', background: '#fff', color: '#5C5950', borderRadius: 999, padding: '3px 10px', fontSize: '11px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT, whiteSpace: 'nowrap' }

const cle = (prefix: string) => prefix + Math.random().toString(36).slice(2, 8)
const clone = (p: ImplPnl): ImplPnl => JSON.parse(JSON.stringify(p))
const pct1 = (n: number) => n.toFixed(1).replace('.', ',') + ' %'

export default function PnlEditor({ pnl, onSaved }: { pnl: ImplPnl; onSaved: (r: ImplReseau) => void }) {
  const [items, setItems] = useState<PnlItem[]>(() => clone(pnl).items)
  const [labels, setLabels] = useState({ ebitda: pnl.labels?.ebitda || 'EBITDA', resultat: pnl.labels?.resultat || 'Résultat avant impôt' })
  const [dirty, setDirty] = useState(false)
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState('')
  const [ca, setCa] = useState(600000)
  useEffect(() => { setItems(clone(pnl).items); setLabels({ ebitda: pnl.labels?.ebitda || 'EBITDA', resultat: pnl.labels?.resultat || 'Résultat avant impôt' }); setDirty(false) }, [pnl])

  const set = (fn: (xs: PnlItem[]) => void) => { setItems((xs) => { const y = clone({ items: xs }).items; fn(y); return y }); setDirty(true) }
  const swap = <T,>(arr: T[], i: number, j: number) => { if (j < 0 || j >= arr.length) return; const t = arr[i]; arr[i] = arr[j]; arr[j] = t }

  /* Les totaux, calculés sur le CA de lecture — même logique que calculerDossier,
     en % seulement (pas de bail ni de réel ici). */
  const calc = useMemo(() => {
    const rub: Record<string, number> = {}; const sub: Record<string, number> = {}
    const out: Record<string, number> = {}
    let tot = 0
    for (const it of items) {
      if (it.kind === 'rubrique') { const t = it.postes.reduce((s, p) => s + Number(p.pct || 0), 0); rub[it.key] = t; tot += t; out[it.key] = t }
      else {
        const a = it.a === 'ca' ? 100 : (sub[it.a] ?? 100)
        const b = it.b === 'all' ? Object.values(rub).reduce((s, x) => s + x, 0) : (rub[it.b] ?? 0)
        sub[it.key] = a - b; out[it.key] = a - b
      }
    }
    return { out, tot, ebitda: 100 - tot }
  }, [items])

  const save = async () => {
    if (busy) return
    setBusy(true); setMsg('')
    const r = await saveImplPnl({ items, labels })
    setBusy(false)
    if (r) { onSaved(r); setDirty(false); setMsg('✓ Compte de résultat enregistré — tous les dossiers le lisent.') }
    else setMsg("Échec de l'enregistrement — vérifiez la connexion.")
  }

  const eur = (p: number) => fmtE(ca * p / 100)
  const rubriquesAvant = (idx: number) => items.slice(0, idx).filter((x) => x.kind === 'rubrique')
  const soustotauxAvant = (idx: number) => items.slice(0, idx).filter((x) => x.kind === 'soustotal')

  const posteRow = (ri: number, pi: number, p: PnlPoste, n: number) => {
    const up = (patch: Partial<PnlPoste>) => set((xs) => { const r = xs[ri]; if (r.kind === 'rubrique') r.postes[pi] = { ...r.postes[pi], ...patch } })
    return (
      <tr key={p.key}>
        <td style={td}></td>
        <td style={td}><input value={p.libelle} onChange={(e) => up({ libelle: e.target.value })} style={{ ...inp, width: 210 }} /></td>
        <td style={td}><input value={p.description} placeholder="—" onChange={(e) => up({ description: e.target.value })} style={{ ...inp, width: 170, fontWeight: 400 }} /></td>
        <td style={td}><input value={p.gestion} placeholder="—" onChange={(e) => up({ gestion: e.target.value })} style={{ ...inp, width: 150, fontWeight: 400 }} /></td>
        <td style={td}><input value={p.pcmn} placeholder="—" onChange={(e) => up({ pcmn: e.target.value })} style={{ ...inp, width: 66, fontFamily: 'ui-monospace,monospace', fontSize: '11px' }} /></td>
        <td style={{ ...td, textAlign: 'right' }}>
          <input type="number" step="any" value={p.pct} onChange={(e) => up({ pct: Number(e.target.value) })} title={p.special === 'loyer' ? 'Estimation quand le bail du dossier n’est pas encore connu' : undefined} style={{ ...inp, width: 64, textAlign: 'right' }} />
        </td>
        <td style={{ ...td, textAlign: 'right', color: '#E38A3C', fontWeight: 700, fontVariantNumeric: 'tabular-nums', whiteSpace: 'nowrap' }}>
          {eur(Number(p.pct || 0))}{p.special === 'loyer' && <span style={{ display: 'block', fontSize: '9.5px', color: '#B8B2A8', fontWeight: 400 }}>lu du bail du dossier</span>}
        </td>
        <td style={{ ...td, whiteSpace: 'nowrap', textAlign: 'right' }}>
          <button style={ico} title="Monter" disabled={pi === 0} onClick={() => set((xs) => { const r = xs[ri]; if (r.kind === 'rubrique') swap(r.postes, pi, pi - 1) })}>↑</button>
          <button style={ico} title="Descendre" disabled={pi === n - 1} onClick={() => set((xs) => { const r = xs[ri]; if (r.kind === 'rubrique') swap(r.postes, pi, pi + 1) })}>↓</button>
          <button style={{ ...ico, color: ACCENT }} title="Retirer ce poste" onClick={() => { if (window.confirm(`Retirer « ${p.libelle} » du compte de résultat ?\n\nLes réels déjà saisis sur ce poste dans les dossiers ne seront plus lus.`)) set((xs) => { const r = xs[ri]; if (r.kind === 'rubrique') r.postes.splice(pi, 1) }) }}>✕</button>
        </td>
      </tr>
    )
  }

  return (
    <div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', marginBottom: 6 }}>
        <h3 style={{ fontSize: '14px', fontWeight: 600, margin: 0 }}>Compte de résultat réseau <span style={{ fontFamily: 'ui-monospace,SFMono-Regular,Menlo,monospace', fontSize: '10.5px', color: '#B08A8F', fontWeight: 400 }}>crm_settings · impl_pnl</span></h3>
        <span style={{ flex: 1 }} />
        <span style={{ fontSize: '11px', color: '#8A847C' }}>CA de lecture</span>
        <input type="number" step="1000" value={ca} onChange={(e) => setCa(Number(e.target.value) || 0)} style={{ ...inp, width: 110, textAlign: 'right' }} />
        <span style={{ fontSize: '10.5px', color: '#B8B2A8' }}>sert à lire les € — chaque dossier applique les % à son plan de CA</span>
      </div>
      <div style={{ fontSize: '12px', color: '#8A847C', lineHeight: 1.55, margin: '0 0 12px', maxWidth: '100ch' }}>
        Rubriques, postes et sous-totaux, dans l'ordre où les dossiers, le PDF et l'espace candidat les affichent. Un poste = un % du CA théorique, son PCMN, sa description et son mode de gestion. Un sous-total se définit par une formule : une ligne moins une rubrique. La clé d'un poste ne change jamais : renommer ne perd aucun réel saisi sur les dossiers.
      </div>
      <div style={{ overflowX: 'auto' }}>
        <table style={{ width: '100%', borderCollapse: 'collapse', minWidth: 940 }}>
          <thead>
            <tr>
              <th style={{ ...th, width: 24 }}></th><th style={th}>Poste</th><th style={th}>Description</th><th style={th}>Gestion</th><th style={th}>PCMN</th>
              <th style={{ ...th, textAlign: 'right' }}>% théo.</th><th style={{ ...th, textAlign: 'right' }}>€ théorique</th><th style={{ ...th, width: 80 }}></th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td style={{ ...td, color: '#B8B2A8', fontWeight: 700 }}>CA</td>
              <td style={{ ...td, fontWeight: 700 }}>Chiffre d'affaires</td>
              <td style={{ ...td, color: '#B8B2A8', fontSize: '11px' }} colSpan={3}>plan de CA du dossier</td>
              <td style={{ ...td, textAlign: 'right', fontWeight: 700 }}>100 %</td>
              <td style={{ ...td, textAlign: 'right', fontWeight: 700, fontVariantNumeric: 'tabular-nums' }}>{fmtE(ca)}</td><td style={td}></td>
            </tr>
            {items.map((it, i) => it.kind === 'rubrique' ? (
              <RubriqueRows key={it.key} it={it} i={i} n={items.length} tot={calc.out[it.key] ?? 0} eur={eur} posteRow={posteRow}
                onName={(v) => set((xs) => { xs[i].libelle = v })}
                onMove={(d) => set((xs) => swap(xs, i, i + d))}
                onAddPoste={() => set((xs) => { const r = xs[i]; if (r.kind === 'rubrique') r.postes.push({ key: cle('p_'), libelle: 'Nouveau poste', description: '', gestion: '', pcmn: '', pct: 0, special: null }) })}
                onRemove={() => { if (window.confirm(`Retirer la rubrique « ${it.libelle} » et ses ${it.postes.length} poste(s) ?`)) set((xs) => { xs.splice(i, 1) }) }} />
            ) : (
              <tr key={it.key} style={{ background: '#F9EEF0' }}>
                <td style={{ ...td, color: ACCENT, fontWeight: 700 }}>=</td>
                <td style={td}><input value={it.libelle} onChange={(e) => set((xs) => { xs[i].libelle = e.target.value })} style={{ ...inp, width: 210, color: ACCENT }} /></td>
                <td style={td} colSpan={3}>
                  <select value={it.a} onChange={(e) => set((xs) => { const x = xs[i]; if (x.kind === 'soustotal') x.a = e.target.value })} style={{ ...inp, appearance: 'auto', cursor: 'pointer', fontWeight: 600 }}>
                    <option value="ca">Chiffre d'affaires</option>
                    {soustotauxAvant(i).map((s) => <option key={s.key} value={s.key}>{s.libelle}</option>)}
                  </select>
                  <span style={{ margin: '0 8px', color: ACCENT, fontWeight: 700 }}>−</span>
                  <select value={it.b} onChange={(e) => set((xs) => { const x = xs[i]; if (x.kind === 'soustotal') x.b = e.target.value })} style={{ ...inp, appearance: 'auto', cursor: 'pointer', fontWeight: 600 }}>
                    {rubriquesAvant(i).map((r) => <option key={r.key} value={r.key}>{r.libelle}</option>)}
                    <option value="all">toutes les rubriques</option>
                  </select>
                </td>
                <td style={{ ...td, textAlign: 'right', color: ACCENT, fontWeight: 700 }}>{pct1(calc.out[it.key] ?? 0)}</td>
                <td style={{ ...td, textAlign: 'right', color: ACCENT, fontWeight: 700, fontVariantNumeric: 'tabular-nums' }}>{eur(calc.out[it.key] ?? 0)}</td>
                <td style={{ ...td, whiteSpace: 'nowrap', textAlign: 'right' }}>
                  <button style={ico} disabled={i === 0} onClick={() => set((xs) => swap(xs, i, i - 1))}>↑</button>
                  <button style={ico} disabled={i === items.length - 1} onClick={() => set((xs) => swap(xs, i, i + 1))}>↓</button>
                  <button style={{ ...ico, color: ACCENT }} onClick={() => set((xs) => { xs.splice(i, 1) })}>✕</button>
                </td>
              </tr>
            ))}
            <tr>
              <td style={{ ...td, borderTop: '2px solid #232220', borderBottom: 'none' }}></td>
              <td style={{ ...td, borderTop: '2px solid #232220', borderBottom: 'none', fontWeight: 700 }}>Total charges d'exploitation</td>
              <td style={{ ...td, borderTop: '2px solid #232220', borderBottom: 'none', color: '#B8B2A8', fontSize: '11px' }} colSpan={3}>toutes les rubriques — le loyer réel du bail remplace son % sur chaque dossier ; la charge financière vient du plan de financement</td>
              <td style={{ ...td, borderTop: '2px solid #232220', borderBottom: 'none', textAlign: 'right', fontWeight: 700 }}>{pct1(calc.tot)}</td>
              <td style={{ ...td, borderTop: '2px solid #232220', borderBottom: 'none', textAlign: 'right', fontWeight: 700, fontVariantNumeric: 'tabular-nums' }}>{eur(calc.tot)}</td>
              <td style={{ ...td, borderTop: '2px solid #232220', borderBottom: 'none' }}></td>
            </tr>
            <tr style={{ background: '#F3F8F4' }}>
              <td style={{ ...td, color: '#1A6629', fontWeight: 700 }}>=</td>
              {/* Le texte de ces deux lignes se règle ici (demande client) : « EBITDA »
                  n'est pas le mot de tout le monde. */}
              <td style={td}><input value={labels.ebitda} onChange={(e) => { setLabels({ ...labels, ebitda: e.target.value }); setDirty(true) }} title="Le texte de cette ligne, tel qu'il apparaît sur les dossiers et le PDF" style={{ ...inp, width: 210, color: '#1A6629', fontWeight: 700 }} /></td>
              <td style={{ ...td, color: '#8A847C', fontSize: '11px' }} colSpan={3}>chiffre d'affaires − toutes les rubriques · puis, par dossier : − charge financière = <input value={labels.resultat} onChange={(e) => { setLabels({ ...labels, resultat: e.target.value }); setDirty(true) }} title="Le texte de la dernière ligne (résultat après charge financière)" style={{ ...inp, width: 190, fontWeight: 600, fontSize: '11.5px', marginLeft: 4 }} /></td>
              <td style={{ ...td, textAlign: 'right', fontWeight: 700, color: calc.ebitda >= 0 ? '#1A6629' : ACCENT }}>{pct1(calc.ebitda)}</td>
              <td style={{ ...td, textAlign: 'right', fontWeight: 700, color: calc.ebitda >= 0 ? '#1A6629' : ACCENT, fontVariantNumeric: 'tabular-nums' }}>{eur(calc.ebitda)}</td>
              <td style={td}></td>
            </tr>
          </tbody>
        </table>
      </div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginTop: 12, flexWrap: 'wrap' }}>
        <button style={pill} onClick={() => set((xs) => { xs.push({ kind: 'rubrique', key: cle('r_'), libelle: 'Nouvelle rubrique', postes: [] }) })}>+ rubrique</button>
        <button style={pill} onClick={() => set((xs) => { xs.push({ kind: 'soustotal', key: cle('s_'), libelle: 'Sous-total', a: 'ca', b: 'all' }) })}>+ sous-total (formule)</button>
        <span style={{ flex: 1 }} />
        {msg && <span style={{ fontSize: '12px', color: msg.startsWith('✓') ? '#1A6629' : '#9B2C2C' }}>{msg}</span>}
        <span style={{ fontSize: '11px', fontWeight: 600, color: dirty ? '#8A6215' : '#1A6629', background: dirty ? '#FBF6EC' : '#E7F2EA', borderRadius: 999, padding: '4px 11px' }}>{dirty ? 'Modifié' : 'À jour'}</span>
        <button onClick={() => void save()} disabled={busy || !dirty} style={{ background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '9px 20px', fontSize: '12.5px', fontWeight: 600, fontFamily: FONT, cursor: 'pointer', opacity: busy || !dirty ? 0.6 : 1 }}>{busy ? 'Enregistrement…' : 'Enregistrer'}</button>
      </div>
    </div>
  )
}

function RubriqueRows({ it, i, n, tot, eur, posteRow, onName, onMove, onAddPoste, onRemove }: {
  it: Extract<PnlItem, { kind: 'rubrique' }>; i: number; n: number; tot: number; eur: (p: number) => string
  posteRow: (ri: number, pi: number, p: PnlPoste, n: number) => React.ReactNode
  onName: (v: string) => void; onMove: (d: number) => void; onAddPoste: () => void; onRemove: () => void
}) {
  return (
    <>
      <tr style={{ background: '#FCFBF9' }}>
        <td style={{ ...td, borderTop: '1px solid #EFEAE2', color: '#B8B2A8' }}>⠿</td>
        <td style={{ ...td, borderTop: '1px solid #EFEAE2' }} colSpan={4}>
          <input value={it.libelle} onChange={(e) => onName(e.target.value)} style={{ ...inp, width: 230, fontWeight: 700 }} />
          <span style={{ marginLeft: 10, fontSize: '11px', color: '#8A847C' }}>{pct1(tot)} · {eur(tot)}</span>
        </td>
        <td style={{ ...td, borderTop: '1px solid #EFEAE2' }} colSpan={2}></td>
        <td style={{ ...td, borderTop: '1px solid #EFEAE2', whiteSpace: 'nowrap', textAlign: 'right' }}>
          <button style={pill} onClick={onAddPoste}>+ poste</button>
          <button style={ico} disabled={i === 0} onClick={() => onMove(-1)}>↑</button>
          <button style={ico} disabled={i === n - 1} onClick={() => onMove(1)}>↓</button>
          <button style={{ ...ico, color: ACCENT }} onClick={onRemove}>✕</button>
        </td>
      </tr>
      {it.postes.map((p, pi) => posteRow(i, pi, p, it.postes.length))}
      {it.postes.length === 0 && <tr><td style={td}></td><td style={{ ...td, color: '#B8B2A8', fontSize: '11.5px' }} colSpan={7}>Aucun poste — « + poste » pour en ajouter un.</td></tr>}
    </>
  )
}
