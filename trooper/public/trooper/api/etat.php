<?php
// GET : tout ce que la page doit savoir en s'ouvrant.
require __DIR__ . '/_amorce.php';
tr_api(function () {
    // Les dépôts de l'entreprise se relient seuls : une synchronisation à la première ouverture (une seule fois).
    if (!getenv('TROOPER_SANS_SYNCHRO_AUTO') && !(int) tr_val('SELECT COUNT(*) FROM ai_tro_depots') && tr_reglage('depots.premiere_synchro', '') === '') {
        tr_reglage_ecrire('depots.premiere_synchro', tr_maintenant());
        try { tr_mission_simple('synchro', 'Relier les dépôts de l\'entreprise'); } catch (Throwable $e) { error_log('trooper synchro : ' . $e->getMessage()); }
    }
    [$cle, $source] = tr_cle_anthropic();
    tr_json([
        'reglages' => tr_reglages_publics(),
        'cle' => ['connectee' => $cle !== '', 'source' => $source, 'fin' => $cle !== '' ? substr($cle, 0, 7) . '••••' . substr($cle, -3) : ''],
        'modele' => $cle !== '' ? tr_modele() : (tr_reglage('modele.auto') === '1' ? TR_MODELE_DEFAUT : (string) tr_reglage('modele.choisi')),
        'modeles' => json_decode((string) tr_reglage('modele.liste', '[]'), true) ?: [],
        'effort' => tr_effort(),
        'mots' => (function () { tr_ecoute_mots_a_jour(); $c = json_decode((string) tr_reglage('ecoute.mots_auto_compte', '{}'), true) ?: [];
            return ['familles' => $c['familles'] ?? [], 'erreurs' => $c['erreurs'] ?? [], 'gardes' => count(tr_ecoute_mots()), 'le' => (string) tr_reglage('ecoute.mots_auto_le', '')]; })(),
        'effort_auto' => tr_reglage('effort.auto', '1') === '1',
        'caractere' => tr_caractere_version(),
        'parametres' => array_column(tr_tous("SELECT cle, texte FROM ai_tro_regles WHERE type = 'parametre'"), 'texte', 'cle'),
        'compteurs' => [
            'depots' => (int) tr_val('SELECT COUNT(*) FROM ai_tro_depots WHERE actif = 1'),
            'api' => (int) tr_val('SELECT COUNT(*) FROM ai_tro_api'),
            'memoire' => (int) tr_val('SELECT COUNT(*) FROM ai_tro_memoire WHERE archive = 0'),
            'en_cours' => (int) tr_val("SELECT COUNT(*) FROM ai_tro_missions WHERE parent_id IS NULL AND statut = 'en_cours'"),
            'attente' => (int) tr_val("SELECT COUNT(*) FROM ai_tro_actions WHERE statut = 'attente'"),
        ],
        'jetons_github' => count(tr_jetons_github()),
        'sms' => (function () { [$c, $s] = tr_cle_sms(); return ['cle' => $c !== '', 'source' => $s, 'fin' => $c !== '' ? '••••' . substr($c, -4) : '', 'expediteur' => (string) tr_reglage('sms.expediteur', '')]; })(),
        'voix_el' => (function () { [$c, $s] = tr_cle_elevenlabs(); return ['cle' => $c !== '', 'source' => $s, 'voix' => $c !== '' ? tr_el_voix_choisie() : '']; })(),
        'derniere' => tr_question((int) tr_val('SELECT id FROM ai_tro_questions ORDER BY id DESC LIMIT 1')),
    ]);
});
