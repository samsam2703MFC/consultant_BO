/* Vérifications du code réel « Origine des demandes » sur la page de rendu (rien ne part : api-maquette.js).
   Serveur statique à la racine du dépôt : php -S 127.0.0.1:8097 -t .
   puis : node consultant/docs/maquettes/origine-demandes/verifier.cjs */
const { chromium } = require('playwright');
const BASE = 'http://127.0.0.1:8097/consultant/docs/maquettes/origine-demandes/';
(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1600, height: 1000 } });
  const err = []; p.on('pageerror', e => err.push(e.message));
  await p.goto(BASE + 'rendu.html', { waitUntil: 'networkidle' });
  await p.waitForSelector('body[data-pret="1"]');
  const r = await p.evaluate(async () => {
    const { valsHelpdesk } = await import('../../../public/assets/js/helpdesk-vals.js');
    const app = window.MQ_APP, c = {}, out = {};
    valsHelpdesk(app, c);
    out.filtre = c.hd.origines.map(o => o.nom);
    out.colonnes = [...document.querySelectorAll('.hd-t thead th')].map(t => t.textContent);
    // Filtrer sur « Formulaire » : seules les demandes du formulaire restent.
    app.setState({ hdOrig: 'formulaire', hdFiltre: 'toutes' }); valsHelpdesk(app, c);
    out.formulaire = c.hd.lignes.map(l => l.origine + '|' + l.origineSous);
    app.setState({ hdOrig: '' }); valsHelpdesk(app, c);
    // La fiche (demande 5, choisie « Réunion visio ») : choisir Téléphone, puis revenir à la déduite.
    out.fiche = c.hd.fiche.origines.filter(o => o.on).map(o => o.nom);
    out.note = c.hd.fiche.origineNote;
    c.hd.fiche.poserOrigine({ target: { value: 'telephone' } });
    c.hd.fiche.poserOrigine({ target: { value: 'reunion_visio' } });   // inchangée : rien ne part
    c.hd.fiche.poserOrigine({ target: { value: '' } });
    await new Promise(r => setTimeout(r, 50));
    out.ecrits = window.MQ_ECRITS;
    // Une demande sans choix : la déduite est sélectionnée.
    app.setState({ hdSel: 24 }); valsHelpdesk(app, c);
    out.fiche24 = [c.hd.fiche.origines.filter(o => o.on).map(o => o.nom), c.hd.fiche.origineNote];
    out.largeurs = [...new Set([...document.querySelectorAll('.hd-or')].map(e => e.textContent + ' ' + e.scrollWidth + '/' + e.clientWidth))];
    return out;
  });
  const ok = (n, c) => { console.log((c ? '  ok  ' : '  KO  ') + n); if (!c) { process.exitCode = 1; } };
  console.log(JSON.stringify(r, null, 1));
  ok('la colonne Origine suit Réf.', r.colonnes[1] === 'Réf.' && r.colonnes[2] === 'Origine');
  ok('le filtre : toutes, puis les origines présentes avec leur nombre', r.filtre[0] === 'Toutes les origines' && r.filtre.includes('Formulaire (3)') && !r.filtre.some(n => n.startsWith('Téléphone')));
  ok('filtrer « Formulaire » ne garde que le formulaire', r.formulaire.length === 3 && r.formulaire.every(s => s === 'Formulaire|dashboard'));
  ok('la fiche montre le choix et la déduite', r.fiche[0] === 'Réunion visio' && r.note.startsWith('choisie par Sam V. le 19/05 · déduite : TF Buddy'));
  ok('choisir part au cockpit ; inchangé, rien ; « déduite » envoie une origine vide',
    JSON.stringify(r.ecrits.map(e => [e.methode, e.path, e.corps.origine])) === JSON.stringify([['POST', '/helpdesk/demandes/5/origine', 'telephone'], ['POST', '/helpdesk/demandes/5/origine', '']]));
  ok('une demande sans choix : « Déduite : Formulaire » sélectionnée', r.fiche24[0][0] === 'Déduite : Formulaire' && r.fiche24[1].startsWith('déduite : dashboard'));
  ok('aucun libellé ne déborde de son rectangle', r.largeurs.every(s => { const [a, b2] = s.split(' ').pop().split('/'); return +a <= +b2; }));
  ok('sans erreur de page', err.length === 0);
  await b.close();
})();
