<?php
declare(strict_types=1);

require_once __DIR__ . '/doc_magasin.php';

/**
 * Rapport du mois de TF Buddy : les pages « Document de transfert », refaites au gabarit (04/12/2026, Sam, sur la page
 * 5 / 5 du rapport de novembre : « cette page dans le rapport mensuel doit être retravaillée comme les autres au design
 * system », puis « B, code-le et mets en ligne » ; maquette panel/docs/maquettes/rapport-mois-transferts/, variante B).
 *
 * Le PDF du mois (`reports/sales/monthly/new`) est fait par l'API de TF Buddy : ses pages « Document de caisse » suivent
 * le gabarit, mais il y ajoute à la fin le « Document de transfert - entrees (sorties) de facturation », mis en page à
 * part (police à empattements, en-têtes rouges, une ligne par article). Son code n'est dans aucun dépôt accessible : le
 * cockpit refait donc ces pages en servant le PDF, et elles seules.
 *
 *   1. Les chiffres sont ceux de la page de TF Buddy, relus dans son texte (`pdftotext -layout`) : les lignes, le résumé
 *      (total HT, TVA, TTC ; factures, transactions), la TVA par taux, le pied.
 *   2. Garde-fou : la page n'est refaite que si les lignes relues retombent au centime sur les totaux qu'elle imprime
 *      (HT, TTC, base et TVA par taux). Sinon, ou si un outil manque (`pdfinfo`, `pdftotext`, `pdfseparate`, `pdfunite`
 *      du paquet poppler-utils, installé par shared/bin/deploy.sh ; wkhtmltopdf), le PDF part tel quel.
 *   3. Une ligne par facture, date de vente et taux de TVA (et mois de facturation, pour les sorties) : les lignes de
 *      TF Buddy (une par article) s'y additionnent ; les totaux et la TVA par taux ne changent pas.
 *   4. Les pages d'avant ne bougent pas ; la page refaite porte l'en-tête des pages de TF Buddy (« Document de caisse »,
 *      le mois, la date d'édition qu'elles impriment), leur pied et la suite de leur numérotation.
 *   5. Les documents seuls « Factures reportées entrantes / sortantes » (même mise en page chez TF Buddy) sont refaits de
 *      la même façon, en entier, sous l'en-tête « Factures reportées ».
 */

/** Le titre d'une section de TF Buddy : « Document de transfert - entrees de facturation » (ou sorties). */
const RTR_TITRE = '/Document\s+de\s+transfert\s*-\s*(entr[eé]es|sorties)\s+de\s+facturation/iu';
/**
 * Un montant du texte de TF Buddy : « 212.44 », « -3.10 », « 1,234.56 », et « 5 824.73 » : l'espace (normale, insécable ou
 * fine) sépare aussi les milliers (05/12/2026, audit complet, part 3, B4 : dès 1 000 €, aucune page ne se relisait). Les
 * motifs qui l'emploient portent le drapeau /u.
 */
const RTR_NB = '-?(?:\d{1,3}(?:[, \x{00A0}\x{2009}\x{202F}]\d{3})+|\d+)(?:\.\d+)?';
/** Les noms des mois, pour l'en-tête d'un document seul. */
const RTR_MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

/** Un montant de TF Buddy en centimes ; null s'il ne se lit pas. */
function rtrCentimes(string $s): ?int
{
    $s = trim($s);
    if (!preg_match('/^' . RTR_NB . '$/u', $s)) { return null; }
    $s = str_replace([',', ' ', "\u{00A0}", "\u{2009}", "\u{202F}"], '', $s);
    return (int) round(((float) $s) * 100);
}

/** « 2026-11 » → « Novembre 2026 ». */
function rtrMoisLong(string $m): string
{
    $n = (int) substr($m, 5, 2);
    return $n >= 1 && $n <= 12 ? mb_convert_case(RTR_MOIS[$n - 1], MB_CASE_TITLE, 'UTF-8') . ' ' . substr($m, 0, 4) : $m;
}

/**
 * Le texte des pages « Document de transfert » (pdftotext -layout), relu : ['sections' => [...], 'pied' => texte | null,
 * 'magasin' => ligne | null], ou null si une section ne se relit pas entièrement ou ne retombe pas sur ses totaux.
 * Une section : sens (entrees | sorties), mois, ht / tva / ttc en centimes, factures, tickets, lignes [facture, client,
 * vente, source, cible, taux, ht, ttc] (montants en centimes), taux [taux, base, tva].
 */
