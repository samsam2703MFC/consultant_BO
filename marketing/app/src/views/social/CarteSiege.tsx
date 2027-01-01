import { useEffect, useMemo, useState } from 'react'
import { dLabel } from '../../lib/social/format'
import { codeCompo, compoDuCode } from '../../lib/social/api-trooper-siege'
import type { AnimationSiege, CompoAnimation, ComposerAnimation, Illustrations, InstagramSiege, LangueSiege, OptionsSiege, PageSiege, PositionTexte, PostProgramme, ProduitsSiege, PropositionSiege, PubEditeur, TextesVisuel } from '../../lib/social/api-trooper-siege'
import Heure24 from '../../components/Heure24'

/**
 * La carte d'un post du siège (17/12/2026, maquette docs/maquettes/editeur-unique ; Sam : « les deux éditeurs doivent
 * être identiques et doivent être développés de la même manière ») : la carte d'un post prêt du dashboard du magasin
 * (Assistant IA › Community manager, panel/public/dashboard/dashboard.js : ipvMiseRang, ipvFonds, ipvPromoBouton,
 * ipvPhraseRang), dessinée par le même moteur. Le siège n'y ajoute que la ligne des magasins (chacun dans sa langue ; le
 * magasin choisi montre son visuel et son texte). Chaque changement redessine le post (api/social/src/assistantsiege.php).
 * L'éditeur unique (17/12/2026, maquette docs/maquettes/editeur-unique-magasin) : au magasin, pas de ligne des magasins ;
 * pour les deux, le cadeau d'une promotion (en photo, pastille) et l'illustration du produit ; au magasin, le post ou
 * le dark post (son budget pub).
 * La carte du post (18/12/2026, maquette docs/maquettes/carte-post-textes-animation ; Sam : « changer les textes, des
 * templates de positionnement du texte, décider si le post est une photo ou une animation ») : Photo | Animation et ses
 * quatre modèles, la place du texte sur La vitrine, les quatre textes du visuel du magasin regardé (au magasin, un texte
 * changé fait passer le post « À valider »).
 * Un post par ligne, FR et NL (18/12/2026, maquette docs/maquettes/posts-en-lignes-fr-nl ; Sam : « un post par ligne, le
 * texte en français pour tous les magasins en français, le texte en néerlandais pour tous les magasins néerlandais, une
 * visualisation du post en français et une en néerlandais ») : au siège, une vignette par langue avec son texte et les
 * textes de son visuel (rangés par langue), puis les réglages communs ; plus d'onglets par magasin.
 */

export interface VueCarte {
  image: string | null
  pages: PageSiege[]
  options: OptionsSiege
  /** Le post Instagram du magasin regardé (le siège, Instagram allumé) ; null : pas demandé. */
  instagram?: InstagramSiege | null
  /** Les textes de Trooper sur le visuel du magasin regardé. */
  textes?: TextesVisuel | null
  /** Le post animé (le SVG animé, montré tel quel) ; null : une photo. */
  anime?: AnimationSiege | null
  /** Au siège : un visuel par langue, FR puis NL. */
  langues?: LangueSiege[]
}
export interface Carte {
  prop: PropositionSiege
  /** Le magasin dont on regarde le post. */
  vu: string
  vue?: VueCarte
  /** Un dessin en cours. */
  charge?: boolean
  erreurDessin?: string
  /** Le résultat de la programmation. */
  fait?: PostProgramme
}

/** Les mises en page en petit (les schémas du dashboard, IPV_SCHEMAS) : des rectangles, pas d'image. */
const SCHEMAS: Record<string, string> = {
  vitrine: '<rect x="5" y="4" width="20" height="2" rx="1"/><rect x="7" y="9" width="16" height="3" rx="1"/><rect x="8" y="15" width="14" height="10" rx="2" opacity=".45"/><circle cx="23" cy="15" r="3"/><rect x="9" y="29" width="12" height="2.5" rx="1" opacity=".6"/>',
  plein: '<rect x="3" y="3" width="8" height="2" rx="1"/><rect x="3" y="7" width="24" height="17" rx="2" opacity=".45"/><circle cx="24" cy="22" r="3"/><rect x="3" y="27" width="20" height="3.5" rx="1"/><rect x="3" y="33" width="24" height="1" opacity=".6"/>',
  prix: '<rect x="3" y="3" width="8" height="2" rx="1"/><rect x="3" y="8" width="16" height="3" rx="1"/><rect x="3" y="13" width="18" height="7" rx="1"/><rect x="12" y="21" width="16" height="12" rx="2" opacity=".45"/>',
  'deux-tons': '<rect x="0" y="22" width="30" height="15" opacity=".25"/><rect x="5" y="3" width="20" height="2" rx="1"/><rect x="7" y="7" width="16" height="3" rx="1"/><rect x="9" y="12" width="12" height="17" rx="2" opacity=".45"/><rect x="10" y="31" width="10" height="3" rx="1"/>',
  etiquette: '<rect x="5" y="3" width="20" height="2" rx="1"/><rect x="7" y="8" width="16" height="14" rx="2" opacity=".45"/><rect x="3" y="24" width="24" height="9" rx="1.5" opacity=".3"/><rect x="5" y="27" width="11" height="3" rx="1"/><rect x="19" y="26.5" width="6" height="4" rx="1"/>',
  selection: '<rect x="5" y="3" width="20" height="2" rx="1"/><rect x="6" y="7" width="18" height="3" rx="1"/><rect x="3" y="15" width="7" height="7" rx="1" opacity=".45"/><rect x="11.5" y="15" width="7" height="7" rx="1" opacity=".45"/><rect x="20" y="15" width="7" height="7" rx="1" opacity=".45"/><rect x="3" y="24" width="7" height="1.5" rx=".7"/><rect x="11.5" y="24" width="7" height="1.5" rx=".7"/><rect x="20" y="24" width="7" height="1.5" rx=".7"/><rect x="9" y="30" width="12" height="2.5" rx="1" opacity=".6"/>',
  promotion: '<rect x="5" y="3" width="20" height="2" rx="1"/><rect x="4" y="8" width="22" height="8" rx="1"/><rect x="8" y="18" width="14" height="2" rx="1" opacity=".6"/><rect x="9" y="22" width="12" height="7" rx="2" opacity=".45"/><rect x="8" y="31" width="14" height="2.5" rx="1" opacity=".6"/>',
  mot: '<rect x="5" y="3" width="20" height="2" rx="1"/><rect x="4" y="9" width="22" height="3" rx="1"/><rect x="4" y="14" width="17" height="3" rx="1"/><rect x="4" y="19" width="10" height="1.5" rx=".7" opacity=".6"/><rect x="4" y="27" width="9" height="4" rx="1"/><rect x="17" y="24" width="10" height="8" rx="2" opacity=".45"/>',
  rdv: '<rect x="5" y="3" width="20" height="2" rx="1"/><rect x="8" y="7" width="14" height="3" rx="1"/><rect x="8" y="11.5" width="14" height="1.5" rx=".7" opacity=".6"/><rect x="4" y="15" width="22" height="5" rx="1"/><rect x="10" y="22" width="10" height="7" rx="2" opacity=".45"/><rect x="9" y="31" width="12" height="2.5" rx="1" opacity=".6"/>',
}
const Schema = ({ id }: { id: string }) => (
  <svg viewBox="0 0 30 37" aria-hidden="true" dangerouslySetInnerHTML={{ __html: `<rect class="f" width="30" height="37" rx="3"/>${SCHEMAS[id] ?? ''}` }} />
)

