<?php
/**
 * Envoi d'e-mails pour l'espace candidat (notifications internes).
 *
 * Le corps de ce fichier est repris À L'IDENTIQUE de app/franchise/api/mailer.php
 * (lui-même copié du bloc SMTP de app/crm/api/index.php) : même client, mêmes
 * réglages (crm_settings), même habillage HTML. Les trois applications sont
 * déployées dans des dossiers séparés sur le serveur, elles ne peuvent donc pas
 * partager un fichier ; en cas de modification, reporter le changement partout.
 */
declare(strict_types=1);
require_once __DIR__ . '/cles.php';

/** Lecture d'un réglage du CRM (crm_settings) — partagé par les deux apps. */
if (!function_exists('setting')) {
    function setting(string $key): ?string
    {
        if (cles_est($key) && ($c = cles_lire(db(), $key)) !== null) return $c;   // crm_keys (chiffrée) d'abord
        try {
            $st = db()->prepare('SELECT svalue FROM crm_settings WHERE skey = ?');
            $st->execute([$key]);
            $v = $st->fetchColumn();
            return ($v === false || $v === null || $v === '') ? null : (string) $v;
        } catch (Throwable $e) { return null; }
    }
}


/** True when an SMTP host + sender address are configured. */
function smtp_configured(): bool
{
    return setting('smtp_host') !== null && setting('smtp_from') !== null;
}

/**
 * Send a plain-text e-mail through the configured SMTP server (fsockopen;
 * STARTTLS or implicit SSL + AUTH LOGIN). Returns true on success; on failure
 * fills $err with a short reason.
 */
/**
 * @param array $attachments Liste de ['filename' => string, 'mime' => string, 'data' => raw bytes].
 */
/* ---- Habillage HTML des e-mails (charte L'Atelier By, compatible messageries) ---- */

/** URL absolue du site (réglable, sinon déduite de la requête). */
function mail_base_url(): string
{
    $u = trim((string) setting('site_url'));
    if ($u !== '') return rtrim($u, '/');
    $scheme = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    return $scheme . '://' . $host;
}

/** URL absolue du logo pour les e-mails (les messageries exigent une URL absolue). */
function mail_logo_url(): string
{
    $u = trim((string) setting('mail_logo_url'));
    return $u !== '' ? $u : mail_base_url() . '/crm/img/logo.png';
}


/** @font-face Gotham (URL absolue) — pour les messageries qui chargent les polices web ;
 *  les autres retombent proprement sur la pile système via font-family. */
function mail_font_css(): string
{
    $b = mail_base_url();
    return "@font-face{font-family:'Gotham';src:url('" . $b . "/crm/fonts/Gotham_Regular_New.otf') format('opentype');font-weight:400;font-style:normal;}"
        . "@font-face{font-family:'Gotham';src:url('" . $b . "/crm/fonts/Gotham_Medium.otf') format('opentype');font-weight:500 800;font-style:normal;}";
}

/** Les e-mails sortants sont-ils habillés en HTML ? (par défaut : oui). */
function mail_html_enabled(): bool
{
    $v = setting('mail_html');
    return $v === null ? true : in_array((string) $v, ['1', 'true', 'on'], true);
}

/** Mise en page e-mail par défaut — charte, à base de tableaux + styles en ligne. */
function default_mail_layout(): string
{
    return <<<'HTML'
<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light only"><style>{{police}}</style></head>
<body style="margin:0;padding:0;background:#F4EFE8;-webkit-text-size-adjust:100%;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F4EFE8;">
<tr><td align="center" style="padding:24px 12px;">
  <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:600px;max-width:600px;background:#ffffff;border-radius:14px;overflow:hidden;border-top:4px solid #8D1D2C;font-family:'Gotham',-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
    <tr><td style="padding:28px 32px 8px;">
      <img src="{{logo}}" alt="L'Atelier By" width="150" style="display:block;border:0;height:auto;max-width:150px;">
    </td></tr>
    <tr><td style="padding:14px 32px 28px;color:#232220;font-size:15px;line-height:1.6;">
      {{contenu}}
    </td></tr>
    <tr><td style="padding:18px 32px;background:#F9F6F1;border-top:1px solid #ececec;color:#8A847C;font-size:12px;line-height:1.5;">
      <strong style="color:#232220;">L'Atelier By</strong> — Recrutement franchise<br>
      <a href="mailto:franchise@atelierby.be" style="color:#8D1D2C;text-decoration:none;">franchise@atelierby.be</a>
    </td></tr>
  </table>
  <div style="color:#B8B2A8;font-size:11px;padding:14px 0;font-family:'Gotham',-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">Cet e-mail vous est adressé par L'Atelier By.</div>
</td></tr>
</table>
</body></html>
HTML;
}

