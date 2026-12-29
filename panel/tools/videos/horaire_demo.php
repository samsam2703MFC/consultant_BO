<?php
declare(strict_types=1);

/**
 * L'horaire proposé de la démo (29/12/2026) : le VRAI calcul (panel/src/equipe_horaire.php) sur l'équipe fictive de
 * mocks/20_equipe.js, qui l'appelle. L'entrée, en JSON sur stdin : {quoi, auj, du, absents, fermes, employes, postes, produits,
 * planning: {date: [service…]}, ouvertures, tickets: {date: {h7: n}}, conditions: {id: …}, n1: [{date, caN1}], coef}.
 * Le panel, la base et les réglages sont des doublures : aucun réseau, aucune donnée réelle.
 */
$D = json_decode((string) stream_get_contents(STDIN), true);

final class Db
{
    public static function rows(string $sql, array $a = []): array { global $D; $o = []; if (str_contains($sql, 'panel_equipe_souhait')) { foreach ($D['conditions'] as $id => $c) { $o[] = ['employe_id' => $id, 'donnees' => json_encode($c), 'maj_le' => '2026-11-18 09:00:00']; } } return $o; }
    public static function row(string $sql, array $a = []): ?array { return ['options' => '{"proposition":true}']; }
    public static function exec(string $sql, array $a = []): void {}
}
final class PanelApi
{
    public static ?string $lastError = null;
    public static function configured(): bool { return true; }
    public static function getParallele(array $paths, int $front = 4): array
    {
        global $D;
        return array_map(static fn ($p) => match (true) {
            str_contains($p, '/employees') => $D['employes'], str_contains($p, '/workstations') => $D['postes'], str_contains($p, '/products') => $D['produits'],
            str_contains($p, '/schedule?date=') => $D['planning'][substr($p, -10)] ?? [], default => null,
        }, $paths);
    }
}
function setting(string $k, mixed $d = null): mixed { global $D; return str_starts_with($k, 'eqcChiffre:') ? ['le' => time(), 'r' => ['coef' => ['valeur' => $D['coef']], 'jours' => $D['n1']]] : $d; }
function analyseListe($r): array { return is_array($r) ? $r : []; }
function profilEquipeRefus(?string $shop): ?array { return null; }
function profilDechiffrer(string $c): ?string { return $c; }
function profilLire(int $id): array { return []; }
function tmJours(int $s, array $jours): array { return array_combine($jours, array_map(static fn ($d) => ['t' => [$d]], $jours)); }
function tmMesure(array $t): array
{
    global $D; $d = $t[0]; $w = date('N', strtotime($d)); [$o, $f] = $D['ouvertures'][$w]; $h = [];
    foreach ($D['tickets'][$w] as $k => $n) { $h[(int) substr($k, 1)] = ['tk' => (int) round($n)]; }
    return ['debut' => sprintf('%02d:%02d', intdiv($o, 60), $o % 60), 'fin' => sprintf('%02d:%02d', intdiv($f, 60), $f % 60), 'heures' => $h, 'trous' => [], 'tickets' => 1, 'mort' => 0];
}
foreach (['equipe', 'equipe_fiche', 'equipe_absences', 'equipe_chiffre', 'equipe_horaire'] as $f) { require __DIR__ . '/../../src/' . $f . '.php'; }

$R = eqhSemaine(4, $D['du'], $D['absents'], $D['auj'], $D['fermes'] ?? []);
if ($D['quoi'] === 'resume') { $R = eqhAssistant(['horaire' => ['demande' => 'oui', 'semaine' => $D['du']]], ['id' => 'recruteur'], 4, $D['auj']); }
unset($R['_plan']);
echo json_encode($R, JSON_UNESCAPED_UNICODE);
