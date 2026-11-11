<?php
declare(strict_types=1);

/*
 * Localisations « par province » (client, 11 nov. 2026 : « diviser, pour les candidats et les emplacements, les
 * provinces, ensuite arrondissement, ensuite localité ; sur un bouton directement dans cette liste, générer un score et
 * un CA via le Scouting, avec édition ou correction manuelle possible » ; maquette validée « ok code tout »).
 *
 * Le calcul se fait dans le navigateur (le moteur du Scouting, moteurScouting.ts) ; le serveur GARDE le résultat et la
 * correction de l'équipe. Une clé = « c:<commune> » (une localité) ou « o:<id> » (un emplacement). Relancer le Scouting
 * remplace sa valeur, JAMAIS la correction manuelle.
 */

function loc_schema(): void
{
    if (setting('localites_schema_v') === '1') return;
    db()->exec("CREATE TABLE IF NOT EXISTS crm_localite_estim (
        cle VARCHAR(120) NOT NULL PRIMARY KEY,
        sc_score SMALLINT NULL, sc_ca_ttc INT UNSIGNED NULL, sc_ca_ht INT UNSIGNED NULL, sc_menages INT UNSIGNED NULL,
        sc_concurrents SMALLINT UNSIGNED NULL, sc_codes SMALLINT UNSIGNED NULL, sc_le DATETIME NULL, sc_par VARCHAR(120) NULL,
        man_score SMALLINT NULL, man_ca_ht INT UNSIGNED NULL, man_motif VARCHAR(255) NULL, man_le DATETIME NULL, man_par VARCHAR(120) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    setting_put('localites_schema_v', '1');
}

function loc_cle_valide(string $c): bool
{
    return (bool) preg_match('/^(c:.{1,110}|o:\d{1,9})$/u', $c);
}

function loc_json(array $r): array
{
    $i = fn ($k) => $r[$k] !== null ? (int) $r[$k] : null;
    return ['cle' => (string) $r['cle'],
        'scouting' => $r['sc_le'] ? ['score' => $i('sc_score'), 'caTtc' => $i('sc_ca_ttc'), 'caHt' => $i('sc_ca_ht'), 'menages' => $i('sc_menages'),
            'concurrents' => $i('sc_concurrents'), 'codes' => $i('sc_codes'), 'le' => (string) $r['sc_le'], 'par' => (string) ($r['sc_par'] ?? '')] : null,
        'manuel' => $r['man_le'] ? ['score' => $i('man_score'), 'caHt' => $i('man_ca_ht'), 'motif' => (string) ($r['man_motif'] ?? ''),
            'le' => (string) $r['man_le'], 'par' => (string) ($r['man_par'] ?? '')] : null];
}

function loc_lire(string $cle): ?array
{
    $q = db()->prepare('SELECT * FROM crm_localite_estim WHERE cle = ?');
    $q->execute([$cle]);
    $r = $q->fetch(PDO::FETCH_ASSOC);
    return $r ? loc_json($r) : null;
}

function localites_route(string $method, string $path): ?array
{
    loc_schema();
    $moi = (string) (crm_current_user()['name'] ?? '');
    if ($method === 'GET' && $path === '/localites/estimations') {
        $out = [];
        foreach (db()->query('SELECT * FROM crm_localite_estim')->fetchAll(PDO::FETCH_ASSOC) as $r) $out[(string) $r['cle']] = loc_json($r);
        return ['estimations' => (object) $out];
    }
    if ($method === 'PUT' && $path === '/localites/estimations') {
        $b = body();
        $cle = trim((string) ($b['cle'] ?? ''));
        if (!loc_cle_valide($cle)) { http_response_code(422); return ['error' => 'cle']; }
        $n = fn (array $x, string $k, int $max) => isset($x[$k]) && is_numeric($x[$k]) ? max(0, min($max, (int) round((float) $x[$k]))) : null;
        if (array_key_exists('scouting', $b)) {
            $s = is_array($b['scouting']) ? $b['scouting'] : [];
            $score = $n($s, 'score', 100); $ttc = $n($s, 'caTtc', 50_000_000);
            if ($score === null || $ttc === null) { http_response_code(422); return ['error' => 'scouting', 'message' => 'Le Scouting n’a pas rendu de score ou de CA.']; }
            db()->prepare('INSERT INTO crm_localite_estim (cle, sc_score, sc_ca_ttc, sc_ca_ht, sc_menages, sc_concurrents, sc_codes, sc_le, sc_par)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?) ON DUPLICATE KEY UPDATE sc_score = VALUES(sc_score), sc_ca_ttc = VALUES(sc_ca_ttc),
                sc_ca_ht = VALUES(sc_ca_ht), sc_menages = VALUES(sc_menages), sc_concurrents = VALUES(sc_concurrents), sc_codes = VALUES(sc_codes),
                sc_le = NOW(), sc_par = VALUES(sc_par)')
                ->execute([$cle, $score, $ttc, (int) round($ttc / 1.06), $n($s, 'menages', 10_000_000), $n($s, 'concurrents', 60000), $n($s, 'codes', 60000), $moi]);
            return ['ok' => true, 'estimation' => loc_lire($cle)];
        }
        if (array_key_exists('manuel', $b)) {
            $m = $b['manuel'];
            if ($m === null) {
                db()->prepare('UPDATE crm_localite_estim SET man_score = NULL, man_ca_ht = NULL, man_motif = NULL, man_le = NULL, man_par = NULL WHERE cle = ?')->execute([$cle]);
                audit_log('localite_correction_retiree', 'localite', $cle, null);
                return ['ok' => true, 'estimation' => loc_lire($cle)];
            }
            $m = is_array($m) ? $m : [];
            $score = $n($m, 'score', 100); $ht = $n($m, 'caHt', 50_000_000);
            if ($score === null && $ht === null) { http_response_code(422); return ['error' => 'manuel', 'message' => 'Saisissez un score ou un CA.']; }
            $motif = mb_substr(trim((string) ($m['motif'] ?? '')), 0, 255);
            db()->prepare('INSERT INTO crm_localite_estim (cle, man_score, man_ca_ht, man_motif, man_le, man_par) VALUES (?, ?, ?, ?, NOW(), ?)
                ON DUPLICATE KEY UPDATE man_score = VALUES(man_score), man_ca_ht = VALUES(man_ca_ht), man_motif = VALUES(man_motif), man_le = NOW(), man_par = VALUES(man_par)')
                ->execute([$cle, $score, $ht, $motif !== '' ? $motif : null, $moi]);
            audit_log('localite_correction', 'localite', $cle, ['score' => $score, 'caHt' => $ht]);
            return ['ok' => true, 'estimation' => loc_lire($cle)];
        }
        http_response_code(422);
        return ['error' => 'rien'];
    }
    return null;
}
