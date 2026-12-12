<?php
/**
 * Effacer tout ce qui concerne le DIP d'un candidat, depuis GitHub (client, 5 nov. 2026 : « j'y arrive
 * pas, effacer tout ce qui concerne le DIP de <candidate> ») — LA MÊME règle que le bouton de la fiche
 * « ↩ Remettre le dossier au DIP » → « Depuis le DIP » : `candidat_remise_dip($nom, true, …)` de l'API
 * du CRM (documents du DIP et de ses annexes, pièces DocuSign et scan de remise, documents d'après le DIP,
 * valeurs retenues, countdown et PIN, envois DocuSign notés), puis ce que l'écran fait ensuite : étape
 * ramenée au DIP si le dossier est plus loin, dates d'étape et cases cochées du DIP et après retirées,
 * note « Dossier remis au DIP » au fil — sous le verrou de `write_state` (state_rev + 1 : un onglet
 * ouvert recharge au lieu de réécrire l'ancienne étape). Rien n'est envoyé au candidat.
 *   php /dev/stdin <recherche dans le nom> [simulation|effacer]
 * La recherche doit désigner UNE fiche (sinon rien). Les journaux GitHub ne montrent que le prénom et
 * l'initiale du nom.
 */
$cherche = trim((string) ($argv[1] ?? ''));
$appliquer = strtolower(trim((string) ($argv[2] ?? ''))) === 'effacer';
if (mb_strlen($cherche) < 3) { echo "Recherche trop courte.\n"; exit(1); }

$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
if (!is_file("$api/index.php")) { echo "API du CRM introuvable ($api).\n"; exit(1); }
putenv('CRM_CLI_LIB=1');
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/cli';
require "$api/index.php";
if (!function_exists('candidat_remise_dip')) { echo "candidat_remise_dip introuvable.\n"; exit(1); }
$pdo = db();
$court = static function (string $n): string {
    $p = preg_split('/\s+/u', trim($n)) ?: [];
    $out = $p[0] ?? '';
    for ($i = 1; $i < count($p); $i++) $out .= ' ' . mb_substr($p[$i], 0, 1) . '.';
    return $out;
};

echo 'Mode : ' . ($appliquer ? 'EFFACER' : 'simulation (rien n\'est écrit)') . "\n";
$st = $pdo->prepare('SELECT id, name, stage_idx, closed, stage_dates, jalons_etat FROM crm_candidates WHERE LOWER(name) LIKE ? ORDER BY id');
$st->execute(['%' . mb_strtolower($cherche) . '%']);
$fiches = $st->fetchAll();
echo count($fiches) . " fiche(s) trouvée(s)\n";
foreach ($fiches as $f) echo '  · #' . $f['id'] . ' ' . $court((string) $f['name']) . ' — étape ' . ((int) $f['stage_idx'] + 1) . ((int) $f['closed'] ? ' (arrêté)' : '') . "\n";
if (count($fiches) !== 1) { echo "Il faut UNE fiche : rien n'est fait.\n"; exit(1); }
$f = $fiches[0];
$nom = (string) $f['name'];

$b = candidat_remise_dip($nom, true, $appliquer);
if (empty($b['ok'])) { echo '⚠ ' . ($b['message'] ?? $b['error'] ?? 'refus') . "\n"; exit(1); }
$etapes = array_map('strval', $pdo->query('SELECT name FROM crm_stages ORDER BY position')->fetchAll(PDO::FETCH_COLUMN));
$debut = (int) $b['dip'];
$avant = (int) $f['stage_idx'];
$recule = $avant > (int) $b['cible'];
$dates = json_decode((string) ($f['stage_dates'] ?? ''), true) ?: [];
$jalons = json_decode((string) ($f['jalons_etat'] ?? ''), true) ?: [];
$nbDates = count(array_filter(array_keys($dates), fn ($k) => (int) $k >= $debut));
$nbCases = 0;
foreach ($jalons as $k => $v) if ((int) $k >= $debut && is_array($v)) $nbCases += count($v);

