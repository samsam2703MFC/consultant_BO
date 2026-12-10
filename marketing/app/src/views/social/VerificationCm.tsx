import { useCallback, useEffect, useState } from 'react'
import './verifcm.css'
import {
  ecrireReglagesVerification,
  lireReglagesVerification,
  lireSemaineVerification,
  lireVerificationPost,
  reverifierPost,
  suiteVerification,
} from '../../lib/social/api-verification'
import type { Controle, EtatReglages, Gravite, Mission, Reglages, Semaine, VuePost } from '../../lib/social/api-verification'
import { lienSocial } from '../../lib/social/liens'

/**
 * La vérification des posts par le community manager de la marque (Trooper, poste MET-26) — maquettes validées le
 * 10/12/2026 (docs/maquettes/verification-posts-cm/) : la carte de l'écran du post, l'onglet « Vérification
 * automatique » (réglages) et l'onglet « Rapport de la semaine » de Contrôle des posts. Le community manager conseille :
 * il ne publie rien.
 */

const QUI = 'Trooper · community manager de la marque'
const portrait = () => `${import.meta.env.BASE_URL}img/trooper/community-manager.svg`
const JOURS = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi']
const JOURS_COURTS = ['Di', 'Lu', 'Ma', 'Me', 'Je', 'Ve', 'Sa']
const DECLENCHE: Record<string, string> = { emission: 'Post émis', hebdo: 'Passe de la semaine', manuel: 'À la demande' }
const SOURCE: Record<string, string> = { trooper: 'Trooper', siege: 'Siège' }

const message = (e: unknown) => (e instanceof Error ? e.message : String(e))
const jjmm = (d: string | null | undefined) => (d && /^\d{4}-\d{2}-\d{2}/.test(d) ? `${d.slice(8, 10)}/${d.slice(5, 7)}` : '')
const heure = (d: string | null | undefined) => (d && d.length >= 16 ? d.slice(11, 16) : '')
const quand = (d: string | null | undefined) => (d ? `${jjmm(d)} à ${heure(d)}` : '')
const jourDe = (d: string) => new Date(`${d.slice(0, 10)}T12:00:00`).getDay()

/** Le badge du verdict, dans sa colonne de largeur fixe. */
export function BadgeVerdict({ verdict, gravite }: { verdict: string | null; gravite: Gravite | null }) {
  if (verdict === 'conforme') return <span className="vcm-bd vcm-bd--ok">Conforme</span>
  if (verdict === 'a_corriger') return <span className={`vcm-bd ${gravite === 'mineure' ? 'vcm-bd--or' : 'vcm-bd--ko'}`}>À corriger · {gravite ?? 'majeure'}</span>
  return <span className="vcm-bd vcm-bd--gr">En cours</span>
}

function Puce({ c }: { c: Controle }) {
  if (c.ok === true) return <span className="vcm-i">✓</span>
  if (c.ok === null) return <span className="vcm-i vcm-i--gr">–</span>
  return <span className={`vcm-i ${c.gravite === 'mineure' ? 'vcm-i--or' : 'vcm-i--ko'}`}>!</span>
}

/** Les mots d'avant et d'après, alignés (plus longue sous-suite commune) : ce qui part barré, ce qui arrive souligné. */
function diff(a: string, b: string): { avant: [string, boolean][]; apres: [string, boolean][] } {
  const x = a.split(/(\s+)/)
  const y = b.split(/(\s+)/)
  const n = x.length
  const m = y.length
  const L: number[][] = Array.from({ length: n + 1 }, () => new Array<number>(m + 1).fill(0))
  for (let i = n - 1; i >= 0; i--) for (let j = m - 1; j >= 0; j--) L[i][j] = x[i] === y[j] ? L[i + 1][j + 1] + 1 : Math.max(L[i + 1][j], L[i][j + 1])
  const avant: [string, boolean][] = []
  const apres: [string, boolean][] = []
  let i = 0
  let j = 0
  while (i < n && j < m) {
    if (x[i] === y[j]) {
      avant.push([x[i], false])
      apres.push([y[j], false])
      i++
      j++
    } else if (L[i + 1][j] >= L[i][j + 1]) avant.push([x[i++], true])
    else apres.push([y[j++], true])
  }
  while (i < n) avant.push([x[i++], true])
  while (j < m) apres.push([y[j++], true])
  return { avant, apres }
}

