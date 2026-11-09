<?php
/**
 * Suivi des e-mails aux agences : accusé de lecture + brochure en lien suivi
 * (client, 7 nov. 2026 : « est-ce qu'on peut récupérer les confirmations d'ouverture des mails
 * des agences ? » — options 2 et 3 combinées, maquette validée « ok code »).
 *
 *  · Accusé de lecture : l'e-mail porte `Disposition-Notification-To` (la messagerie de l'agence
 *    lui PROPOSE de le renvoyer ; elle peut refuser). L'accusé revient par la relève IMAP : il est
 *    reconnu (Original-Message-ID = le nôtre, `<agp-<jeton>@…>`, sinon « Lu : <objet> » venu de
 *    l'adresse écrite), noté sur l'envoi, et le message lui-même est masqué (ce n'est pas une réponse).
 *  · Brochure en lien : au lieu du PDF joint, un bouton « Voir la brochure » → une page publique
 *    personnelle (`/api/brochure/<jeton>`, FR/NL) avec nos critères et la brochure. Une ouverture
 *    n'est comptée que si la PAGE la signale en JavaScript (POST …/vu) ou si la brochure est
 *    téléchargée, et jamais dans les AGP_SUIVI_DELAI secondes qui suivent l'envoi : les antivirus de
 *    messagerie ouvrent les liens tout seuls, aussitôt reçus.
 * Tables : crm_agence_suivi (un envoi à un contact) · crm_agence_suivi_evt (chaque ouverture, chaque accusé).
 */

const AGP_SUIVI_DELAI = 20;   // secondes après l'envoi pendant lesquelles une ouverture n'est pas comptée

