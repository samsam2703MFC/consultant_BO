<?php

declare(strict_types=1);

/**
 * Verse la médiathèque du Marketing (`mar_media`) dans celle de TF Buddy (10/12/2026, étape 1).
 *
 * Demande de Sam : « fais un export de la médiathèque de consultant vers celle-ci et ensuite n'utilise
 * que celle-ci ». Ce script fait l'export ; les écrans ne changent pas encore (étape 2, maquettes d'abord).
 * Règles et correspondance des champs : `api/src/Service/MediaTfbService.php`.
 *
 * Deux modes :
 *   --essai  (par défaut) : RIEN n'est écrit, ni dans TF Buddy ni en base. Seule écriture réseau : la
 *            connexion du compte du module (`POST …/auth/login`), comme pour toute lecture. Il lit ce
 *            que TF Buddy porte déjà (sa liste admin : la portée réseau du compte est vérifiée là) et les
 *            références de son studio (`GET …/studio/references`, lecture, aussi en écriture : ses codes),
 *            et dit fichier par fichier ce qui partirait, et ce qui ne passera pas.
 *   --ecrire : crée les étiquettes libres qui manquent chez TF Buddy, envoie chaque fichier pas encore
 *            versé (`POST /api/v1/admin/media-library`), et garde la réponse (`mar_media_tfb`). Relancé,
 *            il ne renvoie que ce qui n'est pas passé.
 *   --recopier : fait la recopie de la médiathèque de TF Buddy (étape 2, lot 1) que l'ouverture de la médiathèque
 *            demande, mais en montrant toute erreur au lieu de l'avaler. Lit TF Buddy, n'y écrit RIEN ; écrit
 *            les copies dans les tables du Marketing (`mar_media`, `mar_media_tfb`, `mar_media_tfb_sync`).
 * Options : --limite=N (fichiers traités, 1000 par défaut ; commencer par 1), --id=N (un seul fichier).
 *
 * Usage, depuis la racine du déploiement (`/var/www/html/marketing`) :
 *   php api/bin/export-mediatheque-tfbuddy.php [--essai|--ecrire] [--limite=N] [--id=N]
 * Lancé par le workflow « Marketing — verser la médiathèque dans TF Buddy »
 * (`.github/workflows/marketing-export-mediatheque.yml`). Aucun identifiant n'est affiché.
 *
 * Codes de sortie : 0 tout est passé (ou essai sans blocage) ; 2 au moins un fichier refusé ;
 * 3 TF Buddy refuse le compte (portée réseau) ou ne répond pas ; 1 configuration absente.
 */

use Marketing\Service\MediaTfbService;
use Marketing\Support\Env;
use Marketing\Support\ErpClient;
use Marketing\Support\ImageStore;

// --- Chargement de l'API telle qu'elle tourne en production -------------------------------------
$racines = array_filter([
    getenv('MAR_API_DIR') ?: null,
    (__DIR__ !== '' && is_file(dirname(__DIR__) . '/src/autoload.php')) ? dirname(__DIR__) : null,
    getcwd() . '/api',
    getcwd(),
]);
$api = null;
foreach ($racines as $r) {
    if (is_file($r . '/src/autoload.php')) {
        $api = $r;
        break;
    }
}
if ($api === null) {
    fwrite(STDOUT, "ÉCHEC : api/src/autoload.php introuvable (MAR_API_DIR, ou lancer depuis la racine du déploiement).\n");
    exit(1);
}
require $api . '/src/autoload.php';

$opts   = getopt('', ['essai', 'ecrire', 'recopier', 'limite:', 'id:']);
$ecrire = isset($opts['ecrire']);
$recopier = isset($opts['recopier']) && !$ecrire;
$limite = max(1, min(5000, (int) ($opts['limite'] ?? 1000)));
$seul   = isset($opts['id']) ? max(1, (int) $opts['id']) : null;

$out = static function (string $ligne = ''): void {
    fwrite(STDOUT, $ligne . "\n");
};
$liste = static fn (array $v): string => $v === [] ? '—' : implode(', ', array_map('strval', $v));

$out('# Médiathèque du Marketing → médiathèque de TF Buddy — ' . ($ecrire ? 'ÉCRITURE'
    : ($recopier ? 'RECOPIE de TF Buddy dans le Marketing (rien n\'est écrit chez TF Buddy)' : 'ESSAI (rien n\'est écrit)')));
