<?php
declare(strict_types=1);

/**
 * Cockpit CEO — contrôleur frontal de l'API REST.
 * Base d'URL attendue : /api/cockpit/… (voir contrat-api.md).
 */

require __DIR__ . '/../../../shared/src/Db.php';
require_once __DIR__ . '/../../../shared/src/erp_cles.php';
require __DIR__ . '/../../../shared/src/trooper_service.php';   // Le jeton de service de Trooper (X-Trooper-Jeton, 04/12/2026)
require __DIR__ . '/../../../shared/src/trooper_bureaux.php';   // Les bureaux pour Trooper : liste légère, détail, relier un lead (12/12/2026)
require __DIR__ . '/../../../shared/src/endpoints.php';
require __DIR__ . '/../../../consultant/src/budget_crm.php';   // Répartition des charges alignée sur le CRM (07/11/2026)
require __DIR__ . '/../../../shared/src/writes.php';
require __DIR__ . '/../../../shared/src/usage_portails.php';   // Les compteurs des sept portails, les rails déclarés (17/12/2026)
require __DIR__ . '/../../../marketing/src/mkt_types.php';
require __DIR__ . '/../../../marketing/src/fbcontrole.php';
require __DIR__ . '/../../../marketing/src/meta_graph.php';
require __DIR__ . '/../../../marketing/src/linkedin_api.php';
require __DIR__ . '/../../../marketing/src/social_publication.php';
require __DIR__ . '/../../../marketing/src/brand_guard.php';
require __DIR__ . '/../../../marketing/src/metadonnee.php';
require __DIR__ . '/../../../shared/src/installer.php';
require __DIR__ . '/../../../marketing/src/marketing_tables.php';
require __DIR__ . '/../../../consultant/src/con_tables.php';
require __DIR__ . '/../../../shared/src/auth.php';
require __DIR__ . '/../../../shared/src/acces.php';   // L'accès : les comptes de la console franchisé (13/11/2026)
require __DIR__ . '/../../../shared/src/connexion.php';   // La connexion commune par téléphone et SMS, la matrice des accès (12/12/2026)
require __DIR__ . '/../../../shared/src/acces_magasin.php';   // La connexion d'un magasin : téléphone, PIN, SMS, 24 h ; les minutes du dashboard (18/12/2026)
require __DIR__ . '/../../../shared/src/panel_api.php';
require __DIR__ . '/../../../shared/src/erp_api.php';
require __DIR__ . '/../../../shared/src/anthropic.php';
require __DIR__ . '/../../../marketing/src/google_api.php';
require __DIR__ . '/../../../marketing/src/newsletter.php';
require __DIR__ . '/../../../marketing/src/newsletter_envoi.php';
require __DIR__ . '/../../../marketing/src/fidelite.php';
require __DIR__ . '/../../../marketing/src/fidelite_profils.php';   // Fidélité › Profils clients (12/11/2026)
require __DIR__ . '/../../../panel/src/assistant_magasin.php';   // L'assistant du dashboard magasin (12/11/2026)
require __DIR__ . '/../../../marketing/src/fidelite_cartes.php';     // Les cartes de fidélité, lues dans l'ERP (13/11/2026)
require __DIR__ . '/../../../consultant/src/visites_questions.php';
require __DIR__ . '/../../../consultant/src/visites.php';
require __DIR__ . '/../../../consultant/src/visites_kpi.php';
require __DIR__ . '/../../../consultant/src/visites_conformite.php';
require __DIR__ . '/../../../consultant/src/visites_cadre.php';
require __DIR__ . '/../../../consultant/src/franchises.php';
require __DIR__ . '/../../../consultant/src/suivi.php';
require __DIR__ . '/../../../consultant/src/plan_fil.php';               // Le fil du Plan d'action du dashboard magasin (18/12/2026)
require __DIR__ . '/../../../consultant/src/audits.php';          // Pilotage › Audit fournisseurs (12/11/2026)
require __DIR__ . '/../../../consultant/src/suivi_sources.php';
require __DIR__ . '/../../../shared/src/smtp.php';
require __DIR__ . '/../../../shared/src/ponderation.php';
require __DIR__ . '/../../../shared/src/push.php';
require __DIR__ . '/../../../shared/src/resultat.php';
require __DIR__ . '/../../../shared/src/resultat_pdf.php';
require __DIR__ . '/../../../consultant/src/plan.php';
require __DIR__ . '/../../../consultant/src/plan_pdf.php';
require __DIR__ . '/../../../panel/src/stats_ventes.php';
require __DIR__ . '/../../../panel/src/historique_ventes.php';   // L'historique des ventes, 18 mois, pour l'assistant (14/11/2026)
require __DIR__ . '/../../../marketing/src/promos_ventes.php';
require __DIR__ . '/../../../shared/src/ventes_semaines.php';
require __DIR__ . '/../../../panel/src/tresorerie.php';            // Dashboard magasin › Trésorerie : le plan semaine par semaine (14/11/2026)
require __DIR__ . '/../../../panel/src/frais.php';                 // Dashboard magasin › Frais : les frais du mois, TVA comprise ou non, et le taux (16/11/2026)
require __DIR__ . '/../../../consultant/src/inventaires_taux.php';   // la matière expliquée, un seul indicateur (19/11/2026)
require __DIR__ . '/../../../consultant/src/inventaires.php';
require __DIR__ . '/../../../consultant/src/verification.php';
require __DIR__ . '/../../../consultant/src/verification_correction.php';   // Recettes à corriger : corriger d'ici (13/11/2026)
require __DIR__ . '/../../../consultant/src/verification_matieres_prix.php';   // Recettes à corriger › Matières premières (14/11/2026)
require __DIR__ . '/../../../consultant/src/verification_matiere_edition.php';   // … › la fiche d'une matière, modifiable (14/11/2026)
require __DIR__ . '/../../../consultant/src/verification_references.php';   // … › références et pertes, par lot (26/11/2026)
require __DIR__ . '/../../../consultant/src/cout_incomplet.php';   // … › Coût incomplet · TF Buddy : le pourquoi, pour le réseau (18/12/2026)
require __DIR__ . '/../../../consultant/src/produit_parametrage.php';         // Produits › Paramétrage : la fiche d'un produit, modifiable (14/11/2026)
require __DIR__ . '/../../../consultant/src/categories_sections.php';        // Produits › Catégories et sections : la zone de chaque catégorie, écrite dans TF Buddy (29/11/2026)
require __DIR__ . '/../../../consultant/src/completude_erp.php';            // Complétude ERP : les jauges, pondérées par les ventes, tout par l'API (29/11/2026)
require __DIR__ . '/../../../shared/src/frais_structure.php';              // La structure de marque des frais fixes : cockpit, dashboard, P&L hors TVA (05/12/2026)
require __DIR__ . '/../../../consultant/src/acces_usage.php';              // Franchisés › Accès & usage : connexions, minutes, données à compléter (18/12/2026)
require __DIR__ . '/../../../consultant/src/frais_fixes.php';              // Vérification › Frais fixes : structure, correction, hors structure (05/12/2026)
require __DIR__ . '/../../../consultant/src/masters.php';                  // Franchisés Master : zones, cheptels, redevances, actions fantômes, /masterzone/ (03/12/2026)
require __DIR__ . '/../../../consultant/src/helpdesk.php';                  // Le helpdesk des franchisés : demandes, missions de visite (15/11/2026)
require __DIR__ . '/../../../consultant/src/rapport_relecture.php';         // La relecture du rapport : commentaires, revue du contrôle qualité, « Corriger via IA » (18/12/2026)
require __DIR__ . '/../../../invest/src/invest.php';                        // Les investisseurs : page d'appel, espace investisseur, espace candidat, gestion (02/01/2027)
require __DIR__ . '/../../../consultant/src/visio_reunion.php';             // La visio : lien par participant, sujets du helpdesk, compte rendu, preuve de fin (18/12/2026)
require __DIR__ . '/../../../consultant/src/helpdesk_courriels.php';        // La boîte helpdesk@ lue en IMAP : preuves de fin des actions (18/12/2026)
require __DIR__ . '/../../../consultant/src/reclamations.php';              // Réclamations fournisseur : photos, part du livré, tableau annuel (21/11/2026)
require __DIR__ . '/../../../consultant/src/fil_franchise.php';             // Le fil du franchisé : notes, photos, captures, étiquettes, fils (19/11/2026)
require __DIR__ . '/../../../consultant/src/verification_flux.php';
require __DIR__ . '/../../../consultant/src/verification_base.php';
require __DIR__ . '/../../../consultant/src/verification_matieres.php';
require __DIR__ . '/../../../consultant/src/verification_ca.php';
require __DIR__ . '/../../../consultant/src/verification_mouvements.php';
require __DIR__ . '/../../../panel/src/notes_jour.php';
require __DIR__ . '/../../../marketing/src/objectifs_produits.php';
require __DIR__ . '/../../../marketing/src/jours_creux.php';
require __DIR__ . '/../../../consultant/src/scoring.php';
require __DIR__ . '/../../../consultant/src/ventes_pro.php';
require __DIR__ . '/../../../shared/src/pnl_ht.php';                // Le P&L hors TVA et l'onglet Frais du dashboard (16/11/2026)
require __DIR__ . '/../../../panel/src/temps_morts.php';
require __DIR__ . '/../../../consultant/src/plano_std.php';
require __DIR__ . '/../../../consultant/src/rayons_photos.php';
require __DIR__ . '/../../../consultant/src/ia_assistant.php';          // L'assistant de notation : propositions gardées, leçons (15/11/2026)
require __DIR__ . '/../../../consultant/src/ia_guides.php';            // Les photos guides des tâches, avec leurs textes (09/12/2026)
require __DIR__ . '/../../../consultant/src/ia_controles_auto.php';      // Le contrôle IA automatique : toutes les 30 min, SMS à Sam (28/11/2026)
require __DIR__ . '/../../../consultant/src/assortiment.php';
require __DIR__ . '/../../../consultant/src/structure_gamme.php';
require __DIR__ . '/../../../consultant/src/plano_proposition.php';
require __DIR__ . '/../../../consultant/src/rapports.php';
require __DIR__ . '/../../../panel/src/planning_sync.php';
require __DIR__ . '/../../../shared/src/panel_ventes.php';
require __DIR__ . '/../../../consultant/src/analyse_produits.php';
require __DIR__ . '/../../../consultant/src/ventes_groupes.php';   // Résultat › Mois : le CA par catégorie principale, mois par mois (27/11/2026)
require __DIR__ . '/../../../panel/src/recette_produit.php';
require __DIR__ . '/../../../panel/src/matiere_fiche.php';
require __DIR__ . '/../../../consultant/src/pnl_mois.php';
require __DIR__ . '/../../../consultant/src/dossiers_fichiers.php';
require __DIR__ . '/../../../panel/src/produits_coef.php';
require __DIR__ . '/../../../panel/src/prix_produit.php';              // Dashboard magasin › fiche produit › « Adapter mon prix de vente » (21/11/2026)
require __DIR__ . '/../../../consultant/src/dossier.php';
require __DIR__ . '/../../../consultant/src/ca_mail.php';
require __DIR__ . '/../../../marketing/src/mkt_brief.php';
require __DIR__ . '/../../../marketing/src/mkt_annexes.php';
require __DIR__ . '/../../../marketing/src/mkt_agences.php';
require __DIR__ . '/../../../marketing/src/marketing_hub.php';
require __DIR__ . '/../../../marketing/src/marketing_sources.php';
require __DIR__ . '/../../../consultant/src/prod_utilisation.php';
require __DIR__ . '/../../../consultant/src/prod_manque.php';
require __DIR__ . '/../../../consultant/src/ventes.php';
require __DIR__ . '/../../../consultant/src/commandes.php';
require __DIR__ . '/../../../marketing/src/canaux_offres.php';
require __DIR__ . '/../../../consultant/src/invendus.php';
require __DIR__ . '/../../../consultant/src/caisse.php';
require __DIR__ . '/../../../panel/src/dashboard_semaine.php';
require __DIR__ . '/../../../panel/src/production_plan.php';
require __DIR__ . '/../../../panel/src/production_flux.php';
require __DIR__ . '/../../../consultant/src/croisements.php';
require __DIR__ . '/../../../consultant/src/kpis.php';
require __DIR__ . '/../../../consultant/src/cadence.php';
require __DIR__ . '/../../../shared/src/connecteurs.php';
require __DIR__ . '/../../../marketing/src/mesure.php';
require __DIR__ . '/../../../marketing/src/campagnes.php';        // GET /marketing et le budget des campagnes : lus au module Marketing (21/11/2026)
require __DIR__ . '/../../../marketing/src/fonds.php';            // GET /fonds : le grand livre, lu au module Marketing (21/11/2026)
// Sortis de mesure.php le 21/11/2026, chacun dans son domaine :
require __DIR__ . '/../../../shared/src/magasins.php';              // magasinNom (réclamations, primes, invendus)
require __DIR__ . '/../../../panel/src/reclamations_magasin.php';   // Réclamations matière : lecture, références, codes-barres, photos, dépôt
require __DIR__ . '/../../../consultant/src/taches_classement.php'; // Le classement des tâches du réseau
require __DIR__ . '/../../../consultant/src/profil_jour.php';       // Le profil de semaine des magasins (con_shop_profil_jour)
require __DIR__ . '/../../../consultant/src/sonde_consultant.php';  // Diagnostic des routes « consultant » du panel
require __DIR__ . '/../../../consultant/src/taches_suivi.php';
require __DIR__ . '/../../../consultant/src/cq_mail.php';
require __DIR__ . '/../../../panel/src/pointages_mail.php';
require __DIR__ . '/../../../consultant/src/documents.php';
// Le coffre-fort du franchisé (22/11/2026) : ses documents et ses rapports, une page à onglets du dashboard.
require __DIR__ . '/../../../consultant/src/coffre.php';
// Ses grandes dates (triennats du bail, échéances) et l'assistant qui les lit à l'import d'un document (22/11/2026).
require __DIR__ . '/../../../consultant/src/coffre_dates.php';
require __DIR__ . '/../../../consultant/src/ca_net_mois.php';
require __DIR__ . '/../../../consultant/src/controles_qualite.php';
require __DIR__ . '/../../../consultant/src/autocontrole.php';             // L'autocontrôle qualité des produits, à la tablette du magasin (24/11/2026)
require __DIR__ . '/../../../consultant/src/kpi_table.php';
require __DIR__ . '/../../../panel/src/tablette.php';
require __DIR__ . '/../../../panel/src/tablette_objectifs.php';
require __DIR__ . '/../../../panel/src/tablette_remarques.php';
require __DIR__ . '/../../../panel/src/motivation.php';
require __DIR__ . '/../../../panel/src/primes.php';
require __DIR__ . '/../../../panel/src/primes_app.php';
require __DIR__ . '/../../../panel/src/primes_b2b.php';
require __DIR__ . '/../../../panel/src/api_module.php';
require __DIR__ . '/../../../panel/src/profil_employe.php';
require __DIR__ . '/../../../panel/src/primes_fiches.php';
require __DIR__ . '/../../../panel/src/planning_moi.php';
require __DIR__ . '/../../../panel/src/grands_prix.php';
require __DIR__ . '/../../../marketing/src/promos_magasin.php';
require __DIR__ . '/../../../marketing/src/promos_bons.php';
require __DIR__ . '/../../../marketing/src/promos_doc.php';
require __DIR__ . '/../../../marketing/src/promos_reseau.php';
require __DIR__ . '/../../../shared/src/sms.php';
require __DIR__ . '/../../../consultant/src/recurrence_pwa.php';
require __DIR__ . '/../../../consultant/src/leviers.php';
require __DIR__ . '/../../../formation/src/formation.php';
require __DIR__ . '/../../../formation/src/sop.php';
require __DIR__ . '/../../../formation/src/referentiel.php';
require __DIR__ . '/../../../formation/src/tablettes.php';
require __DIR__ . '/../../../formation/src/referentiel_guides.php';
require __DIR__ . '/../../../formation/src/fiches_techniques.php';
require __DIR__ . '/../../../formation/src/formation_postes.php';
// La formation continue (22/11/2026) : un type de formation, ses dossiers par boutique, la validation du consultant.
require __DIR__ . '/../../../formation/src/formation_continue.php';
require __DIR__ . '/../../../formation/src/examens.php';   // les examens théoriques des candidats franchisés (26/11/2026)
require __DIR__ . '/../../../formation/src/suivi_franchise/routes.php';   // le suivi franchisé : routes du cockpit, publiques et d'intégration (12/12/2026) ; le code porté se charge à la première route
require __DIR__ . '/../../../formation/src/mediatheque.php';   // la médiathèque : les vidéos filmées (26/11/2026)
require __DIR__ . '/../../../formation/src/equipe_ia.php';   // le manuel « L'équipe IA » : les agents, lus chez Troop (05/12/2026)
// La recherche de la formation (22/11/2026) : l'index de tout le catalogue pour la méga-barre de « Formations et suivi ».
require __DIR__ . '/../../../formation/src/formation_recherche.php';
require __DIR__ . '/../../../consultant/src/benchmark.php';
require __DIR__ . '/../../../consultant/src/benchmark_import.php';   // Benchmark : import PDF ou internet (IA), classement par code postal (14/11/2026)
require __DIR__ . '/../../../marketing/src/visibilite_google.php';   // Visibilité Google : fiches et rang local (09/11/2026)
require __DIR__ . '/../../../marketing/src/ticket_client.php';       // La fiche produits du ticket de caisse : la page du QR (21/11/2026)
require __DIR__ . '/../../../marketing/src/social_hors_module.php';  // Les posts retirés des Pages des boutiques (hors module Social) : fil et e-mail de Trooper (10/12/2026)
require __DIR__ . '/../../../consultant/src/task_cadre.php';
require __DIR__ . '/../../../shared/src/checklists_codes.php';   // la nomenclature des checklists (08/11/2026)
require __DIR__ . '/../../../panel/src/revue_soir.php';         // la revue du soir : réglage et sondes (08/11/2026)
require __DIR__ . '/../../../panel/src/catalogues_magasin.php'; // Mon catalogue du dashboard magasin, relayé au Marketing (14/11/2026)
require __DIR__ . '/../../../panel/src/offres_client.php';     // Vendre › Offres : les offres de prix aux clients, par l'API de TF Buddy (15/11/2026)
require __DIR__ . '/../../../panel/src/offres_plafond.php';    // Vendre › Offres : le plafond de remise du réseau et l'accord du siège (12/12/2026, table panel_offre_accord)
require __DIR__ . '/../../../panel/src/dashboard_marketing.php'; // Marketing › Mon marketing : le hub du marketing d'un magasin (15/11/2026)
require __DIR__ . '/../../../panel/src/dashboard_version.php';  // La version du dashboard : l'empreinte de son code, pour proposer de recharger (05/12/2026)
require __DIR__ . '/../../../panel/src/qr_magasin.php';        // Marketing › QR codes : le webshop, Maps et l'avis Google du magasin (03/12/2026)
require __DIR__ . '/../../../panel/src/offres_newsletter.php';  // Vendre › Offres › Newsletter : le module newsletter, au rôle du magasin (15/11/2026)
require __DIR__ . '/../../../panel/src/boite_mail.php';         // Boîte mail du magasin : IMAP/SMTP de sa boîte OVH, modèles, messages automatiques (15/11/2026)
require __DIR__ . '/../../../panel/src/dashboard_analyse.php';  // Vendre › Analyse : le magasin face au réseau sans nom, mois par mois, jour par jour (15/11/2026)
require __DIR__ . '/../../../panel/src/briefing.php';           // Les chiffres › Briefing du lundi : la semaine close sur une feuille A4, et les défis de la semaine (12/12/2026)
require __DIR__ . '/../../../panel/src/equipe.php';             // Mon équipe : la carte des responsabilités, le planning et son budget d'heures (23/11/2026)
require __DIR__ . '/../../../panel/src/equipe_chiffre.php';     // Mon équipe : le chiffre N-1 de l'assistant de la semaine (29/11/2026)
require __DIR__ . '/../../../panel/src/equipe_fiche.php';       // Mon équipe › la fiche d'une personne : identité, contrat, taux, évaluations, ventes (24/11/2026)
require __DIR__ . '/../../../panel/src/equipe_absences.php';    // Mon équipe › absences, congés et remplacements : le coût reste, le remplaçant s'ajoute (27/11/2026)
require __DIR__ . '/../../../panel/src/commandes_tournees.php';        // Commandes : webshop, comptoir, bureau, liées aux tournées et aux bureaux à livrer (24/11/2026)
require __DIR__ . '/../../../panel/src/tfb_magasin.php';               // Le compte TF Buddy du magasin : téléphone, PIN, SMS ; le jeton reste dans le navigateur (25/11/2026)
require __DIR__ . '/../../../panel/src/clients_panel.php';
require __DIR__ . '/../../../panel/src/livraison.php';                 // Livraison : tournées, sites, bureaux et clients des bureaux de TF Buddy, dans le rail (03/12/2026)
require_once __DIR__ . '/../../../panel/src/achats.php';               // (déjà chargé par l'assistant du magasin, pour son stock théorique) Achats : matières, commandes fournisseurs, stock et inventaires, hors produit, lus et écrits dans TF Buddy (03/12/2026)
require_once __DIR__ . '/../../../panel/src/appels_offres.php';       // Achats › les prix des matières libres et les appels d'offres aux fournisseurs, par e-mail depuis la boîte du magasin (04/12/2026)
require_once __DIR__ . '/../../../panel/src/stock_theorique.php';      // Achats › le stock théorique : stock − ventes × recette, ce qui manquera, les commandes à réceptionner (04/12/2026)
require __DIR__ . '/../../../panel/src/caisse.php';                    // Caisse : tickets, corrections, contrôle, lus et écrits dans TF Buddy (03/12/2026)
require __DIR__ . '/../../../panel/src/factures.php';                  // Factures : à facturer, différés, émises, Peppol, lus et écrits dans TF Buddy (03/12/2026)
require __DIR__ . '/../../../panel/src/produits_tfb.php';              // Produits : tarifs, en caisse, périodes, stock, pertes, lus et écrits dans TF Buddy (03/12/2026)
require __DIR__ . '/../../../panel/src/production_tfb.php';            // Production : modèle de la semaine, rapprochement du jour, retours, lus et écrits dans TF Buddy (03/12/2026)
require __DIR__ . '/../../../panel/src/preparation_tfb.php';           // Commandes › Préparation et Nouvelle commande, lues et écrites dans TF Buddy (03/12/2026)
require __DIR__ . '/../../../panel/src/rapports_tfb.php';              // Les chiffres › Rapports : rapports de ventes et objectifs, lus dans TF Buddy (03/12/2026)
require __DIR__ . '/../../../panel/src/personnel_tfb.php';             // Mon équipe › Nouvelle personne, désactiver, réactiver ; Tâches en retard, dans TF Buddy (03/12/2026)
require __DIR__ . '/../../../panel/src/concurrents_tfb.php';           // Vendre › Concurrence › Gérer les concurrents : corriger, désactiver, supprimer, dans TF Buddy (04/12/2026)
require __DIR__ . '/../../../panel/src/concurrence_tfb.php';           // Vendre › Concurrence : le comparatif par produit, les photos, l'A4 (29/12/2026)
require __DIR__ . '/../../../panel/src/boutique_tfb.php';              // Marketing › Boutique en ligne : réglages, Stripe, demandes de livraison, dans TF Buddy (03/12/2026)
require __DIR__ . '/../../../panel/src/boutique_produits.php';         // Boutique en ligne › Produits : le tableau du webshop, « En vente ici », un magasin ne coupe que lui (05/12/2026)
require __DIR__ . '/../../../panel/src/campagnes_tfb.php';             // Mon marketing · Campagnes locales, Mon catalogue · Supports marketing, dans TF Buddy (03/12/2026)
require __DIR__ . '/../../../panel/src/assistance_tfb.php';            // Se former et aide › Assistance : demandes, consultants, réunions, dans TF Buddy (03/12/2026)
require __DIR__ . '/../../../panel/src/assistant_bureau.php';          // L'Assistant IA : une question sans réponse part au bureau (05/12/2026)
require __DIR__ . '/../../../panel/src/assistant_voix.php';            // L'Assistant IA : la voix de l'agent et l'écoute, relayées à Troop (09/12/2026)
require __DIR__ . '/../../../panel/src/assistant_affiche.php';         // L'Assistant IA : le community manager compose des affiches A4, A3, A1, par Troop (10/12/2026)
require __DIR__ . '/../../../panel/src/assistant_film.php';            // L'Assistant IA : le community manager fait un film au trait, par Troop et la régie (01/01/2027)
require_once __DIR__ . '/../../../panel/src/assistant_annonce.php';         // L'Assistant IA : le message du magasin, écrit par Trooper dans le cadre, relu par la charte du réseau (16/12/2026)
require __DIR__ . '/../../../panel/src/redevances_tfb.php';            // Trésorerie › Redevances : les factures de redevances du franchiseur, dans TF Buddy (03/12/2026)
require __DIR__ . '/../../../panel/src/reglages_tfb.php';              // La roue › Réglages TF Buddy : appareils, étiquettes, vente, modèles, profil, abonnement (03/12/2026)
require __DIR__ . '/../../../panel/src/barre_tfb.php';                 // La barre du haut : Rechercher et Notifications, dans TF Buddy (03/12/2026, module 14 du transfert)
require __DIR__ . '/../../../panel/src/clients_nettoyage.php';        // Vendre › Clients › « Nettoyer la base » : la mise en forme des noms dans TF Buddy, annulable (28/11/2026)
require __DIR__ . '/../../../panel/src/sms_formulaires.php';            // Les SMS des formulaires bureaux au franchisé et au siège (28/11/2026)
require __DIR__ . '/../../../panel/src/bureaux_dev.php';                // Bureaux en développement : le questionnaire public du magasin, les demandes à valider (26/11/2026)             // Vendre › Clients : le module Klienci de TF Buddy, par les comptes du cockpit (25/11/2026)
require __DIR__ . '/../../../panel/src/bureaux_demandes.php';        // Livraison › Bureaux : « Vos demandes de bureaux », leads Meta et questionnaire du magasin (12/12/2026)
require __DIR__ . '/../../../commercial/src/commercial.php';        // Le portail Commercial : bureaux, offres, échantillons, B2B (19/11/2026, tables sm_)
require __DIR__ . '/../../../commercial/src/commercial_gains.php';  // … et les gains du commercial (commissions par secteur, plancher)
require __DIR__ . '/../../../commercial/src/commercial_semaine.php'; // … la semaine du commercial et l'app de terrain (rendez-vous, comptes rendus, suites)
require __DIR__ . '/../../../commercial/src/commercial_meta.php';    // … et le formulaire Meta « Lunch au bureau » (création sur la Page)
require __DIR__ . '/../../../commercial/src/commercial_photos.php';  // … et la photo des échantillons reçus par le commercial
require __DIR__ . '/../../../commercial/src/commercial_commande.php'; // … et la commande d'échantillon dans le système de commande du magasin
// La Prospection (liste de démarchage, types d'offre) et son relevé OpenStreetMap : dans le portail Commercial depuis le
// 19/11/2026, page /commercial/prospection/ ; les routes /prospection/… et /scouting/demarchage ne changent pas.
require __DIR__ . '/../../../commercial/src/scouting_osm.php';
require __DIR__ . '/../../../commercial/src/prospection.php';
$tCharge = microtime(true);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$method = $_SERVER['REQUEST_METHOD'];
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';
$path = preg_replace('#^.*?/api/cockpit#', '', $uri) ?: '/';
// Les deux applications du Suivi franchisé (12/12/2026, formation/public/suivi-franchise/app/ et formation/) appellent
// ../api/app/… et ../api/formation-app/… : ces adresses sont les routes publiques du suivi (sfRoutePublique), et rien d'autre.
// Comparées sur le chemin décodé, barres obliques fusionnées (celui qu'Apache rapproche de son AliasMatch) : « %61pp » ou
// « //app » mènent ici aussi, jamais à une autre route du cockpit.
$sfApp = (bool) preg_match('#^/suivi-franchise/api/(app|formation-app)(/.*)?$#', (string) preg_replace('#/+#', '/', rawurldecode($uri)), $mSfApp);
if ($sfApp) { $path = '/formation/suivi-franchise/' . $mSfApp[1] . ($mSfApp[2] ?? ''); }
$path = rtrim($path, '/') ?: '/';
// Les API du portail Marketing sont rangées sous /marketing ; les anciennes adresses
// (mails déjà envoyés, cron, écrans en cache) y sont ramenées ici (src/marketing_tables.php).
$path = marCheminCanonique($path);

