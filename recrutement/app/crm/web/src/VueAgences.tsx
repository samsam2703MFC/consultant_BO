/**
 * Développement → Agences (client, oct. 2026 : « une section agence — contact
 * avec agences immo et developers, récupérer via mail les infos, en faire des
 * newsletters pour les nouvelles localisations »). Même présentation que
 * Localisations : la liste au milieu, la fiche à droite (sous 1000 px la fiche
 * remplace la liste).
 *
 * Fiche d'une agence : ses contacts (ceux qui reçoivent la newsletter
 * « nouvelles localisations »), les biens qu'elle propose (proposé → à étudier
 * → visité → retenu / refusé ; « 🔎 Étudier » ouvre l'Étude de faisabilité sur
 * le bien, « ＋ Emplacement » l'assistant de création prérempli), et ses
 * e-mails — ceux que la relève range dans la Messagerie, rattachés par
 * l'adresse d'un contact ou le domaine de l'agence. Un e-mail reçu devient un
 * bien en un clic (adresse, CP, surface, loyer, prix, lien lus dans le texte).
 */
import { useEffect, useMemo, useState } from 'react'
import { EnvoiAgences, TrouverAgences } from './ProspectionAgences'
import {
  listAgences, lireAgence, creerAgence, majAgence, supprimerAgence, ajouterContactAgence, majContactAgence, retirerContactAgence,
  ajouterBien, majBien, retirerBien, ecrireAgence, agenceLue, localiserLieu,
  type Agence, type AgenceLigne, type AgenceFiche, type AgenceARattacher, type AgenceBien, type AgenceContact, type AgenceMail, type BienStatut, type AgenceType, type AgenceStatut, type Opportunity,
} from './api'
import NouvelEmplacement from './NouvelEmplacement'
import { SuiviAgence, badgeAccuse, badgeBrochure } from './SuiviEnvoi'
import { KINDS } from './Emplacements'

const MUT = '#7A736A'
const SEC = '#5C5852'
const LIGNE = 'rgba(34,34,34,.1)'
const ACCENT = '#8D1D2C'
const VERT = '#1A6629'

export const TYPES_AGENCE: Record<AgenceType, { label: string; bg: string; fg: string }> = {
  agence: { label: 'Agence', bg: '#EAF1FB', fg: '#1F4E8C' },
  promoteur: { label: 'Promoteur', bg: '#F1EAFB', fg: '#5B2C8C' },
  autre: { label: 'Autre', bg: '#EDE7DE', fg: SEC },
}
const STATUTS_AGENCE: Record<AgenceStatut, string> = { actif: 'Active', a_contacter: 'À contacter', pause: 'En pause' }
export const STATUTS_BIEN: Record<BienStatut, { label: string; bg: string; fg: string }> = {
  propose: { label: 'Proposé', bg: '#EDE7DE', fg: SEC },
  a_etudier: { label: 'À étudier', bg: '#FBEBD9', fg: '#A4520F' },
  visite: { label: 'Visité', bg: '#EAF1FB', fg: '#1F4E8C' },
  retenu: { label: 'Retenu', bg: '#E3F1E6', fg: VERT },
  refuse: { label: 'Refusé', bg: '#FBEAEA', fg: '#9B2C2C' },
}

