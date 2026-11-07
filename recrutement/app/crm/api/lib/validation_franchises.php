<?php
declare(strict_types=1);

/*
 * Fiche candidat → case « Appels aux franchisés » (client, 7 nov. 2026 : maquette 10 validée — « le candidat reçoit
 * les coordonnées de franchisés à appeler ; après l'appel, le franchisé donne son avis en deux questions, et sa
 * réponse coche la case de l'étape »).
 *
 *  · Les franchisés proposés = les emplacements du réseau ouverts (Type « Ouvert » ou boutique du Cockpit reliée)
 *    dont l'exploitant est renseigné (bloc Réseau de la fiche de l'emplacement : nom, e-mail, téléphone) ; un autre
 *    se saisit à la main.
 *  · `crm_fv_appels` : un franchisé proposé à un candidat (prospect = NOM, comme le reste du parcours), son lien à
 *    jeton (`/api/v/<jeton>`, PUBLIC), ce qui est parti et sa réponse (appel oui / non, avis bon · à creuser ·
 *    réservé, un mot vu seulement par l'équipe).
 *  · « Envoyer » : au candidat, un e-mail (et un SMS) avec les noms et numéros, dans SA langue ; à chaque
 *    franchisé, un SMS (sinon un e-mail) avec le lien, en FR ou en NL selon le code postal de sa boutique. Tout
 *    est tracé dans le fil du candidat (étiquette « Appels franchisés »).
 *  · La page du lien : GET = les deux questions (un antivirus qui ouvre le lien ne répond rien), POST = la
 *    réponse, rangée au fil. La case de type `franchises` se coche toute seule à FV_REQUIS appels confirmés
 *    (`fvAppels` de `read_state`).
 */

const FV_REQUIS = 2;
const FV_AVIS = ['bon' => 'Très bon profil', 'creuser' => 'À creuser', 'reserve' => 'Réservé'];

function fv_schema(): void
{
    static $ok = false;
    if ($ok) return;
    $ok = true;
    db()->exec("CREATE TABLE IF NOT EXISTS crm_fv_appels (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, prospect VARCHAR(200) NOT NULL, opp_id INT NULL,
        nom VARCHAR(190) NOT NULL, tel VARCHAR(40) NULL, email VARCHAR(190) NULL, lieu VARCHAR(190) NULL, lang CHAR(2) NOT NULL DEFAULT 'fr',
        jeton CHAR(16) NOT NULL, cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, par VARCHAR(160) NULL,
        envoye_le DATETIME NULL, franchise_le DATETIME NULL, franchise_canal VARCHAR(8) NULL, relance_le DATETIME NULL,
        appel VARCHAR(4) NULL, avis VARCHAR(10) NULL, mot TEXT NULL, repondu_le DATETIME NULL,
        UNIQUE KEY uq_fv_jeton (jeton), KEY idx_fv_prospect (prospect)) DEFAULT CHARSET=utf8mb4");
}

/** FR ou NL selon le code postal (Flandre 1500-3999, 8000-9999). */
function fv_lang_cp(string $cp): string
{
    $n = (int) preg_replace('/\D/', '', $cp);
    return ($n >= 1500 && $n <= 3999) || ($n >= 8000 && $n <= 9999) ? 'nl' : 'fr';
}

