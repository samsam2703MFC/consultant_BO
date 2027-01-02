/**
 * Maquette « Nouveaux en doré dans le rail » (02/01/2027, Sam : « je ne vois pas les nouveaux en doré lorsqu'il y a
 * des nouvelles candidatures »). Écrit apres.html : l'état d'aujourd'hui et trois propositions, rendus avec le VRAI
 * CSS du CRM (../../../app/crm/web/src/styles.css et rail.css) et le vrai jeu d'icônes de Rail.tsx.
 *
 *   node generer.js        → apres.html
 *   node captures.js       → avant.png, option-a.png, option-b.png, option-c.png, maquette.png
 */
const fs = require('fs')
const path = require('path')

const SRC = path.resolve(__dirname, '../../../app/crm/web/src')
const REL = '../../../app/crm/web/src'

/* Le jeu ICO de Rail.tsx, lu tel quel : la maquette ne redessine aucune icône. */
const railTsx = fs.readFileSync(path.join(SRC, 'Rail.tsx'), 'utf8')
const bloc = railTsx.slice(railTsx.indexOf('export const ICO'), railTsx.indexOf('\n}', railTsx.indexOf('export const ICO')))
const ICO = {}
for (const m of bloc.matchAll(/^\s{2}(\w+): '([^']+)',?$/gm)) ICO[m[1]] = m[2]

/* Les groupes du rail du Recrutement (railCrm.ts) avec les compteurs de la capture de Sam. */
const GROUPES = [
  ['Candidats', [
    ['parcours', 'Candidats', 'crm', 13],
    ['nouveaux', 'Nouveaux', 'etoile', 7],
    ['questionnaires', 'Questionnaires', 'coche', 0],
    ['rendezvous', 'Rendez-vous', 'cal', 0],
    ['messagerie', 'Messagerie', 'mail', 0],
  ]],
  ['Acquisition', [
    ['leads', 'Leads', 'filtre', 0],
    ['commerciaux', 'Commerciaux', 'agences', 0],
    ['newsletters', 'Newsletters', 'form', 0],
    ['analyse', 'Analyse', 'analyse', 0],
  ]],
  ['Développement', [
    ['scouting', 'Étude de faisabilité', 'recherche', 0],
    ['expansion', 'Assistant expansion', 'etincelle', 0],
    ['agences', 'Agences', 'agences', 0],
    ['emplacements', 'Emplacements', 'adresse', 0],
    ['lieux', 'Localisations', 'carte', 0],
    ['reseau', 'Réseau', 'globe', 0],
  ]],
]

const ico = (nom) => `<svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="${ICO[nom] || ''}"/></svg>`

/** Une entrée du rail, exactement le corps de Rail.tsx (icône, libellé, compteur). */
function entree([id, label, nom, n], actif) {
  const cls = 'sidebar__item' + (id === actif ? ' is-active' : '')
  return `<button type="button" class="${cls}">${ico(nom)}`
    + `<span class="sidebar__item-label">${label}</span>`
    + (n > 0 ? `<span class="sidebar__count">${n}</span>` : '')
    + `</button>`
}

/** Le rail entier (logo, sélecteur de portail, recherche, action, groupes, compte). */
function rail(actif, classe, n) {
  const cpt = (id, d) => (n && n[id] !== undefined ? n[id] : d)
  const groupes = GROUPES.map(([titre, items]) => `
        <div class="sidebar__group">
          <div class="sidebar__group-label">${titre}</div>
          ${items.map(([id, l, i, d]) => entree([id, l, i, cpt(id, d)], actif)).join('\n          ')}
        </div>`).join('')
  return `
  <nav class="sidebar rail ${classe}" data-rail="recrutement" aria-label="Navigation Recrutement">
    <div class="rail__haut">
      <div class="sidebar__head"><img class="sidebar__logo" src="${REL}/../public/img/logo.png" alt="L’Atelier By"></div>
      <div class="portails">
        <button type="button" class="portails__btn">
          <span class="portails__sigle is-active">R</span>
          <span class="portails__txt"><span class="portails__kicker">Portail</span><span class="portails__nom">Recrutement</span></span>
          <svg class="portails__chevron" viewBox="0 0 24 24" aria-hidden><path d="M6 9l6 6 6-6"/></svg>
        </button>
      </div>
      <div class="sidebar__search"><input placeholder="Rechercher partout…" readonly><span class="rail__kbd">Ctrl K</span></div>
      <button type="button" class="sidebar__action rail__action">${ico('plus')}Nouveau candidat</button>
    </div>
    <div class="sidebar__groups rail__groupes">${groupes}
    </div>
    <div class="rail__bas">
      <div class="rail__compte">
        <div class="rail__compte__txt"><span class="rail__compte__nom">Pierre Boseret</span><span class="rail__compte__role">Siège</span></div>
      </div>
      <span class="rail__version">Recrutement · v0102</span>
    </div>
  </nav>`
}

