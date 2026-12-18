<?php
declare(strict_types=1);

/**
 * Pilotage › Franchisés › Accès & usage (18/12/2026). Sam : « au niveau du Pilotage, fais-moi une page dans le menu où
 * je peux vérifier les inputs nécessaires et indispensables dans chaque page (mail, téléphone…), nombre de minutes par
 * jour loggé (dashboard d'utilisation du dashboard par le franchisé) » ; maquette docs/maquettes/acces-dashboard-magasin
 * validée (« Valider et coder »).
 *
 * Trois lectures et deux écritures, au siège seulement (le chemin /franchises/… n'est pas une route de magasin) :
 *   GET  /franchises/acces-usage?jours=7|30|90     les minutes par magasin et par jour, les connexions, le réglage
 *   GET  /franchises/acces-usage/donnees           ce qui manque à chaque magasin (fiche TF Buddy, Alertes SMS)
 *   GET  /franchises/acces-usage/magasin?shop=&jours= le détail d'un magasin : connexions, minutes par page
 *   POST /franchises/acces-usage/fermer {shop}     fermer les sessions ouvertes du magasin
 *   PUT  /franchises/acces-usage/reglage {exigee}  exiger (ou non) la connexion des magasins au dashboard
 *
 * Les minutes et les connexions sont celles de shared/src/acces_magasin.php (`panel_usage_minute`,
 * `panel_acces_connexion`). La fiche du magasin est lue dans TF Buddy par le compte du cockpit, par liste blanche : on
 * n'en garde que « rempli ou non », jamais la valeur.
 *
 * Tests : php shared/bin/tests_acces_magasin_tel.php (avec la connexion du magasin)
 */

/** Les périodes proposées, en jours. */
const ACU_PERIODES = [7, 30, 90];

/** Les données à compléter : clé, libellé, groupe (l'écran du dashboard où le magasin les remplit). */
const ACU_CHAMPS = [
    ['email', 'E-mail', 'Fiche TF Buddy'],
    ['tel', 'Téléphone', 'Fiche TF Buddy'],
    ['adresse', 'Adresse', 'Fiche TF Buddy'],
    ['tva', 'TVA', 'Fiche TF Buddy'],
    ['iban', 'IBAN', 'Fiche TF Buddy'],
    ['smsGsm', 'GSM des alertes', 'Paramètres › Alertes SMS'],
];

/* ── Ce qui ne dépend de rien (testé) ─────────────────────────────────────────────────────────────────────────── */

/** La période demandée, ramenée à 7, 30 ou 90 jours. */
function acuJours(mixed $v): int
{
    $n = (int) $v;
    return in_array($n, ACU_PERIODES, true) ? $n : 7;
}

