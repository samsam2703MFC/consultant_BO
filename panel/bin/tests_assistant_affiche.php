#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() de la route, sans en-têtes déjà partis

/**
 * Tests des affiches du community manager (src/assistant_affiche.php, 10/12/2026) — sans base, sans réseau.
 *
 *   php panel/bin/tests_assistant_affiche.php
 *
 * Une fausse table des questions gardées (avec les colonnes `affiche`, `affiche_le`) et un faux Troop. On vérifie : le
 * champ `affiche` du modèle n'est annoncé que pour le community manager ; la route relit la question GARDÉE du magasin
 * (jamais un texte du navigateur), part chez Troop par l'op `affiche`, garde l'affiche et ne la refait pas ; deux
 * demandes à la fois : une seule part ; un refus libère la réservation ; le 402 revient avec le budget ; le fichier est
 * celui de l'affiche gardée, contrôlé dans ses octets.
 */
final class Db
{
    public static array $q = [];
    public static array $sql = [];
    public static function rows(string $sql, array $a = []): array { return str_contains($sql, "LIKE 'affiche'") ? [['Field' => 'affiche']] : []; }
    public static function row(string $sql, array $a = []): ?array
    {
        if (str_contains($sql, 'FROM panel_aia_question')) { $l = self::$q[$a[0]] ?? null; return $l !== null && (int) $l['shop_id'] === (int) $a[1] ? $l : null; }
        return null;
    }
    public static function exec(string $sql, array $a = []): int
    {
        self::$sql[] = $sql;
        if (!str_starts_with($sql, 'UPDATE panel_aia_question')) { return 0; }
        if (str_contains($sql, 'affiche IS NULL')) {   // la réservation
            [$val, $id, $shop, $enCours] = $a;
            $l = self::$q[$id] ?? null;
            if ($l === null || (int) $l['shop_id'] !== $shop) { return 0; }
            $libre = ($l['affiche'] ?? null) === null || $l['affiche'] === '' || ($l['affiche'] === $enCours && ($l['vieux'] ?? false));
            if (!$libre) { return 0; }
            self::$q[$id]['affiche'] = $val; self::$q[$id]['vieux'] = false;
            return 1;
        }
        if (str_contains($sql, 'SET affiche = NULL')) {   // la libération
            [$id, $shop, $enCours] = $a;
            if ((self::$q[$id]['affiche'] ?? null) === $enCours) { self::$q[$id]['affiche'] = null; return 1; }
            return 0;
        }
        [$val, $id] = $a;   // l'affiche gardée
        self::$q[$id]['affiche'] = $val;
        return 1;
    }
}
final class PanelApi { public static function configured(): bool { return false; } public static function get(string $p): mixed { return null; } }
final class Anthropic { public static function config(): array { return ['cle' => '', 'espace' => '']; } public static function configured(): bool { return false; } }
function setting(string $k, mixed $d = null): mixed { return $k === 'assistantSel' ? str_repeat('a', 32) : $d; }
$BODY = [];
function body(): array { global $BODY; return $BODY; }
function ep_stores(): array { return [['id' => '2', 'nom' => 'Atelier by Berlo - Corbais', 'status' => 'Ouvert'], ['id' => '7', 'nom' => 'Atelier by - Wavre', 'status' => 'Ouvert']]; }
$JOURNAL = [];
function journalAdd(string $a, string $b, mixed $c, string $t): void { global $JOURNAL; $JOURNAL[] = $t; }

