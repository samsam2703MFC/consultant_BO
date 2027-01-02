<?php
declare(strict_types=1);

/*
 * La gestion de l'espace investisseurs, pour le siège (/invest/gestion/) : publier un emplacement et l'avis de l'équipe,
 * relire la présentation d'un candidat, fixer les conditions, ouvrir un compte, suivre les prêts et les actions, noter
 * l'accord écrit d'un franchisé. Une session du siège est exigée ICI, même quand le cockpit est en accès ouvert.
 */

/** Un texte reçu, coupé des deux côtés ; trop long : null. */
function investTexte(array $b, string $k, int $max): ?string
{
    $v = trim(is_scalar($b[$k] ?? '') ? (string) ($b[$k] ?? '') : '');
    return mb_strlen($v) > $max ? null : $v;
}

/** Une date AAAA-MM-JJ qui existe, sinon null. */
function investDate(mixed $v): ?string
{
    return is_string($v) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $v : null;
}

function investGestion(): array
{
    $crm = investCrm(); $R = investReglages(); $pres = investPresentations(); $pl = investPlacements();
    $P = array_column(Db::rows('SELECT * FROM inv_projet'), null, 'opp_id'); $cr = [];
    foreach (Db::rows('SELECT c.*, k.nom FROM inv_creneau c LEFT JOIN inv_compte k ON k.id = c.compte_id WHERE c.debut > NOW() ORDER BY c.debut') as $c) { $cr[(int) $c['opp_id']][] = ['id' => (int) $c['id'], 'debut' => $c['debut'], 'lieu' => $c['lieu'], 'nom' => $c['nom']]; }
    $projets = [];
    foreach ($crm['emplacements'] as $e) {
        $id = $e['id']; $x = $P[$id] ?? []; $c = $e['candidat']; $pr = $c !== null ? ($pres[$c['id']] ?? null) : null; $avis = $c !== null && (int) ($x['avis_candidat_id'] ?? 0) === $c['id'];
        $projets[] = $e + ['publie' => !empty($x['publie']), 'ouvertureChoisie' => $x['ouverture'] ?? null, 'parking' => isset($x['parking']) ? (int) $x['parking'] : null, 'shopId' => $x['shop_id'] ?? null,
            'pointFort' => $avis ? $x['point_fort'] : '', 'pointSuivre' => $avis ? $x['point_suivre'] : '',
            'reuni' => investReuni($R, array_filter($pl, static fn (array $p): bool => $p['oppId'] === $id)), 'creneaux' => $cr[$id] ?? [],
            'presentation' => $pr === null ? null : ['statut' => $pr['statut'], 'motif' => $pr['motif'], 'contenu' => $pr['brouillon'], 'enLigne' => $pr['publie'] !== null, 'envoyeLe' => $pr['envoye_le'], 'cv' => investDocuments('candidat', (string) $c['id'])[0]['id'] ?? null],
            'documents' => investDocuments('projet', (string) $id)];
    }
    $mag = array_column(Db::rows('SELECT * FROM inv_magasin'), null, 'shop_id'); $rap = [];
    foreach (Db::rows('SELECT shop_id, mois, resume, actions, publie FROM inv_rapport ORDER BY mois DESC') as $r) { $rap[$r['shop_id']][] = ['mois' => $r['mois'], 'resume' => $r['resume'], 'actions' => $r['actions'], 'publie' => (bool) $r['publie']]; }
    $magasins = [];
    foreach (viMagasins() as $sid => $m) { $sid = (string) $sid; $magasins[] = ['id' => $sid, 'nom' => $m['court'], 'accord' => !empty($mag[$sid]['accord']), 'accordLe' => $mag[$sid]['accord_le'] ?? null, 'rapports' => $rap[$sid] ?? [], 'documents' => investDocuments('magasin', $sid)]; }
    return ['reglages' => $R, 'etapes' => $crm['etapes'], 'crmMuet' => $crm['muet'], 'crmLu' => $crm['lu'], 'projets' => $projets, 'placements' => $pl, 'magasins' => $magasins,
        'actions' => ['vendues' => investActionsVendues(), 'reste' => investActionsReste($R)],
        'demandes' => array_map(static fn (array $d): array => ['reponses' => json_decode((string) $d['reponses'], true), 'mobile' => investMobile($d['telephone']) !== null] + $d,
            Db::rows("SELECT id, nom, telephone, email, montant, region, cree_le, reponses, proposition, rappel FROM inv_demande WHERE statut = 'nouvelle' ORDER BY id DESC")),
        'comptes' => array_map(static fn (array $c): array => ['id' => (int) $c['id'], 'role' => $c['role'], 'candidatId' => $c['candidat_id'] !== null ? (int) $c['candidat_id'] : null, 'nom' => $c['nom'], 'email' => $c['email'], 'telephone' => $c['telephone'], 'mobile' => investMobile($c['telephone']) !== null,
            'actif' => (bool) $c['actif'], 'pret' => $c['mdp_hash'] !== null, 'derniere' => $c['derniere_le'], 'documents' => investDocuments('compte', (string) $c['id'])], Db::rows('SELECT * FROM inv_compte ORDER BY nom')),
        'documents' => ['type' => investDocuments('type'), 'marque' => investDocuments('marque')], 'vues' => (object) investVues()];
}

