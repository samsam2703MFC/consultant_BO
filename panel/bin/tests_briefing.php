#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests du Briefing du lundi — sans base, sans réseau, sans panel.
 *
 *   php bin/tests_briefing.php
 *
 * Section 1 : la marge par vendeuse dans le relevé quotidien des tickets (pvMargeLignes, shared/src/panel_ventes.php).
 */

final class Db
{
    public static function rows(string $sql, array $a = []): array { return []; }
    public static function row(string $sql, array $a = []): ?array { return null; }
    public static function exec(string $sql, array $a = []): int { return 0; }
}
function setting(string $k, mixed $d = null): mixed { return $d; }

require __DIR__ . '/../../shared/src/panel_ventes.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}

echo "La marge par vendeuse dans le relevé des tickets\n";
// coûts : produit 1 = 0,684 €/pièce ; produit 2 sans coût ; HT = TTC / 1,06
$ht = static fn (int|string $id, float $v): float => $v / 1.06;
$r = pvMargeLignes([
    ['id_product' => 1, 'quantity' => 2, 'total_gross_value_after_discount' => 3.60],
    ['id_product' => 2, 'quantity' => 1, 'total_gross_value_after_discount' => 2.12],
], 4, $ht, [1 => 0.684]);
verifie('marge lignes : CA HT total', abs($r['vH'] - 5.40) < 0.01);
verifie('marge lignes : CA HT chiffré', abs($r['vCH'] - 3.40) < 0.01);
verifie('marge lignes : coût', abs($r['cC'] - 1.368) < 0.001);
verifie('marge lignes : vide', pvMargeLignes([], 4, $ht, []) === ['vH' => 0.0, 'cC' => 0.0, 'vCH' => 0.0]);
verifie('version du relevé', PV_LIGNES_VERSION === 4);
verifie('coûts absents : version gravée = celle d\'avant la marge', pvLignesVersionGravee([]) === PV_LIGNES_VERSION - 1);
verifie('coûts présents : version courante', pvLignesVersionGravee([1 => 0.5]) === PV_LIGNES_VERSION);

echo "\n$ok ok, $ko ko\n";
exit($ko === 0 ? 0 : 1);
