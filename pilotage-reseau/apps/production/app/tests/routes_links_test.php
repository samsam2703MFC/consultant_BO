<?php
/**
 * Garde des adresses : la table de routes réelle (pages, API des tablettes, API entre systèmes) comparée à tout ce qui la cite.
 *  1. chaque route mène à une méthode publique qui existe et accepte ses paramètres ; chaque redirection à une page ;
 *  2. chaque vue nommée par un contrôleur ou une autre vue existe ;
 *  3. chaque lien, formulaire ou appel écrit dans les vues, le JavaScript et le PHP correspond à une route, avec la bonne
 *     méthode quand elle est écrite à côté (une page inconnue renvoie à l'accueil sans rien dire : personne ne le signale) ;
 *  4. chaque fichier de public/ cité (scripts, styles, images, polices, manifestes) existe.
 * Les morceaux calculés (« /clients/ » + id) valent n'importe quelle valeur. Lecture seule, sans base ni navigateur.
 */
declare(strict_types=1);
$root = dirname(__DIR__);
require_once $root . '/public/vendor/autoload.php';

use App\Core\Routes\Api\WorkshopApiRoutes;

// Textes qui commencent comme une adresse sans en être une : droit d'accès, racine d'un service externe, écran d'une même page.
const NOT_LINKS = [
    'App/Controllers/Web/Production/CapacityController.php' => ['/production/capacity/full'],
    'App/Controllers/Web/Recipe/RecipeInstructionController.php' => ['/recipe-instructions'],
    'App/Services/Client/Vies/ViesClient.php' => ['/api'],
    'App/Services/Forecast/PanelSeasonService.php' => ['/material-suppliers/§/analytics/raw-material-sales-all-shops'],
    'public/assets/js/mail.js' => ['/ajax/mail'],
    'public/assets/js/workshop/products.js' => ['/categories'],
];
const ANY = '§';       // morceau calculé
const ROOT_MARK = '¤'; // racine de l'application (ROOT, {{ root }}, at.root…) : ce qui suit est sûrement une adresse
const VERBS = 'GET|POST|PUT|PATCH|DELETE';

$fail = 0;
$count = ['routes' => 0, 'vues' => 0, 'liens' => 0, 'fichiers' => 0];
$problem = function (string $label) use (&$fail) { echo "FAIL {$label}\n"; $fail++; };

// --- 1. Routes ---------------------------------------------------------------------------------------------------------
final class RouteList extends FastRoute\RouteCollector
{
    public array $all = [];
    public function __construct() { parent::__construct(new FastRoute\RouteParser\Std(), new FastRoute\DataGenerator\GroupCountBased()); }
    public function addRoute($httpMethod, $route, $handler)
    {
        foreach ((array) $httpMethod as $m) $this->all[] = [$m, $this->currentGroupPrefix . $route, $handler];
        parent::addRoute($httpMethod, $route, $handler); // refuse une route déjà déclarée
    }
}
$web = new RouteList();
(require $root . '/App/Core/Routes/routes.php')($web);
$routes = $web->all;
$workshop = array_map(fn($r) => [$r[0], $r[1], ['controller' => $r[2], 'method' => $r[3], 'request' => true]], WorkshopApiRoutes::routes());
// Routes déclarées dans une classe (ApiRoutes) : lues dans le code, le répartiteur ne les rend pas.
preg_match_all("/addRoute\\('(" . VERBS . ")',\\s*'([^']+)',\\s*\\[\\s*'controller'\\s*=>\\s*([\\\\\\w]+)::class,\\s*'method'\\s*=>\\s*'(\\w+)'/",
    (string) file_get_contents($root . '/App/Core/Routes/ApiRoutes.php'), $m, PREG_SET_ORDER);
foreach ($m as $r) $routes[] = [$r[1], $r[2], ['controller' => ltrim($r[3], '\\'), 'method' => $r[4]]];

