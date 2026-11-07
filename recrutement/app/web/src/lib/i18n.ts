/**
 * Langue de l'espace candidat — français, néerlandais, anglais.
 *
 * D'où vient la langue :
 *   · connecté : celle de la fiche du candidat (crm_candidates.lang), renvoyée
 *     par /bootstrap — c'est elle que le CRM utilise pour ses e-mails ;
 *   · avant connexion (écran de connexion, questionnaire public) : le choix
 *     mémorisé sur cet appareil, sinon le réglage du navigateur.
 * L'adresse IP donnerait le pays, pas la langue : en Belgique elle ne
 * distingue pas un francophone d'un néerlandophone, et se tromperait donc une
 * fois sur deux à Bruxelles. Le candidat garde la main : le sélecteur
 * FR · NL · EN du bandeau force la langue (et l'enregistre sur sa fiche).
 *
 * RÈGLE ABSOLUE — traduire n'affecte QUE ce que le candidat lit. Les valeurs
 * envoyées au serveur restent en français :
 *   · « Oui » / « Non » et les options des questionnaires portent la
 *     pondération (les points sont indexés dessus) ;
 *   · les trimestres et les périodes sont relus par la fiche CRM.
 * Une réponse traduite casserait le score ou rendrait la fiche illisible.
 */
import { useSyncExternalStore } from 'react'

export type Lang = 'fr' | 'nl' | 'en'
export const LANGS: Lang[] = ['fr', 'nl', 'en']

const fr = {
  /* ---- Questionnaire (public et espace) ---- */
  hello: 'Bonjour',
  introDefault: "Quelques questions pour préparer notre échange. Vos réponses nous permettent de vous proposer l'emplacement et l'accompagnement qui vous correspondent.",
  send: 'Envoyer mes réponses',
  sending: 'Envoi…',
  required: '⚠ Cette question est obligatoire.',
  privacy: "Vos réponses ne sont visibles que par l'équipe L'Atelier By.",
  personal: 'Ce lien vous est personnel — ne le transférez pas.',
  thanks: 'Merci',
  thanksBody: 'Vos réponses nous sont bien parvenues. Nous revenons vers vous très vite pour la suite.',
  loading: 'Chargement…',
  linkTitle: 'Lien indisponible',
  linkDead: "Ce lien n'est plus valable.",
  offline: 'Connexion impossible. Réessayez dans un instant.',
  unexpected: (code: number) => `Le serveur n'a pas répondu comme prévu (erreur ${code}).`,
  sendFailed: (code: number) => `L'envoi a échoué (erreur ${code}). Réessayez.`,
  yes: 'Oui',
  no: 'Non',
  from: 'De',
  to: 'à',
  month: 'Mois',
  year: 'Année',
  day: 'Jour',
  hour: 'Heure',
  weekdays: ['Lu', 'Ma', 'Me', 'Je', 'Ve', 'Sa', 'Di'],
  pickDay: "Choisissez d'abord un jour",
  prevMonth: 'Mois précédent',
  nextMonth: 'Mois suivant',
  asap: 'Dès que possible',
  quarter: (n: number, y: number) => `${['1er', '2e', '3e', '4e'][n - 1]} Trimestre ${y}`,
  currentJob: 'Poste actuel',
  expIntro: ['Vos ', '3 dernières expériences professionnelles', ', de la plus récente à la plus ancienne.'],
  expRole: 'Poste occupé — ex. Responsable de magasin',
  expResp: 'Responsabilités — ex. équipe de 6 personnes, ouverture/fermeture, gestion des stocks',
  expAdd: (n: number, max: number) => `+ Ajouter une expérience (${n}/${max})`,
  expRemove: 'Retirer cette expérience',
  expMax: (max: number) => `Maximum ${max} expériences — indiquez les plus significatives.`,
  noSlot: "Aucun créneau n'est disponible pour l'instant. Nous vous recontacterons pour convenir d'un rendez-vous.",
  sectionOf: (n: number, total: number) => `Section ${n} sur ${total}`,
  draftKept: '💾 Vos réponses sont gardées sur cet appareil : vous pouvez fermer la page et revenir plus tard.',
  draftRestored: 'Vos réponses précédentes ont été reprises.',
  dispoFirst: 'Cliquez un jour dans le calendrier.',
  dispoMore: (n: number) => `＋ Cliquez un autre jour dans le calendrier (${n} restant${n > 1 ? 's' : ''})`,
  dispoFull: (max: number) => `${max} jours au maximum — retirez-en un pour en choisir un autre.`,
  dispoMoment: 'Choisissez au moins un moment pour ce jour.',
  dispoRemove: '✕ retirer',
  dispoFoot: (max: number) => `Jusqu’à ${max} jours · dimanches et jours passés éteints`,
  photoPick: '📷 Prendre ou choisir une photo',
  photoChange: '📷 Changer la photo',
  photoRemove: '✕ retirer',
  photoAttached: '✓ Photo jointe',
  photoBusy: 'Préparation de la photo…',
  photoError: 'Cette image n’a pas pu être lue — essayez une photo JPEG ou PNG.',
  months: ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'],
  /* ---- Cadre de l'espace ---- */
  language: 'Langue',
}

