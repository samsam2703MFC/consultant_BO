/**
 * Les panneaux propres aux étapes après le DIP, dans l'assistant candidat franchisé (client, 12 déc. 2026 : « du DIP à
 * l'ouverture »). Ils LISENT et AGISSENT par les routes qui existent déjà — bail de l'emplacement (`/baux`), formation
 * (`/formation/suivi`, `/formation/envoyer`), examen et attestation (`/guides/etat`, `/examens/ouvrir`) — sans règle
 * nouvelle : les blocages de « Valider l'étape » restent ceux de la fiche (`bloque`).
 */
import { useEffect, useState } from 'react'
import type { Candidate } from './data'
import {
  envoyerLienFormation, lireBaux, lireEtatGuides, lireFormation, ouvrirExamen, suivreFormation, urlAttestationFormation, urlRapportFormation,
  type Bail, type FmtCandidat, type FmtSuivi, type GdEtat,
} from './api'
import { btnEtape, carteEtape, surtitreEtape } from './PanneauEtape'

const VERT = '#1A6629'
const ACCENT = '#8D1D2C'
const MUT = '#7A736A'
const LIGNE = '#e6e0d8'
const jma = (s?: string | null) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s ?? ''); return m ? `${m[3]}/${m[2]}/${m[1]}` : '' }
const badge = (ok: boolean | null, txt: string, w = 120): React.ReactNode => (
  <span style={{ width: w, flex: '0 0 auto', textAlign: 'center', fontSize: 11.5, borderRadius: 6, padding: '2px 0',
    background: ok === null ? '#EDE7DE' : ok ? '#E3EFE6' : '#F6EDEE', color: ok === null ? '#5C5852' : ok ? '#3f7a52' : ACCENT }}>{txt}</span>
)
const ligne: React.CSSProperties = { display: 'flex', alignItems: 'center', gap: 10, padding: '7px 0', borderTop: `1px solid ${LIGNE}`, fontSize: 13, flexWrap: 'wrap' }

/** Bail commercial de l'emplacement visé (saisi sur la fiche de l'emplacement, bloc « Bail commercial »). */
export function PanneauBail({ c }: { c: Candidate }) {
  const [b, setB] = useState<Bail | null | undefined>(undefined)
  useEffect(() => { let v = true; void lireBaux().then((r) => { if (v) setB(r ? r.baux.find((x) => x.oppId === c.oppId) ?? null : null) }); return () => { v = false } }, [c.name, c.oppId])
  return (
    <div style={carteEtape}>
      <div style={{ ...surtitreEtape, marginBottom: 6 }}>Bail commercial de l’emplacement</div>
      {b === undefined ? <div style={{ fontSize: 13, color: MUT }}>Lecture…</div>
        : !b ? <div style={{ fontSize: 13, color: MUT }}>{c.oppId ? 'Pas encore saisi : Emplacements → Éditer → « Bail commercial ».' : 'Le candidat n’est rattaché à aucun emplacement.'}</div>
          : (<>
            <div style={{ ...ligne, borderTop: 'none' }}><span style={{ flex: 1 }}>Prise d’effet</span>{badge(true, jma(b.debut))}</div>
            <div style={ligne}><span style={{ flex: 1 }}>Durée · fin</span>{badge(null, `${b.dureeAns} ans · ${jma(b.fin)}`, 160)}</div>
            {b.loyer != null && <div style={ligne}><span style={{ flex: 1 }}>Loyer mensuel</span>{badge(null, `${b.loyer.toLocaleString('fr-BE')} €`)}</div>}
            {b.demarche && <div style={ligne}><span style={{ flex: 1 }}>{b.demarche.libelle} — {b.demarche.faire}</span>{badge(b.niveau === 'neutre' ? null : false, jma(b.demarche.date))}</div>}
          </>)}
    </div>
  )
}

