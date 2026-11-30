-- Épreuve de conduite : 3 essais par situation, la meilleure note est retenue (30/11/2026).
-- Non destructif : à exécuter dans phpMyAdmin AVANT de pousser le code.
--
-- case_submissions garde une ligne par équipe et par situation : la réponse retenue (meilleur essai),
-- utilisée par le classement, la projection, le portrait et les exports.
-- case_attempts garde l'historique de chaque essai.

ALTER TABLE case_submissions
  ADD COLUMN attempts     TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER answer,  -- essais utilisés
  ADD COLUMN best_attempt TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER attempts, -- essai retenu
  ADD COLUMN closed       TINYINT(1) NOT NULL DEFAULT 0 AFTER best_attempt;   -- l'équipe a gardé sa note (corrigé visible)

CREATE TABLE IF NOT EXISTS case_attempts (
  team_id         INT UNSIGNED NOT NULL,
  case_no         TINYINT UNSIGNED NOT NULL,
  attempt_no      TINYINT UNSIGNED NOT NULL,
  answer          TEXT NOT NULL,
  ai_status       ENUM('pending','done','error') NOT NULL DEFAULT 'pending',
  ai_raw          TEXT NULL,
  driver_guess    CHAR(2) NULL,
  driver_ok       TINYINT(1) NOT NULL DEFAULT 0,
  crit_accueil    TINYINT UNSIGNED NULL,
  crit_valorise   TINYINT UNSIGNED NULL,
  crit_permission TINYINT UNSIGNED NULL,
  crit_cadre      TINYINT UNSIGNED NULL,
  crit_piege      TINYINT UNSIGNED NULL,
  ai_score        TINYINT UNSIGNED NULL,
  feedback_ok     VARCHAR(400) NULL,
  feedback_more   VARCHAR(400) NULL,
  alert           VARCHAR(30) NULL,
  submitted_by    INT UNSIGNED NULL,
  submitted_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (team_id, case_no, attempt_no),
  CONSTRAINT fk_attempt_case FOREIGN KEY (team_id, case_no) REFERENCES case_submissions(team_id, case_no) ON DELETE CASCADE,
  CONSTRAINT fk_attempt_by FOREIGN KEY (submitted_by) REFERENCES participants(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Réponses déjà envoyées : elles deviennent l'essai 1, et sont closes (l'équipe a déjà vu le corrigé).
INSERT IGNORE INTO case_attempts (team_id, case_no, attempt_no, answer, ai_status, ai_raw, driver_guess, driver_ok,
  crit_accueil, crit_valorise, crit_permission, crit_cadre, crit_piege, ai_score, feedback_ok, feedback_more, alert, submitted_by, submitted_at)
SELECT team_id, case_no, 1, answer, ai_status, ai_raw, driver_guess, driver_ok,
  crit_accueil, crit_valorise, crit_permission, crit_cadre, crit_piege, ai_score, feedback_ok, feedback_more, alert, submitted_by, submitted_at
FROM case_submissions;
UPDATE case_submissions SET closed = 1;
