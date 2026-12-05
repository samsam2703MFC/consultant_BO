#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() des lectures, sans en-têtes déjà partis

/**
 * Tests de Se former et aide › Assistance, repris de TF Buddy (panel/src/assistance_tfb.php, 03/12/2026, module 11 du
 * transfert) — sans base, sans réseau.
 *
 *   php panel/bin/tests_assistance.php
 *
 * Les formes (demande, demande au réseau, consultant, réunion, fichier) ; puis les routes avec un TF Buddy en doublure :
 * le compte du magasin, et le bon (un jeton d'un autre magasin est refusé) ; ni e-mail du demandeur ni des participants,
 * ni commentaire interne, ni point d'ordre du jour d'un autre magasin ; une pièce n'est ouverte que si elle est de la
 * demande relue du magasin, et en https.
 */

// --- doublures -----------------------------------------------------------------------
final class PanelApi
{
    public static ?string $jetonImpose = null;
    public static function configured(): bool { return true; }
    public static function sondeGet(string $p, int $t = 12): array { $GLOBALS['envois'][] = ['cockpit', 'GET', $p, null]; $r = $GLOBALS['rep']['COCKPIT ' . $p] ?? [403, null]; return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null]; }
    public static function requete(string $m, string $p, ?array $b = null, int $t = 20): array { $GLOBALS['envois'][] = ['cockpit', $m, $p, $b]; return ['code' => 403, 'data' => null, 'erreur' => null]; }
    public static function fichiers(string $p, array $F, string $champ = 'attachments', bool $liste = true): array
    {
        $GLOBALS['envois'][] = ['fichiers', self::$jetonImpose, $p, array_map(static fn ($f) => ['type' => $f['type'], 'nom' => $f['nom'], 'octets' => (string) @file_get_contents($f['chemin'])], $F)];
        $GLOBALS['tmp'] = $F[0]['chemin'] ?? null;
        $r = $GLOBALS['rep']['FICHIERS ' . $p] ?? [201, ['inserted_id' => ['success' => [1]]]];
        return ['code' => $r[0], 'data' => $r[1], 'erreur' => null];
    }
}
$GLOBALS['jeton'] = 'j'; $GLOBALS['shopJeton'] = 3; $GLOBALS['rep'] = []; $GLOBALS['envois'] = []; $GLOBALS['corps'] = [];
function tfbmJeton(): ?string { return $GLOBALS['jeton']; }
function tfbmCharge(string $j): ?array { return $GLOBALS['shopJeton'] === null ? ['sub' => 57] : ['sub' => 57, 'id_shop' => $GLOBALS['shopJeton']]; }
function tfbmAppel(string $m, string $p, ?array $b = null, int $t = 25): ?array
{
    if ($GLOBALS['jeton'] === null) { return null; }
    $GLOBALS['envois'][] = ['magasin', $m, $p, $b];
    $r = $GLOBALS['rep'][$m . ' ' . $p] ?? [404, ['description' => 'NOT_FOUND_TEST']];
    return ['code' => $r[0], 'corps' => $r[1], 'erreur' => null, 'compte' => 'magasin'];
}
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return $GLOBALS['corps']; }
function journalAdd(string $a, string $k, ?string $p, string $m): void { $GLOBALS['journal'][] = $m; }

require __DIR__ . '/../src/clients_panel.php';
require __DIR__ . '/../src/achats.php';
require __DIR__ . '/../src/boutique_tfb.php';
require __DIR__ . '/../src/campagnes_tfb.php';
require __DIR__ . '/../src/assistance_tfb.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function get(string $chemin, array $q = []): array { $_GET = $q + ['shop' => '3']; http_response_code(200); $GLOBALS['envois'] = []; return astRoute('GET', $chemin) ?? ['nul' => true]; }
function post(string $chemin, array $b): array { $_GET = []; $GLOBALS['corps'] = $b + ['shop' => 3]; http_response_code(200); $GLOBALS['envois'] = []; return astRoute('POST', $chemin) ?? ['nul' => true]; }
function envoyes(string $compte = 'magasin'): array { return array_values(array_filter($GLOBALS['envois'], static fn ($e) => $e[0] === $compte)); }
$ok200 = static fn ($d) => [200, ['success' => true, 'data' => $d]];
$png = "\x89PNG\r\n\x1A\n" . str_repeat("\0", 32);
$dataUrl = static fn (string $b, string $t = 'image/png') => 'data:' . $t . ';base64,' . base64_encode($b);

$case = static fn (int $id, int $shop, string $st = 'NEW', array $plus = []) => $plus + ['id' => $id, 'ref' => 'CASE-' . $id, 'shop_id' => $shop, 'area_key' => 'sales', 'status' => $st,
    'title' => 'Demande ' . $id, 'description' => 'Texte', 'requester_name' => 'Sandra Exemple', 'requester_email' => 'leurre.demandeur@exemple.be',
    'consultant_name' => 'Claire Fontaine', 'created_at' => '2026-12-02 09:14:00', 'object_key' => 'cle/leurre'];
$dem = static fn (int $id, int $shop, string $type = 'SOCIAL_MEDIA', array $plus = []) => $plus + ['id' => $id, 'ref' => 'DEM-' . $id, 'shop_id' => $shop, 'type' => $type, 'status' => 'IN_PROGRESS',
    'title' => 'Réseau ' . $id, 'description' => 'D', 'requester_name' => 'Sandra Exemple', 'requester_email' => 'leurre.demandeur@exemple.be', 'created_by_user_id' => 57,
    'meta' => ['content_type' => 'reel', 'platforms' => ['Instagram', 'Myspace'], 'deadline_date' => '2026-12-12', 'priority' => 'HIGH']];

