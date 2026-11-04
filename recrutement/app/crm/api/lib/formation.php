<?php
/**
 * Formation des candidats franchisés — Guide des formations et compétences (client, 4 nov. 2026 :
 * « pour chaque candidat le nom des formateurs pour chaque section, qui doivent signer en fin de
 * cours et confirmer les compétences » ; « un lien pour le PWA formateur (QR code pour valider sa
 * section) et le PWA du candidat ; dans le rail Application mobile ; le rapport complet en PDF avec
 * les signatures et les photos » ; « ajouter l'e-mail, un lien par formateur »).
 *
 *  - Les 10 blocs : lib/formation_blocs.php (GÉNÉRÉ depuis le référentiel v25 du client, le même
 *    découpage que le guide) ; un bloc = un formateur.
 *  - Le formateur d'un bloc pour un candidat = la variable du guide `formateur_<n>` : valeur retenue
 *    pour le candidat (crm_doc_valeurs), sinon celle du réseau (Conditions du contrat). UNE source :
 *    le guide imprimé et l'application disent le même nom.
 *  - Un formateur = un NOM (crm_fmt_formateurs : nom unique, e-mail, jeton) → UN lien et UN QR code,
 *    pour tous ses blocs et tous ses candidats. Un candidat suivi = crm_fmt_suivis (jeton de son
 *    application). Les jetons ne sont jamais devinables (32 hex) ; « ↻ Nouveau lien » les remplace.
 *  - Validation d'un bloc (crm_fmt_validations, une par candidat et par bloc) : chaque point
 *    « acquis » / « à revoir » + commentaire, dates, heures, lieu, au moins une photo
 *    (crm_fmt_photos, en base), signature du formateur ET du candidat (PNG dessinés sur le
 *    téléphone du formateur). Une fois validé : verrouillé ; « Rouvrir » depuis le CRM.
 *  - Rapport PDF (CRM et application du candidat) : synthèse, puis chaque bloc avec ses points, ses
 *    photos et ses signatures (docpdf_rendre, le moteur des documents).
 *  Routes : /formation/* (CRM, session) et /formation-app/* (public, par jeton).
 */

const FMT_PHOTO_MAX = 6 * 1024 * 1024;
const FMT_PHOTOS_PAR_BLOC = 12;

function fmt_blocs(): array
{
    static $b = null;
    return $b ??= require __DIR__ . '/formation_blocs.php';
}

function fmt_schema(): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    if (setting('formation_schema_v') === '1') return;
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_fmt_suivis (
        prospect VARCHAR(190) NOT NULL PRIMARY KEY,
        token CHAR(32) NOT NULL,
        ajoute TINYINT(1) NOT NULL DEFAULT 0,
        cree_le DATETIME NOT NULL,
        UNIQUE KEY uq_fmt_suivi_tok (token)
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_fmt_formateurs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nom VARCHAR(190) NOT NULL,
        email VARCHAR(190) NULL,
        token CHAR(32) NOT NULL,
        cree_le DATETIME NOT NULL,
        UNIQUE KEY uq_fmt_form_nom (nom),
        UNIQUE KEY uq_fmt_form_tok (token)
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_fmt_validations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        prospect VARCHAR(190) NOT NULL,
        bloc TINYINT NOT NULL,
        formateur VARCHAR(190) NOT NULL,
        items MEDIUMTEXT NULL,
        du DATE NULL, au DATE NULL,
        heures VARCHAR(20) NULL,
        lieu VARCHAR(190) NULL,
        commentaire TEXT NULL,
        sig_formateur MEDIUMTEXT NULL,
        sig_candidat MEDIUMTEXT NULL,
        valide_le DATETIME NOT NULL,
        UNIQUE KEY uq_fmt_val (prospect, bloc)
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_fmt_photos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        prospect VARCHAR(190) NOT NULL,
        bloc TINYINT NOT NULL,
        mime VARCHAR(40) NOT NULL,
        data MEDIUMBLOB NOT NULL,
        cree_le DATETIME NOT NULL,
        KEY k_fmt_photo (prospect, bloc)
    ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    setting_put('formation_schema_v', '1');
}

function fmt_jeton(): string { return bin2hex(random_bytes(16)); }

/** L'adresse de l'application de formation (la même pour tous : le jeton choisit la personne). */
function fmt_app_url(string $role, string $token): string
{
    $base = rtrim((string) setting('crm_public_url'), '/');
    return $base . '/formation/#' . ($role === 'f' ? 'f' : 'c') . '=' . $token;
}

/** Un nom de formateur utilisable (le défaut « …… » du guide imprimé ne désigne personne). */
function fmt_nom_propre(string $s): string
{
    $s = trim(preg_replace('/\s+/u', ' ', $s));
    return preg_match('/^[.…\s_-]*$/u', $s) ? '' : mb_substr($s, 0, 190);
}

/** Le formateur de chaque bloc pour ce candidat : retenu > réseau ; [n => ['nom', 'source']]. */
function fmt_noms(string $prospect, ?array $reseau = null): array
{
    $reseau ??= (array) (doc_termes_lire()['reseau'] ?? []);
    $val = doc_valeurs_lire($prospect);
    $out = [];
    foreach (fmt_blocs() as $b) {
        $k = 'formateur_' . $b['n'];
        $r = fmt_nom_propre((string) ($val[$k] ?? ''));
        $d = fmt_nom_propre((string) ($reseau[$k] ?? ''));
        $out[$b['n']] = $r !== '' ? ['nom' => $r, 'source' => 'candidat'] : ($d !== '' ? ['nom' => $d, 'source' => 'reseau'] : ['nom' => '', 'source' => '']);
    }
    return $out;
}

