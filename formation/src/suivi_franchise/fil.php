<?php
declare(strict_types=1);

namespace SuiviFranchise;

/**
 * Suivi franchisé — le fil des échanges d'un dossier : les lignes du cockpit (for_sf_fil : envois d'étape, notes, messages
 * libres) et les réponses reçues au CRM (`GET messages` : e-mails et SMS ENTRANTS seulement, le CRM ne rend jamais les traces
 * des envois du cockpit, donc rien à dédoublonner). Écriture : une note, un e-mail libre, un SMS libre — jamais traduits d'office.
 */

/**
 * Le fil d'un dossier, le plus récent d'abord : {fil: [{id, source: cockpit|crm, sens, canal, objet, texte, a, de, statut,
 * smsStatut, par, le, etape}], crmErreur: ?string}. CRM muet ou qui refuse ⇒ le fil du cockpit seul + l'erreur dite.
 */
function sf_fil_lire(array $dossier, bool $crm = true): array
{
    $out = [];
    foreach (sf_fil_lignes([(int) $dossier['id']])[(int) $dossier['id']] ?? [] as $l) {
        $out[] = ['id' => 'sf:' . $l['id'], 'source' => 'cockpit', 'sens' => (string) $l['sens'], 'canal' => (string) $l['canal'], 'objet' => (string) ($l['objet'] ?? ''),
            'texte' => (string) ($l['texte'] ?? ''), 'a' => (string) ($l['a'] ?? ''), 'de' => '', 'statut' => (string) ($l['statut'] ?? ''), 'smsStatut' => '',
            'par' => (string) ($l['par'] ?? ''), 'le' => (string) $l['cree_le'], 'etape' => $l['etape_idx'] === null ? null : (int) $l['etape_idx'], '_n' => (int) $l['id']];
    }
    $erreur = null;
    if (!$crm) { return sf_fil_trier($out, null, true); }   // un geste n'attend pas le CRM : le fil du cockpit seul
    $depuis = preg_match('/^\d{4}-\d{2}-\d{2}/', (string) ($dossier['signe_le'] ?? ''), $m) === 1 ? '&depuis=' . $m[0] : '';
    try { $r = sf_crm('GET', 'messages?cand=' . (int) $dossier['cand_id'] . $depuis); } catch (\Throwable $e) { $r = null; }
    if ($r === null) { $erreur = 'Le CRM ne répond pas : les réponses reçues ne sont pas affichées.'; }
    elseif (isset($r['_http']) && (int) $r['_http'] === 409 && ($r['error'] ?? '') === 'homonyme') { $erreur = 'Deux fiches du CRM portent ce nom : les réponses ne peuvent pas être rattachées.'; }
    elseif (isset($r['_http'])) { $erreur = 'Le CRM a refusé la lecture des réponses (HTTP ' . (int) $r['_http'] . ').'; }
    elseif (!isset($r['messages']) || !is_array($r['messages'])) { $erreur = 'Réponse du CRM illisible : les réponses reçues ne sont pas affichées.'; }
    else {
        foreach ($r['messages'] as $x) {
            if (!is_array($x)) { continue; }
            $out[] = ['id' => 'crm:' . (string) ($x['id'] ?? ''), 'source' => 'crm', 'sens' => 'entrant', 'canal' => (string) ($x['canal'] ?? 'email'), 'objet' => (string) ($x['objet'] ?? ''),
                'texte' => (string) ($x['texte'] ?? ''), 'a' => (string) ($x['a'] ?? ''), 'de' => (string) ($x['de'] ?? ''), 'statut' => '', 'smsStatut' => (string) ($x['smsStatut'] ?? ''),
                'par' => '', 'le' => (string) ($x['le'] ?? ''), 'etape' => null, '_n' => 0];
        }
    }
    return sf_fil_trier($out, $erreur, false);
}

/** Le plus récent d'abord, sans le rang interne. */
function sf_fil_trier(array $out, ?string $erreur, bool $partiel): array
{
    usort($out, fn ($a, $b) => [$b['le'], $b['_n']] <=> [$a['le'], $a['_n']]);
    foreach ($out as &$l) { unset($l['_n']); }
    unset($l);
    return ['fil' => $out, 'crmErreur' => $erreur, 'filPartiel' => $partiel];
}

function sf_fil_dossier(int $id): ?array
{
    ensureSuiviFranchise();
    $st = db()->prepare('SELECT * FROM for_sf_dossiers WHERE id = ?');
    $st->execute([$id]);
    $d = $st->fetch(\PDO::FETCH_ASSOC);
    return $d ?: null;
}

/** GET /dossiers/{id}/fil. */
function sf_fil_vue(int $id): array
{
    $d = sf_fil_dossier($id);
    return $d === null ? sf_refus(404, 'introuvable') : sf_fil_lire($d);
}

/**
 * POST /dossiers/{id}/fil {canal: note|email|sms, objet?, texte}. Note : au fil (et au CRM) seulement. E-mail : à l'adresse du
 * dossier, tel quel (langue du dossier pour l'habillage, aucune traduction). SMS : un mobile exigé (422 `mobile`). Rend le fil
 * + `envoi` (envoye · echec · note) ; un envoi raté est gardé au fil avec sa raison.
 */
function sf_fil_ecrire(int $id, array $b): array
{
    $d = sf_fil_dossier($id);
    if ($d === null) { return sf_refus(404, 'introuvable'); }
    $canal = (string) ($b['canal'] ?? '');
    if (!in_array($canal, ['note', 'email', 'sms'], true)) { return sf_refus(422, 'canal'); }
    $texte = trim((string) ($b['texte'] ?? ''));
    if ($texte === '') { return sf_refus(422, 'texte'); }
    $nom = (string) $d['nom'];
    $par = sf_par();
    if ($canal === 'note') {
        sf_fil($nom, 'note', 'Note', $texte, '', 'envoye', $par, 'note', ['Note']);
        $envoi = 'note';
    } elseif ($canal === 'email') {
        $a = trim((string) ($d['email'] ?? ''));
        if ($a === '') { return sf_refus(422, 'email'); }
        $objet = trim((string) ($b['objet'] ?? ''));
        $objet = $objet !== '' ? $objet : 'Message de L\'Atelier By';
        $err = null;
        $ok = smtp_send($a, $objet, $texte, $err, [], mail_html_for($texte, (string) $d['lang']));
        $envoi = $ok ? 'envoye' : 'echec';
        sf_fil($nom, 'email', $objet, $texte . ($ok ? '' : "\n\n[Non parti : " . (string) $err . ']'), $a, $envoi, $par, 'sortant', ['Message libre']);
    } else {
        $e164 = sf_e164((string) ($d['telephone'] ?? ''));
        if ($e164 === '' || !sf_mobile($e164)) { return sf_refus(422, 'mobile'); }
        $r = sms_api_send($e164, $texte, false, true);
        $envoi = !empty($r['ok']) ? 'envoye' : 'echec';
        sf_fil($nom, 'sms', 'SMS', $texte . ($envoi === 'envoye' ? '' : "\n\n[Non parti : " . (string) ($r['error'] ?? '') . ']'), $e164, $envoi, $par, 'sortant', ['SMS', 'Message libre'],
            (string) ($r['sid'] ?? ''));
    }
    return sf_fil_lire(sf_fil_dossier($id) ?? $d, false) + ['envoi' => $envoi];
}
