/**
 * Langue du candidat (CRM) — tout ce qu'on lui envoie part dans SA langue.
 *
 * Le français reste la langue de l'équipe et la SOURCE de chaque modèle. La
 * version néerlandaise ou anglaise d'un modèle est produite par le serveur
 * (lib/traduction.php : relue par l'équipe si elle l'a corrigée, sinon
 * traduction IA mise en cache). Ce module ne contient que :
 *  - le type et le sélecteur de langue,
 *  - les textes FIXES du code envoyés au candidat (lignes 👉, e-mails
 *    d'arrêt par défaut, confirmation de rendez-vous…) — jamais d'IA pour
 *    eux, un dictionnaire relu.
 */
import { useState } from 'react'
import { apiFetch } from './api'

export type Lang = 'fr' | 'nl' | 'en'
export const LANGS: { v: Lang; court: string; nom: string }[] = [
  { v: 'fr', court: 'FR', nom: 'Français' },
  { v: 'nl', court: 'NL', nom: 'Néerlandais' },
  { v: 'en', court: 'EN', nom: 'Anglais' },
]
export const langOf = (v?: string | null): Lang => (v === 'nl' || v === 'en' ? v : 'fr')
export const nomLangue = (l?: string | null) => LANGS.find((x) => x.v === langOf(l))!.nom.toLowerCase()
/** Locale des dates et nombres envoyés au candidat. */
export const localeOf = (l?: string | null) => ({ fr: 'fr-BE', nl: 'nl-BE', en: 'en-GB' })[langOf(l)]

/** Sélecteur FR · NL · EN, mêmes boutons partout (fiche, encodage). */
export function ChoixLangue({ value, onChange, taille = 'normal' }: { value?: string | null; onChange: (l: Lang) => void; taille?: 'normal' | 'petit' }) {
  const v = langOf(value)
  return (
    <div role="radiogroup" aria-label="Langue du candidat" style={{ display: 'inline-flex', background: '#EDE7DE', borderRadius: 8, padding: 3, gap: 2 }}>
      {LANGS.map((l) => (
        <button key={l.v} type="button" role="radio" aria-checked={v === l.v} onClick={() => onChange(l.v)} title={l.nom}
          style={{ border: 'none', borderRadius: 8, padding: taille === 'petit' ? '4px 10px' : '6px 14px', fontSize: taille === 'petit' ? '11px' : '12.5px', fontWeight: 400, cursor: 'pointer', fontFamily: 'inherit', background: v === l.v ? '#fff' : 'transparent', color: v === l.v ? '#1C1A17' : '#7A736A', boxShadow: v === l.v ? '0 1px 2px rgba(34,34,34,.14)' : 'none' }}>
          {l.court}
        </button>
      ))}
    </div>
  )
}

/* ---------------------------------------------------------------------------
 * Traduction des MODÈLES (par le serveur) : on traduit le gabarit français
 * AVANT d'y remplacer les {variables} — elles traversent la traduction
 * intactes, et le cache sert à tous les candidats de la même langue.
 * ------------------------------------------------------------------------- */
export type Traduits = { textes: string[]; ok: boolean; manquants: number; ia: boolean }

/**
 * Traduit des textes français. `ok` = tout est réellement dans la langue
 * (sinon certains sont restés en français : IA indisponible). En français,
 * rien n'est demandé au serveur. `genre: 'sms'` : un texte de SMS, que l'IA
 * garde aussi bref que le français (facturé par tranche de 160 caractères).
 */
export async function traduire(textes: string[], lang?: string | null, genre?: 'sms'): Promise<Traduits> {
  const l = langOf(lang)
  if (l === 'fr' || textes.every((t) => !t.trim())) return { textes, ok: true, manquants: 0, ia: false }
  // Le serveur traduit 20 textes par appel : au-delà, on enchaîne.
  if (textes.length > 20) {
    const parts: Traduits[] = []
    for (let i = 0; i < textes.length; i += 20) parts.push(await traduire(textes.slice(i, i + 20), l, genre))
    return { textes: parts.flatMap((p) => p.textes), ok: parts.every((p) => p.ok), manquants: parts.reduce((n, p) => n + p.manquants, 0), ia: parts.some((p) => p.ia) }
  }
  try {
    const r = await apiFetch('/translate', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ textes, lang: l, ...(genre ? { genre } : {}) }) })
    const d = await r.json().catch(() => null)
    if (!r.ok || !d || !Array.isArray(d.textes)) return { textes, ok: false, manquants: textes.length, ia: false }
    return { textes: d.textes as string[], ok: !!d.ok, manquants: Number(d.manquants ?? 0), ia: !!d.ia }
  } catch { return { textes, ok: false, manquants: textes.length, ia: false } }
}

