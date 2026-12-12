<?php
require_once __DIR__ . '/cles.php';
/**
 * Langue du candidat — tout ce qu'on lui envoie part dans SA langue
 * (français, néerlandais, anglais). Demande client, oct. 2026.
 *
 * COPIE IDENTIQUE dans trois applications déployées séparément mais qui
 * partagent la même base : app/crm/api/lib/, app/api/ (espace candidat) et
 * app/franchise/api/ (page franchise). Modifier les trois ensemble ;
 * tools/check-traduction.sh échoue si elles divergent.
 *
 * Principe :
 *  - Le FRANÇAIS est la source unique. Un modèle (e-mail d'étape, SMS…) ne
 *    s'écrit qu'une fois, en français.
 *  - tr_text() rend sa version NL ou EN : d'abord la table crm_translations
 *    (une traduction relue/corrigée par l'équipe — « manuel » — l'emporte
 *    toujours), sinon une traduction IA mise en cache, sinon le français.
 *  - La clé est l'empreinte du texte français : corriger le français
 *    redemande une traduction, une ancienne ne peut pas partir par erreur.
 *  - Les {variables}, liens, e-mails et lignes « 👉 Libellé : URL » sont
 *    vérifiés après traduction : si l'IA en a perdu un, on garde le français
 *    plutôt qu'envoyer un message cassé.
 *  - Les textes FIXES du code (boutons, pieds de page, rendez-vous…) ne
 *    passent pas par l'IA : tr_ui() les sert depuis un dictionnaire.
 */
if (!function_exists('tr_lang')) {

/** Langue normalisée : 'fr' (défaut), 'nl' ou 'en'. */
function tr_lang($v): string
{
    $v = strtolower(substr(trim((string) $v), 0, 2));
    return in_array($v, ['nl', 'en'], true) ? $v : 'fr';
}

/** Libellé humain d'une langue, dans la langue de l'équipe (français). */
function tr_lang_label(string $lang): string
{
    return ['fr' => 'français', 'nl' => 'néerlandais', 'en' => 'anglais'][tr_lang($lang)];
}

function tr_ensure(PDO $pdo): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS crm_translations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            src_hash CHAR(40) NOT NULL,
            lang CHAR(2) NOT NULL,
            src MEDIUMTEXT NOT NULL,
            txt MEDIUMTEXT NOT NULL,
            origin VARCHAR(10) NOT NULL DEFAULT 'ia',
            updated_by VARCHAR(160) NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_tr (src_hash, lang)
        ) DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) { error_log('crm_translations: ' . $e->getMessage()); }
}

/** Empreinte d'un texte source (fins de ligne normalisées). */
function tr_hash(string $fr): string
{
    return sha1(str_replace("\r\n", "\n", $fr));
}

function tr_setting(PDO $pdo, string $k): ?string
{
    if (cles_est($k) && ($c = cles_lire($pdo, $k)) !== null) return $c;   // erp_cles d’abord
    try {
        $st = $pdo->prepare('SELECT svalue FROM crm_settings WHERE skey = ?');
        $st->execute([$k]);
        $v = $st->fetchColumn();
        return $v === false || $v === null || $v === '' ? null : (string) $v;
    } catch (Throwable $e) { return null; }
}

