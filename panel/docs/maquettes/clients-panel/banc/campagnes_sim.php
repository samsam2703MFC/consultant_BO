<?php
declare(strict_types=1);

/*
 * Le banc : TF Buddy simulé pour Mon marketing · Campagnes locales et Mon catalogue · Supports marketing (03/12/2026,
 * module 10 du transfert ; panel/src/campagnes_tfb.php). Les routes `/panel/shops/3/franchise/campaigns…` (le compte du
 * magasin seul : sans lui, 404 ORDER_NOT_FOUND) et `/shops/3/marketing-materials`, `/marketing-material-types` (tout jeton).
 * La définition de l'assistant est construite sur le schéma du brief de l'OpenAPI (DcCampaignBrief) ; les SOCIÉTÉS ET
 * PERSONNES SONT FICTIVES (exemple.be). Il garde ses écritures (banc-campagnes.json) ; GET /banc/campagnes-raz le remet
 * à zéro. Les leurres : `email` dans les clients de référence, la fiche des boutiques (e-mail, téléphone) dans les
 * supports — rien de cela ne doit arriver au navigateur.
 */

function bancCpgFichier(): string { return sys_get_temp_dir() . '/banc-campagnes.json'; }
function bancCpgDefinition(): array
{
    $opt = static fn (array $L) => array_combine($L, array_map(static fn ($x) => ucfirst(str_replace('_', ' ', $x)), $L));
    return ['version' => 3, 'steps' => ['framing', 'offer', 'objectives', 'pricing', 'photos', 'budget', 'communication', 'planning', 'leads', 'review'],
        'formats' => ['landing' => [1200, 628], 'pwa' => [1080, 1080], 'fb_post' => [1200, 630], 'ig_post' => [1080, 1350], 'fb_header' => [1640, 624]],
        'colors' => ['color_primary_hex' => '#8D1D2C', 'color_secondary_hex' => '#F6EFE6', 'color_accent_hex' => '#E9A23B', 'color_ink_hex' => '#2B2522'],
        'fields' => [
            'type_code' => ['type' => 'select', 'step' => 'framing', 'required' => true, 'options' => ['ouverture' => 'Ouverture', 'lancement' => 'Lancement produit', 'saisonnalite' => 'Saisonnalité', 'fetes' => 'Fêtes', 'evenementiel' => 'Événementiel', 'anti_gaspi' => 'Anti-gaspi', 'acquisition' => 'Acquisition', 'retention' => 'Fidélisation', 'partenariat' => 'Partenariat']],
            'tone' => ['type' => 'select', 'step' => 'framing', 'options' => ['gourmand' => 'Gourmand', 'festif' => 'Festif', 'premium' => 'Premium', 'convivial' => 'Convivial', 'chaleureux' => 'Chaleureux']],
            'shop_ids' => ['type' => 'multi', 'step' => 'framing', 'reference' => 'shops', 'hint' => 'all_shops'],
            'sector_ids' => ['type' => 'multi', 'step' => 'framing', 'reference' => 'sectors'],
            'agency_asks' => ['type' => 'multi', 'step' => 'framing', 'options' => ['cobranding' => 'Co-branding', 'influenceurs' => 'Influenceurs', 'shooting' => 'Shooting photo', 'jeu' => 'Jeu-concours', 'presse' => 'Relations presse', 'video' => 'Vidéo']],
            'agency_note' => ['type' => 'textarea', 'step' => 'framing', 'max' => 5000],
            'offer_template' => ['type' => 'select', 'step' => 'offer', 'options' => ['menu' => 'Menu', 'prixbarre' => 'Prix barré', 'decouverte' => 'Découverte', 'office' => 'Bureau']],
            'offer_title' => ['type' => 'text', 'step' => 'offer', 'required' => true, 'max' => 200],
            'offer_mechanic' => ['type' => 'textarea', 'step' => 'offer', 'max' => 3000],
            'offer_items' => ['type' => 'rows', 'step' => 'offer', 'max' => 100, 'fields' => [
                ['key' => 'product_id', 'type' => 'reference', 'reference' => 'products'],
                ['key' => 'label', 'type' => 'text', 'max' => 200, 'required' => true],
                ['key' => 'category', 'type' => 'text', 'max' => 100],
                ['key' => 'target_pieces', 'type' => 'integer', 'step' => 'objectives', 'min' => 0, 'max' => 10000000],
                ['key' => 'mechanic_type', 'type' => 'select', 'step' => 'pricing', 'options' => ['PERCENT' => 'Percent', 'CROSSED_PRICE' => 'Crossed price', 'BUY_X_GET_Y' => 'Buy X get Y', 'BUNDLE_FIXED' => 'Bundle fixed', 'FREE_DELIVERY' => 'Free delivery']],
                ['key' => 'baseline_price', 'type' => 'number', 'step' => 'pricing', 'min' => 0, 'max' => 1000000],
                ['key' => 'margin_pct', 'type' => 'number', 'step' => 'pricing', 'min' => 0, 'max' => 100],
                ['key' => 'discount_pct', 'type' => 'number', 'step' => 'pricing', 'min' => 0, 'max' => 100],
                ['key' => 'fixed_price', 'type' => 'number', 'step' => 'pricing', 'min' => 0, 'max' => 1000000],
                ['key' => 'buy_qty', 'type' => 'integer', 'step' => 'pricing', 'min' => 1, 'max' => 1000000],
                ['key' => 'get_qty', 'type' => 'integer', 'step' => 'pricing', 'min' => 1, 'max' => 1000000],
                ['key' => 'show_photo', 'type' => 'boolean', 'step' => 'photos'],
                ['key' => 'image_url', 'type' => 'url', 'step' => 'photos', 'max' => 2048],
            ]],
            'analysis_from' => ['type' => 'date', 'step' => 'objectives'],
            'analysis_to' => ['type' => 'date', 'step' => 'objectives'],
            'analysis_compare' => ['type' => 'boolean', 'step' => 'objectives', 'default' => true],
            'growth_pct' => ['type' => 'number', 'step' => 'objectives', 'min' => -100, 'max' => 10000],
            'product_growth' => ['type' => 'rows', 'step' => 'objectives', 'fields' => [['key' => 'reference_id', 'type' => 'reference', 'reference' => 'products'], ['key' => 'growth_pct', 'type' => 'number', 'min' => -100, 'max' => 10000]]],
            'family_growth' => ['type' => 'rows', 'step' => 'objectives', 'fields' => [['key' => 'reference_id', 'type' => 'reference', 'reference' => 'categories'], ['key' => 'growth_pct', 'type' => 'number', 'min' => -100, 'max' => 10000]]],
            'shop_targets' => ['type' => 'rows', 'step' => 'objectives', 'fields' => [['key' => 'shop_id', 'type' => 'reference', 'reference' => 'shops'], ['key' => 'target_pieces', 'type' => 'integer', 'min' => 0], ['key' => 'challenge_trigger_pct', 'type' => 'number', 'min' => 0, 'max' => 1000]]],
            'shop_item_targets' => ['type' => 'rows', 'step' => 'objectives', 'max' => 500, 'fields' => [['key' => 'shop_id', 'type' => 'reference', 'reference' => 'shops'], ['key' => 'product_id', 'type' => 'reference', 'reference' => 'products'], ['key' => 'target_pieces', 'type' => 'integer', 'min' => 0]]],
            'challenge_enabled' => ['type' => 'boolean', 'step' => 'objectives'],
            'challenge_metric' => ['type' => 'select', 'step' => 'objectives', 'options' => ['attainment' => 'Attainment', 'pieces' => 'Pieces', 'growth' => 'Growth']],
            'challenge_trigger_pct' => ['type' => 'number', 'step' => 'objectives', 'min' => 0, 'max' => 1000],
            'challenge_prizes' => ['type' => 'rows', 'step' => 'objectives', 'max' => 20, 'fields' => [['key' => 'label', 'type' => 'text', 'max' => 200]]],
            'margin_pct_default' => ['type' => 'number', 'step' => 'pricing', 'min' => 0, 'max' => 100, 'default' => 60],
            'max_qty_per_ticket' => ['type' => 'integer', 'step' => 'pricing', 'min' => 1, 'max' => 1000000],
            'promo_cumulative' => ['type' => 'boolean', 'step' => 'pricing'],
            'budget_amount' => ['type' => 'number', 'step' => 'budget', 'required' => true, 'min' => 0, 'max' => 100000000],
            'objective_coef_pct' => ['type' => 'number', 'step' => 'budget', 'min' => -100, 'max' => 10000],
            'lever_targets' => ['type' => 'rows', 'step' => 'budget', 'fields' => [['key' => 'code', 'type' => 'select', 'options' => ['TRAFIC' => 'Trafic', 'RECUR' => 'Récurrence', 'XP' => 'Expérience', 'FOOD' => 'Coût matière', 'LABOUR' => 'Coût du personnel', 'OVERHEAD' => 'Frais généraux', 'PANIER' => 'Panier moyen']], ['key' => 'target_value', 'type' => 'number', 'min' => 0]]],
            'expenses' => ['type' => 'rows', 'step' => 'budget', 'fields' => [['key' => 'label', 'type' => 'text', 'max' => 200], ['key' => 'date', 'type' => 'date'], ['key' => 'amount', 'type' => 'number', 'min' => 0]]],
            'channels' => ['type' => 'rows', 'step' => 'budget', 'fields' => [['key' => 'code', 'type' => 'select', 'options' => ['meta_ads' => 'Meta Ads', 'google_local' => 'Google local', 'email' => 'E-mail', 'sms' => 'SMS', 'pwa_push' => 'Notification de l’app', 'plv' => 'PLV', 'affichage' => 'Affichage', 'flyer' => 'Flyer']], ['key' => 'budget_amount', 'type' => 'number', 'min' => 0], ['key' => 'agency', 'type' => 'text', 'max' => 200]]],
            'uniforms' => ['type' => 'multi', 'step' => 'communication', 'options' => ['tablier' => 'Tablier', 'couronne' => 'Couronne', 'chapeau' => 'Chapeau', 'tshirt' => 'T-shirt', 'badge' => 'Badge']],
            'b2b_options' => ['type' => 'multi', 'step' => 'communication', 'options' => ['page' => 'Page dédiée', 'catalogue' => 'Catalogue', 'tarifs' => 'Tarifs', 'code' => 'Code promo', 'facturation' => 'Facturation', 'livraison' => 'Livraison']],
            'formats' => ['type' => 'multi', 'step' => 'communication', 'options' => ['landing' => 'Page d’atterrissage', 'pwa' => 'App', 'fb_post' => 'Post Facebook', 'ig_post' => 'Post Instagram', 'fb_header' => 'Bannière Facebook']],
            'b2b_webshop_enabled' => ['type' => 'boolean', 'step' => 'communication'],
            'show_web_shop' => ['type' => 'boolean', 'step' => 'communication'],
            'pos_survey_enabled' => ['type' => 'boolean', 'step' => 'communication'],
            'pos_questions' => ['type' => 'rows', 'step' => 'communication', 'max' => 30, 'fields' => [['key' => 'label', 'type' => 'text', 'max' => 500], ['key' => 'answer_type', 'type' => 'select', 'options' => ['yes_no' => 'yes_no', 'choice' => 'choice', 'rating' => 'rating', 'number' => 'number', 'text' => 'text']], ['key' => 'options', 'type' => 'textarea', 'max' => 2000], ['key' => 'is_required', 'type' => 'boolean']]],
            'image_url' => ['type' => 'url', 'step' => 'communication', 'max' => 2048],
            'focal_point_y' => ['type' => 'integer', 'step' => 'communication', 'min' => 0, 'max' => 100, 'default' => 50],
            'image_fit' => ['type' => 'select', 'step' => 'communication', 'options' => ['cover' => 'cover', 'contain' => 'contain'], 'default' => 'cover'],
            'color_primary_hex' => ['type' => 'color', 'step' => 'communication'],
            'color_secondary_hex' => ['type' => 'color', 'step' => 'communication'],
            'color_accent_hex' => ['type' => 'color', 'step' => 'communication'],
            'color_ink_hex' => ['type' => 'color', 'step' => 'communication'],
            'retroplanning' => ['type' => 'rows', 'step' => 'planning', 'fields' => [['key' => 'label', 'type' => 'text', 'max' => 200], ['key' => 'days_before_launch', 'type' => 'integer', 'min' => -365, 'max' => 365], ['key' => 'position', 'type' => 'select', 'options' => ['chef_projet' => 'Chef de projet', 'dir_artistique' => 'Directeur artistique', 'production' => 'Production', 'consultant_digital' => 'Consultant digital', 'community' => 'Community manager']]]],
            'lead_keys' => ['type' => 'multi', 'step' => 'leads', 'reference' => 'clients'],
            'create_crm_leads' => ['type' => 'boolean', 'step' => 'leads'],
        ]];
}
function bancCpgReferences(): array
{
    return [
        'shops' => [['id' => 3, 'label' => 'Gosselies'], ['id' => 4, 'label' => 'Charleroi Ville-Haute'], ['id' => 5, 'label' => 'Namur Gare'], ['id' => 6, 'label' => 'Mons Grand-Place']],
        'categories' => [['id' => 41, 'label' => 'Viennoiserie'], ['id' => 42, 'label' => 'Traiteur'], ['id' => 43, 'label' => 'Pâtisserie'], ['id' => 44, 'label' => 'Boissons']],
        'products' => [
            ['id' => 701, 'label' => 'Croissant au beurre', 'category_id' => 41, 'baseline_price' => 1.6, 'margin_pct' => 68],
            ['id' => 702, 'label' => 'Pain au chocolat', 'category_id' => 41, 'baseline_price' => 1.8, 'margin_pct' => 66],
            ['id' => 703, 'label' => 'Café filtre 25 cl', 'category_id' => 44, 'baseline_price' => 2.4, 'margin_pct' => 82],
            ['id' => 704, 'label' => 'Jus d’orange pressé', 'category_id' => 44, 'baseline_price' => 3.5, 'margin_pct' => 58],
            ['id' => 705, 'label' => 'Soupe du jour 50 cl', 'category_id' => 42, 'baseline_price' => 4.9, 'margin_pct' => 64],
            ['id' => 706, 'label' => 'Bûche pâtissière 6 parts', 'category_id' => 43, 'baseline_price' => 29.0, 'margin_pct' => 61],
        ],
        'sectors' => [['id' => 1, 'label' => 'Bureaux'], ['id' => 2, 'label' => 'Écoles'], ['id' => 3, 'label' => 'Industrie']],
        'clients' => [
            ['id' => '3:1201', 'label' => 'Exemple Logistique', 'shop_id' => 3, 'sector_id' => 3, 'email' => 'leurre-client@exemple.be'],
            ['id' => '3:1202', 'label' => 'Cabinet Exemple & Associés', 'shop_id' => 3, 'sector_id' => 1, 'email' => 'leurre-client@exemple.be'],
            ['id' => '3:1203', 'label' => 'École Exemple', 'shop_id' => 3, 'sector_id' => 2, 'email' => 'leurre-client@exemple.be'],
            ['id' => '3:1204', 'label' => 'Parc Exemple — bâtiment C', 'shop_id' => 3, 'sector_id' => 1, 'email' => 'leurre-client@exemple.be'],
        ],
    ];
}
function bancCpgDepart(): array
{
    $c = static fn (int $id, ?int $shop, string $nom, string $desc, string $cible, string $st, ?string $de, ?string $a, array $brief, int $v = 1) => ['id' => $id, 'version' => $v, 'id_shop' => $shop, 'name' => $nom, 'description' => $desc, 'client_target' => $cible, 'status' => $st, 'starts_on' => $de, 'ends_on' => $a, 'brief' => $brief];
    return [
        'campagnes' => [
            $c(11, null, 'Bûches de Noël 2026', 'Les bûches pâtissières en précommande dans tout le réseau, retrait du 20 au 24 décembre.', 'b2c', 'live', '2026-12-01', '2026-12-24',
                ['type_code' => 'fetes', 'tone' => 'festif', 'budget_amount' => 12000, 'offer_title' => 'La bûche de l’Atelier', 'offer_items' => [['product_id' => 706, 'label' => 'Bûche pâtissière 6 parts', 'category' => 'Pâtisserie', 'mechanic_type' => '', 'target_pieces' => 1800]]], 4),
            $c(12, null, 'Galette des rois 2027', 'La galette et la couronne pour l’Épiphanie, au comptoir et pour les bureaux.', 'mixte', 'planned', '2027-01-02', '2027-01-17', ['type_code' => 'fetes', 'budget_amount' => 8000]),
            $c(14, 3, 'Petit-déjeuner des bureaux de Gosselies', 'Un plateau croissants, pains au chocolat et café livré aux bureaux du zoning, à prix d’essai pendant cinq semaines.', 'b2b', 'live', '2026-11-16', '2026-12-18',
                ['draft_step' => 'review', 'type_code' => 'acquisition', 'tone' => 'convivial', 'shop_ids' => [3], 'sector_ids' => [1], 'offer_template' => 'office', 'offer_title' => 'Le petit-déjeuner du bureau',
                    'offer_mechanic' => '10 % sur le plateau de 12 viennoiseries et le café, dès 10 personnes.',
                    'offer_items' => [
                        ['product_id' => 701, 'label' => 'Croissant au beurre', 'category' => 'Viennoiserie', 'mechanic_type' => 'PERCENT', 'baseline_price' => 1.6, 'margin_pct' => 68, 'discount_pct' => 10, 'fixed_price' => null, 'buy_qty' => null, 'get_qty' => null, 'target_pieces' => 160, 'show_photo' => false, 'image_url' => ''],
                        ['product_id' => 703, 'label' => 'Café filtre 25 cl', 'category' => 'Boissons', 'mechanic_type' => 'PERCENT', 'baseline_price' => 2.4, 'margin_pct' => 82, 'discount_pct' => 10, 'fixed_price' => null, 'buy_qty' => null, 'get_qty' => null, 'target_pieces' => 90, 'show_photo' => false, 'image_url' => ''],
                    ],
                    'shop_targets' => [['shop_id' => 3, 'target_pieces' => 250, 'challenge_trigger_pct' => null]],
                    'shop_item_targets' => [['shop_id' => 3, 'product_id' => 701, 'target_pieces' => 160], ['shop_id' => 3, 'product_id' => 703, 'target_pieces' => 90]],
                    'analysis_from' => '2026-10-01', 'analysis_to' => '2026-10-31', 'analysis_compare' => true, 'growth_pct' => 12,
                    'margin_pct_default' => 60, 'max_qty_per_ticket' => 40, 'promo_cumulative' => false, 'budget_amount' => 600, 'objective_coef_pct' => 8,
                    'channels' => [['code' => 'flyer', 'budget_amount' => 180, 'agency' => ''], ['code' => 'email', 'budget_amount' => 0, 'agency' => '']],
                    'expenses' => [['label' => 'Impression des flyers', 'date' => '2026-11-12', 'amount' => 142.4], ['label' => 'Plateaux de dégustation', 'date' => '2026-11-17', 'amount' => 170]],
                    'formats' => ['landing'], 'image_url' => '', 'focal_point_y' => 50, 'image_fit' => 'cover',
                    'retroplanning' => [['label' => 'Flyers déposés dans les bureaux', 'days_before_launch' => 5, 'position' => 'production'], ['label' => 'Relance par e-mail', 'days_before_launch' => -14, 'position' => 'consultant_digital']],
                    'lead_keys' => ['3:1201', '3:1204'], 'create_crm_leads' => false], 3),
            $c(15, 3, 'Soupe d’hiver à emporter', 'La soupe du jour et un pain, à emporter le midi.', 'b2c', 'draft', null, null,
                ['draft_step' => 'offer', 'type_code' => 'saisonnalite', 'tone' => 'chaleureux', 'shop_ids' => [3], 'offer_title' => 'La formule soupe', 'offer_items' => [['product_id' => 705, 'label' => 'Soupe du jour 50 cl', 'category' => 'Traiteur', 'mechanic_type' => '', 'baseline_price' => 4.9, 'margin_pct' => 64, 'discount_pct' => null, 'fixed_price' => null, 'buy_qty' => null, 'get_qty' => null, 'target_pieces' => null, 'show_photo' => false, 'image_url' => '']]]),
            $c(9, null, 'Rentrée 2026', 'Le goûter de la rentrée : une viennoiserie et un jus à prix doux.', 'mixte', 'done', '2026-09-01', '2026-09-30', ['type_code' => 'saisonnalite', 'budget_amount' => 9500], 2),
        ],
        'suivis' => [
            14 => ['monitor' => ['budget' => 600, 'allocated' => 450, 'spent' => 312.4, 'ranking' => [['shop_id' => 3, 'pieces' => 184, 'target' => 250, 'attainment' => 73.6, 'growth' => 12.4, 'eligible' => true]], 'funnel' => ['open' => 2, 'won' => 1, 'lost' => 1, 'archived' => 0]],
                'leads' => [['name' => 'Exemple Logistique', 'id_shop' => 3, 'stage_name' => 'Proposition envoyée', 'email' => 'leurre-lead@exemple.be'], ['name' => 'Parc Exemple — bâtiment C', 'id_shop' => 3, 'stage_name' => 'Gagné']]],
            11 => ['monitor' => ['budget' => 12000, 'allocated' => 10400, 'spent' => 7820, 'ranking' => [
                ['shop_id' => 5, 'pieces' => 212, 'target' => 450, 'attainment' => 47.1, 'growth' => 9.8, 'eligible' => false],
                ['shop_id' => 3, 'pieces' => 198, 'target' => 400, 'attainment' => 49.5, 'growth' => 14.2, 'eligible' => true],
                ['shop_id' => 4, 'pieces' => 160, 'target' => 450, 'attainment' => 35.6, 'growth' => -3.1, 'eligible' => false],
                ['shop_id' => 6, 'pieces' => 141, 'target' => 500, 'attainment' => 28.2, 'growth' => 4.4, 'eligible' => false]], 'funnel' => []], 'leads' => []],
        ],
        'suivant' => 16, 'images' => 0, 'ecrit' => [],
    ];
}
function bancCpgEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancCpgFichier(), json_encode($E, JSON_UNESCAPED_UNICODE)); return $E; }
    $x = is_file(bancCpgFichier()) ? json_decode((string) file_get_contents(bancCpgFichier()), true) : null;
    return is_array($x) && isset($x['campagnes']) ? $x : bancCpgEtat(bancCpgDepart());
}

