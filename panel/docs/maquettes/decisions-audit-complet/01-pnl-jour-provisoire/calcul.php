<?php
declare(strict_types=1);
/*
 * Décision 01 de l'audit complet du 05/12/2026 : le P&L court du jour avant la fermeture. Calcule, avec le vrai phPnl
 * (shared/src/pnl_ht.php), le P&L d'aujourd'hui et celui des deux variantes proposées. Rien n'est lu ni écrit ailleurs.
 *   echo '{"ca":…,"partTva":…,"fc":…,"inv":…,"ohSaisi":…,"partFrais":…,"planning":[…],"maintenant":"11:07","ouverture":7,"fermeture":19}' \
 *     | php panel/docs/maquettes/decisions-audit-complet/01-pnl-jour-provisoire/calcul.php
 * - aujourd'hui : le personnel et les frais de la journée entière (exJourCalcul, shared/src/endpoints.php) ;
 * - A : les frais au prorata des heures d'ouverture écoulées, le personnel de la journée entière ;
 * - B : les frais au prorata, et le personnel des heures déjà faites au planning (salariés seuls, comme au P&L) ;
 * - code : la variante B telle que le serveur la rend une fois codée (05/12/2026), avec les fonctions de pnl_ht.php.
 */
require __DIR__ . '/../../../../../shared/src/pnl_ht.php';

$e = json_decode((string) stream_get_contents(STDIN), true);
if (!is_array($e)) { fwrite(STDERR, "entrée illisible\n"); exit(1); }
$min = static function (string $hm): int { [$h, $m] = array_map('intval', explode(':', $hm)); return $h * 60 + $m; };
$now = $min((string) $e['maintenant']);
$ouv = (int) $e['ouverture'] * 60; $fer = (int) $e['fermeture'] * 60;
$ferme = $now >= $fer;
// La part de la journée d'ouverture écoulée, de 0 à 1.
$part = $fer > $ouv ? max(0.0, min(1.0, ($now - $ouv) / ($fer - $ouv))) : 1.0;
// Le personnel : la journée entière (les services des salariés), et les heures déjà faites à l'heure dite.
$jour = 0.0; $fait = 0.0; $hFait = 0.0;
foreach ((array) $e['planning'] as $p) {
    if (!empty($p['franchise']) || !empty($p['horsPnl']) || !empty($p['absence'])) { continue; }
    $d = $min((string) $p['debut']); $f = $min((string) $p['fin']);
    $taux = $f > $d ? (float) $p['cout'] / (($f - $d) / 60) : 0.0;
    $h = max(0, min($f, $now) - $d) / 60;
    $jour += (float) $p['cout']; $fait += $taux * $h; $hFait += $h;
}
// Le code (05/12/2026) : la ligne telle que exJourCalcul la rend, avec ses fonctions (phPartJournee, phProvisoire, phLabourFait).
$nowH = $now / 60;
$pC = phPartJournee($nowH, (int) $e['ouverture'], (int) $e['fermeture']);
$prov = phProvisoire(true, $pC);
$labC = $jour; $ohC = (float) $e['ohSaisi']; $labProv = null;
if ($prov && $pC !== null) { $f = phLabourFait((array) $e['planning'], $nowH); $labProv = $f !== null ? 'heures faites' : 'prorata'; $labC = $f ?? $jour * $pC; $ohC *= $pC; }
$code = phPnl((float) $e['ca'], (float) $e['partTva'], (float) $e['fc'], (float) $e['inv'], $labC, $ohC, (float) $e['partFrais']) + [
    'provisoire' => $prov, 'provisoirePart' => $prov && $pC !== null ? round($pC * 100, 1) : null,
    'labourJour' => $prov ? round($jour, 2) : null, 'labourProvisoire' => $prov ? $labProv : null,
    'overheadJour' => $prov ? round((float) $e['ohSaisi'] * (float) $e['partFrais'], 2) : null];
$pnl = static fn (float $labour, float $oh): array => phPnl((float) $e['ca'], (float) $e['partTva'], (float) $e['fc'], (float) $e['inv'], $labour, $oh, (float) $e['partFrais']);
$ohJour = (float) $e['ohSaisi'];
echo json_encode([
    'ferme' => $ferme, 'part' => round($part * 100, 1), 'minutesOuvertes' => max(0, min($now, $fer) - $ouv), 'minutesJour' => $fer - $ouv,
    'labourJour' => round($jour, 2), 'labourFait' => round($fait, 2), 'heuresFaites' => round($hFait, 2),
    'overheadJour' => round($ohJour * (float) $e['partFrais'], 2),
    'avant' => $pnl($jour, $ohJour),
    'A' => $ferme ? $pnl($jour, $ohJour) : $pnl($jour, $ohJour * $part),
    'B' => $ferme ? $pnl($jour, $ohJour) : $pnl($fait, $ohJour * $part),
    'code' => $code,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
