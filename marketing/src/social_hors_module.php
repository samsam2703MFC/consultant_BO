<?php
declare(strict_types=1);

/**
 * Les posts retirés des Pages des boutiques parce qu'ils n'étaient pas passés par le module Social (10/12/2026, Sam :
 * « en leur envoyant un mail de l'agent qui leur dit que le post a été détruit, et rajouter ceci dans leur fil de
 * franchisé » ; maquettes /maquettes/posts-hors-module, points 4 et 5 validés le 10/12).
 *
 * L'API Social de l'application Marketing (marketing/app/api/social/src/horsmodule.php) retire la publication chez
 * Meta, puis appelle cette route au jeton de service (erpRouteIntegration, POST) : le cockpit ne lit aucune de ses
 * tables, elle ne lit aucune des siennes.
 *
 *   POST /integration/social/publications-retirees
 *        {ref, shop, boutique, langue, canal, type, texte, permalink, publieLe, retireLe, capture (data:image/…),
 *         retraitsAnnee, lienRepublier, apercu?}
 *     → {ok, entree, deja?, email: {envoye, a[], copie[], sujet, html?, ia, langue, erreur?}}
 *
 * 1. L'entrée au fil du franchisé (consultant/src/fil_franchise.php) : « Mauvaise communication » + « Problème de
 *    communication », la capture en pièce, auteur « Trooper (automatique) », la référence Meta en dernière ligne — un
 *    second appel pour la même publication ne l'écrit pas deux fois (ni ne renvoie l'e-mail).
 * 2. L'e-mail au franchisé, écrit par Trooper (l'IA du cockpit, Anthropic::json) à partir des seuls faits, en français
 *    ou en néerlandais selon la boutique ; repli sur un texte fixe si l'IA ne répond pas. Le consultant responsable du
 *    magasin en copie. L'adresse : la fiche du magasin (Suivi des franchisés), sinon le carnet des rapports.
 *    `apercu` : l'e-mail seul, rien n'est écrit ni envoyé (« Voir l'e-mail de Trooper » de l'écran Social).
 */

const SHM_AUTEUR = 'Trooper (automatique)';
const SHM_TAGS = ['mauvaisecom', 'communication'];

/** Le code HTTP de la réponse (sans effet en ligne de commande : la recette). */
function shmCode(int $c): void
{
    if (!headers_sent()) { http_response_code($c); }
}

/** Une date « AAAA-MM-JJ HH:MM[:SS] » → [« 09/12 », « 08:14 »]. */
function shmQuand(string $d): array
{
    $t = strtotime($d) ?: time();
    return [date('d/m', $t), date('H:i', $t)];
}

/** Un extrait d'une ligne pour le fil et l'objet. */
function shmExtrait(string $texte, int $max = 80): string
{
    $l = trim((string) preg_replace('/\s+/u', ' ', $texte));
    return mb_strlen($l) > $max ? rtrim(mb_substr($l, 0, $max - 1)) . '…' : $l;
}

/** Les destinataires : le franchisé, et le consultant responsable du magasin en copie. */
function shmDestinataires(string $shop): array
{
    $m = function_exists('viMagasins') ? (viMagasins()[$shop] ?? []) : [];
    $regle = function_exists('suMagasinRegle') ? suMagasinRegle($shop) : [];
    $a = [];
    $mail = trim((string) ($regle['email'] ?? ''));
    if (filter_var($mail, FILTER_VALIDATE_EMAIL)) { $a[] = $mail; }
    if ($a === [] && function_exists('cqMailAdresses') && ($m['nom'] ?? '') !== '') { $a = cqMailAdresses([], (string) $m['nom']); }
    $copie = [];
    $resp = (string) ($regle['responsable'] ?? '');
    if ($resp !== '' && function_exists('suPersonneEmail') && ($c = suPersonneEmail($resp)) !== null && !in_array($c, $a, true)) { $copie[] = $c; }
    $prenom = trim((string) strtok(trim((string) ($m['fr'] ?? '')), ' '));
    return ['a' => array_values(array_unique($a)), 'copie' => $copie, 'prenom' => $prenom, 'consultant' => (string) ($regle['responsableNom'] ?? ''),
        'langue' => in_array($regle['langue'] ?? '', ['fr', 'nl'], true) ? (string) $regle['langue'] : ''];
}

