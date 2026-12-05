import { useState } from 'react'
import { useFranchise } from '../../lib/franchise/store'

/**
 * L'audit Google de Trooper dans « Créer un post » (05/12/2026) : la fiche, le classement sur les recherches suivies et les
 * avis, chacun avec sa phrase, ses constats (rouge : à faire, vert : bon) et le geste qui va avec. Réponse de
 * `GET /franchise/assistant/audit` (api/social/src/auditgoogle.php). Ni badge ni pastille : la couleur du texte dit l'état.
 */

export interface AuditEcart {
  gravite: number
  quoi: string
  detail: string
  qui: 'vous' | 'reseau'
}
export interface AuditRang {
  theme: string
  nom: string
  requete: string
  rang: number
  total: number
  avant: number | null
  devant: string[]
}
export type AuditAction =
  | { genre: 'corriger'; lien: string | null }
  | { genre: 'repondre'; n: number }
  | { genre: 'post'; theme: string; nom: string; requete: string; idee: string; produits: { nom: string; prix: string }[]; google: string | null }
export interface AuditPhrases {
  phrase: string
  fiche: string
  classement: string
  avis: string
}
export interface AuditGoogleData {
  le: string
  releve: { le: string; ancien: boolean } | null
  raisonReleve: string | null
  fiche: { lien: string | null; ecarts: AuditEcart[] } | null
  classement: AuditRang[] | null
  avis: { note: number | null; n: number; cible: number | null; aRepondre: number; reseau: number } | null
  actions: AuditAction[]
  phrases: AuditPhrases
  trooper: AuditPhrases | null
  raison: string | null
  humeur?: { n: number; libelle: string; mesure: boolean }
  portrait?: string | null
  budget?: { mois: string; budget: number; depense: number; pct: number; epuise: boolean }
}

export interface AuditGoogleProps {
  audit: AuditGoogleData
  /** Une relecture est en cours (le bouton « Relire » attend). */
  enCours: boolean
  onRevenir: () => void
  onRelire: () => void
  onCreerPost: (idee: string) => void
  onRepondre: () => void
}

const EXTRAIT = 120
const dateCourte = (s: string) => {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s)
  return m ? `${m[3]}/${m[2]}` : s
}
const note = (x: number) => String(x).replace('.', ',')
const pluriel = (n: number, un: string, plusieurs: string) => `${n} ${n > 1 ? plusieurs : un}`

function Rang({ n }: { n: number }) {
  return (
    <>
      {n}
      <sup>{n === 1 ? 'er' : 'e'}</sup>
    </>
  )
}

