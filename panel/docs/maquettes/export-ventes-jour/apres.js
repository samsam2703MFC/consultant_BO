/* L'« après » de la maquette (16/12/2026) : posé sur la vraie page Paramètres › Mails et automatisations, avec les classes
 * de la page (rien de neuf dans le design). Les chiffres de l'e-mail sont ceux du fichier d'exemple (resume.json, FICTIF). */
(function () {
  const R = window.EXP, au = document.querySelector('.au');
  const eur = v => new Intl.NumberFormat('fr-BE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(v).replace(/[  ]/g, ' ') + ' €';
  const pct = v => (v >= 0 ? '+' : '−') + Math.abs(v * 100).toFixed(1).replace('.', ',') + ' %';

  au.querySelector('.au-intro').textContent = 'Ce que le magasin envoie tout seul à ses clients, à son équipe et à vous-même : depuis sa boîte mail et par SMS, à l’heure dite.';

  // 1. La ligne dans la liste, en tête (ce que le magasin s'envoie à lui-même).
  const tb = au.querySelector('.au-liste tbody');
  tb.querySelector('tr.sel') && tb.querySelector('tr.sel').classList.remove('sel');
  tb.insertAdjacentHTML('afterbegin', `<tr class="sel"><td><b>Export des ventes du jour</b><small>tickets, articles, vendeuses, heures, produits, clients, mouvements de caisse</small></td>
    <td>vous (2 adresses)</td><td>chaque matin · 06:00<small>la journée de la veille</small></td><td class="ex-txt">e-mail<br>Excel</td>
    <td><label class="bx-bascule"><input type="checkbox" checked><i></i></label><span class="au-etat">allumé</span></td></tr>`);

  // 2. La section, entre « L'équipe » et « Rappel la veille du retrait ».
  const rappel = [...au.querySelectorAll('.db-sec')].find(x => /Rappel/.test(x.textContent));
  rappel.insertAdjacentHTML('beforebegin', `<div class="db-sec">Export des ventes du jour</div>
  <div class="au-g2 ex"><div class="au-col">
    <div class="db-card"><div class="ct"><span class="db-lab">Quand</span></div><div class="au-f">
      <div class="au-row"><span>Chaque matin, à</span><select class="bx-in"><option>05:00</option><option selected>06:00</option><option>07:00</option><option>08:00</option></select><span>la journée de la veille</span></div>
      <p class="bx-mu">La veille est close : tous ses tickets et ses corrections sont passés. Un jour sans vente (magasin fermé) : rien ne part.</p></div></div>
    <div class="db-card"><div class="ct"><span class="db-lab">À qui</span><span class="db-mini">depuis gosselies@atelierby.be</span></div>
      <table class="au-t"><tbody>
        <tr><td><b>Moi</b></td><td>franchise.gosselies@exemple.be</td><td style="text-align:right"><button type="button" class="bx-lien">Retirer</button></td></tr>
        <tr><td><b>Mon associé</b></td><td>associe@exemple.be</td><td style="text-align:right"><button type="button" class="bx-lien">Retirer</button></td></tr></tbody></table>
      <div class="au-eq-f"><input class="bx-in" placeholder="Qui (Moi, Mon associé…)"><input class="bx-in" placeholder="adresse e-mail"><button type="button" class="db-btn prim" disabled>Ajouter</button></div></div>
    <div class="db-card"><div class="ct"><span class="db-lab">Le fichier</span><span class="db-mini">${R.taille_ko} Ko pour ${R.tickets} tickets</span></div><div class="au-f">
      <div class="au-seg"><button type="button" class="on">Excel</button><button type="button">Excel + CSV des lignes</button></div>
      <p class="ex-ong">Résumé · Tickets · Lignes · Par vendeuse · Par heure · Par produit · Par client · Mouvements de caisse</p>
      <p class="bx-mu">Un onglet par vue, les montants en euros, prêts à trier et à additionner. Le CSV des lignes, en plus, sert à importer dans un autre logiciel. Les clients : nom et numéro seulement, ni e-mail ni téléphone. Les retraits d’espèces n’y sont pas (TF Buddy ne les rend pas).</p></div></div>
    <div class="au-actions"><span class="ex-dl"><input class="bx-in ex-date" value="15/12/2026" aria-label="Le jour"><button type="button" class="db-btn">Télécharger ce jour</button></span>
      <button type="button" class="db-btn">Envoyer un essai</button><button type="button" class="db-btn prim" disabled>Enregistrer</button></div>
  </div><div class="au-col">
    <div class="db-card"><div class="ct"><span class="db-lab">Aperçu</span><span class="db-mini">l’e-mail de ce matin</span></div>
      <div class="au-mail"><div class="h">Objet <b>Vos ventes du mardi 15 décembre · L’Atelier By Gosselies</b></div><div class="c">
        Bonjour,<br><br>Voici les ventes d’hier, mardi 15 décembre.
        <table class="ex-ch"><tbody>
          <tr><td>Chiffre d’affaires</td><td>${eur(R.ca)} TTC</td><td class="${R.evolution >= 0 ? 'au-ok' : 'au-ko'}">${pct(R.evolution)} face au mardi 8</td></tr>
          <tr><td>Tickets</td><td>${R.tickets}</td><td></td></tr>
          <tr><td>Panier moyen</td><td>${eur(R.panier)}</td><td></td></tr>
          <tr><td>Heure la plus forte</td><td>${R.heureForte}:00 – ${+R.heureForte + 1}:00</td><td></td></tr></tbody></table>
        Le détail est dans le fichier joint : chaque ticket, chaque article, par vendeuse, par heure, par produit et par client, et les mouvements de caisse.<br>
        <span class="ex-z">Rapproché du rapport de caisse du jour.</span><br><br>L’Atelier By Gosselies</div>
        <div class="ex-pj">Pièce jointe · <b>${R.fichier}</b> · ${R.taille_ko} Ko</div></div></div>
    <div class="db-card"><div class="ct"><span class="db-lab">Ce qui est parti</span><span class="db-mini">les 30 derniers envois</span></div>
      <table class="au-t"><tbody>
        <tr><td>16/12 06:00</td><td>ventes du mardi 15/12</td><td>2 adresses</td><td><span class="au-ok">parti</span></td></tr>
        <tr><td>15/12 06:00</td><td>ventes du lundi 14/12</td><td>2 adresses</td><td><span class="au-ok">parti</span></td></tr>
        <tr><td>14/12 06:00</td><td>ventes du dimanche 13/12</td><td>2 adresses</td><td><span class="au-ok">parti</span></td></tr></tbody></table></div>
  </div></div>`);
})();
