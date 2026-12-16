<?php
/**
 * Recherche globale du CRM (client, 6 nov. 2026 : « retravailler la barre de recherche, que je puisse retrouver
 * n'importe quel morceau de phrase ou titre dans l'entièreté du CRM »).
 *
 * Règles :
 *  · la saisie est découpée en mots ; un résultat contient TOUS les mots, dans n'importe quel ordre, en n'importe quel
 *    champ de la ligne (« bail tubize » trouve la note « … le bail commercial de Tubize … ») ;
 *  · accents et majuscules ignorés (collation utf8mb4_unicode_ci : « fevrier » trouve « Février ») ;
 *  · la phrase exacte passe devant (ORDER BY) ;
 *  · chaque résultat porte un EXTRAIT autour du passage trouvé (balises HTML retirées) et un LIEN `#/…` qui ouvre
 *    l'écran, l'onglet et l'élément (route.ts) — ou `cand` (le nom de la fiche) que l'écran ouvre lui-même ;
 *  · 8 résultats au plus par source (`plus` = il y en a d'autres : préciser la recherche).
 * Une source dont la table manque est passée en silence (base d'essai, module pas encore installé).
 * Les écrans et réglages (titres des pages, rubriques des Paramètres) sont cherchés par l'écran lui-même.
 */

const RECH_PAR_SOURCE = 8;

/** Minuscules sans accents, MÊME nombre de caractères que l'entrée (les positions servent à couper l'extrait). */
function rech_plat(string $t): string
{
    static $table = null;
    if ($table === null) {
        $table = [];
        foreach ([
            'a' => 'àáâãäåā', 'c' => 'çćč', 'e' => 'èéêëēėę', 'i' => 'ìíîïī', 'n' => 'ñń', 'o' => 'òóôõöøōœ',
            'u' => 'ùúûüū', 'y' => 'ýÿ', 's' => 'śš', 'z' => 'źżž', 'l' => 'ł',
        ] as $base => $lettres) {
            foreach (preg_split('//u', $lettres, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $l) $table[$l] = $base[0];
        }
        $table['æ'] = 'a';
        // apostrophes et tirets typographiques = leurs équivalents simples
        $table['’'] = "'"; $table['‘'] = "'"; $table['–'] = '-'; $table['—'] = '-';
    }
    return strtr(mb_strtolower($t, 'UTF-8'), $table);
}

/** Le texte lisible d'un champ : HTML retiré, entités décodées, blancs serrés. */
function rech_texte(string $t): string
{
    if ($t === '') return '';
    if (strpos($t, '<') !== false) {
        $t = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $t) ?? $t;
        $t = preg_replace('#<(br|/p|/div|/li|/h\d|/tr|/td|/th)\b[^>]*>#i', ' $0', $t) ?? $t;
        $t = strip_tags($t);
    }
    if (strpos($t, '&') !== false) $t = html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('/\s+/u', ' ', $t) ?? $t);
}

/**
 * L'extrait d'un texte autour du premier mot cherché qu'il contient (90 caractères environ) ; '' si aucun mot n'y est.
 * @param string[] $mots les mots cherchés, déjà passés par rech_plat
 */
function rech_extrait(string $brut, array $mots, int $large = 90): string
{
    $t = rech_texte($brut);
    if ($t === '') return '';
    $plat = rech_plat($t);
    // La phrase entière d'abord ; sinon l'occurrence d'un mot cherché qui a le plus d'AUTRES mots cherchés autour
    // d'elle (« redevance marketing » se place sur « redevance de marketing », pas sur la première « redevance »).
    $pos = -1;
    $phrase = implode(' ', $mots);
    if (count($mots) > 1) { $p = mb_strpos($plat, $phrase, 0, 'UTF-8'); if ($p !== false) $pos = $p; }
    if ($pos < 0) {
        $meilleur = -1;
        foreach ($mots as $m) {
            $depuis = 0;
            for ($k = 0; $k < 25; $k++) {
                $p = mb_strpos($plat, $m, $depuis, 'UTF-8');
                if ($p === false) break;
                $autour = mb_substr($plat, max(0, $p - 70), 140 + mb_strlen($m, 'UTF-8'), 'UTF-8');
                $n = 0;
                foreach ($mots as $m2) if ($m2 !== $m && mb_strpos($autour, $m2, 0, 'UTF-8') !== false) $n++;
                if ($n > $meilleur) { $meilleur = $n; $pos = $p; }
                if ($n === count($mots) - 1) break 2;
                $depuis = $p + 1;
            }
        }
    }
    if ($pos < 0) return '';
    $n = mb_strlen($t, 'UTF-8');
    $debut = max(0, $pos - (int) ($large * 0.35));
    if ($debut > 0) { $esp = mb_strpos($t, ' ', $debut, 'UTF-8'); if ($esp !== false && $esp < $pos) $debut = $esp + 1; }
    $fin = min($n, $debut + $large);
    if ($fin < $n) { $esp = mb_strrpos(mb_substr($t, 0, $fin, 'UTF-8'), ' ', 0, 'UTF-8'); if ($esp !== false && $esp > $pos) $fin = $esp; }
    return ($debut > 0 ? '…' : '') . mb_substr($t, $debut, $fin - $debut, 'UTF-8') . ($fin < $n ? '…' : '');
}

