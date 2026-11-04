/**
 * La tablette du magasin : le Manuel opératoire (PWA, /crm/manuel/) — client, 4 nov. 2026 :
 * « l'output sera sur une application tablette », trois maquettes combinées :
 * - « Ma journée » (C) à l'arrivée : les procédures du poste choisi (Vente, Production,
 *   Traiteur, Responsable), rangées par moment et par heure, faites / en cours / à faire ;
 * - « Le manuel » (A) : les quatre parties, le sommaire, la page d'une procédure ;
 * - le pas à pas (B) : une étape par écran, photo, point critique, « Pas sûr ? » vers la
 *   formation de l'étape, « Fait, étape suivante », signature de fin.
 * Accès : le code PIN du MAGASIN (un par tablette, CRM → Exploitation → Tablettes). La
 * tablette ne lit que les versions PUBLIÉES. Hors connexion : la dernière lecture reste
 * consultable. `?apercu=<id>` = l'aperçu du brouillon depuis le CRM (session du CRM).
 * Serveur : app/crm/api/lib/manuel.php (routes /mo/*).
 */
import { Fragment, useEffect, useMemo, useRef, useState } from 'react'

const API = '../api'
const CLE_JETON = 'atelierby.manuel.jeton'
const CLE_POSTE = 'atelierby.manuel.poste'
const CLE_ETAT = 'atelierby.manuel.etat'
const MOMENTS_ORDRE = ['avant', 'service', 'rush', 'fermeture', 'semaine', 'besoin', '']

type Etape = { titre: string; t: string; crit: string; duree: number | null; fo: string; media: number | null; video: string }
type Proc = {
  id: number; code: string; titre: string; partie: string; chapitreId: number | null; chapitre: string; objectif: string
  qui: string; postes: string[]; moment: string; heure: string; duree: number | null; signePar: string
  etapes: Etape[]; formations: string[]; competence: string; version?: number; publieLe?: string
}
type Formation = { code: string; nom: string; mo: string; frequence: string; qui: string; par: string }
type Exec = { id: number; procedureId: number; poste: string; statut: 'encours' | 'fait'; etape: number; debut: string; fin: string | null; signe: string }
type Etat = {
  magasin: { id: number; nom: string }; jour: string
  parties: Record<string, string>; postes: Record<string, string>; moments: Record<string, string>
  chapitres: { id: number; partie: string; nom: string }[]; procedures: Proc[]
  formations: Record<string, Formation>; guide: string; execs: Exec[]
}

const lire = (k: string) => { try { return localStorage.getItem(k) || '' } catch { return '' } }
const ecrire = (k: string, v: string) => { try { if (v) localStorage.setItem(k, v); else localStorage.removeItem(k) } catch { /* stockage fermé */ } }
const apercuId = (() => { const m = /[?&]apercu=(\d+)/.exec(window.location.search); return m ? Number(m[1]) : null })()

async function appel<T>(chemin: string, opts: { method?: string; body?: unknown } = {}): Promise<{ ok: boolean; code: number; d: T | null; msg: string }> {
  const h: Record<string, string> = {}
  const jeton = lire(CLE_JETON)
  if (jeton) h['X-App-Token'] = jeton
  if (opts.body !== undefined) h['Content-Type'] = 'application/json'
  try {
    const r = await fetch(API + chemin, { method: opts.method ?? 'GET', headers: h, credentials: 'include', body: opts.body !== undefined ? JSON.stringify(opts.body) : undefined })
    const d = await r.json().catch(() => null)
    return { ok: r.ok, code: r.status, d: r.ok ? (d as T) : null, msg: (d && (d.message || d.error)) || '' }
  } catch { return { ok: false, code: 0, d: null, msg: '' } }
}

const urlMedia = (id: number) => `${API}/${apercuId ? 'manuel' : 'mo'}/medias/${id}`
const heure = (iso?: string | null) => (iso ? iso.slice(11, 16) : '')
const sansAccent = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const dureeDe = (p: Proc) => p.duree ?? (p.etapes.reduce((n, e) => n + (e.duree ?? 0), 0) || null)
/** Une vidéo intégrable : YouTube (sans cookie) ou Vimeo ; sinon le lien s'ouvre à part. */
function videoEmbed(u: string): string | null {
  let m = /(?:youtube\.com\/(?:watch\?v=|shorts\/|embed\/)|youtu\.be\/)([\w-]{6,})/.exec(u)
  if (m) return `https://www.youtube-nocookie.com/embed/${m[1]}?rel=0`
  m = /vimeo\.com\/(?:video\/)?(\d+)/.exec(u)
  if (m) return `https://player.vimeo.com/video/${m[1]}`
  return null
}

const Ico = ({ d, cls = 'ico' }: { d: string; cls?: string }) => <svg className={cls} viewBox="0 0 24 24" aria-hidden="true"><path d={d} /></svg>
const I = {
  jour: 'M12 7v5l3 2M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z',
  livre: 'M4 4.5A1.5 1.5 0 0 1 5.5 3H19v15H5.5A1.5 1.5 0 0 0 4 19.5zM4 19.5A1.5 1.5 0 0 0 5.5 21H19v-3M8 7h7M8 10.5h5',
  cherche: 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM20 20l-3.5-3.5',
  chevL: 'M15 6l-6 6 6 6', chevR: 'M9 6l6 6-6 6', check: 'M5 12.5l4.5 4.5L19 7.5',
  alerte: 'M12 3 2 20h20zM12 10v4M12 17h.01', horl: 'M12 7v5l3 2M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z',
  chap: 'M3 9l9-5 9 5-9 5zM7 11v5c1.5 1.3 3.2 2 5 2s3.5-.7 5-2v-5', video: 'M3 5h13v14H3zM16 10l5-3v10l-5-3',
  out: 'M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9',
  plan: 'M3 7h18M3 12h18M3 17h18M7 7v0M7 4v6M15 9v6M11 14v6', ext: 'M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5',
}

