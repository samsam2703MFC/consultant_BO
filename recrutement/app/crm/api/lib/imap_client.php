<?php
declare(strict_types=1);

/*
 * Relève des e-mails SANS l'extension imap de PHP (client, 9 nov. 2026 : « j'ai des réponses de mail des agences
 * mais je les vois pas »). L'extension a quitté PHP 8.4 (elle vit en PECL) ; le serveur web est passé en 8.4 fin
 * août 2026 et n'a plus que php8.1-imap : depuis, `imap_open` n'existait plus et AUCUN e-mail n'était relevé
 * (dernier relevé : 6 août). Ce petit client parle IMAP lui-même (RFC 3501) par une connexion TLS : connexion,
 * EXAMINE (lecture seule : rien n'est marqué lu), UID SEARCH, UID FETCH BODY.PEEK[] ; puis le message est lu ici
 * (en-têtes, MIME, encodages, jeux de caractères). Aucune extension autre qu'openssl.
 */

/** Ouvre la boîte (lecture seule). Rend la connexion, ou une chaîne d'erreur. */
function imapc_ouvrir(string $host, int $port, string $user, string $pass, string $dossier = 'INBOX')
{
    $ctx = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'SNI_enabled' => true, 'peer_name' => $host]]);
    $err = 0; $msg = '';
    $s = @stream_socket_client("ssl://$host:$port", $err, $msg, 20, STREAM_CLIENT_CONNECT, $ctx);
    if (!$s) return "connexion impossible ($msg)";
    stream_set_timeout($s, 60);
    $accueil = (string) fgets($s, 8192);
    if (!preg_match('/^\* (OK|PREAUTH)/i', $accueil)) { fclose($s); return 'accueil du serveur illisible'; }
    $c = ['s' => $s, 'n' => 0];
    [$ok, $rep] = imapc_cmd($c, 'LOGIN ' . imapc_chaine($user) . ' ' . imapc_chaine($pass));
    if (!$ok) { fclose($s); return 'identifiants refusés : ' . mb_substr(trim(imapc_derniere_ligne($rep)), 0, 160); }
    [$ok, $rep] = imapc_cmd($c, 'EXAMINE ' . imapc_chaine($dossier));
    if (!$ok) { imapc_fermer($c); return 'dossier « ' . $dossier . ' » illisible'; }
    return $c;
}

function imapc_fermer(array $c): void
{
    try { imapc_cmd($c, 'LOGOUT'); } catch (Throwable $e) { /* rien */ }
    if (is_resource($c['s'])) fclose($c['s']);
}

/** Une chaîne IMAP entre guillemets (\ et " échappés) ; un littéral si elle porte des caractères hors ASCII. */
function imapc_chaine(string $v): string
{
    if (preg_match('/[\x00-\x1f\x7f-\xff]/', $v)) return '{' . strlen($v) . "}\r\n" . $v;
    return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $v) . '"';
}

/** Envoie une commande, lit jusqu'à la réponse étiquetée (littéraux {n} compris). Rend [ok, texte brut]. */
function imapc_cmd(array &$c, string $cmd): array
{
    $c['n']++;
    $tag = 'A' . str_pad((string) $c['n'], 4, '0', STR_PAD_LEFT);
    $s = $c['s'];
    // un littéral dans la commande (identifiants hors ASCII) : attendre « + » avant d'envoyer la suite
    $morceaux = preg_split('/(\{\d+\}\r\n)/', $cmd, -1, PREG_SPLIT_DELIM_CAPTURE);
    $envoi = $tag . ' ';
    foreach ($morceaux as $m) {
        $envoi .= $m;
        if (preg_match('/^\{\d+\}\r\n$/', $m)) {
            fwrite($s, $envoi);
            $envoi = '';
            $l = (string) fgets($s, 8192);
            if ($l === '' || $l[0] !== '+') return [false, $l];
        }
    }
    fwrite($s, $envoi . "\r\n");
    $tout = '';
    while (true) {
        $l = fgets($s, 65536);
        if ($l === false) return [false, $tout];
        // un littéral : lire exactement n octets, puis la suite de la ligne
        while (preg_match('/\{(\d+)\}\r\n$/', $l, $m)) {
            $tout .= $l;
            $reste = (int) $m[1];
            while ($reste > 0) {
                $b = fread($s, min(65536, $reste));
                if ($b === false || $b === '') return [false, $tout];
                $tout .= $b;
                $reste -= strlen($b);
            }
            $l = fgets($s, 65536);
            if ($l === false) return [false, $tout];
        }
        $tout .= $l;
        if (strncmp($l, $tag . ' ', strlen($tag) + 1) === 0) return [(bool) preg_match('/^' . $tag . ' OK/i', $l), $tout];
    }
}

function imapc_derniere_ligne(string $rep): string
{
    $l = preg_split('/\r?\n/', trim($rep));
    return (string) end($l);
}

/** UID des messages arrivés depuis `$depuis` (timestamp). */
function imapc_chercher(array &$c, int $depuis): array
{
    [$ok, $rep] = imapc_cmd($c, 'UID SEARCH SINCE ' . date('d-M-Y', $depuis));
    if (!$ok) return [];
    $uids = [];
    foreach (preg_split('/\r?\n/', $rep) as $l) if (preg_match('/^\* SEARCH\s*(.*)$/i', trim($l), $m)) foreach (preg_split('/\s+/', trim($m[1])) as $u) if (ctype_digit($u)) $uids[] = (int) $u;
    return $uids;
}