/** Les franchisés du réseau qu'on peut proposer : emplacements ouverts dont l'exploitant est renseigné. */
function fv_franchises(): array
{
    require_once __DIR__ . '/reseau.php';
    reseau_schema();
    $pdo = db();
    $lies = [];
    foreach ($pdo->query("SELECT opp_id FROM crm_reseau_valid WHERE cle LIKE 'store:%' AND opp_id IS NOT NULL") as $r) $lies[(int) $r['opp_id']] = true;
    $out = [];
    $q = $pdo->query('SELECT o.id, o.city, o.spot, o.postal_code, o.kind, c.proprietaire, c.email, c.telephone
        FROM crm_cd_opportunities o JOIN crm_reseau_contact c ON c.opp_id = o.id ORDER BY o.city');
    foreach ($q as $r) {
        if ((string) $r['kind'] !== 'open' && !isset($lies[(int) $r['id']])) continue;
        $nom = trim((string) ($r['proprietaire'] ?? ''));
        if ($nom === '') continue;
        $out[] = ['oppId' => (int) $r['id'], 'nom' => $nom, 'lieu' => trim((string) $r['city']), 'email' => (string) ($r['email'] ?? ''),
            'tel' => (string) ($r['telephone'] ?? ''), 'mobile' => ($e = sms_e164((string) ($r['telephone'] ?? ''))) !== '' && sms_mobile($e),
            'lang' => fv_lang_cp((string) ($r['postal_code'] ?? ''))];
    }
    return $out;
}

function fv_ligne(array $r): array
{
    return ['id' => (int) $r['id'], 'oppId' => $r['opp_id'] !== null ? (int) $r['opp_id'] : null, 'nom' => (string) $r['nom'], 'tel' => (string) ($r['tel'] ?? ''),
        'email' => (string) ($r['email'] ?? ''), 'lieu' => (string) ($r['lieu'] ?? ''), 'lang' => (string) $r['lang'],
        'envoyeLe' => (string) ($r['envoye_le'] ?? ''), 'franchiseLe' => (string) ($r['franchise_le'] ?? ''), 'franchiseCanal' => (string) ($r['franchise_canal'] ?? ''),
        'relanceLe' => (string) ($r['relance_le'] ?? ''), 'appel' => (string) ($r['appel'] ?? ''), 'avis' => (string) ($r['avis'] ?? ''),
        'mot' => (string) ($r['mot'] ?? ''), 'reponduLe' => (string) ($r['repondu_le'] ?? '')];
}

function fv_lire(string $prospect): array
{
    fv_schema();
    $q = db()->prepare('SELECT * FROM crm_fv_appels WHERE prospect = ? ORDER BY id');
    $q->execute([$prospect]);
    return ['ok' => true, 'requis' => FV_REQUIS, 'appels' => array_map('fv_ligne', $q->fetchAll()), 'franchises' => fv_franchises(), 'smsPret' => sms_configured()];
}

/** Pour `read_state` : par candidat, combien de franchisés proposés, d'appels confirmés et d'avis. */
function fv_resumes(PDO $pdo): array
{
    fv_schema();
    $out = [];
    foreach ($pdo->query('SELECT prospect, appel, avis FROM crm_fv_appels') as $r) {
        $k = (string) $r['prospect'];
        $out[$k] ??= ['n' => 0, 'oui' => 0, 'bon' => 0, 'creuser' => 0, 'reserve' => 0];
        $out[$k]['n']++;
        if ($r['appel'] === 'oui') $out[$k]['oui']++;
        if (isset(FV_AVIS[(string) $r['avis']])) $out[$k][(string) $r['avis']]++;
    }
    return $out;
}

/** POST /validation {prospect, oppIds?, manuel?: {nom, tel, email, lieu}} — ajoute des franchisés à proposer. */
function fv_ajouter(array $b): array
{
    fv_schema();
    $p = mb_substr(trim((string) ($b['prospect'] ?? '')), 0, 200);
    if ($p === '') return ['error' => 'prospect', 'code' => 422];
    $par = (string) (crm_current_user()['name'] ?? '');
    $ins = db()->prepare('INSERT INTO crm_fv_appels (prospect, opp_id, nom, tel, email, lieu, lang, jeton, par) VALUES (?,?,?,?,?,?,?,?,?)');
    $deja = db()->prepare('SELECT COUNT(*) FROM crm_fv_appels WHERE prospect = ? AND opp_id = ?');
    $parId = [];
    foreach (fv_franchises() as $f) $parId[$f['oppId']] = $f;
    foreach (is_array($b['oppIds'] ?? null) ? $b['oppIds'] : [] as $id) {
        $f = $parId[(int) $id] ?? null;
        if (!$f) continue;
        $deja->execute([$p, $f['oppId']]);
        if ((int) $deja->fetchColumn() > 0) continue;
        $ins->execute([$p, $f['oppId'], $f['nom'], $f['tel'] ?: null, $f['email'] ?: null, $f['lieu'], $f['lang'], fv_jeton(), $par]);
    }
    if (is_array($b['manuel'] ?? null)) {
        $m = $b['manuel'];
        $nom = mb_substr(trim((string) ($m['nom'] ?? '')), 0, 190);
        $em = mb_strtolower(trim((string) ($m['email'] ?? '')));
        if ($nom === '') return ['error' => 'nom', 'message' => 'Le nom du franchisé est obligatoire.', 'code' => 422];
        if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) return ['error' => 'email', 'message' => 'E-mail du franchisé illisible.', 'code' => 422];
        $ins->execute([$p, null, $nom, mb_substr(trim((string) ($m['tel'] ?? '')), 0, 40) ?: null, $em ?: null, mb_substr(trim((string) ($m['lieu'] ?? '')), 0, 190),
            ($m['lang'] ?? '') === 'nl' ? 'nl' : 'fr', fv_jeton(), $par]);
    }
    return fv_lire($p);
}