$out('Lancé le : ' . gmdate('Y-m-d H:i') . ' UTC · limite ' . $limite . ($seul !== null ? ' · fichier n° ' . $seul : ''));
$out('Configuration : ' . (Env::source() !== null ? 'fichier de configuration chargé' : 'AUCUN fichier de configuration trouvé'));
if (ErpClient::network() === null) {
    $out('ÉCHEC : aucun compte TFBuddy sur ce serveur — ni celui du module (MAR_ERP_API_BASE…), ni celui de Social (tfb_admin_phone, tfb_admin_password).');
    exit(1);
}

$service = new MediaTfbService();
$out('Compte TFBuddy : ' . $service->accountLabel());

try {
    $local = $service->counts();
} catch (Throwable $e) {
    $out('ÉCHEC : lecture de la médiathèque impossible (migration 062 appliquée ?) — ' . mb_substr($e->getMessage(), 0, 200));
    exit(1);
}
$out(sprintf(
    'Marketing : %d fichiers · %d retirés (non versés) · %d déjà versés · %d en échec · %d jamais envoyés',
    $local['total'], $local['archived'], $local['sent'], $local['failed'], $local['waiting']
));

// --- La recopie de la médiathèque de TF Buddy (étape 2, lot 1 : faite à l'ouverture de la médiathèque) -------------
$recopie = $service->mirrorState();
$etat = $recopie['state'];
$out(sprintf('Recopie de TF Buddy : %s · %d fiches recopiées en service, %d retirées',
    $etat === null ? 'jamais demandée'
        : sprintf('dernière demande %s, dernière réussie %s (%d médias lus)%s', (string) ($etat['checked_at'] ?? '?'),
            (string) ($etat['synced_at'] ?? 'jamais'), (int) ($etat['items'] ?? 0),
            ($etat['error'] ?? null) !== null ? ' — ÉCHEC : ' . mb_substr((string) $etat['error'], 0, 300) : ''),
    $recopie['copies'], $recopie['archived']));

// --- La recopie demandée à la main : chaque étape dit son erreur entière ------------------------------------------
if ($recopier) {
    $erreur = static fn (Throwable $e): string => sprintf('%s : %s (%s:%d)', $e::class, mb_substr($e->getMessage(), 0, 600), basename($e->getFile()), $e->getLine());
    try {
        $resultat = $service->mirror();
        $out(sprintf('Recopie : %d médias lus · %d fiches créées · %d réécrites · %d laissées (versées d\'ici) · %d retirées · liste %s',
            $resultat['read'], $resultat['created'], $resultat['updated'], $resultat['skipped'], $resultat['archived'],
            $resultat['complete'] ? 'lue en entier' : 'lue en partie'));
    } catch (Throwable $e) {
        $resultat = null;
        $out('ÉCHEC de la recopie : ' . $erreur($e));
    }
    try {
        (new \Marketing\Repository\MediaTfbRepository())->markChecked($resultat['read'] ?? null, $resultat === null ? 'recopie à la main en échec' : null);
        $out('État de la recopie gardé.');
    } catch (Throwable $e) {
        $out('ÉCHEC en gardant l\'état de la recopie : ' . $erreur($e));
    }
    $recopie = $service->mirrorState();
    $out(sprintf('Après : %d fiches recopiées en service, %d retirées', $recopie['copies'], $recopie['archived']));
    exit($resultat === null ? 3 : 0);
}

// --- Ce que TF Buddy porte déjà (et la portée réseau du compte) --------------------------------
try {
    $distant = $service->remoteState();
} catch (Throwable $e) {
    $out('');
    $out('ÉCHEC : lecture de la médiathèque de TF Buddy impossible (GET /api/v1/admin/media-library) — ' . mb_substr($e->getMessage(), 0, 300));
    if (preg_match('/HTTP 40[13]/', $e->getMessage()) === 1) {
        $out('Le compte du module doit avoir la portée réseau de TF Buddy : sans elle, rien ne peut être versé.');
    }
    exit(3);
}
$out(sprintf('TF Buddy : %d médias (%d page%s) · %d étiquettes · catégories : %s', $distant['total'], $distant['pages'],
    $distant['pages'] > 1 ? 's' : '', count($distant['tags']), $liste($distant['categories'])));
