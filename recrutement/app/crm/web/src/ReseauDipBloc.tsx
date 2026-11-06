import { useEffect, useState } from 'react'
import { ecrireDocTermes, type DocTermes } from './api'
import { ecrireReseauDip, INDICATEURS, lireReseauDip, RAISONS_RESIL, RESEAU_DIP_CLE, RESEAU_DIP_DEPART, type AnneeReseau, type ReseauDip } from './reseauDip'

const FONT = "'Gotham UI', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif"
const ACCENT = '#8D1D2C'
const cell: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: FONT, fontSize: '13px', color: '#1C1A17', background: '#fff', border: '1px solid rgba(34,34,34,.14)', borderRadius: 7, padding: '6px 8px', textAlign: 'center' }
const tete: React.CSSProperties = { fontSize: '10.5px', letterSpacing: '.08em', textTransform: 'uppercase', color: '#7A736A', fontWeight: 400 }
const bouton: React.CSSProperties = { border: '1px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 7, padding: '6px 11px', fontSize: '12px', fontWeight: 400, fontFamily: FONT, cursor: 'pointer' }

/**
 * « Réseau du DIP » (chapitre I, B et C) : le tableau éditable des entreprises du réseau et des exploitants des trois
 * dernières années (client, 5 nov. 2026 : « doit être éditable dans un tableau, les données reprises ne sont pas
 * bonnes »). Réglage du réseau `reseau_dip` ; lu par Générer (`appliquerReseauDip`). Rien de saisi : le texte du modèle.
 */
export default function ReseauDipBloc({ termes, onTermes }: { termes: DocTermes | null; onTermes: (t: DocTermes) => void }) {
  const enBase = lireReseauDip(termes?.reseau?.[RESEAU_DIP_CLE])
  const [r, setR] = useState<ReseauDip>(enBase ?? RESEAU_DIP_DEPART)
  const [busy, setBusy] = useState(false)
  const [msg, setMsg] = useState('')
  useEffect(() => { setR(lireReseauDip(termes?.reseau?.[RESEAU_DIP_CLE]) ?? RESEAU_DIP_DEPART) }, [termes])
  const modifie = !enBase || ecrireReseauDip(r) !== ecrireReseauDip(enBase)

  const majAn = (i: number, p: Partial<AnneeReseau>) => setR((x) => ({ ...x, annees: x.annees.map((a, j) => (j === i ? { ...a, ...p } : a)) }))
  const ajouterAn = () => setR((x) => {
    const max = Math.max(0, ...x.annees.map((a) => parseInt(a.an, 10) || 0))
    const an = String(max ? max + 1 : new Date().getFullYear())
    return { ...x, annees: [{ an, membres: '', conclus: '', resilFr: '', resilMb: '', nonRenouv: '', resilRaison: '' }, ...x.annees] }
  })
  const chiffres = (s: string) => s.replace(/[^\d]/g, '').slice(0, 4)

  const enregistrer = async () => {
    setBusy(true); setMsg('')
    const t = await ecrireDocTermes('reseau', { [RESEAU_DIP_CLE]: ecrireReseauDip(r) })
    setBusy(false)
    if (!t) { setMsg('⚠ Non enregistré — réessayez.'); return }
    onTermes(t)
    setMsg('✓ Enregistré — les prochains DIP le reprennent')
  }

  const ligneB = (l: string, k: 'filialesBe' | 'filialesAutres' | 'franchises', titre: string, ph = '0') => (
    <div style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '6px 14px', borderTop: '1px solid rgba(34,34,34,.05)' }}>
      <span style={{ flex: 1, minWidth: 0, fontSize: '12.5px' }} title={titre}>{l}</span>
      <span style={{ width: 96, flex: '0 0 auto' }}>
        <input style={cell} inputMode="numeric" value={r[k]} placeholder={ph} onChange={(e) => setR((x) => ({ ...x, [k]: chiffres(e.target.value) }))} />
      </span>
    </div>
  )

  return (
    <div style={{ marginTop: 18, border: '1px solid rgba(34,34,34,.08)', borderRadius: 12, overflow: 'hidden', fontFamily: FONT }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '11px 14px', background: '#FBF9F5', borderBottom: '1px solid rgba(34,34,34,.08)' }}>
        <span style={{ fontSize: '13.5px', fontWeight: 400, flex: 1 }}
          title="DIP, chapitre I : « B - Liste des entreprises appartenant au réseau » et « C - Nombre d’exploitants… depuis ces trois dernières années ». Les mêmes chiffres en FR et en NL ; les phrases sont écrites dans la langue du DIP.">
          Réseau du DIP — entreprises et exploitants (chapitre I, B et C)
        </span>
        {!enBase && <span style={{ fontSize: '11px', fontWeight: 400, color: '#A0610A', background: '#FBF1E1', borderRadius: 6, padding: '3px 7px' }}
          title="Rien n’est encore enregistré : le DIP garde le texte de son modèle. Les valeurs ci-dessous sont celles du modèle, à corriger.">texte du modèle</span>}
      </div>

      <div style={{ padding: '10px 14px 4px', ...tete }}>B — Entreprises appartenant au réseau</div>
      {ligneB('Filiales ou succursales en Belgique', 'filialesBe', '0 = « Il n’existe pour l’instant aucune entreprise filiale ou succursale… »')}
      {ligneB('Filiales ou succursales dans d’autres pays', 'filialesAutres', '0 = « Il n’existe aucune entreprise filiale ou succursale… dans d’autres pays »')}
      {ligneB('Points de vente en franchise en Belgique', 'franchises', 'Vide = le compte du Cockpit (boutiques actives sous franchise)', 'Cockpit')}

      <div style={{ padding: '14px 14px 6px', ...tete, display: 'flex', alignItems: 'center', gap: 10 }}>
        <span style={{ flex: 1 }}>C — Exploitants sous contrat de franchise, par année (Belgique)</span>
        <button type="button" style={bouton} onClick={ajouterAn}>＋ Année</button>
      </div>
      <div style={{ overflowX: 'auto', padding: '0 14px 12px' }}>
        <table style={{ borderCollapse: 'separate', borderSpacing: '6px 4px', minWidth: 820 }}>
          <thead>
            <tr>
              <th style={{ ...tete, width: 76, textAlign: 'left' }}>Année</th>
              {INDICATEURS.map((i) => [
                <th key={i.k} style={{ ...tete, width: 100, textTransform: 'none', letterSpacing: 0, fontSize: '11.5px' }}>{i.fr}</th>,
                i.k === 'resilMb' && <th key="raison" style={{ ...tete, width: 170, textTransform: 'none', letterSpacing: 0, fontSize: '11.5px' }}
                  title="Écrite dans le DIP sous « Résiliés par membres » quand elle est remplie. Une raison de la liste est traduite dans le DIP en néerlandais.">Raison des résiliations</th>,
              ])}
              <th style={{ width: 24 }} />
            </tr>
          </thead>
          <tbody>
            {r.annees.map((a, i) => (
              <tr key={i}>
                <td><input style={{ ...cell, fontWeight: 400 }} inputMode="numeric" value={a.an} onChange={(e) => majAn(i, { an: chiffres(e.target.value) })} /></td>
                {INDICATEURS.map((ind) => [
                  <td key={ind.k}><input style={cell} inputMode="numeric" value={a[ind.k]} placeholder="0" onChange={(e) => majAn(i, { [ind.k]: chiffres(e.target.value) })} /></td>,
                  ind.k === 'resilMb' && <td key="raison"><input style={{ ...cell, textAlign: 'left' }} list="crm-raisons-resil" value={a.resilRaison ?? ''} placeholder="—" maxLength={120}
                    onChange={(e) => majAn(i, { resilRaison: e.target.value })} /></td>,
                ])}
                <td><button type="button" title="Retirer cette année" onClick={() => setR((x) => ({ ...x, annees: x.annees.filter((_, j) => j !== i) }))}
                  style={{ border: 'none', background: 'none', color: '#7A736A', cursor: 'pointer', fontSize: '13px' }}>✕</button></td>
              </tr>
            ))}
          </tbody>
        </table>
        <datalist id="crm-raisons-resil">{RAISONS_RESIL.map((x) => <option key={x.fr} value={x.fr} />)}</datalist>
      </div>

      <div style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '10px 14px', borderTop: '1px solid rgba(34,34,34,.08)' }}>
        <button onClick={() => void enregistrer()} disabled={busy || !modifie}
          style={{ border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '9px 16px', fontSize: '13px', fontWeight: 400, fontFamily: FONT, cursor: busy || !modifie ? 'default' : 'pointer', opacity: busy || !modifie ? 0.5 : 1 }}>
          {busy ? 'Enregistrement…' : 'Enregistrer le tableau'}
        </button>
        {enBase && modifie && <button style={{ ...bouton, padding: '9px 14px' }} onClick={() => setR(enBase)}>Annuler</button>}
        {msg && <span style={{ fontSize: '12.5px', fontWeight: 400, color: msg.startsWith('✓') ? '#1A6629' : '#9B2C2C' }}>{msg}</span>}
      </div>
    </div>
  )
}