function fv_jeton(): string
{
    $a = '23456789abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
    $s = '';
    for ($i = 0; $i < 12; $i++) $s .= $a[random_int(0, strlen($a) - 1)];
    return $s;
}

function fv_lien(string $jeton): string
{
    $u = rtrim((string) setting('crm_public_url'), '/');
    return $u !== '' ? "$u/api/v/$jeton" : '';
}

/** Prénom d'un franchisé (« Nathalie Dupont » → Nathalie ; « Max & Sandra » reste tel quel). */
function fv_prenom(string $nom): string
{
    $nom = trim($nom);
    if (preg_match('/\s(&|et|en)\s/u', $nom)) return $nom;
    return preg_split('/\s+/u', $nom)[0] ?? $nom;
}

/** Textes FIXES (relus, jamais d'IA) : au candidat (fr/nl/en) et au franchisé (fr/nl). */
function fv_textes(string $lang): array
{
    $t = [
        'fr' => [
            'objet' => 'Les franchisés à appeler — L’Atelier By',
            'mail' => "Bonjour {prenom},\n\nComme convenu, voici des franchisés de notre réseau que vous pouvez appeler pour parler de leur expérience :\n\n{liste}\n\nIls sont prévenus de votre appel. N’hésitez pas à leur poser toutes vos questions : le quotidien, l’accompagnement, les chiffres.\n\nBien à vous,\n{moi}\nL’Atelier By",
            'sms' => "Bonjour {prenom}, voici les franchisés à appeler : {liste}. Ils sont prévenus. {moi}, L'Atelier By",
            'fsms' => "Bonjour {prenom}, {candidat} (projet à {lieu}) va vous appeler pour parler de votre expérience. Après l'appel, 2 questions : {lien} Merci ! {moi}",
            'fobjet' => 'Un candidat franchisé va vous appeler',
        ],
        'nl' => [
            'objet' => 'Franchisenemers om te bellen — L’Atelier By',
            'mail' => "Beste {prenom},\n\nZoals afgesproken vindt u hieronder franchisenemers van ons netwerk die u kunt bellen om over hun ervaring te praten:\n\n{liste}\n\nZij weten dat u zal bellen. Stel gerust al uw vragen: de dagelijkse werking, de begeleiding, de cijfers.\n\nMet vriendelijke groeten,\n{moi}\nL’Atelier By",
            'sms' => "Beste {prenom}, dit zijn de franchisenemers om te bellen: {liste}. Ze zijn op de hoogte. {moi}, L'Atelier By",
            'fsms' => "Hallo {prenom}, {candidat} (project in {lieu}) zal u bellen over uw ervaring. Na het gesprek, 2 vragen: {lien} Bedankt! {moi}",
            'fobjet' => 'Een kandidaat-franchisenemer zal u bellen',
        ],
        'en' => [
            'objet' => 'Franchisees to call — L’Atelier By',
            'mail' => "Hello {prenom},\n\nAs agreed, here are franchisees from our network you can call to hear about their experience:\n\n{liste}\n\nThey know you will be calling. Feel free to ask them anything: day-to-day work, support, figures.\n\nKind regards,\n{moi}\nL’Atelier By",
            'sms' => "Hello {prenom}, here are the franchisees to call: {liste}. They know you will call. {moi}, L'Atelier By",
        ],
    ];
    return $t[$lang] ?? $t['fr'];
}