export type Strings = typeof fr

const nl: Strings = {
  hello: 'Hallo',
  introDefault: 'Een paar vragen om ons gesprek voor te bereiden. Uw antwoorden helpen ons de locatie en de begeleiding voor te stellen die bij u passen.',
  send: 'Mijn antwoorden versturen',
  sending: 'Versturen…',
  required: '⚠ Deze vraag is verplicht.',
  privacy: "Uw antwoorden zijn alleen zichtbaar voor het team van L'Atelier By.",
  personal: 'Deze link is persoonlijk — stuur hem niet door.',
  thanks: 'Bedankt',
  thanksBody: 'Uw antwoorden zijn goed aangekomen. We nemen zeer binnenkort contact met u op.',
  loading: 'Laden…',
  linkTitle: 'Link niet beschikbaar',
  linkDead: 'Deze link is niet meer geldig.',
  offline: 'Verbinding mislukt. Probeer het zo dadelijk opnieuw.',
  unexpected: (code: number) => `De server antwoordde niet zoals verwacht (fout ${code}).`,
  sendFailed: (code: number) => `Versturen mislukt (fout ${code}). Probeer opnieuw.`,
  yes: 'Ja',
  no: 'Nee',
  from: 'Van',
  to: 'tot',
  month: 'Maand',
  year: 'Jaar',
  day: 'Dag',
  hour: 'Uur',
  weekdays: ['Ma', 'Di', 'Wo', 'Do', 'Vr', 'Za', 'Zo'],
  pickDay: 'Kies eerst een dag',
  prevMonth: 'Vorige maand',
  nextMonth: 'Volgende maand',
  asap: 'Zo snel mogelijk',
  quarter: (n: number, y: number) => `${n}e kwartaal ${y}`,
  currentJob: 'Huidige functie',
  expIntro: ['Uw ', '3 laatste werkervaringen', ', van de meest recente naar de oudste.'],
  expRole: 'Functie — bv. Winkelverantwoordelijke',
  expResp: 'Verantwoordelijkheden — bv. team van 6 personen, openen/sluiten, voorraadbeheer',
  expAdd: (n: number, max: number) => `+ Een ervaring toevoegen (${n}/${max})`,
  expRemove: 'Deze ervaring verwijderen',
  expMax: (max: number) => `Maximaal ${max} ervaringen — vermeld de meest relevante.`,
  noSlot: 'Er is momenteel geen tijdslot beschikbaar. We nemen contact met u op om een afspraak vast te leggen.',
  sectionOf: (n: number, total: number) => `Deel ${n} van ${total}`,
  draftKept: '💾 Uw antwoorden worden op dit toestel bewaard: u kunt de pagina sluiten en later terugkomen.',
  draftRestored: 'Uw eerdere antwoorden zijn teruggezet.',
  dispoFirst: 'Klik op een dag in de kalender.',
  dispoMore: (n: number) => `＋ Klik op nog een dag in de kalender (nog ${n})`,
  dispoFull: (max: number) => `Maximaal ${max} dagen — verwijder er een om een andere te kiezen.`,
  dispoMoment: 'Kies minstens één moment voor deze dag.',
  dispoRemove: '✕ verwijderen',
  dispoFoot: (max: number) => `Tot ${max} dagen · zondagen en voorbije dagen niet beschikbaar`,
  photoPick: '📷 Een foto nemen of kiezen',
  photoChange: '📷 Foto wijzigen',
  photoRemove: '✕ verwijderen',
  photoAttached: '✓ Foto toegevoegd',
  photoBusy: 'Foto wordt voorbereid…',
  photoError: 'Deze afbeelding kon niet worden gelezen — probeer een JPEG- of PNG-foto.',
  months: ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'],
  language: 'Taal',
}

