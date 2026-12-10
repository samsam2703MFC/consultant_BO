<?php
declare(strict_types=1);

/**
 * Client de l'API amont du panel consultant (`/api/v1`).
 *
 * Les checklists — noms des tâches, photos de réalisation, notation — ne sont
 * PAS dans la base partagée : la base ne garde que l'identifiant de tâche, un
 * identifiant de pièce jointe et le journal des avis (`mac_task_review`). Le
 * panel les lit sur cette API ; le cockpit fait exactement pareil, pour montrer
 * les mêmes données.
 *
 * Authentification : POST /consultant/auth/login {phone, password} → JWT, envoyé
 * ensuite en `Authorization: Bearer`. Le jeton est mis en cache dans
 * `ceo_app_setting` (clé `panelApiToken`) et renouvelé automatiquement sur 401.
 *
 * Configuration (config/config.php, jamais dans le dépôt) :
 *   'panelApi' => ['base' => 'https://…/api/v1', 'phone' => '…', 'password' => '…']
 * Repli sur les variables d'environnement PANEL_API_BASE / _PHONE / _PASSWORD.
 * Sans identifiants, `configured()` est faux et les écrans se replient
 * proprement sur ce que contient la base partagée.
 */
final class PanelApi
{
    /** Dernière erreur rencontrée — affichée à l'écran plutôt qu'un vide muet. */
    public static ?string $lastError = null;

    private static ?array $cfg = null;
    private static ?string $token = null;
    /** Vrai après utiliser() : ni lecture ni écriture du jeton en cache (celui de production), ni jeton imposé. */
    private static bool $sansCache = false;

    /**
     * Un compte de REMPLACEMENT pour la durée du processus (essai sur l'environnement de test de TF Buddy, 10/12/2026).
     * `$cfg` = ['base', 'phone', 'password'], tous trois obligatoires. La configuration, le jeton en mémoire et le jeton
     * imposé d'un administrateur sont écartés ; `panelApiToken` (le jeton de production, en cache dans ceo_app_setting)
     * n'est plus ni lu, ni écrit, ni effacé : une connexion de test ne peut ni s'en servir ni l'écraser.
     */
    public static function utiliser(array $cfg): void
    {
        $base = rtrim(trim((string) ($cfg['base'] ?? '')), '/');
        $phone = trim((string) ($cfg['phone'] ?? ''));
        $pass = (string) ($cfg['password'] ?? '');
        if ($base === '' || $phone === '' || $pass === '') {
            throw new InvalidArgumentException('PanelApi::utiliser : base, phone et password sont obligatoires');
        }
        self::$sansCache = true;
        self::$token = null;
        self::$jetonImpose = null;
        self::$lastError = null;
        self::$cfg = ['base' => $base, 'photoBase' => '', 'phone' => $phone, 'password' => $pass];
    }

    public static function config(): array
    {
        if (self::$cfg === null) {
            // Priorité : réglage saisi dans Paramètres (compte consultant), puis
            // config/config.php, puis variables d'environnement. Le réglage
            // permet de brancher le compte sans toucher au serveur.
            $s = setting('panelApi', []);
            if (!is_array($s)) { $s = []; }
            // Le mot de passe vit dans erp_cles, la table des clés commune à l'ERP (7 nov. 2026) : le
            // compte TF Buddy y est publié pour les autres portails (tfbuddy_base / _phone / _password).
            if (function_exists('erpCle')) {
                if (trim((string) ($s['password'] ?? '')) === '' && erpCle('tfbuddy_password') !== '') { $s['password'] = erpCle('tfbuddy_password'); }
                // Un compte enregistré avant le 7 nov. 2026 : publié une fois dans les clés communes.
                elseif (trim((string) ($s['password'] ?? '')) !== '' && erpCle('tfbuddy_password') === '') { erpPublierTfbuddy($s); }
            }
            $c = Db::config()['panelApi'] ?? [];
            $env = static fn (string $k): string => (string) (getenv($k) ?: '');
            $val = static function (string $k, array $s, array $c, string $envKey, string $def = '') use ($env): string {
                foreach ([$s[$k] ?? null, $c[$k] ?? null] as $v) {
                    if (is_string($v) && trim($v) !== '') { return trim($v); }
                }
                $e = $env($envKey);
                return $e !== '' ? $e : $def;
            };
            self::$cfg = [
                'base'     => rtrim($val('base', $s, $c, 'PANEL_API_BASE', 'https://atelierby.tfbuddy.com/api/v1'), '/'),
                // L'hôte qui SERT les fichiers de shop_photo_path (un chemin,
                // pas une URL). Vide : l'hôte du panel, sans son /api/vN.
                'photoBase' => rtrim($val('photoBase', $s, $c, 'PANEL_API_PHOTO_BASE'), '/'),
                'phone'    => $val('phone', $s, $c, 'PANEL_API_PHONE'),
                'password' => $val('password', $s, $c, 'PANEL_API_PASSWORD'),
            ];
        }
        return self::$cfg;
    }

    /** État pour l'écran Paramètres — JAMAIS le mot de passe, seulement s'il existe. */
    public static function statut(): array
    {
        $c = self::config();
        return ['base' => $c['base'], 'phone' => $c['phone'],
            'motDePasseDefini' => $c['password'] !== '', 'configure' => self::configured()];
    }

    /** Vide le jeton en cache (après changement d'identifiants). */
    public static function oublierJeton(): void
    {
        self::$token = null;
        if (self::$sansCache) { return; }   // compte de remplacement : sa configuration reste, la base partagée n'est pas touchée
        self::$cfg = null;
        try { Db::exec('DELETE FROM ceo_app_setting WHERE `key` = ?', ['panelApiToken']); } catch (Throwable $e) { /* rien */ }
    }

    /** Test de connexion : renvoie [ok, message] — pour le bouton « Tester ». */
    public static function tester(): array
    {
        self::oublierJeton();
        self::$lastError = null;
        if (!self::configured()) { return [false, 'Renseignez le téléphone et le mot de passe du compte.']; }
        $tok = self::token(true);
        if ($tok === null) { return [false, self::$lastError ?? 'connexion refusée']; }
        return [true, 'Connexion réussie — le cockpit peut lire les tâches du panel.'];
    }

    /** Vrai si des identifiants sont configurés (sinon : mode base partagée seule). */
    public static function configured(): bool
    {
        $c = self::config();
        return $c['phone'] !== '' && $c['password'] !== '';
    }