/** Convertit un corps texte (avec sauts de ligne) en HTML e-mail : paragraphes, <br>, liens. */
function text_to_email_html(string $text): string
{
    $html = '';
    foreach (preg_split('/\n{2,}/', trim($text)) as $raw) {
        $raw = trim((string) $raw);
        if ($raw === '') continue;
        // Bloc « 👉 Libellé : URL » seul sur sa ligne → bouton charte centré.
        if (preg_match('#^👉\s*(.+?)\s*:\s*(https?://\S+)$#u', $raw, $m)) {
            $lbl = htmlspecialchars($m[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $url = htmlspecialchars($m[2], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:8px 0 20px;"><tr><td align="center">'
                . '<a href="' . $url . '" style="display:inline-block;width:300px;max-width:92%;box-sizing:border-box;text-align:center;background:#8D1D2C;color:#ffffff;text-decoration:none;font-weight:600;font-size:14px;padding:13px 18px;border-radius:999px;font-family:\'Gotham\',-apple-system,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;">' . $lbl . '</a>'
                . '</td></tr></table>';
            continue;
        }
        $b = htmlspecialchars($raw, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $b = preg_replace('#(https?://[^\s<]+)#', '<a href="$1" style="color:#8D1D2C;">$1</a>', $b);
        $html .= '<p style="margin:0 0 14px;">' . str_replace("\n", '<br>', $b) . '</p>';
    }
    return $html !== '' ? $html : '<p style="margin:0;">&nbsp;</p>';
}

/** Injecte le contenu HTML dans la mise en page e-mail ; résout {{logo}} (URL absolue) et {{contenu}}. */
function apply_mail_layout(string $layout, string $contentHtml): string
{
    $l = trim($layout) !== '' ? $layout : default_mail_layout();
    $l = preg_replace_callback('/\{\{?\s*police\s*\}?\}/', fn() => mail_font_css(), $l);
    $l = preg_replace_callback('/\{\{?\s*logo\s*\}?\}/', fn() => mail_logo_url(), $l);
    $done = false;
    $l = preg_replace_callback('/\{\{?\s*contenu\s*\}?\}/', function () use ($contentHtml, &$done) {
        if ($done) return '';
        $done = true;
        return $contentHtml;
    }, $l);
    return $done ? $l : $l . "\n" . $contentHtml;
}

/**
 * Pied de la mise en page dans la langue du destinataire (néerlandais,
 * anglais). Même règle que le CRM (mail_layout_lang) : les phrases de la mise
 * en page PAR DÉFAUT sont remplacées par leur version du dictionnaire relu de
 * traduction.php (tr_ui) ; un texte personnalisé dans les Paramètres reste tel
 * quel — on ne fait pas traduire du HTML de mise en page par l'IA. Appliqué à
 * la mise en page AVANT d'y poser le contenu : le corps n'est jamais touché.
 */
function mail_layout_lang(string $layout, string $lang): string
{
    if (!function_exists('tr_ui') || !function_exists('tr_lang')) return $layout;
    $lang = tr_lang($lang);
    if ($lang === 'fr') return $layout;
    $layout = str_replace('<html lang="fr"', '<html lang="' . $lang . '"', $layout);
    return str_replace(
        ['Recrutement franchise', "Cet e-mail vous est adressé par L'Atelier By."],
        [tr_ui('mail.signature', $lang), tr_ui('mail.adresse_par', $lang)],
        $layout
    );
}

/** Version HTML habillée d'un corps texte, ou null si l'habillage HTML est désactivé.
 *  $lang : langue du destinataire (pied de page traduit) — 'fr' par défaut. */
function mail_html_for(string $bodyText, string $lang = 'fr'): ?string
{
    if (!mail_html_enabled()) return null;
    $layout = trim((string) setting('mail_layout')) !== '' ? (string) setting('mail_layout') : default_mail_layout();
    return apply_mail_layout(mail_layout_lang($layout, $lang), text_to_email_html($bodyText));
}

const MAIL_BCC_DEFAULT = 'franchiseatelier@gmail.com';

/**
 * Adresses en copie cachée sur TOUS les envois.
 *
 * Réglable dans les Paramètres (« Copie cachée »), avec une valeur par défaut :
 * l'archive de l'équipe doit exister sans que personne ait à y penser. En Cci
 * et non en Cc — le candidat n'a pas à voir qui d'autre est destinataire.
 */
function mail_bcc_list(string $to, array $cc = []): array
{
    $raw = setting('mail_bcc');
    if ($raw === null) $raw = MAIL_BCC_DEFAULT;      // jamais réglé : le défaut
    $out = [];
    foreach (preg_split('/[,;\s]+/', (string) $raw) as $a) {
        $a = trim($a);
        if ($a === '' || !filter_var($a, FILTER_VALIDATE_EMAIL)) continue;
        if (strcasecmp($a, $to) === 0) continue;                       // déjà destinataire
        foreach ($cc as $c) if (strcasecmp($a, (string) $c) === 0) continue 2;
        if (!in_array($a, $out, true)) $out[] = $a;
    }
    return $out;
}

function smtp_send(string $to, string $subject, string $bodyText, ?string &$err, array $attachments = [], ?string $htmlBody = null): bool
{
    $host = trim((string) setting('smtp_host'));
    $port = (int) (setting('smtp_port') ?: 587);
    $user = setting('smtp_user');
    $pass = setting('smtp_pass');
    $from = (string) setting('smtp_from');
    $secure = strtolower((string) (setting('smtp_secure') ?: 'tls'));   // tls | ssl | none
    $fromName = (string) (setting('smtp_from_name') ?: "L'Atelier By");

    // Tolerate a scheme prefix pasted from hosting docs (e.g. "tls://smtp.host",
    // "ssl://smtp.host"): derive the secure mode from it and keep only the host.
    if (preg_match('#^(tls|ssl|smtps|smtp)://#i', $host, $mm)) {
        $scheme = strtolower($mm[1]);
        if ($scheme === 'ssl' || $scheme === 'smtps') $secure = 'ssl';
        elseif ($scheme === 'tls') $secure = 'tls';
        $host = (string) preg_replace('#^\w+://#', '', $host);
    }

    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { $err = 'destinataire invalide'; return false; }

    $transport = ($secure === 'ssl') ? "ssl://{$host}" : $host;
    $fp = @fsockopen($transport, $port, $errno, $errstr, 20);
    if (!$fp) { $err = "connexion SMTP échouée : {$errstr}"; return false; }
    stream_set_timeout($fp, 20);

    // Write a command (skip on empty) then read one full (multi-line) reply.
    $send = function (string $cmd) use ($fp): array {
        if ($cmd !== '') fwrite($fp, $cmd . "\r\n");
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        return [(int) substr($data, 0, 3), $data];
    };
    $ehlo = (string) ($_SERVER['SERVER_NAME'] ?? 'localhost');
    $fail = function (string $m) use ($fp, &$err): bool { $err = $m; @fclose($fp); return false; };

    [$code] = $send('');                                    // server greeting
    if ($code !== 220) return $fail("accueil SMTP inattendu ({$code})");

    [$code] = $send("EHLO {$ehlo}");
    if ($code !== 250) { [$code] = $send("HELO {$ehlo}"); if ($code !== 250) return $fail("EHLO refusé ({$code})"); }

    if ($secure === 'tls') {
        [$code] = $send('STARTTLS');
        if ($code !== 220) return $fail("STARTTLS refusé ({$code})");
        if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) return $fail('échec du chiffrement TLS');
        [$code] = $send("EHLO {$ehlo}");
        if ($code !== 250) return $fail("EHLO (TLS) refusé ({$code})");
    }

    if ($user !== null && $pass !== null) {
        [$code] = $send('AUTH LOGIN');
        if ($code !== 334) return $fail("AUTH refusé ({$code})");
        [$code] = $send(base64_encode($user));
        if ($code !== 334) return $fail('utilisateur SMTP refusé');
        [$code] = $send(base64_encode($pass));
        if ($code !== 235) return $fail('authentification SMTP refusée');
    }

    [$code] = $send("MAIL FROM:<{$from}>");
    if ($code !== 250) return $fail("MAIL FROM refusé ({$code})");
    [$code] = $send("RCPT TO:<{$to}>");
    if ($code !== 250 && $code !== 251) return $fail("RCPT TO refusé ({$code})");
    // Copie cachée : destinataire supplémentaire, sans en-tête. Un refus ne
    // fait pas échouer l'envoi — l'archive compte moins que le message.
    foreach (mail_bcc_list($to) as $b) $send("RCPT TO:<{$b}>");
    [$code] = $send('DATA');
    if ($code !== 354) return $fail("DATA refusé ({$code})");

    $encSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $encName    = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
    $body = str_replace(["\r\n", "\r", "\n"], "\r\n", $bodyText);   // CRLF normalisé

    $baseHeaders =
        "From: {$encName} <{$from}>\r\n" .
        "To: <{$to}>\r\n" .
        "Subject: {$encSubject}\r\n" .
        'Date: ' . date('r') . "\r\n" .
        "MIME-Version: 1.0\r\n";

    // Bloc « contenu » du message : texte seul, ou alternative texte + HTML (habillage charte).
    $hasHtml = ($htmlBody !== null && trim((string) $htmlBody) !== '');
    if ($hasHtml) {
        $htmlN = str_replace(["\r\n", "\r", "\n"], "\r\n", (string) $htmlBody);
        $alt = 'alt_' . bin2hex(random_bytes(9));
        $contentType = "Content-Type: multipart/alternative; boundary=\"{$alt}\"\r\n";
        $contentBody = "--{$alt}\r\n" .
            "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $body . "\r\n\r\n" .
            "--{$alt}\r\n" .
            "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $htmlN . "\r\n\r\n" .
            "--{$alt}--\r\n";
    } else {
        $contentType = "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n";
        $contentBody = $body;
    }

    if (empty($attachments)) {
        $headers = $baseHeaders . $contentType;
        // dot-stuffing (lignes commençant par '.')
        $data = preg_replace('/^\./m', '..', $contentBody);
        fwrite($fp, $headers . "\r\n" . $data . "\r\n.\r\n");
    } else {
        $boundary = 'atby_' . bin2hex(random_bytes(12));
        $headers = $baseHeaders . "Content-Type: multipart/mixed; boundary=\"{$boundary}\"\r\n";
        $mime = "--{$boundary}\r\n" . $contentType . "\r\n" . $contentBody . "\r\n";
        foreach ($attachments as $a) {
            $fname = (string) ($a['filename'] ?? 'piece-jointe');
            $mimeType = (string) ($a['mime'] ?? 'application/octet-stream');
            $encFname = '=?UTF-8?B?' . base64_encode($fname) . '?=';
            $enc = chunk_split(base64_encode((string) ($a['data'] ?? '')));   // lignes de 76 car. + CRLF
            $mime .= "--{$boundary}\r\n" .
                "Content-Type: {$mimeType}; name=\"{$encFname}\"\r\n" .
                "Content-Transfer-Encoding: base64\r\n" .
                "Content-Disposition: attachment; filename=\"{$encFname}\"\r\n\r\n" .
                $enc . "\r\n";
        }
        $mime .= "--{$boundary}--\r\n";
        $mime = preg_replace('/^\./m', '..', $mime);      // dot-stuffing global (n'affecte que le texte)
        fwrite($fp, $headers . "\r\n" . $mime . ".\r\n");
    }
    [$code] = $send('');
    if ($code !== 250) return $fail("message refusé ({$code})");

    $send('QUIT');
    @fclose($fp);
    return true;
}
