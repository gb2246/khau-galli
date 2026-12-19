-- =============================================================
--  Khau Galli migration 002: community features
--  Safe to run on an existing database (keeps all your data):
--    mysql -u root bitebybite < migrations/002_community.sql
-- =============================================================
SET NAMES utf8mb4;

-- Cities, Google Maps links and extra diet tags
ALTER TABLE trails     ADD COLUMN IF NOT EXISTS city VARCHAR(60) NOT NULL DEFAULT 'Mumbai' AFTER area;
ALTER TABLE food_spots ADD COLUMN IF NOT EXISTS maps_url  VARCHAR(500) NULL AFTER map_src;
ALTER TABLE food_spots ADD COLUMN IF NOT EXISTS diet_tags VARCHAR(100) NULL AFTER type;   -- comma list: jain,vegan,eggless
ALTER TABLE food_spots ADD COLUMN IF NOT EXISTS added_by  INT NULL;                       -- user who suggested it

-- Spots suggested by users, waiting for an admin
CREATE TABLE IF NOT EXISTS spot_suggestions (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  user_id     INT NOT NULL,
  name        VARCHAR(120) NOT NULL,
  area        VARCHAR(120) NOT NULL,
  city        VARCHAR(60)  NOT NULL DEFAULT 'Mumbai',
  maps_url    VARCHAR(500) NOT NULL,
  latitude    DECIMAL(9,6) NULL,
  longitude   DECIMAL(9,6) NULL,
  type        ENUM('veg','nonveg','both') NOT NULL DEFAULT 'both',
  diet_tags   VARCHAR(100) NULL,
  price_range VARCHAR(50),
  dishes      VARCHAR(300),
  note        TEXT,
  status      ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  admin_note  VARCHAR(255) NULL,
  spot_id     INT NULL,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  reviewed_at TIMESTAMP NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (spot_id) REFERENCES food_spots(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Trails that users build themselves from approved spots
CREATE TABLE IF NOT EXISTS user_trails (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  user_id     INT NOT NULL,
  name        VARCHAR(120) NOT NULL,
  description VARCHAR(500),
  is_public   TINYINT(1) NOT NULL DEFAULT 1,
  featured    TINYINT(1) NOT NULL DEFAULT 0,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS user_trail_spots (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  user_trail_id INT NOT NULL,
  spot_id       INT NOT NULL,
  position      INT NOT NULL DEFAULT 0,
  UNIQUE KEY uniq_trail_spot (user_trail_id, spot_id),
  FOREIGN KEY (user_trail_id) REFERENCES user_trails(id) ON DELETE CASCADE,
  FOREIGN KEY (spot_id)       REFERENCES food_spots(id)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
