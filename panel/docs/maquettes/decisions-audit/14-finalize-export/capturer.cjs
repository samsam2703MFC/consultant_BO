/* Point 14 des décisions de l'audit fonctionnel du 04/12/2026 (part 6, D13) : une réclamation PRODUIT appelle toujours
 * `POST /material-complaints/{id}/finalize-export` (reclamations_magasin.php, rcAnnexer). Rien ne change à l'écran : on
 * montre la suite des requêtes envoyées à TF Buddy, avant / après, en deux blocs de texte (valeurs FICTIVES, celles du
 * banc : réclamation n° 701 sur la livraison 486, Lait entier, vues par l'audit au banc). Aucune écriture réelle.
 * Pas besoin du banc ; lancer depuis la racine du dépôt :
 *   node panel/docs/maquettes/decisions-audit/14-finalize-export/capturer.cjs */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs'), path = require('path'), OUT = __dirname;
const esc = s => String(s).replace(/[&<>]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]));

const CREER = `POST /material-complaints
{ "id_shop": 3, "id_supplier": 11, "id_order": 486,
  "id_material": 213, "supplier_sku": "S11-213", "id_unit": 2,
  "product_quantity": 12, "complaint_reason_code": "broken_packaging",
  "requested_action": "REPLACEMENT", "complaint_type": "PRODUCT",
  "description": "… Photos (1) : https://…/uploads/reclamations/…",
  "contains_attachments": 1 }
→ 201  { "inserted_id": 701 }`;
const PIECES = `POST /material-complaints/701/attachments
multipart : attachments[] = photo-1.jpg
→ 201  { "inserted_id": { "uploaded": [ … 1 … ], "failed": [] } }`;
const FINAL = `POST /material-complaints/701/finalize-export
{}
→ banc : 200
→ spécification de test : 400 COMPLAINT_EXPORT_FINALIZATION_NOT_ALLOWED
  (« requires … matching NON_PRODUCT complaint »)`;
const RELIRE = `GET /shops/3/material-complaints
→ la n° 701 relue : 1 pièce jointe gardée`;

const bloc = (titre, etapes) => `<section style="background:#fff;border:1px solid #d8d2c8;border-radius:10px;padding:18px 22px;width:780px">
  <div style="font:600 19px system-ui;color:#2b2b2b;margin:0 0 12px">${titre}</div>
  ${etapes.map(([n, t, barre]) => `<div style="display:flex;gap:12px;margin:0 0 12px"><div style="font:600 15px system-ui;color:${barre ? '#8c1d2c' : '#6b6b6b'};width:20px">${n}</div>
    <pre style="margin:0;font:13.5px/1.5 ui-monospace,Menlo,monospace;color:${barre ? '#8c1d2c' : '#2b2b2b'};white-space:pre-wrap;${barre ? 'text-decoration:line-through;text-decoration-color:#8c1d2c80' : ''}">${esc(t)}</pre></div>`).join('')}
</section>`;
const AVANT = bloc('Aujourd’hui : une réclamation produit, quatre appels', [['1', CREER], ['2', PIECES], ['3', FINAL, false], ['4', RELIRE]]);
const APRES = bloc('Proposé : comme le panel, sans finalize-export', [['1', CREER], ['2', PIECES], ['3', FINAL, true], ['4', RELIRE]]);
const SOURCES = `<section style="background:#fbf8f4;border:1px solid #e4ddd2;border-radius:10px;padding:16px 22px;font:14.5px/1.55 system-ui;color:#3b3b3b;width:1606px">
  <div style="font:600 16px system-ui;color:#2b2b2b;margin:0 0 6px">Ce que disent TF Buddy et le panel</div>
  <div><b>Panel TF Buddy</b> (<code>repositories/Material/Complaint/MaterialComplaintRepository.php</code>) : <code>insert</code> (produit, l. 55-80) crée la
  réclamation puis envoie les pièces, <b>jamais</b> <code>finalize-export</code> ; <code>insertNonProduct</code> et <code>retryNonProduct</code> (hors produit, l. 83-120) l’appellent après les pièces.</div>
  <div><b>Spécification de test</b> (<code>test.tfbuddy.com/docs/openapi.json</code>, <code>finalize-export</code>) : « Requires token shop and matching NON_PRODUCT complaint.
  Finalization queues export and prevents later attachment changes. » ; 400 <code>COMPLAINT_EXPORT_FINALIZATION_NOT_ALLOWED</code>. La création d’une réclamation produit :
  « Export/notification routing depends on active integration and attachments. » Le Swagger d’atelierby liste la route, sans contrat.</div>
  <div><b>À l’écran</b> : rien ne change, la réponse de <code>finalize-export</code> n’est montrée nulle part pour un produit (seul le hors produit lit <code>finalisee</code>).</div>
</section>`;

(async () => {
  const b = await pw.chromium.launch({ args: ['--lang=fr-BE'] });
  const ctx = await b.newContext({ viewport: { width: 860, height: 700 }, deviceScaleFactor: 1, locale: 'fr-BE' });
  const p = await ctx.newPage();
  const rendre = async (nom, html, w) => {
    await p.setViewportSize({ width: w, height: 600 });
    await p.setContent(`<body style="margin:0;background:#f7f3ee;padding:24px">${html}</body>`);
    await p.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom);
  };
  await rendre('avant', AVANT, 880);
  await rendre('apres', APRES, 880);
  await rendre('planche', `<div style="font:600 22px system-ui;color:#8c1d2c;margin:0 0 6px">14 · Réclamation produit : ne plus appeler finalize-export ?</div>
    <div style="font:15px system-ui;color:#555;margin:0 0 14px">Les requêtes envoyées à TF Buddy quand le magasin réclame un produit (valeurs du banc, fictives). Aucune écriture réelle n’a été faite.</div>
    <div style="display:flex;gap:24px;margin:0 0 18px">${AVANT}${APRES}</div>${SOURCES}`, 1680);
  await b.close();
})();