/**
 * POST /validation/envoyer {prospect, ids[], mailCandidat, smsCandidat, franchises} — les coordonnées au candidat
 * (e-mail et/ou SMS) et le lien à chaque franchisé choisi. Ce qui ne part pas est dit, ligne par ligne.
 */
function fv_envoyer(array $b): array
{
    fv_schema();
    $pdo = db();
    $p = trim((string) ($b['prospect'] ?? ''));
    $ids = array_values(array_filter(array_map('intval', is_array($b['ids'] ?? null) ? $b['ids'] : [])));
    if ($p === '' || !$ids) return ['error' => 'vide', 'message' => 'Choisissez au moins un franchisé.', 'code' => 422];
    $st = $pdo->prepare('SELECT * FROM crm_candidates WHERE name = ? ORDER BY closed, id LIMIT 1');
    $st->execute([$p]);
    $c = $st->fetch(PDO::FETCH_ASSOC);
    if (!$c) return ['error' => 'introuvable', 'code' => 404];
    $q = $pdo->prepare('SELECT * FROM crm_fv_appels WHERE prospect = ? AND id IN (' . implode(',', $ids) . ') ORDER BY id');
    $q->execute([$p]);
    $rows = $q->fetchAll();
    if (!$rows) return ['error' => 'vide', 'message' => 'Choisissez au moins un franchisé.', 'code' => 422];
    $user = (string) (crm_current_user()['name'] ?? '');
    $moi = sms_moi_consultant();
    $lang = tr_lang((string) ($c['lang'] ?? 'fr'));
    $tx = fv_textes($lang);
    $prenomC = trim((string) ($c['first_name'] ?? '')) ?: (preg_split('/\s+/u', trim((string) $c['name']))[0] ?? '');
    $lieuC = trim((string) (preg_split('/\s+[—–-]\s+/u', (string) ($c['zone'] ?? ''))[0] ?? ''));
    $bilan = ['candidatMail' => '', 'candidatSms' => '', 'franchises' => []];

    // 1. Au candidat : les noms et numéros, dans sa langue.
    $liste = implode("\n", array_map(fn ($r) => '• ' . $r['nom'] . ($r['lieu'] ? ' — L’Atelier By ' . $r['lieu'] : '') . ($r['tel'] ? ' — ' . $r['tel'] : '') . ($r['email'] ? ' — ' . $r['email'] : ''), $rows));
    $listeSms = implode('; ', array_map(fn ($r) => fv_prenom((string) $r['nom']) . ($r['lieu'] ? ' (' . $r['lieu'] . ')' : '') . ($r['tel'] ? ' ' . preg_replace('/\s+/', '', (string) $r['tel']) : ''), $rows));
    $vars = ['{prenom}' => $prenomC, '{moi}' => $moi, '{liste}' => $liste];
    if (!empty($b['mailCandidat'])) {
        $em = trim((string) ($c['email'] ?? ''));
        if (!filter_var($em, FILTER_VALIDATE_EMAIL)) $bilan['candidatMail'] = 'sans e-mail';
        else {
            $m = msg_create(['prospect' => $p, 'direction' => 'sortant', 'channel' => 'email', 'to' => $em, 'lang' => $lang,
                'subject' => $tx['objet'], 'body' => strtr($tx['mail'], $vars), 'tags' => ['Appels franchisés']], $user);
            $bilan['candidatMail'] = ($m['status'] ?? '') === 'envoye' ? 'envoye' : ('non parti' . (!empty($m['error']) ? ' : ' . $m['error'] : ''));
        }
    }
    if (!empty($b['smsCandidat'])) {
        $num = sms_e164((string) ($c['phone'] ?? ''));
        if (!sms_configured()) $bilan['candidatSms'] = 'SMS non connecté';
        elseif ($num === '' || !sms_mobile($num)) $bilan['candidatSms'] = 'pas de mobile';
        else {
            $texte = strtr($tx['sms'], ['{prenom}' => $prenomC, '{moi}' => $moi, '{liste}' => $listeSms]);
            $r = sms_api_send($num, $texte, false, true);
            if ($r['ok']) {
                $l = msg_create(['prospect' => $p, 'direction' => 'sortant', 'channel' => 'note', 'subject' => 'SMS envoyé au ' . $num, 'body' => $texte, 'tags' => ['SMS', 'Appels franchisés']], $user);
                sms_suivi_poser($pdo, (int) ($l['id'] ?? 0), $r);
                $bcc = sms_bcc();
                if ($bcc !== '' && $bcc !== $num) sms_api_send($bcc, sms_copie_texte($p, $num, $texte));
            }
            $bilan['candidatSms'] = $r['ok'] ? 'envoye' : 'refusé : ' . ($r['error'] ?? '');
        }
    }
    if ($bilan['candidatMail'] === 'envoye' || $bilan['candidatSms'] === 'envoye') {
        $pdo->prepare('UPDATE crm_fv_appels SET envoye_le = NOW() WHERE id IN (' . implode(',', array_map(fn ($r) => (int) $r['id'], $rows)) . ')')->execute();
    }

    // 2. À chaque franchisé : le lien des deux questions (SMS sur un mobile, sinon e-mail).
    if (!empty($b['franchises'])) {
        foreach ($rows as $r) $bilan['franchises'][(int) $r['id']] = fv_prevenir_franchise($r, $c, $lieuC, $moi, $user);
    }
    audit_log('fv_envoyer', 'candidate', $p, $bilan);
    return fv_lire($p) + ['bilan' => $bilan];
}

