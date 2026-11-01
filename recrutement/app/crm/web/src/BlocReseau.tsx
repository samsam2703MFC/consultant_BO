import { useEffect, useState } from 'react'
import { lireReseau, type Opportunity, type Reseau, type ReseauValide, type ReseauPropose } from './api'
import { infoCp, useTableCp } from './cpBelgique'
import { keur } from './reseau'

/* Fiche d'un emplacement → « Réseau · annexe 6 du DIP » (client, 1er nov. 2026 : « une fenêtre de
 * validation du code postal et du CA potentiel par magasin, liée à la fiche de l'emplacement — ça
 * peut être la même »). La boutique du Cockpit qui exploite le lieu, le CA potentiel retenu et la
 * case « Valider pour le réseau » ; le code postal est celui de la fiche. Enregistré par le MÊME
 * « Enregistrer » que la fiche (`Emplacements.save` → `validerReseau`). */

export type ReseauEd = { storeId: string; potentiel: string; valider: boolean; etaitValide: boolean; storeAvant: string; modifie: boolean }

const SEC = '#5A5A5F', MUT = '#86868B', ACCENT = '#8D1D2C', AMBRE = '#8A6215', VERT = '#1A6629'
const champ: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: 'inherit', fontSize: 14, color: '#1D1D1F', background: '#F8F8FA', border: '1px solid rgba(60,60,67,.12)', borderRadius: 10, padding: '9px 11px' }
const lab: React.CSSProperties = { display: 'block', fontSize: 12, color: SEC, fontWeight: 500, marginBottom: 5 }
const SOURCES_POT: Record<string, string> = { implantation: 'CA plan du dossier d’implantation', emplacement: 'CA prévu de la fiche' }
const dateFr = (s: string) => (s ? `${s.slice(8, 10)}/${s.slice(5, 7)}/${s.slice(0, 4)}` : '')

