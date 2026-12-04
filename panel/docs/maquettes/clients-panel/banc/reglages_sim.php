<?php
declare(strict_types=1);

/*
 * Le banc : TF Buddy simulé pour les Réglages de la roue (03/12/2026, module 13 du transfert ; panel/src/reglages_tfb.php).
 * La caisse des commandes en ligne (`order-printer`), l'imprimante d'étiquettes, les jours des menus, les prix des produits
 * composés, les modèles de messages, la personne connectée (57) et l'abonnement (licence, factures, Stripe simulé).
 * Données FICTIVES. Il garde ses écritures (banc-reglages.json) ; GET /banc/reglages-raz le remet à zéro.
 * Les leurres (LEURRE) : la clé, le mot de passe, le PIN d'administration et le jeton d'un appareil ; le PIN, le mot de
 * passe, le jeton et le taux horaire de la personne ; une facture d'un autre magasin et une d'un autre forfait — rien de
 * cela ne doit arriver au navigateur.
 */

function bancRglFichier(): string { return sys_get_temp_dir() . '/banc-reglages.json'; }
function bancRglDepart(): array
{
    $app = static fn (int $id, string $nom, string $type) => ['id' => $id, 'id_shop' => 3, 'name' => $nom, 'type' => $type, 'login' => 'LEURRE-LOGIN-' . $id,
        'password' => 'LEURRE-MDP', 'device_connection_key' => 'LEURRE-CLE', 'admin_pin' => 'LEURRE-PIN', 'refresh_token' => 'LEURRE-JETON', 'is_active' => 1];
    $modele = static function (int $id, string $type, string $loc): array {
        $txt = ['invoice' => ['Facture [[ invoice_number ]] — [[ franchise_name ]]', '<p>Bonjour [[ client_contact_name ]],</p><p>Veuillez trouver ci-joint la facture [[ invoice_number ]] du [[ invoiced_date ]], d’un montant de [[ total_ttc ]], à payer avant le [[ due_date ]] sur le compte [[ iban ]].</p><p>Bien à vous,<br>[[ franchise_name ]]</p>'],
            'offer' => ['Votre offre [[ offer_number ]]', '<p>Bonjour [[ client_contact_name ]],</p><p>Voici notre offre [[ offer_number ]] pour un total de [[ total_ttc ]].</p><p>[[ franchise_name ]] — [[ franchise_phone ]]</p>'],
            'material_order' => ['Commande de [[ franchise_name ]]', '<p>Bonjour,</p><p>Voici notre commande, à livrer le [[ delivery_date ]].</p><p>[[ franchise_name ]]</p>'],
            'soft_payment_reminder' => ['Petit rappel de paiement', '<p>Bonjour [[ client_name ]],</p><p>Sauf erreur de notre part, les factures suivantes restent ouvertes : [[ dates_and_invoice_numbers ]].</p><p>[[ franchise_name ]]</p>'],
            'hard_payment_reminder' => ['Rappel : factures impayées', '<p>Bonjour [[ client_name ]],</p><p>Malgré notre premier rappel, les factures [[ dates_and_invoice_numbers ]] ne sont pas réglées. Merci de régulariser sous 8 jours.</p><p>[[ franchise_name ]]</p>']][$type];
        // Le type en majuscules, comme TF Buddy le rend (`INVOICE`, `SOFT_PAYMENT_REMINDER`, vu le 04/12/2026 en GET réel) ;
        // la langue en minuscules, comme lui aussi. Il se demande en minuscules (`?type=invoice&locale=fr`, comme le panel).
        return ['id' => $id, 'id_shop' => 3, 'email_type' => strtoupper($type), 'locale' => $loc, 'subject' => $txt[0], 'body' => $txt[1],
            'franchisor_additional_body' => '<p>L’Atelier By — boulangerie artisanale.</p>', 'franchisee_additional_body' => $type === 'invoice'
                // Le complément mis en forme au panel TF Buddy (Summernote : gras, couleur, lien, liste) ; le leurre (script,
                // onerror, lien javascript:) ne doit jamais arriver au navigateur ni repartir vers TF Buddy (04/12/2026, E4).
                ? '<p>Merci pour votre <b>confiance</b> ! <span style="color: rgb(156, 0, 0); font-family: Arial;">Paiement à 14 jours.</span></p><ul><li>Virement : voir ci-dessus</li><li>En magasin : <a href="https://exemple.be/paiement" target="_blank">notre page</a></li></ul><p><img src="x" onerror="alert(\'LEURRE\')"><a href="javascript:alert(1)">Contact</a><script>alert("LEURRE")</script></p>'
                : '',
            'bc' => $type === 'invoice' ? 'compta@exemple.be' : '', 'bcc' => ''];
    };
    $M = []; $id = 300;
    foreach (['invoice', 'offer', 'material_order', 'soft_payment_reminder', 'hard_payment_reminder'] as $t) { foreach (['fr', 'nl', 'en', 'pl'] as $l) { $M[] = $modele(++$id, $t, $l); } }
    // Le modèle d'un autre magasin (le même type) : l'écran ne doit jamais le lire ni l'écrire.
    $M[] = ['id' => 999, 'id_shop' => 5, 'email_type' => 'INVOICE', 'locale' => 'fr', 'subject' => 'LEURRE autre magasin', 'body' => 'LEURRE', 'franchisor_additional_body' => '', 'franchisee_additional_body' => 'LEURRE', 'bc' => 'leurre@exemple.be', 'bcc' => ''];
    $fac = static fn (string $sid, string $le, float $m, string $st, string $pkg = 'sklep', string $ext = '3') => ['package_code' => $pkg, 'external_id' => $ext, 'stripe_invoice_id' => $sid,
        'created_at' => $le . ' 08:00:00', 'amount_due' => $m, 'currency' => 'eur', 'status' => $st, 'invoice_pdf_url' => 'https://pay.stripe.com/invoice/acct_banc/' . $sid . '/pdf',
        'hosted_invoice_url' => 'https://invoice.stripe.com/i/acct_banc/' . $sid, 'customer_email' => 'LEURRE@exemple.be'];
    return [
        'imprimante' => 12,
        'appareils' => [$app(12, 'Caisse comptoir', 'pos'), $app(14, 'Caisse terrasse', 'pos'), $app(21, 'Tablette cuisine', 'kitchen_tablet')],
        'etiquettes' => ['device_id' => null, 'auto_receipts' => false],
        'menus' => [1, 2, 3, 4, 5],
        'composes' => ['can_manage' => true, 'inventory_ready' => false, 'prices' => ['L' => '9.90', 'XL' => '12.90', 'XXL' => '15.90']],
        'modeles' => $M,
        'moi' => ['id' => 57, 'id_shop' => 3, 'name' => 'Sandra', 'surname' => 'Exemple', 'display_name' => '', 'login' => 'sandra.exemple', 'phone' => '+32 470 00 00 57',
            'email' => 'sandra@exemple.be', 'lang_code' => 'fr', 'create_timestamp' => '2024-03-04 09:00:00', 'production_area_name' => 'Comptoir',
            'pin' => 'LEURRE-PIN', 'password' => 'LEURRE-MDP', 'refresh_token' => 'LEURRE-JETON', 'money_per_hour' => 'LEURRE-TAUX',
            'positions' => [['id' => 1, 'name' => 'Responsable de magasin', 'level_name' => 'Confirmée', 'description' => 'Ouvre et ferme le magasin, tient la caisse et l’équipe.']],
            'competencies' => [['id' => 8, 'name' => 'Clôture de caisse', 'category_name' => 'Caisse', 'subcategory_name' => 'Fin de journée', 'verification_method' => 'Observation', 'created_at' => '2025-05-12 10:00:00'],
                ['id' => 9, 'name' => 'Accueil client au comptoir', 'category_name' => 'Vente', 'subcategory_name' => 'Comptoir', 'verification_method' => 'Mise en situation', 'created_at' => '2025-02-03 10:00:00']]],
        'licence' => ['license_status' => 'past_due', 'valid_until' => '2026-11-30', 'trial_end' => null, 'grace_period_until' => '2026-12-14', 'enabled_modules' => ['LEURRE'], 'last_billing_sync_at' => '2026-12-03 06:00:00'],
        'factures' => [$fac('in_1BancAAAA0001', '2026-12-01', 149.00, 'open'), $fac('in_1BancAAAA0002', '2026-11-01', 149.00, 'paid'), $fac('in_1BancAAAA0003', '2026-10-01', 149.00, 'paid'),
            $fac('in_1BancLEURRE05', '2026-12-01', 149.00, 'open', 'sklep', '5'), $fac('in_1BancLEURREPK', '2026-12-01', 39.00, 'open', 'LEURRE-forfait', '3')],
    ];
}
function bancRglEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancRglFichier(), json_encode($E, JSON_UNESCAPED_UNICODE)); return $E; }
    $x = is_file(bancRglFichier()) ? json_decode((string) file_get_contents(bancRglFichier()), true) : null;
    return is_array($x) && isset($x['modeles']) ? $x : bancRglEtat(bancRglDepart());
}
/** La dernière écriture reçue (corps tel que TF Buddy le reçoit), pour les vérifications du banc. */
function bancRglEcrit(string $quoi, $b): void { file_put_contents(sys_get_temp_dir() . '/banc-reglages-ecrit.json', json_encode(['quoi' => $quoi, 'corps' => $b], JSON_UNESCAPED_UNICODE)); }

