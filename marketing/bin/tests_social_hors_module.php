#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Tests de POST /integration/social/publications-retirees (marketing/src/social_hors_module.php) — sans base, sans
 * réseau, sans SMTP ni IA : le fil, l'envoi et Trooper sont des doublures.
 *
 *   php marketing/bin/tests_social_hors_module.php
 *
 * On vérifie : la route n'est ouverte au jeton de service qu'en POST et pour elle seule ; l'aperçu n'écrit ni
 * n'envoie rien ; un retrait écrit UNE entrée au fil (étiquettes, capture, auteur), puis l'e-mail au franchisé avec le
 * consultant en copie, puis complète l'entrée ; un second appel pour la même publication ne refait rien ; la langue
 * de la boutique ; le texte fixe quand l'IA se tait ; le texte de l'IA quand il tient dans le cadre.
 */

// --- doublures ------------------------------------------------------------------------------
final class Db
{
    public static array $fil = [];
    public static function config(): array { return []; }
    public static function rows(string $sql, array $a = []): array { return []; }
    public static function row(string $sql, array $a = []): ?array
    {
        if (str_contains($sql, 'FROM con_fil_entree')) {
            foreach (self::$fil as $id => $e) { if ($e['shop'] === $a[0] && $e['auteur'] === $a[1] && str_ends_with($e['texte'], substr($a[2], 1))) { return ['id' => $id]; } }
        }
        return null;
    }
    public static function exec(string $sql, array $a = []): int
    {
        if (str_starts_with($sql, 'UPDATE con_fil_entree SET texte')) { self::$fil[$a[2]]['texte'] = $a[0]; }
        return 1;
    }
}
final class Smtp
{
    public static ?string $lastError = null;
    public static bool $pret = true;
    public static array $envois = [];
    public static function config(): array { return ['expediteur' => 'L’Atelier By <bonjour@atelierby.be>']; }
    public static function configured(): bool { return self::$pret; }
    public static function envoyer(string $a, string $sujet, string $html, array $pieces = [], string $exp = '', array $copies = []): bool
    {
        self::$envois[] = compact('a', 'sujet', 'html', 'exp', 'copies');
        return true;
    }
}
final class Anthropic
{
    public static ?array $reponse = null;
    public static array $demandes = [];
    public static function configured(): bool { return self::$reponse !== null; }
    public static function json(string $system, string $texte, array $schema, int $max = 4000, ?string $m = null, int $d = 90): array
    {
        self::$demandes[] = $texte;
        return ['json' => self::$reponse, 'erreur' => null];
    }
}
$GLOBALS['corps'] = [];
function body(): array { return $GLOBALS['corps']; }
function journalAdd(string $a, string $b, string $c, string $d): void {}
function filTables(): void {}
function filMagasinConnu(string $s): bool { return in_array($s, ['4', '5'], true); }
function filDateHeure(mixed $s): ?string { $t = is_string($s) ? strtotime($s) : false; return $t ? date('Y-m-d H:i:00', $t) : null; }
function wr_fil_entree_creer(?array $b = null): array
{
    $id = count(Db::$fil) + 1;
    Db::$fil[$id] = ['shop' => $b['shop'], 'texte' => $b['texte'], 'tags' => $b['tags'], 'type' => $b['type'], 'auteur' => $b['auteur'], 'pieces' => $b['pieces'] ?? [], 'le' => $b['le']];
    return ['ok' => true, 'entree' => ['id' => $id]];
}
function viMagasins(): array
{
    return ['4' => ['id' => '4', 'nom' => 'Atelier by Gosselies', 'court' => 'Gosselies', 'fr' => 'Julie Martin'],
        '5' => ['id' => '5', 'nom' => 'Atelier by Halle', 'court' => 'Halle', 'fr' => 'Nathan Charlot']];
}
function suMagasinRegle(string $s): array
{
    return $s === '4' ? ['email' => 'gerant.gosselies@exemple.be', 'langue' => 'fr', 'responsable' => 'c1', 'responsableNom' => 'Pierre']
        : ['email' => 'halle@exemple.be', 'langue' => 'nl', 'responsable' => '', 'responsableNom' => ''];
}
function suPersonneEmail(string $id): ?string { return $id === 'c1' ? 'pierre@exemple.be' : null; }