function rtrLire(string $texte): ?array
{
    $S = []; $s = null; $pied = null; $magasin = null; $mode = ''; $derniere = null;
    $ligne = '/^\s*(\S(?:.*?\S)?)\s{2,}(\d{4}-\d{2}-\d{2})\s+(\d{4}-\d{2})\s+(\d{4}-\d{2})\s+(\d+(?:[.,]\d+)?)\s+(' . RTR_NB . ')\s+(' . RTR_NB . ')\s*$/u';
    $taux = '/^\s*(\d+(?:[.,]\d+)?)\s+(' . RTR_NB . ')\s+(' . RTR_NB . ')\s*$/u';
    foreach (preg_split('/\r?\n|\f/', $texte) as $l) {
        if (trim($l) === '' || stripos($l, 'Powered by TCPDF') !== false) { continue; }
        if (preg_match(RTR_TITRE, $l, $m)) {
            if ($s !== null) { $S[] = $s; }
            $s = ['sens' => stripos($m[1], 'sort') === 0 ? 'sorties' : 'entrees', 'mois' => null, 'ht' => null, 'tva' => null, 'ttc' => null,
                'factures' => null, 'tickets' => null, 'lignes' => [], 'taux' => []];
            $mode = ''; $derniere = null;
            continue;
        }
        if (preg_match('/^\s*(.+?)\s{2,}Page\s+\d+\s*\/\s*\d+\s*$/u', $l, $m)) { $pied = trim($m[1]); $derniere = null; continue; }
        if ($s === null) { continue; }
        if (preg_match('/^\s*Mois\s*:\s*(\d{4}-\d{2})\s*$/', $l, $m)) { $s['mois'] = $m[1]; continue; }
        if (preg_match('/Total\s+HT\s*:\s*(' . RTR_NB . ')\s*\|\s*TVA\s*:\s*(' . RTR_NB . ')\s*\|\s*Total\s+TTC\s*:\s*(' . RTR_NB . ')/iu', $l, $m)) {
            [$s['ht'], $s['tva'], $s['ttc']] = [rtrCentimes($m[1]), rtrCentimes($m[2]), rtrCentimes($m[3])];
            continue;
        }
        if (preg_match('/Factures\s*:\s*(\d+)\s*\|\s*Transactions\s*:\s*(\d+)/i', $l, $m)) { $s['factures'] = (int) $m[1]; $s['tickets'] = (int) $m[2]; continue; }
        if (preg_match('/^\s*Facture\s*\/\s*Client\b/i', $l)) { $mode = 'lignes'; $derniere = null; continue; }
        if (preg_match('/^\s*Taux\s+de\s+TVA\b/i', $l)) { $mode = 'taux'; $derniere = null; continue; }
        if (preg_match('/^\s*Note\s*:/i', $l)) { $mode = ''; $derniere = null; continue; }
        if ($mode === 'lignes' && preg_match($ligne, $l, $m)) {
            $ht = rtrCentimes($m[6]); $ttc = rtrCentimes($m[7]);
            if ($ht === null || $ttc === null) { return null; }
            $s['lignes'][] = ['facture' => $m[1], 'client' => '', 'vente' => $m[2], 'source' => $m[3], 'cible' => $m[4],
                'taux' => (float) str_replace(',', '.', $m[5]), 'ht' => $ht, 'ttc' => $ttc];
            $derniere = count($s['lignes']) - 1;
            continue;
        }
        if ($mode === 'taux' && preg_match($taux, $l, $m)) {
            $b = rtrCentimes($m[2]); $t = rtrCentimes($m[3]);
            if ($b === null || $t === null) { return null; }
            $s['taux'][] = ['taux' => (float) str_replace(',', '.', $m[1]), 'base' => $b, 'tva' => $t];
            continue;
        }
        // Le client s'écrit sous sa ligne (la première ligne de texte qui la suit).
        if ($mode === 'lignes' && $derniere !== null) { $s['lignes'][$derniere]['client'] = trim($l); $derniere = null; continue; }
        if ($mode === '' && preg_match('/\bBE\s?0?\d{3}[.\s]?\d{3}[.\s]?\d{3}\s*$/', $l)) { $magasin = trim($l); }
    }
    if ($s !== null) { $S[] = $s; }
    if ($S === []) { return null; }
    foreach ($S as $x) {
        if ($x['mois'] === null || $x['ht'] === null || $x['tva'] === null || $x['ttc'] === null) { return null; }
        if (array_sum(array_column($x['lignes'], 'ht')) !== $x['ht'] || array_sum(array_column($x['lignes'], 'ttc')) !== $x['ttc']) { return null; }
        if ($x['ttc'] - $x['ht'] !== $x['tva']) { return null; }
        if ($x['taux'] !== [] && (array_sum(array_column($x['taux'], 'base')) !== $x['ht'] || array_sum(array_column($x['taux'], 'tva')) !== $x['tva'])) { return null; }
        if ($x['taux'] === [] && $x['lignes'] !== []) { return null; }
    }
    return ['sections' => $S, 'pied' => $pied, 'magasin' => $magasin];
}

