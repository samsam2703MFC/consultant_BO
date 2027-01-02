import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import type { DragEvent } from 'react'
import * as api from '../../lib/api/module'
import type { MediaLibrary } from '../../lib/api/module'
import {
  deposerUnFilm,
  friseDuFilm,
  taillerLeLot,
  type EtiquettesDuLot,
  type FilmDepose,
  type InstantDeFilm,
  type MorceauFait,
} from '../../lib/social/api-films'
import { webshopProducts } from './sources'
import type { WebshopProduct } from './sources'
import { TagRect, dureeCourte } from './MediaTags'

/**
 * « Déposer un film » : l'uploader, le morceler, le taguer, l'envoyer vers la médiathèque
 * (01/01/2027, demande de Sam ; spec `2027-01-01-films-au-trait-community-manager-design.md` §10,
 * maquette validée `docs/maquettes/deposer-un-film/`).
 *
 * Le §9 partait d'un film DÉJÀ dans la médiathèque ; ici il arrive de l'ordinateur, et les quatre
 * verbes de la demande forment une seule traversée :
 *
 *   1. Le film       — un fichier, rangé dans la médiathèque du Marketing et remis à la régie.
 *   2. Les morceaux  — la frise seconde par seconde, et les bornes de chaque morceau.
 *   3. Les étiquettes — celles du lot, puis celles de chaque morceau.
 *   4. L'envoi       — la régie coupe, tout est rangé ici, puis envoyé chez TF Buddy.
 *
 * Ce que cet écran n'a PAS le droit de faire (§10.4) : publier. Il fabrique et il range.
 * La coupe est faite par la RÉGIE : il n'y a pas de second moteur vidéo dans le Marketing.
 */

type Etape = 1 | 2 | 3 | 4

const TYPES = ['video/mp4', 'video/quicktime', 'video/webm']

interface Morceau {
  key: string
  de: number
  a: number
  nom: string
  /** Le produit du webshop que ce morceau montre, s'il en montre un. '' = un décor. */
  produit: string
}

const cle = () => Math.random().toString(36).slice(2, 9)

/** « 3,5 s », comme partout dans la médiathèque. */
const secondes = (s: number) => `${s.toFixed(1).replace('.', ',')} s`

/** Un nombre de secondes tapé à la main : « 4,5 », « 4.5 » ou « 4,5 s » donnent tous 4,5. */
const lireSecondes = (texte: string): number | null => {
  const n = Number(texte.replace(',', '.').replace(/\s*s$/i, '').trim())

  return Number.isFinite(n) && n >= 0 ? Math.round(n * 10) / 10 : null
}

/** Le nom proposé pour un morceau : celui du film, et ses bornes, comme pour « En faire… ». */
const nomPropose = (film: string, de: number, a: number) =>
  `${film} — morceau ${secondes(de)} → ${secondes(a)}`.slice(0, 200)