function ags_schema(): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    if (setting('agences_suivi_v') === '1') return;
    db()->exec("CREATE TABLE IF NOT EXISTS crm_agence_suivi (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        jeton CHAR(32) NOT NULL,
        msg_id INT UNSIGNED NULL,
        contact_id INT UNSIGNED NOT NULL, agence_id INT UNSIGNED NOT NULL, expansion_id INT UNSIGNED NULL,
        email VARCHAR(190) NOT NULL DEFAULT '', lang CHAR(2) NOT NULL DEFAULT 'fr',
        objet VARCHAR(255) NOT NULL DEFAULT '', lieu VARCHAR(120) NOT NULL DEFAULT '',
        accuse TINYINT(1) NOT NULL DEFAULT 0, lien TINYINT(1) NOT NULL DEFAULT 0,
        envoye_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        lu_le DATETIME NULL,
        ouvertures INT NOT NULL DEFAULT 0, telechargements INT NOT NULL DEFAULT 0,
        premiere_ouv DATETIME NULL, derniere_ouv DATETIME NULL,
        UNIQUE KEY u_jeton (jeton), KEY (contact_id), KEY (agence_id), KEY (expansion_id), KEY (email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS crm_agence_suivi_evt (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        suivi_id INT UNSIGNED NOT NULL,
        sorte VARCHAR(12) NOT NULL,
        le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY (suivi_id, le)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    setting_put('agences_suivi_v', '1');
}

/** L'adresse publique de la page de la brochure. */
function ags_url(string $jeton): string
{
    $base = rtrim(trim((string) setting('crm_public_url')), '/');
    if ($base === '') $base = mail_base_url() . '/crm';
    return $base . '/api/brochure/' . $jeton;
}

/** Le domaine de l'expéditeur (pour le Message-ID). */
function ags_domaine(): string
{
    $f = (string) setting('smtp_from');
    $d = strtolower(substr(strrchr($f, '@') ?: '', 1));
    return preg_match('/^[a-z0-9.-]+$/', $d) ? $d : 'atelierby.be';
}

/** Les en-têtes de l'envoi : notre Message-ID (pour reconnaître l'accusé) et la demande d'accusé. */
function ags_entetes(string $jeton, bool $accuse): array
{
    $h = ['Message-ID: <agp-' . $jeton . '@' . ags_domaine() . '>'];
    $from = trim((string) setting('smtp_from'));
    if ($accuse && filter_var($from, FILTER_VALIDATE_EMAIL)) {
        $h[] = "Disposition-Notification-To: <$from>";
        $h[] = "X-Confirm-Reading-To: <$from>";
    }
    return $h;
}

/**
 * Le texte de l'e-mail avec le bouton de la brochure au lieu de la pièce jointe.
 * {brochure} dans le texte = le bouton à cet endroit ; sinon la phrase « en pièce jointe » /
 * « In bijlage » devient « ci-dessous » / « Hieronder » et le bouton suit son paragraphe ;
 * à défaut, le bouton suit le deuxième paragraphe.
 */
function ags_texte_avec_lien(string $texte, string $lang, string $url): string
{
    $bouton = '👉 ' . ($lang === 'nl' ? 'Bekijk de brochure' : 'Voir la brochure') . ' : ' . $url;
    if (str_contains($texte, '{brochure}')) return str_replace('{brochure}', $bouton, $texte);
    $paras = preg_split('/\n{2,}/', $texte) ?: [$texte];
    foreach ($paras as $i => $p) {
        $n = $lang === 'nl'
            ? preg_replace(['/\bIn bijlage vindt u\b/u', '/\bin bijlage\b/u'], ['Hieronder vindt u', 'hieronder'], $p)
            : preg_replace(['/\ben pièce jointe\b/u', '/\bci-joint(e|s)?\b/u'], ['ci-dessous', 'ci-dessous'], $p);
        if ($n !== $p) {
            $paras[$i] = $n;
            array_splice($paras, $i + 1, 0, [$bouton]);
            return implode("\n\n", $paras);
        }
    }
    array_splice($paras, min(2, count($paras)), 0, [$bouton]);
    return implode("\n\n", $paras);
}

/** L'envoi est parti : il est suivi. */
function ags_noter_envoi(string $jeton, ?int $msgId, array $c, string $lang, string $objet, string $lieu, bool $accuse, bool $lien, int $expId): void
{
    try {
        db()->prepare('INSERT INTO crm_agence_suivi (jeton, msg_id, contact_id, agence_id, expansion_id, email, lang, objet, lieu, accuse, lien) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$jeton, $msgId, (int) $c['id'], (int) $c['aid'], $expId > 0 ? $expId : null, strtolower(trim((string) $c['email'])), $lang,
                mb_substr($objet, 0, 255), mb_substr($lieu, 0, 120), $accuse ? 1 : 0, $lien ? 1 : 0]);
    } catch (Throwable $e) { error_log('agences suivi : ' . $e->getMessage()); }
}

/**
 * Un e-mail relevé par IMAP est-il un accusé de lecture d'un envoi aux agences ?
 * Reconnu : il est noté (lu_le, un évènement) et le message est masqué. Renvoie true si reconnu.
 */
function ags_accuse_recu(int $msgRow, string $de, string $sujet, string $brut, string $quand): bool
{
    try {
        ags_schema();
        $s = null;
        if (preg_match('/agp-([a-f0-9]{32})@/i', $brut, $m)) {
            $st = db()->prepare('SELECT * FROM crm_agence_suivi WHERE jeton = ?');
            $st->execute([strtolower($m[1])]);
            $s = $st->fetch() ?: null;
        }
        $estMdn = function_exists('imap_est_accuse') ? imap_est_accuse($brut, $sujet)
            : (bool) preg_match('/report-type\s*=\s*"?disposition-notification|content-type:\s*message\/disposition-notification|^\s*(lu|lues?|read|gelezen|gelesen|confirmation de lecture)\s*:/imu', $brut . "\n" . $sujet);
        if (!$estMdn) return false;
        if (!$s && $de !== '') {
            // l'objet « Lu : <objet> » venu de l'adresse écrite (ou de son domaine, hors domaines publics)
            $st = db()->prepare('SELECT * FROM crm_agence_suivi WHERE email = ? AND accuse = 1 AND lu_le IS NULL ORDER BY envoye_le DESC LIMIT 1');
            $st->execute([strtolower($de)]);
            $s = $st->fetch() ?: null;
            if (!$s) {
                $dom = substr(strrchr(strtolower($de), '@') ?: '', 1);
                $publics = defined('AG_DOMAINES_PUBLICS') ? AG_DOMAINES_PUBLICS : [];
                if ($dom !== '' && !in_array($dom, $publics, true)) {
                    $st = db()->prepare("SELECT * FROM crm_agence_suivi WHERE email LIKE ? AND accuse = 1 AND lu_le IS NULL ORDER BY envoye_le DESC LIMIT 1");
                    $st->execute(['%@' . $dom]);
                    $s = $st->fetch() ?: null;
                }
            }
        }
        if (!$s) return false;
        if ($s['lu_le'] === null) {
            db()->prepare('UPDATE crm_agence_suivi SET lu_le = ? WHERE id = ?')->execute([$quand, (int) $s['id']]);
            db()->prepare("INSERT INTO crm_agence_suivi_evt (suivi_id, sorte, le) VALUES (?, 'lu', ?)")->execute([(int) $s['id'], $quand]);
        }
        db()->prepare("UPDATE crm_messages SET hidden = 1, read_at = NOW(), tags = 'Accusé de lecture' WHERE id = ?")->execute([$msgRow]);
        return true;
    } catch (Throwable $e) { error_log('agences accusé : ' . $e->getMessage()); return false; }
}

/** Une ouverture de la page (signalée par la page elle-même) ou un téléchargement. */
function ags_ouverture(string $jeton, string $sorte): bool
{
    ags_schema();
    // l'écart se mesure dans la base (même horloge que envoye_le)
    $st = db()->prepare('SELECT id, TIMESTAMPDIFF(SECOND, envoye_le, NOW()) AS age FROM crm_agence_suivi WHERE jeton = ?');
    $st->execute([$jeton]);
    $s = $st->fetch();
    if (!$s) return false;
    if ((int) $s['age'] < AGP_SUIVI_DELAI) return true;   // un antivirus, pas une personne
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if ($ua === '' || preg_match('/bot|crawl|spider|preview|scanner|safelinks|proofpoint|mimecast|barracuda|curl|wget|python|headless/i', $ua)) return true;
    $col = $sorte === 'pdf' ? 'telechargements' : 'ouvertures';
    db()->prepare("UPDATE crm_agence_suivi SET $col = $col + 1, premiere_ouv = COALESCE(premiere_ouv, NOW()), derniere_ouv = NOW() WHERE id = ?")->execute([(int) $s['id']]);
    db()->prepare('INSERT INTO crm_agence_suivi_evt (suivi_id, sorte) VALUES (?, ?)')->execute([(int) $s['id'], $sorte === 'pdf' ? 'pdf' : 'page']);
    return true;
}

/** Textes fixes de la page publique (relus, jamais d'IA). */
function ags_t(string $k, string $lang): string
{
    $t = [
        'fr' => ['pour' => 'Pour {agence}', 'titre' => 'Nous cherchons un local commercial à {lieu}', 'titre0' => 'Nous cherchons des locaux commerciaux',
            'm2' => 'm²', 'parking' => 'places de parking', 'loyer' => 'loyer / an max.', 'voir' => 'Voir la brochure (PDF)', 'dl' => 'Télécharger la brochure',
            'proposer' => 'Proposer un bien', 'ko' => 'Ce lien n’est plus valable.'],
        'nl' => ['pour' => 'Voor {agence}', 'titre' => 'Wij zoeken een handelspand in {lieu}', 'titre0' => 'Wij zoeken handelspanden',
            'm2' => 'm²', 'parking' => 'parkeerplaatsen', 'loyer' => 'huur / jaar max.', 'voir' => 'Bekijk de brochure (pdf)', 'dl' => 'Brochure downloaden',
            'proposer' => 'Een pand voorstellen', 'ko' => 'Deze link is niet meer geldig.'],
    ];
    return $t[$lang === 'nl' ? 'nl' : 'fr'][$k] ?? '';
}

/** La page publique de la brochure (GET /api/brochure/<jeton>). */
function ags_page(string $jeton): void
{
    ags_schema();
    $st = db()->prepare('SELECT s.*, a.nom AS agence FROM crm_agence_suivi s JOIN crm_agences a ON a.id = s.agence_id WHERE s.jeton = ?');
    $st->execute([$jeton]);
    $s = $st->fetch();
    $lang = ($s['lang'] ?? 'fr') === 'nl' ? 'nl' : 'fr';
    $h = static fn (string $x): string => htmlspecialchars($x, ENT_QUOTES, 'UTF-8');
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    $tete = '<!doctype html><html lang="' . $lang . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>L’Atelier By</title></head>'
        . '<body style="margin:0;background:#FCFBF8;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;color:#232220;-webkit-font-smoothing:antialiased;">'
        . '<div style="background:#fff;border-bottom:1px solid #e6e0d8;padding:16px 20px;"><div style="max-width:560px;margin:0 auto;"><img src="' . $h(nl_base_publique() . '/img/logo.png') . '" alt="L’Atelier By" style="height:30px;display:block;"></div></div>'
        . '<div style="max-width:560px;margin:0 auto;padding:24px 20px 32px;">';
    if (!$s) { echo $tete . '<p style="font-size:15px;">' . $h(ags_t('ko', $lang)) . '</p></div></body></html>'; exit; }
    $lieu = trim((string) $s['lieu']);
    $titre = $lieu !== '' ? str_replace('{lieu}', $lieu, ags_t('titre', $lang)) : ags_t('titre0', $lang);
    $case = static fn (string $n, string $l) => '<td style="width:33%;padding:0 4px;"><div style="border:1px solid #e6e0d8;border-radius:10px;background:#fff;padding:12px;">'
        . '<div style="font-size:18px;font-weight:700;">' . $n . '</div><div style="font-size:12px;color:#7a736a;margin-top:2px;">' . $l . '</div></div></td>';
    $pdf = ags_url($jeton) . '/pdf';
    $from = trim((string) setting('smtp_from'));
    $mailto = filter_var($from, FILTER_VALIDATE_EMAIL) ? 'mailto:' . $from . '?subject=' . rawurlencode('Re: ' . (string) $s['objet']) : '';
    echo $tete
        . '<div style="font-size:13px;color:#7a736a;">' . $h(str_replace('{agence}', (string) $s['agence'], ags_t('pour', $lang))) . '</div>'
        . '<h1 style="font-size:24px;font-weight:400;line-height:1.25;margin:4px 0 18px;">' . $h($titre) . '</h1>'
        . '<table style="width:100%;border-collapse:collapse;margin:0 -4px 18px;"><tr>'
        . $case('150–200', $h(ags_t('m2', $lang))) . $case('10', $h(ags_t('parking', $lang))) . $case('48 k€', $h(ags_t('loyer', $lang)))
        . '</tr></table>'
        . '<a href="' . $h($pdf) . '" style="display:block;text-align:center;background:#8D1D2C;color:#fff;text-decoration:none;border-radius:8px;padding:14px 0;font-size:15px;margin-bottom:10px;">' . $h(ags_t('voir', $lang)) . '</a>'
        . '<a href="' . $h($pdf . '?dl=1') . '" style="display:block;text-align:center;background:#fff;color:#5c5852;text-decoration:none;border:1px solid #e6e0d8;border-radius:8px;padding:13px 0;font-size:15px;margin-bottom:10px;">' . $h(ags_t('dl', $lang)) . '</a>'
        . ($mailto !== '' ? '<a href="' . $h($mailto) . '" style="display:block;text-align:center;background:#fff;color:#5c5852;text-decoration:none;border:1px solid #e6e0d8;border-radius:8px;padding:13px 0;font-size:15px;">' . $h(ags_t('proposer', $lang)) . '</a>' : '')
        . '<div style="text-align:center;font-size:12px;color:#7a736a;margin-top:22px;"><a href="https://franchise.atelierby.be" style="color:#7a736a;">franchise.atelierby.be</a></div>'
        . '</div>'
        // L'ouverture n'est comptée que si la page s'affiche vraiment (un robot n'exécute pas ce script).
        . '<script>setTimeout(function(){try{fetch(' . json_encode(ags_url($jeton) . '/vu') . ',{method:"POST",keepalive:true})}catch(e){}},1500)</script>'
        . '</body></html>';
    exit;
}

/** La brochure de l'envoi (GET /api/brochure/<jeton>/pdf), dans la langue de l'envoi. */
function ags_pdf(string $jeton): void
{
    ags_schema();
    $st = db()->prepare('SELECT lang FROM crm_agence_suivi WHERE jeton = ?');
    $st->execute([$jeton]);
    $lang = $st->fetchColumn();
    if ($lang === false) { http_response_code(404); echo 'Not found'; exit; }
    require_once __DIR__ . '/agences_prospection.php';
    $lang = $lang === 'nl' ? 'nl' : 'fr';
    [$pdf, $err] = agp_brochure_pdf($lang);
    if ($pdf === null) { http_response_code(500); echo 'Brochure indisponible'; exit; }
    ags_ouverture($jeton, 'pdf');
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . (!empty($_GET['dl']) ? 'attachment' : 'inline') . "; filename*=UTF-8''" . rawurlencode(agp_brochure_nom($lang)));
    header('Content-Length: ' . strlen($pdf));
    header('X-Robots-Tag: noindex');
    echo $pdf;
    exit;
}