require __DIR__ . '/../../shared/src/erp_cles.php';
require __DIR__ . '/../src/assistant_magasin.php';
require __DIR__ . '/../src/assistant_voix.php';
require __DIR__ . '/../src/assistant_affiche.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function question(int $id, int $shop, ?array $affiche, string $coach = 'community-manager'): void
{
    $rep = ['titre' => 'Affiche', 'resume' => 'Je la compose.', 'affiche' => $affiche ?? ['format' => 'aucune', 'demande' => '']];
    Db::$q[$id] = ['id' => $id, 'shop_id' => $shop, 'coach' => agtCleGardee($coach), 'question' => 'Fais-moi une affiche', 'reponse' => json_encode($rep, JSON_UNESCAPED_UNICODE),
        'affiche' => null, 'affiche_le' => null];
}
const BUDGET = ['mois' => '2026-12', 'budget' => 500, 'depense' => 130, 'pct' => 26, 'epuise' => false];
const RENDUE = ['id' => 41, 'titre' => 'Nos bûches de Noël', 'phrase' => 'Commandez avant le 22.', 'format' => 'a1',
    'formats' => ['a4' => ['nom' => 'A4', 'taille' => '210 × 297 mm', 'ko' => 80], 'a3' => ['nom' => 'A3', 'taille' => '297 × 420 mm', 'ko' => 82], 'a1' => ['nom' => 'A1', 'taille' => '594 × 841 mm', 'ko' => 90]],
    'apercu' => ['l' => 620, 'h' => 877], 'budget' => BUDGET, 'conversation' => 9, 'pirate' => 'x'];
/** Un faux Troop : [code, json] pour l'op affiche ; il garde les demandes reçues. */
function troop(int $code, ?array $json, array &$recu): callable
{
    return static function (array $corps, int $delai = 5) use ($code, $json, &$recu): array {
        $recu[] = $corps + ['_delai' => $delai];
        if ($corps['op'] === 'budget') { return [200, ['budget' => ['epuise' => true, 'depense' => 500] + BUDGET]]; }
        if ($corps['op'] === 'affiche_fichier') {
            return $corps['f'] === 'pdf' ? [200, ['nom' => 'Nos-buches-de-Noel-A1.pdf', 'type' => 'application/pdf', 'octets' => base64_encode("%PDF-1.5\nfaux")]]
                : [200, ['nom' => 'Nos-buches-de-Noel.png', 'type' => 'image/png', 'octets' => base64_encode("\x89PNG\r\n\x1a\nfaux")]];
        }
        return [$code, $json];
    };
}

echo "Ce que le modèle annonce\n";
verifie('une affiche A1 demandée par le community manager est annoncée', agaAnnonce(['affiche' => ['format' => 'A1', 'demande' => '  Les bûches  de Noël ']], ['id' => 'community-manager']) === ['format' => 'a1', 'demande' => 'Les bûches de Noël']);
verifie('« aucune » ou une demande vide : rien', agaAnnonce(['affiche' => ['format' => 'aucune', 'demande' => 'x']], ['id' => 'community-manager']) === null
    && agaAnnonce(['affiche' => ['format' => 'a4', 'demande' => ' ']], ['id' => 'community-manager']) === null && agaAnnonce([], ['id' => 'community-manager']) === null);
verifie('un format inconnu (a0, a5) : rien', agaAnnonce(['affiche' => ['format' => 'a0', 'demande' => 'x']], ['id' => 'community-manager']) === null);
verifie('un autre agent ne fait pas d’affiche, même si le modèle en demande une', agaAnnonce(['affiche' => ['format' => 'a1', 'demande' => 'x']], ['id' => 'acheteur']) === null);