export function DeposerFilm({
  library,
  shops,
  onClose,
}: {
  library: MediaLibrary
  shops: api.Shop[]
  onClose: (depose: boolean) => void
}) {
  const [etape, setEtape] = useState<Etape>(1)
  const [fichier, setFichier] = useState<File | null>(null)
  const [depot, setDepot] = useState<FilmDepose | null>(null)
  const [frise, setFrise] = useState<{ pas: number; duree: number; images: InstantDeFilm[] } | null>(null)
  const [morceaux, setMorceaux] = useState<Morceau[]>([])
  const [erreur, setErreur] = useState<string | null>(null)
  const [occupe, setOccupe] = useState<string | null>(null)
  const [resultats, setResultats] = useState<MorceauFait[] | null>(null)

  // Les étiquettes du lot. Le mouvement n'est pas ici : ce qui sort d'un film déposé est un
  // morceau, et l'écran le montre au lieu de le demander (§10.2).
  const [usages, setUsages] = useState<api.MediaUsage[]>(['ecrans', 'reseaux'])
  const [moments, setMoments] = useState<api.MediaMoment[]>([])
  const [saison, setSaison] = useState('')
  const [categorie, setCategorie] = useState('')
  const [sousCategorie, setSousCategorie] = useState('')
  const [boutique, setBoutique] = useState('')
  const [libres, setLibres] = useState('')

  // Les produits du webshop : le seul vocabulaire que la médiathèque accepte pour « produit ».
  // Sans eux on ne saurait pas DIRE qu'un morceau montre un produit, et la garde du mini-film
  // (« le produit n'est jamais dans le film », §9.4) n'aurait rien à mordre.
  const [produits, setProduits] = useState<WebshopProduct[] | null>(null)
  const [produitsErreur, setProduitsErreur] = useState<string | null>(null)

  const champ = useRef<HTMLInputElement>(null)
  // Vrai tant que l'écran est monté : une réponse qui arrive après sa fermeture n'écrit rien.
  // Le corps REMET à vrai : React monte, démonte et remonte en développement, et un `vivant`
  // qui ne se relève pas reste faux pour toujours — l'écran resterait sur « Dépôt du film… ».
  const vivant = useRef(true)
  useEffect(() => {
    vivant.current = true

    return () => { vivant.current = false }
  }, [])

  useEffect(() => {
    let vif = true
    webshopProducts()
      .then((l) => { if (vif) setProduits(l) })
      .catch((e) => { if (vif) setProduitsErreur(e instanceof Error ? e.message : 'webshop injoignable') })

    return () => { vif = false }
  }, [])

  const cat = useMemo(() => library.categories.find((c) => c.code === categorie), [library.categories, categorie])
  const dureeFilm = frise?.duree ?? (depot ? (depot.media.durationMs ?? 0) / 1000 : 0)
  const maxMorceau = depot?.morceauMaxS ?? 20
  const lotMax = depot?.lotMax ?? 12

  // Échap ferme, sauf pendant une coupe : on ne laisse pas un lot à moitié taillé sans le dire.
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && !occupe && onClose(etape === 4)
    window.addEventListener('keydown', onKey)

    return () => window.removeEventListener('keydown', onKey)
  }, [occupe, etape, onClose])

  const prendre = useCallback(async (f: File) => {
    if (!TYPES.includes(f.type)) {
      setErreur('Un film se dépose en MP4, MOV ou WebM.')

      return
    }
    setErreur(null)
    setFichier(f)
    setOccupe('Dépôt du film…')
    try {
      const d = await deposerUnFilm(f, f.name.replace(/\.[a-z0-9]+$/i, '').replace(/[-_]+/g, ' ').trim())
      if (!vivant.current) return
      setDepot(d)
      if (d.regie) setErreur(`Le film est rangé dans la médiathèque, mais la régie ne peut pas le couper : ${d.regie}`)
    } catch (e) {
      if (vivant.current) setErreur(e instanceof Error ? e.message : 'Le dépôt a échoué.')
      setFichier(null)
    } finally {
      if (vivant.current) setOccupe(null)
    }
  }, [])

  const versMorceaux = useCallback(async () => {
    if (!depot) return
    setOccupe('Lecture du film, seconde par seconde…')
    setErreur(null)
    try {
      const f = await friseDuFilm(depot.media.id)
      if (!vivant.current) return
      setFrise({ pas: f.pas, duree: f.duree, images: f.images })
      // Un premier morceau proposé : le début du film, sans dépasser la durée permise.
      if (morceaux.length === 0) {
        const a = Math.min(f.duree, maxMorceau, 4)
        setMorceaux([{ key: cle(), de: 0, a, nom: '', produit: '' }])
      }
      setEtape(2)
    } catch (e) {
      if (vivant.current) setErreur(e instanceof Error ? e.message : 'La frise n’a pas pu être faite.')
    } finally {
      if (vivant.current) setOccupe(null)
    }
  }, [depot, morceaux.length, maxMorceau])

  const poser = (key: string, patch: Partial<Morceau>) =>
    setMorceaux((list) => list.map((m) => (m.key === key ? { ...m, ...patch } : m)))

  const ajouter = () => {
    const dernier = morceaux[morceaux.length - 1]
    const de = dernier ? Math.min(dureeFilm, dernier.a + 0.5) : 0
    const a = Math.min(dureeFilm, de + Math.min(maxMorceau, 3))
    setMorceaux((list) => [...list, { key: cle(), de, a, nom: '', produit: '' }])
  }

  /** Ce qui cloche dans un morceau, ou null. Dit à l'écran, avant la coupe. */
  const reproche = useCallback((m: Morceau): string | null => {
    if (m.a <= m.de) return 'la fin doit venir après le début'
    if (m.a - m.de > maxMorceau) return `${secondes(maxMorceau)} au plus`
    if (dureeFilm > 0 && m.a > dureeFilm + 0.05) return `le film s’arrête à ${secondes(dureeFilm)}`

    return null
  }, [maxMorceau, dureeFilm])

  const reproches = useMemo(() => morceaux.map(reproche), [morceaux, reproche])
  const bon = reproches.every((r) => r === null) && morceaux.length > 0

  const tailler = useCallback(async () => {
    if (!depot || !bon) return
    setOccupe(`Coupe de ${morceaux.length} morceau${morceaux.length > 1 ? 'x' : ''} par la régie…`)
    setErreur(null)
    const commun: EtiquettesDuLot = {
      ...(usages.length ? { usages } : {}),
      ...(moments.length ? { moments } : {}),
      ...(saison ? { seasons: [saison] } : {}),
      ...(categorie ? { category: categorie } : {}),
      ...(sousCategorie ? { subcategory: sousCategorie } : {}),
      ...(boutique ? { shopId: boutique } : {}),
      ...(libres.trim() ? { freeTags: libres.split(',').map((t) => t.trim()).filter(Boolean) } : {}),
    }
    try {
      const r = await taillerLeLot(
        depot.media.id,
        morceaux.map((m) => ({
          de: m.de,
          a: m.a,
          nom: m.nom.trim() || nomPropose(depot.media.name, m.de, m.a),
          ...(m.produit ? { produits: [m.produit] } : {}),
        })),
        commun,
        true,
      )
      if (!vivant.current) return
      setResultats(r.morceaux)
      setEtape(4)
    } catch (e) {
      if (vivant.current) setErreur(e instanceof Error ? e.message : 'La coupe a échoué.')
    } finally {
      if (vivant.current) setOccupe(null)
    }
  }, [depot, bon, morceaux, usages, moments, saison, categorie, sousCategorie, boutique, libres])

  const onDrop = (e: DragEvent) => {
    e.preventDefault()
    const f = Array.from(e.dataTransfer.files)[0]
    if (f) void prendre(f)
  }

  const faits = resultats?.filter((r) => r.ok).length ?? 0
  const envoyes = resultats?.filter((r) => r.tfbuddy?.ok).length ?? 0

  return (
    <div className="imp" role="dialog" aria-modal="true" aria-label="Déposer un film">
      <div className="imp__box card">
        <div className="imp__head">
          <div>
            <div className="imp__kicker">Déposer un film</div>
            <ol className="imp__steps">
              {(['Le film', 'Les morceaux', 'Les étiquettes', 'L’envoi'] as const).map((label, i) => (
                <li key={label} className={etape === i + 1 ? 'is-on' : etape > i + 1 ? 'is-done' : ''}>
                  <span>{i + 1}</span>
                  {label}
                </li>
              ))}
            </ol>
          </div>
          <span className="media__spacer" />
          {etape < 4 ? (
            <button type="button" className="btn" disabled={!!occupe} onClick={() => onClose(false)}>
              Annuler
            </button>
          ) : null}
          {etape === 1 ? (
            <button type="button" className="btn btn--primary" disabled={!depot || !!occupe || !depot.source} onClick={() => void versMorceaux()}>
              Morceaux →
            </button>
          ) : etape === 2 ? (
            <>
              <button type="button" className="btn" disabled={!!occupe} onClick={() => setEtape(1)}>
                ← Le film
              </button>
              <button type="button" className="btn btn--primary" disabled={!bon || !!occupe} onClick={() => setEtape(3)}>
                Étiquettes →
              </button>
            </>
          ) : etape === 3 ? (
            <>
              <button type="button" className="btn" disabled={!!occupe} onClick={() => setEtape(2)}>
                ← Les morceaux
              </button>
              <button type="button" className="btn btn--primary" disabled={!bon || !!occupe} onClick={() => void tailler()}>
                Couper et envoyer {morceaux.length} morceau{morceaux.length > 1 ? 'x' : ''}
              </button>
            </>
          ) : (
            <button type="button" className="btn btn--primary" onClick={() => onClose(true)}>
              Voir dans la médiathèque
            </button>
          )}
        </div>

        {erreur ? <p className="imp__why dpf__erreur">{erreur}</p> : null}
        {occupe ? (
          <p className="muted dpf__occupe" role="status">
            {occupe}
          </p>
        ) : null}

        {etape === 1 ? (
          <div className="imp__body dpf__body">
            <button
              type="button"
              className="imp__drop"
              onClick={() => champ.current?.click()}
              onDragOver={(e) => e.preventDefault()}
              onDrop={onDrop}
            >
              <strong>Glissez le film ici</strong>
              <span>ou cliquez pour le choisir — MP4, MOV, WebM ; un seul à la fois</span>
            </button>
            <input
              ref={champ}
              type="file"
              accept={TYPES.join(',')}
              hidden
              onChange={(e) => {
                const f = e.target.files?.[0]
                e.target.value = ''
                if (f) void prendre(f)
              }}
            />
            {depot ? (
              <div className="dpf__depot">
                {depot.media.thumbnailUrl ? <img className="dpf__depot-v" src={depot.media.thumbnailUrl} alt="" /> : null}
                <div>
                  <div className="dpf__depot-n">{fichier?.name ?? depot.media.name}</div>
                  <div className="muted dpf__petit">
                    {depot.media.width && depot.media.height ? `${depot.media.width} × ${depot.media.height} · ` : ''}
                    {dureeCourte(depot.media.durationMs) ? `${dureeCourte(depot.media.durationMs)} · ` : ''}
                    {fichier ? `${(fichier.size / 1048576).toFixed(1).replace('.', ',')} Mo · ` : ''}
                    {(depot.media.format ?? '').toUpperCase() || 'MP4'}
                  </div>
                  <p className="muted dpf__note">
                    {depot.duplicate
                      ? 'Ce film était déjà dans la médiathèque : on reprend sa fiche plutôt que d’en faire une seconde. '
                      : ''}
                    Le film entier reste ici, dans la médiathèque du Marketing. Ce sont ses morceaux qui partent chez
                    TF Buddy : il n’accepte pas plus de 40 Mo par fichier.
                  </p>
                </div>
              </div>
            ) : null}
          </div>
        ) : null}

        {etape === 2 && frise ? (
          <div className="imp__body dpf__body">
            <span className="imp__label">Le film, seconde par seconde</span>
            <div className="dpf__ligne">
              <div className="dpf__frise">
                {frise.images.map((im) => (
                  <img key={im.t} src={im.image} alt={`À ${secondes(im.t)}`} />
                ))}
              </div>
              {morceaux.map((m, i) => {
                const g = Math.max(0, Math.min(100, (m.de / frise.duree) * 100))
                const l = Math.max(0, Math.min(100 - g, ((m.a - m.de) / frise.duree) * 100))

                return (
                  <div key={m.key} className={`dpf__seg${reproches[i] ? ' is-bad' : ''}`} style={{ left: `${g}%`, width: `${l}%` }}>
                    <b>{i + 1}</b>
                  </div>
                )
              })}
              <div className="dpf__ech">
                <span>0 s</span>
                <span>{secondes(frise.duree)}</span>
              </div>
            </div>

            <table className="imp__table dpf__table">
              <thead>
                <tr>
                  <th />
                  <th>Ce qu’on voit</th>
                  <th>Ici ça commence</th>
                  <th>Ici ça finit</th>
                  <th>Durée</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {morceaux.map((m, i) => {
                  const vignette = frise.images.find((im) => im.t >= m.de) ?? frise.images[0]

                  return (
                    <tr key={m.key} className={reproches[i] ? 'is-bad' : ''}>
                      <td>
                        {vignette ? <div className="dpf__mini"><img src={vignette.image} alt="" /></div> : null}
                      </td>
                      <td>
                        <input
                          className="dpf__nom"
                          value={m.nom}
                          placeholder={depot ? nomPropose(depot.media.name, m.de, m.a) : ''}
                          maxLength={200}
                          aria-label={`Ce qu’on voit dans le morceau ${i + 1}`}
                          onChange={(e) => poser(m.key, { nom: e.target.value })}
                        />
                      </td>
                      <td>
                        <input
                          className="dpf__s"
                          defaultValue={secondes(m.de)}
                          key={`de-${m.key}-${m.de}`}
                          aria-label={`Début du morceau ${i + 1}`}
                          onBlur={(e) => {
                            const v = lireSecondes(e.target.value)
                            if (v === null) e.target.value = secondes(m.de)
                            else poser(m.key, { de: v })
                          }}
                        />
                      </td>
                      <td>
                        <input
                          className="dpf__s"
                          defaultValue={secondes(m.a)}
                          key={`a-${m.key}-${m.a}`}
                          aria-label={`Fin du morceau ${i + 1}`}
                          onBlur={(e) => {
                            const v = lireSecondes(e.target.value)
                            if (v === null) e.target.value = secondes(m.a)
                            else poser(m.key, { a: v })
                          }}
                        />
                      </td>
                      <td>
                        {reproches[i] ? <span className="dpf__bad">{reproches[i]}</span> : secondes(Math.max(0, m.a - m.de))}
                      </td>
                      <td>
                        <button
                          type="button"
                          className="btn btn--sm"
                          disabled={morceaux.length < 2}
                          onClick={() => setMorceaux((list) => list.filter((x) => x.key !== m.key))}
                        >
                          Retirer
                        </button>
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>

            <div className="dpf__r">
              <button type="button" className="btn btn--sm" disabled={morceaux.length >= lotMax} onClick={ajouter}>
                + Un morceau de plus
              </button>
              <span className="muted dpf__petit">
                Un morceau dure {secondes(maxMorceau)} au plus, et un lot en porte {lotMax}. C’est la régie qui coupe,
                comme pour les films des écrans.
              </span>
            </div>
          </div>
        ) : null}

        {etape === 3 ? (
          <div className="imp__body dpf__body">
            <div className="imp__batch">
              <span className="imp__label">
                Pour {morceaux.length > 1 ? `les ${morceaux.length} morceaux` : 'le morceau'}
              </span>
              <div className="dpf__r">
                <span className="dpf__n">Usage</span>
                {api.MEDIA_USAGES.map((u) => (
                  <TagRect
                    key={u.value}
                    family="usage"
                    on={usages.includes(u.value)}
                    onClick={() =>
                      setUsages((l) => (l.includes(u.value) ? l.filter((v) => v !== u.value) : [...l, u.value]))
                    }
                  >
                    {u.label}
                  </TagRect>
                ))}
              </div>
              <div className="dpf__r">
                <span className="dpf__n">Mouvement</span>
                <TagRect family="mouvement" on>
                  Morceau
                </TagRect>
                <span className="muted dpf__petit">
                  Ce qui sort d’un film déposé est un morceau. Il garde le film d’où il vient, et les secondes
                  d’où il est tiré.
                </span>
              </div>
              <div className="dpf__r">
                <span className="dpf__n">Moment</span>
                {api.MEDIA_MOMENTS.map((m) => (
                  <TagRect
                    key={m.value}
                    family="moment"
                    on={moments.includes(m.value)}
                    onClick={() =>
                      setMoments((l) => (l.includes(m.value) ? l.filter((v) => v !== m.value) : [...l, m.value]))
                    }
                  >
                    {m.label}
                  </TagRect>
                ))}
              </div>
              <div className="dpf__r">
                <label>
                  <span className="dpf__n">Saison</span>
                  <select value={saison} onChange={(e) => setSaison(e.target.value)}>
                    <option value="">—</option>
                    {library.seasons.map((s) => (
                      <option key={s.code} value={s.code}>
                        {s.label}
                      </option>
                    ))}
                  </select>
                </label>
                <label>
                  <span className="dpf__n">Catégorie</span>
                  <select
                    value={categorie}
                    onChange={(e) => {
                      setCategorie(e.target.value)
                      setSousCategorie('')
                    }}
                  >
                    <option value="">Non classée</option>
                    {library.categories.map((c) => (
                      <option key={c.code} value={c.code}>
                        {c.label}
                      </option>
                    ))}
                  </select>
                </label>
                {cat?.subcategories.length ? (
                  <label>
                    <span className="dpf__n">Sous-catégorie</span>
                    <select value={sousCategorie} onChange={(e) => setSousCategorie(e.target.value)}>
                      <option value="">—</option>
                      {cat.subcategories.map((s) => (
                        <option key={s.code} value={s.code}>
                          {s.label}
                        </option>
                      ))}
                    </select>
                  </label>
                ) : null}
                <label>
                  <span className="dpf__n">Boutique</span>
                  <select value={boutique} onChange={(e) => setBoutique(e.target.value)}>
                    <option value="">Réseau</option>
                    {shops.map((s) => (
                      <option key={s.id} value={s.id}>
                        {s.name}
                      </option>
                    ))}
                  </select>
                </label>
                <label className="dpf__libres">
                  <span className="dpf__n">Étiquettes libres</span>
                  <input
                    value={libres}
                    placeholder="séparées par des virgules"
                    onChange={(e) => setLibres(e.target.value)}
                  />
                </label>
              </div>
            </div>

            <span className="imp__label">Chaque morceau</span>
            {produitsErreur ? (
              <p className="muted dpf__petit dpf__avert">
                Les produits du webshop ne sont pas joignables ({produitsErreur}) : on ne peut dire d’aucun morceau
                qu’il montre un produit, et la garde du mini-film n’aura rien à lire.
              </p>
            ) : null}
            <div className="dpf__g">
              {morceaux.map((m, i) => {
                const vignette = frise?.images.find((im) => im.t >= m.de) ?? frise?.images[0]

                return (
                  <div key={m.key} className="dpf__c">
                    <div className="dpf__c-v">
                      {vignette ? <img src={vignette.image} alt="" /> : null}
                      <span className="media__badge">▶ {secondes(Math.max(0, m.a - m.de))}</span>
                    </div>
                    <input
                      className="dpf__c-n"
                      value={m.nom}
                      placeholder={depot ? nomPropose(depot.media.name, m.de, m.a) : ''}
                      maxLength={200}
                      aria-label={`Nom du morceau ${i + 1}`}
                      onChange={(e) => poser(m.key, { nom: e.target.value })}
                    />
                    <label className="dpf__c-p">
                      <span className="dpf__n">Il montre</span>
                      <select
                        value={m.produit}
                        disabled={!produits}
                        onChange={(e) => poser(m.key, { produit: e.target.value })}
                      >
                        <option value="">un décor</option>
                        {(produits ?? []).map((pr) => (
                          <option key={pr.id} value={String(pr.id)}>
                            {pr.name}
                          </option>
                        ))}
                      </select>
                    </label>
                    <p className="muted dpf__c-w">
                      {m.produit
                        ? 'Bon pour un post — mais refusé comme décor d’un mini-film : le produit n’est jamais dans le film.'
                        : 'Un décor : il peut servir de fond à un mini-film.'}
                    </p>
                  </div>
                )
              })}
            </div>
          </div>
        ) : null}

        {etape === 4 && resultats ? (
          <div className="imp__body dpf__body">
            <div className="imp__progress">
              <div className="imp__bar" style={{ width: '100%' }} />
            </div>
            <p className="muted dpf__bilan">
              {faits} morceau{faits > 1 ? 'x' : ''} coupé{faits > 1 ? 's' : ''} par la régie et rangé
              {faits > 1 ? 's' : ''} dans la médiathèque du Marketing
              {envoyes ? `, dont ${envoyes} envoyé${envoyes > 1 ? 's' : ''} dans celle de TF Buddy` : ''}.
            </p>
            <div className="dpf__res">
              {resultats.map((r) => (
                <div key={r.rang} className="dpf__res-l">
                  {r.media?.thumbnailUrl ? <div className="dpf__mini"><img src={r.media.thumbnailUrl} alt="" /></div> : null}
                  <span className="dpf__res-n">{r.nom}</span>
                  <span className={`dpf__res-e${r.ok && r.tfbuddy?.ok ? ' is-ok' : r.ok ? ' is-half' : ' is-bad'}`}>
                    {!r.ok
                      ? r.erreur
                      : r.tfbuddy?.ok
                        ? `Rangé ici · envoyé chez TF Buddy${r.tfbuddy.tfbId ? ` (n° ${r.tfbuddy.tfbId})` : ''}`
                        : `Rangé ici · pas envoyé chez TF Buddy : ${r.tfbuddy?.message || 'raison inconnue'}`}
                  </span>
                </div>
              ))}
            </div>
            <p className="muted dpf__petit">
              Le film entier reste dans la médiathèque du Marketing : on le garde pour en retailler d’autres morceaux
              plus tard. Rien n’est publié — les morceaux sont rangés, c’est tout.
            </p>
          </div>
        ) : null}
      </div>
    </div>
  )
}
