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
import { useEffect, useMemo, useState } from 'react'
import { createPortal } from 'react-dom'
import qrcode from 'qrcode-generator'
import {
  envoyerLienFormation, lireFormation, nouveauLienFormation, poserFormateur, rouvrirBlocFormation, suivreFormation, urlRapportFormation,
  type FmtCandidat, type FmtSuivi,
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
        <input placeholder="Rechercher" value={q} onChange={(e) => setQ(e.target.value)} style={{ ...champ, width: 200 }} />
        <select value={ajout} onChange={(e) => setAjout(e.target.value)} style={{ ...champ, width: 220 }} title="Un candidat qui n’a pas encore atteint l’étape « Signature »">
          <option value="">Ajouter un candidat…</option>
          {ajoutables.map((n) => <option key={n} value={n}>{n}</option>)}
        </select>
        <button style={{ ...btn, opacity: ajout ? 1 : 0.5 }} disabled={!ajout} onClick={ajouter}>Ajouter</button>
      </div>
      {sansAdresse && <div style={{ color: ACCENT, fontSize: 13, marginBottom: 10 }}>⚠ L’adresse publique du CRM n’est pas encore connue : les liens seront complets dès la prochaine connexion au CRM en https.</div>}

      <div style={{ overflowX: 'auto' }}>
        <div style={{ minWidth: 1060 }}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '6px 10px', fontSize: 12, color: MUT, borderBottom: `0.5px solid ${LIGNE}` }}>
            <span style={{ flex: '1 1 auto' }}>Candidat</span>
            <span style={{ width: 170, flex: '0 0 auto' }}>Application du candidat</span>
            <span style={{ width: 56, flex: '0 0 auto' }}>QR</span>
            <span style={{ width: 170, flex: '0 0 auto' }}>Avancement</span>
            <span style={{ width: 140, flex: '0 0 auto' }}>Formateurs</span>
            <span style={{ width: 118, flex: '0 0 auto' }} />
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
                    <span style={{ width: 40, textAlign: 'right', fontSize: 13, fontVariantNumeric: 'tabular-nums' }}>{c.valides}/{c.blocs.length}</span>
                  </span>
                  <span style={{ width: 140, flex: '0 0 auto' }}>
                    <button style={btn} onClick={basculer} aria-expanded={ouvert}>{ouvert ? '▾' : '▸'} {designes}/{c.blocs.length} formateurs</button>
                  </span>
                  <span style={{ width: 118, flex: '0 0 auto', textAlign: 'right' }}>
                    <a href={urlRapportFormation(c.nom)} target="_blank" rel="noreferrer" style={{ ...btn, background: ACCENT, color: '#fff', textDecoration: 'none', display: 'inline-block' }}>Rapport PDF</a>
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
                            {b.n}. {info?.titre}<span style={{ display: 'block', fontSize: 11.5, color: MUT }}>{info?.role}</span>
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
