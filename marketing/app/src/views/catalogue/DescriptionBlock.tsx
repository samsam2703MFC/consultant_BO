import { useState } from 'react'
import { CATALOGUE_DESC_COLORS, CATALOGUE_DESC_FONTS, CATALOGUE_DESC_LINES, CATALOGUE_DESC_SIZES, isDocOffer } from '../../lib/api/module'
import type { CatalogueDescSettings, CatalogueDocPage, CataloguePageRow } from '../../lib/api/module'
import { Seg } from './CatalogueWizard'

/**
 * « Description sous les photos » (v1.30, maquette D6) : le réglage d'une catégorie à l'étape de mise en page — Oui / Non,
 * toute la catégorie ou une seule de ses pages, lignes au plus (sous les vignettes et sous les grandes cases), taille,
 * couleur et police, en listes fermées de la charte. « Auto » = la valeur de la mise en page (le serveur la résout :
 * 2 lignes en grille, 1 sous le nom en liste, 5 sous la vedette…). Rien n'est saisi ici : les textes viennent de
 * TFBuddy (la fiche produit : `information_1` en FR, `information_2` en NL ; sinon les ingrédients du webshop).
 */

const sizeLabel = (mm: number): string => mm.toLocaleString('fr-BE', { minimumFractionDigits: 1 })
const linesLabel = (n: number): string => (n === 0 ? 'Tout' : String(n))

/** Les mises en page qui ont une grande case (la description longue) : sa ligne à elle. */
const HAS_BIG = new Set(['vedette', 'une_image', 'deux_images', 'pleine'])
const ONLY_BIG = new Set(['une_image', 'deux_images', 'pleine'])