/** Adresse → segments : texte fixe, ou expression du paramètre ; les parties facultatives donnent plusieurs formes. */
$segments = function (string $path): array {
    static $parser = null;
    $parser ??= new FastRoute\RouteParser\Std();
    $forms = [];
    foreach ($parser->parse($path) as $parts) {
        $line = '';
        $vars = [];
        foreach ($parts as $p) {
            if (is_string($p)) { $line .= $p; continue; }
            $line .= "\x01" . count($vars) . "\x01";
            $vars[] = str_replace('#', '\#', $p[1]);
        }
        $forms[] = array_map(function (string $s) use ($vars) {
            if (!str_contains($s, "\x01")) return ['text' => $s, 'regex' => null];
            $re = '';
            foreach (explode("\x01", $s) as $i => $bit) $re .= $i % 2 ? '(?:' . $vars[(int) $bit] . ')' : preg_quote($bit, '#');
            return ['text' => null, 'regex' => "#^{$re}$#"];
        }, explode('/', ltrim($line, '/')));
    }
    return $forms;
};
$index = ['web' => [], 'workshop' => []]; // [segments, méthode]
$first = [];
foreach (['web' => $routes, 'workshop' => $workshop] as $kind => $list) {
    foreach ($list as [$method, $path, $handler]) {
        $count['routes']++;
        foreach ($segments($path) as $form) {
            $index[$kind][] = [$form, $method];
            if ($kind === 'web' && $form[0]['text'] !== null) $first[$form[0]['text']] = true;
            if ($kind === 'workshop') $index['web'][] = [$segments(WorkshopApiRoutes::PREFIX . $path)[0], $method];
        }
        if (isset($handler['redirect'])) continue;
        [$class, $action] = [$handler['controller'], $handler['method']];
        if (!class_exists($class)) { $problem("{$method} {$path} : la classe {$class} n'existe pas"); continue; }
        if (!method_exists($class, $action)) { $problem("{$method} {$path} : {$class}::{$action} n'existe pas"); continue; }
        $fn = new ReflectionMethod($class, $action);
        if (!$fn->isPublic()) $problem("{$method} {$path} : {$class}::{$action} n'est pas publique");
        if (isset($handler['request'])) continue;
        // Les paramètres de l'adresse sont transmis par leur nom.
        preg_match_all('/\{([A-Za-z_]\w*)\s*[:}]/', $path, $v);
        $names = [];
        foreach ($fn->getParameters() as $p) {
            $names[] = $p->getName();
            if (!$p->isOptional() && !in_array($p->getName(), $v[1], true)) $problem("{$method} {$path} : {$action}() attend \${$p->getName()}, absent de l'adresse");
        }
        foreach (array_diff($v[1], $names) as $extra) $problem("{$method} {$path} : {$action}() ne connaît pas le paramètre {{$extra}}");
    }
}

/** L'adresse (avec des morceaux calculés) correspond-elle à une route ? $open : une suite est ajoutée après. */
$matches = null;
$matches = function (string $path, bool $open, ?string $verb, string $kind) use (&$index, &$matches): bool {
    static $known = [];
    $key = "{$kind} {$verb} {$path} " . (int) $open;
    if (isset($known[$key])) return $known[$key];
    $want = explode('/', trim($path, '/') . ($open && str_ends_with($path, '/') ? '/' : ''));
    $same = function (string $w, array $s, bool $prefix) {
        if ($w === ANY || ($prefix && $w === '')) return true;
        $re = str_replace(ANY, '.+', preg_quote($w, '#'));
        if ($s['text'] !== null) return $w === $s['text'] || (($prefix || str_contains($w, ANY)) && preg_match("#^{$re}" . ($prefix ? '' : '$') . '#u', $s['text']) === 1);
        return str_contains($w, ANY) || $prefix || preg_match($s['regex'], $w) === 1;
    };
    $last = count($want) - 1;
    foreach ($index[$kind] as [$form, $method]) {
        if ($verb !== null && $method !== $verb) continue;
        if ($open ? count($form) <= $last : count($form) !== $last + 1) continue;
        foreach ($want as $i => $w) if (!$same($w, $form[$i], $open && $i === $last)) continue 2;
        return $known[$key] = true;
    }
    // « /clients§ » : le morceau calculé peut être la question (?q=…) ou rien.
    if (str_ends_with($path, ANY)) {
        $short = rtrim(mb_substr($path, 0, -1), '/');
        if ($short !== '' && $matches($short, false, $verb, $kind)) return $known[$key] = true;
    }
    return $known[$key] = false;
};
foreach ($web->all as [$method, $path, $handler]) {
    if (!isset($handler['redirect'])) continue;
    $target = preg_replace('/\{\w+\}/', ANY, (string) strtok($handler['redirect'], '?#'));
    if (!$matches($target, false, 'GET', 'web')) $problem("{$method} {$path} : redirige vers {$handler['redirect']}, qui n'existe pas");
}