/* Les trois propositions, en CSS seul (c'est ainsi que se corrige un écart du rail commun : styles.css). */
const OPTIONS = [
  ['a', 'Option A · le texte et le chiffre en or',
   'L’entrée garde le fond du rail ; icône, libellé et chiffre passent en or (#B0792A) dès qu’il y a des nouveaux. Écran ouvert : fond or pâle, texte or foncé, à la place du bordeaux.',
   `.opt-a.rail[data-rail="recrutement"] .sidebar__group:first-child .sidebar__item:nth-of-type(2):has(.sidebar__count) { color: #B0792A; }
.opt-a.rail[data-rail="recrutement"] .sidebar__group:first-child .sidebar__item:nth-of-type(2):has(.sidebar__count) .sidebar__count { color: #B0792A; }
.opt-a.rail[data-rail="recrutement"] .sidebar__group:first-child .sidebar__item:nth-of-type(2).is-active:has(.sidebar__count) { background: rgba(176, 121, 42, 0.12); color: #7A5207; }
.opt-a.rail[data-rail="recrutement"] .sidebar__group:first-child .sidebar__item:nth-of-type(2).is-active:has(.sidebar__count) .sidebar__count { color: #7A5207; }`],
  ['b', 'Option B · l’entrée sur fond or pâle',
   'L’entrée entière prend le fond or pâle (#F6E7CE) et l’encre or (#7A5207) tant qu’il y a des nouveaux — elle se voit de loin, même sans la regarder.',
   `.opt-b.rail[data-rail="recrutement"] .sidebar__group:first-child .sidebar__item:nth-of-type(2):has(.sidebar__count) { background: #F6E7CE; color: #7A5207; }
.opt-b.rail[data-rail="recrutement"] .sidebar__group:first-child .sidebar__item:nth-of-type(2):has(.sidebar__count) .sidebar__count { color: #7A5207; }
.opt-b.rail[data-rail="recrutement"] .sidebar__group:first-child .sidebar__item:nth-of-type(2).is-active:has(.sidebar__count) { background: #EFD9B4; color: #7A5207; }`],
  ['c', 'Option C · le chiffre seul en or',
   'Le libellé ne bouge pas ; seul le compteur devient un rectangle or de 6 px (fond #F6E7CE, encre #7A5207). Le plus discret.',
   `.opt-c.rail[data-rail="recrutement"] .sidebar__group:first-child .sidebar__item:nth-of-type(2) .sidebar__count { background: #F6E7CE; color: #7A5207; border-radius: 6px; padding: 1px 6px; }`],
]

const colonne = (titre, note, classe) => `
  <section class="col">
    <h2>${titre}</h2>
    <p class="note">${note}</p>
    <div class="paire">
      <div class="cadre"><span class="etiq">Un autre écran ouvert</span>${rail('parcours', classe)}</div>
      <div class="cadre"><span class="etiq">L’écran « Nouveaux » ouvert</span>${rail('nouveaux', classe)}</div>
    </div>
  </section>`

const html = `<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Rail du Recrutement — « Nouveaux » en doré</title>
<link rel="stylesheet" href="${REL}/styles.css">
<link rel="stylesheet" href="${REL}/rail.css">
<style>
  body { margin: 0; padding: 28px; background: #F1ECE4; font-family: 'Gotham UI', system-ui, sans-serif; color: #1c1a17; }
  h1 { font-size: 20px; font-weight: 400; margin: 0 0 4px; }
  .chapo { font-size: 13px; color: #5c5852; margin: 0 0 24px; max-width: 980px; line-height: 1.5; }
  .grille { display: flex; gap: 22px; align-items: flex-start; }
  .col { background: #fff; border: 1px solid #e6e0d8; border-radius: 12px; padding: 16px; }
  .col h2 { font-size: 14px; font-weight: 400; margin: 0 0 6px; }
  .note { font-size: 12px; color: #5c5852; margin: 0 0 14px; line-height: 1.45; width: 520px; }
  .paire { display: flex; gap: 14px; }
  .cadre { position: relative; }
  .etiq { display: block; font-size: 10px; letter-spacing: .12em; text-transform: uppercase; color: #B8B2A8; padding: 0 0 6px; }
  /* Le rail est collant dans l'application : ici on le fige pour la capture. */
  .sidebar.rail { position: static; height: auto; box-shadow: 0 1px 2px rgba(34,34,34,.05); border-radius: 10px; overflow: hidden; }
  .rail .rail__groupes { overflow: visible; }
${OPTIONS.map((o) => o[3]).join('\n')}
</style>
</head>
<body>
<h1>Rail du Recrutement — « Nouveaux » en doré</h1>
<p class="chapo">Demande de Sam, 02/01/2027 : « je ne vois pas les nouveaux en doré lorsqu’il y a des nouvelles candidatures ».
Le doré a disparu du rail le 17/12/2026, avec le rail commun aux portails (il ne reste qu’au téléphone, dans la barre
d’onglets du bas). Voici l’état d’aujourd’hui et trois façons de le remettre. Le chiffre n’apparaît que s’il y a des
nouveaux : le doré s’allume et s’éteint avec lui.</p>
<div class="grille">
${colonne('Avant · aujourd’hui', 'Rien ne distingue « Nouveaux » des autres entrées : le chiffre 7 est bordeaux comme tous les compteurs, et l’écran ouvert est bordeaux comme tous les écrans ouverts.', 'opt-avant')}
${OPTIONS.map((o) => colonne(o[1], o[2], 'opt-' + o[0])).join('\n')}
</div>
</body>
</html>`

fs.writeFileSync(path.join(__dirname, 'apres.html'), html)
console.log('apres.html écrit (' + html.length + ' octets)')