echo "Les formes\n";
verifie('https seulement', astHttps('https://a.be/x') === 'https://a.be/x' && astHttps('http://a.be') === '' && astHttps('javascript:alert(1)') === '' && astHttps(null) === '');
$d = astDemandeDe($case(41, 3, 'IN_PROGRESS', ['admin_reply' => 'Réponse', 'context' => 'Ctx', 'attachments' => [['id' => 901, 'original_name' => 'a.png', 'mime_type' => 'image/png', 'size_bytes' => 12, 'object_key' => 'cle/leurre'], ['id' => 0]]]));
verifie('demande : statut, sujet, réponse, contexte', $d['statutNom'] === 'En cours' && $d['domaineNom'] === 'Ventes' && $d['reponse'] === 'Réponse' && $d['contexte'] === 'Ctx');
verifie('demande : pièces par liste blanche (une, sans la clé de stockage)', count($d['pieces']) === 1 && $d['pieces'][0] === ['id' => 901, 'nom' => 'a.png', 'type' => 'image/png', 'taille' => 12, 'cree' => null]);
verifie('demande : ni l’e-mail du demandeur, ni la clé', !str_contains(json_encode($d), 'leurre'));
verifie('demande : statut inconnu → Nouvelle', astDemandeDe($case(1, 3, 'PIRATE'))['statut'] === 'NEW');
$r = astReseauDe($dem(71, 3, 'SOCIAL_MEDIA', ['comments' => [['body' => 'Bonjour &amp; merci', 'author_user_id' => 57], ['body' => 'INTERNE-LEURRE', 'is_internal' => 1, 'author_user_id' => 9], ['body' => 'Réponse', 'author_user_id' => 9]]]));
verifie('réseau : type, statut, échéance, priorité', $r['typeNom'] === 'Réseaux sociaux' && $r['statutNom'] === 'En cours' && $r['echeance'] === '2026-12-12' && $r['priorite'] === 'Élevée');
verifie('réseau : commentaires publics seulement, « Vous » / « Le réseau », entités décodées', count($r['commentaires']) === 2 && $r['commentaires'][0]['auteur'] === 'Vous' && $r['commentaires'][0]['texte'] === 'Bonjour & merci' && $r['commentaires'][1]['auteur'] === 'Le réseau');
verifie('réseau : ni commentaire interne ni e-mail', !str_contains(json_encode($r), 'LEURRE') && !str_contains(json_encode($r), 'leurre'));
verifie('réseau : détail en clair (contenu, plateformes)', ($r['details']['Type de contenu'] ?? '') === 'Reel' && str_contains($r['details']['Plateformes'] ?? '', 'Instagram'));
verifie('méta : meta_json décodé ; liste rejetée', astMeta(['meta_json' => '{"priority":"LOW"}']) === ['priority' => 'LOW'] && astMeta(['meta' => [1, 2]]) === []);
$p = astDetailsDe('NEW_PRODUCT', ['category' => 'food', 'estimated_price_gross' => 3.5]);
verifie('nouveau produit : catégorie et prix', $p['Catégorie'] === 'Alimentaire' && $p['Prix estimé TTC'] === '3,50 €');
$k = astConsultantDe(['membership_id' => 501, 'first_name' => 'Claire', 'last_name' => 'Fontaine', 'email' => 'pas-un-mail', 'phone' => '<script>'], [['area_key' => 'strategy', 'description' => 'D', 'duties' => ['Un', '', 3]], ['label' => 'sans clé']]);
verifie('consultant : nom, e-mail et téléphone invalides vides, un domaine, missions propres', $k['nom'] === 'Claire Fontaine' && $k['email'] === '' && $k['telephone'] === '' && count($k['domaines']) === 1 && $k['domaines'][0]['missions'] === ['Un']);
$reus = [['id' => 1, 'type' => 'individual', 'id_shop' => 3, 'meeting_date' => '2026-12-08', 'meeting_time' => '10:00:00', 'external_link' => 'javascript:alert(1)',
        'participants' => [['display_name' => 'Claire Fontaine', 'email' => 'leurre@exemple.be', 'participant_type' => 'CONSULTANT']],
        'agenda_items' => [['shop_id' => 3, 'title' => 'À nous', 'ref' => 'CASE-1', 'area_key' => 'sales'], ['shop_id' => 5, 'title' => 'LEURRE autre magasin']]],
    ['id' => 2, 'type' => 'individual', 'id_shop' => 5, 'title' => 'LEURRE', 'meeting_date' => '2026-12-09'],
    ['id' => 3, 'type' => 'group', 'meeting_date' => '2026-12-15', 'external_link' => 'https://visio.exemple.be/x', 'status' => 'cancelled']];
$R = astReunionsDuMagasin($reus, 3);
verifie('réunions : celles du magasin et de groupe seulement', array_column($R, 'id') === [1, 3]);
verifie('réunion : heure, lien non https retiré, annulée', $R[0]['heure'] === '10:00' && $R[0]['lien'] === '' && $R[1]['lien'] === 'https://visio.exemple.be/x' && $R[1]['annulee']);
verifie('réunion : ni e-mail des participants ni point d’un autre magasin', count($R[0]['points']) === 1 && $R[0]['points'][0]['titre'] === 'À nous' && !str_contains(json_encode($R), 'leurre') && !str_contains(json_encode($R), 'LEURRE'));
$f = astFichier($dataUrl($png), 'vitrine 16h');
verifie('fichier : PNG lu dans les octets, extension ajoutée', $f[1] === 'image/png' && $f[2] === 'vitrine 16h.png');
verifie('fichier : nom assaini', astFichier($dataUrl($png), '../../etc/<x>.png')[2] === 'etc_x_.png');
verifie('fichier : SVG refusé même déclaré image/png', astFichier($dataUrl('<svg xmlns="http://www.w3.org/2000/svg"/>'), 'a.png')[0] === null);
verifie('fichier : trop lourd', str_contains((string) astFichier($dataUrl(str_repeat('a', AST_FICHIER_MAX + 10)), 'a')[1], 'lourd'));
verifie('fichier : illisible', astFichier('pas une data-url', 'a')[0] === null && astFichier(null, 'a')[0] === null);
verifie('fichier : PDF, JPEG, MP4 admis', astFichier($dataUrl('%PDF-1.4 x'), 'a')[1] === 'application/pdf' && astFichier($dataUrl("\xFF\xD8\xFF\xE0x"), 'a.jpeg')[2] === 'a.jpeg' && astFichier($dataUrl("\0\0\0\x18ftypmp42"), 'v')[1] === 'video/mp4');
$c = astCorpsDemande(['domaine' => 'product', 'titre' => ' T ', 'description' => 'D', 'reunion' => '301', 'shop_id' => 5], 3);
verifie('corps de demande : le magasin de l’écran, jamais celui du corps', $c['shop_id'] === 3 && $c['id_meeting'] === 301 && $c['title'] === 'T' && $c['context'] === null);
verifie('corps de demande : sujet, titre, description exigés', isset(astCorpsDemande(['domaine' => 'x'], 3)['erreur']) && isset(astCorpsDemande(['domaine' => 'sales', 'description' => 'D'], 3)['erreur']) && isset(astCorpsDemande(['domaine' => 'sales', 'titre' => 'T'], 3)['erreur']));
verifie('corps de demande : titre de 256 caractères refusé ; réunion invalide refusée', isset(astCorpsDemande(['domaine' => 'sales', 'titre' => str_repeat('a', 256), 'description' => 'D'], 3)['erreur']) && isset(astCorpsDemande(['domaine' => 'sales', 'titre' => 'T', 'description' => 'D', 'reunion' => 'x'], 3)['erreur']));
$c = astCorpsReseau(['type' => 'SOCIAL_MEDIA', 'titre' => 'Noël', 'contenu' => 'reel', 'plateformes' => ['Instagram', 'Myspace', 'Instagram'], 'shop_id' => 5], 3);
verifie('corps réseau : plateformes admises, une fois ; le magasin de l’écran', $c['meta']['platforms'] === ['Instagram'] && $c['shop_id'] === 3 && $c['meta']['content_type'] === 'reel');
verifie('corps réseau : contenu exigé, échéance contrôlée', isset(astCorpsReseau(['type' => 'SOCIAL_MEDIA', 'titre' => 'N'], 3)['erreur']) && isset(astCorpsReseau(['type' => 'SOCIAL_MEDIA', 'titre' => 'N', 'contenu' => 'reel', 'echeance' => '2026-02-30'], 3)['erreur']));
verifie('corps réseau : produit sans description refusé, prix négatif refusé', isset(astCorpsReseau(['type' => 'NEW_PRODUCT', 'titre' => 'P'], 3)['erreur']) && isset(astCorpsReseau(['type' => 'NEW_PRODUCT', 'titre' => 'P', 'description' => 'D', 'prix' => -1], 3)['erreur']));
$c = astCorpsReseau(['type' => 'SAAS_DEV', 'titre' => 'T', 'description' => 'D', 'besoins' => ['bug_fix', 'pirate']], 3);
verifie('corps réseau : application, priorité Moyenne par défaut, besoins admis', $c['meta']['priority'] === 'MEDIUM' && $c['meta']['request_types'] === ['bug_fix']);
verifie('corps réseau : priorité et type inconnus refusés', isset(astCorpsReseau(['type' => 'SAAS_DEV', 'titre' => 'T', 'description' => 'D', 'priorite' => 'URGENT'], 3)['erreur']) && isset(astCorpsReseau(['type' => 'CRM'], 3)['erreur']));
verifie('id créé : inserted_id, id, data.id', astIdCree(['inserted_id' => 4]) === 4 && astIdCree(['data' => ['id' => 5]]) === 5 && astIdCree(['data' => 6]) === 6 && astIdCree([]) === 0);

