/** « mardi 12 août à 9 h 00 » — échéance d'un rappel, lisible. */
export const dueLabel = (iso: string): string => {
  const d = new Date(iso.replace(' ', 'T'))
  if (isNaN(d.getTime())) return iso
  return d.toLocaleDateString('fr-BE', { weekday: 'long', day: '2-digit', month: 'long' })
    + ' à ' + d.toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit' })
}