/** Le lien des deux questions à un franchisé ; rend 'sms' | 'email' | la raison. */
function fv_prevenir_franchise(array $r, array $c, string $lieuC, string $moi, string $user, bool $relance = false): string
{
    $lien = fv_lien((string) $r['jeton']);
    if ($lien === '') return 'adresse du CRM inconnue';
    $tx = fv_textes((string) $r['lang'] === 'nl' ? 'nl' : 'fr');
    $texte = strtr($tx['fsms'], ['{prenom}' => fv_prenom((string) $r['nom']), '{candidat}' => (string) $c['name'], '{lieu}' => $lieuC ?: '—', '{lien}' => $lien, '{moi}' => $moi]);
    $num = sms_e164((string) ($r['tel'] ?? ''));
    $canal = '';
    if ($num !== '' && sms_mobile($num) && sms_configured()) {
        $s = sms_api_send($num, $texte);
        if ($s['ok']) $canal = 'sms';
    }
    if ($canal === '' && filter_var((string) ($r['email'] ?? ''), FILTER_VALIDATE_EMAIL)) {
        $err = null;
        if (smtp_send((string) $r['email'], $tx['fobjet'], $texte, $err)) $canal = 'email';
    }
    if ($canal === '') return $num === '' && !$r['email'] ? 'ni mobile ni e-mail' : 'non parti';
    db()->prepare('UPDATE crm_fv_appels SET ' . ($relance ? 'relance_le' : 'franchise_le') . ' = NOW(), franchise_canal = ? WHERE id = ?')->execute([$canal, (int) $r['id']]);
    msg_create(['prospect' => (string) $c['name'], 'direction' => 'sortant', 'channel' => 'note',
        'subject' => ($relance ? 'Relance' : 'Lien') . ' envoyé au franchisé ' . $r['nom'] . ' (' . ($canal === 'sms' ? 'SMS' : 'e-mail') . ')', 'body' => $texte, 'tags' => ['Appels franchisés']], $user);
    return $canal;
}

function fv_relancer(int $id): array
{
    fv_schema();
    $q = db()->prepare('SELECT * FROM crm_fv_appels WHERE id = ?');
    $q->execute([$id]);
    $r = $q->fetch();
    if (!$r) return ['error' => 'introuvable', 'code' => 404];
    $st = db()->prepare('SELECT * FROM crm_candidates WHERE name = ? ORDER BY closed, id LIMIT 1');
    $st->execute([(string) $r['prospect']]);
    $c = $st->fetch(PDO::FETCH_ASSOC) ?: ['name' => (string) $r['prospect'], 'zone' => ''];
    $lieuC = trim((string) (preg_split('/\s+[—–-]\s+/u', (string) ($c['zone'] ?? ''))[0] ?? ''));
    $res = fv_prevenir_franchise($r, $c, $lieuC, sms_moi_consultant(), (string) (crm_current_user()['name'] ?? ''), (bool) $r['franchise_le']);
    return fv_lire((string) $r['prospect']) + ['bilan' => ['franchises' => [$id => $res]]];
}

