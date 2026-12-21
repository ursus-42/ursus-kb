-- Änderungswunsch 24: Redaktion «90 Tage angemeldet bleiben» – Geräteliste im Profil
ALTER TABLE remember_tokens
  ADD COLUMN kind VARCHAR(10) NOT NULL DEFAULT 'customer' AFTER user_id,
  ADD COLUMN created_at DATETIME NULL,
  ADD COLUMN last_used_at DATETIME NULL,
  ADD COLUMN user_agent VARCHAR(200) NOT NULL DEFAULT '';