echo "\nLe compte du magasin\n";
$GLOBALS['jeton'] = null;
$x = get('/dashboard/assistance/demandes');
verifie('sans le compte du magasin : refus dit, rien envoyé', ($x['refus'] ?? false) && http_response_code() === 403 && envoyes() === [] && envoyes('cockpit') === []);
$GLOBALS['jeton'] = 'j'; $GLOBALS['shopJeton'] = 5;
$x = get('/dashboard/assistance/demandes');
verifie('jeton d’un autre magasin : refusé, rien envoyé', ($x['refus'] ?? false) && str_contains($x['texte'], 'autre magasin') && http_response_code() === 403 && $GLOBALS['envois'] === []);
verifie('jeton d’un autre magasin : écriture refusée', !(post('/dashboard/assistance/demande', ['domaine' => 'sales', 'titre' => 'T', 'description' => 'D'])['ok'] ?? true) && $GLOBALS['envois'] === []);
$GLOBALS['shopJeton'] = 3;

echo "\nMes demandes\n";
$GLOBALS['rep']['GET /cases'] = $ok200([$case(41, 3), $case(38, 3, 'IN_PROGRESS')]);
$GLOBALS['rep']['GET /cases/stats'] = $ok200(['total' => 5, 'by_status' => ['NEW' => 1, 'IN_PROGRESS' => 1, 'PIRATE' => 9]]);
$x = get('/dashboard/assistance/demandes');
verifie('liste : deux demandes, compteurs connus seulement', $x['ok'] && count($x['demandes']) === 2 && $x['total'] === 5 && $x['parStatut']['NEW'] === 1 && !isset($x['parStatut']['PIRATE']));
verifie('liste : pas d’e-mail du demandeur', !str_contains(json_encode($x), 'leurre'));
$GLOBALS['rep']['GET /cases?status=NEW&area_key=sales&q=four'] = $ok200([$case(41, 3)]);
$x = get('/dashboard/assistance/demandes', ['statut' => 'NEW', 'domaine' => 'sales', 'q' => 'four']);
verifie('filtres transmis', $x['ok'] && count($x['demandes']) === 1 && envoyes()[0][2] === '/cases?status=NEW&area_key=sales&q=four');
verifie('statut inconnu : 422', !(get('/dashboard/assistance/demandes', ['statut' => 'PIRATE'])['ok'] ?? true) && http_response_code() === 422);
verifie('sujet inconnu : 422', !(get('/dashboard/assistance/demandes', ['domaine' => 'crm'])['ok'] ?? true) && http_response_code() === 422);
$GLOBALS['rep']['GET /cases/41?include=attachments'] = $ok200($case(41, 3, 'NEW', ['attachments' => [['id' => 901, 'original_name' => 'a.png']]]));
$GLOBALS['rep']['GET /cases/99?include=attachments'] = $ok200($case(99, 5));
$GLOBALS['rep']['GET /cases/77?include=attachments'] = [403, ['description' => 'FORBIDDEN']];
$x = get('/dashboard/assistance/demande', ['id' => 41]);
verifie('fiche : la demande et ses pièces', $x['ok'] && $x['demande']['id'] === 41 && count($x['demande']['pieces']) === 1);
verifie('fiche d’un autre magasin : 404', !(get('/dashboard/assistance/demande', ['id' => 99])['ok'] ?? true) && http_response_code() === 404);
verifie('fiche refusée par TF Buddy : 404', !(get('/dashboard/assistance/demande', ['id' => 77])['ok'] ?? true) && http_response_code() === 404);
verifie('fiche sans id : 422', !(get('/dashboard/assistance/demande')['ok'] ?? true) && http_response_code() === 422);

echo "\nLes pièces\n";
$GLOBALS['rep']['GET /attachments/901/presigned-url'] = $ok200(['url' => 'https://stockage.exemple.be/a.png?sig=1']);
$x = get('/dashboard/assistance/piece', ['quoi' => 'demande', 'id' => 41, 'piece' => 901]);
verifie('pièce de la demande : adresse https', $x['ok'] && $x['url'] === 'https://stockage.exemple.be/a.png?sig=1');
$x = get('/dashboard/assistance/piece', ['quoi' => 'demande', 'id' => 41, 'piece' => 999]);
verifie('pièce hors de la demande : 404, aucune adresse demandée', !($x['ok'] ?? true) && http_response_code() === 404 && !in_array('/attachments/999/presigned-url', array_column(envoyes(), 2), true));
$x = get('/dashboard/assistance/piece', ['quoi' => 'demande', 'id' => 99, 'piece' => 999]);
verifie('pièce d’une demande d’un autre magasin : 404', !($x['ok'] ?? true) && http_response_code() === 404 && count(envoyes()) === 1);
$GLOBALS['rep']['GET /attachments/901/presigned-url'] = $ok200(['url' => 'http://stockage.exemple.be/a.png']);
verifie('adresse non https : 502', !(get('/dashboard/assistance/piece', ['quoi' => 'demande', 'id' => 41, 'piece' => 901])['ok'] ?? true) && http_response_code() === 502);
$GLOBALS['rep']['GET /attachments/901/presigned-url'] = [500, null];
verifie('pièce manquante chez TF Buddy (500) : 502', !(get('/dashboard/assistance/piece', ['quoi' => 'demande', 'id' => 41, 'piece' => 901])['ok'] ?? true) && http_response_code() === 502);

echo "\nNouvelle demande\n";
$GLOBALS['rep']['GET /panel/consultants'] = $ok200([['membership_id' => 501, 'first_name' => 'Claire', 'last_name' => 'Fontaine', 'position_name' => 'Consultante', 'email' => 'claire@exemple.be'],
    ['membership_id' => 502, 'first_name' => 'Julien', 'last_name' => 'Moreau']]);