export default function AppManuel() {
  const [etat, setEtat] = useState<Etat | null>(() => { try { const s = lire(CLE_ETAT); return s ? JSON.parse(s) as Etat : null } catch { return null } })
  const [connecte, setConnecte] = useState<boolean | null>(apercuId ? true : null)
  const [horsLigne, setHorsLigne] = useState(false)
  const [poste, setPoste] = useState(lire(CLE_POSTE) || 'vente')
  const [ecran, setEcran] = useState<'plan' | 'jour' | 'manuel'>('plan')
  const [partie, setPartie] = useState('operationnel')
  const [ouverte, setOuverte] = useState<number | null>(null)
  const [suivre, setSuivre] = useState<{ id: number; etape: number } | null>(null)
  const [fo, setFo] = useState<string | null>(null)
  const [video, setVideo] = useState<string | null>(null)
  const [cherche, setCherche] = useState('')

  async function relire() {
    if (apercuId) {
      const r = await appel<{ procedure: Proc; formations: Record<string, Formation>; guide: string; parties: Record<string, string>; postes: Record<string, string>; moments: Record<string, string> }>(`/manuel/procedures/${apercuId}/apercu`)
      if (r.d) {
        const p = r.d.procedure
        setEtat({ magasin: { id: 0, nom: 'Aperçu du brouillon' }, jour: '', parties: r.d.parties, postes: r.d.postes, moments: r.d.moments,
          chapitres: p.chapitreId ? [{ id: p.chapitreId, partie: p.partie, nom: p.chapitre }] : [], procedures: [p], formations: r.d.formations, guide: r.d.guide, execs: [] })
        setEcran('manuel'); setPartie(p.partie); setOuverte(p.id)
      } else setConnecte(false)
      return
    }
    const r = await appel<Etat>('/mo/etat')
    if (r.d) { setEtat(r.d); setConnecte(true); setHorsLigne(false); ecrire(CLE_ETAT, JSON.stringify(r.d)) }
    else if (r.code === 401) { setConnecte(false); ecrire(CLE_ETAT, '') ; setEtat(null) }
    else { setHorsLigne(true); setConnecte(etat ? true : false) }
  }
  useEffect(() => { relire() }, [])
  useEffect(() => {
    if (apercuId) return
    const t = window.setInterval(relire, 120000)
    const v = () => { if (document.visibilityState === 'visible') relire() }
    document.addEventListener('visibilitychange', v)
    return () => { window.clearInterval(t); document.removeEventListener('visibilitychange', v) }
  }, [])
  useEffect(() => { ecrire(CLE_POSTE, poste) }, [poste])

  const procs = etat?.procedures ?? []
  const parId = useMemo(() => new Map(procs.map((p) => [p.id, p])), [procs])

  if (connecte === false) return <EcranPin onOk={() => { setConnecte(null); relire() }} apercu={!!apercuId} />
  if (!etat) return <div className="mo-attente"><img src="../img/logo.png" alt="L'Atelier By" className="mo-logo" />{horsLigne ? 'Pas de connexion.' : 'Chargement du manuel…'}</div>

  /** Envoie l'avancement (pas en aperçu) ; la réponse rafraîchit la journée. */
  async function avancer(id: number, etape: number, fin?: { signe: string }) {
    if (apercuId) return true
    const r = await appel<Etat>('/mo/exec', { method: 'POST', body: { procedureId: id, poste, etape, ...(fin ? { fin: true, signe: fin.signe } : {}) } })
    if (r.d) { setEtat(r.d); ecrire(CLE_ETAT, JSON.stringify(r.d)); return true }
    if (fin) window.alert(r.msg || 'Pas de connexion : la signature n\'a pas été enregistrée.')
    return !fin
  }
  const commencer = (p: Proc) => {
    const enCours = etat.execs.filter((e) => e.procedureId === p.id && e.poste === poste && e.statut === 'encours').pop()
    setSuivre({ id: p.id, etape: enCours ? Math.min(enCours.etape, Math.max(0, p.etapes.length - 1)) : 0 })
  }
  const ouvrirPage = (p: Proc) => { setPartie(p.partie); setOuverte(p.id); setEcran('manuel') }
  const suivie = suivre ? parId.get(suivre.id) : undefined

  return (
    <div className="mo">
      <header className="mo-tete">
        <img src="../img/logo.png" alt="L'Atelier By" className="mo-logo-petit" />
        <span className="mo-titre">Manuel opératoire</span>
        {!apercuId && (
          <nav className="mo-nav">
            <button className={ecran === 'plan' ? 'on' : ''} onClick={() => setEcran('plan')}><Ico d={I.plan} />Le plan</button>
            <button className={ecran === 'jour' ? 'on' : ''} onClick={() => setEcran('jour')}><Ico d={I.jour} />Ma journée</button>
            <button className={ecran === 'manuel' ? 'on' : ''} onClick={() => setEcran('manuel')}><Ico d={I.livre} />Le manuel</button>
          </nav>
        )}
        <span className="mo-esp" />
        <span className="mo-mag">{etat.magasin.nom}{horsLigne ? ' · hors ligne' : ''}</span>
        {!apercuId && <button className="mo-icone" title="Déconnecter la tablette" onClick={async () => { if (!window.confirm('Déconnecter cette tablette ? Il faudra ressaisir le code PIN du magasin.')) return; await appel('/mo/deconnexion', { method: 'POST' }); ecrire(CLE_JETON, ''); ecrire(CLE_ETAT, ''); setEtat(null); setConnecte(false) }}><Ico d={I.out} /></button>}
      </header>

      {ecran === 'plan' && !apercuId && (
        (() => {
          const pp = { etat, poste, onPoste: (k: string) => { setPoste(k); setEcran('jour') }, onOuvrir: ouvrirPage }
          const v = /[?&]plan=([abc])/.exec(window.location.search)?.[1] ?? 'a'
          return v === 'b' ? <PlanTableau {...pp} /> : v === 'c' ? <PlanLignes {...pp} /> : <PlanTuiles {...pp} />
        })()
      )}
      {ecran === 'jour' && !apercuId && (
        <MaJournee etat={etat} poste={poste} onPlan={() => setEcran('plan')} cherche={cherche} onCherche={setCherche}
          onCommencer={commencer} onOuvrir={ouvrirPage} onPartie={(pt) => { setPartie(pt); setOuverte(null); setEcran('manuel') }} onFo={setFo} />
      )}
      {ecran === 'manuel' && (
        <Classeur etat={etat} partie={partie} onPartie={(pt) => { setPartie(pt); setOuverte(null) }} ouverte={ouverte} onOuvrir={setOuverte}
          onSuivre={commencer} onFo={setFo} onVideo={setVideo} apercu={!!apercuId} />
      )}

      {suivie && suivre && (
        <PasAPas p={suivie} etape={suivre.etape} etat={etat} poste={poste} apercu={!!apercuId}
          onEtape={(n) => { setSuivre({ id: suivie.id, etape: n }); avancer(suivie.id, n) }}
          onFin={async (signe) => { const ok = await avancer(suivie.id, suivie.etapes.length, { signe }); if (ok) setSuivre(null); return ok }}
          onFermer={() => setSuivre(null)} onFo={setFo} onVideo={setVideo} />
      )}
      {fo && <FicheFormation f={etat.formations[fo] ?? { code: fo, nom: fo, mo: '', frequence: '', qui: '', par: '' }} guide={etat.guide} onFermer={() => setFo(null)} />}
      {video && <Video url={video} onFermer={() => setVideo(null)} />}
    </div>
  )
}

/* ------------------------------------------------------------------ PIN */

