<?php
/**
 * Diagnostic LECTURE SEULE des routes d'intégration du Suivi franchisé.
 * php diag-integration-sf.php <base> [cand]   — base = ex. https://crm.example/api ; jeton dans SF_JETON.
 * Appelle chaque route GET sans puis avec le jeton de service et affiche les codes (jamais le jeton, ni les corps).
 */
$base = rtrim((string) ($argv[1] ?? ''), '/');
$cand = (int) ($argv[2] ?? 1);
$jeton = (string) getenv('SF_JETON');
if ($base === '') { fwrite(STDERR, "usage: php diag-integration-sf.php <base> [cand]\n"); exit(2); }
$routes = ['equipe', "dossier-documents?cand=$cand", "dossier-documents?cands=$cand", "messages?cand=$cand&depuis=2026-01-01"];
$code = function (string $u, ?string $t): int {
    $c = curl_init($u);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => $t !== null ? ['X-Service-Token: ' . $t] : []]);
    curl_exec($c);
    $h = (int) curl_getinfo($c, CURLINFO_HTTP_CODE);
    curl_close($c);
    return $h;
};
foreach ($routes as $r) {
    $u = $base . '/v1/integration/recrutement/' . $r;
    printf("%-52s sans jeton: %d   avec jeton: %s\n", $r, $code($u, null), $jeton !== '' ? (string) $code($u, $jeton) : '(SF_JETON absent)');
}
