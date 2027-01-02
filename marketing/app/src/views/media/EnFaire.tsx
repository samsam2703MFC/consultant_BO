import { useEffect, useState } from 'react'
import type { MediaAsset } from '../../lib/api/module'
import * as films from '../../lib/social/api-films'
import type { InstantDeFilm } from '../../lib/social/api-films'
import Erreur from '../../components/Erreur'
import { dureeCourte } from './MediaTags'

/**
 * « En faire… » — ce qu'on tire d'un film de la médiathèque (01/01/2027, §9 de la spec des films au
 * trait, demandes de Sam du 01/01/2027).
 *
 *   Une image     un instant du film, versé en photo : il devient le fond d'un visuel de post.
 *   Un morceau    un bout du film, recoupé par la régie et reversé en vidéo.
 *   Un mini-film  ce morceau mis de côté, puis deux à quatre bout à bout.
 *
 * Rien ne se publie ici : ce panneau FABRIQUE et RANGE dans la médiathèque. « La médiathèque ne
 * publie pas » (§9.4) — c'est le Social, et seulement au clic, qui programme un post.
 */

interface Props {
  asset: MediaAsset
  /** Un média neuf est arrivé dans la médiathèque : la liste est à relire. */
  onFait: (media: MediaAsset) => void
}

/** Un morceau mis de côté pour le montage : d'où il vient et entre quelles bornes. */
interface Part {
  media: string
  nom: string
  de: number
  a: number
}

const MONTAGE_MIN = 2
const MONTAGE_MAX = 4
const secondes = (v: number) => `${v.toFixed(1).replace(/\.0$/, '').replace('.', ',')} s`

