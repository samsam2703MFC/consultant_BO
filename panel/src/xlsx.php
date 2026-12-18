<?php
declare(strict_types=1);

/**
 * Un classeur Excel (.xlsx) écrit à la main, sans bibliothèque (16/12/2026, l'export des ventes du jour,
 * src/export_ventes.php ; maquette docs/maquettes/export-ventes-jour). Le serveur n'a ni PhpSpreadsheet ni Composer :
 * ZipArchive et SpreadsheetML suffisent pour des tableaux simples — chaînes en ligne (`inlineStr`), une dizaine de
 * styles, le volet figé sous l'en-tête, le filtre automatique, des cellules fusionnées, la page en paysage.
 *
 * Une feuille : [
 *   'nom' => 'Tickets' (31 signes au plus, ni []:*?/\),
 *   'titre' => la rangée 1 (gras, 12) ; 'note' => la rangée 2 (italique gris) ;
 *   'entetes' => la rangée 3 (gras, fond crème, filet bordeaux) ;
 *   'lignes' => [[valeur, …], …] ; 'formats' => [format de chaque colonne] ; 'largeurs' => [largeur de chaque colonne] ;
 *   'total' => ?[valeur, …] (gras, filet au-dessus) ; 'filtre' => bool (vrai par défaut) ;
 *   'apres' => [['t' => 'vide'|'sec'|'ent'|'lig'|'note', 'v' => [valeurs], 'f' => [formats], 'fus' => n colonnes], …]
 * ]. Une valeur : null (cellule vide), un nombre, une chaîne, ou ['v' => valeur, 'f' => format] pour une cellule à part.
 * Les formats : 'txt' (défaut), 'eur' (#,##0.00 "€"), 'int' (0), 'pct' (0.0 %), 'pct0' (0 %), 'date' (jj/mm/aaaa : la valeur
 * est 'AAAA-MM-JJ', écrite en date d'Excel ; 18/12/2026, Rapports › Ventes et marge jour par jour).
 */

const XLSX_FMT = ['txt' => 0, 'eur' => 1, 'int' => 2, 'pct' => 3, 'pct0' => 4, 'date' => 5];

/** Les octets du classeur. RuntimeException si ZipArchive manque ou n'écrit pas. */
function xlsxClasseur(array $feuilles): string
{
    if (!class_exists('ZipArchive')) { throw new RuntimeException('l’extension zip de PHP manque'); }
    if ($feuilles === []) { throw new InvalidArgumentException('un classeur sans feuille'); }
    $noms = [];
    foreach ($feuilles as $i => $f) { $noms[$i] = xlsxNomFeuille((string) ($f['nom'] ?? ''), $noms, $i + 1); }
    $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
    if ($tmp === false) { throw new RuntimeException('pas de fichier temporaire'); }
    $z = new ZipArchive();
    if ($z->open($tmp, ZipArchive::OVERWRITE) !== true) { @unlink($tmp); throw new RuntimeException('le classeur ne s’ouvre pas'); }
    $n = count($feuilles);
    $types = '';
    $rels = '';
    $liste = '';
    $filtres = '';
    for ($i = 1; $i <= $n; $i++) {
        $types .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $rels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        $liste .= '<sheet name="' . xlsxAttr($noms[$i - 1]) . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
        [$xml, $plage] = xlsxFeuille($feuilles[$i - 1]);
        if ($plage !== null) {
            $filtres .= '<definedName name="_xlnm._FilterDatabase" localSheetId="' . ($i - 1) . '" hidden="1">' . xlsxTexte("'" . str_replace("'", "''", $noms[$i - 1]) . "'!" . $plage) . '</definedName>';
        }
        $z->addFromString('xl/worksheets/sheet' . $i . '.xml', $xml);
    }
    $z->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $types . '</Types>');
    $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $z->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<bookViews><workbookView/></bookViews><sheets>' . $liste . '</sheets>' . ($filtres !== '' ? '<definedNames>' . $filtres . '</definedNames>' : '') . '</workbook>');
    $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels
        . '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    $z->addFromString('xl/styles.xml', xlsxStyles());
    if (!$z->close()) { @unlink($tmp); throw new RuntimeException('le classeur ne s’écrit pas'); }
    $octets = (string) file_get_contents($tmp);
    @unlink($tmp);
    return $octets;
}

/** Un nom de feuille permis et unique : ni []:*?/\, 31 signes au plus, jamais vide. */
function xlsxNomFeuille(string $nom, array $deja, int $rang): string
{
    $nom = trim((string) preg_replace('/[\[\]:*?\/\\\\]+/u', ' ', $nom), " '");
    $nom = mb_substr($nom !== '' ? $nom : 'Feuille ' . $rang, 0, 31);
    $base = $nom; $k = 2;
    while (in_array(mb_strtolower($nom), array_map('mb_strtolower', $deja), true)) { $nom = mb_substr($base, 0, 27) . ' (' . $k++ . ')'; }
    return $nom;
}

