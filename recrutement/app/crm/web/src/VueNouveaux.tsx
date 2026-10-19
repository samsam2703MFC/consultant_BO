/**
 * Volet de droite de l'onglet doré « Nouveaux » (client, oct. 2026 : « dans le
 * menu un onglet gold avec les nouveaux — ceux à qui on doit envoyer le premier
 * mail »). Les dossiers ouverts de la 1re étape que le premier e-mail n'a pas
 * atteints, par geste à faire (`groupeNouveau`, data.ts) : l'envoyer (envoi
 * groupé, aperçu de chacun d'abord — `PremierMailGroupe`), corriger une adresse
 * revenue, demander une adresse manquante. Un dossier sort d'ici dès que
 * l'e-mail part, d'ici ou de sa fiche.
 */
import type { Candidate } from './data'
import { arriveeDossier, ilYa, importeEnSilence, quandMs, type GroupeNouveau } from './data'
import { OR } from './VueCandidats'

const ACCENT = '#8D1D2C'
const MUT = '#8A847C'
const LIGNE = 'rgba(35,34,32,.1)'
const ROUGE = '#9B2C2C'
const MAX = 12

export type DossierNouveau = { c: Candidate; idx: number; groupe: GroupeNouveau }

const jjmm = (s?: string): string => { const t = quandMs(s); return t ? new Date(t).toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit' }) : '' }

export function VueNouveaux(p: {
  dossiers: DossierNouveau[]
  /** Nom de l'e-mail de l'étape 1 (« Dossier reçu »). */
  etape: string
  horloge: number
  onOuvrir: (idx: number) => void
  onEnvoyer: (fiches: Candidate[]) => void
}) {
  const de = (g: GroupeNouveau) => p.dossiers.filter((d) => d.groupe === g)
  const envoyer = de('envoyer'), revenus = de('revenu'), sansAdresse = de('adresse')
  const silence = envoyer.filter((d) => importeEnSilence(d.c)).length
  const carte = (bord: string): React.CSSProperties => ({ background: '#fff', border: `1px solid ${bord}`, borderRadius: 14, padding: '13px 15px' })
  const bouton = (plein: boolean, col = ACCENT): React.CSSProperties => ({ border: plein ? 'none' : `1px solid ${col}`, background: plein ? col : '#fff', color: plein ? '#fff' : col, borderRadius: 999, padding: '6px 13px', fontSize: '12px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit', marginRight: 6 })
  // Une ligne par dossier : le nom, ce qu'il faut savoir pour le geste, « Ouvrir » (colonnes fixes).
  const lignes = (l: DossierNouveau[], info: (c: Candidate) => string) => (
    <div style={{ margin: '8px 0 10px' }}>
      {l.slice(0, MAX).map((d, k) => (
        <div key={d.idx} style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '6px 0', borderTop: k ? `1px solid ${LIGNE}` : 'none' }}>
          <span style={{ flex: '1 1 auto', minWidth: 0 }}>
            <b style={{ display: 'block', fontSize: '12.5px', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{d.c.name}</b>
            <span style={{ display: 'block', fontSize: '11.5px', color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }} title={info(d.c)}>{info(d.c) || ' '}</span>
          </span>
          <span style={{ flex: '0 0 auto', width: 26, textAlign: 'center' }}>{d.c.lang && d.c.lang !== 'fr' && <span style={{ fontSize: '9.5px', fontWeight: 800, background: '#EEF3FA', color: '#2E5E8C', borderRadius: 4, padding: '1px 4px' }}>{d.c.lang.toUpperCase()}</span>}</span>
          <button type="button" onClick={() => p.onOuvrir(d.idx)} style={{ flex: '0 0 auto', width: 64, border: `1px solid ${LIGNE}`, background: '#FBF9F5', borderRadius: 999, padding: '3px 0', fontSize: '11.5px', fontWeight: 700, cursor: 'pointer', fontFamily: 'inherit', color: '#232220' }}>Ouvrir</button>
        </div>
      ))}
      {l.length > MAX && <div style={{ fontSize: '12px', color: MUT, paddingTop: 4 }}>+ {l.length - MAX} autres dans la liste à gauche</div>}
    </div>
  )
  const arrive = (c: Candidate) => { const t = arriveeDossier(c); return t ? `arrivé ${ilYa(t, p.horloge)}` : '' }

  return (
    <div style={{ padding: '20px 24px 40px', maxWidth: 1560 }}>
      <h2 style={{ margin: 0, fontSize: 21, color: OR }}>✦ Nouveaux</h2>
      <p style={{ margin: '6px 0 16px', fontSize: '12.5px', color: MUT, maxWidth: '86ch', lineHeight: 1.5 }}>
        Les dossiers de la 1re étape que le premier e-mail (« {p.etape} ») n'a pas encore atteints. C'est le même e-mail que l'accusé
        automatique : dans la langue de chacun, avec les annexes de l'étape et le lien de son questionnaire. Un dossier quitte cette
        liste dès que l'e-mail part — d'ici ou de sa fiche.
      </p>
      {p.dossiers.length === 0 && (
        <div style={{ ...carte('rgba(26,102,41,.35)'), fontSize: '13px', fontWeight: 700, color: '#1A6629' }}>✓ Le premier e-mail est parti à tous les nouveaux.</div>
      )}
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(340px, 1fr))', gap: 14, alignItems: 'start' }}>
        {envoyer.length > 0 && (
          <div style={carte('rgba(184,134,43,.45)')}>
            <div style={{ fontSize: '13.5px', fontWeight: 800, color: '#7A5A1C' }}>{envoyer.length} à qui envoyer le 1er e-mail</div>
            <div style={{ fontSize: '11.5px', color: MUT, marginTop: 2 }}>
              Rien n'est encore parti{silence ? ` — dont ${silence} importé${silence > 1 ? 's' : ''} de Facebook sans accusé` : ''}. Vous verrez l'e-mail de chacun avant l'envoi.
            </div>
            {lignes(envoyer, (c) => [arrive(c), c.premierMail?.statut === 'echec' ? 'envoi échoué' : ''].filter(Boolean).join(' · '))}
            <button type="button" onClick={() => p.onEnvoyer(envoyer.map((d) => d.c))} style={bouton(true, OR)}>✉ Envoyer le 1er e-mail ({envoyer.length})</button>
          </div>
        )}
        {revenus.length > 0 && (
          <div style={carte('rgba(155,44,44,.3)')}>
            <div style={{ fontSize: '13.5px', fontWeight: 800, color: ROUGE }}>{revenus.length} e-mail{revenus.length > 1 ? 's' : ''} revenu{revenus.length > 1 ? 's' : ''} · adresse à corriger</div>
            <div style={{ fontSize: '11.5px', color: MUT, marginTop: 2 }}>L'adresse a été refusée. Corrigez-la dans la fiche (onglet Profil), puis renvoyez l'e-mail.</div>
            {lignes(revenus, (c) => [c.email, c.premierMail?.revenuAt ? `revenu le ${jjmm(c.premierMail.revenuAt)}` : '', c.premierMail?.motif ?? ''].filter(Boolean).join(' · '))}
            <button type="button" onClick={() => p.onOuvrir(revenus[0].idx)} style={bouton(false)}>Ouvrir le premier</button>
          </div>
        )}
        {sansAdresse.length > 0 && (
          <div style={carte(LIGNE)}>
            <div style={{ fontSize: '13.5px', fontWeight: 800, color: '#3A3833' }}>{sansAdresse.length} sans adresse e-mail</div>
            <div style={{ fontSize: '11.5px', color: MUT, marginTop: 2 }}>Appelez pour la demander ; une fois saisie dans la fiche, le dossier passe dans « à envoyer ».</div>
            {lignes(sansAdresse, (c) => [c.phone ? `📞 ${c.phone}` : 'pas de téléphone non plus', arrive(c)].filter(Boolean).join(' · '))}
            <button type="button" onClick={() => p.onOuvrir(sansAdresse[0].idx)} style={bouton(false)}>Ouvrir le premier</button>
          </div>
        )}
      </div>
    </div>
  )
}