require __DIR__ . '/../../shared/src/doc.php';
require __DIR__ . '/../../shared/src/erp_cles.php';
require __DIR__ . '/../src/social_hors_module.php';

$ok = 0; $ko = 0;
$eq = static function (string $nom, mixed $attendu, mixed $obtenu) use (&$ok, &$ko): void {
    if ($attendu === $obtenu) { $ok++; echo "  ok   $nom\n"; } else { $ko++; echo "  ÉCHEC $nom — attendu " . json_encode($attendu, JSON_UNESCAPED_UNICODE) . ', obtenu ' . json_encode($obtenu, JSON_UNESCAPED_UNICODE) . "\n"; }
};
$png = 'data:image/png;base64,' . base64_encode((string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
$appel = static function (array $b): array { $GLOBALS['corps'] = $b; return ep_shm_publication_retiree(); };
$base = ['ref' => '111_9001', 'shop' => '4', 'boutique' => 'Gosselies', 'langue' => 'fr', 'canal' => 'facebook', 'type' => 'Photo',
    'texte' => "-20 % sur toutes les tartes ce week-end !! Venez nombreux", 'permalink' => 'https://www.facebook.com/111_9001',
    'publieLe' => '2026-12-09 08:14:00', 'retireLe' => '2026-12-10 08:14:00', 'capture' => $png, 'retraitsAnnee' => 3,
    'lienRepublier' => 'https://atelierby.be/marketing/franchise/publier'];

echo "Route d'intégration\n";
$eq('POST de la route : ouverte au jeton de service', true, erpRouteIntegration('POST', '/integration/social/publications-retirees'));
$eq('une autre écriture : fermée', false, erpRouteIntegration('POST', '/fil/entrees'));
$eq('la même adresse en GET : fermée', false, erpRouteIntegration('GET', '/integration/social/publications-retirees'));
$eq('les lectures d’avant restent ouvertes', true, erpRouteIntegration('GET', '/stores'));
$eq('shmRoute ne prend que sa route', null, shmRoute('GET', '/integration/social/publications-retirees'));

echo "Aperçu : rien d'écrit, rien d'envoyé\n";
$r = $appel($base + ['apercu' => true]);
$eq('aperçu : ok', true, $r['ok'] ?? null);
$eq('aperçu : aucune entrée au fil', 0, count(Db::$fil));
$eq('aperçu : aucun e-mail', 0, count(Smtp::$envois));
$eq('aperçu : le franchisé en destinataire, le consultant en copie', [['gerant.gosselies@exemple.be'], ['pierre@exemple.be']], [$r['email']['a'], $r['email']['copie']]);
$eq('aperçu : texte fixe (IA muette), en français', [false, 'fr', 'Votre publication du 09/12 a été retirée de la Page'], [$r['email']['ia'], $r['email']['langue'], $r['email']['sujet']]);
$eq('aperçu : bonjour au prénom, bouton Republier avec Trooper, signature Trooper', true,
    str_contains($r['email']['html'], 'Bonjour Julie,') && str_contains($r['email']['html'], 'Republier avec Trooper') && str_contains($r['email']['html'], '>Trooper<'));
$eq('aperçu : la capture dans l’e-mail', true, str_contains($r['email']['html'], 'data:image/png;base64,'));

echo "Retrait : le fil, puis l'e-mail\n";
$r = $appel($base);
$e = Db::$fil[1] ?? [];
$eq('une entrée au fil', 1, count(Db::$fil));
$eq('étiquettes Mauvaise com + Communication, capture, Trooper', [['mauvaisecom', 'communication'], 'capture', 'Trooper (automatique)', 'capture'],
    [$e['tags'] ?? null, $e['type'] ?? null, $e['auteur'] ?? null, $e['pieces'][0]['genre'] ?? null]);
$eq('datée du retrait', '2026-12-10 08:14:00', $e['le'] ?? null);
$eq('un e-mail, au franchisé, consultant en copie, de la part de Trooper', [1, 'gerant.gosselies@exemple.be', ['pierre@exemple.be'], 'Trooper · L’Atelier By <bonjour@atelierby.be>'],
    [count(Smtp::$envois), Smtp::$envois[0]['a'] ?? null, Smtp::$envois[0]['copies'] ?? null, Smtp::$envois[0]['exp'] ?? null]);
$eq('l’entrée complétée : e-mail envoyé, 3e retrait, référence', true,
    str_contains($e['texte'], '✉ E-mail de Trooper envoyé à gerant.gosselies@exemple.be · copie : pierre@exemple.be') && str_contains($e['texte'], '3e retrait cette année.')
    && str_ends_with($e['texte'], 'Réf. Meta : 111_9001') && str_contains($e['texte'], '« -20 % sur toutes les tartes'));
$eq('réponse : ok, e-mail envoyé', [true, true], [$r['ok'], $r['email']['envoye']]);

echo "Idempotence\n";
$r = $appel($base);
$eq('un second appel : déjà noté, rien de plus', [true, 1, 1], [$r['deja'] ?? false, count(Db::$fil), count(Smtp::$envois)]);

echo "Néerlandais, IA, refus\n";
Anthropic::$reponse = ['sujet' => 'Uw bericht van 09/12 is verwijderd', 'salutation' => 'Dag Nathan,', 'intro' => 'We hebben uw bericht verwijderd.',
    'explication' => 'Alles gaat via Social.', 'conclusion' => 'Ik help u graag opnieuw. Uw consultant staat in kopie.'];
$r = $appel(['ref' => '222_7001', 'shop' => '5', 'canal' => 'instagram', 'capture' => ''] + $base);
$eq('Halle : en néerlandais, écrit par l’IA, sans consultant à mettre en copie', ['nl', true, [], 'Uw bericht van 09/12 is verwijderd'],
    [$r['email']['langue'], $r['email']['ia'], $r['email']['copie'], $r['email']['sujet']]);
$eq('l’IA ne reçoit que des faits (ni texte ni lien de la publication)', true, !str_contains(end(Anthropic::$demandes), 'tartes') && str_contains(end(Anthropic::$demandes), 'Boutique : Gosselies'));
$eq('le bouton en néerlandais ; sans capture : une note', [true, 'note'], [str_contains(Smtp::$envois[1]['html'], 'Opnieuw publiceren met Trooper'), Db::$fil[2]['type']]);
Anthropic::$reponse = ['sujet' => str_repeat('x', 200), 'salutation' => 'a', 'intro' => 'b', 'explication' => 'c', 'conclusion' => 'd'];
$r = $appel(['ref' => '111_9002', 'apercu' => true] + $base);
$eq('une réponse de l’IA hors cadre : le texte fixe', false, $r['email']['ia']);
Anthropic::$reponse = null;
Smtp::$pret = false;
$r = $appel(['ref' => '111_9003'] + $base);
$eq('SMTP absent : l’entrée est écrite, l’e-mail est dit non envoyé', [true, false, true], [$r['ok'], $r['email']['envoye'], str_contains(Db::$fil[3]['texte'], '✉ E-mail non envoyé : SMTP non configuré')]);
$r = $appel(['shop' => '99'] + $base);
$eq('magasin inconnu : refusé, rien d’écrit', [false, 3], [$r['ok'], count(Db::$fil)]);
$r = $appel(['ref' => "x'; DROP"] + $base);
$eq('référence illisible : refusée', false, $r['ok']);

echo "\n$ok ok, $ko échec(s)\n";
exit($ko > 0 ? 1 : 0);