/** Le texte d'un nœud XML : sans les caractères que XML 1.0 refuse. */
function xlsxTexte(string $s): string
{
    $s = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_convert_encoding($s, 'UTF-8', 'UTF-8'));
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}
function xlsxAttr(string $s): string { return xlsxTexte($s); }

/** « A », « B »… « AA » : la lettre d'une colonne (1 = A). */
function xlsxCol(int $i): string
{
    $s = '';
    while ($i > 0) { $m = ($i - 1) % 26; $s = chr(65 + $m) . $s; $i = intdiv($i - 1, 26); }
    return $s;
}

/**
 * Les styles (cellXfs) : 0 défaut, 1 titre, 2 note, 3 en-tête, 4 €, 5 entier, 6 %, 7 % entier, 8 total, 9 total €,
 * 10 total entier, 11 total %, 12 intertitre (gras bordeaux), 13 total % entier, 14 date.
 */
function xlsxStyles(): string
{
    $xf = static fn (int $num, int $font, int $fill, int $border, string $align = '') => '<xf numFmtId="' . $num . '" fontId="' . $font . '" fillId="' . $fill . '" borderId="' . $border . '" xfId="0"'
        . ($num ? ' applyNumberFormat="1"' : '') . ($font ? ' applyFont="1"' : '') . ($fill ? ' applyFill="1"' : '') . ($border ? ' applyBorder="1"' : '')
        . ($align !== '' ? ' applyAlignment="1"><alignment ' . $align . '/></xf>' : '/>');
    $X = [
        $xf(0, 0, 0, 0), $xf(0, 2, 0, 0), $xf(0, 3, 0, 0), $xf(0, 1, 2, 1, 'vertical="center" wrapText="1"'),
        $xf(164, 0, 0, 0), $xf(1, 0, 0, 0), $xf(165, 0, 0, 0), $xf(9, 0, 0, 0),
        $xf(0, 1, 0, 2), $xf(164, 1, 0, 2), $xf(1, 1, 0, 2), $xf(165, 1, 0, 2), $xf(0, 4, 0, 0), $xf(9, 1, 0, 2),
        $xf(166, 0, 0, 0),
    ];
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="3"><numFmt numFmtId="164" formatCode="#,##0.00\ &quot;€&quot;"/><numFmt numFmtId="165" formatCode="0.0\ %"/><numFmt numFmtId="166" formatCode="dd/mm/yyyy"/></numFmts>'
        . '<fonts count="5"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="12"/><name val="Calibri"/></font><font><i/><sz val="11"/><color rgb="FF777777"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FF8D1D2C"/><name val="Calibri"/></font></fonts>'
        . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFF5EFE4"/><bgColor indexed="64"/></patternFill></fill></fills>'
        . '<borders count="3"><border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border><left/><right/><top/><bottom style="thin"><color rgb="FF8D1D2C"/></bottom><diagonal/></border>'
        . '<border><left/><right/><top style="thin"><color rgb="FF222222"/></top><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="' . count($X) . '">' . implode('', $X) . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
}

/** Le style d'une cellule de données (ou de total) selon son format. */
function xlsxStyle(string $f, bool $total = false): int
{
    if ($total) { return ['eur' => 9, 'int' => 10, 'pct' => 11, 'pct0' => 13][$f] ?? 8; }
    return ['eur' => 4, 'int' => 5, 'pct' => 6, 'pct0' => 7, 'date' => 14][$f] ?? 0;
}

/** Une cellule : '' si elle est vide. */
function xlsxCellule(string $ref, $v, int $s): string
{
    if (is_array($v)) { $v = $v['v'] ?? null; }
    if ($v === null || $v === '') { return $s ? '<c r="' . $ref . '" s="' . $s . '"/>' : ''; }
    $st = $s ? ' s="' . $s . '"' : '';
    if ($s === 14 && is_string($v) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        $v = (int) ((new DateTimeImmutable('1899-12-30'))->diff(new DateTimeImmutable($v))->days);   // le n° de jour d'Excel
    }
    if ((is_int($v) || is_float($v)) && is_finite((float) $v)) {
        return '<c r="' . $ref . '"' . $st . '><v>' . (is_int($v) ? (string) $v : xlsxNombre($v)) . '</v></c>';
    }
    if (is_bool($v)) { $v = $v ? 'oui' : 'non'; }
    return '<c r="' . $ref . '"' . $st . ' t="inlineStr"><is><t xml:space="preserve">' . xlsxTexte((string) $v) . '</t></is></c>';
}