    /** Requête HTTP brute. Renvoie [code, corps décodé]. */
    private static function http(string $method, string $url, ?array $body = null, ?string $token = null, int $timeout = 12): array
    {
        $ch = curl_init($url);
        $headers = ['Accept: application/json'];
        // Une lecture demande les messages de TF Buddy en français (décision 02 de l'audit du 04/12/2026,
        // panel/docs/maquettes/decisions-audit/02-…) : sans en-tête, ils sont en polonais (« Token nieprawidłowy », que le
        // dashboard montre en clair, `pclMotif`) ; les données, les codes et les PDF ne changent pas. Les écritures restent
        // sans en-tête (effet inconnu : la langue d'un e-mail, d'un PDF envoyé), comme une adresse qui dit sa langue.
        if (strtoupper($method) === 'GET' && $body === null && !preg_match('/[?&](lang|language|locale)=/i', $url)) { $headers[] = 'Accept-Language: fr'; }
        if ($body !== null)  { $headers[] = 'Content-Type: application/json'; }
        if ($token !== null) { $headers[] = 'Authorization: Bearer ' . $token; }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 6,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        }
        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            self::$lastError = 'API injoignable : ' . $err;
            return [0, null];
        }
        return [$code, json_decode((string) $raw, true)];
    }

    /**
     * Plusieurs GET menés de front. Renvoie les corps décodés dans l'ordre des
     * chemins fournis (null pour ceux qui ont échoué).
     *
     * Certaines routes ne supportent pas qu'on élargisse leurs bornes :
     * `category-sales` répond en moins d'une seconde sur un mois et expire sur
     * un trimestre. Un trimestre se reconstitue donc en additionnant ses mois —
     * mais en série, douze mois font douze allers-retours et l'écran devient
     * inutilisable. Ces appels étant indépendants, ils partent ensemble : le
     * temps total redevient celui du plus lent, pas leur somme.
     *
     * Le jeton est obtenu AVANT la volée : sans cela douze requêtes se
     * heurteraient au même 401 et relanceraient douze connexions.
     *
     * `$timeout` : secondes accordées à chaque requête (25 par défaut) — un
     * appelant tenu par un budget de temps (le book de la tablette) le réduit.
     * `$texte` : rendre le corps brut au lieu du JSON décodé (exports CSV).
     *
     * Si TOUTE la volée revient en 401 (le panel a lâché le jeton avant la
     * fin de notre cache de 30 min), une reconnexion et un second passage,
     * une seule fois — comme `get()` et `getParalleleDetail()` (14/11/2026 :
     * sans cela, un jeton refusé vidait toute la volée, la liste du personnel
     * comprise, et les tickets restaient au nom d'« Employé 145 »).
     */
    public static function getParallele(array $paths, int $front = 4, int $timeout = 25, bool $texte = false, bool $reessai = true): array
    {
        if (!$paths) { return []; }
        $tok = self::token();
        if ($tok === null) { return array_fill_keys(array_keys($paths), null); }
        // Quatre connexions de front, pas davantage : à douze, l'API amont a
        // laissé neuf requêtes sur douze sans réponse. Au-delà on n'accélère
        // plus, on fabrique des trous. Une FILE, pas des paquets : dès qu'une
        // réponse arrive, la requête suivante part (04/10/2026 — par paquets,
        // chacun attendait son plus lent : 45 appels du Résultat prenaient 15 s).
        $base = self::config()['base'];
        $multi = curl_multi_init();
        $file = array_keys($paths);
        $cle = [];      // spl_object_id du handle => clé du chemin
        $actifs = 0;
        $refus = 0;     // les réponses 401 : toutes, et le jeton est à refaire
        $lancer = static function () use (&$file, &$cle, &$actifs, $multi, $paths, $base, $tok, $timeout): void {
            $k = array_shift($file);
            $ch = curl_init($base . $paths[$k]);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER     => ['Accept: application/json', 'Authorization: Bearer ' . $tok],
                CURLOPT_TIMEOUT        => max(1, $timeout),
                CURLOPT_CONNECTTIMEOUT => min(6, max(1, $timeout)),
            ]);
            curl_multi_add_handle($multi, $ch);
            $cle[spl_object_id($ch)] = $k;
            $actifs++;
        };
        while ($actifs < max(1, $front) && $file) { $lancer(); }
        $out = [];
        do {
            $st = curl_multi_exec($multi, $en);
            while (($info = curl_multi_info_read($multi)) !== false) {
                $ch = $info['handle'];
                $k = $cle[spl_object_id($ch)];
                $raw  = curl_multi_getcontent($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_multi_remove_handle($multi, $ch);
                curl_close($ch);
                $actifs--;
                $res = !$texte && is_string($raw) ? json_decode($raw, true) : null;
                if ($code === 401) { $refus++; }
                if ($code < 200 || $code >= 300) {
                    self::$lastError = 'GET ' . $paths[$k] . ' → HTTP ' . $code;
                    $out[$k] = null;
                } elseif ($texte) {
                    // `$texte` : le corps tel quel (un export CSV), pas du JSON.
                    $out[$k] = is_string($raw) ? $raw : null;
                } else {
                    $out[$k] = $res['data'] ?? $res;
                }
                if ($file) { $lancer(); }
            }
            if ($actifs > 0 && curl_multi_select($multi, 1.0) === -1) { usleep(2000); }
        } while ($actifs > 0 && $st === CURLM_OK);
        curl_multi_close($multi);
        if ($reessai && $refus === count($paths) && self::$jetonImpose === null && self::token(true) !== null) {
            return self::getParallele($paths, $front, $timeout, $texte, false);
        }
        // L'ordre des chemins fournis, comme avant.
        $rang = [];
        foreach (array_keys($paths) as $k) { $rang[$k] = array_key_exists($k, $out) ? $out[$k] : null; }
        return $rang;
    }

    /** Le jeton du compte consultant, pour des sondes menées de front ailleurs (src/api_module.php). Null sans connexion. */
    public static function jetonSonde(bool $force = false): ?string
    {
        return self::token($force);
    }

    /**
     * Même file que `getParallele()`, mais chaque réponse garde son CODE HTTP
     * et sa durée : `[cle => ['code' => int, 'data' => mixed, 'ms' => int,
     * 'erreur' => ?string]]`. Le module Formation s'en sert pour dire, route
     * par route, ce que le panel a rendu — un vide et un 403 ne se confondent
     * pas. Si TOUTE la volée revient en 401 (jeton périmé côté panel avant
     * notre cache), une reconnexion et un second passage, une seule fois.
     */
    public static function getParalleleDetail(array $paths, int $front = 4, int $timeout = 25, bool $reessai = true): array
    {
        if (!$paths) { return []; }
        $tok = self::token();
        if ($tok === null) {
            $e = self::$lastError ?? 'jeton indisponible';
            return array_map(static fn () => ['code' => 0, 'data' => null, 'ms' => 0, 'erreur' => $e], $paths);
        }
        $base = self::config()['base'];
        $multi = curl_multi_init();
        $file = array_keys($paths);
        $cle = []; $debut = []; $actifs = 0;
        $lancer = static function () use (&$file, &$cle, &$debut, &$actifs, $multi, $paths, $base, $tok, $timeout): void {
            $k = array_shift($file);
            $ch = curl_init($base . $paths[$k]);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER     => ['Accept: application/json', 'Authorization: Bearer ' . $tok],
                CURLOPT_TIMEOUT        => max(1, $timeout),
                CURLOPT_CONNECTTIMEOUT => min(6, max(1, $timeout)),
            ]);
            curl_multi_add_handle($multi, $ch);
            $cle[spl_object_id($ch)] = $k;
            $debut[$k] = microtime(true);
            $actifs++;
        };
        while ($actifs < max(1, $front) && $file) { $lancer(); }
        $out = [];
        do {
            $st = curl_multi_exec($multi, $en);
            while (($info = curl_multi_info_read($multi)) !== false) {
                $ch = $info['handle'];
                $k = $cle[spl_object_id($ch)];
                $raw  = curl_multi_getcontent($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $err  = curl_error($ch);
                curl_multi_remove_handle($multi, $ch);
                curl_close($ch);
                $actifs--;
                $res = is_string($raw) ? json_decode($raw, true) : null;
                $ok = $code >= 200 && $code < 300;
                $det = null;
                if (!$ok) {
                    $det = $code === 0 ? ('API injoignable' . ($err !== '' ? ' : ' . $err : '')) : 'HTTP ' . $code;
                    if (is_array($res)) {
                        foreach (['description', 'message', 'detail', 'error'] as $kk) {
                            if (!empty($res[$kk]) && is_string($res[$kk])) { $det .= ' : ' . mb_substr($res[$kk], 0, 240); break; }
                        }
                    }
                    self::$lastError = 'GET ' . $paths[$k] . ' → ' . $det;
                }
                $out[$k] = ['code' => $code, 'data' => $ok ? (is_array($res) && array_key_exists('data', $res) && !array_is_list($res) ? $res['data'] : $res) : null,
                    'ms' => (int) round((microtime(true) - $debut[$k]) * 1000), 'erreur' => $det];
                if ($file) { $lancer(); }
            }
            if ($actifs > 0 && curl_multi_select($multi, 1.0) === -1) { usleep(2000); }
        } while ($actifs > 0 && $st === CURLM_OK);
        curl_multi_close($multi);
        $rang = [];
        foreach (array_keys($paths) as $k) { $rang[$k] = $out[$k] ?? ['code' => 0, 'data' => null, 'ms' => 0, 'erreur' => 'sans réponse']; }
        if ($reessai && $rang && count(array_filter($rang, static fn ($r) => $r['code'] === 401)) === count($rang)) {
            if (self::token(true) !== null) { return self::getParalleleDetail($paths, $front, $timeout, false); }
        }
        return $rang;
    }

    /**
     * Une requête authentifiée, n'importe quel verbe, réponse détaillée :
     * `['code' => int, 'data' => mixed, 'erreur' => ?string]`. Le module
     * Formation écrit par là : il doit savoir CE QUE le panel a répondu (un
     * 204 sans corps, un 500 avec sa description), pas seulement si ça a
     * marché. Pas de corps quand `$body` est null (un DELETE n'en envoie pas).
     * Un 401 déclenche une reconnexion, une seule.
     */
    public static function requete(string $methode, string $path, ?array $body = null, int $timeout = 20): array
    {
        $tok = self::token();
        if ($tok === null) { return ['code' => 0, 'data' => null, 'erreur' => self::$lastError ?? 'jeton indisponible']; }
        $url = self::config()['base'] . $path;
        [$code, $res] = self::http($methode, $url, $body, $tok, $timeout);
        if ($code === 401 && ($tok = self::token(true)) !== null) {
            [$code, $res] = self::http($methode, $url, $body, $tok, $timeout);
        }
        $ok = $code >= 200 && $code < 300;
        $det = null;
        if (!$ok) {
            $det = $code === 0 ? (self::$lastError ?? 'API injoignable') : 'HTTP ' . $code;
            if (is_array($res)) {
                foreach (['description', 'message', 'detail', 'error'] as $k) {
                    if (!empty($res[$k]) && is_string($res[$k])) { $det .= ' : ' . mb_substr($res[$k], 0, 300); break; }
                }
            }
            self::$lastError = $methode . ' ' . $path . ' → ' . $det;
        }
        return ['code' => $code, 'data' => $res, 'erreur' => $det];
    }

    /**
     * POST multipart authentifié (03/12/2026) : des fichiers pour les routes du panel qui reçoivent des pièces jointes
     * (`/material-complaints/{id}/attachments`, comme l'app cuisine de TF Buddy). `$fichiers` :
     * `[['chemin' => absolu, 'type' => mime, 'nom' => nom du fichier], …]`, envoyés sous `{$champ}[0]`, `{$champ}[1]`…
     * (`$liste`), ou sous `$champ` seul pour un fichier unique. Rend `['code', 'data', 'erreur']` comme `requete()`.
     * Un 401 déclenche une reconnexion, une seule.
     */
    public static function fichiers(string $path, array $fichiers, string $champ = 'attachments', bool $liste = true, int $timeout = 60): array
    {
        $tok = self::token();
        if ($tok === null) { return ['code' => 0, 'data' => null, 'erreur' => self::$lastError ?? 'jeton indisponible']; }
        $champs = [];
        foreach (array_values($fichiers) as $i => $f) {
            $champs[$liste ? $champ . '[' . $i . ']' : $champ] = new CURLFile((string) $f['chemin'], (string) ($f['type'] ?? 'application/octet-stream'), (string) ($f['nom'] ?? basename((string) $f['chemin'])));
        }
        $envoyer = static function (string $tok) use ($path, $champs, $timeout): array {
            $ch = curl_init(self::config()['base'] . $path);
            // Pas de Content-Type à la main : cURL pose le multipart et sa frontière.
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $champs, CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 6,
                CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer ' . $tok]]);
            $raw = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($raw === false) { self::$lastError = 'API injoignable : ' . $err; return [0, null]; }
            return [$code, json_decode((string) $raw, true) ?? (trim((string) $raw) !== '' ? mb_substr((string) $raw, 0, 300) : null)];
        };
        [$code, $res] = $envoyer($tok);
        if ($code === 401 && ($tok = self::token(true)) !== null) { [$code, $res] = $envoyer($tok); }
        $det = null;
        if ($code < 200 || $code >= 300) {
            $det = $code === 0 ? (self::$lastError ?? 'API injoignable') : 'HTTP ' . $code;
            if (is_array($res)) {
                foreach (['description', 'message', 'detail', 'error'] as $k) {
                    if (!empty($res[$k]) && is_string($res[$k])) { $det .= ' : ' . mb_substr($res[$k], 0, 300); break; }
                }
            } elseif (is_string($res)) { $det .= ' : ' . $res; }
            self::$lastError = 'POST ' . $path . ' → ' . $det;
        }
        return ['code' => $code, 'data' => $res, 'erreur' => $det];
    }

    /**
     * Lecture BINAIRE authentifiée (un PDF du panel) : `[code, octets, type]`.
     * Le corps n'est jamais décodé ; un 401 déclenche une reconnexion.
     */
    public static function binaire(string $path, int $timeout = 30): array
    {
        $tok = self::token();
        if ($tok === null) { return [0, null, null]; }
        $lire = static function (string $tok) use ($path, $timeout): array {
            $ch = curl_init(self::config()['base'] . $path);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 2,
                CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 6,
                CURLOPT_HTTPHEADER => ['Accept: application/pdf,application/octet-stream,*/*', 'Authorization: Bearer ' . $tok]]);
            $raw = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $type = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            curl_close($ch);
            return [$code, $raw === false ? null : (string) $raw, is_string($type) ? $type : null];
        };
        $r = $lire($tok);
        if ($r[0] === 401 && ($tok = self::token(true)) !== null) { $r = $lire($tok); }
        return $r;
    }

    /**
     * POST JSON qui rend un FICHIER (04/12/2026, ajout ; le ZIP des factures cochées, `POST /invoices/zip`, comme le panel
     * TF Buddy : `ApiClient::postToGetMultiplePDF`) : `[code, octets, type]`, le corps jamais décodé. `$langue` (fr, nl,
     * en, pl, it), s'il est donné, part en `Accept-Language` sur CET appel seulement, comme le panel envoie la langue de la
     * personne : la langue des documents que TF Buddy met dans le fichier. Un 401 déclenche une reconnexion. Les autres
     * appels ne changent pas.
     */
    public static function binairePost(string $path, mixed $corps, int $timeout = 60, ?string $langue = null): array
    {
        $tok = self::token();
        if ($tok === null) { return [0, null, null]; }
        $lire = static function (string $tok) use ($path, $corps, $timeout, $langue): array {
            $h = ['Accept: application/zip,application/octet-stream,application/pdf,*/*', 'Content-Type: application/json', 'Authorization: Bearer ' . $tok];
            if ($langue !== null && preg_match('/^[a-z]{2}$/', $langue)) { $h[] = 'Accept-Language: ' . $langue; }
            $ch = curl_init(self::config()['base'] . $path);
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($corps, JSON_UNESCAPED_UNICODE), CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_HTTPHEADER => $h]);
            $raw = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $type = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($raw === false) { self::$lastError = 'API injoignable : ' . $err; return [0, null, null]; }
            return [$code, (string) $raw, is_string($type) ? $type : null];
        };
        $r = $lire($tok);
        if ($r[0] === 401 && ($tok = self::token(true)) !== null) { $r = $lire($tok); }
        return $r;
    }

    /**
     * Jeton IMPOSÉ par l'appelant — celui d'un compte administrateur du panel, connecté depuis
     * l'écran /task (POST /panel/authenticate). Il remplace le compte consultant du cockpit le
     * temps d'une requête ; il n'est jamais mis en cache ni renouvelé ici : périmé, c'est à la
     * personne de se reconnecter, pas au cockpit de retomber sur un autre compte en silence.
     */
    public static ?string $jetonImpose = null;

    /** Jeton en cache, sinon connexion. `$force` ignore le cache (retry sur 401). */
    private static function token(bool $force = false): ?string
    {
        if (self::$sansCache) { self::$jetonImpose = null; }
        if (self::$jetonImpose !== null) {
            if ($force) { self::$lastError = 'session du panel expirée — reconnectez-vous'; return null; }
            return self::$jetonImpose;
        }
        if (!$force) {
            if (self::$token !== null) { return self::$token; }
            $cached = self::$sansCache ? null : setting('panelApiToken');
            if (is_array($cached) && !empty($cached['token']) && ($cached['exp'] ?? 0) > time()) {
                return self::$token = (string) $cached['token'];
            }
        }
        if (!self::configured()) { self::$lastError = 'identifiants API du panel non configurés'; return null; }
        $c = self::config();
        [$code, $res] = self::http('POST', $c['base'] . '/consultant/auth/login',
            ['phone' => $c['phone'], 'password' => $c['password']]);
        // La forme exacte varie (access_token / token / data.access_token) :
        // on prend la première clé présente plutôt que d'en supposer une.
        $tok = null;
        foreach ([$res['access_token'] ?? null, $res['token'] ?? null,
                  $res['data']['access_token'] ?? null, $res['data']['token'] ?? null] as $cand) {
            if (is_string($cand) && $cand !== '') { $tok = $cand; break; }
        }
        if ($tok === null) {
            self::$lastError = 'connexion API refusée (HTTP ' . $code . ')'
                . (isset($res['description']) ? ' : ' . $res['description'] : '');
            return null;
        }
        // Cache court (30 min) : le JWT expire, on ne s'y accroche pas.
        if (self::$sansCache) { return self::$token = $tok; }
        Db::exec('INSERT INTO ceo_app_setting VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            ['panelApiToken', json_encode(['token' => $tok, 'exp' => time() + 1800])]);
        return self::$token = $tok;
    }

    /**
     * GET authentifié sur l'API du panel. Renvoie le corps décodé, ou null.
     * Un 401 déclenche UNE reconnexion (jeton périmé) avant d'abandonner.
     */
    public static function get(string $path): mixed
    {
        $tok = self::token();
        if ($tok === null) { return null; }
        $url = self::config()['base'] . $path;
        [$code, $res] = self::http('GET', $url, null, $tok);
        if ($code === 401) {
            $tok = self::token(true);
            if ($tok === null) { return null; }
            [$code, $res] = self::http('GET', $url, null, $tok);
        }
        if ($code < 200 || $code >= 300) {
            // Un 422 n'est pas un mur : c'est l'API qui dit ce qu'elle attend.
            // Son message vaut mieux que dix essais de noms de paramètres, à
            // condition de le remonter — d'où la lecture des clés usuelles.
            $det = '';
            foreach (['description', 'message', 'detail', 'error'] as $k) {
                if (!empty($res[$k]) && is_string($res[$k])) { $det = $res[$k]; break; }
            }
            if ($det === '' && !empty($res['errors'])) {
                $det = json_encode($res['errors'], JSON_UNESCAPED_UNICODE);
            }
            if ($det === '' && is_array($res)) {
                $det = json_encode(array_slice($res, 0, 4), JSON_UNESCAPED_UNICODE);
            }
            self::$lastError = 'GET ' . $path . ' → HTTP ' . $code
                . ($det !== '' ? ' : ' . substr($det, 0, 300) : '');
            return null;
        }
        return $res['data'] ?? $res;
    }

    /** POST authentifié. Renvoie [ok, corps]. */
    public static function post(string $path, array $body): array
    {
        $tok = self::token();
        if ($tok === null) { return [false, null]; }
        $url = self::config()['base'] . $path;
        [$code, $res] = self::http('POST', $url, $body, $tok);
        if ($code === 401) {
            $tok = self::token(true);
            if ($tok === null) { return [false, null]; }
            [$code, $res] = self::http('POST', $url, $body, $tok);
        }
        if ($code < 200 || $code >= 300) {
            self::$lastError = 'POST ' . $path . ' → HTTP ' . $code
                . (isset($res['description']) ? ' : ' . $res['description'] : '');
            return [false, $res];
        }
        return [true, $res];
    }

    /**
     * Connexion d'un compte ADMINISTRATEUR du panel (POST /panel/authenticate), pour les routes
     * du cadre opérationnel que le compte consultant du cockpit n'a peut-être pas le droit
     * d'écrire (écran /task). Le formulaire de connexion du panel admin demande le téléphone et
     * le mot de passe ; la route rend un jeton de 30 minutes et un jeton de renouvellement. Rien
     * n'est gardé ici : le jeton repart vers le navigateur, qui le renvoie à chaque appel.
     *
     * @return array{code:int, corps:mixed}
     */
    public static function connexionPanel(string $phone, string $password): array
    {
        [$code, $res] = self::http('POST', self::config()['base'] . '/panel/authenticate',
            ['phone' => $phone, 'password' => $password]);
        return ['code' => $code, 'corps' => $res];
    }

    /** Renouvelle un jeton admin (POST /panel/refresh {refresh_token}). */
    public static function renouvelerPanel(string $refresh): array
    {
        [$code, $res] = self::http('POST', self::config()['base'] . '/panel/refresh', ['refresh_token' => $refresh]);
        return ['code' => $code, 'corps' => $res];
    }

    /** Même chose qu'un POST, avec le verbe demandé (PUT, PATCH). */
    public static function envoi(string $methode, string $path, array $body): array
    {
        $tok = self::token();
        if ($tok === null) { return [false, null]; }
        $url = self::config()['base'] . $path;
        [$code, $res] = self::http($methode, $url, $body, $tok);
        if ($code === 401) {
            $tok = self::token(true);
            if ($tok === null) { return [false, null]; }
            [$code, $res] = self::http($methode, $url, $body, $tok);
        }
        if ($code < 200 || $code >= 300) {
            self::$lastError = $methode . ' ' . $path . ' → HTTP ' . $code
                . (isset($res['description']) ? ' : ' . $res['description'] : '')
                . (isset($res['message']) ? ' : ' . $res['message'] : '');
            return [false, $res];
        }
        return [true, $res];
    }

    /* ── Notes de consultant ────────────────────────────────────────────────
     *
     * Le panel tient des notes ATTACHÉES À UN MAGASIN (ou à un employé), avec
     * un type et un fil de commentaires. C'est le seul canal par lequel un
     * message écrit dans le cockpit peut apparaître côté consultant : la route
     * des tâches, elle, ne sait que clôturer, pas créer. */

    /** Les types de note du panel — le référentiel, tel quel. */
    public static function noteTypes(): array
    {
        $r = self::get('/consultant/note-types');
        return is_array($r) ? self::liste($r) : [];
    }

    /** Les notes déjà posées sur un magasin. */
    public static function notesMagasin(int $shopId): array
    {
        $r = self::get('/consultant/shops/' . $shopId . '/notes');
        return is_array($r) ? self::liste($r) : [];
    }

    /**
     * Déposer une note sur un magasin. Rend [succès, réponse].
     *
     * MESURÉ : `consultant_id` est OBLIGATOIRE — sans lui, la route répond
     * « champs requis manquants » sans dire lequel. Ce n'est pas le
     * `membership_id` (6) mais l'`auth_user_id` du compte (104).
     */
    public static function noterMagasin(int $shopId, int $typeId, string $contenu, int $consultantId): array
    {
        return self::post('/consultant/shops/' . $shopId . '/notes',
            ['note_type_id' => $typeId, 'content' => $contenu, 'consultant_id' => $consultantId]);
    }

    /** Créer un type de note (route d'administration — peut être refusée). */
    public static function creerTypeNote(string $code, string $nom, string $desc): array
    {
        return self::post('/admin/consultant-note-types',
            ['code' => $code, 'name' => $nom, 'description' => $desc, 'sort_order' => 90]);
    }

    /** Classement des tâches du jour, réseau et magasin par magasin. */
    public static function classementTaches(?string $date = null): ?array
    {
        $q = $date !== null ? '?date=' . urlencode($date) : '';
        $r = self::get('/consultant/network/tasks/ranking' . $q);
        return is_array($r) ? $r : null;
    }

    /**
     * Le P&L JOUR par jour d'un magasin : chiffre, matière, main-d'œuvre,
     * charges et résultat — déjà répartis par la source. Le cockpit les
     * reconstruisait au prorata des jours ouverts ; ici c'est donné.
     */
    public static function pnlQuotidien(int $shopId, string $du, string $au): ?array
    {
        $q = http_build_query(['date_from' => $du, 'date_to' => $au, 'from' => $du, 'to' => $au]);
        $r = self::get('/consultant/shops/' . $shopId . '/pnl/daily?' . $q);
        return is_array($r) ? $r : null;
    }

    /** Les cibles d'un magasin, métrique par métrique (t1/t2/t3). */
    public static function ciblesMagasin(int $shopId): ?array
    {
        $r = self::get('/consultant/shops/' . $shopId . '/targets');
        return is_array($r) ? $r : null;
    }

    /** Écrire les cibles d'un magasin. Rend [succès, réponse]. */
    public static function ecrireCibles(int $shopId, array $body): array
    {
        return self::envoi('PUT', '/consultant/shops/' . $shopId . '/targets', $body);
    }

    /**
     * URL signée d'une pièce jointe (photo de réalisation d'une tâche).
     * L'API ne renvoie qu'un identifiant numérique ; l'image elle-même vit
     * derrière une URL signée à durée limitée, obtenue ici.
     */
    public static function attachmentUrl(int $attachmentId): ?string
    {
        if ($attachmentId <= 0) { return null; }
        $r = self::get('/attachments/' . $attachmentId . '/presigned-url');
        if (is_string($r)) { return $r; }
        foreach (['url', 'presigned_url', 'presignedUrl', 'link'] as $k) {
            if (is_array($r) && isset($r[$k]) && is_string($r[$k])) { return $r[$k]; }
        }
        return null;
    }

    /** Tâches d'une boutique pour une journée (porte le NOM de la tâche). */
    public static function shopTasks(int $shopId, string $date): array
    {
        $r = self::get('/consultant/shops/' . $shopId . '/tasks?date=' . urlencode($date));
        return is_array($r) ? self::liste($r) : [];
    }

    /** Checklists d'une boutique pour une journée. */
    public static function shopChecklists(int $shopId, string $date): array
    {
        $r = self::get('/consultant/shops/' . $shopId . '/checklists?date=' . urlencode($date));
        return is_array($r) ? self::liste($r) : [];
    }

    /**
     * Avancement d'une checklist : c'est CE flux qui porte `completion_id`,
     * `attachment_id` (la photo) et les champs d'avis — pas la liste des tâches.
     */
    public static function checklistProgress(int $shopId, int $checklistId, string $date): array
    {
        $r = self::get('/consultant/shops/' . $shopId . '/checklists/' . $checklistId . '/progress?date=' . urlencode($date));
        return is_array($r) ? self::liste($r) : [];
    }

    /** Dépose un avis (note + conformité + commentaire) — source de vérité. */
    public static function submitReview(int $shopId, array $data): array
    {
        return self::post('/consultant/shops/' . $shopId . '/task-reviews', $data);
    }

    /**
     * Le contreseing de la direction sur un avis — documenté au swagger :
     * POST /consultant/shops/{shop}/task-reviews/{review}/validate { validated }
     * → { success, admin_validated_at, admin_validated_by_user_id, admin_validated_by_name }.
     * Rend [ok, corps].
     */
    public static function validerRevue(int $shopId, int $reviewId, bool $valide): array
    {
        return self::post('/consultant/shops/' . $shopId . '/task-reviews/' . $reviewId . '/validate',
            ['validated' => $valide]);
    }

    /**
     * Pertes (casse / invendus jetés) d'une boutique, par produit.
     *   GET /shops/{shop}/products/waste          — toutes les références
     *   GET /shops/{shop}/products/{prod}/waste   — une seule
     * Les bornes de période sont passées telles quelles si fournies ; l'API
     * décide de son propre défaut si elle n'en veut pas.
     */
    public static function shopWaste(int $shopId, ?string $from = null, ?string $to = null): array
    {
        if ($shopId <= 0) { return []; }
        $q = [];
        if ($from !== null) { $q['from'] = $from; $q['date_from'] = $from; }
        if ($to !== null)   { $q['to'] = $to;     $q['date_to'] = $to; }
        $path = '/shops/' . $shopId . '/products/waste' . ($q ? '?' . http_build_query($q) : '');
        $r = self::get($path);
        // Le volet `products` porte le détail par référence ; sans période,
        // l'API répond une enveloppe vide — d'où l'obligation de dater.
        if (is_array($r) && isset($r['products']) && is_array($r['products'])) { return $r['products']; }
        return is_array($r) ? self::liste($r) : [];
    }

    /**
     * Perte d'UNE référence dans UNE boutique — sert au détail réseau.
     * Endpoint dédié (/shops/{s}/products/{p}/waste) ; s'il ne répond pas la
     * forme attendue, on retombe sur la liste complète filtrée, plutôt que de
     * rendre un vide qui passerait pour « aucune perte ».
     */
    public static function shopProductWaste(int $shopId, int $productId, ?string $from = null, ?string $to = null): ?array
    {
        if ($shopId <= 0 || $productId <= 0) { return null; }
        $q = [];
        if ($from !== null) { $q['from'] = $from; $q['date_from'] = $from; }
        if ($to !== null)   { $q['to'] = $to;     $q['date_to'] = $to; }
        $qs = $q ? '?' . http_build_query($q) : '';
        $r = self::get('/shops/' . $shopId . '/products/' . $productId . '/waste' . $qs);
        if (is_array($r)) {
            if (isset($r['products']) && is_array($r['products']) && $r['products']) { return $r['products'][0]; }
            if (isset($r['waste_qty']) || isset($r['sold_qty'])) { return $r; }
            if (isset($r['product']) && is_array($r['product'])) { return $r['product']; }
        }
        foreach (self::shopWaste($shopId, $from, $to) as $w) {
            if ((int) ($w['id_product'] ?? 0) === $productId) { return $w; }
        }
        return null;
    }

    /**
     * Planning d'une boutique : un créneau par ligne (work_date, start_hour,
     * end_hour). UN appel par boutique — l'endpoint par employé existe aussi
     * mais demanderait une requête par personne.
     *
     * On n'en retient que des AGRÉGATS d'heures : le flux porte des données
     * personnelles (nom, téléphone) qui n'ont rien à faire dans le cockpit.
     */
    public static function shopSchedule(int $shopId): array
    {
        if ($shopId <= 0) { return []; }
        $r = self::get('/shops/' . $shopId . '/schedule');
        return is_array($r) ? self::liste($r) : [];
    }

    /** Réponse brute d'un chemin — sonde de diagnostic, pas un usage courant. */
    public static function brut(string $path): mixed
    {
        return self::get($path);
    }

    /**
     * Lecture BRUTE pour les sondes : le code HTTP et le corps, tels quels.
     *
     * `get()` avale le corps d'une erreur et ne garde qu'un message tronqué —
     * suffisant pour un écran, insuffisant pour comprendre ce qu'une route
     * refuse. Ici rien n'est masqué : c'est ce qui permet de lire « champ X
     * manquant » au lieu de deviner. Lecture seule, GET uniquement.
     *
     * @return array{code:int, corps:mixed, erreur:?string}
     */
    public static function sondeGet(string $path, int $timeout = 12): array
    {
        $tok = self::token();
        if ($tok === null) { return ['code' => 0, 'corps' => null, 'erreur' => 'jeton indisponible']; }
        $url = self::config()['base'] . $path;
        [$code, $res] = self::http('GET', $url, null, $tok, $timeout);
        if ($code === 401) {
            $tok = self::token(true);
            if ($tok !== null) { [$code, $res] = self::http('GET', $url, null, $tok, $timeout); }
        }
        return ['code' => $code, 'corps' => $res, 'erreur' => $code >= 200 && $code < 300 ? null : self::$lastError];
    }

    /**
     * Requête BRUTE avec n'importe quel verbe (GET, POST, PATCH, DELETE) : le
     * code HTTP, le corps décodé et la durée. Sert aux vérifications de bout
     * en bout (module Benchmark) : un 204 sans corps, un `[]` pour « rien
     * trouvé » ou un 422 doivent se lire tels quels, pas se fondre dans null.
     *
     * @return array{code:int, corps:mixed, ms:int, erreur:?string}
     */
    public static function sonde(string $methode, string $path, ?array $body = null, int $timeout = 15): array
    {
        $t0 = microtime(true);
        $tok = self::token();
        if ($tok === null) { return ['code' => 0, 'corps' => null, 'ms' => 0, 'erreur' => self::$lastError ?? 'jeton indisponible']; }
        $url = self::config()['base'] . $path;
        [$code, $res] = self::http($methode, $url, $body, $tok, $timeout);
        if ($code === 401) {
            $tok = self::token(true);
            if ($tok !== null) { [$code, $res] = self::http($methode, $url, $body, $tok, $timeout); }
        }
        $err = null;
        if ($code < 200 || $code >= 300) {
            $err = 'HTTP ' . $code;
            foreach (['description', 'message', 'detail', 'error'] as $k) {
                if (is_array($res) && !empty($res[$k]) && is_string($res[$k])) { $err .= ' : ' . substr($res[$k], 0, 200); break; }
            }
            if ($code === 0) { $err = self::$lastError ?? 'API injoignable'; }
        }
        return ['code' => $code, 'corps' => $res, 'ms' => (int) round((microtime(true) - $t0) * 1000), 'erreur' => $err];
    }

    /**
     * Lecture BRUTE d'une page du panel pour les sondes : le code et le texte
     * tel quel (tronqué), sans décodage JSON — une page de documentation, par
     * exemple. Lecture seule, GET uniquement.
     *
     * @return array{code:int, texte:?string}
     */
    public static function sondeTexte(string $path, int $max = 40000, int $timeout = 12): array
    {
        $tok = self::token();
        if ($tok === null) { return ['code' => 0, 'texte' => null]; }
        $ch = curl_init(self::config()['base'] . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 2, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/json,*/*', 'Authorization: Bearer ' . $tok]]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['code' => $code, 'texte' => $raw === false ? null : mb_substr((string) $raw, 0, $max)];
    }

    /** Catégories produit du réseau (/product-categories). */
    /** Chemin qui a effectivement répondu au dernier appel multi-variantes. */
    public static ?string $lastPath = null;

    /**
     * Premier chemin qui rend une liste non vide, parmi plusieurs écritures
     * possibles. Le panel n'expose pas partout la même convention
     * (/product-categories vs /product/categories) et deviner en dur ferait
     * dépendre un écran d'un tiret.
     */
    private static function premierNonVide(array $paths): array
    {
        $err = null;
        foreach ($paths as $p) {
            $r = self::get($p);
            $l = is_array($r) ? self::liste($r) : [];
            if ($l !== []) { self::$lastPath = $p; return $l; }
            $err = $err ?? self::$lastError;
        }
        self::$lastPath = null;
        self::$lastError = $err ?? self::$lastError;
        return [];
    }

    /** Catégories produit du réseau. */
    public static function productCategories(): array
    {
        return self::premierNonVide(['/product/categories', '/product-categories']);
    }

    /** Groupes de catégories du réseau. */
    public static function productCategoryGroups(): array
    {
        // La route documentée d'abord : l'alias sans tiret n'existe pas au
        // swagger (09/11/2026) et coûtait un 404 à chaque lecture.
        return self::premierNonVide(['/product-category-groups', '/product/category-groups']);
    }

    /**
     * Premier chemin qui rend une réponse exploitable — objet OU liste.
     * `premierNonVide()` ne convient pas ici : ces endpoints rendent des
     * objets (un P&L, un jeu d'indicateurs), pas des collections.
     */
    /** Variantes tombées avant celle qui a répondu — diagnostic d'un repli. */
    public static array $lastFallbacks = [];

    private static function premierObjet(array $paths): ?array
    {
        $essais = [];
        self::$lastFallbacks = [];
        foreach ($paths as $p) {
            $r = self::get($p);
            if (is_array($r) && $r !== []) {
                self::$lastPath = $p;
                // Un repli réussi masque l'échec de la route dédiée : sans
                // cette trace, on croit lire la bonne source alors qu'on lit la
                // suivante. C'est exactement ce qui a caché le mauvais mois.
                self::$lastFallbacks = $essais;
                return $r;
            }
            // On garde la trace de CHAQUE variante tentée : quand rien ne
            // répond, la seule information utile est la liste de ce qui a été
            // essayé et ce que chacun a renvoyé.
            $e = (string) self::$lastError;
            $essais[] = (strlen($p) > 120 ? substr($p, 0, 120) . '…' : $p) . ' → '
                . (preg_match('/HTTP (\d+)(.*)$/s', $e, $m) ? $m[1] . substr($m[2], 0, 140) : 'vide');
        }
        self::$lastPath = null;
        self::$lastError = 'aucune variante ne répond — ' . implode(' · ', $essais);
        return null;
    }

    /**
     * Convention de période du panel : `date_from` / `date_to`.
     *
     * L'API l'a dit elle-même — « Invalid date_from/date_to range » — après
     * que j'aie essayé `period`+`date` sur la foi de son code. Deux bornes,
     * rien d'autre : ajouter `from`/`to` en doublon brouillait la lecture et
     * faisait retomber /pnl sur la période courante.
     */
    private static function bornes(string $periode, string $date): array
    {
        $ts = strtotime($date);
        $du = $periode === 'jour' ? $date
            : ($periode === 'semaine' ? date('Y-m-d', strtotime('monday this week', $ts))
                                      : date('Y-m-01', $ts));
        return ['date_from' => $du, 'date_to' => $date];
    }

    private static function q(string $periode, string $date, array $extra = []): string
    {
        return http_build_query($extra + self::bornes($periode, $date));
    }

    /** Indicateurs de vente d'une boutique (CA, tickets, panier, produits/client). */
    public static function salesKpis(int $shopId, string $periode, string $date): ?array
    {
        $q = self::q($periode, $date);
        // La route documentée d'abord : la variante /consultant/… n'existe pas
        // au swagger (09/11/2026) et coûtait un 404 à chaque lecture.
        return self::premierObjet([
            '/shops/' . $shopId . '/statistics/sales/kpis?' . $q,
            '/consultant/shops/' . $shopId . '/statistics/sales/kpis?' . $q,
        ]);
    }

    /**
     * Indicateurs de TOUTES les boutiques en un appel.
     * Sert le positionnement réseau : un appel au lieu d'un par boutique, et
     * surtout des chiffres calculés de la même façon pour tout le monde.
     */
    /**
     * Indicateurs de toutes les boutiques sur des bornes explicites.
     * Sert la comparaison N-1 : on repose la MÊME question sur l'exercice
     * précédent, plutôt que de déduire l'écart d'une source qui ne compterait
     * pas de la même façon.
     */
    public static function shopsSalesKpisEntre(string $du, string $au): ?array
    {
        return self::premierObjet([
            '/consultant/shops/sales-kpis?' . http_build_query(['date_from' => $du, 'date_to' => $au]),
        ]);
    }

    /** Liste des boutiques avec leurs intitulés — /consultant/shops. */
    public static function consultantShops(): ?array
    {
        return self::premierObjet(['/consultant/shops']);
    }

    public static function shopsSalesKpis(string $periode, string $date): ?array
    {
        $q = self::q($periode, $date);
        return self::premierObjet([
            '/consultant/shops/sales-kpis?' . $q,
            '/consultant/shops/sales-kpis',
        ]);
    }

    /**
     * Compte de résultat d'une boutique.
     *
     * Le panel expose une route PAR granularité — /pnl/daily, /pnl/monthly —
     * en plus de la route générique. C'est la route dédiée qui est essayée
     * d'abord : la générique ignorait la date transmise et rendait toujours la
     * période courante, ce qui donnait des chiffres justes sur la mauvaise
     * période.
     */
    public static function pnl(int $shopId, string $periode, string $date): ?array
    {
        $base = '/consultant/shops/' . $shopId . '/pnl';
        $chemins = [];
        if ($periode === 'mois') {
            // « Invalid monthly P&L range (maximum 24 months) » : cette route
            // raisonne en MOIS ENTIERS. Lui passer le 1er → 14 juillet, un mois
            // tronqué, la faisait échouer — et le repli silencieux sur la route
            // générique rendait alors la journée courante.
            // « maximum 24 months » : la borne se compte en MOIS. Des dates
            // complètes, même alignées sur le mois, restent refusées — on
            // essaie donc l'identifiant de mois, puis l'année et le mois.
            //
            // Le swagger (09/11/2026) nomme les bornes de cette route `from` et
            // `to` — aucun des essais ci-dessous ne les envoyait, ce qui peut
            // suffire à expliquer le « Invalid monthly P&L range ». Elles
            // passent donc en premier, au mois puis en dates pleines.
            $chemins[] = $base . '/monthly?' . http_build_query([
                'from' => date('Y-m', strtotime($date)),
                'to'   => date('Y-m', strtotime($date)),
            ]);
            $chemins[] = $base . '/monthly?' . http_build_query([
                'from' => date('Y-m-01', strtotime($date)),
                'to'   => date('Y-m-t', strtotime($date)),
            ]);
            $chemins[] = $base . '/monthly?' . http_build_query([
                'date_from' => date('Y-m', strtotime($date)),
                'date_to'   => date('Y-m', strtotime($date)),
            ]);
            $chemins[] = $base . '/monthly?' . http_build_query([
                'year' => (int) date('Y', strtotime($date)), 'month' => (int) date('n', strtotime($date)),
            ]);
            $chemins[] = $base . '/monthly?' . http_build_query([
                'date_from' => date('Y-m-01', strtotime($date)),
                'date_to'   => date('Y-m-t', strtotime($date)),
            ]);
        } elseif ($periode === 'jour') {
            // `from` / `to` : les noms du swagger pour /pnl/daily.
            $chemins[] = $base . '/daily?' . http_build_query(['from' => $date, 'to' => $date]);
            $chemins[] = $base . '/daily?' . http_build_query(['date_from' => $date, 'date_to' => $date]);
        }
        $chemins[] = $base . '?' . self::q($periode, $date);
        return self::premierObjet($chemins);
    }

    /**
     * Ventes par catégorie — la ventilation colorée par niveau de marge.
     * C'est cet endpoint qui doit porter le food cost, absent du /pnl.
     */
    public static function categorySales(int $shopId, string $periode, string $date): ?array
    {
        $q = self::q($periode, $date, ['shop_id' => $shopId]);
        return self::premierObjet([
            '/consultant/shops/category-sales?' . $q,
            '/consultant/shops/' . $shopId . '/category-sales?' . self::q($periode, $date),
        ]);
    }

    /**
     * Ventes mensuelles du réseau — la série qui alimente le graphique
     * budget/réel de l'écran Exploitation, à la source du panel plutôt que
     * recalculée de notre côté.
     */
    public static function monthlySales(string $du, string $au): ?array
    {
        // Les routes « monthly » du panel raisonnent en mois PLEINS : une borne
        // haute au 16 du mois est refusée (« Invalid monthly sales range »).
        // On aligne donc sur le premier et le dernier jour du mois.
        $d1 = date('Y-m-01', strtotime($du));
        $d2 = date('Y-m-t', strtotime($au));
        // `from` / `to` : les noms du swagger (09/11/2026). Les essais en
        // date_from / date_to « ne répondaient pas » — mesuré.
        return self::premierObjet([
            '/consultant/shops/monthly-sales?' . http_build_query(['from' => $d1, 'to' => $d2]),
            '/consultant/shops/monthly-sales?' . http_build_query(['date_from' => $d1, 'date_to' => $d2]),
            '/consultant/shops/monthly-sales?' . http_build_query(['date_from' => $du, 'date_to' => $au]),
        ]);
    }

    /** Catalogue produit du panel — candidat pour l'analyse par référence. */
    public static function produits(): ?array
    {
        return self::premierObjet(['/products', '/consultant/products']);
    }

    /** Indicateurs trimestriels du réseau. */
    public static function salesKpisQuarterly(string $du, string $au): ?array
    {
        $q = http_build_query(['date_from' => $du, 'date_to' => $au]);
        return self::premierObjet([
            '/consultant/shops/sales-kpis/quarterly?' . $q,
            '/consultant/shops/sales-kpis/quarterly',
        ]);
    }

    /** Ventes par catégorie sur des bornes explicites (réseau). */
    public static function categorySalesEntre(string $du, string $au): ?array
    {
        // Sans `shop_id`, cette route ne répond pas (mesuré : code 0). Avec, elle
        // rend TOUTES les boutiques — le paramètre sert d'autorisation, pas de
        // filtre, et la réponse reste bien celle du réseau.
        $q = http_build_query(['shop_id' => 2, 'date_from' => $du, 'date_to' => $au]);
        return self::premierObjet(['/consultant/shops/category-sales?' . $q]);
    }

    /** Synthèse P&L de toutes les boutiques. */
    public static function pnlSummary(string $periode, string $date): ?array
    {
        return self::premierObjet(['/consultant/shops/pnl-summary?' . self::q($periode, $date)]);
    }

    /** Heatmap de marge d'une boutique. */
    public static function marginHeatmap(int $shopId, string $periode, string $date): ?array
    {
        return self::premierObjet([
            '/consultant/shops/' . $shopId . '/margin-heatmap?' . self::q($periode, $date),
        ]);
    }

    /**
     * Même heatmap sur des bornes explicites. Le volet `days` (CA et marge
     * BRUTE par jour) permet d'agréger par mois côté cockpit : c'est la seule
     * source du food cost par magasin — le P&L mensuel ne porte pas le poste
     * matière (ticket T5a du panel).
     */
    public static function marginHeatmapEntre(int $shopId, string $du, string $au): ?array
    {
        // MESURÉ : cette route ignore date_from/date_to en silence et rend
        // alors LE JOUR SEUL — les totaux passaient pour un mois et valaient
        // une journée. Seuls `from`/`to` sont honorés (echo dans la réponse).
        $q = http_build_query(['from' => $du, 'to' => $au]);
        return self::premierObjet(['/consultant/shops/' . $shopId . '/margin-heatmap?' . $q]);
    }

    /** Gammes saisonnières du réseau. */
    public static function availabilityPeriods(): array
    {
        return self::premierNonVide([
            '/product-availability-periods',
            '/product/availability-periods',
        ]);
    }

    /**
     * Intitulés traduits des gammes saisonnières.
     * Le réseau est bilingue : la table d'alias de la base est vide, l'API
     * est donc la seule source connue pour le néerlandais.
     */
    public static function periodNameAliases(): array
    {
        return self::premierNonVide([
            '/product-availability-periods/name-aliases',
            '/product/availability-periods/name-aliases',
        ]);
    }

    /** Références rattachées à une gamme saisonnière. */
    public static function periodProducts(int $periodId): array
    {
        if ($periodId <= 0) { return []; }
        return self::premierNonVide([
            '/product-availability-periods/' . $periodId . '/products',
            '/product/availability-periods/' . $periodId . '/products',
        ]);
    }

    /** Références rattachées à une catégorie. */
    public static function categoryProducts(int $categoryId): array
    {
        if ($categoryId <= 0) { return []; }
        return self::premierNonVide([
            '/product-categories/' . $categoryId . '/products',
            '/product/categories/' . $categoryId . '/products',
        ]);
    }

    /** Catalogue produits, lu une fois par requête (sert aux photos de référence). */
    private static ?array $dispo = null;

    /** Coût matière par produit, mémoïsé : plusieurs écrans le demandent. */
    private static ?array $couts = null;
    /** Le coût matière de chaque magasin, par produit — [sid => [pid => coût]], lu avec la moyenne. */
    private static array $coutsParMagasin = [];

    /**
     * Coût matière (food cost) par produit, lu chez le panel.
     *
     * GET /shops/{ref}/products/available porte sur chaque ligne
     * recipe_cost_net (« 4.44 ») et recipe_cost_gross (« 4.80 »). Le NET
     * d'abord : c'est la nature de calculated_cost_net, la référence des
     * recettes locales — mélanger les deux fausserait la marge ; le brut ne
     * sert que si le net manque. Moyenne des boutiques du compte, zéros
     * écartés — un coût à 0 signifie « pas encore calculé », pas « gratuit ».
     * Le cache $dispo est partagé avec les photos de référence : une boutique
     * déjà lue ne se relit pas.
     *
     * @return array<int, float>
     */
    public static function coutsMatiere(): array
    {
        if (self::$couts !== null) { return self::$couts; }
        self::$couts = [];
        if (!self::configured()) { return self::$couts; }

        $ids = [];
        foreach (self::consultantShops() ?? [] as $sh) {
            $id = (int) ($sh['id'] ?? 0);
            if ($id > 0) { $ids[] = $id; }
        }
        if (self::$dispo === null) { self::$dispo = []; }
        $chemins = [];
        foreach ($ids as $sid) {
            if (!isset(self::$dispo[$sid])) { $chemins[$sid] = '/shops/' . $sid . '/products/available'; }
        }
        foreach (self::getParallele($chemins) as $sid => $r) {
            self::$dispo[$sid] = is_array($r) ? self::liste($r) : [];
        }

        $somme = []; $n = [];
        foreach ($ids as $sid) {
            self::$coutsParMagasin[$sid] = [];
            foreach (self::$dispo[$sid] ?? [] as $p) {
                $pid = 0;
                foreach (['id', 'product_id', 'id_product'] as $k) {
                    if (isset($p[$k]) && is_numeric($p[$k])) { $pid = (int) $p[$k]; break; }
                }
                if ($pid <= 0) { continue; }
                $c = 0.0;
                foreach (['recipe_cost_net', 'recipe_cost_gross'] as $k) {
                    if (isset($p[$k]) && is_numeric($p[$k]) && (float) $p[$k] > 0) { $c = (float) $p[$k]; break; }
                }
                if ($c <= 0) { continue; }
                self::$coutsParMagasin[$sid][$pid] = round($c, 3);
                $somme[$pid] = ($somme[$pid] ?? 0.0) + $c;
                $n[$pid]     = ($n[$pid] ?? 0) + 1;
            }
        }
        foreach ($somme as $pid => $s) { self::$couts[$pid] = round($s / $n[$pid], 3); }
        return self::$couts;
    }

    /** Le coût matière PAR MAGASIN — [sid => [pid => coût]] — tel que products/available le chiffre pour chacun. */
    public static function coutsMatiereParMagasin(): array
    {
        self::coutsMatiere();
        return self::$coutsParMagasin;
    }

    /**
     * Photo de la fiche technique d'un produit — à mettre en face de la photo
     * prise en boutique : un contrôle qualité se juge par comparaison.
     *
     * UNIQUEMENT PAR IDENTIFIANT, comme le panel : rapprocher sur l'intitulé
     * ferait refuser un produit correct avec l'air d'une preuve.
     *
     * @return array{nom:string, url:?string}|null
     */
    /**
     * Le visuel de RÉFÉRENCE d'un produit contrôlé.
     *
     * LA chaîne (spec du 23/08) : l'id PRODUIT d'une tâche n'est PAS un id de
     * recette. GET /shops/{ref}/products/available porte les deux sur la même
     * ligne ({ id: 2130006, name: …, id_recipe: 573 }) ; c'est id_recipe qui
     * s'adresse à GET /recipes/{id_recipe}, dont le visuel se lit dans
     * shop_photo_path — sinon main_photo_path, sinon photo_1..3 (l'ordre du
     * webshop). Le chemin est résolu contre photoBase (réglage panelApi),
     * sinon l'hôte du panel sans /api/vN. La recette rend aussi un
     * id_product : pas une source, une CORROBORATION — s'il contredit le
     * produit contrôlé, aucune photo plutôt qu'une référence trompeuse (un
     * mauvais visuel fait refuser un produit correct). Un maillon absent →
     * url null, et l'écran écrit « Pas de photo. ».
     */
    public static function productPhoto(int $productId, int $shopId = 0): ?array
    {
        if ($productId <= 0) { return null; }

        $nom = ''; $recette = 0;
        if ($shopId > 0) {
            foreach (self::produitsDisponibles($shopId) as $p) {
                $pid = null;
                foreach (['id', 'product_id', 'id_product'] as $k) {
                    if (isset($p[$k]) && is_numeric($p[$k])) { $pid = (int) $p[$k]; break; }
                }
                if ($pid !== $productId) { continue; }
                foreach (['name', 'product_name', 'label', 'title', 'nom', 'designation'] as $k) {
                    if (!empty($p[$k]) && is_string($p[$k])) { $nom = trim($p[$k]); break; }
                }
                foreach (['id_recipe', 'recipe_id', 'idRecipe'] as $k) {
                    if (!empty($p[$k]) && is_numeric($p[$k])) { $recette = (int) $p[$k]; break; }
                }
                break;
            }
        }

        $path = null;
        if ($recette > 0) {
            $r = self::get('/recipes/' . $recette);
            if (is_array($r)) {
                $d = $r;
                foreach (['data', 'recipe'] as $k) {
                    if (isset($d[$k]) && is_array($d[$k])) { $d = $d[$k]; }
                }
                $rp = null;
                foreach (['id_product', 'product_id', 'productId'] as $k) {
                    if (isset($d[$k]) && is_numeric($d[$k])) { $rp = (int) $d[$k]; break; }
                }
                if ($rp === null || $rp === $productId) {
                    foreach (['shop_photo_path', 'main_photo_path', 'photo_1', 'photo_2', 'photo_3'] as $k) {
                        $path = self::texteProfond($d, $k);
                        if ($path !== null) { break; }
                    }
                }
            }
        }

        $url = null;
        if ($path !== null) {
            $url = preg_match('#^https?://#i', $path) ? $path
                 : self::photosBase() . '/' . ltrim($path, '/');
        }
        return ['nom' => $nom !== '' ? $nom : ('Produit #' . $productId), 'url' => $url];
    }

    /**
     * Les visuels de plusieurs produits d'un coup — [id produit => {nom, url}].
     * Même chaîne que productPhoto (products/available → /recipes/{id} →
     * shop_photo_path…), mais les recettes se lisent en parallèle : le
     * planogramme en demande des dizaines, un par un cela prenait une demi-minute.
     */
    public static function productPhotos(array $productIds, int $shopId): array
    {
        $recettes = []; $noms = [];
        foreach (self::produitsDisponibles($shopId) as $p) {
            $pid = null;
            foreach (['id', 'product_id', 'id_product'] as $k) { if (isset($p[$k]) && is_numeric($p[$k])) { $pid = (int) $p[$k]; break; } }
            if ($pid === null || !in_array($pid, $productIds, true)) { continue; }
            foreach (['name', 'product_name', 'label', 'title', 'nom', 'designation'] as $k) { if (!empty($p[$k]) && is_string($p[$k])) { $noms[$pid] = trim($p[$k]); break; } }
            foreach (['id_recipe', 'recipe_id', 'idRecipe'] as $k) { if (!empty($p[$k]) && is_numeric($p[$k])) { $recettes[$pid] = (int) $p[$k]; break; } }
        }
        $chemins = [];
        foreach ($recettes as $pid => $rid) { $chemins[(string) $pid] = '/recipes/' . $rid; }
        $res = $chemins ? self::getParallele($chemins, 6) : [];
        $out = [];
        foreach ($productIds as $pid) {
            $url = null;
            $d = $res[(string) $pid] ?? null;
            if (is_array($d)) {
                foreach (['data', 'recipe'] as $k) { if (isset($d[$k]) && is_array($d[$k])) { $d = $d[$k]; } }
                $url = self::recettePhotoUrl($d, $pid);
            }
            $out[$pid] = ['nom' => $noms[$pid] ?? ('Produit #' . $pid), 'url' => $url];
        }
        return $out;
    }

    /**
     * Les visuels de plusieurs produits par leur RECETTE, connue d'avance —
     * [id produit => {nom, url}] pour [id produit => id recette].
     *
     * L'id_recipe est sur la fiche produit (`product.id_recipe`, le `recetteId`
     * du catalogue) : inutile de le chercher dans products/available d'une
     * boutique, qui ne rend que ce que CETTE boutique vend — un produit absent
     * du premier magasin y restait sans photo. Même lecture de la recette que
     * productPhotos (shop_photo_path, sinon main_photo_path, sinon photo_1..3)
     * et même corroboration : un id_product de recette qui contredit le produit
     * ne donne aucune photo plutôt qu'une photo trompeuse.
     *
     * @param array<int,int> $recettes id produit → id recette
     * @return array<int,array{nom:string,url:?string}>
     */
    public static function recipePhotos(array $recettes): array
    {
        $chemins = [];
        foreach ($recettes as $pid => $rid) {
            if ((int) $pid > 0 && (int) $rid > 0) { $chemins[(int) $pid] = '/recipes/' . (int) $rid; }
        }
        if (!$chemins) { return []; }
        $res = self::getParallele($chemins, 6);
        // Tout muet : le plus souvent un jeton périmé, que la lecture en parallèle ne
        // renouvelle pas. Une lecture simple (qui se reconnecte sur un 401), puis on
        // relit — sans quoi chaque produit serait noté « sans photo » pour sept jours.
        if (!array_filter($res, 'is_array') && self::get((string) reset($chemins)) !== null) {
            $res = self::getParallele($chemins, 6);
        }
        $out = [];
        foreach ($chemins as $pid => $_) {
            $nom = ''; $url = null;
            $d = $res[$pid] ?? null;
            if (is_array($d)) {
                foreach (['data', 'recipe'] as $k) { if (isset($d[$k]) && is_array($d[$k])) { $d = $d[$k]; } }
                foreach (['name', 'recipe_name', 'label', 'title', 'nom'] as $k) { if (!empty($d[$k]) && is_string($d[$k])) { $nom = trim($d[$k]); break; } }
                $url = self::recettePhotoUrl($d, $pid);
            }
            $out[$pid] = ['nom' => $nom, 'url' => $url];
        }
        return $out;
    }

    /**
     * Le visuel d'une recette déjà déballée : shop_photo_path, sinon
     * main_photo_path, sinon photo_1..3, résolu contre photoBase. null si la
     * recette n'a pas de visuel, ou si son id_product contredit le produit.
     */
    private static function recettePhotoUrl(array $d, int $pid): ?string
    {
        $rp = null;
        foreach (['id_product', 'product_id', 'productId'] as $k) { if (isset($d[$k]) && is_numeric($d[$k])) { $rp = (int) $d[$k]; break; } }
        if ($rp !== null && $rp !== $pid) { return null; }
        $path = null;
        foreach (['shop_photo_path', 'main_photo_path', 'photo_1', 'photo_2', 'photo_3'] as $k) { $path = self::texteProfond($d, $k); if ($path !== null) { break; } }
        if ($path === null) { return null; }
        return preg_match('#^https?://#i', $path) ? $path : self::photosBase() . '/' . ltrim($path, '/');
    }

    /**
     * GET /shops/{ref}/products/available — chaque ligne produit porte id ET
     * id_recipe. En cache par boutique le temps de la requête.
     */
    public static function produitsDisponibles(int $shopId): array
    {
        if (self::$dispo === null) { self::$dispo = []; }
        if (!isset(self::$dispo[$shopId])) {
            // Toutes les pages (28/11/2026) : la première seule s'arrêtait à 500 produits.
            self::$dispo[$shopId] = self::toutes('/shops/' . $shopId . '/products/available');
        }
        return self::$dispo[$shopId];
    }

    /** L'hôte des photos : réglage photoBase, sinon l'hôte du panel nu. */
    private static function photosBase(): string
    {
        $c = self::config();
        if (($c['photoBase'] ?? '') !== '') { return $c['photoBase']; }
        return rtrim(preg_replace('#/api/v\d+$#', '', $c['base']), '/');
    }

    /** Première valeur TEXTE d'une clé, à n'importe quelle profondeur. */
    private static function texteProfond(array $d, string $cle): ?string
    {
        if (isset($d[$cle]) && is_string($d[$cle]) && trim($d[$cle]) !== '') { return trim($d[$cle]); }
        foreach ($d as $v) {
            if (is_array($v)) {
                $t = self::texteProfond($v, $cle);
                if ($t !== null) { return $t; }
            }
        }
        return null;
    }

    /**
     * Toutes les pages d'une liste du panel (28/11/2026) : GET /products ne rendait que sa première page — 500
     * produits, alors que le réseau en a plus (vu par la dictée de Troop). Demande ?page=1, 2, … (per_page=$parPage,
     * comme /sales-corrections) et s'arrête sur une page plus courte que demandé (la dernière : le panel rend 500
     * lignes par défaut, il accepte donc des pages de 500), vide, ou qui n'apporte aucune ligne nouvelle (une API qui
     * ignore la pagination renvoie la même page : arrêt à la deuxième). Une liste de moins de $parPage lignes reste
     * donc lue en UN appel, comme avant. Une première page refusée (422…) : repli sur l'appel sans pagination.
     * $max pages au plus. $lire : la lecture d'un chemin (les tests).
     *
     * @return list<array>
     */
    public static function toutes(string $path, int $parPage = 500, int $max = 40, ?callable $lire = null): array
    {
        $lire ??= static fn (string $p) => self::get($p);
        $sep = str_contains($path, '?') ? '&' : '?';
        $out = []; $vus = [];
        for ($page = 1; $page <= $max; $page++) {
            $r = $lire($path . $sep . http_build_query(['page' => $page, 'per_page' => $parPage]));
            if (!is_array($r)) {
                if ($page === 1) { $r = $lire($path); return is_array($r) ? self::liste($r) : []; }
                break;
            }
            $neufs = 0; $l = self::liste($r);
            foreach ($l as $x) {
                $k = isset($x['id']) && is_scalar($x['id']) ? 'id:' . $x['id'] : 'h:' . md5((string) json_encode($x));
                if (isset($vus[$k])) { continue; }
                $vus[$k] = true; $out[] = $x; $neufs++;
            }
            if ($neufs === 0 || count($l) < $parPage) { break; }
        }
        return $out;
    }

    /** Déballe une enveloppe API ({data:…}, {items:…}, liste nue…). */
    public static function liste(array $d): array
    {
        if (array_is_list($d)) { return array_values(array_filter($d, 'is_array')); }
        foreach (['data', 'items', 'tasks', 'results', 'rows', 'content', 'checklists', 'products', 'grouped_products'] as $k) {
            if (isset($d[$k]) && is_array($d[$k])) {
                $sous = self::liste($d[$k]);
                if ($sous !== []) { return $sous; }
            }
        }
        return [];
    }
}
