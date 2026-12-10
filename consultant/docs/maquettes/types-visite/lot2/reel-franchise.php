<?php
declare(strict_types=1);
/* Ce que le code rend pour la visio de la maquette (Régulière, mercredi 16 décembre, Magasin A) : les photos à envoyer
 * (suPhotosAvantVisio) et le courriel « annonce » (suRendre). Sans base ni réseau : doublures minimales, la checklist
 * est celle que le code livre pour la Régulière. Sortie JSON, lue par reel-franchise.js.   php reel-franchise.php */
final class Db
{
    public static function rows(string $q, array $a = []): array { return str_contains($q, 'con_visite_photo') ? [['point_ref' => 'pain'], ['point_ref' => 'viennoiserie']] : []; }
    public static function row(string $q, array $a = []): ?array { return null; }
    public static function exec(string $q, array $a = []): int { return 0; }
}
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return []; }
function ep_stores(): array { return []; }
function ep_consultants(): array { return []; }
function journalAdd(string $actor, string $kind, ?string $project, string $message): void {}
$racine = __DIR__ . '/../../../../src/';
require $racine . 'visites.php';
require $racine . 'visites_questions.php';
require $racine . 'visites_cadre.php';
require $racine . 'suivi.php';
$v = ['id' => 31, 'shop_id' => '1', 'statut' => 'planifiee', 'prevu_le' => '2026-12-16', 'debut_h' => '09:30', 'duree_min' => 90, 'type_code' => 'reguliere',
    'consultant_nom' => 'Consultant A', 'mode' => 'visio', 'visio_lien' => 'https://meet.google.com/abc-defg-hij', 'checklist' => json_encode(viChecklist())];
$vars = suVarsVisite($v, 'fr', ['points' => array_map(static fn ($n) => ['libelle' => $n, 'odj' => true], ['Produit', 'Hygiène', 'Visuel', 'Planogramme', 'Assortiment', 'Mystery shopper'])])
    + ['magasin' => 'Magasin A', 'lien' => 'https://…/suivi/?shop=…'];
$r = suRendre(suModele('annonce', 'fr'), $vars, 'fr');
echo json_encode(['photos' => suPhotosAvantVisio($v, 'fr'), 'html' => $r['html'], 'sujet' => $r['sujet']], JSON_UNESCAPED_UNICODE);
