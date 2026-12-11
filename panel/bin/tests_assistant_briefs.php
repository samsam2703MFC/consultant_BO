#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des routes, sans en-têtes déjà partis

/**
 * Tests de « Mes modèles » de brief d'un magasin (src/assistant_briefs.php, 10/12/2026) — sans base ni réseau : une
 * table en mémoire à la place de `panel_aia_brief`.
 *
 *   php panel/bin/tests_assistant_briefs.php
 *
 * On vérifie : un magasin ne lit et ne supprime que les siens, le brief est relu (rien d'autre n'est gardé), un nom est
 * exigé, douze au plus, les routes sont branchées.
 */
final class Db
{
    public static array $t = [];
    public static int $n = 0;
    public static function rows(string $sql, array $a = []): array
    {
        $r = array_values(array_filter(self::$t, static fn ($x) => (int) $x['shop_id'] === (int) $a[0]));
        usort($r, static fn ($x, $y) => $y['id'] <=> $x['id']);
        return $r;
    }
    public static function row(string $sql, array $a = []): ?array
    {
        return ['n' => count(self::rows($sql, $a))];
    }
    public static function exec(string $sql, array $a = []): int
    {
        if (str_starts_with($sql, 'CREATE TABLE')) { return 0; }
        if (str_starts_with($sql, 'INSERT INTO panel_aia_brief')) {
            $id = ++self::$n;
            self::$t[$id] = ['id' => $id, 'shop_id' => $a[0], 'nom' => $a[1], 'brief' => $a[2], 'cree_le' => '2026-12-10 09:00:00'];
            return 1;
        }
        if (str_starts_with($sql, 'DELETE FROM panel_aia_brief')) {
            $x = self::$t[(int) $a[0]] ?? null;
            if ($x === null || (int) $x['shop_id'] !== (int) $a[1]) { return 0; }
            unset(self::$t[(int) $a[0]]);
            return 1;
        }
        throw new RuntimeException('requête inattendue : ' . $sql);
    }
}
$BODY = [];
function body(): array { global $BODY; return $BODY; }
function dsAdresseSocial(): string { return ''; }
function erpCle(string $k): string { return ''; }
function cmAppel(string $url, string $methode, ?array $corps, string $jeton, int $delai = 25): array { throw new RuntimeException('aucun appel au Marketing'); }

require __DIR__ . '/../src/assistant_posts.php';
require __DIR__ . '/../src/assistant_briefs.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function route(callable $f, array $corps = [], array $get = []): array
{
    global $BODY; $BODY = $corps; $_GET = $get; http_response_code(200);
    $r = $f();
    return [http_response_code(), $r];
}

echo "Mes modèles\n";
[$code, $r] = route('ep_assistant_posts_briefs', [], ['shop' => '4']);
verifie('aucun modèle au départ', $code === 200 && $r === ['briefs' => []], json_encode($r));
[$code, $r] = route('wr_assistant_posts_briefs', ['shop' => 4, 'action' => 'enregistrer', 'nom' => "  Mes   bûches\n de Noël ",
    'brief' => ['but' => 'gamme', 'produits' => ['p1', '<b>'], 'prix' => false, 'semaines' => 2, 'rythme' => 3, 'styles' => ['selection', 'story'], 'secret' => 'x']]);
$b = $r['briefs'][0] ?? [];
verifie('enregistrer : le nom nettoyé, le brief relu (rien d’inconnu), la date', $code === 200 && count($r['briefs']) === 1 && $b['nom'] === 'Mes bûches de Noël'
    && $b['brief'] === ['but' => 'gamme', 'produits' => ['p1'], 'prix' => false, 'promo' => 'non', 'promoId' => null, 'promoNom' => null, 'remise' => null, 'offre' => null, 'semaines' => 2, 'rythme' => 3, 'styles' => ['selection']]
    && $b['le'] === '2026-12-10' && !str_contains(Db::$t[1]['brief'], 'secret'), json_encode($r));
[$c1, $r1] = route('wr_assistant_posts_briefs', ['shop' => 4, 'action' => 'enregistrer', 'nom' => '   ', 'brief' => ['but' => 'venir']]);
[$c2, $r2] = route('wr_assistant_posts_briefs', ['shop' => 4, 'action' => 'enregistrer', 'nom' => 'X', 'brief' => ['but' => 'tout']]);
[$c3] = route('wr_assistant_posts_briefs', ['shop' => 4, 'action' => 'modifier']);
[$c4] = route('wr_assistant_posts_briefs', ['shop' => 'x', 'action' => 'enregistrer', 'nom' => 'X', 'brief' => ['but' => 'venir']]);
verifie('sans nom, sans but connu, une action inconnue, sans magasin : 422, rien n’est gardé', $c1 === 422 && str_contains($r1['error'], 'nom') && $c2 === 422 && $c3 === 422 && $c4 === 422 && count(Db::$t) === 1,
    json_encode([$c1, $c2, $c3, $c4]));
[$code, $r] = route('ep_assistant_posts_briefs', [], ['shop' => '5']);
verifie('un autre magasin ne voit pas les modèles du premier', $r === ['briefs' => []]);
[$code, $r] = route('wr_assistant_posts_briefs', ['shop' => 5, 'action' => 'supprimer', 'id' => 1]);
verifie('ni ne les supprime (404)', $code === 404 && isset(Db::$t[1]));
for ($i = 2; $i <= 12; $i++) { route('wr_assistant_posts_briefs', ['shop' => 4, 'action' => 'enregistrer', 'nom' => "M$i", 'brief' => ['but' => 'venir']]); }
[$code, $r] = route('wr_assistant_posts_briefs', ['shop' => 4, 'action' => 'enregistrer', 'nom' => 'Treizième', 'brief' => ['but' => 'venir']]);
verifie('douze au plus : le treizième est refusé (409)', $code === 409 && count(Db::$t) === 12, json_encode($r));
[$code, $r] = route('ep_assistant_posts_briefs', [], ['shop' => '4']);
verifie('le plus récent d’abord', $r['briefs'][0]['nom'] === 'M12' && end($r['briefs'])['nom'] === 'Mes bûches de Noël');
[$code, $r] = route('wr_assistant_posts_briefs', ['shop' => 4, 'action' => 'supprimer', 'id' => '1']);
verifie('supprimer le sien : la liste revient sans lui', $code === 200 && count($r['briefs']) === 11 && !isset(Db::$t[1]));
Db::$t[99] = ['id' => 99, 'shop_id' => 4, 'nom' => 'abîmé', 'brief' => '{"but":"?"}', 'cree_le' => '2026-12-01 00:00:00'];
[$code, $r] = route('ep_assistant_posts_briefs', [], ['shop' => '4']);
verifie('une ligne illisible n’est pas montrée', !in_array('abîmé', array_column($r['briefs'], 'nom'), true));

echo "Les routes\n";
$idx = (string) file_get_contents(__DIR__ . '/../../shared/public/api/index.php');
verifie('GET et POST /assistant/magasin/posts/briefs sont branchés', str_contains($idx, "'/assistant/magasin/posts/briefs'   => ep_assistant_posts_briefs()")
    && str_contains($idx, "\$path === '/assistant/magasin/posts/briefs') { return wr_assistant_posts_briefs(); }"));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
