-- [462] A-18, décision du 04.12.2026 : un rappel de paiement encore en file n'est pas envoyé quand la proforma devient
-- « opłacona ». Nouveau statut « cancelled » pour communication_message (rien n'est effacé ; message et pièces restent).
-- Rejouable : MODIFY avec la liste complète.
ALTER TABLE communication_message
    MODIFY COLUMN status ENUM('draft','queued','processing','sent','failed','cancelled') NOT NULL DEFAULT 'draft';
