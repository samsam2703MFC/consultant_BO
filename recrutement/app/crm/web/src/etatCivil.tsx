/**
 * État civil du candidat, sur la fiche (onglet Profil) et repris par le DIP et le contrat
 * (client, 5 nov. 2026 : « oui, ajoute nationalité et situation matrimoniale à la fiche »).
 *
 * Une seule règle, lue par la fiche, Générer, l'assistant franchisé et le tableau des données
 * du Registre légal : la fiche garde un CODE (« BE », « marie_legal ») ou, choix « Autre… », le
 * texte tapé tel quel ; le document l'écrit dans SA langue et, pour la situation, au genre de la
 * fiche (« mariée sous le régime légal », NL « gehuwd onder het wettelijk stelsel »). Textes fixes
 * relus, jamais d'IA. Les modèles disent « de nationalité {{ nationalite }} » / « van
 * {{ nationalite }} nationaliteit » : d'où la forme féminine en français, l'adjectif en néerlandais.
 */
import type React from 'react'
import FrDateInput from './FrDateInput'

type Genre = { gender?: string | null }
type Lang = 'fr' | 'nl'

/** Civilité lue sur la fiche (sexe) — comme le téléphone et l'e-mail. */
export const civiliteDe = (g?: string | null) => (g === 'femme' ? 'Madame' : g === 'homme' ? 'Monsieur' : '')

/** « né le 2 octobre 1992 à Namur » (FR) · « geboren op 2 oktober 1992 te Namen » (NL), depuis la fiche. */
export function naissanceDe(c: { naissanceDate?: string; naissanceLieu?: string; gender?: string } | null | undefined, lang: Lang): string {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(c?.naissanceDate ?? '')
  if (!m) return ''
  const d = new Date(+m[1], +m[2] - 1, +m[3]).toLocaleDateString(lang === 'nl' ? 'nl-BE' : 'fr-BE', { day: 'numeric', month: 'long', year: 'numeric' })
  const lieu = (c?.naissanceLieu ?? '').trim()
  if (lang === 'nl') return `geboren op ${d}${lieu ? ` te ${lieu}` : ''}`
  const ne = c?.gender === 'femme' ? 'née' : c?.gender === 'homme' ? 'né' : 'né(e)'
  return `${ne} le ${d.replace(/^1 /, '1er ')}${lieu ? ` à ${lieu}` : ''}`
}

/** L'Associé du contrat, depuis la fiche : « Monsieur Jean Dupont » · NL « De heer Jean Dupont ». */
export function associeDe(c: { name?: string; gender?: string } | null | undefined, lang: Lang): string {
  const nom = (c?.name ?? '').trim()
  if (!nom) return ''
  const civ = lang === 'nl' ? (c?.gender === 'femme' ? 'Mevrouw' : c?.gender === 'homme' ? 'De heer' : '') : civiliteDe(c?.gender)
  return civ ? `${civ} ${nom}` : nom
}

/** Nationalités proposées (code ISO) : libellé de la liste, forme du document FR (« de nationalité … »)
 *  et NL (« van … nationaliteit »). Toute autre : « Autre… », texte libre. */
export const NATIONALITES: { k: string; libelle: string; fr: string; nl: string }[] = [
  { k: 'BE', libelle: 'Belge', fr: 'belge', nl: 'Belgische' },
  { k: 'FR', libelle: 'Française', fr: 'française', nl: 'Franse' },
  { k: 'NL', libelle: 'Néerlandaise', fr: 'néerlandaise', nl: 'Nederlandse' },
  { k: 'LU', libelle: 'Luxembourgeoise', fr: 'luxembourgeoise', nl: 'Luxemburgse' },
  { k: 'DE', libelle: 'Allemande', fr: 'allemande', nl: 'Duitse' },
  { k: 'IT', libelle: 'Italienne', fr: 'italienne', nl: 'Italiaanse' },
  { k: 'ES', libelle: 'Espagnole', fr: 'espagnole', nl: 'Spaanse' },
  { k: 'PT', libelle: 'Portugaise', fr: 'portugaise', nl: 'Portugese' },
  { k: 'PL', libelle: 'Polonaise', fr: 'polonaise', nl: 'Poolse' },
  { k: 'RO', libelle: 'Roumaine', fr: 'roumaine', nl: 'Roemeense' },
  { k: 'MA', libelle: 'Marocaine', fr: 'marocaine', nl: 'Marokkaanse' },
  { k: 'DZ', libelle: 'Algérienne', fr: 'algérienne', nl: 'Algerijnse' },
  { k: 'TN', libelle: 'Tunisienne', fr: 'tunisienne', nl: 'Tunesische' },
  { k: 'TR', libelle: 'Turque', fr: 'turque', nl: 'Turkse' },
  { k: 'CD', libelle: 'Congolaise (RD Congo)', fr: 'congolaise', nl: 'Congolese' },
]