echo "Composer l'affiche\n";
question(10, 2, ['format' => 'a1', 'demande' => 'Les bûches de Noël, commandes jusqu’au 22']);
$recu = []; $BODY = ['shop' => 2, 'question' => 10, 'demande' => 'Texte pirate du navigateur', 'format' => 'a4'];
http_response_code(200);
$r = wr_assistant_affiche(troop(200, RENDUE, $recu));
$a = $recu[0] ?? [];
verifie('Troop reçoit la demande GARDÉE et le format gardé, jamais ceux du navigateur', ($a['op'] ?? '') === 'affiche' && $a['demande'] === 'Les bûches de Noël, commandes jusqu’au 22' && $a['format'] === 'a1', json_encode($a, JSON_UNESCAPED_UNICODE));
verifie('… avec le client et la boutique (numéro, nom, ville), et le temps de composer', $a['client'] === AGT_CLIENT && $a['boutique'] === ['id' => '2', 'nom' => 'Atelier by Berlo - Corbais', 'ville' => 'Corbais'] && $a['_delai'] === AGA_DELAI);
verifie('l’écran reçoit l’affiche : titre, phrase, format, trois PDF, aperçu, la question ; ni le numéro chez Troop ni un champ inconnu',
    http_response_code() === 200 && ($r['affiche']['question'] ?? 0) === 10 && $r['affiche']['titre'] === 'Nos bûches de Noël' && $r['affiche']['format'] === 'a1'
    && array_keys($r['affiche']['formats']) === ['a4', 'a3', 'a1'] && $r['affiche']['apercu'] === ['l' => 620, 'h' => 877] && !isset($r['affiche']['id']) && !isset($r['affiche']['pirate']), json_encode($r, JSON_UNESCAPED_UNICODE));
verifie('… et le budget du mois, à jour', ($r['budget']['depense'] ?? null) === 130.0 && ($r['budget']['reste'] ?? null) === 370.0);
verifie('l’affiche est gardée avec sa question (son numéro chez Troop compris), et le journal le dit', json_decode((string) Db::$q[10]['affiche'], true)['id'] === 41 && str_contains(implode(' ', $JOURNAL), 'affiche A1 composée'));

$recu = [];
$r2 = wr_assistant_affiche(troop(200, RENDUE, $recu));
verifie('une seconde demande rend la même affiche, sans repasser par Troop (elle n’est pas payée deux fois)', $recu === [] && ($r2['deja'] ?? false) === true && $r2['affiche']['titre'] === 'Nos bûches de Noël');

echo "Les refus\n";
question(11, 7, ['format' => 'a4', 'demande' => 'Galettes']);
$recu = []; $BODY = ['shop' => 2, 'question' => 11];
$r = wr_assistant_affiche(troop(200, RENDUE, $recu));
verifie('la question d’un autre magasin : 404, rien ne part', http_response_code() === 404 && $recu === []);
question(12, 2, ['format' => 'a4', 'demande' => 'Galettes'], 'acheteur');
$BODY = ['shop' => 2, 'question' => 12];
$r = wr_assistant_affiche(troop(200, RENDUE, $recu));
verifie('une question gardée sous un autre agent : 404, rien ne part', http_response_code() === 404 && $recu === []);
question(13, 2, null);
$BODY = ['shop' => 2, 'question' => 13];
$r = wr_assistant_affiche(troop(200, RENDUE, $recu));
verifie('une question sans affiche demandée : 404', http_response_code() === 404 && $recu === []);
$BODY = ['shop' => 'deux', 'question' => 13];
$r = wr_assistant_affiche(troop(200, RENDUE, $recu));
verifie('un magasin illisible : 422', http_response_code() === 422 && $recu === []);

question(14, 2, ['format' => 'a3', 'demande' => 'Pains spéciaux']);
Db::$q[14]['affiche'] = AGA_EN_COURS;
$BODY = ['shop' => 2, 'question' => 14];
$r = wr_assistant_affiche(troop(200, RENDUE, $recu));
verifie('déjà en composition (deux clics, deux onglets) : 409, une seule part', http_response_code() === 409 && ($r['enCours'] ?? false) === true && $recu === []);
Db::$q[14]['vieux'] = true; http_response_code(200);
$r = wr_assistant_affiche(troop(200, RENDUE, $recu));
verifie('une composition perdue depuis plus de six minutes se reprend', http_response_code() === 200 && count($recu) === 1 && isset($r['affiche']), http_response_code() . ' ' . count($recu) . ' ' . json_encode($r, JSON_UNESCAPED_UNICODE));