/** Les candidats suivis : à l'étape « Signature » ou après (pas arrêtés, sauf abouti), plus ceux ajoutés à la main. */
function fmt_candidats(): array
{
    fmt_schema();
    $pdo = db();
    require_once __DIR__ . '/projets.php';
    $sig = proj_etape_signature($pdo);
    $ajoutes = [];
    foreach ($pdo->query('SELECT prospect FROM crm_fmt_suivis') as $r) $ajoutes[(string) $r['prospect']] = true;
    $out = [];
    foreach ($pdo->query('SELECT id, name, email, lang, zone, stage_idx, closed, closure_reason FROM crm_candidates ORDER BY name') as $c) {
        $nom = (string) $c['name'];
        $abouti = (int) $c['closed'] === 1 && preg_match('/abouti|ouverte/i', (string) $c['closure_reason']) === 1;
        $dedans = isset($ajoutes[$nom])
            || ($sig !== null && (int) $c['stage_idx'] >= $sig && ((int) $c['closed'] === 0 || $abouti));
        if ($dedans) $out[$nom] = $c;
    }
    return $out;
}

/** Le jeton de l'application d'un candidat (créé au besoin). */
function fmt_jeton_candidat(string $prospect, bool $ajoute = false): string
{
    fmt_schema();
    $st = db()->prepare('SELECT token FROM crm_fmt_suivis WHERE prospect = ?');
    $st->execute([$prospect]);
    $t = $st->fetchColumn();
    if ($t) {
        if ($ajoute) db()->prepare('UPDATE crm_fmt_suivis SET ajoute = 1 WHERE prospect = ?')->execute([$prospect]);
        return (string) $t;
    }
    $t = fmt_jeton();
    db()->prepare('INSERT INTO crm_fmt_suivis (prospect, token, ajoute, cree_le) VALUES (?,?,?,NOW())')->execute([$prospect, $t, $ajoute ? 1 : 0]);
    return $t;
}

/** La fiche d'un formateur par son nom (créée au besoin) : ['id','nom','email','token']. */
function fmt_formateur(string $nom, ?string $email = null): ?array
{
    fmt_schema();
    $nom = fmt_nom_propre($nom);
    if ($nom === '') return null;
    $st = db()->prepare('SELECT id, nom, email, token FROM crm_fmt_formateurs WHERE nom = ?');
    $st->execute([$nom]);
    $f = $st->fetch();
    if (!$f) {
        db()->prepare('INSERT INTO crm_fmt_formateurs (nom, email, token, cree_le) VALUES (?,?,?,NOW())')
            ->execute([$nom, $email !== null && $email !== '' ? $email : null, fmt_jeton()]);
        $st->execute([$nom]);
        $f = $st->fetch();
    } elseif ($email !== null) {
        db()->prepare('UPDATE crm_fmt_formateurs SET email = ? WHERE id = ?')->execute([$email !== '' ? $email : null, (int) $f['id']]);
        $f['email'] = $email !== '' ? $email : null;
    }
    return $f ?: null;
}

/** Les validations d'un candidat, par bloc (sans les signatures, sauf demandées). */
function fmt_validations(string $prospect, bool $avecSignatures = false): array
{
    fmt_schema();
    $cols = 'bloc, formateur, items, du, au, heures, lieu, commentaire, valide_le' . ($avecSignatures ? ', sig_formateur, sig_candidat' : '');
    $st = db()->prepare("SELECT $cols FROM crm_fmt_validations WHERE prospect = ?");
    $st->execute([$prospect]);
    $out = [];
    foreach ($st->fetchAll() as $v) {
        $v['items'] = json_decode((string) $v['items'], true) ?: [];
        $out[(int) $v['bloc']] = $v;
    }
    return $out;
}

/** Les photos d'un candidat : [bloc => [id…]]. */
function fmt_photos_ids(string $prospect): array
{
    fmt_schema();
    $st = db()->prepare('SELECT id, bloc FROM crm_fmt_photos WHERE prospect = ? ORDER BY id');
    $st->execute([$prospect]);
    $out = [];
    foreach ($st->fetchAll() as $p) $out[(int) $p['bloc']][] = (int) $p['id'];
    return $out;
}

/** Résumé d'une validation : points acquis / total. */
function fmt_compte(array $bloc, ?array $v): array
{
    $total = count($bloc['items']);
    $acq = 0;
    if ($v) foreach ($bloc['items'] as $it) if ((($v['items'][$it['id']]['etat'] ?? '') === 'acquis')) $acq++;
    return [$acq, $total];
}

