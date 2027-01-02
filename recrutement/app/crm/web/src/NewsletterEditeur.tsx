/**
 * Éditeur d'une newsletter (maquette 3 validée) : une palette de blocs à
 * gauche, l'e-mail au centre — rendu par le SERVEUR bloc par bloc
 * (`/nl/apercu` → `blocsHtml`), donc exactement ce qui partira —, les réglages
 * du bloc choisi à droite. On glisse les blocs de la palette dans l'e-mail et
 * on les réordonne de la même façon (un clic sur la palette ajoute aussi).
 *
 * FR · NL · EN : l'e-mail tel que le recevra chaque langue (traduction relue
 * ou IA en cache ; ce qui manque est compté, et ne part pas — pas de français
 * en silence). Le bloc « Chiffres d'une boutique » lit le Cockpit
 * (consultant_BO) : jamais un chiffre saisi.
 *
 * Même éditeur pour la STRUCTURE d'un type (les blocs de départ de chaque
 * nouvelle édition). Enregistrement automatique.
 */
import { Fragment, useEffect, useMemo, useRef, useState } from 'react'
import {
  apercuNl, majNlEdition, majNlType, testNl, envoyerNl, envoyerImageNl, envoyerDocNl, urlDocNl, magasinsCockpit, supprimerNlEdition, lireOpportunites,
  type Opportunity,
  type NlBloc, type NlBlocType, type NlEdition, type NlType, type NlApercu, type NlMagasins, type NlPublic, type NlIndicateur, type NlEnvoi,
  contactsAgencesNl, type AgenceContactNl,
} from './api'
import { aSigne, estFerme, FORMULES, mono, type Candidate } from './data'
import { TraductionsModele } from './Traductions'

const ACCENT = '#8D1D2C'
const MUT = '#7A736A'
const PALE = '#B8B2A8'
const LIGNE = 'rgba(34,34,34,.09)'
const VERT = '#1A6629'
const ROUGE = '#9B2C2C'
const SITE = 'https://franchise.atelierby.be/'

export const PUBLICS: { k: NlPublic; label: string; titre: string }[] = [
  { k: 'lieu', label: 'Candidats du lieu', titre: 'Les autres candidats du lieu de l’événement (dossiers arrêtés compris : ils visaient ce lieu)' },
  { k: 'en_cours', label: 'En cours', titre: 'Les dossiers ouverts et vivants (la liste « En cours » des Candidats)' },
  { k: 'dormants', label: 'Dormants', titre: 'Les dossiers ouverts sans nouvelles depuis 30 jours' },
  { k: 'newsletter', label: 'Statut « Newsletter »', titre: 'Les candidats gardés en « Newsletter » (« Le garder autrement »)' },
  { k: 'signes', label: 'Franchisés', titre: 'Ceux qui ont signé (étape « Signature » validée) ou ouvert leur boutique' },
  { k: 'tous', label: 'Tous les dossiers ouverts', titre: 'Tous les dossiers ouverts, vivants ou dormants' },
  { k: 'leads', label: 'Tous les leads reçus', titre: 'Chaque lead reçu, dossiers arrêtés compris — sauf ceux que la liste de diffusion écarte (onglet Destinataires)' },
  { k: 'agences', label: 'Agences immobilières', titre: 'Les contacts des agences et promoteurs (Développement → Agences) — sauf « Ne reçoit pas » et désinscrits' },
]

/** Un contact d'agence, présenté comme une ligne de destinataire (marqué `agence`). */
const contactEnLigne = (c: AgenceContactNl): Candidate => ({
  name: `${[c.prenom, c.nom].filter(Boolean).join(' ') || c.email} — ${c.agence}`, email: c.email, lang: c.lang, nlStop: c.nlStop, nlChoix: c.nlChoix,
  closed: false, zone: c.agenceVille, agence: true,
} as unknown as Candidate)
const estAgence = (c: Candidate) => (c as unknown as { agence?: boolean }).agence === true
const PALETTE: { t: NlBlocType; icone: string; label: string }[] = [
  { t: 'titre', icone: 'T', label: 'Titre' },
  { t: 'texte', icone: '¶', label: 'Texte' },
  { t: 'photo', icone: '▣', label: 'Photo' },
  { t: 'video', icone: '▶', label: 'Vidéo' },
  { t: 'chiffres', icone: '📈', label: 'Chiffres d’une boutique' },
  { t: 'commande', icone: '📦', label: 'Grosse commande B2B' },
  { t: 'temoignage', icone: '👤', label: 'Franchisé · le défi, la solution' },
  { t: 'emplacements', icone: '📍', label: 'Emplacements libres' },
  { t: 'bouton', icone: '⬭', label: 'Bouton' },
  { t: 'document', icone: '📄', label: 'Document (PDF)' },
  { t: 'interet', icone: '🙋', label: 'Intéressé ? (réactive le lead)' },
  { t: 'separateur', icone: '—', label: 'Séparateur' },
]
/** Réseau : des chiffres GLOBAUX ; une boutique : des POURCENTAGES seulement
 *  (client, oct. 2026) — jamais le chiffre d'affaires d'un franchisé en euros. */
const INDICATEURS: { k: NlIndicateur; reseau: string; boutique: string | null }[] = [
  { k: 'ca', reseau: 'Chiffre d’affaires du réseau', boutique: null },
  { k: 'evol', reseau: 'Évolution du CA (réseau et par boutique)', boutique: 'Évolution du chiffre d’affaires' },
  { k: 'tickets', reseau: 'Clients servis', boutique: 'Évolution des clients servis' },
  { k: 'panier', reseau: 'Panier moyen', boutique: 'Évolution du panier moyen' },
  { k: 'marge', reseau: 'Marge nette (%)', boutique: 'Marge nette (%)' },
  // Le Cockpit ne mesure le B2B que sur les 30 derniers jours (depuis août 2026).
  { k: 'b2b', reseau: 'Part du B2B (30 derniers jours, réseau et par boutique)', boutique: 'Part du B2B (30 derniers jours)' },
]
const LANGUES: Record<string, string> = { fr: 'français', nl: 'néerlandais', en: 'anglais' }

const nouvelId = () => 'b' + Array.from(crypto.getRandomValues(new Uint8Array(4)), (b) => b.toString(16).padStart(2, '0')).join('')
function nouveauBloc(t: NlBlocType, storeId = '', oppId = 0): NlBloc {
  const id = nouvelId()
  switch (t) {
    case 'titre': return { id, type: t, texte: 'Titre' }
    case 'texte': return { id, type: t, texte: '' }
    case 'photo': return { id, type: t, url: '', legende: '' }
    case 'video': return { id, type: t, url: '', titre: '', image: '' }
    case 'chiffres': return { id, type: t, storeId, periode: '6mois', indicateurs: ['ca', 'evol', 'panier'], titre: '' }
    case 'commande': return { id, type: t, chiffre: '', unite: '', titre: 'Les grosses commandes B2B', texte: '', accroche: '', photo: '' }
    case 'temoignage': return { id, type: t, nom: '', lieu: '', probleme: '', solution: '', photo: '' }
    case 'emplacements': return { id, type: t, titre: '' }
    case 'bouton': return { id, type: t, texte: 'Devenir franchisé', url: SITE }
    case 'document': return { id, type: t, libelle: '', sous: '', fichiers: {}, noms: {} }
    // Textes vides = textes fixes déjà traduits FR · NL · EN (rien à relire).
    case 'interet': return { id, type: t, question: '', sous: '', bouton: '', oppId, formule: 0, nouveau: true, rouvrir: true, equipe: true }
    default: return { id, type: t }
  }
}
const moisLong = (ym: string) => {
  const [y, m] = ym.split('-').map(Number)
  return y && m ? new Date(y, m - 1, 15).toLocaleDateString('fr-BE', { month: 'long', year: 'numeric' }) : ''
}

type Cible = { kind: 'edition'; edition: NlEdition } | { kind: 'type'; type: NlType }
type ApercuL = NlApercu & { lang: string }