/** Les routes publiques (avant l'authentification). true = traitée. */
function ags_route_publique(string $method, string $path): bool
{
    if (!preg_match('#^/brochure/([a-f0-9]{32})(/pdf|/vu)?$#', $path, $m)) return false;
    $jeton = $m[1];
    $suite = $m[2] ?? '';
    if ($suite === '' && $method === 'GET') ags_page($jeton);
    if ($suite === '/pdf' && $method === 'GET') ags_pdf($jeton);
    if ($suite === '/vu' && $method === 'POST') { ags_schema(); ags_ouverture($jeton, 'page'); http_response_code(204); exit; }
    http_response_code(405);
    exit;
}

/** Le suivi le plus récent de chaque contact : [contact_id => {…}]. */
function ags_par_contact(array $ids): array
{
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) return [];
    ags_schema();
    $st = db()->prepare('SELECT * FROM crm_agence_suivi WHERE contact_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY envoye_le, id');
    $st->execute($ids);
    $out = [];
    foreach ($st->fetchAll() as $s) $out[(int) $s['contact_id']] = ags_json($s);
    return $out;
}

function ags_json(array $s): array
{
    return ['envoyeLe' => (string) $s['envoye_le'], 'objet' => (string) $s['objet'], 'accuse' => (bool) $s['accuse'], 'lien' => (bool) $s['lien'],
        'luLe' => (string) ($s['lu_le'] ?? ''), 'ouvertures' => (int) $s['ouvertures'], 'telechargements' => (int) $s['telechargements'],
        'derniereOuv' => (string) ($s['derniere_ouv'] ?? '')];
}

