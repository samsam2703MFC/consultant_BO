import { useState } from 'react'
import { dLabel } from '../../lib/social/format'
import type { OptionsSiege, PageSiege, PostProgramme, ProduitsSiege, PropositionSiege } from '../../lib/social/api-trooper-siege'

/**
 * La carte d'un post du siège (17/12/2026, maquette docs/maquettes/editeur-unique ; Sam : « les deux éditeurs doivent
 * être identiques et doivent être développés de la même manière ») : la carte d'un post prêt du dashboard du magasin
 * (Assistant IA › Community manager, panel/public/dashboard/dashboard.js : ipvMiseRang, ipvFonds, ipvPromoBouton,
 * ipvPhraseRang), dessinée par le même moteur. Le siège n'y ajoute que la ligne des magasins (chacun dans sa langue ; le
 * magasin choisi montre son visuel et son texte). Chaque changement redessine le post (api/social/src/assistantsiege.php).
 */

export interface VueCarte {
  image: string | null
  pages: PageSiege[]
  options: OptionsSiege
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

  return (
    <article className={`card fcm__carte tsg__carte${fait ? ' is-fait' : ''}`}>
      <div className="fcm__carte-tete">
        <div>
          <span className="fpub__fort">{dLabel(prop.jour)}</span>
          <span className="muted fpub__petit">
            <input
              className="tsg__heure"
              type="time"
              min="06:00"
              max="22:00"
              value={prop.heure}
              disabled={ferme}
              aria-label="Heure du post"
              onChange={(e) => p.onHeure(e.target.value)}
            />{' '}
            · {p.libelleReseaux}
          </span>
        </div>
        {fait ? null : (
          <button type="button" className="fcm__retirer" title="Retirer ce post" aria-label="Retirer ce post" disabled={p.occupe} onClick={p.onRetirer}>
            ×
          </button>
        )}
      </div>

      <div className="tsg__magasins" role="group" aria-label="Voir le post d’un magasin">
        {prop.magasins.map((x) => (
          <button
            key={x.id}
            type="button"
            className={`tsg__magasin${x.id === c.vu ? ' is-on' : ''}${x.ok ? '' : ' is-ko'}`}
            disabled={!x.ok || ferme}
            title={x.ok ? `Voir le post de ${x.nom}` : `${x.nom} : ${x.raison ?? ''}`}
            onClick={() => p.onVoir(x.id)}
          >
            {x.nom} · {x.langue.toUpperCase()}
          </button>
        ))}
      </div>

      <div className={`tsg__visuel${vue?.image ? '' : ' is-attente'}${c.charge ? ' is-calcul' : ''}`}>
        {vue?.image ? <img src={vue.image} alt={`Le visuel de ${voirNom?.nom ?? ''}`} /> : <span>{c.charge || !vue ? 'Le visuel se dessine…' : 'Aucun des magasins choisis ne peut publier ce post.'}</span>}
      </div>
      {c.erreurDessin ? <span className="fcm__ko">{c.erreurDessin}</span> : null}

      {o && !fait ? (
        <>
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
                disabled={ferme || (x.id === 'selection' && !selection)}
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
              <p>Lus dans TF Buddy chez {voirNom?.nom ?? 'ce magasin'}. Ils se créent au réseau, pas ici ; un magasin où la promotion ne vaut pas ne reçoit pas ce post.</p>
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
                <span className={prop.phraseLibre ? 'libre' : ''}>{prop.phraseLibre ? 'Ta phrase : elle part telle quelle' : 'Une phrase du réseau ; tu peux l’adapter'}</span>
                <span>
                  {[...phrase].length} / {max}
                </span>
              </div>
              {nlOk.length && prop.phraseLibre ? (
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
              <p className="noms">{[prop.produit, ...(selection ? (prop.autres ?? []) : [])].filter(Boolean).map((id) => nomDe(id)).join(', ')}</p>
            ) : !catalogue ? (
              <p className="noms muted">{p.catalogueErreur || 'Je lis les produits que tous les magasins choisis vendent…'}</p>
            ) : prods === 'un' ? (
              <div className="tsg__choix">
                <input className="fpub__champ" value={cherche} onChange={(e) => setCherche(e.target.value)} placeholder="Chercher dans tout le catalogue du webshop…" autoFocus />
                <div className="tsg__puces">
                  {trouves.map((y) => (
                    <button key={y.id} type="button" className={y.id === prop.produit ? 'is-on' : ''} onClick={() => prendreUn(y.id)}>
                      {y.nom}
                    </button>
                  ))}
                  {!trouves.length ? <span className="muted fpub__petit">Aucun produit vendu par tous les magasins choisis.</span> : null}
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
          </div>
        </>
      ) : null}

      {page ? (
        <>
          <span className="tsg__libelle">
            Texte · {page.nom} · {page.langue.toUpperCase()}
          </span>
          <p className="fcm__texte is-entier">{page.texte}</p>
          {p.noteReseau ? <span className="muted fpub__petit">{p.noteReseau}</span> : null}
        </>
      ) : null}
      {prop.magasins.some((y) => !y.ok) ? (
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
          Programmé · {pluriel(c.fait?.magasins.length ?? 0, 'magasin')}
          {c.fait?.publications ? ` · ${pluriel(c.fait.publications, 'publication')}` : ''}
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
