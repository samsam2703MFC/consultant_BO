<?php
declare(strict_types=1);

require_once __DIR__ . '/tfb_appel.php';   // la famille d'appel à TF Buddy (03/12/2026)

/**
 * Dashboard magasin › Marketing › Mon marketing · Campagnes locales, et Mon catalogue · Supports marketing
 * (03/12/2026, module 10 du transfert de TF Buddy ; Sam : « fais tout »).
 *
 * Repris du panel TF Buddy (dépôt ThaiZu/tfb-panel) : « Campagnes marketing » (`views/franchise_campaign/*`,
 * `public/assets/js/campaign-wizard.js`, `Franchise\CampaignRepository`) et « Matériel marketing »
 * (`views/marketing/materials/overview.twig`, `Marketing\MarketingMaterialRepository`). Tout passe par l'API de TF Buddy ;
 * rien n'est gardé au cockpit.
 *
 * Tranché (03/12/2026, « fais tout » : les réponses recommandées) :
 *   1. Les campagnes locales sont dans Mon marketing, sous les campagnes du réseau et leur note (03/12/2026, audit des
 *      doublons, 9 ; `docs/maquettes/campagnes-un-endroit` : l'onglet « Campagnes locales » est retiré, une campagne du
 *      réseau que l'application Marketing décrit déjà n'y est pas répétée) ; « Supports marketing » un onglet de Mon
 *      catalogue. Pas de nouvelle entrée au rail, pas de nombre.
 *   2. Les campagnes : la liste (celles du réseau, en lecture, et celles du magasin), filtrée par statut, public,
 *      périmètre et nom ; la fiche (cadrage, suivi : budget, alloué, dépenses, résultats des boutiques, leads ; le brief) ;
 *      l'assistant pour créer ou modifier une campagne du magasin, étape par étape, construit sur la définition que
 *      TF Buddy publie (`/builder` : étapes, champs, listes de référence) — les mêmes champs, les mêmes règles qu'au panel
 *      (une étape enregistre le brouillon ; publier exige les champs obligatoires ; la remise reste sous la marge ; …),
 *      l'analyse des ventes et l'import d'une photo compris.
 *   3. TF Buddy n'ouvre `/panel/shops/{s}/franchise/campaigns` qu'au compte du magasin : sans lui, l'écran demande de le
 *      connecter. Une campagne du réseau (`id_shop` vide) ou d'une autre boutique ne s'écrit jamais d'ici (relue avant
 *      l'écriture). La version lue part avec l'écriture : 409 si la campagne a changé entre-temps.
 *   4. Le CRM des campagnes est retiré au panel : la case « Créer les leads à la publication » est cachée, la génération
 *      des leads n'est pas reprise ; les leads existants se lisent dans la fiche.
 *   5. Les supports marketing : la liste du magasin (`/shops/{s}/marketing-materials`) et les types, en lecture ; le lien
 *      s'ouvre s'il est en https. La réponse de TF Buddy porte la fiche des boutiques (e-mail, téléphone, responsable) :
 *      seule une liste blanche sort. Cette route n'exige qu'un jeton valable (OpenAPI : `checkAuth`, aucun contrôle de
 *      boutique) : le compte du magasin s'il est connecté, sinon celui du cockpit ; un support destiné à d'autres
 *      boutiques seulement est donc écarté ici (`cpgSupportDuMagasin`, 03/12/2026, audit des doublons, 9).
 *   6. La liste des campagnes ne garde que celles du réseau et celles du magasin : une campagne d'une autre boutique
 *      que TF Buddy rendrait n'en sort pas (03/12/2026, audit des doublons, 9).
 *
 * Routes (relayées par shared/public/api/index.php) : GET /dashboard/campagnes/{liste, fiche}, /dashboard/supports ;
 * POST /dashboard/campagnes/{enregistrer, analyse, image}.
 */