/** Le texte fixe (repli de l'IA), FR ou NL : objet, salutation, trois paragraphes. */
function shmTexteFixe(array $f): array
{
    [$jour] = shmQuand($f['publieLe']);
    $reseau = $f['canal'] === 'instagram' ? 'Instagram' : 'Facebook';
    if ($f['langue'] === 'nl') {
        return ['sujet' => 'Uw publicatie van ' . $jour . ' is van de Pagina verwijderd',
            'salutation' => $f['prenom'] !== '' ? 'Dag ' . $f['prenom'] . ',' : 'Dag,',
            'intro' => 'De publicatie hieronder is verwijderd van de ' . $reseau . '-pagina van ' . $f['boutique'] . ': ze werd niet via de module Social gepubliceerd.',
            'uitleg' => 'De pagina’s van de winkels spreken met één stem: prijzen, promoties en beelden gaan via Social, waar ik ze samen met u voorbereid. Niets is verloren: de tekst en de foto zijn bewaard.',
            'slot' => 'Ik stel u in twee minuten een versie in de kleuren van het merk voor. Een vraag? Uw consultant staat in kopie.'];
    }
    return ['sujet' => 'Votre publication du ' . $jour . ' a été retirée de la Page',
        'salutation' => $f['prenom'] !== '' ? 'Bonjour ' . $f['prenom'] . ',' : 'Bonjour,',
        'intro' => 'La publication ci-dessous a été retirée de la Page ' . $reseau . ' de ' . $f['boutique'] . ' : elle n’est pas passée par le module Social.',
        'uitleg' => 'Les Pages des boutiques parlent d’une seule voix : les prix, les promotions et les visuels passent par Social, où je les prépare avec vous. Rien n’est perdu, le texte et la photo sont gardés.',
        'slot' => 'Je vous propose une version aux couleurs de la marque en deux minutes. Une question ? Votre consultant est en copie.'];
}

/** Le texte écrit par Trooper (l'IA), à partir des faits seuls ; null si l'IA ne répond pas ou répond hors cadre. */
function shmTexteTrooper(array $f): ?array
{
    if (!class_exists('Anthropic') || !Anthropic::configured()) { return null; }
    $langue = $f['langue'] === 'nl' ? 'néerlandais de Belgique (vouvoiement « u »)' : 'français (vouvoiement)';
    $system = 'Tu es Trooper, le community manager du réseau de boulangeries franchisées L’Atelier By. Tu écris à un franchisé dont une '
        . 'publication vient d’être retirée de la Page de sa boutique, parce qu’elle n’est pas passée par le module Social du réseau '
        . '(la règle du réseau : prix, promotions et visuels passent par Social, que tu prépares avec lui). Ton ton : chaleureux, '
        . 'direct, jamais culpabilisant ni menaçant, sans emoji, sans point d’exclamation. N’invente AUCUN fait : utilise seulement '
        . 'ceux qu’on te donne. Ne juge pas le contenu de la publication et ne le recopie pas (il est montré à part). Écris en ' . $langue . '. '
        . 'Rends : `sujet` (70 caractères au plus), `salutation` (avec le prénom s’il est donné), `intro` (ce qui a été retiré, où, '
        . 'pourquoi, 1 à 2 phrases), `explication` (la règle et le fait que le texte et la photo sont gardés, 1 à 2 phrases), '
        . '`conclusion` (proposer de republier avec toi en deux minutes, et dire que le consultant est en copie, 1 à 2 phrases).';
    [$jour, $heure] = shmQuand($f['publieLe']);
    [$jourR, $heureR] = shmQuand($f['retireLe']);
    $faits = "Prénom du franchisé : " . ($f['prenom'] !== '' ? $f['prenom'] : '(inconnu)') . "\nBoutique : " . $f['boutique']
        . "\nRéseau : " . ($f['canal'] === 'instagram' ? 'Instagram' : 'Facebook') . "\nType : " . ($f['type'] !== '' ? $f['type'] : 'publication')
        . "\nPubliée le : $jour à $heure\nRetirée le : $jourR à $heureR\nRetraits cette année pour cette boutique : " . $f['retraitsAnnee']
        . "\nConsultant en copie : " . ($f['consultant'] !== '' ? $f['consultant'] : 'oui');
    $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['sujet', 'salutation', 'intro', 'explication', 'conclusion'],
        'properties' => array_fill_keys(['sujet', 'salutation', 'intro', 'explication', 'conclusion'], ['type' => 'string'])];
    try { $r = Anthropic::json($system, $faits, $schema, 800, null, 40); } catch (Throwable $e) { return null; }
    $j = is_array($r['json'] ?? null) ? $r['json'] : null;
    if ($j === null) { return null; }
    $t = array_map(static fn ($v) => trim(strip_tags((string) $v)), $j);
    foreach (['sujet' => 90, 'salutation' => 60, 'intro' => 400, 'explication' => 400, 'conclusion' => 400] as $k => $max) {
        if (($t[$k] ?? '') === '' || mb_strlen($t[$k]) > $max) { return null; }
    }
    return ['sujet' => $t['sujet'], 'salutation' => $t['salutation'], 'intro' => $t['intro'], 'uitleg' => $t['explication'], 'slot' => $t['conclusion']];
}

