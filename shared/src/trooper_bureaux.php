<?php

declare(strict_types=1);

/**
 * Les bureaux pour Trooper (12/12/2026, lot 1 des bureaux) : ce que le cockpit sert à Trooper (dépôt WSB) sur les
 * demandes de bureau, sous le jeton Bureaux (trooper_jeton_bureaux, shared/src/trooper_service.php, trooperBureauxPermise) ;
 * le jeton de Trooper lit les mêmes GET, jamais le PUT. Une session du siège y a accès comme à toute route du cockpit.
 *
 *   GET /trooper/bureaux?jours=N                   la liste légère : leads Meta (mar_md_lead) reçus et demandes du
 *                                                  questionnaire (panel_bureau_dev) créées depuis N jours (1 à 90, 60 par
 *                                                  défaut), toutes boutiques, au plus 2000 de chaque. Ni nom de contact,
 *                                                  ni e-mail, ni téléphone, ni adresse, ni lien « capacité » (jeton=).
 *   GET /trooper/bureaux/meta/{id}                 un lead, avec ses coordonnées et ses réponses ; 404 sinon
 *   GET /trooper/bureaux/questionnaire/{id}        une demande, avec ses coordonnées ; 404 sinon
 *   PUT /trooper/bureaux/meta/{id} {shopId}        relier un lead encore « à attribuer » à un magasin (wr_md_lead_put) :
 *                                                  200 ; 422 {error: corps} si le corps n'est pas exactement {shopId},
 *                                                  422 {error: magasin inconnu} ; 404 ; 409 {error: deja_relie, magasin}
 *                                                  s'il ne l'est plus, sans rien changer.
 *
 * Rien ne se crée ici : ni questionnaire (GET /dashboard/bureaux-dev en ouvre un, avec son lien « capacité » : jamais
 * appelé), ni ligne, ni appel à TF Buddy. mdTables() et ensureBureauxDevTables() créent des tables, pas des lignes.
 * Les dates sont celles de la base (heure du serveur), « AAAA-MM-JJ HH:MM:SS ».
 * Tests : php shared/bin/tests_trooper_bureaux.php
 */

/** Les jours de livraison d'une demande (1 = lundi, comme TF Buddy), en toutes lettres. */
const TBX_JOURS = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];

/** Un texte d'une ligne ou de ses données : '' s'il manque ou n'est pas un scalaire. */
function tbxTexte(mixed $v): string
{
    return is_scalar($v) ? (string) $v : '';
}

/** Une date de la base, ou null. */
function tbxDate(mixed $v): ?string
{
    return is_string($v) && $v !== '' ? $v : null;
}

/** Les données d'une demande du questionnaire (JSON) : un tableau, vide si elles sont vides ou illisibles. */
function tbxDonnees(array $row): array
{
    $d = json_decode(tbxTexte($row['donnees'] ?? ''), true);
    return is_array($d) ? $d : [];
}

/**
 * L'échéance du retard d'un lead (« AAAA-MM-JJ HH:MM:SS ») : l'instant où il est (ou sera) en retard selon les règles du
 * cockpit (mdRetard) : envoyé à l'ERP et pas vu après relanceH heures, vu mais pas rappelé après escaladeH heures ; null
 * s'il ne peut pas l'être (pas envoyé, déjà contacté…). Trooper la compare à son heure : passée, le lead est en retard.
 */
function tbxRetard(array $l, array $reg): ?string
{
    if (($l['etat'] ?? '') !== 'envoye' || empty($l['envoye_le'])) { return null; }
    $env = strtotime((string) $l['envoye_le']);
    if ($env === false) { return null; }
    $s = tbxTexte($l['statut_erp'] ?? '');
    $h = match ($s === '' ? 'nouveau' : $s) {
        'nouveau' => (int) ($reg['sms']['relanceH'] ?? 2),
        'vu' => (int) ($reg['sms']['escaladeH'] ?? 24),
        default => null,
    };
    return $h === null ? null : date('Y-m-d H:i:s', $env + $h * 3600);
}

/**
 * Un lead Meta pour la liste légère : ni contact, ni e-mail, ni téléphone. `motif` : celui du cockpit tant que le lead
 * est « à attribuer », '' ensuite ; `statut` : le statut relu dans l'ERP ('' s'il n'y est pas). `$t` : l'heure de la
 * lecture (le retard est une échéance, il n'en dépend pas).
 */
