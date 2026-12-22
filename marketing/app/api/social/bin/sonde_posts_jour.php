<?php
declare(strict_types=1);

/**
 * Sonde (lecture seule) : les posts qu'une Page Facebook a publiés un jour donné (22/12/2026, Sam : « récupérer les posts de
 * dimanche de Atelier by Harmonie »). Lancée sur le serveur par .github/workflows/sonde-posts-jour.yml, sur la copie déployée
 * de l'API Social : des GET à Meta seulement, rien n'est écrit (pas de socInstall). Les journaux du dépôt sont publics : il
 * n'en sort que des posts publiés et visibles, jamais un brouillon, un post programmé ou masqué, ni un jeton.
 *
 *   php sonde_posts_jour.php <dossier de l'API Social> <AAAA-MM-JJ> <nom de la Page, expression régulière>
 */
[, $dir, $jour, $nom] = $argv + [null, '/var/www/social', '', 'harmonie|sombreffe'];
require rtrim($dir, '/') . '/src/api.php';

$sur = static fn (string $m): string => (string) preg_replace('/(access_token=|EAA)[^\s&"]+/', '$1***', $m);
$tz = new DateTimeZone('Europe/Brussels');
$de = DateTimeImmutable::createFromFormat('!Y-m-d', $jour, $tz);
if (!$de) { echo "Jour illisible\n"; exit(2); }
$a = $de->modify('+1 day');

try {
    $toutes = Meta::pageTokens();
    $pages = array_filter($toutes, static fn ($p) => preg_match('~' . $nom . '~iu', $p['name']) === 1);
    echo count($toutes) . ' Page(s) accessibles, ' . count($pages) . " retenue(s)\n";
    if (!$pages) { exit(3); }
    $champs = 'id,message,created_time,permalink_url,full_picture,status_type,is_published,is_hidden';
    foreach ($pages as $id => $p) {
        echo "\n== {$p['name']} ($id) · " . $de->format('d/m/Y') . " ==\n";
        $posts = null;
        foreach ([$champs . ',attachments{media_type,media,subattachments.limit(20){media_type,media}}', $champs] as $f) {
            try {
                $posts = (array) (Meta::call('GET', $id . '/published_posts', ['fields' => $f, 'since' => $de->getTimestamp(), 'until' => $a->getTimestamp(), 'limit' => 100], $p['token'])['data'] ?? []);
                break;
            } catch (MetaError $e) { echo '  refus : ' . $sur($e->getMessage()) . "\n"; }
        }
        if ($posts === null) { continue; }
        $n = 0;
        foreach (array_reverse($posts) as $x) {
            $t = (new DateTimeImmutable((string) $x['created_time']))->setTimezone($tz);
            if ($t < $de || $t >= $a || empty($x['is_published']) || !empty($x['is_hidden'])) { continue; }
            $n++;
            echo "\n--- Post $n · " . $t->format('d/m/Y H:i') . ' · ' . ($x['status_type'] ?? '?') . ' · ' . $x['id'] . "\n" . ($x['permalink_url'] ?? '') . "\n" . ($x['message'] ?? '(sans texte)') . "\n";
            $im = [];
            foreach ((array) ($x['attachments']['data'] ?? []) as $at) {
                foreach ((array) ($at['subattachments']['data'] ?? [$at]) as $m) {
                    if (!empty($m['media']['image']['src'])) { $im[] = [(string) ($m['media_type'] ?? '?'), (string) $m['media']['image']['src']]; }
                }
            }
            if (!$im && !empty($x['full_picture'])) { $im[] = ['image', (string) $x['full_picture']]; }
            foreach ($im as $i => [$type, $url]) { echo "MEDIA post$n-" . ($i + 1) . " $type $url\n"; }
        }
        echo "\n$n post(s) publié(s) ce jour-là\n";
    }
} catch (Throwable $e) { echo 'Meta : ' . $sur($e->getMessage()) . "\n"; exit(1); }
