<?php
// Le Formateur des manuels (04/12/2026, src/formateur.php) : la Médiathèque et les manuels du catalogue de la Formation,
// le lecteur des vidéos du dashboard magasin et l'onglet Manuel de la tablette lui parlent ici (public/trooper/formateur/).
//   GET : qui parle (connecté ou non, son prénom, son profil), et s'il peut parler aujourd'hui (refus : la raison).
//   GET ?q=<id> : une de SES questions au Formateur (statut, parole, détail, choix) — l'écran la suit si le flux coupe.
//   POST {texte, page, nouvelle?} → un flux d'événements (text/event-stream) :
//     question {id} · texte {t} · statut {texte} · fin {parole, detail, choix, refus?} · erreur {message}
// Une vraie connexion, toujours : la session de Troop par l'ERP, ou le cookie du siège du cockpit ; sur la tablette du
// magasin, le jeton de l'appareil (en-tête X-Tablette, vérifié par la Formation). Sans elle, 401 {connexion: true} —
// l'écran propose de se connecter avec ses identifiants de l'ERP (api/connexion.php) ; la tablette dit de l'ouvrir.
define('TR_SANS_GARDE', 1);
require __DIR__ . '/_amorce.php';
try { $moi = tr_formateur_identite(); }
catch (Throwable $e) { error_log('trooper formateur : ' . $e->getMessage()); tr_erreur('base de données indisponible', 503); }

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    tr_api(function () use ($moi) {
        if (isset($_GET['q'])) {
            if ($moi === null) tr_json(['erreur' => 'connexion', 'connexion' => true], 401);
            $q = tr_un("SELECT statut, parole, detail, choix FROM ai_tro_questions WHERE id = ? AND personne_id = ? AND genre = 'formateur'", [(int) $_GET['q'], (int) $moi['id']]);
            if (!$q) tr_erreur('question introuvable', 404);
            tr_json(['statut' => $q['statut'], 'parole' => (string) $q['parole'], 'detail' => (string) $q['detail'], 'choix' => json_decode((string) ($q['choix'] ?? '[]'), true) ?: []]);
        }
        tr_json(['connecte' => $moi !== null, 'moi' => $moi ? ['prenom' => tr_formateur_prenom($moi), 'profil' => $moi['profil']]
            + ($moi['profil'] === 'tablette' ? ['tablette' => $moi['nom']] : []) : null,
            'refus' => $moi ? tr_formateur_refus($moi) : '']);
    });
    exit;
}
$in = tr_entree();
if ($moi === null) tr_json(['erreur' => 'connexion', 'connexion' => true], 401);
$texte = trim(mb_substr((string) ($in['texte'] ?? ''), 0, 2000));
if ($texte === '') tr_erreur('rien à dire');
$page = tr_formateur_page($in['page'] ?? null);
set_time_limit(0);
ignore_user_abort(true);      // la réponse finit et s'enregistre même si la tablette coupe
if (function_exists('apache_setenv')) @apache_setenv('no-gzip', '1');
@ini_set('zlib.output_compression', '0');
while (ob_get_level()) ob_end_clean();
header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-store');
header('X-Accel-Buffering: no');
$envoyer = function (string $type, array $data) {
    if (connection_aborted()) return;
    echo "event: $type\ndata: " . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
    @flush();
};
echo ':' . str_repeat(' ', 2048) . "\n\n"; @flush();
$GLOBALS['TR_SIGNE_DE_VIE'] = function () { if (connection_aborted()) return; echo ": vivant\n\n"; @flush(); };
// Seuls le texte, les statuts et la question partent vers l'écran (ni la réflexion, ni le modèle, ni l'effort).
$filtre = function (string $type, array $data) use ($envoyer) {
    if ($type === 'statut') $envoyer('statut', ['texte' => (string) ($data['texte'] ?? '')]);
    elseif (in_array($type, ['texte', 'question'], true)) $envoyer($type, $data);
};
try {
    $r = tr_formateur_parler($texte, $page, $filtre, !empty($in['nouvelle']));
    $envoyer('fin', ['parole' => $r['parole'], 'detail' => $r['detail'], 'choix' => $r['choix'], 'refus' => !empty($r['refus']), 'question' => (int) ($r['question']['id'] ?? 0)]);
} catch (TrRefusApi $e) {
    $envoyer('erreur', ['message' => tr_erreur_lisible($e->getMessage())]);
} catch (Throwable $e) {
    error_log('trooper formateur : ' . $e->getMessage());
    $envoyer('erreur', ['message' => tr_erreur_lisible(tr_sans_secret($e->getMessage()))]);
}