$out(sprintf('  numéros de la 1re page : %s', $liste(array_map('strval', array_filter(array_column($distant['samples'], 'id'))))));
foreach ($distant['vocabulary'] as $champ => $valeurs) {
    $out(sprintf('  valeurs déjà portées (1re page) — %s : %s', $champ, $liste($valeurs)));
}
foreach ($distant['samples'] as $i => $m) {
    $out(sprintf('  média accepté n° %d : %s, %s, %s, nom d\'origine .%s, rendus : %s, %s',
        $i + 1, $m['mime'], $m['width'] !== null ? $m['width'] . '×' . $m['height'] . ' px' : 'dimensions ?',
        $m['bytes'] !== null ? ImageStore::humanBytes($m['bytes']) : 'poids ?', $m['original'] !== '' ? $m['original'] : '?',
        $liste($m['variants']), $m['category'] ? 'avec catégorie' : 'sans catégorie'));
}

// --- Les références du studio de TF Buddy : les codes qu'il attend (résumées à l'essai) ---------------
$references = [];
try {
    $references = $service->studioReferences();
} catch (Throwable $e) {
    $out('Références du studio de TF Buddy illisibles (sans effet sur le versement) : ' . mb_substr($e->getMessage(), 0, 200));
}
$connu = MediaTfbService::knownVocabulary($distant['vocabulary'], $references);
if (!$ecrire && $references !== []) {
    $apercu = static function (string $chemin, mixed $valeur, int $profondeur) use (&$apercu, $out): void {
        if (!is_array($valeur)) {
            $out(sprintf('  %s : %s', $chemin, mb_substr(is_scalar($valeur) || $valeur === null ? var_export($valeur, true) : gettype($valeur), 0, 120)));

            return;
        }
        $scalaires = array_filter($valeur, static fn ($v): bool => is_scalar($v) || $v === null);
        if ($valeur === [] || count($scalaires) === count($valeur)) {
            $texte = array_is_list($valeur)
                ? implode(', ', array_map('strval', array_slice($valeur, 0, 30)))
                : implode(', ', array_map(static fn ($k, $v): string => $k . '=' . var_export($v, true), array_keys(array_slice($valeur, 0, 30, true)), array_slice($valeur, 0, 30, true)));
            $out(sprintf('  %s (%d) : %s', $chemin, count($valeur), mb_substr($texte === '' ? '—' : $texte, 0, 400)));

            return;
        }
        if (array_is_list($valeur) || $profondeur >= 3) {
            // Une liste d'objets (produits, boutiques…) : son nombre et ses champs, pas son contenu.
            $premier = $valeur[array_key_first($valeur)];
            $out(sprintf('  %s : %d élément%s%s', $chemin, count($valeur), count($valeur) > 1 ? 's' : '',
                is_array($premier) ? ' (champs : ' . mb_substr(implode(', ', array_keys($premier)), 0, 200) . ')' : ''));

            return;
        }
        foreach ($valeur as $cle => $sous) {
            $apercu($chemin . '.' . $cle, $sous, $profondeur + 1);
        }
    };
    $out('Références du studio de TF Buddy (GET …/studio/references) :');
    $apercu('references', $references, 1);
}

// --- Ce qui partirait -----------------------------------------------------------------------------
$lignes = $service->pending($seul, $limite);
$out('');
$out(sprintf('## %d fichier%s à verser', count($lignes), count($lignes) > 1 ? 's' : ''));

