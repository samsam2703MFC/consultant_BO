<?php
declare(strict_types=1);

/*
 * Fiche candidat → « Que s'est-il passé ? » → résumé d'appel par l'IA (client, 7 nov. 2026 : maquette 13,
 * « Vous dictez après l'appel. L'IA propose la note, les cases à cocher, le rappel et les champs de la fiche à
 * remplir. Rien n'est écrit avant « Enregistrer » »).
 *
 * POST /appel/resume {nom, texte, issue, cases: [{k, label}]} → {ok, proposition: {note, cases[], rappel, fiche{}, dossier{}}}.
 * LECTURE SEULE : rien n'est écrit ici, l'écran applique ce que le consultant garde. Tout ce que rend l'IA est
 * relu : une case qui n'est pas de l'étape, un champ hors de la liste, une date illisible sont écartés.
 */

/** Champs de la fiche que l'IA peut proposer (clé = champ de la fiche dans l'écran). */
const APPEL_FICHE = [
    'phone' => 'Téléphone',
    'postalCode' => 'Code postal (4 chiffres)',
    'localite' => 'Localité',
    'adresse' => 'Adresse du domicile',
    'naissanceDate' => 'Date de naissance (AAAA-MM-JJ)',
    'naissanceLieu' => 'Lieu de naissance',
    'nationalite' => 'Nationalité (ex. belge)',
    'situationMatrimoniale' => 'Situation matrimoniale (ex. marié(e) sous le régime légal, cohabitant(e) légal(e), célibataire)',
    'personne2Nom' => 'Deuxième personne / co-candidat (prénom et nom)',
];

/** Valeurs du dossier DIP et contrat (`crm_doc_valeurs`) que l'IA peut proposer. */
const APPEL_DOSSIER = [
    'apport_montant' => 'Apport personnel / fonds propres (montant en euros, ex. « 45.000,00 euros »)',
    'associe' => 'Associé (prénom et nom)',
    'franchise_statut' => 'Société du franchisé : « en formation » ou « constituée »',
    'franchise_denomination' => 'Dénomination de la société',
    'franchise_forme' => 'Forme de la société (SRL, SA…)',
    'fiduciaire_nom' => 'Fiduciaire',
    'comptable_nom' => 'Comptable',
];

function appel_resume(array $b): array
{
    $texte = trim((string) ($b['texte'] ?? ''));
    $nom = trim((string) ($b['nom'] ?? ''));
    if ($texte === '') return ['error' => 'vide', 'message' => 'Rien à résumer : dictez ou tapez ce qui s’est dit.', 'code' => 422];
    if (mb_strlen($texte) > 8000) $texte = mb_substr($texte, 0, 8000);
    $key = ai_key();
    if (!$key || !function_exists('curl_init')) return ['error' => 'ai_not_configured', 'message' => 'IA non configurée : renseignez la clé dans Paramètres → Connexions → Intelligence artificielle.', 'code' => 503];

    $cases = [];
    foreach (is_array($b['cases'] ?? null) ? $b['cases'] : [] as $c) {
        $k = (string) ($c['k'] ?? '');
        if ($k !== '' && preg_match('/^[A-Za-z0-9_-]{1,40}$/', $k)) $cases[$k] = mb_substr(trim((string) ($c['label'] ?? $k)), 0, 160);
    }
    $issue = ['repondu' => 'il a répondu', 'attente' => 'appel passé, on attend sa réponse', 'sans_reponse' => 'pas de réponse'][(string) ($b['issue'] ?? '')] ?? 'non précisée';
    $etape = mb_substr(trim((string) ($b['etape'] ?? '')), 0, 160);
    $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Brussels'));
    $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $listeCases = $cases ? implode("\n", array_map(fn ($k, $l) => "- $k : $l", array_keys($cases), $cases)) : '(aucune)';
    $listeFiche = implode("\n", array_map(fn ($k, $l) => "- $k : $l", array_keys(APPEL_FICHE), APPEL_FICHE));
    $listeDossier = implode("\n", array_map(fn ($k, $l) => "- $k : $l", array_keys(APPEL_DOSSIER), APPEL_DOSSIER));
    $prompt = "Tu aides un consultant de L'Atelier By (réseau belge de franchise en boulangerie) à consigner un appel téléphonique avec un candidat franchisé.\n"
        . "Nous sommes le " . $jours[(int) $now->format('w')] . ' ' . $now->format('d/m/Y') . ', il est ' . $now->format('H:i') . " (heure de Bruxelles).\n"
        . "Candidat : $nom. Étape du parcours : " . ($etape !== '' ? $etape : 'non précisée') . ". Issue de l'appel : $issue.\n\n"
        . "Voici ce que le consultant a dicté après l'appel (transcription, parfois imparfaite) :\n\"\"\"\n$texte\n\"\"\"\n\n"
        . "Réponds UNIQUEMENT par un objet JSON, sans texte autour, de la forme :\n"
        . "{\"note\": \"…\", \"cases\": [\"clé\"], \"rappel\": {\"quand\": \"AAAA-MM-JJ HH:MM\", \"motif\": \"…\"} ou null, \"fiche\": {\"clé\": \"valeur\"}, \"dossier\": {\"clé\": \"valeur\"}}\n\n"
        . "Règles :\n"
        . "- note : le compte rendu de l'appel en français, phrases courtes et factuelles (3 à 6 lignes), sans rien inventer ni ajouter. Pas de formule de politesse.\n"
        . "- cases : les clés des cases de l'étape que l'appel permet de cocher, SEULEMENT si la dictée le dit clairement. Cases possibles :\n$listeCases\n"
        . "- rappel : seulement si la dictée parle d'un prochain contact (« je le rappelle jeudi »). Un jour sans heure = 10:00. Un jour de semaine = le prochain à venir. Sinon null.\n"
        . "- fiche : seulement les informations DITES dans la dictée, parmi ces champs :\n$listeFiche\n"
        . "- dossier : seulement les informations DITES dans la dictée, parmi ces clés :\n$listeDossier\n"
        . "- N'invente jamais une valeur. Dans le doute, n'en mets pas.";
    $ch = curl_init(rtrim(getenv('ANTHROPIC_BASE') ?: 'https://api.anthropic.com', '/') . '/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => ['x-api-key: ' . $key, 'anthropic-version: 2023-06-01', 'content-type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['model' => ai_model(), 'max_tokens' => 1500, 'messages' => [['role' => 'user', 'content' => $prompt]]], JSON_UNESCAPED_UNICODE),
    ]);
    $resp = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($resp === false || $code < 200 || $code >= 300) {
        $detail = function_exists('tr_ai_erreur') ? tr_ai_erreur($resp) : '';
        error_log("appel_resume: HTTP $code$detail");
        $credit = is_string($resp) && stripos($resp, 'credit balance') !== false;
        return ['error' => 'ia', 'message' => $credit ? 'Le crédit de l’IA (Anthropic) est épuisé : rechargez-le, ou consignez l’appel sans résumé.' : "L’IA n’a pas répondu (HTTP $code)$detail.", 'code' => 502];
    }
    $d = json_decode((string) $resp, true);
    $txt = '';
    foreach ((array) ($d['content'] ?? []) as $c) if (($c['type'] ?? '') === 'text') $txt .= (string) $c['text'];
    if (!preg_match('/\{.*\}/s', $txt, $m)) return ['error' => 'ia', 'message' => 'Réponse de l’IA illisible : réessayez.', 'code' => 502];
    $j = json_decode($m[0], true);
    if (!is_array($j)) return ['error' => 'ia', 'message' => 'Réponse de l’IA illisible : réessayez.', 'code' => 502];
    return ['ok' => true, 'proposition' => appel_relire($j, $cases, $now)];
}

