/**
 * Application de formation L'Atelier By (client, 4 nov. 2026) — UNE adresse, deux rôles choisis
 * par le jeton du lien (ou du QR code) :
 *  - `#f=<jeton>` : le FORMATEUR. Un lien par formateur, pour tous ses blocs et tous ses candidats.
 *    En fin de bloc il dit pour chaque compétence « Réussi » ou « Pas réussi » et, pour les formations
 *    pratiques, note les 5 pôles de 1 à 5 (finition, fiche technique…) avec leur graphique « spider »
 *    (client, 4 nov. 2026, maquette validée), ajoute au moins une photo,
 *    signe, et fait signer le candidat sur le même téléphone. Un bloc validé est verrouillé.
 *  - `#c=<jeton>` : le CANDIDAT. Son avancement bloc par bloc et son rapport PDF.
 * Le jeton est gardé sur l'appareil : l'application installée (écran d'accueil) se rouvre seule.
 * Textes fixes FR / NL ci-dessous (relus, jamais d'IA). Règles serveur : formation/src/suivi_franchise/formation.php.
 */
import { useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react'

type Lang = 'fr' | 'nl'
type Phase = 'pre' | 'ouv' | 'con'
type Item = { id: string; fr: string; nl: string; dfr: string; dnl: string; fo: string; phase: Phase; bloq: boolean; poles: boolean; crit?: string; critNl?: string; fiche?: string; ficheNom?: string; video?: string; renouv?: number }
/** Réussi ou pas, les 5 pôles (1 à 5) ; les validations d'avant n'ont que niveau / cible / etat. */
type Resultat = { reussi?: boolean; poles?: number[] | null; bloq?: boolean; niveau?: number; cible?: number; etat?: 'acquis' | 'revoir'; com?: string }
type NomPole = { fr: string; nl: string }
type Validation = {
  items: Record<string, Resultat>; du: string; au: string; heures: string; lieu: string; commentaire: string
  valideLe: string; formateur: string; sigFormateur?: string; sigCandidat?: string
}
type Bloc = { n: number; fr: string; nl: string; role: string; roleNl: string; fo: string; items: Item[]; formateur: string; photos: number[]; validation: Validation | null }
export type VueC = { role: 'c'; nom: string; lang: string; zone: string; nomsPoles: NomPole[]; blocs: Bloc[]; complet: boolean; manque: string[]; requis: number; acquis: number; continu: number; continuAcquis: number }
type VueF = { role: 'f'; nom: string; nomsPoles: NomPole[]; candidats: { nom: string; lang: string; zone: string; blocs: Bloc[] }[] }

const API = '../api'
const T = {
  fr: {
    titreC: 'Ma formation', titreF: 'Mes formations', blocs: 'blocs validés', comp: 'compétences acquises sur', aVenir: 'à venir',
    designer: 'Formateur à désigner', rapport: 'Mon rapport de formation (PDF)', aucun: 'Aucun candidat ne vous est confié pour le moment.',
    lienKo: 'Ce lien n’est plus valable. Demandez un nouveau lien à L’Atelier By.', reseau: 'Connexion impossible. Vérifiez le réseau puis réessayez.',
    reessayer: 'Réessayer', candidat: 'Candidat', formateur: 'Formateur', formation: 'Formation', du: 'Du', au: 'Au', heures: 'Heures', lieu: 'Lieu',
    aConfirmer: 'Compétences à confirmer', acquise: 'Acquise', revoir: 'À revoir', commentaire: 'Commentaire', remarque: 'Remarque générale',
    photos: 'Photos de la formation (au moins 1)', ajouter: 'Ajouter une photo', signatures: 'Signatures', sigF: 'Le formateur', sigC: 'Le candidat',
    signer: 'Signer ici', effacer: 'Effacer', valider: 'Valider le bloc', envoi: 'Envoi…', retour: 'Retour',
    manque: (n: number) => `Encore ${n} point${n > 1 ? 's' : ''} à confirmer`, manquePhoto: 'Ajoutez au moins une photo', manqueSig: 'Les deux signatures sont nécessaires',
    valideLe: 'Validé le', verrou: 'Bloc validé et signé. Pour le corriger, demandez à L’Atelier By de le rouvrir.',
    aValider: 'à valider', fait: 'validé', ko: 'Impossible d’enregistrer', retirer: 'Retirer', photoKo: 'Photo refusée (format ou taille).',
    confirmer: 'Valider ce bloc ? Il ne pourra plus être modifié ici.', voirPhoto: 'Photo',
    phases: { pre: 'Pré-ouverture', ouv: 'Ouverture', con: 'Continu' } as Record<Phase, string>,
    reussiSi: 'Réussi si', ficheTech: 'Fiche technique', video: 'Vidéo', renouv: 'À renouveler tous les', mois: 'mois', reussi: 'Réussi', pasReussi: 'Pas réussi', bloquante: 'Bloquante', nonBloquante: 'Non bloquante', resultatPoles: 'Compétences : résultat et pôles', aNoterPoles: 'pôles à noter', profil: 'Mon profil (5 pôles)', manquePoles: 'Notez les 5 pôles des formations pratiques',
    aNoter: 'à noter',
    attestation: 'Mon attestation de fin de formation (PDF)', pasFini: 'Attestation disponible à la fin de la formation initiale', requis: 'compétences exigées au niveau visé', continuTxt: 'formation continue',
  },
  nl: {
    titreC: 'Mijn opleiding', titreF: 'Mijn opleidingen', blocs: 'blokken gevalideerd', comp: 'competenties verworven op', aVenir: 'gepland',
    designer: 'Opleider aan te duiden', rapport: 'Mijn opleidingsrapport (PDF)', aucun: 'Er is u momenteel geen kandidaat toevertrouwd.',
    lienKo: 'Deze link is niet meer geldig. Vraag een nieuwe link aan L’Atelier By.', reseau: 'Geen verbinding. Controleer het netwerk en probeer opnieuw.',
    reessayer: 'Opnieuw', candidat: 'Kandidaat', formateur: 'Opleider', formation: 'Opleiding', du: 'Van', au: 'Tot', heures: 'Uren', lieu: 'Plaats',
    aConfirmer: 'Te bevestigen competenties', acquise: 'Verworven', revoir: 'Te herhalen', commentaire: 'Opmerking', remarque: 'Algemene opmerking',
    photos: 'Foto’s van de opleiding (minstens 1)', ajouter: 'Foto toevoegen', signatures: 'Handtekeningen', sigF: 'De opleider', sigC: 'De kandidaat',
    signer: 'Hier tekenen', effacer: 'Wissen', valider: 'Blok valideren', envoi: 'Verzenden…', retour: 'Terug',
    manque: (n: number) => `Nog ${n} punt${n > 1 ? 'en' : ''} te bevestigen`, manquePhoto: 'Voeg minstens één foto toe', manqueSig: 'Beide handtekeningen zijn nodig',
    valideLe: 'Gevalideerd op', verrou: 'Blok gevalideerd en ondertekend. Vraag L’Atelier By om het te heropenen om het te corrigeren.',
    aValider: 'te valideren', fait: 'gevalideerd', ko: 'Opslaan mislukt', retirer: 'Verwijderen', photoKo: 'Foto geweigerd (formaat of grootte).',
    confirmer: 'Dit blok valideren? Het kan hier daarna niet meer gewijzigd worden.', voirPhoto: 'Foto',
    phases: { pre: 'Vóór de opening', ouv: 'Opening', con: 'Doorlopend' } as Record<Phase, string>,
    reussiSi: 'Geslaagd als', ficheTech: 'Technische fiche', video: 'Video', renouv: 'Te hernieuwen om de', mois: 'maanden', reussi: 'Geslaagd', pasReussi: 'Niet geslaagd', bloquante: 'Blokkerend', nonBloquante: 'Niet blokkerend', resultatPoles: 'Competenties: resultaat en polen', aNoterPoles: 'polen te scoren', profil: 'Mijn profiel (5 polen)', manquePoles: 'Scoor de 5 polen van de praktijkopleidingen',
    aNoter: 'te noteren',
    attestation: 'Mijn attest van einde opleiding (PDF)', pasFini: 'Attest beschikbaar aan het einde van de initiële opleiding', requis: 'vereiste competenties op het beoogde niveau', continuTxt: 'permanente opleiding',
  },
}

const lire = (k: string) => { try { return localStorage.getItem(k) || '' } catch { return '' } }
const ecrire = (k: string, v: string) => { try { if (v) localStorage.setItem(k, v); else localStorage.removeItem(k) } catch { /* stockage fermé */ } }
const dateFr = (d: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(d || ''); return m ? `${m[3]}/${m[2]}/${m[1]}` : '' }
const dateCourte = (d: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(d || ''); return m ? `${m[3]}/${m[2]}` : '' }
const auj = () => new Date().toISOString().slice(0, 10)

/** Le jeton : celui de l'adresse (#f= / #c=), sinon celui gardé sur l'appareil. */
function jeton(): { role: 'f' | 'c'; t: string } | null {
  const m = /^#?(f|c)=([0-9a-f]{32})/.exec(location.hash)
  if (m) { ecrire('atelierby.formation.jeton', `${m[1]}=${m[2]}`); return { role: m[1] as 'f' | 'c', t: m[2] } }
  const g = /^(f|c)=([0-9a-f]{32})$/.exec(lire('atelierby.formation.jeton'))
  return g ? { role: g[1] as 'f' | 'c', t: g[2] } : null
}

async function appel<R>(chemin: string, opts: { method?: string; body?: unknown } = {}): Promise<{ ok: boolean; status: number; data: R | null }> {
  try {
    const r = await fetch(API + chemin, { method: opts.method ?? 'GET', headers: opts.body !== undefined ? { 'Content-Type': 'application/json' } : {}, body: opts.body !== undefined ? JSON.stringify(opts.body) : undefined, cache: 'no-store' })
    let data: R | null = null
    try { data = await r.json() } catch { /* corps vide */ }
    return { ok: r.ok, status: r.status, data }
  } catch { return { ok: false, status: 0, data: null } }
}

/** Réduit une photo de téléphone (3 à 8 Mo) à 1280 px, JPEG : l'envoi reste léger. */
async function reduire(f: File): Promise<string> {
  const url = URL.createObjectURL(f)
  try {
    const img = await new Promise<HTMLImageElement>((ok, ko) => { const i = new Image(); i.onload = () => ok(i); i.onerror = ko; i.src = url })
    const r = Math.min(1, 1280 / Math.max(img.naturalWidth, img.naturalHeight))
    const c = document.createElement('canvas')
    c.width = Math.round(img.naturalWidth * r); c.height = Math.round(img.naturalHeight * r)
    c.getContext('2d')!.drawImage(img, 0, 0, c.width, c.height)
    return c.toDataURL('image/jpeg', 0.82)
  } finally { URL.revokeObjectURL(url) }
}

/** Zone de signature au doigt (PNG transparent). */
function Signature({ titre, nom, valeur, onChange, t }: { titre: string; nom: string; valeur: string; onChange: (v: string) => void; t: typeof T.fr }) {
  const ref = useRef<HTMLCanvasElement>(null)
  const dessine = useRef(false)
  const traits = useRef(0)
  useEffect(() => {
    const c = ref.current!
    const r = window.devicePixelRatio || 1
    c.width = c.clientWidth * r; c.height = c.clientHeight * r
    const x = c.getContext('2d')!
    x.scale(r, r); x.lineWidth = 2.2; x.lineCap = 'round'; x.lineJoin = 'round'; x.strokeStyle = '#232220'
  }, [])
  const pos = (e: React.PointerEvent) => { const b = ref.current!.getBoundingClientRect(); return [e.clientX - b.left, e.clientY - b.top] }
  const down = (e: React.PointerEvent) => { e.preventDefault(); ref.current!.setPointerCapture(e.pointerId); dessine.current = true; const [a, b] = pos(e); const x = ref.current!.getContext('2d')!; x.beginPath(); x.moveTo(a, b) }
  const move = (e: React.PointerEvent) => { if (!dessine.current) return; const [a, b] = pos(e); const x = ref.current!.getContext('2d')!; x.lineTo(a, b); x.stroke(); traits.current++ }
  const up = () => { if (!dessine.current) return; dessine.current = false; if (traits.current > 4) onChange(ref.current!.toDataURL('image/png')) }
  const effacer = () => { const c = ref.current!; c.getContext('2d')!.clearRect(0, 0, c.width, c.height); traits.current = 0; onChange('') }
  return (
    <div className="fo-sig">
      <div className="fo-sig-t"><span>{titre} · <b>{nom}</b></span>{valeur && <button type="button" onClick={effacer}>{t.effacer}</button>}</div>
      <canvas ref={ref} onPointerDown={down} onPointerMove={move} onPointerUp={up} onPointerCancel={up} />
      {!valeur && <span className="fo-sig-vide">{t.signer}</span>}
    </div>
  )
}

const titreBloc = (b: Bloc, l: Lang) => `${b.n}. ${l === 'nl' ? b.nl : b.fr}`
/** Acquis = réussi ; une validation d'avant garde son état. */
const etatDe = (r?: Resultat) => (r?.reussi !== undefined ? (r.reussi ? 'acquis' : 'revoir') : r?.niveau && r.cible ? (r.niveau >= r.cible ? 'acquis' : 'revoir') : r?.etat ?? '')
const moyennes = (rs: (Resultat | undefined)[]): number[] | null => {
  const ps = rs.map((r) => r?.poles).filter((p): p is number[] => Array.isArray(p) && p.length === 5)
  return ps.length ? [0, 1, 2, 3, 4].map((k) => Math.round((ps.reduce((a, p) => a + p[k], 0) / ps.length) * 10) / 10) : null
}

/** Le graphique « spider » des 5 pôles (0 = pas encore noté). */
function Spider({ vals, noms, lang, taille = 200 }: { vals: number[]; noms: NomPole[]; lang: Lang; taille?: number }) {
  const m = 96; const W = taille + 2 * m; const c = taille / 2; const R = taille * 0.36
  const pt = (i: number, v: number) => [m + c + R * (v / 5) * Math.sin((2 * Math.PI * i) / 5), c - R * (v / 5) * Math.cos((2 * Math.PI * i) / 5) + 12]
  const poly = (vs: number[]) => vs.map((v, i) => pt(i, v).map((x) => x.toFixed(1)).join(',')).join(' ')
  return (
    <svg viewBox={`0 0 ${W} ${taille + 24}`} style={{ width: '100%', maxWidth: W, display: 'block', margin: '0 auto' }} role="img" aria-label="5 pôles">
      {[1, 2, 3, 4, 5].map((k) => <polygon key={k} points={poly([k, k, k, k, k])} fill="none" stroke="#E5DED4" />)}
      {[0, 1, 2, 3, 4].map((i) => { const [x, y] = pt(i, 5); const [x0, y0] = pt(i, 0); return <line key={i} x1={x0} y1={y0} x2={x} y2={y} stroke="#E5DED4" /> })}
      <polygon points={poly(vals)} fill="#8D1D2C" fillOpacity={0.18} stroke="#8D1D2C" strokeWidth={2} />
      {vals.map((v, i) => { const [x, y] = pt(i, v); return v ? <circle key={i} cx={x} cy={y} r={3} fill="#8D1D2C" /> : null })}
      {noms.map((n, i) => {
        const [x, y] = pt(i, 6.1)
        const anc = Math.abs(x - (m + c)) < 6 ? 'middle' : x > m + c ? 'start' : 'end'
        // Un nom long passe sur deux lignes : jamais coupé au bord.
        const nom = lang === 'nl' ? n.nl : n.fr
        const sp = nom.length > 16 ? nom.lastIndexOf(' ', Math.ceil(nom.length / 2)) : -1
        const lignes = sp > 0 ? [nom.slice(0, sp), nom.slice(sp + 1)] : [nom]
        const v = vals[i] ? String(vals[i]).replace('.', ',') : '–'
        return (
          <text key={i} x={x} y={y + 4 - (lignes.length - 1) * 6} fontSize={11} textAnchor={anc} fill="#5E5852">
            {lignes.map((l, k) => <tspan key={k} x={x} dy={k ? 13 : 0}>{l}{k === lignes.length - 1 && <tspan fontWeight={600} fill="#232220"> {v}</tspan>}</tspan>)}
          </text>
        )
      })}
    </svg>
  )
}

/** Formateur : valider un bloc pour un candidat. */
function ValiderBloc({ cand, bloc, tok, lang, noms, retour, recharger }: { cand: VueF['candidats'][number]; bloc: Bloc; tok: string; lang: Lang; noms: NomPole[]; retour: () => void; recharger: () => void }) {
  const t = T[lang]
  const v = bloc.validation
  const [du, setDu] = useState(v?.du || auj())
  const [au, setAu] = useState(v?.au || auj())
  const [heures, setHeures] = useState(v?.heures || '')
  const [lieu, setLieu] = useState(v?.lieu || '')
  const [res, setRes] = useState<Record<string, Resultat>>({})
  const [rem, setRem] = useState(v?.commentaire || '')
  const [photos, setPhotos] = useState<number[]>(bloc.photos)
  const [sigF, setSigF] = useState('')
  const [sigC, setSigC] = useState('')
  const [envoi, setEnvoi] = useState(false)
  const [err, setErr] = useState('')
  const fichier = useRef<HTMLInputElement>(null)
  const ident = { t: tok, prospect: cand.nom, bloc: bloc.n }
  const manque = bloc.items.filter((i) => res[i.id]?.reussi === undefined).length
  const polesManquent = bloc.items.some((i) => i.poles && (res[i.id]?.poles ?? []).filter((x) => x > 0).length < 5)

  const ajouter = async (fs: FileList | null) => {
    setErr('')
    for (const f of Array.from(fs ?? [])) {
      let data = ''
      try { data = await reduire(f) } catch { setErr(t.photoKo); continue }
      const r = await appel<{ id: number }>('/formation-app/photo', { method: 'POST', body: { ...ident, data } })
      if (r.ok && r.data?.id) setPhotos((p) => [...p, r.data!.id]); else setErr(t.photoKo)
    }
    if (fichier.current) fichier.current.value = ''
  }
  const retirer = async (id: number) => {
    const r = await appel('/formation-app/photo', { method: 'DELETE', body: { ...ident, id } })
    if (r.ok) setPhotos((p) => p.filter((x) => x !== id))
  }
  const valider = async () => {
    if (!window.confirm(t.confirmer)) return
    setEnvoi(true); setErr('')
    const r = await appel('/formation-app/valider', { method: 'POST', body: { ...ident, du, au, heures, lieu, commentaire: rem, items: res, sigFormateur: sigF, sigCandidat: sigC } })
    setEnvoi(false)
    if (r.ok) { recharger(); retour() } else setErr(`${t.ko} (${(r.data as { error?: string } | null)?.error ?? r.status})`)
  }
  const raison = manque ? t.manque(manque) : polesManquent ? t.manquePoles : !photos.length ? t.manquePhoto : !sigF || !sigC ? t.manqueSig : ''

  return (
    <div className="fo">
      <div className="fo-tete">
        <button className="fo-retour" onClick={retour} aria-label={t.retour}>‹</button>
        <div className="fo-tete-t">
          <h1>{lang === 'nl' ? 'Blok' : 'Bloc'} {bloc.n} · {lang === 'nl' ? bloc.nl : bloc.fr}</h1>
          <p>{t.candidat} : {cand.nom}{cand.zone ? ` · ${cand.zone}` : ''} · {t.formateur} : {bloc.formateur}</p>
        </div>
      </div>
      {v ? (
        <div className="fo-corps">
          <div className="fo-ok">✓ {t.valideLe} {dateFr(v.valideLe)} · {v.formateur}</div>
          <p className="fo-note">{t.verrou}</p>
          <div className="fo-k">{t.aConfirmer}</div>
          {bloc.items.map((i) => (
            <div className="fo-it" key={i.id}>
              <div className="fo-it-t"><b>{lang === 'nl' ? i.nl : i.fr}</b><span>{(v.items[i.id]?.bloq ?? i.bloq) ? t.bloquante : t.nonBloquante} · {t.phases[i.phase]}{Array.isArray(v.items[i.id]?.poles) ? ` · ${v.items[i.id]!.poles!.join(' · ')}` : ''}</span></div>
              <span className={`fo-res ${etatDe(v.items[i.id]) === 'acquis' ? 'ok' : 'rv'}`}>{etatDe(v.items[i.id]) === 'acquis' ? t.reussi : t.pasReussi}</span>
            </div>
          ))}
          {photos.length > 0 && <>
            <div className="fo-k">{t.photos}</div>
            <div className="fo-ph">{photos.map((id) => <img key={id} src={`${API}/formation-app/photo?t=${tok}&id=${id}`} alt={t.voirPhoto} />)}</div>
          </>}
          <div className="fo-k">{t.signatures}</div>
          <div className="fo-sigs-v">
            {v.sigFormateur && <figure><img src={v.sigFormateur} alt="" /><figcaption>{t.sigF} · {v.formateur}</figcaption></figure>}
            {v.sigCandidat && <figure><img src={v.sigCandidat} alt="" /><figcaption>{t.sigC} · {cand.nom}</figcaption></figure>}
          </div>
        </div>
      ) : (
        <div className="fo-corps">
          <div className="fo-k">{t.formation}</div>
          <div className="fo-champs">
            <label><span>{t.du}</span><input type="date" value={du} onChange={(e) => setDu(e.target.value)} /></label>
            <label><span>{t.au}</span><input type="date" value={au} onChange={(e) => setAu(e.target.value)} /></label>
          </div>
          <div className="fo-champs">
            <label className="court"><span>{t.heures}</span><input inputMode="decimal" value={heures} onChange={(e) => setHeures(e.target.value)} /></label>
            <label><span>{t.lieu}</span><input value={lieu} onChange={(e) => setLieu(e.target.value)} /></label>
          </div>
          <div className="fo-k">{t.resultatPoles}</div>
          {bloc.items.map((i) => {
            const r = res[i.id]
            const poser = (x: Partial<Resultat>) => setRes((o) => ({ ...o, [i.id]: { ...o[i.id], ...x } }))
            const pl = r?.poles ?? [0, 0, 0, 0, 0]
            return (
              <div className="fo-it" key={i.id}>
                <div className="fo-it-t"><b>{lang === 'nl' ? i.nl : i.fr}</b></div>
                <Critere i={i} lang={lang} t={t} />
                <div className="fo-tags"><span className={i.bloq ? 'bl' : ''}>{i.bloq ? t.bloquante : t.nonBloquante}</span><span>{t.phases[i.phase]}</span></div>
                <div className="fo-rr">
                  <button type="button" className={r?.reussi === true ? 'on ok' : ''} onClick={() => poser({ reussi: true })}>{r?.reussi === true ? '✓ ' : ''}{t.reussi}</button>
                  <button type="button" className={r?.reussi === false ? 'on rv' : ''} onClick={() => poser({ reussi: false })}>{t.pasReussi}</button>
                </div>
                {i.poles && <>
                  {noms.map((n, k) => (
                    <div className="fo-pole" key={k}>
                      <span>{lang === 'nl' ? n.nl : n.fr}</span>
                      <span className="fo-notes">
                        {[1, 2, 3, 4, 5].map((x) => (
                          <button type="button" key={x} className={pl[k] === x ? 'on' : ''} onClick={() => poser({ poles: pl.map((y, z) => (z === k ? x : y)) })}>{x}</button>
                        ))}
                      </span>
                    </div>
                  ))}
                  {pl.some((x) => x > 0) ? <Spider vals={pl} noms={noms} lang={lang} taille={170} /> : <div className="fo-niv-res">{t.aNoterPoles}</div>}
                </>}
                {r?.reussi === false && <input className="fo-com" placeholder={t.commentaire} value={r?.com ?? ''} onChange={(e) => poser({ com: e.target.value })} />}
              </div>
            )
          })}
          <label className="fo-champ"><span>{t.remarque}</span><textarea rows={2} value={rem} onChange={(e) => setRem(e.target.value)} /></label>
          <div className="fo-k">{t.photos}</div>
          <div className="fo-ph">
            {photos.map((id) => (
              <div key={id} className="fo-ph-c">
                <img src={`${API}/formation-app/photo?t=${tok}&id=${id}`} alt={t.voirPhoto} />
                <button type="button" onClick={() => retirer(id)} aria-label={t.retirer}>×</button>
              </div>
            ))}
            <button type="button" className="fo-ph-add" onClick={() => fichier.current?.click()} aria-label={t.ajouter}>
              <svg viewBox="0 0 24 24" className="ico"><path d="M4 8h3l2-3h6l2 3h3v11H4z" /><circle cx="12" cy="13" r="3.5" /></svg>
              <span>{t.ajouter}</span>
            </button>
            <input ref={fichier} type="file" accept="image/*" multiple hidden onChange={(e) => ajouter(e.target.files)} />
          </div>
          <div className="fo-k">{t.signatures}</div>
          <Signature titre={t.sigF} nom={bloc.formateur} valeur={sigF} onChange={setSigF} t={t} />
          <Signature titre={t.sigC} nom={cand.nom} valeur={sigC} onChange={setSigC} t={t} />
          {err && <div className="fo-err">{err}</div>}
          <div className="fo-bas">
            {raison && <div className="fo-raison">{raison}</div>}
            <button className="btn-big" disabled={!!raison || envoi} onClick={valider}>{envoi ? t.envoi : t.valider}</button>
          </div>
        </div>
      )}
    </div>
  )
}

export default function AppFormation() {
  const j = useMemo(jeton, [])
  const [lang, setLang] = useState<Lang>((lire('atelierby.formation.lang') as Lang) || (navigator.language?.startsWith('nl') ? 'nl' : 'fr'))
  const [vue, setVue] = useState<VueC | VueF | null>(null)
  const [etat, setEtat] = useState<'lecture' | 'ok' | 'lien' | 'reseau'>('lecture')
  const [ouvert, setOuvert] = useState<{ cand: string; bloc: number } | null>(null)
  const t = T[lang]

  const charger = useCallback(async () => {
    if (!j) { setEtat('lien'); return }
    const r = await appel<VueC | VueF>(`/formation-app/vue?t=${j.t}`)
    if (r.ok && r.data) {
      setVue(r.data); setEtat('ok')
      if (r.data.role === 'c' && !lire('atelierby.formation.lang')) setLang(r.data.lang === 'nl' ? 'nl' : 'fr')
    } else setEtat(r.status === 403 ? 'lien' : 'reseau')
  }, [j])
  useEffect(() => { charger() }, [charger])
  useEffect(() => { if ('serviceWorker' in navigator) navigator.serviceWorker.register('./sw.js').catch(() => { /* installation facultative */ }) }, [])
  useEffect(() => { document.documentElement.lang = lang }, [lang])
  const choisirLang = (l: Lang) => { setLang(l); ecrire('atelierby.formation.lang', l) }

  const langs = (
    <div className="langs">{(['fr', 'nl'] as Lang[]).map((l) => <button key={l} className={l === lang ? 'on' : ''} onClick={() => choisirLang(l)}>{l.toUpperCase()}</button>)}</div>
  )

  if (etat !== 'ok' || !vue) {
    return (
      <div className="pin">
        <img className="pin-logo" src="../img/logo.png" alt="L'Atelier By" />
        {etat === 'lecture' ? <p>…</p> : <>
          <p className="fo-msg">{etat === 'lien' ? t.lienKo : t.reseau}</p>
          {etat === 'reseau' && <button className="btn-big" onClick={() => { setEtat('lecture'); charger() }}>{t.reessayer}</button>}
        </>}
        {langs}
      </div>
    )
  }

  if (vue.role === 'f' && ouvert) {
    const cand = vue.candidats.find((c) => c.nom === ouvert.cand)
    const bloc = cand?.blocs.find((b) => b.n === ouvert.bloc)
    if (cand && bloc) return <ValiderBloc cand={cand} bloc={bloc} tok={j!.t} lang={lang} noms={vue.nomsPoles} retour={() => setOuvert(null)} recharger={charger} />
  }

  if (vue.role === 'c') return <VueCandidatFormation vue={vue} lang={lang} tok={j!.t} entete={langs} />

  return (
    <div className="ouv">
      <div className="fo-top"><div><h1>{t.titreF}</h1><p>{t.formateur} · {vue.nom}</p></div>{langs}</div>
      {!vue.candidats.length && <p className="vide">{t.aucun}</p>}
      {vue.candidats.map((c) => (
        <section key={c.nom} className="fo-cand">
          <h2>{c.nom}<span>{c.zone}</span></h2>
          <ul className="fo-liste">
            {c.blocs.map((b) => (
              <li key={b.n}>
                <button className="fo-l-btn" onClick={() => setOuvert({ cand: c.nom, bloc: b.n })}>
                  <div className="fo-l-t"><b>{titreBloc(b, lang)}</b><span>{b.fo}</span></div>
                  <span className={`fo-badge ${b.validation ? 'ok' : 'todo'}`}>{b.validation ? `✓ ${dateCourte(b.validation.valideLe)}` : t.aValider}</span>
                  <span className="fo-chev">›</span>
                </button>
              </li>
            ))}
          </ul>
        </section>
      ))}
    </div>
  )
}

/** La formation vue par le candidat (blocs par phase, profil, rapport, attestation) — aussi l'onglet « Compétences » de l'app d'ouverture. */
export function VueCandidatFormation({ vue, lang, tok, entete }: { vue: VueC; lang: Lang; tok: string; entete: ReactNode | null }) {
  const t = T[lang]
  const valides = vue.blocs.filter((b) => b.validation).length
  const phaseBloc = (b: Bloc): Phase => b.items[0]?.phase ?? 'pre'
  return (
    <div className={entete === null ? 'fo-dans' : 'ouv'}>
      {entete !== null && <div className="fo-top"><div><h1>{t.titreC}</h1><p>{vue.nom}{vue.zone ? ` · ${vue.zone}` : ''}</p></div>{entete}</div>}
      <div className="fo-av">
        <div className="fo-av-n">{valides}<span>/{vue.blocs.length}</span></div>
        <div className="fo-av-r"><span className="bar"><i style={{ width: `${(valides / Math.max(1, vue.blocs.length)) * 100}%` }} /></span>
          <span>{t.blocs} · {vue.acquis}/{vue.requis} {t.requis} · {t.continuTxt} {vue.continuAcquis}/{vue.continu}</span></div>
      </div>
      {(() => {
        const moy = moyennes(vue.blocs.flatMap((b) => (b.validation ? b.items.map((i) => b.validation!.items[i.id]) : [])))
        return moy ? <section><div className="fo-phase">{t.profil}</div><Spider vals={moy} noms={vue.nomsPoles} lang={lang} taille={190} /></section> : null
      })()}
      {(['pre', 'ouv', 'con'] as Phase[]).map((ph) => {
        const bs = vue.blocs.filter((b) => phaseBloc(b) === ph)
        if (!bs.length) return null
        return (
          <section key={ph}>
            <div className="fo-phase">{t.phases[ph]}</div>
            <ul className="fo-liste">
              {bs.map((b) => {
                const a = b.validation ? b.items.filter((i) => etatDe(b.validation!.items[i.id]) === 'acquis').length : 0
                return (
                  <li key={b.n}>
                    <div className="fo-l-t"><b>{titreBloc(b, lang)}</b><span className={b.formateur ? '' : 'rouge'}>{b.formateur || t.designer}{b.validation ? ` · ${a}/${b.items.length}` : ''}</span></div>
                    <span className={`fo-badge ${b.validation ? 'ok' : ''}`}>{b.validation ? `✓ ${dateCourte(b.validation.valideLe)}` : t.aVenir}</span>
                  </li>
                )
              })}
            </ul>
          </section>
        )
      })}
      <div className="fo-rapport">
        {vue.complet
          ? <a className="btn-big" href={`${API}/formation-app/attestation?t=${tok}`} target="_blank" rel="noreferrer">{t.attestation}</a>
          : <div className="fo-pasfini">{t.pasFini}{vue.manque.length ? ` : ${vue.manque.join(' · ')}` : ''}</div>}
        <a className={vue.complet ? 'fo-lien' : 'btn-big'} href={`${API}/formation-app/rapport?t=${tok}`} target="_blank" rel="noreferrer">{t.rapport}</a>
      </div>
    </div>
  )
}

/** « Réussi si… » (critère de réussite du référentiel, Guides → Formations et compétences), fiche technique, vidéo. */
function Critere({ i, lang, t }: { i: Item; lang: string; t: { reussiSi: string; ficheTech: string; video: string; renouv: string; mois: string } }) {
  const crit = (lang === 'nl' ? (i.critNl || i.crit) : i.crit) ?? ''
  if (!crit && !i.fiche && !i.video && !i.renouv) return null
  return (
    <div className="fo-crit">
      {crit && <div><b>{t.reussiSi} :</b> {crit}</div>}
      {(i.fiche || i.video || !!i.renouv) && <div className="fo-crit-l">
        {i.fiche && <a href={i.fiche} target="_blank" rel="noreferrer">{i.ficheNom || t.ficheTech} ↗</a>}
        {i.video && <a href={i.video} target="_blank" rel="noreferrer">{t.video} ↗</a>}
        {!!i.renouv && <span>{t.renouv} {i.renouv} {t.mois}</span>}
      </div>}
    </div>
  )
}