/** Une ligne par facture, date de vente, taux (et mois de facturation) : les articles de TF Buddy additionnés. */
function rtrGrouper(array $lignes): array
{
    $G = [];
    foreach ($lignes as $l) {
        $k = $l['facture'] . '|' . $l['vente'] . '|' . $l['cible'] . '|' . $l['taux'];
        if (!isset($G[$k])) { $G[$k] = $l; continue; }
        $G[$k]['ht'] += $l['ht']; $G[$k]['ttc'] += $l['ttc'];
        if ($G[$k]['client'] === '') { $G[$k]['client'] = $l['client']; }
    }
    return array_values($G);
}

/** Des centimes en euros, au format du gabarit (« 1 234,56 € »). */
function rtrEur(int $c): string { return dmEur($c / 100); }
/** Un taux de TVA : « 6 % », « 5,5 % ». */
function rtrTaux(float $t): string { return str_replace('.', ',', rtrim(rtrim(number_format($t, 2, '.', ''), '0'), '.')) . "\u{00A0}%"; }

/**
 * Le HTML des pages refaites, au gabarit (dmCss) : $o['type'] (« Document de caisse » ou « Factures reportées »),
 * $o['refs'] (« Novembre 2026 · édité le 04/12/2026 »), $o['seul'] (document seul : la note ne parle pas de « ce » document
 * de caisse). La police est celle des autres documents composés (`GothamDoc` de dmCss : Light pour le texte, Medium pour
 * les accents), le pied aussi (rtrPiedHtml, décision 14 du 05/12/2026).
 */
function rtrHtml(array $sections, array $o): string
{
    $corps = '';
    foreach ($sections as $i => $x) {
        $mois = mb_strtolower(rtrMoisLong((string) $x['mois']), 'UTF-8');
        $entree = $x['sens'] === 'entrees';
        $L = rtrGrouper($x['lignes']);
        $corps .= '<div' . ($i > 0 ? ' class="saut"' : '') . '>'
            . '<h2 style="font-size:15px;margin-top:6px">' . ($entree ? 'Factures reportées sur ce mois' : 'Ventes du mois facturées sur un autre mois') . '</h2>'
            . '<p class="note" style="margin:0 0 12px">' . dmE($entree ? 'Factures émises en ' . $mois . ' pour des ventes des mois précédents.'
                : 'Ventes de ' . $mois . ' dont la facture est émise un autre mois.') . '</p>'
            . dmTuiles([['Factures', (string) (int) $x['factures']], ['Tickets', (string) (int) $x['tickets']], ['Total HTVA', rtrEur($x['ht'])], ['Total TVAC', rtrEur($x['ttc'])]]);
        if ($L === []) {
            $corps .= '<p class="note">' . ($entree ? 'Aucune facture reportée sur ce mois.' : 'Aucune vente du mois facturée sur un autre mois.') . '</p></div>';
            continue;
        }
        $corps .= '<h2>Détail</h2><p class="note" style="margin:0 0 6px">Une ligne par facture, date de vente et taux de TVA.</p>'
            . '<table class="t"><thead><tr><th>Facture</th><th>Vente du</th>' . ($entree ? '' : '<th>Facturée en</th>')
            . '<th class="num">Taux</th><th class="num">Base HTVA</th><th class="num">TVA</th><th class="num">Total TVAC</th></tr></thead><tbody>';
        foreach ($L as $l) {
            $corps .= '<tr><td>' . dmE($l['facture']) . ($l['client'] !== '' ? '<span class="sub">' . dmE($l['client']) . '</span>' : '') . '</td>'
                . '<td>' . dmE(dmDate($l['vente'])) . '</td>' . ($entree ? '' : '<td>' . dmE(rtrMoisLong($l['cible'])) . '</td>')
                . '<td class="num">' . rtrTaux($l['taux']) . '</td><td class="num">' . rtrEur($l['ht']) . '</td>'
                . '<td class="num">' . rtrEur($l['ttc'] - $l['ht']) . '</td><td class="num">' . rtrEur($l['ttc']) . '</td></tr>';
        }
        $corps .= '<tr class="tot"><td>Total</td><td></td>' . ($entree ? '' : '<td></td>') . '<td></td><td class="num">' . rtrEur($x['ht']) . '</td>'
            . '<td class="num">' . rtrEur($x['tva']) . '</td><td class="num">' . rtrEur($x['ttc']) . '</td></tr></tbody></table>'
            . '<h2 style="margin-top:22px">TVA par taux</h2><table class="t"><thead><tr><th>Taux</th><th class="num">Base HTVA</th><th class="num">TVA</th><th class="num">Total TVAC</th></tr></thead><tbody>';
        foreach ($x['taux'] as $t) {
            $corps .= '<tr><td>Ventes à ' . rtrTaux($t['taux']) . '</td><td class="num">' . rtrEur($t['base']) . '</td><td class="num">' . rtrEur($t['tva']) . '</td>'
                . '<td class="num">' . rtrEur($t['base'] + $t['tva']) . '</td></tr>';
        }
        $corps .= '</tbody></table><p class="note" style="margin-top:18px">' . (!empty($o['seul'])
                ? 'Montants informatifs : ils ne modifient ni le document de caisse, ni ses totaux, ni les fichiers CSV.'
                : 'Montants informatifs : ils ne modifient ni ce document de caisse, ni ses totaux, ni les fichiers CSV.') . '</p></div>';
    }
    return dmDoc(['type' => (string) ($o['type'] ?? 'Factures reportées'), 'refs' => (string) ($o['refs'] ?? ''), 'corps' => $corps, 'titre' => 'Factures reportées', 'pied' => '']);
}