/** L'écran « Application mobile » du CRM. */
function fmt_suivi(): array
{
    $reseau = (array) (doc_termes_lire()['reseau'] ?? []);
    $formateurs = [];
    foreach (db()->query('SELECT id, nom, email, token FROM crm_fmt_formateurs ORDER BY nom') as $f) $formateurs[mb_strtolower((string) $f['nom'])] = $f;
    $cands = [];
    $stages = db()->query('SELECT name FROM crm_stages ORDER BY position')->fetchAll(PDO::FETCH_COLUMN);
    foreach (fmt_candidats() as $nom => $c) {
        $tok = fmt_jeton_candidat($nom);
        $noms = fmt_noms($nom, $reseau);
        $vals = fmt_validations($nom);
        $photos = fmt_photos_ids($nom);
        $blocs = [];
        $valides = 0;
        foreach (fmt_blocs() as $b) {
            $n = $b['n'];
            $fn = $noms[$n]['nom'];
            $f = $fn !== '' ? ($formateurs[mb_strtolower($fn)] ?? fmt_formateur($fn)) : null;
            if ($f) $formateurs[mb_strtolower($fn)] = $f;
            $v = $vals[$n] ?? null;
            [$acq, $tot] = fmt_compte($b, $v);
            if ($v) $valides++;
            $blocs[] = [
                'n' => $n, 'formateur' => $fn, 'source' => $noms[$n]['source'],
                'email' => $f ? (string) ($f['email'] ?? '') : '', 'lien' => $f ? fmt_app_url('f', (string) $f['token']) : '',
                'valideLe' => $v ? (string) $v['valide_le'] : '', 'acquis' => $acq, 'total' => $tot, 'photos' => count($photos[$n] ?? []),
            ];
        }
        $cands[] = [
            'nom' => $nom, 'email' => (string) $c['email'], 'lang' => (string) ($c['lang'] ?: 'fr'), 'zone' => (string) $c['zone'],
            'etape' => (int) $c['stage_idx'], 'etapeNom' => (string) ($stages[(int) $c['stage_idx']] ?? ''),
            'lien' => fmt_app_url('c', $tok), 'valides' => $valides, 'blocs' => $blocs,
        ];
    }
    $listeF = array_values(array_map(fn ($f) => ['nom' => (string) $f['nom'], 'email' => (string) ($f['email'] ?? ''), 'lien' => fmt_app_url('f', (string) $f['token'])], $formateurs));
    usort($listeF, fn ($a, $b) => strcasecmp($a['nom'], $b['nom']));
    return [
        'blocs' => array_map(fn ($b) => ['n' => $b['n'], 'titre' => $b['fr'], 'role' => $b['role'], 'fo' => $b['fo'], 'points' => count($b['items'])], fmt_blocs()),
        'candidats' => $cands, 'formateurs' => $listeF, 'adresse' => (string) setting('crm_public_url'),
    ];
}

/* ---------------- textes fixes des e-mails et du rapport (relus, jamais d'IA) ---------------- */

function fmt_t(string $lang, string $k): string
{
    static $T = [
        'fr' => [
            'mail_c_objet' => 'Votre formation L’Atelier By : votre application',
            'mail_c' => "Bonjour {prenom},\n\nVoici votre application de formation : vous y suivez les dix blocs de votre formation initiale, les compétences validées par vos formateurs et votre rapport de formation.\n\n👉 Ouvrir mon application : {lien}\n\nAjoutez-la à l’écran d’accueil de votre téléphone pour la retrouver facilement.\n\nL’équipe L’Atelier By",
            'mail_f_objet' => 'L’Atelier By : votre lien formateur',
            'mail_f' => "Bonjour {prenom},\n\nVoici votre lien formateur L’Atelier By. Il vous montre les candidats que vous formez et les blocs qui vous sont confiés. En fin de formation, vous y confirmez les compétences, ajoutez des photos et signez avec le candidat.\n\n👉 Ouvrir l’application formateur : {lien}\n\nCe lien vous est personnel : ne le transférez pas.\n\nL’équipe L’Atelier By",
            'rap_titre' => 'RAPPORT DE FORMATION ET DE COMPÉTENCES', 'franchise' => 'Franchisé', 'pv' => 'Point de Vente', 'edite' => 'édité le',
            'synthese' => 'Synthèse', 'bloc' => 'Bloc', 'formateur' => 'Formateur', 'valide' => 'Validé le', 'acquis' => 'Acquis',
            'point' => 'Compétence ou formation', 'niveau' => 'Niveau attendu', 'resultat' => 'Résultat', 'commentaire' => 'Commentaire',
            'r_acquis' => 'Acquis', 'r_revoir' => 'À revoir', 'photos' => 'Photos de la formation', 'signatures' => 'Signatures',
            'sig_f' => 'Le formateur', 'sig_c' => 'Le Franchisé', 'du' => 'du', 'au' => 'au', 'heures' => 'heures', 'lieu' => 'Lieu',
            'non_valide' => 'Pas encore validé.', 'remarque' => 'Remarque du formateur',
            'pied' => 'Rapport établi à partir des validations faites par les formateurs dans l’application de formation L’Atelier By.',
        ],
        'nl' => [
            'mail_c_objet' => 'Uw opleiding bij L’Atelier By: uw app',
            'mail_c' => "Beste {prenom},\n\nHier is uw opleidingsapp: u volgt er de tien blokken van uw initiële opleiding, de competenties die uw opleiders hebben gevalideerd en uw opleidingsrapport.\n\n👉 Mijn app openen: {lien}\n\nVoeg ze toe aan het beginscherm van uw telefoon om ze makkelijk terug te vinden.\n\nHet team van L’Atelier By",
            'mail_f_objet' => 'L’Atelier By: uw opleiderslink',
            'mail_f' => "Beste {prenom},\n\nHier is uw opleiderslink van L’Atelier By. U ziet er de kandidaten die u opleidt en de blokken die u zijn toevertrouwd. Aan het einde van de opleiding bevestigt u er de competenties, voegt u foto’s toe en ondertekent u samen met de kandidaat.\n\n👉 De opleidersapp openen: {lien}\n\nDeze link is persoonlijk: stuur hem niet door.\n\nHet team van L’Atelier By",
            'rap_titre' => 'OPLEIDINGS- EN COMPETENTIERAPPORT', 'franchise' => 'Franchisenemer', 'pv' => 'Verkooppunt', 'edite' => 'opgesteld op',
            'synthese' => 'Overzicht', 'bloc' => 'Blok', 'formateur' => 'Opleider', 'valide' => 'Gevalideerd op', 'acquis' => 'Verworven',
            'point' => 'Competentie of opleiding', 'niveau' => 'Verwacht niveau', 'resultat' => 'Resultaat', 'commentaire' => 'Opmerking',
            'r_acquis' => 'Verworven', 'r_revoir' => 'Te herhalen', 'photos' => 'Foto’s van de opleiding', 'signatures' => 'Handtekeningen',
            'sig_f' => 'De opleider', 'sig_c' => 'De Franchisenemer', 'du' => 'van', 'au' => 'tot', 'heures' => 'uur', 'lieu' => 'Plaats',
            'non_valide' => 'Nog niet gevalideerd.', 'remarque' => 'Opmerking van de opleider',
            'pied' => 'Rapport opgesteld op basis van de validaties door de opleiders in de opleidingsapp van L’Atelier By.',
        ],
    ];
    $lang = $lang === 'nl' ? 'nl' : 'fr';
    return $T[$lang][$k] ?? $T['fr'][$k] ?? $k;
}