function EcranPin({ onOk, apercu }: { onOk: () => void; apercu: boolean }) {
  const [pin, setPin] = useState('')
  const [err, setErr] = useState('')
  const [occupe, setOccupe] = useState(false)
  if (apercu) return <div className="mo-attente"><img src="../img/logo.png" alt="" className="mo-logo" />Aperçu impossible : reconnectez-vous au CRM.</div>
  async function valider(v: string) {
    if (v.length !== 6 || occupe) return
    setOccupe(true); setErr('')
    const r = await appel<{ ok: boolean; token: string }>('/mo/connexion', { method: 'POST', body: { pin: v } })
    setOccupe(false)
    if (r.d?.token) { ecrire(CLE_JETON, r.d.token); onOk() }
    else { setErr(r.msg || 'Pas de connexion.'); setPin('') }
  }
  return (
    <div className="mo-pin">
      <img src="../img/logo.png" alt="L'Atelier By" className="mo-logo" />
      <h1>Manuel opératoire</h1>
      <p>Code PIN du magasin</p>
      <div className="mo-pin-zone">
        <div className="mo-pin-cases" aria-hidden="true">{Array.from({ length: 6 }, (_, i) => <span key={i} className={i < pin.length ? 'plein' : ''} />)}</div>
        <input className="mo-pin-champ" inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={pin} autoFocus
          onChange={(e) => { const v = e.target.value.replace(/\D/g, '').slice(0, 6); setPin(v); if (v.length === 6) valider(v) }} aria-label="Code PIN" />
      </div>
      {err && <div className="mo-pin-err">{err}</div>}
      <button className="mo-bt" disabled={pin.length !== 6 || occupe} onClick={() => valider(pin)}>{occupe ? 'Vérification…' : 'Ouvrir le manuel'}</button>
    </div>
  )
}

/* ------------------------------------------------------------------ Ma journée */

function MaJournee({ etat, poste, onPlan, cherche, onCherche, onCommencer, onOuvrir, onPartie, onFo }: {
  etat: Etat; poste: string; onPlan: () => void; cherche: string; onCherche: (s: string) => void
  onCommencer: (p: Proc) => void; onOuvrir: (p: Proc) => void; onPartie: (pt: string) => void; onFo: (c: string) => void
}) {
  const jour = new Date().toLocaleDateString('fr-BE', { weekday: 'long', day: 'numeric', month: 'long' })
  const liste = etat.procedures.filter((p) => p.postes.includes(poste))
    .sort((a, b) => MOMENTS_ORDRE.indexOf(a.moment) - MOMENTS_ORDRE.indexOf(b.moment) || (a.heure || '99').localeCompare(b.heure || '99') || a.code.localeCompare(b.code))
  const q = sansAccent(cherche.trim())
  const trouves = q ? etat.procedures.filter((p) => sansAccent(`${p.code} ${p.titre} ${p.objectif} ${p.etapes.map((e) => e.titre + ' ' + e.t).join(' ')}`).includes(q)).slice(0, 8) : []
  const fos = [...new Set(liste.flatMap((p) => [...p.formations, ...p.etapes.map((e) => e.fo).filter(Boolean)]))]
  const quinze = Date.now() - 14 * 864e5
  const nouveaux = etat.procedures.filter((p) => p.publieLe && new Date(p.publieLe.replace(' ', 'T')).getTime() > quinze).slice(0, 3)
  const nbPartie = (pt: string) => etat.procedures.filter((p) => p.partie === pt).length
  return (
    <div className="mo-jour">
      <div className="mo-jour-tete">
        <div><div className="mo-sur">{jour}</div><div className="mo-h1">Ma journée</div></div>
        <span className="mo-esp" />
        <button className="mo-poste" onClick={onPlan} style={{ borderColor: COUL_POSTE[poste] ?? 'var(--accent)' }}>
          <i style={{ background: COUL_POSTE[poste] ?? 'var(--accent)' }} />Ligne {etat.postes[poste] ?? poste}<span>Changer de poste</span>
        </button>
      </div>
      <LigneMetro etat={etat} poste={poste} liste={liste} onOuvrir={onOuvrir} />
      <div className="mo-jour-corps">
        <div className="mo-frise">
          {!liste.length && <div className="mo-vide">Aucune procédure publiée pour le poste {etat.postes[poste]}.</div>}
          {liste.map((p) => {
            const ex = etat.execs.filter((e) => e.procedureId === p.id && e.poste === poste)
            const fait = ex.filter((e) => e.statut === 'fait').pop()
            const enCours = ex.filter((e) => e.statut === 'encours').pop()
            const st = enCours ? 'encours' : fait ? 'fait' : 'afaire'
            const crit = p.etapes.filter((e) => e.crit).length
            const sous = enCours ? `En cours · étape ${Math.min(enCours.etape + 1, p.etapes.length)} sur ${p.etapes.length}`
              : fait ? `Fait à ${heure(fait.fin)}${fait.signe ? ' · ' + fait.signe : ''}${ex.filter((e) => e.statut === 'fait').length > 1 ? ` · ${ex.filter((e) => e.statut === 'fait').length} fois` : ''}`
              : [dureeDe(p) ? `${dureeDe(p)} min` : '', `${p.etapes.length} étapes`, crit ? `${crit} point${crit > 1 ? 's' : ''} critique${crit > 1 ? 's' : ''}` : ''].filter(Boolean).join(' · ')
            return (
              <div key={p.id} className="mo-fl">
                <span className="mo-fl-h">{p.heure || etat.moments[p.moment] || ''}</span>
                <span className={'mo-rond ' + st}>{st === 'fait' && <Ico d={I.check} />}{st === 'encours' && <i />}</span>
                <div className={'mo-fl-carte ' + st} onClick={() => onOuvrir(p)}>
                  <span className="mo-fl-t"><small>{p.code}</small>{p.titre}<em>{sous}</em></span>
                  <button className={'mo-bt' + (st === 'encours' ? '' : ' g')} onClick={(e) => { e.stopPropagation(); onCommencer(p) }}>{st === 'encours' ? 'Reprendre' : st === 'fait' ? 'Refaire' : 'Commencer'}</button>
                </div>
              </div>
            )
          })}
        </div>
        <aside className="mo-cote">
          <label className="mo-cherche"><Ico d={I.cherche} /><input value={cherche} onChange={(e) => onCherche(e.target.value)} placeholder="Chercher dans le manuel…" /></label>
          {q ? (
            <div className="mo-liste">
              {trouves.map((p) => <button key={p.id} className="mo-li" onClick={() => onOuvrir(p)}><small>{p.code}</small>{p.titre}</button>)}
              {!trouves.length && <div className="mo-vide">Rien trouvé.</div>}
            </div>
          ) : (
            <>
              <div className="mo-tuiles">
                {Object.entries(etat.parties).map(([k, l]) => <button key={k} onClick={() => onPartie(k)}><span>{l}</span><small>{nbPartie(k)} procédure{nbPartie(k) > 1 ? 's' : ''}</small></button>)}
              </div>
              {fos.length > 0 && <div className="mo-kick">Me former · {etat.postes[poste]}</div>}
              {fos.slice(0, 4).map((c) => <CarteFo key={c} f={etat.formations[c]} code={c} onClick={() => onFo(c)} court />)}
              {nouveaux.length > 0 && (
                <div className="mo-nouveau"><Ico d={I.livre} /><span><b>Nouveau dans le manuel :</b> {nouveaux.map((p) => `${p.code} ${p.titre} (v${p.version ?? 1})`).join(', ')}.</span></div>
              )}
            </>
          )}
        </aside>
      </div>
    </div>
  )
}