function tbxLead(array $row, array $reg, int $t, array $mags): array
{
    $shop = $row['shop_id'] ?? null;
    $shop = $shop !== null && (string) $shop !== '' ? (string) $shop : null;
    $etat = tbxTexte($row['etat'] ?? '');
    $erp = tbxTexte($row['erp_id'] ?? '');
    $lien = (string) ($reg['erp']['lienLead'] ?? '');
    return [
        'source' => 'meta', 'id' => (int) $row['id'], 'shopId' => $shop,
        'magasin' => $shop !== null ? (string) ($mags[$shop]['nom'] ?? $shop) : null,
        'entreprise' => tbxTexte($row['entreprise'] ?? ''), 'cp' => tbxTexte($row['cp'] ?? ''), 'etat' => $etat,
        'motif' => $etat === 'a_attribuer' ? tbxTexte($row['motif'] ?? '') : '', 'statut' => tbxTexte($row['statut_erp'] ?? ''),
        'recu' => tbxTexte($row['recu_le'] ?? ''), 'envoye' => tbxDate($row['envoye_le'] ?? null), 'vu' => tbxDate($row['vu_le'] ?? null),
        'contacte' => tbxDate($row['contacte_le'] ?? null), 'connecte' => tbxDate($row['connecte_le'] ?? null),
        'retard' => tbxRetard($row, $reg),
        'lien' => $erp !== '' && $lien !== '' ? str_replace('{erp_id}', rawurlencode($erp), $lien) : null,
    ];
}

/**
 * Une demande du questionnaire pour la liste légère : `entreprise` est la société, sinon le bureau, sinon '' (données
 * vides ou illisibles comprises : la demande paraît quand même). `statut` : a_valider, cree, rejoint, refuse, hors_zone,
 * reprise (BDV_STATUTS).
 */
function tbxDemande(array $row): array
{
    $d = tbxDonnees($row);
    $societe = tbxTexte($d['societe'] ?? '');
    return [
        'source' => 'questionnaire', 'id' => (int) $row['id'], 'shopId' => tbxTexte($row['shop_id'] ?? ''),
        'entreprise' => $societe !== '' ? $societe : tbxTexte($d['bureau'] ?? ''), 'cp' => tbxTexte($d['cp'] ?? ''),
        'statut' => tbxTexte($row['statut'] ?? ''), 'recu' => tbxTexte($row['cree_le'] ?? ''), 'traite' => tbxDate($row['traite_le'] ?? null),
    ];
}

/** GET /trooper/bureaux?jours=N : la liste légère, toutes boutiques, sans rien créer. */
function tbxListe(): array
{
    mdTables();
    ensureBureauxDevTables();
    $q = (string) ($_GET['jours'] ?? '');
    $jours = ctype_digit($q) ? max(1, min(90, (int) $q)) : 60;
    $t = time();
    $depuis = date('Y-m-d H:i:s', $t - $jours * 86400);
    $reg = mdReglages();
    $mags = mdMagasins();
    // Les seules colonnes de la liste : jamais les coordonnées, les réponses ni ce qui est parti dans l'ERP.
    $leads = Db::rows('SELECT id, shop_id, entreprise, cp, etat, motif, statut_erp, recu_le, envoye_le, vu_le, contacte_le, connecte_le, erp_id'
        . ' FROM mar_md_lead WHERE recu_le >= ? ORDER BY recu_le DESC LIMIT 2000', [$depuis]);
    $demandes = Db::rows('SELECT id, shop_id, statut, cree_le, traite_le, donnees FROM panel_bureau_dev WHERE cree_le >= ? ORDER BY cree_le DESC LIMIT 2000', [$depuis]);
    return ['lu' => date('Y-m-d H:i:s', $t), 'jours' => $jours,
        'leads' => array_values(array_map(static fn (array $l) => tbxLead($l, $reg, $t, $mags), $leads)),
        'demandes' => array_values(array_map('tbxDemande', $demandes))];
}

/** GET /trooper/bureaux/meta/{id} : un lead, ses coordonnées et ses réponses aux questions du formulaire. */
function tbxLeadDetail(int $id): array
{
    mdTables();
    $l = Db::row('SELECT * FROM mar_md_lead WHERE id = ?', [$id]);
    if ($l === null) { http_response_code(404); return ['error' => 'introuvable']; }
    $f = mdForm(tbxTexte($l['form_id'] ?? '')) ?? [];
    $reponses = [];
    foreach (mdJson($l['reponses_json'] ?? null) as $r) {
        if (!is_array($r)) { continue; }
        $reponses[] = ['question' => tbxTexte($r['label'] ?? ($r['key'] ?? '')), 'reponse' => tbxTexte($r['valeur'] ?? '')];
    }
    $lead = tbxLead($l, mdReglages(), time(), mdMagasins()) + [
        'contact' => tbxTexte($l['contact'] ?? ''), 'email' => tbxTexte($l['email'] ?? ''), 'telephone' => mdTelLisible(tbxTexte($l['telephone'] ?? '')),
        'form' => tbxTexte($f['nom'] ?? ''), 'campagne' => tbxTexte($l['campagne'] ?? ''), 'annonce' => tbxTexte($l['annonce'] ?? ''),
        'sms' => tbxDate($l['sms_le'] ?? null), 'smsRelances' => (int) ($l['sms_relances'] ?? 0),
    ];
    return ['lead' => $lead, 'reponses' => $reponses];
}