$GLOBALS['rep']['GET /consultant-memberships/501/area-descriptions'] = $ok200([['area_key' => 'strategy', 'duties' => ['Plan']], ['area_key' => 'sales']]);
$GLOBALS['rep']['GET /consultant-memberships/502/area-descriptions'] = $ok200([['area_key' => 'product']]);
$GLOBALS['rep']['GET /panel/shops/3/meetings/upcoming'] = $ok200($reus);
$x = get('/dashboard/assistance/formulaire');
verifie('formulaire : six sujets, leurs consultants', $x['ok'] && count($x['domaines']) === 6 && $x['domaines'][0]['consultants'][0]['nom'] === 'Claire Fontaine');
verifie('formulaire : réunions du magasin, non annulées', array_column($x['reunions'], 'id') === [1]);
$GLOBALS['rep']['POST /cases'] = [201, ['success' => true, 'inserted_id' => 42]];
$x = post('/dashboard/assistance/demande', ['domaine' => 'product', 'titre' => 'Couque', 'description' => 'D', 'reunion' => 1, 'shop_id' => 5]);
$e = array_values(array_filter(envoyes(), static fn ($v) => $v[1] === 'POST'));   // la lecture des réunions passe avant (B7)
verifie('envoi : créée, id rendu', $x['ok'] && $x['id'] === 42);
verifie('envoi : le magasin de l’écran part, pas celui du corps', $e[0][1] === 'POST' && $e[0][2] === '/cases' && $e[0][3]['shop_id'] === 3 && $e[0][3]['area_key'] === 'product');
verifie('envoi : sujet manquant refusé sans appel', !(post('/dashboard/assistance/demande', ['titre' => 'T', 'description' => 'D'])['ok'] ?? true) && http_response_code() === 422 && $GLOBALS['envois'] === []);
// La réunion liée (05/12/2026, audit complet, part 9, B7) : une des réunions à venir du magasin, rien d'autre.
$postes = static fn (): array => array_values(array_filter($GLOBALS['envois'], static fn ($v) => $v[1] === 'POST'));
foreach ([2 => 'd’un autre magasin', 3 => 'annulée', 399 => 'qui n’existe pas', '1.5' => 'décimale'] as $id => $quoi) {
    $x = post('/dashboard/assistance/demande', ['domaine' => 'product', 'titre' => 'T', 'description' => 'D', 'reunion' => is_int($id) ? $id : (float) $id]);
    verifie("réunion $quoi : 422 « Réunion inconnue. », rien n’est envoyé", !$x['ok'] && $x['error'] === 'Réunion inconnue.' && http_response_code() === 422 && $postes() === [], json_encode($x, JSON_UNESCAPED_UNICODE));
}
$x = post('/dashboard/assistance/demande', ['domaine' => 'product', 'titre' => 'T', 'description' => 'D', 'reunion' => '1']);
verifie('réunion « 1 » (chaîne de chiffres) : acceptée', $x['ok'] && ($postes()[0][3]['id_meeting'] ?? null) === 1);
$GLOBALS['rep']['GET /panel/shops/3/meetings/upcoming'] = [500, null];
$x = post('/dashboard/assistance/demande', ['domaine' => 'product', 'titre' => 'T', 'description' => 'D', 'reunion' => 1]);
verifie('réunions illisibles : 502, la demande ne part pas', !$x['ok'] && http_response_code() === 502 && $postes() === [], json_encode($x, JSON_UNESCAPED_UNICODE));
$x = post('/dashboard/assistance/demande', ['domaine' => 'product', 'titre' => 'T', 'description' => 'D']);
verifie('sans réunion : les réunions ne sont pas lues', $x['ok'] && count($GLOBALS['envois']) === 1);
$GLOBALS['rep']['GET /panel/shops/3/meetings/upcoming'] = $ok200($reus);
$GLOBALS['rep']['POST /cases'] = [400, ['description' => 'INVALID_AREA']];
$x = post('/dashboard/assistance/demande', ['domaine' => 'product', 'titre' => 'T', 'description' => 'D']);
verifie('refus de TF Buddy dit en clair', !$x['ok'] && str_contains($x['error'], 'INVALID_AREA') && http_response_code() === 422);
$GLOBALS['rep']['POST /cases'] = [201, ['success' => true]];
verifie('sans id confirmé : 502', !(post('/dashboard/assistance/demande', ['domaine' => 'product', 'titre' => 'T', 'description' => 'D'])['ok'] ?? true) && http_response_code() === 502);

echo "\nDemandes au réseau\n";
$GLOBALS['rep']['GET /shops/3/demands'] = $ok200([$dem(71, 3), $dem(98, 5, 'NEW_PRODUCT', ['title' => 'LEURRE autre magasin'])]);
$GLOBALS['rep']['GET /shops/3/demands/stats'] = $ok200(['by_status' => ['IN_PROGRESS' => 1]]);
$x = get('/dashboard/assistance/reseau');
verifie('liste : seulement celles du magasin (TF Buddy ne filtre pas)', $x['ok'] && array_column($x['demandes'], 'id') === [71] && !str_contains(json_encode($x), 'LEURRE') && !str_contains(json_encode($x), 'leurre'));
verifie('liste : compteurs, listes du formulaire', $x['parStatut']['IN_PROGRESS'] === 1 && count($x['types']) === 3 && in_array('Instagram', $x['plateformes'], true));
verifie('type inconnu : 422', !(get('/dashboard/assistance/reseau', ['type' => 'CRM'])['ok'] ?? true) && http_response_code() === 422);
$GLOBALS['rep']['GET /demands/71?include=attachments'] = $ok200($dem(71, 3, 'SOCIAL_MEDIA', ['comments' => [['body' => 'INTERNE-LEURRE', 'is_internal' => true]], 'history' => [['status_from' => 'NEW', 'status_to' => 'IN_PROGRESS']], 'attachments' => [['id' => 911]]]));
$GLOBALS['rep']['GET /demands/98?include=attachments'] = $ok200($dem(98, 5));
$GLOBALS['rep']['GET /demands/97?include=attachments'] = $ok200(array_diff_key($dem(97, 3), ['shop_id' => 1]));
$x = get('/dashboard/assistance/reseau/fiche', ['id' => 71]);
verifie('fiche : historique, pièces, pas de commentaire interne', $x['ok'] && $x['demande']['historique'][0]['vers'] === 'En cours' && count($x['demande']['pieces']) === 1 && $x['demande']['commentaires'] === []);
verifie('fiche d’un autre magasin : 404', !(get('/dashboard/assistance/reseau/fiche', ['id' => 98])['ok'] ?? true) && http_response_code() === 404);
verifie('fiche sans magasin dit : 404', !(get('/dashboard/assistance/reseau/fiche', ['id' => 97])['ok'] ?? true) && http_response_code() === 404);
$GLOBALS['rep']['POST /demands'] = [201, ['success' => true, 'data' => ['id' => 72]]];
$x = post('/dashboard/assistance/reseau', ['type' => 'NEW_PRODUCT', 'titre' => 'Couque', 'description' => 'D', 'categorie' => 'food', 'prix' => '3.5', 'shop_id' => 5]);
$e = envoyes();
verifie('envoi réseau : créée, le magasin de l’écran', $x['ok'] && $x['id'] === 72 && $e[0][3]['shop_id'] === 3 && $e[0][3]['meta']['estimated_price_gross'] === 3.5);
$GLOBALS['rep']['POST /demands/71/comments'] = [201, ['success' => true]];
$x = post('/dashboard/assistance/reseau/commentaire', ['id' => 71, 'texte' => ' Merci ', 'is_internal' => true]);
$e = envoyes();
verifie('commentaire : relu puis public, jamais interne', $x['ok'] && $e[0][2] === '/demands/71?include=attachments' && $e[1][2] === '/demands/71/comments' && $e[1][3] === ['body' => 'Merci', 'is_internal' => false]);
$x = post('/dashboard/assistance/reseau/commentaire', ['id' => 98, 'texte' => 'X']);
verifie('commentaire sur une demande d’un autre magasin : 404, rien écrit', !$x['ok'] && http_response_code() === 404 && count(envoyes()) === 1);
verifie('commentaire vide ou trop long : 422', !(post('/dashboard/assistance/reseau/commentaire', ['id' => 71, 'texte' => ' '])['ok'] ?? true) && !(post('/dashboard/assistance/reseau/commentaire', ['id' => 71, 'texte' => str_repeat('a', 4001)])['ok'] ?? true) && http_response_code() === 422);
$GLOBALS['rep']['POST /demands/71/comments'] = [403, ['description' => 'FORBIDDEN']];
verifie('commentaire refusé par TF Buddy : 403 dit', !(post('/dashboard/assistance/reseau/commentaire', ['id' => 71, 'texte' => 'X'])['ok'] ?? true) && http_response_code() === 403);