function fv_retirer(int $id): array
{
    fv_schema();
    $q = db()->prepare('SELECT prospect, repondu_le FROM crm_fv_appels WHERE id = ?');
    $q->execute([$id]);
    $r = $q->fetch();
    if (!$r) return ['error' => 'introuvable', 'code' => 404];
    if ($r['repondu_le']) return ['error' => 'repondu', 'message' => 'Ce franchisé a déjà répondu : sa réponse reste au dossier.', 'code' => 409];
    db()->prepare('DELETE FROM crm_fv_appels WHERE id = ?')->execute([$id]);
    return fv_lire((string) $r['prospect']);
}

function fv_route(string $method, string $path): ?array
{
    if ($method === 'GET' && $path === '/validation') return fv_lire(trim((string) ($_GET['prospect'] ?? '')));
    if ($method === 'POST' && $path === '/validation') return fv_ajouter(body());
    if ($method === 'POST' && $path === '/validation/envoyer') return fv_envoyer(body());
    if ($method === 'POST' && preg_match('#^/validation/(\d+)/relancer$#', $path, $m)) return fv_relancer((int) $m[1]);
    if ($method === 'DELETE' && preg_match('#^/validation/(\d+)$#', $path, $m)) return fv_retirer((int) $m[1]);
    return null;
}

/* ---------- La page publique du lien (franchisé, sans compte) ---------- */

