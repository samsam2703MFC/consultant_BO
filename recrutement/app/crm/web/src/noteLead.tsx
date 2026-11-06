/**
 * Note d'arrivée d'un lead Facebook / Instagram, lisible (client, oct. 2026 :
 * « importation illisible — faire dans la fiche candidat comme dans les listes
 * de leads » ; maquette B retenue parmi trois). L'API franchise écrit la note
 * sur plusieurs lignes (`fl_meta_traiter`) :
 *
 *   [Importé depuis Facebook le jj/mm/aaaa — formulaire rempli le jj/mm/aaaa à hh:mm. Aucun e-mail n'est parti.]
 *   Lead Facebook — formulaire « NOM »
 *   [Campagne : … · lignes de routage · Publicité : … · (lead organique…)]
 *
 *   Question : réponse          ← une par ligne, après la ligne vide
 *
 * On la RELIT telle quelle (les fiches déjà importées en profitent, rien à
 * réimporter) : provenance et état en une ligne, l'essentiel en badges, les
 * réponses complètes au clic — la même grille que la ligne dépliée de Leads.
 * Meta rend les réponses à choix en clés (« développer_un_commerce_local… ») :
 * `valeurMeta` les remet en français lisible.
 */
const VERT = '#1A6629'
const BLEU = '#2E5E8C'
const AMBRE = '#8A5A12'
const MUT = '#7A736A'

/** Les trois questions communes des formulaires franchise (FR comme NL) :
 *  libellé, fond, texte. Mêmes mots et couleurs dans « Réponses & tri ». */
export const DEMARCHE: Record<string, [string, string, string]> = {
  bientot: ['🚀 Démarre bientôt', '#E7F2EA', VERT], echanger: ['💬 Veut échanger', '#E8F0F8', BLEU],
  reflexion: ['🤔 En réflexion', '#FBF1DE', AMBRE], rien: ['Pas de projet', '#EDE7DE', MUT],
}
export const INVESTIR: Record<string, [string, string, string]> = {
  pret: ['✓ Prêt', '#E7F2EA', VERT], cond: ['Oui, conditions d’abord', '#E8F0F8', BLEU],
  tard: ['Pas tout de suite', '#FBF1DE', AMBRE], non: ['Non', '#FBEEEF', '#9B2C2C'],
}
export const MOTIVATION: Record<string, [string, string, string]> = {
  creer: ['Créer mon entreprise', '#E7F2EA', VERT], local: ['Commerce local', '#E8F0F8', BLEU],
  concept: ['Concept existant', '#E8F0F8', BLEU], decouvrir: ['Découvrir le concept', '#EDE7DE', MUT],
}

export type ReponseLead = { label: string; valeur: string }
export type CodesLead = { d: string; i: string; m: string; cp: string }
export type NoteLead = {
  plateforme: string
  formulaire: string
  /** « 28/10/2026 à 18:58 », et le même instant en ms pour la colonne de date du fil. */
  rempli: string
  rempliAt: number | null
  /** Date d'import (« 28/10/2026 ») d'un import silencieux, sinon ''. */
  importe: string
  aucunMail: boolean
  campagne: string
  /** Les autres lignes d'en-tête : publicité, routage (« emplacement à trancher »…). */
  lignes: string[]
  reponses: ReponseLead[]
  codes: CodesLead
}

/** Une note posée par l'arrivée d'un lead Meta (auteur « Formulaire Facebook »). */
export const estNoteLead = (n: { author?: string }) => /^Formulaire (Facebook|Instagram)$/i.test((n.author || '').trim())

/**
 * Une réponse à choix de Meta est une clé (« oui,_mais_je_souhaite… ») : les
 * « _ » redeviennent des espaces, première lettre en majuscule. Une réponse
 * libre (elle a des espaces) ou une adresse (jean_dupont@…) reste telle quelle.
 */
