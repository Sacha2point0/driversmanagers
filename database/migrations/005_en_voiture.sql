-- En voiture ! intégré au parcours (28/11/2026) : meilleur essai de chaque équipe.
-- Non destructif : à exécuter dans phpMyAdmin AVANT de pousser le code.
CREATE TABLE IF NOT EXISTS voiture_scores (
  team_id         INT UNSIGNED PRIMARY KEY,
  best_score      INT UNSIGNED NOT NULL DEFAULT 0,   -- score brut du meilleur essai
  best_level      TINYINT UNSIGNED NOT NULL DEFAULT 1, -- niveau atteint au meilleur essai
  best_distance   INT UNSIGNED NOT NULL DEFAULT 0,   -- mètres
  essais          INT UNSIGNED NOT NULL DEFAULT 0,
  points_override TINYINT UNSIGNED NULL,             -- correction de l'animateur (prime sur le calcul)
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_voiture_team FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (name, value) VALUES ('voiture_open', '0');
