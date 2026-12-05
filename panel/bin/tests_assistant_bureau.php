#!/usr/bin/env php
<?php
declare(strict_types=1);
ob_start(); // http_response_code() de la route, sans en-têtes déjà partis

/**
 * Tests de « une question sans réponse part au bureau » (src/assistant_bureau.php, 05/12/2026) — sans base, sans réseau.
 *
 *   php bin/tests_assistant_bureau.php
 *
 * Une fausse table des questions gardées et une fausse écriture de la demande. On vérifie : le sujet déduit de l'agent,
 * le corps de la demande (la question gardée, jamais un texte du navigateur), le magasin, la réservation avant l'envoi,
 * jamais deux fois, le refus net qui libère, l'issue incertaine qui ne repart pas.
 */
final class Db
{
    /** Les questions gardées : id => ligne. */
    public static array $q = [];
    public static bool $colonnes = false;
    public static array $ecrit = [];
    public static function rows(string $sql, array $a = []): array
    {
        if (str_contains($sql, 'SHOW COLUMNS')) { return self::$colonnes ? [['Field' => 'transmis_ref']] : []; }
        return [];
    }
    public static function row(string $sql, array $a = []): ?array
    {
        if (str_contains($sql, 'FROM panel_aia_question')) { $l = self::$q[$a[0]] ?? null; return $l !== null && (int) $l['shop_id'] === (int) $a[1] ? $l : null; }
        return null;
    }
    public static function exec(string $sql, array $a = []): int
    {
        self::$ecrit[] = [$sql, $a];
        if (str_contains($sql, 'ADD COLUMN transmis_ref')) { self::$colonnes = true; return 0; }
        if (str_starts_with($sql, 'UPDATE panel_aia_question SET transmis_ref = ?, transmis_le = NOW() WHERE id = ? AND shop_id = ? AND transmis_ref IS NULL')) {
            $l = &self::$q[$a[1]]; if ($l === null || (int) $l['shop_id'] !== (int) $a[2] || $l['transmis_ref'] !== null) { return 0; } $l['transmis_ref'] = $a[0]; return 1;
        }
        if (str_starts_with($sql, 'UPDATE panel_aia_question SET transmis_ref = ?, transmis_le = NOW() WHERE id = ? AND shop_id = ?')) { self::$q[$a[1]]['transmis_ref'] = $a[0]; return 1; }
        if (str_starts_with($sql, 'UPDATE panel_aia_question SET transmis_ref = NULL')) { if ((self::$q[$a[0]]['transmis_ref'] ?? null) === $a[2]) { self::$q[$a[0]]['transmis_ref'] = null; return 1; } return 0; }
        return 0;
    }
}
final class PanelApi { public static function configured(): bool { return false; } public static function get(string $p): mixed { return null; } }
final class Anthropic { public static function config(): array { return ['cle' => '', 'espace' => '']; } public static function configured(): bool { return false; } }
function setting(string $k, mixed $d = null): mixed { return $k === 'assistantSel' ? str_repeat('a', 32) : $d; }
$BODY = [];
function body(): array { global $BODY; return $BODY; }
function ep_stores(): array { return [['id' => '2', 'nom' => 'Atelier by Berlo - Corbais', 'status' => 'Ouvert']]; }
$JOURNAL = [];
function journalAdd(string $a, string $b, mixed $c, string $m): void { global $JOURNAL; $JOURNAL[] = $m; }

require __DIR__ . '/../../shared/src/erp_cles.php';
require __DIR__ . '/../src/assistant_magasin.php';
require __DIR__ . '/../src/assistant_bureau.php';

$ok = 0; $ko = 0;
function verifie(string $nom, bool $cond, string $detail = ''): void
{
    global $ok, $ko;
    if ($cond) { $ok++; echo "  ok  $nom\n"; }
    else { $ko++; echo "  KO  $nom" . ($detail !== '' ? " — $detail" : '') . "\n"; }
}
function question(int $id, int $shop, string $coach, string $q, ?array $rep, ?string $err = null): void
{
    Db::$q[$id] = ['id' => $id, 'shop_id' => $shop, 'coach' => $coach, 'question' => $q, 'reponse' => $rep !== null ? json_encode($rep, JSON_UNESCAPED_UNICODE) : null, 'erreur' => $err, 'transmis_ref' => null];
}
/** Une demande à la route : [code HTTP, réponse, ce que l'écriture a reçu]. */
function transmettre(array $corps, ?callable $envoi): array
{
    global $BODY; $BODY = $corps; http_response_code(200);
    $recu = [];
    $r = wr_assistant_transmettre(static function (array $b, int $shop) use ($envoi, &$recu) { $recu[] = [$b, $shop]; return $envoi($b, $shop); });
    return [http_response_code(), $r, $recu];
}
$envoiOk = static fn (array $b, int $shop): array => ['ok' => true, 'id' => 200, 'ref' => 'CASE-20261205-3644A', 'compte' => 'cockpit', 'texte' => 'Demande envoyée.'];