export default function AuditGoogle({ audit, enCours, onRevenir, onRelire, onCreerPost, onRepondre }: AuditGoogleProps) {
  const { etat } = useFranchise()
  const [copie, setCopie] = useState<string | null>(null)
  const [echec, setEchec] = useState('')
  /** Le texte entier, montré à sélectionner quand le presse-papiers refuse (l'extrait de la ligne n'en montre que le début). */
  const [aSelectionner, setASelectionner] = useState<string | null>(null)
  const { releve, fiche, classement, avis, actions, phrases } = audit
  const post = (requete: string) => actions.find((a): a is Extract<AuditAction, { genre: 'post' }> => a.genre === 'post' && a.requete === requete)

  const copier = async (theme: string, texte: string) => {
    setEchec('')
    setASelectionner(null)
    try {
      await navigator.clipboard.writeText(texte)
      setCopie(theme)
    } catch {
      setCopie(null)
      setASelectionner(texte)
      setEchec('Copie impossible : sélectionne le texte ci-dessous et copie-le.')
    }
  }

  return (
    <>
      <section className="card fpub__bloc fag__tete">
        <span className="fpub__etiquette">Audit Google{etat?.shop?.name ? ` · ${etat.shop.name}` : ''}</span>
        <div className="fag__ligne">
          {releve ? (
            <span className={releve.ancien ? 'fag__mal' : 'muted'} title={(releve.ancien ? audit.raisonReleve : null) ?? undefined}>
              Relu chez Google le {dateCourte(releve.le)}
            </span>
          ) : (
            <span className="fag__mal" title={audit.raisonReleve ?? undefined}>
              Relevé Google indisponible
            </span>
          )}
          <span className="fag__boutons">
            <button type="button" className={`btn btn--sm btn--ghost${enCours ? ' is-busy' : ''}`} disabled={enCours} onClick={onRelire}
              title="Recalcule l’audit d’après le dernier relevé Google du réseau et redemande à Trooper d’écrire ses phrases.">
              {enCours ? 'Relecture…' : 'Relire'}
            </button>
            <button type="button" className="btn btn--sm btn--ghost" onClick={onRevenir}>
              Revenir aux posts
            </button>
          </span>
        </div>
        {!releve && audit.raisonReleve ? <span className="muted fpub__petit">{audit.raisonReleve}</span> : null}
        {echec ? <span className="fag__mal fpub__petit">{echec}</span> : null}
        {aSelectionner ? (
          <textarea className="input" readOnly rows={6} value={aSelectionner} aria-label="Texte pour Google" onFocus={(e) => e.currentTarget.select()} />
        ) : null}
      </section>

      <section className="card fpub__bloc">
        <span className="fpub__etiquette">Fiche</span>
        <p className="fag__phrase">{phrases.fiche}</p>
        {fiche?.ecarts.map((e, i) => (
          <div key={`${e.quoi}-${i}`} className="fag__item">
            <div className="fag__constat">
              <strong className={e.qui === 'vous' ? 'fag__mal' : undefined}>{e.quoi}</strong>
              <span className="muted">{e.detail}</span>
            </div>
            {e.qui === 'vous' ? (
              fiche.lien ? (
                <a className="btn btn--sm" href={fiche.lien} target="_blank" rel="noopener">
                  Corriger sur Google
                </a>
              ) : null
            ) : (
              <span className="muted" title="Cet écart est corrigé par le réseau, pas par la boutique.">
                le réseau corrige
              </span>
            )}
          </div>
        ))}
      </section>

      <section className="card fpub__bloc">
        <span className="fpub__etiquette">Classement</span>
        <p className="fag__phrase">{phrases.classement}</p>
        {classement?.map((c) => {
          const a = post(c.requete)
          const bon = c.rang >= 1 && c.rang <= 3
          const devant = c.devant.length ? `Devant toi : ${c.devant.join(', ')}` : undefined
          return (
            <div key={c.requete} className="fag__item">
              <div className="fag__constat">
                <strong className={bon ? 'fag__bien' : 'fag__mal'} title={devant ?? (c.total ? `Sur ${c.total} résultats` : undefined)}>
                  « {c.requete} » : {c.rang === 0 ? 'pas dans les 20 premiers' : <Rang n={c.rang} />}
                </strong>
                {c.avant != null ? (
                  <span className="muted">
                    {c.avant === 0 ? (
                      'n’était pas dans les 20 premiers au relevé d’avant'
                    ) : (
                      <>
                        était <Rang n={c.avant} /> au relevé d’avant
                      </>
                    )}
                  </span>
                ) : null}
                {a?.google ? (
                  <em className="muted">
                    Pour Google : « {a.google.length > EXTRAIT ? `${a.google.slice(0, EXTRAIT).trimEnd()}…` : a.google} »
                  </em>
                ) : null}
                {a && copie === a.theme ? (
                  <span className="fag__bien">
                    Copié : colle-le dans « Ajouter une actualité » de ta fiche
                    {fiche?.lien ? (
                      <>
                        {' · '}
                        <a href={fiche.lien} target="_blank" rel="noopener">
                          ouvrir ma fiche
                        </a>
                      </>
                    ) : null}
                  </span>
                ) : null}
              </div>
              {a ? (
                <span className="fag__boutons">
                  <button type="button" className="btn btn--sm" title={a.idee} onClick={() => onCreerPost(a.idee)}>
                    Créer ce post
                  </button>
                  {a.google ? (
                    <button type="button" className="btn btn--sm" onClick={() => void copier(a.theme, a.google ?? '')}>
                      Copier pour Google
                    </button>
                  ) : null}
                </span>
              ) : null}
            </div>
          )
        })}
      </section>

      <section className="card fpub__bloc">
        <span className="fpub__etiquette">Avis</span>
        <p className="fag__phrase">{phrases.avis}</p>
        {avis ? (
          <>
            <div className="fag__item">
              <div className="fag__constat">
                {avis.n === 0 ? (
                  <span className="muted">Pas encore d’avis Google.</span>
                ) : (
                  <>
                    <strong className={avis.note != null && avis.cible != null && avis.note < avis.cible ? 'fag__mal' : 'fag__bien'}>
                      {avis.note != null ? `${note(avis.note)} ★ ` : ''}sur {avis.n} avis
                    </strong>
                    {avis.cible != null ? <span className="muted">cible du réseau : {note(avis.cible)}</span> : null}
                  </>
                )}
              </div>
            </div>
            {avis.aRepondre > 0 ? (
              <div className="fag__item">
                <div className="fag__constat">
                  <strong className="fag__mal">{pluriel(avis.aRepondre, 'avis attend', 'avis attendent')} ta réponse</strong>
                </div>
                <button type="button" className="btn btn--sm" onClick={onRepondre}>
                  Répondre
                </button>
              </div>
            ) : null}
            {avis.reseau > 0 ? (
              <div className="fag__item">
                <div className="fag__constat">
                  <strong>{pluriel(avis.reseau, 'avis négatif', 'avis négatifs')}</strong>
                </div>
                <span className="muted" title="Les avis négatifs sont traités par le réseau, selon ses règles.">
                  le réseau y répond
                </span>
              </div>
            ) : null}
          </>
        ) : null}
      </section>
    </>
  )
}