/** La traduction connue d'un texte : ['txt' => …, 'origin' => 'ia'|'manuel'] ou null. */
function tr_lookup(PDO $pdo, string $fr, string $lang): ?array
{
    tr_ensure($pdo);
    try {
        $st = $pdo->prepare('SELECT txt, origin, updated_by, updated_at FROM crm_translations WHERE src_hash = ? AND lang = ?');
        $st->execute([tr_hash($fr), tr_lang($lang)]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    } catch (Throwable $e) { return null; }
}

/** Enregistre une traduction ('manuel' = relue par l'équipe, prioritaire). */
function tr_store(PDO $pdo, string $fr, string $lang, string $txt, string $origin = 'ia', ?string $by = null): void
{
    tr_ensure($pdo);
    $lang = tr_lang($lang);
    if ($lang === 'fr') return;
    try {
        $pdo->prepare('INSERT INTO crm_translations (src_hash, lang, src, txt, origin, updated_by) VALUES (?,?,?,?,?,?)
                       ON DUPLICATE KEY UPDATE txt = VALUES(txt), origin = VALUES(origin), updated_by = VALUES(updated_by), src = VALUES(src)')
            ->execute([tr_hash($fr), $lang, $fr, $txt, $origin === 'manuel' ? 'manuel' : 'ia', $by]);
    } catch (Throwable $e) { error_log('tr_store: ' . $e->getMessage()); }
}

/** Retire une traduction (la suivante sera regénérée). */
function tr_forget(PDO $pdo, string $fr, string $lang): void
{
    tr_ensure($pdo);
    try { $pdo->prepare('DELETE FROM crm_translations WHERE src_hash = ? AND lang = ?')->execute([tr_hash($fr), tr_lang($lang)]); }
    catch (Throwable $e) { /* sans gravité */ }
}

/** Ce qui doit traverser la traduction intact : variables, liens, e-mails. */
function tr_invariants(string $s): array
{
    preg_match_all('/\{\{?\s*[A-Za-z0-9_]+\s*\}?\}|https?:\/\/[^\s<>"\']+|[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/u', $s, $m);
    $v = array_map('trim', $m[0]);
    sort($v);
    return $v;
}

function tr_ai_key(PDO $pdo): ?string
{
    if (function_exists('ai_key')) { $k = ai_key(); if ($k) return $k; }
    return tr_setting($pdo, 'anthropic_api_key') ?: (getenv('ANTHROPIC_API_KEY') ?: null);
}

function tr_ai_model(PDO $pdo): string
{
    if (function_exists('ai_model')) return ai_model();
    return tr_setting($pdo, 'ai_model') ?: 'claude-opus-5';
}

/**
 * Ce que l'API a répondu en refusant (« not_found_error: model: … ») — pour le
 * journal : un « HTTP 400 » seul ne dit ni le modèle inconnu, ni le crédit
 * épuisé. Jamais la clé : elle n'est pas dans la réponse.
 */
function tr_ai_erreur($resp): string
{
    $e = is_string($resp) ? (json_decode($resp, true)['error'] ?? null) : null;
    if (!is_array($e)) return '';
    return ' — ' . mb_substr(trim(($e['type'] ?? '') . ': ' . ($e['message'] ?? ''), ' :'), 0, 240);
}

/* ------------------------------------------------------------------------
 * DeepL : premier moteur quand sa clé est posée (erp_cles « deepl_api_key »,
 * Paramètres → Connexions → Intelligence artificielle), l'IA Anthropic ensuite.
 * Même cache, même origine « ia » (à relire), même contrôle des invariants.
 * ------------------------------------------------------------------------ */

function tr_deepl_key(PDO $pdo): ?string
{
    $k = tr_setting($pdo, 'deepl_api_key') ?: (getenv('DEEPL_API_KEY') ?: '');
    $k = trim((string) $k);
    return $k !== '' ? $k : null;
}

/** Adresse de l'API : une clé Free finit par « :fx ». DEEPL_BASE pour les essais. */
function tr_deepl_base(string $key): string
{
    $b = getenv('DEEPL_BASE');
    if ($b) return rtrim($b, '/');
    return str_ends_with($key, ':fx') ? 'https://api-free.deepl.com' : 'https://api.deepl.com';
}

/** Un appel à DeepL : [code HTTP, réponse décodée]. */
function tr_deepl_appel(string $key, string $chemin, ?array $corps = null): array
{
    if (!function_exists('curl_init')) return [0, null];
    $ch = curl_init(tr_deepl_base($key) . $chemin);
    $o = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 60,
        CURLOPT_HTTPHEADER     => ['Authorization: DeepL-Auth-Key ' . $key, 'Content-Type: application/json', 'User-Agent: atelierby-crm/1.0'],
    ];
    if ($corps !== null) { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = json_encode($corps, JSON_UNESCAPED_UNICODE); }
    curl_setopt_array($ch, $o);
    $r = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, is_string($r) ? json_decode($r, true) : null];
}