question(15, 2, ['format' => 'a4', 'demande' => 'Galettes']);
$recu = []; $BODY = ['shop' => 2, 'question' => 15];
$r = wr_assistant_affiche(troop(402, ['erreur' => 'budget épuisé', 'type' => 'budget'], $recu));
verifie('budget épuisé : 402 avec le budget relu, et la question libérée pour le mois prochain', http_response_code() === 402 && ($r['budget']['epuise'] ?? null) === true && Db::$q[15]['affiche'] === null, json_encode($r, JSON_UNESCAPED_UNICODE));
$r = wr_assistant_affiche(troop(502, ['erreur' => 'Troop n’a pas rendu d’affiche conforme après 3 essais.'], $recu));
verifie('Troop refuse (vérification) : 502 et sa raison, la question libérée', http_response_code() === 502 && str_contains($r['error'], '3 essais') && Db::$q[15]['affiche'] === null);
$r = wr_assistant_affiche(static function (): array { throw new RuntimeException('délai'); });
verifie('Troop muet : 503, la question libérée', http_response_code() === 503 && Db::$q[15]['affiche'] === null);
$r = wr_assistant_affiche(troop(200, ['titre' => 'sans numéro'], $recu));
verifie('une réponse illisible : 502, rien n’est gardé', http_response_code() === 502 && Db::$q[15]['affiche'] === null);

echo "Le fichier\n";
$recu = [];
[$c, $t, $n, $o] = agaFichier(2, 10, 'pdf', 'a3', troop(200, null, $recu));
verifie('le PDF A3 de l’affiche gardée : demandé à Troop par son numéro gardé, jamais un numéro du navigateur', $c === 200 && $t === 'application/pdf' && str_starts_with($o, '%PDF')
    && ($recu[0]['op'] ?? '') === 'affiche_fichier' && $recu[0]['id'] === 41 && $recu[0]['format'] === 'a3' && $recu[0]['boutique']['id'] === '2', json_encode($recu, JSON_UNESCAPED_UNICODE));
verifie('… sous son nom', $n === 'Nos-buches-de-Noel-A1.pdf');
[$c, $t, $n, $o] = agaFichier(2, 10, 'png', '', troop(200, null, $recu));
verifie('l’aperçu PNG', $c === 200 && $t === 'image/png' && str_starts_with($o, "\x89PNG"));
[$c] = agaFichier(7, 10, 'pdf', 'a1', troop(200, null, $recu));
verifie('la question d’un autre magasin : 404', $c === 404);
[$c] = agaFichier(2, 13, 'pdf', 'a1', troop(200, null, $recu));
verifie('une question sans affiche : 404', $c === 404);
[$c] = agaFichier(2, 10, 'pdf', 'a0', troop(200, null, $recu));
verifie('un format inconnu : 422', $c === 422);
[$c] = agaFichier(2, 10, 'svg', 'a1', troop(200, null, $recu));
verifie('un autre fichier que pdf ou png : 422', $c === 422);
$faux = static fn (array $corps, int $d = 5): array => [200, ['nom' => 'x.pdf', 'octets' => base64_encode('<html>pas un pdf')]];
[$c] = agaFichier(2, 10, 'pdf', 'a1', $faux);
verifie('des octets qui ne sont pas un PDF : 502, rien ne sort', $c === 502);
$nomPirate = static fn (array $corps, int $d = 5): array => [200, ['nom' => '../../etc/passwd"; x=.pdf', 'octets' => base64_encode('%PDF-1.5')]];
[$c, , $n] = agaFichier(2, 10, 'pdf', 'a1', $nomPirate);
verifie('un nom de fichier douteux est remplacé', $c === 200 && $n === 'affiche-A1.pdf');

echo "\n" . ($ko === 0 ? "Tout est vert : $ok vérifications.\n" : "$ko échec(s), $ok réussite(s).\n");
exit($ko === 0 ? 0 : 1);
