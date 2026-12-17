<?php
declare(strict_types=1);

/**
 * La bascule du Suivi franchisé, côté cockpit (plan 4, 16/12/2026) — envoyé sur stdin par le workflow « Suivi franchisé —
 * bascule (cockpit) » (.github/workflows/suivi-franchise-bascule.yml), lancé dans le dossier du cockpit déployé :
 *
 *   cd /var/www/consulant_bo && php -- <mode> < formation/tools/suivi_franchise/bascule.php
 *
 * Modes (procédure : formation/docs/BASCULE-SUIVI-FRANCHISE.md) :
 *   etat                lecture seule : sf.actif, migration 008, le premier allumage (sf.allume_le : après lui, une
 *                       reprise rejouée n'écrase plus les dossiers existants), clés des notifications, la dernière reprise (bilan en
 *                       nombres), le nombre de dossiers par statut, les passes quotidiennes du cockpit et les rappels
 *                       posés aujourd'hui (par sorte : j7, j1, matin, retard) ;
 *   reprise-simulation  sf_reprise(false) + sf_reprise_fichiers(false) : le bilan, rien n'est écrit ;
 *   reprise             la même chose en écrivant (le drapeau sf.reprise_2026_12 n'est posé que sans erreur) ;
 *   allumer             sf_activer() (sf.actif = '1'), refusé (et dit pourquoi) sans les deux drapeaux de la reprise
 *                       (reprise, fichiers) ET leurs deux derniers bilans sans erreur ; puis l'état ;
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
require_once "$racine/shared/src/push.php";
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

/**
 * Ce qui manque pour allumer (vide = rien) : les DEUX drapeaux (reprise, reprise des fichiers) ET les DEUX DERNIERS bilans
 * sans erreur. Une reprise ratée ne retire jamais un drapeau posé par un succès plus ancien (sf_reprise_fin) : seul le
 * dernier bilan dit si la dernière reprise a abouti.
 */
function sfBasculeManqueReprise(): array
{
    $manque = [];
    foreach (['reprise_2026_12' => 'la reprise', 'reprise_fichiers_2026_12' => 'la reprise des fichiers'] as $cle => $nom) {
        if (SuiviFranchise\setting($cle) === null) { $manque[] = "drapeau sf.$cle absent ($nom n’a jamais abouti sans erreur)"; }
        $bilan = json_decode((string) SuiviFranchise\setting($cle . '_bilan'), true);
        if (!is_array($bilan)) { $manque[] = "dernier bilan sf.{$cle}_bilan absent ou illisible"; }
        elseif (($bilan['erreurs'] ?? null) !== []) {
            $manque[] = "dernier bilan sf.{$cle}_bilan en erreur (" . (is_array($bilan['erreurs'] ?? null) ? count($bilan['erreurs']) : '?') . ' erreur(s) : ' . ($cle === 'reprise_2026_12' ? 'la dernière reprise' : 'la dernière reprise des fichiers') . ' a échoué)';
        }
    }
    return $manque;
}

/** L'état du Suivi franchisé, en lecture seule. */
function sfBasculeEtat(): void
{
    echo "— État —\n";
    echo '  sf.actif : ' . (SuiviFranchise\setting('actif') === '1' ? '1 (allumé)' : (SuiviFranchise\setting('actif') ?? 'absent') . ' (éteint)') . "\n";
    echo '  migration 008 : ' . (SuiviFranchise\sf_migration_faite(true) ? 'faite' : 'PAS FAITE') . "\n";
    $allume = SuiviFranchise\setting('allume_le');
    echo '  premier allumage (sf.allume_le) : ' . ($allume !== null
        ? $allume . ' — une reprise rejouée n’écrase plus les dossiers existants (elle n’ajoute que les manquants) ni les étapes et leurs annexes'
        : 'jamais — une reprise rejouée rafraîchit étapes, annexes et dossiers depuis le CRM') . "\n";
    echo '  clés des notifications (sf_vapid_public / sf_vapid_private) : '
        . (erpCle('sf_vapid_public') !== '' && erpCle('sf_vapid_private') !== '' ? 'présentes' : 'ABSENTES (la reprise les recopie du CRM ; sans paire au CRM, l’allumage en crée une)') . "\n";
    foreach (['reprise_2026_12' => 'reprise', 'reprise_fichiers_2026_12' => 'reprise des fichiers'] as $cle => $nom) {
        $fait = SuiviFranchise\setting($cle);
        $bilan = json_decode((string) SuiviFranchise\setting($cle . '_bilan'), true);
        $rate = is_array($bilan) && ($bilan['erreurs'] ?? null) !== [];
        echo "  $nom : " . ($fait !== null ? 'faite sans erreur le ' . $fait : 'jamais faite sans erreur')
            . ($rate ? ' — la DERNIÈRE a échoué (allumer refusé)' : '') . "\n";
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
    if (($b['allume_le'] ?? null) !== null) { echo '  (déjà allumé le ' . $b['allume_le'] . ' : ' . (int) ($b['gardes'] ?? 0) . " dossier(s) existant(s) gardé(s) tels quels, seuls les manquants sont ajoutés ; étapes et annexes du cockpit gardées)\n"; }
    echo '— Reprise des fichiers d’étape' . ($ecrire ? '' : ' (simulation)') . " —\n";
    sfBasculeBilan($f);
    $code = ($b['erreurs'] ?? []) === [] && ($f['erreurs'] ?? []) === [] ? 0 : 1;
    if ($ecrire) { echo $code === 0 ? "Reprise faite sans erreur.\n" : "Reprise en erreur : le drapeau n’est pas posé, ne pas allumer.\n"; }
} elseif ($mode === 'allumer') {
    $manque = sfBasculeManqueReprise();
    if ($manque !== []) {
        echo "Refusé, rien n’est allumé : " . implode(' ; ', $manque) . ". Lancez le mode « reprise » jusqu’à un bilan sans erreur.\n";
        $code = 1;
    } else {
        // Paire VAPID absente des deux côtés (le CRM ne la crée qu'au premier téléphone ouvert : aucun n'est donc abonné) :
        // le cockpit crée la sienne. Une paire présente au CRM n'est jamais remplacée ici : c'est la reprise qui la recopie.
        if (erpCle('sf_vapid_public') === '' && erpCle('sf_vapid_private') === '') {
            $crmPub = (string) (Db::rows("SELECT svalue FROM crm_settings WHERE skey = 'vapid_public'")[0]['svalue'] ?? '');
            $crmPriv = (string) ((erpClesLire(['vapid_private'], 'rec') ?? [])['vapid_private']['valeur'] ?? '');
            if ($crmPub === '' && $crmPriv === '') {
                echo SuiviFranchise\push_vapid() !== null
                    ? "Paire VAPID créée au cockpit (aucune au CRM : aucun téléphone abonné).\n"
                    : "Paire VAPID impossible à créer au cockpit (openssl).\n";
            } else {
                echo "Paire VAPID présente au CRM mais pas au cockpit : relancez le mode « reprise », qui la recopie.\n";
            }
        }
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
