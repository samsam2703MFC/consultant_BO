import { useCallback, useEffect, useState } from 'react'
import { relancerPost } from '../../lib/social/api-calendrier'
import { decider, suivi, validations } from '../../lib/social/api-cm-publication'
import type { Decision, Releve, SuiviCm, ValidationCmData } from '../../lib/social/api-cm-publication'
import { charger, journaliser, useSocial } from '../../lib/social/store'
import type { Objet } from '../../lib/social/store'
import { PORTRAIT_CM, quandLisible } from './PanneauCm'
import './panneau-cm.css'

/**
 * La validation du franchiseur et le suivi d'une story préparée par le community manager (maquette validée le
 * 18/12/2026, écrans a3 et a6), ouverts depuis le Calendrier éditorial pour un post dont l'origine est `cm`.
 *
 * En attente : le film et la story côte à côte (vidéos qui tournent, bandes réservées hachurées), où, compte, quand,
 * boost, campagne, l'heure d'expiration (= l'heure prévue) en rouge ; Approuver et programmer, Corriger, Refuser.
 * Refus ou expiration : rien n'est publié, rien n'est payé. Ensuite : l'état rendu par Meta réseau par réseau,
 * « Relancer » (seulement ce qui a échoué), puis les relevés J+1 et J+7.
 */

const message = (e: unknown) => (e instanceof Error ? e.message : String(e)) || 'erreur'
const txt = (v: unknown) => (typeof v === 'string' ? v : typeof v === 'number' ? String(v) : '')
const MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
const JOURS_COURTS = ['dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.']

/** `2026-12-21 11:30:00` → « 21 déc. · 11:30 ». */
function court(v: string | null | undefined): string {
  const m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(v ?? '')
  if (!m) return '—'
  return `${Number(m[3])} ${MOIS[Number(m[2]) - 1]}${m[4] ? ` · ${m[4]}:${m[5]}` : ''}`
}

/** `2026-12-18 16:40:00` → « le 18 déc. à 16:40 ». */
function le(v: string | null | undefined): string {
  const m = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(v ?? '')
  if (!m) return ''
  return `le ${Number(m[3])} ${MOIS[Number(m[2]) - 1]}${m[4] ? ` à ${m[4]}:${m[5]}` : ''}`
}

const euros = (centimes: number | null | undefined) =>
  centimes == null ? null : `${(centimes / 100).toLocaleString('fr-BE', { maximumFractionDigits: 2 })} €`

const nombre = (n: number | null | undefined) => (n == null ? null : n.toLocaleString('fr-BE'))

/** Un post du community manager : ce que la soumission y a écrit (`data` du post : vidéo, aperçu, film). */
interface PostCm extends Objet {
  title?: string
  date?: string
  time?: string
  shops?: string[] | 'all'
  fb?: boolean
  ig?: boolean
  campaign?: string | null
  status?: string
  storyVideo?: string
  storyImg?: string
  source?: string
  filmNom?: string
  duree?: number
  /** Le film tel qu'il passe sur les écrans, s'il a été rendu à côté de la story (facultatif). */
  sourceVideo?: string
}

