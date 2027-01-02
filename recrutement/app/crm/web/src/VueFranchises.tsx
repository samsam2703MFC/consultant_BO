/**
 * Suivi Candidat Franchisé → Candidats franchisés (client, oct. 2026 : « une vue où l'on voit où en
 * est chaque franchisé » ; maquette validée, vue A : « une grille avec une bascule Étapes
 * du dossier ↔ Countdown et tâches »).
 *
 * « Étapes du dossier » : une ligne par candidat arrivé au DIP (ou qui a un DIP, un
 * contrat, un envoi DocuSign ou un countdown), sept colonnes FIXES — DIP · Remise ·
 * 31 jours · Contrat · Signé · Countdown · Ouverture — chacune ✓ date (fait), en cours
 * (« J-12 », « à faire ») ou ⚠ (DocuSign pas envoyé, PIN pas envoyé, points en retard),
 * puis la PROCHAINE ACTION et sa date. Tout est DÉDUIT (dates d'étape, documents générés,
 * envois DocuSign — GET /legal/suivi —, countdowns — GET /countdown) : rien ne se saisit
 * ici. « Ouvrir › » ouvre l'assistant franchisé (AssistantContrat) sur le dossier, le nom
 * ouvre la fiche.
 *
 * « Countdown et tâches » : une carte par countdown (J-n, avancement, retards, à dater,
 * app installée ou PIN pas envoyé) et ses tâches proches — en retard, puis les 14
 * prochains jours — à cocher d'ici (la même coche que l'écran Countdown et l'app).
 */
import { useEffect, useMemo, useRef, useState } from 'react'
import { lireCountdowns, lireLegalSuivi, majCdnPoint, type CdnProjetLigne, type CdnResp, type DocTemplate, type LegalSuivi } from './api'
import { aSigne, clamp, dateEtape, delaiEtape, estFerme, type Candidate, type Phase, type Stage } from './data'
import { BadgeEtape } from './VueCandidats'
import type { FicheProps } from './FicheCandidat'
import AssistantContrat, { type DemandeGeneration } from './AssistantContrat'
import { annexesDe, dateFr, finDelaiDip } from './GenererDossier'

const ACCENT = '#8D1D2C'
const VERT = '#1A6629'
const AMBRE = '#A4520F'
const ROUGE = '#9B2C2C'
const MUT = '#7A736A'
const SEC = '#5C5852'
const LIGNE = 'rgba(34,34,34,.1)'
const RESP: Record<CdnResp, string> = { franchise: 'Franchisé', atelier: "L'Atelier By", ensemble: 'Ensemble' }
const COLONNES = ['DIP', 'Remise', '31 jours', 'Contrat', 'Signé', 'Countdown', 'Ouverture'] as const