/**
 * Le pied des pages refaites : le texte du pied de TF Buddy à gauche, « Page n / N » à droite, n compté depuis $debut ;
 * en Gotham Light, exactement le pied des autres documents composés (dmPiedHtml) : décision 14 de l'audit complet du
 * 05/12/2026, « Gotham partout » (jusque-là en Helvetica, que le serveur n'a pas : il sortait en Liberation Sans). Les pages
 * de TF Buddy qui entourent la page refaite ne sont pas refaites : elles gardent leur propre pied.
 */
function rtrPiedHtml(string $gauche, int $debut, int $total): string
{
    return '<!doctype html><html><head><meta charset="utf-8"><style>' . dmPolices(true) . 'html,body{margin:0;padding:0;background:#fff}'
        . 'table{width:100%;border-collapse:collapse;border-top:1px solid ' . DOC_LINE . '}'
        . "td{font:200 8.5px/1.6 'GothamDoc',Helvetica,Arial,sans-serif;color:" . DOC_MUTED . ';padding-top:2.4mm;vertical-align:top}</style>'
        . '<script>function pied(){var v={},q=document.location.search.substring(1).split("&");for(var i=0;i<q.length;i++){var kv=q[i].split("=");v[kv[0]]=decodeURIComponent(kv[1]||"");}'
        . 'var el=document.getElementById("pg");if(el){el.textContent=(' . ($debut - 1) . '+parseInt(v.page||"1",10))+" / ' . $total . '";}}</script></head>'
        . '<body onload="pied()"><table><tr><td>' . dmE($gauche) . '</td><td style="text-align:right;white-space:nowrap;padding-left:6mm">Page <span id="pg"></span></td></tr></table></body></html>';
}

/** Un outil de poppler, lancé sans shell interposé dans ses arguments ; sa sortie, ou null s'il manque ou échoue. */
function rtrOutil(string $outil, array $args): ?string
{
    if (!in_array($outil, ['pdfinfo', 'pdftotext', 'pdfseparate', 'pdfunite'], true) || !function_exists('proc_open')) { return null; }
    $cmd = array_merge(['timeout', '30', $outil], array_map('strval', $args));
    $p = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($p)) { return null; }
    $out = (string) stream_get_contents($pipes[1]); stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    return proc_close($p) === 0 ? $out : null;
}
function rtrPages(string $fichier): ?int
{
    $i = rtrOutil('pdfinfo', [$fichier]);
    return $i !== null && preg_match('/^Pages:\s+(\d+)/m', $i, $m) ? (int) $m[1] : null;
}

