import { useEffect, useRef, useState } from 'react'
import {
  abandonnerAgentPub,
  agentPubEnCours,
  creerAgentPub,
  ouvrirAgentPub,
  repondreAgentPub,
} from '../../lib/social/api-pub-agent'
import type { ConversationPubAgent, FinPubAgent, QuestionPubAgent } from '../../lib/social/api-pub-agent'
import type { Assistant } from './PublicitesView'
import './panneau-cm.css'

/**
 * Le spécialiste marketing monte une campagne publicitaire (01/01/2027 ; maquettes
 * `docs/maquettes/assistant-campagnes-pub/` puis `docs/maquettes/agent-marketing-campagnes-pub/`).
 *
 * L'agent est **MET-22, le Spécialiste marketing**. Le premier lot du 01/01/2027 avait été codé pour le Community
 * manager (MET-26) ; Sam a corrigé le jour même : « l'agent IA responsable marketing, pas le community manager. Le
 * community manager rédige les posts et crée les designs suivant le design system. Le marketing décide quoi, quand
 * et combien. » D'où le partage : le marketing décide (pour qui, quoi, quand, combien), le community manager fait le
 * visuel quand il n'y a pas de publication à reprendre.
 *
 * Même panneau que la publication FB/IG du community manager (`PanneauCm`, validé le 18/12/2026) : mêmes styles
 * (`panneau-cm.css`), une question à la fois, un autre portrait. Tout ce qui décide est au serveur
 * (`api/social/src/pubagent.php`) : l'écran pose la question qu'on lui donne, renvoie la réponse, et n'invente ni
 * choix ni valeur par défaut.
 *
 * À la fin, l'agent crée la campagne EN PAUSE. Deux sorties possibles, et l'écran les montre telles quelles :
 *   - le visuel reste à faire → il ouvre l'assistant à l'étape 4, tout le reste déjà rempli ;
 *   - un contrôle du module bloque → rien n'est créé, et on lit lequel.
 */

/** Le Spécialiste marketing de Troop (MET-22), celui qui décide quoi, quand et combien. */
export const PORTRAIT_MKT = `${import.meta.env.BASE_URL}img/trooper/trooper_M04-direction_MET-22_specialiste-marketing_H3-neutre.svg`

const message = (e: unknown) => (e instanceof Error ? e.message : String(e)) || 'erreur'

interface Props {
  /** D'où l'on part : l'écran Publicités, ou une campagne marketing. */
  origine?: 'publicites' | 'campagne'
  campagneId?: string
  /** Ce que l'écran sait déjà et qui n'est pas redemandé. */
  pour?: string
  magasins?: string[]
  /** Change de valeur pour (r)ouvrir le panneau. */
  ouverture?: number
  onFerme: () => void
  /** Le visuel revient au community manager : l'assistant s'ouvre à l'étape 4 avec ce qui est déjà décidé. */
  onEtape4: (spec: Assistant) => void
  /** La campagne est créée, en pause. */
  onCreee: (fin: FinPubAgent<Assistant>) => void
}