export default function ValidationCm({ contentId, onFerme }: { contentId: string; onFerme: () => void }) {
  const { etat } = useSocial()
  const [donnees, setDonnees] = useState<SuiviCm | null>(null)
  const [erreur, setErreur] = useState('')
  const [occupe, setOccupe] = useState(false)
  const [motifPour, setMotifPour] = useState<'refuser' | 'corriger' | null>(null)
  const [motif, setMotif] = useState('')
  const [avis, setAvis] = useState('')

  const lire = useCallback(async () => {
    try {
      setDonnees(await suivi(contentId))
    } catch (e) {
      // Sans suivi, la validation en attente suffit à l'écran de décision.
      const v = await validations('en_attente')
        .then((l) => l.find((x) => x.contentId === contentId) ?? null)
        .catch(() => null)
      if (v) setDonnees({ validation: v, canaux: [], releves: { j1: null, j7: null } })
      else setErreur(`Lecture impossible : ${message(e)}`)
    }
  }, [contentId])

  useEffect(() => {
    void lire()
  }, [lire])

  useEffect(() => {
    const touche = (e: KeyboardEvent) => e.key === 'Escape' && onFerme()
    window.addEventListener('keydown', touche)
    return () => window.removeEventListener('keydown', touche)
  }, [onFerme])

  const post = (etat?.posts.find((p) => p.id === contentId) ?? null) as PostCm | null
  const shops = Array.isArray(post?.shops) ? post.shops : []
  const shop = etat?.shops.find((s) => s.id === shops[0]) ?? null
  const nomShop = shop?.name ?? shops[0] ?? ''
  const campagne = post?.campaign ? (etat?.campaigns.find((c) => c.id === post.campaign)?.name ?? post.campaign) : null
  const film = txt(post?.filmNom) || txt(post?.title) || 'la story'
  const animation = post?.source === 'animation'
  const duree = typeof post?.duree === 'number' && post.duree > 0 ? `${post.duree.toLocaleString('fr-BE')} s` : ''
  const quand = post?.date ? quandLisible(`${post.date}${post.time ? ` ${post.time}` : ''}`) : '—'

  async function decision(d: Decision) {
    if (d !== 'approuver' && !motif.trim()) {
      setAvis(d === 'refuser' ? 'Le motif du refus est obligatoire : il est dit au community manager.' : 'Dites ce qu’il faut corriger : le community manager reprend avec.')
      return
    }
    setOccupe(true)
    setAvis('')
    try {
      const v: ValidationCmData = await decider(contentId, d, d === 'approuver' ? undefined : motif.trim())
      journaliser('Validation', `« ${film} » ${d === 'approuver' ? 'approuvée et programmée' : d === 'refuser' ? `refusée : ${motif.trim()}` : `renvoyée en correction : ${motif.trim()}`}`)
      void charger()
      if (d === 'corriger') return onFerme()
      setMotifPour(null)
      setMotif('')
      setDonnees((x) => (x ? { ...x, validation: { ...x.validation, ...v } } : x))
      await lire()
    } catch (e) {
      setAvis(message(e))
      // 409 : déjà décidée ailleurs, ou l'heure prévue est passée — l'écran se relit.
      void lire()
      void charger()
    } finally {
      setOccupe(false)
    }
  }

  async function relancer() {
    setOccupe(true)
    setAvis('')
    try {
      await relancerPost(contentId)
      void charger()
      await lire()
    } catch (e) {
      setAvis(`Relance impossible : ${message(e)}`)
    } finally {
      setOccupe(false)
    }
  }

  const v = donnees?.validation
  const story = post?.storyVideo ? (
    <div className="st">
      <video src={post.storyVideo} poster={post.storyImg || undefined} autoPlay loop muted playsInline />
      <div className="z h" />
      <div className="z bas" />
    </div>
  ) : (
    <div className="st" />
  )

  let corps
  if (!v) {
    corps = (
      <div className="val-c" style={{ gridTemplateColumns: '1fr' }}>
        <div className="val-d">
          <div className="val-t">
            <img src={PORTRAIT_CM} alt="" />
            <div>
              <b>{film}</b>
              <small>{erreur || 'Lecture de la validation…'}</small>
            </div>
          </div>
        </div>
      </div>
    )
  } else if (v.statut === 'en_attente') {
    // Écran a3 : la validation du franchiseur.
    const ou = post?.fb && post?.ig ? 'Story Facebook + story Instagram' : post?.ig ? 'Story Instagram' : 'Story Facebook'
    const relie = shop?.fb === 'connected' && shop?.igs === 'connected' ? 'Page et Instagram reliés' : shop?.fb === 'connected' ? 'Page reliée' : 'Page non reliée'
    corps = (
      <div className="val-c">
        <div className="val-g">
          <div className="val-t">
            <img src={PORTRAIT_CM} alt="" />
            <div>
              <b>Story à valider</b>
              <small>
                Préparée par le community manager · tirée {animation ? 'de l’animation' : 'de la vidéo écran'} « {film} »{nomShop ? `, ${nomShop}` : ''}
              </small>
            </div>
          </div>
          <div className="val-ap">
            {post?.sourceVideo ? (
              <>
                <figure className="e">
                  <video src={post.sourceVideo} autoPlay loop muted playsInline />
                  <figcaption>{animation ? 'Animation' : 'Vidéo écran'}{duree ? ` · ${duree}` : ''}</figcaption>
                </figure>
                <span className="fl">→</span>
              </>
            ) : null}
            <figure>
              <div className="st-l">
                {story}
                <div className="st-c">
                  <span>250 px</span>
                  <span>300 px</span>
                </div>
              </div>
              <figcaption>Story · 1080 × 1920{duree ? ` · ${duree}` : ''} · MP4</figcaption>
            </figure>
          </div>
          <div className="val-ok">
            Repris {animation ? 'de l’animation' : 'de la vidéo'} : textes, prix du magasin, photos, couleurs, ordre et durée des scènes. Les bandes
            hachurées restent libres pour la barre du profil et le champ de réponse.
          </div>
        </div>
        <div className="val-d">
          <table>
            <tbody>
              <tr>
                <td>Où</td>
                <td>{ou}</td>
              </tr>
              <tr>
                <td>Compte</td>
                <td>
                  {txt(shop?.page) || nomShop || '—'}
                  <br />
                  <span className={relie === 'Page non reliée' ? 'rouge' : 'gris'}>{relie}</span>
                </td>
              </tr>
              <tr>
                <td>Quand</td>
                <td>{quand}</td>
              </tr>
              <tr>
                <td>Boost</td>
                <td>{v.boostCentimes > 0 ? euros(v.boostCentimes) : 'Aucun'}</td>
              </tr>
              <tr>
                <td>Campagne</td>
                <td>{campagne ?? '—'}</td>
              </tr>
              <tr>
                <td>Expire</td>
                <td className="rouge">{quandLisible(v.echeance)}</td>
              </tr>
            </tbody>
          </table>
          {motifPour ? (
            <label className="val-motif">
              {motifPour === 'refuser' ? 'Motif du refus' : 'Ce qu’il faut corriger'}
              <textarea value={motif} autoFocus onChange={(e) => setMotif(e.target.value)} />
            </label>
          ) : null}
          <div className="val-btn">
            {motifPour ? (
              <>
                <button type="button" className="p" disabled={occupe} onClick={() => void decision(motifPour)}>
                  {motifPour === 'refuser' ? 'Refuser' : 'Renvoyer au community manager'}
                </button>
                <button
                  type="button"
                  className="s"
                  disabled={occupe}
                  onClick={() => {
                    setMotifPour(null)
                    setAvis('')
                  }}
                >
                  Annuler
                </button>
              </>
            ) : (
              <>
                <button type="button" className="p" disabled={occupe} onClick={() => void decision('approuver')}>
                  {occupe ? 'Envoi…' : 'Approuver et programmer'}
                </button>
                <div className="d">
                  <button type="button" className="s" disabled={occupe} onClick={() => setMotifPour('corriger')}>
                    Corriger
                  </button>
                  <button type="button" className="s" disabled={occupe} onClick={() => setMotifPour('refuser')}>
                    Refuser
                  </button>
                </div>
              </>
            )}
          </div>
          {avis ? <div className="val-msg rouge">{avis}</div> : null}
          <div className="val-pied">
            Refus ou expiration : rien n’est publié, rien n’est payé.
            <br />
            Le franchisé{nomShop ? ` de ${nomShop}` : ''} est prévenu ; il ne valide pas.
          </div>
        </div>
      </div>
    )
  } else {
    // Écran a6 : après la décision, l'état rendu par Meta, puis les relevés.
    const dit = { approuvee: 'approuvée', refusee: 'refusée', expiree: 'expirée', a_corriger: 'renvoyée en correction' }[v.statut as Exclude<typeof v.statut, 'en_attente'>]
    const echec = donnees.canaux.some((c) => /echec|échec|erreur/i.test(c.statut))
    const etatCanal = (statut: string, erreurCanal?: string | null) =>
      /publi/i.test(statut)
        ? { t: 'Publiée', c: 'vert' }
        : /echec|échec|erreur/i.test(statut)
          ? { t: `Échec${erreurCanal ? ` · ${erreurCanal}` : ''}`, c: 'rouge' }
          : { t: 'En attente de l’heure prévue', c: 'gris' }
    const jourDe = (j: 1 | 7, r: Releve | null) => {
      const base = r?.le ?? (post?.date ? `${post.date}` : '')
      const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(base)
      if (!m) return `J+${j}`
      const d = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]) + (r?.le ? 0 : j), 12)
      return `J+${j} · ${d.getDate()} ${MOIS[d.getMonth()]}`
    }
    const cellule = (x: string | null) => (x == null ? <td className="gris">—</td> : <td>{x}</td>)
    const ligne = (j: 1 | 7, r: Releve | null) => (
      <tr key={j}>
        <td>{jourDe(j, r)}</td>
        {r?.motif && r.portee == null ? (
          <td className="gris" colSpan={4}>
            {r.motif}
          </td>
        ) : (
          <>
            {cellule(nombre(r?.portee))}
            {cellule(nombre(r?.interactions))}
            {cellule(nombre(r?.clics))}
            {cellule(euros(r?.depenseCentimes))}
          </>
        )}
      </tr>
    )
    const quandCourt = post?.date
      ? (() => {
          const d = new Date(`${post.date}T12:00:00`)
          return `${JOURS_COURTS[d.getDay()]} ${d.getDate()} ${MOIS[d.getMonth()]}${post.time ? ` ${post.time}` : ''}`
        })()
      : ''
    corps = (
      <div className="val-c val-c--suivi">
        <div className="val-g val-g--story">
          {story}
          <span className="gris" style={{ fontSize: 12 }}>
            Story{nomShop ? ` · ${nomShop}` : ''}{quandCourt ? ` · ${quandCourt}` : ''}
          </span>
        </div>
        <div className="val-d">
          <div className="val-t">
            <img src={PORTRAIT_CM} alt="" />
            <div>
              <b>{film} · story</b>
              <small>
                {campagne ? `${campagne} · ` : ''}
                {dit} {le(v.decideeLe)}
                {v.motif ? ` · ${v.motif}` : ''}
              </small>
            </div>
          </div>
          {v.statut === 'approuvee' ? (
            <>
              <div className="pub pub--nu" style={{ marginTop: 16 }}>
                <h3>Envoi à Meta</h3>
                <table>
                  <thead>
                    <tr>
                      <th>Réseau</th>
                      <th>État rendu par Meta</th>
                      <th>Le</th>
                    </tr>
                  </thead>
                  <tbody>
                    {donnees.canaux.length ? (
                      donnees.canaux.map((c) => {
                        const e = etatCanal(c.statut, c.erreur)
                        return (
                          <tr key={c.canal}>
                            <td>{c.libelle}</td>
                            <td className={e.c}>{e.t}</td>
                            <td>{court(c.le)}</td>
                          </tr>
                        )
                      })
                    ) : (
                      <tr>
                        <td colSpan={3} className="gris">
                          Programmée pour {quand}.
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
                <div className="vide">
                  {echec ? (
                    <button type="button" className="btn btn--primary btn--sm" style={{ marginRight: 10 }} disabled={occupe} onClick={() => void relancer()}>
                      {occupe ? 'Relance…' : 'Relancer'}
                    </button>
                  ) : null}
                  Relancer renvoie seulement ce qui a échoué ; une story déjà publiée ne repart pas.
                </div>
              </div>
              <div className="pub pub--nu" style={{ marginTop: 18 }}>
                <h3>Résultats</h3>
                <table>
                  <thead>
                    <tr>
                      <th />
                      <th>Portée</th>
                      <th>Interactions</th>
                      <th>Clics</th>
                      <th>Dépense</th>
                    </tr>
                  </thead>
                  <tbody>
                    {ligne(1, donnees.releves.j1)}
                    {ligne(7, donnees.releves.j7)}
                  </tbody>
                </table>
                <div className="vide">Les mêmes relevés comptent dans le retour de la campagne.</div>
              </div>
            </>
          ) : (
            <div className="val-pied" style={{ marginTop: 16 }}>
              {v.statut === 'a_corriger'
                ? 'Renvoyée en correction : le community manager reprend la conversation'
                : v.statut === 'expiree'
                  ? 'L’heure prévue est passée sans validation'
                  : 'Refusée'}{' '}
              : rien n’est publié, rien n’est payé.
            </div>
          )}
          {avis ? <div className="val-msg rouge">{avis}</div> : null}
        </div>
      </div>
    )
  }

  return (
    <div className="val" role="dialog" aria-modal="true" aria-label="Story du community manager" onClick={(e) => e.target === e.currentTarget && onFerme()}>
      <div style={{ position: 'relative', maxWidth: '100%' }}>
        {corps}
        <button type="button" className="val-x" aria-label="Fermer" onClick={onFerme}>
          ×
        </button>
      </div>
    </div>
  )
}