/** Situations matrimoniales proposées : libellé de la liste, puis la forme du document — FR au
 *  masculin, au féminin, sexe inconnu ; NL (au masculin / féminin quand la langue les distingue). */
export const SITUATIONS: { k: string; libelle: string; fr: [string, string, string]; nl: [string, string] }[] = [
  { k: 'celibataire', libelle: 'Célibataire', fr: ['célibataire', 'célibataire', 'célibataire'], nl: ['ongehuwd', 'ongehuwd'] },
  { k: 'marie_legal', libelle: 'Marié(e) sous le régime légal', fr: ['marié sous le régime légal', 'mariée sous le régime légal', 'marié(e) sous le régime légal'], nl: ['gehuwd onder het wettelijk stelsel', 'gehuwd onder het wettelijk stelsel'] },
  { k: 'marie_separation', libelle: 'Marié(e) sous le régime de la séparation de biens', fr: ['marié sous le régime de la séparation de biens', 'mariée sous le régime de la séparation de biens', 'marié(e) sous le régime de la séparation de biens'], nl: ['gehuwd onder het stelsel van scheiding van goederen', 'gehuwd onder het stelsel van scheiding van goederen'] },
  { k: 'cohabitant_legal', libelle: 'Cohabitant(e) légal(e)', fr: ['cohabitant légal', 'cohabitante légale', 'cohabitant(e) légal(e)'], nl: ['wettelijk samenwonend', 'wettelijk samenwonend'] },
  { k: 'cohabitant_fait', libelle: 'En cohabitation de fait', fr: ['en cohabitation de fait', 'en cohabitation de fait', 'en cohabitation de fait'], nl: ['feitelijk samenwonend', 'feitelijk samenwonend'] },
  { k: 'separe', libelle: 'Séparé(e) de fait', fr: ['séparé de fait', 'séparée de fait', 'séparé(e) de fait'], nl: ['feitelijk gescheiden', 'feitelijk gescheiden'] },
  { k: 'divorce', libelle: 'Divorcé(e)', fr: ['divorcé', 'divorcée', 'divorcé(e)'], nl: ['uit de echt gescheiden', 'uit de echt gescheiden'] },
  { k: 'veuf', libelle: 'Veuf / veuve', fr: ['veuf', 'veuve', 'veuf (veuve)'], nl: ['weduwnaar', 'weduwe'] },
]

const NAT = new Map(NATIONALITES.map((n) => [n.k, n]))
const SIT = new Map(SITUATIONS.map((s) => [s.k, s]))
const sansAccent = (t: string) => t.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/\(e\)|\(ne\)/g, '').replace(/[^a-z ]+/g, ' ').replace(/\s+/g, ' ').trim()

/** Le texte du document : la nationalité de la fiche, dans la langue du document. */
export function nationaliteDe(c: { nationalite?: string } | null | undefined, lang: Lang): string {
  const v = (c?.nationalite ?? '').trim()
  const n = NAT.get(v)
  return n ? (lang === 'nl' ? n.nl : n.fr) : v
}
/** Le texte du document : la situation matrimoniale de la fiche, à son genre et dans la langue du document. */
export function situationDe(c: ({ situationMatrimoniale?: string } & Genre) | null | undefined, lang: Lang): string {
  const v = (c?.situationMatrimoniale ?? '').trim()
  const s = SIT.get(v)
  if (!s) return v
  const f = c?.gender === 'femme', m = c?.gender === 'homme'
  if (lang === 'nl') return f ? s.nl[1] : s.nl[0]
  return f ? s.fr[1] : m ? s.fr[0] : s.fr[2]
}
/** L'inverse, pour ce qui est tapé dans Générer ou l'assistant : un mot reconnu redevient un code
 *  (« Belge », « Belgische » → BE ; « mariée sous le régime légal » → marie_legal), sinon le texte. */
