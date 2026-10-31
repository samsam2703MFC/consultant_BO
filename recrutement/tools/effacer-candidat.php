<?php
/**
 * Effacer un candidat de TEST par son adresse e-mail, depuis GitHub (client, 31 oct.
 * 2026 : « effacer tous les tests avec <son adresse> »). Envoyé au serveur par le
 * workflow « Effacer un candidat (test) » (stdin, aucun fichier déposé) :
 *   php /dev/stdin <adresse> [simulation|effacer]
 *
 * C'est LE MÊME effacement que le bouton « 🗑 Effacer ce candidat (RGPD) » de la
 * fiche — `candidat_effacement()` de l'API du CRM, chargée ici en bibliothèque
 * (CRM_CLI_LIB=1 : index.php rend ses fonctions sans router). Toutes les fiches qui
 * portent l'adresse partent, avec leur parcours (fil, documents, rendez-vous,
 * countdown, questionnaires…) ; une fiche HOMONYME qui ne porte pas l'adresse est
 * nommée et gardée — ce qui n'est rattaché qu'au nom reste alors. Sans « effacer »,
 * simulation seule : rien n'est écrit. Une autre adresse que celle demandée n'est
 * jamais affichée en entier (journaux GitHub).
 */
$email = strtolower(trim((string) ($argv[1] ?? '')));
$appliquer = strtolower(trim((string) ($argv[2] ?? ''))) === 'effacer';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { echo "Adresse e-mail invalide.\n"; exit(1); }

$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
if (!is_file("$api/index.php")) { echo "API du CRM introuvable ($api).\n"; exit(1); }
putenv('CRM_CLI_LIB=1');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/cli';
require "$api/index.php";
if (!function_exists('candidat_effacement')) { echo "index.php n'a pas rendu ses fonctions (garde CRM_CLI_LIB absente : CRM pas encore déployé ?).\n"; exit(1); }
$pdo = db();
$masque = static function (?string $e): string {
    $e = strtolower(trim((string) $e));
    if ($e === '') return '(sans adresse)';
    [$u, $d] = array_pad(explode('@', $e, 2), 2, '');
    return mb_substr($u, 0, 2) . '***@' . $d;
};

echo "Adresse : $email\n";
echo 'Mode    : ' . ($appliquer ? 'EFFACER' : 'simulation (rien n\'est écrit)') . "\n\n";

// 1. Les fiches qui portent l'adresse.
$st = $pdo->prepare('SELECT id, name, email, stage_idx, closed, created_at FROM crm_candidates WHERE LOWER(TRIM(email)) = ? ORDER BY id');
$st->execute([$email]);
$fiches = $st->fetchAll(PDO::FETCH_ASSOC);
if (!$fiches) { echo "Aucune fiche ne porte cette adresse : rien à effacer.\n"; exit(0); }
echo count($fiches) . " fiche(s) :\n";
foreach ($fiches as $f) {
    echo sprintf("  · #%d %s — étape %d%s — créée le %s\n", $f['id'], $f['name'], (int) $f['stage_idx'] + 1, (int) $f['closed'] ? ' (parcours arrêté)' : '', substr((string) $f['created_at'], 0, 10));
}

// 2. Homonymes qui ne portent PAS l'adresse : gardés, et ce qui n'est rattaché qu'au nom reste.
$noms = array_values(array_unique(array_map(fn ($f) => trim((string) $f['name']), $fiches)));
$homonymes = [];
foreach ($noms as $n) {
    if ($n === '') continue;
    $q = $pdo->prepare("SELECT id, email, stage_idx, closed FROM crm_candidates WHERE name = ? AND (email IS NULL OR LOWER(TRIM(email)) <> ?) ORDER BY id");
    $q->execute([$n, $email]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $h) $homonymes[] = ['nom' => $n] + $h;
}
if ($homonymes) {
    echo "\n⚠ Homonymes qui ne portent pas l'adresse (GARDÉS ; documents, rappels, rendez-vous, countdown rattachés à ce nom restent) :\n";
    foreach ($homonymes as $h) echo sprintf("  · #%d %s — %s — étape %d%s\n", $h['id'], $h['nom'], $masque($h['email']), (int) $h['stage_idx'] + 1, (int) $h['closed'] ? ' (arrêté)' : '');
}

// 3. Simulation : la règle de la fiche.
$sim = candidat_effacement($email, '', false);
if (!empty($sim['blocages'])) {
    echo "\n⛔ Bloqué :\n";
    foreach ($sim['blocages'] as $b) echo "  · $b\n";
    exit(2);
}
if (empty($sim['ok'])) { echo "\nSimulation impossible : " . ($sim['message'] ?? $sim['error'] ?? '?') . "\n"; exit(3); }
echo "\nCe qui part :\n";
foreach (($sim['efface'] ?? []) as $k => $n) echo sprintf("  %-70s %5d\n", $k, $n);
if (!$sim['efface']) echo "  (la fiche seule)\n";
if (!$appliquer) {
    echo "\nSIMULATION — rien n'a été effacé. Relancez le workflow en mode « effacer » pour appliquer.\n";
    exit(0);
}

// 4. Écriture.
$r = candidat_effacement($email, '', true);
if (empty($r['ok']) || empty($r['applique'])) { echo "\nÉchec : " . ($r['message'] ?? $r['error'] ?? '?') . " — rien n'a été modifié.\n"; exit(3); }
echo "\n✓ Effacé (révision d'état " . ($r['rev'] ?? '?') . ").\n";
if (!empty($r['manuel'])) {
    echo "\nReste à la main, s'il y a lieu :\n";
    foreach ($r['manuel'] as $m) echo "  · $m\n";
}
exit(0);