echo "\nJoindre un fichier\n";
$x = post('/dashboard/assistance/piece', ['quoi' => 'demande', 'id' => 41, 'nom' => 'vitrine', 'fichier' => $dataUrl($png)]);
$f = envoyes('fichiers');
verifie('pièce : envoyée avec le jeton du magasin, au bon chemin', $x['ok'] && $f[0][1] === 'j' && $f[0][2] === '/cases/41/attachments' && $f[0][3][0]['type'] === 'image/png' && $f[0][3][0]['nom'] === 'vitrine.png' && $f[0][3][0]['octets'] === $png);
verifie('pièce : le jeton imposé est remis, le fichier temporaire effacé', PanelApi::$jetonImpose === null && !file_exists((string) $GLOBALS['tmp']));
$x = post('/dashboard/assistance/piece', ['quoi' => 'reseau', 'id' => 71, 'nom' => 'a.pdf', 'fichier' => $dataUrl('%PDF-1.4 x', 'application/pdf')]);
verifie('pièce au réseau : chemin /demands', $x['ok'] && envoyes('fichiers')[0][2] === '/demands/71/attachments');
$x = post('/dashboard/assistance/piece', ['quoi' => 'demande', 'id' => 99, 'nom' => 'a', 'fichier' => $dataUrl($png)]);
verifie('pièce sur la demande d’un autre magasin : 404, rien envoyé', !$x['ok'] && http_response_code() === 404 && envoyes('fichiers') === []);
$x = post('/dashboard/assistance/piece', ['quoi' => 'demande', 'id' => 41, 'nom' => 'a.svg', 'fichier' => $dataUrl('<svg/>', 'image/svg+xml')]);
verifie('SVG refusé sans relire', !$x['ok'] && http_response_code() === 422 && $GLOBALS['envois'] === []);
$GLOBALS['rep']['GET /cases/38?include=attachments'] = $ok200($case(38, 3, 'NEW', ['attachments' => array_map(static fn ($i) => ['id' => 950 + $i], range(1, 10))]));
verifie('dix pièces déjà : refus', !(post('/dashboard/assistance/piece', ['quoi' => 'demande', 'id' => 38, 'nom' => 'a', 'fichier' => $dataUrl($png)])['ok'] ?? true) && http_response_code() === 422 && envoyes('fichiers') === []);
$GLOBALS['rep']['FICHIERS /cases/41/attachments'] = [201, ['inserted_id' => ['failed' => [['name' => 'a.png']]]]];
verifie('TF Buddy ne garde pas le fichier : 502', !(post('/dashboard/assistance/piece', ['quoi' => 'demande', 'id' => 41, 'nom' => 'a', 'fichier' => $dataUrl($png)])['ok'] ?? true) && http_response_code() === 502);
$GLOBALS['rep']['FICHIERS /cases/41/attachments'] = [401, null];
$x = post('/dashboard/assistance/piece', ['quoi' => 'demande', 'id' => 41, 'nom' => 'a', 'fichier' => $dataUrl($png)]);
verifie('session expirée : refus du compte du magasin', !$x['ok'] && ($x['refus'] ?? false));
unset($GLOBALS['rep']['FICHIERS /cases/41/attachments']);

echo "\nConsultants et réunions\n";
$x = get('/dashboard/assistance/consultants');
verifie('consultants : avec le compte du magasin, triés, domaines', $x['ok'] && $x['compte'] === 'magasin' && $x['consultants'][0]['nom'] === 'Claire Fontaine' && count($x['domaines']) === 3);
$GLOBALS['jeton'] = null;
$GLOBALS['rep']['COCKPIT /panel/consultants'] = $GLOBALS['rep']['GET /panel/consultants'];
$GLOBALS['rep']['COCKPIT /consultant-memberships/501/area-descriptions'] = $GLOBALS['rep']['GET /consultant-memberships/501/area-descriptions'];
$x = get('/dashboard/assistance/consultants');
verifie('consultants sans le magasin : le compte du cockpit', $x['ok'] && $x['compte'] === 'cockpit' && envoyes() === [] && count(envoyes('cockpit')) === 3);
$GLOBALS['rep']['COCKPIT /panel/shops/3/meetings'] = $ok200(array_merge($reus, [['id' => 4, 'type' => 'group', 'meeting_date' => '2020-01-10', 'meeting_time' => '09:00']]));
$x = get('/dashboard/assistance/reunions');
verifie('réunions : à venir et passées, celles du magasin', $x['ok'] && array_column($x['avenir'], 'id') === [1, 3] && array_column($x['passees'], 'id') === [4] && !str_contains(json_encode($x), 'LEURRE'));
$GLOBALS['rep']['COCKPIT /panel/shops/3/meetings'] = [404, null];
$x = get('/dashboard/assistance/reunions');
verifie('aucune réunion (404) : vide', $x['ok'] && $x['avenir'] === [] && $x['passees'] === []);
$GLOBALS['rep']['COCKPIT /panel/shops/3/meetings'] = [500, null];
verifie('réunions : panne dite', !(get('/dashboard/assistance/reunions')['ok'] ?? true) && http_response_code() === 502);
$GLOBALS['jeton'] = 'j'; $GLOBALS['shopJeton'] = 5;
$x = get('/dashboard/assistance/consultants');
verifie('jeton d’un autre magasin : la lecture passe par le cockpit', $x['ok'] && $x['compte'] === 'cockpit' && envoyes() === []);
$GLOBALS['shopJeton'] = 3;

echo "\nLes routes\n";
verifie('hors du module : null', astRoute('GET', '/dashboard/campagnes/liste') === null);
verifie('route inconnue : 404', isset(get('/dashboard/assistance/tout')['error']) && http_response_code() === 404);
verifie('PUT : 404', isset(astRoute('PUT', '/dashboard/assistance/demande')['error']) && http_response_code() === 404);
$_GET = ['shop' => 'x'];
verifie('magasin invalide refusé', !((astRoute('GET', '/dashboard/assistance/demandes') ?? [])['ok'] ?? false));

