<?php
declare(strict_types=1);

/**
 * Suivi franchisé — les routes du cockpit (préfixe /formation/suivi-franchise/). Fichier NON namespacé : seuls les
 * noms préfixés `sf` y vivent. Le code porté (espace de noms SuiviFranchise) n'est chargé qu'à la première route servie.
 *
 *   sfRoute              la session du cockpit (siège) : config, dossiers, étapes, agenda, countdown, formation, examens, guides, équipe, qui, reprise
 *   sfRoutePublique      les deux applications (franchisé, formateur) : sans session, seulement quand sf.actif = 1 (sinon 503)
 *   sfRouteIntegration   le jeton de service (CRM) : état d'intégration, passage de relais et lectures
 */

const SF_PREFIXE = '/formation/suivi-franchise';

/** Charge le code porté (une fois). */
function sfCharger(): void
{
    static $fait = false;
    if ($fait) { return; }
    $fait = true;
    $d = __DIR__;
    foreach (['schema', 'socle', 'crm', 'qui', 'reprise', 'countdown', 'formation', 'examens', 'guides', 'dossiers', 'etapes', 'fil', 'reglages'] as $f) { require_once "$d/$f.php"; }
}

/** Le code HTTP que le code porté glisse dans sa réponse (`_code` ; `code` pour les fonctions du passage de relais), posé puis retiré. */
function sfSortie(?array $r, string $cle = '_code'): ?array
{
    if ($r !== null && isset($r[$cle]) && is_int($r[$cle]) && $r[$cle] >= 100) { http_response_code($r[$cle]); unset($r[$cle]); }
    return $r;
}

/** Le chemin sans le préfixe (« /countdown… »), ou null si la route n'est pas du suivi franchisé. */
function sfReste(string $path): ?string
{
    return str_starts_with($path, SF_PREFIXE . '/') ? substr($path, strlen(SF_PREFIXE)) : null;
}

/** Le chemin sans sa requête (« /dossiers?filtre=tous » → « /dossiers »). */
function sfChemin(string $reste): string
{
    return explode('?', $reste, 2)[0];
}

/** Les routes de session qui répondent avant la bascule (sf.actif ≠ 1) : la configuration de la page, l'équipe, qui agit, la reprise. */
function sfRoutePermiseEteinte(string $method, string $reste): bool
{
    $c = sfChemin($reste);
    return ($method === 'GET' && in_array($c, ['/config', '/equipe', '/qui'], true)) || ($method === 'POST' && $c === '/reprise');
}

/** 503 {error: migration} : la migration 008 (tables crm_ → for_) n'est pas encore passée. */
function sfMigrationEnAttente(): array
{
    http_response_code(503);
    return ['error' => 'migration'];
}

function sfRoute(string $method, string $path): ?array
{
    $reste = sfReste($path);
    if ($reste === null) { return null; }
    if (accesMode() !== 'ouvert' && (accesIdentite()['role'] ?? '') !== 'siege') { return foRefus(403, 'Réservé au siège.'); }
    sfCharger();
    // La configuration de la page : avant l'identité (l'écran « Ouvrez le Suivi franchisé depuis le CRM » y lit l'adresse du
    // CRM) ; `qui` = null quand personne n'est vérifié. Elle ne lit aucune table for_* (servie aussi avant la migration).
    if ($method === 'GET' && sfChemin($reste) === '/config') { return SuiviFranchise\sf_config(); }
    // Une identité VÉRIFIÉE, quel que soit le mode d'accès (le mode « ouvert » laisse passer tout le monde jusqu'ici) :
    // lien ?de= ou cookie sf_qui signés par le CRM, console du siège, mot de passe du cockpit réellement en service.
    if (SuiviFranchise\sf_qui_verifie() === null) { http_response_code(401); return ['error' => 'identite']; }
    if (!sfRoutePermiseEteinte($method, $reste) && SuiviFranchise\setting('actif') !== '1') { http_response_code(409); return ['error' => 'inactif']; }
    if ($method === 'GET' && $reste === '/equipe') { return ['equipe' => SuiviFranchise\sf_equipe()]; }
    if ($method === 'GET' && $reste === '/qui') { return SuiviFranchise\sf_qui(); }
    if (!SuiviFranchise\sf_migration_faite()) { return sfMigrationEnAttente(); }
    try {
        SuiviFranchise\sf_schemas();
        $user = ['name' => SuiviFranchise\sf_par()];
        if ($method === 'POST' && $reste === '/reprise') {
            if ((accesIdentite()['role'] ?? '') !== 'siege' && accesMode() !== 'ouvert') { return foRefus(403, 'Réservé au siège.'); }
            $ecrire = (body()['ecrire'] ?? false) === true;
            return SuiviFranchise\sf_reprise($ecrire) + ['fichiers' => SuiviFranchise\sf_reprise_fichiers($ecrire)];
        }
        $r = null;
        $chemin = sfChemin($reste);
        if ($chemin === '/dossiers' || str_starts_with($chemin, '/dossiers/')) { $r = SuiviFranchise\sf_dossiers_route($method, $reste, $user); }
        elseif ($chemin === '/etapes' || str_starts_with($chemin, '/etapes/') || $chemin === '/agenda') { $r = SuiviFranchise\sf_reglages_route($method, $reste, $user); }
        elseif ($reste === '/countdown' || str_starts_with($reste, '/countdown/')) { $r = SuiviFranchise\countdown_route($method, $reste, $user); }
        elseif (str_starts_with($reste, '/formation/')) { $r = SuiviFranchise\formation_route($method, $reste, $user); }
        elseif ($reste === '/examens' || str_starts_with($reste, '/examens/')) { $r = SuiviFranchise\examens_route($method, $reste, $user); }
        elseif ($reste === '/guides' || str_starts_with($reste, '/guides/')) { $r = SuiviFranchise\guides_route($method, $reste, $user); }
        return sfSortie($r) ?? foRefus(404, 'Route inconnue');
    } catch (SuiviFranchise\SfMigration $e) { return sfMigrationEnAttente(); }
}