const pluriel = (n: number, mot: string) => `${n} ${mot}${n > 1 ? 's' : ''}`
const listeNoms = (l: string[]) => (l.length > 1 ? `${l.slice(0, -1).join(', ')} et ${l[l.length - 1]}` : (l[0] ?? ''))
const idDe = (x: PropositionSiege['promotion']) => (x == null ? 0 : typeof x === 'number' ? x : x.id)
const TEXTES: { id: keyof TextesVisuel; nom: string }[] = [
  { id: 'accroche', nom: 'Accroche' },
  { id: 'titre', nom: 'Titre' },
  { id: 'bandeau', nom: 'Bandeau' },
  { id: 'pied', nom: 'Pied' },
]
const POSITIONS: { id: PositionTexte; nom: string }[] = [
  { id: 'haut', nom: 'En haut' },
  { id: 'gauche', nom: 'À gauche' },
  { id: 'bas', nom: 'En bas' },
]
const secondes = (n: number) => `${String(Math.round(n * 10) / 10).replace('.', ',')} s`
const cle = (t: string) => t.replace(/'/g, '’').replace(/\s+/g, ' ').trim().toLowerCase()

export interface CarteSiegeProps {
  carte: Carte
  libelleReseaux: string
  /** Le réseau du magasin regardé (Instagram ou non), dit sous le texte. */
  noteReseau: string
  occupe: boolean
  autreEnCours: boolean
  catalogue: ProduitsSiege | null
  catalogueErreur: string
  onCatalogue: () => void
  onVoir: (id: string) => void
  onChanger: (patch: Partial<PropositionSiege>) => void
  onHeure: (h: string) => void
  onRetirer: () => void
  onAutre: () => void
  /** L'éditeur du magasin (sa session) : ni ligne des magasins, le dark post. */
  auMagasin?: boolean
  /** Les budgets d'un dark post (au magasin) ; null : pas encore lus. */
  pub?: PubEditeur | null
  /** Les illustrations du produit chez le magasin regardé. */
  onIllustrations?: (produit: string) => Promise<Illustrations>
  /** Mes animations (le siège) : enregistrer une composition sous un nom ; son id. */
  onEnregistrerAnimation?: (nom: string, compo: CompoAnimation) => Promise<string>
  onRetirerAnimation?: (id: string) => Promise<void>
}

export default function CarteSiege(p: CarteSiegeProps) {
  const { carte: c, catalogue } = p
  const prop = c.prop
  const vue = c.vue
  const o = vue?.options
  const fait = !!c.fait?.id
  const ferme = p.occupe || !!c.charge || fait
  const [menu, setMenu] = useState<'promo' | 'phrases' | null>(null)
  const [brouillon, setBrouillon] = useState<string | null>(null)
  const [brouillonNl, setBrouillonNl] = useState<string | null>(null)
  const [prods, setProds] = useState<'un' | 'plusieurs' | null>(null)
  const [cherche, setCherche] = useState('')
  const [categorie, setCategorie] = useState('')
  const [pris, setPris] = useState<string[]>([])
  const [illus, setIllus] = useState<{ produit: string; l: Illustrations | null; erreur: string } | null>(null)
  const [texteIg, setTexteIg] = useState<string | null>(null)
  const [brouillonT, setBrouillonT] = useState<TextesVisuel>({})
  const [igOuvert, setIgOuvert] = useState(false)
  // Au siège, la carte est une ligne : une vignette par langue (la maquette posts-en-lignes-fr-nl).
  const lignes = !p.auMagasin
  // Un autre magasin regardé : son texte Instagram et ses textes du visuel à lui.
  useEffect(() => {
    setTexteIg(null)
    setBrouillonT({})
  }, [c.vu])
  // Le post animé, montré tel quel : le SVG (ses animations CSS tournent dans une image).
  const svgAnime = vue?.anime?.svg ?? null
  const urlAnime = useMemo(() => (svgAnime ? URL.createObjectURL(new Blob([svgAnime], { type: 'image/svg+xml' })) : null), [svgAnime])
  useEffect(() => () => { if (urlAnime) URL.revokeObjectURL(urlAnime) }, [urlAnime])

  const page = vue?.pages.find((x) => x.id === c.vu)
  const selection = prop.mise === 'selection'
  const modeleSans = { modele: (prop.modeleAvant as string | null | undefined) || prop.modele, modeleAvant: null }
  const nomDe = (id: string | null | undefined) => catalogue?.produits.find((x) => x.id === id)?.nom ?? (id === prop.produit ? (prop.titre ?? id) : id) ?? ''
  const nlOk = prop.magasins.filter((m) => m.langue === 'nl').map((m) => m.nom)

  // ----- La phrase d'une sélection -----
  const max = o?.phraseMax ?? 45
  const phrase = brouillon ?? prop.phraseSelection ?? ''
  const envoyerPhrase = () => {
    if (brouillon === null) return
    const v = brouillon.replace(/\s+/g, ' ').trim()
    setBrouillon(null)
    if (v !== (prop.phraseSelection ?? '')) p.onChanger({ phraseSelection: v || null })
  }
  const envoyerNl = () => {
    if (brouillonNl === null) return
    const v = brouillonNl.replace(/\s+/g, ' ').trim()
    setBrouillonNl(null)
    if (v !== (prop.phraseSelectionNl ?? '')) p.onChanger({ phraseSelectionNl: v || null })
  }

  // ----- Les produits -----
  const ouvrirProduits = (mode: 'un' | 'plusieurs') => {
    p.onCatalogue()
    setProds(mode)
    setCherche('')
    setPris([prop.produit, ...(prop.autres ?? [])].filter((x): x is string => !!x))
    setCategorie(catalogue?.produits.find((x) => x.id === prop.produit)?.categorie ?? '')
  }
  const aMax = (o?.autresMax ?? catalogue?.autresMax ?? 3) + 1
  const cat = categorie || catalogue?.produits.find((x) => x.id === prop.produit)?.categorie || catalogue?.categories[0] || ''
  const mots = cherche.trim().toLowerCase().split(/\s+/).filter(Boolean)
  const trouves = (catalogue?.produits ?? []).filter((x) => x.photo && mots.every((m) => x.nom.toLowerCase().includes(m))).slice(0, 12)
  const deCat = (catalogue?.produits ?? []).filter((x) => x.categorie === cat)
  const prendreUn = (id: string) => {
    setProds(null)
    p.onChanger({ produit: id, autres: [], mise: selection ? 'vitrine' : prop.mise, promotion: null, menu: null, ...modeleSans })
  }
  const garder = () => {
    setProds(null)
    p.onChanger({ produit: pris[0], autres: pris.slice(1), mise: 'selection', promotion: null, menu: null, ...modeleSans })
  }

  // ----- Promo ▾ -----
  const promos = o?.promotions ?? []
  const menus = o?.menus ?? []
  const promoCur = idDe(prop.promotion)
  const menuCur = idDe(prop.menu)
  const x = typeof prop.promotion === 'object' && prop.promotion ? prop.promotion : null
  const m = typeof prop.menu === 'object' && prop.menu ? prop.menu : null
  const choisirPromo = (id: number, genre: 'promotion' | 'menu' | null) => {
    setMenu(null)
    if (!genre) return p.onChanger({ promotion: null, menu: null, ...modeleSans, remise: null, offre: null, du: null, au: null })
    const avant = { modeleAvant: (prop.modeleAvant as string | null | undefined) || prop.modele, remise: null, offre: null, du: null, au: null }
    p.onChanger(genre === 'menu' ? { menu: id, promotion: null, ...avant } : { promotion: id, menu: null, ...avant })
  }

  const voirNom = prop.magasins.find((x) => x.id === c.vu)

  // ----- Photo ou animation, la place du texte, les textes du visuel -----
  const anime = prop.anime ?? null
  const animations = o?.animations ?? []
  // Composer son animation (19/12/2026) : une composition `c:…`, ou une de « Mes animations » (`reseau`).
  const compoCur = compoDuCode(anime)
  const reseauCur = animations.find((a) => a.id === anime && a.reseau) ?? null
  const modeles = animations.filter((a) => !a.reseau)
  const mesAnimations = animations.filter((a) => a.reseau)
  const composer = () => p.onChanger({ anime: codeCompo(reseauCur?.compo ?? compoCur ?? { texte: 'monte', photo: 'recule', prix: 'pop', ambiance: 'aucune', duree: 8 }) })
  const vitrine = (prop.mise || 'vitrine') === 'vitrine'
  const position: PositionTexte = prop.position ?? 'haut'
  const siens = prop.textes?.[c.vu] ?? {}
  const trooper = vue?.textes ?? {}
  const champs = selection && anime !== 'defile' ? TEXTES.filter((t) => t.id === 'bandeau' || t.id === 'pied') : TEXTES
  const valeurT = (k: keyof TextesVisuel) => brouillonT[k] ?? siens[k] ?? trooper[k] ?? ''
  const changes = TEXTES.filter((t) => siens[t.id] != null).map((t) => t.nom.toLowerCase())
  /** Au siège : les textes d'une langue, pour tous ses magasins. */
  const poserLangue = (l: string, nouveaux: TextesVisuel) => {
    const tous = { ...(prop.textes ?? {}) }
    if (Object.keys(nouveaux).length) tous[l] = nouveaux
    else delete tous[l]
    p.onChanger({ textes: tous })
  }
  const poserTextes = (nouveaux: TextesVisuel) => {
    const tous = { ...(prop.textes ?? {}) }
    if (Object.keys(nouveaux).length) tous[c.vu] = nouveaux
    else delete tous[c.vu]
    p.onChanger({ textes: tous })
  }
  const envoyerTexte = (k: keyof TextesVisuel) => {
    const b = brouillonT[k]
    if (b === undefined) return
    setBrouillonT(({ [k]: _, ...r }) => r)
    const v = b.replace(/\s+/g, ' ').trim()
    const avant = siens[k] ?? null
    const nouveau = v === '' || v === (trooper[k] ?? '') ? null : v
    if (nouveau === avant) return
    const { [k]: _old, ...reste } = siens
    poserTextes(nouveau === null ? reste : { ...reste, [k]: nouveau })
  }

  // ----- L'illustration du produit (le dashboard : ipvIllus) -----
  const ouvrirIllus = () => {
    const prod = prop.produit
    if (!prod || !p.onIllustrations) return
    if (illus?.produit === prod) return setIllus(null)
    setIllus({ produit: prod, l: null, erreur: '' })
    p.onIllustrations(prod)
      .then((l) => setIllus((y) => (y?.produit === prod ? { ...y, l } : y)))
      .catch((e) => setIllus((y) => (y?.produit === prod ? { ...y, erreur: e instanceof Error ? e.message : String(e) } : y)))
  }
  const illusCur = prop.illus ?? illus?.l?.auto ?? null

  // ----- Le cadeau d'une promotion -----
  const cadeau = typeof prop.promotion === 'object' && prop.promotion?.cadeau ? prop.promotion.cadeau : null

  // ----- Post ou dark post (au magasin) -----
  const dark = prop.type === 'dark'
  const pubOptions = p.pub?.options ?? []
  const pubDefaut = () => {
    const o2 = pubOptions.find((y) => y.n === p.pub?.conseil) ?? pubOptions[0]
    return o2 ? { n: o2.n, montant: o2.montant } : null
  }

  return (
    <article className={`card fcm__carte tsg__carte${fait ? ' is-fait' : ''}`}>
      <div className="fcm__carte-tete">
        <div>
          <span className="fpub__fort">{dLabel(prop.jour)}</span>
          <span className="muted fpub__petit">
            <Heure24 className="tsg__heure" min="06:00" max="22:00" value={prop.heure} disabled={ferme} aria-label="Heure du post" onChange={(v) => p.onHeure(v)} />{' '}
            · {p.libelleReseaux}
          </span>
        </div>
        {fait ? null : (
          <button type="button" className="fcm__retirer" title="Retirer ce post" aria-label="Retirer ce post" disabled={p.occupe} onClick={p.onRetirer}>
            ×
          </button>
        )}
      </div>

      {lignes ? (
        vue?.langues?.length ? (
          vue.langues.map((l) => (
            <BlocLangue
              key={l.langue}
              l={l}
              siens={prop.textes?.[l.langue] ?? {}}
              champs={champs}
              textesMax={o?.textesMax}
              ferme={ferme}
              charge={!!c.charge}
              onPoser={(t) => poserLangue(l.langue, t)}
            />
          ))
        ) : (
          <div className={`tsg__visuel is-attente${c.charge ? ' is-calcul' : ''}`}>
            <span>{c.charge || !vue ? 'Le visuel se dessine…' : 'Aucun des magasins choisis ne peut publier ce post.'}</span>
          </div>
        )
      ) : (
      <div className={`tsg__visuel${vue?.image ? '' : ' is-attente'}${c.charge ? ' is-calcul' : ''}`}>
        {urlAnime ? (
          <img src={urlAnime} alt={`Le post animé de ${voirNom?.nom ?? ''}`} />
        ) : vue?.image ? (
          <img src={vue.image} alt={`Le visuel de ${voirNom?.nom ?? ''}`} />
        ) : (
          <span>{c.charge || !vue ? 'Le visuel se dessine…' : 'Aucun des magasins choisis ne peut publier ce post.'}</span>
        )}
      </div>
      )}
      {c.erreurDessin ? <span className="fcm__ko">{c.erreurDessin}</span> : null}

      {o && !fait ? (
        <div className="tsg__reglages">
          {/* Le post : une photo ou une animation (et son modèle) */}
          {animations.length ? (
            <div className="tsg__rang">
              <small>Le post</small>
              <span className="tsg__seg" role="group" aria-label="Photo ou animation">
                <button type="button" className={!anime ? 'is-on' : ''} aria-pressed={!anime} disabled={ferme} onClick={() => anime && p.onChanger({ anime: null })}>
                  Photo
                </button>
                <button
                  type="button"
                  className={anime ? 'is-on' : ''}
                  aria-pressed={!!anime}
                  disabled={ferme || !prop.produit}
                  title={prop.produit ? undefined : 'Une animation montre un produit'}
                  onClick={() => !anime && p.onChanger({ anime: selection ? 'defile' : animations[0]?.id ?? 'entree' })}
                >
                  Animation
                </button>
              </span>
            </div>
          ) : null}
          {anime ? (
            <div className="tsg__rang tsg__anime">
              <small>Animation{vue?.anime ? ` · ${secondes(vue.anime.duree)}` : ''}</small>
              <div className="tsg__puces" role="group" aria-label="Le modèle d’animation">
                {modeles.map((a) => {
                  const off = a.id === 'defile' && !selection
                  return (
                    <button
                      key={a.id}
                      type="button"
                      className={`${a.id === anime ? 'is-on' : ''}${off ? ' is-off' : ''}`}
                      aria-pressed={a.id === anime}
                      disabled={ferme || off}
                      title={off ? 'Avec « Plusieurs d’une catégorie »' : undefined}
                      onClick={() => a.id !== anime && p.onChanger({ anime: a.id })}
                    >
                      {a.nom}
                    </button>
                  )
                })}
                {o.composer && !p.auMagasin ? (
                  <button type="button" className={compoCur ? 'is-on' : ''} aria-pressed={!!compoCur} disabled={ferme} onClick={() => !compoCur && composer()}>
                    Composer…
                  </button>
                ) : null}
              </div>
              {mesAnimations.length ? (
                <>
                  <small>Mes animations</small>
                  <div className="tsg__puces" role="group" aria-label="Mes animations">
                    {mesAnimations.map((a) => (
                      <button key={a.id} type="button" className={a.id === anime ? 'is-on' : ''} aria-pressed={a.id === anime} disabled={ferme} onClick={() => a.id !== anime && p.onChanger({ anime: a.id })}>
                        {a.nom}
                      </button>
                    ))}
                  </div>
                </>
              ) : null}
              {compoCur && o.composer ? (
                <Composer
                  compo={compoCur}
                  choix={o.composer}
                  ferme={ferme}
                  onChanger={(c) => p.onChanger({ anime: codeCompo(c) })}
                  onEnregistrer={p.onEnregistrerAnimation ? async (nom) => p.onChanger({ anime: await p.onEnregistrerAnimation!(nom, compoCur) }) : undefined}
                />
              ) : null}
              <span className="tsg__anime-pied">
                <span className="muted fpub__petit">En vidéo sur la Page Facebook{p.libelleReseaux.includes('Instagram') ? ' ; Instagram garde la photo.' : '.'}</span>
                {reseauCur && !p.auMagasin ? (
                  <>
                    <button type="button" className="tsg__lien" disabled={ferme} onClick={composer}>
                      La modifier
                    </button>
                    {p.onRetirerAnimation ? (
                      <button
                        type="button"
                        className="tsg__lien"
                        disabled={ferme}
                        onClick={async () => {
                          if (!window.confirm(`Retirer « ${reseauCur.nom} » de Mes animations ? Les posts déjà programmés la gardent.`)) return
                          await p.onRetirerAnimation!(reseauCur.id)
                          composer()
                        }}
                      >
                        Retirer
                      </button>
                    ) : null}
                  </>
                ) : null}
              </span>
            </div>
          ) : null}

          {/* Mise en page et Prix (ipvMiseRang) */}
          <div className="tsg__rang tsg__mises">
            <small>Mise en page</small>
            {o.mises.map((x) => (
              <button
                key={x.id}
                type="button"
                className={x.id === (prop.mise || 'vitrine') ? 'is-on' : ''}
                title={x.nom}
                aria-label={`Mise en page ${x.nom}`}
                aria-pressed={x.id === (prop.mise || 'vitrine')}
                disabled={ferme || (x.id === 'selection' && !selection) || (!!anime && x.id !== (prop.mise || 'vitrine'))}
                onClick={() => p.onChanger({ mise: x.id })}
              >
                <Schema id={x.id} />
              </button>
            ))}
            <button
              type="button"
              className={`tsg__prix${prop.sansPrix ? '' : ' is-on'}`}
              role="switch"
              aria-checked={!prop.sansPrix}
              title={prop.sansPrix ? 'Sans prix : ni sur le visuel, ni dans le texte' : 'Le prix sur le visuel et dans le texte'}
              disabled={ferme}
              onClick={() => p.onChanger({ sansPrix: !prop.sansPrix })}
            >
              Prix<span className="t" />
            </button>
          </div>

          {/* La place du texte (La vitrine) */}
          <div className="tsg__rang">
            <small>{vitrine || anime === 'defile' ? 'Le texte' : 'Le texte · sur « La vitrine »'}</small>
            <span className="tsg__seg" role="group" aria-label="Place du texte">
              {POSITIONS.map((x) => (
                <button
                  key={x.id}
                  type="button"
                  className={vitrine && x.id === position ? 'is-on' : ''}
                  aria-pressed={vitrine && x.id === position}
                  disabled={ferme || !vitrine}
                  onClick={() => x.id !== position && p.onChanger({ position: x.id })}
                >
                  {x.nom}
                </button>
              ))}
            </span>
          </div>

          {/* Fond et Promo ▾ (ipvFonds, ipvPromoBouton) */}
          <div className="tsg__rang tsg__fonds">
            <small>Fond</small>
            {o.fonds.map((f) => (
              <button
                key={f.id}
                type="button"
                className={f.id === (prop.fond || 'creme') ? 'is-on' : ''}
                title={f.nom}
                aria-label={`Fond ${f.nom}`}
                aria-pressed={f.id === (prop.fond || 'creme')}
                disabled={ferme}
                onClick={() => p.onChanger({ fond: f.id })}
              >
                <span style={{ background: f.couleur }} />
              </button>
            ))}
            {!prop.produit ? null : !promos.length && !menus.length ? (
              <button type="button" className="tsg__promo" disabled title="Ni promotion ni menu dans TF Buddy pour ce produit en ce moment">
                Sans promo
              </button>
            ) : (
              <button
                type="button"
                className={`tsg__promo${promoCur || menuCur ? ' is-on' : ''}`}
                aria-haspopup="listbox"
                aria-expanded={menu === 'promo'}
                disabled={ferme}
                onClick={() => setMenu(menu === 'promo' ? null : 'promo')}
              >
                {x ? x.court || 'Promo' : m ? m.court || 'Menu' : 'Promo'} ▾
              </button>
            )}
          </div>
          {menu === 'promo' ? (
            <div className="tsg__menu" role="listbox" aria-label="Promotions et menus de TF Buddy">
              <h5>Promotions du réseau · {nomDe(prop.produit)}</h5>
              <button type="button" role="option" className={`o${!promoCur && !menuCur ? ' is-on' : ''}`} aria-selected={!promoCur && !menuCur} onClick={() => choisirPromo(0, null)}>
                Aucune promotion
                <small>{prop.sansPrix ? 'le post montre le produit' : 'le post montre le produit et son prix'}</small>
              </button>
              {promos.map((y) => (
                <button
                  key={y.id}
                  type="button"
                  role="option"
                  className={`o${y.id === promoCur ? ' is-on' : ''}${y.vaut ? '' : ' is-off'}`}
                  aria-selected={y.id === promoCur}
                  disabled={!y.vaut}
                  onClick={() => choisirPromo(y.id, 'promotion')}
                >
                  {y.nom || y.court}
                  <small>{[y.libelle && y.libelle !== y.nom ? y.libelle : '', y.vaut ? y.quand : `pas le ${dLabel(prop.jour)}`].filter(Boolean).join(' · ')}</small>
                </button>
              ))}
              {menus.length ? <h5>Menus TF Buddy</h5> : null}
              {menus.map((y) => (
                <button key={y.id} type="button" role="option" className={`o${y.id === menuCur ? ' is-on' : ''}`} aria-selected={y.id === menuCur} onClick={() => choisirPromo(y.id, 'menu')}>
                  {y.nom}
                  <small>{[prop.sansPrix ? '' : y.court, y.detail].filter(Boolean).join(' · ')}</small>
                </button>
              ))}
              <p>
                Lus dans TF Buddy chez {voirNom?.nom ?? 'ce magasin'}. Ils se créent au réseau, pas ici
                {p.auMagasin ? '.' : ' ; un magasin où la promotion ne vaut pas ne reçoit pas ce post.'}
              </p>
            </div>
          ) : null}

          {/* Les textes du visuel du magasin regardé : ceux de Trooper, à changer (au siège : dans chaque langue) */}
          {vue?.textes && !lignes ? (
            <div className="tsg__ph tsg__textes">
              <div className="h">
                <small>Les textes du visuel{p.auMagasin || !voirNom ? '' : ` · ${voirNom.nom}`}</small>
                {changes.length ? (
                  <button type="button" className="tsg__lien" disabled={ferme} onClick={() => { setBrouillonT({}); poserTextes({}) }}>
                    Reprendre ceux de Trooper
                  </button>
                ) : null}
              </div>
              {champs.map((t) => (
                <label key={t.id} className="tsg__champ">
                  <small>{t.nom}</small>
                  <input
                    value={valeurT(t.id)}
                    maxLength={o.textesMax?.[t.id] ?? 70}
                    className={siens[t.id] != null ? 'is-change' : ''}
                    disabled={ferme}
                    onChange={(e) => setBrouillonT((b) => ({ ...b, [t.id]: e.target.value }))}
                    onBlur={() => envoyerTexte(t.id)}
                    onKeyDown={(e) => {
                      if (e.key === 'Enter') {
                        e.preventDefault()
                        envoyerTexte(t.id)
                      }
                    }}
                  />
                </label>
              ))}
              <div className="n">
                <span className={changes.length && p.auMagasin ? 'libre' : ''}>
                  {changes.length
                    ? `${changes.length > 1 ? 'Changés' : 'Changé'} : ${listeNoms(changes)}${p.auMagasin ? ' ; le post passe « À valider »' : ''}`
                    : p.auMagasin
                      ? 'Les textes de Trooper ; changés, le post passe « À valider »'
                      : 'Les textes de Trooper ; tu peux les changer, magasin par magasin'}
                </span>
                {p.auMagasin || !voirNom ? null : <span>{voirNom.langue.toUpperCase()} pour {voirNom.nom}</span>}
              </div>
            </div>
          ) : null}

          {/* Le cadeau d'une promotion qui offre un autre produit (le dashboard : promo-cadeau-produit) */}
          {cadeau ? (
            <div className="tsg__rang tsg__cadeau">
              <small>Le cadeau{cadeau.nom ? ` · ${cadeau.nom}` : ''}</small>
              <button
                type="button"
                className={`tsg__prix${prop.sansCadeau ? '' : ' is-on'}`}
                role="switch"
                aria-checked={!prop.sansCadeau}
                title={prop.sansCadeau ? 'Le cadeau n’est pas sur le visuel' : 'La photo du cadeau sur le visuel'}
                disabled={ferme}
                onClick={() => p.onChanger({ sansCadeau: !prop.sansCadeau })}
              >
                En photo<span className="t" />
              </button>
              <button
                type="button"
                className={`tsg__prix${prop.sansPastille ? '' : ' is-on'}`}
                role="switch"
                aria-checked={!prop.sansPastille}
                title={prop.sansPastille ? 'Sans la pastille du cadeau' : 'La pastille du cadeau sur le visuel'}
                disabled={ferme}
                onClick={() => p.onChanger({ sansPastille: !prop.sansPastille })}
              >
                Pastille<span className="t" />
              </button>
            </div>
          ) : null}

          {/* La phrase d'une sélection (ipvPhraseRang) */}
          {selection && o.phrases.length ? (
            <div className="tsg__ph">
              <div className="h">
                <small>La phrase</small>
                <button type="button" className="tsg__ph-b" aria-expanded={menu === 'phrases'} disabled={ferme} onClick={() => setMenu(menu === 'phrases' ? null : 'phrases')}>
                  Phrases du réseau ▾
                </button>
              </div>
              {menu === 'phrases' ? (
                <div className="tsg__ph-menu" role="listbox" aria-label="Phrases du réseau">
                  {o.phrases.map((y, i) => {
                    const on = cle(y.texte) === cle(phrase)
                    return (
                      <span key={y.id}>
                        {y.groupe && y.groupe !== o.phrases[i - 1]?.groupe ? <span className="g">{y.groupe}</span> : null}
                        <button
                          type="button"
                          role="option"
                          aria-selected={on}
                          className={`o${on ? ' is-on' : ''}`}
                          onClick={() => {
                            setMenu(null)
                            setBrouillon(null)
                            p.onChanger({ phraseSelection: y.texte, phraseSelectionNl: null })
                          }}
                        >
                          <b>{y.texte}</b>
                        </button>
                      </span>
                    )
                  })}
                </div>
              ) : null}
              <textarea
                rows={2}
                maxLength={max}
                value={phrase}
                disabled={ferme}
                aria-label="La phrase du visuel"
                onChange={(e) => setBrouillon(e.target.value)}
                onBlur={envoyerPhrase}
                onKeyDown={(e) => {
                  if (e.key === 'Enter') {
                    e.preventDefault()
                    envoyerPhrase()
                  }
                }}
              />
              <div className="n">
                <span className={prop.phraseLibre ? 'libre' : ''}>
                  {p.auMagasin
                    ? prop.phraseLibre
                      ? 'Ta phrase : le post passe « À valider »'
                      : 'Une phrase du réseau ; changée, le post passe « À valider »'
                    : prop.phraseLibre
                      ? 'Ta phrase : elle part telle quelle'
                      : 'Une phrase du réseau ; tu peux l’adapter'}
                </span>
                <span>
                  {[...phrase].length} / {max}
                </span>
              </div>
              {p.auMagasin ? null : nlOk.length && prop.phraseLibre ? (
                <>
                  <div className="h p">
                    <small>En néerlandais, pour {listeNoms(nlOk)}</small>
                  </div>
                  <textarea
                    rows={2}
                    maxLength={max}
                    value={brouillonNl ?? prop.phraseSelectionNl ?? ''}
                    disabled={ferme}
                    aria-label="La phrase en néerlandais"
                    onChange={(e) => setBrouillonNl(e.target.value)}
                    onBlur={envoyerNl}
                    onKeyDown={(e) => {
                      if (e.key === 'Enter') {
                        e.preventDefault()
                        envoyerNl()
                      }
                    }}
                  />
                </>
              ) : nlOk.length && prop.phraseNl ? (
                <span className="muted fpub__petit">
                  {listeNoms(nlOk)} {nlOk.length > 1 ? 'la reçoivent' : 'la reçoit'} en néerlandais : « {prop.phraseNl} »
                </span>
              ) : null}
            </div>
          ) : null}

          {/* Les produits : un produit de tout le catalogue, ou plusieurs d'une catégorie */}
          <div className="tsg__ph">
            <div className="h">
              <small>Les produits</small>
              <span className="tsg__seg" role="group" aria-label="Un produit ou plusieurs">
                <button type="button" className={!selection ? 'is-on' : ''} aria-pressed={!selection} disabled={ferme} onClick={() => ouvrirProduits('un')}>
                  Un produit
                </button>
                <button type="button" className={selection ? 'is-on' : ''} aria-pressed={selection} disabled={ferme} onClick={() => ouvrirProduits('plusieurs')}>
                  {selection && cat ? `Plusieurs · ${cat}` : 'Plusieurs d’une catégorie'}
                </button>
              </span>
            </div>
            {prods === null ? (
              <div className="tsg__noms">
                <p className="noms">{[prop.produit, ...(selection ? (prop.autres ?? []) : [])].filter(Boolean).map((id) => nomDe(id)).join(', ')}</p>
                {!selection && prop.produit && p.onIllustrations ? (
                  <button type="button" className="tsg__lien" aria-expanded={illus?.produit === prop.produit} disabled={ferme} onClick={ouvrirIllus}>
                    L’illustration ▾
                  </button>
                ) : null}
              </div>
            ) : !catalogue ? (
              <p className="noms muted">{p.catalogueErreur || (p.auMagasin ? 'Je lis tes produits…' : 'Je lis les produits que tous les magasins choisis vendent…')}</p>
            ) : prods === 'un' ? (
              <div className="tsg__choix">
                <input className="fpub__champ" value={cherche} onChange={(e) => setCherche(e.target.value)} placeholder="Chercher dans tout le catalogue du webshop…" autoFocus />
                <div className="tsg__puces">
                  {trouves.map((y) => (
                    <button key={y.id} type="button" className={y.id === prop.produit ? 'is-on' : ''} onClick={() => prendreUn(y.id)}>
                      {y.nom}
                    </button>
                  ))}
                  {!trouves.length ? (
                    <span className="muted fpub__petit">{p.auMagasin ? 'Aucun de tes produits ne porte ce nom.' : 'Aucun produit vendu par tous les magasins choisis.'}</span>
                  ) : null}
                </div>
                <div className="tsg__choix-pied">
                  <button type="button" className="tsg__lien" onClick={() => setProds(null)}>
                    Annuler
                  </button>
                </div>
              </div>
            ) : (
              <div className="tsg__choix">
                <select className="fpub__champ" value={cat} onChange={(e) => setCategorie(e.target.value)} aria-label="La catégorie">
                  {catalogue.categories.map((y) => (
                    <option key={y}>{y}</option>
                  ))}
                </select>
                <div className="tsg__puces">
                  {deCat.map((y) => {
                    const on = pris.includes(y.id)
                    return (
                      <button
                        key={y.id}
                        type="button"
                        className={on ? 'is-on' : ''}
                        aria-pressed={on}
                        disabled={!y.photo || (!on && pris.length >= aMax)}
                        title={y.photo ? undefined : 'Pas de photo : il ne va pas dans une sélection'}
                        onClick={() => setPris(on ? pris.filter((z) => z !== y.id) : [...pris, y.id])}
                      >
                        {y.nom}
                      </button>
                    )
                  })}
                </div>
                <div className="tsg__choix-pied">
                  <span className="muted fpub__petit">
                    2 à {aMax} produits · {pris.length} choisi{pris.length > 1 ? 's' : ''}
                  </span>
                  <button type="button" className="tsg__lien" onClick={() => setProds(null)}>
                    Annuler
                  </button>
                  <button type="button" className="btn btn--sm btn--primary" disabled={pris.length < 2} onClick={garder}>
                    Garder ces {pris.length} produits
                  </button>
                </div>
              </div>
            )}
            {illus && illus.produit === prop.produit && !selection ? (
              <div className="tsg__illus" role="listbox" aria-label="L’illustration du produit">
                {!illus.l ? (
                  <span className="muted fpub__petit">{illus.erreur || 'Je cherche ses illustrations…'}</span>
                ) : !illus.l.illustrations.length ? (
                  <span className="muted fpub__petit">Aucune illustration pour ce produit : ajoute une photo dans la médiathèque de TF Buddy.</span>
                ) : (
                  illus.l.illustrations.map((y) => (
                    <button
                      key={y.cle}
                      type="button"
                      role="option"
                      aria-selected={y.cle === illusCur}
                      className={y.cle === illusCur ? 'is-on' : ''}
                      title={y.nom}
                      onClick={() => {
                        setIllus(null)
                        if (y.cle !== illusCur) p.onChanger({ illus: y.cle })
                      }}
                    >
                      <img src={y.url} alt="" />
                      <small>{y.nom}</small>
                    </button>
                  ))
                )}
              </div>
            ) : null}
          </div>

          {/* Post ou dark post (au magasin : son budget pub ; un dark post est une publicité Facebook) */}
          {p.auMagasin ? (
            <div className="tsg__ph">
              <div className="h">
                <small>La publication</small>
              </div>
              <span className="tsg__seg tsg__seg--plein" role="group" aria-label="Post ou dark post">
                <button type="button" className={!dark ? 'is-on' : ''} aria-pressed={!dark} disabled={ferme} onClick={() => dark && p.onChanger({ type: 'post', pub: null })}>
                  Post
                </button>
                <button
                  type="button"
                  className={dark ? 'is-on' : ''}
                  aria-pressed={dark}
                  disabled={ferme || !p.pub?.ouvert || !pubOptions.length}
                  title={p.pub && !p.pub.ouvert ? (p.pub.raison ?? '') : 'Une publicité sur Facebook, payée par ton budget pub'}
                  onClick={() => !dark && p.onChanger({ type: 'dark', pub: pubDefaut() })}
                >
                  Dark post
                </button>
              </span>
              {dark ? (
                <select
                  className="fpub__champ"
                  aria-label="Le budget du dark post"
                  value={prop.pub?.n ?? ''}
                  disabled={ferme}
                  onChange={(e) => {
                    const y = pubOptions.find((z) => z.n === Number(e.target.value))
                    if (y) p.onChanger({ pub: { n: y.n, montant: y.montant } })
                  }}
                >
                  {pubOptions.map((y) => (
                    <option key={y.n} value={y.n}>
                      {[y.nom, `${y.montant.toFixed(2).replace('.', ',')} €`, y.jours ? pluriel(y.jours, 'jour') : '', y.portee ?? ''].filter(Boolean).join(' · ')}
                    </option>
                  ))}
                </select>
              ) : null}
            </div>
          ) : null}
        </div>
      ) : null}

      {page && !lignes ? (
        <>
          <span className="tsg__libelle">
            Texte · {p.auMagasin ? '' : `${page.nom} · `}
            {page.langue.toUpperCase()}
          </span>
          <p className="fcm__texte is-entier">{page.texte}</p>
          {p.noteReseau ? <span className="muted fpub__petit">{p.noteReseau}</span> : null}
        </>
      ) : null}
      {vue?.instagram && lignes ? (
        <button type="button" className="tsg__lien tsg__ig-ouvrir" aria-expanded={igOuvert} onClick={() => setIgOuvert(!igOuvert)}>
          Instagram · son propre post {igOuvert ? '▾' : '▸'}
        </button>
      ) : null}
      {vue?.instagram && lignes && igOuvert ? (
        <div className="tsg__magasins" role="group" aria-label="Le post Instagram d’un magasin">
          {prop.magasins.map((y) => (
            <button
              key={y.id}
              type="button"
              className={`tsg__magasin${y.id === c.vu ? ' is-on' : ''}${y.ok ? '' : ' is-ko'}`}
              disabled={!y.ok || ferme}
              title={y.ok ? `Le post Instagram de ${y.nom}` : `${y.nom} : ${y.raison ?? ''}`}
              onClick={() => p.onVoir(y.id)}
            >
              {y.nom} · {y.langue.toUpperCase()}
            </button>
          ))}
          {p.noteReseau ? <span className="muted fpub__petit">{p.noteReseau}</span> : null}
        </div>
      ) : null}
      {vue?.instagram && !p.auMagasin && igOuvert ? (
        <SectionInstagram
          ig={vue.instagram}
          nom={page?.nom ?? ''}
          ferme={ferme}
          brouillon={texteIg}
          onBrouillon={setTexteIg}
          onModele={(modele) => p.onChanger({ ig: { ...(prop.ig ?? {}), modele } })}
          onTexte={(t) => {
            const textes = { ...(prop.ig?.textes ?? {}) }
            if (t === null) delete textes[c.vu]
            else textes[c.vu] = t
            p.onChanger({ ig: { ...(prop.ig ?? {}), textes } })
          }}
        />
      ) : null}
      {p.auMagasin ? (
        prop.magasins.some((y) => !y.ok) ? <span className="fcm__ko">{prop.magasins.find((y) => !y.ok)?.raison}</span> : null
      ) : prop.magasins.some((y) => !y.ok) ? (
        <span className="muted fpub__petit">
          Ne le reçoit pas :{' '}
          {prop.magasins
            .filter((y) => !y.ok)
            .map((y) => `${y.nom} (${y.raison ?? ''})`)
            .join(', ')}
          .
        </span>
      ) : null}
      {c.fait?.erreur ? <span className="fcm__ko">{c.fait.erreur}</span> : null}
      {fait ? (
        <span className="tsg__fait">
          {p.auMagasin
            ? `${c.fait?.statut || 'Programmé'} · ${dark ? 'dark post sur Facebook' : 'sa Page Facebook'}`
            : `Programmé · ${pluriel(c.fait?.magasins.length ?? 0, 'magasin')}`}
          {!p.auMagasin && c.fait?.publications ? ` · ${pluriel(c.fait.publications, 'publication')}` : ''}
        </span>
      ) : (
        <div className="fcm__actions">
          <button type="button" className={`btn btn--sm${p.autreEnCours ? ' is-busy' : ''}`} disabled={p.occupe} onClick={p.onAutre}>
            Une autre idée
          </button>
        </div>
      )}
    </article>
  )
}

/**
 * Le post Instagram du magasin regardé (17/12/2026, maquette docs/maquettes/siege-instagram-modeles) : Facebook garde le
 * visuel et le texte de la carte ; sur Instagram, un modèle fait pour lui (4:5), ses images et son texte, retouchable.
 * Les règles (accroche, hashtags, lien, longueur) informent : un lien ou trop de hashtags bloquent à la programmation.
 */
function SectionInstagram(p: {
  ig: InstagramSiege
  nom: string
  ferme: boolean
  brouillon: string | null
  onBrouillon: (t: string | null) => void
  onModele: (modele: string) => void
  onTexte: (t: string | null) => void
}) {
  const { ig } = p
  if (!ig.ok) {
    return (
      <div className="tsg__ig">
        <span className="tsg__libelle">Instagram</span>
        <span className="muted fpub__petit">{ig.raison}</span>
      </div>
    )
  }
  const texte = p.brouillon ?? ig.texte ?? ''
  const envoyer = () => {
    if (p.brouillon === null) return
    const v = p.brouillon.replace(/\r/g, '').trim()
    p.onBrouillon(null)
    if (v !== (ig.texte ?? '').trim()) p.onTexte(v || null)
  }
  const images = ig.images ?? []
  return (
    <div className="tsg__ig">
      <span className="tsg__libelle">
        Instagram · son propre post{p.nom ? ` · ${p.nom}` : ''}
        {ig.langue ? ` · ${ig.langue.toUpperCase()}` : ''}
      </span>
      <span className="muted fpub__petit">Facebook garde le visuel et le texte ci-dessus. Sur Instagram, un modèle fait pour lui et son texte.</span>
      <div className="tsg__ig-modeles" role="radiogroup" aria-label="Le modèle Instagram">
        {ig.modeles.map((m) => (
          <button
            key={m.id}
            type="button"
            role="radio"
            aria-checked={m.id === ig.modele}
            className={m.id === ig.modele ? 'is-on' : ''}
            disabled={p.ferme}
            title={m.detail}
            onClick={() => m.id !== ig.modele && p.onModele(m.id)}
          >
            <b>{m.nom}</b>
            <small>{m.id === ig.conseil ? 'Conseillé par Trooper' : m.detail}</small>
          </button>
        ))}
      </div>
      {images.length ? (
        <div className={`tsg__ig-images${images.length > 1 ? ' is-plusieurs' : ''}`}>
          {images.map((src, i) => (
            <img key={i} src={src} alt={i === 0 ? (ig.alt ?? '') : ''} />
          ))}
        </div>
      ) : null}
      {images.length > 1 ? <span className="muted fpub__petit">{images.length} images, dans l’ordre du carrousel.</span> : null}
      <div className="tsg__ph">
        <div className="h">
          <small>Le texte Instagram{ig.langue ? ` (${ig.langue.toUpperCase()})` : ''}</small>
          {ig.texteRegles === false ? (
            <button type="button" className="tsg__ph-b" disabled={p.ferme} onClick={() => p.onTexte(null)}>
              Reprendre celui de Trooper
            </button>
          ) : null}
        </div>
        <textarea
          rows={7}
          maxLength={2200}
          value={texte}
          disabled={p.ferme}
          aria-label="Le texte Instagram"
          onChange={(e) => p.onBrouillon(e.target.value)}
          onBlur={envoyer}
        />
        <div className="n">
          <span>{ig.texteRegles === false ? 'Ton texte, pour ce magasin' : 'Le texte de Trooper ; tu peux le retoucher'}</span>
          <span>{[...texte].length} / 2200</span>
        </div>
      </div>
      {ig.regles?.length ? (
        <ul className="tsg__ig-regles">
          {ig.regles.map((r) => (
            <li key={r.cle} className={r.ok ? 'is-ok' : 'is-ko'}>
              {r.texte}
            </li>
          ))}
        </ul>
      ) : null}
      <div className="tsg__ig-infos">
        <div>
          <small>Texte alternatif</small>
          <span>{ig.alt}</span>
        </div>
        <div>
          <small>Lieu</small>
          <span>{ig.lieu}</span>
          <span className="muted">Dans le texte (📍) : l’API d’Instagram ne pose pas le lieu.</span>
        </div>
      </div>
    </div>
  )
}

/**
 * Le post d'une langue, au siège (la maquette posts-en-lignes-fr-nl) : sa vignette (le premier de ses magasins, ou son
 * animation), les magasins qui le reçoivent, son texte, et les textes de son visuel pour toute la langue. L'accroche et le
 * titre sont ceux de Trooper ; le bandeau et le pied, vides, gardent les heures et l'adresse de chaque magasin.
 */
function BlocLangue(p: {
  l: LangueSiege
  siens: TextesVisuel
  champs: { id: keyof TextesVisuel; nom: string }[]
  textesMax?: Partial<Record<keyof TextesVisuel, number>>
  ferme: boolean
  charge: boolean
  onPoser: (t: TextesVisuel) => void
}) {
  const { l, siens } = p
  const trooper = l.textes ?? {}
  const [brouillon, setBrouillon] = useState<TextesVisuel>({})
  const svg = l.anime?.svg ?? null
  const url = useMemo(() => (svg ? URL.createObjectURL(new Blob([svg], { type: 'image/svg+xml' })) : null), [svg])
  useEffect(() => () => { if (url) URL.revokeObjectURL(url) }, [url])
  const propre = (k: keyof TextesVisuel) => k === 'bandeau' || k === 'pied'
  const valeur = (k: keyof TextesVisuel) => brouillon[k] ?? siens[k] ?? (propre(k) ? '' : (trooper[k] ?? ''))
  const envoyer = (k: keyof TextesVisuel) => {
    const b = brouillon[k]
    if (b === undefined) return
    setBrouillon(({ [k]: _, ...r }) => r)
    const v = b.replace(/\s+/g, ' ').trim()
    const nouveau = v === '' || v === (trooper[k] ?? '') ? null : v
    if (nouveau === (siens[k] ?? null)) return
    const { [k]: _old, ...reste } = siens
    p.onPoser(nouveau === null ? reste : { ...reste, [k]: nouveau })
  }
  const change = TEXTES.some((t) => siens[t.id] != null)
  const nom = l.langue.toUpperCase()
  return (
    <div className="tsg__langue">
      <div className={`tsg__visuel${l.image ? '' : ' is-attente'}${p.charge ? ' is-calcul' : ''}`}>
        {url ? (
          <img src={url} alt={`Le post animé en ${nom}`} />
        ) : l.image ? (
          <img src={l.image} alt={`Le visuel en ${nom}`} />
        ) : (
          <span>{p.charge ? 'Le visuel se dessine…' : l.raison || 'Pas de visuel'}</span>
        )}
      </div>
      <div className="tsg__langue-corps">
        <p className="tsg__langue-qui">
          <b>{nom}</b> {l.noms.join(', ')}
        </p>
        <p className="fcm__texte is-entier">{l.texte}</p>
        {l.textes ? (
          <>
            <div className="tsg__langue-champs">
              {p.champs.map((t) => (
                <label key={t.id}>
                  <small>{t.nom}</small>
                  <input
                    value={valeur(t.id)}
                    placeholder={propre(t.id) ? (trooper[t.id] ?? '') : undefined}
                    maxLength={p.textesMax?.[t.id] ?? 70}
                    className={siens[t.id] != null ? 'is-change' : ''}
                    disabled={p.ferme}
                    aria-label={`${t.nom} en ${nom}`}
                    onChange={(e) => setBrouillon((b) => ({ ...b, [t.id]: e.target.value }))}
                    onBlur={() => envoyer(t.id)}
                    onKeyDown={(e) => {
                      if (e.key === 'Enter') {
                        e.preventDefault()
                        envoyer(t.id)
                      }
                    }}
                  />
                </label>
              ))}
            </div>
            <div className="tsg__langue-note">
              <span>{p.champs.some((t) => propre(t.id)) ? 'Bandeau et pied vides : les heures et l’adresse de chaque magasin.' : ''}</span>
              {change ? (
                <button type="button" className="tsg__lien" disabled={p.ferme} onClick={() => { setBrouillon({}); p.onPoser({}) }}>
                  Reprendre ceux de Trooper
                </button>
              ) : null}
            </div>
          </>
        ) : null}
      </div>
    </div>
  )
}

/** Les parties d'une animation et leurs mouvements (19/12/2026, api/social/src/anime.php). */
const PARTIES: { id: 'texte' | 'photo' | 'prix' | 'ambiance'; nom: string }[] = [
  { id: 'texte', nom: 'Le texte' },
  { id: 'photo', nom: 'La photo' },
  { id: 'prix', nom: 'Le prix' },
  { id: 'ambiance', nom: 'Ambiance' },
]

/**
 * Composer son animation : le mouvement de chaque partie, l'ambiance, la durée ; chaque choix redessine l'aperçu. Au siège,
 * la composition s'enregistre sous un nom dans « Mes animations », pour tout le réseau.
 */
function Composer(p: {
  compo: CompoAnimation
  choix: ComposerAnimation
  ferme: boolean
  onChanger: (c: CompoAnimation) => void
  onEnregistrer?: (nom: string) => Promise<void>
}) {
  const { compo } = p
  const [nom, setNom] = useState('')
  const [erreur, setErreur] = useState('')
  const [envoi, setEnvoi] = useState(false)
  const enregistrer = async () => {
    const n = nom.replace(/\s+/g, ' ').trim()
    if (!n || !p.onEnregistrer) return
    setEnvoi(true)
    setErreur('')
    try {
      await p.onEnregistrer(n)
      setNom('')
    } catch (e) {
      setErreur(e instanceof Error ? e.message : String(e))
    } finally {
      setEnvoi(false)
    }
  }
  return (
    <div className="tsg__compose">
      {PARTIES.map((x) => (
        <div key={x.id} className="tsg__compose-rang">
          <small>{x.nom}</small>
          <div className="tsg__puces" role="group" aria-label={x.nom}>
            {p.choix[x.id].map((y) => (
              <button
                key={y.id}
                type="button"
                className={compo[x.id] === y.id ? 'is-on' : ''}
                aria-pressed={compo[x.id] === y.id}
                disabled={p.ferme}
                onClick={() => compo[x.id] !== y.id && p.onChanger({ ...compo, [x.id]: y.id })}
              >
                {y.nom}
              </button>
            ))}
          </div>
        </div>
      ))}
      <div className="tsg__compose-rang">
        <small>Durée</small>
        <div className="tsg__puces" role="group" aria-label="Durée">
          {p.choix.durees.map((d) => (
            <button key={d} type="button" className={compo.duree === d ? 'is-on' : ''} aria-pressed={compo.duree === d} disabled={p.ferme} onClick={() => compo.duree !== d && p.onChanger({ ...compo, duree: d })}>
              {d} s
            </button>
          ))}
        </div>
      </div>
      {p.onEnregistrer ? (
        <div className="tsg__compose-nom">
          <input
            className="fpub__champ"
            value={nom}
            maxLength={40}
            placeholder="Son nom, pour Mes animations"
            aria-label="Le nom de l’animation"
            disabled={p.ferme || envoi}
            onChange={(e) => setNom(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === 'Enter') {
                e.preventDefault()
                void enregistrer()
              }
            }}
          />
          <button type="button" className="btn btn--sm" disabled={p.ferme || envoi || !nom.trim()} onClick={() => void enregistrer()}>
            Enregistrer
          </button>
        </div>
      ) : null}
      {erreur ? <span className="fcm__ko">{erreur}</span> : null}
    </div>
  )
}
