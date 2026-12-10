<?php
declare(strict_types=1);
/* Les types de visite et les profils tels que le code les livre (vcTypes, vcProfils), sans base : un réglage vide, des
 * magasins et des consultants de remplacement. Sortie JSON, lue par generer.js.   php defauts.php */
final class Db
{
    public static function rows(string $q, array $a = []): array { return []; }
    public static function row(string $q, array $a = []): ?array { return null; }
    public static function exec(string $q, array $a = []): int { return 0; }
}
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return []; }
function ep_stores(): array { return []; }
function ep_consultants(): array { return []; }
function journalAdd(string $actor, string $kind, ?string $project, string $message): void {}
$racine = __DIR__ . '/../../../src/';
require $racine . 'visites.php';
require $racine . 'visites_questions.php';
require $racine . 'visites_cadre.php';
echo json_encode(['types' => vcTypes(), 'profils' => vcProfils(), 'modulesStandard' => VI_MODULES], JSON_UNESCAPED_UNICODE);