export type LigneTraduction = { fr: string; txt: string; origine: 'ia' | 'manuel' | 'aucune' }

/** Traductions connues de textes (sans en créer) — pour l'éditeur. Le
 *  serveur en lit 40 par appel : une liste plus longue part en plusieurs fois. */
export async function lireTraductions(textes: string[], lang: Lang): Promise<LigneTraduction[]> {
  const vide = (l: string[]) => l.map((fr) => ({ fr, txt: '', origine: 'aucune' as const }))
  const out: LigneTraduction[] = []
  for (let i = 0; i < textes.length; i += 40) {
    const part = textes.slice(i, i + 40)
    try {
      const r = await apiFetch('/translations/lire', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ textes: part, lang }) })
      const d = await r.json().catch(() => null)
      out.push(...(Array.isArray(d?.lignes) && d.lignes.length === part.length ? d.lignes : vide(part)))
    } catch { out.push(...vide(part)) }
  }
  return out
}

/**
 * Traduit une LISTE de libellés courts par lots (un appel IA par lot de 40
 * côté serveur, au lieu d'un par libellé) — pour le dossier d'implantation.
 * `onAvance(faits, total)` suit la progression. Même cache que `traduire`.
 */
export async function traduireLot(textes: string[], lang: Lang, onAvance?: (faits: number, total: number) => void, contexte: 'dossier' | 'questionnaire' | 'documents' = 'dossier'): Promise<Traduits> {
  if (lang === 'fr' || textes.length === 0) return { textes, ok: true, manquants: 0, ia: false }
  const out: string[] = []
  let manquants = 0, ia = false
  for (let i = 0; i < textes.length; i += 40) {
    const part = textes.slice(i, i + 40)
    try {
      const r = await apiFetch('/translate/lot', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ textes: part, lang, contexte }) })
      const d = await r.json().catch(() => null)
      if (!r.ok || !d || !Array.isArray(d.textes) || d.textes.length !== part.length) { out.push(...part); manquants += part.length }
      else { out.push(...(d.textes as string[])); manquants += Number(d.manquants ?? 0); ia = ia || !!d.ia }
    } catch { out.push(...part); manquants += part.length }
    onAvance?.(Math.min(i + 40, textes.length), textes.length)
  }
  return { textes: out, ok: manquants === 0, manquants, ia }
}

/** Enregistre une traduction relue (prioritaire sur l'IA). txt vide = l'oublier. */
export async function enregistrerTraduction(fr: string, lang: Lang, txt: string): Promise<boolean> {
  try {
    const r = await apiFetch('/translations', { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ fr, lang, txt }) })
    return r.ok
  } catch { return false }
}

/* ---------------------------------------------------------------------------
 * Textes FIXES envoyés au candidat (dictionnaire relu, pas d'IA).
 * ------------------------------------------------------------------------- */
