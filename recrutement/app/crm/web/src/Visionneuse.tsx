import { urlPiece } from './api'
import ApercuQuestionnaire from './ApercuQuestionnaire'
import { nomLangue, type Lang } from './langue'

/**
 * Le volet de droite d'un aperçu d'e-mail : ce que le candidat OUVRIRA — chaque
 * pièce jointe telle qu'elle part, et le questionnaire dont l'e-mail porte le
 * lien, dans SA langue (client, oct. 2026 : « rajouter à droite un visualiseur
 * de pièces jointes et un visualiseur de questionnaire, dans la bonne langue »,
 * puis « faire pareil dans l'aperçu de l'e-mail d'étape »).
 *
 * UN composant pour les deux aperçus — l'envoi groupé du 1er e-mail
 * (`PremierMailGroupe`) et l'e-mail d'étape (`stagePreview`, `App.tsx`) : deux
 * copies finiraient par ne pas dire la même chose. Les pièces sont celles que
 * le serveur a choisies pour la langue du candidat (`tr_annexes_langue`) ;
 * l'onglet est piloté par l'appelant (`onglet`), pour que les boutons « 👁 Voir »
 * des listes l'ouvrent ici.
 */
const ACCENT = '#8D1D2C'
const MUT = '#8A847C'

export type PieceVue = {
  /** Clé stable du serveur (`sf:` annexe d'étape, `tf:` annexe de modèle, `doc:` document). */
  key: string; name: string; size?: number
  /** Langue réservée de l'annexe ('' = toutes) ; `repli` : version française faute de la sienne. */
  lang?: string; repli?: string
  /** Décochée dans l'aperçu : affichée, mais elle ne partira pas. */
  exclue?: boolean
}

const ko = (n: number) => n >= 1024 * 1024 ? (n / 1024 / 1024).toFixed(1).replace('.', ',') + ' Mo' : Math.max(1, Math.round(n / 1024)) + ' Ko'

/** L'onglet demandé s'il existe pour CET e-mail, sinon le premier qui existe ('' = rien à montrer). */
export function ongletValide(onglet: string, pieces: PieceVue[], formId: number): string {
  if (onglet === 'q' && formId > 0) return 'q'
  if (pieces.some((p) => 'pj:' + p.key === onglet)) return onglet
  return pieces.length ? 'pj:' + pieces[0].key : formId > 0 ? 'q' : ''
}

export default function Visionneuse({ pieces, formId, lang, prenom, onglet, onOnglet, noteQuestionnaire }: {
  pieces: PieceVue[]
  /** Le questionnaire dont l'e-mail porte le lien (0 = aucun). */
  formId: number
  lang: Lang
  /** Le prénom du candidat : « Hallo Lotte 👋 » en tête du questionnaire. */
  prenom: string
  onglet: string
  onOnglet: (k: string) => void
  /** Avertissement au-dessus du questionnaire (lien absent du message…). */
  noteQuestionnaire?: React.ReactNode
}) {
  const vu = ongletValide(onglet, pieces, formId)
  const tab = (k: string, label: string, barre = false) => (
    <button key={k} type="button" role="tab" aria-selected={vu === k} onClick={() => onOnglet(k)} title={label}
      style={{ maxWidth: 230, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', border: '1px solid ' + (vu === k ? ACCENT : 'rgba(35,34,32,.16)'), background: vu === k ? ACCENT : '#fff', color: vu === k ? '#fff' : '#3A3833', borderRadius: 999, padding: '5px 12px', fontSize: '12px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit', textDecoration: barre ? 'line-through' : 'none', opacity: barre && vu !== k ? 0.6 : 1 }}>{label}</button>
  )
  const p = vu.startsWith('pj:') ? pieces.find((x) => 'pj:' + x.key === vu) : undefined
  return (
    <div>
      <div role="tablist" aria-label="Pièces jointes et questionnaire" style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginBottom: 8 }}>
        {pieces.map((x) => tab('pj:' + x.key, '📄 ' + x.name, x.exclue))}
        {formId > 0 && tab('q', '📝 Questionnaire')}
      </div>
      {!vu && <div style={{ fontSize: '12.5px', color: MUT, padding: '12px 0' }}>Ni pièce jointe ni lien de questionnaire dans cet e-mail.</div>}
      {p && (
        <>
          <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap', fontSize: '11.5px', color: MUT, marginBottom: 6 }}>
            {p.size != null && <span>{ko(p.size)}</span>}
            {p.exclue && <span style={{ fontWeight: 700, color: ACCENT }}>décochée — elle ne partira pas</span>}
            {p.repli ? <span style={{ fontWeight: 600, color: '#B4690E' }}>version française — pas de version en {nomLangue(lang)}</span>
              : p.lang ? <span style={{ fontWeight: 600, color: '#1A6629' }}>✓ version {p.lang.toUpperCase()}{p.lang === lang ? ', sa langue' : ''}</span>
              : p.key.startsWith('sf:') ? <span>même fichier pour toutes les langues</span> : null}
            <a href={urlPiece(p.key)} target="_blank" rel="noreferrer" style={{ marginLeft: 'auto', color: ACCENT, fontWeight: 700, textDecoration: 'none' }}>↗ Ouvrir dans un onglet</a>
          </div>
          <iframe key={p.key} title={'pièce jointe ' + p.name} src={urlPiece(p.key) + '#view=FitH'}
            style={{ width: '100%', height: '58vh', border: '1px solid rgba(35,34,32,.12)', borderRadius: 12, display: 'block', background: '#fff' }} />
        </>
      )}
      {vu === 'q' && (
        <>
          {noteQuestionnaire}
          <ApercuQuestionnaire formId={formId} lang={lang} prenom={prenom} />
        </>
      )}
    </div>
  )
}