export default function EnFaire({ asset, onFait }: Props) {
  const [ouvert, setOuvert] = useState<'' | 'image' | 'morceau'>('')
  const [instants, setInstants] = useState<InstantDeFilm[] | null>(null)
  const [busy, setBusy] = useState('')
  const [erreur, setErreur] = useState<string | null>(null)
  const [de, setDe] = useState(0)
  const [a, setA] = useState(3)
  const [parts, setParts] = useState<Part[]>([])

  const duree = asset.durationMs ? asset.durationMs / 1000 : null

  // Le film change : tout se referme, et les morceaux mis de côté restent — on monte souvent
  // un mini-film avec des bouts de plusieurs films.
  useEffect(() => {
    setOuvert('')
    setInstants(null)
    setErreur(null)
    setDe(0)
    setA(duree ? Math.min(3, duree) : 3)
  }, [asset.id, duree])

  async function frise() {
    setOuvert('image')
    if (instants) return
    setBusy('frise')
    setErreur(null)
    try {
      const r = await films.instantsDuFilm(asset.id, 6)
      setInstants(r.instants)
    } catch (e) {
      setErreur(e instanceof Error ? e.message : String(e))
    } finally {
      setBusy('')
    }
  }

  async function verser(t: number) {
    setBusy(`instant-${t}`)
    setErreur(null)
    try {
      const r = await films.verserInstant(asset.id, t)
      onFait(r.media)
      setOuvert('')
    } catch (e) {
      setErreur(e instanceof Error ? e.message : String(e))
    } finally {
      setBusy('')
    }
  }

  async function couper() {
    setBusy('morceau')
    setErreur(null)
    try {
      const r = await films.couperMorceau(asset.id, de, a)
      onFait(r.media)
      setOuvert('')
    } catch (e) {
      setErreur(e instanceof Error ? e.message : String(e))
    } finally {
      setBusy('')
    }
  }

  async function monter() {
    setBusy('montage')
    setErreur(null)
    try {
      const r = await films.monterMiniFilm(parts.map((p) => ({ media: p.media, de: p.de, a: p.a })))
      onFait(r.media)
      setParts([])
    } catch (e) {
      setErreur(e instanceof Error ? e.message : String(e))
    } finally {
      setBusy('')
    }
  }

  const bornesOk = a > de && a - de >= 0.5 && (!duree || a <= duree + 0.05)

  return (
    <div className="enfaire">
      <div className="enfaire__head">
        <b>En faire…</b>
        <span className="muted">
          {duree ? dureeCourte(asset.durationMs) : 'durée inconnue'}
          {asset.width && asset.height ? ` · ${asset.width} × ${asset.height}` : ''}
        </span>
      </div>

      <div className="enfaire__row">
        <button type="button" className={`btn btn--sm${ouvert === 'image' ? ' is-on' : ''}`} onClick={() => void frise()}>
          Une image du film
        </button>
        <button type="button" className={`btn btn--sm${ouvert === 'morceau' ? ' is-on' : ''}`} onClick={() => setOuvert(ouvert === 'morceau' ? '' : 'morceau')}>
          Un morceau
        </button>
        <button
          type="button"
          className="btn btn--sm"
          disabled={!bornesOk || parts.length >= MONTAGE_MAX}
          onClick={() => setParts([...parts, { media: asset.id, nom: asset.name, de, a }])}
        >
          Mettre de côté pour un mini-film
        </button>
      </div>

      {ouvert === 'image' ? (
        <div className="enfaire__frise">
          {busy === 'frise' ? (
            <span className="muted">Lecture du film…</span>
          ) : instants?.length ? (
            instants.map((x) => (
              <button
                key={x.t}
                type="button"
                className="enfaire__inst"
                disabled={!!busy}
                onClick={() => void verser(x.t)}
                title={`Verser l’image de ${secondes(x.t)} dans la médiathèque`}
              >
                <img src={x.image} alt="" />
                <span>{busy === `instant-${x.t}` ? 'Versement…' : secondes(x.t)}</span>
              </button>
            ))
          ) : (
            <span className="muted">Aucune image n’a pu être tirée de ce film.</span>
          )}
        </div>
      ) : null}

      {ouvert === 'morceau' ? (
        <div className="enfaire__coupe">
          <label className="media__field">
            De
            <input type="number" min={0} max={duree ?? 600} step={0.5} value={de} onChange={(e) => setDe(Number(e.target.value))} />
          </label>
          <label className="media__field">
            à
            <input type="number" min={0} max={duree ?? 600} step={0.5} value={a} onChange={(e) => setA(Number(e.target.value))} />
          </label>
          <span className="muted">{bornesOk ? secondes(a - de) : 'une demi-seconde au moins, et dans le film'}</span>
          <button type="button" className="btn btn--primary btn--sm" disabled={!bornesOk || !!busy} onClick={() => void couper()}>
            {busy === 'morceau' ? 'La régie coupe…' : 'Couper et ranger'}
          </button>
        </div>
      ) : null}

      {parts.length ? (
        <div className="enfaire__montage">
          <b>Mini-film — {parts.length} morceau{parts.length > 1 ? 'x' : ''} sur {MONTAGE_MAX}</b>
          <ol>
            {parts.map((p, i) => (
              <li key={`${p.media}-${p.de}-${i}`}>
                <span>
                  {p.nom} · {secondes(p.de)} → {secondes(p.a)}
                </span>
                <button type="button" className="btn btn--ghost btn--sm" onClick={() => setParts(parts.filter((_, j) => j !== i))} aria-label="Retirer ce morceau">
                  ✕
                </button>
              </li>
            ))}
          </ol>
          <div className="enfaire__row">
            <span className="muted">
              {parts.reduce((n, p) => n + (p.a - p.de), 0) > 5
                ? `Un mini-film dure 5 secondes au plus : ceux-ci en font ${secondes(parts.reduce((n, p) => n + (p.a - p.de), 0))}.`
                : parts.length < MONTAGE_MIN
                  ? 'Il en faut deux au moins.'
                  : 'Bout à bout, dans cet ordre.'}
            </span>
            <button
              type="button"
              className="btn btn--primary btn--sm"
              disabled={parts.length < MONTAGE_MIN || parts.reduce((n, p) => n + (p.a - p.de), 0) > 5 || !!busy}
              onClick={() => void monter()}
            >
              {busy === 'montage' ? 'La régie monte…' : 'Monter le mini-film'}
            </button>
          </div>
        </div>
      ) : null}

      {erreur ? <Erreur>{erreur}</Erreur> : null}
      <p className="muted media__note">
        Un mini-film est un décor : il ne montre jamais un produit, un texte ni un logo. Le produit se pose par-dessus,
        en vraie photo. Rien ne part sur les réseaux d’ici.
      </p>
    </div>
  )
}
