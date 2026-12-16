<?php
declare(strict_types=1);

/**
 * La bascule du Suivi franchisé, côté cockpit (plan 4, 16/12/2026) — envoyé sur stdin par le workflow « Suivi franchisé —
 * bascule (cockpit) » (.github/workflows/suivi-franchise-bascule.yml), lancé dans le dossier du cockpit déployé :
 *
 *   cd /var/www/consulant_bo && php -- <mode> < formation/tools/suivi_franchise/bascule.php
 *
 * Modes (procédure : formation/docs/BASCULE-SUIVI-FRANCHISE.md) :
 *   etat                lecture seule : sf.actif, migration 008, clés des notifications, la dernière reprise (bilan en
 *                       nombres), le nombre de dossiers par statut, les passes quotidiennes du cockpit et les rappels
 *                       posés aujourd'hui (par sorte : j7, j1, matin, retard) ;
 *   reprise-simulation  sf_reprise(false) + sf_reprise_fichiers(false) : le bilan, rien n'est écrit ;
 *   reprise             la même chose en écrivant (le drapeau sf.reprise_2026_12 n'est posé que sans erreur) ;
 *   allumer             sf_activer() (sf.actif = '1'), refusé tant que la reprise n'a jamais abouti sans erreur ; puis l'état ;
 *   eteindre            sf.actif = '0' ; puis l'état.
 * Un mode inconnu ne fait rien. Jamais une donnée personnelle dans la sortie (des nombres et des états : pas un nom,
 * pas une adresse ; une erreur n'est dite que par son code SQLSTATE). Sortie 0 = fait ; 1 = refusé ou en erreur ;
 * 2 = mode inconnu ou dossier du cockpit introuvable. En local (banc) : COCKPIT_DB_* et le dossier du dépôt.
 */

if (PHP_SAPI !== 'cli') { exit(1); }

const SF_BASCULE_MODES = ['etat', 'reprise-simulation', 'reprise', 'allumer', 'eteindre'];

$mode = (string) ($argv[1] ?? 'etat');
if (!in_array($mode, SF_BASCULE_MODES, true)) {
    echo 'Mode inconnu « ' . preg_replace('/[^a-z-]/', '?', mb_substr($mode, 0, 30)) . ' » : rien n’est fait (modes : ' . implode(', ', SF_BASCULE_MODES) . ").\n";
    exit(2);
}
$racine = rtrim((string) (getenv('COCKPIT_DIR') ?: getcwd()), '/');
if (!is_file("$racine/shared/src/Db.php") || !is_file("$racine/formation/src/suivi_franchise/routes.php")) {
    echo "Le dossier du cockpit est introuvable ici (shared/src/Db.php) : rien n’est fait.\n";
    exit(2);
}
require "$racine/shared/src/Db.php";
require "$racine/shared/src/erp_cles.php";
require "$racine/shared/src/writes.php";
require "$racine/shared/src/endpoints.php";
require "$racine/formation/src/suivi_franchise/routes.php";
sfCharger();

/** Une erreur dite sans son texte (il peut porter une valeur de ligne) : son code SQLSTATE, sinon « erreur ». */
function sfBasculeErreur(string $e): string
{
    return preg_match('/SQLSTATE\[([0-9A-Z]{5})\]/', $e, $m) ? 'SQLSTATE ' . $m[1] : 'erreur (texte masqué)';
}

/** Un bilan en nombres : un entier ou un booléen tel quel, une liste par son nombre d'éléments, le reste tu. */
function sfBasculeBilan(array $b, string $retrait = '  '): void
{
    foreach ($b as $k => $v) {
        if ($k === 'erreurs') { continue; }
        if (is_bool($v)) { echo $retrait . $k . ' : ' . ($v ? 'oui' : 'non') . "\n"; }
        elseif (is_int($v)) { echo $retrait . $k . ' : ' . $v . "\n"; }
        elseif (is_array($v)) { echo $retrait . $k . ' : ' . count($v) . "\n"; }
    }
    $err = is_array($b['erreurs'] ?? null) ? $b['erreurs'] : [];
    echo $retrait . 'erreurs : ' . count($err) . ($err ? ' (' . implode(' · ', array_map(fn ($e) => sfBasculeErreur((string) $e), $err)) . ')' : '') . "\n";
}