/* ------------------------------------------------------------------ Le manuel (classeur) */

function Classeur({ etat, partie, onPartie, ouverte, onOuvrir, onSuivre, onFo, onVideo, apercu }: {
  etat: Etat; partie: string; onPartie: (pt: string) => void; ouverte: number | null; onOuvrir: (id: number) => void
  onSuivre: (p: Proc) => void; onFo: (c: string) => void; onVideo: (u: string) => void; apercu: boolean
}) {
  const procs = etat.procedures.filter((p) => p.partie === partie)
  const p = etat.procedures.find((x) => x.id === ouverte) ?? null
  const chaps = [...etat.chapitres.filter((c) => c.partie === partie), { id: -1, partie, nom: 'Autres procédures' }]
  return (
    <div className="mo-classeur">
      {!apercu && (
        <div className="mo-ligne-parties" role="tablist">
          {Object.entries(etat.parties).map(([k, l], i) => (
            <button key={k} role="tab" aria-selected={partie === k} className={partie === k ? 'on' : ''} onClick={() => onPartie(k)}>
              <i /><span>{l}</span><small>{etat.procedures.filter((x) => x.partie === k).length} · {i + 1}/4</small>
            </button>
          ))}
        </div>
      )}
      <div className="mo-classeur-corps">
        {!apercu && (
          <nav className="mo-som">
            {chaps.map((c) => {
              const l = procs.filter((x) => (c.id === -1 ? !etat.chapitres.some((k) => k.id === x.chapitreId && k.partie === partie) : x.chapitreId === c.id))
              if (!l.length) return null
              return (
                <div key={c.id}>
                  <div className="mo-som-chap">{c.nom}</div>
                  {l.map((x) => <button key={x.id} className={x.id === ouverte ? 'on' : ''} onClick={() => onOuvrir(x.id)}><small>{x.code}</small>{x.titre}</button>)}
                </div>
              )
            })}
            {!procs.length && <div className="mo-vide">Aucune procédure publiée.</div>}
          </nav>
        )}
        <div className="mo-page">
          {p ? <PageProc p={p} etat={etat} onSuivre={() => onSuivre(p)} onFo={onFo} onVideo={onVideo} apercu={apercu} /> : <div className="mo-vide">{procs.length ? `${procs.length} procédure${procs.length > 1 ? 's' : ''} en ${etat.parties[partie]}.` : ''}</div>}
        </div>
      </div>
    </div>
  )
}

function PageProc({ p, etat, onSuivre, onFo, onVideo, apercu }: { p: Proc; etat: Etat; onSuivre: () => void; onFo: (c: string) => void; onVideo: (u: string) => void; apercu: boolean }) {
  const photos = p.etapes.filter((e) => e.media)
  const video = p.etapes.find((e) => e.video)?.video
  const foEtapes = p.etapes.map((e, i) => ({ fo: e.fo, i })).filter((x) => x.fo && !p.formations.includes(x.fo))
  const d = dureeDe(p)
  return (
    <div className="mo-page-in">
      <div className="mo-kick">{[etat.parties[p.partie], p.chapitre, p.code].filter(Boolean).join(' · ')}</div>
      <h1 className="mo-h1">{p.titre}</h1>
      <div className="mo-chips">
        {d && <span className="mo-chip"><Ico d={I.horl} />{d} min</span>}
        {(p.heure || p.moment) && <span className="mo-chip">{[etat.moments[p.moment], p.heure].filter(Boolean).join(' · ')}</span>}
        {p.qui && <span className="mo-chip">{p.qui}</span>}
        {apercu ? <span className="mo-chip r">Brouillon</span> : p.version ? <span className="mo-chip">v{p.version}</span> : null}
      </div>
      <div className="mo-page-cols">
        <div className="mo-page-gauche">
          {p.objectif && <p className="mo-objectif">{p.objectif}</p>}
          <button className="mo-bt mo-bt-suivre" onClick={onSuivre}>Suivre pas à pas<Ico d={I.chevR} /></button>
          <ol className="mo-etapes">
            {p.etapes.map((e, i) => (
              <li key={i}>
                <span className="mo-num">{i + 1}</span>
                <div>
                  {e.titre && <b>{e.titre}</b>}
                  <p>{e.t}</p>
                  {e.crit && <div className="mo-alerte petit"><Ico d={I.alerte} /><span>{e.crit}</span></div>}
                  {(e.duree || e.fo) && <div className="mo-etape-pied">{e.duree ? `${e.duree} min` : ''}{e.fo && <button onClick={() => onFo(e.fo)}>Formation {e.fo} ›</button>}</div>}
                </div>
                {e.media && <img src={urlMedia(e.media)} alt="" className="mo-vign" />}
              </li>
            ))}
          </ol>
        </div>
        <div className="mo-page-droite">
          {photos[0]?.media && <img src={urlMedia(photos[0].media)} alt="" className="mo-photo" />}
          {video && <button className="mo-video-bt" onClick={() => onVideo(video)}><Ico d={I.video} />Voir la vidéo</button>}
          {!photos.length && !video && p.etapes.some((e) => e.crit) && <div className="mo-alerte"><Ico d={I.alerte} /><span><b>{p.etapes.filter((e) => e.crit).length} point{p.etapes.filter((e) => e.crit).length > 1 ? 's' : ''} critique{p.etapes.filter((e) => e.crit).length > 1 ? 's' : ''}</b> dans cette procédure.</span></div>}
          {(p.formations.length > 0 || foEtapes.length > 0) && <div className="mo-kick">Se former</div>}
          {p.formations.map((c) => <CarteFo key={c} f={etat.formations[c]} code={c} onClick={() => onFo(c)} court />)}
          {foEtapes.map(({ fo, i }) => <CarteFo key={fo + i} f={etat.formations[fo]} code={fo} sous={`Étape ${i + 1}${p.etapes[i].titre ? ' · ' + p.etapes[i].titre.toLowerCase() : ''}`} onClick={() => onFo(fo)} court />)}
        </div>
      </div>
    </div>
  )
}

/* ------------------------------------------------------------------ pas à pas */

