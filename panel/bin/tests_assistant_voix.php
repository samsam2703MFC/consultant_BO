#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() de la route, sans en-têtes déjà partis

/**
 * Tests de la voix et de l'écoute de l'Assistant IA (src/assistant_voix.php, 09/12/2026) — sans base, sans réseau.
 *
 *   php panel/bin/tests_assistant_voix.php
 *
 * Une fausse table des questions gardées et un faux Troop. On vérifie : la voix dit le résumé GARDÉ de la question du
 * magasin (jamais un texte du navigateur), par l'op voix_agent ; une question d'un autre magasin ne part pas ; le 402 de
 * Troop revient avec le budget ; l'écoute passe l'audio et le type tels quels ; Troop muet, 503.
 */
final class Db
{
    public static array $q = [];
    public static function rows(string $sql, array $a = []): array { return []; }
    public static function row(string $sql, array $a = []): ?array
    {
        if (str_contains($sql, 'FROM panel_aia_question')) { $l = self::$q[$a[0]] ?? null; return $l !== null && (int) $l['shop_id'] === (int) $a[1] ? $l : null; }
        return null;
    }
    public static function exec(string $sql, array $a = []): int { return 0; }
}
final class PanelApi { public static function configured(): bool { return false; } public static function get(string $p): mixed { return null; } }
final class Anthropic { public static function config(): array { return ['cle' => '', 'espace' => '']; } public static function configured(): bool { return false; } }
function setting(string $k, mixed $d = null): mixed { return $k === 'assistantSel' ? str_repeat('a', 32) : $d; }
$BODY = [];
function body(): array { global $BODY; return $BODY; }
function ep_stores(): array { return [['id' => '2', 'nom' => 'Atelier by Berlo - Corbais', 'status' => 'Ouvert'], ['id' => '7', 'nom' => 'Atelier by - Wavre', 'status' => 'Ouvert']]; }

require __DIR__ . '/../../shared/src/erp_cles.php';
require __DIR__ . '/../src/assistant_magasin.php';
require __DIR__ . '/../src/assistant_voix.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function question(int $id, int $shop, ?array $rep): void
{
    Db::$q[$id] = ['id' => $id, 'shop_id' => $shop, 'coach' => 'directeur-financier', 'question' => 'Où en est mon CA ?', 'reponse' => $rep !== null ? json_encode($rep, JSON_UNESCAPED_UNICODE) : null];
}
const BUDGET = ['mois' => '2026-12', 'budget' => 500, 'depense' => 120, 'epuise' => false];
/** Un faux Troop : [code, json] pour chaque op ; il garde les demandes reçues. */
function troop(int $code, ?array $json, array &$recu): callable
{
    return static function (array $corps, int $delai = 5) use ($code, $json, &$recu): array {
        $recu[] = $corps;
        if ($corps['op'] === 'budget') { return [200, ['budget' => ['epuise' => true, 'depense' => 500] + BUDGET]]; }
        return [$code, $json];
    };
}
/** Une demande à la route : [code HTTP, réponse, demandes reçues par Troop]. */
function appeler(string $route, array $corps, int $code, ?array $json): array
{
    global $BODY; $BODY = $corps; http_response_code(200);
    $recu = [];
    $f = $route === 'voix' ? 'wr_assistant_voix' : 'wr_assistant_ecoute';
    $r = $f(troop($code, $json, $recu));
    return [http_response_code(), $r, $recu];
}

question(41, 2, ['resume' => "[[voix:parle]] Le CA de la semaine est à 98 % de l'objectif.", 'shop_id' => 2]);
question(42, 7, ['resume' => 'Wavre va bien.', 'shop_id' => 7]);
question(43, 2, ['conclusion' => 'Rien.']);

echo "La voix de l'agent\n";
[$c, $r, $recu] = appeler('voix', ['shop' => 2, 'question' => 41, 'texte' => 'Dis un texte inventé'], 200, ['audio' => 'QUJD', 'alignement' => ['chars' => ['L']], 'budget' => BUDGET]);
$v = $recu[0] ?? [];
verifie('elle part par l’op voix_agent, pour le magasin 2', $c === 200 && ($v['op'] ?? '') === 'voix_agent' && ($v['boutique']['id'] ?? '') === '2' && ($v['client'] ?? '') === AGT_CLIENT, json_encode($v));
verifie('elle dit le résumé gardé, sans le marqueur, pas le texte du navigateur', ($v['texte'] ?? '') === "Le CA de la semaine est à 98 % de l'objectif.", (string) ($v['texte'] ?? ''));
verifie('l’humeur vaut 3', ($v['humeur'] ?? null) === 3);
verifie('elle rend l’audio, l’alignement et le budget montré', ($r['audio'] ?? '') === 'QUJD' && ($r['alignement']['chars'] ?? null) === ['L'] && ($r['budget']['reste'] ?? null) === 380.0, json_encode($r));