function investGestionProjet(int $opp, array $b, string $qui): array
{
    $e = investEmplacements()[$opp] ?? null;
    if ($e === null) { return investErreur(404, 'Cet emplacement n’est plus au CRM.'); }
    $f = investTexte($b, 'pointFort', 600); $s = investTexte($b, 'pointSuivre', 600);
    $ouv = ($b['ouverture'] ?? '') === '' || $b['ouverture'] === null ? null : investDate($b['ouverture']);
    if ($f === null || $s === null) { return investErreur(422, 'Point fort et point à suivre : 600 caractères au plus.'); }
    if ($ouv === null && !empty($b['ouverture'])) { return investErreur(422, 'Date d’ouverture illisible.'); }
    $park = is_numeric($b['parking'] ?? null) && $b['parking'] >= 0 && $b['parking'] <= 5000 ? (int) $b['parking'] : null;
    $shop = investTexte($b, 'shopId', 20) ?: null;
    if ($shop !== null && !isset(viMagasins()[$shop])) { return investErreur(422, 'Magasin inconnu.'); }
    Db::exec('INSERT INTO inv_projet (opp_id, publie, ouverture, parking, point_fort, point_suivre, avis_candidat_id, shop_id, maj_le, maj_par) VALUES (?,?,?,?,?,?,?,?,NOW(),?)
        ON DUPLICATE KEY UPDATE publie = VALUES(publie), ouverture = VALUES(ouverture), parking = VALUES(parking), point_fort = VALUES(point_fort), point_suivre = VALUES(point_suivre), avis_candidat_id = VALUES(avis_candidat_id), shop_id = VALUES(shop_id), maj_le = NOW(), maj_par = VALUES(maj_par)',
        [$opp, empty($b['publie']) ? 0 : 1, $ouv, $park, $f, $s, $e['candidat']['id'] ?? null, $shop, $qui]);
    return ['ok' => true];
}