/** Lien `#/candidats…` qui ouvre la fiche d'un candidat (par e-mail, sinon par nom). */
function rech_lien_fiche(string $nom, string $email, bool $clos = false): string
{
    $email = trim($email);
    return '#/candidats/' . ($clos ? 'arretes' : 'tous') . '?' . ($email !== '' && strpos($email, '@') !== false
        ? 'candidat=' . str_replace('%40', '@', rawurlencode(strtolower($email)))
        : 'nom=' . rawurlencode($nom));
}

function crm_search(string $q): array
{
    $q = trim(preg_replace('/\s+/u', ' ', $q) ?? '');
    if (mb_strlen($q, 'UTF-8') < 2) return ['results' => [], 'sources' => []];
    $mots = array_slice(array_values(array_filter(explode(' ', $q), fn ($m) => $m !== '')), 0, 8);
    $motsPlat = array_map('rech_plat', $mots);
    $esc = fn (string $m): string => '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $m) . '%';
    $pdo = db();

    // Les fiches connues (nom → e-mail, close) : rattacher un e-mail, une note, un document à sa fiche.
    $fiches = [];
    $parEmail = [];
    try {
        foreach ($pdo->query('SELECT name, email, closed FROM crm_candidates')->fetchAll() as $r) {
            $fiches[(string) $r['name']] = ['email' => (string) ($r['email'] ?? ''), 'clos' => (bool) $r['closed']];
            $em = strtolower(trim((string) ($r['email'] ?? '')));
            if ($em !== '' && !isset($parEmail[$em])) $parEmail[$em] = (string) $r['name'];
        }
    } catch (Throwable $e) { /* table absente */ }
    $fiche = function (?string $nom) use ($fiches): ?array {
        $nom = (string) $nom;
        return $nom !== '' && isset($fiches[$nom]) ? ['nom' => $nom] + $fiches[$nom] : null;
    };

    $out = [];
    $plus = [];
    /**
     * Une source : $from = « FROM … [WHERE …] » ; $champs = les expressions SQL où chercher ; $select = colonnes rendues ;
     * $ordre = tri après « phrase exacte d'abord » ; $rendre($ligne) → un résultat (ou null).
     */
    $source = function (string $type, string $select, string $from, array $champs, string $ordre, callable $rendre)
        use ($pdo, $mots, $q, $esc, &$out, &$plus): void {
        $tout = "CONVERT(CONCAT_WS(' ', " . implode(', ', $champs) . ') USING utf8mb4) COLLATE utf8mb4_unicode_ci';
        $conds = [];
        $params = [$esc($q)];
        foreach ($mots as $m) { $conds[] = "$tout LIKE ?"; $params[] = $esc($m); }
        $where = (stripos($from, ' WHERE ') !== false ? ' AND ' : ' WHERE ') . '(' . implode(' AND ', $conds) . ')';
        $sql = "SELECT $select, ($tout LIKE ?) AS rech_exact $from$where ORDER BY rech_exact DESC" . ($ordre !== '' ? ", $ordre" : '') . ' LIMIT ' . (RECH_PAR_SOURCE + 1);
        // le paramètre de la phrase exacte est le premier « ? » du SELECT
        try {
            $st = $pdo->prepare($sql);
            $st->execute($params);
            $lignes = $st->fetchAll();
        } catch (Throwable $e) { return; }
        if (count($lignes) > RECH_PAR_SOURCE) { $plus[$type] = true; $lignes = array_slice($lignes, 0, RECH_PAR_SOURCE); }
        foreach ($lignes as $l) {
            $r = $rendre($l);
            if ($r) $out[] = ['type' => $type] + $r + ['sub' => '', 'extrait' => '', 'lien' => '', 'cand' => '', 'ref' => ''];
        }
    };
    $ext = fn (...$txts) => (function () use ($txts, $motsPlat) {
        foreach ($txts as $t) { $x = rech_extrait((string) $t, $motsPlat); if ($x !== '') return $x; }
        return '';
    })();

    // ---- Candidats : identité, coordonnées, lieu, statut, motif d'arrêt, adresse, état civil ----
    $source('candidat', 'name, email, zone, closed, phone, postal_code, localite, closure_reason, closure_note, lead_status, source',
        'FROM crm_candidates',
        ['name', 'first_name', 'last_name', 'email', 'phone', 'zone', 'postal_code', 'localite', 'adresse', 'lead_status', 'source',
         'closure_reason', 'closure_note', 'notes_text', 'nationalite', 'situation_matrimoniale', 'naissance_lieu', 'reactive_motif'],
        'closed, name',
        function ($r) use ($ext) {
            $bits = array_filter([(string) $r['zone'], (string) $r['email'], (string) $r['phone']]);
            return ['title' => (string) $r['name'], 'sub' => implode(' · ', $bits) . ($r['closed'] ? ' · arrêté' : ''),
                'extrait' => $ext($r['closure_reason'], $r['closure_note'], $r['lead_status'], $r['source'], $r['localite']),
                'cand' => (string) $r['name'], 'lien' => rech_lien_fiche((string) $r['name'], (string) $r['email'], (bool) $r['closed'])];
        });

    // ---- Notes du fil (publiques et privées : le CRM est interne) ----
    $source('note', 'n.body, n.author, n.is_private, n.note_type, c.name, c.email, c.closed',
        'FROM crm_notes n JOIN crm_candidates c ON c.id = n.candidate_id',
        ['n.body', 'n.author', 'n.note_subtype'], 'n.id DESC',
        fn ($r) => ['title' => (string) $r['name'], 'sub' => 'Note ' . ($r['is_private'] ? 'privée' : 'publique') . ($r['author'] ? ' · ' . $r['author'] : ''),
            'extrait' => $ext($r['body']), 'cand' => (string) $r['name'], 'lien' => rech_lien_fiche((string) $r['name'], (string) $r['email'], (bool) $r['closed'])]);

    // ---- E-mails et SMS (objet, texte, adresses, étiquettes) ----
    $source('mail', 'subject, body, prospect, direction, channel, to_addr, from_addr, created_at',
        'FROM crm_messages WHERE hidden = 0',
        ['subject', 'body', 'to_addr', 'from_addr', 'cc_addr', 'prospect', 'tags'], 'created_at DESC',
        function ($r) use ($ext, $fiche, $parEmail) {
            $f = $fiche($r['prospect']);
            if (!$f) {
                $adr = strtolower(trim((string) ($r['direction'] === 'entrant' ? $r['from_addr'] : $r['to_addr'])));
                if (isset($parEmail[$adr])) $f = $fiche($parEmail[$adr]);
            }
            $sms = ($r['channel'] ?? '') === 'sms';
            $sens = $r['direction'] === 'entrant' ? 'reçu' : 'envoyé';
            return ['title' => (string) ($r['subject'] ?: ($sms ? 'SMS' : '(sans objet)')),
                'sub' => ($sms ? 'SMS ' : 'E-mail ') . $sens . ($f ? ' · ' . $f['nom'] : ($r['prospect'] ? ' · ' . $r['prospect'] : '')) . ' · ' . substr((string) $r['created_at'], 0, 10),
                'extrait' => $ext($r['body'], $r['subject']), 'cand' => $f['nom'] ?? '',
                'lien' => $f ? rech_lien_fiche($f['nom'], $f['email'], $f['clos']) : '#/messagerie'];
        });

    // ---- Rendez-vous ----
    $source('rdv', 'prospect, title, location, notes, starts_at', 'FROM crm_appointments',
        ['prospect', 'title', 'location', 'notes', 'host_name'], 'starts_at DESC',
        function ($r) use ($ext, $fiche) {
            $f = $fiche($r['prospect']);
            return ['title' => (string) ($r['title'] ?: 'Rendez-vous'), 'sub' => trim(substr((string) $r['starts_at'], 0, 16) . ' · ' . (string) ($r['prospect'] ?? '') . ' · ' . (string) ($r['location'] ?? ''), ' ·'),
                'extrait' => $ext($r['notes'], $r['location']), 'cand' => $f['nom'] ?? '',
                'lien' => $f ? rech_lien_fiche($f['nom'], $f['email'], $f['clos']) : '#/rendez-vous'];
        });

    // ---- Rappels ----
    $source('rappel', 'candidate, reason, due_at, status', 'FROM crm_reminders',
        ['candidate', 'reason', 'zone'], "status = 'done', due_at DESC",
        function ($r) use ($ext, $fiche) {
            $f = $fiche($r['candidate']);
            return ['title' => (string) ($r['candidate'] ?: 'Rappel'), 'sub' => 'Rappel du ' . substr((string) $r['due_at'], 0, 16) . ($r['status'] === 'done' ? ' · fait' : ''),
                'extrait' => $ext($r['reason']), 'cand' => $f['nom'] ?? '', 'lien' => $f ? rech_lien_fiche($f['nom'], $f['email'], $f['clos']) : '#/candidats/a-traiter'];
        });

    // ---- Réponses aux questionnaires (ouvre la fiche ET les réponses) ----
    $source('reponse', 'a.email, a.value, a.form_id, ff.label, f.name AS form_nom', 'FROM crm_form_answers a LEFT JOIN crm_form_fields ff ON ff.id = a.field_id LEFT JOIN crm_forms f ON f.id = a.form_id',
        ['a.value', 'a.email'], 'a.id DESC',
        function ($r) use ($ext, $parEmail, $fiche) {
            $em = strtolower(trim((string) $r['email']));
            $f = isset($parEmail[$em]) ? $fiche($parEmail[$em]) : null;
            return ['title' => $f['nom'] ?? (string) $r['email'], 'sub' => 'Questionnaire « ' . (string) ($r['form_nom'] ?? '') . ' » · ' . (string) ($r['label'] ?? ''),
                'extrait' => $ext($r['value']), 'cand' => $f['nom'] ?? '',
                'lien' => '#candidat=' . str_replace('%40', '@', rawurlencode($em)) . '&form=' . (int) $r['form_id']];
        });

    // ---- Documents générés ou déposés (nom ET contenu) ----
    // une seule ligne par document : la dernière version (un DIP régénéré garde ses versions précédentes)
    $source('document', 'id, name, prospect, status, stage_label, body', 'FROM crm_documents WHERE id IN (SELECT MAX(id) FROM crm_documents GROUP BY name, prospect)',
        ['name', 'prospect', 'stage_label', 'body'], 'id DESC',
        function ($r) use ($ext, $fiche) {
            $f = $fiche($r['prospect']);
            $statut = ['genere' => 'généré', 'signe' => 'signé', 'envoye' => 'envoyé', 'brouillon' => 'brouillon'][(string) $r['status']] ?? (string) $r['status'];
            return ['title' => (string) $r['name'], 'sub' => trim(((string) ($r['prospect'] ?? '')) . ($r['stage_label'] ? ' · ' . $r['stage_label'] : '') . ($statut !== '' ? ' · ' . $statut : ''), ' ·') ?: 'Document',
                'extrait' => $ext($r['body']), 'cand' => $f['nom'] ?? '', 'ref' => (string) $r['id'],
                'lien' => $f ? rech_lien_fiche($f['nom'], $f['email'], $f['clos']) : '#/documents'];
        });

    // ---- Modèles de documents (DIP, contrats, annexes, guides… texte FR et NL) ----
    $source('modele', 'id, name, code, stage_label, body, body_nl', 'FROM crm_doc_templates',
        ['name', 'name_nl', 'code', 'description', 'stage_label', 'body', 'body_nl'], 'name',
        fn ($r) => ['title' => (string) $r['name'], 'sub' => 'Modèle' . ($r['code'] ? ' · ' . $r['code'] : '') . ($r['stage_label'] ? ' · étape ' . $r['stage_label'] : ''),
            'extrait' => $ext($r['body'], $r['body_nl']), 'ref' => (string) $r['id'], 'lien' => '#/parametres/modeles']);

    // ---- Étapes du parcours (nom, e-mail, SMS, relance) ----
    $source('etape', 'position, name, email_subject, email_body, sms_body, remind_body', 'FROM crm_stages',
        ['name', 'email_subject', 'email_body', 'sms_body', 'remind_subject', 'remind_body', 'jalons'], 'position',
        fn ($r) => ['title' => 'Étape ' . ((int) $r['position'] + 1) . ' · ' . $r['name'], 'sub' => 'Parcours',
            'extrait' => $ext($r['email_subject'], $r['email_body'], $r['sms_body'], $r['remind_body']), 'lien' => '#/parametres/parcours']);

    // ---- Questionnaires (nom, intro, questions, choix) ----
    $source('questionnaire', 'id, name, intro, questions',
        "FROM (SELECT f.id, f.name, f.intro, GROUP_CONCAT(CONCAT_WS(' ', ff.label, ff.help, ff.options) SEPARATOR ' · ') AS questions
               FROM crm_forms f LEFT JOIN crm_form_fields ff ON ff.form_id = f.id GROUP BY f.id, f.name, f.intro) q",
        ['name', 'intro', 'questions'], 'name',
        fn ($r) => ['title' => (string) $r['name'], 'sub' => 'Questionnaire', 'extrait' => $ext($r['questions'], $r['intro']), 'lien' => '#/parametres/questionnaires']);

    // ---- Emplacements ----
    $source('emplacement', 'id, city, spot, status, postal_code, surface', 'FROM crm_cd_opportunities',
        ['city', 'spot', 'status', 'postal_code', 'surface', 'revenue', 'investment', 'completion'], 'archived, position',
        fn ($r) => ['title' => trim((string) $r['city'] . ' — ' . (string) $r['spot'], ' —'), 'sub' => 'Emplacement' . ($r['postal_code'] ? ' · ' . $r['postal_code'] : '') . ($r['status'] ? ' · ' . $r['status'] : ''),
            'ref' => (string) $r['id'], 'lien' => '#/localisations/o:' . (int) $r['id']]);

    // ---- Dossiers d'implantation ----
    $source('implantation', 'crm_loc_id, crm_loc_code, crm_loc_nom, crm_loc_ville, crm_loc_adresse', 'FROM crm_loc',
        ['crm_loc_nom', 'crm_loc_code', 'crm_loc_ville', 'crm_loc_adresse', 'crm_loc_code_postal', 'crm_loc_responsable'], 'crm_loc_nom',
        fn ($r) => ['title' => (string) ($r['crm_loc_nom'] ?: $r['crm_loc_ville']), 'sub' => trim('Dossier d’implantation · ' . (string) $r['crm_loc_code'] . ' · ' . (string) ($r['crm_loc_adresse'] ?? ''), ' ·'),
            'ref' => (string) $r['crm_loc_id'], 'lien' => 'impl:' . (string) $r['crm_loc_id']]);

    // ---- Agences, leurs contacts et leurs biens ----
    $source('agence', 'id, nom, type, ville, email, site, notes', 'FROM crm_agences',
        ['nom', 'site', 'domaine', 'email', 'telephone', 'adresse', 'cp', 'ville', 'zone', 'notes'], 'nom',
        fn ($r) => ['title' => (string) $r['nom'], 'sub' => trim('Agence · ' . (string) ($r['ville'] ?? '') . ' · ' . (string) ($r['email'] ?? ''), ' ·'),
            'extrait' => $ext($r['notes']), 'lien' => '#/agences/' . (int) $r['id']]);
    $source('agence', 'c.prenom, c.nom, c.fonction, c.email, c.notes, c.agence_id, a.nom AS agence', 'FROM crm_agence_contacts c JOIN crm_agences a ON a.id = c.agence_id',
        ['c.prenom', 'c.nom', 'c.fonction', 'c.email', 'c.telephone', 'c.notes'], 'c.nom',
        fn ($r) => ['title' => trim((string) $r['prenom'] . ' ' . (string) $r['nom']) ?: (string) $r['email'], 'sub' => trim('Contact · ' . (string) $r['agence'] . ' · ' . (string) ($r['fonction'] ?? ''), ' ·'),
            'extrait' => $ext($r['notes']), 'lien' => '#/agences/' . (int) $r['agence_id']]);
    $source('agence', 'b.titre, b.adresse, b.ville, b.statut, b.notes, b.agence_id, a.nom AS agence', 'FROM crm_agence_biens b JOIN crm_agences a ON a.id = b.agence_id',
        ['b.titre', 'b.adresse', 'b.cp', 'b.ville', 'b.notes'], 'b.id DESC',
        fn ($r) => ['title' => (string) ($r['titre'] ?: $r['adresse']), 'sub' => trim('Bien proposé · ' . (string) $r['agence'] . ' · ' . (string) ($r['ville'] ?? '') . ' · ' . (string) $r['statut'], ' ·'),
            'extrait' => $ext($r['notes'], $r['adresse']), 'lien' => '#/agences/' . (int) $r['agence_id']]);

    // ---- Registre légal ----
    $source('legal', 'nom, categorie, notes, fichier_nom', 'FROM crm_legal_docs',
        ['nom', 'nom_nl', 'categorie', 'notes', 'fichier_nom', 'fichier_nl_nom'], 'nom',
        fn ($r) => ['title' => (string) $r['nom'], 'sub' => 'Registre légal · ' . (string) $r['categorie'], 'extrait' => $ext($r['notes'], $r['fichier_nom']), 'lien' => '#/parametres/registre-legal']);

    // ---- Newsletters (types et éditions : titres, objets, textes des blocs) ----
    $source('newsletter', 'nom, objet, blocs', 'FROM crm_nl_types',
        ['nom', 'objet', 'blocs'], 'position',
        fn ($r) => ['title' => (string) $r['nom'], 'sub' => 'Type de newsletter', 'extrait' => $ext($r['objet'], rech_blocs((string) $r['blocs'])), 'lien' => '#/newsletters/types']);
    $source('newsletter', 'titre, objet, statut, blocs, date_prevue', 'FROM crm_nl_editions',
        ['titre', 'objet', 'blocs'], 'date_prevue DESC',
        fn ($r) => ['title' => (string) ($r['titre'] ?: $r['objet']), 'sub' => 'Newsletter · ' . ($r['statut'] === 'envoyee' ? 'envoyée' : 'édition') . ' · ' . substr((string) $r['date_prevue'], 0, 10),
            'extrait' => $ext($r['objet'], rech_blocs((string) $r['blocs'])), 'lien' => $r['statut'] === 'envoyee' ? '#/newsletters/envoyees' : '#/newsletters']);

    // Basculé (plan 4) : les countdowns et les formateurs vivent au Suivi franchisé du cockpit — ces sources sont sautées.
    require_once __DIR__ . '/sf_cockpit.php';
    $bascule = sf_bascule_active();

    // ---- Countdown (points des dossiers et du modèle) ----
    if (!$bascule) $source('countdown', 'p.titre, p.description, p.note, p.projet_id, j.nom AS projet', 'FROM crm_cdn_points p JOIN crm_cdn_projets j ON j.id = p.projet_id',   // éteint seulement
        ['p.titre', 'p.description', 'p.note', 'p.sous', 'j.nom', 'j.prospect'], 'p.date',
        fn ($r) => ['title' => (string) $r['titre'], 'sub' => 'Countdown · ' . (string) $r['projet'], 'extrait' => $ext($r['description'], $r['note']), 'lien' => '#/parametres/countdown/' . (int) $r['projet_id']]);
    if (!$bascule) $source('countdown', 'titre, description, note', 'FROM crm_cdn_modele',   // éteint seulement
        ['titre', 'description', 'note', 'sous'], 'j_avant DESC',
        fn ($r) => ['title' => (string) $r['titre'], 'sub' => 'Countdown · modèle par défaut', 'extrait' => $ext($r['description'], $r['note']), 'lien' => '#/parametres/countdown/modele']);

    // ---- Campagnes ----
    $source('campagne', 'name, platform, ctype, meta_campaign_id', 'FROM crm_campaigns',
        ['name', 'platform', 'ctype', 'meta_campaign_id'], 'name',
        fn ($r) => ['title' => (string) $r['name'], 'sub' => trim('Campagne · ' . (string) $r['platform'] . ' · ' . (string) $r['ctype'], ' ·'), 'lien' => '#/parametres/campagnes']);

    // ---- Fichiers des projets ----
    $source('fichier', 'f.nom, f.dossier, f.opp_id, o.city', 'FROM crm_proj_files f LEFT JOIN crm_cd_opportunities o ON o.id = f.opp_id',
        ['f.nom', 'f.dossier', 'o.city'], 'f.id DESC',
        fn ($r) => ['title' => (string) $r['nom'], 'sub' => 'Fichier · ' . ((int) $r['opp_id'] ? (string) ($r['city'] ?? 'Projet') : 'Réseau') . ' · ' . (string) $r['dossier'],
            'lien' => '#/fichiers/' . (int) $r['opp_id']]);

    // ---- Leads Meta (nom, coordonnées, formulaire, réponses) ----
    $source('lead', 'name, email, phone, form_name, campaign_name, reponses, status, created_at', "FROM crm_fl_meta_leads WHERE status <> 'efface'",
        ['name', 'email', 'phone', 'form_name', 'campaign_name', 'ad_name', 'reponses'], 'created_at DESC',
        function ($r) use ($ext, $parEmail, $fiche) {
            $em = strtolower(trim((string) $r['email']));
            $f = $em !== '' && isset($parEmail[$em]) ? $fiche($parEmail[$em]) : null;
            return ['title' => (string) ($r['name'] ?: $r['email'] ?: 'Lead'), 'sub' => trim('Lead Meta · ' . (string) $r['form_name'] . ' · ' . substr((string) $r['created_at'], 0, 10), ' ·'),
                'extrait' => $ext(rech_reponses((string) $r['reponses'])), 'cand' => $f['nom'] ?? '',
                'lien' => $f ? rech_lien_fiche($f['nom'], $f['email'], $f['clos']) : '#/leads'];
        });

    // ---- Assistant expansion ----
    $source('expansion', 'nom, commune, cp', 'FROM crm_expansions',
        ['nom', 'commune', 'cp', 'mail'], 'archive, maj_le DESC',
        fn ($r) => ['title' => (string) ($r['nom'] ?: $r['commune']), 'sub' => trim('Assistant expansion · ' . (string) $r['cp'] . ' ' . (string) $r['commune']), 'lien' => '#/assistant-expansion']);

    // ---- Formateurs ----
    if (!$bascule) $source('formateur', 'nom, email', 'FROM crm_fmt_formateurs',   // éteint seulement
        ['nom', 'email'], 'nom',
        fn ($r) => ['title' => (string) $r['nom'], 'sub' => trim('Formateur · ' . (string) $r['email'], ' ·'), 'lien' => '#/application-mobile']);

    return ['results' => $out, 'plus' => (object) $plus, 'mots' => $mots];
}

/** Le texte des blocs d'une newsletter (JSON) : titres, textes, boutons — pour l'extrait. */
function rech_blocs(string $json): string
{
    $b = json_decode($json, true);
    if (!is_array($b)) return '';
    $txt = [];
    array_walk_recursive($b, function ($v, $k) use (&$txt) {
        // les textes seulement : ni les clés techniques (« ca », « evol », « b2b »), ni les adresses
        if (is_string($v) && !in_array($k, ['type', 'id', 'image', 'url', 'src', 'fichiers', 'storeId'], true)
            && !preg_match('#^(https?:|data:)#', $v) && !preg_match('/^[a-z0-9_]{0,14}$/', $v)) $txt[] = $v;
    });
    return implode(' · ', $txt);
}

/** Les réponses d'un lead Meta (JSON [{label, valeur}]) en texte : « Question : réponse · … ». */
function rech_reponses(string $json): string
{
    $r = json_decode($json, true);
    if (!is_array($r)) return '';
    $t = [];
    foreach ($r as $x) if (is_array($x)) $t[] = trim((string) ($x['label'] ?? '') . ' : ' . str_replace('_', ' ', (string) ($x['valeur'] ?? '')));
    return implode(' · ', $t);
}