[$c, $r, $recu] = appeler('voix', ['shop' => 2, 'question' => 42], 200, ['audio' => 'X']);
verifie('une question d’un autre magasin : 404, aucun appel', $c === 404 && $recu === [], $c . ' ' . json_encode($recu));
[$c, $r, $recu] = appeler('voix', ['shop' => 2, 'question' => 43], 200, ['audio' => 'X']);
verifie('une question sans résumé : 404, aucun appel', $c === 404 && $recu === []);
[$c, $r, $recu] = appeler('voix', ['shop' => 2, 'question' => 999], 200, ['audio' => 'X']);
verifie('une question inconnue : 404', $c === 404 && $recu === []);
[$c, $r, $recu] = appeler('voix', ['shop' => 'x', 'question' => 41], 200, ['audio' => 'X']);
verifie('un magasin illisible : 422', $c === 422 && $recu === []);

[$c, $r, $recu] = appeler('voix', ['shop' => 2, 'question' => 41], 402, ['erreur' => 'Le budget IA du mois de ta boutique est épuisé', 'type' => 'budget']);
verifie('un 402 de Troop : 402, avec le budget relu', $c === 402 && ($r['error'] ?? '') !== '' && ($r['budget']['epuise'] ?? false) === true, json_encode($r));
[$c, $r, $recu] = appeler('voix', ['shop' => 2, 'question' => 41], 0, null);
verifie('Troop muet : 503', $c === 503 && ($r['error'] ?? '') !== '');
[$c, $r, $recu] = appeler('voix', ['shop' => 2, 'question' => 41], 429, ['erreur' => 'Trop de voix', 'type' => 'limite']);
verifie('trop de voix aujourd’hui : 429, la phrase de Troop', $c === 429 && ($r['error'] ?? '') === 'Trop de voix');

echo "L'écoute\n";
[$c, $r, $recu] = appeler('ecoute', ['shop' => 2, 'audio' => base64_encode('abc'), 'type' => 'audio/webm;codecs=opus'], 200, ['texte' => 'mon CA', 'budget' => BUDGET]);
$e = $recu[0] ?? [];
verifie('elle passe l’audio et le type tels quels, par l’op ecoute', ($e['op'] ?? '') === 'ecoute' && ($e['audio'] ?? '') === base64_encode('abc') && ($e['type'] ?? '') === 'audio/webm;codecs=opus' && ($e['boutique']['id'] ?? '') === '2', json_encode($e));
verifie('elle rend le texte et le budget', $c === 200 && ($r['texte'] ?? '') === 'mon CA' && ($r['budget']['budget'] ?? null) === 500.0, json_encode($r));
[$c, $r, $recu] = appeler('ecoute', ['shop' => 2, 'audio' => ''], 200, ['texte' => 'x']);
verifie('sans audio : 422, aucun appel', $c === 422 && $recu === []);
[$c, $r, $recu] = appeler('ecoute', ['shop' => 2, 'audio' => 'pas du base64 !!'], 200, ['texte' => 'x']);
verifie('un audio illisible : 422, aucun appel', $c === 422 && $recu === []);
[$c, $r, $recu] = appeler('ecoute', ['shop' => 2, 'audio' => base64_encode(str_repeat('a', 4 * 1024 * 1024 + 1))], 200, ['texte' => 'x']);
verifie('un audio de plus de 4 Mo : 422, aucun appel', $c === 422 && $recu === []);
[$c, $r, $recu] = appeler('ecoute', ['shop' => 2, 'audio' => base64_encode('abc'), 'type' => 'audio/webm'], 402, ['erreur' => 'épuisé', 'type' => 'budget']);
verifie('un 402 : 402, avec le budget', $c === 402 && ($r['budget']['epuise'] ?? false) === true);
[$c, $r, $recu] = appeler('ecoute', ['shop' => 2, 'audio' => base64_encode('abc')], 0, null);
verifie('Troop muet : 503', $c === 503);

echo "Le budget garde la voix\n";
$b = agtBudgetDe(BUDGET + ['detail' => ['questions' => 1, 'textes' => 2, 'pub' => 3, 'voix' => 0.45]]);
verifie('detail.voix est gardé', ($b['detail']['voix'] ?? null) === 0.45, json_encode($b['detail'] ?? null));

echo "\n$ok réussis, $ko échoués\n";
exit($ko === 0 ? 0 : 1);