/** Envoie le lien par e-mail (candidat : sa langue ; formateur : français). */
function fmt_envoyer(string $role, string $email, string $nom, string $lien, string $lang): array
{
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'error' => 'adresse'];
    if (!smtp_configured()) return ['ok' => false, 'error' => 'sans_smtp'];
    $prenom = trim(explode(' ', trim($nom))[0] ?? '') ?: $nom;
    $k = $role === 'f' ? 'mail_f' : 'mail_c';
    $corps = strtr(fmt_t($lang, $k), ['{prenom}' => $prenom, '{lien}' => $lien]);
    $objet = fmt_t($lang, $k . '_objet');
    $err = null;
    $ok = smtp_send($email, $objet, $corps, $err, [], mail_html_for($corps, $lang === 'nl' ? 'nl' : 'fr'));
    return $ok ? ['ok' => true] : ['ok' => false, 'error' => $err ?: 'envoi'];
}

/* ---------------- rapport PDF ---------------- */

function fmt_rapport_html(string $prospect): string
{
    $st = db()->prepare('SELECT name, lang, zone FROM crm_candidates WHERE name = ? LIMIT 1');
    $st->execute([$prospect]);
    $c = $st->fetch() ?: ['name' => $prospect, 'lang' => 'fr', 'zone' => ''];
    $lang = (string) $c['lang'] === 'nl' ? 'nl' : 'fr';
    $t = fn ($k) => fmt_t($lang, $k);
    $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $vals = fmt_validations($prospect, true);
    $noms = fmt_noms($prospect);
    $date = fn ($d) => $d ? date('d/m/Y', strtotime((string) $d)) : '';
    $logo = '<img src="img/logo.png" alt="L’Atelier By" style="height:12mm">';
    $h = '<!doctype html><html lang="' . $lang . '"><head><meta charset="utf-8"><style>'
        . '@page{size:A4;margin:14mm 14mm 16mm}body{font-family:Arial,Helvetica,sans-serif;color:#1D1D1F;font-size:9.5pt;line-height:1.4}'
        . 'h1{font-size:15pt;margin:4mm 0 1mm}h2{font-size:11pt;margin:6mm 0 2mm}table{width:100%;border-collapse:collapse;margin:0 0 3mm}'
        . 'td,th{border:.25mm solid #C7C7CC;padding:1.6mm 2mm;text-align:left;vertical-align:top}th{background:#F2F2F7;font-weight:bold}'
        . '.bande{background:#8D1D2C;color:#fff;padding:2mm 3mm;font-weight:bold;margin-top:6mm}.ok{color:#1A6629;font-weight:bold}.rv{color:#A0610A;font-weight:bold}'
        . '.ph td{border:0;padding:1mm;width:33%}.ph img{width:100%;height:48mm;object-fit:cover}.sig img{height:22mm}.gris{color:#86868B}.bloc{page-break-before:always}'
        // Impression soignée : un titre n'est jamais seul en bas de page, une rangée de photos et le
        // cadre des signatures ne se coupent pas, l'en-tête du tableau se répète sur la page suivante.
        . 'h1,h2,.bande{page-break-after:avoid;break-after:avoid}thead{display:table-header-group}tr{page-break-inside:avoid;break-inside:avoid}'
        . '.garde{page-break-inside:avoid;break-inside:avoid}.ph,.sig{page-break-inside:avoid;break-inside:avoid}'
        . '</style></head><body>';
    $h .= '<table style="border:0"><tr><td style="border:0">' . $logo . '</td><td style="border:0;text-align:right" class="gris">' . $e($t('edite')) . ' ' . date('d/m/Y') . '</td></tr></table>';
    $h .= '<h1>' . $e($t('rap_titre')) . '</h1><div>' . $e($t('franchise')) . ' : <b>' . $e($c['name']) . '</b>' . ($c['zone'] !== '' ? ' · ' . $e($t('pv')) . ' : ' . $e($c['zone']) : '') . '</div>';
    $h .= '<h2>' . $e($t('synthese')) . '</h2><table><thead><tr><th>' . $e($t('bloc')) . '</th><th>' . $e($t('formateur')) . '</th><th>' . $e($t('valide')) . '</th><th>' . $e($t('acquis')) . '</th></tr></thead>';
    foreach (fmt_blocs() as $b) {
        $v = $vals[$b['n']] ?? null;
        [$acq, $tot] = fmt_compte($b, $v);
        $h .= '<tr><td>' . $b['n'] . '. ' . $e($b[$lang] ?? $b['fr']) . '</td><td>' . $e($v['formateur'] ?? $noms[$b['n']]['nom']) . '</td><td>' . ($v ? $date($v['valide_le']) : '—') . '</td><td>' . ($v ? "$acq / $tot" : '—') . '</td></tr>';
    }
    $h .= '</table><div class="gris">' . $e($t('pied')) . '</div>';
    $phSt = db()->prepare('SELECT mime, data FROM crm_fmt_photos WHERE prospect = ? AND bloc = ? ORDER BY id');
    foreach (fmt_blocs() as $b) {
        $v = $vals[$b['n']] ?? null;
        if (!$v) continue;
        $h .= '<div class="bloc"><div class="bande">' . $e(mb_strtoupper(($lang === 'nl' ? 'Blok ' : 'Bloc ') . $b['n'] . ' · ' . ($b[$lang] ?? $b['fr']))) . ' &nbsp; ' . $e($b['fo']) . '</div>';
        $h .= '<p>' . $e($t('formateur')) . ' : <b>' . $e($v['formateur']) . '</b> (' . $e($lang === 'nl' ? $b['roleNl'] : $b['role']) . ')'
            . ($v['du'] ? ' · ' . $e($t('du')) . ' ' . $date($v['du']) : '') . ($v['au'] ? ' ' . $e($t('au')) . ' ' . $date($v['au']) : '')
            . ($v['heures'] ? ' · ' . $e($v['heures']) . ' ' . $e($t('heures')) : '') . ($v['lieu'] ? ' · ' . $e($t('lieu')) . ' : ' . $e($v['lieu']) : '') . '</p>';
        $h .= '<table><thead><tr><th>' . $e($t('point')) . '</th><th>' . $e($t('niveau')) . '</th><th>' . $e($t('resultat')) . '</th><th>' . $e($t('commentaire')) . '</th></tr></thead>';
        foreach ($b['items'] as $it) {
            $r = $v['items'][$it['id']] ?? [];
            $etat = (string) ($r['etat'] ?? '');
            $h .= '<tr><td>' . $e($lang === 'nl' ? $it['nl'] : $it['fr']) . '</td><td>' . $e($lang === 'nl' ? $it['nnl'] : $it['nfr']) . '</td><td>'
                . ($etat === 'acquis' ? '<span class="ok">' . $e($t('r_acquis')) . '</span>' : ($etat === 'revoir' ? '<span class="rv">' . $e($t('r_revoir')) . '</span>' : '—'))
                . '</td><td>' . $e($r['com'] ?? '') . '</td></tr>';
        }
        $h .= '</table>';
        if (trim((string) $v['commentaire']) !== '') $h .= '<p><b>' . $e($t('remarque')) . '</b> : ' . nl2br($e($v['commentaire'])) . '</p>';
        $phSt->execute([$prospect, $b['n']]);
        $ph = $phSt->fetchAll();
        if ($ph) {
            $h .= '<div class="garde"><h2>' . $e($t('photos')) . '</h2><table class="ph">';
            foreach (array_chunk($ph, 3) as $ligne) {
                $h .= '<tr>';
                foreach ($ligne as $p) $h .= '<td><img src="' . fmt_photo_pdf((string) $p['data']) . '"></td>';
                $h .= str_repeat('<td></td>', 3 - count($ligne)) . '</tr>';
            }
            $h .= '</table></div>';
        }
        $h .= '<div class="garde"><h2>' . $e($t('signatures')) . '</h2><table class="sig"><tr>'
            . '<td style="width:50%"><b>' . $e($t('sig_f')) . '</b> · ' . $e($v['formateur']) . ' · ' . $date($v['valide_le']) . '<br>' . (str_starts_with((string) $v['sig_formateur'], 'data:image/png;base64,') ? '<img src="' . $e($v['sig_formateur']) . '">' : '') . '</td>'
            . '<td><b>' . $e($t('sig_c')) . '</b> · ' . $e($c['name']) . ' · ' . $date($v['valide_le']) . '<br>' . (str_starts_with((string) $v['sig_candidat'], 'data:image/png;base64,') ? '<img src="' . $e($v['sig_candidat']) . '">' : '') . '</td></tr></table></div></div>';
    }
    return $h . '</body></html>';
}