/** Plan et compteur du mois (jamais la clé) : null sans clé. */
function tr_deepl_etat(PDO $pdo): ?array
{
    $key = tr_deepl_key($pdo);
    if (!$key) return null;
    [$code, $u] = tr_deepl_appel($key, '/v2/usage');
    return [
        'plan'    => str_ends_with($key, ':fx') ? 'free' : 'pro',
        'ok'      => $code === 200,
        'code'    => $code,
        'utilise' => (int) ($u['character_count'] ?? 0),
        'limite'  => (int) ($u['character_limit'] ?? 0),
    ];
}

/**
 * Prépare un texte pour DeepL : variables, liens et e-mails deviennent des balises
 * <x i="n"/> que DeepL laisse en place (tag_handling xml). Un texte qui porte déjà du
 * HTML part en html, ses invariants dans <span translate="no">.
 * @return array{0:string,1:array,2:string} texte, invariants, mode (xml|html)
 */
function tr_deepl_proteger(string $t): array
{
    $inv = [];
    $html = (bool) preg_match('/<\/?[a-z][a-z0-9]*\b[^>]*>/i', $t);
    $re = '/\{\{?\s*[A-Za-z0-9_]+\s*\}?\}|https?:\/\/[^\s<>"\']+|[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/u';
    if ($html) {
        $out = preg_replace_callback($re, function ($m) use (&$inv) { $inv[] = $m[0]; return '<span translate="no">' . $m[0] . '</span>'; }, $t);
        return [(string) $out, $inv, 'html'];
    }
    $parts = preg_split($re, $t, -1, PREG_SPLIT_OFFSET_CAPTURE) ?: [[$t, 0]];
    preg_match_all($re, $t, $m);
    $out = '';
    foreach ($parts as $i => [$txt]) {
        $out .= htmlspecialchars($txt, ENT_NOQUOTES | ENT_XML1, 'UTF-8');
        if (isset($m[0][$i])) { $out .= '<x i="' . count($inv) . '"/>'; $inv[] = $m[0][$i]; }
    }
    return [$out, $inv, 'xml'];
}