export const valeurMeta = (v: string): string => {
  const t = (v ?? '').trim()
  if (!t.includes('_') || /\s|@|:\/\//.test(t)) return t
  const s = t.replace(/_+/g, ' ').trim()
  return s.charAt(0).toUpperCase() + s.slice(1)
}

/**
 * Les réponses ramenées à des codes — MÊME règle que `lead_reponses_norm`
 * (`app/crm/api/index.php`, qui nourrit « Réponses & tri ») : corriger l'une,
 * c'est corriger l'autre.
 *   d (démarche)  : bientot · echanger · reflexion · rien
 *   i (investir)  : pret · cond · tard · non
 *   m (motivation): creer · local · concept · decouvrir
 */
export function codesLead(reps: ReponseLead[]): CodesLead {
  const n: CodesLead = { d: '', i: '', m: '', cp: '' }
  for (const q of reps) {
    const lab = (q.label ?? '').trim()
    const val = (q.valeur ?? '').replace(/_/g, ' ').trim()
    if (!lab || !val) continue
    const l = lab.toLowerCase()
    const v = val.toLowerCase()
    let k: 'd' | 'i' | 'm'
    let c = ''
    if (/démarche|entrepreneuri|ondernemers|waar sta je|où en êtes/.test(l)) {
      k = 'd'
      c = /pas encore|geen concreet|nog geen|no concrete|not yet/.test(v) ? 'rien'
        : /démarrer|starten|prochains mois|komende maanden|coming months/.test(v) ? 'bientot'
        : /échanger|kennismaken|team|équipe/.test(v) ? 'echanger'
        : /réflexion|ontwikkeling|reflect|objectifs/.test(v) ? 'reflexion' : ''
    } else if (/investir|investeren|invest/.test(l)) {
      k = 'i'
      c = /^(non|nee|no)\b/.test(v) ? 'non'
        : /pas dans l|pas tout de suite|niet onmiddellijk|not immediately|pas maintenant/.test(v) ? 'tard'
        : /conditions|voorwaarden/.test(v) ? 'cond'
        : /prêt|klaar|ready|concrè|concreet/.test(v) ? 'pret'
        : /^(oui|ja|yes)\b/.test(v) ? 'cond' : ''
    } else if (/motiv/.test(l)) {
      k = 'm'
      c = /découvrir|ontdekken|discover/.test(v) ? 'decouvrir'
        : /créer|eigen onderneming|own business|propre entreprise/.test(v) ? 'creer'
        : /local|lokale|région|regio/.test(v) ? 'local'
        : /concept|rejoindre|aansluiten|bestaand/.test(v) ? 'concept' : ''
    } else if (/code postal|postcode|zip|postal/.test(l)) {
      if (!n.cp) n.cp = val.slice(0, 12)
      continue
    } else continue
    if (c && !n[k]) n[k] = c
  }
  return n
}

/** Relit la note d'un lead ; null si ce n'en est pas une (rien à mettre en forme). */
export function lireNoteLead(texte: string): NoteLead | null {
  const lignes = (texte ?? '').replace(/\r/g, '').split('\n')
  const i = lignes.findIndex((l) => /^Lead (Facebook|Instagram)\b/.test(l.trim()))
  if (i < 0) return null
  const tete = /^Lead (Facebook|Instagram)(?: — formulaire « (.*) »)?\s*$/.exec(lignes[i].trim())
  const avant = lignes.slice(0, i).join(' ')
  const imp = /Importé depuis \S+ le (\d{2}\/\d{2}\/\d{4})/.exec(avant)
  const rem = /formulaire rempli le (\d{2})\/(\d{2})\/(\d{4}) à (\d{1,2}):(\d{2})/.exec(avant)
  const rempliAt = rem ? new Date(+rem[3], +rem[2] - 1, +rem[1], +rem[4], +rem[5]).getTime() : null
  // En-tête jusqu'à la première ligne vide, puis une réponse par ligne. Une
  // réponse libre sur plusieurs lignes : la suite rejoint la réponse d'avant.
  let j = i + 1
  const entete: string[] = []
  for (; j < lignes.length && lignes[j].trim() !== ''; j++) entete.push(lignes[j].trim())
  const reponses: ReponseLead[] = []
  for (const brute of lignes.slice(j)) {
    const l = brute.trim()
    if (!l) continue
    const k = l.indexOf(' : ')
    if (k > 0) reponses.push({ label: l.slice(0, k).trim(), valeur: valeurMeta(l.slice(k + 3)) })
    else if (reponses.length) reponses[reponses.length - 1].valeur += '\n' + l
  }
  const camp = entete.find((l) => l.startsWith('Campagne : '))
  return {
    plateforme: tete?.[1] ?? 'Facebook',
    formulaire: tete?.[2] ?? '',
    rempli: rem ? `${rem[1]}/${rem[2]}/${rem[3]} à ${rem[4].padStart(2, '0')}:${rem[5]}` : '',
    rempliAt: rempliAt != null && isFinite(rempliAt) ? rempliAt : null,
    importe: imp?.[1] ?? '',
    aucunMail: /Aucun e-mail n.est parti/.test(avant),
    campagne: camp ? camp.slice('Campagne : '.length).trim() : '',
    lignes: entete.filter((l) => l !== camp),
    reponses,
    codes: codesLead(reponses),
  }
}

/**
 * Les réponses d'un lead, question en gris, réponse en clair — LA grille de la
 * ligne dépliée de l'écran Leads, reprise sur la fiche. Au téléphone la
 * question passe au-dessus de la réponse (`.crm-lead-grille`, styles.css).
 */
export function GrilleReponses({ reponses }: { reponses: ReponseLead[] }) {
  return (
    <div className="crm-lead-grille" style={{ display: 'grid', gridTemplateColumns: 'minmax(120px, 36%) 1fr', columnGap: 12, rowGap: 5, background: '#fff', border: '1px solid rgba(34,34,34,.08)', borderRadius: 10, padding: '10px 12px', fontSize: '12.5px', lineHeight: 1.5 }}>
      {reponses.map((r, i) => (
        <div key={i} style={{ display: 'contents' }}>
          <span style={{ color: MUT, overflowWrap: 'anywhere' }}>{r.label}</span>
          <span className="crm-lead-r" style={{ color: '#1C1A17', fontWeight: 600, overflowWrap: 'anywhere', whiteSpace: 'pre-wrap' }}>{valeurMeta(r.valeur)}</span>
        </div>
      ))}
    </div>
  )
}

const PLATEFORME: Record<string, [string, string]> = { Facebook: ['#E8EEF8', '#2E4F8C'], Instagram: ['#FBEEF4', '#9B2C6B'] }
/** Largeurs des colonnes de badges : celles de « Réponses & tri » (le code postal en plus). */
const W = { cp: 76, d: 128, i: 146, m: 136 }
const badge = (w: number, fond: string, fg: string): React.CSSProperties => ({
  flex: '0 0 auto', width: w, height: 20, lineHeight: '20px', borderRadius: 999, background: fond, color: fg, fontSize: '10.5px', fontWeight: 600,
  padding: '0 5px', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', textAlign: 'center', boxSizing: 'border-box',
})

/** Dans le fil de la fiche : provenance et état, l'essentiel en badges, tout le reste au clic. */
export function CarteLead({ lead, ouvert, onBascule }: { lead: NoteLead; ouvert: boolean; onBascule: () => void }) {
  const [pf, pfFg] = PLATEFORME[lead.plateforme] ?? PLATEFORME.Facebook
  const brut = (k: 'd' | 'i' | 'm') => {
    const re = k === 'd' ? /démarche|entrepreneuri|ondernemers|waar sta je|où en êtes/i : k === 'i' ? /investir|investeren|invest/i : /motiv/i
    const r = lead.reponses.find((x) => re.test(x.label))
    return r ? `${r.label}\n« ${valeurMeta(r.valeur)} »` : undefined
  }
  const col = (k: 'd' | 'i' | 'm', table: Record<string, [string, string, string]>) => {
    const v = lead.codes[k]
    if (!v || !table[v]) return <span key={k} style={{ flex: '0 0 auto', width: W[k] }} />
    const [t, f, g] = table[v]
    return <span key={k} title={brut(k)} style={badge(W[k], f, g)}>{t}</span>
  }
  const aBadges = !!(lead.codes.cp || lead.codes.d || lead.codes.i || lead.codes.m)
  const detail = lead.reponses.length > 0 || lead.lignes.length > 0
  const etat = [
    lead.rempli ? `Rempli le ${lead.rempli}` : '',
    lead.campagne ? `campagne « ${lead.campagne} »` : '',
  ].filter(Boolean)
  const lien: React.CSSProperties = { border: 'none', background: 'none', padding: 0, color: '#8D1D2C', fontWeight: 600, fontSize: '12px', cursor: 'pointer', fontFamily: 'inherit' }
  return (
    <div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
        <span style={{ ...badge(88, pf, pfFg), letterSpacing: '.04em' }}>{lead.plateforme.toUpperCase()}</span>
        <span style={{ fontWeight: 600, overflowWrap: 'anywhere', minWidth: 0 }}>{lead.formulaire ? `Formulaire « ${lead.formulaire} »` : `Lead ${lead.plateforme}`}</span>
      </div>
      {(etat.length > 0 || lead.importe) && (
        <div style={{ color: MUT, fontSize: '12px', marginTop: 3, lineHeight: 1.5 }}>
          {etat.join(' · ')}
          {lead.importe && <>{etat.length ? ' · ' : ''}<span style={{ color: AMBRE, fontWeight: 600 }} title={`Importé le ${lead.importe}`}>importé{lead.aucunMail ? ', aucun e-mail parti' : ''}</span></>}
        </div>
      )}
      {aBadges && (
        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginTop: 7 }}>
          {lead.codes.cp ? <span title="Code postal" style={badge(W.cp, '#EDE7DE', '#5C5852')}>📍 {lead.codes.cp}</span> : <span style={{ flex: '0 0 auto', width: W.cp }} />}
          {col('d', DEMARCHE)}
          {col('i', INVESTIR)}
          {col('m', MOTIVATION)}
        </div>
      )}
      {detail && (
        <button type="button" onClick={onBascule} aria-expanded={ouvert} style={{ ...lien, marginTop: 7 }}>
          {ouvert ? '▴ Replier'
            : lead.reponses.length ? `▸ ${lead.reponses.length > 1 ? `Ses ${lead.reponses.length} réponses` : 'Sa réponse'} en entier` : '▸ Détail'}
        </button>
      )}
      {ouvert && (
        <div style={{ marginTop: 7 }}>
          {lead.lignes.map((l, i) => <div key={i} style={{ color: '#5C5852', fontSize: '12px', lineHeight: 1.5, marginBottom: 4, overflowWrap: 'anywhere' }}>{l}</div>)}
          {lead.reponses.length > 0 && <GrilleReponses reponses={lead.reponses} />}
        </div>
      )}
    </div>
  )
}