const CPG_STATUTS = ['draft' => 'Brouillon', 'planned' => 'Planifiée', 'live' => 'Active', 'done' => 'Terminée'];
const CPG_CIBLES = ['b2b' => 'Entreprises', 'b2c' => 'Particuliers', 'mixte' => 'Entreprises et particuliers'];
const CPG_TYPES_CHAMP = ['text', 'textarea', 'integer', 'number', 'date', 'boolean', 'url', 'color', 'select', 'reference', 'multi', 'rows', 'choice'];
// Les champs du brief que le dashboard ne montre pas : le CRM des campagnes est retiré au panel (03/12/2026).
const CPG_CACHES = ['create_crm_leads'];
// Les clés gardées des listes de référence (`/builder` › references) : jamais une adresse ni un téléphone.
const CPG_REF_CLES = ['id', 'label', 'shop_id', 'sector_id', 'category_id', 'baseline_price', 'margin_pct'];
const CPG_IMAGE_MAX = 7100000;
// Les libellés français du panel (resources/lang/page/fr/franchise_campaign.json : builder_*, step_*).
const CPG_LIBELLES = [
    'step_framing' => 'Type & cadrage',
    'step_schedule' => 'Dates et statut',
    'step_review' => 'Récap & validation',
    'type_code' => 'Type de campagne',
    'tone' => 'Ton',
    'shop_ids' => 'Boutiques participantes',
    'sector_ids' => 'Secteurs B2B',
    'agency_asks' => 'Demandes à l’agence',
    'agency_note' => 'Note à l’agence',
    'offer_template' => 'Modèle d’offre',
    'offer_title' => 'Titre de l’offre',
    'offer_mechanic' => 'Mécanique de l’offre',
    'offer_items' => 'Composition de l’offre',
    'product_id' => 'Produit du catalogue',
    'label' => 'Intitulé',
    'category' => 'Famille de produits',
    'mechanic_type' => 'Mécanique de promotion',
    'baseline_price' => 'Prix de référence (€)',
    'margin_pct' => 'Marge produit (%)',
    'discount_pct' => 'Remise (%)',
    'fixed_price' => 'Prix promotionnel (€)',
    'buy_qty' => 'Quantité achetée',
    'get_qty' => 'Quantité offerte',
    'target_pieces' => 'Objectif en pièces',
    'show_photo' => 'Inclure la photo produit',
    'image_url' => 'Adresse de la photo (HTTPS)',
    'shop_targets' => 'Objectifs par boutique',
    'shop_item_targets' => 'Objectifs boutique × produit',
    'shop_id' => 'Boutique',
    'analysis_from' => 'Période d’analyse : du',
    'analysis_to' => 'Période d’analyse : au',
    'analysis_compare' => 'Comparer la période historique',
    'growth_pct' => 'Progression attendue (%)',
    'product_growth' => 'Progression par produit',
    'family_growth' => 'Progression par famille',
    'reference_id' => 'Référence du catalogue',
    'challenge_enabled' => 'Activer le challenge',
    'challenge_metric' => 'Critère de classement',
    'challenge_trigger_pct' => 'Seuil de participation (%)',
    'challenge_prizes' => 'Dotations par rang',
    'margin_pct_default' => 'Marge par défaut (%)',
    'max_qty_per_ticket' => 'Plafond promotion par ticket',
    'promo_cumulative' => 'Promotions cumulables',
    'budget_amount' => 'Budget de campagne (€)',
    'objective_coef_pct' => 'Objectif — écart au N-1 (%)',
    'lever_targets' => 'Objectifs par levier (€)',
    'code' => 'Type',
    'target_value' => 'Valeur cible (€)',
    'expenses' => 'Dépenses enregistrées',
    'date' => 'Date',
    'amount' => 'Montant (€)',
    'channels' => 'Canaux et budgets',
    'agency' => 'Agence responsable',
    'uniforms' => 'Tenues et accessoires',
    'b2b_options' => 'Options web-shop B2B',
    'formats' => 'Formats visuels',
    'b2b_webshop_enabled' => 'Prévoir un web-shop B2B',
    'show_web_shop' => 'Prévoir la visibilité web-shop',
    'pos_survey_enabled' => 'Prévoir un questionnaire en caisse',
    'pos_questions' => 'Questions en caisse',
    'answer_type' => 'Type de réponse',
    'options' => 'Choix, un par ligne',
    'is_required' => 'Réponse obligatoire',
    'focal_point_y' => 'Point focal vertical (%)',
    'image_fit' => 'Cadrage de l’image',
    'color_primary_hex' => 'Couleur principale',
    'color_secondary_hex' => 'Couleur secondaire',
    'color_accent_hex' => 'Couleur d’accent',
    'color_ink_hex' => 'Couleur du texte',
    'retroplanning' => 'Rétroplanning',
    'days_before_launch' => 'Jours avant lancement (négatif : après)',
    'position' => 'Poste responsable',
    'lead_keys' => 'Sélectionner les contacts B2B',
    'all_shops' => 'Aucune sélection : tout le réseau.',
    'offer_empty' => 'Ajoutez des produits ou une ligne libre à l’étape Offre.',
    'optional' => 'Facultatif — aucune ligne.',
    'pricing_help' => 'Les règles promotionnelles font partie du brief. La remise en pourcentage doit rester inférieure à la marge produit.',
    'yes' => 'Oui',
    'no' => 'Non',
    'add' => 'Ajouter une ligne',
    'remove' => 'Retirer',
    'budget' => 'Budget',
    'allocated' => 'Alloué',
    'spent' => 'Dépenses',
    'open' => 'Ouverts',
    'won' => 'Gagnés',
    'lost' => 'Perdus',
    'archived' => 'Archivés',
    'no_leads' => 'Aucun lead CRM pour cette campagne.',
    'step_offer' => 'Offre',
    'step_objectives' => 'Objectifs de vente',
    'step_pricing' => 'Prix & promotions',
    'step_photos' => 'Photos produits',
    'step_budget' => 'Budget & leviers',
    'step_communication' => 'Communication',
    'step_planning' => 'Planning',
    'step_leads' => 'Leads CRM',
    'analyze' => 'Analyser les ventes',
    'apply_targets' => 'Appliquer ces objectifs',
    'analysis_help' => 'Choisissez la période et les produits. Les suggestions suivent la progression produit, puis famille, puis générale. La comparaison utilise la même période un an plus tôt (N-1). Appliquer remplace les objectifs boutique × produit.',
    'pieces' => 'Pièces vendues',
    'previous' => 'N-1',
    'suggested_target' => 'Objectif proposé',
    'ranking' => 'Résultats des boutiques',
    'attainment' => 'Atteinte (%)',
    'growth' => 'Progression (%)',
    'eligible' => 'Seuil du challenge atteint',
    'sales_basis' => 'Ventes des produits de l’offre pendant la campagne, en équivalents produits entiers, après corrections de tickets validées. La progression compare la période historique définie dans la campagne.',
    'upload_image' => 'Importer une photo',
    'upload_help' => 'JPEG, PNG ou WebP, 5 Mo maximum. Les images de campagne importées sont publiques.',
    'image_error' => 'Échec de l’import. Vérifiez le format et la taille du fichier, puis réessayez.',
    'save_first' => 'Enregistrez la campagne avant d’importer une photo.',
    'b2c_leads' => 'Les campagnes B2C ne génèrent pas de leads CRM B2B.',
    'due_date' => 'Échéance',
    'creative_preview' => 'Aperçu des visuels',
    'margin_error' => 'La remise doit être inférieure à la marge du produit.',
    'promotion_values' => 'Renseignez les valeurs nécessaires à la promotion choisie.',
    'choose_format' => 'Choisissez au moins un format pour le visuel de campagne.',
    'question_options' => 'Ajoutez une question. Les questions à choix demandent au moins deux propositions, une par ligne.',
    'unavailable' => 'Sélection indisponible — retirer ou remplacer',
    'option_PERCENT' => 'Remise en pourcentage',
    'option_CROSSED_PRICE' => 'Prix barré',
    'option_BUY_X_GET_Y' => 'X achetés, Y offerts',
    'option_BUNDLE_FIXED' => 'Prix fixe du lot',
    'option_FREE_DELIVERY' => 'Livraison offerte',
    'option_attainment' => 'Atteinte de l’objectif',
    'option_pieces' => 'Pièces vendues',
    'option_growth' => 'Progression des ventes',
    'option_cover' => 'Remplir et recadrer',
    'option_contain' => 'Afficher l’image entière',
    'option_yes_no' => 'Oui / Non',
    'option_choice' => 'Choix dans une liste',
    'option_rating' => 'Note sur 5',
    'option_number' => 'Nombre',
    'option_text' => 'Réponse libre',
];

