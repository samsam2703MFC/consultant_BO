import { useState } from 'react'
import { addDays, media } from '../../lib/franchise/store'
import type { EtatFranchise, Modele } from '../../lib/franchise/store'
import { detoureeCle, estFixe, photoModeDe, produitDe } from './saisie'
import type { Saisie } from './saisie'
import Heure24 from '../../components/Heure24'

/**
 * « Modifier » une proposition du community manager, dans sa carte (04/12/2026) : ce que son modèle laisse choisir
 * (produit, offre, dates de la promotion, heure, phrase, photo), dans les bornes des règles du réseau. Le modèle ne
 * change pas ici : pour tout reprendre, le pas-à-pas reste à un clic.
 */

const norm = (x: string) =>
  x
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()

export interface EditionCmProps {
  etat: EtatFranchise
  t: Modele
  s: Saisie
  ws: Record<string, string>
  onChange: (patch: Partial<Saisie>) => void
}

export default function EditionCm({ etat, t, s, ws, onChange }: EditionCmProps) {
  const [q, setQ] = useState('')
  const r = etat.rules
  const p = t.promo || {}
  const kind = p.kind || 'aucune'
  const dMax = Math.min(Number(p.max) || 0, Number(r.remiseMax) || 0)
  const prod = produitDe(etat, s)
  const mode = photoModeDe(t, s, prod, ws)
  const wsSrc = prod?.photo || ''
  const sansDetourage = !!wsSrc && ws[detoureeCle(wsSrc)] === ''
  const trouves =
    t.product === 'choix' && q.trim()
      ? etat.catalogue.filter((c) => norm(`${c.name} ${c.gamme || ''}`).includes(norm(q.trim()))).slice(0, 8)
      : []
  const puce = (on: boolean, label: string, pick: () => void, dis = false, tip = '') => (
    <button key={label} type="button" className={`fpub__puce${on ? ' is-on' : ''}`} disabled={dis} title={tip || undefined} onClick={pick}>
      {label}
    </button>
  )

  return (
    <div className="fcm__edit">
      {t.product === 'choix' ? (
        <div className="fcm__champ">
          <span className="fcm__libelle">Produit</span>
          <span className="fpub__fort">
            {prod ? prod.name : 'Aucun produit'}
            {prod?.price ? <span className="muted"> · {prod.price} €</span> : null}
          </span>
          <input type="search" className="fpub__champ" value={q} placeholder="Chercher un autre produit…" onChange={(e) => setQ(e.target.value)} />
          {trouves.length ? (
            <div className="fcm__trouves">
              {trouves.map((c) => (
                <button
                  key={c.id}
                  type="button"
                  className={`fcm__trouve${c.id === s.product ? ' is-on' : ''}`}
                  onClick={() => {
                    onChange({ product: c.id, apiOffre: null })
                    setQ('')
                  }}
                >
                  <img src={c.photo || media(c.img)} alt="" loading="lazy" />
                  <span>{c.name}</span>
                  <span className="muted">{c.price ? `${c.price} €` : ''}</span>
                </button>
              ))}
            </div>
          ) : q.trim() ? (
            <span className="muted fpub__petit">Aucun produit de ton catalogue ne correspond.</span>
          ) : null}
        </div>
      ) : null}

      {kind === 'remise' && dMax > 0 ? (
        <div className="fcm__champ">
          <span className="fcm__libelle">Remise</span>
          <div className="fpub__remise">
            <span className="fpub__remise-val">-{s.discount} %</span>
            <input type="range" min={p.min || 1} max={dMax} step={1} value={s.discount} onChange={(e) => onChange({ discount: Number(e.target.value) })} />
          </div>
        </div>
      ) : null}
      {kind === 'offre' ? (
        <div className="fcm__champ">
          <span className="fcm__libelle">Offre</span>
          <div className="fpub__puces">{(p.offres || []).map((o) => puce(s.offer === o, o, () => onChange({ offer: o })))}</div>
        </div>
      ) : null}
      {kind === 'prix' ? (
        <div className="fcm__champ">
          <span className="fcm__libelle">Prix promotionnel</span>
          <span className="fpub__inline">
            <input
              type="text"
              inputMode="decimal"
              className="fpub__champ fpub__champ--court"
              value={s.promoPrice}
              placeholder="0,00"
              onChange={(e) => onChange({ promoPrice: e.target.value.replace(/[^\d,.]/g, '') })}
            />{' '}
            € <span className="muted">au lieu de {prod?.price ? `${prod.price} €` : '—'}</span>
          </span>
        </div>
      ) : null}
      {t.period ? (
        <div className="fcm__champ">
          <span className="fcm__libelle" title={`Au plus ${r.promoDureeMax} jours`}>
            Promotion
          </span>
          <span className="fpub__inline">
            du <input type="date" className="fpub__champ" value={s.from} onChange={(e) => onChange({ from: e.target.value })} /> au{' '}
            <input type="date" className="fpub__champ" value={s.to} min={s.from} max={s.from ? addDays(s.from, r.promoDureeMax - 1) : ''} onChange={(e) => onChange({ to: e.target.value })} />
          </span>
        </div>
      ) : null}

      <div className="fcm__champ">
        <span className="fcm__libelle" title={`Entre ${r.heureMin} et ${r.heureMax}`}>
          Heure
        </span>
        <Heure24 className="fpub__champ fcm__heure" value={s.time} min={r.heureMin} max={r.heureMax} aria-label="Heure de publication" onChange={(v) => onChange({ time: v })} />
      </div>

      {Number(t.free) > 0 ? (
        <div className="fcm__champ">
          <span className="fcm__libelle" title="Sans lien, sans @ ni # : le réseau gère les liens et les comptes.">
            Phrase
          </span>
          <input type="text" className="fpub__champ" value={s.free} maxLength={Number(t.free)} onChange={(e) => onChange({ free: e.target.value.slice(0, Number(t.free)) })} />
          <span className="muted fpub__petit">
            {s.free.length} / {t.free}
          </span>
        </div>
      ) : null}

      {!estFixe(t) && t.photo !== 'upload' && prod ? (
        <div className="fcm__champ">
          <span className="fcm__libelle">Photo</span>
          <div className="fpub__puces">
            {puce(mode === 'detouree', 'Détourée', () => onChange({ pmode: null }), !wsSrc || sansDetourage, !wsSrc ? 'Pas de photo de ce produit sur le webshop' : sansDetourage ? 'Détourage indisponible pour l’instant' : '')}
            {puce(mode === 'webshop', 'Avec son fond', () => onChange({ pmode: 'webshop' }), !wsSrc, wsSrc ? '' : 'Pas de photo de ce produit sur le webshop')}
            {puce(mode === 'illus', 'Illustration', () => onChange({ pmode: 'illus' }))}
          </div>
        </div>
      ) : null}
    </div>
  )
}