$plans = [];
$vocab = ['category' => [], 'subcategory' => [], 'season' => [], 'moments' => [], 'usages' => [], 'source' => []];
$etiquettes = [];
foreach ($lignes as $row) {
    $plan = $service->plan($row, $connu);
    $plans[(int) $row['id']] = [$row, $plan];
    foreach (['category', 'subcategory', 'season', 'source'] as $champ) {
        if (isset($plan['profile'][$champ])) {
            $vocab[$champ][(string) $plan['profile'][$champ]] = true;
        }
    }
    foreach (['moments', 'usages'] as $champ) {
        foreach ($plan['profile'][$champ] ?? [] as $v) {
            $vocab[$champ][(string) $v] = true;
        }
    }
    foreach ($plan['freeTags'] as $nom) {
        $etiquettes[mb_strtolower($nom)] = $nom;
    }

    $p = $plan['profile'];
    $out(sprintf(
        '- n° %d « %s » (%s, %s) — %s%s%s%s%s%s — fichiers : %s',
        (int) $row['id'],
        $plan['title'],
        (string) $row['kind'],
        $plan['files']['file']['bytes'] !== null ? ImageStore::humanBytes($plan['files']['file']['bytes']) : 'introuvable',
        isset($p['category']) ? $p['category'] . (isset($p['subcategory']) ? ' › ' . $p['subcategory'] : '') : 'sans catégorie',
        isset($p['season']) ? ' · saison ' . $p['season'] : '',
        isset($p['shop_id']) ? ' · boutique ERP ' . $p['shop_id'] : '',
        isset($p['product_id']) ? ' · produit ERP ' . $p['product_id'] : '',
        isset($p['moments']) ? ' · moments ' . implode('/', $p['moments']) : '',
        isset($p['usages']) ? ' · usages ' . implode('/', $p['usages']) : '',
        implode(', ', array_keys($plan['files']))
    ));
    foreach ($plan['files'] as $champ => $fichier) {
        $out(sprintf('    %s : %s', $champ, MediaTfbService::describeFile($fichier)));
    }
    foreach ($plan['notes'] as $note) {
        $out('    note : ' . $note);
    }
    if ($plan['blocking'] !== null) {
        $out('    NE PARTIRA PAS : ' . $plan['blocking']);
    }
}

$out('');
$out('## Valeurs envoyées, en codes de TF Buddy (à comparer avec celles qu\'il porte déjà)');
foreach ($vocab as $champ => $valeurs) {
    $out(sprintf('- %s : %s', $champ, $liste(array_keys($valeurs))));
}
$aCreer = array_values(array_filter($etiquettes, static fn (string $nom): bool => !isset($distant['tags'][mb_strtolower(trim($nom))])));
$out('- étiquettes libres à créer chez TF Buddy : ' . $liste($aCreer));

if (!$ecrire) {
    $bloques = count(array_filter($plans, static fn (array $x): bool => $x[1]['blocking'] !== null));
    $out('');
    $out(sprintf('ESSAI terminé : %d fichier%s partirai%s, %d ne partirai%s pas. Rien n\'a été écrit.',
        count($plans) - $bloques, count($plans) - $bloques > 1 ? 's' : '', count($plans) - $bloques > 1 ? 'ent' : 't',
        $bloques, $bloques > 1 ? 'ent' : 't'));
    exit(0);
}

// --- Écriture -------------------------------------------------------------------------------------
$out('');
$out('## Envoi');
try {
    $tagIds = $service->ensureTags(array_values($etiquettes), $distant['tags']);
    if ($aCreer !== []) {
        $out('Étiquettes créées chez TF Buddy : ' . $liste($aCreer));
    }
} catch (Throwable $e) {
    $out('ÉCHEC : ' . mb_substr($e->getMessage(), 0, 300) . ' — aucun fichier envoyé.');
    exit(3);
}

$verses = 0;
$doublons = 0;
$refuses = 0;
foreach ($plans as $id => [$row, $plan]) {
    try {
        $r = $service->send($row, $plan, $tagIds);
    } catch (Throwable $e) {
        $out(sprintf('- n° %d : ARRÊT — %s', $id, mb_substr($e->getMessage(), 0, 300)));
        $out(sprintf('Arrêt après %d versé%s : TF Buddy refuse le compte, les fichiers suivants ne sont pas tentés.', $verses, $verses > 1 ? 's' : ''));
        exit(3);
    }
    if ($r['ok']) {
        $verses++;
        $doublons += $r['duplicate'] ? 1 : 0;
        $out(sprintf('- n° %d → TF Buddy n° %d%s', $id, (int) $r['tfbId'], $r['duplicate'] ? ' (déjà chez TF Buddy : ses classements y sont gardés)'
            : ($r['message'] !== 'versé' ? ' — ' . mb_substr((string) preg_replace('/^versé ; /u', '', $r['message']), 0, 600) : '')));
    } else {
        $refuses++;
        $out(sprintf('- n° %d : %s', $id, $r['message']));
    }
}

$apres = $service->counts();
$out('');
$out(sprintf('Terminé : %d versé%s (dont %d déjà chez TF Buddy), %d refusé%s.', $verses, $verses > 1 ? 's' : '', $doublons, $refuses, $refuses > 1 ? 's' : ''));
$out(sprintf('Marketing : %d déjà versés · %d en échec · %d jamais envoyés.', $apres['sent'], $apres['failed'], $apres['waiting']));
exit($refuses > 0 ? 2 : 0);