function Mots({ mots, genre }: { mots: [string, boolean][]; genre: 'del' | 'ins' }) {
  return (
    <>
      {mots.map(([t, change], k) => (change && t.trim() ? (genre === 'del' ? <del key={k}>{t}</del> : <ins key={k}>{t}</ins>) : <span key={k}>{t}</span>))}
    </>
  )
}

/* --- écran du post --------------------------------------------------------------------- */

/**
 * La carte « Vérification du community manager » et la mission, sur l'écran d'un post de Trooper ou du siège.
 * `onTexte` : la correction appliquée, l'écran reprend le nouveau texte ; `onModifier` : « Modifier moi-même ».
 */
export function CarteVerificationPost({
  postId,
  tick,
  onTexte,
  onModifier,
}: {
  postId: string
  /** Change après chaque enregistrement du post : la vérification est relue (une mission vient de partir). */
  tick?: string
  onTexte?: (t: { texte: string; texteNl: string }) => void
  onModifier?: () => void
}) {
  const [vue, setVue] = useState<VuePost | null>(null)
  const [erreur, setErreur] = useState('')
  const [occupe, setOccupe] = useState<'' | 'reverifier' | 'appliquer' | 'garder'>('')

  const lire = useCallback(() => {
    lireVerificationPost(postId)
      .then((v) => {
        setVue(v)
        setErreur('')
      })
      .catch((e) => setErreur(message(e)))
  }, [postId])
  useEffect(() => lire(), [lire, tick])
  // Une mission en attente (faite par le serveur dans la minute) : relue toutes les 20 secondes.
  useEffect(() => {
    if (!vue?.enCours) return
    const t = window.setInterval(lire, 20000)
    return () => window.clearInterval(t)
  }, [vue?.enCours, lire])

  if (erreur && !vue) return <section className="card vcm-carte"><p className="vcm-erreur">Vérification illisible : {erreur}</p></section>
  if (!vue || !vue.post.existe || !vue.post.enPortee) return null
  const v = vue.verification
  const derniere: Mission | undefined = vue.missions[0]
  const agir = async (genre: 'reverifier' | 'appliquer' | 'garder') => {
    setOccupe(genre)
    setErreur('')
    try {
      const r = genre === 'reverifier' ? await reverifierPost(postId) : await suiteVerification(postId, genre)
      setVue(r)
      if (genre === 'appliquer' && v?.correction) onTexte?.({ texte: v.correction.texte, texteNl: v.correction.texteNl })
    } catch (e) {
      setErreur(message(e))
    } finally {
      setOccupe('')
    }
  }
  const c = v?.correction
  const bilingue = !!c && !!(c.avant.texte.trim() && c.avant.texteNl.trim())
  const corps = c ? [c.avant.texte !== c.texte ? (['texte', c.avant.texte, c.texte] as const) : null, c.avant.texteNl !== c.texteNl ? (['texteNl', c.avant.texteNl, c.texteNl] as const) : null].filter(Boolean) : []

  return (
    <>
      <section className="card vcm-carte">
        <div className="vcm-tete">
          <span className="vcm-titre">Vérification du community manager</span>
          {v ? <BadgeVerdict verdict={v.verdict} gravite={v.gravite} /> : <span className="vcm-bd vcm-bd--gr">En cours</span>}
        </div>
        <div className="vcm-dit">
          <img className="vcm-portrait" src={portrait()} alt="" />
          <div>
            <div className="vcm-qui">{QUI}</div>
            {v ? v.resume : 'Je relis ce post : la vérification arrive dans la minute.'}
            {v && !vue.post.aJour && !vue.enCours ? <div className="vcm-note">Le post a changé depuis cette vérification.</div> : null}
          </div>
        </div>
        {v ? (
          <div className="vcm-ctrl">
            {v.controles.map((k) => (
              <div key={k.cle} className="vcm-l">
                <Puce c={k} />
                <div>
                  <div>{k.libelle}</div>
                  <div className="vcm-d">{k.detail}</div>
                </div>
                <span className="vcm-sev">{k.ok === true ? 'conforme' : k.ok === null ? 'non vérifié' : k.gravite}</span>
              </div>
            ))}
          </div>
        ) : null}
        {c && !v?.suite ? (
          <div className="vcm-correction">
            <span className="vcm-etiquette">Correction proposée</span>
            {corps.map((x) => {
              const [cle, avant, apres] = x as readonly [string, string, string]
              const d = diff(avant, apres)
              return (
                <div key={cle} className="vcm-diff">
                  <div className="vcm-diff-c">
                    <div className="vcm-etiquette">Texte du post{bilingue ? (cle === 'texteNl' ? ' · NL' : ' · FR') : ''}</div>
                    <Mots mots={d.avant} genre="del" />
                  </div>
                  <div className="vcm-diff-c">
                    <div className="vcm-etiquette">Texte corrigé</div>
                    <Mots mots={d.apres} genre="ins" />
                  </div>
                </div>
              )
            })}
            {c.raisons.length ? <div className="vcm-note">{c.raisons.join(' ')}</div> : null}
            <div className="vcm-actions">
              <button type="button" className="btn" disabled={!!occupe} onClick={() => void agir('garder')}>
                Garder tel quel
              </button>
              {onModifier ? (
                <button type="button" className="btn" onClick={onModifier}>
                  Modifier moi-même
                </button>
              ) : null}
              <button type="button" className={`btn btn--primary${occupe === 'appliquer' ? ' is-busy' : ''}`} disabled={!!occupe} onClick={() => void agir('appliquer')}>
                Appliquer la correction
              </button>
            </div>
          </div>
        ) : null}
        {v?.suite ? (
          <div className="vcm-note">
            {v.suite === 'gardee' ? 'Gardé tel quel' : 'Correction appliquée'} le {quand(v.suiteLe)}
            {v.suitePar ? ` par ${v.suitePar}` : ''}.
          </div>
        ) : null}
        <div className="vcm-note" title="Appliquer la correction remplace le texte ; le post repart en vérification.">
          {vue.mode === 'bloquer'
            ? 'Mode « Bloquer » : un écart majeur retient la publication jusqu’à ce que le post soit corrigé ou gardé tel quel.'
            : 'Le community manager conseille : il ne publie rien et ne bloque rien.'}
        </div>
        {erreur ? <p className="vcm-erreur">{erreur}</p> : null}
      </section>

      <section className="card vcm-carte">
        <span className="vcm-titre">Mission de vérification</span>
        <table className="vcm-mission">
          <tbody>
            <tr>
              <td>Mission</td>
              <td>Mission Trooper · vérification du post {postId}</td>
            </tr>
            {derniere ? (
              <tr>
                <td>Déclenchée</td>
                <td>
                  {derniere.declencheur === 'emission' ? `Post émis par ${SOURCE[derniere.source] === 'Siège' ? 'le siège' : 'Trooper'}` : DECLENCHE[derniere.declencheur] ?? derniere.declencheur} ·{' '}
                  {quand(derniere.demandeLe)}
                </td>
              </tr>
            ) : null}
            <tr>
              <td>Faite</td>
              <td>{v ? `${quand(v.faiteLe)} · ${v.controles.length} contrôles` : vue.enCours ? 'en cours' : '—'}</td>
            </tr>
            <tr>
              <td>Prochaine passe</td>
              <td>{vue.prochainePasse ? `${JOURS[jourDe(vue.prochainePasse)]} ${jjmm(vue.prochainePasse)} à ${heure(vue.prochainePasse)} (hebdomadaire)` : 'pas de passe hebdomadaire'}</td>
            </tr>
          </tbody>
        </table>
        <div className="vcm-actions vcm-actions--gauche">
          <button type="button" className={`btn${occupe === 'reverifier' ? ' is-busy' : ''}`} disabled={!!occupe} onClick={() => void agir('reverifier')}>
            ↻ Revérifier
          </button>
        </div>
      </section>
    </>
  )
}