/** L'e-mail complet (gabarit du design system, shared/src/doc.php). */
function shmEmailHtml(array $f, array $t, bool $ia): string
{
    $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $nl = $f['langue'] === 'nl';
    [$jour, $heure] = shmQuand($f['publieLe']);
    [$jourR, $heureR] = shmQuand($f['retireLe']);
    $quand = $nl ? 'Gepubliceerd op ' . $jour . ' om ' . $heure . ' · verwijderd op ' . $jourR . ' om ' . $heureR
        : 'Publiée le ' . $jour . ' à ' . $heure . ' · retirée le ' . $jourR . ' à ' . $heureR;
    $image = (string) ($f['capture'] ?? '');
    $bloc = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:4px 0 14px;border:1px solid ' . DOC_LINE . ';border-radius:10px;background:#FBF9F5"><tr>'
        . ($image !== '' ? '<td width="96" valign="top" style="padding:12px 0 12px 12px"><img src="' . $e($image) . '" alt="" width="84" style="width:84px;height:auto;display:block;border-radius:6px"></td>' : '')
        . '<td valign="top" style="padding:12px 14px;font-family:' . DOC_FONT . ';font-size:13px;line-height:1.5;color:' . DOC_INK . '">'
        . ($f['texte'] !== '' ? $e(shmExtrait($f['texte'], 220)) : '<span style="color:' . DOC_MUTED . '">' . ($nl ? '(zonder tekst)' : '(sans texte)') . '</span>')
        . '<div style="margin-top:6px;font-size:11px;color:' . DOC_MUTED . '">' . $e($quand) . '</div></td></tr></table>';
    $corps = docMailP($e($t['salutation'])) . docMailP($e($t['intro'])) . $bloc . docMailP($e($t['uitleg']))
        . ($f['lienRepublier'] !== '' ? docMailBouton($nl ? 'Opnieuw publiceren met Trooper' : 'Republier avec Trooper', $f['lienRepublier']) : '')
        . docMailP($e($t['slot']))
        . docMailSignature(['nom' => 'Trooper', 'fonction' => $nl ? 'Communitymanager van het netwerk' : 'Community manager du réseau', 'service' => 'L’Atelier By']);
    $pied = docMailPied($e($nl ? 'Automatische e-mail · ' . ($ia ? 'de tekst is door de AI geschreven op basis van de feiten hierboven.' : 'vaste tekst.')
        : 'E-mail automatique · ' . ($ia ? 'le texte est rédigé par l’IA à partir des faits ci-dessus (boutique, date, publication).' : 'texte fixe.')));
    return docMail(['sujet' => $t['sujet'], 'corps' => $corps, 'pied' => $pied, 'service' => 'Social']);
}