$tInstall = $tCharge;
try {
    ensureInstalled();
    $tInstall = microtime(true);
    // L'aperçu du courrier fournisseur sort en HTML : il s'affiche dans un
    // cadre, il ne se lit pas en JSON.
    if ($method === 'GET' && preg_match('#^/benchmarks/(cougnou|galette)/rapport\.html$#', $path, $m)) {
        if (($r = accesRefus($method, $path)) !== null) { http_response_code($r[0]); exit; }
        header('Content-Type: text/html; charset=utf-8');
        echo benchmarkHtml([benchmarkRapport($m[1], ($_GET['web'] ?? '1') !== '0')]);
        exit;
    }
    if ($method === 'GET' && $path === '/centrale/commandes/mail/apercu') {
        if (($r = accesRefus($method, $path)) !== null) { http_response_code($r[0]); exit; }
        header('Content-Type: text/html; charset=utf-8');
        echo ep_ca_mail_apercu();
        exit;
    }                      // tables + seed + secret au premier appel
    // Une pièce du fil du franchisé (19/11/2026) : la photo ou la capture, rangée dans le dossier privé, sort telle quelle.
    if ($method === 'GET' && preg_match('#^/fil/pieces/(\d+)$#', $path, $m)) {
        if (($r = accesRefus($method, $path)) !== null) { http_response_code($r[0]); exit; }
        filPieceSortie((int) $m[1]);   // sort le fichier, puis exit
    }
    // Un document d'un franchisé (22/10/2026) sort tel quel (PDF, image, Word…), pas en JSON.
    if ($method === 'GET' && $path === '/franchises/documents/fichier') {
        if (($r = accesRefus($method, $path)) !== null) { http_response_code($r[0]); exit; }
        ep_franchises_document_fichier();   // sort le fichier, puis exit
    }
    // Un document du coffre-fort du franchisé (22/11/2026) : de CE magasin et dans son coffre ; l'ouverture est notée.
    if ($method === 'GET' && $path === '/coffre/magasin/fichier') {
        if (($r = accesRefus($method, $path)) !== null) { http_response_code($r[0]); exit; }
        ep_coffre_fichier();   // sort le fichier, puis exit
    }
    // Les documents d'un bureau (25/11/2026) : l'affiche, les cartes, la brochure que TF Buddy rend (panel/src/clients_panel.php).
    if ($method === 'POST' && $path === '/dashboard/clients/bureaux/pdf') {
        if (($r = accesRefus($method, $path)) !== null) { http_response_code($r[0]); echo json_encode($r[1], JSON_UNESCAPED_UNICODE); exit; }
        ep_clients_bureaux_pdf();   // sort le PDF, puis exit
    }
    // Les documents des modules repris de TF Buddy (03/12/2026), chacun sorti par son module, puis exit ; une table
    // (audit des doublons, partie B, 03/12/2026), le même refus d'accès pour tous :
    //   achats       commande, demande d'achat, inventaire, tarif, tels que TF Buddy les rend (panel/src/achats.php)
    //   caisse       le reçu d'un ticket (sa facture s'il est facturé), une correction, le rapport du Contrôle (caisse.php)
    //   factures     une facture, une note de crédit, le récapitulatif d'un mois (factures.php)
    //   produits     tarifs, période, pertes (PDF), mouvements de stock (CSV) (produits_tfb.php)
    //   production   la liste de production : le modèle de la semaine en PDF (production_tfb.php)
    //   preparation  les fiches de préparation et de production, ou le PDF d'une tournée de TF Buddy (preparation_tfb.php)
    //   rapports     les rapports de ventes de TF Buddy, tels quels, et les objectifs du mois composés (rapports_tfb.php)
    //   concurrents  nos prix face aux concurrents, et la photo d'un produit (concurrence_tfb.php, 29/12/2026)
    $docTfb = $method !== 'GET' ? null : match (true) {
        $path === '/dashboard/achats/document'      => ep_achats_document(...),
        $path === '/dashboard/caisse/document'      => ep_caisse_document(...),
        $path === '/dashboard/factures/document'    => ep_factures_document(...),
        $path === '/dashboard/produits/document'    => ep_produits_document(...),
        $path === '/dashboard/production/document'  => ep_production_document(...),
        $path === '/dashboard/preparation/document' => ep_preparation_document(...),
        $path === '/dashboard/rapports/document'    => ep_rapports_document(...),
        $path === '/dashboard/concurrents/document' => ep_concurrents_document(...),
        $path === '/dashboard/concurrents/photo'    => ep_concurrents_photo(...),
        default => null,
    };
    if ($docTfb !== null) {
        if (($r = accesRefus($method, $path)) !== null) { http_response_code($r[0]); echo json_encode($r[1], JSON_UNESCAPED_UNICODE); exit; }
        $docTfb();   // sort le document, puis exit
    }
    // Une affiche du community manager (10/12/2026, panel/src/assistant_affiche.php) : le PDF A4, A3, A1, l'aperçu ou le post 4:5 (f=post), relayé de Troop.
    if ($method === 'GET' && $path === '/assistant/magasin/affiche/fichier') {
        if (($r = accesRefus($method, $path)) !== null) { http_response_code($r[0]); echo json_encode($r[1], JSON_UNESCAPED_UNICODE); exit; }
        ep_assistant_affiche_fichier();   // sort le fichier, puis exit
    }
    // Un film au trait du community manager (01/01/2027, panel/src/assistant_film.php) : le MP4, sa version légère pour Facebook ou son image, relayé de Troop.
    if ($method === 'GET' && $path === '/assistant/magasin/film/fichier') {
        if (($r = accesRefus($method, $path)) !== null) { http_response_code($r[0]); echo json_encode($r[1], JSON_UNESCAPED_UNICODE); exit; }
        ep_assistant_film_fichier();   // sort le fichier, puis exit
    }
    // Le PDF d'une offre client (15/11/2026) : celui que TF Buddy rend, tel quel (src/offres_client.php).
    if ($method === 'GET' && $path === '/exploitation/offres-client/pdf') {
        if (($r = accesRefus($method, $path)) !== null) { http_response_code($r[0]); echo json_encode($r[1], JSON_UNESCAPED_UNICODE); exit; }
        ep_offres_client_pdf();   // sort le PDF, puis exit
    }
    // Le suivi des newsletters (pixel d'ouverture, clic, désinscription) est
    // ouvert au monde : c'est le client, depuis sa boîte mail, qui l'appelle.
    if ($method === 'GET' && preg_match('#^/marketing/newsletter/(o|c|u)/([a-f0-9]{32})$#', $path, $m)) {
        nlSuivi($m[1], $m[2]);   // sort en gif, redirection ou HTML, puis exit
    }

    // Le questionnaire « bureau » d'un magasin (26/11/2026) : PUBLIC, la personne n'a pas de session — le jeton du
    // questionnaire dans l'adresse est la clé (panel/src/bureaux_dev.php : limite par IP, champ piège) ; le lien court
    // /m/{shop} (« 2 », Corbais) ouvre le même, avec en plus un plafond de réponses par jour et par magasin.
    if (($method === 'GET' || $method === 'POST') && preg_match('#^/bureau-questionnaire/m/(\d{1,6})(/tva)?$#', $path, $m)) {
        echo json_encode(bdvPublicMagasin($method, $m[1], isset($m[2]) ? 'tva' : ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if (($method === 'GET' || $method === 'POST') && preg_match('#^/bureau-questionnaire/([a-f0-9]{32})(/tva)?$#', $path, $m)) {
        echo json_encode(bdvPublic($method, $m[1], isset($m[2]) ? 'tva' : ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    // Une demande « Ma zone n'est pas dans la liste » (27/11/2026) : PUBLIC, les deux pages Livraison au bureau (la landing
    // atelierby.be, la landing du webshop) y laissent leur copie ; depuis la landing, le cockpit la transmet à TF Buddy
    // (panel/src/bureaux_dev.php : limite par IP et par magasin, champ piège). Le webshop l'envoie en text/plain (sendBeacon).
    if ($method === 'POST' && $path === '/bureau-hors-zone') {
        echo json_encode(bdvPublicHorsZone(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    // Le flux ICS d'un consultant : Google Agenda le relit sans session — le jeton de l'adresse est sa clé.
    if ($method === 'GET' && preg_match('#^/consultants/([\w-]+)/visites\.ics$#', $path, $m)) {
        vcIcsSortie($m[1]);      // sort en text/calendar, puis exit
    }
    // Le webhook Meta est PUBLIC par construction : Meta n'a pas de session.
    // Sa sécurité est sa signature (POST) et son verify token (GET) — rien
    // d'autre n'est lu avant qu'elle soit vérifiée.
    if ($path === '/marketing/brand-guard/webhook/meta') {
        if ($method === 'GET') { ep_bg_webhook_verif(); exit; }
        if ($method === 'POST') {
            echo json_encode(wr_bg_webhook((string) file_get_contents('php://input'), $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? null), JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    // MétaDonnée : le webhook `leadgen`, recopié du CRM — public lui aussi, gardé
    // par le jeton de vérification (GET) et la signature de l'application (POST).
    if ($path === '/metadonnee/meta/leads') {
        if ($method === 'GET') { mdWebhookVerif(); exit; }
        if ($method === 'POST') { mdWebhookRecu((string) file_get_contents('php://input'), (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '')); exit; }
    }

    // « Mes primes » dans l'app worker : la personne se présente avec SON jeton d'employé, que le
    // panel confirme — la fiche rendue est la sienne, personne d'autre (src/primes.php).
    // Le profil de l'employé (30/10/2026) : même voie que « Mes primes », l'identité signée par l'app ou le jeton
    // d'employé que le panel confirme ; la personne ne lit et n'écrit que le sien (src/profil_employe.php).
    if (str_starts_with($path, '/ventes/moi/profil') && primesVoieApp()) {
        $out = match (true) {
            $method === 'GET' && $path === '/ventes/moi/profil'         => ep_profil_moi(),
            $method === 'POST' && $path === '/ventes/moi/profil'        => wr_profil_moi(),
            $method === 'POST' && $path === '/ventes/moi/profil/carte'  => wr_profil_carte(),
            default => (static function (): array { http_response_code(404); return ['error' => 'route inconnue']; })(),
        };
        tempsServeur($tCharge, $tInstall);
        echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    // Le planning de l'app (31/10/2026) : ses services, lus à la route du planning du panel (src/planning_moi.php).
    if ($method === 'GET' && $path === '/ventes/moi/planning' && primesVoieApp()) {
        $out = ep_planning_moi();
        tempsServeur($tCharge, $tInstall);
        echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($method === 'GET' && $path === '/ventes/moi' && primesVoieApp()) {
        $out = ep_ventes_moi_jeton();
        tempsServeur($tCharge, $tInstall);
        echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // La fiche produits du ticket de caisse (ticket/) : le client n'a pas de session ; la clé signée du QR ouvre ce
    // ticket et lui seul (marketing/src/ticket_client.php).
    if (($pub = tclRoutePublique($method, $path)) !== null) {
        tempsServeur($tCharge, $tInstall);
        echo json_encode($pub, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // La page du franchisé (suivi/) n'a pas de session du cockpit : le jeton du magasin est sa clé (src/suivi.php).
    // Quand la connexion des magasins est exigée (18/12/2026), le lien ne suffit plus : la session du magasin du lien (ou
    // celle du siège) aussi (accesRefusLien) ; le jeton du lien est vérifié ensuite, comme avant.
    if ((str_starts_with($path, '/suivi/franchise/') || $path === '/suivi/franchise') && accesMagasinsExige()) {
        $lienShop = $_GET['shop'] ?? (body()['shop'] ?? '');
        $lienShop = is_scalar($lienShop) ? trim((string) $lienShop) : '';
        if (($r = accesRefusLien($lienShop)) !== null) { http_response_code($r[0]); echo json_encode($r[1], JSON_UNESCAPED_UNICODE); exit; }
    }
    if (str_starts_with($path, '/suivi/franchise') && ($pub = suRoutePublique($method, $path)) !== null) {
        tempsServeur($tCharge, $tInstall);
        echo json_encode($pub, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // La page d'un participant d'une visio (reunion/, 18/12/2026) : pas de session, son lien personnel est sa clé (consultant/src/visio_reunion.php).
    if (str_starts_with($path, '/visio/reunion') && ($pub = vioRoutePublique($method, $path)) !== null) {
        tempsServeur($tCharge, $tInstall);
        echo json_encode($pub, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Les investisseurs (/invest/, 02/01/2027) : la page d'appel, et les espaces ouverts par leur propre session (invest/src/invest.php).
    if (($pub = investRoutePublique($method, $path)) !== null) {
        tempsServeur($tCharge, $tInstall);
        echo json_encode($pub, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    // La page du Master (/masterzone/, 03/12/2026) : pas de session du cockpit, son lien personnel est sa clé (consultant/src/masters.php).
    if (($pub = mstRoutePublique($method, $path)) !== null) {
        tempsServeur($tCharge, $tInstall);
        echo json_encode($pub, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    // L'audit des fournisseurs (audit/) : le franchisé répond par son lien personnel, sans session (src/audits.php).
    // Le même lien et la même session du magasin quand la connexion est exigée (18/12/2026) : le magasin est celui du
    // destinataire du lien ; un lien illisible est refusé ensuite par la route, comme avant.
    if ((str_starts_with($path, '/audits/public/') || $path === '/audits/public') && accesMagasinsExige()) {
        ensureAudits();
        $lien = auParLien($_GET);
        if ($lien !== null && ($r = accesRefusLien((string) $lien['dest']['shop_id'])) !== null) { http_response_code($r[0]); echo json_encode($r[1], JSON_UNESCAPED_UNICODE); exit; }
    }
    if (str_starts_with($path, '/audits/public') && ($pub = auRoutePublique($method, $path)) !== null) {
        tempsServeur($tCharge, $tInstall);
        echo json_encode($pub, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Le suivi franchisé (12/12/2026) : les deux applications (franchisé par PIN, formateur par jeton), sans session ; rien de
    // branché tant que sf.actif ≠ 1 : 503 (formation/src/suivi_franchise/routes.php). Par l'adresse des applications
    // (/suivi-franchise/api/app|formation-app/…) comme par celle que vise le relais du CRM
    // (/api/cockpit/formation/suivi-franchise/app|formation-app/…, comparée décodée), une route qui n'y répond pas est un
    // 404 : jamais le contrôle de session du cockpit (son 401 ferait effacer au téléphone le jeton du franchisé).
    $sfAppChemin = $sfApp || preg_match('#^/formation/suivi-franchise/(app|formation-app)(/|$)#', (string) preg_replace('#/+#', '/', rawurldecode($path)));
    $pub = str_starts_with($path, '/formation/suivi-franchise/') ? sfRoutePublique($method, $path) : null;
    if ($pub !== null || $sfAppChemin) {
        if ($pub === null) { http_response_code(404); $pub = ['error' => 'Route inconnue']; }
        tempsServeur($tCharge, $tInstall);
        echo json_encode($pub, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // La tablette du poste (Formation › Standards, SOP) : ouverte sans session cockpit — chaque écriture porte
    // le PIN d'un employé, vérifié au panel, ou un jeton signé (src/sop.php). Depuis le lot 5 (06/11/2026), le PIN
    // du MAGASIN ouvre d'abord l'appareil (src/tablettes.php : état, ouvrir, fermer) ; les autres routes l'exigent.
    if (str_starts_with($path, '/formation/sop/tablette/')) {
        $out = tabRoutePublique($method, $path) ?? sopRoute($method, $path, true);
        if ($out !== null) {
            tempsServeur($tCharge, $tInstall);
            echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
    }

    // La bibliothèque des lectures pour Trooper (04/12/2026) : au jeton de Trooper SEULEMENT, jamais à une session.
    if ($method === 'GET' && $path === '/trooper/routes') {
        if (trooperJetonOk()) { $out = trooperBibliotheque(); }   // un objet JSON, même vide
        else { [$code, $out] = trooperFerme(); http_response_code($code); }
        tempsServeur($tCharge, $tInstall);
        echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Trooper (en-tête X-Trooper-Jeton, shared/src/trooper_service.php) : dès que l'en-tête est là, son jeton SEUL décide,
    // jamais un cookie ni une session. /auth/* et /acces/* lui sont fermées : elles ne sont pas consultées pour lui.
    $trooper = trooperRequete();
    $out = $trooper ? null : (authRoute($method, $path) ?? accesRoute($method, $path));   // /auth/* et /acces/* : toujours accessibles
    if ($out === null) {
        // Les autres portails lisent quelques routes avec le jeton de service d'erp_cles (X-Service-Token). Trooper, avec
        // SON jeton, lit, demande l'aperçu d'un rapport sans envoi et écrit dans la Formation. Aucun des deux n'est une
        // identité. Pour Trooper, accesRefus ne regarde que $service : faux ou vide, 401 ; route fermée à Trooper, 403.
        // Le corps n'est lu que pour l'aperçu (php://input se relit : le gestionnaire relit le même avec body()).
        $corps = $trooper && $method === 'POST' && $path === '/rapports/apercu' ? body() : [];
        // Le jeton Bureaux (12/12/2026) : une liste fermée à part, trooperBureauxPermise ; la réponse est expurgée comme les autres.
        $service = $trooper ? ((trooperJetonOk() && trooperRoutePermise($method, $path, $corps)) || (trooperJetonBureauxOk() && trooperBureauxPermise($method, $path)))
            : erpRouteIntegration($method, $path) && erpJetonServiceOk();
        // La session de la console franchisé (src/acces.php) : le siège ouvre tout, un franchisé ses magasins.
        if (($refus = accesRefus($method, $path, $service)) !== null) {
            http_response_code($refus[0]);
            $out = $refus[1];
        } else {
            // L'adresse https par nom de domaine de cette API, publiée pour les autres portails (pil_api_url).
            if (!$service) { erpPublierAdresse(); }
            $out = routeGardee($method, $path);
            // Trooper : jamais un lien qui authentifie une personne ou permet d'écrire (R31, shared/src/trooper_service.php).
            if ($trooper) { $out = trooperExpurger($path, $out); }
        }
    }
    tempsServeur($tCharge, $tInstall);
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (PDOException $e) {
    schemaOublier($e);
    http_response_code(503);
    echo json_encode(['error' => 'base de données indisponible', 'detail' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}

/**
 * Le temps passé côté serveur, en trois temps, dans l'en-tête standard Server-Timing (visible
 * dans l'onglet Réseau du navigateur) : charger le code, vérifier le schéma, répondre.
 */
function tempsServeur(float $tCharge, float $tInstall): void
{
    if (headers_sent()) { return; }
    $t0 = (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? $tCharge);
    $ms = static fn (float $d): string => number_format(max(0.0, $d) * 1000, 1, '.', '');
    $opc = function_exists('opcache_get_status') && is_array($s = @opcache_get_status(false)) && !empty($s['opcache_enabled']) ? 'oui' : 'non';
    header('Server-Timing: charge;dur=' . $ms($tCharge - $t0) . ';desc="opcache ' . $opc . '", schema;dur=' . $ms($tInstall - $tCharge)
        . ', calcul;dur=' . $ms(microtime(true) - $tInstall));
}

/**
 * Une lecture qui demande `_cache=N` (secondes, 900 au plus) passe par le cache du Résultat
 * (rcServi, 06/10/2026) : fraîche, elle part du cache ; périmée depuis moins de N secondes de
 * plus, elle part aussi et se refait en arrière-plan ; plus vieille, elle se refait pendant
 * l'appel. Le dashboard magasin la demande pour ses lectures lentes qu'il ne relit pas après
 * une écriture (stock, tâches, commandes, ventes des 30 mois…). Une erreur, un 4xx ou un
 * `indispo` ne se gardent pas. L'authentification est un mot de passe commun : la même réponse
 * vaut pour tous.
 */
function routeGardee(string $method, string $path): mixed
{
    $n = $method === 'GET' ? min(900, max(0, (int) ($_GET['_cache'] ?? 0))) : 0;
    // La boîte mail ne passe JAMAIS par ce cache commun : sa réponse est celle d'une session (le mot de passe de la boîte).
    if ($n <= 0 || !function_exists('rcServi') || in_array($path, ['/exploitation/jour', '/exploitation/periode'], true)
        || str_starts_with($path, '/dashboard/boite') || str_starts_with($path, '/formation/suivi-franchise/') || str_starts_with($path, '/invest/')) { return route($method, $path); }
    $q = $_GET; unset($q['_cache'], $q['fond'], $q['rafraichir']); ksort($q);
    $cle = 'rcG:' . md5($path . '?' . http_build_query($q));
    rcFondDemande();
    $tenu = null;
    $r = rcServi($cle, static function () use ($method, $path, &$tenu) { $x = route($method, $path); $tenu = $x; return is_array($x) ? $x : []; },
        static function (array $x) use (&$tenu, $n): int { return http_response_code() >= 400 || !is_array($tenu) || isset($x['error']) || !empty($x['indispo']) ? 0 : $n; },
        !empty($_GET['rafraichir']), $path, 2 * $n);
    // Une réponse qui n'était pas un tableau repart telle quelle.
    return $tenu !== null && !is_array($tenu) ? $tenu : $r;
}

function route(string $method, string $path): mixed
{
    // Les minutes du dashboard d'une session de magasin (18/12/2026, shared/src/acces_magasin.php).
    if (($c = amgPresenceRoute($method, $path)) !== null) { return $c; }
    // Pilotage › Franchisés › Accès & usage (18/12/2026, consultant/src/acces_usage.php).
    if (($c = acuRoute($method, $path)) !== null) { return $c; }
    // Le suivi franchisé (12/12/2026) : AVANT les branches /formation/… ci-dessous, qui ne doivent pas l'avaler.
    if (str_starts_with($path, '/formation/suivi-franchise/')) {
        return sfRouteIntegration($method, $path) ?? sfRoute($method, $path) ?? foRefus(404, 'Route inconnue');
    }
    // La gestion des investisseurs, pour le siège (02/01/2027, invest/src/invest_gestion.php).
    if (($c = investRoute($method, $path)) !== null) { return $c; }
    // L'essai de la fiche du ticket (siège) : les tickets d'un jour et leurs liens signés (marketing/src/ticket_client.php).
    if (($c = tclRoute($method, $path)) !== null) { return $c; }
    // Franchisés Master (03/12/2026) : zones, cheptels, redevances, actions fantômes, réglages (consultant/src/masters.php).
    if (($c = mstRoute($method, $path)) !== null) { return $c; }
    // Recettes à corriger › Coût incomplet · TF Buddy (18/12/2026) : pourquoi le coût matière manque, pour le réseau (consultant/src/cout_incomplet.php).
    if (($c = cinRoute($method, $path)) !== null) { return $c; }
    // Vérification › Frais fixes (05/12/2026) : la structure de marque, le mois de chaque magasin, corriger, effacer (consultant/src/frais_fixes.php).
    if (($c = ffxRoute($method, $path)) !== null) { return $c; }
    // Dashboard › Mon catalogue : relayé à l'API d'intégration du Marketing (src/catalogues_magasin.php).
    if (($c = cmRoute($method, $path)) !== null) { return $c; }
    // Dashboard › Mon marketing (15/11/2026) : le hub du marketing, pour le magasin de la requête (src/dashboard_marketing.php).
    if (($c = dmRoute($method, $path)) !== null) { return $c; }
    // Dashboard › Réseaux sociaux (15/11/2026) : l'espace boutique du Marketing, ouvert pour le magasin de la session.
    if (($c = dsRoute($method, $path)) !== null) { return $c; }
    // La version du dashboard (05/12/2026) : l'empreinte de son code ; un onglet ancien propose de recharger (panel/src/dashboard_version.php).
    if (($c = dverRoute($method, $path)) !== null) { return $c; }
    // Dashboard › Boîte mail (15/11/2026) : la boîte du magasin, verrouillée par son propre mot de passe (src/franchise/boite_mail.php).
    if (($c = bmRoute($method, $path)) !== null) { return $c; }
    // Vendre › Analyse (15/11/2026) : les lectures propres aux pages Analyse (src/franchise/dashboard_analyse.php).
    if (($c = daRoute($method, $path)) !== null) { return $c; }
    // Les chiffres › Briefing du lundi (12/12/2026) : la semaine close d'un magasin et ses défis (panel/src/briefing.php, table panel_briefing_reponse).
    if (($c = brfRoute($method, $path)) !== null) { return $c; }
    // Mon équipe (23/11/2026) : la carte des responsabilités, le planogramme des horaires, le budget d'heures (panel/src/equipe.php).
    if (($c = eqpRoute($method, $path)) !== null) { return $c; }
    // Commandes (24/11/2026) : les commandes du jour par canal, les tournées et leurs bureaux (panel/src/commandes_tournees.php, tables panel_tournee*).
    if (($c = pcoRoute($method, $path)) !== null) { return $c; }
    // Vendre › Clients (25/11/2026) : particuliers, entreprises B2B, bureaux, analyse B2B, lus et écrits dans TF Buddy (panel/src/clients_panel.php).
    if (($c = pclRoute($method, $path)) !== null) { return $c; }
    // Livraison (03/12/2026) : tournées, sites de livraison, bureaux, clients des bureaux, lus et écrits dans TF Buddy (panel/src/livraison.php).
    if (($c = livRoute($method, $path)) !== null) { return $c; }
    // Achats (03/12/2026) : le menu « Matières premières » du panel TF Buddy, lu et écrit dans TF Buddy (panel/src/achats.php).
    if (($c = achRoute($method, $path)) !== null) { return $c; }
    // Caisse (03/12/2026) : les menus Transactions, Corrections des ventes et Anomalies de vente du panel TF Buddy (panel/src/caisse.php).
    if (($c = caiRoute($method, $path)) !== null) { return $c; }
    // Factures (03/12/2026) : le menu Finances › Factures et Paiements différés du panel TF Buddy (panel/src/factures.php).
    if (($c = facRoute($method, $path)) !== null) { return $c; }
    // Produits (03/12/2026) : les menus Tarifs, Disponibilité à la vente, Périodes, Stock et Pertes du panel TF Buddy (panel/src/produits_tfb.php).
    if (($c = pdtRoute($method, $path)) !== null) { return $c; }
    // Production (03/12/2026) : le modèle de la semaine, le rapprochement du jour et les retours du panel TF Buddy (panel/src/production_tfb.php).
    if (($c = ptfRoute($method, $path)) !== null) { return $c; }
    // Commandes › Préparation (03/12/2026) : le hub des commandes clients du panel TF Buddy (panel/src/preparation_tfb.php).
    if (($c = prpRoute($method, $path)) !== null) { return $c; }
    // Les chiffres › Rapports (03/12/2026) : le menu Analyses et rapports du panel TF Buddy (panel/src/rapports_tfb.php).
    if (($c = rptRoute($method, $path)) !== null) { return $c; }
    // Mon équipe › Nouvelle personne, désactiver, réactiver ; Tâches › en retard (03/12/2026, panel/src/personnel_tfb.php).
    if (($c = pstRoute($method, $path)) !== null) { return $c; }
    // Vendre › Concurrence › Gérer les concurrents (04/12/2026, panel/src/concurrents_tfb.php).
    if (($c = cnqRoute($method, $path)) !== null) { return $c; }
    // Marketing › Boutique en ligne (03/12/2026, panel/src/boutique_tfb.php) : le webshop du magasin, avec son compte TF Buddy.
    if (($c = btqRoute($method, $path)) !== null) { return $c; }
    // Mon marketing · Campagnes locales et Mon catalogue · Supports marketing (03/12/2026, panel/src/campagnes_tfb.php).
    if (($c = cpgRoute($method, $path)) !== null) { return $c; }
    // Le fil du Plan d'action (18/12/2026, consultant/src/plan_fil.php) : visites, visios, rapports, actions du magasin.
    if (($c = pafRoute($method, $path)) !== null) { return $c; }
    // La visio (18/12/2026, consultant/src/visio_reunion.php) : participants et sujets, compte rendu, PDF, terminer une action.
    if (($c = vioRoute($method, $path)) !== null) { return $c; }
    // La boîte helpdesk@ (18/12/2026, consultant/src/helpdesk_courriels.php) : l'horloge et les courriels à proposer en preuve.
    if ($method === 'GET' && $path === '/helpdesk/courriels/cron') { return ep_helpdesk_courriels_cron(); }
    if ($method === 'GET' && $path === '/helpdesk/courriels') { return ep_helpdesk_courriels(); }
    // Se former et aide › Assistance (03/12/2026, panel/src/assistance_tfb.php).
    if (($c = astRoute($method, $path)) !== null) { return $c; }
    // Trésorerie › Redevances (03/12/2026, panel/src/redevances_tfb.php).
    if (($c = redRoute($method, $path)) !== null) { return $c; }
    // La roue › Réglages TF Buddy (03/12/2026, panel/src/reglages_tfb.php).
    if (($c = rglRoute($method, $path)) !== null) { return $c; }
    // La barre du haut : Rechercher et Notifications (03/12/2026, panel/src/barre_tfb.php).
    if (($c = barRoute($method, $path)) !== null) { return $c; }
    // Le compte TF Buddy du magasin (25/11/2026) : connexion au panel depuis le dashboard (panel/src/tfb_magasin.php).
    if (($c = tfbmRoute($method, $path)) !== null) { return $c; }
    // Les bureaux en développement (26/11/2026) : demandes, questionnaire du magasin, validation (panel/src/bureaux_dev.php, tables panel_bureau_*).
    if (($c = bdvRoute($method, $path)) !== null) { return $c; }
    // Vos demandes de bureaux (12/12/2026) : leads Meta et questionnaire du magasin, lecture seule (panel/src/bureaux_demandes.php).
    if (($c = bxdRoute($method, $path)) !== null) { return $c; }
    // Le plafond de remise des offres (12/12/2026) : l'accord du siège, demandé par le magasin (panel/src/offres_plafond.php).
    if (($c = oplRoute($method, $path)) !== null) { return $c; }
    // Les bureaux pour Trooper (12/12/2026) : liste légère, détail, relier un lead « à attribuer », sans rien créer (shared/src/trooper_bureaux.php).
    if (($c = tbxRoute($method, $path)) !== null) { return $c; }
    // Les SMS des formulaires bureaux (28/11/2026) : le réglage du magasin et du siège, l'essai (panel/src/sms_formulaires.php).
    if (($c = smsfRoute($method, $path)) !== null) { return $c; }
    // L'assistant › les modèles de graphiques d'un magasin (17/11/2026, src/franchise/assistant_ia.php, tables aia_).
    if (($c = aiaRoute($method, $path)) !== null) { return $c; }
    // Les bundles du Spécialiste vente (17/11/2026) : /assistant/magasin/bundles*, onglet Promotions, src/franchise/bundles.php.
    if (($c = bndRoute($method, $path)) !== null) { return $c; }
    // Le portail Commercial (19/11/2026) : /commercial/… (commercial/src/commercial.php, tables sm_).
    if (($c = smRoute($method, $path)) !== null) { return $c; }
    // L'écran à part /task : le cadre des tâches du panel (lire, assistant, dupliquer, modifier).
    if (str_starts_with($path, '/task/')) { return tkRoute($method, $path); }
    // La revue du soir : le réglage édité au cockpit (Checklists › Revue du soir) et ses sondes.
    if (str_starts_with($path, '/soir/')) { return rsRoute($method, $path); }
    // Pilotage › Audit fournisseurs : le formulaire, les campagnes, les résultats, les copies (src/audits.php).
    if (str_starts_with($path, '/audits/')) { return auRoute($method, $path); }
    // Les posts que l'API Social a retirés des Pages des boutiques : le fil du franchisé et l'e-mail de Trooper (au jeton de service).
    if (($c = shmRoute($method, $path)) !== null) { return $c; }
    // Franchisés › Suivi des franchisés › Fil du franchisé (19/11/2026, src/fil_franchise.php).
    if ($path === '/fil' || str_starts_with($path, '/fil/')) { return filRoute($method, $path); }
    // L'autocontrôle qualité (24/11/2026, consultant/src/autocontrole.php) : la tablette du magasin et les grilles du siège.
    if (($c = aqRoute($method, $path)) !== null) { return $c; }
    // --- Formation › Standards (SOP) : src/sop.php
    if (str_starts_with($path, '/formation/sop/')) {
        $f = sopRoute($method, $path);
        if ($f !== null) { return $f; }
    }
    // --- Formation › Médiathèque (26/11/2026, src/mediatheque.php) : les vidéos filmées ; /liste est lue par le catalogue.
    if ($path === '/formation/mediatheque' || str_starts_with($path, '/formation/mediatheque/')) {
        $f = mtRoute($method, $path);
        if ($f !== null) { return $f; }
    }
    // --- Formation › Le manuel « L'équipe IA » (05/12/2026, src/equipe_ia.php) : lu par le catalogue des manuels.
    if ($path === '/formation/equipe-ia' || str_starts_with($path, '/formation/equipe-ia/')) {
        $f = eiaRoute($method, $path);
        if ($f !== null) { return $f; }
    }
    // --- Formation › Examens théoriques des candidats franchisés (26/11/2026, src/examens.php) ; /banque est lue par le Recrutement.
    if ($path === '/formation/examens' || str_starts_with($path, '/formation/examens/')) {
        $f = exRoute($method, $path);
        if ($f !== null) { return $f; }
    }
    // --- Formation › La formation continue (22/11/2026, src/formation_continue.php) : le siège, le consultant, le magasin.
    if ($path === '/formation/continue' || str_starts_with($path, '/formation/continue/')) {
        $f = fcRoute($method, $path);
        if ($f !== null) { return $f; }
    }
    // --- Formation › Manuel du réseau › Tablettes des magasins : la gestion (src/tablettes.php, lot 5)
    if ($path === '/formation/tablettes' || str_starts_with($path, '/formation/tablettes/')) {
        $f = tabRoute($method, $path);
        if ($f !== null) { return $f; }
    }
    // --- Formation › Manuel du réseau : le référentiel commun (src/referentiel.php, fusion du 06/11/2026)
    if ($path === '/formation/ref' || str_starts_with($path, '/formation/ref/')) {
        $f = rfRoute($method, $path);
        if ($f !== null) { return $f; }
    }
    // --- lectures (une par écran + référentiels)
    if ($method === 'GET') {
        return match (true) {
            $path === '/meta'                          => ep_meta(),
            $path === '/lacunes'                       => ep_lacunes(),
            $path === '/audit/fraicheur'               => ep_audit_fraicheur(),
            $path === '/taches/suivi'                  => ep_taches_suivi($_GET['periode'] ?? 'mois'),
            $path === '/referentiels/leviers'          => ep_leviers(),
            $path === '/referentiels/kpis'             => ep_kpis(),
            $path === '/referentiels/roles'            => ep_roles(),
            $path === '/referentiels/email-templates'  => ep_email_templates(),
            $path === '/referentiels/con_project-templates',
            $path === '/referentiels/project-templates' => ep_project_templates(),
            $path === '/stores'                        => ep_stores(),
            $path === '/stores/perf'                   => ep_perf(),
            $path === '/leviers/magasins'              => ep_leviers_magasins(),
            $path === '/stores/budgets'                => ep_budgets(),
            $path === '/stores/budget-notes'           => ep_budget_notes(),
            $path === '/exploitation/notes'            => ep_notes_jour(),
            $path === '/exploitation/objectifs-produits' => ep_objectifs_produits_magasin(),
            $path === '/marketing/objectifs-produits'  => ep_objectifs_produits(),
            $path === '/marketing/catalogue'           => ep_catalogue_produits(),
            $path === '/creux'                         => ep_creux(),
            $path === '/promo/mecaniques'              => ep_promo_mecaniques(),
            $path === '/promo/recherche'               => ep_promo_recherche(),
            $path === '/promo/propositions'            => ep_promo_propositions(),
            $path === '/promo'                         => ep_promos(),
            $path === '/exploitation/promos'           => ep_promos_magasin(),
            $path === '/exploitation/canaux'           => ep_exploitation_canaux(),
            $path === '/exploitation/canaux-mois'      => ep_exploitation_canaux_mois(),
            $path === '/exploitation/promos-magasin'   => ep_promos_magasin_demandes(),
            $path === '/exploitation/promos-magasin/produits' => ep_promos_magasin_produits(),
            $path === '/exploitation/promos-magasin/canaux' => ep_promos_magasin_canaux(),
            $path === '/exploitation/promos-magasin/clients' => ep_promos_magasin_clients(),
            $path === '/exploitation/promos-magasin/bon' => ep_promos_magasin_bon(),
            $path === '/promos-magasin'                => ep_promos_magasin_marque(),
            // Le Tableau d'analyse (26/10/2026) : toutes les promotions de tous les magasins, et ce qu'elles ont fait.
            $path === '/promotions/reseau'             => ep_promotions_reseau(),
            $path === '/exploitation/offres'           => ep_exploitation_offres(),
            // Vendre › Offres (15/11/2026) : les offres de prix du magasin à ses clients, dans TF Buddy.
            $path === '/exploitation/offres-client'    => ep_offres_client(),
            $path === '/exploitation/offres-client/employes' => ep_offres_client_employes(),
            $path === '/exploitation/bundles/sonde'    => ep_bundles_sonde(),
            $path === '/exploitation/pro'              => ep_exploitation_pro(),
            $path === '/exploitation/temps-morts'      => ep_temps_morts(),
            // Les feuilles du dashboard (06/11/2026) : le B2B d'un jour, ticket par ticket ; les commandes du jour, rapprochées.
            $path === '/exploitation/pro/detail'       => ep_exploitation_pro_detail(),
            $path === '/exploitation/commandes/detail' => ep_exploitation_commandes_detail(),
            $path === '/exploitation/invendus'         => ep_exploitation_invendus(),
            $path === '/exploitation/semaine-jours'    => ep_exploitation_semaine_jours(),
            $path === '/production/plan'               => ep_production_plan(),
            $path === '/production/flux/params'        => ep_production_flux_params(),
            $path === '/production/flux/plan'          => ep_production_flux_plan(),
            $path === '/production/flux/suivi'         => ep_production_flux_suivi(),
            $path === '/production/flux/cloture'       => ep_production_flux_cloture(),
            $path === '/production/flux/sonde'         => ep_production_flux_sonde(),
            $path === '/production/flux/commandes'     => ep_production_flux_commandes(),
            $path === '/production/flux/fours'         => ep_production_flux_fours(),
            $path === '/exploitation/invendus/sonde'   => ep_exploitation_invendus_sonde(),
            $path === '/exploitation/couts/sonde'      => ep_couts_sonde(),
            $path === '/exploitation/invendus/detail'  => ep_exploitation_invendus_detail(),
            $path === '/exploitation/invendus/actions' => ep_exploitation_invendus_actions(),
            $path === '/equipe/remarques'              => ep_equipe_remarques(),
            $path === '/scoring'                       => ep_scoring(),
            $path === '/scoring/rapport'               => ep_scoring_rapport(),
            $path === '/stores/etp'                    => ep_stores_etp(),
            $path === '/stores/kpis-annuels'           => ep_stores_kpis_annuels(),
            $path === '/exploitation'                  => ep_exploitation(),
            $path === '/exploitation/reseau'           => ep_exploitation_reseau(),
            $path === '/exploitation/rentabilite'      => ep_exploitation_rentabilite(),
            $path === '/exploitation/jour'             => ep_exploitation_jour(),
            $path === '/exploitation/equipe-heures'    => ep_exploitation_equipe_heures(),
            $path === '/exploitation/ponderation-jours' => ep_ponderation_jours(),
            $path === '/exploitation/periode'          => ep_exploitation_periode(),
            $path === '/exploitation/mois.pdf'         => ep_exploitation_mois_pdf(),
            $path === '/plan'                          => ep_plan(),
            $path === '/plan.pdf'                      => ep_plan_pdf(),
            $path === '/targets'                       => ep_targets(),
            $path === '/consultants'                   => ep_consultants(),
            $path === '/fournisseurs'                  => ep_suppliers(),
            $path === '/connecteurs'                   => ep_connecteurs(),
            $path === '/carte-sources'                 => ep_carte_sources(),
            $path === '/rapports'                      => ep_rapports(),
            $path === '/kpi-defs'                      => ep_kpi_referentiel(),
            $path === '/kpi-table'                     => ep_kpi_table(),
            $path === '/kpi-table/sonde'               => ep_kpi_sonde(),
            $path === '/kpi-table/source/etp-mois'     => ep_kpi_source_etp(),
            $path === '/cadence'                       => ep_cadence(),
            $path === '/parametres/smtp'               => ep_smtp(),
            $path === '/analyse/produits'              => ep_analyse_produits(),
            $path === '/analyse/produits/jours'        => ep_analyse_produits_jours(),
            $path === '/analyse/produits/magasin'      => ep_analyse_produit_magasin(),
            $path === '/analyse/categories/magasin'    => ep_analyse_categorie_magasin(),
            $path === '/analyse/developpement/magasin' => ep_analyse_developpement_magasin(),
            $path === '/analyse/categories/journee'    => ep_analyse_categorie_journee(),
            $path === '/analyse/produits/recette'      => ep_analyse_produit_recette(),
            $path === '/analyse/matieres/fiche'        => ep_analyse_matiere_fiche(),
            $path === '/analyse/pnl/mois'              => ep_analyse_pnl_mois(),
            $path === '/analyse/produits/coefficients' => ep_analyse_produits_coefficients(),
            $path === '/dossiers/fichiers'             => ep_dossiers_fichiers(),
            $path === '/analyse/prix-transfert'        => ep_prix_transfert(),
            $path === '/analyse/prix-volume'           => ep_prix_volume(),
            $path === '/dossier.pdf'                  => ep_dossier_pdf(),
            $path === '/rapports/cron'                 => ep_rapports_cron(),
            $path === '/benchmarks/cron'               => ep_benchmark_cron(),
            $path === '/benchmarks/verification'       => ep_benchmark_verification(),
            $path === '/benchmarks/magasin'            => ep_benchmark_magasin(),
            // Benchmark (rail) : les relevés importés, leurs zones, le classement par code postal (14/11/2026).
            $path === '/benchmarks/import'             => ep_bench_import(),
            (bool) preg_match('#^/benchmarks/import/(\d+)$#', $path, $mbi) => ep_bench_import_fiche((int) $mbi[1]),
            $path === '/benchmarks/classement'         => ep_bench_classement(),
            (bool) preg_match('#^/benchmarks/(cougnou|galette)/rapport$#', $path, $mb) => ep_benchmark_rapport($mb[1]),
            preg_match('#^/rapports/run/(\d+)$#', $path, $m) === 1 => ep_rapport_run((int) $m[1]),
            preg_match('#^/rapports/run/(\d+)/pdf$#', $path, $m) === 1 => ep_rapport_run_pdf((int) $m[1]),
            $path === '/marketing/avis'                    => ep_reputation(),
            $path === '/visibilite'                        => ep_visibilite(),
            $path === '/visibilite/cron'                   => ep_visibilite_cron(),
            $path === '/marketing/avis/recherche'          => ep_reputation_recherche(),
            $path === '/marketing'                     => ep_mkt(),
            // Le module Marketing (/marketing) : tous les canaux en une lecture.
            $path === '/marketing/hub'                 => ep_marketing_hub(),
            // Ses API (TFBuddy, locales, extérieures) et ses tables, lues dans le code.
            $path === '/marketing/sources'             => ep_marketing_sources(),
            $path === '/marketing/publication/etat'    => ep_social_etat(),
            $path === '/marketing/publication/cron'    => ep_social_cron(),
            // Le calendrier des campagnes posé sur la courbe du budget, et le
            // détail magasin par magasin de la campagne regardée.
            $path === '/marketing/budget-campagnes'    => ep_budget_campagnes(),
            $path === '/marketing/mesure'              => ep_mesure(),
            $path === '/marketing/mesure/comparaison'  => ep_mesure_comparaison(),
            $path === '/marketing/kpi-periode'         => ep_mkt_kpi_periode(),
            $path === '/marketing/note-config'         => ep_mkt_brief_config(),
            $path === '/marketing/agences'             => ep_mkt_agences(),
            (bool) preg_match('#^/marketing/campagne/(\d+)/annexes$#', $path, $ma) => ep_mkt_annexes((int) $ma[1]),
            (bool) preg_match('#^/marketing/annexe/(\d+)/fichier$#', $path, $mf) => ep_mkt_annexe_fichier((int) $mf[1]),
            (bool) preg_match('#^/marketing/campagne/(\d+)/note$#', $path, $mn) => ep_mkt_brief((int) $mn[1]),
            (bool) preg_match('#^/marketing/campagne/(\d+)/note\.pdf$#', $path, $mp) => ep_mkt_brief_pdf((int) $mp[1]),
            $path === '/taches/classement'             => ep_taches_classement(),
            $path === '/fournisseurs/reclamations'     => ep_fournisseurs_reclamations(),
            $path === '/magasins/profil-jour'          => ep_profil_jour(),
            $path === '/fournisseurs/reclamation-refs' => ep_reclamation_refs(),
            // La fiche d'une réclamation (photos, part du livré) et le tableau annuel réclamé / livré (21/11/2026,
            // consultant/src/reclamations.php). Le tableau annuel couvre tout le réseau : hors des préfixes d'un
            // magasin (ACCES_FRANCHISE), il est réservé au siège.
            $path === '/fournisseurs/reclamation-fiche' => ep_reclamation_fiche(),
            $path === '/fournisseurs/reclamation/annexes' => ep_reclamation_annexes(),
            // Le plafond d'une réclamation produit, avant l'envoi (04/12/2026, panel/src/reclamations_magasin.php).
            $path === '/fournisseurs/reclamation/plafond' => ep_reclamation_plafond(),
            $path === '/reclamations/annuel'           => ep_reclamations_annuel(),
            $path === '/diagnostic/panel-consultant'   => ep_panel_sonde_consultant(),
            // Le canal vers le module Marketing (jeton de service), par une lecture sans effet (21/11/2026).
            $path === '/diagnostic/marketing-service'  => ep_diagnostic_marketing_service(),
            // Ce qui est ouvert, et à quelle fréquence : de quoi affiner le rail.
            $path === '/ecrans/vues'                   => ep_ecran_vues(),
            // Et, dans chaque écran gardé, quels boutons servent vraiment.
            $path === '/actions/usage'                 => ep_actions_usage(),
            $path === '/admin/marketing-nettoyage'     => ep_mar_nettoyage(),
            $path === '/admin/erp-essai'               => ep_erp_essai(),
            $path === '/projects'                      => ep_projects(),
            $path === '/projects/crm'                  => ep_crm(),
            $path === '/people'                        => ep_people(),
            $path === '/journal'                       => ep_journal(),
            $path === '/journal/mails'                 => ep_journal_mails(),
            $path === '/production/catalogue'          => ep_prod_catalogue(),
            $path === '/production/params'             => ep_prod_params(),
            $path === '/production/categories'         => ep_prod_categories(),
            $path === '/production/groupes'            => ep_prod_groupes(),
            $path === '/production/categorie/produits' => ep_prod_categorie_produits(),
            $path === '/production/periodes'           => ep_prod_periodes(),
            $path === '/production/saisons'            => ep_prod_saisons(),
            $path === '/production/periode/produits'   => ep_prod_periode_produits(),
            $path === '/production/produit/fiche'      => ep_prod_produit_fiche(),
            // La tablette des vendeuses (public/tablette/) : son book de données, tiré du catalogue.
            // Le module Formation (public/formation/) : le référentiel RH du panel — postes, niveaux,
            // compétences, formations, procédures — et le manuel opératoire qui s'en déduit. Les écritures
            // (relues au panel, journalisées) sont plus bas, avec les autres POST/PUT/PATCH/DELETE.
            $path === '/formation/referentiel'         => ep_formation_referentiel(),
            $path === '/formation/liens'               => ep_formation_liens(),
            $path === '/formation/competence'          => ep_formation_competence(),
            $path === '/formation/niveau'              => ep_formation_niveau(),
            $path === '/formation/procedure'           => ep_formation_procedure(),
            $path === '/formation/formation'           => ep_formation_formation(),
            $path === '/formation/ressource'           => ep_formation_ressource(),
            $path === '/formation/sonde'               => ep_formation_sonde(),
            $path === '/formation/pdf'                 => ep_formation_pdf(),
            // L'adresse du « Retour au cockpit » du rail (config.php `cockpitUrl`).
            $path === '/formation/config'              => ep_formation_config(),
            $path === '/formation/v25'                 => ep_formation_v25(),
            // La carte des métiers du tableau de bord (src/formation_postes.php) : des comptes, aucun nom.
            $path === '/formation/carte'               => ep_formation_carte(),
            // Le manuel opératoire : la partie (Pré-ouverture · Ouverture · Opérationnel · Formation continue) et les vidéos de chaque procédure.
            $path === '/formation/manuel'              => ep_formation_manuel(),
            $path === '/tablette/book'                 => ep_tablette_book(),
            // L'accueil de la tablette : CA et vente additionnelle de la semaine et du mois face à l'objectif.
            $path === '/tablette/objectifs'            => ep_tablette_objectifs(),
            // Les remarques des clients saisies sur la tablette, pour l'écran Tablette vendeuses.
            $path === '/tablette/remarques'            => ep_tablette_remarques(),
            // Le planogramme STANDARD (un plan pour le réseau) ; les anciennes
            // adresses rendent désormais le même plan.
            $path === '/planogramme'                   => ep_plano_std(),
            $path === '/planogramme/standard'          => ep_plano_std(),
            $path === '/planogramme/photos'            => ep_plano_std_photos(),
            $path === '/planogramme/standard/photos'   => ep_plano_std_photos(),
            $path === '/planogramme/standard/ventes'   => ep_plano_std_ventes(),
            $path === '/planogramme/standard/proposition'   => ep_plano_std_proposition(),
            $path === '/planogramme/rotations'         => ep_plano_std_rotations(),
            $path === '/planogramme/montage'           => ep_plano_std_montage(),
            $path === '/planogramme/standard/montage'  => ep_plano_std_montage(),
            $path === '/rayons/photos'                 => ep_rayons_photos(),
            $path === '/fonds'                         => ep_fonds(),
            $path === '/produits/analyse'              => ep_produits_analyse(),
            $path === '/produits/analyse/options'      => ep_produits_analyse_options(),
            $path === '/produits/analyse/sonde'        => ep_produits_analyse_sonde(),
            $path === '/produits/manque'              => ep_prod_manque(),
            $path === '/produits/structure'           => ep_produits_structure(),
            $path === '/ventes/sonde'                 => ep_ventes_sonde(),
            $path === '/ventes/clients/sonde'         => ep_ventes_clients_sonde(),
            $path === '/ventes/stats/sonde'           => ep_stats_ventes_sonde(),
            $path === '/ventes/tickets'               => ep_ventes_tickets(),
            $path === '/ventes/mensuel'              => ep_ventes_mensuel(),
            $path === '/caisse/semaine'              => ep_caisse_semaine(),
            $path === '/caisse/jour'                 => ep_caisse_jour(),
            $path === '/ventes/stock'                => ep_ventes_stock(),
            $path === '/ventes/commandes'            => ep_ventes_commandes(),
            $path === '/ventes/commandes/sonde'      => ep_commandes_sonde(),
            $path === '/ventes/commandes/courbe'     => ep_commandes_courbe(),
            $path === '/push/cle'                    => ep_push_cle(),
            $path === '/ventes/stats'                 => ep_stats_ventes(),
            $path === '/ventes/stats/reseau'          => ep_stats_ventes_reseau(),
            $path === '/ventes/groupes-mois'          => ep_ventes_groupes_mois(),
            $path === '/historique/ventes'            => ep_historique_etat(),
            $path === '/ventes/periodes'              => ep_ventes_periodes(),
            $path === '/ventes/semaines'              => ep_ventes_semaines(),
            $path === '/exploitation/frais'           => ep_exploitation_frais(),
            $path === '/tresorerie/references'        => ep_tresorerie_references(),
            $path === '/tresorerie/plan'              => ep_tresorerie_plan(),
            $path === '/tresorerie/budget'            => ep_tresorerie_budget(),
            $path === '/stock/inventaires/sonde'      => ep_stock_inventaires_sonde(),
            $path === '/stock/inventaires'            => ep_stock_inventaires(),
            // Vérification, lot 1 (31/10/2026) : les recettes douteuses ou manquantes.
            $path === '/verification/recettes'        => ep_verification_recettes(),
            $path === '/verification/recettes/sonde'  => ep_verification_sonde(),
            $path === '/verification/recettes/sonde-prix' => ep_verification_sonde_prix(),
            $path === '/verification/recettes/sonde-chemin' => ep_verification_sonde_chemin(),
            $path === '/verification/recettes/fiche'  => ep_verification_fiche(),
            $path === '/verification/recettes/source' => ep_verification_source(),   // la recette d'un produit, pour Troop (04/12/2026)
            $path === '/verification/recettes/edition' => ep_verification_edition(),
            $path === '/verification/recettes/candidats' => ep_verification_candidats(),
            $path === '/verification/recettes/registre' => ep_verification_registre(),
            $path === '/verification/recettes/matieres' => ep_verification_matieres_prix(),
            $path === '/verification/recettes/matiere'  => ep_verification_matiere(),
            $path === '/verification/recettes/references' => ep_verification_references(),
            // Produits › Paramétrage (14/11/2026, src/produit_parametrage.php) : la liste, la fiche d'un produit.
            $path === '/produits/parametrage/liste'   => ep_produits_parametrage_liste(),
            $path === '/produits/parametrage'         => ep_produits_parametrage(),
            // Produits › Catégories et sections (29/11/2026, consultant/src/categories_sections.php).
            $path === '/produits/categories-sections' => ep_produits_categories_sections(),
            // Complétude ERP › les jauges (29/11/2026, consultant/src/completude_erp.php).
            $path === '/produits/completude'          => ep_produits_completude(),
            // Le helpdesk des franchisés (15/11/2026, src/helpdesk.php).
            $path === '/helpdesk/demandes'            => ep_helpdesk_demandes(),
            $path === '/helpdesk/magasin'             => ep_helpdesk_magasin(),
            $path === '/helpdesk/sms'                 => ep_helpdesk_sms(),   // le SMS au bureau à chaque demande (20/11/2026)
            $path === '/helpdesk/relances/cron'       => ep_helpdesk_relances_cron(),   // l'horloge des relances SMS (20/11/2026)
            $path === '/helpdesk/a-traiter'           => ep_helpdesk_a_traiter(),   // la carte « Demandes à traiter » de l'accueil (21/11/2026)
            $path === '/helpdesk/sms/remise'          => ep_helpdesk_sms_remise(),   // le statut de remise d'un SMS d'essai (21/11/2026)
            $path === '/helpdesk/consultants'         => ep_helpdesk_equipe(),   // à qui confier une tâche du bureau (18/12/2026)
            (bool) preg_match('#^/helpdesk/demandes/(\d+)/consultants$#', $path, $mh) => ep_helpdesk_consultants((int) $mh[1]),
            // Vérification, lot 2 (31/10/2026) : l'audit des flux et les fuites par magasin.
            $path === '/verification/flux'            => ep_verification_flux(),
            $path === '/verification/fuites'          => ep_verification_fuites(),
            // Vérification, lot 3 (31/10/2026) : la base quotidienne, semaine par semaine.
            $path === '/verification/evolution'       => ep_verification_evolution(),
            $path === '/verification/matieres'        => ep_verification_matieres(),
            $path === '/verification/ca'              => ep_verification_ca(),
            $path === '/verification/ca/sonde'        => ep_verification_ca_sonde(),
            $path === '/verification/mouvements'      => ep_verification_mouvements(),
            $path === '/verification/mouvements/liste' => ep_verification_mouvements_liste(),
            $path === '/stock/inventaires/ecart'      => ep_stock_inventaires_ecart(),
            $path === '/stock/inventaires/releve'     => ep_stock_inventaires_releve(),
            $path === '/ventes/reseau'                => ep_ventes_reseau(),
            $path === '/ventes/evolution'             => ep_ventes_evolution(),
            $path === '/ventes/notifications'         => ep_stats_notifications(),
            $path === '/ventes/record'                => ep_stats_record(),
            $path === '/ventes/tendance'              => ep_stats_tendance(),
            $path === '/ventes/classement'            => ep_ventes_classement(),
            $path === '/ventes/classement.pdf'        => ep_ventes_pdf(),
            $path === '/ventes/fiche'                 => ep_ventes_fiche(),
            $path === '/ventes/moi'                   => ep_ventes_moi(),
            $path === '/ventes/primes-reglages'       => ep_primes_reglages(),
            $path === '/ventes/primes-mois'           => ep_primes_mois(),
            $path === '/ventes/primes-equipe'         => ep_primes_equipe(),
            $path === '/ventes/primes-annee'          => ep_primes_annee(),
            $path === '/ventes/primes-api'            => ep_primes_api(),
            $path === '/ventes/equipe/profils'        => ep_profils_equipe(),
            $path === '/ventes/primes-fiches/equipe'  => ep_primes_fiches_equipe(),
            $path === '/ventes/equipe/profil'         => ep_profil_equipe(),
            $path === '/ventes/equipe/profil/carte'   => ep_profil_carte(),
            $path === '/ventes/primes-promos'         => ep_primes_promos(),
            $path === '/ventes/primes-catalogue'      => ep_primes_catalogue(),
            $path === '/ventes/primes-promos/sonde'   => ep_primes_promos_sonde(),
            $path === '/ventes/promos/sonde-fiche'    => ep_promos_sonde_fiche(),
            $path === '/ventes/promos/sonde-portions' => ep_promos_sonde_portions(),
            $path === '/ventes/promos/sonde-commandes' => ep_promos_sonde_commandes(),
            $path === '/ventes/promos/sonde-champs'   => ep_promos_sonde_champs(),
            $path === '/ventes/promos/documentation' => ep_promos_documentation(),
            $path === '/ventes/primes-reference'      => ep_primes_reference(),
            $path === '/ventes/primes-moyennes'       => ep_primes_moyennes(),
            $path === '/ventes/grands-prix'           => ep_grands_prix(),
            $path === '/ventes/cross'                 => ep_ventes_cross(),
            $path === '/ventes/affiche.pdf'           => ep_ventes_affiche(),
            $path === '/ventes/explication.pdf'        => ep_ventes_explication_pdf(),
            $path === '/croisements'                  => ep_croisements(),
            $path === '/croisements/options'          => ep_croisements_options(),
            $path === '/croisements/detail'           => ep_croisements_detail(),
            $path === '/croisements/feuille.pdf'      => ep_croisements_feuille(),
            $path === '/croisements/rapport.pdf'      => ep_croisements_rapport(),
            $path === '/centrale/cockpit'              => ep_ca_cockpit(),
            $path === '/centrale/catalogue'            => ep_ca_catalogue(),
            $path === '/centrale/ventes'               => ep_ca_ventes(),
            $path === '/centrale/reglages'             => ep_ca_reglages(),
            $path === '/centrale/fournisseurs/annee'   => ep_ca_fournisseurs_annee(),
            $path === '/centrale/demandes'             => ep_ca_demandes(),
            $path === '/centrale/campagnes'            => ep_ca_manquant('campagnes'),
            $path === '/centrale/achats'               => ep_ca_achats(),
            $path === '/centrale/achats/catalogue'     => ep_ca_achats_catalogue(),
            $path === '/centrale/commandes'            => ep_ca_commandes(),
            $path === '/centrale/commandes/mail'       => caMailEtat(),
            $path === '/centrale/commandes/mail/courriers' => ep_ca_mail_courriers(),
            $path === '/centrale/achats/relance'       => caRelanceEtat(),
            $path === '/centrale/commandes/mail/cron'  => ep_ca_mail_cron(),
            $path === '/centrale/stock'                => ep_ca_stock(),
            $path === '/centrale/facturation'          => ep_ca_facturation(),
            $path === '/products/scoring'              => ep_products_revue(),
            $path === '/products/fournisseurs'         => ep_products_fournisseurs(),
            $path === '/products/couverture'           => ep_products_couverture(),
            $path === '/products/waste'                => ep_product_waste(),
            $path === '/products/periodes'             => ep_product_periodes(),
            $path === '/pwa/reports'                   => ep_pwa_reports(),
            $path === '/pwa/tasks'                     => ep_pwa_tasks(),
            $path === '/pwa/tasks/heatmap'             => ep_taches_heatmap(),
            $path === '/pwa/tasks/heatmap/mois'        => ep_taches_heatmap_mois(),
            $path === '/pwa/tasks/heatmap/detail'      => ep_taches_heatmap_detail(),
            $path === '/pwa/tasks/detail'              => ep_pwa_task_detail(),
            $path === '/pwa/tasks/photos'              => ep_pwa_tasks_photos(),
            $path === '/controles/qualite'             => ep_controles_qualite(),
            $path === '/pwa/tasks/nc'                  => ep_pwa_tasks_nc(),
            $path === '/pwa/waste/debug'               => ep_pwa_waste_debug(),
            $path === '/pwa/tasks/sonde'               => ep_pwa_tasks_sonde(),
            $path === '/ia/note'                       => ep_ia_note(),
            $path === '/ia/statut'                     => ep_ia_statut(),
            $path === '/ia/propositions'               => ep_ia_propositions(),
            $path === '/ia/lecons'                     => ep_ia_lecons(),
            $path === '/ia/entrainement'               => ep_ia_entrainement(),
            $path === '/ia/parfaites'                  => ep_ia_parfaites(),
            $path === '/ia/analyses'                   => ep_ia_analyses(),
            $path === '/ia/guides'                     => ep_ia_guides(),             // les photos guides des tâches (09/12/2026)
            $path === '/ia/controles/auto'             => ep_ia_controles_auto(),
            $path === '/ia/controles/cron'             => ep_ia_controles_cron(),     // l'horloge du contrôle IA (28/11/2026)
            $path === '/pwa/compte'                    => PanelApi::statut(),
            $path === '/erp/compte'                    => ErpApi::statut(),
            // Le Scouting est parti dans le CRM (Étude de faisabilité) ; restent
            // ici les deux lectures dont vivent Développement commercial et
            // Prospection : les magasins pointés et les lieux autour d'eux.
            $path === '/scouting/reseau'               => ep_scouting_reseau(),
            $path === '/scouting/demarchage'            => ep_scouting_demarchage(),
            $path === '/marketing/newsletter'                    => ep_newsletter(),
            $path === '/fidelite'                      => ep_fidelite(),
            $path === '/fidelite/programme'            => ep_fidelite_programme(),
            $path === '/fidelite/clients'              => ep_fidelite_clients(),
            $path === '/fidelite/profils'              => ep_fidelite_profils(),
            $path === '/fidelite/profils/tendance'     => ep_fidelite_profils_tendance(),
            $path === '/fidelite/scan'                 => ep_fidelite_scan(),
            $path === '/fidelite/cartes'               => ep_fidelite_cartes(),
            $path === '/fidelite/cartes/bingo'         => ep_fidelite_cartes_bingo(),
            $path === '/fidelite/carte-client'         => ep_fidelite_carte_client(),
            $path === '/fidelite/carte'                => ep_fidelite_carte(),
            $path === '/fidelite/profils/magasin'      => ep_fidelite_profils_magasin(),
            $path === '/fidelite/profils/clients'      => ep_fidelite_profils_clients(),
            $path === '/fidelite/types-clients'        => ep_fidelite_types_clients(),
            $path === '/fidelite/ticket'               => ep_fidelite_ticket(),
            $path === '/fidelite/client'               => ep_fidelite_client(),
            $path === '/assistant/magasin/questions'    => ep_assistant_questions(),
            // L'équipe des agents du magasin (04/12/2026) : les douze postes de Troop, leur humeur pour le magasin, leurs « à faire ».
            $path === '/assistant/magasin/equipe'       => ep_assistant_equipe(),
            $path === '/assistant/magasin/budget'       => ep_assistant_budget(),
            // Le rapport d'un agent pour le magasin, lu au clic (05/12/2026) : offres, promotions et fidélité, notes des contrôles, formations de produit.
            $path === '/assistant/magasin/rapport'      => ep_assistant_rapport(),
            $path === '/assistant/magasin/posts'        => ep_assistant_posts(),   // le community manager prépare des posts (09/12/2026, src/assistant_posts.php)
            // Les posts prêts (10/12/2026) : la gamme en cours et les campagnes du réseau, les budgets d'un dark post.
            $path === '/assistant/magasin/posts/produits' => ep_assistant_posts_produits(),
            $path === '/assistant/magasin/posts/pub'      => ep_assistant_posts_pub(),
            $path === '/assistant/magasin/posts/illustrations' => ep_assistant_posts_illustrations(),
            // Le film au trait du magasin (01/01/2027) : ce que le gérant peut choisir, ses produits, ses derniers films.
            $path === '/assistant/magasin/film/choix'   => ep_assistant_film_choix(),
            // « Mes modèles » de brief du magasin (10/12/2026) : le but, les produits, le prix, la promotion, le rythme, le style.
            $path === '/assistant/magasin/posts/briefs'   => ep_assistant_posts_briefs(),
            $path === '/assistant/coachs'               => ep_assistant_coachs(),
            $path === '/assistant/questions-posees'     => ep_assistant_questions_posees(),
            $path === '/marketing/newsletter/cron'               => ep_newsletter_cron(),
            $path === '/marketing/newsletter/contacts/lots'      => ep_newsletter_lots(),
            $path === '/prospection/offres'            => ep_prospection_offres(),
            // Le suivi des offres par le Spécialiste vente, magasin par magasin, au siège (04/12/2026 ; lu par Troop)
            $path === '/reseau/offres-suivi'           => oaReseau(),
            $path === '/reseau/rappels-paiement'       => rpReseau(),
            preg_match('#^/prospection/(\d{1,10})$#', $path, $m) === 1 => ep_prospection($m[1]),
            $path === '/visites/app'                   => ep_visites_app(),
            $path === '/visites/synthese'              => ep_visites_synthese(),
            $path === '/visites/cron'                  => ep_visites_cron(),
            // La transcription des visites enregistrées (10/12/2026, lot 3, consultant/src/visites_audio.php) : jeton des visites.
            $path === '/visites/audio/cron'            => ep_visites_audio_cron(),
            $path === '/visites/reglages'              => ep_visites_reglages(),
            $path === '/visites/conformite'            => ep_visites_conformite(),
            $path === '/visites/campagnes'             => ep_visites_campagnes(),
            $path === '/visites/cadre'                 => ep_visites_cadre(),
            // Les contrôles des formulaires de visite (10/12/2026, lot 2, consultant/src/visites_tfb.php) : siège seul ;
            // la recherche lit le cache des tâches TF Buddy, sans réseau.
            $path === '/visites/controles'             => ep_visites_controles(),
            $path === '/visites/taches-tfb'            => ep_visites_taches_tfb(),
            $path === '/visites/checklists-tfb'        => ep_visites_checklists_tfb(),
            preg_match('#^/visites/checklists-tfb/(\d{1,10})/taches$#', $path, $m) === 1 => ep_visites_checklist_tfb_taches((int) $m[1]),
            $path === '/visites/remise-a-zero'         => ep_visites_remise(),
            $path === '/consultants/gestion'           => ep_consultants_gestion(),
            $path === '/franchises'                    => ep_franchises(),
            $path === '/franchises/fiche'              => ep_franchises_fiche(),
            $path === '/franchises/documents'          => ep_franchises_documents(),
            $path === '/coffre/magasin'                => ep_coffre_magasin(),
            $path === '/coffre/magasin/dates'          => ep_coffre_dates(),
            $path === '/formation/recherche'           => ep_formation_recherche(),
            $path === '/franchises/documents/mail-materiel' => ep_franchises_mail_materiel(),
            $path === '/rapports/ca-net'               => ep_rapports_ca_net(),
            $path === '/consultants/checklists'        => ep_consultants_checklists(),
            $path === '/franchises/meteo'              => ep_franchises_meteo(),
            // Suivi des franchisés : tableau de bord, préparation, rapport, client mystère, qui fait quoi, lien de la page.
            $path === '/suivi/tableau'                 => ep_suivi_tableau(),
            $path === '/suivi/preparation'             => ep_suivi_preparation(),
            $path === '/suivi/rapport'                 => ep_suivi_rapport(),
            $path === '/suivi/rapport/apercu'          => ep_suivi_rapport_apercu(),
            $path === '/suivi/msp'                     => ep_suivi_msp(),
            $path === '/suivi/regles'                  => ep_suivi_regles(),
            $path === '/suivi/lien'                    => ep_suivi_lien(),
            $path === '/suivi/sources'                 => ep_suivi_sources(),
            preg_match('#^/visites/boutique/(\d{1,10})$#', $path, $m) === 1 => ep_visites_boutique($m[1]),
            preg_match('#^/visites/kpi/(\d{1,10})$#', $path, $m) === 1 => ep_visites_kpi($m[1]),
            preg_match('#^/visites/equipe/(\d{1,10})$#', $path, $m) === 1 => ep_visites_equipe($m[1]),
            preg_match('#^/visites/outils/(\d{1,10})$#', $path, $m) === 1 => ep_visites_outils($m[1]),
            preg_match('#^/visites/taches/(\d{1,10})$#', $path, $m) === 1 => ep_visites_taches($m[1]),
            preg_match('#^/visites/budget/(\d{1,10})$#', $path, $m) === 1 => ep_visites_budget($m[1]),
            $path === '/marketing/social/regles'   => ep_fb_regles(),
            $path === '/marketing/social/posts'                => ep_fb_posts(),
            $path === '/marketing/brand-guard/checks'  => ep_bg_checks(),
            $path === '/marketing/brand-guard/rules'   => ep_bg_rules(),
            $path === '/marketing/brand-guard/pages'   => ep_bg_pages(),
            $path === '/marketing/brand-guard/stats'   => ep_bg_stats(),
            $path === '/marketing/brand-guard/cron'    => ep_bg_cron(),
            // MétaDonnée : les formulaires Meta et Instagram vers l'ERP du franchisé (src/metadonnee.php).
            $path === '/metadonnee'                    => ep_md(),
            $path === '/metadonnee/leads'              => ep_md_leads(),
            $path === '/metadonnee/cron'               => ep_md_cron(),
            (bool) preg_match('#^/metadonnee/leads/(\d+)$#', $path, $mdl) => ep_md_lead((int) $mdl[1]),
            default                                    => notFound(),
        };
    }

    // --- écritures
    if ($method === 'POST' && $path === '/journal') { return wr_journal(); }
    if ($method === 'POST' && $path === '/stores/budget-note') { return wr_budget_note(); }
    if ($method === 'POST' && $path === '/exploitation/note') { return wr_note_jour(); }
    if ($method === 'POST' && $path === '/tresorerie/plan') { return wr_tresorerie_plan(); }
    if ($method === 'POST' && $path === '/exploitation/frais/tva') { return wr_exploitation_frais_tva(); }
    if ($method === 'POST' && $path === '/exploitation/frais/ajout') { return wr_exploitation_frais_ajout(); }
    if ($method === 'POST' && $path === '/exploitation/frais/annuler') { return wr_exploitation_frais_annuler(); }
    // Les lignes du mois, comme au panel TF Buddy (04/12/2026, audit de reprise F) : le compte du magasin seul, et le bon.
    if ($method === 'POST' && $path === '/exploitation/frais/modifier') { return wr_exploitation_frais_modifier(); }
    if ($method === 'POST' && $path === '/exploitation/frais/supprimer') { return wr_exploitation_frais_supprimer(); }
    if ($method === 'POST' && $path === '/exploitation/frais/copier') { return wr_exploitation_frais_copier(); }
    if ($method === 'POST' && $path === '/exploitation/frais/poste') { return wr_exploitation_frais_poste(); }   // un poste de la structure de marque (05/12/2026)
    if ($method === 'POST' && $path === '/analyse/produits/prix') { return wr_analyse_produit_prix(); }
    if ($method === 'POST' && $path === '/production/plan/params') { return wr_production_params(); }
    if ($method === 'POST' && $path === '/production/plan/fait') { return wr_production_fait(); }
    if ($method === 'POST' && $path === '/production/flux/params') { return wr_production_flux_params(); }
    if ($method === 'POST' && $path === '/production/flux/valider') { return wr_production_flux_valider(); }
    if ($method === 'POST' && $path === '/production/flux/cloture') { return wr_production_flux_cloture(); }
    if ($method === 'POST' && $path === '/production/flux/fours') { return wr_production_flux_fours(); }
    if ($method === 'POST' && $path === '/production/flux/heure-max') { return wr_production_flux_heure_max(); }
    if ($method === 'POST' && $path === '/production/flux/vie') { return wr_production_flux_vie(); }
    if ($method === 'POST' && $path === '/production/flux/fours/simuler') { return wr_production_flux_fours_simuler(); }
    if ($method === 'POST' && $path === '/exploitation/ponderation-jours') { return wr_ponderation_jours(); }
    if ($method === 'POST' && $path === '/exploitation/promos-magasin') { return wr_promos_magasin(); }
    if ($method === 'DELETE' && $path === '/exploitation/promos-magasin') { return wr_promos_magasin_retirer(); }
    if ($method === 'POST' && $path === '/exploitation/promos-magasin/bon') { return wr_promos_magasin_bon(); }
    if ($method === 'POST' && $path === '/exploitation/offres-client') { return wr_offres_client(); }
    if ($method === 'POST' && $path === '/plan/engagement') { return wr_plan_engagement(); }
    if ($method === 'POST' && $path === '/plan/action') { return wr_plan_action(); }
    if ($method === 'POST' && $path === '/plan/trimestre') { return wr_plan_trimestre(); }
    if ($method === 'POST' && $path === '/plan/revue') { return wr_plan_revue(); }
    if ($method === 'POST' && $path === '/kpi-table') { return wr_kpi_table(); }
    if ($method === 'POST' && $path === '/kpi-table/fiche') { return wr_kpi_fiche(); }
    if ($method === 'POST' && $path === '/kpi-table/collecte') { return wr_kpi_collecte(); }
    if ($method === 'POST' && $path === '/pwa/tasks/releve') { return wr_taches_releve(); }
    if ($method === 'POST' && $path === '/pwa/tasks/releve-fenetre') { return wr_taches_releve_fenetre(); }
    if ($method === 'POST' && $path === '/planning/sync') { return wr_planning_sync(); }
    if ($method === 'POST' && $path === '/ventes/lignes-moisson') { return wr_pv_lignes_moisson(); }
    if ($method === 'POST' && $path === '/ventes/stats-moisson') { return wr_stats_ventes_moisson(); }
    if ($method === 'POST' && $path === '/historique/ventes/moisson') { return wr_historique_moisson(); }
    if ($method === 'POST' && $path === '/ventes/crois-moisson') { return wr_pv_crois_moisson(); }
    if ($method === 'PUT' && preg_match('#^/products/([\w.-]+)/revue$#', $path, $m)) { return wr_prod_revue($m[1]); }
    if ($method === 'POST' && $path === '/products/arbitrage.pdf') { return wr_prod_arbitrage_pdf(); }
    if ($method === 'POST' && $path === '/products/categorie.pdf') { return wr_prod_categorie_pdf(); }
    if ($method === 'POST' && $path === '/products/pareto.pdf') { return wr_prod_pareto_pdf(); }
    if ($method === 'POST' && $path === '/pwa/tasks/validate') { return wr_pwa_task_validate(); }
    if ($method === 'POST' && $path === '/pwa/tasks/review') { return wr_pwa_task_review(); }
    if ($method === 'PUT'  && $path === '/pwa/tasks/annotation') { return wr_pwa_annotation(); }
    if ($method === 'PUT'  && $path === '/pwa/compte') { return wr_pwa_compte(); }
    if ($method === 'POST' && $path === '/pwa/compte/test') { return wr_pwa_compte_test(); }
    if ($method === 'PUT'  && $path === '/erp/compte') { return wr_erp_compte(); }
    if ($method === 'POST' && $path === '/erp/compte/test') { return wr_erp_compte_test(); }
    if ($method === 'PUT' && $path === '/centrale/fournisseur-pct') { return wr_ca_fournisseur_pct(); }
    if ($method === 'POST' && $path === '/projects') { return wr_project_create(); }
    if ($method === 'POST' && preg_match('#^/connecteurs/([\w-]+)/test$#', $path, $m)) { return wr_connecteur_test($m[1]); }
    if ($method === 'POST' && $path === '/push/abonnements') { return wr_push_abonnement(); }
    // Module Formation : les écritures dans le référentiel RH du panel, toutes relues après coup.
    if ($method === 'POST' && preg_match('#^/formation/niveau/(\d+)/competences$#', $path, $m)) { return wr_formation_niveau_ajouter((int) $m[1]); }
    if ($method === 'DELETE' && preg_match('#^/formation/niveau/(\d+)/competences/(\d+)$#', $path, $m)) { return wr_formation_niveau_retirer((int) $m[1], (int) $m[2]); }
    if ($method === 'POST' && preg_match('#^/formation/competence/(\d+)/liens$#', $path, $m)) { return wr_formation_lien_ajouter((int) $m[1]); }
    if ($method === 'DELETE' && preg_match('#^/formation/competence/(\d+)/liens/(formation|procedure|ressource)/(\d+)$#', $path, $m)) { return wr_formation_lien_retirer((int) $m[1], $m[2], (int) $m[3]); }
    if ($method === 'POST' && $path === '/formation/competences') { return wr_formation_competence_creer(); }
    if ($method === 'POST' && $path === '/formation/postes') { return wr_formation_poste_creer(); }
    if ($method === 'PATCH' && preg_match('#^/formation/manuel/procedure/(\d{1,9})$#', $path, $m)) { return wr_formation_manuel_procedure((int) $m[1]); }
    if ($method === 'PATCH' && preg_match('#^/formation/manuel/formation/(FO-\d{1,3})$#', $path, $m)) { return wr_formation_manuel_formation($m[1]); }
    if ($method === 'PATCH' && preg_match('#^/formation/competences/(\d+)$#', $path, $m)) { return wr_formation_competence_modifier((int) $m[1]); }
    if ($method === 'DELETE' && preg_match('#^/formation/competences/(\d+)$#', $path, $m)) { return wr_formation_competence_supprimer((int) $m[1]); }
    if ($method === 'DELETE' && $path === '/push/abonnements') { return wr_push_desabonnement(); }
    if ($method === 'POST' && $path === '/push/essai') { return wr_push_essai(); }
    if ($method === 'DELETE' && preg_match('#^/projects/([\w-]+)$#', $path, $m)) { return wr_project_delete($m[1]); }
    if ($method === 'PATCH' && preg_match('#^/projects/([\w-]+)$#', $path, $m)) { return wr_project_patch($m[1]); }
    if ($method === 'POST' && preg_match('#^/projects/([\w-]+)/tasks$#', $path, $m)) { return wr_task_create($m[1]); }
    if ($method === 'PATCH' && preg_match('#^/projects/([\w-]+)/tasks/([\w-]+)$#', $path, $m)) { return wr_task_patch($m[1], $m[2]); }
    if ($method === 'DELETE' && preg_match('#^/projects/([\w-]+)/tasks/([\w-]+)$#', $path, $m)) { return wr_task_delete($m[1], $m[2]); }
    if ($method === 'PATCH' && preg_match('#^/projects/([\w-]+)/milestones/(\d+)$#', $path, $m)) { return wr_milestone_patch($m[1], (int) $m[2]); }
    if ($method === 'POST' && preg_match('#^/tasks/([\w-]+)/reminder$#', $path, $m)) { return wr_task_reminder($m[1]); }
    if ($method === 'PATCH' && preg_match('#^/task-issues/(\d+)$#', $path, $m)) { return wr_task_issue_patch($m[1]); }
    if ($method === 'PUT' && preg_match('#^/stores/([\w-]+)/budget$#', $path, $m)) { return wr_budget_put($m[1]); }
    if ($method === 'PUT' && preg_match('#^/stores/([\w-]+)/charges$#', $path, $m)) { return wr_shop_charges($m[1]); }
    // La variation par mois seule : sert à pousser une courbe d'un magasin aux
    // autres sans toucher à leur budget ni au reste de leur étude.
    if ($method === 'PUT' && preg_match('#^/stores/([\w-]+)/saisonnalite$#', $path, $m)) { return wr_shop_saisonnalite($m[1]); }
    // Budget × Campagnes : l'objectif de CA d'une campagne, magasin par magasin.
    if ($method === 'PUT' && preg_match('#^/marketing/campagnes/(\d+)/objectifs$#', $path, $m)) { return wr_campagne_objectifs((int) $m[1]); }
    if ($method === 'PUT' && preg_match('#^/marketing/campagnes/(\d+)/produits$#', $path, $m)) { return wr_objectifs_produits((int) $m[1]); }
    if ($method === 'POST' && $path === '/promo/mecaniques') { return wr_promo_mecanique(null); }
    if ($method === 'POST' && $path === '/scoring/envoyer') { return wr_scoring_envoyer(); }
    if ($method === 'PUT' && $path === '/promo/mecaniques/ordre') { return wr_promo_mecaniques_ordre(); }
    if ($method === 'PUT' && preg_match('#^/promo/mecaniques/(\d+)$#', $path, $m)) { return wr_promo_mecanique((int) $m[1]); }
    if ($method === 'POST' && preg_match('#^/promo/mecaniques/(\d+)/dupliquer$#', $path, $m)) { return wr_promo_mecanique_dupliquer((int) $m[1]); }
    if ($method === 'DELETE' && preg_match('#^/promo/mecaniques/(\d+)$#', $path, $m)) { return wr_promo_mecanique_suppr((int) $m[1]); }
    if ($method === 'POST' && $path === '/promo') { return wr_promo_post(); }
    if ($method === 'PUT' && preg_match('#^/promo/(\d+)$#', $path, $m)) { return wr_promo_put((int) $m[1]); }
    if ($method === 'DELETE' && preg_match('#^/promo/(\d+)$#', $path, $m)) { return wr_promo_suppr((int) $m[1]); }
    if ($method === 'PUT' && preg_match('#^/marketing/mesure/(\d+)$#', $path, $m)) { return wr_mesure_param((int) $m[1]); }
    if ($method === 'PUT' && preg_match('#^/marketing/mesure/(\d+)/releve$#', $path, $m)) { return wr_mesure_releve((int) $m[1]); }
    if ($method === 'POST' && preg_match('#^/marketing/mesure/(\d+)/gel$#', $path, $m)) { return wr_mesure_gel((int) $m[1]); }
    if ($method === 'POST' && $path === '/ecrans/vue') { return wr_ecran_vue(); }
    if ($method === 'POST' && $path === '/ecrans/rail') { return wr_ecran_rail(); }
    if ($method === 'POST' && $path === '/actions/usage') { return wr_action_usage(); }
    if ($method === 'PUT' && preg_match('#^/production/fin/([\w-]+)$#', $path, $m)) { return wr_prod_fin($m[1]); }
    // Retirer une référence du catalogue : le SEUL geste du cockpit sur une
    // table du panel, et il ne touche qu'un booléen — jamais une suppression.
    if ($method === 'POST' && $path === '/produits/actif') { return wr_prod_actif(); }
    // Structure de gamme : règles et décisions, retrait des références sous le seuil (garde-fou recalculé
    // côté serveur), assortiment obligatoire aligné sur la structure.
    if ($method === 'PUT' && $path === '/produits/structure') { return wr_produits_structure(); }
    if ($method === 'POST' && $path === '/produits/structure/desactiver') { return wr_produits_structure_desactiver(); }
    if ($method === 'POST' && $path === '/produits/structure/appliquer') { return wr_produits_structure_appliquer(); }
    if ($method === 'POST' && $path === '/ventes/sim') { return wr_ventes_sim(); }
    if ($method === 'POST' && $path === '/ventes/record') { return wr_ventes_record(); }
    if ($method === 'POST' && $path === '/ventes/envoi-test') { return wr_ventes_envoi_test(); }
    if ($method === 'POST' && $path === '/ventes/primes') { return wr_ventes_primes(); }
    if ($method === 'POST' && $path === '/ventes/cross-target') { return wr_ventes_cross_target(); }
    if ($method === 'POST' && $path === '/ventes/cross-primes') { return wr_ventes_cross_primes(); }
    if ($method === 'POST' && $path === '/ventes/cross-paliers') { return wr_ventes_cross_paliers(); }
    if ($method === 'POST' && $path === '/ventes/primes-montants') { return wr_ventes_primes_montants(); }
    if ($method === 'POST' && $path === '/ventes/croisees') { return wr_croisees(); }
    if ($method === 'POST' && $path === '/ventes/primes-app') { return wr_primes_app(); }
    if ($method === 'POST' && $path === '/ventes/primes-icone') { return wr_primes_icone(); }
    if ($method === 'POST' && $path === '/ventes/primes-fiches/envoyer') { return wr_primes_fiches_envoyer(); }
    if ($method === 'POST' && $path === '/ventes/grands-prix') { return wr_grands_prix(); }
    if ($method === 'POST' && $path === '/ventes/grands-prix/retirer') { return wr_grands_prix_retirer(); }
    if ($method === 'POST' && $path === '/croisements/combo') { return wr_croisement_combo(); }
    if ($method === 'PATCH' && preg_match('#^/croisements/combo/(\d+)$#', $path, $m)) { return wr_croisement_combo_patch((int) $m[1]); }
    if ($method === 'DELETE' && preg_match('#^/croisements/combo/(\d+)$#', $path, $m)) { return wr_croisement_combo_suppr((int) $m[1]); }
    if ($method === 'POST' && $path === '/consultants/note') { return wr_consultant_note(); }
    if ($method === 'POST' && $path === '/fournisseurs/reclamation') { return wr_reclamation_creer(); }
    if ($method === 'POST' && $path === '/fournisseurs/reclamation/annexes') { return wr_reclamation_annexes(); }
    if ($method === 'POST' && $path === '/equipe/remarques') { return wr_equipe_remarque_creer(); }
    if ($method === 'POST' && $path === '/fournisseurs/matiere-code') { return wr_matiere_code(); }
    // --- campagnes marketing (tables mar_*, reprises du module supprimé)
    if ($method === 'POST' && $path === '/marketing/campagne') { return wr_mkt_campagne(null); }
    if ($method === 'PATCH' && preg_match('#^/marketing/campagne/(\d+)$#', $path, $m)) { return wr_mkt_campagne((int) $m[1]); }
    if ($method === 'DELETE' && preg_match('#^/marketing/campagne/(\d+)$#', $path, $m)) { return wr_mkt_campagne_suppr((int) $m[1]); }
    if ($method === 'PUT' && $path === '/marketing/types/ordre') { return wr_mkt_types_ordre(); }
    // --- référentiel des KPI (catalogue + seuils, éditable au formulaire)
    if ($method === 'POST' && $path === '/kpi-defs') { return wr_kpi(); }
    if ($method === 'PUT' && preg_match('#^/kpi-defs/(\d+)$#', $path, $m)) { return wr_kpi_patch((int) $m[1]); }
    if ($method === 'DELETE' && preg_match('#^/kpi-defs/(\d+)$#', $path, $m)) { return wr_kpi_suppr((int) $m[1]); }
    // --- cadence dynamique des contrôles (règles + plan calculé)
    if ($method === 'PUT' && $path === '/cadence') { return wr_cadence(); }
    if ($method === 'POST' && $path === '/cadence/plan') { return wr_cadence_plan(); }
    // --- machine d'envoi SMTP (identifiants côté serveur uniquement)
    if ($method === 'PUT' && $path === '/parametres/smtp') { return wr_smtp(); }
    if ($method === 'POST' && $path === '/parametres/smtp/test') { return wr_smtp_test(); }
    if ($method === 'POST' && $path === '/centrale/commandes/mail/test') { return wr_ca_mail_test(); }
    if ($method === 'PUT' && $path === '/centrale/fournisseurs/mail') { return wr_ca_fournisseur_mail(); }
    if ($method === 'POST' && $path === '/centrale/commandes/mail/classer') { return wr_ca_mail_classer(); }
    if ($method === 'POST' && $path === '/centrale/commandes/relance-franchise') { return wr_ca_relance_franchise(); }
    if ($method === 'POST' && $path === '/centrale/commandes/mail/envoyer') { return wr_ca_mail_envoyer(); }
    if ($method === 'POST' && $path === '/centrale/achats/relance') { return wr_ca_relance(); }
    // --- générateur de rapports (par levier, à seuils) + compositeur
    if ($method === 'POST' && $path === '/rapports/suspension') { return wr_rapports_suspension(); }
    if ($method === 'POST' && $path === '/rapports') { return wr_rapport_creer(); }
    if ($method === 'POST' && $path === '/rapports/apercu') { return wr_rapport_apercu(); }
    if ($method === 'PUT' && preg_match('#^/rapports/(\d+)$#', $path, $m)) { return wr_rapport_patch((int) $m[1]); }
    if ($method === 'DELETE' && preg_match('#^/rapports/(\d+)$#', $path, $m)) { return wr_rapport_suppr((int) $m[1]); }
    if ($method === 'POST' && preg_match('#^/rapports/(\d+)/generer$#', $path, $m)) { return wr_rapport_generer((int) $m[1]); }
    if ($method === 'POST' && preg_match('#^/rapports/(\d+)/envoyer$#', $path, $m)) { return wr_rapport_envoyer((int) $m[1]); }
    // --- dossiers déposés dans docs/dossiers/ : envoi en pièces jointes (SMTP du cockpit)
    if ($method === 'POST' && $path === '/dossiers/fichiers/envoyer') { return wr_dossiers_envoyer(); }
    // Les documents d'un franchisé (22/10/2026) : dépôt en multipart, retrait.
    if ($method === 'POST' && $path === '/franchises/documents') { return wr_franchises_documents(); }
    // Le CA net d'un mois, tous les magasins, par e-mail (22/10/2026).
    if ($method === 'POST' && $path === '/rapports/ca-net/envoyer') { return wr_rapports_ca_net_envoyer(); }
    if ($method === 'PATCH' && $path === '/franchises/documents') { return wr_franchises_document_maj(); }
    if ($method === 'POST' && $path === '/coffre/magasin/document') { return wr_coffre_document(); }
    if ($method === 'POST' && $path === '/coffre/magasin/dates') { return wr_coffre_dates(); }
    if ($method === 'POST' && $path === '/coffre/magasin/piece') { return wr_coffre_piece(); }
    if ($method === 'DELETE' && $path === '/coffre/magasin/dates') { return wr_coffre_date_suppr(); }
    if ($method === 'POST' && $path === '/coffre/magasin/assistant') { return wr_coffre_assistant(); }
    if ($method === 'DELETE' && $path === '/franchises/documents') { return wr_franchises_document_suppr(); }
    if ($method === 'POST' && $path === '/franchises/documents/mail-materiel') { return wr_franchises_mail_materiel(); }
    // Recettes à corriger : corriger d'ici, annuler, les adresses du panel (13/11/2026, src/verification_correction.php).
    // Un compte ADMINISTRATEUR du panel (14/11/2026) : connecté par la personne dans le formulaire du prix ou dans le cadre
    // des tâches (POST /task/connexion), son jeton voyage dans l'en-tête X-Panel-Jeton, le temps de la requête — jamais gardé.
    if ($method === 'POST' && in_array($path, ['/verification/recettes/corriger', '/verification/recettes/matiere', '/verification/recettes/references', '/verification/recettes/pertes-lignes', '/produits/parametrage', '/verification/recettes/reception', '/produits/categories-sections'], true)) {
        $jAdmin = trim((string) ($_SERVER['HTTP_X_PANEL_JETON'] ?? ''));
        if ($jAdmin !== '' && preg_match('/^[\w.\-]{20,4000}$/', $jAdmin)) { PanelApi::$jetonImpose = $jAdmin; }
        // Ou le compte administrateur du cockpit lui-même (Paramètres › ERP, src/erp_api.php) : {compte: "admin"}.
        if (PanelApi::$jetonImpose === null && (body()['compte'] ?? '') === 'admin') {
            $tAdmin = ErpApi::jetonSonde();
            if ($tAdmin === null) { return ['ok' => false, 'error' => 'Le compte administrateur du cockpit (Paramètres › ERP) ne se connecte pas : ' . (ErpApi::$lastError ?? 'pas de réponse')]; }
            PanelApi::$jetonImpose = $tAdmin;
        }
    }
    if ($method === 'POST' && $path === '/verification/recettes/corriger') { return wr_verification_corriger(); }
    if ($method === 'POST' && $path === '/verification/recettes/reception') { return wr_verification_reception(); }
    if ($method === 'POST' && $path === '/verification/recettes/annuler') { return wr_verification_annuler(); }
    if ($method === 'POST' && $path === '/verification/recettes/matiere') { return wr_verification_matiere(); }
    if ($method === 'POST' && $path === '/verification/recettes/references') { return wr_verification_references(); }
    if ($method === 'POST' && $path === '/verification/recettes/pertes-lignes') { return wr_verification_pertes_lignes(); }
    if ($method === 'POST' && $path === '/produits/parametrage') { return wr_produits_parametrage(); }
    if ($method === 'POST' && $path === '/produits/categories-sections') { return wr_produits_categories_sections(); }
    if ($method === 'POST' && $path === '/helpdesk/magasin') { return wr_helpdesk_magasin(); }
    if ($method === 'POST' && $path === '/helpdesk/taches') { return wr_helpdesk_tache(); }   // une tâche du bureau (18/12/2026)
    if ($method === 'PUT' && $path === '/helpdesk/sms') { return wr_helpdesk_sms(); }
    if ($method === 'POST' && $path === '/helpdesk/sms/essai') { return wr_helpdesk_sms_essai(); }
    if ($method === 'POST' && preg_match('#^/helpdesk/demandes/(\d+)/(repondre|statut|consultant|visite|delai|relances|origine)$#', $path, $m)) {
        return match ($m[2]) { 'repondre' => wr_helpdesk_repondre((int) $m[1]), 'statut' => wr_helpdesk_statut((int) $m[1]), 'consultant' => wr_helpdesk_consultant((int) $m[1]),
            'delai' => wr_helpdesk_delai((int) $m[1]), 'relances' => wr_helpdesk_relances((int) $m[1]),
            'origine' => wr_helpdesk_origine((int) $m[1]), default => wr_helpdesk_visite((int) $m[1]) };
    }
    if ($method === 'POST' && preg_match('#^/helpdesk/missions/(\d+)$#', $path, $m)) { return wr_helpdesk_mission((int) $m[1]); }
    if ($method === 'PUT' && $path === '/verification/recettes/liens') { return wr_verification_liens(); }
    if ($method === 'POST' && $path === '/marketing/avis/sync') { return wr_reputation_sync(); }
    if ($method === 'POST' && $path === '/visibilite/sync') { return wr_visibilite_sync(); }
    if ($method === 'PUT' && preg_match('#^/marketing/avis/([\w-]+)/fiche$#', $path, $m)) { return wr_reputation_fiche($m[1]); }
    if ($method === 'PUT' && $path === '/parametres/google-cle') { return wr_google_compte(); }
    if ($method === 'POST' && preg_match('#^/marketing/campagne/(\d+)/note$#', $path, $m)) { return wr_mkt_brief_envoyer((int) $m[1]); }
    if ($method === 'PUT' && $path === '/marketing/note-config') { return wr_mkt_brief_config(); }
    if ($method === 'POST' && $path === '/marketing/agence') { return wr_mkt_agence(null); }
    if ($method === 'PATCH' && preg_match('#^/marketing/agence/(\d+)$#', $path, $m)) { return wr_mkt_agence((int) $m[1]); }
    if ($method === 'DELETE' && preg_match('#^/marketing/agence/(\d+)$#', $path, $m)) { return wr_mkt_agence_suppr((int) $m[1]); }
    if ($method === 'POST' && preg_match('#^/marketing/campagne/(\d+)/annexe$#', $path, $m)) { return wr_mkt_annexe((int) $m[1]); }
    if ($method === 'PATCH' && preg_match('#^/marketing/annexe/(\d+)$#', $path, $m)) { return wr_mkt_annexe_maj((int) $m[1]); }
    if ($method === 'DELETE' && preg_match('#^/marketing/annexe/(\d+)$#', $path, $m)) { return wr_mkt_annexe_suppr((int) $m[1]); }
    if ($method === 'DELETE' && preg_match('#^/marketing/annexe-type/(\d+)$#', $path, $m)) { return wr_mkt_annexe_type_suppr((int) $m[1]); }
    if ($method === 'PUT' && preg_match('#^/marketing/campagne/(\d+)/note-mot$#', $path, $m)) { return wr_mkt_brief_mot((int) $m[1]); }
    if ($method === 'POST' && $path === '/marketing/type') { return wr_mkt_type(null); }
    if ($method === 'PATCH' && preg_match('#^/marketing/type/(\d+)$#', $path, $m)) { return wr_mkt_type((int) $m[1]); }
    if ($method === 'DELETE' && preg_match('#^/marketing/type/(\d+)$#', $path, $m)) { return wr_mkt_type_suppr((int) $m[1]); }
    if ($method === 'POST' && $path === '/admin/marketing-nettoyage') { return wr_mar_nettoyage(); }
    if ($method === 'POST' && $path === '/admin/marketing-restaure') { return wr_mar_restaure(); }
    if ($method === 'POST' && $path === '/admin/erp-token') { return wr_erp_token(); }
    if ($method === 'PUT' && preg_match('#^/production/produit/([\w-]+)$#', $path, $m)) { return wr_prod_produit($m[1]); }
    // L'obligatoire seul (toute l'année ou pendant une saison), sans réécrire la fiche de production.
    if ($method === 'PUT' && preg_match('#^/production/obligatoire/([\w-]+)$#', $path, $m)) { return wr_prod_obligatoire($m[1]); }
    // --- planogramme standard : un plan pour le réseau, un produit par emplacement, l'histoire gardée
    if ($method === 'PUT' && $path === '/planogramme/standard/emplacement') { return wr_plano_std_emplacement(); }
    // La proposition d'après les ventes moyennes, appliquée aux emplacements choisis.
    if ($method === 'POST' && $path === '/planogramme/standard/proposition') { return wr_plano_std_proposition(); }
    if ($method === 'POST' && $path === '/planogramme/standard/photo') { return wr_plano_std_photo(); }
    // Les photos du panel qui manquent à la tablette des vendeuses, 24 par appel, et leurs vignettes.
    if ($method === 'POST' && $path === '/tablette/photos') { return wr_tablette_photos(); }
    // Une remarque de client saisie au comptoir (envoyée par la tablette), puis « traitée » à l'écran du BO.
    if ($method === 'POST' && $path === '/tablette/remarques') { return wr_tablette_remarque_creer(); }
    if ($method === 'PATCH' && preg_match('#^/tablette/remarques/([\w-]{1,64})$#', $path, $m)) { return wr_tablette_remarque_traiter($m[1]); }
    if ($method === 'PUT' && $path === '/planogramme/standard/zone') { return wr_plano_std_zone(); }
    if ($method === 'POST' && $path === '/planogramme/standard/vider') { return wr_plano_std_vider(); }
    if ($method === 'POST' && ($path === '/planogramme/standard/montage' || $path === '/planogramme/montage')) { return wr_plano_std_montage(); }
    // La photo type d'un rayon : le comptoir tel qu'il doit être, en face de la photo rendue.
    if ($method === 'PUT' && $path === '/rayons/photos') { return wr_rayons_photos_put(); }
    // --- fonds & redevances : le cockpit ÉCRIT dans le module marketing, qui
    //     reste le seul tenant du grand livre. Aucune écriture locale.
    if ($method === 'POST' && $path === '/fonds/mouvement') { return wr_fonds_mouvement(null); }
    if ($method === 'PATCH' && preg_match('#^/fonds/mouvement/(\d+)$#', $path, $m)) { return wr_fonds_mouvement((int) $m[1]); }
    if ($method === 'DELETE' && preg_match('#^/fonds/mouvement/(\d+)$#', $path, $m)) { return wr_fonds_mouvement_suppr((int) $m[1]); }
    if ($method === 'POST' && $path === '/fonds/recurrence') { return wr_fonds_recurrence(); }
    if ($method === 'DELETE' && preg_match('#^/fonds/recurrence/(\d+)$#', $path, $m)) { return wr_fonds_recurrence_suppr((int) $m[1]); }
    if ($method === 'PUT' && $path === '/fonds/royalties') { return wr_fonds_royalties(); }
    if ($method === 'POST' && $path === '/fonds/royalties/generer') { return wr_fonds_royalties_generer(); }
    if ($method === 'PUT'  && $path === '/ia/compte') { return wr_ia_compte(); }
    if ($method === 'POST' && $path === '/ia/proposer') { return wr_ia_proposer(); }
    if ($method === 'POST' && $path === '/ia/lecons') { return wr_ia_lecons(); }
    if ($method === 'POST' && $path === '/ia/modeles') { return wr_ia_modeles(); }
    if ($method === 'PUT'  && $path === '/ia/consigne-generale') { return wr_ia_consigne_generale(); }
    if ($method === 'POST' && $path === '/ia/analyser') { return wr_ia_analyser(); }
    if ($method === 'POST' && $path === '/ia/guides') { return wr_ia_guide_creer(); }
    if ($method === 'PUT'  && preg_match('#^/ia/guides/(\d+)$#', $path, $m)) { return wr_ia_guide_modifier((int) $m[1]); }
    if ($method === 'DELETE' && preg_match('#^/ia/guides/(\d+)$#', $path, $m)) { return wr_ia_guide_retirer((int) $m[1]); }
    if ($method === 'PUT'  && $path === '/ia/controles/auto') { return wr_ia_controles_auto(); }
    if ($method === 'POST' && $path === '/ia/controles/auto/lancer') { return wr_ia_controles_auto_lancer(); }
    if ($method === 'POST' && $path === '/budget/charges/crm') { return wr_budget_crm(); }
    if ($method === 'PUT' && preg_match('#^/parametres/([\w.-]+)$#', $path, $m)) { return wr_param_put($m[1]); }
    // --- newsletter & campagnes (mode test : aucun envoi ne part)
    // --- fidélité : les règles du programme, publiées en un envoi
    if ($method === 'POST' && $path === '/fidelite/regles') { return wr_fidelite_regles_post(); }
    if ($method === 'POST' && $path === '/fidelite/profils') { return wr_fidelite_profils_post(); }
    if ($method === 'POST' && $path === '/assistant/magasin') { return wr_assistant_magasin(); }
    if ($method === 'POST' && $path === '/assistant/magasin/transmettre') { return wr_assistant_transmettre(); }
    // Le community manager prépare et programme des posts, sur place (09/12/2026, src/assistant_posts.php) : relais vers le Marketing.
    if ($method === 'POST' && $path === '/assistant/magasin/posts/propositions') { return wr_assistant_posts_propositions(); }
    if ($method === 'POST' && $path === '/assistant/magasin/posts/programmer') { return wr_assistant_posts_programmer(); }
    if ($method === 'POST' && $path === '/assistant/magasin/posts/prets') { return wr_assistant_posts_prets(); }
    if ($method === 'POST' && $path === '/assistant/magasin/posts/mois') { return wr_assistant_posts_mois(); }
    if ($method === 'POST' && $path === '/assistant/magasin/posts/apercu') { return wr_assistant_posts_apercu(); }
    if ($method === 'POST' && $path === '/assistant/magasin/posts/briefs') { return wr_assistant_posts_briefs(); }   // enregistrer ou supprimer un modèle de brief du magasin (10/12/2026)
    if ($method === 'POST' && $path === '/assistant/magasin/voix') { return wr_assistant_voix(); }
    if ($method === 'POST' && $path === '/assistant/magasin/affiche') { return wr_assistant_affiche(); }   // le community manager compose une affiche, par Troop (10/12/2026)
    if ($method === 'POST' && $path === '/assistant/magasin/affiche/post') { return wr_assistant_affiche_post(); }   // « En faire un post » : Troop décline l'affiche en 4:5 et écrit trois textes (10/12/2026)
    if ($method === 'POST' && $path === '/assistant/magasin/affiche/programmer') { return wr_assistant_affiche_programmer(); }   // … et le clic du franchisé la programme, par le Marketing
    if ($method === 'POST' && $path === '/assistant/magasin/film') { return wr_assistant_film(); }   // le film au trait du magasin : composé par Troop, rendu par la régie (01/01/2027)
    if ($method === 'POST' && $path === '/assistant/magasin/film/story') { return wr_assistant_film_story(); }   // … et le clic du franchisé l'envoie au réseau, qui valide chaque post
    if ($method === 'POST' && $path === '/assistant/magasin/annonce') { return wr_assistant_annonce(); }   // le message du magasin : cadre lu au Marketing, écrit par Troop, relu par la charte du réseau (16/12/2026)
    if ($method === 'POST' && $path === '/assistant/magasin/annonce/programmer') { return wr_assistant_annonce_programmer(); }   // … et le clic du franchisé le programme, par le Marketing
    if ($method === 'POST' && $path === '/assistant/magasin/annonce/texte') { return wr_assistant_annonce_texte(); }   // Mon texte : le texte du gérant, corrigé par Trooper en trois versions (17/12/2026)
    if ($method === 'POST' && $path === '/assistant/magasin/annonce/texte/choisir') { return wr_assistant_annonce_texte_choisir(); }   // … la version qui part, relue par la charte du réseau
    if ($method === 'POST' && $path === '/assistant/magasin/ecoute') { return wr_assistant_ecoute(); }
    if ($method === 'POST' && $path === '/assistant/coachs') { return wr_assistant_coachs(); }
    if ($method === 'POST' && $path === '/marketing/newsletter/campagnes') { return wr_newsletter_campagne_post(); }
    if ($method === 'DELETE' && preg_match('#^/marketing/newsletter/campagnes/(\d+)$#', $path, $m)) { return wr_newsletter_campagne_delete((int) $m[1]); }
    if ($method === 'POST' && $path === '/marketing/newsletter/segments') { return wr_newsletter_segment_post(); }
    if ($method === 'PUT' && preg_match('#^/marketing/newsletter/magasins/(brand|\d{1,10})$#', $path, $m)) { return wr_newsletter_magasin_put($m[1]); }
    if ($method === 'POST' && $path === '/marketing/newsletter/test') { return wr_newsletter_test_post(); }
    if ($method === 'POST' && preg_match('#^/marketing/newsletter/campagnes/(\d+)/envoyer$#', $path, $m)) { return wr_newsletter_campagne_envoyer((int) $m[1]); }
    if ($method === 'POST' && $path === '/marketing/newsletter/contacts/import') { return wr_newsletter_contacts_import(); }
    if ($method === 'DELETE' && preg_match('#^/marketing/newsletter/contacts/lots/([\w.-]{1,40})$#', $path, $m)) { return wr_newsletter_lot_delete($m[1]); }
    if ($method === 'PUT' && $path === '/marketing/newsletter/reglages') { return wr_newsletter_reglages(); }
    if ($method === 'POST' && $path === '/marketing/newsletter/tick') { return wr_newsletter_tick(); }
    if ($method === 'POST' && preg_match('#^/marketing/newsletter/vouchers/([A-Za-z0-9]{4,12})/utiliser$#', $path, $m)) { return wr_newsletter_voucher_utiliser($m[1]); }
    // --- benchmark concurrents (module Benchmark de TFBuddy, src/benchmark.php)
    if ($method === 'POST' && $path === '/benchmarks/verification') { return wr_benchmark_verification(); }
    if ($method === 'POST' && preg_match('#^/benchmarks/(cougnou|galette|top10|tout)/semer$#', $path, $m)) { return wr_benchmark_semer($m[1]); }
    if ($method === 'PUT' && $path === '/benchmarks/reglages') { return wr_benchmark_reglages(); }
    if ($method === 'POST' && $path === '/benchmarks/releve') { return wr_benchmark_releve(); }
    // Benchmark › Import : lire un PDF ou chercher sur internet (IA), rapprocher, encoder ; les zones par code postal.
    if ($method === 'POST' && $path === '/benchmarks/import/pdf') { return wr_bench_import_pdf(); }
    if ($method === 'POST' && $path === '/benchmarks/import/web') { return wr_bench_import_web(); }
    if ($method === 'PUT' && $path === '/benchmarks/import') { return wr_bench_import_maj(); }
    if ($method === 'POST' && $path === '/benchmarks/import/encoder') { return wr_bench_import_encoder(); }
    if ($method === 'DELETE' && preg_match('#^/benchmarks/import/(\d+)$#', $path, $m)) { return wr_bench_import_suppr((int) $m[1]); }
    if ($method === 'PUT' && $path === '/benchmarks/zones') { return wr_bench_zones(); }
    if ($method === 'PUT' && $path === '/prospection/offres') { return wr_prospection_offres_put(); }
    if ($method === 'PUT' && preg_match('#^/prospection/(\d{1,10})$#', $path, $m)) { return wr_prospection_put($m[1]); }
    // --- visites terrain (application consultant, franchisé, admin)
    if ($method === 'POST' && $path === '/visites') { return wr_visites_post(); }
    if ($method === 'PUT' && $path === '/visites/cadre') { return wr_visites_cadre_put(); }
    // Le formulaire d'un type écrit dans TF Buddy (10/12/2026, lot 2 des visites, consultant/src/visites_tfb.php) : siège seul,
    // comme /visites/cadre (hors ACCES_FRANCHISE) ; 409 tant que la porte du lot n'a pas conclu, 404 code inconnu, 422 type
    // dynamique, 424 avec les opérations.
    if ($method === 'PUT' && preg_match('#^/visites/types/([a-z0-9_]{1,20})/formulaire$#', $path, $m)) { return wr_visites_type_formulaire_put($m[1]); }
    // Un contrôle, un par un (10/12/2026, lot 2) : siège seul ; une tâche du magasin ne change que ce que le cockpit garde,
    // une tâche de visite écrit son nom, son néerlandais et sa photo dans TF Buddy avant la base (424 avec les opérations ; 409
    // tant que la porte du lot n'a pas conclu, pour ce qui partirait chez TF Buddy et pour POST).
    if ($method === 'PUT' && preg_match('#^/visites/controles/(\d{1,10})$#', $path, $m)) { return wr_visites_controle_put((int) $m[1]); }
    if ($method === 'POST' && $path === '/visites/controles') { return wr_visites_controle_post(); }
    // Les questions écrites d'un type mises en forme, ou proposées, par Claude (17/12/2026, consultant/src/visites_questions_ia.php) :
    // siège seul ; rien n'est écrit (l'assistant les écrit à sa dernière étape) ; 503 sans clé Anthropic, 502 refus de l'IA.
    if ($method === 'POST' && $path === '/visites/questions-ia') { return wr_visites_questions_ia(); }
    if ($method === 'POST' && $path === '/consultants/taches') { return wr_consultants_tache(); }
    if ($method === 'POST' && $path === '/franchises/meteo') { return wr_franchises_meteo(); }
    if ($method === 'POST' && $path === '/consultants/checklists') { return wr_consultants_checklists(); }
    if ($method === 'PUT' && preg_match('#^/consultants/taches/([\w-]+)$#', $path, $m)) { return wr_consultants_tache_put($m[1]); }
    if ($method === 'PUT' && $path === '/visites/reglages') { return wr_visites_reglages_put(); }
    if ($method === 'POST' && $path === '/visites/tick') { return wr_visites_tick(); }
    // La remise à zéro des visites (19/11/2026) : toutes, sans prévenir personne ; GET compte, POST efface.
    if ($method === 'POST' && $path === '/visites/remise-a-zero') { return wr_visites_remise(); }
    if ($method === 'POST' && $path === '/visites/photos') { return wr_visites_photos_post(); }
    if ($method === 'PUT' && preg_match('#^/visites/photos/([\w-]{1,40})/reperes$#', $path, $m)) { return wr_visites_photo_reperes($m[1]); }
    if ($method === 'PUT' && preg_match('#^/visites/([\w-]{1,40})/points$#', $path, $m)) { return wr_visites_points_put($m[1]); }
    // Le rapport automatique (10/12/2026, lot 3, consultant/src/visites_audio.php) : siège et consultant (hors ACCES_FRANCHISE).
    // L'accord d'enregistrement (422 sans nom ou sans rapport automatique ; rejoué, la première heure reste) ; les tranches
    // d'audio en corps brut, 5 Mo au plus (413), 409 sans accord, une tranche rejouée : 200 sans réécrire ; la fin (segments
    // attendus) ; le fichier exporté d'une visio (multipart `fichier`).
    if ($method === 'POST' && preg_match('#^/visites/([\w-]{1,40})/accord$#', $path, $m)) { return wr_visites_accord($m[1]); }
    if ($method === 'POST' && preg_match('#^/visites/([\w-]{1,40})/audio$#', $path, $m)) { return wr_visites_audio_post($m[1]); }
    if ($method === 'POST' && preg_match('#^/visites/([\w-]{1,40})/audio/fin$#', $path, $m)) { return wr_visites_audio_fin($m[1]); }
    if ($method === 'POST' && preg_match('#^/visites/([\w-]{1,40})/audio/fichier$#', $path, $m)) { return wr_visites_audio_fichier($m[1]); }
    if ($method === 'PUT' && preg_match('#^/visites/([\w-]{1,40})$#', $path, $m)) { return wr_visites_put($m[1]); }
    if ($method === 'DELETE' && preg_match('#^/visites/([\w-]{1,40})$#', $path, $m)) { return wr_visites_delete($m[1]); }
    if ($method === 'PUT' && preg_match('#^/suivi/preparation/([\w-]{1,40})$#', $path, $m)) { return wr_suivi_preparation($m[1]); }
    if ($method === 'PUT' && preg_match('#^/suivi/rapport/([\w-]{1,40})$#', $path, $m)) { return wr_suivi_rapport($m[1]); }
    if ($method === 'POST' && preg_match('#^/suivi/rapport/([\w-]{1,40})/envoyer$#', $path, $m)) { return wr_suivi_rapport_envoyer($m[1]); }
    // La relecture du rapport (18/12/2026, consultant/src/rapport_relecture.php) : les commentaires de la checklist et la note de
    // chaque produit contrôlé, validés avant l'envoi (409 après) ; « Corriger via IA » propose, n'écrit rien.
    if ($method === 'POST' && preg_match('#^/suivi/rapport/([\w-]{1,40})/commentaires$#', $path, $m)) { return wr_suivi_rapport_commentaires($m[1]); }
    if ($method === 'POST' && preg_match('#^/suivi/rapport/([\w-]{1,40})/qualite$#', $path, $m)) { return wr_suivi_rapport_qualite($m[1]); }
    if ($method === 'POST' && preg_match('#^/suivi/rapport/([\w-]{1,40})/corriger$#', $path, $m)) { return wr_suivi_rapport_corriger($m[1]); }
    if ($method === 'POST' && $path === '/suivi/msp') { return wr_suivi_msp(); }
    if ($method === 'PUT' && $path === '/suivi/regles') { return wr_suivi_regles(); }
    if ($method === 'POST' && $path === '/suivi/modeles/apercu') { return wr_suivi_modeles_apercu(); }
    if ($method === 'POST' && $path === '/suivi/modeles/essai') { return wr_suivi_modeles_essai(); }
    if ($method === 'POST' && $path === '/suivi/lien/envoyer') { return wr_suivi_lien_envoyer(); }
    if ($method === 'POST' && $path === '/plans') { return wr_plans_post(); }
    if ($method === 'PUT' && preg_match('#^/plans/([\w-]{1,40})$#', $path, $m)) { return wr_plans_put($m[1]); }
    if ($method === 'POST' && $path === '/msp') { return wr_msp_post(); }
    if ($method === 'DELETE' && preg_match('#^/msp/(\d+)$#', $path, $m)) { return wr_msp_delete((int) $m[1]); }
    if ($method === 'PUT' && preg_match('#^/equipe/(\d{1,10})$#', $path, $m)) { return wr_equipe_put($m[1]); }
    if ($method === 'POST' && $path === '/marketing/social/posts') { return wr_fb_post_create(); }
    // Les réglages du portail, à son adresse : les règles de l'agent et la note Google visée
    // (le même enregistrement que PUT /parametres/{clé}, qui reste valable).
    if ($method === 'PUT' && $path === '/marketing/social/regles') { return wr_param_put('fbControle'); }
    if ($method === 'PUT' && $path === '/marketing/avis/cible') { return wr_param_put('reputationCible'); }
    // La publication (étape 4 du flux) : un post validé part sur Facebook, Instagram, LinkedIn.
    if ($method === 'POST' && preg_match('#^/marketing/social/posts/([\w-]+)/publier$#', $path, $m)) { return wr_social_publier($m[1]); }
    if ($method === 'DELETE' && preg_match('#^/marketing/social/posts/([\w-]+)/publier$#', $path, $m)) { return wr_social_annuler($m[1]); }
    if ($method === 'PUT' && $path === '/marketing/publication/reglages') { return wr_social_reglages(); }
    if ($method === 'POST' && $path === '/marketing/publication/tester') { return wr_social_tester(); }
    if ($method === 'POST' && $path === '/marketing/publication/media') { return wr_social_media(); }
    if ($method === 'POST' && $path === '/marketing/brand-guard/checks') { return wr_bg_check(); }
    if ($method === 'PUT' && $path === '/marketing/brand-guard/rules') { return wr_bg_rules_put(); }
    if ($method === 'PUT' && $path === '/marketing/brand-guard/pages') { return wr_bg_pages_put(); }
    // --- MétaDonnée (formulaires Meta → ERP du franchisé, suivi, SMS)
    if ($method === 'POST' && $path === '/metadonnee/formulaires/relire') { return wr_md_formulaires_relire(); }
    if ($method === 'PUT' && preg_match('#^/metadonnee/formulaires/(\d{1,30})$#', $path, $m)) { return wr_md_formulaire_put($m[1]); }
    if ($method === 'POST' && preg_match('#^/metadonnee/formulaires/(\d{1,30})/rattrapage$#', $path, $m)) { return wr_md_formulaire_rattrapage($m[1]); }
    if ($method === 'POST' && $path === '/metadonnee/apercu') { return wr_md_apercu(); }
    if ($method === 'PUT' && preg_match('#^/metadonnee/leads/(\d+)$#', $path, $m)) { return wr_md_lead_put((int) $m[1]); }
    if ($method === 'POST' && preg_match('#^/metadonnee/leads/(\d+)/envoyer$#', $path, $m)) { return wr_md_lead_envoyer((int) $m[1]); }
    if ($method === 'POST' && preg_match('#^/metadonnee/leads/(\d+)/sms$#', $path, $m)) { return wr_md_lead_sms((int) $m[1]); }
    if ($method === 'POST' && $path === '/metadonnee/tick') { return wr_md_tick(); }
    if ($method === 'PUT' && $path === '/metadonnee/reglages') { return wr_md_reglages_put(); }
    if ($method === 'PUT' && preg_match('#^/metadonnee/magasins/([\w-]{1,16})$#', $path, $m)) { return wr_md_magasin_put($m[1]); }
    if ($method === 'POST' && $path === '/metadonnee/sms/test') { return wr_md_sms_test(); }
    if ($method === 'POST' && $path === '/metadonnee/erp/test') { return wr_md_erp_test(); }
    if ($method === 'POST' && $path === '/metadonnee/erp/essai') { return wr_md_erp_essai(); }
    if ($method === 'POST' && $path === '/metadonnee/sonde') { return wr_md_sonde(); }
    if ($method === 'PUT' && $path === '/metadonnee/meta') { return wr_md_meta_put(); }
    if ($method === 'POST' && $path === '/metadonnee/meta/connecter') { return wr_md_meta_connecter(); }
    if ($method === 'POST' && preg_match('#^/marketing/social/posts/([\w-]+)/controle$#', $path, $m)) { return wr_fb_controle($m[1]); }
    if ($method === 'PATCH' && preg_match('#^/marketing/social/posts/([\w-]+)$#', $path, $m)) { return wr_fb_decision($m[1]); }
    if ($method === 'PATCH' && preg_match('#^/marketing/social/posts/([\w-]+)/ecarts/(\d+)$#', $path, $m)) { return wr_fb_ecart_patch($m[1], (int) $m[2]); }

    return notFound();
}

function notFound(): array
{
    http_response_code(404);
    return ['error' => 'route inconnue'];
}