export default function BlocReseau(p: { opp: Partial<Opportunity>; storeInitial?: string; validerDefaut?: boolean; valeur: ReseauEd | null; onChange: (v: ReseauEd) => void }) {
  const table = useTableCp()
  const [d, setD] = useState<Reseau | null | 'erreur'>(null)
  const [valide, setValide] = useState<ReseauValide | null>(null)
  const [propose, setPropose] = useState<ReseauPropose | null>(null)
  useEffect(() => {
    void lireReseau().then((r) => {
      setD(r ?? 'erreur')
      if (!r) return
      const id = p.opp.id
      const ligne = id ? [...r.ouverts, ...r.ouverture, ...r.recherche].find((x) => x.oppId === id) : undefined
      // boutique reliée ; à défaut, celle de la même ville qui n'est reliée à aucun autre emplacement
      const norm = (t: string) => t.split(/\s+[—–-]\s+|,/)[0].normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim()
      const fin = (t: string) => norm(t.split(/\s+[—–-]\s+/).pop() ?? '')
      const ville = norm(p.opp.city ?? '')
      const memeVille = ville ? r.ouverts.find((x) => !x.lie && (norm(x.ville) === ville || fin(x.nom) === ville))?.id ?? '' : ''
      const store = id ? r.ouverts.find((x) => x.oppId === id)?.id ?? memeVille : p.storeInitial ?? ''
      setValide(ligne?.valide ?? null); setPropose(ligne?.propose ?? null)
      const pot = ligne?.valide?.potentiel ?? ligne?.potentiel ?? null
      // ouverte depuis Réseau pour valider : la case est cochée d'office (le CP de la fiche doit exister)
      const cocher = !ligne?.valide && !!p.validerDefaut && !!(p.opp.postalCode ?? '').trim()
      p.onChange({ storeId: store, potentiel: pot ? String(Math.round(pot)) : '', valider: !!ligne?.valide || cocher, etaitValide: !!ligne?.valide, storeAvant: id ? store : '', modifie: cocher || (!id && !!store) || (!!id && store !== (r.ouverts.find((x) => x.oppId === id)?.id ?? '')) })
    })
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [p.opp.id])
  const v = p.valeur
  const maj = (patch: Partial<ReseauEd>) => v && p.onChange({ ...v, ...patch, modifie: true })
  if (d === null || !v) return <div style={{ color: MUT, fontSize: 12.5 }}>Lecture du réseau…</div>
  if (d === 'erreur') return <div style={{ color: AMBRE, fontSize: 12.5 }}>Le réseau n’a pas pu être lu (Cockpit) : la validation se fera plus tard.</div>
  const cp = (p.opp.postalCode ?? '').trim()
  const info = infoCp(table, cp)
  const potNum = v.potentiel.trim() ? Number(v.potentiel) : null
  // boutiques ouvertes : celles déjà reliées à un autre emplacement sont nommées
  const autres = new Map(d.ouverts.filter((o) => o.oppId && o.oppId !== p.opp.id && o.lie).map((o) => [o.id, o.oppId]))
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
        <span style={{ flex: 1, fontSize: 12, color: SEC, fontWeight: 600 }} title="Développement → Réseau, et l’annexe 6 du DIP">Réseau · annexe 6 du DIP</span>
        {valide && !v.modifie ? <span style={{ fontSize: 11.5, color: VERT, fontWeight: 600 }} title={`par ${valide.par}`}>✓ Validé le {dateFr(valide.le)}</span>
          : v.valider ? <span style={{ fontSize: 11.5, color: VERT, fontWeight: 600 }}>✓ Validé à l’enregistrement</span>
            : <span style={{ fontSize: 11.5, color: AMBRE, fontWeight: 600 }}>À valider</span>}
      </div>
      <label>
        <span style={lab}>Boutique du Cockpit</span>
        <select value={v.storeId} onChange={(e) => maj({ storeId: e.target.value })} style={champ}>
          <option value="">Aucune (pas encore ouverte)</option>
          {d.ouverts.map((o) => <option key={o.id} value={o.id}>{o.nom}{o.exploitant ? ` (${o.exploitant})` : ''}{autres.has(o.id) ? ' · reliée à un autre emplacement' : ''}</option>)}
        </select>
      </label>
      <div style={{ fontSize: 12.5 }}>
        <span style={lab}>Code postal</span>
        {cp ? <span>{cp}{info ? ` · ${info.commune} · ${info.province}` : ''}{!info && <span style={{ color: AMBRE }}> · ⚠ inconnu de la liste bpost</span>}</span>
          : <span style={{ color: AMBRE }}>⚠ À renseigner (champ « Code postal » de la fiche)</span>}
      </div>
      <label>
        <span style={lab}>CA potentiel (€ HT par an)</span>
        <span style={{ display: 'flex', gap: 10, alignItems: 'center' }}>
          <input value={v.potentiel} onChange={(e) => maj({ potentiel: e.target.value.replace(/[^\d]/g, '') })} inputMode="numeric" placeholder="640000" style={{ ...champ, width: 170 }} />
          <span style={{ fontSize: 12.5, color: SEC }}>{potNum ? keur(potNum) : ''}</span>
        </span>
      </label>
      {propose?.potentiel != null && Math.round(propose.potentiel) !== Math.round(potNum ?? -1) && (
        <div style={{ fontSize: 12, color: MUT, marginTop: -6 }}>Proposé : {Math.round(propose.potentiel).toLocaleString('fr-BE')} €{propose.potSource ? ` (${SOURCES_POT[propose.potSource]})` : ''}
          <button type="button" onClick={() => maj({ potentiel: String(Math.round(propose.potentiel as number)) })} style={{ border: 'none', background: 'none', color: ACCENT, padding: 0, marginLeft: 6, cursor: 'pointer', font: 'inherit', fontWeight: 600 }}>↙ reprendre</button></div>
      )}
      <label style={{ display: 'inline-flex', alignItems: 'center', gap: 8, fontSize: 13 }} title="Le code postal et le CA potentiel ci-dessus font foi à l’écran Réseau et dans l’annexe 6 du DIP">
        <input type="checkbox" checked={v.valider} disabled={!cp} onChange={(e) => maj({ valider: e.target.checked })} /> Valider le code postal et le CA potentiel pour le réseau
      </label>
    </div>
  )
}
