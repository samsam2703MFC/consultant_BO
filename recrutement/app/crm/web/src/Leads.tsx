/**
 * Écran « Leads » — les demandes arrivées par les formulaires de prospects
 * Facebook / Instagram (Meta Lead Ads). Demande client : « dans le menu mettre
 * Lead, là un bouton rafraîchir et mettre le mapping formulaire sous forme de
 * liste à valider ».
 *
 * Quatre blocs, du geste quotidien au geste unique :
 *  · « ↻ Rafraîchir » : le rattrapage horaire du cron, tout de suite (trois
 *    jours) — silencieux tant que le rattrapage automatique n'a pas démarré ;
 *  · « Formulaires à valider » (repliée d'office, son en-tête dit combien
 *    attendent) : la langue et l'emplacement de chaque formulaire, ligne par ligne. Une suggestion n'est jamais enregistrée
 *    d'office : elle attend « Valider » ;
 *  · « Derniers leads reçus » : le journal. Un clic déplie ce que la personne
 *    a répondu et ce que porte sa fiche (emplacement, e-mail, téléphone) ;
 *    « Compléter la fiche » ouvre le formulaire « Nouveau candidat » DÉJÀ EN
 *    PLACE, prérempli — il complète la fiche existante au lieu d'en créer une
 *    seconde, ou crée celle d'un lead « sans e-mail » une fois l'adresse
 *    obtenue au téléphone. Filtre « À rattacher » (fiches ouvertes sans
 *    emplacement), ouvert d'office quand il n'est pas vide. Chaque lead garde
 *    TOUTES ses réponses (journal `reponses`) ; « Récupérer e-mails et
 *    réponses » les relit chez Meta pour les leads arrivés avant, et
 *    « Exporter » sort la liste affichée en tableau (une colonne par question) ;
 *  · « Récupérer tous mes leads chez Meta » (section repliée, « ↻ Rafraîchir »
 *    sur sa ligne de titre, ouverte d'elle-même quand un passage rapporte du
 *    nouveau) : tous les formulaires (actifs et archivés), tout ce que Meta
 *    garde (≈ 90 jours), passages enchaînés jusqu'au bout, puis les réponses
 *    des leads déjà là ; et, pour les leads plus anciens, un FICHIER exporté
 *    de Meta (CSV / UTF-16).
 * La CONNEXION (jetons, adresse de rappel, destinataires) reste dans
 * Paramètres → Intégrations : un réglage, un seul endroit.
 */
import { useEffect, useMemo, useRef, useState } from 'react'
import { metaRefresh, metaSync, metaJournalComplet, metaRelire, metaForms, metaFichier, metaDiagnostic, type MetaDiagnostic, lireFichierLeads, type MetaFichierBilan, saveSettings, type AiSettings, type MetaBilan, type MetaLeadLog, type MetaForm, type MetaFormCfg, type MetaEmplacement, type MetaRelecture } from './api'
import { PENDING_ZONE, type Candidate } from './data'

/** Emplacement qu'on peut donner à un lead : actif (ni archivé ni attribué). */
export type LieuActif = { id: number; label: string; city: string; spot: string }

const ACCENT = '#8D1D2C'
const FONT = "'Gotham',-apple-system,system-ui,sans-serif"