/** Une photo recadrée au format de sa case (wkhtmltopdf ignore object-fit), en data:. */
function fmt_photo_pdf(string $data): string
{
    if (function_exists('imagecreatefromstring') && ($im = @imagecreatefromstring($data))) {
        $w = imagesx($im); $hh = imagesy($im);
        $W = 600; $H = 450; $r = $W / $H;
        if ($w / $hh > $r) { $cw = (int) round($hh * $r); $cx = (int) (($w - $cw) / 2); $cy = 0; $ch = $hh; }
        else { $ch = (int) round($w / $r); $cy = (int) (($hh - $ch) / 2); $cx = 0; $cw = $w; }
        $out = imagecreatetruecolor($W, $H);
        imagecopyresampled($out, $im, 0, 0, $cx, $cy, $W, $H, $cw, $ch);
        ob_start(); imagejpeg($out, null, 80); $j = (string) ob_get_clean();
        return 'data:image/jpeg;base64,' . base64_encode($j);
    }
    $f = new finfo(FILEINFO_MIME_TYPE);
    return 'data:' . ($f->buffer($data) ?: 'image/jpeg') . ';base64,' . base64_encode($data);
}

function fmt_rapport_pdf(string $prospect): void
{
    require_once __DIR__ . '/docpdf.php';
    $err = null;
    $pdf = docpdf_rendre(docpdf_integrer(fmt_rapport_html($prospect)), $err);
    if ($pdf === null) out(['error' => 'pdf', 'message' => $err ?: 'PDF impossible'], 500);
    $nomF = preg_replace('/[^\p{L}\p{N} ._-]+/u', '', $prospect) . ' - Rapport de formation.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . (!empty($_GET['dl']) ? 'attachment' : 'inline') . '; filename="' . rawurlencode($nomF) . '"; filename*=UTF-8\'\'' . rawurlencode($nomF));
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