/* --- Contrôle des posts › Vérification automatique ------------------------------------------ */

function Inter({ on, onChange, label }: { on: boolean; onChange: (v: boolean) => void; label: string }) {
  return <button type="button" role="switch" aria-checked={on} aria-label={label} className={`vcm-inter${on ? ' is-on' : ''}`} onClick={() => onChange(!on)} />
}

export function ReglagesVerification() {
  const [etat, setEtat] = useState<EtatReglages | null>(null)
  const [r, setR] = useState<Reglages | null>(null)
  const [adresses, setAdresses] = useState('')
  const [erreur, setErreur] = useState('')
  const [ok, setOk] = useState('')
  const [occupe, setOccupe] = useState(false)
  useEffect(() => {
    lireReglagesVerification()
      .then((e) => {
        setEtat(e)
        setR(e.reglages)
        setAdresses(e.reglages.adresses.join(', '))
      })
      .catch((e) => setErreur(message(e)))
  }, [])
  if (!r || !etat) return erreur ? <p className="vcm-erreur">Réglages illisibles : {erreur}</p> : <p className="muted">Lecture des réglages…</p>
  const put = (p: Partial<Reglages>) => {
    setR({ ...r, ...p })
    setOk('')
  }
  const enregistrer = async () => {
    setOccupe(true)
    setErreur('')
    try {
      const e = await ecrireReglagesVerification({ ...r, adresses: adresses.split(/[\s,;]+/).filter(Boolean) })
      setEtat(e)
      setR(e.reglages)
      setAdresses(e.reglages.adresses.join(', '))
      setOk('Enregistré.')
    } catch (x) {
      setErreur(message(x))
    } finally {
      setOccupe(false)
    }
  }
  return (
    <div className="vcm-reglages">
      <div className="vcm-col">
        <section className="card vcm-carte">
          <div className="vcm-dit">
            <img className="vcm-portrait" src={portrait()} alt="" />
            <div>
              <div className="vcm-qui">{QUI}</div>
              Je suis le community manager de la marque (poste MET-26). Chaque vérification est une mission Trooper : vous la retrouvez dans ses missions, avec ce que j’ai relu.
            </div>
          </div>
        </section>
        <section className="card vcm-carte">
          <span className="vcm-titre">Quand vérifier</span>
          <div className="vcm-reg">
            <div className="vcm-rl">
              <div>
                <span className="vcm-rq">À chaque post émis</span>
                <span className="vcm-gris">Une mission dès qu’un post est créé ou programmé, avant qu’il parte.</span>
              </div>
              <Inter on={r.emission} onChange={(v) => put({ emission: v })} label="À chaque post émis" />
            </div>
            <div className="vcm-rl">
              <div>
                <span className="vcm-rq">Une passe chaque semaine</span>
                <span className="vcm-gris">Tous les posts programmés des 14 jours suivants, relus d’un coup : une gamme ou une offre a pu changer depuis.</span>
              </div>
              <Inter on={r.hebdo} onChange={(v) => put({ hebdo: v })} label="Une passe chaque semaine" />
            </div>
            {r.hebdo ? (
              <div className="vcm-rl vcm-rl--pile">
                <span className="vcm-rq">Jour et heure de la passe</span>
                <div className="vcm-puces">
                  {[1, 2, 3, 4, 5, 6, 0].map((j) => (
                    <button key={j} type="button" className={`vcm-puce${r.jour === j ? ' is-on' : ''}`} aria-pressed={r.jour === j} onClick={() => put({ jour: j })}>
                      {JOURS[j]}
                    </button>
                  ))}
                  <input type="time" value={r.heure} onChange={(e) => put({ heure: e.target.value })} aria-label="Heure de la passe" />
                </div>
              </div>
            ) : null}
          </div>
          {etat.prochainePasse ? <div className="vcm-note">Prochaine passe : {JOURS[jourDe(etat.prochainePasse)].toLowerCase()} {jjmm(etat.prochainePasse)} à {heure(etat.prochainePasse)}.</div> : null}
        </section>
        <section className="card vcm-carte">
          <span className="vcm-titre">Quels posts</span>
          <div className="vcm-puces">
            <button type="button" className={`vcm-puce${r.portee.trooper ? ' is-on' : ''}`} aria-pressed={r.portee.trooper} onClick={() => put({ portee: { ...r.portee, trooper: !r.portee.trooper } })}>
              Posts de Trooper
            </button>
            <button type="button" className={`vcm-puce${r.portee.siege ? ' is-on' : ''}`} aria-pressed={r.portee.siege} onClick={() => put({ portee: { ...r.portee, siege: !r.portee.siege } })}>
              Posts du siège (éditeur)
            </button>
            <button type="button" className="vcm-puce" disabled title="Décision du 10/12/2026 : les posts des franchisés ne sont pas relus ici">
              Posts des franchisés
            </button>
          </div>
        </section>
        <section className="card vcm-carte">
          <span className="vcm-titre">Si un post n’est pas conforme</span>
          <div className="vcm-choix">
            <button type="button" className={`vcm-option${r.mode === 'conseiller' ? ' is-on' : ''}`} aria-pressed={r.mode === 'conseiller'} onClick={() => put({ mode: 'conseiller' })}>
              <i />
              <span>
                <b>Conseiller</b> · le post garde sa date ; la correction est proposée sur l’écran du post et dans le rapport. Le PDG confirme comme avant.
              </span>
            </button>
            <button type="button" className={`vcm-option${r.mode === 'bloquer' ? ' is-on' : ''}`} aria-pressed={r.mode === 'bloquer'} onClick={() => put({ mode: 'bloquer' })}>
              <i />
              <span>
                <b>Bloquer</b> · un écart majeur ou bloquant retient la publication jusqu’à ce que le post soit corrigé ou accepté tel quel.
              </span>
            </button>
          </div>
        </section>
      </div>
      <div className="vcm-col">
        <section className="card vcm-carte">
          <span className="vcm-titre">Ce qui est contrôlé</span>
          <div className="vcm-reg">
            {Object.entries(etat.controles).map(([k, l]) => (
              <div key={k} className="vcm-rl">
                <span>{l}</span>
                <Inter on={!!r.controles[k]} onChange={(v) => put({ controles: { ...r.controles, [k]: v } })} label={l} />
              </div>
            ))}
          </div>
          {!etat.ia ? (
            <div className="vcm-note vcm-note--or">Sans clé de Rédaction IA (Paramètres), l’image et l’orthographe ne sont pas relues : ces contrôles restent « non vérifiés ».</div>
          ) : null}
        </section>
        <section className="card vcm-carte">
          <span className="vcm-titre">Rapport</span>
          <div className="vcm-reg">
            <div className="vcm-rl">
              <div>
                <span className="vcm-rq">Envoyer le rapport de la passe</span>
                <span className="vcm-gris">Par e-mail, après la passe du {JOURS[r.jour].toLowerCase()}</span>
              </div>
              <Inter on={r.rapport} onChange={(v) => put({ rapport: v })} label="Envoyer le rapport de la passe" />
            </div>
          </div>
          <input
            type="text"
            className="vcm-champ"
            value={adresses}
            onChange={(e) => {
              setAdresses(e.target.value)
              setOk('')
            }}
            placeholder="Adresses du siège (« Prévenir… »)"
            aria-label="Adresses du siège"
          />
          {r.rapport && !etat.mail ? <div className="vcm-note vcm-note--or">La boîte d’envoi de l’ERP (smtp, clés communes) n’est pas configurée : le rapport reste à l’écran.</div> : null}
        </section>
        <div className="vcm-actions">
          {ok ? <span className="vcm-ok">{ok}</span> : null}
          {erreur ? <span className="vcm-erreur">{erreur}</span> : null}
          <button type="button" className={`btn btn--primary${occupe ? ' is-busy' : ''}`} disabled={occupe} onClick={() => void enregistrer()}>
            Enregistrer
          </button>
        </div>
      </div>
    </div>
  )
}

