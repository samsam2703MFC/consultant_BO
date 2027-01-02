import { socialApi } from './store'

/**
 * Le spécialiste marketing (MET-22) qui monte une campagne publicitaire (01/01/2027, api/social/src/pubagent.php).
 * Une question à la fois, déterministe côté serveur ; l'écran ne fait que poser et répondre.
 */

export interface ChoixPubAgent {
  valeur: string
  libelle: string
}

export interface QuestionPubAgent {
  cle: 'pour' | 'magasins' | 'but' | 'visuel' | 'sujet' | 'quand' | 'budget'
  texte: string
  choix: ChoixPubAgent[]
  /** Une réponse libre est acceptée en plus des choix (un montant, un nom, deux dates). */
  libre: boolean
  /** Plusieurs réponses à la fois (les magasins). */
  multiple?: boolean
  note?: string
  periode?: { debut: string | null; fin: string | null }
}

export interface ConversationPubAgent {
  id: string
  origine: 'publicites' | 'campagne'
  statut: 'en_cours' | 'abandonnee' | 'creee'
  question: QuestionPubAgent | null
  /** Ce qui est déjà répondu, en clair, pour la liste « Déjà répondu ». */
  connu: { quoi: string; dit: string }[]
  reponses: Record<string, unknown>
  adId: string | null
  /** Le compte publicitaire visé : sa devise et le minimum quotidien de Meta (lus, jamais devinés). */
  compte: { act: string; devise: string; minJour: number | null }
  contexte: { campagneId?: string }
  creeLe: string
  majLe: string
}

/** Ce que rend « créer » : la campagne posée en pause, ou ce qui reste à faire avant. */
export interface FinPubAgent<S = unknown> {
  adId?: string
  statut?: string
  spec: S
  conversation: ConversationPubAgent
  message: string
  /** `etape4` : le visuel reste à choisir. `controles` : un contrôle bloque, rien n'est créé. */
  aSuivre?: 'etape4' | 'controles'
  controles?: { controles: { niveau: string; texte?: string; titre?: string }[]; erreurs: number }
}

export const ouvrirAgentPub = (corps: { origine?: string; campagneId?: string; pour?: string; magasins?: string[] }) =>
  socialApi<ConversationPubAgent>('POST', '/pub/agent/conversations', corps)

export const agentPubEnCours = () =>
  socialApi<{ conversation: ConversationPubAgent | null }>('GET', '/pub/agent/conversations/en-cours').then((r) => r?.conversation ?? null)

export const repondreAgentPub = (id: string, cle: string, valeur: unknown) =>
  socialApi<ConversationPubAgent>('POST', `/pub/agent/conversations/${id}/reponses`, { cle, valeur })

export const abandonnerAgentPub = (id: string) => socialApi<ConversationPubAgent>('POST', `/pub/agent/conversations/${id}/abandon`)

export const creerAgentPub = <S = unknown>(id: string) => socialApi<FinPubAgent<S>>('POST', `/pub/agent/conversations/${id}/creer`)