const D = {
  'lien.espace': { fr: '👉 Accéder à mon espace candidat en un clic', nl: '👉 Met één klik naar mijn kandidatenruimte', en: '👉 Open my candidate area in one click' },
  'lien.questionnaire': { fr: "👉 Remplir le questionnaire de l'étape", nl: '👉 De vragenlijst van deze stap invullen', en: '👉 Fill in the questionnaire for this step' },
  'lien.calendrier': { fr: '👉 Ajouter à mon calendrier', nl: '👉 Toevoegen aan mijn agenda', en: '👉 Add to my calendar' },
  'rdv.objet': { fr: 'Votre rendez-vous — {quand}', nl: 'Uw afspraak — {quand}', en: 'Your appointment — {quand}' },
  'rdv.corps': {
    fr: 'Bonjour,\n\nVotre rendez-vous est confirmé : {quand}.\nLieu : {lieu}\n\n{annexes}À très bientôt,\nL\'équipe L\'Atelier By',
    nl: 'Beste,\n\nUw afspraak is bevestigd: {quand}.\nPlaats: {lieu}\n\n{annexes}Tot binnenkort,\nHet team van L\'Atelier By',
    en: 'Hello,\n\nYour appointment is confirmed: {quand}.\nLocation: {lieu}\n\n{annexes}See you soon,\nThe L\'Atelier By team',
  },
  'rdv.annexes': { fr: 'Vous trouverez ci-joint les documents utiles à cet échange.\n\n', nl: 'In bijlage vindt u de documenten voor dit gesprek.\n\n', en: 'Please find attached the documents for this meeting.\n\n' },
  'rdv.annexe': { fr: 'Vous trouverez ci-joint le document utile à cet échange.\n\n', nl: 'In bijlage vindt u het document voor dit gesprek.\n\n', en: 'Please find attached the document for this meeting.\n\n' },
  'rdv.visio': { fr: 'en visioconférence', nl: 'via videogesprek', en: 'by video call' },
  'rdv.apreciser': { fr: 'à préciser', nl: 'nog te bepalen', en: 'to be confirmed' },
  // Renvoi d'un questionnaire en attente (fiche → Questionnaires → « ↻ Renvoyer »). SMS en GSM-7.
  'quest.objet': { fr: "Votre questionnaire — L'Atelier By", nl: "Uw vragenlijst — L'Atelier By", en: "Your questionnaire — L'Atelier By" },
  'quest.corps': {
    fr: "Bonjour {prenom},\n\nPour avancer dans votre projet, il nous manque vos réponses au questionnaire « {questionnaire} ». Il ne prend que quelques minutes.\n\n👉 Compléter le questionnaire : {lien}\n\nMerci d'avance,\nL'équipe L'Atelier By",
    nl: "Beste {prenom},\n\nOm verder te gaan met uw project missen we nog uw antwoorden op de vragenlijst « {questionnaire} ». Het duurt maar enkele minuten.\n\n👉 De vragenlijst invullen: {lien}\n\nAlvast bedankt,\nHet team van L'Atelier By",
    en: "Hello {prenom},\n\nTo move your project forward, we still need your answers to the questionnaire « {questionnaire} ». It only takes a few minutes.\n\n👉 Fill in the questionnaire: {lien}\n\nThank you in advance,\nThe L'Atelier By team",
  },
  'quest.corps.court': {
    fr: "Bonjour {prenom},\n\nPour avancer dans votre projet, il nous manque vos réponses à notre questionnaire. Il ne prend que quelques minutes.\n\n👉 Compléter le questionnaire : {lien}\n\nMerci d'avance,\nL'équipe L'Atelier By",
    nl: "Beste {prenom},\n\nOm verder te gaan met uw project missen we nog uw antwoorden op onze vragenlijst. Het duurt maar enkele minuten.\n\n👉 De vragenlijst invullen: {lien}\n\nAlvast bedankt,\nHet team van L'Atelier By",
    en: "Hello {prenom},\n\nTo move your project forward, we still need your answers to our questionnaire. It only takes a few minutes.\n\n👉 Fill in the questionnaire: {lien}\n\nThank you in advance,\nThe L'Atelier By team",
  },
  'quest.sms': { fr: "Bonjour {prenom}, il nous manque vos réponses au questionnaire de L'Atelier By : {lien} Merci !", nl: "Beste {prenom}, we missen nog uw antwoorden op de vragenlijst van L'Atelier By: {lien} Bedankt!", en: "Hello {prenom}, we still need your answers to the L'Atelier By questionnaire: {lien} Thank you!" },
  // SMS de rendez-vous (formulaire de rendez-vous, case « par SMS ») — tout en GSM-7 (1 SMS).
  'rdv.sms': { fr: "Bonjour {prenom}, votre rendez-vous avec L'Atelier By est confirmé : {quand}{ou}. Au plaisir de vous voir !", nl: "Beste {prenom}, uw afspraak met L'Atelier By is bevestigd: {quand}{ou}. Tot dan!", en: "Hello {prenom}, your appointment with L'Atelier By is confirmed: {quand}{ou}. See you soon!" },
  'rdv.sms.modif': { fr: "Bonjour {prenom}, votre rendez-vous avec L'Atelier By est déplacé : {quand}{ou}. Au plaisir de vous voir !", nl: "Beste {prenom}, uw afspraak met L'Atelier By is verplaatst: {quand}{ou}. Tot dan!", en: "Hello {prenom}, your appointment with L'Atelier By has been moved: {quand}{ou}. See you soon!" },
  'rdv.sms.annule': { fr: "Bonjour {prenom}, votre rendez-vous avec L'Atelier By du {quand} est annulé. Nous revenons vers vous très vite.", nl: "Beste {prenom}, uw afspraak met L'Atelier By van {quand} is geannuleerd. We nemen snel contact met u op.", en: "Hello {prenom}, your appointment with L'Atelier By on {quand} is cancelled. We will get back to you soon." },
  'rdv.sms.a': { fr: ' à ', nl: ' om ', en: ' at ' },
  'rdv.sms.tel': { fr: ', nous vous appellerons', nl: ', wij bellen u', en: ', we will call you' },
  'rdv.sms.visio': { fr: ', en visio : {lien}', nl: ', via video: {lien}', en: ', by video: {lien}' },
  'rdv.sms.lieu': { fr: ', {lieu}', nl: ', {lieu}', en: ', {lieu}' },
  'sign.objet': { fr: 'À signer : {doc}', nl: 'Te ondertekenen: {doc}', en: 'To sign: {doc}' },
  'pj.preparation': { fr: 'Préparation — ', nl: 'Voorbereiding — ', en: 'Preparation — ' },
} as const
export type CleFixe = keyof typeof D
export function fixe(cle: CleFixe, lang?: string | null, vars: Record<string, string> = {}): string {
  let s: string = D[cle][langOf(lang)]
  for (const [k, v] of Object.entries(vars)) s = s.split('{' + k + '}').join(v)
  return s
}

