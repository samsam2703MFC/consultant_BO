-- Stan wysyłek : wysyłki do sklepu franczyzy, o których sklep nie wie (WDT bez zamówienia, np. drugi odjazd tego samego dnia).
-- Tylko tabela n_ : dozwolone w cohabitation. Rejouable.

ALTER TABLE n_send_issue_action
  MODIFY source ENUM('email','franchise','shipment','monitoring','automation','shops','supplement','complaint','departure') NOT NULL;