export function lireNationalite(t: string): string {
  const v = (t ?? '').trim()
  if (!v || /^\[.*\]$/.test(v)) return ''
  const q = sansAccent(v)
  const n = NATIONALITES.find((x) => x.k === v.toUpperCase() || [x.fr, x.nl, x.libelle].some((f) => sansAccent(f) === q)
    || q === sansAccent(x.fr).replace(/e$/, ''))   // « belge », « français », « allemand »
  return n ? n.k : v.slice(0, 80)
}
export function lireSituation(t: string): string {
  const v = (t ?? '').trim()
  if (!v || /^\[.*\]$/.test(v)) return ''
  const q = sansAccent(v)
  const s = SITUATIONS.find((x) => x.k === v || [x.libelle, ...x.fr, ...x.nl].some((f) => sansAccent(f) === q))
  return s ? s.k : v.slice(0, 160)
}

const AUTRE = '__autre'

/** UN champ pour l'état civil : la liste, et « Autre… » = un texte libre (gardé tel quel). Le même
 *  sur la fiche et dans l'assistant franchisé. */
export function ChampEtatCivil({ quoi, valeur, onChange, gender, style, placeholder }: {
  quoi: 'nationalite' | 'situation'
  /** Ce que porte la fiche : un code, un texte libre, ou ''. */
  valeur: string
  onChange: (v: string) => void
  gender?: string
  style?: React.CSSProperties
  placeholder?: string
}) {
  const v = (valeur ?? '').trim()
  const options = quoi === 'nationalite'
    ? NATIONALITES.map((n) => ({ k: n.k, l: n.libelle }))
    : SITUATIONS.map((s) => ({ k: s.k, l: gender === 'femme' ? s.fr[1].charAt(0).toUpperCase() + s.fr[1].slice(1) : gender === 'homme' ? s.fr[0].charAt(0).toUpperCase() + s.fr[0].slice(1) : s.libelle }))
  const connu = options.some((o) => o.k === v)
  const libre = !!v && !connu
  const choix = libre ? AUTRE : v
  return (
    <div style={{ display: 'grid', gap: 6 }}>
      <select className="crm-in" style={style} value={choix}
        onChange={(e) => { const x = e.target.value; if (x === AUTRE) onChange(libre ? v : ' '); else onChange(x) }}>
        <option value="">—</option>
        {options.map((o) => <option key={o.k} value={o.k}>{o.l}</option>)}
        <option value={AUTRE}>Autre…</option>
      </select>
      {(libre || valeur === ' ') && (
        <input className="crm-in" style={style} autoFocus={valeur === ' '} value={valeur === ' ' ? '' : valeur}
          maxLength={quoi === 'nationalite' ? 80 : 160}
          placeholder={placeholder ?? (quoi === 'nationalite' ? 'ex. suisse' : 'ex. mariée sous le régime de la communauté universelle')}
          title="Écrit tel quel dans le DIP et le contrat"
          onChange={(e) => onChange(e.target.value === '' ? ' ' : e.target.value)} />
      )}
    </div>
  )
}

/** La deuxième personne du DIP (co-candidat), sur la fiche : l'interrupteur et son identité.
 *  Lue par Générer (`deuxieme_personne`, `civilite_2`, `nom_2`, `naissance_2`, `adresse_domicile_2`,
 *  `email_2`, `telephone_2`) et le tableau Données du Registre légal. */