echo "Le sujet de la demande, d'après l'agent\n";
verifie('Community manager → Réseaux sociaux ; vente et marketing → Ventes', agbDomaine('community-manager') === 'social_media' && agbDomaine('specialiste-vente') === 'sales' && agbDomaine('specialiste-marketing') === 'sales');
verifie('production et acheteur → Produit ; technique → Application ; finance et direction → Stratégie', agbDomaine('responsable-production') === 'product' && agbDomaine('acheteur') === 'product'
    && agbDomaine('assistant-technique') === 'app_development' && agbDomaine('directeur-financier') === 'strategy' && agbDomaine('assistant-direction') === 'strategy');
verifie('les autres, et un agent inconnu → Activités opérationnelles', agbDomaine('controle-qualite') === 'operational_activities' && agbDomaine('recruteur') === 'operational_activities'
    && agbDomaine('formateur') === 'operational_activities' && agbDomaine('animateur-reseau') === 'operational_activities' && agbDomaine('') === 'operational_activities' && agbDomaine('pierre') === 'operational_activities');
verifie('la clé gardée avec la question (20 caractères) retrouve son agent', agtCleGardee('responsable-production') !== 'responsable-production' && agbDomaine(agtCleGardee('responsable-production')) === 'product'
    && agbNomAgent(agtCleGardee('responsable-production')) === 'Responsable production' && agbDomaine(agtCleGardee('specialiste-marketing')) === 'sales');
verifie('chaque sujet est un sujet du helpdesk', array_diff(array_merge(array_values(AGB_DOMAINES), [AGB_DEFAUT]), ['strategy', 'product', 'operational_activities', 'sales', 'app_development', 'social_media']) === []
    && array_diff(array_keys(AGB_DOMAINES), array_keys(AGT_AGENTS)) === []);

echo "Le corps de la demande\n";
$c = agbCorps(['coach' => 'assistant-direction', 'question' => "Est-ce que je sais changer un nom de client  dans sa fiche ?", 'reponse' => json_encode(['resume' => 'Je n’ai pas la réponse.', 'conclusion' => '', 'sansReponse' => true]), 'erreur' => null]);
verifie('le titre est la question ; la description la redit, avec ce que l’agent a répondu et d’où elle vient', $c['titre'] === 'Est-ce que je sais changer un nom de client dans sa fiche ?'
    && str_contains($c['description'], '« Est-ce que je sais changer un nom de client dans sa fiche ? »') && str_contains($c['description'], 'L’agent (Assistant de direction) a répondu : Je n’ai pas la réponse.')
    && str_contains($c['description'], 'depuis l’Assistant IA'), $c['description']);
verifie('ni urgent, ni réunion, ni passage, ni photo ; le sujet de l’agent', $c['urgent'] === false && $c['passage'] === false && $c['reunion'] === null && $c['photos'] === [] && $c['domaine'] === 'strategy');
$c = agbCorps(['coach' => 'acheteur', 'question' => str_repeat('a', 400), 'reponse' => null, 'erreur' => 'La réponse a été coupée : posez une question plus précise.']);
verifie('une question tombée en erreur : l’erreur est dite ; le titre tient en 190 caractères', mb_strlen($c['titre']) === 190 && str_contains($c['description'], 'n’a pas pu répondre : La réponse a été coupée') && $c['domaine'] === 'product');
verifie('ni réponse ni erreur : c’est dit', str_contains(agbCorps(['coach' => 'x', 'question' => 'Q ?'])['description'], 'L’agent n’a pas donné de réponse.'));

echo "L'envoi : la question gardée, une fois\n";
question(731, 2, 'community-manager', 'Puis-je faire un concours sur Instagram ?', ['resume' => 'Je ne le sais pas.', 'conclusion' => '', 'sansReponse' => true]);
[$code, $r, $recu] = transmettre(['shop' => '2', 'question' => 731, 'titre' => 'TEXTE DU NAVIGATEUR', 'description' => 'IGNORÉ', 'domaine' => 'strategy'], $envoiOk);
verifie('la demande part par l’écriture en place, avec le magasin', $code === 200 && $r['ok'] === true && $r['ref'] === 'CASE-20261205-3644A' && count($recu) === 1 && $recu[0][1] === 2, json_encode($r, JSON_UNESCAPED_UNICODE));
verifie('rien du navigateur n’y entre : la question et le sujet sont ceux de la question gardée', $recu[0][0]['titre'] === 'Puis-je faire un concours sur Instagram ?' && $recu[0][0]['domaine'] === 'social_media'
    && !str_contains(json_encode($recu[0][0]), 'NAVIGATEUR') && !str_contains(json_encode($recu[0][0]), 'IGNOR'));
