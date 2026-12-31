<?php
declare(strict_types=1);
/*
 * ERP complet servi par « php -S » sur 127.0.0.1 contre une base jetable (structure et données de référence de
 * TFB_TEST_SOURCE_DB, migrations en attente appliquées) : pour vérifier une vraie requête, de index.php à la réponse.
 * Rien ne sort : MAIL_DELIVERY_MODE=log_only, aucune clé. La base et le serveur sont supprimés à la fin.
 */
final class HttpErp
{
    public PDO $db;
    public string $tmp;
    public int $port;
    /** @var resource */
    private $server;

    public function __construct(private string $database)
    {
        $source = getenv('TFB_TEST_SOURCE_DB') ?: 'erp';
        $dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
        $user = getenv('TFB_TEST_USER') ?: 'root';
        $pass = getenv('TFB_TEST_PASS') ?: '';
        $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
        $root = new PDO($dsn . ';charset=utf8mb4', $user, $pass, $options);
        $root->exec("DROP DATABASE IF EXISTS {$database}");
        $root->exec("CREATE DATABASE {$database} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
        $root->exec('SET FOREIGN_KEY_CHECKS = 0');
        $q = $root->prepare("SELECT table_name FROM information_schema.tables WHERE table_schema = ? AND table_type = 'BASE TABLE'");
        $q->execute([$source]);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $t) {
            $root->exec("CREATE TABLE {$database}.`{$t}` LIKE {$source}.`{$t}`");
            // Données de référence seulement : une vraie base peut servir de source, ses clients et commandes ne sont pas copiés.
            if (preg_match('/^n_(prod_param|prod_role|prod_role_permission|position|position_home|position_menu|page_access|schema_migration|mail_rule)$/', $t)) $root->exec("INSERT INTO {$database}.`{$t}` SELECT * FROM {$source}.`{$t}`");
        }
        $root->exec("USE {$database}");
        (new App\Services\Workshop\Migration\MigrationRunner($root, dirname(__DIR__, 2) . '/migrations/tfb'))->apply();
        $this->db = $root;

        $this->tmp = sys_get_temp_dir() . '/' . $database . '_' . getmypid();
        @mkdir($this->tmp);
        $public = dirname(__DIR__, 2) . '/public';
        file_put_contents($this->tmp . '/router.php', "<?php\n\$p = parse_url(\$_SERVER['REQUEST_URI'], PHP_URL_PATH);\nif (str_starts_with(\$p, '/assets/') && is_file(" . var_export($public, true) . " . \$p)) return false;\n\$_GET['url'] = ltrim(\$p, '/');\n\$_SERVER['SCRIPT_NAME'] = '/index.php';\nrequire " . var_export($public . '/index.php', true) . ";\n");
        $this->port = 20000 + getmypid() % 10000;
        $host = preg_match('/unix_socket=([^;]+)/', $dsn, $m) ? 'localhost;unix_socket=' . $m[1] : (preg_match('/host=([^;]+)/', $dsn, $m) ? $m[1] : '127.0.0.1');
        $env = ['PATH' => (string) getenv('PATH'), 'DB_HOST' => $host, 'DB_NAME' => $database, 'DB_USER' => $user, 'DB_PASS' => $pass, 'APP_URL' => "http://127.0.0.1:{$this->port}",
            'MAIL_DELIVERY_MODE' => 'log_only', 'COHABITATION' => '0', 'TWIG_CACHE_DIR' => $this->tmp . '/twig'];
        $this->server = proc_open([PHP_BINARY, '-d', 'variables_order=EGPCS', '-d', 'session.save_path=' . $this->tmp, '-d', 'log_errors=1', '-d', 'error_log=' . $this->tmp . '/php.log',
            '-S', "127.0.0.1:{$this->port}", '-t', $public, $this->tmp . '/router.php'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', $this->tmp . '/server.log', 'w']], $pipes, $public, $env);
        for ($i = 0; $i < 60 && !@fsockopen('127.0.0.1', $this->port); $i++) usleep(100000);
        register_shutdown_function([$this, 'close']);
    }

    /** Session ouverte pour ce compte (créé s'il manque) ; $positionCode : code du poste ; null = administrateur (prod_admin) ; '' = sans poste. */
    public function user(int $id, ?string $positionCode): string
    {
        $this->db->prepare("INSERT IGNORE INTO user (id, name, surname, displayed_name, email, phone, permission, login, password) VALUES (?, 'Test', 'Test', ?, ?, '1', 0, ?, 'x')")
            ->execute([$id, 'Test ' . $id, "t{$id}@x.test", 'test' . $id]);
        if ($positionCode === null) $this->db->exec("INSERT INTO n_prod_user_role (id_user, role_code) SELECT {$id}, 'prod_admin' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM n_prod_user_role WHERE id_user = {$id})");
        elseif ($positionCode !== '') $this->db->prepare('REPLACE INTO n_user_position (id_user, id_position) SELECT ?, id FROM n_position WHERE code = ?')->execute([$id, $positionCode]);
        $sid = 'test' . $id . 'sid' . str_repeat('0', 16);
        $row = $this->db->query('SELECT * FROM user WHERE id = ' . $id)->fetch();
        file_put_contents($this->tmp . '/sess_' . $sid, 'USER|' . serialize($row));
        return $sid;
    }

    /** @return array{status:int, body:string, json:mixed, location:?string} */
    public function request(string $method, string $path, ?string $sid = null, mixed $body = null, array $headers = []): array
    {
        $h = $headers;
        if ($sid !== null) $h[] = 'Cookie: ERPSESSID=' . $sid;
        $ch = curl_init("http://127.0.0.1:{$this->port}{$path}");
        if ($body !== null) {
            if (is_array($body) && in_array('X-Form: 1', $headers, true)) $body = http_build_query($body);
            else { $h[] = 'Content-Type: application/json'; $body = json_encode($body); }
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60, CURLOPT_PROXY => '']);
        $head = '';
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($c, string $line) use (&$head): int { $head .= $line; return strlen($line); });
        $out = (string) curl_exec($ch);
        $r = ['headers' => $head, 'status' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE), 'body' => $out, 'json' => json_decode($out, true), 'location' => curl_getinfo($ch, CURLINFO_REDIRECT_URL) ?: null];
        curl_close($ch);
        return $r;
    }

    public function log(): string
    {
        return (string) @file_get_contents($this->tmp . '/php.log');
    }

    public function close(): void
    {
        if (is_resource($this->server)) { proc_terminate($this->server); proc_close($this->server); }
        try { $this->db->exec("DROP DATABASE IF EXISTS {$this->database}"); } catch (Throwable) {}
        exec('rm -rf ' . escapeshellarg($this->tmp));
    }
}
