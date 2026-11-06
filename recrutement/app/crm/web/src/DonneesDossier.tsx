import { useEffect, useRef, useState } from 'react'
import { choixDocValeur, lireDocValeurs, retenirDocValeurs } from './api'
import { dateFr, effetDuDip } from './GenererDossier'
import FrDateInput from './FrDateInput'
import { associeDe } from './etatCivil'

/**
 * Fiche → Profil → « Dossier DIP et contrat » (client, 5 nov. 2026 : « toutes les données variables du
 * DIP concernant le candidat doivent être dans la fiche du candidat ; pareil pour le reste concernant la
 * marque dans le référentiel »). Les données PROPRES AU DOSSIER que l'identité de la fiche ne porte pas :
 * société du franchisé, comptabilité, apport, associé, remise du DIP, dates du contrat, prêt de la marque,
 * formateurs. Elles vivent dans `crm_doc_valeurs` (« retenues pour le candidat ») — le MÊME stockage que
 * la fenêtre Générer et l'assistant franchisé : ce qui est saisi ici y est repris, ce qui y est saisi
 * apparaît ici. Enregistré en quittant le champ ; vide = retiré (le document reprend alors son défaut).
 * Ce qui concerne la marque et le réseau (montants, redevances, marque…) vit dans Légal → Contrats →
 * Conditions du contrat ; le lieu (territoire, point de vente, CA) sur l'emplacement.
 */

type Champ = { k: string; l: string; ph?: string; long?: boolean; date?: boolean; si?: (v: Record<string, string>) => boolean; titre?: string }
type Groupe = { titre: string; champs: Champ[]; si?: (v: Record<string, string>) => boolean; bascule?: { k: string; l: string; defautOui: boolean } }

const constituee = (v: Record<string, string>) => (v.franchise_statut ?? '').trim().toLowerCase().startsWith('constitu')
const oui = (v: Record<string, string>, k: string, defautOui: boolean) => {
  const x = (v[k] ?? '').trim().toLowerCase()
  return x ? x !== 'non' : defautOui
}

export const GROUPES_DOSSIER: Groupe[] = [
  { titre: 'Société du franchisé', champs: [
    { k: 'franchise_denomination', l: 'Dénomination', ph: 'Atelier Tubize' },
    { k: 'franchise_forme', l: 'Forme', ph: 'société à responsabilité limitée' },
    { k: 'franchise_capital', l: 'Capital', ph: '5.000 €' },
    { k: 'franchise_bce', l: 'N° BCE', ph: '0123.456.789', si: constituee },
    { k: 'franchise_siege', l: 'Siège social', ph: 'Rue de la Station 1, 1480 Tubize', long: true },
    { k: 'franchise_representant', l: 'Représentant et qualité', ph: 'Monsieur Jean Dupont, en sa qualité de gérant', long: true },
  ] },
  { titre: 'Comptabilité', champs: [
    { k: 'fiduciaire_nom', l: 'Fiduciaire', ph: 'Nom du bureau' },
    { k: 'comptable_nom', l: 'Comptable', ph: 'Prénom et nom' },
    { k: 'comptable_contact', l: 'Contact du comptable', ph: 'Téléphone et e-mail', long: true },
  ] },
  { titre: 'Apport personnel (déclaration, annexe 15)', champs: [
    { k: 'apport_montant', l: 'Montant total', ph: '40.000 € (quarante mille euros)' },
    { k: 'apport_compte', l: 'Établissement des fonds', ph: 'Banque' },
    { k: 'apport_detail', l: 'Composition et origine', ph: 'Épargne personnelle 30.000 €, donation familiale 10.000 €', long: true },
  ] },
  { titre: 'Associé', bascule: { k: 'associe_contrat', l: 'Contrat d’associé', defautOui: true }, champs: [
    { k: 'associe', l: 'Associé', titre: 'Vide = le candidat lui-même (civilité, prénom et nom de la fiche)' },
    { k: 'associe_parts', l: 'Parts du capital (art. 22)', long: true },
  ] },
  { titre: 'Remise du DIP', champs: [
    { k: 'dip_numero', l: 'N° du DIP', ph: 'DIP-2026-1105-JD' },
    { k: 'date_signature_dip', l: 'Date de remise / signature', date: true },
    { k: 'lieu_remise', l: 'Lieu de la remise', ph: 'Corbais - Belgique' },
    { k: 'mode_remise', l: 'Mode de remise', ph: 'en main propre' },
  ] },
  { titre: 'Contrat de franchise', champs: [
    { k: 'date_contrat', l: 'Date du contrat', date: true, titre: 'Vide = la date du jour de la génération' },
    { k: 'date_effet', l: 'Date d’effet (art. 25)', date: true },
    { k: 'indexation_debut', l: 'Première indexation (art. 26.5)', ph: '1er janvier 2028' },
    { k: 'indexation_indice', l: 'Indice de référence (mois)', ph: 'décembre 2026' },
  ] },
  { titre: 'Prêt de la marque', bascule: { k: 'pacte_pret', l: 'Prêt de la marque (convention et pacte)', defautOui: false }, champs: [
    { k: 'preteur_texte', l: 'Prêteur', ph: 'Nom, adresse ou siège, n° BCE', long: true },
    { k: 'pret_montant', l: 'Montant', ph: '20.000 € (vingt mille euros)' },
    { k: 'pret_objet', l: 'Ce que le prêt finance', ph: 'l’aménagement du Point de Vente' },
    { k: 'pret_actions_franchiseur', l: 'Actions du Franchiseur' },
    { k: 'pacte_actions_franchise', l: 'Actions du Franchisé' },
    { k: 'pret_actionnaires', l: 'Actionnaires garants', long: true },
  ] },
]