function PasAPas({ p, etape, etat, poste, apercu, onEtape, onFin, onFermer, onFo, onVideo }: {
  p: Proc; etape: number; etat: Etat; poste: string; apercu: boolean
  onEtape: (n: number) => void; onFin: (signe: string) => Promise<boolean>; onFermer: () => void; onFo: (c: string) => void; onVideo: (u: string) => void
}) {
  const [signer, setSigner] = useState(false)
  const [signe, setSigne] = useState('')
  const [envoi, setEnvoi] = useState(false)
  const n = p.etapes.length
  const e = p.etapes[Math.min(etape, Math.max(0, n - 1))]
  useEffect(() => { setSigner(false) }, [p.id])
  return (
    <div className="mo-pap">
      <div className="mo-pap-tete">
        <button className="mo-bt g" onClick={onFermer}><Ico d={I.chevL} />Manuel</button>
        <span className="mo-pap-titre">{p.code} · {p.titre}</span>
        <span className="mo-pap-n">{signer ? 'Signature' : <>Étape <b>{etape + 1}</b> sur {n}</>}</span>
      </div>
      <div className="mo-pap-barre">{p.etapes.map((_, i) => <i key={i} className={i < etape || signer ? 'fait' : i === etape ? 'en' : ''} />)}</div>
      {!e ? <div className="mo-vide">Cette procédure n'a pas d'étape.</div> : signer ? (
        <div className="mo-signe">
          <div className="mo-h1">{p.titre} : terminé</div>
          <p>{n} étape{n > 1 ? 's' : ''} faite{n > 1 ? 's' : ''}{poste ? ` · poste ${etat.postes[poste] ?? poste}` : ''}.</p>
          <label>Qui a fait la procédure ?<input value={signe} onChange={(ev) => setSigne(ev.target.value)} placeholder={p.signePar || 'Prénom'} autoFocus /></label>
          <div className="mo-pap-pied">
            <button className="mo-bt g" onClick={() => setSigner(false)}><Ico d={I.chevL} />Revenir</button>
            <button className="mo-bt grand" disabled={(!signe.trim() && !apercu) || envoi} onClick={async () => { setEnvoi(true); const ok = await onFin(signe.trim() || 'Aperçu'); setEnvoi(false); if (ok && apercu) onFermer() }}>
              <Ico d={I.check} />{apercu ? 'Terminer l\'aperçu' : envoi ? 'Signature…' : 'Signer'}
            </button>
          </div>
        </div>
      ) : (
        <>
          <div className="mo-pap-corps">
            <div className="mo-pap-photo" style={e.media ? { backgroundImage: `url(${urlMedia(e.media)})` } : undefined}>
              {!e.media && <span>{etape + 1}</span>}
              {e.video && <button className="mo-video-bt sur" onClick={() => onVideo(e.video)}><Ico d={I.video} />Voir la vidéo</button>}
            </div>
            <div className="mo-pap-texte">
              <div className="mo-kick r">Étape {etape + 1}{e.titre ? ` · ${e.titre}` : ''}</div>
              <div className="mo-pap-consigne">{e.t}</div>
              {e.crit && <div className="mo-alerte grand"><Ico d={I.alerte} /><span><b>Point critique.</b> {e.crit}</span></div>}
              {e.duree && <div className="mo-chips"><span className="mo-chip"><Ico d={I.horl} />{e.duree} min</span></div>}
              <span className="mo-esp" />
              {e.fo && <><div className="mo-kick">Pas sûr ?</div><CarteFo f={etat.formations[e.fo]} code={e.fo} onClick={() => onFo(e.fo)} /></>}
            </div>
          </div>
          <div className="mo-pap-pied">
            <button className="mo-bt g" disabled={etape === 0} onClick={() => onEtape(etape - 1)}><Ico d={I.chevL} />Étape précédente</button>
            <button className="mo-bt grand" onClick={() => (etape + 1 < n ? onEtape(etape + 1) : setSigner(true))}><Ico d={I.check} />{etape + 1 < n ? 'Fait, étape suivante' : 'Fait, terminer'}</button>
          </div>
        </>
      )}
    </div>
  )
}

/* ------------------------------------------------------------------ formations, vidéo */

function CarteFo({ f, code, sous, onClick, court }: { f?: Formation; code: string; sous?: string; onClick: () => void; court?: boolean }) {
  return (
    <button className="mo-fo" onClick={onClick}>
      <span className="mo-fo-c">{code}</span>
      <span className="mo-fo-t">{f?.nom ?? code}<small>{sous ?? [f?.mo, f?.frequence].filter(Boolean).join(' · ')}</small></span>
      <span className="mo-fo-go">{court ? 'Guide ›' : 'Guide de formation ›'}</span>
    </button>
  )
}

function FicheFormation({ f, guide, onFermer }: { f: Formation; guide: string; onFermer: () => void }) {
  return (
    <div className="mo-voile" onClick={onFermer}>
      <div className="mo-fiche" onClick={(e) => e.stopPropagation()}>
        <div className="mo-kick r">{f.code}{f.mo ? ` · ${f.mo}` : ''}</div>
        <div className="mo-h1">{f.nom}</div>
        <dl>
          {f.frequence && <><dt>Fréquence</dt><dd>{f.frequence}</dd></>}
          {f.qui && <><dt>Formé et validé par</dt><dd>{f.qui}</dd></>}
          {f.par && f.par !== '—' && <><dt>Mise en œuvre</dt><dd>{f.par}</dd></>}
        </dl>
        <div className="mo-pap-pied">
          <button className="mo-bt g" onClick={onFermer}>Fermer</button>
          <a className="mo-bt grand" href={`${guide}?tablette=1#/manuel/formation/${f.code}`} target="_blank" rel="noopener">Ouvrir le guide de formation<Ico d={I.ext} /></a>
        </div>
      </div>
    </div>
  )
}

function Video({ url, onFermer }: { url: string; onFermer: () => void }) {
  const src = videoEmbed(url)
  useEffect(() => { if (!src) { window.open(url, '_blank', 'noopener'); onFermer() } }, [])
  if (!src) return null
  return (
    <div className="mo-voile" onClick={onFermer}>
      <div className="mo-video" onClick={(e) => e.stopPropagation()}>
        <iframe src={src} title="Vidéo" allow="autoplay; fullscreen; picture-in-picture" allowFullScreen />
        <button className="mo-bt g" onClick={onFermer}>Fermer</button>
      </div>
    </div>
  )
}

/* ------------------------------------------------------------------ le plan « type métro » */

/** Une couleur par ligne (poste), comme un plan de métro. */
const COUL_POSTE: Record<string, string> = { vente: '#8D1D2C', production: '#B5762E', traiteur: '#4E7A5A', responsable: '#2F5D8A' }
const ordreJour = (a: Proc, b: Proc) => MOMENTS_ORDRE.indexOf(a.moment) - MOMENTS_ORDRE.indexOf(b.moment) || (a.heure || '99').localeCompare(b.heure || '99') || a.code.localeCompare(b.code)
const court = (s: string, n: number) => (s.length > n ? s.slice(0, n - 1).trimEnd() + '…' : s)
const faitAujourdhui = (etat: Etat, id: number, poste?: string) => etat.execs.some((e) => e.procedureId === id && e.statut === 'fait' && (!poste || e.poste === poste))

/**
 * La première page de la tablette (client : « la première page est le choix du poste dans
 * les tuiles » puis « en type métro, que tout le monde ait toujours la structure en tête ») :
 * une ligne par poste, une station par procédure dans l'ordre de la journée (moments en
 * bandes), une procédure de plusieurs postes = une correspondance. Toucher une ligne (sa
 * tuile) = choisir son poste ; toucher une station = ouvrir la procédure.
 */
