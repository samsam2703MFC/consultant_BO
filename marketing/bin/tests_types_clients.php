#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests de GET /fidelite/types-clients (marketing/src/fidelite_profils.php, 10/12/2026) — sans base, sans réseau.
 *
 *   php marketing/bin/tests_types_clients.php
 *
 * La route que le Marketing lit pour la cible « Particuliers » d'une campagne : les profils actifs (Fidélité › Profils
 * clients) puis « À risque » et « Endormis ». La base est une doublure qui rend les profils de départ et des tickets
 * identifiés de deux magasins ; on vérifie les clés, l'ordre, les couleurs, et qui compte dans quel type.
 */

// --- doublures : pas de base, pas de réseau ------------------------------------------------
$J = static fn (int $avant): string => date('Y-m-d', strtotime('-' . $avant . ' days'));
$TICKETS = [];
$ajoute = static function (int $shop, int $client, array $jours) use (&$TICKETS, $J): void {
    foreach ($jours as $d) { $TICKETS[] = ['shop_id' => $shop, 'client_id' => $client, 'jour' => $J($d), 'quand' => $J($d) . ' 09:00:00', 'montant' => '5.00', 'commande' => 0, 'familles' => null]; }
};
$ajoute(2, 1, range(0, 12));             // 13 passages dans la fenêtre : Fanbase
$ajoute(4, 1, [0]);                       // le même client, une fois ailleurs : Occasionnel là-bas
$ajoute(2, 2, [30, 33, 36, 39, 42, 45]); // 6 passages en 90 jours, plus vu depuis 30 jours : À risque (et Découverte)
$ajoute(4, 3, [60]);                      // plus vu depuis 60 jours : Endormis (et Découverte)
$ajoute(4, 4, [2, 12]);                   // 2 passages dans la fenêtre : Régulier

final class Db
{
    public static function exec(string $sql, array $a = []): int { return 0; }
    public static function row(string $sql, array $a = []): ?array
    {
        if (str_contains($sql, 'mar_fid_profil')) { return ['n' => 6]; }
        if (str_contains($sql, 'information_schema')) { return ['n' => 1]; }
        if (str_contains($sql, 'mar_fid_jour')) { return ['t' => 0, 'i' => 0, 'j' => 0]; }
        return ['n' => 0];
    }
    public static function rows(string $sql, array $a = []): array
    {
        global $TICKETS;
        if (str_contains($sql, 'FROM mar_fid_profil')) {
            $out = [];
            foreach (FP_DEFAUTS as $i => [$nom, $n, $u, $c]) { $out[] = ['id' => $i + 1, 'nom' => $nom, 'n' => $n, 'unite' => $u, 'couleur' => $c, 'actif' => 1, 'updated_at' => '2026-11-12 10:00:00', 'updated_by' => 'test']; }
            return $out;
        }
        if (str_contains($sql, 'FROM mar_fid_ticket')) {
            [$sid, $du, $au] = $a;
            return array_values(array_filter($TICKETS, static fn ($t) => $t['shop_id'] === $sid && $t['jour'] >= $du && $t['jour'] <= $au));
        }
        return [];
    }
}
function setting(string $k, mixed $d = null): mixed { return $k === 'fidFamillesRegle' ? 2 : $d; }
function fidMagasins(): array { return [['id' => '2', 'nom' => 'Corbais'], ['id' => '4', 'nom' => 'Halle']]; }

require __DIR__ . '/../src/fidelite_profils.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, $detail = null): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== null ? ' — ' . json_encode($detail, JSON_UNESCAPED_UNICODE) : '') . "\n"; }
}

$r = ep_fidelite_types_clients();
$par = array_column($r['types'], null, 'cle');
verifie('les six profils, du plus fidèle au profil de base, puis À risque et Endormis',
    array_column($r['types'], 'cle') === ['fanbase', 'fidele', 'hebdo', 'regulier', 'occasionnel', 'decouverte', 'a-risque', 'endormis'], array_column($r['types'], 'cle'));
verifie('nom, couleur et famille de chaque type', $par['fidele']['nom'] === 'Fidèle' && $par['fidele']['couleur'] === '#B03048'
    && $par['fanbase']['famille'] === 'profil' && $par['a-risque']['famille'] === 'recence' && $par['endormis']['couleur'] === '#5c5852', $par['fidele']);
verifie('la condition de chaque profil, en clair', $par['fanbase']['condition'] === '3 fois par semaine ou plus' && str_starts_with($par['decouverte']['condition'], 'moins d’'), [$par['fanbase']['condition'], $par['decouverte']['condition']]);
verifie('qui compte où : Fanbase 1, Régulier 1, Occasionnel 1, Découverte 2 (un client vu dans deux magasins compte dans chaque type où il est)',
    $par['fanbase']['clients'] === 1 && $par['regulier']['clients'] === 1 && $par['occasionnel']['clients'] === 1 && $par['decouverte']['clients'] === 2 && $par['fidele']['clients'] === 0,
    array_column($r['types'], 'clients', 'cle'));
verifie('À risque : 2 passages par mois et plus, plus vu depuis 21 à 45 jours ; Endormis : plus de 45 jours',
    $par['a-risque']['clients'] === 1 && $par['endormis']['clients'] === 1, [$par['a-risque']['clients'], $par['endormis']['clients']]);
verifie('les clients distincts, la fenêtre et la mémoire', $r['clients'] === 4 && $r['fenetre'] === 30 && $r['memoire'] === 90, [$r['clients'], $r['fenetre'], $r['memoire']]);
verifie('la clé d\'un profil : son nom sans accent', fpCle('Fidèle') === 'fidele' && fpCle('Client d’or') === 'client-d-or' && fpCle(' ') === 'profil');
verifie('ni nom ni coordonnée de client dans la réponse', !str_contains(json_encode($r), 'Corbais') && !isset($r['types'][0]['liste']));

echo "\n$ok réussis, $ko échoués\n";
exit($ko === 0 ? 0 : 1);
