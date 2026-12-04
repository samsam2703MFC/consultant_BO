<?php
declare(strict_types=1);

/*
 * Le banc : TF Buddy simulé pour Se former et aide › Assistance (03/12/2026, module 11 du transfert ;
 * panel/src/assistance_tfb.php). Les routes `/cases…` et `/demands…`, `/shops/3/demands…` (le compte du magasin seul),
 * `/panel/consultants`, `/consultant-memberships/{id}/area-descriptions`, `/panel/shops/3/meetings` (tout jeton) et
 * `/attachments/{id}/presigned-url`, et la base de connaissance (04/12/2026) : `/shops/3/knowledge-base/resources`,
 * `/knowledge-base/categories` (tout jeton ; comme TF Buddy, les ressources affectées sans regarder leurs dates). Les PERSONNES ET SOCIÉTÉS SONT FICTIVES (exemple.be). Il garde ses écritures
 * (banc-assistance.json) ; GET /banc/assistance-raz le remet à zéro. Les leurres : l'e-mail du demandeur et des
 * participants (LEURRE), une demande et une réunion d'un autre magasin, un point d'ordre du jour d'un autre magasin, un
 * commentaire interne du réseau — rien de cela ne doit arriver au navigateur. Dans la base de connaissance : une ressource
 * expirée, une à venir, un brouillon, une d'un autre magasin, un lien en http et un en javascript:, une qui renvoie à la
 * médiathèque de formation du cockpit, et l'e-mail des magasins affectés (LEURRE).
 */

/** Les catégories de la base de connaissance (fictives). */
function bancAstCategories(): array
{
    $t = '2026-09-01 08:00:00';
    return [['id' => 1, 'name' => 'Caisse et application', 'created_at' => $t, 'updated_at' => $t],
        ['id' => 2, 'name' => 'Hygiène et sécurité', 'created_at' => $t, 'updated_at' => $t],
        ['id' => 3, 'name' => 'Vente et comptoir', 'created_at' => $t, 'updated_at' => $t],
        ['id' => 4, 'name' => 'Catégorie vide', 'created_at' => $t, 'updated_at' => $t]];
}
/** Les ressources affectées au magasin 3 (fictives), avec leurs leurres. */
function bancAstRessources(): array
{
    $j = static fn (int $n): string => date('Y-m-d', strtotime(($n >= 0 ? '+' : '') . $n . ' days')) . ' 08:00:00';
    $mag = static fn (int ...$ids): array => array_map(static fn ($i) => ['id' => $i, 'name' => 'Atelier By - ' . ($i === 3 ? 'Gosselies' : 'LEURRE'),
        'representative_name' => 'LEURRE représentant', 'city' => 'Gosselies', 'phone' => '+32 470 00 00 00', 'email' => 'leurre.magasin@exemple.be'], $ids);
    $r = static fn (int $id, string $titre, string $resume, string $url, int $cat, string $catNom, array $plus = []) => $plus + ['id' => $id, 'title' => $titre,
        'slug' => 'ressource-' . $id, 'summary' => $resume, 'url' => $url, 'id_category' => $cat, 'status' => 'published', 'publish_at' => $j(-60), 'expires_at' => null,
        'created_by' => 12, 'updated_by' => 12, 'ulid_str' => '01JBANC' . $id, 'created_at' => $j(-60), 'updated_at' => $j(-10), 'shops' => $mag(3), 'category_name' => $catNom];
    return [
        $r(11, 'Clôturer la caisse le soir', 'Les étapes de la clôture, le comptage du fond de caisse et l’envoi du rapport.', 'https://aide.exemple.be/caisse/cloture', 1, 'Caisse et application'),
        $r(12, 'Faire une correction de ticket', 'Rendre une partie d’un ticket, en espèces ou par carte, avec le motif.', 'https://aide.exemple.be/caisse/correction', 1, 'Caisse et application', ['expires_at' => $j(30)]),
        $r(13, 'Le plan de nettoyage de la semaine', 'Qui nettoie quoi, chaque jour, et la fiche à signer.', 'https://aide.exemple.be/hygiene/nettoyage.pdf', 2, 'Hygiène et sécurité'),
        $r(14, 'Températures des frigos : ce qu’il faut noter', 'Les relevés du matin et du soir, et que faire au-dessus de 4 °C.', 'https://aide.exemple.be/hygiene/temperatures', 2, 'Hygiène et sécurité'),
        $r(15, 'Accueillir un client au comptoir', 'Le bonjour, la proposition du jour, le ticket et le merci.', 'https://aide.exemple.be/vente/accueil', 3, 'Vente et comptoir'),
        $r(16, 'Proposer le café avec la viennoiserie', 'La phrase qui marche, et quand ne pas la dire.', '', 3, 'Vente et comptoir'),
        // Les leurres : rien de ceci ne doit être montré tel quel.
        $r(90, 'LEURRE ressource expirée', 'LEURRE', 'https://aide.exemple.be/leurre/expiree', 1, 'Caisse et application', ['expires_at' => $j(-2)]),
        $r(91, 'LEURRE ressource à venir', 'LEURRE', 'https://aide.exemple.be/leurre/a-venir', 1, 'Caisse et application', ['publish_at' => $j(5)]),
        $r(92, 'LEURRE brouillon', 'LEURRE', 'https://aide.exemple.be/leurre/brouillon', 2, 'Hygiène et sécurité', ['status' => 'draft']),
        $r(93, 'LEURRE ressource d’un autre magasin', 'LEURRE', 'https://aide.exemple.be/leurre/autre', 3, 'Vente et comptoir', ['shops' => $mag(5)]),
        $r(94, 'Le lien en http (montré sans lien)', 'Une ressource dont le lien n’est pas en https.', 'http://aide.exemple.be/vieux-lien', 3, 'Vente et comptoir'),
        $r(95, 'Le lien en javascript (montré sans lien)', 'Une ressource dont le lien n’est pas une adresse.', 'javascript:alert(1)', 3, 'Vente et comptoir'),
        $r(96, 'LEURRE vidéo de la médiathèque', 'Déjà dans Se former.', 'https://cockpit.exemple.be/formation/catalogue/#/videos/v/caisse-cloture', 1, 'Caisse et application'),
    ];
}

