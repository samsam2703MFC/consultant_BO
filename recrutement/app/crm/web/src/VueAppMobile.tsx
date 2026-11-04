/**
 * Suivi Candidat Franchisé → Application mobile (client, 4 nov. 2026 : « dans le rail, Application
 * mobile, avec un tableau des candidats, lien + QR code ; le lien pour chaque formateur désigné, avec
 * le QR code et leur avancement ; un clic = le rapport complet des formations et compétences acquises
 * en PDF, avec la signature de chaque module et les photos » ; « ajouter l'e-mail, un lien par
 * formateur » ; maquette validée).
 *
 * Une ligne par candidat suivi (étape « Signature » atteinte, ou ajouté ici) : le lien de SON
 * application (copier, ✉ envoyer, QR), l'avancement (blocs validés / 10), les formateurs (dépliés),
 * le rapport PDF. Chaque bloc : son formateur — un NOM retenu pour ce candidat (la variable
 * `formateur_<n>` du Guide des formations : le guide imprimé dit le même nom) — son e-mail, SON lien
 * (un lien par formateur, pour tous ses blocs et tous ses candidats), le QR, l'état de la validation.
 * Règles serveur : api/lib/formation.php.
 */
import { Fragment, useEffect, useMemo, useState } from 'react'
import { createPortal } from 'react-dom'
import qrcode from 'qrcode-generator'
import {
  ecrireReferentielFormation, envoyerLienFormation, lireFormation, lireReferentielFormation, nouveauLienFormation, poserFormateur, rouvrirBlocFormation,
  suivreFormation, urlAttestationFormation, urlRapportFormation, type FmtCandidat, type FmtPhase, type FmtReferentiel, type FmtSuivi,
} from './api'
import type { Candidate } from './data'

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const MUT = '#86868B'
const SEC = '#5A5A5F'
const LIGNE = 'rgba(60,60,67,.1)'
const GRIS = '#F2F2F7'

const btn: React.CSSProperties = { border: '0.5px solid transparent', background: GRIS, color: '#1D1D1F', borderRadius: 6, padding: '4px 10px', fontSize: 12.5, fontWeight: 500, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }
const champ: React.CSSProperties = { border: `0.5px solid ${LIGNE}`, borderRadius: 6, padding: '5px 8px', fontSize: 13, fontFamily: 'inherit', background: '#fff', minWidth: 0, width: '100%' }
const dateCourte = (d: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(d || ''); return m ? `${m[3]}/${m[2]}/${m[1]}` : '' }

/** Le QR code d'une adresse, en SVG (dessiné dans le navigateur : rien ne part ailleurs). */
function Qr({ url, taille }: { url: string; taille: number }) {
  const svg = useMemo(() => {
    const q = qrcode(0, 'M'); q.addData(url); q.make()
    return q.createSvgTag({ cellSize: 4, margin: 2, scalable: true })
  }, [url])
  return <span style={{ display: 'block', width: taille, height: taille, background: '#fff' }} dangerouslySetInnerHTML={{ __html: svg.replace('<svg ', `<svg width="${taille}" height="${taille}" `) }} />
}

type Grand = { url: string; titre: string; sous: string; nouveau: () => void }

/** Couleur de chaque phase (puces, bandes) — la même partout dans l'écran. */
export const PHASE_COUL: Record<FmtPhase, { bg: string; fg: string; titre: string; sous: string }> = {
  pre: { bg: '#EAF0FA', fg: '#2457A6', titre: 'Pré-ouverture', sous: 'avant l’ouverture · droit d’entrée' },
  ouv: { bg: '#F8E9EB', fg: ACCENT, titre: 'Ouverture', sous: 'six premières semaines · garant d’ouverture (art. 4.5)' },
  con: { bg: '#E7F1E8', fg: VERT, titre: 'Continu', sous: 'après l’ouverture · redevance d’assistance' },
}
const PHASES: FmtPhase[] = ['pre', 'ouv', 'con']

/** Interrupteur 46 × 27 (la forme ronde est permise pour les interrupteurs). */
function Interrupteur({ on, onClick, titre }: { on: boolean; onClick: () => void; titre: string }) {
  return (
    <button role="switch" aria-checked={on} title={titre} onClick={onClick}
      style={{ width: 46, height: 27, borderRadius: 14, border: 0, padding: 0, position: 'relative', cursor: 'pointer', background: on ? ACCENT : '#E5E5EA', flex: '0 0 auto' }}>
      <i style={{ position: 'absolute', top: 3, left: on ? 22 : 3, width: 21, height: 21, borderRadius: '50%', background: '#fff', boxShadow: '0 1px 2px rgba(0,0,0,.2)', transition: 'left .15s' }} />
    </button>
  )
}