/** Ce que rend l'IA, relu : seulement ce qui est permis et lisible. */
function appel_relire(array $j, array $cases, DateTimeImmutable $now): array
{
    $note = mb_substr(trim((string) ($j['note'] ?? '')), 0, 4000);
    $cs = [];
    foreach (is_array($j['cases'] ?? null) ? $j['cases'] : [] as $k) if (is_string($k) && isset($cases[$k]) && !in_array($k, $cs, true)) $cs[] = $k;
    $rappel = null;
    if (is_array($j['rappel'] ?? null) && preg_match('/^(\d{4}-\d{2}-\d{2})[ T](\d{2}):(\d{2})/', (string) ($j['rappel']['quand'] ?? ''), $mq)) {
        $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i', "$mq[1] $mq[2]:$mq[3]", new DateTimeZone('Europe/Brussels'));
        if ($dt && $dt > $now && $dt < $now->modify('+2 years')) $rappel = ['quand' => $dt->format('Y-m-d H:i'), 'motif' => mb_substr(trim((string) ($j['rappel']['motif'] ?? '')), 0, 160) ?: 'Prochain point'];
    }
    $fiche = [];
    foreach (is_array($j['fiche'] ?? null) ? $j['fiche'] : [] as $k => $v) {
        if (!isset(APPEL_FICHE[$k]) || !is_scalar($v)) continue;
        $v = trim((string) $v);
        if ($v === '') continue;
        if ($k === 'postalCode' && !preg_match('/^\d{4}$/', $v)) continue;
        if ($k === 'naissanceDate' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || !checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4)))) continue;
        $fiche[$k] = mb_substr($v, 0, 160);
    }
    $dossier = [];
    foreach (is_array($j['dossier'] ?? null) ? $j['dossier'] : [] as $k => $v) {
        if (!isset(APPEL_DOSSIER[$k]) || !is_scalar($v)) continue;
        $v = trim((string) $v);
        if ($v === '') continue;
        if ($k === 'franchise_statut') { $v = mb_strtolower($v); if (!in_array($v, ['en formation', 'constituée'], true)) continue; }
        $dossier[$k] = mb_substr($v, 0, 300);
    }
    return ['note' => $note, 'cases' => $cs, 'rappel' => $rappel, 'fiche' => (object) $fiche, 'dossier' => (object) $dossier,
        'libelles' => ['fiche' => APPEL_FICHE, 'dossier' => APPEL_DOSSIER]];
}