function bancAstFichier(): string { return sys_get_temp_dir() . '/banc-assistance.json'; }
function bancAstDepart(): array
{
    $p = static fn (int $id, string $nom) => ['id' => $id, 'original_name' => $nom, 'mime_type' => str_ends_with($nom, '.pdf') ? 'application/pdf' : 'image/jpeg', 'size_bytes' => 184000 + $id * 917,
        'object_key' => 'cases/leurre/' . $id, 'created_at' => '2026-11-20 09:12:00'];
    $mail = 'leurre.demandeur@exemple.be';
    $cases = [
        ['id' => 41, 'ref' => 'CASE-20261202-4A1F0', 'area_key' => 'sales', 'status' => 'NEW', 'title' => 'Baisse des ventes du samedi matin', 'description' => "Depuis trois semaines, le samedi entre 8 h et 10 h, les ventes baissent d'environ 15 %.\nLe trafic du parking semble le même.",
            'context' => 'Nouvelle boulangerie à 600 m depuis le 8 novembre.', 'shop_id' => 3, 'created_by_user_id' => 57, 'id_meeting' => 301, 'meeting_title' => 'Point mensuel Gosselies', 'meeting_date' => '2026-12-08', 'meeting_time' => '10:00:00',
            'requester_name' => 'Sandra Exemple', 'requester_email' => $mail, 'consultant_name' => null, 'admin_reply' => null, 'admin_reply_at' => null, 'created_at' => '2026-12-02 08:41:00', 'updated_at' => '2026-12-02 08:41:00', 'attachments' => [$p(901, 'ventes-samedi.pdf')]],
        ['id' => 38, 'ref' => 'CASE-20261126-1C2B7', 'area_key' => 'operational_activities', 'status' => 'IN_PROGRESS', 'title' => 'Organisation de la cuisson du dimanche', 'description' => 'Deux fournées de croissants ne suffisent plus le dimanche ; faut-il une troisième fournée ou un four de plus ?',
            'context' => null, 'shop_id' => 3, 'created_by_user_id' => 57, 'id_meeting' => null, 'requester_name' => 'Sandra Exemple', 'requester_email' => $mail, 'consultant_name' => 'Julien Moreau',
            'admin_reply' => null, 'admin_reply_at' => null, 'created_at' => '2026-11-26 15:02:00', 'updated_at' => '2026-11-28 09:30:00', 'attachments' => [$p(902, 'plan-cuisson.jpg'), $p(903, 'four-actuel.jpg')]],
        ['id' => 33, 'ref' => 'CASE-20261118-9E0D2', 'area_key' => 'social_media', 'status' => 'RESOLVED', 'title' => 'Photos pour la page Instagram du magasin', 'description' => 'Peut-on recevoir les photos des bûches de Noël en format story ?',
            'context' => null, 'shop_id' => 3, 'created_by_user_id' => 57, 'id_meeting' => null, 'requester_name' => 'Max Exemple', 'requester_email' => $mail, 'consultant_name' => 'Nadia Lemmens',
            'admin_reply' => "Les photos sont dans Mon catalogue › Supports marketing (« Bûches de Noël — stories »).\nBonne fin d'année !", 'admin_reply_at' => '2026-11-19 11:20:00', 'created_at' => '2026-11-18 17:44:00', 'updated_at' => '2026-11-19 11:20:00', 'attachments' => []],
        ['id' => 27, 'ref' => 'CASE-20261104-77AC1', 'area_key' => 'app_development', 'status' => 'CLOSED', 'title' => 'Le ticket de caisse n’affiche pas la TVA à 6 %', 'description' => 'Sur les tickets du 3 novembre, la ligne TVA 6 % manque.',
            'context' => null, 'shop_id' => 3, 'created_by_user_id' => 57, 'id_meeting' => null, 'requester_name' => 'Max Exemple', 'requester_email' => $mail, 'consultant_name' => 'Tom Verbeke',
            'admin_reply' => 'Corrigé dans la version du 6 novembre.', 'admin_reply_at' => '2026-11-06 16:05:00', 'created_at' => '2026-11-04 10:10:00', 'updated_at' => '2026-11-06 16:05:00', 'attachments' => []],
        ['id' => 19, 'ref' => 'CASE-20261021-3B9F4', 'area_key' => 'product', 'status' => 'CANCELLED', 'title' => 'Pain sans gluten', 'description' => 'Question retirée : vue en réunion.',
            'context' => null, 'shop_id' => 3, 'created_by_user_id' => 57, 'id_meeting' => null, 'requester_name' => 'Sandra Exemple', 'requester_email' => $mail, 'consultant_name' => null,
            'admin_reply' => null, 'admin_reply_at' => null, 'created_at' => '2026-10-21 09:00:00', 'updated_at' => '2026-10-22 09:00:00', 'attachments' => []],
        // Le leurre : la demande d'un autre magasin (TF Buddy ne la rend pas au jeton du magasin 3, mais le banc la garde).
        ['id' => 99, 'ref' => 'CASE-20261201-LEURR', 'area_key' => 'sales', 'status' => 'NEW', 'title' => 'LEURRE autre magasin', 'description' => 'LEURRE', 'shop_id' => 5, 'created_by_user_id' => 81,
            'requester_name' => 'LEURRE', 'requester_email' => $mail, 'created_at' => '2026-12-01 09:00:00', 'updated_at' => '2026-12-01 09:00:00', 'attachments' => [$p(999, 'leurre.pdf')]],
    ];
    $demandes = [
        ['id' => 71, 'ref' => 'DMD-20261201-5F2A1', 'type' => 'SOCIAL_MEDIA', 'status' => 'IN_PROGRESS', 'title' => 'Story « Bûches de Noël » pour le 12 décembre', 'description' => 'Une story pour annoncer la précommande des bûches, avec le prix et la date limite.',
            'meta' => ['content_type' => 'story', 'platforms' => ['Instagram', 'Facebook'], 'visual_notes' => 'Fond crème, bordeaux du réseau, photo de la bûche praliné.', 'deadline_date' => '2026-12-10'],
            'shop_id' => 3, 'created_by_user_id' => 57, 'requester_name' => 'Sandra Exemple', 'requester_email' => $mail, 'created_at' => '2026-12-01 10:15:00', 'updated_at' => '2026-12-02 14:00:00',
            'comments' => [['id' => 1, 'author_user_id' => 57, 'body' => 'Le prix de la bûche 6 parts est 24,90 €.', 'is_internal' => 0, 'created_at' => '2026-12-01 10:20:00'],
                ['id' => 2, 'author_user_id' => 12, 'body' => 'INTERNE-LEURRE : à prioriser après Charleroi', 'is_internal' => 1, 'created_at' => '2026-12-01 16:00:00'],
                ['id' => 3, 'author_user_id' => 12, 'body' => 'Première version demain. On garde le bordeaux du réseau.', 'is_internal' => 0, 'created_at' => '2026-12-02 14:00:00']],
            'history' => [['id' => 1, 'changed_by_user_id' => 12, 'status_from' => 'NEW', 'status_to' => 'IN_PROGRESS', 'note' => 'Prise en charge par le studio.', 'created_at' => '2026-12-02 14:00:00']],
            'attachments' => [['id' => 911, 'original_name' => 'buche-praline.jpg', 'mime_type' => 'image/jpeg', 'size_bytes' => 412000, 'object_key' => 'demands/leurre/911', 'created_at' => '2026-12-01 10:15:00']]],
        ['id' => 66, 'ref' => 'DMD-20261124-0B7E3', 'type' => 'NEW_PRODUCT', 'status' => 'IN_REVIEW', 'title' => 'Couque au chocolat noir 70 %', 'description' => 'Une couque feuilletée au chocolat noir 70 %, pour les clients qui trouvent le pain au chocolat trop sucré.',
            'meta' => ['category' => 'food', 'expected_volume' => '300 pièces par semaine', 'estimated_price_gross' => 1.9, 'context_motivation' => 'Demandée par les clients du matin.'],
            'shop_id' => 3, 'created_by_user_id' => 57, 'requester_name' => 'Max Exemple', 'requester_email' => $mail, 'created_at' => '2026-11-24 08:30:00', 'updated_at' => '2026-11-27 12:00:00',
            'comments' => [], 'history' => [['id' => 2, 'changed_by_user_id' => 12, 'status_from' => 'NEW', 'status_to' => 'IN_REVIEW', 'note' => null, 'created_at' => '2026-11-27 12:00:00']], 'attachments' => []],
        ['id' => 59, 'ref' => 'DMD-20261110-C41D9', 'type' => 'SAAS_DEV', 'status' => 'PUBLISHED', 'title' => 'Exporter les pertes du mois en CSV', 'description' => 'Pouvoir télécharger les pertes du mois pour le comptable.',
            'meta' => ['role' => 'franchisee', 'request_types' => ['new_feature', 'report'], 'expected_benefit' => 'Une heure de gagnée par mois.', 'priority' => 'MEDIUM', 'notes' => ''],
            'shop_id' => 3, 'created_by_user_id' => 57, 'requester_name' => 'Sandra Exemple', 'requester_email' => $mail, 'created_at' => '2026-11-10 18:00:00', 'updated_at' => '2026-11-30 09:00:00',
            'comments' => [['id' => 4, 'author_user_id' => 12, 'body' => 'Disponible dans Produits › Pertes.', 'is_internal' => 0, 'created_at' => '2026-11-30 09:00:00']], 'history' => [], 'attachments' => []],
        ['id' => 52, 'ref' => 'DMD-20261029-9A0B2', 'type' => 'SOCIAL_MEDIA', 'status' => 'REJECTED', 'title' => 'Vidéo TikTok du fournil', 'description' => 'Une vidéo du fournil à 5 h.',
            'meta' => ['content_type' => 'video', 'platforms' => ['TikTok'], 'visual_notes' => '', 'deadline_date' => null], 'shop_id' => 3, 'created_by_user_id' => 57, 'requester_name' => 'Max Exemple',
            'requester_email' => $mail, 'created_at' => '2026-10-29 07:00:00', 'updated_at' => '2026-10-31 10:00:00', 'comments' => [],
            'history' => [['id' => 3, 'changed_by_user_id' => 12, 'status_from' => 'NEW', 'status_to' => 'REJECTED', 'note' => 'Le tournage passe par le siège (charte vidéo).', 'created_at' => '2026-10-31 10:00:00']], 'attachments' => []],
        // Le leurre : une demande d'un autre magasin dans la liste (TF Buddy ne compare pas le chemin au jeton).
        ['id' => 98, 'ref' => 'DMD-20261201-LEURR', 'type' => 'NEW_PRODUCT', 'status' => 'NEW', 'title' => 'LEURRE autre magasin', 'description' => 'LEURRE', 'meta' => [], 'shop_id' => 5, 'created_by_user_id' => 81,
            'requester_name' => 'LEURRE', 'requester_email' => $mail, 'created_at' => '2026-12-01 11:00:00', 'updated_at' => '2026-12-01 11:00:00', 'comments' => [], 'history' => [], 'attachments' => []],
    ];
    return ['cases' => $cases, 'demandes' => $demandes, 'suivant' => 200];
}
function bancAstEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancAstFichier(), json_encode($E, JSON_UNESCAPED_UNICODE)); return $E; }
    $x = is_file(bancAstFichier()) ? json_decode((string) file_get_contents(bancAstFichier()), true) : null;
    return is_array($x) && isset($x['cases']) ? $x : bancAstEtat(bancAstDepart());
}
function bancAstConsultants(): array
{
    return [
        ['id' => 21, 'membership_id' => 501, 'first_name' => 'Claire', 'last_name' => 'Fontaine', 'name' => 'Claire Fontaine', 'email' => 'claire.fontaine@exemple.be', 'phone' => '+32 470 11 22 33', 'position_name' => 'Consultante réseau', 'level_name' => 'Senior'],
        ['id' => 22, 'membership_id' => 502, 'first_name' => 'Julien', 'last_name' => 'Moreau', 'name' => 'Julien Moreau', 'email' => 'julien.moreau@exemple.be', 'phone' => '+32 471 44 55 66', 'position_name' => 'Consultant production', 'level_name' => 'Confirmé'],
        ['id' => 23, 'membership_id' => 503, 'first_name' => 'Nadia', 'last_name' => 'Lemmens', 'name' => 'Nadia Lemmens', 'email' => 'nadia.lemmens@exemple.be', 'phone' => '+32 472 77 88 99', 'position_name' => 'Responsable marketing', 'level_name' => 'Senior'],
        ['id' => 24, 'membership_id' => 504, 'first_name' => 'Tom', 'last_name' => 'Verbeke', 'name' => 'Tom Verbeke', 'email' => 'tom.verbeke@exemple.be', 'phone' => '', 'position_name' => 'Support application', 'level_name' => null],
    ];
}
function bancAstDomaines(int $mid): array
{
    $d = static fn (string $k, string $desc, array $m) => ['id' => crc32($k . $mid) % 1000, 'membership_id' => $mid, 'area_key' => $k, 'description' => $desc, 'duties' => $m];
    return match ($mid) {
        501 => [$d('strategy', 'Le plan d’action du magasin et ses objectifs.', ['Préparer le plan d’action trimestriel', 'Suivre les objectifs de vente', 'Préparer les réunions mensuelles']),
            $d('sales', 'Les ventes, les prix et l’assortiment au comptoir.', ['Analyser les ventes par tranche horaire', 'Conseiller sur les promotions', 'Comparer avec les magasins du réseau'])],
        502 => [$d('product', 'Les recettes, les nouveaux produits, la qualité.', ['Former aux nouvelles recettes', 'Répondre aux questions de fabrication']),
            $d('operational_activities', 'La production, le fournil, les commandes de matières.', ['Organiser les fournées', 'Réduire les pertes', 'Préparer les inventaires'])],
        503 => [$d('social_media', 'Les réseaux sociaux et les supports du magasin.', ['Fournir les visuels du réseau', 'Relire les publications locales'])],
        504 => [$d('app_development', 'L’application TF Buddy : caisse, panel, boutique en ligne.', ['Répondre aux questions sur l’application', 'Remonter les bugs au développement'])],
        default => [],
    };
}
function bancAstReunions(): array
{
    $pt = static fn (string $nom, string $type, string $mail) => ['participant_type' => $type, 'display_name' => $nom, 'email' => $mail, 'auth_user_id' => 1];
    $leurre = 'leurre.participant@exemple.be';
    return [
        ['id' => 301, 'title' => 'Point mensuel Gosselies', 'meeting_date' => '2026-12-08', 'meeting_time' => '10:00:00', 'type' => 'individual', 'agenda' => "Les ventes de novembre\nLa préparation de Noël\nLes questions du magasin", 'external_link' => 'https://visio.exemple.be/point-gosselies',
            'duration_minutes' => 60, 'status' => 'active', 'id_shop' => 3, 'shop_name' => 'Atelier By - Gosselies', 'participants' => [$pt('Claire Fontaine', 'CONSULTANT', $leurre), $pt('Sandra Exemple', 'OWNER', $leurre)],
            'agenda_items' => [['id' => 41, 'ref' => 'CASE-20261202-4A1F0', 'area_key' => 'sales', 'status' => 'NEW', 'title' => 'Baisse des ventes du samedi matin', 'shop_id' => 3, 'shop_name' => 'Gosselies', 'requester_name' => 'Sandra Exemple']]],
        ['id' => 305, 'title' => 'Réunion des franchisés — Hainaut et Namur', 'meeting_date' => '2026-12-15', 'meeting_time' => '14:00:00', 'type' => 'group', 'agenda' => "Bilan des campagnes de fin d’année\nLe planning de janvier", 'external_link' => null,
            'duration_minutes' => 120, 'status' => 'active', 'id_shop' => null, 'location_street' => 'Rue de l’Exemple', 'location_number' => '8', 'location_zip' => '5000', 'location_city' => 'Namur', 'location_comment' => 'Salle du premier étage, parking à l’arrière.',
            'participants' => [$pt('Claire Fontaine', 'CONSULTANT', $leurre), $pt('Nadia Lemmens', 'CONSULTANT', $leurre)],
            'agenda_items' => [['id' => 38, 'ref' => 'CASE-20261126-1C2B7', 'area_key' => 'operational_activities', 'status' => 'IN_PROGRESS', 'title' => 'Organisation de la cuisson du dimanche', 'shop_id' => 3, 'shop_name' => 'Gosselies'],
                ['id' => 77, 'ref' => 'CASE-LEURRE', 'area_key' => 'sales', 'status' => 'NEW', 'title' => 'LEURRE point d’un autre magasin', 'shop_id' => 5, 'shop_name' => 'LEURRE', 'requester_name' => 'LEURRE']]],
        ['id' => 309, 'title' => 'Formation caisse — nouveautés', 'meeting_date' => '2026-12-22', 'meeting_time' => '09:30:00', 'type' => 'group', 'agenda' => 'Les nouveautés de la caisse.', 'external_link' => 'javascript:alert(1)',
            'duration_minutes' => 45, 'status' => 'cancelled', 'id_shop' => null, 'participants' => [], 'agenda_items' => []],
        ['id' => 288, 'title' => 'Point mensuel Gosselies', 'meeting_date' => '2026-11-10', 'meeting_time' => '10:00:00', 'type' => 'individual', 'agenda' => 'Les ventes d’octobre.', 'external_link' => 'https://visio.exemple.be/point-gosselies',
            'duration_minutes' => 60, 'status' => 'active', 'id_shop' => 3, 'participants' => [$pt('Claire Fontaine', 'CONSULTANT', $leurre)], 'agenda_items' => []],
        ['id' => 270, 'title' => 'Réunion des franchisés — Hainaut et Namur', 'meeting_date' => '2026-10-20', 'meeting_time' => '14:00:00', 'type' => 'group', 'agenda' => 'La rentrée.', 'external_link' => null,
            'duration_minutes' => 120, 'status' => 'active', 'id_shop' => null, 'location_city' => 'Charleroi', 'participants' => [], 'agenda_items' => []],
        // Le leurre : la réunion individuelle d'un autre magasin.
        ['id' => 299, 'title' => 'LEURRE réunion d’un autre magasin', 'meeting_date' => '2026-12-09', 'meeting_time' => '11:00:00', 'type' => 'individual', 'agenda' => 'LEURRE', 'status' => 'active', 'id_shop' => 5, 'participants' => [], 'agenda_items' => []],
    ];
}