// --- Lecture du code ---------------------------------------------------------------------------------------------------
$blank = fn(string $s) => str_repeat("\n", substr_count($s, "\n"));
/** Code sans commentaires (les lignes gardent leur numéro). */
$read = function (string $file) use ($blank): string {
    $s = (string) file_get_contents($file);
    if (str_ends_with($file, '.php')) {
        $out = '';
        foreach (token_get_all($s) as $t) $out .= is_array($t) ? (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true) ? $blank($t[1]) : $t[1]) : $t;
        $s = $out;
    }
    $s = preg_replace_callback('/\{#.*?#\}|<!--.*?-->|(?<![\w:"\'`*\/])\/\*.*?\*\/|^\s*\/\/[^\n]*/ms', fn($m) => $blank($m[0]), $s);
    // Attributs de documentation (#[Route(…)]) : la table de routes fait foi.
    return preg_replace('/^\s*#\[Route\([^\n]*$/m', '', $s);
};
/** Racine et morceaux calculés remplacés par ¤ et §. */
$normalise = function (string $s) use ($blank): string {
    $isRoot = fn(string $x) => preg_match('/^\s*(?:\w+\()?\s*\$?(?:\w+(?:\.|->))*(?:root|ROOT|rootUrl)\s*(?:\?\?\s*[\'"]{2}\s*)?\)?\s*(?:\|\s*\w+\s*)*$/', $x) === 1;
    // Un morceau calculé qui contient lui-même un lien ({{ x ? '/a' : '/b' }}) reste lisible.
    $piece = fn(string $x) => $isRoot(rtrim($x, "; \n")) ? ROOT_MARK . $blank($x) : (preg_match('#[¤"\'`]/\w#u', $x) ? "\x02{$x}\x02" : ANY . $blank($x));
    $s = preg_replace_callback('/\{\{(.*?)\}\}|<\?=(.*?)\?>/s', fn($m) => $piece($m[1] !== '' ? $m[1] : $m[2]), $s);
    $s = preg_replace('/' . ROOT_MARK . '\s*\+\s*([\'"`])/u', '$1' . ROOT_MARK, $s);
    for ($i = 0; $i < 6; $i++) { // ${…} de JavaScript, de l'intérieur vers l'extérieur
        $s = preg_replace_callback('/\$\{([^{}]*)\}/s', fn($m) => $piece($m[1]), $s, -1, $n);
        if (!$n) break;
    }
    $s = preg_replace('/(?<![\w.$])(?:\\\\?ROOT|\$?(?:\w+(?:\.|->))*(?:root|rootUrl)|\((?:\w+\.)*root\s*\|\|\s*[\'"]{2}\))\s*[.+~]\s*([\'"`])/', '$1' . ROOT_MARK, $s);
    // 'texte' . expression . 'texte'
    return preg_replace_callback('/([\'"`])\s*(?:\.(?!\.)|\+|~)\s*[^\'"`<>\n;]{1,90}?\s*(?:\.(?!\.)|\+|~)\s*\1/', fn($m) => ANY . $blank($m[0]), $s);
};

$files = [];
foreach (['App', 'public/assets', 'public/index.php', 'public/api.php', 'public/kiosk-sw.js', 'Bin'] as $dir) {
    $it = is_dir("{$root}/{$dir}") ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$dir}", FilesystemIterator::SKIP_DOTS)) : [new SplFileInfo("{$root}/{$dir}")];
    foreach ($it as $f) {
        $p = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
        if (!in_array($f->getExtension(), ['php', 'twig', 'js', 'css', 'webmanifest'], true) || str_contains($p, '.min.') || str_contains($p, '/vendor')) continue;
        $files[] = $p;
    }
}
sort($files);

// Règles d'accès et textes d'API : des débuts d'adresses, pas des liens.
$prefixes = ['App/Core/Web/PageAccess.php', 'App/Core/Web/AjaxAccess.php', 'App/Core/Web/Rail.php', 'App/Core/App.php'];
$checkFile = function (string $url, string $where) use ($root, $problem, &$count) {
    $count['fichiers']++;
    $path = $root . '/public' . $url;
    if (str_contains($url, ANY) ? !glob(str_replace(ANY, '*', $path)) : !is_file($path)) $problem("{$where} : le fichier {$url} n'existe pas");
};

