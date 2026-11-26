/** Textes FIXES de l'app d'ouverture (relus — jamais d'IA), FR · NL · EN. */
export type Lang = 'fr' | 'nl' | 'en'

const T = {
  appNom: { fr: 'Mon ouverture', nl: 'Mijn opening', en: 'My opening' },
  pinTitre: { fr: 'Votre code PIN', nl: 'Uw pincode', en: 'Your PIN code' },
  pinOuvrir: { fr: 'Ouvrir', nl: 'Openen', en: 'Open' },
  pinAide: { fr: 'Le code à 6 chiffres reçu de L\'Atelier By.', nl: 'De 6-cijferige code van L\'Atelier By.', en: 'The 6-digit code from L\'Atelier By.' },
  pinFaux: { fr: 'Code PIN inconnu.', nl: 'Onbekende pincode.', en: 'Unknown PIN code.' },
  reseau: { fr: 'Pas de connexion. Réessayez.', nl: 'Geen verbinding. Probeer opnieuw.', en: 'No connection. Try again.' },
  ouvertureDans: { fr: 'Ouverture dans', nl: 'Opening over', en: 'Opening in' },
  ouvertureFaite: { fr: 'Ouvert depuis', nl: 'Open sinds', en: 'Open since' },
  ouvertureAujourdhui: { fr: 'Ouverture aujourd\'hui', nl: 'Opening vandaag', en: 'Opening today' },
  sansDate: { fr: 'Date d\'ouverture à fixer', nl: 'Openingsdatum nog vast te leggen', en: 'Opening date to be set' },
  jours: { fr: 'jours', nl: 'dagen', en: 'days' },
  heures: { fr: 'heures', nl: 'uren', en: 'hours' },
  minutes: { fr: 'minutes', nl: 'minuten', en: 'minutes' },
  secondes: { fr: 'secondes', nl: 'seconden', en: 'seconds' },
  pointsFaits: { fr: 'Points faits', nl: 'Punten klaar', en: 'Tasks done' },
  enRetard: { fr: 'en retard', nl: 'te laat', en: 'late' },
  aDater: { fr: 'à dater', nl: 'zonder datum', en: 'undated' },
  frise: { fr: 'Frise', nl: 'Tijdlijn', en: 'Timeline' },
  agenda: { fr: 'Agenda', nl: 'Agenda', en: 'Calendar' },
  documents: { fr: 'Documents', nl: 'Documenten', en: 'Documents' },
  contact: { fr: 'Contact', nl: 'Contact', en: 'Contact' },
  retroAgenda: { fr: 'Rétro-agenda', nl: 'Retro-agenda', en: 'Countdown' },
  competences: { fr: 'Compétences', nl: 'Competenties', en: 'Skills' },
  formations: { fr: 'Formations', nl: 'Opleidingen', en: 'Training' },
  examenTheorique: { fr: 'Examen théorique', nl: 'Theoretisch examen', en: 'Theory exam' },
  parametres: { fr: 'Paramètres', nl: 'Instellingen', en: 'Settings' },
  formationVide: { fr: 'Votre parcours de formation n\'est pas encore ouvert.', nl: 'Uw opleidingstraject is nog niet geopend.', en: 'Your training path is not open yet.' },
  mois: { fr: 'Mois', nl: 'Maand', en: 'Month' },
  semaine: { fr: 'Semaine', nl: 'Week', en: 'Week' },
  ligne: { fr: 'Ligne', nl: 'Lijn', en: 'Track' },
  aujourdhui: { fr: 'Aujourd\'hui', nl: 'Vandaag', en: 'Today' },
  faitsCaches: { fr: '{n} points faits', nl: '{n} punten klaar', en: '{n} tasks done' },
  retour: { fr: 'Retour', nl: 'Terug', en: 'Back' },
  date: { fr: 'Date', nl: 'Datum', en: 'Date' },
  dates: { fr: 'Dates', nl: 'Data', en: 'Dates' },
  responsable: { fr: 'Responsable', nl: 'Verantwoordelijke', en: 'Owner' },
  statut: { fr: 'Statut', nl: 'Status', en: 'Status' },
  note: { fr: 'Note', nl: 'Notitie', en: 'Note' },
  description: { fr: 'Ce qu\'il faut faire', nl: 'Wat te doen', en: 'What to do' },
  sousTaches: { fr: 'Étapes', nl: 'Stappen', en: 'Steps' },
  liens: { fr: 'Liens', nl: 'Links', en: 'Links' },
  annexes: { fr: 'Documents', nl: 'Documenten', en: 'Documents' },
  marquerFait: { fr: 'Marquer comme fait', nl: 'Markeren als klaar', en: 'Mark as done' },
  fait: { fr: 'Fait', nl: 'Klaar', en: 'Done' },
  faitLe: { fr: 'Fait le {d} par {qui}', nl: 'Klaar op {d} door {qui}', en: 'Done on {d} by {qui}' },
  annuler: { fr: 'Annuler', nl: 'Ongedaan maken', en: 'Undo' },
  aFaire: { fr: 'À faire', nl: 'Te doen', en: 'To do' },
  enCours: { fr: 'En cours', nl: 'Bezig', en: 'In progress' },
  retard: { fr: 'En retard', nl: 'Te laat', en: 'Late' },
  aDaterL: { fr: 'À dater', nl: 'Zonder datum', en: 'Undated' },
  rienCeJour: { fr: 'Rien ce jour-là.', nl: 'Niets op deze dag.', en: 'Nothing that day.' },
  rienCeMois: { fr: 'Rien ce mois-ci.', nl: 'Niets deze maand.', en: 'Nothing this month.' },
  aucunDoc: { fr: 'Aucun document pour l\'instant.', nl: 'Nog geen documenten.', en: 'No documents yet.' },
  votreContact: { fr: 'Votre contact', nl: 'Uw contactpersoon', en: 'Your contact' },
  ecrire: { fr: 'Écrire un e-mail', nl: 'Een e-mail sturen', en: 'Send an e-mail' },
  appeler: { fr: 'Appeler', nl: 'Bellen', en: 'Call' },
  rappels: { fr: 'Rappels sur ce téléphone', nl: 'Herinneringen op deze telefoon', en: 'Reminders on this phone' },
  rappelsOn: { fr: 'Activés — J-7, J-1 et le matin des rendez-vous', nl: 'Aan — D-7, D-1 en de ochtend van afspraken', en: 'On — D-7, D-1 and the morning of appointments' },
  rappelsActiver: { fr: 'Activer', nl: 'Inschakelen', en: 'Turn on' },
  rappelsIos: { fr: 'Ajoutez d\'abord l\'app à l\'écran d\'accueil (Partager → Sur l\'écran d\'accueil).', nl: 'Voeg de app eerst toe aan het beginscherm (Delen → Zet op beginscherm).', en: 'First add the app to your home screen (Share → Add to Home Screen).' },
  rappelsRefus: { fr: 'Notifications refusées dans les réglages du téléphone.', nl: 'Meldingen geweigerd in de instellingen van de telefoon.', en: 'Notifications blocked in the phone settings.' },
  rappelsIndispo: { fr: 'Non disponibles sur ce navigateur.', nl: 'Niet beschikbaar in deze browser.', en: 'Not available in this browser.' },
  langue: { fr: 'Langue', nl: 'Taal', en: 'Language' },
  deconnexion: { fr: 'Se déconnecter', nl: 'Afmelden', en: 'Sign out' },
  ouverture: { fr: 'Ouverture', nl: 'Opening', en: 'Opening' },
  chargement: { fr: 'Chargement…', nl: 'Laden…', en: 'Loading…' },
  nonEnregistre: { fr: 'Non enregistré — réessayez.', nl: 'Niet opgeslagen — probeer opnieuw.', en: 'Not saved — try again.' },
  enregistre: { fr: 'Enregistré', nl: 'Opgeslagen', en: 'Saved' },
} as const