/** L'expéditeur : Trooper, à l'adresse du compte SMTP du cockpit (l'enveloppe ne change pas). */
function shmExpediteur(): string
{
    $x = (string) (Smtp::config()['expediteur'] ?? '');
    $adresse = preg_match('/<([^>]+)>/', $x, $m) ? $m[1] : trim($x);
    return filter_var($adresse, FILTER_VALIDATE_EMAIL) ? 'Trooper · L’Atelier By <' . $adresse . '>' : '';
}

/** Les faits lus dans le corps de l'appel, vérifiés. Rend [faits, erreur]. */
function shmFaits(array $b): array
{
    $shop = trim((string) ($b['shop'] ?? ''));
    if (!function_exists('filMagasinConnu') || !filMagasinConnu($shop)) { return [null, 'magasin inconnu']; }
    $ref = trim((string) ($b['ref'] ?? ''));
    if (!preg_match('/^[\w.:-]{1,100}$/', $ref)) { return [null, 'référence Meta illisible']; }
    $publie = function_exists('filDateHeure') ? filDateHeure($b['publieLe'] ?? '') : null;
    $retire = function_exists('filDateHeure') ? filDateHeure($b['retireLe'] ?? '') : null;
    if ($publie === null || $retire === null) { return [null, 'dates illisibles']; }
    $capture = (string) ($b['capture'] ?? '');
    if ($capture !== '' && !preg_match('#^data:image/(jpeg|png|webp);base64,#', $capture)) { $capture = ''; }
    $lien = (string) ($b['lienRepublier'] ?? '');
    $d = shmDestinataires($shop);
    $m = function_exists('viMagasins') ? (viMagasins()[$shop] ?? []) : [];
    return [['ref' => $ref, 'shop' => $shop, 'boutique' => trim((string) ($b['boutique'] ?? '')) ?: (string) ($m['nom'] ?? $shop),
        'canal' => ($b['canal'] ?? '') === 'instagram' ? 'instagram' : 'facebook', 'type' => mb_substr(trim((string) ($b['type'] ?? '')), 0, 40),
        'texte' => mb_substr(trim((string) ($b['texte'] ?? '')), 0, 3000), 'permalink' => preg_match('#^https://#', (string) ($b['permalink'] ?? '')) ? (string) $b['permalink'] : '',
        'publieLe' => $publie, 'retireLe' => $retire, 'capture' => $capture, 'retraitsAnnee' => max(1, (int) ($b['retraitsAnnee'] ?? 1)),
        'lienRepublier' => preg_match('#^https?://#', $lien) ? $lien : '',
        'langue' => $d['langue'] !== '' ? $d['langue'] : (($b['langue'] ?? '') === 'nl' ? 'nl' : 'fr'),
        'prenom' => $d['prenom'], 'consultant' => $d['consultant'], 'a' => $d['a'], 'copie' => $d['copie']], null];
}

/** Le texte de l'entrée au fil (en français : le fil ne se lit qu'au cockpit). */
function shmTexteFil(array $f, ?array $email): string
{
    [$jour, $heure] = shmQuand($f['publieLe']);
    $l = 'Publication retirée de la Page ' . ($f['canal'] === 'instagram' ? 'Instagram' : 'Facebook') . ' : publiée le ' . $jour . ' à ' . $heure
        . ' hors module Social' . ($f['texte'] !== '' ? ' (« ' . shmExtrait($f['texte']) . ' »)' : '') . '.';
    if ($email !== null) {
        $l .= "\n" . (!empty($email['envoye']) ? '✉ E-mail de Trooper envoyé à ' . implode(', ', $email['a']) . ($email['copie'] ? ' · copie : ' . implode(', ', $email['copie']) : '')
            : '✉ E-mail non envoyé' . (($email['erreur'] ?? '') !== '' ? ' : ' . $email['erreur'] : ''));
    }
    $l .= "\n" . $f['retraitsAnnee'] . ($f['retraitsAnnee'] === 1 ? 'er' : 'e') . ' retrait cette année.';
    if ($f['permalink'] !== '') { $l .= "\nLien d’origine : " . $f['permalink']; }
    return $l . "\nRéf. Meta : " . $f['ref'];
}

