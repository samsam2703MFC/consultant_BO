<?php
declare(strict_types=1);

require_once __DIR__ . '/tfb_appel.php';   // la famille d'appel à TF Buddy (03/12/2026)

/**
 * Dashboard magasin › Se former et aide › Assistance (03/12/2026, module 11 du transfert de TF Buddy ; Sam : « fais tout »).
 *
 * Repris du panel TF Buddy (dépôt ThaiZu/tfb-panel) : les demandes aux consultants (« Cases » : `views/cases/requests`,
 * `new`, `team`, `CasesService`), l'Espace Demandes (`views/demands/*`, `DemandService` : réseaux sociaux, nouveau
 * produit, développement de l'application) et le calendrier des réunions (`communication/meeting_schedule`,
 * `MeetingService`). Tout passe par l'API de TF Buddy ; rien n'est gardé au cockpit.
 *
 * Tranché (03/12/2026, « fais tout » : les réponses recommandées) :
 *   1. Une entrée « Assistance » au rail, groupe Se former et aide, en quatre onglets : Mes demandes (aux consultants),
 *      Demandes au réseau (l'Espace Demandes), Consultants, Réunions.
 *   2. Les demandes avec le compte TF Buddy du magasin seul (TF Buddy les range par auteur) ; les consultants et les
 *      réunions, en lecture, avec lui s'il est là, sinon avec le compte du cockpit.
 *   3. TF Buddy ne compare pas le magasin du jeton à celui qu'on lui donne (`shop_id` des créations, `/shops/{s}/demands`,
 *      `/panel/shops/{s}/meetings`) : le dashboard refuse un jeton dont le magasin n'est pas celui de l'écran, et relit
 *      une demande avant d'y joindre un fichier, d'y commenter ou d'en ouvrir une pièce.
 *   4. L'adresse de téléchargement d'une pièce (`/attachments/{id}/presigned-url`, que TF Buddy rend sans contrôle) n'est
 *      demandée que pour une pièce de la demande relue, et rendue en https seulement.
 *   5. Listes blanches : ni l'e-mail du demandeur, ni celui des participants d'une réunion ; l'ordre du jour d'une
 *      réunion de groupe ne garde que les points du magasin ; les commentaires internes du réseau ne sortent pas.
 *   6. Les fichiers : un par envoi, JPEG, PNG, GIF, WebP, PDF ou MP4 (le type lu dans les octets), 6 Mo au plus, 10 par
 *      demande ; et depuis le 04/12/2026 (audit de reprise F, gênant 8 : ce que le panel accepte) Word et Excel (.doc,
 *      .docx, .xls, .xlsx), texte (.txt) et ZIP, toujours lus dans les octets : un document Office avec des macros
 *      (vbaProject.bin, _VBA_PROJECT) et un texte qui commence par une balise sont refusés. Une demande au réseau garde la
 *      liste du panel (audit fonctionnel du 04/12/2026, 7, Différent 6 ; DemandService : images, PDF et MP4 seulement).
 *      Le statut d'une demande au réseau reste au siège (TF Buddy le réserve à l'administrateur).
 *   7. Une seule voie vers le bureau (03/12/2026, audit des doublons, Sam : « Une seule voie ») : une demande aux
 *      consultants part par le helpdesk du cockpit (consultant/src/helpdesk.php : hdkPreparer, hdkSuivre) — « urgent »,
 *      « un passage du consultant », jusqu'à quatre photos, la ligne de suivi du consultant, le SMS au bureau. La
 *      « Demande au bureau » de l'Assistant IA ouvre cet onglet. Sans compte du magasin, Mes demandes se lit et s'écrit
 *      avec le compte du cockpit, comme le helpdesk le faisait ; un jeton d'un autre magasin reste refusé. La liste dit
 *      le suivi du consultant : urgente, la date de réponse prévue, la visite qui reprend la demande.
 *
 *   8. La base de connaissance (04/12/2026, audit de reprise F, gênant 5 : « Baza wiedzy » du panel) : un cinquième onglet,
 *      lu dans TF Buddy (`/shops/{s}/knowledge-base/resources`, `/knowledge-base/categories`) avec le compte du magasin
 *      s'il est là, sinon celui du cockpit. TF Buddy rend les ressources affectées au magasin sans regarder leurs dates
 *      (contrat de l'API) : le cockpit ne garde que les publiées, déjà parues et pas encore expirées, affectées au magasin ;
 *      liste blanche (titre, résumé, catégorie, dates, lien) — jamais la liste des magasins affectés (leurs e-mails et
 *      téléphones) ; un lien en https seulement ; une ressource qui renvoie à la médiathèque de formation du cockpit
 *      (`/formation/catalogue`, les vidéos du dashboard) n'est pas répétée : elle est déjà dans Se former.
 *
 * Routes (relayées par shared/public/api/index.php) : GET /dashboard/assistance/{demandes, demande, formulaire, piece,
 * reseau, reseau/fiche, consultants, reunions, savoir}, POST /dashboard/assistance/{demande, piece, reseau, reseau/commentaire}.
 */

const AST_DOMAINES = ['strategy' => 'Stratégie', 'product' => 'Produit', 'operational_activities' => 'Activités opérationnelles',
    'sales' => 'Ventes', 'app_development' => 'Développement de l’application', 'social_media' => 'Réseaux sociaux'];
const AST_STATUTS = ['NEW' => 'Nouvelle', 'IN_PROGRESS' => 'En cours', 'RESOLVED' => 'Résolue', 'CLOSED' => 'Clôturée', 'CANCELLED' => 'Annulée'];
const AST_R_STATUTS = ['NEW' => 'Nouvelle', 'IN_PROGRESS' => 'En cours', 'IN_REVIEW' => 'En révision', 'APPROVED' => 'Approuvée',
    'PUBLISHED' => 'Publiée', 'REJECTED' => 'Refusée'];
const AST_TYPES = ['SOCIAL_MEDIA' => 'Réseaux sociaux', 'NEW_PRODUCT' => 'Nouveau produit', 'SAAS_DEV' => 'Développement de l’application'];
const AST_CONTENUS = ['photo' => 'Photo', 'video' => 'Vidéo', 'carousel' => 'Carrousel', 'story' => 'Story', 'reel' => 'Reel', 'event' => 'Événement / Promotion'];
const AST_PLATEFORMES = ['Instagram', 'Facebook', 'TikTok', 'LinkedIn', 'Google My Business'];
const AST_CATEGORIES = ['food' => 'Alimentaire', 'beverage' => 'Boisson', 'packaging' => 'Emballage', 'other' => 'Autre'];
const AST_ROLES = ['franchisee' => 'Franchisé', 'manager' => 'Manager', 'employee' => 'Employé'];
const AST_BESOINS = ['new_feature' => 'Nouvelle fonctionnalité', 'bug_fix' => 'Correction de bug', 'improvement' => 'Amélioration',
    'integration' => 'Intégration', 'report' => 'Rapport', 'access_rights' => 'Droits d’accès', 'other' => 'Autre'];
const AST_PRIORITES = ['LOW' => 'Faible', 'MEDIUM' => 'Moyenne', 'HIGH' => 'Élevée', 'CRITICAL' => 'Critique'];
const AST_FICHIERS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp', 'application/pdf' => 'pdf', 'video/mp4' => 'mp4',
    'application/msword' => 'doc', 'application/vnd.ms-excel' => 'xls',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
    'application/zip' => 'zip', 'text/plain' => 'txt'];
const AST_FICHIERS_DIT = 'JPEG, PNG, GIF, WebP, PDF, MP4, Word, Excel, texte ou ZIP';
// Une demande au réseau : la liste du panel (DemandService::ALLOWED_MIME_TYPES), sans Office, texte ni ZIP.
const AST_FICHIERS_RESEAU = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf', 'video/mp4'];
const AST_FICHIERS_RESEAU_DIT = 'JPEG, PNG, GIF, WebP, PDF ou MP4';
const AST_FICHIER_MAX = 6 * 1024 * 1024;
const AST_FICHIERS_PAR_DEMANDE = 10;

/* ── Les formes ─────────────────────────────────────────────────────────────────────────────── */