/** Toutes les clés que ce bloc porte (lues par le tableau Données du Registre légal : source « Fiche »). */
export const CLES_DOSSIER = new Set([
  ...GROUPES_DOSSIER.flatMap((g) => [...g.champs.map((c) => c.k), ...(g.bascule ? [g.bascule.k] : [])]),
  ...Array.from({ length: 11 }, (_, i) => `formateur_${i + 1}`),
])

const BLOCS_FORMATION = ['Le réseau et la franchise', 'Emplacement et stratégie d’ouverture', 'Business plan et pilotage financier', 'Outils numériques',
  'Recrutement et accueil', 'Hygiène, sécurité, allergènes', 'Production technique', 'Vente, caisse, vitrine', 'Stage pratique', 'Mise en route de la boutique', 'Formation continue']

const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
const jourLong = (d: Date) => d.toLocaleDateString('fr-BE', { day: 'numeric', month: 'long', year: 'numeric' })
const vide = (v?: string) => !v || !v.trim() || /^\[.*\]$/.test(v.trim()) || /^[.…_\s]+$/.test(v.trim())

export default function DonneesDossier({ nom, gender, styleLbl, styleIn, accent, onAppMobile }: {
  nom: string
  gender?: string
  styleLbl: React.CSSProperties
  styleIn: React.CSSProperties
  accent: string
  /** Formateurs : désignés dans Suivi candidat franchisé → Application mobile (liens, e-mails). */
  onAppMobile?: () => void
}) {
  const [vals, setVals] = useState<Record<string, string>>({})
  const [lu, setLu] = useState(false)
  const [etat, setEtat] = useState<'' | 'ok' | 'err'>('')
  const [ouvert, setOuvert] = useState(false)
  // Les lieux de remise déjà utilisés (tous candidats) : la liste du champ « Lieu de la remise ».
  const [lieuxRemise, setLieuxRemise] = useState<string[]>([])
  useEffect(() => { void choixDocValeur('lieu_remise').then(setLieuxRemise) }, [])
  const courant = useRef(nom)
  // Ce qui est en base (pour n'écrire qu'une valeur qui a changé en quittant le champ).
  const enBase = useRef<Record<string, string>>({})
  useEffect(() => {
    courant.current = nom
    let vivant = true
    setLu(false); setVals({}); setEtat('')
    void lireDocValeurs(nom).then((v) => { if (vivant) { enBase.current = { ...v }; setVals(v); setLu(true) } })
    return () => { vivant = false }
  }, [nom])

  const ecrire = async (patch: Record<string, string>) => {
    const pour = courant.current
    const ok = await retenirDocValeurs(pour, patch)
    if (ok) for (const [k, v] of Object.entries(patch)) enBase.current[k] = v.trim()
    if (courant.current !== pour) return
    setEtat(ok ? 'ok' : 'err')
    if (ok) window.setTimeout(() => setEtat((e) => (e === 'ok' ? '' : e)), 1600)
  }
  const poser = (k: string, v: string) => setVals((x) => ({ ...x, [k]: v }))

  const remplis = GROUPES_DOSSIER.reduce((n, g) => n + g.champs.filter((c) => !vide(vals[c.k])).length, 0)
  const formateurs = BLOCS_FORMATION.map((b, i) => ({ b, n: i + 1, v: vals[`formateur_${i + 1}`] ?? '' })).filter((f) => !vide(f.v))

  const interrupteur = (on: boolean, k: string) => (
    <button type="button" role="switch" aria-checked={on} onClick={() => { const v = on ? 'non' : 'oui'; poser(k, v); void ecrire({ [k]: v }) }}
      style={{ width: 46, height: 27, borderRadius: 999, border: 'none', background: on ? accent : '#E6E0D8', position: 'relative', cursor: 'pointer', flex: '0 0 auto', padding: 0 }}>
      <span style={{ position: 'absolute', top: 3, left: on ? 22 : 3, width: 21, height: 21, borderRadius: 999, background: '#fff', boxShadow: '0 1px 3px rgba(0,0,0,.25)', transition: 'left .15s' }} />
    </button>
  )

  const champ = (c: Champ) => {
    const v = vals[c.k] ?? ''
    const placeholder = c.k === 'associe' ? (associeDe({ name: nom, gender }, 'fr') || c.ph) : c.ph
    if (c.date) {
      const d = dateFr(v)
      return (
        <div key={c.k}>
          <label style={styleLbl} title={c.titre}>{c.l}</label>
          <FrDateInput className="crm-in" style={styleIn} value={d ? iso(d) : ''} ariaLabel={c.l}
            onChange={(isoV) => {
              const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(isoV)
              const t = m ? jourLong(new Date(+m[1], +m[2] - 1, +m[3])) : ''
              if (t === v.trim()) return
              const patch: Record<string, string> = { [c.k]: t }
              // La date d'effet (art. 25) suit la remise du DIP + 31 jours, tant qu'elle n'a pas été choisie autrement.
              if (c.k === 'date_signature_dip') {
                const ef = (vals.date_effet ?? '').trim()
                if (!ef || !/\d/.test(ef) || ef === effetDuDip(v)) { const e = effetDuDip(t); if (e) patch.date_effet = e }
              }
              for (const [k2, v2] of Object.entries(patch)) poser(k2, v2)
              void ecrire(patch)
            }} />
          {v && !d && <div style={{ fontSize: 11, color: '#7A736A', marginTop: 3 }}>{v}</div>}
          {c.k === 'date_effet' && (() => {
            const e = effetDuDip(vals.date_signature_dip)
            if (!e) return null
            return v.trim() === e
              ? <div style={{ fontSize: 11, color: '#7A736A', marginTop: 3 }} title="Date de remise / signature du DIP + 31 jours (art. X.27 du Code de droit économique)">= remise du DIP + 31 jours</div>
              : <button type="button" onClick={() => { poser('date_effet', e); void ecrire({ date_effet: e }) }} title="Date de remise / signature du DIP + 31 jours (art. X.27)"
                  style={{ marginTop: 4, fontSize: 11, border: 'none', background: '#EDE7DE', color: '#1C1A17', borderRadius: 999, padding: '3px 7px', cursor: 'pointer', fontFamily: 'inherit' }}>↙ {e} (remise + 31 j)</button>
          })()}
        </div>
      )
    }
    return (
      <div key={c.k} style={c.long ? { gridColumn: '1 / -1' } : undefined}>
        <label style={styleLbl} title={c.titre}>{c.l}</label>
        <input className="crm-in" style={styleIn} value={vide(v) ? '' : v} placeholder={placeholder} maxLength={c.long ? 400 : 160}
          list={c.k === 'lieu_remise' ? 'fiche-lieux-remise' : undefined}
          onChange={(e) => poser(c.k, e.target.value)}
          onBlur={(e) => { const t = e.target.value.trim(); if (t !== (enBase.current[c.k] ?? '').trim()) void ecrire({ [c.k]: t }) }} />
        {c.k === 'lieu_remise' && (
          <datalist id="fiche-lieux-remise">
            {['Corbais - Belgique', ...lieuxRemise].filter((x, i, l) => l.indexOf(x) === i).map((x) => <option key={x} value={x} />)}
          </datalist>
        )}
      </div>
    )
  }

  return (
    <section style={{ marginTop: 22, border: '1px solid rgba(34,34,34,.12)', borderRadius: 12, background: '#fff' }}>
      <button type="button" onClick={() => setOuvert((o) => !o)}
        title="Données propres au dossier, reprises par le DIP, le contrat, le contrat d’associé, la convention de prêt et le pacte (les mêmes que la fenêtre Générer et l’assistant franchisé)"
        style={{ display: 'flex', alignItems: 'center', gap: 10, width: '100%', padding: '12px 14px', border: 'none', background: 'transparent', cursor: 'pointer', fontFamily: 'inherit', textAlign: 'left' }}>
        <span style={{ fontSize: 11, letterSpacing: '.12em', textTransform: 'uppercase', color: '#1C1A17', fontWeight: 600, flex: 1 }}>Dossier DIP et contrat</span>
        <span style={{ width: 96, flex: '0 0 auto', textAlign: 'center', fontSize: 11, fontWeight: 600, borderRadius: 999, padding: '3px 0', background: '#EDE7DE', color: '#5C5852' }}>
          {lu ? `${remplis} renseigné${remplis > 1 ? 's' : ''}` : 'lecture…'}
        </span>
        <span style={{ width: 70, flex: '0 0 auto', textAlign: 'right', fontSize: 11.5, fontWeight: 500, color: etat === 'err' ? '#B42318' : '#1A6629' }}>
          {etat === 'ok' ? '✓ Enregistré' : etat === 'err' ? '⚠ Échec' : ''}
        </span>
        <span style={{ color: '#7A736A', fontSize: 13, width: 14, flex: '0 0 auto' }}>{ouvert ? '▾' : '▸'}</span>
      </button>
      {ouvert && (
        <div style={{ padding: '0 14px 14px' }}>
          {!lu ? <div style={{ fontSize: 12.5, color: '#7A736A' }}>Lecture…</div> : GROUPES_DOSSIER.map((g) => {
            const on = g.bascule ? oui(vals, g.bascule.k, g.bascule.defautOui) : true
            return (
              <div key={g.titre} style={{ borderTop: '1px solid rgba(34,34,34,.1)', paddingTop: 12, marginTop: 12 }}>
                <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 8 }}>
                  <span style={{ fontSize: 12.5, fontWeight: 600, color: '#1C1A17', flex: 1 }}>{g.titre}</span>
                  {g.titre === 'Société du franchisé' && (
                    <span style={{ display: 'flex', gap: 4 }}>
                      {(['en formation', 'constituée'] as const).map((s) => {
                        const choisi = (s === 'constituée') === constituee(vals)
                        return (
                          <button key={s} type="button" onClick={() => { if (!choisi) { poser('franchise_statut', s); void ecrire({ franchise_statut: s }) } }}
                            style={{ border: 'none', borderRadius: 8, padding: '5px 10px', fontSize: 12, fontWeight: 500, cursor: 'pointer', fontFamily: 'inherit', background: choisi ? accent : '#EDE7DE', color: choisi ? '#fff' : '#1C1A17' }}>
                            {s === 'constituée' ? 'Constituée' : 'En formation'}
                          </button>
                        )
                      })}
                    </span>
                  )}
                  {g.bascule && <><span style={{ fontSize: 12, color: '#5C5852' }}>{g.bascule.l}</span>{interrupteur(on, g.bascule.k)}</>}
                </div>
                {on && (
                  <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(180px, 1fr))', gap: '10px 12px' }}>
                    {g.champs.filter((c) => !c.si || c.si(vals)).map(champ)}
                  </div>
                )}
              </div>
            )
          })}
          {lu && (
            <div style={{ borderTop: '1px solid rgba(34,34,34,.1)', paddingTop: 12, marginTop: 12 }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 6 }}>
                <span style={{ fontSize: 12.5, fontWeight: 600, color: '#1C1A17', flex: 1 }}>Formateurs (guide des formations)</span>
                {onAppMobile && <button type="button" onClick={onAppMobile} style={{ border: 'none', borderRadius: 8, padding: '5px 10px', fontSize: 12, fontWeight: 500, cursor: 'pointer', fontFamily: 'inherit', background: '#EDE7DE', color: '#1C1A17' }}>Application mobile ›</button>}
              </div>
              {formateurs.length === 0
                ? <div style={{ fontSize: 12.5, color: '#7A736A' }}>Aucun formateur désigné.</div>
                : formateurs.map((f) => (
                  <div key={f.n} style={{ display: 'flex', gap: 10, fontSize: 12.5, padding: '3px 0' }}>
                    <span style={{ width: 22, flex: '0 0 auto', color: '#7A736A' }}>{f.n}</span>
                    <span style={{ flex: 1, minWidth: 0, color: '#5C5852' }}>{f.b}</span>
                    <span style={{ fontWeight: 500, color: '#1C1A17' }}>{f.v}</span>
                  </div>
                ))}
            </div>
          )}
        </div>
      )}
    </section>
  )
}