/** L'état du Suivi franchisé, en lecture seule. */
function sfBasculeEtat(): void
{
    echo "— État —\n";
    echo '  sf.actif : ' . (SuiviFranchise\setting('actif') === '1' ? '1 (allumé)' : (SuiviFranchise\setting('actif') ?? 'absent') . ' (éteint)') . "\n";
    echo '  migration 008 : ' . (SuiviFranchise\sf_migration_faite(true) ? 'faite' : 'PAS FAITE') . "\n";
    echo '  clés des notifications (sf_vapid_public / sf_vapid_private) : '
        . (erpCle('sf_vapid_public') !== '' && erpCle('sf_vapid_private') !== '' ? 'présentes' : 'ABSENTES (la reprise les recopie du CRM)') . "\n";
    foreach (['reprise_2026_12' => 'reprise', 'reprise_fichiers_2026_12' => 'reprise des fichiers'] as $cle => $nom) {
        $fait = SuiviFranchise\setting($cle);
        echo "  $nom : " . ($fait !== null ? 'faite sans erreur le ' . $fait : 'jamais faite sans erreur') . "\n";
        $bilan = json_decode((string) SuiviFranchise\setting($cle . '_bilan'), true);
        if (is_array($bilan)) { echo "    dernier bilan :\n"; sfBasculeBilan($bilan, '      '); }
    }
    try {
        $n = Db::rows('SELECT statut, COUNT(*) AS n, SUM(etape_idx > 0) AS loin FROM for_sf_dossiers GROUP BY statut ORDER BY statut');
        echo '  dossiers : ' . ($n ? implode(' · ', array_map(fn ($r) => $r['statut'] . ' ' . $r['n'] . ' (dont ' . (int) $r['loin'] . ' au-delà de la première étape)', $n)) : 'aucun') . "\n";
    } catch (Throwable $e) {
        echo "  dossiers : table for_sf_dossiers illisible (" . sfBasculeErreur($e->getMessage()) . ")\n";
    }
    // Les passes quotidiennes du cockpit (rappels J-7 / J-1 / matin, retards, renouvellements) : à vérifier le lendemain de la bascule.
    $bilan = json_decode((string) SuiviFranchise\setting('cdn_passe_bilan'), true);
    echo '  passe du countdown : ' . (SuiviFranchise\setting('cdn_passe_le') ?? 'jamais')
        . (is_array($bilan) ? ' — ' . implode(' · ', array_map(fn ($k) => $k . ' ' . (int) ($bilan[$k] ?? 0), ['push', 'retards', 'mails'])) : '') . "\n";
    echo '  passe des renouvellements (guides) : ' . (SuiviFranchise\setting('guides_passe_le') ?? 'jamais') . "\n";
    try {
        $n = Db::rows('SELECT kind, COUNT(*) AS n FROM for_cdn_notifs WHERE created_at >= CURDATE() GROUP BY kind ORDER BY kind');
        echo '  rappels posés aujourd’hui : ' . ($n ? implode(' · ', array_map(fn ($r) => $r['kind'] . ' ' . $r['n'], $n)) : 'aucun') . "\n";
    } catch (Throwable $e) {
        echo "  rappels posés aujourd’hui : illisibles (" . sfBasculeErreur($e->getMessage()) . ")\n";
    }
}

$code = 0;
if ($mode === 'reprise-simulation' || $mode === 'reprise') {
    $ecrire = $mode === 'reprise';
    try {
        SuiviFranchise\sf_schemas();
        $b = SuiviFranchise\sf_reprise($ecrire);
        $f = SuiviFranchise\sf_reprise_fichiers($ecrire);
    } catch (Throwable $e) {
        echo '— Reprise — arrêtée : ' . sfBasculeErreur($e->getMessage()) . "\n";
        exit(1);
    }
    echo '— Reprise' . ($ecrire ? '' : ' (simulation : rien n’est écrit)') . " —\n";
    sfBasculeBilan($b);
    echo '— Reprise des fichiers d’étape' . ($ecrire ? '' : ' (simulation)') . " —\n";
    sfBasculeBilan($f);
    $code = ($b['erreurs'] ?? []) === [] && ($f['erreurs'] ?? []) === [] ? 0 : 1;
    if ($ecrire) { echo $code === 0 ? "Reprise faite sans erreur.\n" : "Reprise en erreur : le drapeau n’est pas posé, ne pas allumer.\n"; }
} elseif ($mode === 'allumer') {
    if (SuiviFranchise\setting('reprise_2026_12') === null) {
        echo "Refusé : la reprise n’a jamais abouti sans erreur (drapeau sf.reprise_2026_12 absent). Lancez le mode « reprise » d’abord. Rien n’est allumé.\n";
        $code = 1;
    } else {
        $r = SuiviFranchise\sf_activer();
        if (($r['ok'] ?? false) === true) { echo "Allumé : sf.actif = 1.\n"; }
        else {
            echo 'Refusé par sf_activer : il manque ' . implode(', ', array_map('strval', (array) ($r['manque'] ?? ['?']))) . ". Rien n’est allumé.\n";
            $code = 1;
        }
    }
} elseif ($mode === 'eteindre') {
    SuiviFranchise\setting_put('actif', '0');
    SuiviFranchise\audit_log('suivi_eteint', 'suivi', '', ['par' => 'bascule.php']);
    echo "Éteint : sf.actif = 0.\n";
}
sfBasculeEtat();
exit($code);