function sfRoutePublique(string $method, string $path): ?array
{
    $reste = sfReste($path);
    if ($reste === null) { return null; }
    $app = str_starts_with($reste, '/app/');
    $form = str_starts_with($reste, '/formation-app/');
    if (!$app && !$form) { return null; }
    // Éteint : rien n'est branché, et la réponse est un 503, jamais un 401 — l'application efface le jeton gardé sur le
    // téléphone à la moindre 401 (le franchisé devrait retaper son PIN) ; sur un 503 elle le garde et dit « réseau ».
    if ((string) setting('sf.actif', '') !== '1') { http_response_code(503); return ['error' => 'suivi_franchise_eteint']; }
    sfCharger();
    if (!SuiviFranchise\sf_migration_faite()) { return sfMigrationEnAttente(); }
    try {
        SuiviFranchise\sf_schemas();
        $r = $app ? SuiviFranchise\app_route($method, $reste) : SuiviFranchise\formation_app_route($method, $reste);
        return sfSortie($r) ?? foRefus(404, 'Route inconnue');
    } catch (SuiviFranchise\SfMigration $e) { return sfMigrationEnAttente(); }
}

function sfRouteIntegration(string $method, string $path): ?array
{
    $reste = sfReste($path);
    if ($reste === null || !str_starts_with($reste, '/integration/')) { return null; }
    if (!erpJetonServiceOk()) { http_response_code(401); return ['error' => 'jeton de service']; }
    sfCharger();
    // L'état d'intégration (le précontrôle du CRM avant la bascule) : servi éteint et avant la migration, sans lire aucune table for_*.
    if ($method === 'GET' && $reste === '/integration/etat') {
        return ['actif' => SuiviFranchise\setting('actif') === '1', 'migration' => SuiviFranchise\sf_migration_faite(), 'crmUrl' => SuiviFranchise\sf_crm_url()];
    }
    $b = static fn (): array => body();
    if ($method === 'POST' && $reste === '/integration/passe') {
        // Les rappels du countdown et des renouvellements : éteints (`actif`) tant que le CRM les fait encore. `force` : passer même avant 8 h.
        $actif = SuiviFranchise\setting('actif') === '1';
        if ($actif && !SuiviFranchise\sf_migration_faite()) { return sfMigrationEnAttente(); }
        $force = !empty($b()['force']);
        try { return ['actif' => $actif, 'countdown' => SuiviFranchise\cdn_passe($force), 'guides' => SuiviFranchise\gd_passe()]; }
        catch (SuiviFranchise\SfMigration $e) { return sfMigrationEnAttente(); }
    }
    if (!SuiviFranchise\sf_migration_faite()) { return sfMigrationEnAttente(); }
    try { return sfRouteIntegrationServie($method, $reste, $b); }
    catch (SuiviFranchise\SfMigration $e) { return sfMigrationEnAttente(); }
}

/** Les routes d'intégration (jeton vérifié, migration passée). */
function sfRouteIntegrationServie(string $method, string $reste, Closure $b): ?array
{
    if ($reste === '/integration/dossiers' && $method === 'POST') { return sfSortie(SuiviFranchise\sf_dossier_recevoir($b()), 'code'); }
    if (preg_match('#^/integration/dossiers/(\d+)$#', $reste, $m)) {
        $cand = (int) $m[1];
        if ($method === 'GET') { return SuiviFranchise\sf_dossier_lire($cand) ?? foRefus(404, 'Dossier inconnu'); }
        if ($method === 'PUT') { return sfSortie(SuiviFranchise\sf_dossier_maj($cand, $b()), 'code'); }
        // ?nom= : l'effacement RGPD du CRM (les lignes rangées par le nom d'une fiche sans dossier) ; ?rgpd=1 : le journal du
        // cockpit est pseudonymisé aussi (sf_journal_pseudonymiser), la trace de l'effacement ne porte pas le nom.
        if ($method === 'DELETE') {
            return sfSortie(SuiviFranchise\sf_dossier_supprimer($cand, isset($_GET['nom']) ? (string) $_GET['nom'] : null, (string) ($_GET['rgpd'] ?? '') === '1'), 'code');
        }
    }
    if ($method === 'GET' && preg_match('#^/integration/emplacement/(\d+)$#', $reste, $m)) { return SuiviFranchise\sf_emplacement_lire((int) $m[1]); }
    if ($method === 'GET' && preg_match('#^/integration/guide/(\d+)$#', $reste, $m)) { return SuiviFranchise\sf_guide_lire((int) $m[1]) ?? foRefus(404, 'Dossier inconnu'); }
    if ($method === 'GET' && preg_match('#^/integration/formateurs/(\d+)$#', $reste, $m)) { return SuiviFranchise\sf_formateurs_lire((int) $m[1]) ?? foRefus(404, 'Dossier inconnu'); }
    return foRefus(404, 'Route inconnue');
}
