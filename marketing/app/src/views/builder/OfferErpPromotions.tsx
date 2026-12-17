import { useState } from 'react'
import * as api from '../../lib/api/module'
import type { ErpPromotion, LinkedErpPromotion, OfferItem } from '../../lib/api/module'
import { useAsync } from '../../lib/useAsync'
import { mechanicLabel } from '../../components/ErpPromotions'
import Erreur from '../../components/Erreur'

/**
 * « 4 · Promotions de TF Buddy » (16/12/2026, maquette docs/maquettes/campagne-promotions-tfbuddy, migration 066).
 *
 * On RELIE des promotions qui existent dans TF Buddy : rien ne s'y crée ni ne s'y modifie d'ici. Sont proposées les
 * promotions actives qui portent sur un produit de l'offre ; une recherche en relie une autre (« Cougnou 4+1 » porte sur
 * une catégorie). Une promotion finie avant la campagne, ou qui commence après, ne peut pas être reliée : l'écran dit
 * pourquoi. Une promotion qui ne vaut pas dans toutes les boutiques de la campagne se relie, et l'écran le dit.
 * Pas de badge : l'état se dit par la couleur du texte.
 */

/** « Atelier by Berlo - Corbais » → « Corbais ». */
function ville(nom: string): string {
  const m = /-\s*([^-]+)$/.exec(nom)
  return (m ? m[1] : nom).trim()
}

function jour(d: string): string {
  return `${d.slice(8, 10)}/${d.slice(5, 7)}/${d.slice(0, 4)}`
}

function heure(t: string): string {
  return `${Number(t.slice(0, 2))} h${t.slice(3, 5) === '00' ? '' : t.slice(3, 5)}`
}

/** La promotion en mots, sur une ligne : « n° 114 · 1 pour un prix fixe · avec un bon · sans dates ». */
function detail(p: ErpPromotion): string {
  const parts = [`n° ${p.erpId}`, mechanicLabel(p)]
  if (p.family === 'voucher') parts.push('campagne de bons')
  else if (p.activationMode === 'VOUCHER_ONLY') parts.push('avec un bon')
  else if (p.activationMode === 'AUTOMATIC') parts.push('automatique en caisse')
  const s = p.schedule
  if (s.length > 0) {
    const meme = s.every((x) => x.from === s[0].from && x.to === s[0].to)
    const creneau = meme ? ` ${heure(s[0].from)}–${heure(s[0].to)}` : ''
    parts.push(s.length === 7 && meme ? `tous les jours${creneau}` : `${s.length} jour${s.length > 1 ? 's' : ''} par semaine${creneau}`)
  }
  parts.push(
    p.validFrom || p.validTo
      ? `${p.validFrom ? `du ${jour(p.validFrom)}` : ''}${p.validTo ? ` au ${jour(p.validTo)}` : ''}`.trim()
      : 'sans dates',
  )
  return parts.join(' · ')
}

const cle = (p: { family: string; erpId: number }) => `${p.family}-${p.erpId}`

interface Props {
  /** Les produits de l'offre (identifiants `mar_offer_item`). */
  offerItemIds: number[]
  catalog: OfferItem[]
  linked: LinkedErpPromotion[]
  startsOn: string
  endsOn: string
  /** Boutiques de la campagne (identifiants du module) ; vide pour une campagne réseau = tout le réseau. */
  shopIds: number[]
  onChange: (next: LinkedErpPromotion[]) => void
}