/** Un fichier envoyé à une demande (PanelApi::fichiers du banc) : [code, corps] ou null si le chemin n'est pas le sien. */
function bancAstFichiers(string $path, array $fichiers, bool $magasin): ?array
{
    if (!preg_match('#^/(cases|demands)/(\d+)/attachments$#', $path, $m)) { return null; }
    if (!$magasin) { return [401, ['status' => 'error', 'description' => 'UNAUTHORIZED']]; }
    $E = bancAstEtat();
    $cle = $m[1] === 'cases' ? 'cases' : 'demandes';
    foreach ($E[$cle] as &$c) {
        if ((int) $c['id'] !== (int) $m[2]) { continue; }
        if (count($c['attachments']) + count($fichiers) > 10) { return [400, ['status' => 'error', 'description' => 'ATTACHMENT_LIMIT']]; }
        foreach ($fichiers as $f) {
            $id = $E['suivant']++;
            $c['attachments'][] = ['id' => 2000 + $id, 'original_name' => $f['nom'], 'mime_type' => $f['type'], 'size_bytes' => is_file($f['chemin']) ? filesize($f['chemin']) : 0, 'object_key' => 'banc/' . $id, 'created_at' => date('Y-m-d H:i:s')];
        }
        unset($c);
        bancAstEtat($E);
        return [201, ['status' => 'success', 'message' => 'ok', 'inserted_id' => ['success' => true, 'uploaded' => array_column($fichiers, 'nom'), 'failed' => []]]];
    }
    return [404, ['status' => 'error', 'description' => 'NOT_FOUND']];
}

