/* La page d'accueil des portails. Elle lit GET acces/portails — son API juste à côté d'elle, en chemin
   relatif (l'alias Apache la sert à la racine) — et n'affiche QUE ce que le serveur rend : aucune liste
   de portails n'est écrite dans la page. Sans session : la page ne sait pas qui la lit, et chaque portail
   garde sa propre porte. Les textes venus du serveur passent par textContent, jamais par innerHTML. */
(function () {
  'use strict'

  var grille = document.getElementById('portes')
  var etat = document.getElementById('etat')

  function dire(texte) {
    etat.textContent = texte
    etat.hidden = false
  }

  function porte(p) {
    var a = document.createElement('a')
    a.className = 'ac__porte'
    a.href = p.url

    var haut = document.createElement('div')
    haut.className = 'ac__haut'
    var nom = document.createElement('span')
    nom.className = 'ac__porte-nom'
    nom.textContent = p.nom || p.cle
    var fleche = document.createElement('span')
    fleche.className = 'ac__fleche'
    fleche.textContent = '→'
    fleche.setAttribute('aria-hidden', 'true')
    haut.appendChild(nom)
    haut.appendChild(fleche)

    var role = document.createElement('p')
    role.className = 'ac__role'
    role.textContent = p.role || ''

    a.appendChild(haut)
    a.appendChild(role)
    return a
  }

  fetch('api/cockpit/acces/portails', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
    .then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status) } return r.json() })
    .then(function (d) {
      var liste = (d && d.portails) || []
      if (!liste.length) { dire('Aucun portail n’est configuré sur ce serveur.'); return }
      liste.forEach(function (p) { if (p && p.url) { grille.appendChild(porte(p)) } })
      grille.hidden = false
      etat.hidden = true
    })
    .catch(function () { dire('Les portails n’ont pas pu être lus. Réessayez dans un instant.') })
})()