/** Les jours de la période, du plus ancien à aujourd'hui (Bruxelles), en « Y-m-d ». */
function acuListeJours(int $n, ?string $aujourdhui = null): array
{
    $d = new DateTimeImmutable($aujourdhui ?? (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d'));
    $out = [];
    for ($i = $n - 1; $i >= 0; $i--) { $out[] = $d->modify("-$i day")->format('Y-m-d'); }
    return $out;
}

/**
 * Les lignes d'un magasin : ses minutes par jour (un jour sans minute : 0), le total, la moyenne par jour de la période,
 * les jours où il s'en est servi.
 *
 * @param array<string,int> $parJour
 */
function acuResume(array $parJour, array $jours): array
{
    $m = [];
    foreach ($jours as $j) { $m[$j] = (int) ($parJour[$j] ?? 0); }
    $total = array_sum($m);
    return ['minutes' => $m, 'total' => $total, 'moyenne' => $jours ? (int) round($total / count($jours)) : 0,
        'joursActifs' => count(array_filter($m, static fn ($x) => $x > 0))];
}

/**
 * Ce qui est rempli, depuis la fiche du magasin dans TF Buddy (déjà passée par dmMagasinDe, la liste blanche du
 * gabarit des documents) et son e-mail, et le GSM des Alertes SMS : [clé => bool].
 */
function acuChampsDe(array $fiche, string $email, string $gsm): array
{
    return ['email' => filter_var(trim($email), FILTER_VALIDATE_EMAIL) !== false, 'tel' => trim((string) ($fiche['tel'] ?? '')) !== '',
        'adresse' => trim((string) ($fiche['adresse'] ?? '')) !== '', 'tva' => trim((string) ($fiche['tva'] ?? '')) !== '',
        'iban' => trim((string) ($fiche['iban'] ?? '')) !== '', 'smsGsm' => preg_match('/^\+?\d{8,15}$/', preg_replace('/[\s.\/-]/', '', $gsm)) === 1];
}

/* ── Les lectures ─────────────────────────────────────────────────────────────────────────────────────────────── */

function ep_acces_usage(): array
{
    amgTables();
    $n = acuJours($_GET['jours'] ?? 7);
    $jours = acuListeJours($n);
    $du = $jours[0];
    $mags = accesMagasins();
    $parJour = [];
    foreach (Db::rows('SELECT shop, jour, COUNT(*) n FROM panel_usage_minute WHERE jour >= ? GROUP BY shop, jour', [$du]) as $r) {
        $parJour[(string) $r['shop']][substr((string) $r['jour'], 0, 10)] = (int) $r['n'];
    }
    $pages = [];
    foreach (Db::rows('SELECT shop, page, COUNT(*) n FROM panel_usage_minute WHERE jour >= ? GROUP BY shop, page ORDER BY n DESC', [$du]) as $r) {
        $pages[(string) $r['shop']][] = ['page' => (string) $r['page'], 'minutes' => (int) $r['n']];
    }
    $cx = [];
    foreach (Db::rows("SELECT shop, MAX(CASE WHEN resultat = 'ok' THEN le END) derniere,
                              SUM(resultat = 'ok' AND ferme_le IS NULL AND expire > NOW()) ouvertes,
                              SUM(resultat = 'refuse' AND le >= ?) refus
                       FROM panel_acces_connexion WHERE shop > 0 GROUP BY shop", [$du . ' 00:00:00']) as $r) {
        $cx[(string) $r['shop']] = $r;
    }
    $out = [];
    foreach ($mags as $id => $nom) {
        $id = (string) $id;
        $out[] = ['id' => $id, 'nom' => $nom] + acuResume($parJour[$id] ?? [], $jours) + [
            'pages' => array_slice($pages[$id] ?? [], 0, 5),
            'derniere' => $cx[$id]['derniere'] ?? null, 'ouvertes' => (int) ($cx[$id]['ouvertes'] ?? 0), 'refus' => (int) ($cx[$id]['refus'] ?? 0)];
    }
    $sans = (int) (Db::row("SELECT COUNT(*) n FROM panel_acces_connexion WHERE shop = 0 AND le >= ?", [$du . ' 00:00:00'])['n'] ?? 0);
    return ['jours' => $jours, 'periode' => $n, 'magasins' => $out, 'refusSansMagasin' => $sans, 'reglage' => acuReglage(),
        // `applications` (18/12/2026) : chaque application des magasins et son accès quand la connexion est exigée
        // (shared/src/acces.php, ACCES_APPLICATIONS) ; `appareils` reste pour un onglet du cockpit ouvert avant.
        'appareils' => ACCES_MAGASIN_APPAREILS, 'applications' => ACCES_APPLICATIONS];
}

/** Le réglage : exigé (choisi au Pilotage), effectif (il faut aussi la connexion du siège fermée), le mode. */
function acuReglage(): array
{
    $fermee = function_exists('connexionFermeture') && connexionFermeture();
    return ['exigee' => setting('magasinsConnexion', '') === 'exigee', 'effectif' => accesMagasinsExige(), 'fermeture' => $fermee, 'mode' => accesMode()];
}

function ep_acces_usage_donnees(): array
{
    $mags = accesMagasins();
    $gsm = [];
    if (function_exists('ensureSmsFormulairesTables')) {
        ensureSmsFormulairesTables();
        foreach (Db::rows('SELECT shop_id, numero FROM panel_sms_formulaire') as $r) { $gsm[(string) $r['shop_id']] = (string) $r['numero']; }
    }
    $chemins = [];
    foreach ($mags as $id => $_) { $chemins[(string) $id] = '/shops/' . (int) $id; }
    $lus = function_exists('tfaParallele') ? tfaParallele($chemins, 15) : array_fill_keys(array_keys($chemins), null);
    $out = [];
    foreach ($mags as $id => $nom) {
        $id = (string) $id;
        $s = is_array($lus[$id] ?? null) && function_exists('achObjet') ? (achObjet($lus[$id]) ?? []) : [];
        $lu = $s !== [];
        $fiche = $lu && function_exists('dmMagasinDe') ? dmMagasinDe($s) : [];
        $email = is_string($s['email'] ?? null) ? $s['email'] : (is_string($s['contact_email'] ?? null) ? $s['contact_email'] : '');
        $champs = acuChampsDe($fiche, $email, $gsm[$id] ?? '');
        // La fiche pas lue : ses champs sont « pas lus » (null), jamais dits vides.
        if (!$lu) { foreach (['email', 'tel', 'adresse', 'tva', 'iban'] as $k) { $champs[$k] = null; } }
        $out[] = ['id' => $id, 'nom' => $nom, 'champs' => $champs, 'lu' => $lu,
            'remplis' => count(array_filter($champs, static fn ($x) => $x === true)), 'sur' => count(ACU_CHAMPS)];
    }
    return ['champs' => array_map(static fn ($c) => ['cle' => $c[0], 'libelle' => $c[1], 'groupe' => $c[2]], ACU_CHAMPS), 'magasins' => $out];
}

function ep_acces_usage_magasin(): array
{
    amgTables();
    $shop = (int) ($_GET['shop'] ?? 0);
    if (!isset(accesMagasins()[(string) $shop])) { http_response_code(422); return ['error' => 'Magasin inconnu.']; }
    $n = acuJours($_GET['jours'] ?? 30);
    $du = acuListeJours($n)[0];
    $pages = array_map(static fn ($r) => ['page' => (string) $r['page'], 'minutes' => (int) $r['n']],
        Db::rows('SELECT page, COUNT(*) n FROM panel_usage_minute WHERE shop = ? AND jour >= ? GROUP BY page ORDER BY n DESC', [$shop, $du]));
    $cx = array_map(static fn ($r) => ['id' => (int) $r['id'], 'le' => $r['le'], 'nom' => $r['nom'], 'tel' => $r['tel'], 'appareil' => $r['appareil'],
        'resultat' => $r['resultat'], 'motif' => $r['motif'], 'expire' => $r['expire'], 'derniere' => $r['derniere'], 'fermeLe' => $r['ferme_le'],
        'fermePar' => $r['ferme_par'], 'active' => (int) $r['active'] === 1],
        Db::rows("SELECT id, le, nom, tel, appareil, resultat, motif, expire, derniere, ferme_le, ferme_par,
                         (resultat = 'ok' AND ferme_le IS NULL AND expire > NOW()) active
                  FROM panel_acces_connexion WHERE shop = ? ORDER BY le DESC LIMIT 30", [$shop]));
    return ['shop' => (string) $shop, 'nom' => accesNomMagasin((string) $shop), 'periode' => $n, 'pages' => $pages, 'connexions' => $cx];
}

/* ── Les écritures ────────────────────────────────────────────────────────────────────────────────────────────── */

function wr_acces_usage_fermer(): array
{
    $shop = (int) (body()['shop'] ?? 0);
    if (!isset(accesMagasins()[(string) $shop])) { http_response_code(422); return ['error' => 'Magasin inconnu.']; }
    $nb = amgFermerMagasin($shop, 'siège');
    journalAdd('CEO', 'Sécurité', null, 'Sessions du dashboard fermées : ' . accesNomMagasin((string) $shop) . ' (' . $nb . ')');
    return ['ok' => true, 'fermees' => $nb];
}

function wr_acces_usage_reglage(): array
{
    $exigee = !empty(body()['exigee']);
    if ($exigee && !(function_exists('connexionFermeture') && connexionFermeture()) && accesMode() === 'ouvert') {
        http_response_code(409);
        return ['error' => 'La connexion du siège n’est pas encore fermée (aucun administrateur dans la matrice des accès) : exiger celle des magasins fermerait aussi les dashboards au siège.'];
    }
    Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', ['magasinsConnexion', json_encode($exigee ? 'exigee' : '')]);
    journalAdd('CEO', 'Sécurité', null, $exigee ? 'Connexion des magasins au dashboard exigée' : 'Connexion des magasins au dashboard plus exigée');
    return ['ok' => true, 'reglage' => acuReglage()];
}

function acuRoute(string $method, string $path): ?array
{
    if ($path !== '/franchises/acces-usage' && !str_starts_with($path, '/franchises/acces-usage/')) { return null; }
    return match (true) {
        $method === 'GET' && $path === '/franchises/acces-usage' => ep_acces_usage(),
        $method === 'GET' && $path === '/franchises/acces-usage/donnees' => ep_acces_usage_donnees(),
        $method === 'GET' && $path === '/franchises/acces-usage/magasin' => ep_acces_usage_magasin(),
        $method === 'POST' && $path === '/franchises/acces-usage/fermer' => wr_acces_usage_fermer(),
        $method === 'PUT' && $path === '/franchises/acces-usage/reglage' => wr_acces_usage_reglage(),
        default => (static function (): array { http_response_code(404); return ['error' => 'route inconnue']; })(),
    };
}