function investGestionPresentation(int $cid, array $b, string $qui): array
{
    $a = $b['action'] ?? '';
    if ($a === 'publier') {
        // Seulement un texte envoyé, avec l'accord du candidat : un brouillon repris entre-temps ne part pas.
        return Db::exec("UPDATE inv_presentation SET publie = brouillon, statut = 'publie', motif = '', publie_le = NOW(), publie_par = ? WHERE candidat_id = ? AND statut = 'envoye' AND accord_le IS NOT NULL", [$qui, $cid]) === 1
            ? ['ok' => true] : investErreur(409, 'Le candidat a repris son texte. Rechargez la page.');
    }
    if ($a === 'corriger') {
        $m = investTexte($b, 'motif', 600);
        if ($m === null || $m === '') { return investErreur(422, 'Dites au candidat ce qu’il doit corriger.'); }
        return Db::exec("UPDATE inv_presentation SET statut = 'corriger', motif = ? WHERE candidat_id = ? AND statut = 'envoye'", [$m, $cid]) === 1 ? ['ok' => true] : investErreur(409, 'Rien à relire.');
    }
    if ($a === 'retirer') { Db::exec("UPDATE inv_presentation SET publie = NULL, statut = 'brouillon' WHERE candidat_id = ?", [$cid]); return ['ok' => true]; }
    return investErreur(422, 'Action inconnue.');
}

/** Ouvre un compte et rend le jeton de son invitation ; l'équipe envoie elle-même le lien. */
function investGestionCompte(array $b, string $qui): array
{
    $role = ($b['role'] ?? '') === 'candidat' ? 'candidat' : 'investisseur'; $cand = null;
    $nom = investTexte($b, 'nom', 120); $email = mb_strtolower((string) investTexte($b, 'email', 160)); $tel = investMobile($b['telephone'] ?? '');
    if ($role === 'candidat') {
        $cand = (int) ($b['candidatId'] ?? 0); $e = investEmplacementDe($cand);
        if ($e === null) { return investErreur(422, 'Ce candidat n’a pas d’emplacement au CRM.'); }
        $nom = $e['candidat']['nom']; $email = mb_strtolower(trim($e['candidat']['email']));
        if (Db::row('SELECT id FROM inv_compte WHERE candidat_id = ?', [$cand]) !== null) { return investErreur(409, 'Ce candidat a déjà un compte.'); }
    }
    if ($nom === null || mb_strlen($nom) < 2 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) { return investErreur(422, 'Il manque un nom ou un e-mail valable.'); }
    if ($tel === null) { return investErreur(422, 'Il manque un numéro de mobile : le code de connexion y arrive par SMS.'); }
    if (Db::row('SELECT id FROM inv_compte WHERE email = ?', [$email]) !== null) { return investErreur(409, 'Un compte utilise déjà cet e-mail.'); }
    // Le nom affiché reste vide : les autres investisseurs ne voient un nom que si la personne l'écrit dans son compte.
    Db::exec('INSERT INTO inv_compte (role, candidat_id, nom, email, telephone, cree_le, cree_par) VALUES (?,?,?,?,?,NOW(),?)', [$role, $cand, $nom, $email, $tel, $qui]);
    $id = (int) Db::pdo()->lastInsertId();
    if (!empty($b['demandeId'])) { Db::exec("UPDATE inv_demande SET statut = 'acceptee', compte_id = ?, traite_le = NOW(), traite_par = ? WHERE id = ?", [$id, $qui, (int) $b['demandeId']]); }
    return ['ok' => true, 'id' => $id, 'invitation' => investInviter($id)];
}

