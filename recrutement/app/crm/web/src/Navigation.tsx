/**
 * La navigation du CRM : le rail commun des portails (17/12/2026, Sam : « il faut que la structure et le rail soient les
 * mêmes : logo, nom du module, liste… » — consultant_BO : spec docs/superpowers/specs/2026-12-17-rail-unifie-portails-design.md,
 * maquette docs/maquettes/rail-unifie/apres.html) et, sur TÉLÉPHONE (≤ 760 px), la barre d'onglets du bas.
 *
 * Le rail est Rail.tsx, COPIE IDENTIQUE de celui du Marketing (avec rail.css, chargée par main.tsx ; vérifiées par
 * shared/bin/tests_portails.php) : logo, liste des portails, recherche (Ctrl K), l'action « Nouveau candidat », les
 * groupes de railCrm.ts, le compte et « Se déconnecter ». Sous 1024 px il devient un tiroir (bouton Menu, voile). Les
 * favoris ronds, les actions rapides, « Rafraîchir » (barre de commande, Ctrl K), le repli des groupes et la pastille
 * d'initiales ont quitté le rail.
 *
 * Téléphone (client, oct. 2026 : « retravailler toutes les vues mobiles ») : les écrans les plus utilisés dans une barre
 * d'onglets EN BAS (`.crm-tabbar`), le reste et le compte dans « Plus » (`.crm-plus`), rangés sous les titres du rail.
 */
import { useEffect, useState } from 'react'
import { Ico, Rail, type RailDef, type RailItem } from './Rail'
import { ONGLETS_AGENCES } from './railCrm'

/** Les entrées teintées de la barre d'onglets du téléphone (« Nouveaux » doré, « Questionnaires » vert). */
const TEINTE: Record<string, string> = { nouveaux: ' crm-ong-or', questionnaires: ' crm-ong-vert' }

const nombre = (n?: number) => (n && n > 0 ? (n > 99 ? '99+' : String(n)) : '')

export function NavLaterale({ def, actif, onNavigate, onQuitter, onglets = ['parcours', 'nouveaux', 'leads', 'messagerie'] }: {
  /** Le rail du Recrutement (railCrm.ts, plus le sélecteur, la recherche, l'action et le compte). */
  def: RailDef
  /** L'écran affiché (ecranDe, railCrm.ts) : il allume son entrée. */
  actif: string
  onNavigate: (id: string) => void
  onQuitter: () => void
  /** Téléphone : les entrées de la barre du bas (ids), le reste va dans « Plus ». */
  onglets?: string[]
}) {
  const [plus, setPlus] = useState(false)
  const allume = (it: RailItem) => it.id === actif || (Array.isArray(it.ecrans) && it.ecrans.includes(actif))
  const tous = def.groupes.flatMap((g) => g.items)
  const enBas = onglets.map((k) => tous.find((e) => e.id === k)).filter((e): e is RailItem => !!e)
  const autres = tous.filter((e) => !onglets.includes(e.id))
  const plusActif = autres.find(allume)
  const plusN = autres.reduce((n, e) => n + (Number(e.n) > 0 ? Number(e.n) : 0), 0)
  const aller = (id: string) => { setPlus(false); onNavigate(id) }
  useEffect(() => {
    if (!plus) return
    const f = (e: KeyboardEvent) => { if (e.key === 'Escape') { e.stopPropagation(); setPlus(false) } }
    window.addEventListener('keydown', f, true)
    return () => window.removeEventListener('keydown', f, true)
  }, [plus])
  const icone = (it: RailItem, n?: number) => (
    <span className="crm-ong-ic"><Ico nom={it.ico} />{nombre(n) && <span className="crm-ong-badge">{nombre(n)}</span>}</span>
  )
  return (
    <>
      <Rail def={def} actif={actif} onNavigate={onNavigate} onQuitter={onQuitter} />
      {/* Téléphone : la barre d'onglets du bas (masquée au-delà de 760 px). */}
      <nav className="crm-tabbar" aria-label="Écrans">
        {enBas.map((e) => {
          const on = allume(e) && !plus
          return (
            <button key={e.id} type="button" onClick={() => aller(e.id)} aria-current={on ? 'page' : undefined}
              className={'crm-ong' + (TEINTE[e.id] ?? '') + (on ? ' crm-ong-on' : '')}>
              {icone(e, e.n)}
              <span className="crm-ong-lbl">{e.label}</span>
            </button>
          )
        })}
        <button type="button" onClick={() => setPlus((v) => !v)} aria-expanded={plus}
          className={'crm-ong' + (plusActif || plus ? ' crm-ong-on' : '')}>
          <span className="crm-ong-ic">
            <svg className="ico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="5" cy="12" r="1.6" /><circle cx="12" cy="12" r="1.6" /><circle cx="19" cy="12" r="1.6" /></svg>
            {nombre(plusN) && <span className="crm-ong-badge">{nombre(plusN)}</span>}
          </span>
          <span className="crm-ong-lbl">{plusActif && !plus ? plusActif.label : 'Plus'}</span>
        </button>
      </nav>
      {plus && (
        <div className="crm-plus" onClick={() => setPlus(false)}>
          <div className="crm-plus-feuille" onClick={(ev) => ev.stopPropagation()} role="dialog" aria-label="Tous les écrans">
            {def.groupes.map((g) => {
              const l = g.items.filter((e) => !onglets.includes(e.id))
              if (!l.length) return null
              return (
                <div key={g.titre}>
                  <div className="crm-plus-titre">{g.titre}</div>
                  <div className="crm-plus-grille">
                    {l.map((e) => (
                      <button key={e.id} type="button" onClick={() => aller(e.id)} className={'crm-plus-it' + (allume(e) ? ' crm-plus-on' : '')}>
                        {icone(e, e.n)}
                        <span>{e.label}</span>
                      </button>
                    ))}
                  </div>
                </div>
              )
            })}
            <div className="crm-plus-pied">
              <span style={{ flex: 1, minWidth: 0 }}>
                <span style={{ display: 'block', fontSize: 13, fontWeight: 400, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{def.compte?.nom ?? ''}</span>
                {def.compte?.role && <span style={{ display: 'block', fontSize: 11.5, color: '#7A736A', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{def.compte.role}</span>}
              </span>
              <button type="button" onClick={() => { setPlus(false); onQuitter() }} className="crm-plus-sortir">Se déconnecter</button>
            </div>
          </div>
        </div>
      )}
    </>
  )
}

/**
 * Les onglets de l'entrée « Agences » (17/12/2026, rail commun) : Agences, Retours, Biens proposés — trois écrans qui
 * gardent chacun leur adresse. L'onglet affiché se dit par la couleur de son texte, rien d'autre.
 */
export function OngletsAgences({ actif, onChoix }: { actif: string; onChoix: (id: string) => void }) {
  return (
    <div className="crm-ag-onglets" role="tablist" aria-label="Agences">
      {ONGLETS_AGENCES.map((o) => (
        <button key={o.id} type="button" role="tab" aria-selected={actif === o.id} onClick={() => onChoix(o.id)}
          className={'crm-ag-onglet' + (actif === o.id ? ' is-on' : '')}>{o.label}</button>
      ))}
    </div>
  )
}