echo "\nUne seule voie vers le bureau (le helpdesk)\n";
// Le helpdesk du cockpit en doublure, déclaré ici seulement (pas hissé : les tests du dessus tournent sans lui).
if (true) {
    function hdkEnvoi(string $m, string $route, array $corps): array { $GLOBALS['envois'][] = ['helpdesk', $m, $route, $corps]; $r = $GLOBALS['rep']['HDK ' . $m . ' ' . $route] ?? [false, null]; return $r[0] ? ['ok' => true, 'res' => $r[1]] : ['ok' => false, 'error' => 'refus'] + ($r[2] ?? []); }
    function hdkPreparer(array $b, int $shop, int $titreMax = 190, int $descMax = 8000): array
    {
        $GLOBALS['prep'] = [$b, $shop, $titreMax, $descMax];
        if (count($b['photos']) > 4) { return ['ok' => false, 'error' => 'Quatre photos au plus.']; }
        return ['ok' => true, 'corps' => ['description' => $b['description'] . ($b['urgent'] ? ' — URGENT' : '') . ($b['passage'] ? ' — Passage' : '')],
            'suivi' => ['domaine' => $b['domaine'], 'titre' => $b['titre'], 'description' => $b['description'], 'urgent' => $b['urgent'], 'passage' => $b['passage'], 'liens' => []]];
    }
    function hdkSuivre(array $c, int $shop, array $s, string $par = 'Helpdesk'): array { $GLOBALS['suivi'][] = [$c, $shop, $s, $par]; return ['id' => $c['id'], 'ref' => $c['ref'] !== '' ? $c['ref'] : 'CASE-' . $c['id'], 'sms' => '']; }
    function hdkUrgentes(array $ids): array { return [41 => true]; }
    function hdkEcheances(array $ids): array { return [41 => ['echeance' => '2026-12-09']]; }
    function hdkMissions(array $ids): array { return [40 => [['cloture' => null, 'visiteLe' => '2026-12-11', 'consultant' => 'Claire Fontaine'], ['cloture' => '2026-11-01', 'visiteLe' => '2026-10-30', 'consultant' => 'X']]]; }
}
$GLOBALS['jeton'] = null; $GLOBALS['shopJeton'] = 3; $GLOBALS['suivi'] = [];
$GLOBALS['rep']['COCKPIT /shops/3/cases'] = $ok200([$case(41, 3, 'NEW'), $case(40, 3, 'IN_PROGRESS', ['created_at' => '2026-12-01 08:00:00']), $case(99, 5), $case(39, 3, 'RESOLVED', ['title' => 'Couque', 'created_at' => '2026-11-20 08:00:00'])]);
$x = get('/dashboard/assistance/demandes');
verifie('sans compte du magasin : lu avec le compte du cockpit, GET /shops/3/cases', $x['ok'] && $x['compte'] === 'cockpit' && !$x['magasin'] && envoyes('cockpit')[0][2] === '/shops/3/cases' && envoyes() === []);
verifie('compte du cockpit : la demande d’un autre magasin écartée, ni e-mail', array_column($x['demandes'], 'id') === [41, 40, 39] && $x['total'] === 3 && !str_contains(json_encode($x), 'leurre'));
verifie('compte du cockpit : compteurs par statut', $x['parStatut']['NEW'] === 1 && $x['parStatut']['IN_PROGRESS'] === 1 && $x['parStatut']['RESOLVED'] === 1);
verifie('le suivi du consultant : urgente, réponse prévue, visite ouverte', $x['demandes'][0]['urgent'] && $x['demandes'][0]['echeance'] === '2026-12-09' && $x['demandes'][1]['visite'] === ['le' => '2026-12-11', 'consultant' => 'Claire Fontaine'] && $x['demandes'][2]['visite'] === null);
$x = get('/dashboard/assistance/demandes', ['statut' => 'RESOLVED', 'q' => 'couq']);
verifie('compte du cockpit : filtres appliqués au cockpit', array_column($x['demandes'], 'id') === [39] && $x['total'] === 3);
$GLOBALS['rep']['COCKPIT /shops/3/cases'] = [500, null];
verifie('compte du cockpit muet : 502', !(get('/dashboard/assistance/demandes')['ok'] ?? true) && http_response_code() === 502);

$GLOBALS['rep']['COCKPIT /panel/shops/3/meetings/upcoming'] = $ok200([['id' => 301, 'type' => 'individual', 'id_shop' => 3, 'meeting_date' => '2026-12-10']]);
$GLOBALS['rep']['HDK POST /cases'] = [true, ['success' => true, 'data' => ['id' => 44, 'ref' => 'CASE-44', 'shop_name' => 'Gosselies']]];
$x = post('/dashboard/assistance/demande', ['domaine' => 'sales', 'titre' => 'Vitrine', 'description' => 'En panne', 'contexte' => 'Ctx', 'reunion' => 301, 'urgent' => true, 'passage' => true, 'photos' => ['data:a'], 'shop_id' => 5]);
$h = envoyes('helpdesk');
verifie('sans compte du magasin : la demande part par le helpdesk (compte du cockpit)', $x['ok'] && $x['id'] === 44 && $x['ref'] === 'CASE-44' && $x['compte'] === 'cockpit' && count($h) === 1 && $h[0][2] === '/cases' && envoyes() === []);
verifie('le corps : le magasin de l’écran, le contexte, la réunion, le texte du helpdesk', $h[0][3]['shop_id'] === 3 && $h[0][3]['context'] === 'Ctx' && $h[0][3]['id_meeting'] === 301 && $h[0][3]['description'] === 'En panne — URGENT — Passage');
verifie('le helpdesk prépare : titre 255, description 20 000, photos passées', $GLOBALS['prep'][2] === 255 && $GLOBALS['prep'][3] === 20000 && $GLOBALS['prep'][0]['photos'] === ['data:a'] && $GLOBALS['prep'][1] === 3);
verifie('puis le suivi du consultant (urgent, passage), depuis l’Assistance', count($GLOBALS['suivi']) === 1 && $GLOBALS['suivi'][0][0]['id'] === 44 && $GLOBALS['suivi'][0][1] === 3 && $GLOBALS['suivi'][0][2]['urgent'] && $GLOBALS['suivi'][0][2]['passage'] && $GLOBALS['suivi'][0][3] === 'Assistance');
verifie('le texte dit l’urgence', str_contains($x['texte'], 'urgent'));
$GLOBALS['rep']['HDK POST /cases'] = [false, null];
$GLOBALS['suivi'] = [];
verifie('helpdesk refusé : 502, pas de suivi', !(post('/dashboard/assistance/demande', ['domaine' => 'sales', 'titre' => 'T', 'description' => 'D'])['ok'] ?? true) && http_response_code() === 502 && $GLOBALS['suivi'] === []);
// Compte du cockpit : sans réponse, « issue incertaine » ; un refus en clair, sans « POST /cases » (05/12/2026, audit complet, part 9, B3).
$GLOBALS['rep']['HDK POST /cases'] = [false, null, ['code' => 0, 'motif' => '', 'incertain' => true]];
$x = post('/dashboard/assistance/demande', ['domaine' => 'sales', 'titre' => 'T', 'description' => 'D']);
verifie('compte du cockpit, sans réponse : 504 « issue incertaine », un seul envoi, pas de suivi', !$x['ok'] && ($x['incertain'] ?? false) && http_response_code() === 504
    && str_contains($x['error'], 'issue incertaine') && count(envoyes('helpdesk')) === 1 && $GLOBALS['suivi'] === [], json_encode($x, JSON_UNESCAPED_UNICODE));