export type Personne2 = {
  actif?: boolean; civilite?: string; nom?: string; naissanceDate?: string; naissanceLieu?: string
  adresse?: string; email?: string; telephone?: string
}
/** La valeur d'une variable de la deuxième personne d'après la fiche ('' = la fiche ne dit rien). */
export function personne2De(c: { personne2?: Personne2 | null } | null | undefined, k: string, lang: Lang): string {
  const p = c?.personne2
  if (!p) return ''
  if (k === 'deuxieme_personne') return p.actif ? 'oui' : 'non'
  if (!p.actif) return ''
  const gender = p.civilite === 'Madame' ? 'femme' : p.civilite === 'Monsieur' ? 'homme' : ''
  switch (k) {
    case 'civilite_2': return (p.civilite ?? '').trim()
    case 'nom_2': return (p.nom ?? '').trim()
    case 'naissance_2': return naissanceDe({ naissanceDate: p.naissanceDate, naissanceLieu: p.naissanceLieu, gender }, lang)
    case 'adresse_domicile_2': return (p.adresse ?? '').trim()
    case 'email_2': return (p.email ?? '').trim()
    case 'telephone_2': return (p.telephone ?? '').trim()
    default: return ''
  }
}

/** Le bloc de la fiche (onglet Profil) : l'interrupteur, puis les champs quand il est mis. */
export function BlocPersonne2({ valeur, onChange, styleLbl, styleIn, accent }: {
  valeur: Personne2 | null | undefined
  onChange: (p: Personne2) => void
  styleLbl: React.CSSProperties
  styleIn: React.CSSProperties
  accent: string
}) {
  const p: Personne2 = valeur ?? {}
  const on = !!p.actif
  const maj = (patch: Partial<Personne2>) => onChange({ ...p, ...patch })
  const champ = (k: keyof Personne2, label: string, props: Record<string, unknown> = {}) => (
    <div key={k} style={k === 'adresse' ? { gridColumn: '1 / -1' } : undefined}>
      <label style={styleLbl}>{label}</label>
      <input className="crm-in" style={styleIn} value={String(p[k] ?? '')} onChange={(e) => maj({ [k]: e.target.value } as Partial<Personne2>)} {...props} />
    </div>
  )
  return (
    <div style={{ gridColumn: '1 / -1', display: 'grid', gap: 10 }}>
      <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
        <span style={{ ...styleLbl, margin: 0, flex: 1 }} title="Une seconde personne présente la candidature avec le candidat : reprise dans le DIP, l'accusé de réception et le paraphe de chaque document">Deuxième personne (co-candidat)</span>
        <button type="button" role="switch" aria-checked={on} aria-label="Deuxième personne" onClick={() => maj({ actif: !on })}
          style={{ width: 46, height: 27, flex: '0 0 auto', borderRadius: 999, border: 'none', cursor: 'pointer', background: on ? accent : '#E6E0D8', position: 'relative', transition: 'background .2s' }}>
          <span style={{ position: 'absolute', top: 3, left: on ? 22 : 3, width: 21, height: 21, borderRadius: '50%', background: '#fff', transition: 'left .2s' }} />
        </button>
      </div>
      {on && (
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(2, minmax(0, 1fr))', gap: '10px 12px' }}>
          <div>
            <label style={styleLbl}>Civilité</label>
            <select className="crm-in" style={styleIn} value={p.civilite ?? ''} onChange={(e) => maj({ civilite: e.target.value })}>
              <option value="">—</option>
              <option value="Madame">Madame</option>
              <option value="Monsieur">Monsieur</option>
            </select>
          </div>
          {champ('nom', 'Prénom et nom', { maxLength: 160, placeholder: 'Marie Dupont' })}
          <div key="naissanceDate">
            <label style={styleLbl}>Date de naissance</label>
            <FrDateInput className="crm-in" style={styleIn} value={p.naissanceDate ?? ''} max={new Date().toISOString().slice(0, 10)}
              ariaLabel="Date de naissance de la deuxième personne" onChange={(iso) => maj({ naissanceDate: iso })} />
          </div>
          {champ('naissanceLieu', 'Lieu de naissance', { maxLength: 120, placeholder: 'Namur' })}
          {champ('adresse', 'Adresse du domicile', { maxLength: 255 })}
          {champ('email', 'E-mail', { type: 'email', maxLength: 190 })}
          {champ('telephone', 'Téléphone', { type: 'tel', maxLength: 60 })}
        </div>
      )}
    </div>
  )
}