/** Les noms des 5 pôles (FR / NL) et le repère du réseau tracé en pointillés sur les graphiques. */
function ReglagePoles({ r, onFlash, onR }: { r: FmtReferentiel; onFlash: (ok: boolean, msg: string) => void; onR: (x: FmtReferentiel) => void }) {
  const [noms, setNoms] = useState(r.nomsPoles.map((p) => ({ ...p })))
  const [repere, setRepere] = useState(String(r.repere))
  const [envoi, setEnvoi] = useState(false)
  const enregistrer = async () => {
    setEnvoi(true)
    const x = await ecrireReferentielFormation({}, { nomsPoles: noms, repere: Number(repere) || 0 })
    setEnvoi(false)
    if (x.d) { onR(x.d); onFlash(true, 'Pôles enregistrés.') } else onFlash(false, `Enregistrement impossible : ${x.erreur}`)
  }
  return (
    <div style={{ border: `0.5px solid ${LIGNE}`, borderRadius: 10, padding: '12px 14px', marginBottom: 12, background: '#FBFBFD' }}>
      <div style={{ display: 'grid', gridTemplateColumns: '28px 1fr 1fr', gap: 6, alignItems: 'center', maxWidth: 720 }}>
        <span /><span style={{ fontSize: 12, color: MUT }}>Pôle (français)</span><span style={{ fontSize: 12, color: MUT }}>Pôle (néerlandais)</span>
        {noms.map((p, i) => (
          <Fragment key={i}>
            <span style={{ fontSize: 12.5, color: SEC }}>{i + 1}.</span>
            <input style={champ} value={p.fr} onChange={(e) => setNoms((n) => n.map((x, k) => (k === i ? { ...x, fr: e.target.value } : x)))} />
            <input style={champ} value={p.nl} onChange={(e) => setNoms((n) => n.map((x, k) => (k === i ? { ...x, nl: e.target.value } : x)))} />
          </Fragment>
        ))}
      </div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginTop: 10 }}>
        <span style={{ fontSize: 12.5, color: SEC }} title="Tracé en pointillés sur les graphiques « spider » du rapport et de l’attestation">Repère du réseau</span>
        <select style={{ ...champ, width: 110 }} value={repere} onChange={(e) => setRepere(e.target.value)}>
          <option value="0">aucun</option>
          {[3, 3.5, 4, 4.5].map((v) => <option key={v} value={String(v)}>{String(v).replace('.', ',')} / 5</option>)}
        </select>
        <button style={{ ...btn, background: ACCENT, color: '#fff', marginLeft: 'auto' }} disabled={envoi} onClick={enregistrer}>{envoi ? 'Enregistrement…' : 'Enregistrer'}</button>
      </div>
    </div>
  )
}

/**
 * Onglet « Compétences » (client, 4 nov. 2026 : « si elles sont pré-ouverture, à l'ouverture ou en continu » ;
 * « réussi ou pas, et si c'est bloquant ou pas » ; « finition, respect de la fiche technique, rapidité, propreté —
 * les 5 pôles à noter » ; maquettes validées) : chaque compétence du référentiel, sa PHASE, BLOQUANTE pour
 * l'attestation ou non, NOTÉE SUR LES 5 PÔLES ou non. Enregistré au clic (réglage formation_referentiel) ;
 * « ⚙ Les 5 pôles » règle leurs noms (FR / NL) et le repère du réseau des graphiques. « ↺ » = référentiel.
 */
