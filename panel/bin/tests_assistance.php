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
function tfbmCharge(string $j): ?array { return $GLOBALS['shopJeton'] === null ? ['id_owner' => 57] : ['id_owner' => 57, 'shop' => $GLOBALS['shopJeton']]; }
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
$e = envoyes();
verifie('envoi : créée, id rendu', $x['ok'] && $x['id'] === 42);
verifie('envoi : le magasin de l’écran part, pas celui du corps', $e[0][1] === 'POST' && $e[0][2] === '/cases' && $e[0][3]['shop_id'] === 3 && $e[0][3]['area_key'] === 'product');
verifie('envoi : sujet manquant refusé sans appel', !(post('/dashboard/assistance/demande', ['titre' => 'T', 'description' => 'D'])['ok'] ?? true) && http_response_code() === 422 && $GLOBALS['envois'] === []);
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

echo "\n$ok ok, $ko KO\n";
exit($ko > 0 ? 1 : 0);