/**
 * Le PDF de TF Buddy, ses pages « Document de transfert » refaites. null tant qu'aucune page de transfert n'est trouvée
 * (pas un PDF, outil absent, mois sans report) ; false dès qu'une page est trouvée mais laissée telle quelle (lignes qui
 * ne retombent pas sur les totaux, page de caisse mêlée, rendu ou assemblage raté) : dmOriginal pose alors
 * `X-Document: tel-quel` (décision 10 de l'audit complet, 05/12/2026). Le PDF part tel quel dans les deux cas.
 * $rendu : le rendu HTML → PDF (rapPdfRendu ; un autre dans les tests).
 */
function rtrRefaire(string $pdf, ?callable $rendu = null): string|false|null
{
    $rendu ??= function_exists('rapPdfRendu') ? static fn (string $h, array $m): ?string => rapPdfRendu($h, $m) : null;
    if ($rendu === null || !str_starts_with($pdf, '%PDF')) { return null; }
    $dir = sys_get_temp_dir() . '/rtr-' . bin2hex(random_bytes(6));
    if (!@mkdir($dir, 0700)) { return null; }
    $debut = null;
    try {
        file_put_contents($dir . '/tfb.pdf', $pdf);
        $n = rtrPages($dir . '/tfb.pdf');
        if ($n === null || $n < 1 || $n > 400) { return null; }
        // La première page « Document de transfert » : elle et les suivantes sont refaites (TF Buddy les met à la fin).
        $textes = [];
        for ($k = 1; $k <= $n; $k++) {
            $t = rtrOutil('pdftotext', ['-layout', '-f', $k, '-l', $k, $dir . '/tfb.pdf', '-']);
            if ($t === null) { return null; }
            $textes[$k] = $t;
            if ($debut === null && preg_match(RTR_TITRE, $t)) { $debut = $k; }
        }
        if ($debut === null) { return null; }
        $suite = '';
        for ($k = $debut; $k <= $n; $k++) {
            // L'en-tête des pages de caisse (en capitales : la note des transferts dit « document de caisse »).
            if (str_contains($textes[$k], 'DOCUMENT DE CAISSE')) { return false; }
            $suite .= $textes[$k] . "\n";
        }
        $T = rtrLire($suite);
        if ($T === null) { return false; }
        $mois = (string) $T['sections'][0]['mois'];
        // L'en-tête : celui que les pages de TF Buddy impriment (« Novembre 2026 · édité le 04/12/2026 »), sinon le mois.
        $refs = null;
        if ($debut > 1 && preg_match('/^\s*(\S.*?·\s*édité le\s+\d{2}\/\d{2}\/\d{4})\s*$/mu', $textes[1], $m)) { $refs = trim($m[1]); }
        $refs ??= rtrMoisLong($mois) . ' · édité le ' . date('d/m/Y');
        $o = $debut > 1 ? ['type' => 'Document de caisse', 'refs' => $refs] : ['type' => 'Factures reportées', 'refs' => $refs, 'seul' => true];
        $html = rtrHtml($T['sections'], $o);
        $gauche = (string) ($T['pied'] ?? $T['magasin'] ?? '');
        // Le total des pages n'est connu qu'après le rendu : un second rendu si la page refaite n'en compte pas autant.
        $total = $n;
        $neuf = null;
        for ($essai = 0; $essai < 2; $essai++) {
            $neuf = $rendu($html, ['piedHtml' => rtrPiedHtml($gauche, $debut, $total)]);
            if (!is_string($neuf) || !str_starts_with($neuf, '%PDF')) { return false; }
            file_put_contents($dir . '/neuf.pdf', $neuf);
            $m2 = rtrPages($dir . '/neuf.pdf');
            if ($m2 === null || $m2 < 1) { return false; }
            if ($debut - 1 + $m2 === $total) { break; }
            $total = $debut - 1 + $m2;
        }
        if ($debut === 1) { return $neuf; }
        if (rtrOutil('pdfseparate', ['-f', 1, '-l', $debut - 1, $dir . '/tfb.pdf', $dir . '/p-%d.pdf']) === null) { return false; }
        $parts = [];
        for ($k = 1; $k < $debut; $k++) { $parts[] = $dir . '/p-' . $k . '.pdf'; }
        if (rtrOutil('pdfunite', array_merge($parts, [$dir . '/neuf.pdf', $dir . '/fin.pdf'])) === null) { return false; }
        $fin = (string) @file_get_contents($dir . '/fin.pdf');
        return str_starts_with($fin, '%PDF') && rtrPages($dir . '/fin.pdf') === $total ? $fin : false;
    } catch (Throwable $e) {
        return $debut !== null ? false : null;
    } finally {
        foreach ((array) glob($dir . '/*') as $f) { @unlink((string) $f); }
        @rmdir($dir);
    }
}
