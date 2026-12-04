/* Point 19 des décisions de l'audit fonctionnel du 04/12/2026 : le « Livrer à » du bon de commande au fournisseur
 * (achats.php, achDocCommande) imprime l'adresse de FACTURATION du magasin (`billing_address`, dmMagasinDe), pas celle du
 * magasin (`street`, `street_num`, `zip`, `city`). En ligne, les magasins 2, 4 et 5 ont une adresse de facturation qui
 * n'est pas celle du magasin. La page du bon (celle que le moteur PDF imprime) est rendue par le VRAI code (php : les
 * fonctions de panel/src, sans base ni réseau), sur une fiche et une commande FICTIVES. Le banc n'est pas utilisé : sa
 * fiche n'a pas d'adresse de facturation.
 *   avant : le code d'avant la décision (le « Livrer à » sur l'adresse de facturation) ;
 *   apres : la maquette, la même page retouchée (le lieu du magasin dans « Livrer à », l'adresse de facturation dans
 *           l'encadré Facturation) ; rien n'est codé ;
 *   CODE=1 : `code.png`, la page telle que le code la rend maintenant, au même cadrage (fait le 04/12/2026 ; depuis,
 *            sans CODE, `avant.png` montrerait elle aussi le code nouveau : il a été fait avant).
 * Lancer depuis la racine du dépôt :
 *   node panel/docs/maquettes/decisions-audit/19-livrer-a/capturer.cjs        (puis CODE=1 node … pour code.png) */
let pw; try { pw = require('playwright'); } catch (e) { pw = require('/opt/node22/lib/node_modules/playwright'); }
const fs = require('fs'), os = require('os'), path = require('path'), { execFileSync } = require('child_process');
const OUT = __dirname, RACINE = path.resolve(__dirname, '../../../../..'), CODE = !!process.env.CODE;

/** La page du bon de commande, rendue par achDocCommande sur une fiche et une commande FICTIVES. */
function rendreBon() {
  const php = `<?php
final class Db { public static function rows(string $s, array $a = []): array { return []; } public static function row(string $s, array $a = []): ?array { return null; } public static function exec(string $s, array $a = []): int { return 1; } }
final class PanelApi { public static function config(): array { return ['base' => 'https://tfb.test/api/v1']; } public static function configured(): bool { return true; }
  public static function sondeGet(string $p, int $t = 12): array { return ['code' => 404, 'corps' => null, 'erreur' => null]; }
  public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { return ['code' => 404, 'data' => null, 'erreur' => null]; }
  public static function getParallele(array $c, int $n = 4, int $t = 25): array { return array_map(static fn () => null, $c); }
  public static function binaire(string $p): array { return [404, '', 'text/plain']; } }
function tfbmJeton(): ?string { return null; } function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array { return null; }
function setting(string $k, mixed $d = null): mixed { return $d; } function body(): array { return []; } function journalAdd(string $a, string $k, ?string $p, string $m): void {}
ob_start();
require ${JSON.stringify(RACINE + '/panel/src/clients_panel.php')};
require ${JSON.stringify(RACINE + '/panel/src/achats.php')};
ob_end_clean();
$m = dmMagasinDe(['id' => 4, 'representative_name' => 'Atelier By Exemple - Halle', 'billing_name' => 'SRL Exemple Facturation',
  'billing_address' => 'Avenue de la Facture 8, 1080 Bruxelles', 'street' => 'Grand-Place', 'street_num' => '3', 'zip' => '1500', 'city' => 'Halle',
  'full_tax_number' => 'BE0000000097', 'phone' => '+32 2 000 00 00']);
$o = ['id' => 486, 'id_shop' => 4, 'order_key' => 'SLF-2026-1188', 'id_supplier' => 11, 'supplier_name' => 'SLFood', 'order_date' => '2026-11-25 09:12:00',
  'planned_delivery_date' => '2026-11-27', 'status' => 'NEW', 'products' => [
  ['line_key' => 'L1', 'id_material' => 211, 'material_name' => 'Beurre AOP 82 %', 'supplier_sku' => 'S11-211', 'unit_name' => 'kg', 'pack_size_in_base_unit' => 10, 'pack_price_net' => 89.0, 'ordered_qty' => 4],
  ['line_key' => 'L2', 'id_material' => 213, 'material_name' => 'Lait entier', 'supplier_sku' => 'S11-213', 'unit_name' => 'l', 'pack_size_in_base_unit' => 12, 'pack_price_net' => 12.6, 'ordered_qty' => 3],
  ['line_key' => 'L3', 'id_material' => 221, 'material_name' => 'Œufs frais calibre M', 'supplier_sku' => 'S11-221', 'unit_name' => 'pièce', 'pack_size_in_base_unit' => 180, 'pack_price_net' => 37.8, 'ordered_qty' => 2]]];
$f = ['id' => 11, 'nom' => 'SLFood (exemple)', 'adresse' => 'Zoning Exemple 4, 6220 Fleurus', 'email' => 'commandes@exemple.test', 'tel' => ''];
echo achDocCommande($o, $f, $m)['html'];
`;
  const f = path.join(fs.mkdtempSync(path.join(os.tmpdir(), 'bon-')), 'bon.php');
  fs.writeFileSync(f, php);
  try { return execFileSync('php', [f], { encoding: 'utf8' }); } finally { fs.rmSync(path.dirname(f), { recursive: true, force: true }); }
}

