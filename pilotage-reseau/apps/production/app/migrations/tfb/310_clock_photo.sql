-- Zdjęcie odzieży roboczej przy odbiciu i jego kontrola przez AI (Czas pracy › Dzień).
-- n_clock_question.photo : punkt do potwierdzenia, który otwiera aparat (tablet biurowy, tablet zespołu, telefon).
-- n_clock_photo : jedno zdjęcie na punkt i odbicie ; obraz zaszyfrowany (AES-256-GCM, klucz z sekretu serwera), usuwany po
-- clock.photo_days dniach ; wynik AI (na każdy element ubioru) i decyzja kierownika zostają bez obrazu.
-- Włączone od razu dla pytania o odzież roboczą przy wejściu (068, także po zmianie tekstu) ; inaczej : pole « zdjęcie » w pytaniach przy odbiciu. Warunkowa i powtarzalna (MySQL 8 / MariaDB).

-- Trzy kroki, żeby przerwana migracja dokończyła się przy ponowieniu : kolumna pusta (NULL = jeszcze nieustawione), wartość
-- tylko tam, gdzie jej brak (zdjęcie wyłączone przez administratora zostaje wyłączone), dopiero potem NOT NULL.
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_clock_question' AND COLUMN_NAME = 'photo');
SET @sql := IF(@has = 0, 'ALTER TABLE n_clock_question ADD COLUMN photo TINYINT(1) NULL COMMENT ''zdjęcie odzieży roboczej przy potwierdzeniu''', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE n_clock_question SET photo = IF(kind = 'confirm' AND direction IN ('in', 'both')
    AND (text_pl LIKE '%odzież%' OR text_pl LIKE '%odzieży%' OR text_pl LIKE '%strój%' OR text_pl LIKE '%stroju%' OR text_pl LIKE '%fartuch%'), 1, 0)
WHERE photo IS NULL;

SET @open := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'n_clock_question' AND COLUMN_NAME = 'photo' AND IS_NULLABLE = 'YES');
SET @sql := IF(@open > 0, 'ALTER TABLE n_clock_question MODIFY COLUMN photo TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''zdjęcie odzieży roboczej przy potwierdzeniu''', 'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS n_clock_photo (
  id BIGINT NOT NULL AUTO_INCREMENT,
  id_clock BIGINT NOT NULL,
  direction ENUM('in','out') NOT NULL,
  id_question INT NOT NULL,
  question VARCHAR(200) NOT NULL,
  taken_at DATETIME NOT NULL,
  missing VARCHAR(16) NULL COMMENT 'brak zdjęcia : no_camera, invalid, storage',
  image_enc MEDIUMBLOB NULL COMMENT 'JPEG zaszyfrowany ; NULL = brak albo usunięte po terminie',
  purged_at DATETIME NULL,
  ai_status ENUM('none','pending','yes','no','unsure','error') NOT NULL DEFAULT 'none',
  ai_items VARCHAR(255) NULL COMMENT 'JSON : headwear, clothing, shoes = yes | no | not_visible',
  ai_reason VARCHAR(255) NULL,
  ai_model VARCHAR(64) NULL,
  ai_tokens_in INT NULL,
  ai_tokens_out INT NULL,
  ai_checked_at DATETIME NULL,
  ai_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  ai_next_at DATETIME NULL COMMENT 'następna próba albo koniec rezerwacji trwającej kontroli',
  decision ENUM('ok','not_ok') NULL COMMENT 'decyzja kierownika, ważniejsza niż wynik AI',
  decision_note VARCHAR(255) NULL,
  decided_by INT NULL,
  decided_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_n_clock_photo (id_clock, direction, id_question),
  KEY ix_n_clock_photo_ai (ai_status, ai_next_at),
  KEY ix_n_clock_photo_taken (taken_at),
  CONSTRAINT fk_n_clock_photo_clock FOREIGN KEY (id_clock) REFERENCES n_prod_clock (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO n_prod_param (code, value, default_value, value_type, unit, description_pl, description_fr)
SELECT 'clock.photo_ai', '1', '1', 'bool', NULL,
    'Zdjęcie odzieży roboczej przy odbiciu : sprawdza je AI (klucz Anthropic, Ustawienia › Asystent AI) ; 0 = tylko kierownik',
    'Photo de la tenue de travail au pointage : vérifiée par l''IA (clé Anthropic, Ustawienia › Asystent AI) ; 0 = responsable seul'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM n_prod_param WHERE code = 'clock.photo_ai');

INSERT INTO n_prod_param (code, value, default_value, value_type, unit, description_pl, description_fr)
SELECT 'clock.photo_days', '14', '14', 'int', 'dni',
    'Zdjęcie odzieży roboczej : po tylu dniach obraz jest usuwany (wynik i decyzja zostają)',
    'Photo de la tenue de travail : image supprimée après ce nombre de jours (résultat et décision gardés)'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM n_prod_param WHERE code = 'clock.photo_days');

INSERT INTO n_prod_param (code, value, default_value, value_type, unit, description_pl, description_fr)
SELECT 'clock.photo_outfit', 'czepek, siatka albo czapka zakrywająca włosy ; fartuch, kitel albo bluza robocza ; obuwie robocze',
    'czepek, siatka albo czapka zakrywająca włosy ; fartuch, kitel albo bluza robocza ; obuwie robocze', 'string', NULL,
    'Zdjęcie odzieży roboczej : co jest wymagane (opis dla AI, w kolejności : głowa ; ubranie ; buty)',
    'Photo de la tenue de travail : ce qui est exigé (description pour l''IA, dans l''ordre : tête ; vêtement ; chaussures)'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM n_prod_param WHERE code = 'clock.photo_outfit');