/** Les évènements d'une agence (accusés, ouvertures), du plus récent au plus ancien. */
function ags_evenements(int $agenceId): array
{
    ags_schema();
    $st = db()->prepare('SELECT e.sorte, e.le, s.email, s.objet, s.contact_id, c.prenom, c.nom FROM crm_agence_suivi_evt e JOIN crm_agence_suivi s ON s.id = e.suivi_id
        LEFT JOIN crm_agence_contacts c ON c.id = s.contact_id WHERE s.agence_id = ? ORDER BY e.le DESC, e.id DESC LIMIT 100');
    $st->execute([$agenceId]);
    return array_map(fn ($r) => ['sorte' => (string) $r['sorte'], 'le' => (string) $r['le'], 'email' => (string) $r['email'], 'objet' => (string) $r['objet'],
        'contact' => trim((string) ($r['prenom'] ?? '') . ' ' . (string) ($r['nom'] ?? ''))], $st->fetchAll());
}

/** Par lieu de l'Assistant expansion : agences qui ont lu (accusé) / ouvert la brochure. */
function ags_par_expansion(): array
{
    ags_schema();
    $out = [];
    foreach (db()->query('SELECT expansion_id x, COUNT(DISTINCT agence_id) n, COUNT(DISTINCT CASE WHEN lu_le IS NOT NULL THEN agence_id END) lues,
        COUNT(DISTINCT CASE WHEN ouvertures + telechargements > 0 THEN agence_id END) brochure,
        COUNT(DISTINCT CASE WHEN accuse = 1 THEN agence_id END) accuseDemande, COUNT(DISTINCT CASE WHEN lien = 1 THEN agence_id END) lienEnvoye
        FROM crm_agence_suivi WHERE expansion_id IS NOT NULL GROUP BY expansion_id')->fetchAll(PDO::FETCH_ASSOC) as $r)
        $out[(int) $r['x']] = ['suivies' => (int) $r['n'], 'lues' => (int) $r['lues'], 'brochure' => (int) $r['brochure'],
            'accuseDemande' => (int) $r['accuseDemande'], 'lienEnvoye' => (int) $r['lienEnvoye']];
    return $out;
}

/** Agences qui ont donné un signe (accusé ou brochure ouverte) — pour « sans signe ». [agence_id => true] */
function ags_signes(): array
{
    ags_schema();
    $out = [];
    foreach (db()->query('SELECT DISTINCT agence_id FROM crm_agence_suivi WHERE lu_le IS NOT NULL OR ouvertures + telechargements > 0')->fetchAll(PDO::FETCH_COLUMN) as $a) $out[(int) $a] = true;
    return $out;
}