function Competences({ onFlash, onMaj }: { onFlash: (ok: boolean, msg: string) => void; onMaj: () => void }) {
  const [r, setR] = useState<FmtReferentiel | null>(null)
  const [erreur, setErreur] = useState('')
  const [filtre, setFiltre] = useState<FmtPhase | ''>('')
  const [q, setQ] = useState('')
  const lire = async () => { const x = await lireReferentielFormation(); if (x.d) { setR(x.d); setErreur('') } else setErreur(x.erreur) }
  useEffect(() => { lire() }, [])
  const [reglage, setReglage] = useState(false)
  const poser = async (id: string, v: { phase?: FmtPhase; bloq?: boolean; poles?: boolean }) => {
    const x = await ecrireReferentielFormation({ [id]: v })
    if (x.d) { setR(x.d); onMaj() } else onFlash(false, `Enregistrement impossible : ${x.erreur}`)
  }
  if (!r) return <p style={{ color: erreur ? ACCENT : MUT, fontSize: 14 }}>{erreur ? <>Le référentiel n’a pas pu être lu ({erreur}). <button style={btn} onClick={lire}>Réessayer</button></> : 'Lecture…'}</p>
  const tous = r.blocs.flatMap((b) => b.items.map((it) => ({ ...it, bloc: b })))
  const f = q.trim().toLowerCase()
  const vus = tous.filter((it) => (!filtre || it.phase === filtre) && (!f || `${it.fr} ${it.fo} ${it.bloc.fr}`.toLowerCase().includes(f)))
  const nb = (p: FmtPhase) => tous.filter((it) => it.phase === p).length
  const exporter = () => {
    const l = [['Compétence', 'Code', 'Bloc', 'Formateur (rôle)', 'Phase', 'Bloquante', 'Notée sur les 5 pôles'].join(';')]
    for (const it of vus) l.push([it.fr, it.fo, `${it.bloc.n}. ${it.bloc.fr}`, it.bloc.role, PHASE_COUL[it.phase].titre, it.bloq ? 'oui' : 'non', it.poles ? 'oui' : 'non'].map((x) => `"${String(x).replace(/"/g, '""')}"`).join(';'))
    const a = document.createElement('a')
    a.href = URL.createObjectURL(new Blob(['\ufeff' + l.join('\r\n')], { type: 'text/csv;charset=utf-8' }))
    a.download = 'competences-formation.csv'; a.click()
  }
  const puce = (on: boolean): React.CSSProperties => ({ ...btn, background: on ? '#1D1D1F' : GRIS, color: on ? '#fff' : '#1D1D1F' })
  return (
    <div>
      <div style={{ display: 'flex', gap: 6, alignItems: 'center', flexWrap: 'wrap', marginBottom: 10 }}>
        <button style={puce(!filtre)} onClick={() => setFiltre('')}>Toutes {tous.length}</button>
        {PHASES.map((p) => <button key={p} style={puce(filtre === p)} onClick={() => setFiltre(filtre === p ? '' : p)}>{PHASE_COUL[p].titre} {nb(p)}</button>)}
        <input placeholder="Rechercher" value={q} onChange={(e) => setQ(e.target.value)} style={{ ...champ, width: 200, marginLeft: 'auto' }} />
        <button style={{ ...btn, background: reglage ? '#1D1D1F' : GRIS, color: reglage ? '#fff' : '#1D1D1F' }} onClick={() => setReglage(!reglage)}>⚙ Les 5 pôles</button>
        <button style={btn} onClick={exporter}>⬇ Exporter</button>
      </div>
      {reglage && <ReglagePoles r={r} onFlash={onFlash} onR={setR} />}
      <div style={{ overflowX: 'auto' }}>
        <div style={{ minWidth: 980 }}>
          <div style={{ display: 'flex', gap: 12, padding: '6px 10px', fontSize: 12, color: MUT, borderBottom: `0.5px solid ${LIGNE}` }}>
            <span style={{ flex: '1 1 auto' }}>Compétence ou formation</span>
            <span style={{ width: 220, flex: '0 0 auto' }}>Bloc · formateur</span>
            <span style={{ width: 128, flex: '0 0 auto' }}>Phase</span>
            <span style={{ width: 150, flex: '0 0 auto' }} title="Une compétence bloquante doit être réussie pour l’attestation de fin de formation">Bloquante pour l’attestation</span>
            <span style={{ width: 190, flex: '0 0 auto' }} title={`Le formateur note de 1 à 5 : ${r.nomsPoles.map((p) => p.fr).join(', ')}`}>Notée sur les 5 pôles</span>
            <span style={{ width: 22, flex: '0 0 auto' }} />
          </div>
          {PHASES.map((p) => {
            const ls = vus.filter((it) => it.phase === p)
            if (!ls.length) return null
            return (
              <div key={p}>
                <div style={{ padding: '7px 10px', background: '#F8F8FA', fontSize: 12, fontWeight: 600, letterSpacing: '.04em', color: SEC, borderBottom: `0.5px solid ${LIGNE}` }}>
                  {PHASE_COUL[p].titre.toUpperCase()} <span style={{ fontWeight: 400 }}>· {PHASE_COUL[p].sous}</span>
                </div>
                {ls.map((it) => {
                  const modifie = it.phase !== it.phaseDefaut || it.bloq !== it.bloqDefaut || it.poles !== it.polesDefaut
                  return (
                    <div key={it.id} style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '7px 10px', borderBottom: `0.5px solid ${LIGNE}` }}>
                      <span style={{ flex: '1 1 auto', minWidth: 0, fontSize: 13.5 }}>{it.fr}<span style={{ display: 'block', fontSize: 11.5, color: MUT }}>{it.fo}{it.fo !== it.id ? ` · ${it.id}` : ''}</span></span>
                      <span style={{ width: 220, flex: '0 0 auto', fontSize: 13 }}>{it.bloc.n}. {it.bloc.fr}<span style={{ display: 'block', fontSize: 11.5, color: MUT }}>{it.bloc.role}</span></span>
                      <span style={{ width: 128, flex: '0 0 auto' }}>
                        <select value={it.phase} onChange={(e) => poser(it.id, { phase: e.target.value as FmtPhase })}
                          style={{ width: 120, border: 0, borderRadius: 5, padding: '4px 6px', fontSize: 12, fontWeight: 500, fontFamily: 'inherit', background: PHASE_COUL[it.phase].bg, color: PHASE_COUL[it.phase].fg, cursor: 'pointer' }}>
                          {PHASES.map((x) => <option key={x} value={x}>{PHASE_COUL[x].titre}</option>)}
                        </select>
                      </span>
                      <span style={{ width: 150, flex: '0 0 auto', display: 'flex', alignItems: 'center', gap: 8 }}>
                        <Interrupteur on={it.bloq} onClick={() => poser(it.id, { bloq: !it.bloq })} titre="Bloquante pour l’attestation" />
                        {!it.bloq && <span style={{ fontSize: 12, color: MUT }}>non bloquante</span>}
                      </span>
                      <span style={{ width: 190, flex: '0 0 auto', display: 'flex', alignItems: 'center', gap: 8 }}>
                        <Interrupteur on={it.poles} onClick={() => poser(it.id, { poles: !it.poles })} titre="Notée sur les 5 pôles" />
                        {!it.poles && <span style={{ fontSize: 12, color: MUT }}>réussi / pas réussi seulement</span>}
                      </span>
                      <span style={{ width: 22, flex: '0 0 auto' }}>
                        {modifie && <button title="Revenir au référentiel" onClick={() => poser(it.id, { phase: it.phaseDefaut, bloq: it.bloqDefaut, poles: it.polesDefaut })}
                          style={{ border: 0, background: 'none', cursor: 'pointer', color: SEC, fontSize: 14, padding: 0 }}>↺</button>}
                      </span>
                    </div>
                  )
                })}
              </div>
            )
          })}
          {!vus.length && <div style={{ padding: 18, color: MUT, fontSize: 13.5 }}>Aucune compétence ne correspond.</div>}
        </div>
      </div>
    </div>
  )
}

