<?php
declare(strict_types=1);

/**
 * Le registre des renommages de la réorganisation en quatre domaines (19/11/2026) : ancien nom → nouveau nom, par
 * domaine. Les migrations shared/db/migrations/00N_*_tables.php le lisent ; la remise à zéro (bin/deploy.sh,
 * shared/bin/db_admin.php) y retrouve les tables qui s'appelaient ceo_* ; les tests vérifient qu'aucun ancien nom ne
 * reste dans le code. Les anciens noms ne vivent plus qu'ici et dans les migrations.
 */
const REORG_TABLES = [
    'FOR' => [   // Formation
        'ceo_manuel_formation' => 'for_manuel_formation',
        'ceo_manuel_procedure' => 'for_manuel_procedure',
        'ceo_ref_bloc' => 'for_ref_bloc',
        'ceo_ref_corresp' => 'for_ref_corresp',
        'ceo_ref_domaine' => 'for_ref_domaine',
        'ceo_ref_formation' => 'for_ref_formation',
        'ceo_ref_item' => 'for_ref_item',
        'ceo_ref_po_point' => 'for_ref_po_point',
        'ceo_ref_po_section' => 'for_ref_po_section',
        'ceo_ref_souscat' => 'for_ref_souscat',
        'ceo_sop' => 'for_sop',
        'ceo_sop_personne' => 'for_sop_personne',
        'ceo_sop_suivi' => 'for_sop_suivi',
        'ceo_sop_tache' => 'for_sop_tache',
        'ceo_sop_version' => 'for_sop_version',
        'ceo_tablette_acces' => 'for_tablette_acces',
        'ceo_tablette_essai' => 'for_tablette_essai',
        'ceo_tablette_gestion_essai' => 'for_tablette_gestion_essai',
        'ceo_tablette_magasin' => 'for_tablette_magasin',
    ],
    'MAR' => [   // Marketing
        'ceo_fid_jour' => 'mar_fid_jour',
        'ceo_fid_profil' => 'mar_fid_profil',
        'ceo_fid_regle' => 'mar_fid_regle',
        'ceo_fid_ticket' => 'mar_fid_ticket',
        'ceo_fid_visite' => 'mar_fid_visite',
        'ceo_md_form' => 'mar_md_form',
        'ceo_md_journal' => 'mar_md_journal',
        'ceo_md_lead' => 'mar_md_lead',
        'ceo_md_shop' => 'mar_md_shop',
        'ceo_promo' => 'mar_promo',
        'ceo_promo_mecanique' => 'mar_promo_mecanique',
        'ceo_prospect' => 'mar_prospect',
    ],
    'PANEL' => [   // Dashboard franchisé
        'aia_bundle' => 'panel_aia_bundle',
        'aia_cache' => 'panel_aia_cache',
        'aia_conversation' => 'panel_aia_conversation',
        'aia_fiche' => 'panel_aia_fiche',
        'aia_manuel_passage' => 'panel_aia_manuel_passage',
        'aia_modele' => 'panel_aia_modele',
        'aia_question' => 'panel_aia_question',
        'aia_reglage' => 'panel_aia_reglage',
        'aia_visuel' => 'panel_aia_visuel',
        'ceo_hist_heure' => 'panel_hist_heure',
        'ceo_hist_jour' => 'panel_hist_jour',
        'ceo_hist_produit' => 'panel_hist_produit',
        'ceo_matiere_code' => 'panel_matiere_code',
        'ceo_reclamation_photo' => 'panel_reclamation_photo',
        'ceo_revue_soir' => 'panel_revue_soir',
        'ceo_shop_day_note' => 'panel_shop_day_note',
        'ceo_tablette_remarque' => 'panel_tablette_remarque',
        'mot_borne' => 'panel_mot_borne',
        'mot_grand_prix' => 'panel_mot_grand_prix',
        'mot_pointage' => 'panel_mot_pointage',
        'mot_profil' => 'panel_mot_profil',
        'pil_auto_reglage' => 'panel_auto_reglage',
        'pil_boite_auto' => 'panel_boite_auto',
        'pil_boite_etat' => 'panel_boite_etat',
        'pil_boite_journal' => 'panel_boite_journal',
        'pil_boite_modele' => 'panel_boite_modele',
        'pil_equipe_mail' => 'panel_equipe_mail',
        'pil_frais_tva' => 'panel_frais_tva',
        'pil_tresorerie_plan' => 'panel_tresorerie_plan',
    ],
    'CON' => [   // Pilotage consultant
        'ceo_alert_rule' => 'con_alert_rule',
        'ceo_audit_alerte' => 'con_audit_alerte',
        'ceo_audit_campagne' => 'con_audit_campagne',
        'ceo_audit_copie' => 'con_audit_copie',
        'ceo_audit_destinataire' => 'con_audit_destinataire',
        'ceo_audit_question' => 'con_audit_question',
        'ceo_audit_reponse' => 'con_audit_reponse',
        'ceo_bench_correspondance' => 'con_bench_correspondance',
        'ceo_bench_import' => 'con_bench_import',
        'ceo_benchmark_snapshot' => 'con_benchmark_snapshot',
        'ceo_ca_demande' => 'con_ca_demande',
        'ceo_cadre_cree' => 'con_cadre_cree',
        'ceo_combo' => 'con_combo',
        'ceo_crois_cache' => 'con_crois_cache',
        'ceo_doc' => 'con_doc',
        'ceo_email_template' => 'con_email_template',
        'ceo_kpi_def' => 'con_kpi_def',
        'ceo_kpi_valeur' => 'con_kpi_valeur',
        'ceo_magasin_fiche' => 'con_magasin_fiche',
        'ceo_network_target' => 'con_network_target',
        'ceo_operateur_remarque' => 'con_operateur_remarque',
        'ceo_person' => 'con_person',
        'ceo_plan_action' => 'con_plan_action',
        'ceo_plan_engagement' => 'con_plan_engagement',
        'ceo_plan_revue' => 'con_plan_revue',
        'ceo_plan_trimestre' => 'con_plan_trimestre',
        'ceo_plano_photo' => 'con_plano_photo',
        'ceo_plano_std_emplacement' => 'con_plano_std_emplacement',
        'ceo_plano_std_montage' => 'con_plano_std_montage',
        'ceo_plano_std_photo' => 'con_plano_std_photo',
        'ceo_plano_std_zone' => 'con_plano_std_zone',
        'ceo_prod_fin' => 'con_prod_fin',
        'ceo_prod_product' => 'con_prod_product',
        'ceo_prod_revue' => 'con_prod_revue',
        'ceo_product' => 'con_product',
        'ceo_product_month_sales' => 'con_product_month_sales',
        'ceo_project' => 'con_project',
        'ceo_project_cost' => 'con_project_cost',
        'ceo_project_crm' => 'con_project_crm',
        'ceo_project_levid' => 'con_project_levid',
        'ceo_project_milestone' => 'con_project_milestone',
        'ceo_project_task' => 'con_project_task',
        'ceo_project_template' => 'con_project_template',
        'ceo_pwa_client' => 'con_pwa_client',
        'ceo_pwa_jour' => 'con_pwa_jour',
        'ceo_pwa_visite' => 'con_pwa_visite',
        'ceo_rapport' => 'con_rapport',
        'ceo_rapport_run' => 'con_rapport_run',
        'ceo_report_schedule' => 'con_report_schedule',
        'ceo_shop_budget' => 'con_shop_budget',
        'ceo_shop_budget_line' => 'con_shop_budget_line',
        'ceo_shop_budget_month' => 'con_shop_budget_month',
        'ceo_shop_charge_month' => 'con_shop_charge_month',
        'ceo_shop_month_note' => 'con_shop_month_note',
        'ceo_shop_month_perf' => 'con_shop_month_perf',
        'ceo_shop_profil_heure' => 'con_shop_profil_heure',
        'ceo_shop_profil_jour' => 'con_shop_profil_jour',
        'ceo_stock_evenement' => 'con_stock_evenement',
        'ceo_stock_releve' => 'con_stock_releve',
        'ceo_supplier' => 'con_supplier',
        'ceo_task_annotation' => 'con_task_annotation',
        'ceo_task_issue' => 'con_task_issue',
        'ceo_verif_ca' => 'con_verif_ca',
        'ceo_verif_correction' => 'con_verif_correction',
        'ceo_verif_inventaire' => 'con_verif_inventaire',
        'ceo_verif_jour' => 'con_verif_jour',
        'ceo_verif_recette' => 'con_verif_recette',
        'hdk_demande' => 'con_hdk_demande',
        'hdk_mission' => 'con_hdk_mission',
        'pil_cq_analyse' => 'con_cq_analyse',
        'pil_cq_exemple' => 'con_cq_exemple',
        'pil_cq_ia' => 'con_cq_ia',
        'pil_fil' => 'con_fil',
        'pil_fil_entree' => 'con_fil_entree',
        'pil_fil_piece' => 'con_fil_piece',
        'pla_contenant' => 'con_pla_contenant',
        'pla_format' => 'con_pla_format',
        'pla_meuble' => 'con_pla_meuble',
        'pla_montage' => 'con_pla_montage',
        'pla_niveau' => 'con_pla_niveau',
        'pla_note' => 'con_pla_note',
        'pla_placement' => 'con_pla_placement',
        'pla_slot' => 'con_pla_slot',
        'pla_zone' => 'con_pla_zone',
    ],
    // Le portail Commercial (19/11/2026) : la Prospection y passe, sa table avec elle (migration 006). Un second
    // renommage pour une table déjà renommée par 003 : reorgExCeo() suit la chaîne jusqu'au nom d'aujourd'hui.
    'SM' => [   // Commercial
        'mar_prospect' => 'sm_prospect',
    ],
    // Trooper (29/11/2026, Sam : « toutes les tables de la suite sont ai_tro_ ») : migration 007 ; Troop fait le même
    // renommage s'il passe avant elle (trooper/src/schema.php, tr_schema_renommer).
    'TRO' => [   // Trooper
        'troop_reglages' => 'ai_tro_reglages',
        'troop_regles' => 'ai_tro_regles',
        'troop_regles_hist' => 'ai_tro_regles_hist',
        'troop_conversations' => 'ai_tro_conversations',
        'troop_messages' => 'ai_tro_messages',
        'troop_questions' => 'ai_tro_questions',
        'troop_missions' => 'ai_tro_missions',
        'troop_actions' => 'ai_tro_actions',
        'troop_memoire' => 'ai_tro_memoire',
        'troop_depots' => 'ai_tro_depots',
        'troop_classes' => 'ai_tro_classes',
        'troop_api' => 'ai_tro_api',
        'troop_dossier' => 'ai_tro_dossier',
    ],
    // Suivi franchisé (12/12/2026) : le countdown, la formation, l'examen et les guides quittent le CRM (migration 008).
    // Les anciens noms restent LUS par le CRM à travers des vues de compatibilité (créées par la migration).
    'SF' => [   // Suivi franchisé
        'crm_cdn_modele' => 'for_cdn_modele',
        'crm_cdn_projets' => 'for_cdn_projets',
        'crm_cdn_points' => 'for_cdn_points',
        'crm_cdn_pieces' => 'for_cdn_pieces',
        'crm_cdn_acces' => 'for_cdn_acces',
        'crm_cdn_pin_essais' => 'for_cdn_pin_essais',
        'crm_cdn_push' => 'for_cdn_push',
        'crm_cdn_notifs' => 'for_cdn_notifs',
        'crm_cdn_events' => 'for_cdn_events',
        'crm_fmt_suivis' => 'for_fmt_suivis',
        'crm_fmt_formateurs' => 'for_fmt_formateurs',
        'crm_fmt_validations' => 'for_fmt_validations',
        'crm_fmt_photos' => 'for_fmt_photos',
        'crm_exam_ouverture' => 'for_exam_ouverture',
        'crm_exam_passage' => 'for_exam_passage',
        'crm_gd_equipe' => 'for_gd_equipe',
        'crm_gd_recyclages' => 'for_gd_recyclages',
        'crm_gd_rappels' => 'for_gd_rappels',
    ],
];

/** Tous les renommages, tous domaines : [ancien => nouveau]. */
function reorgTables(): array
{
    return array_merge(...array_values(REORG_TABLES));
}

/**
 * Les noms d'aujourd'hui des tables qui s'appelaient ceo_* : la remise à zéro et l'inventaire des stocks les traitent
 * comme avant. Un nom renommé une seconde fois (ceo_prospect → mar_prospect → sm_prospect) est suivi jusqu'au bout.
 */
function reorgExCeo(): array
{
    $t = reorgTables();
    $out = [];
    foreach ($t as $a => $n) {
        if (!str_starts_with($a, 'ceo_')) { continue; }
        for ($i = 0; isset($t[$n]) && $i < 10; $i++) { $n = $t[$n]; }
        $out[] = $n;
    }
    return $out;
}