foreach ($files as $p) {
    if (str_starts_with($p, 'App/Core/Routes/') || str_contains($p, 'OpenApi')) continue;
    $code = $read("{$root}/{$p}");
    $isView = str_starts_with($p, 'App/Views/');

    // --- 2. Vues nommées ---------------------------------------------------------------------------------------------
    if (str_starts_with($p, 'App/Controllers/') || $isView) {
        preg_match_all('/\$this->view\(\s*([\'"])([\w\/-]+)\1/', $code, $v);
        foreach (array_unique($v[2]) as $name) {
            $count['vues']++;
            if (!is_file("{$root}/App/Views/{$name}.view.php") && !is_file("{$root}/App/Views/{$name}.twig")) $problem("{$p} : la vue {$name} n'existe pas");
        }
        preg_match_all('/\{%-?\s*(?:extends|include|embed|import|from|use)\s+[\'"]([^\'"]+)[\'"]|\binclude\(\s*[\'"]([^\'"]+\.twig)[\'"]/', $isView ? $code : '', $v, PREG_SET_ORDER);
        foreach ($v as $x) {
            $count['vues']++;
            $name = $x[1] !== '' ? $x[1] : $x[2];
            if (!is_file("{$root}/App/Views/{$name}")) $problem("{$p} : le gabarit {$name} n'existe pas");
        }
        preg_match_all('/\b(?:require|include)(?:_once)?\s*\(?\s*__DIR__\s*\.\s*[\'"]([^\'"]+\.php)[\'"]/', $code, $v);
        foreach ($v[1] as $name) if (!is_file(dirname("{$root}/{$p}") . $name)) $problem("{$p} : le fichier inclus {$name} n'existe pas");
    }

    // --- 4. Fichiers cités par un style, un module ou un manifeste (adresse relative) ----------------------------------
    $relative = match (pathinfo($p, PATHINFO_EXTENSION)) {
        'css' => '/url\(\s*[\'"]?(?!data:|https?:|#|[\'"])([^\'")]+)/',
        'js' => '/\bimport\b[^;\'"\n]*[\'"](\.{1,2}\/[^\'"]+)[\'"]/',
        'webmanifest' => '/"src"\s*:\s*"([^"]+)"/',
        default => null,
    };
    if ($relative !== null && preg_match_all($relative, $code, $v)) {
        foreach (array_unique($v[1]) as $ref) {
            $count['fichiers']++;
            if (!is_file(dirname("{$root}/{$p}") . '/' . strtok($ref, '?#'))) $problem("{$p} : le fichier {$ref} n'existe pas");
        }
    }
    if (str_ends_with($p, '.css')) continue;

    // --- 3. Liens, formulaires, appels -------------------------------------------------------------------------------
    $text = $normalise($code);
    $workshopFile = str_contains($p, 'public/assets/js/') && (str_contains($p, '/workshop/') || str_contains($code, 'TfbApi') || str_contains($code, 'api.request'));
    preg_match_all('#(' . ROOT_MARK . '|["\'`])(/[A-Za-z0-9' . ANY . '_][A-Za-z0-9' . ANY . '_./%~-]*)#u', $text, $links, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    $seen = [];
    foreach ($links as $l) {
        [$mark, $path] = [$l[1][0], $l[2][0]];
        if (in_array($path, NOT_LINKS[$p] ?? [], true)) continue;
        $path = preg_replace('/%[a-z]?/', ANY, $path); // sprintf, LIKE
        $after = substr($text, $l[2][1] + strlen($l[2][0]), 160);
        $before = substr($text, max(0, $l[1][1] - 400), min(400, $l[1][1]));
        $where = $p . ':' . (substr_count($text, "\n", 0, $l[1][1]) + 1);
        if (preg_match('#^/(assets|resources)/#', $path)) {
            if (preg_match('#\.\w{2,11}$#', $path)) $checkFile($path, $where);
            continue;
        }
        if ($path === '/kiosk-sw.js') { $checkFile($path, $where); continue; }
        $segment = explode('/', $path)[1];
        $strict = $mark === ROOT_MARK && !str_starts_with($p, 'Bin/'); // Bin : $root est un dossier
        if (!$strict && in_array($p, $prefixes, true)) continue;
        // Suite d'une adresse coupée en deux ('/x/' . $id . '/edit'), ou droit d'une page vérifié (canSee, can_see) : pas un lien.
        if (!$strict && preg_match('/(?:[.+~]\s*|\b(?:canSee|can_see|visible|keyFor)\((?:[^,()]*(?:\([^()]*\))?[^,()]*,\s*)?)$/', $before) === 1) continue;
        // Début d'adresse : suite ajoutée après, ou comparaison (str_starts_with, preg_match).
        $open = preg_match('/^(?:["\'`]\s*(?:\.(?!\.)|\+|~|\)\s*(?:\.|\+))|[\x02$({<\\\\|\[*])/', $after) === 1 || str_ends_with($path, '/')
            || preg_match('/(?:str_starts_with\([^,()]*(?:\([^()]*\))?,\s*|startsWith\(|indexOf\()["\'`]?$/', $before . ($strict ? '' : $mark)) === 1;
        $verb = match (true) {
            preg_match('/^["\'`]?\s*,\s*(?:\{[^}]{0,60}?method:\s*)?["\'](' . VERBS . ')["\']/', $after, $x) === 1 => $x[1],
            preg_match('/["\'](' . VERBS . ')["\']\s*,\s*["\'`]?$/', $before, $x) === 1 => $x[1],
            preg_match('/<form\b([^<>]*)\baction=["\']?$/i', $before, $x) === 1 =>
                strtoupper(preg_match('/method=["\']?(\w+)/i', $x[1] . substr($after, 0, strcspn($after, '>')), $y) ? $y[1] : 'GET'),
            preg_match('/<a\b[^<>]*\bhref=["\']?$/i', $before) === 1, preg_match('/\bfetch\(["\'`]?$/', $before) === 1 && preg_match('/^["\'`]\)/', $after) === 1 => 'GET',
            default => null,
        };
        // Premier mot inconnu : une adresse seulement si elle est donnée comme telle ('url' => …, appel depuis une page).
        if (!$strict && !isset($first[$segment]) && !preg_match('/(?:[\'"](?:url|link|href)[\'"]\s*=>|\b(?:url|link|href)\s*:)\s*(?:[^,;=<>]{0,60}[?:(]\s*)?["\'`]?$/', $before)
            && ($verb === null || str_starts_with($p, 'App/Services/') || str_starts_with($p, 'App/Repositories/'))) continue;
        $key = "{$path}|{$verb}|" . (int) $open;
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $count['liens']++;
        if ($matches($path, $open, $verb, 'web') || ($workshopFile && !$strict && $matches($path, $open, $verb, 'workshop'))) continue;
        $problem("{$where} : " . ($verb ? "{$verb} " : '') . str_replace(ANY, '…', $path) . ($open ? '…' : '') . ' ne mène à aucune route');
    }
    // Adresse gardée dans une constante puis complétée plus loin : const url = '/ajax/x' … fetch(url + '/status').
    preg_match_all('#\b(?:const|let|var)\s+(\w+)\s*=\s*[^;\n]*?["\'`]' . ROOT_MARK . '?(/[A-Za-z0-9' . ANY . '_./-]+)["\'`](?!\s*[+.~])[^;\n]*;#u', $text, $kept, PREG_SET_ORDER);
    foreach ($kept as [, $name, $base]) {
        if ($workshopFile || !isset($first[explode('/', $base)[1]])) continue;
        preg_match_all('#(?<![\w.$])' . $name . '\s*\+\s*(["\'`])(/[A-Za-z0-9_./-]+)(["\'`?])\s*(\+)?#', $code, $ends, PREG_SET_ORDER);
        foreach ($ends as $e) {
            $count['liens']++;
            $path = rtrim($base, '/') . $e[2];
            if (!$matches($path, isset($e[4]), null, 'web')) $problem("{$p} : {$path} ({$name} + '{$e[2]}') ne mène à aucune route");
        }
    }
}

// Onglets, menu et adresses des tâches : listes de données, chaque entrée doit être une page.
foreach (App\Core\Web\PageTabs::GROUPS as $key => $g) {
    foreach ($g['tabs'] as $t) if (!$matches((string) strtok($t[0], '?#'), false, 'GET', 'web')) $problem("PageTabs {$key} : la page {$t[0]} n'existe pas");
}
$tablets = array_column(App\Core\Web\PageTabs::GROUPS['tablets']['tabs'], 0);
foreach ($web->all as [$method, $path, $handler]) {
    if ($method === 'GET' && str_starts_with($path, '/tablet/') && !in_array($path, $tablets, true)) $problem("Tablety : aucun onglet n'ouvre {$path}");
}
foreach (App\Core\Web\Rail::ITEMS as $key => $i) if (!$matches((string) strtok($i[3], '?#'), false, 'GET', 'web')) $problem("Rail {$key} : la page {$i[3]} n'existe pas");

echo ($fail ? "\n{$fail} FAIL" : 'all ok') . ' (' . implode(', ', array_map(fn($k, $n) => "{$n} {$k}", array_keys($count), $count)) . ")\n";
exit($fail ? 1 : 0);