export default function OfferErpPromotions({ offerItemIds, catalog, linked, startsOn, endsOn, shopIds, onChange }: Props) {
  const [recherche, setRecherche] = useState('')
  const lecture = useAsync(() => api.listAllErpPromotions(), [])
  const boutiques = useAsync(() => api.listShops(), [])

  const toutes = lecture.data?.promotions ?? []
  const parCle = new Map(toutes.map((p) => [cle(p), p]))
  const reliees = new Set(linked.map(cle))

  // Les produits ERP de l'offre : `sku_ref` = « erp-<id> » dans le catalogue repris.
  const ids = new Set(offerItemIds)
  const erpOffre = new Set(
    catalog
      .filter((x) => ids.has(x.id) && /^erp-\d+$/.test(x.sku_ref ?? ''))
      .map((x) => Number((x.sku_ref as string).slice(4))),
  )

  // Les boutiques ERP de la campagne, par leur code « erp-N ».
  const shops = boutiques.data ?? []
  const choisies = shopIds.length > 0 ? shops.filter((s) => shopIds.includes(s.id)) : shops
  const campagne = choisies
    .map((s) => ({ erp: /^erp-(\d+)$/.exec(s.code)?.[1], nom: ville(s.name) }))
    .filter((s): s is { erp: string; nom: string } => s.erp !== undefined)

  const horsPeriode = (p: ErpPromotion): string | null => {
    if (startsOn && p.validTo && p.validTo < startsOn) return `Finit le ${jour(p.validTo)}, avant la campagne (${jour(startsOn)}) : elle ne peut pas être reliée.`
    if (endsOn && p.validFrom && p.validFrom > endsOn) return `Commence le ${jour(p.validFrom)}, après la campagne : elle ne peut pas être reliée.`
    return null
  }

  // Proposées : les actives qui portent sur un produit de l'offre, puis celles déjà reliées (même sans produit commun).
  const proposees = toutes.filter((p) => p.status === 'ACTIVE' && p.products.some((x) => erpOffre.has(x.erpProductId)))
  const montrees = [
    ...proposees,
    ...linked.filter((l) => !proposees.some((p) => cle(p) === cle(l))).map((l) => parCle.get(cle(l)) ?? l),
  ]

  const q = recherche.trim().toLowerCase()
  const trouvees =
    q.length < 2
      ? []
      : toutes
          .filter((p) => p.status === 'ACTIVE' && !montrees.some((m) => cle(m) === cle(p)))
          .filter((p) => p.name.toLowerCase().includes(q) || String(p.erpId) === q)
          .slice(0, 8)

  const relier = (p: ErpPromotion | LinkedErpPromotion) => {
    if (reliees.has(cle(p))) onChange(linked.filter((l) => cle(l) !== cle(p)))
    else onChange([...linked, { family: p.family, erpId: p.erpId, name: p.name }])
  }

  const ligne = (p: ErpPromotion | LinkedErpPromotion) => {
    const lu = 'status' in p ? p : null
    const on = reliees.has(cle(p))
    const raison = lu !== null ? horsPeriode(lu) : null
    // Une promotion hors période déjà reliée se délie encore ; elle ne se relie plus.
    const bloquee = raison !== null && !on
    const ou = lu === null ? null : lu.shopScope === 'all' || lu.family === 'voucher' ? 'tout le réseau' : lu.shops.map((s) => ville(s.name ?? `boutique ${s.erpShopId}`)).join(', ')
    const manque = lu === null || lu.shopScope === 'all' || lu.family === 'voucher' ? [] : campagne.filter((c) => !lu.shops.some((s) => String(s.erpShopId) === c.erp)).map((c) => c.nom)

    return (
      <button
        key={cle(p)}
        type="button"
        className={`product-row erp-link${bloquee ? ' is-blocked' : ''}`}
        aria-pressed={on}
        disabled={bloquee}
        onClick={() => relier(p)}
      >
        <span className={`product-row__box${on ? ' is-on' : ''}`} />
        <span className="erp-link__text">
          <span>« {p.name} »</span>
          <span className="muted erp-link__detail">
            {lu !== null ? detail(lu) : ('summary' in p && p.summary) || `n° ${p.erpId}`}
          </span>
          {raison !== null ? (
            <span className="erp-link__warn">{raison}</span>
          ) : lu === null ? (
            <span className="erp-link__warn">{lecture.loading ? 'Lecture dans TF Buddy…' : 'Introuvable dans TF Buddy aujourd’hui (retirée, ou TF Buddy muet).'}</span>
          ) : (
            <span className="erp-link__detail">
              <span className="muted">{ou}</span>
              {manque.length > 0 ? <span className="erp-link__warn"> — pas à {manque.join(', ')}</span> : null}
            </span>
          )}
        </span>
      </button>
    )
  }

  const refusees = Object.entries(lecture.data?.sources ?? {}).filter(([, s]) => s && !s.ok)

  return (
    <section className="offer-col">
      <h3 className="section-label">
        4 · Promotions de TF Buddy
        {linked.length > 0 ? <span className="muted"> ({linked.length} reliée{linked.length > 1 ? 's' : ''})</span> : null}
      </h3>
      <p className="muted erp-link__intro">
        Celles qui portent sur les produits de l’offre, lues dans TF Buddy. Reliées, elles suivent la campagne : le suivi
        les montre, Trooper et le community manager des magasins les citent.
      </p>
      {lecture.error ? <Erreur>Promotions de TF Buddy illisibles : {lecture.error}</Erreur> : null}
      {lecture.data !== null && !lecture.data.configured ? (
        <p className="muted">TF Buddy ne répond pas sur ce serveur : les promotions déjà reliées restent, sans être relues.</p>
      ) : null}
      {lecture.loading ? <p className="muted">Lecture des promotions dans TF Buddy…</p> : null}
      {!lecture.loading && montrees.length === 0 ? (
        <p className="muted">
          {erpOffre.size === 0
            ? 'Choisissez des produits : les promotions qui portent sur eux s’affichent ici.'
            : 'Aucune promotion active de TF Buddy ne porte sur les produits de l’offre.'}
        </p>
      ) : null}
      {montrees.length > 0 ? <div className="product-rows">{montrees.map(ligne)}</div> : null}
      <input
        type="search"
        className="prospects__search erp-link__search"
        value={recherche}
        placeholder="Relier une autre promotion…"
        aria-label="Chercher une promotion de TF Buddy par son nom ou son numéro"
        onChange={(event) => setRecherche(event.target.value)}
      />
      {trouvees.length > 0 ? <div className="product-rows">{trouvees.map(ligne)}</div> : null}
      {q.length >= 2 && trouvees.length === 0 && !lecture.loading ? (
        <p className="muted">Aucune autre promotion active ne répond à « {recherche.trim()} ».</p>
      ) : null}
      {lecture.data !== null ? (
        <p className="muted erp-link__count">
          {toutes.length} promotion{toutes.length > 1 ? 's' : ''} lue{toutes.length > 1 ? 's' : ''} dans TF Buddy. Elles se
          créent et se modifient dans TF Buddy.
          {refusees.length > 0 ? ` Illisibles : ${refusees.map(([f]) => f).join(', ')}.` : ''}
        </p>
      ) : null}
    </section>
  )
}