/** Une date et heure de TF Buddy (Y-m-d H:i:s) réduite à Y-m-d H:i ; null sinon. */
function astQuand($v): ?string
{
    return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2})?/', $v, $m) ? $m[0] : null;
}
/** Un texte long, borné. */
function astLong($v, int $max = 20000): string { return is_string($v) ? mb_substr(trim($v), 0, $max) : ''; }
/** Une adresse en https seulement ; '' sinon. */
function astHttps($v): string
{
    $v = is_string($v) ? trim($v) : '';
    return $v !== '' && preg_match('#^https://[^\s<>"\']+$#i', $v) === 1 && filter_var($v, FILTER_VALIDATE_URL) !== false ? $v : '';
}
/** Une pièce jointe, par liste blanche (jamais la clé de stockage). */
function astPieceDe($p): ?array
{
    if (!is_array($p) || (int) ($p['id'] ?? 0) <= 0) { return null; }
    return ['id' => (int) $p['id'], 'nom' => mb_substr(pclTexte($p['original_name'] ?? '') ?: 'fichier', 0, 200), 'type' => pclTexte($p['mime_type'] ?? ''),
        'taille' => is_numeric($p['size_bytes'] ?? null) ? (int) $p['size_bytes'] : null, 'cree' => astQuand($p['created_at'] ?? null)];
}
/** Une demande aux consultants (« case »), par liste blanche : ni l'e-mail du demandeur, ni les identifiants internes. */
function astDemandeDe(array $c): array
{
    $st = is_string($c['status'] ?? null) && isset(AST_STATUTS[$c['status']]) ? $c['status'] : 'NEW';
    $d = pclTexte($c['area_key'] ?? '');
    $o = ['id' => (int) ($c['id'] ?? 0), 'ref' => pclTexte($c['ref'] ?? ''), 'domaine' => $d, 'domaineNom' => AST_DOMAINES[$d] ?? pclTexte($c['area_label'] ?? $d),
        'statut' => $st, 'statutNom' => AST_STATUTS[$st], 'titre' => mb_substr(pclTexte($c['title'] ?? ''), 0, 255), 'description' => astLong($c['description'] ?? ''),
        'demandeur' => pclTexte($c['requester_name'] ?? ''), 'consultant' => pclTexte($c['consultant_name'] ?? ''),
        'reponse' => astLong($c['admin_reply'] ?? ''), 'reponseLe' => astQuand($c['admin_reply_at'] ?? null),
        'reunion' => is_numeric($c['id_meeting'] ?? null) ? (int) $c['id_meeting'] : null, 'reunionTitre' => pclTexte($c['meeting_title'] ?? ''),
        'reunionLe' => cpgDate($c['meeting_date'] ?? null), 'cree' => astQuand($c['created_at'] ?? null), 'maj' => astQuand($c['updated_at'] ?? null)];
    if (array_key_exists('context', $c)) { $o['contexte'] = astLong($c['context'] ?? ''); }
    if (is_array($c['attachments'] ?? null)) { $o['pieces'] = array_values(array_filter(array_map('astPieceDe', $c['attachments']))); }
    return $o;
}
/** Le méta d'une demande au réseau (objet décodé, ou la chaîne brute des listes) ; [] sinon. */
function astMeta($c): array
{
    $m = $c['meta'] ?? null;
    if ($m === null && is_string($c['meta_json'] ?? null)) { $m = json_decode($c['meta_json'], true); }
    return is_array($m) && ($m === [] || !array_is_list($m)) ? $m : [];
}
/** Le détail d'une demande au réseau, selon son type, en clair. */
function astDetailsDe(string $type, array $m): array
{
    $t = static fn ($v) => pclTexte($v);
    $liste = static fn ($v, array $noms) => array_values(array_map(static fn ($x) => $noms[$x] ?? (string) $x, array_filter(is_array($v) ? $v : [], 'is_scalar')));
    return match ($type) {
        'SOCIAL_MEDIA' => array_filter(['Type de contenu' => AST_CONTENUS[$t($m['content_type'] ?? '')] ?? $t($m['content_type'] ?? ''),
            'Plateformes' => implode(', ', $liste($m['platforms'] ?? [], [])), 'Échéance' => cpgDate($m['deadline_date'] ?? null) ?? '',
            'Notes visuelles' => astLong($m['visual_notes'] ?? '', 4000)], static fn ($v) => $v !== ''),
        'NEW_PRODUCT' => array_filter(['Catégorie' => AST_CATEGORIES[$t($m['category'] ?? '')] ?? $t($m['category'] ?? ''), 'Volume attendu' => $t($m['expected_volume'] ?? ''),
            'Prix estimé TTC' => is_numeric($m['estimated_price_gross'] ?? null) ? number_format((float) $m['estimated_price_gross'], 2, ',', ' ') . ' €' : '',
            'Contexte / motivation' => astLong($m['context_motivation'] ?? '', 4000)], static fn ($v) => $v !== ''),
        'SAAS_DEV' => array_filter(['Rôle' => AST_ROLES[$t($m['role'] ?? '')] ?? $t($m['role'] ?? ''), 'Type(s) de demande' => implode(', ', $liste($m['request_types'] ?? [], AST_BESOINS)),
            'Priorité' => AST_PRIORITES[$t($m['priority'] ?? '')] ?? '', 'Bénéfice attendu' => astLong($m['expected_benefit'] ?? '', 4000),
            'Notes' => astLong($m['notes'] ?? '', 4000)], static fn ($v) => $v !== ''),
        default => [],
    };
}
/** Une demande au réseau, par liste blanche ; `auteur` : l'id de l'auteur, pour dire « Vous » aux commentaires. */
function astReseauDe(array $c): array
{
    $type = is_string($c['type'] ?? null) && isset(AST_TYPES[$c['type']]) ? $c['type'] : '';
    $st = is_string($c['status'] ?? null) && isset(AST_R_STATUTS[$c['status']]) ? $c['status'] : 'NEW';
    $m = astMeta($c);
    $o = ['id' => (int) ($c['id'] ?? 0), 'ref' => pclTexte($c['ref'] ?? ''), 'type' => $type, 'typeNom' => AST_TYPES[$type] ?? pclTexte($c['type'] ?? ''),
        'statut' => $st, 'statutNom' => AST_R_STATUTS[$st], 'titre' => mb_substr(pclTexte($c['title'] ?? ''), 0, 255), 'description' => astLong($c['description'] ?? ''),
        'demandeur' => pclTexte($c['requester_name'] ?? ''), 'shop' => is_numeric($c['shop_id'] ?? null) ? (int) $c['shop_id'] : null,
        'echeance' => cpgDate($m['deadline_date'] ?? null), 'priorite' => AST_PRIORITES[pclTexte($m['priority'] ?? '')] ?? '',
        'plateformes' => array_values(array_filter(is_array($m['platforms'] ?? null) ? $m['platforms'] : [], 'is_string')),
        'details' => astDetailsDe($type, $m), 'cree' => astQuand($c['created_at'] ?? null), 'maj' => astQuand($c['updated_at'] ?? null)];
    if (is_array($c['comments'] ?? null)) {
        $auteur = (int) ($c['created_by_user_id'] ?? 0);
        // Les commentaires internes du réseau ne sortent pas, même si TF Buddy les rendait.
        $o['commentaires'] = array_values(array_map(static fn ($k) => ['texte' => astLong(html_entity_decode((string) ($k['body'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 8000),
            'auteur' => (int) ($k['author_user_id'] ?? 0) === $auteur && $auteur > 0 ? 'Vous' : 'Le réseau', 'le' => astQuand($k['created_at'] ?? null)],
            array_filter($c['comments'], static fn ($k) => is_array($k) && empty($k['is_internal']) && pclTexte($k['body'] ?? '') !== '')));
    }
    if (is_array($c['history'] ?? null)) {
        $o['historique'] = array_values(array_map(static fn ($h) => ['de' => AST_R_STATUTS[pclTexte($h['status_from'] ?? '')] ?? '',
            'vers' => AST_R_STATUTS[pclTexte($h['status_to'] ?? '')] ?? pclTexte($h['status_to'] ?? ''), 'note' => astLong($h['note'] ?? '', 2000), 'le' => astQuand($h['created_at'] ?? null)],
            array_filter($c['history'], 'is_array')));
    }
    if (is_array($c['attachments'] ?? null)) { $o['pieces'] = array_values(array_filter(array_map('astPieceDe', $c['attachments']))); }
    return $o;
}
/** Un consultant et ses domaines, par liste blanche (le contact professionnel, comme au panel). */
function astConsultantDe(array $c, array $domaines): array
{
    $nom = trim(pclTexte($c['first_name'] ?? '') . ' ' . pclTexte($c['last_name'] ?? '')) ?: pclTexte($c['name'] ?? '');
    $D = [];
    foreach ($domaines as $a) {
        if (!is_array($a)) { continue; }
        $k = pclTexte($a['area_key'] ?? $a['key'] ?? '');
        if ($k === '') { continue; }
        $D[] = ['cle' => $k, 'nom' => AST_DOMAINES[$k] ?? pclTexte($a['label'] ?? $k), 'description' => astLong($a['description'] ?? '', 4000),
            'missions' => array_values(array_map(static fn ($x) => mb_substr(trim($x), 0, 400), array_filter(is_array($a['duties'] ?? null) ? $a['duties'] : [], static fn ($x) => is_string($x) && trim($x) !== '')))];
    }
    $mail = pclTexte($c['email'] ?? '');
    return ['id' => (int) ($c['membership_id'] ?? $c['id'] ?? 0), 'nom' => $nom, 'poste' => pclTexte($c['position_name'] ?? ''), 'niveau' => pclTexte($c['level_name'] ?? ''),
        'email' => filter_var($mail, FILTER_VALIDATE_EMAIL) ? $mail : '', 'telephone' => preg_match('/^\+?[0-9 .()\/-]{6,24}$/', pclTexte($c['phone'] ?? '')) ? pclTexte($c['phone']) : '',
        'domaines' => $D];
}
/** Les réunions individuelles du magasin et celles de groupe, rien d'autre (TF Buddy ne compare pas le magasin au jeton). */
function astReunionsDuMagasin(array $L, int $shop): array
{
    return array_values(array_map(static fn ($x) => astReunionDe($x, $shop), array_filter($L, static fn ($x) => ($x['type'] ?? '') === 'group'
        || (is_numeric($x['id_shop'] ?? null) && (int) $x['id_shop'] === $shop))));
}
/** Une réunion, par liste blanche : les participants sans e-mail, l'ordre du jour réduit aux points du magasin. */
function astReunionDe(array $r, int $shop): array
{
    $type = ($r['type'] ?? '') === 'group' ? 'group' : 'individual';
    $lieu = trim(implode(' ', array_filter([pclTexte($r['location_street'] ?? ''), pclTexte($r['location_number'] ?? '')])) . ', '
        . implode(' ', array_filter([pclTexte($r['location_zip'] ?? ''), pclTexte($r['location_city'] ?? '')])), ', ');
    $heure = is_string($r['meeting_time'] ?? null) && preg_match('/^\d{2}:\d{2}/', $r['meeting_time'], $m) ? $m[0] : null;
    return ['id' => (int) ($r['id'] ?? 0), 'titre' => pclTexte($r['title'] ?? '') ?: 'Réunion', 'date' => cpgDate($r['meeting_date'] ?? null), 'heure' => $heure,
        'type' => $type, 'typeNom' => $type === 'group' ? 'De groupe' : 'Individuelle', 'annulee' => ($r['status'] ?? '') === 'cancelled',
        'duree' => is_numeric($r['duration_minutes'] ?? null) && (int) $r['duration_minutes'] > 0 ? (int) $r['duration_minutes'] : null,
        'agenda' => astLong($r['agenda'] ?? '', 8000), 'lien' => astHttps($r['external_link'] ?? ''), 'lieu' => $lieu, 'lieuNote' => astLong($r['location_comment'] ?? '', 1000),
        'participants' => array_values(array_filter(array_map(static fn ($p) => is_array($p) ? ['nom' => pclTexte($p['display_name'] ?? ''),
            'role' => ($p['participant_type'] ?? '') === 'CONSULTANT' ? 'Consultant' : 'Magasin'] : null, is_array($r['participants'] ?? null) ? $r['participants'] : []),
            static fn ($p) => $p !== null && $p['nom'] !== '')),
        'points' => array_values(array_map(static fn ($a) => ['ref' => pclTexte($a['ref'] ?? ''), 'titre' => pclTexte($a['title'] ?? ''),
            'domaineNom' => AST_DOMAINES[pclTexte($a['area_key'] ?? '')] ?? '', 'statutNom' => AST_STATUTS[pclTexte($a['status'] ?? '')] ?? ''],
            array_filter(is_array($r['agenda_items'] ?? null) ? $r['agenda_items'] : [], static fn ($a) => is_array($a) && isset($a['shop_id']) && (int) $a['shop_id'] === $shop)))];
}

/** Le contenu d'un fichier envoyé (data-URL) : [octets, type, nom] ou [null, erreur]. Le type est lu dans les octets. */
function astFichier($data, $nom, string $quoi = 'demande'): array
{
    if (!is_string($data) || !preg_match('#^data:[\w/+.-]*;base64,([A-Za-z0-9+/=\s]+)$#', $data, $m)) { return [null, 'fichier illisible']; }
    if (strlen($m[1]) > (int) ceil(AST_FICHIER_MAX * 4 / 3) + 8) { return [null, 'fichier trop lourd — 6 Mo au maximum']; }
    $bin = base64_decode($m[1], true);
    if ($bin === false || $bin === '') { return [null, 'fichier illisible']; }
    if (strlen($bin) > AST_FICHIER_MAX) { return [null, 'fichier trop lourd — 6 Mo au maximum']; }
    $type = astTypeDe($bin, is_scalar($nom) ? (string) $nom : '');
    if ($type === null) { return [null, 'format refusé : ' . ($quoi === 'reseau' ? AST_FICHIERS_RESEAU_DIT : AST_FICHIERS_DIT)]; }
    if ($quoi === 'reseau' && !in_array($type, AST_FICHIERS_RESEAU, true)) { return [null, 'format refusé pour une demande au réseau : ' . AST_FICHIERS_RESEAU_DIT]; }
    $n = preg_replace('/[^\p{L}\p{N} ._()-]+/u', '_', pclTexte($nom)) ?? '';
    $n = mb_substr(trim($n, ' ._'), 0, 120);
    $ext = AST_FICHIERS[$type];
    if ($n === '') { $n = 'piece'; }
    if (!str_ends_with(mb_strtolower($n), '.' . $ext) && !($ext === 'jpg' && str_ends_with(mb_strtolower($n), '.jpeg'))) { $n .= '.' . $ext; }
    return [$bin, $type, $n];
}
/**
 * Le type d'un fichier d'après ses octets (les formats admis) ; null sinon. Le nom ne fait que départager un document
 * Office ancien (.doc ou .xls : le même conteneur OLE) ; il ne suffit jamais à faire accepter un fichier.
 */
function astTypeDe(string $b, string $nom = ''): ?string
{
    $ext = strtolower(pathinfo($nom, PATHINFO_EXTENSION));
    $u16 = static fn (string $t): string => implode("\0", str_split($t)) . "\0";   // un nom de flux OLE (UTF-16LE)
    if (str_starts_with($b, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
        // Word ou Excel 97-2003 : le flux WordDocument ou Workbook ; avec des macros (_VBA_PROJECT, Macros), refusé.
        if (str_contains($b, $u16('_VBA_PROJECT')) || str_contains($b, $u16('Macros'))) { return null; }
        $word = str_contains($b, $u16('WordDocument')); $excel = str_contains($b, $u16('Workbook')) || str_contains($b, $u16('Book'));
        if ($word && (!$excel || $ext === 'doc')) { return 'application/msword'; }
        if ($excel && (!$word || $ext === 'xls')) { return 'application/vnd.ms-excel'; }
        return null;
    }
    if (str_starts_with($b, "PK\x03\x04") || str_starts_with($b, "PK\x05\x06")) {
        // Un document Office récent est un ZIP : docx (word/document.xml), xlsx (xl/workbook.xml) ; avec des macros, refusé.
        if (str_contains($b, 'vbaProject.bin')) { return null; }
        if (str_contains($b, 'word/document.xml')) { return 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'; }
        if (str_contains($b, 'xl/workbook.xml')) { return 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'; }
        return 'application/zip';
    }
    $t = match (true) {
        str_starts_with($b, "\xFF\xD8\xFF") => 'image/jpeg',
        str_starts_with($b, "\x89PNG\r\n\x1A\n") => 'image/png',
        str_starts_with($b, 'GIF87a') || str_starts_with($b, 'GIF89a') => 'image/gif',
        str_starts_with($b, 'RIFF') && substr($b, 8, 4) === 'WEBP' => 'image/webp',
        str_starts_with($b, '%PDF-') => 'application/pdf',
        substr($b, 4, 4) === 'ftyp' => 'video/mp4',
        default => null,
    };
    if ($t !== null) { return $t; }
    // Du texte : de l'UTF-8 valable, sans octet de contrôle (tabulation et retours permis), et pas une page balisée
    // (HTML, SVG, XML) qu'un navigateur pourrait interpréter ; seulement sous un nom en .txt.
    $sans = str_starts_with($b, "\xEF\xBB\xBF") ? substr($b, 3) : $b;
    if ($ext === 'txt' && mb_check_encoding($sans, 'UTF-8') && !preg_match('/[\x00-\x08\x0B\x0E-\x1F\x7F]/', $sans) && !preg_match('/^\s*</', $sans)) { return 'text/plain'; }
    return null;
}

/** Le corps d'une nouvelle demande aux consultants, contrôlé comme au panel ; ['erreur' => …] sinon. */
function astCorpsDemande(array $b, int $shop): array
{
    $d = pclTexte($b['domaine'] ?? '');
    if (!isset(AST_DOMAINES[$d])) { return ['erreur' => 'Choisissez un sujet.']; }
    $t = pclTexte($b['titre'] ?? '');
    if ($t === '') { return ['erreur' => 'Saisissez un titre.']; }
    if (mb_strlen($t) > 255) { return ['erreur' => 'Le titre fait 255 caractères au plus.']; }
    $desc = is_string($b['description'] ?? null) ? trim($b['description']) : '';
    if ($desc === '') { return ['erreur' => 'Saisissez une description.']; }
    if (mb_strlen($desc) > 20000) { return ['erreur' => 'La description fait 20 000 caractères au plus.']; }
    $ctx = is_string($b['contexte'] ?? null) ? trim($b['contexte']) : '';
    if (mb_strlen($ctx) > 10000) { return ['erreur' => 'Le contexte fait 10 000 caractères au plus.']; }
    $r = $b['reunion'] ?? null;
    // Un numéro de réunion entier, rien d'autre : 1.9 n'est pas la réunion 1 (05/12/2026, audit complet, part 9, B7).
    $r = is_string($r) && ctype_digit($r) ? (int) $r : $r;
    if ($r !== null && $r !== '' && $r !== 0 && (!is_int($r) || $r <= 0)) { return ['erreur' => 'Réunion inconnue.']; }
    return ['area_key' => $d, 'title' => $t, 'description' => $desc, 'context' => $ctx !== '' ? $ctx : null,
        'id_meeting' => is_int($r) && $r > 0 ? $r : null, 'shop_id' => $shop];
}
/** Le corps d'une nouvelle demande au réseau, selon son type, contrôlé comme au panel ; ['erreur' => …] sinon. */
function astCorpsReseau(array $b, int $shop): array
{
    $type = pclTexte($b['type'] ?? '');
    if (!isset(AST_TYPES[$type])) { return ['erreur' => 'Type de demande inconnu.']; }
    $txt = static fn (string $k, int $max) => is_string($b[$k] ?? null) ? mb_substr(trim($b[$k]), 0, $max) : '';
    $liste = static fn (string $k, array $admis) => array_values(array_unique(array_filter(is_array($b[$k] ?? null) ? $b[$k] : [], static fn ($x) => is_string($x) && in_array($x, $admis, true))));
    $titre = $txt('titre', 255);
    $desc = $txt('description', 20000);
    switch ($type) {
        case 'SOCIAL_MEDIA':
            if ($titre === '') { return ['erreur' => 'Saisissez le sujet.']; }
            $ct = pclTexte($b['contenu'] ?? '');
            if (!isset(AST_CONTENUS[$ct])) { return ['erreur' => 'Choisissez le type de contenu.']; }
            $e = pclTexte($b['echeance'] ?? '');
            if ($e !== '' && cpgDate($e) === null) { return ['erreur' => 'Échéance invalide.']; }
            $meta = ['content_type' => $ct, 'platforms' => $liste('plateformes', AST_PLATEFORMES), 'visual_notes' => $txt('notesVisuelles', 4000), 'deadline_date' => $e !== '' ? $e : null];
            break;
        case 'NEW_PRODUCT':
            if ($titre === '') { return ['erreur' => 'Saisissez le nom du produit.']; }
            if ($desc === '') { return ['erreur' => 'Décrivez le produit.']; }
            $cat = pclTexte($b['categorie'] ?? '');
            if ($cat !== '' && !isset(AST_CATEGORIES[$cat])) { return ['erreur' => 'Catégorie inconnue.']; }
            $p = $b['prix'] ?? null;
            if ($p !== null && $p !== '' && (!is_numeric($p) || (float) $p < 0 || (float) $p > 100000)) { return ['erreur' => 'Prix estimé invalide.']; }
            $meta = ['category' => $cat, 'expected_volume' => $txt('volume', 200), 'estimated_price_gross' => is_numeric($p) ? round((float) $p, 2) : null,
                'context_motivation' => $txt('motivation', 4000)];
            break;
        default:
            if ($titre === '') { return ['erreur' => 'Saisissez un titre.']; }
            if ($desc === '') { return ['erreur' => 'Saisissez une description.']; }
            $role = pclTexte($b['role'] ?? '');
            if ($role !== '' && !isset(AST_ROLES[$role])) { return ['erreur' => 'Rôle inconnu.']; }
            $pr = pclTexte($b['priorite'] ?? 'MEDIUM') ?: 'MEDIUM';
            if (!isset(AST_PRIORITES[$pr])) { return ['erreur' => 'Priorité inconnue.']; }
            $meta = ['role' => $role, 'request_types' => $liste('besoins', array_keys(AST_BESOINS)), 'expected_benefit' => $txt('benefice', 4000),
                'priority' => $pr, 'notes' => $txt('notes', 4000)];
    }
    return ['type' => $type, 'title' => $titre, 'description' => $desc !== '' ? $desc : null, 'meta' => $meta, 'shop_id' => $shop];
}

/* ── Les appels ─────────────────────────────────────────────────────────────────────────────── */

function astErreur(int $code, string $t): array { return tfaErreur($code, $t); }
/** Une lecture avec le compte du magasin s'il est là (et le bon), sinon avec celui du cockpit : [réponse, compte]. */
function astLireOuCockpit(int $shop, string $p): array
{
    // Un jeton qui ne dit pas son magasin ne lit rien non plus (05/12/2026, audit complet, part 9, B9).
    if (tfaAvecMagasin() && btqShopDuJeton() === $shop) { return [tfbmAppel('GET', $p) ?? ['code' => 0, 'corps' => null], 'magasin']; }
    $s = PanelApi::sondeGet($p, 25);
    return [['code' => (int) ($s['code'] ?? 0), 'corps' => $s['corps'] ?? null], 'cockpit'];
}
/** Une demande aux consultants relue avec ses pièces, si elle est du magasin : [demande brute, null] ou [null, échec]. */
function astRelireDemande(int $shop, int $id): array
{
    if ($id <= 0) { return [null, astErreur(422, 'Demande inconnue.')]; }
    $r = btqMagasin('GET', '/cases/' . $id . '?include=attachments');
    if (!btqOk($r)) {
        $c = (int) ($r['code'] ?? 0);
        if ($c === 403 || $c === 404) { return [null, astErreur(404, 'Cette demande n’existe pas ou n’est pas du magasin.')]; }
        return [null, btqEchec($r ?? ['code' => 0], 'la demande', 'les demandes')];
    }
    $c = cpgDonnees($r['corps']) ?? [];
    if ((int) ($c['id'] ?? 0) !== $id || (isset($c['shop_id']) && $c['shop_id'] !== null && (int) $c['shop_id'] !== $shop)) {
        return [null, astErreur(404, 'Cette demande n’existe pas ou n’est pas du magasin.')];
    }
    return [$c, null];
}
/** Une demande au réseau relue avec ses pièces, si elle est du magasin : [demande brute, null] ou [null, échec]. */
function astRelireReseau(int $shop, int $id): array
{
    if ($id <= 0) { return [null, astErreur(422, 'Demande inconnue.')]; }
    $r = btqMagasin('GET', '/demands/' . $id . '?include=attachments');
    if (!btqOk($r)) {
        $c = (int) ($r['code'] ?? 0);
        if ($c === 403 || $c === 404) { return [null, astErreur(404, 'Cette demande n’existe pas ou n’est pas du magasin.')]; }
        return [null, btqEchec($r ?? ['code' => 0], 'la demande', 'les demandes au réseau')];
    }
    $c = cpgDonnees($r['corps']) ?? [];
    if ((int) ($c['id'] ?? 0) !== $id || !isset($c['shop_id']) || (int) $c['shop_id'] !== $shop) {
        return [null, astErreur(404, 'Cette demande n’existe pas ou n’est pas du magasin.')];
    }
    return [$c, null];
}
/** Le corps d'une réponse de liste : la liste, quelle que soit l'enveloppe. */
function astListe($c): array
{
    $d = cpgDonnees($c) ?? [];
    return array_values(array_filter(array_is_list($d) ? $d : (is_array($d['data'] ?? null) ? $d['data'] : []), 'is_array'));
}
/** Des compteurs {clé: n} réduits aux clés connues. */
function astCompteurs($c, array $cles): array
{
    $o = array_fill_keys($cles, 0);
    foreach (is_array($c) ? $c : [] as $k => $n) { if (isset($o[$k]) && is_numeric($n)) { $o[$k] = (int) $n; } }
    return $o;
}
/** L'id créé d'une réponse de TF Buddy (`inserted_id`, `id`, `data.id`). */
function astIdCree($c): int
{
    $c = is_array($c) ? $c : [];
    foreach ([$c['inserted_id'] ?? null, $c['id'] ?? null, $c['data']['id'] ?? null, $c['data']['inserted_id'] ?? null, is_numeric($c['data'] ?? null) ? $c['data'] : null] as $v) {
        if (is_numeric($v) && (int) $v > 0) { return (int) $v; }
    }
    return 0;
}
/** Les noms des sujets, pour l'écran. */
function astCles(array $L): array { return array_map(static fn ($k, $v) => ['cle' => $k, 'nom' => $v], array_keys($L), $L); }
/**
 * Le compte des demandes aux consultants : 'magasin' (le compte TF Buddy du magasin, et le bon), 'cockpit' (pas de compte
 * du magasin : celui du cockpit, comme le helpdesk), ou le refus (un jeton d'un autre magasin, ou pas de helpdesk).
 */
function astCompteDemande(int $shop): array|string
{
    if (tfaAvecMagasin() || !function_exists('hdkEnvoi')) { return btqBonMagasin($shop, 'les demandes aux consultants') ?? 'magasin'; }
    return 'cockpit';
}
/** Le suivi du consultant (con_hdk_demande, con_hdk_mission) ajouté aux demandes : urgente, réponse prévue, visite. */
function astSuivi(array $L): array
{
    if ($L === [] || !function_exists('hdkUrgentes')) { return $L; }
    $ids = array_column($L, 'id');
    try { $U = hdkUrgentes($ids); $E = hdkEcheances($ids); $M = hdkMissions($ids); }
    catch (Throwable $e) { return $L; }
    foreach ($L as &$d) {
        $d['urgent'] = isset($U[$d['id']]);
        $d['echeance'] = cpgDate($E[$d['id']]['echeance'] ?? null);
        $ms = array_values(array_filter($M[$d['id']] ?? [], static fn ($x) => ($x['cloture'] ?? null) === null));
        $d['visite'] = $ms !== [] ? ['le' => cpgDate($ms[0]['visiteLe'] ?? null), 'consultant' => pclTexte($ms[0]['consultant'] ?? '')] : null;
    }
    unset($d);
    return $L;
}

/* ── Les lectures ─────────────────────────────────────────────────────────────────────────────── */

/** GET /dashboard/assistance/demandes?statut=&domaine=&q= : les demandes du magasin aux consultants. */
function ep_assistance_demandes(int $shop): array
{
    $compte = astCompteDemande($shop);
    if (is_array($compte)) { return $compte; }
    $q = [];
    $st = pclTexte($_GET['statut'] ?? '');
    if ($st !== '') { if (!isset(AST_STATUTS[$st])) { return astErreur(422, 'Statut inconnu.'); } $q['status'] = $st; }
    $d = pclTexte($_GET['domaine'] ?? '');
    if ($d !== '') { if (!isset(AST_DOMAINES[$d])) { return astErreur(422, 'Sujet inconnu.'); } $q['area_key'] = $d; }
    $txt = mb_substr(pclTexte($_GET['q'] ?? ''), 0, 120);
    if ($txt !== '') { $q['q'] = $txt; }
    $base = ['ok' => true, 'magasin' => $compte === 'magasin', 'compte' => $compte, 'statuts' => astCles(AST_STATUTS), 'domaines' => astCles(AST_DOMAINES)];
    if ($compte === 'cockpit') {
        // Le compte du cockpit lit toutes les demandes du magasin (GET /shops/{s}/cases) : le magasin de chacune vérifié,
        // les filtres appliqués ici.
        $s = PanelApi::sondeGet('/shops/' . $shop . '/cases', 25);
        if ((int) ($s['code'] ?? 0) < 200 || (int) ($s['code'] ?? 0) >= 300) { return astErreur(502, 'TF Buddy ne rend pas les demandes du magasin (' . ((int) ($s['code'] ?? 0) === 0 ? 'pas de réponse' : 'HTTP ' . (int) $s['code']) . ').'); }
        $L = array_map('astDemandeDe', array_values(array_filter(astListe($s['corps'] ?? null), static fn ($c) => !isset($c['shop_id']) || $c['shop_id'] === null || (int) $c['shop_id'] === $shop)));
        $par = astCompteurs(array_count_values(array_column($L, 'statut')), array_keys(AST_STATUTS));
        $total = count($L);
        $L = array_values(array_filter($L, static fn ($x) => ($st === '' || $x['statut'] === $st) && ($d === '' || $x['domaine'] === $d)
            && ($txt === '' || str_contains(mb_strtolower($x['titre'] . ' ' . $x['ref'] . ' ' . $x['description']), mb_strtolower($txt)))));
        usort($L, static fn ($a, $b) => strcmp((string) $b['cree'], (string) $a['cree']));
        return $base + ['demandes' => astSuivi($L), 'total' => $total, 'parStatut' => $par];
    }
    $r = btqMagasin('GET', '/cases' . ($q !== [] ? '?' . http_build_query($q) : ''));
    if (!btqOk($r)) { return btqEchec($r ?? ['code' => 0], 'les demandes', 'les demandes aux consultants'); }
    $L = array_map('astDemandeDe', astListe($r['corps']));
    $s = btqMagasin('GET', '/cases/stats');
    $S = btqOk($s) ? (cpgDonnees($s['corps']) ?? []) : [];
    return $base + ['demandes' => astSuivi($L), 'total' => (int) ($S['total'] ?? count($L)), 'parStatut' => astCompteurs($S['by_status'] ?? null, array_keys(AST_STATUTS))];
}

/** GET /dashboard/assistance/demande?id= : une demande, avec ses pièces. */
function ep_assistance_demande(int $shop): array
{
    if (($x = btqBonMagasin($shop, 'les demandes aux consultants')) !== null) { return $x; }
    [$c, $e] = astRelireDemande($shop, (int) ($_GET['id'] ?? 0));
    return $c === null ? $e : ['ok' => true, 'demande' => astSuivi([astDemandeDe($c)])[0]];
}

/** GET /dashboard/assistance/formulaire : les sujets (avec leurs consultants) et les réunions à venir. */
function ep_assistance_formulaire(int $shop): array
{
    $compte = astCompteDemande($shop);
    if (is_array($compte)) { return $compte; }
    $C = astEquipe($shop)[0] ?? [];
    $par = [];
    foreach ($C as $c) { foreach ($c['domaines'] as $d) { $par[$d['cle']][] = ['nom' => $c['nom'], 'poste' => $c['poste']]; } }
    [$r] = astLireOuCockpit($shop, '/panel/shops/' . $shop . '/meetings/upcoming');
    $R = btqOk($r) ? array_values(array_filter(astReunionsDuMagasin(astListe($r['corps']), $shop), static fn ($m) => !$m['annulee'] && $m['date'] !== null)) : [];
    return ['ok' => true, 'compte' => $compte, 'domaines' => array_map(static fn ($k, $v) => ['cle' => $k, 'nom' => $v, 'consultants' => $par[$k] ?? []], array_keys(AST_DOMAINES), AST_DOMAINES),
        'reunions' => array_map(static fn ($m) => ['id' => $m['id'], 'titre' => $m['titre'], 'date' => $m['date'], 'heure' => $m['heure'], 'typeNom' => $m['typeNom']], $R)];
}

/** GET /dashboard/assistance/piece?quoi=demande|reseau&id=&piece= : l'adresse (https, 20 minutes) d'une pièce de la demande relue. */
function ep_assistance_piece(int $shop): array
{
    if (($x = btqBonMagasin($shop, 'les pièces jointes')) !== null) { return $x; }
    $quoi = ($_GET['quoi'] ?? '') === 'reseau' ? 'reseau' : 'demande';
    $pid = (int) ($_GET['piece'] ?? 0);
    [$c, $e] = $quoi === 'reseau' ? astRelireReseau($shop, (int) ($_GET['id'] ?? 0)) : astRelireDemande($shop, (int) ($_GET['id'] ?? 0));
    if ($c === null) { return $e; }
    $ids = array_map(static fn ($p) => (int) ($p['id'] ?? 0), array_filter(is_array($c['attachments'] ?? null) ? $c['attachments'] : [], 'is_array'));
    if ($pid <= 0 || !in_array($pid, $ids, true)) { return astErreur(404, 'Cette pièce n’est pas de la demande.'); }
    $r = btqMagasin('GET', '/attachments/' . $pid . '/presigned-url');
    $u = btqOk($r) ? astHttps((cpgDonnees($r['corps']) ?? [])['url'] ?? '') : '';
    if ($u === '') { return astErreur(502, 'TF Buddy ne rend pas d’adresse sûre pour cette pièce ; réessayez.'); }
    return ['ok' => true, 'url' => $u];
}

/** GET /dashboard/assistance/reseau?statut=&type=&q= : les demandes du magasin au réseau. */
function ep_assistance_reseau(int $shop): array
{
    if (($x = btqBonMagasin($shop, 'les demandes au réseau')) !== null) { return $x; }
    $q = [];
    $st = pclTexte($_GET['statut'] ?? '');
    if ($st !== '') { if (!isset(AST_R_STATUTS[$st])) { return astErreur(422, 'Statut inconnu.'); } $q['status'] = $st; }
    $t = pclTexte($_GET['type'] ?? '');
    if ($t !== '') { if (!isset(AST_TYPES[$t])) { return astErreur(422, 'Type inconnu.'); } $q['type'] = $t; }
    $txt = mb_substr(pclTexte($_GET['q'] ?? ''), 0, 120);
    if ($txt !== '') { $q['q'] = $txt; }
    $r = btqMagasin('GET', '/shops/' . $shop . '/demands' . ($q !== [] ? '?' . http_build_query($q) : ''));
    if (!btqOk($r)) { return btqEchec($r ?? ['code' => 0], 'les demandes', 'les demandes au réseau'); }
    // TF Buddy ne compare pas le magasin du chemin au jeton : on ne garde que les demandes du magasin.
    $L = array_values(array_filter(array_map('astReseauDe', astListe($r['corps'])), static fn ($d) => $d['shop'] === $shop));
    foreach ($L as &$d) { unset($d['details']); }
    unset($d);
    $s = btqMagasin('GET', '/shops/' . $shop . '/demands/stats');
    $S = btqOk($s) ? (cpgDonnees($s['corps']) ?? []) : [];
    return ['ok' => true, 'magasin' => true, 'demandes' => $L, 'parStatut' => astCompteurs($S['by_status'] ?? null, array_keys(AST_R_STATUTS)),
        'statuts' => astCles(AST_R_STATUTS), 'types' => astCles(AST_TYPES), 'contenus' => astCles(AST_CONTENUS), 'plateformes' => AST_PLATEFORMES,
        'categories' => astCles(AST_CATEGORIES), 'roles' => astCles(AST_ROLES), 'besoins' => astCles(AST_BESOINS), 'priorites' => astCles(AST_PRIORITES)];
}

/** GET /dashboard/assistance/reseau/fiche?id= : une demande au réseau, ses commentaires, son historique, ses pièces. */
function ep_assistance_reseau_fiche(int $shop): array
{
    if (($x = btqBonMagasin($shop, 'les demandes au réseau')) !== null) { return $x; }
    [$c, $e] = astRelireReseau($shop, (int) ($_GET['id'] ?? 0));
    return $c === null ? $e : ['ok' => true, 'demande' => astReseauDe($c)];
}

/** L'équipe des consultants et leurs domaines : [liste, compte] ou [null, échec]. */
function astEquipe(int $shop): array
{
    [$r, $compte] = astLireOuCockpit($shop, '/panel/consultants');
    if (!btqOk($r)) {
        $c = (int) $r['code'];
        return [null, astErreur($c >= 400 && $c < 500 ? 422 : 502, 'TF Buddy ne rend pas l’équipe des consultants (' . ($c === 0 ? 'pas de réponse' : 'HTTP ' . $c) . ').')];
    }
    $C = [];
    foreach (astListe($r['corps']) as $x) {
        $mid = (int) ($x['membership_id'] ?? 0);
        $dom = [];
        if ($mid > 0) {
            [$a] = astLireOuCockpit($shop, '/consultant-memberships/' . $mid . '/area-descriptions');
            $dom = btqOk($a) ? astListe($a['corps']) : [];
        }
        $C[] = astConsultantDe($x, $dom);
    }
    usort($C, static fn ($a, $b) => strcmp(mb_strtolower($a['nom']), mb_strtolower($b['nom'])));
    return [$C, $compte];
}

/** GET /dashboard/assistance/consultants : l'équipe des consultants, leurs domaines et leurs missions. */
function ep_assistance_consultants(int $shop): array
{
    [$C, $x] = astEquipe($shop);
    if ($C === null) { return $x; }
    $n = [];
    foreach ($C as $c) { foreach ($c['domaines'] as $d) { $n[$d['cle']] = $d['nom']; } }
    return ['ok' => true, 'compte' => $x, 'consultants' => $C, 'domaines' => astCles($n)];
}

/** GET /dashboard/assistance/reunions : les réunions du magasin (et de groupe), à venir et passées. */
function ep_assistance_reunions(int $shop): array
{
    [$r, $compte] = astLireOuCockpit($shop, '/panel/shops/' . $shop . '/meetings');
    if (!btqOk($r)) {
        $c = (int) $r['code'];
        if ($c === 404) { return ['ok' => true, 'compte' => $compte, 'avenir' => [], 'passees' => []]; }
        return astErreur($c >= 400 && $c < 500 ? 422 : 502, 'TF Buddy ne rend pas les réunions (' . ($c === 0 ? 'pas de réponse' : 'HTTP ' . $c) . ').');
    }
    $maintenant = date('Y-m-d H:i');
    $A = [];
    $P = [];
    foreach (astReunionsDuMagasin(astListe($r['corps']), $shop) as $m) {
        if ($m['date'] === null) { continue; }
        if ($m['date'] . ' ' . ($m['heure'] ?? '23:59') >= $maintenant) { $A[] = $m; } else { $P[] = $m; }
    }
    usort($A, static fn ($a, $b) => strcmp($a['date'] . $a['heure'], $b['date'] . $b['heure']));
    usort($P, static fn ($a, $b) => strcmp($b['date'] . $b['heure'], $a['date'] . $a['heure']));
    return ['ok' => true, 'compte' => $compte, 'avenir' => $A, 'passees' => array_slice($P, 0, 60)];
}

/** Une adresse qui mène à la médiathèque de formation du cockpit (déjà dans Se former) : pas répétée dans la base. */
function astVersMediatheque(string $url): bool
{
    $ch = (string) (parse_url($url, PHP_URL_PATH) ?? '');
    return preg_match('#/formation/catalogue(/|$)|/dashboard/videos/#i', $ch) === 1;
}
/**
 * Une ressource de la base de connaissance, si le magasin peut la voir aujourd'hui : publiée (ou sans statut), parue,
 * pas expirée, affectée au magasin quand TF Buddy dit à qui ; liste blanche. null sinon.
 */
function astRessourceDe(array $r, int $shop, array $cats, string $auj): ?array
{
    $id = (int) ($r['id'] ?? 0);
    $titre = mb_substr(pclTexte($r['title'] ?? ''), 0, 200);
    if ($id <= 0 || $titre === '') { return null; }
    $st = strtolower(pclTexte($r['status'] ?? ''));
    if ($st !== '' && $st !== 'published') { return null; }
    $du = cpgDate($r['publish_at'] ?? null);
    $au = cpgDate($r['expires_at'] ?? null);
    if (($du !== null && $du > $auj) || ($au !== null && $au < $auj)) { return null; }
    if (is_array($r['shops'] ?? null) && $r['shops'] !== []) {
        $ids = array_map(static fn ($x) => is_array($x) ? (int) ($x['id'] ?? 0) : (int) $x, $r['shops']);
        if (!in_array($shop, $ids, true)) { return null; }
    }
    $cid = (int) ($r['id_category'] ?? 0);
    $cat = $cats[$cid] ?? mb_substr(pclTexte($r['category_name'] ?? ''), 0, 120);
    return ['id' => $id, 'titre' => $titre, 'resume' => astLong($r['summary'] ?? '', 2000), 'categorieId' => $cid > 0 ? $cid : null,
        'categorie' => $cat, 'du' => $du, 'au' => $au, 'url' => astHttps($r['url'] ?? '')];
}

/**
 * GET /dashboard/assistance/savoir : la base de connaissance du magasin (04/12/2026, audit de reprise F, gênant 5) —
 * les ressources que le magasin peut voir aujourd'hui et leurs catégories. Ce que le cockpit écarte est compté
 * (`ecartees` : expirées, à venir, pas publiées, d'un autre magasin ; `dansSeFormer` : déjà dans la médiathèque).
 */
function ep_assistance_savoir(int $shop): array
{
    [$r, $compte] = astLireOuCockpit($shop, '/shops/' . $shop . '/knowledge-base/resources');
    if (!btqOk($r)) {
        $c = (int) $r['code'];
        if ($c === 404) { return ['ok' => true, 'compte' => $compte, 'ressources' => [], 'categories' => [], 'ecartees' => 0, 'dansSeFormer' => 0]; }
        return astErreur($c >= 400 && $c < 500 ? 422 : 502, 'TF Buddy ne rend pas la base de connaissance (' . ($c === 0 ? 'pas de réponse' : 'HTTP ' . $c) . ').');
    }
    [$k] = astLireOuCockpit($shop, '/knowledge-base/categories');
    $cats = [];
    foreach (btqOk($k) ? astListe($k['corps']) : [] as $x) {
        $id = (int) ($x['id'] ?? 0);
        $nom = mb_substr(pclTexte($x['name'] ?? ''), 0, 120);
        if ($id > 0 && $nom !== '') { $cats[$id] = $nom; }
    }
    $auj = date('Y-m-d');
    $R = [];
    $vus = [];
    $ecartees = 0;
    $seFormer = 0;
    foreach (astListe($r['corps']) as $x) {
        $o = astRessourceDe($x, $shop, $cats, $auj);
        if ($o === null) { $ecartees++; continue; }
        if (isset($vus[$o['id']])) { continue; }
        $vus[$o['id']] = true;
        if ($o['url'] !== '' && astVersMediatheque($o['url'])) { $seFormer++; continue; }
        $R[] = $o;
    }
    usort($R, static fn ($a, $b) => [mb_strtolower($a['categorie']), mb_strtolower($a['titre'])] <=> [mb_strtolower($b['categorie']), mb_strtolower($b['titre'])]);
    // Les catégories qui ont au moins une ressource, dans l'ordre des noms.
    $C = [];
    foreach ($R as $o) { if ($o['categorie'] !== '') { $C[$o['categorie']] = ($C[$o['categorie']] ?? 0) + 1; } }
    ksort($C, SORT_FLAG_CASE | SORT_STRING);
    return ['ok' => true, 'compte' => $compte, 'ressources' => $R,
        'categories' => array_map(static fn ($n, $c) => ['nom' => (string) $n, 'n' => $c], array_keys($C), $C),
        'ecartees' => $ecartees, 'dansSeFormer' => $seFormer];
}

/* ── Les écritures ─────────────────────────────────────────────────────────────────────────────── */

/** POST /dashboard/assistance/demande : une nouvelle demande aux consultants. */
function wr_assistance_demande(array $b, int $shop): array
{
    $compte = astCompteDemande($shop);
    if (is_array($compte)) { return $compte; }
    $k = astCorpsDemande($b, $shop);
    if (isset($k['erreur'])) { return astErreur(422, $k['erreur']); }
    // La réunion liée est une des réunions à venir du magasin, celles que le formulaire propose (non annulées, datées) :
    // ni celle d'un autre magasin, ni une qui n'existe pas (05/12/2026, audit complet, part 9, B7).
    if ($k['id_meeting'] !== null) {
        [$rr] = astLireOuCockpit($shop, '/panel/shops/' . $shop . '/meetings/upcoming');
        if (!btqOk($rr)) { return astErreur(502, 'Les réunions du magasin ne se lisent pas : la demande n’est pas partie. Réessayez, ou envoyez-la sans réunion.'); }
        $ids = array_column(array_filter(astReunionsDuMagasin(astListe($rr['corps']), $shop), static fn ($m) => !$m['annulee'] && $m['date'] !== null), 'id');
        if (!in_array($k['id_meeting'], $ids, true)) { return astErreur(422, 'Réunion inconnue.'); }
    }
    // Le helpdesk prépare la demande : « urgent », « un passage du consultant », les photos (liens dans le texte).
    $suivi = null;
    if (function_exists('hdkPreparer')) {
        $p = hdkPreparer(['domaine' => $k['area_key'], 'titre' => $k['title'], 'description' => $k['description'], 'urgent' => !empty($b['urgent']), 'passage' => !empty($b['passage']),
            'photos' => is_array($b['photos'] ?? null) ? $b['photos'] : []], $shop, 255, 20000);
        if (!$p['ok']) { return astErreur(422, (string) $p['error']); }
        $k['description'] = $p['corps']['description'];
        $suivi = $p['suivi'];
    }
    if ($compte === 'cockpit') {
        $r = hdkEnvoi('POST', '/cases', $k);
        if (!$r['ok']) {
            // Sans réponse (HTTP 0), la demande a pu partir : « issue incertaine », comme avec le compte du magasin ; un refus
            // se dit en clair, sans le libellé technique de la route (05/12/2026, audit complet, part 9, B3).
            if (!empty($r['incertain'])) { return btqEchec(['code' => 0, 'incertain' => true], 'la demande', 'les demandes aux consultants'); }
            $code = is_int($r['code'] ?? null) ? $r['code'] : null;
            if ($code === null) { return astErreur(502, 'La demande n’est pas partie : le cockpit n’a pas de compte TF Buddy pour l’envoyer.'); }
            return astErreur($code >= 400 && $code < 500 ? 422 : 502, 'TF Buddy refuse la demande (' . (($t = pclTexte($r['motif'] ?? '')) !== '' ? mb_substr($t, 0, 160) : 'HTTP ' . $code) . ').');
        }
        $c = is_array($r['res']) ? (cpgDonnees($r['res']) ?? $r['res']) : [];
        $c = is_array($c['case'] ?? null) ? $c['case'] : $c;
        $id = astIdCree($r['res']) ?: (int) ($c['id'] ?? 0);
    } else {
        $r = btqMagasin('POST', '/cases', $k);
        if (!btqOk($r)) {
            $code = (int) ($r['code'] ?? 0);
            if ($code === 400 || $code === 422) { return astErreur(422, 'TF Buddy refuse la demande' . (($t = pclTexte(($r['corps'] ?? [])['description'] ?? '')) !== '' ? ' (' . mb_substr($t, 0, 160) . ')' : '') . '.'); }
            return btqEchec($r ?? ['code' => 0], 'la demande', 'les demandes aux consultants');
        }
        $c = cpgDonnees($r['corps']);
        $c = is_array($c) ? $c : [];
        $id = astIdCree($r['corps']);
    }
    if ($id <= 0) { return astErreur(502, 'TF Buddy n’a pas confirmé la demande ; relisez la liste avant de recommencer.'); }
    $ref = pclTexte($c['ref'] ?? '');
    if ($suivi !== null) { $ref = hdkSuivre(['id' => $id, 'ref' => $ref, 'shop_name' => $c['shop_name'] ?? '', 'requester_name' => $c['requester_name'] ?? ''], $shop, $suivi, 'Assistance')['ref']; }
    return ['ok' => true, 'id' => $id, 'ref' => $ref, 'compte' => $compte,
        'texte' => 'Demande envoyée' . ($ref !== '' ? ' (' . $ref . ')' : '') . '. ' . (!empty($b['urgent']) ? 'Le bureau est prévenu tout de suite, en urgent ; ' : 'Le bureau est prévenu ; ') . 'le siège l’assigne au consultant du sujet.'];
}

/** POST /dashboard/assistance/reseau : une nouvelle demande au réseau. */
function wr_assistance_reseau(array $b, int $shop): array
{
    if (($x = btqBonMagasin($shop, 'les demandes au réseau')) !== null) { return $x; }
    $k = astCorpsReseau($b, $shop);
    if (isset($k['erreur'])) { return astErreur(422, $k['erreur']); }
    $r = btqMagasin('POST', '/demands', $k);
    if (!btqOk($r)) {
        $c = (int) ($r['code'] ?? 0);
        if ($c === 400 || $c === 422) { return astErreur(422, 'TF Buddy refuse la demande' . (($t = pclTexte(($r['corps'] ?? [])['description'] ?? '')) !== '' ? ' (' . mb_substr($t, 0, 160) . ')' : '') . '.'); }
        return btqEchec($r ?? ['code' => 0], 'la demande', 'les demandes au réseau');
    }
    $id = astIdCree($r['corps']);
    if ($id <= 0) { return astErreur(502, 'TF Buddy n’a pas confirmé la demande ; relisez la liste avant de recommencer.'); }
    return ['ok' => true, 'id' => $id, 'texte' => 'Demande envoyée au réseau.'];
}

/** POST /dashboard/assistance/reseau/commentaire : un commentaire (public) sur une demande au réseau du magasin. */
function wr_assistance_commentaire(array $b, int $shop): array
{
    if (($x = btqBonMagasin($shop, 'les demandes au réseau')) !== null) { return $x; }
    $t = is_string($b['texte'] ?? null) ? trim($b['texte']) : '';
    if ($t === '') { return astErreur(422, 'Écrivez le commentaire.'); }
    if (mb_strlen($t) > 4000) { return astErreur(422, 'Le commentaire fait 4 000 caractères au plus.'); }
    [$c, $e] = astRelireReseau($shop, (int) ($b['id'] ?? 0));
    if ($c === null) { return $e; }
    $r = btqMagasin('POST', '/demands/' . (int) $c['id'] . '/comments', ['body' => $t, 'is_internal' => false]);
    if (!btqOk($r)) {
        if ((int) ($r['code'] ?? 0) === 403) { return astErreur(403, 'TF Buddy n’accepte pas de commentaire du magasin sur cette demande.'); }
        return btqEchec($r ?? ['code' => 0], 'le commentaire', 'les demandes au réseau');
    }
    return ['ok' => true, 'texte' => 'Commentaire ajouté.'];
}

/** POST /dashboard/assistance/piece {quoi: demande|reseau, id, nom, fichier: data-URL} : un fichier joint à une demande du magasin. */
function wr_assistance_piece(array $b, int $shop): array
{
    if (($x = btqBonMagasin($shop, 'les pièces jointes')) !== null) { return $x; }
    $quoi = ($b['quoi'] ?? '') === 'reseau' ? 'reseau' : 'demande';
    $f = astFichier($b['fichier'] ?? null, $b['nom'] ?? '', $quoi);
    if ($f[0] === null) { return astErreur(str_contains($f[1], 'lourd') ? 413 : 422, ucfirst($f[1]) . '.'); }
    [$c, $e] = $quoi === 'reseau' ? astRelireReseau($shop, (int) ($b['id'] ?? 0)) : astRelireDemande($shop, (int) ($b['id'] ?? 0));
    if ($c === null) { return $e; }
    if (count(is_array($c['attachments'] ?? null) ? $c['attachments'] : []) >= AST_FICHIERS_PAR_DEMANDE) { return astErreur(422, 'Dix fichiers au plus par demande.'); }
    $tmp = tempnam(sys_get_temp_dir(), 'ast');
    if ($tmp === false || file_put_contents($tmp, $f[0]) === false) { return astErreur(500, 'Le fichier n’a pas pu être préparé.'); }
    $avant = PanelApi::$jetonImpose;
    try {
        PanelApi::$jetonImpose = tfbmJeton();
        $r = PanelApi::fichiers(($quoi === 'reseau' ? '/demands/' : '/cases/') . (int) $c['id'] . '/attachments', [['chemin' => $tmp, 'type' => $f[1], 'nom' => $f[2]]]);
    } finally {
        PanelApi::$jetonImpose = $avant;
        @unlink($tmp);
    }
    $d = is_array($r['data'] ?? null) ? $r['data'] : [];
    $res = is_array($d['inserted_id'] ?? null) ? $d['inserted_id'] : [];
    $rate = ($res['failed'] ?? []) !== [] || (array_key_exists('success', $res) && $res['success'] === false);
    if ($r['code'] < 200 || $r['code'] >= 300 || $rate) {
        if (in_array((int) $r['code'], [401, 403], true)) { return btqEchec(['code' => $r['code'], 'corps' => $d], 'le fichier', 'les pièces jointes'); }
        return astErreur(502, 'TF Buddy n’a pas gardé « ' . $f[2] . ' »' . ($r['code'] === 400 ? ' (dix fichiers au plus par demande)' : '') . '.');
    }
    return ['ok' => true, 'nom' => $f[2], 'texte' => '« ' . $f[2] . ' » joint.'];
}

/* ── Le routeur ─────────────────────────────────────────────────────────────────────────────── */

function astRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/dashboard/assistance/')) { return null; }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { http_response_code(503); return ['ok' => false, 'error' => 'TF Buddy n’est pas configuré au cockpit']; }
    $inconnue = static function (): array { http_response_code(404); return ['error' => 'route inconnue']; };
    if ($method === 'GET') {
        $shop = achShop();
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($path) {
            '/dashboard/assistance/demandes' => ep_assistance_demandes($shop),
            '/dashboard/assistance/demande' => ep_assistance_demande($shop),
            '/dashboard/assistance/formulaire' => ep_assistance_formulaire($shop),
            '/dashboard/assistance/piece' => ep_assistance_piece($shop),
            '/dashboard/assistance/reseau' => ep_assistance_reseau($shop),
            '/dashboard/assistance/reseau/fiche' => ep_assistance_reseau_fiche($shop),
            '/dashboard/assistance/consultants' => ep_assistance_consultants($shop),
            '/dashboard/assistance/reunions' => ep_assistance_reunions($shop),
            '/dashboard/assistance/savoir' => ep_assistance_savoir($shop),
            default => $inconnue(),
        };
    }
    if ($method === 'POST') {
        $b = body();
        $shop = achShop($b);
        if ($shop <= 0) { return achMauvaisShop(); }
        return match ($path) {
            '/dashboard/assistance/demande' => wr_assistance_demande($b, $shop),
            '/dashboard/assistance/reseau' => wr_assistance_reseau($b, $shop),
            '/dashboard/assistance/reseau/commentaire' => wr_assistance_commentaire($b, $shop),
            '/dashboard/assistance/piece' => wr_assistance_piece($b, $shop),
            default => $inconnue(),
        };
    }
    return $inconnue();
}