/**
 * Bandeau des messages LIBRES (Écrire, Messagerie) : le consultant écrit
 * lui-même, rien n'est traduit d'office — un texte libre peut déjà être
 * rédigé dans la langue du candidat. On rappelle la langue, et on propose
 * de traduire le brouillon français d'un clic (relisible avant envoi).
 */
export function BandeauLangue({ lang, nom, textes, onTraduit, genre }: {
  lang?: string | null; nom: string
  /** 'sms' : la traduction reste aussi brève que le français. */
  genre?: 'sms'
  /** Objet et corps actuels (en français). */
  textes: string[]
  onTraduit: (t: string[]) => void
}) {
  const [busy, setBusy] = useState(false)
  const [err, setErr] = useState('')
  const l = langOf(lang)
  if (l === 'fr') return null
  const go = async () => {
    if (busy || textes.every((t) => !t.trim())) return
    setBusy(true); setErr('')
    const r = await traduire(textes, l, genre)
    setBusy(false)
    if (!r.ok) { setErr('Traduction indisponible (IA non configurée ?) — écrivez directement dans sa langue.'); return }
    onTraduit(r.textes)
  }
  return (
    <div style={{ display: 'flex', alignItems: 'center', gap: 10, flexWrap: 'wrap', background: '#EEF3FA', border: '1px solid rgba(46,94,140,.22)', borderRadius: 10, padding: '8px 12px', margin: '0 0 12px', fontSize: '12.5px', color: '#2E5E8C', lineHeight: 1.5 }}>
      <span title="Écrivez-lui dans sa langue, ou rédigez en français puis traduisez." style={{ flex: '1 1 240px' }}><b>{nom.split(' ')[0]}</b> lit le <b>{nomLangue(l)}</b>.</span>
      <button type="button" onClick={() => void go()} disabled={busy || textes.every((t) => !t.trim())}
        style={{ flex: '0 0 auto', border: '1px solid rgba(46,94,140,.35)', background: '#fff', color: '#2E5E8C', borderRadius: 8, padding: '5px 12px', fontSize: '12px', fontWeight: 400, cursor: busy ? 'default' : 'pointer', fontFamily: 'inherit', opacity: textes.every((t) => !t.trim()) ? 0.5 : 1 }}>
        ✨ {busy ? 'Traduction…' : `Traduire en ${nomLangue(l)}`}
      </button>
      {err && <span style={{ flexBasis: '100%', color: '#9B2C2C' }}>{err}</span>}
    </div>
  )
}
