import { useEffect, useState } from 'react'
import { lireBaux, type Bail, type Baux, type Reseau } from './api'
import { dateBe } from './BlocBail'

/* Développement → Réseau → « Échéances des baux » (client, 7 nov. 2026 : maquette 15 validée).
 * Une ligne par magasin ouvert, en travaux ou signé : la frise du bail (triennats, fin, où l'on en est),
 * la prochaine échéance, ce qu'il faut faire, le loyer. Tout est calculé par le serveur (`lib/baux.php`) ;
 * le bail se saisit sur la fiche de l'emplacement (un clic sur la ligne). */

const ENCRE = '#1C1A17', SEC = '#5C5852', MUT = '#7A736A', FILET = '#E6E0D8', AMBRE = '#7A5207', ROUGE = '#B3261E'
const COL = { nom: 200, proch: 150, faire: 210, loyer: 116 }
const th: React.CSSProperties = { fontSize: 10.5, letterSpacing: '.06em', textTransform: 'uppercase', color: MUT, fontWeight: 400, padding: '8px 10px', flex: '0 0 auto' }
const NIV = {
  rouge: { c: ROUGE, bg: '#F6E2E0' },
  ambre: { c: AMBRE, bg: '#F6E7CE' },
  neutre: { c: SEC, bg: '#EDE7DE' },
}

type Ligne = { oppId: number; nom: string; sous: string }

export default function VueBaux(p: { reseau: Reseau; onEmplacement: (oppId: number) => void }) {
  const [d, setD] = useState<Baux | null | 'erreur'>(null)
  useEffect(() => { void lireBaux().then((x) => setD(x ?? 'erreur')) }, [])
  if (d === null) return <div style={{ padding: 20, color: MUT }}>Lecture des baux…</div>
  if (d === 'erreur') return <div style={{ padding: 20, color: ROUGE }}>Les baux n’ont pas pu être lus. <button type="button" onClick={() => { setD(null); void lireBaux().then((x) => setD(x ?? 'erreur')) }} style={{ border: '1px solid #E6E0D8', background: '#fff', borderRadius: 8, padding: '6px 10px', fontFamily: 'inherit', cursor: 'pointer' }}>Réessayer</button></div>

  const parOpp = new Map(d.baux.map((b) => [b.oppId, b]))
  const r = p.reseau
  const lignes: Ligne[] = []
  const vu = new Set<number>()
  const ajouter = (oppId: number | null, nom: string, sous: string) => { if (oppId && !vu.has(oppId)) { vu.add(oppId); lignes.push({ oppId, nom, sous }) } }
  for (const o of r.ouverts) ajouter(o.oppId, o.ville || o.nom, 'ouvert')
  for (const o of r.travaux) ajouter(o.oppId, o.nom, 'en travaux')
  for (const o of r.signes) ajouter(o.oppId, o.nom, o.kind === 'dip' ? 'DIP signé' : 'signé')
  // un bail saisi sur un emplacement en prospection (local trouvé) : il a aussi sa ligne
  for (const o of r.prospection) if (parOpp.has(o.oppId)) ajouter(o.oppId, o.nom, 'prospection')
  // et tout autre bail saisi (emplacement hors des sections du Réseau)
  for (const b of d.baux) ajouter(b.oppId, b.lieu, '')
  const rang = (l: Ligne) => { const b = parOpp.get(l.oppId); return b?.demarche ? b.demarche.date : b ? '9998' : '9999' }
  lignes.sort((a, b) => rang(a).localeCompare(rang(b)) || a.nom.localeCompare(b.nom))
  const sixMois = d.baux.filter((b) => b.niveau !== 'neutre').length
  const sansBail = lignes.filter((l) => !parOpp.has(l.oppId)).length

  return (
    <div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap', marginBottom: 10 }}>
        {sixMois > 0 && <span style={{ fontSize: 12, color: ROUGE, background: '#F6E2E0', borderRadius: 6, padding: '4px 10px' }} title="Congé à donner, renouvellement à demander ou fin du bail dans les 6 mois">{sixMois} échéance{sixMois > 1 ? 's' : ''} dans les 6 mois</span>}
        {sansBail > 0 && <span style={{ fontSize: 12, color: AMBRE, background: '#F6E7CE', borderRadius: 6, padding: '4px 10px' }}>{sansBail} bail{sansBail > 1 ? 'x' : ''} à renseigner</span>}
        <span style={{ flex: 1 }} />
        {d.passe && <span style={{ fontSize: 11.5, color: MUT }} title="Alertes 6 mois et 1 mois avant chaque échéance (l’indexation : 1 mois), à l’équipe et à l’exploitant si sa case est cochée">Alertes vérifiées le {dateBe(d.passe.le.slice(0, 10))}</span>}
      </div>
      <div style={{ border: `1px solid ${FILET}`, borderRadius: 12, background: '#fff', overflowX: 'auto' }}>
        <div className="crm-bx-table" style={{ minWidth: 1100 }}>
          <div className="crm-bx-tete" style={{ display: 'flex', alignItems: 'center', borderBottom: `1px solid ${FILET}`, background: '#FBF9F5' }}>
            <span style={{ ...th, width: COL.nom }}>Magasin</span>
            <span style={{ ...th, flex: '1 1 auto' }} title="Prise d’effet → triennats → fin ; le rond = aujourd’hui">Bail</span>
            <span style={{ ...th, width: COL.proch }}>Prochaine</span>
            <span style={{ ...th, width: COL.faire }}>À faire</span>
            <span style={{ ...th, width: COL.loyer, textAlign: 'right' }}>Loyer / mois</span>
          </div>
          {lignes.length === 0 && <div style={{ padding: 14, color: MUT, fontSize: 13 }}>Aucun magasin ouvert, en travaux ou signé.</div>}
          {lignes.map((l) => <LigneBail key={l.oppId} l={l} b={parOpp.get(l.oppId) ?? null} onClick={() => p.onEmplacement(l.oppId)} />)}
        </div>
      </div>
    </div>
  )
}