/** Un nombre écrit sans dépendre de la locale (le point décimal), au plus court. */
function xlsxNombre(float $x): string
{
    $s = rtrim(rtrim(sprintf('%.10F', $x), '0'), '.');
    return $s === '-0' || $s === '' ? '0' : $s;
}

/** Le format d'une cellule : celui qu'elle porte, sinon celui de sa colonne. */
function xlsxFormatDe($v, array $formats, int $c): string
{
    return is_array($v) && isset($v['f']) ? (string) $v['f'] : (string) ($formats[$c] ?? 'txt');
}

/** Le XML d'une feuille et la plage de son filtre (null sans filtre). */
function xlsxFeuille(array $f): array
{
    $E = array_values((array) ($f['entetes'] ?? []));
    $L = array_values((array) ($f['lignes'] ?? []));
    $F = array_values((array) ($f['formats'] ?? []));
    $W = array_values((array) ($f['largeurs'] ?? []));
    $nc = max(1, count($E));
    $rang = 0;
    $rows = [];
    $fusions = [];
    $rangee = static function (array $cells) use (&$rang, &$rows): void {
        $rang++;
        $rows[] = '<row r="' . $rang . '">' . implode('', $cells) . '</row>';
    };
    $rangee([xlsxCellule('A1', (string) ($f['titre'] ?? ''), 1)]);
    $rangee([xlsxCellule('A2', (string) ($f['note'] ?? ''), 2)]);
    $rangee(array_map(static fn ($c, $i) => xlsxCellule(xlsxCol($i + 1) . '3', (string) $c, 3), $E, array_keys($E)));
    foreach ($L as $l) {
        $l = array_values((array) $l);
        $r = $rang + 1;
        $rangee(array_map(static fn ($v, $i) => xlsxCellule(xlsxCol($i + 1) . $r, $v, xlsxStyle(xlsxFormatDe($v, $F, $i))), $l, array_keys($l)));
    }
    $derniere = $rang;
    if (!empty($f['total'])) {
        $t = array_values((array) $f['total']);
        $t = array_pad($t, $nc, null);
        $r = $rang + 1;
        $rangee(array_map(static fn ($v, $i) => xlsxCellule(xlsxCol($i + 1) . $r, $v, xlsxStyle(xlsxFormatDe($v, $F, $i), true)), $t, array_keys($t)));
    }
    foreach ((array) ($f['apres'] ?? []) as $a) {
        $t = (string) ($a['t'] ?? 'lig');
        $v = array_values((array) ($a['v'] ?? []));
        $fa = array_values((array) ($a['f'] ?? []));
        $r = $rang + 1;
        if ($t === 'vide') { $rangee([]); continue; }
        if ($t === 'sec') { $rangee([xlsxCellule('A' . $r, (string) ($v[0] ?? ''), 12)]); continue; }
        if ($t === 'note') {
            $rangee([xlsxCellule('A' . $r, (string) ($v[0] ?? ''), 2)]);
            $k = max(1, (int) ($a['fus'] ?? $nc));
            if ($k > 1) { $fusions[] = 'A' . $r . ':' . xlsxCol($k) . $r; }
            continue;
        }
        $s = $t === 'ent' ? 3 : -1;
        $rangee(array_map(static fn ($x, $i) => xlsxCellule(xlsxCol($i + 1) . $r, $x, $s >= 0 ? $s : xlsxStyle(xlsxFormatDe($x, $fa, $i))), $v, array_keys($v)));
    }
    $plage = ($f['filtre'] ?? true) && $E !== [] ? '$A$3:$' . xlsxCol($nc) . '$' . max(3, $derniere) : null;
    $cols = '';
    foreach ($W as $i => $w) { $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . xlsxNombre((float) $w) . '" customWidth="1"/>'; }
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
        . '<dimension ref="A1:' . xlsxCol($nc) . max(1, $rang) . '"/>'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="3" topLeftCell="A4" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A4" sqref="A4"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="15"/>'
        . ($cols !== '' ? '<cols>' . $cols . '</cols>' : '')
        . '<sheetData>' . implode('', $rows) . '</sheetData>'
        . ($plage !== null ? '<autoFilter ref="' . str_replace('$', '', $plage) . '"/>' : '')
        . ($fusions !== [] ? '<mergeCells count="' . count($fusions) . '">' . implode('', array_map(static fn ($m) => '<mergeCell ref="' . $m . '"/>', $fusions)) . '</mergeCells>' : '')
        . '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
        . '<pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
        . '</worksheet>';
    return [$xml, $plage];
}