/** POST /integration/social/publications-retirees */
function ep_shm_publication_retiree(): array
{
    $b = body();
    [$f, $err] = shmFaits($b);
    if ($f === null) { shmCode(422); return ['ok' => false, 'error' => $err]; }
    $t = shmTexteTrooper($f);
    $ia = $t !== null;
    $t ??= shmTexteFixe($f);
    $html = shmEmailHtml($f, $t, $ia);
    $email = ['envoye' => false, 'a' => $f['a'], 'copie' => $f['copie'], 'sujet' => $t['sujet'], 'ia' => $ia, 'langue' => $f['langue']];
    if (!empty($b['apercu'])) { return ['ok' => true, 'apercu' => true, 'email' => $email + ['html' => $html]]; }

    filTables();
    // Déjà noté (le premier appel a écrit, sa réponse s'est perdue) : ni seconde entrée, ni second e-mail.
    $deja = Db::row('SELECT id FROM con_fil_entree WHERE shop_id = ? AND auteur = ? AND texte LIKE ?', [$f['shop'], SHM_AUTEUR, '%Réf. Meta : ' . $f['ref']]);
    if ($deja !== null) { return ['ok' => true, 'deja' => true, 'entree' => (int) $deja['id'], 'email' => ['envoye' => null] + $email]; }

    // L'entrée d'abord (sans l'e-mail), puis l'e-mail, puis l'entrée complétée : un appel répété n'envoie jamais deux fois.
    $r = wr_fil_entree_creer(['shop' => $f['shop'], 'texte' => shmTexteFil($f, null), 'tags' => SHM_TAGS, 'le' => $f['retireLe'],
        'type' => $f['capture'] !== '' ? 'capture' : 'note', 'auteur' => SHM_AUTEUR,
        'pieces' => $f['capture'] !== '' ? [['genre' => 'capture', 'data' => $f['capture']]] : []]);
    if (empty($r['ok'])) {
        // Une capture refusée par le fil (format, poids) ne bloque pas l'entrée : réessai sans elle.
        $r = wr_fil_entree_creer(['shop' => $f['shop'], 'texte' => shmTexteFil($f, null), 'tags' => SHM_TAGS, 'le' => $f['retireLe'], 'type' => 'note', 'auteur' => SHM_AUTEUR]);
        if (empty($r['ok'])) { shmCode(500); return ['ok' => false, 'error' => 'fil : ' . (string) ($r['error'] ?? 'entrée non enregistrée')]; }
        shmCode(200);   // le premier essai avait posé son refus
    }
    $id = (int) $r['entree']['id'];

    if ($f['a'] === []) { $email['erreur'] = 'aucune adresse pour ce magasin (Suivi des franchisés › fiche du magasin)'; }
    elseif (!Smtp::configured()) { $email['erreur'] = 'SMTP non configuré'; }
    else {
        $envoyes = [];
        foreach ($f['a'] as $i => $dest) {
            // Le consultant n'est en copie que du premier message (pas une copie par adresse du franchisé).
            if (Smtp::envoyer($dest, $t['sujet'], $html, [], shmExpediteur(), $i === 0 ? $f['copie'] : [])) { $envoyes[] = $dest; }
            else { $email['erreur'] = (string) Smtp::$lastError; }
        }
        $email['envoye'] = $envoyes !== [];
        $email['a'] = $envoyes !== [] ? $envoyes : $f['a'];
        if ($envoyes !== []) { unset($email['erreur']); }
    }
    Db::exec('UPDATE con_fil_entree SET texte = ?, maj_le = ? WHERE id = ?', [shmTexteFil($f, $email), date('Y-m-d H:i:s'), $id]);
    if (function_exists('journalAdd')) {
        journalAdd('Trooper', 'Social', (string) $f['boutique'], 'Publication ' . $f['canal'] . ' retirée (hors module) · fil noté · e-mail ' . ($email['envoye'] ? 'envoyé' : 'non envoyé'));
    }
    return ['ok' => true, 'entree' => $id, 'email' => $email];
}

/** Les routes de ce fichier ; null si la route n'est pas d'ici. */
function shmRoute(string $method, string $path): mixed
{
    if ($method === 'POST' && $path === '/integration/social/publications-retirees') { return ep_shm_publication_retiree(); }
    return null;
}