/* ---------------- routes du CRM (session) ---------------- */

function formation_route(string $method, string $path, array $user): ?array
{
    fmt_schema();
    if ($method === 'GET' && $path === '/formation/suivi') return fmt_suivi();
    $b = in_array($method, ['POST', 'PUT', 'DELETE'], true) ? body() : [];
    $prospect = mb_substr(trim((string) ($b['prospect'] ?? ($_GET['prospect'] ?? ''))), 0, 190);
    if ($method === 'POST' && $path === '/formation/suivi') {
        $st = db()->prepare('SELECT COUNT(*) FROM crm_candidates WHERE name = ?');
        $st->execute([$prospect]);
        if (!(int) $st->fetchColumn()) return ['error' => 'introuvable', '_code' => 404];
        fmt_jeton_candidat($prospect, true);
        audit_log('formation_suivi', 'candidate', $prospect);
        return ['ok' => true];
    }
    if ($method === 'PUT' && $path === '/formation/formateur') {
        $n = (int) ($b['bloc'] ?? 0);
        if ($prospect === '' || $n < 1 || $n > count(fmt_blocs())) return ['error' => 'bloc', '_code' => 422];
        $nom = fmt_nom_propre((string) ($b['nom'] ?? ''));
        $email = trim((string) ($b['email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return ['error' => 'email', '_code' => 422];
        doc_valeurs_ecrire($prospect, ['formateur_' . $n => $nom]);
        if ($nom !== '') fmt_formateur($nom, array_key_exists('email', $b) ? $email : null);
        audit_log('formation_formateur', 'candidate', $prospect, ['bloc' => $n, 'formateur' => $nom]);
        return ['ok' => true];
    }
    if ($method === 'POST' && $path === '/formation/envoyer') {
        if (($b['role'] ?? '') === 'f') {
            $f = fmt_formateur((string) ($b['nom'] ?? ''));
            if (!$f) return ['error' => 'formateur', '_code' => 404];
            $r = fmt_envoyer('f', (string) ($f['email'] ?? ''), (string) $f['nom'], fmt_app_url('f', (string) $f['token']), 'fr');
        } else {
            $st = db()->prepare('SELECT email, lang FROM crm_candidates WHERE name = ? LIMIT 1');
            $st->execute([$prospect]);
            $c = $st->fetch();
            if (!$c) return ['error' => 'introuvable', '_code' => 404];
            $r = fmt_envoyer('c', (string) $c['email'], $prospect, fmt_app_url('c', fmt_jeton_candidat($prospect)), (string) $c['lang']);
        }
        if ($r['ok']) audit_log('formation_lien_envoye', ($b['role'] ?? '') === 'f' ? 'formateur' : 'candidate', ($b['role'] ?? '') === 'f' ? (string) ($b['nom'] ?? '') : $prospect);
        return $r + ($r['ok'] ? [] : ['_code' => 422]);
    }
    if ($method === 'POST' && $path === '/formation/nouveau-lien') {
        if (($b['role'] ?? '') === 'f') {
            $f = fmt_formateur((string) ($b['nom'] ?? ''));
            if (!$f) return ['error' => 'formateur', '_code' => 404];
            db()->prepare('UPDATE crm_fmt_formateurs SET token = ? WHERE id = ?')->execute([fmt_jeton(), (int) $f['id']]);
        } else {
            fmt_jeton_candidat($prospect);
            db()->prepare('UPDATE crm_fmt_suivis SET token = ? WHERE prospect = ?')->execute([fmt_jeton(), $prospect]);
        }
        audit_log('formation_nouveau_lien', ($b['role'] ?? '') === 'f' ? 'formateur' : 'candidate', ($b['role'] ?? '') === 'f' ? (string) ($b['nom'] ?? '') : $prospect);
        return ['ok' => true];
    }
    if ($method === 'POST' && $path === '/formation/rouvrir') {
        $n = (int) ($b['bloc'] ?? 0);
        db()->prepare('DELETE FROM crm_fmt_validations WHERE prospect = ? AND bloc = ?')->execute([$prospect, $n]);
        audit_log('formation_rouvrir', 'candidate', $prospect, ['bloc' => $n]);
        return ['ok' => true];
    }
    if ($method === 'GET' && $path === '/formation/rapport') { fmt_rapport_pdf($prospect); }
    if ($method === 'GET' && $path === '/formation/photo') {
        $st = db()->prepare('SELECT mime, data FROM crm_fmt_photos WHERE id = ?');
        $st->execute([(int) ($_GET['id'] ?? 0)]);
        fmt_servir_photo($st->fetch());
    }
    return null;
}

function fmt_servir_photo($p): void
{
    if (!$p) out(['error' => 'not_found'], 404);
    header('Content-Type: ' . $p['mime']);
    header('Cache-Control: private, max-age=86400');
    echo $p['data'];
    exit;
}

/* ---------------- application (public, par jeton) ---------------- */

/** Le porteur d'un jeton : ['role' => 'c'|'f', 'prospect'|'formateur'…] ou null. */
function fmt_porteur(string $t): ?array
{
    if (!preg_match('/^[0-9a-f]{32}$/', $t)) return null;
    fmt_schema();
    $st = db()->prepare('SELECT prospect FROM crm_fmt_suivis WHERE token = ?');
    $st->execute([$t]);
    if ($p = $st->fetchColumn()) return ['role' => 'c', 'prospect' => (string) $p];
    $st = db()->prepare('SELECT id, nom, email FROM crm_fmt_formateurs WHERE token = ?');
    $st->execute([$t]);
    if ($f = $st->fetch()) return ['role' => 'f', 'formateur' => $f];
    return null;
}

/** Les blocs qu'un formateur peut valider : [prospect => [n…]] (candidats suivis seulement). */
function fmt_blocs_du_formateur(string $nom): array
{
    $reseau = (array) (doc_termes_lire()['reseau'] ?? []);
    $out = [];
    foreach (fmt_candidats() as $p => $c) {
        foreach (fmt_noms($p, $reseau) as $n => $x) if ($x['nom'] !== '' && mb_strtolower($x['nom']) === mb_strtolower($nom)) $out[$p][] = $n;
    }
    return $out;
}

function fmt_vue_bloc(array $b, ?array $v, array $photos, string $formateur, bool $avecSignatures): array
{
    return [
        'n' => $b['n'], 'fr' => $b['fr'], 'nl' => $b['nl'], 'role' => $b['role'], 'roleNl' => $b['roleNl'], 'fo' => $b['fo'],
        'items' => $b['items'], 'formateur' => $formateur, 'photos' => $photos,
        'validation' => $v ? [
            'items' => $v['items'], 'du' => (string) $v['du'], 'au' => (string) $v['au'], 'heures' => (string) $v['heures'],
            'lieu' => (string) $v['lieu'], 'commentaire' => (string) $v['commentaire'], 'valideLe' => (string) $v['valide_le'],
            'formateur' => (string) $v['formateur'],
        ] + ($avecSignatures ? ['sigFormateur' => (string) $v['sig_formateur'], 'sigCandidat' => (string) $v['sig_candidat']] : []) : null,
    ];
}

function formation_app_route(string $method, string $path): ?array
{
    $b = in_array($method, ['POST', 'DELETE'], true) ? body() : [];
    $t = (string) ($b['t'] ?? ($_GET['t'] ?? ''));
    $qui = fmt_porteur($t);
    if (!$qui) return ['error' => 'lien', '_code' => 403];
    if ($method === 'GET' && $path === '/formation-app/vue') {
        if ($qui['role'] === 'c') {
            $p = $qui['prospect'];
            $st = db()->prepare('SELECT name, lang, zone FROM crm_candidates WHERE name = ? LIMIT 1');
            $st->execute([$p]);
            $c = $st->fetch();
            if (!$c) return ['error' => 'lien', '_code' => 403];
            $noms = fmt_noms($p);
            $vals = fmt_validations($p);
            $ph = fmt_photos_ids($p);
            return ['role' => 'c', 'nom' => $c['name'], 'lang' => (string) ($c['lang'] ?: 'fr'), 'zone' => (string) $c['zone'],
                'blocs' => array_map(fn ($bl) => fmt_vue_bloc($bl, $vals[$bl['n']] ?? null, $ph[$bl['n']] ?? [], $noms[$bl['n']]['nom'], false), fmt_blocs())];
        }
        $f = $qui['formateur'];
        $cands = [];
        $parBloc = [];
        foreach (fmt_blocs() as $bl) $parBloc[$bl['n']] = $bl;
        $st = db()->prepare('SELECT name, lang, zone FROM crm_candidates WHERE name = ? LIMIT 1');
        foreach (fmt_blocs_du_formateur((string) $f['nom']) as $p => $ns) {
            $st->execute([$p]);
            $c = $st->fetch();
            $vals = fmt_validations($p, true);
            $ph = fmt_photos_ids($p);
            $cands[] = ['nom' => $p, 'lang' => (string) ($c['lang'] ?? 'fr'), 'zone' => (string) ($c['zone'] ?? ''),
                'blocs' => array_map(fn ($n) => fmt_vue_bloc($parBloc[$n], $vals[$n] ?? null, $ph[$n] ?? [], (string) $f['nom'], true), $ns)];
        }
        return ['role' => 'f', 'nom' => (string) $f['nom'], 'candidats' => $cands];
    }
    if ($method === 'GET' && $path === '/formation-app/photo') {
        $st = db()->prepare('SELECT prospect, bloc, mime, data FROM crm_fmt_photos WHERE id = ?');
        $st->execute([(int) ($_GET['id'] ?? 0)]);
        $p = $st->fetch();
        if (!$p || !fmt_peut_voir($qui, (string) $p['prospect'], (int) $p['bloc'])) out(['error' => 'not_found'], 404);
        fmt_servir_photo($p);
    }
    if ($method === 'GET' && $path === '/formation-app/rapport') {
        if ($qui['role'] !== 'c') return ['error' => 'lien', '_code' => 403];
        fmt_rapport_pdf($qui['prospect']);
    }
    // --- écritures : le formateur seulement, sur SES blocs non encore validés ---
    if ($qui['role'] !== 'f') return ['error' => 'lien', '_code' => 403];
    $p = mb_substr(trim((string) ($b['prospect'] ?? ($_GET['prospect'] ?? ''))), 0, 190);
    $n = (int) ($b['bloc'] ?? ($_GET['bloc'] ?? 0));
    $siens = fmt_blocs_du_formateur((string) $qui['formateur']['nom']);
    if (!in_array($n, $siens[$p] ?? [], true)) return ['error' => 'bloc', '_code' => 403];
    $deja = fmt_validations($p)[$n] ?? null;
    if ($method === 'POST' && $path === '/formation-app/photo') {
        if ($deja) return ['error' => 'valide', '_code' => 409];
        $data = (string) ($b['data'] ?? '');
        if (!preg_match('#^data:image/(jpeg|png|webp);base64,#', $data, $m)) return ['error' => 'image', '_code' => 422];
        $bin = base64_decode(substr($data, strpos($data, ',') + 1), true);
        if ($bin === false || strlen($bin) > FMT_PHOTO_MAX || !@getimagesizefromstring($bin)) return ['error' => 'image', '_code' => 422];
        $c = db()->prepare('SELECT COUNT(*) FROM crm_fmt_photos WHERE prospect = ? AND bloc = ?');
        $c->execute([$p, $n]);
        if ((int) $c->fetchColumn() >= FMT_PHOTOS_PAR_BLOC) return ['error' => 'trop', '_code' => 422];
        db()->prepare('INSERT INTO crm_fmt_photos (prospect, bloc, mime, data, cree_le) VALUES (?,?,?,?,NOW())')->execute([$p, $n, 'image/' . $m[1], $bin]);
        return ['ok' => true, 'id' => (int) db()->lastInsertId()];
    }
    if ($method === 'DELETE' && $path === '/formation-app/photo') {
        if ($deja) return ['error' => 'valide', '_code' => 409];
        db()->prepare('DELETE FROM crm_fmt_photos WHERE id = ? AND prospect = ? AND bloc = ?')->execute([(int) ($b['id'] ?? 0), $p, $n]);
        return ['ok' => true];
    }
    if ($method === 'POST' && $path === '/formation-app/valider') {
        if ($deja) return ['error' => 'valide', '_code' => 409];
        $bloc = null;
        foreach (fmt_blocs() as $bl) if ($bl['n'] === $n) $bloc = $bl;
        $items = [];
        foreach ($bloc['items'] as $it) {
            $r = $b['items'][$it['id']] ?? null;
            $etat = is_array($r) ? (string) ($r['etat'] ?? '') : '';
            if (!in_array($etat, ['acquis', 'revoir'], true)) return ['error' => 'points', '_code' => 422];
            $items[$it['id']] = ['etat' => $etat, 'com' => mb_substr(trim((string) ($r['com'] ?? '')), 0, 500)];
        }
        $c = db()->prepare('SELECT COUNT(*) FROM crm_fmt_photos WHERE prospect = ? AND bloc = ?');
        $c->execute([$p, $n]);
        if ((int) $c->fetchColumn() < 1) return ['error' => 'photo', '_code' => 422];
        foreach (['sigFormateur', 'sigCandidat'] as $k) {
            $s = (string) ($b[$k] ?? '');
            if (!str_starts_with($s, 'data:image/png;base64,') || strlen($s) > 600000) return ['error' => 'signature', '_code' => 422];
        }
        $d = fn ($x) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $x) ? (string) $x : null;
        db()->prepare('INSERT INTO crm_fmt_validations (prospect, bloc, formateur, items, du, au, heures, lieu, commentaire, sig_formateur, sig_candidat, valide_le)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW())')->execute([
            $p, $n, (string) $qui['formateur']['nom'], json_encode($items, JSON_UNESCAPED_UNICODE), $d($b['du'] ?? ''), $d($b['au'] ?? ''),
            mb_substr(trim((string) ($b['heures'] ?? '')), 0, 20), mb_substr(trim((string) ($b['lieu'] ?? '')), 0, 190),
            mb_substr(trim((string) ($b['commentaire'] ?? '')), 0, 2000), (string) $b['sigFormateur'], (string) $b['sigCandidat'],
        ]);
        audit_log('formation_bloc_valide', 'candidate', $p, ['bloc' => $n, 'formateur' => (string) $qui['formateur']['nom']], ['name' => (string) $qui['formateur']['nom']]);
        return ['ok' => true];
    }
    return null;
}

function fmt_peut_voir(array $qui, string $prospect, int $bloc): bool
{
    if ($qui['role'] === 'c') return $qui['prospect'] === $prospect;
    return in_array($bloc, fmt_blocs_du_formateur((string) $qui['formateur']['nom'])[$prospect] ?? [], true);
}