function fv_page(string $method, string $jeton): void
{
    fv_schema();
    $q = db()->prepare('SELECT * FROM crm_fv_appels WHERE jeton = ?');
    $q->execute([$jeton]);
    $r = $q->fetch();
    $nl = $r && (string) $r['lang'] === 'nl';
    $T = $nl ? [
        'titre' => 'Uw mening over een kandidaat', 'intro' => '{candidat} heeft u gebeld (of zal u bellen) over uw ervaring als franchisenemer.',
        'q1' => 'Heeft de kandidaat u gebeld?', 'oui' => 'Ja', 'non' => 'Nee',
        'q2' => 'Uw indruk', 'bon' => 'Zeer goed profiel', 'creuser' => 'Verder bekijken', 'reserve' => 'Terughoudend',
        'mot' => 'Een woordje (enkel zichtbaar voor het team, facultatief)', 'envoyer' => 'Versturen',
        'merci' => 'Bedankt!', 'merci2' => 'Uw antwoord is goed ontvangen.', 'perdu' => 'Deze link is niet (meer) geldig.',
    ] : [
        'titre' => 'Votre avis sur un candidat', 'intro' => '{candidat} vous a appelé (ou va vous appeler) pour parler de votre expérience de franchisé.',
        'q1' => 'Le candidat vous a-t-il appelé ?', 'oui' => 'Oui', 'non' => 'Non',
        'q2' => 'Votre impression', 'bon' => 'Très bon profil', 'creuser' => 'À creuser', 'reserve' => 'Réservé',
        'mot' => 'Un mot (vu seulement par l’équipe, facultatif)', 'envoyer' => 'Envoyer',
        'merci' => 'Merci !', 'merci2' => 'Votre réponse est bien reçue.', 'perdu' => 'Ce lien n’est pas (ou plus) valable.',
    ];
    $h = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $page = function (string $corps) use ($nl, $T, $h): void {
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'");
        echo '<!doctype html><html lang="' . ($nl ? 'nl' : 'fr') . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $h($T['titre']) . '</title>'
            . '<style>body{margin:0;background:#FCFBF8;color:#232220;font-family:-apple-system,"Helvetica Neue",Arial,sans-serif}main{max-width:460px;margin:0 auto;padding:28px 20px}'
            . 'h1{font-size:22px;font-weight:400;margin:14px 0 8px}p{font-size:15px;line-height:1.5;color:#5c5852}.marque{display:flex;align-items:center;gap:10px;font-size:13px;color:#5c5852}'
            . '.a{width:34px;height:34px;border-radius:8px;background:#8D1D2C;color:#fff;display:flex;align-items:center;justify-content:center}fieldset{border:0;padding:0;margin:20px 0 0}'
            . 'legend{font-size:15px;margin-bottom:10px}.choix{display:flex;flex-direction:column;gap:8px}label.c{display:flex;align-items:center;gap:10px;border:1px solid #e6e0d8;border-radius:10px;padding:12px 14px;background:#fff;font-size:15px;min-height:24px}'
            . 'textarea{width:100%;box-sizing:border-box;border:1px solid #e6e0d8;border-radius:10px;padding:12px;font:inherit;font-size:16px;min-height:90px}'
            . 'button{margin-top:20px;width:100%;min-height:50px;border:0;border-radius:12px;background:#8D1D2C;color:#fff;font:inherit;font-size:16px}</style></head><body><main>'
            . '<div class="marque"><span class="a">A</span>L’Atelier By</div>' . $corps . '</main></body></html>';
        exit;
    };
    if (!$r) $page('<h1>' . $h($T['perdu']) . '</h1>');
    if ($method === 'POST') {
        $appel = ($_POST['appel'] ?? '') === 'oui' ? 'oui' : (($_POST['appel'] ?? '') === 'non' ? 'non' : '');
        $avis = isset(FV_AVIS[(string) ($_POST['avis'] ?? '')]) ? (string) $_POST['avis'] : '';
        $mot = mb_substr(trim((string) ($_POST['mot'] ?? '')), 0, 2000);
        if ($appel !== '') {
            db()->prepare('UPDATE crm_fv_appels SET appel = ?, avis = ?, mot = ?, repondu_le = NOW() WHERE id = ?')
                ->execute([$appel, $appel === 'oui' && $avis !== '' ? $avis : null, $mot !== '' ? $mot : null, (int) $r['id']]);
            $sujet = 'Avis de ' . $r['nom'] . ($r['lieu'] ? ' (' . $r['lieu'] . ')' : '') . ' : '
                . ($appel === 'oui' ? ($avis !== '' ? FV_AVIS[$avis] : 'appel confirmé') : 'pas (encore) appelé');
            try {
                msg_create(['prospect' => (string) $r['prospect'], 'direction' => 'sortant', 'channel' => 'note', 'subject' => $sujet,
                    'body' => $mot !== '' ? $mot : $sujet, 'tags' => ['Appels franchisés']], (string) $r['nom']);
                db()->exec("INSERT INTO crm_settings (skey, svalue) VALUES ('state_seen', '1') ON DUPLICATE KEY UPDATE svalue = CAST(svalue AS UNSIGNED) + 1");
            } catch (Throwable $e) { error_log('fv_page: ' . $e->getMessage()); }
            $page('<h1>' . $h($T['merci']) . '</h1><p>' . $h($T['merci2']) . '</p>');
        }
    }
    $radio = fn (string $nom, string $v, string $l, bool $coche) => '<label class="c"><input type="radio" name="' . $nom . '" value="' . $v . '"' . ($coche ? ' checked' : '') . ($nom === 'appel' ? ' required' : '') . '> ' . $h($l) . '</label>';
    $page('<h1>' . $h($T['titre']) . '</h1><p>' . $h(strtr($T['intro'], ['{candidat}' => (string) $r['prospect']])) . '</p>'
        . '<form method="post"><fieldset><legend>1. ' . $h($T['q1']) . '</legend><div class="choix">' . $radio('appel', 'oui', $T['oui'], $r['appel'] === 'oui') . $radio('appel', 'non', $T['non'], $r['appel'] === 'non') . '</div></fieldset>'
        . '<fieldset><legend>2. ' . $h($T['q2']) . '</legend><div class="choix">' . $radio('avis', 'bon', $T['bon'], $r['avis'] === 'bon') . $radio('avis', 'creuser', $T['creuser'], $r['avis'] === 'creuser') . $radio('avis', 'reserve', $T['reserve'], $r['avis'] === 'reserve') . '</div></fieldset>'
        . '<fieldset><legend>' . $h($T['mot']) . '</legend><textarea name="mot">' . $h($r['mot'] ?? '') . '</textarea></fieldset>'
        . '<button type="submit">' . $h($T['envoyer']) . '</button></form>');
}