/** Crée ou change un prêt ou un achat d'actions. Un contrat ne dépasse jamais le reste à réunir, ni les 49 % d'actions. */
function investGestionPlacement(?int $id, array $b, string $qui): array
{
    $R = investReglages(); $avant = null;
    foreach (investPlacements() as $p) { if ($p['id'] === $id) { $avant = $p; } }
    if ($id !== null && $avant === null) { return investErreur(404, 'Placement introuvable.'); }
    $statut = $b['statut'] ?? ($avant['statut'] ?? 'contrat');
    if (!in_array($statut, ['interet', 'contrat', 'en_cours', 'termine', 'annule'], true)) { return investErreur(422, 'État inconnu.'); }
    $nature = $avant['nature'] ?? (($b['nature'] ?? '') === 'actions' ? 'actions' : 'pret');
    $compte = $avant['compteId'] ?? (int) ($b['compteId'] ?? 0);
    if (Db::row("SELECT id FROM inv_compte WHERE id = ? AND role = 'investisseur'", [$compte]) === null) { return investErreur(422, 'Choisissez un investisseur.'); }
    $debut = array_key_exists('debut', $b) ? investDate($b['debut']) : ($avant['debut'] ?? null);
    if ($statut === 'en_cours' && $debut === null) { return investErreur(422, 'Il manque la date du versement.'); }
    $opp = $nature === 'pret' ? ($avant['oppId'] ?? ((int) ($b['oppId'] ?? 0) ?: null)) : null; $shop = $nature === 'pret' ? ((investTexte($b, 'shopId', 20) ?: null) ?? ($opp === null ? ($avant['shopId'] ?? null) : null)) : null;
    $nb = null; $prix = null; $taux = null; $duree = null; $libelle = $avant['libelle'] ?? '';
    $num = static fn (string $k, mixed $d): float => is_numeric($b[$k] ?? null) ? (float) $b[$k] : (float) $d;
    $engage = in_array($statut, ['contrat', 'en_cours'], true); $deja = $avant !== null && in_array($avant['statut'], ['contrat', 'en_cours'], true);
    if ($nature === 'actions') {
        $nb = (int) $num('nbActions', $avant['nbActions'] ?? 0); $prix = $num('prixAction', $avant['prixAction'] ?? $R['prixAction'] ?? 0); $montant = round($nb * $prix, 2);
        if ($nb < 1 || $prix <= 0) { return investErreur(422, 'Il manque le nombre d’actions ou leur prix.'); }
        $reste = investActionsReste($R);
        if ($engage && ($reste === null || $nb > $reste + ($deja ? $avant['nbActions'] : 0))) { return investErreur(409, $reste === null ? 'Fixez d’abord le prix et le nombre d’actions.' : 'Il reste ' . ($reste + ($deja ? $avant['nbActions'] : 0)) . ' actions : Asima garde ' . $R['partAsima'] . ' %.'); }
    } else {
        $montant = round($num('montant', $avant['montant'] ?? 0), 2); $taux = $num('taux', $avant['taux'] ?? $R['taux']); $duree = (int) $num('duree', $avant['duree'] ?? $R['duree']);
        if ($montant <= 0 || $taux < 0 || $taux > 25 || $duree < 1 || $duree > 15) { return investErreur(422, 'Vérifiez le montant, le taux et la durée.'); }
        if ($opp === null && $shop === null) { return investErreur(422, 'Choisissez un magasin.'); }
        if ($opp !== null && $avant === null) { $e = investEmplacements()[$opp] ?? null; if ($e === null) { return investErreur(404, 'Cet emplacement n’est plus au CRM.'); } $libelle = $e['ville']; }
        if ($opp === null && $avant === null) { $m = viMagasins()[$shop] ?? null; if ($m === null) { return investErreur(422, 'Magasin inconnu.'); } $libelle = $m['court']; }
        if ($opp !== null && $engage) {
            $autres = array_filter(investPlacements(), static fn (array $p): bool => $p['oppId'] === $opp && $p['id'] !== $id); $reste = investReuni($R, $autres)['reste'];
            if ($montant > $reste) { return investErreur(409, 'Il ne reste que ' . number_format($reste, 0, ',', '.') . ' € à réunir pour ce magasin.'); }
        }
    }
    $v = [$montant, $taux, $duree, $nb, $prix, $statut, $debut, $libelle, $qui];
    if ($avant !== null) { Db::exec('UPDATE inv_placement SET montant = ?, taux = ?, duree = ?, nb_actions = ?, prix_action = ?, statut = ?, debut = ?, libelle = ?, maj_par = ?, maj_le = NOW() WHERE id = ?', [...$v, $id]); return ['ok' => true, 'id' => $id]; }
    Db::exec('INSERT INTO inv_placement (montant, taux, duree, nb_actions, prix_action, statut, debut, libelle, maj_par, compte_id, nature, opp_id, shop_id, incognito, cree_le) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())', [...$v, $compte, $nature, $opp, $shop, empty($b['incognito']) ? 0 : 1]);
    return ['ok' => true, 'id' => (int) Db::pdo()->lastInsertId()];
}