const sansAccent = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const jour = (s?: string | null): Date | null => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s ?? ''); return m ? new Date(+m[1], +m[2] - 1, +m[3]) : null }
const jm = (d: Date | null) => (d ? d.toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit' }) : '')
const court = (d: Date | null) => (d ? d.toLocaleDateString('fr-BE', { day: '2-digit', month: '2-digit', year: 'numeric' }) : '')
const ecart = (de: Date, a: Date) => Math.round((a.getTime() - de.getTime()) / 86400000)
const plus = (d: Date, j: number) => new Date(d.getFullYear(), d.getMonth(), d.getDate() + j)
const initiales = (n: string) => n.split(/\s+/).filter(Boolean).slice(0, 2).map((x) => x[0]?.toUpperCase() ?? '').join('')

/** Une case de la grille : f = fait, c = en cours, a = à surveiller, '' = pas encore. */
type Cel = { k: 'f' | 'c' | 'a' | ''; txt: string; sous?: string; tip?: string }
type Ligne = {
  c: Candidate; idx: number; i: number; cels: Cel[]; prochain: number
  action: string; quand: string; ouvert: boolean; arrete: boolean; cdn: CdnProjetLigne | null
  pret: boolean; dsAttente: boolean; fin: Date | null
}
type Mode = 'etapes' | 'countdown'
type Perimetre = 'encours' | 'ouverts' | 'tous'

export default function VueFranchises({ candidates, stages, phases, templates, rev, onOuvrir, onArreter, onGenerer, onCountdown, onFlash, lieuCle, lieuLabel, onConditions, assistant: assistantProp, onAssistant, onRecommencer, onEffacer, onEtatCivil, onDateDip, dossier, couvert, onFiche, pack = false, onPack, packContenu, basculeSuivi: suiviSu = false }: {
  /** Suivi franchisé basculé (plan 4) : « Countdown et tâches » et « Pack et examen » vivent au cockpit ; la colonne Countdown
   *  dit si le dossier y est passé ; l'assistant s'arrête à la Signature. null = pas encore su (réglages en lecture) :
   *  rien n'est lu au countdown en attendant. */
  basculeSuivi?: boolean | null
  candidates: Candidate[]; stages: Stage[]; phases: Phase[]; templates: DocTemplate[]
  /** Avance après chaque génération : le suivi se relit. */
  rev: number
  onOuvrir: (idx: number) => void
  /** « ⛔ Arrêter » d'une ligne : la fiche s'ouvre sur LA fenêtre d'arrêt (motif, note, e-mail facultatif). */
  onArreter?: (idx: number) => void
  onGenerer: (d: DemandeGeneration) => void
  onCountdown: (id: number) => void
  onFlash: (ok: boolean, m: string) => void
  lieuCle: (c: Candidate) => string
  lieuLabel: (c: Candidate) => string
  onConditions?: (cle: string, portee: string) => void
  /** L'assistant franchisé ouvert sur ce candidat ('' = sans candidat, null = fermé), tenu par App : l'adresse le suit (`?candidat=`). */
  assistant?: string | null
  onAssistant?: (nom: string | null) => void
  /** Zone sensible de l'assistant (administrateur) : recommencer le parcours, effacer le candidat. */
  onRecommencer?: (nom: string) => void
  onEffacer?: (nom: string, email: string) => void
  /** Nationalité / situation matrimoniale saisies dans l'assistant : écrites sur la fiche. */
  onEtatCivil?: (nom: string, patch: { nationalite?: string; situationMatrimoniale?: string }) => void
  onDateDip?: (nom: string, jour: string) => void
  /** Les props de la fiche du dossier ouvert par l'assistant (App) ; fenêtre ouverte par-dessus ; montrer la fiche. */
  dossier?: FicheProps | null
  couvert?: boolean
  onFiche?: () => void
  /** « Pack et examen » affiché (l'ancien écran Guides : par dossier, examen et renouvellements) — tenu par App (#/guides). */
  pack?: boolean
  onPack?: (oui: boolean) => void
  packContenu?: React.ReactNode
}) {
  const [suivi, setSuivi] = useState<LegalSuivi | null>(null)
  const [erreur, setErreur] = useState('')
  const [cdns, setCdns] = useState<CdnProjetLigne[] | null>(null)
  const [relire, setRelire] = useState(0)
  useEffect(() => { void lireLegalSuivi().then((r) => { setSuivi(r.d); setErreur(r.erreur) }) }, [rev, relire])
  const basculeSuivi = suiviSu === true
  // Éteint (ou réglages pas encore lus), les countdowns se lisent tout de suite, comme avant la bascule ; basculé, ils vivent
  // au Suivi franchisé : pas lus, et un résultat déjà en route est ignoré.
  const basculeRef = useRef(basculeSuivi)
  basculeRef.current = basculeSuivi
  useEffect(() => {
    if (basculeSuivi) { setCdns([]); return }
    void lireCountdowns().then((r) => { if (basculeRef.current) return; setCdns(r.d?.projets ?? []); if (!r.d) setErreur((e) => e || r.erreur) })
  }, [rev, relire, basculeSuivi])

  const [modeChoisi, setMode] = useState<Mode>(() => { try { return localStorage.getItem('atelierby.crm.franchisesVue') === 'countdown' ? 'countdown' : 'etapes' } catch { return 'etapes' } })
  const mode: Mode = basculeSuivi ? 'etapes' : modeChoisi
  // Basculé, la 6e colonne dit le passage au Suivi franchisé (le countdown vit au cockpit).
  const colonnes: readonly string[] = basculeSuivi ? COLONNES.map((l) => (l === 'Countdown' ? 'Suivi' : l)) : COLONNES
  const choisirMode = (m: Mode) => { setMode(m); try { localStorage.setItem('atelierby.crm.franchisesVue', m) } catch { /* poste sans stockage */ } }
  const [perimetre, setPerimetre] = useState<Perimetre>('encours')
  const [palier, setPalier] = useState<string | null>(null)
  const [lieu, setLieu] = useState('')
  const [cherche, setCherche] = useState('')
  const [assistantLocal, setAssistantLocal] = useState<string | null>(null)
  const assistant = assistantProp !== undefined ? assistantProp : assistantLocal
  const setAssistant = onAssistant ?? setAssistantLocal

  const N = stages.length
  const dipIdx = useMemo(() => stages.findIndex((s) => /\bdip\b/.test(sansAccent(s.name))), [stages])
  const sigIdx = useMemo(() => stages.findIndex((s) => /\bsignature\b/.test(sansAccent(s.name))), [stages])
  const auj = new Date(); auj.setHours(0, 0, 0, 0)
  const dip = templates.find((t) => t.code === 'dip' && t.active !== false)
  const nbAnnexes = dip ? annexesDe(dip, templates).length : 0

  const lignes = useMemo<Ligne[]>(() => {
    const out: Ligne[] = []
    candidates.forEach((c, idx) => {
      const docs = suivi?.docs[c.name] ?? {}
      const ds = suivi?.docusign[c.name] ?? []
      const cdn = cdns?.find((p) => p.prospect === c.name) ?? null
      const i = clamp(c.closed ? (c.closedStageIdx ?? c.stageIdx) : c.stageIdx, N)
      const auDip = dipIdx >= 0 && i >= dipIdx
      if (!auDip && !docs.dip && !docs.contrat && !ds.length && !cdn) return
      const dipGenere = jour(docs.dip)
      const remise = (dipIdx >= 0 && i > dipIdx ? jour(dateEtape(c, dipIdx)) : null) ?? dateFr(suivi?.remise?.[c.name])
      // Signé = l'étape « Signature » validée, ou le contrat signé (DocuSign) déposé (la règle de l'assistant franchisé).
      const etapeSignee = aSigne(c, sigIdx >= 0 ? sigIdx : null)
      const ctrDepose = suivi?.pieces?.[c.name]?.['contrat-docusign'] ?? null
      const estSigne = etapeSignee || !!ctrDepose
      const signe = etapeSignee && sigIdx >= 0 ? jour(dateEtape(c, sigIdx)) : ctrDepose ? jour(ctrDepose.le) : null
      let fin: Date | null = null
      if (sigIdx >= 0 && stages[sigIdx]) fin = delaiEtape(stages[sigIdx], c, sigIdx)?.des ?? null
      if (!fin && remise) fin = finDelaiDip(remise)
      const dsDip = ds.filter((x) => /\bdip\b|pr[ée]contractuel/i.test(x.doc))
      const dsContrat = ds.filter((x) => /contrat/i.test(x.doc) && !/associ/i.test(x.doc))
      const pret = !!suivi?.pretMarque?.[c.name]
      const contrat = jour(docs.contrat)
      const pretFaits = [docs.pret, docs.pacte].filter(Boolean).length
      const ouv = jour(cdn?.ouverture)
      const ouvert = (!!ouv && ouv.getTime() <= auj.getTime()) || (!!c.closed && estSigne)
      const arrete = estFerme(c) && !estSigne
      // Un parcours arrêté sans signature n'est plus un candidat franchisé (client, 31 oct.
      // 2026 : « quand j'efface un parcours, je l'efface de la liste aussi ») : il sort de la
      // liste — « ⛔ Arrêter » le retire sous les yeux ; il reste dans Candidats → Arrêtés et
      // dans Légal → Contrats (arrêtés compris).
      if (arrete) return

      const cels: Cel[] = []
      // 1. DIP
      cels.push(dipGenere ? { k: 'f', txt: jm(dipGenere), tip: `DIP généré le ${court(dipGenere)}` } : remise ? { k: 'f', txt: '✓', tip: 'DIP remis (généré hors du CRM)' }
        : auDip && !c.closed ? { k: 'c', txt: 'à faire', sous: `${nbAnnexes ? `+ ${nbAnnexes} annexes` : ''}` } : { k: '', txt: '' })
      // 2. Remise et DocuSign (envoi pour signature sous trois jours)
      const dsAttente = !!remise && !dsDip.length && !contrat && !estSigne
      cels.push(remise ? (dsAttente ? { k: 'a', txt: jm(remise), sous: 'DocuSign', tip: `DIP remis le ${court(remise)} · DIP signé (DocuSign) pas encore déposé (au plus tard le ${court(plus(remise, 3))})` }
        : { k: 'f', txt: jm(remise), sous: dsDip.length ? 'DocuSign ✓' : undefined, tip: `DIP remis le ${court(remise)}` })
        : dipGenere && !c.closed ? { k: 'c', txt: 'à remettre' } : { k: '', txt: '' })
      // 3. 31 jours
      const delaiPasse = !!fin && fin.getTime() <= auj.getTime()
      cels.push(estSigne ? { k: 'f', txt: fin ? jm(fin) : '✓' } : fin ? (delaiPasse ? { k: 'f', txt: jm(fin), sous: 'écoulé', tip: `Signature possible depuis le ${court(fin)}` }
        : { k: 'c', txt: `J-${ecart(auj, fin)}`, sous: `le ${jm(fin)}`, tip: `Le contrat ne peut pas être signé avant le ${court(fin)}` }) : { k: '', txt: '' })
      // 4. Contrat (+ associé, + prêt de la marque)
      const plusTxt = [docs.associe ? '+ associé' : '', pret ? '+ prêt' : ''].filter(Boolean).join(' ')
      cels.push(contrat ? (pret && pretFaits < 2 ? { k: 'a', txt: jm(contrat), sous: `prêt ${pretFaits}/2`, tip: 'Prêt de la marque : convention de prêt et pacte d’actionnaires à générer' }
        : { k: 'f', txt: jm(contrat), sous: plusTxt || undefined, tip: `Contrat généré le ${court(contrat)}` })
        : estSigne ? { k: 'f', txt: '✓' } : delaiPasse && !c.closed ? { k: 'c', txt: 'à faire', sous: pret ? '+ prêt' : undefined } : { k: '', txt: '' })
      // 5. Signé
      cels.push(estSigne ? { k: 'f', txt: signe ? jm(signe) : '✓', tip: signe ? `Signé le ${court(signe)}` : 'Parcours abouti' }
        : contrat && !c.closed ? { k: 'c', txt: 'à signer', sous: dsContrat.length ? `DocuSign ${jm(jour(dsContrat[dsContrat.length - 1].le))}` : undefined } : { k: '', txt: '' })
      // 6. Countdown (date d'ouverture, accès à l'app envoyé) — basculé : passé au Suivi franchisé du cockpit, ou pas encore.
      if (basculeSuivi) cels.push(c.suiviFranchiseLe ? { k: 'f', txt: jm(jour(c.suiviFranchiseLe)) || '✓', sous: 'Suivi', tip: 'Passé au Suivi franchisé (cockpit) : countdown, application et ouverture s’y suivent' }
        : estSigne && !ouvert ? { k: 'c', txt: 'à envoyer', sous: 'Suivi', tip: 'Contrat signé : à envoyer au Suivi franchisé (fiche → « Envoyer au Suivi franchisé »)' } : { k: '', txt: '' })
      else cels.push(cdn ? (!cdn.ouverture ? { k: 'a', txt: 'Ouverture', sous: 'à dater', tip: 'Countdown créé, date d’ouverture à poser' }
        : !cdn.accesEnvoye ? { k: 'a', txt: 'PIN', sous: 'pas envoyé', tip: 'L’accès à l’app (adresse et code PIN) n’a pas encore été envoyé au franchisé' }
        : { k: 'f', txt: jm(jour(cdn.creeLe)) || '✓', sous: cdn.appareils ? `app · ${cdn.appareils}` : 'PIN envoyé', tip: `Accès envoyé le ${court(jour(cdn.accesEnvoye))}` })
        : estSigne && !ouvert ? { k: 'c', txt: 'à créer' } : { k: '', txt: '' })
      // 7. Ouverture
      cels.push(ouvert ? { k: 'f', txt: ouv ? jm(ouv) : '✓', tip: ouv ? `Ouvert le ${court(ouv)}` : 'Parcours abouti' }
        : ouv ? (cdn && cdn.retard > 0 ? { k: 'a', txt: `J-${ecart(auj, ouv)}`, sous: `${cdn.retard} en retard`, tip: `Ouverture le ${court(ouv)} · ${cdn.retard} point(s) du countdown en retard` }
          : { k: 'c', txt: `J-${ecart(auj, ouv)}`, sous: jm(ouv), tip: `Ouverture le ${court(ouv)}` }) : { k: '', txt: '' })

      // Une étape dépassée (DIP → signé) est faite, même sans trace dans le CRM (dossier d'avant).
      for (let n = 0; n < 5; n++) if (cels[n].k !== 'f' && cels.slice(n + 1, 5).some((x) => x.k === 'f')) cels[n] = { k: 'f', txt: '✓', tip: 'Étape dépassée (sans trace dans le CRM)' }
      const prochain = cels.findIndex((x) => x.k !== 'f')
      let action = ''; let quand = ''
      switch (prochain) {
        case 0: action = `Générer le DIP${nbAnnexes ? ` et ses ${nbAnnexes} annexes` : ''}`; quand = `étape ${i + 1}/${N}`; break
        case 1: action = remise ? 'Déposer le DIP signé (DocuSign)' : 'Remettre le DIP'; quand = remise ? `au plus tard le ${jm(plus(remise, 3))}` : dipGenere ? `DIP généré le ${jm(dipGenere)}` : ''; break
        case 2: action = 'Délai légal en cours'; quand = fin ? `signature possible le ${jm(fin)} · J-${ecart(auj, fin)}` : 'date de remise à enregistrer'; break
        case 3: action = contrat ? 'Générer la convention de prêt et le pacte' : `Générer le contrat${pret ? ' + prêt' : ''}`; quand = fin ? `signature possible depuis le ${jm(fin)}` : ''; break
        case 4: action = 'Faire signer le contrat'; quand = dsContrat.length ? `signé (DocuSign) déposé le ${jm(jour(dsContrat[dsContrat.length - 1].le))}` : contrat ? `contrat généré le ${jm(contrat)}` : ''; break
        case 5: if (basculeSuivi) { action = 'Envoyer au Suivi franchisé'; quand = signe ? `signé le ${jm(signe)}` : ''; break }
          action = !cdn ? 'Créer le countdown' : !cdn.ouverture ? 'Poser la date d’ouverture' : 'Envoyer l’accès à l’app (PIN)'; quand = !cdn ? (signe ? `signé le ${jm(signe)}` : '') : cdn.ouverture ? `ouverture le ${jm(ouv)}` : `countdown créé le ${jm(jour(cdn.creeLe))}`; break
        case 6: if (basculeSuivi) { action = 'Dans le Suivi franchisé'; quand = ''; break }
          action = cdn && cdn.retard > 0 ? `${cdn.retard} point${cdn.retard > 1 ? 's' : ''} du countdown en retard` : cdn?.prochain ? cdn.prochain.titre : 'Ouverture à venir'
          quand = cdn?.prochain && !(cdn.retard > 0) ? `le ${jm(jour(cdn.prochain.date))}` : ouv ? `ouverture le ${jm(ouv)} · J-${ecart(auj, ouv)}` : ''; break
        default: action = 'Boutique ouverte'; quand = ouv ? `depuis le ${court(ouv)}` : ''
      }
      if (arrete) { action = `Parcours arrêté${c.closureReason ? ` — ${c.closureReason}` : ''}`; quand = '' }
      out.push({ c, idx, i, cels, prochain: prochain < 0 ? 7 : prochain, action, quand, ouvert, arrete, cdn, pret, dsAttente, fin })
    })
    return out.sort((a, b) => a.prochain - b.prochain || a.c.name.localeCompare(b.c.name, 'fr'))
  }, [candidates, suivi, cdns, stages, dipIdx, sigIdx, N, nbAnnexes, basculeSuivi])   // eslint-disable-line react-hooks/exhaustive-deps

  const dansPerimetre = (l: Ligne, p: Perimetre) => p === 'tous' ? true : p === 'ouverts' ? l.ouvert : !l.ouvert && !l.arrete
  const t = sansAccent(cherche.trim())
  const lieux = useMemo(() => {
    const m = new Map<string, string>()
    for (const l of lignes) m.set(lieuCle(l.c), lieuLabel(l.c))
    return [...m.entries()].sort((a, b) => a[1].localeCompare(b[1], 'fr'))
  }, [lignes, lieuCle, lieuLabel])
  const filtre = (l: Ligne) => (!lieu || lieuCle(l.c) === lieu) && (!t || sansAccent(`${l.c.name} ${l.c.zone ?? ''} ${l.cdn?.nom ?? ''}`).includes(t))
  const base = lignes.filter((l) => dansPerimetre(l, perimetre) && filtre(l))

  // Tuiles : où en sont les dossiers en cours (un clic filtre la grille).
  const enCours = lignes.filter((l) => dansPerimetre(l, 'encours') && filtre(l))
  const prochaines = (ps: number[]) => enCours.filter((l) => ps.includes(l.prochain))
  const PALIERS: { k: string; l: string; ps: number[]; detail: (ls: Ligne[]) => string }[] = [
    { k: 'dip', l: 'DIP à générer ou remettre', ps: [0, 1], detail: (ls) => { const n = ls.filter((x) => x.dsAttente).length; return n ? `dont ${n} DocuSign en attente` : '' } },
    { k: 'delai', l: 'Délai légal en cours', ps: [2], detail: (ls) => { const d = ls.map((x) => x.fin).filter((x): x is Date => !!x).sort((a, b) => a.getTime() - b.getTime())[0]; return d ? `prochaine signature le ${jm(d)}` : '' } },
    { k: 'contrat', l: 'Contrats à générer ou signer', ps: [3, 4], detail: (ls) => { const n = ls.filter((x) => x.pret).length; return n ? `${n} avec prêt de la marque` : '' } },
    { k: 'cdn', l: basculeSuivi ? 'À envoyer au Suivi franchisé' : 'Countdown à lancer', ps: [5], detail: (ls) => { const n = ls.filter((x) => x.cdn && x.cdn.ouverture && !x.cdn.accesEnvoye).length; return n ? `${n} PIN pas envoyé` : '' } },
    { k: 'ouv', l: basculeSuivi ? 'Dans le Suivi franchisé' : 'Ouvertures à venir', ps: [6], detail: (ls) => { const d = ls.map((x) => jour(x.cdn?.ouverture)).filter((x): x is Date => !!x).sort((a, b) => a.getTime() - b.getTime())[0]; return d ? `la prochaine le ${jm(d)}` : '' } },
  ]
  const palierActif = PALIERS.find((p) => p.k === palier) ?? null
  const vues = palierActif ? prochaines(palierActif.ps) : base

  // Countdown et tâches.
  const projets = (cdns ?? []).filter((p) => !p.archive).map((p) => ({ p, l: lignes.find((x) => x.c.name === p.prospect) ?? null }))
    .filter(({ p, l }) => (!lieu || (l && lieuCle(l.c) === lieu)) && (!t || sansAccent(`${p.prospect} ${p.nom}`).includes(t)))
    .sort((a, b) => (a.p.ouverture ?? '9999') < (b.p.ouverture ?? '9999') ? -1 : 1)
  const [cochant, setCochant] = useState<number | null>(null)
  const cocher = async (id: number, titre: string) => {
    setCochant(id)
    const r = await majCdnPoint(id, { statut: 'done' })
    setCochant(null)
    if (r.d) { onFlash(true, `« ${titre} » marqué fait.`); setRelire((n) => n + 1) } else onFlash(false, `Non enregistré : ${r.erreur}`)
  }

  const puce = (actif: boolean): React.CSSProperties => ({ border: '0.5px solid transparent', background: actif ? ACCENT : '#EDE7DE', color: actif ? '#fff' : '#1C1A17', borderRadius: 8, padding: '5px 11px', fontSize: 12.5, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' })
  const tuile = (k: string, libelle: string, n: React.ReactNode, detail: string, actif: boolean, onClick?: () => void, couleur = '#1C1A17') => (
    <button key={k} type="button" onClick={onClick} disabled={!onClick} aria-pressed={onClick ? actif : undefined}
      style={{ textAlign: 'left', background: '#fff', border: `1px solid ${actif ? ACCENT : LIGNE}`, borderRadius: 12, padding: '11px 14px', cursor: onClick ? 'pointer' : 'default', fontFamily: 'inherit', color: '#1C1A17' }}>
      <div style={{ fontSize: 12, color: SEC, fontWeight: 400 }}>{libelle}</div>
      <div style={{ fontSize: 24, fontWeight: 700, lineHeight: 1.2, color: couleur }}>{n}</div>
      <div style={{ fontSize: 11.5, color: MUT, minHeight: 15 }}>{detail}</div>
    </button>
  )

  return (
    <div>
      <div style={{ display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap', marginBottom: 14 }}>
        <h1 style={{ margin: 0, fontSize: 24, fontWeight: 400, flex: '1 1 auto' }} title="Chaque candidat franchisé, du DIP à l’ouverture de sa boutique">Candidats franchisés</h1>
        {!basculeSuivi && <div role="group" aria-label="Afficher" style={{ display: 'inline-flex', background: '#EDE7DE', borderRadius: 8, padding: 3, gap: 2 }}>
          {([['etapes', 'Étapes du dossier'], ['countdown', 'Countdown et tâches']] as const).map(([k, l]) => (
            <button key={k} type="button" aria-pressed={!pack && mode === k} onClick={() => { choisirMode(k); if (pack) onPack?.(false) }}
              style={{ border: 'none', borderRadius: 7, padding: '6px 13px', fontSize: 13, fontFamily: 'inherit', cursor: 'pointer', background: !pack && mode === k ? '#fff' : 'transparent', fontWeight: 400, color: '#1C1A17' }}>{l}</button>
          ))}
          {onPack && <button type="button" aria-pressed={pack} onClick={() => onPack(true)}
            title="Par dossier : qui fait quoi après le DIP et le contrat, pack de signature, formateurs, équipe — puis examen et renouvellements"
            style={{ border: 'none', borderRadius: 7, padding: '6px 13px', fontSize: 13, fontFamily: 'inherit', cursor: 'pointer', background: pack ? '#fff' : 'transparent', fontWeight: 400, color: '#1C1A17' }}>Pack et examen</button>}
        </div>}
        <input type="search" value={cherche} onChange={(e) => setCherche(e.target.value)} placeholder="Rechercher…" title="Un nom, un lieu" aria-label="Rechercher un candidat franchisé"
          style={{ width: 230, maxWidth: '100%', border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '7px 10px', fontSize: 13, fontFamily: 'inherit' }} />
        <button type="button" onClick={() => setAssistant('')} style={{ border: 'none', borderRadius: 8, padding: '8px 14px', fontSize: 13, fontWeight: 400, fontFamily: 'inherit', cursor: 'pointer', background: ACCENT, color: '#fff' }}
          title="L’assistant franchisé : DIP, remise, 31 jours, contrat, signature, countdown et PIN">＋ Ouvrir un dossier</button>
      </div>
      {erreur && <div style={{ fontSize: 13, color: ROUGE, marginBottom: 10 }}>⚠ Une partie du suivi n'a pas pu être lue ({erreur}).</div>}

      {pack && packContenu}
      {!pack && mode === 'etapes' && (<>
        <div className="crm-fr-tuiles" style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(180px, 1fr))', gap: 10, marginBottom: 12 }}>
          {PALIERS.map((p) => { const ls = prochaines(p.ps); return tuile(p.k, p.l, ls.length, p.detail(ls), palier === p.k, () => setPalier(palier === p.k ? null : p.k)) })}
        </div>
        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', alignItems: 'center', marginBottom: 10 }}>
          {([['encours', 'En cours'], ['ouverts', 'Ouverts'], ['tous', 'Tous']] as const).map(([k, l]) => (
            <button key={k} type="button" onClick={() => { setPerimetre(k); setPalier(null) }} aria-pressed={perimetre === k && !palier} style={puce(perimetre === k && !palier)}
              title={k === 'tous' ? 'En cours et ouverts (un parcours arrêté n’y est plus)' : undefined}>{l} <span style={{ opacity: .75, marginLeft: 3 }}>{lignes.filter((x) => dansPerimetre(x, k) && filtre(x)).length}</span></button>
          ))}
          {palierActif && <button type="button" onClick={() => setPalier(null)} style={puce(true)}>{palierActif.l} ✕</button>}
          <span style={{ flex: 1 }} />
          <select value={lieu} onChange={(e) => setLieu(e.target.value)} aria-label="Lieu" style={{ border: '1px solid rgba(34,34,34,.16)', borderRadius: 8, padding: '6px 9px', fontSize: 12.5, fontFamily: 'inherit', background: '#fff', maxWidth: 240 }}>
            <option value="">Tous les lieux</option>
            {lieux.map(([k, l]) => <option key={k} value={k}>{l}</option>)}
          </select>
        </div>
        <div className="crm-fr-grille" style={{ background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 12, overflow: 'hidden' }}>
          <div className="crm-fr-tete" style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '8px 14px', borderBottom: `1px solid ${LIGNE}`, fontSize: 10.5, fontWeight: 400, letterSpacing: '.06em', textTransform: 'uppercase', color: MUT }}>
            <span style={{ flex: '1 1 180px', minWidth: 0 }}>Candidat franchisé · lieu</span>
            <span style={{ width: 44, flex: '0 0 auto' }}>Étape</span>
            {colonnes.map((l, n) => <span key={l} style={{ ...COL, whiteSpace: 'nowrap', letterSpacing: '.03em' }}>{n + 1} · {l}</span>)}
            <span style={{ flex: '1 1 200px', minWidth: 0 }}>Prochaine action</span>
            {onArreter && <span style={COLA} />}
            <span style={COLF} />
          </div>
          {(suivi === null || cdns === null) && !erreur && <div style={{ padding: 16, fontSize: 13, color: MUT }}>Lecture des dossiers…</div>}
          {suivi !== null && cdns !== null && vues.length === 0 && <div style={{ padding: 16, fontSize: 13, color: MUT }}>{lignes.length ? 'Aucun dossier ne correspond.' : 'Aucun candidat n’est encore arrivé au DIP.'}</div>}
          {vues.map((l) => (
            <div key={l.idx} role="button" tabIndex={0} className="crm-fr-ligne" onClick={() => setAssistant(l.c.name)}
              onKeyDown={(e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); setAssistant(l.c.name) } }}
              style={{ display: 'flex', alignItems: 'center', gap: 8, padding: '9px 14px', borderTop: `1px solid ${LIGNE}`, cursor: 'pointer', fontSize: 12.5, background: '#fff' }}>
              <span className="crm-fr-nom" style={{ flex: '1 1 180px', minWidth: 0, display: 'flex', alignItems: 'center', gap: 9 }}>
                <span aria-hidden="true" style={{ width: 30, height: 30, flex: '0 0 auto', borderRadius: '50%', background: '#EDE7DE', color: SEC, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 11, fontWeight: 400 }}>{initiales(l.c.name)}</span>
                <span style={{ minWidth: 0 }}>
                  <button type="button" onClick={(e) => { e.stopPropagation(); onOuvrir(l.idx) }} title="Ouvrir la fiche"
                    style={{ display: 'block', maxWidth: '100%', border: 'none', background: 'none', padding: 0, fontFamily: 'inherit', fontSize: 13, fontWeight: 400, color: '#1C1A17', cursor: 'pointer', textAlign: 'left', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{l.c.name}</button>
                  <span style={{ display: 'block', fontSize: 11.5, color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{l.c.zone || '—'}</span>
                </span>
              </span>
              <BadgeEtape i={l.i} N={N} phases={phases} gris={l.arrete} />
              {l.cels.map((x, n) => <Case key={n} x={x} libelle={colonnes[n]} />)}
              <span className="crm-fr-action" style={{ flex: '1 1 200px', minWidth: 0 }}>
                <span style={{ display: 'block', fontWeight: 400, color: l.arrete ? MUT : '#1C1A17', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }} title={l.action}>{l.action}</span>
                {l.quand && <span style={{ display: 'block', fontSize: 11.5, color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{l.quand}</span>}
              </span>
              {onArreter && (
                <span className="crm-fr-arret" style={COLA}>
                  {!l.arrete && (
                    <button type="button" onClick={(e) => { e.stopPropagation(); onArreter(l.idx) }} title="Arrêter le parcours : motif, note, e-mail au candidat facultatif"
                      style={{ border: 'none', background: '#EDE7DE', color: ROUGE, borderRadius: 8, padding: '4px 9px', fontSize: 12, fontWeight: 400, fontFamily: 'inherit', cursor: 'pointer', whiteSpace: 'nowrap' }}>⛔ Arrêter</button>
                  )}
                </span>
              )}
              <span style={COLF}>
                <span style={{ display: 'inline-block', background: '#EDE7DE', borderRadius: 8, padding: '4px 9px', fontSize: 12, fontWeight: 400 }}>Ouvrir ›</span>
              </span>
            </div>
          ))}
        </div>
      </>)}

      {!pack && mode === 'countdown' && (() => {
        const actifs = projets.filter(({ p }) => !p.ouverture || (jour(p.ouverture)?.getTime() ?? 0) >= auj.getTime())
        const ret = projets.reduce((s, { p }) => s + p.retard, 0)
        const parLieu = projets.filter(({ p }) => p.retard > 0).sort((a, b) => b.p.retard - a.p.retard).slice(0, 2).map(({ p }) => `${p.retard} à ${p.nom.replace(/^L'Atelier By\s*(—\s*)?/i, '')}`).join(' · ')
        const sept = projets.reduce((s, { p }) => s + (p.sept ?? 0), 0)
        const adater = projets.reduce((s, { p }) => s + p.adater, 0)
        const installes = projets.filter(({ p }) => (p.appareils ?? 0) > 0).length
        const sansPin = projets.filter(({ p }) => !p.accesEnvoye).length
        const prochaine = actifs.map(({ p }) => jour(p.ouverture)).filter((x): x is Date => !!x).sort((a, b) => a.getTime() - b.getTime())[0]
        return (<>
          <div className="crm-fr-tuiles" style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(180px, 1fr))', gap: 10, marginBottom: 14 }}>
            {tuile('cours', 'Countdowns en cours', actifs.length, prochaine ? `la prochaine ouverture le ${jm(prochaine)}` : '', false)}
            {tuile('retard', 'Points en retard', ret, parLieu, false, undefined, ret ? ROUGE : '#1C1A17')}
            {tuile('sept', 'À faire dans les 7 jours', sept, 'tous candidats franchisés', false)}
            {tuile('adater', 'Points à dater', adater, adater ? 'sans date d’ouverture ou à dater' : '', false)}
            {tuile('app', 'App installée', `${installes} / ${projets.length}`, sansPin ? `${sansPin} PIN pas envoyé` : '', false)}
          </div>
          {cdns === null && <div style={{ padding: 16, fontSize: 13, color: MUT }}>Lecture des countdowns…</div>}
          {cdns !== null && projets.length === 0 && <div style={{ padding: 16, fontSize: 13, color: MUT }}>Aucun countdown{lieu || t ? ' ne correspond' : ' : il se crée à la signature du contrat'}.</div>}
          <div style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
            {projets.map(({ p, l }) => {
              const ouv = jour(p.ouverture)
              const pct = p.total ? Math.round((p.faits / p.total) * 100) : 0
              const j = ouv ? ecart(auj, ouv) : null
              return (
                <article key={p.id} style={{ background: '#fff', border: `1px solid ${LIGNE}`, borderRadius: 12, overflow: 'hidden' }}>
                  <div className="crm-fr-cdn" style={{ display: 'flex', alignItems: 'center', gap: 12, padding: '12px 16px', flexWrap: 'wrap' }}>
                    <span style={{ display: 'flex', alignItems: 'center', gap: 10, flex: '1 1 220px', minWidth: 0 }}>
                      <span aria-hidden="true" style={{ width: 34, height: 34, flex: '0 0 auto', borderRadius: '50%', background: '#EDE7DE', color: SEC, display: 'inline-flex', alignItems: 'center', justifyContent: 'center', fontSize: 12, fontWeight: 400 }}>{initiales(p.prospect)}</span>
                      <span style={{ minWidth: 0 }}>
                        <button type="button" onClick={() => l && onOuvrir(l.idx)} disabled={!l} title={l ? 'Ouvrir la fiche' : undefined}
                          style={{ display: 'block', maxWidth: '100%', border: 'none', background: 'none', padding: 0, fontFamily: 'inherit', fontSize: 14, fontWeight: 400, color: '#1C1A17', cursor: l ? 'pointer' : 'default', textAlign: 'left', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{p.prospect}</button>
                        <span style={{ display: 'block', fontSize: 12, color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>{p.nom}{ouv ? ` · ouverture le ${court(ouv)}` : ' · date d’ouverture à poser'}</span>
                      </span>
                    </span>
                    <span style={{ width: 70, flex: '0 0 auto', textAlign: 'center', borderRadius: 6, padding: '3px 0', fontSize: 12, fontWeight: 400, background: j === null ? '#FBF1DE' : '#EDE7DE', color: j === null ? '#8A5A12' : j < 0 ? VERT : '#1C1A17' }}>
                      {j === null ? 'à dater' : j < 0 ? 'ouvert' : j === 0 ? 'J0' : `J-${j}`}</span>
                    <span style={{ width: 170, flex: '0 0 auto' }} title={`${p.faits} points faits sur ${p.total}`}>
                      <span style={{ display: 'block', fontSize: 12, color: SEC, marginBottom: 4 }}>{p.faits} / {p.total} faits · {pct} %</span>
                      <span style={{ display: 'block', height: 6, background: '#EDE7DE', borderRadius: 3, overflow: 'hidden' }}><span style={{ display: 'block', width: `${pct}%`, height: '100%', background: VERT }} /></span>
                    </span>
                    <span style={{ width: 92, flex: '0 0 auto', textAlign: 'center', borderRadius: 6, padding: '3px 0', fontSize: 12, fontWeight: 400, border: `1px solid ${p.retard ? ROUGE : 'transparent'}`, color: p.retard ? ROUGE : MUT, background: p.retard ? '#FDF5F5' : '#EDE7DE' }}>{p.retard} en retard</span>
                    <span style={{ width: 80, flex: '0 0 auto', textAlign: 'center', borderRadius: 6, padding: '3px 0', fontSize: 12, fontWeight: 400, color: p.adater ? '#8A5A12' : MUT, background: p.adater ? '#FBF1DE' : '#EDE7DE' }}>{p.adater} à dater</span>
                    <span style={{ width: 128, flex: '0 0 auto', textAlign: 'center', borderRadius: 6, padding: '3px 0', fontSize: 12, fontWeight: 400, color: !p.accesEnvoye ? AMBRE : SEC, background: !p.accesEnvoye ? '#FBF1DE' : '#EDE7DE' }}
                      title={p.accesEnvoye ? `Accès envoyé le ${court(jour(p.accesEnvoye))}` : 'L’adresse et le code PIN n’ont pas encore été envoyés'}>
                      {!p.accesEnvoye ? '⚠ PIN pas envoyé' : p.appareils ? `App · ${p.appareils} appareil${(p.appareils ?? 0) > 1 ? 's' : ''}` : 'PIN envoyé'}</span>
                    <span style={{ display: 'flex', gap: 6, flex: '0 0 auto' }}>
                      {l && <button type="button" onClick={() => setAssistant(p.prospect)} style={{ border: 'none', background: '#EDE7DE', borderRadius: 8, padding: '5px 10px', fontSize: 12, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }} title="L’assistant franchisé, étape Countdown et PIN">Assistant</button>}
                      <button type="button" onClick={() => onCountdown(p.id)} style={{ border: 'none', background: '#EDE7DE', borderRadius: 8, padding: '5px 10px', fontSize: 12, fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit' }}>Countdown ›</button>
                    </span>
                  </div>
                  <div style={{ borderTop: `1px solid ${LIGNE}`, padding: '8px 16px 10px', background: '#FBF9F5' }}>
                    <div style={{ fontSize: 10.5, fontWeight: 400, letterSpacing: '.08em', textTransform: 'uppercase', color: MUT, margin: '2px 0 6px' }}>Tâches à faire</div>
                    {!(p.taches ?? []).length && <div style={{ fontSize: 12.5, color: MUT, padding: '2px 0 4px' }}>{ouv ? 'Rien dans les 14 prochains jours.' : 'Les tâches se datent dès que l’ouverture est posée.'}</div>}
                    {(p.taches ?? []).slice(0, 8).map((x) => {
                      const d = jour(x.date)
                      const dans = d ? ecart(auj, d) : null
                      return (
                        <div key={x.id} className="crm-fr-tache" style={{ display: 'flex', alignItems: 'center', gap: 10, padding: '5px 0', fontSize: 12.5 }}>
                          <input type="checkbox" checked={false} disabled={cochant === x.id} onChange={() => void cocher(x.id, x.titre)} aria-label={`Marquer « ${x.titre} » comme fait`} style={{ width: 16, height: 16, flex: '0 0 auto', accentColor: ACCENT, cursor: 'pointer' }} />
                          <span style={{ width: 78, flex: '0 0 auto', textAlign: 'center', borderRadius: 6, padding: '2px 0', fontSize: 11.5, fontWeight: 400, border: `1px solid ${x.retard ? ROUGE : 'transparent'}`, color: x.retard ? ROUGE : SEC, background: x.retard ? '#FDF5F5' : '#EDE7DE' }}>
                            {x.retard ? 'en retard' : dans === 0 ? 'aujourd’hui' : `dans ${dans} j`}</span>
                          <span style={{ width: 44, flex: '0 0 auto', color: SEC }}>{jm(d)}</span>
                          <span style={{ flex: '1 1 auto', minWidth: 0, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }} title={x.titre}>{x.titre}</span>
                          <span style={{ width: 96, flex: '0 0 auto', textAlign: 'center', borderRadius: 6, background: '#EDE7DE', fontSize: 11.5, padding: '2px 0' }}>{RESP[x.resp]}</span>
                        </div>
                      )
                    })}
                    {(p.taches ?? []).length > 8 && (
                      <button type="button" onClick={() => onCountdown(p.id)} style={{ border: 'none', background: 'none', padding: '4px 0 0', fontFamily: 'inherit', fontSize: 12.5, color: ACCENT, cursor: 'pointer' }}>
                        + {(p.taches ?? []).length - 8} autre{(p.taches ?? []).length - 8 > 1 ? 's' : ''} dans le countdown ›</button>
                    )}
                  </div>
                </article>
              )
            })}
          </div>
        </>)
      })()}

      {assistant !== null && (
        <AssistantContrat candidates={candidates} stages={stages} templates={templates} suivi={suivi} initial={assistant} onCandidat={setAssistant}
          dipIdx={dipIdx} sigIdx={sigIdx} onGenerer={onGenerer} onOuvrir={onOuvrir} onClose={() => setAssistant(null)} onMaj={() => setRelire((n) => n + 1)}
          onCountdown={(id) => { setAssistant(null); onCountdown(id) }} onFlash={onFlash} onConditions={onConditions}
          onRecommencer={onRecommencer} onEffacer={onEffacer} onEtatCivil={onEtatCivil} onDateDip={onDateDip} fiche={dossier} couvert={couvert} onFiche={onFiche} phases={phases} basculeSuivi={suiviSu}
          onAvenant={(nom) => {
            const docs = suivi?.docs[nom] ?? {}
            const c = candidates.find((x) => x.name === nom)
            const signe = c && sigIdx >= 0 && aSigne(c, sigIdx) ? jour(dateEtape(c, sigIdx)) : null
            const dateCtr = signe ?? jour(docs.contrat)
            onGenerer({ code: 'avenant-contrat', cand: nom, etape: sigIdx >= 0 ? stages[sigIdx].name : '', sansDeja: true,
              initiales: { avenant_no: String((docs.avenants ?? 0) + 1), ...(dateCtr ? { date_contrat: dateCtr.toLocaleDateString('fr-BE', { day: 'numeric', month: 'long', year: 'numeric' }) } : {}) } })
          }} />
      )}
    </div>
  )
}

const COL: React.CSSProperties = { width: 92, flex: '0 0 auto' }
const COLF: React.CSSProperties = { width: 72, flex: '0 0 auto', textAlign: 'right' }
const COLA: React.CSSProperties = { width: 92, flex: '0 0 auto', textAlign: 'right' }

/** Une case de la grille : badge de largeur fixe (fait vert, en cours bordeaux pâle, ⚠ ambre), petite ligne dessous. */
function Case({ x, libelle }: { x: Cel; libelle: string }) {
  const style: React.CSSProperties = x.k === 'f' ? { background: '#E7F2EA', color: VERT }
    : x.k === 'c' ? { background: '#F9EEF0', color: ACCENT }
    : x.k === 'a' ? { background: '#FBF1DE', color: '#8A5A12' } : {}
  return (
    <span className="crm-fr-c" data-l={libelle} style={{ ...COL, display: 'flex', flexDirection: 'column', gap: 2 }} title={x.tip}>
      {x.k
        ? <span style={{ ...style, display: 'block', width: 84, boxSizing: 'border-box', textAlign: 'center', borderRadius: 6, padding: '2px 0', fontSize: 11.5, fontWeight: 400, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis' }}>
            {x.k === 'f' && x.txt !== '✓' ? '✓ ' : x.k === 'a' ? '⚠ ' : ''}{x.txt}</span>
        : <span style={{ display: 'block', width: 84, height: 3, borderRadius: 2, background: '#EDE7DE', margin: '8px 0' }} />}
      {x.sous && <span style={{ fontSize: 10.5, color: MUT, whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', width: 88 }}>{x.sous}</span>}
    </span>
  )
}