/* --- Contrôle des posts › Rapport de la semaine ------------------------------------------- */

const lundiDe = (d: Date) => {
  const x = new Date(d)
  x.setDate(x.getDate() - ((x.getDay() + 6) % 7))
  return x
}
const isoJour = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`

export function RapportSemaine() {
  const [du, setDu] = useState(() => isoJour(lundiDe(new Date())))
  const [s, setS] = useState<Semaine | null>(null)
  const [erreur, setErreur] = useState('')
  useEffect(() => {
    setS(null)
    lireSemaineVerification(du)
      .then(setS)
      .catch((e) => setErreur(message(e)))
  }, [du])
  const decaler = (n: number) => {
    const d = new Date(`${du}T12:00:00`)
    d.setDate(d.getDate() + 7 * n)
    setDu(isoJour(d))
  }
  const exporter = () => {
    if (!s) return
    const q = (x: string) => `"${String(x).replace(/"/g, '""')}"`
    const lignes = [['Publication', 'Page', 'Post', 'Source', 'Verdict', 'Points', 'Suite'].map(q).join(';')].concat(
      s.lignes.map((l) =>
        [
          `${l.date} ${l.heure}`,
          l.page,
          l.titre,
          SOURCE[l.source] ?? l.source,
          l.verdict === 'conforme' ? 'Conforme' : `À corriger · ${l.gravite ?? ''}`,
          l.verdict === 'conforme' ? `${l.controles} contrôles` : l.motifs.join(', '),
          suiteDe(l),
        ]
          .map(q)
          .join(';'),
      ),
    )
    const a = document.createElement('a')
    a.href = URL.createObjectURL(new Blob(['﻿' + lignes.join('\n')], { type: 'text/csv;charset=utf-8' }))
    a.download = `verification-posts-${s.du}.csv`
    a.click()
  }
  if (erreur && !s) return <p className="vcm-erreur">Rapport illisible : {erreur}</p>
  return (
    <div className="vcm-rapport">
      <div className="vcm-rapport-barre">
        <div className="seg" role="group" aria-label="Semaine">
          <button type="button" onClick={() => decaler(-1)}>
            ‹
          </button>
          <button type="button" className="is-on">
            Semaine du {jjmm(du)}
          </button>
          <button type="button" onClick={() => decaler(1)}>
            ›
          </button>
        </div>
        <span className="media__spacer" />
        <button type="button" className="btn" disabled={!s?.lignes.length} onClick={exporter}>
          ⬇ Exporter
        </button>
      </div>
      {!s ? (
        <p className="muted">Lecture du rapport…</p>
      ) : (
        <>
          <section className="card vcm-carte">
            <div className="vcm-dit">
              <img className="vcm-portrait" src={portrait()} alt="" />
              <div>
                <div className="vcm-qui">{s.qui}</div>
                {s.message}
              </div>
            </div>
          </section>
          <div className="vcm-tuiles">
            {(
              [
                ['Posts relus', s.tuiles.relus],
                ['Conformes', s.tuiles.conformes],
                ['À corriger', s.tuiles.aCorriger],
                ['Corrigés', s.tuiles.corriges],
              ] as const
            ).map(([l, v]) => (
              <div key={l} className="vcm-tuile">
                <span className="vcm-etiquette">{l}</span>
                <div className="vcm-tuile-v">{v}</div>
              </div>
            ))}
          </div>
          <section className="card vcm-carte vcm-table-carte">
            {s.lignes.length ? (
              <table className="vcm-table">
                <thead>
                  <tr>
                    <th>Publication</th>
                    <th>Page</th>
                    <th>Post</th>
                    <th>Source</th>
                    <th>Verdict</th>
                    <th>Points</th>
                    <th>Suite</th>
                    <th />
                  </tr>
                </thead>
                <tbody>
                  {s.lignes.map((l) => (
                    <tr key={l.postId}>
                      <td className="vcm-t-date">{l.date ? `${JOURS_COURTS[jourDe(l.date)]} ${jjmm(l.date)} ${l.heure}` : '—'}</td>
                      <td className="vcm-t-page">{l.page}</td>
                      <td>
                        <div className="vcm-t-post">
                          {l.image ? <img src={l.image} alt="" /> : <span className="vcm-t-vide" />}
                          <span>{l.titre}</span>
                        </div>
                      </td>
                      <td className="vcm-t-src">
                        <span className="vcm-bd vcm-bd--gr vcm-bd--src">{SOURCE[l.source] ?? l.source}</span>
                      </td>
                      <td className="vcm-t-verdict">
                        <BadgeVerdict verdict={l.verdict} gravite={l.gravite} />
                      </td>
                      <td className="vcm-t-points" title={l.premier ?? ''}>
                        {l.verdict === 'conforme' ? `${l.controles} contrôles` : `${l.points} point${l.points > 1 ? 's' : ''} · ${l.motifs.map(court).join(', ')}`}
                      </td>
                      <td className="vcm-t-suite">{suiteDe(l)}</td>
                      <td className="vcm-t-ouvrir">
                        <a href={lienSocial('post', `id=${encodeURIComponent(l.postId)}`)}>Ouvrir ›</a>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            ) : (
              <p className="muted">Aucun post relu cette semaine.</p>
            )}
          </section>
        </>
      )}
    </div>
  )
}

const COURT: Record<string, string> = {
  'logo et couleurs de la marque': 'logo',
  'typographies de la charte': 'typographies',
  'prix et promotions dans les règles du réseau': 'prix',
  'dates et gammes en vente': 'dates',
  'langue de la page': 'langue',
  'photo nette et bien cadrée': 'photo',
  'ton et orthographe': 'orthographe',
  'pas de lien ni de mention externe': 'liens',
}
const court = (m: string) => COURT[m] ?? m

function suiteDe(l: { verdict: string | null; suite: string | null; suiteLe: string | null; correction: boolean; statut: string }): string {
  if (l.suite === 'appliquee') return `Corrigé le ${jjmm(l.suiteLe)}`
  if (l.suite === 'gardee') return `Gardé tel quel le ${jjmm(l.suiteLe)}`
  if (l.verdict !== 'a_corriger') return '—'
  if (l.statut === 'Publié') return 'Déjà publié'
  return l.correction ? 'Correction proposée' : 'À revoir'
}