function PlanMetro({ etat, poste, onPoste, onOuvrir }: { etat: Etat; poste: string; onPoste: (k: string) => void; onOuvrir: (p: Proc) => void }) {
  const postes = Object.keys(etat.postes)
  const cols = etat.procedures.filter((p) => p.postes.length).sort(ordreJour)
  // largeur de la carte : les stations s'espacent pour tenir dans l'écran (défilement au-delà de 96 px par station)
  const carteRef = useRef<HTMLDivElement>(null)
  const [dispo, setDispo] = useState(860)
  useEffect(() => {
    const el = carteRef.current
    if (!el || typeof ResizeObserver === 'undefined') return
    const ro = new ResizeObserver(() => { if (el.clientWidth > 0) setDispo(el.clientWidth) })
    ro.observe(el)
    return () => ro.disconnect()
  }, [])
  const L = 0, T = 214, DY = 92
  // W = PAD + (n - 1)·CX + CX/2 + 150 = n·CX + 158 (la bande du premier moment ne sort pas à gauche ;
  // à droite, la place du nom penché de la dernière station)
  const CX = Math.max(96, Math.min(170, Math.floor((dispo - 158) / Math.max(1, cols.length))))
  const PAD = Math.ceil(CX / 2) + 8
  const W = Math.max(320, PAD + Math.max(0, cols.length - 1) * CX + Math.ceil(CX / 2) + 150)
  const H = T + (postes.length - 1) * DY + 70
  const xDe = (i: number) => L + PAD + i * CX
  const yDe = (k: string) => T + postes.indexOf(k) * DY
  // bandes des moments
  const bandes: { m: string; a: number; b: number }[] = []
  cols.forEach((p, i) => { const d = bandes[bandes.length - 1]; if (d && d.m === p.moment) d.b = i; else bandes.push({ m: p.moment, a: i, b: i }) })
  return (
    <div className="mo-plan">
      <div className="mo-plan-tete">
        <div><div className="mo-sur">{etat.magasin.nom}</div><div className="mo-h1">Le plan du manuel</div></div>
      </div>
      <div className="mo-plan-corps">
        <div className="mo-plan-tuiles" style={{ paddingTop: T - (DY - 12) / 2 }}>
          {postes.map((k) => {
            const l = etat.procedures.filter((p) => p.postes.includes(k))
            const f = l.filter((p) => faitAujourdhui(etat, p.id, k)).length
            return (
              <button key={k} className={'mo-tuile-ligne' + (k === poste ? ' on' : '')} style={{ height: DY - 12, borderColor: COUL_POSTE[k] }} onClick={() => onPoste(k)}>
                <i style={{ background: COUL_POSTE[k] }} />
                <span><b>{etat.postes[k]}</b><small>{l.length ? `${l.length} station${l.length > 1 ? 's' : ''} · ${f} faite${f > 1 ? 's' : ''} aujourd'hui` : 'aucune procédure'}</small></span>
              </button>
            )
          })}
        </div>
        <div className="mo-plan-carte" ref={carteRef}>
          <svg viewBox={`0 0 ${W} ${H}`} width={W} height={H} role="img" aria-label="Plan du manuel opératoire">
            {bandes.map((b, i) => (
              <g key={i}>
                <rect x={xDe(b.a) - CX / 2} y={T - 46} width={(b.b - b.a + 1) * CX} height={H - T + 20} rx={14} fill={i % 2 ? '#F6F1EA' : '#FBF8F3'} />
                <text x={xDe(b.a) - CX / 2 + 10} y={H - 14} className="mo-plan-moment">{court((etat.moments[b.m] ?? 'Au besoin').toUpperCase(), Math.floor(((b.b - b.a + 1) * CX - 16) / 8.5))}</text>
              </g>
            ))}
            {postes.map((k) => {
              const xs = cols.map((p, i) => (p.postes.includes(k) ? xDe(i) : null)).filter((x): x is number => x != null)
              const y = yDe(k)
              return xs.length
                ? <line key={k} x1={xs[0]} y1={y} x2={xs[xs.length - 1]} y2={y} stroke={COUL_POSTE[k]} strokeWidth={11} strokeLinecap="round" />
                : <line key={k} x1={PAD} y1={y} x2={PAD + 120} y2={y} stroke="#D6CDC1" strokeWidth={6} strokeDasharray="2 10" strokeLinecap="round" />
            })}
            {cols.map((p, i) => {
              const x = xDe(i)
              const ys = p.postes.filter((k) => postes.includes(k)).map(yDe).sort((a, b) => a - b)
              const fait = faitAujourdhui(etat, p.id)
              const corresp = ys.length > 1
              return (
                <g key={p.id} className="mo-plan-station" onClick={() => onOuvrir(p)} role="button" aria-label={`${p.code} ${p.titre}`}>
                  <text transform={`translate(${x - 4} ${T - 58}) rotate(-38)`} className="mo-plan-nom">
                    <tspan className="mo-plan-h">{p.heure ? p.heure + ' ' : ''}</tspan>{court(p.titre, 24)}
                  </text>
                  {corresp && <line x1={x} y1={ys[0]} x2={x} y2={ys[ys.length - 1]} stroke="#232220" strokeWidth={6} strokeLinecap="round" />}
                  {corresp && postes.filter((k) => !p.postes.includes(k)).map(yDe).filter((y) => y > ys[0] && y < ys[ys.length - 1])
                    .map((y) => <rect key={'p' + y} x={x - 6} y={y - 9} width={12} height={18} rx={3} fill="#FBF8F3" stroke="#232220" strokeWidth={2} />)}
                  {ys.map((y) => (
                    <circle key={y} cx={x} cy={y} r={corresp ? 12 : 10} fill={fait ? '#232220' : '#fff'} stroke={corresp ? '#232220' : COUL_POSTE[postes[(y - T) / DY]]} strokeWidth={4.5} />
                  ))}
                  {fait && ys.map((y) => <path key={'c' + y} d={`M${x - 5} ${y}l3.5 3.5 6.5-7`} fill="none" stroke="#fff" strokeWidth={2.4} strokeLinecap="round" strokeLinejoin="round" />)}
                  <rect x={x - CX / 2} y={T - 150} width={CX} height={H - T + 140} fill="transparent" />
                </g>
              )
            })}
          </svg>
        </div>
      </div>
      <div className="mo-plan-legende">
        <span><i className="st" />Station : une procédure</span>
        <span><i className="co" />Correspondance : plusieurs postes</span>
        <span><i className="fa" />Faite aujourd'hui</span>
      </div>
    </div>
  )
}