$GLOBALS['rep']['HDK POST /cases'] = [false, null, ['code' => 422, 'motif' => 'INVALID_AREA', 'incertain' => false]];
$x = post('/dashboard/assistance/demande', ['domaine' => 'sales', 'titre' => 'T', 'description' => 'D']);
verifie('compte du cockpit, refus : 422 en clair, sans la route', !$x['ok'] && http_response_code() === 422 && $x['error'] === 'TF Buddy refuse la demande (INVALID_AREA).', json_encode($x, JSON_UNESCAPED_UNICODE));
verifie('cinq photos : 422 sans appel', !(post('/dashboard/assistance/demande', ['domaine' => 'sales', 'titre' => 'T', 'description' => 'D', 'photos' => [1, 2, 3, 4, 5]])['ok'] ?? true) && http_response_code() === 422 && $GLOBALS['envois'] === []);

$GLOBALS['jeton'] = 'j'; $GLOBALS['shopJeton'] = 3; $GLOBALS['suivi'] = [];
$GLOBALS['rep']['POST /cases'] = [201, ['success' => true, 'inserted_id' => 45]];
$x = post('/dashboard/assistance/demande', ['domaine' => 'product', 'titre' => 'Couque', 'description' => 'D', 'urgent' => true]);
$m = envoyes();
verifie('avec le compte du magasin : la demande part avec lui, préparée par le helpdesk', $x['ok'] && $x['id'] === 45 && $x['compte'] === 'magasin' && count($m) === 1 && $m[0][3]['description'] === 'D — URGENT' && envoyes('helpdesk') === []);
verifie('avec le compte du magasin : le suivi du consultant aussi', count($GLOBALS['suivi']) === 1 && $GLOBALS['suivi'][0][0]['id'] === 45 && $x['ref'] === 'CASE-45');
$GLOBALS['shopJeton'] = 5; $GLOBALS['suivi'] = [];
verifie('jeton d’un autre magasin : refusé même avec le helpdesk, rien envoyé', (post('/dashboard/assistance/demande', ['domaine' => 'sales', 'titre' => 'T', 'description' => 'D'])['refus'] ?? false) && $GLOBALS['envois'] === [] && $GLOBALS['suivi'] === []);
verifie('jeton d’un autre magasin : la liste refusée, pas de repli sur le cockpit', (get('/dashboard/assistance/demandes')['refus'] ?? false) && $GLOBALS['envois'] === []);
$GLOBALS['shopJeton'] = 3;

