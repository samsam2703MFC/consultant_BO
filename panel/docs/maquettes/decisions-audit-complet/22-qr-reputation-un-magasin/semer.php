<?php
// Décision 22 de l'audit complet : la réputation FICTIVE de la base de TEST (quatre magasins fictifs, trois fiches Google,
// 30 avis par fiche). Refuse toute base qui n'est pas une base de TEST (cockpit_test…).   php semer.php <base>
declare(strict_types=1);
$base = $argv[1] ?? '';
if (preg_match('/^cockpit_test(_[a-z0-9]+)?$/', $base) !== 1) { fwrite(STDERR, "base de TEST attendue (cockpit_test…)\n"); exit(1); }
$pdo = new PDO("mysql:host=127.0.0.1;dbname=$base;charset=utf8mb4", 'banc', 'banc', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$M = [['2', 'B2', 'L’Atelier by Exemplebourg', 'Exemplebourg'], ['3', 'B3', 'L’Atelier by Exempleville', 'Exempleville'],
      ['4', 'B4', 'L’Atelier by Autreville', 'Autreville'], ['5', 'B5', 'L’Atelier by Villefictive', 'Villefictive']];
$pdo->exec('DELETE FROM mar_avis'); $pdo->exec('DELETE FROM mar_avis_fiche');
$s = $pdo->prepare('INSERT INTO ceo_shop (id, code, name, franchisee, zone, status) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name), zone = VALUES(zone), status = VALUES(status)');
foreach ($M as [$id, $code, $nom, $ville]) { $s->execute([$id, $code, $nom, 'Franchisé fictif', $ville, 'Ouvert']); }
$f = $pdo->prepare('INSERT INTO mar_avis_fiche (shop_id, place_id, profile_url, rating_avg, rating_count, synced_at) VALUES (?, ?, ?, ?, ?, ?)');
$F = ['2' => ['ChIJbancFictif0000000002', 'https://maps.google.com/?cid=1234567890123456782&g_mp=suivi', 4.4, 96],
      '3' => ['ChIJbancFictif0000000003', 'https://maps.google.com/?cid=1234567890123456789&g_mp=suivi', 4.6, 128],
      '4' => ['ChIJbancFictif0000000004', 'https://maps.google.com/?cid=1234567890123456784&g_mp=suivi', 4.2, 61]];   // le 5 : pas de fiche
foreach ($F as $id => [$p, $u, $n, $c]) { $f->execute([$id, $p, $u, $n, $c, '2026-12-04 06:00:00']); }
$a = $pdo->prepare('INSERT INTO mar_avis (shop_id, source, external_id, author, rating, comment, reviewed_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
foreach (array_keys($F) as $id) {
    for ($i = 1; $i <= 30; $i++) {
        $a->execute([$id, 'google', "fictif-$id-$i", "Client fictif $i", 3 + ($i % 3), 'Avis fictif du banc.', date('Y-m-d H:i:s', strtotime("2026-12-01 10:00:00 -$i days"))]);
    }
}
echo json_encode(['base' => $base, 'magasins' => (int) $pdo->query('SELECT COUNT(*) FROM ceo_shop')->fetchColumn(), 'fiches' => (int) $pdo->query('SELECT COUNT(*) FROM mar_avis_fiche')->fetchColumn(), 'avis' => (int) $pdo->query('SELECT COUNT(*) FROM mar_avis')->fetchColumn()]), "\n";