export default function NewsletterEditeur(p: {
  cible: Cible
  type?: NlType
  candidats: Candidate[]
  lieuCle: (c: Candidate) => string
  lieuLabel: (c: Candidate) => string
  vivant: (c: Candidate) => boolean
  etapeSig: number | null
  onRetour: () => void
  onFlash: (ok: boolean, msg: string) => void
  onReglages: () => void
  onTypeMaj: (t: NlType) => void
}) {
  const [edition, setEdition] = useState<NlEdition | null>(p.cible.kind === 'edition' ? p.cible.edition : null)
  const depart = p.cible.kind === 'edition' ? p.cible.edition : p.cible.type
  const [blocs, setBlocs] = useState<NlBloc[]>(depart.blocs)
  const [objet, setObjet] = useState(depart.objet)
  const [titre, setTitre] = useState(edition?.titre ?? '')
  const [date, setDate] = useState(edition?.date ?? '')
  const lectureSeule = edition?.statut === 'envoyee'
  const ctx = edition?.contexte ?? {}
  const [sel, setSel] = useState<string | null>(null)
  const [vue, setVue] = useState<'composer' | 'fr' | 'nl' | 'en'>(lectureSeule ? 'fr' : 'composer')
  const [apercu, setApercu] = useState<ApercuL | null>(null)
  const [tick, setTick] = useState(0)
  const [sauve, setSauve] = useState<'' | 'encours' | 'ok' | 'erreur'>('')
  const [magasins, setMagasins] = useState<NlMagasins | null | 'lecture'>('lecture')
  const [envoi, setEnvoi] = useState(false)
  const [test, setTest] = useState(false)
  const [glisse, setGlisse] = useState<{ kind: 'nouveau'; t: NlBlocType } | { kind: 'bloc'; id: string } | null>(null)
  const [insert, setInsert] = useState<number | null>(null)
  const sale = useRef(false)

  // L'e-mail rendu par le serveur (un instant après chaque modification).
  const vueLang = vue === 'composer' ? 'fr' : vue
  useEffect(() => {
    let vivant = true
    const t = window.setTimeout(async () => {
      const r = await apercuNl({ blocs, objet, contexte: ctx, lang: vueLang })
      if (vivant && r) setApercu({ ...r, lang: vueLang })
    }, apercu ? 350 : 0)
    return () => { vivant = false; window.clearTimeout(t) }
  }, [blocs, objet, vueLang, tick])
  const lireMagasins = (frais = false) => { setMagasins('lecture'); magasinsCockpit(frais).then((m) => setMagasins(m)) }
  useEffect(() => { lireMagasins() }, [])

  // Enregistrement automatique (et immédiat au retour).
  const sauver = async () => {
    if (lectureSeule || !sale.current) return true
    sale.current = false
    setSauve('encours')
    const r = p.cible.kind === 'edition' && edition
      ? await majNlEdition(edition.id, { blocs, objet, titre, date })
      : await majNlType(p.cible.kind === 'type' ? p.cible.type.id : 0, { blocs, objet })
    setSauve(r.ok ? 'ok' : 'erreur')
    if (!r.ok) { sale.current = true; p.onFlash(false, r.message || 'Enregistrement impossible.') }
    const nt = (r.d as { type?: NlType } | null)?.type
    if (nt) p.onTypeMaj(nt)
    return r.ok
  }
  const premier = useRef(true)
  useEffect(() => {
    if (premier.current) { premier.current = false; return }
    sale.current = true
    setSauve('encours')
    const t = window.setTimeout(() => { void sauver() }, 800)
    return () => window.clearTimeout(t)
  }, [blocs, objet, titre, date])
  const retour = async () => { if (sale.current) await sauver(); p.onRetour() }

  const choisi = blocs.find((b) => b.id === sel) ?? null
  const maj = (patch: Partial<NlBloc>) => setBlocs((xs) => xs.map((b) => (b.id === sel ? { ...b, ...patch } : b)))
  const ajouter = (t: NlBlocType, idx?: number) => {
    const nb = nouveauBloc(t, ctx.storeId ?? '', ctx.oppId ?? 0)
    setBlocs((xs) => {
      const at = idx ?? (sel ? xs.findIndex((x) => x.id === sel) + 1 : xs.length)
      return [...xs.slice(0, at), nb, ...xs.slice(at)]
    })
    setSel(nb.id); setVue('composer')
  }
  const deplacer = (id: string, idx: number) => setBlocs((xs) => {
    const de = xs.findIndex((x) => x.id === id)
    if (de < 0) return xs
    const b = xs[de]
    const sans = xs.filter((x) => x.id !== id)
    const a = idx > de ? idx - 1 : idx
    return [...sans.slice(0, a), b, ...sans.slice(a)]
  })
  const deposer = (e: React.DragEvent) => {
    e.preventDefault()
    const idx = insert ?? blocs.length
    if (glisse?.kind === 'nouveau') ajouter(glisse.t, idx)
    else if (glisse?.kind === 'bloc') deplacer(glisse.id, idx)
    setGlisse(null); setInsert(null)
  }
  const envoyerTest = async () => {
    if (!edition || test) return
    setTest(true)
    const r = await testNl(edition.id, { lang: vueLang, blocs, objet })
    setTest(false)
    if (r.ok && r.d) p.onFlash(true, `Test (${vueLang.toUpperCase()}) envoyé à ${r.d.to}.`)
    else p.onFlash(false, r.message || 'Le test n’est pas parti.')
  }
  const supprimer = async () => {
    if (!edition || edition.envoyes > 0) return
    if (!window.confirm(`Supprimer le brouillon « ${titre} » ?`)) return
    const r = await supprimerNlEdition(edition.id)
    if (r.ok) { sale.current = false; p.onFlash(true, 'Brouillon supprimé.'); p.onRetour() } else p.onFlash(false, r.message || 'Impossible.')
  }
  const garderStructure = async () => {
    if (!p.type) return
    if (!window.confirm(`Les prochaines éditions de « ${p.type.nom} » partiront de ces ${blocs.length} blocs et de cet objet. Continuer ?`)) return
    const r = await majNlType(p.type.id, { blocs, objet })
    if (r.d?.type) { p.onTypeMaj(r.d.type); p.onFlash(true, 'Structure du type mise à jour.') } else p.onFlash(false, r.message || 'Impossible.')
  }

  const btn = (plein: boolean): React.CSSProperties => ({
    border: plein ? 'none' : '1px solid transparent', background: plein ? ACCENT : '#EDE7DE', color: plein ? '#fff' : '#5C5852',
    borderRadius: 8, padding: '8px 15px', fontSize: '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', whiteSpace: 'nowrap', flex: '0 0 auto',
  })
  const seg = (on: boolean, dernier = false): React.CSSProperties => ({ border: 'none', borderRight: dernier ? 'none' : '1px solid rgba(34,34,34,.12)', background: on ? '#1C1A17' : '#fff', color: on ? '#fff' : '#5C5852', padding: '7px 12px', fontSize: 12.5, cursor: 'pointer', fontFamily: 'inherit', fontWeight: 400 })
  const htmlDe = (b: NlBloc) => (apercu?.lang === 'fr' ? apercu.blocsHtml[b.id] : undefined)
  const dateCourte = date ? new Date(date + 'T12:00:00').toLocaleDateString('fr-BE', { day: 'numeric', month: 'short' }) : ''

  return (
    <div style={{ animation: 'crmUp .3s ease' }}>
      {/* En-tête : retour, titre, langue, test, envoi */}
      <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap', marginBottom: 12 }}>
        <button type="button" onClick={retour} style={{ border: 'none', background: 'none', color: MUT, fontSize: 12.5, cursor: 'pointer', fontFamily: 'inherit', padding: 0 }}>‹ Newsletters</button>
        <b style={{ fontSize: 17, minWidth: 0, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', flex: '0 1 auto' }}>
          {p.cible.kind === 'type' ? <>Structure · {mono(p.cible.type.icone)} {p.cible.type.nom}</> : <>{mono(p.type?.icone)} {titre}</>}
        </b>
        <span style={{ fontSize: 11.5, color: sauve === 'erreur' ? ROUGE : PALE, flex: '0 0 auto' }}>
          {sauve === 'encours' ? 'enregistrement…' : sauve === 'ok' ? '✓ enregistré' : sauve === 'erreur' ? '⚠ non enregistré' : ''}
        </span>
        <span style={{ marginLeft: 'auto', display: 'inline-flex', border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, overflow: 'hidden' }}>
          {!lectureSeule && <button type="button" style={seg(vue === 'composer')} onClick={() => setVue('composer')} title="Composer l’e-mail (en français, la source)">✎ Composer</button>}
          {(['fr', 'nl', 'en'] as const).map((l, i) => (
            <button type="button" key={l} style={seg(vue === l, i === 2)} onClick={() => setVue(l)} title={`L’e-mail tel que le recevra un candidat en ${LANGUES[l]}`}>{l.toUpperCase()}</button>
          ))}
        </span>
        {edition && !lectureSeule && <button type="button" style={btn(false)} onClick={envoyerTest} disabled={test} title="À votre adresse, dans la langue affichée">{test ? 'Envoi…' : 'M’envoyer un test'}</button>}
        {edition && !lectureSeule && <button type="button" style={btn(true)} onClick={async () => { await sauver(); setEnvoi(true) }}>Envoyer{dateCourte ? ` · ${dateCourte}` : ''}</button>}
      </div>
      {lectureSeule && edition && (
        <div style={{ fontSize: 12.5, color: '#5C5852', background: '#F4F1EC', borderRadius: 10, padding: '9px 14px', marginBottom: 12 }}>
          Envoyée le {new Date(edition.envoyeeLe.replace(' ', 'T')).toLocaleDateString('fr-BE', { day: 'numeric', month: 'long', year: 'numeric' })} à <b>{edition.envoyes}</b> destinataire{edition.envoyes > 1 ? 's' : ''}{edition.echecs ? ` · ${edition.echecs} échec${edition.echecs > 1 ? 's' : ''}` : ''}{edition.par ? ` · préparée par ${edition.par}` : ''}.
        </div>
      )}
      <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 16 }}>
        <span style={{ width: 52, flex: '0 0 auto', fontSize: 12, color: MUT, fontWeight: 400 }}>Objet</span>
        <input value={objet} onChange={(e) => setObjet(e.target.value)} readOnly={lectureSeule} title="Variables : {prenom} {ville} {lieu}"
          style={{ flex: 1, minWidth: 0, border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '8px 11px', fontSize: 13.5, fontWeight: 400, fontFamily: 'inherit', background: lectureSeule ? '#FBF9F5' : '#fff' }} />
      </div>

      <div className="crm-nl-ed" style={{ display: 'flex', gap: 22, alignItems: 'flex-start' }}>
        {/* Palette */}
        {!lectureSeule && vue === 'composer' && (
          <div className="crm-nl-pal" style={{ width: 210, flex: '0 0 auto' }}>
            <div style={{ fontSize: 11, color: MUT, fontWeight: 400, margin: '0 0 6px' }}>Blocs</div>
            {PALETTE.map((x) => (
              <button type="button" key={x.t} draggable
                onDragStart={(e) => { e.dataTransfer.setData('text/plain', x.t); e.dataTransfer.effectAllowed = 'copy'; setGlisse({ kind: 'nouveau', t: x.t }) }}
                onDragEnd={() => { setGlisse(null); setInsert(null) }}
                onClick={() => ajouter(x.t)} title="Glisser dans l’e-mail, ou cliquer pour l’ajouter sous le bloc choisi"
                className="crm-nl-pal-it"
                style={{ display: 'flex', alignItems: 'center', gap: 10, width: '100%', border: `1px solid ${LIGNE}`, borderRadius: 8, padding: '9px 11px', fontSize: 13, marginBottom: 7, background: '#fff', cursor: 'grab', fontFamily: 'inherit', textAlign: 'left', color: '#1C1A17' }}>
                <span style={{ color: '#C9C3BA', fontSize: 13, letterSpacing: -2 }}>⠿</span>
                <span style={{ width: 20, textAlign: 'center', fontSize: 14, flex: '0 0 auto' }}>{mono(x.icone)}</span>
                <span style={{ flex: 1, minWidth: 0 }}>{x.label}</span>
              </button>
            ))}
          </div>
        )}

        {/* L'e-mail */}
        <div style={{ flex: 1, minWidth: 0 }}>
          {vue === 'composer' ? (
            <div onDragOver={(e) => { if (!glisse) return; e.preventDefault(); if (e.target === e.currentTarget) setInsert(blocs.length) }} onDrop={deposer}
              onClick={(e) => { if (e.target === e.currentTarget) setSel(null) }}
              className="crm-nl-canvas" style={{ background: '#FBF9F5', borderRadius: 12, padding: '22px 22px 30px', display: 'flex', justifyContent: 'center' }}>
              <div className="crm-nl-mail" onDragOver={(e) => { if (glisse) e.preventDefault() }}
                style={{ width: '100%', maxWidth: 600, background: '#fff', borderRadius: 12, borderTop: `4px solid ${ACCENT}`, padding: '26px 34px 22px', boxShadow: '0 2px 10px rgba(0,0,0,.06)', color: '#1C1A17', fontSize: 15, fontWeight: 400, lineHeight: 1.6, fontFamily: "'Gotham UI',-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif" }}>
                <img src="img/logo.png" alt="L'Atelier By" style={{ width: 150, display: 'block', margin: '0 0 18px' }} />
                {blocs.map((b, i) => (
                  <Fragment key={b.id}>
                    {insert === i && <div className="crm-nl-drop" />}
                    <div draggable={!lectureSeule}
                      onDragStart={(e) => { e.dataTransfer.setData('text/plain', b.id); e.dataTransfer.effectAllowed = 'move'; setGlisse({ kind: 'bloc', id: b.id }) }}
                      onDragEnd={() => { setGlisse(null); setInsert(null) }}
                      onDragOver={(e) => { if (!glisse) return; e.preventDefault(); e.stopPropagation(); const r = e.currentTarget.getBoundingClientRect(); setInsert(e.clientY < r.top + r.height / 2 ? i : i + 1) }}
                      onClickCapture={(e) => { if ((e.target as HTMLElement).closest('a')) e.preventDefault() }}
                      onClick={() => setSel(b.id)}
                      className={'crm-nl-blk' + (sel === b.id ? ' on' : '') + (glisse?.kind === 'bloc' && glisse.id === b.id ? ' glisse' : '')}>
                      {sel === b.id && !lectureSeule && <span className="crm-nl-poignee" title="Glisser pour déplacer">⠿</span>}
                      {htmlDe(b) !== undefined
                        ? <div dangerouslySetInnerHTML={{ __html: htmlDe(b) || '<div style="color:#B8B2A8;font-size:13px;padding:6px 0">(vide)</div>' }} />
                        : <div style={{ color: PALE, fontSize: 13, padding: '8px 0' }}>{PALETTE.find((x) => x.t === b.type)?.label}…</div>}
                    </div>
                  </Fragment>
                ))}
                {insert === blocs.length && <div className="crm-nl-drop" />}
                {blocs.length === 0 && <div style={{ border: `1.5px dashed ${PALE}`, borderRadius: 10, padding: '28px 0', textAlign: 'center', color: PALE, fontSize: 13 }}>Aucun bloc</div>}
                <div style={{ marginTop: 22, paddingTop: 10, borderTop: '1px solid #ECE6DD', fontSize: 12, color: MUT }}>… <u>Se désinscrire</u></div>
              </div>
            </div>
          ) : (
            <ApercuLangue apercu={apercu?.lang === vue ? apercu : null} lang={vue} onRelire={() => setTick((x) => x + 1)} />
          )}
        </div>

        {/* Réglages du bloc choisi, ou de l'édition */}
        {vue === 'composer' && !lectureSeule && (
          <div className="crm-nl-props" style={{ width: 290, flex: '0 0 auto', borderLeft: `1px solid ${LIGNE}`, paddingLeft: 22 }}>
            {choisi
              ? <ReglagesBloc b={choisi} maj={maj} magasins={magasins} lireMagasins={lireMagasins} onReglages={p.onReglages} onFlash={p.onFlash}
                  monter={() => { const i = blocs.findIndex((x) => x.id === choisi.id); if (i > 0) deplacer(choisi.id, i - 1) }}
                  descendre={() => { const i = blocs.findIndex((x) => x.id === choisi.id); if (i < blocs.length - 1) deplacer(choisi.id, i + 2) }}
                  dupliquer={() => { const i = blocs.findIndex((x) => x.id === choisi.id); const c = { ...choisi, id: nouvelId() }; setBlocs((xs) => [...xs.slice(0, i + 1), c, ...xs.slice(i + 1)]); setSel(c.id) }}
                  retirer={() => { setBlocs((xs) => xs.filter((x) => x.id !== choisi.id)); setSel(null) }} />
              : p.cible.kind === 'edition' && edition
                ? <ReglagesEdition titre={titre} setTitre={setTitre} date={date} setDate={setDate} ctx={ctx} type={p.type}
                    onGarder={garderStructure} onSupprimer={edition.envoyes === 0 ? supprimer : undefined} />
                : <div style={{ fontSize: 13, color: MUT }}>{p.cible.kind === 'type' ? `Les ${blocs.length} blocs de départ de chaque nouvelle édition « ${p.cible.type.nom} ».` : ''}</div>}
          </div>
        )}
      </div>

      {envoi && edition && (
        <EnvoiNl edition={edition} type={p.type} blocs={blocs} objet={objet} candidats={p.candidats} lieuCle={p.lieuCle} lieuLabel={p.lieuLabel} vivant={p.vivant} etapeSig={p.etapeSig}
          onFerme={() => setEnvoi(false)} onVoirLangue={(l) => { setEnvoi(false); setVue(l) }}
          onEnvoyee={(e) => { setEdition(e); if (e.statut === 'envoyee') setVue('fr') }} />
      )}
    </div>
  )
}