const champ: React.CSSProperties = { width: '100%', boxSizing: 'border-box', border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '6px 9px', fontSize: '12.5px', fontFamily: 'inherit', background: '#fff', color: '#1C1A17' }
const bouton: React.CSSProperties = { border: '0.5px solid transparent', background: '#EDE7DE', color: '#1C1A17', borderRadius: 8, padding: '6px 11px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap' }
const boutonPlein: React.CSSProperties = { ...bouton, background: ACCENT, color: '#fff' }
const lien: React.CSSProperties = { border: 'none', background: 'none', color: ACCENT, cursor: 'pointer', padding: 0, fontSize: '12.5px', fontWeight: 400, fontFamily: 'inherit' }
const carte: React.CSSProperties = { background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 12, padding: '14px 16px' }
const kick: React.CSSProperties = { fontSize: '10.5px', letterSpacing: '.14em', textTransform: 'uppercase', color: MUT, fontWeight: 400, margin: 0 }
const badge = (bg: string, fg: string, w: number): React.CSSProperties => ({ display: 'inline-block', width: w, flex: '0 0 auto', boxSizing: 'border-box', textAlign: 'center', fontSize: '10.5px', fontWeight: 400, borderRadius: 6, padding: '3px 4px', background: bg, color: fg, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' })

const eur = (n: number | null) => (n == null ? '' : n.toLocaleString('fr-BE') + ' €')
const dateCourte = (s: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s); return m ? `${m[3]}/${m[2]}/${m[1].slice(2)}` : '' }
const nomContact = (c: Pick<AgenceContact, 'prenom' | 'nom' | 'email'>) => [c.prenom, c.nom].filter(Boolean).join(' ') || c.email

/** « 🔎 Étudier » un bien (fiche d'agence, tableau des biens) : le situe par son
 *  adresse / CP s'il n'a pas de position, le passe « à étudier » s'il était
 *  « proposé », et rend le point à ouvrir dans l'Étude de faisabilité. */
export async function etudierBien(b: AgenceBien, villeAgence = ''): Promise<{ lat: number; lng: number; bien?: AgenceBien } | null> {
  let { lat, lng } = b
  const maj: Partial<AgenceBien> = {}
  if (lat == null || lng == null) {
    const p = await localiserLieu({ city: b.ville || villeAgence, postalCode: b.cp, spot: b.adresse })
    if (!p) return null
    lat = p.lat; lng = p.lng; maj.lat = lat; maj.lng = lng
  }
  if (b.statut === 'propose') maj.statut = 'a_etudier'
  const r = Object.keys(maj).length ? await majBien(b.id, maj) : null
  return { lat, lng, bien: r?.d?.bien }
}

/** Ce qu'un e-mail d'agence dit d'un bien : adresse, CP, ville, surface, loyer, prix, lien. */
export function bienDepuisMail(objet: string, texte: string): Partial<AgenceBien> {
  const t = (objet + '\n' + texte).replace(/ /g, ' ')
  const nb = (s?: string) => { if (!s) return null; const n = parseInt(s.replace(/[ .’']/g, '').replace(/,\d{1,2}$/, ''), 10); return Number.isFinite(n) && n > 0 ? n : null }
  const cp = /\b([1-9]\d{3})\s+([A-ZÀ-Ý][A-Za-zÀ-ÿ'’-]+(?:[ -][A-ZÀ-Ý][A-Za-zÀ-ÿ'’-]+){0,3})/.exec(t)
  const surface = /(\d{2,5}(?:[.,]\d+)?)\s*(?:m²|m2|m\^2|mètres? carrés|vierkante meter)/i.exec(t)
  const loyer = /(?:loyer|huur(?:prijs)?|rent)[^\d€\n]{0,30}(\d[\d .’']*)\s*(?:€|eur)/i.exec(t) ?? /(\d[\d .’']*)\s*(?:€|eur)[^\n]{0,8}(?:\/|par|per)\s*(?:mois|maand|month)/i.exec(t)
  const prix = /(?:prix|vente|à vendre|koopprijs|te koop|price|reprise|cession|pas-de-porte)[^\d€\n]{0,30}(\d[\d .’']*)\s*(?:€|eur)/i.exec(t)
  const url = /https?:\/\/[^\s<>"')]+/i.exec(t)
  const adr = /\b((?:rue|avenue|av\.|chaussée|place|boulevard|bd|chemin|route|quai|galerie|square|straat|laan|steenweg|plein|markt)\s[^,\n]{2,60}?\s\d{1,4}[a-zA-Z]?)\b/i.exec(t)
    // les rues flamandes s'écrivent d'un mot (« Tiensesteenweg 212 », « Diestsestraat 48 »)
    ?? /\b([A-ZÀ-Ý][a-zà-ÿ'’-]*(?:straat|laan|steenweg|plein|markt|weg|dreef|lei|kaai|singel|vest|baan)\s\d{1,4}[a-zA-Z]?)\b/.exec(t)
  return {
    titre: objet.replace(/^(re|tr|fw|fwd)\s*:\s*/i, '').slice(0, 190),
    adresse: adr ? adr[1].trim() : '', cp: cp ? cp[1] : '', ville: cp ? cp[2].trim() : '',
    surface: nb(surface?.[1]), loyer: nb(loyer?.[1]), prix: nb(prix?.[1]), lien: url ? url[0].replace(/[.,;]+$/, '') : '',
  }
}

export default function VueAgences({ mapsKey, onEtudier, onNewsletter, detailMobile, onDetailMobile, ouvrir, onSel }: {
  mapsKey: string
  /** L'agence affichée (null = aucune) : l'adresse la suit (#/agences/12). */
  onSel?: (id: number | null) => void
  /** Une agence à ouvrir d'office (depuis le tableau des biens) ; `n` change à chaque demande. */
  ouvrir?: { id: number; n: number } | null
  /** Ouvre l'Étude de faisabilité sur ce point. */
  onEtudier: (lat: number, lng: number) => void
  /** Ouvre l'écran Newsletters (le type « Nos nouvelles localisations »). */
  onNewsletter: () => void
  detailMobile: boolean
  onDetailMobile: (v: boolean) => void
}) {
  const [liste, setListe] = useState<AgenceLigne[] | null>(null)
  const [aRattacher, setARattacher] = useState<AgenceARattacher[]>([])
  const [erreur, setErreur] = useState('')
  const [sel, setSel] = useState<number | null>(null)
  useEffect(() => { onSel?.(sel) }, [sel])   // eslint-disable-line react-hooks/exhaustive-deps
  const [fiche, setFiche] = useState<AgenceFiche | null>(null)
  const [nouvelle, setNouvelle] = useState<(Partial<Agence> & { contacts?: Partial<AgenceContact>[] }) | null>(null)
  const [filtre, setFiltre] = useState<'tous' | AgenceType | 'a_contacter'>('tous')
  const [cherche, setCherche] = useState('')
  const [voirRattacher, setVoirRattacher] = useState(true)
  const [flash, setFlash] = useState('')
  const [trouver, setTrouver] = useState(false)
  const [envoi, setEnvoi] = useState(false)

  const recharger = async () => {
    const r = await listAgences()
    if (!r.d) { setErreur(r.erreur); return }
    setErreur(''); setListe(r.d.agences); setARattacher(r.d.aRattacher)
  }
  useEffect(() => { void recharger() }, [])
  useEffect(() => { if (ouvrir) { setNouvelle(null); setSel(ouvrir.id); onDetailMobile(true) } }, [ouvrir])
  useEffect(() => {
    if (sel == null) { setFiche(null); return }
    let vivant = true
    void lireAgence(sel).then((r) => {
      if (!vivant) return
      setFiche(r.d)
      // ouvrir l'agence = lire ses e-mails (comme dans la Messagerie)
      if (r.d && r.d.mails.some((m) => !m.lu)) void agenceLue(sel).then(() => setListe((l) => l && l.map((a) => (a.id === sel ? { ...a, mails: { ...a.mails, nonLus: 0 } } : a))))
    })
    return () => { vivant = false }
  }, [sel])
  useEffect(() => { if (!flash) return; const t = window.setTimeout(() => setFlash(''), 4500); return () => window.clearTimeout(t) }, [flash])

  const t = cherche.trim().toLowerCase()
  const vue = useMemo(() => (liste ?? []).filter((a) => {
    if (filtre === 'a_contacter' ? a.statut !== 'a_contacter' : filtre !== 'tous' && a.type !== filtre) return false
    if (!t) return true
    return [a.nom, a.ville, a.zone, a.domaine, ...a.contacts.map((c) => nomContact(c) + ' ' + c.email)].join(' ').toLowerCase().includes(t)
  }), [liste, filtre, t])
  const compte = (f: typeof filtre) => (liste ?? []).filter((a) => (f === 'tous' ? true : f === 'a_contacter' ? a.statut === 'a_contacter' : a.type === f)).length

  const choisir = (id: number) => { setNouvelle(null); setSel(id); onDetailMobile(true) }
  const majFiche = (f: AgenceFiche) => {
    setFiche(f)
    setListe((l) => l && l.map((a) => (a.id === f.agence.id ? { ...a, ...f.agence, contacts: f.contacts,
      biens: f.biens.reduce<Partial<Record<BienStatut, number>>>((o, b) => ({ ...o, [b.statut]: (o[b.statut] ?? 0) + 1 }), {}) } : a)))
  }
  const creerDepuis = (r: AgenceARattacher) => {
    const base = (r.domaine || r.adresses[0]?.split('@')[1] || '').split('.')[0] || ''
    setSel(null)
    setNouvelle({ nom: base.replace(/[-_]+/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()), type: /promot|ontwikkel|develop|invest/i.test(r.domaine + r.objet) ? 'promoteur' : 'agence',
      site: r.domaine ? 'https://' + r.domaine : '', domaine: r.domaine, contacts: r.adresses.map((e) => ({ email: e })) })
    onDetailMobile(true)
  }

  const chip = (k: typeof filtre, l: string) => (
    <button key={k} type="button" onClick={() => setFiltre(k)} aria-pressed={filtre === k}
      style={{ ...bouton, padding: '4px 9px', fontSize: '12px', ...(filtre === k ? { background: ACCENT, color: '#fff' } : {}) }}>
      {l} <span style={{ opacity: .75, marginLeft: 3 }}>{compte(k)}</span>
    </button>
  )

  return (
    <div className={'crm-volets' + (detailMobile ? ' crm-volets-detail' : '')}>
      {trouver && <TrouverAgences onClose={() => setTrouver(false)} onCreees={(n) => { void recharger(); setFlash(`${n} fiche${n > 1 ? 's' : ''} d’agence créée${n > 1 ? 's' : ''}.`) }} />}
      {envoi && <EnvoiAgences onClose={() => { setEnvoi(false); void recharger() }} onEnvoye={(n) => setFlash(`E-mail envoyé à ${n} agence${n > 1 ? 's' : ''}.`)} />}
      <section className="crm-vliste" aria-label="Agences">
        <div style={{ padding: '14px 14px 10px', borderBottom: `1px solid ${LIGNE}` }}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 10, flexWrap: 'wrap', rowGap: 8 }}>
            <h1 style={{ margin: 0, fontSize: 18, fontWeight: 400 }} title="Agences immobilières et promoteurs : leurs contacts, les biens qu’ils proposent, les e-mails échangés">Agences</h1>
            <span style={{ fontSize: '12px', color: MUT }}>{liste?.length ?? ''}</span>
            <span style={{ marginLeft: 'auto', display: 'inline-flex', gap: 6, flexWrap: 'wrap', justifyContent: 'flex-end' }}>
              <button type="button" onClick={() => setTrouver(true)} style={{ ...bouton, padding: '5px 9px' }} title="Chercher les agences immobilières sur Google, commune par commune, et créer leurs fiches">🔎 Trouver</button>
              <button type="button" onClick={() => setEnvoi(true)} style={{ ...bouton, padding: '5px 9px' }} title="Un e-mail type (FR ou NL selon l’agence) avec la brochure « locaux recherchés » en PDF">✉ Envoi</button>
              <button type="button" onClick={onNewsletter} style={{ ...bouton, padding: '5px 9px' }} title="La newsletter « Nos nouvelles localisations » aux contacts des agences">Newsletter</button>
              <button type="button" onClick={() => { setSel(null); setNouvelle({ type: 'agence', statut: 'actif' }); onDetailMobile(true) }} style={{ ...boutonPlein, padding: '5px 10px' }}>＋ Agence</button>
            </span>
          </div>
          <input value={cherche} onChange={(e) => setCherche(e.target.value)} placeholder="🔍 Une agence, un contact, une ville…" aria-label="Chercher une agence"
            style={{ ...champ, background: '#FBF9F5', marginBottom: 8 }} />
          <div style={{ display: 'flex', gap: 5, flexWrap: 'wrap' }}>
            {chip('tous', 'Toutes')}{chip('agence', 'Agences')}{chip('promoteur', 'Promoteurs')}{chip('a_contacter', 'À contacter')}
          </div>
        </div>
        <div className="crm-vliste-corps">
          {aRattacher.length > 0 && (
            <div style={{ borderBottom: `1px solid ${LIGNE}`, background: '#FBF9F5' }}>
              <button type="button" onClick={() => setVoirRattacher((v) => !v)} aria-expanded={voirRattacher}
                style={{ width: '100%', border: 'none', background: 'transparent', textAlign: 'left', cursor: 'pointer', display: 'flex', alignItems: 'center', gap: 6, fontFamily: 'inherit', fontSize: '10.5px', fontWeight: 400, letterSpacing: '.12em', textTransform: 'uppercase', color: MUT, padding: '9px 14px 7px' }}
                title="Des e-mails reçus parlent d’immobilier mais leur expéditeur n’est ni un candidat ni une agence connue">
                <span>{voirRattacher ? '▾' : '▸'} E-mails à rattacher</span>
                <span style={badge('#FBEBD9', '#A4520F', 30)}>{aRattacher.length}</span>
              </button>
              {voirRattacher && aRattacher.map((r) => (
                <div key={r.cle} style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '7px 14px', borderTop: `1px solid ${LIGNE}` }}>
                  <span style={{ flex: '1 1 auto', minWidth: 0 }}>
                    <span style={{ display: 'block', fontSize: '12.5px', fontWeight: 400, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{r.domaine || r.adresses[0]}</span>
                    <span style={{ display: 'block', fontSize: '11px', color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }} title={r.adresses.join(', ')}>« {r.objet || 'sans objet'} » · {dateCourte(r.dernier)}</span>
                  </span>
                  <span style={{ width: 26, flex: '0 0 auto', textAlign: 'center', fontSize: '11px', color: SEC }} title={`${r.n} e-mail${r.n > 1 ? 's' : ''}`}>✉ {r.n}</span>
                  <button type="button" onClick={() => creerDepuis(r)} style={{ ...bouton, padding: '4px 8px', fontSize: '11.5px', flex: '0 0 auto' }}>＋ Créer</button>
                </div>
              ))}
            </div>
          )}
          {erreur && <div style={{ padding: 14, fontSize: '12.5px', color: '#9B2C2C' }}>Les agences n'ont pas pu être lues ({erreur}). <button type="button" style={lien} onClick={() => void recharger()}>Réessayer</button></div>}
          {liste === null && !erreur && <div style={{ padding: 18, fontSize: '12.5px', color: MUT }}>Lecture des agences…</div>}
          {liste && vue.length === 0 && <div style={{ padding: 18, fontSize: '12.5px', color: MUT }}>{liste.length ? 'Aucune agence ne correspond.' : 'Aucune agence.'}</div>}
          {vue.map((a) => {
            const nb = Object.values(a.biens).reduce<number>((s, n) => s + (n ?? 0), 0)
            const actifs = (a.biens.a_etudier ?? 0) + (a.biens.visite ?? 0)
            const ty = TYPES_AGENCE[a.type] ?? TYPES_AGENCE.autre
            return (
              <button key={a.id} type="button" onClick={() => choisir(a.id)} className={'crm-vit' + (sel === a.id ? ' crm-vit-on' : '')} aria-current={sel === a.id || undefined}>
                <span style={{ flex: '1 1 auto', minWidth: 0 }}>
                  <span style={{ display: 'block', fontSize: '13px', fontWeight: 400, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{a.nom}</span>
                  <span style={{ display: 'block', fontSize: '11.5px', color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
                    {[a.ville || a.zone, a.contacts.length ? `${a.contacts.length} contact${a.contacts.length > 1 ? 's' : ''}` : '', a.mails.dernier ? `✉ ${dateCourte(a.mails.dernier)}` : '', a.statut !== 'actif' ? STATUTS_AGENCE[a.statut] : ''].filter(Boolean).join(' · ')}
                  </span>
                </span>
                <span style={badge(ty.bg, ty.fg, 74)}>{ty.label}</span>
                <span style={{ width: 84, flex: '0 0 auto', textAlign: 'center' }}>{(() => {
                  const sv = a.suivi
                  if (!sv) return null
                  if (sv.ouvertures > 0) return <span style={badge('#E6F0E8', '#3F7A52', 84)} title={`Brochure ouverte ${sv.ouvertures} fois`}>Brochure {sv.ouvertures}×</span>
                  if (sv.luLe) return <span style={badge('#E6F0E8', '#3F7A52', 84)} title={`Accusé de lecture le ${dateCourte(sv.luLe)}`}>Lu</span>
                  return <span style={badge('#EDE7DE', SEC, 84)} title={`Écrit le ${dateCourte(sv.envoyeLe)} : pas d’accusé, brochure pas ouverte`}>Écrit {sv.envoyeLe.slice(8, 10)}/{sv.envoyeLe.slice(5, 7)}</span>
                })()}</span>
                <span style={{ width: 44, flex: '0 0 auto', textAlign: 'center' }} title={nb ? `${nb} bien${nb > 1 ? 's' : ''} proposé${nb > 1 ? 's' : ''}${actifs ? ` · ${actifs} à étudier ou visité${actifs > 1 ? 's' : ''}` : ''}` : 'Aucun bien'}>
                  {nb > 0 && <span style={badge(actifs ? '#FBEBD9' : '#EDE7DE', actifs ? '#A4520F' : SEC, 40)}>🏬 {nb}</span>}
                </span>
                <span style={{ width: 28, flex: '0 0 auto', textAlign: 'center' }}>
                  {a.mails.nonLus > 0 && <span title={`${a.mails.nonLus} e-mail${a.mails.nonLus > 1 ? 's' : ''} non lu${a.mails.nonLus > 1 ? 's' : ''}`} style={{ ...badge(ACCENT, '#fff', 24), padding: '2px 0' }}>{a.mails.nonLus}</span>}
                </span>
              </button>
            )
          })}
        </div>
      </section>
      <section className="crm-vdetail">
        {flash && <div style={{ position: 'sticky', top: 0, zIndex: 5, background: '#E3F1E6', color: VERT, fontSize: '12.5px', fontWeight: 400, padding: '8px 24px' }}>{flash}</div>}
        {nouvelle ? (
          <div style={{ padding: '20px 24px 40px', maxWidth: 820 }}>
            <button type="button" className="crm-vretour" onClick={() => { setNouvelle(null); onDetailMobile(false) }} style={{ ...lien, marginBottom: 10 }}>‹ Toutes les agences</button>
            <h2 style={{ margin: '0 0 14px', fontSize: 22 }}>Nouvelle agence</h2>
            <FormAgence init={nouvelle} contacts={nouvelle.contacts} onAnnuler={() => { setNouvelle(null); onDetailMobile(false) }}
              onEnregistrer={async (a, contacts) => {
                const r = await creerAgence({ ...a, contacts })
                if (!r.d) return r.erreur
                setNouvelle(null); await recharger(); setSel(r.d.agence.id); setFlash(`Agence « ${r.d.agence.nom} » créée.`)
                return ''
              }} />
          </div>
        ) : fiche && sel === fiche.agence.id ? (
          <FicheAgence f={fiche} mapsKey={mapsKey} onMaj={majFiche} onFlash={setFlash} onEtudier={onEtudier}
            onRetour={() => { setSel(null); onDetailMobile(false) }}
            onSupprimee={() => { setSel(null); setFiche(null); onDetailMobile(false); void recharger() }} />
        ) : sel != null ? (
          <div style={{ padding: 24, fontSize: '13px', color: MUT }}>Lecture de l'agence…</div>
        ) : (
          <div style={{ padding: 24, fontSize: '13px', color: MUT }}>Aucune agence sélectionnée.</div>
        )}
      </section>
    </div>
  )
}

function FormAgence({ init, contacts, onEnregistrer, onAnnuler }: {
  init: Partial<Agence>
  /** Les contacts proposés avec une agence née d'e-mails reçus. */
  contacts?: Partial<AgenceContact>[]
  onEnregistrer: (a: Partial<Agence>, contacts?: Partial<AgenceContact>[]) => Promise<string>
  onAnnuler: () => void
}) {
  const [a, setA] = useState<Partial<Agence>>({ type: 'agence', statut: 'actif', ...init })
  const [garder, setGarder] = useState<boolean[]>((contacts ?? []).map(() => true))
  const [err, setErr] = useState('')
  const [occupe, setOccupe] = useState(false)
  const set = (p: Partial<Agence>) => setA((x) => ({ ...x, ...p }))
  const ch = (k: keyof Agence, label: string, ph = '', w = '1 1 220px') => (
    <label style={{ flex: w, minWidth: 0, display: 'block' }}>
      <span style={{ display: 'block', fontSize: '11.5px', color: SEC, fontWeight: 400, marginBottom: 3 }}>{label}</span>
      <input value={String(a[k] ?? '')} onChange={(e) => set({ [k]: e.target.value } as Partial<Agence>)} placeholder={ph} style={champ} />
    </label>
  )
  return (
    <div style={{ ...carte, display: 'grid', gap: 12 }}>
      <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
        {ch('nom', 'Nom', 'Immo Centre', '2 1 260px')}
        <label style={{ flex: '1 1 150px' }}>
          <span style={{ display: 'block', fontSize: '11.5px', color: SEC, fontWeight: 400, marginBottom: 3 }}>Type</span>
          <select value={a.type} onChange={(e) => set({ type: e.target.value as AgenceType })} style={champ}>
            {(Object.keys(TYPES_AGENCE) as AgenceType[]).map((k) => <option key={k} value={k}>{TYPES_AGENCE[k].label}</option>)}
          </select>
        </label>
        <label style={{ flex: '1 1 150px' }}>
          <span style={{ display: 'block', fontSize: '11.5px', color: SEC, fontWeight: 400, marginBottom: 3 }}>Statut</span>
          <select value={a.statut} onChange={(e) => set({ statut: e.target.value as AgenceStatut })} style={champ}>
            {(Object.keys(STATUTS_AGENCE) as AgenceStatut[]).map((k) => <option key={k} value={k}>{STATUTS_AGENCE[k]}</option>)}
          </select>
        </label>
      </div>
      <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
        {ch('site', 'Site', 'https://…')}{ch('email', 'E-mail général', 'info@…')}{ch('telephone', 'Téléphone', '+32…', '1 1 150px')}
      </div>
      <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
        {ch('adresse', 'Adresse', 'Rue…', '2 1 240px')}{ch('cp', 'CP', '1480', '0 0 90px')}{ch('ville', 'Ville', 'Tubize', '1 1 150px')}
      </div>
      <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
        {ch('zone', 'Zone couverte', 'Brabant wallon, Hainaut…', '2 1 260px')}
        <label style={{ flex: '1 1 160px' }} title="Les e-mails reçus de ce domaine rejoignent la fiche ; déduit du site ou de l’e-mail général s’il est vide">
          <span style={{ display: 'block', fontSize: '11.5px', color: SEC, fontWeight: 400, marginBottom: 3 }}>Domaine des e-mails</span>
          <input value={a.domaine ?? ''} onChange={(e) => set({ domaine: e.target.value })} placeholder="immo-centre.be" style={champ} />
        </label>
      </div>
      <label style={{ display: 'block' }}>
        <span style={{ display: 'block', fontSize: '11.5px', color: SEC, fontWeight: 400, marginBottom: 3 }}>Notes</span>
        <textarea value={a.notes ?? ''} onChange={(e) => set({ notes: e.target.value })} rows={3} style={{ ...champ, resize: 'vertical' }} />
      </label>
      {!!contacts?.length && (
        <div>
          <p style={{ ...kick, marginBottom: 6 }}>Contacts trouvés dans les e-mails</p>
          {contacts.map((c, i) => (
            <label key={i} style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: '12.5px', padding: '3px 0' }}>
              <input type="checkbox" checked={garder[i]} onChange={(e) => setGarder((g) => g.map((x, j) => (j === i ? e.target.checked : x)))} />
              {c.email}
            </label>
          ))}
        </div>
      )}
      {err && <div style={{ fontSize: '12.5px', color: '#9B2C2C' }}>⚠ {err}</div>}
      <div style={{ display: 'flex', gap: 8, justifyContent: 'flex-end' }}>
        <button type="button" onClick={onAnnuler} style={bouton}>Annuler</button>
        <button type="button" disabled={occupe || !String(a.nom ?? '').trim()} style={{ ...boutonPlein, opacity: occupe || !String(a.nom ?? '').trim() ? .5 : 1 }}
          title={!String(a.nom ?? '').trim() ? 'Le nom de l’agence est requis' : undefined}
          onClick={async () => {
            setOccupe(true); setErr('')
            const e = await onEnregistrer(a, contacts?.filter((_, i) => garder[i]))
            setOccupe(false); if (e) setErr(e)
          }}>{occupe ? 'Enregistrement…' : 'Enregistrer'}</button>
      </div>
    </div>
  )
}

function FicheAgence({ f, mapsKey, onMaj, onFlash, onEtudier, onRetour, onSupprimee }: {
  f: AgenceFiche; mapsKey: string
  onMaj: (f: AgenceFiche) => void
  onFlash: (t: string) => void
  onEtudier: (lat: number, lng: number) => void
  onRetour: () => void
  onSupprimee: () => void
}) {
  const a = f.agence
  const [edit, setEdit] = useState(false)
  const [ecrire, setEcrire] = useState(false)
  const [bienForm, setBienForm] = useState<Partial<AgenceBien> | null>(null)
  const [contactForm, setContactForm] = useState<Partial<AgenceContact> | null>(null)
  const avecSuivi = f.contacts.some((c) => c.suivi)
  const [ouvert, setOuvert] = useState<number | null>(null)
  const [emplacementPour, setEmplacementPour] = useState<AgenceBien | null>(null)
  const [occupe, setOccupe] = useState('')
  const ty = TYPES_AGENCE[a.type] ?? TYPES_AGENCE.autre
  const relire = async () => { const r = await lireAgence(a.id); if (r.d) onMaj(r.d) }
  useEffect(() => { setEdit(false); setEcrire(false); setBienForm(null); setContactForm(null); setOuvert(null) }, [a.id])

  const majUnBien = (b: AgenceBien) => onMaj({ ...f, biens: f.biens.map((x) => (x.id === b.id ? b : x)) })
  const etudier = async (b: AgenceBien) => {
    setOccupe('etude' + b.id)
    const r = await etudierBien(b, a.ville)
    setOccupe('')
    if (!r) { window.alert('Ce bien n’a pas pu être situé : ajoutez son code postal ou sa ville.'); return }
    if (r.bien) majUnBien(r.bien)
    onEtudier(r.lat, r.lng)
  }

  return (
    <div className="crm-ens" style={{ padding: '20px 24px 40px' }}>
      <button type="button" className="crm-vretour" onClick={onRetour} style={{ ...lien, marginBottom: 10 }}>‹ Toutes les agences</button>
      <div style={{ display: 'flex', alignItems: 'flex-start', gap: 12, flexWrap: 'wrap', marginBottom: 16 }}>
        <div style={{ flex: '1 1 280px', minWidth: 0 }}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexWrap: 'wrap' }}>
            <h2 style={{ margin: 0, fontSize: 22 }}>{a.nom}</h2>
            <span style={badge(ty.bg, ty.fg, 80)}>{ty.label}</span>
            {a.statut !== 'actif' && <span style={badge('#FBEBD9', '#A4520F', 90)}>{STATUTS_AGENCE[a.statut]}</span>}
          </div>
          <div style={{ fontSize: '12.5px', color: MUT, marginTop: 4, display: 'flex', gap: 10, flexWrap: 'wrap' }}>
            {[a.adresse, [a.cp, a.ville].filter(Boolean).join(' ')].filter(Boolean).join(', ') && <span>📍 {[a.adresse, [a.cp, a.ville].filter(Boolean).join(' ')].filter(Boolean).join(', ')}</span>}
            {a.zone && <span title="Zone couverte">🗺 {a.zone}</span>}
            {a.site && <a href={a.site} target="_blank" rel="noopener noreferrer" style={{ color: ACCENT }}>{a.site.replace(/^https?:\/\/(www\.)?/, '').replace(/\/$/, '')} ↗</a>}
            {a.telephone && <a href={`tel:${a.telephone.replace(/\s/g, '')}`} style={{ color: ACCENT }}>📞 {a.telephone}</a>}
            {a.email && <span>✉ {a.email}</span>}
          </div>
        </div>
        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
          <button type="button" onClick={() => setEcrire(true)} style={boutonPlein} disabled={!f.contacts.some((c) => c.email)}
            title={f.contacts.some((c) => c.email) ? 'Un e-mail à un ou plusieurs contacts' : 'Ajoutez d’abord un contact avec une adresse e-mail'}>✉ Écrire</button>
          <button type="button" onClick={() => setEdit((v) => !v)} style={bouton}>✎ Modifier</button>
          <button type="button" style={bouton} title="Supprimer l’agence, ses contacts et ses biens (les e-mails restent dans la Messagerie)"
            onClick={async () => {
              if (!window.confirm(`Supprimer « ${a.nom} », ses ${f.contacts.length} contact(s) et ses ${f.biens.length} bien(s) ? Les e-mails restent dans la Messagerie.`)) return
              await supprimerAgence(a.id); onSupprimee()
            }}>🗑</button>
        </div>
      </div>
      {a.notes && !edit && <div style={{ ...carte, marginBottom: 12, fontSize: '12.5px', color: SEC, whiteSpace: 'pre-wrap' }}>{a.notes}</div>}
      {edit && (
        <div style={{ marginBottom: 14 }}>
          <FormAgence init={a} onAnnuler={() => setEdit(false)} onEnregistrer={async (x) => {
            const r = await majAgence(a.id, { nom: x.nom, type: x.type, statut: x.statut, site: x.site, domaine: x.domaine, email: x.email, telephone: x.telephone, adresse: x.adresse, cp: x.cp, ville: x.ville, zone: x.zone, notes: x.notes })
            if (!r.d) return r.erreur
            onMaj(r.d); setEdit(false); onFlash('Agence enregistrée.'); return ''
          }} />
        </div>
      )}

      <div className="crm-ag-grille" style={{ display: 'grid', gridTemplateColumns: 'minmax(0, 1fr)', gap: 14 }}>
        {/* Biens proposés */}
        <div style={carte}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 8 }}>
            <p style={kick} title="Les locaux proposés par l’agence : proposé → à étudier → visité → retenu ou refusé">Biens proposés · {f.biens.length}</p>
            <button type="button" onClick={() => setBienForm({ statut: 'propose', cp: a.cp, ville: a.ville })} style={{ ...bouton, marginLeft: 'auto', padding: '4px 9px', fontSize: '12px' }}>＋ Bien</button>
          </div>
          {bienForm && <FormBien init={bienForm} contacts={f.contacts} onAnnuler={() => setBienForm(null)} onEnregistrer={async (b) => {
            const r = b.id ? await majBien(b.id, b) : await ajouterBien(a.id, b)
            if (!r.d) return r.erreur
            setBienForm(null); await relire(); onFlash(b.id ? 'Bien enregistré.' : 'Bien ajouté.'); return ''
          }} />}
          {f.biens.length === 0 && !bienForm && <div style={{ fontSize: '12.5px', color: MUT }}>Aucun bien.</div>}
          {f.biens.map((b) => {
            const st = STATUTS_BIEN[b.statut] ?? STATUTS_BIEN.propose
            return (
              <div key={b.id} className="crm-ag-bien" style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '8px 0', borderTop: `1px solid ${LIGNE}`, fontSize: '12.5px' }}>
                <select value={b.statut} aria-label="Statut du bien" onChange={async (e) => { const r = await majBien(b.id, { statut: e.target.value as BienStatut }); if (r.d) majUnBien(r.d.bien) }}
                  style={{ ...champ, width: 104, flex: '0 0 auto', padding: '4px 6px', background: st.bg, color: st.fg, fontWeight: 400, border: '0.5px solid transparent', borderRadius: 8, fontSize: '11.5px' }}>
                  {(Object.keys(STATUTS_BIEN) as BienStatut[]).map((k) => <option key={k} value={k}>{STATUTS_BIEN[k].label}</option>)}
                </select>
                <span style={{ flex: '1 1 auto', minWidth: 0 }}>
                  <span style={{ display: 'block', fontWeight: 400, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{b.titre || b.adresse || [b.cp, b.ville].join(' ')}</span>
                  <span style={{ display: 'block', fontSize: '11.5px', color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
                    {[b.titre ? b.adresse : '', [b.cp, b.ville].filter(Boolean).join(' '), b.oppId ? '📍 emplacement créé' : ''].filter(Boolean).join(' · ')}
                  </span>
                </span>
                <span className="crm-ag-num" style={{ width: 58, flex: '0 0 auto', textAlign: 'right', color: SEC }} title="Surface">{b.surface ? `${b.surface} m²` : ''}</span>
                <span className="crm-ag-num" style={{ width: 96, flex: '0 0 auto', textAlign: 'right', color: SEC }} title={b.loyer ? `Loyer ${eur(b.loyer)} par mois${b.prix ? ` · prix ${eur(b.prix)}` : ''}` : b.prix ? `Prix ${eur(b.prix)}` : ''}>{b.loyer ? `${eur(b.loyer)}/mois` : b.prix ? eur(b.prix) : ''}</span>
                <span className="crm-ag-actions" style={{ display: 'inline-flex', gap: 4, flex: '0 0 auto' }}>
                  <button type="button" onClick={() => void etudier(b)} disabled={occupe === 'etude' + b.id} style={{ ...bouton, padding: '4px 8px', fontSize: '11.5px' }}
                    title="Étude de faisabilité sur ce bien : ménages, concurrence, CA estimé">{occupe === 'etude' + b.id ? '…' : '🔎 Étudier'}</button>
                  {!b.oppId && <button type="button" onClick={() => setEmplacementPour(b)} style={{ ...bouton, padding: '4px 8px', fontSize: '11.5px' }} title="Créer l’emplacement à partir de ce bien">＋ Emplacement</button>}
                  {b.lien && <a href={b.lien} target="_blank" rel="noopener noreferrer" style={{ ...bouton, padding: '4px 8px', fontSize: '11.5px', textDecoration: 'none' }} title="L’annonce">↗</a>}
                  <button type="button" onClick={() => setBienForm(b)} style={{ ...bouton, padding: '4px 8px', fontSize: '11.5px' }} title="Modifier">✎</button>
                  <button type="button" style={{ ...bouton, padding: '4px 8px', fontSize: '11.5px' }} title="Retirer le bien"
                    onClick={async () => { if (!window.confirm('Retirer ce bien ?')) return; await retirerBien(b.id); onMaj({ ...f, biens: f.biens.filter((x) => x.id !== b.id) }) }}>✕</button>
                </span>
              </div>
            )
          })}
        </div>

        <SuiviAgence contacts={f.contacts} evts={f.suivi ?? []} mails={f.mails} carte={carte} kick={kick} />

        {/* Contacts */}
        <div style={carte}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginBottom: 8 }}>
            <p style={kick} title="Les personnes de l’agence ; elles reçoivent la newsletter « Nos nouvelles localisations » sauf « Ne reçoit pas » ou désinscription">Contacts · {f.contacts.length}</p>
            <button type="button" onClick={() => setContactForm({ lang: 'fr' })} style={{ ...bouton, marginLeft: 'auto', padding: '4px 9px', fontSize: '12px' }}>＋ Contact</button>
          </div>
          {contactForm && <FormContact init={contactForm} onAnnuler={() => setContactForm(null)} onEnregistrer={async (c) => {
            const r = c.id ? await majContactAgence(c.id, c) : await ajouterContactAgence(a.id, c)
            if (!r.d) return r.erreur
            setContactForm(null); await relire(); return ''
          }} />}
          {f.contacts.length === 0 && !contactForm && <div style={{ fontSize: '12.5px', color: MUT }}>Aucun contact.</div>}
          {f.contacts.map((c) => (
            <div key={c.id} className="crm-ag-contact" style={{ display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: 10, rowGap: 6, padding: '7px 0', borderTop: `1px solid ${LIGNE}`, fontSize: '12.5px' }}>
              <span style={{ flex: '1 1 160px', minWidth: 0 }}>
                <span style={{ display: 'block', fontWeight: 400, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{nomContact(c)}</span>
                {c.fonction && <span style={{ display: 'block', fontSize: '11.5px', color: MUT }}>{c.fonction}</span>}
              </span>
              <span className="crm-ag-mail" style={{ width: 200, flex: '0 0 auto', color: SEC, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }} title={c.email}>{c.email || <span style={{ color: '#A4520F' }}>sans e-mail</span>}</span>
              <span className="crm-ag-tel" style={{ width: 120, flex: '0 0 auto', whiteSpace: 'nowrap' }}>{c.telephone && <a href={`tel:${c.telephone.replace(/\s/g, '')}`} style={{ color: ACCENT }}>{c.telephone}</a>}</span>
              <span style={badge('#EDE7DE', SEC, 32)}>{c.lang.toUpperCase()}</span>
              <span style={{ width: 112, flex: '0 0 auto' }}>
                {c.nlStop ? <span style={badge('#FBEAEA', '#9B2C2C', 112)} title={`Désinscrit le ${dateCourte(c.nlStop)} — lui seul peut revenir`}>Désabonné</span>
                  : <button type="button" style={{ ...badge(c.nlChoix === 'non' ? '#EDE7DE' : '#E3F1E6', c.nlChoix === 'non' ? SEC : VERT, 112), border: 'none', cursor: 'pointer', fontFamily: 'inherit' }}
                    title="Newsletter « Nos nouvelles localisations » — cliquer pour changer"
                    onClick={async () => { const r = await majContactAgence(c.id, { nlChoix: c.nlChoix === 'non' ? '' : 'non' }); if (r.d) onMaj({ ...f, contacts: f.contacts.map((x) => (x.id === c.id ? r.d!.contact : x)) }) }}>
                    {c.nlChoix === 'non' ? 'Ne reçoit pas' : '✉ Reçoit'}
                  </button>}
              </span>
              <span style={{ display: 'inline-flex', gap: 4, flex: '0 0 auto' }}>
                <button type="button" onClick={() => setContactForm(c)} style={{ ...bouton, padding: '4px 8px', fontSize: '11.5px' }} title="Modifier">✎</button>
                <button type="button" style={{ ...bouton, padding: '4px 8px', fontSize: '11.5px' }} title="Retirer le contact"
                  onClick={async () => { if (!window.confirm(`Retirer ${nomContact(c)} ?`)) return; await retirerContactAgence(c.id); onMaj({ ...f, contacts: f.contacts.filter((x) => x.id !== c.id) }) }}>✕</button>
              </span>
              {avecSuivi && (() => { const x = badgeAccuse(c.suivi), y = badgeBrochure(c.suivi); return (
                <span className="crm-ag-suivi-l" style={{ flex: '1 0 100%', display: 'flex', gap: 10, alignItems: 'center', fontSize: '11.5px', color: MUT }}>
                  <span style={{ width: 96, flex: '0 0 auto' }}>{c.suivi ? `Écrit le ${c.suivi.envoyeLe.slice(8, 10)}/${c.suivi.envoyeLe.slice(5, 7)}` : 'Pas écrit'}</span>
                  <span style={badge(x.bg, x.c, 118)} title={x.tip}>{x.texte}</span>
                  <span style={badge(y.bg, y.c, 150)} title={y.tip}>{y.texte}</span>
                </span>) })()}
            </div>
          ))}
        </div>

        {/* E-mails */}
        <div style={carte}>
          <p style={{ ...kick, marginBottom: 8 }} title={`Les e-mails échangés avec ${a.domaine ? `le domaine ${a.domaine} et ` : ''}les adresses des contacts — relevés par la Messagerie`}>E-mails · {f.mails.length}</p>
          {f.mails.length === 0 && <div style={{ fontSize: '12.5px', color: MUT }}>{a.domaine || f.contacts.some((c) => c.email) ? 'Aucun e-mail échangé.' : 'Ajoutez un contact avec son adresse e-mail (ou le domaine de l’agence) pour retrouver ses e-mails.'}</div>}
          {f.mails.map((m) => <LigneMail key={m.id} m={m} ouvert={ouvert === m.id} onOuvrir={() => setOuvert(ouvert === m.id ? null : m.id)}
            onBien={() => { setBienForm({ ...bienDepuisMail(m.objet, m.texte), statut: 'propose', msgId: m.id, contactId: f.contacts.find((c) => c.email && c.email.toLowerCase() === m.de.toLowerCase())?.id ?? null }); window.scrollTo({ top: 0 }) }} />)}
        </div>
      </div>

      {ecrire && <EcrireAgence f={f} onClose={() => setEcrire(false)} onEnvoye={(n, fiche) => { setEcrire(false); if (fiche) onMaj(fiche); onFlash(`E-mail envoyé à ${n} contact${n > 1 ? 's' : ''}.`) }} />}
      {emplacementPour && (
        <NouvelEmplacement kinds={KINDS} mapsKey={mapsKey} onClose={() => setEmplacementPour(null)}
          initial={{ city: emplacementPour.ville || a.ville, postalCode: emplacementPour.cp, spot: emplacementPour.adresse, surface: emplacementPour.surface ? String(emplacementPour.surface) : '',
            lat: emplacementPour.lat, lng: emplacementPour.lng } as Partial<Opportunity>}
          onCree={async (id) => {
            const r = await majBien(emplacementPour.id, { oppId: id, statut: 'retenu' })
            if (r.d) majUnBien(r.d.bien)
            onFlash('Emplacement créé depuis le bien — le bien passe en « Retenu ».')
          }} />
      )}
    </div>
  )
}

function LigneMail({ m, ouvert, onOuvrir, onBien }: { m: AgenceMail; ouvert: boolean; onOuvrir: () => void; onBien: () => void }) {
  const entrant = m.sens === 'entrant'
  return (
    <div style={{ borderTop: `1px solid ${LIGNE}`, padding: '7px 0' }}>
      <button type="button" onClick={onOuvrir} aria-expanded={ouvert}
        style={{ width: '100%', display: 'flex', alignItems: 'center', gap: 10, border: 'none', background: 'none', padding: 0, cursor: 'pointer', textAlign: 'left', fontFamily: 'inherit', color: '#1C1A17' }}>
        <span style={badge(entrant ? '#EAF1FB' : '#EDE7DE', entrant ? '#1F4E8C' : SEC, 60)}>{entrant ? '↘ Reçu' : '↗ Envoyé'}</span>
        <span style={{ flex: '1 1 auto', minWidth: 0 }}>
          <span style={{ display: 'block', fontSize: '12.5px', fontWeight: !m.lu ? 400 : 400, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{m.objet || '(sans objet)'}</span>
          <span style={{ display: 'block', fontSize: '11px', color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{entrant ? m.de : `à ${m.a}${m.par ? ` · ${m.par}` : ''}`}{m.statut === 'echec' ? ` · ⚠ non parti${m.erreur ? ` (${m.erreur})` : ''}` : ''}</span>
        </span>
        <span style={{ width: 58, flex: '0 0 auto', textAlign: 'right', fontSize: '11px', color: MUT }}>{dateCourte(m.le)}</span>
      </button>
      {ouvert && (
        <div style={{ marginTop: 8, padding: '10px 12px', background: '#FBF9F5', borderRadius: 8 }}>
          <div style={{ fontSize: '12.5px', whiteSpace: 'pre-wrap', lineHeight: 1.5, maxHeight: 360, overflowY: 'auto' }}>{m.texte || '(vide)'}</div>
          {entrant && <div style={{ marginTop: 8 }}><button type="button" onClick={onBien} style={bouton} title="Lire l’adresse, la surface, le loyer et le lien dans cet e-mail">＋ En faire un bien</button></div>}
        </div>
      )}
    </div>
  )
}

function FormBien({ init, contacts, onEnregistrer, onAnnuler }: { init: Partial<AgenceBien>; contacts: AgenceContact[]; onEnregistrer: (b: Partial<AgenceBien>) => Promise<string>; onAnnuler: () => void }) {
  const [b, setB] = useState<Partial<AgenceBien>>(init)
  const [err, setErr] = useState('')
  const [occupe, setOccupe] = useState(false)
  useEffect(() => setB(init), [init])
  const set = (p: Partial<AgenceBien>) => setB((x) => ({ ...x, ...p }))
  const ch = (k: keyof AgenceBien, label: string, ph = '', w = '1 1 200px', num = false) => (
    <label style={{ flex: w, minWidth: 0, display: 'block' }}>
      <span style={{ display: 'block', fontSize: '11.5px', color: SEC, fontWeight: 400, marginBottom: 3 }}>{label}</span>
      <input value={b[k] == null ? '' : String(b[k])} inputMode={num ? 'numeric' : undefined} placeholder={ph}
        onChange={(e) => set({ [k]: num ? (e.target.value.replace(/[^\d]/g, '') ? Number(e.target.value.replace(/[^\d]/g, '')) : null) : e.target.value } as Partial<AgenceBien>)} style={champ} />
    </label>
  )
  return (
    <div style={{ background: '#FBF9F5', borderRadius: 12, padding: 12, margin: '4px 0 10px', display: 'grid', gap: 10 }}>
      {b.msgId && <div style={{ fontSize: '11.5px', color: SEC }}>↙ Lu dans l'e-mail — à vérifier avant d'enregistrer</div>}
      <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>{ch('titre', 'Titre', 'Rez commercial, vitrine…', '2 1 260px')}{ch('lien', 'Lien de l’annonce', 'https://…')}</div>
      <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>{ch('adresse', 'Adresse', 'Rue…', '2 1 220px')}{ch('cp', 'CP', '1480', '0 0 80px')}{ch('ville', 'Ville', '', '1 1 140px')}</div>
      <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
        {ch('surface', 'Surface (m²)', '120', '1 1 110px', true)}{ch('loyer', 'Loyer (€ / mois)', '1850', '1 1 120px', true)}{ch('prix', 'Prix / reprise (€)', '', '1 1 120px', true)}
        <label style={{ flex: '1 1 160px' }}>
          <span style={{ display: 'block', fontSize: '11.5px', color: SEC, fontWeight: 400, marginBottom: 3 }}>Proposé par</span>
          <select value={b.contactId ?? ''} onChange={(e) => set({ contactId: e.target.value ? Number(e.target.value) : null })} style={champ}>
            <option value="">—</option>
            {contacts.map((c) => <option key={c.id} value={c.id}>{nomContact(c)}</option>)}
          </select>
        </label>
      </div>
      <label style={{ display: 'block' }}>
        <span style={{ display: 'block', fontSize: '11.5px', color: SEC, fontWeight: 400, marginBottom: 3 }}>Notes</span>
        <textarea value={b.notes ?? ''} onChange={(e) => set({ notes: e.target.value })} rows={2} style={{ ...champ, resize: 'vertical' }} />
      </label>
      {err && <div style={{ fontSize: '12.5px', color: '#9B2C2C' }}>⚠ {err}</div>}
      <div style={{ display: 'flex', gap: 8, justifyContent: 'flex-end' }}>
        <button type="button" onClick={onAnnuler} style={bouton}>Annuler</button>
        <button type="button" disabled={occupe} style={boutonPlein} onClick={async () => { setOccupe(true); setErr(''); const e = await onEnregistrer(b); setOccupe(false); if (e) setErr(e) }}>{occupe ? '…' : b.id ? 'Enregistrer' : 'Ajouter le bien'}</button>
      </div>
    </div>
  )
}

function FormContact({ init, onEnregistrer, onAnnuler }: { init: Partial<AgenceContact>; onEnregistrer: (c: Partial<AgenceContact>) => Promise<string>; onAnnuler: () => void }) {
  const [c, setC] = useState<Partial<AgenceContact>>(init)
  const [err, setErr] = useState('')
  const set = (p: Partial<AgenceContact>) => setC((x) => ({ ...x, ...p }))
  const ch = (k: keyof AgenceContact, label: string, ph = '', w = '1 1 160px') => (
    <label style={{ flex: w, minWidth: 0, display: 'block' }}>
      <span style={{ display: 'block', fontSize: '11.5px', color: SEC, fontWeight: 400, marginBottom: 3 }}>{label}</span>
      <input value={String(c[k] ?? '')} onChange={(e) => set({ [k]: e.target.value } as Partial<AgenceContact>)} placeholder={ph} style={champ} />
    </label>
  )
  return (
    <div style={{ background: '#FBF9F5', borderRadius: 12, padding: 12, margin: '4px 0 10px', display: 'grid', gap: 10 }}>
      <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>{ch('prenom', 'Prénom')}{ch('nom', 'Nom')}{ch('fonction', 'Fonction', 'Agent commercial', '1 1 180px')}</div>
      <div style={{ display: 'flex', gap: 10, flexWrap: 'wrap' }}>
        {ch('email', 'E-mail', '', '2 1 220px')}{ch('telephone', 'Téléphone', '+32…')}
        <label style={{ flex: '0 0 110px' }}>
          <span style={{ display: 'block', fontSize: '11.5px', color: SEC, fontWeight: 400, marginBottom: 3 }}>Langue</span>
          <select value={c.lang ?? 'fr'} onChange={(e) => set({ lang: e.target.value })} style={champ}><option value="fr">Français</option><option value="nl">Néerlandais</option><option value="en">Anglais</option></select>
        </label>
      </div>
      {err && <div style={{ fontSize: '12.5px', color: '#9B2C2C' }}>⚠ {err}</div>}
      <div style={{ display: 'flex', gap: 8, justifyContent: 'flex-end' }}>
        <button type="button" onClick={onAnnuler} style={bouton}>Annuler</button>
        <button type="button" style={boutonPlein} onClick={async () => { setErr(''); const e = await onEnregistrer(c); if (e) setErr(e) }}>{c.id ? 'Enregistrer' : 'Ajouter le contact'}</button>
      </div>
    </div>
  )
}

function EcrireAgence({ f, onClose, onEnvoye }: { f: AgenceFiche; onClose: () => void; onEnvoye: (n: number, fiche: AgenceFiche | null) => void }) {
  const avecMail = f.contacts.filter((c) => c.email)
  const [choisis, setChoisis] = useState<number[]>(avecMail.map((c) => c.id))
  const [objet, setObjet] = useState('')
  const [texte, setTexte] = useState('Bonjour {prenom},\n\n')
  const [err, setErr] = useState('')
  const [occupe, setOccupe] = useState(false)
  useEffect(() => {
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape' && !(e.target instanceof HTMLInputElement || e.target instanceof HTMLTextAreaElement)) { e.stopPropagation(); onClose() } }
    window.addEventListener('keydown', k, true)
    return () => window.removeEventListener('keydown', k, true)
  }, [onClose])
  return (
    <div className="crm-plein-fond" onClick={onClose} style={{ position: 'fixed', inset: 0, zIndex: 250, background: 'rgba(0,0,0,.32)', display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16 }}>
      <div onClick={(e) => e.stopPropagation()} role="dialog" aria-label={`Écrire à ${f.agence.nom}`}
        style={{ background: '#fff', borderRadius: 12, width: 'min(640px, 100%)', maxHeight: '92vh', overflowY: 'auto', padding: '18px 20px', boxShadow: '0 22px 56px rgba(0,0,0,.25)' }}>
        <div style={{ display: 'flex', alignItems: 'center', marginBottom: 12 }}>
          <h3 style={{ margin: 0, fontSize: 17 }}>✉ Écrire à {f.agence.nom}</h3>
          <button type="button" onClick={onClose} aria-label="Fermer" style={{ marginLeft: 'auto', border: 'none', background: '#EDE7DE', width: 28, height: 28, borderRadius: 8, cursor: 'pointer' }}>✕</button>
        </div>
        <p style={{ ...kick, marginBottom: 6 }}>Destinataires · {choisis.length}</p>
        {avecMail.map((c) => (
          <label key={c.id} style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: '12.5px', padding: '3px 0' }}>
            <input type="checkbox" checked={choisis.includes(c.id)} onChange={(e) => setChoisis((l) => (e.target.checked ? [...l, c.id] : l.filter((x) => x !== c.id)))} />
            <span style={{ flex: '0 0 180px', fontWeight: 400, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{nomContact(c)}</span>
            <span style={{ color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{c.email}</span>
          </label>
        ))}
        <label style={{ display: 'block', margin: '12px 0 8px' }}>
          <span style={{ display: 'block', fontSize: '11.5px', color: SEC, fontWeight: 400, marginBottom: 3 }}>Objet</span>
          <input value={objet} onChange={(e) => setObjet(e.target.value)} style={champ} placeholder="Recherche d’une surface commerciale à…" />
        </label>
        <label style={{ display: 'block' }}>
          <span style={{ display: 'block', fontSize: '11.5px', color: SEC, fontWeight: 400, marginBottom: 3 }} title="{prenom} {nom} {agence} sont remplacés pour chacun ; « 👉 Libellé : https://… » devient un bouton">Texte</span>
          <textarea value={texte} onChange={(e) => setTexte(e.target.value)} rows={10} style={{ ...champ, resize: 'vertical', lineHeight: 1.5 }} />
        </label>
        {err && <div style={{ fontSize: '12.5px', color: '#9B2C2C', marginTop: 8 }}>⚠ {err}</div>}
        <div style={{ display: 'flex', gap: 8, justifyContent: 'flex-end', marginTop: 12 }}>
          <button type="button" onClick={onClose} style={bouton}>Annuler</button>
          <button type="button" disabled={occupe || !choisis.length || !objet.trim() || !texte.trim()} style={{ ...boutonPlein, opacity: occupe || !choisis.length || !objet.trim() || !texte.trim() ? .5 : 1 }}
            onClick={async () => {
              setOccupe(true); setErr('')
              const r = await ecrireAgence(f.agence.id, { contacts: choisis, objet, texte })
              setOccupe(false)
              if (!r.d) { setErr(r.erreur); return }
              if (r.d.failed) { setErr(`${r.d.sent} parti(s), ${r.d.failed} en échec : ${r.d.errors.map((x) => `${x.email} (${x.error})`).join(', ')}`); if (!r.d.sent) return }
              onEnvoye(r.d.sent, r.d.fiche)
            }}>{occupe ? 'Envoi…' : `Envoyer à ${choisis.length}`}</button>
        </div>
      </div>
    </div>
  )
}