/* ── Les formes ─────────────────────────────────────────────────────────────────────────────── */

/** Une date « AAAA-MM-JJ » valable, ou null. */
function cpgDate($v): ?string
{
    $s = is_string($v) ? substr(trim($v), 0, 10) : '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) { return null; }
    [$a, $m, $j] = array_map('intval', explode('-', $s));
    return checkdate($m, $j, $a) ? $s : null;
}

/**
 * Une date plausible pour une campagne : de 2020 à cinq ans d'ici (05/12/2026, audit complet, part 8, B2 : une année tapée
 * à moitié au clavier, « 0002-02-01 », partait telle quelle).
 */
function cpgDatePlausible(?string $d): bool
{
    if ($d === null) { return true; }
    $an = (int) substr($d, 0, 4);
    return $an >= 2020 && $an <= (int) (new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels')))->format('Y') + 5;
}

/** Un nombre (ou null). */
function cpgNombre($v): ?float
{
    if (is_int($v) || is_float($v)) { return (float) $v; }
    if (is_string($v) && is_numeric(trim($v))) { return (float) trim($v); }
    return null;
}

/** Une adresse https, ou ''. */
function cpgHttps($v): string
{
    $s = is_string($v) ? trim($v) : '';
    return preg_match('#^https://[^\s"<>]+$#i', $s) && strlen($s) <= 2048 ? $s : '';
}

/** Les données d'une réponse de TF Buddy (`data`, une fois ou deux). */
function cpgDonnees($c): ?array
{
    if (!is_array($c)) { return null; }
    for ($i = 0; $i < 2 && is_array($c['data'] ?? null) && (array_key_exists('success', $c) || count($c) <= 3); $i++) { $c = $c['data']; }
    return $c;
}

/** Une campagne lue, réduite à ce que l'écran montre ; `modifiable` : une campagne du magasin. */
function cpgCampagneDe(array $c, int $shop): array
{
    $id = (int) ($c['id'] ?? 0);
    $sh = $c['id_shop'] ?? null;
    $local = $sh !== null && $sh !== '' && (int) $sh === $shop;
    $brief = is_array($c['brief'] ?? null) && ($c['brief'] === [] || !array_is_list($c['brief'])) ? $c['brief'] : [];
    $st = is_string($c['status'] ?? null) && isset(CPG_STATUTS[$c['status']]) ? $c['status'] : 'draft';
    $ci = is_string($c['client_target'] ?? null) && isset(CPG_CIBLES[$c['client_target']]) ? $c['client_target'] : 'b2b';
    $budget = cpgNombre($brief['budget_amount'] ?? null);
    return ['id' => $id, 'version' => (int) ($c['version'] ?? 0), 'nom' => pclTexte($c['name'] ?? ''), 'description' => is_string($c['description'] ?? null) ? mb_substr($c['description'], 0, 10000) : '',
        'cible' => $ci, 'cibleNom' => CPG_CIBLES[$ci], 'statut' => $st, 'statutNom' => CPG_STATUTS[$st],
        'debut' => cpgDate($c['starts_on'] ?? null), 'fin' => cpgDate($c['ends_on'] ?? null),
        'reseau' => $sh === null || $sh === '', 'local' => $local, 'modifiable' => $local,
        'image' => cpgHttps($brief['image_url'] ?? ''), 'budget' => $budget !== null && $budget > 0 ? round($budget, 2) : null, 'brief' => $brief];
}

/** Un champ de la définition, réduit à ce que l'assistant lit. */
function cpgChampDe(string $cle, array $f, int $prof = 0): ?array
{
    $type = is_string($f['type'] ?? null) && in_array($f['type'], CPG_TYPES_CHAMP, true) ? $f['type'] : 'text';
    $o = ['cle' => $cle, 'type' => $type, 'etape' => is_string($f['step'] ?? null) ? $f['step'] : '', 'requis' => !empty($f['required']),
        'cache' => !empty($f['hidden']) || in_array($cle, CPG_CACHES, true), 'libelle' => CPG_LIBELLES[$cle] ?? str_replace('_', ' ', $cle)];
    foreach (['min', 'max'] as $k) { if (($n = cpgNombre($f[$k] ?? null)) !== null) { $o[$k] = $n; } }
    if (is_string($f['reference'] ?? null) && preg_match('/^[a-z_]{1,40}$/', $f['reference'])) { $o['reference'] = $f['reference']; }
    if (is_string($f['hint'] ?? null) && preg_match('/^[a-z_]{1,60}$/', $f['hint'])) { $o['aide'] = CPG_LIBELLES[$f['hint']] ?? null; }
    if (array_key_exists('default', $f) && (is_scalar($f['default']) || $f['default'] === null || $f['default'] === [])) { $o['defaut'] = $f['default']; }
    if (is_array($f['options'] ?? null)) {
        $o['options'] = [];
        foreach ($f['options'] as $k => $v) {
            $id = is_int($k) && is_scalar($v) && array_is_list($f['options']) ? (string) $v : (string) $k;
            $o['options'][] = ['id' => $id, 'libelle' => CPG_LIBELLES['option_' . $id] ?? (is_scalar($v) ? pclTexte($v) : $id)];
        }
    }
    if ($type === 'rows' && $prof === 0) {
        $o['champs'] = [];
        foreach ((is_array($f['fields'] ?? null) ? $f['fields'] : []) as $k => $ch) {
            if (!is_array($ch)) { continue; }
            $ck = is_string($ch['key'] ?? null) ? $ch['key'] : (is_string($k) ? $k : '');
            if (!preg_match('/^[a-z0-9_]{1,60}$/', $ck)) { continue; }
            $x = cpgChampDe($ck, $ch, 1);
            if ($x !== null) { $o['champs'][] = $x; }
        }
    }
    return $o;
}

/** La définition de l'assistant (`/builder` › definition) : les étapes, les champs, les formats et couleurs de l'aperçu. */
function cpgDefinitionDe($d): array
{
    $d = is_array($d) ? $d : [];
    $etapes = array_values(array_filter(is_array($d['steps'] ?? null) ? $d['steps'] : [], static fn ($s) => is_string($s) && preg_match('/^[a-z_]{1,40}$/', $s)));
    $champs = [];
    foreach ((is_array($d['fields'] ?? null) ? $d['fields'] : []) as $k => $f) {
        if (is_string($k) && preg_match('/^[a-z0-9_]{1,60}$/', $k) && is_array($f)) { $champs[$k] = cpgChampDe($k, $f); }
    }
    $formats = [];
    foreach ((is_array($d['formats'] ?? null) ? $d['formats'] : []) as $k => $t) {
        if (is_string($k) && is_array($t) && count($t) === 2 && ($a = cpgNombre($t[0] ?? null)) && ($b = cpgNombre($t[1] ?? null))) { $formats[$k] = [(int) $a, (int) $b]; }
    }
    $couleurs = [];
    foreach ((is_array($d['colors'] ?? null) ? $d['colors'] : []) as $k => $c) { if (is_string($k) && is_string($c) && preg_match('/^#[0-9a-f]{6}$/i', $c)) { $couleurs[$k] = $c; } }
    return ['version' => (int) ($d['version'] ?? 0), 'etapes' => $etapes, 'etapesNoms' => array_combine($etapes, array_map(static fn ($e) => CPG_LIBELLES['step_' . $e] ?? $e, $etapes)) ?: [],
        'champs' => $champs, 'formats' => $formats, 'couleurs' => $couleurs];
}

/** Les listes de référence (`/builder` › references), par liste blanche de clés. */
function cpgReferencesDe($r): array
{
    $o = [];
    foreach ((is_array($r) ? $r : []) as $k => $L) {
        if (!is_string($k) || !preg_match('/^[a-z_]{1,40}$/', $k) || !is_array($L)) { continue; }
        $o[$k] = [];
        foreach ($L as $x) {
            if (!is_array($x) || !isset($x['id'])) { continue; }
            $y = [];
            foreach (CPG_REF_CLES as $c) { if (array_key_exists($c, $x) && (is_scalar($x[$c]) || $x[$c] === null)) { $y[$c] = is_string($x[$c]) ? pclTexte($x[$c]) : $x[$c]; } }
            $y['label'] = $y['label'] ?? ('#' . $x['id']);
            $o[$k][] = $y;
            if (count($o[$k]) >= 5000) { break; }
        }
    }
    return $o;
}

/** Le suivi d'une campagne (détail › monitor), et ses leads. */
function cpgSuiviDe($m, $leads, array $refs): ?array
{
    if (!is_array($m)) { return null; }
    $nomBoutique = static function ($id) use ($refs): string {
        foreach ($refs['shops'] ?? [] as $s) { if ((string) $s['id'] === (string) $id) { return (string) $s['label']; } }
        return $id === null || $id === '' ? '—' : 'Boutique ' . (int) $id;
    };
    $cl = [];
    foreach ((is_array($m['ranking'] ?? null) ? $m['ranking'] : []) as $r) {
        if (!is_array($r)) { continue; }
        $cl[] = ['boutique' => $nomBoutique($r['shop_id'] ?? null), 'pieces' => cpgNombre($r['pieces'] ?? null), 'objectif' => cpgNombre($r['target'] ?? $r['target_pieces'] ?? null),
            'atteinte' => cpgNombre($r['attainment'] ?? null), 'progression' => cpgNombre($r['growth'] ?? null), 'eligible' => !empty($r['eligible'])];
    }
    $ent = [];
    foreach (['open' => 'Ouverts', 'won' => 'Gagnés', 'lost' => 'Perdus', 'archived' => 'Archivés'] as $k => $n) {
        if (isset($m['funnel'][$k]) && is_numeric($m['funnel'][$k])) { $ent[] = ['nom' => $n, 'n' => (int) $m['funnel'][$k]]; }
    }
    $L = [];
    foreach ((is_array($leads) ? $leads : []) as $l) {
        if (is_array($l)) { $L[] = ['nom' => pclTexte($l['name'] ?? ''), 'boutique' => $nomBoutique($l['id_shop'] ?? null), 'etape' => pclTexte($l['stage_name'] ?? '')]; }
    }
    return ['budget' => cpgNombre($m['budget'] ?? null), 'alloue' => cpgNombre($m['allocated'] ?? null), 'depense' => cpgNombre($m['spent'] ?? null),
        'classement' => $cl, 'entonnoir' => $ent, 'leads' => array_slice($L, 0, 500)];
}

/** Le brief envoyé par l'écran : un objet, seulement les champs de la définition (et l'étape enregistrée). */
function cpgBriefCorps($b, array $def): ?array
{
    if ($b === null || $b === []) { return []; }
    if (!is_array($b) || array_is_list($b)) { return null; }
    $o = [];
    foreach ($b as $k => $v) {
        if ($k === 'draft_step') { if (is_string($v) && ($v === '' || in_array($v, $def['etapes'], true))) { $o[$k] = $v; } continue; }
        $f = $def['champs'][$k] ?? null;
        if ($f === null) { continue; }
        if ($f['type'] === 'rows') {
            if (!is_array($v) || !array_is_list($v)) { return null; }
            $cles = array_column($f['champs'] ?? [], 'cle');
            $o[$k] = array_map(static fn ($r) => is_array($r) ? array_intersect_key($r, array_flip($cles)) : [], array_slice($v, 0, 500));
        } elseif ($f['type'] === 'multi') {
            if (!is_array($v) || !array_is_list($v)) { return null; }
            $o[$k] = array_values(array_filter($v, 'is_scalar'));
        } elseif (is_scalar($v) || $v === null) {
            $o[$k] = $v;
        } else {
            return null;
        }
    }
    return $o;
}

/** Le corps d'un enregistrement : le cadrage contrôlé ici, le brief filtré. Erreur : ['erreur' => …]. */
function cpgCorps(array $b, array $def): array
{
    $id = filter_var($b['id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    $ver = filter_var($b['version'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    if ($id === false || $ver === false || ($id === 0) !== ($ver === 0)) { return ['erreur' => 'la campagne ou sa version n’est pas valable ; relisez-la']; }
    $nom = is_string($b['name'] ?? null) ? trim($b['name']) : '';
    if ($nom === '' || mb_strlen($nom) > 200) { return ['erreur' => 'le nom est attendu (200 caractères au plus)']; }
    $desc = is_string($b['description'] ?? null) ? $b['description'] : '';
    if (mb_strlen($desc) > 10000) { return ['erreur' => 'la description dépasse 10 000 caractères']; }
    $ci = (string) ($b['client_target'] ?? '');
    if (!isset(CPG_CIBLES[$ci])) { return ['erreur' => 'le public n’est pas valable']; }
    $st = (string) ($b['status'] ?? '');
    if (!isset(CPG_STATUTS[$st])) { return ['erreur' => 'le statut n’est pas valable']; }
    $de = ($b['starts_on'] ?? '') === '' || ($b['starts_on'] ?? null) === null ? null : cpgDate($b['starts_on']);
    $a = ($b['ends_on'] ?? '') === '' || ($b['ends_on'] ?? null) === null ? null : cpgDate($b['ends_on']);
    if (($b['starts_on'] ?? '') !== '' && ($b['starts_on'] ?? null) !== null && $de === null) { return ['erreur' => 'la date de début n’est pas valable']; }
    if (($b['ends_on'] ?? '') !== '' && ($b['ends_on'] ?? null) !== null && $a === null) { return ['erreur' => 'la date de fin n’est pas valable']; }
    if (!cpgDatePlausible($de)) { return ['erreur' => 'la date de début n’est pas valable (une année de 2020 à cinq ans d’ici)']; }
    if (!cpgDatePlausible($a)) { return ['erreur' => 'la date de fin n’est pas valable (une année de 2020 à cinq ans d’ici)']; }
    if ($st !== 'draft' && ($de === null || $a === null)) { return ['erreur' => 'une campagne ' . mb_strtolower(CPG_STATUTS[$st]) . ' demande ses dates de début et de fin']; }
    if ($de !== null && $a !== null && $a < $de) { return ['erreur' => 'la date de fin précède la date de début']; }
    $brief = cpgBriefCorps($b['brief'] ?? [], $def);
    if ($brief === null) { return ['erreur' => 'le brief n’est pas valable']; }
    if (strlen((string) json_encode($brief)) > 240000) { return ['erreur' => 'le brief est trop long'];  }
    $o = ['id' => $id, 'version' => $ver, 'name' => $nom, 'description' => $desc, 'client_target' => $ci, 'status' => $st, 'starts_on' => $de, 'ends_on' => $a];
    if ($brief !== []) { $o['brief'] = $brief; }
    return $o;
}

/** Une ligne d'analyse des ventes (rows, previous, suggestions), par liste blanche. */
function cpgAnalyseDe($d): array
{
    $l = static fn ($L, array $cles) => array_values(array_map(static function ($r) use ($cles) {
        $o = [];
        foreach ($cles as $c) { $o[$c] = is_array($r) && isset($r[$c]) && is_numeric($r[$c]) ? $r[$c] + 0 : null; }
        return $o;
    }, array_filter(is_array($L) ? $L : [], 'is_array')));
    $d = is_array($d) ? $d : [];
    return ['lignes' => $l($d['rows'] ?? [], ['shop_id', 'product_id', 'pieces', 'suggested_target']), 'avant' => $l($d['previous'] ?? [], ['shop_id', 'product_id', 'pieces']),
        'suggestions' => $l($d['suggestions'] ?? [], ['shop_id', 'product_id', 'target_pieces'])];
}

/** Un support marketing, par liste blanche (la réponse porte la fiche des boutiques : jamais rendue). */
function cpgSupportDe(array $m, array $types): array
{
    $t = is_string($m['primary_type'] ?? null) ? $m['primary_type'] : '';
    return ['id' => (int) ($m['id'] ?? 0), 'titre' => pclTexte($m['title'] ?? ''), 'resume' => is_string($m['summary'] ?? null) ? mb_substr(trim($m['summary']), 0, 4000) : '',
        'type' => $t, 'typeNom' => $types[$t] ?? ($t !== '' ? $t : '—'), 'statut' => pclTexte($m['status'] ?? ''), 'langue' => pclTexte($m['language'] ?? ''),
        'du' => cpgDate($m['publish_at'] ?? null), 'au' => cpgDate($m['expires_at'] ?? null), 'cree' => is_string($m['created_at'] ?? null) ? substr($m['created_at'], 0, 16) : null,
        'lien' => cpgHttps($m['url'] ?? ''), 'vignette' => cpgHttps($m['thumbnail_url'] ?? '')];
}

/**
 * Le support est-il pour ce magasin ? Un support sans boutique désignée est celui du réseau (oui) ; un support qui désigne
 * ses boutiques (`id_shop`, ou `shops` avec leur id) et pas celle-ci n'en est pas. Rien d'autre de la fiche des boutiques
 * n'est lu.
 */
function cpgSupportDuMagasin(array $m, int $shop): bool
{
    $id = static function ($v): ?int { return is_int($v) || (is_string($v) && ctype_digit($v)) ? (int) $v : null; };
    $ids = [];
    if (($s = $id($m['id_shop'] ?? null)) !== null) { $ids[] = $s; }
    foreach ((is_array($m['shops'] ?? null) ? $m['shops'] : []) as $b) {
        $s = is_array($b) ? ($id($b['id'] ?? null) ?? $id($b['id_shop'] ?? null) ?? $id($b['shop_id'] ?? null)) : $id($b);
        if ($s !== null) { $ids[] = $s; }
    }
    return $ids === [] || in_array($shop, $ids, true);
}

/* ── Les appels ─────────────────────────────────────────────────────────────────────────────── */

function cpgChemin(int $shop, string $s = ''): string { return '/panel/shops/' . $shop . '/franchise/campaigns' . $s; }
/** Une lecture de la définition et des références de l'assistant ; null si TF Buddy ne la rend pas. */
function cpgBuilder(int $shop): ?array
{
    $r = btqMagasin('GET', cpgChemin($shop, '/builder'));
    if (!btqOk($r)) { return null; }
    $x = cpgDonnees($r['corps']) ?? [];
    if (!is_array($x['definition'] ?? null)) { return null; }
    return ['definition' => cpgDefinitionDe($x['definition']), 'references' => cpgReferencesDe($x['references'] ?? [])];
}
/** Les campagnes du magasin, lues : [liste, null] ou [null, échec]. */
function cpgCampagnes(int $shop): array
{
    $r = btqMagasin('GET', cpgChemin($shop));
    if ($r === null) { return [null, btqSansMagasin('les campagnes')]; }
    if (!btqOk($r)) { return [null, btqEchec($r, 'les campagnes', 'les campagnes')]; }
    $x = cpgDonnees($r['corps']) ?? [];
    $L = is_array($x['campaigns'] ?? null) ? $x['campaigns'] : (array_is_list($x) ? $x : []);
    return [array_map(static fn ($c) => cpgCampagneDe($c, $shop), array_values(array_filter($L, 'is_array'))), null];
}
function cpgErreur(int $code, string $t): array { return tfaErreur($code, $t); }

/* ── Les lectures ─────────────────────────────────────────────────────────────────────────────── */

/** GET /dashboard/campagnes/liste : les campagnes du réseau et du magasin. */
function ep_campagnes_liste(int $shop): array
{
    [$L, $e] = cpgCampagnes($shop);
    if ($L === null) { return $e; }
    // Celles du réseau et celles du magasin, rien d'une autre boutique (03/12/2026, audit des doublons, 9).
    $L = array_values(array_filter($L, static fn ($c) => $c['reseau'] || $c['local']));
    usort($L, static fn ($a, $b) => [$b['local'], $b['debut'] ?? '', $b['id']] <=> [$a['local'], $a['debut'] ?? '', $a['id']]);
    $n = array_fill_keys(array_keys(CPG_STATUTS), 0);
    foreach ($L as &$c) { $n[$c['statut']]++; unset($c['brief']); }
    unset($c);
    return ['ok' => true, 'magasin' => true, 'campagnes' => $L, 'parStatut' => $n,
        'statuts' => array_map(static fn ($k, $v) => ['cle' => $k, 'nom' => $v], array_keys(CPG_STATUTS), CPG_STATUTS),
        'cibles' => array_map(static fn ($k, $v) => ['cle' => $k, 'nom' => $v], array_keys(CPG_CIBLES), CPG_CIBLES)];
}

/** GET /dashboard/campagnes/fiche?id= : la campagne, son suivi, la définition de l'assistant (id=0 : une nouvelle). */
function ep_campagnes_fiche(int $shop): array
{
    $id = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    if ($id === false) { return cpgErreur(422, 'la campagne n’est pas valable'); }
    $b = btqMagasin('GET', cpgChemin($shop, '/builder'));
    if ($b === null) { return btqSansMagasin('les campagnes'); }
    if (!btqOk($b)) { return btqEchec($b, 'l’assistant des campagnes', 'les campagnes'); }
    $x = cpgDonnees($b['corps']) ?? [];
    $def = cpgDefinitionDe($x['definition'] ?? []);
    $refs = cpgReferencesDe($x['references'] ?? []);
    $o = ['ok' => true, 'magasin' => true, 'definition' => $def, 'references' => $refs,
        'statuts' => array_map(static fn ($k, $v) => ['cle' => $k, 'nom' => $v], array_keys(CPG_STATUTS), CPG_STATUTS),
        'cibles' => array_map(static fn ($k, $v) => ['cle' => $k, 'nom' => $v], array_keys(CPG_CIBLES), CPG_CIBLES)];
    if ($id === 0) {
        return $o + ['campagne' => ['id' => 0, 'version' => 0, 'nom' => '', 'description' => '', 'cible' => 'b2b', 'statut' => 'draft', 'debut' => null, 'fin' => null,
            'reseau' => false, 'local' => true, 'modifiable' => true, 'image' => '', 'budget' => null, 'brief' => ['shop_ids' => [$shop]]], 'suivi' => null];
    }
    $r = btqMagasin('GET', cpgChemin($shop, '/' . $id));
    if (!btqOk($r)) {
        if ((int) ($r['code'] ?? 0) === 404 && strtoupper(pclTexte($r['corps']['description'] ?? '')) !== 'ORDER_NOT_FOUND') { return cpgErreur(404, 'Cette campagne n’est pas dans le périmètre du magasin.'); }
        return btqEchec($r ?? ['code' => 0], 'la campagne', 'les campagnes');
    }
    $d = cpgDonnees($r['corps']) ?? [];
    if (!is_array($d['campaign'] ?? null)) { return cpgErreur(502, 'TF Buddy ne rend pas la campagne.'); }
    return $o + ['campagne' => cpgCampagneDe($d['campaign'], $shop), 'suivi' => cpgSuiviDe($d['monitor'] ?? null, $d['leads'] ?? [], $refs)];
}

/** GET /dashboard/supports : les supports marketing du magasin et leurs types. */
function ep_supports(int $shop): array
{
    // Le compte du magasin s'il est là et que c'est le bon (04/12/2026, E17) ; le jeton d'un autre magasin ne lit rien :
    // les supports se lisent alors avec le compte du cockpit, comme sans compte.
    $s = btqShopDuJeton();
    $magasin = tfaAvecMagasin() && ($s === null || $s === $shop);
    $lire = static function (string $p) use ($magasin): array {
        if ($magasin) { $r = tfbmAppel('GET', $p); } else { $s = PanelApi::sondeGet($p, 25); $r = ['code' => (int) ($s['code'] ?? 0), 'corps' => $s['corps'] ?? null]; }
        return $r ?? ['code' => 0, 'corps' => null];
    };
    $r = $lire('/shops/' . $shop . '/marketing-materials');
    $c = (int) $r['code'];
    // TF Buddy dit « aucun support » par une 404 (DataNotFoundException du panel) : c'est une liste vide.
    if ($c === 404) { $L = []; }
    elseif (!btqOk($r)) { return cpgErreur($c >= 400 && $c < 500 ? 422 : 502, 'TF Buddy ne rend pas les supports marketing (' . ($c === 0 ? 'pas de réponse' : 'HTTP ' . $c) . ').'); }
    else { $L = cpgDonnees($r['corps']) ?? []; $L = array_is_list($L) ? $L : []; }
    $t = $lire('/marketing-material-types');
    $types = [];
    foreach ((btqOk($t) ? (cpgDonnees($t['corps']) ?? []) : []) as $x) {
        if (is_array($x) && is_string($x['code'] ?? null)) { $types[$x['code']] = pclTexte($x['name'] ?? $x['code']); }
    }
    $S = array_map(static fn ($m) => cpgSupportDe($m, $types), array_values(array_filter($L, static fn ($m) => is_array($m) && cpgSupportDuMagasin($m, $shop))));
    usort($S, static fn ($a, $b) => strcmp((string) ($b['du'] ?? $b['cree'] ?? ''), (string) ($a['du'] ?? $a['cree'] ?? '')));
    return ['ok' => true, 'compte' => $magasin ? 'magasin' : 'cockpit', 'supports' => $S,
        'types' => array_map(static fn ($k, $v) => ['cle' => $k, 'nom' => $v], array_keys($types), $types)];
}

/* ── Les écritures ─────────────────────────────────────────────────────────────────────────────── */

/** POST /dashboard/campagnes/enregistrer : une campagne du magasin, avec sa version lue. */
function wr_campagnes_enregistrer(array $b, int $shop): array
{
    $bd = cpgBuilder($shop);
    if ($bd === null) {
        $r = btqMagasin('GET', cpgChemin($shop, '/builder'));
        return $r === null ? btqSansMagasin('les campagnes') : btqEchec($r, 'la campagne', 'les campagnes');
    }
    $corps = cpgCorps($b, $bd['definition']);
    if (isset($corps['erreur'])) { return cpgErreur(422, 'Pas enregistré : ' . $corps['erreur'] . '.'); }
    if ($corps['id'] > 0) {
        // Une campagne du réseau ou d'une autre boutique ne s'écrit jamais d'ici : relue avant.
        $r = btqMagasin('GET', cpgChemin($shop, '/' . $corps['id']));
        if (!btqOk($r)) { return btqEchec($r ?? ['code' => 0], 'la campagne', 'les campagnes'); }
        $c = cpgDonnees($r['corps'])['campaign'] ?? null;
        if (!is_array($c) || !cpgCampagneDe($c, $shop)['modifiable']) { return cpgErreur(403, 'Cette campagne est celle du réseau : elle se lit, elle ne se modifie pas d’ici.'); }
    }
    $w = btqMagasin('POST', cpgChemin($shop), $corps);
    if ($w === null) { return btqSansMagasin('les campagnes'); }
    if (!empty($w['incertain'])) { return btqEchec($w, 'la campagne'); }
    // Le conflit de version (05/12/2026, audit complet, décision 23) : l'assistant propose « Relire la version de TF Buddy »
    // (une lecture de la fiche), garde la saisie et renvoie, au geste du magasin, avec la version relue. Rien n'est rejoué ici.
    if ((int) $w['code'] === 409) { return cpgErreur(409, 'Modifiée entre-temps dans TF Buddy : rien n’est enregistré, votre saisie reste à l’écran.'); }
    if (!btqOk($w)) { return btqEchec($w, 'la campagne'); }
    $d = cpgDonnees($w['corps']) ?? [];
    $nid = filter_var($d['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $nv = filter_var($d['version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($nid === false || $nv === false) { return cpgErreur(502, 'TF Buddy n’a pas confirmé l’enregistrement : relisez la campagne.'); }
    return ['ok' => true, 'id' => $nid, 'version' => $nv, 'texte' => $corps['status'] === 'draft' ? 'Brouillon enregistré dans TF Buddy.' : 'Campagne enregistrée dans TF Buddy (' . mb_strtolower(CPG_STATUTS[$corps['status']]) . ').'];
}

/** POST /dashboard/campagnes/analyse : les ventes de la période choisie et les objectifs proposés. */
function wr_campagnes_analyse(array $b, int $shop): array
{
    $bd = cpgBuilder($shop);
    if ($bd === null) {
        // La vraie raison, comme l'enregistrement (05/12/2026, audit complet, part 8, B12) : toute panne n'est pas « connectez-le ».
        $r = btqMagasin('GET', cpgChemin($shop, '/builder'));
        return $r === null ? btqSansMagasin('les campagnes') : btqEchec($r, 'l’analyse des ventes', 'les campagnes');
    }
    $brief = cpgBriefCorps($b['brief'] ?? null, $bd['definition']);
    if ($brief === null || $brief === []) { return cpgErreur(422, 'Le brief n’est pas valable.'); }
    if (strlen((string) json_encode($brief)) > 240000) { return cpgErreur(413, 'Le brief est trop long.'); }
    $w = btqMagasin('POST', cpgChemin($shop, '/analysis'), ['brief' => $brief], 60);
    if ($w === null) { return btqSansMagasin('les campagnes'); }
    if (!btqOk($w)) { return btqEchec($w, 'l’analyse des ventes'); }
    return ['ok' => true] + cpgAnalyseDe(cpgDonnees($w['corps']));
}

/** POST /dashboard/campagnes/image : une photo (data:image/png|jpeg|webp;base64), publiée par TF Buddy ; son adresse https. */
function wr_campagnes_image(array $b, int $shop): array
{
    $id = filter_var($b['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) { return cpgErreur(422, 'Enregistrez la campagne avant d’importer une photo.'); }
    $img = $b['image'] ?? null;
    if (!is_string($img) || strlen($img) > CPG_IMAGE_MAX) { return cpgErreur(413, 'La photo dépasse 5 Mo.'); }
    if (!preg_match('#^data:image/(png|jpeg|webp);base64,[A-Za-z0-9+/]+={0,2}$#', $img)) { return cpgErreur(422, 'JPEG, PNG ou WebP seulement.'); }
    $r = btqMagasin('GET', cpgChemin($shop, '/' . $id));
    if ($r === null) { return btqSansMagasin('les campagnes'); }
    // Une relecture ratée (délai, 5xx) n'est pas « ne se modifie pas d'ici » (05/12/2026, audit complet, part 8, B13).
    if (!btqOk($r)) {
        if ((int) ($r['code'] ?? 0) === 404 && strtoupper(pclTexte($r['corps']['description'] ?? '')) !== 'ORDER_NOT_FOUND') { return cpgErreur(403, 'Cette campagne ne se modifie pas d’ici.'); }
        return btqEchec($r, 'la campagne', 'les campagnes');
    }
    $c = cpgDonnees($r['corps'])['campaign'] ?? null;
    if (!is_array($c) || !cpgCampagneDe($c, $shop)['modifiable']) { return cpgErreur(403, 'Cette campagne ne se modifie pas d’ici.'); }
    $w = btqMagasin('POST', cpgChemin($shop, '/' . $id . '/images'), ['image' => $img], 60);
    if ($w === null) { return btqSansMagasin('les campagnes'); }
    if (!btqOk($w)) { return btqEchec($w, 'la photo'); }
    $u = cpgHttps(cpgDonnees($w['corps'])['url'] ?? '');
    if ($u === '') { return cpgErreur(502, 'TF Buddy n’a pas rendu l’adresse de la photo.'); }
    return ['ok' => true, 'url' => $u, 'texte' => 'Photo importée dans TF Buddy (elle est publique).'];
}

function cpgRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/dashboard/campagnes/') && $path !== '/dashboard/supports') { return null; }
    if (!class_exists('PanelApi') || !PanelApi::configured()) { http_response_code(503); return ['ok' => false, 'error' => 'TF Buddy n’est pas configuré au cockpit']; }
    $inconnue = static function (): array { http_response_code(404); return ['error' => 'route inconnue']; };
    // Le compte du magasin, et le bon (04/12/2026, audit de reprise F, E17) : les campagnes ne se lisent ni ne s'écrivent
    // avec le jeton d'un autre magasin (TF Buddy ne compare pas le magasin au jeton). Les supports ont leur règle (ep_supports).
    if ($method === 'GET') {
        $shop = achShop();
        if ($shop <= 0) { return achMauvaisShop(); }
        if ($path !== '/dashboard/supports' && ($refus = btqBonMagasin($shop, 'les campagnes')) !== null) { return $refus; }
        return match ($path) {
            '/dashboard/campagnes/liste' => ep_campagnes_liste($shop),
            '/dashboard/campagnes/fiche' => ep_campagnes_fiche($shop),
            '/dashboard/supports' => ep_supports($shop),
            default => $inconnue(),
        };
    }
    if ($method === 'POST') {
        $b = body();
        $shop = achShop($b);
        if ($shop <= 0) { return achMauvaisShop(); }
        if (($refus = btqBonMagasin($shop, 'les campagnes')) !== null) { return $refus; }
        return match ($path) {
            '/dashboard/campagnes/enregistrer' => wr_campagnes_enregistrer($b, $shop),
            '/dashboard/campagnes/analyse' => wr_campagnes_analyse($b, $shop),
            '/dashboard/campagnes/image' => wr_campagnes_image($b, $shop),
            default => $inconnue(),
        };
    }
    return $inconnue();
}