async function planche(ctx, nom, titre, pied, imgs) {
  const q = await ctx.newPage();
  const L = 794, W = imgs.length * L + (imgs.length + 1) * 24;
  await q.setViewportSize({ width: W, height: 900 });
  const col = imgs.map(([f, t]) => `<figure style="margin:0;width:${L}px"><figcaption style="font:600 20px system-ui;margin:0 0 10px;color:#2b2b2b">${t}</figcaption><img src="data:image/png;base64,${fs.readFileSync(path.join(OUT, f)).toString('base64')}" style="width:${L}px;border:1px solid #d8d2c8;border-radius:8px"></figure>`).join('');
  await q.setContent(`<body style="margin:0;background:#f7f3ee"><div style="padding:18px 24px 6px;font:600 22px system-ui;color:#8c1d2c">${titre}</div>${pied ? `<div style="padding:0 24px 14px;font:15px/1.5 system-ui;color:#555;max-width:${W - 48}px">${pied}</div>` : ''}<div style="display:flex;gap:24px;padding:0 24px 24px">${col}</div></body>`);
  await q.waitForFunction(() => [...document.images].every(i => i.complete && i.naturalWidth > 0));
  await q.screenshot({ path: path.join(OUT, nom + '.png'), fullPage: true }); console.log('✓', nom); await q.close();
}

(async () => {
  const html = rendreBon();
  const b = await pw.chromium.launch({ args: ['--lang=fr-BE'] });
  const ctx = await b.newContext({ viewport: { width: 794, height: 760 }, deviceScaleFactor: 1, locale: 'fr-BE' });
  const p = await ctx.newPage();
  await p.setContent(html, { waitUntil: 'load' });
  await p.addStyleTag({ content: 'body{padding:14mm;margin:0;background:#fff}' });
  const photo = async nom => { await p.waitForTimeout(200); await p.screenshot({ path: path.join(OUT, nom + '.png'), clip: { x: 0, y: 0, width: 794, height: 760 } }); console.log('✓', nom); };
  if (CODE) { await photo('code'); await b.close(); return; }
  await photo('avant');
  /* Après : « Livrer à » = le magasin (rue, CP ville, téléphone) ; l'encadré Facturation porte l'adresse de facturation. */
  await p.evaluate(() => {
    const td = document.querySelector('table.parties td');
    td.innerHTML = td.innerHTML.replace('Avenue de la Facture 8, 1080 Bruxelles', 'Grand-Place 3<br>1500 Halle');
    const box = [...document.querySelectorAll('.box')].find(x => /Facturation/.test(x.textContent));
    if (box) { const tr = box.querySelector('tr'); tr.insertAdjacentHTML('afterend', '<tr><td class="k">Adresse</td><td>Avenue de la Facture 8, 1080 Bruxelles</td></tr>'); }
  });
  await photo('apres');
  await p.close();
  await planche(ctx, 'planche', '19 · Bon de commande : « Livrer à » le magasin, pas l’adresse de facturation',
    'Le dashboard prend l’adresse de facturation (<code>billing_address</code>) pour « Livrer à » (<code>achats.php:1398</code>, <code>dmMagasinDe</code>). Vraies données (GET <code>/shops</code>) : '
    + 'aux magasins 2, 4 et 5, elle n’est pas la rue du magasin (au 4, même le code postal diffère). Panel TF Buddy : la fiche du magasin n’a que la rue, le numéro, le code postal et la ville '
    + '(<code>ShopModel</code>) ; le bon de commande y est le PDF de TF Buddy, servi tel quel. Fiche et commande fictives.',
    [['avant.png', 'Aujourd’hui : « Livrer à » l’adresse de facturation'], ['apres.png', 'Proposé : le magasin ; la facturation dans son encadré']]);
  await b.close();
})();
