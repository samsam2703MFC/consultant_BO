import { lazy, Suspense, useEffect, useRef, useState } from 'react'
import { lireReseau, type Opportunity, type Reseau, type ReseauValide, type ReseauPropose } from './api'
import { infoCp, useTableCp } from './cpBelgique'
import { keur } from './reseau'
import type { Estimation } from './moteurScouting'
const EtudePotentiel = lazy(() => import('./EtudePotentiel'))

/* Fiche d'un emplacement → « Réseau · annexe 6 du DIP » (client, 1er nov. 2026 : « une fenêtre de
 * validation du code postal et du CA potentiel par magasin, liée à la fiche de l'emplacement — ça
 * peut être la même »). La boutique du Cockpit qui exploite le lieu, le CA potentiel retenu et la
 * case « Valider pour le réseau » ; le code postal est celui de la fiche. Enregistré par le MÊME
 * « Enregistrer » que la fiche (`Emplacements.save` → `validerReseau`). */

export type ReseauEd = { storeId: string; potentiel: string; clients: string; proprietaire: string; contactEmail: string; contactTel: string; statut: string; valider: boolean; etaitValide: boolean; storeAvant: string; modifie: boolean }

const SEC = '#5C5852', MUT = '#7A736A', ACCENT = '#8D1D2C', AMBRE = '#8A6215', VERT = '#1A6629'
const champ: React.CSSProperties = { width: '100%', boxSizing: 'border-box', fontFamily: 'inherit', fontSize: 14, color: '#1C1A17', background: '#FBF9F5', border: '1px solid rgba(34,34,34,.12)', borderRadius: 10, padding: '9px 11px' }
const lab: React.CSSProperties = { display: 'block', fontSize: 12, color: SEC, fontWeight: 400, marginBottom: 5 }
const SOURCES_POT: Record<string, string> = { implantation: 'CA plan du dossier d’implantation', emplacement: 'CA prévu de la fiche' }
const dateFr = (s: string) => (s ? `${s.slice(8, 10)}/${s.slice(5, 7)}/${s.slice(0, 4)}` : '')

