-- Plan zapasu na okres (Produkcja › Plan zapasu na okres) : dla wybranego okresu (np. grudzień) — ten sam okres rok temu,
-- progresja sklepów porównywalnych, nowe sklepy, zdolność produkcji → ile kartonów musi być w zamrażarce w każdy poniedziałek.
-- Zatwierdzony plan : zdjęcie liczb i założeń (jeden na okres). Warunkowe i rejouable.
CREATE TABLE IF NOT EXISTS n_stock_plan (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    period_from DATE NOT NULL,
    period_to DATE NOT NULL,
    build_from DATE NOT NULL COMMENT 'poniedziałek, od którego budujemy zapas',
    params LONGTEXT NOT NULL COMMENT 'JSON : progresja, bufor, zdolność, przyszłe sklepy (założenia planu)',
    cartons INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'prognoza wysyłek w okresie',
    peak_stock INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'najwyższy zapas w zamrażarce (poniedziałek)',
    payload LONGTEXT NOT NULL COMMENT 'JSON : tygodnie, produkty × poniedziałki (zapas, palety)',
    note VARCHAR(255) NULL,
    approved_at DATETIME NOT NULL,
    approved_by INT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_stock_plan_period (period_from, period_to)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Plan zapasu na okres : zatwierdzone plany';

INSERT INTO n_prod_param (code, value, default_value, value_type, unit, description_pl, description_fr)
SELECT 'stock_plan.buffer_days', '2', '2', 'decimal', 'dni',
    'Plan zapasu na okres : bufor w zamrażarce w poniedziałek (dni wysyłek tego tygodnia, 0–5)',
    'Plan de stock sur une période : réserve au congélateur le lundi (jours d''envois de la semaine, 0–5)'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM n_prod_param WHERE code = 'stock_plan.buffer_days');

INSERT INTO n_prod_param (code, value, default_value, value_type, unit, description_pl, description_fr)
SELECT 'stock_plan.build_weeks', '4', '4', 'int', 'tyg.',
    'Plan zapasu na okres : ile tygodni przed okresem zacząć budować zapas (wartość domyślna strony)',
    'Plan de stock sur une période : combien de semaines avant la période commencer à constituer le stock (valeur par défaut)'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM n_prod_param WHERE code = 'stock_plan.build_weeks');

INSERT INTO n_prod_param (code, value, default_value, value_type, unit, description_pl, description_fr)
SELECT 'stock_plan.shelf_pct', '50', '50', 'decimal', '%',
    'Plan zapasu na okres : jaką część przydatności (DLC z karty produktu) karton może spędzić w naszej zamrażarce przed wysyłką',
    'Plan de stock sur une période : part de la durée de vie (DLC de la fiche produit) qu''un carton peut passer dans notre congélateur avant l''envoi'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM n_prod_param WHERE code = 'stock_plan.shelf_pct');

INSERT INTO n_prod_param (code, value, default_value, value_type, unit, description_pl, description_fr)
SELECT 'stock_plan.new_shop_share', '80', '80', 'decimal', '%',
    'Plan zapasu na okres : udział średniego sklepu dla nowego sklepu, dopóki nie ma 2 pełnych tygodni własnych zamówień',
    'Plan de stock sur une période : part d''un magasin moyen pour un nouveau magasin, tant qu''il n''a pas 2 semaines complètes de commandes'
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM n_prod_param WHERE code = 'stock_plan.new_shop_share');