echo "\nÉtape DIP : " . ($debut + 1) . ' · ' . $b['etapeDip'] . "\n";
echo 'Documents qui partent : ' . count($b['documents']) . ' (gardés : ' . (int) $b['documentsGardes'] . ")\n";
foreach ($b['documents'] as $d) echo '  · #' . $d['id'] . ' ' . preg_replace('/\s—\s.*$/u', '', (string) $d['nom']) . ' · ' . $d['etape'] . ' · ' . $d['le'] . "\n";
echo 'Valeurs retenues qui partent : ' . count($b['valeurs']) . "\n";
echo 'Countdown : ' . ($b['countdown'] ? ('oui, ' . $b['countdown']['points'] . ' points, ' . $b['countdown']['appareils'] . ' appareil(s)') : 'aucun') . "\n";
echo 'Envois DocuSign notés : ' . count($b['docusign']) . "\n";
echo 'Étape : ' . ($recule ? ($avant + 1) . ' → ' . ((int) $b['cible'] + 1) : 'inchangée (' . ($avant + 1) . ')') . "\n";
echo "Dates d'étape retirées : $nbDates · cases cochées retirées : $nbCases\n";
foreach ($b['reste'] as $r) echo '  Reste : ' . $r . "\n";

if (!$appliquer) { echo "\nSimulation : rien n'a été écrit.\n"; exit(0); }

// Ce que l'écran fait après le serveur : étape, dates, cases, note au fil — sous le verrou de write_state.
foreach (array_keys($dates) as $k) if ((int) $k >= $debut) unset($dates[$k]);
foreach (array_keys($jalons) as $k) if ((int) $k >= $debut) unset($jalons[$k]);
$parts = array_filter([
    $b['documents'] ? count($b['documents']) . ' document(s)' : '',
    $b['valeurs'] ? count($b['valeurs']) . ' valeur(s) retenue(s)' : '',
    $b['countdown'] ? 'le countdown et son code PIN' : '',
    $b['docusign'] ? count($b['docusign']) . ' envoi(s) DocuSign noté(s)' : '',
]);
$texte = ($recule ? "Le dossier était à l'étape " . ($avant + 1) . ' · ' . ($etapes[$avant] ?? '') . " ; il revient à l'étape " . ((int) $b['cible'] + 1) . ' · ' . ($etapes[(int) $b['cible']] ?? '') . '. ' : '')
    . ($parts ? 'Retirés : ' . implode(', ', $parts) . '. ' : '') . "Fait depuis le serveur à la demande du client. Rien n'a été envoyé au candidat.";
$pdo->beginTransaction();
try {
    $lock = $pdo->prepare('SELECT svalue FROM crm_settings WHERE skey = ? FOR UPDATE');
    $lock->execute(['state_rev']);
    $set = 'stage_dates = ?, jalons_etat = ?, last_activity_at = NOW()' . ($recule ? ', stage_idx = ?, stage_changed_at = NOW(), waiting = 0' : '');
    $val = [json_encode($dates ?: new stdClass()), json_encode($jalons ?: new stdClass())];
    if ($recule) $val[] = (int) $b['cible'];
    $val[] = (int) $f['id'];
    $pdo->prepare("UPDATE crm_candidates SET $set WHERE id = ?")->execute($val);
    $pdo->prepare("INSERT INTO crm_messages (prospect, direction, channel, subject, body, status, tags, created_by)
                   VALUES (?, 'sortant', 'note', ?, ?, 'envoye', ?, 'Serveur')")
        ->execute([$nom, 'Dossier remis au DIP (depuis le DIP)', $texte, "Retour d'étape"]);
    $pdo->exec("UPDATE crm_settings SET svalue = CAST(svalue AS UNSIGNED) + 1 WHERE skey = 'state_rev'");
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo '⚠ Documents retirés, mais étape / note non écrites : ' . $e->getMessage() . "\n"; exit(1);
}
echo "\n✓ Fait : le DIP et tout ce qui en dépend sont effacés. Le DIP peut être régénéré.\n";