/** Le TF Buddy simulé des campagnes et des supports : [code, corps] ou null si la route n'est pas la sienne. */
function bancCampagnes(string $m, string $chem, array $Q, $b, bool $magasin): ?array
{
    $ok = static fn ($d, int $c = 200) => [$c, ['success' => true, 'data' => $d]];
    if ($m === 'GET' && $chem === '/marketing-material-types') {
        return [200, ['data' => [['code' => 'poster', 'name' => 'Affiche'], ['code' => 'flyer', 'name' => 'Flyer'], ['code' => 'social', 'name' => 'Réseaux sociaux'], ['code' => 'video', 'name' => 'Vidéo'], ['code' => 'guide', 'name' => 'Guide']]]];
    }
    if ($m === 'GET' && $chem === '/shops/3/marketing-materials') {
        $boutique = [['id' => 3, 'name' => 'Gosselies', 'representative_name' => 'LEURRE Responsable', 'city' => 'Gosselies', 'phone' => '+32 71 00 00 00', 'email' => 'leurre-fiche@exemple.be']];
        $s = static fn (int $id, string $t, string $r, string $type, ?string $du, ?string $au, string $url) => ['id' => $id, 'title' => $t, 'slug' => 'm-' . $id, 'summary' => $r, 'url' => $url, 'primary_type' => $type, 'language' => 'fr', 'status' => 'published',
            'publish_at' => $du, 'expires_at' => $au, 'thumbnail_url' => null, 'created_by' => 2, 'updated_by' => 2, 'ulid_str' => '01JBANC' . $id, 'created_at' => ($du ?? '2026-11-01') . ' 09:00:00', 'updated_at' => null, 'shops' => $boutique];
        return [200, ['data' => [
            $s(81, 'Affiches A3 — Bûches de Noël', 'Deux affiches A3 pour la vitrine et le comptoir, avec le prix de la bûche 6 parts et les dates de retrait.', 'poster', '2026-11-25', '2026-12-26', 'https://medias.exemple.be/supports/affiches-buches-a3.pdf'),
            $s(82, 'Flyer bureaux — petit-déjeuner', 'Le flyer à déposer dans les bureaux du zoning : le plateau, les prix d’essai, le QR vers le webshop.', 'flyer', '2026-11-10', null, 'https://medias.exemple.be/supports/flyer-petit-dejeuner.pdf'),
            $s(83, 'Kit réseaux sociaux — Noël', 'Six visuels carrés et trois stories, avec les textes proposés pour Facebook et Instagram.', 'social', '2026-11-28', '2026-12-31', 'https://medias.exemple.be/supports/kit-noel.zip'),
            $s(84, 'Vidéo — dresser la vitrine des fêtes', 'Quatre minutes pour monter la vitrine des fêtes avec le matériel envoyé.', 'video', '2026-11-20', null, 'https://medias.exemple.be/supports/vitrine-fetes.mp4'),
            $s(85, 'Guide de la galette 2027', 'Les dates, la couronne, la fève de l’année et les affichettes de prix.', 'guide', '2026-12-15', '2027-01-20', 'http://medias.exemple.be/supports/guide-galette.pdf'),
        ]]];
    }
    if (!preg_match('#^/panel/shops/3/franchise/campaigns(/builder|/analysis|/(\d+)(/images|/leads)?)?$#', $chem, $x)) { return null; }
    if (!$magasin) { return [404, ['status' => 'error', 'description' => 'ORDER_NOT_FOUND', 'errors' => []]]; }
    $E = bancCpgEtat();
    $b = is_array($b) ? $b : [];
    $suf = $x[1] ?? '';
    if ($suf === '' && $m === 'GET') { return $ok(['campaigns' => $E['campagnes']]); }
    if ($suf === '/builder' && $m === 'GET') { return $ok(['definition' => bancCpgDefinition(), 'references' => bancCpgReferences()]); }
    if (isset($x[2]) && $x[2] !== '' && ($x[3] ?? '') === '' && $m === 'GET') {
        foreach ($E['campagnes'] as $c) {
            if ($c['id'] === (int) $x[2]) {
                $s = $E['suivis'][(string) $c['id']] ?? null;
                return $ok(['campaign' => $c, 'monitor' => $s['monitor'] ?? ['budget' => (float) ($c['brief']['budget_amount'] ?? 0), 'allocated' => 0, 'spent' => 0, 'ranking' => [], 'funnel' => []], 'leads' => $s['leads'] ?? []]);
            }
        }
        return [404, ['status' => 'error', 'description' => 'CAMPAIGN_NOT_FOUND']];
    }
    if ($suf === '' && $m === 'POST') {
        $connus = ['id', 'version', 'name', 'description', 'client_target', 'status', 'starts_on', 'ends_on', 'brief', 'generate_leads'];
        if (array_diff(array_keys($b), $connus)) { return [422, ['status' => 'error', 'description' => 'VALIDATION_ERROR', 'errors' => ['field' => implode(',', array_diff(array_keys($b), $connus))]]]; }
        $champs = bancCpgDefinition()['fields'];
        foreach (array_keys((array) ($b['brief'] ?? [])) as $k) { if ($k !== 'draft_step' && !isset($champs[$k])) { return [422, ['status' => 'error', 'description' => 'VALIDATION_ERROR', 'errors' => ['field' => 'brief.' . $k]]]; } }
        if (($b['status'] ?? 'draft') !== 'draft' && (empty($b['starts_on']) || empty($b['ends_on']))) { return [422, ['status' => 'error', 'description' => 'VALIDATION_ERROR', 'errors' => ['field' => 'starts_on']]]; }
        $id = (int) ($b['id'] ?? 0);
        $E['ecrit'][] = ['POST', $chem, $b];
        if ($id === 0) {
            $id = $E['suivant']++;
            $E['campagnes'][] = ['id' => $id, 'version' => 1, 'id_shop' => 3] + array_intersect_key($b, array_flip(['name', 'description', 'client_target', 'status', 'starts_on', 'ends_on'])) + ['brief' => (array) ($b['brief'] ?? [])];
            bancCpgEtat($E);
            return $ok(['id' => $id, 'version' => 1]);
        }
        foreach ($E['campagnes'] as &$c) {
            if ($c['id'] !== $id) { continue; }
            if ($c['id_shop'] !== 3) { return [403, ['status' => 'error', 'description' => 'CAMPAIGN_READ_ONLY']]; }
            if ((int) ($b['version'] ?? 0) !== $c['version']) { return [409, ['status' => 'error', 'description' => 'CAMPAIGN_VERSION_CONFLICT']]; }
            $c = array_merge($c, array_intersect_key($b, array_flip(['name', 'description', 'client_target', 'status', 'starts_on', 'ends_on'])), ['brief' => (array) ($b['brief'] ?? $c['brief'])]);
            $c['version']++;
            $v = $c['version'];
            unset($c);
            bancCpgEtat($E);
            return $ok(['id' => $id, 'version' => $v]);
        }
        unset($c);
        return [404, ['status' => 'error', 'description' => 'CAMPAIGN_NOT_FOUND']];
    }
    if ($suf === '/analysis' && $m === 'POST') {
        $br = (array) ($b['brief'] ?? []);
        $g = (float) ($br['growth_pct'] ?? 0);
        $rows = $prev = $sug = [];
        foreach ((array) ($br['offer_items'] ?? []) as $i => $it) {
            $p = (int) ($it['product_id'] ?? 0);
            if ($p <= 0) { continue; }
            $n = 120 + 37 * $i + ($p % 7) * 9;
            $avant = (int) round($n * 0.92);
            $rows[] = ['shop_id' => 3, 'product_id' => $p, 'pieces' => $n, 'suggested_target' => (int) round($n * (1 + $g / 100))];
            $prev[] = ['shop_id' => 3, 'product_id' => $p, 'pieces' => $avant];
            $sug[] = ['shop_id' => 3, 'product_id' => $p, 'target_pieces' => (int) round($n * (1 + $g / 100))];
        }
        return $ok(['rows' => $rows, 'previous' => $prev, 'suggestions' => $sug]);
    }
    if (($x[3] ?? '') === '/images' && $m === 'POST') {
        $E['images']++;
        $E['ecrit'][] = ['POST', $chem, ['image' => strlen((string) ($b['image'] ?? '')) . ' octets']];
        bancCpgEtat($E);
        return $ok(['url' => 'https://medias.exemple.be/campagnes/' . (int) $x[2] . '/photo-' . $E['images'] . '.jpg', 'attachment_id' => 900 + $E['images']]);
    }
    return null;
}