/** La ligne du poste en tête de « Ma journée » : où l'on en est dans la journée. */
function LigneMetro({ etat, poste, liste, onOuvrir }: { etat: Etat; poste: string; liste: Proc[]; onOuvrir: (p: Proc) => void }) {
  if (!liste.length) return null
  const coul = COUL_POSTE[poste] ?? '#8D1D2C'
  const etats = liste.map((p) => {
    const ex = etat.execs.filter((e) => e.procedureId === p.id && e.poste === poste)
    return ex.some((e) => e.statut === 'encours') ? 'encours' : ex.some((e) => e.statut === 'fait') ? 'fait' : 'afaire'
  })
  // ici = la procédure en cours, sinon la première qui reste à faire
  const enCours = etats.indexOf('encours')
  const ici = enCours >= 0 ? enCours : etats.findIndex((e) => e !== 'fait')
  return (
    <div className="mo-ligne" style={{ ['--coul' as string]: coul }}>
      <div className="mo-ligne-rail" />
      {liste.map((p, i) => (
        <button key={p.id} className={'mo-ligne-st ' + etats[i] + (i === ici ? ' ici' : '')} onClick={() => onOuvrir(p)}>
          {i === ici && <em>Vous êtes ici</em>}
          <i>{etats[i] === 'fait' && <svg viewBox="0 0 24 24"><path d="M6 12.5l4 4 8-8.5" /></svg>}</i>
          <span>{p.heure || etat.moments[p.moment] || ''}</span>
          <b>{court(p.titre, 34)}</b>
        </button>
      ))}
    </div>
  )
}

/* ───────────── Maquettes de la première page (choix du client) ───────────── */
type PlanProps = { etat: Etat; poste: string; onPoste: (k: string) => void; onOuvrir: (p: Proc) => void }
/** Le moment de la journée d'après l'horloge (repère « Maintenant »). */
function momentCourant(): string {
  const d = new Date(), m = d.getHours() * 60 + d.getMinutes()
  return m < 7 * 60 + 30 ? 'avant' : m < 18 * 60 ? 'service' : 'fermeture'
}
const MOMENTS_JOUR = ['avant', 'service', 'rush', 'fermeture']
const MOMENT_COURT: Record<string, string> = { avant: 'Avant ouv.', service: 'Service', rush: 'Après rush', fermeture: 'Fermeture', semaine: 'La semaine', besoin: 'Au besoin' }
function StructureJour({ etat }: { etat: Etat }) {
  const ici = momentCourant()
  return (
    <div className="mo-sj">
      {MOMENTS_JOUR.map((m, i) => (
        <div key={m} className={'mo-sj-et' + (m === ici ? ' on' : '')}>
          <span className="mo-sj-n">{i + 1}</span>
          <span className="mo-sj-t">{etat.moments[m] ?? m}</span>
          {m === ici && <em>Maintenant</em>}
        </div>
      ))}
    </div>
  )
}