export default function VueAppMobile({ candidates, onFlash, onOuvrirFiche }: {
  candidates: Candidate[]
  onFlash: (ok: boolean, msg: string) => void
  onOuvrirFiche: (nom: string) => void
}) {
  const [d, setD] = useState<FmtSuivi | null>(null)
  const [erreur, setErreur] = useState('')
  const [ouverts, setOuverts] = useState<Set<string>>(new Set())
  const [grand, setGrand] = useState<Grand | null>(null)
  const [ajout, setAjout] = useState('')
  const [q, setQ] = useState('')
  const [onglet, setOnglet] = useState<'candidats' | 'competences'>('candidats')
  const lire = async () => {
    const r = await lireFormation()
    if (r.d) { setD(r.d); setErreur('') } else setErreur(r.erreur)
  }
  useEffect(() => { lire() }, [])
  useEffect(() => {
    if (!grand) return
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); setGrand(null) } }
    window.addEventListener('keydown', k, true)
    return () => window.removeEventListener('keydown', k, true)
  }, [grand])

  const copier = async (url: string) => {
    try { await navigator.clipboard.writeText(url); onFlash(true, 'Lien copié.') } catch { window.prompt('Copiez le lien :', url) }
  }
  const envoyer = async (p: Parameters<typeof envoyerLienFormation>[0], a: string) => {
    if (!a) { onFlash(false, p.role === 'f' ? 'Ajoutez d’abord l’e-mail du formateur.' : 'Ce candidat n’a pas d’e-mail sur sa fiche.'); return }
    if (!window.confirm(`Envoyer le lien de l’application à ${a} ?`)) return
    const r = await envoyerLienFormation(p)
    const raison = r.erreur === 'sans_smtp' ? 'e-mail non connecté (Paramètres → Intégrations)' : r.erreur === 'adresse' ? 'adresse illisible' : r.erreur
    onFlash(!!r.d?.ok, r.d?.ok ? `Lien envoyé à ${a}.` : `Envoi impossible : ${raison}.`)
  }
  const nouveau = async (p: Parameters<typeof nouveauLienFormation>[0], qui: string) => {
    if (!window.confirm(`Créer un nouveau lien pour ${qui} ? L’ancien lien et son QR code ne marcheront plus.`)) return
    const r = await nouveauLienFormation(p)
    if (!r.d?.ok) { onFlash(false, `Nouveau lien impossible : ${r.erreur}`); return }
    setGrand(null); await lire(); onFlash(true, 'Nouveau lien créé.')
  }
  const majFormateur = async (c: FmtCandidat, n: number, nom: string, email?: string) => {
    const r = await poserFormateur(c.nom, n, nom, email)
    if (!r.d?.ok) onFlash(false, r.erreur === 'email' ? 'E-mail illisible.' : `Enregistrement impossible : ${r.erreur}`)
    await lire()
  }
  const rouvrir = async (c: FmtCandidat, n: number) => {
    if (!window.confirm(`Rouvrir le bloc ${n} de ${c.nom} ? Sa validation et ses signatures sont retirées (les photos restent) : le formateur devra le valider à nouveau.`)) return
    const r = await rouvrirBlocFormation(c.nom, n)
    onFlash(!!r.d?.ok, r.d?.ok ? `Bloc ${n} rouvert.` : `Impossible : ${r.erreur}`)
    await lire()
  }
  const ajouter = async () => {
    if (!ajout) return
    const r = await suivreFormation(ajout)
    if (!r.d?.ok) { onFlash(false, `Ajout impossible : ${r.erreur}`); return }
    setOuverts((s) => new Set(s).add(ajout)); setAjout(''); await lire()
  }

  if (!d) {
    return (
      <div style={{ padding: '24px 4px' }}>
        <h1 style={{ margin: 0, fontSize: 24, fontWeight: 600 }}>Application mobile</h1>
        <p style={{ color: erreur ? ACCENT : MUT, fontSize: 14 }}>
          {erreur ? <>Le suivi de formation n’a pas pu être lu ({erreur}). <button style={btn} onClick={lire}>Réessayer</button></> : 'Lecture…'}
        </p>
      </div>
    )
  }
  const suivis = new Set(d.candidats.map((c) => c.nom))
  const ajoutables = candidates.filter((c) => !c.closed && !suivis.has(c.name)).map((c) => c.name).sort((a, b) => a.localeCompare(b, 'fr'))
  const filtre = q.trim().toLowerCase()
  const liste = d.candidats.filter((c) => !filtre || `${c.nom} ${c.zone}`.toLowerCase().includes(filtre))
  const connus = d.formateurs.map((f) => f.nom)
  const sansAdresse = !d.adresse

  return (
    <div style={{ padding: '8px 4px 40px' }}>
      <div style={{ display: 'flex', alignItems: 'flex-end', gap: 12, flexWrap: 'wrap', marginBottom: 14 }}>
        <div style={{ flex: '1 1 auto' }}>
          <h1 style={{ margin: 0, fontSize: 24, fontWeight: 600, letterSpacing: '-.01em' }}
            title="Chaque candidat a son application (avancement, rapport) ; chaque formateur a UN lien pour tous ses blocs et tous ses candidats : il y valide les compétences, ajoute des photos et signe avec le candidat.">Application mobile</h1>
          <div style={{ color: MUT, fontSize: 13.5 }}>Formation des candidats franchisés · {d.candidats.length} dossier{d.candidats.length > 1 ? 's' : ''}</div>
        </div>
        {onglet === 'candidats' && <>
        <input placeholder="Rechercher" value={q} onChange={(e) => setQ(e.target.value)} style={{ ...champ, width: 200 }} />
        <select value={ajout} onChange={(e) => setAjout(e.target.value)} style={{ ...champ, width: 220 }} title="Un candidat qui n’a pas encore atteint l’étape « Signature »">
          <option value="">Ajouter un candidat…</option>
          {ajoutables.map((n) => <option key={n} value={n}>{n}</option>)}
        </select>
        <button style={{ ...btn, opacity: ajout ? 1 : 0.5 }} disabled={!ajout} onClick={ajouter}>Ajouter</button>
        </>}
      </div>
      <div style={{ display: 'flex', gap: 6, marginBottom: 12 }}>
        {(['candidats', 'competences'] as const).map((k) => (
          <button key={k} onClick={() => setOnglet(k)} style={{ ...btn, padding: '5px 12px', fontSize: 13, background: onglet === k ? ACCENT : GRIS, color: onglet === k ? '#fff' : '#1D1D1F' }}>
            {k === 'candidats' ? `Candidats · ${d.candidats.length}` : `Compétences · ${d.blocs.reduce((n, b) => n + b.points, 0)}`}
          </button>
        ))}
      </div>
      {onglet === 'competences' ? <Competences onFlash={onFlash} onMaj={lire} /> : <>
      {sansAdresse && <div style={{ color: ACCENT, fontSize: 13, marginBottom: 10 }}>⚠ L’adresse publique du CRM n’est pas encore connue : les liens seront complets dès la prochaine connexion au CRM en https.</div>}

      <div style={{ overflowX: 'auto' }}>
        <div style={{ minWidth: 1060 }}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '6px 10px', fontSize: 12, color: MUT, borderBottom: `0.5px solid ${LIGNE}` }}>
            <span style={{ flex: '1 1 auto' }}>Candidat</span>
            <span style={{ width: 170, flex: '0 0 auto' }}>Application du candidat</span>
            <span style={{ width: 56, flex: '0 0 auto' }}>QR</span>
            <span style={{ width: 170, flex: '0 0 auto' }}>Avancement</span>
            <span style={{ width: 140, flex: '0 0 auto' }}>Formateurs</span>
            <span style={{ width: 230, flex: '0 0 auto' }} />
          </div>
          {!liste.length && <div style={{ padding: 18, color: MUT, fontSize: 13.5 }}>{d.candidats.length ? 'Aucun candidat ne correspond.' : 'Aucun candidat signé pour le moment.'}</div>}
          {liste.map((c) => {
            const ouvert = ouverts.has(c.nom)
            const designes = c.blocs.filter((b) => b.formateur).length
            const basculer = () => setOuverts((s) => { const n = new Set(s); if (n.has(c.nom)) n.delete(c.nom); else n.add(c.nom); return n })
            return (
              <div key={c.nom} style={{ borderBottom: `0.5px solid ${LIGNE}` }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '10px 10px' }}>
                  <div style={{ flex: '1 1 auto', minWidth: 0 }}>
                    <button onClick={() => onOuvrirFiche(c.nom)} style={{ border: 0, background: 'none', padding: 0, font: 'inherit', fontSize: 15, fontWeight: 600, cursor: 'pointer', color: '#1D1D1F' }}>{c.nom}</button>
                    <div style={{ fontSize: 12.5, color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{[c.zone, c.etapeNom].filter(Boolean).join(' · ')}</div>
                  </div>
                  <span style={{ width: 170, flex: '0 0 auto', display: 'flex', gap: 6 }}>
                    <button style={btn} onClick={() => copier(c.lien)}>⧉ Copier le lien</button>
                    <button style={btn} title={c.email ? `Envoyer le lien à ${c.email}` : 'Pas d’e-mail sur la fiche'} onClick={() => envoyer({ role: 'c', prospect: c.nom }, c.email)}>✉</button>
                  </span>
                  <button style={{ width: 56, flex: '0 0 auto', border: 0, background: 'none', padding: 0, cursor: 'zoom-in' }} title="Agrandir le QR code"
                    onClick={() => setGrand({ url: c.lien, titre: `Application de ${c.nom}`, sous: 'Avancement de sa formation et rapport PDF', nouveau: () => nouveau({ role: 'c', prospect: c.nom }, c.nom) })}>
                    <Qr url={c.lien} taille={44} />
                  </button>
                  <span style={{ width: 170, flex: '0 0 auto', display: 'flex', alignItems: 'center', gap: 8 }}>
                    <span style={{ flex: 1, height: 5, borderRadius: 3, background: '#E5E5EA', overflow: 'hidden' }}><i style={{ display: 'block', height: '100%', width: `${(c.valides / Math.max(1, c.blocs.length)) * 100}%`, background: VERT }} /></span>
                    <span style={{ width: 40, textAlign: 'right', fontSize: 13, fontVariantNumeric: 'tabular-nums' }} title={`Compétences exigées au niveau visé : ${c.acquis}/${c.requis} · formation continue : ${c.continuAcquis}/${c.continu}`}>{c.valides}/{c.blocs.length}</span>
                  </span>
                  <span style={{ width: 140, flex: '0 0 auto' }}>
                    <button style={btn} onClick={basculer} aria-expanded={ouvert}>{ouvert ? '▾' : '▸'} {designes}/{c.blocs.length} formateurs</button>
                  </span>
                  <span style={{ width: 230, flex: '0 0 auto', display: 'flex', gap: 6, justifyContent: 'flex-end' }}>
                    <a href={urlRapportFormation(c.nom)} target="_blank" rel="noreferrer" style={{ ...btn, textDecoration: 'none', display: 'inline-block' }}>Rapport PDF</a>
                    {c.complet
                      ? <a href={urlAttestationFormation(c.nom)} target="_blank" rel="noreferrer" title="La preuve de fin de formation initiale : tous les blocs validés et signés, toutes les compétences au niveau visé — le rapport détaillé en annexe"
                          style={{ ...btn, background: ACCENT, color: '#fff', textDecoration: 'none', display: 'inline-block' }}>Attestation</a>
                      : <span title={`Formation initiale pas encore achevée : ${c.manque.join(' · ') || 'rien de validé'}`}
                          style={{ ...btn, color: MUT, cursor: 'not-allowed', display: 'inline-block' }}>Attestation</span>}
                  </span>
                </div>
                {ouvert && (
                  <div style={{ margin: '0 10px 12px 22px', borderTop: `0.5px solid ${LIGNE}` }}>
                    <div style={{ display: 'flex', gap: 12, padding: '6px 0', fontSize: 12, color: MUT }}>
                      <span style={{ flex: '1 1 auto' }}>Bloc</span>
                      <span style={{ width: 190, flex: '0 0 auto' }}>Formateur</span>
                      <span style={{ width: 200, flex: '0 0 auto' }}>E-mail</span>
                      <span style={{ width: 120, flex: '0 0 auto' }}>Lien</span>
                      <span style={{ width: 48, flex: '0 0 auto' }}>QR</span>
                      <span style={{ width: 210, flex: '0 0 auto' }}>Validation</span>
                    </div>
                    {c.blocs.map((b) => {
                      const info = d.blocs.find((x) => x.n === b.n)
                      return (
                        <div key={b.n} style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '7px 0', borderTop: `0.5px solid ${LIGNE}` }}>
                          <span style={{ flex: '1 1 auto', minWidth: 0, fontSize: 13.5 }} title={info ? `${info.role} · ${info.fo} · ${info.points} points à valider` : ''}>
                            {b.n}. {info?.titre}<span style={{ display: 'block', fontSize: 11.5, color: MUT }}>{info && <span style={{ color: PHASE_COUL[info.phase].fg }}>{PHASE_COUL[info.phase].titre}</span>} · {info?.role}</span>
                          </span>
                          <span style={{ width: 190, flex: '0 0 auto' }}>
                            <input key={`${c.nom}-${b.n}-${b.formateur}`} list="fmt-noms" defaultValue={b.formateur} placeholder="à désigner"
                              style={{ ...champ, borderColor: b.formateur ? LIGNE : 'rgba(141,29,44,.35)' }}
                              onBlur={(e) => { const v = e.target.value.trim(); if (v !== b.formateur) majFormateur(c, b.n, v) }}
                              onKeyDown={(e) => { if (e.key === 'Enter') (e.target as HTMLInputElement).blur() }} />
                          </span>
                          <span style={{ width: 200, flex: '0 0 auto' }}>
                            <input key={`${c.nom}-${b.n}-${b.formateur}-${b.email}`} type="email" defaultValue={b.email} disabled={!b.formateur} placeholder={b.formateur ? 'e-mail du formateur' : ''}
                              style={{ ...champ, opacity: b.formateur ? 1 : 0.5 }} title="Une adresse par formateur : elle vaut pour tous ses blocs et tous ses candidats"
                              onBlur={(e) => { const v = e.target.value.trim(); if (b.formateur && v !== b.email) majFormateur(c, b.n, b.formateur, v) }}
                              onKeyDown={(e) => { if (e.key === 'Enter') (e.target as HTMLInputElement).blur() }} />
                          </span>
                          <span style={{ width: 120, flex: '0 0 auto', display: 'flex', gap: 6 }}>
                            {b.lien ? <>
                              <button style={btn} onClick={() => copier(b.lien)}>⧉ Copier</button>
                              <button style={btn} title={b.email ? `Envoyer son lien à ${b.email}` : 'Ajoutez son e-mail'} onClick={() => envoyer({ role: 'f', nom: b.formateur }, b.email)}>✉</button>
                            </> : <span style={{ fontSize: 12, color: MUT }}>—</span>}
                          </span>
                          <span style={{ width: 48, flex: '0 0 auto' }}>
                            {b.lien && (
                              <button style={{ border: 0, background: 'none', padding: 0, cursor: 'zoom-in' }} title="Agrandir le QR code"
                                onClick={() => setGrand({ url: b.lien, titre: `Lien de ${b.formateur}`, sous: 'Formateur — tous ses blocs, tous ses candidats', nouveau: () => nouveau({ role: 'f', nom: b.formateur }, b.formateur) })}>
                                <Qr url={b.lien} taille={36} />
                              </button>
                            )}
                          </span>
                          <span style={{ width: 210, flex: '0 0 auto', display: 'flex', alignItems: 'center', gap: 6 }}>
                            {b.valideLe ? <>
                              <span style={{ display: 'inline-flex', alignItems: 'center', height: 22, padding: '0 8px', borderRadius: 5, background: '#E7F1E8', color: VERT, fontSize: 12 }}
                                title={`${b.acquis} acquis sur ${b.total} · ${b.photos} photo${b.photos > 1 ? 's' : ''} · signé par le formateur et le candidat`}>✓ {dateCourte(b.valideLe)} · {b.acquis}/{b.total}</span>
                              <button style={{ ...btn, padding: '3px 7px', fontSize: 11.5, color: SEC }} onClick={() => rouvrir(c, b.n)}>Rouvrir</button>
                            </> : b.formateur
                              ? <span style={{ display: 'inline-flex', alignItems: 'center', height: 22, padding: '0 8px', borderRadius: 5, background: GRIS, color: SEC, fontSize: 12 }}>en attente{b.photos ? ` · ${b.photos} photo${b.photos > 1 ? 's' : ''}` : ''}</span>
                              : <span style={{ display: 'inline-flex', alignItems: 'center', height: 22, padding: '0 8px', borderRadius: 5, background: '#F8E9EB', color: ACCENT, fontSize: 12 }}>formateur à désigner</span>}
                          </span>
                        </div>
                      )
                    })}
                  </div>
                )}
              </div>
            )
          })}
        </div>
      </div>
      </>}
      <datalist id="fmt-noms">{connus.map((n) => <option key={n} value={n} />)}</datalist>

      {grand && createPortal(
        <div onClick={() => setGrand(null)} style={{ position: 'fixed', inset: 0, background: 'rgba(0,0,0,.35)', zIndex: 250, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16 }}>
          <div onClick={(e) => e.stopPropagation()} style={{ background: '#fff', borderRadius: 14, padding: 22, width: 340, maxWidth: '100%', textAlign: 'center', boxShadow: '0 20px 60px rgba(0,0,0,.25)' }}>
            <div style={{ fontSize: 16, fontWeight: 600 }}>{grand.titre}</div>
            <div style={{ fontSize: 12.5, color: MUT, marginBottom: 12 }}>{grand.sous}</div>
            <div style={{ display: 'flex', justifyContent: 'center' }}><Qr url={grand.url} taille={260} /></div>
            <div style={{ fontSize: 11.5, color: MUT, wordBreak: 'break-all', margin: '10px 0 14px' }}>{grand.url}</div>
            <div style={{ display: 'flex', gap: 8, justifyContent: 'center', flexWrap: 'wrap' }}>
              <button style={btn} onClick={() => copier(grand.url)}>⧉ Copier</button>
              <button style={btn} onClick={grand.nouveau}>↻ Nouveau lien</button>
              <button style={btn} onClick={() => setGrand(null)}>Fermer</button>
            </div>
          </div>
        </div>, document.body)}
    </div>
  )
}