function tr_deepl_restaurer(string $t, array $inv, string $mode): ?string
{
    if ($mode === 'html') return preg_replace('/<span translate="no">(.*?)<\/span>/us', '$1', $t);
    $ok = true;
    $t = preg_replace_callback('/<x\s+i="(\d+)"\s*\/>/', function ($m) use ($inv, &$ok) {
        if (!isset($inv[(int) $m[1]])) { $ok = false; return ''; }
        return $inv[(int) $m[1]];
    }, $t);
    if (!$ok || $t === null || preg_match('/<\/?x\b/', $t)) return null;
    return html_entity_decode($t, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

/**
 * Traduction DeepL d'une liste de textes, dans l'ordre (null = non traduit). Chaque
 * texte est découpé en lignes (les sauts de ligne gardés tels quels), 50 segments par
 * appel. $contexte = phrase qui situe les textes (paramètre `context` de DeepL, non
 * facturé). Une traduction qui perd une variable, un lien ou un e-mail est refusée.
 */
function tr_deepl_lot(PDO $pdo, array $frs, string $lang, string $contexte = ''): array
{
    $frs = array_values(array_map('strval', $frs));
    $res = array_fill(0, count($frs), null);
    $key = tr_deepl_key($pdo);
    if (!$frs || !$key || !in_array($lang, ['nl', 'en'], true)) return $res;
    $cible = $lang === 'nl' ? 'NL' : 'EN-GB';
    // segments : [i du texte, n° de ligne, texte protégé, invariants, mode]
    $segs = []; $lignes = [];
    foreach ($frs as $i => $fr) {
        $html = (bool) preg_match('/<\/?[a-z][a-z0-9]*\b[^>]*>/i', $fr);
        $ls = $html ? [$fr] : preg_split('/\n/', str_replace("\r\n", "\n", $fr));
        $lignes[$i] = $ls;
        foreach ($ls as $n => $l) {
            if (trim($l) === '') continue;
            // Blancs du début et de la fin gardés hors traduction.
            preg_match('/^\s*/u', $l, $a); preg_match('/\s*$/u', $l, $z);
            $coeur = trim($l);
            [$p, $inv, $mode] = tr_deepl_proteger($coeur);
            $segs[] = ['i' => $i, 'n' => $n, 'p' => $p, 'inv' => $inv, 'mode' => $mode, 'a' => $a[0] ?? '', 'z' => $z[0] ?? ''];
        }
    }
    $trad = [];
    foreach (['xml', 'html'] as $mode) {
        $liste = array_values(array_filter(array_keys($segs), fn($k) => $segs[$k]['mode'] === $mode));
        foreach (array_chunk($liste, 50) as $lot) {
            $corps = ['text' => array_map(fn($k) => $segs[$k]['p'], $lot), 'source_lang' => 'FR', 'target_lang' => $cible,
                'tag_handling' => $mode, 'preserve_formatting' => true];
            if ($mode === 'xml') $corps['ignore_tags'] = ['x'];
            if ($lang === 'nl') $corps['formality'] = 'prefer_more';
            if ($contexte !== '') $corps['context'] = $contexte;
            [$code, $r] = tr_deepl_appel($key, '/v2/translate', $corps);
            if ($code !== 200 || !isset($r['translations']) || count($r['translations']) !== count($lot)) {
                error_log("tr_deepl $lang: HTTP $code" . (is_array($r) && isset($r['message']) ? ' — ' . mb_substr((string) $r['message'], 0, 200) : ''));
                continue;
            }
            foreach ($lot as $j => $k) {
                $t = tr_deepl_restaurer((string) ($r['translations'][$j]['text'] ?? ''), $segs[$k]['inv'], $mode);
                if ($t !== null && trim($t) !== '') $trad[$k] = $segs[$k]['a'] . trim($t) . $segs[$k]['z'];
            }
        }
    }
    $parSeg = [];
    foreach ($segs as $k => $s) $parSeg[$s['i']][$s['n']] = $k;
    foreach ($frs as $i => $fr) {
        if (trim($fr) === '') continue;
        $ls = $lignes[$i]; $ok = true;
        foreach (($parSeg[$i] ?? []) as $n => $k) {
            if (!isset($trad[$k])) { $ok = false; break; }
            $ls[$n] = $trad[$k];
        }
        if (!$ok) continue;
        $out = implode("\n", $ls);
        if (tr_invariants($out) !== tr_invariants($fr)) { error_log("tr_deepl $lang: variables ou liens perdus"); continue; }
        $res[$i] = $out;
    }
    return $res;
}

/**
 * Traduction IA brute. null = pas d'IA configurée, ou réponse inutilisable.
 * $genre = 'sms' : le texte part en SMS, facturé par tranche de 160
 * caractères — la traduction doit rester aussi brève que le français.
 */
function tr_ai(PDO $pdo, string $fr, string $lang, string $genre = ''): ?string
{
    if (tr_deepl_key($pdo)) {
        $d = tr_deepl_lot($pdo, [$fr], $lang, $genre === 'sms'
            ? "SMS court d'un réseau belge de franchise en boulangerie à un candidat franchisé."
            : "Message d'un réseau belge de franchise en boulangerie-pâtisserie (L'Atelier By) à un candidat franchisé.")[0];
        if ($d !== null) return $d;
    }
    $key = tr_ai_key($pdo);
    if (!$key || !function_exists('curl_init')) return null;
    $cible = $lang === 'nl'
        ? "le néerlandais de Belgique (Flandre), en vouvoyant (« u », jamais « je/jij »)"
        : "l'anglais (britannique), sur un ton professionnel et chaleureux";
    $prompt = "Tu traduis un message que L'Atelier By — réseau belge de franchise en boulangerie-pâtisserie — adresse à un candidat franchisé. "
        . "Traduis-le du français vers $cible.\n\nRègles STRICTES :\n"
        . "- Conserve à l'identique tout ce qui est entre accolades ({prenom}, {{lien}}, {date}…) : ce sont des variables remplacées plus tard.\n"
        . "- Conserve à l'identique les adresses web, les adresses e-mail, les emojis, les chiffres, les sauts de ligne et les balises HTML éventuelles.\n"
        . "- Sur une ligne de la forme « 👉 Libellé : URL », traduis seulement le libellé.\n"
        . "- Ne traduis pas les noms propres (L'Atelier By, noms de personnes, de villes, de rues).\n"
        . ($genre === 'sms'
            ? "- C'est un SMS, facturé par tranche de 160 caractères : formule-le aussi brièvement que le français (jamais plus long), sans formule de politesse ajoutée.\n"
            : '')
        . "- N'ajoute, ne retire et n'explique rien. Réponds UNIQUEMENT avec la traduction, sans guillemets.\n\n"
        . "Texte :\n" . mb_substr($fr, 0, 12000);
    $attendus = tr_invariants($fr);
    for ($essai = 0; $essai < 2; $essai++) {
        $ch = curl_init('https://api.anthropic.com/v1/messages');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['x-api-key: ' . $key, 'anthropic-version: 2023-06-01', 'content-type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode(['model' => tr_ai_model($pdo), 'max_tokens' => 4000, 'messages' => [['role' => 'user', 'content' => $prompt]]], JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT        => 60,
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($resp === false || $code >= 400) { error_log("tr_ai $lang: HTTP $code" . tr_ai_erreur($resp)); return null; }
        $data = json_decode((string) $resp, true);
        $out = '';
        foreach (($data['content'] ?? []) as $blk) if (($blk['type'] ?? '') === 'text') $out .= $blk['text'];
        $out = trim($out);
        if ($out === '') continue;
        // Fins et débuts de texte : on garde les blancs du français (un
        // corps qui commence par un saut de ligne le garde).
        preg_match('/^\s*/u', $fr, $a); preg_match('/\s*$/u', $fr, $z);
        $out = ($a[0] ?? '') . $out . ($z[0] ?? '');
        if (tr_invariants($out) === $attendus) return $out;
        error_log("tr_ai $lang: variables ou liens perdus, essai " . ($essai + 1));
    }
    return null;
}

/**
 * Traduction IA d'une LISTE de libellés courts, en UN appel.
 *
 * `tr_ai` traite un texte par appel : parfait pour un e-mail, beaucoup trop
 * lent pour un dossier d'implantation qui compte cent libellés (postes,
 * lignes de catalogue, rubriques comptables). Même cache (`crm_translations`,
 * origine « ia ») : une traduction relue ensuite l'emporte, comme partout.
 *
 * @param string $contexte  phrase qui situe les libellés (domaine, lecteur).
 * @return array<int, ?string> même ordre que $frs ; null = non traduit.
 */
function tr_ai_lot(PDO $pdo, array $frs, string $lang, string $contexte = ''): array
{
    $frs = array_values(array_map('strval', $frs));
    $out = array_fill(0, count($frs), null);
    if ($frs && tr_deepl_key($pdo)) {
        // DeepL d'abord ; ce qu'il n'a pas rendu passe à l'IA, dans le même ordre.
        $out = tr_deepl_lot($pdo, $frs, $lang, $contexte);
        foreach ($out as $i => $t) if ($t !== null) tr_store($pdo, $frs[$i], $lang, $t, 'ia');
        $reste = array_keys(array_filter($out, fn($t) => $t === null));
        if (!$reste) return $out;
        $ia = tr_ai_lot_anthropic($pdo, array_map(fn($i) => $frs[$i], $reste), $lang, $contexte);
        foreach ($reste as $j => $i) $out[$i] = $ia[$j];
        return $out;
    }
    return tr_ai_lot_anthropic($pdo, $frs, $lang, $contexte);
}

/** Le lot par l'IA Anthropic (le moteur d'avant DeepL). */
function tr_ai_lot_anthropic(PDO $pdo, array $frs, string $lang, string $contexte = ''): array
{
    $frs = array_values(array_map('strval', $frs));
    $out = array_fill(0, count($frs), null);
    $key = tr_ai_key($pdo);
    if (!$frs || !$key || !function_exists('curl_init')) return $out;
    $cible = $lang === 'nl' ? 'le néerlandais de Belgique (Flandre)' : "l'anglais (britannique)";
    $prompt = "Tu traduis des libellés courts du français vers $cible." . ($contexte !== '' ? " Contexte : $contexte" : '') . "\n\n"
        . "Règles STRICTES :\n"
        . "- Un libellé traduit par libellé, dans le même ordre.\n"
        . "- Emploie les termes techniques et comptables usuels de la langue cible.\n"
        . "- Ne traduis pas les noms propres, les marques ni les références de modèles ; garde les chiffres, unités et symboles.\n"
        . "- Réponds UNIQUEMENT avec un tableau JSON de chaînes, de même longueur que l'entrée, sans commentaire.\n\n"
        . "Libellés :\n" . json_encode($frs, JSON_UNESCAPED_UNICODE);
    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => ['x-api-key: ' . $key, 'anthropic-version: 2023-06-01', 'content-type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode(['model' => tr_ai_model($pdo), 'max_tokens' => 8000, 'messages' => [['role' => 'user', 'content' => $prompt]]], JSON_UNESCAPED_UNICODE),
        CURLOPT_TIMEOUT        => 90,
    ]);
    $resp = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($resp === false || $code >= 400) { error_log("tr_ai_lot $lang: HTTP $code" . tr_ai_erreur($resp)); return $out; }
    $data = json_decode((string) $resp, true);
    $txt = '';
    foreach (($data['content'] ?? []) as $blk) if (($blk['type'] ?? '') === 'text') $txt .= $blk['text'];
    $i0 = strpos($txt, '['); $i1 = strrpos($txt, ']');
    $liste = ($i0 !== false && $i1 !== false && $i1 > $i0) ? json_decode(substr($txt, $i0, $i1 - $i0 + 1), true) : null;
    // Une liste qui n'a pas la bonne longueur est décalée : pas une ligne n'est sûre.
    if (!is_array($liste) || count($liste) !== count($frs)) { error_log("tr_ai_lot $lang: réponse inutilisable"); return $out; }
    foreach (array_values($liste) as $i => $t) {
        if (!is_string($t) || trim($t) === '') continue;
        if (tr_invariants($t) !== tr_invariants($frs[$i])) continue;
        $out[$i] = trim($t);
        tr_store($pdo, $frs[$i], $lang, $out[$i], 'ia');
    }
    return $out;
}

/**
 * Le texte dans la langue demandée. Français, texte vide ou traduction
 * impossible : le texte français, tel quel. $ia = false : cache seulement
 * (pour un écran qui ne doit pas attendre l'IA).
 */
function tr_text(PDO $pdo, string $fr, $lang, bool $ia = true, string $genre = ''): string
{
    $lang = tr_lang($lang);
    if ($lang === 'fr' || trim($fr) === '') return $fr;
    $r = tr_lookup($pdo, $fr, $lang);
    if ($r) return (string) $r['txt'];
    if (!$ia) return $fr;
    $out = tr_ai($pdo, $fr, $lang, $genre);
    if ($out === null) return $fr;
    tr_store($pdo, $fr, $lang, $out, 'ia');
    return $out;
}

/** La traduction est-elle réellement disponible (pas de repli français) ? */
function tr_available(PDO $pdo, string $fr, $lang): bool
{
    $lang = tr_lang($lang);
    return $lang === 'fr' || trim($fr) === '' || tr_lookup($pdo, $fr, $lang) !== null;
}

/* ------------------------------------------------------------------------
 * Textes FIXES du code : jamais d'IA, un dictionnaire relu.
 * --------------------------------------------------------------------- */
function tr_dict(): array
{
    return [
        // Boutons des e-mails (mail_link_label).
        'btn.formulaire'   => ['fr' => 'Ici notre formulaire', 'nl' => 'Naar ons formulier', 'en' => 'Open our form'],
        'btn.conversation' => ['fr' => 'Ouvrir la conversation', 'nl' => 'Het gesprek openen', 'en' => 'Open the conversation'],
        'btn.calendrier'   => ['fr' => 'Ajouter à mon calendrier', 'nl' => 'Toevoegen aan mijn agenda', 'en' => 'Add to my calendar'],
        'btn.espace'       => ['fr' => 'Mon espace candidat', 'nl' => 'Mijn kandidatenruimte', 'en' => 'My candidate area'],
        // Pied de la mise en page.
        'mail.signature'   => ['fr' => 'Recrutement franchise', 'nl' => 'Rekrutering franchise', 'en' => 'Franchise recruitment'],
        'mail.adresse_par' => ['fr' => "Cet e-mail vous est adressé par L'Atelier By.", 'nl' => "Deze e-mail wordt u verstuurd door L'Atelier By.", 'en' => "This e-mail is sent to you by L'Atelier By."],
        // Rendez-vous (confirmation, annulation, invitation .ics).
        'rdv.objet'        => ['fr' => 'Votre rendez-vous — {quand}', 'nl' => 'Uw afspraak — {quand}', 'en' => 'Your appointment — {quand}'],
        'rdv.objet_annule' => ['fr' => 'Rendez-vous annulé — {quand}', 'nl' => 'Afspraak geannuleerd — {quand}', 'en' => 'Appointment cancelled — {quand}'],
        'rdv.bonjour'      => ['fr' => 'Bonjour {prenom},', 'nl' => 'Beste {prenom},', 'en' => 'Dear {prenom},'],
        'rdv.bonjour_seul' => ['fr' => 'Bonjour,', 'nl' => 'Beste,', 'en' => 'Hello,'],
        'rdv.confirme'     => ['fr' => 'Votre rendez-vous est confirmé : {quand}.', 'nl' => 'Uw afspraak is bevestigd: {quand}.', 'en' => 'Your appointment is confirmed: {quand}.'],
        'rdv.annule'       => ['fr' => 'Votre rendez-vous du {quand} est annulé. Nous revenons vers vous pour en fixer un nouveau.', 'nl' => 'Uw afspraak van {quand} is geannuleerd. We nemen contact met u op om een nieuwe vast te leggen.', 'en' => 'Your appointment on {quand} has been cancelled. We will get back to you to set a new one.'],
        'rdv.lieu'         => ['fr' => 'Lieu : {lieu}', 'nl' => 'Plaats: {lieu}', 'en' => 'Location: {lieu}'],
        'rdv.lieu_visio'   => ['fr' => 'en visioconférence', 'nl' => 'via videogesprek', 'en' => 'by video call'],
        'rdv.lieu_apreciser' => ['fr' => 'à préciser', 'nl' => 'nog te bepalen', 'en' => 'to be confirmed'],
        'rdv.type'         => ['fr' => 'Type : {type}', 'nl' => 'Soort: {type}', 'en' => 'Type: {type}'],
        'rdv.accueil'      => ['fr' => "Personne d'accueil : {nom}", 'nl' => 'Contactpersoon ter plaatse: {nom}', 'en' => 'Host: {nom}'],
        'rdv.annexes'      => ['fr' => 'Vous trouverez ci-joint les documents utiles à cet échange.', 'nl' => 'In bijlage vindt u de documenten voor dit gesprek.', 'en' => 'Please find attached the documents for this meeting.'],
        'rdv.annexe'       => ['fr' => 'Vous trouverez ci-joint le document utile à cet échange.', 'nl' => 'In bijlage vindt u het document voor dit gesprek.', 'en' => 'Please find attached the document for this meeting.'],
        'rdv.ics_joint'    => ['fr' => "L'invitation est jointe : ouvrez-la pour l'ajouter à votre agenda.", 'nl' => 'De uitnodiging zit in bijlage: open ze om ze aan uw agenda toe te voegen.', 'en' => 'The invitation is attached: open it to add it to your calendar.'],
        'rdv.salutation'   => ['fr' => "À très bientôt,\nL'équipe L'Atelier By", 'nl' => "Tot binnenkort,\nHet team van L'Atelier By", 'en' => "See you soon,\nThe L'Atelier By team"],
        'rdv.type.telephone' => ['fr' => 'Téléphone', 'nl' => 'Telefoon', 'en' => 'Phone call'],
        'rdv.type.visio'     => ['fr' => 'Visioconférence', 'nl' => 'Videogesprek', 'en' => 'Video call'],
        'rdv.type.physique'  => ['fr' => 'Visite physique', 'nl' => 'Bezoek ter plaatse', 'en' => 'In-person visit'],
        'rdv.titre_ics'    => ['fr' => "Rendez-vous L'Atelier By", 'nl' => "Afspraak L'Atelier By", 'en' => "L'Atelier By appointment"],
        // Signature (DocuSign).
        'sign.objet'       => ['fr' => 'À signer : {doc}', 'nl' => 'Te ondertekenen: {doc}', 'en' => 'To sign: {doc}'],
        // Mot de passe oublié (espace candidat).
        'mdp.objet'        => ['fr' => 'Votre accès à votre espace candidat', 'nl' => 'Uw toegang tot uw kandidatenruimte', 'en' => 'Access to your candidate area'],
        // Pièces jointes de préparation.
        'pj.preparation'   => ['fr' => 'Préparation — ', 'nl' => 'Voorbereiding — ', 'en' => 'Preparation — '],
    ];
}

/** Texte fixe dans la langue voulue, variables {x} remplacées. */
function tr_ui(string $key, $lang, array $vars = []): string
{
    $d = tr_dict()[$key] ?? null;
    $lang = tr_lang($lang);
    $s = $d ? ($d[$lang] ?? $d['fr']) : $key;
    foreach ($vars as $k => $v) $s = str_replace('{' . $k . '}', (string) $v, $s);
    return $s;
}

/** Date (et heure) en toutes lettres : « mardi 14 octobre 2026 à 10:00 ». */
function tr_date(int $ts, $lang, bool $heure = true): string
{
    $lang = tr_lang($lang);
    $jours = [
        'fr' => ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'],
        'nl' => ['zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag'],
        'en' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
    ][$lang];
    $mois = [
        'fr' => ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'],
        'nl' => ['', 'januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'],
        'en' => ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
    ][$lang];
    $j = $jours[(int) date('w', $ts)];
    $d = (int) date('j', $ts);
    $m = $mois[(int) date('n', $ts)];
    $y = date('Y', $ts);
    $h = date('H:i', $ts);
    if ($lang === 'en') return "$j $d $m $y" . ($heure ? " at $h" : '');
    if ($lang === 'nl') return "$j $d $m $y" . ($heure ? " om $h" : '');
    return "$j $d $m $y" . ($heure ? " à $h" : '');
}

/**
 * Contexte donné à l'IA pour un lot de libellés (`tr_ai_lot`). Le même mot
 * doit produire la même phrase, que la traduction parte du CRM (« Traduire les
 * textes manquants ») ou de la page lue par le candidat : sinon la première
 * des deux fixe la traduction avec un contexte différent de l'autre.
 */
function tr_contexte(string $cle): string
{
    return [
        'questionnaire' => "questionnaire de candidature à une franchise de boulangerie (L'Atelier By) : titre, introduction, questions, aides et choix de réponse lus par le candidat ; vouvoiement",
        'documents' => "textes des documents remis à un franchisé d'une boulangerie en franchise (L'Atelier By, Belgique) : formations et compétences, tâches avant l'ouverture, programme de fidélité ; vouvoiement, termes du contrat (Franchisegever, Franchisenemer, Verkooppunt)",
    ][$cle] ?? '';
}

/**
 * Annexes d'une étape (crm_stage_files) gardées pour un candidat selon SA
 * langue — la SEULE règle, lue par le CRM (aperçu et envoi), l'accusé
 * automatique de la page franchise et l'espace candidat.
 *
 * Chaque annexe porte `lang` : vide = toutes les langues, sinon fr / nl / en.
 * Le candidat reçoit les annexes « toutes langues » et celles de sa langue.
 * Si l'étape a des annexes réservées à une langue mais AUCUNE dans la sienne,
 * il reçoit la version française (la source, comme pour les textes) et chacune
 * est marquée `repli` = 'fr' : l'aperçu et le journal le disent — jamais de
 * français en silence, jamais une pièce perdue en silence non plus. L'ordre
 * des lignes est conservé.
 */
function tr_annexes_langue(array $rows, $lang): array
{
    $lang = tr_lang($lang);
    $de = static function (array $r): string {
        $l = strtolower(trim((string) ($r['lang'] ?? '')));
        return in_array($l, ['fr', 'nl', 'en'], true) ? $l : '';
    };
    $cible = $lang;
    $aLaSienne = false; $aFr = false;
    foreach ($rows as $r) {
        if ($de($r) === $lang) $aLaSienne = true;
        if ($de($r) === 'fr') $aFr = true;
    }
    if (!$aLaSienne && $lang !== 'fr' && $aFr) $cible = 'fr';
    $out = [];
    foreach ($rows as $r) {
        $l = $de($r);
        if ($l === '') { $out[] = $r; continue; }
        if ($l !== $cible) continue;
        if ($cible !== $lang) $r['repli'] = 'fr';
        $out[] = $r;
    }
    return $out;
}

}