const en: Strings = {
  hello: 'Hello',
  introDefault: 'A few questions to prepare our conversation. Your answers help us suggest the location and support that suit you.',
  send: 'Send my answers',
  sending: 'Sending…',
  required: '⚠ This question is required.',
  privacy: "Your answers are only visible to the L'Atelier By team.",
  personal: 'This link is personal — please do not forward it.',
  thanks: 'Thank you',
  thanksBody: 'We have received your answers. We will get back to you very soon about the next steps.',
  loading: 'Loading…',
  linkTitle: 'Link unavailable',
  linkDead: 'This link is no longer valid.',
  offline: 'Connection failed. Please try again in a moment.',
  unexpected: (code: number) => `The server did not respond as expected (error ${code}).`,
  sendFailed: (code: number) => `Sending failed (error ${code}). Please try again.`,
  yes: 'Yes',
  no: 'No',
  from: 'From',
  to: 'to',
  month: 'Month',
  year: 'Year',
  day: 'Day',
  hour: 'Time',
  weekdays: ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'],
  pickDay: 'Choose a day first',
  prevMonth: 'Previous month',
  nextMonth: 'Next month',
  asap: 'As soon as possible',
  quarter: (n: number, y: number) => `Q${n} ${y}`,
  currentJob: 'Current position',
  expIntro: ['Your ', '3 most recent work experiences', ', from the most recent to the oldest.'],
  expRole: 'Position held — e.g. Store manager',
  expResp: 'Responsibilities — e.g. team of 6, opening/closing, stock management',
  expAdd: (n: number, max: number) => `+ Add an experience (${n}/${max})`,
  expRemove: 'Remove this experience',
  expMax: (max: number) => `Maximum ${max} experiences — list the most relevant ones.`,
  noSlot: 'No time slot is available at the moment. We will contact you to arrange an appointment.',
  sectionOf: (n: number, total: number) => `Section ${n} of ${total}`,
  draftKept: '💾 Your answers are kept on this device: you can close the page and come back later.',
  draftRestored: 'Your previous answers have been restored.',
  dispoFirst: 'Click a day in the calendar.',
  dispoMore: (n: number) => `＋ Click another day in the calendar (${n} left)`,
  dispoFull: (max: number) => `${max} days at most — remove one to choose another.`,
  dispoMoment: 'Choose at least one time for this day.',
  dispoRemove: '✕ remove',
  dispoFoot: (max: number) => `Up to ${max} days · Sundays and past days unavailable`,
  photoPick: '📷 Take or choose a photo',
  photoChange: '📷 Change photo',
  photoRemove: '✕ remove',
  photoAttached: '✓ Photo attached',
  photoBusy: 'Preparing the photo…',
  photoError: 'This image could not be read — try a JPEG or PNG photo.',
  months: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
  language: 'Language',
}