/** Le TF Buddy simulé de l'Assistance : [code, corps] ou null si la route n'est pas la sienne. */
function bancAssistance(string $m, string $chem, array $Q, $b, bool $magasin): ?array
{
    if ($m === 'GET' && $chem === '/panel/consultants') { return [200, ['data' => bancAstConsultants()]]; }
    if ($m === 'GET' && preg_match('#^/consultant-memberships/(\d+)/area-descriptions$#', $chem, $x)) { return [200, ['data' => bancAstDomaines((int) $x[1])]]; }
    if ($m === 'GET' && preg_match('#^/panel/shops/(\d+)/meetings(/upcoming|/past)?$#', $chem, $x)) {
        $R = bancAstReunions();
        if (($x[2] ?? '') === '/upcoming') { $R = array_values(array_filter($R, static fn ($r) => $r['meeting_date'] >= date('Y-m-d'))); }
        return [200, ['data' => $R]];
    }
    // La base de connaissance (04/12/2026) : tout jeton ; un autre magasin n'a rien d'affecté dans le banc.
    if ($m === 'GET' && $chem === '/knowledge-base/categories') { return [200, ['status' => 'success', 'data' => bancAstCategories()]]; }
    if ($m === 'GET' && preg_match('#^/shops/(\d+)/knowledge-base/resources$#', $chem, $x)) {
        return [200, ['status' => 'success', 'data' => (int) $x[1] === 3 ? bancAstRessources() : []]];
    }
    if ($m === 'GET' && preg_match('#^/attachments/(\d+)/presigned-url$#', $chem, $x)) { return [200, ['data' => ['url' => 'https://medias.exemple.be/pieces/' . $x[1] . '?sig=banc', 'expires_at' => time() + 1200]]]; }
    // Le compte du cockpit (le helpdesk, 03/12/2026) : toutes les demandes du magasin par son chemin (le leurre du magasin 5
    // y est : le dashboard l'écarte), et la création d'une demande.
    if ($m === 'GET' && preg_match('#^/shops/(\d+)/cases$#', $chem)) {
        $L = bancAstEtat()['cases'];
        usort($L, static fn ($a, $b) => strcmp($b['created_at'], $a['created_at']));
        return [200, ['status' => 'success', 'data' => array_map(static fn ($c) => array_diff_key($c, ['attachments' => 1]), $L)]];
    }
    if (!preg_match('#^/(cases|demands|shops/\d+/demands)(/|$)#', $chem)) { return null; }
    if (!$magasin && !($m === 'POST' && $chem === '/cases')) { return [401, ['status' => 'error', 'description' => 'UNAUTHORIZED']]; }
    $E = bancAstEtat();
    $ok = static fn ($d, int $c = 200) => [$c, ['status' => 'success', 'data' => $d]];
    $sans = static fn (array $c) => array_diff_key($c, ['attachments' => 1, 'comments' => 1, 'history' => 1]);
    // Les demandes aux consultants : celles de l'auteur du jeton (le magasin 3 dans le banc).
    if ($m === 'GET' && $chem === '/cases') {
        $L = array_values(array_filter($E['cases'], static fn ($c) => (int) $c['shop_id'] === 3 && (empty($Q['status']) || $c['status'] === $Q['status'])
            && (empty($Q['area_key']) || $c['area_key'] === $Q['area_key']) && (empty($Q['q']) || stripos($c['title'] . ' ' . $c['ref'], (string) $Q['q']) !== false)));
        usort($L, static fn ($a, $b) => strcmp($b['created_at'], $a['created_at']));
        return $ok(array_map($sans, $L));
    }
    if ($m === 'GET' && $chem === '/cases/stats') {
        $L = array_filter($E['cases'], static fn ($c) => (int) $c['shop_id'] === 3);
        return $ok(['total' => count($L), 'by_status' => array_count_values(array_column($L, 'status')), 'by_area' => array_count_values(array_column($L, 'area_key'))]);
    }
    if ($m === 'GET' && preg_match('#^/cases/(\d+)$#', $chem, $x)) {
        foreach ($E['cases'] as $c) { if ((int) $c['id'] === (int) $x[1]) { return $ok(($Q['include'] ?? '') === 'attachments' ? $c : $sans($c)); } }
        return [404, ['status' => 'error', 'description' => 'CASE_NOT_FOUND']];
    }
    if ($m === 'POST' && $chem === '/cases') {
        $b = is_array($b) ? $b : [];
        if (!in_array($b['area_key'] ?? '', ['strategy', 'product', 'operational_activities', 'sales', 'app_development', 'social_media'], true) || trim((string) ($b['title'] ?? '')) === '' || trim((string) ($b['description'] ?? '')) === '') {
            return [400, ['status' => 'error', 'description' => 'VALIDATION_ERROR']];
        }
        $id = $E['suivant']++;
        array_unshift($E['cases'], ['id' => $id, 'ref' => 'CASE-' . date('Ymd') . '-' . strtoupper(substr(md5((string) $id), 0, 5)), 'area_key' => $b['area_key'], 'status' => 'NEW', 'title' => $b['title'], 'description' => $b['description'],
            'context' => $b['context'] ?? null, 'shop_id' => (int) ($b['shop_id'] ?? 3), 'created_by_user_id' => 57, 'id_meeting' => $b['id_meeting'] ?? null, 'meeting_title' => ($b['id_meeting'] ?? null) ? 'Point mensuel Gosselies' : null,
            'meeting_date' => ($b['id_meeting'] ?? null) ? '2026-12-08' : null, 'requester_name' => $magasin ? 'Sandra Exemple' : 'Cockpit', 'requester_email' => 'leurre.demandeur@exemple.be', 'consultant_name' => null, 'admin_reply' => null,
            'admin_reply_at' => null, 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'), 'attachments' => []]);
        bancAstEtat($E);
        return [201, ['status' => 'success', 'inserted_id' => $id, 'data' => ['id' => $id, 'ref' => $E['cases'][0]['ref'], 'shop_name' => 'Gosselies']]];
    }
    // Les demandes au réseau : la liste par le chemin du magasin, sans comparaison au jeton (le leurre du magasin 5 y est).
    if ($m === 'GET' && preg_match('#^/shops/(\d+)/demands$#', $chem)) {
        $L = array_values(array_filter($E['demandes'], static fn ($d) => (empty($Q['status']) || $d['status'] === $Q['status']) && (empty($Q['type']) || $d['type'] === $Q['type'])
            && (empty($Q['q']) || stripos($d['title'] . ' ' . $d['ref'], (string) $Q['q']) !== false)));
        usort($L, static fn ($a, $b) => strcmp($b['created_at'], $a['created_at']));
        return $ok(array_map(static function ($d) use ($sans) { $d = $sans($d); $d['meta_json'] = json_encode($d['meta']); unset($d['meta']); return $d; }, $L));
    }
    if ($m === 'GET' && preg_match('#^/shops/(\d+)/demands/stats$#', $chem)) {
        $L = array_filter($E['demandes'], static fn ($d) => (int) $d['shop_id'] === 3);
        return $ok(['total' => count($L), 'by_status' => array_count_values(array_column($L, 'status')), 'by_type' => array_count_values(array_column($L, 'type'))]);
    }
    if ($m === 'GET' && preg_match('#^/demands/(\d+)$#', $chem, $x)) {
        foreach ($E['demandes'] as $d) {
            if ((int) $d['id'] !== (int) $x[1]) { continue; }
            if (($Q['include'] ?? '') !== 'attachments') { unset($d['attachments']); }
            return $ok($d);
        }
        return [404, ['status' => 'error', 'description' => 'DEMAND_NOT_FOUND']];
    }
    if ($m === 'POST' && $chem === '/demands') {
        $b = is_array($b) ? $b : [];
        if (!in_array($b['type'] ?? '', ['SOCIAL_MEDIA', 'NEW_PRODUCT', 'SAAS_DEV'], true) || trim((string) ($b['title'] ?? '')) === '') { return [400, ['status' => 'error', 'description' => 'VALIDATION_ERROR']]; }
        $id = $E['suivant']++;
        array_unshift($E['demandes'], ['id' => $id, 'ref' => 'DMD-' . date('Ymd') . '-' . strtoupper(substr(md5((string) $id), 0, 5)), 'type' => $b['type'], 'status' => 'NEW', 'title' => $b['title'], 'description' => $b['description'] ?? null,
            'meta' => $b['meta'] ?? [], 'shop_id' => (int) ($b['shop_id'] ?? 3), 'created_by_user_id' => 57, 'requester_name' => 'Sandra Exemple', 'requester_email' => 'leurre.demandeur@exemple.be',
            'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'), 'comments' => [], 'history' => [], 'attachments' => []]);
        bancAstEtat($E);
        return [201, ['status' => 'success', 'inserted_id' => $id, 'data' => ['id' => $id, 'ref' => $E['cases'][0]['ref'], 'shop_name' => 'Gosselies']]];
    }
    if ($m === 'POST' && preg_match('#^/demands/(\d+)/comments$#', $chem, $x)) {
        $b = is_array($b) ? $b : [];
        if (!empty($b['is_internal'])) { return [403, ['status' => 'error', 'description' => 'DEMAND_INTERNAL_COMMENT_FORBIDDEN']]; }
        if (trim((string) ($b['body'] ?? '')) === '') { return [400, ['status' => 'error', 'description' => 'BODY_REQUIRED']]; }
        foreach ($E['demandes'] as &$d) {
            if ((int) $d['id'] !== (int) $x[1]) { continue; }
            $d['comments'][] = ['id' => $E['suivant']++, 'author_user_id' => 57, 'body' => htmlspecialchars((string) $b['body'], ENT_QUOTES, 'UTF-8'), 'is_internal' => 0, 'created_at' => date('Y-m-d H:i:s')];
            unset($d);
            bancAstEtat($E);
            return [201, ['status' => 'success', 'inserted_id' => 1]];
        }
        return [404, ['status' => 'error', 'description' => 'DEMAND_NOT_FOUND']];
    }
    return [404, ['status' => 'error', 'description' => 'NOT_FOUND']];
}
