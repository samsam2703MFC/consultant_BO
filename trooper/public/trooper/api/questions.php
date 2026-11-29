<?php
// GET : les questions et les missions (et l'ordonnanceur passe : rien ne reste coincé).
// POST {op: arreter|confirmer|refuser, id} : arrêter une mission, confirmer/refuser une action.
require __DIR__ . '/_amorce.php';
tr_api(function () {
    $in = tr_entree();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $id = (int) ($in['id'] ?? 0);
        switch ((string) ($in['op'] ?? '')) {
            case 'arreter': tr_mission_arreter($id); break;
            case 'refuser':
                tr_q("UPDATE ai_tro_actions SET statut = 'refuse', maj = ? WHERE id = ? AND statut = 'attente'", [tr_maintenant(), $id]);
                break;
            case 'confirmer': {
                $a = tr_un("SELECT * FROM ai_tro_actions WHERE id = ? AND statut = 'attente'", [$id]);
                if (!$a) tr_erreur('action introuvable ou déjà traitée', 404);
                if ($a['genre'] === 'facebook') {   // le post Facebook : publié par le module Social (src/facebook.php)
                    try { tr_fb_publier($id); } catch (Throwable $e) { /* l'échec est gardé dans l'action */ }
                    if ($a['question_id'] && !(int) tr_val("SELECT COUNT(*) FROM ai_tro_actions WHERE question_id = ? AND statut = 'attente'", [(int) $a['question_id']]))
                        tr_q("UPDATE ai_tro_questions SET statut = 'repondu' WHERE id = ? AND statut = 'attente'", [(int) $a['question_id']]);
                    break;
                }
                tr_maj('ai_tro_actions', $id, ['statut' => 'en_cours', 'maj' => tr_maintenant()]);
                try {
                    $p = json_decode((string) $a['params'], true) ?: [];
                    if ($a['genre'] === 'sms') {
                        $r = tr_sms_envoyer((string) $p['numero'], (string) $p['message']);
                        $url = "SMS envoyé à {$r['a']} par {$r['plateforme']}" . ($r['id'] !== '' ? " (id {$r['id']})" : '') . ($r['expediteur'] !== '' ? ", expéditeur {$r['expediteur']}" : '');
                    } elseif ($a['genre'] === 'audit') {
                        $mid = tr_analyse_complete_lancer((float) ($p['plafond'] ?? 0), $a['question_id'] ? (int) $a['question_id'] : null);
                        $url = "Analyse complète #$mid lancée (plafond " . tr_euros((float) $p['plafond']) . ' €) : son avancement dans Questions';
                    } elseif ($a['genre'] === 'formation') {
                        [$code, $rep] = tr_cockpit_api((string) $p['methode'], (string) $p['chemin'], [], $p['corps'] ?? null);
                        if ($code >= 400) throw new RuntimeException("{$p['methode']} {$p['chemin']} → HTTP $code " . mb_substr($rep, 0, 200));
                        $url = "{$p['methode']} {$p['chemin']} → HTTP $code";
                    } else $url = tr_pull_request(tr_depot((string) $p['depot']), (string) $p['titre'], (string) $p['description'], (array) $p['fichiers']);
                    tr_maj('ai_tro_actions', $id, ['statut' => 'fait', 'resultat' => $url, 'signale' => 0, 'maj' => tr_maintenant()]);
                } catch (Throwable $e) {
                    tr_maj('ai_tro_actions', $id, ['statut' => 'erreur', 'resultat' => tr_sans_secret($e->getMessage()), 'signale' => 0, 'maj' => tr_maintenant()]);
                }
                if ($a['question_id'] && !(int) tr_val("SELECT COUNT(*) FROM ai_tro_actions WHERE question_id = ? AND statut = 'attente'", [(int) $a['question_id']]))
                    tr_q("UPDATE ai_tro_questions SET statut = 'repondu' WHERE id = ? AND statut = 'attente'", [(int) $a['question_id']]);
                break;
            }
            default: tr_erreur('opération inconnue');
        }
    }
    // GET ?id=N : une question seule (la page la suit quand le flux de parler.php a été coupé).
    if (isset($_GET['id'])) {
        $q = tr_question((int) $_GET['id']);
        if (!$q) tr_erreur('question introuvable', 404);
        tr_json(['question' => $q]);
    }
    tr_ordonnancer();
    $q = array_map(fn($r) => tr_question((int) $r['id']), tr_tous('SELECT id FROM ai_tro_questions ORDER BY id DESC LIMIT 60'));
    tr_json(['questions' => $q, 'missions' => tr_missions_liste(30)]);
});