const eyebrow: React.CSSProperties = { fontSize: '11px', letterSpacing: '.16em', textTransform: 'uppercase', color: '#B8B2A8', fontWeight: 600, margin: 0 }
const h1: React.CSSProperties = { fontSize: '30px', fontWeight: 400, letterSpacing: '-.02em', margin: '4px 0 0' }
const card: React.CSSProperties = { background: '#fff', border: '1px solid rgba(35,34,32,.1)', borderRadius: 16, padding: '18px 20px', marginBottom: 18 }
const titre: React.CSSProperties = { fontSize: '15.5px', fontWeight: 600, color: '#232220', margin: 0 }
const sousTitre: React.CSSProperties = { fontSize: '12.5px', color: '#8A847C', margin: '3px 0 0', lineHeight: 1.55 }
const groupe: React.CSSProperties = { fontSize: '11px', letterSpacing: '.12em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 700 }
const btn: React.CSSProperties = { background: '#fff', border: '1px solid rgba(35,34,32,.14)', color: '#5C5950', borderRadius: 8, padding: '7px 13px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }
const primary: React.CSSProperties = { background: ACCENT, color: '#fff', border: 'none', borderRadius: 999, padding: '9px 18px', fontSize: '13px', fontWeight: 600, cursor: 'pointer', fontFamily: FONT }
const lien: React.CSSProperties = { border: 'none', background: 'none', padding: 0, color: ACCENT, fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit', fontSize: 'inherit', textDecoration: 'underline' }
const mini: React.CSSProperties = { border: 'none', background: '#F1ECE4', borderRadius: 7, padding: '3px 9px', cursor: 'pointer', fontFamily: 'inherit', fontSize: '12px', color: '#5C5950' }
const sel: React.CSSProperties = { boxSizing: 'border-box', fontFamily: FONT, color: '#232220', background: '#F9F8F5', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, flex: '0 0 auto', padding: '6px 8px', fontSize: '12.5px' }
/** Pastille de largeur fixe : toujours rendue, même vide, pour que les
 *  colonnes restent alignées d'une ligne à l'autre (règle d'interface). */
const pill = (w: number, bg: string, fg: string): React.CSSProperties => ({ flex: '0 0 auto', width: w, boxSizing: 'border-box', textAlign: 'center', fontSize: '10.5px', fontWeight: 700, background: bg, color: fg, borderRadius: 999, padding: '3px 6px', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' })
const vide = (w: number): React.CSSProperties => ({ flex: '0 0 auto', width: w, textAlign: 'center', color: '#CFC8BC', fontSize: '12px' })

/** Statut d'un lead au journal (table fl_meta_leads de l'API franchise). */
const META_STATUT: Record<string, [string, string, string]> = {
  ok: ['✓ fiche créée', '#E7F2EA', '#1A6629'],
  existant: ['déjà suivi', '#F1ECE4', '#5C5950'],
  erreur: ['erreur', '#FBEEEF', '#9B2C2C'],
  // Terminal : pas d'adresse valide, donc pas de fiche, et jamais retenté.
  // L'équipe a reçu le numéro par e-mail ; il est aussi rappelé ici.
  sans_email: ['sans e-mail', '#FBEEEF', '#9B2C2C'],
  // Effacé à la demande de la personne (RGPD) : la ligne reste, vidée, pour
  // que le rattrapage ne la réimporte pas.
  efface: ['effacé (RGPD)', '#F1ECE4', '#8A847C'],
  recu: ['en cours', '#EEF3FA', '#2E5E8C'],
  encours: ['en cours', '#EEF3FA', '#2E5E8C'],
}
/** Langues qu'on peut imposer à un formulaire ('' = celle déclarée chez Meta). */
const META_LANGUES: [Exclude<MetaFormCfg['lang'], ''>, string][] = [['fr', 'Français'], ['nl', 'Nederlands'], ['en', 'English']]

/** « AAAA-MM-JJ HH:MM:SS » → « JJ/MM HH:MM ». */
const quand = (v: string) => { const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(v); return m ? `${m[3]}/${m[2]} ${m[4]}:${m[5]}` : v }
const pl = (n: number, un: string, plusieurs: string) => (n > 1 ? plusieurs : un)

/** Minuscules sans accents : « Liège » et « liege » sont le même mot. */
const sansAccent = (t: string) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
/** Mot entier, comme côté serveur : « Ath » n'est pas « Athus ». */
const contientMot = (texte: string, mot: string) => {
  const m = sansAccent(mot).trim()
  if (m.length < 2) return false
  return new RegExp(`(^|[^a-z0-9])${m.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}([^a-z0-9]|$)`).test(texte)
}
/** Emplacements qu'un texte nomme (ville en mot entier ; la ville et le
 *  quartier l'emportent sur la ville seule). */
const nommes = (texte: string, lieux: LieuActif[]): LieuActif[] => {
  const t = sansAccent(texte)
  const notes = lieux.map((l) => ({ l, n: contientMot(t, l.city) ? 1 + (l.spot.trim() && contientMot(t, l.spot) ? 1 : 0) : 0 })).filter((x) => x.n > 0)
  const max = Math.max(0, ...notes.map((x) => x.n))
  return notes.filter((x) => x.n === max).map((x) => x.l)
}
/**
 * Emplacements suggérés pour un lead. D'abord ce que la PERSONNE a écrit
 * (`dit`) ; à défaut seulement, l'en-tête (`entete` : formulaire, campagne et
 * ses magasins) — sinon « Campagne liée à : Namur, Wavre » proposait Wavre à
 * qui avait répondu « Namur ». Une suggestion, jamais un choix : rien n'est
 * présélectionné, on clique pour la prendre — le serveur n'a pas su trancher,
 * ce n'est pas au navigateur de le faire en silence.
 */
export const suggererLieux = (dit: string[], entete: string[], lieux: LieuActif[]): LieuActif[] => {
  const parLui = nommes(dit.join('\n'), lieux)
  return parLui.length ? parLui : nommes(entete.join('\n'), lieux)
}
/** Même chose d'après les notes de la fiche : les réponses sont sous la ligne
 *  vide de la note d'arrivée, et « Emplacement souhaité » est dit par elle. */
const suggestions = (l: MetaLeadLog, notes: { text: string }[], lieux: LieuActif[]): LieuActif[] => {
  const dit: string[] = (l.reponses ?? []).map((r) => `${r.label} : ${r.valeur}`)
  const entete: string[] = [l.form, l.campaign]
  for (const n of notes) {
    if (/^Emplacement souhaité/i.test(n.text.trim())) { dit.push(n.text); continue }
    const i = n.text.indexOf('\n\n')
    if (i < 0) entete.push(n.text)
    else { entete.push(n.text.slice(0, i)); dit.push(n.text.slice(i + 2)) }
  }
  return suggererLieux(dit, entete, lieux)
}
/** Notes posées par l'arrivée du lead (réponses, emplacement souhaité). */
const notesDuLead = (c: Candidate) => c.notes.filter((n) => /^Formulaire (Facebook|Instagram)$/i.test((n.author || '').trim()))

/**
 * Cellule d'export CSV (Excel). Un numéro (« +32 470… », « 0470… ») est écrit
 * ="…" : sinon Excel le prend pour un nombre (le 0 et le + disparaissent) ou
 * une formule. Toute autre valeur qui commencerait par = + - @ est neutralisée
 * par une apostrophe : ce sont des réponses venues de l'extérieur, une
 * « formule » glissée dans un formulaire ne doit rien exécuter.
 */
const cellule = (v: string) => {
  const t = (v ?? '').replace(/\r?\n/g, ' ').trim()
  if (/^[+0][\d\s().\/-]{6,}$/.test(t)) return `"=""${t}"""`
  const sur = /^[=+\-@\t]/.test(t) ? `'${t}` : t
  return `"${sur.replace(/"/g, '""')}"`
}
/** Champs déjà en colonnes fixes dans l'export : pas une seconde fois. */
const COORD_EXPORT = new Set(['Nom complet', 'Prénom', 'Nom', 'E-mail', 'Téléphone', 'Code postal'])
/** Code postal d'après ses réponses (« Code postal », « Postcode », « Zip »…). */
const cpDesReponses = (rs: { label: string; valeur: string }[] | null | undefined) =>
  (rs ?? []).find((r) => /code.?postal|postcode|postnummer|zip/i.test(r.label) && /^\s*\d{4,5}\s*$/.test(r.valeur))?.valeur.trim() ?? ''
/** Largeurs des colonnes du tableau des leads (fixes : les lignes restent alignées). */
const COL = { tel: 132, mail: 220, cp: 52, lieu: 140 }

/**
 * Où en est un formulaire :
 *  · langue  — déclaré en anglais chez Meta et laissé à « Langue de Meta » :
 *    le cas des formulaires français déclarés en_US. Jamais vert, jamais dans
 *    « Tout valider » : la langue se choisit sur la ligne ;
 *  · nouveau — aucun réglage enregistré (la suggestion n'est pas retenue) ;
 *  · perdu   — l'emplacement enregistré n'est plus actif (archivé, attribué) ;
 *  · modifie — retouché depuis l'enregistrement ;
 *  · valide  — enregistré, inchangé.
 */
type Statut = 'langue' | 'nouveau' | 'perdu' | 'modifie' | 'valide'
const STATUT_PILL: Record<Statut, [string, string, string, string]> = {
  langue: ['à valider', '#FFF4E0', '#9A5B00', 'Déclaré en anglais chez Meta : choisissez la langue sur la ligne.'],
  nouveau: ['à valider', '#FFF4E0', '#9A5B00', "Rien d'enregistré : ses leads suivent la langue de Meta, sans emplacement."],
  perdu: ['à valider', '#FFF4E0', '#9A5B00', "Son emplacement n'est plus actif : choisissez-en un autre (ou « aucun ») puis validez."],
  modifie: ['modifié', '#F1ECE4', '#5C5950', 'Retouché depuis la dernière validation : pas encore enregistré.'],
  valide: ['✓ validé', '#E7F2EA', '#1A6629', 'Enregistré : ses prochains leads prennent ce réglage.'],
}

export default function Leads({ settings, onSettings, candidates, lieux, onFormulaire, onOuvrirFiche, onReglages, onFichesChangees, version }: {
  settings: AiSettings
  onSettings: (s: AiSettings) => void
  /** Les fiches chargées : emplacement et réponses se lisent ici, à jour dès
   *  qu'on rattache (le journal du serveur ne sert qu'à défaut). */
  candidates: Candidate[]
  /** Emplacements actifs, triés : ceux qu'on peut donner à un lead. */
  lieux: LieuActif[]
  /** Ouvre le formulaire « Nouveau candidat » prérempli : il complète `fiche`
   *  quand elle existe, sinon il la crée (lead sans e-mail). `notes` = ses
   *  réponses déjà sur la fiche ; `suggestions` = emplacements qu'elles nomment. */
  onFormulaire: (l: MetaLeadLog, fiche: Candidate | null, notes: { text: string; date?: string }[], suggestions: string[]) => void
  /** Ouvre la fiche du candidat (e-mail) — la fiche reste la seule surface d'action. */
  onOuvrirFiche: (email: string) => void
  onReglages: (t: 'integrations' | 'general') => void
  /** Des fiches ont pu être créées côté serveur : relire l'état du CRM. */
  onFichesChangees: () => void
  /** Change quand une fiche a été créée ou son adresse corrigée ailleurs :
   *  le journal se relit (la ligne retrouve sa fiche). */
  version?: number
}) {
  const configure = !!settings.metaConfigured
  const rattrapageOuvert = !!settings.metaCronOuvert

  /* ---------- Derniers leads reçus ---------- */
  const [journal, setJournal] = useState<MetaLeadLog[] | null>(null)
  /** Leads du journal (tous, pas seulement les 200 affichés) sans réponses gardées. */
  const [sansReponses, setSansReponses] = useState(0)
  /** null = pas encore choisi : « À rattacher » s'il n'est pas vide, sinon « Tous ». */
  const [filtreChoisi, setFiltre] = useState<'tous' | 'rattacher' | 'rappeler' | 'erreurs' | null>(null)
  /** Ligne dépliée (réponses + fiche). */
  const [deplie, setDeplie] = useState<string | null>(null)
  const rechargerJournal = () => { void metaJournalComplet().then((d) => { setJournal(d.leads); setSansReponses(d.sansReponses) }) }

  /* ---------- Pourquoi des e-mails manquent ? (diagnostic, lecture seule) ---------- */
  const [diag, setDiag] = useState<MetaDiagnostic | null>(null)
  const [diagEnCours, setDiagEnCours] = useState(false)
  const diagnostiquer = async () => {
    if (diagEnCours) return
    setDiagEnCours(true); setDiag(null)
    setDiag(await metaDiagnostic())
    setDiagEnCours(false)
  }

  /* ---------- Récupérer e-mails et réponses (leads arrivés avant) ---------- */
  const [relit, setRelit] = useState<string | null>(null)
  const [bilanRelu, setBilanRelu] = useState<(MetaRelecture & { fini: boolean }) | null>(null)
  // Silencieux par défaut, comme l'import de l'historique : ces leads ont
  // attendu, l'accusé ne part que si l'équipe le demande.
  const [accuseRelu, setAccuseRelu] = useState(false)
  const recuperer = async () => {
    if (relit) return
    setBilanRelu(null)
    const total: MetaRelecture = { ok: true, relus: 0, reponses: 0, crees: 0, existants: 0, sansEmail: 0, illisibles: 0, restants: 0, error: null }
    let avant = Infinity
    // Passages de 40 leads, enchaînés tant qu'il en reste et que ça avance.
    for (let tour = 0; tour < 25; tour++) {
      setRelit(`Lecture chez Meta… ${total.relus} lead${(total.relus ?? 0) > 1 ? 's' : ''} relu${(total.relus ?? 0) > 1 ? 's' : ''}`)
      const r = await metaRelire(!accuseRelu)
      if (!r.ok) { total.ok = false; total.error = r.error ?? 'échec'; break }
      for (const k of ['relus', 'reponses', 'crees', 'existants', 'sansEmail', 'illisibles'] as const) total[k] = (total[k] ?? 0) + (r[k] ?? 0)
      if (r.error && !total.error) total.error = r.error
      total.restants = r.restants ?? 0
      if (!total.restants || (r.relus ?? 0) === 0 || total.restants >= avant) break
      avant = total.restants
    }
    setRelit(null)
    // Rien à relire : pas de bilan « 0 lead complété ».
    if (total.ok && !total.relus && !total.restants) { setBilanRelu(null); return }
    setBilanRelu({ ...total, fini: !total.restants })
    rechargerJournal()
    if ((total.crees ?? 0) + (total.existants ?? 0) > 0) onFichesChangees()
  }
  useEffect(() => { rechargerJournal() }, [version])  // eslint-disable-line react-hooks/exhaustive-deps

  /* ---------- Rafraîchir ---------- */
  const [rafraichit, setRafraichit] = useState(false)
  const [bilan, setBilan] = useState<(MetaBilan & { a: string }) | null>(null)

  /* ---------- Formulaires à valider ---------- */
  const [data, setData] = useState<{ forms: MetaForm[]; emplacements: MetaEmplacement[] } | null>(null)
  const [lecture, setLecture] = useState(false)
  const [erreurForms, setErreurForms] = useState<string | null>(null)
  /** Réglage ENREGISTRÉ de chaque formulaire (null = jamais validé). */
  const [ref, setRef] = useState<Record<string, MetaFormCfg | null>>({})
  /** Ce que l'écran montre (suggestion comprise) — ce que « Valider » enverra. */
  const [choix, setChoix] = useState<Record<string, MetaFormCfg>>({})
  /** Emplacement enregistré devenu inactif : dit, jamais effacé en silence. */
  const [perdu, setPerdu] = useState<Record<string, string | null>>({})
  /** Lignes retouchées depuis la lecture : « Actualiser la liste » les garde. */
  const [touche, setTouche] = useState<Set<string>>(new Set())
  /** Emplacements refusés par le serveur depuis la lecture (attribués entre-temps). */
  const [inactifs, setInactifs] = useState<Set<number>>(new Set())
  // Un enregistrement à la fois : le serveur fusionne (lecture puis écriture du
  // réglage) ; deux « Valider » en vol, le second pouvait effacer le premier.
  const [valide, setValide] = useState(false)
  const [msgForms, setMsgForms] = useState<{ ok: boolean; text: string } | null>(null)
  // Section repliée d'office (demande client) : son en-tête dit seul s'il
  // reste des formulaires à valider ; le tableau des leads remonte d'autant.
  const [formsOuverts, setFormsOuverts] = useState(false)
  const choixRef = useRef(choix); choixRef.current = choix
  const toucheRef = useRef(touche); toucheRef.current = touche

  const chargerFormulaires = async () => {
    setLecture(true); setErreurForms(null)
    const r = await metaForms()
    setLecture(false)
    if (!r.ok) { setErreurForms(r.error); return }
    const nRef: Record<string, MetaFormCfg | null> = {}
    const nChoix: Record<string, MetaFormCfg> = {}
    const nPerdu: Record<string, string | null> = {}
    for (const f of r.forms) {
      nRef[f.id] = f.saved ? { lang: f.lang, oppId: f.oppId } : null
      // Jamais validé : l'emplacement que son nom désigne est PRÉREMPLI, rien
      // n'est retenu avant « Valider ».
      nChoix[f.id] = !f.saved && f.suggestion ? { lang: f.lang, oppId: f.suggestion.oppId } : { lang: f.lang, oppId: f.oppId }
      nPerdu[f.id] = f.oppPerdu ?? null
    }
    // Relire la liste ne jette pas ce qu'on était en train de régler : les
    // lignes retouchées et toujours listées gardent leur saisie.
    const gardees = [...toucheRef.current].filter((id) => id in nChoix && choixRef.current[id])
    for (const id of gardees) nChoix[id] = choixRef.current[id]
    setData({ forms: r.forms, emplacements: r.emplacements })
    setRef(nRef); setChoix(nChoix); setPerdu(nPerdu); setTouche(new Set(gardees)); setInactifs(new Set())
    setMsgForms(gardees.length ? { ok: true, text: `Liste relue chez Meta — ${gardees.length} ${pl(gardees.length, 'modification non validée conservée', 'modifications non validées conservées')}.` } : null)
  }
  // Chargée d'office à l'ouverture : c'est la liste à valider, pas une option.
  useEffect(() => { if (configure) void chargerFormulaires() }, [configure])

  const statutDe = (f: MetaForm): Statut => {
    const c = choix[f.id] ?? { lang: '', oppId: null }
    const r = ref[f.id] ?? null
    if (/^en/i.test(f.locale) && c.lang === '') return 'langue'
    if (r === null) return 'nouveau'
    if (r.lang !== c.lang || (r.oppId ?? null) !== (c.oppId ?? null)) return 'modifie'
    if (perdu[f.id] && c.oppId === null) return 'perdu'
    return 'valide'
  }
  const archive = (f: MetaForm) => f.status === 'ARCHIVED' || f.status === 'DELETED'
  /** Groupe d'après l'état ENREGISTRÉ : une ligne qu'on retouche ne saute pas. */
  const aValiderEnregistre = (f: MetaForm) => {
    const r = ref[f.id] ?? null
    return r === null || !!perdu[f.id] || (/^en/i.test(f.locale) && r.lang === '')
  }

  const changer = (id: string, p: Partial<MetaFormCfg>) => {
    setChoix((c) => ({ ...c, [id]: { ...(c[id] ?? { lang: '', oppId: null }), ...p } }))
    setTouche((t) => new Set(t).add(id))
    setMsgForms(null)
  }

  const valider = async (ids: string[]) => {
    if (!data || valide || ids.length === 0) return
    const envoi: Record<string, MetaFormCfg> = {}
    for (const id of ids) envoi[id] = choix[id] ?? { lang: '', oppId: null }
    setValide(true); setMsgForms(null)
    const r = await saveSettings({ metaForms: envoi })
    setValide(false)
    if (!r) { setMsgForms({ ok: false, text: "Échec de l'enregistrement — rien n'a été validé." }); return }
    const { warning, metaFormsRefus, ...frais } = r
    onSettings(frais)
    const reg = frais.metaForms ?? {}
    const nom = (id: string) => { const f = data.forms.find((x) => x.id === id); return `« ${f?.name || `Formulaire ${id}`} »` }
    const libelle = (opp: number) => data.emplacements.find((o) => o.id === opp)?.label || `n° ${opp}`
    // Emplacement refusé (attribué ou archivé depuis la lecture) : le serveur
    // n'enregistre pas ce formulaire, qui garde son réglage d'avant. La ligne
    // ne passe pas au vert : elle garde la langue choisie, perd l'emplacement,
    // et dit lequel n'est plus actif — la saisie reste à valider.
    const refuses = ids.filter((id) => (metaFormsRefus ?? []).includes(id))
    const faits = ids.filter((id) => !refuses.includes(id) && reg[id])
    setRef((prev) => { const n = { ...prev }; for (const id of faits) n[id] = { lang: reg[id].lang, oppId: reg[id].oppId ?? null }; return n })
    setChoix((prev) => {
      const n = { ...prev }
      for (const id of faits) n[id] = { lang: reg[id].lang, oppId: reg[id].oppId ?? null }
      for (const id of refuses) n[id] = { lang: envoi[id].lang, oppId: null }
      return n
    })
    // L'équipe a tranché : l'avertissement « n'est plus actif » s'efface, quel
    // que soit l'emplacement choisi — sauf pour un emplacement refusé à l'instant.
    setPerdu((prev) => {
      const n = { ...prev }
      for (const id of faits) n[id] = null
      for (const id of refuses) n[id] = libelle(envoi[id].oppId as number)
      return n
    })
    setTouche((prev) => { const n = new Set(prev); for (const id of faits) n.delete(id); for (const id of refuses) n.add(id); return n })
    if (refuses.length) setInactifs((prev) => { const n = new Set(prev); for (const id of refuses) n.add(envoi[id].oppId as number); return n })
    if (refuses.length) {
      const lieux = [...new Set(refuses.map((id) => `« ${libelle(envoi[id].oppId as number)} »`))]
      setMsgForms({ ok: false, text: `Rien n'a été enregistré pour ${refuses.map(nom).join(', ')} : ${lieux.join(', ')} ${pl(lieux.length, "n'est plus actif", 'ne sont plus actifs')} (archivé, attribué ou supprimé). Choisissez un autre emplacement, puis validez.`
        + (faits.length ? ` ${faits.length} autre${faits.length > 1 ? 's' : ''} formulaire${faits.length > 1 ? 's' : ''} validé${faits.length > 1 ? 's' : ''}.` : '') })
    } else if (warning) setMsgForms({ ok: false, text: warning })
    else setMsgForms({ ok: true, text: ids.length > 1 ? `${ids.length} formulaires validés — leurs prochains leads prennent ces réglages.` : `${nom(ids[0])} validé — ses prochains leads prennent ce réglage.` })
  }

  const lignes = useMemo(() => {
    if (!data) return null
    const parNom = (a: MetaForm, b: MetaForm) => (a.name || a.id).localeCompare(b.name || b.id, 'fr')
    const actifs = data.forms.filter((f) => !archive(f))
    return {
      aValider: actifs.filter(aValiderEnregistre).sort(parNom),
      valides: actifs.filter((f) => !aValiderEnregistre(f)).sort(parNom),
      archives: data.forms.filter(archive).sort((a, b) => Number(!aValiderEnregistre(a)) - Number(!aValiderEnregistre(b)) || parNom(a, b)),
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [data, ref, perdu])

  // « Tout valider » : les lignes actives à valider et toute ligne retouchée
  // (archivée comprise : une saisie ne se perd pas). Jamais une ligne dont la
  // langue reste à choisir — valider en bloc confirmerait l'anglais déclaré
  // chez Meta pour des formulaires français, l'erreur même que cet écran
  // existe pour attraper.
  const statuts: Record<string, Statut> = data ? Object.fromEntries(data.forms.map((f) => [f.id, statutDe(f)])) : {}
  const aEnvoyer = data ? data.forms.filter((f) => { const st = statuts[f.id]; return st === 'modifie' || ((st === 'nouveau' || st === 'perdu') && !archive(f)) }).map((f) => f.id) : []
  const langueAChoisir = data ? data.forms.filter((f) => statuts[f.id] === 'langue' && !archive(f)).length : 0
  // Formulaires ACTIFS dont le réglage n'est pas validé : leurs leads
  // prendraient la langue de Meta, sans emplacement. Les archivés ne reçoivent
  // plus rien, ils n'entrent pas dans le compte.
  const actifsNonValides = data ? data.forms.filter((f) => !archive(f) && statuts[f.id] !== 'valide').length : 0
  const avertirNonValides = (geste: string) => actifsNonValides === 0 || window.confirm(
    `${actifsNonValides} ${pl(actifsNonValides, 'formulaire actif n’est pas validé', 'formulaires actifs ne sont pas validés')} : les leads ${geste} maintenant prendront la langue déclarée chez Meta et n'auront pas l'emplacement de leur formulaire.\n\nContinuer quand même ?`)

  const rafraichir = async () => {
    if (rafraichit) return
    // Tant que le rattrapage automatique n'a pas démarré, Rafraîchir est
    // silencieux : rien ne part, mais la fiche garde la langue et l'emplacement
    // du moment.
    if (!rattrapageOuvert && !avertirNonValides('récupérés')) return
    setRafraichit(true); setBilan(null)
    const r = await metaRefresh()
    const t = new Date()
    setRafraichit(false)
    setBilan({ ...r, a: `${String(t.getHours()).padStart(2, '0')}:${String(t.getMinutes()).padStart(2, '0')}` })
    if (r.settings && r.settings.metaVerifyToken !== undefined) onSettings(r.settings)
    rechargerJournal(); onFichesChangees()
  }

  /* ---------- Récupérer tous mes leads chez Meta ---------- */
  // Silencieux par défaut (décision client) : des leads vieux de plusieurs
  // semaines ne doivent pas recevoir un « Dossier reçu » aujourd'hui, ni
  // l'équipe une alerte par fiche.
  const [prevenir, setPrevenir] = useState(false)
  const [importe, setImporte] = useState<string | null>(null)
  const [bilanImport, setBilanImport] = useState<MetaBilan | null>(null)
  // Section repliée d'office (client : « en drop list, avec seulement un
  // bouton Rafraîchir sur la ligne de titre ») ; elle s'ouvre d'elle-même
  // quand un passage rapporte du NOUVEAU (fiches, sans e-mail, erreurs) ou
  // qu'il reste quelque chose à voir — « rien de nouveau » la laisse fermée.
  const [recupOuvert, setRecupOuvert] = useState(false)
  const nouveauxImport = (b: MetaBilan | null) => b ? (b.crees ?? 0) + (b.existants ?? 0) + (b.sansEmail ?? 0) + (b.erreurs ?? 0) : 0
  /**
   * Tout ce que Meta garde (90 jours), de tous les formulaires, en
   * enchaînant les passages (150 fiches chacun) jusqu'à ce qu'il ne reste
   * rien — puis les réponses des leads déjà là (« Récupérer e-mails et
   * réponses »). Un lead déjà reçu n'est jamais recréé.
   */
  const toutRecuperer = async () => {
    if (importe || !avertirNonValides('importés')) return
    setBilanImport(null)
    const total: MetaBilan = { ok: true, formulaires: 0, vus: 0, crees: 0, existants: 0, sansEmail: 0, deja: 0, erreurs: 0, restants: 0, error: null, silencieux: !prevenir }
    let avant = Infinity
    for (let tour = 0; tour < 15; tour++) {
      setImporte(`Lecture chez Meta… ${total.crees} fiche${(total.crees ?? 0) > 1 ? 's' : ''} créée${(total.crees ?? 0) > 1 ? 's' : ''} jusqu'ici`)
      const r = await metaSync(90, !prevenir)
      if (r.settings && r.settings.metaVerifyToken !== undefined) onSettings(r.settings)
      if (!r.ok) { total.ok = total.crees! > 0; total.error = r.error ?? 'échec'; break }
      total.formulaires = r.formulaires; total.vus = r.vus
      for (const k of ['crees', 'existants', 'sansEmail', 'erreurs'] as const) total[k] = (total[k] ?? 0) + (r[k] ?? 0)
      if (r.error && !total.error) total.error = r.error
      total.restants = r.restants ?? 0
      // `deja` : au dernier passage, tout ce qui était déjà là.
      total.deja = r.deja
      if (!total.restants || total.restants >= avant) break
      avant = total.restants
    }
    setImporte(null); setBilanImport(total)
    if (nouveauxImport(total) > 0 || !total.ok || total.error || total.restants) setRecupOuvert(true)
    rechargerJournal(); onFichesChangees()
    // Puis les réponses (et l'e-mail retrouvé) des leads arrivés avant.
    if (total.ok) void recuperer()
  }

  /* ---------- Fichier exporté de Meta (leads de plus de 90 jours) ---------- */
  const [fichier, setFichier] = useState<{ nom: string; colonnes: string[]; lignes: Record<string, string>[] } | null>(null)
  const [erreurFichier, setErreurFichier] = useState<string | null>(null)
  const [enCoursFichier, setEnCoursFichier] = useState<string | null>(null)
  const [bilanFichier, setBilanFichier] = useState<MetaFichierBilan | null>(null)
  const choisirFichier = async (f: File | null) => {
    setFichier(null); setErreurFichier(null); setBilanFichier(null)
    if (!f) return
    try {
      const { colonnes, lignes } = lireFichierLeads(await f.arrayBuffer())
      const cols = colonnes.map((c) => c.toLowerCase())
      // Un export de Meta a toujours la colonne « id » du lead : sans elle, le
      // même lead pourrait être créé deux fois.
      if (!cols.includes('id')) { setErreurFichier(`Ce n'est pas un export de leads Meta : pas de colonne « id » (colonnes : ${colonnes.slice(0, 8).join(', ')}${colonnes.length > 8 ? '…' : ''}).`); return }
      if (!lignes.length) { setErreurFichier('Le fichier ne contient aucun lead.'); return }
      setFichier({ nom: f.name, colonnes, lignes })
    } catch { setErreurFichier('Fichier illisible.') }
  }
  const importerFichier = async () => {
    if (!fichier || enCoursFichier) return
    const total: MetaFichierBilan = { ok: true, lus: 0, crees: 0, existants: 0, sansEmail: 0, deja: 0, erreurs: 0, sansId: 0, error: null }
    for (let i = 0; i < fichier.lignes.length; i += 100) {
      setEnCoursFichier(`Import… ${i} / ${fichier.lignes.length}`)
      const r = await metaFichier(fichier.lignes.slice(i, i + 100), !prevenir)
      if (!r.ok) { total.ok = (total.lus ?? 0) > 0; total.error = r.error ?? 'échec'; break }
      for (const k of ['lus', 'crees', 'existants', 'sansEmail', 'deja', 'erreurs', 'sansId'] as const) total[k] = (total[k] ?? 0) + (r[k] ?? 0)
    }
    setEnCoursFichier(null); setBilanFichier(total)
    rechargerJournal(); onFichesChangees()
  }

  /* ---------- Santé du cron ---------- */
  // Le rattrapage automatique (et la relève, et les leads sans réponse) ne
  // dépend que de lui. Arrêté, rien ne le montrait ailleurs.
  const cronDernier = (settings.cronLastRun ?? '').trim()
  const cronT = cronDernier ? new Date(cronDernier.replace(' ', 'T')).getTime() : NaN
  const cronArrete = !cronDernier || !Number.isFinite(cronT) || Date.now() - cronT > 2 * 3600 * 1000
  const cronEchec = settings.metaCronResult && !settings.metaCronResult.ok ? settings.metaCronResult : null
  // Rattrapage horaire pas encore démarré : il attend l'import de l'historique
  // (ou trois jours après la première connexion), sinon il prendrait les leads
  // d'avant la connexion pour des leads en direct — accusé et alerte compris.
  const connecteT = settings.metaConnecteLe ? new Date(settings.metaConnecteLe.replace(' ', 'T')).getTime() : NaN
  const cronOuvreLe = Number.isFinite(connecteT) ? new Date(connecteT + 3 * 86400 * 1000).toLocaleDateString('fr-BE', { day: 'numeric', month: 'long' }) : null

  /* ---------- Journal filtré ---------- */
  // La fiche de chaque adresse, lue dans l'état du CRM — même règle que le
  // serveur et que l'ouverture : la première OUVERTE, sinon la première.
  const fiches = useMemo(() => {
    const m = new Map<string, Candidate>()
    for (const c of candidates) {
      const cle = (c.email || '').trim().toLowerCase()
      if (!cle) continue
      const deja = m.get(cle)
      if (!deja || ((deja.closed || deja.autoArchived) && !(c.closed || c.autoArchived))) m.set(cle, c)
    }
    return m
  }, [candidates])
  const ficheDe = (l: MetaLeadLog) => (l.email ? fiches.get(l.email.trim().toLowerCase()) ?? null : null)
  const ferme = (c: Candidate) => !!c.closed || !!c.autoArchived
  /** Fiche ouverte sans emplacement : à rattacher avant de commencer. */
  const aRattacher = (l: MetaLeadLog) => { const c = ficheDe(l); return !!c && !ferme(c) && c.oppId == null }
  // Les pierres tombales RGPD (« effacé ») n'ont plus aucune donnée : elles
  // restent au journal contre la réimportation, pas à l'écran.
  const tous = (journal ?? []).filter((l) => l.status !== 'efface')
  const nRattacher = tous.filter(aRattacher).length
  const nRappeler = tous.filter((l) => l.status === 'sans_email').length
  const nErreurs = tous.filter((l) => l.status === 'erreur').length
  const filtre = filtreChoisi ?? (nRattacher > 0 ? 'rattacher' : 'tous')
  const affiches = filtre === 'rattacher' ? tous.filter(aRattacher) : filtre === 'rappeler' ? tous.filter((l) => l.status === 'sans_email') : filtre === 'erreurs' ? tous.filter((l) => l.status === 'erreur') : tous
  const lieuDe = (id: number | null | undefined) => (id == null ? null : lieux.find((o) => o.id === id) ?? null)
  /** Les leads affichés, par campagne (à défaut par formulaire), comme le
   *  tableau monday.com du client ; les groupes dans l'ordre de leur lead le
   *  plus récent (la liste arrive déjà du plus récent au plus ancien). */
  const groupes = (() => {
    const m = new Map<string, { cle: string; titre: string; leads: MetaLeadLog[] }>()
    for (const l of affiches) {
      const titre = l.campaign.trim() || (l.form.trim() ? `Formulaire « ${l.form.trim()} »` : 'Sans campagne')
      const g = m.get(titre) ?? { cle: titre, titre, leads: [] }
      g.leads.push(l); m.set(titre, g)
    }
    return [...m.values()]
  })()

  /** La liste AFFICHÉE en tableau Excel : coordonnées, fiche, puis une colonne par question. */
  const exporter = () => {
    const questions: string[] = []
    for (const l of affiches) for (const r of l.reponses ?? []) if (!COORD_EXPORT.has(r.label) && !questions.includes(r.label)) questions.push(r.label)
    const tete = ['Rempli le', 'Reçu le', 'Plateforme', 'Formulaire', 'Campagne', 'Nom', 'E-mail', 'Téléphone', 'Code postal', 'Statut', 'Fiche', 'Emplacement', ...questions]
    const lignes = affiches.map((l) => {
      const c = ficheDe(l)
      const rep = new Map((l.reponses ?? []).map((r) => [r.label, r.valeur]))
      const lieu = c ? lieuDe(c.oppId)?.label ?? (c.zone && c.zone !== PENDING_ZONE ? c.zone : '') : l.fiche?.zone ?? ''
      return [(l.createdTime || '').slice(0, 16), (l.receivedAt || '').slice(0, 16),
        /insta/i.test(l.platform) ? 'Instagram' : /face|fb/i.test(l.platform) ? 'Facebook' : l.platform,
        l.form, l.campaign, c?.name || l.name, l.email || c?.email || '', l.phone || c?.phone || '', (c?.postalCode || '').trim() || cpDesReponses(l.reponses),
        (META_STATUT[l.status] ?? [l.status])[0], c?.name ?? l.fiche?.name ?? '', lieu,
        ...questions.map((q) => rep.get(q) ?? '')]
    })
    const csv = [tete, ...lignes].map((r) => r.map((v) => cellule(String(v ?? ''))).join(';')).join('\r\n')
    // BOM : sans lui, Excel lit l'UTF-8 en Windows-1252 (« RÃ©ponse »).
    const url = URL.createObjectURL(new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8' }))
    const a = document.createElement('a')
    const j = new Date()
    a.href = url; a.download = `leads-facebook-${j.getFullYear()}-${String(j.getMonth() + 1).padStart(2, '0')}-${String(j.getDate()).padStart(2, '0')}.csv`
    document.body.appendChild(a); a.click(); a.remove()
    setTimeout(() => URL.revokeObjectURL(url), 2000)
  }


  const ligneFormulaire = (f: MetaForm) => {
    const c = choix[f.id] ?? { lang: '', oppId: null }
    const st = statuts[f.id] ?? 'nouveau'
    const arch = archive(f)
    const [txt, bg, fg, aide] = STATUT_PILL[st]
    const suggere = ref[f.id] == null && f.suggestion && c.oppId === f.suggestion.oppId
    return (
      <div key={f.id} className="crm-frow" style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '9px 12px', borderBottom: '1px solid rgba(35,34,32,.05)', fontSize: '12px', opacity: arch ? 0.72 : 1 }}>
        <span className="crm-frow-nom" style={{ flex: '1 1 200px', minWidth: 0 }}>
          <span style={{ display: 'block', fontWeight: 600, color: arch ? '#8A847C' : '#232220', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }} title={f.name}>{f.name || `Formulaire ${f.id}`}</span>
          <span style={{ display: 'block', color: '#B8B2A8', fontSize: '11px' }}>n° {f.id}{arch ? ` · ${f.status === 'DELETED' ? 'supprimé' : 'archivé'} chez Meta` : ''}</span>
          {/* Langue laissée à Meta alors que Meta dit « anglais » : le cas des
              formulaires français déclarés en_US. */}
          {st === 'langue' && <span style={{ display: 'block', color: '#B4690E', fontSize: '11.5px', lineHeight: 1.4 }}>Déclaré en anglais chez Meta — vérifiez la langue (choisissez « English » s'il l'est vraiment).</span>}
          {perdu[f.id] && c.oppId === null && (
            <span style={{ display: 'block', color: '#9B2C2C', fontSize: '11.5px', lineHeight: 1.4 }}>« {perdu[f.id]} » n'est plus actif (archivé ou attribué) : ses leads n'y vont plus — choisissez un autre emplacement.</span>
          )}
          {suggere && <span style={{ display: 'block', color: '#9A5B00', fontSize: '11.5px', lineHeight: 1.4 }}>Emplacement suggéré d'après le nom : {f.suggestion!.label} — à confirmer.</span>}
        </span>
        {/* Colonnes de largeur fixe : locale Meta, langue, emplacement, statut, action. */}
        <span title="Langue déclarée chez Meta" style={pill(56, '#F1ECE4', '#8A847C')}>{f.locale || '—'}</span>
        <select aria-label={`Langue du formulaire ${f.name}`} style={{ ...sel, width: 176 }} value={c.lang} onChange={(e) => changer(f.id, { lang: e.target.value as MetaFormCfg['lang'] })}>
          <option value="">Langue de Meta ({f.metaLang})</option>
          {META_LANGUES.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
        </select>
        <select aria-label={`Emplacement du formulaire ${f.name}`} style={{ ...sel, width: 220 }} value={c.oppId ?? ''} onChange={(e) => changer(f.id, { oppId: e.target.value ? Number(e.target.value) : null })}>
          <option value="">— aucun —</option>
          {data!.emplacements.map((o) => <option key={o.id} value={o.id} disabled={inactifs.has(o.id)}>{o.label}{inactifs.has(o.id) ? ' (plus actif)' : ''}</option>)}
        </select>
        <span title={aide} style={pill(92, bg, fg)}>{txt}</span>
        <span style={{ flex: '0 0 auto', width: 84, textAlign: 'right' }}>
          {st !== 'valide' && (
            <button type="button" style={{ ...btn, padding: '5px 11px', opacity: valide || st === 'langue' ? 0.5 : 1, cursor: valide || st === 'langue' ? 'default' : 'pointer' }}
              disabled={valide || st === 'langue'} title={st === 'langue' ? "Choisissez d'abord la langue de ce formulaire." : 'Enregistrer ce formulaire seulement'}
              onClick={() => void valider([f.id])}>Valider</button>
          )}
        </span>
      </div>
    )
  }

  const resume = (b: MetaBilan) => {
    const parts: string[] = []
    if (b.crees) parts.push(`${b.crees} ${pl(b.crees, 'nouveau lead', 'nouveaux leads')}`)
    if (b.existants) parts.push(`${b.existants} déjà ${pl(b.existants, 'suivi', 'suivis')}`)
    if (b.sansEmail) parts.push(`${b.sansEmail} sans e-mail (à rappeler)`)
    if (b.erreurs) parts.push(`${b.erreurs} en erreur`)
    if (b.restants) parts.push(`${b.restants} pas encore ${pl(b.restants, 'examiné', 'examinés')} — relancez`)
    return parts
  }

  /**
   * Ligne dépliée : ce que la personne a répondu (les notes posées à son
   * arrivée, routage compris — « emplacement à trancher » y dit pourquoi le
   * serveur n'a pas choisi) et l'emplacement à donner à sa fiche.
   */
  const detailLead = (l: MetaLeadLog, c: Candidate | null) => {
    const notes = c ? notesDuLead(c) : []
    const petit: React.CSSProperties = { fontSize: '11.5px', lineHeight: 1.5, marginTop: 8 }
    let corps: React.ReactNode
    if (l.reponses && l.reponses.length) {
      // Ses réponses telles qu'elle les a données, une par ligne ; la note
      // d'arrivée (campagne, routage : « emplacement à trancher ») en dessous.
      corps = (
        <>
          <div style={{ display: 'grid', gridTemplateColumns: 'minmax(120px, 36%) 1fr', columnGap: 12, rowGap: 5, background: '#fff', border: '1px solid rgba(35,34,32,.08)', borderRadius: 10, padding: '10px 12px', fontSize: '12.5px', lineHeight: 1.5 }}>
            {l.reponses.map((r, i) => (
              <div key={i} style={{ display: 'contents' }}>
                <span style={{ color: '#8A847C', overflowWrap: 'anywhere' }}>{r.label}</span>
                <span style={{ color: '#232220', fontWeight: 600, overflowWrap: 'anywhere' }}>{r.valeur}</span>
              </div>
            ))}
          </div>
          {notes.length > 0 && (
            <details style={{ marginTop: 6, fontSize: '12px' }}>
              <summary style={{ cursor: 'pointer', color: '#8A847C' }}>Note posée sur sa fiche à l'arrivée</summary>
              {notes.map((n, i) => <div key={i} style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere', color: '#5C5950', lineHeight: 1.5, marginTop: 6 }}>{n.text}</div>)}
            </details>
          )}
        </>
      )
    } else if (notes.length) {
      corps = notes.map((n, i) => (
        <div key={i} style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere', fontSize: '12.5px', color: '#232220', lineHeight: 1.55, background: '#fff', border: '1px solid rgba(35,34,32,.08)', borderRadius: 10, padding: '9px 12px', marginBottom: 6 }}>
          {n.text}
          {n.date ? <span style={{ display: 'block', color: '#B8B2A8', fontSize: '11px', marginTop: 4 }}>{n.date}</span> : null}
        </div>
      ))
    } else {
      const pourquoi = c ? "Aucune réponse sur la fiche (formulaire sans question, ou note retirée du fil)."
        : l.fiche ? <>Sa fiche n'est pas encore chargée dans cet onglet — <button type="button" style={lien} onClick={() => { rechargerJournal(); onFichesChangees() }}>Actualiser</button>.</>
        : l.status === 'sans_email' ? "Pas de fiche : sans adresse e-mail, ce lead se rappelle au téléphone. Ses réponses : « ↻ Récupérer e-mails et réponses » au-dessus de la liste, ou « Créer le candidat »."
        : l.status === 'erreur' || l.status === 'recu' || l.status === 'encours' ? "Pas encore de fiche : le lead sera relu au prochain rattrapage (« ↻ Rafraîchir »)."
        : 'Aucune fiche pour cette adresse.'
      corps = <div style={{ fontSize: '12.5px', color: '#8A847C', lineHeight: 1.5 }}>{pourquoi}</div>
    }
    // À droite : ce que porte la fiche, et le formulaire « Nouveau candidat »
    // pour le compléter — ou, sans fiche (lead sans e-mail), pour la créer.
    const ligne = (icone: string, valeur: string, manque: string) => (
      <div style={{ display: 'flex', gap: 8, fontSize: '12.5px', lineHeight: 1.6, minWidth: 0 }}>
        <span style={{ flex: '0 0 auto', width: 18, textAlign: 'center' }}>{icone}</span>
        {valeur ? <span style={{ color: '#232220', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', minWidth: 0 }}>{valeur}</span>
          : <span style={{ color: '#9A5B00', fontWeight: 600 }}>{manque}</span>}
      </div>
    )
    let ficheBloc: React.ReactNode = null
    if (c) {
      const lieu = lieuDe(c.oppId)
      const libelle = lieu?.label ?? (c.zone.trim() && c.zone !== PENDING_ZONE ? `${c.zone} (sans emplacement relié)` : '')
      ficheBloc = (
        <div style={{ flex: '0 1 300px', minWidth: 240 }}>
          <div style={{ ...groupe, marginBottom: 6 }}>Sa fiche</div>
          {ligne('📍', c.oppId != null ? libelle : '', c.oppId != null ? 'emplacement plus actif' : libelle ? `À rattacher — ${libelle}` : 'À rattacher')}
          {ligne('✉️', (c.email || '').trim(), 'e-mail manquant')}
          {ligne('📞', (c.phone || '').trim(), 'téléphone manquant')}
          {ligne('🏷', (c.postalCode || '').trim() ? `CP ${c.postalCode}` : '', 'code postal manquant')}
          <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', marginTop: 12 }}>
            <button type="button" style={{ ...primary, padding: '8px 16px', fontSize: '12.5px' }}
              onClick={() => onFormulaire(l, c, notes, suggestions(l, notes, lieux).map((o) => o.label))}>Compléter la fiche →</button>
            <button type="button" style={mini} onClick={() => onOuvrirFiche(l.email)}>Ouvrir la fiche</button>
          </div>
          <div style={{ ...petit, color: '#8A847C' }}>Le formulaire « Nouveau candidat », prérempli avec ses réponses : vérifiez l'e-mail, le téléphone et l'emplacement, puis sa fiche s'ouvre.</div>
        </div>
      )
    } else if (l.status === 'sans_email' && !l.fiche) {
      ficheBloc = (
        <div style={{ flex: '0 1 300px', minWidth: 240 }}>
          <div style={{ ...groupe, marginBottom: 6 }}>Pas encore de fiche</div>
          {ligne('📞', l.phone || '', 'pas de téléphone')}
          <div style={{ marginTop: 12 }}>
            <button type="button" style={{ ...primary, padding: '8px 16px', fontSize: '12.5px' }}
              onClick={() => onFormulaire(l, null, [], [])}>Créer le candidat →</button>
          </div>
          <div style={{ ...petit, color: '#8A847C' }}>Appelez{l.phone ? ` le ${l.phone}` : ''}, demandez son adresse e-mail, puis créez sa fiche : le formulaire « Nouveau candidat » est prérempli avec ses réponses.</div>
        </div>
      )
    }
    return (
      <div className="crm-lrow-detail" style={{ display: 'flex', alignItems: 'flex-start', gap: 18, flexWrap: 'wrap', padding: '4px 12px 16px 106px', background: '#FBF8F3' }}>
        <div style={{ flex: '1 1 320px', minWidth: 0 }}>
          {/* Pourquoi pas de fiche (sans e-mail, erreur de lecture) : dit ici,
              pas sur la ligne, où il noyait le tableau. */}
          {(l.status === 'erreur' || l.status === 'sans_email') && l.error && (
            <div style={{ fontSize: '12px', color: '#9B2C2C', lineHeight: 1.5, marginBottom: 10 }}>{l.error}</div>
          )}
          <div style={{ ...groupe, marginBottom: 6 }}>Ses réponses</div>
          {corps}
        </div>
        {ficheBloc}
      </div>
    )
  }

  return (
    <div style={{ animation: 'crmUp .3s ease', fontFamily: FONT }}>
      {/* ---------- En-tête : Rafraîchir et santé de la réception ---------- */}
      <div style={{ display: 'flex', alignItems: 'flex-end', justifyContent: 'space-between', gap: 16, flexWrap: 'wrap', marginBottom: 14 }}>
        <div>
          <p style={eyebrow}>Prospection</p>
          <h1 style={h1}>Leads Facebook / Instagram</h1>
          <p style={{ fontSize: '14.5px', lineHeight: 1.6, color: '#8A847C', margin: '8px 0 0', maxWidth: '62ch' }}>
            Chaque formulaire rempli sur une publicité Meta devient une fiche, avec la langue et l'emplacement de son formulaire.
          </p>
        </div>
        <button style={{ ...primary, opacity: !configure || rafraichit ? 0.6 : 1, cursor: !configure || rafraichit ? 'default' : 'pointer' }} disabled={!configure || rafraichit}
          title="Relire chez Meta les leads des trois derniers jours qui ne seraient pas arrivés (webhook perdu)" onClick={() => void rafraichir()}>
          {rafraichit ? 'Lecture chez Meta…' : '↻ Rafraîchir'}
        </button>
      </div>
      <div style={{ display: 'flex', flexDirection: 'column', gap: 5, marginBottom: 20, fontSize: '12.5px', lineHeight: 1.55 }}>
        {!configure && (
          <div style={{ color: '#9B2C2C' }}>
            Connexion Meta non réglée — <button type="button" style={lien} onClick={() => onReglages('integrations')}>Paramètres → Intégrations</button>.
          </div>
        )}
        {bilan && (bilan.ok ? (
          <div style={{ color: bilan.error || bilan.restants ? '#B4690E' : resume(bilan).length ? '#1A6629' : '#5C5950' }}>
            {(() => {
              const parts = resume(bilan)
              const recus = (bilan.crees ?? 0) + (bilan.existants ?? 0) + (bilan.sansEmail ?? 0)
              return <>
                {parts.length ? parts.join(' · ') : <>Rien de nouveau{bilan.vus ? <> — {bilan.vus} {pl(bilan.vus, 'lead des trois derniers jours, déjà reçu', 'leads des trois derniers jours, tous déjà reçus')}</> : null}</>}
                {bilan.silencieux && recus > 0 ? <> — rattrapage silencieux : aucun e-mail n'est parti (le rattrapage automatique n'a pas encore démarré)</> : null}
                {bilan.error ? <> — {bilan.error}</> : null}
                <span style={{ color: '#B8B2A8' }}> · à {bilan.a}</span>
              </>
            })()}
          </div>
        ) : <div style={{ color: '#9B2C2C' }}>Rafraîchissement impossible : {bilan.error}</div>)}
        {configure && !rattrapageOuvert && (
          <div style={{ color: '#B4690E' }}>
            Rattrapage automatique pas encore démarré : « Rafraîchir » est silencieux (aucun e-mail) jusqu'à l'import de l'historique (au moins 3 jours, en bas de page){cronOuvreLe ? <> ou jusqu'au {cronOuvreLe}, trois jours après la première connexion</> : null}.
          </div>
        )}
        {cronArrete && (
          <div style={{ color: '#9B2C2C' }}>
            ⚠ Le cron du serveur ne tourne pas (dernier passage : {cronDernier ? `le ${quand(cronDernier)}` : 'jamais'}) — le rattrapage automatique des leads perdus est arrêté ; « Rafraîchir » le fait à la main. Adresse à appeler toutes les 5 minutes : <button type="button" style={lien} onClick={() => onReglages('general')}>Paramètres généraux → Notifications</button>.
          </div>
        )}
        {cronEchec && (
          <div style={{ color: '#9B2C2C' }}>
            Dernier rattrapage automatique en échec{cronEchec.at ? ` (le ${quand(cronEchec.at)})` : ''} : {cronEchec.error || 'raison inconnue'}
          </div>
        )}
        {(settings.metaLastSync || !cronArrete) && (
          <div style={{ color: '#B8B2A8', fontSize: '11.5px' }}>
            {[settings.metaLastSync ? `dernier rattrapage : ${quand(settings.metaLastSync)}` : '', !cronArrete ? `cron : ${quand(cronDernier)}` : ''].filter(Boolean).join(' · ')}
          </div>
        )}
      </div>

      {/* ---------- Formulaires à valider ---------- */}
      {configure && (
        <div style={card}>
          <button type="button" aria-expanded={formsOuverts} onClick={() => setFormsOuverts((o) => !o)}
            style={{ display: 'flex', alignItems: 'center', gap: 10, width: '100%', border: 'none', background: 'none', padding: 0, cursor: 'pointer', fontFamily: 'inherit', textAlign: 'left' }}>
            <span aria-hidden style={{ flex: '0 0 auto', width: 14, color: '#8A847C', fontSize: '12px', transform: formsOuverts ? 'rotate(90deg)' : undefined, transition: 'transform .15s' }}>▸</span>
            <h2 style={{ ...titre, flex: '1 1 auto', minWidth: 0 }}>Formulaires à valider</h2>
            {(() => {
              if (erreurForms) return <span style={pill(120, '#FBEAEA', '#9B2C2C')}>lecture impossible</span>
              if (!data || !lignes) return <span style={pill(120, '#F1ECE4', '#8A847C')}>lecture…</span>
              const n = lignes.aValider.length
              return n > 0
                ? <span style={pill(120, STATUT_PILL.nouveau[1], STATUT_PILL.nouveau[2])}>{n} à valider</span>
                : <span style={pill(120, STATUT_PILL.valide[1], STATUT_PILL.valide[2])}>✓ {data.forms.length ? 'tous validés' : 'aucun'}</span>
            })()}
          </button>
          {formsOuverts && (<>
          <div style={{ display: 'flex', alignItems: 'flex-start', gap: 12, flexWrap: 'wrap', marginTop: 10 }}>
            <div style={{ flex: '1 1 320px', minWidth: 0 }}>
              <p style={{ ...sousTitre, margin: 0 }}>Chaque lead prend la langue et l'emplacement de son formulaire. Une réponse du candidat à la question « Quel emplacement ? » l'emporte toujours. Rien n'est retenu avant « Valider ».</p>
            </div>
            <div style={{ display: 'flex', alignItems: 'center', gap: 10, flex: '0 0 auto' }}>
              <button type="button" style={mini} disabled={lecture || valide} onClick={() => void chargerFormulaires()}>{lecture ? 'Lecture chez Meta…' : 'Actualiser la liste'}</button>
              {aEnvoyer.length > 0 && (
                <button style={{ ...primary, padding: '7px 15px', fontSize: '12.5px', opacity: valide ? 0.6 : 1 }} disabled={valide} onClick={() => void valider(aEnvoyer)}>
                  {valide ? 'Enregistrement…' : `Tout valider (${aEnvoyer.length})`}
                </button>
              )}
            </div>
          </div>
          {erreurForms && <div style={{ fontSize: '12.5px', color: '#9B2C2C', lineHeight: 1.5, marginTop: 10 }}>Lecture impossible : {erreurForms}</div>}
          {!data && !erreurForms && <div style={{ fontSize: '12.5px', color: '#8A847C', marginTop: 10 }}>Lecture des formulaires chez Meta…</div>}
          {langueAChoisir > 0 && (
            <div style={{ fontSize: '12px', color: '#B4690E', lineHeight: 1.5, marginTop: 10 }}>
              {langueAChoisir} {pl(langueAChoisir, 'formulaire déclaré', 'formulaires déclarés')} en anglais chez Meta {pl(langueAChoisir, 'attend', 'attendent')} votre choix de langue sur {pl(langueAChoisir, 'sa ligne', 'leur ligne')} — « Tout valider » ne le fait pas à votre place.
            </div>
          )}
          {msgForms && <div style={{ fontSize: '12.5px', fontWeight: 500, color: msgForms.ok ? '#1A6629' : '#9B2C2C', marginTop: 10 }}>{msgForms.ok ? '✓ ' : '⚠ '}{msgForms.text}</div>}
          {data && lignes && (data.forms.length === 0 ? <div style={{ fontSize: '12.5px', color: '#8A847C', marginTop: 10 }}>Aucun formulaire sur la Page pour l'instant.</div> : (
            <div style={{ marginTop: 12, display: 'flex', flexDirection: 'column', gap: 12 }}>
              {lignes.aValider.length > 0 && (
                <div>
                  <div style={{ ...groupe, marginBottom: 6 }}>À valider · {lignes.aValider.length}</div>
                  <div style={{ border: '1px solid rgba(35,34,32,.1)', borderRadius: 10, overflow: 'hidden' }}>{lignes.aValider.map(ligneFormulaire)}</div>
                </div>
              )}
              {lignes.aValider.length === 0 && lignes.valides.length > 0 && (
                <div style={{ fontSize: '12.5px', color: '#1A6629' }}>✓ Tous les formulaires actifs sont validés.</div>
              )}
              {/* Validés et archivés repliés : la liste ne montre d'office que
                  ce qui attend un geste. */}
              {lignes.valides.length > 0 && (
                <details>
                  <summary style={{ ...groupe, cursor: 'pointer', marginBottom: 6 }}>Validés · {lignes.valides.length}</summary>
                  <div style={{ border: '1px solid rgba(35,34,32,.1)', borderRadius: 10, overflow: 'hidden' }}>{lignes.valides.map(ligneFormulaire)}</div>
                </details>
              )}
              {lignes.archives.length > 0 && (
                <details>
                  <summary style={{ ...groupe, cursor: 'pointer', marginBottom: 6 }}>
                    Archivés ou supprimés chez Meta · {lignes.archives.length}
                    {(() => { const n = lignes.archives.filter(aValiderEnregistre).length; return n ? <span style={{ textTransform: 'none', letterSpacing: 0, fontWeight: 500 }}> — {n} à valider, hors « Tout valider » : ils ne reçoivent plus de leads</span> : null })()}
                  </summary>
                  <div style={{ border: '1px solid rgba(35,34,32,.1)', borderRadius: 10, overflow: 'hidden' }}>{lignes.archives.map(ligneFormulaire)}</div>
                </details>
              )}
            </div>
          ))}
          </>)}
        </div>
      )}

      {/* ---------- Récupérer tous mes leads chez Meta ---------- */}
      {configure && (
        <div style={card}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
            <button type="button" aria-expanded={recupOuvert} onClick={() => setRecupOuvert((o) => !o)}
              style={{ display: 'flex', alignItems: 'center', gap: 10, flex: '1 1 auto', minWidth: 0, border: 'none', background: 'none', padding: 0, cursor: 'pointer', fontFamily: 'inherit', textAlign: 'left' }}>
              <span aria-hidden style={{ flex: '0 0 auto', width: 14, color: '#8A847C', fontSize: '12px', transform: recupOuvert ? 'rotate(90deg)' : undefined, transition: 'transform .15s' }}>▸</span>
              <h2 style={{ ...titre, flex: '1 1 auto', minWidth: 0 }}>Récupérer tous mes leads chez Meta</h2>
              {(() => {
                // Ce que le dernier passage a rapporté, lisible section fermée.
                if (importe) return <span style={pill(150, '#F1ECE4', '#8A847C')}>lecture chez Meta…</span>
                if (!bilanImport) return null
                if (!bilanImport.ok) return <span style={pill(150, '#FBEAEA', '#9B2C2C')}>échec</span>
                const n = nouveauxImport(bilanImport)
                return n > 0
                  ? <span style={pill(150, STATUT_PILL.nouveau[1], STATUT_PILL.nouveau[2])}>{n} {pl(n, 'nouveau', 'nouveaux')}</span>
                  : <span style={pill(150, STATUT_PILL.valide[1], STATUT_PILL.valide[2])}>✓ rien de nouveau</span>
              })()}
            </button>
            <button style={{ ...primary, flex: '0 0 auto', opacity: importe ? 0.6 : 1 }} disabled={!!importe} onClick={() => void toutRecuperer()}
              title="Relire chez Meta tous les leads qu'il garde (≈ 90 jours), de tous les formulaires — un lead déjà reçu n'est jamais recréé. Silencieux sauf case cochée dans la section.">
              {importe ? 'Récupération…' : '↻ Rafraîchir'}
            </button>
          </div>
          {recupOuvert && (<>
          <p style={{ ...sousTitre, marginTop: 10 }}>
            Tous les formulaires (actifs et archivés), tous les leads que Meta garde — environ 90 jours —, avec toutes leurs réponses : e-mail, téléphone, code postal et chaque question.
            Un lead déjà reçu n'est jamais recréé. Validez d'abord les formulaires ci-dessus : chaque fiche prend leur langue et leur emplacement.
          </p>
          <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap', marginTop: 12 }}>
            <label style={{ display: 'inline-flex', alignItems: 'center', gap: 6, cursor: 'pointer', fontSize: '12.5px', color: '#5C5950' }}>
              <input type="checkbox" checked={prevenir} onChange={(e) => setPrevenir(e.target.checked)} />
              Envoyer l'accusé et prévenir l'équipe
            </label>
          </div>
          <div style={{ fontSize: '11.5px', color: '#8A847C', margin: '6px 0 0', lineHeight: 1.5 }}>
            {prevenir
              ? "Chaque nouvelle fiche reçoit l'accusé de réception et l'équipe est prévenue, comme pour un lead en direct."
              : "Silencieux : aucun e-mail (ni accusé au candidat, ni alerte à l'équipe) ; fiches datées du jour où la personne a rempli le formulaire, avec une note qui le dit."}
          </div>
          {importe && <div style={{ marginTop: 10, fontSize: '12.5px', color: '#5C5950' }}>{importe}</div>}
          {bilanImport && !importe && (
            <div style={{ marginTop: 10, fontSize: '12.5px', color: bilanImport.ok && !bilanImport.error ? (bilanImport.restants ? '#B4690E' : '#1A6629') : '#9B2C2C', lineHeight: 1.55 }}>
              {bilanImport.ok
                ? <>✓ {bilanImport.formulaires} formulaire{(bilanImport.formulaires ?? 0) > 1 ? 's' : ''} lu{(bilanImport.formulaires ?? 0) > 1 ? 's' : ''}, {bilanImport.vus} lead{(bilanImport.vus ?? 0) > 1 ? 's' : ''} chez Meta : <b>{bilanImport.crees} fiche{(bilanImport.crees ?? 0) > 1 ? 's' : ''} créée{(bilanImport.crees ?? 0) > 1 ? 's' : ''}</b>{bilanImport.existants ? <>, {bilanImport.existants} déjà suivi{bilanImport.existants > 1 ? 's' : ''} (note ajoutée)</> : null}{bilanImport.deja ? <>, {bilanImport.deja} déjà dans le CRM</> : null}{bilanImport.sansEmail ? <>, <b>{bilanImport.sansEmail} sans e-mail</b> (filtre « À rappeler »)</> : null}{bilanImport.erreurs ? <>, <b>{bilanImport.erreurs} en erreur</b> (filtre « Erreurs »)</> : null}{bilanImport.restants ? <>, <b>{bilanImport.restants} pas encore traité{bilanImport.restants > 1 ? 's' : ''}</b> — relancez</> : null}{bilanImport.silencieux ? <> — aucun e-mail n'est parti</> : null}.{bilanImport.error ? <> — {bilanImport.error}</> : null}</>
                : <>Récupération impossible : {bilanImport.error}</>}
            </div>
          )}
          {/* Au-delà de 90 jours, Meta ne rend plus les leads par son API :
              seul un fichier téléchargé chez Meta (à l'époque) les contient. */}
          <div style={{ marginTop: 16, paddingTop: 14, borderTop: '1px solid rgba(35,34,32,.08)' }}>
            <div style={{ fontSize: '13px', fontWeight: 600, color: '#232220' }}>Leads de plus de 90 jours</div>
            <div style={{ fontSize: '12px', color: '#8A847C', lineHeight: 1.55, marginTop: 3 }}>
              Meta ne les rend plus par son API. Si vous avez un fichier de leads téléchargé chez Meta (Gestionnaire de publicités → formulaire → Télécharger, ou Espace Prospects → Télécharger, format CSV), déposez-le ici : chaque lead devient une fiche avec toutes ses réponses, comme ci-dessus.
            </div>
            <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', marginTop: 10 }}>
              <input type="file" accept=".csv,.tsv,.txt,text/csv" onChange={(e) => void choisirFichier(e.target.files?.[0] ?? null)} style={{ fontSize: '12.5px', fontFamily: FONT }} />
              {fichier && (
                <button style={{ ...btn, opacity: enCoursFichier ? 0.6 : 1 }} disabled={!!enCoursFichier} onClick={() => void importerFichier()}>
                  {enCoursFichier ?? `Importer les ${fichier.lignes.length} lead${fichier.lignes.length > 1 ? 's' : ''} du fichier`}
                </button>
              )}
            </div>
            {fichier && !bilanFichier && <div style={{ fontSize: '11.5px', color: '#8A847C', marginTop: 6 }}>« {fichier.nom} » : {fichier.lignes.length} lead{fichier.lignes.length > 1 ? 's' : ''}, {fichier.colonnes.length} colonnes ({fichier.colonnes.filter((c) => !/^(id|created_time|ad_id|adset_id|campaign_id|form_id|is_organic)$/i.test(c)).slice(0, 6).join(', ')}…).</div>}
            {erreurFichier && <div style={{ fontSize: '12.5px', color: '#9B2C2C', marginTop: 6 }}>⚠ {erreurFichier}</div>}
            {bilanFichier && (
              <div style={{ marginTop: 8, fontSize: '12.5px', color: bilanFichier.ok ? '#1A6629' : '#9B2C2C', lineHeight: 1.55 }}>
                {bilanFichier.ok
                  ? <>✓ {bilanFichier.lus} lead{(bilanFichier.lus ?? 0) > 1 ? 's' : ''} lu{(bilanFichier.lus ?? 0) > 1 ? 's' : ''} : <b>{bilanFichier.crees} fiche{(bilanFichier.crees ?? 0) > 1 ? 's' : ''} créée{(bilanFichier.crees ?? 0) > 1 ? 's' : ''}</b>{bilanFichier.existants ? <>, {bilanFichier.existants} déjà suivi{bilanFichier.existants > 1 ? 's' : ''}</> : null}{bilanFichier.deja ? <>, {bilanFichier.deja} déjà dans le CRM</> : null}{bilanFichier.sansEmail ? <>, <b>{bilanFichier.sansEmail} sans e-mail</b></> : null}{bilanFichier.erreurs ? <>, <b>{bilanFichier.erreurs} en erreur</b></> : null}{bilanFichier.sansId ? <>, {bilanFichier.sansId} ligne{bilanFichier.sansId > 1 ? 's' : ''} sans n° de lead (ignorée{bilanFichier.sansId > 1 ? 's' : ''})</> : null}{prevenir ? null : <> — aucun e-mail n'est parti</>}.{bilanFichier.error ? <> — interrompu : {bilanFichier.error}</> : null}</>
                  : <>Import impossible : {bilanFichier.error}</>}
              </div>
            )}
          </div>
          </>)}
        </div>
      )}

      {/* ---------- Derniers leads reçus ---------- */}
      <div style={card}>
        <div style={{ display: 'flex', alignItems: 'flex-start', gap: 12, flexWrap: 'wrap', marginBottom: 10 }}>
          <div style={{ flex: '1 1 320px', minWidth: 0 }}>
            <h2 style={titre}>Derniers leads reçus</h2>
            <p style={sousTitre}>Les 200 plus récents. Un clic sur une ligne montre ce que la personne a répondu ; « Compléter la fiche » ouvre le formulaire « Nouveau candidat », prérempli (e-mail, téléphone, emplacement), puis sa fiche pour commencer le parcours.</p>
          </div>
          <div style={{ display: 'flex', alignItems: 'center', gap: 8, flex: '0 0 auto' }}>
            <button type="button" style={{ ...mini, opacity: affiches.length ? 1 : 0.5 }} disabled={!affiches.length}
              title="La liste affichée en tableau (Excel) : e-mail, téléphone, fiche, emplacement et une colonne par question"
              onClick={exporter}>⬇ Exporter ({affiches.length})</button>
            <button type="button" style={mini} onClick={() => { rechargerJournal(); onFichesChangees() }}>Actualiser</button>
          </div>
        </div>
        {/* Pourquoi des leads arrivent sans adresse : Meta interrogé avec les
            vrais réglages, réponse en clair. Lecture seule. */}
        <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', marginBottom: 10 }}>
          <button type="button" style={{ ...btn, opacity: diagEnCours ? 0.6 : 1 }} disabled={!configure || diagEnCours} onClick={() => void diagnostiquer()}>
            {diagEnCours ? 'Interrogation de Meta…' : '🔍 Pourquoi des e-mails manquent ?'}
          </button>
          {diag && <button type="button" style={mini} onClick={() => setDiag(null)}>Fermer le diagnostic</button>}
        </div>
        {diag && (
          <div style={{ background: '#fff', border: '1px solid rgba(35,34,32,.12)', borderRadius: 10, padding: '12px 14px', marginBottom: 12, fontSize: '12.5px', lineHeight: 1.55 }}>
            {!diag.ok ? <div style={{ color: '#9B2C2C' }}>Diagnostic impossible : {diag.error}</div> : <>
              {(diag.constats ?? []).map((c, i) => (
                <div key={i} style={{ display: 'flex', gap: 8, marginBottom: 6 }}>
                  <span style={{ flex: '0 0 auto', width: 18 }}>{c.niveau === 'ok' ? '✅' : c.niveau === 'alerte' ? '⚠️' : '❌'}</span>
                  <span><b>{c.titre}</b> — <span style={{ color: c.niveau === 'erreur' ? '#9B2C2C' : '#5C5950' }}>{c.detail}</span></span>
                </div>
              ))}
              {(diag.leads ?? []).length > 0 && (
                <div style={{ marginTop: 8, borderTop: '1px solid rgba(35,34,32,.08)', paddingTop: 8 }}>
                  <div style={{ ...groupe, marginBottom: 6 }}>Leads sans e-mail ou en erreur, relus chez Meta à l'instant</div>
                  {(diag.leads ?? []).map((l) => (
                    <div key={l.id} style={{ display: 'flex', gap: 8, padding: '5px 0', borderTop: '1px solid rgba(35,34,32,.05)' }}>
                      <span style={{ flex: '0 0 auto', width: 18 }}>{l.niveau === 'ok' ? '✅' : l.niveau === 'alerte' ? '⚠️' : '❌'}</span>
                      <span style={{ minWidth: 0 }}>
                        <b>{l.nom || `lead ${l.id}`}</b>{l.formulaire ? <span style={{ color: '#8A847C' }}> · « {l.formulaire} »</span> : null}
                        <span style={{ display: 'block', color: l.niveau === 'erreur' ? '#9B2C2C' : '#5C5950' }}>{l.cause}</span>
                      </span>
                    </div>
                  ))}
                </div>
              )}
            </>}
          </div>
        )}
        {/* Leads arrivés avant que le CRM garde leurs réponses : on les relit
            chez Meta — et un « sans e-mail » dont l'adresse était sous une
            question à lui devient une fiche. */}
        {configure && (sansReponses > 0 || relit || bilanRelu) && (
          <div style={{ background: '#FFF8EC', border: '1px solid rgba(154,91,0,.18)', borderRadius: 10, padding: '10px 13px', marginBottom: 12, fontSize: '12.5px', lineHeight: 1.55 }}>
            {sansReponses > 0 && !relit && (
              <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap' }}>
                <span style={{ flex: '1 1 260px', color: '#9A5B00' }}>
                  <b>{sansReponses} {pl(sansReponses, 'lead', 'leads')} à relire chez Meta</b> : e-mail pas encore trouvé ou réponses pas encore gardées. (Le serveur le fait aussi seul, une fois par heure.)
                </span>
                <label style={{ display: 'inline-flex', alignItems: 'center', gap: 6, cursor: 'pointer', color: '#5C5950', fontSize: '12px' }}>
                  <input type="checkbox" checked={accuseRelu} onChange={(e) => setAccuseRelu(e.target.checked)} />
                  Envoyer l'accusé aux fiches créées
                </label>
                <button type="button" style={{ ...primary, padding: '7px 15px', fontSize: '12.5px' }} onClick={() => void recuperer()}>↻ Récupérer e-mails et réponses</button>
              </div>
            )}
            {relit && <div style={{ color: '#5C5950' }}>{relit}</div>}
            {bilanRelu && !relit && (
              <div style={{ color: bilanRelu.ok ? '#1A6629' : '#9B2C2C', marginTop: sansReponses > 0 ? 6 : 0 }}>
                {bilanRelu.ok ? <>
                  ✓ {bilanRelu.reponses ?? 0} {pl(bilanRelu.reponses ?? 0, 'lead complété', 'leads complétés')} (réponses gardées)
                  {bilanRelu.crees ? <> · <b>{bilanRelu.crees} {pl(bilanRelu.crees, 'fiche créée', 'fiches créées')}</b> (e-mail retrouvé{accuseRelu ? '' : ', aucun e-mail envoyé'})</> : null}
                  {bilanRelu.existants ? <> · {bilanRelu.existants} déjà {pl(bilanRelu.existants, 'suivi', 'suivis')} (note ajoutée)</> : null}
                  {bilanRelu.sansEmail ? <> · {bilanRelu.sansEmail} toujours sans e-mail (à rappeler)</> : null}
                  {bilanRelu.illisibles ? <span style={{ color: '#B4690E' }}> · {bilanRelu.illisibles} illisible{bilanRelu.illisibles > 1 ? 's' : ''} chez Meta{bilanRelu.error ? ` (${bilanRelu.error})` : ''}</span> : null}
                  {!bilanRelu.fini ? <span style={{ color: '#B4690E' }}> · {bilanRelu.restants} restent : relancez</span> : null}
                </> : <>Récupération impossible : {bilanRelu.error}</>}
              </div>
            )}
          </div>
        )}
        <div style={{ display: 'flex', alignItems: 'center', gap: 7, flexWrap: 'wrap', marginBottom: 10 }}>
          {([
            ['tous', 'Tous', tous.length, 'Tous les leads du journal.'],
            ['rattacher', 'À rattacher', nRattacher, "Fiches ouvertes sans emplacement : dépliez la ligne, puis « Compléter la fiche » — le formulaire est prérempli avec ses réponses."],
            ['rappeler', 'À rappeler — sans e-mail', nRappeler, "Pas d'adresse valide, donc pas de fiche : le téléphone est le seul moyen de les joindre."],
            ['erreurs', 'Erreurs', nErreurs, 'Retentés au prochain rattrapage ; la raison est sur la ligne.'],
          ] as const).map(([k, lbl, n, aide]) => (
            <button key={k} onClick={() => setFiltre(k)} title={aide}
              style={{ display: 'inline-flex', alignItems: 'center', gap: 7, border: '1px solid ' + (filtre === k ? ACCENT : 'rgba(35,34,32,.16)'), background: filtre === k ? ACCENT : '#fff', color: filtre === k ? '#fff' : '#5C5950', borderRadius: 999, padding: '6px 13px', fontSize: '12.5px', fontWeight: 600, cursor: 'pointer', fontFamily: 'inherit' }}>
              {lbl}
              <span style={{ fontSize: '11px', fontWeight: 700, background: filtre === k ? 'rgba(255,255,255,.22)' : k === 'rattacher' && n > 0 ? '#FFF4E0' : k !== 'tous' && n > 0 ? '#FBEEEF' : '#F1ECE4', color: filtre === k ? '#fff' : k === 'rattacher' && n > 0 ? '#9A5B00' : k !== 'tous' && n > 0 ? '#9B2C2C' : '#8A847C', borderRadius: 999, padding: '1px 7px' }}>{n}</span>
            </button>
          ))}
        </div>
        {journal === null ? <div style={{ fontSize: '12.5px', color: '#8A847C' }}>Chargement…</div>
          : affiches.length === 0 ? <div style={{ fontSize: '12.5px', color: '#8A847C' }}>{filtre === 'tous' ? "Aucun lead reçu pour l'instant." : filtre === 'rattacher' ? '✓ Tous les leads ont un emplacement.' : 'Aucun lead dans ce filtre.'}</div>
          : (
            <div style={{ border: '1px solid rgba(35,34,32,.1)', borderRadius: 10, overflow: 'hidden' }}>
              {/* En-tête des colonnes — les mêmes que le tableau monday.com du
                  client : nom complet, téléphone, mail, code postal. */}
              <div className="crm-lrow crm-lrow-tete" style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '8px 12px', fontSize: '10.5px', letterSpacing: '.08em', textTransform: 'uppercase', color: '#8A847C', fontWeight: 700, background: '#F9F8F5', borderBottom: '1px solid rgba(35,34,32,.08)' }}>
                <span style={{ flex: '0 0 auto', width: 84 }}>Rempli le</span>
                <span className="crm-lrow-qui" style={{ flex: '1 1 0', minWidth: 0 }}>Nom complet</span>
                <span className="crm-lrow-cols" style={{ display: 'flex', alignItems: 'center', gap: 10, flex: '0 0 auto' }}>
                  <span style={{ flex: '0 0 auto', width: COL.tel }}>Téléphone</span>
                  <span style={{ flex: '0 0 auto', width: COL.mail }}>Mail</span>
                  <span style={{ flex: '0 0 auto', width: COL.cp }}>CP</span>
                  <span style={{ flex: '0 0 auto', width: COL.lieu }}>Emplacement</span>
                </span>
                <span style={{ flex: '0 0 auto', width: 104, textAlign: 'center' }}>Statut</span>
                <span style={{ flex: '0 0 auto', width: 14 }} />
              </div>
              {groupes.map((g) => (
                <div key={g.cle}>
                  {/* Un groupe par campagne (à défaut, par formulaire). */}
                  <div style={{ display: 'flex', alignItems: 'baseline', gap: 8, padding: '12px 12px 6px', borderBottom: '1px solid rgba(35,34,32,.06)', background: '#fff' }}>
                    <span style={{ fontSize: '14px', fontWeight: 700, color: ACCENT }}>{g.titre}</span>
                    <span style={{ fontSize: '12px', color: '#8A847C' }}>{g.leads.length} lead{g.leads.length > 1 ? 's' : ''}</span>
                  </div>
                  {g.leads.map((l) => {
                const st = META_STATUT[l.status] ?? [l.status, '#F1ECE4', '#5C5950']
                const sansEmail = l.status === 'sans_email'
                // La fiche dans l'état du CRM (à jour dès qu'on rattache) ; à
                // défaut, celle que le serveur a trouvée (fiche toute neuve).
                const c = ficheDe(l)
                const fiche = c ? { name: c.name, zone: c.zone, closed: ferme(c) } : l.fiche ?? null
                const lieu = c ? lieuDe(c.oppId) : null
                const libelle = lieu?.label ?? (fiche?.zone.trim() && fiche.zone !== PENDING_ZONE ? fiche.zone.trim() : '')
                const aLier = aRattacher(l)
                const ouvert = deplie === l.id
                const basculer = () => setDeplie(ouvert ? null : l.id)
                const plateforme = /insta/i.test(l.platform) ? 'Instagram' : /face|fb/i.test(l.platform) ? 'Facebook' : l.platform
                // Les coordonnées : le journal (ce que Meta a donné), sinon la fiche.
                const mail = (l.email || c?.email || '').trim()
                const tel = (l.phone || c?.phone || '').trim()
                const cp = (c?.postalCode || '').trim() || cpDesReponses(l.reponses)
                const cel: React.CSSProperties = { flex: '0 0 auto', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }
                return (
                  <div key={l.id} style={{ borderBottom: '1px solid rgba(35,34,32,.05)' }}>
                  <div className="crm-lrow" role="button" tabIndex={0} aria-expanded={ouvert}
                    title={ouvert ? 'Replier' : 'Voir toutes ses réponses et sa fiche'}
                    onClick={basculer}
                    onKeyDown={(e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); basculer() } }}
                    style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '9px 12px', fontSize: '12.5px', cursor: 'pointer', background: ouvert ? '#FBF8F3' : '#fff' }}
                    onMouseEnter={(e) => { e.currentTarget.style.background = '#FBF8F3' }}
                    onMouseLeave={(e) => { if (!ouvert) e.currentTarget.style.background = '#fff' }}>
                    <span title={[l.createdTime ? `Rempli le ${quand(l.createdTime)}` : '', `reçu le ${quand(l.receivedAt)}`].filter(Boolean).join(' · ')}
                      style={{ flex: '0 0 auto', width: 84, whiteSpace: 'nowrap', color: '#8A847C', fontSize: '12px', fontVariantNumeric: 'tabular-nums' }}>{quand(l.createdTime || l.receivedAt)}</span>
                    <span className="crm-lrow-qui" style={{ flex: '1 1 0', minWidth: 0 }}>
                      <span style={{ display: 'block', fontWeight: 600, color: '#232220', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{l.name || c?.name || mail || tel || `lead ${l.id}`}</span>
                      <span style={{ display: 'block', color: '#8A847C', fontSize: '11.5px', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                        {[plateforme, l.form ? `« ${l.form} »` : '', l.via === 'rattrapage' ? 'récupéré au rattrapage' : l.via === 'fichier' ? 'importé d’un fichier Meta' : ''].filter(Boolean).join(' · ')}
                      </span>
                    </span>
                    {/* Colonnes de largeur fixe, rendues même vides (règle
                        d'interface) : les lignes restent alignées. */}
                    <span className="crm-lrow-cols" style={{ display: 'flex', alignItems: 'center', gap: 10, flex: '0 0 auto' }}>
                      <span style={{ ...cel, width: COL.tel, color: tel ? '#232220' : '#CFC8BC', fontVariantNumeric: 'tabular-nums', fontWeight: sansEmail && tel ? 700 : 400 }}>
                        {tel ? <a href={`tel:${tel}`} onClick={(e) => e.stopPropagation()} style={{ color: 'inherit', textDecoration: 'none' }}>{tel}</a> : '—'}
                      </span>
                      <span title={mail || undefined} style={{ ...cel, width: COL.mail, color: mail ? '#2E5E8C' : sansEmail ? '#9B2C2C' : '#CFC8BC' }}>
                        {mail ? <a href={`mailto:${mail}`} onClick={(e) => e.stopPropagation()} style={{ color: 'inherit', textDecoration: 'none' }}>{mail}</a> : sansEmail ? 'sans e-mail' : '—'}
                      </span>
                      <span style={{ ...cel, width: COL.cp, color: cp ? '#232220' : '#CFC8BC', fontVariantNumeric: 'tabular-nums' }}>{cp || '—'}</span>
                      {/* Emplacement de la fiche — « À rattacher » dans la même
                          colonne fixe, pour que les lignes restent alignées. */}
                      {aLier
                        ? <span title={libelle ? `Fiche : « ${libelle} », sans emplacement relié — à rattacher` : 'Fiche sans emplacement — à rattacher'} style={pill(COL.lieu, '#FFF4E0', '#9A5B00')}>À rattacher</span>
                        : (
                          <span title={fiche ? `Fiche : ${fiche.name}${fiche.closed ? ' (dossier arrêté)' : ''}` : 'Aucune fiche pour cette adresse'}
                            style={{ ...cel, width: COL.lieu, color: !fiche ? '#CFC8BC' : fiche.closed ? '#8A847C' : '#232220', fontWeight: fiche && !fiche.closed ? 600 : 400 }}>
                            {fiche ? <>📍 {libelle || PENDING_ZONE}{fiche.closed ? <span style={{ fontWeight: 400 }}> · arrêté</span> : null}</> : '—'}
                          </span>
                        )}
                    </span>
                    {/* Statut dans SA colonne de largeur fixe (règle d'interface). */}
                    <span className="crm-lrow-statut" style={pill(104, st[1], st[2])}>{st[0]}</span>
                    <span aria-hidden style={{ flex: '0 0 auto', width: 14, color: '#B8B2A8', fontSize: '11px', transform: ouvert ? 'rotate(90deg)' : undefined, transition: 'transform .15s' }}>▸</span>
                  </div>
                  {ouvert && detailLead(l, c)}
                  </div>
                )
                  })}
                </div>
              ))}
            </div>
          )}
      </div>

    </div>
  )
}