/** Formation : les blocs du candidat, leur formateur, leur validation ; les liens se renvoient d'ici. */
export function PanneauFormation({ nom, onFlash }: { nom: string; onFlash?: (ok: boolean, m: string) => void }) {
  const [s, setS] = useState<FmtSuivi | null | undefined>(undefined)
  const [busy, setBusy] = useState('')
  const relire = () => void lireFormation().then((r) => setS(r.d ?? null))
  useEffect(() => { setS(undefined); relire() }, [nom])   // eslint-disable-line react-hooks/exhaustive-deps
  const cand: FmtCandidat | undefined = s?.candidats.find((x) => x.nom === nom)
  const envoyer = async (p: { role: 'c'; prospect: string } | { role: 'f'; nom: string }, qui: string) => {
    setBusy(qui)
    const r = await envoyerLienFormation(p)
    setBusy('')
    onFlash?.(!!r.d?.ok, r.d?.ok ? `Lien envoyé à ${qui}.` : `Lien non envoyé : ${r.d?.error || r.erreur}`)
  }
  if (s === undefined) return <div style={carteEtape}><div style={{ fontSize: 13, color: MUT }}>Lecture de la formation…</div></div>
  if (!s) return <div style={carteEtape}><div style={{ fontSize: 13, color: ACCENT }}>La formation n’a pas pu être lue.</div></div>
  if (!cand) return (
    <div style={carteEtape}>
      <div style={{ ...surtitreEtape, marginBottom: 6 }}>Formation</div>
      <div style={{ fontSize: 13, color: MUT, marginBottom: 8 }}>Ce candidat n’est pas encore dans le suivi de formation.</div>
      <button type="button" style={btnEtape(true)} onClick={async () => { const r = await suivreFormation(nom); onFlash?.(!!r.d?.ok, r.d?.ok ? 'Candidat ajouté au suivi de formation.' : `Impossible : ${r.erreur}`); relire() }}>Suivre sa formation</button>
    </div>
  )
  const titre = (n: number) => s.blocs.find((b) => b.n === n)?.titre ?? `Bloc ${n}`
  const pct = cand.blocs.length ? Math.round((cand.valides / cand.blocs.length) * 100) : 0
  return (
    <div style={carteEtape}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', marginBottom: 8 }}>
        <span style={{ ...surtitreEtape, flex: 1 }}>Blocs de formation · {cand.valides} / {cand.blocs.length} validés</span>
        <button type="button" disabled={!!busy} style={btnEtape()} onClick={() => void envoyer({ role: 'c', prospect: nom }, nom)} title="Le lien de son application de formation">✉ Lien du candidat</button>
        <a href={urlRapportFormation(nom)} target="_blank" rel="noreferrer" style={{ ...btnEtape(), textDecoration: 'none' }}>Rapport PDF</a>
      </div>
      <div style={{ height: 6, background: '#EDE7DE', borderRadius: 3, overflow: 'hidden', marginBottom: 6 }}><div style={{ width: `${pct}%`, height: '100%', background: VERT }} /></div>
      {cand.blocs.map((b) => (
        <div key={b.n} style={ligne}>
          <span style={{ flex: '1 1 200px', minWidth: 0 }}>{b.n} · {titre(b.n)} — {b.formateur || <i style={{ color: MUT }}>formateur à désigner</i>}</span>
          {b.formateur && !b.valideLe && <button type="button" disabled={!!busy} style={{ ...btnEtape(), padding: '4px 9px', fontSize: 12 }} onClick={() => void envoyer({ role: 'f', nom: b.formateur }, b.formateur)}>✉ Relancer</button>}
          {badge(b.valideLe ? true : b.formateur ? false : null, b.valideLe ? `✓ ${jma(b.valideLe).slice(0, 5)}` : b.formateur ? 'à valider' : 'à désigner', 96)}
        </div>
      ))}
      <div style={{ fontSize: 12, color: MUT, marginTop: 8 }}>Formateurs et liens : Suivi candidat franchisé → Application mobile.</div>
    </div>
  )
}

/** Journée test & examen, puis ouverture : bloc 10, examen théorique, attestation, équipe (`/guides/etat`). */
export function PanneauExamen({ nom, ouverture = false, onFlash }: { nom: string; ouverture?: boolean; onFlash?: (ok: boolean, m: string) => void }) {
  const [e, setE] = useState<GdEtat | null | undefined>(undefined)
  const relire = () => void lireEtatGuides(nom).then((r) => setE(r.d ?? null))
  useEffect(() => { setE(undefined); relire() }, [nom])   // eslint-disable-line react-hooks/exhaustive-deps
  if (e === undefined) return <div style={carteEtape}><div style={{ fontSize: 13, color: MUT }}>Lecture…</div></div>
  if (!e) return <div style={carteEtape}><div style={{ fontSize: 13, color: ACCENT }}>L’état de la formation n’a pas pu être lu.</div></div>
  const th = e.theorique
  return (
    <div style={carteEtape}>
      <div style={{ ...surtitreEtape, marginBottom: 6 }}>{ouverture ? 'Avant l’ouverture' : 'Journée test & examen'}</div>
      {!ouverture && (<>
        <div style={{ ...ligne, borderTop: 'none' }}><span style={{ flex: 1 }}>Bloc 10 · mise en route et examen pratique</span>
          {badge(e.examen.valideLe ? e.examen.reussi : false, e.examen.valideLe ? (e.examen.reussi ? `✓ ${jma(e.examen.valideLe).slice(0, 5)}` : 'à refaire') : 'à valider')}</div>
        {th && th.banque && (
          <div style={ligne}><span style={{ flex: 1 }}>Examen théorique{th.ouvert && !th.reussi ? ` · essai ${th.essaisFaits}/${th.essais}` : ''}</span>
            {!th.ouvert && !th.reussi && <button type="button" style={{ ...btnEtape(true), padding: '4px 9px', fontSize: 12 }}
              onClick={async () => { const r = await ouvrirExamen(nom); onFlash?.(!!r.d?.ok, r.d?.ok ? 'Examen théorique ouvert dans l’application du candidat.' : `Impossible : ${r.erreur}`); relire() }}>Ouvrir l’examen</button>}
            {badge(th.reussi ? true : th.ouvert ? false : null, th.reussi ? `✓ ${jma(th.reussiLe).slice(0, 5)}` : th.ouvert ? 'en cours' : 'fermé')}</div>
        )}
      </>)}
      <div style={ouverture ? { ...ligne, borderTop: 'none' } : ligne}><span style={{ flex: 1 }}>Attestation de fin de formation{e.attestation.manque.length ? ` — ${e.attestation.manque.join(', ')}` : ''}</span>
        {e.attestation.complet && <a href={urlAttestationFormation(nom)} target="_blank" rel="noreferrer" style={{ ...btnEtape(), padding: '4px 9px', fontSize: 12, textDecoration: 'none' }}>PDF</a>}
        {badge(e.attestation.complet, e.attestation.complet ? '✓ délivrée' : 'pas encore')}</div>
      {ouverture && <div style={ligne}><span style={{ flex: 1 }}>Équipe formée (plans validés)</span>{badge(e.equipe.n > 0 && e.equipe.valides >= e.equipe.n, `${e.equipe.valides} / ${e.equipe.n}`)}</div>}
    </div>
  )
}
