import { useEffect, useState } from 'react'
import { lireBaux, type Bail } from './api'
import FrDateInput from './FrDateInput'

/* Fiche d'un emplacement → « Bail commercial » (client, 7 nov. 2026 : maquette 15, « Échéances des baux »).
 * Saisi une fois : prise d'effet, durée, loyer, préavis, indexation. Les dates de la loi de 1951
 * (triennats, renouvellement, fin, indexation) sont CALCULÉES par le serveur et montrées ici et dans
 * Développement → Réseau → Échéances des baux. Enregistré par le MÊME « Enregistrer » que la fiche
 * (`Emplacements.save` → `ecrireBail`). */

export type BailEd = { debut: string; dureeAns: string; loyer: string; preavisMois: string; indexation: boolean; prevenir: boolean; note: string; existait: boolean; modifie: boolean }

const SEC = '#5C5852', MUT = '#7A736A', AMBRE = '#8A6215', ROUGE = '#B3261E'
const champ: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: 'inherit', fontSize: 14, color: '#1C1A17', background: '#FBF9F5', border: '1px solid rgba(34,34,34,.12)', borderRadius: 8, padding: '9px 11px' }
const lab: React.CSSProperties = { display: 'block', fontSize: 12, color: SEC, fontWeight: 400, marginBottom: 5 }
export const dateBe = (iso: string) => (iso ? `${iso.slice(8, 10)}/${iso.slice(5, 7)}/${iso.slice(0, 4)}` : '')

export default function BlocBail(p: { oppId: number | undefined; valeur: BailEd | null; onChange: (v: BailEd) => void; aExploitant: boolean }) {
  const [bail, setBail] = useState<Bail | null | 'erreur' | 'lecture'>('lecture')
  useEffect(() => {
    if (p.oppId == null) { setBail(null); p.onChange({ debut: '', dureeAns: '9', loyer: '', preavisMois: '6', indexation: true, prevenir: true, note: '', existait: false, modifie: false }); return }
    void lireBaux().then((d) => {
      if (!d) { setBail('erreur'); return }
      const b = d.baux.find((x) => x.oppId === p.oppId) ?? null
      setBail(b)
      p.onChange(b
        ? { debut: b.debut, dureeAns: String(b.dureeAns), loyer: b.loyer != null ? String(Math.round(b.loyer)) : '', preavisMois: String(b.preavisMois), indexation: b.indexation, prevenir: b.prevenir, note: b.note, existait: true, modifie: false }
        : { debut: '', dureeAns: '9', loyer: '', preavisMois: '6', indexation: true, prevenir: true, note: '', existait: false, modifie: false })
    })
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [p.oppId])
  const v = p.valeur
  if (bail === 'lecture' || !v) return <div style={{ color: MUT, fontSize: 12.5 }}>Lecture du bail…</div>
  const maj = (patch: Partial<BailEd>) => p.onChange({ ...v, ...patch, modifie: true })
  const saved = bail && bail !== 'erreur' ? bail : null
  // les démarches à venir (congé, renouvellement, fin) et la prochaine indexation seulement
  const auj = new Date().toISOString().slice(0, 10)
  const futures = saved ? saved.echeances.filter((e) => e.date >= auj) : []
  const index1 = futures.find((e) => e.type === 'indexation')
  const aVenir = futures.filter((e) => e.type !== 'indexation' || e === index1).slice(0, 4)
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
        <span style={{ flex: 1, fontSize: 12, color: SEC, fontWeight: 400 }} title="Développement → Réseau → Échéances des baux : triennats, renouvellement et indexation calculés, alertes 6 mois et 1 mois avant">Bail commercial</span>
        {saved && !v.modifie && saved.demarche && <span style={{ fontSize: 11.5, color: saved.niveau === 'rouge' ? ROUGE : saved.niveau === 'ambre' ? AMBRE : MUT }}>{saved.demarche.faire}</span>}
      </div>
      {bail === 'erreur' && <div style={{ fontSize: 12, color: AMBRE }}>⚠ Le bail n’a pas pu être lu : ne le modifiez pas maintenant.</div>}
      <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
        <label style={{ flex: '1 1 150px' }}>
          <span style={lab}>Prise d’effet</span>
          <FrDateInput value={v.debut} onChange={(iso) => maj({ debut: iso })} style={champ} ariaLabel="Date de prise d’effet du bail" />
        </label>
        <label style={{ flex: '0 1 100px' }}>
          <span style={lab}>Durée (ans)</span>
          <input value={v.dureeAns} onChange={(e) => maj({ dureeAns: e.target.value.replace(/[^\d]/g, '').slice(0, 2) })} inputMode="numeric" style={champ} />
        </label>
        <label style={{ flex: '1 1 130px' }}>
          <span style={lab}>Loyer mensuel (€)</span>
          <input value={v.loyer} onChange={(e) => maj({ loyer: e.target.value.replace(/[^\d]/g, '') })} inputMode="numeric" placeholder="3400" style={champ} />
        </label>
        <label style={{ flex: '0 1 110px' }}>
          <span style={lab} title="Préavis du preneur pour mettre fin au bail à l’expiration d’un triennat (6 mois dans la loi de 1951)">Préavis (mois)</span>
          <input value={v.preavisMois} onChange={(e) => maj({ preavisMois: e.target.value.replace(/[^\d]/g, '').slice(0, 2) })} inputMode="numeric" style={champ} />
        </label>
      </div>
      <div style={{ display: 'flex', gap: 18, flexWrap: 'wrap' }}>
        <label style={{ display: 'inline-flex', alignItems: 'center', gap: 7, fontSize: 12.5 }}>
          <input type="checkbox" checked={v.indexation} onChange={(e) => maj({ indexation: e.target.checked })} /> Indexation annuelle du loyer
        </label>
        <label style={{ display: 'inline-flex', alignItems: 'center', gap: 7, fontSize: 12.5, opacity: p.aExploitant ? 1 : 0.55 }}
          title={p.aExploitant ? 'L’exploitant reçoit aussi les alertes 6 mois et 1 mois avant chaque échéance' : 'Renseignez l’e-mail de contact de l’exploitant (bloc Réseau) pour le prévenir'}>
          <input type="checkbox" checked={v.prevenir} disabled={!p.aExploitant} onChange={(e) => maj({ prevenir: e.target.checked })} /> Prévenir aussi l’exploitant
        </label>
      </div>
      {v.debut && saved && !v.modifie && aVenir.length > 0 && (
        <div style={{ background: '#FBF9F5', borderRadius: 8, padding: '8px 10px', display: 'flex', flexDirection: 'column', gap: 4 }}>
          {aVenir.map((e) => (
            <div key={e.cle} style={{ display: 'flex', gap: 10, fontSize: 12 }}>
              <span style={{ width: 78, flex: '0 0 auto', color: SEC }}>{dateBe(e.date)}</span>
              <span style={{ flex: 1 }}>{e.type === 'triennat' ? `${e.libelle} : ${e.faire}` : e.libelle}</span>
            </div>
          ))}
          <div style={{ fontSize: 11.5, color: MUT }}>Fin du bail le {dateBe(saved.fin)}</div>
        </div>
      )}
      {v.modifie && v.debut && <div style={{ fontSize: 12, color: MUT }}>Échéances recalculées à l’enregistrement.</div>}
      {v.existait && v.modifie && !v.debut && <div style={{ fontSize: 12, color: AMBRE }}>Sans date de prise d’effet, le bail sera retiré à l’enregistrement.</div>}
    </div>
  )
}