/** L'e-mail tel que le recevra une langue, et ce qui n'y est pas encore traduit. */
function ApercuLangue({ apercu, lang, onRelire }: { apercu: ApercuL | null; lang: string; onRelire: () => void }) {
  const [haut, setHaut] = useState(900)
  if (!apercu) return <div style={{ background: '#FBF9F5', borderRadius: 12, padding: 40, textAlign: 'center', color: MUT, fontSize: 13 }}>Composition de l’aperçu…</div>
  return (
    <div>
      <div style={{ fontSize: 12.5, color: '#5C5852', marginBottom: 8 }}><span style={{ color: MUT }}>Objet :</span> <b>{apercu.objet}</b></div>
      {apercu.manques.length > 0 && (
        <div style={{ fontSize: 12.5, color: ROUGE, background: '#FBEFEF', border: '1px solid #EBCACA', borderRadius: 10, padding: '9px 13px', marginBottom: 10, lineHeight: 1.5 }}>
          ⚠ {apercu.manques.length} texte{apercu.manques.length > 1 ? 's' : ''} sans traduction en {LANGUES[lang]} (en français ci-dessous) : sans traduction, les destinataires {lang === 'nl' ? 'néerlandophones' : 'anglophones'} ne la recevront pas.
          <button type="button" onClick={onRelire} style={{ marginLeft: 8, border: 'none', background: 'none', color: ACCENT, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', padding: 0 }}>↻ Relire</button>
        </div>
      )}
      {apercu.chiffresAbsents && (
        <div style={{ fontSize: 12.5, color: '#8A5A12', background: '#FBF4E6', border: '1px solid #EAD9B8', borderRadius: 10, padding: '9px 13px', marginBottom: 10 }}>
          ⚠ Chiffres du Cockpit indisponibles : le bloc de chiffres ne partira pas.
        </div>
      )}
      <iframe title={`Aperçu ${lang}`} srcDoc={apercu.html} sandbox="allow-same-origin" style={{ width: '100%', height: haut, border: 'none', borderRadius: 12, background: '#EDE7DE' }}
        onLoad={(e) => { const d = (e.target as HTMLIFrameElement).contentDocument; if (d?.body) setHaut(Math.max(400, d.body.scrollHeight + 20)) }} />
      {lang !== 'fr' && apercu.textes.length > 0 && (
        <div style={{ marginTop: 14 }}>
          <TraductionsModele key={lang + apercu.textes.map((t) => t.fr).join('|')} textes={apercu.textes.map((t) => ({ ...t, lignes: t.fr.length > 120 ? 5 : t.fr.length > 60 ? 2 : 1 }))}
            langInitiale={lang as 'nl' | 'en'} ouvertInitial={apercu.manques.length > 0} />
        </div>
      )}
    </div>
  )
}

const lab: React.CSSProperties = { display: 'block', fontSize: 11, color: MUT, margin: '14px 0 5px', fontWeight: 400 }
const champ: React.CSSProperties = { width: '100%', boxSizing: 'border-box', border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '7px 10px', fontSize: 13, fontFamily: 'inherit', background: '#fff', color: '#1C1A17' }

function ReglagesEdition({ titre, setTitre, date, setDate, ctx, type, onGarder, onSupprimer }: {
  titre: string; setTitre: (s: string) => void; date: string; setDate: (s: string) => void
  ctx: NlEdition['contexte']; type?: NlType; onGarder: () => void; onSupprimer?: () => void
}) {
  return (
    <div>
      <div style={{ fontWeight: 400, fontSize: 14 }}>Cette édition</div>
      <label style={lab}>Titre</label>
      <input value={titre} onChange={(e) => setTitre(e.target.value)} style={champ} />
      <label style={lab}>Date prévue</label>
      <input type="date" value={date} onChange={(e) => setDate(e.target.value)} style={champ} />
      {(ctx.lieu || ctx.ville) && <>
        <label style={lab}>Lieu</label>
        <div style={{ fontSize: 13 }} title="{lieu} et {ville} dans les textes">📍 {ctx.lieu || ctx.ville}</div>
      </>}
      {type && <>
        <label style={lab}>Type</label>
        <div style={{ fontSize: 13 }}>{mono(type.icone)} {type.nom}</div>
      </>}
      <div style={{ display: 'flex', flexDirection: 'column', gap: 8, marginTop: 20, alignItems: 'flex-start' }}>
        {type && <button type="button" onClick={onGarder} title="Les prochaines éditions de ce type partiront de ces blocs et de cet objet"
          style={{ border: '1px solid transparent', background: '#EDE7DE', borderRadius: 8, padding: '7px 13px', fontSize: 12.5, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', color: '#1C1A17' }}>⤓ En faire la structure du type</button>}
        {onSupprimer && <button type="button" onClick={onSupprimer} style={{ border: 'none', background: 'none', color: ROUGE, fontSize: 12.5, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', padding: '4px 0' }}>Supprimer ce brouillon</button>}
      </div>
    </div>
  )
}

function ReglagesBloc({ b, maj, magasins, lireMagasins, onReglages, onFlash, monter, descendre, dupliquer, retirer }: {
  b: NlBloc; maj: (p: Partial<NlBloc>) => void
  magasins: NlMagasins | null | 'lecture'; lireMagasins: (frais?: boolean) => void; onReglages: () => void
  onFlash: (ok: boolean, m: string) => void
  monter: () => void; descendre: () => void; dupliquer: () => void; retirer: () => void
}) {
  const [envoiImg, setEnvoiImg] = useState('')
  const zoneTexte = useRef<HTMLTextAreaElement>(null)
  // Emplacements du bloc « Intéressé ? » : lus quand on en règle un.
  const [opps, setOpps] = useState<Opportunity[] | null>(null)
  useEffect(() => { if (b.type === 'interet' && opps === null) void lireOpportunites().then((l) => setOpps(l ?? [])) }, [b.type, opps])
  const pdf = async (f: File | undefined, l: 'fr' | 'nl' | 'en') => {
    if (!f) return
    setEnvoiImg('pdf-' + l)
    const r = await envoyerDocNl(f)
    setEnvoiImg('')
    if (r.ok && r.cle) maj({ fichiers: { ...(b.fichiers ?? {}), [l]: r.cle }, noms: { ...(b.noms ?? {}), [l]: r.nom ?? f.name } })
    else onFlash(false, r.message || 'Document refusé.')
  }
  const image = async (f: File | undefined, cle: 'url' | 'image' | 'photo') => {
    if (!f) return
    setEnvoiImg(cle)
    const r = await envoyerImageNl(f)
    setEnvoiImg('')
    if (r.ok && r.url) maj({ [cle]: r.url } as Partial<NlBloc>)
    else onFlash(false, r.message || 'Image refusée.')
  }
  const variable = (v: string) => {
    const t = zoneTexte.current
    const s = b.texte ?? ''
    if (!t) { maj({ texte: s + v }); return }
    const a = t.selectionStart ?? s.length, z = t.selectionEnd ?? s.length
    maj({ texte: s.slice(0, a) + v + s.slice(z) })
    window.setTimeout(() => { t.focus(); t.setSelectionRange(a + v.length, a + v.length) }, 0)
  }
  const petit: React.CSSProperties = { border: `1px solid ${LIGNE}`, background: '#fff', borderRadius: 8, width: 30, height: 28, cursor: 'pointer', fontSize: 13, fontFamily: 'inherit', color: '#5C5852' }
  const choixImage = (cle: 'url' | 'image' | 'photo', label: string) => (
    <label style={{ display: 'inline-flex', alignItems: 'center', gap: 6, border: '1px solid transparent', borderRadius: 8, padding: '6px 12px', fontSize: 12.5, fontWeight: 400, cursor: 'pointer', background: '#EDE7DE' }}>
      {envoiImg === cle ? 'Envoi…' : label}
      <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" style={{ display: 'none' }} onChange={(e) => { void image(e.target.files?.[0], cle); e.target.value = '' }} />
    </label>
  )
  const nomBloc = PALETTE.find((x) => x.t === b.type)?.label ?? b.type
  const mag = magasins && magasins !== 'lecture' ? magasins : null
  const magChoisi = mag?.magasins.find((m) => m.id === b.storeId)
  const dernier = b.storeId ? magChoisi?.dernierMois : mag?.magasins.map((m) => m.dernierMois).filter(Boolean).sort().pop()
  return (
    <div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 6 }}>
        <span style={{ fontWeight: 400, fontSize: 14, flex: 1, minWidth: 0 }}>{nomBloc}</span>
        <button type="button" style={petit} onClick={monter} title="Monter" aria-label="Monter">↑</button>
        <button type="button" style={petit} onClick={descendre} title="Descendre" aria-label="Descendre">↓</button>
        <button type="button" style={petit} onClick={dupliquer} title="Dupliquer" aria-label="Dupliquer">⧉</button>
        <button type="button" style={{ ...petit, color: ROUGE }} onClick={retirer} title="Retirer ce bloc" aria-label="Retirer">✕</button>
      </div>

      {b.type === 'titre' && <><label style={lab}>Titre</label><input value={b.texte ?? ''} onChange={(e) => maj({ texte: e.target.value })} style={{ ...champ, fontWeight: 400 }} /></>}

      {b.type === 'texte' && <>
        <label style={lab}>Texte</label>
        <textarea ref={zoneTexte} value={b.texte ?? ''} onChange={(e) => maj({ texte: e.target.value })} rows={11}
          title="Une ligne vide sépare les paragraphes ; une ligne « 👉 Libellé : https://… » devient un bouton."
          style={{ ...champ, lineHeight: 1.55, resize: 'vertical' }} />
        <div style={{ display: 'flex', gap: 6, marginTop: 6, flexWrap: 'wrap' }}>
          {['{prenom}', '{ville}', '{lieu}'].map((v) => (
            <button type="button" key={v} onClick={() => variable(v)} title="Insérer à la place du curseur"
              style={{ border: `1px solid ${LIGNE}`, background: '#FBF9F5', borderRadius: 6, padding: '3px 9px', fontSize: 11.5, cursor: 'pointer', fontFamily: 'inherit', color: '#5C5852' }}>{v}</button>
          ))}
        </div>
      </>}

      {b.type === 'photo' && <>
        <label style={lab}>Image</label>
        {b.url ? <img src={b.url} alt="" style={{ width: '100%', borderRadius: 8, display: 'block', marginBottom: 8 }} /> : null}
        {choixImage('url', b.url ? 'Remplacer l’image' : '📷 Choisir une image')}
        <input value={b.url ?? ''} onChange={(e) => maj({ url: e.target.value })} placeholder="ou l’adresse https://… d’une image" style={{ ...champ, marginTop: 8, fontSize: 12 }} />
        <label style={lab}>Légende</label>
        <input value={b.legende ?? ''} onChange={(e) => maj({ legende: e.target.value })} style={champ} />
      </>}

      {b.type === 'video' && <>
        <label style={lab}>Lien de la vidéo</label>
        <input value={b.url ?? ''} onChange={(e) => maj({ url: e.target.value })} placeholder="https://youtu.be/…" title="YouTube : la miniature vient toute seule. Autre lien : choisissez une image."
          style={champ} />
        <label style={lab}>Titre</label>
        <input value={b.titre ?? ''} onChange={(e) => maj({ titre: e.target.value })} style={champ} />
        <label style={lab}>Miniature</label>
        {choixImage('image', b.image ? 'Remplacer la miniature' : '🖼 Choisir une miniature')}
        {b.image && <button type="button" onClick={() => maj({ image: '' })} style={{ marginLeft: 8, border: 'none', background: 'none', color: ROUGE, fontSize: 12, cursor: 'pointer', fontFamily: 'inherit' }}>retirer</button>}
      </>}

      {b.type === 'chiffres' && <>
        <label style={lab}>Boutique</label>
        <select value={b.storeId ?? ''} onChange={(e) => maj({ storeId: e.target.value })} style={{ ...champ, appearance: 'auto' }}>
          <option value="">Toutes les boutiques ouvertes</option>
          {mag?.magasins.map((m) => <option key={m.id} value={m.id}>{m.zone || m.nom}{m.statut && m.statut !== 'Ouvert' ? ` (${m.statut.toLowerCase()})` : ''}</option>)}
          {b.storeId && !magChoisi && <option value={b.storeId}>Boutique n° {b.storeId}</option>}
        </select>
        <label style={lab}>Source</label>
        <div style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 12.5 }}>
          {magasins === 'lecture'
            ? <span style={{ color: MUT }}>Lecture du Cockpit…</span>
            : mag?.ok
              ? <><span style={{ width: 8, height: 8, borderRadius: '50%', background: mag.erreur ? '#E38A3C' : VERT, flex: '0 0 auto' }} />
                  <span style={{ flex: 1 }} title={mag.erreur || mag.base}>Cockpit · {dernier ? `encodé jusqu’à ${moisLong(dernier)}` : 'aucun mois encodé'}</span></>
              : <><span style={{ width: 8, height: 8, borderRadius: '50%', background: ROUGE, flex: '0 0 auto' }} />
                  <span style={{ flex: 1, color: ROUGE }} title={mag?.base}>{mag?.erreur || 'Cockpit injoignable'}</span></>}
          <button type="button" onClick={() => lireMagasins(true)} title="Relire le Cockpit" style={{ border: 'none', background: 'none', cursor: 'pointer', color: MUT, fontSize: 13 }}>↻</button>
          <button type="button" onClick={onReglages} title="Adresse de l’API du Cockpit : Paramètres → Connexions" style={{ border: 'none', background: 'none', cursor: 'pointer', color: MUT, fontSize: 13 }}>⚙</button>
        </div>
        <label style={lab}>Période</label>
        <span style={{ display: 'inline-flex', border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, overflow: 'hidden' }}>
          {([['mois', 'Mois'], ['6mois', '6 mois'], ['12mois', 'Année']] as const).map(([k, l], i) => (
            <button type="button" key={k} onClick={() => maj({ periode: k })} title={k === 'mois' ? 'Le dernier mois encodé' : k === '6mois' ? 'Les six derniers mois encodés' : 'Les douze derniers mois encodés'}
              style={{ border: 'none', borderRight: i < 2 ? '1px solid rgba(34,34,34,.12)' : 'none', background: b.periode === k ? '#1C1A17' : '#fff', color: b.periode === k ? '#fff' : '#5C5852', padding: '6px 12px', fontSize: 12.5, cursor: 'pointer', fontFamily: 'inherit' }}>{l}</button>
          ))}
        </span>
        <label style={lab}>Indicateurs</label>
        {INDICATEURS.map((x) => {
          const on = (b.indicateurs ?? []).includes(x.k)
          const inactif = !!b.storeId && x.boutique === null
          return (
            <label key={x.k} title={inactif ? 'Pour une boutique : des pourcentages seulement, jamais de montant' : undefined}
              style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 13, padding: '3px 0', opacity: inactif ? 0.45 : 1, cursor: inactif ? 'default' : 'pointer' }}>
              <input type="checkbox" checked={on && !inactif} disabled={inactif} style={{ accentColor: '#1C1A17', margin: 0 }}
                onChange={() => maj({ indicateurs: on ? (b.indicateurs ?? []).filter((k) => k !== x.k) : INDICATEURS.map((y) => y.k).filter((k) => k === x.k || (b.indicateurs ?? []).includes(k)) })} />
              {b.storeId ? (x.boutique ?? x.reseau) : x.reseau}
            </label>
          )
        })}
        <label style={lab}>Titre du bloc</label>
        <input value={b.titre ?? ''} onChange={(e) => maj({ titre: e.target.value })} placeholder={b.storeId ? (magChoisi?.nom ?? 'Nom de la boutique') : 'Réseau'} style={champ} />
      </>}

      {b.type === 'temoignage' && <>
        <label style={lab}>Franchisé</label>
        <input value={b.nom ?? ''} onChange={(e) => maj({ nom: e.target.value })} placeholder="Prénom Nom" style={champ} />
        <label style={lab}>Boutique</label>
        <input value={b.lieu ?? ''} onChange={(e) => maj({ lieu: e.target.value })} placeholder="Corbais" style={champ} />
        <label style={lab}>Le défi</label>
        <textarea value={b.probleme ?? ''} onChange={(e) => maj({ probleme: e.target.value })} rows={4} style={{ ...champ, lineHeight: 1.5, resize: 'vertical' }} />
        <label style={lab}>Ce qui a été fait</label>
        <textarea value={b.solution ?? ''} onChange={(e) => maj({ solution: e.target.value })} rows={4} style={{ ...champ, lineHeight: 1.5, resize: 'vertical' }} />
        <label style={lab}>Photo</label>
        {choixImage('photo', b.photo ? 'Remplacer la photo' : '📷 Choisir une photo')}
        {b.photo && <button type="button" onClick={() => maj({ photo: '' })} style={{ marginLeft: 8, border: 'none', background: 'none', color: ROUGE, fontSize: 12, cursor: 'pointer', fontFamily: 'inherit' }}>retirer</button>}
      </>}

      {b.type === 'commande' && <>
        <label style={lab}>Chiffre</label>
        <div style={{ display: 'flex', gap: 8 }}>
          <input value={b.chiffre ?? ''} onChange={(e) => maj({ chiffre: e.target.value })} placeholder="110 000"
            title="Saisi : le Cockpit ne connaît que les ventes en boutique, pas les commandes B2B. Écrit à la façon de chaque langue (110.000 en NL)."
            style={{ ...champ, width: 110, flex: '0 0 auto', fontWeight: 400, color: ACCENT }} />
          <input value={b.unite ?? ''} onChange={(e) => maj({ unite: e.target.value })} placeholder="cougnous cette année" style={{ ...champ, flex: 1, minWidth: 0 }} />
        </div>
        <label style={lab}>Titre</label>
        <input value={b.titre ?? ''} onChange={(e) => maj({ titre: e.target.value })} placeholder="Les grosses commandes B2B" style={champ} />
        <label style={lab}>Texte</label>
        <textarea value={b.texte ?? ''} onChange={(e) => maj({ texte: e.target.value })} rows={4} style={{ ...champ, lineHeight: 1.5, resize: 'vertical' }} />
        <label style={lab}>Accroche</label>
        <input value={b.accroche ?? ''} onChange={(e) => maj({ accroche: e.target.value })} placeholder="Vendez les vôtres l’année prochaine." style={{ ...champ, fontWeight: 400 }} />
        <label style={lab}>Photo</label>
        {choixImage('photo', b.photo ? 'Remplacer la photo' : '📷 Choisir une photo')}
        {b.photo && <button type="button" onClick={() => maj({ photo: '' })} style={{ marginLeft: 8, border: 'none', background: 'none', color: ROUGE, fontSize: 12, cursor: 'pointer', fontFamily: 'inherit' }}>retirer</button>}
      </>}

      {b.type === 'emplacements' && <>
        <label style={lab}>Titre</label>
        <input value={b.titre ?? ''} onChange={(e) => maj({ titre: e.target.value })} placeholder="Emplacements disponibles" style={champ}
          title="Les emplacements publiés sur la page franchise, ni archivés ni attribués" />
      </>}

      {b.type === 'bouton' && <>
        <label style={lab}>Texte</label>
        <input value={b.texte ?? ''} onChange={(e) => maj({ texte: e.target.value })} style={champ} />
        <label style={lab}>Adresse</label>
        <input value={b.url ?? ''} onChange={(e) => maj({ url: e.target.value })} placeholder="https://…" style={champ} />
      </>}

      {b.type === 'document' && <>
        <label style={lab}>Libellé</label>
        <input value={b.libelle ?? ''} onChange={(e) => maj({ libelle: e.target.value })} placeholder="Fiche Formule 2" style={{ ...champ, fontWeight: 400 }} />
        <label style={lab}>Sous-titre</label>
        <input value={b.sous ?? ''} onChange={(e) => maj({ sous: e.target.value })} placeholder="« Pas d’apport, mais je prends le crédit »" style={champ} />
        <label style={lab} title="Chaque candidat reçoit le PDF de SA langue ; sans version dans sa langue, la française.">Fichiers PDF</label>
        {(['fr', 'nl', 'en'] as const).map((l) => {
          const cle = b.fichiers?.[l] ?? ''
          return (
            <div key={l} style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '4px 0' }}>
              <span style={{ flex: '0 0 auto', width: 28, fontSize: 11, fontWeight: 400, color: MUT }}>{l.toUpperCase()}</span>
              {cle
                ? <a href={urlDocNl(cle)} target="_blank" rel="noreferrer" style={{ flex: 1, minWidth: 0, fontSize: 12.5, color: '#1C1A17', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>📄 {b.noms?.[l] || 'document.pdf'}</a>
                : <span style={{ flex: 1, minWidth: 0, fontSize: 12, color: l === 'fr' ? ROUGE : PALE }}>{l === 'fr' ? 'à déposer' : '→ version FR'}</span>}
              <label style={{ flex: '0 0 auto', border: '1px solid transparent', borderRadius: 8, padding: '4px 10px', fontSize: 12, fontWeight: 400, cursor: 'pointer', background: '#EDE7DE' }}>
                {envoiImg === 'pdf-' + l ? 'Envoi…' : cle ? 'Remplacer' : 'Déposer'}
                <input type="file" accept="application/pdf" style={{ display: 'none' }} onChange={(e) => { void pdf(e.target.files?.[0], l); e.target.value = '' }} />
              </label>
              {cle && <button type="button" onClick={() => maj({ fichiers: { ...(b.fichiers ?? {}), [l]: '' }, noms: { ...(b.noms ?? {}), [l]: '' } })} title="Retirer ce fichier"
                style={{ flex: '0 0 auto', width: 18, border: 'none', background: 'none', color: ROUGE, cursor: 'pointer', fontSize: 13, padding: 0 }}>✕</button>}
            </div>
          )
        })}
      </>}

      {b.type === 'interet' && <>
        <label style={lab}>Question</label>
        <input value={b.question ?? ''} onChange={(e) => maj({ question: e.target.value })} placeholder="Cette proposition vous intéresse ?" style={{ ...champ, fontWeight: 400 }}
          title="Vide : « Cette proposition vous intéresse ? », déjà traduit en néerlandais et en anglais." />
        <label style={lab}>Sous-titre</label>
        <input value={b.sous ?? ''} onChange={(e) => maj({ sous: e.target.value })} placeholder="Un clic, et nous vous rappelons pour en parler." style={champ} />
        <label style={lab}>Bouton</label>
        <input value={b.bouton ?? ''} onChange={(e) => maj({ bouton: e.target.value })} placeholder="🙋 Oui, je suis intéressé(e)" style={champ} />
        <div style={{ fontSize: 11, fontWeight: 400, letterSpacing: '.08em', textTransform: 'uppercase', color: MUT, margin: '18px 0 2px' }}
          title="Le candidat confirme sur une page (un antivirus qui ouvre le lien ne réactive personne) ; sa fiche change alors, une note le dit dans son fil.">Au clic, sur sa fiche</div>
        <label style={lab}>Emplacement</label>
        <select value={b.oppId ?? 0} onChange={(e) => maj({ oppId: Number(e.target.value) })} style={{ ...champ, appearance: 'auto' }}>
          <option value={0}>Ne pas changer</option>
          {(opps ?? []).filter((o) => !o.archived || o.id === b.oppId).map((o) => <option key={o.id} value={o.id}>{[o.city, o.spot].filter(Boolean).join(' — ')}</option>)}
          {opps === null && !!b.oppId && <option value={b.oppId}>Emplacement n° {b.oppId}</option>}
        </select>
        <label style={lab}>Formule</label>
        <select value={b.formule ?? 0} onChange={(e) => maj({ formule: Number(e.target.value) as 0 | 1 | 2 | 3 })} style={{ ...champ, appearance: 'auto' }}>
          <option value={0}>Ne pas changer</option>
          {FORMULES.map((f) => <option key={f.n} value={f.n}>{f.n} — {f.titre}</option>)}
        </select>
        {([['nouveau', 'Le remettre en « Nouveau » (À appeler, onglet Nouveaux)'], ['rouvrir', 'Rouvrir un dossier arrêté'], ['equipe', 'Prévenir l’équipe par e-mail']] as const).map(([k, l]) => (
          <label key={k} style={{ display: 'flex', alignItems: 'center', gap: 8, fontSize: 13, padding: '5px 0', cursor: 'pointer', marginTop: k === 'nouveau' ? 8 : 0 }}>
            <input type="checkbox" checked={b[k] !== false} onChange={(e) => maj({ [k]: e.target.checked } as Partial<NlBloc>)} style={{ accentColor: ACCENT, margin: 0 }} />
            {l}
          </label>
        ))}
      </>}
    </div>
  )
}

/* ------------------------------------------------------------------ envoi */

function EnvoiNl(p: {
  edition: NlEdition; type?: NlType; blocs: NlBloc[]; objet: string
  candidats: Candidate[]; lieuCle: (c: Candidate) => string; lieuLabel: (c: Candidate) => string; vivant: (c: Candidate) => boolean; etapeSig: number | null
  onFerme: () => void; onVoirLangue: (l: 'nl' | 'en') => void; onEnvoyee: (e: NlEdition) => void
}) {
  const ctx = p.edition.contexte
  const [pour, setPour] = useState<NlPublic[]>(p.type?.pour ?? ['en_cours'])
  const signataire = ctx.candidat ? p.candidats.find((c) => c.name === ctx.candidat) : undefined
  const lieuK = ctx.oppId ? `o:${ctx.oppId}` : signataire ? p.lieuCle(signataire) : null
  // Lieu choisi à l'envoi (clé lieuDe) : restreint le public ; '' = tous les lieux.
  const [lieu, setLieu] = useState('')
  const lieuPub = lieu || lieuK
  // Les contacts des agences (public « Agences immobilières ») : lus à la demande.
  const [agences, setAgences] = useState<Candidate[]>([])
  useEffect(() => {
    if (!pour.includes('agences') || agences.length) return
    void contactsAgencesNl().then((r) => setAgences((r.d?.contacts ?? []).map(contactEnLigne)))
  }, [pour.join()])
  const dans = (k: NlPublic, c: Candidate, l: string | null = lieuPub): boolean => {
    if (k === 'agences') return estAgence(c)
    if (estAgence(c)) return false
    switch (k) {
      case 'lieu': return l != null && c.name !== ctx.candidat && p.lieuCle(c) === l
      case 'en_cours': return !estFerme(c) && p.vivant(c)
      case 'dormants': return !estFerme(c) && !p.vivant(c)
      case 'newsletter': return (c.leadStatus ?? '').trim().toLowerCase() === 'newsletter'
      case 'signes': return aSigne(c, p.etapeSig)
      case 'tous': return !estFerme(c)
      case 'leads': return true
    }
  }
  const adr = (c: Candidate) => (c.email ?? '').trim().toLowerCase()
  const liste = useMemo(() => {
    const vus = new Set<string>()
    const out: Candidate[] = []
    for (const c of [...p.candidats, ...(pour.includes('agences') ? agences : [])]) {
      // Retiré de la liste de diffusion : n'apparaît plus nulle part.
      if (c.nlChoix === 'retire') continue
      // une agence n'appartient à aucun lieu : le filtre de lieu ne l'écarte pas
      if (lieu && !estAgence(c) && p.lieuCle(c) !== lieu) continue
      if (!pour.some((k) => dans(k, c))) continue
      const k = adr(c) || 'nom:' + c.name
      if (vus.has(k)) continue
      vus.add(k); out.push(c)
    }
    return out.sort((a, b) => a.name.localeCompare(b.name, 'fr'))
  }, [p.candidats, agences, pour.join(), lieu])
  // Les lieux proposés : tous ceux des fiches, chacun avec ce que le public y compte.
  const lieux = useMemo(() => {
    const m = new Map<string, { label: string; vus: Set<string> }>()
    for (const c of p.candidats) {
      if (c.nlChoix === 'retire') continue
      const k = p.lieuCle(c)
      if (!m.has(k)) m.set(k, { label: p.lieuLabel(c), vus: new Set() })
      if (pour.some((x) => dans(x, c, k))) m.get(k)!.vus.add(adr(c) || 'nom:' + c.name)
    }
    return Array.from(m, ([k, v]) => ({ k, label: v.label, n: v.vus.size }))
      .sort((a, b) => (a.label === 'Sans lieu' ? 1 : 0) - (b.label === 'Sans lieu' ? 1 : 0) || a.label.localeCompare(b.label, 'fr'))
  }, [p.candidats, pour.join()])
  // « Ne pas envoyer » (liste de diffusion) vaut pour toutes les newsletters : visible, pas cochable.
  const envoyable = (c: Candidate) => !!adr(c) && !c.nlStop && c.nlChoix !== 'non'
  const [coches, setCoches] = useState<Set<string>>(new Set())
  useEffect(() => { setCoches(new Set(liste.filter(envoyable).map(adr))) }, [liste])
  const vises = liste.filter((c) => envoyable(c) && coches.has(adr(c)))
  const sansMail = liste.filter((c) => !adr(c))
  const desinscrits = liste.filter((c) => adr(c) && c.nlStop)
  const exclusListe = liste.filter((c) => adr(c) && !c.nlStop && c.nlChoix === 'non')
  const [cherche, setCherche] = useState('')
  const langues = Array.from(new Set(vises.map((c) => c.lang || 'fr'))).filter((l) => l !== 'fr') as ('nl' | 'en')[]
  const [manques, setManques] = useState<Record<string, number | null>>({})
  const [absents, setAbsents] = useState(false)
  useEffect(() => {
    apercuNl({ blocs: p.blocs, objet: p.objet, contexte: ctx, lang: 'fr' }).then((r) => setAbsents(!!r?.chiffresAbsents))
  }, [])
  useEffect(() => {
    for (const l of langues) {
      if (l in manques) continue
      setManques((m) => ({ ...m, [l]: null }))
      apercuNl({ blocs: p.blocs, objet: p.objet, contexte: ctx, lang: l }).then((r) => setManques((m) => ({ ...m, [l]: r ? r.manques.length : 0 })))
    }
  }, [langues.join()])
  const [etat, setEtat] = useState<{ fait: number; total: number } | null>(null)
  const [bilan, setBilan] = useState<NlEnvoi | null>(null)

  useEffect(() => {
    const k = (e: KeyboardEvent) => { if (e.key === 'Escape' && !etat) { e.stopPropagation(); p.onFerme() } }
    window.addEventListener('keydown', k, true)
    return () => window.removeEventListener('keydown', k, true)
  }, [etat])

  const envoyer = async () => {
    const adrs = vises.map(adr)
    if (!adrs.length || etat) return
    const ou = lieu ? ` — ${lieux.find((x) => x.k === lieu)?.label ?? ''}` : ''
    if (!window.confirm(`Envoyer « ${p.edition.titre} » à ${adrs.length} destinataire${adrs.length > 1 ? 's' : ''}${ou} ?`)) return
    const tot: NlEnvoi = { ok: true, sent: 0, failed: 0, errors: [], untranslated: [], unsubscribed: [], exclus: [], deja: 0 }
    setEtat({ fait: 0, total: adrs.length })
    let derniere: NlEdition | undefined
    for (let i = 0; i < adrs.length; i += 40) {
      const lot = adrs.slice(i, i + 40)
      const r = await envoyerNl(p.edition.id, lot, i + 40 >= adrs.length)
      if (!r.ok) { tot.ok = false; tot.message = r.message; break }
      tot.sent += r.sent; tot.failed += r.failed; tot.deja += r.deja
      tot.errors.push(...r.errors); tot.untranslated.push(...r.untranslated); tot.unsubscribed.push(...r.unsubscribed); tot.exclus?.push(...(r.exclus ?? []))
      if (r.edition) derniere = r.edition
      setEtat({ fait: Math.min(adrs.length, i + 40), total: adrs.length })
    }
    setEtat(null); setBilan(tot)
    if (derniere) p.onEnvoyee(derniere)
  }

  const col: React.CSSProperties = { flex: '0 0 auto', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }
  const pastille = (t: string, fond: string, fg: string) => <span style={{ ...col, width: 92, textAlign: 'center', fontSize: '10.5px', fontWeight: 400, background: fond, color: fg, borderRadius: 6, padding: '2px 0' }}>{t}</span>
  const puce = (on: boolean, inactif = false): React.CSSProperties => ({ border: `1px solid ${on ? '#1C1A17' : 'rgba(34,34,34,.16)'}`, background: on ? '#1C1A17' : '#fff', color: on ? '#fff' : '#5C5852', borderRadius: 8, padding: '5px 11px', fontSize: 12.5, cursor: inactif ? 'not-allowed' : 'pointer', fontFamily: 'inherit', opacity: inactif ? 0.45 : 1 })
  const q = cherche.trim().toLowerCase()
  const montres = q ? liste.filter((c) => [c.name, c.email].some((v) => (v ?? '').toLowerCase().includes(q))) : liste
  const noms = (xs: string[]) => xs.slice(0, 8).join(', ') + (xs.length > 8 ? `, +${xs.length - 8}` : '')

  return (
    <div className="crm-plein-fond" style={{ position: 'fixed', inset: 0, background: 'rgba(0,0,0,.45)', zIndex: 250, display: 'flex', alignItems: 'center', justifyContent: 'center', padding: 16 }}
      onClick={(e) => { if (e.target === e.currentTarget && !etat) p.onFerme() }}>
      <div role="dialog" aria-modal="true" style={{ background: '#fff', borderRadius: 12, width: 'min(860px, 96vw)', maxHeight: '92vh', overflowY: 'auto', padding: '22px 26px', boxShadow: '0 20px 60px rgba(0,0,0,.25)' }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, marginBottom: 14 }}>
          <b style={{ fontSize: 17, flex: 1, minWidth: 0 }}>Envoyer « {p.edition.titre} »</b>
          {!etat && <button type="button" onClick={p.onFerme} aria-label="Fermer" style={{ border: 'none', background: 'none', fontSize: 18, cursor: 'pointer', color: MUT }}>✕</button>}
        </div>

        {bilan ? (
          <div style={{ fontSize: 13.5, lineHeight: 1.7 }}>
            {bilan.sent > 0 && <div style={{ color: VERT, fontWeight: 400 }}>✓ Envoyée à {bilan.sent} destinataire{bilan.sent > 1 ? 's' : ''}.</div>}
            {!bilan.ok && <div style={{ color: ROUGE }}>⚠ Envoi interrompu : {bilan.message}</div>}
            {bilan.failed > 0 && <div style={{ color: ROUGE }}>{bilan.failed} échec{bilan.failed > 1 ? 's' : ''} : {bilan.errors.slice(0, 6).map((e) => `${e.email} (${e.error})`).join(' · ')}</div>}
            {bilan.untranslated.length > 0 && <div style={{ color: ROUGE }}>Non envoyée faute de traduction : {noms(bilan.untranslated)}.</div>}
            {bilan.unsubscribed.length > 0 && <div style={{ color: MUT }}>Désinscrits, écartés : {noms(bilan.unsubscribed)}.</div>}
            {(bilan.exclus?.length ?? 0) > 0 && <div style={{ color: MUT }}>« Ne pas envoyer » dans la liste de diffusion, écartés : {noms(bilan.exclus ?? [])}.</div>}
            {bilan.deja > 0 && <div style={{ color: MUT }}>{bilan.deja} l’avaient déjà reçue.</div>}
            <div style={{ display: 'flex', justifyContent: 'flex-end', marginTop: 16 }}>
              <button type="button" onClick={p.onFerme} style={{ border: 'none', background: ACCENT, color: '#fff', borderRadius: 8, padding: '9px 18px', fontSize: 13, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>Fermer</button>
            </div>
          </div>
        ) : <>
          <div style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap' }}>
            <span style={{ fontSize: 12, color: MUT, width: 40 }}>Pour</span>
            {PUBLICS.map((x) => {
              const on = pour.includes(x.k)
              const inactif = x.k === 'lieu' && !lieuPub
              return <button type="button" key={x.k} disabled={inactif || !!etat} style={puce(on, inactif)}
                title={inactif ? 'Choisissez un lieu ci-dessous' : x.k === 'lieu' && lieu ? 'Tous les candidats du lieu choisi, dossiers arrêtés compris' : x.titre}
                onClick={() => setPour((xs) => (on ? (xs.length > 1 ? xs.filter((k) => k !== x.k) : xs) : [...xs, x.k]))}>{x.label}</button>
            })}
          </div>
          <div style={{ display: 'flex', gap: 10, alignItems: 'center', marginTop: 10 }}>
            <span style={{ fontSize: 12, color: MUT, width: 40 }}>Lieu</span>
            <select value={lieu} disabled={!!etat} onChange={(e) => {
              const l = e.target.value
              setLieu(l)
              // Sans lieu choisi ni lieu d'événement, « Candidats du lieu » ne vise plus personne.
              if (!l && !lieuK) setPour((xs) => (xs.length > 1 ? xs.filter((k) => k !== 'lieu') : xs.map((k) => (k === 'lieu' ? 'en_cours' : k))))
            }}
              style={{ flex: '0 1 320px', minWidth: 0, border: `1px solid ${lieu ? ACCENT : 'rgba(34,34,34,.16)'}`, background: '#fff', color: '#1C1A17', borderRadius: 8, padding: '6px 10px', fontSize: 12.5, fontFamily: 'inherit', cursor: 'pointer' }}>
              <option value="">Tous les lieux</option>
              {lieux.map((x) => <option key={x.k} value={x.k}>{x.label} ({x.n})</option>)}
            </select>
          </div>

          <div style={{ border: '1px solid rgba(34,34,34,.12)', borderRadius: 12, marginTop: 14, overflow: 'hidden' }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', padding: '9px 12px', background: '#FBF9F5', borderBottom: '1px solid rgba(34,34,34,.08)' }}>
              <span style={{ fontSize: '12.5px', fontWeight: 400 }}>Destinataires</span>
              <span style={{ fontSize: '12px', color: MUT }}><b style={{ color: '#1C1A17' }}>{vises.length}</b> coché{vises.length > 1 ? 's' : ''} sur {liste.length}</span>
              <span style={{ marginLeft: 'auto', display: 'inline-flex', gap: 12 }}>
                <button type="button" style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, fontWeight: 400, fontSize: 12, cursor: 'pointer', fontFamily: 'inherit' }}
                  onClick={() => setCoches((xs) => { const n = new Set(xs); for (const c of montres) if (envoyable(c)) n.add(adr(c)); return n })}>Tout cocher</button>
                <button type="button" style={{ border: 'none', background: 'none', padding: 0, color: ACCENT, fontWeight: 400, fontSize: 12, cursor: 'pointer', fontFamily: 'inherit' }}
                  onClick={() => setCoches((xs) => { const n = new Set(xs); for (const c of montres) n.delete(adr(c)); return n })}>Tout décocher</button>
              </span>
            </div>
            {liste.length > 8 && (
              <div style={{ padding: '8px 12px 0' }}>
                <input value={cherche} onChange={(e) => setCherche(e.target.value)} placeholder="🔍 Chercher un nom, une adresse…"
                  style={{ width: '100%', boxSizing: 'border-box', border: '1px solid rgba(34,34,34,.14)', borderRadius: 8, padding: '7px 10px', fontSize: '12.5px', fontFamily: 'inherit' }} />
              </div>
            )}
            <div style={{ maxHeight: 260, overflowY: 'auto', padding: '4px 0' }}>
              {montres.map((c) => {
                const ok = envoyable(c)
                const on = ok && coches.has(adr(c))
                return (
                  <label key={adr(c) || c.name} style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '6px 12px', cursor: ok ? 'pointer' : 'default', opacity: on ? 1 : 0.55 }}>
                    <input type="checkbox" checked={on} disabled={!ok} style={{ flex: '0 0 auto', width: 16, height: 16, margin: 0, accentColor: ACCENT }}
                      onChange={() => setCoches((xs) => { const n = new Set(xs); if (n.has(adr(c))) n.delete(adr(c)); else n.add(adr(c)); return n })} />
                    <span style={{ flex: '1 1 0', minWidth: 0, fontSize: 13, fontWeight: 400, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{c.name}</span>
                    <span style={{ ...col, width: 220, fontSize: 12, color: adr(c) ? '#5C5852' : PALE }}>{c.email || 'pas d’adresse e-mail'}</span>
                    <span style={{ ...col, width: 26, fontSize: '10.5px', fontWeight: 400, color: '#2E5E8C' }}>{c.lang && c.lang !== 'fr' ? c.lang.toUpperCase() : ''}</span>
                    {c.nlStop ? pastille('désinscrit', '#EDE7DE', MUT) : !adr(c) ? pastille('sans e-mail', '#FBF6EC', '#8A6215') : c.nlChoix === 'non' ? pastille('ne reçoit pas', '#FFF4E0', '#9A5B00') : c.closed ? pastille('arrêté', '#EDE7DE', MUT) : <span style={{ ...col, width: 92 }} />}
                  </label>
                )
              })}
              {montres.length === 0 && <div style={{ padding: '10px 12px', fontSize: 12, color: PALE }}>{q ? `Personne ne correspond à « ${cherche} ».` : 'Personne dans ce public.'}</div>}
            </div>
          </div>

          {sansMail.length > 0 && (
            <div style={{ fontSize: '11.5px', color: '#8A6215', background: '#FBF6EC', border: '1px solid #EAD9B8', borderRadius: 10, padding: '8px 12px', marginTop: 8, lineHeight: 1.5 }}>
              <b>{sansMail.length}</b> sans adresse e-mail : {noms(sansMail.map((c) => c.name))}.
            </div>
          )}
          {desinscrits.length > 0 && (
            <div style={{ fontSize: '11.5px', color: MUT, background: '#FBF9F5', borderRadius: 10, padding: '8px 12px', marginTop: 8, lineHeight: 1.5 }}>
              <b>{desinscrits.length}</b> désinscrit{desinscrits.length > 1 ? 's' : ''} des newsletters : {noms(desinscrits.map((c) => c.name))}.
            </div>
          )}
          {exclusListe.length > 0 && (
            <div style={{ fontSize: '11.5px', color: '#9A5B00', background: '#FFF8EC', borderRadius: 10, padding: '8px 12px', marginTop: 8, lineHeight: 1.5 }}>
              <b>{exclusListe.length}</b> sur « Ne pas envoyer » dans la liste de diffusion : {noms(exclusListe.map((c) => c.name))}.
            </div>
          )}
          {langues.map((l) => {
            const n = vises.filter((c) => c.lang === l).length
            const m = manques[l]
            return m ? (
              <div key={l} style={{ fontSize: '11.5px', color: ROUGE, background: '#FBEFEF', border: '1px solid #EBCACA', borderRadius: 10, padding: '8px 12px', marginTop: 8, lineHeight: 1.5 }}>
                ⚠ {m} texte{m > 1 ? 's' : ''} sans traduction en {LANGUES[l]} : {n} destinataire{n > 1 ? 's' : ''} ne la recevr{n > 1 ? 'ont' : 'a'} pas si l’IA ne peut pas les traduire à l’envoi.
                <button type="button" onClick={() => p.onVoirLangue(l)} style={{ marginLeft: 8, border: 'none', background: 'none', color: ACCENT, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', padding: 0 }}>Voir en {l.toUpperCase()}</button>
              </div>
            ) : m === 0 ? (
              <div key={l} style={{ fontSize: '11.5px', color: '#2E5E8C', background: '#EEF3FA', border: '1px solid rgba(46,94,140,.22)', borderRadius: 10, padding: '8px 12px', marginTop: 8 }}>
                {n} destinataire{n > 1 ? 's' : ''} la recevr{n > 1 ? 'ont' : 'a'} en {LANGUES[l]}.
              </div>
            ) : null
          })}
          {absents && (
            <div style={{ fontSize: '11.5px', color: '#8A5A12', background: '#FBF4E6', border: '1px solid #EAD9B8', borderRadius: 10, padding: '8px 12px', marginTop: 8 }}>
              ⚠ Chiffres du Cockpit indisponibles : le bloc de chiffres ne partira pas.
            </div>
          )}

          {etat && (
            <div style={{ marginTop: 14 }}>
              <div style={{ height: 6, background: '#EDE7DE', borderRadius: 8, overflow: 'hidden' }}>
                <div style={{ width: `${Math.round((etat.fait / etat.total) * 100)}%`, height: '100%', background: ACCENT, transition: 'width .3s' }} />
              </div>
              <div style={{ fontSize: 12, color: MUT, marginTop: 6 }}>Envoi… {etat.fait} / {etat.total}</div>
            </div>
          )}
          <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 10, marginTop: 16 }}>
            {!etat && <button type="button" onClick={p.onFerme} style={{ border: 'none', background: 'none', color: ACCENT, fontWeight: 400, fontSize: 13, cursor: 'pointer', fontFamily: 'inherit' }}>Annuler</button>}
            <button type="button" onClick={envoyer} disabled={!vises.length || !!etat}
              style={{ border: 'none', background: vises.length && !etat ? ACCENT : '#D9D3CA', color: '#fff', borderRadius: 8, padding: '9px 18px', fontSize: 13, fontWeight: 400, cursor: vises.length && !etat ? 'pointer' : 'not-allowed', fontFamily: 'inherit' }}>
              {etat ? 'Envoi…' : `Envoyer à ${vises.length}`}</button>
          </div>
        </>}
      </div>
    </div>
  )
}