verifie('la colonne est ajoutée à la table d’avant, la référence gardée avec la question, le journal le dit', Db::$colonnes === true && Db::$q[731]['transmis_ref'] === 'CASE-20261205-3644A' && str_contains(implode(' ', $JOURNAL), 'question 731 transmise au bureau'));
[$code, $r, $recu] = transmettre(['shop' => 2, 'question' => 731], $envoiOk);
verifie('une seconde fois : rien ne repart, la référence est redite', $code === 200 && $r['ok'] === true && $r['deja'] === true && $r['ref'] === 'CASE-20261205-3644A' && $recu === []);

echo "Les refus\n";
[$code, $r, $recu] = transmettre(['shop' => 3, 'question' => 731], $envoiOk);
verifie('la question d’un autre magasin : inconnue, rien ne part', $code === 404 && $r['ok'] === false && $recu === []);
[$code, $r, $recu] = transmettre(['shop' => 2, 'question' => 9999], $envoiOk);
verifie('une question qui n’existe pas : 404', $code === 404 && $recu === []);
foreach ([['shop' => 2], ['question' => 731], ['shop' => '2.0', 'question' => 731], ['shop' => 2, 'question' => '7x'], ['shop' => true, 'question' => 731], ['shop' => 2, 'question' => 0]] as $mauvais) {
    [$code, $r, $recu] = transmettre($mauvais, $envoiOk);
    verifie('corps mal formé refusé : ' . json_encode($mauvais), $code === 422 && $recu === []);
}
question(800, 2, 'acheteur', 'Puis-je changer de fournisseur de farine ?', ['resume' => 'Je ne le sais pas.', 'sansReponse' => true]);
[$code, $r, $recu] = transmettre(['shop' => 2, 'question' => 800], static function () { http_response_code(422); return ['ok' => false, 'error' => 'TF Buddy refuse la demande.']; });
verifie('un refus net : dit tel quel, la question est libérée', $code === 422 && $r['error'] === 'TF Buddy refuse la demande.' && Db::$q[800]['transmis_ref'] === null && count($recu) === 1);
[$code, $r, $recu] = transmettre(['shop' => 2, 'question' => 800], $envoiOk);
verifie('… et elle peut repartir', $code === 200 && $r['ok'] === true && Db::$q[800]['transmis_ref'] === 'CASE-20261205-3644A');
question(801, 2, 'acheteur', 'Et le beurre ?', null, 'Réponse illisible de l’assistant.');
[$code, $r, $recu] = transmettre(['shop' => 2, 'question' => 801], static function () { http_response_code(504); return ['ok' => false, 'incertain' => true, 'relire' => true, 'error' => 'TF Buddy n’a pas répondu.']; });
verifie('sans réponse de TF Buddy : issue incertaine, dite, la question reste réservée', $code === 504 && $r['ok'] === false && $r['incertain'] === true && str_contains($r['error'], 'Mes demandes') && Db::$q[801]['transmis_ref'] === AGB_INCERTAIN);
[$code, $r, $recu] = transmettre(['shop' => 2, 'question' => 801], $envoiOk);
verifie('… elle ne repart jamais d’ici : 409, rien n’est envoyé', $code === 409 && $r['incertain'] === true && $recu === [] && Db::$q[801]['transmis_ref'] === AGB_INCERTAIN);
question(802, 2, 'formateur', 'Q ?', ['resume' => 'x', 'sansReponse' => true]);
[$code, $r, $recu] = transmettre(['shop' => 2, 'question' => 802], static function () { throw new RuntimeException('coupure'); });
verifie('une panne pendant l’envoi : incertaine, jamais rejouée', $code === 504 && $r['incertain'] === true && Db::$q[802]['transmis_ref'] === AGB_INCERTAIN);
question(803, 2, 'formateur', 'Q ?', ['resume' => 'x', 'sansReponse' => true]);
[$code, $r, $recu] = transmettre(['shop' => 2, 'question' => 803], static fn () => ['ok' => true, 'id' => 57, 'ref' => '', 'texte' => 'Demande envoyée.']);
verifie('une demande créée sans référence : gardée par son numéro', $code === 200 && $r['ok'] === true && Db::$q[803]['transmis_ref'] === '#57');
verifie('la décision après l’envoi', agbIssue(['ok' => true], 200) === 'garder' && agbIssue(['ok' => false, 'incertain' => true], 502) === 'incertain' && agbIssue(['ok' => false], 504) === 'incertain'
    && agbIssue(['ok' => false], 422) === 'liberer' && agbIssue(['ok' => false], 502) === 'liberer');

echo "\n" . ($ko === 0 ? "Tout est vert : $ok vérifications." : "$ko échec(s), $ok réussite(s).") . "\n";
exit($ko === 0 ? 0 : 1);