/** Le message brut (au plus `$max` octets), sans le marquer lu. */
function imapc_message(array &$c, int $uid, int $max = 800000): string
{
    [$ok, $rep] = imapc_cmd($c, "UID FETCH $uid (BODY.PEEK[]<0.$max>)");
    if (!$ok || !preg_match('/BODY\[\](?:<\d+>)? \{(\d+)\}\r\n/', $rep, $m, PREG_OFFSET_CAPTURE)) return '';
    return substr($rep, $m[0][1] + strlen($m[0][0]), (int) $m[1][0]);
}

/* ---- Lecture d'un message (RFC 5322 / MIME) ---- */

/** [en-têtes bruts, corps brut]. */
function imapc_couper(string $brut): array
{
    $p = preg_split('/\r?\n\r?\n/', $brut, 2);
    return [(string) ($p[0] ?? ''), (string) ($p[1] ?? '')];
}

/** Un en-tête (déplié), ou ''. */
function imapc_entete(string $entetes, string $nom): string
{
    $deplie = preg_replace('/\r?\n[ \t]+/', ' ', $entetes);
    return preg_match('/^' . preg_quote($nom, '/') . ':[ \t]*(.*)$/im', (string) $deplie, $m) ? trim($m[1]) : '';
}

/** Décode un en-tête encodé (=?utf-8?B?…?=) en UTF-8. */
function imapc_decoder_entete(string $s): string
{
    if ($s === '' || strpos($s, '=?') === false) return imapc_utf8($s, '');
    if (function_exists('iconv_mime_decode')) {
        $r = @iconv_mime_decode($s, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
        if (is_string($r) && $r !== '') return $r;
    }
    return (string) @mb_decode_mimeheader($s);
}

/** L'adresse de l'expéditeur, en minuscules. */
function imapc_adresse(string $from): string
{
    if (preg_match('/<([^<>\s]+@[^<>\s]+)>/', $from, $m)) return strtolower($m[1]);
    if (preg_match('/[A-Z0-9._%+\'-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $from, $m)) return strtolower($m[0]);
    return '';
}

function imapc_utf8(string $t, string $charset): string
{
    $cs = strtolower(trim($charset, "\"' "));
    if ($cs === '' || $cs === 'utf-8' || $cs === 'utf8' || $cs === 'us-ascii') {
        return mb_check_encoding($t, 'UTF-8') ? $t : (string) @mb_convert_encoding($t, 'UTF-8', 'Windows-1252');
    }
    $r = @mb_convert_encoding($t, 'UTF-8', $cs);
    if (is_string($r) && $r !== '') return $r;
    if (function_exists('iconv')) { $r = @iconv($cs, 'UTF-8//IGNORE', $t); if (is_string($r)) return $r; }
    return (string) @mb_convert_encoding($t, 'UTF-8', 'Windows-1252');
}

function imapc_param(string $valeur, string $nom): string
{
    return preg_match('/;\s*' . preg_quote($nom, '/') . '\s*=\s*(?:"([^"]*)"|([^;\s]+))/i', $valeur, $m) ? ($m[1] !== '' ? $m[1] : ($m[2] ?? '')) : '';
}

/** Le texte d'une partie (transfert et jeu de caractères décodés). */
function imapc_partie_texte(string $entetes, string $corps): string
{
    $enc = strtolower(imapc_entete($entetes, 'Content-Transfer-Encoding'));
    if ($enc === 'base64') $corps = (string) base64_decode(preg_replace('/\s+/', '', $corps));
    elseif ($enc === 'quoted-printable') $corps = quoted_printable_decode($corps);
    return imapc_utf8($corps, imapc_param(imapc_entete($entetes, 'Content-Type'), 'charset'));
}

/** Le texte lisible : la première partie text/plain, sinon text/html sans balises. Comme `imap_text_body`. */
function imapc_texte(string $brut): string
{
    $trouve = ['plain' => null, 'html' => null];
    $parcourir = function (string $partie, int $prof) use (&$parcourir, &$trouve): void {
        if ($prof > 6) return;
        [$h, $b] = imapc_couper($partie);
        $ct = imapc_entete($h, 'Content-Type');
        $type = strtolower(trim(explode(';', $ct)[0])) ?: 'text/plain';
        if (str_starts_with($type, 'multipart/')) {
            $bnd = imapc_param($ct, 'boundary');
            if ($bnd === '') return;
            $morceaux = explode('--' . $bnd, $b);
            array_shift($morceaux);                         // le préambule
            foreach ($morceaux as $mc) {
                if (str_starts_with($mc, '--')) break;      // la fin
                $parcourir(ltrim($mc, "\r\n"), $prof + 1);
            }
            return;
        }
        if (stripos(imapc_entete($h, 'Content-Disposition'), 'attachment') === 0) return;
        if ($type === 'text/plain' && $trouve['plain'] === null) $trouve['plain'] = imapc_partie_texte($h, $b);
        if ($type === 'text/html' && $trouve['html'] === null) $trouve['html'] = imapc_partie_texte($h, $b);
    };
    $parcourir($brut, 0);
    if ($trouve['plain'] !== null) $t = $trouve['plain'];
    elseif ($trouve['html'] !== null) $t = (string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) preg_replace('#<(style|script)\b.*?</\1>#is', '', $trouve['html'])), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    else $t = '';
    return trim(mb_substr($t, 0, 20000));
}