function LigneBail(p: { l: Ligne; b: Bail | null; onClick: () => void }) {
  const { l, b } = p
  const niv = NIV[b?.niveau ?? 'neutre']
  const triennats = b ? b.echeances.filter((e) => e.type === 'triennat') : []
  // position d'une date sur la frise (0 = prise d'effet, 1 = fin)
  const pos = (iso: string) => {
    if (!b) return 0
    const t0 = Date.parse(b.debut), t1 = Date.parse(b.fin)
    return Math.max(0, Math.min(1, (Date.parse(iso) - t0) / Math.max(1, t1 - t0)))
  }
  return (
    <div onClick={p.onClick} title={b ? 'Ouvrir la fiche de l’emplacement (bloc « Bail commercial »)' : 'Renseigner le bail sur la fiche de l’emplacement'} className="crm-res-ligne crm-bx-ligne"
      style={{ display: 'flex', alignItems: 'center', padding: '12px 0', borderTop: '1px solid #EDE7DE', fontSize: 13, cursor: 'pointer', color: ENCRE }}>
      <span className="crm-bx-nom" style={{ width: COL.nom, flex: '0 0 auto', padding: '0 10px', minWidth: 0 }}>
        <div style={{ whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{l.nom}</div>
        <div style={{ fontSize: 11.5, color: MUT }}>{b ? (b.commence ? `depuis le ${dateBe(b.debut)}` : `effet au ${dateBe(b.debut)}`) : l.sous}</div>
      </span>
      <span className="crm-bx-frise" style={{ flex: '1 1 auto', padding: '0 14px', minWidth: 220 }}>
        {b ? (
          <span style={{ position: 'relative', display: 'block', height: 22 }}>
            <span style={{ position: 'absolute', left: 0, right: 0, top: 9, height: 4, borderRadius: 2, background: '#EDE7DE' }} />
            <span style={{ position: 'absolute', left: 0, top: 9, height: 4, borderRadius: 2, background: '#B8B2A8', width: `${b.ecoule * 100}%` }} />
            {triennats.map((t) => <span key={t.cle} title={t.libelle} style={{ position: 'absolute', left: `${pos(t.echeance) * 100}%`, top: 3, width: 2, height: 16, background: '#B8B2A8' }} />)}
            <span title={`Fin du bail : ${dateBe(b.fin)}`} style={{ position: 'absolute', right: 0, top: 3, width: 2, height: 16, background: '#8D1D2C' }} />
            <span title="Aujourd’hui" style={{ position: 'absolute', left: `${b.ecoule * 100}%`, top: 4, width: 14, height: 14, marginLeft: -7, borderRadius: '50%', background: '#fff', border: `2px solid ${niv.c}`, boxSizing: 'border-box' }} />
          </span>
        ) : <span style={{ fontSize: 12, color: AMBRE }}>Bail à renseigner sur la fiche de l’emplacement</span>}
      </span>
      <span className="crm-bx-proch" style={{ width: COL.proch, flex: '0 0 auto', padding: '0 10px', color: b ? niv.c : MUT }} title={b?.demarche?.libelle ?? ''}>
        {b?.demarche ? <>{dateBe(b.demarche.date)}<div style={{ fontSize: 11, color: MUT }}>{b.demarche.jours != null ? (b.demarche.jours === 0 ? 'aujourd’hui' : `dans ${b.demarche.jours} j`) : ''}</div></> : b ? 'bail terminé' : '—'}
      </span>
      <span className="crm-bx-faire" style={{ width: COL.faire, flex: '0 0 auto', padding: '0 10px' }}>
        {b?.demarche && <span title={b.demarche.libelle} style={{ display: 'block', width: COL.faire - 20, boxSizing: 'border-box', textAlign: 'center', fontSize: 11, borderRadius: 6, padding: '3px 6px', background: niv.bg, color: niv.c, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{b.demarche.faire}</span>}
        {b?.prochaine && b.prochaine.type === 'indexation' && b.prochaine.cle !== b.demarche?.cle && <div style={{ fontSize: 11, color: MUT, marginTop: 3, textAlign: 'center' }}>{b.prochaine.faire}</div>}
      </span>
      <span className="crm-bx-loyer" style={{ width: COL.loyer, flex: '0 0 auto', padding: '0 10px', textAlign: 'right', color: SEC, fontVariantNumeric: 'tabular-nums' }}>{b?.loyer != null ? `${Math.round(b.loyer).toLocaleString('fr-BE')} €` : '—'}</span>
    </div>
  )
}