/** GET /trooper/bureaux/questionnaire/{id} : une demande et ses coordonnées (sans le logo ni les données brutes). */
function tbxDemandeDetail(int $id): array
{
    ensureBureauxDevTables();
    $r = Db::row('SELECT * FROM panel_bureau_dev WHERE id = ?', [$id]);
    if ($r === null) { http_response_code(404); return ['error' => 'introuvable']; }
    $d = tbxDonnees($r);
    $jours = [];
    foreach (is_array($d['jours'] ?? null) ? $d['jours'] : [] as $j) {
        if (is_scalar($j) && isset(TBX_JOURS[(int) $j])) { $jours[] = TBX_JOURS[(int) $j]; }
    }
    return ['demande' => tbxDemande($r) + [
        'personne' => trim(tbxTexte($d['prenom'] ?? '') . ' ' . tbxTexte($d['nom'] ?? '')), 'fonction' => tbxTexte($d['fonction'] ?? ''),
        'email' => tbxTexte($d['email'] ?? ''), 'tel' => tbxTexte($d['tel'] ?? ''), 'adresse' => tbxTexte($d['adresse'] ?? ''),
        'ville' => tbxTexte($d['ville'] ?? ''), 'personnes' => is_numeric($d['personnes'] ?? null) ? (int) $d['personnes'] : 0,
        'jours' => array_values(array_unique($jours)), 'remarque' => tbxTexte($d['remarque'] ?? ''),
    ]];
}

/**
 * PUT /trooper/bureaux/meta/{id} {shopId} : relier un lead encore « à attribuer » à un magasin. Le corps et le magasin
 * sont vérifiés avant tout ; le lead est relu ; s'il n'est plus « à attribuer » (relié au cockpit, ou attribué par un
 * mapping entre la lecture de Trooper et ce PUT) : 409 avec le magasin qui l'a, rien ne change. Sinon wr_md_lead_put,
 * comme le cockpit (le lead part à l'ERP si l'envoi est allumé) : 200 et ce qu'il rend.
 */
function tbxRelier(int $id): array
{
    $b = body();
    if (array_keys($b) !== ['shopId']) { http_response_code(422); return ['error' => 'corps']; }
    $mags = mdMagasins();
    $s = $b['shopId'];
    if (!is_string($s) || $s === '' || !isset($mags[$s])) { http_response_code(422); return ['error' => 'magasin inconnu']; }
    mdTables();
    $l = Db::row('SELECT id, etat, shop_id FROM mar_md_lead WHERE id = ?', [$id]);
    if ($l === null) { http_response_code(404); return ['error' => 'introuvable']; }
    if (($l['etat'] ?? '') !== 'a_attribuer') {
        $a = tbxTexte($l['shop_id'] ?? '');
        http_response_code(409);
        return ['error' => 'deja_relie', 'magasin' => $a !== '' ? (string) ($mags[$a]['nom'] ?? $a) : ''];
    }
    $r = wr_md_lead_put($id);
    if (($r['ok'] ?? false) === true) { http_response_code(200); }   // Trooper ne tient pour réussi que le 200
    return $r;
}

/** Les routes /trooper/bureaux… ; null hors d'elles. `{id}` : 1 à 10 chiffres. */
function tbxRoute(string $method, string $path): ?array
{
    if ($path !== '/trooper/bureaux' && !str_starts_with($path, '/trooper/bureaux/')) { return null; }
    if ($method === 'GET' && $path === '/trooper/bureaux') { return tbxListe(); }
    if (preg_match('~^/trooper/bureaux/(meta|questionnaire)/([0-9]{1,10})$~D', $path, $m)) {
        $id = (int) $m[2];
        if ($method === 'GET') { return $m[1] === 'meta' ? tbxLeadDetail($id) : tbxDemandeDetail($id); }
        if ($method === 'PUT' && $m[1] === 'meta') { return tbxRelier($id); }
    }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}