/** Un document déposé par le siège : type, marque, projet, magasin, compte, ou une vue du magasin (une image par place, la nouvelle remplace). */
function investGestionDocument(string $qui): array
{
    $cible = $_POST['cible'] ?? ''; $ref = is_string($_POST['ref'] ?? null) ? trim($_POST['ref']) : ''; $titre = investTexte($_POST, 'titre', 160); $desc = investTexte($_POST, 'description', 200) ?? '';
    $vue = $cible === 'vue'; if ($vue) { $titre = 'Vue du magasin'; }
    $ok = match ($cible) {
        'type', 'marque' => $ref === '', 'projet' => isset(investEmplacements()[(int) $ref]), 'magasin' => isset(viMagasins()[$ref]),
        'compte' => Db::row("SELECT id FROM inv_compte WHERE id = ? AND role = 'investisseur'", [(int) $ref]) !== null, 'vue' => in_array($ref, INVEST_VUES, true), default => false };
    if (!$ok || $titre === null || $titre === '') { return investErreur(422, 'Il manque le titre du document.'); }
    [$c, $mime, $e] = investFichierRecu($vue ? ['image/jpeg', 'image/png'] : array_keys(INVEST_MIMES));
    if ($c === null) { return investErreur(422, $e === 'Format refusé.' ? ($vue ? 'JPG ou PNG seulement.' : 'PDF, JPG ou PNG seulement.') : $e); }
    $n = investDocumentEcrire($cible, $ref, $titre, $desc, $c, $mime, $qui);
    if ($vue) { Db::exec("DELETE FROM inv_document WHERE cible = 'vue' AND ref = ? AND id <> ?", [$ref, $n]); }
    return ['ok' => true, 'id' => $n];
}

/** Les routes du siège, après la garde du cockpit. null : pas une route d'ici. */
function investRoute(string $method, string $path): ?array
{
    if ($path !== '/invest/gestion' && !str_starts_with($path, '/invest/gestion/')) { return null; }
    $id = accesIdentite();
    if (($id['role'] ?? '') !== 'siege') { return investErreur(401, 'Connectez-vous au siège pour ouvrir la gestion des investisseurs.'); }
    investTables();
    header('Cache-Control: private, no-store');
    $qui = mb_substr((string) ($id['nom'] ?? 'Siège'), 0, 120); $r = substr($path, strlen('/invest/gestion'));
    $out = investGestionAction($method, $r, $qui);
    if ($method !== 'GET' && isset($out['ok'])) {
        try { journalAdd($qui, 'Investisseurs', null, $method . ' ' . $r); } catch (Throwable $e) { error_log('invest journal : ' . $e->getMessage()); }
    }
    return $out;
}

