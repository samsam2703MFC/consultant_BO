/* L'« après » de la maquette (16/12/2026) : posé sur la vraie page Rapports › Jour, avec les classes de la page (rien de
 * neuf dans le design). Un bouton de plus dans la barre des fichiers, « Export complet (Excel) », juste après le rapport
 * du jour : le même fichier que l'e-mail du matin (8 onglets). Aujourd'hui : le bouton est éteint, la ligne dit pourquoi. */
(function () {
  const X = window.EXJ, barre = document.querySelector('.rpt-fichiers');
  const aide = barre.querySelector('.cai-aide'), pdf = barre.querySelector('.btn--primary');
  const auj = X.jour === new Intl.DateTimeFormat('en-CA', { timeZone: 'Europe/Brussels' }).format(new Date());
  aide.textContent = auj
    ? 'Les rapports de TF Buddy, tels quels. L’export complet de ce jour se télécharge demain : la journée n’est pas finie.'
    : 'Les rapports de TF Buddy, tels quels, et l’export complet du jour (Excel, 8 onglets).';
  pdf.insertAdjacentHTML('afterend', `<button type="button" class="btn btn--ghost btn--sm" title="${X.fichier} : résumé, tickets, lignes, par vendeuse, par heure, par produit, par client, mouvements de caisse"${auj ? ' disabled' : ''}>Export complet (Excel)</button>`);
})();