const DICT: Record<Lang, Strings> = { fr, nl, en }

/** Les textes de la langue demandée. */
export const t = (lang: Lang): Strings => DICT[lang] ?? fr

/** Normalise une valeur venue d'ailleurs (serveur, stockage) : français par défaut. */
export const asLang = (v: unknown): Lang => (v === 'nl' || v === 'en' ? v : 'fr')

/** Locale des dates et des nombres : la Belgique pour fr/nl, le Royaume-Uni pour l'anglais. */
export const locale = (lang: Lang): string => ({ fr: 'fr-BE', nl: 'nl-BE', en: 'en-GB' })[lang]

/**
 * Langue du navigateur, ramenée à ce que nous savons parler.
 *
 * `navigator.languages` d'abord : il porte l'ordre de préférence réel, alors
 * que `navigator.language` n'en donne que la première. Le néerlandais couvre
 * aussi le flamand (« nl-BE ») ; tout le reste retombe sur le français.
 */
export function detectLang(): Lang {
  try {
    const list = (navigator.languages && navigator.languages.length ? navigator.languages : [navigator.language]) || []
    for (const raw of list) {
      const code = String(raw || '').toLowerCase()
      if (code.startsWith('nl')) return 'nl'
      if (code.startsWith('fr')) return 'fr'
      if (code.startsWith('en')) return 'en'
    }
  } catch { /* navigateur muet : français */ }
  return 'fr'
}

/* ---- Langue courante, partagée par toute l'application ---------------------
 * Une petite mémoire de module plutôt qu'un contexte React : le sélecteur vit
 * dans le bandeau, les textes partout, et les vues qui chargent leurs propres
 * données (parcours, questionnaires) doivent se relire quand elle change.
 *
 * Mémorisée sur l'appareil (localStorage) pour l'écran de connexion et le
 * questionnaire public. Même clé que la page franchise : un choix fait là-bas
 * suit le candidat jusqu'ici. Le stockage peut être refusé (navigation
 * privée) : tout est entouré de try/catch, la page vit sans. */
const STORE_KEY = 'atelierby.lang'

export function rememberedLang(): Lang | null {
  try {
    const v = window.localStorage.getItem(STORE_KEY)
    return v === 'fr' || v === 'nl' || v === 'en' ? v : null
  } catch { return null }
}

let current: Lang = rememberedLang() ?? detectLang()
try { document.documentElement.lang = current } catch { /* hors navigateur */ }
const listeners = new Set<() => void>()

export const getLang = (): Lang => current

/** Change la langue affichée ; `remember` la garde pour les prochaines visites. */
export function setLang(lang: Lang, remember = true) {
  const l = asLang(lang)
  if (remember) { try { window.localStorage.setItem(STORE_KEY, l) } catch { /* stockage refusé */ } }
  try { document.documentElement.lang = l } catch { /* hors navigateur */ }
  if (l === current) return
  current = l
  listeners.forEach((fn) => fn())
}

const subscribe = (fn: () => void) => { listeners.add(fn); return () => { listeners.delete(fn) } }

/* Choix fait d'un clic AVANT connexion (écran de connexion) : il sera
 * enregistré sur la fiche dès que le candidat sera connecté — sinon la langue
 * de sa fiche reprendrait la main et son clic n'aurait servi à rien. */
let preLoginChoice: Lang | null = null
export function markPreLoginChoice(lang: Lang) { preLoginChoice = asLang(lang) }
export function takePreLoginChoice(): Lang | null { const l = preLoginChoice; preLoginChoice = null; return l }

/** La langue courante — le composant se redessine quand elle change. */
export function useLang(): Lang {
  return useSyncExternalStore(subscribe, getLang, getLang)
}

/** Les textes de la langue courante. */
export function useT(): Strings {
  return t(useLang())
}
