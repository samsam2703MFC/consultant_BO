/* « Invendus et poubelle » : un coût de recette plus haut que le prix de vente n'est pas compté (09/12/2026).
 * Sam, devant la fenêtre du mois de Corbais : « les poubelles sont calculées sur le coût et pas la valeur de vente » —
 * 23 boulettes sauce tomate y coûtent 35 349 € (recette n° 162 de TF Buddy : 200 pièces de sauce au lieu de 200 g).
 *
 * AVANT : le vrai code du dashboard (invModaleRendre), la fausse API des vidéos pour la page du Mois, et pour la
 * fenêtre les chiffres de Corbais, novembre 2026 (donnees.json : lus le 09/12/2026 dans /shops/2/products/waste ; les
 * lignes visibles sur la capture de Sam sont à ses chiffres, les autres recalculées comme invCoutNet).
 * APRÈS : la même fenêtre, modifiée dans le DOM par ce script (le code du dashboard n'est pas touché).
 *
 *   php shared/bin/assembler_public.php /tmp/site && php -S 127.0.0.1:8099 -t /tmp/site &
 *   node panel/docs/maquettes/invendus-cout-a-verifier/capturer.cjs        (depuis la racine du dépôt)
 * Images : avant.png, apres.png, planche.png. */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const path = require('path'), fs = require('fs');
const { DEMO, nouveauContexte } = require('../../../tools/videos/mock');
const OUT = __dirname, BASE = process.env.BANC || 'http://127.0.0.1:8099';
const D = JSON.parse(fs.readFileSync(path.join(OUT, 'donnees.json'), 'utf8'));
const P = D.produits;
const r2 = x => Math.round(x * 100) / 100;

/* La règle proposée : le coût d'une pièce jetée ne peut pas dépasser son prix de vente hors TVA. */
const aVerifier = p => p.caPerdu > 0 && p.cout > p.caPerdu;
const suspects = P.filter(aVerifier), ecarte = suspects.reduce((a, p) => a + p.cout, 0);

function detail() {
  const M = {};
  P.forEach(p => { const o = M[p.motif] || (M[p.motif] = { motif: p.motif, lib: p.motifLib, pieces: 0, cout: 0 }); o.pieces += p.pieces; o.cout += p.cout; });
  return { shop: +DEMO.shop, du: D.du, au: D.au, lu: true, declare: true, pieces: P.reduce((a, p) => a + p.pieces, 0), cout: D.coutEcran,
    caPerdu: r2(P.reduce((a, p) => a + p.caPerdu, 0)), references: P.length, produits: P, parMotif: Object.values(M).sort((a, b) => b.cout - a.cout),
    saisies: [], saisiesPieces: 0, parOperateur: [], parHeure: [], remarques: [], motifsQualite: ['quality', 'damage'],
    journal: { dispo: true, derniere: '2026-07-09 18:02:11', couvre: false, motif: 'Le journal des mouvements de la base partagée s’arrête au 09/07/2026 pour ce magasin : l’heure et l’opérateur de chaque saisie ne sont pas connus sur cette période, le panel ne rend qu’un total par produit.' },
    source: 'total par produit : /shops/{id}/products/waste du panel · saisies : journal product_movement de la base partagée (heure, opérateur, quantité, motif) · opérateurs : /shops/{id}/employees, nom court seulement' };
}

async function fenetre(b) {
  const { ctx } = await nouveauContexte(b, { viewport: { width: 1440, height: 1000 }, dsf: 2 });
  await ctx.route('**/api/cockpit/exploitation/invendus/detail*', r => r.fulfill({ json: detail() }));
  const p = await ctx.newPage();
  await p.goto(BASE + '/dashboard/?shop=' + DEMO.shop + '&vue=mois', { waitUntil: 'domcontentloaded' });
  await p.waitForTimeout(3500);
  await p.addStyleTag({ content: '.tu-annonce { display: none !important; }' });
  await p.locator('#dash [data-invmodale]').first().click();
  await p.waitForSelector('#db-invm .im-tab', { timeout: 20000 });
  // Le magasin de la capture de Sam (la fausse API des vidéos a le sien, fictif).
  await p.evaluate(nom => { const s = document.querySelector('#db-invm .fi-hd .s'); s.textContent = nom + ' · ' + s.textContent.split(' · ').slice(1).join(' · '); }, D.magasin);
  return p;
}