/** A — quatre grandes tuiles, la journée en tête. */
function PlanTuiles({ etat, poste, onPoste }: PlanProps) {
  const postes = Object.keys(etat.postes)
  return (
    <div className="mo-plan">
      <div className="mo-plan-tete"><div><div className="mo-sur">{etat.magasin.nom}</div><div className="mo-h1">Quel est votre poste ?</div></div></div>
      <StructureJour etat={etat} />
      <div className="mo-pt-grille">
        {postes.map((k) => {
          const l = etat.procedures.filter((p) => p.postes.includes(k)).sort(ordreJour)
          const f = l.filter((p) => faitAujourdhui(etat, p.id, k)).length
          const restent = l.filter((p) => !faitAujourdhui(etat, p.id, k))
          return (
            <button key={k} className={'mo-pt' + (k === poste ? ' on' : '')} style={{ ['--coul' as string]: COUL_POSTE[k] }} onClick={() => onPoste(k)}>
              <div className="mo-pt-haut">
                <b>{etat.postes[k]}</b>
                <span>{l.length ? `${f} / ${l.length} faites` : 'Aucune procédure'}</span>
              </div>
              <div className="mo-pt-barre"><i style={{ width: l.length ? `${(100 * f) / l.length}%` : 0 }} /></div>
              <ol>
                {restent.slice(0, 4).map((p) => (
                  <li key={p.id}><span>{p.heure || MOMENT_COURT[p.moment] || ''}</span>{p.titre}</li>
                ))}
                {restent.length > 4 && <li className="plus">+ {restent.length - 4} autres</li>}
                {!restent.length && l.length > 0 && <li className="fini">Tout est fait pour aujourd'hui</li>}
              </ol>
            </button>
          )
        })}
      </div>
    </div>
  )
}

/** B — le tableau de la journée : postes en lignes, moments en colonnes. */
function PlanTableau({ etat, poste, onPoste, onOuvrir }: PlanProps) {
  const postes = Object.keys(etat.postes)
  const moms = MOMENTS_ORDRE.filter((m) => m && etat.procedures.some((p) => p.moment === m && p.postes.length))
  const ici = momentCourant()
  return (
    <div className="mo-plan">
      <div className="mo-plan-tete"><div><div className="mo-sur">{etat.magasin.nom}</div><div className="mo-h1">La journée du magasin</div></div></div>
      <div className={'mo-tb' + (/[?&]tuile=[456]/.test(window.location.search) ? ' mini' : '')} style={{ gridTemplateColumns: `190px repeat(${moms.length}, minmax(150px, 1fr))` }}>
        <div className="mo-tb-coin">Poste</div>
        {moms.map((m) => <div key={m} className={'mo-tb-col' + (m === ici ? ' on' : '')}>{etat.moments[m]}{m === ici && <em>Maintenant</em>}</div>)}
        {postes.map((k) => (
          <Fragment key={k}>
            <TuilePoste etat={etat} k={k} on={k === poste} onPoste={onPoste} onOuvrir={onOuvrir} />
            {moms.map((m) => (
              <div key={m} className={'mo-tb-case' + (m === ici ? ' on' : '')}>
                {etat.procedures.filter((p) => p.postes.includes(k) && p.moment === m).sort(ordreJour).map((p) => {
                  const fait = faitAujourdhui(etat, p.id, k)
                  return (
                    <button key={p.id} className={'mo-tb-p' + (fait ? ' fait' : '')} style={{ ['--coul' as string]: COUL_POSTE[k] }} onClick={() => onOuvrir(p)}>
                      {p.heure && <span>{p.heure}</span>}{p.titre}{fait && <Ico d={I.check} />}
                    </button>
                  )
                })}
              </div>
            ))}
          </Fragment>
        ))}
      </div>
    </div>
  )
}

/** C — une ligne droite par poste, noms à l'horizontale. */
function PlanLignes({ etat, poste, onPoste, onOuvrir }: PlanProps) {
  const postes = Object.keys(etat.postes)
  return (
    <div className="mo-plan">
      <div className="mo-plan-tete"><div><div className="mo-sur">{etat.magasin.nom}</div><div className="mo-h1">Les lignes du magasin</div></div></div>
      <div className="mo-pl">
        {postes.map((k) => {
          const l = etat.procedures.filter((p) => p.postes.includes(k)).sort(ordreJour)
          const f = l.filter((p) => faitAujourdhui(etat, p.id, k)).length
          return (
            <div key={k} className={'mo-pl-rang' + (k === poste ? ' on' : '')}>
              <button className="mo-pl-poste" style={{ ['--coul' as string]: COUL_POSTE[k] }} onClick={() => onPoste(k)}>
                <b>{etat.postes[k]}</b><span>{l.length ? `${f} / ${l.length} faites` : 'Aucune procédure'}</span><small>Ma journée ›</small>
              </button>
              <div className="mo-pl-ligne">
                {l.length ? <LigneMetro etat={etat} poste={k} liste={l} onOuvrir={onOuvrir} /> : <div className="mo-vide">Aucune procédure publiée pour ce poste.</div>}
              </div>
            </div>
          )
        })}
      </div>
    </div>
  )
}

/** Pictogrammes au trait des postes (couleur du texte, jamais d'image en couleur). */
const PICTO_POSTE: Record<string, string> = {
  vente: 'M5 8h14l-1.2 12H6.2zM9 8V6.5a3 3 0 0 1 6 0V8',
  production: 'M3.5 5h17v14h-17zM3.5 9h17M7 12.5h10v3.5H7zM7 7h.01M10 7h.01',
  traiteur: 'M12 4a8 8 0 1 0 0 16 8 8 0 0 0 0-16zM12 8.5a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7z',
  responsable: 'M9 3.5h6v3H9zM7 5H5.5v15.5h13V5H17M8.5 13l2.5 2.5 4.5-5',
}
/** La tuile d'un poste dans le tableau — trois propositions (?tuile=1|2|3). */
function TuilePoste({ etat, k, on, onPoste, onOuvrir }: { etat: Etat; k: string; on: boolean; onPoste: (k: string) => void; onOuvrir: (p: Proc) => void }) {
  const v = /[?&]tuile=([1-6])/.exec(window.location.search)?.[1] ?? '0'
  const l = etat.procedures.filter((p) => p.postes.includes(k)).sort(ordreJour)
  const f = l.filter((p) => faitAujourdhui(etat, p.id, k)).length
  const suivante = l.find((p) => !faitAujourdhui(etat, p.id, k))
  const st = { ['--coul' as string]: COUL_POSTE[k] }
  const picto = <svg className="mo-tp-picto" viewBox="0 0 24 24" aria-hidden="true"><path d={PICTO_POSTE[k] ?? PICTO_POSTE.vente} /></svg>
  if (v === '1') return (
    <button className={'mo-tp1' + (on ? ' on' : '')} style={st} onClick={() => onPoste(k)}>
      {picto}
      <b>{etat.postes[k]}</b>
      <span>{l.length ? `${f} / ${l.length} faites` : 'Aucune procédure'}</span>
      <div className="mo-tp1-barre"><i style={{ width: l.length ? `${(100 * f) / l.length}%` : 0 }} /></div>
      <small>Ma journée ›</small>
    </button>
  )
  if (v === '2') {
    const r = 21, c = 2 * Math.PI * r, part = l.length ? f / l.length : 0
    return (
      <button className={'mo-tp2' + (on ? ' on' : '')} style={st} onClick={() => onPoste(k)}>
        <div className="mo-tp2-haut">
          <span className="mo-tp2-ic">{picto}</span>
          <svg className="mo-tp2-anneau" viewBox="0 0 54 54" aria-hidden="true">
            <circle cx="27" cy="27" r={r} fill="none" stroke="#EFE9E1" strokeWidth="6" />
            <circle cx="27" cy="27" r={r} fill="none" stroke={COUL_POSTE[k]} strokeWidth="6" strokeLinecap="round" strokeDasharray={`${c * part} ${c}`} transform="rotate(-90 27 27)" />
            <text x="27" y="31.5" textAnchor="middle">{f}/{l.length}</text>
          </svg>
        </div>
        <b>{etat.postes[k]}</b>
        {suivante ? <span><em>Suivante</em>{suivante.heure ? suivante.heure + ' · ' : ''}{suivante.titre}</span> : <span>{l.length ? 'Tout est fait' : 'Aucune procédure'}</span>}
      </button>
    )
  }
  if (v === '3') return (
    <div className={'mo-tp3' + (on ? ' on' : '')} style={st}>
      <button className="mo-tp3-nom" onClick={() => onPoste(k)}>{picto}<b>{etat.postes[k]}</b><span>›</span></button>
      <div className="mo-tp3-pts" aria-label={`${f} sur ${l.length} faites`}>{l.map((p) => <i key={p.id} className={faitAujourdhui(etat, p.id, k) ? 'f' : ''} />)}</div>
      {suivante
        ? <button className="mo-tp3-suiv" onClick={() => onOuvrir(suivante)}><em>À faire maintenant</em><span>{suivante.heure || MOMENT_COURT[suivante.moment] || ''}</span>{suivante.titre}</button>
        : <div className="mo-tp3-fini">{l.length ? 'Tout est fait' : 'Aucune procédure'}</div>}
    </div>
  )
  const nb = l.length ? `${f} sur ${l.length}` : 'Aucune procédure'
  if (v === '4') return (
    <button className={'mo-tm4' + (on ? ' on' : '')} style={st} onClick={() => onPoste(k)}>
      <span className="mo-tm-nom"><i />{etat.postes[k]}</span>
      <span className="mo-tm-nb">{nb}</span>
      <span className="mo-tm-fil"><i style={{ width: l.length ? `${(100 * f) / l.length}%` : 0 }} /></span>
    </button>
  )
  if (v === '5') return (
    <button className={'mo-tm5' + (on ? ' on' : '')} style={st} onClick={() => onPoste(k)}>
      <span className="mo-tm5-nom">{etat.postes[k]}</span>
      <span className="mo-tm5-trait" />
      {suivante
        ? <span className="mo-tm5-suiv"><small>Ensuite</small>{suivante.heure ? suivante.heure + '  ' : ''}{suivante.titre}</span>
        : <span className="mo-tm5-suiv"><small>{l.length ? 'Tout est fait' : 'Aucune procédure'}</small></span>}
      <span className="mo-tm-nb">{nb}</span>
    </button>
  )
  if (v === '6') {
    const r = 23, c = 2 * Math.PI * r, part = l.length ? f / l.length : 0
    return (
      <button className={'mo-tm6' + (on ? ' on' : '')} style={st} onClick={() => onPoste(k)}>
        <span className="mo-tm6-anneau">
          <svg viewBox="0 0 56 56" aria-hidden="true">
            <circle cx="28" cy="28" r={r} fill="none" stroke="rgba(35,34,32,.08)" strokeWidth="3" />
            {part > 0 && <circle cx="28" cy="28" r={r} fill="none" stroke={COUL_POSTE[k]} strokeWidth="3" strokeLinecap="round" strokeDasharray={`${c * part} ${c}`} transform="rotate(-90 28 28)" />}
          </svg>
          <svg className="mo-tp-picto" viewBox="0 0 24 24" aria-hidden="true"><path d={PICTO_POSTE[k] ?? PICTO_POSTE.vente} /></svg>
        </span>
        <span className="mo-tm-nom">{etat.postes[k]}</span>
        <span className="mo-tm-nb">{nb}</span>
      </button>
    )
  }
  return (
    <button className={'mo-tb-poste' + (on ? ' on' : '')} style={st} onClick={() => onPoste(k)}>
      <b>{etat.postes[k]}</b>
      <span>{l.length} procédures ›</span>
    </button>
  )
}