export function DescriptionBlock({
  pages,
  idx,
  docPages,
  busy,
  onChange,
}: {
  /** Les pages intérieures du catalogue. */
  pages: CataloguePageRow[]
  /** Les pages de la catégorie (indices dans `pages`). */
  idx: number[]
  /** Les pages du document composé (index + 2 = page intérieure). */
  docPages: CatalogueDocPage[]
  busy: boolean
  onChange: (pages: CataloguePageRow[]) => void
}) {
  const differ = idx.some((i) => JSON.stringify(pages[i].desc ?? {}) !== JSON.stringify(pages[idx[0]]?.desc ?? {}))
  const [scope, setScope] = useState<'all' | 'page'>(differ ? 'page' : 'all')
  const [target, setTarget] = useState<number>(idx[0] ?? 0)
  const here = scope === 'page' && idx.includes(target) ? target : (idx[0] ?? -1)
  if (here < 0) return null
  const current: CatalogueDescSettings = pages[here].desc ?? {}
  const on = current.on !== false
  const layouts = new Set((scope === 'all' ? idx : [here]).map((i) => pages[i].layout))
  const big = [...layouts].some((l) => HAS_BIG.has(l))
  const small = [...layouts].some((l) => !ONLY_BIG.has(l))
  const resolved = docPages[here + 2]
  const shown = resolved && (resolved.kind === 'products' || resolved.kind === 'presentation') ? resolved.desc ?? null : null

  /** Pose un champ (null = celui de la mise en page) sur la catégorie ou sur la page choisie. */
  function set(patch: Partial<Record<keyof CatalogueDescSettings, unknown>>) {
    const targets = scope === 'all' ? idx : [here]
    const next = pages.map((page, i) => {
      if (!targets.includes(i)) return page
      const desc: Record<string, unknown> = { ...(scope === 'all' ? current : page.desc ?? {}), ...patch }
      for (const key of Object.keys(desc)) if (desc[key] === null || desc[key] === undefined || (key === 'on' && desc[key] === true)) delete desc[key]
      const out = { ...page }
      if (Object.keys(desc).length) out.desc = desc as CatalogueDescSettings
      else delete out.desc
      return out
    })
    onChange(next)
  }

  // Ce qui manque, produit par produit, sur les pages réglées (D6 : « rien n'est imprimé »).
  const products = (scope === 'all' ? idx : [here]).flatMap((i) => {
    const page = docPages[i + 2]
    return page && (page.kind === 'products' || page.kind === 'presentation') ? page.products.filter((item) => !isDocOffer(item)) : []
  })
  const missing = products.filter((p) => !isDocOffer(p) && !p.description).length

  return (
    <div className={`wz-opt wz-desc${on ? ' is-on' : ''}`}>
      <div className="wz-opt__t">
        <span>
          <i className="wz-dot" style={{ background: '#B0792A' }} />
          Description sous les photos
        </span>
        <span className="wz-grow" />
        <Seg label="Description sous les photos" value={on} options={[[false, 'Non'], [true, 'Oui']]} disabled={busy} onChange={(v) => set({ on: v })} />
      </div>
      <div className="wz-desc__row">
        <span className="wz-desc__lab">S’applique à</span>
        <Seg label="Portée" value={scope} options={[['all', 'Toute la catégorie'], ['page', idx.length > 1 ? 'Une page' : 'Cette page seulement']]} disabled={busy} onChange={(v) => setScope(v)} />
        {scope === 'page' && idx.length > 1 ? (
          <select className="wz-select wz-desc__page" value={here} disabled={busy} onChange={(e) => setTarget(Number(e.target.value))} aria-label="La page réglée">
            {idx.map((i) => (
              <option key={i} value={i}>
                page {i + 3}
              </option>
            ))}
          </select>
        ) : null}
      </div>
      {on ? (
        <>
          {small ? (
            <div className="wz-desc__row">
              <span className="wz-desc__lab">Lignes au plus</span>
              <Seg label="Lignes au plus" value={current.lines ?? null} options={[[null as unknown as 0, 'Auto'], ...CATALOGUE_DESC_LINES.map((n) => [n, linesLabel(n)] as [typeof n, string])]} disabled={busy} onChange={(v) => set({ lines: v })} />
              <span className="wz-note">{shown && current.lines === undefined ? `auto : ${linesLabel(shown.lines)}` : ''}</span>
            </div>
          ) : null}
          {big ? (
            <div className="wz-desc__row">
              <span className="wz-desc__lab">{layouts.has('vedette') ? 'Sous la vedette' : 'Sous le produit en grand'}</span>
              <Seg label="Lignes sous la grande case" value={current.linesBig ?? null} options={[[null as unknown as 0, 'Auto'], ...CATALOGUE_DESC_LINES.map((n) => [n, linesLabel(n)] as [typeof n, string])]} disabled={busy} onChange={(v) => set({ linesBig: v })} />
              <span className="wz-note">{shown && current.linesBig === undefined ? `auto : ${linesLabel(shown.linesBig)}` : ''}</span>
            </div>
          ) : null}
          <div className="wz-desc__row">
            <span className="wz-desc__lab">Taille</span>
            <Seg label="Taille (mm)" value={current.size ?? null} options={[[null as unknown as number, 'Auto'], ...CATALOGUE_DESC_SIZES.map((n) => [n, sizeLabel(n)] as [number, string])]} disabled={busy} onChange={(v) => set({ size: v })} />
            <span className="wz-note">mm{shown && current.size === undefined ? ` · auto : ${sizeLabel(shown.size)}` : ''}</span>
          </div>
          <div className="wz-desc__row">
            <span className="wz-desc__lab">Couleur</span>
            <span className="wz-desc__swatches" role="group" aria-label="Couleur">
              {CATALOGUE_DESC_COLORS.map((c) => (
                <button
                  key={c.id}
                  type="button"
                  className={`wz-desc__sw${(current.color ?? 'gris') === c.id ? ' is-on' : ''}`}
                  style={{ background: c.hex }}
                  title={c.label}
                  aria-label={c.label}
                  aria-pressed={(current.color ?? 'gris') === c.id}
                  disabled={busy}
                  onClick={() => set({ color: c.id === 'gris' ? null : c.id })}
                />
              ))}
            </span>
            <span className="wz-note">{CATALOGUE_DESC_COLORS.find((c) => c.id === (current.color ?? 'gris'))?.label}</span>
          </div>
          <div className="wz-desc__row">
            <span className="wz-desc__lab">Police</span>
            <Seg label="Police" value={current.font ?? 'light'} options={CATALOGUE_DESC_FONTS.map((f) => [f.id, f.label] as [typeof f.id, string])} disabled={busy} onChange={(v) => set({ font: v === 'light' ? null : v })} />
          </div>
        </>
      ) : null}
      <small className="wz-desc__src">
        Les textes viennent de TFBuddy : la description de la fiche produit (information_1 en FR, information_2 en NL), sinon les ingrédients du webshop — ils se corrigent sur la fiche du produit.
        {missing ? ` ${missing} produit${missing > 1 ? 's' : ''} sans description ici : rien ne s’imprime sous sa photo, la place est gardée.` : ''}
      </small>
    </div>
  )
}