export default function PanneauMktPub({ origine = 'publicites', campagneId, pour, magasins, ouverture = 0, onFerme, onEtape4, onCreee }: Props) {
  const [conv, setConv] = useState<ConversationPubAgent | null>(null)
  const [erreur, setErreur] = useState('')
  const [occupe, setOccupe] = useState(false)
  const [autre, setAutre] = useState('')
  const [champ, setChamp] = useState('')
  const [coches, setCoches] = useState<string[]>([])
  const [fin, setFin] = useState<FinPubAgent<Assistant> | null>(null)
  /** Vrai quand on a retrouvé une conversation laissée en cours : on propose alors de recommencer. */
  const [reprise, setReprise] = useState(false)
  const fil = useRef<HTMLDivElement>(null)

  // Ouvre, ou reprend la conversation laissée en cours (sur ce poste ou un autre).
  useEffect(() => {
    let vivant = true
    setErreur('')
    setFin(null)
    ;(async () => {
      try {
        const laissee = await agentPubEnCours()
        const c = laissee ?? (await ouvrirAgentPub({ origine, campagneId, pour, magasins }))
        if (vivant) {
          setConv(c)
          setReprise(!!laissee)
        }
      } catch (e) {
        if (vivant) setErreur(message(e))
      }
    })()
    return () => {
      vivant = false
    }
  }, [ouverture, origine, campagneId])

  useEffect(() => {
    fil.current?.scrollTo({ top: fil.current.scrollHeight, behavior: 'smooth' })
  }, [conv, fin])

  const q = conv?.question ?? null

  const envoyer = async (cle: string, valeur: unknown) => {
    if (!conv) return
    setOccupe(true)
    setErreur('')
    try {
      setConv(await repondreAgentPub(conv.id, cle, valeur))
      setAutre('')
      setChamp('')
      setCoches([])
    } catch (e) {
      setErreur(message(e))
    } finally {
      setOccupe(false)
    }
  }

  const choisir = (question: QuestionPubAgent, valeur: string) => {
    if (valeur === 'autre' || (question.libre && question.choix.length === 0)) {
      setAutre(question.cle)
      return
    }
    if (question.multiple) {
      setCoches((v) => (v.includes(valeur) ? v.filter((x) => x !== valeur) : [...v, valeur]))
      return
    }
    void envoyer(question.cle, valeur)
  }

  const creer = async () => {
    if (!conv) return
    setOccupe(true)
    setErreur('')
    try {
      const r = await creerAgentPub<Assistant>(conv.id)
      setFin(r)
      setConv(r.conversation)
      if (r.aSuivre === 'etape4') onEtape4(r.spec)
      else if (!r.aSuivre) onCreee(r)
    } catch (e) {
      setErreur(message(e))
    } finally {
      setOccupe(false)
    }
  }

  /** Repartir de zéro : la conversation reprise est abandonnée, une neuve s'ouvre. */
  const recommencer = async () => {
    setOccupe(true)
    setErreur('')
    try {
      if (conv) await abandonnerAgentPub(conv.id).catch(() => undefined)
      setConv(await ouvrirAgentPub({ origine, campagneId, pour, magasins }))
      setReprise(false)
      setFin(null)
      setAutre('')
      setChamp('')
      setCoches([])
    } catch (e) {
      setErreur(message(e))
    } finally {
      setOccupe(false)
    }
  }

  const abandonner = async () => {
    if (conv) await abandonnerAgentPub(conv.id).catch(() => undefined)
    onFerme()
  }

  const libreSeul = !!q && q.libre && q.choix.length === 0
  const saisie = autre === q?.cle || libreSeul

  return (
    <aside className="cmp" aria-label="Spécialiste marketing · nouvelle campagne publicitaire">
      <div className="cmp-tete">
        <img src={PORTRAIT_MKT} alt="" />
        <div>
          <b>Nouvelle campagne</b>
          <small>Spécialiste marketing · publicité</small>
        </div>
        <span className="sp" />
        <button type="button" className="x" aria-label="Fermer" onClick={onFerme}>
          ×
        </button>
      </div>

      {conv && conv.connu.length > 0 ? (
        <div className="cmp-connu">
          {conv.connu.map((c) => (
            <div key={c.quoi}>
              {c.quoi} : <b>{c.dit}</b>
            </div>
          ))}
        </div>
      ) : null}

      <div className="cmp-fil" ref={fil}>
        {!conv && !erreur ? <div className="cmp-q">Je regarde où on en est…</div> : null}

        {q ? (
          <div className="cmp-q">
            {q.texte}
            {q.choix.length > 0 ? (
              <div className="cmp-ch">
                {q.choix.map((c) => (
                  <button
                    key={c.valeur}
                    type="button"
                    className={`cmp-b${coches.includes(c.valeur) || (autre === q.cle && c.valeur === 'autre') ? ' on' : ''}`}
                    disabled={occupe}
                    onClick={() => choisir(q, c.valeur)}
                  >
                    {c.libelle}
                  </button>
                ))}
                {q.libre && !q.choix.some((c) => c.valeur === 'autre') ? (
                  <button type="button" className={`cmp-b${autre === q.cle ? ' on' : ''}`} disabled={occupe} onClick={() => setAutre(q.cle)}>
                    Autre
                  </button>
                ) : null}
              </div>
            ) : null}

            {q.multiple && coches.length > 0 ? (
              <div className="cmp-ch">
                <button type="button" className="cmp-b on" disabled={occupe} onClick={() => void envoyer(q.cle, coches)}>
                  Valider ({coches.length})
                </button>
              </div>
            ) : null}

            {saisie ? (
              <div className="cmp-saisie">
                <input
                  type="text"
                  aria-label={q.texte}
                  placeholder={q.cle === 'quand' ? 'AAAA-MM-JJ → AAAA-MM-JJ' : q.cle === 'budget' ? `Montant${conv?.compte.devise ? ` en ${conv.compte.devise}` : ''}` : ''}
                  value={champ}
                  onChange={(e) => setChamp(e.target.value)}
                  onKeyDown={(e) => {
                    if (e.key === 'Enter' && champ.trim()) void envoyer(q.cle, champ.trim())
                  }}
                />
                <button type="button" className="cmp-b" disabled={occupe || !champ.trim()} onClick={() => void envoyer(q.cle, champ.trim())}>
                  Valider
                </button>
              </div>
            ) : null}

            {q.note ? <div className="cmp-note">{q.note}</div> : null}
          </div>
        ) : null}

        {reprise && conv?.statut === 'en_cours' ? (
          <div className="cmp-note">
            On reprend une campagne laissée en cours.{' '}
            <button type="button" className="cmp-lien" disabled={occupe} onClick={() => void recommencer()}>
              Recommencer
            </button>
          </div>
        ) : null}

        {conv?.statut === 'en_cours' && !q && !fin ? (
          <div className="cmp-q">
            J’ai tout. Je passe les contrôles du module, puis je crée la campagne <b>en pause</b> chez Meta : elle existe, elle ne diffuse pas tant que vous ne
            la réveillez pas.
            <button type="button" className="cmp-go" disabled={occupe} onClick={() => void creer()}>
              {occupe ? 'Je crée…' : 'Créer, en pause →'}
            </button>
          </div>
        ) : null}

        {fin ? (
          <div className="cmp-q">
            {fin.message}
            {fin.aSuivre === 'controles' ? <div className="cmp-err">Rien n’a été créé.</div> : null}
          </div>
        ) : null}

        {conv?.statut === 'abandonnee' ? <div className="cmp-q">On s’arrête là.</div> : null}
        {erreur !== '' ? <div className="cmp-err">{erreur}</div> : null}
      </div>

      {conv?.statut === 'en_cours' ? (
        <button type="button" className="cmp-lien" onClick={() => void abandonner()}>
          Laisser tomber
        </button>
      ) : null}
    </aside>
  )
}