function bancReglages(string $m, string $chem, array $Q, $b, bool $magasin): ?array
{
    $miens = ['/panel/shops/3/order-printer', '/shops/3/product-label-printing/settings', '/shops/3/product-menu-availability', '/shops/3/combined-product-settings', '/shops/3/email-templates'];
    // Les autres personnes que 57 (04/12/2026, lot 4) : l'équipe du banc (personnel_sim.php), lue aussi par le compte du cockpit.
    $vise = in_array($chem, $miens, true) || preg_match('#^/(email-templates/\d+|employees/57|panel/billing/[a-z-]+)$#', $chem) === 1;
    if (!$vise) { return null; }
    // Les modèles se lisent sans connexion chez TF Buddy (constaté dans sa spécification) ; le reste demande le compte du magasin.
    if (!$magasin && $chem !== '/shops/3/email-templates') { return [401, ['status' => 401, 'error' => 'INVALID_TOKEN']]; }
    $E = bancRglEtat();
    $b = is_array($b) ? $b : [];
    switch ($chem) {
        case '/panel/shops/3/order-printer':
            if ($m === 'PUT') {
                $ids = array_column(array_filter($E['appareils'], static fn ($a) => $a['type'] === 'pos'), 'id');
                if (!in_array($b['device_id'] ?? null, $ids, true)) { return [422, ['description' => 'ORDER_PRINTER_DEVICE_INVALID']]; }
                $E['imprimante'] = $b['device_id']; bancRglEtat($E); bancRglEcrit('imprimante', $b);
            }
            return [200, ['success' => true, 'data' => ['device_id' => $E['imprimante'], 'devices' => $E['appareils']]]];
        case '/shops/3/product-label-printing/settings':
            if ($m === 'PUT') { $E['etiquettes'] = ['device_id' => $b['device_id'] ?? null, 'auto_receipts' => (bool) ($b['auto_receipts'] ?? false)]; bancRglEtat($E); bancRglEcrit('etiquettes', $b); }
            return [200, $E['etiquettes'] + ['devices' => $E['appareils']]];
        case '/shops/3/product-menu-availability':
            if ($m === 'PUT') { $E['menus'] = array_values(array_unique(array_map('intval', (array) ($b['menu_available_days'] ?? [])))); sort($E['menus']); bancRglEtat($E); bancRglEcrit('menus', $b); }
            return [200, ['data' => ['menu_available_days' => $E['menus'], 'current_date' => date('Y-m-d')]]];
        case '/shops/3/combined-product-settings':
            if ($m === 'PUT') { $E['composes']['prices'] = $b['prices'] ?? []; bancRglEtat($E); bancRglEcrit('composes', $b); }
            return [200, ['data' => $E['composes']]];
        case '/shops/3/email-templates':
            // Le type demandé sans la casse (TF Buddy l'accepte en minuscules et le rend en majuscules) ; l'état d'un banc
            // d'avant (types en minuscules, banc-reglages.json) se lit pareil.
            foreach ($E['modeles'] as $x) {
                if ($x['id_shop'] === 3 && strtolower($x['email_type']) === strtolower((string) ($Q['type'] ?? '')) && $x['locale'] === ($Q['locale'] ?? 'fr')) {
                    unset($x['id_shop']);   // TF Buddy ne le rend pas (vu le 04/12/2026)
                    $x['email_type'] = strtoupper($x['email_type']);
                    return [200, $x];
                }
            }
            return [200, ['status' => 'success', 'message' => 'Invalid type parameter', 'error' => 'type']];
    }
    if (preg_match('#^/email-templates/(\d+)$#', $chem, $x) && $m === 'PATCH') {
        // Comme TF Buddy : aucune vérification du magasin (le cockpit la fait avant).
        foreach ($E['modeles'] as &$t) {
            if ($t['id'] === (int) $x[1]) {
                foreach (['email_bc' => 'bc', 'email_bcc' => 'bcc', 'franchisee_additional_body' => 'franchisee_additional_body', 'subject_content' => 'subject', 'body_content' => 'body'] as $k => $c) { if (array_key_exists($k, $b)) { $t[$c] = $b[$k]; } }
            }
        }
        unset($t);
        bancRglEtat($E); bancRglEcrit('modele ' . $x[1], $b);
        return [204, ['status' => 'success']];
    }
    if (preg_match('#^/employees/(\d+)$#', $chem, $x)) {
        // Les autres personnes : l'équipe du banc (personnel_sim.php, 04/12/2026 : elles y étaient masquées par ce 404).
        if ((int) $x[1] !== 57) { return null; }
        if ($m === 'PATCH') { $E['moi']['lang_code'] = (string) ($b['lang_code'] ?? 'fr'); bancRglEtat($E); bancRglEcrit('langue', $b); }
        return [200, ['data' => $E['moi']]];
    }
    switch ($chem) {
        case '/panel/billing/status': return [200, ['data' => $E['licence']]];
        case '/panel/billing/invoices': return [200, ['data' => ['data' => $E['factures']]]];
        case '/panel/billing/portal-session': $E['portail'] = true; bancRglEtat($E); bancRglEcrit('portail', $b); return [200, ['data' => ['url' => 'https://billing.stripe.com/p/session/banc_portail']]];
        case '/panel/billing/checkout-session': bancRglEcrit('souscrire', $b); return [200, ['data' => ['url' => 'https://checkout.stripe.com/c/pay/cs_test_banc_abo']]];
        case '/panel/billing/reconcile':
            // Le banc : le portail ouvert vaut paiement, la licence redevient active.
            if (($E['licence']['license_status'] ?? '') === 'past_due' && !empty($E['portail'])) { $E['licence']['license_status'] = 'active'; $E['licence']['valid_until'] = '2026-12-31'; bancRglEtat($E); }
            return [200, ['data' => ['status' => $E['licence']['license_status']]]];
    }
    return [405, ['description' => 'METHOD_NOT_ALLOWED']];
}