// --- 04/12/2026, audit de reprise F : les fichiers du panel (gênant 8) et la base de connaissance (gênant 5) ----------
echo "\nLes fichiers Word, Excel, texte et ZIP (gênant 8)\n";
$u16 = static fn (string $t): string => implode("\0", str_split($t)) . "\0";
$ole = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" . str_repeat("\0", 40);
$zip = static fn (string ...$noms): string => "PK\x03\x04" . str_repeat("\0", 26) . implode("\0", $noms);
verifie('doc (OLE + WordDocument) admis', astFichier($dataUrl($ole . $u16('WordDocument')), 'note.doc')[1] === 'application/msword');
verifie('xls (OLE + Workbook) admis', astFichier($dataUrl($ole . $u16('Workbook')), 'stock.xls')[1] === 'application/vnd.ms-excel');
verifie('doc avec macros (_VBA_PROJECT) refusé', astFichier($dataUrl($ole . $u16('WordDocument') . $u16('_VBA_PROJECT')), 'a.doc')[0] === null);
verifie('xls avec macros (Macros) refusé', astFichier($dataUrl($ole . $u16('Workbook') . $u16('Macros')), 'a.xls')[0] === null);
verifie('OLE sans flux connu refusé', astFichier($dataUrl($ole . 'rien'), 'a.doc')[0] === null);
verifie('docx (word/document.xml) admis', astFichier($dataUrl($zip('[Content_Types].xml', 'word/document.xml')), 'lettre.docx')[1] === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
verifie('xlsx (xl/workbook.xml) admis', astFichier($dataUrl($zip('xl/workbook.xml')), 'tableau.xlsx')[1] === 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
verifie('xlsm (vbaProject.bin) refusé, même nommé .xlsx', astFichier($dataUrl($zip('xl/workbook.xml', 'xl/vbaProject.bin')), 'a.xlsx')[0] === null);
verifie('ZIP admis', astFichier($dataUrl($zip('photos/a.jpg')), 'photos.zip')[1] === 'application/zip');
verifie('texte UTF-8 sous .txt admis', astFichier($dataUrl("Bonjour,\r\nle four 2 chauffe mal.\tMerci"), 'note.txt')[1] === 'text/plain');
verifie('texte sans .txt refusé (le nom ne fait jamais accepter seul, mais le texte le demande)', astFichier($dataUrl('Bonjour'), 'note')[0] === null);
verifie('texte balisé (HTML) sous .txt refusé', astFichier($dataUrl("  <html><script>alert(1)</script>"), 'a.txt')[0] === null);
verifie('texte avec octet de contrôle refusé', astFichier($dataUrl("abc\x01def"), 'a.txt')[0] === null);
verifie('texte en Latin-1 invalide refusé', astFichier($dataUrl("caf\xE9"), 'a.txt')[0] === null);
verifie('le nom .txt ne fait pas passer un exécutable', astFichier($dataUrl("MZ\x90\0\x03\0\0\0"), 'a.txt')[0] === null);
verifie('message du refus : les formats admis', str_contains((string) astFichier($dataUrl('MZ'), 'a.exe')[1], 'Word, Excel, texte ou ZIP'));
verifie('la taille reste bornée (6 Mo)', str_contains((string) astFichier($dataUrl($zip('a') . str_repeat('a', AST_FICHIER_MAX)), 'a.zip')[1], 'lourd'));
// Une demande au réseau : la liste du panel, images, PDF et MP4 (audit fonctionnel du 04/12/2026, 7, Différent 6).
verifie('au réseau : Word, Excel, texte et ZIP refusés ; le message dit la liste du panel', astFichier($dataUrl($zip('word/document.xml')), 'a.docx', 'reseau')[0] === null
    && astFichier($dataUrl($zip('photos/a.jpg')), 'a.zip', 'reseau')[0] === null && astFichier($dataUrl('Bonjour'), 'a.txt', 'reseau')[0] === null
    && str_contains((string) astFichier($dataUrl($ole . $u16('Workbook')), 'a.xls', 'reseau')[1], 'JPEG, PNG, GIF, WebP, PDF ou MP4'));
verifie('au réseau : images, PDF et MP4 admis', astFichier($dataUrl('%PDF-1.4 x'), 'a', 'reseau')[1] === 'application/pdf' && astFichier($dataUrl("\0\0\0\x18ftypmp42"), 'v', 'reseau')[1] === 'video/mp4'
    && astFichier($dataUrl("\xFF\xD8\xFF\xE0x"), 'a.jpg', 'reseau')[1] === 'image/jpeg');
$x = post('/dashboard/assistance/piece', ['quoi' => 'reseau', 'id' => 71, 'nom' => 'a.docx', 'fichier' => $dataUrl($zip('word/document.xml'))]);
verifie('au réseau : un .docx refusé (422) avant toute lecture, rien n’est envoyé', !$x['ok'] && http_response_code() === 422 && $GLOBALS['envois'] === [] && str_contains($x['error'] ?? '', 'réseau'), json_encode($x));
$x = post('/dashboard/assistance/piece', ['quoi' => 'demande', 'id' => 41, 'nom' => 'a.docx', 'fichier' => $dataUrl($zip('word/document.xml'))]);
verifie('aux consultants : le même .docx reste admis', $x['ok'] ?? false, json_encode($x));

echo "\nLa base de connaissance (gênant 5)\n";
$auj = date('Y-m-d');
$jour = static fn (int $n): string => date('Y-m-d', strtotime(($n >= 0 ? '+' : '') . $n . ' days')) . ' 08:00:00';
$mag = static fn (int ...$ids): array => array_map(static fn ($i) => ['id' => $i, 'name' => 'M' . $i, 'representative_name' => 'leurre.rep', 'phone' => '+32 470 00 00 00', 'email' => 'leurre.magasin@exemple.be'], $ids);
$res = static fn (int $id, array $plus = []) => $plus + ['id' => $id, 'title' => 'Ressource ' . $id, 'slug' => 's' . $id, 'summary' => 'Résumé ' . $id, 'url' => 'https://aide.exemple.be/' . $id,
    'id_category' => 1, 'status' => 'published', 'publish_at' => $jour(-10), 'expires_at' => null, 'created_by' => 12, 'ulid_str' => 'leurre-ulid', 'shops' => $mag(3), 'category_name' => 'Caisse'];
$GLOBALS['jeton'] = 'j'; $GLOBALS['shopJeton'] = 3;
$GLOBALS['rep']['GET /knowledge-base/categories'] = $ok200([['id' => 1, 'name' => 'Caisse et application'], ['id' => 2, 'name' => 'Hygiène'], ['id' => 0, 'name' => 'x']]);
$GLOBALS['rep']['GET /shops/3/knowledge-base/resources'] = $ok200([
    $res(11), $res(12, ['id_category' => 2, 'expires_at' => $jour(3)]), $res(13, ['id_category' => 9, 'category_name' => 'Vente', 'url' => 'http://aide.exemple.be/13']),
    $res(14, ['url' => 'javascript:alert(1)', 'shops' => []]),
    $res(90, ['expires_at' => $jour(-1)]), $res(91, ['publish_at' => $jour(2)]), $res(92, ['status' => 'draft']), $res(93, ['shops' => $mag(5, 7)]),
    $res(94, ['url' => 'https://cockpit.exemple.be/formation/catalogue/#/videos/v/x']), $res(95, ['url' => 'https://cockpit.exemple.be/dashboard/videos/caisse.mp4']),
    $res(11), $res(0), $res(96, ['title' => '']),
]);
$x = get('/dashboard/assistance/savoir');
$ids = array_column($x['ressources'] ?? [], 'id');
verifie('savoir : lu avec le compte du magasin', ($x['ok'] ?? false) && $x['compte'] === 'magasin' && envoyes()[0][2] === '/shops/3/knowledge-base/resources' && envoyes('cockpit') === []);
verifie('savoir : publiées, parues, pas expirées, du magasin (une fois chacune)', $ids === [11, 13, 14, 12] || (count($ids) === 4 && !array_diff([11, 12, 13, 14], $ids)), json_encode($ids));
verifie('savoir : expirée, à venir, brouillon, autre magasin, vides écartés et comptés', $x['ecartees'] === 6, (string) ($x['ecartees'] ?? ''));
verifie('savoir : médiathèque de Se former pas répétée, comptée', $x['dansSeFormer'] === 2 && !in_array(94, $ids, true) && !in_array(95, $ids, true));
$par = array_column($x['ressources'], null, 'id');
verifie('savoir : https seulement (http et javascript: → sans lien)', $par[11]['url'] === 'https://aide.exemple.be/11' && $par[13]['url'] === '' && $par[14]['url'] === '');
verifie('savoir : la catégorie par son nom de TF Buddy, sinon category_name', $par[12]['categorie'] === 'Hygiène' && $par[11]['categorie'] === 'Caisse et application' && $par[13]['categorie'] === 'Vente');
verifie('savoir : la date de fin dite', $par[12]['au'] === substr($jour(3), 0, 10) && $par[11]['au'] === null);
verifie('savoir : liste blanche des champs', array_keys($par[11]) === ['id', 'titre', 'resume', 'categorieId', 'categorie', 'du', 'au', 'url']);
verifie('savoir : ni magasins affectés, ni e-mail, ni téléphone, ni ulid', !preg_match('/leurre|shops|email|phone|ulid|\+32/i', json_encode($x)));
verifie('savoir : les catégories qui ont une ressource, comptées', $x['categories'] === [['nom' => 'Caisse et application', 'n' => 2], ['nom' => 'Hygiène', 'n' => 1], ['nom' => 'Vente', 'n' => 1]], json_encode($x['categories']));
$GLOBALS['jeton'] = null;
$GLOBALS['rep']['COCKPIT /shops/3/knowledge-base/resources'] = $ok200([$res(11)]);
$GLOBALS['rep']['COCKPIT /knowledge-base/categories'] = $ok200([]);
$x = get('/dashboard/assistance/savoir');
verifie('savoir sans compte du magasin : lu avec celui du cockpit, en lecture seule', ($x['ok'] ?? false) && $x['compte'] === 'cockpit' && array_column($x['ressources'], 'id') === [11] && $x['ressources'][0]['categorie'] === 'Caisse' && envoyes() === []);
$GLOBALS['jeton'] = 'j'; $GLOBALS['shopJeton'] = 5;
$x = get('/dashboard/assistance/savoir');
verifie('savoir avec le jeton d’un autre magasin : ce jeton n’est pas utilisé (cockpit)', ($x['ok'] ?? false) && $x['compte'] === 'cockpit' && envoyes() === []);
$GLOBALS['shopJeton'] = 3;
$GLOBALS['rep']['GET /shops/3/knowledge-base/resources'] = [404, ['description' => 'NOT_FOUND']];
$x = get('/dashboard/assistance/savoir');
verifie('savoir : 404 de TF Buddy → base vide, pas une erreur', ($x['ok'] ?? false) && $x['ressources'] === []);
$GLOBALS['rep']['GET /shops/3/knowledge-base/resources'] = [500, null];
$x = get('/dashboard/assistance/savoir');
verifie('savoir : TF Buddy en panne → 502 dit', !($x['ok'] ?? true) && http_response_code() === 502 && str_contains($x['error'] ?? '', 'base de connaissance'));
$x = post('/dashboard/assistance/savoir', []);
verifie('savoir : rien ne s’écrit (POST inconnu)', http_response_code() === 404 && envoyes() === []);

echo "\nL'écran (05/12/2026, audit complet, part 9, D4 et D8 ; lecture du code)\n";
$js = (string) file_get_contents(__DIR__ . '/../public/dashboard/assistance.js');
$css = (string) file_get_contents(__DIR__ . '/../public/dashboard/assistance.css');
verifie('D4 : « En cours » et la reprise à la visite sans le bleu hors jetons', !str_contains($js, 'cai-bleu'));
verifie('D8 : graisses 400 et 700 seulement', !preg_match('/font-weight:\s*[56]00/', $css));

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