function investGestionAction(string $method, string $r, string $qui): array
{
    if ($method === 'GET') {
        if ($r === '') { return investGestion(); }
        if ($r === '/essai') { return ['ok' => true]; }
        if (preg_match('#^/documents/(\d+)$#', $r, $m) && ($d = Db::row('SELECT * FROM inv_document WHERE id = ?', [(int) $m[1]])) !== null) { investDocumentServir($d); }
        return investErreur(404, 'Adresse inconnue.');
    }
    if ($method === 'POST' && $r === '/relire') { return investCrm(true)['muet'] ? investErreur(502, 'Le CRM ne répond pas.') : ['ok' => true]; }
    if ($method === 'POST' && $r === '/documents') { return investGestionDocument($qui); }
    if ($method === 'DELETE' && preg_match('#^/documents/(\d+)$#', $r, $m)) { Db::exec("DELETE FROM inv_document WHERE id = ? AND cible <> 'candidat'", [(int) $m[1]]); return ['ok' => true]; }
    $b = body();
    // Le questionnaire essayé par l'équipe : la même réponse que pour un investisseur, rien n'est gardé.
    if ($method === 'POST' && $r === '/essai') { $q = investReponses($b['reponses'] ?? null); return $q === null ? investErreur(422, 'Il manque une réponse.') : ['proposition' => investProposition($q, (bool) investActionsReste(investReglages()))]; }
    if ($method === 'PUT' && $r === '/reglages') {
        $avant = investReglages(); [$v, $e] = investReglagesValider($b, $avant);
        if ($v === null) { return investErreur(422, $e); }
        if ($v['nbActions'] !== null && investActionsVendues() > floor($v['nbActions'] * (100 - $v['partAsima']) / 100)) { return investErreur(409, 'Des actions déjà vendues dépasseraient la part des investisseurs.'); }
        if ($v['prixAction'] !== null && $v['prixAction'] != $avant['prixAction']) { $v['histoPrix'] = array_slice([...$avant['histoPrix'], ['le' => date('Y-m-d'), 'prix' => $v['prixAction']]], -40); }
        settingEcrire('investReglages', $v);
        return ['ok' => true];
    }
    if ($method === 'PUT' && preg_match('#^/projets/(\d+)$#', $r, $m)) { return investGestionProjet((int) $m[1], $b, $qui); }
    if ($method === 'POST' && preg_match('#^/projets/(\d+)/creneaux$#', $r, $m)) {
        $d = is_string($b['debut'] ?? null) && preg_match('/^(\d{4}-\d{2}-\d{2})T([01]\d|2[0-3]):([0-5]\d)$/', $b['debut'], $x) && investDate($x[1]) !== null ? "$x[1] $x[2]:$x[3]:00" : null; $l = investTexte($b, 'lieu', 160);
        if ($d === null || strtotime($d) < time() || $l === null || $l === '' || !isset(investEmplacements()[(int) $m[1]])) { return investErreur(422, 'Il manque une date à venir et un lieu.'); }
        Db::exec('INSERT INTO inv_creneau (opp_id, debut, lieu, cree_le) VALUES (?,?,?,NOW())', [(int) $m[1], $d, $l]);
        return ['ok' => true];
    }
    if ($method === 'DELETE' && preg_match('#^/creneaux/(\d+)$#', $r, $m)) { Db::exec('DELETE FROM inv_creneau WHERE id = ?', [(int) $m[1]]); return ['ok' => true]; }
    if ($method === 'PUT' && preg_match('#^/presentations/(\d+)$#', $r, $m)) { return investGestionPresentation((int) $m[1], $b, $qui); }
    if ($method === 'POST' && $r === '/comptes') { return investGestionCompte($b, $qui); }
    if (preg_match('#^/comptes/(\d+)(/invitation)?$#', $r, $m)) {
        $c = Db::row('SELECT id, actif FROM inv_compte WHERE id = ?', [(int) $m[1]]);
        if ($c === null) { return investErreur(404, 'Compte introuvable.'); }
        if ($method === 'POST' && isset($m[2])) { return empty($c['actif']) ? investErreur(409, 'Ce compte est fermé.') : ['ok' => true, 'invitation' => investInviter((int) $c['id'])]; }
        // Le mobile ne se change qu'ici : les sessions ouvertes et les codes en cours tombent avec l'ancien.
        if ($method === 'PUT' && !isset($m[2]) && array_key_exists('telephone', $b)) {
            if (($tel = investMobile($b['telephone'])) === null) { return investErreur(422, 'Ce numéro n’est pas un mobile.'); }
            Db::exec('UPDATE inv_compte SET telephone = ? WHERE id = ?', [$tel, (int) $c['id']]); Db::exec('UPDATE inv_code SET clos = 1 WHERE compte_id = ?', [(int) $c['id']]);
            return ['ok' => true];
        }
        if ($method === 'PUT' && !isset($m[2])) { Db::exec('UPDATE inv_compte SET actif = ? WHERE id = ?', [empty($b['actif']) ? 0 : 1, (int) $c['id']]); return ['ok' => true]; }
    }
    if ($method === 'DELETE' && preg_match('#^/demandes/(\d+)$#', $r, $m)) { Db::exec("UPDATE inv_demande SET statut = 'refusee', reponses = NULL, traite_le = NOW(), traite_par = ? WHERE id = ?", [$qui, (int) $m[1]]); return ['ok' => true]; }
    if ($method === 'POST' && $r === '/placements') { return investGestionPlacement(null, $b, $qui); }
    if ($method === 'PUT' && preg_match('#^/placements/(\d+)$#', $r, $m)) { return investGestionPlacement((int) $m[1], $b, $qui); }
    if ($method === 'POST' && preg_match('#^/placements/(\d+)/paiements$#', $r, $m)) {
        $le = investDate($b['le'] ?? null); $mt = is_numeric($b['montant'] ?? null) ? round((float) $b['montant'], 2) : 0; $g = $b['genre'] ?? '';
        if ($le === null || $le > date('Y-m-d') || $mt <= 0 || !in_array($g, ['interets', 'dividende', 'capital'], true) || Db::row('SELECT id FROM inv_placement WHERE id = ?', [(int) $m[1]]) === null) { return investErreur(422, 'Notez un paiement déjà fait : date, montant et nature.'); }
        Db::exec('INSERT INTO inv_paiement (placement_id, le, genre, montant, cree_le, cree_par) VALUES (?,?,?,?,NOW(),?)', [(int) $m[1], $le, $g, $mt, $qui]);
        return ['ok' => true];
    }
    if ($method === 'DELETE' && preg_match('#^/paiements/(\d+)$#', $r, $m)) { Db::exec('DELETE FROM inv_paiement WHERE id = ?', [(int) $m[1]]); return ['ok' => true]; }
    if ($method === 'PUT' && preg_match('#^/magasins/(\d{1,9})$#', $r, $m) && isset(viMagasins()[$m[1]])) {
        $a = !empty($b['accord']); $le = investDate($b['accordLe'] ?? null);
        if ($a && ($le === null || $le > date('Y-m-d'))) { return investErreur(422, 'Il manque la date de l’accord écrit.'); }
        Db::exec('INSERT INTO inv_magasin (shop_id, accord, accord_le, maj_le, maj_par) VALUES (?,?,?,NOW(),?) ON DUPLICATE KEY UPDATE accord = VALUES(accord), accord_le = VALUES(accord_le), maj_le = NOW(), maj_par = VALUES(maj_par)', [$m[1], $a ? 1 : 0, $a ? $le : null, $qui]);
        return ['ok' => true];
    }
    if ($method === 'PUT' && preg_match('#^/magasins/(\d{1,9})/rapports/(\d{4}-(?:0[1-9]|1[0-2]))$#', $r, $m) && isset(viMagasins()[$m[1]])) {
        $x = investTexte($b, 'resume', 1500); $y = investTexte($b, 'actions', 1500);
        if ($x === null || $y === null || $x === '') { return investErreur(422, 'Écrivez le résumé du mois (1.500 caractères au plus).'); }
        Db::exec('INSERT INTO inv_rapport (shop_id, mois, resume, actions, publie, maj_le, maj_par) VALUES (?,?,?,?,?,NOW(),?) ON DUPLICATE KEY UPDATE resume = VALUES(resume), actions = VALUES(actions), publie = VALUES(publie), maj_le = NOW(), maj_par = VALUES(maj_par)', [$m[1], $m[2], $x, $y, empty($b['publie']) ? 0 : 1, $qui]);
        return ['ok' => true];
    }
    return investErreur(404, 'Adresse inconnue.');
}
