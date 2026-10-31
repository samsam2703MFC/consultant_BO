-- Espace Candidat : retrait de toutes les données de démonstration.
-- À passer sur une base existante ; l'installation neuve (app/deploy/atelierby_db.sql)
-- n'embarque plus ces données.
--
-- Supprime : le candidat fictif Thomas Lambert (et tout ce qui lui est lié),
-- les créneaux d'agenda de démonstration, les investisseurs fictifs, la date
-- fictive « 14 juin » du parcours et les statuts de lecture déjà cochés.
-- Conserve : les étapes du parcours, les badges, la vidéothèque, les documents,
-- la carte du réseau et les emplacements (contenus réels de l'espace).
--
-- Compatible MySQL et MariaDB, rejouable sans erreur.
-- phpMyAdmin : sélectionner atelierby_db → onglet Importer → ce fichier.

USE atelierby_db;

-- Candidat de démonstration — les tables liées suivent par clés étrangères
-- (étapes personnalisées, badges gagnés, progression vidéo, RDV, candidature).
DELETE FROM crm_cd_candidates WHERE email = 'thomas.lambert@example.be';

-- Créneaux d'agenda fictifs (« Mardi 8 juillet »…) ; les RDV pris dessus
-- disparaissent avec eux. L'écran Agenda affiche « aucun créneau proposé ».
DELETE FROM crm_cd_agenda_slots;

-- Investisseurs anonymisés fictifs (A, B, C).
DELETE FROM crm_cd_investors;

-- Le sous-titre daté de la démo sur la première étape du parcours.
UPDATE crm_cd_journey_steps SET subtitle = 'Reçu' WHERE position = 1 AND subtitle = '14 juin';

-- Les documents repartent « à lire » : aucun statut pré-coché.
UPDATE crm_cd_documents SET status = 'a_lire' WHERE status <> 'a_lire';
