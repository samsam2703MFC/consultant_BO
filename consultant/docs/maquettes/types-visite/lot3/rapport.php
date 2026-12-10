<?php
declare(strict_types=1);
/* Ce que le code rend aujourd'hui pour l'étape 5 « Le rapport » d'une visite faite (Régulière, Magasin A, Consultant A) :
 * GET /suivi/preparation (suPreparationVue) et GET /suivi/rapport (suRapportVue), sans base ni réseau. Les doublures de Db
 * rendent la visite d'exemple, deux points proposés par la tablette et trois écarts de checklist (des EXEMPLES) ; tout le
 * reste vient du code (types, libellés, phrase par défaut, causes, délais, modèles de courriel).
 * Sortie JSON, lue par generer.js.   php rapport.php */
$GLOBALS['VISITE'] = ['id' => 41, 'client_id' => 'v41', 'shop_id' => '1', 'consultant_id' => 'c1', 'consultant_nom' => 'Consultant A',
    'prevu_le' => '2026-12-09', 'debut_h' => '09:00', 'duree_min' => 90, 'motif' => null, 'statut' => 'terminee',
    'commence_a' => '2026-12-09 09:04:00', 'termine_a' => '2026-12-09 10:41:00', 'sentiment' => null, 'positif' => '', 'notes' => '',
    'meteo' => null, 'execution' => '', 'clients' => '', 'causes' => null, 'diagnostic' => '', 'reco' => '', 'type_code' => 'reguliere',
    'ics_seq' => 0, 'maj_le' => '2026-12-09 10:41:00', 'mode' => 'sur_place', 'visio_lien' => null, 'checklist' => null, 'score' => null,
    'annoncee' => 1, 'prep' => null, 'prep_envoyee_le' => '2026-12-02 08:00:00', 'odj_envoye_le' => '2026-12-02 08:00:00',
    'rapport_statut' => null, 'rapport_envoye_le' => null, 'rapport_lu_le' => null, 'rapport' => null, 'budget_ca' => null,
    'evaluation' => null, 'personnel' => null, 'outils' => null];
final class Db
{
    public static function rows(string $q, array $a = []): array
    {
        if (str_contains($q, 'con_visite_action')) {
            $p = static fn (int $id, string $prio, string $t, string $d, string $e) => ['id' => $id, 'client_id' => 'pa' . $id, 'visite_id' => 41, 'shop_id' => '1', 'point_ref' => null, 'priorite' => $prio,
                'titre' => $t, 'detail' => $d, 'assigne' => 'franchise', 'echeance' => $e, 'statut' => 'propose', 'retour' => null, 'escalade_motif' => null,
                'photo_id' => null, 'cree_par' => 'Consultant A', 'cree_le' => '2026-12-09 10:30:00', 'maj_le' => '2026-12-09 10:30:00', 'ferme_le' => null, 'campagne_id' => null];
            return [$p(301, 'P1', 'Vitrine pleine à 16 h', 'Deux plaques de croissants en plus à 15 h 30', '2026-12-16'),
                $p(302, 'P2', 'Étiquettes des tartes', 'Reprendre les étiquettes du référentiel', '2026-12-23')];
        }
        if (str_contains($q, 'con_visite_point')) {
            $p = static fn (string $mod, string $ref, string $lib, string $etat, ?string $com) => ['visite_id' => 41, 'module' => $mod, 'ref' => $ref, 'libelle' => $lib,
                'etat' => $etat, 'note' => null, 'valeur' => null, 'commentaire' => $com, 'causes' => null, 'reponse' => null, 'maj_le' => '2026-12-09 09:40:00'];
            return [$p('produit', 'pain', 'Pain blanc — tête, croûte, cuisson', 'ok', null), $p('produit', 'viennoiserie', 'Croissants — feuilletage, température', 'ok', null),
                $p('produit', 'tartes', 'Tartes — aspect, fraîcheur', 'ko', 'deux tartes de la veille en vitrine'), $p('hygiene', 'frigo', 'Frigo vitrine ≤ 4 °C (photo du thermomètre)', 'ok', null),
                $p('visuel', 'facade', 'Façade, enseigne, vitrine', 'ok', null), $p('planogramme', 'comptoir_viennoiserie', 'Comptoir viennoiserie', 'ko', 'vitrine à moitié vide à 16 h'),
                $p('planogramme', 'etiquettes', 'Étiquettes et prix conformes au référentiel', 'ko', null)];
        }
        return [];
    }
    public static function row(string $q, array $a = []): ?array { return null; }
    public static function exec(string $q, array $a = []): int { return 0; }
}
function setting(string $k, mixed $d = null): mixed { return $d; }
function body(): array { return []; }
function ep_stores(): array { return [['id' => '1', 'nom' => 'Atelier - Magasin A', 'status' => 'Ouvert']]; }
function ep_consultants(): array { return [['id' => 'c1', 'nom' => 'Consultant A']]; }
function rapBaseUrl(): string { return 'https://…'; }
function journalAdd(string $actor, string $kind, ?string $project, string $message): void {}
$racine = __DIR__ . '/../../../../src/';
foreach (['visites.php', 'visites_questions.php', 'visites_cadre.php', 'suivi.php', 'visites_outils.php'] as $f) { require_once $racine . $f; }
$v = $GLOBALS['VISITE'];
// Le lien personnel du franchisé porte un jeton : il est masqué (« … »), aucun jeton dans la maquette.
echo preg_replace('/jeton=[^"&\\\\ <]+/', 'jeton=…', json_encode(['preparation' => suPreparationVue($v), 'rapport' => suRapportVue($v)], JSON_UNESCAPED_UNICODE));
