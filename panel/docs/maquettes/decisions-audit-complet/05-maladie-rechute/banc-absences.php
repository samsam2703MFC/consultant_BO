<?php
declare(strict_types=1);
/* Le banc de Mon équipe AVEC les absences (décision 05 de l'audit complet du 05/12/2026) : banc.php ne charge pas
 * panel/src/equipe_absences.php ; cette enveloppe le charge, donne des objectifs de CA FICTIFS (le budget du jour de la
 * fenêtre d'absence), puis passe la main au banc commun. Les absences vivent dans la base de TEST donnée par
 * COCKPIT_DB_NAME (table panel_equipe_absence) ; TF Buddy reste simulé (personnel_sim.php), rien ne sort de 127.0.0.1.
 * Lancement : voir l'en-tête de capturer.cjs. */
$R = dirname(__DIR__, 5);
require $R . '/panel/src/equipe_absences.php';
if (!function_exists('resObjectifsJours')) {
    /** Des objectifs de CA par jour, FICTIFS (lundi 1 300 € … samedi 2 100 €). */
    function resObjectifsJours(int $id, array $jours): array
    {
        $poids = [1 => 1300, 2 => 1250, 3 => 1400, 4 => 1450, 5 => 1700, 6 => 2100, 7 => 1500];
        $o = [];
        foreach ($jours as $d) { $o[$d] = (float) $poids[(int) date('N', strtotime($d))]; }
        return ['jours' => $o, 'source' => 'budget', 'motif' => null];
    }
}
return require $R . '/panel/docs/maquettes/clients-panel/banc/banc.php';