export default function BlocReseau(p: {
  opp: Partial<Opportunity>; storeInitial?: string; validerDefaut?: boolean; valeur: ReseauEd | null; onChange: (v: ReseauEd) => void
  /** Codes postaux de la zone de chalandise (telle qu'à l'écran, même pas encore enregistrée). */
  cps: string[]; aPreEtude: boolean
  /** Le PDF du Scouting devient la pré-étude de l'emplacement ; rend une erreur ou null. */
  onPreEtude: (f: File, est: Estimation) => Promise<string | null>
}) {
  const table = useTableCp()
  const [d, setD] = useState<Reseau | null | 'erreur'>(null)
  const [valide, setValide] = useState<ReseauValide | null>(null)
  const [propose, setPropose] = useState<ReseauPropose | null>(null)
  // « 🔎 Estimer » : la réponse rapide du Scouting sur la zone de chalandise
  const [est, setEst] = useState<Estimation | null>(null)
  const [estMsg, setEstMsg] = useState('')
  const [estCalc, setEstCalc] = useState(false)
  const [modale, setModale] = useState(false)
  const vivant = useRef(true)
  useEffect(() => () => { vivant.current = false }, [])
  const centre: [number, number] | null = p.opp.lat != null && p.opp.lng != null ? [Number(p.opp.lat), Number(p.opp.lng)] : null
  const estimer = async () => {
    setEstCalc(true); setEstMsg('Chargement du Scouting…'); setEst(null)
    try {
      const m = await import('./moteurScouting')
      const r = await m.etudierZone(p.cps, centre, (t) => vivant.current && setEstMsg(t))
      if (!vivant.current) return
      setEst(r.est); setEstMsg('')
      // le Scouting affine quelques secondes (distances par la route) : on relit
      let n = 0
      const t = window.setInterval(() => { const e2 = m.lireEstimation(r.sc, p.cps.length); if (e2 && vivant.current) setEst(e2); if (++n > 20 || !vivant.current) window.clearInterval(t) }, 1000)
    } catch (e) { if (vivant.current) setEstMsg(`⚠ ${(e as Error).message}`) }
    finally { if (vivant.current) setEstCalc(false) }
  }
  useEffect(() => {
    void lireReseau().then((r) => {
      setD(r ?? 'erreur')
      if (!r) return
      const id = p.opp.id
      const ligne = id ? [...r.ouverts, ...r.travaux, ...r.signes, ...r.prospection].find((x) => x.oppId === id) : undefined
      // boutique reliée ; à défaut, celle de la même ville qui n'est reliée à aucun autre emplacement
      const norm = (t: string) => t.split(/\s+[—–-]\s+|,/)[0].normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim()
      const fin = (t: string) => norm(t.split(/\s+[—–-]\s+/).pop() ?? '')
      const ville = norm(p.opp.city ?? '')
      const memeVille = ville ? r.ouverts.find((x) => x.id && !x.lie && (norm(x.ville) === ville || fin(x.nom) === ville))?.id ?? '' : ''
      const store = id ? r.ouverts.find((x) => x.oppId === id && x.id)?.id ?? memeVille : p.storeInitial ?? ''
      setValide(ligne?.valide ?? null); setPropose(ligne?.propose ?? null)
      const pot = ligne?.valide?.potentiel ?? ligne?.potentiel ?? null
      // ouverte depuis Réseau pour valider : la case est cochée d'office (le CP de la fiche doit exister)
      const cocher = !ligne?.valide && !!p.validerDefaut && !!(p.opp.postalCode ?? '').trim()
      p.onChange({ storeId: store, potentiel: pot ? String(Math.round(pot)) : '', clients: ligne?.clients ? String(ligne.clients) : '', proprietaire: ligne?.proprietaire ?? '', contactEmail: ligne?.contactEmail ?? '', contactTel: ligne?.contactTel ?? '', statut: id && r.hors?.includes(id) ? 'hors' : '', valider: !!ligne?.valide || cocher, etaitValide: !!ligne?.valide, storeAvant: id ? store : '', modifie: cocher || (!id && !!store) || (!!id && store !== (r.ouverts.find((x) => x.oppId === id && x.id)?.id ?? '')) })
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
  const exploitantCockpit = d.ouverts.find((x) => x.id && x.id === v.storeId)?.exploitant ?? ''
  const anRef = String(d.annees[d.annees.length - 1])
  const comparer = d.ouverts.filter((o) => (o.ans[anRef] ?? 0) > 0).map((o) => ({ nom: o.ville || o.nom, ca: o.ans[anRef] as number })).slice(0, 4)
  const peutEstimer = p.cps.length > 0 || !!centre
  // boutiques ouvertes : celles déjà reliées à un autre emplacement sont nommées
  const autres = new Map(d.ouverts.filter((o) => o.oppId && o.oppId !== p.opp.id && o.lie).map((o) => [o.id, o.oppId]))
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
        <span style={{ flex: 1, fontSize: 12, color: SEC, fontWeight: 400 }} title="Développement → Réseau, et l’annexe 6 du DIP">Réseau · annexe 6 du DIP</span>
        {valide && !v.modifie ? <span style={{ fontSize: 11.5, color: VERT, fontWeight: 400 }} title={`par ${valide.par}`}>✓ Validé le {dateFr(valide.le)}</span>
          : v.valider ? <span style={{ fontSize: 11.5, color: VERT, fontWeight: 400 }}>✓ Validé à l’enregistrement</span>
            : <span style={{ fontSize: 11.5, color: AMBRE, fontWeight: 400 }}>À valider</span>}
      </div>
      <label>
        <span style={lab}>Boutique du Cockpit</span>
        <select value={v.storeId} onChange={(e) => maj({ storeId: e.target.value })} style={champ}>
          <option value="">Aucune (pas encore ouverte)</option>
          {d.ouverts.filter((o) => o.id).map((o) => <option key={o.id} value={o.id}>{o.nom}{o.exploitant ? ` (${o.exploitant})` : ''}{autres.has(o.id) ? ' · reliée à un autre emplacement' : ''}</option>)}
        </select>
      </label>
      <label style={{ display: 'inline-flex', alignItems: 'center', gap: 7, fontSize: 12.5 }} title="Le statut dans le Réseau est le Type de la fiche (Ouvert, En travaux, Signé, Prospection) ; une boutique du Cockpit reliée la range parmi les ouverts.">
        <input type="checkbox" checked={v.statut === 'hors'} onChange={(e) => maj({ statut: e.target.checked ? 'hors' : '' })} />
        Hors du réseau (pas affiché dans Réseau ni dans l’annexe 6)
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
          <span style={{ fontSize: 12.5, color: SEC, flex: 1 }}>{potNum ? keur(potNum) : ''}</span>
          <button type="button" onClick={() => void estimer()} disabled={estCalc || !peutEstimer}
            title={peutEstimer ? `Étude de faisabilité (Scouting) sur ${p.cps.length ? `la zone de chalandise (${p.cps.length} codes postaux)` : 'le rayon autour du lieu'}` : 'Tracez la zone de chalandise ou situez le lieu'}
            style={{ border: 0, background: ACCENT, color: '#fff', borderRadius: 8, padding: '7px 11px', fontSize: 12.5, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap', opacity: estCalc || !peutEstimer ? 0.6 : 1 }}>{estCalc ? '…' : '🔎 Estimer (Scouting)'}</button>
        </span>
      </label>
      {(est || estMsg) && (
        <div style={{ background: '#FBF9F5', borderRadius: 10, padding: '10px 12px', marginTop: -4 }}>
          {!est ? <div style={{ fontSize: 12, color: estMsg.startsWith('⚠') ? '#B42318' : MUT }}>{estMsg}</div> : <>
            <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
              <span style={{ fontWeight: 400, fontSize: 13 }} title={`${Math.round(est.caTtc).toLocaleString('fr-BE')} € TTC ; HT = TTC ÷ 1,06`}>Scouting : {keur(est.caHt)} HT / an</span>
              <span style={{ fontSize: 11, fontWeight: 400, borderRadius: 6, padding: '2px 7px', background: est.bloque ? '#FBE4E2' : est.score >= 55 ? '#E3F1E6' : '#FBEBD9', color: est.bloque ? '#B42318' : est.score >= 55 ? VERT : AMBRE }}>score {est.score}</span>
              <span style={{ flex: 1 }} />
              <button type="button" onClick={() => maj({ potentiel: String(Math.round(est.caHt / 1000) * 1000) })} style={{ border: 0, background: '#fff', borderRadius: 7, padding: '4px 9px', fontSize: 12, cursor: 'pointer', fontFamily: 'inherit' }}>↙ Utiliser</button>
            </div>
            <div style={{ fontSize: 11.5, color: MUT, marginTop: 4 }}>{est.codes ? `Zone de chalandise · ${est.codes} codes postaux` : 'Rayon autour du lieu'} · {Math.round(est.hh).toLocaleString('fr-BE')} ménages · {est.n} boulangerie{est.n > 1 ? 's' : ''}{est.forts ? ` (${est.forts} fortes)` : ''} · emprise {(est.emprise * 100).toLocaleString('fr-BE', { maximumFractionDigits: 1 })} %</div>
            <div style={{ display: 'flex', gap: 8, marginTop: 8 }}>
              <button type="button" onClick={() => setModale(true)} style={{ border: 0, background: '#EDE7DE', borderRadius: 8, padding: '6px 10px', fontSize: 12, cursor: 'pointer', fontFamily: 'inherit' }}>⤢ Voir l’étude</button>
              <button type="button" onClick={() => setModale(true)} style={{ border: 0, background: '#EDE7DE', borderRadius: 8, padding: '6px 10px', fontSize: 12, cursor: 'pointer', fontFamily: 'inherit' }}>📄 Créer la pré-étude (PDF)</button>
            </div>
          </>}
        </div>
      )}
      {propose?.potentiel != null && Math.round(propose.potentiel) !== Math.round(potNum ?? -1) && (
        <div style={{ fontSize: 12, color: MUT, marginTop: -6 }}>Proposé : {Math.round(propose.potentiel).toLocaleString('fr-BE')} €{propose.potSource ? ` (${SOURCES_POT[propose.potSource]})` : ''}
          <button type="button" onClick={() => maj({ potentiel: String(Math.round(propose.potentiel as number)) })} style={{ border: 'none', background: 'none', color: ACCENT, padding: 0, marginLeft: 6, cursor: 'pointer', font: 'inherit', fontWeight: 400 }}>↙ reprendre</button></div>
      )}
      <label>
        <span style={lab} title="Estimation : le Cockpit ne connaît pas les clients uniques. Sert au taux de pénétration de la zone (écran Réseau).">Clients uniques par mois (estimation)</span>
        <input value={v.clients} onChange={(e) => maj({ clients: e.target.value.replace(/[^\d]/g, '') })} inputMode="numeric" placeholder="à chiffrer" style={{ ...champ, width: 170 }} />
      </label>
      <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
        <label style={{ flex: '1 1 200px' }}>
          <span style={lab} title="Annexe 6 du DIP et écran Réseau : la société ou la personne qui exploite le magasin">Propriétaire / exploitant</span>
          <input value={v.proprietaire} onChange={(e) => maj({ proprietaire: e.target.value })} placeholder={exploitantCockpit || 'Nom de la société ou de la personne'} style={champ} />
        </label>
        <label style={{ flex: '1 1 200px' }}>
          <span style={lab}>E-mail de contact</span>
          <input type="email" value={v.contactEmail} onChange={(e) => maj({ contactEmail: e.target.value.trim() })} placeholder="contact@…" style={champ} />
        </label>
        <label style={{ flex: '1 1 160px' }}>
          <span style={lab} title="Fiche candidat → « Appels aux franchisés » : le candidat reçoit ce numéro, le franchisé un SMS">Téléphone (mobile)</span>
          <input type="tel" value={v.contactTel} onChange={(e) => maj({ contactTel: e.target.value })} placeholder="0476 12 34 56" style={champ} />
        </label>
      </div>
      {v.contactEmail && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v.contactEmail) && <div style={{ fontSize: 12, color: AMBRE, marginTop: -6 }}>⚠ E-mail de contact illisible : il ne sera pas enregistré.</div>}
      <label style={{ display: 'inline-flex', alignItems: 'center', gap: 8, fontSize: 13 }} title="Le code postal et le CA potentiel ci-dessus font foi à l’écran Réseau et dans l’annexe 6 du DIP">
        <input type="checkbox" checked={v.valider} disabled={!cp} onChange={(e) => { maj({ valider: e.target.checked }); if (e.target.checked && !p.aPreEtude && peutEstimer) setModale(true) }} /> Valider le code postal et le CA potentiel pour le réseau
      </label>
      {modale && (
        <Suspense fallback={null}>
          <EtudePotentiel lieu={(p.opp.city ?? '').trim() || 'Emplacement'} cps={p.cps} centre={centre} caFiche={potNum} comparer={comparer} aDejaPreEtude={p.aPreEtude}
            onUtiliser={(ca) => maj({ potentiel: String(ca) })} onPreEtude={p.onPreEtude} onFermer={() => setModale(false)} />
        </Suspense>
      )}
    </div>
  )
}