/* L'après, posé dans le DOM : les lignes à vérifier en tête, leur coût pas compté, le total corrigé. */
async function proposer(p) {
  await p.evaluate(({ noms, ecarte, total }) => {
    const fE = x => Math.round(x).toLocaleString('fr-BE').replace(/ | |\./g, ' ') + ' €';
    const fE2 = x => x.toLocaleString('fr-BE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).replace(/ | |\./g, ' ') + ' €';
    const box = document.querySelector('#db-invm'), tb = box.querySelector('.im-tab tbody');
    const chip = [...box.querySelectorAll('.fi-chip')].find(c => /coût de production/.test(c.textContent));
    chip.innerHTML = 'coût de production <b>' + fE(total - ecarte) + '</b>';
    const lignes = [...tb.querySelectorAll('tr')], sus = [];
    lignes.forEach(tr => {
      const nom = tr.querySelector('td.nom').childNodes[0].textContent.trim(), i = noms.findIndex(n => n.nom === nom);
      if (i < 0) { return; }
      const n = noms[i], c = tr.querySelectorAll('td')[3];
      c.innerHTML = '<span style="color:var(--accent)">à vérifier</span><small style="display:block">' + fE2(n.cout / n.pieces) + ' la pièce, vendue ' + fE2(n.caPerdu / n.pieces) + '</small>';
      sus.push(tr);
    });
    const tete = t => { const tr = document.createElement('tr'); tr.className = 'im-jour'; tr.innerHTML = '<td colspan="5">' + t + '</td>'; return tr; };
    tb.prepend(tete('Compté — du plus coûteux au moins coûteux'));
    sus.reverse().forEach(tr => tb.prepend(tr));
    tb.prepend(tete('Coût de recette à vérifier — pas compté'));
    const note = document.createElement('div');
    note.className = 'db-mini';
    note.style.cssText = 'padding:2px 0 10px;color:var(--accent)';
    note.textContent = sus.length + ' recettes coûtent plus que leur prix de vente dans TF Buddy : leur coût (' + fE(ecarte) + ') n’est pas retranché du résultat.';
    const lab = box.querySelector('.fi-bd .db-lab'); lab.parentNode.insertBefore(note, lab);
  }, { noms: suspects, ecarte, total: D.coutEcran });
}

(async () => {
  const b = await pw.chromium.launch({ args: ['--no-proxy-server'] });
  const cadre = async p => { const m = await p.locator('#db-invm .fi-modale').boundingBox(); return { x: m.x - 12, y: m.y - 12, width: m.width + 24, height: Math.min(m.height, 640) + 12 }; };
  let p = await fenetre(b);
  await p.screenshot({ path: path.join(OUT, 'avant.png'), clip: await cadre(p) });
  await p.context().close();
  p = await fenetre(b);
  await proposer(p);
  await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, 'apres.png'), clip: await cadre(p) });
  await p.context().close();

  // La planche : avant et après côte à côte.
  const img = f => 'data:image/png;base64,' + fs.readFileSync(path.join(OUT, f)).toString('base64');
  const pl = await (await b.newContext({ viewport: { width: 1640, height: 800 }, deviceScaleFactor: 2 })).newPage();
  await pl.setContent(`<body style="margin:0;padding:28px 32px;background:#f4f1ec;font:300 14px/1.4 Helvetica,Arial,sans-serif;color:#2b2622">
    <div style="font-size:20px;margin-bottom:4px">Invendus et poubelle — un coût de recette plus haut que le prix de vente n’est pas compté</div>
    <div style="color:#7a726a;margin-bottom:18px">Corbais, novembre 2026 · chiffres lus dans TF Buddy le 09/12/2026 · ${suspects.length} recettes à vérifier</div>
    <div style="display:flex;gap:28px;align-items:flex-start">
      <div><div style="font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:#7a726a;margin-bottom:8px">Avant — aujourd’hui</div><img src="${img('avant.png')}" style="width:774px;display:block;border:1px solid #ddd6cc;border-radius:8px"></div>
      <div><div style="font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:#7a726a;margin-bottom:8px">Après — proposé</div><img src="${img('apres.png')}" style="width:774px;display:block;border:1px solid #ddd6cc;border-radius:8px"></div>
    </div></body>`);
  await pl.waitForTimeout(400);
  await pl.screenshot({ path: path.join(OUT, 'planche.png'), fullPage: true });
  await b.close();
  console.log('à vérifier :', suspects.map(s => s.nom + ' ' + s.cout).join(' ; '), '· écarté', r2(ecarte), '· reste', r2(D.coutEcran - ecarte));
})().catch(e => { console.error(e); process.exit(1); });