export type Cle = keyof typeof T
export const t = (k: Cle, lang: Lang, vars: Record<string, string | number> = {}) => {
  let s: string = T[k][lang] ?? T[k].fr
  for (const [a, b] of Object.entries(vars)) s = s.replace('{' + a + '}', String(b))
  return s
}

export const LIGNES: Record<string, Record<Lang, string>> = {
  A: { fr: 'Aménagement', nl: 'Inrichting', en: 'Fit-out' },
  D: { fr: 'Administration', nl: 'Administratie', en: 'Administration' },
  F: { fr: 'Formations', nl: 'Opleidingen', en: 'Training' },
  C: { fr: 'Communication', nl: 'Communicatie', en: 'Communication' },
}
export const RESP: Record<string, Record<Lang, string>> = {
  franchise: { fr: 'Vous', nl: 'U', en: 'You' },
  atelier: { fr: "L'Atelier By", nl: "L'Atelier By", en: "L'Atelier By" },
  ensemble: { fr: 'Ensemble', nl: 'Samen', en: 'Together' },
}
export const TYPES: Record<string, Record<Lang, string>> = {
  T: { fr: 'Tâche', nl: 'Taak', en: 'Task' },
  R: { fr: 'Rendez-vous', nl: 'Afspraak', en: 'Appointment' },
  J: { fr: 'Jalon', nl: 'Mijlpaal', en: 'Milestone' },
}
export const LOCALE: Record<Lang, string> = { fr: 'fr-BE', nl: 'nl-BE', en: 'en-GB' }
