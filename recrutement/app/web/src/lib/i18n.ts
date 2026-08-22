/**
 * Langue du questionnaire public — français et néerlandais.
 *
 * Détectée sur le réglage du navigateur du candidat. L'adresse IP donnerait le
 * pays, pas la langue : en Belgique elle ne distingue pas un francophone d'un
 * néerlandophone, et se tromperait donc une fois sur deux à Bruxelles. Le
 * candidat garde la main : le sélecteur du bandeau force la langue.
 *
 * RÈGLE ABSOLUE — traduire n'affecte QUE ce que le candidat lit. Les valeurs
 * envoyées au serveur restent en français :
 *   · « Oui » / « Non » portent la pondération (les points sont indexés dessus) ;
 *   · les trimestres et les périodes sont relus par la fiche CRM.
 * Une réponse traduite casserait le score ou rendrait la fiche illisible.
 */
export type Lang = 'fr' | 'nl'

const DICT = {
  fr: {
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
    answer: 'Votre réponse…',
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
    months: ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'],
  },
  nl: {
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
    answer: 'Uw antwoord…',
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
    months: ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'],
  },
}

export type Strings = typeof DICT['fr']

/** Les textes de la langue demandée. */
export const t = (lang: Lang): Strings => DICT[lang]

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
    }
  } catch { /* navigateur muet : français */ }
  return 'fr'
}
