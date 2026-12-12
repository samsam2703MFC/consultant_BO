/* Le rail du cockpit « Suivi franchisé » (maquette) : posé dans <nav class="rail" data-on="…"> */
(function(){
  const on = document.querySelector('nav.rail').dataset.on;
  const e = (k, t, n, cls) => `<a class="${k === on ? 'on' : ''} ${cls || ''}">${t}${n ? `<span class="bd">${n}</span>` : ''}</a>`;
  document.querySelector('nav.rail').innerHTML = `
    <div class="logo">L’Atelier By</div>
    <div style="font-size:10px;letter-spacing:.14em;text-transform:uppercase;color:var(--accent);margin:2px 6px 2px">Suivi franchisé</div>
    <div class="mut petit" style="margin:0 6px 16px">De la signature à l’ouverture</div>
    <div class="g">Ouvertures</div>
    ${e('dossiers', 'Dossiers en ouverture', '5')}${e('taches', 'Countdown et tâches', '7')}${e('agenda', 'Agenda des ouvertures')}
    <div class="g">Formation</div>
    ${e('formation', 'Candidats en formation', '4')}${e('formateurs', 'Formateurs')}${e('examens', 'Examens théoriques', '1')}${e('renouv', 'Renouvellements', '2')}
    <div class="g">Après l’ouverture</div>
    ${e('equipes', 'Équipes des magasins')}
    <div class="sep"></div>
    ${e('reglages', 'Réglages')}
    ${e('', 'CRM — recrutement ↗', '', 'ext')}${e('', 'Portail Formation ↗', '', 'ext')}
    <div class="bas"><span style="display:inline-flex;width:26px;height:26px;border-radius:50%;background:var(--accent);color:#fff;align-items:center;justify-content:center;font-size:11px;margin-right:8px">PB</span>Pierre B. · consultant</div>`;
})();
